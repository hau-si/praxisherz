"""Eine erfundene Praxis im Testordner für test_dmp_durchspiel.py: Auswertung, Kalender, Fragebogen und Basis mit
ihren echten Programmen, jedes nur mit dem Zugriff, den es auf dem Server hat.

Ordner, Verbindungen und Grenzen kommen aus der Modulverwaltung selbst (fpm_conf, fpm_unit, Dienstdateien, module.toml, verbindungen.distribute). Nach jedem Schritt prüft die Welt,
dass nur dort geschrieben wurde, wo ReadWritePaths es erlaubt, und dass Dateien für den Partner lesbar und löschbar sind."""
import datetime
import importlib
import json
import os
import re
import secrets
import shutil
import socket
import subprocess
import time
from pathlib import Path
from unittest import mock
from zoneinfo import ZoneInfo

ROOT = Path(__file__).resolve().parents[2]
AKTEUR, UHR = ROOT / 'tests' / 'core' / 'dmp-akteur.php', ROOT / 'tests' / 'core' / 'dmp-uhr.php'
MODULE = ('auswertung', 'fragebogen', 'homepage', 'kalender')
SPOOL = '/var/spool/praxisherz'
BERLIN = ZoneInfo('Europe/Berlin')


def zeit(tag: str, uhr: str = '09:00') -> float:
    return datetime.datetime.fromisoformat(f'{tag} {uhr}').replace(tzinfo=BERLIN).timestamp()


class Uhr:
    """Steht im Nachrichten-Dienst an der Stelle des Moduls time."""
    def __init__(self, w: 'Welt'):
        self.w = w

    def time(self) -> float:
        return time.time() + self.w.uhr

    def __getattr__(self, name: str):
        return getattr(time, name)


class Welt:
    def __init__(self, t: Path, jetzt: float, module: tuple[str, ...] = MODULE):
        self.t, self.o = t, t / 'server'
        self.uhr = int(jetzt - time.time())
        self.sms: list[dict] = []
        self.dienst_bk = None
        from praxisherz import manifest
        from praxisherz import module as verwaltung
        self.m = {i: manifest.check_folder(ROOT / 'modules' / i) for i in module}
        self.basis, self.schreiben = {}, {}
        for i, m in self.m.items():
            self.basis[i] = re.search(r'open_basedir\] = (.+)', verwaltung.fpm_conf(m)).group(1).split(':')
            self.schreiben[f'web:{i}'] = self._rw(verwaltung.fpm_unit(m, '/usr/sbin/php-fpm'))
            for name in m['system']['services']:
                if name.endswith('.service'):
                    self.schreiben[name] = self._rw((ROOT / 'modules' / i / 'systemd' / name).read_text(encoding='utf-8'))
            for x in m['exchange']:
                if x['module'] in self.m and i in [y['module'] for y in self.m[x['module']]['exchange']]:
                    self._ordner(x['path'], 0o2770)
            self._ordner(f'/var/lib/praxisherz/{i}', 0o700)
            self._ordner(f'/run/praxisherz/{i}', 0o750)
        vorlagen = ROOT / 'installer' / 'vorlagen'
        self.basis['core'] = re.search(r'open_basedir\] = (.+)', (vorlagen / 'php-fpm-core.conf').read_text(encoding='utf-8')).group(1).split(':')
        self.schreiben['web:core'] = self._rw((vorlagen / 'praxisherz-core-php.service').read_text(encoding='utf-8'))
        self.schreiben['praxisherz-recall.service'] = self._rw((vorlagen / 'praxisherz-recall.service').read_text(encoding='utf-8'))
        for p, modus in (('/var/lib/praxisherz/core', 0o700), ('/var/lib/praxisherz/patienten', 0o750), (f'{SPOOL}/patienten', 0o2770),
                         ('/etc/praxisherz/core', 0o750), ('/run/praxisherz/core', 0o750),
                         ('/var/lib/praxisherz/nachrichten', 0o755)):
            self._ordner(p, modus)
        (self.o / 'etc/praxisherz/core/core.json').write_text(json.dumps({'hostnames': ['praxisherz.example.org'],
            'data_dir': f'{self.o}/var/lib/praxisherz/core', 'practice': 'Praxis Beispiel'}))
        self.verbinden({})

    @property
    def uhr(self) -> int:
        return self._uhr

    @uhr.setter
    def uhr(self, abstand: int) -> None:
        self._uhr = abstand
        (self.t / 'uhr').write_text(str(abstand))

    def ende(self) -> None:
        if self.dienst_bk:
            self.dienst_bk.terminate()
            self.dienst_bk.wait()
        if hasattr(self, 'n'):
            importlib.reload(self.n)          # wieder mit der echten Uhr, falls noch andere Tests in diesem Prozess laufen

    # ---- Ordner und Grenzen --------------------------------------------------------------------------------------------------
    @staticmethod
    def _rw(einheit: str) -> list[str]:
        return [p.lstrip('-') for z in re.findall(r'^ReadWritePaths=(.+)$', einheit, re.MULTILINE) for p in z.split()]

    def _ordner(self, pfad: str, modus: int) -> None:
        p = self.o / pfad.lstrip('/')
        p.mkdir(parents=True, exist_ok=True)
        p.chmod(modus)

    def _hier(self, pfad: str, rolle: str) -> str:
        if pfad.startswith('/opt/praxisherz/'):
            m = pfad.split('/')[3]
            return f'{ROOT}/core/' if m == 'core' else f'{ROOT}/modules/{m}/'
        if pfad == '/tmp/':
            return f'{self.t}/tmp-{rolle}/'
        return pfad if pfad.startswith(('/usr/', '/proc/', '/sys/', '/bin/', '/sbin/')) else f'{self.o}{pfad}'

    def _stand(self) -> dict[str, tuple]:
        aus = {}
        for ordner, unter, dateien in os.walk(self.o):
            for n in unter + dateien:
                p = os.path.join(ordner, n)
                s = os.lstat(p)
                aus[p] = (s.st_ino, s.st_size, s.st_mtime_ns, s.st_mode) if n in dateien else (s.st_ino, s.st_mode)
        return aus

    def verbinden(self, zeiten: dict, sms: bool = True, texte: dict | None = None) -> None:
        """Dateien je Modul und Ausgänge wie nach jeder Änderung unter Einrichtung → Verbindungen, mit der echten Verteilung."""
        umgebung = {'PRAXISHERZ_VERB_ETC': 'etc/praxisherz/verbindungen', 'PRAXISHERZ_VERB_SCHLUESSEL': 'etc/praxisherz/schluessel',
                    'PRAXISHERZ_VERB_STATE': 'var/lib/praxisherz/verbindungen',
                    'PRAXISHERZ_ABLAGE_SPOOL': f'{SPOOL}/ablage', 'PRAXISHERZ_NACHRICHTEN_SPOOL': f'{SPOOL}/nachrichten',
                    'PRAXISHERZ_KI_SPOOL': f'{SPOOL}/ki', 'PRAXISHERZ_GOOGLE_SPOOL': f'{SPOOL}/google',
                    'PRAXISHERZ_ARBEITSPLATZ_SPOOL': f'{SPOOL}/arbeitsplatz', 'PRAXISHERZ_VERB_DATEN': 'var/lib/praxisherz',
                    'PRAXISHERZ_NACHRICHTEN_STATE': 'var/lib/praxisherz/nachrichten',
                    'PRAXISHERZ_NACHRICHTEN_KONFIG': 'etc/praxisherz/verbindungen/nachrichten.json'}
        with mock.patch.dict(os.environ, {k: f'{self.o}/{v.lstrip("/")}' for k, v in umgebung.items()} | {'PRAXISHERZ_VERB_CHOWN': '0'}):
            from praxisherz import nachrichten, verbindungen
            v = importlib.reload(verbindungen)
            with mock.patch.object(v, 'registry', return_value=list(self.m.values())), mock.patch.object(v, '_geheim_stand'):
                config = v.load() | {'zeiten': zeiten or None, 'texte': texte, 'sms': {'anbieter': 'seven', 'api_key': 'x', 'absender': 'Praxis'} if sms else None,
                                     'mail': {'host': 'mail.example.org', 'port': 587, 'user': 'praxis@example.org',
                                              'password': 'x', 'absender': 'praxis@example.org', 'tls': 'starttls'}}
                hinweise = v.distribute(config)
            assert hinweise == [], hinweise
            self.n = importlib.reload(nachrichten)
            self.n.log = lambda text: None
            self.n.time = Uhr(self)
            echt = self.n._ergebnis

            def ergebnis(ordner: Path, name: str, stand: str, meldung: str) -> None:
                echt(ordner, name, stand, meldung)
                os.utime(ordner / f'{name}.ergebnis', (self.n.time.time(),) * 2)          # sonst gälte es dem Aufräumen als uralt
            self.n._ergebnis = ergebnis
        importlib.reload(verbindungen)

    def laufen(self, rolle: str, befehl: list[str], grenze: str | None, basis: bool, eingabe: str = '') -> str:
        (self.t / f'tmp-{rolle}').mkdir(exist_ok=True)
        umgebung = {'PATH': os.environ.get('PATH', '/usr/bin:/bin'), 'HOME': str(self.t), 'TMPDIR': f'{self.t}/tmp-{rolle}',
                    'XDEBUG_MODE': 'off', 'SPIEL_UHR': str(self.uhr), 'SPIEL_ORDNER': str(self.o), 'SPIEL_ROLLE': rolle,
                    'SPIEL_BRIEFKASTEN': getattr(self, 'briefkasten', ''), 'PRAXISHERZ_DATEN': f'{self.o}/var/lib/praxisherz/{rolle}',
                    'PRAXISHERZ_SUITE_HILFE': f'{ROOT}/core/php/modul/Praxisherz.php',
                    'PRAXISHERZ_CORE_CONFIG': f'{self.o}/etc/praxisherz/core/core.json', 'PRAXISHERZ_PATIENTEN_ORDNER': f'{self.o}/var/lib/praxisherz/patienten',
                    'PRAXISHERZ_PATIENTEN_MELDUNGEN': f'{self.o}{SPOOL}/patienten',
                    'PRAXISHERZ_ARBEITSPLATZ_SPOOL': f'{self.o}{SPOOL}/arbeitsplatz', 'PRAXISHERZ_FLUECHTIG': f'{self.o}/run/praxisherz'}
        # 24575 = alles außer E_DEPRECATED: PHP 8.5 rät zu Namen, die ältere Fassungen nicht kennen
        php = ['php', '-d', f'auto_prepend_file={UHR}', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'error_reporting=24575',
               '-d', 'html_errors=0', '-d', 'zend.exception_ignore_args=1']
        if basis:
            php += ['-d', 'open_basedir=' + ':'.join([*(self._hier(p, rolle) for p in self.basis[rolle]), f'{ROOT}/tests/core/']),
                    '-d', 'disable_functions=exec,passthru,shell_exec,system,popen,pcntl_exec,dl']
        vorher = self._stand() if grenze else {}
        r = subprocess.run([*php, *befehl], env=umgebung, capture_output=True, text=True, umask=0o077, input=eingabe, timeout=60, check=False)
        if r.returncode or r.stderr.strip():
            raise AssertionError(f'{rolle} {" ".join(befehl)[:300]}: {r.returncode}\n{r.stderr[:3000]}\n{r.stdout[-1500:]}')
        if grenze:
            self._pruefen(grenze, vorher, self._stand())
        return r.stdout

    def _pruefen(self, grenze: str, vorher: dict, nachher: dict) -> None:
        darf = [f'{self.o}{p}' for p in self.schreiben[grenze]]
        for p in vorher.keys() | nachher.keys():
            if vorher.get(p) == nachher.get(p):
                continue
            assert any(p == d or p.startswith(d + '/') for d in darf), f'{grenze} schreibt außerhalb von ReadWritePaths: {p}'
            if p in nachher and p.startswith(f'{self.o}{SPOOL}/') and len(nachher[p]) == 4:
                assert nachher[p][3] & 0o440 == 0o440, f'{grenze}: Der Partner kann {p} nicht lesen ({nachher[p][3] & 0o777:o})'
            elif p in nachher and p.startswith(f'{self.o}{SPOOL}/'):
                assert nachher[p][1] & 0o770 == 0o770, f'{grenze}: Der Partner kommt nicht in {p}'

    # ---- Schritte --------------------------------------------------------------------------------------------------------------
    def klick(self, rolle: str, befehl: str, **eingabe):
        """Jemand klickt in der Weboberfläche: Grenzen des Webdienstes (open_basedir und ReadWritePaths)."""
        return json.loads(self.laufen(rolle, [str(AKTEUR), befehl, json.dumps(eingabe)], f'web:{rolle}', True))

    def haken(self, modul: str, haken: str) -> str:
        """Dienst des Moduls genau so, wie systemd ihn startet."""
        dienst = f'praxisherz-{modul}-{haken}.service'
        return self.laufen(modul, [str(ROOT / 'modules' / modul / 'lib' / 'haken.php'), haken], dienst if dienst in self.schreiben else f'web:{modul}', False)

    def recall(self) -> str:
        return self.laufen('core', [str(ROOT / 'core' / 'bin' / 'praxisherz-recall')], 'praxisherz-recall.service', False)

    def homepage(self, **eingabe) -> dict:
        return json.loads(self.laufen('kalender', [str(AKTEUR), 'homepage', json.dumps(eingabe)], None, False))

    def online(self) -> None:
        """Ein Takt des Dauerdienstes praxisherz-kalender-online, dazwischen die Homepage."""
        for _ in range(2):
            self.laufen('kalender', [str(AKTEUR), 'online', '{}'], 'praxisherz-kalender-online.service', False)
            self.homepage()

    def patient(self, link: str, geburt: str) -> dict:
        return json.loads(self.laufen('fragebogen', [str(AKTEUR), 'ausfuellen', json.dumps({'link': link, 'geburt': geburt})], None, False))

    def nachrichten(self) -> list[dict]:
        """Der Nachrichten-Dienst der Basis; verschickt wird nichts, die Aufträge stehen danach in self.sms."""
        neu: list[dict] = []
        self.n.abarbeiten(now=time.time() + self.uhr, send=lambda cfg, job: neu.append(job))
        self.sms += neu
        return neu

    def weiter(self, sekunden: int) -> None:
        self.uhr += sekunden

    def am(self, tag: str, uhr: str = '09:00') -> None:
        self.uhr = int(zeit(tag, uhr) - time.time())

    def briefkasten_an(self) -> str:
        """Echter Briefkasten (php -S) mit derselben Uhr. @return Verbindungsschlüssel"""
        d, geheim = self.t / 'bk', secrets.token_hex(32)
        d.mkdir()
        (d / 'config.php').write_text(f"<?php return ['geheim' => '{geheim}', 'ticket' => '{secrets.token_hex(32)}', 'salz' => '{secrets.token_hex(16)}'];")
        for _ in range(5):
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            self.dienst_bk = subprocess.Popen([shutil.which('php') or 'php', '-d', 'date.timezone=Europe/Berlin', '-S', f'127.0.0.1:{port}', str(self._bk_uhr())],
                                              cwd=ROOT / 'briefkasten' / 'public', env={'PATH': '/usr/bin:/bin', 'BRIEFKASTEN_DATEN': str(d), 'BRIEFKASTEN_TEST': '1'},
                                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            for _ in range(100):
                with socket.socket() as s:
                    if s.connect_ex(('127.0.0.1', port)) == 0 and self.dienst_bk.poll() is None:
                        self.briefkasten = f'http://127.0.0.1:{port}'
                        return geheim
                time.sleep(0.05)
            self.dienst_bk.terminate()
            self.dienst_bk.wait()
        raise AssertionError('Briefkasten startet nicht')

    def _bk_uhr(self) -> Path:
        """Die Uhr des Briefkastens liest den Abstand bei jeder Anfrage: Er läuft weiter, während die Zeit im Test springt."""
        p = self.t / 'bk-uhr.php'
        p.write_text(f"<?php putenv('SPIEL_UHR=' . (int)file_get_contents('{self.t}/uhr')); require '{UHR}'; return require '{ROOT}/briefkasten/public/index.php';")
        return p
