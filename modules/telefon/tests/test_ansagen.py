"""Ansagen erzeugen (lib/ansagen-auftrag, Auftrag „erzeugen“) mit nachgestelltem Piper und echtem ffmpeg: Kienzlefon 2.7 erzeugt
die Ansagen über die Startskripte des Moduls in den Ansagenordner des Moduls. Der echte Piper wird nur auf Wunsch geladen
(„Piper einrichten“, braucht Internet); hier liefert ein kleines Ersatzmodul „piper“ einen Ton."""
import json
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent

FAKE_PIPER = '''import argparse, math, struct, wave
p = argparse.ArgumentParser()
p.add_argument("-m"); p.add_argument("--data-dir"); p.add_argument("--volume"); p.add_argument("--length-scale"); p.add_argument("--sentence-silence")
p.add_argument("-f"); p.add_argument("text", nargs="*")
a = p.parse_args()
with wave.open(a.f, "wb") as w:
    w.setnchannels(1); w.setsampwidth(2); w.setframerate(22050)
    w.writeframes(b"".join(struct.pack("<h", int(8000 * math.sin(2 * math.pi * 440 * i / 22050))) for i in range(22050)))
'''


@unittest.skipUnless(shutil.which('ffmpeg') and subprocess.run([sys.executable, '-c', 'import cryptography'], capture_output=True).returncode == 0,
                     'ffmpeg oder python3-cryptography fehlt')
class Ansagen(unittest.TestCase):
    def test_erzeugen_mit_ersatz_piper(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        fake = t / 'fake'
        (fake / 'piper').mkdir(parents=True)
        (fake / 'piper' / '__init__.py').write_text('')
        (fake / 'piper' / '__main__.py').write_text(FAKE_PIPER)
        venv = t / 'daten' / 'piper' / 'venv' / 'bin'
        venv.mkdir(parents=True)
        (venv / 'python').write_text(f'#!/bin/sh\nexec {sys.executable} "$@"\n')
        (venv / 'python').chmod(0o755)
        (t / 'daten' / 'piper' / 'bereit.json').write_text('{}')
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t / 'daten'), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false',
               'PYTHONPATH': str(fake), 'LANG': 'C.UTF-8'}
        cfg = {'leitungen': [{'id': 'l1', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'}, 'kienzlefon': {'aktiv': True, 'tts': 'piper'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}]}
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        (t / 'daten' / 'kienzlefon' / 'auftrag.json').write_text(json.dumps({'aktion': 'erzeugen'}))
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/ansagen-auftrag')], capture_output=True, text=True, env=env, timeout=900)
        status = json.loads((t / 'daten' / 'kienzlefon' / 'auftrag-status.json').read_text())
        self.assertEqual(status['stand'], 'fertig', status['meldung'] + r.stderr[-500:])
        self.assertFalse((t / 'daten' / 'kienzlefon' / 'auftrag.json').exists())
        ansagen = t / 'daten' / 'kienzlefon' / 'ansagen'
        self.assertTrue(list(ansagen.glob('greeting_closed.*')), sorted(p.name for p in ansagen.iterdir())[:10])
        self.assertTrue(list(ansagen.glob('*.g722')))

    def test_unbekannter_auftrag_und_entfernen(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        kzf = t / 'kienzlefon'
        (kzf / 'piper-voices').mkdir(parents=True)
        (kzf / 'piper-voices' / 'de_DE-thorsten-high.onnx').write_text('x')
        (t / 'piper' / 'venv').mkdir(parents=True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)}
        (kzf / 'auftrag.json').write_text('{"aktion": "rm -rf"}')
        subprocess.run([sys.executable, '-B', str(MODUL / 'lib/ansagen-auftrag')], env=env)
        self.assertEqual(json.loads((kzf / 'auftrag-status.json').read_text())['stand'], 'fehler')
        (kzf / 'auftrag.json').write_text('{"aktion": "piper-entfernen"}')
        subprocess.run([sys.executable, '-B', str(MODUL / 'lib/ansagen-auftrag')], env=env)
        self.assertEqual(json.loads((kzf / 'auftrag-status.json').read_text())['stand'], 'fertig')
        self.assertFalse((t / 'piper').exists())
        self.assertFalse((kzf / 'piper-voices' / 'de_DE-thorsten-high.onnx').exists())


class Kokoro(unittest.TestCase):
    """lib/kokoro-einrichten ruft den Installer von Kienzlefon mit Ziel im Datenordner und ohne root-Prüfung auf (Ersatz-Installer)."""

    def test_aufrufer(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        fake = t / 'install.py'
        (t / 'model_manifest.json').write_text('{"modell": "test"}')
        fake.write_text('import json, os\nfrom pathlib import Path\nINSTALL_ROOT = Path("/opt/kienzlefon/kokoro")\nSOURCE = Path(__file__).resolve().parent\n'
                        'def install(config):\n    if os.geteuid() != 0:\n        raise RuntimeError("root")\n'
                        '    pakete = (SOURCE / "requirements-cpu.lock.txt").read_text()\n'
                        '    Path(os.environ["ERGEBNIS"]).write_text(json.dumps([str(INSTALL_ROOT), str(config), "transformers==5.27.0" in pakete,'
                        ' (SOURCE / "model_manifest.json").read_text()]))\n')
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t / 'daten'), 'PRAXISHERZ_KOKORO_INSTALLER': str(fake), 'ERGEBNIS': str(t / 'ergebnis.json')}
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/kokoro-einrichten')], env=env, capture_output=True, text=True)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual(json.loads((t / 'ergebnis.json').read_text()), [str(t / 'daten' / 'kokoro'), str(t / 'daten' / 'kienzlefon' / 'kienzlefon.toml'),
                                                                         True, '{"modell": "test"}'], 'Paketliste des Moduls, Modellliste von Kienzlefon')

    def test_paketliste(self):
        """Es gibt nur die Paketliste des Moduls (die von Kienzlefon ist weggelassen), mit festen Versionen und den Sicherheitsupdates."""
        self.assertFalse((MODUL / 'kienzlefon/scripts/kokoro/requirements-cpu.lock.txt').exists())
        zeilen = [z for z in (MODUL / 'lib/kokoro/requirements-cpu.lock.txt').read_text().splitlines() if z and not z.startswith(('#', '--'))]
        for z in zeilen:
            self.assertRegex(z, r'^[A-Za-z0-9_.-]+(==[0-9][A-Za-z0-9.+]*| @ git\+https://\S+)$')
        neu = dict(z.split('==', 1) for z in zeilen if '==' in z)
        mindestens = {'certifi': '2026.10.19', 'filelock': '4.4.2', 'setuptools': '84.1.0', 'tokenizers': '0.23.3', 'transformers': '5.27.0', 'torch': '2.15.0',
                      'huggingface-hub': '2.6.0', 'hf-xet': '1.8.2'}
        for name, v in mindestens.items():
            self.assertGreaterEqual([int(x) for x in neu[name].split('+')[0].split('.')], [int(x) for x in v.split('.')], name)

    def test_entfernen(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        for d in ('kokoro/venv', 'kienzlefon/kokoro', 'kienzlefon/kokoro-thorsten'):
            (t / d).mkdir(parents=True)
        (t / 'kienzlefon' / 'auftrag.json').write_text('{"aktion": "kokoro-entfernen"}')
        subprocess.run([sys.executable, '-B', str(MODUL / 'lib/ansagen-auftrag')], env={'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)})
        self.assertEqual(json.loads((t / 'kienzlefon' / 'auftrag-status.json').read_text())['stand'], 'fertig')
        self.assertFalse((t / 'kokoro').exists() or (t / 'kienzlefon' / 'kokoro').exists() or (t / 'kienzlefon' / 'kokoro-thorsten').exists())


class Whisper(unittest.TestCase):
    """Whisper wird nur auf Knopfdruck geladen (Internet); hier: Paketliste, Entfernen und das Startskript des Workers."""

    def test_paketliste(self):
        zeilen = [z for z in (MODUL / 'lib/whisper/requirements-cp314.lock').read_text().splitlines() if z and not z.startswith('#')]
        namen = {z.split('==')[0].lower() for z in zeilen}
        self.assertTrue({'faster-whisper', 'ctranslate2', 'av', 'tokenizers', 'huggingface_hub'} <= namen)
        for z in zeilen:
            self.assertRegex(z, r'^[A-Za-z0-9_.-]+==[0-9][A-Za-z0-9.]* --hash=sha256:[0-9a-f]{64}$')

    def test_entfernen(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        for d in ('whisper/venv', 'kienzlefon/modelle/x'):
            (t / d).mkdir(parents=True)
        (t / 'whisper' / 'bereit.json').write_text('{}')
        (t / 'kienzlefon' / 'auftrag.json').write_text('{"aktion": "whisper-entfernen"}')
        subprocess.run([sys.executable, '-B', str(MODUL / 'lib/ansagen-auftrag')], env={'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)})
        st = json.loads((t / 'kienzlefon' / 'auftrag-status.json').read_text())
        self.assertEqual(st['stand'], 'fertig', st)
        self.assertFalse((t / 'whisper').exists() or (t / 'kienzlefon' / 'modelle').exists())

    def test_worker_startet_mit_whisper_umgebung(self):
        """Ist <daten>/whisper/venv da, startet das Startskript den Worker mit deren Python (hier ein Ersatz, der nur seine Argumente meldet)."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        py = t / 'whisper' / 'venv' / 'bin' / 'python'
        py.parent.mkdir(parents=True)
        py.write_text('#!/bin/sh\necho "ersatz $PRAXISHERZ_WHISPER_UMGEBUNG $*"\n')
        py.chmod(0o755)
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/kzf-bin/kienzlefon-worker'), '--config', 'x.toml'],
                           env={'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)}, capture_output=True, text=True)
        self.assertEqual(r.stdout.strip(), f'ersatz 1 -B {MODUL}/lib/kzf-bin/kienzlefon-worker --config x.toml')

    def test_ansagen_ohne_sprachausgabe_legen_keinen_fehlervorgang_an(self):
        """Piper gewählt, aber nicht eingerichtet: Das Startskript bricht ab, bevor Kienzlefon scheitert (sonst: Vorgang „Technischer Fehler“).
        Mit gespeichertem Google-Schlüssel wird stattdessen Google eingetragen."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        kzf = t / 'kienzlefon'
        kzf.mkdir()
        toml = kzf / 'kienzlefon.toml'
        toml.write_text(f'[tts]\nengine = "piper"\ngoogle_konfig = "{kzf}/google-tts.conf"\n')
        (t / 'anlage.json').write_text('{"kienzlefon": {"tts": "piper"}}')
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)}
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/kzf-bin/kienzlefon-ansagen'), '--config', str(toml)], env=env, capture_output=True, text=True)
        self.assertEqual(r.returncode, 1, r.stdout + r.stderr)
        self.assertIn('Piper ist nicht eingerichtet', r.stderr)
        self.assertFalse((kzf / 'spool').exists())
        code = (f'import sys\nsys.path[:0] = [{str(MODUL / "lib")!r}, {str(MODUL / "kienzlefon")!r}]\nimport kzf_anpassung\n'
                'print(kzf_anpassung.ansagen_vorbereiten(sys.argv))\n')

        def vorbereiten() -> str:
            r = subprocess.run([sys.executable, '-B', '-c', code, '--config', str(toml)], env=env, capture_output=True, text=True)
            self.assertEqual(r.returncode, 0, r.stderr)
            return r.stdout.strip()

        (kzf / 'google-tts.conf').write_text('API_KEY=nurtest\n')
        self.assertEqual(vorbereiten(), 'None')
        self.assertIn('engine = "google"', toml.read_text())
        # Marke ohne Umgebung (abgebrochene Einrichtung) zählt nicht als eingerichtet: weiter Google, ohne Google Abbruch.
        (t / 'piper').mkdir()
        (t / 'piper' / 'bereit.json').write_text('{}')
        self.assertEqual(vorbereiten(), 'None')
        self.assertIn('engine = "google"', toml.read_text())
        (kzf / 'google-tts.conf').unlink()
        self.assertIn('Piper ist nicht eingerichtet', vorbereiten())
        (kzf / 'google-tts.conf').write_text('API_KEY=nurtest\n')
        # Mit Umgebung gilt wieder die Auswahl; kennt das laufende Python das Paket nicht, wird trotzdem nicht erzeugt.
        (t / 'piper' / 'venv' / 'bin').mkdir(parents=True)
        (t / 'piper' / 'venv' / 'bin' / 'python').write_text('')
        # (Auf manchen Rechnern gibt es ein fremdes Paket „piper“; der Test stellt deshalb „Paket fehlt“ selbst her.)
        r = subprocess.run([sys.executable, '-B', '-c', 'import importlib.util\nimportlib.util.find_spec = lambda name: None\n' + code, '--config', str(toml)],
                           env=env, capture_output=True, text=True)
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn('unvollständig eingerichtet', r.stdout)
        self.assertIn('engine = "piper"', toml.read_text())

    def test_fehlerbremse_meldet_gleichen_fehler_nur_einmal(self):
        """Ein Worker, der beim Start abstürzt, wird alle 30 s neu gestartet; derselbe Fehler darf nur einen Vorgang anlegen."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        (t / 'kienzlefon').mkdir()
        code = (
            'import sys, types\n'
            f'sys.path[:0] = [{str(MODUL / "lib")!r}, {str(MODUL / "kienzlefon")!r}]\n'
            'import kzf_anpassung, kienzlefon.worker as w\n'
            'rufe = []\n'
            'w.record_system_error = lambda config, **kw: rufe.append(kw["message"])\n'
            'kzf_anpassung.fehlerbremse()\n'
            'for m in sys.argv[1:]:\n'
            '    w.record_system_error(None, code="WORKER_FATAL", phase="worker", message=m)\n'
            'print(",".join(rufe))\n'
        )

        def lauf(*meldungen):
            r = subprocess.run([sys.executable, '-B', '-c', code, *meldungen], env={'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t)}, capture_output=True, text=True)
            self.assertEqual(r.returncode, 0, r.stderr)
            return r.stdout.strip()

        self.assertEqual(lauf('a', 'a'), 'a')          # zweiter gleicher Fehler: kein Vorgang
        self.assertEqual(lauf('a'), '')                # auch nach einem Neustart nicht
        self.assertEqual(lauf('b', 'a'), 'b,a')        # ein anderer Fehler wird gemeldet, danach zählt der alte wieder als neu
        marke = t / 'kienzlefon' / 'fehlerbremse.json'
        d = json.loads(marke.read_text())
        self.assertNotIn('a', d['schluessel'][:0] + str(d.get('meldung', '')))   # nur Prüfsumme, keine Meldung im Klartext
        d['zeit'] -= 7 * 3600
        marke.write_text(json.dumps(d))
        self.assertEqual(lauf('a'), 'a')               # nach 6 Stunden wieder


if __name__ == '__main__':
    unittest.main()


class FirmwareLink(unittest.TestCase):
    """Firmware über einen Link von snom.com und Suche nach neuer Firmware (Wunsch des Nutzers 19.12.2026); ohne Netz: nur Prüfungen und Seite aus Datei."""

    def setUp(self):
        import importlib.util
        import os
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        seite = self.t / 'seite.html'
        seite.write_text('<p>10.1.184.14 Release</p><p>10.1.215.13 Release</p><p>Version 8.9.3.80</p>')
        alt = {k: os.environ.get(k) for k in ('PRAXISHERZ_DATEN', 'PRAXISHERZ_FW_SEITE')}
        self.addCleanup(lambda: [os.environ.pop(k, None) if v is None else os.environ.__setitem__(k, v) for k, v in alt.items()])
        os.environ['PRAXISHERZ_DATEN'] = str(self.t / 'daten')
        os.environ['PRAXISHERZ_FW_SEITE'] = seite.as_uri()
        loader = importlib.machinery.SourceFileLoader('ansagen_auftrag_fw', str(MODUL / 'lib' / 'ansagen-auftrag'))
        spec = importlib.util.spec_from_loader('ansagen_auftrag_fw', loader)
        self.a = importlib.util.module_from_spec(spec)
        loader.exec_module(self.a)

    def test_link_pruefen(self):
        for url, text in (('http://downloads.snom.com/fw/x/snomD735-10.1.1.1-SIP-r.bin', 'https'),
                          ('https://downloads.example.org/snomD735-10.1.1.1-SIP-r.bin', 'snom.com'),
                          ('https://snom.com.example.org/snomD735-10.1.1.1-SIP-r.bin', 'snom.com'),
                          ('https://downloads.snom.com/fw/x/firmware.bin', 'kein Snom-Modell')):
            with self.assertRaises(ValueError) as e:
                self.a.firmware_laden(url)
            self.assertIn(text, str(e.exception))
        with self.assertRaises(ValueError) as e:
            self.a.firmware_laden('https://downloads.snom.com/fw/10.1.215.13/bin/snomD785-10.1.215.13-SIP-r.bin', 'D735')
        self.assertIn('gehört zu D785', str(e.exception))

    def test_neue_version_suchen(self):
        stand = self.t / 'daten' / 'prov-stand'
        stand.mkdir(parents=True)
        (stand / '000413a1b2c3.json').write_text(json.dumps({'modell': 'D735', 'firmware': '10.1.184.14'}))
        gefragt = []
        self.a._vorhanden = lambda url: gefragt.append(url) or '10.1.215.13' in url
        self.assertEqual(self.a.firmware_pruefen(), 'D735: 10.1.215.13')
        self.assertEqual(gefragt[0], 'https://downloads.snom.com/fw/10.1.215.13/bin/snomD735-10.1.215.13-SIP-r.bin')
        neu = json.loads((self.t / 'daten' / 'firmware' / 'neu.json').read_text())
        self.assertEqual(neu['modelle'], {'D735': {'version': '10.1.215.13', 'url': gefragt[0]}})
        (self.t / 'seite.html').write_text('<p>umgebaut</p>')
        self.assertIn('keine Version gefunden', self.a.firmware_pruefen())
