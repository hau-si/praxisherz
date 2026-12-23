"""Seite „Stimmen Ihre Daten?“ am Pad (Vorgang der Art „daten“, src/Daten.php): Handynummer und E-Mail, bei Privatpatienten der Weg der Rechnungen und die
offenen Fragen – alles auf einer Seite. Danach, solange offen, die Abrechnung über die Verrechnungsstelle: ihr Einwilligungstext Seite für Seite, dann die
Frage. Ist die Versicherung unbekannt, steht auf der ersten Seite „Wie sind Sie versichert?“; nur nach „Privat“ folgen der Weg der Rechnungen (eigene Seite)
und die Verrechnungsstelle. Nur ein „Ja“ braucht eine Unterschrift; sonst endet alles mit einem Tipp auf „Alles stimmt“ bzw. „Fertig“.
Tastflächen heißen wie in padformular (e:, o:); „Überspringen“ lässt die Verrechnungsstelle offen; der Hauptknopf ist
'Weiter' (zur Unterschrift) oder 'Fertig' (nie vom PC aus auslösbar)."""
from __future__ import annotations

import re

from PIL import Image, ImageDraw

import padformular as pf
import padseiten as ps

UNTEN = ps.HOEHE - ps.FUSS - 34      # darunter der Hinweis (rot), dann die Knöpfe
RECHTS = ps.BREITE - ps.RAND
LINIE = (202, 216, 210)
FELD_H, WAHL_H, FRAGE_ZEILE, HINWEIS_ZEILE = 74, 72, 34, 28
JA_NEIN = 132
# Bausteine der Verrechnungsstelle (src/Daten.php): Einwilligungstext und Frage
PVS_SCHRIFT, PVS_ZEILE = 26, 37
PVS_TEXT, PVS_FRAGE = 'pvs', 'einw_abrechnung'
PRIVAT = 1                           # Stelle von „Privat“ in PraxisherzDaten::VERSICHERUNG (Test in tests/daten.php)
ALLES = 'Ja, mit allem einverstanden'
NAMEN = {'einw_email': 'E-Mail', 'einw_sms': 'SMS', 'einw_erinnerung': 'Erinnerungen', PVS_FRAGE: 'Abrechnung über die PVS'}
# Gleiche Regeln und gleicher Wortlaut wie Verzeichnis::handy|email und PraxisherzDaten::pruefen der Basis (Test in tests/signatur.php).
KEIN_HANDY = 'Das ist keine Handynummer (z. B. 0170 1234567).'
KEINE_MAIL = 'Die E-Mail-Adresse stimmt so nicht.'
MAIL = re.compile(r"^(?![.])(?!.*[.]{2})[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]{1,64}(?<![.])@(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$")


def handy_gueltig(roh: str) -> bool:
    d = re.sub(r'[\s/().-]', '', roh.strip())
    d = '+' + d[2:] if d.startswith('00') else ('+49' + d[1:] if d.startswith('0') else d)
    if not re.fullmatch(r'\+[1-9][0-9]{7,14}', d):
        return False
    return not d.startswith('+49') or re.fullmatch(r'\+491[567][0-9]{7,10}', d) is not None


def pruefe_eingabe(feld: str, wert: str) -> str:
    """Leer = in Ordnung (auch ein leeres Feld: dann gilt wieder die bisherige Angabe)."""
    w = wert.strip()
    if not w:
        return ''
    if feld == 'telefon':
        return '' if handy_gueltig(w) else KEIN_HANDY
    return '' if len(w) <= 120 and MAIL.match(w) else KEINE_MAIL


def _block(bloecke: list[dict], bid: str) -> dict | None:
    return next((b for b in bloecke if b['id'] == bid), None)


def ja(bloecke: list[dict], antworten: dict) -> bool:
    """Hat der Patient mindestens einer Frage zugestimmt? Dann unterschreibt er."""
    return any(b['id'].startswith('einw_') and antworten.get(b['id']) == 0 for b in bloecke)


def zugestimmt(bloecke: list[dict], antworten: dict) -> str:
    """Wozu der Patient „Ja“ gesagt hat, in Worten: dafür gilt die Unterschrift."""
    return ', '.join(NAMEN.get(b['id'], str(b['frage'])) for b in bloecke if b['id'].startswith('einw_') and antworten.get(b['id']) == 0)


def nachweis(bloecke: list[dict], antworten: dict) -> list[dict]:
    """Bausteine für den Text des PDFs: die Verrechnungsstelle nur, wenn der Patient dazu geantwortet hat – dann mit dem ganzen Text; Rechnungen nur, wenn sie gefragt waren."""
    return [b for b in bloecke if (b['id'] not in (PVS_TEXT, PVS_FRAGE) or antworten.get(PVS_FRAGE) is not None) and (b['id'] != 'rechnung' or privat(bloecke, antworten))]


def privat(bloecke: list[dict], antworten: dict) -> bool:
    """Gelten Rechnungsweg und Verrechnungsstelle? Ja, wenn der Patient bekannt privat ist oder es gerade geantwortet hat."""
    b = _block(bloecke, 'versicherung')
    return b is None or antworten.get('versicherung') == PRIVAT


def rechnung_seite(bloecke: list[dict], antworten: dict) -> bool:
    """Eigene Seite für den Weg der Rechnungen: nur, wenn auf der ersten Seite nach der Versicherung gefragt wurde."""
    return _block(bloecke, 'versicherung') is not None and _block(bloecke, 'rechnung') is not None and privat(bloecke, antworten)


def pvs_seiten(bloecke: list[dict]) -> list[list[str]]:
    """Zeilen des Einwilligungstexts je Seite; [] = die Verrechnungsstelle ist hier kein Thema."""
    b = _block(bloecke, PVS_TEXT)
    if b is None or _block(bloecke, PVS_FRAGE) is None:
        return []
    zeilen = ps.umbrechen(str(b['text']), ps.schrift(PVS_SCHRIFT), RECHTS - ps.RAND)
    je = (ps.HOEHE - ps.KOPF - ps.FUSS - 10) // PVS_ZEILE
    return [zeilen[i:i + je] for i in range(0, len(zeilen), je)]


def zeichne_pvs(bloecke: list[dict], antworten: dict, nr: int) -> dict:
    """Seite nr (ab 0) zur Verrechnungsstelle: erst der Text, zuletzt die Frage mit Ja/Nein (nie vorgewählt)."""
    texte = pvs_seiten(bloecke)
    bild = Image.new('RGB', (ps.BREITE, ps.HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    ps.kopfzeile(d, NAMEN[PVS_FRAGE], f'Seite {nr + 1} von {len(texte) + 1}')
    if nr < len(texte):
        for i, z in enumerate(texte[nr]):
            d.text((ps.RAND, ps.KOPF + i * PVS_ZEILE), z, font=ps.schrift(PVS_SCHRIFT), fill=ps.DUNKEL)
        tasten = ps._knopfreihe(['Abbrechen', 'Zurück', 'Überspringen', 'Weiter'], 'Weiter')
        for n, r in tasten.items():
            ps.knopf(d, r, n, n == 'Weiter')
        return {'bild': bild, 'knoepfe': tasten}
    y = ps.KOPF
    for z in ps.umbrechen(_block(bloecke, PVS_FRAGE)['frage'], ps.schrift(30, True), RECHTS - ps.RAND):
        d.text((ps.RAND, y), z, font=ps.schrift(30, True), fill=ps.DUNKEL)
        y += 42
    tasten = {}
    b = (RECHTS - ps.RAND - 24) // 2
    for n, o in enumerate(('Ja', 'Nein')):
        r = (ps.RAND + n * (b + 24), min(y + 24, UNTEN - 170), b, 100)
        _taste(d, r, o, antworten.get(PVS_FRAGE) == n)
        tasten[f'o:{PVS_FRAGE}:{n}'] = r
    d.text((ps.RAND, UNTEN - 44), 'Freiwillig: Es geht auch ohne Antwort weiter.', font=ps.schrift(24), fill=ps.GRAU)
    name, text = ('Weiter', 'Zur Unterschrift') if ja(bloecke, antworten) else ('Fertig', 'Fertig')
    reihe = ps._knopfreihe(['Abbrechen', 'Zurück', name], name)
    for n, r in reihe.items():
        ps.knopf(d, r, text if n == name else n, n == name)
    return {'bild': bild, 'knoepfe': tasten | reihe}


def zeichne_rechnung(bloecke: list[dict], antworten: dict, hinweis: str = '', letzte: bool = True) -> dict:
    """Seite „Rechnungen“ nach der Antwort „Privat“; $letzte: danach kommt keine Seite mehr."""
    b = _block(bloecke, 'rechnung')
    bild = Image.new('RGB', (ps.BREITE, ps.HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    ps.kopfzeile(d, 'Rechnungen', '')
    d.text((ps.RAND, ps.KOPF), 'Wie möchten Sie Ihre Rechnungen bekommen?', font=ps.schrift(30, True), fill=ps.DUNKEL)
    tasten = {}
    n = len(b['optionen'])
    breite = (RECHTS - ps.RAND - 20 * (n - 1)) // n
    for i, o in enumerate(b['optionen']):
        r = (ps.RAND + i * (breite + 20), ps.KOPF + 76, breite, 100)
        _taste(d, r, o, antworten.get('rechnung') == i)
        tasten[f'o:rechnung:{i}'] = r
    hinweis = hinweis or rechnung_hinweis(bloecke, antworten)[0]
    if hinweis:
        d.text((ps.BREITE / 2, UNTEN + 18), hinweis, font=ps.schrift(24, True), fill=pf.ROT, anchor='mm')
    name, text = ('Weiter', 'Weiter') if not letzte else (('Weiter', 'Zur Unterschrift') if ja(bloecke, antworten) else ('Fertig', 'Fertig'))
    reihe = ps._knopfreihe(['Abbrechen', 'Zurück', name], name)
    for x, r in reihe.items():
        ps.knopf(d, r, text if x == name else x, x == name)
    return {'bild': bild, 'knoepfe': tasten | reihe}


def rechnung_hinweis(bloecke: list[dict], antworten: dict) -> tuple[str, bool]:
    """(Hinweis unter „Rechnungen“, sperrt): Neu gewählt „Per E-Mail“ geht nur mit Adresse; sonst nur ein Hinweis (wie PraxisherzDaten::rechnungHinweis)."""
    b = _block(bloecke, 'rechnung')
    if b is None or antworten.get('rechnung') != 0 or not privat(bloecke, antworten):
        return '', False
    if not (antworten.get('kontakt') or {}).get('email'):
        return b['hinweise']['adresse'], b.get('vorwahl') != 0
    w = antworten.get('einw_email')
    nein = w == 1 if w is not None else b.get('email_stand') == 'nein'
    return (b['hinweise']['nein'] if nein else ''), False


def hauptknopf(bloecke: list[dict], antworten: dict) -> tuple[str, str]:
    """(Name der Tastfläche, Beschriftung)."""
    if rechnung_seite(bloecke, antworten) or (privat(bloecke, antworten) and pvs_seiten(bloecke)):
        return 'Weiter', 'Weiter'
    if ja(bloecke, antworten):
        return 'Weiter', 'Weiter zur Unterschrift'
    offen = any(b['id'].startswith('einw_') for b in bloecke) or (_block(bloecke, 'rechnung') is not None and antworten.get('rechnung') is None)
    return 'Fertig', 'Fertig' if offen or antworten != pf.antworten_start(bloecke) else 'Alles stimmt'


def antippen(bloecke: list[dict], antworten: dict, taste: str) -> None:
    pf.antippen(bloecke, antworten, taste)
    if not privat(bloecke, antworten):            # doch nicht privat: was nur dort gefragt wird, zählt nicht
        antworten['rechnung'] = antworten[PVS_FRAGE] = None
    b = _block(bloecke, 'rechnung')
    if b is not None and antworten.get('rechnung') is None and b.get('vorwahl') is not None:
        antworten['rechnung'] = b['vorwahl']      # abgewählt: wieder der gespeicherte Weg


def einverstanden(bloecke: list[dict], antworten: dict) -> dict:
    """„Ja, mit allem einverstanden“: was ein Tipp setzt (wie einverstanden() in briefkasten/public/daten.js) – nur Offenes, nie über ein „Nein“, nie die
    Verrechnungsstelle. {} oder weniger als zwei Fragen auf der Seite: kein Knopf."""
    fragen = [b['id'] for b in bloecke if b['id'].startswith('einw_') and b['id'] != PVS_FRAGE]
    neu = {f: 0 for f in fragen if antworten.get(f) is None}
    if len(fragen) < 2 or not neu:
        return {}
    b = _block(bloecke, 'rechnung')
    if b is not None and privat(bloecke, antworten) and antworten.get('rechnung') is None and (antworten.get('kontakt') or {}).get('email'):
        mail = (neu | {k: w for k, w in antworten.items() if w is not None}).get('einw_email')
        if mail == 0 or (mail is None and b.get('email_stand') == 'ja'):
            neu['rechnung'] = 0
    return neu


def eingabe(bloecke: list[dict], antworten: dict, feld: str, wert: str) -> None:
    """Geänderte Angabe übernehmen; leer = wieder die bisherige."""
    antworten['kontakt'][feld] = wert.strip() or str(((_block(bloecke, 'kontakt') or {}).get('werte') or {}).get(feld, ''))


def _kuerzen(text: str, font, breite: float) -> str:
    if font.getlength(text) <= breite:
        return text
    while text and font.getlength(text + '…') > breite:
        text = text[:-1]
    return text + '…'


def _taste(d: ImageDraw.ImageDraw, r: tuple[int, int, int, int], text: str, an: bool = False) -> None:
    d.rounded_rectangle((r[0], r[1], r[0] + r[2], r[1] + r[3]), radius=12, fill=ps.GRUEN if an else ps.HELL, outline=ps.GRUEN, width=3)
    d.text((r[0] + r[2] / 2, r[1] + r[3] / 2), text, font=ps.schrift(26, True), fill=(255, 255, 255) if an else ps.GRUEN, anchor='mm')


def zeichne(bloecke: list[dict], antworten: dict, hinweis: str = '') -> dict:
    """{'bild', 'knoepfe'} der Seite; $hinweis (rot) steht über den Knöpfen."""
    kontakt = _block(bloecke, 'kontakt') or {}
    bild = Image.new('RGB', (ps.BREITE, ps.HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    ps.kopfzeile(d, str(kontakt.get('titel', '')), _kuerzen(str(kontakt.get('gruss', '')), ps.schrift(26), 620))
    fragen = [(b, ps.umbrechen(b['frage'], ps.schrift(27), RECHTS - ps.RAND - 2 * JA_NEIN - 60)) for b in bloecke if b['id'].startswith('einw_') and b['id'] != PVS_FRAGE]
    satz = ps.umbrechen((_block(bloecke, 'hinweis') or {}).get('text', ''), ps.schrift(22), RECHTS - ps.RAND) if _block(bloecke, 'hinweis') else []
    versicherung = _block(bloecke, 'versicherung')
    rechnung = versicherung or _block(bloecke, 'rechnung')      # dieselbe Reihe: Der Rechnungsweg hat sonst eine eigene Seite
    hoehen = [FELD_H] * 2 + ([WAHL_H] if rechnung else []) + [max(64, len(z) * FRAGE_ZEILE) for _, z in fragen]
    luft = max(6, min(34, (UNTEN - ps.KOPF + 8 - sum(hoehen) - len(satz) * HINWEIS_ZEILE) // (len(hoehen) + 1)))
    tasten: dict[str, tuple[int, int, int, int]] = {}
    y = ps.KOPF - 12

    def weiter(h: int) -> int:
        d.line((ps.RAND, y + h + luft // 2, RECHTS, y + h + luft // 2), fill=LINIE, width=2)
        return y + h + luft

    for feld, name in (('telefon', 'Handy'), ('email', 'E-Mail')):
        wert = str((antworten.get('kontakt') or {}).get(feld, ''))
        d.text((ps.RAND, y), name, font=ps.schrift(22), fill=ps.GRAU)
        d.text((ps.RAND, y + 28), _kuerzen(wert, ps.schrift(33, True), RECHTS - ps.RAND - 240) or '–', font=ps.schrift(33, True), fill=ps.DUNKEL)
        r = (RECHTS - 200, y + 6, 200, 60)
        _taste(d, r, 'Ändern' if wert else 'Eingeben')
        tasten[f'e:kontakt:{feld}'] = r
        y = weiter(FELD_H)
    if rechnung:
        d.text((ps.RAND, y + WAHL_H / 2), rechnung['frage'], font=ps.schrift(28, True), fill=ps.DUNKEL, anchor='lm')
        x = RECHTS
        for n, o in reversed(list(enumerate(rechnung['optionen']))):
            b = int(ps.schrift(26, True).getlength(o)) + 48
            x -= b
            r = (x, y + 4, b, 64)
            _taste(d, r, o, antworten.get(rechnung['id']) == n)
            tasten[f"o:{rechnung['id']}:{n}"] = r
            x -= 14
        y = weiter(WAHL_H)
    for i, (b, zeilen) in enumerate(fragen):
        h = max(64, len(zeilen) * FRAGE_ZEILE)
        for j, z in enumerate(zeilen):
            d.text((ps.RAND, y + (h - len(zeilen) * FRAGE_ZEILE) / 2 + j * FRAGE_ZEILE), z, font=ps.schrift(27), fill=ps.DUNKEL)
        for n, o in enumerate(b['optionen']):
            r = (RECHTS - (2 - n) * JA_NEIN - (1 - n) * 14, int(y + (h - 64) / 2), JA_NEIN, 64)
            _taste(d, r, o, antworten.get(b['id']) == n)
            tasten[f"o:{b['id']}:{n}"] = r
        y = weiter(h) if i < len(fragen) - 1 else y + h + luft
    for j, z in enumerate(satz):
        d.text((ps.RAND, y + j * HINWEIS_ZEILE), z, font=ps.schrift(22), fill=ps.GRAU)
    hinweis = hinweis or ('' if versicherung else rechnung_hinweis(bloecke, antworten)[0])
    if hinweis:
        d.text((ps.BREITE / 2, UNTEN + 18), hinweis, font=ps.schrift(24, True), fill=pf.ROT, anchor='mm')
    name, text = hauptknopf(bloecke, antworten)
    oben, hoch = ps.HOEHE - ps.FUSS + 14, ps.FUSS - 40
    tasten['Abbrechen'] = (ps.RAND, oben, 260, hoch)
    links = ps.RAND + 284
    if einverstanden(bloecke, antworten):         # in der Knopfreihe: Die Seite bleibt eine Seite
        tasten[ALLES] = (links, oben, 460, hoch)
        _taste(d, tasten[ALLES], ALLES)
        links += 484
        text = 'Zur Unterschrift' if text == 'Weiter zur Unterschrift' else text
    tasten[name] = (links, oben, RECHTS - links, hoch)
    ps.knopf(d, tasten['Abbrechen'], 'Abbrechen')
    ps.knopf(d, tasten[name], text, True)
    return {'bild': bild, 'knoepfe': tasten}
