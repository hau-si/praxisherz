# Fragebogen – Modul von Praxisherz

Patientinnen und Patienten füllen Fragebögen (Aufnahmebogen, Datenschutzerklärung mit Unterschrift, Vorsorge, Skalen mit Punkten) zu Hause am Handy aus.
Die Antworten werden auf dem Handy verschlüsselt und kommen als PDF in die T2med-Akte.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md).

![fragebogen-start](../../docs/screenshots/fragebogen-start.png)

![fragebogen-warnzeichen](../../docs/screenshots/fragebogen-warnzeichen.png)

![fragebogen-editor](../../docs/screenshots/fragebogen-editor.png)

![fragebogen-scores](../../docs/screenshots/fragebogen-scores.png)

![fragebogen-score-editor](../../docs/screenshots/fragebogen-score-editor.png)

Aus Sicht des Patienten, am Handy und „Stimmen Ihre Daten?“ am Tablet:

<img src="../../docs/screenshots/fragebogen-handy.png" alt="fragebogen-handy" width="300">

![fragebogen-tablet](../../docs/screenshots/fragebogen-tablet.png)

## Was es kann

- **Einladen:** in T2med beim Patienten „Fragebogen“ klicken (oder oben den Patienten im Verzeichnis, Praxis → Verzeichnis, suchen bzw. von Hand eingeben – mit Patientennummer wird auch ohne Aufruf aus der Akte abgelegt, wenn in der Basis der Device Flow für den Fragebogen eingeschaltet ist: Einrichtung → T2med → Zugang je Modul), Fragebogen wählen und mit einem Klick ausgeben: QR-Code sofort auf dem Bondrucker drucken
  (ohne Druckdialog), QR-Code am Unterschriftenpad zeigen (Modul Signatur; „Vom Pad nehmen“ beendet die Anzeige), per SMS oder per E-Mail. Gültigkeit einstellbar, jeder Link nur einmal. Den Text von SMS und E-Mail ändern Sie unter Praxis → Texte und Signatur.
- **Mehrere Bögen auf einmal:** Kacheln nach Kategorien, mit Stern als Favorit und in eigener Reihenfolge (ziehen oder Alt + Pfeil). Mehrere Bögen in den Korb legen: der Patient bekommt einen Link und füllt sie nacheinander aus, jeder wird einzeln abgelegt. Häufige Zusammenstellungen „Als Gruppe merken“.
- **Tablet im Wartezimmer:** Ein fest aufgestelltes Tablet (z. B. iPad) zeigt den Fragebogen ohne Scannen. Weg „Ans Tablet“ beim Ausgeben; am Tablet stehen nur
  die Anfangsbuchstaben, der Patient tippt sein Geburtsdatum ein. Danach kehrt das Tablet zum Ruhebild (Uhrzeit, Praxisname) zurück. Keine App nötig, läuft über das Internet.
- **Anonyme Praxisbewertung:** vier Gesichter, eine Frage je Bildschirm, Freitext; am Tablet, per Link oder über den QR-Code eines Aushangs (A4-PDF zum Drucken).
  Seite „Bewertung“ mit Durchschnitt, Verlauf, Verteilung je Frage und Anmerkungen; die Fragen sind frei änderbar. Mit dem Modul Homepage auch als Knopf
  auf der Internetseite; die Auswertung zählt Tablet, Aushang, Homepage und Link getrennt.
  Mit dem Modul QM erscheinen die Summen dort unter „Patientenbefragung“ (Quartale, Ziele, Maßnahmen, Nachweis).
- **Geri-Assessment:** Barthel-Index, Gehzeit (Timed Up & Go mit Stoppuhr), Stürze und Uhrentest auf einer Seite, am PC ohne Rollen. Ein Klick in T2med (Knopf „Geri-Assessment“)
  öffnet es mit dem Patienten der Akte, sonst ein Klick in der Übersicht des Patienten oder auf der Seite „Scores“. Alles vom letzten Mal ist vorbelegt, mit Datum;
  „Heute geprüft, alles unverändert“ speichert und schreibt den Akteneintrag, zehn Sekunden lang mit „Rückgängig“. Wer etwas ändert, drückt an derselben Stelle
  „Speichern und in die Akte“. Im Eintrag steht, was heute gemessen und was nur bestätigt ist. Kommt ein Eintrag nicht
  in T2med an, steht der Patient unter „Noch nicht in der Akte“, dazu ein Hinweis am Menü. Die Zeile „03360“ sagt, ob die Ziffer möglich ist; abgerechnet wird nichts.
  Beim ersten Mal ist alles normal vorausgewählt (oben steht „Erstes Assessment“; ohne Antippen steht in der Akte „eingeschätzt“, nicht „gemessen“), danach alles vom letzten Mal („Vorbelegt vom …“). Gehzeit und Uhrentest
  lassen sich als Stufe antippen (grün, gelb, rot); wer mit der Stoppuhr misst, sieht die passende Stufe von selbst.
  Der Barthel-Index steht in drei Spalten: geht (grün), mit Hilfe (gelb), geht nicht (rot); heute Geändertes hat einen dunklen Rahmen. Am Handy ist es eine Liste:
  Zeile antippen, Antwort wählen. Das „?“ öffnet die Anleitung (vorbereiten, was Sie sagen, messen, bewerten). „Vorlage drucken“ beim Uhrentest druckt ein Blatt
  mit Name, Geburtsdatum, Datum und leerem Kreis; ohne zugeordneten Praxisdrucker öffnet es sich als PDF.
- **Scores:** Seite für die Sprechstunde: Patient aus T2med (Knopf „Scores“) oder von Hand, Score suchen (Name, Stichwort, Fachgebiet, eigene Favoriten),
  ausfüllen – das Ergebnis rechnet mit. Größe, Gewicht und andere gemeinsame Angaben gibt man je Patient nur einmal ein. Verlauf je Patient, Ablage als ein
  Akteneintrag in T2med oder Text kopieren. **41 Scores sind mitgeliefert, aber alle ausgeschaltet** (ohne Gewähr): Unter Vorlagen → Scores prüft man Formeln,
  Grenzwerte und Wortlaut und schaltet ein, was die Praxis nutzen will. Eigene legt man dort im Editor an (Felder, Punkte, Formeln, Stufen, frei änderbarer
  Ausgabetext) oder übernimmt eine Datei von Kolleginnen und Kollegen (Export/Import; Übernommenes ist aus, bis es geprüft ist). Bei Fragebögen mit
  geschütztem Wortlaut klärt die Praxis selbst, ob sie sie verwenden darf. Zehn davon (z. B. MMST, PHQ-9, CAT) kommen erst nach der Freischaltung mit den
  Zusatzinhalten (Einrichtung → Verbindungen → „Freischaltung und Forum“). Wer sie schon hat, behält sie.
- **Warnzeichen gehen nicht unter:** Fragen, die im Editor als „Warnzeichen“ für den Arzt hervorgehoben sind (z. B. Luftnot in Ruhe), stellen den ausgefüllten Bogen rot ganz nach oben und auf die Startseite unter „Jetzt wichtig“ (dort nur die Zahl, kein Name) – auch wenn er schon in der Akte liegt. Das bleibt, bis eine Ärztin oder ein Arzt „Gesehen“ tippt; vorher lässt sich der Bogen nicht löschen. Je Antwort stellt der Editor ein, wer gewarnt wird: „Patient und Praxis“ (der Patient liest beim Antippen sofort, dass er 112 oder die Praxis anrufen soll), „nur Praxis“ oder „nur Hinweis“ (nicht rot). Unter jeder solchen Frage liest der Patient in seiner Sprache: „Im Notfall rufen Sie bitte 112. Ihre Antworten werden nicht sofort gelesen.“ Das ist keine Überwachung: Bögen kommen auch nachts.
- **Kurzfragebögen vor Rückruf oder Termin:** sechs Muster mit höchstens acht Fragen (Husten und Atemwege, Harnwege, Rückenschmerzen, Magen-Darm, Blutdruck, andere Beschwerden), alle ausgeschaltet:
  Einschalten ist die fachliche Freigabe durch die Praxis. Das Modul Telefon bietet die eingeschalteten am Anliegen an und zeigt die Antworten dort. Kreuzt der Patient Brustschmerz oder
  starke, plötzliche Luftnot an, steht bei ihm sofort „Rufen Sie jetzt 112 an“. Alle anderen Warnzeichen, z. B. eine Lähmung oder andere Luftnot, stehen nur in der Praxis rot und dringend da; der Patient liest dort nur „Im Notfall rufen Sie bitte 112. Ihre Antworten werden nicht sofort gelesen.“
  Bögen mit dem sofortigen Hinweis brauchen den Briefkasten ab 0.1.0-beta.29; mit einem älteren gehen sie nicht hinaus. Der Link gilt zwei Tage, die SMS nennt nie die Beschwerde. Nur für Erwachsene.
- **Liste:** Reiter Ausgefüllt, Verschickt, Abgelegt, Abgelaufen und Archiv; archivieren und löschen direkt in der Liste.
- **Ausfüllen:** ein Abschnitt je Seite mit großen Knöpfen (ohne Abschnitte eine Frage je Bildschirm), Folgefragen, Unterschrift mit dem Finger, Prüfseite vor dem Absenden.
- **Dokumente vom Patienten:** Frageart „Dokumente hochladen“ für jeden Fragebogen, freiwillig oder Pflicht, mit eigenen Bezeichnungen (Impfpass, Entlassungsbericht, Medikamentenplan, Blutdruckprotokoll …). Der Patient fotografiert mit dem Handy oder wählt Fotos und PDF aus (JPEG, PNG, HEIC, PDF), ordnet und dreht die Seiten.
  Aus den Fotos eines Dokuments wird eine PDF; vorhandene PDF werden neu geschrieben, nur ihre Seiten bleiben. In der Praxis: ansehen, bei Bedarf umbenennen, „Geprüft, in die Akte“ – jedes Dokument als eigene PDF, nie von selbst.
  Höchstens 10 Dokumente mit je 20 Seiten, zusammen 40 MB. Nicht über feste Links. Macht der Patient später weiter, wählt er die Fotos neu. Braucht Briefkasten ab 0.1.2-beta.2.
- **Ansehen und ablegen:** Antworten mit Punktzahl; ausgefüllte Bögen gehen automatisch als PDF mit Akteneintrag in T2med, sobald der Patient dort mit „Fragebogen“ geöffnet ist (abschaltbar; sonst „In die Akte“). Nach Freigabe durch T2med auch ohne geöffnete Akte (Einstellung, nutzt die Anmeldung der Basis ohne Aufruf aus der Akte). Andere Telefonnummer oder E-Mail: das Praxisteam entscheidet, ob T2med sie übernimmt oder nur ein Akteneintrag entsteht.
- **Weg in die Akte:** Aufruf aus T2med (FHIR, bis 4 Stunden), sonst Device Flow (nur mit Freigabe durch T2med), sonst GDT – je nachdem, was unter Einrichtung → T2med → Zugang je Modul an ist. War es nicht der einfache Weg, steht am Bogen, warum. Telefonnummer und E-Mail-Adresse kann GDT nicht ändern.
- **Mitgelieferte Muster** (außer Aufnahmebogen, Datenschutz und Gesundheitsuntersuchung ausgeschaltet): Aufnahmebogen ausführlich, für Privatpatienten und für Vertretungspatienten (nur das Wichtigste), Rechnungsversand für bekannte Privatpatienten, reisemedizinische Beratung mit Selbstzahler-Vertrag, Kopfschmerz, Verlaufsbögen für DMP Asthma, COPD, KHK, Diabetes Typ 2 und Osteoporose, CAT und ACT als Gerüst (Wortlaut geschützt).
- **Vertretungsanfrage** (aus Praxis → Öffnungszeiten → Vertretung der Basis): Die angefragte Praxis bekommt eine E-Mail mit Link und kreuzt je Urlaub „ganz“, „an einzelnen Tagen“ oder „leider nicht“ an; die Antwort steht danach von selbst im Urlaub. Nichts einzurichten außer Briefkasten und E-Mail.
- **„Können Sie einspringen?“** (nur, wenn im Modul Personal eingeschaltet): verschickt die Frage per SMS oder E-Mail mit Link; „Ja, ich kann“ oder „Leider nicht“ steht danach im Dienstplan. Die Antwortseite
  nennt nur Tag, Uhrzeit und Arbeitsplatz, keine Namen.
- **Blutabnahme** (Muster, ausgeschaltet): Hinweise zum Nüchternsein, Grund der Blutabnahme, Versicherung und die Zusatzwerte aus der Kasse mit Preis, passend zu Alter und Geschlecht. Kein Paket ist vorausgewählt: „Nein, danke“ steht ganz oben und ist vorbelegt (vorbelegt ab Briefkasten 0.1.2).
  Der Bogen geht nur verschlüsselt über einen Briefkasten, der den Umschlag kennt, und nicht als fester Link. SMS und Betreff nennen nur „Fragebogen zu Ihrem Termin“. Der Wunsch geht an den Termin im Kalender; ohne die Liste der Kasse bleiben zwei freie Fragen.
- **Anmeldung Lehrpraxis** (Muster, ausgeschaltet): Bewerber für Blockpraktikum, Famulatur oder PJ kreuzen freie Wochen an; die Wochen kommen aus dem Modul Personal (Team → Lehrpraxis), dort bestätigt die Praxis. Auf Wunsch in Du-Form (Bogen-Einstellungen → „Studierende duzen“).
- **Vorlagen:** eigene Fragebögen aus Bausteinen, Export und Import als Datei; Fragen nur für bestimmte Patienten (Geschlecht, Alter), Folgefragen, Rechenfelder (z. B. CAT-Wert, BMI, Packungsjahre; fertige Gruppe „Rauchen“), Art des Eintrags in T2med je Frage (Eintrag des Bogens, eigener Freitext mit Überschrift, Anamnese, Befund).
- **Editor:** links die Gliederung aller Fragen (anklicken zum Bearbeiten, ziehen zum Verschieben), rechts der gewählte Baustein; seltene Angaben eingeklappt.
- **Neue Kontaktdaten:** je Telefonnummer und E-Mail-Adresse einstellbar: Rückfrage, automatisch eintragen wenn leer, ersetzen, zusätzlich eintragen oder nur Akteneintrag. Die Rückfrage steht an der Patientenkarte („In T2med übernehmen?“) und kommt je Wert nur einmal, egal in welchem Modul; eine Handynummer ersetzt nie eine Festnetznummer.
- **Sprachen:** Sprachfassungen mit DeepL erzeugen und verbessern; der Patient wählt seine Sprache. Freitexte lassen sich auf dem Praxisserver ins Deutsche übersetzen.
- **Einstellungen** im einheitlichen Aufbau: links die Themen mit Zustandspunkt, rechts immer nur ein Thema: Ausfüllen (Briefkasten, Tablets, Schutz und Gültigkeit, Feste Links), In die Akte (Automatisch ablegen, Neue Kontaktdaten, Kürzel in T2med), Einwilligung, Scores und Aufbewahrung (alle Löschfristen). Patienten aus T2med tragen überall dieselbe Marke (rotes Herz und „T2med“).
- **Vorarzt und Vorsorge:** Der Aufnahmebogen fragt gesetzlich Versicherte, ob sie wegen einer Dauerkrankheit in einer anderen Hausarztpraxis waren, wann der letzte Check-up (ab 18) und die letzte Hautkrebs-Vorsorge (ab 35) war, ab 50 nach Beratung zur Darmkrebs-Früherkennung und Darmspiegelung, Männer ab 65 nach dem Ultraschall der Bauchschlagader. Alles freiwillig und fast nur zum Antippen. Am ausgefüllten Bogen steht dann „Für die Abrechnung prüfen“, nur für die Praxis. In vorhandenen Aufnahmebögen setzt ein Klick auf „Fragen ergänzen“ (Seite Vorlagen oder im Editor) sie ein. Bitte die mitgelieferten Antworten höchstens umformulieren, nicht verschieben oder durch andere ersetzen: Praxisherz erkennt sie am Wortlaut oder an der Stelle. Mit dem Modul Auswertung zählen die Angaben auch dort. Hat ein neuer Patient noch keine Patientennummer, warten sie am Bogen, bis sie feststeht; dort lässt sich der Patient auch wählen.
- **Akte:** beim Ablegen zusätzlich ein Akteneintrag mit Kurztexten; einzelne Antworten auf Wunsch als eigener Karteikartentyp (Familienanamnese „fa“, Sozialanamnese „soz“, Alkohol „alc“, Rauchen „nic“; Kürzel wie in T2med vorbelegt, änderbar) mit „Pat:“ davor; geänderte Telefonnummer oder E-Mail-Adresse auf Wunsch in T2med übernehmen.
- **Rechnungsversand:** Eine Auswahlfrage mit dem Haken „Rechnungsversand“ lässt den Patienten wählen, ob er Rechnungen per Brief (auch mit Duplikat) oder per E-Mail bekommt (Passwort per SMS oder Geburtsdatum, eine Antwort lässt sich vorbelegen, Bestätigung mit Unterschrift); die Kasse übernimmt das als Voreinstellung für diesen Patienten.
- **Versand und Einwilligung:** Was der Patient zu Rechnungen, Dokumenten, E-Mail und Handy wählt, und seine unterschriebene Einwilligung in den Versand per E-Mail gehen ins Verzeichnis der Basis (Praxis → Verzeichnis). Den Fragebogen „Versand und Einwilligung“ fordert die Praxis dort oder in Dokumente mit einem Klick an; dieses Modul schickt ihn per E-Mail, sonst per SMS.
- **Abrechnung über die PVS (nur Privatpatienten):** Eine Ja/Nein-Frage, die die PVS oder Verrechnungsstelle und „willige“ nennt, erkennt das Modul von selbst (im Editor abschaltbar); jede andere Ja/Nein- oder Auswahlfrage lässt sich im Editor so kennzeichnen. „Ja“ zählt nur mit der Unterschrift dazu und steht dann im Verzeichnis. Den Einwilligungstext des Bogens zeigt auch „Daten prüfen“ am Tablet und am Unterschriftenpad; welcher Bogen ihn liefert, steht unter Einstellungen → Einwilligung.
- **Schon Festgelegtes nur bestätigen:** Hat ein bekannter Patient einer Einwilligung (E-Mail, SMS, Erinnerungen, Abrechnung über die PVS) schon zugestimmt oder einen Rechnungsweg gewählt, zeigt der Fragebogen nur den Stand mit „Ändern“; „Weiter“ genügt. In der Praxis steht dann „(bestätigt)“ hinter der Antwort. Wurde die Zustimmung inzwischen widerrufen, gilt das Verzeichnis, und der Bogen weist darauf hin.
- **Vertrag mit Leistung und Betrag:** Am Baustein „Unterschrift“ lassen sich Leistungen aus der Liste der Kasse und der Betrag wählen; beides steht beim Patienten über dem Unterschriftenfeld und im PDF. „Vertrag gilt für“: eine Behandlung oder alle Behandlungen innerhalb von 1, 3, 6, 12 oder 24 Monaten ab der Unterschrift (der Betrag gilt je Behandlung); der Satz dazu erscheint in der Sprache des Patienten. Danach zeigt die Kasse „Vertrag unterschrieben am …“ und die Leistung zum Anklicken. Ohne Betrag fragt sie vor dem Bezahlen weiter nach der Unterschrift; „Nein“ direkt vor der Unterschrift zählt nicht als Vertrag, ein vor der Ablage gelöschter Bogen auch nicht.
- **Strichverlauf der Unterschrift (ab Werk an, abschaltbar):** Zusätzlich zum Bild liegen Verlauf, Tempo und bei einem Stift der Druck verschlüsselt im PDF. Am Feld steht davon nichts: Der Verlauf gehört in die Datenschutzinformation der Praxis. Öffnen nur mit dem Schlüssel vom Schlüsselblatt der
  Sicherung (Einstellungen → Strichverlauf der Unterschrift). Es sind biometrische Daten: bitte mit der Datenschutzberatung klären. Braucht Briefkasten ab 0.1.1 und eine eingerichtete Datensicherung.
- **Datenschutz-Unterschrift:** Unterschreibt ein Patient im Fragebogen auch die Datenschutzerklärung, steht das mit Datum in seiner Patientenkarte – auch noch, wenn der Bogen gelöscht ist. Welche Unterschrift zählt, legt ein Haken im Editor fest (vorbelegt, wenn die Frage „Datenschutz“ enthält).
- **Datenschutz und Impressum aus einer Quelle:** Die Links im Briefkasten kommen aus Einrichtung → Praxisdaten → Internet; eine abweichende eigene Adresse ist möglich und markiert.

## Sicherheit

- Im Link und im Briefkasten stehen keine Patientendaten. Jede Einladung hat ein eigenes Schlüsselpaar; lesen kann die Antworten nur dieser Praxisserver.
- Zur Sicherheit fragt der Fragebogen nach dem Geburtsdatum (geprüft auf dem Praxisserver), wahlweise zusätzlich nach einem SMS-Code.
- Tablet: Der Auftrag ans Tablet ist verschlüsselt; lesen kann ihn nur das gekoppelte Tablet. Dort stehen nur Anfangsbuchstaben und der Titel des Fragebogens;
  ohne das richtige Geburtsdatum (fünf Versuche) öffnet er sich nicht. Der Code zum Koppeln gilt nur einmal und 60 Minuten (ab Briefkasten 0.1.0-beta.32); wer ihn später abfotografiert, kann damit nichts anfangen. „Neu koppeln“ sperrt ein verlorenes Tablet sofort aus.
- Dokumente vom Patienten sind schon auf seinem Gerät verschlüsselt; Schlüssel, Art und Bezeichnung stehen nur in der verschlüsselten Antwort. Der Briefkasten sieht Zahl und ungefähre Größe (auf 64 KB) und löscht sie nach dem Abholen, ohne Absenden nach einem Tag. Fotos werden neu gespeichert (ohne Aufnahmeort).
  Jede PDF schreibt der Praxisserver neu wie bei E-Mail-Anhängen: Nur die Seiten bleiben, Skripte, eingebettete Dateien und Links fallen weg. Mit Virenschutz (Einrichtung → Sicherheit → Virenschutz) prüft er vorher jede Datei;
  befallene löscht er. Antwortet der Virenschutz nicht, wartet das Dokument bis zu 30 Minuten und kommt dann mit „nicht auf Viren geprüft“. Ohne Virenschutz steht dabei, dass nichts geprüft wird. Auf der Platte liegen sie verschlüsselt und verschwinden mit dem Fragebogen.
- Bewertung: ohne Namen, verschlüsselt an die Praxis; gespeichert wird nur der Tag. Anmerkungen zeigt die Auswertung nur mit dem Monat.
- Scores: gerechnet wird nur auf dem Praxisserver mit einer eigenen Formelsprache; eine importierte Datei kann keinen Programmcode mitbringen. Angaben und Verlauf
  liegen verschlüsselt in der Datenbank, der Patient nur als Prüfsumme. Aus T2med kommen nur Name, Geburtsdatum und Geschlecht.
- Der Praxisserver holt die Antworten selbst ab; aus dem Internet ist er nicht erreichbar. Danach löscht der Briefkasten sie.
- Restrisiko: Wird der Webspace des Briefkastens übernommen, könnte ein Angreifer die Seite so verändern, dass künftige Eingaben abfließen. Darum liegt der Briefkasten
  auf einer eigenen Subdomain ohne WordPress. **Echtheitsprüfung:** Der Praxisserver ruft die öffentlichen Seiten und Skripte des Briefkastens in zufälligen Abständen
  (20–90 Minuten) wie ein Patient ab und vergleicht sie mit Soll-Prüfsummen (`briefkasten-soll.json`), dem erwarteten Seitentext und der Sicherheitsregel (Content-Security-Policy). Weicht etwas ab,
  erscheint eine rote Warnung (Seitenleiste, Überblick, Einstellungen); auf Wunsch sind neue Einladungen dann gesperrt. Ein Hinweis bleibt,
  bis ein Admin ihn bestätigt. Das ist ein Frühwarnsystem, kein Beweis: Wer die Prüfung kennt, kann dem Praxisserver die echten und nur Patienten andere Dateien zeigen. Das bemerkt sie nicht. Es werden keine Patientendaten übertragen.

## Was man braucht

- Einen Webspace mit PHP ab 8.1 (`pdo_sqlite`, `mbstring`) und einer Subdomain mit HTTPS für den **Briefkasten** (Ordner [`briefkasten`](../../briefkasten/README.md)).
- Für SMS und E-Mail die Verbindungen der Basis (Einrichtung → Verbindungen); für die Ablage die T2med-Verbindung (Einrichtung → T2med).
- Für den QR-Bon einen Bondrucker unter Einrichtung → Drucker („Wofür welcher Drucker?“ → Bondrucker); für die Anzeige am Pad das Modul Signatur mit eingerichtetem Pad.
- Freiwillig: einen Praxisdrucker unter Einrichtung → Drucker („Wofür welcher Drucker?“), dann geht die Vorlage für den Uhrentest mit einem Klick auf Papier.
- Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), drucken QR-Bon und Uhrentest dort.
- Freiwillig: „Übersetzung (DeepL)“ für Sprachfassungen und „Übersetzung auf diesem Server“ für Antworten (beides unter Einrichtung → Verbindungen).

## Einrichten

1. Briefkasten auf der Subdomain einrichten (Anleitung in [`briefkasten/README.md`](../../briefkasten/README.md)).
2. Unter Einrichtung → Module „Fragebogen“ installieren.
3. Fragebogen → Einstellungen: Adresse und Verbindungsschlüssel des Briefkastens eintragen, darunter unter „Datenschutz und Impressum“ die Adressen
   der Datenschutzerklärung und des Impressums der Praxis-Homepage (erscheinen unten auf jeder Seite des Briefkastens), unter „Schutz und Gültigkeit“ den zweiten Schutz wählen. Die Löschfristen (`fristen.json`) stellt ein Admin unter Einrichtung → Übersichten ein; frühere Werte aus den Einstellungen des Moduls gelten weiter, bis dort etwas anderes steht. Zurückgezogene Einladungen löscht der Server (Vorgabe nach 7 Tagen) erst, wenn der Briefkasten sie entfernt hat.
4. In T2med die Funktionsleiste um „Fragebogen“ (und um „Geri-Assessment“ und „Scores“) ergänzen (Adresse unter Einrichtung → T2med → Drittanbieter, Knopf unter … → Funktionsleiste).
5. Unter Vorlagen die Muster prüfen und anpassen (z. B. Name der Praxis in der Datenschutzerklärung). Der ausführliche Aufnahmebogen und der Aufnahmebogen für Privatpatienten sind ausgeschaltet dabei; im Privatbogen den Text Ihrer Verrechnungsstelle eintragen. Solange er fehlt, bekommen Patienten die Einwilligung dazu nicht. Mit den Zusatzinhalten kommt der Bogen mit dem Text der PVS Bayern („Muster neu hinzufügen“).
6. Tablet (freiwillig): Einstellungen → Tablets → Tablet hinzufügen, den QR-Code innerhalb von 60 Minuten mit der Kamera des Tablets scannen (er gilt nur einmal; danach „Neuen Code zeigen“), die Seite über „Teilen → Zum Home-Bildschirm“
   ablegen und von dort öffnen; erst dabei verbindet sich ein iPad. Am iPad unter Einstellungen → Bedienungshilfen → „Geführter Zugriff“ einschalten und in der Seite dreimal die Seitentaste drücken,
   damit niemand die Seite verlässt; „Automatische Sperre“ auf „Nie“.
7. Bewertung (freiwillig): Bewertung → Fragen prüfen, dann unter „QR-Code und Aushang“ den Aushang drucken.

## Rechte

- **Einladen** (`einladen`): Patienten einladen, Einladungen zurückziehen.
- **Antworten ansehen und ablegen** (`lesen`), dazu archivieren.
- **Löschen** (`loeschen`): Fragebögen und Einladungen aus der Liste löschen (für die MFA nicht vorgewählt).
- **Warnzeichen „Gesehen“** (`warnzeichen`): nur Ärztinnen und Ärzte (für die MFA nicht vorgewählt). Haben Sie die Gruppe „Arzt“ selbst angepasst, vergeben Sie das Recht einmal unter Einrichtung → Benutzer und Gruppen.
- **Fragebögen und Scores anlegen und ändern** (`vorlagen`), auch Import und Export.
- **Scores ausfüllen** (`scores`): Seite „Scores“ mit Geri-Assessment, Verlauf, Ablage in T2med (für die MFA vorgewählt).
- **Auswertung der Praxisbewertung** (`bewertung`): Auswertung ansehen, QR-Code und Aushang drucken. Fragen ändern: `vorlagen`; Anmerkungen löschen: `loeschen`.
- Einstellungen und Tablets: nur Admins.

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz, dazu mit Tests und im Browser geprüft. Alle Bilder zeigen erfundene Beispieldaten.
