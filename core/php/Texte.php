<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Texte und Signatur der Praxis (Praxis → Texte und Signatur, Wunsch des Nutzers 21.12.2026): einmal für alle Module.
 *
 * - Texte zum Anklicken: Titel, Text, Wege (SMS, E-Mail, Fax), „Zeigen in“ (Telefon, Dokumente, Patientenkarte), Art des Anliegens im Telefon, Reihenfolge.
 * - Feste Begleittexte (FEST): Rechnung und Dokument per E-Mail, Einladung zum Fragebogen. Gespeichert wird nur, was von der Vorgabe abweicht.
 * - E-Mail-Signatur unter jeder E-Mail an Patienten.
 *
 * Der Ablauf ist wie bei den Öffnungszeiten: paket() → Connections::saveTexte → root-Dienst → Verbindung „texte“ der Module (auch im Hintergrund lesbar).
 * Module lesen nur über PraxisherzModul::texte(), festerText() und signatur(); die Modulhilfe bindet diese Datei selbst ein (Vorgaben und Einsetzen),
 * deshalb darf sie oberhalb der Methoden mit $this keine andere Klasse der Basis brauchen. Hier stehen nie Patientendaten, nur Vorlagen.
 */
final class Texte {
    public const WEGE = ['sms' => 'SMS', 'mail' => 'E-Mail', 'fax' => 'Fax'];
    /** Wo ein Text als Knopf erscheint: Kennung = Modul-ID, „karte“ = Patientenkarte der Basis. */
    public const ORTE = ['telefon' => 'Telefon', 'dokumente' => 'Dokumente', 'karte' => 'Patientenkarte'];
    /** Art des Anliegens im Telefon; an einem Anliegen stehen die Texte seiner Art und die für „alle“. */
    public const ARTEN = ['alle' => 'Alle Anliegen', 'rezept' => 'Rezept', 'ueberweisung' => 'Überweisung', 'termin' => 'Termin', 'rueckruf' => 'Rückruf', 'sonstiges' => 'Sonstiges', 'email' => 'E-Mail'];
    /** Beschriftung der Knöpfe zum Einfügen und Beispiel für die Vorschau (erfundener Patient). */
    public const BEISPIELE = ['anrede' => ['Anrede', 'Guten Tag Herr Mustermann'], 'vorname' => ['Vorname', 'Max'], 'nachname' => ['Nachname', 'Mustermann'], 'medikamente' => ['Medikamente', 'Beispielmittel 5 mg'],
        'fachrichtung' => ['Fachrichtung', 'Augenheilkunde'], 'praxis' => ['Name der Praxis', ''], 'praxis_telefon' => ['Telefon der Praxis', ''], 'praxis_telefon_satz' => ['', ''], 'datum' => ['Datum', ''], 'termin' => ['Termin', 'Dienstag, 12. Januar 2027, 10:30 Uhr'],
        'anhang' => ['Hinweis zum Anhang', 'Die PDF-Datei ist mit einem Passwort geschützt.'], 'passwort' => ['Hinweis zum Passwort', 'Das Passwort bekommen Sie per SMS.'],
        'link' => ['Link', 'https://fragebogen.example.org/f/…'], 'gueltig_bis' => ['Gültig bis', ''], 'fragebogen' => ['„den Fragebogen“ oder „die Fragebögen“', 'den Fragebogen'], 'minuten' => ['Minuten', '30']];
    public const PLATZHALTER = ['anrede' => '„Guten Tag Frau Nachname“ oder „Guten Tag Herr Nachname“; ist das Geschlecht nicht sicher bekannt oder der Patient minderjährig: „Guten Tag Vorname Nachname“', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'medikamente' => 'Medikamente aus dem Anliegen (in einer Zeile)',
        'fachrichtung' => 'Fachrichtung der Überweisung', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis', 'datum' => 'heutiges Datum',
        'termin' => 'Tag und Uhrzeit aus „Termin mitteilen“ am Anliegen'];
    /** {{termin}} füllt nur „Termin mitteilen“ im Telefon; an anderen Orten bliebe die Stelle leer. */
    private const NUR_TELEFON = 'termin';
    /** Ein Fax geht an eine Einrichtung, nicht an den Patienten: nur Angaben der Praxis. */
    public const PLATZHALTER_FAX = ['praxis', 'praxis_telefon', 'datum'];
    /** Erlaubt, aber ohne Knopf: „ (01234 56789)“, fällt ohne Telefonnummer der Praxis ganz weg. */
    private const VERSTECKT = ['praxis_telefon_satz'];
    /** Zeichen je Weg; gilt ein Text für mehrere, zählt die kleinste Grenze. */
    public const ZEICHEN = ['sms' => 320, 'mail' => 2000, 'fax' => 600];
    public const TITEL_MAX = 60;
    public const SIGNATUR_MAX = 1000;
    /** So viele Texte lassen sich anlegen. Die Übernahme aus den Modulen darf darüber liegen (GRENZE, gleich in ueberblick.py und verbindungen.py): nichts fällt still weg. */
    /** „Rückgängig“ nach dem Verschicken an Patienten: Sekunden => Wortlaut (0 = aus) und die Vorgabe (auch in Verzeichnis und PraxisherzModul). */
    public const RUECK = [0 => 'Aus (sofort verschicken)', 3 => '3 Sekunden', 5 => '5 Sekunden', 10 => '10 Sekunden', 15 => '15 Sekunden', 20 => '20 Sekunden', 30 => '30 Sekunden'];
    public const RUECK_VORGABE = 10;

    public const MAX = 100;
    public const GRENZE = 200;
    /** Größe des Pakets (der root-Dienst nimmt höchstens 60 000 Zeichen an). */
    private const PAKET_MAX = 55_000;

    /** Mitgelieferte Texte je Modul, das sie bisher selbst führte (für die einmalige Übernahme). */
    public const VORGABEN = [
        'telefon' => [
            ['id' => 'm0000001', 'titel' => 'E-Rezept auf der Karte', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr E-Rezept liegt auf Ihrer Versichertenkarte und kann in jeder Apotheke eingelöst werden. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000007', 'titel' => 'Rezept versandt', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr Rezept ist heute per Post an Sie abgeschickt worden. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000002', 'titel' => 'Rezept zum Abholen', 'art' => 'rezept', 'text' => '{{anrede}}, Ihr Rezept liegt am Empfang zur Abholung bereit. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000003', 'titel' => 'Überweisung zum Abholen', 'art' => 'ueberweisung', 'text' => '{{anrede}}, Ihre Überweisung liegt am Empfang zur Abholung bereit. Bitte bringen Sie Ihre Versichertenkarte mit. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000006', 'titel' => 'Termin: bitte zurückrufen', 'art' => 'termin', 'text' => '{{anrede}}, bitte rufen Sie uns wegen Ihres Terminwunsches zurück{{praxis_telefon_satz}}. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000004', 'titel' => 'Bitte zurückrufen', 'art' => 'alle', 'text' => '{{anrede}}, bitte rufen Sie uns wegen Ihres Anliegens zurück{{praxis_telefon_satz}}. Ihre {{praxis}}', 'wege' => ['sms', 'mail'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000005', 'titel' => 'Erledigt', 'art' => 'alle', 'text' => '{{anrede}}, wir haben Ihr Anliegen erhalten und bearbeitet. Ihre {{praxis}}', 'wege' => ['sms', 'mail'], 'orte' => ['telefon', 'karte']],
            ['id' => 'm0000011', 'titel' => 'Bitte Termin vereinbaren', 'art' => 'alle', 'text' => '{{anrede}}, für Ihr Anliegen brauchen wir zuerst einen Termin in der Praxis. Bitte rufen Sie uns dafür an{{praxis_telefon_satz}}. Ihre {{praxis}}', 'wege' => ['sms', 'mail'], 'orte' => ['telefon']],
            ['id' => 'm0000008', 'titel' => 'Karte fehlt', 'art' => 'alle', 'text' => '{{anrede}}, für Ihr Anliegen brauchen wir Ihre Versichertenkarte. Bitte kommen Sie damit kurz in der Praxis vorbei. Ihre {{praxis}}', 'wege' => ['sms', 'mail'], 'orte' => ['telefon']],
            ['id' => 'm0000009', 'titel' => 'Termin mitteilen', 'art' => 'alle', 'text' => '{{anrede}}, Ihr Termin bei uns: {{termin}}. Passt er nicht, rufen Sie uns bitte an{{praxis_telefon_satz}}. Ihre {{praxis}}', 'wege' => ['sms', 'mail'], 'orte' => ['telefon']],
            ['id' => 'm0000010', 'titel' => 'Nicht erreicht', 'art' => 'alle', 'text' => '{{anrede}}, wir haben versucht, Sie zu erreichen. Bitte rufen Sie uns zurück{{praxis_telefon_satz}}. Ihre {{praxis}}', 'wege' => ['sms'], 'orte' => ['telefon']],
        ],
        'dokumente' => [
            ['id' => 'f0000001', 'titel' => 'Medikation wie bisher', 'art' => 'alle', 'text' => 'Bitte geben Sie die Medikation unverändert wie bisher.', 'wege' => ['fax'], 'orte' => ['dokumente']],
            ['id' => 'f0000002', 'titel' => 'Wir kommen zum Hausbesuch', 'art' => 'alle', 'text' => 'Wir kommen am … zum Hausbesuch.', 'wege' => ['fax'], 'orte' => ['dokumente']],
            ['id' => 'f0000003', 'titel' => 'Bitte anrufen', 'art' => 'alle', 'text' => 'Bitte rufen Sie uns dazu in der Praxis an.', 'wege' => ['fax'], 'orte' => ['dokumente']],
            ['id' => 'f0000004', 'titel' => 'Medikation ändern', 'art' => 'alle', 'text' => 'Bitte ändern Sie die Medikation wie folgt: …', 'wege' => ['fax'], 'orte' => ['dokumente']],
            ['id' => 'f0000005', 'titel' => 'Rezept ist ausgestellt', 'art' => 'alle', 'text' => 'Das Rezept ist ausgestellt.', 'wege' => ['fax'], 'orte' => ['dokumente']],
            ['id' => 'f0000006', 'titel' => 'Erst Termin', 'art' => 'alle', 'text' => 'Dafür brauchen wir zuerst einen Termin in der Praxis. Bitte rufen Sie uns an.', 'wege' => ['fax'], 'orte' => ['dokumente']],
        ],
    ];

    /**
     * Später dazugekommene mitgelieferte Texte (Wunsch des Nutzers 24.12.2026): Sie kommen in eine vorhandene Liste einmal dazu (laden()); „bekannt“ merkt sich
     * die Kennungen, damit ein gelöschter Text nicht wiederkommt. Das Telefon findet sie an der Kennung (Antworttexte::FERTIG) – nie ändern.
     */
    public const NEU = ['m0000008', 'm0000009', 'm0000010', 'm0000011'];

    /**
     * Früherer Wortlaut mitgelieferter Texte (Wunsch des Nutzers 24.12.2026: „ab morgen“ entfällt). Steht er noch unverändert in der Liste (Kennung, Titel und Text
     * wie mitgeliefert), gilt einmal der neue; „wortlaut“ merkt sich das – wer ihn danach bewusst wieder so einträgt, behält ihn. Wege, Orte und Reihenfolge bleiben immer.
     */
    private const FRUEHER = [
        'm0000002' => ['Rezept zum Abholen', '{{anrede}}, Ihr Rezept liegt ab morgen am Empfang zur Abholung bereit. Ihre {{praxis}}'],
        'm0000003' => ['Überweisung zum Abholen', '{{anrede}}, Ihre Überweisung liegt ab morgen am Empfang zur Abholung bereit. Bitte bringen Sie Ihre Versichertenkarte mit. Ihre {{praxis}}'],
    ];

    /** Gemeinsames der vier Nachrichten „Befund mitteilen“; dieselbe Nachricht geht als SMS oder als E-Mail hinaus, deshalb gilt die Grenze der SMS. */
    private const BEFUND = ['modul' => 'dokumente', 'ort' => 'Dokumente', 'weg' => 'sms', 'laengen' => ['praxis' => 60, 'praxis_telefon' => 25, 'praxis_telefon_satz' => 28], 'betreff' => '',
        'platzhalter' => ['praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => [], 'hinweis' => 'Bitte keine Werte, Diagnosen oder Namen hineinschreiben: Die Nachricht ist unverschlüsselt, und jeder am Handy kann sie lesen.'];

    /**
     * Feste Begleittexte beim Versand aus einem Modul: nicht löschbar, Weg und Ort stehen fest. „pflicht“ = Platzhalter, ohne die die Nachricht
     * unbrauchbar wäre, „laengen“ = Höchstlänge eingesetzter Werte (die Grenze gilt für den fertigen Text), „einmal“ = höchstens einmal erlaubt, „hinweis“ = Satz über dem Textfeld. Absichtlich gibt es keinen Platzhalter für Anrede und Name des Patienten und für Titel oder Inhalt eines Dokuments (E-Mail und SMS sind unverschlüsselt).
     */
    public const FEST = [
        'rechnung_mail' => ['titel' => 'Rechnung im Anhang', 'modul' => 'kasse', 'ort' => 'Kasse', 'weg' => 'mail', 'betreff' => 'Ihre Rechnung',
            'text' => "Guten Tag,\n\nim Anhang finden Sie Ihre Rechnung. {{anhang}}\n\n{{passwort}}",
            'platzhalter' => ['anhang' => 'erklärt die geschützte PDF- oder ZIP-Datei', 'passwort' => 'sagt, woher das Passwort kommt (nie das Passwort selbst)', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['passwort']],
        'dokument_mail' => ['titel' => 'Dokument im Anhang', 'modul' => 'dokumente', 'ort' => 'Dokumente', 'weg' => 'mail', 'betreff' => 'Dokument aus Ihrer Praxis',
            'text' => "Guten Tag,\n\nim Anhang finden Sie ein Dokument aus unserer Praxis. {{anhang}}\n\n{{passwort}}\n\nBitte antworten Sie nicht auf diese E-Mail mit Gesundheitsangaben; rufen Sie uns bei Fragen an.",
            'platzhalter' => ['anhang' => 'erklärt die geschützte PDF- oder ZIP-Datei', 'passwort' => 'sagt, woher das Passwort kommt (nie das Passwort selbst)', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['passwort']],
        'fragebogen_sms' => ['titel' => 'Einladung zum Fragebogen (SMS)', 'modul' => 'fragebogen', 'ort' => 'Fragebogen', 'weg' => 'sms', 'laengen' => ['praxis' => 60, 'praxis_telefon' => 25, 'gueltig_bis' => 10, 'link' => 120], 'einmal' => ['link'], 'betreff' => '',
            'hinweis' => 'Bitte weder den Namen des Fragebogens noch einen Termin nennen: SMS sind unverschlüsselt.',
            'text' => '{{praxis}}: Bitte füllen Sie den Fragebogen aus (gültig bis {{gueltig_bis}}): {{link}}',
            'platzhalter' => ['link' => 'Link zum Fragebogen', 'gueltig_bis' => 'letzter Tag, an dem der Link gilt', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['link']],
        'kurzbogen_sms' => ['titel' => 'Kurzfragebogen vor dem Rückruf (SMS)', 'modul' => 'fragebogen', 'ort' => 'Fragebogen', 'weg' => 'sms', 'laengen' => ['praxis' => 60, 'praxis_telefon' => 25, 'gueltig_bis' => 10, 'link' => 120], 'einmal' => ['link'], 'betreff' => '',
            'hinweis' => 'Bitte nie die Beschwerde nennen: SMS sind unverschlüsselt.',
            'text' => '{{praxis}}: Bitte beantworten Sie vor unserem Rückruf kurz einige Fragen (1 Minute): {{link}} Im Notfall 112.',
            'platzhalter' => ['link' => 'Link zum Kurzfragebogen', 'gueltig_bis' => 'letzter Tag, an dem der Link gilt', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['link']],
        'fragebogen_mail' => ['titel' => 'Einladung zum Fragebogen (E-Mail)', 'modul' => 'fragebogen', 'ort' => 'Fragebogen', 'weg' => 'mail', 'betreff' => 'Fragebogen von {{praxis}}',
            'hinweis' => 'Bitte weder den Namen des Fragebogens noch einen Termin nennen: Die E-Mail ist unverschlüsselt.',
            'text' => "Guten Tag,\n\nbitte füllen Sie {{fragebogen}} aus:\n\n{{link}}\n\nDer Link gilt bis zum {{gueltig_bis}} und nur einmal. Zur Sicherheit werden Sie nach Ihrem Geburtsdatum gefragt. Ihre Angaben werden auf Ihrem Gerät verschlüsselt; nur die Praxis kann sie lesen.",
            'platzhalter' => ['link' => 'Link zum Fragebogen', 'fragebogen' => '„den Fragebogen“ oder „die Fragebögen“, immer ohne Namen', 'gueltig_bis' => 'letzter Tag, an dem der Link gilt', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['link']],
        // Befund mitteilen (Modul Dokumente): keine Platzhalter für Anrede, Name, Art oder Inhalt des Befunds; am Dokument lässt sich nichts dazuschreiben
        'befund_unauffaellig' => ['titel' => 'Befund: unauffällig', 'text' => 'Guten Tag, Ihr Befund liegt uns vor und ist unauffällig. Sie müssen nichts weiter tun. Ihre {{praxis}}'] + self::BEFUND,
        'befund_termin' => ['titel' => 'Befund: bitte Termin vereinbaren', 'text' => 'Guten Tag, Ihr Befund liegt uns vor. Bitte vereinbaren Sie einen Termin zur Besprechung{{praxis_telefon_satz}}. Ihre {{praxis}}'] + self::BEFUND,
        'befund_anrufen' => ['titel' => 'Befund: bitte anrufen', 'text' => 'Guten Tag, bitte rufen Sie uns in der Praxis an{{praxis_telefon_satz}}. Ihre {{praxis}}'] + self::BEFUND,
        'befund_bereit' => ['titel' => 'Befund: Rezept oder Änderung liegt bereit', 'text' => 'Guten Tag, Ihr Rezept oder Ihre Änderung liegt in der Praxis für Sie bereit. Ihre {{praxis}}'] + self::BEFUND,
        'merkblatt_mail' => ['titel' => 'Merkblatt im Anhang', 'modul' => 'dokumente', 'ort' => 'Dokumente', 'weg' => 'mail', 'betreff' => 'Informationen Ihrer Praxis',
            'text' => "Guten Tag,\n\nim Anhang finden Sie Informationen aus unserer Praxis.\n\nBitte antworten Sie nicht auf diese E-Mail mit Gesundheitsangaben; rufen Sie uns bei Fragen an.",
            'platzhalter' => ['praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => [], 'hinweis' => 'Bitte nicht nennen, um welches Merkblatt es geht.'],
        'merkblatt_sms' => ['titel' => 'Link zum Merkblatt', 'modul' => 'dokumente', 'ort' => 'Dokumente', 'weg' => 'sms', 'laengen' => ['praxis' => 60, 'praxis_telefon' => 25, 'link' => 200], 'einmal' => ['link'], 'betreff' => '',
            'text' => '{{praxis}}: Informationen für Sie: {{link}}', 'platzhalter' => ['link' => 'Link des Merkblatts', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['link']],
        // „Wir liegen zurück“ im Kalender: für alle derselbe Text. Unverändert kürzt der Kalender selbst auf eine SMS (Nachricht::verzugText).
        'verzug_sms' => ['titel' => 'Wir verspäten uns', 'modul' => 'kalender', 'ort' => 'Kalender', 'weg' => 'sms', 'laengen' => ['praxis' => 60, 'praxis_telefon' => 25, 'minuten' => 2], 'betreff' => '',
            'hinweis' => 'Sie geht erst hinaus, wenn Sie am Verzug auf „SMS schicken“ klicken. Alle bekommen denselben Text: Bitte keine Uhrzeit und keinen Namen hineinschreiben.',
            'text' => 'Guten Tag, heute warten Sie etwa {{minuten}} Minuten länger. Bitte kommen Sie trotzdem pünktlich. {{praxis}}',
            'platzhalter' => ['minuten' => 'der eingetragene Verzug: 15, 30, 45 oder 60', 'praxis' => 'Name der Praxis', 'praxis_telefon' => 'Telefon der Praxis'], 'pflicht' => ['minuten']],
    ];

    /**
     * „Was Nachrichten nennen dürfen“ (Vorgabe überall aus; einschalten nur ein Admin nach Bestätigung): Kennung => [Titel, was sich damit ändert, was andere dann mitlesen].
     * Einzige Regel für alle Module: Sie geht mit dem Paket hinaus (nennen), gefragt wird PraxisherzModul::darfNennen(), Namen in SMS und E-Mail regelt werte().
     * Sie gilt nur für hinterlegte Nummern und Adressen (Verzeichnis::seineNummer, seineAdresse); an alle anderen geht immer der neutrale Text, aus dem Kalender nur Praxis, Tag und Uhrzeit.
     */
    public const NENNEN = [
        'name' => ['Name des Patienten', 'SMS und Antworten per E-Mail beginnen mit „Guten Tag Frau Mustermann“ statt „Guten Tag“. Auch Vorname und Nachname in Ihren eigenen Texten werden dann eingesetzt.', 'wie der Patient heißt und dass er bei Ihnen Patient ist'],
        'termin' => ['Terminart oder Grund des Termins', 'Die Termin-SMS aus dem Kalender nennt die Terminart, zum Beispiel „Akuttermin“. Was im Kalender als Anlass steht, nennt keine Nachricht.', 'wegen welcher Untersuchung oder Behandlung der Patient kommt'],
        'erinnerung' => ['Grund der Erinnerung mit Organ', 'Der Recall schreibt „Ultraschallkontrolle Schilddrüse“ statt „Ultraschallkontrolle“.', 'welches Organ kontrolliert wird'],
    ];
    /** An Nummern und Adressen, die nicht beim Patienten hinterlegt sind: für bekannte und unbekannte Personen derselbe Text, nicht änderbar. */
    public const NEUTRAL = 'Guten Tag, bitte rufen Sie uns an{{praxis_telefon_satz}}. Ihre {{praxis}}';

    private const SCHLUESSEL = 'praxis.texte';
    private const GESCHEITERT = 'praxis.texte.gescheitert';
    private const VERTEILT = 'praxis.texte.verteilt';
    private const VERSUCH = 'praxis.texte.versuch';

    // ---- Auch für die Modulhilfe (ohne Datenbank) --------------------------------------------------------------------

    /** @return list<array> alle mitgelieferten Texte in ihrer Reihenfolge */
    public static function vorgabe(): array { return array_merge(...array_values(self::VORGABEN)); }

    /** Texte aus einer unsicheren Quelle auf die feste Form bringen; Unbrauchbares fällt weg. @return list<array{id:string,titel:string,text:string,art:string,wege:list<string>,orte:list<string>}> */
    public static function bereinigt(mixed $liste): array {
        $out = [];
        foreach (is_array($liste) ? array_slice($liste, 0, self::GRENZE) : [] as $t) {
            if (!is_array($t) || !is_string($t['titel'] ?? null) || !is_string($t['text'] ?? null) || trim($t['titel']) === '' || trim($t['text']) === '') continue;
            $wege = array_values(array_intersect(array_keys(self::WEGE), (array)($t['wege'] ?? [])));
            $orte = array_values(array_intersect(array_keys(self::ORTE), (array)($t['orte'] ?? [])));
            if (!$wege || !$orte) continue;
            $out[] = ['id' => is_string($t['id'] ?? null) && preg_match('/^[a-z0-9]{8}$/D', $t['id']) ? $t['id'] : '', 'titel' => mb_substr(trim($t['titel']), 0, self::TITEL_MAX), 'text' => mb_substr(trim($t['text']), 0, max(self::ZEICHEN)),
                'art' => isset(self::ARTEN[$t['art'] ?? '']) ? $t['art'] : 'alle', 'wege' => $wege, 'orte' => $orte];
        }
        return $out;
    }

    /** Werte für Platzhalter auf diesem Weg: In SMS und E-Mail steht der Name des Patienten nur mit der Einstellung (nennen), sonst „Guten Tag“ und keine Namen. @param list<string> $nennen */
    public static function werte(string $weg, array $werte, array $nennen): array {
        return !in_array($weg, ['sms', 'mail'], true) || in_array('name', $nennen, true) ? $werte : ['anrede' => 'Guten Tag', 'patient' => '', 'vorname' => '', 'nachname' => ''] + $werte;
    }

    /** Platzhalter einsetzen (ein Durchgang: eingesetzte Werte werden nicht noch einmal gelesen); leere Werte fallen samt überzähligen Leerzeichen weg. */
    public static function einsetzen(string $text, array $werte): string {
        $out = (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn(array $m): string => (string)($werte[$m[1]] ?? ''), $text);
        return trim((string)preg_replace(['/[ \t]{2,}/', '/ ([,.!?])/', '/,(?=[.!?](?:\s|$))/', '/\n{3,}/'], [' ', '$1', '', "\n\n"], $out));
    }

    /** Erste Telefonnummer aus „Kontakt“ der Praxisdaten (z. B. „Tel. 01234 56789 · info@…“). */
    public static function telefonAus(string $kontakt): string { return preg_match('/\+?\d[\d \/()-]{4,}\d/', $kontakt, $m) ? trim($m[0]) : ''; }

    public static function signaturVorgabe(string $praxis): string { return "Mit freundlichen Grüßen\n" . ($praxis !== '' ? $praxis : 'Ihr Praxisteam'); }

    // ---- Speicher der Basis ------------------------------------------------------------------------------------------

    public function __construct(private Database $db) {}

    /** @return array{liste:list<array>, fest:array<string,array{betreff:string,text:string}>, signatur:string, nennen:array<string,array{wer:string,zeit:int}>, rueck:int, uebernommen:list<string>} */
    public function laden(): array {
        $d = json_decode((string)$this->db->setting(self::SCHLUESSEL), true);
        $fest = [];
        foreach (self::FEST as $id => $_) {
            $f = is_array($d) ? ($d['fest'][$id] ?? null) : null;
            if (is_array($f) && is_string($f['text'] ?? null) && $f['text'] !== '') $fest[$id] = ['betreff' => (string)($f['betreff'] ?? ''), 'text' => $f['text']];
        }
        $liste = is_array($d['liste'] ?? null) ? self::bereinigt($d['liste']) : null;
        if ($liste !== null) {
            if (($d['wortlaut'] ?? null) !== 1) $liste = self::neuerWortlaut($liste);
            $da = array_column($liste, 'id');
            foreach (self::vorgabe() as $t) if (in_array($t['id'], self::NEU, true) && !in_array($t['id'], (array)($d['bekannt'] ?? []), true) && !in_array($t['id'], $da, true) && count($liste) < self::GRENZE) $liste[] = $t;
        }
        $nennen = [];
        foreach (self::NENNEN as $k => $_) if (is_string($d['nennen'][$k]['wer'] ?? null) && is_int($d['nennen'][$k]['zeit'] ?? null)) $nennen[$k] = ['wer' => $d['nennen'][$k]['wer'], 'zeit' => $d['nennen'][$k]['zeit']];
        return ['nennen' => $nennen, 'liste' => $liste ?? self::vorgabe(), 'bekannt' => self::NEU, 'wortlaut' => 1, 'fest' => $fest, 'signatur' => is_string($d['signatur'] ?? null) ? $d['signatur'] : '',
            'rueck' => is_int($d['rueck'] ?? null) && isset(self::RUECK[$d['rueck']]) ? $d['rueck'] : self::RUECK_VORGABE, 'uebernommen' => array_values(array_filter((array)($d['uebernommen'] ?? []), 'is_string'))];
    }

    /** FRUEHER durch die heutige Vorgabe ersetzen. @param list<array> $liste @return list<array> */
    private static function neuerWortlaut(array $liste): array {
        $neu = array_column(self::vorgabe(), 'text', 'id');
        foreach ($liste as $i => $t) if ((self::FRUEHER[$t['id']] ?? null) === [$t['titel'], $t['text']]) $liste[$i]['text'] = $neu[$t['id']];
        return $liste;
    }

    private function ablegen(array $d): void {
        if ($d['rueck'] === self::RUECK_VORGABE) unset($d['rueck']);      // nur eine Wahl speichern: Sonst bliebe die Vorgabe von heute stehen, sobald jemand irgendeinen Text ändert
        $json = (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > self::PAKET_MAX) throw new Problem('Zusammen sind die Texte zu lang. Bitte einige kürzen oder löschen.', 422);
        $this->db->store(self::SCHLUESSEL, $json);
    }

    /** Lesen, ändern, schreiben in einem Zug (zwei Personen gleichzeitig verlieren nichts). $action bekommt die Daten als Verweis. */
    private function aendern(callable $action): mixed {
        return $this->db->transaction(function () use ($action): mixed {
            $d = $this->laden();
            $r = $action($d);
            $this->ablegen($d);
            return $r;
        });
    }

    public function eins(string $id): ?array {
        foreach ($this->laden()['liste'] as $t) if ($t['id'] === $id) return $t;
        return null;
    }

    /** Fester Begleittext, wie er gerade gilt: betreff, text, eigen (weicht von der Vorgabe ab). */
    public function fest(string $id): array {
        $f = $this->laden()['fest'][$id] ?? null;
        return ($f ?? ['betreff' => self::FEST[$id]['betreff'], 'text' => self::FEST[$id]['text']]) + ['eigen' => $f !== null];
    }

    private static function text(mixed $w): string { return trim(str_replace(["\r\n", "\r"], "\n", is_string($w) ? $w : '')); }

    private static function pruefen(string $titel, string $text, int $max, array $platzhalter, string $warum = ''): void {
        if ($text === '') throw new Problem('„' . $titel . '“: Der Text fehlt.', 422);
        if (mb_strlen($text) > $max) throw new Problem('„' . $titel . '“: höchstens ' . $max . ' Zeichen (jetzt ' . mb_strlen($text) . ').', 422);
        if (preg_match('/[\x00-\x09\x0B-\x1F\x7F<>]/u', $titel . $text) !== 0) throw new Problem('„' . $titel . '“: enthält Zeichen, die nicht erlaubt sind (z. B. < oder >).', 422);
        preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $text, $m);
        foreach ($m[1] as $p) if (!in_array($p, $platzhalter, true)) throw new Problem('„' . $titel . '“: {{' . $p . '}} ' . ($warum !== '' && isset(self::PLATZHALTER[$p]) ? $warum : 'ist kein bekannter Platzhalter.'), 422);
    }

    /** Text zum Anklicken speichern ('' = neu, kommt ans Ende). Felder: titel, text, art, wege[], orte[]. Liefert die Kennung. */
    public function speichern(string $id, array $in): string {
        $titel = trim((string)preg_replace('/\s+/u', ' ', is_string($in['titel'] ?? null) ? $in['titel'] : ''));
        $text = self::text($in['text'] ?? '');
        $wege = array_values(array_intersect(array_keys(self::WEGE), (array)($in['wege'] ?? [])));
        $orte = array_values(array_intersect(array_keys(self::ORTE), (array)($in['orte'] ?? [])));
        if ($titel === '' || mb_strlen($titel) > self::TITEL_MAX) throw new Problem('Bitte einen Titel eingeben (höchstens ' . self::TITEL_MAX . ' Zeichen).', 422);
        if (!$wege) throw new Problem('Bitte wählen, wofür der Text ist: SMS, E-Mail oder Fax.', 422);
        if (!$orte) throw new Problem('Bitte wählen, wo der Text erscheinen soll.', 422);
        $fax = in_array('fax', $wege, true);
        self::pruefen($titel, $text, min(array_intersect_key(self::ZEICHEN, array_flip($wege))), [...($fax ? self::PLATZHALTER_FAX : array_keys(self::PLATZHALTER)), ...self::VERSTECKT],
            $fax ? 'gibt es im Fax nicht (es geht an eine Einrichtung, nicht an den Patienten).' : '');
        if (preg_match('/\{\{\s*' . self::NUR_TELEFON . '\s*\}\}/', $text) && $orte !== ['telefon']) throw new Problem('„' . $titel . '“: {{termin}} geht nur im Telefon („Termin mitteilen“). Bitte unter „Zeigen in“ nur Telefon wählen.', 422);
        $neu = ['titel' => $titel, 'text' => $text, 'art' => isset(self::ARTEN[$in['art'] ?? '']) ? $in['art'] : 'alle', 'wege' => $wege, 'orte' => $orte];
        return $this->aendern(function (array &$d) use ($id, $neu): string {
            foreach ($d['liste'] as $i => $t) if ($id !== '' && $t['id'] === $id) { $d['liste'][$i] = ['id' => $id] + $neu; return $id; }
            if ($id !== '') throw new Problem('Diesen Text gibt es nicht mehr.', 404);
            if (count($d['liste']) >= self::MAX) throw new Problem('Höchstens ' . self::MAX . ' Texte.', 422);
            $id = bin2hex(random_bytes(4));
            $d['liste'][] = ['id' => $id] + $neu;
            return $id;
        });
    }

    public function loeschen(string $id): void {
        $this->aendern(function (array &$d) use ($id): void { $d['liste'] = array_values(array_filter($d['liste'], static fn($t) => $t['id'] !== $id)); });
    }

    /** Neue Reihenfolge der gezeigten Texte; nicht gezeigte (Filter, Modul fehlt) behalten ihren Platz. @param list<string> $ids */
    public function ordnen(array $ids): void {
        $this->aendern(function (array &$d) use ($ids): void {
            $nach = array_column($d['liste'], null, 'id');
            $ids = array_values(array_unique(array_filter($ids, static fn($i) => is_string($i) && isset($nach[$i]))));
            $gezeigt = array_flip($ids);
            foreach ($d['liste'] as $i => $t) if (isset($gezeigt[$t['id']])) $d['liste'][$i] = $nach[array_shift($ids)];
        });
    }

    /** Festen Begleittext speichern; gleich der Vorgabe = nichts gespeichert. */
    public function festSpeichern(string $id, string $betreff, string $text): void {
        $f = self::FEST[$id] ?? throw new Problem('Diesen Text gibt es nicht.', 404);
        $betreff = trim((string)preg_replace('/\s+/u', ' ', $betreff));
        $text = self::text($text);
        $erlaubt = [...array_keys($f['platzhalter']), ...self::VERSTECKT];
        self::pruefen($f['titel'], $text, self::ZEICHEN[$f['weg']], $erlaubt, 'gibt es hier nicht (diese Nachricht nennt aus Datenschutz weder Namen noch Anliegen).');
        foreach ($f['einmal'] ?? [] as $p) if (preg_match_all('/\{\{\s*' . $p . '\s*\}\}/', $text) > 1) throw new Problem('„' . $f['titel'] . '“: {{' . $p . '}} darf nur einmal vorkommen.', 422);
        if (isset($f['laengen']) && ($n = mb_strlen(self::einsetzen($text, array_map(static fn(int $l): string => str_repeat('x', $l), $f['laengen'])))) > self::ZEICHEN[$f['weg']])
            throw new Problem('„' . $f['titel'] . '“: Mit Link und Name der Praxis kann die Nachricht bis zu ' . $n . ' Zeichen lang werden, erlaubt sind ' . self::ZEICHEN[$f['weg']] . '. Bitte ' . ($n - self::ZEICHEN[$f['weg']]) . ' Zeichen kürzen.', 422);
        foreach ($f['pflicht'] as $p) if (!preg_match('/\{\{\s*' . $p . '\s*\}\}/', $text)) throw new Problem('„' . $f['titel'] . '“: {{' . $p . '}} muss im Text stehen (' . $f['platzhalter'][$p] . ').', 422);
        if ($f['weg'] === 'mail') self::pruefen('Betreff', $betreff, 150, ['praxis']);
        $this->aendern(function (array &$d) use ($id, $f, $betreff, $text): void {
            if ($text === $f['text'] && ($f['weg'] !== 'mail' || $betreff === $f['betreff'])) unset($d['fest'][$id]);
            else $d['fest'][$id] = ['betreff' => $f['weg'] === 'mail' ? $betreff : '', 'text' => $text];
        });
    }

    public function festZuruecksetzen(string $id): void { $this->aendern(function (array &$d) use ($id): void { unset($d['fest'][$id]); }); }

    public function signaturSpeichern(string $text): void {
        $text = self::text($text);
        if (mb_strlen($text) > self::SIGNATUR_MAX) throw new Problem('Die Signatur hat höchstens ' . self::SIGNATUR_MAX . ' Zeichen.', 422);
        if (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/u', $text) !== 0) throw new Problem('Die Signatur enthält Zeichen, die nicht erlaubt sind.', 422);
        $this->aendern(function (array &$d) use ($text): void { $d['signatur'] = $text; });
    }

    public function rueckSpeichern(string $sekunden): void {
        if (!ctype_digit($sekunden) || !isset(self::RUECK[(int)$sekunden])) throw new Problem('Bitte eine der angebotenen Zeiten wählen.', 422);
        $this->aendern(function (array &$d) use ($sekunden): void { $d['rueck'] = (int)$sekunden; });
    }

    /** Was Nachrichten nennen dürfen (Kennungen aus NENNEN). @return list<string> */
    public function nennen(): array { return array_keys($this->laden()['nennen']); }

    /** Einschalten nur mit ausdrücklicher Bestätigung: Wer und wann stehen danach auf der Seite. Wer das darf (Admin), prüft der Aufrufer. */
    public function nennenSetzen(string $was, bool $an, bool $bestaetigt, string $wer): void {
        if (!isset(self::NENNEN[$was])) throw new Problem('Diese Einstellung gibt es nicht.', 404);
        if ($an && !$bestaetigt) throw new Problem('Zum Einschalten bitte „Ja, das ist so gewünscht“ ankreuzen.', 422);
        $this->aendern(function (array &$d) use ($was, $an, $wer): void {
            if (!$an) unset($d['nennen'][$was]);
            else $d['nennen'][$was] ??= ['wer' => mb_substr($wer, 0, 80), 'zeit' => time()];
        });
    }

    // ---- Einmalige Übernahme aus den Modulen --------------------------------------------------------------------------

    /**
     * Module, die ihre Texte noch melden müssen (Telefon: Antworttexte und Signatur, Dokumente: Bausteine für Faxantworten).
     * @param list<string> $installiert @return list<string>
     */
    public function offen(array $installiert): array { return array_values(array_diff(array_intersect(array_keys(self::VORGABEN), $installiert), $this->laden()['uebernommen'])); }

    /**
     * Einmal je Modul: Seine bisherigen Texte (Schlüssel „texte“ der Auskunft, docs/MODULE-TOML.md) treten an die Stelle der mitgelieferten – mit Reihenfolge
     * und Arten. Was hier schon geändert oder angelegt wurde, bleibt; gleicher Titel und Text steht nur einmal da. Danach legt das Modul seine alte Ablage beiseite (90 Tage).
     * Passt etwas nicht (zu viele oder zu lange Texte), wirft es Problem: Nichts ist übernommen, das Modul behält seine Ablage (nichtUebernommen()).
     */
    public function uebernehmen(array $auskunft): bool {
        $da = [];
        foreach ($auskunft as $m) if (isset(self::VORGABEN[$m['id']]) && is_array($m['auskunft']['texte'] ?? null)) $da[$m['id']] = $m['auskunft']['texte'];
        if (!$da || !array_diff(array_keys($da), $this->laden()['uebernommen'])) return false;
        // Jedes Modul für sich: Passt eines nicht, kommt das andere trotzdem herüber.
        $ok = false; $gescheitert = [];
        foreach ($da as $modul => $alt) {
            try { $ok = $this->einModul([$modul => $alt]) || $ok; } catch (Problem) { $gescheitert[] = $modul; }
        }
        $merk = implode(',', $gescheitert);
        if ((string)$this->db->setting(self::GESCHEITERT) !== $merk) $this->db->store(self::GESCHEITERT, $merk);
        return $ok;
    }

    /** Module, deren Texte nicht übernommen werden konnten (zusammen zu viele oder zu lang). @return list<string> */
    public function nichtUebernommen(): array { return array_values(array_diff(array_filter(explode(',', (string)$this->db->setting(self::GESCHEITERT))), $this->laden()['uebernommen'])); }

    /** Module, die noch mit ihren eigenen Texten arbeiten: noch nicht aktualisiert oder noch nicht übernommen. Bis dahin ändert die Seite nichts. @param list<string> $installiert @return list<string> */
    public function wartend(array $installiert): array { return array_values(array_diff($this->offen($installiert), $this->nichtUebernommen())); }

    private function einModul(array $da): bool {
        return $this->aendern(function (array &$d) use ($da): bool {
            $geaendert = false;
            foreach ($da as $modul => $alt) {
                if (in_array($modul, $d['uebernommen'], true)) continue;
                $d['uebernommen'][] = $modul;
                $geaendert = true;
                if (is_string($alt['signatur'] ?? null) && $d['signatur'] === '') $d['signatur'] = mb_substr(self::text($alt['signatur']), 0, self::SIGNATUR_MAX);
                if (!is_array($alt['liste'] ?? null)) continue;      // nie geändert: die mitgelieferten gelten weiter
                $vorgabe = array_column(self::VORGABEN[$modul], null, 'id');
                $stelle = null;
                foreach ($d['liste'] as $i => $t) if (($vorgabe[$t['id']] ?? null) == $t && !in_array($t['id'], self::NEU, true)) { $stelle ??= $i; unset($d['liste'][$i]); }
                $rest = array_values($d['liste']);
                $vor = $stelle === null ? $rest : array_values(array_filter($d['liste'], static fn($i) => $i < $stelle, ARRAY_FILTER_USE_KEY));
                $neu = [];
                foreach (self::neuerWortlaut(self::bereinigt($alt['liste'])) as $t) {
                    foreach ([...$rest, ...$neu] as $x) if ($x['titel'] === $t['titel'] && $x['text'] === $t['text']) continue 2;
                    $belegt = array_column([...$rest, ...$neu], 'id');
                    while ($t['id'] === '' || in_array($t['id'], $belegt, true)) $t['id'] = bin2hex(random_bytes(4));
                    $neu[] = $t;
                }
                $d['liste'] = [...$vor, ...$neu, ...array_slice($rest, count($vor))];
                if (count($d['liste']) > self::GRENZE) throw new Problem('Es sind zu viele Texte.', 422);
            }
            return $geaendert;
        });
    }

    // ---- Verteilen an die Module --------------------------------------------------------------------------------------

    /** Paket für die Module. praxis = Name und Telefon (Hintergrunddienste kennen die Praxisdaten sonst nicht), signatur fertig mit Vorgabe. */
    public function paket(string $praxis, string $kontakt = ''): array {
        $d = $this->laden();
        $p = ['format' => 1, 'liste' => $d['liste'], 'fest' => (object)$d['fest'], 'signatur' => $d['signatur'] !== '' ? $d['signatur'] : self::signaturVorgabe($praxis),
            'praxis' => ['name' => $praxis, 'telefon' => self::telefonAus($kontakt)], 'rueck' => $d['rueck'], 'nennen' => array_keys($d['nennen']), 'uebernommen' => $d['uebernommen']];
        return $p + ['stand' => substr(hash('sha256', json_encode($p, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 0, 32)];
    }

    /** Verteilen, wenn sich etwas geändert hat (auch Name oder Telefon der Praxis). $gleich = nach dem Speichern, sonst nach einem Versuch zehn Minuten Ruhe. */
    public function verteilen(?Connections $c, string $praxis, string $kontakt = '', bool $gleich = false): bool {
        if (!$c) return false;
        $p = $this->paket($praxis, $kontakt);
        if ($this->db->setting(self::VERTEILT) === $p['stand']) return false;
        if (!$gleich && time() - (int)$this->db->setting(self::VERSUCH) < 600) return false;
        $this->db->store(self::VERSUCH, (string)time());
        try { $c->saveTexte($p); } catch (Problem $e) {
            if (!in_array($e->http, [409, 503], true)) throw $e;
            return false;                                             // gerade nicht möglich: beim nächsten Aufruf erneut
        }
        $this->db->store(self::VERTEILT, $p['stand']);
        return true;
    }

    /** Weicht der Stand des root-Dienstes von dem ab, was hier als verteilt gemerkt ist? */
    public function veraltet(string $dienst): bool { return ($v = (string)$this->db->setting(self::VERTEILT)) !== '' && $v !== $dienst; }

    /** Der root-Dienst hat einen anderen Stand als hier gemerkt (Auftrag gescheitert, Sicherung zurückgespielt): noch einmal verteilen. */
    public function nochmal(): void { $this->db->store(self::VERTEILT, ''); $this->db->store(self::VERSUCH, '0'); }
}
