"""Anrufbeantworter nimmt immer an, auch wenn Whisper oder die KI ausfällt (lib/kzf_anpassung.py: annahme_sichern); der Text der Anrufe geht getrennt nach
vorgaenge/text (text_getrennt), Fehler zu einem Anruf werden kein eigenes Anliegen. Erfundene Daten, eigener RSA-Schlüssel."""
import importlib
import json
import os
import shutil
import tempfile
import time
import unittest
import wave
from pathlib import Path
from unittest import mock

import test_einfach as te

ke = te.ke


@unittest.skipUnless(shutil.which('python3') and importlib.util.find_spec('cryptography'), 'python3-cryptography fehlt')
class Band(unittest.TestCase):
    def setUp(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        self.t = t
        te._config(t)
        from kienzlefon.config import load_config
        toml = (t / 'k.toml').read_text(encoding='utf-8')
        (t / 'k.toml').write_text(toml.replace('\naudio_beilegen = false\n', '\n'), encoding='utf-8')      # wie lib/anlage.py: Aufnahmen bleiben im Spool
        self.config = load_config(t / 'k.toml')
        self.kzf = t / 'kienzlefon'
        self.kzf.mkdir(exist_ok=True)
        (self.kzf / 'einfach.json').write_text(json.dumps({'an': True}))
        (t / 'whisper').mkdir()
        self.fertig = t / 'whisper' / 'bereit.json'
        self.fertig.write_text('{}')
        with mock.patch.dict('os.environ', {'PRAXISHERZ_DATEN': str(t)}):
            import kzf_anpassung
            self.ka = importlib.reload(kzf_anpassung)
        from kienzlefon.ivr import IVR
        import kienzlefon.worker as worker
        self.IVR, self.worker = IVR, worker
        for ziel, name in ((IVR, '_worker_healthy'), (worker, 'TelepraxisEncryptor')):
            p = mock.patch.object(ziel, name, getattr(ziel, name))       # danach wieder wie vorher
            p.start()
            self.addCleanup(p.stop)

    def anruf(self, tasten, klasse, *mehr):
        k = te.Kanal('0309999999', tasten)
        cls = type(self.config)
        with mock.patch.object(cls, 'practice_is_open', return_value=True), mock.patch.object(cls, 'phone_is_open', return_value=True), \
                mock.patch.object(cls, 'specialist_is_available', return_value=False), mock.patch.object(cls, 'current_override', return_value=None), \
                mock.patch.object(ke, 'OHNE_FRAGE', {True: 100, False: 0}), mock.patch.object(ke, 'nummer_bekannt', return_value=False):
            klasse(self.config, k, *mehr).run()
        return k

    def test_annahme_ohne_worker(self):
        """Kein Worker, kein Herzschlag: früher Warteschlange, jetzt Aufnahme – im einfachen Ablauf und im Menü von Kienzlefon."""
        k = self.anruf({'greeting_open': '1'}, ke.ablauf_klasse(), self.kzf)
        self.assertEqual(k.aufnahmen, [])
        self.ka.annahme_sichern()
        k = self.anruf({'greeting_open': '1'}, ke.ablauf_klasse(), self.kzf)
        self.assertEqual(k.aufnahmen, ['name.wav', 'geburtsdatum.wav', 'anliegen.wav'])
        self.assertEqual(len(list((self.kzf / 'spool' / 'queue').glob('*/call.json'))), 1)
        ivr = self.IVR(self.config, te.Kanal('0309999999', {}))
        from kienzlefon.models import CallType
        self.assertIsNotNone(ivr._create_call_if_admitted(CallType.OTHER, 'praxis'))

    def test_ohne_eingerichtete_aufnahme_wie_bisher(self):
        self.fertig.unlink()
        self.ka.annahme_sichern()
        self.assertFalse(self.IVR(self.config, te.Kanal('0309999999', {}))._worker_healthy())
        (self.t / 'whisper' / 'ohne.json').write_text('{}')
        self.assertTrue(self.IVR(self.config, te.Kanal('0309999999', {}))._worker_healthy())

    def rufen(self, w):
        from kienzlefon.models import CallType, FieldName
        from kienzlefon.spool import WorkingCall
        call = w.spool.create_call(CallType.OTHER, '0309999999', 'rezept_ueberweisung')
        with wave.open(str(call.begin_audio(FieldName.CONCERN, 'anliegen.wav')), 'wb') as a:
            a.setparams((1, 2, 16000, 0, 'NONE', ''))
            a.writeframes(b'\x00\x01' * 1600)
        w.spool.finish_recording(call, 'abgeschlossen')
        return lambda: w.process(WorkingCall(w.spool.claim_next().path, self.config.practice.timezone))

    def test_text_getrennt(self):
        self.ka.text_getrennt()
        w = self.worker.Worker(self.config, self.ka.OhneUmwandlung(self.config))
        weiter = self.rufen(w)
        cid = next((self.kzf / 'spool' / 'queue').iterdir()).name
        inbox = self.t / 'inbox'
        inbox.mkdir(exist_ok=True)
        (inbox / f'{cid}.json.enc').write_text('{"v": 2}')          # das Anliegen steht schon da: der Worker rührt es nicht an
        weiter()
        self.assertEqual([p.name for p in (inbox / 'text').iterdir()], [f'{cid}.json.enc'])
        self.assertEqual((inbox / f'{cid}.json.enc').read_text(), '{"v": 2}')
        self.assertTrue((self.kzf / 'spool' / 'ready' / cid / 'audio' / 'anliegen.wav').is_file())

    def test_haengende_aufnahme_im_laufenden_betrieb(self):
        from kienzlefon.models import CallType
        from kienzlefon.spool import Spool
        p = mock.patch.object(Spool, 'claim_next', Spool.claim_next)
        p.start()
        self.addCleanup(p.stop)
        self.ka.haengende_nachholen(pause=0)
        spool = self.worker.Worker(self.config, self.ka.OhneUmwandlung(self.config)).spool
        alt, neu = (spool.create_call(CallType.OTHER, '0309999999', 'praxis') for _ in range(2))
        vor = time.time() - self.ka.AUFNAHME_HAENGT - 1
        os.utime(alt.path, (vor, vor))
        self.assertEqual(spool.claim_next().path.name, alt.call_id)
        self.assertIsNone(spool.claim_next())                          # der andere Anruf läuft noch
        self.assertTrue(neu.path.is_dir())
        php = (Path(__file__).parents[1] / 'src' / 'Vorgaenge.php').read_text(encoding='utf-8')
        self.assertIn(f'AUFNAHME_HAENGT = {self.ka.AUFNAHME_HAENGT};', php)

    def test_fehler_am_anruf_kein_eigenes_anliegen(self):
        self.ka.text_getrennt()

        class Kaputt(self.ka.OhneUmwandlung):
            def transcribe(self, *_a, **_k):
                raise RuntimeError('Modell nicht geladen')
        w = self.worker.Worker(self.config, Kaputt(self.config))
        weiter = self.rufen(w)
        for _ in range(self.config.whisper.max_attempts):
            with self.assertLogs('kienzlefon.worker'):
                weiter()
        self.assertEqual(len(list((self.kzf / 'spool' / 'error').glob('*/audio/anliegen.wav'))), 1)      # die Aufnahme bleibt
        self.assertEqual(len(list((self.t / 'inbox').rglob('*.json.enc'))), 1)                            # ein Anliegen, kein „Technischer Fehler“ dazu
        e = w.encryptor
        e.write_payload({'typ': 'kienzlefon_error', 'ursprungstyp': 'kienzlefon_error', 'vorgang_id': 'x'}, 'dienst_error')
        self.assertTrue((self.t / 'inbox' / 'dienst_error.json.enc').is_file())                           # Fehler eines Dienstes wie bisher


if __name__ == '__main__':
    unittest.main()
