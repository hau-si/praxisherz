"""Prüfungen am Installer und seinen Vorlagen (ohne root; der Durchlauf selbst ist tests/integration/nginx.sh)."""
import hashlib
import os
import re
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
INSTALL = (ROOT / 'installer' / 'install.sh').read_text(encoding='utf-8')
VORLAGEN = ROOT / 'installer' / 'vorlagen'


class Vorlagen(unittest.TestCase):
    def test_erlaubte_ordner_haeufige_zuerst(self):
        """PHP prüft bei jedem Dateizugriff alle erlaubten Ordner von vorn: Häufiges steht vorn. Umsortieren darf nie etwas erlauben oder sperren."""
        text = (VORLAGEN / 'php-fpm-core.conf').read_text(encoding='utf-8')
        liste = re.search(r'^php_admin_value\[open_basedir\] = (.*)$', text, re.M).group(1).split(':')
        self.assertEqual(liste[:4], ['/opt/praxisherz/core/', '/etc/praxisherz/core/', '/run/praxisherz/core/fluechtig/', '/var/lib/praxisherz/core/'])
        for oft in ('/var/spool/praxisherz/arbeitsplatz/', '/var/lib/praxisherz/verbindungen/', '/var/lib/praxisherz/drucker/', '/var/lib/praxisherz/lizenz/',
                    '/var/lib/praxisherz/patienten/'):
            self.assertLess(liste.index(oft), 12, oft)
        # Prüfsumme der sortierten Liste: Kommt ein Ordner bewusst dazu oder fällt weg, Anzahl und Prüfsumme hier mitziehen.
        self.assertEqual((len(liste), hashlib.sha256('\n'.join(sorted(liste)).encode()).hexdigest()), (58, 'd26b1c71e2fc1afa99af15fea76ffc3e1a530e3c234349e16a6ab89e97a38e46'))

    def test_modul_webdienste_vor_dem_neustart_angeglichen(self):
        """Vorhandene Module bekommen neue Einstellungen ohne eigene neue Version, wirksam mit dem ohnehin fälligen Neustart; ein Fehler bricht nichts ab."""
        text = (VORLAGEN.parent / 'install.sh').read_text(encoding='utf-8')
        zeile = next((z for z in text.splitlines() if 'praxisherz-module webdienste' in z and not z.lstrip().startswith('#')), '')
        self.assertRegex(zeile, r'praxisherz-module webdienste \|\| echo ')
        self.assertLess(text.index(zeile or 'fehlt'), text.index("for u in $(systemctl list-unit-files 'praxisherz-*-php.service'"))

    def test_sms_des_anbieters_lesbar_fuer_die_basis(self):
        basis = re.search(r'open_basedir\] = (.*)$', (VORLAGEN / 'php-fpm-core.conf').read_text(), re.M).group(1).split(':')
        for p in ('/var/lib/praxisherz/nachrichten/geraet.json', '/var/lib/praxisherz/sms-dienst/'):
            self.assertIn(p, basis)
        self.assertIn('install -d -m 2750 -o ph-nachrichten -g ph-core /var/lib/praxisherz/sms-dienst', INSTALL)
        self.assertIn(' -/var/lib/praxisherz/sms-dienst', (VORLAGEN / 'praxisherz-nachrichten.service').read_text())

    def test_unterordner_der_dienste_nie_als_root(self):
        """install -d folgt Verweisen: Unterordner in einem Ordner, der einem Dienst gehört, legt dieser selbst an."""
        fremd = set()
        for zeile in INSTALL.splitlines():
            m = re.match(r'install -d (?:-m \d+ )?-o (\S+) -g \S+ (.+)', zeile)
            for p in m.group(2).split() if m else ():
                self.assertFalse([f for f in fremd if p.startswith(f + '/')], p)
                if m.group(1) != 'root':
                    fremd.add(p)

    def test_jede_vorlage_wird_verwendet(self):
        for f in VORLAGEN.iterdir():
            with self.subTest(f.name):
                self.assertIn(f'$vorlagen/{f.name}', INSTALL)

    def test_einheiten_werden_eingeschaltet(self):
        for f in [*VORLAGEN.glob('*.path'), *VORLAGEN.glob('*.timer')]:
            self.assertRegex(INSTALL, rf'systemctl enable --now [^\n]*{re.escape(f.name)}')

    def test_vorgaenge_ueberstehen_sicherheitsupdates(self):
        """Ubuntu startet nach Sicherheitsupdates Dienste neu (needrestart): lange Vorgänge lassen sich nicht anhalten und sind ausgenommen."""
        ausnahme = re.search(r'qr\((.+?)\)\} = 0;', (VORLAGEN / 'needrestart-praxisherz.conf').read_text())[1]
        for n in ('update-anwenden', 'update-start', 'module-anwenden', 'module-auto', 'sicherung', 'sicherung-anwenden', 'uebersetzung-lokal'):
            with self.subTest(n):
                self.assertIn('[Unit]\n#', text := (VORLAGEN / f'praxisherz-{n}.service').read_text())
                self.assertIn('\nRefuseManualStop=yes\n', text.split('[Service]')[0])
                self.assertRegex(f'praxisherz-{n}.service', ausnahme)
        for n in ('core-php', 'telefon-php', 'telefon-asterisk', 'dokumente-verarbeiten', 'ki'):      # diese sollen neue Bibliotheken bekommen
            self.assertNotRegex(f'praxisherz-{n}.service', ausnahme)

    def test_samba_nur_drucker(self):
        text = (VORLAGEN / 'smb.conf').read_text()
        self.assertEqual(re.findall(r'^\[(\w+)\]', text, re.M), ['global'])
        self.assertIn('load printers = no', text)
        self.assertTrue(text.rstrip().endswith('include = /etc/samba/praxisherz-drucker.conf'))
        self.assertIn('server min protocol = SMB2', text)   # Scanner können oft kein SMB 3
        self.assertNotIn('SMB1', text)
        self.assertNotIn('NT1', text)
        self.assertIn('disable netbios = yes', text)

    def test_cups(self):
        text = (VORLAGEN / 'cupsd.conf').read_text()
        self.assertIn('WebInterface No', text)
        self.assertIn('Browsing No', text)
        admin = text.split('<Location /admin>', 1)[1].split('</Location>', 1)[0]
        self.assertIn('Allow localhost', admin)
        self.assertNotIn('Allow all', admin)
        # Verwaltung der Drucker nur für @SYSTEM; Abfragen und Drucken für alle (sonst sehen Module ihre Drucker nicht).
        policy = text.split('<Policy default>', 1)[1]
        self.assertRegex(policy, r'<Limit CUPS-Add-Modify-Printer[^>]*>\s*AuthType Default\s*Require user @SYSTEM')
        # Fremde Aufträge bricht niemand ab; Titel und Absender bleiben verborgen, fertige Aufträge vergisst der Druckserver nach einer Minute
        self.assertRegex(policy, r'<Limit [^>]*\bCancel-Job\b[^>]*>\s*Require user @OWNER @SYSTEM')
        self.assertIn('JobPrivateValues default', policy)
        self.assertRegex(text, r'(?m)^PreserveJobHistory 60$')
        self.assertIn('PreserveJobFiles No', text)
        self.assertRegex(policy, r'<Limit All>\s*Order deny,allow\s*</Limit>')

    def test_lizenzschluessel_ist_eingecheckt(self):
        # *.pem steht in .gitignore; ohne Ausnahme käme der öffentliche Schlüssel des Lizenzservers nie ins Release und die Lizenzprüfung bliebe aus.
        import subprocess
        keys = sorted((ROOT / 'installer' / 'lizenz' / 'keys').glob('*.pub.pem'))
        self.assertTrue(keys, 'kein Schlüssel des Lizenzservers')
        if (ROOT / '.git').exists():
            listed = subprocess.run(['git', 'ls-files', 'installer/lizenz'], cwd=ROOT, capture_output=True, text=True).stdout.split()
            for k in keys:
                self.assertIn(str(k.relative_to(ROOT)), listed)
        for k in keys:
            self.assertEqual(subprocess.run(['openssl', 'pkey', '-pubin', '-in', str(k), '-noout'], capture_output=True).returncode, 0, k.name)
        self.assertIn('lizenz.praxisherz.de', (ROOT / 'installer' / 'lizenz' / 'server.json').read_text())
        text = (VORLAGEN / 'php-fpm-core.conf').read_text()
        self.assertIn('/var/lib/praxisherz/lizenz/', text)

    def test_lizenztext_ueberall_gleich(self):
        # Die Lizenz liegt im Repository, im Update-Archiv der Basis und in den Archiven der Module mit übernommenem Code vor und muss überall dieselbe sein.
        text = (ROOT / 'LICENSE').read_text(encoding='utf-8')
        for p in ('core/LICENSE', 'modules/kasse/LICENSE', 'modules/telefon/LICENSE', 'modules/terminzettel/LICENSE', 'modules/doku/LICENSE'):
            self.assertEqual((ROOT / p).read_text(encoding='utf-8'), text, p)
        self.assertTrue(text.startswith('MIT License\n'))
        for teil in ('Copyright (c) 2026 Dr. Simon Hauck', 'Copyright (c) 2026 Dr. Thomas Kienzle', 'Permission is hereby granted, free of charge', 'WITHOUT WARRANTY OF ANY KIND'):
            self.assertIn(teil, text)
        fremd = (ROOT / 'THIRD_PARTY_NOTICES.md').read_text(encoding='utf-8')
        for p in ('core', 'modules/kasse', 'modules/telefon', 'modules/terminzettel', 'modules/doku'):
            self.assertEqual((ROOT / p / 'THIRD_PARTY_NOTICES.md').read_text(encoding='utf-8'), fremd, p)
        for teil in ('PHPMailer', 'JsSIP', 'The Ebitengine Authors', 'kienzlefon', 'nicht unter der MIT-Lizenz', 'pakete/kv', 'Zusatzinhalte'):
            self.assertIn(teil, fremd)
        for pfad in re.findall(r'`((?:core|modules|briefkasten)/[^`]+)`', fremd):
            self.assertTrue((ROOT / pfad).exists(), pfad)
        self.assertTrue((ROOT / 'modules/telefon/kienzlefon/LICENSE').read_text(encoding='utf-8').startswith('MIT License'), 'Kienzlefon bleibt MIT')

    def test_php_darf_gdt_ergebnisse_uebernehmen(self):
        # Die Basis gibt GDT-Ergebnisse der Module an den Agent und löscht die Datei dabei; ohne Schreibrecht blieb sie still liegen (Basis beta.339).
        unit = (VORLAGEN / 'praxisherz-core-php.service').read_text()
        rw = re.search(r'^ReadWritePaths=(.*)$', unit, re.M).group(1).split()
        self.assertIn('-/var/spool/praxisherz/arbeitsplatz', rw)
        conf = (VORLAGEN / 'php-fpm-core.conf').read_text()
        self.assertIn('/var/spool/praxisherz/arbeitsplatz/', conf)

    def test_recall_dienst_darf_an_die_module_melden(self):
        # Der Dienst räumt auch Hausbesuche und „Für den nächsten Kontakt“ auf und schreibt danach deren Stand an die Module
        rw = re.search(r'^ReadWritePaths=(.*)$', (VORLAGEN / 'praxisherz-recall.service').read_text(), re.M).group(1).split()
        for m in ('tasks', 'telefon', 'dokumente'):
            self.assertIn(f'-/var/spool/praxisherz/arbeitsplatz/{m}', rw)

    def test_php_darf_status_lesen(self):
        text = (VORLAGEN / 'php-fpm-core.conf').read_text()
        basedir = re.search(r'^php_admin_value\[open_basedir\] = (.*)$', text, re.M).group(1).split(':')
        for d in ('/var/lib/praxisherz/firewall/', '/var/lib/praxisherz/update/', '/var/lib/praxisherz/verbindungen/', '/var/lib/praxisherz/sicherung/',
                  '/var/lib/praxisherz/ueberblick/', '/usr/bin/qrencode', '/etc/praxisherz/ca/ca.crt', '/etc/praxisherz/ca/server.crt'):
            self.assertIn(d, basedir)
        for unit in ('firewall', 'update', 'verbindungen', 'sicherung'):
            self.assertIn(f'/etc/systemd/system/praxisherz-{unit}.path', basedir)
        # Jede Einheit, nach der eine Seite sieht: sonst hält sie den Dienst für nicht eingerichtet.
        for f in (ROOT / 'core' / 'php').glob('*.php'):
            for einheit in re.findall(r"static string \$\w+ = '(/etc/systemd/system/[^']+)'", f.read_text(encoding='utf-8')):
                self.assertIn(einheit, basedir, f.name)
        self.assertFalse([e for e in basedir if not e.endswith('/') and not Path(e).name], 'Vorsilben gelten in PHP nicht')

    def test_notruf_stand(self):
        # Die Basis schreibt den Stand des Notfallrufs, nginx liest ihn: derselbe Ordner an allen Stellen, auch nach einem Neustart (/run ist flüchtig).
        ordner = re.search(r"^NOTRUF_ORDNER = '([^']+)'", (ROOT / 'core/lib/praxisherz/nginx.py').read_text(), re.M).group(1)
        php = re.search(r"public static string \$ordner = '([^']+)'", (ROOT / 'core/php/Notruf.php').read_text()).group(1)
        self.assertEqual(php, ordner)
        self.assertIn(f':{php}/:', (VORLAGEN / 'php-fpm-core.conf').read_text())
        self.assertIn(f'd {php} 0755 ph-core www-data -', (VORLAGEN / 'tmpfiles-praxisherz.conf').read_text())
        self.assertIn(f'-m 0755 -o ph-core -g www-data {php}\n', (ROOT / 'installer/install.sh').read_text())
        self.assertRegex((VORLAGEN / 'praxisherz-core-php.service').read_text(), r'ReadWritePaths=.*/run/praxisherz/core ')

    def test_php_darf_serverwerte_lesen(self):
        # Ohne diese Einträge sieht die Startseite keine Werte für Prozessor, Arbeitsspeicher, Festplatte (open_basedir).
        text = (VORLAGEN / 'php-fpm-core.conf').read_text()
        basedir = re.search(r'^php_admin_value\[open_basedir\] = (.*)$', text, re.M).group(1).split(':')
        for e in ('/proc/meminfo', '/proc/loadavg', '/proc/cpuinfo', '/proc/uptime', '/sys/class/thermal/', '/sys/class/hwmon/', '/sys/devices/'):
            self.assertIn(e, basedir)
        # Der Standardordner für die Plattenmessung liegt innerhalb einer erlaubten Angabe.
        php = (ROOT / 'core' / 'php' / 'SystemStatus.php').read_text()
        ordner = re.search(r"private string \$dir = '([^']+)'", php).group(1).rstrip('/') + '/'
        self.assertTrue(any(ordner.startswith(e) for e in basedir if e.endswith('/')), ordner)

    def test_autoinstall(self):
        text = (ROOT / 'installer' / 'autoinstall.yaml').read_text()
        self.assertTrue(text.startswith('#cloud-config\n'))
        self.assertIn('installer/install.sh --name <SERVERNAME>', text)
        self.assertIn('id: ubuntu-server\n', text)
        try:
            import yaml
        except ImportError:
            self.skipTest('PyYAML fehlt')
        data = yaml.safe_load(text)
        self.assertEqual(data['autoinstall']['version'], 1)
        self.assertEqual(data['autoinstall']['timezone'], 'Europe/Berlin')

    def test_release_schluessel(self):
        import subprocess
        readme = (ROOT / 'README.md').read_text()
        keys = sorted((ROOT / 'installer' / 'release-keys').glob('*.pem'))
        self.assertEqual([k.name for k in keys], ['praxisherz-release-2027.pub.pem', 'praxisherz-reserve-2027.pub.pem'])
        for k in keys:
            text = k.read_text()
            self.assertNotIn('PRIVATE', text, f'{k.name}: privater Schlüssel im Repository')
            der = subprocess.run(['openssl', 'pkey', '-pubin', '-in', str(k), '-outform', 'DER'], capture_output=True, check=True).stdout
            import hashlib
            self.assertIn(hashlib.sha256(der).hexdigest(), readme, f'{k.name}: Fingerabdruck fehlt in README.md')

    def test_agent_programme_aus_git_klon(self):
        """Ein Git-Klon hat core/client-dist nicht: install.sh baut die Agent-Programme oder übernimmt die bisherigen (sonst Setup nur Skripte)."""
        t = (ROOT / 'installer' / 'install.sh').read_text()
        self.assertIn('STARTER_ZIEL="$tmp/client-dist"', t)
        self.assertIn('/opt/praxisherz/core/releases/*/client-dist', t)
        self.assertIn('${STARTER_ZIEL:-', (ROOT / 'scripts' / 'starter-bauen').read_text())

    def test_nie_versehentlich_zurueck(self):
        """Ein alter Klon bringt keine ältere Basis über eine neuere; gleiche und neuere Versionen, Updater und Wiederherstellen laufen weiter."""
        block = INSTALL[INSTALL.index('laufend=/opt/praxisherz'):INSTALL.index('# Läuft gerade ein Update aus dem Webinterface')]
        with tempfile.TemporaryDirectory() as d:
            datei = Path(d) / 'VERSION'
            block = block.replace('/opt/praxisherz/core/current/VERSION', str(datei))

            def lauf(neu, **gesetzt):
                werte = {k: '' for k in ('update', 'restore', 'admin_reset', 'aeltere')} | gesetzt
                skript = 'set -Eeuo pipefail\n' + ''.join(f"{k}='{w}'\n" for k, w in werte.items()) + f"version='{neu}'\nsrc='{ROOT / 'core'}'\n" + block + '\necho weiter\n'
                r = subprocess.run(['bash', '-c', skript], capture_output=True, text=True, env={'PATH': os.environ['PATH']})
                self.assertEqual(r.returncode == 0, 'weiter' in r.stdout, r.stderr)
                return r.returncode == 0
            self.assertTrue(lauf('0.22.0-beta.9'))                       # neuer Server
            datei.write_text('0.22.0-beta.517\n')
            for neu, geht in (('0.22.0-beta.99', False), ('0.21.4', False), ('0.22.0-beta.517', True), ('0.22.0-beta.1000', True), ('0.22.0', True)):
                self.assertEqual(lauf(neu), geht, neu)
            for schalter in ('update', 'restore', 'admin_reset', 'aeltere'):
                self.assertTrue(lauf('0.21.4', **{schalter: '1'}), schalter)
            datei.write_text('kaputt')
            self.assertTrue(lauf('0.21.4'))

    def test_keine_echten_adressen(self):
        for f in [ROOT / 'installer' / 'autoinstall.yaml', *VORLAGEN.iterdir()]:
            for ip in re.findall(r'\b(\d{1,3}(?:\.\d{1,3}){3})\b', f.read_text()):
                self.assertTrue(ip.startswith(('192.0.2.', '127.', '0.0.0.0')), f'{f.name}: {ip}')


if __name__ == '__main__':
    unittest.main()
