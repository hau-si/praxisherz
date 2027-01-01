"""Virenschutz (ClamAV) aus der Weboberfläche einrichten oder entfernen – root-Dienst, Aufruf über `praxisherz-verbindungen virenschutz`.

Wunsch des Nutzers 20.12.2026: ohne Befehl am Server. Einrichtung → Sicherheit → Virenschutz legt den Auftrag ab (verbindungen.py);
ausgeführt wird er in einer eigenen, vorübergehenden systemd-Einheit (systemd-run), weil das Laden der Pakete und der Signaturen einige
Minuten dauert. ClamAV kommt aus den Paketquellen von Ubuntu (clamav-daemon, clamav-freshclam, clamdscan), ist frei (GPL) und kostet nichts.

- Einrichten: Pakete installieren, Signaturen einmal laden (freshclam), Dienste clamav-freshclam und clamav-daemon einschalten, warten,
  bis der Socket /run/clamav/clamd.ctl da ist.
- Entfernen: Dienste stoppen, Pakete entfernen (die Signaturen unter /var/lib/clamav räumt apt mit „purge“ weg).
- Stand für das Webinterface: /var/lib/praxisherz/verbindungen/virenschutz.json. Module (Dokumente) erkennen ClamAV selbst am Programm.
"""
from __future__ import annotations

import json
import os
import subprocess
import time
from pathlib import Path

E = os.environ.get
STAND = Path(E('PRAXISHERZ_VIREN_STAND', '/var/lib/praxisherz/verbindungen/virenschutz.json'))
AUFTRAG = Path(E('PRAXISHERZ_VIREN_AUFTRAG', '/var/lib/praxisherz/verbindungen/virenschutz-auftrag.json'))
SOCKET = Path(E('PRAXISHERZ_VIREN_SOCKET', '/run/clamav/clamd.ctl'))
SIGNATUREN = Path(E('PRAXISHERZ_VIREN_SIGNATUREN', '/var/lib/clamav'))
PROGRAMM = E('PRAXISHERZ_VIREN_PROGRAMM', '/opt/praxisherz/core/current/bin/praxisherz-verbindungen')
TROCKEN = E('PRAXISHERZ_VIREN_TROCKEN', '') == '1'   # Tests: keine Systembefehle
PAKETE = ['clamav-daemon', 'clamav-freshclam', 'clamdscan']   # clamdscan: das Programm, mit dem die Module prüfen; apt nimmt es von selbst nicht mit
PRUEFER = Path(E('PRAXISHERZ_VIREN_PRUEFER', '/usr/bin/clamdscan'))
EINHEIT = 'praxisherz-virenschutz'
WARTEN = int(E('PRAXISHERZ_VIREN_WARTEN', '300'))     # so lange darf clamd nach dem Start zum Laden der Signaturen brauchen


class Fehler(Exception):
    pass


def _bin(name: str) -> str:
    return next((f'{d}/{name}' for d in ('/usr/sbin', '/usr/bin', '/sbin', '/bin') if os.path.exists(f'{d}/{name}')), name)


def _schreiben(pfad: Path, daten: dict, modus: int) -> None:
    pfad.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = pfad.with_name('.' + pfad.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, modus)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(json.dumps(daten, ensure_ascii=False, indent=1))
    os.chmod(tmp, modus)
    os.replace(tmp, pfad)


def stand() -> dict:
    try:
        s = json.loads(STAND.read_text(encoding='utf-8'))
        return s if isinstance(s, dict) else {}
    except (OSError, ValueError):
        return {}


def _stand_setzen(**neu) -> dict:
    s = {**stand(), **neu, 'zeit': int(time.time())}
    _schreiben(STAND, s, 0o644)
    return s


def _system(befehl: list[str], zeit: int = 900, pflicht: bool = True) -> bool:
    """Systembefehl; bei Fehler die letzte Zeile der Ausgabe als Meldung. In Tests (TROCKEN) wird nur mitgeschrieben."""
    if TROCKEN:
        with open(STAND.with_name('virenschutz-befehle.log'), 'a', encoding='utf-8') as f:
            f.write(' '.join(befehl) + '\n')
        return True
    r = subprocess.run([_bin(befehl[0]), *befehl[1:]], timeout=zeit, capture_output=True, text=True, check=False,
                       env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'DEBIAN_FRONTEND': 'noninteractive', 'LANG': 'C.UTF-8'})
    if r.returncode != 0 and pflicht:
        letzte = (r.stderr or r.stdout).strip().splitlines()[-1:] or ['ohne Meldung']
        raise Fehler(f'{befehl[0]} scheiterte: {letzte[0][:200]}')
    return r.returncode == 0


def auftrag(d: dict) -> str:
    """Von verbindungen.dispatch: Auftrag ablegen und die Einrichtung anstoßen (kehrt sofort zurück)."""
    entfernen = d.get('entfernen') is True
    s = stand()
    if s.get('zustand') in ('laeuft_einrichtung', 'wird_entfernt') and time.time() - s.get('zeit', 0) < 1800:
        raise Fehler('Der Virenschutz wird gerade eingerichtet oder entfernt. Bitte warten, bis das fertig ist.')
    _schreiben(AUFTRAG, {'aktion': 'entfernen' if entfernen else 'einrichten'}, 0o600)
    _stand_setzen(zustand='wird_entfernt' if entfernen else 'laeuft_einrichtung', meldung='')
    if not TROCKEN:
        # Eigene, vorübergehende Einheit: Der Auftrag läuft weiter, auch wenn der Dienst der Verbindungen längst fertig ist.
        subprocess.run([_bin('systemd-run'), '--no-block', '--collect', '--quiet', f'--unit={EINHEIT}', '--property=TimeoutStartSec=1800', '--service-type=oneshot',
                        PROGRAMM, 'virenschutz'], check=False, timeout=30, capture_output=True)
    return ('Der Virenschutz wird entfernt.' if entfernen
            else 'Der Virenschutz wird eingerichtet. Das dauert einige Minuten (Programm und Virensignaturen werden geladen).')


def _bereit() -> bool:
    return SOCKET.exists() if not TROCKEN else True


def einrichten() -> None:
    _system(['apt-get', 'update', '-q'], pflicht=False)
    _system(['apt-get', 'install', '-y', '-q', '--no-install-recommends', *PAKETE])
    # Signaturen einmal von Hand laden: Ohne sie startet clamd nicht. Der Aktualisierungsdienst hält sonst die Sperre – erst stoppen.
    _system(['systemctl', 'stop', 'clamav-freshclam.service'], zeit=60, pflicht=False)
    if not any(SIGNATUREN.glob('main.c?d')) or not any(SIGNATUREN.glob('daily.c?d')):
        _system(['freshclam', '--quiet'], zeit=1200)
    _system(['systemctl', 'enable', '--now', 'clamav-freshclam.service'], zeit=60)
    _system(['systemctl', 'enable', 'clamav-daemon.service'], zeit=60)
    _system(['systemctl', 'restart', 'clamav-daemon.service'], zeit=600)
    ende = time.time() + WARTEN
    while not _bereit():
        if time.time() > ende:
            raise Fehler('Der Prüfdienst ist installiert, antwortet aber noch nicht. Braucht etwa 1,5 GB freien Arbeitsspeicher – bitte später erneut versuchen.')
        time.sleep(3)


def entfernen() -> None:
    for dienst in ('clamav-daemon.service', 'clamav-daemon.socket', 'clamav-freshclam.service'):
        _system(['systemctl', 'disable', '--now', dienst], zeit=60, pflicht=False)
    _system(['apt-get', 'purge', '-y', '-q', *PAKETE, 'clamav-base'])
    _system(['apt-get', 'autoremove', '-y', '-q'], pflicht=False)


def ausfuehren() -> int:
    """Auftrag abarbeiten und den Stand schreiben (auch ein während des Laufs abgelegter Auftrag wird erledigt)."""
    for _ in range(3):
        try:
            job = json.loads(AUFTRAG.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            break
        AUFTRAG.unlink(missing_ok=True)
        try:
            if job.get('aktion') == 'entfernen':
                entfernen()
                _stand_setzen(zustand='aus', meldung='Virenschutz entfernt.')
            else:
                einrichten()
                _stand_setzen(zustand='bereit', meldung='Virenschutz bereit.')
        except (Fehler, OSError, subprocess.SubprocessError) as e:
            _stand_setzen(zustand='fehler', meldung=str(e)[:300])
    from . import verbindungen
    verbindungen.view(verbindungen.load())
    return 0


def fuer_ansicht() -> dict:
    """Stand für die Seite: Zustand, Meldung, Alter der Signaturen. Ist ClamAV von Hand installiert worden, gilt es als bereit."""
    s = stand()
    zustand = s.get('zustand', 'aus')
    if zustand in ('aus', 'fehler') and not TROCKEN and SOCKET.exists():
        zustand = 'bereit'
    # Ohne clamdscan prüft das Modul Dokumente nichts, auch wenn der Dienst läuft: „Neu einrichten“ holt es nach
    if zustand == 'bereit' and not TROCKEN and not (SOCKET.exists() and PRUEFER.exists()):
        zustand = 'gestoert'
    try:
        signaturen = int(max(p.stat().st_mtime for p in SIGNATUREN.glob('daily.c?d')))
    except (ValueError, OSError):
        signaturen = 0
    return {'zustand': zustand, 'meldung': s.get('meldung', ''), 'zeit': s.get('zeit', 0), 'signaturen': signaturen}
