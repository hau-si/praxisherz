<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/** HTML-Bausteine der Basis. Alle Ausgaben fremder Werte laufen über h(). Kein Inline-Skript (CSP script-src 'self'). */
final class View {
    public static function h(string|int|null $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    /**
     * Menü der Seitenleiste (Gruppierung C, Wahl des Nutzers am 28.11.2026): Gruppe => [Zwischenüberschrift => [Pfad => Bezeichnung]].
     * „Praxis“ = was täglich gebraucht wird, „Einrichtung“ = selten Gebrauchtes mit Zwischenüberschriften. Nur Admins sehen beides ganz.
     */
    public const MENU = [
        'Praxis' => ['' => ['/verwaltung/patienten' => 'Verzeichnis', '/verwaltung/recall' => 'Recall', '/verwaltung/hausbesuche' => 'Hausbesuche', '/verwaltung/zeiten' => 'Öffnungszeiten', '/verwaltung/texte' => 'Texte und Signatur']],
        'Einrichtung' => [
            'Praxis und Geräte' => ['/verwaltung/praxis' => 'Praxisdaten', '/verwaltung/benutzer' => 'Benutzer und Gruppen', '/hilfe/arbeitsplatz' => 'Arbeitsplätze', '/verwaltung/drucker' => 'Drucker', '/verwaltung/server' => 'Server'],
            'Anbindungen' => ['/verwaltung/t2med' => 'T2med', '/verwaltung/verbindungen' => 'Verbindungen', '/verwaltung/sso' => 'Dienste'],
            'System' => ['/verwaltung/sicherung' => 'Sicherung', '/verwaltung/updates' => 'Updates', '/verwaltung/module' => 'Module', '/verwaltung/sicherheit' => 'Sicherheit', '/verwaltung/uebersichten' => 'Übersichten'],
        ],
    ];

    /** Suchziele des Verzeichnisses (für Admins in SUCHE_BASIS, sonst mit dem Recht „patienten“). */
    public const SUCHE_PATIENTEN = [
        ['Verzeichnis (Patienten und feste Nummern)', '/verwaltung/patienten', 'Praxis', 'patienten telefonbuch patientenverzeichnis adressbuch kontakte kontaktdaten t2med übernehmen handy e-mail versand einwilligung pvs verrechnungsstelle abrechnung privatpatient'],
        ['Patient anlegen (neuer Patient)', '/verwaltung/patienten?neu=1', 'Praxis → Verzeichnis', 'neue patientin aufnehmen eintragen hinzufügen'],
        ['Telefonnummer, Handynummer, Adresse oder E-Mail eines Patienten ändern', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'handy nummer anschrift umgezogen umzug kontaktdaten korrigieren'],
        ['Übersicht eines Patienten: Offenes, Zuletzt, Notiz und Aufgabe', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'patientenübersicht dashboard überblick notizzettel notiz aufgabe todo zettel verlauf historie letzte anliegen'],
        ['Feste Nummern (Einrichtungen mit Bereichen, Fax, E-Mail, KIM)', '/verwaltung/patienten?art=fest', 'Praxis → Verzeichnis', 'telefonbuch faxnummer fax kim email apotheke labor krankenhaus pflegeheim pflegedienst sanitaetshaus physiotherapie wohnbereich station stockwerk abteilung bereich kurzname kurzwahl'],
        ['KIM-Adresse suchen oder abgleichen (KIM-Verzeichnis)', '/verwaltung/patienten?art=fest', 'Praxis → Verzeichnis', 'kim kim-verzeichnis kim-adresse vzd verzeichnisdienst adresse finden kollege praxis kontakt anlegen abgleichen konnektor'],
        ['Standardweg: wie ein Patient oder eine Einrichtung am liebsten Antwort bekommt', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'antworten am liebsten per standardweg antwortweg bevorzugt lieber anrufen fax kim e-mail sms rückruf'],
        ['Heimpatienten (Heim, Wohnbereich, Zimmer)', '/verwaltung/patienten?filter=heim', 'Praxis → Verzeichnis', 'heimpatient heimpatienten pflegeheim seniorenheim altenheim bewohner wohnbereich zimmer zimmernummer station anschrift adresse'],
        ['Vertretungspatient markieren', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'vertretung vertretungspatient vertretungspatienten vertretungsfall urlaubsvertretung fremder patient andere praxis kein dmp kein recall keine chronikerziffer hzv bei anderem arzt hausarztvertrag'],
        ['Wohnform, Stockwerk, Tür und Klingel eines Patienten', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'wohnform wohnt stockwerk etage tür klingel hauseingang weg wohnung betreutes wohnen wohngruppe haushalt'],
        ['HZV-Vertrag und Betreuarzt eines Patienten', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'hzv hzv-vertrag hausarztvertrag betreuarzt aok bkk tk svlfg lkk bosch ikk ersatzkassen'],
        ['Kooperationsvertrag und Stationen eines Pflegeheims', '/verwaltung/patienten?art=fest', 'Praxis → Verzeichnis', 'kooperationsvertrag kooperation heimvertrag pflegeheim station stationen wohnbereiche kvb auskunft berechtigung 01410'],
        ['Auskunftspersonen eines Patienten (Angehörige, Betreuer, Pflegedienst)', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'auskunft auskunftsperson angehoerige ehepartner betreuer vollmacht bevollmaechtigter schweigepflichtentbindung entbindung'],
        ['Privat- und HZV-Patienten als Liste markieren', '/verwaltung/patienten?ansicht=einlesen#privat', 'Praxis → Verzeichnis', 'privat privatpatienten hzv hausarztvertrag hausarztzentrierte csv import liste versicherung marke pkv'],
        ['Patientenliste aus T2med einlesen', '/verwaltung/patienten?ansicht=einlesen', 'Praxis → Verzeichnis', 'csv import telefonbuch t2med patientensuche'],
        ['Patientendaten erneut prüfen nach …', '/verwaltung/patienten?ansicht=einstellungen#pruefung', 'Praxis → Verzeichnis', 'daten prüfen intervall monate jahre aktualisieren abgleich handynummer einwilligung sms erinnerung'],
        ['Einwilligungen eines Patienten (E-Mail, SMS, Erinnerungen, PVS)', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'einwilligung zustimmung pvs verrechnungsstelle abrechnung privatpatient schweigepflicht widerrufen abgelehnt'],
        ['Für den nächsten Kontakt: Liste je Patient', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'auf die liste kontaktliste nächster kontakt nächster termin sammeln gesammelt todo todoliste merkliste patientenliste anliegen später erledigen abarbeiten mitbringen'],
        ['Überfälliges für den nächsten Kontakt', '/verwaltung/patienten?ansicht=ueberfaellig', 'Praxis → Verzeichnis', 'überfällig liegen geblieben kontaktliste liste weiter warten nächster kontakt erinnern datum erreicht'],
        ['Für den nächsten Kontakt einstellen (überfällig nach Wochen)', '/verwaltung/patienten?ansicht=einstellungen#kontaktliste', 'Praxis → Verzeichnis', 'kontaktliste liste überfällig wochen nächster kontakt'],
        ['Entfernung und Wegegeldzone eines Patienten (bei der Anschrift)', '/verwaltung/patienten', 'Praxis → Verzeichnis', 'wegegeld wegegeldzone zone z1 z2 z3 entfernung luftlinie km kilometer weit weg kvb goä hausbesuch anschrift adresse'],
        ['Antworten an Patienten: Weg voreinstellen (SMS, E-Mail, Anruf)', '/verwaltung/patienten?ansicht=einstellungen#antworten', 'Praxis → Verzeichnis', 'antworten standardweg voreinstellung sms e-mail anruf am liebsten vorgewählt'],
        ['Ortsvorwahl des Verzeichnisses', '/verwaltung/patienten?ansicht=einstellungen#ortsvorwahl', 'Praxis → Verzeichnis', 'vorwahl anruferkennung telefonbuch'],
    ];

    /** Suchziele des Recalls (für Admins in SUCHE_BASIS, sonst mit dem Recht „recall“). */
    public const SUCHE_RECALL = [
        ['Recall (Patienten erinnern)', '/verwaltung/recall', 'Praxis', 'recall erinnerung erinnern impfung vorsorge gesundheitsuntersuchung kontrolle kontrolltermin arztbrief sonokontrolle ultraschallkontrolle wiedereinbestellen einbestellen fällig warteliste'],
        ['Patient für eine Erinnerung vormerken', '/verwaltung/recall?neu=1', 'Praxis → Recall', 'recall vormerken erinnern patient kontrolle termin'],
        ['Liste für den Recall einlesen', '/verwaltung/recall?ansicht=einlesen', 'Praxis → Recall', 'recall csv import liste t2med patientensuche'],
        ['Erinnerungen: wie viele E-Mails in der Stunde und am Tag', '/verwaltung/recall?ansicht=einstellungen#grenzen', 'Praxis → Recall', 'recall grenze anzahl e-mails pro stunde tag gmail gesperrt sperre langsam drosseln uhrzeit'],
        ['Erinnerungen von selbst verschicken (Tagesliste, Bedenkzeit)', '/verwaltung/recall?ansicht=einstellungen#selbst', 'Praxis → Recall', 'recall automatisch von selbst verschicken tagesliste bedenkzeit anhalten stoppen uhrzeit'],
        ['Vorschläge nach Alter (Vorsorge, Aortenscreening)', '/verwaltung/recall#vorschlaege', 'Praxis → Recall', 'recall vorschlag vorschläge alter aortenscreening gesundheitsuntersuchung ab 65 vormerken'],
        ['Noch einmal erinnern, danach anrufen', '/verwaltung/recall?ansicht=einstellungen#anlaesse', 'Praxis → Recall', 'recall zweite erinnerung nachfassen noch einmal anrufen keine antwort nicht gemeldet wochen'],
        ['Text der Erinnerungen', '/verwaltung/recall?ansicht=einstellungen#texte', 'Praxis → Recall', 'recall text vorlage sms e-mail abbestellen terminbuchung link anlass worum es geht'],
        ['Anlässe der Erinnerungen (Rhythmus, Vorlauf, Text)', '/verwaltung/recall?ansicht=einstellungen#anlaesse', 'Praxis → Recall', 'recall anlass anlässe vorlauf wochen vorher rhythmus abstand monat so steht es in der nachricht'],
    ];

    /** Suchziele der Hausbesuche (für Admins in SUCHE_BASIS, sonst mit dem Recht „hausbesuche“). */
    public const SUCHE_HAUSBESUCHE = [
        ['Hausbesuche', '/verwaltung/hausbesuche', 'Praxis', 'hausbesuch hausbesuche visite heimbesuch heimvisite pflegeheim altenheim besuch besuchsliste tour fahrt route unterwegs routinebesuch karte'],
        ['Hausbesuch vormerken', '/verwaltung/hausbesuche?neu=1', 'Praxis → Hausbesuche', 'hausbesuch vormerken eintragen neu patient besuch heim dringend'],
        ['Besuchsliste drucken', '/verwaltung/hausbesuche/druck', 'Praxis → Hausbesuche', 'hausbesuch liste drucken ausdrucken tasche papier'],
        ['Hausbesuche einstellen (Mitnehmen, Aufgaben danach)', '/verwaltung/hausbesuche?ansicht=einstellungen', 'Praxis → Hausbesuche', 'hausbesuch mitnehmen tasche arzttasche aufgabe danach'],
        ['Hausbesuch dokumentieren und in die Akte schreiben', '/verwaltung/hausbesuche', 'Praxis → Hausbesuche', 'hausbesuch dokumentation dokumentieren anamnese befund therapie blutdruck puls werte akte schreiben eintragen t2med nachtrag bericht'],
        ['Hausbesuche: Bausteine für Anamnese, Befund und Therapie', '/verwaltung/hausbesuche?ansicht=einstellungen#textbausteine', 'Praxis → Hausbesuche', 'bausteine hausbesuch anamnese befund therapie normalbefund dokumentation'],
        ['Wer besucht hat, wann bestellt und wann besucht', '/verwaltung/hausbesuche', 'Praxis → Hausbesuche', 'besucht von uhrzeit bestellt dringend dringlich näpa verah mfa arzt stockwerk tür klingel palliativ palliativpatient pflegegrad'],
        ['Entfernung (Luftlinie) und Wegegeldzone berechnen', '/verwaltung/hausbesuche?ansicht=einstellungen#entfernung', 'Praxis → Hausbesuche', 'wegegeld wegegeldzone wegepauschale zone zonen z1 z2 z3 entfernung luftlinie km kilometer kvb goä hzv adresssuche photon openstreetmap lage der praxis koordinaten online-dienst'],
        ['Ziffern der heutigen Tour (in T2med eintragen)', '/verwaltung/hausbesuche?ansicht=ziffern', 'Praxis → Hausbesuche', 'ziffern ziffer abrechnung abrechnen tour eingetragen eintragen anmeldung kopieren gop ebm goä hzv 01410 01411 01412 01413 01415 38100 leistungsziffern'],
        ['Ziffernvorschläge beim Hausbesuch ein- oder ausschalten', '/verwaltung/hausbesuche?ansicht=einstellungen#ziffern-einst', 'Praxis → Hausbesuche', 'ziffern vorschlagen vorschlag ziffernvorschlag abrechnung stand der regeln ebm goä hzv palliativ trennzeichen'],
        ['Ausdrucke aus T2med für den Hausbesuch (Medikationsplan, Impfungen) zuordnen', '/verwaltung/hausbesuche?ansicht=ausdrucke', 'Praxis → Hausbesuche', 'medikationsplan medikamentenplan medikamente impfpass impfungen impfliste ausdruck ausdrucke drucker hausbesuch zuordnen patient nicht erkannt'],
        ['Ausdrucke für Hausbesuche: aufs Handy mitnehmen', '/verwaltung/hausbesuche?ansicht=einstellungen#ausdrucke', 'Praxis → Hausbesuche', 'ausdruck ausdrucke medikationsplan impfliste handy unterwegs mitnehmen abschalten einstellung'],
        ['Hausbesuche am eigenen Handy (Unterwegs)', '/hilfe/unterwegs', 'Hilfe', 'unterwegs handy iphone android offline ohne netz funkloch flugmodus hausbesuch mitnehmen app koppeln abgleich abgleichen code verloren sperren'],
    ];

    /** Suchziele der Texte (für Admins in SUCHE_BASIS, sonst mit dem Recht „texte“). */
    public const SUCHE_VERARBEITUNGEN = ['Verzeichnis der Verarbeitungstätigkeiten', '/verwaltung/verarbeitungen', 'Übersichten', 'verarbeitungsverzeichnis vvt artikel 30 dsgvo datenschutz verarbeitung verarbeitungen datenschutzbeauftragter technische organisatorische maßnahmen tom'];
    public const SUCHE_TEXTE = [
        ['Texte und Signatur', '/verwaltung/texte', 'Praxis', 'antworttexte textbausteine textbaustein baustein vorlage vorlagen sms e-mail email mail fax text platzhalter begleittext antwort karte fehlt termin mitteilen nicht erreicht verspäten verspätung verzug wir liegen zurück'],
        ['Was Nachrichten nennen dürfen', '/verwaltung/texte#nennen', 'Praxis → Texte und Signatur', 'datenschutz name nennen anrede sms terminart grund termin organ erinnerung recall mitlesen neutral bestätigen'],
        ['Rückgängig nach dem Verschicken', '/verwaltung/texte#rueckgaengig', 'Praxis → Texte und Signatur', 'rückgängig zurücknehmen verzögerung verzögern sekunden wartezeit sms e-mail senden undo'],
        ['E-Mail-Signatur', '/verwaltung/texte#signatur', 'Praxis → Texte und Signatur', 'signatur email e-mail gruß unterschrift absender antwort mail grußformel'],
        ['SMS-Texte (Antworttexte)', '/verwaltung/texte?weg=sms', 'Praxis → Texte und Signatur', 'sms antwort vorlage kurznachricht rezept überweisung zurückrufen'],
        ['Textbausteine für Faxantworten', '/verwaltung/texte?weg=fax', 'Praxis → Texte und Signatur', 'fax antwort zurückfaxen baustein textbausteine medikation'],
        ['Begleittext der Rechnung und des Fragebogens', '/verwaltung/texte?weg=mail', 'Praxis → Texte und Signatur', 'rechnung per e-mail text einladung fragebogen begleittext befund mitteilen unauffällig merkblatt anhang passwort betreff'],
    ];

    /** Suchziele der Öffnungszeiten (für Admins und mit dem Recht „zeiten“). */
    private const SUCHE_ZEITEN = [
        ['Urlaube', '/verwaltung/zeiten?ansicht=urlaube', 'Öffnungszeiten', 'urlaub schließung fortbildung liste'],
        ['Regelmäßige Zeiten', '/verwaltung/zeiten?ansicht=woche', 'Öffnungszeiten', 'öffnungszeiten ändern sprechzeiten telefonzeiten wochentage'],
        ['Feiertage', '/verwaltung/zeiten?ansicht=feiertage', 'Öffnungszeiten', 'feiertag bundesland brückentag'],
        ['Vertretungspraxen', '/verwaltung/zeiten?ansicht=praxen', 'Öffnungszeiten', 'vertretungspraxis vertretung urlaub hzv fax e-mail'],
        ['Vertretung anfragen', '/verwaltung/zeiten?ansicht=vertretung', 'Öffnungszeiten', 'vertretungsanfrage urlaub vertreten anfrage fax bogen'],
        ['Praxiskalender (Jahresplaner)', '/verwaltung/zeiten', 'Öffnungszeiten', 'kalender praxiskalender jahr vertreten vertretung jahresplaner nächste schließungen wie werden wir vertreten telefonansage anhören urlaubsansage homepage google angekommen übertragen'],
        ['Wir vertreten eine andere Praxis (eintragen)', '/verwaltung/zeiten?wir=1', 'Öffnungszeiten', 'vertreten vertretung andere praxis kollegen urlaub eintragen'],
        ['Praxiskalender: Monat (wer fehlt wann)', '/verwaltung/zeiten?zeit=monat', 'Öffnungszeiten', 'monat monatsansicht zeitstrahl team urlaub wer fehlt lehrpraxis abwesend übersicht'],
        ['Praxiskalender: Woche (Sprechzeiten)', '/verwaltung/zeiten?zeit=woche', 'Öffnungszeiten', 'woche wochenansicht wochenraster sprechzeiten uhrzeit zeitraster termine'],
        ['Bereitschaftsdienst', '/verwaltung/zeiten?ansicht=dienst', 'Öffnungszeiten', 'notdienst bereitschaft kvb wochenende feiertag heiligabend silvester 24.12. 31.12. jedes jahr jährlich wiederholen'],
        ['Schließung eintragen (Praxis geschlossen, Urlaub, Fortbildung)', '/verwaltung/zeiten?neu=1', 'Öffnungszeiten', 'praxisurlaub praxis geschlossen schließen zu sonderöffnung stundenweise'],
        ['Praxisaushang (Aushang für die Tür)', '/verwaltung/zeiten?ansicht=aushang', 'Öffnungszeiten', 'aushang pdf drucken urlaub schild anzahl ausdrucke stück exemplare kopien'],
    ];

    /** Suche der Seitenleiste: weitere Ziele der Basis (Reiter, Einstellungen) als [Titel, Pfad, Ort, Suchwörter]; nur für Basis-Admins. */
    private const SUCHE_BASIS = [
        ['Startseite', '/', '', 'start übersicht morgenübersicht heute mein überblick'],
        ['Einrichtung (offene Punkte)', '/verwaltung/einrichtung', 'Startseite', 'einrichtung offene punkte überblick checkliste'],
        ...self::SUCHE_ZEITEN,
        ['Benutzer anlegen', '/verwaltung/benutzer/neu', 'Benutzer und Gruppen', 'mitarbeiter konto neu'],
        ['Rolle bei Hausbesuchen (NäPa, VERAH, Palliativmedizin)', '/verwaltung/benutzer', 'Benutzer und Gruppen', 'näpa verah genehmigung kvb palliativmedizin zusatzbezeichnung anlage 30 qualifikation qualifikationen geriatrie geri telemedizin rolle hausbesuch nichtärztliche praxisassistentin versorgungsassistentin 40-stunden-kurs besucht von'],
        ['Gruppe hinzufügen', '/verwaltung/gruppen?neu=1', 'Benutzer und Gruppen', 'rolle rechte mfa arzt'],
        ['Zuständigkeiten (Impfungen, DMP, Abrechnung)', '/verwaltung/zustaendigkeiten', 'Benutzer und Gruppen', 'zuständig zuständigkeit funktion funktionen wer macht was impfmanagement dmp chroniker abrechnung praxismanagement verantwortlich vertretung listen'],
        ['Ärztliche Vertretung: Briefe und Rückfragen', '/verwaltung/vertretung', 'Benutzer und Gruppen', 'vertretung vertreten arzt ärztin abwesend urlaub krank vidieren rückfragen rücksprache briefe wer vertritt wen'],
        ['Drucker hinzufügen', '/verwaltung/drucker?neu=1#neu', 'Drucker', 'neuer drucker anschließen anlegen'],
        ['Virtuelle Drucker','/verwaltung/drucker?bereich=virtuell', 'Drucker', 'vkasse vtermine vfax ipp'],
        ['Wofür welcher Drucker? Papierbreite Bondrucker', '/verwaltung/drucker?bereich=zuordnung', 'Drucker', 'zuordnung bon beleg papier 58 80 rolle'],
        ['Eigener Drucker für einen PC (Anmeldung, Sprechzimmer)', '/hilfe/arbeitsplatz#pc-drucker', 'Arbeitsplätze', 'drucker bondrucker praxisdrucker etikettendrucker zweiter mehrere zwei je pc arbeitsplatz anmeldung anmeldeplatz zuordnen zuordnung'],
        ['Etikettendrucker (Größe der Etiketten)', '/verwaltung/drucker?bereich=zuordnung', 'Drucker', 'etikett etiketten label aufkleber zebra größe dpi'],
        ['Druckaufträge', '/verwaltung/drucker?bereich=auftraege', 'Drucker', 'warteschlange abbrechen'],
        ['Kontodaten, IBAN', '/verwaltung/praxis?bereich=konto', 'Praxisdaten', 'bank überweisung bic kontoinhaber'],
        ['Steuernummer, Kleinunternehmer', '/verwaltung/praxis?bereich=steuer', 'Praxisdaten', 'ust umsatzsteuer'],
        ['Name und Anschrift der Praxis', '/verwaltung/praxis', 'Praxisdaten', 'adresse praxisname'],
        ['Internetadressen: Homepage, Impressum, Datenschutz, Terminbuchung', '/verwaltung/praxis?bereich=internet', 'Praxisdaten', 'internet adresse url link webseite website homepage impressum datenschutzerklärung online termin terminbuchung'],
        ['Praxislogo für Briefkopf', '/verwaltung/praxis#logo', 'Praxisdaten', 'logo briefkopf bild kopf pdf befund'],
        ['Handy oder Tablet verbinden (QR-Code)', '/hilfe/arbeitsplatz#handy', 'Arbeitsplätze', 'handy tablet iphone ipad android smartphone app zertifikat vertrauen home-bildschirm startbildschirm qr-code warnung nicht sicher mobil'],
        ['Zertifikat herunterladen (PC von Hand)', '/hilfe/arbeitsplatz?einrichten=zertifikat#zertifikat', 'Arbeitsplätze', 'zertifikat ca crt windows mac firefox chrome nicht sicher warnung vertrauen stammzertifikat fingerabdruck'],
        ['PC einrichten (Paket, Agent)', '/hilfe/arbeitsplatz?einrichten=1', 'Arbeitsplätze', 'arbeitsplatz starter setup zertifikat windows mac pc rechner agent installieren drucker einrichten'],
        ['Bereiche (Empfang, Labor …)', '/hilfe/arbeitsplatz?ansicht=bereiche', 'Arbeitsplätze', 'bereich bereiche empfang labor arbeitsplatz arbeitsplaetze raum zimmer farbe dienstplan aufgaben'],
        ['Bereich und Telefon je PC', '/hilfe/arbeitsplatz#zuordnung', 'Arbeitsplätze', 'pc telefon nebenstelle zuordnen bereich rechner hot desking mein telefon softphone headset homeoffice mac als telefon fenster anruf popup warteschlange letzte anrufer'],
        ['Notfallruf an alle PCs (Probealarm, Räume, Protokoll)', '/hilfe/arbeitsplatz?ansicht=notruf', 'Arbeitsplätze', 'notfall notruf alarm hilfe rufen hilferuf probealarm leise still bedrohung überfall panikknopf 112 110 raum räume'],
        ['Servername', '/verwaltung/server', 'Server', 'name adresse dns router'],
        ['Server-Zustand (Prozessor, Speicher, Festplatte)', '/verwaltung/server?bereich=zustand', 'Server', 'auslastung platte ram'],
        ['Speicherplatz und Aufräumen', '/verwaltung/server?bereich=zustand#platz', 'Server', 'speicherplatz aufräumen platz platte voll festplatte ssd vm wächst größer trim cache alte versionen löschen verschleiß'],
        ['Neu starten (Dienste, Server)', '/verwaltung/server?bereich=neustart', 'Server', 'neustart reboot'],
        ['Uhrzeit des Servers stellen', '/verwaltung/server?bereich=zustand#server-uhr', 'Server', 'uhr zeit zeitserver ntp authenticator code falsch'],
        ['Zwei-Faktor für Admins verlangen', '/verwaltung/sicherheit?bereich=zugang', 'Sicherheit', 'authenticator otp pflicht zwei faktor 2fa'],
        ['T2med: FHIR-Verbindung, Schlüssel', '/verwaltung/t2med', 'T2med', 'api key schlüssel fhir'],
        ['T2med-API freischalten (Code)', '/verwaltung/t2med#t2med-api', 'T2med', 'api fhir gesperrt ausgegraut grau code freischalten freigabe sperre device flow'],
        ['T2med: GDT, Akte öffnen', '/verwaltung/t2med?reiter=gdt', 'T2med', 'gdt akte gerätedatei geräteverwaltung import export json download'],
        ['T2med: Rückfrage vor neuen Kontaktdaten', '/verwaltung/t2med', 'T2med', 'kontaktdaten telefonnummer handynummer email adresse überschreiben ersetzen rückfrage abschalten versionsnummer'],
        ['T2med: Zugang je Modul (FHIR, ohne Aufruf, GDT)', '/verwaltung/t2med?reiter=zugang', 'T2med', 'zugang gdt fhir ohne aufruf freigabe geraet geraetedatei import json'],
        ['T2med: Drittanbieter, Aufrufadressen', '/verwaltung/t2med?reiter=drittanbieter', 'T2med', 'aufruf adresse drittanbieter fhir url'],
        ['T2med: Patientenübersicht mit einem Klick aus der Akte', '/verwaltung/t2med?reiter=drittanbieter', 'T2med', 'patientenübersicht aus t2med öffnen knopf akte telefon-patient deep link aufruf übersicht patient'],
        ['T2med: Was kommt woher? (Sicherung, FHIR, GDT, Datei)', '/verwaltung/t2med#woher', 'T2med', 'quelle quellen woher kommen die daten aus der sicherung per fhir per gdt aus einer datei von hand unterschied übersicht an aus'],
        ['T2med: Stand der Zahlen aus der Sicherung (gelesen, nicht geklappt)', '/verwaltung/t2med?reiter=auswertung#lesen', 'T2med', 'alles jetzt lesen stand dauer wie lange dauert der abgleich keine patienten angezeigt erfolgsmeldung fehlermeldung wartet liest gerade zuletzt gelesen nicht geklappt'],
        ['T2med: Fenster „Offene Ziffern“ am PC', '/verwaltung/t2med?reiter=auswertung#fenster', 'T2med', 'offene ziffern fenster popup abrechnung heute ansprechen klick in t2med ohne klick ist da hinweise patient'],
        ['T2med: Medikamente und Impfungen aus der Akte', '/verwaltung/t2med#akte-lesen', 'T2med', 'medikationsplan medikamentenplan medikamente tabletten impfungen impfung akte lesen eakte testpatient freigabe anlage 2 hausbesuch patientenübersicht'],
        ['T2med: Akte probelesen (Testpatient)', '/verwaltung/t2med#probelesen', 'T2med', 'akte lesen eakte probe testpatient medikationsplan impfungen aufbau fhir'],
        ['T2med: Patientenverzeichnis jede Nacht abgleichen', '/verwaltung/t2med?reiter=auswertung#verzeichnis', 'T2med', 'patientenverzeichnis abgleich abgleichen synchronisieren sicherung datensicherung hzv vertrag verstorben sterbedatum anschrift adresse automatisch nachts patientenliste einlesen'],
        ['T2med: Altpatienten auslassen (welche Patienten ins Verzeichnis kommen)', '/verwaltung/t2med?reiter=auswertung#auswahl', 'T2med', 'altpatienten alte patienten karteileichen vorgänger auslassen ausschließen filter auswahl abrechnungsziffer seit datum arzt kürzel entfernen patientenverzeichnis abgleich'],
        ['T2med: Hinweise je Patient einschalten (Abrechnung prüfen)', '/verwaltung/t2med?reiter=auswertung#hinweise', 'T2med', 'hinweise patienten abrechnung vergessene ziffern sicherung datensicherung einschalten ausschalten löschen'],
        ['T2med: Zahlen aus der Sicherung einschalten (Auswertung ohne Dateien)', '/verwaltung/t2med?reiter=auswertung', 'T2med', 'sicherung datensicherung zahlen aus t2med auswertung statistik automatisch einlesen agent t2med-server summen einschalten ausschalten'],
        ['T2med: Zuordnung laden oder hochladen (Zahlen aus T2med)', '/verwaltung/t2med?reiter=auswertung#zuordnung', 'T2med', 'zuordnung zuordnungsdatei datei json laden hochladen importieren einlesen hineinziehen von hand neue fassung lizenzserver t2med-server einspielen aufbau geändert zahlen aus t2med'],
        ['T2med-Server: Agent und Zuordnung von selbst einspielen', '/verwaltung/t2med?reiter=auswertung#zuordnung', 'T2med', 'agent update aktualisieren ohne bestätigung automatisch automatische updates von selbst einspielen zuordnungsdatei zuordnung schalter t2med-server neue version'],
        ['Freischaltung und Forum (Anfrage, Code)', '/verwaltung/verbindungen?v=freischaltung', 'Verbindungen', 'forum praxisherz forum community austausch anmelden freischaltung freischalten freigeschaltet anfragen anfrage antrag code eingeben zuordnung zuordnungsdatei zusatzinhalte zusatzinhalt zusatz regelpaket regelpakete abrechnungsregeln hzv vertrag verträge kv bayern scores laden investor bestätigen angaben löschen herausgeber hersteller'],
        ['T2med: Ordner der Datensicherung und Uhrzeiten (Zahlen aus T2med)', '/verwaltung/t2med?reiter=auswertung#datensicherung', 'T2med', 'datensicherung sicherung ordner pfad leseprogramm uhrzeit sicherungszeiten backup t2med-server suchen zahlen aus t2med nicht gefunden'],
        ['T2med: Funktionsleiste', '/verwaltung/t2med?reiter=funktionsleiste', 'T2med', 'knopf aktion leiste'],
        ['E-Mail-Adressen: senden und empfangen', '/verwaltung/verbindungen?v=mail', 'Verbindungen', 'mail email e-mail smtp imap pop3 gmail absender postfach versand empfang abrufen efax app-passwort'],
        ['KIM-Adresse: empfangen und senden', '/verwaltung/verbindungen?v=kim', 'Verbindungen', 'kim clientmodul kv.dox konnektor arztbrief earztbrief mandant arbeitsplatz pop3 smtp zertifikat'],
        ['KIM: Konnektor und Suche im KIM-Verzeichnis', '/verwaltung/verbindungen?v=kim#kim-konnektor', 'Verbindungen', 'kim konnektor ldap ldaps ldap-proxy vzd verzeichnisdienst kim-verzeichnis kim-adresse suchen client-zertifikat p12 pkcs12 port 636 389 telematik ti'],
        ['KIM-Filter für T2med', '/verwaltung/verbindungen?v=kim#kim-filter', 'Verbindungen', 'kim filter kimfilter t2med doppelt arztbrief earztbrief durchreichen zurückhalten abruf clientmodul pop3 smtp fingerprint zertifikat 11995 11465'],
        ['Welche E-Mail-Adresse verschickt was', '/verwaltung/verbindungen?v=mail#mail-wahl', 'Verbindungen', 'absender absenderadresse mehrere emailadressen zweite adresse systemmails standard fragebogen von welcher adresse'],
        ['SMS (seven.io, eigenes Handy oder USB-Stick)', '/verwaltung/verbindungen?v=sms', 'Verbindungen', 'sms guthaben flat flatrate simkarte sim karte handy android stick surfstick huawei brovi quectel modem empfangen antworten kurznachricht'],
        ['Guthaben-Warnung (seven.io, Letterxpress)', '/verwaltung/verbindungen?v=grenzen#guthaben', 'Verbindungen', 'guthaben schwelle aufladen warnung limit letterxpress seven sms briefe'],
        ['Letterxpress (Briefversand)', '/verwaltung/verbindungen?v=letterxpress', 'Verbindungen', 'post brief'],
        ['Übersetzung (DeepL)', '/verwaltung/verbindungen?v=uebersetzung', 'Verbindungen', 'deepl sprache'],
        ['Auftragsverarbeitung (AVV)', '/verwaltung/verbindungen', 'Verbindungen', 'avv auftragsverarbeitung vertrag dsgvo datenschutz art 28'],
        ['KI-Anbieter', '/verwaltung/verbindungen?v=ki', 'Verbindungen', 'ki künstliche intelligenz openai ionos stackit noirdoc chatgpt llm ollama sprachmodell zusammenfassung gleichzeitige anfragen plätze slots parallel ki-server ki-rechner whisper'],
        ['Netzwerkspeicher (NAS)', '/verwaltung/verbindungen?v=ablage', 'Verbindungen', 'nas sftp smb ablage'],
        ['Google-Unternehmensprofil', '/verwaltung/verbindungen?v=google', 'Verbindungen', 'google maps öffnungszeiten'],
        ['Dienst hinzufügen (Anmeldung über Praxisherz)', '/verwaltung/sso?neu=1', 'Dienste', 'oidc sso openid'],
        ['Sicherung: Protokoll', '/verwaltung/sicherung?ansicht=protokoll', 'Sicherung', 'backup protokoll'],
        ['Datensicherung: Zeitplan, Wiederherstellen, Schlüsselblatt', '/verwaltung/sicherung', 'Sicherung', 'backup restic wiederherstellung export einstellungen datensicherung nas uhrzeit aufbewahrung benachrichtigung'],
        ['Sicherung: Onlinespeicher (zweite Sicherung)', '/verwaltung/sicherung#online', 'Sicherung', 'cloud online speicher onlinespeicher wolke s3 bucket hetzner storage box storagebox sftp ionos synology c2 ausser haus extern zweite sicherung backup'],
        ['Updates: Kanal (Beta/Stabil), Signaturprüfung', '/verwaltung/updates', 'Updates', 'beta stabil version aktualisieren aktualisierung vorabversion'],
        ['Lizenz (Open Source)', '/verwaltung/lizenz', 'Updates', 'lizenz mit open source quelltext github kostenlos kosten lizenzschlüssel schlüssel zuordnung'],
        ['Updates: Protokoll', '/verwaltung/updates?ansicht=protokoll', 'Updates', 'protokoll'],
        ['Module: Protokoll', '/verwaltung/module?ansicht=protokoll', 'Module', 'protokoll installieren'],
        ['Schutz prüfen (Ampelliste)', '/verwaltung/sicherheit?bereich=schutz', 'Sicherheit', 'schutz prüfen sicherheit ampel sicherheitslücke verschlüsselt bitlocker festplatte verdacht angriff gehackt datenpanne'],
        ['Sicherheitsupdates von selbst einspielen', '/verwaltung/updates#sicherheit', 'Updates', 'sicherheitsupdate sicherheitsupdates automatisch selbst einspielen lücke'],
        ['Neustart nach Sicherheitsupdates: sofort, nachts, nie', '/verwaltung/server?bereich=neustart#sicherheitsupdates', 'Server', 'neustart automatisch nachts ankündigung verschieben ubuntu'],
        ['Sicherheitslücke melden', '/verwaltung/sicherheit?bereich=schutz#luecke', 'Sicherheit', 'sicherheitslücke schwachstelle lücke melden security github kontaktformular meldung'],
        ['Virenschutz einrichten', '/verwaltung/sicherheit?bereich=viren', 'Sicherheit', 'viren virus virenscanner clamav trojaner schadprogramm anhänge e-mail prüfen plugin'],
        ['Löschfristen ansehen und ändern, Platzbedarf', '/verwaltung/uebersichten', 'Übersichten', 'löschfristen tage monate speicherplatz platz platzbedarf unbegrenzt kürzer länger hausbesuche ausdrucke kontaktliste notfallruf karten schließungen was wird wann löschen gelöscht aufbewahrung aufbewahren wie lange datenschutz dsgvo frist papierkorb'],
        ['KI: Welche Aufgabe nutzt welchen Anbieter?', '/verwaltung/uebersichten?ansicht=ki', 'Übersichten', 'ki anbieter modell extern datenschutz künstliche intelligenz zustimmung'],
        ['Wer bekommt welche E-Mail?', '/verwaltung/uebersichten?ansicht=mails', 'Übersichten', 'e-mail benachrichtigung benachrichtigungen empfänger warnung meldung automatisch'],
        ['Firewall', '/verwaltung/sicherheit?bereich=firewall', 'Sicherheit', 'netze netzwerk ports port 631 freigeben zugriff'],
        ['Zugang, Abmeldezeiten', '/verwaltung/sicherheit?bereich=zugang', 'Sicherheit', 'sitzung abmelden zeit automatisch abmeldung dauer untätig inaktiv timeout gemerkte geräte'],
        ['Benutzer wechseln: Personen auf der Anmeldeseite', '/verwaltung/sicherheit?bereich=zugang', 'Sicherheit', 'wechseln kacheln wer arbeitet jetzt anmeldeseite namen merken personen'],
        ['Mitarbeiterkarten (Anmeldung mit Karte)', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'karte rfid nfc chip kartenleser leser anmelden anlernen desfire ausweis'],
        ['Sichtschutz: Bildschirm verdecken, wenn die Karte abgenommen wird', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'sichtschutz blickschutz bildschirm verdecken abdecken schwarz dunkel uhrzeit praxisfarbe datenschutz'],
        ['Sichtschutz: Abmelden und Herunterfahren je PC', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'abmelden herunterfahren ausschalten pc windows benutzer abmelden schaltfläche knopf sichtschutz sperrbildschirm feierabend'],
        ['Sichtschutz: Ausstempeln und Pause beginnen', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'ausstempeln pause stempeln sichtschutz sperrbildschirm karte zeiterfassung gehen feierabend mittagspause'],
        ['Rechner sperren beim Abnehmen der Karte (Verzögerung)', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'sperren pc sperre windows verzögerung minuten sekunden bildschirmsperre'],
        ['T2med-Anmeldung mit der Karte (automatisch anmelden)', '/verwaltung/sicherheit?bereich=karte#karten-t2med', 'Sicherheit', 't2med anmelden anmeldung automatisch karte mitarbeiterkarte anmeldefenster fenstertitel passwort eintippen'],
        ['Passwort zusätzlich zur Karte', '/verwaltung/sicherheit?bereich=karte', 'Sicherheit', 'karte passwort zweiter faktor'],
        ['Einrichtungsassistent', '/verwaltung/assistent', 'Einrichtung', 'assistent erste schritte einrichten wizard anfang'],
        ['Hilfe mit Claude', '/verwaltung/sicherheit?bereich=diagnose#claude', 'Sicherheit', 'hilfe support chat ki claude frage anleitung'],
        ['Diagnose-Paket', '/verwaltung/sicherheit?bereich=diagnose', 'Sicherheit', 'diagnose fehler hilfe support stoerung protokoll'],
        ['Ausführliches Protokoll (Fehlersuche)', '/verwaltung/sicherheit?bereich=diagnose#ausfuehrlich', 'Sicherheit', 'protokoll journal journald log debug debugmodus ausführlich fehlersuche systemprotokoll'],
        ['Passwortregeln', '/verwaltung/sicherheit?bereich=passwoerter', 'Sicherheit', 'passwort mindestlänge stärke'],
        ['Protokoll (Anmeldungen und Änderungen)', '/verwaltung/sicherheit?bereich=protokoll', 'Sicherheit', 'audit log'],
    ];

    /** Suche der Seitenleiste: Einstellungen des eigenen Kontos (für alle Konten). Sprungziele #k-… sind die Ausklappzeilen von „Mein Konto“. */
    private const SUCHE_KONTO = [
        ['Einführungstour starten', '/?tour=1', 'Start', 'tour einführung einfuehrung rundgang hilfe erklärung anleitung erste schritte neu hier wo ist was'],
        ['Ton bei Neuem (ein/aus)', '/konto#hinweise', 'Mein Konto', 'ton töne klang signal geräusch laut leise stumm piepen benachrichtigung hinweis hinweise fax anruf'],
        ['Praxisherz als App auf Handy oder Tablet', '/hilfe/handy', 'Anleitung', 'iphone ipad android symbol startbildschirm'],
        ['Passwort ändern', '/konto#k-passwort', 'Mein Konto', 'kennwort passwort neu'],
        ['E-Mail-Adresse', '/konto#k-email', 'Mein Konto', 'mail email adresse bestätigen passwort vergessen'],
        ['Handynummer', '/konto#k-handy', 'Mein Konto', 'handy handynummer mobil mobilnummer telefon telefonnummer nummer kontakt erreichbar'],
        ['Authenticator-App (zweiter Faktor)', '/konto#k-otp', 'Mein Konto', 'authenticator totp code zwei faktor 2fa wiederherstellungscodes'],
        ['Passkeys (Anmelden ohne Passwort)', '/konto#k-passkeys', 'Mein Konto', 'passkey fingerabdruck gesicht pin schlüssel'],
        ['Gemerkte Geräte', '/konto#k-geraete', 'Mein Konto', 'gerät angemeldet bleiben abmelden überall'],
        ['Mein Arbeitsplatz (dieser PC)', '/konto#arbeitsplatz', 'Mein Konto', 'arbeitsplatz pc rechner akte öffnen telefon'],
        ['Heute woanders drucken (dieser PC)', '/konto#drucken', 'Mein Konto', 'drucker drucken anderer woanders ausweichen papierstau defekt störung bondrucker praxisdrucker heute'],
        ['Name und Bild', '/konto', 'Mein Konto', 'anzeigename avatar profil name ändern'],
        ['T2med-Anmeldung mit Karte', '/konto#k-t2med', 'Mein Konto', 't2med anmelden anmeldung karte mitarbeiterkarte automatisch passwort benutzername hinterlegen login'],
        ['Meine Farbe', '/konto#k-farbe', 'Mein Konto', 'farbe avatar farbig seitenleiste angemeldet wer ist angemeldet'],
    ];

    /**
     * Wörter für die erste Seite eines Moduls: Modul → [Rechte, von denen eines genügt ('' = keines nötig), Alltagswörter für das, was man dort tut].
     * In der Suche zählen sie wie der Titel. Was eine eigene Seite hat (Dienstplan, Urlaub), gehört zu SUCHE_MODULE, sonst steht die erste Seite davor.
     */
    private const SUCHE_START = [
        'kalender' => ['kalender', 'termin termine terminkalender sprechstunde heute wer wartet wartezimmer absagen verlegen akuttermin tagesliste'],
        'dokumente' => ['eingang', 'dokument posteingang post brief briefe arztbrief befund befunde scan einscannen neues fax faxe faxeingang angekommen zuordnen hochladen'],
        'kasse' => ['kassieren', 'kassieren bezahlen bar karte kartenzahlung zahlung rechnung privatrechnung verschicken quittung igel verkaufen einnahmen tageseinnahmen tagesabschluss kassenabschluss'],
        'telefon' => ['vorgaenge', 'anliegen rückruf zurückrufen rezept bestellt überweisung überweisungswunsch krankschreibung anruf anrufen anrufbeantworter'],
        'fragebogen' => ['lesen einladen', 'fragebögen anamnese anamnesebogen aufnahmebogen ausgefüllt schicken qr-code'],
        'personal' => ['', 'stempeln einstempeln ausstempeln kommen gehen pause arbeitszeit zeiterfassung'],
        'signatur' => ['', 'unterschrift unterschreiben unterschriftenpad pad aufklärung einwilligung'],
        'sono' => ['auftrag befund', 'ultraschall sonographie sonografie echo untersuchung'],
        'doku' => ['aufnehmen', 'gespräch aufnehmen diktieren diktat sprachaufnahme'],
        'tasks' => ['', 'aufgabe heute abhaken erledigen checkliste putzplan'],
        'qm' => ['', 'qualitätsmanagement'],
        'homepage' => ['', 'mitteilung neuigkeit ankündigung webseite website'],
        'auswertung' => ['ansehen', 'abrechnung umsatz statistik honorar ziffern'],
    ];

    /**
     * Suche der Seitenleiste: Unterseiten der Module je Modul-ID als [Titel, Unterpfad, Suchwörter] und – wo es eine Suche im Modul gibt –
     * 'vorgaenge' => [Bezeichnung, Unterpfad mit %s für den Suchtext]. Die Basis kennt keine Patientendaten: Vorgänge sucht das Modul selbst.
     */
    private const SUCHE_MODULE = [
        'auswertung' => ['seiten' => [['Abrechnung prüfen: Patienten mit Hinweisen', 'patienten', 'patienten prüfen abrechnung hinweis vergessen vergessene ziffer gestrichen fehlt chronikerpauschale geriatrie palliativ z51.5 0001 0003 03220'], ['Ziffern suchen: bei wem steht noch nichts?', 'patienten/suche', 'ziffer suchen offen dieses quartal geriatrie 03360 03362 früher abgerechnet möglich patientenliste'],
            ['Offene Hinweise je Regel', 'patienten/uebersicht', 'hinweise je regel betrag nachtrag prüfen gestrichen potenzial anzahl patienten sortieren'], ['Ziffern, die Sie noch nie abgerechnet haben', 'patienten/uebersicht#nochnie', 'noch nie abgerechnet neue ziffer ziffern ungenutzt machen wir nicht potenzial'],
            ['In unserer Praxis nicht benutzt: Ziffern ausblenden', 'einstellungen#ziffern-aus', 'ziffer ziffern ausblenden abschalten ausschalten nicht benutzt machen wir nicht vorschlag vorschläge wieder einschalten schalter'],
            ['KV und HZV im Vergleich: Patienten ohne HZV', 'patienten/listen?l=kandidat', 'hzv vergleich unterschied mehr hzv möglich nicht eingeschrieben einschreiben hausarztvertrag lohnt sich kv betrag je patient'],
            ['HZV-Vertretung vergessen: Ziffern bei der KV', 'patienten', 'hzv vertretung vergessen vertreterpauschale 0004 falsche ebm ziffern andere praxis hausarztvertrag warnung'],
            ['Offene Impfungen suchen', 'patienten/suche#impfungen', 'impfung impfungen offen fehlt gürtelrose zoster pneumokokken rsv grippe corona hpv meningokokken'],
            ['Chroniker und HZV-Patienten, die noch nicht da waren', 'patienten/listen', 'chroniker drucken csv nicht da liste hzv ohne kontakt eingeschrieben hzv möglich einschreiben dmp dokumentation fällig'], ['DMP ohne Termin: einladen oder anrufen', 'dmp', 'dmp ohne termin dmp einladen dmp anrufen dmp patienten dmp dokumentation fehlt disease management kontrolltermin einbestellen diabetes khk asthma copd osteoporose jedes 2. quartal todoliste letzte gelegenheit blutabnahme fragebogen quartal'],
            ['Liste der Datenstelle einlesen', 'dmp#datenstelle', 'reminder datenstelle dmp-datenstelle pdf einlesen hochladen liste ausschreibung droht zuordnen dmp erinnerung'], ['DMP abschicken und nachreichen', 'dmp?r=ab', 'nachreichen nachgereicht teilnahmeerklärung erstdokumentation fehlt nicht bezahlt nicht angekommen dmp dokumentation abschicken verschicken versand kim datenstelle quittung fehler korrekturzeit frist einreichen'], ['Will kein DMP: vermerken, ansehen, zurücknehmen', 'dmp?s=nein', 'will kein dmp möchte kein dmp dmp ablehnen abgelehnt dmp ausblenden nicht mehr fragen nicht mehr einladen dmp austritt teilnahme beendet'], ['DMP ansprechen: Diagnose passt zu einem Programm', 'dmp?r=kandidaten', 'dmp einschreiben einschreibung teilnahme teilnahmeerklärung neu kandidaten ansprechen diabetes asthma copd khk osteoporose herzinsuffizienz brustkrebs'],
            ['Vertretungspatient: keine Fragen zu DMP und Chroniker H', 'patienten', 'vertretung vertretungspatient markieren kein dmp chronikerziffer h fremder patient andere praxis'],
            ['DMP: Fristen, Terminart, Fragebogen, von selbst einladen','einstellungen#dmp', 'dmp einstellungen reserve frist terminart fragebogen blutabnahme von selbst automatisch einladen gruppe je woche zahl zähler'], ['Nachmelden und prüfen (von KV oder HZV nicht bezahlt)', 'patienten/nachmelden', 'nachmelden nachmeldung nachreichen richtigstellung richtigstellungsmitteilung gestrichen kv hzv chroniker gestrichen chronikerpauschale gestrichen abgelehnt nicht bezahlt fehlerhafte einschreibung prüfen kontakte frist'], ['Abrechnungsregeln für Hinweise', 'patienten/regeln', 'regel regeln quelle ausschalten nicht prüfbar genehmigung qualifikation dmp ziffern wegegeld'],
            ['Auswertung der Abrechnung (Übersicht)', 'uebersicht', 'überblick kennzahlen fallwert euro je patient je kassenpatient hzv-anteil hzv quote chronikerquote diagramm acht quartale fachgruppe durchschnitt vorher nachher excel pdf beträge ausblenden auswertung controlling statistik abrechnung quartal vergleich vorjahr ziffern weniger mehr kv ebm hzv goä umsatz summe'], ['Ziffern', 'ziffern', 'ziffer ziffern gop ebm goä hzv leistung anzahl verlauf vertrag aok bkk tk ersatzkassen igel'], ['Vergleich mit der Fachgruppe (Auffälligkeit)', 'ziffern?ansicht=vergleich', 'fachgruppe vergleich prüfgruppe durchschnitt auffällig auffälligkeit wirtschaftlichkeitsprüfung auswahlliste prüfungsstelle hw0021 hw0024 häufigkeitsstatistik gesamtübersicht warnung rot gelb leistungsgruppe altersstruktur'],
            ['Umsatz über acht Quartale', 'uebersicht?ansicht=umsatz', 'umsatz verlauf honorar einnahmen fallwert kv fallwert hzv noch nicht drin dazu kommt voraussichtlich zahlen aus t2med ohne zuschläge vorher nachher marke tabelle'], ['Was hat sich verändert?', 'uebersicht?ansicht=veraenderungen', 'veränderungen veränderung weniger geworden mehr geworden das sollten sie ansehen das läuft gut nicht mehr dabei neu geprüft'], ['Ergänzte und fehlende Beträge', 'uebersicht?ansicht=praxis', 'ergänzt beträge unvollständig kein preis bekannt anders als t2med'],
            ['Prüfzeit je Tag (Kalender)', 'uebersicht?ansicht=grenzen#pruefzeit-tage', 'prüfzeit kalender tag tage tagesprofil zwölf stunden 12 stunden lange tage plausibilität'], ['Alter der Patienten', 'uebersicht?ansicht=praxis#alter', 'alter altersstruktur altersgruppen frauen männer geschlecht patienten statistik'],
            ['Vorsorge: nächste Gesundheitsuntersuchung für alle Eingeschriebenen vormerken', 'patienten/listen?l=vorsorge', 'gesundheitsuntersuchung check-up checkup vorsorge hautkrebs screening recall abstand jedes jahr alle zwei jahre hzv vormerken eingeschrieben 01732'], ['Palliativ: wer geführt wird und was offen ist', 'patienten/listen?l=palliativ', 'palliativ palliativpatienten z51.5 03370 03371 03372 03373 palliativziffer offen'],
            ['Grenzen: Gespräche, Psychosomatik, Video, Prüfzeit, HZV', 'ziffern?ansicht=grenzen', 'grenze obergrenze höchstbetrag deckel auszahlung aok hzv höchstzahl 03230 35100 35110 psychosomatik gespräch gesprächsbudget video 88220 prüfzeit stunden je arzt frei quote'], ['Honorarbescheide der HZV und der KV einlesen und vergleichen', 'bescheide', 'honorarbescheid bescheid bescheide mengenbegrenzung nachgeholt abrechnungsnachweis nachweis hävg hzv kvb kv honorarzusammenstellung prüfungsstelle auszahlung auszahlungsquote quotierung kürzung obergrenze richtigstellung richtigstellungsmitteilung berichtigung werte übernehmen eingeschriebene pdf hochladen 03060 pauschale zuschlag abzug prozent abweichung erfahrung voraussichtlich'], ['Statistik der Prüfungsstelle einlesen (PDF)', 'einlesen#pruefstelle', 'prüfungsstelle hw0021 hw0024 pdf häufigkeitsstatistik gesamtübersicht einlesen hochladen'],
            ['Leistungen über EBM und HZV zusammen', 'ziffern?ansicht=gruppen', 'geriatrie besuche impfungen vorsorge psychosomatik chroniker gruppe leistung zusammen ebm hzv'], ['Zahlen aus T2med (Datensicherung, Vergleich mit der Datei)', 'sicherung', 'zahlen aus t2med sicherung datensicherung automatisch lesen jetzt lesen vergleich geprüft summen agent'], ['Statistik aus T2med einlesen', 'einlesen', 'einlesen import csv export datei statistik ebm-ziffern goä-ziffern hzv quartal hochladen'],
            ['Zuschläge und Pauschalen (dazu kommt voraussichtlich)', 'zuschlaege', 'zuschläge zuschlag pauschale vorhaltepauschale 03040 03060 näpa verah laborbonus 32001 97009 ti-pauschale honorar schätzung grundpauschale hzv auszahlung'],
            ['Vorhaltepauschale: 10 Voraussetzungen', 'zuschlaege?ansicht=voraussetzungen', 'vorhaltepauschale voraussetzungen kriterien 03040 03041 03042 zuschlag randzeiten qualitätszirkel 99340 sicherstellung 97009'], ['Zahlen zum Quartal eintragen', 'zuschlaege?ansicht=zahlen', 'hzv eingeschriebene patienten mit kontakt impfungen zahlen quartal eintragen'], ['Offene Fragen zu den Zuschlägen (ja oder nein)', 'zuschlaege?ansicht=fragen', 'offene fragen angaben fehlen noch nicht drin verah pcm näpa psychosomatik telemedizin arriba siegel hausärzteverband gemeldet ja nein'],
            ['Ärzte und Qualifikationen (KV und HZV)', 'einstellungen#qualifikationen', 'dmp teilnahme genehmigung dmp-arzt qualifikation qualifikationen genehmigung genehmigungen arzt ärzte kv hzv hävg gemeldet nachmelden gültig ab haken chirotherapie akupunktur sonographie ultraschall langzeit-ekg belastungs-ekg hautkrebs-screening psychosomatik palliativ geriatrie näpa telemedizin arriba videosprechstunde qualitätsmerkmale praxispartner gerätegemeinschaft hzv teilnahme nimmt teil hzv-arzt'],
            ['Zuschläge der KV einstellen', 'einstellungen#zuschlaege', 'näpa laborbonus laborfallwert ti-pauschale randzeiten bag einwilligung vorhaltepauschale'], ['HZV-Pauschalen einstellen', 'einstellungen#hzvpauschalen', 'verah pcm telemedizin psychosomatik hausärzteverband hzv pauschale'], ['Beträge und Regelstand', 'einstellungen#betraege', 'regelstand regeln punktwert orientierungswert betrag beträge ändern geprüft aktuell'],
            ['Grenzen: Gespräche 03230, Psychosomatik, Prüfzeit', 'uebersicht?ansicht=grenzen', 'gesprächsvolumen gesprächsbudget 03230 35100 35110 höchstwert noch frei prüfzeit plausibilität tagesprofil quartalsprofil 780 stunden'], ['Prüfzeit je Arzt, eigener Vergleichswert', 'einstellungen#uebersicht', 'prüfzeit arzt fachgruppe vergleichswert honorarbescheid leistungskontrolle'],
            ['Regelpakete: Bundesland, Fachrichtung, HZV-Verträge', 'einstellungen#paket', 'regelpakete regeln zusatzinhalte fachrichtung hausarzt hzv bundesland land wechseln bayern paket vertrag verträge kv quelle stand'], ['Eigene Beträge je Ziffer', 'einstellungen#preise', 'preis preise betrag beträge fehlt unvollständig ziffer impfung impfziffer datenstamm eintragen'], ['Wann ein Hinweis kommt', 'einstellungen#hinweise', 'schwelle prozent mindestzahl starke änderung hinweis auswertung'],
            ['Kürzel aus T2med und Personen', 'einstellungen#personen', 'kürzel arztrolle arzt name zuordnen benutzer leistungskontrolle mfa'], ['Ziffergruppen', 'einstellungen#gruppen', 'ziffergruppe gruppe ziffern zuordnen leistung ändern'], ['Eingelesene Quartale löschen', 'einstellungen#aufbewahrung', 'löschfrist aufbewahrung quartal statistik löschen']]],
        'kasse' => ['seiten' => [['Vorgänge (Tag, Woche, Monat)', 'vorgaenge', 'zahlungen bezahlt storno stornieren rechnung duplikat tagesabschluss kassenabschluss ältere frühere zahlung export excel'], ['Noch in T2med buchen', 'vorgaenge?ansicht=buchen', 'buchen gebucht abhaken abgehakt nachbuchen t2med rechnung bezahlt offen vergessen haken'], ['IGeL und Leistungen', 'igel', 'leistung katalog goä preis anlegen ändern neu'], ['Zusatzwerte zur Blutabnahme (Laborpakete)', 'zusatzwerte', 'blutabnahme labor laborwerte blutwerte zusatzpakete paket blutbild vitamin d psa wunschleistung selbstzahler igel richtwert laborgemeinschaft gu plus gesundheitsuntersuchung omega 3 eisen ferritin schilddrüse tsh langzeitzucker hba1c mineralstoffe sport leber niere lipoprotein b12'],
            ['Wer sieht was: Zusatzwerte je Anlass', 'zusatzwerte?ansicht=anlaesse', 'wer sieht was anlass grund der blutabnahme zuordnen zuordnung pakete gesundheitsuntersuchung kinderwunsch sport beruf reise eigener anlass labor'], ['Beratung und Blutabnahme berechnen', 'zusatzwerte#gebuehren', 'blutabnahme beratung nr 1 250 faktor hzv kasse privat'], ['Vorschau: Zusatzwerte aus Sicht des Patienten', 'zusatzwerte?ansicht=vorschau', 'laborpakete blutabnahme summe patient auswahl'], ['Einstellungen', 'einstellungen', 'sumup kartenleser beleg bondrucker rechnungsnummer'], ['Automatisch in T2med eintragen (nach der Bezahlung)', 'einstellungen#s-fhir', 'automatisch akte t2med dokumentation dokumentieren rückschrieb zurückschreiben eintrag ohne klick zahlung'], ['Rechnungsversand (E-Mail, Post, Duplikat)', 'einstellungen#s-versand', 'rechnung versenden email mail verschlüsselt pdf zip passwort sms geburtsdatum sammelversand massenversand duplikat post brief versandweg'],
            ['Was gedruckt wird (Rechnung und Quittung nach der Zahlung)', 'einstellungen#s-drucken', 'rechnung drucken druck ausdrucken automatisch nach der zahlung vorher quittung beleg barzahlung kartenzahlung praxisdrucker bondrucker igel eigene'],
            ['Zahlungsart und Ablauf (nach der Zahlung)', 'einstellungen#s-ablauf', 'zahlungsart vorgewählt vorauswahl karte bar nächste rechnung weiter fertig ablauf bezahlen'], ['Höchstbetrag je Zahlung', 'einstellungen#s-app', 'grenze betrag limit höchstbetrag'], ['Überweisung (Verwendungszweck)', 'einstellungen#s-bank', 'überweisung verwendungszweck qr girocode'],
            ['Unterschriebener Vertrag: wie lange er gilt', 'einstellungen#s-ablauf', 'vertrag unterschrift gültig ungültig gültigkeit abgelaufen tage zeitraum serie jahr igel leistung ohne betrag signatur fragebogen'],
            ['Praxisdrucker der Kasse (A4)', 'einstellungen#s-office_printing', 'a4 testseite duplex beidseitig praxisdrucker'], ['Rechnungen im Netzwerkordner ablegen', 'einstellungen#s-invoice_export', 'ablage nas netzwerkspeicher pdf ordner'],
            ['Kartenzahlung (SumUp)', 'einstellungen#s-sumup', 'sumup kartenleser kartengerät terminal ec karte zahlung'], ['Beleg und Bondrucker', 'einstellungen#s-printing', 'bon beleg quittung drucken logo papier automatisch kartenzahlung barzahlung karte bar'],
            ['Buchhaltung (DATEV, Lexware Office)', 'einstellungen#s-buchhaltung', 'datev lexware export steuerberater buchungen'], ['Rechnungsvorlagen', 'einstellungen#s-vorlagen', 'vorlage rechnung erkennen rechteck nicht erkannt'], ['Rechnungen aus T2med übernehmen', 'einstellungen#s-invoice_inbox', 'rechnung eingang vkasse erkennen vorlage t2med'],
            ['Steuer und Rechnungsnummern', 'einstellungen#s-tax', 'steuer umsatzsteuer nummernkreis rechnungsnummer'], ['Briefe zur Bestätigung (Drucker vBriefversand)', 'briefe', 'brief post verschicken verwerfen bestätigen wartet letterxpress vbriefversand vorschau'], ['Briefversand (Per Post)', 'einstellungen#s-letterxpress', 'letterxpress post brief bestätigung bestätigen vbriefversand sofort'], ['E-Mail-Beleg', 'einstellungen#s-mail', 'mail beleg schicken']],
            'vorgaenge' => ['Rechnungen in der Kasse', '?suche=%s']],
        'signatur' => ['seiten' => [['Vorgänge', 'vorgaenge', 'unterschrift dokument archiv'], ['Vertrag für eine Leistung der Kasse (Editor)', 'editor', 'vertrag igel leistung kasse ziffer goä betrag preis vorlage zuordnen gilt für zeitraum serie sitzungen monate jahr'], ['Nicht in der Akte (Unterschriften)', 'vorgaenge?stand=akte', 'erneut ablegen ablage fehlgeschlagen nicht abgelegt t2med akte'], ['Vertrag für zusätzliche Laborwerte (Muster)', 'editor', 'laborwerte zusatzwerte blutabnahme vertrag muster labor rechnung igel'], ['Editor (Vorlagen)', 'editor', 'vorlage baustein platzhalter'], ['Einstellungen', 'einstellungen', 'pad signotec einwilligung'], ['Pads (Unterschriftenpads)', 'einstellungen#pads', 'pad signotec delta adresse suchen hinzufügen'], ['Stiftdaten im PDF (verschlüsselt), PDF öffnen', 'einstellungen#stiftdaten', 'stiftdaten biometrisch biometrie unterschrift bestritten schriftgutachten gutachten nachweis schlüsselblatt schlüssel verschlüsselt'], ['Pad-Software hochladen', 'einstellungen#pad', 'signotec bibliothek zip'],
            ['Einwilligungen (wie lange gültig)', 'einstellungen#einwilligungen', 'einwilligung monate ablauf gültig gültigkeit'], ['Drucken nach der Unterschrift', 'einstellungen#drucken', 'drucken drucker praxisdrucker ausdruck exemplar'],
            ['In die Akte nach mehr als 4 Stunden', 'einstellungen#ohne-akte', 't2med akte ablage ohne aufruf']],
            'vorgaenge' => ['Vorgänge der Signatur', 'vorgaenge?suche=%s']],
        'telefon' => ['seiten' => [['Telefonfenster (dieser Rechner ist das Telefon)', 'fenster', 'telefonieren am pc mac headset mikrofon lautsprecher klingeln softphone homeoffice probeanruf'], ['Rückruf aus der Warteschlange anbieten', 'einstellungen?b=ws-rueckruf', 'rückruf anbieten warteschlange zurückrufen lassen taste nicht warten wartezeit callback'], ['Letzte Anrufer', 'anrufe#tf-anrufer', 'anrufer heute wer hat angerufen verpasste anrufe anrufliste tagesliste aufgelegt'], ['Kurzer Verlauf je Patient (Aufbewahrung)', 'einstellungen?b=verlauf', 'verlauf patient übersicht historie erledigte anliegen anrufe aufbewahren löschen löschfrist monate'], ['Rückrufliste („Hat aufgelegt“)', 'einstellungen?b=rueckruf', 'rückruf verpasst aufgelegt nicht erreicht rückrufliste besetzt telefonzeiten'], ['Arzt fragen (am Anliegen)', '?bereich=neu', 'ärztin nachfragen rückfrage rücksprache'], ['Anliegen', '?bereich=neu', 'kurzfragebogen schicken vorgänge patient zurückrufen rückruf rezept termin rücksprache arzt fragen rückfrage e-mail-adresse speichern'], ['Einstellungen: Übersicht (was noch fehlt)', 'einstellungen?b=uebersicht', 'übersicht hinweise fehlt störung einrichtung stand'], ['Wählen am PC', 'einstellungen?b=pc', 'favoriten zwischenablage rechtsklick markierte nummer wählen tastenkürzel strg alt w agent symbol kurzwahl pc'], ['SMS an Patienten', 'sms', 'sms nachricht schreiben senden schicken verschicken rezept versandt kurznachricht handy text zeichen zeichenzahl länge anzahl'], ['Anrufe', 'anrufe', 'patient nummer anrufen wählen live'], ['Zustand der Anlage', 'anlage', 'leitungen angemeldet'],
            ['Warteschlange: wer angemeldet ist (Rufgruppen)', 'rufgruppen', 'warteschlange rufgruppen rufgruppe normal rot'], ['Klingeln gleichzeitig oder nacheinander', 'rufgruppen?b=reihenfolge', 'klingeln nacheinander gleichzeitig reihenfolge rufreihenfolge sekunden rufstufe weiterleiten der reihe nach'], ['Meine Rufgruppen folgen mir', 'rufgruppen#folgen', 'rufgruppe folgen arbeitsplatz platzwechsel hot desking normal rot klingeln'], ['Sprachablauf', 'sprachmenue', 'sprachmenü ansage telefonansage ändern wartemusik begrüßung tasten zeiten'], ['Statistik', 'statistik', 'auswertung'], ['Einstellungen', 'einstellungen', 'einstellungen leitung nebenstelle telefon sip rufnummern netz'],
                ['Rufnummern', 'einstellungen?b=rufnummern', 'nummer durchwahl direktdurchwahl direktwahl faxnummer zweck'], ['Leitungen (Anbieter)', 'einstellungen?b=leitungen', 'sip anbieter provider zugangsdaten registrierung'], ['Kanäle und Warteschlange', 'einstellungen?b=kanaele', 'gleichzeitig gespräche warten'],
                ['Netz', 'einstellungen?b=netz', 'ports rtp nat adresse'], ['Anrufe nach draußen (Leitung wählen)', 'einstellungen?b=ausgehend', 'ausgehend rauswählen leitung nummer anzeigen'], ['Fax-Leitung', 'einstellungen?b=fax', 'fax faxnummer t38 t.38 leitung kopfzeile'], ['Telefone (Nebenstellen)', 'einstellungen?b=telefone', 'nebenstelle apparat passwort mac annehmen am pc abheben auflegen ablehnen klick snom'], ['Wählen vom PC: Telefon wählt direkt (Telefon-Link aus T2med)', 'einstellungen?b=telefone', 'tel link anrufen t2med klick wählen direkt tapi cti selbst annehmen lautsprecher headset'], ['Warteschlange: beim Abmelden am PC abmelden', 'einstellungen?b=kanaele', 'warteschlange abmelden anmelden pc feierabend ausstempeln klingelt automatisch kanäle'], ['Tasten und Kurzwahlen (Snom)', 'einstellungen?b=alle', 'taste tasten kurzwahl kurzwahlen blf lampe besetztlampe snom funktionstaste warteschlange anmelden abmelden nicht stören ruhe dnd rufumleitung umleiten heranholen pickup parken parkplatz'], ['Anzeige und Telefonbuch der Telefone (Snom)', 'einstellungen?b=alle#toene', 'theme farbschema dunkel hell dark light design telefonbuch verzeichnis adressbuch privatpatient privat bild klingelton weiterverbinden transfer snom'], ['Firmware der Telefone', 'einstellungen?b=firmware', 'firmware snom update aktualisieren telefon software'], ['Einrichtung der Telefone', 'einstellungen?b=einrichtung', 'provisionierung automatisch einrichten erlauben snom neues telefon anschließen'],
                ['Sprachmenü und Stimme', 'einstellungen?b=sprachmenue', 'stimme sprachausgabe piper google kokoro ansagen erzeugen'], ['Aufnahme und Texterkennung', 'einstellungen?b=aufnahme', 'whisper aufnahme mitschnitt tonaufnahme transkript'],
                ['Name des Anrufers aus dem Verzeichnis', 'einstellungen?b=verzeichnis', 'patienten telefonbuch telefonverzeichnis t2med anrufername verzeichnis laden'], ['Ausfall des Telefons melden (E-Mail, SMS)', 'einstellungen?b=ausfall', 'telefon ausgefallen ausfall störung benachrichtigen benachrichtigung e-mail sms leitung weg'], ['Akte des Anrufers am PC', 'einstellungen?b=anrufakte', 'akte anrufer am pc öffnen fenster arbeitsplatz klingeln anruf patient auswahl agent'], ['KI-Zusammenfassung', 'einstellungen?b=ki', 'ki künstliche intelligenz openai chatgpt ionos zusammenfassung transkription llm ki-server ollama prompt modell datenschutz automatisch responses'],
                ['Einfacher Telefonablauf', 'sprachmenue?b=e-menue', 'ivr telefonmenü tasten rezept überweisung termin fachpersonal einfach ablauf'],
                ['Gespräch mit der KI am Telefon', 'einstellungen?b=live', 'ki gespräch live telefon assistent sprachassistent telefonassistent anrufer anliegen fragen roboter voicebot plätze'], ['Aufnahme ohne Whisper', 'einstellungen?b=aufnahme', 'whisper ohne aus transkription aufnahme sprachmodell'], ['Google-Stimme', 'einstellungen?b=sprachmenue', 'stimme google chirp hörprobe anhören vorschau sprecher sprachausgabe'], ['Krankschreibung am Telefon erfragen', 'sprachmenue?b=e-akut', 'krankschreibung au arbeitsunfähigkeit krankmeldung frage nach der buchung akuttermin buchen ansage taste'], ['Ansage bei geschlossener Praxis', 'sprachmenue?b=e-zu', 'vertretung bereitschaftsdienst kvb geschlossen wiederöffnung ansage'], ['Wartemusik', 'sprachmenue?b=ws-musik', 'musik warteschleife melodie mp3'], ['Mein Telefon', 'anrufe', 'eigenes telefon platz wählen hot desking'],
                ['Einstellungen: Rückfragen an Ärzte, Kurzantworten', 'rueckfragen', 'arzt rückfrage rücksprache kurzantwort kurzantworten antwort'], ['Anliegen selbst aufschreiben', '?bereich=neu&neu=1', 'neues anliegen notiz anlegen eintragen aufschreiben anruf notieren gesprächsnotiz telefonnotiz'], ['Einstellungen: Häufige Fragen an Ärzte', 'rueckfragen', 'vorgefertigte frage ohne termin folge der antwort'],
                ['Anliegen: Rezept fertig, Karte fehlt, Termin mitteilen, Nicht erreicht', '?bereich=neu', 'rezept ist fertig mit einem klick karte fehlt versichertenkarte termin mitteilen nicht erreicht noch mal anrufen versucht meine rückrufe rückruf selbst anrufen rückgängig'], ['Telefon- und Sprechzeiten in der Ansage', 'sprachmenue?b=zeiten', 'telefonzeiten sprechzeiten öffnungszeiten ansage'], ['Eintrag in die Akte (Kürzel)', 'rueckfragen?b=akte', 'akteneintrag kürzel ohne aufruf akte automatisch patient merken arbeitsplatz benutzer']],
            'vorgaenge' => ['Telefon-Anliegen', '?suche=%s']],
        'qm' => ['seiten' => [['Handbuch', 'handbuch', 'dokument ordner unterordner verschieben qep hygieneplan arbeitsanweisung anweisung nachlesen'], ['Patientenbefragung', 'befragung', 'bewertung patientenbewertung zufriedenheit feedback umfrage ziele ampel maßnahmen nachweis quartal patientenumfrage'], ['Kühlschrank (Temperaturen)', 'kuehlschrank', 'kühlschrank temperatur temperaturen impfstoff impfstoffe kühlkette medikamentenkühlschrank kühlschranktemperatur abweichung monatsnachweis nachweis csv messgerät fühler datenlogger thermometer'], ['Kühlschränke einrichten (Sollbereich, Absender)', 'kuehlschrank/einstellungen', 'kühlschrank einrichten einstellen sollbereich absender messgerät kennung toleranz aufbewahrung'], ['Fehler und Beschwerden', 'fehler', 'fehler beschwerde beschwerden cirs beinahefehler fehlerbuch beschwerdebuch zwischenfall risiko risikomanagement lernen maßnahme maßnahmen reklamation nachweis'], ['Fehler oder Beschwerde eintragen', 'fehler?neu=1', 'fehler beschwerde beinahefehler cirs melden eintragen ohne namen anonym zwischenfall'], ['Teambesprechung', 'besprechung', 'teambesprechung besprechung teamsitzung teammeeting sitzung meeting jour fixe termin themen tagesordnung vorführen beamer vertagen'], ['Thema für die Teambesprechung vorschlagen', 'besprechung#vorschlagen', 'thema vorschlagen vorschlag idee punkt teambesprechung besprechung tagesordnung'], ['Protokolle der Teambesprechung', 'besprechung?protokolle=1', 'protokoll protokolle teambesprechung besprechung beschlossen beschluss ergebnis nachlesen suchen'], ['Meine Aufgaben aus der Teambesprechung', 'besprechung#aufgaben', 'aufgabe aufgaben teambesprechung besprechung beschlossen'], ['Neues Dokument', 'neu', 'anlegen'], ['Import', 'import', 'word docx'],
            ['Schwarzes Brett', 'brett', 'schwarzes brett aushang mitteilung mitteilungen ankündigung info ans team gelesen'], ['Team-Ecke (Danke sagen, Frage der Woche)', 'teamecke', 'team-ecke teamecke danke danke-karte dankeschön lob frage der woche schätzfrage rätsel quiz stimmung spaßamt held des alltags teamziel belohnung steckbrief neu im team'], ['Diskussionen und Umfragen', 'diskussion', 'diskussion umfrage abstimmen abstimmung anonym thema mehrere sitzungen'],
            ['Notfall: Abläufe', 'notfall', 'notfall notfallplan reanimation anaphylaxie ablauf'], ['Gefährdungsbeurteilung', 'gefaehrdung', 'gefährdungsbeurteilung gefährdung arbeitsschutz risiko maßnahme mutterschutz berufsgenossenschaft bgw'],
            ['Interne Fortbildung (Lektionen)', 'fortbildung', 'fortbildung lektion lernen schulung unterweisung quiz wissenscheck video'], ['Einarbeitung (Lesepfade)', 'fortbildung/einarbeitung', 'einarbeitung einarbeiten lesepfad neue mitarbeiterin auszubildende'],
            ['Wer kann was', 'fortbildung/stand', 'nachweis nachweise fortbildung stand team qualifikation praxis bestätigen'], ['Wissen: Was heißt das für uns?', 'wissen', 'wissen neuigkeit neuigkeiten leitlinie hintergrund quelle'],
            ['Markierungen in T2med', 'wissen/markierungen', 'markierung markierungen pin pins symbol legende bedeutung t2med'], ['Wundbehandlung', 'wunde', 'wunde wundauflage verband exsudat pzn verbandmittel wundversorgung'],
            ['Wundstandard pflegen', 'wunde/bearbeiten', 'wunde wundauflage standard eintragen lieferbar'], ['T2med-Platzhalter', 'vorlagen', 'platzhalter brief briefvorlage odt t2med variable feld'],
            ['Einstellungen: Vier-Augen-Prinzip, Team-Ecke, Wundbehandlung', '#einstellungen', 'qm einschalten ausschalten abschalten selbst vidieren'],
            ['T2med-Vorlagen (Briefe)', 'vorlagen/briefe', 'briefvorlage vorlage odt t2med arztbrief bausteine'], ['T2med-Vorlage prüfen', 'vorlagen/pruefen', 'vorlage prüfen odt platzhalter fehler testseite']],
            'vorgaenge' => ['QM-Handbuch (Volltext)', 'handbuch?text=1&q=%s']],
        'homepage' => ['seiten' => [['Öffnungszeiten-Karte und Liste der Praxisurlaube', 'oeffnungszeiten', 'karte kurzcode urlaub urlaube urlaubsliste praxisurlaub textschnipsel shortcode'], ['Einstellungen', 'einrichtung', 'einrichtung wordpress plugin schlüssel adresse übertragung'], ['Online-Anfrage (Rezept, Überweisung)', 'einrichtung#anfrage', 'anfrage formular rezept überweisung spamschutz urlaub urlaubshinweis praxis geschlossen vertretung'], ['Akuttermin online auf der Homepage', 'einrichtung#akuttermin', 'akuttermin akut krank termin online buchen terminbuchung kachel andere termine'], ['Direktlinks fürs Google-Unternehmensprofil', 'einrichtung#direktlinks', 'google unternehmensprofil link direktlink adresse buchung kontakt akuttermin kopieren maps'], ['Praxis bewerten (Knopf auf der Homepage)', 'einrichtung#bewertung', 'bewertung zufriedenheit feedback bewertungsbogen umfrage knopf kurzcode'], ['Texte der Online-Anfrage', 'einrichtung#texte-anfrage', 'text texte auf der homepage beschriftung überschrift standardtext einwilligung einwilligungstext kacheln hinweis notfall bestätigung wordpress'], ['Texte der Öffnungszeiten und Urlaubsliste', 'einrichtung#g-oeffnungszeiten', 'text texte beschriftung urlaub urlaubsliste sprechzeiten karte'], ['Texte zu Stellen, Lehrpraxis und Bewerbung', 'einrichtung#texte-stellen', 'text texte stelle bewerbung lehrpraxis einwilligung'], ['Texte zur Bewertung', 'einrichtung#texte-bewertung', 'text texte beschriftung knopf feedback bewertung'], ['Verbindung zur Homepage', 'einrichtung#verbindung', 'wordpress adresse schlüssel übertragen verbinden'], ['Platz des Kastens auf der Startseite', 'einrichtung#texte-kasten', 'kasten stelle platz selektor lage startseite wordpress'], ['Google-Beiträge (Mitteilungen bei Google)', 'einrichtung#google', 'google beitrag beiträge unternehmensprofil maps suche post neuigkeiten mehr erfahren']]],
        'terminzettel' => ['seiten' => [['Kopf, Logo und Absage-Hinweis', '#kopf', 'logo kopfzeile praxisname qr absage text'], ['Kalender-QR auf dem Zettel', '#qr', 'viele termine weglassen handykalender'], ['Code zum Ändern oder Absagen', '#aendern', 'verschieben absagen qr zettel kalender'], ['Drucker', '#drucker', 'bondrucker vtermine papier']]],
        'fragebogen' => ['seiten' => [['Fragebögen schicken (Gruppen, Favoriten)', '', 'mehrere fragebögen gruppe zusammenstellung favoriten stern kategorie sortieren reihenfolge ziehen kacheln einladen schicken korb'], ['Archiv', '?reiter=archiv', 'archivierte fragebögen'], ['Ohne Patient (zuordnen)', '?reiter=ohne', 'ohne patient zuordnen zuordnung neue patienten unbekannt online ausgefüllt'], ['Warnzeichen (noch nicht gesehen)', '?warn=1', 'warnzeichen warnung notfall alarm rot gesehen luftnot dringend ausgefüllt arzt'], ['Strichverlauf der Unterschrift', 'einstellungen#stiftdaten', 'unterschrift strichverlauf stiftdaten biometrisch tempo druck gutachten nachweis pdf schlüssel öffnen'], ['Feste Links', 'einstellungen#feste', 'fester link feste links homepage terminbestätigung qr-code aushang bogen ohne einladung löschfrist'], ['Dokumente vom Patienten hochladen lassen', 'vorlagen', 'dokumente hochladen dateien anhang anhänge foto fotografieren impfpass entlassungsbericht arztbrief vorbefunde medikamentenplan blutdruckprotokoll blutzucker unterlagen vor dem termin pdf heic kamera upload'], ['Vorlagen', 'vorlagen', 'fragebogen anamnese aufnahmebogen datenschutz cat einschalten ausschalten aktivieren muster privatpatienten rauchen raucher packungsjahre packyears nikotin eintragsart freitext überschrift befund editor reisemedizin reiseimpfung impfberatung igel selbstzahler dmp asthma copd khk diabetes osteoporose act kopfschmerz migräne rechnungsversand'], ['Fragen zu Vorarzt und Vorsorge ergänzen', 'vorlagen', 'fragebogen aufnahmebogen vorarzt hausarztwechsel anderer hausarzt chroniker 03220h h letzte gesundheitsuntersuchung gu check-up checkup darmkrebs früherkennung koloaufklärung koloskopie darmspiegelung hautkrebs hautscreening bauchschlagader aorta aneurysma'], ['Kurzfragebögen vor Rückruf oder Termin', 'vorlagen', 'kurzfragebogen beschwerden husten atemwege harnwege rückenschmerzen magen darm blutdruck rückruf termin einschalten freigabe'], ['Symbol des Fragebogens', 'vorlagen', 'symbol icon farbe kachel bild zeichen fragebogen aussehen'], ['Einstellungen', 'einstellungen', 'briefkasten sms-code gültigkeit aufbewahrung automatisch ablegen übersetzung'], ['Briefkasten (Adresse, Schlüssel)', 'einstellungen#briefkasten', 'briefkasten subdomain abgleich'], ['Kürzel in T2med', 'einstellungen#eintraege', 'eintragstypen score scores familienanamnese sozialanamnese alkohol kürzel zeilenart akteneintrag freitext'], ['Tablets (Wartezimmer)', 'einstellungen#tablets', 'tablet ipad wartezimmer koppeln geführter zugriff ohne scannen'], ['Bewertung (Auswertung)', 'bewertung', 'praxisbewertung patientenbewertung zufriedenheit feedback umfrage patientenbefragung statistik verlauf anonym'], ['Bewertung: Fragen', 'bewertung?ansicht=fragen', 'bewertungsbogen fragen ändern zufriedenheit feedback'], ['Bewertung: QR-Code und Aushang', 'bewertung?ansicht=aushang', 'aushang wartezimmer qr-code drucken bewertung link'],
            ['Vertrag mit Leistung und Betrag (Baustein Unterschrift)', 'vorlagen', 'vertrag behandlungsvertrag igel leistung kasse betrag preis unterschrift selbstzahler gilt für zeitraum serie sitzungen monate jahr'],
            ['Geri-Assessment', 'scores?geri=1', 'geri geriatrisches basisassessment geriatrie barthel index timed up go aufstehen gehen stoppuhr uhrentest shulman sturz stürze demenz pflegegrad alltag 03360 03240'],
            ['Scores', 'scores', 'score rechner risiko punkte skala berechnen index bmi verlauf mappe'], ['Scores anlegen (Editor, Import)', 'vorlagen?art=scores', 'score editor formel importieren exportieren datei forum eigene scores einschalten ausschalten'],
            ['Einstellungen: neue Kontaktdaten', 'einstellungen#kontaktdaten', 'telefonnummer e-mail email handynummer kontaktdaten ersetzen automatisch zusätzlich rückfrage übernehmen patientendaten'],
            ['Einstellungen: Einwilligung (Bogen und Text der PVS)', 'einstellungen#einwilligung', 'versand und einwilligung bogen pvs verrechnungsstelle abrechnung einwilligung einwilligungstext privat privatpatient schweigepflicht versand'],
            ['Einstellungen: Scores', 'einstellungen#scores', 'score angaben vorbelegung'], ['Einstellungen: Schutz und Gültigkeit', 'einstellungen#schutz', 'sms-code geburtsdatum gültigkeit gültig sperre link'], ['Einstellungen: automatisch in T2med ablegen', 'einstellungen#ablage', 'automatisch ablegen akte'],
            ['Einstellungen: Aufbewahrung', 'einstellungen#aufbewahrung', 'löschen löschfrist tage verlauf scores feste links aufbewahren']]],
        'dokumente' => ['seiten' => [['E-Mails (Ordner und Archiv)', 'emails', 'email e-mail mail mails archiv ordner einsortieren rechnungen werbung dringend suchen postfach'], ['E-Mails: Sortieren durch die KI', 'einstellungen#emails', 'email e-mail ordner ki sortieren vorschlag'], ['Rechnungen aus E-Mails (Rechnungsausgang)', 'einstellungen#rechnungen', 'rechnungsausgang rechnung export netzwerkordner netzwerkspeicher buchhaltung'], ['Regeln für E-Mails', 'einstellungen#mail-regeln', 'email e-mail regel regeln absender ordner automatisch'], ['E-Mails als Anliegen ins Telefon', 'einstellungen#post', 'email e-mail mail postfach patienten anliegen spam abrufen imap pop3'], ['Zu vidieren', 'vidieren', 'dokumente posteingang arzt ärztin ansehen vorgelegt dringend vidieren'], ['Patient erinnern (Kontrolle aus einem Brief)', '?bereich=offen', 'recall erinnern erinnerung kontrolle kontrolltermin vormerken arztbrief zu tun wiedervorstellung in 6 monaten'], ['Aufgaben zu Dokumenten', 'aufgaben', 'dokumente posteingang aufgabe erledigen fällig'],
            ['KIM-Nachricht schreiben', 'ausgang?kim=neu', 'kim nachricht schreiben text pdf anhang anhängen senden kollege praxis klinik arzt fragen verschlüsselt'], ['Fax senden (Ausgang)', 'ausgang', 'fax faxen senden schicken verschicken ausgang entwurf sendebericht sendeprotokoll fehlerbericht gesendet erneut'], ['Fax: Empfänger und Favoriten', 'ausgang?bereich=buch', 'fax telefonbuch kontakt faxnummer favorit empfänger'],
            ['Merkblätter', 'merkblaetter', 'merkblatt merkblätter flyer patienteninformation übungen anleitung infoblatt drucken mitgeben pdf hochladen'],
            ['Anfragen mit Frist', '?bereich=frist', 'frist fristen anfrage krankenkasse kasse medizinischer dienst md rentenversicherung versorgungsamt gericht versicherung amt bericht beantworten'],
            ['Wiedervorlage (Später)', '?bereich=spaeter', 'dokumente wiedervorlage später zurücklegen erinnern nachfragen termin'],
            ['Dokument fotografieren', 'foto', 'dokumente foto machen fotografieren handy kamera bild aufnehmen papier scannen abfotografieren'],
            ['Übersicht „Neu für Sie“', 'vidieren?ansicht=uebersicht', 'dokumente übersicht tagesübersicht neu zusammenfassung vidieren morgens alle'],
            ['Regeln für Dokumente und gelernte Absender', 'einstellungen#regeln', 'dokumente regel regeln lernen gelernt absender zuordnung automatisch werbung newsletter papierkorb vorlegen ohne ki einrichtung verzeichnis scan'],
            ['Auswertung der Dokumente', 'einstellungen#auswertung', 'dokumente auswertung statistik liegezeit dauer zahlen eingang erledigt dringend'],
            ['E-Mail und KIM: was mit Eingegangenem geschieht', 'einstellungen#post', 'dokumente email e-mail mail postfach imap pop3 efax fax kim clientmodul kv.dox konnektor arztbrief earztbrief eingang abrufen anhang'],
            ['Benennung der Dokumente', 'einstellungen#benennung', 'dokumente benennung benennungsregeln name titel schema muster kürzel abkürzung fa kh aph pd facharzt krankenhaus pflegeheim pflegedienst'],
            ['KI: Anbieter und Anweisung (Prompt)', 'einstellungen#ki', 'dokumente ki prompt anweisung anbieter modell zusammenfassung betreff erfassen'],
            ['Fax: Ausland, E-Mail bei neuem Fax', 'einstellungen#fax', 'fax ausland sperren sonderrufnummer e-mail benachrichtigung faxeingang'], ['Faxdrucker und Ordner „Fax-Ausgang“', 'einstellungen#faxdrucker', 'fax faxdrucker vfax drucker netzwerkordner fax-ausgang'],
            ['E-Mail an Patienten (Einstellungen)', 'einstellungen#patientenpost', 'patient email e-mail vpatient patienten-ausgang passwort sms verschlüsselt zip'],
            ['Scaneingang und Fax', 'einstellungen#eingaenge', 'scanner scannen netzwerkordner freigabe fax posteingang eingang'], ['Aufbereitung (leere Seiten, Texterkennung)', 'einstellungen#aufbereitung', 'ocr texterkennung drehen leere seiten verkleinern pdf'],
            ['KI für Dokumente', 'einstellungen#ki', 'ki künstliche intelligenz zusammenfassung erfassen dringend openai ionos stackit noirdoc lokal server modell'], ['Dokumente in die T2med-Akte', 'einstellungen#t2med', 't2med akte ablegen patient suchen eintrag kürzel'],
            ['Aufbewahrung und Löschfristen', 'einstellungen#aufbewahrung', 'löschen löschfrist aufbewahren papierkorb tage faxe werbung spam'], ['Vidieren und Dringendes', 'einstellungen#ablauf', 'vidieren dringend stunden hinweis arzt ärztin'],
            ['Knöpfe beim Vidieren', 'einstellungen#vidierknoepfe', 'dokumente vidieren knopf knöpfe gesehen aufgabe vermerk frist termin vereinbaren patient anrufen medikamentenplan ablegen'],
            ['Von mir vergeben (Dokumente)', 'aufgaben#vergeben', 'dokumente aufträge angeordnet delegiert vergeben anordnung aufgabe vermerk offen erledigt was wurde daraus'],
            ['Dokumente beim Arzt', '?bereich=arzt', 'dokumente vorgelegt wartet liegt seit gestern arzt ärztin vidieren zurück']], 'vorgaenge' => ['Dokumente im Posteingang', '?q=%s']],
        'sono' => ['seiten' => [['Vorgänge (alle Untersuchungen)', 'vorgaenge', 'sono ultraschall sonographie voruntersuchung befund archiv abgeschlossen alt importiert übernommen liste tabelle zeitraum'], ['Erledigte Untersuchungen', '?bereich=fertig', 'erledigt fertig sono ultraschall sonographie voruntersuchung befund archiv abgeschlossen'], ['TIRADS-Rechner (Schilddrüsenknoten)', 'einstellungen#tirads', 'tirads eu-tirads knoten herd zyste schilddruese kontrolle feinnadelpunktion grenzwerte'], ['Kontrolle vormerken (Recall)', 'einstellungen#recall', 'recall vormerken kontrolle sonokontrolle ultraschallkontrolle erinnern erinnerung automatisch procedere vorlauf ausschalten einschalten'], ['Neue Untersuchung', '?neu=1', 'ultraschall sonographie warteliste worklist auftrag patient anlegen echo abdomen carotis'],
            ['Bausteine', 'bausteine', 'befundbausteine normalbefund textbausteine organ abdomen echokardiographie carotis beinvenen urogenital schilddrüse struma knoten leistung leistungsziffern ziffern ebm goä kasse privat abrechnung aortenscreening aorta bauchaortenaneurysma schallbedingungen thorax thoraxsonographie lunge pleura pleuraerguss pneumothorax vorlage diagnose icd dauerdiagnose procedere kontrolle selbstzahler igel an die kasse seite seitenangabe seitenlokalisation rechts links beidseits abschnitt tabelle sortieren'], ['Sonogeräte (Einrichten, Anleitung)', 'einstellungen#geraete', 'arbeitsplatz anmeldung gerät wählen vorwahl ohne festes gerät ultraschallgerät dicom ae-titel port worklist storage samsung siemens ge philips canon mindray esaote arbeitsplatz'],
            ['Messwerte zuordnen (Geräteprofil)', 'einstellungen#messwerte', 'messwerte profil exportieren importieren zuordnung standardwerte lvedd ef genormt echo samsung'], ['Bilder und Netzwerkordner', 'einstellungen#bilder', 'jpeg clips video mp4 einzelbilder nas ordner patientennummer'], ['Aufbewahrung (Bilder, Warteliste)', 'einstellungen#aufbewahrung', 'aufbewahren auslagern speicherplatz behalten monate löschen löschfrist warteliste stunden bilder holen zurückholen'],
            ['Befund-PDF (Aussehen, Logo)', 'einstellungen#pdf', 'pdf layout aussehen beispiel briefkopf praxislogo logo kopf befund diagnose procedere'], ['In die Akte, Schnellstart', 'einstellungen#akte', 'kürzel sono akteneintrag pdf dokument tiff bilder rückschreiben schnellstart archiv aufruf ein klick'], ['Bilder übernehmen (alte Ordner)', 'einstellungen#uebernahme', 'import importieren alte bilder ordner gdt sonogdt übernahme archiv']],
            'vorgaenge' => ['Sono-Untersuchungen', 'vorgaenge?q=%s']],
        'doku' => ['seiten' => [['Gespräch dokumentieren', '', 'doku gespräch aufnehmen aufnahme mikrofon diktat diktieren mitschneiden mitschrift sprechstunde sprecher transkript anamnese befund therapie prozedere entwurf'], ['Offene Aufnahmen', '?b=offen', 'doku entwurf entwürfe gespräch gesprächsnotiz offen nicht übertragen liste zuordnen ohne patient'],
            ['KI wählen', 'einstellungen#ki', 'doku ki spracherkennung umwandeln anbieter modell sprecher trennen extern zustimmen'], ['Anweisung für den Entwurf', 'einstellungen#anweisung', 'doku prompt anweisung ki freigabe freigeben ärztlich vorgabe'],
            ['Eintrag in die Akte', 'einstellungen#akte', 'doku kürzel akte t2med gdt eintrag felder'], ['Wörterliste', 'einstellungen#woerter', 'doku wörterliste wörter medikament falsch geschrieben hörfehler spracherkennung schreibweise wortschatz'], ['Danach zu tun (Vorschläge für den Empfang)', 'einstellungen#danach', 'doku aufgaben empfang vorschläge liste überweisung rezept blutabnahme danach ki'], ['Aufgaben aus dem Sprechzimmer', 'aufgaben', 'doku aufgaben empfang anmeldung sprechzimmer danach zu tun erledigen abhaken überweisung rezept'], ['Beim Aufruf aus T2med gleich aufnehmen', 'einstellungen#von-selbst', 'doku aufnahme automatisch sofort von selbst starten autostart t2med gdt mikrofon'], ['Haken vor Aufnahme und Übertragen', 'einstellungen#bestaetigungen', 'doku bestätigung haken einverständnis einverstanden geprüft ausschalten'], ['Aufbewahrung', 'einstellungen#aufbewahrung', 'doku löschen löschfrist tage ton aufnahme datenschutz']]],
        'personal' => ['seiten' => [['Qualifikationen in der Akte (NäPa, VERAH, Geriatrie, Palliativmedizin)', 'team?reiter=stamm', 'näpa verah geriatrie geri palliativmedizin zusatzbezeichnung qualifikation qualifikationen genehmigung kvb anlage 30 telemedizin 40-stunden-kurs nichtärztliche praxisassistentin versorgungsassistentin hausbesuch ziffern'], ['Arbeitszeit bestätigen (Ausstempeln vergessen)', '#luecken', 'ausstempeln vergessen nicht ausgestempelt abmeldung fehlt gehen vergessen stempeln vergessen arbeitszeit bestätigen nachtragen zeit fehlt'], ['Team', 'team', 'personalakte mitarbeiter akte vertrag gehalt berufsjahre stufenrechner stufe elternzeit werdegang'], ['Zeiten des Teams', 'team?ansicht=zeiten', 'zeiterfassung arbeitszeit mitarbeiter stempeln anwesend überstunden pause lohnbüro tabelle korrektur freigabe freigeben nachtrag'], ['Stellen und Bewerbungen', 'team?ansicht=bewerbungen', 'stelle stellen stellenanzeige ausschreiben ausschreibung bewerbung bewerbungen bewerber bewerberin jobs job jobbörse indeed arbeitsagentur vorstellungsgespräch probearbeiten einstellen absage'], ['Stellen und Lehrplätze auf der Homepage', 'team?ansicht=homepage', 'stellenanzeige anzeige text vorlage bewerbung schicken famulatur blockpraktikum pj weiterbildung facharzt verdacht spam homepage'], ['Lehrpraxis (Blockpraktikum, Famulatur, PJ)', 'team?ansicht=lehrpraxis', 'lehrpraxis praktikant praktikanten blockpraktikum blockpraktikant famulatur famulant pj praktisches jahr student studenten uni zusage bewertungsbogen schweigepflicht datenschutz verschwiegenheit'], ['Protokoll und Rohbuchungen der Zeiterfassung', 'team?ansicht=zeiten#protokoll', 'protokoll auditprotokoll audit rohbuchung rohbuchungen rohdaten änderungen prüfsumme manipulation export nachweis'],
            ['Urlaub', 'urlaub', 'beantragen frei nehmen urlaubsantrag urlaubsplan urlaubsplaner urlaubskalender jahresübersicht wochenübersicht personalplanung resturlaub verfällt verfall kenntnis fza freizeitausgleich überstundenausgleich abfeiern teilzeit zusatzurlaub sonderurlaub mindesturlaub zuschlag alter behinderung schwerbehinderung eintritt austritt kündigung jugendliche rundung abwesenheit krank fortbildung berufsschule'], ['Dienstplan', 'dienstplan', 'schreiben ändern einteilen dienste schicht frühdienst spätdienst wochenplan musterwoche einteilung besetzung arbeitsplatz ausfall einspringen lücke lücken jemand fällt aus vertretung team'], ['Dienstplan nach Arbeitsplätzen', 'dienstplan?ansicht=plaetze', 'wer sitzt wo arbeitsplatz besetzung tag empfang labor'], ['Diensttausch', 'dienstplan?ansicht=tausch', 'tausch tauschen tauschwunsch dienst abgeben übernehmen'],
            ['Urlaubsanträge', 'urlaub?ansicht=antraege', 'anträge genehmigen ablehnen offene anträge urlaubsantrag entscheiden'], ['Weitere Anträge (Arbeitskleidung, Fahrtkosten, Arzttermin)', 'urlaub?ansicht=sonst', 'antrag anträge arbeitskleidung kasack fahrtkosten fahrtgeld kilometer erstattung arzttermin beantragen'], ['Ausbildung (Stufen abzeichnen, Zeitplan)', 'team?ansicht=ausbildung', 'ausbildung auszubildende azubi ausbildungsplan ausbildungsweg ausbildungsrahmenplan kompetenz stufe abzeichnen zeitplan lehrjahr berichtsheft'], ['Mein Urlaubsjahr', 'urlaub?ansicht=jahr', 'mein jahr jahreskalender eigener urlaub resturlaub'],
            ['Verbandbuch', 'verbandbuch', 'verbandbuch arbeitsunfall unfall nadelstich nadelstichverletzung kanülenstich stich schnitt schnittverletzung sturz verletzung verletzt spritzer auge erste hilfe ersthelfer durchgangsarzt d-arzt betriebsarzt berufsgenossenschaft bg unfallanzeige unfallbuch'], ['Einstellungen: Verbandbuch', 'einstellungen#verbandbuch', 'verbandbuch nächste schritte unfall nadelstich telefonnummer durchgangsarzt'],
            ['Stundenkonto', 'urlaub?ansicht=konto', 'überstunden plusstunden minusstunden saldo ausgleich'],
            ['Stempel-Terminal', 'terminal', 'chip rfid lesegerät stempeluhr zeiterfassung karte mitarbeiterkarte kartenleser einstempeln ausstempeln stempelplatz'], ['Fristen', 'team?ansicht=fristen', 'probezeit befristung fortbildung auffrischung näpa verah unterweisung'],
            ['Gehalt und Kosten', 'team?ansicht=gehalt', 'tarif stundenlohn sonderzahlung weihnachtsgeld personalkosten gesellschafter ohne gehalt inhaber'], ['Einstellungen', 'einstellungen', 'fortbildungsarten erinnerung zeiterfassung umkleidezeit'], ['Einstellungen: Fortbildungen', 'einstellungen#arten', 'nachweise fortbildung fortbildungsart fortbildungsstunden soll stunden je jahr pflichtnachweis unterweisung auffrischung intervall'],
            ['Fortbildungen im Team', 'team?ansicht=fortbildungen', 'fortbildungsübersicht unterweisung für alle mehrere eintragen teamtag hygiene brandschutz matrix berufsgenossenschaft bg kv nachweis drucken gemeldet bestätigen fortbildung melden'],
            ['Einstellungen: Checklisten Einarbeitung und Austritt', 'einstellungen#checklisten', 'checkliste onboarding einarbeitung einarbeitungsplan neuer mitarbeiter austritt kündigung offboarding schlüssel zurück zeugnis abhaken'],
            ['Arbeitszeugnis', 'team?reiter=zeugnis', 'zeugnis arbeitszeugnis zwischenzeugnis ausbildungszeugnis führungszeugnis zeugnissprache sehr gut gut befriedigend vorlage drucken'], ['Einstellungen: Urlaub, Heiligabend und Silvester', 'einstellungen#urlaub', 'urlaub feiertag heiligabend silvester weihnachten 24.12. 31.12. halber urlaubstag verfall resturlaub rundung'], ['Einstellungen: Tarif und Gehaltstabellen', 'einstellungen#tarif', 'tarif tarifvertrag gehaltstabelle tabelle importieren übernehmen einfügen tariferhöhung gültig mfa ärzte tv-ärzte vka marburger bund entgeltgruppe tätigkeitsgruppe'],
            ['Einstellungen: Zeiterfassung', 'einstellungen#zeit', 'umkleidezeit nachfrage anmelden abmelden stempeln korrektur freigabe regel selbst korrigieren chip'],
            ['Einstellungen: Zeitmodelle', 'einstellungen#zeitmodelle', 'zeitmodell wertungsrahmen rahmen arbeitszeit zählt ab bis frühestens spätestens gewertet vorlage überstunden 7 uhr'],
            ['Monatsabschluss der Arbeitszeiten', 'team?ansicht=zeiten#monatsabschluss', 'monat abschließen abschluss bestätigen sperren arbeitszeitnachweis nachweis stundenzettel stundennachweis drucken lohnbüro steuerberater export lohnabrechnung zuschläge nachtstunden sonntagsstunden'],
            ['Auffälligkeiten der Arbeitszeit', 'team?ansicht=zeiten#auffaellig', 'arbeitszeitgesetz verstoß warnung höchstarbeitszeit ruhezeit pause fehlt minijob aufzeichnung mindestlohn sonntagsarbeit feiertagsarbeit ersatzruhetag mutterschutz schwangerschaft krank bescheinigung eau krankschreibung sechs wochen'],
            ['Einstellungen: Eigene Zeiten nur mit zweiter Person', 'einstellungen#zeit', 'zweite person vier augen eigene zeit ändern freigabe leitung selbst korrigieren'],
            ['Einstellungen: Resturlaub verfällt nur nach Hinweis', 'einstellungen#urlaub', 'resturlaub verfall verfällt hinweis bestätigt übertrag vorjahr urlaub überzogen minus'],
            ['Einstellungen: Pausenregel', 'einstellungen#zeit', 'pflichtpause pause abziehen pausenabzug automatisch'], ['Einstellungen: Aufbewahrung', 'einstellungen#aufbewahrung', 'aufbewahrung aufbewahren löschfrist löschen jahre datenschutz arbeitszeiten'],
            ['Zeit außerhalb des Rahmens freigeben', 'team?ansicht=zeiten#ausserhalb', 'überstunden freigeben außerhalb rahmen zeitmodell gewertet vor arbeitsbeginn'],
            ['Einstellungen: Urlaubssperren', 'einstellungen#urlaubssperren', 'urlaubssperre urlaubsstopp sperre sperrzeit kein urlaub quartalsbeginn'], ['Einstellungen: Stempeln mit der Mitarbeiterkarte', 'einstellungen#zeit', 'karte mitarbeiterkarte automatisch einstempeln von selbst arbeitsbeginn pause beenden pausenende kartenleser anmeldung sichtschutz'], ['Einstellungen: Mindestbesetzung', 'einstellungen#mindestbesetzung', 'mindestbesetzung besetzung berufsgruppe mfa ärzte azubi'], ['Einstellungen: Stundenkonto', 'einstellungen#stundenkonto', 'stundenkonto beginn stichtag überstunden'],
            ['Einstellungen: Zum Einspringen fragen', 'einstellungen#einspringen', 'einspringen vertretung fragen sms kollegin dienst lücke ausfall'], ['Einstellungen: Schichten', 'einstellungen#dienstplan', 'schicht schichten frühdienst spätdienst pause pausenzeit mittagspause arbeitsplatz schichtmodell schichtplan'], ['Einstellungen: Musterwochen', 'einstellungen#musterwochen', 'musterwoche vorlage standard standarddienstplan wechselschicht rollierend wiederholen mehrere wochen'], ['Einstellungen: Lücken im Dienstplan', 'einstellungen#dienst-luecken', 'lücken melden unbesetzt arbeitsplatz'],
            ['Einstellungen: Erinnerungen per E-Mail', 'einstellungen#erinnerungen', 'frist erinnerung mail'], ['Meine Zeit (Stempeluhr)', '', 'kommen gehen pause stempeln arbeitszeit nachtragen korrigieren']]],
        'kalender' => ['seiten' => [['Termine heute', '', 'termin tagesliste akut akuttermin akutsprechstunde verlegen absagen ist da nicht erschienen terminzettel drucken'], ['Termin vergeben', 'vergeben', 'neuer termin eintragen freie zeit einschieben akuttermin'], ['Termine der Woche', 'woche', 'wochenübersicht terminwoche freie zeiten'], ['Jahr im Kalender', 'jahr', 'jahresansicht jahreskalender jahresplan urlaub abwesend praktikant famulant pj wir vertreten feiertage übersicht'], ['Was der Kalender mit anzeigt', 'einstellungen#anzeige', 'anzeige einblenden ausblenden urlaub abwesenheiten praktikanten weniger personal praxisvertretung jahr woche tag'], ['Terminzeiten und Dauer', 'einstellungen#zeiten', 'termine zeiten wochentage dauer minuten terminart akutzeiten akut sprechstunde t2med sperren'], ['Gesperrte Zeiten im Kalender', 'einstellungen#gesperrt', 'zeit sperren gesperrt freigeben teambesprechung hausbesuch fortbildung pause blockieren jede woche'], ['Namen im Kalender ausblenden', '', 'namen ausblenden verstecken auge tresen datenschutz diskret sichtschutz'], ['Wir liegen zurück (Verzug im Kalender)', '', 'verzug verspätung zurück warten wartezeit patienten informieren sms spät dran'], ['Einstellungen: Wir liegen zurück', 'einstellungen#verzug', 'verzug verspätung ausschalten'], ['Luft lassen im Kalender', 'einstellungen#luft', 'luft puffer pufferzeit zeit frei lassen verspätung'],
            ['Online buchen (Akuttermin auf der Homepage)', 'einstellungen#online', 'online buchen buchung homepage internet termin akuttermin terminbuchung aktivieren einschalten anhalten vorlauf'], ['Akuttermin am Telefon buchen (Telefonmenü)', 'einstellungen#telefonmenue', 'telefonmenü am telefon buchen selbst buchen taste anrufer bucht akuttermin einschalten anhalten ansagen ablauf anhören'], ['Wann gehen Zeiten online?', 'einstellungen#freigabe', 'freigabe uhrzeit abend vorher selber tag online zeiten freischalten 18 uhr'], ['Link zum Absagen in der Termin-SMS', 'einstellungen#absagelink', 'absagelink absagen link sms termin patient sagt ab absage'], ['Notfall- und Krisenwörter', 'einstellungen#woerter', 'notfall notfallwörter krise krisenwörter wörter online akuttermin homepage 112'],
            ['Erstvorstellung und Fragebogen je Terminart', 'einstellungen#terminarten', 'erstvorstellung neue patienten neupatient aufnahmebogen fragebogen mitschicken terminart homepage'], ['Laborliste (Blutabnahmen vorbereiten)', 'laborliste', 'laborliste laborvorbereitung blutwerte blutabnahme morgen vorbereiten zusatzwerte abhaken drucken labor liste unterschrift fehlt'], ['Blutabnahme anlegen (Terminart mit Zusatzwerten)', 'einstellungen#terminarten', 'blutabnahme labor nüchtern zusatzwerte terminart anlegen laborwerte wunsch'], ['Vor der Blutabnahme noch etwas ergänzen', 'einstellungen#erinnerung', 'blutabnahme labor ergänzen erinnerung sms zusatzwerte zwei praxistage vorher'], ['Erst- und Zweitbesuch im Quartal', 'einstellungen#terminarten', 'erstbesuch zweitbesuch quartal wiederkommen späterer termin versicherung gesetzlich privat'],
            ['Anlässe für Termine', 'einstellungen#anlaesse', 'anlass grund beschwerden antippen stichwort schlagwort dauer fragebogen zum termin'], ['KI-Suche für Anlässe', 'einstellungen#anlass-ki', 'ki stichwort anliegen finden künstliche intelligenz'], ['Termine löschen nach Tagen', 'einstellungen#aufbewahrung', 'löschfrist aufbewahrung datenschutz termine löschen'],
            ['Für welche Patienten (Terminart)', 'einstellungen#zeiten', 'regeln bekannte patienten versicherung privat kasse hzv alter quartal höchstzahl obergrenze je patient'], ['Online-Sperre und Bitte ansprechen', 'einstellungen#zaehler', 'sperren gesperrt online sperre ansprechen schwelle nicht erschienen verpasst'], ['Zahlen je Woche (Termine)', 'zahlen', 'statistik auswertung kalender nicht erschienen abgesagt homepage telefonmenü auslastung'], ['Selbst anmelden am Eingang', 'einstellungen#online', 'qr code aushang check-in anmelden wartezimmer wartende ist da'], ['Sprachen der Online-Buchung', 'einstellungen#online', 'englisch türkisch ukrainisch russisch übersetzung sprache'], ['Warteliste im Kalender', 'warteliste', 'warteliste vormerken wartet wartende patienten wartezeit wie lange noch aktuell erstvorstellung neupatient früherer termin nachrücken frei geworden lücke anbieten'], ['Einstellungen: Warteliste', 'einstellungen#warteliste', 'warteliste einschalten frist angebot von selbst anbieten'], ['Terminerinnerung per SMS oder E-Mail', 'einstellungen#erinnerung', 'erinnerung erinnern termin sms email vorher vergessen'], ['Automatischer Anruf vor dem Termin', 'einstellungen#erinnerung', 'automatisch anrufen anruf erinnerungsanruf termin vorlesen computerstimme bestätigen festnetz kein handy probeanruf'], ['Patienten verschieben Termine selbst', 'einstellungen#online', 'verschieben umbuchen andere zeit link sms frist warnung kurzfristig absagen handykalender'],
            ['Verpasste Termine', 'einstellungen#zaehler', 'nicht erschienen verpasst zähler kurzfristig abgesagt'], ['Vorbereitung vor dem Termin', 'einstellungen#zeiten', 'nüchtern vorbereitung mitbringen'],
            ['Besondere Wochen (Quartal, vor und nach dem Urlaub)', 'einstellungen#wochen', 'besondere wochen quartalsanfang quartalsende quartal vor dem urlaub nach dem urlaub praxisurlaub keine blutabnahme keine termine tage vorher letzte tage'], ['Andere Zeiten für Termine (Tag, ab Datum)', 'einstellungen#zeiten', 'andere zeiten an einem tag ab datum zusätzliche zeiten sonderzeiten'],
            ['Pausen zwischen Terminen', 'einstellungen#luft', 'pause puffer rüstzeit zeit davor zeit danach takt abstand luft'], ['Höchstzahl an Terminen', 'einstellungen#hoechstzahl', 'höchstzahl maximal grenze am tag woche'],
            ['Wenn wir unterbesetzt sind', 'einstellungen#knapp', 'unterbesetzt besetzung krank personalmangel weniger termine jede zweite'], ['Personen, Arbeitsplätze und Geräte im Kalender', 'einstellungen#personen', 'personen räume geräte mfa arzt gleichzeitig ultraschall freie zeiten abgeben'], ['Arbeitsplatz für Termine', 'einstellungen#personen', 'arbeitsplatz im kalender labor stuhl dienstplan besetzt eingeteilt blutabnahme'],
            ['Termine klären', 'klaeren', 'termine klären passt nicht mehr nicht besetzt labor nicht besetzt umlegen alle verlegen verschieben dienstplan'],
            ['Arzt fällt aus: Termine absagen', 'ausfall', 'arzt fällt aus krank ausfall absagen allen absagen vertretung praxis zu'], ['Telefonliste nach Absagen', 'telefonliste', 'anrufen absagen anrufliste zurückrufen telefonliste'],
            ['Terminlinks', 'links', 'terminlink patient wählt selbst selbst buchen link sms unterwegs zurückziehen'], ['Wunschzeit', 'vergeben', 'wunschzeit in 6 wochen späterer termin nachmittags vormittags'], ['Mehrere Termine auf einmal', 'vergeben', 'serie reihe wiederholen wöchentlich alle drei monate vierteljährlich quartalsweise mehrere termine serientermin reihe verlegen'],
            ['Weitere Terminarten online', 'einstellungen#zeiten', 'terminart homepage online für alle nur mit terminlink blutabnahme impfung'], ['Frage vor der Buchung', 'einstellungen?mehr=frage#frage', 'frage buchung ja nein hinweis homepage'],
            ['Telefontermin: die Praxis ruft an', 'einstellungen#zeiten', 'telefontermin telefonsprechstunde praxis ruft an rückruf anruf'], ['Zweiter Termin danach', 'einstellungen#zeiten', 'folgetermin zweiter termin besprechung labor abstand werktage']]],
        'tasks' => ['seiten' => [['Team', 'team', 'aufgaben kollegen tafel tasks'], ['Auftrag oder Nachricht ans Team', '#auftraege', 'neue aufgabe geben delegieren auftrag nachricht kollegin team schreiben mitteilung notiz bescheid geben gelesen lesebestätigung übergabe erinnerung jemand bitten'], ['Aufgaben an Feiertagen und im Praxisurlaub', '', 'aufgaben feiertag praxisurlaub praxis zu geschlossen schließtag keine aufgaben'], ['Abläufe', 'ablaeufe', 'ablauf workflow schritte nacheinander grippeimpfstoff influenza impfstoff bestellen bestellmenge kv portal ssb rezept jährlich eu abkommen ehic ghic peb ersatzbescheinigung ausland auslandsversichert europa sva patientenerklärung muster 80 bei bedarf abrechnung pflegeheim pflegeheimpatienten heimabrechnung heimbesuch erstkontakt verlauf quartal ebm gop ziffern näpa verah mfa hausbesuch hausbesuche ohne arzt praxisassistentin versorgungsassistentin hzv hausarztvertrag 1417'], ['Gerätebuch', 'geraete', 'geräte wartung prüfung fällig'], ['Bestellung: Leer melden', 'bestellung', 'material bestellen leer melden fehlt ausgegangen scannen etikett'], ['Bestellliste', 'bestellung?ansicht=liste', 'bestellliste nachbestellen bestellblatt drucken lieferant'], ['Bestellt (unterwegs)', 'bestellung?ansicht=bestellt', 'bestellt unterwegs angekommen geliefert lieferung'],
            ['Artikel und Lieferanten', 'bestellung?ansicht=artikel', 'artikel lieferant anlegen gruppe ssb sprechstundenbedarf etiketten qr'], ['Vorrat', 'vorrat', 'notfallkoffer medikamente medikamentenvorrat ablaufdatum verfall abgelaufen lagerort ssb'], ['Verlauf', 'verlauf', 'erledigt'], ['Einstellungen', 'listen', 'listen vorlage checkliste arbeitsplätze funktionen wochenplan'], ['Wochenraster', 'raster', 'reihenfolge priorität sortieren zeitfenster vormittag nachmittag wochentag pflicht optional ziehen'], ['Neue Aufgabe', 'aufgabe', 'aufgabe anlegen hinzufügen neu erstellen'], ['Zeitfenster', 'listen#zeitfenster', 'vormittag nachmittag schicht uhrzeit zeitraum'], ['Einstellungen: Wer macht was', 'listen#g-wer', 'funktionen wochenplan arbeitsplätze zuständig zuständigkeit einteilung']]],
    ];

    /**
     * Direkter Link zu einer Einstellung der Basis (Ziele::ALLE) auf Seiten der Basis. Dort sind nur Admins; wo auch andere lesen, $admin und
     * $basis angeben (sonst entstünde ein Link, der ins Leere führt).
     */
    public static function ziel(string $ziel, string $zusatz = '', ?string $text = null, bool $admin = true, array $basis = []): string { return Ziele::link($ziel, $admin, $basis, $zusatz, $text); }

    /** Wege zu Einstellungen für core.js (Praxisherz.verlinken): Text „Einrichtung → …“ in Meldungen wird dort zum Link. */
    private static function wege(array $nav): string {
        $module = [];
        foreach ((array)($nav['apps'] ?? []) as $href => $name) if (($id = (string)(((array)($nav['appmeta'][$href] ?? []))['id'] ?? '')) !== '') $module[$id] = (string)$name;
        return (string)json_encode((object)Ziele::wege(!empty($nav['admin']), (array)($nav['basis'] ?? []), $module), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * Rechte für die Suchziele der Module: Modul → Anfang der Adresse → Rechte, von denen eines genügt ('' = nur Admins des Moduls). Es gilt der längste
     * passende Anfang; ohne Zeile sieht das Ziel, wer das Modul öffnen darf. Neue Seite mit eigenem Recht ⇒ hier eintragen.
     */
    private const SUCHE_RECHTE = [
        'auswertung' => ['' => 'ansehen', 'uebersicht' => 'ansehen', 'dmp' => 'dmp patienten', 'patienten' => 'patienten', 'patienten/uebersicht' => 'patienten', 'patienten/suche' => 'patienten', 'patienten/listen' => 'patienten', 'patienten/nachmelden' => 'patienten', 'patienten/regeln' => 'patienten', 'sicherung' => 'ansehen einlesen', 'einlesen' => 'einlesen', 'bescheide' => 'betraege', 'einstellungen' => ''],
        'kasse' => ['vorgaenge' => 'kassieren paid export storno periods', 'vorgaenge?ansicht=buchen' => 'paid', 'briefe' => 'letter', '?suche=' => 'kassieren', 'igel' => 'catalog', 'zusatzwerte' => 'catalog', 'einstellungen' => 'inbox letter catalog', 'einstellungen#' => ''],
        'signatur' => ['vorgaenge' => 'vorgaenge', 'editor' => 'vorlagen', 'einstellungen' => 'vorlagen', 'einstellungen#pad' => ''],
        'telefon' => ['anrufe' => 'anrufe', 'fenster' => 'waehlen', 'sms' => 'vorgaenge', '?bereich=' => 'vorgaenge', '?suche=' => 'vorgaenge', 'anlage' => 'status nebenstellen', 'rufgruppen' => 'rufgruppen', 'rufgruppen?b=' => '', 'sprachmenue' => 'sprachmenue', 'statistik' => 'statistik',
            'einstellungen' => 'nebenstellen', 'einstellungen?b=' => '', 'einstellungen?b=telefone' => 'nebenstellen', 'rueckfragen' => 'vorgaenge'],
        'qm' => ['#einstellungen' => '', 'befragung' => 'befragung', 'kuehlschrank/einstellungen' => 'kuehlschrank', 'neu' => 'schreiben', 'import' => 'schreiben', 'fortbildung/stand' => 'fortbildung', 'wunde/bearbeiten' => 'schreiben'],
        'homepage' => ['einrichtung' => ''],
        'fragebogen' => ['vorlagen' => 'vorlagen', 'einstellungen' => '', 'bewertung' => 'bewertung', 'scores' => 'scores', 'scores?geri=1' => 'scores', '?warn' => 'lesen'],
        'dokumente' => ['emails' => 'eingang', 'foto' => 'eingang', '?' => 'eingang', 'vidieren' => 'vidieren', 'aufgaben' => 'eingang vidieren', 'ausgang' => 'fax', 'einstellungen' => ''],
        'sono' => ['vorgaenge' => 'auftrag befund', 'bausteine' => 'bausteine', 'einstellungen' => ''],
        'doku' => ['' => 'aufnehmen uebertragen', 'offen' => 'aufnehmen uebertragen', 'aufgaben' => 'aufgaben aufnehmen uebertragen', 'einstellungen' => 'einstellungen'],
        'personal' => ['team' => 'akte gehalt gespraeche fortbildungen zeiten bewerbungen', 'team?ansicht=zeiten' => 'zeiten', 'team?ansicht=gehalt' => 'gehalt', 'team?ansicht=fortbildungen' => 'fortbildungen', 'team?reiter=stamm' => 'akte', 'team?ansicht=lehrpraxis' => 'akte', 'team?ansicht=homepage' => 'akte bewerbungen', 'team?ansicht=ausbildung' => 'ausbildung',
            'team?ansicht=bewerbungen' => 'bewerbungen', 'team?reiter=zeugnis' => 'akte', 'urlaub?ansicht=antraege' => 'urlaub', 'terminal' => 'terminal', 'einstellungen' => 'akte gehalt fortbildungen zeiten urlaub dienstplan verbandbuch',
            'einstellungen#arten' => 'fortbildungen', 'einstellungen#checklisten' => 'akte', 'einstellungen#erinnerungen' => 'akte', 'einstellungen#urlaub' => 'urlaub', 'einstellungen#tarif' => 'gehalt', 'einstellungen#zeit' => 'zeiten',
            'einstellungen#dienstplan' => 'dienstplan', 'einstellungen#einspringen' => 'dienstplan', 'einstellungen#verbandbuch' => 'verbandbuch'],
        'kalender' => ['' => 'kalender', 'ausfall' => 'absagen_alle', 'einstellungen' => 'einstellen'],
        'tasks' => ['listen' => 'listen', 'raster' => 'listen', 'aufgabe' => 'listen'],
    ];

    /** Darf die Person das Suchziel öffnen? $rechte = null: Admin des Moduls (oder eine Basis, die die Rechte nicht mitgibt). @param list<string>|null $rechte */
    private static function suchzielErlaubt(string $modul, string $ziel, ?array $rechte): bool {
        if ($rechte === null) return true;
        $noetig = null; $laenge = -1;
        foreach (self::SUCHE_RECHTE[$modul] ?? [] as $anfang => $r) if (strlen($anfang) > $laenge && str_starts_with($ziel, $anfang)) { $laenge = strlen($anfang); $noetig = $r; }
        return $noetig === null || array_intersect(explode(' ', $noetig), $rechte) !== [];
    }

    /** Suchindex der Seitenleiste als JSON: Seiten, Einstellungen und Sprungziele in die Suche der Module. */
    private static function suchIndex(array $nav): string {
        $seiten = $einst = $vorg = [];
        $seiten[] = ['Mein Konto', '/konto', '', 'passwort e-mail authenticator passkey abmelden'];
        // Drucker je PC (Druckplatz.php): Mit nur einem Drucker je Aufgabe gibt es dort nichts zu wählen; die Suche führt dann dahin, wo der zweite hinzukommt.
        $wahl = !empty($nav['druckwahl']);
        foreach (self::SUCHE_KONTO as $e) if ($wahl || $e[1] !== '/konto#drucken') $einst[] = $e;
        $seiten[] = ['Hilfe', '/hilfe', '', 'hilfe anleitung anleitungen handbuch erklaerung wie geht das'];
        foreach ((array)($nav['apps'] ?? []) as $href => $name) {
            $meta = (array)($nav['appmeta'][$href] ?? []);
            $id = (string)($meta['id'] ?? '');
            $rechte = is_array($meta['rechte'] ?? null) ? $meta['rechte'] : null;
            [$noetig, $worte] = self::SUCHE_START[$id] ?? ['', ''];
            $seiten[] = [(string)$name, (string)$href, 'Anwendung', $noetig === '' || $rechte === null || array_intersect(explode(' ', $noetig), $rechte) !== [] ? $worte : ''];
            foreach ((self::SUCHE_MODULE[$id]['seiten'] ?? []) as [$t, $unter, $w]) if (self::suchzielErlaubt($id, $unter, $rechte)) $einst[] = [$name . ': ' . $t, $href . $unter, (string)$name, $w];
            if (isset(self::SUCHE_MODULE[$id]['vorgaenge']) && self::suchzielErlaubt($id, self::SUCHE_MODULE[$id]['vorgaenge'][1], $rechte)) $vorg[] = [self::SUCHE_MODULE[$id]['vorgaenge'][0], $href . self::SUCHE_MODULE[$id]['vorgaenge'][1]];
        }
        if (!empty($nav['admin'])) {
            $worte = ['/verwaltung/zeiten' => 'urlaub feiertage vertretung'];
            foreach ([self::SUCHE_PATIENTEN, self::SUCHE_RECALL, self::SUCHE_HAUSBESUCHE] as $liste) $worte[$liste[0][1]] = $liste[0][3];
            foreach (self::MENU as $gruppe => $teile) foreach ($teile as $items) foreach ($items as $href => $label) $seiten[] = [$label, $href, $gruppe, $worte[$href] ?? ''];
            foreach (self::SUCHE_BASIS as $e) $einst[] = $wahl || $e[1] !== '/hilfe/arbeitsplatz#pc-drucker' ? $e : [$e[0], '/verwaltung/drucker', 'Drucker', $e[3]];
            foreach ([...array_slice(self::SUCHE_PATIENTEN, 1), ...array_slice(self::SUCHE_RECALL, 1), ...array_slice(self::SUCHE_HAUSBESUCHE, 1), ['Alle Antworttexte'] + self::SUCHE_TEXTE[0], ...array_slice(self::SUCHE_TEXTE, 1), self::SUCHE_VERARBEITUNGEN] as $e) $einst[] = $e;
        } elseif (isset($nav['basis'])) {
            $b = (array)$nav['basis'];
            $seiten[] = in_array('zeiten', $b, true) ? ['Öffnungszeiten', '/verwaltung/zeiten', 'Praxis', 'urlaub feiertage vertretung'] : ['Urlaube', '/verwaltung/zeiten?ansicht=urlaube', 'Praxis', 'urlaub schließung vertretung'];
            if (in_array('zeiten', $b, true)) foreach (self::SUCHE_ZEITEN as $e) $einst[] = $e;
            // Wie bei Admins: nur die Seite selbst zu den Seiten, ihre Unterziele hinter die Module
            foreach (['patienten' => self::SUCHE_PATIENTEN, 'recall' => self::SUCHE_RECALL, 'hausbesuche' => self::SUCHE_HAUSBESUCHE, 'texte' => self::SUCHE_TEXTE, 'verarbeitungen' => [self::SUCHE_VERARBEITUNGEN]] as $recht => $liste) {
                if (!in_array($recht, $b, true)) continue;
                $seiten[] = $liste[0];
                foreach (array_slice($liste, 1) as $e) if ($e[1] !== '/verwaltung/hausbesuche?ansicht=ausdrucke' || in_array('akte', $b, true)) $einst[] = $e;
            }
        }
        // Anleitungen zuletzt: Wer „kassieren“ tippt, will zur Kasse und nicht zur Hilfe
        foreach (Hilfe::liste() as $name => $k) $einst[] = [$k['titel'], '/hilfe/' . $name, 'Hilfe', $k['suche']];
        // Patienten sucht core.js auf dem Server (POST /patienten/suche); hier steht nur, ob die Person das darf
        $darf = !empty($nav['admin']) || in_array('patienten', (array)($nav['basis'] ?? []), true);
        return (string)json_encode(['seiten' => $seiten, 'einstellungen' => $einst, 'vorgaenge' => $vorg, 'patienten' => $darf], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** Abschnitte, die auf langen Seiten eingeklappt erscheinen, weil man sie selten braucht. */
    public const COLLAPSED = ['Drucker suchen', 'Drucker von Hand eintragen', 'Wer nutzt was', 'Danach', 'Zeitplan', 'Benachrichtigung bei Fehlern', 'Aufbewahrung', 'Platzbedarf', 'Umfang',
        'Protokoll', 'Kanal', 'Meine Farbe', 'E-Mail-Adresse', 'Passwort ändern', 'Handynummer', 'Authenticator-App', 'Passkeys', 'Gemerkte Geräte', 'Zurück auf eine frühere Version', 'Dienst hinzufügen', 'Neue Gruppe'];

    /** Symbole der Menüeinträge (Linienzeichnungen 24×24); Schlüssel: Pfad ohne Anhang, sonst das Standardsymbol. */
    /**
     * Frühere Namen der Basis → gemeinsame Symbole (core/php/Symbole.php). Neue Stellen nennen das Symbol direkt beim Namen, z. B. icon('loeschen').
     */
    private const ALIAS = ['stift' => 'bearbeiten', '/' => 'start', '/konto' => 'person', 'settings' => 'einstellungen', 'st:zeit' => 'uhr', '/verwaltung/zeiten' => 'uhr', '/verwaltung/patienten' => 'adressbuch', '/verwaltung/recall' => 'glocke', '/verwaltung/hausbesuche' => 'hausbesuch', '/verwaltung/texte' => 'bearbeiten', '/verwaltung/verarbeitungen' => 'liste', 'st:post' => 'senden', 'st:sms' => 'sms', 'st:aktualisieren' => 'aktualisieren', '/verwaltung/updates' => 'aktualisieren', 'st:oeffnen' => 'oeffnen', 'st:mehr' => 'mehr', 'st:papierkorb' => 'loeschen', 'st:schloss' => 'schloss', 'st:plus' => 'plus', 'st:euro' => 'euro', 'st:kalender' => 'kalender', 'st:stern' => 'stern', 'st:haken' => 'haken', 'st:zahnrad' => 'einstellungen', 'st:liste' => 'liste', 'st:hoch' => 'hoch', 'st:herunter' => 'herunter'];

    /** Symbole, die nur die Basis braucht (Menüpunkte, Module, Rollen, Serverwerte). Alles Allgemeine steht in Symbole::ALLE. */
    private const ICONS = [
        'rolle:admin' => '<path d="M12 3l8 3v6c0 4.500-3.400 7.800-8 9-4.600-1.200-8-4.500-8-9V6z"/><path d="M8.500 12l2.500 2.500 4.500-5"/>',
        'rolle:arzt' => '<path d="M6 3v6a4 4 0 008 0V3"/><path d="M5 3h2M13 3h2M10 13v2a4 4 0 008 0v-1"/><circle cx="18" cy="12" r="2"/>',
        'rolle:mfa' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6 1.500 0 2.800.3 3.800.9"/><path d="M18 21l-3.500-3.500a2.300 2.300 0 013.500-3 2.300 2.300 0 013.500 3z"/>',
        'rolle:gruppe' => '<circle cx="9" cy="8" r="3.500"/><path d="M2 20c0-3.500 3-5.500 7-5.500s7 2 7 5.500"/><path d="M16 4.500a3.500 3.500 0 010 7M18 15c2.500.7 4 2.300 4 5"/>',
        'app' => '<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>',
        '/verwaltung/server' => '<rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/><path d="M7 7h.01M7 17h.01"/>',
        '/hilfe/arbeitsplatz' => '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>',
        '/verwaltung/t2med' => '<path d="M19.5 12.6L12 20l-7.5-7.4A5 5 0 1112 6a5 5 0 117.5 6.6z"/>',
        '/verwaltung/praxis' => '<path d="M4 21V5l8-2 8 2v16"/><path d="M9 21v-5h6v5M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/>',
        '/verwaltung/benutzer' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.5 3-5.5 7-5.5s7 2 7 5.5"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14.5c2.5.6 4 2.3 4 5.5"/>',
        '/verwaltung/drucker' => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="1"/><path d="M7 14h10v7H7z"/>',
        '/verwaltung/verbindungen' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
        '/verwaltung/sso' => '<path d="M9 3v5M15 3v5"/><path d="M6 8h12v4a6 6 0 01-12 0z"/><path d="M12 18v3"/>',
        '/verwaltung/sicherung' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        '/verwaltung/module' => '<path d="M12 3l9 5v8l-9 5-9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        '/verwaltung/sicherheit' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        '/verwaltung/uebersichten' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 9h16M9 9v11M12 13h5M12 16h5"/>',
        '/verwaltung/neustart' => '<path d="M12 3v9"/><path d="M6.3 6.3a8 8 0 1011.4 0"/>',
        // Startseite: Einrichtung, Module und Serverwerte
        'start:einrichtung' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2h9"/>',
        'modul:auswertung' => '<path d="M4 4v16h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/><path d="M8 7l3-2 3 1 5-3"/>',
        'modul:kasse' => '<rect x="4" y="13" width="16" height="7" rx="1"/><path d="M7 13V6h10v7M9 9h6M8 17h.01M12 17h.01M16 17h.01"/>',
        'modul:terminzettel' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'modul:fax' => '<rect x="8" y="9" width="13" height="11" rx="1"/><path d="M11 9V4h7v5"/><path d="M3 9a2 2 0 012-2h1a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><path d="M12 13h2M16 13h2M12 16h2M16 16h2"/>',
        'modul:telefon' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
        'modul:qm' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 12l2 2 4-4M9 17h6"/>',
        'modul:fragebogen' => '<path d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"/><path d="M9 8h1M13 8h3M9 12h1M13 12h3M9 16h1M13 16h3"/>',
        'modul:personal' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M5.5 16c.6-1.7 2-2.5 3.5-2.5s2.9.8 3.5 2.5M15 10h3M15 13h3"/>',
        'modul:dokumente' => '<path d="M4 13l2.5-7h11L20 13v5a2 2 0 01-2 2H6a2 2 0 01-2-2z"/><path d="M4 13h4.5a3.5 3.5 0 007 0H20"/><path d="M9.5 9h5"/>',
        'modul:sono' => '<path d="M12 3L3.5 17a10 10 0 0017 0z"/><path d="M8.6 9.6a7 7 0 006.8 0M6.3 13.6a11 11 0 0011.4 0"/>',
        'modul:doku' => '<path d="M4 5h16v11h-8l-4 4v-4H4z"/><path d="M9 9v3M12 8v5M15 9v3"/>',
        'modul:kalender' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/><path d="M9 15l2 2 4-4"/>',
        'modul:tasks' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12l3 3 5-6"/>',
        'modul:homepage' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/>',
        'modul:signatur' => '<path d="M3 17c3-4 4-8 6-8s0 6 2 6 2-4 4-4 1 3 3 3 3-1 3-1"/><path d="M3 21h18"/>',
        'st:wechseln' => '<path d="M16 3l4 4-4 4M20 7H8M8 21l-4-4 4-4M4 17h12"/>',
        'st:disk' => '<rect x="3" y="14" width="18" height="6" rx="1"/><path d="M5 14l3-9h8l3 9M7 17h.01"/>',
        'st:ram' => '<rect x="3" y="8" width="18" height="8" rx="1"/><path d="M7 16v3M11 16v3M15 16v3M7 8V5M11 8V5M15 8V5"/>',
        'st:cpu' => '<rect x="6" y="6" width="12" height="12" rx="1"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'st:temp' => '<path d="M10 14V5a2 2 0 014 0v9a4 4 0 11-4 0z"/>',
        'st:backup' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        'st:dienst' => '<path d="M12 21s-7-4.4-9-8.6A4.8 4.8 0 0112 7a4.8 4.8 0 019 4.4C19 15.6 12 20 12 20z"/><path d="M12 10v5M9.5 12.5h5"/>',
        'st:neustart' => '<path d="M20 11a8 8 0 10-2.3 6.3"/><path d="M20 4v7h-7"/>',
        'st:start' => '<path d="M7 4l13 8-13 8z"/>',
        'st:mauer' => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 10h18M3 15h18M9 5v5M15 10v5M9 15v4"/>',
        'st:wolke' => '<path d="M7 18h10a4 4 0 000-8 6 6 0 00-11.6 1.5A3.5 3.5 0 007 18z"/>',
        'st:link' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
        'st:abmelden' => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
        'kopf:handy' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
        'kopf:bank' => '<path d="M3 10l9-6 9 6M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18"/>',
        'kopf:ort' => '<path d="M12 21s7-6 7-11a7 7 0 00-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'kopf:netz' => '<circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v5M12 12l-6 5M12 12l6 5"/>',
        'st:server' => '<rect x="3" y="4" width="18" height="6" rx="1"/><rect x="3" y="14" width="18" height="6" rx="1"/><path d="M7 7h.01M7 17h.01"/>',
    ];

    /** Zeichen für Kartenüberschriften: Schlagwort im Titel => Symbol. Die erste Übereinstimmung zählt. */
    private const HEADINGS = [
        'Zugang je Modul' => 'schluessel', 'Gerätedateien' => 'import', 'Akte öffnen per GDT' => 'herz', 'Arbeitsplätze mit Agent' => 'bildschirm', 'Internetadressen' => 'link',
        'Einrichtung' => 'start:einrichtung', 'Server-Zustand' => 'st:server', 'Ihre Module' => 'app', 'KI-' => 'ki', 'KIM' => 'mail', 'Google' => 'arztpraxis', 'Übersetzung' => 'sprache',
        'Monatsgrenzen' => 'euro', 'Wer nutzt was' => 'tabelle', 'Wer das Verzeichnis nutzt' => 'tabelle', 'Virenschutz' => 'virus', 'Firewall' => 'st:mauer', 'Erpressungstrojaner' => 'schutz', 'Zugang (' => 'uhr',
        'Zeitplan' => 'uhr', 'Protokoll' => 'verlauf', 'Diagnose' => 'puls', 'Passkeys' => 'schluessel', 'Schlüsselblatt' => 'schluessel', 'Authenticator' => 'schutz', 'Handynummer' => 'kopf:handy', 'am Handy' => 'kopf:handy', 'Handy oder Tablet verbinden' => 'kopf:handy', 'für das Handy' => 'kopf:handy',
        'Mitarbeiterkarte' => 'karte', 'T2med mit der Karte' => 'herz', 'Kartenleser' => 'karte', 'Passwort' => 'schloss', 'Kontodaten' => 'kopf:bank', 'Anschrift' => 'kopf:ort', 'Steuer' => 'beleg', 'Praxislogo' => 'bild',
        'Name der Praxis' => '/verwaltung/praxis', 'T2med' => 'herz', 'E-Mail' => 'mail', 'Benachrichtigung' => 'glocke', 'SMS' => 'sms', 'Letterxpress' => 'senden', 'Netzwerkspeicher' => 'ordner',
        'Onlinespeicher' => 'st:wolke', 'Vorhandene Sicherungen' => 'verlauf', 'Aufbewahrung' => 'archiv', 'Platzbedarf' => 'statistik', 'Umfang' => 'checkliste', 'Aushang' => 'dokument',
        'Paket für jeden Arbeitsplatz' => 'import', 'Namen von Praxisherz' => 'link', 'Zertifikat' => 'schloss', 'Servername' => 'st:server', 'Danach' => 'checkliste', 'Uhrzeit' => 'uhr', 'Installer' => 'einstellungen',
        'Bereich und Telefon' => 'telefon', 'Bereich, Telefon' => 'telefon', 'Bereiche' => 'team', 'Druckaufträge' => 'liste', 'Drucker' => 'drucken', 'Benutzer' => 'team', 'Gruppe' => 'team', 'Gemerkte Geräte' => 'bildschirm', 'Mein Arbeitsplatz' => 'bildschirm',
        'Hinweise' => 'glocke', 'Netz' => 'kopf:netz', 'Ports' => 'kopf:netz', 'Dienst' => '/verwaltung/sso', 'neu starten' => '/verwaltung/neustart', 'Weitere Module' => '/verwaltung/module', 'Installiert' => 'import', 'Verfügbar' => 'import',
        'Kanal' => 'aktualisieren', 'Zurück auf' => 'rueckgaengig', 'Einstellungen exportieren' => 'export', 'Zugang zu Modulen' => '/verwaltung/module', 'Ortsvorwahl' => 'telefon', 'Regeln' => 'filter', 'Liste aus T2med' => 'import', 'Alle Patienten löschen' => 'loeschen',
        'Regelmäßige Zeiten' => 'uhr', 'Feiertage' => 'kalender', 'Bereitschaftsdienst' => 'arzt', 'Vertretungspraxen' => 'arztpraxis', 'Wer vertritt wen' => 'arzt', 'Praxis anlegen' => 'arztpraxis', 'Vertretung für' => 'senden',
        'Nächste Schließungen' => 'kalender', 'Wir vertreten' => 'team', 'Vorschau' => 'ansehen', 'Neuer Eintrag' => 'bearbeiten', 'Eintrag ändern' => 'bearbeiten', 'So klingt' => 'mail',
    ];

    /** Status-Schild hinter Kartenüberschriften: Titel => [erledigt, Text wenn ja, Text wenn nein]. Wird je Seite gesetzt und beim Aufbau der Karten verbraucht. */
    public static array $status = [];

    /** Karten, die eingerichtet zuklappen: Überschriften. Offen bleibt, was fehlt, scheitert oder eine Antwort braucht. Wird je Seite gesetzt und beim Aufbau der Karten verbraucht. @var list<string> */
    public static array $zu = [];

    /** Überschrift mit Symbol davor und Status-Schild dahinter (einheitlich im ganzen Projekt). */
    public static function heading(string $titleHtml): string {
        $title = html_entity_decode(strip_tags($titleHtml), ENT_QUOTES, 'UTF-8');
        $svg = null;
        foreach (self::HEADINGS as $needle => $name) if (str_contains($title, $needle)) { $svg = Symbole::ALLE[$name] ?? self::ICONS[$name] ?? null; break; }
        $icon = $svg !== null ? '<svg class="h-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>' : '';
        $tag = '';
        if (isset(self::$status[$title])) {
            [$ok, $yes, $no, $art] = self::$status[$title] + [1 => 'eingerichtet', 2 => 'nicht eingerichtet', 3 => 'opt'];
            $tag = ' <span class="tag ' . ($ok ? 'ok' : $art) . '">' . ($ok ? '✓ ' . self::h($yes) : self::h($no)) . '</span>';
        }
        return $icon . $titleHtml . $tag;
    }

    /** Kleines Symbol für Knöpfe und Zeilen (ohne Seitenbezug). */
    public static function symbol(string $name): string {
        $paths = ['coins' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/>'];
        return '<svg class="h-ico sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
    }

    /** Blaue Zahl in der Seitenleiste: so viele Einrichtungspunkte sind auf dieser Seite noch offen (was genau, steht oben auf der Seite). */
    public static function offenZahl(int $n, bool $modul = false): string {
        $t = $n . ($n === 1 ? ' Punkt' : ' Punkte') . ' noch offen – ' . ($modul ? 'steht in den Einstellungen des Moduls' : 'steht oben auf der Seite');
        return '<span class="todo-dot todo-zahl" title="' . self::h($t) . '">' . $n . '</span>';
    }

    /** Knopf der Knopfleiste im Seitenkopf: Symbol und Text, die aktuelle Seite hervorgehoben, Zähler rot ($leise = grau, nur zur Kenntnis). */
    public static function reiter(string $href, string $label, string $icon, bool $aktuell, int $zaehler = 0, bool $leise = false): string {
        return '<a class="button ' . ($aktuell ? 'primary' : 'secondary') . ' mit-icon" href="' . self::h($href) . '"' . ($aktuell ? ' aria-current="page"' : '') . '>' . self::icon($icon) . self::h($label)
            . ($zaehler > 0 ? '<span class="zaehler' . ($leise ? ' leise' : '') . '">' . $zaehler . '</span>' : '') . '</a>';
    }

    /** Runder Drehpfeil im Seitenkopf (POST mit Aktion); $csrf ist das fertige Feld aus csrf(). */
    public static function drehpfeil(string $action, string $aktion, string $titel, string $csrf, bool $aus = false): string {
        return '<form method="post" action="' . self::h($action) . '" class="inline">' . $csrf . '<input type="hidden" name="aktion" value="' . self::h($aktion) . '">'
            . '<button class="secondary dreh" title="' . self::h($titel) . '" aria-label="' . self::h($titel) . '"' . ($aus ? ' disabled aria-busy="true"' : '') . '>' . self::icon('st:aktualisieren') . '</button></form>';
    }

    /**
     * Kasten „es läuft gerade“ (Module, Updates, Lizenz). Die Seite lädt dabei nicht neu: core.js fragt sie alle $sekunden im Hintergrund ab, tauscht nur
     * geänderte Teile (data-leise-teil) aus und lädt einmal richtig, wenn der Kasten nicht mehr dabei ist. Ohne Skript lädt die Seite wie früher neu.
     */
    public static function laeuft(int $sekunden, string $titel, string $text): string {
        return '<div class="working" role="status" aria-live="polite" data-leise="' . $sekunden . '">' . self::icon('uhr') . '<div data-leise-teil="stand"><strong>' . $titel . '</strong><p>' . $text . '</p></div></div>'
            . '<noscript><meta http-equiv="refresh" content="' . $sekunden . '"></noscript>';
    }

    /** Hilfe an Ort und Stelle: „?“-Knopf neben einer Überschrift oder Beschriftung. */
    public static function hilfe(string $text): string { return Symbole::hilfe($text); }

    /** Marke bzw. Zeile zur Quelle (aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei, von Hand): Symbole::QUELLEN. */
    public static function quelle(string $art): string { return Symbole::quelle($art); }
    /** @param string|list<string> $arten */
    public static function quellen(string|array $arten, string $wort = 'Quelle', string $dazu = ''): string { return Symbole::quellen($arten, $wort, $dazu); }

    public static function icon(string $href, string $fallback = 'app'): string {
        $key = strtok($href, '?#') ?: $href;
        $name = self::ALIAS[$key] ?? $key;
        $svg = Symbole::ALLE[$name] ?? self::ICONS[$key] ?? Symbole::ALLE[$fallback] ?? self::ICONS[$fallback] ?? self::ICONS['app'];
        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>';
    }

    /** Webpfad des Moduls mit Arbeitsplatz-Starter (web.starter), z. B. „/kasse“: core.js leitet „#launch=…“ dorthin weiter. */
    /** Modul-ID → Webpfad der Module mit Startkontexten ([[starters]]); leer, wenn es keine gibt. */
    public static array $starterMap = [];

    /** Adresse einer festen Datei der Basis: ?v=<Prüfsumme des Inhalts>, damit der Browser sie ein Jahr behalten darf und nach einem Update trotzdem die neue lädt. */
    public static function datei(string $name): string {
        static $v = [];
        $v[$name] ??= substr((string)@md5_file(dirname(__DIR__) . '/public/assets/' . $name), 0, 8);
        return '/assets/' . $name . ($v[$name] !== '' ? '?v=' . $v[$name] : '');
    }

    /** Ganze Seite. $nav: null = ohne Menü (Anmeldung), sonst ['login', 'admin' => bool, 'csrf', 'pfad', Zähler]. $eyebrow: Gruppe über dem Titel. */
    /**
     * $extra für Modulseiten im Rahmen von Praxisherz: 'kopf' = zusätzliche Tags im Kopf (Stylesheets, Skripte des Moduls), 'roh' = Inhalt unverändert
     * (ohne Überschrift und Karten), 'body' = zusätzliche Attribute am body.
     */
    public static function page(string $title, string $body, ?array $nav = null, string $practice = '', ?string $eyebrow = null, array $extra = []): string {
        $brand = '<a class="brand" href="/" title="Start"><span class="mark" aria-hidden="true"><svg class="mark-herz" viewBox="0 0 64 64" aria-hidden="true"><path d="M32 57C10 41 5 29 5 20 5 12 11 6 19 6c5 0 10 3 13 8 3-5 8-8 13-8 8 0 14 6 14 14 0 9-5 21-27 37z" fill="#fff"/><path d="M13 31h11l4-8 7 16 4-8h12" fill="none" stroke="#12695d" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>' . (!empty($nav['offenLogo']) ? '<span class="logo-dot" title="Die Einrichtung ist noch nicht abgeschlossen"></span>' : '') . '</span><span><strong>Praxisherz</strong>'
            . '<span class="sub">' . self::h($practice !== '' ? $practice : 'Praxis') . '</span></span></a>';
        $head = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . self::h($title) . ' – Praxisherz</title><link rel="icon" type="image/svg+xml" href="/assets/favicon.svg"><link rel="stylesheet" href="' . self::datei('core.css') . '"><script src="' . self::datei('vorab.js') . '"></script><script src="' . self::datei('core.js') . '" defer></script><script src="' . self::datei('passwort.js') . '" defer></script>' . ($extra['kopf'] ?? '') . '</head><body'
            . (self::$starterMap ? ' data-starter-map="' . self::h((string)json_encode(self::$starterMap)) . '"' : '') . (!empty($nav['sitzung']) ? ' data-sitzung="' . (int)$nav['sitzung'] . '"' : '') . (!empty($nav['karte']) ? ' data-karte="1"' : '') . (!empty($nav['ton']) ? ' data-ton="1"' : '')
            . ($nav !== null && (!empty($nav['admin']) || in_array('patienten', (array)($nav['basis'] ?? []), true)) ? ' data-verzeichnis="1"' . (!empty($nav['kimsuche']) ? ' data-kim-verzeichnis="1"' : '') : '')
            . (is_array($nav['notruf'] ?? null) ? ' data-notruf-stand="' . self::h((string)$nav['notruf']['datei']) . '" data-notruf-marke="' . self::h((string)$nav['notruf']['csrf']) . '" data-notruf-raum="' . self::h((string)$nav['notruf']['raum']) . '" data-notruf-takt="' . self::datei('notruf-takt.js') . '"' : '') . ($extra['body'] ?? '') . '>';
        if (!$nav) {
            return $head . '<div class="solo">' . $brand . '<main><h1>' . self::h($title) . '</h1>' . self::cards($body) . '</main></div></body></html>';
        }
        // Schmale Leiste (Wunsch des Nutzers 23.12.2026): Der Pfeil im Fuß lässt nur die Symbole stehen. Die Wahl steht im Cookie ph_leiste (core.js), damit
        // jede Seite – auch die der Module – gleich in der richtigen Breite aufgebaut wird und nichts springt.
        $schmal = ($_COOKIE['ph_leiste'] ?? '') === 'schmal';
        $klappen = '<button type="button" class="side-klappen" data-leiste-klappen aria-expanded="' . ($schmal ? 'false' : 'true') . '" title="' . ($schmal ? 'Leiste breit machen' : 'Leiste schmal machen, nur Symbole') . '" aria-label="Seitenleiste breit oder schmal">'
            . self::icon('zurueck') . '<small>Schmal</small></button>';
        // Kopf der Seitenleiste: Logo wie im übrigen Design, darunter der Bereich der angemeldeten Person (Avatar und Name) in ihrer Farbe (Wunsch des Nutzers 06.12.2026).
        $pf = (int)($nav['farbe'] ?? 0);
        $wer = (string)($nav['name'] ?? '') !== '' ? (string)$nav['name'] : (string)($nav['login'] ?? '');
        // Entwurf A (25.12.2026): eine Zeile – das Herz führt zur Startseite, daneben die Person in ihrer Farbe mit dem Knopf „Benutzer wechseln“. Der meldet ab;
        // die nächste Person landet auf ihrer eigenen Startseite (23.12.2026: die Seite der vorigen Person gab es für sie oft nicht).
        $wechsel = '<a class="wechsel" href="/wechseln" title="Benutzer wechseln: abmelden, damit sich die nächste Person an diesem PC anmelden kann" aria-label="Benutzer wechseln">' . self::icon('st:wechseln') . '</a>';
        $herz = str_replace('class="brand" href="/" title="Start"', 'class="brand" href="/" title="Zur Startseite" aria-label="Startseite"', substr($brand, 0, (int)strpos($brand, '<span><strong>'))) . '</a>';
        $login = (string)($nav['login'] ?? '');
        $kopf = '<div class="side-kopf' . ($pf >= 1 && $pf <= 20 ? ' pf-' . $pf : '') . '">' . $herz
            . '<div class="side-ich">' . ($wer !== '' ? '<a class="side-person" href="/konto" data-login="' . self::h($login) . '" title="Angemeldet als ' . self::h($wer . ($login !== '' && $login !== $wer ? ' (' . $login . ')' : '')) . ' – zu „Mein Konto“">' . self::avatar($wer, []) . '<span><strong>' . self::h($wer) . '</strong><small>' . self::h($practice !== '' ? $practice : 'Mein Konto') . '</small></span></a>' : '') . $wechsel . '</div></div>';
        // Notfallruf (Notruf.php): „Notfall“ und „Leise“, eine Sekunde halten; am Handy schwebend über der unteren Leiste. core.js füllt den Kasten darunter.
        $nr = is_array($nav['notruf'] ?? null) ? $nav['notruf'] : null;
        $notruf = $nr !== null && $nr['an'] ? '<div class="nf-knoepfe" role="group" aria-label="Notfallruf">'
            . '<button type="button" class="nf-rot" data-notruf="laut" title="Notfall: 1 Sekunde halten, dann ruft es alle PCs' . ($nr['raum'] !== '' ? ' nach „' . self::h($nr['raum']) . '“' : '') . '">' . self::icon('warnung') . '<span><strong>Notfall</strong><small data-notruf-text>1 Sekunde halten</small></span></button>'
            . '<button type="button" class="nf-leise" data-notruf="leise" title="Bitte leise kommen: 1 Sekunde halten. An anderen PCs erscheint ein kleines Fenster ohne Ton.">' . self::icon('glocke') . '<small>Leise</small></button></div>' : '';
        $path = (string)($nav['pfad'] ?? '');
        $badges = ['/verwaltung/einrichtung' => [(int)($nav['einrichtung'] ?? 0), 'Offene Punkte'], '/verwaltung/sicherung' => [(int)($nav['sicherung'] ?? 0), 'Hinweise zur Sicherung'], '/verwaltung/recall' => [(int)($nav['recall'] ?? 0), 'Heute fällige Erinnerungen'],
            '/verwaltung/hausbesuche' => [(int)($nav['hausbesuche'] ?? 0), 'Hausbesuche heute'],
            '/verwaltung/updates' => [(int)($nav['updates'] ?? 0), 'Neue Version verfügbar'], '/verwaltung/module' => [(int)($nav['module'] ?? 0), 'Neue Modulversion verfügbar']];
        $link = function (string $href, string $label, ?string $icon = null, string $sub = '') use ($path, $badges, $nav): string {
            $current = $path === $href || ($href !== '/' && str_starts_with($path, $href . '/'));
            [$n, $hint] = $badges[$href] ?? [0, ''];
            $todo = count(array_keys((array)($nav['offen'] ?? []), strtok($href, '?#') ?: $href, true));
            return '<a href="' . $href . '"' . ($current ? ' class="current" aria-current="page"' : '') . '><span>' . ($icon ?? self::icon($href)) . ($sub !== '' ? '<span class="menu-konto">' . self::h($label) . '<small>' . self::h($sub) . '</small></span>' : self::h($label)) . '</span>'
                . ($n > 0 ? '<span class="badge' . ($href === '/verwaltung/recall' ? ' leise' : '') . '" title="' . self::h($hint) . '">' . $n . '</span>' : '')
                . ($todo ? self::offenZahl($todo) : '') . '</a>';
        };
        // Suche (Entwurf A): Seiten, Einstellungen und Sprung in die Suche der Module; Ergebnisliste klappt darunter auf (core.js).
        $sucheP = !empty($nav['admin']) || in_array('patienten', (array)($nav['basis'] ?? []), true);
        $suche = '<div class="menu-suche" role="search">' . self::icon('suche') . '<input type="search" id="menu-suche" placeholder="' . ($sucheP ? 'Patient, Seite …' : 'Suchen …') . '" autocomplete="off" aria-label="' . ($sucheP ? 'Patienten, ' : '') . 'Seiten, Einstellungen und Vorgänge suchen" aria-controls="menu-treffer">'
            . '<kbd>Strg K</kbd><div id="menu-treffer" class="menu-treffer" role="listbox" hidden></div>'
            . '<script type="application/json" id="menu-suchindex">' . self::suchIndex($nav) . '</script>'
            . '<script type="application/json" id="ph-wege">' . self::wege($nav) . '</script></div>';
        // Zahl der Zeilen je Ansicht als Klasse zn-N: core.css verteilt danach die Höhe des Bildschirms auf die Zeilen.
        $zn = static fn(string $html): string => ' zn-' . max(6, min(30, substr_count($html, '<a ')));
        $menu = '<nav class="menu" aria-label="Menü">' . $suche;
        $alltag = '';
        // Anwendungen: nur noch ein Eintrag je Modul (mit Symbol des Moduls); der Punkt zeigt offene Einstellungen.
        if (!empty($nav['apps'])) {
            $links = '';
            $open = false;
            foreach ($nav['apps'] as $href => $label) {
                $meta = (array)($nav['appmeta'][$href] ?? []);
                $current = $path === rtrim($href, '/') || str_starts_with($path, $href);
                $open = $open || $current;
                $links .= '<div class="menu-app" draggable="true" data-app="' . self::h($href) . '"' . (preg_match('/^[a-z][a-z0-9-]{0,30}$/D', (string)($meta['id'] ?? '')) ? ' data-modul="' . self::h((string)$meta['id']) . '"' : '') . (!empty($meta['hinweise']) ? ' data-hinweise="' . self::h(rtrim($href, '/')) . '" data-name="' . self::h($label) . '"' : '') . '><a href="' . self::h($href) . '"' . ($current ? ' class="current" aria-current="page"' : '') . ' draggable="false" title="Zum Sortieren ziehen oder Alt + Pfeil nach oben/unten"><span>' . self::icon('modul:' . (string)($meta['id'] ?? ''), 'app') . self::h($label) . '</span>'
                    . (!empty($meta['todo']) ? self::offenZahl((int)$meta['todo'], true) : '') . '</a></div>';
            }
            // Reihenfolge wählt jeder selbst: per Ziehen (oder Alt + Pfeiltaste), im Browser gemerkt, siehe core.js.
            $alltag .= '<div class="menu-group" role="group" aria-label="Anwendungen" data-menu="anwendungen">' . $links . '</div>';
        }
        // Zwei Ansichten derselben Leiste (Entwurf A, Wahl des Nutzers 23.12.2026: „wird ganz schön lang und unübersichtlich“): Alltag (Anwendungen und Praxis)
        // und Einrichtung. Beide stehen immer im HTML – Zähler, Töne und die Leiste am Handy lesen die Anwendungen daraus –, core.js schaltet ohne Neuladen um.
        $group = null;
        $einrichtung = '';
        if ($nav['admin']) {
            foreach (self::MENU as $title2 => $teile) {
                $inhalt = '';
                foreach ($teile as $unter => $items) {
                    if (isset($items[$path]) || array_filter(array_keys($items), fn($h) => str_starts_with($path, $h . '/'))) $group = $title2;
                    // Je Abschnitt wie bei den Anwendungen per Ziehen oder Alt + Pfeil sortierbar (Reihenfolge im Browser, core.js).
                    $zeilen = '';
                    foreach ($items as $href => $label) $zeilen .= '<div class="menu-app" draggable="true" data-app="' . self::h($href) . '">'
                        . preg_replace('/^<a /', '<a draggable="false" title="Zum Sortieren ziehen oder Alt + Pfeil nach oben/unten" ', $link($href, $label), 1) . '</div>';
                    $inhalt .= $unter === '' ? $zeilen : '<div class="menu-unter" data-menu-teil="' . self::h(strtolower(preg_replace('/[^A-Za-z]/', '', $unter))) . '"><p class="menu-untertitel">' . self::h($unter) . '</p>' . $zeilen . '</div>';
                }
                if ($title2 === 'Praxis') $alltag .= '<details class="menu-group menu-fold" data-menu="praxis" open><summary class="menu-title">Praxis</summary>' . $inhalt . '</details>';
                else $einrichtung .= $inhalt;
            }
        }
        elseif (isset($nav['basis'])) {
            // Ohne Basis-Admin: nur die Seiten der Basis, für die ein Recht besteht (z. B. MFA: Öffnungszeiten, Patienten);
            // alle Angemeldeten sehen wenigstens die Urlaube (nur lesen; Wunsch des Nutzers).
            $b = (array)$nav['basis'];
            $alltag .= '<details class="menu-group menu-fold" data-menu="praxis" open><summary class="menu-title">Praxis</summary>'
                . (in_array('patienten', $b, true) ? $link('/verwaltung/patienten', 'Verzeichnis') : '')
                . (in_array('recall', $b, true) ? $link('/verwaltung/recall', 'Recall') : '')
                . (in_array('hausbesuche', $b, true) ? $link('/verwaltung/hausbesuche', 'Hausbesuche') : '')
                . (in_array('zeiten', $b, true) ? $link('/verwaltung/zeiten', 'Öffnungszeiten') : $link('/verwaltung/zeiten?ansicht=urlaube', 'Urlaube'))
                . (in_array('texte', $b, true) ? $link('/verwaltung/texte', 'Texte und Signatur') : '')
                . (in_array('verarbeitungen', $b, true) ? $link('/verwaltung/verarbeitungen', 'Verarbeitungen') : '') . '</details>';
        }
        $unten = '';
        $dort = false;
        if ($einrichtung !== '') {
            // Seiten der Verwaltung, die nicht zu „Praxis“ gehören (auch Lizenz, Gruppen, Assistent …), zeigen die Einrichtung.
            $dort = $group !== 'Praxis' && (str_starts_with($path, '/verwaltung/') || $path === '/hilfe/arbeitsplatz');
            $neu = (int)($nav['updates'] ?? 0) + (int)($nav['module'] ?? 0) + (int)($nav['sicherung'] ?? 0);
            $punkte = (int)($nav['einrichtung'] ?? 0);
            $zahl = $punkte > 0 ? '<span class="todo-dot todo-zahl" title="' . $punkte . ($punkte === 1 ? ' Punkt' : ' Punkte') . ' der Einrichtung noch offen">' . $punkte . '</span>' : '';
            $unten = '<a class="menu-wechsel" href="/verwaltung/einrichtung" data-menu-zeigen="einrichtung"' . ($dort ? ' aria-current="true"' : '') . '>' . self::icon('settings') . '<small>Einrichtung</small>'
                . ($neu > 0 ? '<span class="badge" title="Neue Versionen oder Hinweise zur Sicherung">' . $neu . '</span>' : $zahl) . '</a>';
            $einrichtung = '<a class="menu-zurueck" href="/" data-menu-zeigen="alltag"><span><span class="menu-pfeil" aria-hidden="true">←</span>Alle Anwendungen</span></a>'
                . '<div class="menu-group"><a href="/verwaltung/einrichtung"' . ($path === '/verwaltung/einrichtung' ? ' class="current" aria-current="page"' : '') . '><span>' . self::icon('start:einrichtung') . 'Offene Punkte</span>' . $zahl . '</a></div>'
                . $einrichtung . '<div class="menu-group menu-ende"><a href="/verwaltung/server?bereich=neustart"><span>' . self::icon('/verwaltung/neustart') . 'Neu starten</span></a></div>';
            $menu .= '<div class="menu-ansicht' . $zn($alltag) . '" data-menu-ansicht="alltag"' . ($dort ? ' hidden' : '') . '>' . $alltag . '</div><div class="menu-ansicht' . $zn($einrichtung) . '" data-menu-ansicht="einrichtung"' . ($dort ? '' : ' hidden') . '>' . $einrichtung . '</div>';
        } else {
            $menu .= '<div class="menu-ansicht' . $zn($alltag) . '" data-menu-ansicht="alltag">' . $alltag . '</div>';
        }
        $menu .= '</nav>';
        // Fuß: Einrichtung | Hilfe | Schmal. Abmelden steht auf der Seite „Mein Konto“, „Tastatur“ auf der Hilfe (F1 geht überall).
        $hilfe = '<a class="hilfe-link" href="/hilfe"' . ($path === '/hilfe' || (str_starts_with($path, '/hilfe/') && $path !== '/hilfe/arbeitsplatz') ? ' aria-current="page"' : '') . ' title="Anleitungen zu Praxisherz (F1 zeigt die Tasten)">' . self::icon('hilfe') . '<small>Hilfe</small></a>';
        $foot = '<div class="side-foot">' . $unten . $hilfe . $klappen . '</div>';
        // Jede Seite im Rahmen hat die kleine Zeile über dem Titel (sonst springt der Titel beim Wechsel); ohne Gruppe steht dort der Produktname.
        $eyebrow = ($eyebrow ?? $group) ?: ($nav !== null ? 'Praxisherz' : '');
        // 'werkzeuge': Knopfleiste rechts im Seitenkopf (docs/MODUL-GESTALTUNG.md); solche Seiten sind breit wie die Module.
        $werkzeuge = (string)($extra['werkzeuge'] ?? '');
        // 'unter': eine Zeile unter dem Titel (Startseite: Datum und Sprechzeit).
        $titel = ($eyebrow ? '<p class="eyebrow">' . self::h($eyebrow) . '</p>' : '') . '<h1>' . self::h($title) . '</h1>' . (($extra['unter'] ?? '') !== '' ? '<p class="seiten-unter">' . self::h((string)$extra['unter']) . '</p>' : '');
        $inner = !empty($extra['roh']) ? $body : ($werkzeuge !== '' ? '<header class="seitenkopf"><div>' . $titel . '</div><nav class="start-tools" aria-label="' . self::h($title) . '">' . $werkzeuge . '</nav></header>'
            : ($nav !== null && $path !== '/' ? '<header class="seitenkopf"><div>' . $titel . '</div></header>' : $titel)) . self::cards($body);
        // „?“ neben dem Titel jeder Seite, auch der Module: öffnet die passende Hilfe in einem neuen Tab, damit nichts Eingetipptes verloren geht.
        if (!preg_match('#^/hilfe(/(?!arbeitsplatz$)|$)#D', $path)) {
            $inner = (string)preg_replace('#</h1>#', '</h1><a class="hilfe-knopf seiten-hilfe" href="' . self::h(Hilfe::zurSeite($path . '?' . ($nav['frage'] ?? (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY)))) . '" target="_blank" rel="noopener" title="Hilfe zu dieser Seite (neuer Tab)" aria-label="Hilfe zu dieser Seite">'
                . self::icon('hilfe') . '</a>', $inner, 1);
        }
        $klasse = !empty($extra['roh']) ? ' class="modul"' : ($werkzeuge !== '' || !empty($extra['breit']) ? ' class="breit"' : '');
        // Mobile Ansicht (Entwurf B „Leiste unten“, Wahl des Nutzers 29.11.2026): Start, die ersten drei Anwendungen und „Mehr“. core.js setzt die
        // Reihenfolge und die Zähler aus der Seitenleiste; „Mehr“ zeigt die Seitenleiste als ganze Seite. Am PC ist die Leiste unsichtbar (core.css).
        $mpunkt = fn(string $href, string $icon, string $label, bool $an, string $attr = '') => '<a href="' . self::h($href) . '"' . ($an ? ' class="an" aria-current="page"' : '') . $attr . '>' . $icon . '<small>' . self::h($label) . '</small></a>';
        $mnav = $mpunkt('/', self::icon('/'), 'Start', $path === '/');
        $inApp = false;
        // Die ersten drei Anwendungen; ist die gerade geöffnete nicht darunter, nimmt sie den dritten Platz ein (man sieht, wo man ist).
        $alleApps = (array)($nav['apps'] ?? []);
        $drei = array_slice($alleApps, 0, 3, true);
        foreach ($alleApps as $href => $label) {
            if (($path === rtrim((string)$href, '/') || str_starts_with($path, (string)$href)) && !isset($drei[$href])) $drei = array_slice($drei, 0, 2, true) + [$href => $label];
        }
        foreach ($drei as $href => $label) {
            $an = $path === rtrim((string)$href, '/') || str_starts_with($path, (string)$href);
            $inApp = $inApp || $an;
            $mnav .= $mpunkt((string)$href, self::icon('modul:' . (string)(($nav['appmeta'][$href] ?? [])['id'] ?? ''), 'app'), (string)$label, $an, ' data-mnav-app="' . self::h((string)$href) . '"');
        }
        $mnav = '<nav class="mnav' . ($dort ? ' hier-einrichtung' : '') . '" aria-label="Schnellzugriff">' . $mnav . '<button type="button" data-mnav-mehr aria-expanded="false"' . ($path !== '/' && !$inApp ? ' class="an"' : '') . '>'
            . self::icon('st:mehr') . '<small>Mehr</small></button></nav>';
        $ansicht = '<button type="button" class="link ansicht-wahl" data-ansicht hidden></button>';
        // in-einrichtung färbt das Menü hellblau (core.css); core.js schaltet die Klasse mit der Ansicht um.
        return $head . '<div class="layout' . ($dort ? ' in-einrichtung' : '') . '"><aside class="side' . ($schmal ? ' schmal' : '') . '">' . $kopf . $notruf . $menu . $foot . $ansicht . '</aside><main' . $klasse . '>' . $inner . '</main>' . $mnav . '</div></body></html>';
    }

    /** Inhalt in Karten aufteilen: Jede Überschrift h2 beginnt eine neue Karte; Meldungen am Anfang bleiben darüber. */
    public static function cards(string $body): string {
        if (str_contains($body, 'class="card')) {
            $body = preg_replace_callback('#<h2>([^<]*)</h2>#', fn($h) => '<h2>' . self::heading($h[1]) . '</h2>', $body) ?? $body;
            self::$status = [];
            return $body;
        }
        $lead = '';
        while (preg_match('#^\s*(<p class="(?:error|notice)"[^>]*>.*?</p>)#s', $body, $m)) { $lead .= $m[1]; $body = substr($body, strlen($m[0])); }
        // Nur Überschriften auf oberster Ebene beginnen eine Karte; eine h2 in einem offenen div/form (z. B. Update-Kasten) darf den Aufbau nicht zerreißen.
        $cuts = [0];
        $depth = 0;
        if (preg_match_all('#<(/?)(div|form|section|details|table|ul|ol|pre|fieldset)\b[^>]*>|<h2[ >]#', $body, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($found as $tag) {
                if (str_starts_with($tag[0][0], '<h2')) { if ($depth === 0 && $tag[0][1] > 0) $cuts[] = $tag[0][1]; }
                elseif ($tag[1][0] === '/') $depth = max(0, $depth - 1);
                else $depth++;
            }
        }
        $cuts[] = strlen($body);
        $parts = [];
        for ($k = 0; $k + 1 < count($cuts); $k++) $parts[] = substr($body, $cuts[$k], $cuts[$k + 1] - $cuts[$k]);
        $out = $lead;
        foreach ($parts as $part) {
            if (trim($part) === '') continue;
            // Selten gebrauchte Abschnitte klappen zu (Überschrift bleibt sichtbar); Abschnitte mit Fehlermeldung bleiben offen.
            if (preg_match('#^\s*<h2>([^<]*)</h2>(.*)$#s', $part, $m) && in_array(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), self::COLLAPSED, true) && !str_contains($part, 'class="error"')) {
                $out .= '<section class="card"><details class="fold"><summary><h2>' . self::heading($m[1]) . '</h2></summary>' . $m[2] . '</details></section>';
                continue;
            }
            if (preg_match('#^\s*<h2>([^<]*)</h2>(.*)$#s', $part, $m) && in_array($t = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), self::$zu, true) && isset(self::$status[$t])
                && (self::$status[$t][2] === 'aus' && !self::$status[$t][0] || (self::$status[$t][0] && !preg_match('#class="(?:error|notice warn)"|data-offen#', $m[2])))) {
                $out .= '<details class="card klappkarte"><summary><h2>' . self::heading($m[1]) . '</h2></summary>' . $m[2] . '</details>';
                continue;
            }
            $out .= '<section class="card">' . $part . '</section>';
        }
        // Alle noch schlichten Überschriften (auch in verschachtelten Abschnitten) mit Symbol und Status versehen.
        $out = preg_replace_callback('#<h2>([^<]*)</h2>#', fn($h) => '<h2>' . self::heading($h[1]) . '</h2>', $out) ?? $out;
        self::$status = self::$zu = [];
        return $out;
    }

    public static function csrf(string $token): string { return '<input type="hidden" name="csrf" value="' . self::h($token) . '">'; }

    public static function error(?string $message): string { return $message ? '<p class="error" role="alert">' . self::h($message) . '</p>' : ''; }

    /** Ergebnis einer Aktion nur kurz nach der Aktion zeigen (sonst stünde „Gespeichert.“ noch Tage später da). */
    public static function frisch(?array $last, int $seconds = 600): ?array {
        $t = (int)($last['zeit'] ?? $last['time'] ?? 0);
        return $last !== null && $t > 0 && $t >= time() - $seconds ? $last : null;
    }
    public static function notice(?string $message): string { return $message ? '<p class="notice" role="status">' . self::h($message) . '</p>' : ''; }

    public static function input(string $name, string $label, string $type = 'text', string $value = '', string $extra = ''): string {
        return '<label>' . self::h($label) . '<input type="' . $type . '" name="' . $name . '" value="' . self::h($value) . '" ' . $extra . '></label>';
    }

    /** Rollen-Symbol: Admin = Schild mit Haken, Arzt = Stethoskop, MFA = Person mit Herz, sonst Personengruppe. */
    public static function role(string $name): string {
        $key = match (strtolower($name)) { 'admin' => 'rolle:admin', 'arzt' => 'rolle:arzt', 'mfa' => 'rolle:mfa', default => 'rolle:gruppe' };
        return '<span class="rolle" title="' . self::h($name) . '">' . self::icon($key) . '</span>';
    }

    /** Akademische Titel vor dem Namen („Dr. med.“, „Prof.“, „Dipl.-Med.“): zählen nicht zu den Initialen. Gleich wie Personal::TITEL (Test). */
    public const TITEL = '/^(?:(?:dr|prof|priv|doz|pd|dipl|univ|habil|med|dent|vet|rer|nat|phil|psych|mag|medic|physiol|biol|hum|oec|ing|h\.\s?c)[.\-]+)+(?:med|psych|dent)?$|^(?:dr|prof|pd|med)$|^(?-i:[hc])\.$/iu';

    /** Initialen einer Person: die Anfangsbuchstaben der ersten zwei Wörter des Namens, ohne Titel („Dr. med. Erika Beispiel“ → „EB“). */
    public static function initialen(string $name): string {
        $worte = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: [], static fn(string $w): bool => $w !== ''));
        $ohne = array_values(array_filter($worte, static fn(string $w): bool => preg_match(self::TITEL, $w) !== 1));
        return implode('', array_map(static fn(string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($ohne ?: $worte, 0, 2)));
    }

    /** Avatar: Initialen im Kreis, unten rechts das Symbol der wichtigsten Rolle (Admin vor Arzt vor MFA vor sonstigen). $small für Listen. */
    public static function avatar(string $name, array $roles, bool $admin = false, bool $small = false, int $farbe = 0): string {
        $ini = self::initialen($name);
        $badge = '';
        $pick = $admin ? 'Admin' : null;
        foreach (['Admin', 'Arzt', 'MFA'] as $k) if ($pick === null && in_array($k, $roles, true)) $pick = $k;
        $pick ??= $roles[0] ?? null;
        if ($pick !== null) $badge = '<span class="rb">' . self::role($pick) . '</span>';
        return '<span class="avatar' . ($small ? ' klein' : '') . ($farbe >= 1 && $farbe <= 20 ? ' pf-' . $farbe : '') . '" aria-hidden="true">' . self::h($ini !== '' ? $ini : '?') . $badge . '</span>';
    }

    public static function checkbox(string $name, string $value, string $label, bool $checked, bool $disabled = false): string {
        return '<label class="check"><input type="checkbox" name="' . $name . '" value="' . self::h($value) . '"' . ($checked ? ' checked' : '') . ($disabled ? ' disabled' : '') . '> ' . self::h($label) . '</label>';
    }

    public static function date(int $time): string { return $time > 0 ? date('d.m.Y H:i', $time) : '–'; }

    /** Wiederherstellungscodes zum einmaligen Anzeigen und Ausdrucken. */
    public static function codes(array $codes): string {
        return '<div class="codes"><p><strong>Wiederherstellungscodes – jetzt ausdrucken oder notieren.</strong> Jeder Code gilt einmal, wenn das Telefon mit der '
            . 'Authenticator-App fehlt. Sie werden nur jetzt angezeigt.</p><ol>' . implode('', array_map(fn($c) => '<li><code>' . self::h($c) . '</code></li>', $codes))
            . '</ol><button type="button" data-print>Drucken</button></div>';
    }
}
