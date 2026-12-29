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

## Stufe 2 – gebaut (Basis beta.389, Personal beta.60)

- Personal schreibt `kalender.json` in seinen Ordner der Verbindung `arbeitsplatz`: genehmigte Abwesenheiten (Name, Zeitraum, „urlaub“ oder
  „abwesend“ – so, wie sie im Urlaubsplan des Moduls jede Person sieht; nie krank) und geplante Zeiten der Lehrpraxis.
- Der Jahreskalender zeigt die Ebenen „Team“ (Strich je Person in ihrer Farbe, höchstens vier je Tag) und „Lehrpraxis“ (Punkt), mit Chips
  zum Ein- und Ausblenden; die Auswahl eines Zeitraums nennt, wer in der Zeit fehlt.
- Nachgeholt: rote Marke an Tagen mit zu wenig Personal, beantragte Abwesenheiten (gestrichelt), Bereitschaftsdienst als Ebene (Jahr: nur an freien Tagen; Monat: eigene Zeile).
- „Eigenes Modul Kalender“: Der Kalender bleibt Seite der Basis, solange er nur Ebenen der Basis und des Personals zeigt. Ein eigenes Modul
  lohnt erst mit Patiententerminen (Stufe 4), weil dann Patientendaten, eigene Rechte und ein eigener Dienst dazukommen.

## Stufe 3 – gebaut (Basis beta.390, Personal beta.61)

- Umschalter Jahr | Monat | Woche (`?zeit=monat&ab=JJJJ-MM`, `?zeit=woche&woche=<Tag>`), gleiche Ebenen in jeder Ansicht.
- **Monat als Zeitstrahl:** je Zeile eine Ebene bzw. eine Person (Geschlossen, Wir vertreten, Sonderöffnung, Team, Lehrpraxis), je Tag eine Spalte.
- **Woche als Zeitraster:** Spalte je Tag (Wochenende nur mit Sprechzeiten), Zeile je halbe Stunde, Sprechzeiten hell (Sonderöffnungen und
  stundenweise Schließungen eingerechnet); im Tageskopf Schließung, Vertretung, Team und Lehrpraxis. Dieses Raster ist die Grundlage für Termine.
- Seit Basis beta.391/Personal beta.62: veröffentlichte Dienste aus dem Dienstplan als Balken je Person, Warnung im Tageskopf bei zu wenig Personal.
- Noch nicht: Tagesansicht (erst mit Terminen sinnvoll), Bereitschaftsdienst im Raster.

## Stufe 4 – Patiententermine (wartet auf T2med)

Stand der Schnittstelle (fhir.t2med.de, gelesen am 19.12.2026): Terminfunktionen (freie Termine abfragen, anlegen, ändern, stornieren) sind
**noch nicht verfügbar**; der Zugriff auf den Terminkalender ist für das erste Halbjahr 2027 angekündigt, der Umfang steht noch nicht fest.
Es wird nichts gebaut, was nicht dokumentiert ist.

Vorbereitet wird nur, was unabhängig vom Umfang gilt:

- **Terminarten** führt Praxisherz selbst (Modul Kalender). Sobald T2med Termintypen über die Schnittstelle liefert, wird jede Terminart einem Typ
  zugeordnet; dann bestimmt je Terminart eine Einstellung, wer den Termin führt.
- **Freie Zeiten** fragt immer der Praxisserver bei T2med ab; Homepage und Telefon bekommen nur „Typ, Tag, Uhrzeit“, nie den Kalender.
- **Tagesansicht** je Behandler mit den Terminen aus T2med (lesen), Farbe je Termintyp.
- **Homepage:** Kachel „Termin“ der Online-Anfrage zeigt freie Zeiten der freigegebenen Typen; die Buchung läuft verschlüsselt wie die
  Anfrage über das Plugin, der Praxisserver legt den Termin in T2med an und bestätigt. Bis dahin bleibt der Link zur Terminbuchung.
- **Telefon:** am Anliegen „Termin“ ein Knopf „Termin vergeben“ (freie Zeiten des Typs, Patient aus der Karte); im Sprachablauf später
  die Ansage freier Zeiten erst, wenn Buchen über die Schnittstelle erlaubt ist.
- Patientendaten nur im Modul, nie in Protokollen; Zugang je Modul über FHIR oder GDT wie bei den anderen Modulen.

## Modul Kalender (`modules/kalender`)

Unabhängig von T2med führt Praxisherz eigene Termine; freie Zeiten richten sich nach den Öffnungszeiten der Basis.

- **Jahr im Modul – gebaut (Kalender 0.1.1-beta.1):** Umschalter Tag | Woche | Jahr; Abwesende, Praktikanten, weniger Personal und Praxisvertretungen in allen drei Ansichten, einzeln abschaltbar.
- **Baustufe 1 – gebaut:** Terminarten, Terminzeiten, Tag und Woche, Vergeben, Verlegen, Absagen, SMS, „Rückgängig“, Tagessperre.
- **Baustufe 2 – gebaut:** „Termin geben“ am Anliegen im Telefon (ein Klick: Zeit, SMS, erledigt; `docs/MODUL-SCHNITTSTELLE.md`, „Termin am Anliegen“), Wunschzeit beim Vergeben mit großer Ansicht für den Tresen,
  schlichter Terminzettel auf dem Bondrucker.
- **Baustufe 3 – gebaut:** Akuttermin auf der Homepage buchen und absagen (Plugin ab 0.16.0, `docs/MODUL-SCHNITTSTELLE.md`, „Akuttermin online“). Vorgabe aus. Ein Teil der Zeiten geht online, der Rest bleibt
  sofort fürs Team; „Holen und vergeben“, „Bitte klären“, Anhalten mit einem Klick, Notfall- und Krisenwörter. Vor dem Einschalten bestätigt jemand mit Namen, dass die Zeiten in T2med gesperrt und die Wörter ärztlich
  geprüft sind. Bisher nur mit Tests geprüft (eigene MariaDB, nachgebautes WordPress), nicht auf einem echten Webspace und nicht mit echter SMS.
  Alle anderen Termine laufen vorerst weiter über den bisherigen Link der Praxis (Kachel „Andere Termine“). Direktlinks fürs Google-Unternehmensprofil (`?anfrage=akut`, `?anfrage=kontakt`) stehen unter
  Homepage → Einstellungen → Online-Anfrage.
- **Alltag am Empfang, erster Teil – gebaut:** einzelne Zeiten sperren (einmal oder jede Woche, mit Grund), Luft lassen (nach je n Terminen eine Zeit frei), feste Uhrzeit für die Freigabe der Online-Zeiten,
  an jeder freien Zeit der Grund, warum sie nicht online steht. Datenbank Fassung 5 (Fassung 6: Vorarbeit für Erinnerung und Verschieben).
- **„Wir liegen zurück“ – gebaut:** Verzug von heute eintragen, alle sehen ihn, eine neutrale SMS auf Knopfdruck an alle, die noch kommen; wer keine bekommt, steht zum Anrufen da. Überholte SMS (geändert, aufgeholt, zu spät) gehen nicht mehr hinaus.
- **Absage-Link für Termine des Teams – gebaut:** gleiche Absage-Seite, gleiche Regeln, auch bei ausgeschalteter Online-Buchung (Plugin ab 0.17.0). Vorgabe an, sobald Homepage und SMS verbunden sind.
- **Namen ausblenden – gebaut:** Auge in Tag und Woche, gilt je Tab, auch nach dem Neuladen.
- **Bedienung durchgesehen:** Meldungen nennen Tag und Uhrzeit der Sperre, eine vergessene Bestätigung bei „Luft“ wird gezeigt statt übersehen, „Wir liegen zurück“ klappt über der Liste auf, die Woche passt in jeder Breite.
- **Terminerinnerung – gebaut (Fassung 6):** von selbst per SMS oder E-Mail, 1 Tag, 2 Tage oder 1 Woche und 1 Tag vorher, nur mit Zustimmung und nur an hinterlegte Nummern und Adressen. Vorgabe aus.
- **Verschieben und neue Zeit nach Absage – gebaut:** über den Link der SMS (Plugin ab 0.18.0), Frist und Warnung je Terminart, Vorgabe aus. Vorbereitung je Terminart („Bitte nüchtern kommen.“), nie in der SMS.
- **Verpasste Termine zählen – gebaut:** Vorgabe aus, nur Anzeige fürs Team; vor dem Einschalten rechtlich prüfen lassen.
- **Andere Terminzeiten – gebaut (Fassung 7):** an einem Tag, vor oder nach dem Praxisurlaub, am Quartalsanfang oder -ende, ab einem Datum. Es gilt die oberste passende Zeile. Dazu Pausen vor und nach dem Termin, Höchstzahl je Tag und Woche,
  „Unterbesetzt“ (von Hand oder nach der Mindestbesetzung im Modul Personal), freie Zeiten abgeben, Personen und Geräte.
- **Weitere Terminarten online – gebaut (Fassung 8, Plugin ab 0.19.0):** je Terminart „Aus“, „Nur mit Terminlink“ oder „Für alle auf der Homepage“, auf Wunsch mit einer Ja/Nein-Frage davor. Vorgabe aus.
- **Terminlink „Patient wählt selbst“ – gebaut:** SMS mit Link, gilt 14 Tage und für einen Termin, vom Kalender oder vom Anliegen im Telefon aus. Seite „Terminlinks“.
- **Telefontermin – gebaut:** „Die Praxis ruft an“ je Terminart, am Termin „Anrufen“, „Erreicht“, „Nicht erreicht“.
- **Mehrere Termine in einem Zug – gebaut:** Reihe oder zweiter Termin danach, alle oder keiner, eine SMS, ein Zettel.
- **„Arzt fällt aus“ – gebaut (Fassung 9):** Zeitraum wählen, ansehen, absagen. SMS, mit Einwilligung E-Mail, sonst Telefonliste mit freien Zeiten als Knöpfen; 3 Minuten „Rückgängig“; gleich ein Link zu einer neuen Zeit.
- **Stichwort, Dauer und Fragebogen je Anlass, KI als letzter Schritt, Reihen in Monaten, ganze Reihe verlegen – gebaut (Fassung 11):** Fragebogen über den Austausch mit dem Modul Fragebogen; KI ab Werk aus, nur mit Stichwort und Namen der Anlässe.
- **Warteliste – gebaut (Fassung 11):** vormerken mit Wunschzeiten, bis ein Jahr oder bis auf Weiteres; Abgelaufene bleiben stehen, bis das Team entscheidet (`WartelisteFrist`); eigene Seite (`WartelisteTabelle`); Angebot = gehaltener Termin mit Frist, einer nach dem anderen. Aus, „Das Team bietet an“ oder „Von selbst“ (nur in der Sprechzeit). Vorgabe aus. Zusagen geht nur am Telefon, nicht per Link.
- **Regeln je Patient – gebaut (Fassung 11):** je Terminart bekannt, Versicherung, Alter, Höchstzahl je Quartal; „Bitte ansprechen“ ab einer Schwelle; Online-Sperre nur nach einem Gespräch (Recht `sperren`), höchstens 12 Monate. Alles nur Hinweise für das Team:
  Eine Online-Buchung wird immer angenommen und sieht nach außen gleich aus, der Termin steht dann unter „Bitte klären“. Dringende Terminarten sind ausgenommen. Vorgabe aus, rechtlich nicht geprüft.
- **Wartende, Anmelden am Eingang, Zahlen, Sprachen – gebaut (Fassung 11, Plugin ab 0.20.0):** `Anmeldung` (Aushang mit QR-Code → `/?pa#<Code>`, Nachname und Geburtsdatum versiegelt, Paket `art: da`; nur genau ein Patient mit Termin zwei Stunden vorher bis eine Stunde danach,
  nach außen immer dieselbe Antwort), Karte der Wartenden, `Auswertung` (Summen je Woche, wandern vor dem Löschen in `wochen`, 24 Monate), Sprachwahl (feste Übersetzungen im Plugin, Schalter `sprachen`). Alles nach außen ab Werk aus.
  Der Code auf dem Aushang ist fest, bis jemand „Neuer QR-Code“ wählt. **Dokumente vor dem Termin hochladen ist nicht gebaut.**
- **Automatischer Anruf vor dem Termin – gebaut (Fassung 11):** dritter Weg der Terminerinnerung, nur für Patienten ohne SMS und E-Mail, mit eigener Zustimmung (`anruf_ja`). Am letzten offenen Praxistag davor, 1 bis 3 Versuche, Höchstzahl am Tag, immer nur einer.
  Der Kalender entscheidet (`Erinnerungsanruf`, `ErinnerungsanrufDienst`), das Telefon wählt und spricht (`lib/kzf_terminanruf.py`). Tag und Uhrzeit erst nach dem Geburtsdatum; der Name wird nie gesagt. Vorgabe aus. Mit echtem Asterisk über Local-Kanäle geprüft, nicht mit echter Leitung.
- **Recall und Sono – gebaut:** Kontrolltermin aus dem Befund, offene Vorgaben als Knöpfe beim Vergeben, persönlicher Terminlink in der Erinnerung; ein vergebener Termin erledigt die
  Erinnerung, eine Absage holt sie zurück (`src/RecallTermin.php`, Format in `docs/MODUL-SCHNITTSTELLE.md`).
- **Zettel – gebaut:** Mit dem Modul Terminzettel druckt es die Zettel des Kalenders mit Logo, QR-Codes und seinem Layout (Austausch `kalender_terminzettel`); ohne das Modul oder ohne Antwort in 4 Sekunden kommt der schlichte Zettel.

## Offen

- Welche Angaben T2med zu Terminen freigibt (Typen, Behandler, Räume, Serien) – nach Veröffentlichung neu planen.
- Urlaube des Personals stehen mit Namen im Kalender (wie im Urlaubsplan); auf Wunsch des Nutzers später nur als Zahl.
