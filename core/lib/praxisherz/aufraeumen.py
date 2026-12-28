"""Speicherplatz ansehen und Entbehrliches löschen (core/bin/praxisherz-wartung; Einrichtung → Server → Zustand, dazu einmal in der Woche von selbst).

Gelöscht wird nur, was in PUNKTE steht, und jedes Mal neu ermittelt: Der Auftrag der Weboberfläche nennt Punkte, nie Pfade.
Nie angefasst: Patientendaten, Dokumente, Aufnahmen, Rechnungen, Sicherungen, Papierkörbe, Einstellungen, Schlüssel und alles Unbekannte (das wird
nur genannt). Datenbanken werden nur verkleinert. Verweisen wird nie gefolgt; in Ordnern der Module arbeitet der Dienst mit deren Rechten.
Während einer Sicherung, eines Updates oder einer Modulinstallation geschieht nichts.
"""
from __future__ import annotations

import fcntl
import json
import os
import re
import shutil
import stat
import subprocess
import time
from collections.abc import Callable
from contextlib import contextmanager
from pathlib import Path

from . import dateien, datenbanken, module, protokoll, release, update

E = os.environ.get
STATE = Path(E('PRAXISHERZ_WARTUNG_STATE', '/var/lib/praxisherz/wartung'))
APT = Path(E('PRAXISHERZ_WARTUNG_APT', '/var/cache/apt/archives'))
LOG = Path(E('PRAXISHERZ_WARTUNG_LOG', '/var/log'))
TMP = tuple(Path(p) for p in E('PRAXISHERZ_WARTUNG_TMP', '/tmp:/var/tmp').split(':'))
OPT = Path(E('PRAXISHERZ_WARTUNG_OPT', '/opt'))
HOME = Path(E('PRAXISHERZ_WARTUNG_HOME', '/home'))
MOUNTS = Path(E('PRAXISHERZ_WARTUNG_MOUNTS', '/proc/self/mountinfo'))
BLOCK = Path(E('PRAXISHERZ_WARTUNG_BLOCK', '/sys/dev/block'))
TAG = 86400
MB = 1 << 20
WOCHE = 7 * TAG - 3600
MONAT = 30 * TAG
PROTOKOLL_ALT = re.compile(r'(?:syslog|messages|debug|(?:kern|auth|mail|user|daemon|cron|ufw)\.log)\.\d+(?:\.gz)?')
PROTOKOLL_LIEGT = re.compile(r'syslog|messages|debug|(?:kern|auth|mail|user|daemon|cron|ufw)\.log')
# So heißen Zwischendateien von tempfile (Zweck + acht zufällige Zeichen); was jemand selbst dorthin legt, heißt anders oder ist für andere lesbar.
ZWISCHEN = re.compile(r'praxisherz-[a-z]+-(?!\d{8}$)[a-z0-9_]{8}|restic-check-cache-\d+')
# Laufen sie, wird nichts gelöscht.
BESCHAEFTIGT = ('praxisherz-sicherung.service', 'praxisherz-sicherung-anwenden.service', 'praxisherz-update-anwenden.service', 'praxisherz-module-anwenden.service',
                'praxisherz-module-auto.service', 'praxisherz-uebersetzung-lokal.service', 'praxisherz-telefon-ansagen.service', 'praxisherz-virenschutz.service',
                'apt-daily.service', 'apt-daily-upgrade.service', 'unattended-upgrades-shutdown.service')


class Fehler(Exception):
    pass


# ---- Hilfen --------------------------------------------------------------------------------------------------------
def groesse(pfad: Path, gesehen: set[tuple[int, int]] | None = None) -> int:
    """Belegter Platz (wie du). Dateien mit mehreren Namen zählen nicht, ihr Löschen gäbe nichts frei – mit gesehen (gemeinsam für mehrere Aufrufe) zählt
    jede genau einmal. Folgt keinem Verweis, bleibt auf dem Datenträger."""
    def zaehlt(s: os.stat_result) -> bool:
        if s.st_nlink == 1 or gesehen is None:
            return s.st_nlink == 1
        neu = (s.st_dev, s.st_ino) not in gesehen
        gesehen.add((s.st_dev, s.st_ino))
        return neu

    try:
        st = os.lstat(pfad)
    except OSError:
        return 0
    if not stat.S_ISDIR(st.st_mode):
        return st.st_blocks * 512 if stat.S_ISREG(st.st_mode) and zaehlt(st) else 0
    summe = st.st_blocks * 512
    stapel = [str(pfad)]
    while stapel:
        try:
            with os.scandir(stapel.pop()) as eintraege:
                for e in eintraege:
                    try:
                        s = e.stat(follow_symlinks=False)
                    except OSError:
                        continue
                    if s.st_dev != st.st_dev:
                        continue
                    if stat.S_ISDIR(s.st_mode):
                        summe += s.st_blocks * 512
                        stapel.append(e.path)
                    elif stat.S_ISREG(s.st_mode) and zaehlt(s):
                        summe += s.st_blocks * 512
        except OSError:
            continue
    return summe


def _echt(ordner: Path) -> bool:
    """Ordner vorhanden, und kein Teil des Wegs dorthin ist ein Verweis?"""
    return ordner.is_dir() and not ordner.is_symlink() and os.path.realpath(ordner) == os.path.abspath(ordner)


def _kinder(ordner: Path) -> list[Path]:
    """Dateien und Ordner darin, nie Verweise, Geräte oder Sockets."""
    if not _echt(ordner):
        return []
    try:
        return sorted(p for p in ordner.iterdir() if not p.is_symlink() and (p.is_dir() or p.is_file()))
    except OSError:
        return []


def _alter(p: Path) -> float:
    try:
        return time.time() - p.lstat().st_mtime
    except OSError:
        return 0


def _sagen(stufe: int, text: str) -> None:
    """Ins Systemprotokoll mit Dringlichkeit, an der Konsole nur der Text."""
    print((f'<{stufe}>' if os.environ.get('JOURNAL_STREAM') else '') + text, flush=True)


def _eingehaengt(p: Path) -> bool:
    """Ist p oder etwas darin ein eingehängter Datenträger (z. B. der Netzwerkspeicher einer abgebrochenen Sicherung)? Dort wird nie gelöscht."""
    try:
        text = MOUNTS.read_text(encoding='utf-8', errors='surrogateescape')
    except OSError:
        return True
    orte = [re.sub(r'\\([0-7]{3})', lambda m: chr(int(m[1], 8)), z.split(' ')[4]) for z in text.splitlines() if z.count(' ') > 4]
    return any(o == str(p) or o.startswith(str(p) + '/') for o in orte)


def _weg(p: Path) -> None:
    if not _echt(p.parent) or p.is_symlink() or _eingehaengt(p):
        return
    if p.is_dir():
        shutil.rmtree(p, ignore_errors=True)       # folgt keinem Verweis (arbeitet mit geöffneten Ordnern)
    else:
        p.unlink(missing_ok=True)


def _behalten(versionen: list[str], aktuell: str) -> set[str]:
    """Die laufende Version und die davor (Rückweg). Gibt es keine ältere, bleibt die neueste andere."""
    aeltere = [v for v in versionen if release.VERSION.match(aktuell) and release.parse_version(v) < release.parse_version(aktuell)]
    andere = [v for v in versionen if v != aktuell]
    return {aktuell, *(aeltere[-1:] or andere[-1:])}


def _systemctl_aktiv(namen: tuple[str, ...]) -> str:
    """Erste laufende Einheit; ''. Eine oneshot-Einheit ist währenddessen „activating“."""
    if module.without_systemd():
        return ''
    try:
        aus = subprocess.run([module.SYSTEMCTL, 'is-active', *namen], capture_output=True, text=True, timeout=30).stdout.split()
    except (OSError, subprocess.SubprocessError):
        return 'systemctl'
    return next((n for n, z in zip(namen, aus, strict=False) if z in ('active', 'activating', 'deactivating', 'reloading')), '')


@contextmanager
def ruhe():
    """Hält Updates und Modulinstallationen fern; läuft gerade etwas davon oder eine Sicherung, bricht es ab."""
    offen = []
    try:
        for ordner in (update.STATE, module.STATE):
            ordner.mkdir(mode=0o755, parents=True, exist_ok=True)
            f = open(ordner / '.sperre', 'a')  # noqa: SIM115
            offen.append(f)
            try:
                fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except OSError:
                raise Fehler('Gerade läuft ein Update oder eine Modulinstallation. Bitte danach noch einmal versuchen.') from None
        if _beschaeftigt():
            raise Fehler('Gerade läuft eine Sicherung oder eine Installation. Bitte danach noch einmal versuchen.')
        yield
    finally:
        for f in offen:
            f.close()


def _beschaeftigt() -> bool:
    return bool(_systemctl_aktiv(BESCHAEFTIGT)) or _restic()


def _restic() -> bool:
    """Läuft eine Sicherung, auch von Hand gestartet?"""
    try:
        for p in Path(E('PRAXISHERZ_WARTUNG_PROC', '/proc')).glob('[0-9]*/comm'):
            try:
                if p.read_text().strip() in ('restic', 'praxisherz-sich'):      # der Name eines Programms endet hier nach 15 Zeichen
                    return True
            except OSError:
                continue
    except OSError:
        pass
    return False


# ---- Was weg kann ----------------------------------------------------------------------------------------------------
def versionen() -> list[Path]:
    out = []
    kern = update.CORE / 'releases'
    try:
        aktuell = update.installed()
    except OSError:
        aktuell = ''
    if aktuell and (update.CORE / 'current').resolve().parent == kern.resolve():
        bleibt = _behalten(update.local_releases(), aktuell)
        out += [kern / v for v in update.local_releases() if v not in bleibt]
    # Reste abgebrochener Installationen. Der Installer kann gerade von Hand laufen: nur, was seit einem Tag liegt.
    out += [p for p in _kinder(kern) if (p.name.startswith('.neu.') or p.name.endswith('.alt')) and p.is_dir() and _alter(p) > TAG]
    for ordner in _kinder(module.PROGRAMS):
        link = ordner / 'current'
        if ordner.name == 'core' or not module.ID.match(ordner.name) or not link.is_symlink() or not link.exists():
            continue
        jetzt = link.resolve().parent
        if jetzt.parent != (ordner / 'releases').resolve():
            continue
        bleibt = _behalten(module.local_releases(ordner.name), jetzt.name)
        out += [ordner / 'releases' / v for v in module.local_releases(ordner.name) if v not in bleibt]
        out += [p for p in _kinder(ordner / 'releases') if p.name.startswith('.') and p.is_dir() and _alter(p) > TAG]
    return [p for p in out if _echt(p.parent)]


def geladen() -> list[Path]:
    """Ausgepackte Update- und Moduldateien: Unter der Sperre arbeitet niemand damit."""
    return [p for ordner in (update.STATE / 'arbeit', module.STATE / 'arbeit') for p in _kinder(ordner)]


def pakete() -> list[Path]:
    return [p for ordner in (APT, APT / 'partial') for p in _kinder(ordner) if p.is_file() and p.name.endswith('.deb')]


def _journal_zuviel() -> int:
    eigene = protokoll.eigene_werte()
    if eigene & {'SystemMaxUse', 'SystemKeepFree'}:
        return 0                          # der Server hat eine eigene Grenze, das Journal hält sie selbst ein
    return max(0, groesse(LOG / 'journal') - protokoll.MAX_MB * MB) if (LOG / 'journal').is_dir() else 0


def protokolle() -> list[Path]:
    """Weggelegte Protokolle aus /var/log, älter als eine Woche; auch das letzte, wenn rsyslog abgeschaltet ist."""
    return [p for p in _kinder(LOG) if p.is_file() and _alter(p) > protokoll.TAGE * TAG and (PROTOKOLL_ALT.fullmatch(p.name) or PROTOKOLL_LIEGT.fullmatch(p.name))]


def schnappschuesse() -> list[Path]:
    """Kopien der Daten vor einem Update: je Modul bleibt die jüngste (bis module.entbehrlich), bei der Basis die beiden jüngsten und die zur vorigen Version."""
    out = update.alte_schnappschuesse()
    for ordner in _kinder(module.STATE / 'schnappschuesse'):
        if ordner.name != 'core':
            out += module.entbehrlich(ordner.name, sorted((p for p in _kinder(ordner) if p.is_dir() and module._snap_zeit(p)), key=module._snap_zeit))
    return out


def zwischenspeicher() -> list[tuple[Path, os.stat_result]]:
    """Lässt sich jederzeit neu erzeugen oder laden: (Pfad, Besitzer, mit dessen Rechten gelöscht wird)."""
    out = []
    for mid, teile in {'telefon': ('.cache',), 'dokumente': ('vorschau',)}.items():
        daten = module.DATA / mid
        if not _echt(daten):
            continue
        st = daten.lstat()
        for teil in teile:
            with datenbanken.als(st.st_uid, st.st_gid):
                out += [(p, st) for p in _kinder(daten / teil) if teil == '.cache' or (p.is_file() and _alter(p) > 7 * TAG)]
    return out


def reste() -> list[Path]:
    """Programme entfernter Module (ihre Daten bleiben)."""
    da = {*module.installed(), *module.zu_neu(), 'core'}
    return [p for p in _kinder(module.PROGRAMS) if module.ID.match(p.name) and p.name not in da and p.is_dir() and not os.path.lexists(p / 'current')
            and (p / 'releases').is_dir() and _alter(p) > TAG and not list(module.UNITS.glob(f'praxisherz-{p.name}[-.]*'))]


def zwischendateien() -> list[Path]:
    """Liegengebliebenes der Dienste in /tmp: Name von Praxisherz bzw. restic, gehört root, älter als ein Tag."""
    def eigen(p: Path) -> bool:
        st = p.lstat()
        return st.st_uid == os.geteuid() and not st.st_mode & 0o077 and _alter(p) > TAG and not _eingehaengt(p)
    return [p for ordner in TMP for p in _kinder(ordner) if ZWISCHEN.fullmatch(p.name) and eigen(p)]


def _pfade_weg(pfade: list[Path]) -> None:
    for p in pfade:
        _weg(p)


def _pakete_weg() -> None:
    if subprocess.run([module.APT, 'clean'], capture_output=True, timeout=120).returncode != 0:
        raise Fehler('Die Paketverwaltung ist gerade beschäftigt.')


def _protokolle_weg() -> None:
    protokoll.kuerzen()
    _pfade_weg(protokolle())


def _zwischenspeicher_weg() -> None:
    for p, st in zwischenspeicher():
        with datenbanken.als(st.st_uid, st.st_gid):
            _weg(p)


def _datenbanken_zahl() -> tuple[int, int]:
    lohnt = []
    for p, st in datenbanken.alle():
        gesamt, frei = datenbanken.platz(p, st)
        if datenbanken.lohnt(gesamt, frei):
            lohnt.append(frei)
    return len(lohnt), sum(lohnt)


def _datenbanken_weg() -> None:
    for p, st in datenbanken.alle():
        datenbanken.verkleinern(p, st)


def _zaehlen(liste: Callable[[], list]) -> Callable[[], tuple[int, int]]:
    def zahl() -> tuple[int, int]:
        pfade = [p[0] if isinstance(p, tuple) else p for p in liste()]
        return len(pfade), sum(groesse(p) for p in pfade)
    return zahl


def _protokolle_zahl() -> tuple[int, int]:
    n, b = _zaehlen(protokolle)()
    j = _journal_zuviel()
    return n + (j > 0), b + j


# Kennung → (zählen, löschen). Titel und Erklärung stehen in core/php/Wartung.php (Test hält die Kennungen gleich).
PUNKTE: dict[str, tuple[Callable[[], tuple[int, int]], Callable[[], None]]] = {
    'versionen': (_zaehlen(versionen), lambda: _pfade_weg(versionen())),
    'geladen': (_zaehlen(geladen), lambda: _pfade_weg(geladen())),
    'pakete': (_zaehlen(pakete), _pakete_weg),
    'protokolle': (_protokolle_zahl, _protokolle_weg),
    'schnappschuesse': (_zaehlen(schnappschuesse), lambda: _pfade_weg(schnappschuesse())),
    'zwischenspeicher': (_zaehlen(zwischenspeicher), _zwischenspeicher_weg),
    'reste': (_zaehlen(reste), lambda: _pfade_weg(reste())),
    'zwischendateien': (_zaehlen(zwischendateien), lambda: _pfade_weg(zwischendateien())),
    'datenbanken': (_datenbanken_zahl, _datenbanken_weg),
}


# ---- Ansehen ---------------------------------------------------------------------------------------------------------
def trim() -> bool:
    """Kann der Datenträger der Daten freie Blöcke zurückgeben (TRIM/Discard)?"""
    try:
        st = os.stat(module.DATA)
        p = (BLOCK / f'{os.major(st.st_dev)}:{os.minor(st.st_dev)}').resolve()
        for ordner in (p, p.parent):                # Partition → Platte
            f = ordner / 'queue' / 'discard_max_bytes'
            if f.is_file():
                return int(f.read_text()) > 0
    except (OSError, ValueError):
        pass
    return False


def belegt() -> dict[str, int]:
    """Bytes je Teil: je Modul seine Daten, dazu Programme, Protokolle, Kopien vor Updates, Paketdateien, Ordner in /home. Geteilte Dateien zählen einmal, bei den Daten."""
    gesehen: set[tuple[int, int]] = set()
    teile = {'daten:' + o.name: groesse(o, gesehen) for o in _kinder(module.DATA) if o.name not in ('module', 'update')}
    teile |= {'programme': groesse(module.PROGRAMS, gesehen), 'protokolle': groesse(LOG, gesehen), 'pakete': groesse(APT, gesehen)}
    teile['schnappschuesse'] = sum(groesse(w, gesehen) for w in {update.STATE / 'schnappschuesse', module.STATE / 'schnappschuesse'})
    teile['sicherungscache'] = groesse(Path('/var/cache/praxisherz-sicherung'), gesehen)
    teile['home'] = groesse(HOME, gesehen)
    return teile


def zuwachs(jetzt: dict[str, int], alt: dict, zeit: int) -> tuple[dict[str, int], dict]:
    """Zuwachs je Teil, umgerechnet auf 30 Tage, und die Vergleichsstände für die nächste Messung: „vergleich“ ist 30 bis 60 Tage alt, „vergleich_neu“
    wächst nach. Beide stehen in derselben Datei wie die Messung, es wird also nichts zusätzlich geschrieben. Ohne vergleich (erste 30 Tage): leer."""
    def gut(d: object) -> dict | None:
        ok = isinstance(d, dict) and isinstance(d.get('zeit'), int) and 0 < d['zeit'] <= zeit and isinstance(d.get('teile'), dict)
        return d if ok else None                        # unlesbar oder aus der Zukunft (Uhr war verstellt): neu beginnen
    vergleich, neu = gut(alt.get('vergleich')), gut(alt.get('vergleich_neu'))
    if neu is None or zeit - neu['zeit'] >= MONAT:
        vergleich, neu = neu, {'zeit': zeit, 'teile': jetzt}
    out = {}
    if vergleich and (dauer := zeit - vergleich['zeit']) >= MONAT:
        # Ein Teil, den es damals nicht gab, ist ganz dazugekommen
        out = {k: round((v - int(vergleich['teile'].get(k) or 0)) * MONAT / dauer) for k, v in jetzt.items()}
    return out, {'vergleich': vergleich, 'vergleich_neu': neu}


def unbekannt() -> list[dict]:
    """Größeres, das niemand mehr zuordnet: nur nennen, nie löschen."""
    out = [p for p in _kinder(OPT) if p.is_dir() and p != module.PROGRAMS]
    namen = {*module.installed(), *module.zu_neu()}
    out += [p for p in _kinder(module.DATA) if p.is_dir() and p.name.endswith(('.vorher', '.zurueck'))]
    out += [p for p in _kinder(module.DATA) if p.is_dir() and module.ID.match(p.name) and (module.BUNDLED / p.name / 'module.toml').is_file() and p.name not in namen]
    return [{'pfad': str(p), 'bytes': b} for p in out if (b := groesse(p)) >= 20 * MB][:20]


def stand() -> dict:
    try:
        d = json.loads((STATE / 'stand.json').read_text(encoding='utf-8'))
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def _merken(**neu) -> dict:
    d = {**stand(), **neu}
    update._write_json(STATE / 'stand.json', d)
    return d


def ansehen() -> dict:
    punkte = []
    for kennung, (zahl, _) in PUNKTE.items():
        try:
            n, b = zahl()
        except (OSError, subprocess.SubprocessError):
            n, b = 0, 0
        punkte.append({'id': kennung, 'zahl': n, 'bytes': b})
    zeit = int(time.time())
    teile = belegt()
    monat, vergleich = zuwachs(teile, stand(), zeit)
    belegung = [{'teil': k, 'bytes': v} | ({'monat': monat[k]} if k in monat else {}) for k, v in sorted(teile.items(), key=lambda x: -x[1]) if v >= MB]
    return _merken(zeit=zeit, punkte=punkte, belegung=belegung, unbekannt=unbekannt(), trim=trim(), laeuft=0, **vergleich)


def aufraeumen(punkte: list[str], von_selbst: bool = False) -> dict:
    """Die genannten Punkte löschen. Ein Fehler an einem Punkt hält die übrigen nicht auf und steht im Ergebnis."""
    punkte = [p for p in PUNKTE if p in punkte]
    fehler = []
    with ruhe():
        _merken(laeuft=int(time.time()))
        frei = dateien.frei(module.DATA)
        gewonnen = 0
        for kennung in punkte:
            zahl, weg = PUNKTE[kennung]
            try:
                if _beschaeftigt():
                    raise Fehler('übergangen, eine Sicherung hat begonnen')
                vorher = zahl()[1]
                weg()
                gewonnen += max(0, vorher - zahl()[1])
            except (OSError, Fehler, subprocess.SubprocessError) as e:
                fehler.append({'id': kennung, 'meldung': str(e) if isinstance(e, Fehler) else 'nicht vollständig gelöscht'})
                _sagen(3, f'Aufräumen „{kennung}“: {type(e).__name__}')
        if trim():
            subprocess.run(['fstrim', '-a'], capture_output=True, timeout=1800)
        gewonnen = max(gewonnen, dateien.frei(module.DATA) - frei)
    d = _merken(letzte={'zeit': int(time.time()), 'bytes': gewonnen, 'punkte': punkte, 'fehler': fehler, 'von_selbst': von_selbst}, fehler='', laeuft=0)
    _sagen(5 if gewonnen >= MB else 6, f'Aufgeräumt: {dateien.text(gewonnen) if gewonnen >= MB else "nichts zu holen"}.')
    ansehen()
    return d['letzte']


def taeglich() -> None:
    """Nächtlich: ausführliches Protokoll notfalls beenden, Stand für die Anzeige auffrischen und einmal in der Woche aufräumen."""
    protokoll.nachsehen()
    letzte = stand().get('letzte')
    faellig = not isinstance(letzte, dict) or not 0 <= time.time() - int(letzte.get('zeit') or 0) < WOCHE
    if faellig:
        try:
            aufraeumen(list(PUNKTE), von_selbst=True)
            return
        except Fehler:
            pass                 # gerade beschäftigt: morgen wieder
    ansehen()
