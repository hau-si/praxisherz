"""Erstvorstellung, der ganze Weg im echten Browser: Die Praxis legt sie mit einem Klick an, wählt den Aufnahmebogen und schaltet die Homepage ein. Eine neue Patientin bucht am
Handy, bekommt Bestätigung und Fragebogen (SMS ohne Bezug), füllt ihn am Handy aus; die Antworten stehen am Termin. Danach „Zuordnen“ und die Fragen nach Versicherung und Besuch.
Aufbau: Vorschau (Kalender, Fragebogen), Bühne mit Homepage und Diensten (modules/homepage/tests/termin.php buehne), echter Briefkasten. Ohne Playwright oder MariaDB übersprungen.
BILDER=<Ordner> legt Bilder ab. Nur erfundene Praxis, Zeiten und Personen."""
import datetime
import json
import os
import pathlib
import re
import secrets
import shutil
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import test_termin_ablauf as ablauf  # noqa: E402
import test_termin_anliegen as vorlage  # noqa: E402
from test_ablaeufe import ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

if sync_playwright:
    from playwright.sync_api import expect
STILL = {'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
ALLE = 'array_fill_keys(["mo", "di", "mi", "do", "fr", "sa", "so"], "10-12")'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Erstvorstellung(ablauf.Buehne, unittest.TestCase):
    jetzt = ''      # die wirkliche Uhr, wie auf dem Webspace
    for _n in ('setUpClass', 'tearDownClass', 'php', 'seite'):
        locals()[_n] = vars(vorlage.TerminAmAnliegen)[_n]

    def setUp(self):
        bk = pathlib.Path(self.tmp, 'bk-' + self._testMethodName)
        bk.mkdir()
        geheim, port = secrets.token_hex(32), freier_port()
        (bk / 'config.php').write_text(f"<?php return ['geheim' => '{geheim}', 'ticket' => '{secrets.token_hex(32)}', 'salz' => '{secrets.token_hex(16)}'];", encoding='utf-8')
        server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'briefkasten/public', 'briefkasten/public/index.php'], cwd=ROOT,
            env=dict(os.environ, BRIEFKASTEN_DATEN=str(bk), BRIEFKASTEN_TEST='1'), **STILL)
        self.addCleanup(lambda: (server.terminate(), server.wait(10)))
        warten_auf(port)
        for f in pathlib.Path(self.tmp).glob('kalender/kalender.db*'):
            f.unlink()
        self.takt(f'http://127.0.0.1:{port}', geheim)
        self.aufbauen(BUEHNE_PRAXIS=self.tmp, PRAXISHERZ_KALENDER_FRAGEBOGEN=self.tmp + '/austausch/fragebogen_kalender',
            **{n: self.env[n] for n in ('PRAXISHERZ_KALENDER_TELEFON', 'PRAXISHERZ_PATIENTEN_ORDNER', 'PRAXISHERZ_PATIENTEN_MELDUNGEN')})

    def takt(self, *mehr):
        """Der minütliche Dienst des Moduls Fragebogen."""
        r = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', 'tests/browser/fragebogen_takt.php', self.tmp, *mehr], cwd=ROOT, env=self.env,
            capture_output=True, text=True)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        d = json.loads(r.stdout)
        self.assertTrue(d['ok'], d)
        return d

    def bild(self, s, name, ganz=False):
        if os.environ.get('BILDER'):
            s.wait_for_timeout(400)
            s.screenshot(path=f"{os.environ['BILDER']}/{name}.png", full_page=ganz)

    def passt(self, s):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, 'nichts rollt seitlich')

    def einrichten(self):
        """Praxis am PC: ein Klick, Zeiten, Fragebogen, Homepage."""
        s = self.seite(1440, 1000)
        s.goto(self.url + '/kalender/einstellungen#terminarten')
        kasten = s.locator('#erstvorstellung')
        expect(kasten).to_contain_text('30 Minuten, mit „Aufnahmebogen“')
        self.bild(s, 'pc-einstellungen-vorschlag')
        kasten.get_by_role('button', name='Anlegen').click()
        expect(s.locator('main')).to_contain_text('Erstvorstellung angelegt. Bitte jetzt die Zeiten eintragen.')
        self.php(vorlage.KOPF + '$a = PraxisherzKalender\\Speicher::zeile("SELECT kennung FROM terminarten WHERE neu = 1")["kennung"];'
            'PraxisherzKalender\\Terminarten::zeitenSpeichern($k, $a, ' + ALLE + ');')
        s.goto(self.url + '/kalender/einstellungen#terminarten')
        self.assertEqual(s.locator('#erstvorstellung').count(), 0)
        zeile = s.locator('.kal-artliste > li', has_text='Erstvorstellung')
        self.assertEqual(zeile.locator('select[name=bogen] option:checked').inner_text(), 'Aufnahmebogen')
        zeile.get_by_role('button', name='von selbst schicken einschalten').click()
        expect(zeile.locator('.kal-artbogen')).to_contain_text('geht von selbst mit')
        zeile.get_by_role('button', name='auf der Homepage einschalten').click()
        s.get_by_role('button', name='Ja, sind gesperrt: einschalten').click()
        expect(zeile).to_contain_text('für alle')
        self.bild(s, 'pc-einstellungen-terminarten')
        self.passt(s)
        return s

    def ausfuellen(self, s):
        """Der Aufnahmebogen auf der Seite des Briefkastens: Geburtsdatum, dann jede Frage mit dem Nächstliegenden, bis zur Bestätigung."""
        s.locator('input[type=date]').first.fill('1988-03-05')
        s.locator('button.haupt').click()
        geschrieben = False
        for _ in range(80):
            s.wait_for_timeout(120)
            if s.locator('main').inner_text().find('Vielen Dank') >= 0:
                return
            for i in s.locator('main input:visible, main textarea:visible').all():
                typ = i.get_attribute('type') or 'text'
                if typ in ('checkbox', 'radio', 'range', 'file') or i.input_value():
                    continue
                if typ == 'date':
                    i.fill('2026-01-15')
                elif i.get_attribute('inputmode') in ('numeric', 'decimal'):
                    i.fill('70')
                elif typ == 'email':
                    i.fill('nina@example.org')
                elif typ == 'tel':
                    i.fill('0171 5550101')
                else:
                    i.fill('Pollen seit der Kindheit')
                    geschrieben = True
            tafel = s.locator('canvas:visible')
            if tafel.count():
                b = tafel.first.bounding_box()
                s.mouse.move(b['x'] + 20, b['y'] + b['height'] / 2)
                s.mouse.down()
                s.mouse.move(b['x'] + 120, b['y'] + 20, steps=6)
                s.mouse.move(b['x'] + 180, b['y'] + b['height'] - 20, steps=6)
                s.mouse.up()
            haken = s.locator('main input[type=checkbox]:visible:not(:checked)')
            if haken.count() and s.locator('button.haupt').inner_text().strip().startswith('Verschlüsselt'):
                haken.first.check()
            vorher = s.locator('main').inner_text()
            s.locator('button.haupt').last.click()
            s.wait_for_timeout(120)
            if s.locator('main').inner_text() == vorher or s.locator('.fehler:visible').count():      # Pflichtfrage: erste Antwort
                s.evaluate("""[...new Set([...document.querySelectorAll('main .option')].filter(o => o.getClientRects().length).map(o => o.parentNode))]
                    .forEach(g => { const l = [...g.children].filter(o => o.matches('.option')); l[l.length - 1].click(); })""")
        self.fail('Fragebogen nicht fertig: ' + s.locator('main').inner_text()[:600] + str(geschrieben))

    def test_ganzer_weg(self):
        pc = self.einrichten()
        # Neue Patientin am Handy
        s = self.handy()
        self.warten(lambda: (s.goto(self.ort['url'] + '/praxis/'), s.locator('.ph-n-kachel').count())[1], 'die Kachel kommt von selbst auf die Homepage')
        s.locator('.ph-af-knopf').click()
        neu = s.locator('.ph-n-kachel')
        expect(neu).to_be_enabled()
        expect(neu).to_contain_text('Ich bin neu in der Praxis')
        expect(neu).to_contain_text('Termin zur Erstvorstellung')
        self.assertEqual(s.locator('.ph-a-kachel').count(), 0, 'nur für neue Patienten: „Termin buchen“ entfällt')
        self.passt(s)
        self.bild(s, 'handy-1-kacheln')
        neu.click()
        t = s.locator('.ph-arten')
        expect(t.locator('.ph-t-titel')).to_have_text('Erstvorstellung')
        self.bild(s, 'handy-2-zeit')
        t.get_by_role('button', name='Diesen nehmen').click()
        for feld, wert in (('vorname', 'Nina'), ('nachname', 'Neumann'), ('handy', '0171 5550101')):
            t.locator(f'[name={feld}]').fill(wert)
        t.locator('[name=tag]').press_sequentially('05')
        s.keyboard.type('03')
        s.keyboard.type('1988')
        t.locator('[name=einwilligung]').check()
        self.passt(s)
        self.bild(s, 'handy-3-fuer-wen')
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Kommt per SMS noch ein Fragebogen', timeout=30000)
        self.bild(s, 'handy-4-gebucht')
        self.warten(lambda: self.termine() == ['gebucht'], 'der Termin steht im Kalender')
        a = self.sms()
        self.assertEqual(a['an'], '+491715550101')
        self.assertRegex(a['text'], r'^Guten Tag, Ihr Termin ist am ')
        # Fragebogen: eigene SMS, sie nennt weder Namen noch Anlass
        self.warten(lambda: list(pathlib.Path(self.tmp, 'austausch/fragebogen_kalender/auftraege').glob('*.json')), 'Auftrag an das Modul Fragebogen')
        d = self.takt()
        self.assertEqual([d['geschickt'], len(d['sms']), d['sms'][0]['an']], [1, 1, '+491715550101'], d)
        self.assertNotRegex(d['sms'][0]['text'], 'Neumann|Nina|Aufnahme|Erstvorstellung|1988')
        s.goto(re.search(r'http\S+', d['sms'][0]['text'])[0])
        s.locator('input[type=date]').first.wait_for()
        self.bild(s, 'handy-5-fragebogen')
        self.ausfuellen(s)
        self.bild(s, 'handy-6-fragebogen-fertig')
        d = self.takt()
        self.assertEqual([d['neu'], d['einladungen'][0]['status'], d['einladungen'][0]['geb_ok']], [1, 'ausgefuellt', -1], 'wartet auf das Team: ' + str(d))
        # Antworten am Termin, am PC
        tag, nr = self.daten('SELECT tag, id FROM termine WHERE quelle = "homepage"'.replace('"', "'"))[0]
        self.warten(lambda: (pc.goto(f'{self.url}/kalender/?tag={tag}&id={nr}'), self.daten('SELECT stand FROM terminboegen') == [('da',)])[1], 'die Antworten sind im Kalender')
        pc.goto(f'{self.url}/kalender/?tag={tag}&id={nr}')
        z = pc.locator(f'#t{nr}')
        expect(z).to_contain_text('Neumann, Nina')
        expect(z).to_contain_text('Neuer Patient, bitte in T2med anlegen')
        z.locator('.kal-bogen-da summary').click()
        expect(z.locator('.kal-bogen-da')).to_contain_text('Pollen seit der Kindheit')
        self.assertIn('/fragebogen/?id=', z.get_by_role('link', name='Im Fragebogen öffnen').get_attribute('href'))
        self.assertNotIn('Bitte klären', pc.locator('main').inner_text())
        self.passt(pc)
        self.bild(pc, 'pc-termin-mit-antworten')
        # Inzwischen angelegt und eingelesen: ein Klick ordnet zu
        code = ('require "core/php/Verzeichnis.php"; $v = "Praxisherz\\Core\\Verzeichnis"; $v::$ordner = $argv[1] . "/patienten";'
            '$v::speichern(0, ["nummer" => "4811", "vorname" => "Nina", "nachname" => "Neumann", "geburt" => "05.03.1988"], "patient");')
        subprocess.run(['php', '-r', code, self.tmp], cwd=ROOT, env=self.env, check=True, **STILL)
        pc.reload()
        expect(z).to_contain_text('Laut Verzeichnis schon Patient, Nr. 4811')
        self.bild(pc, 'pc-termin-zuordnen')
        z.get_by_role('button', name='Zuordnen').click()
        expect(pc.locator('main')).to_contain_text('Patient zugeordnet.')
        self.assertEqual(self.takt()['einladungen'][0]['nummer'], '4811', 'auch am Fragebogen')
        # Im Modul Fragebogen wartet er unter „Ohne Patient“; erst dort geht er mit einem Klick zum Patienten
        pc.goto(self.ort_von(z))
        expect(pc.locator('main')).to_contain_text('Bis Sie zuordnen, geht nichts in die Akte, ins Verzeichnis oder an die Kasse.')
        expect(pc.locator('.fb-treffer')).to_contain_text('Nr. 4811')
        self.passt(pc)
        self.bild(pc, 'pc-fragebogen-zuordnen')
        pc.locator('.fb-treffer button.primary').click()
        expect(pc.locator('main')).to_contain_text('4811')
        self.assertEqual(self.takt()['einladungen'][0]['geb_ok'], 1)
        self.assertEqual(self.fehler, [])
        self.assertEqual(pc.fehler, [])

    def ort_von(self, z):
        z.locator('.kal-bogen-da summary').click()
        return self.url + z.get_by_role('link', name='Im Fragebogen öffnen').get_attribute('href')

    @staticmethod
    def quartal(d):
        return d.year, (d.month - 1) // 3

    @staticmethod
    def datum(text):
        """„Freitag, 1. Januar“ steht ohne Jahr da: der nächste solche Tag."""
        tag, monat = re.search(r'(\d+)\. (\w+)', text).groups()
        monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember']
        heute = datetime.date.today()
        d = datetime.date(heute.year, monate.index(monat) + 1, int(tag))
        return d if d >= heute else d.replace(year=heute.year + 1)

    def test_fragen_vorab(self):
        """Zweitbesuch erst später, eine Terminart nur für privat Versicherte: Die Homepage fragt kurz und zeigt danach nur Passendes."""
        leer = '"besuch" => "", "zweit" => "", "zweit_wen" => ""'
        spaeter = leer.replace('"zweit" => ""', '"zweit" => "tage", "zweit_tage" => "5"')
        self.php(vorlage.KOPF + '$n = "PraxisherzKalender\\\\"; foreach ([["Vorsorge", "10-10:40", [' + spaeter + ']],'
            '["Reiseberatung", "10:40-11:20", ["versicherung" => ["privat"], ' + leer + ']],'
            '["Erstvorstellung", "11:20-12", ["neu" => "1", ' + leer + ']]] as [$name, $wann, $regeln]) {'
            '$a = ($n . "Terminarten")::speichern($k, "", ["name" => $name, "dauer" => "10"]);'
            '($n . "Terminarten")::zeitenSpeichern($k, $a, array_fill_keys(["mo", "di", "mi", "do", "fr", "sa", "so"], $wann)); ($n . "Regeln")::speichern($a, $regeln); }')
        pc = self.seite(1440, 1000)
        for name in ('Vorsorge', 'Reiseberatung', 'Erstvorstellung'):
            pc.goto(self.url + '/kalender/einstellungen#terminarten')
            zeile = pc.locator('.kal-artliste > li', has_text=name)
            zeile.get_by_role('button', name='auf der Homepage einschalten').click()
            if name == 'Vorsorge':
                # Was fehlt, steht einmal da: gelb an der Zeile, nicht noch einmal rot darüber
                expect(zeile.locator('.kal-hinweis')).to_contain_text('in T2med gesperrt?')
                self.assertEqual(pc.locator('main .error:visible').count(), 0)
                self.assertEqual(pc.locator('main').inner_text().count('Sind diese Zeiten in T2med gesperrt?'), 1)
                self.assertNotIn('Ihre Eingaben', pc.locator('main').inner_text())
            if pc.get_by_role('button', name='Ja, sind gesperrt: einschalten').count():
                pc.get_by_role('button', name='Ja, sind gesperrt: einschalten').click()
            expect(zeile).to_contain_text('für alle')
        s = self.handy()

        def da():
            s.goto(self.ort['url'] + '/praxis/')
            return s.locator('.ph-n-kachel').count() and 'Reiseberatung' in (s.locator('.ph-a-kachel small').get_attribute('data-namen') or '')

        self.warten(da, 'alle drei da')
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-a-kachel')).to_be_enabled()
        self.assertNotIn('Erstvorstellung', s.locator('.ph-a-kachel small').inner_text())
        self.bild(s, 'handy-7-alle-kacheln')
        s.locator('.ph-a-kachel').click()
        t = s.locator('.ph-arten')
        expect(t.locator('.ph-t-schritt')).to_have_text('Kurz vorab')
        self.assertEqual(t.locator('.ph-q-frage').all_inner_texts()[0], 'Wie sind Sie versichert?')
        self.assertRegex(t.locator('.ph-q-frage').nth(1).inner_text(), r'^Waren Sie in diesem Quartal \(seit 1\. (Januar|April|Juli|Oktober)\) schon bei uns\?$')
        self.passt(s)
        self.bild(s, 'handy-8-fragen')
        t.get_by_role('button', name='gesetzlich').click()
        t.get_by_role('button', name='Ja', exact=True).click()
        heute = datetime.date.today()
        # Reiseberatung und Erstvorstellung fallen weg, die Vorsorge gibt es erst in fünf Tagen: Nur eine bleibt, es geht gleich zur Zeit
        expect(t.locator('.ph-t-titel')).to_have_text('Vorsorge')
        spaeter = t.locator('.ph-t-tag').first.inner_text()
        t.locator('.ph-t-zurueck').click()
        expect(t.get_by_role('button', name='gesetzlich')).to_have_attribute('aria-pressed', 'true')
        t.get_by_role('button', name='Nein', exact=True).click()
        self.assertEqual([x.split('\n')[0] for x in t.locator('.ph-a-art').all_inner_texts()], ['Vorsorge', 'Erstvorstellung'])
        expect(t.locator('.ph-a-art').last).to_contain_text('für neue Patienten')
        self.bild(s, 'handy-9-auswahl')
        t.locator('.ph-a-art').first.click()
        erster, zweiter = self.datum(t.locator('.ph-t-tag').first.inner_text()), self.datum(spaeter)
        if self.quartal(zweiter) == self.quartal(heute):
            self.assertGreaterEqual((zweiter - heute).days, 5, 'der zweite Besuch erst in fünf Tagen')
            self.assertLess(erster, zweiter, 'der erste Besuch geht früher')
        else:           # kurz vor dem Quartalsende: Im neuen Quartal ist es wieder ein erster Besuch, dort gilt der Abstand nicht
            self.assertLessEqual(erster, zweiter)
            self.assertIn((zweiter.day, zweiter.month % 3), [(1, 1), (2, 1)], 'gleich am Anfang des neuen Quartals (Vorlauf 24 Stunden)')
        t.locator('.ph-t-zurueck').click()
        t.locator('.ph-t-zurueck').click()
        t.get_by_role('button', name='privat oder Selbstzahler').click()
        self.assertEqual(t.locator('.ph-a-art').count(), 3)
        t.locator('.ph-t-zurueck').click()
        # Akut ist immer ausgenommen
        t.get_by_role('button', name='Bei akuten Beschwerden').click()
        expect(s.locator('.ph-termin:not(.ph-arten) .ph-t-titel')).to_be_visible()
        # Direktlink für neue Patienten: ohne Fragen
        s.goto(self.ort['url'] + '/praxis/?anfrage=neu')
        expect(t.locator('.ph-t-titel')).to_have_text('Erstvorstellung')
        self.assertNotIn('anfrage=', s.url)
        t.locator('.ph-t-zurueck').click()
        expect(s.locator('.ph-n-kachel')).to_be_focused()
        # Einstellungen je Terminart, am PC und am Handy; Team: Filter
        art = self.daten("SELECT kennung FROM terminarten WHERE name = 'Vorsorge'")[0][0]
        for breite, name in ((1440, 'pc'), (390, 'handy')):
            p = self.seite(breite, 1000 if breite > 400 else 844)
            p.goto(f'{self.url}/kalender/einstellungen?art={art}&mehr=patienten#patienten')
            expect(p.locator('.kal-besuch')).to_contain_text('Zweitbesuch')
            self.passt(p)
            ragt = "e => [...e.querySelectorAll('select')].filter(x => x.getBoundingClientRect().right > e.getBoundingClientRect().right + 1).length"
            self.assertEqual(p.locator('.kal-besuch').evaluate(ragt), 0, 'Felder bleiben in der Karte')
            p.locator('.kal-besuch').scroll_into_view_if_needed()
            self.bild(p, f'{name}-einstellungen-patienten')
            p.goto(self.url + '/kalender/einstellungen#terminarten')
            self.passt(p)
            p.locator('.kal-artliste').scroll_into_view_if_needed()
            self.bild(p, f'{name}-einstellungen-liste')
            p.goto(f'{self.url}/kalender/vergeben?art={art}')
            p.locator('.kal-filter label', has_text='Gesetzlich').click()
            expect(p.locator('.kal-arten a', has_text='Reiseberatung')).to_be_hidden()
            p.locator('.kal-filter label', has_text='jede Versicherung').click()
            expect(p.locator('.kal-arten a', has_text='Reiseberatung')).to_be_visible()
            self.passt(p)
            self.bild(p, f'{name}-vergeben-filter')
            self.assertEqual(p.fehler, [])
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
