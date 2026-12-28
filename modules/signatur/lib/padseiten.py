"""Seiten für das Pad: der Vertragstext als Bilder mit Schaltflächen (Abbrechen, Zurück, Weiter) und eine Unterschriftsseite.

Alles wird mit Pillow selbst gezeichnet; das Pad zeigt nur fertige Bilder. Die Berührungsflächen (Hotspots) stehen als
Rechtecke bei jeder Seite, damit der Arbeitsprozess sie dem Pad melden kann."""
from __future__ import annotations

from PIL import Image, ImageDraw, ImageFont
from padtexte import t

BREITE, HOEHE = 1280, 800
RAND = 48
FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'
FONT_FETT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'
KOPF = 110
FUSS = 130
TEXT_GROESSE = 30
ZEILE = 44
GRUEN, GRAU, DUNKEL, HELL = (18, 105, 93), (110, 110, 110), (25, 25, 25), (236, 240, 239)


def schrift(groesse: int, fett: bool = False) -> ImageFont.FreeTypeFont:
    return ImageFont.truetype(FONT_FETT if fett else FONT, groesse)


def umbrechen(text: str, font: ImageFont.FreeTypeFont, breite: int) -> list[str]:
    """Bricht Text an Wortgrenzen um, überlange Wörter (z. B. Internetadressen) hart; leere Zeilen bleiben als Absatzabstand erhalten."""
    zeilen: list[str] = []
    for absatz in text.split('\n'):
        if not absatz.strip():
            zeilen.append('')
            continue
        aktuell = ''
        for wort in absatz.split(' '):
            probe = (aktuell + ' ' + wort).strip() if aktuell else wort
            if font.getlength(probe) <= breite or not aktuell:
                aktuell = probe
            else:
                zeilen.append(aktuell)
                aktuell = wort
            while len(aktuell) > 1 and font.getlength(aktuell) > breite:
                n = len(aktuell) - 1
                while n > 1 and font.getlength(aktuell[:n]) > breite:
                    n -= 1
                zeilen.append(aktuell[:n])
                aktuell = aktuell[n:]
        zeilen.append(aktuell)
    return zeilen


def seiten_aufteilen(text: str) -> list[list[str]]:
    font = schrift(TEXT_GROESSE)
    zeilen = umbrechen(text, font, BREITE - 2 * RAND)
    pro_seite = (HOEHE - KOPF - FUSS - 20) // ZEILE
    seiten = [zeilen[i:i + pro_seite] for i in range(0, len(zeilen), pro_seite)] or [[]]
    return seiten


def knopf(d: ImageDraw.ImageDraw, rechteck: tuple[int, int, int, int], text: str, hauptknopf: bool = False) -> None:
    l, o, b, h = rechteck
    d.rounded_rectangle((l, o, l + b, o + h), radius=18, fill=GRUEN if hauptknopf else HELL, outline=GRUEN, width=3)
    f = schrift(32, True)
    d.text((l + b / 2, o + h / 2), t(text), font=f, fill=(255, 255, 255) if hauptknopf else GRUEN, anchor='mm')


def _knopfreihe(namen: list[str], haupt: str) -> dict[str, tuple[int, int, int, int]]:
    """Rechtecke (links, oben, breite, hoehe) der Schaltflächen, gleichmäßig im Fußbereich verteilt."""
    luecke = 24
    breite = (BREITE - 2 * RAND - luecke * (len(namen) - 1)) // len(namen)
    return {n: (RAND + i * (breite + luecke), HOEHE - FUSS + 14, breite, FUSS - 40) for i, n in enumerate(namen)}


def kopfzeile(d: ImageDraw.ImageDraw, titel: str, rechts: str) -> None:
    d.text((RAND, 40), titel, font=schrift(38, True), fill=GRUEN, anchor='lm')
    d.text((BREITE - RAND, 40), rechts, font=schrift(26), fill=GRAU, anchor='rm')
    d.line((RAND, KOPF - 24, BREITE - RAND, KOPF - 24), fill=GRUEN, width=3)


def textseiten(titel: str, text: str) -> list[dict]:
    """Eine Seite je Textabschnitt: {'bild': Image, 'knoepfe': {name: rechteck}}. Letzte Seite hat „Weiter“ zur Unterschrift."""
    teile = seiten_aufteilen(text)
    out = []
    for i, zeilen in enumerate(teile):
        bild = Image.new('RGB', (BREITE, HOEHE), 'white')
        d = ImageDraw.Draw(bild)
        kopfzeile(d, titel, t('Seite {a} von {b}', a=i + 1, b=len(teile)))
        f = schrift(TEXT_GROESSE)
        y = KOPF
        for z in zeilen:
            d.text((RAND, y), z, font=f, fill=DUNKEL)
            y += ZEILE
        namen = ['Abbrechen'] + (['Zurück'] if i > 0 else []) + ['Weiter']
        rechtecke = _knopfreihe(namen, 'Weiter')
        for n, r in rechtecke.items():
            knopf(d, r, 'Weiter zur Unterschrift' if n == 'Weiter' and i == len(teile) - 1 else n, n == 'Weiter')
        out.append({'bild': bild, 'knoepfe': rechtecke})
    return out


def unterschriftsseite(titel: str, patient: str, beschriftung: str = 'Unterschrift', zurueck: bool = True, wofuer: str = '') -> dict:
    """Seite mit Unterschriftsfeld: 'feld' ist das Rechteck für die Unterschrift; wofuer = Zeile darüber, wofür sie gilt."""
    bild = Image.new('RGB', (BREITE, HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    kopfzeile(d, titel, patient)
    d.text((RAND, KOPF + 6), t('Bitte unterschreiben Sie im Feld und bestätigen Sie mit „OK“.'), font=schrift(30), fill=DUNKEL)
    dazu = umbrechen(wofuer, schrift(28, True), BREITE - 2 * RAND) if wofuer else []
    for i, z in enumerate(dazu):
        d.text((RAND, KOPF + 50 + i * 38), z, font=schrift(28, True), fill=DUNKEL)
    tiefer = len(dazu) * 38
    feld = (RAND, KOPF + 70 + tiefer, BREITE - 2 * RAND, HOEHE - KOPF - FUSS - 100 - tiefer)
    d.rounded_rectangle((feld[0], feld[1], feld[0] + feld[2], feld[1] + feld[3]), radius=16, outline=GRUEN, width=4, fill=(250, 252, 252))
    ly = feld[1] + feld[3] - 70
    d.line((feld[0] + 30, ly, feld[0] + feld[2] - 30, ly), fill=GRAU, width=2)
    d.text((feld[0] + 34, ly + 8), t(beschriftung), font=schrift(22), fill=GRAU)
    namen = ['Abbrechen', 'Zurück', 'Löschen', 'OK'] if zurueck else ['Abbrechen', 'Löschen', 'OK']
    rechtecke = _knopfreihe(namen, 'OK')
    for n, r in rechtecke.items():
        knopf(d, r, n, n == 'OK')
    return {'bild': bild, 'knoepfe': rechtecke, 'feld': feld}


def hinweisseite(text: str) -> Image.Image:
    bild = Image.new('RGB', (BREITE, HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    d.text((BREITE / 2, HOEHE / 2), t(text), font=schrift(44, True), fill=GRUEN, anchor='mm')
    return bild


def qrseite(titel: str, praxis: str, matrix: list[str], host: str) -> dict:
    """QR-Code eines Fragebogens (Modul Fragebogen) zum Scannen mit dem Handy; ein Knopf „Fertig“."""
    bild = Image.new('RGB', (BREITE, HOEHE), 'white')
    d = ImageDraw.Draw(bild)
    kopfzeile(d, titel, praxis)
    n = len(matrix)
    groesse = max(4, (HOEHE - KOPF - FUSS - 40) // (n + 8))
    seite = (n + 8) * groesse
    links, oben = RAND + 10, KOPF + 4
    d.rectangle((links, oben, links + seite, oben + seite), fill='white', outline=HELL)
    for y, zeile in enumerate(matrix):
        for x, wert in enumerate(zeile):
            if wert == '1':
                px, py = links + (x + 4) * groesse, oben + (y + 4) * groesse
                d.rectangle((px, py, px + groesse - 1, py + groesse - 1), fill='black')
    tx, ty = links + seite + 50, oben + 30
    for z in umbrechen(t('Bitte scannen Sie den Code mit der Kamera Ihres Handys.'), schrift(36, True), BREITE - tx - RAND):
        d.text((tx, ty), z, font=schrift(36, True), fill=GRUEN)
        ty += 50
    ty += 20
    hinweis = t('Der Fragebogen öffnet sich dann auf Ihrem Handy. Ihre Angaben werden dort verschlüsselt; nur die Praxis kann sie lesen.')
    for z in umbrechen(hinweis, schrift(28), BREITE - tx - RAND):
        d.text((tx, ty), z, font=schrift(28), fill=DUNKEL)
        ty += 40
    if host:
        d.text((tx, ty + 20), host, font=schrift(24), fill=GRAU)
    rechtecke = {'Fertig': (BREITE - RAND - 360, HOEHE - FUSS + 14, 360, FUSS - 40)}
    knopf(d, rechtecke['Fertig'], 'Fertig', True)
    return {'bild': bild, 'knoepfe': rechtecke}
