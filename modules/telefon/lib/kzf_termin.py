"""Weitere Terminarten im Telefonmenü buchen (Wunsch des Nutzers 26.12.2026: „für jede terminart einzeln festlegen ob im Telefonmenu buchbar“; Vorgabe aus).

Ist außer dem Akuttermin noch eine Terminart eingeschaltet, fragt das Telefon nach der Taste „Termin“, welcher es sein soll. Halten, Name, Buchen und jede Störung laufen genau
wie beim Akuttermin (lib/kzf_akut.py, Klasse Akut); hier stehen nur die Auswahl und die Zeitansage mit Datum. Was der Anrufer nicht findet, wird aufgenommen wie bisher.

Austausch zusätzlich zu kzf_akut (docs/MODUL-SCHNITTSTELLE.md, „Termine im Telefonmenü“):
  arten.json    schreibt der Kalender, nur wenn eine weitere Terminart dabei ist: Nummer, Name, Tage im Voraus und Uhrzeiten; ihr Lebenszeichen ist bereit.json
Ansagen: <daten>/kienzlefon/menue/<name>.*, aus Bausteinen („Am Montag,“ „den elften“ „Januar,“ „um 10 Uhr 20.“). Eine neue Terminart kostet einen Satz und ihre neuen Uhrzeiten,
Umbenennen einen Satz, eine andere Reihenfolge nichts. Übrige Texte kommen aus dem Ordner akut/.
"""
from __future__ import annotations

import fcntl
import os
import re
import time
from datetime import datetime
from pathlib import Path

import kzf_akut
import kzf_einfach

ORDNER = 'menue'
ARTEN_MAX = 4                      # gleich Menue::ARTEN_MAX im Modul Kalender
NAME_MAX = 40
# Name → Satz; gleich Akut::MENUE in src/Akut.php (Test)
TEXTE = {
    'm_frage': 'Welchen Termin möchten Sie?',
    'm_akut': 'Sie sind akut krank:',
    'm_sonst': 'Für alles andere:',
    'm_nochmal': 'Noch einmal hören: die 0.',
    'm_eine': 'Möchten Sie einen Termin für:',
    'm_eine_tasten': 'Dann drücken Sie die 1. Für alles andere die 2.',
    'm_gebucht': 'Ihr Termin ist gebucht.',
    'm_dazu': 'Möchten Sie uns noch etwas dazu sagen?',
    'm_voll': 'Zurzeit können wir dafür keinen Termin vergeben. Wir nehmen Ihr Anliegen auf und melden uns.',
    **{f't-{n}': f'die {n}.' for n in range(1, ARTEN_MAX + 2)},
    'tag-heute': 'Heute,',
    'tag-morgen': 'Morgen,',
    **{f'tag-{i}': f'Am {t},' for i, t in enumerate(kzf_einfach.WOCHENTAGE, 1)},
}
EINER = ('ersten', 'zweiten', 'dritten', 'vierten', 'fünften', 'sechsten', 'siebten', 'achten', 'neunten', 'zehnten', 'elften', 'zwölften', 'dreizehnten',
         'vierzehnten', 'fünfzehnten', 'sechzehnten', 'siebzehnten', 'achtzehnten', 'neunzehnten', 'zwanzigsten', 'einundzwanzigsten', 'zweiundzwanzigsten',
         'dreiundzwanzigsten', 'vierundzwanzigsten', 'fünfundzwanzigsten', 'sechsundzwanzigsten', 'siebenundzwanzigsten', 'achtundzwanzigsten',
         'neunundzwanzigsten', 'dreißigsten', 'einunddreißigsten')
DATUM = {**{f'd-{i}': f'den {t}' for i, t in enumerate(EINER, 1)}, **{f'mon-{i}': f'{t},' for i, t in enumerate(kzf_einfach.MONATE, 1)}}
UHR = re.compile(r'0\d\d\d|1[0-3]\d\d|14[0-3]\d')


def name_sprechen(name) -> str:
    """Name für die Ansage; gleich Akut::ansagename in src/Akut.php (Test)"""
    return kzf_einfach.STEUER.sub(' ', str(name)).strip()[:NAME_MAX].rstrip(' .:,;')


def arten_lesen() -> list[dict]:
    """Terminarten aus arten.json in der Reihenfolge der Tasten; Unbrauchbares fällt weg, bei einer unbrauchbaren Datei alles."""
    d = kzf_akut._json_lesen(kzf_akut.austausch() / 'arten.json', 20000)
    out, gesehen = [], set()
    for a in (d or {}).get('arten') if isinstance((d or {}).get('arten'), list) else []:
        if not isinstance(a, dict) or type(a.get('nr')) is not int or not 0 < a['nr'] < 100000 or a['nr'] in gesehen or type(a.get('tage')) is not int or not 1 <= a['tage'] <= 60:
            continue
        name, uhren = name_sprechen(a.get('name') if isinstance(a.get('name'), str) else ''), a.get('uhren')
        if not name or not isinstance(uhren, list) or not all(isinstance(u, str) and UHR.fullmatch(u) for u in uhren) or (a.get('akut') is not True and not uhren):
            continue
        gesehen.add(a['nr'])
        out.append({'nr': a['nr'], 'name': name, 'akut': a.get('akut') is True, 'tage': a['tage'], 'uhren': sorted(set(uhren))})
    return out[:ARTEN_MAX]


def art_ansagen(a: dict) -> dict[str, str]:
    """Was eine Terminart außer den festen Bausteinen braucht: ihren Namen und ihre Uhrzeiten"""
    return {f'm-{a["nr"]}': f'{a["name"]}:', **{f'u-{u}': f'um {kzf_einfach.uhr(datetime(2000, 1, 1, *divmod(int(u), 60)))}.' for u in a['uhren']}}


def ansagen(arten: list[dict]) -> dict[str, str]:
    """Alle nötigen Ansagen; {} = keine weitere Terminart, dann wird auch nichts gesprochen."""
    weitere = [a for a in arten if not a['akut']]
    out = {**TEXTE, **DATUM} if weitere else {}
    for a in weitere:
        out.update(art_ansagen(a))
    return out


def sprechbar(kzf_daten: Path, arten: list[dict]) -> list[dict]:
    """Weitere Terminarten, deren Ansagen alle da sind, mit dem Wortlaut von jetzt"""
    soll = ansagen(arten)
    if not soll:
        return []
    da = kzf_akut.gesprochen(kzf_daten / ORDNER, soll)
    if not {*TEXTE, *DATUM} <= da or kzf_akut.fehlende(kzf_daten, None):
        return []
    return [a for a in arten if not a['akut'] and art_ansagen(a).keys() <= da]


def angebot(kzf_daten: Path, runtime: Path) -> list[dict]:
    """Welche weiteren Terminarten sich gerade buchen lassen. Nur ein Blick auf Dateien dieses Servers."""
    try:
        alter = time.time() - (kzf_akut.austausch() / 'bereit.json').stat().st_mtime
    except OSError:
        return []
    if not -kzf_akut.BEREIT_VOR <= alter <= kzf_akut.BEREIT_ALT or kzf_akut.bereit_lesen() is None:
        return []
    arten = sprechbar(kzf_daten, arten_lesen())
    return arten if arten and kzf_akut.erreichbar(runtime) else []


class Termin(kzf_akut.Akut):
    """Eine gewählte Terminart: Ablauf wie beim Akuttermin, aber ohne Frage danach, ohne Hinweis auf den Notruf, ohne Frage nach der Krankschreibung und mit Datum."""
    FRAGE = NOTFALL = KRANK = False
    ANDERS = {'akut_gebucht': 'm_gebucht', 'akut_beschwerden': 'm_dazu', 'akut_voll': 'm_voll'}

    def __init__(self, ablauf, nr: str, art: dict):
        super().__init__(ablauf, nr)
        self.TAGE, self.mehr, self.marke = art['tage'], {'terminart': art['nr']}, {'art': art['name']}

    def _datei(self, name: str) -> Path:
        name = self.ANDERS.get(name, name)
        return self.a.kzf / (kzf_akut.ORDNER if name.startswith('akut_') else ORDNER) / name

    def _z(self, beginn: int) -> tuple | None:
        t = datetime.fromtimestamp(beginn, self.a.config.practice.timezone).replace(tzinfo=None)
        tage = (t.date() - self.a._jetzt().date()).days
        if not 0 <= tage <= self.TAGE + 1:
            return None
        uhr = f'u-{t.hour * 60 + t.minute:04d}'
        return (f'tag-{("heute", "morgen")[tage]}', uhr) if tage < 2 else (f'tag-{t.isoweekday()}', f'd-{t.day}', f'mon-{t.month}', uhr)


def fuehren(ablauf, nr: str, weitere: list[dict], akut: bool) -> str:
    """Auswahl, dann der Ablauf der gewählten Terminart. Keine oder eine andere Taste: Aufnahme wie bisher."""
    from kienzlefon.agi import AgiHangup
    frager = Termin(ablauf, nr, weitere[0])
    weitere = weitere[:ARTEN_MAX - akut]
    if len(weitere) == 1 and not akut:
        folge = [('m_eine', True), (f'm-{weitere[0]["nr"]}', True), ('m_eine_tasten', True)]
        gueltig, letzte = '12', '2'
    else:
        folge = [('m_frage', True)]
        for n, name in enumerate([*(['m_akut'] if akut else []), *(f'm-{a["nr"]}' for a in weitere), 'm_sonst'], 1):
            folge += [(name, True), (f't-{n}', True)]
        letzte = str(n)
        gueltig = '0' + ''.join(str(i) for i in range(1, n + 1))
        folge.append(('m_nochmal', True))
    try:
        wahl = frager._frage(folge, gueltig)
    except AgiHangup:
        raise
    except Exception:  # noqa: BLE001
        return kzf_akut.NORMAL
    if wahl is None or wahl == letzte:
        return kzf_akut.NORMAL
    if akut and wahl == '1':
        a = kzf_akut.Akut(ablauf, nr)
        a.FRAGE = False
        return a.fuehren()
    termin = Termin(ablauf, nr, weitere[int(wahl) - 1 - akut])
    ablauf.terminmarke = termin.marke                        # steht am Anliegen, auch wenn es bei der Aufnahme bleibt (kzf_einfach._aufnehmen)
    return termin.fuehren()


def erzeugen(config, kzf_daten: Path) -> str:
    """Ansagen des Menüs, sobald eine weitere Terminart eingeschaltet ist (aus lib/einfach-erzeugen)."""
    soll = ansagen(arten_lesen())
    if not soll:
        return 'Weitere Terminarten am Telefon: keine'
    from kienzlefon.prompts import PromptGenerator
    gen = PromptGenerator(config)
    ordner = kzf_daten / ORDNER
    ordner.mkdir(mode=0o750, exist_ok=True)
    alle = os.environ.get('PRAXISHERZ_ALLE_NEU') == '1'
    with open(ordner / '.sperre', 'a', encoding='utf-8') as sperre:
        try:
            fcntl.flock(sperre, fcntl.LOCK_EX | (0 if alle else fcntl.LOCK_NB))
        except BlockingIOError:
            return 'Ansagen für die Terminarten entstehen schon'
        neu = kzf_akut.sprechen(gen, kzf_einfach.stimme_kennung(config), ordner, soll, alle, ORDNER, ('u-', 'm-'))
    return f'{neu} Ansagen für die Terminarten neu' if neu else 'Ansagen für die Terminarten aktuell'
