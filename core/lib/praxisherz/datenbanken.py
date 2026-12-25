"""Datenbanken offen halten und bei Bedarf verkleinern (praxisherz-datenbanken.service, core/bin/praxisherz-datenbanken).

Offen halten: Webseiten und Minutendienste öffnen eine Datenbank nur kurz. Ist dabei sonst niemand verbunden, schreibt SQLite im WAL-Betrieb beim
Schließen jedes Mal das ganze Schreibprotokoll in die Datenbank, löscht es und legt es beim nächsten Öffnen neu an – selbst nach bloßem Lesen.
Das sind bis zu fünf erzwungene Schreibvorgänge statt einem. Eine einzige Verbindung, die offen bleibt, genügt dagegen.

Je Datenordner ein eigener Prozess, der die root-Rechte für immer ablegt, bevor er eine Datei öffnet: Datenbanken der Module liest root nie selbst.
Er liest nur einmal den Aufbau der Datei und hält danach keine Sperre, die jemanden aufhält. Wird eine Datei ausgetauscht (Zurückspielen, Rückweg
nach einem Update, Modul entfernt), beendet sich dieser Prozess hart und fängt neu an: Beim ordentlichen Schließen würde SQLite das
Schreibprotokoll der NEUEN Datei löschen. Deshalb nie con.close() auf eine gehaltene Verbindung.
"""
from __future__ import annotations

import json
import os
import sqlite3
import stat
import time
from collections.abc import Callable
from contextlib import contextmanager
from pathlib import Path

from . import dateien

DATA = Path(os.environ.get('PRAXISHERZ_DATENBANKEN_ORT', '/var/lib/praxisherz'))
PAUSE = 60                        # Sekunden zwischen zwei Blicken (nur stat, schreibt nichts)
MB = 1 << 20
NIE = frozenset({'module', 'update', 'sicherung', 'ablage', 'ki', 'libretranslate'})      # keine laufenden Datenbanken bzw. Schnappschüsse


@contextmanager
def als(uid: int, gid: int):
    """Mit den Rechten des Besitzers arbeiten (nur als root; sonst unverändert)."""
    if os.geteuid() != 0 or uid == 0:
        yield
        return
    gruppen = os.getgroups()
    os.setgroups([gid])
    os.setegid(gid)
    os.seteuid(uid)
    try:
        yield
    finally:
        os.seteuid(0)
        os.setegid(0)
        os.setgroups(gruppen)


def _ablegen(uid: int, gid: int) -> None:
    """Die Rechte des Besitzers annehmen, ohne Rückweg (nur in einem eigenen Prozess)."""
    if os.geteuid() == 0 and uid != 0:
        os.setgroups([gid])
        os.setresgid(gid, gid, gid)
        os.setresuid(uid, uid, uid)


def _im_kind(eigner: os.stat_result, tun: Callable[[], object], sonst):
    """tun() in einem eigenen Prozess mit den Rechten des Besitzers; sein Ergebnis (JSON). Scheitert der Prozess: sonst."""
    lesen, schreiben = os.pipe()
    pid = os.fork()
    if pid == 0:
        try:
            _ablegen(eigner.st_uid, eigner.st_gid)
            os.write(schreiben, json.dumps(tun()).encode())
        except BaseException:
            os._exit(1)
        os._exit(0)
    os.close(schreiben)
    with os.fdopen(lesen, 'rb') as f:
        text = f.read()
    ok = os.waitpid(pid, 0)[1] == 0
    return json.loads(text) if ok and text else sonst


def _wal(ordner: int, name: str) -> os.stat_result | None:
    """Normale SQLite-Datei im WAL-Betrieb? (Kennung im Kopf der Datei, Bytes 18 und 19)"""
    try:
        fd = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=ordner)
    except OSError:
        return None
    try:
        st = os.fstat(fd)
        if not stat.S_ISREG(st.st_mode):
            return None
        kopf = os.read(fd, 20)
        return st if kopf.startswith(dateien.SQLITE_KOPF) and kopf[18:20] == b'\x02\x02' else None
    except OSError:
        return None
    finally:
        os.close(fd)


def _kennung(pfad: str) -> tuple[int, int]:
    st = os.lstat(pfad)
    return st.st_dev, st.st_ino


def ordner_der_module() -> list[tuple[Path, os.stat_result]]:
    out = []
    for p in sorted(DATA.iterdir()) if DATA.is_dir() else []:
        try:
            st = p.lstat()
        except OSError:
            continue
        if stat.S_ISDIR(st.st_mode) and p.name not in NIE and not p.name.endswith(('.zurueck', '.vorher')):
            out.append((p, st))
    return out


class Halter:
    """Hält die Datenbanken eines Datenordners offen. Läuft schon mit den Rechten des Besitzers."""

    def __init__(self, ordner: Path) -> None:
        self.ordner = ordner
        self.offen: dict[str, tuple[sqlite3.Connection, tuple[int, int]]] = {}
        self.shm: dict[str, tuple[int, int]] = {}          # erst da, wenn die Verbindung wirklich hält
        self.gemeldet: set[str] = set()

    def ausgetauscht(self) -> bool:
        """Datei oder ihre Nebendatei -shm ausgetauscht oder weg?"""
        try:
            return any(_kennung(pfad) != kennung or (pfad in self.shm and _kennung(pfad + '-shm') != self.shm[pfad]) for pfad, (_con, kennung) in self.offen.items())
        except OSError:
            return True

    def _melden(self, was: str, e: Exception) -> None:
        if was not in self.gemeldet:
            self.gemeldet.add(was)
            print(f'<4>{was}: Datenbank lässt sich nicht offen halten ({type(e).__name__}).', flush=True)

    def suchen(self) -> int:
        """Neue Datenbanken öffnen. Schon gehaltene Dateien nie noch einmal anfassen: Schlösse der Prozess sie, wären seine Sperren weg."""
        neu = 0
        try:
            dfd = os.open(self.ordner, dateien.ORDNER)
        except OSError as e:
            self._melden(self.ordner.name, e)
            return 0
        try:
            besitzer = os.fstat(dfd).st_uid
            for name in sorted(os.listdir(dfd)):
                pfad = str(self.ordner / name)
                if name.startswith('.') or not dateien.SQLITE.search(name) or pfad in self.shm:
                    continue
                try:
                    if pfad not in self.offen:
                        datei = _wal(dfd, name)
                        if datei is None or datei.st_uid != besitzer:
                            continue
                        con = sqlite3.connect(pfad, timeout=5, isolation_level=None)
                        self.offen[pfad] = (con, (datei.st_dev, datei.st_ino))      # vor dem Lesen: auch nach einem Fehler nicht schließen
                    # Gerade beschäftigt: beim nächsten Blick mit derselben Verbindung noch einmal.
                    self.offen[pfad][0].execute('SELECT count(*) FROM sqlite_master').fetchall()
                    self.shm[pfad] = _kennung(pfad + '-shm')
                    neu += 1
                except (OSError, sqlite3.Error) as e:
                    self._melden(pfad, e)
        finally:
            os.close(dfd)
        return neu


def ordner_halten(ordner: Path, pause: float = PAUSE) -> None:
    """Kehrt zurück, sobald eine Datei ausgetauscht wurde oder es nichts zu halten gibt. Danach den Prozess hart beenden (os._exit)."""
    halter = Halter(ordner)
    while True:
        halter.suchen()
        if not halter.offen or halter.ausgetauscht():
            return
        time.sleep(pause)


def nachsehen(kinder: dict[Path, int], pause: float = PAUSE) -> None:
    """Je Datenordner ein Prozess; beendete kommen beim nächsten Blick wieder. Ordner von root haben keine Datenbank eines Moduls."""
    for ordner, pid in list(kinder.items()):
        if os.waitpid(pid, os.WNOHANG)[0]:
            del kinder[ordner]
    for ordner, st in ordner_der_module():
        if ordner in kinder or (st.st_uid == 0 and os.geteuid() == 0):
            continue
        pid = os.fork()
        if pid == 0:
            try:
                _ablegen(st.st_uid, st.st_gid)
                ordner_halten(ordner, pause)
            finally:
                os._exit(0)
        kinder[ordner] = pid


def halten() -> None:
    kinder: dict[Path, int] = {}
    while True:
        nachsehen(kinder)
        time.sleep(PAUSE)


def leer(pfad: Path) -> tuple[int, int]:
    """(Bytes gesamt, davon frei) einer Datenbank; (0, 0), wenn sie sich nicht lesen lässt."""
    try:
        con = sqlite3.connect(f'file:{pfad}?mode=ro', uri=True, timeout=5)
        try:
            seite, n, frei = (con.execute(f'PRAGMA {x}').fetchone()[0] for x in ('page_size', 'page_count', 'freelist_count'))
        finally:
            con.close()
        return n * seite, frei * seite
    except sqlite3.Error:
        return 0, 0


def lohnt(gesamt: int, frei: int) -> bool:
    """Nur, wenn es sich lohnt und schnell geht: Das Verkleinern schreibt die ganze Datei neu, und so lange kann das Modul nichts speichern (es wartet
    5 bis 10 Sekunden). Bei großen Datenbanken bleibt der freie Platz darin; SQLite benutzt ihn wieder."""
    return frei >= 50 * MB and frei * 4 >= gesamt and gesamt - frei <= 100 * MB


def verkleinern(pfad: Path, eigner: os.stat_result) -> int:
    """Freien Platz einer Datenbank an das Dateisystem zurückgeben; liefert die gewonnenen Bytes (0 = gerade in Benutzung oder nichts zu holen)."""
    def tun() -> int:
        if pfad.is_symlink() or not pfad.is_file():
            return 0
        gesamt, frei = leer(pfad)
        if not lohnt(gesamt, frei) or dateien.platz_fehlt(pfad.parent, 2 * (gesamt - frei)):
            return 0
        con = sqlite3.connect(pfad, timeout=5, isolation_level=None)
        try:
            con.execute('VACUUM')
            con.execute('PRAGMA wal_checkpoint(TRUNCATE)').fetchall()
        except sqlite3.OperationalError:
            return 0                     # beschäftigt: beim nächsten Mal
        finally:
            con.close()
        return max(0, gesamt - leer(pfad)[0])
    return _im_kind(eigner, tun, 0)


def platz(pfad: Path, eigner: os.stat_result) -> tuple[int, int]:
    """leer() mit den Rechten des Besitzers."""
    gesamt, frei = _im_kind(eigner, lambda: leer(pfad), [0, 0])
    return gesamt, frei


def alle() -> list[tuple[Path, os.stat_result]]:
    """Datenbanken der Basis und der Module (oberste Ebene der Datenordner), nie Verweise."""
    out = []
    for ordner, st in ordner_der_module():
        try:
            with als(st.st_uid, st.st_gid):
                out += [(p, st) for p in sorted(ordner.iterdir()) if dateien.SQLITE.search(p.name) and not p.name.startswith('.') and not p.is_symlink() and p.is_file()]
        except OSError:
            continue
    return out
