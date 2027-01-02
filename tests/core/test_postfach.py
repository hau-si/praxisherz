"""Postfächer der Basis (core/lib/praxisherz/postfach.py): Eingaben prüfen, Verbindung prüfen. Nur erfundene Daten."""
import ast
import sys
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core/lib'))
from praxisherz import postfach  # noqa: E402

MAIL = {'art': 'email', 'adresse': 'Praxis@example.org', 'protokoll': 'imap', 'host': 'IMAP.example.org', 'port': '993', 'sicher': 'tls',
        'nutzer': 'praxis', 'passwort': 'geheim-nur-im-test', 'an': True}
KIM = {'art': 'kim', 'adresse': 'Praxis.Beispiel@kv.dox.kim.telematik', 'fachdienst': 'mail.kv.dox.kim.telematik:995', 'mandant': 'M1',
        'client': 'C1', 'platz': 'A1', 'host': '192.0.2.10', 'port': '995',
       'sicher': 'tls', 'an': True}


def funktionen(datei: Path) -> dict:
    return {f.name: ast.dump(f) for f in ast.parse(datei.read_text()).body if isinstance(f, ast.FunctionDef)}


class Eingaben(unittest.TestCase):
    def fehler(self, d, wort, alt=None):
        with self.assertRaises(postfach.Fehler) as e:
            postfach.setzen(alt, d)
        self.assertIn(wort, str(e.exception))

    def test_mail(self):
        p = postfach.setzen(None, MAIL)
        self.assertEqual((p['host'], p['port'], p['ordner'], p['adresse'], p['name']), ('imap.example.org', 993, 'INBOX', 'praxis@example.org', 'praxis@example.org'))
        self.assertRegex(p['id'], r'^[0-9a-f]{8}$')
        self.assertEqual(postfach.setzen(p, {**MAIL, 'passwort': ''})['passwort'], 'geheim-nur-im-test')
        self.assertNotIn('geheim', repr(postfach.ansicht(p)))
        self.assertTrue(postfach.ansicht(p)['passwort_gesetzt'])
        for mehr, wort in (({'host': 'a b'}, 'Server'), ({'port': '70000'}, 'Port'), ({'protokoll': 'ftp'}, 'Protokoll'), ({'sicher': 'x'},
                'Verschlüsselung'), ({'nutzer': ''}, 'Benutzername'),
                           ({'passwort': ''}, 'Passwort'), ({'passwort': 'a\nb'}, 'Passwort')):
            with self.subTest(wort):
                self.fehler({**MAIL, **mehr}, wort)

    def test_kim(self):
        p = postfach.setzen(None, KIM)
        self.assertEqual((p['protokoll'], p['passwort'], p['smtp_port'], p['adresse']), ('pop3', '', 0, 'praxis.beispiel@kv.dox.kim.telematik'))
        for mehr, wort in (({'adresse': 'praxis@example.org'}, 'kim.telematik'), ({'mandant': 'a#b'}, 'Mandant'), ({'fachdienst': 'mail.kv.dox.kim.telematik'}, 'Port'),
                           ({'fachdienst': '192.0.2.10:1995'}, 'nicht die Adresse des Clientmoduls'), ({'fachdienst': 'kim.example.org:995',
                                   'host': 'kim.example.org'}, postfach.KVDOX_POP3),
                           ({'smtp_port': '465'}, 'Mailserver des KIM-Anbieters für den Versand'), ({'smtp_port': '995',
                                   'smtp_fachdienst': 'smtp.beispiel.kim.telematik:465'}, 'anderer als der POP3-Port')):
            with self.subTest(wort):
                self.fehler({**KIM, **mehr}, wort)
        mit = postfach.setzen(p, {**KIM, 'passwort': 'x', 'smtp_port': '465', 'smtp_fachdienst': 'smtp.beispiel.kim.telematik:465'})
        self.assertEqual((mit['passwort'], mit['smtp_port']), ('x', 465))
        self.assertEqual(postfach.setzen(mit, {**KIM, 'ohne_passwort': True})['passwort'], '')

    def test_zertifikat_nur_fuer_denselben_server(self):
        p = {**postfach.setzen(None, MAIL), 'abdruck': 'ab' * 32}
        self.assertEqual(postfach.setzen(p, MAIL)['abdruck'], 'ab' * 32)
        self.assertEqual(postfach.setzen(p, {**MAIL, 'host': 'mail.example.org'})['abdruck'], '')

    def test_pruefen(self):
        kim = postfach.setzen(None, KIM)
        v = mock.Mock()
        v.stat.return_value = (1, 200)
        with mock.patch.object(postfach, 'verbinden', return_value=v) as verb:
            self.assertEqual(postfach.pruefen(kim), 'Empfangen in Ordnung: 1 Nachricht im Postfach.')
        self.assertEqual(verb.call_args[0][0]['nutzer'], 'praxis.beispiel@kv.dox.kim.telematik#mail.kv.dox.kim.telematik:995#M1#C1#A1')
        v.select.return_value = ('NO', [b'x'])
        with mock.patch.object(postfach, 'verbinden', return_value=v), self.assertRaises(postfach.Fehler):
            postfach.pruefen(postfach.setzen(None, {**MAIL, 'ordner': 'Fehlt'}))

    def test_testnachricht_an_sich_selbst(self):
        """Gegen ein nachgebautes Clientmodul: an die eigene Adresse, mit dem Benutzernamen zum Senden; jede Ablehnung nennt den Grund."""
        import threading
        sys.path.insert(0, str(ROOT / 'modules/dokumente/tests'))
        import test_postabruf as t
        with t.Server(('127.0.0.1', 0), t.Smtp) as server:
            server.box, server.tls = {}, None
            threading.Thread(target=server.serve_forever, daemon=True).start()
            p = postfach.setzen(None, {**KIM, 'host': '127.0.0.1', 'sicher': 'ohne', 'smtp_port': str(server.server_address[1]),
                                       'smtp_fachdienst': 'smtp.beispiel.kim.telematik:465'})
            try:
                self.assertIn('praxis.beispiel@kv.dox.kim.telematik', postfach.testnachricht(p))
                box = server.box
                self.assertEqual((box['zahl'], box['nutzer']), (1, 'praxis.beispiel@kv.dox.kim.telematik#smtp.beispiel.kim.telematik:465#M1#C1#A1'))
                self.assertIn('praxis.beispiel@kv.dox.kim.telematik', box['an'])
                self.assertIn(b'X-KIM-Dienstkennung: KIM-Mail;Default;V1.0', box['nachricht'])
                for art, wort in (('anmeldung', 'Anmeldung zum Senden'), ('empfaenger', 'eigene KIM-Adresse'), ('abbruch', 'brach beim Senden ab')):
                    box['ablehnen'] = art
                    with self.assertRaisesRegex(postfach.Fehler, wort):
                        postfach.testnachricht(p)
            finally:
                server.shutdown()
        with self.assertRaisesRegex(postfach.Fehler, 'nicht erreichbar'):
            postfach.testnachricht(p)
        with self.assertRaisesRegex(postfach.Fehler, 'SMTP-Port'):
            postfach.testnachricht(postfach.setzen(None, KIM))

    def test_verbindung_wie_im_abruf(self):
        """Die Basis prüft genauso, wie das Modul Dokumente abruft (eigene Kopie, weil Module nichts aus core/lib laden)."""
        a, b = funktionen(ROOT / 'core/lib/praxisherz/postfach.py'), funktionen(ROOT / 'modules/dokumente/lib/postabruf.py')
        for name in ('nur_praxisnetz', 'kontext', 'abdruck_von', 'abdruck_pruefen', 'verbinden'):
            self.assertEqual(a[name], b[name], name)


if __name__ == '__main__':
    unittest.main()
