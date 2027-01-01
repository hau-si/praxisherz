"""Suche der Seitenleiste: Die Trefferlogik aus core.js findet mit dem Index aus View.php auch Einstellungen, die man mit eigenen Worten sucht
(Mehrzahl, Umlaute, Stichwörter), z. B. „sichtschutz“ oder „töne“."""
import json
import shutil
import subprocess
import tomllib
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]
# Suchtext → Adresse, die unter den ersten drei Einstellungen stehen muss
FAELLE = {
    'vertretungspatient': '/verwaltung/patienten',
    'hausbesuch dokumentation': '/verwaltung/hausbesuche',
    'nachfassen': '/verwaltung/recall?ansicht=einstellungen#anlaesse',
    'aortenscreening vorschlagen': '/verwaltung/recall#vorschlaege',
    'iphone': '/hilfe/arbeitsplatz#handy',
    'home-bildschirm': '/hilfe/handy',
    'app': '/hilfe/handy',
    'notizzettel': '/verwaltung/patienten',
    'stockwerk': '/verwaltung/patienten',
    'hzv-vertrag': '/verwaltung/patienten',
    'kooperationsvertrag': '/verwaltung/patienten?art=fest',
    'verah': '/verwaltung/benutzer',
    'zusatzbezeichnung palliativmedizin': '/verwaltung/benutzer',
    'näpa': '/verwaltung/benutzer',
    'naepa genehmigung': '/verwaltung/benutzer',
    'geriatrie': '/verwaltung/benutzer',
    'qualifikationen': '/verwaltung/benutzer',
    'ziffern hilfe': '/hilfe/ziffern',
    'wegegeld': '/verwaltung/patienten',
    'wegegeldzone': '/verwaltung/patienten',
    'Entfernung': '/verwaltung/patienten',
    'Luftlinie': '/verwaltung/hausbesuche?ansicht=einstellungen#entfernung',
    'ziffern kopieren': '/verwaltung/hausbesuche?ansicht=ziffern',
    'ziffernvorschlag': '/verwaltung/hausbesuche?ansicht=einstellungen#ziffern-einst',
    'pvs': '/verwaltung/patienten',
    'verrechnungsstelle': '/verwaltung/patienten',
    'patientenübersicht aus t2med': '/verwaltung/t2med?reiter=drittanbieter',
    'notfall': '/hilfe/arbeitsplatz?ansicht=notruf',
    'probealarm': '/hilfe/arbeitsplatz?ansicht=notruf',
    'hilferuf': '/hilfe/arbeitsplatz?ansicht=notruf',
    'sichtschutz': '/verwaltung/sicherheit?bereich=karte',
    'praxislogo': '/verwaltung/praxis#logo',
    'ki-server': '/hilfe/ki-server',
    'grafikkarte': '/hilfe/ki-server',
    'ollama': '/hilfe/ki-server',
    'ki-anbieter': '/verwaltung/verbindungen?v=ki',
    'briefkopf': '/verwaltung/praxis#logo',
    'töne': '/konto#hinweise',
    'toene': '/konto#hinweise',
    'ton aus': '/konto#hinweise',
    'Ton': '/konto#hinweise',
    'passwort ändern': '/konto#k-passwort',
    'rechner sperren': '/verwaltung/sicherheit?bereich=karte',
    'etiketten': '/verwaltung/drucker?bereich=zuordnung',
    'freischaltung': '/verwaltung/verbindungen?v=freischaltung', 'regelpakete laden': '/verwaltung/verbindungen?v=freischaltung',
    'zusatzinhalte': '/verwaltung/verbindungen?v=freischaltung',
    'forum': '/verwaltung/verbindungen?v=freischaltung',
    'zweiter bondrucker': '/hilfe/arbeitsplatz#pc-drucker',
    'drucker je pc': '/hilfe/arbeitsplatz#pc-drucker',
    'papierstau': '/konto#drucken',
    'abmeldung': '/verwaltung/sicherheit?bereich=zugang',
    'lizenzschlüssel': '/verwaltung/lizenz',
    'passkeys': '/konto#k-passkeys',
    'anzahl ausdrucke': '/verwaltung/zeiten?ansicht=aushang',
    'antworttexte': '/verwaltung/texte',
    'textbausteine': '/verwaltung/texte',
    'signatur e-mail': '/verwaltung/texte#signatur',
    'anleitung installation': '/hilfe/installation',
    'synology': '/hilfe/installation',
}
# Alltagsaufgaben: Ziel → Wörter, mit denen das Team danach sucht („!“ davor = gehört auf Platz 1, sonst unter die ersten drei der gezeigten Liste).
ALLTAG = {
    '/kalender/': '!kalender; !termin; !termine; !termine heute; !wer wartet; !wartezimmer; !tagesliste; absagen; akuttermin; terminzettel drucken',
    '/kalender/vergeben': '!termin vergeben',
    '/kalender/ausfall': '!arzt fällt aus', '/kalender/jahr': '!kalender jahr; jahresplaner', '/kalender/warteliste': '!warteliste',
    '/kalender/laborliste': '!laborliste; !blutabnahme liste; blutwerte',
    '/telefon/?bereich=neu': 'anliegen; rezept; !rezept fertig; !arzt fragen',
    '/telefon/?bereich=neu&neu=1': '!anliegen aufschreiben',
    '/telefon/sms': '!sms; !sms schreiben; sms senden',
    '/telefon/': '!telefon; !anliegen; !rezept; rezept bestellt; !überweisung; zurückrufen; anrufen', '/telefon/anrufe#tf-anrufer': '!letzte anrufer; !verpasste anrufe',
    '/dokumente/': '!dokumente; !posteingang; fax angekommen; befund zuordnen; dokument hochladen; !scan; !fax',
    '/dokumente/foto': '!foto; foto machen', '/dokumente/ausgang': '!fax senden; !fax schicken; fax', '/dokumente/merkblaetter': '!merkblatt',
    '/dokumente/?bereich=frist': '!anfrage krankenkasse',
    '/kasse/': '!kasse; !tagesabschluss; !kassieren; bar bezahlen; !karte kassieren; igel verkaufen; !rechnung; rechnung verschicken',
    '/kasse/vorgaenge': '!storno; stornieren; tagesabschluss; kassenabschluss; ältere zahlung',
    '/fragebogen/': '!fragebogen; !fragebogen schicken; anamnesebogen; qr-code fragebogen', '/fragebogen/scores': '!score', '/fragebogen/scores?geri=1': '!barthel',
    '/signatur/': '!unterschreiben; !unterschrift; !signatur; !pad',
    '/verwaltung/patienten?neu=1': '!patient anlegen; !neuer patient', '/verwaltung/patienten': 'handynummer ändern; adresse ändern; !verzeichnis',
    '/verwaltung/hausbesuche?neu=1': '!hausbesuch vormerken', '/verwaltung/hausbesuche?ansicht=ziffern': '!ziffern tour',
    '/verwaltung/recall': '!recall; impfung erinnern', '/auswertung/dmp': '!dmp einladen; !dmp',
    '/sono/': '!ultraschall; !sono', '/personal/': '!einstempeln; !stempeln; !personal', '/personal/urlaub': '!urlaub; !urlaub beantragen; urlaubsantrag',
    '/personal/dienstplan': '!dienstplan', '/personal/dienstplan?ansicht=tausch': '!dienst tauschen', '/personal/urlaub?ansicht=sonst': '!arbeitskleidung; fahrtkosten',
    '/personal/verbandbuch': '!verbandbuch; !nadelstich',
    '/tasks/': '!aufgaben; aufgaben heute', '/tasks/#auftraege': '!nachricht team; neue aufgabe', '/tasks/bestellung': '!material bestellen; !leer melden; !bestellung',
    '/tasks/vorrat': '!vorrat; !lager', '/tasks/geraete': '!gerätebuch',
    '/qm/kuehlschrank': '!kühlschrank; !temperatur', '/qm/fehler?neu=1': 'fehler melden; beschwerde eintragen', '/qm/handbuch': '!handbuch; !hygieneplan',
    '/qm/besprechung': '!teambesprechung', '/qm/brett': '!schwarzes brett; !brett', '/qm/teamecke': '!team-ecke', '/qm/diskussion': '!diskussion; !umfrage',
    '/qm/notfall': '!notfall; !reanimation', '/qm/gefaehrdung': '!gefährdung; !gefährdungsbeurteilung',
    '/qm/fortbildung': '!interne fortbildung; !lektion', '/qm/fortbildung/einarbeitung': '!einarbeitung', '/qm/wunde': '!wunde; !wundbehandlung',
    '/doku/aufgaben': 'aufgaben sprechzimmer',
    '/verwaltung/zeiten': '!öffnungszeiten', '/verwaltung/zeiten?ansicht=aushang': '!praxisaushang', '/verwaltung/zeiten?neu=1': 'praxis geschlossen',
    '/verwaltung/zeiten?ansicht=dienst': '!notdienst; !bereitschaftsdienst', '/verwaltung/zeiten?ansicht=woche': 'öffnungszeiten ändern',
    '/konto#k-passwort': '!passwort ändern', '/hilfe/handy': '!app',
}
# Dafür fehlt der MFA das Recht: Arzt und Admin finden es, die MFA bekommt es nie gezeigt.
NUR_ARZT = {
    '/doku/': '!doku; !diktieren; !gespräch aufnehmen', '/dokumente/vidieren': '!vidieren; !zu vidieren', '/personal/urlaub?ansicht=antraege': '!urlaub genehmigen',
    '/personal/team?ansicht=ausbildung': '!ausbildung', '/personal/team?ansicht=bewerbungen': '!bewerbungen', '/auswertung/': '!auswertung; !abrechnung',
    '/kasse/igel': '!igel anlegen', '/terminzettel/': '!terminzettel', '/qm/fortbildung/stand': 'nachweise fortbildung',
    '/telefon/sprachmenue': 'ansage ändern', '/personal/team?ansicht=zeiten': 'arbeitszeit mitarbeiter', '/fragebogen/bewertung': 'patientenbewertung',
}
NUR_ADMIN = {'/qm/#einstellungen': 'qm einstellen; !vier-augen-prinzip', '/verwaltung/drucker?neu=1#neu': '!drucker hinzufügen', '/verwaltung/drucker': '!drucker',
             '/verwaltung/sicherung': 'datensicherung; !sicherung', '/verwaltung/updates': '!updates', '/verwaltung/benutzer': '!benutzer'}
PHP = r'''require "core/php/bootstrap.php";
$m = new ReflectionMethod(Praxisherz\Core\View::class, "suchIndex"); $m->setAccessible(true);
echo $m->invoke(null, ["admin" => true, "druckwahl" => true, "apps" => [], "appmeta" => []]);'''


@unittest.skipUnless(shutil.which('node') and shutil.which('php'), 'node oder php fehlt')
class Suche(unittest.TestCase):
    def test_einstellungen_mit_eigenen_worten(self):
        index = subprocess.run(['php', '-r', PHP], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        json.loads(index)
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        ende = js.index('  function zeile(titel, ort, href)', start)
        node = js[start:ende] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(FAELLE)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in FAELLE.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“ findet {ziel} nicht vorn: {treffer[q]}')
        self.assertEqual(treffer['Ton'][0], '/konto#hinweise', 'Treffer im Titel stehen vor Treffern in den Stichwörtern')

    def test_auswertung(self):
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/auswertung/" => "Auswertung"], '
                          '"appmeta" => ["/auswertung/" => ["id" => "auswertung", "rechte" => ["ansehen", "patienten"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        faelle = {'NäPa': '/auswertung/zuschlaege', '03040': '/auswertung/zuschlaege?ansicht=voraussetzungen', 'Laborbonus': '/auswertung/zuschlaege',
                  'Vorhaltepauschale': '/auswertung/zuschlaege?ansicht=voraussetzungen', 'Voraussetzungen': '/auswertung/zuschlaege?ansicht=voraussetzungen',
                  'DMP ohne Termin': '/auswertung/dmp', 'DMP einladen': '/auswertung/dmp', 'will kein dmp': '/auswertung/dmp?s=nein',
                  'HZV-Vertretung vergessen': '/auswertung/patienten', 'Vertreterpauschale': '/auswertung/patienten'}
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(faelle)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in faelle.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“: {treffer[q]}')

    def test_zusatzwerte_der_kasse(self):
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/kasse/" => "Kasse"], '
                          '"appmeta" => ["/kasse/" => ["id" => "kasse", "rechte" => ["catalog"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        faelle = {'Laborpakete': '/kasse/zusatzwerte', 'Vitamin D': '/kasse/zusatzwerte', 'PSA': '/kasse/zusatzwerte', 'Blutabnahme': '/kasse/zusatzwerte',
                  'GU plus': '/kasse/zusatzwerte', 'Omega': '/kasse/zusatzwerte', 'Ferritin': '/kasse/zusatzwerte', 'Langzeitzucker': '/kasse/zusatzwerte',
                  'TSH': '/kasse/zusatzwerte',
                  'Beratung Faktor': '/kasse/zusatzwerte#gebuehren'}
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(faelle)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in faelle.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“: {treffer[q]}')

    def test_drucker_je_pc_nur_mit_mehreren_druckern(self):
        """Mit einem Drucker je Aufgabe führt kein Treffer zu Feldern, die es dort nicht gibt."""
        ohne = json.loads(subprocess.run(['php', '-r', PHP.replace('"druckwahl" => true, ', '')], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        ziele = {e[0]: e[1] for e in ohne['einstellungen']}
        self.assertNotIn('/konto#drucken', ziele.values())
        self.assertNotIn('/hilfe/arbeitsplatz#pc-drucker', ziele.values())
        self.assertEqual(ziele['Eigener Drucker für einen PC (Anmeldung, Sprechzimmer)'], '/verwaltung/drucker')

    def test_anliegen_im_telefon(self):
        """Wörter der Anwender für die Schritte am Anliegen und den Stand der Telefonansage."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/telefon/" => "Telefon"], "appmeta" => ["/telefon/" => ["id" => "telefon", "rechte" => ["vorgaenge"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        faelle = {'Karte fehlt': '/telefon/?bereich=neu', 'nicht erreicht': '/telefon/?bereich=neu', 'Termin mitteilen': '/telefon/?bereich=neu',
                  'meine Rückrufe': '/telefon/?bereich=neu', 'häufige Fragen': '/telefon/rueckfragen', 'Telefonansage anhören': '/verwaltung/zeiten'}
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(faelle)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in faelle.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“ findet {ziel} nicht vorn: {treffer[q]}')

    def test_krankschreibung_am_telefon(self):
        """Die Frage nach der Buchung am Telefon ist mit den Wörtern der Anwender zu finden."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/telefon/" => "Telefon"], "appmeta" => ["/telefon/" => ["id" => "telefon", "rechte" => ["sprachmenue"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        faelle = ['Krankschreibung', 'Krankmeldung Telefon', 'AU am Telefon erfragen']
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(faelle) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q in faelle:
            self.assertIn('/telefon/sprachmenue?b=e-akut', treffer[q][:3], f'„{q}“: {treffer[q]}')

    def test_akuttermin_online(self):
        """Online-Buchung im Kalender, Akuttermin und Direktlinks auf der Homepage."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/kalender/" => "Kalender", "/homepage/" => "Homepage", "/personal/" => "Personal"], '
                          '"appmeta" => ["/kalender/" => ["id" => "kalender"], "/homepage/" => ["id" => "homepage"], "/personal/" => ["id" => "personal"]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        online, woerter = '/kalender/einstellungen#online', '/kalender/einstellungen#woerter'
        karte, direkt = '/homepage/einrichtung#akuttermin', '/homepage/einrichtung#direktlinks'
        faelle = {'Erstvorstellung': '/kalender/einstellungen#terminarten', 'Neupatient': '/kalender/einstellungen#terminarten',
                  'Zweitbesuch': '/kalender/einstellungen#terminarten',
                  'Telefonmenü buchen': '/kalender/einstellungen#telefonmenue', 'am Telefon buchen': '/kalender/einstellungen#telefonmenue',
                  'online buchen': online, 'Terminbuchung': online, 'Terminbuchung aktivieren': online, 'Akuttermin Homepage': online,
                  'Termin Homepage': online, 'Notfallwörter': woerter, 'Zeit sperren': '/kalender/einstellungen#gesperrt',
                  'Namen ausblenden': '/kalender/',
                  'Luft': '/kalender/einstellungen#luft', 'Puffer': '/kalender/einstellungen#luft', 'Uhrzeit Freigabe': '/kalender/einstellungen#freigabe',
                  'Krise': woerter, 'Akuttermin online': karte, 'andere Termine': karte,
                  'Termine klären': '/kalender/klaeren', 'alle verlegen': '/kalender/klaeren', 'Labor nicht besetzt': '/kalender/klaeren',
                  'Besondere Wochen': '/kalender/einstellungen#wochen', 'Quartalsanfang': '/kalender/einstellungen#wochen', 'Quartalsende': '/kalender/einstellungen#wochen',
                  'vor dem Urlaub': '/kalender/einstellungen#wochen', 'nach dem Urlaub': '/kalender/einstellungen#wochen',
                  'Standarddienstplan': '/personal/einstellungen#musterwochen', 'Dienstplan Standard': '/personal/einstellungen#musterwochen',
                  'Arbeitsplatz im Kalender': '/kalender/einstellungen#personen', 'andere Zeiten': '/kalender/einstellungen#zeiten',
                  'Arzt fällt aus': '/kalender/ausfall', 'allen absagen': '/kalender/ausfall', 'Telefonliste': '/kalender/telefonliste',
                  'Terminlink': '/kalender/links', 'Patient wählt selbst': '/kalender/links', 'Serientermin': '/kalender/vergeben',
                  'Telefontermin': '/kalender/einstellungen#zeiten', 'Folgetermin': '/kalender/einstellungen#zeiten',
                  'Frage vor der Buchung': '/kalender/einstellungen?mehr=frage#frage',
                  'Unternehmensprofil': direkt, 'Google Link': direkt, 'Direktlink': direkt, 'Google Unternehmensprofil Link': direkt}
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(faelle)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in faelle.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“ findet {ziel} nicht vorn: {treffer[q]}')

    def test_qualifikationen_in_der_personalakte(self):
        """Mit dem Modul Personal führen dieselben Wörter auch in die Akte, aber nur mit dem Recht darauf."""
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        woerter = ['NäPa', 'naepa', 'VERAH', 'Geriatrie', 'Zusatzbezeichnung', 'Qualifikation', 'Anlage 30']
        for rechte, da in (('"akte"', True), ('"eigenes"', False)):
            php = PHP.replace('"admin" => true', '"admin" => false').replace('"apps" => [], "appmeta" => []', '"apps" => ["/personal/" => "Personal"], '
                              '"appmeta" => ["/personal/" => ["id" => "personal", "rechte" => [' + rechte + ']]]')
            index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
            node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(woerter) + \
                '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
                '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
            treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
            for q in woerter:
                self.assertEqual('/personal/team?reiter=stamm' in treffer[q][:3], da, f'„{q}“: {treffer[q]}')

    def test_fehlerbuch_im_qm(self):
        """Unterseiten der Module (SUCHE_MODULE): Wörter, unter denen Anwender „Fehler und Beschwerden“ und die Teambesprechung suchen."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/qm/" => "QM"], "appmeta" => ["/qm/" => ["id" => "qm", "rechte" => ["lesen"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        ziele = dict.fromkeys(['Beschwerde', 'beschwerden', 'Fehler', 'CIRS', 'Beinahefehler'], '/qm/fehler') | \
            dict.fromkeys(['Teambesprechung', 'Besprechung', 'Teamsitzung', 'Tagesordnung'], '/qm/besprechung') | {
            'Thema vorschlagen': '/qm/besprechung#vorschlagen', 'Protokoll': '/qm/besprechung?protokolle=1', 'Protokolle': '/qm/besprechung?protokolle=1',
            'Schwarzes Brett': '/qm/brett', 'Gefährdungsbeurteilung': '/qm/gefaehrdung', 'Wundauflage': '/qm/wunde', 'Platzhalter': '/qm/vorlagen', 'Umfrage': '/qm/diskussion',
            'Einarbeitung': '/qm/fortbildung/einarbeitung'}
        woerter = list(ziele)
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(woerter) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q in woerter:
            self.assertIn(ziele[q], treffer[q][:3], f'„{q}“ findet {ziele[q]} nicht vorn: {treffer[q]}')

    def test_geri_assessment(self):
        """Geri-Assessment unter den Wörtern der Praxis; ohne das Recht auf die Scores nicht."""
        meta = '"apps" => ["/fragebogen/" => "Fragebogen"], "appmeta" => ["/fragebogen/" => ["id" => "fragebogen", "rechte" => ["scores"]]]'
        php = PHP.replace('"apps" => [], "appmeta" => []', meta)
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        woerter = ['Geri', 'geriatrisches Assessment', 'Barthel', 'Uhrentest', 'Timed Up', '03360']
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(woerter) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q in woerter:
            self.assertIn('/fragebogen/scores?geri=1', treffer[q][:3], f'„{q}“ findet das Geri-Assessment nicht vorn: {treffer[q]}')
        ohne = subprocess.run(['php', '-r', php.replace('["scores"]', '["lesen"]')], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        self.assertNotIn('geri=1', ohne)

    def test_verbandbuch_in_personal(self):
        """Wörter, unter denen Anwender das Verbandbuch suchen; die Einstellung nur mit dem Recht dafür."""
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        woerter = ['Verbandbuch', 'Arbeitsunfall', 'Nadelstich', 'Unfall', 'Erste Hilfe', 'Berufsgenossenschaft', 'Betriebsarzt']
        for rechte, einst in (('"eigenes"', False), ('"eigenes", "verbandbuch"', True)):
            php = PHP.replace('"apps" => [], "appmeta" => []',
                              f'"apps" => ["/personal/" => "Personal"], "appmeta" => ["/personal/" => ["id" => "personal", "rechte" => [{rechte}]]]')
            index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
            node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(woerter) + \
                '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
                '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
            treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
            for q in woerter:
                self.assertIn('/personal/verbandbuch', treffer[q][:3], f'„{q}“ findet das Verbandbuch nicht vorn: {treffer[q]}')
            self.assertEqual('/personal/einstellungen#verbandbuch' in treffer['Verbandbuch'], einst)

    def test_ablaeufe_in_aufgaben(self):
        """Mitgelieferte Abläufe der Aufgaben unter den Wörtern der Anwender."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/tasks/" => "Aufgaben"], "appmeta" => ["/tasks/" => ["id" => "tasks", "rechte" => ["abhaken"]]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        woerter = ['NäPa', 'naepa', 'VERAH', 'Hausbesuch MFA', 'Pflegeheim', 'EHIC']
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(woerter) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q in woerter:
            self.assertIn('/tasks/ablaeufe', treffer[q][:3], f'„{q}“ findet die Abläufe nicht vorn: {treffer[q]}')

    def test_dokumente_vidieren(self):
        """Knöpfe beim Vidieren und „Von mir vergeben“ unter den Wörtern der Ärztin; die Einstellung nur für Admins."""
        php = PHP.replace('"apps" => [], "appmeta" => []', '"apps" => ["/dokumente/" => "Dokumente"], "appmeta" => ["/dokumente/" => ["id" => "dokumente", "rechte" => null]]')
        index = subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        faelle = {'Knöpfe Vidieren': '/dokumente/einstellungen#vidierknoepfe', 'vergeben': '/dokumente/aufgaben#vergeben', 'beim Arzt': '/dokumente/?bereich=arzt'}
        node = js[start:js.index('  function zeile(titel, ort, href)', start)] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(faelle)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in faelle.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“ findet {ziel} nicht vorn: {treffer[q]}')

    def test_ohne_adminrecht_nur_das_eigene_konto(self):
        php = PHP.replace('"admin" => true', '"admin" => false')
        index = json.loads(subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        ziele = [e[1] for e in index['einstellungen']]
        self.assertIn('/konto#hinweise', ziele)
        self.assertFalse([z for z in ziele if z.startswith('/verwaltung')], 'Einstellungen der Basis nur für Admins')


    def test_module_nur_mit_recht(self):
        php = '''require "core/php/bootstrap.php";
$m = new ReflectionMethod(Praxisherz\\Core\\View::class, "suchIndex"); $m->setAccessible(true); $aus = [];
foreach ([["telefon" => ["vorgaenge"], "personal" => ["eigenes"], "dokumente" => ["eingang"], "kasse" => ["kassieren"]], null] as $r) { $apps = $meta = [];
  foreach (["telefon", "personal", "dokumente", "kasse"] as $id) { $apps["/$id/"] = $id; $meta["/$id/"] = ["id" => $id, "rechte" => $r[$id] ?? null]; }
  $aus[] = json_decode($m->invoke(null, ["admin" => false, "apps" => $apps, "appmeta" => $meta])); }
echo json_encode($aus);'''.replace('\\\\', '\\')
        mfa, admin = json.loads(subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        z = {e[1] for e in mfa['einstellungen']}
        self.assertTrue({'/telefon/sms', '/telefon/?bereich=neu', '/personal/urlaub', '/dokumente/emails', '/kasse/vorgaenge'} <= z)
        self.assertFalse({'/telefon/statistik', '/telefon/einstellungen?b=ki', '/personal/team?ansicht=gehalt', '/dokumente/vidieren',
                           '/dokumente/einstellungen#ki', '/kasse/einstellungen', '/kasse/igel', '/kasse/zusatzwerte'} & z)
        self.assertIn(['Dokumente im Posteingang', '/dokumente/?q=%s'], mfa['vorgaenge'])
        a = {e[1] for e in admin['einstellungen']}
        self.assertTrue(z < a and '/dokumente/einstellungen#ki' in a)

    def test_rechte_der_suchziele_gibt_es(self):
        """Ein falsch geschriebenes Recht in View::SUCHE_RECHTE blendet das Ziel für alle außer Admins aus (Kalender: „Termin vergeben“ und „Woche“ fehlten der MFA)."""
        php = '''require "core/php/bootstrap.php";
$k = new ReflectionClass("Praxisherz\\\\Core\\\\View"); $m = $k->getMethod("suchzielErlaubt"); $aus = []; $rechte = ["kalender", "absagen_alle", "einstellen"];
foreach ($k->getConstant("SUCHE_MODULE")["kalender"]["seiten"] as $e) foreach ($rechte as $r) if ($m->invoke(null, "kalender", $e[1], [$r])) $aus[$e[1]][] = $r;
echo json_encode([$k->getConstant("SUCHE_RECHTE"), $aus]);'''
        rechte, kalender = json.loads(subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        for modul, ziele in rechte.items():
            gibt_es = {r['id'] for r in tomllib.loads((WURZEL / 'modules' / modul / 'module.toml').read_text(encoding='utf-8')).get('rights', [])}
            for ziel, r in ziele.items():
                self.assertLessEqual(set(r.split()), gibt_es, f'{modul}: „{ziel}“ verlangt ein Recht, das es nicht gibt')
        for ziel, r in kalender.items():
            seite = ziel.split('?')[0].split('#')[0]
            self.assertEqual(set(r), {{'ausfall': 'absagen_alle', 'einstellungen': 'einstellen'}.get(seite, 'kalender')}, ziel)
        self.assertTrue({'', 'vergeben', 'woche', 'telefonliste', 'links', 'ausfall'} <= set(kalender))

    @classmethod
    def rollen(cls):
        """Der Index mit allen Modulen für eine MFA (Rechte mit mfa = true), einen Arzt (alle Rechte, kein Admin) und einen Admin."""
        teile = {}
        for datei in sorted((WURZEL / 'modules').glob('*/module.toml')):
            if datei.parent.name != 'beispiel':
                d = tomllib.loads(datei.read_text(encoding='utf-8'))
                teile[datei.parent.name] = (d['module']['name'], d.get('rights', []))
        aus = {}
        for rolle in ('mfa', 'arzt', 'admin'):
            darf = {i: [r['id'] for r in rechte if rolle != 'mfa' or r.get('mfa')] for i, (_, rechte) in teile.items()}
            aus[rolle] = {'admin': rolle == 'admin', 'apps': {f'/{i}/': teile[i][0] for i in teile if darf[i]},
                          'appmeta': {f'/{i}/': {'id': i, 'rechte': None if rolle == 'admin' else darf[i]} for i in teile if darf[i]},
                          'basis': ['zeiten', 'patienten', 'recall', 'hausbesuche', 'texte'] + ([] if rolle == 'mfa' else ['unterwegs', 'akte', 'verarbeitungen'])}
        php = '''require "core/php/bootstrap.php"; $m = new ReflectionMethod(Praxisherz\\Core\\View::class, "suchIndex");
echo json_encode(array_map(static fn(array $n) => json_decode($m->invoke(null, $n), true), json_decode(stream_get_contents(STDIN), true)));'''
        return json.loads(subprocess.run(['php', '-r', php], input=json.dumps(aus), capture_output=True, text=True, check=True, cwd=WURZEL).stdout)

    def gezeigt(self, rollen, worte):
        """Was die Liste zeigt (finden() aus core.js), je Rolle und Suchtext als Adressen in der sichtbaren Reihenfolge."""
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        anfang = js.index('  function norm(t) {')
        code = js[anfang:js.index('  function zeile(titel, ort, href)', anfang)] + 'var index, rollen = ' + json.dumps(rollen) + ', worte = ' + json.dumps(worte) + ''', aus = {};
Object.keys(rollen).forEach(function (r) { index = rollen[r]; aus[r] = {}; worte.forEach(function (w) {
  aus[r][w] = [].concat.apply([], finden(norm(w).split(/\\s+/).filter(Boolean)).map(function (g) { return g[1]; })).map(function (e) { return e[1]; }); }); });
console.log(JSON.stringify(aus));'''
        return json.loads(subprocess.run(['node', '-'], input=code, capture_output=True, text=True, check=True).stdout)

    def test_alltag_je_rolle(self):
        """Jede Alltagsaufgabe steht mit den Wörtern des Teams vorn: als MFA, als Arzt und als Admin. Wofür das Recht fehlt, erscheint nie."""
        rollen = self.rollen()
        tabellen = [(ALLTAG, ('mfa', 'arzt', 'admin')), (NUR_ARZT, ('arzt', 'admin')), (NUR_ADMIN, ('admin',))]
        faelle = [(ziel, w.strip().lstrip('!'), 1 if w.strip().startswith('!') else 3, fuer) for t, fuer in tabellen for ziel, worte in t.items() for w in worte.split(';')]
        self.assertGreaterEqual(len(faelle), 60)
        liste = self.gezeigt(rollen, [f[1] for f in faelle])
        falsch = [f'{rolle}: „{wort}“ soll {ziel} auf Platz {platz} finden, zeigt {liste[rolle][wort][:4]}' for ziel, wort, platz, fuer in faelle for rolle in fuer
                  if ziel not in liste[rolle][wort][:platz]]
        self.assertEqual(falsch, [], '\n'.join(falsch))
        ziele = {r: [e[1] for e in i['seiten'] + i['einstellungen']] for r, i in rollen.items()}
        for rolle, verboten in (('mfa', {**NUR_ARZT, **NUR_ADMIN}), ('arzt', NUR_ADMIN)):
            # /doku/ bleibt als Anwendung: Das Modul öffnet sich der MFA mit ihren Aufgaben. Ebenso /auswertung/ (Liste „DMP ohne Termin“).
            self.assertEqual(set(verboten) & set(ziele[rolle]) - {'/doku/', '/auswertung/'}, set(), rolle)
        for wort in ('diktieren', 'gespräch aufnehmen', 'abrechnung'):
            self.assertFalse({'/doku/', '/auswertung/'} & set(liste['mfa'][wort]), wort)
        self.assertNotIn('/verwaltung/hausbesuche?ansicht=ausdrucke', ziele['mfa'])          # verlangt das Recht, die Akte zu lesen

    def test_index_ohne_doppeltes_und_klein(self):
        """Kein Eintrag doppelt, der Modulname nicht zweimal im Titel, und der Index bleibt klein: Er steht in jeder Seite."""
        for rolle, index in self.rollen().items():
            alle = index['seiten'] + index['einstellungen']
            doppelt = [e for i, e in enumerate(alle) if any(e[:2] == f[:2] for f in alle[:i])]
            self.assertEqual(doppelt, [], rolle)
            self.assertEqual([e[0] for e in alle if e[0].split(': ')[0] in e[0].split(': ')[1:]], [], rolle)
            self.assertLess(len(json.dumps(index, ensure_ascii=False).encode()), {'mfa': 60000, 'arzt': 95000, 'admin': 135000}[rolle], rolle)

    def test_oeffnungszeiten_nur_mit_recht(self):
        php = PHP.replace('"admin" => true, "druckwahl" => true', '"admin" => false, "basis" => %s')
        for basis, da in (('["zeiten"]', True), ('["patienten"]', False)):
            index = json.loads(subprocess.run(['php', '-r', php % basis], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
            self.assertEqual(any(e[1].startswith('/verwaltung/zeiten') and not e[1].endswith('=urlaube') for e in index['seiten'] + index['einstellungen']), da, basis)


if __name__ == '__main__':
    unittest.main()
