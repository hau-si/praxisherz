"""Systemprotokoll klein halten und auf Wunsch für kurze Zeit ausführlich schreiben (core/bin/praxisherz-wartung).

Normal: Die Dienste von Praxisherz schreiben nur, was sie selbst zu sagen haben – vor allem Fehler. Die Zeilen von systemd „gestartet“ und
„beendet“ entfallen (LogLevelMax=notice für alle praxisherz-*.service); „fehlgeschlagen“ bleibt. SyslogLevel=notice sorgt dafür, dass keine
Ausgabe eines Programms dabei verloren geht. Das Protokoll ist auf 50 MB und 7 Tage begrenzt, solange der Server dafür nichts Eigenes regelt.

Ausführlich (Einrichtung → Sicherheit → Diagnose oder „sudo praxisherz-admin protokoll an 1h“): zusätzlich jede Ausführung jedes Dienstes und die
Fortschrittszeilen der Programme. Liegt nur unter /run: endet von selbst nach einer Stunde bzw. einem Tag und immer mit einem Neustart.
Patientendaten, Rufnummern und Geheimnisse stehen auch dann nie im Protokoll.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import time
from pathlib import Path

E = os.environ.get
SYSTEMD = Path(E('PRAXISHERZ_PROTOKOLL_SYSTEMD', '/etc/systemd'))
SYSTEMD_RUN = Path(E('PRAXISHERZ_PROTOKOLL_SYSTEMD_RUN', '/run/systemd'))
RUN = Path(E('PRAXISHERZ_PROTOKOLL_RUN', '/run/praxisherz/protokoll'))
RSYSLOG = Path(E('PRAXISHERZ_PROTOKOLL_RSYSLOG', '/etc/rsyslog.d'))
ENDE = 'praxisherz-protokoll-ende'
DAUER = {'1h': 3600, '1d': 86400}

KOPF = '# Praxisherz: vom Installer geschrieben; Änderungen gehen beim nächsten Lauf verloren.\n'
DIENSTE = KOPF + '# Keine Zeile je Start und Ende eines Dienstes. Fehler und die Ausgaben der Programme bleiben.\n[Service]\nLogLevelMax=notice\nSyslogLevel=notice\n'
FREMDE = {'avahi-daemon.service': 'warning', 'sysstat-collect.service': 'notice'}      # melden sonst alle paar Minuten dasselbe
TAGE, MAX_MB = 7, 50                  # auch für aufraeumen.py; der Text dazu steht in core/php/Wartung.php (Test)
# Jeden Tag eine neue Datei: Das Journal löscht nur ganze Dateien, und sonst reichte eine über bis zu einen Monat.
JOURNAL = {'SystemMaxUse': f'{MAX_MB}M', 'SystemMaxFileSize': '8M', 'MaxRetentionSec': f'{TAGE}day', 'MaxFileSec': '1day', 'RuntimeMaxUse': '32M', 'ForwardToSyslog': 'no'}
RSYSLOG_BEKANNT = {'20-ufw.conf', '21-cloudinit.conf', '50-default.conf', 'postfix.conf', 'README'}


def _lauf(*befehl: str) -> int:
    try:
        return subprocess.run(befehl, capture_output=True, timeout=120).returncode
    except (OSError, subprocess.SubprocessError):
        return 127


def _schreiben(ziel: Path, text: str) -> bool:
    """Nur bei einer Änderung; liefert, ob geschrieben wurde."""
    try:
        if ziel.read_text(encoding='utf-8') == text:
            return False
    except OSError:
        pass
    ziel.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    neu = ziel.with_name('.' + ziel.name + '.neu')
    neu.write_text(text, encoding='utf-8')
    os.chmod(neu, 0o644)
    os.replace(neu, ziel)
    return True


def eigene_werte() -> set[str]:
    """Was der Server für das Journal selbst regelt (journald.conf und eigene Zusätze unter /etc): Das gilt weiter."""
    out: set[str] = set()
    ordner = SYSTEMD / 'journald.conf.d'
    for p in [SYSTEMD / 'journald.conf', *(sorted(ordner.glob('*.conf')) if ordner.is_dir() else [])]:
        if p.name == '50-praxisherz.conf':
            continue
        try:
            out |= {m[1] for m in re.finditer(r'^\s*([A-Za-z]+)\s*=\s*\S', p.read_text(encoding='utf-8', errors='replace'), re.M)}
        except OSError:
            continue
    return out


def journal_text(mitleser: bool = False) -> str:
    """mitleser: Ein eigenes Protokollprogramm bekommt die Zeilen weiter vom Journal (sonst verstummten etwa fail2ban oder eine Weiterleitung)."""
    eigene = eigene_werte() | ({'ForwardToSyslog'} if mitleser else set())
    if 'SystemKeepFree' in eigene:
        eigene.add('SystemMaxUse')
    return KOPF + '[Journal]\n' + ''.join(f'{k}={v}\n' for k, v in JOURNAL.items() if k not in eigene)


def rsyslog_entbehrlich() -> bool:
    """Schreibt rsyslog nur noch einmal, was schon im Journal steht? Nicht anfassen, wenn jemand etwas eingestellt hat oder fail2ban mitliest."""
    if not RSYSLOG.is_dir() or Path('/usr/bin/fail2ban-server').exists():
        return False
    if {p.name for p in RSYSLOG.iterdir()} - RSYSLOG_BEKANNT:
        return False
    try:
        r = subprocess.run(['dpkg', '--verify', 'rsyslog'], capture_output=True, text=True, timeout=60)
    except (OSError, subprocess.SubprocessError):
        return False
    return r.returncode == 0 and not r.stdout.strip()


def einrichten(lauf=_lauf) -> list[str]:
    """Bei jedem Lauf des Installers. Liefert, was sich geändert hat (für die Ausgabe)."""
    out = []
    neu = _schreiben(SYSTEMD / 'system' / 'praxisherz-.service.d' / '50-protokoll.conf', DIENSTE)
    for dienst, stufe in FREMDE.items():
        neu |= _schreiben(SYSTEMD / 'system' / f'{dienst}.d' / '50-praxisherz.conf', KOPF + f'[Service]\nLogLevelMax={stufe}\n')
    if neu:
        out.append('Dienste melden nur noch, was wichtig ist.')
    entbehrlich = rsyslog_entbehrlich()
    mitleser = not entbehrlich and lauf('systemctl', 'is-active', '--quiet', 'syslog.service') == 0
    if _schreiben(SYSTEMD / 'journald.conf.d' / '50-praxisherz.conf', journal_text(mitleser)):
        lauf('systemctl', 'restart', 'systemd-journald.service')
        kuerzen(lauf)
        out.append(f'Systemprotokoll begrenzt ({MAX_MB} MB, {TAGE} Tage; eigene Werte des Servers gelten weiter).')
    if entbehrlich and lauf('systemctl', 'is-enabled', '--quiet', 'rsyslog.service') == 0:
        lauf('systemctl', 'disable', '--now', 'syslog.socket', 'rsyslog.service')
        out.append('Doppeltes Protokoll in /var/log (rsyslog) abgeschaltet; alles steht im Systemprotokoll (journalctl).')
    return out


def kuerzen(lauf=_lauf) -> None:
    """Das Journal auf die Grenze bringen. Eigene Werte des Servers gehen vor."""
    eigene = eigene_werte()
    lauf('journalctl', '--rotate')
    if not eigene & {'SystemMaxUse', 'SystemKeepFree'}:
        lauf('journalctl', f'--vacuum-size={JOURNAL["SystemMaxUse"]}')
    if 'MaxRetentionSec' not in eigene:
        lauf('journalctl', f'--vacuum-time={TAGE}d')


# ---- Ausführliches Protokoll ------------------------------------------------------------------------------------
def bis(jetzt: float | None = None) -> int:
    """Bis wann ausführlich geschrieben wird (Unix-Zeit); 0 = aus."""
    try:
        ende = int(json.loads((RUN / 'stand.json').read_text(encoding='utf-8'))['bis'])
    except (OSError, ValueError, KeyError, TypeError):
        return 0
    return ende if ende > (time.time() if jetzt is None else jetzt) else 0


def _zusatz() -> Path:
    return SYSTEMD_RUN / 'system' / 'praxisherz-.service.d' / '90-ausfuehrlich.conf'


def an(dauer: str, lauf=_lauf, jetzt: float | None = None) -> int:
    """Einschalten. Dienste, die jede Minute laufen, sind sofort dabei; dauernd laufende sehen in stand.json nach."""
    sekunden = DAUER[dauer]
    ende = int((time.time() if jetzt is None else jetzt) + sekunden)
    lauf('systemctl', 'stop', ENDE + '.timer')
    # Zuerst das Ende sichern: Ohne Zeitgeber wird nichts eingeschaltet, sonst bliebe es an.
    if lauf('systemd-run', f'--unit={ENDE}', f'--on-active={sekunden}', '--timer-property=AccuracySec=1min', '--collect',
            '/opt/praxisherz/core/current/bin/praxisherz-wartung', 'protokoll', 'aus') != 0:
        aus(lauf)
        raise RuntimeError('Das ausführliche Protokoll ließ sich nicht einschalten.')
    RUN.mkdir(mode=0o755, parents=True, exist_ok=True)
    os.chmod(RUN, 0o755)
    _schreiben(_zusatz(), '[Service]\nLogLevelMax=debug\n')
    _schreiben(RUN / 'stand.json', json.dumps({'bis': ende}) + '\n')
    lauf('systemctl', 'daemon-reload')
    return ende


def aus(lauf=_lauf) -> bool:
    """Ausschalten; True, wenn es an war."""
    war = _zusatz().exists() or (RUN / 'stand.json').exists()
    _zusatz().unlink(missing_ok=True)
    (RUN / 'stand.json').unlink(missing_ok=True)
    if war:
        lauf('systemctl', 'daemon-reload')
    lauf('systemctl', 'stop', ENDE + '.timer')
    return war


def nachsehen(lauf=_lauf) -> None:
    """Auffangnetz (stündlich): Ist die Zeit um und der Zeitgeber ausgeblieben, jetzt ausschalten."""
    if not bis() and (_zusatz().exists() or (RUN / 'stand.json').exists()):
        aus(lauf)
