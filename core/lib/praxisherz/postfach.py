"""Postfächer der Basis (Einrichtung → Verbindungen → E-Mail bzw. KIM): Zugang zum Empfangen je E-Mail-Adresse und je KIM-Konto.

Die Basis kennt nur den Zugang (Server, Anmeldung, Zertifikat) und prüft ihn. Abgerufen wird vom Modul mit der Verbindung „postfaecher“
(Dokumente); was mit den Nachrichten geschieht (Anliegen, Löschen, Spam), steht dort. Passwörter liegen wie alle Zugänge nur in der
root-eigenen Konfiguration und in der Verbindungsdatei dieses Moduls (0640), nie im Status und nie im Protokoll.

Die Funktionen unter „Verbindung“ stehen wortgleich in modules/dokumente/lib/postabruf.py (ein Test hält sie gleich).
"""
import email.message
import email.policy
import email.utils
import hashlib
import hmac
import imaplib
import ipaddress
import poplib
import re
import secrets
import smtplib
import socket
import ssl

ZEIT = 25                        # Sekunden je Netzschritt
MAX = 8                          # Postfächer insgesamt (E-Mail und KIM)
ARTEN = ('email', 'kim')
SICHER = ('tls', 'starttls', 'ohne')
PORTS = {'imap': 993, 'pop3': 995}
KVDOX_POP3 = 'mail.akquinet.kim.telematik:995'      # Mailserver von kv.dox für den Abruf (Beispiel im Formular)
ID = re.compile(r'^[0-9a-f]{8}$')
HOST = re.compile(r'^[a-z0-9]([a-z0-9.-]{0,118}[a-z0-9])?$')
HOST_PORT = re.compile(r'^[a-z0-9.-]{3,100}:[0-9]{1,5}$')
KIM_ADRESSE = re.compile(r'^[a-z0-9._+-]{1,64}@[a-z0-9.-]{3,60}\.kim\.telematik$')
ABDRUCK = re.compile(r'^[0-9a-f]{64}$')
STEUER = re.compile(r'[\x00-\x1f\x7f]')
OEFFENTLICH = ('id', 'art', 'name', 'an', 'adresse', 'protokoll', 'host', 'port', 'sicher', 'abdruck', 'nutzer', 'ordner', 'eigen', 'alles',
               'fachdienst', 'mandant', 'client', 'platz', 'smtp_port', 'smtp_fachdienst')
imaplib._MAXLINE = 10 * 1024 * 1024


class Fehler(Exception):
    pass

class Belegt(Fehler):
    """Das Postfach ist gerade von einem anderen Programm geöffnet (POP3 kennt nur einen Zugriff zugleich); die Zugangsdaten sind in Ordnung."""


BELEGT = re.compile(r'\[(?:IN-?USE|LOGIN-DELAY)\b|(?:maildrop|mailbox|postfach)\b.{0,30}\b(?:locked|in use|belegt|gesperrt)\b|already (?:locked|in use)', re.I)


class Zertifikat(Exception):
    """Das Zertifikat des Servers ist nicht öffentlich beglaubigt; args[0] = Abdruck (SHA-256, hex)."""


def _zeile(d: dict, feld: str, laenge: int) -> str:
    wert = d.get(feld)
    return STEUER.sub('', str(wert)).strip()[:laenge] if isinstance(wert, (str, int)) and not isinstance(wert, bool) else ''


def normal(liste) -> list:
    """Gespeicherte Postfächer; Unbrauchbares fällt weg."""
    aus = []
    for p in liste if isinstance(liste, list) else []:
        if isinstance(p, dict) and isinstance(p.get('id'), str) and ID.match(p['id']) and p.get('art') in ARTEN and p.get('host') and p.get('nutzer'):
            aus.append(p)
    return aus[:MAX]


def _port(d: dict, feld: str, text: str) -> int:
    port = _zeile(d, feld, 5)
    if not re.fullmatch(r'[0-9]{1,5}', port) or not 1 <= int(port) <= 65535:
        raise Fehler(text)
    return int(port)


def setzen(alt: dict | None, d: dict) -> dict:
    """Postfach anlegen (alt None) oder ändern. Leeres Passwort = das gespeicherte bleibt."""
    art = alt['art'] if alt else d.get('art')
    if art not in ARTEN:
        raise Fehler('Unbekannte Art.')
    kim = art == 'kim'
    p = {'id': alt['id'] if alt else (d['id'] if isinstance(d.get('id'), str) and ID.match(d['id']) else secrets.token_hex(4)), 'art': art, 'an': d.get('an') is True,
         'alles': alt.get('alles') is True if alt else d.get('alles') is True}
    host = _zeile(d, 'host', 120).lower()
    if not HOST.match(host):
        raise Fehler('Adresse des KIM-Clientmoduls fehlt oder ist ungültig (IP-Adresse oder Name).' if kim
                     else 'Empfangen: Server fehlt oder ist ungültig (z. B. imap.example.org).')
    p['host'], p['port'] = host, _port(d, 'port', ('' if kim else 'Empfangen: ') + 'Port bitte als Zahl von 1 bis 65535.')
    p['sicher'] = d.get('sicher')
    if p['sicher'] not in SICHER:
        raise Fehler('Verschlüsselung bitte wählen.')
    p['protokoll'] = 'pop3' if kim else d.get('protokoll')
    if p['protokoll'] not in PORTS:
        raise Fehler('Protokoll bitte wählen (IMAP oder POP3).')
    p['adresse'] = _zeile(d, 'adresse', 254).lower()
    if kim:
        p.update(_kim(d, p))
    else:
        p['nutzer'] = _zeile(d, 'nutzer', 254)
        if not p['nutzer']:
            raise Fehler('Empfangen: Benutzername fehlt (meist die vollständige E-Mail-Adresse).')
        p['ordner'] = _zeile(d, 'ordner', 80) or 'INBOX'
        p['eigen'] = d.get('eigen') is True
    p['name'] = _zeile(d, 'name', 40) or ('KIM' if kim else p['adresse'][:40] or p['nutzer'][:40])
    pw = d.get('passwort', '')
    if not isinstance(pw, str) or len(pw) > 300 or STEUER.search(pw):
        raise Fehler('Passwort ungültig.')
    pw = pw or (alt or {}).get('passwort', '')
    if kim and d.get('ohne_passwort') is True:
        pw = ''                                      # manche Anbieter (z. B. kv.dox) verlangen keins
    if not pw and not kim:
        raise Fehler('Empfangen: Passwort fehlt.')
    p['passwort'] = pw
    # Bestätigtes Zertifikat nur, solange es derselbe Server ist
    gleich = alt and (alt['host'], alt['port']) == (p['host'], p['port']) and p['sicher'] != 'ohne'
    abdruck = alt.get('abdruck', '') if gleich else '' if alt else d.get('abdruck', '')
    p['abdruck'] = abdruck if isinstance(abdruck, str) and ABDRUCK.match(abdruck) and p['sicher'] != 'ohne' else ''
    return p


def _kim(d: dict, p: dict) -> dict:
    """Angaben eines KIM-Kontos: Adresse, Mailserver des Anbieters, Aufrufkontext des Konnektors, freiwillig der Weg zum Senden."""
    if not KIM_ADRESSE.match(p['adresse']):
        raise Fehler('KIM-Adresse bitte vollständig eintragen (endet auf .kim.telematik).')
    fach = _zeile(d, 'fachdienst', 120).lower()
    if not HOST_PORT.match(fach):
        raise Fehler(f'Mailserver des KIM-Anbieters mit Port eintragen (bei kv.dox: {KVDOX_POP3}).')
    # Häufige Verwechslung: Hier steht der Mailserver des Anbieters in der TI, nicht das Clientmodul im Praxisnetz.
    fach_host = fach.rpartition(':')[0]
    if re.fullmatch(r'[0-9.]+', fach_host) or fach_host == p['host']:
        raise Fehler(f'Beim Mailserver des KIM-Anbieters gehört der Name des Servers des Anbieters hin (bei kv.dox: {KVDOX_POP3}), nicht die Adresse des Clientmoduls.')
    aus = {'fachdienst': fach, 'nutzer': p['adresse'], 'ordner': 'INBOX', 'eigen': True}
    for feld, titel in (('mandant', 'Mandant'), ('client', 'Client-System'), ('platz', 'Arbeitsplatz')):
        aus[feld] = _zeile(d, feld, 64)
        if not re.fullmatch(r'[^#\s]{1,64}', aus[feld]):
            raise Fehler(f'{titel} fehlt (genau wie im Konnektor, ohne Leerzeichen und „#“).')
    sp, sf = _zeile(d, 'smtp_port', 5), _zeile(d, 'smtp_fachdienst', 120).lower()
    if sp in ('', '0'):
        return {**aus, 'smtp_port': 0, 'smtp_fachdienst': ''}
    aus['smtp_port'] = _port(d, 'smtp_port', 'SMTP-Port des Clientmoduls bitte als Zahl von 1 bis 65535 (leer = nicht senden).')
    if not HOST_PORT.match(sf):
        raise Fehler('Zum Senden fehlt der Mailserver des KIM-Anbieters für den Versand mit Port (steht in T2med im SMTP-Benutzernamen zwischen dem ersten und dem zweiten „#“).')
    if aus['smtp_port'] == p['port']:
        raise Fehler('Der SMTP-Port zum Senden ist ein anderer als der POP3-Port zum Abrufen.')
    return {**aus, 'smtp_fachdienst': sf}


def ansicht(p: dict) -> dict:
    """Postfach für den Status (ohne Passwort)."""
    return {**{k: p.get(k) for k in OEFFENTLICH if k in p}, 'passwort_gesetzt': bool(p.get('passwort'))}


def pruefen(p: dict) -> str:
    """Anmelden und zählen, nichts abholen. Wirft Fehler oder Zertifikat (nicht öffentlich beglaubigt bzw. ein anderes als bestätigt)."""
    kim = p['art'] == 'kim'
    nutzer = '#'.join((p['adresse'], p['fachdienst'], p['mandant'], p['client'], p['platz'])) if kim else p['nutzer']
    v = verbinden({**p, 'kim': kim, 'nutzer': nutzer})
    try:
        if p['protokoll'] == 'pop3':
            zahl = v.stat()[0]
        else:
            ok, d = v.select('"' + p.get('ordner', 'INBOX').replace('\\', '\\\\').replace('"', '\\"') + '"', readonly=True)
            if ok != 'OK':
                raise Fehler(f'Den Ordner „{p.get("ordner", "INBOX")}“ gibt es im Postfach nicht.')
            zahl = int(d[0] or 0)
    except (poplib.error_proto, imaplib.IMAP4.error, ValueError) as e:
        raise Fehler('Der Server hat die Abfrage abgelehnt.') from e
    except OSError as e:
        raise Fehler('Die Verbindung brach ab.') from e
    finally:
        try:
            v.quit() if p['protokoll'] == 'pop3' else v.logout()
        except (OSError, poplib.error_proto, imaplib.IMAP4.error):
            pass
    return f'Empfangen in Ordnung: {zahl} ' + ('Nachricht' if zahl == 1 else 'Nachrichten') + ' im Postfach.'


def testnachricht(p: dict) -> str:
    """KIM-Testnachricht an die eigene Adresse (fester Text). Wirft Fehler; die Anmeldung wie Post::kimSenden im Modul Dokumente."""
    if p['art'] != 'kim' or not p.get('smtp_port') or not p.get('smtp_fachdienst'):
        raise Fehler('Zum Senden fehlen der SMTP-Port des Clientmoduls und der Mailserver des Anbieters für den Versand.')
    host, port, sicher, adresse = p['host'], int(p['smtp_port']), p['sicher'], p['adresse']
    m = email.message.EmailMessage(policy=email.policy.SMTP)
    m['From'] = m['To'] = adresse
    m['Subject'] = 'Testnachricht von Praxisherz'
    m['Date'] = email.utils.formatdate(localtime=True)
    m['Message-ID'] = email.utils.make_msgid(domain=adresse.split('@', 1)[1])
    m['X-KIM-Dienstkennung'] = 'KIM-Mail;Default;V1.0'
    m.set_content('Diese Testnachricht hat Praxisherz an die eigene KIM-Adresse geschickt. Kommt sie an, funktionieren Senden und Empfangen.\n')
    roh = m.as_bytes()
    if sicher == 'ohne':
        nur_praxisnetz(host, port)
    abdruck = str(p.get('abdruck') or '')
    ctx = kontext(abdruck)
    try:
        v = smtplib.SMTP_SSL(host, port, timeout=ZEIT, context=ctx) if sicher == 'tls' else smtplib.SMTP(host, port, timeout=ZEIT)
        if sicher == 'starttls':
            v.starttls(context=ctx)
    except ssl.SSLCertVerificationError as e:
        raise Fehler('Das Zertifikat am SMTP-Port ist nicht bestätigt. Bitte zuerst „Verbindung prüfen“ und das Zertifikat bestätigen.') from e
    except (OSError, smtplib.SMTPException) as e:
        raise Fehler('Das KIM-Clientmodul ist zum Senden nicht erreichbar (Adresse, SMTP-Port und Verschlüsselung prüfen).') from e
    gesendet = False
    try:
        if sicher != 'ohne':
            abdruck_pruefen(v.sock, abdruck)
        try:
            v.login('#'.join((adresse, p['smtp_fachdienst'], p['mandant'], p['client'], p['platz'])), str(p.get('passwort') or ''))
        except smtplib.SMTPNotSupportedError:
            pass                                   # Clientmodul ohne Anmeldung am SMTP-Port
        v.sendmail(adresse, [adresse], roh)
        gesendet = True
    except Zertifikat as e:
        raise Fehler('Das Clientmodul zeigt am SMTP-Port ein anderes Zertifikat als beim Empfangen. Bitte beim IT-Dienstleister nachfragen.') from e
    except smtplib.SMTPAuthenticationError as e:
        raise Fehler('Die Anmeldung zum Senden wurde abgelehnt (Mailserver des Anbieters für den Versand, Mandant, Client und Arbeitsplatz prüfen).') from e
    except smtplib.SMTPRecipientsRefused as e:
        raise Fehler('Das Clientmodul lehnt die eigene KIM-Adresse als Empfänger ab. Bitte die KIM-Adresse der Praxis prüfen.') from e
    except smtplib.SMTPResponseException as e:
        raise Fehler(f'Das KIM-Clientmodul hat die Testnachricht abgelehnt (Meldung {e.smtp_code}).') from e
    except (OSError, smtplib.SMTPException) as e:
        raise Fehler('Die Verbindung zum KIM-Clientmodul brach beim Senden ab.') from e
    finally:
        try:
            v.quit() if gesendet else v.close()
        except (OSError, smtplib.SMTPException):
            pass
    return f'Testnachricht an {adresse} übergeben. Sie sollte in wenigen Minuten ankommen.'


# ---- Verbindung (wortgleich mit modules/dokumente/lib/postabruf.py) -------------------------------------------------
def nur_praxisnetz(host: str, port: int) -> None:
    """Ohne Verschlüsselung nur zu Adressen im eigenen Netz (KIM-Clientmodul)."""
    try:
        adressen = {a[4][0] for a in socket.getaddrinfo(host, port, type=socket.SOCK_STREAM)}
    except OSError as e:
        raise Fehler('Der Servername lässt sich nicht auflösen.') from e
    for a in adressen:
        ip = ipaddress.ip_address(a.split('%')[0])
        if not (ip.is_private or ip.is_loopback or ip.is_link_local):
            raise Fehler('Ohne Verschlüsselung geht es nur zu einer Adresse im Praxisnetz.')


def kontext(abdruck: str) -> ssl.SSLContext:
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    if abdruck:
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE
    return ctx


def abdruck_von(host: str, port: int, starttls: str = '') -> str:
    """Abdruck des Zertifikats, das der Server zeigt (ohne Prüfung; nur zum Anzeigen und Vergleichen)."""
    ctx = kontext('x')
    if not starttls:
        with socket.create_connection((host, port), timeout=ZEIT) as s, ctx.wrap_socket(s, server_hostname=host) as t:
            return hashlib.sha256(t.getpeercert(True)).hexdigest()
    if starttls == 'pop3':
        p = poplib.POP3(host, port, timeout=ZEIT)
        p.stls(ctx)
        roh = p.sock.getpeercert(True)
        p.close()
    else:
        m = imaplib.IMAP4(host, port, timeout=ZEIT)
        m.starttls(ctx)
        roh = m.sock.getpeercert(True)
        m.shutdown()
    return hashlib.sha256(roh).hexdigest()


def abdruck_pruefen(sock, abdruck: str) -> None:
    if not abdruck:
        return
    gesehen = hashlib.sha256(sock.getpeercert(True)).hexdigest()
    if not hmac.compare_digest(gesehen, abdruck.lower()):
        raise Zertifikat(gesehen)


def verbinden(a: dict):
    """Angemeldete Verbindung (poplib.POP3 oder imaplib.IMAP4)."""
    host, port, sicher, abdruck = a['host'], int(a['port']), a['sicher'], str(a.get('abdruck') or '')
    pop = a['protokoll'] == 'pop3'
    if sicher == 'ohne':
        nur_praxisnetz(host, port)
    try:
        ctx = kontext(abdruck)
        if pop:
            v = poplib.POP3_SSL(host, port, timeout=ZEIT, context=ctx) if sicher == 'tls' else poplib.POP3(host, port, timeout=ZEIT)
            if sicher == 'starttls':
                v.stls(ctx)
        else:
            v = imaplib.IMAP4_SSL(host, port, ssl_context=ctx, timeout=ZEIT) if sicher == 'tls' else imaplib.IMAP4(host, port, timeout=ZEIT)
            if sicher == 'starttls':
                v.starttls(ctx)
    except ssl.SSLCertVerificationError as e:
        try:
            raise Zertifikat(abdruck_von(host, port, '' if sicher == 'tls' else a['protokoll'])) from e
        except (OSError, poplib.error_proto, imaplib.IMAP4.error) as f:
            raise Fehler('Das Zertifikat des Servers ließ sich nicht prüfen.') from f
    except (OSError, poplib.error_proto, imaplib.IMAP4.error) as e:
        raise Fehler('Der Server ist nicht erreichbar (Adresse, Port und Verschlüsselung prüfen).') from e
    if sicher != 'ohne':
        abdruck_pruefen(v.sock, abdruck)
    try:
        if pop:
            v.user(a['nutzer'])
            v.pass_(a['passwort'])
        else:
            v.login(a['nutzer'], a['passwort'])
    except (poplib.error_proto, imaplib.IMAP4.error) as e:
        if BELEGT.search(str(e)):
            raise Belegt('Das Postfach ist gerade belegt, weil ein anderes Programm es abruft. Das gibt sich meist nach einer Minute.') from e
        raise Fehler('Die Anmeldung wurde abgelehnt (Benutzername, Passwort' + (', Mandant, Client und Arbeitsplatz' if a.get('kim') else '') + ' prüfen).') from e
    except OSError as e:
        raise Fehler('Die Verbindung brach bei der Anmeldung ab.') from e
    return v
