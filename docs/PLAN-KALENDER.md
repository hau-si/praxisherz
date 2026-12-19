# Plan: Praxiskalender

Stand 19.12.2026. Wünsche des Nutzers: ein übersichtlicher Kalender für die ganze Praxis; aus der Urlaubsansicht Vertretungen anfragen und sehen,
wie wir vertreten werden; Lehrpraxis und Urlaube des Personals einblendbar; Jahres-, Monats- und Wochenraster, später eine Tagesansicht;
später Patiententermine mit Schnittstelle zu T2med, buchbar über die Homepage und aus Telefon-Anliegen.

## Grundsätze

- **Daten bleiben, wo sie gepflegt werden.** Schließungen, Vertretungen, Feiertage und Sprechzeiten in der Basis (`Zeiten`), Urlaube des Personals
  und Lehrpraxis im Modul Personal, Patiententermine später in T2med. Der Kalender zeigt Ebenen an, er führt nichts doppelt.
- **Ebenen sind einzeln ein- und ausblendbar** (Chips über dem Raster, Wahl je Browser gemerkt). Jede Ebene hat ein Recht; wer es nicht hat,
  sieht die Ebene nicht.
- **Ein Raster, vier Zeiträume:** Jahr (Planung), Monat (Überblick), Woche (Sprechzeiten und Termine), Tag (nur für Patiententermine).
- Kopf höchstens fünf Knöpfe: Kalender · Zeiten · Einstellungen + „+“.

## Stufe 1 – gebaut (Basis beta.387)

- Kopf: Kalender · Zeiten · Einstellungen (mit Feiertagen, Bereitschaftsdienst, Vertretungspraxen, Aushang) und „+“ mit der Auswahl
  „Praxis geschlossen“ oder „Wir vertreten“.
- Links „Nächste Schließungen“ als Karten: Balken „x von n Praxistagen vertreten“, je Praxis die zugesagten Tage, offene Anfragen,
  Knopf „Vertretung anfragen“ bzw. „Offene Tage anfragen“ und „Antwort eintragen“; darunter „Wir vertreten“.
- Rechts der Jahreskalender (wie bisher, Ziehen trägt ein).

## Stufe 2 – Ebenen aus dem Modul Personal

- Personal schreibt in einen Austauschordner eine Datei `kalender.json`: je Tag die Zahl der Abwesenden je Berufsgruppe und – nur für Personen
  mit dem Recht `urlaub` – die Namen mit der Art „Urlaub“ oder „abwesend“ (nie „krank“ als Art); dazu die Zeiträume der Lehrpraxis
  (nur geplant/geleistet, Art und Name). Format in `docs/MODUL-SCHNITTSTELLE.md` beschreiben.
- Der Kalender zeigt die Ebenen „Team“ (Striche in der Farbe der Person, höchstens fünf je Tag) und „Lehrpraxis“.
- Warnung an einer Schließungskarte, wenn in der Zeit die Mindestbesetzung unterschritten wäre, gibt es nicht – die Praxis ist dann zu.
  Umgekehrt: an offenen Tagen mit zu wenig Personal eine Marke (Zahlen aus `Urlaub::knapp`).
- Entscheidung „eigenes Modul Kalender“: Der Kalender bleibt Seite der Basis, solange er nur Ebenen der Basis und des Personals zeigt
  (die Basis darf Austauschdateien lesen, Module nicht die der Basis ändern). Ein eigenes Modul lohnt erst mit Patiententerminen (Stufe 4),
  weil dann Patientendaten, eigene Rechte und ein eigener Dienst dazukommen.

## Stufe 3 – Monats- und Wochenraster

- Umschalter Jahr | Monat | Woche (`?zeit=jahr|monat|woche&ab=`), gleiche Ebenen in jedem Raster.
- **Monat:** sieben Spalten, je Tag Zeilen für Schließung, „Wir vertreten“, Team, Lehrpraxis, Bereitschaftsdienst; Klick öffnet den Tag.
- **Woche:** Spalten Mo–So, Zeitachse 7–20 Uhr; Sprechzeiten als helle Fläche (aus `zeiten.woche`, Sonderöffnungen und stundenweise
  Schließungen eingerechnet), Bereitschaftsdienste und Dienste aus dem Dienstplan als Balken. Dieses Raster ist die Grundlage für Termine.
- Raster als eine Klasse mit Zellen aus „Ebene liefert Einträge je Tag bzw. je Zeitfenster“, damit Stufe 4 nur eine weitere Ebene ist.

## Stufe 4 – Patiententermine (wartet auf T2med)

Stand der Schnittstelle (fhir.t2med.de, gelesen am 19.12.2026): Terminfunktionen (freie Termine abfragen, anlegen, ändern, stornieren) sind
**noch nicht verfügbar**; der Zugriff auf den Terminkalender ist für das erste Halbjahr 2027 angekündigt, der Umfang steht noch nicht fest.
Es wird nichts gebaut, was nicht dokumentiert ist.

Vorbereitet wird nur, was unabhängig vom Umfang gilt:

- **Termintypen** (z. B. Akuttermin, Sprechstunde normal) kommen aus T2med; Praxisherz legt keine eigene Liste an, sondern merkt je Typ nur:
  online buchbar ja/nein, am Telefon buchbar ja/nein, Vorlauf, Text für Patienten.
- **Freie Zeiten** fragt immer der Praxisserver bei T2med ab; Homepage und Telefon bekommen nur „Typ, Tag, Uhrzeit“, nie den Kalender.
- **Tagesansicht** je Behandler mit den Terminen aus T2med (lesen), Farbe je Termintyp.
- **Homepage:** Kachel „Termin“ der Online-Anfrage zeigt freie Zeiten der freigegebenen Typen; die Buchung läuft verschlüsselt wie die
  Anfrage über das Plugin, der Praxisserver legt den Termin in T2med an und bestätigt. Bis dahin bleibt der Link zur Terminbuchung.
- **Telefon:** am Anliegen „Termin“ ein Knopf „Termin vergeben“ (freie Zeiten des Typs, Patient aus der Karte); im Sprachablauf später
  die Ansage freier Zeiten erst, wenn Buchen über die Schnittstelle erlaubt ist.
- Patientendaten nur im Modul, nie in Protokollen; Zugang je Modul über FHIR oder GDT wie bei den anderen Modulen.

## Offen

- Welche Angaben T2med zu Terminen freigibt (Typen, Behandler, Räume, Serien) – nach Veröffentlichung neu planen.
- Ob Urlaube des Personals mit Namen für alle sichtbar sein sollen oder nur als Zahl.
