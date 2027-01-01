# Modul „Kasse“ (sumup) – Release-Notizen

## 2.3.6-beta.3

- **Löschfristen** für Rechnungen im Eingang, nicht erkannte Rechnungen, Aufrufe ohne Zahlung, Zusatzwerte und Verträge sind unter Einrichtung → Übersichten → Löschfristen einstellbar. Ohne Ihr Zutun bleibt alles wie bisher.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 2.3.6-beta.2

- Vorgänge: Mehrere Rechnungen auf einmal abhaken oder Haken entfernen meldet jetzt, was geändert wurde, und lässt sich rückgängig machen.
- Vorgänge: Findet die Suche am gewählten Tag nichts, steht das da, mit einem Knopf für den größeren Zeitraum.
- Startseite: „Verschicken“ heißt überall gleich; ohne Auswahl steht dort „Rechnungen ankreuzen“ statt eines grauen Knopfs.
- IGeL: Neue Leistung über das grüne „+“ oben, ab zehn Leistungen mit Suche.
- Einrichtung: übersichtlicher, ein Schild steht nur noch bei Schritten an einem anderen Platz.
- Nur mit Tests geprüft, nicht auf der VM.

## 2.3.6-beta.1

- **Zusatzwerte zur Blutabnahme:** Die Vorschau zeigt „Nein, danke“ wie im Fragebogen ganz oben und schon gewählt.
- Der Patient sieht bei jedem Paket alle enthaltenen Werte, meist abgekürzt. Sie kommen aus der Auswahl unter „Werte“ und stimmen auch, wenn Sie ein Paket ändern.

## 2.3.5

- Endversion, gleicher Stand wie 2.3.5-beta.3. Neu seit der letzten Endversion: Zusatzwerte zur Blutabnahme zeigen in der Vorschau auch, was für Beratung und Blutabnahme dazukommt. Beim Wechsel zu Doku bleibt der Patient erhalten.

## 2.3.5-beta.3

- **Zusatzwerte zur Blutabnahme, Vorschau:** Unter „So sieht es der Patient“ steht jetzt auch, was für Beratung und Blutabnahme dazukommt. Daneben stehen die Ziffern wie im Vertrag am Pad.
- Der Fragebogen erfährt, ob der Betrag für die Beratung, die Blutabnahme oder beides steht.

## 2.3.5-beta.2

- Eine Prüfung im Selbsttest schlug selten zufällig an. Am Programm ist nichts geändert.

## 2.3.5-beta.1

- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 2.3.4

- Erste Endversion ohne „beta“, gleicher Stand wie 2.3.4-beta.178. Auch Server im stabilen Kanal bekommen sie.

## 2.3.4-beta.178

- Sind FHIR und Device Flow für die Kasse abgewählt oder gesperrt, bleiben die gespeicherten Einstellungen gültig, auch ohne GDT. Vorher konnte die Kasse dann in den Testmodus fallen.

## 2.3.4-beta.177

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 2.3.4-beta.176

- Datenbankschema neu geschrieben und erklärt; am Aufbau ändert sich nichts.
- Anleitung für T2med gekürzt, veraltete Bilder entfernt.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
