<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Abläufe (Workflows): mehrere Schritte nacheinander, je Durchgang (z. B. jährlich) einmal abzuarbeiten.
 * Wahl des Nutzers 11.12.2026: Editor mit Gliederung links und Feldern des Schritts rechts (Entwurf C), Abarbeiten als Assistent
 * mit Schrittliste links (Entwurf B). Schritte: abhaken, Zahl, Text, Rechnung aus früheren Zahlen (Vorschläge + Runden), Link.
 * Jeder Schritt kann ein Datum haben, ab dem er fällig ist (n Tage nach dem vorigen oder fester Tag im Jahr des Durchgangs bzw. danach).
 * Gespeichert werden Zahlen, Texte der Mitarbeitenden und wer wann erledigt hat. Einziger Patientenbezug: Ein Ablauf „bei Bedarf“ kann je Durchgang eine
 * Patientennummer verlangen (Wahl des Nutzers 23.12.2026; nie Name oder Geburtsdatum). Sie steht nur auf den Seiten der Abläufe und auf „Meine Aufgaben“,
 * nie in Adresse, Schlüssel, Meldung, Protokoll oder den Hinweisen der Startseite; der Durchgang wird nach dem Abschluss von selbst gelöscht (aufraeumen).
 */
final class Ablaeufe {
    public const ARTEN = ['haken' => 'Abhaken', 'zahl' => 'Zahl eintragen', 'text' => 'Text eintragen', 'rechnung' => 'Rechnung aus früheren Zahlen', 'link' => 'Link öffnen und abhaken'];
    public const ARTEN_KURZ = ['haken' => 'Haken', 'zahl' => 'Zahl', 'text' => 'Text', 'rechnung' => 'Rechnung', 'link' => 'Link'];
    public const INTERVALLE = ['jahr' => 'jährlich', 'halbjahr' => 'halbjährlich', 'quartal' => 'vierteljährlich', 'monat' => 'monatlich', 'einmal' => 'einmalig', 'bedarf' => 'bei Bedarf'];
    private const MONATE = ['jahr' => 12, 'halbjahr' => 6, 'quartal' => 3, 'monat' => 1];
    public const MAX_ABLAEUFE = 60;
    public const MAX_SCHRITTE = 20;
    public const MAX_VORSCHLAEGE = 6;
    public const TAGE_MAX = 730;
    public const RUNDEN_MAX = 1000;
    public const TEXT_MAX = 500;
    /** Schlüssel eines Durchgangs: erster Tag, bei Bedarf Tag des Starts und laufende Nummer (2026-12-23-001). */
    public const SCHLUESSEL = '/^[0-9]{4}-[0-9]{2}-[0-9]{2}(-[0-9]{3})?$/D';
    public const LOESCH_TAGE = 30;
    public const LOESCH_MAX = 365;
    public const MAX_OFFEN = 200;

    /** Schritte, die in beiden Pflegeheim-Abläufen gleich lauten. */
    private const PFLEGEHEIM_SOFORT = ['titel' => 'Sofort zu Unzeiten oder aus der Sprechstunde? 01411 oder 01412', 'art' => 'haken', 'hinweis' => 'Dringend und sofort '
        . 'nach Bestellung. 01411 (469 Punkte): Mo–Fr 19–22 Uhr; Sa, So, Feiertag, 24.12., 31.12. 7–19 Uhr. 01412 (626): 22–7 Uhr, an '
        . 'diesen Tagen 19–7 Uhr, oder Sprechstunde unterbrochen. Im Heim bringt 01415 mehr als 01411. Unklar: 01412 statt 01415, das '
        . 'sagt nur die KVB 2012.'];
    private const PFLEGEHEIM_GESPRAECH = ['titel' => 'Gespräch 03230', 'art' => 'haken', 'hinweis' => '128 Punkte je volle 10 Minuten mit Patient oder Bezugsperson, bei '
        . 'schwerer Krankheit. Neben anderen Leistungen am selben Termin mindestens 10 Minuten länger, Dauer notieren. Budget der '
        . 'Praxis: 64 Punkte je Behandlungsfall. Nicht im Notfall oder Bereitschaftsdienst, nicht neben 03370, 03372, 03373.'];
    private const PFLEGEHEIM_PALLIATIV = ['titel' => 'Palliativpatient: Ersterhebung 03370', 'art' => 'haken', 'hinweis' => '341 Punkte, einmal in vier Quartalen; schon '
        . 'abgerechnet: abhaken. Nur bei unheilbarer, fortschreitender Krankheit mit einer Lebenserwartung von Tagen, Wochen oder '
        . 'Monaten. Untersuchung, Wille des Patienten und Behandlungsplan dokumentieren. Nicht neben 03100, 03220, 03230, 03360, '
        . '03362.'];
    private const PFLEGEHEIM_PALLIATIV_BESUCH = ['titel' => 'Palliativpatient: Zuschlag 03372 oder 03373 zum Besuch', 'art' => 'haken', 'hinweis' => 'Zu 01410/01413: 03372 '
        . '(124 Punkte je volle 15 Minuten, bis 620 am Tag). Zu 01411/01412/01415: 03373 (124 je Besuch). Nicht bei '
        . 'SAPV-Vollversorgung, nicht neben 03100, 03220, 03230, 03360, 03362. Nur nach Anlage 30 stattdessen 37305/37306 '
        . 'möglich, das sperrt im Quartal 37100–37120.'];

    /**
     * Mitgelieferte Abläufe (Wunsch des Nutzers 11.12.2026). Jeder wird einmal angelegt (Merkliste „ablauf_muster“, Gelöschte kommen nicht wieder)
     * und lässt sich unter „Abläufe“ neu hinzufügen. Quellen der Rechnung = Nummern der Schritte (ab 0).
     */
    public const MUSTER = [
        'grippe' => [
            'titel' => 'Grippeimpfstoff bestellen',
            'hinweis' => 'Einmal im Jahr: verimpfte Dosen zählen, Bestellmenge für das nächste Jahr festlegen, melden und bestellen.',
            'funktion' => 'Impfmanagement', 'intervall' => 'jahr', 'beginn' => '12-01',
            'schritte' => [
                ['titel' => 'Impfdosen ab 60 Jahren in diesem Jahr', 'art' => 'zahl', 'einheit' => 'Dosen', 'hinweis' => 'Verimpfte Dosen bei Patientinnen und Patienten ab 60 Jahren, z. B. aus der Statistik der Praxissoftware.'],
                ['titel' => 'Impfdosen unter 60 Jahren in diesem Jahr', 'art' => 'zahl', 'einheit' => 'Dosen', 'hinweis' => 'Verimpfte Dosen bei Patientinnen und Patienten unter 60 Jahren.'],
                ['titel' => 'Bestellmenge für das nächste Jahr festlegen', 'art' => 'rechnung', 'einheit' => 'Dosen', 'quellen' => [0, 1], 'vorschlaege' => '0;+5 %;+10 %', 'runden' => 10,
                    'hinweis' => 'Je Altersgruppe getrennt, immer auf volle 10 aufgerundet.'],
                ['titel' => 'Bestellmenge im KV-Portal melden', 'art' => 'link', 'hinweis' => 'Die Adresse des Portals Ihrer Kassenärztlichen Vereinigung tragen Sie unter „Bearbeiten“ ein.'],
                ['titel' => 'Bestellung an Firma und Apotheke melden', 'art' => 'text', 'hinweis' => 'Bei welcher Firma und welcher Apotheke wie viele Dosen bestellt wurden.'],
                ['titel' => 'SSB-Rezept an die Apotheke schicken', 'art' => 'haken', 'faellig' => 'datum:08-01:1', 'hinweis' => 'Rezept über Sprechstundenbedarf für die bestellte Menge.'],
            ],
        ],
        // Wunsch des Nutzers 23.12.2026; verglichen mit den Abrechnungshinweisen der KVB zum Sozialversicherungsabkommen (Stand Februar 2024). Kasse der Praxis: AOK Bayern.
        'eu-abkommen' => [
            'titel' => 'EU-Abkommen (EHIC)',
            'hinweis' => 'Für Patienten mit EHIC, GHIC oder Ersatzbescheinigung (PEB). Je Patient einmal starten.',
            'intervall' => 'bedarf', 'mit_nummer' => true,
            'schritte' => [
                ['titel' => 'Nachweis prüfen: EHIC, GHIC oder PEB', 'art' => 'haken', 'hinweis' => 'Gültigkeit prüfen. Kein Nachweis: GOÄ-Rechnung und Privatrezept. Nachgereicht zählt EHIC/GHIC nur bis zum nächsten Arbeitstag, die PEB bis Quartalsende. '
                    . 'Geplante Behandlung oder Land wie Türkei, Serbien: nur mit nationalem Anspruchsnachweis der Kasse.'],
                ['titel' => 'Nachweis 2x kopieren', 'art' => 'haken', 'hinweis' => 'Nur EHIC, GHIC oder PEB kopieren.'],
                ['titel' => 'Ausweis ansehen', 'art' => 'haken', 'hinweis' => 'Name und Geburtsdatum mit dem Nachweis vergleichen. Perso oder Reisepass nicht kopieren.'],
                ['titel' => 'Patientenerklärung ausfüllen lassen', 'art' => 'haken', 'hinweis' => 'Aus T2med in passender Sprache drucken. Kasse: AOK Bayern, außer der Patient hat schon eine andere gewählt. Aufenthaltsdauer und Unterschrift vor der Behandlung.'],
                ['titel' => 'Fall in T2med anlegen', 'art' => 'haken', 'hinweis' => 'Fallart SVA. Kasse AOK Bayern/SVA, IK 108310400. Versichertenart Mitglied. Besondere Personengruppe (7) SVA. Name des Auslands: Land, in dem der Patient versichert ist, '
                    . 'nicht die Staatsangehörigkeit.'],
                ['titel' => 'Arzt: Patientenerklärung bestätigen', 'art' => 'haken', 'hinweis' => 'Name, Stempel und Unterschrift. Rezept auf Muster 16, kein eRezept. AU nur auf Papier, alle drei Ausfertigungen mitgeben.'],
                ['titel' => 'Patientenerklärung 1x kopieren', 'art' => 'haken', 'hinweis' => 'Erst nach Stempel und Unterschrift des Arztes.'],
                ['titel' => 'Heute an die AOK Bayern senden', 'art' => 'haken', 'hinweis' => 'Original der Patientenerklärung und eine Kopie des Nachweises. Nicht bis zur Quartalsabrechnung warten.'],
                ['titel' => 'Kopien ablegen', 'art' => 'haken', 'hinweis' => 'Kopie der Patientenerklärung und zweite Kopie des Nachweises, 2 Jahre aufbewahren.'],
            ],
        ],
        // Wunsch des Nutzers 24.12.2026. Zwei Abläufe, weil der erste Kontakt nur einmal im Quartal vorkommt und jeder weitere Besuch wieder von vorn beginnt.
        // Jede Ziffer am EBM 1/2027 der KBV gelesen (Abschnitte 1.4, 3.2.1, 3.2.2, 3.2.4, 3.2.5, 37.2, 37.3, 38), Zone, 99039 und 99600 an den Merkblättern der KVB (Juli und
        // Oktober 2026). Nur Punkte, keine Eurobeträge. „Unklar:“ = nicht sicher belegt. Weitere Patienten im Heim: Vorgabe 01413, ein Stockwerk ist nie ein Grund für 01410.
        // Besuche ohne Arzt stehen nur im Ablauf „hausbesuch-team“. Neuer EBM => alle Zahlen in allen drei Abläufen neu prüfen.
        // Der Artikel aus „Der Hausarzt“ 18/2020, auf den sich der Auftrag bezieht, lag beim Schreiben nicht vor: Auswahl und Reihenfolge der Schritte sind damit nicht abgeglichen.
        'pflegeheim-erstkontakt' => [
            'titel' => 'Pflegeheim: Erstkontakt im Quartal',
            'hinweis' => 'Beim ersten Arztkontakt im Quartal, je Patient einmal. Weitere Besuche: Ablauf „Verlauf im selben Quartal“. Nur Kassenpatienten ohne HZV. Stand EBM '
                . '1/2027 und KVB 2026, Werte in Punkten. „Nicht neben“ steht im EBM ohne Zeitraum. Was nicht zutrifft, abhaken. „Unklar“ bitte mit der KV klären.',
            'intervall' => 'bedarf', 'mit_nummer' => true,
            'schritte' => [
                ['titel' => 'Versicherung und Kooperationsvertrag klären', 'art' => 'haken', 'hinweis' => 'HZV oder privat: Durchgang verwerfen und nach HZV-Vertrag bzw. '
                    . 'GOÄ abrechnen. Kooperationsvertrag nach § 119b SGB V mit diesem Heim, der KV nachgewiesen? Nur dann gelten 37100, 37102, 37105, 37113 und 37120.'],
                ['titel' => 'Versichertenpauschale 03000', 'art' => 'haken', 'hinweis' => 'Einmal im Quartal bei persönlichem Arztkontakt. Alter 18–53: 114 Punkte, 54–74: '
                    . '148, ab 75: 200. Die nächsten zwei Schritte sagen, wann stattdessen 03030 oder 03100 gilt; im selben Quartal nur eine davon. Hat Ihre Praxis im '
                    . 'Vorquartal 03100 abgerechnet: weder 03000 noch 03030.'],
                ['titel' => 'Einziger Kontakt ein ungeplanter Besuch? 03030 statt 03000', 'art' => 'haken', 'hinweis' => '77 Punkte, laut EBM höchstens zweimal im Quartal. '
                    . 'Gilt, wenn der einzige Kontakt ein ungeplanter Besuch nach 01411, 01412 oder 01415 ist. Folgt ein geplanter Kontakt: 03000 statt 03030 (Folgerung '
                    . 'aus dem EBM). Unklar: 03030 werktags tagsüber, die Überschrift im EBM nennt nur Unzeiten.'],
                ['titel' => 'Versorgungspauschale 03100 statt 03000 prüfen', 'art' => 'haken', 'hinweis' => '356 Punkte, ab 54 Jahren 403. Pflicht, wenn alles zutrifft: '
                    . 'Alter 18–74, nur eine chronische Krankheit (Schilddrüse, Blutfette, Hochdruck, Gicht; feste Codes), ein Medikament dafür, Kontakt in drei von vier '
                    . 'Quartalen, zwei persönlich. Quartal danach: 88230, nur bei intensivem Bedarf 03110.'],
                ['titel' => 'Besuchsziffer 01410 oder 01415', 'art' => 'haken', 'hinweis' => 'Wegen der Erkrankung, nicht dringend: 01410 (212 Punkte). Dringend und noch '
                    . 'am Tag der Bestellung ausgeführt, Heim mit Pflegepersonal: 01415 (546 Punkte). Je Besuch nur eine Besuchsziffer; weitere Patienten derselben Runde: '
                    . '01413, siehe unten. Im organisierten Bereitschaftsdienst gilt 01418.'],
                self::PFLEGEHEIM_SOFORT,
                ['titel' => 'Weiterer Patient im selben Heim? 01413, mit Vertrag dazu 37113', 'art' => 'haken', 'hinweis' => 'Direkt nach einem anderen Patienten besucht: '
                    . '01413 (106 Punkte), auch auf anderem Stockwerk. Mit Vertrag jedes Mal dazu 37113 (106), nicht neben 03100. Unklar: je Station erneut 01410 (nur KVB '
                    . '2012), Wohnbereich (nicht geregelt), mehrmals 01415 (KVB 2012 nein, 2026 erwähnt). Bis zur Klärung 01413.'],
                ['titel' => 'KVB-Kennzeichen 99600 und Zone oder 99039', 'art' => 'haken', 'hinweis' => 'Nur Bayern. 99600: vollstationäres Pflegeheim, einmal im Quartal. '
                    . 'Zone (Luftlinie ab Praxis): Z1 bis 2 km, Z2 bis 5, Z3 darüber. 19–7 Uhr Besuchsziffer mit N, z. B. 01410N. Je Heim und Rundgang nur eine Zone, '
                    . 'weitere volle Besuche dort mit 99039. Bei 01413 weder Zone noch 99039.'],
                ['titel' => 'Mit Kooperationsvertrag eine von drei: 37102, 37105 oder 37100', 'art' => 'haken', 'hinweis' => 'Ohne Vertrag entfällt der Schritt. Nur eine '
                    . 'davon im Quartal: 37102 (125 Punkte) zu 01410 oder 01413; 37105 (275) nur für den koordinierenden Arzt, schriftlich vereinbart; sonst 37100 (125), '
                    . 'z. B. bei 01415, höchstens zweimal in vier Quartalen. Nicht neben 03100; laut KVB im selben Quartal erlaubt.'],
                ['titel' => 'Chronikerpauschale 03220', 'art' => 'haken', 'hinweis' => '130 Punkte, einmal im Quartal, nur zu 03000. Gesicherte, lebensverändernde '
                    . 'chronische Krankheit, Kontakt in drei der letzten vier Quartale (mit diesem), davon zwei persönlich. Hausarzt gewechselt: Kontakte dort zählen, mit '
                    . 'Zusatznummer. Nicht neben 03370–03373.'],
                ['titel' => 'Geriatrisches Basisassessment 03360 (Tests zu Selbstversorgung und Sturzgefahr)', 'art' => 'haken', 'hinweis' => '113 Punkte, einmal im '
                    . 'Quartal, höchstens zweimal in vier Quartalen. Ab 70 mit geriatrischem Syndrom oder Pflegegrad, jünger nur bei F00–F02, G30, G20.1, G20.2; ICD-Code '
                    . 'angeben. Nicht neben 03100, 03370–03373, 30984, 37300, 37302, 37305, 37306, 37711, 37800, im Quartal nicht 01613, 03242.'],
                self::PFLEGEHEIM_GESPRAECH,
                self::PFLEGEHEIM_PALLIATIV,
                self::PFLEGEHEIM_PALLIATIV_BESUCH,
                ['titel' => 'Diagnosen und Dokumentation prüfen', 'art' => 'haken', 'hinweis' => 'Gesicherte Diagnosen mit ICD-Code für 03100, 03220 und 03360. Bei '
                    . 'dringenden Besuchen: wann und von wem bestellt, Grund der Dringlichkeit, Uhrzeit des Besuchs, Befund und Behandlung. Kommt im Quartal ein weiterer '
                    . 'Besuch, den Ablauf „Verlauf im selben Quartal“ starten.'],
            ],
        ],
        'pflegeheim-verlauf' => [
            'titel' => 'Pflegeheim: Verlauf im selben Quartal',
            'hinweis' => 'Bei jedem weiteren Besuch im Quartal neu starten. Der erste Arztkontakt läuft über „Erstkontakt im Quartal“. Nur Kassenpatienten ohne HZV. Stand EBM '
                . '1/2027 und KVB 2026, Werte in Punkten. „Nicht neben“ steht im EBM ohne Zeitraum. Was nicht zutrifft, abhaken. „Unklar“ bitte mit der KV klären.',
            'intervall' => 'bedarf', 'mit_nummer' => true,
            'schritte' => [
                ['titel' => 'Besuch des Arztes eintragen: 01410, 01413 oder 01415', 'art' => 'haken', 'hinweis' => 'Nicht dringend: 01410 (212 Punkte). Dringend, noch am '
                    . 'Tag der Bestellung: 01415 (546). Direkt nach einem anderen Patienten im Heim: 01413 (106), auch auf anderem Stockwerk. Je Besuch nur eine Ziffer, '
                    . 'im Bereitschaftsdienst 01418. Unklar: Station, Wohnbereich, mehrmals 01415; bis zur Klärung 01413.'],
                self::PFLEGEHEIM_SOFORT,
                ['titel' => 'KVB-Kennzeichen Zone oder 99039', 'art' => 'haken', 'hinweis' => 'Nur Bayern. Zone (Luftlinie ab Praxis): Z1 bis 2 km, Z2 bis 5, Z3 darüber. '
                    . '19–7 Uhr Besuchsziffer mit N, z. B. 01410N. Je Heim und Rundgang nur eine Zone, weitere volle Besuche dort mit 99039. Bei 01413 weder Zone noch '
                    . '99039. 99600 steht seit dem Erstkontakt, nicht noch einmal eintragen.'],
                ['titel' => 'Mit Kooperationsvertrag: 37113 zu 01413, 37102 nachtragen', 'art' => 'haken', 'hinweis' => 'Nur mit Kooperationsvertrag nach § 119b SGB V mit '
                    . 'diesem Heim, der KV nachgewiesen. Zu jeder 01413 erneut 37113 (106 Punkte). 37102 (125) zu 01410 oder 01413 nachtragen, wenn 37100, 37102 und 37105 '
                    . 'im Quartal noch fehlen. Nicht neben 03100; laut KVB im selben Quartal erlaubt.'],
                ['titel' => 'Steht bisher 03030? Auf 03000 prüfen', 'art' => 'haken', 'hinweis' => 'Steht schon 03000 oder 03100: nicht noch einmal, abhaken. Bisher 03030 '
                    . 'und dieser Kontakt geplant: 03000 statt 03030 (Folgerung aus dem EBM), dann auch 03220 prüfen. Unklar: wieder ein ungeplanter Besuch, dann erneut '
                    . '03030 (77 Punkte, höchstens zweimal im Quartal) oder 03000.'],
                ['titel' => 'Zuschlag 03221 zur Chronikerpauschale', 'art' => 'haken', 'hinweis' => '40 Punkte, einmal im Quartal; schon abgerechnet: abhaken. Nur zu '
                    . '03220. Mindestens zwei persönliche Arztkontakte im Quartal (Besuche durch NäPa oder MFA zählen nicht), dabei die Behandlung der chronischen '
                    . 'Krankheit überprüft, angepasst oder Maßnahmen eingeleitet.'],
                ['titel' => 'Geriatrischer Betreuungskomplex 03362 (Syndrom behandeln, alle Medikamente prüfen, Medikationsplan)', 'art' => 'haken', 'hinweis' => '174 '
                    . 'Punkte, einmal im Quartal; schon abgerechnet: abhaken. Assessment 03360 oder 30984 höchstens vier Quartale alt, sonst erst 03360. Zweiter '
                    . 'persönlicher Arztkontakt nötig. Nicht neben 03100, 03370–03373, 30984, 37300, 37302, 37305, 37306, 37711, im Quartal nicht 01630, 03222, 37802.'],
                self::PFLEGEHEIM_GESPRAECH,
                self::PFLEGEHEIM_PALLIATIV,
                self::PFLEGEHEIM_PALLIATIV_BESUCH,
                ['titel' => 'Fallkonferenz 37120 (nur mit Kooperationsvertrag)', 'art' => 'haken', 'hinweis' => '86 Punkte, höchstens dreimal in vier Quartalen. '
                    . 'Besprechung zum Patienten mit Pflegekräften des Heims und den nötigen Fachärzten oder anderen Berufen, auch per Telefon oder Video. Nicht neben '
                    . '03100.'],
                ['titel' => 'Besuch durch NäPa, VERAH oder MFA ohne Arzt?', 'art' => 'haken', 'hinweis' => 'Dafür den Ablauf „Hausbesuch durch NäPa, VERAH oder MFA“ '
                    . 'starten, bei jedem Besuch neu. Hier nur abhaken.'],
                ['titel' => 'Diagnosen und Dokumentation prüfen', 'art' => 'haken', 'hinweis' => 'Gesicherte Diagnosen mit ICD-Code für 03220, 03360 und 03362. Bei '
                    . 'dringenden Besuchen: wann und von wem bestellt, Grund der Dringlichkeit, Uhrzeit des Besuchs, Befund und Behandlung. Zweiter Besuch am selben Tag: '
                    . 'Uhrzeit angeben. Beim nächsten Besuch diesen Ablauf neu starten.'],
            ],
        ],
        // Wunsch des Nutzers 24.12.2026 („Auch NäPa und VERAH Hausbesuch“). EBM: Präambel 3.2.1.2, 03062–03065 und Kapitel 38 (1/2027), Anlage 8 BMV-Ä; 38202/38207 dürfen Hausärzte
        // laut Präambel 38.1 Nr. 2 nicht abrechnen. HZV: Anlage 3 und Ziffernkranz je Vertrag (Bayern), Übersicht des Hausärzteverbands. Ziffer, Grenze und Stand, keine Eurobeträge.
        // Neuer EBM oder neue Honoraranlage => hier prüfen.
        'hausbesuch-team' => [
            'titel' => 'Hausbesuch durch NäPa, VERAH oder MFA',
            'hinweis' => 'Bei jedem Besuch ohne Arzt neu starten, zu Hause und im Heim. Für Kassenpatienten ohne HZV (Schritte „EBM“) und mit HZV (Schritte „HZV“). Stand EBM 1/2027, Werte in Punkten; '
                . 'HZV-Verträge Bayern, geprüft 12/2026. Was nicht zutrifft, abhaken. „Unklar“ bitte mit KV oder Hausärzteverband klären.',
            'intervall' => 'bedarf', 'mit_nummer' => true,
            'schritte' => [
                ['titel' => 'Anordnung des Arztes prüfen', 'art' => 'haken', 'hinweis' => 'Der Arzt ordnet jeden Besuch im Einzelfall an: wer, was, wann. Nur Angeordnetes '
                    . 'ausführen; der Arzt muss jederzeit erreichbar sein. NäPa: Der Arzt hat den Patienten wegen derselben Krankheit vorher selbst untersucht. Nichts '
                    . 'anordnen, was das Heim selbst leisten muss.'],
                ['titel' => 'Kann der Patient nicht in die Praxis kommen?', 'art' => 'haken', 'hinweis' => 'MFA (38100) und VERAH bei TK, BAHN-BKK: aus medizinischen '
                    . 'Gründen nicht möglich. NäPa: nicht oder nur erschwert, dazu in der Regel ab 65 und schwer chronisch krank oder dauerhaft intensiv betreut; akut '
                    . 'schwer krank: Grund notieren. Sonst Termin in der Praxis.'],
                ['titel' => 'Ohne HZV oder HZV? Wer fährt?', 'art' => 'haken', 'hinweis' => 'Ohne HZV gelten die Schritte „EBM“, mit HZV die Schritte „HZV“, nie beide. HZV '
                    . 'bei anderer Praxis: Arzt fragen. Privat: Durchgang verwerfen, GOÄ 52. NäPa heißt: mit Genehmigung der KVB, ohne sie zählt auch eine VERAH im EBM als '
                    . 'MFA. In der HZV zählt die VERAH ab dem Quartal nach ihrer Meldung.'],
                ['titel' => 'EBM, NäPa: 03062, weiterer Patient 03063', 'art' => 'haken', 'hinweis' => '03062: 166 Punkte. Weiterer Patient derselben Gemeinschaft '
                    . '(Familie, Heim) 03063: 122. Versichertenpauschale in diesem oder im Vorquartal nötig. Daneben nur Labor nach 32.2, 03322 und 31600. Nicht am selben '
                    . 'Tag wie 38100 oder 38105. Den Zuschlag 03064 oder 03065 setzt die KVB zu.'],
                ['titel' => 'EBM, MFA: 38100, weiterer Patient 38105', 'art' => 'haken', 'hinweis' => '38100: 76 Punkte. Weiterer Patient derselben Gemeinschaft (auch '
                    . 'Heim) direkt danach 38105: 39. Nur angestellt und mit abgeschlossener Ausbildung, keine Auszubildenden; keine Genehmigung nötig. Die angeordneten '
                    . 'Leistungen sind zusätzlich abrechenbar. Nicht am selben Tag wie 03062 oder 03063.'],
                ['titel' => 'EBM, NäPa im Heim: auch 38100 mit Zuschlag 38200', 'art' => 'haken', 'hinweis' => 'Statt 03062: 38100 + 38200 (76 + 90 = 166 Punkte), statt '
                    . '03063: 38105 + 38205 (39 + 83 = 122). Nur sinnvoll, wenn weitere Leistungen abrechenbar sind. Genehmigung nach 38.3, Versichertenpauschale wie bei '
                    . '03062, nicht neben 03100. Zu Hause nur 03062: 38202 und 38207 gelten nicht für Hausärzte.'],
                ['titel' => 'HZV AOK, Ersatzkassen, IKK classic: 1417', 'art' => 'haken', 'hinweis' => 'Nur Betreuarzt und gemeldete VERAH (AOK auch PCM, PA), 1x am Tag; '
                    . 'AOK höchstens 3x im Quartal, sonst keine Grenze genannt. Chronisch krank (P3), palliativ, geriatrisch (IKK: mit 3250), onkologisch (nicht IKK). '
                    . 'Stand 1/2026, IKK 7/2025. Unklar: IKK, Anlage 3 nennt 1417, der Ziffernkranz „Pauschale“.'],
                ['titel' => 'HZV TK und BAHN-BKK: 1417 oder 1416', 'art' => 'haken', 'hinweis' => '1417; mit gemeldeter Telemedizin und Datenübertragung an den Arzt 1416 '
                    . 'statt 1417. Zusammen höchstens 10x im Quartal, nie beide am selben Tag. Nur Betreuarzt und gemeldete VERAH, ein Arztkontakt im Quartal nötig. '
                    . 'Chronisch krank (P3) oder palliativ, bei der TK auch geriatrisch (3250). Stand 7/2026.'],
                ['titel' => 'HZV BKK: 1400; Bosch BKK und SVLFG: in der Pauschale', 'art' => 'haken', 'hinweis' => 'BKK: 1400, 1x am Tag, ohne Quartalsgrenze; ein '
                    . 'Arztkontakt im Quartal nötig (Stand 10/2026). Bosch BKK (1/2027), SVLFG (10/2026): keine Ziffer. Nur mit Teilnahme am Telemedizin-Modul und '
                    . 'geschulter VERAH bei Bosch und bestimmten BKKs: 0060, 1x im Quartal, nur Betreuarzt. Unklar: 0060 neben 1400.'],
                ['titel' => 'HZV: NäPa oder MFA ohne VERAH; nichts über die KVB', 'art' => 'haken', 'hinweis' => 'Ohne gemeldete VERAH keine 1417, 1416 oder 0060: Der '
                    . 'Besuch ist mit der Pauschale bezahlt. Unklar: BKK 1400 durch MFA (Anlage 3 und Ziffernkranz ja, Anhang nennt nur VERAH). 03062–03065, 38100, 38105, '
                    . '38200 und 38205 nie über die KVB. Mit NäPa-Genehmigung: HZV-Fälle mit 88194 an die KVB melden.'],
                ['titel' => 'Nicht eintragen: Besuchsziffern des Arztes und Wege', 'art' => 'haken', 'hinweis' => 'Keine 01410–01415, 01418 (HZV 1410, 1413, 1418, 1419), '
                    . 'keine Zone Z1–Z3, kein 99039, kein Wegegeld (HZV 4401–4404); die Wege sind enthalten. War am selben Tag auch der Arzt dort: 03062, 03063, 38100 oder '
                    . '38105 nur im begründeten Einzelfall, Grund notieren; BKK 1400 nur einmal.'],
                ['titel' => 'Geriatrisches Assessment oder Palliativ? Dem Arzt melden', 'art' => 'haken', 'hinweis' => '03360, 03362 und 03370–03373 rechnet nur der Arzt '
                    . 'ab, der selbst beim Patienten war; hier nicht eintragen. Angeordnete Tests (z. B. Barthel, Timed up and go) und Medikamentenliste vorbereiten, '
                    . 'Verdacht dem Arzt melden. HZV AOK: Zwei 1417 ersetzen einen der zwei Arztkontakte für 0001 und 0003.'],
                ['titel' => 'Dokumentieren und dem Arzt berichten', 'art' => 'haken', 'hinweis' => 'Befunde, Maßnahmen und Anweisungen eintragen. Der Arzt erfährt sie '
                    . 'spätestens am nächsten Werktag (Samstag zählt nicht), Auffälliges sofort. Im EBM kein persönlicher Arztkontakt, allein keine 03000. Pflegeheim ohne '
                    . 'HZV: 99600 einmal im Quartal. Beim nächsten Besuch diesen Ablauf neu starten.'],
            ],
        ],
    ];

    /** Für Tests: mitgelieferte Abläufe nicht von selbst anlegen. */
    public static bool $musterAn = true;

    private static function pdo(): \PDO { return Speicher::pdo(); }
    /** @return list<array> */
    private static function alle(string $sql, array $p = []): array { $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
    private static function eins(string $sql, array $p = []): ?array { $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetch() ?: null; }

    // ---- Abläufe und Schritte ----------------------------------------------------------------------------------------

    /** @return list<array> alle Abläufe (auch ausgeschaltete), mitgelieferte vorher einmal angelegt */
    public static function liste(): array {
        if (self::$musterAn) self::musterAnlegen();
        return self::alle('SELECT * FROM ablaeufe ORDER BY pos, id');
    }

    public static function ablauf(int $id): ?array { return $id > 0 ? self::eins('SELECT * FROM ablaeufe WHERE id = ?', [$id]) : null; }

    /** @return list<array> Schritte in ihrer Reihenfolge */
    public static function schritte(int $ablauf): array { return self::alle('SELECT * FROM ablauf_schritte WHERE ablauf = ? ORDER BY pos, id', [$ablauf]); }

    /** „alle“ | „platz:<id>“ | „funktion:<id>“ prüfen. @return array{0:string,1:int} */
    private static function ziel(mixed $wert): array {
        $t = is_string($wert) ? $wert : '';
        if ($t === 'alle') return ['alle', 0];
        if (preg_match('/^(platz|funktion):([0-9]{1,9})$/D', $t, $m)) {
            $ids = array_map('intval', array_column($m[1] === 'platz' ? Aufgaben::plaetze() : Aufgaben::funktionen(), 'id'));
            if (in_array((int)$m[2], $ids, true)) return [$m[1], (int)$m[2]];
        }
        throw new InvalidArgumentException('Zuständig: bitte „Alle“, einen Arbeitsplatz oder eine Zuständigkeit wählen.');
    }

    /** Kopf eines Ablaufs speichern (Titel, Hinweis, zuständig, Wiederholung, Beginn); neue Abläufe sind eingeschaltet. */
    public static function speichern(int $id, array $d): int {
        $titel = Aufgaben::zeile($d['titel'] ?? '', 'Titel', 80);
        $hinweis = Aufgaben::zeile($d['hinweis'] ?? '', 'Hinweis', 300, false);
        [$art, $ziel] = self::ziel($d['ziel'] ?? '');
        $intervall = is_string($d['intervall'] ?? null) && isset(self::INTERVALLE[$d['intervall']]) ? $d['intervall'] : throw new InvalidArgumentException('Wiederholung: bitte aus der Liste wählen.');
        $bedarf = $intervall === 'bedarf';
        $start = $bedarf ? '' : Aufgaben::datum($d['start'] ?? '', 'Beginn', true);
        $nummer = $bedarf && ($d['mit_nummer'] ?? '') === '1' ? 1 : 0;
        $tage = self::LOESCH_TAGE;
        if ($bedarf) {
            $t = is_string($d['loesch_tage'] ?? null) ? trim($d['loesch_tage']) : (string)self::LOESCH_TAGE;
            if ($t === '' && !$nummer) $t = '0';
            if (!ctype_digit($t) || strlen($t) > 3 || (int)$t > self::LOESCH_MAX || ($nummer && (int)$t < 1)) throw new InvalidArgumentException('Löschen: bitte 1 bis ' . self::LOESCH_MAX . ' Tage eingeben' . ($nummer ? '' : ' (leer = nie)') . '.');
            $tage = (int)$t;
        }
        if ($id > 0) {
            $alt = self::ablauf($id) ?? throw new InvalidArgumentException('Diesen Ablauf gibt es nicht mehr.');
            // Die Schlüssel der Durchgänge passen nur zu ihrer Art der Wiederholung.
            if (($alt['intervall'] === 'bedarf') !== $bedarf && self::eins('SELECT 1 FROM ablauf_laeufe WHERE ablauf = ? LIMIT 1', [$id]))
                throw new InvalidArgumentException('Zu diesem Ablauf gibt es schon Durchgänge. „bei Bedarf“ lässt sich dann nicht mehr umstellen, bitte einen neuen Ablauf anlegen.');
            self::pdo()->prepare('UPDATE ablaeufe SET titel = ?, hinweis = ?, art = ?, ziel = ?, intervall = ?, start = ?, mit_nummer = ?, loesch_tage = ? WHERE id = ?')->execute([$titel, $hinweis, $art, $ziel, $intervall, $start, $nummer, $tage, $id]);
            return $id;
        }
        if ((int)self::pdo()->query('SELECT COUNT(*) FROM ablaeufe')->fetchColumn() >= self::MAX_ABLAEUFE) throw new InvalidArgumentException('Höchstens ' . self::MAX_ABLAEUFE . ' Abläufe.');
        self::pdo()->prepare('INSERT INTO ablaeufe (titel, hinweis, art, ziel, intervall, start, aktiv, muster, pos, erstellt, mit_nummer, loesch_tage) VALUES (?, ?, ?, ?, ?, ?, 1, \'\', (SELECT COALESCE(MAX(pos), 0) + 1 FROM ablaeufe), ?, ?, ?)')
            ->execute([$titel, $hinweis, $art, $ziel, $intervall, $start, time(), $nummer, $tage]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function einschalten(int $id, bool $an): void {
        if (!self::ablauf($id)) throw new InvalidArgumentException('Diesen Ablauf gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE ablaeufe SET aktiv = ? WHERE id = ?')->execute([$an ? 1 : 0, $id]);
    }

    /** Ablauf mit allen Schritten und Durchgängen löschen. */
    public static function loeschen(int $id): void { self::pdo()->prepare('DELETE FROM ablaeufe WHERE id = ?')->execute([$id]); }

    /** Vorschläge der Rechnung lesen: „0; +5; +10 %; -5“ → Liste [art plus|prozent, z]. @return list<array{art:string,z:float}> */
    public static function vorschlaege(string $text): array {
        $out = [];
        foreach (preg_split('/[;\n]+/', $text) ?: [] as $teil) {
            $t = str_replace([' ', ','], ['', '.'], trim($teil));
            if ($t === '') continue;
            if (in_array(mb_strtolower($t), ['gleich', 'gleichviel'], true)) $t = '0';
            if (!preg_match('/^([+-]?)([0-9]{1,5}(\.[0-9]{1,2})?)(%?)$/D', $t, $m)) throw new InvalidArgumentException('Vorschläge: bitte z. B. „0; +5; +10 %“ eingeben (Semikolon trennt).');
            $z = (float)$m[2] * ($m[1] === '-' ? -1 : 1);
            if ($m[4] === '%' && ($z < -100 || $z > 1000)) throw new InvalidArgumentException('Vorschläge: Prozent zwischen −100 und 1000.');
            $out[] = ['art' => $m[4] === '%' ? 'prozent' : 'plus', 'z' => $z];
        }
        if (count($out) > self::MAX_VORSCHLAEGE) throw new InvalidArgumentException('Höchstens ' . self::MAX_VORSCHLAEGE . ' Vorschläge.');
        return $out;
    }

    /** Ein Vorschlag als Text: „gleich viel“, „+5“, „+10 %“. */
    public static function vorschlagText(array $v): string {
        if ($v['z'] == 0) return 'gleich viel';
        return ($v['z'] > 0 ? '+' : '−') . Aufgaben::zahlText(abs($v['z'])) . ($v['art'] === 'prozent' ? ' %' : '');
    }

    /** Gespeicherte Form der Vorschläge („0;+5 %;+10 %“). */
    private static function vorschlaegeText(array $liste): string {
        return implode(';', array_map(fn($v) => ($v['z'] >= 0 ? ($v['z'] == 0 ? '' : '+') : '-') . Aufgaben::zahlText(abs($v['z'])) . ($v['art'] === 'prozent' ? ' %' : ''), $liste));
    }

    /** Fälligkeit eines Schritts: '' = sobald der vorige erledigt ist, „tage:N“, „datum:MM-TT:J“ (J = 0 im Jahr des Durchgangs, 1 im Jahr danach). */
    public static function faelligPruefen(array $d): string {
        $art = is_string($d['faellig_art'] ?? null) ? $d['faellig_art'] : '';
        if ($art === '' || $art === 'sofort') return '';
        if ($art === 'tage') {
            $n = is_string($d['faellig_tage'] ?? null) && ctype_digit(trim($d['faellig_tage'])) ? (int)trim($d['faellig_tage']) : -1;
            if ($n < 1 || $n > self::TAGE_MAX) throw new InvalidArgumentException('Fällig: bitte 1 bis ' . self::TAGE_MAX . ' Tage eingeben.');
            return 'tage:' . $n;
        }
        if ($art === 'datum') {
            $t = is_string($d['faellig_datum'] ?? null) ? trim($d['faellig_datum']) : '';
            if (!preg_match('/^([0-9]{1,2})\.([0-9]{1,2})\.?$/D', $t, $m) || !checkdate((int)$m[2], (int)$m[1], 2024)) throw new InvalidArgumentException('Fällig ab: bitte Tag und Monat eingeben, z. B. 01.08.');
            $j = ($d['faellig_jahr'] ?? '0') === '1' ? 1 : 0;
            return sprintf('datum:%02d-%02d:%d', (int)$m[2], (int)$m[1], $j);
        }
        throw new InvalidArgumentException('Fällig: bitte eine der Möglichkeiten wählen.');
    }

    /** Fälligkeit als Text für Editor und Assistent. */
    public static function faelligText(string $f, bool $erster = false): string {
        if (preg_match('/^tage:([0-9]+)$/D', $f, $m)) return $m[1] === '1' ? '1 Tag nach dem vorigen Schritt' : $m[1] . ' Tage nach dem vorigen Schritt';
        if (preg_match('/^datum:([0-9]{2})-([0-9]{2}):([01])$/D', $f, $m)) return 'ab ' . $m[2] . '.' . $m[1] . '.' . ($m[3] === '1' ? ' im Folgejahr' : '');
        return $erster ? 'zu Beginn des Durchgangs' : 'sobald der vorige Schritt erledigt ist';
    }

    /** Schritt speichern (neu am Ende oder ändern). */
    public static function schrittSpeichern(int $ablauf, int $id, array $d): int {
        if (!self::ablauf($ablauf)) throw new InvalidArgumentException('Diesen Ablauf gibt es nicht mehr.');
        $alle = self::schritte($ablauf);
        $alt = null;
        foreach ($alle as $s) if ((int)$s['id'] === $id) $alt = $s;
        if ($id > 0 && !$alt) throw new InvalidArgumentException('Diesen Schritt gibt es nicht mehr.');
        if ($id === 0 && count($alle) >= self::MAX_SCHRITTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_SCHRITTE . ' Schritte je Ablauf.');
        $titel = Aufgaben::zeile($d['titel'] ?? '', 'Titel', 120);
        $hinweis = Aufgaben::zeile($d['hinweis'] ?? '', 'Hinweis', 300, false);
        $art = is_string($d['art'] ?? null) && isset(self::ARTEN[$d['art']]) ? $d['art'] : throw new InvalidArgumentException('Art: bitte aus der Liste wählen.');
        $einheit = in_array($art, ['zahl', 'rechnung'], true) ? Aufgaben::zeile($d['einheit'] ?? '', 'Einheit', 12, false) : '';
        $quellen = '';
        $zusammen = 0;
        $vorschlaege = '';
        $runden = 0;
        $link = '';
        if ($art === 'rechnung') {
            // Grundlage: nur Zahl-Schritte vor diesem Schritt
            $davor = [];
            foreach ($alle as $s) {
                if ($alt && (int)$s['id'] === $id) break;
                if ($s['art'] === 'zahl') $davor[] = (int)$s['id'];
            }
            $wahl = array_values(array_unique(array_map('intval', array_filter(is_array($d['quellen'] ?? null) ? $d['quellen'] : [], fn($x) => is_string($x) && ctype_digit($x)))));
            $wahl = array_values(array_filter($davor, fn($x) => in_array($x, $wahl, true)));
            if (!$wahl) throw new InvalidArgumentException('Rechnung: bitte mindestens einen früheren Schritt mit einer Zahl als Grundlage wählen.');
            $quellen = implode(',', $wahl);
            $zusammen = ($d['zusammen'] ?? '') === '1' ? 1 : 0;
            $liste = self::vorschlaege(is_string($d['vorschlaege'] ?? null) ? $d['vorschlaege'] : '');
            if (!$liste) $liste = [['art' => 'plus', 'z' => 0.0]];
            $vorschlaege = self::vorschlaegeText($liste);
            $r = is_string($d['runden'] ?? null) ? trim($d['runden']) : '';
            if ($r !== '' && (!ctype_digit($r) || (int)$r > self::RUNDEN_MAX)) throw new InvalidArgumentException('Aufrunden auf: bitte eine ganze Zahl bis ' . self::RUNDEN_MAX . ' (leer = auf ganze Zahlen).');
            $runden = (int)$r;
        }
        if ($art === 'link') {
            $link = Aufgaben::zeile($d['link'] ?? '', 'Link', 300, false);
            if ($link !== '' && !preg_match('#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[^\s<>"]*)?$#D', $link)) throw new InvalidArgumentException('Link: bitte eine vollständige Adresse mit https:// eingeben.');
        }
        $faellig = self::faelligPruefen($d);
        $p = self::pdo();
        if ($alt) {
            $p->prepare('UPDATE ablauf_schritte SET titel = ?, hinweis = ?, art = ?, einheit = ?, quellen = ?, zusammen = ?, vorschlaege = ?, runden = ?, link = ?, faellig = ? WHERE id = ?')
                ->execute([$titel, $hinweis, $art, $einheit, $quellen, $zusammen, $vorschlaege, $runden, $link, $faellig, $id]);
            if ($art !== 'zahl') self::quelleEntfernen($ablauf, $id);
            return $id;
        }
        $p->prepare('INSERT INTO ablauf_schritte (ablauf, pos, titel, hinweis, art, einheit, quellen, zusammen, vorschlaege, runden, link, faellig) VALUES (?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM ablauf_schritte WHERE ablauf = ?), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$ablauf, $ablauf, $titel, $hinweis, $art, $einheit, $quellen, $zusammen, $vorschlaege, $runden, $link, $faellig]);
        return (int)$p->lastInsertId();
    }

    /** Einen Schritt aus den Grundlagen der Rechnungen nehmen (nach Löschen, Art-Wechsel oder Verschieben hinter die Rechnung). */
    private static function quelleEntfernen(int $ablauf, int $schritt): void {
        foreach (self::schritte($ablauf) as $s) {
            if ($s['art'] !== 'rechnung') continue;
            $q = array_values(array_filter(explode(',', (string)$s['quellen']), fn($x) => $x !== '' && (int)$x !== $schritt));
            self::pdo()->prepare('UPDATE ablauf_schritte SET quellen = ? WHERE id = ?')->execute([implode(',', $q), (int)$s['id']]);
        }
    }

    public static function schrittLoeschen(int $ablauf, int $id): void {
        $a = self::ablauf($ablauf);
        $bedarf = $a && $a['intervall'] === 'bedarf';
        if ($bedarf && count(self::schritte($ablauf)) === 1 && self::offeneLaeufe($a)) throw new InvalidArgumentException('Es gibt noch offene Durchgänge: Der letzte Schritt lässt sich erst löschen, wenn sie erledigt oder verworfen sind.');
        self::pdo()->prepare('DELETE FROM ablauf_schritte WHERE id = ? AND ablauf = ?')->execute([$id, $ablauf]);
        self::quelleEntfernen($ablauf, $id);
        // War das der letzte offene Schritt eines Durchgangs, ist der damit abgeschlossen (sonst bliebe seine Patientennummer unsichtbar liegen).
        if ($bedarf) foreach (self::offeneLaeufe($a) as $k) if (self::stand($a, $k)['fertig']) self::pdo()->prepare('UPDATE ablauf_laeufe SET fertig = ? WHERE ablauf = ? AND schluessel = ?')->execute([time(), $ablauf, $k]);
    }

    /** Schritt eine Stelle nach oben (-1) oder unten (+1). Grundlagen, die danach hinter ihrer Rechnung stünden, fallen weg. Liefert die Titel der betroffenen Rechnungen. @return list<string> */
    public static function schrittSchieben(int $ablauf, int $id, int $richtung): array {
        $ids = array_map(fn($s) => (int)$s['id'], self::schritte($ablauf));
        $i = array_search($id, $ids, true);
        if ($i === false) throw new InvalidArgumentException('Diesen Schritt gibt es nicht mehr.');
        $j = $i + ($richtung < 0 ? -1 : 1);
        if ($j < 0 || $j >= count($ids)) return [];
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $st = self::pdo()->prepare('UPDATE ablauf_schritte SET pos = ? WHERE id = ?');
        foreach ($ids as $n => $s) $st->execute([$n + 1, $s]);
        // Rechnungen dürfen nur auf frühere Schritte zeigen
        $davor = $verloren = [];
        foreach (self::schritte($ablauf) as $s) {
            if ($s['art'] === 'rechnung') {
                $q = array_values(array_filter(explode(',', (string)$s['quellen']), fn($x) => in_array((int)$x, $davor, true)));
                if (implode(',', $q) !== (string)$s['quellen']) $verloren[] = (string)$s['titel'];
                self::pdo()->prepare('UPDATE ablauf_schritte SET quellen = ? WHERE id = ?')->execute([implode(',', $q), (int)$s['id']]);
            }
            $davor[] = (int)$s['id'];
        }
        return $verloren;
    }

    // ---- Mitgelieferte Abläufe ---------------------------------------------------------------------------------------

    /** Mitgelieferte Abläufe einmal anlegen (nie doppelt, Gelöschte kommen nicht wieder). */
    public static function musterAnlegen(?string $heute = null): void {
        $gemerkt = array_filter(explode(',', Aufgaben::einstellung('ablauf_muster')));
        $neu = array_diff(array_keys(self::MUSTER), $gemerkt);
        if (!$neu) return;
        foreach ($neu as $k) {
            if (!self::eins('SELECT id FROM ablaeufe WHERE muster = ? OR titel = ?', [$k, self::MUSTER[$k]['titel']])) self::musterUebernehmen($k, '', $heute);
        }
        self::pdo()->prepare('INSERT OR REPLACE INTO einstellungen (name, wert) VALUES (\'ablauf_muster\', ?)')->execute([implode(',', array_unique(array_merge($gemerkt, $neu)))]);
    }

    /**
     * Mitgelieferten Ablauf anlegen. $ziel leer = die Funktion des Musters (ausgeschaltet, wenn es sie nicht gibt); Muster ohne Funktion gelten für alle.
     * Beginn = der letzte Stichtag (MM-TT) bis heute, damit der laufende Durchgang gleich erscheint.
     */
    public static function musterUebernehmen(string $schluessel, string $ziel = '', ?string $heute = null): int {
        $m = self::MUSTER[$schluessel] ?? throw new InvalidArgumentException('Diese Vorlage gibt es nicht.');
        $heute ??= date('Y-m-d');
        $aktiv = 1;
        if ($ziel === '' && !isset($m['funktion'])) $ziel = 'alle';
        if ($ziel === '') {
            $f = self::musterFunktion($m);
            $ziel = $f ? 'funktion:' . (int)$f[0]['id'] : 'alle';
            if (!$f) $aktiv = 0;
        }
        [$art, $zid] = self::ziel($ziel);
        $jahr = (int)substr($heute, 0, 4);
        $start = isset($m['beginn']) ? $jahr . '-' . $m['beginn'] : '';
        if ($start > $heute) $start = ($jahr - 1) . '-' . $m['beginn'];
        $p = self::pdo();
        $p->beginTransaction();
        try {
            $p->prepare('INSERT INTO ablaeufe (titel, hinweis, art, ziel, intervall, start, aktiv, muster, pos, erstellt, mit_nummer) VALUES (?, ?, ?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM ablaeufe), ?, ?)')
                ->execute([$m['titel'], $m['hinweis'], $art, $zid, $m['intervall'], $start, $aktiv, $schluessel, time(), ($m['mit_nummer'] ?? false) ? 1 : 0]);
            $id = (int)$p->lastInsertId();
            $ids = [];
            $st = $p->prepare('INSERT INTO ablauf_schritte (ablauf, pos, titel, hinweis, art, einheit, quellen, zusammen, vorschlaege, runden, link, faellig) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, \'\', ?)');
            foreach ($m['schritte'] as $n => $s) {
                $quellen = implode(',', array_map(fn($i) => $ids[$i], $s['quellen'] ?? []));
                $st->execute([$id, $n + 1, $s['titel'], $s['hinweis'] ?? '', $s['art'], $s['einheit'] ?? '', $quellen, $s['vorschlaege'] ?? '', $s['runden'] ?? 0, $s['faellig'] ?? '']);
                $ids[$n] = (int)$p->lastInsertId();
            }
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
        return $id;
    }

    /** Funktion, für die ein Muster gedacht ist. @return list<array> leer = keine genannt oder nicht vorhanden */
    public static function musterFunktion(array $m): array {
        return isset($m['funktion']) ? array_values(array_filter(Aufgaben::funktionen(), fn($x) => mb_strtolower($x['name']) === mb_strtolower($m['funktion']))) : [];
    }

    // ---- Durchgänge bei Bedarf ----------------------------------------------------------------------------------------

    /**
     * Neuen Durchgang eines Ablaufs „bei Bedarf“ beginnen; liefert seinen Schlüssel. Mehrere dürfen offen sein, je Patientennummer nur einer.
     * Meldungen nennen die Nummer nie (sie gehen durch die Adresse).
     */
    public static function starten(array $a, mixed $nummer, array $wer, ?int $zeit = null): string {
        $zeit ??= time();
        $id = (int)$a['id'];
        if ($a['intervall'] !== 'bedarf') throw new InvalidArgumentException('Dieser Ablauf beginnt von selbst.');
        if ((int)$a['aktiv'] !== 1) throw new InvalidArgumentException('Dieser Ablauf ist ausgeschaltet.');
        if (!self::schritte($id)) throw new InvalidArgumentException('Dieser Ablauf hat noch keine Schritte.');
        $nr = '';
        if ((int)$a['mit_nummer'] === 1) {
            $nr = is_string($nummer) ? trim($nummer) : '';
            if ($nr === '') throw new InvalidArgumentException('Bitte die Patientennummer eintragen.');
            if (!preg_match('/^[0-9]{1,12}$/D', $nr)) throw new InvalidArgumentException('Patientennummer: nur Ziffern, kein Name.');
        }
        $p = self::pdo();
        $p->beginTransaction();
        try {
            $p->prepare('UPDATE ablaeufe SET zuletzt = zuletzt WHERE id = ?')->execute([$id]);      // Schreibsperre: zwei gleichzeitige Starts nacheinander
            $offen = self::alle('SELECT nummer FROM ablauf_laeufe WHERE ablauf = ? AND fertig = 0', [$id]);
            if (count($offen) >= self::MAX_OFFEN) throw new InvalidArgumentException('Zu viele offene Durchgänge (höchstens ' . self::MAX_OFFEN . '). Bitte zuerst offene abschließen oder verwerfen.');
            if ($nr !== '' && in_array(ltrim($nr, '0'), array_map(static fn($x) => ltrim((string)$x['nummer'], '0'), array_filter($offen, static fn($x) => $x['nummer'] !== '')), true))
                throw new InvalidArgumentException('Für diese Patientennummer ist schon ein Durchgang offen.');
            $tag = date('Y-m-d', $zeit);
            $alt = (string)(self::ablauf($id)['zuletzt'] ?? '');
            $n = str_starts_with($alt, $tag . '-') ? (int)substr($alt, 11) + 1 : 1;
            if ($n > 999) throw new InvalidArgumentException('Heute wurden schon 999 Durchgänge gestartet.');
            $k = sprintf('%s-%03d', $tag, $n);
            $p->prepare('UPDATE ablaeufe SET zuletzt = ? WHERE id = ?')->execute([$k, $id]);
            $p->prepare('INSERT INTO ablauf_laeufe (ablauf, schluessel, begonnen, fertig, nummer, login, name) VALUES (?, ?, ?, 0, ?, ?, ?)')->execute([$id, $k, $zeit, $nr, $wer['login'], $wer['name']]);
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
        return $k;
    }

    /** Offenen Durchgang „bei Bedarf“ samt Nummer und Notizen sofort löschen (versehentlich gestartet oder kein Nachweis); auch bei ausgeschaltetem Ablauf. */
    public static function verwerfen(array $a, string $schluessel): void {
        if ($a['intervall'] !== 'bedarf') throw new InvalidArgumentException('Nur Durchgänge „bei Bedarf“ lassen sich verwerfen.');
        $st = self::pdo()->prepare('DELETE FROM ablauf_laeufe WHERE ablauf = ? AND schluessel = ? AND fertig = 0');
        $st->execute([(int)$a['id'], $schluessel]);
        if ($st->rowCount() === 0) throw new InvalidArgumentException('Diesen offenen Durchgang gibt es nicht mehr.');
    }

    /** Tage nach dem Abschluss bis zum Löschen; 0 = nie (nur ohne Patientennummer). */
    public static function loeschTage(array $a, ?array $lauf): int {
        $t = (int)$a['loesch_tage'];
        return $t > 0 ? $t : ((string)($lauf['nummer'] ?? '') !== '' ? self::LOESCH_TAGE : 0);
    }

    /** Abgeschlossene Durchgänge „bei Bedarf“ nach ihrer Frist samt Patientennummer und Notizen löschen; offene bleiben. Läuft bei jedem Aufruf des Moduls und bei der minütlichen Abfrage der Startseite. */
    public static function aufraeumen(?int $jetzt = null): int {
        $jetzt ??= time();
        $n = 0;
        foreach (self::alle('SELECT * FROM ablaeufe WHERE intervall = \'bedarf\'') as $a) {
            foreach (self::alle('SELECT id, fertig, nummer FROM ablauf_laeufe WHERE ablauf = ? AND fertig > 0', [(int)$a['id']]) as $l) {
                $t = self::loeschTage($a, $l);
                if ($t === 0 || (int)$l['fertig'] > $jetzt - $t * 86400) continue;
                self::pdo()->prepare('DELETE FROM ablauf_laeufe WHERE id = ? AND fertig > 0')->execute([(int)$l['id']]);
                $n++;
            }
        }
        return $n;
    }

    // ---- Durchgänge -------------------------------------------------------------------------------------------------

    /** Datum plus Monate, ohne in den nächsten Monat zu rutschen (31.01. + 1 Monat = 28./29.02.). */
    public static function plusMonate(string $datum, int $monate): string {
        [$y, $m, $d] = array_map('intval', explode('-', $datum));
        $m += $monate;
        $y += intdiv($m - 1, 12) - ($m < 1 ? 1 : 0);
        $m = (($m - 1) % 12 + 12) % 12 + 1;
        return sprintf('%04d-%02d-%02d', $y, $m, min($d, (int)date('t', mktime(0, 0, 0, $m, 1, $y))));
    }

    /** Durchgang an einem Tag: [schluessel = erster Tag, von, bis] oder null (noch nicht begonnen bzw. einmalig schon vorbei ist egal; „bei Bedarf“ nie von selbst). */
    public static function durchgang(array $a, ?string $heute = null): ?array {
        if ($a['intervall'] === 'bedarf') return null;
        $heute ??= date('Y-m-d');
        $start = (string)$a['start'];
        if ($start === '' || $heute < $start) return null;
        if ($a['intervall'] === 'einmal') return ['schluessel' => $start, 'von' => $start, 'bis' => ''];
        $n = self::MONATE[$a['intervall']] ?? 12;
        [$y0, $m0, $d0] = array_map('intval', explode('-', $start));
        [$y, $m, $d] = array_map('intval', explode('-', $heute));
        $k = intdiv(($y - $y0) * 12 + ($m - $m0) - ($d < $d0 ? 1 : 0), $n);
        $von = self::plusMonate($start, $k * $n);
        if ($von > $heute) $von = self::plusMonate($start, --$k * $n);
        $bis = date('Y-m-d', (int)strtotime(self::plusMonate($start, ($k + 1) * $n) . ' -1 day'));
        return ['schluessel' => $von, 'von' => $von, 'bis' => $bis];
    }

    /** Gespeicherter Durchgang (oder null, solange noch kein Schritt erledigt ist). */
    public static function lauf(int $ablauf, string $schluessel): ?array {
        return self::eins('SELECT * FROM ablauf_laeufe WHERE ablauf = ? AND schluessel = ?', [$ablauf, $schluessel]);
    }

    /** Durchgänge, die gerade zu bearbeiten sind: alle nicht fertigen gespeicherten und der laufende. @return list<string> Schlüssel, ältester zuerst */
    public static function offeneLaeufe(array $a, ?string $heute = null): array {
        $s = array_column(self::alle('SELECT schluessel FROM ablauf_laeufe WHERE ablauf = ? AND fertig = 0 ORDER BY schluessel', [(int)$a['id']]), 'schluessel');
        $d = self::durchgang($a, $heute);
        if ($d && !in_array($d['schluessel'], $s, true) && !self::eins('SELECT 1 FROM ablauf_laeufe WHERE ablauf = ? AND schluessel = ? AND fertig > 0', [(int)$a['id'], $d['schluessel']])) $s[] = $d['schluessel'];
        return array_values($s);
    }

    /** Frühere Durchgänge (fertig oder nicht), neueste zuerst. @return list<array> */
    public static function fruehere(int $ablauf, string $vor, int $max = 10): array {
        return self::alle('SELECT * FROM ablauf_laeufe WHERE ablauf = ? AND schluessel < ? ORDER BY schluessel DESC LIMIT ' . max(1, $max), [$ablauf, $vor]);
    }

    /** Werte eines gespeicherten Durchgangs je Schritt. @return array<int,array> */
    private static function werte(?array $lauf): array {
        if (!$lauf) return [];
        $out = [];
        foreach (self::alle('SELECT * FROM ablauf_werte WHERE lauf = ?', [(int)$lauf['id']]) as $w) $out[(int)$w['schritt']] = $w;
        return $out;
    }

    /** Wert desselben Schritts im letzten früheren Durchgang („Vorjahr“) oder null. „Bei Bedarf“ immer null: Der vorige Durchgang gehört zu einem anderen Patienten. */
    public static function vorher(int $ablauf, int $schritt, string $vor): ?array {
        return self::eins('SELECT w.* FROM ablauf_werte w JOIN ablauf_laeufe l ON l.id = w.lauf JOIN ablaeufe a ON a.id = l.ablauf AND a.intervall <> \'bedarf\' WHERE l.ablauf = ? AND w.schritt = ? AND l.schluessel < ? ORDER BY l.schluessel DESC LIMIT 1', [$ablauf, $schritt, $vor]);
    }

    /** Ab wann ein Schritt fällig ist, wenn der vorige am Tag $vorige erledigt wurde ($vorige = Beginn beim ersten Schritt). */
    public static function ab(string $faellig, string $vorige, string $schluessel): string {
        if (preg_match('/^tage:([0-9]+)$/D', $faellig, $m)) return date('Y-m-d', (int)strtotime($vorige . ' +' . (int)$m[1] . ' days'));
        if (preg_match('/^datum:([0-9]{2})-([0-9]{2}):([01])$/D', $faellig, $m)) {
            $y = (int)substr($schluessel, 0, 4) + (int)$m[3];
            $t = sprintf('%04d-%s-%02d', $y, $m[1], min((int)$m[2], (int)date('t', mktime(0, 0, 0, (int)$m[1], 1, $y))));
            return max($t, $vorige);
        }
        return $vorige;
    }

    /**
     * Stand eines Durchgangs: je Schritt status fertig|aktuell|wartet|spaeter, Wert, ab (Datum oder ''), dazu aktuell (Index), bereit (aktueller Schritt fällig), fertig.
     * @return array{schluessel:string,lauf:?array,schritte:list<array>,aktuell:?int,bereit:bool,fertig:bool,erledigt:int}
     */
    public static function stand(array $a, string $schluessel, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $lauf = self::lauf((int)$a['id'], $schluessel);
        $werte = self::werte($lauf);
        $schritte = self::schritte((int)$a['id']);
        $beginn = substr($schluessel, 0, 10);       // bei Bedarf steht dahinter noch die laufende Nummer
        $vorige = $beginn;
        $aktuell = null;
        $erledigt = 0;
        $out = [];
        foreach ($schritte as $i => $s) {
            $w = $werte[(int)$s['id']] ?? null;
            $ab = $aktuell === null ? self::ab((string)$s['faellig'], $vorige, $schluessel) : '';
            // Feste Daten zeigt der Assistent auch für spätere Schritte schon an.
            if ($ab === '' && str_starts_with((string)$s['faellig'], 'datum:')) $ab = self::ab((string)$s['faellig'], $beginn, $beginn);
            // Fällig an einem Tag, an dem die Praxis zu ist: am nächsten Praxistag
            if ($ab !== '' && (string)$s['faellig'] !== '') $ab = Praxistage::naechster($ab);
            if ($w) {
                $status = 'fertig';
                $erledigt++;
                if ($aktuell === null) $vorige = date('Y-m-d', (int)$w['zeit']);
            } elseif ($aktuell === null) {
                $aktuell = $i;
                $status = $ab > $heute ? 'wartet' : 'aktuell';
            } else $status = 'spaeter';
            $out[] = $s + ['nr' => $i + 1, 'status' => $status, 'wert' => $w, 'ab' => $ab];
        }
        return ['schluessel' => $schluessel, 'lauf' => $lauf, 'schritte' => $out, 'aktuell' => $aktuell, 'bereit' => $aktuell !== null && $out[$aktuell]['status'] === 'aktuell',
            'fertig' => $schritte !== [] && $aktuell === null, 'erledigt' => $erledigt];
    }

    /** Darf die Person diesen Ablauf sehen und abarbeiten? (Praxisleitung: alle) @param list<int> $funktionen */
    public static function fuer(array $a, int $platz, array $funktionen, bool $alle = false): bool {
        if ($alle) return true;
        return match ($a['art']) { 'alle' => true, 'platz' => (int)$a['ziel'] === $platz, 'funktion' => in_array((int)$a['ziel'], $funktionen, true), default => false };
    }

    /**
     * Offene Durchgänge für eine Person (nur eingeschaltete Abläufe mit Schritten).
     * @param list<int> $funktionen @return list<array{ablauf:array,stand:array}>
     */
    public static function meine(int $platz, array $funktionen, bool $alle = false, ?string $heute = null): array {
        $out = [];
        foreach (self::liste() as $a) {
            if ((int)$a['aktiv'] !== 1 || !self::fuer($a, $platz, $funktionen, $alle)) continue;
            foreach (self::offeneLaeufe($a, $heute) as $k) {
                $st = self::stand($a, $k, $heute);
                if ($st['schritte'] && !$st['fertig']) $out[] = ['ablauf' => $a, 'stand' => $st];
            }
        }
        return $out;
    }

    /** Abläufe „bei Bedarf“, die eine Person starten darf (eingeschaltet, mit Schritten). @param list<int> $funktionen @return list<array> */
    public static function startbar(int $platz, array $funktionen, bool $alle = false): array {
        return array_values(array_filter(self::liste(), fn($a) => $a['intervall'] === 'bedarf' && (int)$a['aktiv'] === 1 && self::fuer($a, $platz, $funktionen, $alle) && self::schritte((int)$a['id'])));
    }

    // ---- Rechnung ----------------------------------------------------------------------------------------------------

    /** Ganzzahlig aufrunden auf ein Vielfaches (0/1 = auf ganze Zahlen). */
    public static function runden(float $x, int $auf): float {
        $auf = max(1, $auf);
        return (float)(ceil($x / $auf - 1e-9) * $auf);
    }

    /**
     * Rechenzeilen einer Rechnung: je Grundlage (oder zusammen) Basis und Ergebnis für jeden Vorschlag.
     * @param array<int,array> $alleSchritte id → Schritt @param array<int,?float> $werte Schritt-id → Zahl
     * @return list<array{titel:string,basis:?float,ergebnisse:list<float>}>
     */
    public static function rechenzeilen(array $s, array $alleSchritte, array $werte): array {
        $vs = self::vorschlaege((string)$s['vorschlaege']) ?: [['art' => 'plus', 'z' => 0.0]];
        $q = array_values(array_filter(array_map('intval', explode(',', (string)$s['quellen']))));
        $gruppen = (int)$s['zusammen'] === 1 ? [$q] : array_map(fn($x) => [$x], $q);
        $out = [];
        foreach ($gruppen as $g) {
            $basis = 0.0;
            $fehlt = false;
            foreach ($g as $id) {
                if (!isset($werte[$id])) $fehlt = true;
                else $basis += $werte[$id];
            }
            $titel = implode(' + ', array_map(fn($id) => (string)($alleSchritte[$id]['titel'] ?? '–'), $g));
            $erg = [];
            foreach ($vs as $v) $erg[] = $fehlt ? 0.0 : self::runden($v['art'] === 'prozent' ? $basis * (1 + $v['z'] / 100) : $basis + $v['z'], (int)$s['runden']);
            $out[] = ['titel' => $titel, 'basis' => $fehlt ? null : $basis, 'ergebnisse' => $erg];
        }
        return $out;
    }

    /** Erklärung einer Zeile: „190 + 10 % = 209 → aufgerundet auf 10: 210“. */
    public static function rechenweg(float $basis, array $v, int $runden): string {
        $roh = $v['art'] === 'prozent' ? $basis * (1 + $v['z'] / 100) : $basis + $v['z'];
        $t = Aufgaben::zahlText($basis) . ($v['z'] == 0 ? '' : ' ' . ($v['z'] > 0 ? '+' : '−') . ' ' . Aufgaben::zahlText(abs($v['z'])) . ($v['art'] === 'prozent' ? ' %' : '') . ' = ' . Aufgaben::zahlText(round($roh, 2)));
        $erg = self::runden($roh, $runden);
        if (abs($erg - $roh) > 1e-9) $t .= ' → ' . ($runden > 1 ? 'auf volle ' . $runden . ' aufgerundet: ' : 'aufgerundet: ') . Aufgaben::zahlText($erg);
        return $t;
    }

    // ---- Abarbeiten --------------------------------------------------------------------------------------------------

    /**
     * Schritt eines Durchgangs erledigen (oder ändern, wenn schon erledigt). Nur der aktuelle, fällige Schritt oder ein erledigter.
     * $d: wert (zahl), text (text, sonst Notiz), wahl (Index des Vorschlags oder „eigen“), eigen[n] (eigene Zahlen je Zeile).
     * @return array{fertig:bool,naechster:?int}
     */
    public static function erledigen(array $a, string $schluessel, int $schritt, array $d, array $wer, ?int $zeit = null, ?string $heute = null): array {
        $zeit ??= time();
        $heute ??= date('Y-m-d', $zeit);
        if ((int)$a['aktiv'] !== 1) throw new InvalidArgumentException('Dieser Ablauf ist ausgeschaltet.');
        if (!in_array($schluessel, self::offeneLaeufe($a, $heute), true) && !self::lauf((int)$a['id'], $schluessel)) throw new InvalidArgumentException('Diesen Durchgang gibt es nicht.');
        $st = self::stand($a, $schluessel, $heute);
        $s = null;
        foreach ($st['schritte'] as $x) if ((int)$x['id'] === $schritt) $s = $x;
        if (!$s) throw new InvalidArgumentException('Diesen Schritt gibt es nicht mehr.');
        // Spätere Schritte lassen sich vorziehen (Wunsch des Nutzers 14.12.2026); nur ein Schritt mit eigener Frist wartet bis dahin.
        if ($s['status'] === 'wartet') throw new InvalidArgumentException('Dieser Schritt ist erst ab ' . date('d.m.Y', (int)strtotime($s['ab'])) . ' fällig.');
        // Ein festes Datum (z. B. „ab 01.03.“) gilt auch beim Vorziehen.
        if ($s['status'] === 'spaeter' && str_starts_with((string)$s['faellig'], 'datum:') && $s['ab'] > $heute) throw new InvalidArgumentException('Dieser Schritt ist erst ab ' . date('d.m.Y', (int)strtotime($s['ab'])) . ' fällig.');
        $wert = null;
        $text = '';
        $daten = '';
        switch ($s['art']) {
            case 'zahl':
                $wert = Aufgaben::zahl($d['wert'] ?? '', 'Zahl');
                if ($wert === null) throw new InvalidArgumentException('Bitte eine Zahl eintragen.');
                $text = Aufgaben::zeile($d['text'] ?? '', 'Notiz', 300, false);
                break;
            case 'text':
                $text = Aufgaben::zeile($d['text'] ?? '', 'Text', self::TEXT_MAX);
                break;
            case 'rechnung':
                $alle = array_column($st['schritte'], null, 'id');
                $zahlen = [];
                foreach ($st['schritte'] as $x) if ($x['wert'] && $x['wert']['wert'] !== null) $zahlen[(int)$x['id']] = (float)$x['wert']['wert'];
                $zeilen = self::rechenzeilen($s, $alle, $zahlen);
                if (!$zeilen || in_array(null, array_column($zeilen, 'basis'), true)) throw new InvalidArgumentException('Für die Rechnung fehlen noch Zahlen: bitte zuerst die Schritte eintragen, aus denen sie rechnet.');
                $vs = self::vorschlaege((string)$s['vorschlaege']) ?: [['art' => 'plus', 'z' => 0.0]];
                $w = is_string($d['wahl'] ?? null) ? $d['wahl'] : '';
                $erg = [];
                if ($w === 'eigen') {
                    $eigen = is_array($d['eigen'] ?? null) ? $d['eigen'] : [];
                    foreach ($zeilen as $n => $z) {
                        $e = Aufgaben::zahl($eigen[$n] ?? '', 'Eigene Zahl');
                        if ($e === null) throw new InvalidArgumentException('Bitte bei „eigene Zahl“ jede Zahl eintragen.');
                        $erg[] = $e;
                    }
                    $wahlText = 'eigene Zahl';
                } elseif (ctype_digit($w) && isset($vs[(int)$w])) {
                    foreach ($zeilen as $z) $erg[] = $z['ergebnisse'][(int)$w];
                    $wahlText = self::vorschlagText($vs[(int)$w]);
                } else throw new InvalidArgumentException('Bitte einen Vorschlag oder „eigene Zahl“ wählen.');
                $wert = array_sum($erg);
                $daten = json_encode(['wahl' => $wahlText, 'zeilen' => array_map(fn($z, $e) => ['titel' => $z['titel'], 'basis' => $z['basis'], 'ergebnis' => $e], $zeilen, $erg)], JSON_UNESCAPED_UNICODE);
                $text = Aufgaben::zeile($d['text'] ?? '', 'Notiz', 300, false);
                break;
            default:
                $text = Aufgaben::zeile($d['text'] ?? '', 'Notiz', 300, false);
        }
        $p = self::pdo();
        $p->beginTransaction();
        try {
            $lauf = $st['lauf'];
            if (!$lauf) {
                $p->prepare('INSERT INTO ablauf_laeufe (ablauf, schluessel, begonnen, fertig) VALUES (?, ?, ?, 0)')->execute([(int)$a['id'], $schluessel, $zeit]);
                $lid = (int)$p->lastInsertId();
            } else $lid = (int)$lauf['id'];
            // Beim Ändern bleibt der Zeitpunkt des ersten Erledigens (davon hängen die Daten der folgenden Schritte ab).
            $alt = $s['wert'];
            $p->prepare('INSERT OR REPLACE INTO ablauf_werte (lauf, schritt, wert, text, daten, login, name, kuerzel, zeit, geaendert) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$lid, $schritt, $wert, $text, $daten, $wer['login'], $wer['name'], Aufgaben::kuerzel($wer['name']), $alt ? (int)$alt['zeit'] : $zeit, $alt ? $zeit : 0]);
            $neu = self::stand($a, $schluessel, $heute);
            $p->prepare('UPDATE ablauf_laeufe SET fertig = ? WHERE id = ?')->execute([$neu['fertig'] ? ((int)($lauf['fertig'] ?? 0) ?: $zeit) : 0, $lid]);     // spätere Änderungen verschieben die Löschfrist nicht
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
        // weiter: nächster offener Schritt hinter diesem, sonst der erste offene
        $naechster = null;
        $hinter = false;
        foreach ($neu['schritte'] as $x) {
            if ((int)$x['id'] === $schritt) { $hinter = true; continue; }
            if ($hinter && $x['status'] !== 'fertig') { $naechster = (int)$x['id']; break; }
        }
        $naechster ??= $neu['aktuell'] !== null ? (int)$neu['schritte'][$neu['aktuell']]['id'] : null;
        return ['fertig' => $neu['fertig'], 'naechster' => $naechster];
    }

    /** Zuletzt erledigter Schritt eines Durchgangs (nach der Zeit; Schritte lassen sich vorziehen) oder null. */
    public static function zuletztErledigt(array $st): ?array {
        $letzter = null;
        foreach ($st['schritte'] as $x) if ($x['status'] === 'fertig' && (!$letzter || (int)$x['wert']['zeit'] >= (int)$letzter['wert']['zeit'])) $letzter = $x;
        return $letzter;
    }

    /** Den zuletzt erledigten Schritt zurücknehmen (eigener Eintrag oder Praxisleitung). */
    public static function zuruecknehmen(array $a, string $schluessel, int $schritt, array $wer, bool $alle): void {
        $st = self::stand($a, $schluessel);
        $letzter = self::zuletztErledigt($st);
        if (!$letzter || (int)$letzter['id'] !== $schritt) throw new InvalidArgumentException('Nur der zuletzt erledigte Schritt lässt sich zurücknehmen.');
        if (!$alle && $letzter['wert']['login'] !== $wer['login']) throw new InvalidArgumentException('Diesen Schritt hat jemand anderes erledigt.');
        self::pdo()->prepare('DELETE FROM ablauf_werte WHERE lauf = ? AND schritt = ?')->execute([(int)$st['lauf']['id'], $schritt]);
        self::pdo()->prepare('UPDATE ablauf_laeufe SET fertig = 0 WHERE id = ?')->execute([(int)$st['lauf']['id']]);
    }

    /** Ergebnis eines erledigten Schritts als kurzer Text. */
    public static function wertText(array $s, array $w): string {
        $e = (string)$s['einheit'] !== '' ? ' ' . $s['einheit'] : '';
        if ($s['art'] === 'zahl') return Aufgaben::zahlText((float)$w['wert']) . $e;
        if ($s['art'] === 'rechnung') {
            $d = json_decode((string)$w['daten'], true);
            $z = is_array($d['zeilen'] ?? null) ? $d['zeilen'] : [];
            return implode(', ', array_map(fn($x) => Aufgaben::zahlText((float)$x['ergebnis']) . $e, $z)) . (isset($d['wahl']) ? ' (' . $d['wahl'] . ')' : '');
        }
        return (string)$w['text'] !== '' ? mb_substr((string)$w['text'], 0, 80) : 'erledigt';
    }
}
