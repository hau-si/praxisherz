# Auswertung

Vergleicht die Abrechnungsstatistik aus T2med je Quartal: Was hat sich geändert, was ist neu, was fehlt? Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Einlesen:** Die drei Dateien aus der Statistik von T2med (EBM-Ziffern, HZV, GOÄ-Ziffern) zusammen hineinziehen. Die Art steht in der Kopfzeile, das Quartal wählen Sie. Vor dem Übernehmen sehen Sie Zeilen und Summe.
  Ersetzen und Entfernen lassen sich rückgängig machen. Passt eine Datei nicht oder enthält sie Angaben zu Patienten, wird sie als Ganzes abgelehnt.
- **Überblick:** links „Das sollten Sie ansehen“ und „Das läuft gut“, rechts die Einzelheiten je Arzt. „Geprüft, ist in Ordnung“ nimmt einen Hinweis weg, „Aufgabe daraus machen“ legt ihn im Modul Aufgaben an.
- **Vergleich** mit dem Vorjahresquartal, sonst mit dem Vorquartal. Ein laufendes Quartal ist ein Zwischenstand und meldet nie „weniger“.
- **Ziffern:** Tabelle mit Suche, Bereich, Vertrag oder Abrechnungsart, Leistung und „nur starke Änderungen“; ein Klick zeigt den Verlauf. „Nach Leistungen“ fasst EBM, HZV und Privat zusammen.
- **Zuschläge:** „Dazu kommt voraussichtlich“ schätzt, was KV und HÄVG selbst zusetzen (Vorhaltepauschale, NäPa, Laborbonus, 97009, HZV-Pauschalen), mit Rechenweg und Quelle je Posten, getrennt von den Summen der Statistik.
  Steht ein Betrag schon in der Datei, kommt er nicht noch einmal dazu. Fehlt eine Angabe, steht dort „Bitte eintragen“ statt eines geratenen Betrags.
- **Vorhaltepauschale: 10 Voraussetzungen:** je Punkt Anteil, Schwelle und wie viel fehlt, dazu die vier Bereiche der 97009.
- **Fachrichtung, HZV-Bundesland und KV:** vorbereitet sind Hausarzt und Bayern. Die Zuordnung der Ziffern zu Leistungen lässt sich ändern, alles andere steht unter „Sonstige“.

## Was die Zahlen sagen und was nicht

- Ein Hinweis nennt eine geänderte Zahl, nie den Grund. Welche Patienten dahinterstehen, zeigt nur T2med.
- Die Zuschläge sind eine Schätzung, nicht der Honorarbescheid. Was bewusst nicht gerechnet wird, steht auf der Seite unter „Das rechnet Praxisherz nicht“.
- Gezählt wird nur, was in der Statistik steht. Eingetragen werden darf nur, was wirklich erbracht wurde und nötig war.
- Beträge sind Summen laut Statistik, nicht der Auszahlungsbetrag: ohne Abzüge und Zuschläge der KV und ohne HZV-Grundpauschalen.
- „Arztkontakte (0000)“ zählt Kontakte. Abgerechnet wird 0000 in der Regel nur einmal im Quartal; die Zahl der HZV-Patienten steht nicht in der Statistik.

## Datenschutz

Gespeichert werden je Quartal, Bereich und Ziffer nur Anzahl und Summe und je Kürzel die Anzahl, dazu die eingetragenen Zahlen zum Quartal. Keine Patientendaten, nicht die Datei, keine LANR und BSNR. Zahlen je Benutzer sind ausgeschaltet (Leistungskontrolle von Beschäftigten); Beträge je Benutzer gibt es nicht.

## Was man braucht

T2med mit Zugang zu den Statistiken. Für den Vergleich ein früheres Quartal, am besten das aus dem Vorjahr. Für „Aufgabe daraus machen“ das Modul Aufgaben.

## Einrichten

1. Module → Auswertung installieren.
2. Rechte unter Einrichtung → Benutzer und Gruppen vergeben.
3. Auswertung → Einlesen: Dateien hineinziehen und beim ersten Mal Fachrichtung und Bundesland bestätigen.

4. Einstellungen → Zuschläge der KV und HZV-Pauschalen ausfüllen, danach je Quartal Zuschläge → Zahlen zum Quartal.

Der Weg in T2med steht unter Hilfe → „Abrechnung auswerten“.

## Regelstand pflegen

Beträge, Schwellen und Ziffern stehen in `pakete/regeln/<kv|hzv>-<Land>-<Fach>-<ab Quartal>.json`, je Posten mit Quelle und Sicherheit (belegt, Näherung, unsicher). Das Quartal der Statistik bestimmt den Stand.
Für Quartale nach `geprueft_bis` rechnet das Modul weiter, warnt aber deutlich. Vor dem ersten Stand rechnet es nichts. Einmal im Quartal, sobald der neue EBM da ist:

1. `php lib/regelstand.php` sagt, bis wann die Regeln geprüft sind.
2. Die unter `quellen` genannten Seiten öffnen: EBM der KBV, Übersicht der Gebührenordnungspositionen und Honorarverteilungsmaßstab der KVB, Honoraranlagen der HZV-Verträge.
3. Nichts geändert: nur `geprueft_bis` und `geprueft_am` weitersetzen. Geändert: Datei kopieren, `von` und den Dateinamen anpassen, Werte und Quellen ändern. Beträge und Schwellen alter Dateien nie ändern, sonst stimmen frühere Quartale nicht mehr.
4. `php lib/regelstand.php <alt.json> <neu.json>` zeigt jede Änderung. Diese Liste von einer zweiten Person gegen die Quellen lesen lassen.
5. `php tests/regeln.php`, neue Version des Moduls, Release-Notiz.

Nichts wird von selbst aus dem Internet geholt. Bis eine neue Version da ist, lassen sich einzelne Beträge in den Einstellungen ändern.

## Rechte

| Recht | Wofür |
| --- | --- |
| Statistik der Abrechnung ansehen | Überblick, Ziffern und Zuschläge, Hinweise als geprüft vermerken |
| Statistikdateien einlesen und entfernen | Einlesen |

Beide sind für MFA nicht vorgegeben. Einstellungen ändern nur Administratoren.
