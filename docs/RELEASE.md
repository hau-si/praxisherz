# Basis – Release-Notizen

## 0.22.4-beta.19

- **Verzeichnis: Antworten am liebsten per …** Je Patient und je fester Nummer lässt sich ein Weg festlegen (KIM, Fax, E-Mail, SMS oder Anruf). Beim Antworten ist er vorgewählt; eine Einwilligung ersetzt er nicht.
  Für alle Patienten ohne eigenen Weg gilt eine Voreinstellung (Praxis → Verzeichnis → Antworten an Patienten).
- **Verzeichnis: Art des Eintrags.** Feste Einträge haben eine Art mit Text, z. B. Arztpraxis, Apotheke, Altenpflegeheim. Eine Arztpraxis hat zusätzlich Fachrichtung und mehrere Ärztinnen und Ärzte; die Suche findet
  sie auch darüber.
- **KIM-Verzeichnis:** KIM-Adressen anderer Praxen und Einrichtungen suchen, am Kontakt übernehmen, abgleichen oder daraus einen neuen Kontakt anlegen. Ab Werk aus; der Zugang steht unter
  Einrichtung → Verbindungen → KIM im Abschnitt „Konnektor“. Dafür einmal den Installer ausführen (Einrichtung → Server → Installer ausführen). Nur mit einem nachgebauten Konnektor geprüft, nicht an einem echten.
- **Einrichtung → Verbindungen → KIM:** Mandant, Client-System und Arbeitsplatz stehen jetzt im Abschnitt „Konnektor“.
- **Verzeichnis:** Knopf „KIM-Nachricht“ am Kontakt mit KIM-Adresse (mit Modul Dokumente).
- Für Module (`core_api` 31): Schreibfeld „Antworten“ mit Auswahl der Wege, `antwortKontakt()` und `antwortWeg()`.
- Braucht für das Antworten Dokumente ab 0.1.2-beta.11 und Telefon ab 0.1.3-beta.4.

## 0.22.4-beta.18

- Anleitung „Vidieren“: einen Text zur Aufgabe mitgeben.
- Anleitung „Dokumente“: ein Fax per KIM beantworten.

## 0.22.4-beta.17

- Anleitung zum KIM-Filter: Lese- und Empfangsbestätigungen bekommt T2med.

## 0.22.4-beta.16

- Anleitung zum KIM-Filter: Textnachrichten anderer Praxen landen im Telefon, auch ohne KIM-Dienstkennung. In T2med werden Abholen und Senden immer zusammen umgestellt.

## 0.22.4-beta.15

- Anleitung zum KIM-Filter: Zuordnung zum Modul Dokumente ergänzt. Sonst wie 0.22.4-beta.14.

## 0.22.4-beta.14

- **KIM-Filter für T2med** steht jetzt unter Einrichtung → Verbindungen → KIM, beim KIM-Konto. Braucht Dokumente ab 0.1.2-beta.7.
- Anleitung: In T2med wird die Verbindung unter „KIM-Schnittstelle konfigurieren“ gelöscht und neu eingetragen, damit es den neuen Fingerprint liest.
- Schnittstelle 30: Die Seite der Basis zeigt den Abschnitt, den das Modul Dokumente dafür liefert.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.13

- Anleitung zum KIM-Filter: Hilfe, wenn T2med keine Verbindung bekommt.

## 0.22.4-beta.12

- Schnittstelle 29: Module mit eigenem Port sehen, ob die Firewall ihn freigibt (`PraxisherzModul::firewallPort`).
- Anleitung „Dokumente vidieren“ an die neuen Reihen angepasst, mit neuem Bild.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.11

- **KIM:** Knopf „Testnachricht an mich selbst“ unter Einrichtung → Verbindungen → KIM. Er schickt einen festen Text an die eigene KIM-Adresse und zeigt das Ergebnis neben „Empfangen“ an.
- Anleitung „Dokumente“: eine KIM-Nachricht ohne Dokument schreiben. Anleitung „Verbindungen“: Testnachricht per KIM.
- Nur mit einem nachgebauten Clientmodul geprüft, nicht an einem echten und nicht auf der VM.

## 0.22.4-beta.10

- Neue Anleitung „KIM-Filter: T2med umstellen“ mit Tabelle der alten und neuen Werte, Prüfliste und Rückweg.
- Die Anleitungen „Dokumente“ und „Telefon“ beschreiben KIM-Nachrichten mit mehreren Anhängen, KIM-Texte und Antworten per KIM.
- Suche und Verarbeitungsverzeichnis kennen den KIM-Filter.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.9

- **Löschfristen an einer Stelle:** Unter Einrichtung → Übersichten → Löschfristen stellt ein Admin für Praxisherz und alle Module ein, wie lange Daten bleiben, auch länger oder unbegrenzt. Ohne Ihr Zutun bleibt jede Frist, wie sie ist.
- **Platzbedarf:** Zu jeder Frist steht, wie viel Platz die Daten heute brauchen und bei Ihrer Auswahl etwa brauchen werden, mit Warnung, wenn der Server dadurch knapp wird. Liegt die Datensicherung auf demselben Server, wird sie mitgerechnet.
- Kürzere Fristen fragen nach und gelten erst nach 24 Stunden; so lange lässt sich das Kürzen zurücknehmen. Wer es zurücknimmt, nimmt auch das Kürzen davon abhängiger Fristen zurück.
- Ist nicht klar, welche Frist gilt, wird im Zweifel nichts gelöscht.
- Nach dem Zurückspielen einer Datensicherung oder von Einstellungen ruhen die Löschfristen, bis ein Admin sie dort bestätigt.
- Die Felder für Löschfristen bei Hausbesuchen und „Für den nächsten Kontakt“ sind dorthin umgezogen; eingestellte Werte gelten weiter.
- Wer Fristen verlängert, sollte das auch in der Datenschutzinformation der Praxis nachziehen. Im Verarbeitungsverzeichnis erscheinen einige Einträge nach dem Update einmal als geändert.
- Neue Anleitung „Löschfristen und Platzbedarf“; die übrigen Anleitungen nennen den neuen Weg.
- Ist ein Postfach gerade belegt, steht das so da und nicht mehr „Anmeldung wurde abgelehnt“. Die Anleitung „Dokumente“ erklärt den Hinweis „Signatur nicht gültig“.
- Schnittstelle für Module jetzt 28: Basis und Module bitte zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.8

- **Team-Ecke auf der Startseite:** In der Spalte „Team“ beantwortet man die Frage der Woche, freut sich über Danke-Karten und sagt selbst Danke, ohne ins QM zu wechseln. Braucht QM 0.1.2-beta.2.
- Neue Anleitungen: Kühlschrank, Fehler und Beschwerden, Patientenbefragung, Abläufe, Gerätebuch, Bewertung der Praxis, Lehrpraxis und Bewerbungen.
- Das „?“ führt auf vielen weiteren Seiten direkt zum passenden Abschnitt, zum Beispiel bei SMS, Fristen, Fortbildungen, Sono-Bausteinen und im Jahreskalender.
- Die Suche links im Menü versteht Alltagswörter: „kassieren“, „Posteingang“, „einstempeln“ oder „Urlaub beantragen“ führen direkt zur richtigen Seite, die Anleitung steht darunter.
- „Patient anlegen“, „Handynummer ändern“ und „Drucker hinzufügen“ sind jetzt über die Suche zu finden.
- Wer die Öffnungszeiten pflegen darf, findet in der Suche auch Schließungen, Praxisaushang, Bereitschaftsdienst und Vertretungspraxen.
- Die Suche zeigt zuerst, was im Titel genau passt: „Rechnung“ beginnt mit der Kasse und nicht mehr mit „Abrechnung“.
- Die Trefferliste heißt jetzt „Funktionen und Einstellungen“ und zeigt keine doppelten Zeilen mehr.
- Am Handy ist das grüne „+“ in der Kopfleiste immer zu sehen, zum Beispiel im Kalender und im Recall.
- Einrichtung → Sicherheit beginnt mit „Schutz prüfen“, und die Erklärungen dort sind besser zu lesen.
- Einrichtung → Arbeitsplätze: gleiche Knopfleiste auf allen Seiten, der Knopf heißt jetzt „PC einrichten“.
- Recall: Der Stift steht oben an der Karte, die Knöpfe darunter bleiben in einer Zeile.
- Öffnungszeiten: Umschalter und Pfeile zum Blättern bleiben zusammen.
- Einrichtung → Verbindungen zeigt auch beim Google-Unternehmensprofil, ob es eingerichtet ist oder noch etwas fehlt.
- Die Hilfe hat am Handy ein breites Suchfeld.
- Hausbesuche: Der Knopf heißt jetzt „In die Akte“.
- Anleitung und Meldungen nennen den richtigen Weg zum Einlesen: Auswertung → Übersicht → Einlesen.
- Anleitungen zu Telefon und Dokumente erklären „Wieder vorlegen“, die Anleitung zu Doku nennt die neuen Knöpfe.
- **Seitenleiste eingeklappt:** Der Arbeitsbereich wird auf allen Seiten um den frei gewordenen Platz breiter, auch auf großen Bildschirmen.
- Am Handy zeigt die Patientenleiste fällige Erinnerungen ungekürzt.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.7

- Anleitung und Suche kennen die Dokumente vom Patienten im Fragebogen; das Verarbeitungsverzeichnis nennt sie bei den Kategorien.
- **Virenschutz:** prüft auch Dokumente aus dem Fragebogen.
- **Virenschutz für E-Mail-Anhänge:** „Virenschutz einrichten“ installierte das Programm nicht, mit dem das Modul Dokumente prüft. Dort stand „eingerichtet“, obwohl Anhänge ungeprüft ankamen. Jetzt gehört es dazu.
- **Von Hand:** Steht unter Einrichtung → Sicherheit → Virenschutz „antwortet nicht“, dort auf „Neu einrichten“ klicken.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.6

- **Forum öffnen:** Unter Hilfe und auf der Karte „Freischaltung und Forum“ meldet ein Knopf jede angemeldete Person im Praxisherz Forum an. Beim ersten Mal meldet sie sich dort einmal mit E-Mail und Code an, danach geht es auf Wunsch ohne Code. Braucht Lizenzserver 0.1.2-beta.2.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.5

- **Zusatzinhalte je Bundesland:** Praxisherz lädt nur noch die HZV-Verträge des eigenen Bundeslands. Dafür schickt es dessen Kürzel an den Lizenzserver, sonst nichts Neues. Ändert sich das Bundesland, steht auf der Karte „Freischaltung und Forum“, dass neu geladen werden muss.
- „HZV bei anderem Arzt“ kennt die Verträge aus zwölf weiteren Ländern.
- Anleitungen zur Auswertung und zur Freischaltung ergänzt.
- Nur mit Tests geprüft, nicht auf der VM und nicht gegen den echten Lizenzserver.

## 0.22.4-beta.4

- Anleitung und Suche kennen den Vergleich KV und HZV und die neue Ordnung der Auswertung.
- „HZV bei anderem Arzt“ nimmt Verträge aus jedem Bundesland an, das die Basis kennt (bisher fest Bayern und Baden-Württemberg).
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.3

- Anleitung, Suche und Verarbeitungsverzeichnis kennen die neue Team-Ecke im QM.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.4-beta.2

- Anleitung und „Neu in dieser Version“: „Nein, danke“ bei den Zusatzwerten zur Blutabnahme steht oben und ist vorbelegt.

## 0.22.4-beta.1

- **Kalender in die Akte:** Unter Einrichtung → T2med gibt es jetzt auch den Kalender (Zugang je Modul und GDT-Gerät „Praxisherz Kalender“). Er gibt Anlass, Rezept- und AU-Wunsch eines Termins auf Klick an T2med; dafür das Gerät einmal in T2med importieren.
- Anleitung zum Kalender ergänzt: Angaben in die Akte, Sprachwahl schon auf der Übersicht der Homepage.
- Nur mit Tests geprüft, nicht mit einem echten T2med.

## 0.22.3

- Endversion, am Programm gleicher Stand wie 0.22.3-beta.7, neu ist die Anleitung zum Strichverlauf im Fragebogen (jetzt ab Werk an). Mit ihr erscheinen die Endversionen von Signatur, Fragebogen, Telefon und Dokumente.
- **Sicherheitsupdate:** Strengere Dateirechte bei den Diensten auf dem Server.
- **Schlüsselblatt:** Darauf steht auch der Schlüssel für die Stiftdaten im unterschriebenen PDF. Bitte bei Gelegenheit neu drucken (Einrichtung → Sicherung).
- **SMS-Gerät:** Die Seite Verbindungen zeigt wieder den Zustand des Handys oder USB-Sticks. Verbindungen nach außen verlangen ausdrücklich mindestens TLS 1.2.
- Nur mit Tests geprüft, nicht auf der VM. Einzelheiten stehen unter den Vorabversionen.

## 0.22.3-beta.7

- **Verbindungen nach außen:** T2med, E-Mail und Adresssuche verlangen ausdrücklich mindestens TLS 1.2. Bisher galt dafür die Vorgabe des Systems.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.3-beta.6

- **Sicherheitsupdate:** Strengere Dateirechte bei den Diensten auf dem Server.
- **SMS-Gerät:** Die Seite Verbindungen zeigt wieder den Zustand des Handys oder USB-Sticks und die SMS des Mobilfunkanbieters.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.3-beta.5

- Anleitung zum Strichverlauf im Fragebogen: „Daten prüfen“ am Tablet zeigt keinen Hinweis, er gehört in die Datenschutzinformation der Praxis.

## 0.22.3-beta.4

- Symbol in den Einstellungen: „Stiftdaten“ und „Strichverlauf“ stehen als eigenes Thema in der gemeinsamen Tabelle.

## 0.22.3-beta.3

- Anleitung zum Fragebogen: Der Strichverlauf der Unterschrift gilt auch für „Daten prüfen“ am Tablet (Fragebogen 0.1.2-beta.2).

## 0.22.3-beta.2

- `core_api` 27: Auch der Fragebogen bekommt den öffentlichen Schlüssel für die Stiftdaten (Fragebogen 0.1.2-beta.1).
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.3-beta.1

- **Schlüsselblatt:** Darauf steht jetzt auch der Schlüssel für die Stiftdaten, die das Modul Signatur verschlüsselt ins unterschriebene PDF legt (Signatur 0.1.2-beta.1). Ein älteres Blatt genügt als Reserve, denn der Schlüssel wird aus dem Passwort darauf berechnet. Er bleibt auf jedem neuen Blatt gleich, solange das Passwort der Sicherung gleich bleibt.
- `core_api` 26: öffentlicher Schlüssel für die Stiftdaten in `/var/lib/praxisherz/sicherung/stiftdaten.json`.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.2

- Endversion, gleicher Stand wie 0.22.2-beta.1. Mit ihr erscheinen die Endversionen von QM, Personal und Kalender.
- **Verzeichnis der Verarbeitungstätigkeiten** (Einrichtung → Übersichten → Verarbeitungen) mit eigenem Recht, das Sie vergeben.
- **QM:** Schwarzes Brett, Diskussionen, Gefährdungsbeurteilung, interne Fortbildung, Wissen, Wundbehandlung und T2med-Vorlagen. **Personal:** Ausbildungsweg und weitere Anträge.
- Nur mit Tests geprüft, nicht auf der VM. Einzelheiten stehen unter der Vorabversion.

## 0.22.2-beta.1

- **Verzeichnis der Verarbeitungstätigkeiten (Einrichtung → Übersichten → Verarbeitungen):** Praxisherz schlägt nach Art. 30 DSGVO vor, was Basis und installierte Module verarbeiten. Löschfristen und Empfänger kommen aus Ihren Einstellungen; ändern sie sich, steht der Eintrag wieder zur Prüfung an. Eigenes wie das Lohnbüro ergänzen Sie von Hand, dazu der Ausdruck. Die Vorschläge sind keine Rechtsberatung.
- Neues Recht „Verzeichnis der Verarbeitungstätigkeiten“, zum Beispiel für die QM-Beauftragte ohne Admin-Rechte; die Gruppe MFA hat es nicht von selbst.
- Lehnt ein Formular ab, weil jemand anderes inzwischen etwas geändert hat, überschreibt in den neuen Bereichen von QM und Personal auch ein zweiter Klick nichts.
- **Anleitungen und Suche** für die neuen Bereiche in QM und Personal.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.1

- Endversion, gleicher Stand wie 0.22.1-beta.11. Mit ihr erscheinen die Endversionen von Doku (neu), Kasse, Fragebogen, Kalender, Personal, Telefon, Signatur, Sono und Aufgaben.
- **Neues Modul Doku:** Gespräch aufnehmen oder diktieren, Entwurf der KI prüfen, in die Akte übertragen, Aufgaben an den Empfang geben.
- **Mitarbeiterkarte** ist nach dem Ausstempeln gesperrt, bis das Passwort wieder eingegeben ist.
- **Freischaltung und Forum:** Wie oft Sie Ihre Angaben neu bestätigen, legt der Hersteller fest, auch „nie“.
- **Akteneinträge über die T2med-API** gehen mit der passenden Eintragsart in die Akte. GDT bleibt unverändert.
- Agent 2.40.0. Einzelheiten stehen unter den Vorabversionen.

## 0.22.1-beta.11

- „Was ist neu“, Anleitung und Suche: Diktieren und „Danach zu tun“ in Doku (Doku 0.1.0-beta.5, Aufgaben 0.1.1-beta.1).

## 0.22.1-beta.10

- Anleitung und Suche: Wörterliste in Doku (Doku 0.1.0-beta.4).
- Einstellungen der Module: Symbole für „Aufnahme starten“ und „Wörterliste“.

## 0.22.1-beta.9

- Anleitung und Suche: Doku nimmt auf Wunsch gleich beim Aufruf aus T2med auf (Doku 0.1.0-beta.3).

## 0.22.1-beta.8

- „Was ist neu“ und Anleitung: Beratung und Blutabnahme in der Vorschau der Zusatzwerte (Kasse 2.3.5-beta.3, Fragebogen 0.1.1-beta.3).

## 0.22.1-beta.7

- „Was ist neu“ und Anleitung: Muster der Fragebögen nicht mehr doppelt, überzählige auf einmal löschen (Fragebogen 0.1.1-beta.2).

## 0.22.1-beta.6

- **Freischaltung und Forum:** Wie oft Sie Ihre Angaben neu bestätigen, legt jetzt der Hersteller fest, auch „nie“. Die Karte nennt den nächsten Termin oder „gilt unbegrenzt“. Ältere Fassungen verstehen die neue Antwort auch.

## 0.22.1-beta.5

- **Anleitung zum Kalender:** Jahresansicht und was Tag, Woche und Jahr mit anzeigen. Suche: „Jahr“ und „Anzeige“ des Kalenders.
- Symbol für den Bereich „Anzeige“ in den Einstellungen der Module.

## 0.22.1-beta.4

- **Akteneinträge über die T2med-API:** Anamnese, Befund, Therapie und Procedere gehen überall mit der eigenen Eintragsart von T2med in die Akte, ohne Kürzel und ohne Auswahl. Bisher schrieb die Basis Texte ohne eigenes Kürzel als Freitext „b“, was in T2med kein Befund wird. Neu für Module: `PraxisherzRueckweg::eintrag()` und `transaktion()` (`core_api` 25). GDT bleibt unverändert. Nur mit Tests geprüft, nicht an einem echten T2med.
- **Patient bleibt auch beim Wechsel zu Doku:** Doku gehört jetzt zu den Modulen, die den aus T2med geöffneten Patienten samt Zugang untereinander weitergeben (Kasse, Signatur, Sono, Fragebogen, Telefon). Dafür diese Module mit aktualisieren.
- **Anleitung zu Doku** an die neue Ansicht angepasst: Aufnahmen links, Patient oben, später zuordnen, Haken ausschalten.

## 0.22.1-beta.3

- **KI, Sprecher trennen am eigenen Rechner:** Läuft dort der Dienst WhisperX-ASR, bekommt Doku das Gespräch nach Sprechern getrennt. Einzustellen ist nichts Zusätzliches; andere Dienste arbeiten wie bisher.
- **Neue Anleitung „KI-Rechner für Doku mit 16 GB Grafikspeicher“:** Karte, Speicherbedarf und Aufbau Schritt für Schritt (Hilfe → Technik).
- Nur mit Tests geprüft, nicht mit dem echten Dienst und nicht auf einem Rechner mit Grafikkarte.

## 0.22.1-beta.2

- **Mitarbeiterkarte nach Feierabend gesperrt:** Nach dem Ausstempeln verlangt die Karte wieder das Passwort, für Praxisherz und für T2med. Vergisst es jemand, geschieht das zwei Stunden nach dem letzten Dienst im veröffentlichten Dienstplan, ohne Dienst an dem Tag nach zwei Stunden ohne Aktivität. Dann wird auch abgemeldet; wer noch arbeitet, erst nach zehn Minuten Ruhe. Geräte mit „Angemeldet bleiben“ bleiben angemeldet. Ab Werk an, auszuschalten unter Einrichtung → Sicherheit → Karten.
- **KI, Aufnahmen nach Sprechern getrennt:** Module können den Text einer Aufnahme je Sprecher getrennt verlangen (`core_api = "24"`). Kann der eingestellte Anbieter das nicht, kommt der Text wie bisher.
- **KI, Aufnahmen aus dem Browser:** Neben WAV gehen auch WebM, Ogg und MP4 mit dem richtigen Dateityp an den Anbieter.
- **Neues Modul Doku:** in der Suche, unter Einrichtung → T2med → Zugang je Modul und als Gerät „Gespräch dokumentieren“ unter Einrichtung → T2med → GDT. Anleitung: Hilfe → „Gespräch aufnehmen, prüfen und in die Akte bringen“.
- **KI, Reihenfolge am eigenen Rechner:** Gespräche aus Doku kommen immer vor Dokumenten, Telefon und allen anderen Modulen dran, unabhängig von der eingestellten Reihenfolge. Danach hält der Rechner kurz einen Platz für den Entwurf frei. Nur Anrufer, die gerade mit der KI sprechen, gehen vor. Was schon läuft, wird nicht abgebrochen. Bei externen Diensten gilt die eingestellte Reihenfolge.
- **Seitenleiste:** Auch mit allen Modulen erscheint auf niedrigen Bildschirmen (ab 620 Punkten Höhe) keine Bildlaufleiste mehr; dort sind Kopf, Zeilen und Fuß enger, die Symbole im Fuß stehen ohne Wort.
- **Agent 2.40.0:** Doku öffnet sich in einem eigenen Fenster, wenn Chrome, Edge oder Chromium der Standardbrowser ist; sonst wie bisher als Reiter. Er vergisst die Zugangsdaten für T2med auch, wenn die Karte beim Ausstempeln noch liegt. Ein schon geöffnetes T2med wird nicht abgemeldet.
- Nur mit Tests geprüft: nicht mit echtem Kartenleser, echtem T2med oder echtem KI-Anbieter, Doku nicht unter Windows oder macOS.

## 0.22.1-beta.1

- Hilfe „Telefon“: was zu tun ist, wenn die Leitung nicht angemeldet ist. Hilfe „Support“: Für das KI-Projekt gilt jetzt der Zweig „main“ mit den Endversionen.

## 0.22.0

- **Erste Endversion ohne „beta“:** Basis und alle Module, bis auf die Korrekturen unten gleicher Stand wie 0.22.0-beta.520. Auch Server im stabilen Kanal bekommen sie.
- Wer auf neue Funktionen früher zugreifen möchte, bleibt im Beta-Kanal (Einrichtung → Updates → Kanal). Dort kommen auch die Endversionen an.
- **Handy:** Die Frage „Arbeitsbeginn jetzt stempeln?“ liegt nicht mehr unter den Notfall-Knöpfen. Auch kurze Meldungen und „Rückgängig“-Leisten der Module enden davor.
- **Handy:** Die Warnung vor dem Abmelden bedeckt nicht mehr fast den ganzen Bildschirm.
- Endversionen aller Teile erscheinen jetzt mit einem gemeinsamen Lauf auf GitHub (`docs/RELEASE-ABLAUF.md`).

## 0.22.0-beta.520

- **Arbeitsplätze:** Das Paket für die PCs gibt es jetzt immer. Vorher fehlte es unter Einrichtung → Arbeitsplätze, solange kein Modul mit Aufruf aus T2med installiert war (Fragebogen, Kasse, Signatur, Sono, Telefon, Auswertung), obwohl der Knopf „Arbeitsplatz einrichten“ schon da war.
- Kommt später ein solches Modul dazu, holt der Agent den Aufruf von selbst; das Paket muss nicht noch einmal laufen.
- Nur mit Tests geprüft, nicht auf einem echten PC.

## 0.22.0-beta.519

- **T2med-API gesperrt:** FHIR mit Aufruf, Device Flow und das Lesen der Akte sind ausgegraut und auf dem Server gesperrt, bis T2med sie für Praxisherz freigegeben hat. Freigeschaltet wird mit einem Code des Herausgebers unter Einrichtung → T2med → FHIR-Verbindung.
- **Bestehende Server:** Auch wer FHIR schon nutzt, arbeitet nach dem Update nur noch über GDT. Zugangsdaten und die Wahl je Modul bleiben gespeichert und gelten nach dem Freischalten wieder.
- **GDT als Ersatz:** Module, die bisher nur FHIR hatten, arbeiten während der Sperre über GDT.
- **Von Hand:** Wer bisher FHIR nutzt, importiert die Gerätedateien aus Einrichtung → T2med → GDT einmal in T2med, sonst öffnet ein Klick in T2med kein Modul.
- **Startseite:** „T2med verbinden“ ist während der Sperre erst erledigt, wenn T2med ein Modul über GDT geöffnet hat.
- GDT und „Zahlen aus T2med“ sind nicht betroffen.
- Nur mit Tests geprüft, nicht an einem echten T2med.

## 0.22.0-beta.518

- **GDT:** Der Weg über GDT ist im Praxisbetrieb mit T2med unter Windows erprobt. Der Hinweis „Noch nicht mit T2med unter Windows geprüft“ unter Einrichtung → T2med ist deshalb entfernt.
- **Neue Vorgabe:** Module sprechen ab Werk nur über GDT mit T2med. „FHIR mit Aufruf“ und Device Flow schaltet die Praxis je Modul ein, wenn T2med die Schnittstelle freigegeben hat. Für die Auswertung bleibt beides aus.
- **Bestehende Server:** Was unter Einrichtung → T2med → Zugang je Modul gespeichert ist, bleibt. Wurde dort nie gespeichert, gilt nach dem Update GDT; wer FHIR nutzt, schaltet „FHIR mit Aufruf“ dort einmal ein.
- **Startseite:** „T2med verbinden“ ist auch dann erledigt, wenn T2med zum ersten Mal ein Modul über GDT geöffnet hat.
- **Anleitungen:** „Server einrichten“ und „Praxisherz und T2med“ beschreiben zuerst GDT, die FHIR-Schnittstelle als späteren Schritt.
- **README:** Alle Module sind im Praxisalltag erprobt.
- Die neue Vorgabe ist nur mit Tests geprüft, nicht auf einem frisch installierten Server.

## 0.22.0-beta.517

- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten. Klone von vorher bitte nicht mehr verwenden.
- **Agent auf dem T2med-Server (2.39.0):** zwei Schalter unter „Details“ → „Von selbst einspielen …“, beide ab Werk aus: Updates des Agents ohne Bestätigung und neue Zuordnungsdatei automatisch. Umschalten kann nur ein Administrator an diesem Rechner, mit Sicherheitshinweis. Praxisherz zeigt den Stand nur an. Diese Fassung bestätigen Sie dort noch einmal von Hand.
- **Zusatzinhalte:** Auch die Regeln und Wegezonen der KV Bayern für Hausbesuche kommen jetzt nach der Freischaltung. Was die bisherige Basis mitbrachte, hebt das Update auf.
- **Sicherheitslücke melden:** neuer Abschnitt unter Einrichtung → Sicherheit, dazu `SECURITY.md`.
- Start-ISO und fertige VM fragen nicht mehr nach einem Lizenzschlüssel und laden bei Bedarf direkt von GitHub.
- Einrichtung → Server nennt für den Installer einen Befehl, der überall gilt: `sudo bash /opt/praxisherz/core/current/installer/install.sh`.
- Umstellungen aus früheren Vorabversionen sind entfernt. Sicherungen lassen sich ab Basis 0.22.0-beta.516 zurückspielen.
- Die Pakete des Agents enthalten die Lizenztexte von Go und purego.
- Nur mit Tests geprüft: nicht auf der VM, nicht unter Windows oder macOS, Start-ISO und fertige VM nicht neu gestartet.
