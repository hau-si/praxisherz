# Auswertung – Release-Notizen

## 0.1.0-beta.5

**Braucht die Basis ab 0.22.0-beta.499.** Alle Beträge sind geschätzt, nicht der Honorarbescheid. Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.

- **Umsatz und Fallwerte mit Zuschlägen:** Praxisherz rechnet dazu, was KV und HÄVG selbst zusetzen, zum Beispiel Vorhaltepauschale, Sicherstellungszuschlag und die Pauschalen der HZV. Klein darunter steht weiter die Zahl aus T2med; „Was Praxisherz dazurechnet“ zeigt jeden Posten mit Rechenweg und Quelle. Verwaltungskosten stehen nur unter „Zuschläge“.
- **Grundpauschale der HZV (0000):** zählt je Patient und Quartal einmal, auch wenn T2med 0 € nennt. Die Zahl der Patienten kommt aus der T2med-Sicherung oder von Hand.
- **Geprüfte Regeln von Praxisherz gehen vor T2med.** Nennt T2med einen anderen Betrag, zählt der geprüfte; beide stehen unter „Anders als T2med“ nebeneinander. Gespeichert bleibt, was T2med nennt.
- **Fehlende Beträge werden ergänzt,** wo ein veröffentlichter Preis bekannt ist: Ziffern der BKK Bayern, 86 Impfziffern der BAHN-BKK, Wegepauschalen der KV Bayern. Impfungen in der HZV der BKK zählen wie bei der KV, so steht es im Vertrag. Was dann noch fehlt, tragen Sie ein unter Einstellungen → „Eigene Beträge je Ziffer“ ein.
- **An einem Honorarbescheid geprüft (KVB, 4. Quartal 2025):** Preise für Impfungen, COVID-19-Impfung und Wegepauschalen sind für dieses Quartal belegt. Neu gerechnet wird der Zuschlag Notfalldatensatz (01641, bis Ende 2025). Hygienezuschlag ohne Videofälle, Leistungszuschlag Geriatrie je Kontakt einmal. DMP-Dokumentationen und Zuschläge für vermittelte Termine stehen nicht in T2med und fehlen deshalb im Umsatz; die Seite „Zuschläge“ sagt das.
- „Zahlen aus T2med“ und „Patienten“ (solange noch keine da sind) zeigen denselben Knopf „Jetzt lesen“ und denselben Stand wie die Einrichtung.
- **GOÄ ohne Rechnung** wird mit den üblichen Sätzen geschätzt und zählt nicht zum Umsatz.
- **Frühere Quartale** rechnen ab dem 4. Quartal 2024 mit den Beträgen von damals. Wo ein Beleg fehlt, steht „Näherung“ dabei.
- **Vergleich mit dem Vorjahr trotz fehlender Angaben:** Was in einem Quartal fehlt, bleibt auf beiden Seiten draußen, und ein Satz nennt es. Neue Zuschläge zählen als Änderung. Das gilt auch für Fallwerte, Verlauf, Excel, PDF und „Zuschläge“.
- **Neu: Zuschläge → Offene Fragen.** Alle Ja/Nein-Fragen stehen auf einer Seite, mit ungefährem Betrag und einem Speichern-Knopf. Was mehrere Verträge fragen, beantworten Sie einmal. Hinweise aus Ihren Zahlen stehen als Vorschlag dabei; gerechnet wird erst nach Ihrer Antwort.
- **Einmal neu gefragt:** Leere Haken aus früheren Einstellungen galten als „nein“. Sie stehen jetzt wieder unter „Offene Fragen“. Schätzung und Umsatz ändern sich dadurch nicht.
- „Was Praxisherz dazurechnet“ ist kürzer: Summe für KV und HZV mit den drei größten Posten, der Rest zum Aufklappen.
- **Patienten:** Die Seite zeigt, ob gerade gelesen wird oder woran es liegt, und erneuert sich von selbst. Bei Einlesen und Einstellungen steht die Quelle der Daten.
- Wer die Zuordnungsdatei unter „Einlesen“ hineinzieht, erfährt, wohin sie gehört.
- Nicht auf der VM geprüft.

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
