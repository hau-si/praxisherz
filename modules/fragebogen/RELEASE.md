# Release-Notizen Fragebogen (Modul `fragebogen`)

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.3. Neu seit der letzten Endversion: „Muster neu hinzufügen“ legt nichts mehr doppelt an, „Neue Muster löschen“ räumt überzählige weg. Bei der Blutabnahme steht genau, was berechnet wird.

## 0.1.1-beta.3

- **Blutabnahme:** Berechnet die Praxis nur die Beratung oder nur die Blutabnahme, nennt der Fragebogen genau das statt immer beides. Braucht Kasse ab 2.3.5-beta.3; sonst bleibt der bisherige Satz.

## 0.1.1-beta.2

- **„Muster neu hinzufügen“ legt nichts mehr doppelt an:** Es kommen nur Muster dazu, die es mit diesem Inhalt noch nicht gibt. Ein älteres, unbenutztes „neues Muster“ wird durch die neue Fassung ersetzt.
- **Neuer Knopf „Neue Muster löschen“** unter Vorlagen → Fragebögen: entfernt alle hinzugefügten Muster auf einmal, die ausgeschaltet, nie geändert, nie verschickt und nirgends hinterlegt sind. Er erscheint nur, wenn es solche gibt.

## 0.1.1-beta.1

- **Anamnese und Befund über die T2med-API** nutzen jetzt die gemeinsame Stelle der Basis; am Eintrag ändert sich nichts. Braucht `core_api` 25.
- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.129. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.129

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.128

- **DMP-Bögen KHK, Diabetes Typ 2 und COPD:** neue Frage „Belastet Sie Ihre Erkrankung seelisch?“ (Ja, oft / Manchmal / Nein). Schon angelegte Bögen bleiben, wie sie sind.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
