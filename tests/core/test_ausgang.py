"""Gemeinsame Ausgänge der Module (Nachrichten, KI): untergeschobene Pipes und Verweise, volle Platte, Vorabprüfung ohne Auftrag."""
import errno
import importlib
import json
import os
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))


class Ausgaenge(unittest.TestCase):
    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(d.name)
        for n in ('nachrichten/alpha', 'nachrichten/beta', 'ki/alpha', 'nstate', 'kstate'):
            (self.t / n).mkdir(parents=True)
        (self.t / 'nachrichten.json').write_text(json.dumps({'module': ['alpha', 'beta'], 'sms': {'dienst': 'x'}}))
        (self.t / 'ki.json').write_text(json.dumps({'module': ['alpha'], 'anbieter': [
            {'id': 'aaaaaaaa', 'art': 'lokal', 'name': 'Test', 'url': 'http://192.0.2.5:8000/v1', 'modell_text': 'm'}]}))
        env = {'PRAXISHERZ_NACHRICHTEN_KONFIG': self.t / 'nachrichten.json', 'PRAXISHERZ_NACHRICHTEN_SPOOL': self.t / 'nachrichten',
               'PRAXISHERZ_NACHRICHTEN_STATE': self.t / 'nstate', 'PRAXISHERZ_KI_KONFIG': self.t / 'ki.json', 'PRAXISHERZ_KI_SPOOL': self.t / 'ki',
               'PRAXISHERZ_KI_STATE': self.t / 'kstate'}
        p = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.ki
        import praxisherz.nachrichten
        import praxisherz.nachrichten_da
        self.n = importlib.reload(praxisherz.nachrichten)
        self.da = importlib.reload(praxisherz.nachrichten_da)
        self.ki = importlib.reload(praxisherz.ki)
        self.weg = []

    def sms(self, mid='beta', name='auftrag-1'):
        (self.t / 'nachrichten' / mid / f'{name}.json').write_text(json.dumps({'art': 'sms', 'an': '+491701234567', 'text': 'Beispiel'}))

    def senden(self, cfg, job):
        self.weg.append(job['an'])

    def test_pipe_statt_auftrag_haelt_niemanden_auf(self):
        """Eine Pipe unter dem Namen des Auftrags, des Anhangs oder der Antwortdatei: Die Nachrichten der anderen Module gehen trotzdem hinaus."""
        a = self.t / 'nachrichten' / 'alpha'
        os.mkfifo(a / 'pipe-0001.json')
        (a / 'ordner-01.json').mkdir()
        (a / 'anhang-01.json').write_text(json.dumps({'art': 'mail', 'an': 'max@example.org', 'betreff': 'x', 'text': 'y',
                                                      'anhang': {'name': 'a.pdf', 'typ': 'application/pdf'}}))
        os.mkfifo(a / 'anhang-01.anhang')
        os.mkfifo(a / '.pipe-0001.ergebnis.neu')
        (a / 'verweis1.ergebnis').symlink_to(self.t / 'fremd')
        self.sms()
        r = self.n.abarbeiten(send=self.senden)
        self.assertEqual((r['gesendet'], r['fehler'], self.weg), (1, 2, ['+491701234567']))
        self.assertFalse((a / 'pipe-0001.json').exists())
        self.assertIn('Anhang fehlt', json.loads((a / 'anhang-01.ergebnis').read_text())['meldung'])
        self.assertFalse((self.t / 'fremd').exists())

    def test_volle_platte_verschickt_nie_doppelt(self):
        self.sms()
        with mock.patch.object(self.n, '_ergebnis', side_effect=OSError(errno.ENOSPC, 'voll')):
            self.n.abarbeiten(send=self.senden)
        self.n.abarbeiten(send=self.senden)
        self.assertEqual(len(self.weg), 1)

    def test_eben_zurueckgenommen(self):
        """Der Recall holt eine Nachricht zurück, während der Dienst die davor verschickt: Sie geht nicht hinaus und gilt nicht als gescheitert."""
        o = self.t / 'nachrichten' / 'beta'
        for name in ('auftrag-1', 'auftrag-2'):
            (o / f'{name}.json').write_text(json.dumps({'art': 'sms', 'an': '+491701234567', 'text': name}))

        def senden(cfg, job):
            self.weg.append(job['text'])
            (o / 'auftrag-2.json').rename(o / 'auftrag-2.zurueck')
        r = self.n.abarbeiten(send=senden)
        self.assertEqual((self.weg, r['gesendet'], r['fehler']), (['auftrag-1'], 1, 0))
        self.assertFalse((o / 'auftrag-2.ergebnis').exists())
        self.assertTrue((o / 'auftrag-2.zurueck').exists())

    def test_warten_fuer_rueckgaengig(self):
        """Auftrag mit „ab“: vorher bleibt er liegen (das Modul kann ihn löschen), danach geht er einmal hinaus."""
        jetzt = time.time()
        p = self.t / 'nachrichten' / 'beta' / 'auftrag-1.json'
        p.write_text(json.dumps({'art': 'sms', 'an': '+491701234567', 'text': 'Beispiel', 'ab': int(jetzt) + 12}))
        self.n.abarbeiten(now=jetzt, send=self.senden)
        self.assertEqual((self.weg, p.exists()), ([], True))
        self.n.abarbeiten(now=jetzt + 13, send=self.senden)
        self.n.abarbeiten(now=jetzt + 14, send=self.senden)
        self.assertEqual((len(self.weg), p.exists()), (1, False))
        for ab in ('x', True, int(jetzt) + 9999):        # ungültig oder viel zu weit weg: nie ewig liegen lassen
            self.assertFalse(self.n.zu_frueh({'ab': ab}, jetzt))

    def test_frist(self):
        """Auftrag mit „bis“: Danach geht er nicht mehr hinaus, auch nicht nach voller Stunde (60 SMS); was das eigene Gerät schon hat, bleibt dort."""
        jetzt = time.time()
        ordner = self.t / 'nachrichten' / 'beta'
        job = {'art': 'sms', 'an': '+491701234567', 'text': 'Beispiel', 'bis': int(jetzt) + 900}
        for i in range(62):
            (ordner / f'auftrag-{i:02d}.json').write_text(json.dumps(job))
        self.assertEqual(self.n.abarbeiten(now=jetzt, send=self.senden), {'gesendet': 60, 'fehler': 0, 'wartet': 2})
        self.assertEqual(self.n.abarbeiten(now=jetzt + 890, send=self.senden)['fehler'], 0)
        self.assertEqual(self.n.abarbeiten(now=jetzt + 901, send=self.senden), {'gesendet': 0, 'fehler': 2, 'wartet': 0})
        self.assertIn('zu spät', json.loads((ordner / 'auftrag-61.ergebnis').read_text())['meldung'])
        self.assertEqual((len(self.weg), list(ordner.glob('*.json'))), (60, []))
        for bis in ('x', True, 0, -5, None):
            self.assertFalse(self.n.zu_spaet({'bis': bis}, jetzt))
        (self.t / 'nachrichten.json').write_text(json.dumps({'module': ['beta'], 'sms': {'anbieter': 'geraet'}}))
        zettel = self.n.sms_geraet.Merkzettel(self.n.STATE)
        zettel.d['liegt'][self.n.sms_geraet._basis('beta/beimgeraet1')] = int(jetzt)
        zettel.sichern(jetzt)
        for name in ('beimgeraet1', 'nochnicht1'):
            (ordner / f'{name}.json').write_text(json.dumps({**job, 'bis': int(jetzt) - 1}))
        self.weg.clear()
        (self.t / 'nstate/zaehler.json').unlink()
        self.assertEqual(self.n.abarbeiten(now=jetzt + 900, send=self.senden), {'gesendet': 1, 'fehler': 1, 'wartet': 0})
        self.assertTrue((ordner / 'nochnicht1.ergebnis').is_file() and 'fehler' in (ordner / 'nochnicht1.ergebnis').read_text())

    def test_recall_zuletzt_mit_tageszahl(self):
        """Recall der Basis: geht nach den Nachrichten der Module, mit Kopfzeilen zum Abbestellen; die Zahl der E-Mails des Tages steht in tag.json."""
        (self.t / 'nachrichten.json').write_text(json.dumps({'module': ['recall', 'alpha'], 'mail': {'art': 'smtp', 'absender': 'praxis@example.org'}}))
        (self.t / 'nachrichten/recall').mkdir()
        link = 'https://bogen.example.org/a/' + 'k' * 22
        mail = {'art': 'mail', 'an': ['eva@example.org'], 'betreff': 'Erinnerung', 'text': 'Guten Tag'}
        for ordner, name, job in (('recall', 'erinnerung1', {**mail, 'abbestellen': link}), ('recall', 'erinnerung2', {**mail, 'abbestellen': 'https://x.example.org/'}),
                                  ('alpha', 'rechnung1', {**mail, 'an': ['a@example.org', 'b@example.org']})):
            (self.t / 'nachrichten' / ordner / f'{name}.json').write_text(json.dumps(job))
        briefe = []
        with mock.patch.object(self.n.verbindungen, '_smtp', lambda c, f: f(mock.Mock(send_message=briefe.append))):
            r = self.n.abarbeiten()
        self.assertEqual((r['gesendet'], r['fehler']), (2, 1))
        self.assertEqual([b['To'] for b in briefe], ['a@example.org, b@example.org', 'eva@example.org'])
        self.assertEqual((briefe[1]['List-Unsubscribe'], briefe[1]['List-Unsubscribe-Post']), (f'<{link}>', 'List-Unsubscribe=One-Click'))
        self.assertIsNone(briefe[0]['List-Unsubscribe'])
        stand = json.loads((self.t / 'nstate/tag.json').read_text())
        self.assertEqual(stand, {'tag': time.strftime('%Y-%m-%d'), 'mail': 3})
        (self.t / 'nstate/tag.json').write_text(json.dumps({'tag': '2020-01-01', 'mail': 99}))
        self.n.tag_zaehlen(1, time.time())
        self.assertEqual(json.loads((self.t / 'nstate/tag.json').read_text())['mail'], 1)

    def test_vorabpruefung(self):
        self.assertTrue(self.da.noetig(), 'ohne Zeitmarke voll laufen')
        self.da.gelaufen()
        self.assertFalse(self.da.noetig())
        self.sms()
        self.assertTrue(self.da.noetig())
        (self.t / 'nachrichten' / 'beta' / 'auftrag-1.json').unlink()
        self.assertFalse(self.da.noetig())
        self.assertTrue(self.da.noetig(time.time() + self.da.PAUSE + 1), 'Aufräumen und Monatswarnung laufen weiter mit')
        with mock.patch.object(self.da.os, 'scandir', side_effect=PermissionError):
            self.assertTrue(self.da.noetig(), 'im Zweifel voll laufen')

    def test_ki_pipe_blockiert_den_dienst_nicht(self):
        a = self.t / 'ki' / 'alpha'
        os.mkfifo(a / 'pipe-0001.json')
        (a / 'ordner-01.json').mkdir()
        (a / 'auftrag-1.json').write_text(json.dumps({'art': 'text', 'anbieter': 'aaaaaaaa', 'anweisung': 'Fasse zusammen.', 'text': 'Beispiel'}))
        v = self.ki.Verteiler()
        with mock.patch.object(self.ki, 'fragen', return_value='kurz'):
            v.schritt()
            v.warten(10)
        self.assertEqual(json.loads((a / 'auftrag-1.ergebnis').read_text())['text'], 'kurz')
        self.assertEqual([p.name for p in a.glob('*.json')], ['ordner-01.json'])

    def test_befehl_schreibt_nie_durch_einen_verweis(self):
        from praxisherz import ki_rechner
        o = self.t / 'rechner'
        o.mkdir()
        geheim = self.t / 'konfiguration.json'
        geheim.write_text('geheim')
        geheim.chmod(0o600)
        (o / 'befehl.json').symlink_to(geheim)
        ki_rechner.befehl_schreiben(o, '192.0.2.30', 'ein', now=1000)
        self.assertEqual((geheim.read_text(), geheim.stat().st_mode & 0o777), ('geheim', 0o600))
        self.assertFalse((o / 'befehl.json').is_symlink())
        self.assertEqual(json.loads((o / 'befehl.json').read_text())['tun'], 'ein')
        self.assertEqual([p.name for p in o.iterdir()], ['befehl.json'])


if __name__ == '__main__':
    unittest.main()
