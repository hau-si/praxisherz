# Auswertung – Release-Notizen

## 0.1.0-beta.4

- **Behoben:** Sehr alte Einträge (vor 2000) ließen die ganze Lieferung „Hinweise je Patient“ scheitern („Die Lieferung war nicht lesbar“). Sie werden jetzt übergangen.
- Passt bei einzelnen Patienten eine Angabe nicht, bleiben nur diese weg; die Seite „Patienten“ nennt die Zahl.
- Wird eine Lieferung trotzdem abgelehnt, steht auf der Seite, an welcher Stelle, ohne Angaben zu Patienten.
- Nur mit erfundenen Daten geprüft, nicht mit einer echten Sicherung.

## 0.1.0-beta.3

- Anleitung „Einmal am T2med-Server einrichten“ mit dem neuen Weg: Zuordnung laden, am T2med-Server zustimmen, „Jetzt lesen“.
- Meldungen nennen den Ordner der Sicherungen und wo ein Admin ihn ändert.
- **Behoben:** Kennnummern ohne Betrag (z. B. 88192, 32004) lösen kein „Beträge unvollständig“ mehr aus.
- **Fallwert KV** aus der T2med-Sicherung zählt die KV-Fälle der HZV-Patienten nicht mehr mit. Dort stehen fast nur Kennnummern, der Fallwert sah dadurch viel zu klein aus.
- **Behoben:** Kamen keine Hinweise je Patient, blieb die Seite „Patienten“ stumm. Jetzt steht dort, ob gerade gelesen wird oder woran es liegt.
- Den neuen Weg gibt es mit der Basis ab 0.22.0-beta.498.

## 0.1.0-beta.2

Alles, was Daten aus T2med liest, ist ab Werk aus. **Braucht die Basis ab 0.22.0-beta.497:** zuerst die Basis aktualisieren.

**Übersicht und Vergleich**

- **Neue Übersicht:** vier Kacheln mit Wert der Fachgruppe, Verlauf über acht Quartale, gestrichelt das Jahr davor. Dazu EBM, HZV und GOÄ mit kleinen Verläufen, Excel und PDF.
- **Vergleich mit der Fachgruppe:** Anzahl je 100 Fälle, Leistungsgruppen, Altersgruppen. Die beiden PDFs der Prüfungsstelle Ärzte Bayern (HW0021, HW0024) ziehen Sie unter „Einlesen“ hinein; übernommen werden nur Zahlen. Fehlen sie, stehen dort Bundeswerte mit der Marke „Bund“.
- **Rot und Gelb** nach der bayerischen Prüfungsvereinbarung, im laufenden Quartal mit „noch x bis Gelb, noch y bis Rot“. Ohne Farbe heißt „keine der bekannten Schwellen erreicht“, nicht „sicher“.
- **Grenzen einzeln:** Gespräche, Psychosomatik, Video und Prüfzeit, je mit Verlauf und Fundstelle.
- **Eigene Rechte** für Geldbeträge und für Zahlen je Arzt. Wer die Statistik schon sehen durfte, behält beides, bis ein Admin unter Benutzer und Gruppen entscheidet.

**Zahlen aus T2med**

- Der Praxisherz-Agent auf dem T2med-Server liest nachts die fertige Datensicherung und schickt nur, was eingeschaltet ist: Summen, Patientenverzeichnis, Hinweise je Patient, Rechnungen. An T2med ändert er nichts.
- **Hinweise je Patient:** Bei wem fehlt etwas, was wird gestrichen, was wäre möglich? Fragen in einer Zeile, Grund und Quelle zum Aufklappen. „Je Regel“ zeigt jede Frage einmal, dazu Ziffern, die Sie noch nie abgerechnet haben.
- **Suchen und Listen:** Chroniker (mit Drucken und CSV), HZV möglich, Palliativ, Geriatrie, offene Impfungen, je Voraussetzung der Vorhaltepauschale. „Ohne Termin“ zeigt, wer noch keinen nächsten Termin hat.
- **Übergeben:** Patienten anhaken und in den Recall oder auf die Anrufliste setzen. Verstorbene und „nicht mehr bei uns“ fehlen bei Potenzialen und Listen; ein Satz nennt die Zahl. Erbrachtes und Summen bleiben vollständig.
- **Prüfzeit je Tag** als Kalender und Alter der Patienten, Gruppen unter fünf verborgen.
- **Fenster „Offene Ziffern“:** Ein Klick in T2med zeigt am selben PC, was heute anzusprechen ist, ohne Browser.
- **Rechnungen:** Summen je Quartal (gestellt, bezahlt, offen).

**Regelpakete**

- Regeln, Beträge und Quellen liegen getrennt nach Bund, KV und HZV-Vertrag. Eine Ziffer gilt nur mit ihrem Vertrag; fehlt etwas, springt kein anderer Vertrag ein.
- Das Bundesland kommt aus Praxis → Öffnungszeiten. Mitgeliefert sind Hausarzt (Bund), die KV Bayern und sechs bayerische HZV-Verträge. In anderen Ländern arbeiten nur die Bundesregeln: Zuschläge, Warnfarben und HZV-Hinweise fehlen, die Einstellungen fragen nur, was dort wirkt.
- **Einstellungen → Regelpakete:** HZV-Verträge einzeln wählbar, mit Stand und Quelle. Ändert sich das Bundesland, fragt Praxisherz erst nach.
- Ein fehlerhaftes Paket wird mit Grund angezeigt und nicht benutzt, alles andere läuft weiter.
- **0001A bis 0001F der AOK Bayern** sind laut Anlage 3 Palliativziffern und stehen jetzt dort.
- Behoben: Der Bundeswert der Gesundheitsuntersuchung 01732 ist 4,7 statt 4,8 je 100 Fälle.
- Auf jeder Seite, jedem Ausdruck und jeder Datei steht: „Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.“

Das Modul braucht zusätzlich das Paket poppler-utils. **Nicht geprüft:** echtes T2med, echte PDFs der Prüfungsstelle, VM, Windows, Mac. Regeln, Beträge und Zuordnung der Ziffern sind nicht fachlich bestätigt.

## 0.1.0-beta.1

- **Neues Modul:** liest die Statistiken EBM-Ziffern, HZV und GOÄ-Ziffern aus T2med ein und vergleicht das Quartal mit dem Vorjahr.
- **Überblick** mit „Das sollten Sie ansehen“ und „Das läuft gut“, Vergleich je Arzt, „Geprüft, ist in Ordnung“ und „Aufgabe daraus machen“.
- **Ziffern** als Tabelle mit Suche, Filtern und Verlauf, auch nach Leistungen zusammengefasst.
- **Zuschläge:** „Dazu kommt voraussichtlich“ für EBM und HZV mit Rechenweg, Quelle und Gesamtschätzung; fehlende Angaben werden erfragt, nie geraten.
- **Vorhaltepauschale: 10 Voraussetzungen** und die Bereiche der 97009 als Karte, auch auf der Startseite.
- **Regelstände** als Dateien mit Gültigkeit und Quellen: KV Bayern für das 4. Quartal 2026 und das 1. Quartal 2027, HZV Bayern für beide. Ohne geprüften Stand eine deutliche Warnung. Beträge lassen sich ändern.
- Vorbereitet für Hausarzt und HZV in Bayern, beides einstellbar.
- Gespeichert werden nur Summen, keine Patientendaten und nicht die Datei.
- **Nicht geprüft:** nicht auf der VM, nur mit erfundenen Dateien, die Zuordnung der Ziffern zu Leistungen und Verträgen nicht fachlich bestätigt. Zuschläge nicht mit einem echten Honorarbescheid verglichen; mehrere Beträge für 2027 sind noch nicht veröffentlicht und als Näherung gekennzeichnet.
