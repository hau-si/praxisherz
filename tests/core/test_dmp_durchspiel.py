"""Die ganze Kette hinter „DMP → Einladen“ mit den echten Programmen: Auswertung → versiegelte Einladung und Auswahl → Recall → Kalender (Terminlink, Fragebögen, Blutabnahme)
→ Fragebogen und
Briefkasten → Nachricht → der Patient füllt aus und bucht → zurück auf die DMP-Seite. Jedes Modul läuft als eigener
Vorgang mit seinem Zugriff auf dem Server (tests/core/dmp_welt.py);
nachgestellt sind nur das Plugin der Homepage und der SMS-Anbieter (tests/core/dmp-akteur.php). Heute ist im Test Dienstag, 12.01.2027. Nur erfundene Daten."""
import re
import sys
import tempfile
import unittest
from datetime import date, timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / 'core' / 'lib'), str(ROOT / 'tests' / 'core')]
from dmp_welt import Welt, zeit  # noqa: E402
from praxisherz import manifest  # noqa: E402

VIER, OSTEO, NEIN, WEG, SPAET, MAIL = '61204', '61377', '61410', '61522', '61703', '61926'
LEUTE = {VIER: ('Hanna', 'Muster', '1951-02-14'), OSTEO: ('Karl', 'Beispiel', '1948-06-03'), NEIN: ('Ilse', 'Probst', '1944-11-21'), WEG: ('Georg', 'Testmann', '1957-09-08'),
         SPAET: ('Renate', 'Vorlage', '1955-04-17'), MAIL: ('Petra', 'Schablone', '1962-07-25')}
PROGRAMME = {VIER: ['khk', 'dm2', 'asthma', 'osteo'], OSTEO: ['osteo'], NEIN: ['khk'], WEG: ['khk'], SPAET: ['khk'], MAIL: ['khk']}
MUSTER = {'dmpkhk': 'KHK', 'dmpdm2': 'Diabetes', 'dmpasthma': 'Asthma', 'dmposteo': 'Osteoporose'}
KONTROLLE, LUNGE, BLUT = 'DMP-Kontrolle', 'DMP-Kontrolle mit Lungenfunktion', 'Blutabnahme'
VERRAETERISCH = re.compile(r'dmp|asthma|khk|diabetes|osteoporose|herz|zucker|chroni|muster|1951', re.IGNORECASE)


def handy(nr: str) -> str:
    return '+4915123' + nr


class Durchspiel(unittest.TestCase):
    maxDiff = None

    def welt(self, arten: list, boegen: list[str], leute: tuple[str, ...] = tuple(LEUTE)) -> Welt:
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        w = Welt(Path(t.name), zeit('2027-01-12'))
        self.addCleanup(w.ende)
        v = w.klick('core', 'verzeichnis', leute=[{'nummer': n, 'vorname': LEUTE[n][0], 'nachname': LEUTE[n][1], 'geburt': LEUTE[n][2], 'einw': n != NEIN,
                                                   **({'email': 'petra@example.org'} if n == MAIL else {'handy': handy(n)})} for n in leute])
        w.verbinden(v['zeiten'], texte=v['texte'])
        for modul in ('fragebogen', 'kalender', 'auswertung'):
            w.haken(modul, 'install')
        w.homepage()
        self.arten = w.klick('kalender', 'terminarten', arten=arten)
        self.boegen = w.klick('fragebogen', 'boegen-an', geheim=w.briefkasten_an(), muster=boegen)
        w.haken('fragebogen', 'abgleich')
        w.online()
        w.haken('kalender', 'pflege')
        w.recall()
        self.assertEqual(w.klick('auswertung', 'lieferung', tag='2027-01-11', leute={n: {'q': '2026-4', 'programme': PROGRAMME[n]} for n in leute}), {'ok': True, 'fertig': True})
        w.recall()
        return w

    def takt(self, w: Welt, n: int = 1, sekunden: int = 60) -> list[dict]:
        """n-mal, was die Zeitgeber von selbst starten; bei mehreren Nachrichten mit größerem Abstand, weil die Basis nur alle drei Minuten eine hinausgibt."""
        neu = []
        for _ in range(n):
            w.weiter(sekunden)
            w.recall()
            w.online()
            w.haken('fragebogen', 'abgleich')
            neu += w.nachrichten()
        return neu

    def einladen(self, w: Welt, nummern: list[str], **mehr) -> str:
        u = w.klick('auswertung', 'einladen', nummern=nummern, **mehr)['u']
        w.recall()
        return u

    def zeile(self, w: Welt, nr: str) -> tuple:
        """Was die DMP-Seite zu Einladung und Termin zeigt; der Kalender meldet es im selben Takt"""
        w.online()
        z = w.klick('auswertung', 'dmp')['zeilen'][nr]
        return [m[0] for m in z['marken']], z['termin']['text'], z['termin']['art']

    def an(self, w: Welt, nr: str, wort: str = '') -> list[str]:
        an = ['petra@example.org'] if nr == MAIL else handy(nr)
        return [j['text'] for j in w.sms if j['an'] == an and wort in j['text']]

    def links(self, text: str) -> tuple[str, str]:
        t, b = re.search(r'https://www\.example\.org/\?pb#([\w-]{22})', text), re.search(r'https://bogen\.example\.org/f/\S+', text)
        return t.group(1) if t else '', b.group(0) if b else ''

    def termine(self, w: Welt, tag: str = '') -> list[list[str]]:
        namen = {v: k for k, v in self.arten.items()}
        return [[namen[t['terminart']], t['tag']] for t in w.klick('kalender', 'kalender-stand')['termine'] if t['stand'] in ('gebucht', 'vorgemerkt') and t['tag'] >= tag]

    def patient(self, nr: str) -> dict:
        return dict(zip(('vorname', 'nachname', 'geburtsdatum'), LEUTE[nr], strict=True)) | {'nummer': nr}

    def test_kette(self):
        w = self.welt([[KONTROLLE, '9-10', True], [LUNGE, '10-12', True], [BLUT, '8-9', False]], list(MUSTER))
        self.assertEqual(sorted(self.boegen), sorted(MUSTER))
        z = w.klick('auswertung', 'dmp')['zuordnung']                     # ohne einen Klick vorbelegt
        self.assertEqual((z['asthma']['art'], z['khk']['art'], z['khk']['vor']), (self.arten[LUNGE], self.arten[KONTROLLE], self.arten[BLUT]))
        self.assertEqual({p: z[k]['bogen'] for p, k in (('dmpkhk', 'khk'), ('dmpdm2', 'dm2'), ('dmpasthma', 'asthma'), ('dmposteo', 'osteo'))}, self.boegen)

        # Sofort zurückgenommen, bevor irgendein Dienst lief; und später, als Terminlink und Fragebogen schon bereitlagen, aber noch nichts verschickt war
        w.klick('auswertung', 'zurueck', u=w.klick('auswertung', 'einladen', nummern=[WEG])['u'])
        u = self.einladen(w, [SPAET])
        w.klick('core', 'recall-schicken')
        w.weiter(60)
        w.recall()
        w.online()
        w.haken('fragebogen', 'abgleich')
        w.online()
        self.assertEqual([e['stand'] for e in w.klick('kalender', 'kalender-stand')['einladungen']], ['bereit'])
        w.klick('auswertung', 'zurueck', u=u)
        self.assertEqual(self.takt(w, 2), [])
        self.assertEqual([e['status'] for e in w.klick('fragebogen', 'boegen-stand')['einladungen']], ['zurueckgezogen'])
        self.assertEqual(w.klick('kalender', 'kalender-stand')['einladungen'], [])

        # Alle zusammen einladen, auch den, bei dem es eben zurückging; ein Doppelklick ändert nichts
        self.einladen(w, [VIER, OSTEO, NEIN, SPAET, MAIL])
        with self.assertRaisesRegex(AssertionError, 'nicht mehr offen|InvalidArgument'):
            self.einladen(w, [VIER])
        self.assertEqual(w.klick('core', 'recall-stand')['anrufen'], [NEIN])          # ohne Zustimmung zu Erinnerungen: Bitte anrufen
        self.assertEqual(w.klick('core', 'recall-schicken')['n'], 4)
        self.takt(w, 7, 180)
        self.assertEqual([len(self.an(w, n)) for n in LEUTE], [1, 1, 0, 0, 1, 1])
        self.assertEqual(w.klick('core', 'recall-schicken')['n'], 0)
        for t in (j['text'] + j.get('betreff', '') for j in w.sms):
            self.assertNotRegex(re.sub(r'https://\S+', '', t), VERRAETERISCH)
            self.assertTrue(all(self.links(t)), t)
        self.assertEqual(sum(x['stand'] == 'offen' for x in w.klick('kalender', 'kalender-stand')['links']), 4)
        self.assertEqual([a['name'] for a in w.homepage()['soll']['arten']], ['', ''], 'die Homepage erfährt die Namen der Terminarten nicht')
        e = w.klick('fragebogen', 'boegen-stand')['einladungen']
        self.assertEqual(sorted(x['titel'] for x in e if x['status'] == 'offen'), ['4 Fragebögen', *['DMP KHK – Verlaufsbogen'] * 2, 'DMP Osteoporose – Verlaufsbogen'])
        self.assertEqual(self.zeile(w, VIER)[0], ['Fragebogen verschickt'])

        # Vier Programme, ein Link: ausgefüllt, noch kein Termin
        termin, bogen = self.links(self.an(w, VIER)[0])
        r = w.patient(bogen, LEUTE[VIER][2])
        self.assertEqual((r['http'], r['titel']), (200, 'Fragebogen zu Ihrem Kontrolltermin'))
        self.takt(w)
        teile = [x for x in w.klick('fragebogen', 'boegen-stand')['einladungen'] if x['status'] == 'ausgefuellt']
        self.assertEqual((len(teile), [x['geb_ok'] for x in teile]), (4, [1] * 4))
        self.assertEqual(self.zeile(w, VIER)[0], ['Fragebogen da, Termin fehlt'])

        # Er bucht selbst: ein Termin mit Lungenfunktion, danach fehlt genau eine Blutabnahme
        tag = w.homepage(link=termin)['tag']
        self.assertGreaterEqual(tag, '2027-01-21', 'die früheste Zeit lässt noch Platz für die Blutabnahme')
        self.takt(w, 2)
        self.assertEqual(self.termine(w), [[LUNGE, tag]])
        self.assertEqual(self.zeile(w, VIER)[0], ['Fragebogen ist da', 'Blutabnahme fehlt'])
        html = w.klick('kalender', 'tag', tag=tag)['html']
        self.assertEqual(html.count('Blutabnahme fehlt'), 1)
        self.assertEqual(w.homepage(link=termin).get('fehler'), 'Der Link gilt nicht.')

        # Das Team vergibt die Blutabnahme dazu: 5 bis 9 Tage davor, kein weiterer Fragebogen
        davor = min(t for t in (str(date.fromisoformat(tag) - timedelta(n)) for n in range(5, 10)) if date.fromisoformat(t).weekday() < 5)
        w.klick('kalender', 'vergeben', art=self.arten[BLUT], tag=davor, minute=495, patient=self.patient(VIER),
                mehr={'handy': handy(VIER), 'bogen_frage': '1', 'bogen': '1', 'bogen_vor': '1'})
        self.takt(w, 2)
        self.assertEqual(self.termine(w), [[LUNGE, tag], [BLUT, davor]])
        m = self.zeile(w, VIER)
        self.assertEqual((m[0], m[1]), (['Fragebogen ist da', f'Blutabnahme am {davor[8:]}.{davor[5:7]}.'], f'Termin am {tag[8:]}.{tag[5:7]}.'))
        self.assertNotIn('Blutabnahme fehlt', w.klick('kalender', 'tag', tag=tag)['html'])
        self.assertEqual(len(w.klick('fragebogen', 'boegen-stand')['einladungen']), 8)
        self.assertEqual([len(self.an(w, VIER)), len(self.an(w, VIER, 'bogen.example.org/f/'))], [2, 1], 'Einladung und Bestätigung der Buchung, der Fragebogen nur einmal')

        # Nur Osteoporose: erst buchen, dann ausfüllen; keine Blutabnahme
        termin, bogen = self.links(self.an(w, OSTEO)[0])
        tag2 = w.homepage(link=termin)['tag']
        self.takt(w)
        m = self.zeile(w, OSTEO)
        self.assertEqual((m[0], m[1]), (['Fragebogen verschickt'], f'Termin am {tag2[8:]}.{tag2[5:7]}.'))
        self.assertEqual(w.patient(bogen, LEUTE[OSTEO][2])['http'], 200)
        self.takt(w)
        self.assertEqual(self.zeile(w, OSTEO)[0], ['Fragebogen ist da'])
        self.assertNotIn('Blutabnahme fehlt', w.klick('kalender', 'tag', tag=tag2)['html'])

        # Zwei Wochen später: Wer gebucht hat, wird nicht noch einmal erinnert; wer nicht, steht wieder unter „fällig“
        w.am('2027-01-28')
        self.takt(w)
        p = {x['nummer']: x for x in w.klick('core', 'recall-stand')['posten'] if x['quelle'] == ''}
        self.assertEqual({n: p[n]['stand'] for n in (VIER, OSTEO, MAIL)}, {VIER: 'erledigt', OSTEO: 'erledigt', MAIL: 'offen'})
        self.assertEqual([len(self.an(w, n, 'Keine Erinnerungen mehr')) for n in LEUTE], [1, 1, 0, 0, 1, 1])

        # Quartalswechsel: zwei Wochen vorher für das nächste einladen, danach gehört alles zum neuen
        w.am('2027-03-18')
        w.klick('auswertung', 'lieferung', tag='2027-03-17', leute={n: {'q': '2027-1', 'programme': PROGRAMME[n]} for n in LEUTE})
        self.takt(w)
        self.einladen(w, [VIER], quartal='2027-2')
        self.assertEqual(w.klick('core', 'recall-schicken')['n'], 3, 'dazu die zweite Erinnerung an die beiden, die nicht gebucht haben')
        self.takt(w, 5, 180)
        self.assertEqual(len(self.an(w, VIER, 'Keine Erinnerungen mehr')), 2)
        termin, bogen = self.links(self.an(w, VIER, 'Keine Erinnerungen mehr')[1])
        self.assertTrue(bogen, 'neues Quartal, neuer Fragebogen')
        w.am('2027-04-01')
        w.haken('kalender', 'pflege')
        self.takt(w)
        neu = w.homepage(link=termin)
        self.assertGreaterEqual(neu.get('tag', ''), '2027-04-01', str(neu.get('fehler')))
        self.takt(w, 2)
        self.assertEqual(self.termine(w, '2027-04-01'), [[LUNGE, neu['tag']]])
        w.haken('auswertung', 'pflege')
        m = self.zeile(w, VIER)
        self.assertEqual((m[0], m[1]), (['Fragebogen verschickt', 'Blutabnahme fehlt'], f'Termin am {neu["tag"][8:]}.{neu["tag"][5:7]}.'))

    def test_ohne_fragebogen(self):
        """Kein DMP-Fragebogen eingeschaltet: nur der Terminlink. Wer keine Erinnerungen will, wird angerufen; das Team vergibt beide Termine."""
        w = self.welt([[KONTROLLE, '9-10', True], [LUNGE, '10-12', True], [BLUT, '8-9', False]], [], (VIER, NEIN))
        self.einladen(w, [VIER, NEIN])
        self.assertEqual(w.klick('core', 'recall-schicken')['n'], 1)
        self.takt(w, 4)
        self.assertEqual((len(w.sms), w.klick('fragebogen', 'boegen-stand')['einladungen']), (1, []))
        termin, bogen = self.links(w.sms[0]['text'])
        self.assertEqual(bogen, '')
        tag = w.homepage(link=termin)['tag']
        self.takt(w, 2)
        self.assertEqual(self.zeile(w, VIER)[0], ['Blutabnahme fehlt'])
        for art, t, minute in ((KONTROLLE, '2027-02-04', 540), (BLUT, '2027-01-28', 480)):
            w.klick('kalender', 'vergeben', art=self.arten[art], tag=t, minute=minute, patient=self.patient(NEIN), mehr={})
        self.takt(w)
        m = self.zeile(w, NEIN)
        self.assertEqual((m[0], m[1]), (['Blutabnahme am 28.01.'], 'Termin am 04.02.'))
        self.assertEqual(self.termine(w), [[LUNGE, tag], [KONTROLLE, '2027-02-04'], [BLUT, '2027-01-28']])
        self.assertEqual(self.an(w, NEIN), [])

    def test_ohne_terminart(self):
        """Der Kalender hat keine Terminart für DMP: Die Nachricht geht trotzdem hinaus, ohne eigenen Terminlink, und niemand wartet ewig."""
        w = self.welt([['Sprechstunde', '9-10', True]], list(MUSTER), (VIER,))
        self.assertEqual({z['art'] for z in w.klick('auswertung', 'dmp')['zuordnung'].values()}, {''})
        self.einladen(w, [VIER])
        self.assertEqual(w.klick('core', 'recall-schicken')['n'], 1)
        self.takt(w, 2)
        w.weiter(1000)
        self.takt(w, 2)
        self.assertEqual([self.links(j['text'])[0] for j in w.sms], [''])
        self.assertNotRegex(re.sub(r'https://\S+', '', w.sms[0]['text']), VERRAETERISCH)
        self.assertEqual(w.klick('kalender', 'kalender-stand')['einladungen'], [])


class Ordnernamen(unittest.TestCase):
    def test_austausch(self):
        """Die Basis benennt jeden Austauschordner nach beiden Modulen in alphabetischer Reihenfolge; ein anderer Name im Code ist ein Ordner, den es nie gibt."""
        module = {d.name: manifest.check_folder(d) for d in sorted((ROOT / 'modules').iterdir()) if (d / 'module.toml').is_file()}
        paare = {Path(x['path']).name for m in module.values() for x in m['exchange']}
        self.assertIn('auswertung_fragebogen', paare)
        falsch = []
        for f in [p for d in ('src', 'lib', 'systemd', 'public') for p in (ROOT / 'modules').glob(f'*/{d}/**/*')
                  if p.suffix in ('.php', '.py', '.service', '.path', '')] + list((ROOT / 'core' / 'php').glob('*.php')):
            if not f.is_file() or f.stat().st_size > 2_000_000:
                continue
            for a, b in re.findall(r'(?<![\w-])([a-z]+)_([a-z]+)(?![\w(])', re.sub(r'\S*/austausch/', ' ', f.read_text('utf-8', 'ignore'))):
                if a in module and b in module and a > b:
                    falsch.append(f'{f.relative_to(ROOT)}: {a}_{b}')
        self.assertEqual(falsch, [])


if __name__ == '__main__':
    unittest.main()
