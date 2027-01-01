"""Tests für lib/anlage.py (Modul telefon): Prüfung, erzeugte Asterisk-Dateien, Auswertung von Asterisk-Ausgaben.
Nur erfundene Daten (Rufnummern aus dem Bereich 030 123…, Netze 192.0.2.0/24, example.org)."""
import importlib.util
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from unittest import mock
from pathlib import Path

HERE = Path(__file__).resolve().parent
LIB = HERE.parent / 'lib' / 'anlage.py'
sys.path.insert(0, str(HERE.parents[2] / 'tests'))
from fristen_attrappe import attrappe  # noqa: E402


def load(data: Path):
    os.environ['PRAXISHERZ_DATEN'] = str(data)
    os.environ['PRAXISHERZ_ASTERISK'] = '/bin/false'
    os.environ['PRAXISHERZ_PROGRAMM'] = '/opt/praxisherz/telefon/current'
    spec = importlib.util.spec_from_file_location('anlage', LIB)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def beispiel() -> dict:
    return {
        'leitungen': [
            {'id': 'l1', 'name': '1und1 Fax', 'anbieter': '1und1', 'benutzer': '4930123459', 'passwort': 'geheim;mit\\zeichen', 'nummer': '4930123459'},
            {'id': 'l2', 'name': 'Telefon', 'anbieter': 'fonial', 'benutzer': 'u12345', 'passwort': 'xyz', 'nummer': '4930123456'},
            {'id': 'l3', 'name': 'Ueberlauf', 'anbieter': 'sipgate-trunk', 'benutzer': '1234567t0', 'passwort': 'abc'},
        ],
        'fax': {'leitung': 'l1', 'nummer': '+4930123459', 'kennung': '', 'name': 'Praxis Beispiel'},
        'telefon': {'leitung_ein': 'l2', 'nummer_ein': '4930123456', 'leitung_aus': '', 'kennung_aus': '', 'aus_zaehlt': True},
        'ueberlauf': {'leitung': 'l3', 'nummer': '4930123457'},
        'kanaele': {'gesamt': 4, 'telefon': 3, 'fax': 2, 'ueberlauf': 2},
        'warteschlange': {'max_wartend': 6},
        'nebenstellen': [{'nummer': '201', 'name': 'Empfang 1', 'passwort': 'A' * 24, 'warteschlange': True},
                         {'nummer': '202', 'name': 'Empfang 2', 'passwort': 'B' * 24, 'warteschlange': True},
                         {'nummer': '203', 'name': 'Labor', 'passwort': 'C' * 24, 'warteschlange': False}],
        'netz': {'lokal': '192.0.2.0/24', 'erlaubt': '', 'extern': ''},
        'praxis': 'Praxis Dr. med. Erika Beispiel',
    }


class Anlage(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp())
        self.a = load(self.tmp)
        frist = attrappe({})                      # Löschfristen der Basis: nichts eingestellt
        frist.__enter__()
        self.addCleanup(frist.__exit__, None, None, None)

    def tearDown(self):
        subprocess.run(['rm', '-r', '--', str(self.tmp)], check=False)

    def fehler(self, cfg: dict, text: str):
        with self.assertRaises(self.a.Fehler) as ctx:
            self.a.check(cfg)
        self.assertIn(text, str(ctx.exception))

    def test_pruefung_vereinheitlicht(self):
        c = self.a.check(beispiel())
        self.assertEqual(c['fax']['nummer'], '4930123459')            # führendes + entfernt
        self.assertEqual(c['fax']['kennung'], '4930123459')           # Vorgabe: Faxnummer
        self.assertEqual(c['telefon']['leitung_aus'], 'l2')           # Vorgabe: wie eingehend
        self.assertEqual(c['leitungen'][0]['domain'], 'sip.1und1.de')
        self.assertEqual(c['leitungen'][0]['identify'], '212.227.0.0/16')
        self.assertEqual(c['leitungen'][1]['proxy'], 'sbc.sip.plusnet.de')
        self.assertEqual(c['netz']['erlaubt'], '192.0.2.0/24')
        self.assertFalse(c['telefon']['ausland'])

    def test_einfacher_ablauf(self):
        b = beispiel()
        b['kienzlefon'] = {'aktiv': True, 'einfach': {'an': True, 'tasten': {'rezept': '1', 'termin': '2', 'praxis': '', 'fach': '9'}, 'texte': {'danke': 'Danke.'}}}
        c = self.a.check(b)
        self.assertEqual(c['kienzlefon']['einfach']['tasten']['praxis'], '')
        self.assertEqual(c['kienzlefon']['einfach']['texte'], {'danke': 'Danke.'})
        b['kienzlefon']['einfach']['tasten']['fach'] = '1'
        self.fehler(b, 'Einfacher Ablauf')

    def test_pruefung_fehler(self):
        b = beispiel()
        b['telefon']['nummer_ein'] = b['fax']['nummer'].lstrip('+')
        self.fehler(b, 'verschieden')
        b = beispiel()
        b['nebenstellen'][0]['nummer'] = '112'
        self.fehler(b, 'Notrufe')
        b = beispiel()
        b['nebenstellen'][1]['nummer'] = '201'
        self.fehler(b, 'doppelt')
        b = beispiel()
        b['nebenstellen'][0]['passwort'] = 'kurz'
        self.fehler(b, 'zu schwach')
        b = beispiel()
        b['leitungen'][1]['nummer'] = ''
        self.fehler(b, 'braucht die Rufnummer')
        b = beispiel()
        b['ueberlauf']['leitung'] = 'l1'
        self.fehler(b, 'sipgate trunking')
        b = beispiel()
        b['fax']['name'] = 'Praxis; exten => x'
        self.fehler(b, 'Faxkennung')
        b = beispiel()
        b['leitungen'][0]['passwort'] = 'a\nb'
        self.fehler(b, 'Steuerzeichen')
        b = beispiel()
        b['kanaele']['telefon'] = 9
        self.fehler(b, 'Gesamtzahl')
        b = beispiel()
        b['netz']['lokal'] = ''
        self.fehler(b, 'Netz der Telefone')
        b = beispiel()
        b['fax']['leitung'] = 'l9'
        self.fehler(b, 'unbekannt')
        b = beispiel()
        b['leitungen'][0]['domain'] = 'sip.example.org\nx'
        self.fehler(b, 'ungültig')

    def test_pjsip(self):
        p = ''.join(self.a.render_pjsip(self.a.check(beispiel())))
        self.assertIn('[transport-udp]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:5070\n', p)
        self.assertIn('[transport-kfx-phone]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:5060\nlocal_net=192.0.2.0/24\n', p)
        self.assertIn('password=geheim\\;mit\\\\zeichen\n', p)                     # ; und \ maskiert
        self.assertIn('[kfx-leitung-l1]\ntype=endpoint\nidentify_by=ip\ntransport=transport-udp\ncontext=kfx-leitung-l1-in\ndisallow=all\nallow=alaw,ulaw\n', p)
        self.assertIn('contact_user=4930123456\nline=yes\nendpoint=kfx-leitung-l2\n', p)  # Fonial: Rufnummer als contact_user
        self.assertIn('outbound_proxy=sip:sbc.sip.plusnet.de\\;lr\n', p)   # wie Kienzlefax: ; maskiert
        self.assertIn('server_uri=sip:1234567t0@sipconnect.sipgate.de\n', p)
        self.assertIn('match=217.10.68.150\n', p)
        self.assertIn('deny=0.0.0.0/0.0.0.0\npermit=192.0.2.0/24\n', p)
        self.assertIn('callerid=Labor <203>\n', p)
        self.assertNotIn('transport-1und1-tls', p)

    def test_tls(self):
        b = beispiel()
        b['leitungen'][0]['anbieter'] = '1und1-tls'
        p = ''.join(self.a.render_pjsip(self.a.check(b)))
        self.assertIn('[transport-1und1-tls]\ntype=transport\nprotocol=tls\nbind=0.0.0.0:5061\n', p)
        self.assertIn('server_uri=sip:tls-sip.1und1.de:5061\\;transport=tls\n', p)
        self.assertIn('media_encryption=sdes\n', p)

    def test_dialplan(self):
        e = ''.join(self.a.render_extensions(self.a.check(beispiel())))
        self.assertIn('[kfx-leitung-l1-in]\nexten => _+X.,1,Goto(kfx-leitung-l1-in,${EXTEN:1},1)\nexten => 4930123459,1,Goto(fax-in,s,1)\n', e)
        self.assertIn('exten => _X.,1,Goto(fax-in,s,1)\n', e)            # nur ein Ziel auf der Leitung: jede Nummer
        self.assertIn('[kfx-leitung-l3-in]', e)
        self.assertIn('Goto(kfx-phone-overflow-in,s,1)', e)
        self.assertIn('GotoIf($[${KFX_PRIMARY_TOTAL_COUNT} >= 4]?full)', e)
        self.assertIn('GotoIf($[${KFX_PRIMARY_FAX_COUNT} >= 2]?full)', e)
        self.assertIn('GotoIf($[${KFX_QUEUE_WAITING} >= 6]?full)', e)
        self.assertIn('Dial(PJSIP/${EXTEN}@kfx-leitung-l1,60,gU(ph-fax-senden^${PHFAX_JOB}^${PHFAX_DATEI}^${PHFAX_ECM}^${PHFAX_RATE}))', e)
        self.assertIn('UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: waehlt)', e)
        self.assertNotIn('JITTERBUFFER', e.split('[fax-out]')[1].split('[kfx-phone')[0])
        self.assertNotIn('AGI(', e.split('[fax-out]')[1].split('[fax-in]')[0])
        self.assertIn('Set(CALLERID(name)=Praxis Beispiel)', e)
        self.assertIn('Dial(PJSIP/${EXTEN}@kfx-leitung-l2,120)', e)
        self.assertIn('exten => 112,1,Goto(kfx-phone-out,${EXTEN},1)', e)
        self.assertIn('exten => _00X.,1,NoOp(Auslandsgespraech gesperrt)', e)
        self.assertIn('exten => _0900X.,1,NoOp(Sonderrufnummer gesperrt)', e)
        self.assertIn('exten => 203,1,NoOp(Interner Anruf zu 203)', e)
        self.assertNotIn('Goto(00${EXTEN:1},1)', e)                       # kein voip2gsm
        b = beispiel()
        b['leitungen'][1]['anbieter'] = 'voip2gsm'
        b['telefon']['ausland'] = True
        b['telefon']['aus_zaehlt'] = False
        e = ''.join(self.a.render_extensions(self.a.check(b)))
        self.assertIn('exten => _+X.,1,Goto(00${EXTEN:1},1)', e)
        self.assertNotIn('Auslandsgespraech gesperrt', e)
        self.assertIn(' same => n,Goto(dial)\n', e)

    def test_fax_zielsperre(self):
        """Der Wählplan für Faxe lehnt teure Sonderrufnummern ab – gleiche Liste wie im Modul dokumente."""
        e = ''.join(self.a.render_extensions(self.a.check(beispiel())))
        block = e.split('[fax-out]')[1].split('[ph-fax-senden]')[0]
        for v in self.a.FAX_GESPERRT:
            self.assertIn(f'exten => _0{v}X.,1,Goto(ph_gesperrt,1)', block)
            self.assertIn(f'exten => _0049{v}X.,1,Goto(ph_gesperrt,1)', block)
        self.assertIn('exten => ph_gesperrt,1,UserEvent(PraxisherzFax,Job: ${PHFAX_JOB},Schritt: gesperrt)', block)
        self.assertNotIn('@SPERREN@', e)
        php = (HERE.parent.parent / 'dokumente' / 'src' / 'Faxen.php').read_text()
        liste = re.search(r"const GESPERRT = \[([^\]]*)\]", php).group(1)
        self.assertEqual(tuple(re.findall(r"'(\d+)'", liste)), self.a.FAX_GESPERRT)

    def test_fax_t38_nur_auf_wunsch(self):
        """T.38 ist aus, bis es an der Faxleitung eingeschaltet wird; dann nur an dieser Leitung."""
        c = self.a.check(beispiel())
        self.assertFalse(c['fax']['t38'])
        self.assertNotIn('t38_udptl=yes', ''.join(self.a.render_pjsip(c)))
        self.assertIn('SendFAX(${ARG2})', ''.join(self.a.render_extensions(c)))
        roh = beispiel()
        roh['fax']['t38'] = True
        c = self.a.check(roh)
        pj = ''.join(self.a.render_pjsip(c))
        self.assertEqual(pj.count('t38_udptl=yes'), 1)
        e = ''.join(self.a.render_extensions(c))
        self.assertIn('SendFAX(${ARG2},z)', e)
        self.assertIn('.tif,z)', e)
        self.assertIn('read=system,call,reporting,user', (HERE.parent / 'lib' / 'anlage.py').read_text())

    def test_nur_telefon_ohne_fax(self):
        b = beispiel()
        b['fax'] = {'leitung': ''}
        e = ''.join(self.a.render_extensions(self.a.check(b)))
        self.assertNotIn('[fax-out]', e)
        self.assertNotIn('[fax-in]', e)
        block = e.split('[kfx-leitung-l1-in]')[1].split('\n\n')[0]
        self.assertIn('exten => _X.,1,NoOp(Leitung ohne Ziel)', block)
        self.assertIn('exten => 4930123456,1,Goto(kfx-phone-in,s,1)', block)   # Nummer einer anderen Leitung bleibt erreichbar

    def test_leitungen_beim_selben_anbieter_nach_nummer(self):
        # Zwei voip2gsm-Leitungen (gleicher Server): Asterisk ordnet den Anruf ggf. der Faxleitung zu.
        # Die gewählte Telefonnummer muss trotzdem zum Telefon führen und umgekehrt.
        b = beispiel()
        for x in b['leitungen'][:2]:
            x['anbieter'] = 'voip2gsm'
        b['ueberlauf'] = {}
        e = ''.join(self.a.render_extensions(self.a.check(b)))
        fax = e.split('[kfx-leitung-l1-in]')[1].split('\n\n')[0]
        tel = e.split('[kfx-leitung-l2-in]')[1].split('\n\n')[0]
        self.assertIn('exten => 4930123456,1,Goto(kfx-phone-in,s,1)', fax)
        self.assertIn('exten => _X.,1,Goto(fax-in,s,1)', fax)                   # andere Nummern weiter zum Fax
        self.assertIn('exten => 4930123459,1,Goto(fax-in,s,1)', tel)
        self.assertIn('exten => _X.,1,Goto(kfx-phone-in,s,1)', tel)
        self.assertEqual(fax.count('exten => 4930123459,'), 1)

    def test_gemeinsame_leitung_verteilt_nach_nummer(self):
        b = beispiel()
        b['telefon']['leitung_ein'] = 'l1'
        b['telefon']['nummer_ein'] = '4930123456'
        b['ueberlauf'] = {}
        e = ''.join(self.a.render_extensions(self.a.check(b)))
        block = e.split('[kfx-leitung-l1-in]')[1].split('\n\n')[0]
        self.assertIn('exten => 4930123459,1,Goto(fax-in,s,1)', block)
        self.assertIn('exten => 4930123456,1,Goto(kfx-phone-in,s,1)', block)
        self.assertNotIn('_X.', block)

    def test_rauswaehlen_mit_namen(self):
        # Vor jedem Dial nach draußen der Name aus dem Verzeichnis (ohne und mit Kienzlefon), nie bei Fax und internen Anrufen
        files = {'extensions.conf': ' same => n(dial),Set(CALLERID(num)=0301)\n same => n,Dial(PJSIP/${EXTEN}@ph-l1,120)\n same => n,Hangup()\n'
                 ' same => n,Dial(PJSIP/${EXTEN}@ph-l1,60,gU(ph-fax-senden^x))\n same => n(dial),Dial(PJSIP/201,120)\n',
                 'extensions-kienzlefon.conf': ' same => n,Dial(PJSIP/${KZF_SIP_TARGET}@${KZF_OUT_ENDPOINT},120,b(kienzlefon-control-outbound^s^1))\n'
                 ' same => n,Dial(PJSIP/${KZF_SIP_TARGET}@${KZF_OUT_ENDPOINT},120)\n', 'pjsip.conf': 'Dial(PJSIP/${EXTEN}@x,120)'}
        f = self.a.zielname_anwenden(files)
        agi = f"AGI({self.a.PROGRAM / 'lib' / 'anrufername.agi'},{self.a.DATA},ziel,"
        self.assertIn(f' same => n,{agi}${{EXTEN}})\n same => n,Dial(PJSIP/${{EXTEN}}@ph-l1,120,${{PH_ZIEL_OPT}})\n', f['extensions.conf'])
        self.assertIn('Dial(PJSIP/${EXTEN}@ph-l1,60,gU(ph-fax-senden^x))', f['extensions.conf'])
        self.assertIn('Dial(PJSIP/201,120)', f['extensions.conf'])
        self.assertEqual(f['extensions.conf'].count('ziel,'), 1)
        k = f['extensions-kienzlefon.conf']
        self.assertIn('Dial(PJSIP/${KZF_SIP_TARGET}@${KZF_OUT_ENDPOINT},120,${PH_ZIEL_OPT}b(kienzlefon-control-outbound^s^1))', k)
        self.assertIn('Dial(PJSIP/${KZF_SIP_TARGET}@${KZF_OUT_ENDPOINT},120,${PH_ZIEL_OPT})', k)
        self.assertEqual(k.count(f'{agi}${{KZF_SIP_TARGET}})'), 2)
        self.assertEqual(f['pjsip.conf'], files['pjsip.conf'])

    def test_direktdurchwahl(self):
        # Rufnummer auf einer Leitung oder ganze Leitung klingelt rund um die Uhr direkt am Telefon (Wunsch des Nutzers 21.12.2026)
        b = beispiel()
        b['leitungen'].append({'id': 'l4', 'name': 'Durchwahl', 'anbieter': '1und1', 'benutzer': '4930123460', 'passwort': 'x', 'nummer': '4930123460'})
        b['durchwahlen'] = [{'leitung': 'l2', 'nummer': '+4930123458', 'ziel': '203'}, {'leitung': 'l4', 'nummer': '', 'ziel': '201'}]
        c = self.a.check(b)
        self.assertEqual(c['durchwahlen'][0], {'leitung': 'l2', 'nummer': '4930123458', 'ziel': '203'})
        ext, _ = self.a.render_extensions(c)
        self.assertIn('exten => 4930123458,1,Goto(ph-durchwahl,203,1)\n', ext)
        l4 = ext.split('[kfx-leitung-l4-in]')[1].split('\n[')[0]
        self.assertIn('exten => _X.,1,Goto(ph-durchwahl,201,1)\nexten => s,1,Goto(ph-durchwahl,201,1)', l4)
        self.assertIn('[ph-durchwahl]\nexten => 201,1,NoOp(Direktdurchwahl zu 201)', ext)
        self.assertIn(' same => n,Dial(PJSIP/203)\n', ext)
        self.assertIn('(besetzt),Busy(10)', ext)
        self.assertNotIn('exten => 4930123458', ext.split('[kfx-leitung-l1-in]')[0])
        self.assertEqual(self.a.check(beispiel())['durchwahlen'], [])
        self.assertNotIn('ph-durchwahl', self.a.render_extensions(self.a.check(beispiel()))[0])
        for falsch, text in (([{'leitung': 'l2', 'nummer': '4930123458', 'ziel': '299'}], 'Telefon wählen'),
                             ([{'leitung': 'l2', 'nummer': '4930123456', 'ziel': '201'}], 'gehört schon zu Telefon'),
                             ([{'leitung': 'l2', 'nummer': '', 'ziel': '201'}], 'Rufnummer angeben'),
                             ([{'leitung': 'l9', 'nummer': '4930123458', 'ziel': '201'}], 'Leitung unbekannt'),
                             ([{'leitung': 'l2', 'nummer': '4930123458', 'ziel': '201'}] * 2, 'gehört schon zu Direktdurchwahl 1'),
                             ([{'leitung': 'l2', 'nummer': str(4930123400 + i), 'ziel': '201'} for i in range(11)], 'Höchstens 10')):
            b2 = beispiel()
            b2['durchwahlen'] = falsch
            self.fehler(b2, text)

    def test_plus_nicht_doppelt(self):
        # voip2gsm mit Sprachmenü: nur die eigene Regel „_+X.“ bleibt (Asterisk meldete die zweite als „already in use“)
        t = ('; BEGIN voip2gsm\nexten => _+X.,1,Goto(00${EXTEN:1},1)\n; END voip2gsm\n'
             'exten => _XXX.,1,NoOp(KienzleFax Telefonie ausgehend)\n same => n,Set(KZF_OUT_ENDPOINT=kfx-leitung-l1)\n same => n,Goto(kienzlefon-outbound,${EXTEN},1)\n'
             'exten => _+X.,1,NoOp(KienzleFax Telefonie ausgehend)\n same => n,Set(KZF_OUT_ENDPOINT=kfx-leitung-l1)\n same => n,Set(KZF_OUT_CALLERID=4930123456)\n'
             ' same => n,Goto(kienzlefon-outbound,${EXTEN},1)\n; kienzlefon outbound routes end\n same => n,Hangup()\n')
        o = self.a.plus_doppelt_entfernen({'extensions-kfx-telefonie.conf': t})['extensions-kfx-telefonie.conf']
        self.assertEqual(o.count('exten => _+X.'), 1)
        bleibt = 'exten => _XXX.,1,NoOp(KienzleFax Telefonie ausgehend)\n same => n,Set(KZF_OUT_ENDPOINT=kfx-leitung-l1)\n'
        self.assertIn(bleibt + ' same => n,Goto(kienzlefon-outbound,${EXTEN},1)\n', o)
        self.assertIn('; kienzlefon outbound routes end\n same => n,Hangup()\n', o)
        ohne = t.replace('; BEGIN voip2gsm\nexten => _+X.,1,Goto(00${EXTEN:1},1)\n; END voip2gsm\n', '')
        self.assertEqual(self.a.plus_doppelt_entfernen({'extensions-kfx-telefonie.conf': ohne})['extensions-kfx-telefonie.conf'], ohne)

    def test_zwei_geraete(self):
        # Zwei Geräte je Nebenstelle (Wunsch des Nutzers 21.12.2026): zwei Anmeldungen, Dial ruft alle angemeldeten Geräte
        b = beispiel()
        b['nebenstellen'][0]['geraete'] = '2'
        c = self.a.check(b)
        self.assertEqual([x['geraete'] for x in c['nebenstellen']], [2, 1, 1])
        _, phone = self.a.render_pjsip(c)
        self.assertIn('[201]\ntype=aor\nmax_contacts=2\n', phone)
        self.assertIn('[202]\ntype=aor\nmax_contacts=1\n', phone)
        files = {'a.conf': 'Dial(PJSIP/201,120)\nDial(PJSIP/2011,120)\nDial(PJSIP/202,120)\nDial(PJSIP/201)\nDial(PJSIP/${EXTEN},${KF_QUEUE_RING_SECONDS})\n'
                           'Dial(PJSIP/${EXTEN}@kfx-leitung-l1,120)\n', 'b.txt': 'Dial(PJSIP/201,1)'}
        f = self.a.geraete_anwenden(files, c)['a.conf']
        alle = '${IF($["${PJSIP_DIAL_CONTACTS(201)}"=""]?PJSIP/201:${PJSIP_DIAL_CONTACTS(201)})}'
        self.assertIn(f'Dial({alle},120)\n', f)
        self.assertIn(f'Dial({alle})\n', f)
        self.assertIn('Dial(PJSIP/2011,120)', f)
        self.assertIn('Dial(PJSIP/202,120)', f)
        self.assertIn('Dial(${IF($["${PJSIP_DIAL_CONTACTS(${EXTEN})}"=""]?PJSIP/${EXTEN}:${PJSIP_DIAL_CONTACTS(${EXTEN})})},${KF_QUEUE_RING_SECONDS})', f)
        self.assertIn('Dial(PJSIP/${EXTEN}@kfx-leitung-l1,120)', f)
        self.assertEqual(self.a.geraete_anwenden(files, c)['b.txt'], files['b.txt'])
        self.assertIs(self.a.geraete_anwenden(files, self.a.check(beispiel())), files)

    def test_verschluesselt(self):
        # Telefon mit Port 5063: TLS-Transport, SRTP Pflicht, Snom bekommt Transport und SRTP (Wunsch des Nutzers 21.12.2026)
        b = beispiel()
        b['nebenstellen'][1]['port'] = 5063
        c = self.a.check(b)
        _, phone = self.a.render_pjsip(c)
        self.assertIn('[transport-kfx-phone-tls]\ntype=transport\nprotocol=tls\nbind=0.0.0.0:5063\n', phone)
        self.assertIn(f'cert_file={self.a.TLS_ORDNER / "anlage.crt"}', phone)
        teil = phone.split('[202]\ntype=endpoint')[1].split('\n[')[0]
        self.assertIn('transport=transport-kfx-phone-tls', teil)
        self.assertIn('media_encryption=sdes\nmedia_encryption_optimistic=no', teil)
        self.assertNotIn('media_encryption', phone.split('[201]\ntype=endpoint')[1].split('\n[')[0])
        _, ohne = self.a.render_pjsip(self.a.check(beispiel()))
        self.assertNotIn('transport-kfx-phone-tls', ohne)
        xml = self.a.snom_datei(c['nebenstellen'][1], [{'art': 'blf', 'ziel': '201', 'name': 'Empfang'}])
        self.assertIn('<user_host idx="1" perm="R">{{HOST}}:5063</user_host>', xml)   # Snom lehnt „;transport=tls“ im Registrar ab
        self.assertIn('<user_outbound idx="1" perm="R">sip:{{HOST}}:5063;transport=tls</user_outbound>', xml)
        self.assertIn('<user_srtp idx="1" perm="R">on</user_srtp>', xml)
        self.assertIn('<user_savp idx="1" perm="R">mandatory</user_savp>', xml)
        self.assertIn('201@{{HOST}}:5063;transport=tls;user=phone', xml)
        xml = self.a.snom_datei(c['nebenstellen'][0])
        self.assertIn('<user_savp idx="1" perm="R">off</user_savp>', xml)
        self.assertIn('<user_outbound idx="1" perm="R"></user_outbound>', xml)
        self.assertIn('<codec_priority_list idx="1" perm="R">pcma,pcmu,telephone-event</codec_priority_list>', xml)   # zentral nur alaw/ulaw, nie G.722
        self.assertNotIn('g722', xml)
        # Name des Angerufenen beim Rauswählen: nur mit PAI/RPID erfährt das Telefon ihn
        self.assertIn('send_pai=yes\nsend_rpid=yes\ntrust_id_outbound=yes\n', phone.split('[201]\ntype=endpoint')[1].split('\n[')[0])
        b['nebenstellen'][1]['port'] = 5061
        with self.assertRaises(self.a.Fehler):
            self.a.check(b)
        # Telefon mit Port 5063 bekommt die Stelle des Zertifikats, andere nicht (Meldung des Nutzers 23.12.2026: „Unbekannte Zertifikate“)
        xml = self.a.snom_datei(c['nebenstellen'][1], schluessel='ab' * 16)
        self.assertIn(f'<certificate url="http://{{{{IP}}}}:{self.a.PROV_PORT}/{"ab" * 16}/anlage-ca.der"/>', xml)
        self.assertNotIn('<certificates>', self.a.snom_datei(c['nebenstellen'][0], schluessel='ab' * 16))

    def test_zertifikat_der_anlage(self):
        import ssl
        from cryptography import x509
        ordner = self.tmp / 'tls'
        ordner.mkdir()
        (ordner / 'anlage.crt').write_text('alt')     # früheres, selbst unterschriebenes Zertifikat wird ersetzt
        (ordner / 'anlage.key').write_text('alt')
        namen = (['praxis.example.org'], ['192.0.2.5'])
        self.assertTrue(self.a.tls_zertifikat(ordner, namen))
        self.assertFalse(self.a.tls_zertifikat(ordner, namen))
        stelle = (ordner / 'anlage-ca.der').read_bytes()
        for f in ('anlage.key', 'anlage-ca.key'):
            self.assertEqual((ordner / f).stat().st_mode & 0o777, 0o600)
        self.assertTrue(self.a.tls_zertifikat(ordner, (['praxis.example.org'], ['192.0.2.5', '192.0.2.6'])))    # neue Adresse
        self.assertFalse(self.a.tls_zertifikat(ordner, namen))
        self.assertEqual((ordner / 'anlage-ca.der').read_bytes(), stelle)    # dieselbe Stelle: Telefone müssen nichts neu holen

        def verbinden(name: str) -> None:
            server = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            server.load_cert_chain(ordner / 'anlage.crt', ordner / 'anlage.key')
            kunde = ssl.create_default_context(cadata=stelle)
            kunde.verify_flags |= ssl.VERIFY_X509_STRICT
            a, b, c, d = (ssl.MemoryBIO() for _ in range(4))
            k, s = kunde.wrap_bio(a, b, server_hostname=name), server.wrap_bio(c, d, server_side=True)
            fertig = set()
            for _ in range(8):
                for wer in (k, s):
                    try:
                        wer.do_handshake()
                        fertig.add(wer)
                    except ssl.SSLWantReadError:
                        pass
                    c.write(b.read())
                    a.write(d.read())
            self.assertEqual(len(fertig), 2)
        for name in ('praxis.example.org', '192.0.2.5', '192.0.2.6'):
            verbinden(name)
        with self.assertRaises(ssl.SSLCertVerificationError):
            verbinden('192.0.2.7')
        # Namen und Adressen: aus dem Zertifikat der Basis und den eigenen Adressen, nie 127.x
        trie = self.tmp / 'fib_trie'
        trie.write_text('Local:\n  +-- 0.0.0.0/0 3 0 5\n     |-- 192.0.2.9\n        /32 host LOCAL\n     |-- 127.0.0.1\n        /32 host LOCAL\n'
                        '     |-- 192.0.2.255\n        /32 link BROADCAST\n')
        self.assertEqual(self.a.tls_namen(ordner / 'anlage.crt', trie), (['praxis.example.org'], ['192.0.2.5', '192.0.2.6', '192.0.2.9']))
        self.assertEqual(self.a.tls_namen(self.tmp / 'fehlt', trie), ([], ['192.0.2.9']))
        self.assertTrue(x509.load_der_x509_certificate(stelle).extensions.get_extension_for_class(x509.BasicConstraints).value.ca)

    def test_codecs_je_leitung(self):
        # Codecs je Leitung wählbar und in Reihenfolge (Wunsch des Nutzers 21.12.2026, voip2gsm kann G.722)
        b = beispiel()
        c = self.a.check(b)
        lid = c['leitungen'][0]['id']
        self.assertEqual(c['leitungen'][0]['codecs'], '')
        b['leitungen'][0]['codecs'] = 'G722, alaw,alaw'
        c = self.a.check(b)
        self.assertEqual(c['leitungen'][0]['codecs'], 'g722,alaw')
        self.assertIn('allow=g722,alaw\n', self.a.render_line(c['leitungen'][0], False))
        self.assertIn('allow=alaw,ulaw\n', self.a.render_line(c['leitungen'][0], True))   # Fax: immer alaw/ulaw
        self.assertEqual(self.a.codecs_von({'anbieter': 'voip2gsm', 'codecs': ''}, False), 'alaw,ulaw')
        self.assertEqual(self.a.codecs_von({'anbieter': '1und1', 'codecs': ''}, False), 'alaw,ulaw')   # G.722 in keiner Vorgabe mehr (23.12.2026)
        r = self.a.render_pjsip(self.a.check(beispiel()))
        self.assertNotIn('g722', r)
        self.assertEqual(self.a.codecs_von({'anbieter': 'voip2gsm', 'codecs': 'g722,alaw'}, False), 'g722,alaw')
        for falsch in ('g722', 'opus,alaw'):
            b['leitungen'][0]['codecs'] = falsch
            with self.assertRaises(self.a.Fehler):
                self.a.check(b)
        self.assertTrue(lid)
        b['leitungen'][0].update({'anbieter': 'voip2gsm', 'nummer': '4930123456', 'codecs': 'g722,alaw'})
        c = self.a.check(b)
        self.assertIn('allow=g722,alaw\n', self.a.render_line(c['leitungen'][0], False))   # voip2gsm mit HD (Angabe des Nutzers)

    def test_anmeldung_gruende(self):
        log = self.tmp / 'anmeldung.log'
        ev = ('[{z}] SECURITY[1] res_security_log.c: SecurityEvent="{a}",EventTV="x",Severity="Error",Service="PJSIP",EventVersion="1",'
              'AccountID="{k}",SessionID="y",LocalAddress="IPV4/UDP/192.0.2.1/5060",RemoteAddress="IPV4/UDP/{ip}/5062",Challenge="z"\n')
        log.write_text(ev.format(z='2026-12-21 10:00:00', a='ChallengeResponseFailed', k='201', ip='198.51.100.7')
                       + ev.format(z='2026-12-21 10:01:00', a='FailedACL', k='202', ip='198.51.100.8')
                       + ev.format(z='2026-12-21 10:02:00', a='InvalidAccountID', k='203', ip='198.51.100.9')
                       + ev.format(z='2026-12-21 10:03:00', a='SuccessfulAuth', k='203', ip='198.51.100.9')
                       + ev.format(z='2026-12-19 10:00:00', a='FailedACL', k='204', ip='198.51.100.10'))
        import datetime
        jetzt = datetime.datetime(2026, 12, 21, 12, 0).timestamp()
        g = self.a.anmeldung_gruende(jetzt, [log])
        self.assertEqual(sorted(g), ['201', '202'])
        self.assertEqual((g['201']['grund'], g['201']['adresse']), ('Passwort falsch', '198.51.100.7'))
        self.assertIn('Netz nicht erlaubt', g['202']['grund'])
        self.assertEqual(self.a.anmeldung_gruende(jetzt, [self.tmp / 'fehlt.log']), {})
        # Die Zugriffe der eigenen Dienste (AMI) verdrängen die Telefone nicht aus den gelesenen 256 KB; ältere Teile zählen mit
        ami = ('[2026-12-21 11:00:00] SECURITY[1] res_security_log.c: SecurityEvent="SuccessfulAuth",EventTV="x",Severity="Informational",Service="AMI",EventVersion="1",'
               'AccountID="praxisherz-web",SessionID="y",LocalAddress="IPV4/TCP/127.0.0.1/1",RemoteAddress="IPV4/TCP/127.0.0.1/4000"\n')
        neu = self.tmp / 'neu.log'
        neu.write_text(ami * 2000 + ev.format(z='2026-12-21 11:01:00', a='SuccessfulAuth', k='202', ip='198.51.100.8'))
        self.assertEqual(sorted(self.a.anmeldung_gruende(jetzt, [log, neu])), ['201'], 'spätere Anmeldung in der neuen Datei löscht den Grund in der alten')
        self.assertIn('\nanmeldung.log => security', self.a.base_files()['logger.conf'])
        self.assertIn('res_security_log', self.a.MODULES)

    def test_warteschlange(self):
        q, r = self.a.render_queues(self.a.check(beispiel()))
        self.assertIn('member => PJSIP/201,0,Empfang 1,PJSIP/201,no\nmember => PJSIP/202,1,Empfang 2,PJSIP/202,no\n', q)
        self.assertNotIn('PJSIP/203', q)
        self.assertIn('maxlen=6\n', q)
        self.assertIn('timeout=120\nretry=1\n', q)
        self.assertIn('announce-position=yes\n', q)
        self.assertIn('announce-to-first-user=no\n', q)      # freies Telefon: sofort klingeln, keine Ansage davor
        b = beispiel()
        b['warteschlange']['rufversuch'] = 45
        self.assertIn('timeout=45\n', self.a.render_queues(self.a.check(b))[0])
        for falsch in (5, 601, 'x'):
            b['warteschlange']['rufversuch'] = falsch
            with self.assertRaises(self.a.Fehler):
                self.a.check(b)
        self.assertEqual(r.splitlines()[-1], 'penaltychange => 20,,,1')

    def test_grunddateien_und_anwenden(self):
        self.a.grundgeruest()
        etc = self.tmp / 'asterisk' / 'etc'
        conf = (etc / 'asterisk.conf').read_text()
        self.assertIn(f'astetcdir => {etc}\n', conf)
        self.assertIn('astdatadir => /usr/share/asterisk\n', conf)
        manager = (etc / 'manager.conf').read_text()
        self.assertIn('bindaddr=127.0.0.1\n', manager)
        self.assertIn('[praxisherz-fax]\n', manager)
        secret = json.loads((self.tmp / 'ami.json').read_text())['secret']
        self.assertIn(f'secret={secret}\n', manager)
        self.a.grundgeruest()
        self.assertEqual(json.loads((self.tmp / 'ami.json').read_text())['secret'], secret)   # bleibt gleich
        self.assertEqual((etc / 'pjsip.conf').read_text(), '; Noch keine Leitung eingerichtet.\n')
        mods = (etc / 'modules.conf').read_text()
        self.assertIn('autoload=no\n', mods)
        self.assertIn('load => res_fax_spandsp.so\n', mods)
        self.assertNotIn('cdr_csv', mods)          # keine Anrufliste mit Rufnummern
        self.assertIn('messages.log => warning,error\n', (etc / 'logger.conf').read_text())
        r = self.a.anwenden(beispiel())
        self.assertEqual(sorted(r['geaendert']), sorted(['dnsmgr.conf', 'extensions.conf', 'extensions-kfx-telefonie.conf', 'pjsip.conf', 'pjsip-kfx-telefonie.conf',
                                                     'queuerules.conf', 'queuerules-kfx.conf', 'queues.conf', 'queues-kfx.conf',
                                                     'manager_kienzlefon_control.conf']))
        self.assertIn(f'#tryinclude "{etc}/extensions-kfx-telefonie.conf"', (etc / 'extensions.conf').read_text())   # /etc/asterisk ersetzt
        self.assertFalse(r['laeuft'])
        self.assertEqual(oct((etc / 'pjsip.conf').stat().st_mode & 0o777), '0o600')
        self.assertEqual((self.tmp / 'praxis.txt').read_text(), 'Praxis Dr. med. Erika Beispiel\n')
        self.assertTrue(json.loads((self.tmp / 'fax.json').read_text())['aktiv'])
        self.assertEqual(self.a.anwenden(beispiel())['geaendert'], [])
        b = beispiel()
        b['praxis'] = ''
        self.a.anwenden(b)
        self.assertEqual((self.tmp / 'praxis.txt').read_text(), 'Praxis Dr. med. Erika Beispiel\n')   # Haken ohne Praxisnamen

    def test_transportaenderung_erkannt(self):
        c = self.a.check(beispiel())
        p1 = ''.join(self.a.render_pjsip(c))
        c['nebenstellen'][0]['name'] = 'Empfang neu'
        self.assertEqual(self.a.transports(p1), self.a.transports(''.join(self.a.render_pjsip(c))))
        b = beispiel()
        b['leitungen'][0]['anbieter'] = '1und1-tls'
        self.assertNotEqual(self.a.transports(p1), self.a.transports(''.join(self.a.render_pjsip(self.a.check(b)))))

    def test_asterisk_ausgaben(self):
        reg = (' <Registration/ServerURI..............................>  <Auth....................>  <Status.......>\n'
               '==========================================================================================\n'
               ' kfx-leitung-l1-registration/sip:sip.1und1.de            kfx-leitung-l1-auth        Registered        (exp. 112s)\n'
               ' kfx-leitung-l2-registration/sip:sip.plusnet.de          kfx-leitung-l2-auth        Rejected\n')
        self.assertEqual(self.a.parse_registrations(reg), {'l1': 'Registered', 'l2': 'Rejected'})
        con = ('  Contact:  <Aor/ContactUri..........................> <Hash....> <Status> <RTT(ms)..>\n'
               '  Contact:  201/sip:201@192.0.2.21:5060;ob              4d6f3a2c1b Avail        12.345\n'
               '  Contact:  kfx-leitung-l1-aor/sip:sip.1und1.de         0a1b2c3d4e NonQual       nan\n')
        self.assertEqual(self.a.parse_contacts(con), {'201': 'Avail'})

    def test_pflege(self):
        log = self.tmp / 'asterisk' / 'log'
        log.mkdir(parents=True)
        (log / 'messages.log.alt').write_text('x')
        (log / 'messages.log').write_text('x')
        old = 1_000_000_000
        os.utime(log / 'messages.log.alt', (old, old))
        self.assertEqual(self.a.pflege(), 1)
        self.assertTrue((log / 'messages.log').exists())

    def test_anmeldungen_im_arbeitsspeicher(self):
        ram = self.tmp / 'ram' / self.tmp.name
        ram.mkdir(parents=True)
        log = self.tmp / 'asterisk' / 'log'
        log.mkdir(parents=True)
        with mock.patch.dict(os.environ, {'PRAXISHERZ_FLUECHTIG': str(ram.parent)}):
            conf = self.a.base_files()['logger.conf']
            self.assertIn(f'\n{ram}/anmeldung.log => security\n', conf)
            self.assertIn('\nmessages.log => warning,error\n', conf, 'Warnungen und Fehler bleiben auf der Platte')
            # Obergrenze: zusammen höchstens ANMELDUNG_MAX, das Neueste bleibt und die laufende Datei beginnt von vorn
            datei = ram / 'anmeldung.log'
            zeile = b'x' * 99 + b'\n'
            with open(datei, 'ab', buffering=0) as asterisk:                          # Asterisk hält sie offen und hängt nur an
                for n in range(6):
                    asterisk.write(zeile * 25000 + b'Stand %d\n' % n)
                    self.a.anmeldung_begrenzen()
                    self.assertEqual(datei.stat().st_size, 0)
                    self.assertLessEqual(sum(p.stat().st_size for p in ram.iterdir()), self.a.ANMELDUNG_MAX)
                asterisk.write(b'weiter\n')
            self.assertEqual(datei.read_bytes(), b'weiter\n')
            teile = self.a.anmeldung_dateien()
            self.assertEqual((len(teile), teile[-1]), (2, datei))
            self.assertTrue(teile[0].read_bytes().startswith(b'x' * 99 + b'\n') and teile[0].read_bytes().endswith(b'Stand 5\n'))
            self.assertEqual(teile[0].stat().st_mode & 0o777, 0o600)
            klein = datei.stat().st_mtime_ns
            self.a.anmeldung_begrenzen()
            self.assertEqual((datei.stat().st_mtime_ns, len(self.a.anmeldung_dateien())), (klein, 2), 'nichts zu tun: nichts geschrieben')
            # Kein Platz im Arbeitsspeicher: Die Grenze gilt trotzdem
            datei.write_bytes(zeile * 25000)
            with mock.patch.object(self.a.os, 'open', side_effect=OSError(28, 'voll')):
                self.a.anmeldung_begrenzen()
            self.assertEqual(datei.stat().st_size, 0)
            # 2 Tage: frühere Teile enden mit dem täglichen Wechsel; Warnungen und Fehler bleiben 7 Tage
            now = time.time()
            for p, tage in ((teile[0], 1), (ram / 'anmeldung.log.1', 0.5), (log / 'messages.log.1', 6), (log / 'messages.log.2', 8), (log / 'anmeldung.log.1', 3)):
                p.write_text('x')
                os.utime(p, (now - tage * 86400, now - tage * 86400))
            with mock.patch.object(self.a, 'running', return_value=True), mock.patch.object(self.a, 'rx', return_value=(0, '')) as rx:
                self.a.pflege(now=now)
            rx.assert_called_with('logger rotate')
            self.assertEqual(sorted(p.name for p in ram.iterdir()), ['anmeldung.log', 'anmeldung.log.1'])
            self.assertEqual([p.name for p in log.iterdir()], ['messages.log.1'])
            # Ohne Ordner im Arbeitsspeicher (oder ohne Recht dort): bei den übrigen Protokollen, mit derselben Grenze
            shutil.rmtree(ram)
            self.assertIn('\nanmeldung.log => security\n', self.a.base_files()['logger.conf'])
            (log / 'anmeldung.log').write_bytes(zeile * 25000)
            self.a.anmeldung_begrenzen()
            self.assertEqual((log / 'anmeldung.log').stat().st_size, 0)
        for dienst in ('asterisk', 'ereignisse', 'pflege'):
            text = (LIB.parents[1] / 'systemd' / f'praxisherz-telefon-{dienst}.service').read_text()
            self.assertRegex(text, r'(?m)^ReadWritePaths=.* -/run/praxisherz/telefon( |$)')
            self.assertRegex(text, r'(?m)^UMask=00[27]7$', 'das Protokoll liest nur der eigene Benutzer oder seine Gruppe')

    @unittest.skipUnless(os.path.exists('/usr/sbin/asterisk'), 'Asterisk fehlt')
    def test_anmeldungen_mit_echter_anlage(self):
        """Asterisk schreibt in den Arbeitsspeicher, hängt nach dem Kürzen richtig an und wechselt die Datei am Tagesende."""
        import socket
        ram = self.tmp / 'ram' / self.tmp.name
        ram.mkdir(parents=True)
        umgebung = {**os.environ, 'PRAXISHERZ_FLUECHTIG': str(ram.parent), 'PRAXISHERZ_DATEN': str(self.tmp)}
        with mock.patch.dict(os.environ, umgebung), mock.patch.object(self.a, 'ASTERISK', '/usr/sbin/asterisk'):
            self.a.grundgeruest()
            with socket.socket() as frei:
                frei.bind(('127.0.0.1', 0))
                port = frei.getsockname()[1]
            manager = self.a.ETC / 'manager.conf'
            manager.write_text(manager.read_text().replace(f'port={self.a.AMI_PORT}', f'port={port}'))
            p = subprocess.Popen(['/usr/sbin/asterisk', '-f', '-n', '-C', str(self.a.ETC / 'asterisk.conf')], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            try:
                datei = ram / 'anmeldung.log'

                def anmelden(name):
                    ende = time.time() + 60
                    while True:
                        try:
                            with socket.create_connection(('127.0.0.1', port), timeout=5) as s:
                                s.sendall(f'Action: Login\r\nUsername: {name}\r\nSecret: x\r\n\r\n'.encode())
                                while s.recv(1000):
                                    pass
                        except OSError:
                            pass
                        for _ in range(10):
                            if datei.is_file() and name.encode() in datei.read_bytes():
                                return
                            time.sleep(0.1)
                        self.assertLess(time.time(), ende, 'nichts im Protokoll der Anmeldungen')
                anmelden('erster')
                self.assertEqual(list((self.tmp / 'asterisk' / 'log').glob('anmeldung*')), [])
                with mock.patch.object(self.a, 'ANMELDUNG_TEIL', 100):
                    self.a.anmeldung_begrenzen()
                anmelden('zweiter')
                self.assertNotIn(b'\0', datei.read_bytes(), 'kein Loch nach dem Kürzen')
                self.assertNotIn(b'erster', datei.read_bytes())
                vorher = len(self.a.anmeldung_dateien())
                self.a.pflege()
                anmelden('dritter')
                self.assertNotIn(b'zweiter', datei.read_bytes())
                self.assertGreater(len(self.a.anmeldung_dateien()), vorher - 1)
                self.assertIn(b'zweiter', b''.join(x.read_bytes() for x in self.a.anmeldung_dateien()))
            finally:
                p.terminate()
                p.wait(30)

    def test_pflege_wartende_anrufe(self):
        """Steht die Umwandlung tagelang, geht keine Aufnahme vor der Bearbeitung verloren; Erledigtes und Gelöschtes bleibt nicht ewig liegen."""
        now = time.time()
        spool, vorgaenge = self.tmp / 'kienzlefon' / 'spool', self.tmp / 'kienzlefon' / 'vorgaenge'
        vorgaenge.mkdir(parents=True)
        cid = {n: time.strftime('%Y%m%d_%H%M%S', time.localtime(now - 20 * 86400 + n)) + f'_00000{n}' for n in range(6)}

        def anruf(n: int, ort: str, angezeigt: bool, anliegen: bool, status: str = 'neu') -> Path:
            d = spool / ort / cid[n]
            (d / 'audio').mkdir(parents=True)
            (d / 'audio' / 'anliegen.wav').write_bytes(b'x')
            (d / 'call.json').write_text('{}')
            if angezeigt:
                (d / 'angezeigt').touch()
            if anliegen:
                (vorgaenge / f'{cid[n]}.json.enc').write_text('{}')
                (vorgaenge / f'{cid[n]}.stand.json').write_text(json.dumps({'status': status}))
            return d
        nie_gezeigt, offen, erledigt = anruf(0, 'queue', False, False), anruf(1, 'queue', True, True, 'bearbeitung'), anruf(2, 'processing', True, False)
        fertig_neu, fertig_bearbeitet, fehler_neu = anruf(3, 'ready', True, True), anruf(4, 'ready', True, True, 'bearbeitung'), anruf(5, 'error', True, True)
        self.a.pflege(now=now)
        self.assertEqual([d.exists() for d in (nie_gezeigt, offen, erledigt, fertig_neu, fertig_bearbeitet, fehler_neu)], [True, True, False, True, True, True])
        text = vorgaenge / 'text'
        text.mkdir()
        spaet = anruf(2, 'ready', False, False)                               # nach langer Pause fertig geworden, noch kein Anliegen
        (text / f'{cid[2]}.json.enc').write_text('{}')
        (vorgaenge / 'erledigt').mkdir()
        (vorgaenge / f'{cid[4]}.json.enc').rename(vorgaenge / 'erledigt' / f'{cid[4]}.json.enc')
        self.a.pflege(now=now)
        self.assertEqual([spaet.exists(), fertig_bearbeitet.exists()], [True, False])
        self.assertTrue((offen / 'call.json').is_file())                     # der Worker braucht sie noch

    def test_pflege_punkt_auf_der_liste(self):
        """Steht der Punkt eines erledigten Anliegens noch auf der Liste für den nächsten Kontakt, bleibt es, bis er weg ist – höchstens 30 Tage."""
        now, ordner = time.time(), self.tmp / 'kienzlefon' / 'vorgaenge' / 'erledigt'
        ordner.mkdir(parents=True)
        for nr, liste in ((1, {'stand': 'offen', 'marke': '1.1'}), (2, {'stand': 'erledigt', 'marke': '2.2'}), (3, None)):
            name = f'20261201_080000_00000{nr}'
            (ordner / f'{name}.json.enc').write_text('{}')
            (ordner / f'{name}.stand.json').write_text(json.dumps({'liste': liste}))
            for f in ordner.glob(f'{name}.*'):
                os.utime(f, (now - 8 * 86400,) * 2)
        self.a.pflege(now=now)
        self.assertEqual(sorted(p.name for p in ordner.iterdir()), ['20261201_080000_000001.json.enc', '20261201_080000_000001.stand.json'])
        self.a.pflege(now=now + 23 * 86400)
        self.assertEqual(list(ordner.iterdir()), [])

    def test_pflege_wahlprotokoll(self):
        """Die Wahlprotokolle von Kienzlefon (mit Rufnummern) wachsen nicht unbegrenzt: Frist und Obergrenze, Rechte bleiben."""
        import datetime
        kzf = self.tmp / 'kienzlefon'
        kzf.mkdir(parents=True, exist_ok=True)
        now = time.time()

        def zeile(tage: float, nr: str) -> str:
            zeit = datetime.datetime.fromtimestamp(now - tage * 86400, datetime.timezone(datetime.timedelta(hours=1))).isoformat(timespec='seconds')
            return json.dumps({'zeit': zeit, 'caller_id': '201', 'gewaehlt': nr, 'freigegeben': True, 'normalisiert': nr, 'grund': ''}) + '\n'
        wahl = kzf / 'telefonie-audit.jsonl'
        alt = zeile(400, '0301234501') + zeile(31, '0301234502') + 'kaputt\n' + '{"ohne": "zeit"}\n[1]\n'
        wahl.write_text(alt + zeile(29, '0301234503') + zeile(0.1, '0301234504'), encoding='utf-8')
        os.chmod(wahl, 0o640)
        ansagen = kzf / 'ansagen-ivr-audit.jsonl'
        ansagen.write_text(zeile(90, '0301234505'), encoding='utf-8')
        frisch = kzf / 'frisch.jsonl'
        frisch.write_text(zeile(1, '0301234506'), encoding='utf-8')
        self.assertEqual(self.a.pflege(now=now), 6)
        text = wahl.read_text(encoding='utf-8')
        self.assertEqual([json.loads(z)['gewaehlt'] for z in text.splitlines()], ['0301234503', '0301234504'])
        self.assertEqual(wahl.stat().st_mode & 0o777, 0o640)
        self.assertEqual(ansagen.read_text(encoding='utf-8'), '')
        self.assertEqual(self.a.pflege(now=now), 0)                                   # nichts mehr zu tun: Datei bleibt, wie sie ist
        self.assertEqual(sorted(x.name for x in kzf.iterdir()), ['ansagen-ivr-audit.jsonl', 'frisch.jsonl', 'telefonie-audit.jsonl'])
        # Obergrenze: die neuesten Zeilen bleiben
        wahl.write_text(''.join(zeile(1, f'03012345{i:02d}') for i in range(30)), encoding='utf-8')
        self.assertEqual(self.a.protokoll_kuerzen(wahl, now - 30 * 86400, hoechstens=10), 20)
        self.assertEqual([json.loads(z)['gewaehlt'] for z in wahl.read_text(encoding='utf-8').splitlines()], [f'03012345{i:02d}' for i in range(20, 30)])
        # Fehlende Datei und Verweis: nichts tun
        self.assertEqual(self.a.protokoll_kuerzen(kzf / 'fehlt.jsonl', now), 0)
        ziel = self.tmp / 'fremd.jsonl'
        ziel.write_text(zeile(400, '0301234507'), encoding='utf-8')
        (kzf / 'verweis.jsonl').symlink_to(ziel)
        self.assertEqual(self.a.protokoll_kuerzen(kzf / 'verweis.jsonl', now), 0)
        self.assertIn('0301234507', ziel.read_text(encoding='utf-8'))

    FRISTEN = {'erledigt': 7, 'papierkorb': 7, 'ton': 14, 'wahlprotokoll': 30}
    ALTER = (1, 9, 20, 50, 300)

    def _rest(self, werte, ruht=False) -> dict:
        """Je Frist Daten in jedem Alter frisch anlegen, Pflege laufen lassen; liefert je Frist, welche Alter übrig sind."""
        import datetime
        now, kzf = time.time(), self.tmp / 'kienzlefon'
        shutil.rmtree(kzf, ignore_errors=True)
        for ort in ('erledigt', 'papierkorb'):
            (kzf / 'vorgaenge' / ort).mkdir(parents=True)
            for t in self.ALTER:
                for e in ('json.enc', 'stand.json', 'kommentare'):
                    f = kzf / 'vorgaenge' / ort / f'20261201_080000_{t:06d}.{e}'
                    f.write_text('{}')
                    os.utime(f, (now - t * 86400,) * 2)
        for t in self.ALTER:
            d = kzf / 'spool' / 'ready' / (time.strftime('%Y%m%d_%H%M%S', time.localtime(now - t * 86400)) + f'_{t:06d}')
            (d / 'audio').mkdir(parents=True)
            (d / 'audio' / 'anliegen.wav').write_bytes(b'x')
        zeit = {t: datetime.datetime.fromtimestamp(now - t * 86400, datetime.timezone.utc).isoformat() for t in self.ALTER}
        (kzf / 'telefonie-audit.jsonl').write_text(''.join(json.dumps({'zeit': z, 't': t}) + '\n' for t, z in zeit.items()))
        with attrappe(werte, ruht):
            self.a.pflege(now=now)
        o = {n: sorted({int(f.name.split('.')[0][-6:]) for f in (kzf / 'vorgaenge' / n).iterdir()}) for n in ('erledigt', 'papierkorb')}
        o['ton'] = sorted(int(d.name[-6:]) for d in (kzf / 'spool' / 'ready').iterdir())
        o['wahlprotokoll'] = [json.loads(z)['t'] for z in (kzf / 'telefonie-audit.jsonl').read_text().splitlines()]
        return o

    def _soll(self, **anders) -> dict:
        return {n: [t for t in self.ALTER if t < anders.get(n, v)] for n, v in self.FRISTEN.items()}

    def test_loeschfristen(self):
        """Kein Wert, kürzer, länger, unbegrenzt: Jede Frist wirkt nur auf ihre Daten."""
        self.assertEqual(self._rest({}), self._soll())
        for name, kurz in (('erledigt', 7), ('papierkorb', 2), ('ton', 2), ('wahlprotokoll', 5)):
            for wert, gilt in ((kurz, kurz), (100, 100), (0, 9999)):
                with self.subTest(f'{name} {wert}'):
                    self.assertEqual(self._rest({f'telefon.{name}': wert}), self._soll(**{name: gilt}))
        self.assertEqual(self._rest({'telefon.erledigt': 1}), self._soll(), 'nie unter der Untergrenze')
        # Kürzen gilt erst ab dem beschlossenen Zeitpunkt
        self.assertEqual(self._rest({'telefon.ton': {'wert': 2, 'ab': int(time.time()) + 3600, 'vorher': None}}), self._soll())

    def test_loeschfristen_im_zweifel_nichts(self):
        alles = self._soll(**dict.fromkeys(self.FRISTEN, 9999))
        for name, werte, ruht in (('fehlt', None, False), ('kaputt', '{"fristen":', False), ('ohne Fristen', '{}', False), ('ruht', {}, True),
                                  ('ungültig', {f'telefon.{n}': {'wert': '7', 'ab': 0, 'vorher': None} for n in self.FRISTEN}, False)):
            with self.subTest(name):
                self.assertEqual(self._rest(werte, ruht), alles)

    def test_wahlprotokoll_lange_frist_kuerzt_nicht_nach_zeilen(self):
        with mock.patch.object(self.a, 'WAHLPROTOKOLL_ZEILEN', 2):
            self.assertEqual(self._rest({'telefon.wahlprotokoll': 365})['wahlprotokoll'], list(self.ALTER))

    def test_status_wenige_aufrufe(self):
        """Der Zustand kostet höchstens vier Aufrufe von Asterisk; läuft die Anlage nicht, nur einen."""
        aufrufe = []
        antworten = {'pjsip show registrations': ' kfx-leitung-l1-registration/sip:sip.example.invalid   kfx-leitung-l1-auth   Registered\n',
                     'pjsip show contacts': '  Contact:  201/sip:201@192.0.2.21:5060;ob              4d6f3a2c1b Avail        12.345\n',
                     'core show channels count': '2 active channels\n1 active call\n', 'queue show praxis': 'praxis has 3 calls (max 5)\n'}
        echt = self.a.rx
        try:
            self.a.rx = lambda befehl, timeout=8: (aufrufe.append(befehl), (0, antworten[befehl]))[1]
            self.assertEqual(self.a.status(), {'laeuft': True, 'leitungen': {'l1': 'Registered'}, 'gruende': {}, 'telefone': {'201': 'Avail'},
                                               'adressen': {'201': '192.0.2.21:5060'}, 'gespraeche': 1, 'wartend': 3, 'abgelehnt': {}})
            self.assertEqual(len(aufrufe), 4)
            aufrufe.clear()
            self.a.rx = lambda befehl, timeout=8: (aufrufe.append(befehl), (1, 'Unable to connect to remote asterisk'))[1]
            self.assertEqual(self.a.status(), {'laeuft': False})
            self.assertEqual(len(aufrufe), 1)
        finally:
            self.a.rx = echt

    def test_aufruf_ueber_stdin(self):
        env = {**os.environ, 'PRAXISHERZ_DATEN': str(self.tmp), 'PRAXISHERZ_ASTERISK': '/bin/false'}
        r = subprocess.run([sys.executable, '-B', str(LIB), 'pruefen'], input=json.dumps(beispiel()), capture_output=True, text=True, env=env)
        self.assertEqual((r.returncode, json.loads(r.stdout)), (0, {'ok': True}))
        b = beispiel()
        b['nebenstellen'][0]['nummer'] = '110'
        r = subprocess.run([sys.executable, '-B', str(LIB), 'pruefen'], input=json.dumps(b), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 1)
        self.assertIn('Notrufe', json.loads(r.stdout)['fehler'])
        r = subprocess.run([sys.executable, '-B', str(LIB), 'status'], capture_output=True, text=True, env=env)
        self.assertEqual(json.loads(r.stdout), {'laeuft': False})


class KienzlefonBruecke(unittest.TestCase):
    """Sprachmenü: Kienzlefon 2.7 setzt auf die Dateien der Anlage auf; feste Pfade werden durch die des Moduls ersetzt."""

    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp())
        self.a = load(self.tmp)
        os.environ['PRAXISHERZ_PROGRAMM'] = str(HERE.parent)
        self.a.PROGRAM = HERE.parent
        self.a.KZF_SOURCE = HERE.parent / 'kienzlefon'
        self.a.KZF_BIN = HERE.parent / 'lib' / 'kzf-bin'
        p = mock.patch.dict(os.environ, {'PRAXISHERZ_PATIENTEN_ORDNER': str(self.tmp / 'zentral')})   # Patientenverzeichnis der Basis
        p.start()
        self.addCleanup(p.stop)
        frist = attrappe({})
        frist.__enter__()
        self.addCleanup(frist.__exit__, None, None, None)

    def tearDown(self):
        subprocess.run(['rm', '-r', '--', str(self.tmp)], check=False)

    def cfg(self, aktiv=True, tts='piper'):
        b = beispiel()
        b['kienzlefon'] = {'aktiv': aktiv, 'tts': tts}
        return b

    def test_pruefung(self):
        b = self.cfg()
        b['telefon'] = {}
        with self.assertRaises(self.a.Fehler):
            self.a.check(b)
        with self.assertRaises(self.a.Fehler):
            self.a.check(self.cfg(tts='espeak'))
        self.assertEqual(self.a.check(beispiel())['kienzlefon'], {'aktiv': False, 'tts': 'piper', 'wartemusik': 'klingelzeichen', 'whisper_genau': False, 'rufgruppen': False,
                         'klingeln': {'art': '', 'reihe': [{'nummer': '201', 'sekunden': 20}, {'nummer': '202', 'sekunden': 20}], 'weiter': False},
                         'google': {'schluessel': '', 'stimme': 'de-DE-Chirp3-HD-Enceladus', 'tempo': 0.93},
                         'einfach': {'an': True, 'tasten': {'rezept': '1', 'termin': '2', 'praxis': '3', 'fach': '9'}, 'texte': {}}, 'akut': {'texte': {}}})
        b = self.cfg()
        b['kienzlefon']['wartemusik'] = 'radio'
        with self.assertRaises(self.a.Fehler):
            self.a.check(b)
        with self.assertRaises(self.a.Fehler) as e:
            self.a.check(self.cfg(tts='google'))
        self.assertIn('Google-Schlüssel', str(e.exception))
        for bad in ({'schluessel': 'kurz'}, {'schluessel': 'A' * 30, 'tempo': '3'}, {'schluessel': 'A' * 30, 'stimme': 'x; rm'}):
            b = self.cfg(tts='google')
            b['kienzlefon']['google'] = bad
            with self.assertRaises(self.a.Fehler):
                self.a.check(b)
        b = self.cfg()
        b['nebenstellen'][1]['nummer'] = '205'
        with self.assertRaises(self.a.Fehler) as e:
            self.a.check(b)
        self.assertIn('fortlaufend', str(e.exception))
        b = self.cfg()
        for x in b['nebenstellen']:
            x['warteschlange'] = False
        with self.assertRaises(self.a.Fehler) as e:
            self.a.check(b)
        self.assertIn('mindestens ein Telefon', str(e.exception))

    def test_klingeln(self):
        """Rufgruppen → Klingeln: nacheinander mit eigener Reihenfolge und Sekunden je Telefon (Wunsch des Nutzers 14.12.2026)."""
        b = self.cfg()
        b['kienzlefon']['rufgruppen'] = True
        b['kienzlefon']['klingeln'] = {'art': 'nacheinander', 'reihe': [{'nummer': '202', 'sekunden': 10}, {'nummer': '999', 'sekunden': 7},
                                                                        {'nummer': '201', 'sekunden': '15'}, {'nummer': '202', 'sekunden': 30}]}
        k = self.a.check(b)['kienzlefon']['klingeln']
        self.assertEqual(k, {'art': 'nacheinander', 'reihe': [{'nummer': '202', 'sekunden': 10}, {'nummer': '201', 'sekunden': 15}], 'weiter': False})
        self.assertEqual(self.a.klingeln_zeiten(k), [('202', 0, 10), ('201', 10, 25)])
        self.assertEqual(self.a.klingeln_zeiten({**k, 'weiter': True}), [('202', 0, 25), ('201', 10, 25)])
        for falsch in ({'art': 'wild'}, {'art': 'nacheinander', 'reihe': [{'nummer': '201', 'sekunden': 2}]},
                       {'art': 'nacheinander', 'reihe': [{'nummer': '201', 'sekunden': 'x'}]}):
            b['kienzlefon']['klingeln'] = falsch
            with self.assertRaises(self.a.Fehler):
                self.a.check(b)
        # Anwenden: Warteschlange mit einem Rufversuch über die ganze Reihe, Rufversuch von Kienzlefon über ph-klingeln.
        b['kienzlefon']['klingeln'] = {'art': 'nacheinander', 'reihe': [{'nummer': '202', 'sekunden': 10}, {'nummer': '201', 'sekunden': 15}]}
        self.a.anwenden(b)
        etc = self.tmp / 'asterisk' / 'etc'
        self.assertIn('timeout=25\nretry=1\n', (etc / 'queues-kfx.conf').read_text())
        ivr = (etc / 'extensions-kienzlefon.conf').read_text()
        self.assertNotIn(self.a.KLINGELN_DIAL_ALT + '\n same => n,Hangup()', ivr)
        self.assertIn(self.a.KLINGELN_DIAL_NEU, ivr)
        self.assertIn('exten => 202,1,Gosub(ph-klingeln-fenster,s,1(0,10))', ivr)
        self.assertIn('exten => 201,1,Gosub(ph-klingeln-fenster,s,1(10,25))', ivr)
        self.assertIn('kienzlefon-queue-dispatch,enter,--config,', ivr)
        self.assertIn('--ring,25,--retry,1', ivr)
        # Gleichzeitig: Rufversuch aus der Einstellung (Vorgabe 120 Sekunden), kein Umweg.
        b['kienzlefon']['klingeln']['art'] = 'gleichzeitig'
        self.a.anwenden(b)
        self.assertIn('timeout=120\n', (etc / 'queues-kfx.conf').read_text())
        self.assertNotIn('ph-klingeln', (etc / 'extensions-kienzlefon.conf').read_text())

    def test_privatpatient_mit_bild(self):
        b = beispiel()
        self.assertNotIn('ph-klingelton', self.a.render(self.a.check(b))['extensions-kfx-telefonie.conf'])
        b['provisionierung'] = {'privat': 'bild'}
        files = self.a.klingelton_anwenden({'extensions-a.conf': ' same => n,Queue(praxis,,,,600)\n'}, self.a.check(b))
        self.assertIn('Set(__PH_RUF=)\n same => n,Queue(praxis,b(ph-klingelton^s^1),,,600)', files['extensions-a.conf'])   # Klingelton bleibt unverändert
        self.assertIn('PJSIP_HEADER(add,Call-Info)=<${PH_BILD}>\\;purpose=icon', files['extensions-kfx-telefonie.conf'])
        b['provisionierung'] = {'privat': 'x'}
        with self.assertRaises(self.a.Fehler):
            self.a.check(b)

    def test_klingelton_je_rufgruppe(self):
        """Klingelton für Normal und ROT (Wunsch des Nutzers 19.12.2026): Anrufe tragen Alert-Info, die Telefone ordnen den Klingelton zu."""
        b = self.cfg()
        b['klingelton'] = {'normal': 'silent', 'rot': 'Ringer3'}
        c = self.a.check(b)
        self.assertEqual(c['klingelton'], {'normal': 'silent', 'rot': 'Ringer3'})
        self.a.anwenden(b)
        etc = self.tmp / 'asterisk' / 'etc'
        ivr = (etc / 'extensions-kienzlefon.conf').read_text()
        self.assertIn(self.a.KLINGELN_DIAL_ALT[:-1] + ',b(ph-klingelton^s^1))', ivr)
        self.assertIn(' same => n,Set(__PH_RUF=normal)\n same => n,Queue(praxis', ivr)
        self.assertIn(' same => n,Set(__PH_RUF=rot)\n same => n,Queue(kienzlefon-sonder', ivr)
        self.assertNotIn(self.a.KLINGELN_DIAL_ALT + '\n', ivr)
        tel = (etc / 'extensions-kfx-telefonie.conf').read_text()
        self.assertIn('[ph-klingelton]', tel)
        self.assertIn('Set(PJSIP_HEADER(add,Alert-Info)=<http://127.0.0.1>\\;info=praxis-${PH_RUF})', tel)
        xml = self.a.snom_datei(c['nebenstellen'][0], [], '', '', c['klingelton'])
        self.assertIn('<call_waiting perm="">on</call_waiting>', xml)   # Anklopfen an: Taste 9 (ROT) klingelt auch im Gespräch
        # Wählen vom PC: Telefon nimmt den Anruf der Anlage selbst an (Vorgabe an, je Telefon abschaltbar)
        self.assertIn('<intercom_enabled perm="">on</intercom_enabled>', xml)
        self.assertIn('<answer_after_policy perm="">always</answer_after_policy>', xml)
        # Weiterverbinden: Vorgabe mit Ankündigung, einstellbar direkt
        self.assertIn('<transfer_dialing_on_transfer perm="">attended</transfer_dialing_on_transfer>', xml)
        self.assertIn('<quick_transfer perm="">attended</quick_transfer>', xml)
        blind = self.a.snom_datei(c['nebenstellen'][0], [], '', '', c['klingelton'], weiterverbinden='direkt')
        self.assertIn('<transfer_dialing_on_transfer perm="">blind</transfer_dialing_on_transfer>', blind)
        self.assertIn('<quick_transfer perm="">blind</quick_transfer>', blind)
        b2 = beispiel()
        b2['provisionierung'] = {'weiterverbinden': 'direkt'}
        self.assertEqual(self.a.check(b2)['provisionierung']['weiterverbinden'], 'direkt')
        self.assertEqual(self.a.check(beispiel())['provisionierung']['weiterverbinden'], 'angekuendigt')
        b2['provisionierung'] = {'weiterverbinden': 'egal'}
        with self.assertRaises(self.a.Fehler):
            self.a.check(b2)
        aus = self.a.snom_datei({**c['nebenstellen'][0], 'direkt': False}, [], '', '', c['klingelton'])
        self.assertIn('<intercom_enabled perm="">off</intercom_enabled>', aus)
        self.assertIn('<answer_after_policy perm="">off</answer_after_policy>', aus)
        self.assertTrue(c['nebenstellen'][0]['direkt'])
        self.assertIn('<alert_group_ring_text perm="R">praxis-normal</alert_group_ring_text>\n    <alert_group_ring_sound perm="R">silent</alert_group_ring_sound>', xml)
        self.assertIn('<alert_external_ring_sound perm="R">Ringer3</alert_external_ring_sound>', xml)
        # Nur ROT: Normal bleibt unverändert (PH_RUF leer, kein Alert-Info)
        b['klingelton'] = {'normal': 'standard', 'rot': 'Ringer2'}
        self.a.anwenden(b)
        ivr = (etc / 'extensions-kienzlefon.conf').read_text()
        self.assertIn(' same => n,Set(__PH_RUF=)\n same => n,Queue(praxis', ivr)
        self.assertNotIn('alert_group', self.a.snom_datei(c['nebenstellen'][0], [], '', '', self.a.check(b)['klingelton']))
        # Ohne Einstellung: nichts geändert
        b['klingelton'] = {}
        self.a.anwenden(b)
        self.assertNotIn('PH_RUF', (etc / 'extensions-kienzlefon.conf').read_text())
        self.assertNotIn('ph-klingelton', (etc / 'extensions-kfx-telefonie.conf').read_text())
        b['klingelton'] = {'normal': 'laut'}
        with self.assertRaises(self.a.Fehler):
            self.a.check(b)

    def test_toml_set(self):
        t = '[a]\n# Kommentar\nx = 1\n\n[b]\ny = "z"\n'
        t = self.a.toml_set(t, 'a', 'x', 5)
        t = self.a.toml_set(t, 'b', 'y', 'neu "q"')
        t = self.a.toml_set(t, 'c', 'w', True)
        self.assertEqual(t, '[a]\n# Kommentar\nx = 5\n\n[b]\ny = "neu \\"q\\""\n\n[c]\nw = true\n')
        t = self.a.toml_set('[w]\nf = {}\n', 'w', 'f', {'kfx-leitung-l1': 'national'})
        self.assertEqual(t, '[w]\nf = { "kfx-leitung-l1" = "national" }\n')
        self.assertEqual(self.a.toml_set(t, 'w', 'f', {}), '[w]\nf = {}\n')

    def test_google_konfiguration(self):
        b = self.cfg(tts='google')
        b['kienzlefon']['google'] = {'schluessel': 'AIza' + 'x' * 35, 'stimme': 'de-DE-Chirp3-HD-Achernar', 'tempo': '1,1'}
        self.a.anwenden(b)
        conf = self.tmp / 'kienzlefon' / 'google-tts.conf'
        self.assertEqual(conf.read_text().splitlines()[1:], ['API_KEY=AIza' + 'x' * 35, 'VOICE=de-DE-Chirp3-HD-Achernar', 'LANG=de-DE', 'RATE=1.1'])
        self.assertEqual(oct(conf.stat().st_mode & 0o777), '0o600')
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn('engine = "google"', toml)
        self.assertNotIn('AIza', toml)                      # Schlüssel nur in der Generator-Datei
        self.assertIn(f'google_generator = "{HERE.parent}/lib/kzf-bin/kienzlefon-google-tts-generate"', toml)
        b['kienzlefon'] = {'aktiv': True, 'tts': 'piper'}
        self.a.anwenden(b)
        self.assertFalse(conf.exists())                     # ohne Schlüssel keine Datei

    def test_sprachmenue_eingebunden(self):
        r = self.a.anwenden(self.cfg())
        etc = self.tmp / 'asterisk' / 'etc'
        self.assertIn('extensions-kienzlefon.conf', r['geaendert'])
        phone = (etc / 'extensions-kfx-telefonie.conf').read_text()
        self.assertIn('same => n(accepted),Goto(kienzlefon-entry,s,1)', phone)
        ivr = (etc / 'extensions-kienzlefon.conf').read_text()
        self.assertIn(f'AGI({HERE.parent}/lib/kzf-bin/kienzlefon-agi,--config,{self.tmp}/kienzlefon/kienzlefon.toml', ivr)
        for f in etc.iterdir():
            text = f.read_text()
            for bad in ('/opt/kienzlefon', '/etc/kienzlefon', '/etc/asterisk', 'telefon-kienzlefon-'):
                self.assertNotIn(bad, text, f'{bad} in {f.name}')
        self.assertIn(f'#include "{etc}/features-kienzlefon.conf"', (etc / 'features.conf').read_text())
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn(f'ansagen = "{self.tmp}/kienzlefon/ansagen"', toml)
        self.assertIn('engine = "piper"', toml)
        self.assertIn('hauptausgang_endpoint = "kfx-leitung-l2"', toml)
        self.assertIn('sip_zielformate = {}', toml)                       # Fonial: Zielnummer unverändert
        self.assertNotIn('CHANGE_ME_RED_PHONE_SECRET', toml)
        self.assertEqual(oct((self.tmp / 'kienzlefon' / 'kienzlefon.toml').stat().st_mode & 0o777), '0o600')
        # Zweiter Lauf: nichts ändert sich (das Passwort des roten Telefons bleibt).
        self.assertEqual(self.a.anwenden(self.cfg())['geaendert'], [])
        # Grundgerüst beim Start von Asterisk überschreibt die Einbindungen von Kienzlefon nicht.
        self.a.grundgeruest()
        self.assertIn('features-kienzlefon.conf', (etc / 'features.conf').read_text())
        # Ausschalten: Eingang wieder direkt in die Warteschlange.
        self.a.anwenden(self.cfg(aktiv=False))
        self.assertIn('same => n(accepted),Goto(kfx-phone-queue,s,1)', (etc / 'extensions-kfx-telefonie.conf').read_text())


    def test_voip2gsm_waehlt_national(self):
        # voip2gsm nimmt nur 0… bzw. 00… an; Kienzlefon muss „01604…“ statt „491604…“ an die Leitung geben.
        b = self.cfg()
        b['leitungen'][1]['anbieter'] = 'voip2gsm'
        self.a.anwenden(b)
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn('sip_zielformate = { "kfx-leitung-l2" = "national" }', toml)
        sys.path.insert(0, str(HERE.parent / 'kienzlefon'))
        try:
            from kienzlefon.config import load_config
            from kienzlefon.dialing import decide_number, format_sip_target
        finally:
            sys.path.remove(str(HERE.parent / 'kienzlefon'))
        regeln = load_config(self.tmp / 'kienzlefon' / 'kienzlefon.toml').dial_rules
        ziel = format_sip_target(regeln, decide_number(regeln, '01601234567'), 'kfx-leitung-l2')
        self.assertEqual(ziel, '01601234567')

    def test_wahlregeln_aus_den_einstellungen(self):
        """Ortsvorwahl, Praxisnummer und Sperren kommen aus den Einstellungen – nie die Beispielwerte (02331 / 123456) der Vorlage."""
        sys.path.insert(0, str(HERE.parent / 'kienzlefon'))
        try:
            from kienzlefon.config import load_config
            from kienzlefon.dialing import decide_number
        finally:
            sys.path.remove(str(HERE.parent / 'kienzlefon'))
        datei = self.tmp / 'kienzlefon' / 'kienzlefon.toml'
        b = self.cfg()
        self.a.anwenden(b)
        toml = datei.read_text()
        self.assertNotIn('02331', toml.split('[wahlregeln]')[1].split('\n[')[0])
        self.assertNotIn('praxisrufnummer = "123456"', toml)
        regeln = load_config(datei).dial_rules
        self.assertEqual(regeln.practice_number, self.a.national(self.a.check(b)['telefon']['kennung_aus']))
        # Ohne Ortsvorwahl: Nummern ohne 0 werden abgelehnt, nicht in ein fremdes Ortsnetz gewählt.
        self.assertFalse(decide_number(regeln, '123456').allowed)
        self.assertTrue(decide_number(regeln, '030123456').allowed)
        for gesperrt in ('0033123456789', '0900123456', '0137123456', '11833'):
            self.assertFalse(decide_number(regeln, gesperrt).allowed, gesperrt)
        # Mit Ortsvorwahl und erlaubten Zielen (Haken der Anlage) gilt beides auch mit Sprachmenü.
        (self.tmp / 'zentral').mkdir()       # Ortsvorwahl steht im Patientenverzeichnis der Basis (Praxis → Patienten)
        con = sqlite3.connect(self.tmp / 'zentral' / 'patienten.sqlite')
        con.execute('CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)')
        con.execute("INSERT INTO meta VALUES ('ortsvorwahl', '030')")
        con.commit()
        con.close()
        b['telefon']['ausland'] = b['telefon']['sonderrufnummern'] = True
        self.a.anwenden(b)
        regeln = load_config(datei).dial_rules
        self.assertEqual(decide_number(regeln, '123456').normalized, '4930123456')
        for erlaubt in ('0033123456789', '0900123456', '0137123456', '11833'):
            self.assertTrue(decide_number(regeln, erlaubt).allowed, erlaubt)
        self.assertFalse(decide_number(regeln, '0190123456').allowed)
        self.assertEqual([self.a.national(x) for x in ('4930123456', '+4930123456', '030123456', '004930123456', '123', 'x')],
                         ['030123456', '030123456', '030123456', '030123456', '', ''])

    @unittest.skipUnless(shutil.which('ffmpeg') and shutil.which('ffprobe'), 'ffmpeg fehlt')
    def test_wartemusik(self):
        self.a.PLACHETKA = HERE.parent / 'medien' / 'johannes-plachetka-warteschlange.mp3'
        b = self.cfg()
        b['kienzlefon']['wartemusik'] = 'musik'
        self.a.anwenden(b)                                   # Musik gewählt, aber noch nicht umgewandelt → Klingelzeichen
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn('installiert = false', toml)
        self.assertIn('modus = "klingelzeichen"', toml)
        r = self.a.wartemusik_einrichten({'quelle': 'plachetka'})
        self.assertEqual((r['bereit'], r['quelle'], r['dauer']), (True, 'plachetka', 41))
        moh = self.tmp / 'kienzlefon' / 'wartemusik'
        self.assertEqual(sorted(p.name for p in moh.iterdir()), ['quelle.json', 'wartemusik.alaw', 'wartemusik.g722', 'wartemusik.sln16', 'wartemusik.ulaw', 'wartemusik.wav16'])
        self.a.anwenden(b)
        etc = self.tmp / 'asterisk' / 'etc'
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn('installiert = true', toml)
        self.assertIn('modus = "musik"', toml)
        self.assertIn(f'directory={moh}\n', (etc / 'musiconhold-kienzlefon.conf').read_text())
        self.assertIn('musicclass=kienzlefon-wartemusik', (etc / 'queues-kienzlefon.conf').read_text())
        for f in etc.iterdir():
            self.assertNotIn('/var/lib/asterisk/moh', f.read_text(), f.name)
        # Eigene Datei: unlesbare Daten werden abgelehnt und gelöscht; die bisherige Musik bleibt.
        up = self.tmp / 'kienzlefon' / 'wartemusik-upload'
        up.write_bytes(b'keine Musik' * 100)
        with self.assertRaises(self.a.Fehler):
            self.a.wartemusik_einrichten({'quelle': 'eigene'})
        self.assertFalse(up.exists())
        self.assertTrue(self.a.wartemusik_bereit())
        # Eigene Datei (5 s Ton als WAV) ersetzt die Musik.
        subprocess.run(['ffmpeg', '-nostdin', '-loglevel', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=5', '-f', 'wav', str(up)], check=True)
        self.assertEqual(self.a.wartemusik_einrichten({'quelle': 'eigene'})['quelle'], 'eigene')
        self.assertFalse(up.exists())
        with self.assertRaises(self.a.Fehler):
            self.a.wartemusik_einrichten({'quelle': '../x'})
        self.assertFalse(self.a.wartemusik_entfernen()['bereit'])
        self.a.anwenden(b)
        self.assertIn('modus = "klingelzeichen"', (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text())

    def test_vorgang_vom_spool_bis_zur_ablage(self):
        """Worker von Kienzlefon mit Ersatz-Whisper: Aufnahme im Spool → Vorgang verschlüsselt mit dem Schlüssel des Moduls, Ton gelöscht;
        die Pflege löscht später verarbeitete Anrufe und erledigte Vorgänge."""
        import base64
        import sys
        from cryptography.hazmat.primitives import serialization
        from cryptography.hazmat.primitives.asymmetric import padding, rsa
        from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes
        self.a.anwenden(self.cfg())
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertNotIn('audio_beilegen', toml)                            # ohne Eintrag behält Kienzlefon die Tonaufnahmen
        for zeile in ('demo = false', 'modell_namen = "large-v3-turbo"', f'ausgabeverzeichnis = "{self.tmp}/kienzlefon/vorgaenge"'):
            self.assertIn(zeile, toml)
        geheim = rsa.generate_private_key(public_exponent=65537, key_size=3072)
        (self.tmp / 'kienzlefon' / 'telepraxis-public.pem').write_bytes(geheim.public_key().public_bytes(
            serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo))
        sys.path.insert(0, str(HERE.parent / 'kienzlefon'))
        from kienzlefon.config import load_config
        from kienzlefon.models import CallType, FieldName
        from kienzlefon.spool import Spool, WorkingCall
        from kienzlefon.worker import Worker
        config = load_config(self.tmp / 'kienzlefon' / 'kienzlefon.toml')
        spool = Spool(config.paths.spool, config.practice.timezone)
        call = spool.create_call(CallType.PRESCRIPTION, '+4930123456', 'rezept')
        for field, name, index in ((FieldName.FIRST_NAME, 'vorname.wav', None), (FieldName.LAST_NAME, 'nachname.wav', None),
                                   (FieldName.MEDICATION, 'medikament-01.wav', 1)):
            call.begin_audio(field, name, index).write_bytes(b'RIFF' + b'0' * 100)
        queued = spool.finish_recording(call, 'abgeschlossen')
        claimed = spool.claim_next()

        class Ersatz:
            def transcribe(self, path, _field):
                return {'vorname.wav': 'Max.', 'nachname.wav': 'Mustermann.', 'medikament-01.wav': 'Ibuprofen 400.'}[path.name]
        Worker(config, transcriber=Ersatz()).process(WorkingCall(claimed.path, config.practice.timezone))
        ziel = self.tmp / 'kienzlefon' / 'vorgaenge' / f'{queued.call_id}.json.enc'
        w = json.loads(ziel.read_text())
        self.assertNotIn('Mustermann', ziel.read_text())
        key = geheim.decrypt(base64.b64decode(w['ek']), padding.PKCS1v15())
        d = Cipher(algorithms.AES(key), modes.CBC(base64.b64decode(w['iv']))).decryptor()
        roh = d.update(base64.b64decode(w['ct'])) + d.finalize()
        payload = json.loads(roh[:-roh[-1]])['payload']
        self.assertEqual((payload['vorname'], payload['nachname'], payload['medikamente']), ('Max', 'Mustermann', 'Ibuprofen 400'))
        bereit = next((self.tmp / 'kienzlefon' / 'spool' / 'ready').iterdir())
        self.assertEqual(len(list((bereit / 'audio').glob('*.wav'))), 3)      # Tonaufnahmen bleiben zum Anhören
        # Pflege: verarbeitete Anrufe nach 2 Tagen, erledigte Vorgänge nach 7 Tagen.
        erledigt = self.tmp / 'kienzlefon' / 'vorgaenge' / 'erledigt'
        erledigt.mkdir()
        alt = erledigt / 'x.json.enc'
        alt.write_text('{}')
        neu = erledigt / 'y.json.enc'
        neu.write_text('{}')
        vor = time.time() - 8 * 86400
        os.utime(alt, (vor, vor))
        self.a.pflege(now=time.time() + 3 * 86400)                            # nach 3 Tagen: Abschrift weg, Ton bleibt
        self.assertFalse(alt.exists())
        self.assertTrue(neu.exists())
        self.assertFalse((bereit / 'call.json').exists())
        self.assertEqual(len(list((bereit / 'audio').glob('*.wav'))), 3)
        self.a.pflege(now=time.time() + 15 * 86400)                           # Anliegen noch offen: Ton bleibt
        self.assertEqual(len(list((bereit / 'audio').glob('*.wav'))), 3)
        (ziel.parent / 'erledigt').mkdir(exist_ok=True)
        ziel = ziel.rename(ziel.parent / 'erledigt' / ziel.name)
        os.utime(ziel, (time.time() + 15 * 86400,) * 2)
        self.a.pflege(now=time.time() + 15 * 86400)                           # nach 14 Tagen: Ton weg
        self.assertFalse(bereit.exists())
        self.assertTrue(ziel.exists())

    def test_sprachmenue_seite_lesen_und_schreiben(self):
        self.assertEqual(self.a.sprachmenue_lesen(), {'ok': True, 'bereit': False})
        self.a.anwenden(self.cfg())
        d = self.a.sprachmenue_lesen()
        self.assertTrue(d['bereit'])
        self.assertEqual(set(d['zeiten']), {'oeffnungszeiten', 'telefonzeiten', 'apothekenzeiten', 'fachstellenzeiten'})
        namen = {x['name']: x for x in d['ansagen']}
        self.assertEqual(namen['greeting_open']['modus'], 'offen')
        self.assertEqual(namen['opening_hours_prefix']['modus_name'], 'opening_hours')
        self.assertEqual(d['tasten'][0]['tasten'][1], {'id': 'praxis', 'label': 'Praxiswarteschlange', 'taste': '1', 'standard': '1'})
        r = self.a.sprachmenue_schreiben({'stand': d['stand'], 'zeiten': {'oeffnungszeiten': {'montag': '08:00-12:00; 14:00 - 18:00'}},
                                          'ansagen': {'greeting_open': 'Guten Tag, hier ist die Praxis Beispiel.'},
                                          'modi': {'emergency': 'zu'}, 'tasten': {'rezept': '7'}})
        self.assertEqual(r, {'ok': True, 'geaendert': True})
        toml = (self.tmp / 'kienzlefon' / 'kienzlefon.toml').read_text()
        self.assertIn('montag = ["08:00-12:00", "14:00-18:00"]', toml)
        self.assertIn('greeting_open = "Guten Tag, hier ist die Praxis Beispiel."', toml)
        self.assertIn('emergency = "zu"', toml)
        self.assertIn('rezept = "7"', toml)
        # Neu Erzeugen der Anlage behält die Werte der Seite.
        self.a.anwenden(self.cfg())
        d2 = self.a.sprachmenue_lesen()
        self.assertEqual(d2['zeiten']['oeffnungszeiten']['tage']['montag'], '08:00-12:00, 14:00-18:00')
        self.assertTrue({x['name']: x for x in d2['ansagen']}['menu_open']['erzeugt'])   # Tasten geändert → Menütext wird erzeugt
        # Veralteter Stand, ungültige Zeit, doppelte Taste, leerer Pflichttext, fremder Schlüssel → Fehler, Datei unverändert.
        for job in ({'stand': d['stand']}, {'stand': d2['stand'], 'zeiten': {'telefonzeiten': {'montag': '25:00-26:00'}}},
                    {'stand': d2['stand'], 'tasten': {'termin': '7'}}, {'stand': d2['stand'], 'ansagen': {'greeting_open': ' '}},
                    {'stand': d2['stand'], 'ansagen': {'gibtsnicht': 'x'}}, {'stand': d2['stand'], 'pfade': {}},
                    {'stand': d2['stand'], 'modi': {'emergency': 'manchmal'}}):
            with self.assertRaises(self.a.Fehler, msg=str(job)):
                self.a.sprachmenue_schreiben(job)
        self.assertEqual(self.a.sprachmenue_lesen()['stand'], d2['stand'])
        self.assertFalse((self.tmp / 'kienzlefon' / '.kienzlefon.toml.neu').exists())

class FaxEmpfang(unittest.TestCase):
    """lib/kfx/fax-empfangen: TIFF → PDF im Austauschordner (tiff2pdf nachgestellt)."""

    def test_empfang(self):
        tmp = Path(tempfile.mkdtemp())
        self.addCleanup(subprocess.run, ['rm', '-r', '--', str(tmp)], check=False)
        spool = tmp / 'daten' / 'asterisk' / 'spool' / 'fax-empfang'
        spool.mkdir(parents=True)
        (tmp / 'austausch').mkdir()
        fake = tmp / 'tiff2pdf'
        fake.write_text('#!/bin/sh\n# tiff2pdf -o ZIEL QUELLE\ncp "$3" "$2"\n')
        fake.chmod(0o755)
        name = '20260101-120000_4930999999_1767268800123'
        (spool / f'{name}.tif').write_bytes(b'II*\x00seiten')
        env = {**os.environ, 'PRAXISHERZ_DATEN': str(tmp / 'daten'), 'KFX_BASE': str(tmp / 'austausch'), 'KFX_TIFF2PDF': str(fake)}
        script = HERE.parent / 'lib' / 'kfx' / 'fax-empfangen'
        r = subprocess.run([sys.executable, '-B', str(script), name, 'SUCCESS', '2'], env=env, capture_output=True, text=True)
        self.assertEqual(r.returncode, 0, r.stderr)
        meta = json.loads((tmp / 'austausch' / 'empfang' / f'{name}.json').read_text())
        self.assertEqual((meta['absender'], meta['seiten'], meta['status']), ('4930999999', 2, 'SUCCESS'))
        self.assertTrue((tmp / 'austausch' / 'empfang' / f'{name}.pdf').is_file())
        self.assertFalse((spool / f'{name}.tif').exists())
        r = subprocess.run([sys.executable, '-B', str(script), '../x', 'SUCCESS', '1'], env=env, capture_output=True, text=True)
        self.assertEqual(r.returncode, 2)



class FaxkennungVorgabe(unittest.TestCase):
    def test_praxisname_als_vorgabe(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            self.assertEqual(a.kennung_aus_praxis('Praxis Dr. Müller & Partner Hausärzte'), 'Praxis Dr. Mueller & Partner Hausaerzte')
            self.assertEqual(a.kennung_kurz('Praxis Dr. Müller & Partner Hausärzte'), 'Praxis Dr. Mueller')
            cfg0 = beispiel()
            cfg0['fax']['name'] = 'Gemeinschaftspraxis Dr. Mueller und Partner'
            c0 = a.check(cfg0)
            self.assertEqual(c0['fax']['name'], 'Gemeinschaftspraxis Dr. Mueller und Partner')
            ext = a.render_extensions(c0)
            text = ext[0] + ext[1]
            self.assertIn('Set(CALLERID(name)=Gemeinschaftspraxis Dr. Mueller und Partner)', text)
            self.assertIn('Set(FAXOPT(headerinfo)=Gemeinschaftspraxis Dr. Mueller und Partner)', text)
            self.assertIn('Set(FAXOPT(localstationid)=Gemeinschaftspraxis)', text)
            self.assertEqual(a.kennung_aus_praxis(''), 'Fax')
            cfg = beispiel()
            cfg['fax']['name'] = ''
            cfg['praxis'] = 'Praxis Beispiel'
            self.assertEqual(a.check(cfg)['fax']['name'], 'Praxis Beispiel')
            cfg['fax']['name'] = 'Eigener Name'
            self.assertEqual(a.check(cfg)['fax']['name'], 'Eigener Name')
            cfg['fax']['name'] = ''
            cfg['praxis'] = ''
            self.assertEqual(a.check(cfg)['fax']['name'], 'Fax')

class MehrereNetze(unittest.TestCase):
    """Netz der Telefone und Anmelden erlaubt: mehrere Netze (z. B. Praxisnetz, VPN und das Netz hinter dem VPN-Telefon)."""

    def test_mehrere_netze(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            cfg = beispiel()
            cfg['netz'] = {'lokal': '192.0.2.0/24, 198.51.100.0/24', 'erlaubt': '192.0.2.0/24,198.51.100.0/24;203.0.113.0/24', 'extern': ''}
            c = a.check(cfg)
            self.assertEqual(c['netz']['lokal'], '192.0.2.0/24,198.51.100.0/24')
            self.assertEqual(c['netz']['erlaubt'], '192.0.2.0/24,198.51.100.0/24,203.0.113.0/24')
            _pjsip, telefone = a.render_pjsip(c)
            self.assertEqual(telefone.count('local_net='), 2)
            self.assertIn('permit=203.0.113.0/24\n', telefone)
            self.assertIn('contact_permit=198.51.100.0/24\n', telefone)
            cfg['netz']['erlaubt'] = '0.0.0.0/0'
            self.assertNotIn('permit=', a.render_pjsip(a.check(cfg))[1])
            for schlecht in ('192.0.2.0/24, quatsch', '::1/128', ','.join(f'10.{i}.0.0/16' for i in range(9))):
                cfg['netz']['lokal'] = schlecht
                with self.assertRaises(a.Fehler):
                    a.check(cfg)

class EinrichtungTelefone(unittest.TestCase):
    """MAC-Adressen der Telefone und Einstellungsdateien für die automatische Einrichtung (Snom)."""

    def test_zweiter_port_fuer_vpn(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            cfg = beispiel()
            c = a.check(cfg)
            self.assertEqual({x['port'] for x in c['nebenstellen']}, {5060})
            self.assertNotIn('5062', a.render_pjsip(c)[1])
            cfg['nebenstellen'][0]['port'] = '5062'
            c = a.check(cfg)
            phone = a.render_pjsip(c)[1]
            self.assertIn('[transport-kfx-phone-vpn]\ntype=transport\nprotocol=udp\nbind=0.0.0.0:5062\n', phone)
            n0, n1 = c['nebenstellen'][0]['nummer'], c['nebenstellen'][1]['nummer']
            self.assertIn(f'[{n0}]\ntype=endpoint\ntransport=transport-kfx-phone-vpn\n', phone)
            self.assertIn(f'[{n1}]\ntype=endpoint\ntransport=transport-kfx-phone\n', phone)
            self.assertEqual(c['nebenstellen'][0]['port'], 5062)
            xml = a.snom_datei(c['nebenstellen'][0], [{'art': 'blf', 'ziel': '202', 'name': 'B'}])
            self.assertIn('{{HOST}}:5062</user_host>', xml)
            self.assertIn('blf &lt;sip:202@{{HOST}}:5062;user=phone&gt;|*8', xml)
            self.assertIn('<user_outbound idx="1" perm="R"></user_outbound>', xml)   # alter Outbound-Proxy wird geleert
            self.assertNotIn('http_pass', xml)
            cfg['nebenstellen'][0]['admin'] = 'abcdefghijkmnpqr2345:12345678'
            c = a.check(cfg)
            xml = a.snom_datei(c['nebenstellen'][0], [], 'k', 'ntp.example.org')
            self.assertIn('<http_pass perm="R">abcdefghijkmnpqr2345</http_pass>', xml)
            self.assertIn('<admin_mode_password perm="R">12345678</admin_mode_password>', xml)
            self.assertIn('<ntp_server perm="R">ntp.example.org</ntp_server>', xml)
            # Wunsch des Nutzers 21.12.2026: dunkles Farbschema und Webmenü auf Deutsch als Vorgabe (änderbar am Telefon)
            self.assertIn('<web_language perm="">Deutsch</web_language>', xml)
            self.assertIn('<ui_theme perm="">Dark</ui_theme>', xml)
            # Abruf: feste Adresse mit der IP des Servers, PnP aus, täglicher Abruf – nur mit Schlüssel (eingeschaltete Einrichtung)
            self.assertIn('<setting_server perm="R">http://{{IP}}:8780/k/{mac}.xml</setting_server>', xml)
            self.assertIn('<pnp_config perm="R">off</pnp_config>', xml)
            self.assertIn('<settings_refresh_timer perm="R">86400</settings_refresh_timer>', xml)
            self.assertNotIn('setting_server', a.snom_datei(c['nebenstellen'][0], []))
            cfg['nebenstellen'][0]['admin'] = 'kurz:1'
            with self.assertRaises(a.Fehler):
                a.check(cfg)
            cfg['nebenstellen'][0]['admin'] = ''
            cfg['provisionierung'] = {'zeitserver': 'kaputt server'}
            with self.assertRaises(a.Fehler):
                a.check(cfg)
            self.assertEqual(a.parse_contact_addresses('  Contact:  201/sip:201@192.0.2.7:5062;line=x  abc Avail 1.0\n  Contact:  202/sip:202@192.0.2.8  abc Avail 1.0\n'),
                             {'201': '192.0.2.7:5062', '202': '192.0.2.8'})
            self.assertIn('{{HOST}}</user_host>', a.snom_datei(c['nebenstellen'][1]))
            cfg['nebenstellen'][0]['port'] = 5070
            with self.assertRaises(a.Fehler):
                a.check(cfg)

    def test_mac_und_schluessel_pruefen(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            cfg = beispiel()
            cfg['nebenstellen'][0]['mac'] = '00:04:13:A1:B2:C3'
            cfg['nebenstellen'][1]['mac'] = '000413-a1b2c4'
            c = a.check(cfg)
            self.assertEqual([x['mac'] for x in c['nebenstellen']], ['000413a1b2c3', '000413a1b2c4', ''])
            self.assertEqual(c['provisionierung'], {'aktiv': False, 'schluessel': '', 'zeitserver': 'de.pool.ntp.org', 'firmware_direkt': False, 'weiterverbinden': 'angekuendigt',
                                                'thema': 'Dark', 'telefonbuch': 'fest', 'privat': 'aus'})
            for schlecht, text in (('00:04:13', 'MAC-Adresse ungültig'), ('zz0413a1b2c3', 'MAC-Adresse ungültig')):
                cfg = beispiel()
                cfg['nebenstellen'][0]['mac'] = schlecht
                with self.assertRaises(a.Fehler) as ctx:
                    a.check(cfg)
                self.assertIn(text, str(ctx.exception))
            cfg = beispiel()
            cfg['nebenstellen'][0]['mac'] = cfg['nebenstellen'][1]['mac'] = '000413a1b2c3'
            with self.assertRaises(a.Fehler) as ctx:
                a.check(cfg)
            self.assertIn('gehört schon zu Telefon 201', str(ctx.exception))
            cfg = beispiel()
            cfg['provisionierung'] = {'aktiv': True, 'schluessel': ''}
            with self.assertRaises(a.Fehler):
                a.check(cfg)
            cfg['provisionierung'] = {'aktiv': True, 'schluessel': 'nicht-gueltig'}
            with self.assertRaises(a.Fehler):
                a.check(cfg)

    def test_dateien_schreiben_und_aufraeumen(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            cfg = beispiel()
            cfg['nebenstellen'][0]['mac'] = '00:04:13:a1:b2:c3'
            cfg['nebenstellen'][0]['name'] = 'Empfang 1 & Co'
            schluessel = 'ab' * 16
            cfg['provisionierung'] = {'aktiv': True, 'schluessel': schluessel}
            c = a.check(cfg)
            self.assertEqual(a.provisionierung_schreiben(c), ['000413a1b2c3.xml', 'telefonbuch.json'])
            datei = Path(d) / 'prov' / schluessel / '000413a1b2c3.xml'
            text = datei.read_text(encoding='utf-8')
            self.assertIn('<user_name idx="1" perm="R">201</user_name>', text)
            self.assertIn('<user_pass idx="1" perm="R">' + 'A' * 24 + '</user_pass>', text)
            self.assertIn('Empfang 1 &amp; Co', text)
            self.assertIn('{{HOST}}', text)
            self.assertEqual(oct(datei.stat().st_mode & 0o777), '0o600')
            self.assertEqual(a.provisionierung_schreiben(c), [])   # unverändert
            # Tasten: gemeinsame Liste für alle, eigene Liste je Telefon geht vor; Lampe (BLF) nur für vorhandene Nebenstellen
            self.assertNotIn('functionKeys', text)
            zweite = c['nebenstellen'][1]['nummer']
            cfg['tasten'] = [{'art': 'blf', 'ziel': zweite, 'name': ''}, {'art': 'leer'}, {'art': 'kurzwahl', 'ziel': '030 1234-567', 'name': 'Labor & Co'}, {'art': 'leer'}]
            c = a.check(cfg)
            self.assertEqual(len(c['tasten']), 3)   # leere Taste am Ende fällt weg, die in der Mitte hält den Platz
            self.assertIsNone(c['nebenstellen'][0]['tasten'])
            a.provisionierung_schreiben(c)
            text = datei.read_text(encoding='utf-8')
            self.assertIn(f'<fkey idx="0" context="active" label="{c["nebenstellen"][1]["name"]}" perm="">blf &lt;sip:{zweite}@{{{{HOST}}}};user=phone&gt;|*8</fkey>', text)
            self.assertIn('<fkey idx="2" context="active" label="Labor &amp; Co" perm="">speed 0301234567</fkey>', text)
            self.assertNotIn('idx="1"', text.split('functionKeys')[1])
            cfg['nebenstellen'][0]['tasten'] = [{'art': 'kurzwahl', 'ziel': '112', 'name': 'Notruf'}]
            a.provisionierung_schreiben(a.check(cfg))
            text = datei.read_text(encoding='utf-8')
            self.assertIn('speed 112', text)
            self.assertNotIn('blf &lt;sip:', text)
            cfg['nebenstellen'][0]['tasten'] = []   # eigene leere Liste = keine Tasten an diesem Telefon
            a.provisionierung_schreiben(a.check(cfg))
            self.assertNotIn('functionKeys', datei.read_text(encoding='utf-8'))
            for falsch in ([{'art': 'blf', 'ziel': '799'}], [{'art': 'kurzwahl', 'ziel': 'abc'}], [{'art': 'x'}], [{'art': 'leer'}] * 25, 'x'):
                with self.assertRaises(a.Fehler):
                    a.check({**cfg, 'tasten': falsch})
            # Firmware: nur mit Modell am Telefon und hochgeladener Datei des Modells
            cfg['nebenstellen'][0]['tasten'] = None
            cfg['nebenstellen'][0]['modell'] = 'd735'
            a.provisionierung_schreiben(a.check(cfg))
            self.assertNotIn('firmware', datei.read_text(encoding='utf-8'))
            (Path(d) / 'firmware').mkdir()
            (Path(d) / 'firmware' / 'D735.bin').write_bytes(b'x')
            a.provisionierung_schreiben(a.check(cfg))
            text = datei.read_text(encoding='utf-8')

            def fwx() -> str:
                return (datei.parent / 'fw-D735.xml').read_text(encoding='utf-8')
            # Snom: Die Firmware-Adresse steht nur in der eigenen Firmware-Datei, in der Einstellungsdatei nur der Zeiger firmware_status
            # (mit beidem fragte das Telefon die Firmware gar nicht an, 20.12.2026).
            self.assertIn(f'<firmware perm="">http://{{{{HOST}}}}:8780/{schluessel}/firmware/D735.bin</firmware>', fwx())
            self.assertTrue('auto_update' in text and '<firmware perm' not in text and 'firmware-settings' not in text, text)
            # Über einen Link von snom.com geladen: das Telefon holt sie direkt dort per https
            url = 'https://downloads.snom.com/fw/10.1.215.13/bin/snomD735-10.1.215.13-SIP-r.bin'
            (Path(d) / 'firmware' / 'D735.json').write_text(json.dumps({'url': url}))
            a.provisionierung_schreiben(a.check(cfg))
            self.assertIn(f'http://{{{{HOST}}}}:8780/{schluessel}/firmware/D735/snomD735-10.1.215.13-SIP-r.bin', fwx())   # Vorgabe: zentral
            cfg['provisionierung']['firmware_direkt'] = True
            a.provisionierung_schreiben(a.check(cfg))
            self.assertIn(f'<firmware perm="">{url}</firmware>', fwx())
            # wie 3CX: eigene Firmware-Datei je Modell, auf die firmware_status zeigt
            self.assertIn(f'<firmware_status perm="">http://{{{{HOST}}}}:8780/{schluessel}/firmware/D735.xml</firmware_status>', datei.read_text(encoding='utf-8'))
            fw = (datei.parent / 'fw-D735.xml').read_text(encoding='utf-8')
            self.assertTrue(fw.startswith('<?xml') and f'<firmware perm="">{url}</firmware>' in fw and 'phone-settings' not in fw, fw)
            self.assertIn('?>\n<firmware-settings>\n', fw)       # Form aus der Snom-Anleitung: <firmware-settings> als oberstes Element
            # Zentral vom Server: unter dem Originalnamen – daran erkennt das Telefon das Update (feste Adresse „D735.bin“: nur Neustart, 20.12.2026)
            for meta in ({'url': 'https://example.org/fw/snomD735-10.1.241.12-SIP-r.bin'}, {'name': 'snomD735-10.1.241.12-SIP-r.bin'}):
                (Path(d) / 'firmware' / 'D735.json').write_text(json.dumps(meta))
                a.provisionierung_schreiben(a.check(cfg))
                fw = (datei.parent / 'fw-D735.xml').read_text(encoding='utf-8')
                self.assertIn(f'<firmware perm="">http://{{{{HOST}}}}:8780/{schluessel}/firmware/D735/snomD735-10.1.241.12-SIP-r.bin</firmware>', fw)
            (Path(d) / 'firmware' / 'D735.json').write_text(json.dumps({'url': 'https://example.org/snomD735-1.bin'}))
            a.provisionierung_schreiben(a.check(cfg))
            self.assertIn(f'http://{{{{HOST}}}}:8780/{schluessel}/firmware/D735.bin', fwx())
            (Path(d) / 'firmware' / 'D735.json').unlink()
            with self.assertRaises(a.Fehler):
                a.check({**cfg, 'nebenstellen': [{**cfg['nebenstellen'][0], 'modell': '../x'}]})
            cfg['tasten'] = []
            cfg['nebenstellen'][0]['modell'] = ''
            c = a.check(cfg)
            a.provisionierung_schreiben(c)
            # Neuer Schlüssel: der alte Ordner verschwindet.
            cfg['provisionierung']['schluessel'] = 'cd' * 16
            a.provisionierung_schreiben(a.check(cfg))
            self.assertFalse((Path(d) / 'prov' / schluessel).exists())
            self.assertTrue((Path(d) / 'prov' / ('cd' * 16) / '000413a1b2c3.xml').is_file())
            # MAC entfernt: Datei weg.
            cfg['nebenstellen'][0]['mac'] = ''
            a.provisionierung_schreiben(a.check(cfg))
            self.assertEqual(list((Path(d) / 'prov').rglob('*.xml')), [])
            # Abgeschaltet: alles weg.
            cfg['nebenstellen'][0]['mac'] = '000413a1b2c3'
            a.provisionierung_schreiben(a.check(cfg))
            cfg['provisionierung']['aktiv'] = False
            a.provisionierung_schreiben(a.check(cfg))
            self.assertEqual(list((Path(d) / 'prov').rglob('*')), [])


class ProvDienst(unittest.TestCase):
    """lib/prov-dienst: liefert nur Dateien zu Schlüssel und MAC, setzt den Servernamen ein, bremst Fehlversuche."""

    def test_telefonbuch(self):
        import json
        import sqlite3
        import xml.etree.ElementTree as ET
        from importlib.machinery import SourceFileLoader
        from unittest import mock
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            schluessel = 'ab' * 16
            cfg = beispiel()
            cfg['nebenstellen'][0]['mac'] = '000413a1b2c3'
            cfg['provisionierung'] = {'aktiv': True, 'schluessel': schluessel}
            with mock.patch.object(a, 'DATA', Path(d)):
                c = a.check(cfg)
                self.assertEqual((c['provisionierung']['thema'], c['provisionierung']['telefonbuch']), ('Dark', 'fest'))
                a.provisionierung_schreiben(c)
                ordner = Path(d) / 'prov' / schluessel
                datei = (ordner / '000413a1b2c3.xml').read_text(encoding='utf-8')
                self.assertIn('<ui_theme perm="">Dark</ui_theme>', datei)
                self.assertIn(f'>url http://{{{{IP}}}}:{a.PROV_PORT}/{schluessel}/telefonbuch.xml</dkey_directory>', datei)
                buch = json.loads((ordner / 'telefonbuch.json').read_text(encoding='utf-8'))
                self.assertEqual(buch['art'], 'fest')
                self.assertNotIn('passwort', json.dumps(buch))
                cfg['provisionierung'].update(thema='Light', telefonbuch='aus')
                a.provisionierung_schreiben(a.check(cfg))
                datei = (ordner / '000413a1b2c3.xml').read_text(encoding='utf-8')
                self.assertIn('<ui_theme perm="">Light</ui_theme>', datei)
                self.assertNotIn('dkey_directory', datei)
                self.assertFalse((ordner / 'telefonbuch.json').exists())
                for feld, wert in (('thema', 'Bunt'), ('telefonbuch', 'alle')):
                    with self.assertRaises(a.Fehler):
                        a.check({**cfg, 'provisionierung': {**cfg['provisionierung'], feld: wert}})
            db = Path(d) / 'patienten.sqlite'
            con = sqlite3.connect(db)
            con.executescript("""CREATE TABLE patienten (rid INTEGER PRIMARY KEY, nummer TEXT, vorname TEXT, nachname TEXT, geburt TEXT, art TEXT);
                CREATE TABLE telefone (rid INTEGER, original TEXT, schluessel TEXT, art TEXT DEFAULT '');
                INSERT INTO patienten VALUES (1, '', '', 'Klinik Beispielstadt', '', 'fest'), (2, '7', 'Max', 'Österreich-Muster', '1970-01-01', 'patient');
                INSERT INTO telefone VALUES (1, '0800 000 1', '', 'Labor'), (1, '0800 000 2', '', 'Fax Labor'), (2, '0800/0003', '', '');""")
            con.commit()
            con.close()
            with mock.patch.dict(os.environ, {'PRAXISHERZ_DATEN': d, 'PRAXISHERZ_PATIENTEN_ORDNER': d}):
                dienst = SourceFileLoader('prov_dienst_buch', str(HERE.parent / 'lib' / 'prov-dienst')).load_module()
                self.assertIsNone(dienst.buch_xml(schluessel, '192.0.2.1', 'kli'))      # ausgeschaltet
                intern = [['201', 'Empfang & <Tresen>']]
                # Patienten findet nur ein Telefon, das gerade an der Anlage angemeldet ist
                falsch = Path(d) / 'asterisk-falsch'
                falsch.write_text('#!/bin/sh\n[ -e "$0.aus" ] && exit 1\ncat <<E\n  Contact:  201/sip:201@192.0.2.21:5060;line=abc    1a2b Avail  12.1\n'
                                  '  Contact:  201/sip:201@192.0.2.22:49152;tran    1a2c Avail  12.1\n  Contact:  leitung1/sip:sip.example.org    1a2d Avail  1\nE\n')
                falsch.chmod(0o755)
                os.environ['PRAXISHERZ_ASTERISK'] = str(falsch)
                telefon = ['192.0.2.22']

                def suche(art: str, q: str) -> list:
                    (ordner / 'telefonbuch.json').write_text(json.dumps({'art': art, 'intern': intern}), encoding='utf-8')
                    x = ET.fromstring(dienst.buch_xml(schluessel, '192.0.2.1', q, telefon=telefon[0]).encode())
                    return [(e.findtext('Name'), e.findtext('Telephone')) for e in x.iter('DirectoryEntry')]
                self.assertEqual(suche('fest', ''), [('Empfang & <Tresen>', '201'), ('Klinik Beispielstadt – Labor', '08000001')])   # nie Fax
                self.assertEqual(suche('fest', 'LABOR'), [('Klinik Beispielstadt – Labor', '08000001')])
                self.assertEqual(suche('fest', 'öster')[0][0], 'Nichts gefunden')       # Patienten nur, wenn eingeschaltet
                self.assertEqual(suche('patienten', 'öster'), [('Österreich-Muster, Max', '08000003')])
                self.assertEqual(suche('patienten', 'max öst'), [('Österreich-Muster, Max', '08000003')])
                self.assertEqual(suche('patienten', 'ös')[0][0], 'Nichts gefunden')     # erst ab drei Zeichen
                self.assertEqual(suche('patienten', '%%%%')[0][0], 'Nichts gefunden')   # Platzhalter liefern nie die ganze Liste
                self.assertEqual(len(suche('patienten', '')), 2)
                self.assertEqual(dienst.telefone_angemeldet(), {'192.0.2.21', '192.0.2.22'})
                telefon[0] = '192.0.2.99'                       # kennt den Schlüssel, ist aber kein Telefon der Praxis
                self.assertEqual(suche('patienten', 'öster')[0][0], 'Patienten: hier gerade nicht möglich')
                self.assertEqual(suche('patienten', 'labor'), [('Klinik Beispielstadt – Labor', '08000001')])
                telefon[0] = '192.0.2.21'
                with mock.patch.object(dienst, 'TAG_MAX', 1):
                    self.assertEqual([suche('patienten', 'öster')[0][0] for _ in range(2)], ['Österreich-Muster, Max', 'Patienten: hier gerade nicht möglich'])
                Path(f'{falsch}.aus').touch()                   # Anlage antwortet nicht: nie Patienten
                dienst.angemeldet = (float('-inf'), frozenset())
                self.assertEqual(suche('patienten', 'öster')[0][0], 'Patienten: hier gerade nicht möglich')
                maske = ET.fromstring(dienst.buch_xml(schluessel, '192.0.2.1', None).encode())
                self.assertEqual((maske.tag, maske.findtext('InputItem/QueryStringParam')), ('SnomIPPhoneInput', 'q'))
                # Viele Suchen in kurzer Zeit bremst der Dienst; die Suchmaske selbst bleibt
                import http.client
                import threading
                from http.server import ThreadingHTTPServer
                server = ThreadingHTTPServer(('127.0.0.1', 0), dienst.Handler)
                threading.Thread(target=server.serve_forever, daemon=True).start()

                def hole(pfad: str) -> int:
                    c = http.client.HTTPConnection('127.0.0.1', server.server_address[1], timeout=5)
                    c.request('GET', f'/{schluessel}/telefonbuch.xml{pfad}', headers={'Host': 'praxis.example.org:8780'})
                    return c.getresponse().status
                try:
                    self.assertEqual([hole('?q=muster') for _ in range(31)], [200] * 30 + [429])
                    self.assertEqual(hole(''), 200)
                finally:
                    server.shutdown()
                    server.server_close()

    def test_einrichten_nur_mit_erlaubnis(self):
        """Einstellungen (mit Passwort) nur im Fenster oder als neue Fassung an die bekannte Adresse; sonst 404 ohne Zählung als Fehlversuch."""
        import http.client
        import threading
        from http.server import ThreadingHTTPServer
        from importlib.machinery import SourceFileLoader
        with tempfile.TemporaryDirectory() as d:
            os.environ['PRAXISHERZ_DATEN'] = d
            dienst = SourceFileLoader('prov_dienst_fenster', str(HERE.parent / 'lib' / 'prov-dienst')).load_module()
            schluessel, mac = 'ef' * 16, '000413a1b2c3'
            datei, stand, fenster = Path(d) / 'prov' / schluessel / f'{mac}.xml', Path(d) / 'prov-stand' / f'{mac}.json', Path(d) / 'prov-fenster.json'
            datei.parent.mkdir(parents=True)
            stand.parent.mkdir()
            datei.write_text('<p>geheim-1</p>', encoding='utf-8')
            server = ThreadingHTTPServer(('127.0.0.1', 0), dienst.Handler)
            threading.Thread(target=server.serve_forever, daemon=True).start()

            def hole(weg: str = 'GET', name: str = mac):
                c = http.client.HTTPConnection('127.0.0.1', server.server_address[1], timeout=5)
                c.request(weg, f'/{schluessel}/{name}.xml', headers={'Host': 'praxis.example.org:8780', 'User-Agent': 'Mozilla/4.0 (compatible; snomD735-SIP 10.1.184.14 1.2)'})
                r = c.getresponse()
                body = r.read().decode()
                time.sleep(0.05)   # der Merker entsteht erst nach dem Senden
                return r.status, body

            def erlaubt(**x):
                fenster.write_text(json.dumps(x), encoding='utf-8')
            jetzt = int(time.time())
            try:
                for _ in range(dienst.FEHLER_MAX + 5):      # neues Telefon ohne Erlaubnis; tägliches Nachfragen sperrt es nie aus
                    self.assertEqual(hole(), (404, ''))
                self.assertEqual(json.loads(stand.read_text())['abgewiesen']['ip'], '127.0.0.1')
                for x in ({'alle': jetzt - 1}, {mac: jetzt - 1}, {'000413a1b2c4': jetzt + 600}, {'alle': jetzt + 999999}, {'alle': '9999999999'}):
                    erlaubt(**x)                            # abgelaufen, anderes Telefon, zu weit in der Zukunft, kein Zeitpunkt
                    self.assertEqual(hole()[0], 404, x)
                fenster.write_text('kaputt', encoding='utf-8')
                self.assertEqual(hole()[0], 404)
                erlaubt(**{mac: jetzt + 600})
                self.assertEqual(hole('HEAD')[0], 200)      # zählt nicht als abgeholt
                self.assertNotIn('pruef', json.loads(stand.read_text()))
                self.assertEqual(hole(), (200, '<p>geheim-1</p>'))
                self.assertEqual(hole()[0], 200)            # im Fenster beliebig oft (Start, Neustart nach Firmware)
                self.assertNotIn('abgewiesen', json.loads(stand.read_text()))
                fenster.unlink()
                self.assertEqual(hole()[0], 404)            # gleiche Fassung ohne Fenster: nichts
                s = json.loads(stand.read_text())
                self.assertEqual((s['modell'], s['pruef']), ('D735', dienst.pruefwert('<p>geheim-1</p>')))
                # Änderung an Tasten: das bekannte Telefon holt sie genau einmal
                datei.write_text('<p>geheim-2</p>', encoding='utf-8')
                self.assertEqual([hole()[0], hole()[0]], [200, 404])
                # andere Adresse: auch eine neue Fassung nur mit Erlaubnis
                datei.write_text('<p>geheim-3</p>', encoding='utf-8')
                stand.write_text(json.dumps({**json.loads(stand.read_text()), 'ip': '192.0.2.7'}))
                self.assertEqual(hole()[0], 404)
                # eingerichtet vor dieser Prüfung (ohne Prüfwert): einmal, damit nach dem Update nichts fehlt
                stand.write_text(json.dumps({'zeit': jetzt, 'ip': '127.0.0.1', 'modell': 'D735', 'firmware': '10.1.184.14', 'server': '192.0.2.1'}))
                self.assertEqual([hole()[0], hole()[0]], [200, 404])
                self.assertEqual(hole(name='000413a1b2c9')[0], 404)     # unbekannte MAC: weiter ein Fehlversuch
                self.assertEqual(len(dienst.fehler['127.0.0.1']), 1)
            finally:
                server.shutdown()
                server.server_close()

    def test_abruf(self):
        import http.client
        import threading
        from http.server import ThreadingHTTPServer
        from importlib.machinery import SourceFileLoader
        with tempfile.TemporaryDirectory() as d:
            os.environ['PRAXISHERZ_DATEN'] = d
            dienst = SourceFileLoader('prov_dienst', str(HERE.parent / 'lib' / 'prov-dienst')).load_module()
            schluessel = 'ef' * 16
            (Path(d) / 'prov' / schluessel).mkdir(parents=True)
            (Path(d) / 'prov' / schluessel / '000413a1b2c3.xml').write_text('<h>{{HOST}}</h>', encoding='utf-8')
            (Path(d) / 'prov-fenster.json').write_text(json.dumps({'alle': int(time.time()) + 600}), encoding='utf-8')
            server = ThreadingHTTPServer(('127.0.0.1', 0), dienst.Handler)
            threading.Thread(target=server.serve_forever, daemon=True).start()
            port = server.server_address[1]

            def hole(pfad: str, host: str = 'praxis.example.org:8780'):
                c = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
                c.request('GET', pfad, headers={'Host': host})
                r = c.getresponse()
                return r.status, r.read().decode()
            try:
                self.assertEqual(hole(f'/{schluessel}/000413A1B2C3.xml'), (200, '<h>praxis.example.org</h>'))   # Telefone schicken Großbuchstaben
                self.assertEqual(hole(f'/{schluessel}/000413a1b2c3.xml', '192.0.2.5:8780')[1], '<h>192.0.2.5</h>')
                # {{IP}}: die Adresse des Servers auf dieser Verbindung, nie der genannte Name
                (Path(d) / 'prov' / schluessel / '000413a1b2c5.xml').write_text('<s>http://{{IP}}:8780/k/{mac}.xml</s><h>{{HOST}}</h>', encoding='utf-8')
                self.assertEqual(hole(f'/{schluessel}/000413a1b2c5.xml')[1], '<s>http://127.0.0.1:8780/k/{mac}.xml</s><h>praxis.example.org</h>')
                self.assertEqual(hole(f'/{"00" * 16}/000413a1b2c3.xml')[0], 404)      # falscher Schlüssel
                self.assertEqual(hole(f'/{schluessel}/000413a1b2c4.xml')[0], 404)    # unbekannte MAC
                self.assertEqual(hole('/../../etc/passwd')[0], 404)
                # Firmware: nur mit gültigem Schlüssel, nur die Datei des Modells, kein Weg aus dem Ordner
                (Path(d) / 'firmware').mkdir()
                (Path(d) / 'firmware' / 'D735.bin').write_bytes(b'FW' * 200000)
                c2 = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
                c2.request('GET', f'/{schluessel}/firmware/D735.bin', headers={'Host': 'praxis.example.org:8780'})
                r2 = c2.getresponse()
                self.assertEqual((r2.status, r2.getheader('Content-Type'), len(r2.read())), (200, 'application/octet-stream', 400000))
                self.assertEqual(hole(f'/{"00" * 16}/firmware/D735.bin')[0], 404)
                c3 = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
                c3.request('HEAD', f'/{schluessel}/firmware/D735/snomD735-10.1.241.12-SIP-r.bin')
                self.assertEqual(c3.getresponse().status, 200)      # Originalname in der Adresse, dieselbe Datei
                self.assertEqual(hole(f'/{schluessel}/firmware/D735/../../x.bin')[0], 404)
                self.assertEqual(hole(f'/{schluessel}/firmware/D999.bin')[0], 404)
                # Firmware-Datei je Modell (Ziel von firmware_status), mit eingesetztem Servernamen
                (Path(d) / 'prov' / schluessel / 'fw-D735.xml').write_text('<f>http://{{HOST}}:8780/x.bin</f>', encoding='utf-8')
                self.assertEqual(hole(f'/{schluessel}/firmware/D735.xml'), (200, '<f>http://praxis.example.org:8780/x.bin</f>'))
                self.assertEqual(hole(f'/{schluessel}/firmware/D785.xml')[0], 404)
                self.assertEqual(hole(f'/{schluessel}/firmware/../prov/x.bin')[0], 404)
                # Stelle des Zertifikats: nur mit gültigem Schlüssel, nie der geheime Teil
                self.assertEqual(hole(f'/{schluessel}/anlage-ca.der')[0], 404)
                (Path(d) / 'tls').mkdir()
                (Path(d) / 'tls' / 'anlage-ca.der').write_bytes(b'STELLE')
                (Path(d) / 'tls' / 'anlage-ca.key').write_bytes(b'GEHEIM')
                self.assertEqual(hole(f'/{schluessel}/anlage-ca.der'), (200, 'STELLE'))
                self.assertEqual(hole(f'/{"00" * 16}/anlage-ca.der')[0], 404)
                self.assertEqual(hole(f'/{schluessel}/anlage-ca.key')[0], 404)
                self.assertEqual(hole(f'/{schluessel}/000413a1b2c3.xml', 'böse host')[0], 400)
                dienst.fehler.clear()
                for _ in range(dienst.FEHLER_MAX):
                    hole(f'/{schluessel}/000413a1b2c4.xml')
                self.assertEqual(hole(f'/{schluessel}/000413a1b2c3.xml')[0], 429)    # gebremst, auch der richtige Abruf
            finally:
                server.shutdown()


if __name__ == '__main__':
    unittest.main()


class Lampen(unittest.TestCase):
    """BLF: jede Nebenstelle meldet ihren Zustand (Hint), Telefone dürfen ihn abonnieren, das Modul dafür ist geladen."""

    def test_hints(self):
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            c = a.check(beispiel())
            dateien = a.render(c)
            alles = '\n'.join(dateien.values())
            for x in c['nebenstellen']:
                self.assertIn(f'exten => {x["nummer"]},hint,PJSIP/{x["nummer"]}\n', alles)
            self.assertEqual(alles.count('allow_subscribe=yes'), len(c['nebenstellen']))
            self.assertIn('res_pjsip_exten_state', a.MODULES)

    def test_weitere_tasten(self):
        """Bitte nicht stören, Rufumleitung, Heranholen, Parken: Prüfung der Angaben, Wählplan, Einstellungsdatei."""
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            roh = beispiel()
            n1, n2 = roh['nebenstellen'][0]['nummer'], roh['nebenstellen'][1]['nummer']
            roh['tasten'] = [{'art': 'ruhe'}, {'art': 'umleitung', 'ziel': n2}, {'art': 'holen', 'name': 'Holen'}, {'art': 'parken', 'ziel': '703'}, {'art': 'parken'}]
            c = a.check(roh)
            self.assertEqual([(t['art'], t['ziel'], t['name']) for t in c['tasten']],
                             [('ruhe', '', 'Nicht stören'), ('umleitung', n2, 'Umleitung'), ('holen', '', 'Holen'), ('parken', '703', 'Parken 703'),
                              ('parken', '701', 'Parken 701')])
            x = c['nebenstellen'][0]
            xml = a.snom_datei(x, c['tasten'])
            for wert in (f'blf &lt;sip:*41{n1}@{{{{HOST}}}};user=phone&gt;', f'blf &lt;sip:*42{n1}@{{{{HOST}}}};user=phone&gt;', 'speed *8',
                         'blf &lt;sip:703@{{HOST}};user=phone&gt;', 'blf &lt;sip:701@{{HOST}};user=phone&gt;'):
                self.assertIn(f'perm="">{wert}</fkey>', xml)
            alles = '\n'.join(a.render(c).values())
            self.assertIn(f'exten => *41{n1},hint,Custom:kfxdnd{n1}\n', alles)
            self.assertIn('exten => _*8XXX,1,NoOp(Anruf von ${EXTEN:2} heranholen)\n same => n,PickupChan(PJSIP/${EXTEN:2})\n', alles)
            self.assertIn(f'exten => *42{n1},hint,Custom:kfxcf{n1}\n', alles)
            self.assertIn(f' same => n,GotoIf($["${{DB_EXISTS(kfxcf/{n1})}}${{KFX_CF}}"="1"]?um)\n', alles)
            self.assertIn(f' same => n,Goto(kfx-phone-local,{n2},1)\n', alles)
            self.assertIn(f'same => n,GotoIf($["${{CALLERID(num)}}"!="{n1}"]?ende)', alles, 'Umleitung schaltet nur das eigene Telefon')
            self.assertNotIn(f'exten => *42{n2},hint', alles, 'keine Umleitung auf sich selbst')
            self.assertIn('exten => *8,1,NoOp(Anruf heranholen)\n same => n,Pickup()', alles)
            self.assertIn('exten => 700,1,NoOp(Anruf parken)\n same => n,Park(default,s)', alles)
            self.assertIn('exten => 704,hint,park:704@kfx-parken\nexten => 704,1,ParkedCall(default,704)', alles)
            self.assertEqual(alles.count('call_group=1\npickup_group=1'), len(c['nebenstellen']))
            self.assertIn('parkpos => 701-704', a.base_files()['res_parking.conf'])
            for m in ('func_db', 'app_directed_pickup', 'res_parking'):
                self.assertIn(m, a.MODULES)
            # ohne Taste keine Umleitung im Wählplan; ungültige Angaben werden abgelehnt
            ohne = '\n'.join(a.render(a.check(beispiel())).values())
            self.assertNotIn('kfxcf', ohne)
            for falsch in ({'art': 'umleitung', 'ziel': ''}, {'art': 'umleitung', 'ziel': '+49301234'}, {'art': 'parken', 'ziel': '705'}):
                roh['tasten'] = [falsch]
                with self.assertRaises(a.Fehler):
                    a.check(roh)
            # Parkplätze nur, wenn die Nummern 700–704 frei sind
            belegt = beispiel()
            belegt['nebenstellen'][0]['nummer'] = '701'
            self.assertNotIn('Park(default', '\n'.join(a.render(a.check(belegt)).values()))
            belegt['tasten'] = [{'art': 'parken', 'ziel': '702'}]
            with self.assertRaises(a.Fehler):
                a.check(belegt)

    def test_warteschlange_an_ab(self):
        """Eine Taste meldet das Telefon an der Warteschlange ab und wieder an; ihre Lampe zeigt den Zustand (nur bei Telefonen der Warteschlange)."""
        with tempfile.TemporaryDirectory() as d:
            a = load(Path(d))
            roh = beispiel()
            roh['tasten'] = [{'art': 'warteschlange', 'ziel': 'egal', 'name': ''}]
            c = a.check(roh)
            self.assertEqual(c['tasten'], [{'art': 'warteschlange', 'ziel': '', 'name': 'Warteschlange'}])
            alles = '\n'.join(a.render(c).values())
            drin = [x for x in c['nebenstellen'] if x['warteschlange']]
            self.assertTrue(drin)
            for x in c['nebenstellen']:
                hint = f'exten => *40{x["nummer"]},hint,Queue:praxis_pause_PJSIP/{x["nummer"]}\n'
                xml = a.snom_datei(x, c['tasten'])
                if x['warteschlange']:
                    self.assertIn(hint, alles)
                    self.assertIn(f'label="Warteschlange" perm="">blf &lt;sip:*40{x["nummer"]}@{{{{HOST}}}};user=phone&gt;</fkey>', xml)
                else:
                    self.assertNotIn(hint, alles)
                    self.assertNotIn('*40', xml)
            self.assertIn('exten => *40,1,NoOp(Warteschlange an/ab)', alles)
            self.assertIn('same => n,PauseQueueMember(,${KFX_WS},,Praxisherz)', alles)
            self.assertIn('UnpauseQueueMember(,${KFX_WS},,Praxisherz)', alles)
            self.assertIn('read=user,agent,call\nwrite=agent,reporting\n', a.base_files()['manager.conf'])
            self.assertIn('exten => _*40X.,1,Goto(*40,1)', alles)
            self.assertIn('write=call,originate,reporting,agent', a.base_files()['manager.conf'])
            self.assertIn('Set(KFX_WS=PJSIP/${KFX_N})', alles)
            # Mit Sprachmenü sind die Mitglieder Local-Kanäle von Kienzlefon: Taste und Lampe nehmen diese Schnittstelle (alle Telefone)
            c = a.check({**roh, 'kienzlefon': {**roh.get('kienzlefon', {}), 'aktiv': True, 'tts': 'piper'}})
            alles = '\n'.join(a.render(c).values())
            self.assertIn('Set(KFX_WS=Local/${KFX_N}@kienzlefon-queue-member)', alles)
            for x in c['nebenstellen']:
                self.assertIn(f'exten => *40{x["nummer"]},hint,Queue:praxis_pause_Local/{x["nummer"]}@kienzlefon-queue-member\n', alles)
            self.assertEqual(a.WS_KIENZLEFON, 'kienzlefon-queue-member')


class OffeneKanaele(unittest.TestCase):
    """Knopf „Offene Gespräche beenden“: Kanäle aus „core show channels concise“ lesen und einzeln auflegen (Ersatz-Asterisk)."""

    def test_lesen_und_beenden(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        protokoll = t / 'aufrufe.txt'
        ersatz = t / 'asterisk'
        ersatz.write_text('#!/bin/sh\n'
                          f'echo "$4" >> {protokoll}\n'
                          'case "$4" in\n'
                          '  "core show version") echo "Asterisk 22.5.0" ;;\n'
                          '  "core show channels concise")\n'
                          '    echo "PJSIP/l2-0000000a!kfx-trunk-in!s!3!Up!Queue!praxis!+4930123456!!!3!5400!!1700000000.10"\n'
                          '    echo "Local/s@fax-out-00000001;1!fax-out!s!1!Up!SendFAX!x!!!!3!7200!!1700000000.11"\n'
                          '    echo "kaputt ohne Trenner" ;;\n'
                          'esac\n')
        ersatz.chmod(0o755)
        mod = load(t)
        mod.ASTERISK = str(ersatz)
        k = mod.kanaele()
        self.assertEqual([x['kanal'] for x in k], ['PJSIP/l2-0000000a', 'Local/s@fax-out-00000001;1'])
        self.assertEqual(k[0], {'kanal': 'PJSIP/l2-0000000a', 'kontext': 'kfx-trunk-in', 'zustand': 'Up', 'dauer': 5400})
        self.assertNotIn('+4930123456', json.dumps(k))                       # keine Rufnummern auf der Seite
        self.assertEqual(mod.kanaele_beenden(), {'ok': True, 'beendet': 2})
        aufrufe = protokoll.read_text().splitlines()
        self.assertIn('channel request hangup PJSIP/l2-0000000a', aufrufe)
        self.assertIn('channel request hangup Local/s@fax-out-00000001;1', aufrufe)
        self.assertFalse(any('kaputt' in a for a in aufrufe))
        mod.ASTERISK = '/bin/false'
        self.assertEqual(mod.kanaele(), [])
        with self.assertRaises(mod.Fehler):
            mod.kanaele_beenden()

    def test_kontakt_details(self):
        """Was das angemeldete Telefon selbst nennt: Modell und Firmware aus der Kennung, eigene Adresse aus dem Via (VPN: andere als die gesehene)."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        ersatz = t / 'asterisk'
        ersatz.write_text('#!/bin/sh\ncase "$4" in\n'
                          '  "core show version") echo "Asterisk 22.5.0" ;;\n'
                          '  "pjsip show contacts") echo "  Contact:  201/sip:201@192.0.2.7:5062;line=abc            0a1b2c3d4e Avail        12.345" ;;\n'
                          '  "pjsip show contact 201/sip:201@192.0.2.7:5062;line=abc")'
                          ' echo " user_agent           : snomD735/10.1.184.14"; echo " via_addr             : 198.51.100.50" ;;\n'
                          'esac\n')
        ersatz.chmod(0o755)
        mod = load(t)
        mod.ASTERISK = str(ersatz)
        self.assertEqual(mod.kontakt_details(), {'201': {'modell': 'D735', 'firmware': '10.1.184.14', 'eigene': '198.51.100.50'}})
        ersatz.write_text('#!/bin/sh\nexit 1\n')
        self.assertEqual(mod.kontakt_details()['201']['modell'], 'D735')   # eine Minute zwischengespeichert
        cfg = beispiel()
        cfg['nebenstellen'][0]['webmenue'] = '192.0.2.7:8080'
        self.assertEqual(mod.check(cfg)['nebenstellen'][0]['webmenue'], '192.0.2.7:8080')
        cfg['nebenstellen'][0]['webmenue'] = 'http://x/'
        with self.assertRaises(mod.Fehler):
            mod.check(cfg)

    def test_telefone_neu_einrichten(self):
        """Knopf „Neu einrichten“: nur angemeldete Telefone ohne Gespräch bekommen check-sync."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        protokoll = t / 'aufrufe.txt'
        ersatz = t / 'asterisk'
        ersatz.write_text('#!/bin/sh\n'
                          f'echo "$4" >> {protokoll}\n'
                          'case "$4" in\n'
                          '  "core show version") echo "Asterisk 22.5.0" ;;\n'
                          '  "core show channels concise") echo "PJSIP/203-0000000b!kfx-phone-local!s!3!Up!Dial!x!!!!3!60!!1700000000.12" ;;\n'
                          '  "pjsip show contacts")\n'
                          '    echo "  Contact:  201/sip:201@192.0.2.7:5062;line=abc            0a1b2c3d4e Avail        12.345"\n'
                          '    echo "  Contact:  203/sip:203@192.0.2.9:5060                     0a1b2c3d4f Avail         3.000" ;;\n'
                          'esac\n')
        ersatz.chmod(0o755)
        mod = load(t)
        mod.ASTERISK = str(ersatz)
        self.assertEqual(mod.telefone_neu({'nummern': ['201', '202', '203']}), {'ok': True, 'neu': ['201'], 'gespraech': ['203'], 'abgemeldet': ['202']})
        aufrufe = protokoll.read_text().splitlines()
        self.assertIn('pjsip send notify snom-neu endpoint 201', aufrufe)
        self.assertFalse(any('endpoint 20' in a and not a.endswith('201') for a in aufrufe))
        # „Einstellungen neu laden“: dasselbe ohne Neustart (Wunsch des Nutzers 20.12.2026)
        self.assertEqual(mod.telefone_neu({'nummern': ['201'], 'neustart': False})['neu'], ['201'])
        self.assertIn('pjsip send notify snom-laden endpoint 201', protokoll.read_text().splitlines())
        self.assertIn('[snom-laden]\nEvent=>check-sync\\;reboot=false', mod.base_files()['pjsip_notify.conf'])
        for schlecht in ({'nummern': ['201; core stop now']}, {'nummern': []}, {}):
            with self.assertRaises(mod.Fehler):
                mod.telefone_neu(schlecht)
        self.assertIn('Event=>check-sync\\;reboot=true', mod.base_files()['pjsip_notify.conf'])
        self.assertIn('res_pjsip_notify', mod.MODULES)
