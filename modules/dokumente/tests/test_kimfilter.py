"""Modul Dokumente: KIM-Filter (lib/kimfilter.py) gegen ein nachgestelltes Clientmodul. poplib spielt T2med, das echte lib/postabruf.py spielt Praxisherz.
Nur erfundene Daten; Zeitgrenzen verkürzt. An einem echten Clientmodul ist nichts davon geprüft."""
import base64
import contextlib
import fcntl
import hashlib
import importlib.util
import io
import json
import poplib
import re
import shutil
import signal
import smtplib
import socket
import socketserver
import sqlite3
import ssl
import subprocess
import sys
import tempfile
import threading
import time
import tomllib
import unittest
from email.message import EmailMessage
from pathlib import Path

MODUL = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(MODUL / 'lib'))
import kimfilter as kf  # noqa: E402

_s = importlib.util.spec_from_file_location('kim_clientmodul', MODUL / 'tests' / 'kim-clientmodul.py')
cm = importlib.util.module_from_spec(_s)
_s.loader.exec_module(cm)
POST = (MODUL / 'src/Post.php').read_text(encoding='utf-8')
ID, ADRESSE, PW = '0a1b2c3d', 'praxis@beispiel.kim.example', 'geheim-Beispiel'
NUTZER = ADRESSE + '#mail.example.org:995#1#KOM_LE#7'
BRIEF, EAU, MAIL = 'Arztbrief;VHitG-Versand;V1.2', 'eAU;Lieferung;V1.2', 'KIM-Mail;Default;V1.0'
ZU = 'X-KIM-DecryptionResult: 04\r\n'
OFFEN = ssl._create_unverified_context()


def dienste(name: str) -> list:
    return re.findall(r"'([^']+)'", re.search(r'const ' + name + r' = \[(.*?)\]', POST, re.S).group(1))


def echt(uid: str, dienst: str, pdf: bool = True):
    """Richtige MIME-Nachricht, damit postabruf.py sie auswerten kann."""
    m = EmailMessage()
    m['From'], m['To'], m['Subject'], m['Date'] = 'arzt@example.org', ADRESSE, 'Beispiel ' + uid, 'Fri, 11 Dec 2026 10:15:00 +0100'
    m['X-KIM-Dienstkennung'] = dienst
    m.set_content('Beispieltext\n.Zeile mit Punkt\n')
    if pdf:
        m.add_attachment(b'%PDF-1.4 ' + uid.encode() + b'\n' * 50, maintype='application', subtype='pdf', filename='brief.pdf')
    return cm.Nachricht.aus(uid, m.as_bytes().replace(b'\r\n', b'\n').replace(b'\n', b'\r\n'))


class Basis(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.z = Path(tempfile.mkdtemp(prefix='ph-kimzert-'))
        cls.addClassCleanup(shutil.rmtree, cls.z)
        _, cls.abdruck = kf.zertifikat(cls.z / 'z', ['127.0.0.1', 'clientmodul.example.org'])

    def setUp(self):
        self.o = Path(tempfile.mkdtemp(prefix='ph-kimfilter-'))
        self.addCleanup(shutil.rmtree, self.o, ignore_errors=True)
        (self.o / 'dokumente').mkdir()
        (self.o / 'run/dokumente').mkdir(parents=True)
        self.daten, self.run_ = self.o / 'dokumente', self.o / 'run/dokumente'
        shutil.copytree(self.z / 'z', self.daten / 'kimfilter')
        with self.db() as db:
            db.execute('PRAGMA journal_mode=WAL')
            db.execute('CREATE TABLE post_gesehen (postfach TEXT, kennung TEXT, stand TEXT, versuche INTEGER DEFAULT 1, zeit INTEGER, PRIMARY KEY (postfach, kennung))')
            db.execute('CREATE TABLE kim_frei (postfach TEXT, kennung TEXT, grund TEXT, zeit INTEGER, geholt INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (postfach, kennung))')
        self.err = io.StringIO()
        self.w = None
        alt, kf.melde = kf.melde, lambda t: self.err.write(t + '\n')
        self.addCleanup(setattr, kf, 'melde', alt)

    @contextlib.contextmanager
    def db(self):
        with contextlib.closing(sqlite3.connect(self.daten / 'dokumente.db', timeout=5)) as db, db:
            yield db

    def stand(self, uid, stand):
        with self.db() as db:
            db.execute('INSERT OR REPLACE INTO post_gesehen (postfach, kennung, stand, zeit) VALUES (?, ?, ?, 1)', (ID, uid, stand))

    def frei_liste(self):
        with self.db() as db:
            return dict(db.execute('SELECT kennung, grund FROM kim_frei WHERE postfach = ?', (ID,)).fetchall())

    def einstellen(self, modus='alles', quellen=('127.0.0.1',), smtp=0, **mehr):
        konto = {'id': ID, 'adresse': ADRESSE, 'host': '127.0.0.1', 'port': self.cm.port, 'sicher': 'tls', 'abdruck': self.abdruck, 'smtp_port': smtp,
                 'sperre': str(self.daten / '.kim-0123456789ab.lock')} | mehr
        neu = self.daten / 'kimfilter.json.tmp'
        neu.write_text(json.dumps({'format': 1, 'modus': modus, 'quellen': list(quellen), 'konten': [konto]}))
        neu.replace(self.daten / 'kimfilter.json')

    def start(self, *nachrichten, grenzen=None, **mehr):
        self.box = cm.Postfach(nachrichten, PW)
        self.andere = cm.Postfach([cm.Nachricht('x1', BRIEF)], PW)
        self.cm = cm.Clientmodul({ADRESSE: self.box, 'zweit@beispiel.kim.example': self.andere}, str(self.z / 'z/zert.pem'), str(self.z / 'z/schluessel.pem'))
        self.addCleanup(self.cm.server_close)
        self.addCleanup(self.cm.shutdown)
        self.einstellen(**mehr)
        self.neustart(grenzen)

    def neustart(self, grenzen=None):
        if self.w:
            self.w.anhalten()
            self.faden.join(10)
        self.w = kf.Dienst(self.daten, self.run_, (0, 0), {'takt': 0.05, 'stand': 0, 'auslauf': 1} | (grenzen or {}), '127.0.0.1')
        self.addCleanup(self.w.anhalten)
        self.faden = threading.Thread(target=self.w.laufen, daemon=True)
        self.faden.start()
        self.warte(lambda: 'pop' in self.w.hoerer)

    def warte(self, f, sek=5):
        bis = time.monotonic() + sek
        while time.monotonic() < bis:
            if f():
                return
            time.sleep(0.02)
        self.fail('Zeit abgelaufen')

    def t2(self, pw=PW, nutzer=NUTZER, port=None) -> poplib.POP3:
        v = poplib.POP3_SSL('127.0.0.1', port or self.w.port('pop'), timeout=20, context=OFFEN)
        self.addCleanup(v.close)
        v.user(nutzer)
        v.pass_(pw)
        return v

    def sicht(self, **kw):
        v = self.t2(**kw)
        aus = [z.split()[1].decode() for z in v.uidl()[1]]
        v.quit()
        self.frei()
        return aus

    def frei(self):
        """warten, bis Filter und Clientmodul das Ende einer Sitzung bemerkt haben"""
        self.warte(lambda: not self.w.offen and not self.box.belegt)

    def lage(self) -> dict:
        self.frei()
        self.w.stand.pflege(sofort=True)
        return json.loads((self.run_ / 'kimfilter.json').read_text())

    def lage_ohne_warten(self) -> dict:
        self.w.stand.pflege(sofort=True)
        return json.loads((self.run_ / 'kimfilter.json').read_text())

    def zuletzt(self) -> dict:
        return self.lage()['zuletzt'][ID]

    def abruf(self, mit_sperre=True):
        """Ein Lauf des echten Abrufprogramms; Merkliste, kim_frei und Löschen wie in Post::abrufen."""
        ziel = self.o / 'ziel'
        ziel.mkdir(exist_ok=True)
        with open(self.daten / '.kim-0123456789ab.lock', 'a') as s:
            if mit_sperre:
                fcntl.flock(s, fcntl.LOCK_EX)
            with self.db() as db:
                zeilen = db.execute('SELECT kennung, stand FROM post_gesehen WHERE postfach = ?', (ID,)).fetchall()
            kennt = [u for u, _ in zeilen] + list(self.frei_liste())

            def rufen(**a):
                auftrag = {'modus': 'abruf', 'kim': True, 'protokoll': 'pop3', 'host': '127.0.0.1', 'port': self.cm.port, 'sicher': 'tls', 'abdruck': self.abdruck,
                           'nutzer': NUTZER, 'passwort': PW, 'ordner': '', 'ohne_dienste': [*dienste('OHNE_DIENSTE'), *dienste('KEINE_BEFUNDE')],
                           'nur_dienste': dienste('BEFUND_DIENSTE'), 'sichere_dienste': dienste('SICHERE_DIENSTE'), 'ziel': str(ziel), 'max': 20} | a
                p = subprocess.run([sys.executable, '-I', '-B', str(MODUL / 'lib/postabruf.py')], input=json.dumps(auftrag), capture_output=True, text=True, timeout=50)
                return json.loads(p.stdout)
            r = rufen(kennt=kennt, weg=[u for u, st in zeilen if st == 'ok'])
            if not r['ok']:
                return r
            for n in r['nachrichten']:
                self.stand(n['kennung'], n['stand'])
            ok = [n['kennung'] for n in r['nachrichten'] if n['stand'] == 'ok']
            if ok:
                r['geloescht'] += rufen(kennt=r['alle'], weg=ok, max=-1).get('geloescht', [])
        return r


class Filter(Basis):
    def test_verborgenes_ist_ueberall_unerreichbar(self):
        self.start(cm.Nachricht('b1', BRIEF, b'geheim1\r\n'), cm.Nachricht('e1', EAU, b'eins\r\n'), cm.Nachricht('m1', MAIL, b'geheim2\r\n'),
                   cm.Nachricht('e2', 'eEB;Bescheinigung;V2.0', b'zwei\r\n'))
        v = self.t2()
        g = [m.groesse for m in self.box.n]
        self.assertEqual(v.stat(), (2, g[1] + g[3]))
        self.assertEqual(v.list()[1], [b'1 %d' % g[1], b'2 %d' % g[3]])
        self.assertEqual(v.uidl()[1], [b'1 e1', b'2 e2'])
        self.assertEqual((v.list(2), v.uidl(2)), (b'+OK 2 %d' % g[3], b'+OK 2 e2'))
        self.assertIn(b'eins', v.retr(1)[1])
        self.assertIn(b'zwei', v.retr(2)[1])
        self.assertIn(b'X-KIM-Dienstkennung: eEB;Bescheinigung;V2.0', v.top(2, 0)[1])
        vorher = len(self.box.log)
        for nr in ('3', '4', '0', '-1', '99999999', '1e1', '\u0663'):
            for b in ('LIST', 'UIDL', 'RETR', 'DELE', 'TOP'):
                with self.subTest(b + nr), self.assertRaises(poplib.error_proto):
                    v.sock.sendall(f'{b} {nr}{" 0" if b == "TOP" else ""}\r\n'.encode())
                    v._getresp()
        self.assertEqual(len(self.box.log), vorher, 'nichts davon darf das Clientmodul erreichen')
        v.quit()
        self.assertEqual(self.box.uids(), ['b1', 'e1', 'm1', 'e2'])
        z = self.zuletzt()
        self.assertEqual((z['gezeigt'], z['verborgen'], z['ok'], z['meldung'], 'probe' in z), (2, 2, True, '', False))
        self.assertLess(abs(z['zeit'] - time.time()), 30)

    def test_nummern_dele_rset_quit(self):
        self.start(*[cm.Nachricht(f'n{i}', BRIEF if i % 2 else EAU, b'R%d\r\n' % i) for i in range(1, 9)])   # sichtbar n2 n4 n6 n8
        v = self.t2()
        v.dele(2)
        self.box.dazu(cm.Nachricht('neu', EAU))                          # kommt während der Sitzung an
        self.assertEqual(v.uidl()[1], [b'1 n2', b'3 n6', b'4 n8'])
        self.assertIn(b'R6', v.retr(3)[1])
        for f in (v.retr, v.dele, v.list, v.uidl):
            with self.assertRaises(poplib.error_proto):
                f(2)
        v.rset()
        self.assertIn(b'R4', v.retr(2)[1])
        v.noop()
        v.dele(4)
        v.dele(1)
        self.assertEqual(len(self.box.uids()), 9, 'vor QUIT ist nichts gelöscht')
        v.quit()
        self.assertEqual(self.box.uids(), ['n1', 'n3', 'n4', 'n5', 'n6', 'n7', 'neu'])

    def test_stufen(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('e1', EAU), cm.Nachricht('m1', MAIL), cm.Nachricht('o1', BRIEF), modus='briefe')
        self.stand('o1', 'ok')
        self.assertEqual(self.sicht(), ['e1', 'm1'])
        self.einstellen('durchreichen')                                  # geänderte Einstellung gilt ohne Neustart
        self.warte(lambda: self.w.e['modus'] == 'durchreichen')
        self.assertEqual(self.sicht(), ['b1', 'e1', 'm1', 'o1'])
        z = self.zuletzt()
        self.assertEqual((z['gezeigt'], z['verborgen'], z['probe']), (4, 2, True), 'zum Testen: gezählt, aber nichts verborgen')
        self.einstellen('alles')
        self.warte(lambda: self.w.e['modus'] == 'alles')
        self.assertEqual(self.sicht(), ['e1'])
        self.assertEqual(self.frei_liste(), {})

    def test_ohne_kennung_entscheidet_der_abruf(self):
        """Ohne Dienstkennung: erst der Abruf weiß, ob ein Mensch geschrieben hat. Übernommenes bleibt verborgen, alles andere bekommt T2med."""
        self.start(cm.Nachricht('text', None), cm.Nachricht('daten', None), cm.Nachricht('eau', EAU))
        self.assertEqual(self.sicht(), ['eau'])
        self.assertEqual(self.lage()['dienst']['name'], EAU)
        self.stand('text', 'ok')
        self.stand('daten', 'dienst')
        self.assertEqual(self.sicht(), ['daten', 'eau'])
        self.assertEqual(kf.kennung_lesbar(b'X-KIM-Dienstkennung: eAU;<b>"x"\r\n\r\n'), 'eAU;bx')

    def test_kennungen_im_zweifel_zeigen(self):
        faelle = {'fremd': 'Neuer-Dienst;Lieferung;V9', 'zwei': [BRIEF, EAU], 'quittung': 'Arztbrief;Eingangsbestaetigung;V1.2',
                  'abwesend': 'KIM-Mail;Abwesend;V1.0', 'aehnlich': 'Arztbriefe;VHitG-Versand;V1.2'}
        zu = {'gross': 'ARZTBRIEF;vhitg-versand;V1.2', 'platz': ' Arztbrief ; VHitG-Versand;V1.3', 'falte': 'KIM-Mail;\r\n Default;V1.0'}
        mehr = [cm.Nachricht('gelesen', None, kopf='Content-Type: multipart/report; report-type=disposition-notification\r\n'),
                cm.Nachricht('bericht', MAIL, kopf='Content-Type: multipart/report; report-type=delivery-status\r\n'),
                cm.Nachricht('fehler', BRIEF, kopf='X-KIM-Fehlermeldung: 4009\r\n'),
                cm.Nachricht('notiz', MAIL, kopf='Auto-Submitted: auto-replied\r\n'), cm.Nachricht('doppelt', BRIEF), cm.Nachricht('doppelt', BRIEF)]
        self.start(*[cm.Nachricht(u, d) for u, d in {**faelle, **zu}.items()], *mehr)
        self.assertEqual(self.sicht(), [*faelle, 'gelesen', 'bericht', 'fehler', 'notiz', 'doppelt', 'doppelt'])

    def test_stand_des_abrufs_geht_vor(self):
        zeigt, haelt = ('dienst', 'leer', 'alt', 'gesehen', 'gross', 'teil', 'fehler', 'defekt'), ('ok', 'warten', 'virus', 'versuch')
        self.start(*[cm.Nachricht(s, BRIEF) for s in (*zeigt, *haelt)], cm.Nachricht('frei', BRIEF), cm.Nachricht('hand', BRIEF), grenzen={'frist': 0})
        for s in (*zeigt, *haelt):
            self.stand(s, s)
        self.stand('hand', 'warten')
        with self.db() as db:
            db.executemany("INSERT INTO kim_frei (postfach, kennung, grund, zeit) VALUES (?, ?, 'hand', 1)", [(ID, 'frei'), (ID, 'hand')])
        self.assertEqual(self.sicht(), [*zeigt, 'frei', 'hand'], 'auch nach Ablauf der Frist bleiben diese verborgen')
        self.assertFalse([x for x in self.box.log if x[0] == 'TOP'], 'bekannter Stand braucht kein TOP')
        self.assertEqual(self.frei_liste(), {'frei': 'hand', 'hand': 'hand'})

    def geholt(self, uid) -> bool:
        with self.db() as db:
            return db.execute('SELECT geholt FROM kim_frei WHERE kennung = ?', (uid,)).fetchone()[0] > 0

    def test_abholung_der_freigegebenen_wird_vermerkt(self):
        """„An T2med geben“: sichtbar trotz Stand ok; zurücknehmen geht nur, bis T2med den Inhalt geholt hat."""
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('b2', BRIEF), modus='briefe')
        self.stand('b1', 'ok')
        self.stand('b2', 'ok')
        with self.db() as db:
            db.execute("INSERT INTO kim_frei (postfach, kennung, grund, zeit) VALUES (?, 'b1', 'hand', 1)", (ID,))
        v = self.t2()
        self.assertEqual([z.split()[1] for z in v.uidl()[1]], [b'b1'])
        v.top(1, 0)
        self.assertFalse(self.geholt('b1'), 'nur die Kopfzeilen')
        v.retr(1)
        self.assertTrue(self.geholt('b1'))
        v.quit()
        self.frei()
        self.assertEqual(self.box.uids(), ['b1', 'b2'])

    def test_uebernommenes_bleibt_bis_zum_loeschen_verborgen(self):
        """Filter aus oder auf Durchreichen gestellt, bevor Praxisherz die übernommenen Nachrichten gelöscht hat (rest)."""
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('o1', BRIEF), cm.Nachricht('e1', EAU), modus='durchreichen', rest=True)
        self.stand('o1', 'ok')
        self.assertEqual(self.sicht(), ['b1', 'e1'])
        z = self.zuletzt()
        self.assertEqual((z['gezeigt'], z['verborgen'], z['probe']), (2, 2, True))

    def test_stufe_nur_fuer_ein_konto(self):
        """Postfach in Praxisherz ausgeschaltet: niemand übernimmt mehr, also alles zeigen außer dem schon Übernommenen."""
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('o1', BRIEF), modus='alles')
        self.stand('o1', 'ok')
        d = json.loads((self.daten / 'kimfilter.json').read_text())
        d['konten'][0] |= {'rest': True, 'modus': 'durchreichen'}
        (self.daten / 'kimfilter.json').write_text(json.dumps(d))
        self.warte(lambda: self.w.e['konten'][0]['rest'])
        self.assertEqual(self.sicht(), ['b1'])

    def test_regeln_wie_im_abruf(self):
        """Was der Filter zurückhält, muss der Abruf auch übernehmen wollen."""
        import postabruf as pa
        for kennung, art in kf.ARTEN.items():
            self.assertIn(art, ('brief', 'mail'))
            self.assertTrue(pa.dienst_passt(kennung, dienste('SICHERE_DIENSTE')), kennung)
            self.assertFalse(pa.dienst_passt(kennung, [*dienste('OHNE_DIENSTE'), *dienste('KEINE_BEFUNDE')]), kennung)


class Frist(Basis):
    def test_frist_gibt_frei_und_haelt_es_fest(self):
        self.start(echt('b1', BRIEF), cm.Nachricht('w1', BRIEF), cm.Nachricht('o1', BRIEF), cm.Nachricht('z1', BRIEF, kopf=ZU), cm.Nachricht('z2', None, kopf=ZU),
                   cm.Nachricht('ze', EAU, kopf=ZU), grenzen={'frist': 2})
        self.stand('w1', 'warten')
        self.stand('o1', 'ok')
        self.assertEqual(self.sicht(), ['ze'], 'nicht Entschlüsseltes der Praxissoftware geht wie bisher durch')
        self.neustart({'frist': 2})                                      # die Frist übersteht einen Neustart
        time.sleep(2.1)
        self.assertEqual(self.sicht(), ['b1', 'ze'], 'Übernommenes und nicht Entschlüsseltes nie von selbst')
        self.assertEqual(self.frei_liste(), {'b1': 'frist'})
        self.assertEqual(self.zuletzt()['meldung'], kf.ZU_TEXT)
        r = self.abruf()
        self.assertNotIn('b1', [n['kennung'] for n in r['nachrichten']], 'einmal gezeigt gehört sie T2med')
        z1 = next(m for m in self.box.n if m.uid == 'z1')
        z1.kopf = z1.kopf.replace(b'Result: 04', b'Result: 00')          # Karte steckt wieder
        with self.db() as db:
            db.execute("DELETE FROM post_gesehen WHERE kennung = 'z1'")
        self.assertIn('z1', self.sicht(), 'inzwischen entschlüsselt: normale Regel, hier Frist vorbei')
        self.assertEqual(self.frei_liste(), {'b1': 'frist', 'z1': 'frist'})

    def test_server_war_aus(self):
        """Nach einer Nacht ohne Server fragt T2med vor dem ersten Abruf: Die Frist beginnt erst mit dem ersten Blick."""
        self.start(echt('b1', BRIEF))
        self.assertEqual(self.sicht(), [])
        self.assertEqual([n['stand'] for n in self.abruf()['nachrichten']], ['ok'])
        self.assertEqual((self.box.uids(), self.frei_liste()), ([], {}))

    def test_sicherung_zurueckgespielt(self):
        """Längst Übernommenes, das die Datenbank nicht mehr kennt: Die Frist beginnt neu, Praxisherz holt es noch einmal."""
        self.start(echt('b1', BRIEF), grenzen={'frist': 1})
        self.stand('b1', 'ok')
        self.assertEqual(self.sicht(), [])
        d = self.run_ / 'kimfilter-merk.json'
        vorher = d.stat().st_mtime_ns
        time.sleep(1.1)
        self.assertEqual((self.sicht(), d.stat().st_mtime_ns), ([], vorher))
        with self.db() as db:
            db.execute("DELETE FROM post_gesehen WHERE kennung = 'b1'")
        self.assertEqual((self.sicht(), self.frei_liste()), ([], {}), 'T2med fragt zuerst: bleibt verborgen')
        self.assertEqual([n['stand'] for n in self.abruf()['nachrichten']], ['ok'])

    def test_datenbank_fehlt(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('e1', EAU), grenzen={'datenbank': 1})
        self.assertEqual(self.sicht(), ['e1'])
        for p in self.daten.glob('dokumente.db*'):
            p.rename(p.with_name('weg-' + p.name))
        self.assertEqual(self.sicht(), ['e1'], 'kurze Störung: nur Systemnachrichten')
        self.assertEqual(self.zuletzt()['meldung'], kf.DATENBANK)
        time.sleep(1.1)
        self.assertEqual(self.sicht(), ['b1', 'e1'], 'länger: alles durchreichen')
        self.assertFalse((self.daten / 'dokumente.db').exists(), 'Filter legt keine Datenbank an')
        for p in self.daten.glob('weg-dokumente.db*'):
            p.rename(p.with_name(p.name[4:]))
        self.assertEqual(self.sicht(), ['b1', 'e1'])
        self.assertEqual(self.frei_liste(), {'b1': 'frist'}, 'nachgetragen, damit der Abruf sie nicht zusätzlich übernimmt')

    def test_freigabe_nicht_schreibbar(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('o1', BRIEF), grenzen={'frist': 0, 'datenbank': 1.5})
        self.stand('o1', 'ok')
        self.w.freigeben = lambda *_: False
        self.w.db_gut[ID] = time.time()
        self.assertEqual(self.sicht(), [], 'erst festhalten, dann zeigen')
        time.sleep(1.6)
        self.assertEqual(self.sicht(), ['b1'], 'Übernommenes bleibt auch dann verborgen')
        del self.w.freigeben
        self.sicht()
        self.assertEqual(self.frei_liste(), {'b1': 'frist'})

    def test_merkdatei(self):
        self.start(cm.Nachricht('b1', BRIEF))
        self.sicht()
        d = self.run_ / 'kimfilter-merk.json'
        vorher = d.stat()
        self.sicht()
        self.assertEqual((d.stat().st_ino, d.stat().st_mtime_ns, d.stat().st_mode & 0o777), (vorher.st_ino, vorher.st_mtime_ns, 0o600), 'unverändert: nicht neu geschrieben')
        for kaputt in ('', '[]', '{"konten": {"x": 1}}'):
            d.write_text(kaputt)
            self.assertEqual(kf.Merker(d).konten, {})


class Stoerung(Basis):
    def test_top_fehlt(self):
        self.start(cm.Nachricht('b1', BRIEF), *[cm.Nachricht(f'e{i}', EAU) for i in range(6)], grenzen={'frist': 2})
        self.box.top = 'fehlt'
        self.assertEqual(self.sicht(), [], 'ohne TOP wartet alles auf das Urteil von Praxisherz')
        self.assertEqual(len([x for x in self.box.log if x[0] == 'TOP']), 3)
        self.assertEqual(self.zuletzt()['meldung'], kf.OHNE_TOP)
        self.stand('e1', 'dienst')
        self.assertEqual(self.sicht(), ['e1'])
        self.box.top = 'ganz'                                            # Server liefert trotz „0“ die ganze Nachricht
        self.assertEqual(self.sicht(), [f'e{i}' for i in range(6)])
        time.sleep(2.1)
        self.assertEqual(len(self.sicht()), 7)

    def test_top_haengt(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('e1', EAU), cm.Nachricht('e2', EAU), grenzen={'top_einzeln': 0.5})
        self.box.top, self.box.sperren = 'haengt', False                 # die hängende Sitzung belegt das Postfach noch
        self.stand('e1', 'dienst')
        self.assertEqual(self.sicht(), ['e1'], 'meldet sich selbst neu an und kommt ohne TOP aus')
        zahl = len([x for x in self.box.log if x[0] == 'TOP'])
        self.neustart()
        self.assertEqual(self.sicht(), ['e1'])
        self.assertEqual(len([x for x in self.box.log if x[0] == 'TOP']), zahl, 'einen Tag lang nicht noch einmal, auch nach einem Neustart')

    def test_top_langsam(self):
        self.start(*[cm.Nachricht(f'e{i}', EAU) for i in range(6)], grenzen={'top_gesamt': 0.5})
        self.box.dauer = {'TOP': 0.2}
        zahlen = [len(self.sicht()) for _ in range(3)]
        self.assertEqual(zahlen[-1], 6, zahlen)
        self.assertLess(zahlen[0], 6, 'die Anmeldung wartet nicht auf alle')

    def test_langsame_antworten_und_lange_pausen(self):
        """Gegenprobe: große Nachricht braucht lange bis zur ersten Antwort, T2med rechnet lange zwischen zwei Befehlen."""
        self.assertGreaterEqual(kf.GRENZEN['stille'], 600)
        self.assertGreaterEqual(kf.GRENZEN['server'], 300)
        self.start(cm.Nachricht('e1', EAU), cm.Nachricht('e2', EAU), grenzen={'top_einzeln': 1, 'top_gesamt': 1, 'satzende': 0.2})
        self.box.dauer = {'RETR': 1.5}
        v = self.t2()
        for i in (1, 2):
            v.retr(i)
            time.sleep(0.5)
            v.dele(i)
        v.quit()
        self.assertEqual(self.box.uids(), [])

    def test_uidl_geht_nicht(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('e1', EAU))
        self.box.uidl_geht = False
        v = self.t2()
        self.assertEqual(v.stat()[0], 2)
        with self.assertRaises(poplib.error_proto):
            v.uidl()
        v.quit()
        self.assertEqual(self.zuletzt()['meldung'], kf.OHNE_UIDL)
        self.box.uidl_geht = True
        self.sicht()
        self.box.uidl_geht = False
        with self.assertRaisesRegex(poplib.error_proto, 'SYS/TEMP'):     # nur eine Störung: nie Übernommenes zeigen
            self.t2()

    def test_zeilenende_nur_lf(self):
        text = b'eins\r\n.zwei\r\n\r\ndrei\r\n'
        self.start(cm.Nachricht('b1', BRIEF, text), cm.Nachricht('e1', EAU, text), grenzen={'satzende': 0.3})
        for lf in (True, False):
            self.box.lf = lf
            v = self.t2()
            self.assertEqual(v.stat()[0], 1)
            self.assertEqual(v.retr(1)[1][-4:], [b'eins', b'.zwei', b'', b'drei'])
            v.quit()
        self.box.n[0].kopf = self.box.n[0].kopf.replace(b'\r\n', b'\n')  # nur die Kopfzeilen
        (self.run_ / 'kimfilter-merk.json').unlink()
        self.neustart({'satzende': 0.3})
        self.assertEqual(self.sicht(), ['e1'])
        # Server endet mit CRLF, der Text selbst mit LF
        self.box.n[1].rumpf = b'ohne Umbruch am Ende\n'
        v = self.t2()
        self.assertEqual(v.retr(1)[1][-1], b'ohne Umbruch am Ende')
        v.quit()

    def test_ende_erkennen_an_jeder_stelle(self):
        for lf, ganz, rest in ((False, b'a\r\n..\r\n..x\r\n\n.\r\nb\n.\nc\r\n.\r\nREST', b'REST'), (True, b'a\n..\n..x\n\n.\nREST', b'REST'), (False, b'.\r\n', b'')):
            for teil in range(1, len(ganz) + 1):
                a, b = socket.socketpair()
                e = kf.Leitung(b, 1)
                e.nur_lf = lf
                folge = iter([ganz[i:i + teil] for i in range(0, len(ganz), teil)])
                e._lesen = lambda bis, folge=folge: next(folge)
                self.assertEqual(b''.join(e.strom()), ganz[:len(ganz) - len(rest)], (lf, teil))
                a.close()
                b.close()

    def test_abbruch_loescht_nichts(self):
        self.start(cm.Nachricht('e1', EAU), cm.Nachricht('e2', EAU, b'x' * 70 + b'\r\n'))
        v = self.t2()
        v.dele(1)
        v.sock.shutdown(socket.SHUT_RDWR)
        v.close()
        self.frei()
        self.assertEqual(self.box.uids(), ['e1', 'e2'])
        self.assertEqual((self.zuletzt()['ok'], self.zuletzt()['meldung']), (False, kf.ABBRUCH))
        # Clientmodul bricht mitten in RETR ab: T2med bekommt nie ein ordentliches Ende
        self.box.n[1].strom = lambda: iter([b'zeile\r\n' * 5000] * 20)
        self.box.abbruch_nach = 200000
        v = self.t2()
        v.dele(1)
        with self.assertRaises((poplib.error_proto, OSError)):
            v.retr(2)
        v.close()
        self.frei()
        self.assertEqual(self.box.uids(), ['e1', 'e2'])
        self.assertEqual((self.zuletzt()['ok'], self.zuletzt()['gut'] > 0, self.zuletzt()['seit'] > 0), (False, True, True), 'gut ist der Abruf davor')
        # Löschen beim QUIT scheitert: Das -ERR kommt an
        self.box.abbruch_nach, self.box.quit_fehler = 0, True
        v = self.t2()
        v.dele(1)
        with self.assertRaises(poplib.error_proto):
            v.quit()
        self.assertEqual(self.box.uids(), ['e1', 'e2'])
        self.assertFalse(self.zuletzt()['ok'])


class Anmeldung(Basis):
    def test_falsches_passwort_nur_einmal(self):
        self.start(cm.Nachricht('e1', EAU))
        for _ in range(3):
            with self.assertRaisesRegex(poplib.error_proto, r'\[AUTH\]'):
                self.t2(pw='falsch')
            self.frei()
        self.assertEqual(self.box.falsch, 1, 'genau ein Versuch beim Clientmodul (Kontosperre)')
        self.assertEqual(self.zuletzt()['meldung'], kf.PASSWORT)
        self.assertEqual(self.sicht(), ['e1'])
        self.box.passwort = 'falsch'                                     # beim Anbieter geändert: Einstellung neu gespeichert
        self.einstellen('briefe')
        self.warte(lambda: self.w.e['modus'] == 'briefe')
        self.assertEqual(self.sicht(pw='falsch'), ['e1'])

    def test_gesperrte_karte_klingt_wie_falsches_passwort(self):
        self.start(cm.Nachricht('e1', EAU), grenzen={'passwort': 0.4, 'passwort_oft': 60})
        self.box.ablehnung = '-ERR [AUTH] Authentication failed'
        for versuche in (1, 1):
            with self.assertRaises(poplib.error_proto):
                self.t2(pw='anders')
            self.frei()
            self.assertEqual(self.box.falsch, versuche)
        seit, self.box.passwort = self.zuletzt()['seit'], 'anders'      # Karte freigeschaltet: dasselbe Passwort gilt wieder
        self.assertGreater(seit, 0)
        self.assertEqual(self.zuletzt()['gut'], 0)
        time.sleep(0.5)
        self.assertEqual(self.sicht(pw='anders'), ['e1'])
        z = self.zuletzt()
        self.assertEqual((z['ok'], z['seit'], z['gut'] >= seit, self.w.abgelehnt), (True, 0, True, {}))
        for _ in range(2):                                               # zweimal hintereinander abgelehnt: lange Pause
            with self.assertRaises(poplib.error_proto):
                self.t2(pw='falsch')
            self.frei()
            time.sleep(0.5)
        with self.assertRaises(poplib.error_proto):
            self.t2(pw='falsch')
        self.assertEqual(self.box.falsch, 3)
        self.assertGreaterEqual(self.zuletzt()['gut'], z['gut'])

    def test_stoerung_ist_kein_falsches_passwort(self):
        self.start(cm.Nachricht('e1', EAU), grenzen={'passwort': 0.5})
        for text, versuche in (('-ERR [SYS/TEMP] Konnektor: Authentifizierung nicht moeglich', 2), ('-ERR Karte nicht gesteckt', 2), ('-ERR Authentication failed', 1)):
            self.box.ablehnung, self.box.falsch = text, 0
            for _ in range(2):
                with self.assertRaises(poplib.error_proto):
                    self.t2(pw='anders')
                self.frei()
            self.assertEqual(self.box.falsch, versuche, text)
        time.sleep(0.6)
        with self.assertRaises(poplib.error_proto):
            self.t2(pw='anders')
        self.assertEqual(self.box.falsch, 2, 'unklare Ablehnung: nach einer Pause wieder')

    def test_auth_plain_und_einschleusen(self):
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('e1', EAU))

        def roh(*zeilen, ende=b'\r\n'):
            s = OFFEN.wrap_socket(socket.create_connection(('127.0.0.1', self.w.port('pop')), 5))
            with s, s.makefile('rwb', 0) as f:
                aus = [f.readline()]
                for z in zeilen:
                    f.write(z + ende)
                    aus.append(f.readline())
            self.frei()
            return aus
        gut = base64.b64encode(f'\0{NUTZER}\0{PW}'.encode())
        self.assertEqual(roh(b'AUTH PLAIN ' + gut, b'STAT')[2][:6], b'+OK 1 ')
        self.assertEqual(roh(b'AUTH PLAIN', gut, b'STAT', ende=b'\n')[3][:6], b'+OK 1 ')
        boese = base64.b64encode(f'\0{NUTZER}\r\nPASS {PW}\r\nDELE 1\0{PW}'.encode())
        n = len(self.box.log)
        self.assertTrue(roh(b'AUTH PLAIN ' + boese)[1].startswith(b'-ERR'))
        self.assertTrue(roh(b'STAT')[1].startswith(b'-ERR'))
        self.assertTrue(roh(b'USER ' + b'a' * 5000)[1].startswith(b'-ERR'))
        self.assertEqual(len(self.box.log), n)

    def test_konto_erkennen(self):
        self.start(cm.Nachricht('b1', BRIEF))
        self.assertEqual(self.sicht(nutzer=' ' + NUTZER.replace('#', ' #', 1)), [], 'Leerzeichen vor # ändern nichts')
        self.assertEqual(self.lage()['unbekanntes_konto'], 0)
        v = self.t2(nutzer=NUTZER.replace('praxis@', 'zweit@'))
        self.assertEqual(v.uidl()[1], [b'1 x1'], 'unbekannt: ungefiltert')
        v.quit()
        self.assertGreater(self.lage()['unbekanntes_konto'], 0)

    def test_clientmodul_falsch_oder_aus(self):
        self.start(cm.Nachricht('e1', EAU))
        self.einstellen(abdruck='0' * 64)
        self.warte(lambda: self.w.e['konten'][0]['abdruck'] == '0' * 64)
        with self.assertRaisesRegex(poplib.error_proto, 'SYS/TEMP'):
            self.t2()
        self.assertEqual((self.box.falsch, self.box.log, self.zuletzt()['meldung']), (0, [], kf.ZERTIFIKAT))
        with socket.create_server(('127.0.0.1', 0)) as s:
            port = s.getsockname()[1]
        self.einstellen(port=port)
        self.warte(lambda: self.w.e['konten'][0]['port'] == port)
        with self.assertRaisesRegex(poplib.error_proto, 'SYS/TEMP'):
            self.t2()
        self.assertEqual(self.zuletzt()['meldung'], kf.KEIN_CLIENTMODUL)

    def test_sperre_und_beschaeftigt(self):
        self.start(echt('b1', BRIEF), echt('e1', EAU), grenzen={'sperre': 0.3})
        with open(self.daten / '.kim-0123456789ab.lock', 'a') as s:      # Abruf läuft
            fcntl.flock(s, fcntl.LOCK_EX)
            with self.assertRaisesRegex(poplib.error_proto, 'IN-USE'):
                self.t2()
        self.assertEqual((self.zuletzt()['meldung'], self.box.log), (kf.BELEGT_TEXT, []))

        def belegt():
            with open(self.run_ / 'kimfilter.lock') as f:
                try:
                    fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)
                except BlockingIOError:
                    return True
                return False
        self.assertFalse(belegt())
        v = self.t2()
        self.assertTrue(belegt(), 'der Haken „busy“ sieht die Sitzung')
        self.assertTrue(self.abruf(mit_sperre=False).get('belegt'), 'das Clientmodul nimmt nur einen Zugriff an')
        v.quit()
        self.frei()
        self.assertFalse(belegt())

    def test_nur_eingetragene_rechner(self):
        self.start(cm.Nachricht('e1', EAU), quellen=())
        with self.assertRaises(OSError):
            self.t2()
        ab = self.lage()['abgewiesen']
        self.assertEqual(ab['adresse'], '127.0.0.1')
        self.assertGreater(ab['zeit'], 0)
        self.einstellen(quellen=['127.0.0.1', '2001:db8::5'])
        self.warte(lambda: self.w.e['quellen'])
        self.assertEqual(self.sicht(), ['e1'])

    def test_handschlag_nennt_den_grund(self):
        self.start(cm.Nachricht('e1', EAU), grenzen={'handschlag': 1, 'anmeldung': 1})
        port = self.w.port('pop')

        def grund() -> str:
            self.warte(lambda: self.w.stand.d['handschlag'])
            g = self.lage()['handschlag']
            self.assertGreater(g['zeit'], 0)
            self.w.stand.setzen(handschlag=None)
            return g['grund']
        for hoechste in (ssl.TLSVersion.TLSv1_2, ssl.TLSVersion.TLSv1_3):        # bei 1.3 kommt die Absage erst nach dem Handschlag
            streng = ssl.create_default_context()
            streng.maximum_version = hoechste
            with self.assertRaises(ssl.SSLCertVerificationError):
                poplib.POP3_SSL('127.0.0.1', port, timeout=5, context=streng)
            self.assertIn(grund(), ('zertifikat', 'abbruch') if hoechste == ssl.TLSVersion.TLSv1_3 else ('zertifikat',))
        with socket.create_connection(('127.0.0.1', port), 5) as s:
            s.settimeout(5)
            self.assertEqual(s.recv(10), b'')
        self.assertEqual(grund(), 'ohne_tls')
        with socket.create_connection(('127.0.0.1', port), 5) as s:
            s.sendall(b'CAPA\r\n')
            self.assertEqual(grund(), 'ohne_tls')
        with socket.create_connection(('127.0.0.1', port), 5):
            pass
        self.assertEqual(grund(), 'abbruch')
        self.w.stand.setzen(handschlag={'grund': 'zertifikat', 'zeit': 1})
        self.assertEqual(self.sicht(), ['e1'])
        self.assertIsNone(self.lage()['handschlag'], 'nach einer gelungenen Verbindung vergessen')

    def test_grenzen(self):
        self.start(cm.Nachricht('e1', EAU), grenzen={'je_adresse': 2, 'handschlag': 1, 'stille': 1, 'anmeldung': 1})
        zwei = [socket.create_connection(('127.0.0.1', self.w.port('pop'))) for _ in range(2)]     # kein TLS, nur offen halten
        self.warte(lambda: sum(self.w.offen.values()) == 2)
        with self.assertRaises(OSError):
            self.t2()
        self.frei()
        self.assertEqual(self.sicht(), ['e1'], 'nach dem Zeitlimit wieder frei')
        v = self.t2()
        v.dele(1)
        time.sleep(1.3)                                                  # zu lange still
        self.frei()
        self.assertEqual(self.box.uids(), ['e1'])
        s = OFFEN.wrap_socket(socket.create_connection(('127.0.0.1', self.w.port('pop')), 5))     # ein Byte alle 0,3 s hält die Leitung nicht offen
        t0 = time.monotonic()
        with s, contextlib.suppress(OSError):
            while time.monotonic() - t0 < 5:
                s.sendall(b'X')
                time.sleep(0.3)
        self.assertLess(time.monotonic() - t0, 3)
        for z in zwei:
            z.close()


class Echo(socketserver.BaseRequestHandler):
    def handle(self):
        while d := self.request.recv(65536):
            self.request.sendall(d)
        self.request.sendall(b'ENDE')


class Mail(socketserver.StreamRequestHandler):
    """So viel SMTP, wie smtplib zum Senden braucht, mit TLS des Clientmoduls."""
    def handle(self):
        s = self.server.ctx.wrap_socket(self.request, server_side=True)
        f = s.makefile('rwb', 0)
        try:
            f.write(b'220 Beispiel\r\n')
        except OSError:                                      # der KIM-Filter hat das Zertifikat abgelehnt
            return
        while z := f.readline():
            k = z[:4].upper().strip()
            f.write(b'354 los\r\n' if k == b'DATA' else b'250 gut\r\n' if k != b'QUIT' else b'221 Ende\r\n')
            if k == b'DATA':
                while (z := f.readline()) != b'.\r\n':
                    self.server.post.append(z)
                f.write(b'250 angenommen\r\n')
            if k == b'QUIT':
                break
        s.close()


class Dienstlauf(Basis):
    def server(self, art):
        s = socketserver.ThreadingTCPServer(('127.0.0.1', 0), art)
        s.daemon_threads, s.block_on_close = True, False
        threading.Thread(target=s.serve_forever, args=(0.05,), daemon=True).start()
        self.addCleanup(s.server_close)
        self.addCleanup(s.shutdown)
        return s

    def test_smtp(self):
        echo = self.server(Echo)
        self.start(smtp=echo.server_address[1], sicher='ohne')
        self.warte(lambda: 'smtp' in self.w.hoerer)
        daten = bytes(range(256)) * 8000
        with socket.create_connection(('127.0.0.1', self.w.port('smtp')), 10) as s:
            senden = threading.Thread(target=lambda: (s.sendall(daten), s.shutdown(socket.SHUT_WR)))
            senden.start()
            zurueck = b''
            while d := s.recv(65536):
                zurueck += d
            senden.join()
        self.assertEqual(zurueck, daten + b'ENDE', 'Byte für Byte, auch nach dem Ende der einen Richtung')
        self.assertGreater(self.lage()['smtp'], 0)
        mail = self.server(Mail)
        mail.post = []
        mail.ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        mail.ctx.load_cert_chain(self.z / 'z/zert.pem', self.z / 'z/schluessel.pem')
        self.einstellen(smtp=mail.server_address[1], sicher='starttls')       # Zertifikat des Clientmoduls bleibt
        self.warte(lambda: self.w.e['konten'][0]['smtp_port'] == mail.server_address[1])
        with smtplib.SMTP_SSL('127.0.0.1', self.w.port('smtp'), timeout=10, context=OFFEN) as v:
            v.sendmail('a@example.org', ['b@example.org'], b'Subject: Beispiel\r\n\r\nText\r\n')
        self.assertIn(b'Text\r\n', mail.post)
        # Verlangt das Clientmodul TLS: beim Senden dasselbe Zertifikat wie beim Abholen, und zum Clientmodul nur mit dem bestätigten Abdruck
        fremd = hashlib.sha256(ssl.PEM_cert_to_DER_cert((self.z / 'z/zert.pem').read_text())).hexdigest()
        gross = b'Subject: Beispiel\r\n\r\n' + b'Zeile mit etwas Text darin\r\n' * 20000
        for abdruck, geht in ((fremd, True), ('0' * 64, False)):
            self.einstellen(smtp=mail.server_address[1], abdruck=abdruck)
            self.warte(lambda a=abdruck: self.w.e['konten'][0]['abdruck'] == a)
            mail.post = []
            if geht:
                with smtplib.SMTP_SSL('127.0.0.1', self.w.port('smtp'), timeout=10, context=OFFEN) as v:
                    self.assertEqual(hashlib.sha256(v.sock.getpeercert(True)).hexdigest(), self.lage_ohne_warten()['abdruck'])
                    v.sendmail('a@example.org', ['b@example.org'], gross)
                self.assertEqual(len(mail.post), 20002)
            else:
                with self.assertRaises((OSError, smtplib.SMTPException)):
                    smtplib.SMTP_SSL('127.0.0.1', self.w.port('smtp'), timeout=10, context=OFFEN)
                self.assertEqual(mail.post, [])
        self.einstellen(smtp=0)
        self.warte(lambda: 'smtp' not in self.w.hoerer)

    def test_einstellung(self):
        self.start(cm.Nachricht('e1', EAU))
        gut = json.loads((self.daten / 'kimfilter.json').read_text())
        for aendern in ({'format': 2}, {'modus': 'x'}, {'quellen': ['192.0.2.0/24']}, {'quellen': '192.0.2.1'}, {'konten': [gut['konten'][0] | {'sperre': '/etc/passwd'}]},
                        {'konten': [gut['konten'][0] | {'sperre': str(self.daten / '.kim-../x.lock')}]}, {'konten': [{}]}, {'konten': [7]}):
            with self.subTest(str(aendern)[:60]), self.assertRaises((ValueError, KeyError, TypeError)):
                kf.einstellung(json.dumps(gut | aendern), self.daten)
        (self.daten / 'kimfilter.json').write_text('{kaputt')
        self.warte(lambda: 'bisherige' in self.err.getvalue())
        self.assertEqual(self.sicht(), ['e1'], 'unlesbare Einstellung: Es gilt die bisherige')
        (self.daten / 'kimfilter.json').unlink()
        self.faden.join(5)
        self.assertFalse(self.faden.is_alive(), 'ohne Einstellung endet der Dienst')
        self.assertEqual(json.loads((self.run_ / 'kimfilter.json').read_text())['laeuft_seit'], 0)

    def test_zertifikat(self):
        o = self.o / 'neu'
        _, a = kf.zertifikat(o, ['praxisherz.internal', '192.0.2.10', '2001:db8::1', 'böse\n[v3]', 'x,IP:192.0.2.99'])
        self.assertEqual((a, kf.zertifikat(o, ['anders'])[1]), (kf.zertifikat(o, [])[1], a), 'bleibt gleich')
        text = subprocess.run(['openssl', 'x509', '-in', o / 'zert.pem', '-noout', '-text'], capture_output=True, text=True, check=True).stdout
        for t in ('DNS:praxisherz.internal', 'IP Address:192.0.2.10', 'IP Address:2001:DB8', 'CA:FALSE', 'TLS Web Server Authentication'):
            self.assertIn(t, text)
        self.assertNotIn('192.0.2.99', text)
        self.assertEqual(sorted(p.name for p in o.iterdir()), ['schluessel.pem', 'zert.pem'])
        self.assertEqual({p.stat().st_mode & 0o777 for p in o.iterdir()}, {0o600})
        (o / 'schluessel.pem').write_text('kaputt')
        self.assertNotEqual(kf.zertifikat(o, [])[1], a)

    def test_stand_selten_schreiben(self):
        d = self.o / 's.json'
        s = kf.Stand(d, 0.5)
        s.pflege()
        nr = d.stat().st_ino
        for i in range(5):
            s.setzen(smtp=i)
        self.assertEqual(d.stat().st_ino, nr, 'höchstens alle paar Sekunden')
        time.sleep(0.6)
        s.pflege()
        self.assertEqual(json.loads(d.read_text())['smtp'], 4)
        nr = d.stat().st_mtime_ns
        time.sleep(0.6)
        s.pflege()
        self.assertEqual(d.stat().st_mtime_ns, nr, 'ohne Änderung nichts')
        self.assertEqual(kf.Stand(d, 0).d['smtp'], 4, 'übersteht einen Neustart')

    def test_als_programm_ohne_spuren(self):
        """Wie systemd ihn startet: laufende Sitzung endet nach SIGTERM in Ruhe, nirgends Adressen oder Passwörter."""
        self.start(cm.Nachricht('e1', EAU), cm.Nachricht('b1', BRIEF))
        self.w.anhalten()
        self.faden.join(5)
        with socket.create_server(('127.0.0.1', 0)) as s, socket.create_server(('127.0.0.1', 0)) as t:
            port, smtp = s.getsockname()[1], t.getsockname()[1]
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(self.daten), 'PRAXISHERZ_FLUECHTIG': str(self.o / 'run'), 'KIMFILTER_PORT': str(port), 'KIMFILTER_SMTP': str(smtp)}
        p = subprocess.Popen([sys.executable, '-B', str(MODUL / 'lib/kimfilter.py')], env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        self.addCleanup(p.kill)

        def hoert():
            with contextlib.suppress(OSError):
                socket.create_connection(('127.0.0.1', port), 1).close()
                return True
        self.warte(hoert, 10)
        with self.assertRaises(poplib.error_proto):
            self.t2(pw='falsch-XYZ', port=port)
        v = self.t2(port=port)
        v.dele(1)
        p.send_signal(signal.SIGTERM)
        time.sleep(0.5)
        self.assertIsNone(p.poll())
        with self.assertRaises(OSError):
            socket.create_connection(('127.0.0.1', port), 1)
        v.quit()
        aus, fehler = p.communicate(timeout=10)
        self.assertEqual((p.returncode, self.box.uids()), (0, ['b1']))
        alles = aus + fehler + ''.join(f.read_text() for f in self.run_.iterdir())
        for wort in (PW, 'falsch-XYZ', ADRESSE, 'absender@', 'KOM-LE-Nachricht'):
            self.assertNotIn(wort, alles)
        self.assertEqual(aus + fehler, '', 'im Normalfall nichts ins Journal')

    def test_einheiten(self):
        """Dienst, Auslöser, Firewall und Programm nennen dieselben Ports und Pfade."""
        m = tomllib.loads((MODUL / 'module.toml').read_text(encoding='utf-8'))
        dienst = (MODUL / 'systemd/praxisherz-dokumente-kimfilter.service').read_text(encoding='utf-8')
        self.assertEqual([(f['port'], f['proto'], f.get('scope', 'nets')) for f in m['firewall']][-2:], [(11995, 'tcp', 'nets'), (11465, 'tcp', 'nets')])
        self.assertIn('\nEnvironment=KIMFILTER_PORT=11995\nEnvironment=KIMFILTER_SMTP=11465\n', dienst)
        marke = m['system']['data'] + '/kimfilter.json'
        self.assertIn(f'\nConditionPathExists={marke}\n', dienst)
        self.assertIn(f'\nPathExists={marke}\n', (MODUL / 'systemd/praxisherz-dokumente-kimfilter.path').read_text(encoding='utf-8'))
        self.assertGreater(int(re.search(r'^TimeoutStopSec=(\d+)$', dienst, re.M)[1]), kf.GRENZEN['auslauf'])
        self.assertEqual(subprocess.run([sys.executable, '-B', str(MODUL / 'lib/kimfilter.py'), '--pruefen'], capture_output=True).returncode, 0)


@unittest.skipUnless(shutil.which('php'), 'php fehlt')
class MitModul(Basis):
    def php(self, *befehl):
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(self.daten), 'PRAXISHERZ_FLUECHTIG': str(self.o / 'run'),
               'PRAXISHERZ_SUITE_HILFE': str(MODUL.parents[1] / 'core/php/modul/Praxisherz.php')}
        return subprocess.run([shutil.which('php'), '-d', 'date.timezone=Europe/Berlin', *befehl], env=env, capture_output=True, text=True, timeout=30)

    def test_datenbank_des_moduls(self):
        """Datei und Tabellen, wie Speicher.php sie wirklich anlegt."""
        for p in self.daten.glob('dokumente.db*'):
            p.unlink()
        r = self.php('-r', f'require "{MODUL}/src/bootstrap.php"; PraxisherzDokumente\\Speicher::pdo();')
        self.assertEqual((r.returncode, r.stdout), (0, ''), r.stderr)
        self.start(cm.Nachricht('b1', BRIEF), cm.Nachricht('o1', BRIEF), cm.Nachricht('e1', EAU), grenzen={'frist': 1})
        self.stand('o1', 'ok')
        self.assertEqual((self.sicht(), self.zuletzt()['meldung']), (['e1'], ''))
        time.sleep(1.1)
        self.assertEqual((self.sicht(), self.frei_liste()), (['b1', 'e1'], {'b1': 'frist'}))

    def test_haken(self):
        haken = str(MODUL / 'lib/haken.php')
        self.start(cm.Nachricht('e1', EAU))
        self.assertEqual(self.php(haken, 'busy').returncode, 0)
        v = self.t2()
        r = self.php(haken, 'busy')
        self.assertEqual((r.returncode, r.stdout), (75, ''), 'kein Update, während T2med abholt')
        v.quit()
        self.frei()
        self.assertEqual(self.php(haken, 'busy').returncode, 0)
        self.assertEqual(self.php(haken, 'remove').returncode, 0)
        self.assertFalse((self.daten / 'kimfilter.json').exists())
        self.faden.join(5)
        self.assertFalse(self.faden.is_alive())


class Zusammen(Basis):
    def test_ablauf_mit_echtem_abruf(self):
        self.start(echt('b1', BRIEF), echt('e1', EAU), echt('m1', MAIL), echt('m2', MAIL, pdf=False), echt('q1', 'Arztbrief;Eingangsbestaetigung;V1.2', pdf=False))
        self.assertEqual(self.sicht(), ['e1', 'q1'])
        r = self.abruf()
        self.assertEqual({n['kennung']: n['stand'] for n in r['nachrichten']}, {'b1': 'ok', 'e1': 'dienst', 'm1': 'ok', 'm2': 'leer', 'q1': 'dienst'})
        self.assertEqual(sorted(r['geloescht']), ['b1', 'm1'])
        self.assertEqual(self.sicht(), ['e1', 'm2', 'q1'], 'Mail ohne Anhang kommt gleich nach dem Urteil')
        v = self.t2()
        for i in (1, 2, 3):
            v.dele(i)
        v.quit()
        self.assertEqual(self.box.uids(), [])

    def dauerlauf(self, sperren, sek):
        """T2med und Praxisherz rufen ohne Pause ab, laufend kommen Nachrichten."""
        self.box.sperren = sperren
        t2med, ph, halt = [], [], threading.Event()

        def t2_lauf():
            while not halt.is_set():
                with contextlib.suppress(poplib.error_proto):
                    v = poplib.POP3_SSL('127.0.0.1', self.w.port('pop'), timeout=30, context=OFFEN)
                    with contextlib.closing(v):
                        v.user(NUTZER)
                        v.pass_(PW)
                        for i in range(1, v.stat()[0] + 1):
                            betreff = next(z for z in v.retr(i)[1] if z.startswith(b'Subject: '))
                            v.dele(i)
                            t2med.append(betreff.split()[-1].decode())
                        v.quit()
                time.sleep(0.05)

        def ph_lauf():
            while not halt.is_set():
                ph.extend(self.abruf().get('geloescht', []))
                time.sleep(0.05)
        faeden = [threading.Thread(target=f) for f in (t2_lauf, ph_lauf)]
        for f in faeden:
            f.start()
        ende, n = time.monotonic() + sek, 0
        while time.monotonic() < ende:
            self.box.dazu(echt(f'b{n}', BRIEF), echt(f'e{n}', EAU))
            n += 1
            time.sleep(0.15)
        bis = time.monotonic() + 15
        while self.box.uids() and time.monotonic() < bis:
            time.sleep(0.1)
        halt.set()
        for f in faeden:
            f.join()
        self.assertEqual((sorted(t2med), sorted(ph)), (sorted(f'e{i}' for i in range(n)), sorted(f'b{i}' for i in range(n))), 'jede Nachricht in genau einem System')

    def test_gleichzeitig(self):
        self.start()
        self.dauerlauf(True, 5)

    def test_gleichzeitig_ohne_postfachsperre(self):
        """Ließe das Clientmodul zwei Zugriffe zu, hielte die gemeinsame Sperre sie trotzdem auseinander."""
        self.start()
        self.dauerlauf(False, 4)
        self.assertEqual(self.box.gleichzeitig_max, 1)


class Menge(Basis):
    def test_viele_nachrichten(self):
        self.start(*[cm.Nachricht(f'n{i}', BRIEF if i % 3 else EAU, (b'x' * 70 + b'\r\n') * 40) for i in range(300)])
        self.box.latenz = 0.005
        t0 = time.monotonic()
        v = self.t2()
        self.assertLess(time.monotonic() - t0, 15)
        self.assertEqual(v.stat()[0], 100)
        for i in range(1, 101):
            v.retr(i)
            v.dele(i)
        v.quit()
        self.assertEqual(len(self.box.uids()), 200)

    def test_sehr_grosse_nachricht(self):
        block = b''.join((b'.' * (i % 4) + b'Zeile %06d ' % i + b'z' * (i % 900) + b'\r\n') for i in range(2200))
        zahl = 60 * 1024 * 1024 // len(block)
        self.start(cm.Nachricht('g1', EAU, strom=lambda: (block for _ in range(zahl)), groesse=zahl * len(block)))
        soll = hashlib.sha256(self.box.n[0].kopf + b'\r\n')
        for _ in range(zahl):
            soll.update(cm.punkte(block, True))
        groesste, alt = [0], kf.Leitung.strom

        def messen(leitung, *a, **kw):
            for d in alt(leitung, *a, **kw):
                groesste[0] = max(groesste[0], len(d))
                yield d
        kf.Leitung.strom = messen
        self.addCleanup(setattr, kf.Leitung, 'strom', alt)
        v = self.t2()
        v._putcmd('RETR 1')
        self.assertTrue(v.file.readline().startswith(b'+OK'))
        ist, rest = hashlib.sha256(), b''
        while not rest.endswith(b'\r\n.\r\n'):
            d = v.file.read1(1 << 16)
            self.assertTrue(d)
            rest += d
            ist.update(rest[:-5])
            rest = rest[-5:]
        ist.update(b'\r\n')
        self.assertEqual(ist.hexdigest(), soll.hexdigest(), 'Byte für Byte gleich')
        self.assertLessEqual(groesste[0], 2 * kf.BLOCK, 'blockweise, nie die ganze Nachricht im Speicher')
        v.dele(1)
        v.quit()
        self.assertEqual(self.box.uids(), [])


if __name__ == '__main__':
    unittest.main()
