"""„Ohne Whisper“ (lib/kzf_anpassung.py): Der Worker nimmt Anliegen ohne Sprachmodell an und gibt sie mit Aufnahme und dem Hinweis
„(Aufnahme anhören)“ aus, statt sie als „nichts gesagt“ zu verwerfen. Erfundene Daten, eigener RSA-Schlüssel."""
import importlib
import sys
import tempfile
import unittest
import wave
from pathlib import Path
from unittest import mock

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(MODUL / 'lib'))
sys.path.insert(0, str(MODUL / 'kienzlefon'))

from cryptography.hazmat.primitives import serialization  # noqa: E402
from cryptography.hazmat.primitives.asymmetric import rsa  # noqa: E402


class OhneWhisper(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        with mock.patch.dict('os.environ', {'PRAXISHERZ_DATEN': str(self.t / 'daten')}):
            import kzf_anpassung
            self.ka = importlib.reload(kzf_anpassung)
        import kienzlefon.worker as worker
        self.worker = importlib.reload(worker)

    def konfig(self):
        from kienzlefon.config import load_config
        key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        pub = self.t / 'pub.pem'
        pub.write_bytes(key.public_key().public_bytes(serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo))
        text = (MODUL / 'kienzlefon' / 'config' / 'kienzlefon.toml.example').read_text(encoding='utf-8')
        for alt, neu in {'/var/spool/asterisk/kienzlefon': self.t / 'spool', '/run/kienzlefon': self.t / 'run', '/var/lib/asterisk/sounds/kienzlefon': self.t / 'prompts',
                         '/var/lib/kienzlefon/ansagen-master': self.t / 'masters', '/var/lib/kienzlefon/models': self.t / 'models', '/srv/telepraxis/dahl/inbox': self.t / 'inbox',
                         '/etc/kienzlefon/telepraxis-public.pem': pub,
                         '/usr/local/bin/kienzlefon-kokoro-tts-generate': self.t / 'kg', '/var/lib/kienzlefon/kokoro-thorsten': self.t / 'km',
                         '/var/lib/kienzlefon/piper-voices': self.t / 'voices', '/var/lib/kienzlefon/ansagen-upload': self.t / 'up', 'CHANGE_ME_RED_PHONE_SECRET': 'test-geheim',
                         'CHANGE_ME_MAIN_NUMBER': '4930123456'}.items():
            text = text.replace(alt, str(neu))
        (self.t / 'k.toml').write_text(text, encoding='utf-8')
        return load_config(self.t / 'k.toml')

    def test_nur_mit_marke(self):
        original = self.worker.FasterWhisperTranscriber
        self.assertFalse(self.ka.ohne_whisper())
        self.assertIs(self.worker.FasterWhisperTranscriber, original)
        self.ka.OHNE.parent.mkdir(parents=True)
        self.ka.OHNE.write_text('{}')
        self.assertTrue(self.ka.ohne_whisper())
        self.assertIs(self.worker.FasterWhisperTranscriber, self.ka.OhneUmwandlung)

    def test_anliegen_wird_ausgegeben(self):
        from kienzlefon.models import CallState, CallType, FieldName
        from kienzlefon.spool import WorkingCall
        config = self.konfig()
        w = self.worker.Worker(config, self.ka.OhneUmwandlung(config))
        call = w.spool.create_call(CallType.OTHER, 'unbekannt', 'rezept_ueberweisung')
        for feld, datei in ((FieldName.FIRST_NAME, 'vorname.wav'), (FieldName.CONCERN, 'anliegen.wav')):
            wav = call.begin_audio(feld, datei)
            with wave.open(str(wav), 'wb') as a:
                a.setparams((1, 2, 16000, 0, 'NONE', ''))
                a.writeframes(b'\x00\x01' * 1600)
        w.spool.finish_recording(call, 'abgeschlossen')
        geholt = w.spool.claim_next()
        w.process(WorkingCall(geholt.path, config.practice.timezone))
        self.assertEqual(len(w.spool.calls(CallState.READY)), 1)
        ausgabe = list((self.t / 'inbox').glob('*'))
        self.assertTrue(ausgabe, 'Anliegen nicht ausgegeben (als „nichts gesagt“ verworfen?)')


if __name__ == '__main__':
    unittest.main()
