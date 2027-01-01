# Auswertung – Release-Notizen

## 0.1.1-beta.4

- **Löschfristen:** Wie lange Quartale bleiben, steht jetzt unter Einrichtung → Übersichten → Löschfristen. Die Frist der Patientenangaben zur Vorsorge ist dort neu einstellbar. Bisher Eingestelltes gilt weiter.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1-beta.3

- „Bisher abgerechnet“ zeigt das laufende Quartal auch in schmalen Fenstern ganz.
- Der leere Reiter „Erledigt“ sagt nicht mehr „Alles angesehen“ und führt zurück zu den offenen Patienten.
- „Abrechnung prüfen“ fragt neutral: „Nicht eingetragen oder andere Ziffer?“
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1-beta.2

- **Regeln für alle KVen:** Neu dabei sind Pakete für Hausärzte in allen übrigen Bundesländern. Sie fragen nach Impfungen und, wo die KV sie öffentlich nennt, nach der Wegepauschale zum Besuch und nach den Kennzeichen für reine Videoquartale (88220) und das Quartal nach der Versorgungspauschale (88230). Für elf KVen sind die Beträge der Impfungen hinterlegt.
- **Nordrhein-Westfalen:** Unter Einstellungen → „Regelpakete“ wählt ein Admin Nordrhein oder Westfalen-Lippe.
- **HZV-Verträge für zwölf weitere Länder** kommen als Zusatzinhalte: Berlin, Brandenburg, Bremen, Hamburg, Hessen, Niedersachsen, Nordrhein-Westfalen, Rheinland-Pfalz, Saarland, Sachsen, Schleswig-Holstein und Thüringen. Noch keine gibt es für Sachsen-Anhalt und Mecklenburg-Vorpommern.
- Die Verträge dieser Länder heißen genau wie in T2med, zum Beispiel `EK_BLN_HZV`, und werden daran erkannt. Mit den neuen Zusatzinhalten erkennt Praxisherz auch `AWH_01` als Hausarztvertrag der AOK Baden-Württemberg.
- **Baden-Württemberg:** Die Frage nach dem Buchstaben beim Heimbesuch (01410P) erschien nie. Jetzt kommt sie, wenn weder P noch H an der Ziffer steht.
- Noch nicht dabei: Zuschläge, Prüfschwellen, Fristen und DMP-Beträge der neuen KVen. Impfbeträge fehlen für Berlin, Mecklenburg-Vorpommern, Rheinland-Pfalz und das Saarland. Für Berlin, Brandenburg, Hamburg, Niedersachsen, Nordrhein, Westfalen-Lippe und Sachsen sind die Regeln der KV bis zum 4. Quartal 2026 geprüft; ab 2027 ruhen sie, bis neue Listen gelesen sind.
- Aus den veröffentlichten Listen und Verträgen gebaut und mit Tests geprüft, nicht an echten Abrechnungen dieser Länder und nicht auf der VM.

## 0.1.1-beta.1

- **KV und HZV im Vergleich:** Bei Patienten ohne HZV steht jetzt, was dieselben Leistungen über die KV und je HZV-Vertrag bringen, mit jedem Posten. In der Liste „HZV möglich“ steht der Unterschied in jeder Zeile und lässt sich sortieren. Es ist eine Schätzung; die Teilnahme ist freiwillig. Dafür braucht es das Recht auf Beträge und die geladenen Zusatzinhalte.
- **Übersichtlicher:** Die Auswertung hat oben nur noch „Patienten“, „DMP“, „Übersicht“ und „Einstellungen“. Die Übersicht hat auf jeder Seite dieselben fünf Reiter: Überblick, Umsatz, Zuschläge, Ziffern, Grenzen. Bei den Patienten sind es drei: Prüfen, Listen, Nachmelden. „Ziffern suchen“ und „Je Regel“ stehen unter „Listen“, „Veränderungen“ und „Praxis und Patienten“ unter „Überblick“. Alte Lesezeichen gehen weiter.
- **Weitere Bundesländer:** Das Programm nimmt HZV-Verträge jedes Landes an, sobald ihr Paket geladen ist. Pakete gibt es weiter nur für Bayern und Baden-Württemberg.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.22. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.22

- Die erfundene Praxis auf allen Bildern der Auswertung ist kleiner (etwa 730 statt 1.045 Fälle), die Beträge wirken damit nicht mehr übertrieben. Alle Bilder der Auswertung sind neu aufgenommen.
- Im Programm ändert sich nichts.

## 0.1.0-beta.21

- Zwei neue Bilder in der Beschreibung: die Vorhaltepauschale mit ihren zehn Voraussetzungen und dem Sicherstellungszuschlag sowie die Übersicht der Zuschläge („Dazu kommt voraussichtlich“). Oben rechts steht jeweils der Hinweis, dass alle Zahlen erfunden sind.
- Das erfundene Beispiel-Regelpaket der KV Bayern hat dafür einen erfundenen Sicherstellungszuschlag 97009 mit vier Bereichen. Im Programm ändert sich nichts.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.20

- Verwaltungskosten der Hausarztverträge in Baden-Württemberg kommen mit den Zusatzinhalten.
- Umstellungen aus sehr alten Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
