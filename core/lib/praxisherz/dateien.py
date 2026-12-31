"""Ordner kopieren und Besitzer setzen, ohne über austauschbare Verweise aus dem Ordner hinauszukommen (Hilfen für root-Dienste).

Die Datenordner gehören den Modulbenutzern. Ein Modul könnte einen Unterordner genau zwischen Prüfung und Zugriff durch einen Verweis
ersetzen; ein Zugriff über zusammengesetzte Pfade träfe dann eine fremde Datei. Hier läuft deshalb alles über geöffnete Ordner (dir_fd)
und O_NOFOLLOW: Verweise werden als Verweise übernommen, nie verfolgt.
"""
from __future__ import annotations

import errno
import json
import os
import re
import secrets
import shutil
import stat
import time
from collections.abc import Callable
from pathlib import Path
from typing import BinaryIO

SQLITE = re.compile(r'\.(db|sqlite|sqlite3)$')
SQLITE_KOPF = b'SQLite format 3\x00'
BEIWAGEN = ('-wal', '-shm', '-journal')          # Nebendateien einer SQLite-Datenbank
ORDNER = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW
GB = 1024 ** 3


def ist_datenbank(name: str) -> bool:
    """SQLite-Datei oder eine ihrer Nebendateien (nach dem Namen)."""
    for b in BEIWAGEN:
        name = name.removesuffix(b)
    return bool(SQLITE.search(name))


def _passt(rel: str, liste) -> bool:
    return any(rel == p or rel.startswith(p + '/') for p in liste)


def kopieren(src: Path, dst: Path, ohne=(), hart: Callable[[str], bool] | None = None, vorab: bool = False) -> None:
    """dst wird ein Abbild von src: neue und geänderte Dateien kopieren, Überzähliges entfernen; Rechte, Zeiten und Besitzer kommen mit.

    ohne: relative Pfade, die ausgelassen werden. hart(rel): Datei nur verlinken (nur für Dateien, die nie an Ort und Stelle geändert werden).
    vorab: erster Durchgang bei laufenden Diensten – Datenbanken und eben erst geänderte Dateien bleiben für den zweiten Durchgang (nach dem
    Anhalten) liegen; der kopiert dann nur noch, was fehlt oder sich geändert hat. Sockets, Pipes und Gerätedateien werden übergangen."""
    os.makedirs(dst.parent, mode=0o700, exist_ok=True)
    try:
        os.mkdir(dst, 0o700)
    except FileExistsError:
        pass
    root = os.geteuid() == 0

    def besitz(fd: int, st: os.stat_result, zeiten: bool = True) -> None:
        if root:
            os.fchown(fd, st.st_uid, st.st_gid)
        os.fchmod(fd, stat.S_IMODE(st.st_mode))
        if zeiten:
            os.utime(fd, ns=(st.st_atime_ns, st.st_mtime_ns))

    def weg(dfd: int, name: str) -> None:
        try:
            os.unlink(name, dir_fd=dfd)
        except FileNotFoundError:
            pass
        except (IsADirectoryError, PermissionError):
            shutil.rmtree(name, dir_fd=dfd)

    def datei(sfd: int, dfd: int, name: str, rel: str) -> None:
        q = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=sfd)
        try:
            st = os.fstat(q)
            if not stat.S_ISREG(st.st_mode):
                return
            try:
                da = os.stat(name, dir_fd=dfd, follow_symlinks=False)
            except FileNotFoundError:
                da = None
            if da is not None:
                gleich = stat.S_ISREG(da.st_mode) and (da.st_size, da.st_mtime_ns) == (st.st_size, st.st_mtime_ns)
                if gleich and not ist_datenbank(name):
                    if root and (da.st_uid, da.st_gid) != (st.st_uid, st.st_gid):
                        os.chown(name, st.st_uid, st.st_gid, dir_fd=dfd, follow_symlinks=False)
                    return
                weg(dfd, name)
            if hart is not None and hart(rel):
                try:
                    os.link(name, name, src_dir_fd=sfd, dst_dir_fd=dfd, follow_symlinks=False)
                    neu = os.stat(name, dir_fd=dfd, follow_symlinks=False)
                    if (neu.st_ino, neu.st_dev) == (st.st_ino, st.st_dev):
                        return
                    weg(dfd, name)               # inzwischen ausgetauscht: doch kopieren
                except OSError as e:
                    if e.errno not in (errno.EXDEV, errno.EPERM, errno.EMLINK, errno.ENOENT, errno.EOPNOTSUPP):
                        raise
            z = os.open(name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=dfd)
            with open(z, 'wb', closefd=True) as aus:
                with open(q, 'rb', closefd=False) as ein:
                    shutil.copyfileobj(ein, aus, 1 << 20)
                aus.flush()
                besitz(aus.fileno(), st)
        finally:
            os.close(q)

    def ordner(sfd: int, dfd: int, rel: str) -> None:
        namen = os.listdir(sfd)
        soll = {n for n in namen if not _passt(rel + n, ohne)}
        for n in os.listdir(dfd):
            if n not in soll:
                weg(dfd, n)
        for n in sorted(soll):
            pfad = rel + n
            try:
                st = os.stat(n, dir_fd=sfd, follow_symlinks=False)
                if stat.S_ISDIR(st.st_mode):
                    s2 = os.open(n, ORDNER, dir_fd=sfd)
                    try:
                        try:
                            os.mkdir(n, 0o700, dir_fd=dfd)
                        except FileExistsError:
                            if not stat.S_ISDIR(os.stat(n, dir_fd=dfd, follow_symlinks=False).st_mode):
                                weg(dfd, n)
                                os.mkdir(n, 0o700, dir_fd=dfd)
                        d2 = os.open(n, ORDNER, dir_fd=dfd)
                        try:
                            ordner(s2, d2, pfad + '/')
                            besitz(d2, os.fstat(s2))
                        finally:
                            os.close(d2)
                    finally:
                        os.close(s2)
                elif stat.S_ISLNK(st.st_mode):
                    ziel = os.readlink(n, dir_fd=sfd)
                    weg(dfd, n)
                    os.symlink(ziel, n, dir_fd=dfd)
                    if root:
                        os.chown(n, st.st_uid, st.st_gid, dir_fd=dfd, follow_symlinks=False)
                elif stat.S_ISREG(st.st_mode):
                    if vorab and (ist_datenbank(n) or st.st_mtime > time.time() - 2):
                        continue
                    datei(sfd, dfd, n, pfad)
                else:
                    weg(dfd, n)
            except OSError as e:
                if e.errno not in (errno.ENOENT, errno.ELOOP, errno.ENOTDIR, errno.ENXIO):
                    raise                        # inzwischen entfernt oder ausgetauscht: übergehen; alles andere (z. B. Platte voll) bricht ab

    s, d = os.open(src, ORDNER), os.open(dst, ORDNER)
    try:
        ordner(s, d, '')
        besitz(d, os.fstat(s))
    finally:
        os.close(s)
        os.close(d)


def groesse(ordner: Path, ohne=(), hart: Callable[[str], bool] | None = None) -> int:
    """Bytes, die kopieren() mit denselben Angaben höchstens schreibt."""
    summe = 0
    for wurzel, ordnernamen, dateien in os.walk(ordner):
        rel = os.path.relpath(wurzel, ordner)
        rel = '' if rel == '.' else rel + '/'
        ordnernamen[:] = [n for n in ordnernamen if not _passt(rel + n, ohne)]
        for n in dateien:
            if _passt(rel + n, ohne) or (hart is not None and hart(rel + n)):
                continue
            try:
                st = os.lstat(os.path.join(wurzel, n))
            except OSError:
                continue
            if stat.S_ISREG(st.st_mode):
                summe += st.st_size
    return summe


def besitz_setzen(ordner: Path, uid: int, gid: int, nur_von: int | None = None) -> None:
    """Alles unter ordner (samt ordner selbst) gehört danach uid:gid. nur_von: nur, was bisher diesem Benutzer gehört. Folgt nie Verweisen."""
    def setze(name: str, dfd: int) -> None:
        try:
            if nur_von is None or os.stat(name, dir_fd=dfd, follow_symlinks=False).st_uid == nur_von:
                os.chown(name, uid, gid, dir_fd=dfd, follow_symlinks=False)
        except FileNotFoundError:
            pass

    for _wurzel, ordnernamen, dateien, dfd in os.fwalk(ordner, topdown=False, follow_symlinks=False):
        for n in (*ordnernamen, *dateien):
            setze(n, dfd)
    fd = os.open(ordner, ORDNER)
    try:
        if nur_von is None or os.fstat(fd).st_uid == nur_von:
            os.fchown(fd, uid, gid)
    finally:
        os.close(fd)


def rechte(pfad: Path, mode: int, besitz: tuple[int, int] | None = None, ordner: bool = False) -> bool:
    """Besitzer und Rechte einer vorhandenen Datei (ordner: eines Ordners) setzen, die in einem fremden Ordner liegt: über die geöffnete Datei,
    nie durch einen Verweis und nie an einer Datei mit weiteren Namen. False, wenn dort etwas anderes liegt oder nichts mehr."""
    try:
        fd = os.open(pfad, ORDNER if ordner else os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return False
    try:
        st = os.fstat(fd)
        if not ordner and (not stat.S_ISREG(st.st_mode) or st.st_nlink != 1):
            return False
        if besitz:
            os.fchown(fd, *besitz)
        os.fchmod(fd, mode)
        return True
    finally:
        os.close(fd)


def frei(pfad: Path) -> int:
    """Freier Platz (Bytes, wie ihn Dienste ohne root bekommen) auf dem Datenträger des nächsten vorhandenen Ordners."""
    while not pfad.exists() and pfad != pfad.parent:
        pfad = pfad.parent
    st = os.statvfs(pfad)
    return st.f_bavail * st.f_frsize


def platz_fehlt(pfad: Path, bedarf: int, reserve: int = GB // 2) -> str:
    """Leer, wenn bedarf + reserve auf dem Datenträger frei sind, sonst eine verständliche Meldung."""
    da = frei(pfad)
    if da >= bedarf + reserve:
        return ''
    return f'Auf dem Server ist zu wenig Platz: gebraucht werden etwa {text(bedarf + reserve)}, frei sind {text(da)}.'


def text(n: int) -> str:
    return (f'{n / GB:.1f} GB' if n >= GB else f'{max(1, n // (1024 * 1024))} MB').replace('.', ',')


# ---- Einzelne Dateien in Ordnern, die einem anderen Benutzer gehören -------------------------------------------------
def unveraendert(pfad: Path, neu: dict, alter: int = 3600) -> bool:
    """Steht in dieser Statusdatei schon dasselbe (bis auf „zeit“, und die ist höchstens eine Stunde alt)? Dann muss nichts auf die Platte."""
    try:
        alt = json.loads(pfad.read_text(encoding='utf-8'))
        her = int(neu['zeit']) - int(alt['zeit'])
    except (OSError, ValueError, KeyError, TypeError):
        return False
    ohne = {k: v for k, v in alt.items() if k != 'zeit'}
    return 0 <= her < alter and ohne == json.loads(json.dumps({k: v for k, v in neu.items() if k != 'zeit'}))


def lesen(pfad: Path, grenze: int) -> bytes:
    """Inhalt einer normalen Datei, höchstens grenze + 1 Bytes. Verweise, Pipes und Geräte lehnt es ab (OSError), ohne je zu warten."""
    fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    try:
        if not stat.S_ISREG(os.fstat(fd).st_mode):
            raise OSError(errno.EINVAL, 'keine normale Datei')
        teile, da = [], 0
        while da <= grenze and (block := os.read(fd, min(1 << 20, grenze + 1 - da))):
            teile.append(block)
            da += len(block)
        return b''.join(teile)
    finally:
        os.close(fd)


def kopie_holen(pfad: Path, ziel: Path, grenze: int) -> int:
    """Normale Datei (nie ein Verweis) nach ziel kopieren; liefert die Größe. ValueError, wenn sie größer als grenze ist."""
    fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with open(fd, 'rb') as ein:
        if not stat.S_ISREG(os.fstat(fd).st_mode):
            raise OSError(errno.EINVAL, 'keine normale Datei')
        z = os.open(ziel, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
        with open(z, 'wb') as aus:
            da = 0
            while block := ein.read(1 << 20):
                da += len(block)
                if da > grenze:
                    raise ValueError('zu groß')
                aus.write(block)
    return da


def schreiben(ordner: Path, name: str, inhalt: bytes | Path | BinaryIO, mode: int, besitz: tuple[int, int] | None = None) -> None:
    """Datei in einem fremden Ordner atomar ersetzen: neue Datei mit zufälligem Namen (O_EXCL) über den geöffneten Ordner, dann umbenennen.
    Weder ein untergeschobener Verweis noch eine Pipe unter dem Namen wird beschrieben.
    inhalt: Bytes, geöffnete Datei oder Pfad einer eigenen Datei. besitz: (uid, gid) der neuen Datei."""
    dfd = os.open(ordner, ORDNER)
    try:
        neu = f'.{name}.{secrets.token_hex(8)}.neu'
        fd = os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600, dir_fd=dfd)
        try:
            with open(fd, 'wb') as f:
                if isinstance(inhalt, bytes):
                    f.write(inhalt)
                elif not isinstance(inhalt, Path):
                    shutil.copyfileobj(inhalt, f, 1 << 20)
                else:
                    with open(inhalt, 'rb') as q:
                        shutil.copyfileobj(q, f, 1 << 20)
                f.flush()
                if besitz:
                    os.fchown(fd, *besitz)           # vor den Rechten: chown nimmt Sonderbits weg
                os.fchmod(fd, mode)
            os.rename(neu, name, src_dir_fd=dfd, dst_dir_fd=dfd)
        except BaseException:
            os.unlink(neu, dir_fd=dfd)
            raise
    finally:
        os.close(dfd)
