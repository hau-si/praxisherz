#!/usr/bin/python3 -IB
"""Umzug einer Installation mit den früheren internen Namen auf die heutigen (Basis 0.22.0-beta.289, Wunsch des Nutzers 12.12.2026).

Bis Basis 0.22.0-beta.288 hießen Dienste, Benutzer und Ordner intern nach dem früheren Programmnamen: Dienste kienzle-…,
Systembenutzer ks-<modul>, Ordner /opt/kienzle, /var/lib/kienzle, /etc/kienzle, /var/spool/kienzle. Seitdem heißt alles
praxisherz-… bzw. ph-<modul>. Hier – und nur hier – stehen die alten Namen (Test tests/core/test_aussen_namen.py verbietet sie sonst).

Ablauf, vom Installer gesteuert (installer/install.sh):
  umzug.py noetig        Ende 0, wenn /opt/<alt> ein echter Ordner ist (noch nicht umgezogen).
  umzug.py vorbereiten   vor allem anderen: alte Einheiten anhalten und entfernen, Benutzer und Gruppen umbenennen (gleiche Nummern,
                         Rechte und ACLs bleiben), Ordner verschieben, Pfade in Konfigurationsdateien nachziehen (nicht in den
                         installierten Modulfassungen: die ersetzt am Ende `praxisherz-module nachziehen --alle`), alte Dateien der
                         Basis entfernen (nginx, tmpfiles, Samba, apt), Verweise mit altem Namen anlegen.
  umzug.py abschluss     am Ende (Module neu eingerichtet, Drucker angewendet): alte CUPS-Backends entfernen.
  umzug.py aufraeumen    beim nächsten Lauf des Installers: die Verweise mit altem Namen entfernen.

Die Verweise (/opt/<alt> → /opt/<neu> usw.) bleiben einen Lauf lang stehen: Läuft die Aktualisierung über Einrichtung → Updates,
schreibt der noch laufende alte Updater danach Stand und Protokoll unter die alten Pfade.
Nicht auf echter Hardware geprüft; getestet mit Wegwerfordnern (tests/core/test_umzug.py).
"""
from __future__ import annotations

import os
import pwd
import re
import shutil
import subprocess
import sys
from pathlib import Path

ALT, NEU = 'kienzle', 'praxisherz'
ALT_BENUTZER, NEU_BENUTZER = 'ks-', 'ph-'
ALT_RESTIC_TAG, ALT_RESTIC_HOST = 'kienzle', 'kienzle-suite'   # Schnappschüsse der Sicherung vor dem Umzug tragen diese Marke und diesen Rechnernamen
ALT_RELEASE_FORMAT = 'kienzle-release-1'        # Manifest signierter Releases vor dem Umzug
ALT_FIREWALL_TABLE = 'kienzle'                  # nftables-Tabelle bis Basis 0.22.0-beta.247
ALT_APPARMOR = ('# Kienzle-Suite Anfang (automatisch, nicht von Hand ändern)', '# Kienzle-Suite Ende')
AB_VERSION = '0.22.0-beta.289'                  # erste Basis mit den heutigen Namen; ältere lassen sich danach nicht mehr einsetzen

# Ordner, die als Ganzes umziehen (alt → neu); Besitzer bleiben, weil die Nummern der Benutzer gleich bleiben.
ORDNER = ((f'/opt/{ALT}', f'/opt/{NEU}'), (f'/var/lib/{ALT}', f'/var/lib/{NEU}'), (f'/etc/{ALT}', f'/etc/{NEU}'),
          (f'/var/spool/{ALT}', f'/var/spool/{NEU}'), (f'/var/cache/{ALT}-sicherung', f'/var/cache/{NEU}-sicherung'),
          (f'/usr/share/ppd/{ALT}', f'/usr/share/ppd/{NEU}'))
VERWEISE = ORDNER[:4]                           # bekommen einen Verweis mit altem Namen (für den noch laufenden alten Updater)
# Einzelne Dateien der Basis mit altem Namen, die der Installer neu anlegt.
ALTE_DATEIEN = (f'/etc/nginx/conf.d/{ALT}.conf', f'/etc/tmpfiles.d/{ALT}.conf', f'/etc/samba/{ALT}-drucker.conf', f'/etc/samba/{ALT}-netz.conf',
                f'/etc/apt/apt.conf.d/52{ALT}-unattended')
TEXT_ENDUNGEN = {'.json', '.toml', '.conf', '.ini', '.txt', '.cfg', '.yaml', '.yml', '.env', '.service', '.timer', '.path', '.nft'}
TEXT_MAX = 4 * 1024 * 1024
# Pfade und Namen in Textdateien: nur ganze Namensteile („kienzle“ nicht in „kienzlefon“, dem Namen der mitgenutzten Bibliothek).
PFAD_MUSTER = re.compile(rf'/{ALT}(?=/|$|["\'\s])')
DIENST_MUSTER = re.compile(rf'\b{ALT}-(?=[a-z])')
BENUTZER_MUSTER = re.compile(rf'\b{ALT_BENUTZER}(?=[a-z])')


def lauf(cmd: list[str], timeout: int = 300) -> subprocess.CompletedProcess:
    try:
        return subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
    except (OSError, subprocess.SubprocessError) as e:
        return subprocess.CompletedProcess(cmd, 127, '', str(e)[:300])


class Umzug:
    """Alle Schritte; `wurzel` und `lauf` sind nur für Tests austauschbar (Wegwerfordner, nachgestellte Befehle)."""

    def __init__(self, wurzel: str | os.PathLike = '/', run=lauf, konten=None, protokoll=print):
        self.wurzel = Path(wurzel)
        self.run = run
        self.konten = konten if konten is not None else pwd.getpwall
        self.sagen = protokoll

    def pfad(self, absolut: str) -> Path:
        return self.wurzel / absolut.lstrip('/')

    # ---- Prüfung ------------------------------------------------------------------------------------------------
    def noetig(self) -> bool:
        p = self.pfad(ORDNER[0][0])
        return p.is_dir() and not p.is_symlink()

    def umgezogen(self) -> bool:
        return self.pfad(ORDNER[0][0]).is_symlink() and self.pfad(ORDNER[0][1]).is_dir()

    # ---- Schritt 1: Vorbereiten ----------------------------------------------------------------------------------
    def vorbereiten(self) -> None:
        for alt, neu in ORDNER:
            if self.pfad(alt).is_dir() and not self.pfad(alt).is_symlink() and self.pfad(neu).exists():
                raise RuntimeError(f'{alt} und {neu} gibt es beide – bitte von Hand klären (Umzug schon einmal halb gelaufen?).')
        self.einheiten_entfernen()
        self.benutzer_umbenennen()
        self.ordner_verschieben()
        self.verweise_nachziehen()
        self.texte_nachziehen()
        self.apparmor_bereinigen()
        self.alte_dateien_entfernen()
        for alt, neu in VERWEISE:
            if not self.pfad(alt).exists() and self.pfad(neu).is_dir():
                self.pfad(alt).symlink_to(neu)
        self.sagen('Umzug vorbereitet: Benutzer ph-…, Ordner /…/praxisherz, alte Dienste entfernt.')

    def einheiten(self) -> list[str]:
        r = self.run(['systemctl', 'list-unit-files', f'{ALT}-*', '--no-legend', '--plain'])
        namen = [z.split()[0] for z in (r.stdout or '').splitlines() if z.strip()]
        ordner = self.pfad('/etc/systemd/system')
        if ordner.is_dir():
            namen += [p.name for p in ordner.glob(f'{ALT}-*') if p.is_file() and p.name not in namen]
        return sorted(set(namen))

    def einheiten_entfernen(self) -> None:
        namen = self.einheiten()
        # Die Einheit des laufenden Updaters nie anhalten: sie führt diesen Installer gerade aus.
        anhalten = [n for n in namen if 'update-anwenden' not in n and 'update-start' not in n]
        if anhalten:
            self.run(['systemctl', 'stop', *anhalten], timeout=600)
        if namen:
            self.run(['systemctl', 'disable', *namen], timeout=600)
        ordner = self.pfad('/etc/systemd/system')
        for n in namen:
            (ordner / n).unlink(missing_ok=True)
            dropin = ordner / (n + '.d')
            if dropin.is_dir():
                shutil.rmtree(dropin, ignore_errors=True)
        for p in list(ordner.glob(f'{ALT}-*')) if ordner.is_dir() else []:
            if p.is_dir():
                shutil.rmtree(p, ignore_errors=True)
            else:
                p.unlink(missing_ok=True)
        self.run(['systemctl', 'daemon-reload'])
        self.run(['systemctl', 'reset-failed'])

    def alte_konten(self) -> list[tuple[str, str, str]]:
        """(alter Name, neuer Name, neues Zuhause) aller Systembenutzer ks-… mit Zuhause unter /var/lib/<alt>."""
        out = []
        for k in self.konten():
            if k.pw_name.startswith(ALT_BENUTZER) and (k.pw_dir == f'/var/lib/{ALT}' or k.pw_dir.startswith(f'/var/lib/{ALT}/')):
                neu = NEU_BENUTZER + k.pw_name[len(ALT_BENUTZER):]
                out.append((k.pw_name, neu, k.pw_dir.replace(f'/var/lib/{ALT}', f'/var/lib/{NEU}', 1)))
        return out

    def benutzer_umbenennen(self) -> None:
        for alt, neu, zuhause in self.alte_konten():
            self.run(['pkill', '-u', alt])
            r = self.run(['usermod', '-l', neu, '-d', zuhause, alt])
            if r.returncode != 0:
                raise RuntimeError(f'Benutzer {alt} lässt sich nicht umbenennen: {(r.stderr or r.stdout).strip()[-200:]}')
            g = self.run(['getent', 'group', alt])
            if g.returncode == 0:
                r = self.run(['groupmod', '-n', neu, alt])
                if r.returncode != 0:
                    raise RuntimeError(f'Gruppe {alt} lässt sich nicht umbenennen: {(r.stderr or r.stdout).strip()[-200:]}')
            self.sagen(f'Benutzer {alt} → {neu}')

    def ordner_verschieben(self) -> None:
        for alt, neu in ORDNER:
            a, n = self.pfad(alt), self.pfad(neu)
            if a.is_dir() and not a.is_symlink() and not n.exists():
                n.parent.mkdir(parents=True, exist_ok=True)
                os.rename(a, n)

    def verweise_nachziehen(self) -> None:
        """Verweise innerhalb der verschobenen Ordner, die absolut auf alte Pfade zeigen, umschreiben."""
        for _, neu in ORDNER:
            wurzel = self.pfad(neu)
            if not wurzel.is_dir():
                continue
            for p in wurzel.rglob('*'):
                if not p.is_symlink():
                    continue
                ziel = os.readlink(p)
                if ziel.startswith('/') and PFAD_MUSTER.search(ziel):
                    p.unlink()
                    p.symlink_to(PFAD_MUSTER.sub(f'/{NEU}', ziel))

    def texte_nachziehen(self) -> None:
        """Pfade, Dienst- und Benutzernamen in Konfigurationsdateien der Basis und der Module. Datenbanken bleiben unberührt.

        Die installierten Modulfassungen unter /opt bleiben, wie sie sind: Ihre Dateien tragen noch die alten Namen (bin/, printer/,
        systemd/), ein umgeschriebenes module.toml würde auf fehlende Dateien zeigen. Der Installer ersetzt sie am Ende durch die
        mitgelieferten Fassungen (praxisherz-module nachziehen --alle), die alten Fassungen gelten bis dahin als ungültig."""
        for wurzel in (f'/etc/{NEU}', f'/var/lib/{NEU}'):
            w = self.pfad(wurzel)
            if w.is_dir():
                for p in w.rglob('*'):
                    if p.is_file() and not p.is_symlink() and p.suffix in TEXT_ENDUNGEN and p.stat().st_size <= TEXT_MAX:
                        self.text_nachziehen(p)

    def text_nachziehen(self, p: Path) -> bool:
        try:
            alt = p.read_text(encoding='utf-8')
        except (OSError, UnicodeDecodeError):
            return False
        neu = PFAD_MUSTER.sub(f'/{NEU}', alt)
        neu = DIENST_MUSTER.sub(f'{NEU}-', neu)
        if p.suffix in ('.toml', '.conf', '.service', '.timer', '.path'):
            neu = BENUTZER_MUSTER.sub(NEU_BENUTZER, neu)
        if neu == alt:
            return False
        st = p.stat()
        tmp = p.with_name('.' + p.name + '.umzug')
        tmp.write_text(neu, encoding='utf-8')
        os.chmod(tmp, st.st_mode & 0o7777)
        try:
            os.chown(tmp, st.st_uid, st.st_gid)
        except PermissionError:
            pass
        os.replace(tmp, p)
        return True

    def apparmor_bereinigen(self) -> None:
        """Alte, markierte Abschnitte aus /etc/apparmor.d/local/* entfernen; die Modulverwaltung schreibt die neuen."""
        ordner = self.pfad('/etc/apparmor.d/local')
        if not ordner.is_dir():
            return
        anfang, ende = ALT_APPARMOR
        for p in ordner.iterdir():
            if not p.is_file():
                continue
            try:
                zeilen = p.read_text(encoding='utf-8').splitlines()
            except (OSError, UnicodeDecodeError):
                continue
            if anfang not in zeilen:
                continue
            drin, rest = False, []
            for z in zeilen:
                if z == anfang:
                    drin = True
                elif z == ende:
                    drin = False
                elif not drin:
                    rest.append(z)
            p.write_text('\n'.join(rest) + ('\n' if rest else ''), encoding='utf-8')

    def alte_dateien_entfernen(self) -> None:
        for d in ALTE_DATEIEN:
            self.pfad(d).unlink(missing_ok=True)
        for p in self.pfad('/etc/tmpfiles.d').glob(f'{ALT}-*.conf') if self.pfad('/etc/tmpfiles.d').is_dir() else []:
            p.unlink(missing_ok=True)
        sbin = self.pfad('/usr/local/sbin')
        for p in sbin.glob(f'{ALT}-*') if sbin.is_dir() else []:
            if p.is_symlink():
                p.unlink()

    # ---- Schritt 2: Abschluss und Aufräumen ------------------------------------------------------------------------
    def abschluss(self) -> None:
        backends = self.pfad('/usr/lib/cups/backend')
        for p in backends.glob(f'{ALT}-*') if backends.is_dir() else []:
            p.unlink(missing_ok=True)
        self.sagen('Umzug abgeschlossen. Die Verweise mit altem Namen entfernt der nächste Lauf des Installers.')

    def aufraeumen(self) -> None:
        if not self.umgezogen():
            return
        for alt, _ in VERWEISE:
            if self.pfad(alt).is_symlink():
                self.pfad(alt).unlink()
        self.sagen('Verweise mit altem Namen entfernt.')


def alte_pfade(pfad: str) -> str:
    """Schreibweise eines heutigen Pfads vor dem Umzug (für Schnappschüsse der Sicherung, die davor entstanden sind)."""
    for alt, neu in ORDNER:
        if pfad == neu or pfad.startswith(neu + '/'):
            return alt + pfad[len(neu):]
    return pfad


def wiederhergestellt_nachziehen(ziel: Path) -> None:
    """In einem zurückgeholten Baum (restic restore --target) alte Ordnernamen auf die heutigen umsetzen."""
    for alt, neu in ORDNER:
        a, n = ziel / alt.lstrip('/'), ziel / neu.lstrip('/')
        if a.is_dir() and not n.exists():
            n.parent.mkdir(parents=True, exist_ok=True)
            os.rename(a, n)


def main(argv: list[str]) -> int:
    u = Umzug()
    if argv == ['noetig']:
        return 0 if u.noetig() else 1
    if argv == ['vorbereiten']:
        if not u.noetig():
            print('Nichts umzuziehen.')
            return 0
        u.vorbereiten()
        return 0
    if argv == ['abschluss']:
        u.abschluss()
        return 0
    if argv == ['aufraeumen']:
        u.aufraeumen()
        return 0
    print(__doc__)
    return 2


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
