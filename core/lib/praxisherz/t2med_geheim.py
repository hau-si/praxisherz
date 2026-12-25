"""Geheimnisse des T2med-Zugangs im Schlüsselspeicher des Systems (systemd-creds) statt im Klartext.

Der Integrationsleitfaden (Abschnitte 1a, 12 und Checkliste) verlangt für Client-Secret und Refresh-Token einen sicheren Schlüsselspeicher, keine
Klartext-Datei. Verschlüsselt werden sie, der Gerätecode einer laufenden Anmeldung und der API-Schlüssel, soweit er in der Basis liegt; die Module
brauchen ihn im Klartext und bekommen ihre Kopie weiter lesbar nur für ihr Konto.

- systemd-creds verschlüsselt mit AES-256-GCM und dem Schlüssel des Servers (/var/lib/systemd/credential.secret, nur root). Der liegt außerhalb von
  /etc/praxisherz und in keiner Sicherung. In konfiguration.json steht an diesen Stellen nur noch '', das Chiffrat in t2med-geheim.json daneben.
- Schützt: Kopien der Einstellungen, Sicherungen, versehentlich weitergegebene Dateien. Schützt nicht: vor root auf diesem Server und vor jemandem, der
  die ganze unverschlüsselte Festplatte hat (dort liegt auch der Schlüssel). Bewusst ohne TPM: Nach dem Umzug einer VM wäre sonst alles verloren.
- Sicherung: Weil der Schlüssel des Servers nicht mitkommt, legt sie eine Kopie bei, verschlüsselt mit dem Sicherungspasswort (uebergeben), das in
  dieser Sicherung nie steht. Beim Zurückspielen auf einen anderen Server wird sie dort neu verschlüsselt (uebernehmen).
- Lässt sich etwas nicht entschlüsseln, bleibt das Chiffrat liegen und die Oberfläche sagt, was neu einzutragen ist. Lässt sich nicht verschlüsseln,
  bleibt der Wert wie früher in konfiguration.json (0600), die Oberfläche warnt, und der minütliche Lauf versucht es wieder.
"""
from __future__ import annotations

import contextlib
import copy
import fcntl
import json
import os
import subprocess
from pathlib import Path

DATEI = 't2med-geheim.json'
STELLEN = {'t2med.api_key': ('t2med', 'api_key'), 't2med_geraet.client_secret': ('t2med_geraet', 'client_secret'),
           't2med_geraet.refresh_token': ('t2med_geraet', 'refresh_token'), 't2med_geraet.device_code': ('t2med_geraet', 'vorgang', 'device_code')}
FLUECHTIG = 't2med_geraet.device_code'                   # gilt nur Minuten: verloren heißt nur, die Anmeldung neu zu starten
_bekannt: dict[tuple[str, str], str] = {}                # (Name, Wert) → Chiffrat: Unverändertes nicht bei jedem Speichern neu verschlüsseln


class Fehler(Exception):
    pass


def _creds(was: str, name: str, daten: bytes) -> bytes:
    befehl = [os.environ.get('PRAXISHERZ_SYSTEMD_CREDS', '/usr/bin/systemd-creds'), was, '--name=praxisherz-' + name, '--newline=no']
    try:
        r = subprocess.run(befehl + (['--with-key=host'] if was == 'encrypt' else []) + ['-', '-'], input=daten, capture_output=True, timeout=30)
    except (OSError, subprocess.SubprocessError) as e:
        raise Fehler(f'Schlüsselspeicher nicht benutzbar ({type(e).__name__}).') from None
    if r.returncode != 0:                                # Ausgabe des Programms bewusst nicht weitergeben
        raise Fehler('Der Schlüsselspeicher lehnt ab.')
    return r.stdout


def _entschluesseln(name: str, chiffrat: str) -> str:
    try:
        wert = _creds('decrypt', name, chiffrat.encode()).decode()
    except UnicodeDecodeError:
        raise Fehler('Der Schlüsselspeicher liefert Unlesbares.') from None
    _bekannt[(name, wert)] = chiffrat
    return wert


def _verschluesseln(name: str, wert: str) -> str:
    if (name, wert) not in _bekannt:
        chiffrat = _creds('encrypt', name, wert.encode()).decode('ascii', 'replace').strip()
        if _entschluesseln(name, chiffrat) != wert:      # erst wenn es sich wieder lesen lässt, verschwindet der Klartext
            raise Fehler('Der Schlüsselspeicher arbeitet nicht richtig.')
    return _bekannt[(name, wert)]


@contextlib.contextmanager
def sperre(ordner: Path):
    """Nur einer ändert die Verbindungen (verbindungen.py bei Anfragen und im minütlichen Lauf, sicherung.py beim Einlesen und Zurückspielen)."""
    ordner.mkdir(mode=0o755, parents=True, exist_ok=True)
    fd = os.open(ordner / '.sperre', os.O_WRONLY | os.O_CREAT | os.O_NOFOLLOW, 0o600)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX)
        yield
    finally:
        os.close(fd)


def _chiffrate(ordner: Path) -> dict:
    """Wie _json, aber ein Lesefehler ist keiner, den das nächste Speichern überdecken darf (es würde die Datei sonst ohne die Geheimnisse neu schreiben)."""
    try:
        d = json.loads((ordner / DATEI).read_text(encoding='utf-8'))
    except FileNotFoundError:
        return {}
    except ValueError:
        with contextlib.suppress(OSError):
            os.replace(ordner / DATEI, ordner / (DATEI + '.defekt'))
        return {}
    return d if isinstance(d, dict) else {}


def _json(datei: Path) -> dict:
    try:
        d = json.loads(datei.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def _schreiben(datei: Path, daten: dict) -> None:
    datei.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = datei.with_name('.' + datei.name + '.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'w', encoding='utf-8') as f:
        json.dump(daten, f, ensure_ascii=False, indent=1)
        f.flush()
        os.fsync(f.fileno())
    os.chmod(tmp, 0o600)
    os.replace(tmp, datei)


def _teil(config: dict, name: str) -> tuple[dict | None, str]:
    """Der Abschnitt, in dem das Geheimnis steht, und sein Feld; None, wenn es dort nicht vorgesehen ist (z. B. abgemeldet)."""
    d: object = config
    *weg, feld = STELLEN[name]
    for k in weg:
        d = d.get(k) if isinstance(d, dict) else None
    return (d, feld) if isinstance(d, dict) and feld in d else (None, feld)


def oeffnen(ordner: Path, config: dict) -> dict:
    """Geheimnisse in config einsetzen. Liefert, was sich nicht entschlüsseln ließ (Name → Chiffrat); dort bleibt ''."""
    zu = {}
    for name, chiffrat in _chiffrate(ordner).items():
        d, feld = _teil(config, name) if name in STELLEN and isinstance(chiffrat, str) else (None, '')
        if d is None or d[feld]:                         # steht noch (oder wieder) im Klartext da: das gilt
            continue
        try:
            d[feld] = _entschluesseln(name, chiffrat)
        except Fehler:
            if name == FLUECHTIG:
                config['t2med_geraet']['vorgang'] = None
            else:
                zu[name] = chiffrat
    return zu


def sichern(ordner: Path, config: dict) -> dict:
    """Geheimnisse verschlüsselt ablegen. Liefert die Fassung für konfiguration.json ohne sie und bringt config['verschlossen'] auf den Stand."""
    aus = copy.deepcopy(config)
    aus.pop('verschlossen', None)
    alt, da, neu, zu = config.get('verschlossen') or {}, _chiffrate(ordner), {}, {}
    for name in STELLEN:
        d, feld = _teil(aus, name)
        if d is None:
            continue
        if not d[feld]:
            if name in alt:                              # nicht lesbar, aber auch nicht ersetzt oder entfernt: aufheben
                neu[name] = zu[name] = alt[name]
            continue
        try:
            neu[name] = _verschluesseln(name, d[feld])
            d[feld] = ''
        except Fehler:                                   # der neue Wert bleibt im Klartext und gilt; das alte Chiffrat erst weg, wenn er sicher auf der Platte steht
            if name in da:
                neu[name] = da[name]
    config['verschlossen'] = zu
    # Zuerst das Chiffrat: Bricht es danach ab, steht der alte Wert noch in konfiguration.json.
    if neu and neu != da:
        _schreiben(ordner / DATEI, neu)
    elif not neu:
        (ordner / DATEI).unlink(missing_ok=True)
    return aus


def vergessen(config: dict, *namen: str) -> None:
    """Der Admin hat das Geheimnis entfernt: auch ein nicht lesbares nicht aufheben."""
    for n in namen:
        (config.get('verschlossen') or {}).pop(n, None)


def stand(ordner: Path, config: dict) -> dict:
    """Für die Oberfläche, nur Namen: verschlossen = nicht lesbar, klartext = noch unverschlüsselt in konfiguration.json."""
    roh = _json(ordner / 'konfiguration.json')
    return {'verschlossen': sorted(config.get('verschlossen') or {}), 'klartext': [n for n in STELLEN if (t := _teil(roh, n))[0] and t[0][t[1]]]}


# ---- Sicherung und Export (sicherung.py) -------------------------------------------------------------------------
def geoeffnet(ordner: Path) -> dict:
    """konfiguration.json mit eingesetzten Geheimnissen, nur für den mit einem Passwort verschlüsselten Export."""
    config = _json(ordner / 'konfiguration.json')
    oeffnen(ordner, config)
    return config


def umstellen(ordner: Path) -> None:
    """Klartext in konfiguration.json (nach dem Einlesen eines Exports) gleich verschlüsseln."""
    config = _json(ordner / 'konfiguration.json')
    if config:
        config['verschlossen'] = oeffnen(ordner, config)
        _schreiben(ordner / 'konfiguration.json', sichern(ordner, config))


def uebergeben(ordner: Path, tresor: str, passwoerter: dict[Path, str]) -> bool:
    """Je Ziel eine Kopie der Geheimnisse, verschlüsselt mit dem Passwort dieser Sicherung. False = das ging nicht oder nicht vollständig."""
    config = _json(ordner / 'konfiguration.json')
    try:
        voll = not oeffnen(ordner, config)
    except OSError:                                      # die übrige Sicherung läuft trotzdem
        return False
    werte = {n: t[0][t[1]] for n in STELLEN if n != FLUECHTIG and (t := _teil(config, n))[0] and t[0][t[1]]}
    for ziel, passwort in passwoerter.items() if werte else []:
        try:
            r = subprocess.run([tresor, 'verschluesseln', str(ziel)], input=passwort.encode() + b'\n' + json.dumps(werte).encode(), capture_output=True, timeout=300)
            if r.returncode != 0:
                raise Fehler
            os.chmod(ziel, 0o600)
        except (Fehler, OSError, subprocess.SubprocessError):
            ziel.unlink(missing_ok=True)
            voll = False
    return voll


def uebernehmen(ordner: Path, tresor: str, quelle: Path, passwort: str) -> None:
    """Nach dem Zurückspielen: Was dieser Server nicht entschlüsseln kann, aus der Kopie der Sicherung holen und hier neu verschlüsseln.
    Wirft nie; was fehlt, zeigt stand()."""
    config = _json(ordner / 'konfiguration.json')
    if not config:
        return
    zu = config['verschlossen'] = oeffnen(ordner, config)
    klar = quelle.with_name(quelle.name + '.klar')
    if zu and quelle.is_file() and not quelle.is_symlink():
        try:
            r = subprocess.run([tresor, 'entschluesseln', str(quelle), str(klar)], input=passwort.encode() + b'\n', capture_output=True, timeout=300)
            werte = _json(klar) if r.returncode == 0 else {}
        except (OSError, subprocess.SubprocessError):
            werte = {}
        finally:
            klar.unlink(missing_ok=True)
        for name in zu:
            if isinstance(werte.get(name), str) and werte[name]:
                d, feld = _teil(config, name)
                d[feld] = werte[name]
    _schreiben(ordner / 'konfiguration.json', sichern(ordner, config))
