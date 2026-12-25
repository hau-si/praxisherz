# Auswertung

Vergleicht die Abrechnungsstatistik aus T2med je Quartal: Was hat sich geändert, was ist neu, was fehlt? Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Einlesen:** Die drei Dateien aus der Statistik von T2med (EBM-Ziffern, HZV, GOÄ-Ziffern) zusammen hineinziehen. Die Art steht in der Kopfzeile, das Quartal wählen Sie. Vor dem Übernehmen sehen Sie Zeilen und Summe.
  Ersetzen und Entfernen lassen sich rückgängig machen. Passt eine Datei nicht oder enthält sie Angaben zu Patienten, wird sie als Ganzes abgelehnt.
- **Überblick:** links „Das sollten Sie ansehen“ und „Das läuft gut“, rechts die Einzelheiten je Arzt. „Geprüft, ist in Ordnung“ nimmt einen Hinweis weg, „Aufgabe daraus machen“ legt ihn im Modul Aufgaben an.
- **Vergleich** mit dem Vorjahresquartal, sonst mit dem Vorquartal. Ein laufendes Quartal ist ein Zwischenstand und meldet nie „weniger“.
- **Ziffern:** Tabelle mit Suche, Bereich, Vertrag oder Abrechnungsart, Leistung und „nur starke Änderungen“; ein Klick zeigt den Verlauf. „Nach Leistungen“ fasst EBM, HZV und Privat zusammen.
- **Fachrichtung und HZV-Bundesland:** vorbereitet sind Hausarzt und Bayern. Die Zuordnung der Ziffern zu Leistungen lässt sich ändern, alles andere steht unter „Sonstige“.

## Was die Zahlen sagen und was nicht

- Ein Hinweis nennt eine geänderte Zahl, nie den Grund. Welche Patienten dahinterstehen, zeigt nur T2med.
- Beträge sind Summen laut Statistik, nicht der Auszahlungsbetrag: ohne Abzüge und Zuschläge der KV und ohne HZV-Grundpauschalen.
- „Arztkontakte (0000)“ zählt Kontakte. Abgerechnet wird 0000 in der Regel nur einmal im Quartal; die Zahl der HZV-Patienten steht nicht in der Statistik.

## Datenschutz

Gespeichert werden je Quartal, Bereich und Ziffer nur Anzahl und Summe und je Kürzel die Anzahl. Keine Patientendaten, nicht die Datei, keine LANR und BSNR. Zahlen je Benutzer sind ausgeschaltet (Leistungskontrolle von Beschäftigten); Beträge je Benutzer gibt es nicht.

## Was man braucht

T2med mit Zugang zu den Statistiken. Für den Vergleich ein früheres Quartal, am besten das aus dem Vorjahr. Für „Aufgabe daraus machen“ das Modul Aufgaben.

## Einrichten

1. Module → Auswertung installieren.
2. Rechte unter Praxis → Benutzer und Gruppen vergeben.
3. Auswertung → Einlesen: Dateien hineinziehen und beim ersten Mal Fachrichtung und Bundesland bestätigen.

Der Weg in T2med steht unter Hilfe → „Abrechnung auswerten“.

## Rechte

| Recht | Wofür |
| --- | --- |
| Statistik der Abrechnung ansehen | Überblick und Ziffern, Hinweise als geprüft vermerken |
| Statistikdateien einlesen und entfernen | Einlesen |

Beide sind für MFA nicht vorgegeben. Einstellungen ändern nur Administratoren.
