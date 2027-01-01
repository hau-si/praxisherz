"""Zugangsdaten für T2med verschlüsselt (core/lib/praxisherz/t2med_geheim.py): Ablage, Umstellung, unlesbarer Speicher, Sicherung und Export.
Nur erfundene Werte; systemd-creds ist nachgebaut, ein Test nimmt das echte Programm, wenn es sich hier benutzen lässt."""
import contextlib
import json
import os
import shutil
import sys
import threading
import time
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_sicherung as ts  # noqa: E402
import test_t2med_geraet as tg  # noqa: E402

FAKE = str(Path(__file__).resolve().parent / 'fake_systemd_creds.py')
WERTE = {'t2med.api_key': 'api-erfunden-1', 't2med_geraet.client_secret': 'secret-erfunden-1', 't2med_geraet.refresh_token': 'refresh-erfunden-1'}
KLARTEXT = {'t2med': {'base_url': 'https://t2med.example.org:16567/fhir', 'launch_urls': [], 'pin': False, 'ca_pem': '', 'api_key': WERTE['t2med.api_key']},
            't2med_geraet': {'client_id': 'praxisherz-test', 'client_secret': WERTE['t2med_geraet.client_secret'], 'auth_url': '',
                             'refresh_token': WERTE['t2med_geraet.refresh_token'], 'verbunden_seit': 1, 'zugang_bis': 4102444800}}


@contextlib.contextmanager
def anderer_server():
    from praxisherz import t2med_geheim
    t2med_geheim._bekannt.clear()                        # dort läuft auch ein anderer Prozess
    with mock.patch.dict(os.environ, {'FAKE_CREDS_SCHLUESSEL': 'server-2'}):
        yield
    t2med_geheim._bekannt.clear()


def ohne_speicher():
    return mock.patch.dict(os.environ, {'FAKE_CREDS_AUS': '1'})


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class Ablage(tg.ta.Umgebung):
    registry = tg.ta.Verbindungen.registry
    request = tg.ta.Verbindungen.request

    def setUp(self):
        super().setUp()
        self.registry(extra_connections=[{'id': 't2med', 'purpose': 'Test', 'required': True}])
        self.etc = self.t / 'etc'
        self.etc.mkdir(exist_ok=True)
        self.gh = self.vb.t2med_geheim
        self.gh._bekannt.clear()

    def alt(self):
        """Stand einer früheren Fassung: alles im Klartext, Zugangstoken noch gültig."""
        (self.etc / 'konfiguration.json').write_text(json.dumps(KLARTEXT | {'t2med_zugang': {'zeit': {'gdt': False, 'aufruf': True}}}))
        (self.etc / 't2med-zugang.json').write_text(json.dumps({'token': 'zugang-erfunden', 'bis': 4102444800}))
        self.vb.view(self.vb.load())

    def platte(self):
        return ''.join((self.etc / n).read_text() for n in ('konfiguration.json', self.gh.DATEI) if (self.etc / n).exists())

    def status(self):
        return json.loads((self.t / 'state-verb/status.json').read_text())

    def assertVerschluesselt(self):
        for w in WERTE.values():
            self.assertNotIn(w, self.platte())

    def werte(self):
        c = self.vb.load()
        return {n: t[0][t[1]] for n in WERTE if (t := self.gh._teil(c, n))[0]}

    def test_umstellung_beim_ersten_lauf(self):
        self.alt()
        with mock.patch.object(self.vb.t2med_geraet, '_post', side_effect=AssertionError('kein Netzverkehr nötig')):
            self.vb.geraet_lauf()
        self.assertVerschluesselt()
        self.assertEqual(self.werte(), WERTE, 'ohne neue Anmeldung weiter benutzbar')
        for n in ('konfiguration.json', self.gh.DATEI):
            self.assertEqual((self.etc / n).stat().st_mode & 0o777, 0o600)
        s = self.status()
        self.assertEqual(s['t2med_speicher'], {'verschlossen': [], 'klartext': []})
        self.assertTrue(s['t2med']['api_key_gesetzt'] and s['t2med_geraet']['verbunden'] and s['t2med_geraet']['secret_gesetzt'])
        for w in WERTE.values():
            self.assertNotIn(w, json.dumps(s))
        # Speichern anderer Einstellungen lässt die Geheimnisse stehen, Unverändertes wird nicht neu verschlüsselt
        vorher = (self.etc / self.gh.DATEI).read_text()
        self.request({'action': 't2med', 'daten': {'base_url': KLARTEXT['t2med']['base_url'], 'api_key': ''}})
        self.assertEqual((self.etc / self.gh.DATEI).read_text(), vorher)
        self.assertEqual(json.loads((self.etc / 'module/zeit.json').read_text())['t2med']['api_key'], WERTE['t2med.api_key'], 'das Modul bekommt seine Kopie')
        # Entfernen löscht auch das Chiffrat
        self.request({'action': 't2med', 'daten': {'base_url': KLARTEXT['t2med']['base_url'], 'api_key_entfernen': True}})
        self.request({'action': 't2med-geraet-trennen'})
        self.assertEqual(list(json.loads((self.etc / self.gh.DATEI).read_text())), ['t2med_geraet.client_secret'])
        self.request({'action': 't2med-geraet', 'loeschen': True})
        self.assertFalse((self.etc / self.gh.DATEI).exists())

    def test_speicher_nicht_benutzbar(self):
        self.alt()
        with ohne_speicher():
            self.vb.geraet_lauf()
            self.assertEqual(self.werte(), WERTE, 'nichts verloren')
            self.assertEqual(self.status()['t2med_speicher']['klartext'], list(WERTE))
        self.vb.geraet_lauf()                            # wieder da: von selbst nachgeholt
        self.assertVerschluesselt()
        self.assertEqual(self.status()['t2med_speicher'], {'verschlossen': [], 'klartext': []})

    def test_nicht_zu_entschluesseln(self):
        self.alt()
        self.vb.geraet_lauf()
        self.request({'action': 'verteilen'})
        with anderer_server():
            self.vb.geraet_lauf()
            s = self.status()
            self.assertEqual(s['t2med_speicher']['verschlossen'], sorted(WERTE))
            self.assertFalse(s['t2med_geraet']['verbunden'])
            self.assertEqual(json.loads((self.etc / 'module/zeit.json').read_text())['t2med']['api_key'], WERTE['t2med.api_key'], 'Module arbeiten weiter')
            self.request({'action': 'verteilen'})
            self.request({'action': 'grenzen', 'daten': {}})
            self.assertEqual(sorted(json.loads((self.etc / self.gh.DATEI).read_text())), sorted(WERTE), 'Speichern verwirft nichts')
        with ohne_speicher():
            self.vb.save(self.vb.load())
        self.vb.geraet_lauf()                            # war nur vorübergehend: alles wieder da
        self.assertEqual(self.werte(), WERTE)
        self.assertEqual(self.status()['t2med_speicher']['verschlossen'], [])
        with anderer_server():                           # neu eintragen ersetzt nur das Eingetragene
            self.request({'action': 't2med', 'daten': {'base_url': KLARTEXT['t2med']['base_url'], 'api_key': 'api-erfunden-2'}})
            self.assertEqual(self.status()['t2med_speicher']['verschlossen'], ['t2med_geraet.client_secret', 't2med_geraet.refresh_token'])
            self.request({'action': 't2med-geraet', 'daten': {'client_id': 'praxisherz-test', 'client_secret': 'secret-erfunden-2'}})
            self.assertEqual(self.status()['t2med_speicher']['verschlossen'], [])
            self.assertEqual(self.werte(), {'t2med.api_key': 'api-erfunden-2', 't2med_geraet.client_secret': 'secret-erfunden-2'})
            self.assertNotIn('erfunden-2', self.platte())
        # Entfernen geht auch, wenn es nicht lesbar ist
        self.request({'action': 't2med-geraet', 'daten': {'client_id': 'praxisherz-test', 'client_secret_entfernen': True}})
        self.assertNotIn('t2med_geraet.client_secret', (self.etc / self.gh.DATEI).read_text())

    def test_speichern_bricht_ab(self):
        """Der Schlüsselspeicher fällt aus und die Platte läuft voll, bevor die neue Konfiguration steht: Das alte Chiffrat ist noch da."""
        self.alt()
        self.vb.geraet_lauf()
        c = self.vb.load()
        c['t2med_geraet']['refresh_token'] = 'refresh-erfunden-2'
        schreiben = self.gh._schreiben

        def voll(datei, *a, **kw):
            if datei.name == 'konfiguration.json':
                raise OSError(28, 'Platte voll')
            schreiben(datei, *a, **kw)
        with ohne_speicher(), mock.patch.object(self.gh, '_schreiben', voll), mock.patch.object(self.vb, '_write', voll), self.assertRaises(OSError):
            self.vb.save(c)
        self.assertEqual(self.werte(), WERTE)
        with ohne_speicher():
            self.vb.save(c)
        self.assertEqual(self.werte()['t2med_geraet.refresh_token'], 'refresh-erfunden-2', 'der neue Wert gilt, nicht das alte Chiffrat')
        self.vb.geraet_lauf()
        self.assertNotIn('erfunden', self.platte())
        self.assertEqual(self.werte()['t2med_geraet.refresh_token'], 'refresh-erfunden-2')

    def test_lesefehler_ueberschreibt_nichts(self):
        self.alt()
        self.vb.geraet_lauf()
        vorher = (self.etc / self.gh.DATEI).read_text()
        lesen = Path.read_text

        def stoerung(p, *a, **kw):
            if p.name == self.gh.DATEI:
                raise OSError(5, 'E/A-Fehler')
            return lesen(p, *a, **kw)
        with mock.patch.object(Path, 'read_text', stoerung):
            with self.assertRaises(OSError):
                self.vb.save(self.vb.load())
            self.assertFalse(self.gh.uebergeben(self.etc, 'gibtsnicht', {self.t / 'kopie': 'x'}), 'die Sicherung läuft weiter und sagt es')
        self.assertEqual((self.etc / self.gh.DATEI).read_text(), vorher)
        self.assertEqual(self.werte(), WERTE)

    def test_nur_das_secret_fehlt(self):
        """Ohne lesbares Client-Secret T2med gar nicht fragen: Es lehnte ab, und der gute Refresh-Token wäre weg."""
        self.alt()
        self.vb.geraet_lauf()
        gut = self.gh._entschluesseln

        def teils(name, chiffrat):
            if name == 't2med_geraet.client_secret':
                raise self.gh.Fehler
            return gut(name, chiffrat)
        (self.etc / 't2med-zugang.json').unlink()        # Zugangstoken wäre zu erneuern
        self.gh._bekannt.clear()
        with mock.patch.object(self.gh, '_entschluesseln', teils), mock.patch.object(self.vb.t2med_geraet, '_post', side_effect=AssertionError('T2med gefragt')):
            self.vb.geraet_lauf()
            self.assertEqual(self.status()['t2med_speicher']['verschlossen'], ['t2med_geraet.client_secret'])
        self.gh._bekannt.clear()
        self.assertEqual(self.werte(), WERTE)

    def test_vertauscht_oder_veraendert(self):
        self.alt()
        self.vb.geraet_lauf()
        d = json.loads((self.etc / self.gh.DATEI).read_text())
        d['t2med.api_key'], d['t2med_geraet.client_secret'] = d['t2med_geraet.client_secret'], 'kaputt'
        (self.etc / self.gh.DATEI).write_text(json.dumps(d))
        self.assertEqual(self.werte(), {**WERTE, 't2med.api_key': '', 't2med_geraet.client_secret': ''})

    def test_echtes_programm(self):
        """Mit dem echten systemd-creds und einem eigenen Schlüssel im Testordner."""
        echt = shutil.which('systemd-creds')
        if not echt or os.geteuid() != 0:
            self.skipTest('nur als root mit systemd-creds')
        with mock.patch.dict(os.environ, {'PRAXISHERZ_SYSTEMD_CREDS': echt, 'SYSTEMD_CREDENTIAL_SECRET': str(self.t / 'schluessel-des-servers')}):
            try:
                chiffrat = self.gh._verschluesseln('t2med.api_key', 'Grüße: /+=')
            except self.gh.Fehler:
                self.skipTest('systemd-creds hier nicht benutzbar')
            self.assertEqual(self.gh._entschluesseln('t2med.api_key', chiffrat), 'Grüße: /+=')
            with self.assertRaises(self.gh.Fehler):
                self.gh._entschluesseln('t2med_geraet.client_secret', chiffrat)
            self.alt()
            self.vb.geraet_lauf()
            self.assertVerschluesselt()
            self.assertEqual(self.werte(), WERTE)


class Sicherung(ts.Umgebung):
    EXPORT = 'Ein-sehr-langes-Export-Passwort'

    def setUp(self):
        super().setUp()
        p = mock.patch.dict(os.environ, {'PRAXISHERZ_SYSTEMD_CREDS': FAKE})
        p.start()
        self.addCleanup(p.stop)
        self.gh = self.s.t2med_geheim
        self.gh._bekannt.clear()
        self.etc = self.t / 'etc/praxisherz/verbindungen'
        (self.etc / 'module').mkdir(parents=True)
        (self.etc / 'zugang').mkdir()
        (self.etc / 'module/kasse.json').write_text(json.dumps({'t2med': KLARTEXT['t2med']}))
        for n in ('t2med-zugang.json', 'zugang/kasse.json'):
            (self.etc / n).write_text('{"token": "zugang-erfunden", "bis": 1}')
        self.setzen(KLARTEXT)

    def setzen(self, config):
        (self.etc / 'konfiguration.json').write_text(json.dumps(config))
        self.gh.umstellen(self.etc)

    def werte(self):
        c = self.gh.geoeffnet(self.etc)
        return {n: t[0][t[1]] for n in WERTE if (t := self.gh._teil(c, n))[0]}

    def leeren(self):
        """Neuer Server: nichts mehr da außer der Sicherung."""
        shutil.rmtree(self.t / 'etc/praxisherz')
        (self.t / 'etc/praxisherz').mkdir()
        shutil.rmtree(self.t / 'data')
        (self.t / 'data/core').mkdir(parents=True)

    def zurueck(self, pw, ziel=None):
        return self.s.full_restore(ziel or {'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)

    def test_sicherung_und_anderer_server(self):
        self.ready()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        (self.t / 'etc/praxisherz/sicherung/passwort-online').write_text('erfunden-online-passwort-1\n')
        self.assertEqual(self.s.backup()['hinweise'], [])
        self.s.set_status()
        alles = [p for p in self.restore_all().rglob('*') if p.is_file()]
        inhalt = b'\n'.join(p.read_bytes() for p in alles)
        for w in (*WERTE.values(), 'zugang-erfunden'):
            self.assertNotIn(w.encode(), inhalt, 'steht im Klartext in der Sicherung')
        namen = {p.name for p in alles}
        self.assertIn('t2med.kse', namen)
        self.assertNotIn('t2med-online.kse', namen, 'das Passwort dafür steht in dieser Sicherung')
        self.leeren()
        with anderer_server():
            self.zurueck(pw)
            self.assertEqual(self.werte(), WERTE, 'keine neue Anmeldung nötig')
            for w in WERTE.values():
                self.assertNotIn(w, ''.join(p.read_text() for p in self.etc.glob('*.json')))
            self.assertEqual(self.s.nacharbeit()['offen'], [])
        self.assertFalse([p for p in self.t.rglob('*') if p.name.endswith('.klar')])

    def test_online_sicherung_nimmt_die_andere_kopie(self):
        gesehen = {}

        class Ziel:
            def __init__(self, z):
                pass

            def __enter__(self):
                return self

            def __exit__(self, *a):
                return False

            def entsperren(self):
                pass

            def ok(self, *a, **kw):
                if a[0] == 'backup':
                    gesehen['aus'] = Path(a[a.index('--exclude-file') + 1]).read_text().split()
                return '{}'
        self.ready()
        (self.t / 'etc/praxisherz/sicherung/passwort-online').write_text('erfunden-online-passwort-1\n')
        pfade, aus, _ = self.s.prepare()
        with mock.patch.object(self.s, 'Repo', Ziel):
            self.s._online_backup({'online': {'art': 's3'}}, pfade, aus, [])
        kurz = {Path(p).name for p in gesehen['aus']}
        self.assertTrue({'t2med.kse', 'passwort-online'} <= kurz and not kurz & {'t2med-online.kse', 'passwort'}, kurz)
        self.assertTrue((self.t / 'data/sicherung/stand/system/t2med-online.kse').is_file())

    def test_zurueckspielen_ohne_kopie(self):
        """Ließ sich beim Sichern nichts beilegen: Die Sicherung sagt es, und nach dem Umzug steht da, dass neu anzumelden ist. Das Chiffrat bleibt."""
        self.ready()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        with ohne_speicher():
            self.assertIn('neu einzutragen', ' '.join(self.s.backup()['hinweise']))
        self.leeren()
        with anderer_server():
            self.zurueck(pw)
            self.assertEqual(set(self.werte().values()), {''})
            self.assertIn('neu anmelden', ' '.join(self.s.nacharbeit()['offen']))
        self.assertEqual(self.werte(), WERTE)

    def test_einlesen_wartet_auf_den_laufenden_dienst(self):
        self.s.export_settings(self.EXPORT, with_users=False)
        datei = self.t / 'data/sicherung/export' / self.status()['export']['datei']
        lauf = threading.Thread(target=self.s.import_settings, args=(datei, self.EXPORT, True))
        with self.gh.sperre(self.etc):
            lauf.start()
            lauf.join(1.5)
            self.assertTrue(lauf.is_alive(), 'wartet')
        lauf.join(30)
        self.assertFalse(lauf.is_alive())
        self.assertEqual(self.werte(), WERTE)

    def test_sicherung_einer_frueheren_fassung(self):
        (self.etc / self.gh.DATEI).unlink()
        (self.etc / 'konfiguration.json').write_text(json.dumps(KLARTEXT))      # so lag es in früheren Sicherungen
        self.gh.uebernehmen(self.etc, self.s.TRESOR, self.t / 'gibtsnicht.kse', 'erfunden-passwort-1')
        self.assertNotIn('erfunden', (self.etc / 'konfiguration.json').read_text())
        self.assertEqual(self.werte(), WERTE)

    def test_export_und_einlesen(self):
        (self.etc / 'fristen.json').write_text('{}')
        self.s.export_settings(self.EXPORT, with_users=False)
        datei = self.t / 'data/sicherung/export' / self.status()['export']['datei']
        ansicht = self.t / 'ansicht'
        namen = {Path(n).name for n in self.s.import_settings(datei, self.EXPORT, False, ansicht)}
        self.assertIn('konfiguration.json', namen)
        self.assertFalse(namen & {self.gh.DATEI, 't2med-zugang.json'})
        self.assertFalse(list(ansicht.rglob('zugang/*')))
        self.assertEqual((ansicht / str(self.etc / 'konfiguration.json').lstrip('/')).stat().st_mode & 0o777, 0o600)
        self.setzen({**KLARTEXT, 't2med': {**KLARTEXT['t2med'], 'api_key': 'api-erfunden-9'}})
        with anderer_server():
            self.assertFalse(self.s.fristen_ruhen())
            self.s.import_settings(datei, self.EXPORT, True)
            self.assertTrue(self.s.fristen_ruhen(), 'Löschfristen ruhen nach dem Einspielen, bis ein Admin bestätigt')
            self.assertEqual(self.werte(), WERTE)
            for w in WERTE.values():
                self.assertNotIn(w, (self.etc / 'konfiguration.json').read_text() + (self.etc / self.gh.DATEI).read_text())


class Abstand(tg.Geraet):
    """Knopf „Prüfen“ hält den von T2med vorgegebenen Abstand ein, auch nach einem Netzfehler."""
    test_ablauf_anmelden_erneuern_trennen = test_fehlerfaelle = test_adressen_und_ohne_einrichtung = None

    def test_abstand(self):
        self.einrichten()
        A = tg.Anmeldeserver
        A.plan = [(200, {'device_code': 'geraete-code-0009', 'user_code': 'ABCD-EFGH', 'verification_uri': 'https://t2med.example.org:16596/geraet', 'interval': 30})]
        self.request({'action': 't2med-geraet-starten'})
        s = self.request({'action': 't2med-geraet-pruefen'})
        self.assertTrue(s['letzte']['ok'])
        self.assertRegex(s['letzte']['meldung'], r'erst in (30|29|28) Sekunden')
        self.assertEqual(len(A.anfragen), 1, 'nicht gefragt')
        self.assertNotIn('geraete-code-0009', ''.join(p.read_text() for p in (self.t / 'etc').glob('*.json')), 'Gerätecode verschlüsselt')
        self.faellig()
        with mock.patch.object(self.vb.t2med_geraet, '_post', side_effect=self.vb.t2med_geraet.Fehler('nicht erreichbar')):
            self.assertFalse(self.request({'action': 't2med-geraet-pruefen'})['letzte']['ok'])
        self.assertIn('erst in', self.request({'action': 't2med-geraet-pruefen'})['letzte']['meldung'])
        self.assertEqual(len(A.anfragen), 1)
        self.faellig()
        A.plan = [(400, {'error': 'authorization_pending'})]
        self.assertIn('Noch nicht bestätigt', self.request({'action': 't2med-geraet-pruefen'})['letzte']['meldung'])
        self.assertIn('erst in', self.request({'action': 't2med-geraet-pruefen'})['letzte']['meldung'])
        c = self.vb.load()
        c['t2med_geraet']['vorgang']['bis'] = int(time.time()) - 1
        self.vb.save(c)
        self.assertIn('abgelaufen', self.request({'action': 't2med-geraet-pruefen'})['letzte']['meldung'])


if __name__ == '__main__':
    import unittest
    unittest.main()
