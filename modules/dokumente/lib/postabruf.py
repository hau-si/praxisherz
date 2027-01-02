#!/usr/bin/python3
"""Praxisherz, Modul dokumente: ein Postfach abrufen (E-Mail per IMAP oder POP3, KIM über das KIM-Clientmodul per POP3).

Der Auftrag kommt als JSON über die Standardeingabe (mit Passwort – nie als Argument, nie ins Protokoll), das Ergebnis geht als JSON
auf die Standardausgabe. Anhänge (E-Mail: PDF, JPEG, PNG; KIM: alle) legt das Programm in den Ordner „ziel“; alles Weitere (Posteingang, Merkliste)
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
          → {ok, erledigt: [id …], fehlt: [id …], ziel: {id: Ordner}}. Leeres „nach“ mit nach_spam = Spamordner suchen. Gesucht wird über die Message-ID im Ordner „von“,
          sonst über die Kennung (UIDVALIDITY.UID).
Senden (KIM über das Clientmodul, das signiert und verschlüsselt): {modus: senden, host, port (SMTP des Clientmoduls), sicher, abdruck,
          nutzer, passwort, von, an, betreff, text, datei (Pfad der PDF; leer = nur Text), datei_name, dienst (X-KIM-Dienstkennung),
          antwort_auf, bezuege, kennung (Message-IDs)} → {ok, kennung}; unklar = true: vielleicht gesendet, nie von selbst noch einmal
Ergebnis: {ok, fehler, belegt, zertifikat, alle: [kennung …], nachrichten: [{kennung, stand, von, betreff, zeit, dienst, dateien: [{datei, name}]}],
           geloescht: [kennung …]}
           Bei KIM trägt eine Datei zusätzlich „typ“ (MIME-Typ) und „beiwerk“ (true = gehört zu einem anderen Anhang: XML des Arztbriefs, Signatur …); was weder
           PDF noch JPEG noch PNG ist, endet auf .bin.
Stand einer Nachricht: ok | teil (Anhänge fehlen) | leer (nichts für den Posteingang) | gross | dienst (gehört der Praxissoftware) | warten (nicht entschlüsselt) |
           fehler (Fehlermeldung des Clientmoduls oder Mailservers) | defekt (nicht lesbar). „bleibt“ = Gründe, warum sie trotz „ok“ nicht gelöscht werden darf
           (rest, dienst, antwort, signatur, text, daten); „rest“ = Namen nicht übernommener Anhänge; „nachricht“ = Text der Nachricht zu den Dateien.
           KIM: „nurtext“ = die ganze Nachricht ist dieser Text (Stand „leer“, siehe kim_nur_text); „name“, „antwort_id“, „bezuege“ für eine Antwort.
"""
import email
import email.errors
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
import urllib.parse
import xml.etree.ElementTree as ET

ZEIT = 25                        # Sekunden je Netzschritt
MAX_NACHRICHT = 45 * 1024 * 1024
MAX_DATEI = 30 * 1024 * 1024
MAX_DATEIEN = 10
MAX_DATEIEN_KIM = 40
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
        if tag == 'body':
            self.aus = 0                               # Kopf ohne </head>: gültig, und der Text beginnt hier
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
        aus['dateien'].append({'datei': ablegen(ziel, inhalt, art), 'name': name})
    return aus


# Beiwerk: XML, Signaturen, Kalender- und Visitenkarten – der Befund selbst ist ohne sie vollständig zu lesen.
BEIWERK_NAME = re.compile(r'\.(?:xml|xslt?|p7s|ics|vcf|asc|sig)$', re.I)
BEIWERK_TYP = re.compile(r'^(?:application|text)/(?:xml|xslt\+xml|(?:x-)?pkcs7-signature|pgp-signature|calendar|(?:x-)?vcard)$', re.I)
SIGNATUR = re.compile(r'\.(?:p7s|asc|sig|xslt?)$|signature$', re.I)
SIGNATUR_MAX = 30 * 1024         # größer: vielleicht steckt das unterschriebene Dokument selbst darin
# Verschlüsselt oder nur ein Verweis: Damit kann hier niemand etwas anfangen, die Nachricht bleibt im Postfach
VERSCHLOSSEN = re.compile(r'^(?:application/(?:x-)?pkcs7-mime|application/pgp-encrypted|message/(?:external-body|partial)|multipart/encrypted)$', re.I)
# Datensatz für die Praxissoftware (zum Beispiel elektronische Ersatzbescheinigung), auch wenn die Dienstkennung ihn nicht nennt
FHIR = re.compile(rb'<(?:\w+:)?Bundle\b[^>]{0,500}hl7\.org/fhir')
ENDUNGEN = {'text/plain': '.txt', 'text/html': '.html', 'text/csv': '.csv', 'text/rtf': '.rtf', 'application/rtf': '.rtf', 'text/xml': '.xml', 'application/xml': '.xml',
            'text/calendar': '.ics', 'text/vcard': '.vcf', 'image/tiff': '.tif', 'application/pkcs7-signature': '.p7s', 'application/zip': '.zip', 'application/msword': '.doc'}


def ablegen(ziel: str, inhalt: bytes, endung: str) -> str:
    datei = secrets.token_hex(8) + '.' + endung
    with open(os.open(os.path.join(ziel, datei), os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'wb') as f:
        f.write(inhalt)
    return datei


def beschaedigt(teil) -> bool:
    """Kam der Inhalt verstümmelt an (Base64 abgeschnitten oder mit fremden Zeichen)? Nach get_payload(decode=True) fragen."""
    for d in teil.defects:
        if isinstance(d, (email.errors.InvalidBase64PaddingDefect, email.errors.InvalidBase64LengthDefect)):
            return True
        if isinstance(d, email.errors.InvalidBase64CharactersDefect) and re.search(r'[^A-Za-z0-9+/=\s]', str(teil.get_payload())):
            return True                                # Leerzeichen am Zeilenende schaden nicht
    return False


def teil_text(teil) -> tuple[str, bool]:
    """(Text, vollständig lesbar). Ohne oder mit falscher Angabe des Zeichensatzes: UTF-8, sonst Windows-1252."""
    try:
        roh = teil.get_payload(decode=True)
    except (ValueError, TypeError):
        roh = None
    if not isinstance(roh, bytes):
        return '', False
    gut = not beschaedigt(teil)
    angabe = str(teil.get_param('charset') or '').strip().lower()
    if not angabe and teil.get_content_type() == 'text/html':
        im_kopf = re.search(rb'charset\s*=\s*["\']?\s*([A-Za-z0-9_-]{1,30})', roh[:4000])
        angabe = im_kopf[1].decode().lower() if im_kopf else ''
    for satz in dict.fromkeys(['cp1252' if angabe in ('iso-8859-1', 'latin-1', 'latin1') else angabe, 'utf-8', 'cp1252', angabe]):
        if satz:
            try:
                return roh.decode(satz), gut
            except (LookupError, ValueError):
                pass
    return roh.decode('utf-8', 'replace'), False


def ist_text(teil) -> bool:
    """Gehört zum Text der Nachricht (kein Anhang)."""
    return teil.get_content_type() in ('text/plain', 'text/html') and teil.get_content_disposition() != 'attachment' and not teil.get_filename()


def kim_text(m, koepfe: bool = False) -> tuple[str, set, bool]:
    """(ganzer Text der Nachricht, im HTML gezeigte Bilder als Content-ID, ob etwas davon fehlt). Anders als reiner_text() nimmt es jeden Textteil, auch aus
    weitergeleiteten Nachrichten, denn danach wird die KIM-Nachricht gelöscht. HTML zählt nicht, wenn derselbe Text daneben schon ohne Formatierung steht.
    koepfe: vor einer weitergeleiteten Nachricht steht, von wem und wann sie war (sonst liegt sie als Beilage daneben)."""
    stuecke: list[str] = []
    bilder: set[str] = set()
    fehlt = False

    def gehe(teil, daneben: set) -> None:
        nonlocal fehlt
        if teil.is_multipart():
            kinder = teil.get_payload()
            if teil.get_content_type() == 'multipart/alternative':
                daneben = {w for k in kinder if not k.is_multipart() and k.get_content_type() == 'text/plain' and ist_text(k) for w in worte(teil_text(k)[0])}
            elif teil.get_content_type() == 'message/rfc822':
                daneben = set()
                if koepfe and kinder:
                    angaben = [(wort, text(kinder[0].get(kopf), 300)) for kopf, wort in (('From', 'Von'), ('Date', 'Datum'), ('Subject', 'Betreff'))]
                    stuecke.append('\n'.join(['Weitergeleitete Nachricht', *(f'{wort}: {wert}' for wort, wert in angaben if wert)]))
            for k in kinder:
                gehe(k, daneben)
            return
        if not ist_text(teil):
            return
        klar, gut = teil_text(teil)
        fehlt = fehlt or not gut
        if teil.get_content_type() == 'text/html':
            bilder.update(urllib.parse.unquote(html.unescape(c)) for c in re.findall(r'cid:([^"\'\s>)]{1,200})', klar, re.I))
            p = _OhneTags()
            p.feed(klar)
            p.close()
            seite, klar = klar, ''.join(p.teile)
            # Nichts Lesbares gefunden, obwohl zwischen den Tags etwas steht: nicht so tun, als wäre die Nachricht leer
            if not worte(klar) and worte(re.sub(r'<(style|script|title)\b.*?</\1\s*>|<!--.*?-->|<[^>]*>|&nbsp;', ' ', seite[:200000], flags=re.I | re.S)):
                fehlt = True
            alle = worte(klar)
            mehr = len(alle - daneben)
            if daneben and mehr < 3 and mehr * 10 <= len(alle):
                return                                 # steht schon da; ein Platzhalter („kann kein HTML anzeigen“) zählt nicht als derselbe Text
        klar = re.sub(r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]', '', klar.replace('\r\n', '\n').replace('\r', '\n'))
        klar = re.sub(r'\n{3,}', '\n\n', re.sub(r' *\n *', '\n', re.sub(r'[ \t\xa0]+', ' ', klar))).strip()
        if klar and klar not in stuecke:
            stuecke.append(klar)
    gehe(m, set())
    return '\n\n'.join(stuecke), bilder, fehlt


def worte(klar: str) -> set:
    return set(re.findall(r'\w+', klar.lower()))


# Reiner Text mit diesen Kennungen (oder ganz ohne) hat ein Mensch geschrieben; manche Praxisprogramme setzen keine oder die des Arztbriefs
TEXT_DIENSTE = ('kim-mail;default', 'arztbrief;vhitg', 'earztbrief;vhitg')
# Lese- und Empfangsbestätigungen, die nur aus Text bestehen: gehören der Praxissoftware, kein Anliegen
BESTAETIGUNG = re.compile(r'\s*(?:(?:gelesen|read|zugestellt|delivered)\s*:|'
                          r'(?:lese|empfangs|eingangs|zustell|zustellungs)best(?:ä|ae|a\u0308)tigung|read receipt|delivery receipt)', re.I)


def kim_nur_text(m, dienste: list, aus: dict) -> None:
    """Besteht die Nachricht ganz aus Text (freie KIM-Mail eines Menschen)? Dann steht er in aus['nurtext'], und das Modul darf sie als Anliegen ins Telefon geben.

    Aufgerufen nach kim_anhaenge(), ohne Dateien und ohne Grund zum Liegenlassen. Im Zweifel nicht: Dann bleibt sie im Postfach wie bisher. Der Stand bleibt „leer“."""
    if len(dienste) > 1 or (dienste and not dienste[0].startswith(TEXT_DIENSTE)) or str(m.get('Auto-Submitted') or 'no').strip().lower() != 'no':
        return
    if email.utils.parseaddr(str(m.get('From', '')))[1].lower().partition('@')[0] in ('mailer-daemon', 'postmaster'):
        return
    if BESTAETIGUNG.match(text(m.get('Subject', ''), 200)):
        return
    klar, gezeigt, luecke = kim_text(m, koepfe=True)
    if luecke or not worte(kim_text(m)[0]):
        return
    betreff = text(m.get('Subject', ''), 1000)
    if len(betreff) > 150:
        klar = f'Betreff: {betreff}\n\n{klar}'             # am Anliegen steht er gekürzt
    bilder = any(art_von(t.get_payload(decode=True) or b'') for t in m.walk() if not t.is_multipart() and not ist_text(t))
    if bilder:
        klar += '\n\n[Diese Nachricht zeigt im Text ein kleines Bild. Es steht hier nicht, die Nachricht bleibt deshalb im KIM-Postfach.]'
    if len(klar) <= MAX_TEXT:
        aus['nurtext'] = klar
        if bilder:
            aus['bleibt'] = ['bild']


def kim_anhaenge(m, ziel: str, aus: dict) -> None:
    """Jeden Anhang einer KIM-Nachricht als Datei weitergeben und dateien, brief, nachricht, rest, ausgelassen und stand setzen.

    Vollständig („ok“) ist sie nur, wenn wirklich alles in „ziel“ liegt oder im Text steht; sonst „teil“, dann bleibt sie im Postfach."""
    rest: list[str] = []
    ausgelassen = 0
    fhir = False
    liste: list[dict] = []                             # {inhalt, name, typ, art, beiwerk, cda}
    klar, gezeigt, luecke = kim_text(m)
    for teil in m.walk():
        typ = teil.get_content_type().lower()
        if any(isinstance(d, email.errors.CloseBoundaryNotFoundDefect) for d in teil.defects):
            rest.append('Ende der Nachricht')          # abgeschnitten angekommen: Was danach kam, weiß niemand
        name = text(teil.get_filename() or '', 120)
        if VERSCHLOSSEN.match(typ) or name.lower().endswith('.p7m'):
            rest.append(name or typ)
            continue
        if typ == 'message/rfc822':
            # Weitergeleitete Nachricht: Text und Anhänge werden einzeln übernommen, das Ganze (mit Absender und Datum) als Beilage
            try:
                inhalt = teil.get_payload(0).as_bytes()
            except Exception:                          # Kopfzeilen, die sich nicht wieder zusammensetzen lassen
                rest.append(name or 'weitergeleitete Nachricht')
                continue
            liste.append({'inhalt': inhalt, 'name': name or 'Weitergeleitete Nachricht.eml', 'typ': typ, 'art': '', 'beiwerk': True, 'cda': None, 'eml': True})
            continue
        if teil.is_multipart() or ist_text(teil):
            continue
        try:
            inhalt = teil.get_payload(decode=True)
        except (ValueError, TypeError):
            inhalt = None
        if not isinstance(inhalt, bytes):
            rest.append(name or typ)
            continue
        kaputt = beschaedigt(teil)
        if kaputt or (not inhalt and (name or teil.get_content_disposition() == 'attachment' or not typ.startswith('text/'))):
            rest.append(name or typ)                   # leer oder verstümmelt angekommen: nie so tun, als wäre nichts gewesen
        if not inhalt:
            continue
        art = art_von(inhalt)
        if art in ('jpg', 'png') and len(inhalt) < BILD_MIN and str(teil.get('Content-ID', '')).strip().strip('<>') in gezeigt:
            continue                                   # Logo im Text der Nachricht
        if not name and not art:
            name = 'Anhang' + ENDUNGEN.get(typ, '')
        if FHIR.search(inhalt[:2000]):
            fhir = True
        cda = None
        if inhalt.lstrip(b'\xef\xbb\xbf \t\r\n')[:1] == b'<' and b'ClinicalDocument' in inhalt[:4000]:
            cda = brief_lesen(inhalt) or {}
        beiwerk = not art and bool(BEIWERK_NAME.search(name) if '.' in name else BEIWERK_TYP.match(typ))
        liste.append({'inhalt': inhalt, 'name': name, 'typ': typ[:100], 'art': art, 'beiwerk': beiwerk or cda is not None, 'cda': cda, 'eml': False})
    zu_viel = [x for x in liste if len(x['inhalt']) > MAX_DATEI]
    liste = [x for x in liste if len(x['inhalt']) <= MAX_DATEI]
    ausgelassen = len(zu_viel) + max(0, len(liste) - MAX_DATEIEN_KIM)
    liste = liste[:MAX_DATEIEN_KIM]
    # Arztbrief (XML) gehört zur PDF gleichen Namens; sonst gilt er als deren Beiwerk, solange es für jeden Arztbrief eine PDF gibt
    stamm = [x['name'].rsplit('.', 1)[0].lower() for x in liste if x['art'] == 'pdf']
    briefe = [x for x in liste if x['cda'] is not None]
    if len(briefe) > len(stamm):
        for x in briefe:
            x['beiwerk'] = x['name'].rsplit('.', 1)[0].lower() in stamm
    # Nur Beiwerk: Das Erste mit eigenem Inhalt wird ein Dokument. Unterschriften allein sind keines; dann zählt die Nachricht als ohne Anhang.
    if not any(not x['beiwerk'] for x in liste):
        erstes = next((x for x in liste if not x['eml'] and (not SIGNATUR.search(x['name'] + ' ' + x['typ']) or len(x['inhalt']) > SIGNATUR_MAX)), None)
        if erstes:
            erstes['beiwerk'] = False
        else:
            liste = []
    angaben = [x['cda'] for x in briefe if x['cda']]
    if angaben and all(a['patient'] == angaben[0]['patient'] for a in angaben) and len(angaben) == len(briefe):
        aus['brief'] = angaben[0]                      # Briefe zu verschiedenen Patienten: Welcher zu welcher PDF gehört, steht nirgends sicher
    if liste and len(klar) > MAX_TEXT and len(liste) < MAX_DATEIEN_KIM:
        liste.append({'inhalt': klar.encode('utf-8'), 'name': 'Text der Nachricht.txt', 'typ': 'text/plain', 'art': '', 'beiwerk': False})
    elif liste and len(klar) > MAX_TEXT:
        ausgelassen += 1
    for x in liste:
        aus['dateien'].append({'datei': ablegen(ziel, x['inhalt'], x['art'] or 'bin'), 'name': x['name'], 'typ': x['typ'], 'beiwerk': x['beiwerk']})
    if klar and liste:
        aus['nachricht'] = klar[:MAX_TEXT]
    if rest:
        aus['rest'] = [r[:80] for r in rest[:10]]
    if fhir and liste:
        aus['daten'] = True
    if luecke and liste:
        aus['luecke'] = True
    if ausgelassen or rest:
        aus['stand'] = 'teil'
        aus['ausgelassen'] = ausgelassen
    elif liste:
        aus['stand'] = 'ok'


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
        kim_anhaenge(m, ziel, aus)
        # Für eine Antwort per KIM: Anzeigename und die Kennungen, mit denen sie im selben Verlauf landet
        aus.update({'name': text(email.utils.parseaddr(str(m.get('From', '')))[0], 80), 'antwort_id': text(m.get('Message-ID', ''), 300),
                    'bezuege': text(m.get('References') or m.get('In-Reply-To'), 2000)})
        if aus.get('rest'):
            bleibt.append('rest')
        if aus.pop('daten', False):
            bleibt.append('daten')
        if aus.pop('luecke', False):
            bleibt.append('text')
        if bleibt:
            aus['bleibt'] = bleibt
        elif aus['stand'] == 'leer':
            kim_nur_text(m, dienste, aus)
        return aus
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
        aus['dateien'].append({'datei': ablegen(ziel, inhalt, art), 'name': name})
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
    # Ein weiterer Anhang mit eigenem Inhalt (Word, TIFF …) fehlt im Posteingang; bei E-Mails steht das nur am Dokument.
    if ausgelassen:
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
ANHAENGE = 5                     # PDFs je Nachricht (KimAnhang::ZAHL)
ZU_GROSS = 'Das Dokument ist für KIM zu groß (höchstens etwa 10 MB als PDF, alle Anhänge zusammen).'
ADRESSE = re.compile(r'^[A-Za-z0-9._+-]{1,64}@[A-Za-z0-9.-]{3,190}$')


MSGID = re.compile(r'<[^<>\s@]{1,250}@[^<>\s@]{1,250}>')
UNKLAR = 'Die Verbindung zum KIM-Clientmodul brach beim Senden ab. Ob die Nachricht hinausging, ist ungeklärt. Bitte beim Empfänger nachfragen, bevor Sie sie noch einmal senden.'


class Unklar(Fehler):
    """Die Nachricht war schon unterwegs, die Bestätigung fehlt: nie von selbst noch einmal senden."""


def senden(a: dict) -> dict:
    """Eine Nachricht (mit PDFs oder nur Text) per SMTP an das KIM-Clientmodul geben. Liefert die Message-ID (zum Zuordnen einer Rückmeldung).

    dateien: Liste {datei: Pfad, name}, höchstens ANHAENGE; antwort_auf, bezuege: Message-ID der beantworteten Nachricht und ihre Vorgänger; kennung: eigene Message-ID, sonst entsteht eine."""
    host, port, sicher, abdruck = str(a.get('host') or ''), int(a.get('port') or 0), a.get('sicher'), str(a.get('abdruck') or '')
    von, an = str(a.get('von') or ''), str(a.get('an') or '')
    if not host or not 1 <= port <= 65535 or sicher not in ('tls', 'starttls', 'ohne') or not ADRESSE.match(von) or not ADRESSE.match(an):
        raise Fehler('Auftrag unvollständig.')
    dateien = a.get('dateien') or []
    if not isinstance(dateien, list) or len(dateien) > ANHAENGE:
        raise Fehler('Auftrag unvollständig.')
    pdfs: list[tuple[str, bytes]] = []
    for d in dateien:
        try:
            with open(str(d['datei']), 'rb') as f:
                pdf = f.read(MAX_SENDEN + 1)
        except (OSError, KeyError, TypeError) as e:
            raise Fehler('Das Dokument ließ sich nicht lesen.') from e
        if not pdf.startswith(b'%PDF-'):
            raise Fehler('Das Dokument ist keine PDF-Datei.')
        name = re.sub(r'[^A-Za-z0-9._-]', '_', text(d.get('name'), 80)) or 'Dokument.pdf'
        pdfs.append((name if name.lower().endswith('.pdf') else name + '.pdf', pdf))
    if sum(len(p) for _, p in pdfs) > MAX_SENDEN:
        raise Fehler(ZU_GROSS)
    if not pdfs and not str(a.get('text') or '').strip():
        raise Fehler('Die Nachricht hat keinen Text.')
    m = email.message.EmailMessage(policy=email.policy.SMTP)
    m['From'], m['To'] = von, an
    m['Subject'] = text(a.get('betreff'), 200) or ('Dokument' if pdfs else 'Nachricht')
    m['Date'] = email.utils.formatdate(localtime=True)
    kennung = str(a.get('kennung') or '')
    if not MSGID.fullmatch(kennung):
        kennung = email.utils.make_msgid(domain=von.split('@', 1)[1])
    m['Message-ID'] = kennung
    auf = MSGID.findall(str(a.get('antwort_auf') or ''))[:1]
    if auf:
        m['In-Reply-To'] = auf[0]
        m['References'] = ' '.join([k for k in MSGID.findall(str(a.get('bezuege') or '')) if k != auf[0]][-10:] + auf)
    dienst = text(a.get('dienst'), 80)
    if dienst:
        m['X-KIM-Dienstkennung'] = dienst
    m.set_content(str(a.get('text') or '')[:20000] or ' ')
    for name, pdf in pdfs:
        m.add_attachment(pdf, maintype='application', subtype='pdf', filename=name)
    roh = m.as_bytes(policy=email.policy.SMTP.clone(max_line_length=900))      # lange Message-IDs nie umbrechen: Python würde sie dabei kodieren
    if len(roh) > MAX_SENDEN:
        raise Fehler(ZU_GROSS)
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
            abgelehnt = v.mail(von)
            if abgelehnt[0] != 250:
                raise smtplib.SMTPResponseException(*abgelehnt)
            if v.rcpt(an)[0] not in (250, 251):
                raise Fehler('Der Empfänger wurde abgelehnt (KIM-Adresse prüfen; sie muss im Verzeichnis der Telematik stehen).')
            try:
                antwort = v.data(roh)                  # ab hier kann sie hinaus sein, auch wenn keine Antwort kommt
            except smtplib.SMTPResponseException:
                raise
            except (OSError, smtplib.SMTPException) as e:
                raise Unklar(UNKLAR) from e
            if antwort[0] != 250:
                raise smtplib.SMTPResponseException(*antwort)
        except smtplib.SMTPResponseException as e:
            grund = (e.smtp_error.decode('utf-8', 'replace') if isinstance(e.smtp_error, bytes) else str(e.smtp_error))[:200]
            raise Fehler(f'Das KIM-Clientmodul hat die Nachricht abgelehnt ({e.smtp_code}): {grund}') from e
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
    except Unklar as e:
        print(json.dumps({'ok': False, 'unklar': True, 'fehler': str(e)}))
    except Fehler as e:
        print(json.dumps({'ok': False, 'fehler': str(e)}))
    return 1


if __name__ == '__main__':
    sys.exit(main())
