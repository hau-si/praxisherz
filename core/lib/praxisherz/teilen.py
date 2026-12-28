"""Unveränderte Programmdateien nur einmal ablegen: Eine neue Fassung bekommt statt einer Kopie einen harten Verweis auf dieselbe Datei der vorigen.

Verwiesen wird nur, wenn die alte Datei genau das ist, was sonst geschrieben würde: gleiche Prüfsumme (beim Auspacken die aus dem Manifest des Releases, beim
Einsetzen die der eben geprüften neuen Datei), gleiche Größe, gleicher Besitzer, gleiche Rechte, gewöhnliche Datei, selber Datenträger. Sonst entsteht eine Kopie.

Beide Fassungen zeigen danach auf denselben Inhalt. Deshalb gilt für alles unter /opt/praxisherz/<teil>/releases: **nie in eine Datei hineinschreiben**, nur neu
anlegen und umbenennen oder löschen (Test tests/core/test_teilen.py). Löschen nimmt nur einen Namen weg, die andere Fassung behält ihre Datei.

  python3 -I -B teilen.py QUELLE ZIEL VORIGE     (installer/install.sh; braucht nur die Standardbibliothek, weil Teile der Basis hier noch fehlen können)
"""
from __future__ import annotations

import hashlib
import os
import shutil
import stat
import sys
from collections.abc import Callable
from pathlib import Path


def _rechte(modus: int) -> int:
    """Programmdateien haben nur zwei Rechte (wie chmod u=rwX,go=rX)."""
    return 0o755 if modus & 0o111 else 0o644


def _summe(fd: int) -> str:
    h = hashlib.sha256()
    while block := os.read(fd, 1 << 20):
        h.update(block)
    return h.hexdigest()


def verweisen(alt: Path, ziel: Path, sha256: str, groesse: int, rechte: int) -> bool:
    """ziel als weiteren Namen der Datei alt anlegen, wenn sie genau passt. False = nichts angelegt, der Aufrufer schreibt selbst."""
    try:
        fd = os.open(alt, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return False
    try:
        st = os.fstat(fd)
        if not stat.S_ISREG(st.st_mode) or st.st_size != groesse or stat.S_IMODE(st.st_mode) != rechte or (st.st_uid, st.st_gid) != (os.geteuid(), os.getegid()) \
                or st.st_dev != os.stat(ziel.parent).st_dev or _summe(fd) != sha256:
            return False
        os.link(alt, ziel, follow_symlinks=False)
        neu = os.lstat(ziel)
        if (neu.st_dev, neu.st_ino) == (st.st_dev, st.st_ino):
            return True
        os.unlink(ziel)                 # alt wurde währenddessen ausgetauscht
    except OSError:                     # anderer Datenträger, zu viele Namen, Dateisystem ohne harte Verweise
        pass
    finally:
        os.close(fd)
    return False


def ordner(verweis: Path) -> Path | None:
    """Wohin „current“ zeigt; None, wenn es noch keine Fassung gibt."""
    try:
        ziel = Path(os.path.realpath(verweis, strict=True))
    except OSError:
        return None
    return ziel if ziel.is_dir() else None


def stelle(vorige: Path | None, rel: str) -> Path | None:
    """Dieselbe Datei in der vorigen Fassung; None, wenn es sie nicht gibt oder ein Verweis auf dem Weg liegt."""
    if vorige is None:
        return None
    p = vorige / rel
    return p if os.path.realpath(p.parent) == str(p.parent) else None


def kopierer(quelle: Path, vorige: Path | None, sonst: Callable = shutil.copyfile) -> Callable[[str, str], str]:
    """copy_function für shutil.copytree: mit der vorigen Fassung teilen, sonst kopieren."""
    def eine(von: str, nach: str) -> str:
        alt = stelle(vorige, os.path.relpath(von, quelle)) if not os.path.islink(von) else None
        if alt is not None:
            try:
                passt = os.lstat(alt).st_size == os.stat(von).st_size       # erst dann lohnt es, beide zu lesen
            except OSError:
                passt = False
            if passt:
                with open(von, 'rb') as f:
                    st = os.fstat(f.fileno())
                    summe = _summe(f.fileno())
                if verweisen(alt, Path(nach), summe, st.st_size, _rechte(st.st_mode)):
                    return nach
        sonst(von, nach)
        if sonst is shutil.copyfile:                    # copy2 bringt Rechte und Zeit selbst mit
            os.chmod(nach, _rechte(os.stat(von).st_mode))
        return nach
    return eine


def kopieren(quelle: Path, ziel: Path, vorige: Path | None) -> None:
    """Wie „cp -r quelle/. ziel/“; was in der vorigen Fassung an derselben Stelle gleich liegt, wird geteilt. ziel muss leer sein oder fehlen."""
    if ziel.exists() and any(ziel.iterdir()):
        raise OSError('Der Zielordner ist nicht leer.')       # sonst träfe eine Kopie womöglich eine geteilte Datei
    shutil.copytree(quelle, ziel, symlinks=True, dirs_exist_ok=True, copy_function=kopierer(quelle, vorige))
    os.utime(ziel)                      # copytree übernimmt die Zeit des Ordners; aufraeumen.versionen hielte eine laufende Installation sonst für einen alten Rest


if __name__ == '__main__':
    try:
        kopieren(Path(sys.argv[1]).resolve(), Path(sys.argv[2]), ordner(Path(sys.argv[3])))
    except (OSError, shutil.Error, IndexError) as e:
        print(f'Teilen mit der vorigen Fassung nicht möglich ({type(e).__name__}), es wird kopiert.', file=sys.stderr)
        sys.exit(1)
