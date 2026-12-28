#!/usr/bin/env python3
"""Praxisherz: holt die Basis und startet den Installer (läuft beim ersten Start des neuen Systems).

  holen.py --kanal stabil|beta [--unsigniert-erlauben] [--zweig main|beta] [--ziel /opt/praxisherz-installer] [--name SERVER] [--praxis NAME]
           [--vorabversion-erlauben] [--lokal ORDNER]

Mit --lokal installiert der erste Start die mitgelieferte Basis (fertige VM, Start-ISO) ohne Download. Fehlt sie, kommt die Basis aus den
öffentlichen Releases auf GitHub. Ein Lizenzschlüssel oder ein Konto ist nicht nötig.

Reihenfolge: Neuestes Release des Kanals (Archiv, Manifest, Signatur). Die Signatur wird mit den Schlüsseln aus
/usr/share/praxisherz-iso/release-keys (oder --schluessel) geprüft. Ein Release ohne Signatur (Beta-Vorabversionen) wird nur mit
--unsigniert-erlauben genommen und gilt dann nur nach Prüfsumme aus dem Manifest; am Bildschirm erscheint eine Warnung mit Rückfrage.
Mit --vorabversion-erlauben nimmt der Kanal stabil, solange es keine Endversion gibt, die neueste Vorabversion (ebenfalls mit Warnung). Gibt es gar kein passendes Release, holt
--unsigniert-erlauben zuletzt den Stand des Zweigs. Alles andere bricht ab, ohne etwas zu installieren.
"""
from __future__ import annotations

import argparse
import hashlib
import io
import ipaddress
import json
import os
import re
import subprocess
import sys
import tarfile
import tempfile
import urllib.error
import urllib.request
from pathlib import Path

REPO = os.environ.get('PRAXISHERZ_REPO', 'hau-si/praxisherz')
API = os.environ.get('PRAXISHERZ_API', 'https://api.github.com')
OPENSSL = os.environ.get('PRAXISHERZ_OPENSSL', '/usr/bin/openssl')
SCHLUESSEL = Path('/usr/share/praxisherz-iso/release-keys')
MAX_ARCHIV = 100 * 1024 * 1024
TAG = re.compile(r'^core-v(\d{1,6})\.(\d{1,6})\.(\d{1,6})(?:-([0-9A-Za-z.]+))?$')


class Fehler(Exception):
    pass


def melden(text: str) -> None:
    """Fortschritt am Bildschirm (Standardausgabe = erste Konsole beim Erststart)."""
    print(text, flush=True)


def lesen(r, grenze: int, name: str = '') -> bytes:
    """Antwort in Teilen lesen; mit name und bekannter Größe zeigt der Bildschirm den Fortschritt (große Downloads dauern Minuten)."""
    try:
        gesamt = int(r.headers.get('Content-Length') or 0)
    except (TypeError, ValueError, AttributeError):
        gesamt = 0
    zeigen = bool(name) and sys.stdout.isatty()
    teile, n, zuletzt = [], 0, -1
    while True:
        t = r.read(min(1024 * 1024, grenze + 1 - n))
        if not t:
            break
        teile.append(t)
        n += len(t)
        if n > grenze:
            break
        if zeigen:
            stand = n * 100 // gesamt if gesamt else n // (1024 * 1024)
            if stand != zuletzt:
                zuletzt = stand
                text = f'{stand} % von {gesamt / 1048576:.0f} MB' if gesamt else f'{stand} MB'
                print(f'\r  {name}: {text}   ', end='', flush=True)
    if zeigen:
        print(flush=True)
    return b''.join(teile)


def lokal_releases(ordner: Path) -> list:
    """Mitgelieferte Basis (fertige VM: beim Bauen hineingelegt) in der Form der Release-Liste; leer, wenn nichts da ist."""
    out = []
    for m in sorted(ordner.glob('core-*.manifest.json')) if ordner.is_dir() else []:
        version = m.name[len('core-'):-len('.manifest.json')]
        a = ordner / f'core-{version}.tar.gz'
        if not TAG.fullmatch('core-v' + version) or not a.is_file():
            continue
        dateien = [a, m] + [x for x in (ordner / f'core-{version}.manifest.json.sig',) if x.is_file()]
        out.append({'tag_name': 'core-v' + version, 'prerelease': '-' in version, 'draft': False,
                    'assets': [{'name': d.name, 'browser_download_url': 'lokal:' + str(d)} for d in dateien]})
    return out


def lokal_holen(url: str, grenze: int = MAX_ARCHIV, name: str = '') -> bytes:
    if not url.startswith('lokal:'):
        raise Fehler('Datei liegt nicht in der mitgelieferten Basis.')
    try:
        daten = Path(url[len('lokal:'):]).read_bytes()
    except OSError as e:
        raise Fehler(f'Mitgelieferte Basis nicht lesbar: {e}') from None
    if len(daten) > grenze:
        raise Fehler('Datei zu groß.')
    return daten


def holen(url: str, grenze: int = MAX_ARCHIV, name: str = '') -> bytes:
    if not url.startswith('https://') and not os.environ.get('PRAXISHERZ_TEST_HTTP'):
        raise Fehler('Nur https-Adressen erlaubt.')
    req = urllib.request.Request(url, headers={'User-Agent': 'praxisherz-iso', 'Accept': 'application/vnd.github+json'})
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            daten = lesen(r, grenze, name)
    except (urllib.error.URLError, OSError) as e:
        raise Fehler(f'Download fehlgeschlagen ({url.rsplit("/", 1)[-1]}): {e}') from None
    if len(daten) > grenze:
        raise Fehler('Download zu groß.')
    return daten


def version_key(tag: str) -> tuple:
    m = TAG.match(tag)
    if not m:
        return ()
    pre = m.group(4)
    teile = [(0, int(p), '') if p.isdigit() else (1, 0, p) for p in pre.split('.')] if pre else None
    return (int(m.group(1)), int(m.group(2)), int(m.group(3)), (1,) if teile is None else (0, *teile))


def neuestes_release(releases: list, kanal: str) -> dict | None:
    """Stabil: nur endgültige Versionen. Beta: das neueste Release überhaupt (Vorabversionen eingeschlossen)."""
    kandidaten = []
    for r in releases:
        tag = str(r.get('tag_name', ''))
        if not TAG.match(tag) or r.get('draft'):
            continue
        if kanal == 'stabil' and (r.get('prerelease') or TAG.match(tag).group(4)):
            continue
        kandidaten.append((version_key(tag), r))
    return max(kandidaten, key=lambda k: k[0])[1] if kandidaten else None


def asset(release: dict, name: str) -> str | None:
    for a in release.get('assets', []):
        if a.get('name') == name:
            return str(a.get('browser_download_url'))
    return None


def signatur_pruefen(manifest: bytes, signatur: bytes, schluessel: Path) -> None:
    keys = sorted(p for p in schluessel.glob('*.pem') if p.is_file() and not p.is_symlink())
    if not keys:
        raise Fehler('Keine Release-Schlüssel hinterlegt.')
    if len(signatur) != 64:
        raise Fehler('Signatur hat die falsche Länge.')
    with tempfile.TemporaryDirectory() as t:
        m, s = Path(t) / 'm', Path(t) / 's'
        m.write_bytes(manifest)
        s.write_bytes(signatur)
        for k in keys:
            r = subprocess.run([OPENSSL, 'pkeyutl', '-verify', '-pubin', '-inkey', str(k), '-rawin', '-in', str(m), '-sigfile', str(s)],
                               capture_output=True, timeout=30)
            if r.returncode == 0:
                return
    raise Fehler('Signatur ungültig: Das Release stammt nicht vom Herausgeber oder wurde verändert.')


def auspacken(archiv: bytes, ziel: Path, abschneiden: int = 0) -> int:
    """Nur normale Dateien und Ordner, keine absoluten oder ausbrechenden Pfade, Rechte auf 0644/0755 begrenzt."""
    n = 0
    ziel.mkdir(parents=True, exist_ok=True)
    wurzel = ziel.resolve()
    with tarfile.open(fileobj=io.BytesIO(archiv), mode='r:gz') as tar:
        for mitglied in tar:
            teile = [p for p in mitglied.name.split('/') if p not in ('', '.')][abschneiden:]
            if not teile:
                continue
            if any(p == '..' for p in teile):
                raise Fehler('Archiv enthält ungültige Pfade.')
            pfad = (wurzel.joinpath(*teile)).resolve()
            if wurzel not in pfad.parents:
                raise Fehler('Archiv enthält ungültige Pfade.')
            if mitglied.isdir():
                pfad.mkdir(parents=True, exist_ok=True)
            elif mitglied.isfile():
                pfad.parent.mkdir(parents=True, exist_ok=True)
                quelle = tar.extractfile(mitglied)
                pfad.write_bytes(quelle.read() if quelle else b'')
                pfad.chmod(0o755 if mitglied.mode & 0o100 else 0o644)
                n += 1
            else:
                raise Fehler('Archiv enthält Verknüpfungen oder Sonderdateien.')
    return n


def warnen(text: str, bestaetigen=None) -> None:
    """Deutliche Warnung am Bildschirm; mit bestaetigen (Abfrage am Bildschirm) muss die Praxis ausdrücklich zustimmen, sonst Abbruch."""
    print('', file=sys.stderr)
    print('!' * 72, file=sys.stderr)
    print(f'WARNUNG: {text}', file=sys.stderr)
    print('!' * 72, file=sys.stderr)
    sys.stderr.flush()
    if bestaetigen is not None and not bestaetigen():
        raise Fehler('Abgebrochen: Die nicht signierte Version wurde nicht bestätigt. In zwei Minuten wird erneut gefragt.')


def am_bildschirm_bestaetigen(eingabe=input) -> bool:
    try:
        return eingabe('Trotzdem installieren? (j/n): ').strip().lower() in ('j', 'ja', 'y', 'yes')
    except EOFError:
        return False


def release_holen(kanal: str, unsigniert: bool, schluessel: Path, ziel: Path, vorab: bool = False, bestaetigen=None) -> str:
    """Neueste Basis des Kanals von GitHub. vorab: im Kanal stabil ohne Endversion die neueste Vorabversion nehmen; bestaetigen: Abfrage am
    Bildschirm vor einer nicht signierten Version (None = nur Warnung)."""
    melden('Suche die neueste Version …')
    try:
        releases = json.loads(holen(f'{API}/repos/{REPO}/releases?per_page=100', 5 * 1024 * 1024))
    except ValueError:
        raise Fehler('Antwort von GitHub nicht lesbar.') from None
    return _release_holen(releases, holen, kanal, unsigniert, schluessel, ziel, vorab, bestaetigen)


def _release_holen(releases, holen, kanal: str, unsigniert: bool, schluessel: Path, ziel: Path, vorab: bool = False, bestaetigen=None) -> str:
    liste = releases if isinstance(releases, list) else []
    rel = neuestes_release(liste, kanal)
    ausweich = False
    if rel is None and kanal == 'stabil' and vorab and unsigniert:
        rel, ausweich = neuestes_release(liste, 'beta'), True
    if rel is None:
        raise Fehler(f'Kein Release im Kanal „{kanal}“ gefunden.')
    version = str(rel['tag_name'])[len('core-v'):]
    basis = f'core-{version}'
    url_a, url_m, url_s = asset(rel, basis + '.tar.gz'), asset(rel, basis + '.manifest.json'), asset(rel, basis + '.manifest.json.sig')
    if not url_a or not url_m:
        raise Fehler(f'Release {version} ist unvollständig.')
    melden(f'Gefunden: Praxisherz {version}.')
    manifest = holen(url_m, 5 * 1024 * 1024)
    if url_s:
        signatur_pruefen(manifest, holen(url_s, 4096), schluessel)
        stand = 'signiert'
    elif unsigniert:
        stand = 'UNSIGNIERT (nur Prüfsumme aus dem Manifest)'
        warnen((f'Es gibt noch keine Endversion. Installiert würde die Vorabversion {version}. ' if ausweich else f'Version {version} ')
               + 'ist nicht vom Herausgeber signiert; geprüft wird nur die Prüfsumme aus dem Manifest. Für den Praxisbetrieb ist eine signierte '
               'Endversion gedacht. Eine Vorabversion kann Fehler haben.', bestaetigen)
    else:
        raise Fehler(f'Release {version} ist nicht signiert. Mit --unsigniert-erlauben ausdrücklich zulassen.')
    try:
        m = json.loads(manifest.decode('utf-8'))
        soll, groesse = m['archive']['sha256'], int(m['archive']['size'])
    except (ValueError, KeyError, TypeError):
        raise Fehler('Manifest nicht lesbar.') from None
    melden(f'Lade Praxisherz {version} ({groesse / 1048576:.0f} MB) – das kann einige Minuten dauern …')
    archiv = holen(url_a, MAX_ARCHIV, 'Download')
    melden('Prüfe und entpacke …')
    if len(archiv) != groesse or hashlib.sha256(archiv).hexdigest() != soll:
        raise Fehler('Archiv passt nicht zum Manifest (beschädigt oder verändert).')
    auspacken(archiv, ziel)
    return f'Basis {version}, {stand}'


def zweig_holen(zweig: str, ziel: Path) -> str:
    if zweig not in ('main', 'beta'):
        raise Fehler('Zweig muss main oder beta sein.')
    warnen(f'Kein Release gefunden; geholt wird der Stand des Zweigs {zweig} ohne Signatur und ohne Prüfsumme (nur für Tests).')
    archiv = holen(f'https://github.com/{REPO}/archive/refs/heads/{zweig}.tar.gz')
    auspacken(archiv, ziel, abschneiden=1)
    return f'Zweig {zweig}, UNSIGNIERT (kein Release, keine Prüfsumme)'


def main(argv: list[str]) -> int:
    p = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    p.add_argument('--kanal', choices=('stabil', 'beta'), default='stabil')
    p.add_argument('--unsigniert-erlauben', action='store_true', help='Release ohne Signatur nach einer Warnung zulassen (am Bildschirm mit Rückfrage)')
    p.add_argument('--ohne-rueckfrage', action='store_true', help='nicht signierte Version auch am Bildschirm nur mit Warnung, ohne Rückfrage (fertige VM)')
    p.add_argument('--vorabversion-erlauben', action='store_true', help='Kanal stabil ohne Endversion: neueste Vorabversion nehmen (nur mit --unsigniert-erlauben)')
    p.add_argument('--zweig', choices=('main', 'beta'), default='')
    p.add_argument('--ziel', default='/opt/praxisherz-installer')
    p.add_argument('--schluessel', default=str(SCHLUESSEL))
    p.add_argument('--name', default='praxisherz')
    p.add_argument('--praxis', default='')
    p.add_argument('--ohne-installer', action='store_true', help='nur holen (Tests)')
    p.add_argument('--lokal', default='', help='Ordner mit einer mitgelieferten Basis (fertige VM): ohne Download installieren. '
                   'Ist der Ordner leer, wie ohne die Angabe.')
    a = p.parse_args(argv)
    ziel = Path(a.ziel)
    # Am Bildschirm muss eine nicht signierte Version ausdrücklich bestätigt werden; ohne Bildschirm (Tests, Automatik) bleibt es bei der Warnung.
    # Die fertige VM (--ohne-rueckfrage) läuft ohne jede Eingabe durch (Wunsch des Nutzers 16.12.2026).
    bestaetigen = am_bildschirm_bestaetigen if sys.stdin.isatty() and not a.ohne_rueckfrage else None
    try:
        mitgeliefert = lokal_releases(Path(a.lokal)) if a.lokal else []
        if mitgeliefert:
            melden('Installiere die mitgelieferte Version von Praxisherz.')
            info = _release_holen(mitgeliefert, lokal_holen, a.kanal, a.unsigniert_erlauben, Path(a.schluessel), ziel, a.vorabversion_erlauben, bestaetigen)
            print('Geholt:', info + ', mitgeliefert')
            if a.ohne_installer:
                return 0
            rc = installer_starten(ziel, a.name, a.praxis)
            if rc == 0:
                for r in mitgeliefert:      # Platz freigeben; Updates kommen danach direkt von GitHub
                    for x in r['assets']:
                        Path(x['browser_download_url'][len('lokal:'):]).unlink(missing_ok=True)
            return rc
        try:
            info = release_holen(a.kanal, a.unsigniert_erlauben, Path(a.schluessel), ziel, a.vorabversion_erlauben, bestaetigen)
        except Fehler as e:
            if not (a.unsigniert_erlauben and a.zweig and 'Kein Release' in str(e)):
                raise
            print(f'Hinweis: {e} – hole stattdessen den Zweig.', file=sys.stderr)
            info = zweig_holen(a.zweig, ziel)
    except Fehler as e:
        print(f'FEHLER: {e}', file=sys.stderr)
        if sys.stdin.isatty():
            # Erststart (Dienst mit Restart=on-failure): nicht still neu beginnen, sondern sagen, was passiert.
            print('Neuer Versuch in 2 Minuten. Bitte die Netzwerkverbindung prüfen. Protokoll: mit Alt+F2 als praxisadmin anmelden und',
                  '„sudo journalctl -u praxisherz-erststart“ eingeben.', file=sys.stderr, flush=True)
        return 1
    print('Geholt:', info)
    if a.ohne_installer:
        return 0
    return installer_starten(ziel, a.name, a.praxis)


def ipv4_adressen(ausgabe: str | None = None) -> list[str]:
    """IPv4-Adressen der Netzwerkkarten wie „hostname -I“ (ohne 127.x, höchstens 5; Fehler ⇒ leere Liste)."""
    if ausgabe is None:
        try:
            ausgabe = subprocess.run(['hostname', '-I'], capture_output=True, text=True, timeout=10).stdout
        except (OSError, subprocess.SubprocessError):
            return []
    out = []
    for teil in ausgabe.split():
        try:
            ip = ipaddress.IPv4Address(teil)
        except ValueError:
            continue
        if not (ip.is_loopback or ip.is_unspecified or ip.is_multicast or ip.is_link_local) and str(ip) not in out:
            out.append(str(ip))
    return out[:5]


def installer_starten(ziel: Path, name: str, praxis: str) -> int:
    install = ziel / 'installer' / 'install.sh'
    if not install.is_file():
        print('FEHLER: installer/install.sh fehlt im Archiv.', file=sys.stderr)
        return 1
    melden('Starte die Installation von Praxisherz – das dauert etwa 10 bis 30 Minuten. Bitte den Rechner nicht ausschalten.')
    # Zuerst die IPv4-Adressen der VM, dann der Name: Die Einrichtungsseite ruft man über die Adresse auf, die am Bildschirm steht
    # (https://<IP>). Fehlt sie in den Servernamen, antwortet nginx mit „421 Misdirected Request“ (Meldung des Nutzers 17.12.2026).
    cmd = ['bash', str(install)]
    for n in [*ipv4_adressen(), name]:
        if n not in cmd:
            cmd += ['--name', n]
    if praxis:
        cmd += ['--praxis', praxis]
    return subprocess.call(cmd)


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
