"""Die Datensicherung der Basis enthält die Datenbank der Kasse selbst: stimmige Kopie samt allem, was noch im WAL steht, ohne eigenen Haken des Moduls."""
import contextlib
import hashlib
import importlib
import os
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import tomllib
import unittest
from pathlib import Path
from unittest import mock

MODUL = Path(__file__).resolve().parents[1]
ROOT = MODUL.parents[1]
PDF = b'%PDF-1.4 erfunden '


@unittest.skipUnless(shutil.which('php'), 'php fehlt')
class Sicherung(unittest.TestCase):
    def test_datenbank_ist_in_der_sicherung(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t)
        daten, stand = t / 'data' / 'kasse', t / 'stand'
        daten.mkdir(parents=True, mode=0o700)
        stand.mkdir()
        b = tomllib.loads((MODUL / 'module.toml').read_text(encoding='utf-8'))['backup']
        self.assertNotIn('snapshot', b, 'eine zweite Kopie wäre jede Nacht doppelt geschrieben')
        self.assertFalse([p for p in b['settings'] if not p.endswith('/grundwerte.json')], 'der Export der Einstellungen enthält keine Zahlungen und Patienten')
        umgebung = {**os.environ, 'PRAXISHERZ_DATEN': str(daten), 'PRAXISHERZ_SUITE_HILFE': str(ROOT / 'core/php/modul/Praxisherz.php')}
        subprocess.run([str(MODUL / 'bin' / 'install')], check=True, capture_output=True, env=umgebung, timeout=60)
        with contextlib.closing(sqlite3.connect(daten / 'payments.sqlite', isolation_level=None)) as c:
            c.execute("INSERT INTO visits(id,context_id,patient_id,patient_name,oauth_cipher,created_at,expires_at) VALUES('v1','k','p','Max Mustermann','',1,1)")
            c.execute("INSERT INTO payments(id,visit_id,request_id,request_hash,reference,reader_id,amount_cents,services_json,payment_status,created_at)"
                      " VALUES('p1','v1','q','h','r','t',100,'[]','successful',1)")
            self.rechnung(c, daten, 'a' * 32, PDF)
            self.assertGreater((daten / 'payments.sqlite-wal').stat().st_size, 0)
            sys.path.insert(0, str(ROOT / 'core' / 'lib'))
            self.addCleanup(sys.path.remove, str(ROOT / 'core' / 'lib'))
            with mock.patch.dict(os.environ, {'PRAXISHERZ_SICHERUNG_DATA': str(t / 'data'), 'PRAXISHERZ_SICHERUNG_CHOWN': '0'}):
                s = importlib.import_module('praxisherz.sicherung')
                with mock.patch.object(s, 'DATA', t / 'data'):
                    pfade, hinweise = [p.replace('/var/lib/praxisherz', str(t / 'data')) for p in b['paths']], []
                    ersetzt = s._modul_datenbanken('kasse', pfade, b.get('exclude', []), stand, hinweise)
            tabellen = [r[0] for r in c.execute("SELECT name FROM sqlite_master WHERE type='table'")]
            with contextlib.closing(sqlite3.connect(stand / 'kasse' / 'payments.sqlite')) as k:
                self.assertEqual(k.execute('PRAGMA integrity_check').fetchone()[0], 'ok')
                self.assertEqual(k.execute('PRAGMA user_version').fetchone(), c.execute('PRAGMA user_version').fetchone())
                for n in tabellen:
                    self.assertEqual(k.execute(f'SELECT * FROM "{n}"').fetchall(), c.execute(f'SELECT * FROM "{n}"').fetchall(), n)
        self.assertEqual(hinweise, [])
        self.assertIn(str(daten / 'payments.sqlite'), ersetzt)       # statt der laufenden Datei geht die Kopie mit
        self.assertEqual([p.name for p in stand.rglob('*.sqlite')], ['payments.sqlite'], 'nur einmal')
        # Rechnungs-PDF liegen als Dateien daneben: Der Datenordner geht ohne die ersetzten Dateien mit. Nach dem Zurückspielen gehört beides zusammen.
        neu = t / 'neu'
        shutil.copytree(daten, neu, ignore=lambda o, n: [x for x in n if str(Path(o) / x) in ersetzt])
        self.assertFalse((neu / 'payments.sqlite').exists())
        shutil.copy2(stand / 'kasse' / 'payments.sqlite', neu / 'payments.sqlite')
        self.assertEqual(self.lesen(neu, 'a' * 32), PDF)
        # Zwischen der Kopie der Datenbank und den Dateien gelöscht bzw. gedruckt: keine Rechnung mit falschem Stand, keine herrenlose Datei
        os.rename(neu / 'rechnungen' / f'{"a" * 32}.pdf', neu / 'rechnungen' / f'{"b" * 32}.pdf')
        self.assertEqual(self.lesen(neu, 'a' * 32), b'')
        self.php(neu, 'RechnungPdf::aufraeumen($db);')
        self.assertEqual(list((neu / 'rechnungen').iterdir()), [])
        with contextlib.closing(sqlite3.connect(neu / 'payments.sqlite')) as k:
            self.assertEqual(k.execute('SELECT pdf FROM invoice_inbox').fetchall(), [(None,)])

    def rechnung(self, c, daten, kennung, pdf):
        """Eine Rechnung im Eingang: Prüfwert in der Datenbank, PDF als Datei."""
        (daten / 'rechnungen').mkdir(mode=0o700, exist_ok=True)
        (daten / 'rechnungen' / f'{kennung}.pdf').write_bytes(pdf)
        c.execute("INSERT INTO invoice_inbox(id,invoice_number,invoice_date,amount_cents,patient_name,patient_birthdate,received_at,pdf) VALUES(?,'1','',100,'','',1,?)",
                  (kennung, hashlib.sha256(pdf).hexdigest()))

    def php(self, daten, was):
        """Führt $was mit der Datenbank $db der Kasse aus und liefert die Ausgabe."""
        code = f'require $argv[1]; use PraxisherzKasse\\{{Database, RechnungPdf}}; $db = new Database($argv[2]); {was}'
        return subprocess.run(['php', '-r', code, '--', str(MODUL / 'src' / 'bootstrap.php'), str(daten)], check=True, capture_output=True, timeout=60).stdout

    def lesen(self, daten, kennung):
        return self.php(daten, f"echo RechnungPdf::lesen($db, '{kennung}');")

    def test_ruecksprung_bringt_datenbank_und_pdf_zusammen_zurueck(self):
        """Scheitert ein Update, bringt der Schnappschuss Einträge und PDF-Dateien zusammen zurück; der Haken lässt beides, wie es ist."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t)
        daten = t / 'data' / 'kasse'
        daten.mkdir(parents=True, mode=0o700)
        umgebung = {**os.environ, 'PRAXISHERZ_DATEN': str(daten), 'PRAXISHERZ_SUITE_HILFE': str(ROOT / 'core/php/modul/Praxisherz.php')}

        def haken():
            subprocess.run([str(MODUL / 'bin' / 'update')], check=True, capture_output=True, env=umgebung, timeout=60)

        haken()
        with contextlib.closing(sqlite3.connect(daten / 'payments.sqlite', isolation_level=None)) as c:
            alt = [(f'{i:032x}', PDF + os.urandom(80000)) for i in range(5)]
            for kennung, pdf in alt:
                self.rechnung(c, daten, kennung, pdf)
            eintraege = c.execute('SELECT id, pdf FROM invoice_inbox').fetchall()
        sys.path.insert(0, str(ROOT / 'core' / 'lib'))
        self.addCleanup(sys.path.remove, str(ROOT / 'core' / 'lib'))
        mo = importlib.import_module('praxisherz.module')
        with mock.patch.object(mo, 'DATA', t / 'data'), mock.patch.object(mo, 'STATE', t / 'state'), mock.patch.object(mo, 'OWNER', 'root'):
            snap = mo.snapshot('kasse', '1.0.0')
            haken()
            shutil.rmtree(daten / 'rechnungen')
            with contextlib.closing(sqlite3.connect(daten / 'payments.sqlite', isolation_level=None)) as c:
                c.execute('DELETE FROM invoice_inbox')
            mo.restore('kasse', snap)
            with contextlib.closing(sqlite3.connect(daten / 'payments.sqlite')) as c:
                self.assertEqual(c.execute('SELECT id, pdf FROM invoice_inbox').fetchall(), eintraege)
            haken()
            self.assertEqual(len(list((daten / 'rechnungen').glob('*.pdf'))), 5)
            for kennung, pdf in alt:
                self.assertEqual(self.lesen(daten, kennung), pdf)


if __name__ == '__main__':
    unittest.main()
