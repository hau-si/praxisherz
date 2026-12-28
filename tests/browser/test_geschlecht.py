"""Geschlecht aus dem Verzeichnis im echten Browser: Fragebogen, Scores, Signatur und Sono belegen es bei der Wahl vor, überschreiben keine Wahl von Hand und
übernehmen nie das des vorigen Patienten. Nur erfundene Daten; die Suche der Basis (gibt es in der Vorschau nicht) ist nachgestellt.
Aufruf: python3 -B -m unittest -v tests/browser/test_geschlecht.py"""
import glob
import hashlib
import json
import os
import shutil
import sqlite3
import sys
import time
import unittest
from urllib.parse import parse_qs, urlparse

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import test_patientenkarte as karte
from test_ablaeufe import sync_playwright

LEUTE = [{'nummer': '9101', 'vorname': 'Erika', 'nachname': 'Beispiel', 'geburt': '1960-03-02', 'geschlecht': 'female'},
         {'nummer': '9102', 'vorname': 'Kim', 'nachname': 'Probe', 'geburt': '1975-05-05', 'geschlecht': ''},
         {'nummer': '4711', 'vorname': 'Max', 'nachname': 'Mustermann', 'geburt': '1970-04-01', 'geschlecht': 'male'},
         {'nummer': '9103', 'vorname': 'Ben', 'nachname': 'Kindermann', 'geburt': f'{int(time.strftime("%Y")) - 5}-05-05', 'geschlecht': 'male'}]
OHNE = "{quelle: 'telefonbuch', vorname: 'Max', nachname: 'Mustermann', geburtsdatum: '1970-04-01', nummer: '4711'}"      # im Tab noch ohne Geschlecht


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Geschlecht(unittest.TestCase):
    zu = staticmethod(karte.Patientenkarte.zu)
    neu = karte.Patientenkarte.neu

    @classmethod
    def setUpClass(cls):
        karte.Patientenkarte.setUpClass.__func__(cls)

    @classmethod
    def tearDownClass(cls):
        karte.Patientenkarte.tearDownClass.__func__(cls)

    def seite(self, pfad):
        pg = self.neu()
        pg.set_default_timeout(8000)
        self.suchen = []

        def suche(route):
            q = parse_qs(urlparse(route.request.url).query)['q'][0]
            self.suchen.append(q)
            route.fulfill(json={'verzeichnis': True, 'treffer': [p for p in LEUTE if q.lower() in (p['nachname'] + p['nummer']).lower()]})
        pg.route(lambda u: '/patienten/wahl' in u, suche)
        # Recht auf das Verzeichnis (body[data-verzeichnis] setzt sonst die Basis)
        pg.add_init_script("document.addEventListener('readystatechange', function () { if (document.body) "
                           "document.body.setAttribute('data-verzeichnis', ''); }); new MutationObserver(function () { if (document.body) "
                           "document.body.setAttribute('data-verzeichnis', ''); }).observe(document, {childList: true, subtree: true});")
        pg.goto(self.url + pfad, wait_until='networkidle')
        return pg

    def waehlen(self, pg, wo, name):
        weg = pg.locator(f'{wo} .pk-weg')
        if weg.count():
            weg.first.click()
        pg.locator(f'{wo} input[type=search]').fill(name)
        pg.locator('.ph-treffer li[data-i]', has_text=name).first.click()
        pg.wait_for_load_state('networkidle')

    def wert(self, pg, feld, soll, wozu=''):
        """Die Mappe zeichnet nach der Antwort des Servers neu: kurz warten."""
        for _ in range(40):
            if feld.count() and feld.input_value() == soll:
                break
            pg.wait_for_timeout(100)
        self.assertEqual(feld.input_value(), soll, wozu)

    def db(self, modul):
        return sqlite3.connect(next(f for f in glob.glob(self.tmp + '/module/**/*', recursive=True) if modul in f and f.endswith(('.db', '.sqlite'))))

    def test_von_hand_ins_verzeichnis(self):
        """Von Hand mit Patientennummer eingegeben: geht gleich an das Verzeichnis, die Karte sagt es; ohne Nummer nicht."""
        pg = self.seite('/fragebogen/')
        post = []

        def karte_basis(route):
            j = json.loads(route.request.post_data)
            if j.get('aktion') != 'anlegen':
                return route.fallback()
            post.append(j)
            route.fulfill(json={'ok': True, 'stand': 'neu', 'achtung': False, 'meldung': 'Neu ins Verzeichnis übernommen.'})
        pg.route(lambda u: u.endswith('/patienten/karte'), karte_basis)
        for nr in ('', '9200'):
            weg = pg.locator('#fb-patient .pk-weg')
            if weg.count():
                weg.first.click()
            pg.locator('#fb-patient button', has_text='Von Hand').click()
            for feld, wert in (('nachname', 'Neuhand'), ('vorname', 'Nora'), ('geburtsdatum', '06.05.1982'), ('nummer', nr)):
                pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
            pg.locator('#fb-patient .ph-hand button[type=submit]').click()
        pg.locator('#fb-patient .ph-ablage', has_text='Neu ins Verzeichnis übernommen.').wait_for()
        self.assertEqual([p['patient'] for p in post], [{'nummer': '9200', 'vorname': 'Nora', 'nachname': 'Neuhand', 'geburtsdatum': '1982-05-06'}])
        self.assertTrue(post[0]['csrf'] and post[0]['modul'] == 'fragebogen')

    def signatur_start(self, pg, vorname, nachname, geburt, geschlecht):
        """Aufruf der Signatur aus T2med: Startcode in der Vorschau ablegen und einlösen."""
        code = hashlib.sha256((vorname + geschlecht).encode()).hexdigest()
        with self.db('signatur') as d:
            d.execute("INSERT INTO starts (hash, patient, geburtsdatum, kontext, bis, laedt, telefon, email, adresse, vorname, nachname, geschlecht, pid, nummer) "
                      "VALUES (?, ?, ?, 'ktx-probe', ?, 0, '', '', '', ?, ?, ?, 't2-probe', '')",
                      (hashlib.sha256(code.encode()).hexdigest(), f'{vorname} {nachname}', geburt, int(time.time()) + 300, vorname, nachname, geschlecht))
        d.close()
        pg.goto('about:blank')          # sonst wäre es nur ein Sprung auf derselben Seite
        pg.goto(f'{self.url}/signatur/#launch={code}&m=signatur', wait_until='networkidle')
        pg.locator('#n-gewaehlt-name', has_text=nachname).wait_for()

    def im_tab(self, pg):
        return json.loads(pg.evaluate("sessionStorage.getItem('ph-patient')"))['geschlecht']

    def test_fragebogen(self):
        pg = self.seite('/fragebogen/')
        feld = pg.locator('[data-fb-feld="geschlecht"]')
        self.waehlen(pg, '#fb-patient', 'Beispiel')
        self.assertEqual(feld.input_value(), 'w')
        self.assertFalse(feld.is_visible(), 'bekannt: steht nicht noch einmal da')
        self.waehlen(pg, '#fb-patient', 'Probe')
        feld.wait_for(state='visible')      # erscheint erst mit der Antwort des Servers, dass auch er es nicht kennt
        self.assertEqual((feld.input_value(), feld.is_visible()), ('', True), 'nicht das des vorigen Patienten')
        feld.select_option('d')
        pg.evaluate("document.dispatchEvent(new CustomEvent('ph-gewaehlt', {detail: window.Praxisherz.patient.lesen()}))")
        pg.wait_for_load_state('networkidle')
        self.assertEqual((feld.input_value(), feld.is_visible()), ('d', True), 'von Hand gewählt bleibt')
        self.assertEqual(self.suchen, ['Beispiel', 'Probe'], 'nach der Suche fragt niemand noch einmal nach')
        pg.locator('#fb-patient .pk-weg').click()
        self.assertEqual(feld.input_value(), '')
        # Patient ohne Geschlecht im Tab: der Server ergänzt es aus dem Verzeichnis
        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({OHNE})')
        pg.reload(wait_until='networkidle')
        self.assertEqual(feld.input_value(), 'm')
        self.assertEqual(self.fehler, [])

    def test_fragebogen_nach_fehler(self):
        """Ohne E-Mail-Adresse meldet es die Seite gleich; lehnt der Server ab (Adresse ungültig), steht die Wahl von Hand noch da,
        beim nächsten Patienten nicht mehr."""
        pg = self.seite('/fragebogen/')
        feld = pg.locator('[data-fb-feld="geschlecht"]')
        self.waehlen(pg, '#fb-patient', 'Probe')
        feld.select_option('w')
        pg.evaluate("document.querySelector('.fb-kachel input[type=checkbox]').click()")
        pg.locator('button[name=weg][value=email]').first.click()
        meldung = pg.locator('p.error:not([hidden])')
        meldung.first.wait_for()
        self.assertIn('Bitte die E-Mail-Adresse eintragen', ' '.join(meldung.all_inner_texts()))
        self.assertEqual((feld.input_value(), pg.evaluate('document.activeElement.name')), ('w', 'email'))
        pg.locator('#fb-einladen [name=email], [form=fb-einladen][name=email]').first.fill('probe@example')
        with pg.expect_navigation():
            pg.locator('button[name=weg][value=email]').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('E-Mail', ' '.join(meldung.all_inner_texts()))
        self.assertEqual((feld.input_value(), feld.is_visible()), ('w', True))
        self.waehlen(pg, '#fb-patient', 'Mustermann')
        self.assertEqual(feld.input_value(), 'm')
        self.waehlen(pg, '#fb-patient', 'Probe')
        self.assertEqual(feld.input_value(), '')

    def test_scores_nach_t2med(self):
        """Wahl für den Patienten aus T2med gilt nie für den vorher im Verzeichnis gewählten."""
        pg = self.seite('/fragebogen/scores')
        feld = pg.locator('#sc-patient select')
        self.waehlen(pg, '#sc-pkarte', 'Beispiel')
        self.wert(pg, feld, 'w')
        p = {'pid': 't2-kim', 'nummer': '9102', 'name': 'Kim Probe', 'vorname': 'Kim', 'nachname': 'Probe', 'geburtsdatum': '1975-05-05',
             'telefon': '', 'email': '', 'geschlecht': ''}
        bis = int(time.time()) + 9000
        with self.db('fragebogen') as d:
            d.execute("INSERT OR REPLACE INTO kontexte (kontext, patient, token, bis) VALUES ('ktx-kim', ?, '', ?)", (json.dumps(p), bis))
        d.close()
        pg.evaluate("""p => { p.ph = window.Praxisherz.patient.merken({modul: 'fragebogen', pfad: '/fragebogen', ref: p.kontext,
            csrf: 'x', name: p.name, vorname: 'Kim', nachname: 'Probe',
            nummer: '9102', geburtsdatum: p.geburtsdatum}); sessionStorage.setItem('fb-patient', JSON.stringify(p)); }""", {**p, 'kontext': 'ktx-kim', 'bis': bis})
        pg.reload(wait_until='networkidle')
        self.wert(pg, feld, '')
        feld.select_option('m')
        pg.wait_for_load_state('networkidle')
        pg.reload(wait_until='networkidle')
        self.wert(pg, feld, 'm', 'für Kim bleibt die Wahl')
        pg.goto(self.url + '/fragebogen/', wait_until='networkidle')
        self.waehlen(pg, '#fb-patient', 'Beispiel')
        pg.goto(self.url + '/fragebogen/scores', wait_until='networkidle')
        self.wert(pg, feld, 'w', 'Erika rechnet nicht als Mann')

    def test_signatur_t2med_und_kinder(self):
        pg = self.seite('/signatur/')
        feld = pg.locator('#n-geschlecht')
        self.waehlen(pg, '#n-phwahl', 'Beispiel')
        self.assertEqual(feld.input_value(), 'female')
        self.signatur_start(pg, 'Kim', 'Probe', '1975-05-05', 'unknown')
        self.assertEqual(feld.input_value(), '', 'nicht die Anrede des vorigen Patienten')
        self.signatur_start(pg, 'Uwe', 'Muster', '1950-01-01', 'male')
        self.assertEqual(feld.input_value(), 'male')
        self.signatur_start(pg, 'Lea', 'Kindermann', LEUTE[3]['geburt'], 'female')
        self.assertEqual(feld.input_value(), '', 'Kind: neutral')
        pg.locator('#n-gewaehlt-weg').click()
        self.waehlen(pg, '#n-phwahl', 'Kindermann')
        self.assertEqual(feld.input_value(), '', 'Kind aus dem Verzeichnis: neutral')
        pg.evaluate("var f = document.getElementById('n-geschlecht'); f.value = 'male'; f.dispatchEvent(new Event('change', {bubbles: true}));")
        pg.evaluate("document.dispatchEvent(new CustomEvent('ph-gewaehlt', {detail: window.Praxisherz.patient.lesen()}))")
        self.assertEqual(feld.input_value(), 'male', 'von Hand gewählt bleibt')

    def test_signatur_nach_fehler(self):
        pg = self.seite('/signatur/')
        feld = pg.locator('#n-geschlecht')

        def ablehnen():
            with pg.expect_navigation():
                pg.evaluate("""() => { var f = document.getElementById('n-form'), g = document.getElementById('n-geschlecht'), pad = document.getElementById('n-pad');
                    g.value = 'other'; g.dispatchEvent(new Event('change', {bubbles: true})); document.querySelector('input[name=vorlage_id]').checked = true;
                    if (pad) pad.selectedIndex = 1; document.getElementById('n-telefon').value = 'keine Nummer'; f.noValidate = true; f.requestSubmit(); }""")
            pg.wait_for_load_state('networkidle')
            self.assertIn('Telefonnummer darf nur', ' '.join(pg.locator('p.error:not([hidden]), div.error:not([hidden])').all_inner_texts()))
        self.waehlen(pg, '#n-phwahl', 'Beispiel')
        ablehnen()
        self.assertEqual(feld.input_value(), 'other', 'Patient aus dem Verzeichnis')
        self.waehlen(pg, '#n-phwahl', 'Mustermann')
        self.assertEqual(feld.input_value(), 'male')
        self.signatur_start(pg, 'Eva', 'Muster', '1950-01-01', 'female')
        ablehnen()
        self.assertEqual((feld.input_value(), pg.locator('#n-gewaehlt-name').inner_text()), ('other', 'Muster, Eva'), 'Patient aus T2med')

    def test_scores(self):
        pg = self.seite('/fragebogen/scores')
        feld = pg.locator('#sc-patient select')
        self.waehlen(pg, '#sc-pkarte', 'Beispiel')
        self.wert(pg, feld, 'w')
        self.waehlen(pg, '#sc-pkarte', 'Probe')
        self.wert(pg, feld, '', 'nicht das des vorigen Patienten')
        feld.select_option('m')
        pg.wait_for_load_state('networkidle')
        pg.reload(wait_until='networkidle')
        self.wert(pg, feld, 'm', 'Wahl von Hand bleibt bei diesem Patienten')
        self.waehlen(pg, '#sc-pkarte', 'Beispiel')
        self.wert(pg, feld, 'w')
        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({OHNE})')
        pg.reload(wait_until='networkidle')
        self.wert(pg, feld, 'm', 'im Verzeichnis nachgesehen')
        self.assertEqual(self.im_tab(pg), 'male')
        self.assertEqual(self.fehler, [])

    def test_signatur(self):
        pg = self.seite('/signatur/')
        feld = pg.locator('#n-geschlecht')
        self.waehlen(pg, '#n-phwahl', 'Beispiel')
        self.assertEqual(feld.input_value(), 'female')
        self.waehlen(pg, '#n-phwahl', 'Probe')
        self.assertEqual(feld.input_value(), '')
        pg.evaluate("var f = document.getElementById('n-geschlecht'); f.value = 'other'; f.dispatchEvent(new Event('change', {bubbles: true}));")
        pg.evaluate("document.dispatchEvent(new CustomEvent('ph-gewaehlt', {detail: window.Praxisherz.patient.lesen()}))")
        self.assertEqual(feld.input_value(), 'other', 'von Hand gewählt bleibt')
        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({OHNE})')
        pg.reload(wait_until='networkidle')
        self.assertEqual((feld.input_value(), self.im_tab(pg), self.suchen[-1]), ('male', 'male', '4711'))
        pg.reload(wait_until='networkidle')
        self.assertEqual((feld.input_value(), self.suchen.count('4711')), ('male', 1), 'nur einmal nachgesehen')
        pg.locator('#n-phwahl .pk-weg').click()
        self.assertEqual(feld.input_value(), '')
        self.assertEqual(self.fehler, [])

    def test_sono(self):
        pg = self.seite('/sono/?neu=1')
        feld = pg.locator('#so-neu input[name=geschlecht]')
        self.waehlen(pg, '#so-phwahl', 'Beispiel')
        self.assertEqual(feld.input_value(), 'female')
        self.waehlen(pg, '#so-phwahl', 'Probe')
        self.assertEqual(feld.input_value(), '')
        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({OHNE})')
        pg.reload(wait_until='networkidle')
        self.assertEqual(feld.input_value(), 'male')
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
