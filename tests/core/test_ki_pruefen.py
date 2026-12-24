"""„Verbindung prüfen“ bei einem reinen Sprache-zu-Text-Dienst (Meldung des Nutzers 23.12.2026: HTTP 422, obwohl der Dienst lief)."""
import json
import sys
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki

W = {'id': 'a1b2c3d4', 'name': 'Ohr', 'art': 'lokal', 'url': 'http://192.0.2.20:8000/v1', 'modell': 'whisper', 'modell_ton': 'whisper'}


class Pruefen(unittest.TestCase):
    def setUp(self):
        p = mock.patch.object(ki, '_schlafen', lambda s: None)
        p.start()
        self.addCleanup(p.stop)
        self.wege = []

    def http(self, text, ton):
        def rufen(url, kopf, koerper, zeit):
            self.wege.append(url.rsplit('/v1/', 1)[1])
            return ton if url.endswith('/audio/transcriptions') else text
        return rufen

    def test_nur_ton(self):
        m = ki.pruefen_anbieter(W, self.http((422, b'{"detail":"x"}'), (200, json.dumps({'text': ''}).encode())))
        self.assertIn('wandelt Aufnahmen in Text um', m)
        self.assertEqual(self.wege[-1], 'audio/transcriptions')

    def test_text_geht_dann_keine_tonprobe(self):
        ok = json.dumps({'choices': [{'message': {'content': 'bereit'}}]}).encode()
        self.assertIn('antwortet', ki.pruefen_anbieter(W, self.http((200, ok), (500, b''))))
        self.assertNotIn('audio/transcriptions', self.wege)

    def test_beides_scheitert_meldet_die_textfrage(self):
        with self.assertRaisesRegex(ki.Fehler, 'HTTP 422'):
            ki.pruefen_anbieter(W, self.http((422, b'{}'), (401, b'{}')))

    def test_ohne_tonmodell_bleibt_der_fehler(self):
        with self.assertRaisesRegex(ki.Fehler, 'HTTP 422'):
            ki.pruefen_anbieter({**W, 'modell_ton': ''}, self.http((422, b'{}'), (200, b'{"text":""}')))
        self.assertNotIn('audio/transcriptions', self.wege)

    def test_aufnahmedienst_mit_serverfehler_auf_texte(self):
        """Meldung des Nutzers 24.12.2026: Der Dienst reicht Textfragen an ein Textmodell weiter, das er nicht erreicht (HTTP 500) – Kachel dauerhaft rot."""
        m = ki.pruefen_anbieter({**W, 'modell': 'whisper-1', 'modell_ton': 'erfunden/turbo'}, self.http((500, b'{}'), (200, b'{"text":""}')))
        self.assertIn('wandelt Aufnahmen in Text um (Modell erfunden/turbo', m)
        with self.assertRaisesRegex(ki.Fehler, 'gestört .HTTP 500'):                 # beides geht nicht
            ki.pruefen_anbieter(W, self.http((500, b'{}'), (500, b'{}')))
        with self.assertRaises(ki.Fehler):                                           # zuletzt scheiterten Texte: Ton allein genügt nicht
            ki.pruefen_anbieter({**W, 'modell': 'text', 'modell_ton': 'ton'}, self.http((500, b'{}'), (200, b'{"text":""}')), art='text')

    def test_nur_das_woran_es_lag(self):
        self.assertIn('Aufnahmen', ki.pruefen_anbieter(W, self.http((500, b''), (200, b'{"text":""}')), art='ton'))
        self.assertEqual(self.wege, ['audio/transcriptions'])

    def test_stille_ist_eine_wav_datei(self):
        s = ki.stille()
        self.assertEqual((s[:4], s[8:12], len(s)), (b'RIFF', b'WAVE', 44 + 16000))

    def test_kurze_frist_des_dienstes(self):
        ki.pruefen_anbieter(W, self.http((404, b'{}'), (200, b'{"text":""}')), {'text': 5})


if __name__ == '__main__':
    unittest.main()
