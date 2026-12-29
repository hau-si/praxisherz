"""Auskunft der Module für „Einrichtung → Übersichten“: jedes Modul liefert sie mit leerem Datenordner, und die Basis nimmt jede Zeile an."""
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz.ueberblick import check_auskunft, check_output  # noqa: E402

PFADE = {'kasse': 'PraxisherzKasse', 'telefon': 'PraxisherzTelefon', 'dokumente': 'PraxisherzDokumente', 'personal': 'PraxisherzPersonal',
         'signatur': 'PraxisherzSignatur', 'homepage': 'PraxisherzHomepage', 'kalender': 'PraxisherzKalender', 'auswertung': 'PraxisherzAuswertung',
         'fragebogen': 'PraxisherzFragebogen', 'sono': 'PraxisherzSono', 'tasks': 'PraxisherzTasks', 'qm': 'PraxisherzQm', 'terminzettel': 'PraxisherzTerminzettel',
         'doku': 'PraxisherzDoku'}


def konstante(datei: str, name: str) -> int:
    m = re.search(rf'^{name} = ([0-9* ]+)', (ROOT / datei).read_text(), re.M)
    aus = 1
    for z in m.group(1).split('*'):
        aus *= int(z)
    return aus


@unittest.skipUnless(shutil.which('php'), 'php fehlt')
class Auskunft(unittest.TestCase):
    def auskunft(self, mid: str, config: str = '', ki: list | None = None, dateien: dict | None = None, vorher: str = '') -> dict:
        d = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, d)
        for name, inhalt in (dateien or {}).items():
            (Path(d) / name).write_text(json.dumps(inhalt))
        (Path(d) / f'{mid}.json').write_text(json.dumps({'ki': {'anbieter': ki or []}}))   # Verbindungen der Basis, erfunden
        arg = ''
        if mid == 'kasse':
            arg = "new PraxisherzKasse\\Config(" \
                "PraxisherzKasse\\Config::parse(str_replace('WIRD_BEI_DER_EINRICHTUNG_ERSETZT', str_repeat('a1', 32), " \
                "file_get_contents('modules/kasse/config/praxisherz-kasse.example.toml')) . getenv('KONFIG_ZUSATZ')))"
        # Modulhilfe mit eigenem Verbindungsordner, damit Anbieter nachgestellt werden können (tf_test_modul bzw. dk_test_modul)
        vor = 'require getenv("PRAXISHERZ_SUITE_HILFE"); $GLOBALS["tf_test_modul"] = $GLOBALS["dk_test_modul"] = ' \
            f'new PraxisherzModul("{mid}", ["x" => "1"], getenv("PRAXISHERZ_DATEN")); ' if ki else ''
        code = f"{vor}require 'modules/{mid}/src/bootstrap.php'; {vorher}echo json_encode(['auskunft' => {PFADE[mid]}\\Auskunft::sammeln({arg})]);"
        r = subprocess.run(['php', '-r', code], cwd=ROOT, capture_output=True, text=True, timeout=60,
                           env={**os.environ, 'PRAXISHERZ_DATEN': d, 'KONFIG_ZUSATZ': config, 'PRAXISHERZ_SUITE_HILFE': str(ROOT / 'core/php/modul/Praxisherz.php')})
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        return json.loads(r.stdout)

    def test_alle_module(self):
        for ordner in sorted((ROOT / 'modules').iterdir()):
            if ordner.name == 'beispiel' or not (ordner / 'module.toml').is_file():
                continue
            with self.subTest(ordner.name):
                self.assertIn(ordner.name, PFADE, 'neues Modul: src/Auskunft.php anlegen und hier eintragen')
                roh = self.auskunft(ordner.name)
                pfad = re.search(r'^path = "(/[^"]*)"', (ordner / 'module.toml').read_text(), re.M).group(1)
                gut = check_auskunft(json.dumps(roh), pfad)
                for art in ('fristen', 'ki', 'mails'):
                    self.assertEqual(len(gut[art]), len(roh['auskunft'][art]), art)
                    for a, b in zip(gut[art], roh['auskunft'][art], strict=True):
                        self.assertEqual({k: a[k] for k in b}, b, 'Zeile wird von der Basis verändert (Länge, Link)')
                self.assertTrue(gut['fristen'], 'keine Löschfristen genannt')

    def test_ueberblick_aller_module(self):
        """Der echte Haken setup-overview ohne jede Einrichtung (keine KI, kein T2med): Punkte, Links und Auskunft kommen unverändert in der Basis an."""
        for ordner in sorted((ROOT / 'modules').iterdir()):
            if ordner.name == 'beispiel' or not (ordner / 'bin/setup-overview').is_file():
                continue
            with self.subTest(ordner.name):
                d = tempfile.mkdtemp()
                self.addCleanup(shutil.rmtree, d)
                env = {**os.environ, 'PRAXISHERZ_DATEN': d, 'PRAXISHERZ_SUITE_HILFE': str(ROOT / 'core/php/modul/Praxisherz.php')}
                if ordner.name == 'kasse':                    # Grundwerte legt der Haken install an
                    subprocess.run([str(ordner / 'bin/praxisherz-kasse'), 'install'], capture_output=True, timeout=60, env=env, check=True)
                r = subprocess.run([str(ordner / 'bin/setup-overview')], capture_output=True, text=True, timeout=60, env=env)
                self.assertEqual(r.returncode, 0, r.stderr)
                pfad = re.search(r'^path = "(/[^"]*)"', (ordner / 'module.toml').read_text(), re.M).group(1)
                roh = json.loads(r.stdout)
                gut = check_output(r.stdout, pfad)
                self.assertEqual([p['link'] for p in gut], [p.get('link', '') for p in roh['items']], 'Link führt aus dem Modul hinaus')
                self.assertIsNotNone(check_auskunft(r.stdout, pfad))
                if ordner.name in ('telefon', 'dokumente'):
                    self.assertIn('texte', check_auskunft(r.stdout, pfad), 'bisherige Texte fehlen (einmalige Übernahme)')

    def test_telefon_werte(self):
        nach = [z['nach'] for z in self.auskunft('telefon')['auskunft']['fristen']]
        tage = [konstante('modules/telefon/lib/anlage.py', n) for n in ('ERLEDIGT_TAGE', 'TON_TAGE', 'WAHLPROTOKOLL_TAGE')]
        self.assertEqual(nach[:3], [f'{tage[0]} Tagen', f'{tage[1]} Tagen, wenn erledigt', f'{tage[2]} Tagen'])   # Aufnahmen offener Anliegen bleiben
        self.assertEqual(konstante('modules/telefon/lib/telefon-ereignisse', 'AUFBEWAHREN') // (366 * 86400), 2)
        self.assertEqual(nach[3], '2 Jahren')
        fristen = {z['was']: z['nach'] for z in self.auskunft('telefon')['auskunft']['fristen']}
        self.assertEqual(fristen['Anmeldungen der Telefone an der Anlage (Nebenstelle, Adresse)'], f"{konstante('modules/telefon/lib/anlage.py', 'ANMELDUNG_TAGE')} Tagen")
        self.assertEqual(fristen['Tagesliste der Anrufer (Rufnummern)'], '20 Uhr am nächsten Praxistag')
        self.assertEqual(fristen['Kurzer Verlauf je Patient (nur Zeit, Art, wer)'], '12 Monaten')
        self.assertEqual(fristen['Offene Anliegen, auch Rückrufliste „Hat aufgelegt“'], '')

    def test_personal_abwesend(self):
        fristen = {z['was']: z['nach'] for z in self.auskunft('personal')['auskunft']['fristen']}
        self.assertEqual(fristen['Meldung an Telefon und Dokumente, wer fehlt (nur Anmeldename)'], 'dem jeweiligen Tag')

    def test_sono_werte(self):
        nach = {z['was']: z['nach'] for z in self.auskunft('sono')['auskunft']['fristen']}
        for was, name in (('Aus dem Netzwerkordner zurückgeholte Bilder', 'GEHOLT_TAGE'), ('Nicht lesbare Dateien vom Gerät', 'FEHLER_TAGE')):
            self.assertEqual(nach[was], f"{konstante('modules/sono/lib/sonodienst.py', name)} Tagen")

    def test_kasse_buchhaltung(self):
        # Mit eingeschalteter Buchhaltung (PDF mitgeben) bleiben bezahlte Rechnungen länger liegen als im Eingang eingestellt.
        self.assertFalse(any('Buchhaltung' in z['was'] for z in self.auskunft('kasse')['auskunft']['fristen']))
        fristen = self.auskunft('kasse', '\n[buchhaltung]\ndatev = true\npdf = true\n')['auskunft']['fristen']
        self.assertIn('höchstens 100 Tagen ab der Zahlung', [z['nach'] for z in fristen])

    def test_ki_modelle(self):
        # Übersicht nennt das Modell, das wirklich benutzt wird: Empfehlung bei IONOS, sonst das des Anbieters.
        anbieter = [
            {'id': '0a0a0a0a', 'name': 'IONOS', 'art': 'ionos', 'extern': True, 'modell': 'anderes', 'modell_ton': 'anderer-ton', 'bereit': True},
            {'id': '0b0b0b0b', 'name': 'KI-Rechner', 'art': 'lokal', 'extern': False, 'modell': 'lokal-7b', 'modell_ton': 'lokal-ton', 'bereit': True},
            {'id': '0c0c0c0c', 'name': 'Extern', 'art': 'openai', 'extern': True, 'modell': 'x', 'modell_ton': '', 'bereit': False}]
        def telefon(**ki):
            return {z['aufgabe']: z for z in self.auskunft('telefon', ki=anbieter, dateien={'ki.json': ki})['auskunft']['ki']}.values()
        self.assertEqual([z['modell'] for z in telefon(zusammen='0a0a0a0a', umwandeln='0a0a0a0a', antwort='0b0b0b0b')][:3],
                         ['mistralai/Mistral-Small-24B-Instruct', 'openai/whisper-large-v3', 'lokal-7b'])
        z = list(telefon(zusammen='0b0b0b0b', umwandeln='0b0b0b0b', modell_text='eigenes-3b'))
        self.assertEqual([(x['modell'], x['an'], x['grund']) for x in z[:2]], [('eigenes-3b', True, ''), ('lokal-ton', True, '')])
        # Kurze Anliegen prüft nur der Dienst auf Dringlichkeit: aus ohne „Automatisch zusammenfassen“, sonst mit derselben KI
        dring = 'Kurze Anliegen auf Dringlichkeit prüfen (automatisch)'
        self.assertEqual([(x['an'], x['anbieter']) for x in telefon(zusammen='0b0b0b0b', automatisch='text') if x['aufgabe'] == dring], [(False, '')])
        self.assertEqual([(x['an'], x['anbieter'], x['modell'])
                          for x in telefon(zusammen='0b0b0b0b', automatisch='beides') if x['aufgabe'] == dring], [(True, 'KI-Rechner', 'lokal-7b')])
        brief = self.auskunft('dokumente', ki=anbieter, vorher="PraxisherzDokumente\\Speicher::setzen('ki', json_encode(['anbieter' => '0b0b0b0b'])); ")
        self.assertEqual(brief['auskunft']['ki'][0]['modell'], 'lokal-7b')
        # Zwei Aufgaben aus verschiedenen Gründen gesperrt: jede nennt ihren eigenen
        z = list(telefon(zusammen='0c0c0c0c', umwandeln='0d0d0d0d'))
        self.assertIn('noch nicht bestätigt', z[0]['grund'])
        self.assertIn('nicht mehr eingerichtet', z[1]['grund'])

    def test_homepage_werte(self):
        nach = [z['nach'] for z in self.auskunft('homepage')['auskunft']['fristen']]
        plugin = (ROOT / 'modules/homepage/wordpress/praxisherz-hinweise/praxisherz-hinweise.php').read_text()
        tage = [re.search(rf"define\('{n}', (\d+)\)", plugin).group(1) for n in ('PRAXISHERZ_ANFRAGE_TAGE', 'PRAXISHERZ_BEWERBUNG_TAGE')]
        self.assertEqual(nach[:2], [f'{t} Tagen' for t in tage])


if __name__ == '__main__':
    unittest.main()
