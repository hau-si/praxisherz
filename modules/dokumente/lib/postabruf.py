#!/usr/bin/python3
"""Praxisherz, Modul dokumente: ein Postfach abrufen (E-Mail per IMAP oder POP3, KIM über das KIM-Clientmodul per POP3).

Der Auftrag kommt als JSON über die Standardeingabe (mit Passwort – nie als Argument, nie ins Protokoll), das Ergebnis geht als JSON
auf die Standardausgabe. Anhänge (PDF, JPEG, PNG) legt das Programm in den Ordner „ziel“; alles Weitere (Posteingang, Merkliste)
macht das Modul. Auf dem Server gelöscht wird nur, was der Auftrag in „weg“ nennt.

Auftrag: {modus: test|liste|abruf, protokoll: imap|pop3, host, port, sicher: tls|starttls|ohne, abdruck, nutzer, passwort,
          ordner, kennt: [kennung …], weg: [kennung …], ziel, max, ohne_dienste: [Anfang der KIM-Dienstkennung …],
          nur_dienste: [Anfang der KIM-Dienstkennung …] (leer = alle; Nachrichten ohne Dienstkennung gelten immer),
          messdaten: [Adresse …] (Messgeräte der Kühlschränke: nur von diesen Absendern werden CSV-Anhänge geöffnet, siehe messdaten_lesen),
          gesendet: [Message-ID …] (nur KIM: eigene Nachrichten; Unzustellbar-Meldungen dazu kommen als „unzustellbar“, siehe kim_zustellfehler),
          sichere_dienste: [Anfang der KIM-Dienstkennung …] (nur sie dürfen nach der Übernahme gelöscht werden; leer = alle),
          zuletzt: [kennung …] (daran scheiterte der Abruf schon: erst nach allen anderen holen), frist: Sekunden (danach keine weitere Nachricht beginnen),
          zeilen: true = jede Nachricht sofort als eigene Zeile {beginnt: kennung} und {nachricht: {…}} ausgeben, das Ergebnis als letzte Zeile.
          So geht bei einem Abbruch nichts verloren, und es ist klar, an welcher Nachricht es lag.}
Spamordner (nur IMAP): Auftrag mit spam_suchen = true und leerem „ordner“ nimmt den Ordner mit der Markierung \\Junk (sonst einen
          üblichen Namen wie „Spam“ oder „Junk“); das Ergebnis nennt ihn in „ordner“.
Verschieben (nur IMAP, damit der Spamfilter des Anbieters mitlernt): {modus: verschieben, …Zugang, auftraege: [{id, msgid, kennung, von, nach, nach_spam}]}
          → {ok, erledigt: [id …], fehlt: [id …], ziel: {id: Ordner}}. Leeres „nach“ mit nach_spam = Spamordner suchen. Gesucht wird über die Message-ID im Ordner „von“, sonst über die Kennung (UIDVALIDITY.UID).
Senden (KIM über das Clientmodul, das signiert und verschlüsselt): {modus: senden, host, port (SMTP des Clientmoduls), sicher, abdruck,
          nutzer, passwort, von, an, betreff, text, datei (Pfad der PDF), datei_name, dienst (X-KIM-Dienstkennung)} → {ok, kennung}
Ergebnis: {ok, fehler, belegt, zertifikat, alle: [kennung …], nachrichten: [{kennung, stand, von, betreff, zeit, dienst, dateien: [{datei, name}]}],
           geloescht: [kennung …]}
Stand einer Nachricht: ok | teil (Anhänge fehlen) | leer (nichts für den Posteingang) | gross | dienst (gehört der Praxissoftware) | warten (nicht entschlüsselt) |
           fehler (Fehlermeldung des Clientmoduls oder Mailservers) | defekt (nicht lesbar). „bleibt“ = Gründe, warum sie trotz „ok“ nicht gelöscht werden darf
           (rest, dienst, antwort, signatur, text); „rest“ = Namen nicht übernommener Anhänge; „nachricht“ = Text der Nachricht zu den Dateien.
"""
import email
import email.policy
import email.message
import email.utils
import hashlib
import html
import html.parser
import hmac
import imaplib
import ipaddress
import json
import os
import poplib
import re
import secrets
import smtplib
import socket
import ssl
import sys
import time
import xml.etree.ElementTree as ET

ZEIT = 25                        # Sekunden je Netzschritt
MAX_NACHRICHT = 45 * 1024 * 1024
MAX_DATEI = 30 * 1024 * 1024
MAX_DATEIEN = 10
BILD_MIN = 30 * 1024             # kleinere Bilder sind Logos und Signaturen
MAX_JE_LAUF = 50
MESSDATEN_MAX = 7000000          # je Anhang (gleich halten mit Messdaten::MAX)
MAX_XML = 2 * 1024 * 1024
HL7 = '{urn:hl7-org:v3}'
poplib._MAXLINE = 1024 * 1024    # lange Zeilen in Anhängen
imaplib._MAXLINE = 10 * 1024 * 1024


class Fehler(Exception):
    pass


class Belegt(Fehler):
    """Das Postfach ist gerade von einem anderen Programm geöffnet (POP3 kennt nur einen Zugriff zugleich); die Zugangsdaten sind in Ordnung."""


BELEGT = re.compile(r'\[(?:IN-?USE|LOGIN-DELAY)\b|(?:maildrop|mailbox|postfach)\b.{0,30}\b(?:locked|in use|belegt|gesperrt)\b|already (?:locked|in use)', re.I)


class Zertifikat(Exception):
    """Das Zertifikat des Servers ist nicht öffentlich beglaubigt; args[0] = Abdruck (SHA-256, hex)."""


def text(wert, laenge: int) -> str:
    return re.sub(r'[\x00-\x1f\x7f]', ' ', str(wert or '')).strip()[:laenge]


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


# ---- Nachricht auswerten ------------------------------------------------------------------------------------------
def art_von(inhalt: bytes) -> str:
    if inhalt.startswith(b'%PDF-'):
        return 'pdf'
    if inhalt.startswith(b'\xff\xd8\xff'):
        return 'jpg'
    if inhalt.startswith(b'\x89PNG\r\n\x1a\n'):
        return 'png'
    return ''


def brief_lesen(inhalt: bytes) -> dict | None:
    """Angaben aus einem eArztbrief (CDA): Absender, Datum, Titel, Patient. Nur lesen, was eindeutig dasteht; nie externe Teile laden."""
    if len(inhalt) > MAX_XML or b'ClinicalDocument' not in inhalt[:4000] or b'<!DOCTYPE' in inhalt or b'<!ENTITY' in inhalt:
        return None
    try:
        wurzel = ET.fromstring(inhalt)
    except ET.ParseError:
        return None
    if wurzel.tag != HL7 + 'ClinicalDocument':
        return None

    def wert(pfad: str, attribut: str = '') -> str:
        e = wurzel.find(pfad.replace('/', '/' + HL7).replace('./' + HL7, './' + HL7) if pfad.startswith('./') else HL7 + pfad.replace('/', '/' + HL7))
        if e is None:
            return ''
        return text(e.get(attribut, '') if attribut else ''.join(e.itertext()), 120)

    def tag(roh_wert: str) -> str:
        return f'{roh_wert[0:4]}-{roh_wert[4:6]}-{roh_wert[6:8]}' if re.match(r'^\d{8}', roh_wert) else ''

    praxis = wert('author/assignedAuthor/representedOrganization/name')
    if not praxis:
        praxis = ' '.join(t for t in (wert('author/assignedAuthor/assignedPerson/name/prefix'), wert('author/assignedAuthor/assignedPerson/name/given'),
                                       wert('author/assignedAuthor/assignedPerson/name/family')) if t)
    return {'absender': text(praxis, 120), 'datum': tag(wert('effectiveTime', 'value')), 'betreff': wert('title'),
            'patient': {'vorname': text(wert('recordTarget/patientRole/patient/name/given'), 80), 'nachname': text(wert('recordTarget/patientRole/patient/name/family'), 80),
                        'geburtsdatum': tag(wert('recordTarget/patientRole/patient/birthTime', 'value'))}}


XDT_ENDUNGEN = ('.ldt', '.gdt', '.bdt', '.adt', '.xdt', '.con', '.edmp', '.dmp')
XDT_ZEILE = re.compile(rb'^\s*\d{3}8000')


def fuer_praxissoftware(m) -> bool:
    """Datensätze für die Praxissoftware (Labordaten LDT, xDT, DMP) – solche Nachrichten bleiben für das PVS liegen."""
    for teil in m.walk():
        if teil.is_multipart():
            continue
        name = str(teil.get_filename() or '').lower()
        if name.endswith(XDT_ENDUNGEN):
            return True
        try:
            inhalt = teil.get_payload(decode=True)
        except (ValueError, TypeError):
            continue
        if isinstance(inhalt, bytes) and XDT_ZEILE.match(inhalt[:40]):
            return True
    return False


# ---- Text einer Nachricht (für Anliegen der Patienten) und Bewertung als Spam -----------------------------------
MAX_TEXT = 20000
GESPERRT = ('exe', 'scr', 'bat', 'cmd', 'com', 'js', 'vbs', 'jar', 'msi', 'ps1', 'lnk', 'iso', 'img', 'htm', 'html', 'svg', 'docm', 'xlsm', 'pptm')
KURZLINKS = ('bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'ow.ly', 'is.gd', 'cutt.ly', 'rb.gy')
SPAMWORTE = ('gewinn', 'lotterie', 'lottery', 'bitcoin', 'krypto', 'crypto', 'casino', 'viagra', 'cialis', 'erbschaft', 'inheritance', 'kredit ohne', 'schnell geld',
             'passwort bestätigen', 'konto gesperrt', 'konto wurde gesperrt', 'verify your account', 'suchmaschinenoptimierung', 'seo-', 'backlink', 'geschenkkarte',
             'gift card', 'millionen', 'investition', 'rolex')
SPAM_AB = 5                      # ab so vielen Punkten gilt eine Nachricht als verdächtig


class _OhneTags(html.parser.HTMLParser):
    """HTML zu reinem Text: Skripte und Stile fallen weg, Absätze werden Zeilenumbrüche. Nichts wird nachgeladen."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.teile: list[str] = []
        self.aus = 0
        self.links = 0

    def handle_starttag(self, tag, attrs) -> None:
        if tag in ('script', 'style', 'head', 'title'):
            self.aus += 1
        elif tag in ('br', 'p', 'div', 'tr', 'li', 'h1', 'h2', 'h3'):
            self.teile.append('\n')
        if tag == 'a':
            self.links += 1

    def handle_endtag(self, tag) -> None:
        if tag in ('script', 'style', 'head', 'title') and self.aus:
            self.aus -= 1
        elif tag in ('p', 'div', 'tr', 'li'):
            self.teile.append('\n')

    def handle_data(self, data) -> None:
        if not self.aus:
            self.teile.append(data)


def reiner_text(m) -> tuple[str, int, bool]:
    """(Text, Zahl der Links, nur HTML). Bevorzugt den Textteil; aus HTML wird Text ohne Formatierung."""
    klar, seite = '', ''
    for teil in m.walk():
        if teil.is_multipart() or teil.get_content_disposition() == 'attachment' or teil.get_filename():
            continue
        art = teil.get_content_type()
        if art not in ('text/plain', 'text/html'):
            continue
        try:
            inhalt = teil.get_content()
        except (LookupError, ValueError, KeyError):
            try:
                inhalt = (teil.get_payload(decode=True) or b'').decode('utf-8', 'replace')
            except (ValueError, TypeError):
                continue
        if not isinstance(inhalt, str):
            continue
        if art == 'text/plain' and not klar:
            klar = inhalt
        elif art == 'text/html' and not seite:
            seite = inhalt[:400000]
    links = 0
    if seite:
        p = _OhneTags()
        try:
            p.feed(seite)
            p.close()
        except Exception:                        # kaputtes HTML: was bis dahin gelesen wurde
            pass
        links = p.links
        if not klar.strip():
            klar = ''.join(p.teile)
    klar = re.sub(r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]', '', klar.replace('\r\n', '\n').replace('\r', '\n'))
    klar = re.sub(r'[ \t\xa0]+', ' ', klar)
    klar = re.sub(r' *\n *', '\n', klar)
    klar = re.sub(r'\n{3,}', '\n\n', klar).strip()
    links = max(links, len(re.findall(r'https?://', klar)))
    return klar[:MAX_TEXT], links, bool(seite) and not any(t.get_content_type() == 'text/plain' for t in m.walk())


def echtheit(m) -> str:
    """Was der eigene Mailserver über den Absender festgestellt hat (Kopfzeile Authentication-Results): ja | nein | '' (keine Angabe)."""
    # Der empfangende Server setzt seine Angabe ganz oben ein; was darunter steht, kann schon der Absender mitgeschickt haben. Bestätigt ist ein
    # Absender deshalb nur durch die oberste Angabe; ein „nicht bestätigt“ zählt auch aus weiteren Angaben desselben Servers.
    alle = [str(z).lower() for z in (m.get_all('Authentication-Results') or [])]
    if not alle:
        return ''
    server = alle[0].split(';', 1)[0].split()[:1]
    eigene = ' '.join(z for z in alle if z.split(';', 1)[0].split()[:1] == server)
    if re.search(r'\b(dmarc|spf)=(fail|softfail)\b', eigene) or (re.search(r'\bdkim=fail\b', eigene) and 'dkim=pass' not in alle[0]):
        return 'nein'
    return 'ja' if re.search(r'\b(dmarc|dkim|spf)=pass\b', alle[0]) else ''


def spam_bewerten(m, klar: str, links: int, nur_html: bool, gesperrt: list) -> dict:
    """Eigene Bewertung in Punkten mit Gründen (kurz, ohne Inhalte). Ersetzt keinen Spamfilter des Mailanbieters, nutzt aber dessen Kopfzeilen."""
    punkte, gruende = 0, []

    def plus(n: int, grund: str) -> None:
        nonlocal punkte
        punkte += n
        gruende.append(grund)
    if str(m.get('X-Spam-Flag', '')).strip().lower().startswith('y') or str(m.get('X-Spam-Status', '')).strip().lower().startswith('yes'):
        plus(6, 'vom Mailanbieter als Spam markiert')
    elif str(m.get('X-Spam-Level', '')).count('*') >= 5:
        plus(3, 'vom Mailanbieter als verdächtig bewertet')
    echt = echtheit(m)
    if echt == 'nein':
        plus(3, 'Absender nicht bestätigt')
    name, adresse = email.utils.parseaddr(str(m.get('From', '')))
    fremd = re.search(r'[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}', name or '')
    if fremd and fremd.group(0).lower() != adresse.lower():
        plus(3, 'Absendername nennt eine andere Adresse')
    antwort = email.utils.parseaddr(str(m.get('Reply-To', '')))[1]
    if antwort and adresse and antwort.rsplit('@', 1)[-1].lower() != adresse.rsplit('@', 1)[-1].lower():
        plus(2, 'Antwort soll an eine andere Adresse gehen')
    if m.get('List-Unsubscribe') or str(m.get('Precedence', '')).strip().lower() in ('bulk', 'junk', 'list'):
        plus(4, 'Rundschreiben oder Werbung')
    if links > 15:
        plus(3, 'sehr viele Links')
    elif links > 5:
        plus(1, 'viele Links')
    unten = (str(m.get('Subject', '')) + ' ' + klar).lower()
    if any(k in unten for k in KURZLINKS):
        plus(2, 'verkürzte Links')
    worte = sum(1 for w in SPAMWORTE if w in unten)
    if worte:
        plus(min(4, 2 * worte), 'typische Spam-Begriffe')
    if nur_html and len(klar) < 40:
        plus(2, 'kaum Text')
    if not str(m.get('Subject', '')).strip():
        plus(1, 'ohne Betreff')
    if any(g.rsplit('.', 1)[-1].lower() in GESPERRT for g in gesperrt if '.' in g):
        plus(3, 'gefährlicher Anhang')
    return {'punkte': punkte, 'gruende': gruende[:6], 'spam': punkte >= SPAM_AB}


def empfaenger(m) -> list:
    """Adressen, an die die Nachricht ging (An, Kopie, Zustelladresse) – damit die Antwort von derselben Adresse hinausgehen kann."""
    aus = []
    for kopf in ('Delivered-To', 'X-Original-To', 'To', 'Cc'):
        for _, adresse in email.utils.getaddresses([str(w) for w in m.get_all(kopf, [])]):
            adresse = text(adresse, 120).lower()
            if '@' in adresse and adresse not in aus:
                aus.append(adresse)
    return aus[:10]


MARKE = re.compile(rb'ph\.([0-9a-f]{16})\.[0-9a-f]{8}@|X-Praxisherz-Marke:[ \t]*([0-9a-f]{16})', re.I)
DSN_STATUS = re.compile(rb'^Status:[ \t]*([245])\.(\d{1,3})\.(\d{1,3})', re.I | re.M)


def bezug(m) -> str:
    """Marke einer eigenen E-Mail, auf die diese Nachricht antwortet (aus In-Reply-To/References) – '' = keine."""
    for kopf in ('In-Reply-To', 'References'):
        t = MARKE.search(str(m.get(kopf, '')).encode('ascii', 'replace'))
        if t:
            return (t.group(1) or t.group(2)).decode().lower()
    return ''


def zustellfehler(m, roh: bytes) -> dict | None:
    """Ist die Nachricht eine Unzustellbarkeitsmeldung zu einer eigenen E-Mail? Dann {marke, code} (code = Status wie „5.1.1“, '' = unbekannt).

    Erkannt wird nur, was sicher ist: Bericht (multipart/report, delivery-status) oder Absender mailer-daemon/postmaster – und die Marke der
    eigenen E-Mail muss darin stehen. Vorübergehende Verzögerungen (Status 4.x.x, Action delayed) und Zustellbestätigungen zählen nicht."""
    absender = email.utils.parseaddr(str(m.get('From', '')))[1].lower().partition('@')[0]
    bericht = m.get_content_type() == 'multipart/report' and str(m.get_param('report-type', '')).lower() == 'delivery-status'
    if not bericht and absender not in ('mailer-daemon', 'postmaster'):
        return None
    t = MARKE.search(roh[:2 * 1024 * 1024])
    if not t:
        return None
    st = DSN_STATUS.findall(roh[:2 * 1024 * 1024])
    if st and all(k != b'5' for k, _, _ in st):
        return None                                    # nur verzögert oder zugestellt: kein Fehler
    code = next(('.'.join(x.decode() for x in e) for e in st if e[0] == b'5'), '')
    return {'marke': (t.group(1) or t.group(2)).decode().lower(), 'code': code}


DSN_AN = re.compile(rb'^(?:Final|Original)-Recipient:[ \t]*(?:[A-Za-z0-9-]+;)?[ \t]*<?([^\s<>;]+@[^\s<>;]+)>?', re.I | re.M)


def kim_meldung(m, roh: bytes) -> tuple[str, bytes]:
    """Meldung statt Befund? (Art, durchsuchbarer Inhalt); Art: fehler (endgültig oder unklar) | bericht (Verzögerung, Zustell- oder Lesebestätigung) | ''.

    Die Kopfzeile X-KIM-Fehlermeldung bedeutet immer einen Fehler, gleich welcher Wert darin steht. Angehängtes (oft die eigene Nachricht samt PDF) ist nie ein Befund."""
    absender = email.utils.parseaddr(str(m.get('From', '')))[1].lower().partition('@')[0]
    kopf = bool(m.get_all('X-KIM-Fehlermeldung'))
    bericht = m.get_content_type() == 'multipart/report'
    art = str(m.get_param('report-type', '')).lower() if bericht else ''
    if not kopf and not bericht and absender not in ('mailer-daemon', 'postmaster'):
        return '', b''
    ganz = roh[:2 * 1024 * 1024]
    for teil in m.walk():                              # Bericht oder Kopfzeilen können Base64-kodiert sein
        if not teil.is_multipart() and str(teil.get('Content-Transfer-Encoding', '')).strip().lower() in ('base64', 'quoted-printable') and len(ganz) < 4 * 1024 * 1024:
            try:
                ganz += b'\n' + (teil.get_payload(decode=True) or b'')[:256 * 1024]
            except (ValueError, TypeError):
                continue
    if kopf:
        return 'fehler', ganz
    if bericht and art != 'delivery-status':
        return 'bericht', ganz                         # z. B. Lesebestätigung (disposition-notification)
    st = DSN_STATUS.findall(ganz)
    if st and not (re.search(rb'^Action:[ \t]*failed', ganz, re.I | re.M) or any(e[0] == b'5' for e in st)):
        return 'bericht', ganz                         # nur verzögert oder zugestellt
    return 'fehler' if bericht or st or absender == 'mailer-daemon' else '', ganz


def kim_zustellfehler(m, roh: bytes, gesendet: list) -> dict | None:
    """Unzustellbar-Meldung zu einer per KIM gesendeten Nachricht? Dann {kennung, an, code}: Message-ID (sonst '') und Empfänger aus der Meldung.

    „gesendet“ = Message-IDs der eigenen Nachrichten. Es zählen nur Fehlermeldungen (kim_meldung) oder Meldungen von postmaster, die eine eigene
    Message-ID oder einen endgültigen Fehler mit Empfänger nennen – nie eine bloße Verzögerung."""
    art, ganz = kim_meldung(m, roh)
    if not ganz or art == 'bericht':
        return None
    st = DSN_STATUS.findall(ganz)
    endgueltig = re.search(rb'^Action:[ \t]*failed', ganz, re.I | re.M) is not None or any(e[0] == b'5' for e in st)
    kennung = next((str(k) for k in gesendet if len(str(k)) > 5 and str(k).strip('<>').encode('utf-8', 'replace') in ganz), '')
    an = DSN_AN.search(ganz)
    if not kennung and not (endgueltig and an):
        return None
    return {'kennung': kennung, 'an': an.group(1).decode('ascii', 'replace').lower()[:160] if an else '',
            'code': next(('.'.join(x.decode() for x in e) for e in st if e[0] == b'5'), '')}


def dienst_normal(wert) -> str:
    """Dienstkennung zum Vergleichen: klein, ohne Leerzeichen, ä als ae."""
    wert = re.sub(r'\s+', '', str(wert or '')).lower()
    for umlaut, ersatz in (('ä', 'ae'), ('ö', 'oe'), ('ü', 'ue')):
        wert = wert.replace(umlaut, ersatz)
    return wert[:80]


def dienst_passt(kennung: str, liste: list) -> bool:
    return any(kennung.startswith(dienst_normal(d)) for d in liste if d)


def kim_kopf_schlecht(m, name: str, gut: str) -> bool:
    """Ergebnis-Kopfzeile des Clientmoduls: schlecht, sobald eine der Angaben nicht der gute Wert ist (doppelte mit verschiedenen Werten gelten als Fehler)."""
    return any(not text(w, 20).startswith(gut) for w in m.get_all(name) or [] if text(w, 20))


CSV_ARTEN = ('text/csv', 'text/comma-separated-values', 'application/csv')


def messdaten_lesen(m, ziel: str) -> dict:
    """CSV- und PDF-Anhänge eines Messgeräts (Absender von QM genannt): {dateien, zu_gross: [Name], andere: [Name], echt}.

    „andere“ = Anhänge in einem Format, das QM nicht liest (nur der Name, nie der Inhalt)."""
    aus: dict = {'dateien': [], 'zu_gross': [], 'andere': [], 'echt': echtheit(m)}
    for teil in m.walk():
        if teil.is_multipart():
            continue
        name = text(teil.get_filename() or '', 120)
        try:
            inhalt = teil.get_payload(decode=True)
        except (ValueError, TypeError):
            continue
        if not isinstance(inhalt, bytes) or not inhalt or not (name or teil.get_content_disposition() == 'attachment' or teil.get_content_type() in CSV_ARTEN):
            continue
        art = art_von(inhalt)
        if not art and (name.lower().endswith('.csv') or teil.get_content_type() in CSV_ARTEN):
            art = 'csv'
        if art not in ('csv', 'pdf'):
            if not art and name and len(aus['andere']) < 5:
                aus['andere'].append(name)
            continue
        if len(inhalt) > MESSDATEN_MAX or len(aus['dateien']) >= MAX_DATEIEN:
            aus['zu_gross'].append(name or 'Anhang')
            continue
        datei = secrets.token_hex(8) + '.' + art
        with open(os.open(os.path.join(ziel, datei), os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'wb') as f:
            f.write(inhalt)
        aus['dateien'].append({'datei': datei, 'name': name})
    return aus


# Beiwerk: XML, Signaturen, Kalender- und Visitenkarten – der Befund selbst ist ohne sie vollständig zu lesen.
BEIWERK = re.compile(r'\.(?:xml|p7s|ics|vcf|asc|sig)$|^(?:application|text)/(?:\S*xml|(?:x-)?pkcs7-signature|pgp-signature|calendar)$', re.I)


def auswerten(roh: bytes, ziel: str, ohne_dienste: list, mit_brief: bool = False, nur_dienste: list | None = None, mit_text: bool = False,
              messdaten: list | None = None, gesendet: list | None = None, sichere_dienste: list | None = None) -> dict:
    """Eine Nachricht: Absender, Betreff, Zeit, KIM-Dienstkennung und die Anhänge (als Dateien in „ziel“). „mit_brief“ = KIM.

    Stand „dienst“ = gehört der Praxissoftware (Rückmeldungen, Labordaten, DMP …): nicht übernehmen, nie löschen. Was hier nicht ganz übernommen wird,
    steht in „rest“ bzw. „bleibt“: Eine solche Nachricht darf nie gelöscht werden."""
    m = email.message_from_bytes(roh, policy=email.policy.default)
    von = text(email.utils.parseaddr(str(m.get('From', '')))[1], 120)
    try:
        zeit = int(email.utils.parsedate_to_datetime(str(m.get('Date', ''))).timestamp())
    except (TypeError, ValueError, OverflowError):
        zeit = 0
    dienste = [dienst_normal(w) for w in m.get_all('X-KIM-Dienstkennung') or [] if dienst_normal(w)]
    aus = {'von': von, 'betreff': text(m.get('Subject', ''), 150), 'zeit': zeit, 'dienst': text(m.get('X-KIM-Dienstkennung', ''), 80), 'dateien': [], 'stand': 'leer'}
    fremd = any(dienst_passt(d, ohne_dienste) or (nur_dienste and not dienst_passt(d, nur_dienste)) for d in dienste)
    zurueck = kim_zustellfehler(m, roh, gesendet) if gesendet else None
    if zurueck:
        aus.update({'unzustellbar': zurueck, 'fremd': fremd})   # Rückmeldung zu einer eigenen KIM-Nachricht; Stand „leer“ = bleibt im Postfach
        return aus
    if fremd or (mit_brief and fuer_praxissoftware(m)):
        aus['stand'] = 'dienst'
        return aus
    bleibt: list[str] = []
    if mit_brief:
        # Nicht entschlüsselt (Karte nicht gesteckt, Konnektor nicht erreichbar): später noch einmal. Was angehängt ist, ist nicht der Befund.
        if kim_kopf_schlecht(m, 'X-KIM-DecryptionResult', '00'):
            aus['stand'] = 'warten'
            return aus
        meldung = kim_meldung(m, roh)[0]
        if meldung:
            aus['stand'] = 'fehler' if meldung == 'fehler' else 'leer'
            return aus
        if kim_kopf_schlecht(m, 'X-KIM-IntegrityCheckResult', '01'):
            bleibt.append('signatur')
        if len(dienste) > 1 or (dienste and ';' in dienste[0] and sichere_dienste and not dienst_passt(dienste[0], sichere_dienste)):
            bleibt.append('dienst')
        if str(m.get('Auto-Submitted', '')).strip().lower().startswith('auto-replied') or m.get('X-Autoreply') or m.get('X-Autorespond'):
            bleibt.append('antwort')                   # Abwesenheitsnotiz oder Eingangsbestätigung ohne eigene Dienstkennung
    if von and von.lower() in [str(x).lower() for x in (messdaten or [])]:
        werte = messdaten_lesen(m, ziel)
        if werte['dateien'] or werte['zu_gross'] or werte['andere']:
            aus.update({'stand': 'ok', 'messdaten': werte})
            return aus
        # Nachricht ohne solche Anhänge (z. B. eine Warnung des Geräts): wie jede andere
    # Anhänge, die nicht übernommen werden konnten (mehr als MAX_DATEIEN, zu groß): Die Nachricht gilt dann nur als teilweise übernommen
    # und wird nie gelöscht (Stand „teil“), damit nichts verloren geht.
    if mit_text:
        fehler = zustellfehler(m, roh)
        if fehler:
            aus.update({'stand': 'ok', 'fehler': fehler})   # Unzustellbar-Meldung zu einer eigenen Antwort: kein Anliegen, keine Anhänge
            return aus
    ausgelassen, texte = 0, 0
    gesperrt: list[str] = []
    rest: list[str] = []
    bildchen: list[str] = []                           # kleines Bild, aber ausdrücklich angehängt: vielleicht doch kein Logo
    for teil in m.walk():
        if teil.is_multipart():
            continue
        name = text(teil.get_filename() or '', 120)
        anhang = teil.get_content_disposition() == 'attachment'
        try:
            inhalt = teil.get_payload(decode=True)
        except (ValueError, TypeError):
            inhalt = None
        if not isinstance(inhalt, bytes):
            rest.append(name or teil.get_content_type())
            continue
        if not inhalt:
            continue
        if len(inhalt) > MAX_DATEI:
            if name or anhang or art_von(inhalt):
                ausgelassen += 1
            else:
                rest.append(teil.get_content_type())
            continue
        if mit_brief and 'brief' not in aus and inhalt.lstrip()[:1] == b'<':
            brief = brief_lesen(inhalt)
            if brief:
                aus['brief'] = brief
                continue
        art = art_von(inhalt)
        if not art or (art != 'pdf' and len(inhalt) < BILD_MIN):
            if art:
                if anhang and not teil.get('Content-ID'):
                    bildchen.append(name or teil.get_content_type())
            elif not name and not anhang and teil.get_content_type() in ('text/plain', 'text/html'):
                texte += teil.get_content_type() == 'text/plain' and bool(inhalt.strip())
            else:
                rest.append(name or teil.get_content_type())
                # Für Anliegen: Namen der Anhänge merken, die nicht angenommen werden (alles außer PDF und Bildern) – ohne sie zu speichern.
                if mit_text and name and len(gesperrt) < 10:
                    gesperrt.append(name[:80])
            continue
        if len(aus['dateien']) >= MAX_DATEIEN:
            ausgelassen += 1
            continue
        datei = secrets.token_hex(8) + '.' + art
        with open(os.open(os.path.join(ziel, datei), os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'wb') as f:
            f.write(inhalt)
        aus['dateien'].append({'datei': datei, 'name': name})
    if rest or bildchen:
        bleibt.append('rest')
        aus['rest'] = [r[:80] for r in (rest + bildchen)[:10]]
    klar, links, nur_html = reiner_text(m) if mit_text or aus['dateien'] else ('', 0, False)
    if texte > 1 or len(klar) >= MAX_TEXT:
        bleibt.append('text')                          # gezeigt wird nur der erste Text, höchstens MAX_TEXT Zeichen
    if bleibt:
        aus['bleibt'] = bleibt
    if mit_text:
        aus.update({'text': klar, 'gesperrt': gesperrt, 'echt': echtheit(m), 'spam': spam_bewerten(m, klar, links, nur_html, gesperrt),
                    'name': text(email.utils.parseaddr(str(m.get('From', '')))[0], 80), 'antwort_id': text(m.get('Message-ID', ''), 200),
                    'an': empfaenger(m), 'bezug': bezug(m)})
        if klar and not aus['dateien'] and not ausgelassen:
            aus['stand'] = 'ok'              # Nachricht ohne Anhang ist für Anliegen vollständig
            return aus
    elif klar:
        aus['nachricht'] = klar
    # KIM: Ein weiterer Anhang mit eigenem Inhalt (Word, TIFF …) fehlt im Posteingang, das soll jemand sehen. Bei E-Mails steht es nur am Dokument.
    if ausgelassen or (mit_brief and any(not BEIWERK.search(r) for r in rest)):
        aus['stand'] = 'teil'
        aus['ausgelassen'] = ausgelassen
    elif aus['dateien']:
        aus['stand'] = 'ok'
    return aus


# ---- Abruf --------------------------------------------------------------------------------------------------------
def zeile(a: dict, was: dict) -> None:
    if a.get('zeilen'):
        print(json.dumps(was), flush=True)


def fertig(aus: dict, a: dict, n: dict) -> None:
    """Eine Nachricht ist ganz ausgewertet: sofort weitergeben (zeilen) oder ins Ergebnis."""
    if a.get('zeilen'):
        zeile(a, {'nachricht': n})
    else:
        aus['nachrichten'].append(n)


def holen(aus: dict, a: dict, kennung: str, laden) -> None:
    """Eine Nachricht laden und auswerten. Scheitert nur sie, geht es mit der nächsten weiter; ohne Ergebniszeile zählt das Modul einen Fehlversuch."""
    zeile(a, {'beginnt': kennung})
    try:
        roh = laden()
    except poplib.error_proto as e:
        if e.args and isinstance(e.args[0], bytes) and e.args[0].startswith(b'-ERR'):
            return                                     # der Server gibt genau diese Nachricht nicht heraus; die Verbindung ist in Ordnung
        raise
    if roh is None:
        return
    try:
        n = auswerten(roh, a['ziel'], a.get('ohne_dienste') or [], bool(a.get('kim')), a.get('nur_dienste') or [], bool(a.get('mit_text')),
                      a.get('messdaten') or [], a.get('gesendet') or [], a.get('sichere_dienste') or [])
    except OSError:
        return                                         # Anhang ließ sich nicht ablegen (Speicherplatz): später noch einmal
    except Exception:                                  # Aufbau, an dem das Lesen scheitert: nie den ganzen Abruf aufhalten
        n = {'stand': 'defekt', 'von': '', 'betreff': '', 'zeit': 0, 'dienst': '', 'dateien': []}
    fertig(aus, a, {'kennung': kennung, **n})


ZU_GROSS = {'stand': 'gross', 'von': '', 'betreff': '', 'zeit': 0, 'dienst': '', 'dateien': []}


def auswahl(a: dict, kennungen: list, weg: set) -> list:
    """Welche Nachrichten dieser Lauf holt: neue der Reihe nach, zuletzt die, an denen es schon scheiterte – so hält keine die anderen auf."""
    kennt, spaet = set(a.get('kennt') or []), set(a.get('zuletzt') or [])
    offen = [k for k in kennungen if k not in kennt and k not in weg]
    offen.sort(key=lambda k: k in spaet)
    return offen[:max(0, int(a.get('max') or MAX_JE_LAUF))]


def zeit_um(a: dict) -> bool:
    return bool(a.get('frist')) and time.monotonic() - START > float(a['frist'])


START = time.monotonic()


def pop3(v, a: dict, modus: str) -> dict:
    nummer: dict[str, int] = {}
    doppelt = set()
    for z in v.uidl()[1]:
        nr, _, uid = z.decode('latin-1').partition(' ')
        uid = uid.strip()[:200]
        if uid and uid in nummer:
            doppelt.add(uid)                           # zwei Nachrichten mit derselben Kennung: nie löschen, sonst ginge die zweite ungelesen verloren
        elif uid:
            nummer[uid] = int(nr)
    aus = {'alle': list(nummer), 'nachrichten': [], 'geloescht': []}
    if modus != 'abruf':
        return aus
    groesse = {int(z.split()[0]): int(z.split()[1]) for z in v.list()[1]}
    weg = set(a.get('weg') or [])
    for uid, nr in nummer.items():
        if uid in weg and uid not in doppelt:
            try:
                v.dele(nr)
            except poplib.error_proto as e:
                if not (e.args and isinstance(e.args[0], bytes) and e.args[0].startswith(b'-ERR')):
                    raise
                continue
            aus['geloescht'].append(uid)
    for i, uid in enumerate(auswahl(a, sorted(nummer, key=lambda u: nummer[u]), weg)):
        if i and zeit_um(a):
            break
        nr = nummer[uid]
        if groesse.get(nr, 0) > MAX_NACHRICHT:
            fertig(aus, a, {'kennung': uid, **ZU_GROSS})
            continue
        holen(aus, a, uid, lambda nr=nr: b'\r\n'.join(v.retr(nr)[1]))
    return aus


SPAM_NAMEN = ('Spam', 'Junk', 'INBOX.Spam', 'INBOX.Junk', 'INBOX/Spam', 'INBOX/Junk', 'Junk-E-Mail', 'Junk E-Mail', 'Junk-E-mail', 'Bulk Mail', '[Gmail]/Spam')
LIST_ZEILE = re.compile(rb'^\((?P<f>[^)]*)\) (?:"(?:[^"\\]|\\.)*"|NIL) (?P<n>"(?:[^"\\]|\\.)*"|[^\s"]+)$')


def quote(ordner: str) -> str:
    return '"' + ordner.replace('\\', '\\\\').replace('"', '\\"') + '"'


def ordner_liste(v) -> list[tuple[str, str]]:
    """Alle Ordner als (Markierungen, Name) – Namen so, wie der Server sie nennt (modifiziertes UTF-7 bleibt unverändert)."""
    typ, daten = v.list()
    aus = []
    for z in (daten or []) if typ == 'OK' else []:
        m = LIST_ZEILE.match(z) if isinstance(z, bytes) else None
        if not m:
            continue
        name = m.group('n').decode('utf-8', 'replace')
        if name.startswith('"'):
            name = re.sub(r'\\(.)', r'\1', name[1:-1])
        aus.append((m.group('f').decode('ascii', 'replace').lower(), name))
    return aus


def junk_finden(v) -> str:
    """Spamordner des Postfachs: zuerst die Markierung \\Junk (RFC 6154), dann übliche Namen."""
    alle = ordner_liste(v)
    for f, name in alle:
        if '\\junk' in f.split():
            return name
    namen = {n.lower(): n for _, n in alle}
    for kandidat in SPAM_NAMEN:
        if kandidat.lower() in namen:
            return namen[kandidat.lower()]
    return ''


def uid_finden(v, msgid: str, kennung: str, vor: str) -> int | None:
    """UID einer Nachricht im gewählten Ordner: über die Message-ID, sonst über die Kennung (nur bei gleicher UIDVALIDITY)."""
    if msgid and re.fullmatch(r'<[^<>\s"\\]{1,250}>', msgid):
        typ, daten = v.uid('SEARCH', None, 'HEADER', 'Message-ID', '"' + msgid + '"')
        uids = [int(u) for u in (daten[0] or b'').split()] if typ == 'OK' and daten else []
        if uids:
            return uids[-1]
    if kennung.startswith(vor) and kennung[len(vor):].isdigit():
        typ, daten = v.uid('SEARCH', None, 'UID', kennung[len(vor):])
        uids = [int(u) for u in (daten[0] or b'').split()] if typ == 'OK' and daten else []
        if uids:
            return uids[0]
    return None


def verschieben(v, a: dict) -> dict:
    """Nachrichten auf dem Server in einen anderen Ordner legen (UID MOVE, sonst kopieren und im alten Ordner löschen)."""
    aus = {'erledigt': [], 'fehlt': [], 'ziel': {}}
    typ, daten = v.capability()   # nach der Anmeldung neu fragen: manche Server nennen MOVE erst dann
    kann_move = typ == 'OK' and b'MOVE' in b' '.join(d for d in (daten or []) if isinstance(d, bytes)).upper().split()
    junk = None
    for j in (a.get('auftraege') or [])[:50]:
        if not isinstance(j, dict):
            continue
        jid, von, nach = str(j.get('id') or ''), str(j.get('von') or ''), str(j.get('nach') or '')
        if not nach and j.get('nach_spam'):
            junk = junk_finden(v) if junk is None else junk
            if not junk:
                raise Fehler('Im Postfach wurde kein Spamordner gefunden. Bitte den Namen des Ordners eintragen.')
            nach = junk
        if not jid or not von or not nach:
            continue
        aus['ziel'][jid] = nach
        if von == nach:
            aus['erledigt'].append(jid)
            continue
        typ, _ = v.select(quote(von), readonly=False)
        if typ != 'OK':
            aus['fehlt'].append(jid)
            continue
        gueltig = (v.response('UIDVALIDITY')[1] or [b''])[0]
        vor = (gueltig.decode('ascii', 'replace') if isinstance(gueltig, bytes) else '0') + '.'
        uid = uid_finden(v, str(j.get('msgid') or ''), str(j.get('kennung') or ''), vor)
        if uid is None:
            aus['fehlt'].append(jid)
            continue
        if kann_move:
            typ, _ = v.uid('MOVE', str(uid), quote(nach))
        else:
            typ, _ = v.uid('COPY', str(uid), quote(nach))
            if typ == 'OK':
                v.uid('STORE', str(uid), '+FLAGS.SILENT', '(\\Deleted)')
                v.expunge()
        if typ != 'OK':
            raise Fehler('Der Server hat das Verschieben abgelehnt (Name des Spamordners prüfen).')
        aus['erledigt'].append(jid)
    return aus


def imap(v, a: dict, modus: str) -> dict:
    ordner = str(a.get('ordner') or '')
    if not ordner and a.get('spam_suchen'):
        ordner = junk_finden(v)
        if not ordner:
            raise Fehler('Im Postfach wurde kein Spamordner gefunden. Bitte den Namen des Ordners eintragen.')
    ordner = ordner or 'INBOX'
    weg = set(a.get('weg') or [])
    typ, _ = v.select(quote(ordner), readonly=not weg)
    if typ != 'OK':
        raise Fehler('Der Ordner des Postfachs wurde nicht gefunden.')
    gueltig = (v.response('UIDVALIDITY')[1] or [b''])[0]
    vor = (gueltig.decode('ascii', 'replace') if isinstance(gueltig, bytes) else '0') + '.'
    typ, daten = v.uid('SEARCH', None, 'ALL')
    uids = [int(u) for u in (daten[0] or b'').split()] if typ == 'OK' else []
    aus = {'alle': [vor + str(u) for u in uids], 'nachrichten': [], 'geloescht': [], 'ordner': ordner}
    if modus != 'abruf':
        return aus
    gemerkt = []
    for u in uids:
        if vor + str(u) in weg and v.uid('STORE', str(u), '+FLAGS.SILENT', '(\\Deleted)')[0] == 'OK':
            gemerkt.append(vor + str(u))
    if gemerkt and v.expunge()[0] == 'OK':
        aus['geloescht'] = gemerkt
    for i, k in enumerate(auswahl(a, aus['alle'], weg)):
        if i and zeit_um(a):
            break
        u = k[len(vor):]
        typ, daten = v.uid('FETCH', u, '(RFC822.SIZE)')
        gross = re.search(rb'RFC822\.SIZE (\d+)', daten[0] if typ == 'OK' and daten and isinstance(daten[0], bytes) else b'')
        if gross and int(gross.group(1)) > MAX_NACHRICHT:
            fertig(aus, a, {'kennung': k, **ZU_GROSS})
            continue

        def laden(u=u):
            typ, daten = v.uid('FETCH', u, '(BODY.PEEK[])')
            return next((t[1] for t in daten if isinstance(t, tuple) and len(t) > 1), None) if typ == 'OK' else None
        holen(aus, a, k, laden)
    return aus


def lauf(a: dict) -> dict:
    modus = a.get('modus')
    if modus == 'senden':
        return senden(a)
    if modus == 'verschieben' and a.get('protokoll') != 'imap':
        raise Fehler('Verschieben geht nur mit IMAP.')
    if modus not in ('test', 'liste', 'abruf', 'verschieben') or a.get('protokoll') not in ('imap', 'pop3') or a.get('sicher') not in ('tls', 'starttls', 'ohne'):
        raise Fehler('Auftrag unvollständig.')
    if modus == 'abruf' and not os.path.isdir(str(a.get('ziel') or '')):
        raise Fehler('Zielordner fehlt.')
    v = verbinden(a)
    zu = False
    try:
        aus = verschieben(v, a) if modus == 'verschieben' else pop3(v, a, modus) if a['protokoll'] == 'pop3' else imap(v, a, modus)
        if aus.get('geloescht') and a['protokoll'] == 'pop3':
            # POP3 löscht erst beim Abmelden: Scheitert es, ist nichts gelöscht, und der nächste Abruf versucht es noch einmal.
            zu = True
            try:
                v.quit()
            except (OSError, poplib.error_proto):
                aus['geloescht'] = []
    except (poplib.error_proto, imaplib.IMAP4.error) as e:
        raise Fehler('Der Server hat den Abruf abgelehnt.') from e
    except OSError as e:
        raise Fehler('Die Verbindung brach beim Abruf ab.') from e
    finally:
        try:
            if not zu:
                v.quit() if a['protokoll'] == 'pop3' else v.logout()
        except (OSError, poplib.error_proto, imaplib.IMAP4.error):
            pass
    return {'ok': True, **aus}


# ---- Senden (KIM) --------------------------------------------------------------------------------------------------
MAX_SENDEN = 15 * 1024 * 1024    # ganze Nachricht; ältere Clientmodule nehmen nicht mehr an
ADRESSE = re.compile(r'^[A-Za-z0-9._+-]{1,64}@[A-Za-z0-9.-]{3,190}$')


def senden(a: dict) -> dict:
    """Eine Nachricht mit einer PDF per SMTP an das KIM-Clientmodul geben. Liefert die Message-ID (zum Zuordnen einer Rückmeldung)."""
    host, port, sicher, abdruck = str(a.get('host') or ''), int(a.get('port') or 0), a.get('sicher'), str(a.get('abdruck') or '')
    von, an = str(a.get('von') or ''), str(a.get('an') or '')
    if not host or not 1 <= port <= 65535 or sicher not in ('tls', 'starttls', 'ohne') or not ADRESSE.match(von) or not ADRESSE.match(an):
        raise Fehler('Auftrag unvollständig.')
    pfad = str(a.get('datei') or '')
    try:
        with open(pfad, 'rb') as f:
            pdf = f.read(MAX_SENDEN + 1)
    except OSError as e:
        raise Fehler('Das Dokument ließ sich nicht lesen.') from e
    if not pdf.startswith(b'%PDF-'):
        raise Fehler('Das Dokument ist keine PDF-Datei.')
    m = email.message.EmailMessage(policy=email.policy.SMTP)
    m['From'], m['To'] = von, an
    m['Subject'] = text(a.get('betreff'), 200) or 'Dokument'
    m['Date'] = email.utils.formatdate(localtime=True)
    kennung = email.utils.make_msgid(domain=von.split('@', 1)[1])
    m['Message-ID'] = kennung
    dienst = text(a.get('dienst'), 80)
    if dienst:
        m['X-KIM-Dienstkennung'] = dienst
    m.set_content(str(a.get('text') or '')[:20000] or ' ')
    name = re.sub(r'[^A-Za-z0-9._-]', '_', text(a.get('datei_name'), 80)) or 'Dokument.pdf'
    m.add_attachment(pdf, maintype='application', subtype='pdf', filename=name if name.lower().endswith('.pdf') else name + '.pdf')
    roh = m.as_bytes()
    if len(roh) > MAX_SENDEN:
        raise Fehler('Das Dokument ist für KIM zu groß (höchstens etwa 10 MB als PDF).')
    if sicher == 'ohne':
        nur_praxisnetz(host, port)
    ctx = kontext(abdruck)
    try:
        v = smtplib.SMTP_SSL(host, port, timeout=ZEIT, context=ctx) if sicher == 'tls' else smtplib.SMTP(host, port, timeout=ZEIT)
        if sicher == 'starttls':
            v.starttls(context=ctx)
    except ssl.SSLCertVerificationError as e:
        raise Zertifikat('') from e
    except (OSError, smtplib.SMTPException) as e:
        raise Fehler('Das KIM-Clientmodul ist zum Senden nicht erreichbar (Adresse, SMTP-Port und Verschlüsselung prüfen).') from e
    try:
        if sicher != 'ohne':
            abdruck_pruefen(v.sock, abdruck)
        try:
            v.ehlo()
            v.login(str(a.get('nutzer') or ''), str(a.get('passwort') or ''))
        except smtplib.SMTPNotSupportedError:
            pass                                   # Clientmodul ohne Anmeldung am SMTP-Port
        except smtplib.SMTPAuthenticationError as e:
            raise Fehler('Die Anmeldung zum Senden wurde abgelehnt (Mailserver des Anbieters für den Versand, Mandant, Client und Arbeitsplatz prüfen).') from e
        try:
            abgelehnt = v.sendmail(von, [an], roh)
        except smtplib.SMTPRecipientsRefused as e:
            raise Fehler('Der Empfänger wurde abgelehnt (KIM-Adresse prüfen; sie muss im Verzeichnis der Telematik stehen).') from e
        except smtplib.SMTPResponseException as e:
            grund = (e.smtp_error.decode('utf-8', 'replace') if isinstance(e.smtp_error, bytes) else str(e.smtp_error))[:200]
            raise Fehler(f'Das KIM-Clientmodul hat die Nachricht abgelehnt ({e.smtp_code}): {grund}') from e
        if abgelehnt:
            raise Fehler('Der Empfänger wurde abgelehnt (KIM-Adresse prüfen).')
    except (OSError, smtplib.SMTPServerDisconnected) as e:
        raise Fehler('Die Verbindung zum KIM-Clientmodul brach beim Senden ab.') from e
    finally:
        try:
            v.quit()
        except (OSError, smtplib.SMTPException):
            pass
    return {'ok': True, 'kennung': kennung}


def main() -> int:
    try:
        auftrag = json.loads(sys.stdin.read(4 * 1024 * 1024))
        if not isinstance(auftrag, dict):
            raise ValueError
    except ValueError:
        print(json.dumps({'ok': False, 'fehler': 'Auftrag nicht lesbar.'}))
        return 2
    socket.setdefaulttimeout(ZEIT)
    try:
        print(json.dumps(lauf(auftrag)))
        return 0
    except Zertifikat as e:
        print(json.dumps({'ok': False, 'zertifikat': str(e.args[0]), 'fehler': 'Das Zertifikat des Servers ist nicht öffentlich beglaubigt oder hat sich geändert.'}))
    except Belegt as e:
        print(json.dumps({'ok': False, 'belegt': True, 'fehler': str(e)}))
    except Fehler as e:
        print(json.dumps({'ok': False, 'fehler': str(e)}))
    return 1


if __name__ == '__main__':
    sys.exit(main())
