# Release-Notizen Sono (Modul `sono`)

## 0.1.2-beta.2

- **Löschfristen:** Wie lange Bilder, zurückgeholte Bilder und nicht lesbare Dateien auf dem Server bleiben, steht jetzt unter Einrichtung → Übersichten → Löschfristen, mit belegtem Platz.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2-beta.1

- Bei den Bausteinen bleibt „Speichern“ immer sichtbar, auch auf langen Seiten.
- Das Feld Patientennummer bei einer neuen Untersuchung ist richtig beschriftet, auch für Vorleseprogramme.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.1. Neu seit der letzten Endversion: Beim Wechsel zu Doku bleibt der Patient erhalten. Einträge über die T2med-API nutzen die gemeinsame Stelle der Basis.

## 0.1.1-beta.1

- **Anamnese und Procedere über die T2med-API** nutzen jetzt die gemeinsame Stelle der Basis; am Eintrag ändert sich nichts. Braucht `core_api` 25.
- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.71. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.71

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.70

- Bilder, die aus einer Übernahme in eine neue Untersuchung kopiert wurden, bleiben beim Auslagern auf dem Server, weil sie nie im Netzwerkordner lagen.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
