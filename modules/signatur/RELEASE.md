# Release-Notizen Signatur

## 0.1.3-beta.2

- **Löschfristen** für Vorgänge und abgelaufene Einwilligungen sind unter Einrichtung → Übersichten → Löschfristen einstellbar. Lesbare Stiftdaten abgeschlossener Vorgänge werden weiterhin spätestens nach 30 Tagen gelöscht.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.1

- Namen stehen in den Listen als „Nachname, Vorname“, wenn die Patientennummer bekannt ist.
- Die Vorgangsliste passt auch auf mittelgroße Bildschirme, die Einstellungen laufen am Tablet nicht mehr über den Rand.
- Die Ansicht eines offenen Dokuments hat die gewohnte Knopfleiste; der Knopf zum Ablegen heißt „In die Akte“.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2

- Endversion, gleicher Stand wie 0.1.2-beta.2.
- **Stiftdaten bleiben erhalten:** Die biometrischen Daten der Unterschrift liegen verschlüsselt im unterschriebenen PDF, statt nach 30 Tagen gelöscht zu werden. Abschalten: Einstellungen → Stiftdaten im PDF.
- **Von Hand:** Rechtsgrundlage und Patienteninformation für die biometrischen Daten mit der Datenschutzberatung klären, sonst abschalten. Das Schlüsselblatt bei Gelegenheit neu drucken (Einrichtung → Sicherung).
- Nur mit Tests geprüft, nicht mit echtem Pad und nicht, ob T2med den Anhang im PDF behält.

## 0.1.2-beta.2

- **Stiftdaten im PDF:** Das Werkzeug zum Öffnen liest auch PDFs des Fragebogens mit Strichverlauf und zeichnet die Unterschrift daraus nach.

## 0.1.2-beta.1

- **Stiftdaten bleiben erhalten:** Die biometrischen Daten der Unterschrift liegen ab jetzt verschlüsselt im unterschriebenen PDF. Bisher wurden sie nach 30 Tagen gelöscht. Auf dem Server gibt es sie danach nicht mehr lesbar. Abschalten: Einstellungen → Stiftdaten im PDF.
- Der Schlüssel zum Öffnen steht auf dem Schlüsselblatt der Sicherung. An derselben Stelle lässt sich ein PDF prüfen und öffnen; PDF und Schlüssel bleiben im Browser.
- **Berichtigt:** Im PDF stand, die biometrischen Daten seien „in der Praxis gespeichert“, obwohl sie nach 30 Tagen gelöscht wurden. Ohne Einbetten steht dort jetzt „vorübergehend“.
- **Von Hand:** Rechtsgrundlage und Patienteninformation für die biometrischen Daten mit der Datenschutzberatung klären, sonst abschalten. Das Schlüsselblatt bei Gelegenheit neu drucken (Einrichtung → Sicherung).
- Braucht Basis 0.22.3-beta.1 und eine eingerichtete Datensicherung. Nur mit Tests geprüft, nicht mit echtem Pad und nicht, ob T2med den Anhang im PDF behält.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.1. Neu seit der letzten Endversion: Beim Wechsel zu Doku bleibt der Patient erhalten, in beide Richtungen.

## 0.1.1-beta.1

- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.122. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.122

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.121

- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
