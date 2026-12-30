<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Platzhalter für Briefvorlagen in T2med (ODT) mit Prüfer. Die Namen folgen der Liste, die eine Praxis im Dezember 2026 aus T2med geliefert hat; die Erklärungen sind eigene.
 * T2med kann mit einem Update neue Platzhalter bekommen: Was hier fehlt, meldet der Prüfer deshalb als Hinweis, nicht als Fehler.
 *
 * GRUPPEN: Gruppe → [Erklärung, Felder (mit Leerzeichen getrennt), Funktionen]. Funktion → [Parameter, vorgeschlagene Zieltabelle, Spalten, Parameter im Beispiel, Zeilen].
 * Parameter „name=art“: zahl, datum, mass, liste, A|B (genau einer), ;A|B (mehrere mit Strichpunkt), +A|B (mehrere mit senkrechtem Strich).
 */
final class Platzhalter {
    private const JN = 'JA|NEIN';
    private const ZEITRAUM = 'max=zahl tage=zahl wochen=zahl quartale=zahl jahre=zahl';
    private const SORT = 'sortierung=AUFSTEIGEND|ABSTEIGEND';
    private const AUSR = 'ausrichtung=STANDARD|TRANSPONIERT';
    private const STD = self::ZEITRAUM . ' ' . self::AUSR . ' ' . self::SORT;
    private const LAND = 'format=LANG|KURZ schrift=GROSS|KLEIN';
    private const LABOR = 'masseinheit=JA|NEIN normwertbereich=JA|NEIN grenzwertindikator=JA|NEIN langbezeichnung=JA|NEIN idents=liste filter=liste ' . self::SORT;
    private const TRENNER = 'trennzeichen=KOMMA|LEERZEICHEN|TAB|SEMIKOLON|DOPPELPUNKT datum=JA|NEIN';
    private const EINHEIT = 'einheit=JA|NEIN';
    private const DATUM = 'format=datum';
    private const BILD = 'filter=;BEFUND_BILD|BEFUND_DOKUMENT|BEFUND_FAX|BEFUND_SONOGRAPHIE|BENUTZERDEFINIERT format=A3|A4|A5|A6 rotation=JA|NEIN';
    private const BEZIEHUNG = 'beziehungstyp=SONSTIGE|KIND|GESCHWISTER|EHEPARTNER|GROSS_KIND|ELTERNGESCHWISTER|GESCHWISTER_2_GRADES|LEBENSABSCHNITTSPERSON|STIEFKIND|STIEFGESCHWISTER|ADOPTIVKIND|ADOPTIVGESCHWISTER|HALBGESCHWISTER|SCHWIEGERKIND|SCHWIEGERGESCHWISTER|FREUND'
        . '|GESETZLICHER_BETREUTER|SONSTIGER_BETREUER|APOTHEKE|PFLEGEDIENST|SENIORENHEIM|SENIORENWOHNGRUPPE|TAGESGASPFLEGE|KINDERGARTEN|KITA|PHYSIOTHERAPIE|REHA|KRANKENHAUS|WOHNHEIM|WOHNGRUPPE|BEHINDERTENWOHNHEIM|BEHINDERTENWERKSTATT|JUGENDHEIM|JUGENDWOHNGRUPPE'
        . '|ARBEITGEBER|SOZIALAMT|JUGENDAMT|SONSTIGES|SCHULE';
    private const ARTIKEL = ['derDie' => [], 'desDer' => [], 'demDer' => [], 'denDie' => [], 'ihresIhrer' => [], 'herrFrau' => [], 'herrnFrau' => []];
    private const ANSCHRIFT = ['plzOrt' => [], 'strasseHausnummer' => []];
    private const ARZT = 'anrede titel vorname namenszusatz nachname lanr plz ort strasse hausnummer telefon fax email floskel briefstart schlusssatz';
    private const ARZT_F = self::ANSCHRIFT + ['facharztBezeichnung' => ['berechnet=JA|NEIN'], 'vollstaendigerName' => [], 'vollstaendigeBriefAnrede' => [], 'bezeichnung' => [], 'lieberLiebe' => [], 'werterWerte' => []] + self::ARTIKEL;
    private const MESSEN = 'quartale=1,sortierung=absteigend,felder=';

    public const GRUPPEN = [
        'Patient' => ['Der Patient, zu dem der Brief gehört', 'anrede titel vorname namenszusatz vorsatzwort nachname strasse hausnummer plz ort hinweisAdresse zusatzAdresse telefonPrivat telefonMobil telefonSonstiges fax geburtsdatum geburtsort sterbedatum nummer geschlecht alter email land postfach postfachPlz postfachOrt postfachLand',
            ['vollstaendigerName' => []] + self::ANSCHRIFT + ['briefAnrede' => [], 'bezeichnung' => [], 'beruf' => [], 'staatsangehoerigkeit' => ['format=LANG|KURZ'], 'derPatientDiePatientin' => [], 'desPatientenDerPatientin' => [], 'demPatientenDerPatientin' => [], 'denPatientenDiePatientin' => [], 'patientenPatientin' => [],
                'lieberLiebe' => [], 'werterWerte' => [], 'geschlechtZeichen' => ['schrift=KLEIN|GROSS'], 'telefonnummern' => [], 'geburtsdatum' => [self::DATUM, '', 0, 'format=TT.MM.JJJJ'], 'istVerstorben' => [], 'land' => [self::LAND], 'erstKontakt' => []] + self::ARTIKEL],
        'Behandlungsfall' => ['Versicherung und Unfallangaben des Behandlungsfalls', 'kostentraegername versichertennummer versichertenart versichertenstatus aufnahmeDatum aufnahmeUhrzeit beschaeftigtAls beschaeftigtBei beschaeftigtSeit unfalltag unfallbetriebName aktenzeichen',
            ['unfallversicherungstraegerName' => [], 'unfallversicherungstraegerIK' => [], 'pflegekasseIK' => [], 'pflegekasseName' => []]],
        'Personalienfeld' => ['Die Angaben des Personalienfelds wie auf Formularen', 'kassenname wop nachname vorname geburtsdatum strasse_hausnummer laenderkennzeichen_plz_ort versicherungsschutzende kostentraegerkennung versichertennummer versichertenstatus betriebsstaettennummer lanr ausstellungsdatum', []],
        'Kostentraeger' => ['Die Krankenkasse oder ein anderer Kostenträger', 'name ik ktab vknr fax email telefon strasse hausnummer plz ort wop', self::ANSCHRIFT + ['bedruckungsname' => []]],
        'Rechnungsempfaenger' => ['Wer die Rechnung bekommt', 'anrede titel vorname namenszusatz vorsatzwort nachname strasse hausnummer plz ort hinweisAdresse zusatzAdresse postfach telefonPrivat telefonMobil email',
            ['vollstaendigerName' => []] + self::ANSCHRIFT + ['briefAnrede' => [], 'bezeichnung' => [], 'telefonnummern' => [], 'land' => [self::LAND]] + self::ARTIKEL],
        'Unfallversicherungstraeger' => ['Die zuständige Berufsgenossenschaft oder Unfallkasse', 'name ik geschaeftsstelle strasse hausnummer plz ort telefon fax', []],
        'Arzt' => ['Der behandelnde Arzt der Praxis', 'name lanr strasse hausnummer plz ort telefon email fax', ['facharztBezeichnung' => [], 'berufsbezeichnung' => [], 'vollstaendigerName' => []]],
        'Behandlungsort' => ['Die Praxis (Betriebsstätte)', 'name bsnr plz ort strasse hausnummer telefon fax email', self::ANSCHRIFT + ['adressStempel' => ['', 'Behandlungsort', 1], 'briefkopf' => ['breite=mass hoehe=mass', '', 0, 'breite=8cm,hoehe=passend']]],
        'Bankverbindung' => ['Das Konto der Praxis', 'bank iban bic empfaenger', ['iban' => ['format=F|G|FG', '', 0, 'format=g']]],
        'AdressierterArzt' => ['Der Arzt, an den der Brief geht', self::ARZT . ' praxisname', self::ARZT_F],
        'Hausarzt' => ['Der Hausarzt des Patienten', self::ARZT, self::ARZT_F],
        'Beziehung' => ['Angehörige, Betreuer und Einrichtungen, die beim Patienten eingetragen sind',
            'anrede titel vorname namenszusatz vorsatzwort nachname strasse hausnummer plz ort hinweisAdresse zusatzAdresse postfach postfachPlz postfachOrt postfachLand telefonPrivat telefonMobil telefonArbeit telefonSonstiges fax email geburtsdatum geburtsort sterbedatum nummer geschlecht alter land',
            ['artDerBeziehung' => [self::BEZIEHUNG], 'vollstaendigerName' => [self::BEZIEHUNG], 'plzOrt' => [self::BEZIEHUNG], 'strasseHausnummer' => [self::BEZIEHUNG], 'briefAnrede' => [self::BEZIEHUNG], 'anschriften' => [self::BEZIEHUNG, 'Anschriften', 3, 'beziehungstyp=PFLEGEDIENST'], 'lieberLiebe' => [], 'werterWerte' => []] + self::ARTIKEL],
        'Karteikarte' => ['Einträge aus der Karteikarte', '', [
            'ausgewaehlteEintraege' => [self::AUSR . ' ' . self::SORT, 'Karteikarte', 2], 'alleEintraege' => [self::STD . ' filter=liste', 'AlleEintraege', 2, 'max=15,filter=Dokumente|Cave'], 'caveEintraege' => [self::STD, 'Cave', 2, 'max=5'], 'anamneseEintraege' => [self::STD, 'Anamnesen', 2, 'max=5'],
            'befundEintraege' => [self::STD, 'Befunde', 2, 'quartale=1,max=5'], 'therapieEintraege' => [self::STD, 'Therapien', 2, 'jahre=1,max=5'], 'medikationsplanEintraege' => [self::STD, 'Medikation', 2, 'jahre=1,max=5'], 'laborEintraege' => [self::STD, 'Laboreintraege', 2, 'max=5'], 'allergieEintraege' => [self::STD, 'Allergie', 2, 'quartale=1,max=5'],
            'ausgewaehlteTexte' => [self::SORT], 'alleTexte' => [self::ZEITRAUM . ' filter=liste ' . self::SORT, '', 0, 'max=5'], 'alleTexteMitUeberschriften' => [self::ZEITRAUM . ' filter=liste ' . self::SORT, '', 0, 'max=5']]],
        'Diagnosen' => ['Diagnosen nach Art', '', ['alleDauerhaften' => [self::STD, 'Dauerdiagnosen', 2], 'aktiveDauerhafte' => [self::STD, 'DauerdiagnosenAktiv', 2], 'alleAkuten' => [self::STD, 'Akutdiagnosen', 2], 'aktiveAnamnestische' => [self::STD, 'AnamnestischeDiagnosen', 2],
            'inAbrechnung' => [self::AUSR . ' ' . self::SORT, 'Abrechnung', 2], 'aktiveNachPrioritaet' => [self::STD, 'DiagnosenMitPrioritaet', 2]]],
        'Allergien' => ['Eingetragene Allergien', '', ['alleAllergien' => [self::STD, 'Allergien', 2]]],
        'Laborblatt' => ['Laborwerte', '', ['alleEintraege' => [self::ZEITRAUM . ' ' . self::AUSR . ' ' . self::LABOR, 'Laborblatt1', 9, '', 3], 'ausgewaehlteEintraege' => [self::AUSR . ' ' . self::LABOR, 'Laborblatt2', 7, 'masseinheit=ja,normwertbereich=ja,grenzwertindikator=ja,langbezeichnung=ja', 3],
            'alleErgebnisse' => [self::ZEITRAUM . ' ' . self::LABOR . ' ' . self::TRENNER], 'ausgewaehlteErgebnisse' => [self::ZEITRAUM . ' ' . self::LABOR . ' ' . self::TRENNER, '', 0, 'masseinheit=ja,normwertbereich=ja,langbezeichnung=ja,datum=nein,max=1']]],
        'Marcumarplan' => ['Der Dosierplan für Marcumar', '', ['alleEintraege' => [self::STD . ' keineBemerkung=JA|NEIN', 'Marcumarplan', 12, 'quartale=1', 3]]],
        'Blutdruck' => ['Blutdruckwerte', '', ['alleEintraege' => [self::STD . ' felder=+kommentar|bemerkung|systolisch|diastolisch|puls', 'Blutdruck', 5, self::MESSEN . 'kommentar|systolisch|diastolisch|puls'], 'systolisch' => [self::EINHEIT], 'diastolisch' => [self::EINHEIT], 'puls' => [self::EINHEIT], 'datum' => [self::DATUM], 'kommentar' => []]],
        'Blutzucker' => ['Blutzuckerwerte', '', ['alleEintraege' => [self::STD . ' felder=+kommentar|blutzucker', 'Blutzucker', 3, 'sortierung=absteigend,felder=kommentar|blutzucker'], 'blutzucker' => [self::EINHEIT], 'datum' => [self::DATUM], 'kommentar' => []]],
        'Koerpermass' => ['Größe, Gewicht und weitere Körpermaße', '', ['alleEintraege' => [self::STD . ' felder=+alter|gewicht|groesse|bemerkung|kopf|huefte|taille|bmi|whr', 'Koerpermass', 7, self::MESSEN . 'bemerkung|alter|gewicht|groesse|bmi|kopf', 3],
            'gewicht' => [self::EINHEIT], 'groesse' => [self::EINHEIT], 'kopf' => [self::EINHEIT], 'huefte' => [self::EINHEIT], 'taille' => [self::EINHEIT], 'bmi' => [self::EINHEIT], 'whr' => [], 'datum' => [self::DATUM], 'bemerkung' => []]],
        'Koerpertemperatur' => ['Gemessene Temperatur', '', ['alleEintraege' => [self::STD . ' felder=+kommentar|temperatur|messposition', 'Koerpertemperatur', 4, self::MESSEN . 'kommentar|temperatur|messposition'], 'temperatur' => [self::EINHEIT], 'messposition' => [self::EINHEIT], 'datum' => [self::DATUM], 'kommentar' => []]],
        'Sauerstoffsaettigung' => ['Sauerstoffsättigung', '', ['alleEintraege' => [self::STD . ' felder=+kommentar|saettigung|herzfrequenz', 'Sauerstoffsaettigung', 4, self::MESSEN . 'kommentar|saettigung|herzfrequenz'], 'saettigung' => [self::EINHEIT], 'herzfrequenz' => [self::EINHEIT], 'datum' => [self::DATUM], 'kommentar' => []]],
        'Schwangerschaft' => ['Angaben zur Schwangerschaft', 'untersuchungsdatum letzteRegel zykluslaenge schwangerschaftswoche geburtstermin', ['untersuchungsdatum' => [self::DATUM], 'geburtstermin' => [self::DATUM], 'mutterschutzBeginn' => [self::DATUM], 'mutterschutzEnde' => [self::DATUM], 'schwangerschaftsausgang' => []]],
        'Termin' => ['Termine des Patienten', '', ['alleTermine' => [self::STD . ' typen=liste', 'Termine', 2, 'max=15'], 'alleTermintexte' => [self::STD . ' typen=liste', '', 0, 'max=15']]],
        'Bilder' => ['Bilder aus der Karteikarte. Je Bild entsteht eine Seite; die Seitenvorlage muss auch als Folgevorlage eingestellt sein.', '', ['alleEintraege' => [self::BILD . ' max=zahl', '', 0, 'filter=BEFUND_BILD,format=A5,max=5,rotation=ja'], 'ausgewaehlteEintraege' => [self::BILD, '', 0, 'filter=BEFUND_BILD,format=A5,rotation=ja']]],
        'Sonstiges' => ['Datum von heute', '', ['aktuellesDatum' => ['format=datum offset=zahl tage=JA|NEIN wochen=JA|NEIN monate=JA|NEIN jahre=JA|NEIN', '', 0, 'format=TT.MM.JJJJ']]],
    ];

    /** Kurze Erklärung je Name; „Gruppe.name“ geht vor „name“. */
    private const WORTE = [
        'anrede' => 'Anrede', 'titel' => 'Titel', 'vorname' => 'Vorname', 'namenszusatz' => 'Namenszusatz', 'vorsatzwort' => 'Vorsatzwort, z. B. „von“', 'nachname' => 'Nachname', 'strasse' => 'Straße', 'hausnummer' => 'Hausnummer', 'plz' => 'Postleitzahl', 'ort' => 'Ort',
        'hinweisAdresse' => 'Hinweis zur Adresse', 'zusatzAdresse' => 'Adresszusatz', 'telefonPrivat' => 'Telefon privat', 'telefonMobil' => 'Telefon mobil', 'telefonArbeit' => 'Telefon bei der Arbeit', 'telefonSonstiges' => 'Weitere Telefonnummer', 'telefon' => 'Telefon', 'fax' => 'Fax', 'email' => 'E-Mail',
        'geburtsdatum' => 'Geburtsdatum', 'geburtsort' => 'Geburtsort', 'sterbedatum' => 'Sterbedatum', 'nummer' => 'Nummer', 'geschlecht' => 'Geschlecht', 'alter' => 'Alter', 'land' => 'Land', 'postfach' => 'Postfach', 'postfachPlz' => 'Postleitzahl des Postfachs', 'postfachOrt' => 'Ort des Postfachs', 'postfachLand' => 'Land des Postfachs',
        'vollstaendigerName' => 'Voller Name mit Titel', 'plzOrt' => 'Postleitzahl und Ort', 'strasseHausnummer' => 'Straße mit Hausnummer', 'briefAnrede' => 'Anrede für den Briefanfang', 'bezeichnung' => 'Bezeichnung der Person', 'beruf' => 'Beruf', 'staatsangehoerigkeit' => 'Staatsangehörigkeit',
        'derPatientDiePatientin' => '„der Patient“ oder „die Patientin“', 'desPatientenDerPatientin' => '„des Patienten“ oder „der Patientin“', 'demPatientenDerPatientin' => '„dem Patienten“ oder „der Patientin“', 'denPatientenDiePatientin' => '„den Patienten“ oder „die Patientin“', 'patientenPatientin' => '„Patienten“ oder „Patientin“',
        'lieberLiebe' => '„lieber“ oder „liebe“', 'werterWerte' => '„werter“ oder „werte“', 'derDie' => '„der“ oder „die“', 'desDer' => '„des“ oder „der“', 'demDer' => '„dem“ oder „der“', 'denDie' => '„den“ oder „die“', 'ihresIhrer' => '„Ihres“ oder „Ihrer“', 'herrFrau' => '„Herr“ oder „Frau“', 'herrnFrau' => '„Herrn“ oder „Frau“',
        'geschlechtZeichen' => 'Geschlecht als Buchstabe', 'telefonnummern' => 'Alle Telefonnummern', 'istVerstorben' => 'Angabe, ob verstorben', 'erstKontakt' => 'Erster Kontakt mit der Praxis',
        'kostentraegername' => 'Name der Krankenkasse', 'versichertennummer' => 'Versichertennummer', 'versichertenart' => 'Versichertenart', 'versichertenstatus' => 'Versichertenstatus', 'aufnahmeDatum' => 'Tag der Aufnahme (nur Berufsgenossenschaft)', 'aufnahmeUhrzeit' => 'Uhrzeit der Aufnahme (nur Berufsgenossenschaft)',
        'beschaeftigtAls' => 'Beschäftigt als (nur Berufsgenossenschaft)', 'beschaeftigtBei' => 'Beschäftigt bei (nur Berufsgenossenschaft)', 'beschaeftigtSeit' => 'Beschäftigt seit (nur Berufsgenossenschaft)', 'unfalltag' => 'Unfalltag (nur Berufsgenossenschaft)', 'unfallbetriebName' => 'Unfallbetrieb (nur Berufsgenossenschaft)', 'aktenzeichen' => 'Aktenzeichen (nur Berufsgenossenschaft)',
        'unfallversicherungstraegerName' => 'Name des Unfallversicherungsträgers', 'unfallversicherungstraegerIK' => 'IK des Unfallversicherungsträgers', 'pflegekasseIK' => 'IK der Pflegekasse', 'pflegekasseName' => 'Name der Pflegekasse',
        'name' => 'Name', 'ik' => 'Institutionskennzeichen (IK)', 'geschaeftsstelle' => 'Geschäftsstelle', 'lanr' => 'Lebenslange Arztnummer (LANR)', 'facharztBezeichnung' => 'Facharztbezeichnung', 'berufsbezeichnung' => 'Berufsbezeichnung', 'bank' => 'Name der Bank', 'iban' => 'IBAN', 'bic' => 'BIC', 'empfaenger' => 'Kontoinhaber', 'bsnr' => 'Betriebsstättennummer (BSNR)',
        'adressStempel' => 'Stempel mit Name und Anschrift der Praxis', 'briefkopf' => 'Briefkopf als Bild', 'aktuellesDatum' => 'Datum von heute, mit offset auch davor oder danach', 'floskel' => 'Hinterlegte Floskel', 'briefstart' => 'Hinterlegter Briefanfang', 'schlusssatz' => 'Hinterlegter Schlusssatz', 'praxisname' => 'Name der Praxis', 'vollstaendigeBriefAnrede' => 'Ganze Anrede für den Briefanfang',
        'artDerBeziehung' => 'Art der Beziehung', 'anschriften' => 'Anschriften als Tabelle', 'ktab' => 'Kostenträger-Abrechnungsbereich', 'vknr' => 'Vertragskassennummer', 'wop' => 'Wohnortprinzip (WOP)', 'bedruckungsname' => 'Name, wie er auf Formularen steht',
        'kassenname' => 'Name der Krankenkasse', 'strasse_hausnummer' => 'Straße mit Hausnummer', 'laenderkennzeichen_plz_ort' => 'Länderkennzeichen, Postleitzahl und Ort', 'versicherungsschutzende' => 'Ende des Versicherungsschutzes', 'kostentraegerkennung' => 'Kostenträgerkennung', 'betriebsstaettennummer' => 'Betriebsstättennummer', 'ausstellungsdatum' => 'Ausstellungsdatum',
        'ausgewaehlteEintraege' => 'Vorher ausgewählte Einträge', 'alleEintraege' => 'Alle Einträge', 'caveEintraege' => 'Cave-Einträge', 'anamneseEintraege' => 'Anamnesen', 'befundEintraege' => 'Befunde', 'therapieEintraege' => 'Therapien', 'medikationsplanEintraege' => 'Medikationsplan', 'laborEintraege' => 'Laboreinträge', 'allergieEintraege' => 'Allergie-Einträge',
        'ausgewaehlteTexte' => 'Vorher ausgewählte Einträge als Fließtext', 'alleTexte' => 'Alle Einträge als Fließtext', 'alleTexteMitUeberschriften' => 'Alle Einträge als Fließtext mit Überschriften', 'alleTermine' => 'Termine als Tabelle', 'alleTermintexte' => 'Termine als Fließtext',
        'untersuchungsdatum' => 'Tag der Untersuchung', 'letzteRegel' => 'Erster Tag der letzten Regel', 'zykluslaenge' => 'Zykluslänge', 'schwangerschaftswoche' => 'Schwangerschaftswoche', 'geburtstermin' => 'Errechneter Geburtstermin', 'mutterschutzBeginn' => 'Beginn des Mutterschutzes', 'mutterschutzEnde' => 'Ende des Mutterschutzes', 'schwangerschaftsausgang' => 'Ausgang der Schwangerschaft',
        'alleAllergien' => 'Alle Allergien', 'alleDauerhaften' => 'Alle Dauerdiagnosen', 'aktiveDauerhafte' => 'Aktive Dauerdiagnosen', 'alleAkuten' => 'Alle Akutdiagnosen', 'aktiveAnamnestische' => 'Aktive anamnestische Diagnosen', 'inAbrechnung' => 'Diagnosen in der Abrechnung', 'aktiveNachPrioritaet' => 'Aktive Diagnosen nach Priorität',
        'alleErgebnisse' => 'Alle Laborwerte als Fließtext', 'ausgewaehlteErgebnisse' => 'Vorher ausgewählte Laborwerte als Fließtext', 'gewicht' => 'Gewicht', 'groesse' => 'Größe', 'kopf' => 'Kopfumfang', 'huefte' => 'Hüftumfang', 'taille' => 'Taillenumfang', 'bmi' => 'Body-Mass-Index', 'whr' => 'Verhältnis Taille zu Hüfte', 'datum' => 'Datum der Messung', 'bemerkung' => 'Bemerkung', 'kommentar' => 'Kommentar',
        'systolisch' => 'Systolischer Blutdruck', 'diastolisch' => 'Diastolischer Blutdruck', 'puls' => 'Puls', 'blutzucker' => 'Blutzucker', 'temperatur' => 'Temperatur', 'messposition' => 'Wo gemessen wurde', 'saettigung' => 'Sauerstoffsättigung', 'herzfrequenz' => 'Herzfrequenz',
        'Patient.nummer' => 'Patientennummer', 'Behandlungsort.name' => 'Name der Praxis', 'Kostentraeger.name' => 'Name der Krankenkasse', 'Marcumarplan.alleEintraege' => 'Der Plan als Tabelle', 'Bilder.alleEintraege' => 'Bilder aus der Karteikarte', 'Bilder.ausgewaehlteEintraege' => 'Bilder, die vorher in der Bildanzeige geöffnet und gespeichert wurden',
        'Laborblatt.alleEintraege' => 'Alle Laborwerte als Tabelle', 'Laborblatt.ausgewaehlteEintraege' => 'Vorher ausgewählte Laborwerte als Tabelle',
    ];

    /** Was ein Parameter bewirkt. */
    public const PARAMETER = ['max' => 'höchstens so viele Einträge', 'tage' => 'nur die letzten Tage', 'wochen' => 'nur die letzten Wochen', 'monate' => 'offset in Monaten', 'quartale' => 'nur die letzten Quartale', 'jahre' => 'nur die letzten Jahre', 'ausrichtung' => 'Zeilen und Spalten vertauschen', 'sortierung' => 'älteste oder neueste zuerst', 'format' => 'Schreibweise',
        'schrift' => 'groß oder klein', 'filter' => 'nur diese Arten', 'typen' => 'nur diese Terminarten', 'felder' => 'nur diese Spalten', 'masseinheit' => 'mit Einheit', 'normwertbereich' => 'mit Normbereich', 'grenzwertindikator' => 'mit Zeichen für zu hoch oder zu niedrig', 'langbezeichnung' => 'mit langem Namen', 'idents' => 'nur diese Laborwerte',
        'trennzeichen' => 'Zeichen zwischen den Werten', 'datum' => 'mit Datum', 'einheit' => 'mit Einheit', 'rotation' => 'Bild drehen, wenn es besser passt', 'beziehungstyp' => 'nur diese Art der Beziehung', 'berechnet' => 'Bezeichnung berechnen', 'keineBemerkung' => 'ohne die Spalte Bemerkung', 'breite' => 'Breite', 'hoehe' => 'Höhe', 'offset' => 'so viel davor oder danach'];

    public static function erklaerung(string $gruppe, string $name): string { return self::WORTE[$gruppe . '.' . $name] ?? self::WORTE[$name] ?? ''; }

    /** Parameter einer Funktion. @return array<string,string> Name → Art */
    public static function parameter(string $gruppe, string $name): array {
        $o = [];
        foreach (array_filter(explode(' ', self::GRUPPEN[$gruppe][2][$name][0] ?? '')) as $p) { [$k, $art] = explode('=', $p, 2); $o[$k] = $art; }
        return $o;
    }

    /** Erlaubte Werte als Text für Menschen. */
    public static function werte(string $art): string {
        return match ($art) { 'zahl' => 'Zahl', 'datum' => 'z. B. TT.MM.JJJJ', 'mass' => 'z. B. 8cm, 80mm oder passend', 'liste' => 'Namen aus T2med, mehrere mit | trennen',
            default => ($art[0] === '+' ? 'mehrere mit | trennen: ' : ($art[0] === ';' ? 'mehrere mit ; trennen: ' : '')) . strtr(ltrim($art, '+;'), ['|' => ', ']) };
    }

    /** @return list<array{gruppe:string,name:string,code:string,text:string,parameter:array<string,string>,tabelle:string,spalten:int,zeilen:int}> */
    public static function alle(string $gruppe = ''): array {
        $o = [];
        foreach (self::GRUPPEN as $g => [, $felder, $funktionen]) {
            if ($gruppe !== '' && $g !== $gruppe) continue;
            foreach (array_filter(explode(' ', $felder)) as $n) $o[] = ['gruppe' => $g, 'name' => $n, 'code' => '${' . $g . '.' . $n . '}', 'text' => self::erklaerung($g, $n), 'parameter' => [], 'tabelle' => '', 'spalten' => 0, 'zeilen' => 0];
            foreach ($funktionen as $n => $f) {
                $f += ['', '', 0, '', 1];
                $o[] = ['gruppe' => $g, 'name' => $n, 'code' => '${' . $g . '.' . $n . '(' . $f[3] . ')' . ($f[1] !== '' ? ':' . $f[1] : '') . '}', 'text' => self::erklaerung($g, $n), 'parameter' => self::parameter($g, $n), 'tabelle' => $f[1], 'spalten' => $f[2], 'zeilen' => $f[1] !== '' ? $f[4] : 0];
            }
        }
        return $o;
    }

    // ---- Prüfen -------------------------------------------------------------------------------------------------------------

    /**
     * Alle Platzhalter eines Textes prüfen. @param ?array<string,int> $tabellen Tabellen der Vorlage mit Spaltenzahl; null = nur Text, Tabellen unbekannt
     * @return array{zahl:int,funde:list<array{stufe:string,wo:string,text:string,statt:string}>} stufe err = so geht es nicht, warn = bitte ansehen
     */
    public static function pruefen(string $text, ?array $tabellen = null): array {
        $funde = $ziele = [];
        $fund = static function (string $stufe, string $wo, string $t, string $statt = '') use (&$funde): void { $f = ['stufe' => $stufe, 'wo' => mb_strimwidth($wo, 0, 120, '…'), 'text' => $t, 'statt' => $statt]; if (!in_array($f, $funde, true)) $funde[] = $f; };
        preg_match_all('/\$\{([^{}\n]*)\}/u', $text, $m);
        foreach ($m[1] as $innen) self::einer($innen, $tabellen, $fund, $ziele);
        // Was übrig bleibt, sind Reste mit fehlendem Zeichen; gewöhnlicher Text wie „Patient.“ zählt nicht.
        $rest = (string)preg_replace('/\$\{[^{}\n]*\}/u', ' ', $text);
        preg_match_all('/\$\{[^\n]{0,60}/u', $rest, $m);
        foreach ($m[0] as $r) $fund('err', $r, 'Die schließende Klammer } fehlt.');
        $namen = implode('|', array_keys(self::GRUPPEN));
        preg_match_all('/(\$?)(\{?)\b(' . $namen . ')\.\w+(?:\([^)\n]*\))?(?::\w+)?(\}?)/u', (string)preg_replace('/\$\{[^\n]{0,60}/u', ' ', $rest), $m, PREG_SET_ORDER);
        foreach ($m as [$ganz, $dollar, $auf, , $zu]) {
            if ($dollar !== '' && $auf === '') $fund('err', $ganz, 'Nach dem $ fehlt die öffnende Klammer {.', '${' . trim($ganz, '${}') . '}');
            elseif ($dollar === '' && ($auf !== '' || $zu !== '')) $fund('err', $ganz, $auf !== '' ? 'Vor der Klammer fehlt das $.' : 'Am Anfang fehlt ${.', '${' . trim($ganz, '{}') . '}');
        }
        foreach ($ziele as $tabelle => $n) if ($n > 1) $fund('warn', (string)$tabelle, 'Mehrere Platzhalter füllen dieselbe Tabelle.');
        return ['zahl' => preg_match_all('/\$\{[^{}\n]*\}/u', $text) ?: 0, 'funde' => $funde];
    }

    private static function einer(string $innen, ?array $tabellen, callable $fund, array &$ziele): void {
        $wo = '${' . $innen . '}';
        if (!preg_match('/^\s*([^\s.()]+)\s*\.\s*([^\s.():]+)\s*(\((.*)\))?\s*(?::\s*(\S+))?\s*$/uD', $innen, $m, PREG_UNMATCHED_AS_NULL)) { $fund('err', $wo, 'Der Aufbau stimmt nicht. Richtig ist ${Gruppe.name} oder ${Gruppe.name()}.'); return; }
        [, $g, $n, $klammer, $werte, $ziel] = $m;
        $neu = static fn(string $g, string $n): string => '${' . $g . '.' . $n . ($klammer ?? '') . ($ziel !== null ? ':' . $ziel : '') . '}';
        if (!isset(self::GRUPPEN[$g])) {
            $a = self::aehnlich($g, array_keys(self::GRUPPEN));
            $fund($a !== '' ? 'err' : 'warn', $wo, 'Die Gruppe „' . $g . '“ steht nicht in der Liste.' . ($a !== '' ? ' Gemeint ist wohl „' . $a . '“.' : ''), $a !== '' ? $neu($a, $n) : '');
            return;
        }
        $felder = array_filter(explode(' ', self::GRUPPEN[$g][1]));
        $funktionen = self::GRUPPEN[$g][2];
        $feld = in_array($n, $felder, true);
        if (!$feld && !isset($funktionen[$n])) {
            $a = self::aehnlich($n, array_merge($felder, array_keys($funktionen)));
            $statt = $a === '' ? '' : (in_array($a, $felder, true) ? '${' . $g . '.' . $a . '}' : '${' . $g . '.' . $a . ($klammer ?? '()') . ($ziel !== null ? ':' . $ziel : '') . '}');
            $fund($a !== '' ? 'err' : 'warn', $wo, '„' . $n . '“ steht bei ' . $g . ' nicht in der Liste.' . ($a !== '' ? ' Gemeint ist wohl „' . $a . '“.' : ''), $statt);
            return;
        }
        if ($klammer === null && !$feld) { $fund('err', $wo, 'Nach „' . $n . '“ fehlen die Klammern ().', '${' . $g . '.' . $n . '()' . ($ziel !== null ? ':' . $ziel : '') . '}'); return; }
        if ($klammer !== null && !isset($funktionen[$n])) { $fund('err', $wo, '„' . $n . '“ steht ohne Klammern.', '${' . $g . '.' . $n . ($ziel !== null ? ':' . $ziel : '') . '}'); return; }
        $f = $klammer !== null ? $funktionen[$n] + ['', '', 0, '', 1] : ['', '', 0, '', 1];
        $gesetzt = self::argumente((string)$werte, self::parameter($g, $n), $wo, $fund);
        if ($f[1] === '') {
            if ($ziel !== null && $ziel !== '_') $fund('warn', $wo, '„' . $n . '“ ist Text und braucht keine Tabelle.');
            return;
        }
        if ($ziel === null || $ziel === '_') { $fund('err', $wo, 'Es fehlt der Name der Tabelle, die gefüllt werden soll.', '${' . $g . '.' . $n . $klammer . ':' . $f[1] . '}'); return; }
        $ziele[$ziel] = ($ziele[$ziel] ?? 0) + 1;
        if ($tabellen === null) return;
        if (!isset($tabellen[$ziel])) { $a = self::aehnlich($ziel, array_map('strval', array_keys($tabellen))); $fund('err', $wo, 'In der Vorlage gibt es keine Tabelle mit dem Namen „' . $ziel . '“.' . ($a !== '' ? ' Gemeint ist wohl „' . $a . '“.' : ''), $a !== '' ? '${' . $g . '.' . $n . $klammer . ':' . $a . '}' : ''); return; }
        // Die Spaltenzahl ist nur für die Parameter des Beispiels bekannt.
        $beispiel = self::argumente($f[3], self::parameter($g, $n), '', static function (): void {});
        $gleich = static fn(array $w): array => array_diff_key($w, array_flip(['max', 'tage', 'wochen', 'quartale', 'jahre', 'filter', 'sortierung', 'typen', 'idents', 'beziehungstyp']));
        if ($gleich($gesetzt) == $gleich($beispiel) && $tabellen[$ziel] !== $f[2]) $fund('warn', $wo, 'Die Tabelle „' . $ziel . '“ hat ' . $tabellen[$ziel] . ' Spalten, erwartet sind ' . $f[2] . '.');
    }

    /** Parameter lesen und prüfen; Groß- und Kleinschreibung und Leerzeichen sind egal. @return array<string,string> */
    private static function argumente(string $s, array $erlaubt, string $wo, callable $fund): array {
        $o = [];
        if (trim($s) === '') return $o;
        foreach (explode(',', $s) as $teil) {
            [$k, $w] = array_map('trim', explode('=', $teil, 2)) + [1 => ''];
            if ($w === '') { $fund('err', $wo, 'Bei „' . trim($teil) . '“ fehlt der Wert. Richtig ist name=wert.'); continue; }
            if (!isset($erlaubt[$k])) {
                $a = self::aehnlich($k, array_keys($erlaubt));
                $fund('err', $wo, !$erlaubt ? 'Hier gibt es keine Angaben in der Klammer.' : 'Die Angabe „' . $k . '“ gibt es hier nicht.' . ($a !== '' ? ' Gemeint ist wohl „' . $a . '“.' : ' Möglich: ' . implode(', ', array_keys($erlaubt)) . '.'));
                continue;
            }
            $o[$k] = mb_strtoupper($w);
            if (!self::wertGilt($w, $erlaubt[$k])) $fund('err', $wo, 'Bei „' . $k . '“ passt „' . $w . '“ nicht. Möglich: ' . self::werte($erlaubt[$k]) . '.');
        }
        return $o;
    }

    private static function wertGilt(string $w, string $art): bool {
        if ($art === 'zahl') return preg_match('/^-?\d{1,5}$/D', $w) === 1;
        if ($art === 'datum') return self::datumsformat($w);
        if ($art === 'mass') return preg_match('/^(\d{1,4}([.]\d{1,2})?\s*(cm|mm)|passend)$/iD', $w) === 1;
        if ($art === 'liste') return true;
        $werte = explode('|', strtoupper(ltrim($art, '+;')));
        foreach ($art[0] === '+' ? explode('|', $w) : ($art[0] === ';' ? explode(';', $w) : [$w]) as $einer) if (!in_array(mb_strtoupper(trim($einer)), $werte, true)) return false;
        return true;
    }

    /** Datum aus Tag (T, TT), Monat (M bis MMMM) und Jahr (JJ, JJJJ), je höchstens einmal. */
    public static function datumsformat(string $f): bool {
        if (!preg_match('/^(TT?|M{1,4}|JJ(?:JJ)?)(?:[.\-\/_ ]+(?:TT?|M{1,4}|JJ(?:JJ)?))*\.?$/D', $f)) return false;
        preg_match_all('/T+|M+|J+/', $f, $m);
        $arten = array_map(static fn(string $t): string => $t[0], $m[0]);
        return count($arten) === count(array_unique($arten));
    }

    /** Der ähnlichste Name aus der Liste oder ''. @param list<string> $liste */
    public static function aehnlich(string $wort, array $liste): string {
        $best = '';
        $weit = max(1, min(3, intdiv(strlen($wort), 3))) + 1;
        foreach ($liste as $l) { $d = strcasecmp($l, $wort) === 0 ? 0 : levenshtein(strtolower($wort), strtolower($l)); if ($d < $weit) { $weit = $d; $best = $l; } }
        return $best;
    }
}
