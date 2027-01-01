# Aufgaben – Modul von Praxisherz

Wiederkehrende Aufgaben der Praxis als Abhaklisten – je Arbeitsplatz (Empfang, Labor …) oder Zuständigkeit (Impfmanagement …), dazu Team-Tafel,
Wochenplan, ein Gerätebuch mit Wartungsintervallen, eine Bestellliste je Lieferant und der Vorrat mit Ablaufdaten (Notfallkoffer, Medikamente).

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![tasks-start](../../docs/screenshots/tasks-start.png)

![tasks-team](../../docs/screenshots/tasks-team.png)

![tasks-geraete](../../docs/screenshots/tasks-geraete.png)

![tasks-bestellung](../../docs/screenshots/tasks-bestellung.png)

![tasks-vorrat](../../docs/screenshots/tasks-vorrat.png)

![tasks-ablaeufe](../../docs/screenshots/tasks-ablaeufe.png)

![tasks-raster](../../docs/screenshots/tasks-raster.png)

## Was es kann

- **Aufträge und Nachrichten:** Was, für wen, bis wann – direkt auf der Startseite von Praxisherz oder unter „Meine Aufgaben“, für jede Person mit Zugang. Einen Auftrag hakt die Kollegin
  mit einem Klick ab (oder „Egal wer“: Die Erste erledigt ihn für alle). Bei einer Nachricht an alle sehen Sie, wer sie noch nicht gelesen hat. Fehlt die gemeinte Person heute, erscheint
  ihr Auftrag bei den anderen, sobald er drängt. Bitte keine Patientennamen: Die Startseite ist am Empfang einsehbar. Erledigtes wird nach 30 Tagen gelöscht (Vorgabe, einstellbar unter Einrichtung → Übersichten).
- **Meine Aufgaben:** was heute an meinem Arbeitsplatz und in meinen Zuständigkeiten ansteht; ganz oben die Listen, um die ich mich kümmere (z. B. DMP), nur als Zahl mit Knopf; abhaken, auf Wunsch mit Messwert (z. B. Kühlschrank-Temperatur mit Sollbereich) und Notiz.
- **Aus anderen Modulen:** In „Meine Aufgaben“ steht, wie viele Wiedervorlagen im Telefon, Aufgaben zu Dokumenten und Dokumente zum Lesen im QM heute für Sie, Ihren Arbeitsplatz oder alle anstehen – mit Link dorthin; erledigt wird dort (nichts doppelt). Ebenso die Aufgaben für die Anmeldung nach Hausbesuchen (mit dem Recht „Hausbesuche“).
- **Fälligkeit und Vorlauf je Aufgabe:** wöchentlich, monatlich, je Quartal, Halbjahr oder Jahr mit wählbarem Fälligkeitstag (z. B. 15. im 2. Monat des Quartals);
  „Anzeigen ab … Tagen vor der Fälligkeit“ lässt die Aufgabe erst kurz vorher erscheinen. Nicht Abgehaktes bleibt als überfällig stehen.
- **Praxis zu, keine Aufgaben:** An Feiertagen, im Praxisurlaub und an Tagen ohne Sprechzeit (Praxis → Öffnungszeiten) gibt es keine Aufgaben, keine Hinweise und nichts
  Versäumtes. Was wöchentlich, monatlich, einmalig oder in einem Ablauf an so einem Tag fällig wäre, ist am nächsten Praxistag fällig. Eine Sonderöffnung zählt als offen. Ohne
  eingetragene Sprechzeiten gilt jeder Tag als Praxistag.
- **Neue Aufgabe** über den Knopf oben rechts auf jeder Seite (mit Recht „Listen“).
- **Wochenraster je Arbeitsplatz:** Spalten Montag bis Freitag (Samstag/Sonntag, wenn genutzt), Zeilen „Ganztags“ und die Zeitfenster der Praxis (z. B. Vormittag 7:30–12:30, Nachmittag 14:00–18:00, je Wochentag ein- oder ausgeschaltet). Aufgaben per Ziehen einteilen und ordnen (mit Strg kopieren, Tastatur: Alt + Pfeile), je Tag anders; „Auf andere Tage übernehmen“ kopiert einen Tag oder ein Zeitfenster. Jede Aufgabe ist **Pflicht** (P) oder **optional** (o) – optionale zählen nicht zu den offenen und gelten nie als versäumt.
- **Arbeitsplatz für heute** selbst wählen – für den ganzen Tag oder je Zeitfenster (vormittags Empfang, nachmittags Labor) –, aus dem Dienstplan des Moduls Personal oder aus dem Wochenplan übernehmen (auch dort je Zeitfenster).
- **Bereich je PC:** einen PC einem Bereich zuordnen (z. B. den PC am Empfang dem Empfang); wer dort sitzt, sieht die Aufgaben dieses Bereichs ohne eigene Wahl.
  Reihenfolge: Dienstplan, eigene Wahl für den Tag, Bereich des PCs, Wochenplan.
- **Abläufe:** Arbeiten aus mehreren Schritten nacheinander, die sich wiederholen (z. B. jährlich), für einen Arbeitsplatz oder eine Zuständigkeit. Schritte: abhaken, Zahl, Text, Link
  und Rechnung aus früheren Zahlen mit Vorschlägen zur Wahl (z. B. gleich viel, +5 %, +10 %, auf volle 10 aufgerundet); jeder Schritt kann ein eigenes Datum haben, ab dem er fällig ist.
  Abarbeiten als Assistent (Schrittliste links, aktueller Schritt rechts), Editor für die Praxisleitung. Mitgeliefert: „Grippeimpfstoff bestellen“ für das Impfmanagement.
- **Abläufe bei Bedarf:** beginnen nur mit „Neu starten“, mehrere dürfen gleichzeitig offen sein. Auf Wunsch fragt der Ablauf beim Starten nach der Patientennummer (nie nach
  Namen oder Geburtsdatum). Einen versehentlich begonnenen Durchgang löscht „Durchgang verwerfen“ sofort. Mitgeliefert: „EU-Abkommen (EHIC)“ für Patienten mit europäischer
  Krankenversicherung (EHIC, GHIC, Ersatzbescheinigung PEB) – neun Schritte vom Nachweis bis zur Post an die Kasse, vorbelegt mit der AOK Bayern; andere Praxen ändern das unter „Bearbeiten“.
  Ebenfalls dabei sind zwei Abläufe zur Abrechnung im Pflegeheim für Kassenpatienten ohne HZV: „Pflegeheim: Erstkontakt im Quartal“ (15 Schritte, je Patient und Quartal einmal) und
  „Pflegeheim: Verlauf im selben Quartal“ (13 Schritte, bei jedem weiteren Besuch neu starten). Sie nennen Ziffern, Punkte und Ausschlüsse nach dem EBM 1/2027 der KBV,
  keine Eurobeträge. Für Besuche ohne Arzt gibt es „Hausbesuch durch NäPa, VERAH oder MFA“ (10 Schritte, zu Hause und im Heim, bei jedem Besuch neu starten) nach dem EBM. Was die KV oder der Hausarztvertrag regelt
  (Wege, Kennzeichen, Ziffern der HZV), steht nicht darin: Das schlägt Praxisherz am Hausbesuch vor (Praxis → Hausbesuche, mit Zusatzinhalten). Was nicht sicher belegt ist, steht mit „Unklar“ dabei und ist mit der KV zu klären; bei einem neuen EBM
  müssen die Angaben geprüft werden. Schon angelegte Abläufe ändert ein Update nie.
- **Team-Tafel:** alle Arbeitsplätze auf einen Blick, Verlauf der erledigten Aufgaben.
- **Gerätebuch:** Geräte mit Wartungsintervallen, Fälligkeiten und Ansprechpartnern; Wartungen eintragen.
- **Bestellung:** Alle melden per Kachel oder QR-Etikett (Handy), was leer wird – mit Standardmenge und Schutz gegen Doppelbestellung; Suche nach Namensteilen. Daraus entsteht je Lieferant eine Bestellliste zum Drucken, Kopieren oder Mailen. QR-Etiketten druckt Praxisherz direkt auf dem Etikettendrucker (Einrichtung → Drucker, Größe dort einstellbar, z. B. 50 × 25 mm für den Zebra ZD411) – beim Anlegen eines Artikels auf Wunsch gleich mit („Anlegen und Etikett drucken“, wahlweise 2×) – oder im Browser – als A4-Bogen zum Ausschneiden oder mit großem Artikelnamen für Etikettenbögen A4 mit 12 Etiketten zu 105 × 48 mm (z. B. Avery Zweckform 3424).
  Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), kommen die Etiketten dort heraus, in der Größe dieses Druckers.
- **Lieferanten aus dem Verzeichnis:** Ein Lieferant lässt sich aus Praxis → Verzeichnis (feste Einträge) wählen; Name, Telefon und E-Mail werden dann nur dort gepflegt.
- **Gruppen und SSB:** Bestellartikel stehen unter Gruppen (Medikamente, Medizinbedarf, Büro, eigene) und lassen sich als Sprechstundenbedarf (SSB) kennzeichnen und danach filtern.
- **Vorrat mit Ablaufdatum:** Inhalt von Notfallkoffer, Medikamentenvorrat und eigenen Lagerorten mit Menge, Charge und Ablaufdatum. Eine einstellbare Zeit vorher (Standard 2 Monate) erscheint die Aufgabe
  „Nachbestellen“; ein Klick setzt den Artikel auf die Bestellliste (auf Wunsch von selbst). „Ersetzt“ trägt das neue Ablaufdatum ein. Prüfliste je Lagerort zum Ausdrucken.
  Neue Einträge entstehen aus den Bestellartikeln: unter „Artikel hinzufügen“ die Kachel anklicken oder das QR-Etikett scannen, dann die Packung scannen – Ablaufdatum und Charge stehen sofort im Formular.
- **Scannen:** Mit einem Handscanner (2D, an USB; verhält sich wie eine Tastatur; getestet und empfohlen: Inateck BCST-73) den Code der Packung einlesen: Ablaufdatum, Charge und PZN kommen von selbst, Name und Menge merkt sich Praxisherz
  nach dem ersten Mal. Bei „Leer melden“ setzt der Scan des eigenen Etiketts oder des Packungs-Strichcodes den Artikel auf die Bestellliste; mehrere Scans hintereinander landen in einer Warteliste, und bei schon gemeldeten Artikeln fragt Praxisherz je Scan, ob mehr bestellt werden soll. Einen unbekannten Strichcode ordnet, wer bestellt, gleich in der Warteliste einem Artikel zu; danach kennt ihn Praxisherz. Scanner auf Tastatur „Deutsch“ und „Enter“ am Ende stellen.
- Auf der Startseite von Praxisherz zeigt die Morgenübersicht, was ansteht; Erinnerungen über den Nachrichten-Ausgang der Basis.

## Was man braucht

- Nichts außer der Basis; für Erinnerungen per E-Mail oder SMS die Verbindungen der Basis.

## Einrichten

1. Unter Einrichtung → Module „Aufgaben“ installieren.
2. Arbeitsplätze unter Einrichtung → Arbeitsplätze → Bereiche anlegen, Zuständigkeiten unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten. In Aufgaben unter Einstellungen → „Wer macht was“ den Wochenplan füllen, unter „Aufgaben“ die Listen anlegen; Geräte im Gerätebuch eintragen.
3. Unter Vorrat den Inhalt des Notfallkoffers und den Medikamentenvorrat mit Ablaufdaten eintragen; das Recht „Vorrat pflegen“ vergeben.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Aufgaben und Team-Tafel abhaken, Gerätebuch lesen, Leeres melden** (`abhaken`)
- **Aufgabenlisten, Abläufe, Arbeitsplätze und Wochenplan pflegen** (`listen`); Abläufe abarbeiten dürfen die Zuständigen mit `abhaken`
- **Gerätebuch pflegen und Wartungen eintragen** (`geraete`)
- **Bestellungen aufgeben: Artikel und Lieferanten pflegen, Bestellliste erstellen und abhaken** (`bestellen`); melden dürfen alle mit `abhaken`
- **Vorrat pflegen: Artikel, Ablaufdaten, Lagerorte, Einstellungen** (`vorrat`); ansehen und nachbestellen dürfen alle mit `abhaken`

## Datenschutz

Aufgaben, Gerätebuch, Bestellung und Vorrat enthalten keine Patientendaten. Ausnahme sind Abläufe bei Bedarf, die nach der Patientennummer fragen: Je Durchgang stehen dort die
Patientennummer, wer wann welchen Schritt erledigt hat und die Notizen (bitte ohne Namen). Das sehen nur die Zuständigen des Ablaufs und wer Abläufe pflegen darf; die Nummer steht
nie in einer Adresse, im Protokoll oder in den Hinweisen der Startseite. Verworfene Durchgänge werden sofort gelöscht, abgeschlossene nach 30 Tagen (je Ablauf einstellbar), offene
nie von selbst. In älteren Sicherungen bleiben sie, bis diese ablaufen.

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Was sich je Version geändert hat, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
