"""Löschfristen der Basis für Python-Teile eines Moduls (core_api 28; docs/MODUL-SCHNITTSTELLE.md, „Löschfristen“).

Oberste Regel: Im Zweifel wird nichts gelöscht. Dieselben Regeln rechnet PraxisherzFristen in PHP. Vorlage ist modules/beispiel/lib/fristen.py; andere Module
führen eine gleiche Kopie in ihrem Ordner lib (beides prüft tests/core/test_fristen.py).

    import fristen
    grenze = fristen.fuer('telefon').grenze('ton')      # bei jedem Aufräumen neu, auch in Dauerdiensten
    if grenze is not None:
        ...                                             # löschen, was älter ist
"""
from __future__ import annotations

import calendar
import datetime
import json
import os
import sys
import time
import zoneinfo
from pathlib import Path

EINHEITEN = {'tage': ('Tag', 'Tage', 'Tagen'), 'monate': ('Monat', 'Monate', 'Monaten'), 'jahre': ('Jahr', 'Jahre', 'Jahren'),
             'quartale': ('Quartal', 'Quartale', 'Quartalen')}
WERT_MAX = 36500
ZONE = zoneinfo.ZoneInfo('Europe/Berlin')
VERBINDUNGEN = Path('/etc/praxisherz/verbindungen/module')
_gewarnt: set[str] = set()


def _ganz(x, hoechstens: int | None = None) -> bool:
    return type(x) is int and x >= 0 and (hoechstens is None or x <= hoechstens)


def _lesen(pfad: Path) -> dict:
    try:
        d = json.loads(pfad.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def zurueck(n: int, einheit: str, jetzt: float) -> float:
    """n Einheiten zurück. Monate und Jahre nach dem Kalender, mindestens aber 30,5 bzw. 366 Tage je Einheit; Quartale: Das laufende zählt mit."""
    if einheit == 'tage':
        return jetzt - n * 86400
    d = datetime.datetime.fromtimestamp(jetzt, ZONE)
    if einheit == 'quartale':
        q = d.year * 4 + (d.month - 1) // 3 - n + 1
        return datetime.datetime(q // 4, q % 4 * 3 + 1, 1, tzinfo=ZONE).timestamp()
    if einheit == 'jahre':
        n *= 12
    jahr, monat = divmod(d.year * 12 + d.month - 1 - n, 12)
    spaetestens = jetzt - n * 2635200
    if jahr < 1:
        return spaetestens
    tag = min(d.day, calendar.monthrange(jahr, monat + 1)[1])
    return min(d.replace(year=jahr, month=monat + 1, day=tag, fold=0).timestamp(), spaetestens)


class Fristen:
    def __init__(self, modul: str, beschreibung: dict, stand: dict | None, merker: Path | None = None):
        self.modul, self.beschreibung, self.merker = modul, beschreibung, merker
        gut = isinstance(stand, dict) and type(stand.get('format')) is int and stand['format'] == 1 and isinstance(stand.get('werte'), dict) \
            and isinstance(stand.get('ruht'), bool)
        self.stand = stand if gut else None

    def regel(self, name: str) -> dict:
        r = self.beschreibung.get(name)
        if not isinstance(r, dict) or r.get('einheit') not in EINHEITEN or type(r.get('vorgabe')) is not int:
            raise KeyError(f'Löschfrist nicht beschrieben: {self.modul}.{name}')
        return {'min': 1, 'wie': '', 'fest': '', **r}

    def _eintrag(self, name: str, r: dict) -> dict | bool | None:
        """None = kein Wert der Basis, False = da, aber nicht brauchbar."""
        werte = self.stand['werte'] if self.stand else {}
        k = r['wie'] or f'{self.modul}.{name}'
        if k not in werte:
            return None
        e = werte[k]
        gut = isinstance(e, dict) and _ganz(e.get('wert'), WERT_MAX) and _ganz(e.get('ab')) and 'vorher' in e \
            and (e['vorher'] is None or _ganz(e['vorher'], WERT_MAX))
        return e if gut else False

    def wert(self, name: str, bisher: int | None = None, jetzt: float | None = None) -> int | None:
        """Was gerade gilt, in der Einheit der Frist; None = unbegrenzt. Nur für Anzeige und Texte, zum Löschen grenze()."""
        r = self.regel(name)
        if r['fest']:
            return r['vorgabe'] or None
        e = self._eintrag(name, r)
        w = None
        if isinstance(e, dict):
            w = e['wert'] if (time.time() if jetzt is None else jetzt) >= e['ab'] else e['vorher']
        if w is not None:
            return max(w, r['min']) if w else None
        w = r['vorgabe'] if bisher is None else bisher
        return w if w > 0 else None

    def sicher(self, name: str) -> bool:
        """Darf gerade gelöscht werden? Nein, wenn die Angaben der Basis fehlen, unlesbar sind oder ruhen."""
        try:
            r = self.regel(name)
        except KeyError as e:
            return self._warnen(f'{e.args[0]}. Es wird nichts gelöscht.')
        if r['fest']:
            return True
        if self.stand is None:
            return self._warnen('Die Löschfristen der Basis fehlen oder sind unlesbar. Es wird nichts gelöscht.')
        if self.stand['ruht']:
            return False
        return self._eintrag(name, r) is not False or self._warnen(f'Die Löschfrist {self.modul}.{name} ist ungültig gespeichert. Es wird nichts gelöscht.')

    def _warnen(self, text: str) -> bool:
        """Höchstens einmal am Tag ins Protokoll."""
        if text in _gewarnt:
            return False
        _gewarnt.add(text)
        if self.merker and self.merker.parent.is_dir():
            try:
                if self.merker.stat().st_mtime > time.time() - 86400:
                    return False
            except OSError:
                pass
            try:
                self.merker.touch()
            except OSError:
                pass
        print(f'Praxisherz {self.modul}: {text}', file=sys.stderr)
        return False

    def grenze(self, name: str, bisher: int | None = None, jetzt: float | None = None) -> float | None:
        """Zeitpunkt, vor dem gelöscht wird, oder None = nichts löschen. Wirft nie."""
        if not self.sicher(name):
            return None
        jetzt = time.time() if jetzt is None else jetzt
        w = self.wert(name, bisher, jetzt)
        return None if w is None else zurueck(w, self.regel(name)['einheit'], jetzt)

    def tag(self, name: str, bisher: int | None = None, jetzt: float | None = None) -> str | None:
        """Dasselbe als Datum JJJJ-MM-TT, oder None = nichts löschen."""
        jetzt = time.time() if jetzt is None else jetzt
        g = self.grenze(name, bisher, jetzt)
        if g is None:
            return None
        if self.regel(name)['einheit'] == 'tage':
            return (datetime.datetime.fromtimestamp(jetzt, ZONE).date() - datetime.timedelta(days=self.wert(name, bisher, jetzt))).isoformat()
        return datetime.datetime.fromtimestamp(g, ZONE).date().isoformat()

    def text(self, name: str, bisher: int | None = None, nach: bool = False) -> str:
        """„14 Tage“, mit nach „14 Tagen“, oder „unbegrenzt“."""
        w = self.wert(name, bisher)
        return 'unbegrenzt' if w is None else f"{w} {EINHEITEN[self.regel(name)['einheit']][0 if w == 1 else 2 if nach else 1]}"


def fuer(modul: str, beschreibung: Path | None = None) -> Fristen:
    """Fristen dieses Moduls, frisch gelesen. PRAXISHERZ_FRISTEN_DATEI: andere Verbindungsdatei, nur für Tests (tests/fristen_attrappe.py)."""
    datei = Path(os.environ.get('PRAXISHERZ_FRISTEN_DATEI') or VERBINDUNGEN / f'{modul}.json')
    return Fristen(modul, _lesen(beschreibung or Path(__file__).resolve().parents[1] / 'fristen.json'), _lesen(datei).get('fristen'),
                   Path('/run/praxisherz') / modul / 'fristen-warnung')
