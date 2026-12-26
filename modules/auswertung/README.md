# Auswertung

Vergleicht die Abrechnungsstatistik aus T2med je Quartal: Was hat sich geändert, was ist neu, was fehlt? Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Einlesen:** Die drei Dateien aus der Statistik von T2med (EBM-Ziffern, HZV, GOÄ-Ziffern) zusammen hineinziehen. Die Art steht in der Kopfzeile, das Quartal wählen Sie. Vor dem Übernehmen sehen Sie Zeilen und Summe.
  Ersetzen und Entfernen lassen sich rückgängig machen. Passt eine Datei nicht oder enthält sie Angaben zu Patienten, wird sie als Ganzes abgelehnt.
- **Zahlen aus T2med:** Statt der Dateien liest der Praxisherz-Agent auf dem T2med-Server nachts die Datensicherung und schickt nur Summen. Ab Werk aus. Die Seite zeigt Zustand, nächsten Schritt und den Vergleich mit den Dateien.
  Bis der Vergleich stimmt, steht „noch nicht geprüft“. Gibt es für ein ganzes Quartal beides, gilt die Datei; doppelt gezählt wird nie.
- **Patienten** (freiwillig, ab Werk aus): Bei wem fehlt etwas, was geht nicht zusammen? Links die Liste, rechts der Patient mit Fragen in einer Zeile (Grund und Quelle zum Aufklappen) und bisherigen Ziffern. „Geprüft“, „Ausblenden“ und „Aufgabe“; danach kommt der nächste.
  „Je Regel“ zeigt jede offene Frage einmal mit Zahl der Patienten und Betrag, dazu Ziffern, die Sie noch nie abgerechnet haben (mit „Machen wir nicht“).
  Bei HZV-Patienten zeigen die Hinweise auch Zusatzmodule ihres Vertrags, zum Beispiel die jährliche Früherkennung bei Diabetes. Was ein Gerät, eine Genehmigung oder eine Meldung braucht, kommt erst, wenn Sie es unter „Einstellungen“ → „Ärzte und Qualifikationen“ ankreuzen.
  Praxisherz fragt hier lieber zu wenig: Gefäße (3003) erst ab dem 66. Geburtstag, die COPD-Kontrolle der IKK nur nach einer 03330A, die Onkologie 0002 im Quartal der Diagnose und in den drei danach, die 3101N nur, wenn der Patient auch vor der Diagnose da war. Als bekannte Folgekrankheit gelten auch allgemeinere ICD-Codes, zum Beispiel I73.9.
  Dazu Ziffernsuche (zum Beispiel Geriatrie in diesem Quartal offen, fehlende Impfungen, Palliativ, je Voraussetzung der Vorhaltepauschale), Listen (Chroniker mit Drucken, CSV, der Gruppe „Nur ein Dauermittel?“ zur 03100 und den Chronikerregeln von KV und HZV-Verträgen zum Vergleich, DMP ohne Termin, HZV ohne Kontakt, HZV möglich, DMP-Dokumentation, Vorsorge mit „für alle eingeschriebenen vormerken“) und die Regeln mit Quelle.
  „DMP ohne Termin“ ist eine Aufgabenliste: in diesem Quartal noch keine Dokumentation und kein Termin bis zum Quartalsende. Ein Klick merkt zum Einladen vor oder setzt auf die Anrufliste. Je Programm lassen sich „jedes 2. Quartal“ und „nicht mehr im Programm“ merken; das liegt verschlüsselt in der Datenbank des Moduls und damit in der Datensicherung.
- **Übersicht:** Kennzahlen über acht Quartale ohne Patientennamen, als vier Kacheln mit Diagramm (gestrichelt das Jahr davor) oder als Tabelle: Umsatz, Fälle KV und HZV, Fallwerte neben der Fachgruppe, dazu HZV-Anteil, Chroniker, Gespräche. Was fehlt, heißt „fehlt“, nie 0.
  „Abrechnung prüfen“ (Nachtrag, Bitte prüfen, Wird gestrichen, Potenziale × KV, HZV, Privat; ein Klick zeigt die Patienten), EBM, HZV und GOÄ mit Verlauf, Prüfzeit je Tag als Kalender, Alter der Patienten (unter 5 verborgen) und die häufigsten offenen Regeln. Eine überschrittene Schwelle steht ganz oben.
  Dazu Grenzen im Quartal (Gespräche 03230, Psychosomatik der AOK Bayern, Prüfzeit), Vergleich mit der Fachgruppe (veröffentlicht mit Quartal oder eigener Wert), Marke „vorher und nachher“, Beträge ausblenden, Excel und PDF.
- **Umsatz mit Zuschlägen:** Umsatz, Fallwerte, Verlauf, Excel und PDF rechnen nach den Regeln von Praxisherz mit allem, was KV und HÄVG zusetzen, vor Abzug der Verwaltungskosten. Klein daneben steht die Zahl aus T2med, zum Aufklappen jeder Posten mit Rechenweg und Quelle.
  Die Grundpauschale der HZV (0000) zählt je Patient und Quartal einmal, auch wenn T2med 0 € oder jeden Kontakt nennt; die Zahl der Patienten kommt aus der Sicherung oder von Hand. Was mangels Angabe fehlt, steht unter „Noch nicht drin“.
  Verglichen wird immer mit gleichem Inhalt: Fehlt in einem Quartal eine Angabe, bleibt der Posten auf beiden Seiten draußen, und ein Satz nennt ihn. Posten, die es erst seit Kurzem gibt, zählen als Änderung. Kleine Lücken (unter 1 % der Leistungen oder des Umsatzes) stören nicht. Kein Vergleich nur mit einem Quartal ohne Zuschläge oder wenn Fälle und Patienten aus verschiedenen Quellen kommen.
  „Noch nicht drin“ fasst je Vertrag zusammen, was offen ist, mit dem ungefähren Betrag, das Größte zuerst. Beträge gibt es ab dem 4. Quartal 2024 (Abschnitt `frueher` der Pakete), ohne Beleg als „Näherung“ mit dem Quartal, aus dem sie stammen.
- **Hinweise auf der Übersicht:** links „Das sollten Sie ansehen“ und „Das läuft gut“, rechts die Einzelheiten je Arzt. „Geprüft, ist in Ordnung“ nimmt einen Hinweis weg, „Aufgabe daraus machen“ legt ihn im Modul Aufgaben an.
- **Vergleich** mit dem Vorjahresquartal, sonst mit dem Vorquartal. Ein laufendes Quartal ist ein Zwischenstand und meldet nie „weniger“.
- **Ziffern:** Tabelle mit Suche, Bereich, Vertrag oder Abrechnungsart, Leistung und „nur starke Änderungen“; ein Klick zeigt den Verlauf. „Nach Leistungen“ fasst EBM, HZV und Privat zusammen.
- **Bescheide** (Einlesen → Bescheide): viele PDFs auf einmal hineinziehen, Vertrag und Quartal erkennt das Modul. Gelesen werden Abrechnungsnachweise der HÄVG, die Honorarzusammenstellung der KV Bayerns, die Bewertung des Zuschlags 03060, die Richtigstellungsmitteilung und die Statistiken der Prüfungsstelle.
  Je Quartal steht Bescheid und eigene Rechnung Zeile für Zeile nebeneinander. Die Karte „Berechnung und Bescheid“ misst die eigene Rechnung an den Bescheiden und schlägt je Vertrag und für die KV einen pauschalen Zuschlag oder Abzug für Quartale ohne Bescheid vor (`src/Erfahrung.php`, nur Anzeige: „Erfahrung aus Bescheiden“, „voraussichtlich“). Den Abzug der HZV wegen Mengenbegrenzung schätzt `src/Kuerzung.php` je Vertrag aus den übernommenen Abzügen der letzten höchstens vier Nachweise, samt Nachträgen; er ist in der Berechnung schon abgezogen und lässt sich von Hand überschreiben. Ein Admin übernimmt Eingeschriebene, Patienten mit Kontakt, Chroniker, Kürzung, Fälle und Mitgliedschaft gesammelt; vorgewählt ist nur, was noch leer ist und wo der Bescheid vollständig ist und seine Summen aufgehen.
  Bezeichnungen sind für alle HZV-Verträge Bayerns außer der Bosch BKK hinterlegt. Kürzungen, die ein Nachweis für frühere Quartale nachholt, werden dort zugeschlagen, jede nur einmal.
- **Nachmelden und prüfen** (Patienten → Nachmelden, mit dem Recht „patienten“): Aufgaben aus der Richtigstellungsmitteilung der KV und aus abgelehnten Leistungen der HZV-Nachweise. Je Patient steht da, was gestrichen wurde und was in der HZV nachzumelden oder bei der Chronikerpauschale zu prüfen ist, mit Vertrag, Ziffernkranz und Nachreichfrist; bei Abgelehntem der Grund als Frage und was inzwischen in T2med steht. Eine Diagnose nennt oder empfiehlt das Modul nie. Dafür braucht es das Patientenverzeichnis der Basis; ohne Verzeichnis werden nur die Regeln gelesen.
- **Vergleich mit der Fachgruppe** (Ziffern → Vergleich, nur KV, nur Bayern mit Warnfarben): Anzahl je 100 Fälle neben der Fachgruppe, Leistungsgruppen, Altersgruppen (unter 5 Fällen verborgen), Verlauf je Ziffer über acht Quartale, Excel und PDF.
  Die Werte kommen aus den zwei PDFs der Prüfungsstelle Ärzte Bayern (HW0021, HW0024), die Sie unter „Einlesen“ mit hineinziehen. Fehlen sie, stehen dort Bundeswerte der KBV mit der Marke „Bund“.
  Rot heißt: alle bekannten Kriterien der Prüfungsvereinbarung erreicht. Gelb kommt früher und lässt sich noch früher stellen, Rot nicht. Im laufenden Quartal wird hochgerechnet, mit „noch x bis Gelb, noch y bis Rot“. Bundeswerte werden nie rot.
- **Ärzte und Qualifikationen** (Einstellungen): die einzige Stelle für Genehmigungen der KV und Meldungen an die HÄVG, je Arzt und für die Praxis, mit „gültig ab“ und „gültig bis“. Zuschläge und Hinweise richten sich danach. Abrechnungsnachweise schlagen Haken für die HZV vor und zeigen, wo eine Meldung fehlt.
- **Grenzen** (Ziffern → Grenzen): je Grenze eine Ansicht für 03230, 35100, 35110, Psychosomatik der AOK Bayern, Video und Prüfzeit mit Praxis, Ärzten (eigenes Recht), acht Quartalen und Fundstelle.
- **Behandlungsprogramme (DMP):** In Bayern zählen die Dokumentationen aus der Sicherung zum Umsatz der KV, je Programm mit Erst- und Folgedokumentation und Mehraufwand. Gerechnet wird nur, was rechtzeitig exportiert ist. Nicht Verschicktes, Verspätetes und Verfallenes steht mit Betrag daneben.
- **Zuschläge:** „Dazu kommt voraussichtlich“ schätzt, was KV und HÄVG selbst zusetzen (Vorhaltepauschale, NäPa, Laborbonus, 97009, HZV-Pauschalen), mit Rechenweg und Quelle je Posten, und zieht die Verwaltungskosten ab. Brutto stehen diese Posten in jeder Umsatzzahl.
  Steht ein Betrag schon in der Datei, kommt er nicht noch einmal dazu. Fehlt eine Angabe, steht dort „Bitte eintragen“ statt eines geratenen Betrags.
- **Fehlende Beträge:** Kennt Praxisherz für Vertrag, Ziffer und Quartal einen geprüften Preis, gilt er, auch wenn T2med keinen oder einen anderen nennt. Die Liste „Ergänzt“ und die Liste „Anders als T2med“ zeigen jede Ziffer mit Quelle und Seite; gespeichert bleibt, was T2med nennt.
  Für Ziffern ohne bekannten Preis lässt sich unter „Eigene Beträge je Ziffer“ je Vertrag ein Betrag mit „gültig ab“ eintragen. GOÄ-Leistungen ohne Rechnung stehen nur als Schätzung daneben, nie im Umsatz.
- **Vorhaltepauschale: 10 Voraussetzungen:** je Punkt Anteil, Schwelle und wie viel fehlt, dazu die vier Bereiche der 97009.
- **Regelpakete:** Bund, KV und jeder HZV-Vertrag einzeln, passend zu Bundesland und Fach. Mitgeliefert sind Hausarzt (Bund), die KV Bayern und acht bayerische HZV-Verträge (AOK, BKK, Bosch BKK, BAHN-BKK, Ersatzkassen, TK, IKK classic, SVLFG/LKK). In anderen Ländern arbeiten nur die Bundesregeln, die HZV steht als Summe da. Die Zuordnung der Ziffern zu Leistungen lässt sich ändern, alles andere steht unter „Sonstige“.

## Was die Zahlen sagen und was nicht

- Ein Hinweis nennt eine geänderte Zahl, nie den Grund. Welche Patienten dahinterstehen, zeigt nur T2med.
- Die Zuschläge sind eine Schätzung, nicht der Honorarbescheid. Was bewusst nicht gerechnet wird, steht auf der Seite unter „Das rechnet Praxisherz nicht“.
- Gezählt wird nur, was in der Statistik steht. Eingetragen werden darf nur, was wirklich erbracht wurde und nötig war.
- Umsatz und Fallwerte sind geschätzt und brutto, nicht der Honorarbescheid. Auf der Seite „Ziffern“ stehen die Summen ohne Zuschläge.
- Der veröffentlichte Fallwert der KBV enthält die Zuschläge der KV, aber keine HZV und keine TI-Pauschale. Verglichen wird er deshalb mit der eigenen Zahl einschließlich Zuschlägen, ohne TI-Pauschale.
- Der Vergleich der Sicherung mit den Statistik-Dateien und die Warnfarben rechnen mit den Beträgen aus T2med, nicht mit den ergänzten und ohne Zuschläge.
- Ein Preis je Leistung wird mit der Anzahl malgenommen. Steht eine Ziffer öfter da, als der Vertrag bezahlt (zum Beispiel 1450 mehr als einmal im Quartal je Patient), ist die Summe zu hoch.
- Bei der Psychosomatik (35100, 35110) bezahlen die AOK und bis 3/2026 die BKK höchstens so viele Leistungen wie 25 % der Grundpauschalen. Ohne Betrag in der Datei steht sie deshalb unter „Zuschläge“ und braucht die Zahl der Patienten.
- Für die Impfungen der KV Bayern und der BKK sind keine Preise mitgeliefert: Die Impfvereinbarung der KVB ist nur nach Anmeldung lesbar.
- „Arztkontakte (0000)“ zählt Kontakte. Abgerechnet wird 0000 in der Regel nur einmal im Quartal; die Zahl der HZV-Patienten steht nicht in der Statistik.

- Abzug der HZV: Der Nachweis der AOK nennt Struktur- und VERAH-Pauschale und die Leistungen aus Anhang 8 als voll bezahlt. Ob auch Impfungen ausgenommen sind, steht dort nicht; sie zählen zur Bezugsgröße.
- Berechnung und Bescheid: Verglichen wird vor Verwaltungskosten, bei der KV das ausgezahlte Honorar der gesetzlichen Kassen ohne TI-Pauschale. Ob die Statistik von T2med sonstige Kostenträger enthält, ist nicht geklärt; dann ist der Unterschied etwas zu groß.
- Bescheide: Hat die Praxis mehrere Ärzte mit eigenem Nachweis oder mehrere Betriebsstätten mit eigenem Bescheid, zählen sie zusammen. Unterschieden werden sie nach der HÄVG-ID (sonst LANR) bzw. der Betriebsstättennummer im Kopf; gespeichert wird davon nur ein verschlüsselter Prüfwert, aus dem sich die Nummer nicht ablesen lässt. Er bleibt nach dem Löschen eines Nachweises nur, solange ihm ein Arzt aus „Ärzte und Qualifikationen“ zugeordnet ist. Ein neuerer mit derselben Nummer ersetzt den älteren, auch mit ganz anderen Zahlen. Fehlt die Nummer auf einem von beiden oder nennt der eine nur die HÄVG-ID und der andere nur die LANR, zählt nur einer: Der zweite wird bei deutlich anderen Leistungen oder Eingeschriebenen (über 5 %, am selben Tag jede Abweichung) abgelehnt und das gesagt; danach ist aus dem vorhandenen nichts mehr vorgewählt. Zwei Ärzte mit fast gleichen Zahlen ohne Nummer erkennt das Modul nicht. Wechselt ein Arzt die HÄVG-ID und fehlt die LANR, gilt er als ein weiterer. Ob ein Nachweis fehlt, weiß das Modul nur, wenn die Teilnahme unter „Ärzte und Qualifikationen“ eingetragen ist, bei Ausgeschiedenen mit „bis“; ob der Bescheid einer Betriebsstätte fehlt, weiß es nicht. Ohne das Recht „Zahlen je Arzt sehen“ steht nur die Summe da. Ein PDF mit mehreren Betriebsstätten wird abgelehnt. Die Zahl der VERAH-Stellen gilt je Betriebsstätte und wird nicht addiert. Zur Bosch BKK fehlen die Bezeichnungen noch; ihr Nachweis wird abgelehnt. Eine Leistung, die noch auf keinem Nachweis zu sehen war, zählt als „nicht erkannt“ mit Betrag. Nennen zwei Nachweise desselben Arztes für dasselbe frühere Quartal genau denselben Kürzungsbetrag, gilt er als dieselbe Kürzung.
- Richtigstellungsmitteilung: Name und Geburtsdatum dienen nur im Arbeitsspeicher dem Vergleich mit dem Verzeichnis. Gespeichert werden verschlüsselt Patientennummer, Regelkennungen, Ziffern mit Anzahl und Betrag, der Name der Kasse und der Stand der Aufgabe. Je Quartal und Betriebsstätte gilt eine Mitteilung, die neuere ersetzt die ältere; die Aufgaben jeder Mitteilung sind getrennt. Fehlt die Betriebsstättennummer, wird eine zweite vom selben Tag mit anderer Summe abgelehnt, eine von einem anderen Tag ersetzt die erste. Offene Aufgaben gehen mit der Mitteilung, erledigte bleiben bis zum Ende der Aufbewahrung. Lässt sich das Verzeichnis nicht lesen, bleiben die Aufgaben, wie sie sind.
- Abgelehnte Leistungen der HZV: Aufgaben gibt es nur für Leistungen und Gründe, die im Regelpaket des Vertrags stehen. Aus dem Nachweis gespeichert werden Patientennummer, Quartal der Leistung, Vertrag, Leistung und Grund als Kennung und der Stand, alles zum Patienten verschlüsselt. „Genug Kontakte“ zählt Tage mit Kontakt in HZV-Fällen aus T2med; Besuche der VERAH, die einen Kontakt ersetzen, zählen nicht mit.
- Der Vergleich mit der Fachgruppe ist nur für Quartale genau, zu denen die PDFs der Prüfungsstelle da sind. Sonst ist er geschätzt und so bezeichnet. Ohne Farbe heißt: keine der bekannten Schwellen erreicht, nicht „sicher“.

## Datenschutz

Auf den Abrechnungsnachweisen der HÄVG stehen auch Patienten mit Geburtsdatum und Versichertennummer. Das Modul übernimmt nur, was im Regelpaket als Bezeichnung steht, und davon nur Zahlen. Die Listen mit Patienten werden gezählt, je Leistung und Grund. Nur für Aufgaben (abgelehnte Leistungen mit Wert, fehlende Einschreibung) dienen Name und Geburtsdatum im Arbeitsspeicher dem Vergleich mit dem Verzeichnis; gespeichert wird verschlüsselt die Patientennummer. Unbekannte Zeilen zählen ohne ihren Text, auch wenn sie mit einer fünfstelligen Zahl beginnen, die keine bekannte Ziffer ist. Das Modul speichert weder PDF noch Text; PHP hält das PDF nur während des Einlesens in einer Zwischendatei im privaten Ordner des Dienstes und löscht sie danach. Dateinamen zeigt nur der Browser.

Aus den PDFs der Prüfungsstelle werden nur Zahlen übernommen. Name, Anschrift, LANR und BSNR werden weder gespeichert noch protokolliert, die Datei bleibt nur beim Einlesen im Arbeitsspeicher.

Gespeichert werden je Quartal, Bereich und Ziffer nur Anzahl und Summe und je Kürzel die Anzahl, dazu die eingetragenen Zahlen zum Quartal. Keine Patientendaten, nicht die Datei, keine LANR und BSNR. Aus der Datensicherung kommen dieselben Summen und dazu Fall- und Patientenzahlen, verschlüsselt und nur vom gewählten Rechner; die Sicherung bleibt auf dem T2med-Server. Zahlen je Benutzer sind ausgeschaltet (Leistungskontrolle von Beschäftigten); Beträge je Benutzer gibt es nicht. Auch die Prüfzeit je Arzt ist ab Werk aus.

Hinweise je Patient liegen in einer eigenen verschlüsselten Datei: Patientennummer, Ziffern, Tage und die Diagnosen, die eine Regel braucht, nur der letzte Stand. Keine Namen, die kommen erst bei der Anzeige aus dem Patientenverzeichnis. Gelöscht wird beim Ausschalten sofort und nach 30 Tagen ohne neue Lieferung; in der Datensicherung sind sie nicht. Länger bleiben nur die Vermerke „jedes 2. Quartal“ und „nicht mehr im Programm“: verschlüsselt in der Datenbank des Moduls, bis jemand vier Quartale lang nicht mehr im DMP war.
Ebenso, was Patienten zu Vorarzt und Vorsorge in anderen Praxen sagen (Check-up, Hautkrebs-Vorsorge, Darmkrebs-Früherkennung, Bauchschlagader): aus dem Aufnahmebogen (Modul Fragebogen) oder von Hand beim Patienten unter „Laut Patient“ eingetragen, mit Name und Tag. Nur feste Werte zur Patientennummer, verschlüsselt. Sie zählen in den Hinweisen, in der Vorsorgeliste und beim Vormerken im Recall; was diese Praxis im selben oder einem späteren Jahr abgerechnet hat, geht vor. Gelöscht zehn Jahre nach der letzten Angabe, 30 Tage nachdem der Patient aus dem Verzeichnis gelöscht ist, und beim Ausschalten sofort. Neue Bögen zählen ab der nächsten täglichen Berechnung.
Eine Aufgabe, der Zähler und die Patientenkarte nennen weder Ziffer noch Grund.

### Fenster „Offene Ziffern“

Klick in T2med auf das GDT-Gerät „Offene Ziffern“ (Kürzel `PHAO`, reiner Hinweg): Der Agent zeigt am selben PC die Fragen zum Patienten, ohne Browser (`src/Fenster.php`, `core/client/starter/offen.go`, `docs/MODUL-SCHNITTSTELLE.md`). Ab Werk aus.

- Nur wenn an diesem PC jemand mit dem Recht „Hinweise je Patient“ in Praxisherz angemeldet ist. Sonst steht dort „Bitte in Praxisherz anmelden“, ohne Patientendaten.
- Zugeordnet wird nur über die Patientennummer. Passt das Geburtsdatum nicht dazu, bleibt das Fenster leer.
- Der kurze Satz steht an der Regel im Paket (`kurz`, höchstens 60 Zeichen, ohne Diagnose), sonst der allgemeine Satz ihrer Art. Mit `nur_arzt` erscheint sie dort nicht.
- Der Inhalt steht nur im Speicher, nie im Protokoll, und ist nach 60 Sekunden weg.

## Was man braucht

T2med mit Zugang zu den Statistiken. Für den Vergleich ein früheres Quartal, am besten das aus dem Vorjahr. Für „Aufgabe daraus machen“ das Modul Aufgaben.

## Einrichten

1. Module → Auswertung installieren.
2. Rechte unter Einrichtung → Benutzer und Gruppen vergeben.
3. Auswertung → Einlesen: Dateien hineinziehen und beim ersten Mal die Fachrichtung bestätigen. Das Bundesland kommt aus Praxis → Öffnungszeiten.
   Danach unter Einstellungen → Regelpakete die HZV-Verträge ansehen; vorgewählt sind die, die in Ihren Zahlen vorkommen.
4. Ohne Dateien (freiwillig): Einlesen → Zahlen aus T2med und den Schritten dort folgen. Es braucht den Praxisherz-Agent auf dem T2med-Server und die Zuordnung, die ein Admin in Praxisherz lädt (mit gültiger Lizenz). Dort stehen auch Ordner und Uhrzeiten der Datensicherung.
5. Zuschläge → Offene Fragen beantworten (ja oder nein, eine Antwort gilt für alle Verträge, je Vertrag änderbar), den Rest unter Einstellungen → Zuschläge der KV und HZV-Pauschalen, danach je Quartal Zuschläge → Zahlen zum Quartal.

Der Weg in T2med steht unter Hilfe → „Abrechnung auswerten“.

## Regelpakete pflegen

Alles, was sich mit Land, Vertrag oder Quartal ändert, steht in `pakete/`, nie im Programm:

| Ordner | Inhalt |
| --- | --- |
| `bund/<fach>/` | EBM, GOÄ, Prüfzeiten, bundesweite Vergleichswerte |
| `kv/<LAND>/<fach>/` | Ziffern, Zuschläge, Prüfschwellen (`pruefung`) und Vergleichswerte der KV |
| `hzv/<LAND>/<vertrag>/<fach>/` | genau ein Vertrag: Namen und Beträge seiner Ziffern, Regeln, Pauschalen |
| `kranz/<LAND>/<vertrag>/` | Ziffernkranz: welche Ziffern der KV zum Vertrag gehören, mit Zeitraum und Seite |

Die Datei heißt nach dem ersten Quartal, für das sie gilt. Das Quartal der Statistik bestimmt den Stand. Eine Ziffer gilt nur mit ihrem Vertrag; fehlt etwas, springt nichts anderes ein. Aufbau, Felder und Beispiele: `docs/REGELPAKETE.md`.

Für Quartale nach `geprueft_bis` rechnet das Modul weiter, warnt aber deutlich. Einmal im Quartal, sobald der neue EBM da ist:

1. `php lib/regelstand.php` prüft alle Pakete und sagt, bis wann sie geprüft sind.
2. Die unter `quellen` genannten Seiten öffnen: EBM der KBV, Gebührenordnung und Honorarverteilung der KV, Honoraranlage je HZV-Vertrag.
3. Nichts geändert: nur `geprueft_bis` und `geprueft_am` weitersetzen. Geändert: neue Datei ab diesem Quartal, nur mit den geänderten Abschnitten. Beträge und Schwellen alter Dateien nie ändern, sonst stimmen frühere Quartale nicht mehr.
4. `php lib/regelstand.php <alt.json> <neu.json>` zeigt jede Änderung. Diese Liste von einer zweiten Person gegen die Quellen lesen lassen.
5. `php tests/pakete.php`, `php tests/regeln.php`, neue Version des Moduls, Release-Notiz.

Nichts wird aus dem Internet geholt. Bis eine neue Version da ist, lassen sich einzelne Beträge in den Einstellungen ändern. Vorbereitet, aber ohne Schlüssel und Abruf: signierte Pakete in `<daten>/pakete`.

**Bosch BKK und SVLFG (LKK):** Wie T2med diese beiden Verträge nennt, ist nicht belegt. Praxisherz erkennt sie am Namen der Kasse (`zuordnung` im Paket). Ohne Wahl unter Einstellungen zählen sie erst, wenn sie in der HZV-Statistik vorkommen; ist schon gewählt, setzt ein Admin den Haken selbst. Heißen sie in T2med anders, stehen sie wie jeder unbekannte Vertrag mit ihrem Kürzel und ohne Regeln da.

**Bosch BKK im BKK-Vertrag:** Laut Teilnahmeerklärung bilden Praxisprogramme die Bosch BKK und die übrigen Betriebskrankenkassen in einem gemeinsamen Modul ab. Führt T2med beide unter dem BKK-Vertrag, rechnet Praxisherz auch Patienten der Bosch BKK mit den Beträgen der BKK. Aus den Summen lässt sich das nicht trennen. Einige Kürzel der Bosch BKK (BBP, VP, ZP, GU, HKS) haben keine Zahl und kommen aus der Sicherung nicht an; danach fragt Praxisherz deshalb nie.

## Regeln der Hinweise pflegen

Abschnitte je Paket: `regeln` (Fragen je Patient), `impfungen` (Suche nach offenen Impfungen), `neu` (noch nie abgerechnet), `letzte` (Ziffern, deren letzten Tag der Agent mitschickt, zusammen höchstens 40). Jede Frage bleibt eine Frage und hat eine Quelle.

- Bedingungen in `wenn` stehen in `src/Patientenhinweise.php` (`WENN`); Unbekanntes lehnt das Modul ab. `teile` fasst mehrere Leistungen in einer Frage zusammen (`docs/REGELPAKETE.md`). Beispiele: `grenzen` (Höchstzahlen und Ausschlüsse eines Vertrags), `serie` (Folgedosis fällig), `alter_monate_ab|_bis`, `alter_ueber_je_ziffer`, `tag_von|tag_bis`, `monate`, `abgerechnet_ueber`, Zeitraum `saison`.
- Fehlt dem Agent eine Angabe (`braucht`), bleibt die Regel still und steht unter „Regeln“ mit dem Grund. Neue Ziffern in `letzte` wirken erst mit der nächsten Sicherung.
- Wer in Listen, Suchen und bei Potenzialen fehlt, entscheidet nur `Patienten::auslassen()`. Zahlen je Gruppe liefert `Pruefliste::summen()`.
- Nach jeder Änderung `php tests/hinweise.php` und `php tests/patienten.php`.

## Rechte

| Recht | Wofür |
| --- | --- |
| Statistik der Abrechnung ansehen | Übersicht, Ziffern und Zuschläge, Excel und PDF, Hinweise als geprüft vermerken |
| Geldbeträge der Praxis sehen | Bescheide; Eurobeträge auf allen Seiten und in Excel und PDF; ohne das Recht liefert sie der Server nicht aus |
| Zahlen je Arzt sehen | Tabellen und Filter je Arzt, einzelne HZV-Nachweise bei mehreren Ärzten; Prüfzeit je Arzt nur, wenn ein Admin sie eingeschaltet hat |
| Statistikdateien einlesen und entfernen | Einlesen, Bescheide einlesen und löschen (mit dem Recht auf Geldbeträge), Marken „vorher und nachher“, „Alles jetzt lesen“, Zahlen aus der Sicherung löschen |
| Hinweise je Patient ansehen und erledigen | Patienten, Ziffernsuche, Listen, Nachmelden, Hinweis an der Patientenkarte; Regeln nur ansehen |

Wer schon „ansehen“ hatte, behält Beträge und Zahlen je Arzt; unter Benutzer und Gruppen fragt Praxisherz, ob das so bleiben soll. Alle fünf sind für MFA nicht vorgegeben. Einstellungen ändern und das Lesen der Sicherung einschalten dürfen nur Administratoren.

## Haftung

Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.
