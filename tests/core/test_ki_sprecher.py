"""Aufnahmen nach Sprechern getrennt („sprecher“ im Auftrag): Antwortformen, Rückfall auf Text ohne Sprecher, Dateityp der Aufnahme."""
import json
import sys
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki

A = {'id': 'a1b2c3d4', 'name': 'Ohr', 'art': 'lokal', 'url': 'http://192.0.2.20:8000/v1', 'modell_ton': 'ohr'}
JOB = {'art': 'ton', 'anbieter': 'a1b2c3d4', 'sprecher': True}
SEGMENTE = [{'speaker': 'B', 'text': ' Was führt Sie her? '}, {'speaker': 'A', 'text': 'Husten,'}, {'speaker': 'A', 'text': 'seit\ndrei Tagen.'},
            {'text': 'Gut.'}, {'speaker': 'B', 'text': 'Fieber?'}, {'speaker': 'A', 'text': '  '}, 'x', {'speaker': 'A', 'text': 7}]


class Sprecher(unittest.TestCase):
    def setUp(self):
        p = mock.patch.object(ki, '_schlafen', lambda s: None)
        p.start()
        self.addCleanup(p.stop)
        self.koerper, self.adressen = [], []

    def http(self, *antworten):
        rest = list(antworten)

        def rufen(url, kopf, koerper, zeit):
            self.koerper.append(koerper)
            self.adressen.append(url)
            code, d = rest.pop(0)
            return code, json.dumps(d).encode()
        return rufen

    def test_zeilen(self):
        t = ki.fragen(A, JOB, b'\x1aE\xdf\xa3x', self.http((200, {'text': 'egal', 'segments': SEGMENTE})))
        self.assertEqual(t, '[Sprecher 1] Was führt Sie her?\n[Sprecher 2] Husten, seit drei Tagen.\n[Sprecher unklar] Gut.\n[Sprecher 1] Fieber?')
        self.assertIn(b'name="response_format"\r\n\r\ndiarized_json', self.koerper[0])
        self.assertIn(b'name="chunking_strategy"\r\n\r\nauto', self.koerper[0])

    def test_nummer_als_kennung(self):
        self.assertEqual(ki.sprecher_text({'segments': [{'speaker_id': 0, 'text': 'a'}, {'speaker_id': 1, 'text': 'b'}]}), '[Sprecher 1] a\n[Sprecher 2] b')

    def test_dienst_ohne_sprecher(self):
        for code in (400, 422):
            self.koerper.clear()
            self.assertEqual(ki.fragen(A, JOB, b'RIFF', self.http((code, {'error': {'message': 'x'}}), (404, {}), (200, {'text': ' Husten. '}))), 'Husten.')
            self.assertIn(b'\r\n\r\njson\r\n', self.koerper[2])
            self.assertNotIn(b'chunking_strategy', self.koerper[2])

    def test_angabe_uebergangen(self):
        for d in ({'text': 'Husten.'}, {'text': 'Husten.', 'segments': [{'text': 'Husten.'}]}, {'text': 'Husten.', 'segments': 'x'}):
            self.assertEqual(ki.fragen(A, JOB, b'RIFF', self.http((200, d))), 'Husten.')

    def test_whisperx(self):
        tsv = 'start\tend\ttext\tspeaker\n0.0\t1.5\tWas führt Sie her?\tSPEAKER_01\n1.5\t2.0\tHusten,\tSPEAKER_00\n2.0\t3.0\tseit\tgestern.\tSPEAKER_00\n3.0\t4.0\tGut.\t\nx'
        a = {**A, 'schluessel': 'geheim'}
        t = ki.fragen(a, JOB, b'\x1aE\xdf\xa3ton', self.http((422, {'detail': []}), (422, {'detail': []}), (200, {'tsv': tsv})))
        self.assertEqual(t, '[Sprecher 1] Was führt Sie her?\n[Sprecher 2] Husten, seit gestern.\n[Sprecher unklar] Gut.')
        self.assertEqual(self.koerper[1], b'')         # erst fragen, ob es /asr gibt, dann die Aufnahme schicken
        self.assertEqual(self.adressen[2], 'http://192.0.2.20:8000/asr?task=transcribe&language=de&model=ohr&diarize=true&output_format=tsv')
        self.assertIn(b'name="audio_file"; filename="aufnahme.webm"\r\nContent-Type: audio/webm\r\n\r\n\x1aE\xdf\xa3ton\r\n--', self.koerper[2])

    def test_whisperx_ohne_sprecher(self):
        for tsv, text in (('start\tend\ttext\tspeaker\n0\t1\tHusten.\t\n1\t2\tFieber.\t', 'Husten. Fieber.'), ('start\tend\ttext\tspeaker', '')):
            self.assertEqual(ki.fragen(A, JOB, b'RIFF', self.http((422, {}), (422, {}), (200, {'tsv': tsv}))), text)

    def test_whisperx_lehnt_ab(self):
        for d in ((400, {'detail': 'x'}), (200, {'text': 'a'}), (200, {'tsv': 7})):
            self.assertEqual(ki.fragen(A, JOB, b'RIFF', self.http((422, {}), (422, {}), d, (200, {'text': 'Husten.'}))), 'Husten.')

    def test_asr_nur_am_eigenen_server(self):
        for a in ({**A, 'art': 'openai'}, {**A, 'url': 'http://192.0.2.20:8000/api'}):
            self.adressen.clear()
            self.assertEqual(ki.fragen(a, JOB, b'RIFF', self.http((400, {}), (200, {'text': 'Husten.'}))), 'Husten.')
            self.assertFalse([u for u in self.adressen if '/asr' in u])

    def test_beides_abgelehnt(self):
        with self.assertRaisesRegex(ki.Fehler, 'HTTP 400'):
            ki.fragen(A, JOB, b'RIFF', self.http((400, {}), (404, {}), (400, {})))

    def test_stoerung_ist_kein_rueckfall(self):
        with self.assertRaises(ki.Weg):
            ki.fragen(A, JOB, b'RIFF', self.http((503, {})))
        self.assertEqual(len(self.koerper), 1)

    def test_ohne_angabe_wie_bisher(self):
        ki.fragen(A, {'art': 'ton'}, b'RIFF', self.http((200, {'text': 'a', 'segments': SEGMENTE})))
        self.assertEqual(len(self.koerper), 1)
        self.assertNotIn(b'diarized_json', self.koerper[0])

    def test_dateityp(self):
        for anfang, name in ((b'RIFF', b'aufnahme.wav"\r\nContent-Type: audio/wav'), (b'\x1aE\xdf\xa3', b'aufnahme.webm"\r\nContent-Type: audio/webm'),
                             (b'OggS', b'aufnahme.ogg"\r\nContent-Type: audio/ogg'), (b'\0\0\0\x18ftypisom', b'aufnahme.mp4"\r\nContent-Type: audio/mp4')):
            self.koerper.clear()
            ki.fragen(A, {'art': 'ton'}, anfang, self.http((200, {'text': ''})))
            self.assertIn(name, self.koerper[0])

    def test_auftrag(self):
        self.assertTrue(ki.auftrag_pruefen(JOB)['sprecher'])
        for x in (None, 'ja', 1):
            self.assertFalse(ki.auftrag_pruefen({**JOB, 'sprecher': x})['sprecher'])


if __name__ == '__main__':
    unittest.main()
