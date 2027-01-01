# Release-Notizen Dokumente

## 0.1.2-beta.2

- **Abruf von KIM und E-Mail:** Eine Nachricht wird im Postfach nur noch gelöscht, wenn sie vollständig im Posteingang liegt. Hat sie weitere Anhänge (Word, TIFF, XML, Signaturdatei), bleibt sie liegen, und das Dokument nennt den Grund.
- Fehlermeldungen des KIM-Clientmoduls, nicht entschlüsselte und nicht abrufbare Nachrichten werden gemeldet statt übergangen.
- KIM-Dokumente mit ungültiger Signatur tragen eine deutliche Warnung.
- Der Text einer E-Mail oder KIM-Nachricht steht jetzt am Dokument.
- Kommt ein Dokument noch einmal, das im Papierkorb liegt, wird es zurückgeholt.
- Abruf und Senden über dasselbe KIM-Konto stören sich nicht mehr. Eine einzelne fehlerhafte Nachricht hält die übrigen nicht mehr auf, auch nicht im Spamordner.
- E-Mails von Messgeräten mit Anhängen, die QM nicht liest, bleiben im Postfach.
- Nachrichten, die vor diesem Update abgerufen wurden und noch im Postfach liegen, löscht Praxisherz dort nicht mehr nachträglich.
- Dadurch kann das KIM-Postfach langsamer leer werden als bisher. Was liegen bleibt, holt die Praxissoftware ab oder jemand von Hand.
- **Löschfristen:** Alle einstellbaren Fristen stehen jetzt unter Einrichtung → Übersichten → Löschfristen, mit Platzbedarf. Früher im Modul Eingestelltes gilt weiter.
- Der Abruf wurde nur an einem nachgestellten Postfach geprüft, nicht an einem echten KIM-Clientmodul.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2-beta.1

- Alle E-Mail-Ordner sind sofort zu sehen, auch am Handy; die Reihe bricht um.
- „Später wieder zeigen“ heißt jetzt „Wieder vorlegen“, wie im Telefon.
- Je Dokument gibt es einen grünen Hauptknopf; beim Fotografieren steht dabei, warum „Fertig“ noch grau ist.
- „Von mir vergeben“ nennt Patienten als „Nachname, Vorname“.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.1: Der E-Mail-Abruf verlangt ausdrücklich mindestens TLS 1.2.

## 0.1.1-beta.1

- Der E-Mail-Abruf verlangt ausdrücklich mindestens TLS 1.2. Bisher galt dafür die Vorgabe des Systems.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.96. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.96

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.95

- Beispiele für die Benennung sind durchgehend erfunden, auch in der Anweisung an die KI. Eigene Anweisungen und Kürzel bleiben unverändert.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
