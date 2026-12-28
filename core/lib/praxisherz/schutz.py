"""Messwerte des Servers für „Schutz prüfen“ (Einrichtung → Sicherheit), die nur root sieht: Verschlüsselung der Festplatte, Sicherheitsupdates
von Ubuntu, älterer Kernel. Läuft beim Einsammeln der Überblicke mit (praxisherz-ueberblick), höchstens alle sechs Stunden.

Alles wird nur gelesen (apt-get mit -s = nur rechnen); was sich nicht feststellen lässt, steht als None da und wird nie als „gut“ gezeigt.
Bewertet wird in core/php/Schutz.php. Tests: tests/core/test_schutz.py mit ersetzten Programmen.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import time
from pathlib import Path

from . import neustart

ALLE = 6 * 3600
STEMPEL = Path(os.environ.get('PRAXISHERZ_SCHUTZ_STEMPEL', '/var/lib/apt/periodic/unattended-upgrades-stamp'))
UNATTENDED = Path('/usr/bin/unattended-upgrade')


def _aus(cmd: list[str], timeout: int = 60) -> str | None:
    try:
        r = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, env={**os.environ, 'LC_ALL': 'C.UTF-8', 'LANGUAGE': 'C'})
    except (OSError, subprocess.SubprocessError):
        return None
    return r.stdout if r.returncode == 0 else None


def verschluesselt(ordner: str = '/var/lib/praxisherz') -> bool | None:
    """Liegen System und Daten auf einem verschlüsselten Datenträger (LUKS)? Eine Verschlüsselung unterhalb einer VM ist von hier nicht zu sehen."""
    alle = []
    for ort in ('/', ordner):
        quelle = (_aus(['/usr/bin/findmnt', '-nvo', 'SOURCE', '-T', ort]) or '').strip().splitlines()
        arten = _aus(['/usr/bin/lsblk', '-snro', 'TYPE', quelle[0]]) if quelle and quelle[0].startswith('/dev/') else None
        if not arten:
            return None
        alle.append('crypt' in arten.split())
    return all(alle)


def ubuntu() -> dict:
    """Automatische Sicherheitsupdates: eingeschaltet, letzter Lauf, Zahl der ausstehenden aus der Sicherheitsquelle."""
    conf = _aus(['/usr/bin/apt-config', 'dump', 'APT::Periodic::Unattended-Upgrade'])
    m = re.search(r'"(\d+)"', conf or '')
    an = None if conf is None else bool(m and int(m.group(1)) > 0 and UNATTENDED.exists())
    try:
        lauf = int(STEMPEL.stat().st_mtime)
    except OSError:
        lauf = None
    plan = _aus(['/usr/bin/apt-get', '-s', '-q', 'dist-upgrade'], 180)
    offen = None if plan is None else sum(1 for z in plan.splitlines() if z.startswith('Inst ') and '-security' in z)
    return {'an': an, 'lauf': lauf, 'offen': offen}


def alter_kernel() -> bool | None:
    """Läuft noch ein älterer Kernel als der installierte? (needrestart: 3 = Neustart nötig)"""
    aus = _aus(['/usr/sbin/needrestart', '-b', '-k'])
    m = re.search(r'^NEEDRESTART-KSTA:\s*(\d)', aus or '', re.M)
    return None if not m else m.group(1) == '3'


def messen(sofort: bool = False, jetzt: float | None = None) -> bool:
    """Messen und ablegen; True, wenn gemessen wurde. Wirft nie (der Überblick der Module hängt nicht daran)."""
    jetzt = time.time() if jetzt is None else jetzt
    f = neustart.STATE / 'schutz.json'
    try:
        try:
            if not sofort and 0 <= jetzt - json.loads(f.read_text(encoding='utf-8'))['zeit'] < ALLE:
                return False
        except (OSError, ValueError, KeyError, TypeError):
            pass
        kernel = alter_kernel()
        werte = {'zeit': int(jetzt), 'verschluesselt': verschluesselt(), 'ubuntu': ubuntu()}
        neustart.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
        neu = f.with_name('.schutz.json.neu')
        neu.write_text(json.dumps(werte), encoding='utf-8')
        os.chmod(neu, 0o644)
        os.replace(neu, f)
        if kernel:
            neustart.kernel_melden(True)
        neustart.nachpruefen()
        return True
    except OSError:
        return False
