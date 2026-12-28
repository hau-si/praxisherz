"""Beiträge im Google-Unternehmensprofil (core/lib/praxisherz/google_beitraege.py) mit nachgestellter Google-Schnittstelle (keine echten Anfragen):
Auftrag prüfen, anlegen/ändern/löschen, Zustand bei Google, Standortwechsel, Stand ohne Texte, Verteilung an anmeldende Module."""
import glob
import json
import os
import re
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import google_beitraege as gb, manifest, verbindungen as v  # noqa: E402

BASIS = 'accounts/111/locations/222'
URL = 'https://www.praxis-beispiel.example.org'


class Antwort:
    def __init__(self, daten): self.daten = daten
    def __enter__(self): return self
    def __exit__(self, *a): return False
    def read(self, n): return json.dumps(self.daten).encode()


class Google:
    """Nachgestelltes Google: hält localPosts je Standort."""

    def __init__(self):
        self.posts, self.anfragen, self.n = {}, [], 0

    def __call__(self, req, timeout=0):
        url, m = req.full_url, req.get_method()
        body = json.loads(req.data) if req.data and m in ('POST', 'PATCH') and not url.startswith(v.GOOGLE_TOKEN) else None
        self.anfragen.append((m, url, body))
        if url.startswith(v.GOOGLE_TOKEN):
            return Antwort({'access_token': 'zugriff-0000'})
        if url == v.GBP_KONTEN:
            return Antwort({'accounts': [{'name': 'accounts/111'}]})
        if '/locations?' in url:
            return Antwort({'locations': [{'name': 'locations/222', 'title': 'Praxis Dr. med. Erika Beispiel'}]})
        pfad = url[len(gb.GBP_V4):].split('?')[0]
        if m == 'GET':
            basis = pfad.rsplit('/localPosts', 1)[0]
            return Antwort({'localPosts': [p for n, p in self.posts.items() if n.startswith(basis + '/')]})
        if m == 'POST':
            self.n += 1
            p = {**body, 'name': f'{pfad}/p{self.n}', 'state': 'PROCESSING'}
            self.posts[p['name']] = p
            return Antwort(p)
        if m == 'PATCH':
            self.posts[pfad].update(body)
            return Antwort(self.posts[pfad])
        if m == 'DELETE':
            self.posts.pop(pfad, None)
            return Antwort({})
        raise AssertionError(url)


class Beitraege(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        t = Path(self.tmp.name)
        self.google = Google()
        for p in (mock.patch('urllib.request.urlopen', self.google), mock.patch.object(v, 'STATE', t / 'state'), mock.patch.object(v, 'GOOGLE_STAND', t / 'stand'),
                  mock.patch.object(v, 'GOOGLE_SPOOL', t / 'spool'), mock.patch.object(v, 'ETC', t / 'etc'), mock.patch.object(v, '_group_exists', return_value=False),
                  mock.patch.object(gb, 'module', return_value=['homepage']), mock.patch.dict(os.environ, {'PRAXISHERZ_GOOGLE_UID': '-1'})):
            p.start()
            self.addCleanup(p.stop)
        self.config = {'t2med': None, 'mail': None, 'ablage': [],
                       'google': {'client_id': 'a', 'client_secret': 'b', 'refresh_token': 'c', 'ort': 'locations/222', 'titel': 'Praxis', 'konto': 'accounts/111'}}
        self.save = mock.patch.object(v, 'save')
        self.save.start()
        self.addCleanup(self.save.stop)
        self.load = mock.patch.object(v, 'load', side_effect=lambda: self.config)
        self.load.start()
        self.addCleanup(self.load.stop)
        (t / 'spool' / 'homepage').mkdir(parents=True)

    def auftrag(self, beitraege):
        (Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json').write_text(json.dumps({'format': 1, 'beitraege': beitraege}))

    def stand(self):
        return json.loads((Path(self.tmp.name) / 'stand' / 'homepage.json').read_text())

    def test_pruefen(self):
        gut = {'schluessel': 'm1', 'text': 'Impfstoff ist da.\n\nBitte Termin.', 'url': URL}
        self.assertEqual(gb.pruefen(json.dumps({'format': 1, 'beitraege': [gut]}).encode()), [gut])
        for bad in ({'format': 2, 'beitraege': []}, {'format': 1, 'beitraege': [{**gut, 'fremd': 1}]}, {'format': 1, 'beitraege': [{**gut, 'schluessel': '../x'}]},
                    {'format': 1, 'beitraege': [gut, gut]}, {'format': 1, 'beitraege': [{**gut, 'text': 'x' * 1501}]},
                    {'format': 1, 'beitraege': [{**gut, 'text': 'a\x07b'}]}, {'format': 1, 'beitraege': [{**gut, 'text': '  '}]},
                    {'format': 1, 'beitraege': [{**gut, 'url': 'http://example.org'}]}, {'format': 1, 'beitraege': [{**gut, 'url': 'javascript:alert(1)'}]},
                    {'format': 1, 'beitraege': [{**gut, 'schluessel': f'm{i}'} for i in range(21)]}):
            with self.assertRaises(v.Fehler):
                gb.pruefen(json.dumps(bad).encode())
        with self.assertRaises(v.Fehler):
            gb.pruefen(b'kein json')
        self.assertIn('google_beitraege', manifest.CONNECTIONS)

    def test_anlegen_aendern_loeschen(self):
        self.auftrag([{'schluessel': 'm1', 'text': 'Grippeimpfstoff ist lieferbar.', 'url': URL}, {'schluessel': 'm2', 'text': 'Neue Zeiten.', 'url': ''}])
        gb.lauf()
        self.assertFalse((Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json').exists(), 'Auftrag übernommen')
        neu = [a for a in self.google.anfragen if a[0] == 'POST' and 'localPosts' in a[1]]
        self.assertEqual(len(neu), 2)
        self.assertEqual(neu[0][1], gb.GBP_V4 + BASIS + '/localPosts')
        self.assertEqual(neu[0][2], {'languageCode': 'de', 'summary': 'Grippeimpfstoff ist lieferbar.', 'topicType': 'STANDARD',
                                     'callToAction': {'actionType': 'LEARN_MORE', 'url': URL}})
        self.assertNotIn('callToAction', neu[1][2], 'ohne Homepage kein Knopf')
        st = self.stand()
        self.assertTrue(st['ok'])
        self.assertEqual(st['beitraege']['m1']['status'], 'pruefung')
        self.assertNotIn('Grippe', json.dumps(st), 'Stand ohne Texte')
        # Google gibt frei, ein Text ändert sich, m2 entfällt
        for p in self.google.posts.values():
            p['state'] = 'LIVE'
        self.google.anfragen.clear()
        self.auftrag([{'schluessel': 'm1', 'text': 'Grippeimpfstoff ist wieder lieferbar.', 'url': URL}])
        gb.lauf()
        arten = [(a[0], a[1].split('?')[0].rsplit('/', 1)[-1]) for a in self.google.anfragen if not a[1].startswith(v.GOOGLE_TOKEN)]
        self.assertIn(('PATCH', 'p1'), arten)
        self.assertIn(('DELETE', 'p2'), arten)
        self.assertEqual(self.stand()['beitraege'], {'m1': {'status': 'sichtbar', 'seit': mock.ANY}})
        self.assertEqual(len(self.google.posts), 1)
        # unverändert: kein PATCH, nur Zustand lesen (Zeitgeber)
        self.google.anfragen.clear()
        gb.lauf(auffrischen=True)
        self.assertEqual([a[0] for a in self.google.anfragen if not a[1].startswith(v.GOOGLE_TOKEN)], ['GET'])
        # bei Google von Hand gelöscht: neu anlegen
        self.google.posts.clear()
        gb.lauf(auffrischen=True)
        self.assertEqual(len(self.google.posts), 1)
        # leere Liste löscht alles
        self.auftrag([])
        gb.lauf()
        self.assertEqual(self.google.posts, {})
        self.assertEqual(self.stand()['beitraege'], {})

    def test_ohne_beitraege_kein_netz(self):
        self.auftrag([])
        gb.lauf()
        gb.lauf(auffrischen=True)
        self.assertEqual(self.google.anfragen, [])
        self.assertTrue(self.stand()['ok'])

    def test_nicht_verbunden_und_standortwechsel(self):
        self.config['google']['ort'] = ''
        self.auftrag([{'schluessel': 'm1', 'text': 'Text.', 'url': ''}])
        gb.lauf()
        self.assertFalse(self.stand()['ok'])
        self.assertIn('nicht verbunden', self.stand()['meldung'])
        self.config['google'].update({'ort': 'locations/222'})
        del self.config['google']['konto']                     # ältere Einrichtung: Konto wird nachgeschlagen
        gb.lauf(auffrischen=True)                              # Zeitgeber holt nach
        self.assertTrue(self.stand()['ok'])
        self.assertEqual(self.config['google']['konto'], 'accounts/111')
        alt = next(iter(self.google.posts))
        self.config['google'].update({'ort': 'locations/333', 'konto': 'accounts/111'})
        gb.lauf(auffrischen=True)
        self.assertNotIn(alt, self.google.posts, 'am alten Standort gelöscht')
        self.assertTrue(all(n.startswith('accounts/111/locations/333/') for n in self.google.posts))

    def test_ohne_auftrag_ohne_sperre(self):
        """Der minütliche Lauf ohne Auftrag sperrt und lädt nichts."""
        with mock.patch.object(v, 'sperre', side_effect=AssertionError('gesperrt')):
            gb.lauf()

    def test_abbruch_hinterlaesst_stand(self):
        """Bricht der Abgleich unerwartet ab, steht das im Stand (sonst wartete das Modul für immer), und der Zeitgeber holt nach."""
        self.auftrag([{'schluessel': 'm1', 'text': 'Text.', 'url': ''}])
        with mock.patch.object(gb, 'abgleichen', side_effect=KeyError('x')):
            gb.lauf()
        self.assertFalse(self.stand()['ok'])
        self.assertIn('abgebrochen', self.stand()['meldung'])
        gb.lauf(auffrischen=True)
        self.assertTrue(self.stand()['ok'])
        self.assertEqual(self.stand()['beitraege']['m1']['status'], 'pruefung')

    def test_fremder_auftrag_gemeldet(self):
        f = Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json'
        f.write_text('{"format": 1, "beitraege": []}')
        with mock.patch.dict(os.environ, {'PRAXISHERZ_GOOGLE_UID': str(os.getuid() + 1)}):
            gb.lauf()
        self.assertFalse(f.exists())
        self.assertIn('nicht angenommen', self.stand()['meldung'])

    def test_zeitgeber_statt_pfad(self):
        """systemd bemerkt Dateien in Unterordnern eines Musters nicht: jede Minute per Zeitgeber, keine Pfad-Einheit."""
        vorlagen = Path(__file__).resolve().parents[2] / 'installer' / 'vorlagen'
        self.assertFalse((vorlagen / 'praxisherz-google-beitraege.path').exists())
        self.assertIn('OnUnitInactiveSec=1min', (vorlagen / 'praxisherz-google-beitraege.timer').read_text())
        install = (vorlagen.parent / 'install.sh').read_text()
        self.assertIn('praxisherz-google-beitraege.timer praxisherz-google-beitraege-auffrischen.timer', install)

    def test_dienst_startet_nur_mit_auftrag(self):
        """Minütlicher Lauf: systemd überspringt ihn genau dann, wenn auch lauf() nichts täte; auffrischen läuft unabhängig davon."""
        vorlagen = Path(__file__).resolve().parents[2] / 'installer' / 'vorlagen'
        text = (vorlagen / 'praxisherz-google-beitraege.service').read_text(encoding='utf-8')
        muster = [m.replace('/var/spool/praxisherz/google', str(v.GOOGLE_SPOOL)) for m in re.findall(r'^ConditionPathExistsGlob=(\S+)$', text, re.M)]
        self.assertEqual(len(muster), 1)
        f = v.GOOGLE_SPOOL / 'homepage' / 'auftrag.json'
        for art in ('nichts', 'Auftrag', 'Verweis ins Leere'):
            f.unlink(missing_ok=True)
            if art == 'Auftrag':
                f.write_text('kaputt')                       # auch Unlesbares ist Arbeit: Das Modul braucht den Fehlerstand
            elif art != 'nichts':
                f.symlink_to(f.parent / 'fehlt')
            with mock.patch.object(v, 'sperre', side_effect=v.sperre) as sperre:
                da = bool(glob.glob(muster[0]))
                gb.lauf()
            self.assertEqual((da, sperre.called), (art != 'nichts',) * 2, art)
        self.assertNotIn('Condition', (vorlagen / 'praxisherz-google-beitraege-auffrischen.service').read_text(encoding='utf-8'))

    def test_ungueltiger_auftrag(self):
        (Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json').write_text('{"format": 1, "beitraege": [{"schluessel": "m1"}]}')
        gb.lauf()
        self.assertFalse(self.stand()['ok'])
        self.assertEqual(self.google.anfragen, [])

    def test_auftrag_nur_als_datei(self):
        ziel = Path(self.tmp.name) / 'geheim.txt'
        ziel.write_text('{"format": 1, "beitraege": []}')
        (Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json').symlink_to(ziel)
        self.assertIsNone(gb.auftrag_lesen(Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json', -1))
        self.assertTrue(ziel.exists())
        f = Path(self.tmp.name) / 'spool' / 'homepage' / 'auftrag.json'
        f.write_text('{}')
        self.assertIsNone(gb.auftrag_lesen(f, os.getuid() + 1), 'fremder Besitzer')

    def test_verteilen(self):
        mods = [{'module': {'id': 'homepage'}, 'connections': [{'id': 'google_beitraege'}]}, {'module': {'id': 'andere'}, 'connections': [{'id': 'mail'}]}]
        with mock.patch.object(v, '_write') as w, mock.patch.object(v, 'registry', return_value=mods), mock.patch.object(v, '_group_exists', return_value=True), \
                mock.patch.object(v, 'CHOWN', False), mock.patch.object(v, 'KEYS', Path('/nonexistent-keys')), \
                mock.patch.object(Path, 'exists', return_value=True):
            v.distribute(self.config)
        written = {Path(call.args[0]).name: call.args[1] for call in w.call_args_list}
        g = written['homepage.json']['google_beitraege']
        self.assertEqual((g['verbunden'], g['titel']), (True, 'Praxis'))
        self.assertTrue(g['ordner'].endswith('/spool/homepage') and g['stand'].endswith('/stand/homepage.json'))
        self.assertTrue((Path(self.tmp.name) / 'spool' / 'homepage').is_dir())
        self.assertNotIn('google_beitraege', written['andere.json'])
        self.assertNotIn('refresh_token', json.dumps(written['homepage.json']))


if __name__ == '__main__':
    unittest.main()
