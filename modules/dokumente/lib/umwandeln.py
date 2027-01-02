#!/usr/bin/python3
"""Praxisherz, Modul dokumente: einen KIM-Anhang lesbar machen, der weder PDF noch JPEG noch PNG ist.

Auftrag als JSON über die Standardeingabe: {datei, name, typ, ziel}. Der Name steht nie in den Argumenten, denn die Prozessliste kann jeder lesen.
Ergebnis als JSON auf der Standardausgabe:
  {ok: true, art: "pdf"}                 TIFF oder eingebettete PDF, liegt fertig in „ziel“
  {ok: true, art: "text", text, hinweis} Text eines Word-, OpenDocument-, RTF-, HTML-, CDA- oder Textanhangs; „hinweis“ nennt, was darin fehlt
  {ok: false}                            geht hier nicht: Der Aufrufer legt ein Deckblatt an
Die Datei ist fremd: Zeit, Arbeitsspeicher und Ausgabe sind begrenzt, aus ZIP-Dateien wird nur bis zu einer Grenze entpackt, XML mit DOCTYPE abgelehnt,
nichts wird nachgeladen oder ausgeführt. Im Zweifel {ok: false}, denn das Original liegt immer daneben. Nie etwas still auslassen.
"""
import base64
import binascii
import io
import json
import os
import re
import resource
import sys
import unicodedata
import xml.etree.ElementTree as ET
import zipfile
import zlib

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from postabruf import HL7, _OhneTags  # noqa: E402

SPEICHER = 1024 * 1024 * 1024
RECHENZEIT = 25                  # Sekunden
MAX_DATEI = 30 * 1024 * 1024
MAX_ZIP = 20 * 1024 * 1024       # entpackt, je Datei
MAX_TEXT = 300000
MAX_SEITEN = 200
MAX_PUNKTE = 60000000            # Bildpunkte je Seite
W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
MC = '{http://schemas.openxmlformats.org/markup-compatibility/2006}'
OT = '{urn:oasis:names:tc:opendocument:xmlns:text:1.0}'
OB = '{urn:oasis:names:tc:opendocument:xmlns:table:1.0}'
OD = '{urn:oasis:names:tc:opendocument:xmlns:drawing:1.0}'
OS = '{urn:oasis:names:tc:opendocument:xmlns:style:1.0}'
OO = '{urn:oasis:names:tc:opendocument:xmlns:office:1.0}'


class GehtNicht(Exception):
    pass


def begrenzen() -> None:
    for was, wert in ((resource.RLIMIT_AS, SPEICHER), (resource.RLIMIT_CPU, RECHENZEIT), (resource.RLIMIT_FSIZE, MAX_DATEI), (resource.RLIMIT_NOFILE, 64),
                      (resource.RLIMIT_CORE, 0)):
        oben = resource.getrlimit(was)[1]
        wert = wert if oben == resource.RLIM_INFINITY else min(wert, oben)
        resource.setrlimit(was, (wert, wert))


# ---- Zeichen ------------------------------------------------------------------------------------------------------
ERSATZ = {'≤': '<=', '≥': '>=', '≠': '!=', '≈': '~', '→': '->', '←': '<-', '↑': '(hoch)', '↓': '(runter)', '−': '-', '‐': '-', '‑': '-', '‒': '-', '―': '-', '☐': '[ ]', '☑': '[x]',
          '☒': '[x]', '✓': '[x]', '✔': '[x]', 'μ': 'µ', 'α': 'alpha', 'β': 'beta', 'γ': 'gamma', 'δ': 'delta', 'Δ': 'Delta', 'λ': 'lambda', 'κ': 'kappa', 'ł': 'l', 'Ł': 'L',
          'đ': 'd', 'Đ': 'D', 'ı': 'i', '●': '•', '▪': '•', '■': '•', '\uf0b7': '•', '\u2028': '\n', '\u2029': '\n', '\u200b': '', '\u200c': '', '\u200d': '',
          '\u2060': '', '\ufeff': '', '\xad': ''}


def lesbar(t: str) -> tuple[str, bool]:
    """Text in den Zeichen der PDF-Schrift (Windows-1252). Zweiter Wert: Ein Zeichen ließ sich nur als „?“ darstellen."""
    aus, fehlt = [], False
    for z in unicodedata.normalize('NFC', t):
        if z in ERSATZ:
            aus.append(ERSATZ[z])
        elif z == '\n' or (z == '\t'):
            aus.append(z)
        elif unicodedata.category(z) == 'Cc':
            continue
        elif unicodedata.category(z) == 'Zs':
            aus.append(' ')
        else:
            try:
                z.encode('cp1252')
                aus.append(z)
                continue
            except UnicodeEncodeError:
                pass
            einfach = ''.join(c for c in unicodedata.normalize('NFKD', z) if not unicodedata.combining(c))
            try:
                einfach.encode('cp1252')
            except UnicodeEncodeError:
                einfach = ''
            fehlt = fehlt or not einfach
            aus.append(einfach or '?')
    return ''.join(aus), fehlt


def glatt(t: str) -> str:
    t = t.replace('\r\n', '\n').replace('\r', '\n')
    # Leere Zellen am Ende der Zeile weg. Je Zeile, nicht als Ausdruck: Der rechnete bei vielen leeren Zellen endlos.
    t = '\n'.join(z.rstrip(' \t|') for z in t.split('\n'))
    return re.sub(r'\n{3,}', '\n\n', t).strip()


# Durchgestrichenes und Verborgenes sieht in der Abschrift sonst wie gültiger Text aus
GESTRICHEN, VERBORGEN, SCHLUSS = '[gestrichen: ', '[verborgen: ', '\ue001'        # SCHLUSS wird am Ende „]“


def markiert(t: str, art: str) -> str:
    """Text mit Kennzeichen, Leerraum und Zellgrenzen bleiben außen."""
    kern = t.strip(' \t\n|')
    if not art or not kern:
        return t
    i = t.index(kern)
    return t[:i] + art + kern + SCHLUSS + t[i + len(kern):]


def zusammen(t: str) -> str:
    """Ein durchgestrichener Satz besteht oft aus vielen Stücken: aus [gestrichen: a][gestrichen: b] wird eins."""
    for art in (GESTRICHEN, VERBORGEN):
        t = re.sub(SCHLUSS + r'([ \t]?)' + re.escape(art), r'\1', t)
    return t.replace(SCHLUSS, ']')


# ---- XML ----------------------------------------------------------------------------------------------------------
def xml(roh: bytes) -> ET.Element:
    """XML ohne DOCTYPE: keine eigenen oder fremden Ersetzungen (XXE). Andere Kodierungen zuerst nach UTF-8, sonst bliebe ein DOCTYPE darin unerkannt."""
    if b'\x00' in roh[:400] or roh[:2] in (b'\xff\xfe', b'\xfe\xff'):
        try:
            klar = roh.decode('utf-16')
        except UnicodeDecodeError as e:
            raise GehtNicht from e
        roh = re.sub(r'^\s*<\?xml[^>]*\?>', '', klar).encode('utf-8')
    if re.search(rb'<!\s*(?:DOCTYPE|ENTITY)', roh, re.I) or re.search(rb'encoding\s*=\s*["\'](?:utf-?7|utf-?16|utf-?32|ucs)', roh[:200], re.I):
        raise GehtNicht
    try:
        return ET.fromstring(roh)
    except (ET.ParseError, LookupError, ValueError) as e:
        raise GehtNicht from e


def aus_zip(z: zipfile.ZipFile, name: str) -> bytes:
    """Eine Datei aus dem ZIP, nie mehr als MAX_ZIP entpacken (die Angabe der Größe im ZIP kann gelogen sein)."""
    try:
        with z.open(name) as f:
            roh = f.read(MAX_ZIP + 1)
    except (KeyError, RuntimeError, NotImplementedError, zipfile.BadZipFile, zlib.error, EOFError, OSError) as e:
        raise GehtNicht from e
    if len(roh) > MAX_ZIP:
        raise GehtNicht
    return roh


def word_zellen(e: ET.Element):
    """Zellen einer Tabellenzeile, ohne die einer Tabelle darin (die kommen mit ihrer Zelle)."""
    for k in e:
        if k.tag == W + 'tc':
            yield k
        else:
            yield from word_zellen(k)


def word_art(r: ET.Element) -> str:
    """Kennzeichen eines Textstücks, das durchgestrichen oder verborgen ist."""
    def an(n: str) -> bool:
        k = r.find(W + 'rPr/' + W + n)
        return k is not None and k.get(W + 'val', 'true').lower() not in ('0', 'false', 'off')
    return GESTRICHEN if an('strike') or an('dstrike') else VERBORGEN if an('vanish') else ''


def word_absaetze(e: ET.Element, aus: list) -> None:
    """Absätze und Tabellen eines Word-Teils; Zellen einer Zeile durch „ | “ getrennt."""
    for k in e:
        if k.tag == W + 'r' and (art := word_art(k)):
            stueck: list = []
            word_absaetze(k, stueck)
            aus.append(markiert(''.join(stueck), art))
            continue
        if k.tag == MC + 'Fallback' or k.tag in (W + 'del', W + 'moveFrom', W + 'instrText'):
            continue                                   # Fallback steht doppelt; Gelöschtes gehört nicht mehr zum Brief
        if k.tag == W + 'tr':
            zellen = []
            for c in word_zellen(k):
                teil: list = []
                word_absaetze(c, teil)
                zellen.append(re.sub(r'\s*\n\s*', ' / ', ''.join(teil).strip()))
            aus.append(' | '.join(zellen) + '\n')
        elif k.tag == W + 't':
            aus.append(k.text or '')
        elif k.tag == W + 'tab':
            aus.append('\t' if e.tag == W + 'r' else '')
        elif k.tag in (W + 'br', W + 'cr'):
            aus.append('\n')
        elif k.tag == W + 'noBreakHyphen':
            aus.append('-')
        elif k.tag == W + 'sym':
            aus.append('\ue000')                       # wird „?“ mit Hinweis: Zeichen einer Symbolschrift: nicht raten, was es war
        else:
            word_absaetze(k, aus)
            if k.tag == W + 'p':
                aus.append('\n')


def word(z: zipfile.ZipFile, namen: list) -> tuple[str, list]:
    def teil(n: str) -> str:
        aus: list = []
        word_absaetze(xml(aus_zip(z, n)), aus)
        return ''.join(aus).strip()
    kopf = list(dict.fromkeys(t for n in sorted(namen) if re.fullmatch(r'word/header\d*\.xml', n) and (t := teil(n))))
    fuss = list(dict.fromkeys(t for n in sorted(namen) if re.fullmatch(r'word/(?:footer\d*|footnotes|endnotes|comments)\.xml', n) and (t := teil(n))))
    bilder = sum(1 for n in namen if n.startswith(('word/media/', 'word/embeddings/', 'word/charts/chart')))
    return '\n\n'.join([*kopf, teil('word/document.xml'), *fuss]), ['bilder'] if bilder else []


def odt_gestrichen(wurzel: ET.Element) -> set:
    return {s.get(OS + 'name', '') for s in wurzel.iter(OS + 'style') for p in s.iter(OS + 'text-properties')
            if p.get(OS + 'text-line-through-style', 'none') != 'none' or p.get(OS + 'text-line-through-type', 'none') != 'none'}


def odt_absaetze(e: ET.Element, aus: list, weg: set) -> None:
    for k in e:
        if k.tag in (OT + 'span', OT + 'p', OT + 'h') and k.get(OT + 'style-name') in weg:
            stueck = [k.text or '']
            odt_absaetze(k, stueck, weg)
            aus.append(markiert(''.join(stueck), GESTRICHEN) + ('' if k.tag == OT + 'span' else '\n'))
        elif k.tag == OT + 'tracked-changes' or k.tag == OO + 'annotation':
            pass
        elif k.tag == OB + 'table-row':
            zellen = []
            for c in k:
                if c.tag == OB + 'table-cell':
                    teil: list = [c.text or '']
                    odt_absaetze(c, teil, weg)
                    zellen.append(re.sub(r'\s*\n\s*', ' / ', ''.join(teil).strip()))
            aus.append(' | '.join(zellen) + '\n')
        elif k.tag == OT + 's':
            aus.append(' ' * min(50, max(1, int(re.sub(r'\D', '', k.get(OT + 'c') or '1')[:3] or 1))))
        elif k.tag == OT + 'tab':
            aus.append('\t')
        elif k.tag == OT + 'line-break':
            aus.append('\n')
        else:
            if k.tag.startswith((OT, OD)):
                aus.append(k.text or '')
            odt_absaetze(k, aus, weg)
            if k.tag in (OT + 'p', OT + 'h'):
                aus.append('\n')
        if e.tag.startswith(OT) and e.tag not in (OT + 'list', OT + 'list-item', OT + 'section'):
            aus.append(k.tail or '')


def odt(z: zipfile.ZipFile, namen: list) -> tuple[str, list]:
    aus: list = []
    inhalt = xml(aus_zip(z, 'content.xml'))
    vorlagen = xml(aus_zip(z, 'styles.xml')) if 'styles.xml' in namen else None
    weg = odt_gestrichen(inhalt) | (odt_gestrichen(vorlagen) if vorlagen is not None else set())
    if vorlagen is not None:                           # Kopf- und Fußzeilen stehen bei den Formatvorlagen
        for master in vorlagen.iter(OO + 'master-styles'):
            odt_absaetze(master, aus, weg)
            aus.append('\n')
    koerper = next(inhalt.iter(OO + 'body'), None)
    if koerper is None:
        raise GehtNicht
    odt_absaetze(koerper, aus, weg)
    return ''.join(aus), ['bilder'] if any(n.startswith('Pictures/') or re.match(r'Object ', n) for n in namen) else []


def zip_text(roh: bytes) -> tuple[str, list]:
    try:
        z = zipfile.ZipFile(io.BytesIO(roh))
    except (zipfile.BadZipFile, ValueError, OSError, NotImplementedError) as e:
        raise GehtNicht from e
    namen = [n for n in z.namelist() if not n.endswith('/')]
    if len(namen) > 3000:
        raise GehtNicht
    if 'word/document.xml' in namen:
        return word(z, namen)
    if 'content.xml' in namen and 'mimetype' in namen and aus_zip(z, 'mimetype').startswith(b'application/vnd.oasis.opendocument.text'):
        return odt(z, namen)
    raise GehtNicht


# ---- eArztbrief (CDA) ohne PDF ---------------------------------------------------------------------------------------
def erzaehlt(e: ET.Element, aus: list) -> None:
    """Der für Menschen bestimmte Text eines Abschnitts."""
    name = e.tag.replace(HL7, '')
    if name in ('caption', 'item'):
        aus.append('\n- ' if name == 'item' else '\n')
    aus.append(e.text or '')
    for k in e:
        erzaehlt(k, aus)
        aus.append(k.tail or '')
    aus.append({'td': ' | ', 'th': ' | ', 'tr': '\n', 'br': '\n', 'paragraph': '\n', 'caption': '\n', 'list': '\n', 'table': '\n'}.get(name, ''))


def cda(w: ET.Element, ziel: str) -> tuple[str, list] | None:
    def eins(pfad: str) -> ET.Element | None:
        return w.find('/'.join(HL7 + p for p in pfad.split('/')))

    def name(pfad: str) -> str:
        e = eins(pfad)
        return '' if e is None else re.sub(r'\s+', ' ', ' '.join(e.itertext())).strip()

    def tag(pfad: str) -> str:
        e = eins(pfad)
        m = re.match(r'(\d{4})(\d{2})(\d{2})', e.get('value', '') if e is not None else '')
        return f'{m[3]}.{m[2]}.{m[1]}' if m else ''
    roh = eins('component/nonXMLBody/text')
    if roh is not None and roh.get('representation') == 'B64':
        try:
            inhalt = base64.b64decode(''.join(''.join(roh.itertext()).split()), validate=True)
        except (binascii.Error, ValueError) as e:
            raise GehtNicht from e
        if not inhalt.startswith(b'%PDF-'):
            raise GehtNicht
        with open(ziel, 'wb') as f:
            f.write(inhalt)
        return None
    kopf = [('', name('title')), ('Patient: ', name('recordTarget/patientRole/patient/name')), ('Geburtsdatum: ', tag('recordTarget/patientRole/patient/birthTime')),
            ('Datum: ', tag('effectiveTime')),
            ('Absender: ', ', '.join(t for t in (name('author/assignedAuthor/assignedPerson/name'), name('author/assignedAuthor/representedOrganization/name')) if t))]
    aus = ['\n'.join(wort + wert for wort, wert in kopf if wert) + '\n']
    bilder, koerper = False, False
    for teil in w.iter(HL7 + 'section'):
        titel, inhalt = teil.find(HL7 + 'title'), teil.find(HL7 + 'text')
        if titel is not None and ''.join(titel.itertext()).strip():
            aus.append('\n' + ''.join(titel.itertext()).strip().upper() + '\n')
        if inhalt is not None:
            stueck: list = []
            erzaehlt(inhalt, stueck)
            fertig = '\n'.join(re.sub(r'[ \t]+', ' ', z).strip() for z in ''.join(stueck).split('\n'))
            koerper = koerper or bool(fertig.strip())
            aus.append(fertig + '\n')
            bilder = bilder or inhalt.find('.//' + HL7 + 'renderMultiMedia') is not None
    if not koerper:
        raise GehtNicht
    return ''.join(aus), ['bilder'] if bilder else []


# ---- RTF, HTML, Text --------------------------------------------------------------------------------------------------
RTF = re.compile(rb"\\([a-zA-Z]{1,32})(-?\d{1,10})? ?|\\'([0-9a-fA-F]{2})|\\([^a-zA-Z])|([{}])|[\r\n]+|([^\\{}\r\n]+)|(.)", re.S)
RTF_AUS = {b'fonttbl', b'colortbl', b'stylesheet', b'info', b'pict', b'object', b'listtable', b'listoverridetable', b'revtbl', b'rsidtbl', b'generator', b'themedata', b'datastore',
           b'fldinst', b'xmlnstbl', b'bkmkstart', b'bkmkend', b'filetbl', b'nonshppict', b'template', b'mmathPr', b'shprslt'}   # shprslt: Textfeld noch einmal für alte Programme
RTF_ZEICHEN = {b'par': '\n', b'line': '\n', b'sect': '\n', b'page': '\n\n', b'row': '\n', b'cell': ' | ', b'tab': '\t', b'emdash': '–', b'endash': '–', b'bullet': '•',
               b'lquote': '‘', b'rquote': '’', b'ldblquote': '“', b'rdblquote': '”', b'emspace': ' ', b'enspace': ' '}


def rtf(roh: bytes) -> tuple[str, list]:
    aus: list = []
    stapel: list = []
    weg, uc, art, sprung, bilder, seite = False, 1, '', 0, False, 'cp1252'
    offen: list = []                                   # Text mit dem Kennzeichen art_offen, noch nicht in aus
    art_offen = ''

    def dazu(was: str) -> None:
        nonlocal art_offen, offen
        if art != art_offen:
            aus.append(markiert(''.join(offen), art_offen))
            offen, art_offen = [], art
        offen.append(was)
    for m in RTF.finditer(roh):
        wort, zahl, hexa, zeichen, klammer, klar, _ = m.groups()
        if klammer == b'{':
            stapel.append((weg, uc, art))
            sprung = 0
            if len(stapel) > 2000:
                raise GehtNicht
        elif klammer == b'}':
            weg, uc, art = stapel.pop() if stapel else (False, 1, '')
            sprung = 0
        elif wort:
            if wort in (b'pict', b'object'):
                bilder = True
            if wort in RTF_AUS:
                weg = True
            elif wort == b'shptxt':
                weg = False                            # Text eines Textfelds; steht in einer Gruppe, die sonst übersprungen wird
            elif wort == b'deleted':
                weg = weg or zahl != b'0'              # bei verfolgten Änderungen gelöscht
            elif wort in (b'strike', b'striked', b'v'):
                art = '' if zahl == b'0' else VERBORGEN if wort == b'v' else GESTRICHEN
            elif wort == b'plain':
                art = ''
            elif wort == b'ansicpg' and zahl:
                try:
                    b'x'.decode('cp' + zahl.decode())
                    seite = 'cp' + zahl.decode()
                except LookupError:
                    pass
            elif wort == b'bin':
                raise GehtNicht                        # rohe Binärdaten: ihr Ende steht nicht im Text
            elif wort == b'uc' and zahl:
                uc = max(0, min(10, int(zahl)))
            elif wort == b'u' and zahl:
                if not weg:
                    dazu(chr(int(zahl) % 65536))
                sprung = uc
                continue
            elif not weg and wort in RTF_ZEICHEN:
                dazu(RTF_ZEICHEN[wort])
        elif zeichen == b'*':
            weg = True
        elif hexa or zeichen or klar:
            if sprung and hexa:
                sprung -= 1
                continue
            if sprung and klar:
                klar, sprung = klar[sprung:], max(0, sprung - len(klar))
            if weg:
                continue
            if hexa:
                dazu(bytes([int(hexa, 16)]).decode(seite, 'replace'))
            elif zeichen:
                dazu({b'~': ' ', b'_': '-', b'-': '', b'\n': '\n', b'\r': '\n'}.get(zeichen, zeichen.decode('latin-1') if zeichen in (b'\\', b'{', b'}') else ''))
            else:
                dazu(klar.decode(seite, 'replace'))
    # Zeichen außerhalb der Grundebene stehen als zwei Hälften da
    aus.append(markiert(''.join(offen), art_offen))
    return ''.join(aus).encode('utf-16', 'surrogatepass').decode('utf-16', 'replace'), ['bilder'] if bilder else []


class _Seite(_OhneTags):
    def __init__(self) -> None:
        super().__init__()
        self.bilder = False
        self.gestrichen = 0

    def handle_starttag(self, tag, attrs) -> None:
        self.bilder = self.bilder or tag in ('img', 'svg', 'object', 'embed', 'iframe')
        super().handle_starttag(tag, attrs)
        if tag in ('s', 'strike', 'del'):
            self.teile.append(GESTRICHEN)
            self.gestrichen += 1

    def handle_endtag(self, tag) -> None:
        super().handle_endtag(tag)
        if tag in ('s', 'strike', 'del') and self.gestrichen:
            self.teile.append(SCHLUSS)
            self.gestrichen -= 1
        if tag in ('td', 'th'):
            self.teile.append(' | ')
        elif tag in ('h1', 'h2', 'h3', 'h4', 'table'):
            self.teile.append('\n')


def entziffern(roh: bytes) -> str:
    if roh[:2] in (b'\xff\xfe', b'\xfe\xff'):
        kodierungen = ['utf-16']
    else:
        kodierungen = ['utf-8-sig', 'cp1252']
    for k in kodierungen:
        try:
            t = roh.decode(k)
        except UnicodeDecodeError:
            continue
        if len(re.findall(r'[\x00-\x08\x0e-\x1a\x1c-\x1f]', t)) == 0:
            return t
    raise GehtNicht


def seite(roh: bytes) -> tuple[str, list]:
    kopf = re.search(rb'charset\s*=\s*["\']?\s*([A-Za-z0-9_-]{1,30})', roh[:4000])
    t = None
    if kopf and roh[:2] not in (b'\xff\xfe', b'\xfe\xff'):
        try:
            t = roh.decode(kopf[1].decode())
        except (LookupError, UnicodeDecodeError, ValueError):
            t = None
    t = entziffern(roh) if t is None else t
    p = _Seite()
    try:
        p.feed(re.sub(r'[ \t]*\n[ \t]*', ' ', t) if '<pre' not in t.lower() else t)
        p.close()
    except (AssertionError, ValueError) as e:
        raise GehtNicht from e
    klar = re.sub(r' *\n *', '\n', re.sub(r'[ \t\xa0]+', ' ', ''.join(p.teile)))
    return klar, ['bilder'] if p.bilder else []


# ---- TIFF -----------------------------------------------------------------------------------------------------------
def tiff(roh: bytes, ziel: str) -> None:
    """Alle Seiten als PDF. Scheitert eine, gilt das ganze Bild als nicht lesbar – nie eine PDF, in der Seiten fehlen."""
    try:
        from PIL import Image
    except ImportError as e:
        raise GehtNicht from e
    Image.MAX_IMAGE_PIXELS = MAX_PUNKTE
    groesse = 0
    orte: dict[int, int] = {}
    seiten: list[int] = []
    with open(ziel, 'wb') as f:
        def schreiben(b: bytes) -> None:
            nonlocal groesse
            groesse += len(b)
            if groesse > MAX_DATEI - 65536:
                raise GehtNicht
            f.write(b)

        def objekt(nr: int, kopf: str, strom: bytes | None = None) -> None:
            orte[nr] = groesse
            schreiben(f'{nr} 0 obj\n{kopf}\n'.encode())
            if strom is not None:
                schreiben(b'stream\n' + strom + b'\nendstream\n')
            schreiben(b'endobj\n')
        schreiben(b'%PDF-1.5\n%\xe2\xe3\xcf\xd3\n')
        with Image.open(io.BytesIO(roh), formats=['TIFF']) as bild:
            anzahl = getattr(bild, 'n_frames', 1)
            if anzahl < 1 or anzahl > MAX_SEITEN:
                raise GehtNicht
            for i in range(anzahl):
                bild.seek(i)
                b, h = bild.size
                if b < 1 or h < 1 or b * h > MAX_PUNKTE:
                    raise GehtNicht
                bild.load()
                dpi = bild.info.get('dpi') or (0, 0)
                from PIL import ImageOps
                s = ImageOps.exif_transpose(bild)
                if s.size != (b, h) and s.size == (h, b):
                    dpi = (dpi[1], dpi[0])
                b, h = s.size
                # Größe der Seite aus der Auflösung (Faxe haben hoch und quer verschiedene); ohne glaubhafte Angabe auf A4
                x, y = (float(dpi[0]), float(dpi[1])) if float(dpi[0]) > 0 and float(dpi[1]) > 0 else (1.0, 1.0)
                pb, ph = b / x * 72, h / y * 72
                if not (100 <= pb <= 1300 and 100 <= ph <= 1300):
                    rand = min(1.0 * (842 if pb > ph else 595) / pb, 1.0 * (595 if pb > ph else 842) / ph)
                    pb, ph = pb * rand, ph * rand
                if s.mode == '1':
                    farbe, strom = '/DeviceGray /BitsPerComponent 1 /Filter /FlateDecode', zlib.compress(s.tobytes(), 6)
                else:
                    if s.mode.startswith(('I', 'F')):
                        raise GehtNicht                # Messwerte statt Helligkeit: nicht raten, wie es aussehen soll
                    if s.mode in ('LA', 'RGBA', 'PA') or 'transparency' in s.info:
                        s = s.convert('RGBA')
                        grund = Image.new('RGB', s.size, (255, 255, 255))
                        grund.paste(s, mask=s.getchannel('A'))
                        s = grund
                    elif s.mode != 'L':
                        s = s.convert('RGB')
                    puffer = io.BytesIO()
                    s.save(puffer, 'JPEG', quality=88)
                    farbe, strom = ('/DeviceGray' if s.mode == 'L' else '/DeviceRGB') + ' /BitsPerComponent 8 /Filter /DCTDecode', puffer.getvalue()
                nr = 3 + 3 * i
                objekt(nr, f'<< /Type /XObject /Subtype /Image /Width {b} /Height {h} /ColorSpace {farbe} /Length {len(strom)} >>', strom)
                zeichnen = f'q {pb:.2f} 0 0 {ph:.2f} 0 0 cm /Im0 Do Q'.encode()
                objekt(nr + 1, f'<< /Length {len(zeichnen)} >>', zeichnen)
                objekt(nr + 2, f'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {pb:.2f} {ph:.2f}] /Resources << /XObject << /Im0 {nr} 0 R >> >> /Contents {nr + 1} 0 R >>')
                seiten.append(nr + 2)
        objekt(1, '<< /Type /Catalog /Pages 2 0 R >>')
        objekt(2, '<< /Type /Pages /Kids [' + ' '.join(f'{n} 0 R' for n in seiten) + f'] /Count {len(seiten)} >>')
        start = groesse
        schreiben(f'xref\n0 {len(orte) + 1}\n0000000000 65535 f \n'.encode() + b''.join(f'{orte[n]:010d} 00000 n \n'.encode() for n in sorted(orte)))
        schreiben(f'trailer\n<< /Size {len(orte) + 1} /Root 1 0 R >>\nstartxref\n{start}\n%%EOF\n'.encode())


# ---- Ablauf ----------------------------------------------------------------------------------------------------------
def umwandeln(roh: bytes, name: str, typ: str, ziel: str) -> dict:
    endung = name.lower().rsplit('.', 1)[-1] if '.' in name else ''
    anfang = roh[:4000].lstrip(b'\xef\xbb\xbf \t\r\n')
    fertig: tuple[str, list] | None
    if roh[:4] in (b'II*\x00', b'MM\x00*', b'II+\x00', b'MM\x00+'):
        tiff(roh, ziel)
        return {'ok': True, 'art': 'pdf'}
    if roh[:4] == b'PK\x03\x04':
        fertig = zip_text(roh)
    elif anfang.startswith(b'{\\rtf'):
        fertig = rtf(roh)
    elif b'ClinicalDocument' in roh[:8000].replace(b'\x00', b''):
        wurzel = xml(roh)
        if wurzel.tag != HL7 + 'ClinicalDocument':
            raise GehtNicht
        fertig = cda(wurzel, ziel)
        if fertig is None:
            return {'ok': True, 'art': 'pdf'}
    elif endung in ('htm', 'html', 'xhtml') or typ == 'text/html' or re.match(rb'<(?:!doctype html|html)', anfang, re.I):
        fertig = seite(roh)
    elif endung in ('txt', 'csv', 'text', 'md', 'log', 'ics', 'vcf') or typ in ('text/plain', 'text/csv', 'text/calendar', 'text/vcard', 'text/x-vcard'):
        fertig = entziffern(roh), []
    else:
        raise GehtNicht
    klar, fehlt = lesbar(glatt(zusammen(fertig[0])))
    if not re.search(r'\w', klar):
        raise GehtNicht
    hinweis = list(fertig[1]) + (['zeichen'] if fehlt else []) + (['gekuerzt'] if len(klar) > MAX_TEXT else [])
    return {'ok': True, 'art': 'text', 'text': klar[:MAX_TEXT], 'hinweis': hinweis}


def main() -> int:
    begrenzen()
    try:
        a = json.loads(sys.stdin.read(65536))
        with open(a['datei'], 'rb') as f:
            roh = f.read(MAX_DATEI + 1)
        if len(roh) > MAX_DATEI:
            raise GehtNicht
        aus = umwandeln(roh, str(a.get('name') or ''), str(a.get('typ') or '').lower(), str(a['ziel']))
    except Exception:                                  # fremde Datei, jeder Fehler heißt: Deckblatt und Original. Nie etwas daraus ausgeben
        aus = {'ok': False}
    print(json.dumps(aus))
    return 0


if __name__ == '__main__':
    sys.exit(main())
