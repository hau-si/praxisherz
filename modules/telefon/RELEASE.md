# Release-Notizen Telefon

## 0.1.3-beta.4

- **Ein Knopf „Antworten“** an jedem Anliegen statt „SMS schreiben“ und „Per KIM antworten“. Er öffnet ein Schreibfeld rechts neben dem Anliegen mit den Wegen KIM, SMS und E-Mail. Der übliche Weg ist vorgewählt, beim Wechsel bleibt der Text stehen.
- Der Standardweg aus dem Verzeichnis gilt auch hier. Steht dort „Anruf“, ist „Zurückrufen“ der hervorgehobene Knopf.
- **KIM auch zu Anrufen und E-Mails** von Praxen, Heimen und Kliniken, deren KIM-Adresse im Verzeichnis steht. Patienten bekommen nie KIM.
- **PDFs anhängen** an KIM-Nachrichten. Bis zum Senden liegen sie verschlüsselt auf dem Server, höchstens einen Tag.
- Auf eine E-Mail geht die Antwort auch per SMS, aber nur an die Handynummer, die beim zugeordneten Patienten steht.
- Fehlt die KIM-Adresse, führt „KIM-Adresse suchen“ ins KIM-Verzeichnis. Unbekannte Anrufer lassen sich dort mit „Als Kontakt anlegen“ übernehmen.
- Braucht die Basis mit Schnittstelle 31; PDFs und KIM zu anderen Anliegen gehen erst mit der Fassung von Dokumente, die das meldet.
- Nur mit Tests und einem nachgestellten Modul Dokumente geprüft, nicht an einem echten KIM-Clientmodul und nicht auf der VM.

## 0.1.3-beta.3

- **KIM-Nachrichten nur mit Text** kommen als Anliegen an, mit der Marke „KIM“ und dem Absender. Der Absender gilt nie als Patient; Spamfilter und KI fassen sie nicht an.
- **Per KIM antworten** am Anliegen, mit „Rückgängig“. Geht eine Antwort nicht hinaus, kommt zurück oder bleibt der Ausgang unklar, liegt das Anliegen wieder unter „Neu“. Gesendet wird nie von selbst ein zweites Mal.
- Dafür muss beim KIM-Postfach das Senden eingerichtet sein (Einrichtung → Verbindungen → KIM).
- Braucht Dokumente ab 0.1.2-beta.3.
- Nur mit Tests und nachgebauten KIM-Servern geprüft, nicht an einem echten KIM-Clientmodul, nicht mit T2med und nicht auf der VM.

## 0.1.3-beta.2

- **Löschfristen** für erledigte Anliegen, Papierkorb, Aufnahmen, Wahlprotokoll, Statistik und kurzen Verlauf stellen Sie jetzt unter Einrichtung → Übersichten → Löschfristen ein, fast alle auch „unbegrenzt“, mit Platzbedarf. Ohne Ihr Zutun bleiben die bisherigen Fristen.
- Die Listen „Erledigt“ und „Papierkorb“ zeigen die letzten 1.000 Anliegen.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.1

- Die Liste der Anliegen nennt Patienten wie die Patientenkarte: „Nachname, Vorname“. Die Suche findet beide Reihenfolgen.
- Sind Anliegen über die Filterblasen ausgeblendet, steht darunter, wie viele es sind. „Alle zeigen“ holt sie zurück.
- Beim Aufschreiben eines Anliegens sind Patientenvorschläge helle Blasen; grün ist nur noch „Speichern“.
- Bei Rückfragen an den Arzt ist je Person nur noch ein Knopf grün, Aufklappzeilen haben überall denselben Pfeil.
- Rufgruppen und Sprachmenü passen am Tablet hochkant ganz auf den Bildschirm.
- Am Handy stehen die Angaben zu Telefonen und Leitungen vollständig da.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2

- Endversion, gleicher Stand wie 0.1.2-beta.2.
- **Sicherheitsupdate:** Strengere Prüfung bei der Suche im Telefonbuch der Tischtelefone.
- Patienten findet diese Suche nur an Telefonen, die gerade an der Anlage angemeldet sind, und höchstens 400-mal am Tag je Telefon.
- Nur mit Tests geprüft, nicht an einem echten Telefon.

## 0.1.2-beta.2

- **Ablauf in den Einstellungen:** Der Baustein „Akuttermin buchen“ zeigt wieder seinen Namen statt „<“.

## 0.1.2-beta.1

- **Sicherheitsupdate:** Strengere Prüfung bei der Suche im Telefonbuch der Tischtelefone.
- Patienten findet diese Suche nur an Telefonen, die gerade an der Anlage angemeldet sind, und höchstens 400-mal am Tag je Telefon. Telefone der Praxis und feste Einträge findet sie wie bisher.
- Sprachausgabe Kokoro: Paket certifi erneuert. Die unbenutzte Paketliste im Ordner von Kienzlefon ist weggefallen.
- Nur mit Tests geprüft, nicht an einem echten Telefon.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.2. Neu seit der letzten Endversion: Die Leitung meldet sich nach einer Störung von selbst wieder an, dazu der Knopf „Neu verbinden“. Die Therapie aus Hausbesuchen wird in T2med ein Eintrag „Therapie“ (nur über die T2med-API).

## 0.1.1-beta.2

- **Hausbesuche über die T2med-API:** Die Therapie wird in T2med ein Eintrag „Therapie“, bisher „Procedere“, und lange Texte werden nicht mehr nach 300 Zeichen geteilt. Braucht `core_api` 25.
- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 0.1.1-beta.1

- **Leitung meldet sich nach einer Störung von selbst wieder an.** Bisher gab die Anlage nach zehn Fehlversuchen (rund zehn Minuten ohne Internet) auf, bei einer Ablehnung durch den Anbieter sofort,
  und blieb bis zum Neustart abgemeldet. Jetzt versucht sie es ohne Ende weiter: etwa jede Minute, nach einer Ablehnung alle fünf Minuten.
- **Neue Internetadresse:** Die Anmeldung wird alle zwei statt fünf Minuten erneuert (Vorgabe, je Leitung einstellbar). Ein DynDNS-Name als öffentliche Adresse wird jede Minute neu aufgelöst.
- **Knopf „Neu verbinden“** an jeder Leitung: unter „Zustand der Anlage“ und unter Einstellungen → Leitungen.
- Verschlüsselte Leitung (1&1 mit TLS): Hängt sie an der alten Verbindung, startet die Anlage nach drei Minuten neu, wenn niemand telefoniert, höchstens alle 30 Minuten.
- Startseite und Leitungen nennen den Grund: Anbieter antwortet nicht, lehnt ab oder meldet einen Fehler.
- Geprüft mit echtem Asterisk 20 und nachgestelltem Anbieter ohne Verschlüsselung. Nicht geprüft an einer echten Leitung; der Neustart der verschlüsselten Leitung nur mit nachgestellten Antworten.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.231. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.231

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.230

- Wählen vom PC aus lässt nur noch das Telefon dieses PCs klingeln. Nennt ein Aufruf einen anderen Rechner, öffnet sich stattdessen das Wählfeld.
- Nicht benötigte Unterlagen von Kienzlefon liegen nicht mehr bei; Urheber- und Lizenzhinweise bleiben.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
