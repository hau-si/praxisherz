"""Fax-Dienst von Praxisherz (lib/kfx/faxdienst.py): Entscheidungen, Wiederholungen mit vorsichtigeren Einstellungen, Abbruch, Neustart, Berichte.

Die Telefonanlage ist nachgestellt (Klasse `Anlage` statt der AMI-Verbindung); Ghostscript und qpdf sind echt. Nur erfundene Daten."""
import importlib
import json
import os
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

LIB = Path(__file__).resolve().parent.parent / 'lib' / 'kfx'
WERKZEUGE = all(Path(p).exists() for p in ('/usr/bin/gs', '/usr/bin/qpdf'))


class Anlage:
    """Nachgestellte Telefonanlage: spielt je Anruf die vorgegebenen Meldungen des Wählplans ab."""
    ablauf: list = []
    anrufe: list = []
    aufgelegt: list = []

    def __init__(self, zugang):
        self.wartend = []

    def aktion(self, felder):
        d = dict(felder) if isinstance(felder, dict) else {}
        if not d:
            for k, v in felder:
                d.setdefault(k, []).append(v) if k == 'Variable' else d.setdefault(k, v)
        if d.get('Action') == 'Hangup':
            Anlage.aufgelegt.append(d['Channel'])
            return {'Response': 'Success'}
        var = dict(v.split('=', 1) for v in d['Variable'])
        Anlage.anrufe.append({'ziel': d['Channel'], **var})
        schritte = Anlage.ablauf.pop(0)
        if schritte == 'abgelehnt':
            return {'Response': 'Error'}
        self.wartend = [{'Event': 'OriginateResponse', 'ActionID': d['ActionID'], 'Response': 'Success', 'Channel': 'Local/x@fax-out-1;1'}]
        self.wartend += [{'Event': 'UserEvent', 'UserEvent': 'PraxisherzFax', 'Job': var['PHFAX_JOB'], **s} for s in schritte]
        self.wartend.append({'Event': 'UserEvent', 'UserEvent': 'PraxisherzFax', 'Job': 'JOB-fremd-000000', 'Schritt': 'ende'})   # fremde Meldung: zählt nie
        return {'Response': 'Success'}

    def ereignis(self, warten=1.0):
        return self.wartend.pop(0) if self.wartend else None

    def zu(self):
        pass


ENDE = {'Schritt': 'ende', 'Wahl': 'ANSWER', 'Grund': '16'}
OK = [{'Schritt': 'waehlt'}, {'Schritt': 'sendet'}, {'Schritt': 'fax', 'Status': 'SUCCESS', 'Fehler': 'No error', 'Seiten': '2', 'Rate': '9600'}, ENDE]
GESTOERT = [{'Schritt': 'waehlt'}, {'Schritt': 'sendet'}, {'Schritt': 'fax', 'Status': 'FAILED', 'Fehler': 'T30_ERR_PHASEB', 'Seiten': '0'}, ENDE]
BESETZT = [{'Schritt': 'waehlt'}, {'Schritt': 'ende', 'Wahl': 'BUSY', 'Grund': '17'}]


@unittest.skipUnless(WERKZEUGE, 'Ghostscript oder qpdf fehlt')
class FaxDienst(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        (self.t / 'daten').mkdir()
        (self.t / 'daten' / 'praxis.txt').write_text('Praxis Dr. med. Erika Beispiel\n')
        sys.path.insert(0, str(LIB))
        with mock.patch.dict(os.environ, {'KFX_BASE': str(self.t / 'aus'), 'PRAXISHERZ_DATEN': str(self.t / 'daten'), 'KFX_POST_CALL_COOLDOWN_SEC': '0'}):
            import faxdienst
            self.f = importlib.reload(faxdienst)
        self.aus = self.t / 'aus'
        for d in ('queue', 'processing'):
            (self.aus / d).mkdir(parents=True)
        Anlage.ablauf, Anlage.anrufe, Anlage.aufgelegt = [], [], []

    def auftrag(self, name='JOB-20261212-100000-abc123', nummer='49309876543', seiten=2) -> Path:
        d = self.aus / 'queue' / name
        d.mkdir()
        (self.t / 'd.ps').write_text('%!\n' + '/Helvetica findfont 12 scalefont setfont 72 700 moveto (Befund - erfundenes Beispiel) show showpage\n' * seiten)
        subprocess.run(['/usr/bin/gs', '-q', '-dNOPAUSE', '-dBATCH', '-sDEVICE=pdfwrite', '-sPAPERSIZE=a4', '-o', str(d / 'doc.pdf'), str(self.t / 'd.ps')], check=True)
        (d / 'job.json').write_text(json.dumps({'job_id': name, 'status': 'queued', 'source': {'filename_original': 'Befund Beispiel.pdf'},
                                                'recipient': {'name': 'Labor Beispiel', 'number': nummer}}))
        return d

    def lauf(self, d: Path) -> float:
        return self.f.versuch(d, {'secret': 'x'}, Anlage)

    def bericht(self, ok: bool) -> dict:
        ordner = self.aus / ('sendeberichte' if ok else 'sendefehler/berichte')
        dateien = list(ordner.glob('*.json'))
        self.assertEqual(len(dateien), 1)
        self.assertTrue((ordner / (dateien[0].stem + ('__OK.pdf' if ok else '__FAILED.pdf'))).stat().st_size > 500)
        return json.loads(dateien[0].read_text())

    def test_entscheidungen(self):
        g = self.f.grund
        self.assertEqual(g({'faxstatus': 'SUCCESS', 'sendet': True}), 'OK')
        self.assertEqual(g({'sendet': True}), 'FAX')                        # abgenommen, aber keine Meldung der Übertragung
        self.assertEqual(g({'faxstatus': 'FAILED', 'dialstatus': 'ANSWER'}), 'FAX')
        self.assertEqual((g({'dialstatus': 'BUSY'}), g({'dialstatus': 'NOANSWER'}), g({'dialstatus': 'CANCEL'}), g({'hangupcause': '17'})), ('BUSY', 'NOANSWER', 'OTHER', 'BUSY'))
        self.assertEqual((g({'gesperrt': True}), g({'belegt': True})), ('GESPERRT', 'BELEGT'))
        job = {'versuche': []}
        folge = []
        for _ in range(5):
            folge.append(self.f.stufe(job))
            job['versuche'].append({'grund': 'FAX'})
        self.assertEqual(folge, [('yes', 9600), ('yes', 7200), ('no', 7200), ('no', 4800), ('no', 4800)])
        self.assertEqual(self.f.stufe({'versuche': [{'grund': 'BUSY'}] * 4}), ('yes', 9600), 'besetzt ändert die Übertragung nicht')
        self.assertEqual(self.f.weiter({'versuche': [{'grund': 'FAX'}] * 3}, 'FAX'), 60)
        self.assertIsNone(self.f.weiter({'versuche': [{'grund': 'FAX'}] * 4}, 'FAX'))
        self.assertIsNone(self.f.weiter({'versuche': [{'grund': 'GESPERRT'}]}, 'GESPERRT'))
        self.assertEqual(self.f.weiter({'versuche': [{'grund': 'BELEGT'}] * 50}, 'BELEGT'), self.f.BELEGT_PAUSE, 'belegte Kanäle zählen nie als Versuch')
        self.assertIsNone(self.f.weiter({'versuche': [{'grund': 'BUSY'}] * 5 + [{'grund': 'FAX'}] * 3 + [{'grund': 'NOANSWER'}] * 2}, 'BUSY'), 'insgesamt höchstens zehn')

    def test_gesendet(self):
        d = self.auftrag()
        (d / 'source.pdf').write_bytes((d / 'doc.pdf').read_bytes())
        Anlage.ablauf = [OK]
        self.lauf(d)
        j = self.bericht(True)
        self.assertEqual((j['status'], j['result']['reason'], j['result']['pages'], j['result']['faxpages_sent'], j['attempt']['current']), ('OK', 'OK', 2, '2', 1))
        a = Anlage.anrufe[0]
        self.assertEqual((a['ziel'], a['PHFAX_ECM'], a['PHFAX_RATE'], a['PHFAX_JOB']), ('Local/49309876543@fax-out/n', 'yes', '9600', d.name))
        self.assertTrue(a['PHFAX_DATEI'].endswith('/processing/' + d.name + '/fax.tif'))
        self.assertEqual([p.name for p in (self.aus / 'sendeberichte/eingang').glob('*')], [f'Befund_Beispiel__{d.name}.pdf'])
        self.assertFalse(list((self.aus / 'processing').glob('*')) + list((self.aus / 'queue').glob('*')))
        self.assertEqual(oct((self.aus / 'sendeberichte' / f'Befund_Beispiel__{d.name}.json').stat().st_mode & 0o777), '0o660')

    def test_kopfzeile_und_tiff(self):
        d = self.auftrag(seiten=3)
        self.assertEqual(self.f.tiff_erzeugen(d / 'doc.pdf', d / 'fax.tif'), 3)
        subprocess.run(['/usr/bin/gs', '-q', '-dNOPAUSE', '-dBATCH', '-sDEVICE=txtwrite', '-o', str(self.t / 'x.txt'), str(d / 'fax.tif')], capture_output=True)
        self.assertTrue((d / 'fax.tif').read_bytes()[:2] in (b'II', b'MM'))
        self.assertFalse(list(d.glob('*.ps')) + list(d.glob('*.teil.*')))
        (d / 'kaputt.pdf').write_text('kein PDF')
        with self.assertRaises(RuntimeError):
            self.f.tiff_erzeugen(d / 'kaputt.pdf', d / 'k.tif')

    def test_stoerung_wird_vorsichtiger_wiederholt(self):
        d = self.auftrag()
        Anlage.ablauf = [GESTOERT, GESTOERT, OK]
        for n in range(3):
            self.lauf(self.aus / 'queue' / d.name)
            if n < 2:
                j = json.loads((self.aus / 'queue' / d.name / 'job.json').read_text())
                self.assertEqual((j['status'], j['retry']['last_reason']), ('retry', 'FAX'))
                self.assertFalse(self.f.faellig(j), 'Pause vor dem nächsten Versuch')
                self.assertIsNone(self.f.naechster())
        self.assertEqual([(a['PHFAX_ECM'], a['PHFAX_RATE']) for a in Anlage.anrufe], [('yes', '9600'), ('yes', '7200'), ('no', '7200')])
        j = self.bericht(True)
        self.assertEqual([(v['nr'], v['grund']) for v in j['versuche']], [(1, 'FAX'), (2, 'FAX'), (3, 'OK')])
        self.assertEqual(j['versuche'][0]['faxerror'], 'T30_ERR_PHASEB')

    def test_besetzt_bis_zum_ende(self):
        d = self.auftrag()
        Anlage.ablauf = [BESETZT] * 6
        for _ in range(6):
            self.lauf(self.aus / 'queue' / d.name)
        j = self.bericht(False)
        self.assertEqual((j['status'], j['result']['reason'], len(j['versuche'])), ('FAILED', 'BUSY', 6))
        self.assertTrue(list((self.aus / 'sendefehler/eingang').glob(f'*__{d.name}.pdf')), 'Original zum erneuten Senden')

    def test_belegt_gesperrt_abgelehnt(self):
        d = self.auftrag()
        Anlage.ablauf = [[{'Schritt': 'belegt'}], [{'Schritt': 'gesperrt'}]]
        self.lauf(d)
        j = json.loads((self.aus / 'queue' / d.name / 'job.json').read_text())
        self.assertEqual((j['status'], j['versuche'][0]['grund']), ('retry', 'BELEGT'))
        self.lauf(self.aus / 'queue' / d.name)
        j = self.bericht(False)
        self.assertEqual((j['result']['reason'], j['attempt']['current']), ('GESPERRT', 1))
        d2 = self.auftrag('JOB-20261212-110000-bbbbbb')
        Anlage.ablauf = ['abgelehnt']
        self.lauf(d2)
        self.assertEqual(json.loads((self.aus / 'queue' / d2.name / 'job.json').read_text())['retry']['last_reason'], 'CHANUNAVAIL')

    def test_abbruch(self):
        d = self.auftrag()
        j = json.loads((d / 'job.json').read_text())
        j['cancel'] = {'requested': True}
        (d / 'job.json').write_text(json.dumps(j))
        self.assertIsNone(self.f.naechster(), 'abgebrochener Auftrag wird nicht gesendet')
        self.assertEqual((self.bericht(False)['result']['reason'], Anlage.anrufe), ('cancelled', []))
        # Abbruch während des Anrufs: auflegen, kein weiterer Versuch
        d2 = self.auftrag('JOB-20261212-110000-bbbbbb')
        Anlage.ablauf = [[{'Schritt': 'waehlt'}]]
        echt = self.f.merken

        def mit_abbruch(jobdir, job):
            echt(jobdir, job)
            if job.get('status') == 'calling' and (jobdir / 'fax.tif').is_file() and Anlage.anrufe:
                p = json.loads((jobdir / 'job.json').read_text())
                p['cancel'] = {'requested': True}
                (jobdir / 'job.json').write_text(json.dumps(p))
        with mock.patch.object(self.f, 'merken', mit_abbruch), mock.patch.object(self.f.time, 'time', side_effect=range(1000, 90000, 2)):
            self.lauf(d2)
        self.assertEqual(Anlage.aufgelegt, ['Local/x@fax-out-1;1'])
        b = json.loads(next((self.aus / 'sendefehler/berichte').glob(f'*{d2.name}.json')).read_text())
        self.assertEqual((b['result']['reason'], b['cancel']['requested']), ('cancelled', True))

    def test_neustart_sendet_nie_von_selbst_erneut(self):
        d = self.auftrag()
        os.replace(d, self.aus / 'processing' / d.name)
        self.f.unterbrochene()
        self.assertEqual((self.bericht(False)['result']['reason'], Anlage.anrufe), ('UNTERBROCHEN', []))

    def test_unlesbares_dokument_und_reihenfolge(self):
        d = self.auftrag()
        (d / 'doc.pdf').write_text('kein PDF')
        self.lauf(d)
        self.assertEqual((self.bericht(False)['result']['reason'], Anlage.anrufe), ('DOKUMENT', []))
        a = self.auftrag('JOB-20261212-120000-aaaaaa')
        b = self.auftrag('JOB-20261212-110000-bbbbbb')
        self.assertEqual(self.f.naechster(), b, 'der ältere Auftrag zuerst')
        j = json.loads((b / 'job.json').read_text())
        j['retry'] = {'next_try_at': time.strftime('%Y-%m-%dT%H:%M:%S+00:00', time.gmtime(time.time() + 600))}
        (b / 'job.json').write_text(json.dumps(j))
        self.assertEqual(self.f.naechster(), a, 'wer auf den nächsten Versuch wartet, hält andere nicht auf')
        (self.aus / 'queue' / '..boese').mkdir()
        self.assertEqual(self.f.naechster(), a)

    def test_bericht_ohne_fremde_zeichen(self):
        text = self.f.bericht_ps({'job_id': 'JOB-x', 'recipient': {'name': 'Müller (Labor) \\ „Test“', 'number': '030'}, 'result': {'reason': 'FAX'},
                                  'versuche': [{'nr': 1, 'zeit': '2026-12-12T10:00:00+01:00', 'grund': 'FAX', 'ecm': 'yes', 'rate': 9600, 'faxerror': 'HANGUP'}]}, False)
        self.assertIn('(M\\374ller \\050Labor\\051 \\134 ?Test?)', text)
        text.encode('latin-1')


if __name__ == '__main__':
    unittest.main()
