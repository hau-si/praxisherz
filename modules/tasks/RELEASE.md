# Release-Notizen Aufgaben (Modul `tasks`)

## 0.1.0-beta.59

**Braucht die Basis ab 0.22.0-beta.502.** Mit einer älteren bleibt alles wie bisher.

- **Funktionen heißen jetzt Zuständigkeiten** und stehen zentral unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten. Praxisherz übernimmt sie von selbst. Aufgaben und Abläufe behalten ihre Zuordnung. Unter Einstellungen → „Wer macht was“ steht nur noch der Weg dorthin.
- **„Meine Aufgaben“ zeigt oben Ihre Listen**, zum Beispiel „12 im DMP noch dran“ mit dem Knopf „Einladen oder anrufen“. Es ist dieselbe Karte wie auf der Startseite.
- Nicht auf der VM geprüft.

## 0.1.0-beta.58

- Etiketten drucken am Etikettendrucker dieses PCs; Knöpfe nennen ihn, wenn es mehrere gibt. Braucht die Basis ab 0.22.0-beta.493. Nicht mit echtem Drucker geprüft.

## 0.1.0-beta.57

- „Aus anderen Modulen“ zeigt Aufgaben aus der Teambesprechung und führt direkt dorthin.

## 0.1.0-beta.56

- **Drei neue Abläufe zur Abrechnung** (Aufgaben → Abläufe): „Pflegeheim: Erstkontakt im Quartal“, „Pflegeheim: Verlauf im selben Quartal“ und „Hausbesuch durch NäPa, VERAH oder MFA“. Gestartet wird mit der Patientennummer, nie mit dem Namen.
- Die Pflegeheim-Abläufe gelten für Kassenpatienten ohne HZV, der dritte auch für die HZV-Verträge in Bayern. Ziffern, Punkte und Ausschlüsse sind am EBM 1/2027 und an den Verträgen gelesen, keine Eurobeträge.
- Nicht sicher Belegtes steht mit „Unklar“ dabei und ist mit der KV oder dem Hausärzteverband zu klären. Bei einem neuen EBM müssen die Angaben geprüft werden.
- Abgeschlossene Durchgänge werden nach 30 Tagen gelöscht.

## 0.1.0-beta.55

- „Meine Aufgaben“ zeigt, wie viele Aufgaben nach Hausbesuchen für die Anmeldung offen sind.

## 0.1.0-beta.54

- **Auftrag oder Nachricht auf der Startseite:** an alle, das Team oder eine Person, mit Frist und einem Knopf zum Erledigen. Fehlt die Person und es drängt, sehen es die anderen (braucht das Modul Personal).
- Datenbankfassung 17.

## 0.1.0-beta.53

- **Praxis zu = keine Aufgaben:** An Feiertagen, im Urlaub und an Tagen ohne Sprechzeit gibt es keine Aufgaben und keine Messungen, und nichts gilt als versäumt. Was mehr als einen Tag
  Zeit hat, ist am nächsten Praxistag fällig. Datenbankfassung 16.

## 0.1.0-beta.52

- Einstellungen nach Thema geordnet, fehlende Einrichtung mit direktem Link; Bedienung an die anderen Module angeglichen.

## 0.1.0-beta.51

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.50

- **Neuer Ablauf „EU-Abkommen (EHIC)“** für Patienten mit europäischer Krankenversicherung (EHIC, GHIC, Ersatzbescheinigung PEB): neun Schritte zum Abhaken, vom Prüfen des
  Nachweises bis zum Versand an die AOK Bayern. Er wird einmal von selbst angelegt, ist eingeschaltet und gilt für alle.
- **Abläufe „bei Bedarf“:** Ein Durchgang beginnt nur mit „Neu starten“, mehrere dürfen offen sein. Der Ablauf kann beim Starten nach der Patientennummer fragen (je Patient ein
  offener Durchgang). „Durchgang verwerfen“ löscht ihn sofort; abgeschlossene löscht Praxisherz nach 30 Tagen, einstellbar unter „Bearbeiten“. Offene bleiben immer.
- Datenschutz: Die Patientennummer steht nie in Adresse, Protokoll oder Hinweisen der Startseite; Werte eines Durchgangs erscheinen nie in einem anderen. Datenbank-Fassung 15.
- Texte verglichen mit den Abrechnungshinweisen der KVB zum Sozialversicherungsabkommen (Stand Februar 2024) und deren Merkblättern (Mai 2024); die PraxisInfoSpezial der KBV ließ sich nicht
  abrufen, die Hinweise zu eRezept, AU und den Feldern in T2med stammen aus der Praxis. Nicht auf der VM geprüft.

## 0.1.0-beta.49

- Schneller: Die Artikelseite der Bestellung setzt Formulare erst beim Aufklappen ein; der Etikettenbogen entsteht zügiger.

## 0.1.0-beta.48

- Ruhigere Listen mit Plus am Listenkopf, am Handy Karten statt Tabellen. Die Bestellliste zeigt Drucken, Text kopieren, Per E-Mail und Als bestellt
  abhaken in fester Reihenfolge. Der Vorrat passt ohne seitliches Wischen in schmale Fenster.

## 0.1.0-beta.47

- Aufgaben Abwesender für heute übernehmen, auch erneut, wenn die übernehmende Person selbst ausfällt. Lieferanten aus dem Verzeichnis wählen (Name,
  Telefon und E-Mail werden dort gepflegt). Verständlichere Hinweise auf der Startseite; Auskunft für die Übersichten. Datenbank 14.

## 0.1.0-beta.46

- Hinweis auf fehlenden E-Mail-Versand nennt den genauen Weg.
- Wochenraster mit Griff, auch mit dem Finger, und „Rückgängig“; „Pflicht“ und „optional“ ausgeschrieben; Vorrat und Gerätebuch am Handy als Karten;
  mehrere PDFs auf einmal ins Gerätebuch, dort Suchfeld ab zehn Geräten; Warnung, wenn beim Verschieben eines Ablaufschritts eine Rechnung ihre
  Grundlage verliert. Nur Tests und Chromium, nicht auf der VM.

## 0.1.0-beta.45

- **Bereiche aus der Basis** (Wahl des Nutzers 21.12.2026: „ein Plan, eine Ausnahme“, Seite Entwurf A): Arbeitsplätze (Empfang, Labor …) und
  Bereich je PC legen Admins unter Einrichtung → Arbeitsplätze fest. `Aufgaben::bereicheMelden` legt die bisherigen Arbeitsplätze, die
  Zuordnung je PC und die Zahl der Aufgaben je Bereich in den Ordner der neuen Verbindung `arbeitsplatz` (`bereiche.json`); die Basis übernimmt
  sie einmal mit ihrer Kennung. Danach übernimmt `Aufgaben::bereicheUebernehmen` die Liste der Basis (`$k->bereiche()`, core_api 14; fehlende
  Bereiche sind nicht mehr aktiv, ihr Wochenplan entfällt). Unter Einstellungen → Arbeitsplätze steht dann nur der Verweis, eigenes Anlegen
  und „Bereich je PC“ entfallen.
- **Der Bereich des PCs ist nur noch ein Vorschlag:** Startseite „Sie sitzen am PC … (Labor). Heute Labor“ – ein Klick = Wahl für heute
  (`Einteilung::pcVorschlag`, `$pcBasis`). Solange die Basis keine Bereiche führt, gilt die frühere Zuordnung wie bisher.
- **Genau ein Plan:** Führt das Modul Personal den Dienstplan (`Dienstplan::aktiv`), gilt der Wochenplan hier nicht und wird nicht angezeigt
  (Verweis auf Personal → Dienstplan). Reihenfolge: Dienstplan, eigene Wahl für heute, Wochenplan (nur ohne Personal).
- Nicht auf der VM, nicht mit echtem Modul Personal geprüft.

## 0.1.0-beta.44

- Test `tests/einteilung.php`: Die Wochenaufgabe wird mit festem Anlegedatum angelegt. Der Test hing vom Tag des Laufs ab und scheiterte
  ab dem 21.12.2026 („Wochenaufgabe am Freitag nachmittags“), weil eine nach dem abgefragten Freitag angelegte Aufgabe dort nicht ansteht.
  Nur Test, am Modul nichts geändert.

## 0.1.0-beta.43

- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten).
- **„Neue Aufgabe“ als rundes grünes „+“** am Ende der Knopfleiste (wie „Neu“ in den anderen Modulen; vorher ein zweiter hervorgehobener Knopf, mit Einstellungen sechs Knöpfe). Suchfeld im Vorrat heißt wie bei der Bestellung „Artikel suchen oder Etikett scannen“. Auftrag des Nutzers 19.12.2026. Nur Tests und Vorschau.

## 0.1.0-beta.42

- **„Aus anderen Modulen“ in „Mein Tag“** (Wunsch des Nutzers 17.12.2026: nichts doppelt führen): je Modul eine Zeile mit Zahl und Link –
  Wiedervorlagen im Telefon, Aufgaben zu Dokumenten, Dokumente zum Lesen im QM –, für Sie, Ihren Arbeitsplatz von heute oder alle. Abgehakt wird
  im jeweiligen Modul. Aufgaben gibt dafür seine Arbeitsplätze an Telefon und Dokumente (als Ziel einer Wiedervorlage bzw. Aufgabe).
  Austauschordner `telefon_tasks`, `dokumente_tasks`, `qm_tasks`; nur Zahlen, nie Inhalte.
- Nur Tests und Vorschau, nicht auf der VM.

## 0.1.0-beta.41

- **Bereich je PC (Wunsch des Nutzers 16.12.2026 „ja, so bauen“):** Unter Einstellungen → Arbeitsplätze ordnet man am PC selbst zu: „Dieser PC (…) gehört zu: [Bereich]“
  (PC = Arbeitsplatz der Basis, den der Browser über den Agent erkennt; ohne erkannten PC der Knopf „Diesen PC erkennen“), darunter die Liste aller zugeordneten PCs mit Entfernen.
  Wer an einem zugeordneten PC sitzt, sieht ohne eigene Wahl die Aufgaben dieses Bereichs („laut PC …“). **Neue Reihenfolge:** Dienstplan → eigene Wahl für den Tag → Bereich des PCs
  → Wochenplan (vorher ging die eigene Wahl vor dem Dienstplan). Legt der Dienstplan den Arbeitsplatz fest, sind die Knöpfe zum Wählen gesperrt. Der Bereich des PCs gilt nur heute und nur
  für die Person an diesem Browser. `Einteilung::pcSetzen|pcBereich|pcListe|pcZuordnen`, Tabelle `pc_bereich` (DB 12), Aktionen `pc-bereich|pc-bereich-weg` (Recht `listen`).
  Nur mit Tests geprüft; nicht mit echtem Agent, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.40

- **Wochenraster, Zeitfenster, Pflicht und optional (Wunsch des Nutzers 16.12.2026, Wahl: Entwurf B + „auf andere Tage übernehmen“ + Arbeitsplatz je Zeitfenster):**
  Zeitfenster der Praxis unter Einstellungen → Zeitfenster (Name, Uhrzeit, Wochentage, höchstens 6, ohne Überschneidung; Vorschlag Vormittag/Nachmittag). Neue Seite
  Einstellungen → Wochenraster je Arbeitsplatz: Ziehen ordnet und teilt ein (Strg/Alt = kopieren, Alt + Pfeile per Tastatur), „+“ in einer Zelle legt dort eine Aufgabe an,
  „Auf andere Tage übernehmen“ ersetzt die gewählten Tage (ganzer Tag oder ein Zeitfenster). Eingeteilte Aufgaben erscheinen nur an ihren Tagen und im Zeitfenster
  in der eingestellten Reihenfolge; nicht eingeteilte wie bisher. Jede Aufgabe ist Pflicht oder optional (optional: zählt nicht zu „offen“, nie versäumt).
  Arbeitsplatz für heute und Wochenplan je Zeitfenster; der Dienstplan des Moduls Personal wählt je Zeitfenster den Block mit der größten Überschneidung.
  Knopf „Neue Aufgabe“ oben rechts auf jeder Seite, eigene Seite `/tasks/aufgabe`. DB 11 (`aufgaben.pflicht`, Tabellen `zeitfenster`, `einteilung`;
  `plan`/`wahl` mit Spalte `fenster`). Nur mit Tests und in der Vorschau (Chromium) geprüft, Ziehen nur mit nachgestellter Maus; nicht auf Tablets/Touch, nicht auf der VM.

## 0.1.0-beta.39

- **Abläufe: spätere Schritte schon vorher eintragen (Wunsch des Nutzers 14.12.2026):** Im Assistenten lässt sich jeder spätere Schritt öffnen und gleich erledigen, auch wenn die Schritte davor noch offen sind (Hinweis „Sie können ihn schon jetzt eintragen“). Weiterhin gesperrt: ein Schritt mit eigener Frist („3 Tage nach dem vorigen Schritt“, „ab 01.03.“) bis zu diesem Tag, und eine Rechnung, solange ihre Zahlen fehlen. „Übernehmen und weiter“ springt zum nächsten offenen Schritt dahinter; „Schritt zurücknehmen“ gilt für den zuletzt erledigten Schritt nach der Uhrzeit. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.38

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-tasks` (vorher `ks-tasks`), Datenordner `/var/lib/praxisherz/tasks`, Dienste `praxisherz-tasks-…`, Programm unter `/opt/praxisherz/tasks`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.37

- README mit Bild der Abläufe; keine Änderung am Programm.

## 0.1.0-beta.36

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Material-Reiter als `nav.unter-reiter`, Unterreiter von Bestellung und Vorrat als `nav.vg-reiter` der Basis (eigene `tk-reiter`-Stile entfallen); Zeiten in Listen auch mit Jahr; Leerzustände (leere Bestellliste mit Symbol, Notizen, Dokumente) als `leerstand`; Kalenderblätter brechen auf schmalen Bildschirmen nicht mehr aus (`minmax(min(420px, 100%), 1fr)`); Suchziele der Seitenleiste für Leer melden, Bestellliste, Bestellt, Artikel und Lieferanten. Nicht auf der VM.

## 0.1.0-beta.35

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.34

- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** E-Mail bei Abweichung nennt „Aufgaben → Einstellungen → Benachrichtigung“ (vorher „Listen“); Meldungen nach „Haken zurücknehmen“ und nach dem Verschieben eines Ablaufschritts.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.33

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Knopfleiste mit höchstens fünf Knöpfen (`Ansicht::KNOEPFE`): Start, Team (Reiter Team | Verlauf), Abläufe, Material (Reiter Bestellung | Vorrat | Gerätebuch), Einstellungen (vorher „Listen“, zuletzt, nur mit Recht `listen`); Reiter `nav.tk-reiter`; Leerzustand als `p.leerstand`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.32

- **Abläufe** (Wunsch des Nutzers 11.12.2026; Wahl: Editor aus Entwurf C, Abarbeiten aus Entwurf B): neuer Reiter „Abläufe“ für Arbeiten aus mehreren
  Schritten nacheinander, die sich wiederholen (jährlich, halbjährlich, vierteljährlich, monatlich oder einmalig) und einem Arbeitsplatz oder einer Funktion gehören.
  - **Abarbeiten:** links die Schrittliste (erledigt mit Ergebnis, aktueller Schritt, spätere mit Datum), rechts der aktuelle Schritt mit
    „Zurück“ und „Übernehmen und weiter“. Erledigte Schritte lassen sich ändern, der zuletzt erledigte zurücknehmen. Fällige Schritte stehen auch auf
    „Meine Aufgaben“, im Zähler der Knopfleiste und im Überblick der Startseite.
  - **Schritte:** abhaken, Zahl, Text, Link (öffnen und abhaken) und **Rechnung aus früheren Zahlen** mit Vorschlägen zur Wahl („gleich viel; +5 %; +10 %“
    oder feste Zahlen) und Aufrunden auf volle 10 (einstellbar), je Grundlage einzeln oder zusammengezählt, auch „eigene Zahl“. Gerechnet wird nur auf dem Server;
    angezeigt werden Rechenweg und der Wert des letzten Durchgangs.
  - **Fälligkeit je Schritt (freiwillig):** sobald der vorige erledigt ist, n Tage danach oder ab einem festen Tag im Jahr des Beginns bzw. im Folgejahr.
  - **Editor** (Praxisleitung, Recht „Listen“): links Gliederung mit Ablauf und Schritten (nach oben/unten schieben, „+ Schritt“), rechts die Felder; Ein/Aus-Schalter und Löschen in der Übersicht.
  - **Mitgeliefert: „Grippeimpfstoff bestellen“** für die Funktion Impfmanagement, jährlich ab 01.12.: Impfdosen ab 60 und unter 60 Jahren eintragen,
    Bestellmenge für das nächste Jahr (je Altersgruppe, gleich viel/+5 %/+10 %, auf 10 aufgerundet), Meldung im KV-Portal (Adresse unter „Bearbeiten“ eintragen),
    Bestellung an Firma und Apotheke, SSB-Rezept an die Apotheke ab 01.08. im Folgejahr. Wird einmal angelegt; gelöscht kommt er nicht wieder, lässt sich aber unter „Mitgelieferte Abläufe“ neu übernehmen.
- Datenbank 10 (Tabellen `ablaeufe`, `ablauf_schritte`, `ablauf_laeufe`, `ablauf_werte`); gespeichert werden nur Zahlen, Texte der Mitarbeitenden und wer wann erledigt hat.
- Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.31

- **Vorrat aus Bestellartikeln anlegen** (Wunsch des Nutzers 11.12.2026, Wahl: Entwurf C): „Artikel hinzufügen“ zeigt links alle Bestellartikel als
  Kacheln nach Gruppen, mit Suche und dem Vermerk „hier: n×“ bzw. „noch nicht hier“. Ein Klick oder der Scan des QR-Etiketts wählt den Artikel
  (auch im Scanfeld oben); rechts öffnet sich ein kurzes Formular mit Name, SSB und Verknüpfung vom Bestellartikel.
- **Packung scannen mit Ablaufdatum:** Im Formular liest das Feld „Packung scannen“ den Code der Packung (`POST /tasks/vorrat/lesen`, JSON, schreibt nichts)
  und trägt Ablaufdatum und Charge sofort ein; ohne Skript erledigt das der Server beim Speichern. Gehört der Code schon zu einem anderen
  Bestellartikel, erscheint ein Hinweis. Hat der Bestellartikel noch keinen Packungscode, merkt Praxisherz sich den gescannten (dann geht auch
  „Leer melden“ per Scan der Packung). Nach dem Speichern geht es zurück zur Kachelwahl für die nächste Packung.
- „Artikel ohne Bestellartikel anlegen“ öffnet das bisherige Formular; dort steht die Auswahl des Bestellartikels jetzt oben und übernimmt Name und SSB in leere Felder.
- Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem Scanner und nicht auf der VM.

## 0.1.0-beta.30

- **Artikel anlegen und Etikett drucken:** Ist ein Etikettendrucker zugeordnet (Praxis → Drucker), hat „Artikel hinzufügen“ neben „Anlegen“
  den Knopf „Anlegen und Etikett drucken“; das QR-Etikett geht dann sofort an den Etikettendrucker. Mit dem Häkchen „Etikett 2× drucken“
  kommen zwei Etiketten; die letzte Wahl merkt sich Praxisherz je Person. Scheitert der Druck, bleibt der Artikel angelegt und eine Meldung nennt den Grund.
- Nicht mit echtem Etikettendrucker und nicht auf der VM geprüft.

## 0.1.0-beta.29

- Beschreibung (`README.md`): Handscanner Inateck BCST-73 als getestet und empfohlen genannt (Angabe des Nutzers). Keine Änderung am Programm.

## 0.1.0-beta.28

- **„Alle n Tage“:** Wird der Beginn oder der Abstand einer Aufgabe geändert, gelten alte Haken nicht mehr für die neuen Durchgänge. Die Aufgabe
  erscheint wieder als offen, frühere Haken bleiben im Verlauf (Datenbank Version 9).
- Melden zwei Personen denselben Artikel im selben Augenblick, erscheint „steht schon auf der Bestellliste“ statt einer Fehlerseite.
- Nicht auf der VM geprüft.

## 0.1.0-beta.27

- Nur Tests: Die Prüfung der Zählung rechnete mit festen Tagen im Dezember 2026 und scheiterte, sobald diese in der Vergangenheit lagen. Sie nimmt jetzt Tage ab heute. Am Programm ändert sich nichts.

## 0.1.0-beta.26

- **Farbe je Arbeitsplatz:** Unter Listen → Arbeitsplätze wählen Sie für jeden Arbeitsplatz eine von 20 Farben. Der Dienstplan (Modul Personal ab
  0.1.0-beta.21) zeigt den Arbeitsplatz in dieser Farbe. Datenbank Fassung 8. Die Farbpunkte brauchen Basis 0.22.0-beta.163.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.25

- **Warteliste beim Scannen („Leer melden“):** Jeder Scan wird erfasst und in einer Liste über den Kacheln gezeigt (Uhrzeit, Artikel, Ergebnis); die Scans werden der Reihe nach
  gemeldet, die Seite lädt dabei nicht neu, und das Suchfeld ist sofort für den nächsten Scan bereit. Auch wenn der Cursor gerade nicht im Suchfeld steht, nimmt die Seite Scans an.
- **Doppelt gescannt:** Steht ein Artikel schon auf der Bestellliste, erscheint je Scan die Frage „Mehr bestellen?“ (Knopf „+ Standardmenge“ oder „Nein“); wurde er in den
  letzten 14 Tagen bestellt, „Trotzdem nachbestellen?“. Offene Fragen stehen oben; weitere Scans laufen währenddessen weiter. Die Liste bleibt beim Neuladen im Tab erhalten,
  „Liste leeren“ nimmt Erledigtes heraus (Meldungen bleiben auf der Bestellliste). Neuer Aufruf `POST /tasks/bestellung/scan` (JSON, Sitzungsmarke im Kopf).
- **QR-Etiketten mit großer Schrift:** Neuer Knopf „Große Schrift (A4, 105 × 48 mm)“ für Etikettenbögen A4 mit 12 Etiketten zu 105 × 48 mm (2 Spalten, 6 Reihen, ohne Seitenrand,
  z. B. Avery Zweckform 3424). Der Artikelname steht groß (bis drei Zeilen), QR-Code 26 mm. Hinweise zum Drucken hinter dem „?“.
- **Nicht geprüft:** mit echtem Handscanner und auf einem echten Etikettenbogen (nur Chromium, PDF-Ausgabe A4 geprüft); nicht auf der VM.

## 0.1.0-beta.24

- Beschreibung des Moduls (`README.md`): statt einer veralteten Versionsnummer steht dort der Verweis auf die Release-Notizen; Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.23

- **Arbeitsplatz laut Dienstplan:** Ist das Modul Personal (ab 0.1.0-beta.5) installiert und im veröffentlichten Dienstplan ein Arbeitsplatz eingetragen, gilt er auf „Meine Aufgaben“
  als Arbeitsplatz des Tages („laut Dienstplan“). Selbst wählen geht weiter und hat Vorrang; der Wochenplan in Aufgaben gilt nur noch ohne Eintrag im Dienstplan.
- Die Arbeitsplätze meldet das Modul dafür über einen neuen Austauschordner an Personal (nur Nummer und Name).
- **Nicht geprüft:** auf der VM und mit echter Basis (Austauschordner nur in Tests und in der Vorschau).

## 0.1.0-beta.22

- **Packungen scannen (Vorrat):** Über der Liste eines Lagerorts steht das Feld „Packung scannen“. Ein Handscanner (verhält sich wie eine Tastatur) liest den quadratischen Code auf der Packung;
  Ablaufdatum, Charge und PZN bzw. Artikelnummer werden übernommen. Name und Menge stehen in keinem Code: Sie tragen sie beim ersten Mal ein, danach sind sie für diese Packung vorbelegt
  (auch Art, Fach, Vorlauf, SSB und der Bestellartikel).
- **„Ersetzt“ per Scan:** Liegt der Artikel schon im Vorrat, öffnet der Scan der neuen Packung „Ersetzt“ mit dem neuen Ablaufdatum und der Charge; ein Klick trägt es ein. Dieselbe Packung
  noch einmal wird erkannt; „Als weiteren Artikel hinzufügen“ legt eine zusätzliche Packung an. Nach dem Speichern ist das Scanfeld bereit für die nächste Packung.
- **Scannen bei „Leer melden“:** Das Suchfeld nimmt auch den Scanner: Das eigene QR-Etikett oder der beim Artikel hinterlegte Strichcode der Packung setzt die Standardmenge auf die Bestellliste.
  Steht der Artikel schon dort oder wurde er gerade bestellt, erscheint wie bisher seine Seite mit dem Stand. Neues Feld „Strichcode der Packung“ am Bestellartikel (einfach scannen).
- Gelesen werden die Codes auf Arzneimitteln und Medizinprodukten (mit Ablaufdatum und Charge), Strichcodes mit PZN oder Artikelnummer und sonstige Strichcodes als Kennung. Prüfziffern werden geprüft.
  Schickt der Scanner kein Trennzeichen mit, rät Praxisherz die Grenzen und bittet, Charge und Ablaufdatum zu vergleichen.
- **Scanner einstellen:** Tastatur „Deutsch“, „Enter“ am Ende, 2D-Codes (DataMatrix) eingeschaltet; am besten zusätzlich das Trennzeichen (GS) als Tastendruck senden lassen.
- Datenbank-Version 7 (Kennung am Vorrat und am Bestellartikel, Gemerktes je Kennung).
- Geprüft mit Tests und nachgestelltem Scanner im Browser (Chromium); **nicht mit einem echten Scanner, nicht mit echten Packungen, nicht auf der VM**.

## 0.1.0-beta.21

- **Suche in langen Auswahlfeldern:** Über Auswahlfeldern mit vielen Einträgen steht jetzt ein Suchfeld. Es grenzt die Liste beim Tippen nach Namensschnipseln ein („hand nitr“ findet „Handschuhe Nitril“) und wählt den ersten Treffer vor. Beim Bestellartikel im Vorrat (z. B. Notfallkoffer) findet die Suche auch Artikelnummer, Lieferant und Gruppe. Dasselbe gilt für Lagerort, Lieferant und Gruppe am Bestellartikel, „Gilt für“ bei Aufgaben und Mustern sowie die Gruppe einer Funktion. Das Suchfeld erscheint erst ab acht Einträgen; ohne Skript bleibt es ein gewöhnliches Auswahlfeld.
- Im Browser (Chromium, lokale Vorschau) geprüft, nicht auf der VM.

## 0.1.0-beta.20

- **Erklärungen hinter dem „?“:** Lange graue Erklärtexte unter Überschriften der Einstellungen erscheinen jetzt erst nach einem Klick auf das runde „?“ neben der Überschrift.
- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.19

- Unter „Listen“ stehen die Bereiche in der Leiste links linksbündig, die Karten sehen aus wie in den anderen Modulen.
- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.18

- **Neue Seite „Vorrat“** (Wunsch des Nutzers, Wahl: Entwurf A – Liste nach Ablaufdatum): Je Lagerort ein Reiter. Vorgegeben sind **Notfallkoffer** und **Medikamentenvorrat**, weitere
  (z. B. Kühlschrank, zweiter Koffer) legen Sie unter Vorrat → Einstellungen an. Jeder Artikel hat Menge, Fach, Charge, Art (Medikament/Medizinprodukt), das Kennzeichen **SSB**
  (Sprechstundenbedarf) und ein Ablaufdatum – als Datum oder als Monat von der Packung (01/2027 = Monatsende). Oben stehen die Zahlen: abgelaufen, läuft bald ab, in Ordnung, nächster Ablauf.
- **Nachbestellen rechtzeitig vor dem Ablauf:** Der Vorlauf ist einstellbar (Standard 2 Monate, je Artikel abweichend möglich). Ab dann steht der Artikel gelb in der Liste, als Aufgabe
  „Vorrat: nachbestellen“ auf „Meine Aufgaben“ und in „Mein Überblick“ der Startseite; die Knopfleiste zeigt die Zahl. „Nachbestellen“ setzt den verknüpften Bestellartikel mit seiner
  Standardmenge auf die Bestellliste (ohne Verknüpfung wird es nur gemerkt). Ist die neue Ware da, trägt der Haken „Ersetzt“ das neue Ablaufdatum ein. Abgelaufenes bleibt rot, bis es ersetzt ist.
- **Auf Wunsch automatisch:** Unter Vorrat → Einstellungen lässt sich einschalten, dass Artikel mit Bestellartikel im Vorlauf von selbst auf die Bestellliste kommen (einmal je Ablaufdatum;
  geprüft wird beim Öffnen des Moduls und der Startseite von Praxisherz, nicht nachts).
- **Prüfliste drucken:** je Lagerort ein Blatt nach Fächern mit Kästchen, Menge und Ablaufdatum.
- **Bestellung: Gruppen und SSB.** Bestellartikel haben eine Gruppe (vorgegeben Medikamente, Medizinbedarf, Büro; unter „Artikel und Lieferanten“ → Gruppen umbenennen, ergänzen, löschen) und
  das Kennzeichen SSB. „Leer melden“ zeigt die Artikel unter Zwischenüberschriften je Gruppe, mit Filtern je Gruppe und „SSB“; die Suche findet auch Gruppe und „ssb“. SSB steht auch auf der
  Bestellliste, im Ausdruck und im kopierten Text.
- **Neues Recht** „Vorrat pflegen“ (`vorrat`, Vorschlag für die Gruppe MFA): Artikel, Ablaufdaten, Lagerorte und Einstellungen. Ansehen und „Nachbestellen“ dürfen alle mit Zugang.
  **Nach dem Update bitte unter Praxis → Benutzer und Gruppen vergeben**, sonst sieht niemand außer den Admins die Aufgabe.
- Datenbank Version 6 (Tabellen `vorrat`, `lagerorte`, `artikelgruppen`; Spalten `gruppe` und `ssb` an den Artikeln); Bestehendes bleibt. Das Symbol „Vorrat“ kommt mit Basis 0.22.0-beta.121,
  mit älterer Basis erscheint ein Kasten.
- Mit Tests und im Browser der lokalen Vorschau geprüft (auch 390 px). **Nicht auf der VM**, Prüfliste nicht auf Papier gedruckt.

## 0.1.0-beta.17

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.16

- **Seite „Listen“ mit Bereichen links** (einheitliche Einstellungen, Wahl des Nutzers: Entwurf 3c): Aufgaben | Arbeitsplätze | Funktionen | Wochenplan | Benachrichtigung bei Abweichung –
  rechts steht jeweils ein Bereich (Gerüst der Basis, `[data-einst]`). Neue Aufgabe, Mustervorlagen und die angelegten Aufgaben stehen zusammen im Bereich „Aufgaben“. Ohne Skript bleiben es Ausklappzeilen.
- Mit Tests und im Browser (lokale Vorschau) geprüft; nicht auf der VM.

## 0.1.0-beta.15

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.14

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.13

- Geräte-Etikett auf dem Etikettendrucker: kürzere Zeile „Wartung MM/JJJJ“; Umbruch und Kürzen übernimmt die Basis (0.22.0-beta.113), damit nichts übereinander gedruckt wird.

## 0.1.0-beta.12

- **Etikettendrucker der Basis** (Wunsch des Nutzers): Ist unter Praxis → Drucker ein Etikettendrucker zugeordnet, druckt „Etikettendrucker“ (Bestellung) bzw. „Etikett drucken“
  (Geräteakte) direkt dorthin, in der eingestellten Größe (`$k->etikettenDrucken`, Aktionen `etiketten-drucken`, `geraet-etikett`). Ohne Etikettendrucker druckt der Browser;
  die Seitengröße kommt dann ebenfalls aus der Einstellung (`/tasks/etikett.css`, ersetzt `assets/etikett-rolle.css` mit festen 62 × 29 mm).
- Mit Tests geprüft; nicht mit einem echten Etikettendrucker.

## 0.1.0-beta.11

- **Rückmeldung zur E-Mail bei Abweichung** (Wunsch des Nutzers): Listen → Benachrichtigung zeigt, ob die letzte E-Mail verschickt wurde, noch wartet oder scheiterte (mit Grund). Scheiterte sie, bekommt die Praxisleitung (Recht „listen“) einen roten Hinweis im Überblick. Braucht Basis 0.22.0-beta.109 (ältere Basis: nichts ändert sich).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.10

- **Bestellung** (Wunsch des Nutzers; Wahl: Kacheln zum Melden, Bestellliste je Lieferant als Blatt, Suche nach Namensteilen): neuer Knopf „Bestellung“ mit den Reitern
  Leer melden | Bestellliste | Bestellt | Artikel und Lieferanten.
  - **Leer melden** (alle mit Zugang): Kachel je Artikel; Antippen setzt die Standardmenge auf die Liste, „+“/„−“ ändern, „Andere Menge“ für eine eigene Menge (0 = von der
    Liste nehmen). Suchfeld findet Artikel über Namensteile („hand nitr“ findet „Handschuhe Nitril“, auch Artikelnummer und Lieferant), Filter je Lieferant.
  - **Schutz gegen Doppelbestellung:** Ein Artikel steht höchstens einmal auf der Liste; erneutes Melden zeigt, wer ihn wann gemeldet hat. Wurde er in den letzten 14 Tagen
    bestellt, fragt Praxisherz nach („vermutlich noch unterwegs“, „Trotzdem melden“).
  - **QR-Etiketten:** je Artikel, Lieferant oder alle, als A4-Bogen oder für einen Etikettendrucker (ein Etikett je Seite, 62 × 29 mm, Druck über den Browser). Scannen mit dem
    Handy öffnet nach der Anmeldung die Seite des Artikels; ein Tipp setzt die Standardmenge auf die Liste (mit demselben Schutz).
  - **Bestellliste** je Lieferant als Blatt mit Praxis, Kundennummer und Datum: Drucken/PDF, Text kopieren, per E-Mail (öffnet das E-Mail-Programm), „Als bestellt abhaken“.
    Bestelltes steht 180 Tage unter „Bestellt“ und lässt sich wieder auf die Liste nehmen.
  - **Artikel und Lieferanten:** Lieferant mit Kundennummer, E-Mail, Telefon; Artikel mit Lieferant, Artikelnummer, Einheit (Einzahl/Mehrzahl) und bis zu 5 Standardmengen.
  - Neues Recht **„Bestellungen aufgeben“** (`bestellen`): Artikel und Lieferanten pflegen, Bestellliste drucken und abhaken. Melden dürfen alle mit dem Recht „abhaken“.
  - Hinweis „Bestellliste“ für Bestellende auf der Startseite und in der Seitenleiste; Zähler am Knopf „Bestellung“. Datenbank Version 5.
- Nur mit Tests und Chromium in der lokalen Vorschau geprüft; **nicht auf der VM, nicht mit Handy-Kamera und nicht mit echtem Etikettendrucker.**

## 0.1.0-beta.9

- **Fälligkeit und Anzeige wählbar** (Wunsch des Nutzers): Je Aufgabe lässt sich einstellen, **wann sie fällig ist** – bei wöchentlich der Wochentag,
  bei monatlich der Tag, bei quartalsweise und halbjährlich der Monat im Zeitraum und der Tag (z. B. „15. im 2. Monat des Quartals“), bei jährlich Monat und Tag –
  und **ab wann sie erscheint** („Anzeigen ab … Tagen vor der Fälligkeit“, z. B. 7). Ohne Angabe bleibt es wie bisher: sichtbar ab Beginn des Zeitraums, fällig am letzten Tag.
- Mit Vorlauf kann eine Aufgabe schon im vorigen Zeitraum erscheinen (fällig am 1. Januar, 14 Tage vorher → ab 18. Dezember). Eine nicht abgehakte Aufgabe bleibt nach der
  Fälligkeit als „überfällig“ stehen, bis der nächste Durchgang erscheint; erst dann zählt sie als versäumt. „Meine Aufgaben“ ordnet nach der Fälligkeit (Heute, Diese Woche, Später).
- Der Vorlauf ist je Intervall begrenzt (z. B. monatlich höchstens 27 Tage), damit nie zwei Durchgänge gleichzeitig anstehen. Durchgänge, die vor dem Anlegen der Aufgabe fällig waren, erscheinen nicht.
- Datenbank Version 4 (`aufgaben.f_monat`, `f_tag`, `vorlauf`); bestehende Aufgaben behalten ihr Verhalten. Nur mit Tests und Chromium in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.8

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.7

- **Mobile Ansicht:** Die Tabelle im Gerätebuch verbreiterte am Handy die ganze Seite (ein unsichtbarer Hilfstext ragte hinaus); sie wischt jetzt in ihrer Karte. Sonst übernimmt das Modul die mobile Ansicht der Basis (ab 0.22.0-beta.85).

## 0.1.0-beta.6

- **Pinnwand im Team** (Wahl des Nutzers: Entwurf C): Im Reiter „Team“ hat jeder Arbeitsplatz eine Pinnwand für Notizen an die nächste Person („+ Notiz“). Eine Notiz bleibt hängen, bis jemand sie abhakt; die Notizen des eigenen Arbeitsplatzes stehen auch oben auf „Meine Aufgaben“. Abgehaktes wird nach 30 Tagen gelöscht. Bitte keine Patientennamen eintragen.
- **Geräteakte** (Wahl des Nutzers: Entwurf A): Jedes Gerät hat eine eigene Seite mit den Reitern Stammdaten, Dokumente und Wartungen. Unter „Dokumente“ lassen sich PDF ablegen (Bedienungsanleitung, Prüfprotokoll, Einweisungsnachweis; je Datei höchstens 7 MB, 30 je Gerät) – per Hineinziehen oder Auswahl. Lesen dürfen alle mit Zugang, ändern nur mit dem Recht „Gerätebuch pflegen“.
- **QR-Etikett:** „Etikett drucken“ in der Geräteakte erzeugt ein Etikett mit Name, Standort, Seriennummer, nächster Wartung und einem QR-Code, der nach der Anmeldung die Geräteakte öffnet.
- Datenbank Version 3 (Tabellen `notizen`, `dokumente`); die Dokumente liegen im Datenordner des Moduls und sind in der Sicherung enthalten.
- Mit Tests und im Browser der lokalen Vorschau geprüft (Hochladen, Etikett). **Nicht auf der VM**: Hochladen hinter echtem nginx, Scannen des Etiketts mit einem Handy, Ausdruck.

## 0.1.0-beta.5

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.
- **Einmalige Aufgaben** (Wunsch des Nutzers): Intervall „einmalig“ mit „Fällig am“. Die Aufgabe steht bis zum Abhaken in „Meine Aufgaben“ und auf der Team-Tafel, nach dem Fälligkeitstag rot als „überfällig“. Abgehakt verschwindet sie am nächsten Tag aus der Tagesansicht und nach 7 Tagen aus den Listen; der Verlauf bleibt.
- **Mustervorlagen** unter Listen: sechs fertige Listen (Empfang, Labor, Impfstoffe, Hygiene, Notfallausstattung, Praxisorganisation) zum Übernehmen für einen Arbeitsplatz, eine Funktion oder alle. Vorhandenes wird nicht doppelt angelegt. Es sind Vorschläge zum Anpassen, keine vollständige Pflichtenliste.
- **Listen drucken:** Knopf unter Listen öffnet eine Druckansicht, je Arbeitsplatz und Funktion ein Blatt mit Kästchen je Wochentag (tägliche Aufgaben) bzw. Feld für Datum und Kürzel.
- Mit Tests und im Browser der lokalen Vorschau geprüft; nicht auf der VM, nicht auf Papier gedruckt.

## 0.1.0-beta.4

- **Sichtbarer Name jetzt „Aufgaben“** (Wunsch des Nutzers): Seitenleiste, Modulverwaltung, Seitentitel und Rechte-Bezeichnungen. Die Adresse `/tasks`, die Modul-ID und alle Daten bleiben.
- **Messwert beim Abhaken** (Entwurf B): Eine Aufgabe kann einen Messwert verlangen, mit Einheit und Sollbereich (z. B. Kühlschrank 2 bis 8 °C). Ein Klick auf das Kästchen klappt das Feld auf. Liegt der Wert außerhalb, lässt sich nur mit einer Notiz abhaken; die Zeile zeigt den Wert rot mit „außerhalb“.
- **Notiz beim Abhaken:** Über das Sprechblasen-Symbol lässt sich jede Aufgabe mit einer Notiz abhaken („nicht möglich, weil …“); die eigene Notiz kann man danach ändern, die Praxisleitung auch fremde.
- **Bei Abweichung erfährt es die Praxisleitung:** rot in „Mein Überblick“ und „Team heute“ (Kachel „Messwerte“) und, wenn unter Listen → „Benachrichtigung bei Abweichung“ Adressen eingetragen sind, per E-Mail über die Basis (Aufgabe, Wert, Sollbereich, Notiz; keine Patientendaten). Dafür meldet das Modul die Verbindung `nachrichten` an.
- **Verlauf:** Spalten „Wert“ und „Notiz“, dazu die Karte „Messwerte“ mit den letzten sieben Werten je Messwert-Aufgabe (Abweichungen rot).
- Die Team-Tafel frischt sich jetzt auf, ohne die Seite neu zu laden, und hält die Sitzung nicht mehr am Leben (Kennung `X-Praxisherz-Hintergrund`).
- Datenbank Version 2 (neue Spalten, Tabelle `einstellungen`); bestehende Einträge bleiben.
- Mit Tests und im Browser in der lokalen Vorschau geprüft, **nicht auf der VM**; der E-Mail-Versand nur bis zur Übergabe an die Basis.

## 0.1.0-beta.3

- **Kacheln für „Team heute“ auf der Startseite von Praxisherz** (Wunsch des Nutzers): Mit dem Recht „listen“ liefert das Modul Besetzung der Arbeitsplätze (unbesetzt ist rot, wenn dort heute Aufgaben anstehen), Aufgaben heute mit Balken je Arbeitsplatz und Funktion sowie die Geräte mit fälliger Wartung (`GET /tasks/hinweise?team=1`, Basis 0.22.0-beta.75).
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.1.0-beta.2

- **Versäumtes wird sichtbar** (Wunsch des Nutzers): Der Verlauf beginnt mit „Nicht erledigt“ – jede Aufgabe, deren Zeitraum abgelaufen ist, ohne dass jemand abgehakt hat (7 Tage bis 1 Jahr). Gezählt wird erst ab dem Anlegen der Aufgabe.
- Mit dem Recht „listen“ zeigt der Verlauf zusätzlich **„Erledigt je Arbeitsplatz und Funktion“** (erledigt von fällig, Anteil in Prozent), und „Mein Überblick“ auf der Startseite meldet, wie viele Aufgaben gestern offen blieben.
- Die Hinweise an Praxisherz tragen jetzt eine Zahl: offene Aufgaben und überfällige Geräte erscheinen als Zähler neben „Tasks“ in der Seitenleiste und im Titel des Browser-Tabs (Basis 0.22.0-beta.73).
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.1.0-beta.1

- **Neues Modul „Tasks“** (Wunsch des Nutzers, Entwurf A „Mein Tag“ mit der Tafel aus Entwurf B als Reiter „Team“), Webpfad `/tasks`.
- **Start – Meine Aufgaben:** eine Abhakliste je Person: die Aufgaben des heutigen Arbeitsplatzes, der eigenen Funktionen und die Aufgaben für alle, gegliedert in „Heute“, „Diese Woche“ und „Diesen Monat und später“. Beim Abhaken stehen Kürzel und Uhrzeit dabei; den eigenen Haken kann man zurücknehmen.
- **Arbeitsplatz für heute:** entweder selbst wählen („Heute bin ich: Labor“) oder aus dem Wochenplan der Praxisleitung; die eigene Wahl gilt für den Tag und geht vor.
- **Team:** Tafel mit einer Spalte je Arbeitsplatz (wer ist heute dort, Fortschritt), darunter die Funktionen. Jede Person mit Zugang darf überall abhaken. Die Seite lädt jede Minute neu.
- **Listen** (Recht „listen“): Aufgaben anlegen für alle, einen Arbeitsplatz oder eine Funktion; Intervalle täglich (mit Wochentagen), wöchentlich, monatlich, quartalsweise, halbjährlich, jährlich oder alle n Tage; Arbeitsplätze und Funktionen pflegen (Funktion = einzelne Personen und/oder eine Gruppe der Basis); Wochenplan Montag bis Samstag. Mitgeliefert: Empfang, Labor, Telefon, Eingriffsraum sowie Impf-, Praxis- und Abrechnungsmanagement.
- **Gerätebuch:** Geräte mit Standort, Seriennummer, Wartungsintervall, nächster Fälligkeit und Ansprechpartner (Firma, Name, Telefon, E-Mail); „Wartung eintragen“ berechnet die nächste Fälligkeit. Überfälliges rot, in den nächsten 30 Tagen Fälliges gelb; fällige Geräte erscheinen bei Personen mit dem Recht „geraete“ auch auf der Startseite des Moduls.
- **Verlauf:** wer hat wann was abgehakt (7 Tage bis 1 Jahr) und die eingetragenen Wartungen.
- Aufgaben und Geräte können freiwillig auf ein QM-Dokument verweisen (Nummer aus `/qm/dokument/…`).
- Meldet der Startseite von Praxisherz, was ansteht (`GET /tasks/hinweise`, braucht Basis 0.22.0-beta.70).
- Urlaub und Abwesenheiten sind bewusst noch nicht enthalten. Ein versäumter Zeitraum wird nicht nachgetragen: eine nicht abgehakte tägliche Aufgabe ist am nächsten Tag wieder neu offen.
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.
