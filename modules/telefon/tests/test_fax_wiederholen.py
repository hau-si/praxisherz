"""Faxversand: Fehlschläge werden wiederholt (insgesamt drei Versuche), statt nach dem ersten Versuch aufzugeben.

Prüft die Statusauswertung (`kfx_update_status.agi`, echter Aufruf mit AGI-Kopf) und den Worker beim Scheitern des Anrufauftrags.
Nur erfundene Nummern; Asterisk wird nicht gebraucht.
"""
import importlib.machinery
import importlib.util
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

LIB = Path(__file__).resolve().parent.parent / 'lib' / 'kfx'


def lade(name, datei, umgebung):
    with mock.patch.dict(os.environ, umgebung):
        loader = importlib.machinery.SourceFileLoader(name, str(LIB / datei))
        spec = importlib.util.spec_from_loader(name, loader)
        mod = importlib.util.module_from_spec(spec)
        loader.exec_module(mod)
    return mod


class Statusauswertung(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.base = Path(self.tmp.name)
        self.agi = lade('kfx_status', 'kfx_update_status.agi', {'KFX_BASE': str(self.base)})

    def tearDown(self):
        self.tmp.cleanup()

    def test_entscheidungen(self):
        a = self.agi
        self.assertEqual(a.decide_from_dial_end('CANCEL'), ('RETRY', 'OTHER'))
        self.assertEqual(a.decide_from_dial_end(''), ('RETRY', 'OTHER'))
        self.assertEqual(a.decide_from_dial_end('BUSY'), ('RETRY', 'BUSY'))
        self.assertEqual(a.decide_from_dial_end('ANSWER'), (None, None))
        self.assertEqual(a.decide_from_send_end('CANCEL', '', 'FAILED', '', None), ('RETRY', 'OTHER'))
        self.assertEqual(a.decide_from_send_end('', '', 'FAILED', '', None), ('RETRY', 'OTHER'))
        self.assertEqual(a.decide_from_send_end('CANCEL', '', 'SUCCESS', '', 2), ('OK', 'OK'))
        self.assertEqual(a.RETRY_RULES['OTHER']['max'], 3)
        for regel in a.RETRY_RULES.values():
            self.assertGreaterEqual(regel['max'], 3, 'jeder Fehlschlag mindestens drei Versuche')

    def aufruf(self, *args):
        umgebung = {**os.environ, 'KFX_BASE': str(self.base)}
        r = subprocess.run([sys.executable, '-B', str(LIB / 'kfx_update_status.agi'), *args], input='agi_request: test\n\n',
                           capture_output=True, text=True, env=umgebung, timeout=30)
        self.assertEqual(r.returncode, 0, r.stderr)

    def test_abbruch_der_leitung_wird_wiederholt(self):
        job = self.base / 'processing' / 'JOB-1'
        job.mkdir(parents=True)
        (job / 'job.json').write_text(json.dumps({'job_id': 'JOB-1', 'status': 'CALLING', 'recipient': {'number': '0301112223'}}))
        self.aufruf('JOB-1', 'dial_start')
        self.aufruf('JOB-1', 'dial_end', 'CANCEL', '16')
        j = json.loads((job / 'job.json').read_text())
        self.assertEqual(j['status'], 'RETRY')
        self.assertEqual(j['retry']['max'], 3)
        self.assertEqual(j['attempt']['current'], 1)
        self.assertIn('next_try_at', j['retry'])

    def test_abbruch_durch_nutzer_bleibt_endgueltig(self):
        job = self.base / 'processing' / 'JOB-2'
        job.mkdir(parents=True)
        (job / 'job.json').write_text(json.dumps({'job_id': 'JOB-2', 'status': 'CALLING', 'cancel': {'requested': True}}))
        self.aufruf('JOB-2', 'dial_end', 'CANCEL', '16')
        self.assertEqual(json.loads((job / 'job.json').read_text())['status'], 'FAILED')


class Worker(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.base = Path(self.tmp.name)
        self.w = lade('kfx_worker', 'kienzlefax-worker.py', {'KFX_BASE': str(self.base)})
        self.w.BASE, self.w.QUEUE, self.w.PROC = self.base, self.base / 'queue', self.base / 'processing'
        self.job = self.w.PROC / 'JOB-3'
        self.job.mkdir(parents=True)
        (self.job / 'job.json').write_text(json.dumps({'job_id': 'JOB-3', 'status': 'PROCESSING', 'recipient': {'number': '0301112223'}}))

    def tearDown(self):
        self.tmp.cleanup()

    def senden(self):
        def scheitern(**_):
            raise RuntimeError('Anlage nicht erreichbar')
        with mock.patch.object(self.w, 'prepare_send_files', return_value=(self.job / 'a.pdf', self.job / 'a.tif')), \
                mock.patch.object(self.w, 'ami_originate_local', side_effect=scheitern), mock.patch.object(self.w, 'log'):
            self.w.submit_job(self.job)
        return json.loads((self.job / 'job.json').read_text())

    def test_anlage_nicht_erreichbar_drei_versuche(self):
        j = self.senden()
        self.assertEqual((j['status'], j['attempt']['current'], j['retry']['max']), ('RETRY', 1, 3))
        j = self.senden()
        self.assertEqual((j['status'], j['attempt']['current']), ('RETRY', 2))
        j = self.senden()
        self.assertEqual((j['status'], j['attempt']['current']), ('FAILED', 3))
        self.assertIn('ami_originate_failed', j['result']['reason'])


if __name__ == '__main__':
    unittest.main()
