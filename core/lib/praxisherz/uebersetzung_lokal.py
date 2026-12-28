"""Lokale Übersetzung (LibreTranslate) auf dem Praxisserver – root-Dienst, Aufruf über `praxisherz-verbindungen uebersetzung-lokal`.

Anders als DeepL verlassen die Texte den Server nicht; Module dürfen damit auch Antworten von Patienten übersetzen (z. B. der Fragebogen).

- Einrichten (lange, deshalb eigener Dienst praxisherz-uebersetzung-lokal.service, angestoßen von verbindungen.py): Systembenutzer
  ph-libretranslate, Python-Umgebung in /var/lib/praxisherz/libretranslate/venv aus der Paketliste mit Prüfsummen
  (libretranslate/requirements.lock), Sprachmodelle der gewählten Sprachen (Internet nötig), Schlüssel /etc/praxisherz/libretranslate.key.
- Der Dienst praxisherz-libretranslate.service (libretranslate_dienst.py) hört nur auf 127.0.0.1 und nimmt nur Anfragen mit dem Schlüssel
  (Kopfzeile X-Praxisherz-Schluessel) an; er hat kein Netz nach außen.
- Module mit der Verbindung „uebersetzung_lokal“ bekommen Adresse, Schlüssel und Sprachen (verbindungen.distribute).
- Stand für das Webinterface: /var/lib/praxisherz/verbindungen/uebersetzung-lokal.json (ohne Schlüssel).
"""
from __future__ import annotations

import json
import os
import secrets
import shutil
import subprocess
import time
import urllib.error
import urllib.request
from pathlib import Path

E = os.environ.get
BASIS = Path(E('PRAXISHERZ_LT_BASIS', '/var/lib/praxisherz/libretranslate'))
SCHLUESSEL = Path(E('PRAXISHERZ_LT_SCHLUESSEL', '/etc/praxisherz/libretranslate.key'))
UMGEBUNG = Path(E('PRAXISHERZ_LT_ENV', '/etc/praxisherz/libretranslate.env'))
STAND = Path(E('PRAXISHERZ_LT_STAND', '/var/lib/praxisherz/verbindungen/uebersetzung-lokal.json'))
AUFTRAG = Path(E('PRAXISHERZ_LT_AUFTRAG', '/var/lib/praxisherz/verbindungen/uebersetzung-lokal-auftrag.json'))
LOCK = Path(__file__).resolve().parent / 'libretranslate' / 'requirements.lock'
BENUTZER = 'ph-libretranslate'
DIENST = 'praxisherz-libretranslate.service'
PORT = int(E('PRAXISHERZ_LT_PORT', '5005'))
ADRESSE = f'http://127.0.0.1:{PORT}'
PYTHON = E('PRAXISHERZ_LT_PYTHON', '/usr/bin/python3')
TROCKEN = E('PRAXISHERZ_LT_TROCKEN', '') == '1'   # Tests: keine Systembefehle

# Sprachen zur Auswahl (Deutsch und Englisch sind immer dabei: Englisch ist die Brücke zwischen den Modellen).
SPRACHEN = {'tr': 'Türkisch', 'ar': 'Arabisch', 'ru': 'Russisch', 'uk': 'Ukrainisch', 'pl': 'Polnisch', 'ro': 'Rumänisch', 'fr': 'Französisch',
            'it': 'Italienisch', 'es': 'Spanisch', 'el': 'Griechisch', 'fa': 'Persisch', 'bg': 'Bulgarisch', 'hr': 'Kroatisch', 'sq': 'Albanisch'}
IMMER = ['de', 'en']


class Fehler(Exception):
    pass


def _bin(name: str) -> str:
    """Absoluter Pfad: Der Dienst hat nicht immer /usr/sbin im PATH (runuser, useradd, userdel liegen dort)."""
    return next((f'{d}/{name}' for d in ('/usr/sbin', '/usr/bin', '/sbin', '/bin') if os.path.exists(f'{d}/{name}')), name)


def _schreiben(pfad: Path, daten: dict | str, modus: int) -> None:
    pfad.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = pfad.with_name('.' + pfad.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, modus)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(daten if isinstance(daten, str) else json.dumps(daten, ensure_ascii=False, indent=1))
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


def sprachen_pruefen(roh) -> list[str]:
    if not isinstance(roh, list) or len(roh) > len(SPRACHEN):
        raise Fehler('Sprachen ungültig.')
    gew = [s for s in SPRACHEN if s in roh]
    if len(gew) != len(set(roh) - set(IMMER)):
        raise Fehler('Unbekannte Sprache gewählt.')
    return IMMER + gew


def auftrag(d: dict) -> str:
    """Von verbindungen.dispatch: Auftrag ablegen und den Einrichtungsdienst anstoßen (kehrt sofort zurück)."""
    if d.get('entfernen') is True:
        job = {'aktion': 'entfernen'}
    else:
        job = {'aktion': 'einrichten', 'sprachen': sprachen_pruefen(d.get('sprachen', []))}
    if job['aktion'] == 'einrichten' and stand().get('zustand') == 'laeuft_einrichtung' and time.time() - stand().get('zeit', 0) < 3600:
        raise Fehler('Die lokale Übersetzung wird gerade eingerichtet. Bitte warten, bis das fertig ist.')
    _schreiben(AUFTRAG, job, 0o600)
    _stand_setzen(zustand='laeuft_einrichtung' if job['aktion'] == 'einrichten' else 'wird_entfernt', meldung='', sprachen_neu=job.get('sprachen', []))
    if not TROCKEN:
        subprocess.run([_bin('systemctl'), 'start', '--no-block', 'praxisherz-uebersetzung-lokal.service'], check=False, timeout=30)
    return ('Die lokale Übersetzung wird eingerichtet. Das dauert einige Minuten (Programme und Sprachmodelle werden geladen).' if job['aktion'] == 'einrichten'
            else 'Die lokale Übersetzung wird deinstalliert (Dienst, Programme, Sprachmodelle und Schlüssel).')


def _als_benutzer(befehl: list[str], zeit: int = 1800) -> None:
    if TROCKEN:
        return
    env = {'HOME': str(BASIS), 'PATH': '/usr/bin:/bin', 'PIP_NO_CACHE_DIR': '1', 'PIP_DISABLE_PIP_VERSION_CHECK': '1', 'LANG': 'C.UTF-8'}
    r = subprocess.run([_bin('runuser'), '-u', BENUTZER, '--', *befehl], env=env, capture_output=True, text=True, timeout=zeit, check=False)
    if r.returncode != 0:
        letzte = (r.stderr or r.stdout).strip().splitlines()[-1:] or ['ohne Meldung']
        raise Fehler(f'{befehl[0].rsplit("/", 1)[-1]} scheiterte: {letzte[0][:200]}')


def _system(befehl: list[str], zeit: int = 120) -> None:
    if not TROCKEN:
        r = subprocess.run([_bin(befehl[0]), *befehl[1:]], timeout=zeit, capture_output=True, text=True, check=False, env={**os.environ, 'DEBIAN_FRONTEND': 'noninteractive'})
        if r.returncode != 0:
            letzte = (r.stderr or r.stdout).strip().splitlines()[-1:] or ['ohne Meldung']
            raise Fehler(f'{befehl[0]} scheiterte: {letzte[0][:200]}')


def _benutzer() -> None:
    if TROCKEN:
        return
    import pwd
    try:
        pwd.getpwnam(BENUTZER)
    except KeyError:
        _system(['useradd', '--system', '--home-dir', str(BASIS), '--no-create-home', '--shell', '/usr/sbin/nologin', BENUTZER])
    BASIS.mkdir(mode=0o750, parents=True, exist_ok=True)
    shutil.chown(BASIS, BENUTZER, BENUTZER)
    os.chmod(BASIS, 0o750)


def pruefen(schluessel: str | None = None, zeit: float = 5) -> list[str]:
    """Antwortet der Dienst? Liefert die geladenen Sprachen."""
    s = schluessel if schluessel is not None else SCHLUESSEL.read_text(encoding='utf-8').strip()
    req = urllib.request.Request(ADRESSE + '/languages', headers={'X-Praxisherz-Schluessel': s, 'Accept': 'application/json'})
    with urllib.request.urlopen(req, timeout=zeit) as r:  # noqa: S310 (feste Adresse auf diesem Rechner)
        daten = json.loads(r.read(200000).decode('utf-8', 'replace'))
    return sorted({str(x.get('code')) for x in daten if isinstance(x, dict)})


def einrichten(sprachen: list[str]) -> None:
    _benutzer()
    venv = BASIS / 'venv'
    if not (venv / 'bin' / 'python').exists():
        if not TROCKEN and subprocess.run([PYTHON, '-c', 'import ensurepip'], capture_output=True, timeout=30, check=False).returncode != 0:
            _system(['apt-get', 'install', '-y', '-q', '--no-install-recommends', 'python3-venv'], 900)   # Ubuntu: venv braucht das Paket
        _als_benutzer([PYTHON, '-m', 'venv', str(venv)], 300)
    _als_benutzer([str(venv / 'bin' / 'pip'), 'install', '--require-hashes', '--no-deps', '-r', str(LOCK)])
    # Sprachmodelle (Internet): fehlende werden geladen, vorhandene aktualisiert.
    lade = ('import sys; from libretranslate.init import check_and_install_models; '
            'check_and_install_models(load_only_lang_codes=sys.argv[1].split(","), update=True)')
    _als_benutzer([str(venv / 'bin' / 'python'), '-c', lade, ','.join(sprachen)])
    if not SCHLUESSEL.exists():
        _schreiben(SCHLUESSEL, secrets.token_hex(32) + '\n', 0o600)
    _schreiben(UMGEBUNG, f'LT_SPRACHEN={",".join(sprachen)}\nLT_PORT={PORT}\n', 0o644)
    _system(['systemctl', 'daemon-reload'])
    _system(['systemctl', 'enable', DIENST])
    _system(['systemctl', 'restart', DIENST])
    if TROCKEN:
        return
    for _ in range(90):                      # Laden der Modelle beim Start dauert etwas
        try:
            pruefen()
            return
        except (OSError, ValueError, urllib.error.URLError):
            time.sleep(2)
    raise Fehler('Der Übersetzungsdienst startet nicht (journalctl -u praxisherz-libretranslate zeigt den Grund).')


def entfernen() -> None:
    """Deinstallieren: Dienst aus, Programme, Sprachmodelle, Schlüssel und Systembenutzer weg. Fehler einzelner Schritte halten
    die übrigen nicht auf (auch eine halb fertige Einrichtung lässt sich so entfernen)."""
    fehler = []
    for befehl in (['systemctl', 'disable', '--now', DIENST], ['systemctl', 'reset-failed', DIENST]):
        try:
            _system(befehl)
        except (Fehler, OSError, subprocess.SubprocessError) as e:
            if befehl[1] == 'disable':
                fehler.append(str(e))
    if BASIS.is_dir() and not BASIS.is_symlink() and not TROCKEN:
        shutil.rmtree(BASIS, ignore_errors=True)
    elif TROCKEN:
        for teil in ('venv', '.local', '.cache'):
            if (BASIS / teil).is_dir():
                shutil.rmtree(BASIS / teil)
    for p in (UMGEBUNG, SCHLUESSEL):
        p.unlink(missing_ok=True)
    if not TROCKEN:
        import pwd
        try:
            pwd.getpwnam(BENUTZER)
            _system(['userdel', BENUTZER])
        except KeyError:
            pass
        except (Fehler, OSError, subprocess.SubprocessError) as e:
            fehler.append(str(e))
    if fehler:
        raise Fehler('Nicht ganz entfernt: ' + '; '.join(fehler)[:250])


def ausfuehren() -> int:
    """praxisherz-uebersetzung-lokal.service: Auftrag abarbeiten, Stand schreiben, Zugänge neu an die Module verteilen."""
    for _ in range(5):          # ein während des Laufs abgelegter Auftrag (z. B. Deinstallieren) wird gleich mit erledigt
        if not _auftrag_erledigen():
            break
    return 0


def _auftrag_erledigen() -> bool:
    try:
        job = json.loads(AUFTRAG.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return False
    AUFTRAG.unlink(missing_ok=True)
    try:
        if job.get('aktion') == 'entfernen':
            entfernen()
            _stand_setzen(zustand='aus', meldung='Lokale Übersetzung deinstalliert.', sprachen=[], sprachen_neu=[])
        else:
            sprachen = sprachen_pruefen([s for s in job.get('sprachen', []) if s not in IMMER])
            einrichten(sprachen)
            if AUFTRAG.exists() and 'entfernen' in AUFTRAG.read_text(encoding='utf-8'):
                return True     # inzwischen deinstallieren gewählt: nicht mehr als bereit melden
            _stand_setzen(zustand='bereit', meldung='Lokale Übersetzung bereit.', sprachen=sprachen, sprachen_neu=[])
    except (Fehler, OSError, subprocess.SubprocessError) as e:
        _stand_setzen(zustand='fehler', meldung=str(e)[:300])
    from . import verbindungen
    config = verbindungen.load()
    verbindungen.view(config, {'hinweise': verbindungen.distribute(config)})
    return True


def fuer_modul() -> dict | None:
    """Was ein Modul mit der Verbindung „uebersetzung_lokal“ bekommt (nur wenn eingerichtet)."""
    s = stand()
    if s.get('zustand') not in ('bereit', 'laeuft_einrichtung') or not s.get('sprachen'):
        return None
    try:
        schluessel = SCHLUESSEL.read_text(encoding='utf-8').strip()
    except OSError:
        return None
    return {'url': ADRESSE, 'api_key': schluessel, 'sprachen': s['sprachen']}


def fuer_ansicht() -> dict:
    s = stand()
    return {'zustand': s.get('zustand', 'aus'), 'meldung': s.get('meldung', ''), 'sprachen': s.get('sprachen', []), 'sprachen_neu': s.get('sprachen_neu', []),
            'zeit': s.get('zeit', 0), 'auswahl': SPRACHEN}
