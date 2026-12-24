"""Öffnungszeiten der Basis im Sprachmenü (lib/zeiten-abgleich): Wochenzeiten in kienzlefon.toml und Sonderansagen je Schließung/Feiertag,
mit nachgestelltem Piper und echtem ffmpeg (wie test_ansagen.py). Nur erfundene Daten."""
import json
import shutil
import subprocess
import sys
import tempfile
import tomllib
import unittest
from datetime import date, timedelta
from pathlib import Path

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(HERE))
from test_ansagen import FAKE_PIPER  # noqa: E402

T = [(date.today() + timedelta(days=n)).isoformat() for n in range(40)]
ANSAGE = 'Liebe Patientinnen und Patienten, unsere Praxis ist vom 23. Dezember bis 3. Januar geschlossen.'


def paket(stand: str, ereignisse: list) -> dict:
    return {'zeiten': {'format': 1, 'stand': stand, 'praxis': 'Praxis Beispiel', 'ereignisse': ereignisse,
                       'woche': {'sprech': {'mo': ['08:00-12:00', '14:00-18:00'], 'di': ['08:00-12:00'], 'mi': [], 'do': [], 'fr': ['08:00-13:00'], 'sa': [], 'so': []},
                                 'telefon': {'mo': ['08:00-11:30'], 'di': ['08:00-12:00'], 'mi': [], 'do': [], 'fr': [], 'sa': [], 'so': []}}}}


@unittest.skipUnless(shutil.which('ffmpeg') and subprocess.run([sys.executable, '-c', 'import cryptography'], capture_output=True).returncode == 0,
                     'ffmpeg oder python3-cryptography fehlt')
class Zeiten(unittest.TestCase):
    def setUp(self):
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
        self.t = t
        self.verb = t / 'telefon.json'
        self.env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t / 'daten'), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false',
                    'PYTHONPATH': str(fake), 'LANG': 'C.UTF-8', 'PRAXISHERZ_VERBINDUNG': str(self.verb)}

    def lauf(self) -> str:
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/zeiten-abgleich')], capture_output=True, text=True, env=self.env, timeout=900)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr[-800:])
        return r.stdout.strip()

    def ansagenstand(self) -> tuple[dict, dict]:
        """Stand je Schließung, wie ihn das Modul der Basis meldet (src/Ansagenstand.php): Kennung → (stand, grund) und die Töne zum Anhören."""
        ordner = self.t / 'arbeitsplatz'
        ordner.mkdir(exist_ok=True)
        code = ('require $argv[1] . "/../../core/php/modul/Praxisherz.php"; require $argv[1] . "/src/bootstrap.php";'
                'date_default_timezone_set(trim((string)shell_exec("date +%Z")) === "UTC" ? "UTC" : "Europe/Berlin");'
                'PraxisherzTelefon\\Anlage::$data = $argv[2]; $p = json_decode(file_get_contents($argv[3]), true)["zeiten"];'
                'PraxisherzTelefon\\Ansagenstand::melden($p, $argv[4]); $t = [];'
                'foreach ($p["ereignisse"] as $e) $t[$e["id"]] = PraxisherzTelefon\\Ansagenstand::ton($p, $e["id"]); echo json_encode($t);')
        r = subprocess.run(['php', '-r', code, str(MODUL), str(self.t / 'daten'), str(self.verb), str(ordner)], capture_output=True, text=True)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        d = json.loads((ordner / 'ansagen.json').read_text())
        self.assertNotIn('geschlossen', json.dumps(d), 'keine Texte in der Meldung')
        return {k: (x['stand'], x['grund']) for k, x in d['ereignisse'].items()}, json.loads(r.stdout)

    def test_ohne_sprachmenue_und_abgleich(self):
        self.assertIn('Sprachmenü aus', self.lauf())
        cfg = {'leitungen': [{'id': 'l1', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'}, 'kienzlefon': {'aktiv': True, 'tts': 'piper'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}]}
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=self.env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        # Eine Schließung (mit Telefon), ein Feiertag (mit Telefon), eine Schließung ohne Telefon, eine vergangene
        self.verb.write_text(json.dumps(paket('a' * 32, [
            {'id': 'e1', 'art': 'urlaub', 'titel': 'Weihnachtsurlaub', 'von': T[20], 'bis': T[31], 'telefon': True, 'ansage': ANSAGE},
            {'id': 'f-neujahr-2100', 'art': 'feiertag', 'titel': 'Neujahr', 'von': T[2], 'bis': T[2], 'telefon': True, 'ansage': 'Neujahr ist geschlossen.'},
            {'id': 'e2', 'art': 'fortbildung', 'titel': 'Fortbildung', 'von': T[5], 'bis': T[5], 'telefon': False, 'ansage': 'x'},
            {'id': 'e3', 'art': 'urlaub', 'titel': 'Alt', 'von': '2000-01-01', 'bis': '2000-01-02', 'telefon': True, 'ansage': 'alt'},
        ])))
        kzf = self.t / 'daten' / 'kienzlefon'
        # Piper nicht eingerichtet: nichts versuchen (sonst legte jeder Lauf einen Vorgang „Technischer Fehler“ an), Wochenzeiten trotzdem.
        bereit = self.t / 'daten' / 'piper' / 'bereit.json'
        bereit.unlink()
        aus = self.lauf()
        self.assertIn('Piper ist nicht eingerichtet', aus)
        self.assertIn('Wochenzeiten übernommen', aus)
        self.assertEqual([d.name for d in (kzf / 'ansagen-master' / 'sonderansagen').iterdir()], [])
        self.assertEqual(list((kzf / 'spool' / 'error').glob('*')) if (kzf / 'spool' / 'error').is_dir() else [], [])
        self.assertFalse((kzf / 'zeiten-stand.json').exists())
        (self.t / 'daten' / 'anlage.json').write_text(json.dumps({'kienzlefon': {'tts': 'piper', 'aktiv': True}}))
        self.assertEqual(self.ansagenstand()[0], {'e1': ('fehlt', 'stimme'), 'f-neujahr-2100': ('fehlt', 'stimme'), 'e2': ('aus', '')}, 'ohne Stimme fehlt die Ansage')
        # Google-Schlüssel gespeichert und Piper nicht eingerichtet: Google spricht; mit Piper gilt wieder die Auswahl. (Kein Aufruf bei Google.)
        code = ('import sys, json\nfrom importlib.machinery import SourceFileLoader\n'
                f'z = SourceFileLoader("zeiten_abgleich", {str(MODUL / "lib/zeiten-abgleich")!r}).load_module()\n'
                'lade = z.anlage._kienzlefon()[2]\n'
                'print(z.sprachausgabe_abgleichen(lade(z.anlage.KZF_CONFIG), lade).tts.engine)\n')

        def wirksam() -> str:
            r = subprocess.run([sys.executable, '-B', '-c', code], capture_output=True, text=True, env={**self.env, 'PRAXISHERZ_PIPER_UMGEBUNG': '1'})
            self.assertEqual(r.returncode, 0, r.stderr[-800:])
            return r.stdout.strip()

        (self.t / 'daten' / 'anlage.json').write_text(json.dumps({'kienzlefon': {'tts': 'piper'}}))
        self.assertEqual(wirksam(), 'piper')
        (kzf / 'google-tts.conf').write_text('API_KEY=nurtest\n')
        self.assertEqual(wirksam(), 'google')
        self.assertEqual(tomllib.loads((kzf / 'kienzlefon.toml').read_text())['tts']['engine'], 'google')
        bereit.write_text('{}')
        (self.t / 'daten' / 'anlage.json').write_text(json.dumps({'kienzlefon': {'tts': 'piper', 'aktiv': True}}))
        self.assertEqual(self.ansagenstand()[0]['e1'], ('laeuft', ''), 'Stimme da: wird gesprochen, keine Störung')
        self.assertEqual(wirksam(), 'piper')
        self.assertEqual(tomllib.loads((kzf / 'kienzlefon.toml').read_text())['tts']['engine'], 'piper')
        (kzf / 'google-tts.conf').unlink()
        # Erzeugung scheitert: Fehler einmal, danach eine Stunde Pause für denselben Stand (die Verbindungsdatei löst oft aus).
        haupt = self.t / 'fake' / 'piper' / '__main__.py'
        haupt.write_text('import sys\nsys.exit("kaputt")\n')
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/zeiten-abgleich')], capture_output=True, text=True, env=self.env, timeout=900)
        self.assertEqual(r.returncode, 1, r.stdout + r.stderr)
        self.assertIn('wartet', self.lauf())
        self.assertEqual(self.ansagenstand()[0]['e1'], ('fehlt', 'fehler'))
        haupt.write_text(FAKE_PIPER)
        st = json.loads((kzf / 'zeiten-stand.json').read_text())
        st['fehler']['zeit'] -= 2 * 3600
        (kzf / 'zeiten-stand.json').write_text(json.dumps(st))
        aus = self.lauf()
        self.assertIn('2 Ansagen', aus)
        # Einfacher Ablauf (lib/kzf_einfach.py): feste Ansagen und Ansagen „geschlossen“ je Zeitabschnitt
        self.assertIn('Zeitabschnitte „geschlossen“', aus)
        einfach = kzf / 'einfach'
        for name in ('rezept_menue', 'termin_menue', 'praxis_menue', 'fach_menue', 'name', 'danke'):
            self.assertTrue((einfach / f'{name}.ulaw').is_file(), name)
        zu = json.loads((einfach / 'zu.json').read_text())
        self.assertTrue(zu['abschnitte'])
        self.assertTrue(all((einfach / 'zu' / f"{x['datei']}.ulaw").is_file() for x in zu['abschnitte']))
        stand, ton = self.ansagenstand()
        self.assertEqual(stand, {'e1': ('fertig', ''), 'f-neujahr-2100': ('fertig', ''), 'e2': ('aus', '')})
        self.assertTrue(ton['e1'].endswith('/tts.wav') and Path(ton['e1']).is_file(), 'weit vorher: die Ansage aus den Öffnungszeiten')
        self.assertIn('/einfach/zu/', ton['f-neujahr-2100'], 'in den nächsten Tagen: genau das, was der einfache Ablauf spielt')
        self.assertIsNone(ton['e2'])
        self.assertIn('wieder für Sie da', zu['abschnitte'][0]['text'] + zu['abschnitte'][-1]['text'] + ' '.join(x['text'] for x in zu['abschnitte']))
        toml = tomllib.loads((kzf / 'kienzlefon.toml').read_text())
        self.assertEqual(toml['oeffnungszeiten']['montag'], ['08:00-12:00', '14:00-18:00'])
        self.assertEqual(toml['telefonzeiten']['montag'], ['08:00-11:30'])
        self.assertEqual(toml['oeffnungszeiten']['mittwoch'], [])
        root = kzf / 'ansagen-master' / 'sonderansagen'
        metas = {d.name: json.loads((d / 'metadata.json').read_text()) for d in root.iterdir() if not d.name.startswith('.')}
        self.assertEqual(len(metas), 2, metas)
        urlaub = next(m for m in metas.values() if m['name'].startswith('Praxisherz: Weihnachtsurlaub'))
        self.assertEqual((urlaub['valid_from'], urlaub['expires_at']), (T[20] + 'T00:00:00', T[32] + 'T00:00:00'))
        self.assertTrue(urlaub['active'] and urlaub['block_phone_hours'] and urlaub['announcement'] == ANSAGE and urlaub['quelle'] == 'praxisherz-zeiten')
        feiertag = next(m for m in metas.values() if 'Neujahr' in m['name'])
        self.assertGreater(urlaub['priority'], feiertag['priority'])
        # Kienzlefon lädt die Konfiguration mit den Sonderansagen; die Ansagedatei der Sonderansage ist erzeugt
        sys.path.insert(0, str(MODUL / 'kienzlefon'))
        from kienzlefon.config import load_config
        cfg_k = load_config(kzf / 'kienzlefon.toml')
        self.assertEqual(len(cfg_k.scheduled_overrides), 2)
        self.assertTrue(list((kzf / 'ansagen').glob(f'override_{next(iter(metas))}.*')))
        self.assertEqual(self.lauf(), 'unverändert')
        # Andere Stimme gewählt (Hinweis des Nutzers 19.12.2026): Ansagen aus den Öffnungszeiten werden neu gesprochen, nicht wiederverwendet
        self.assertTrue(all(len(m['stimme']) == 16 for m in metas.values()))
        d0 = root / next(iter(metas))
        m0 = json.loads((d0 / 'metadata.json').read_text())
        (d0 / 'tts.wav').write_bytes(b'alt')
        toml_pfad = kzf / 'kienzlefon.toml'
        toml_alt = toml_pfad.read_text()
        toml_pfad.write_text(toml_alt.replace('stimme = "de_DE-thorsten-high"', 'stimme = "de_DE-thorsten-medium"', 1))
        self.assertIn('2 Ansagen', self.lauf())
        self.assertNotEqual((d0 / 'tts.wav').read_bytes(), b'alt')
        self.assertNotEqual(json.loads((d0 / 'metadata.json').read_text())['stimme'], m0['stimme'])
        toml_pfad.write_text(toml_alt)
        self.assertIn('2 Ansagen', self.lauf())
        # Andere (eigene) Sonderansage bleibt, Feiertag fällt weg
        # Kienzlefon verlangt eindeutige Prioritäten: die eigene Sonderansage liegt auf 899, die der Praxisherz-Ansage wechselt auf 898
        for d in root.iterdir():
            if not d.name.startswith('.'):
                m = json.loads((d / 'metadata.json').read_text())
                if m['priority'] == 899:
                    m['active'] = False
                    (d / 'metadata.json').write_text(json.dumps(m))
        fremd = root / ('f' * 32)
        fremd.mkdir()
        (fremd / 'tts.wav').write_bytes((root / next(iter(metas)) / 'tts.wav').read_bytes())
        (fremd / 'metadata.json').write_text(json.dumps({'name': 'Eigene', 'announcement': 'Hallo', 'active': True, 'priority': 899, 'block_phone_hours': False}))
        urlaub_neu = {'id': 'e1', 'art': 'urlaub', 'titel': 'Weihnachtsurlaub', 'von': T[20], 'bis': T[31], 'telefon': True, 'ansage': ANSAGE}
        self.verb.write_text(json.dumps(paket('b' * 32, [urlaub_neu])))
        self.assertIn('1 Ansagen', self.lauf())
        names = sorted(d.name for d in root.iterdir() if not d.name.startswith('.'))
        self.assertEqual(len(names), 2)
        self.assertIn('f' * 32, names)
        neu = json.loads((root / [n for n in names if n != 'f' * 32][0] / 'metadata.json').read_text())
        self.assertEqual(neu['priority'], 898, 'belegte Priorität ausgelassen')
        self.assertTrue(neu['active'], 'wieder eingeschaltet')
        self.assertEqual(len(load_config(kzf / 'kienzlefon.toml').scheduled_overrides), 2)
        # Ohne Paket: eigene Ansagen weg, fremde bleibt
        self.verb.write_text('{}')
        self.lauf()
        self.assertEqual(sorted(d.name for d in root.iterdir() if not d.name.startswith('.')), ['f' * 32])



class Stundenweise(unittest.TestCase):
    """Stundenweise Schließung: je Tag und Zeitraum eine Sonderansage nur in diesen Stunden (ohne Erzeugen der Ansagen)."""

    def test_gewuenscht(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        code = ('import sys, json\nfrom datetime import date\nfrom importlib.machinery import SourceFileLoader\n'
                f'z = SourceFileLoader("zeiten_abgleich", {str(MODUL / "lib/zeiten-abgleich")!r}).load_module()\n'
                'p = json.loads(sys.stdin.read())\n'
                'print(json.dumps(z.gewuenscht(p, date(2027, 1, 4), {898})))\n')
        e = {'id': 'e9', 'art': 'fortbildung', 'titel': 'Fortbildung', 'von': '2027-01-04', 'bis': '2027-01-05', 'stunden': ['12:00-18:00', 'kaputt'],
             'telefon': True, 'ansage': 'Heute ab 12 Uhr geschlossen.'}
        r = subprocess.run([sys.executable, '-B', '-c', code], input=json.dumps({'ereignisse': [e]}), capture_output=True, text=True,
                           env={'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'LANG': 'C.UTF-8', 'PRAXISHERZ_PIPER_UMGEBUNG': '1'})
        self.assertEqual(r.returncode, 0, r.stderr[-800:])
        soll = sorted(json.loads(r.stdout).values(), key=lambda m: m['valid_from'])
        self.assertEqual([(m['valid_from'], m['expires_at']) for m in soll],
                         [('2027-01-04T12:00:00', '2027-01-04T18:00:00'), ('2027-01-05T12:00:00', '2027-01-05T18:00:00')])
        self.assertTrue(all(m['block_phone_hours'] and m['quelle'] == 'praxisherz-zeiten' for m in soll))
        self.assertEqual(sorted(m['priority'] for m in soll), [897, 899], 'belegte Priorität ausgelassen, eindeutig je Ansage')

if __name__ == '__main__':
    unittest.main()
