"""KI-Warteschlange (Wunsch des Nutzers 21.12.2026): Aufträge „w-…“ bleiben liegen, solange die KI nicht da ist, und laufen danach in der
gewohnten Reihenfolge. Anbieter und Rechner sind nachgestellt, es geht nichts ins Netz."""
import json
import os
import socket
import sys
import tempfile
import threading
import time
import unittest
import urllib.error
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki, ki_rechner, ki_zeiten  # noqa: E402

A = {'id': 'a1b2c3d4', 'name': 'KI-Server', 'art': 'lokal', 'url': 'http://192.0.2.20:11434/v1', 'modell': 'gemma', 'wol': 'aa:bb:cc:dd:ee:01'}
B = {'id': '0a0a0a0a', 'name': 'IONOS', 'art': 'ionos', 'schluessel': 'erfunden-123', 'modell': 'm', 'bestaetigt': {'zeit': 1}}
Z = {'woche': {'sprech': {t: ['08:00-18:00'] for t in ('mo', 'di', 'mi', 'do', 'fr')}}, 'ereignisse': [], 'feiertage': {}}


def w(n: int) -> str:
    return f'w-{n:040x}'


def t(iso: str) -> float:
    from datetime import datetime
    return datetime.fromisoformat(iso).replace(tzinfo=ki_zeiten.ZONE).timestamp()


class Schlange(unittest.TestCase):
    def setUp(self):
        ordner = tempfile.TemporaryDirectory()
        self.addCleanup(ordner.cleanup)
        self.t = Path(ordner.name)
        for was, wert in (('CONFIG', self.t / 'ki.json'), ('SPOOL', self.t / 'spool'), ('STATE', self.t / 'state'), ('log', lambda *_: None),
                          ('ERREICHBAR', lambda h, p: self.an), ('SCHLANGE', ki.Schlange()), ('WECKER', ki_zeiten.Wecker(sende=lambda p: self.pakete.append(p)))):
            p = mock.patch.object(ki, was, wert)
            p.start()
            self.addCleanup(p.stop)
        p = mock.patch.object(ki.grenzen_mod, 'monat', lambda now=None: '2026-12')   # simulierte Stunden sollen nicht in den nächsten Monat laufen
        p.start()
        self.addCleanup(p.stop)
        self.an = True
        self.pakete = []
        self.gefragt = []
        self.antwort = lambda text: (200, 'ok')
        for m in ('dokumente', 'telefon', 'doku'):
            (self.t / 'spool' / m).mkdir(parents=True)
        (self.t / 'state').mkdir()
        self.konfig()

    def konfig(self, **mehr):
        (self.t / 'ki.json').write_text(json.dumps({'anbieter': [A, B], 'vorrang': [], 'module': ['dokumente', 'telefon', 'doku'], 'rechner': {}, **mehr}))
        return json.loads((self.t / 'ki.json').read_text())

    def http(self, url, kopf, koerper, zeit):
        text = json.loads(koerper)['messages'][1]['content']
        self.gefragt.append(text)
        code, antwort = self.antwort(text)
        if isinstance(code, Exception):
            raise code
        return code, json.dumps({'choices': [{'message': {'content': antwort}}]}).encode()

    def auftrag(self, n, text, modul='dokumente', alter=0.0, name=None, anbieter=A):
        name = name or w(n)
        p = self.t / 'spool' / modul / f'{name}.json'
        p.write_text(json.dumps({'art': 'text', 'anbieter': anbieter['id'], 'anweisung': 'x', 'text': text}))
        os.utime(p, (time.time() - alter, time.time() - alter))
        return name

    def ergebnis(self, name, modul='dokumente'):
        p = self.t / 'spool' / modul / f'{name}.ergebnis'
        return json.loads(p.read_text()) if p.exists() else None

    def liegt(self, name, modul='dokumente'):
        return (self.t / 'spool' / modul / f'{name}.json').exists()

    def lauf(self, vor=0.0, http=None, v=None):
        """Der Dienst arbeitet, bis nichts mehr geht; vor = Sekunden in der Zukunft."""
        v = v or ki.Verteiler(http=http or self.http)
        with mock.patch.object(ki.time, 'time', lambda echt=time.time: echt() + vor):
            for _ in range(200):
                if not v.schritt():
                    break
                v.warten(20)
        return v

    def stunden(self, von, bis, http=None):
        """Der Dienst läuft von Stunde von bis Stunde bis (simuliert) und sieht jede Minute nach."""
        v = ki.Verteiler(http=http or self.http)
        for minute in range(int(von * 60), int(bis * 60)):
            self.lauf(minute * 60, v=v)

    def monat(self):
        p = self.t / 'state/monat.json'
        return json.loads(p.read_text())['anzahl'] if p.exists() else 0

    def schritt(self, cfg, now, v=None):
        st = ki_rechner.Steuerung(self.t / 'state', self.t / 'spool' / '_rechner', lauf=self.ssh, pruefen=lambda h, p: self.an)
        ki.rechner_schritt(v or ki.Verteiler(http=self.http), st, cfg, now)
        return st, json.loads((self.t / 'state/schlange.json').read_text())['anbieter']

    def ssh(self, befehl, **k):
        if befehl[0] == 'ssh-keygen':
            Path(befehl[-1]).write_text('x')
            Path(befehl[-1] + '.pub').write_text('ssh-ed25519 AAAA')
        else:
            self.pakete.append('aus')
        return mock.Mock(returncode=0, stderr='')

    def test_rechner_aus_dann_nach_vorrang(self):
        self.an = False
        d1 = self.auftrag(1, 'Dokument alt', alter=3 * 3600)
        d2 = self.auftrag(2, 'Dokument neu', alter=2 * 3600)
        d3 = self.auftrag(3, 'Dokument Knopf', alter=60)
        (self.t / 'spool/dokumente' / f'{d3}.vor').write_text('')
        tel = self.auftrag(4, 'Anruf', 'telefon', alter=60)
        self.lauf()
        self.assertEqual(self.gefragt, [])
        self.assertTrue(all(self.liegt(x) for x in (d1, d2, d3)) and self.liegt(tel, 'telefon'))
        self.assertEqual(json.loads((self.t / 'state/stand.json').read_text())[A['id']]['ok'], False)
        self.assertIn(A['id'], ki.WECKER.fehler)
        self.assertEqual(ki.SCHLANGE.anlaeufe, {})                     # ein ausgeschalteter Rechner zählt nicht als Anlauf
        self.assertFalse((self.t / 'state/zaehler.json').exists())     # und nicht zur Stundengrenze
        for std in range(1, 40):                                       # zwei Tage lang aus: nichts geht verloren
            self.lauf(std * 3600)
        self.assertTrue(self.liegt(d1))
        self.an = True
        self.lauf(40 * 3600)
        self.assertEqual(self.gefragt, ['Anruf', 'Dokument Knopf', 'Dokument alt', 'Dokument neu'])
        self.assertEqual(self.ergebnis(d1)['text'], 'ok')
        self.assertEqual(sorted(p.suffix for p in (self.t / 'spool/dokumente').iterdir()), ['.ergebnis'] * 3)

    def test_gespraech_vor_dokumenten_und_telefon(self):
        """Wunsch des Nutzers 29.12.2026: Am eigenen Rechner geht das Gespräch im Sprechzimmer (doku) allen anderen vor, egal was eingestellt ist."""
        self.konfig(vorrang=['dokumente', 'telefon', 'doku'])
        self.auftrag(1, 'Brief', alter=3600)
        self.auftrag(2, 'Anruf', 'telefon', alter=1800)
        self.auftrag(4, 'Gespräch', 'doku')
        self.auftrag(0, 'Anrufer am Apparat', 'telefon', name='eil-20261221-0900-anruf')
        v = self.lauf()
        self.assertEqual(self.gefragt, ['Anrufer am Apparat'])         # jemand ist in der Leitung: Der einzige Platz bleibt noch kurz für ihn frei
        self.lauf(30, v=v)
        self.assertEqual(self.gefragt[1:], ['Gespräch'])               # danach ist der Platz kurz für den Entwurf frei
        self.lauf(45, v=v)
        self.assertEqual(len(self.gefragt), 2)
        self.auftrag(5, 'Entwurf', 'doku')
        self.lauf(45, v=v)
        self.assertEqual(self.gefragt[2:], ['Entwurf'])
        self.lauf(90, v=v)
        self.assertEqual(self.gefragt[3:], ['Brief', 'Anruf'])

    def test_gespraech_beim_externen_dienst_nach_einstellung(self):
        self.konfig(vorrang=['dokumente', 'telefon', 'doku'])
        for n, (text, modul) in enumerate((('Gespräch', 'doku'), ('Anruf', 'telefon'), ('Brief', 'dokumente'))):
            self.auftrag(n, text, modul, alter=1000 - n, anbieter=B)
        self.lauf()
        self.assertEqual(self.gefragt, ['Brief', 'Anruf', 'Gespräch'])

    def halten(self, *texte):
        """Anfragen mit diesen Texten antworten erst nach halt.set()."""
        halt = threading.Event()
        self.addCleanup(halt.set)

        def http(*x):
            if json.loads(x[2])['messages'][1]['content'] in texte:
                halt.wait(20)
            return self.http(*x)
        return halt, ki.Verteiler(http=http)

    def test_gespraech_unterbricht_nichts(self):
        halt, v = self.halten('Brief')
        now = time.time()
        self.auftrag(1, 'Brief', alter=60)
        self.assertEqual(v.schritt(now), 1)
        self.auftrag(2, 'Brief 2', alter=50)
        self.auftrag(3, 'Gespräch', 'doku')
        self.assertEqual(v.schritt(now), 0)                            # der laufende Auftrag wird zu Ende gebracht
        halt.set()
        v.warten(20)
        self.assertEqual(v.schritt(now), 1)
        v.warten(20)
        self.assertEqual(self.gefragt, ['Brief', 'Gespräch'])

    def test_gespraech_zwei_plaetze(self):
        """Läuft das Gespräch schon, darf der zweite Platz arbeiten. Danach bleibt einer kurz für den Entwurf frei."""
        self.konfig(anbieter=[{**A, 'plaetze': 2}])
        halt, v = self.halten('Gespräch', 'Brief 1')
        now = time.time()
        for n in (1, 2):
            self.auftrag(n, f'Brief {n}', alter=60 - n)
        g = self.auftrag(3, 'Gespräch', 'doku')
        self.assertEqual(v.schritt(now), 2)
        self.assertEqual({k for k in v.laufend}, {('doku', g), ('dokumente', w(1))})
        halt.set()
        v.warten(20)
        self.assertEqual(v.schritt(now), 1)

    def test_gespraech_haelt_den_ganzen_rechner(self):
        """Ein Anbieter für Ton, einer für Text, derselbe Rechner: Solange die Aufnahme läuft, soll dort kein Brief den Platz des Entwurfs nehmen."""
        text = {**A, 'id': 'c0c0c0c0', 'name': 'Text', 'url': 'http://192.0.2.20:8000/v1'}
        anderer = {**A, 'id': 'd0d0d0d0', 'name': 'Anderer', 'url': 'http://192.0.2.21:8000/v1'}
        self.konfig(anbieter=[A, text, anderer])
        halt, v = self.halten('Gespräch')
        now = time.time()
        self.auftrag(1, 'Brief', alter=60, anbieter=text)
        self.auftrag(2, 'Brief anderswo', alter=60, anbieter=anderer)
        self.auftrag(3, 'Gespräch', 'doku')
        self.assertEqual(v.schritt(now), 2)
        self.assertEqual(sorted(a for a, _ in v.laufend.values()), [A['id'], anderer['id']])
        self.assertEqual(v.schritt(now + 60), 0)                       # auch bei einer langen Aufnahme
        halt.set()
        v.warten(20)
        self.assertEqual(v.schritt(now + 61), 0)
        self.assertEqual(v.schritt(now + 62 + ki.VORN_RESERVE), 1)
        v.warten(20)

    def test_eilig_und_gewoehnlich_warten_nie(self):
        """Gespräche am Telefon und Knöpfe mit kurzer Frist: sofort oder gar nicht, wie bisher."""
        def zu(*_):
            raise ki.Weg('KI-Dienst nicht erreichbar: aus')
        a = self.auftrag(0, 'Gespräch', 'telefon', name='eil-20261221-0900-anruf')
        b = self.auftrag(0, 'Knopf', name='20261221-0900-knopf')
        self.lauf(http=zu)
        self.lauf(ki.EIL_RESERVE + 1, http=zu)
        self.assertEqual([self.ergebnis(a, 'telefon')['stand'], self.ergebnis(b)['stand']], ['fehler', 'fehler'])
        self.assertIn('nicht erreichbar', self.ergebnis(b)['meldung'])

    def test_dauerfehler_blockiert_nicht(self):
        self.antwort = lambda text: (ki.Weg('timed out', 'fehler', True), '') if text == 'Gift' else (200, 'ok')
        gift = self.auftrag(1, 'Gift', alter=1000)
        gut = [self.auftrag(n, f'gut {n}', alter=100) for n in (2, 3)]
        self.lauf()
        self.assertEqual(self.gefragt, ['Gift'])                       # der Anbieter macht erst Pause
        self.lauf(ki.SPERRE + 1)
        self.assertEqual(self.gefragt, ['Gift', 'gut 2', 'gut 3'])     # dann kommen die anderen dran
        self.assertTrue(all(self.ergebnis(x)['stand'] == 'fertig' for x in gut))
        self.assertTrue(self.liegt(gift))
        ki.SCHLANGE = ki.Schlange()                                    # Neustart des Dienstes: die Anläufe sind gemerkt
        vor, n = ki.SPERRE + 1, 10
        while self.liegt(gift) and n < 40:                             # der Anbieter erledigt andere, nur dieser scheitert
            vor, n = vor + 3700, n + 1
            self.auftrag(n, f'gut {n}', alter=2000)
            self.lauf(vor)
        self.assertEqual(self.gefragt.count('Gift'), ki.ANLAEUFE + 1)  # der erste hatte noch keinen Vergleich
        self.assertEqual(self.ergebnis(gift)['stand'], 'fehler')
        self.assertEqual(json.loads((self.t / 'state/anlaeufe.json').read_text()), {})
        self.assertEqual(self.gefragt.count('gut 12'), 1)

    def test_dauerfehler_ganz_allein(self):
        """Kein anderer Auftrag zum Vergleich: Zeitabläufe sind trotzdem begrenzt, aber erst nach knapp einem Tag."""
        self.antwort = lambda text: (ki.Weg('timed out', 'fehler', True), '')
        gift = self.auftrag(1, 'Gift')
        self.stunden(0, 15)
        self.assertTrue(self.liegt(gift))
        self.stunden(15, 26)
        self.assertEqual((self.ergebnis(gift)['stand'], len(self.gefragt)), ('fehler', ki.ANLAEUFE_ALLEIN))

    def test_ausgelastet_nur_fuer_einen(self):
        """429 immer nur für einen Auftrag (zu groß für die Grenze je Minute): die anderen kommen dran, und er endet irgendwann."""
        self.antwort = lambda text: (429, '') if text == 'zu groß' else (200, 'ok')
        gross = self.auftrag(1, 'zu groß', alter=1000, anbieter=B)
        gut = [self.auftrag(n, f'gut {n}', alter=100, anbieter=B) for n in range(2, 12)]
        with mock.patch.object(ki, '_schlafen', lambda s: None):
            self.stunden(0, 0.2)
            self.assertTrue(all(self.ergebnis(x)['stand'] == 'fertig' for x in gut))
            self.assertTrue(self.liegt(gross))
            self.assertEqual(self.monat(), 10)                         # was der Dienst nicht annahm, kostet nichts
            for n in range(20, 32):
                self.auftrag(n, f'gut {n}', anbieter=B)
                self.stunden(n - 19, n - 18)
        self.assertEqual(self.ergebnis(gross)['stand'], 'fehler')

    def test_neuer_monat_zaehlt_von_vorn(self):
        with mock.patch.object(ki.grenzen_mod, 'monat', lambda now=None: '2026-12' if now == 1 else '2027-01'):
            self.assertEqual([ki.monat_zaehlen(2, 1) for _ in range(3)], [True, True, False])
            self.assertTrue(ki.monat_voll(2, 1))
            self.assertFalse(ki.monat_voll(2, 2))
            self.assertTrue(ki.monat_zaehlen(2, 2))
        self.assertEqual(self.monat(), 1)

    def test_langer_ausfall_kostet_nichts(self):
        """Externer Dienst ein Wochenende weg (keine Verbindung bzw. 503): nichts geht verloren, die Zähler bleiben stehen, es wird seltener gefragt."""
        self.konfig(grenze=20)
        for antwort in ((ki.Weg('KI-Dienst nicht erreichbar: zu'), ''), (503, '')):
            with self.subTest(antwort=str(antwort)):
                self.gefragt.clear()
                ki.SCHLANGE = ki.Schlange()
                self.antwort = lambda text, a=antwort: a
                namen = [self.auftrag(n, f'Brief {n}', alter=10 - n, anbieter=B) for n in range(3)]
                vorher = self.monat()
                self.stunden(0, 40)
                self.assertTrue(all(self.liegt(x) for x in namen))
                self.assertEqual(self.monat(), vorher)
                self.assertLess(len(self.gefragt), 40 * 7)
                self.assertEqual({x['n'] for x in ki.SCHLANGE.anlaeufe.values()}, {0})
                self.antwort = lambda text: (200, 'ok')
                self.stunden(40, 41.1)
                self.assertTrue(all(self.ergebnis(x)['stand'] == 'fertig' for x in namen))
                self.assertEqual(self.monat(), vorher + 3)

    def server(self, antwort: bytes):
        """Echter Server, der beim Hochladen großer Anfragen abbricht (antwort = was er vorher noch sagt); kleine beantwortet er."""
        srv = socket.create_server(('127.0.0.1', 0))
        self.addCleanup(srv.close)
        self.hochgeladen = 0

        def bedienen():
            while True:
                try:
                    c, _ = srv.accept()
                except OSError:
                    return
                with c:
                    kopf = b''
                    while b'\r\n\r\n' not in kopf:
                        kopf += c.recv(4096)
                    laenge = int(kopf.lower().split(b'content-length:')[1].split(b'\r\n')[0])
                    if laenge > 1_000_000:
                        self.hochgeladen += 1
                        c.sendall(antwort)
                        if antwort:                                    # wie nginx: Antwort schicken, noch kurz mitlesen, dann zu
                            c.shutdown(socket.SHUT_WR)
                            time.sleep(0.2)
                        continue
                    rest = laenge - len(kopf.split(b'\r\n\r\n', 1)[1])
                    while rest > 0:
                        rest -= len(c.recv(65536))
                    d = json.dumps({'choices': [{'message': {'content': 'ok'}}]}).encode()
                    c.sendall(b'HTTP/1.1 200 OK\r\nContent-Length: %d\r\nConnection: close\r\n\r\n' % len(d) + d)
        threading.Thread(target=bedienen, daemon=True).start()
        return {**A, 'url': f'http://127.0.0.1:{srv.getsockname()[1]}/v1', 'modell_ton': 'whisper'}

    def test_hochladen_abgebrochen(self):
        """Zu große Aufnahme: Der Server ist an und bricht ab. Das ist nicht „aus“ – die anderen Aufträge müssen drankommen."""
        for antwort, soll in ((b'', None), (b'HTTP/1.1 413 Request Entity Too Large\r\nContent-Length: 0\r\nConnection: close\r\n\r\n', 'fehler')):
            with self.subTest(antwort=antwort[:20]):
                a = self.server(antwort)
                self.konfig(anbieter=[a])
                (self.t / 'state/anlaeufe.json').unlink(missing_ok=True)
                ki.SCHLANGE = ki.Schlange()
                ordner = self.t / 'spool/telefon'
                ton = w(1)
                (ordner / f'{ton}.ton').write_bytes(b'x' * 20_000_000)
                (ordner / f'{ton}.json').write_text(json.dumps({'art': 'ton', 'anbieter': A['id'], 'sprache': 'de'}))
                briefe = [self.auftrag(n, f'Brief {n}') for n in range(2, 6)]
                self.stunden(0, 0.1, http=ki._http)
                self.assertTrue(all(self.ergebnis(x)['stand'] == 'fertig' for x in briefe))
                self.assertLessEqual(self.hochgeladen, 3)
                if soll:                                               # sagt der Server „zu groß“, hilft Warten nicht
                    self.assertEqual(self.ergebnis(ton, 'telefon')['stand'], soll)
                    self.assertIn('413', self.ergebnis(ton, 'telefon')['meldung'])
                elif self.liegt(ton, 'telefon'):
                    self.assertGreaterEqual(ki.SCHLANGE.anlaeufe[f'telefon/{ton}']['v'], 1)
                    self.assertNotEqual(ki.SCHLANGE.gestoert.get(A['id'], {}).get('grund'), 'aus')
                for p in (*ordner.iterdir(), *(self.t / 'spool/dokumente').iterdir()):
                    p.unlink()

    def test_absturz_des_dienstes(self):
        """Ein Auftrag, der den Dienst selbst umwirft, darf nicht nach jedem Neustart sofort wieder laufen."""
        a = self.auftrag(1, 'Brief')
        for n in range(ki.ANLAEUFE):
            ki.SCHLANGE.beginnt('dokumente', a)
            ki.SCHLANGE = ki.Schlange()                                # weg, ohne sich zu verabschieden
            self.assertEqual(ki.SCHLANGE.anlaeufe[f'dokumente/{a}']['n'], n + 1)
            self.lauf(60)
            self.assertEqual(self.gefragt, [])
        self.lauf(4000)
        self.assertEqual((self.gefragt, self.ergebnis(a)['stand']), ([], 'fehler'))
        # Ordentlich beendet: läuft gleich weiter und zählt nicht
        b = self.auftrag(2, 'Brief 2')
        ki.SCHLANGE.beginnt('dokumente', b)
        ki.SCHLANGE.beenden()
        ki.SCHLANGE = ki.Schlange()
        self.lauf()
        self.assertEqual(self.ergebnis(b)['stand'], 'fertig')

    def test_dienst_endet_ordentlich(self):
        beendet = []
        ki.SCHLANGE.beenden = lambda: beendet.append(1)
        ki.SCHLANGE.erinnern = lambda now: beendet.append(0)           # beim Start: laufende Störungen von vorher
        melder = {}
        with mock.patch.object(ki.signal, 'signal', lambda s, f: melder.update({s: f})), mock.patch.object(ki.Verteiler, 'schritt', lambda v: melder[ki.signal.SIGTERM]()), \
                mock.patch.object(ki, '_im_hintergrund', lambda *_: None):
            ki.dienst()
        self.assertEqual(beendet, [0, 1])

    def test_ausgeschaltet_mitten_in_der_anfrage(self):
        def weg(text):
            self.an = False
            return ki.Weg('timed out', 'fehler', True), ''
        self.antwort = weg
        a = self.auftrag(1, 'Brief')
        self.lauf()
        self.assertTrue(self.liegt(a))
        self.assertEqual(ki.SCHLANGE.anlaeufe[f'dokumente/{a}']['n'], 0)
        self.assertEqual(ki.SCHLANGE.gestoert[A['id']]['grund'], 'aus')

    def test_nach_stoerung_nur_ein_versuch(self):
        self.konfig(anbieter=[{**A, 'plaetze': 4}])
        for n in range(6):
            self.auftrag(n, f'Brief {n}', alter=100 - n)
        self.an = False
        self.lauf()
        self.an = True
        halt = threading.Event()                                       # die Antwort kommt erst, wenn der Test nachgesehen hat
        self.addCleanup(halt.set)

        def http(*x):
            halt.wait(20)
            return self.http(*x)
        v = ki.Verteiler(http=http)
        self.assertEqual(v.schritt(time.time() + 61), 1)               # erst einer als Versuch
        self.assertEqual(v.schritt(time.time() + 61), 0)
        halt.set()
        v.warten(20)
        self.assertEqual(v.schritt(time.time() + 61), 4)               # dann wieder alle Plätze
        v.warten(20)
        self.assertEqual(v.laufend, {})

    def test_echte_fehler_beenden(self):
        self.antwort = lambda text: {'404': (404, ''), 'leer': (200, ''), '503': (503, ''), '429': (429, '')}[text]
        namen = {x: self.auftrag(n, x) for n, x in enumerate(('404', 'leer', '503'), 1)}
        self.lauf()
        self.assertEqual(self.ergebnis(namen['404'])['stand'], 'fehler')
        self.assertEqual(self.ergebnis(namen['leer'])['stand'], 'fehler')
        self.assertTrue(self.liegt(namen['503']))
        c = self.auftrag(9, '429', anbieter=B)
        with mock.patch.object(ki, '_schlafen', lambda s: None):
            self.lauf()
        self.assertTrue(self.liegt(c))
        self.assertEqual((ki.SCHLANGE.gestoert[B['id']]['grund'], ki.SCHLANGE.anlaeufe[f'dokumente/{c}']['n']), ('beschaeftigt', 0))
        x = self.auftrag(7, 'x', anbieter={'id': 'ffffffff'})
        self.lauf()
        self.assertIn('gibt es nicht mehr', self.ergebnis(x)['meldung'])

    def test_unerwarteter_fehler_und_abbruch(self):
        def kaputt(*_):
            raise RuntimeError('unerwartet')
        a = self.auftrag(1, 'Brief')
        self.lauf(http=kaputt)
        self.assertTrue(self.liegt(a))                                 # Pause, keine Schleife
        b = self.auftrag(0, 'Knopf', name='20261221-0900-knopf')
        self.lauf(http=kaputt)
        self.assertEqual(self.ergebnis(b)['stand'], 'fehler')

        def zurueckgezogen(text):
            (self.t / 'spool/dokumente' / f'{a}.json').unlink()
            return 200, 'niemand will das mehr'
        self.antwort = zurueckgezogen
        self.lauf(500)
        self.assertIsNone(self.ergebnis(a))                            # das Modul hat zurückgezogen: kein Ergebnis mit Inhalten

    def test_grenzen_warten(self):
        with mock.patch.object(ki, 'WARTE_GRENZE', 2):
            namen = [self.auftrag(n, f'Brief {n}', alter=100 - n) for n in range(4)]
            self.lauf()
            self.assertEqual(len(self.gefragt), 2)
            self.assertTrue(self.liegt(namen[3]))
            _, st = self.schritt(self.konfig(), time.time())
            self.assertEqual((st[A['id']]['grund'], st[A['id']]['n']), ('stunde', 2))
            self.lauf(3700)
        self.assertEqual(len(self.gefragt), 4)
        # Monatsgrenze: ebenfalls liegen lassen, bis sie angehoben wird
        self.konfig(grenze=4)
        a = self.auftrag(9, 'Brief 9')
        self.lauf()
        self.assertTrue(self.liegt(a))
        cfg = self.konfig(grenze=4)
        self.assertEqual(self.schritt(cfg, time.time())[1][A['id']]['grund'], 'grenze')
        self.konfig(grenze=9)
        self.lauf(ki.SPERRE + 1)
        self.assertEqual(self.ergebnis(a)['stand'], 'fertig')

    def test_hoechstwartezeit(self):
        self.assertFalse(ki.verfallen(A, None, 2.9 * 86400, time.time()))
        self.assertTrue(ki.verfallen(A, None, 3.1 * 86400, time.time()))
        p = {**A, 'zeiten': 'praxis'}
        mo = t('2027-01-11T08:00')                                     # von Freitag 17 Uhr bis Montag: Samstag und Sonntag zählen nicht
        self.assertFalse(ki.verfallen(p, Z, 4.5 * 86400, mo))
        self.assertTrue(ki.verfallen(p, Z, 6 * 86400, mo))
        self.assertTrue(ki.verfallen(p, {**Z, 'woche': {'sprech': {}}}, 31 * 86400, mo))      # nie länger als 30 Tage
        self.an = False
        a = self.auftrag(1, 'Brief', alter=3.1 * 86400)
        self.lauf()
        self.assertEqual(self.ergebnis(a)['stand'], 'fehler')
        self.assertNotIn('beschäftigt', self.ergebnis(a)['meldung'])   # sonst hielte das Modul es für „später erneut“

    def test_nur_zu_praxiszeiten(self):
        cfg = self.konfig(anbieter=[{**A, 'zeiten': 'praxis', 'vorlauf': 30}], zeiten=Z, rechner={'192.0.2.20': {'aus': True}})
        a = self.auftrag(1, 'Brief')
        x = {A['id']: cfg['anbieter'][0]}
        ordner = self.t / 'spool/dokumente'
        nacht, abend = t('2027-01-04T03:00'), t('2027-01-04T18:20')
        self.an = False
        ki._einer(x, 'dokumente', ordner, a, 60, self.http, 0, Z, nacht)
        self.assertTrue(self.liegt(a))
        self.assertEqual(ki.WECKER.fehler, set())                      # nachts weder wecken noch als Störung melden
        self.assertFalse((self.t / 'state/stand.json').exists())
        _, st = self.schritt(cfg, nacht)
        self.assertEqual((st[A['id']]['grund'], st[A['id']]['ab']), ('schlaeft', int(t('2027-01-04T07:30'))))
        self.assertEqual(self.pakete, [])
        modul = json.loads((ordner / 'schlange.stand').read_text())
        self.assertEqual(modul['anbieter'][A['id']]['grund'], 'schlaeft')
        self.assertNotIn('Brief', json.dumps([modul, st]))
        # Praxisbeginn: wecken; antwortet er nicht, alle zehn Minuten erneut
        self.schritt(cfg, t('2027-01-04T07:30'))
        self.assertEqual(len(self.pakete), 1)
        ki._einer(x, 'dokumente', ordner, a, 60, self.http, 0, Z, t('2027-01-04T07:35'))
        self.schritt(cfg, t('2027-01-04T07:41'))
        self.assertEqual(len(self.pakete), 2)
        # Nach Praxisende: Der Rechner ist noch an, die Schlange wird erst leer, dann geht er aus
        self.an, self.pakete = True, []
        self.schritt(cfg, abend)
        self.assertEqual(self.pakete, [])
        ki._einer(x, 'dokumente', ordner, a, 60, self.http, 0, Z, abend)
        self.assertEqual(self.ergebnis(a)['stand'], 'fertig')
        self.schritt(cfg, abend + 60)
        self.assertEqual(self.pakete, ['aus'])
        # Was heute ohnehin nicht mehr geht, hält ihn nicht an (sonst liefe er wegen eines Auftrags die ganze Nacht)
        self.pakete = []
        b = self.auftrag(2, 'Gift')
        ki.SCHLANGE.anlaeufe[f'dokumente/{b}'] = {'n': 0, 'v': 4, 'ab': 0}
        self.schritt(cfg, abend + 120)
        self.assertEqual(self.pakete, ['aus'])

    def test_wecken_bei_immer_und_von_hand_aus(self):
        cfg = self.konfig(anbieter=[A])
        self.an = False
        self.schritt(cfg, time.time())
        self.assertEqual(self.pakete, [])                              # nichts wartet: niemand wird geweckt
        self.auftrag(1, 'Brief')
        self.lauf()
        st, _ = self.schritt(cfg, time.time())
        self.assertEqual(len(self.pakete), 1)
        st.befehle.mkdir(exist_ok=True)
        ki_rechner.befehl_schreiben(st.befehle, '192.0.2.20', 'aus')
        self.pakete = []
        st.befehl(cfg, time.time(), lambda *_: None)
        self.assertEqual(st.ruhe(cfg), {A['id']})
        now = time.time() + 700
        self.assertEqual(ki.WECKER.schritt([A], None, now, lambda *_: None, {A['id']}, st.ruhe(cfg)), [])
        self.an = True
        st.schritt(cfg, {}, set(), now, lambda *_: None)               # wieder von Hand eingeschaltet
        self.assertEqual(st.ruhe(cfg), set())

    def test_wieder_an_sofort_weiter(self):
        self.an = False
        self.auftrag(1, 'Brief')
        v = self.lauf()
        self.assertEqual(self.schritt(self.konfig(), time.time())[1][A['id']]['grund'], 'aus')
        self.an = True
        self.assertEqual(self.schritt(self.konfig(), time.time())[1][A['id']]['grund'], 'beschaeftigt')
        self.lauf(v=v)
        self.assertEqual(self.gefragt, ['Brief'])

    def test_neustart_und_aufraeumen(self):
        a = self.auftrag(1, 'Brief', alter=2.5 * 86400)
        ordner = self.t / 'spool/dokumente'
        for n in (f'{a}.ton', f'{a}.vor', f'{w(5)}.vor', '.w-alt.ton.neu'):
            (ordner / n).write_text('')
            os.utime(ordner / n, (time.time() - 2 * 86400,) * 2)
        ki.SCHLANGE.beginnt('dokumente', a)                            # lief gerade, dann Stromausfall
        ki.SCHLANGE = ki.Schlange()
        self.assertEqual(ki.SCHLANGE.anlaeufe[f'dokumente/{a}']['n'], 1)
        ki.aufraeumen(self.konfig())
        self.assertEqual(sorted(p.name for p in ordner.iterdir()), sorted([f'{a}.json', f'{a}.ton', f'{a}.vor']))
        self.lauf(ki.ANLAUF_PAUSE[0] + 1)                              # könnte am Auftrag gelegen haben: kurze Pause, dann noch einmal
        self.assertEqual(self.ergebnis(a)['text'], 'ok')

    def test_http_fehlerarten(self):
        class Oeffner:
            def __init__(self, fehler):
                self.fehler = fehler

            def open(self, *a, **k):
                raise self.fehler
        for fehler, zaehlt in ((urllib.error.URLError(ki._KeineVerbindung('zu')), False), (urllib.error.URLError(TimeoutError('timed out')), True),
                               (TimeoutError('timed out'), True),
                               (ki.http.client.IncompleteRead(b''), True)):
            with mock.patch.object(ki.urllib.request, 'build_opener', lambda *a, f=fehler: Oeffner(f)), self.assertRaises(ki.Weg) as c:
                ki._http('http://192.0.2.20/v1', {}, b'', 1)
            self.assertEqual(c.exception.zaehlt, zaehlt)
            self.assertIn('nicht erreichbar', str(c.exception))


if __name__ == '__main__':
    unittest.main()
