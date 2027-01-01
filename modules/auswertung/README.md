# Auswertung

Vergleicht die Abrechnungsstatistik aus T2med je Quartal: Was hat sich geändert, was ist neu, was fehlt? Stand und Änderungen: `RELEASE.md`.

## So sieht es aus

![Übersicht mit Umsatz, Fällen und „Abrechnung prüfen“](../../docs/screenshots/auswertung-start.png)

![Hinweise je Patient](../../docs/screenshots/auswertung-patienten.png)

![DMP: wer ist dran?](../../docs/screenshots/auswertung-dmp.png)

![Bescheide einlesen und Werte übernehmen](../../docs/screenshots/auswertung-bescheide.png)

![Vorhaltepauschale: 10 Voraussetzungen und Sicherstellungszuschlag (erfundene Zahlen)](../../docs/screenshots/auswertung-vorhaltepauschale.png)

![Zuschläge: Dazu kommt voraussichtlich (erfundene Zahlen)](../../docs/screenshots/auswertung-zuschlaege.png)

## Was es kann

- **Einlesen:** Die drei Dateien aus der Statistik von T2med (EBM-Ziffern, HZV, GOÄ-Ziffern) zusammen hineinziehen. Die Art steht in der Kopfzeile, das Quartal wählen Sie. Vor dem Übernehmen sehen Sie Zeilen und Summe.
  Ersetzen und Entfernen lassen sich rückgängig machen. Passt eine Datei nicht oder enthält sie Angaben zu Patienten, wird sie als Ganzes abgelehnt.
- **Zahlen aus T2med:** Statt der Dateien liest der Praxisherz-Agent auf dem T2med-Server nachts die Datensicherung und schickt nur Summen. Ab Werk aus. Die Seite zeigt Zustand, nächsten Schritt und den Vergleich mit den Dateien.
  Bis der Vergleich stimmt, steht „noch nicht geprüft“. Gibt es für ein ganzes Quartal beides, gilt die Datei; doppelt gezählt wird nie.
- **Patienten** (freiwillig, ab Werk aus): Bei wem fehlt etwas, was geht nicht zusammen? Links die Liste, rechts der Patient mit Fragen in einer Zeile (Grund und Quelle zum Aufklappen) und bisherigen Ziffern. „Geprüft“, „Ausblenden“ und „Aufgabe“; danach kommt der nächste.
  „Je Regel“ zeigt jede offene Frage einmal mit Zahl der Patienten und Betrag, dazu Ziffern, die Sie noch nie abgerechnet haben (mit „bei uns nicht benutzt“).
- **KV und HZV im Vergleich:** Beim Patienten ohne HZV und in der Liste „HZV möglich“ steht, was dieselben Leistungen je HZV-Vertrag gebracht hätten, mit jedem Posten, mit dem, was die Pauschale schon bezahlt, und dem, was weiter über die KV läuft. Höchstens vier ganze Quartale, heutige Beträge, vor Verwaltungskosten. Eine Schätzung, keine Aufforderung; nur mit dem Recht auf Beträge.
- **Vertretungspatient:** Knopf unter der Patientenkarte, mit Rückfrage. Danach fragt die Auswertung bei ihm nicht mehr nach DMP, Vorsorge, Impfungen, der Chronikerziffer mit H und der Teilnahme an der HZV und lässt ihn in den Listen dazu weg. Andere Fragen und alle Summen bleiben; „Zurücknehmen“ genügt.
- **HZV-Vertretung vergessen?** Ist ein Patient bei einer anderen Praxis in der HZV und stehen seine Ziffern bei der KV, warnt die Auswertung rot und ganz oben, mit Ziffern, Vertrag und dem, was in T2med zu tun ist. Ist die Vertretung aktiviert, fragt sie nach der Vertreterpauschale und nach Ziffern, die noch bei der KV stehen. Das vorige Quartal zählt mit, bis seine Abrechnung abgeschickt ist. Den Vertrag nennt T2med oder Sie von Hand („HZV bei anderem Arzt“). Ob die Vertretung in T2med schon eingetragen ist, sieht Praxisherz auch ohne HZV-Ziffern, sobald der neue Praxisherz-Agent auf dem T2med-Server läuft.
  Einzelne Ziffern lassen sich je Vertrag abschalten: am Vorschlag, unter „Ziffern“ und in der Liste „In unserer Praxis nicht benutzt“ (Einstellungen oder „Je Regel“). Dann fragt Praxisherz nirgends mehr danach; Abgerechnetes wird weiter geprüft und gezählt.
  In jeder Liste öffnet der runde Pfeil ganz rechts die Akte in T2med (mit dem Praxisherz-Agent am PC).
  Bei HZV-Patienten zeigen die Hinweise auch Zusatzmodule ihres Vertrags, zum Beispiel die jährliche Früherkennung bei Diabetes. Was ein Gerät, eine Genehmigung oder eine Meldung braucht, kommt erst, wenn Sie es unter „Einstellungen“ → „Ärzte und Qualifikationen“ ankreuzen.
  Praxisherz fragt hier lieber zu wenig: Gefäße (3003) erst ab dem 66. Geburtstag, die COPD-Kontrolle der IKK nur nach einer 03330A, die Onkologie 0002 im Quartal der Diagnose und in den drei danach, die 3101N nur, wenn der Patient auch vor der Diagnose da war. Als bekannte Folgekrankheit gelten auch allgemeinere ICD-Codes, zum Beispiel I73.9.
  Oben stehen nur „Prüfen“, „Listen“ und „Nachmelden“. Unter „Listen“: Ziffernsuche (zum Beispiel Geriatrie in diesem Quartal offen, fehlende Impfungen, Palliativ, je Voraussetzung der Vorhaltepauschale), Listen (Chroniker mit Drucken, CSV, der Gruppe „Nur ein Dauermittel?“ zur 03100 und den Chronikerregeln von KV und HZV-Verträgen zum Vergleich, HZV ohne Kontakt, HZV möglich, Vorsorge mit „für alle eingeschriebenen vormerken“) und die Regeln mit Quelle.
  Die Seite „DMP“ zeigt, wer in diesem Quartal dran ist: letzte Gelegenheit, noch einzuladen, noch nicht verschickt, neu einschreiben und wen Sie ansprechen können. Filter lassen sich verbinden. Einladen mit Terminvorschlag, Fragebogen und Blutabnahme, einzeln oder als nächste Gruppe, dazu Anrufliste und „Will kein DMP“. Wer in diesem Quartal schon da war, steht zuerst. Jede Zeile zeigt die letzten fünf Quartale je Programm; „Erledigt“ und der Abstand (jedes oder jedes 2. Quartal) sind dort direkt anklickbar. Von selbst eingeladen wird nur, wenn ein Admin es einschaltet. Vermerke liegen verschlüsselt in der Datenbank des Moduls und damit in der Datensicherung.
  Die Liste der DMP-Datenstelle („Reminder“, PDF) lässt sich auf die Seite ziehen. Was darauf steht, geht jeder Berechnung vor: wer erwartet wird, wem die Ausschreibung droht, was eingegangen und was nachzureichen ist. Unklare Patienten ordnen Sie einmal zu. Die PDF wird nicht gespeichert, Versichertennummer und Kasse werden nicht übernommen.
- **Übersicht in fünf Reitern**, nie mit Patientennamen; jeder Reiter rechnet nur, was er zeigt. Eine überschrittene Schwelle steht über dem Inhalt als rote Zeile. Mehr als diese fünf gibt es nicht; was dazugehört, steht in einer zweiten Zeile darunter.
  „Überblick“, auf einen Blick: vier Kennzahlen, Verlauf und „Abrechnung prüfen“ (Wird gestrichen, Bitte prüfen, Nachtrag, Potenziale; ein Klick zeigt die Patienten), dazu höchstens ein Satz, wenn etwas fehlt.
  „Umsatz“: Kennzahlen über acht Quartale als vier Kacheln mit Diagramm (gestrichelt das Jahr davor) oder als Tabelle: Umsatz, KV-Fälle und HZV-Patienten, Fallwerte neben der Fachgruppe, dazu HZV-Anteil, Chroniker, Gespräche. Was fehlt, heißt „fehlt“, nie 0.
  Dazu EBM, HZV und GOÄ mit Verlauf, Zuschläge, Zahlen aus T2med, Vorhaltepauschale, Marke „vorher und nachher“.
  „Zuschläge“, „Ziffern“: siehe unten.
  „Grenzen“: Grenzen im Quartal (Gespräche 03230, Psychosomatik in der HZV mit Höchstzahl, Prüfzeit), Prüfzeit je Tag als Kalender, Vergleich mit der Fachgruppe (veröffentlicht mit Quartal oder eigener Wert).
  „Überblick → Praxis und Patienten“: „Abrechnung prüfen“ getrennt nach KV, HZV und Privat, Alter der Patienten (unter 5 verborgen), die häufigsten offenen Regeln, ergänzte und fehlende Beträge. Überall: Beträge ausblenden, Excel und PDF.
- **Umsatz mit Zuschlägen:** Umsatz, Fallwerte, Verlauf, Excel und PDF rechnen nach den Regeln von Praxisherz mit allem, was KV und HÄVG zusetzen, vor Abzug der Verwaltungskosten. Klein daneben steht die Zahl aus T2med, zum Aufklappen jeder Posten mit Rechenweg und Quelle.
  Die Grundpauschale der HZV (0000) zählt je Patient und Quartal einmal, auch wenn T2med 0 € oder jeden Kontakt nennt; die Zahl der Patienten kommt aus der Sicherung oder von Hand. Was mangels Angabe fehlt, steht unter „Noch nicht drin“.
  Verglichen wird immer mit gleichem Inhalt: Fehlt in einem Quartal eine Angabe, bleibt der Posten auf beiden Seiten draußen, und ein Satz nennt ihn. Posten, die es erst seit Kurzem gibt, zählen als Änderung. Kleine Lücken (unter 1 % der Leistungen oder des Umsatzes) stören nicht. Kein Vergleich nur mit einem Quartal ohne Zuschläge oder wenn Fälle und Patienten aus verschiedenen Quellen kommen.
  „Noch nicht drin“ fasst je Vertrag zusammen, was offen ist, mit dem ungefähren Betrag, das Größte zuerst. Beträge gibt es ab dem 4. Quartal 2024 (Abschnitt `frueher` der Pakete), ohne Beleg als „Näherung“ mit dem Quartal, aus dem sie stammen.
- **Hinweise unter „Überblick → Veränderungen“:** links „Das sollten Sie ansehen“ und „Das läuft gut“, rechts die Einzelheiten je Arzt. „Geprüft, ist in Ordnung“ nimmt einen Hinweis weg, „Aufgabe daraus machen“ legt ihn im Modul Aufgaben an.
- **Vergleich** mit dem Vorjahresquartal, sonst mit dem Vorquartal. Ein laufendes Quartal ist ein Zwischenstand und meldet nie „weniger“.
- **Ziffern:** Tabelle mit Suche, Bereich, Vertrag oder Abrechnungsart, Leistung und „nur starke Änderungen“; ein Klick zeigt den Verlauf. „Nach Leistungen“ fasst EBM, HZV und Privat zusammen.
- **Bescheide** (Übersicht → Einlesen → Bescheide): viele PDFs auf einmal hineinziehen, Vertrag und Quartal erkennt das Modul. Gelesen werden Abrechnungsnachweise der HÄVG, die Honorarzusammenstellung der KV Bayerns, die Bewertung des Zuschlags 03060, die Richtigstellungsmitteilung und die Statistiken der Prüfungsstelle.
  Je Quartal steht Bescheid und eigene Rechnung Zeile für Zeile nebeneinander. Die Karte „Berechnung und Bescheid“ misst die eigene Rechnung an den Bescheiden und schlägt je Vertrag und für die KV einen pauschalen Zuschlag oder Abzug für Quartale ohne Bescheid vor (`src/Erfahrung.php`, nur Anzeige: „Erfahrung aus Bescheiden“, „voraussichtlich“). Den Abzug der HZV wegen Mengenbegrenzung schätzt `src/Kuerzung.php` je Vertrag aus den übernommenen Abzügen der letzten höchstens vier Nachweise, samt Nachträgen; er ist in der Berechnung schon abgezogen und lässt sich von Hand überschreiben. Ein Admin übernimmt Eingeschriebene, Patienten mit Kontakt, Chroniker, Kürzung, Fälle und Mitgliedschaft gesammelt; vorgewählt ist nur, was noch leer ist und wo der Bescheid vollständig ist und seine Summen aufgehen.
  Bezeichnungen sind für alle HZV-Verträge Bayerns außer der Bosch BKK hinterlegt. Kürzungen, die ein Nachweis für frühere Quartale nachholt, werden dort zugeschlagen, jede nur einmal.
- **Nachmelden und prüfen** (Patienten → Nachmelden, mit dem Recht „patienten“): Aufgaben aus der Richtigstellungsmitteilung der KV und aus abgelehnten Leistungen der HZV-Nachweise. Je Patient steht da, was gestrichen wurde und was in der HZV nachzumelden oder bei der Chronikerpauschale zu prüfen ist, mit Vertrag, Ziffernkranz und Nachreichfrist; bei Abgelehntem der Grund als Frage und was inzwischen in T2med steht. Eine Diagnose nennt oder empfiehlt das Modul nie. Dafür braucht es das Patientenverzeichnis der Basis; ohne Verzeichnis werden nur die Regeln gelesen.
- **Vergleich mit der Fachgruppe** (Ziffern → Vergleich, nur KV; nur mit den Prüfschwellen des Landes, bisher Bayern): Anzahl je 100 Fälle neben der Fachgruppe, Leistungsgruppen, Altersgruppen (unter 5 Fällen verborgen), Verlauf je Ziffer über acht Quartale, Excel und PDF.
  Die Werte kommen aus den zwei PDFs der Prüfungsstelle Ärzte Bayern (HW0021, HW0024), die Sie unter „Einlesen“ mit hineinziehen. Fehlen sie, stehen dort Bundeswerte der KBV mit der Marke „Bund“.
  Rot heißt: alle bekannten Kriterien der Prüfungsvereinbarung erreicht. Gelb kommt früher und lässt sich noch früher stellen, Rot nicht. Im laufenden Quartal wird hochgerechnet, mit „noch x bis Gelb, noch y bis Rot“. Bundeswerte werden nie rot.
- **Ärzte und Qualifikationen** (Einstellungen): die einzige Stelle für Genehmigungen der KV und Meldungen an die HÄVG, je Arzt und für die Praxis, mit „gültig ab“ und „gültig bis“. Zuschläge und Hinweise richten sich danach. Abrechnungsnachweise schlagen Haken für die HZV vor und zeigen, wo eine Meldung fehlt.
- **Grenzen** (Übersicht → Grenzen → Im Einzelnen): je Grenze eine Ansicht für 03230, 35100, 35110, Psychosomatik in der HZV mit Höchstzahl, Video und Prüfzeit mit Praxis, Ärzten (eigenes Recht), acht Quartalen und Fundstelle.
- **Behandlungsprogramme (DMP):** Kennt das Paket der KV die Beträge, zählen die Dokumentationen aus der Sicherung zum Umsatz der KV, je Programm mit Erst- und Folgedokumentation und Mehraufwand. Gerechnet wird nur, was rechtzeitig exportiert ist. Nicht Verschicktes, Verspätetes und Verfallenes steht mit Betrag daneben.
- **Zuschläge:** „Dazu kommt voraussichtlich“ schätzt, was KV und HÄVG selbst zusetzen (Vorhaltepauschale, NäPa, Laborbonus, 97009, HZV-Pauschalen), mit Rechenweg und Quelle je Posten, und zieht die Verwaltungskosten ab. Brutto stehen diese Posten in jeder Umsatzzahl.
  Steht ein Betrag schon in der Datei, kommt er nicht noch einmal dazu. Fehlt eine Angabe, steht dort „Bitte eintragen“ statt eines geratenen Betrags.
- **Fehlende Beträge:** Kennt Praxisherz für Vertrag, Ziffer und Quartal einen geprüften Preis, gilt er, auch wenn T2med keinen oder einen anderen nennt. Die Liste „Ergänzt“ und die Liste „Anders als T2med“ zeigen jede Ziffer mit Quelle und Seite; gespeichert bleibt, was T2med nennt.
  Für Ziffern ohne bekannten Preis lässt sich unter „Eigene Beträge je Ziffer“ je Vertrag ein Betrag mit „gültig ab“ eintragen. GOÄ-Leistungen ohne Rechnung stehen nur als Schätzung daneben, nie im Umsatz.
- **Vorhaltepauschale: 10 Voraussetzungen:** je Punkt Anteil, Schwelle und wie viel fehlt, dazu die vier Bereiche der 97009.
- **Regelpakete:** Bund, KV und jeder HZV-Vertrag einzeln, passend zu Bundesland und Fach. Mitgeliefert sind Hausarzt (Bund) und die KVen aller Länder außer Bayern. Die KV Bayern und die HZV-Verträge laden Sie als Zusatzinhalte: Einrichtung → Verbindungen → Freischaltung, „Zusatzinhalte laden“. Fehlt etwas für Ihr Land, steht es oben auf der Seite.
  - Bayern: die KV und acht HZV-Verträge (AOK, BKK, Bosch BKK, BAHN-BKK, Ersatzkassen, TK, IKK classic, SVLFG/LKK).
  - Baden-Württemberg: die KV und neun HZV-Verträge (AOK, Bosch BKK, BKK Landesverband Süd, BKK der GWQ, Ersatzkassen, TK, IKK classic, SVLFG/LKK, Knappschaft). Es gilt ab dem 4. Quartal 2026; frühere Quartale rechnen für die KV ohne Zuschläge. Warnfarben gegen die Fachgruppe und das Einlesen des Honorarbescheids gibt es dort noch nicht.

  - Berlin, Brandenburg, Bremen, Hamburg, Hessen, Niedersachsen, Nordrhein-Westfalen, Rheinland-Pfalz, Saarland, Sachsen, Schleswig-Holstein und Thüringen: je Land die HZV-Verträge, deren Honoraranlage veröffentlicht ist, und die KV mit Impfungen und, soweit öffentlich, Wegepauschalen, Kennzeichen und Impfbeträgen. Zuschläge, Prüfschwellen und DMP-Beträge der KV fehlen noch. In Nordrhein-Westfalen wählt ein Admin Nordrhein oder Westfalen-Lippe.
  - Sachsen-Anhalt und Mecklenburg-Vorpommern: nur die KV, keine HZV-Verträge.

  Die Pakete der neuen Länder sind aus veröffentlichten Unterlagen gebaut und noch in keiner Praxis erprobt. Was ein Paket nicht enthält, nennt es selbst unter „nicht“. Ohne Zusatzinhalte steht die HZV nur als Summe da. Die Zuordnung der Ziffern zu Leistungen lässt sich ändern, alles andere steht unter „Sonstige“.

## Was die Zahlen sagen und was nicht

- Ein Hinweis nennt eine geänderte Zahl, nie den Grund. Welche Patienten dahinterstehen, zeigt nur T2med.
- Die Zuschläge sind eine Schätzung, nicht der Honorarbescheid. Was bewusst nicht gerechnet wird, steht auf der Seite unter „Das rechnet Praxisherz nicht“.
- Gezählt wird nur, was in der Statistik steht. Eingetragen werden darf nur, was wirklich erbracht wurde und nötig war.
- Umsatz und Fallwerte sind geschätzt und brutto, nicht der Honorarbescheid. Auf der Seite „Ziffern“ stehen die Summen ohne Zuschläge.
- Der veröffentlichte Fallwert der KBV enthält die Zuschläge der KV, aber keine HZV und keine TI-Pauschale. Verglichen wird er deshalb mit der eigenen Zahl einschließlich Zuschlägen, ohne TI-Pauschale.
- Der Vergleich der Sicherung mit den Statistik-Dateien und die Warnfarben rechnen mit den Beträgen aus T2med, nicht mit den ergänzten und ohne Zuschläge.
- Ein Preis je Leistung wird mit der Anzahl malgenommen. Steht eine Ziffer öfter da, als der Vertrag bezahlt (zum Beispiel 1450 mehr als einmal im Quartal je Patient), ist die Summe zu hoch.
- Bei der Psychosomatik (35100, 35110) bezahlen die AOK und bis 3/2026 die BKK höchstens so viele Leistungen wie 25 % der Grundpauschalen. Ohne Betrag in der Datei steht sie deshalb unter „Zuschläge“ und braucht die Zahl der Patienten.
- Für die Impfungen der KV Bayern sind ab 2026 keine Preise mitgeliefert: Die Impfvereinbarung der KVB ist nur nach Anmeldung lesbar. AOK, Ersatzkassen, BKK und SVLFG zahlen wie die KV. Dort gilt der Betrag, den T2med im selben Jahr bei der KV nennt, sonst ein eigener Betrag je Vertrag. TK und BAHN-BKK nennen eigene Beträge, bei IKK classic und Bosch BKK stecken Impfungen in der Pauschale.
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
Ebenso, was Patienten zu Vorarzt und Vorsorge in anderen Praxen sagen (Check-up, Hautkrebs-Vorsorge, Darmkrebs-Früherkennung, Bauchschlagader): aus dem Aufnahmebogen (Modul Fragebogen) oder von Hand beim Patienten unter „Laut Patient“ eingetragen, mit Name und Tag. Nur feste Werte zur Patientennummer, verschlüsselt. Sie zählen in den Hinweisen, in der Vorsorgeliste und beim Vormerken im Recall; was diese Praxis im selben oder einem späteren Jahr abgerechnet hat, geht vor. Gelöscht zehn Jahre nach der letzten Angabe (Vorgabe und Mindestwert, einstellbar unter Einrichtung → Übersichten), 30 Tage nachdem der Patient aus dem Verzeichnis gelöscht ist, und beim Ausschalten sofort. Neue Bögen zählen ab der nächsten täglichen Berechnung.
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
3. Auswertung → Übersicht → Einlesen: Dateien hineinziehen und beim ersten Mal die Fachrichtung bestätigen. Das Bundesland kommt aus Praxis → Öffnungszeiten.
   Danach unter Einstellungen → Regelpakete die HZV-Verträge ansehen; vorgewählt sind die, die in Ihren Zahlen vorkommen.
4. Ohne Dateien (freiwillig): Einlesen → Zahlen aus T2med und den Schritten dort folgen. Es braucht den Praxisherz-Agent auf dem T2med-Server und die Zuordnung, die ein Admin in Praxisherz lädt (mit Freischaltung oder gültiger Lizenz). Dort stehen auch Ordner und Uhrzeiten der Datensicherung.
5. Zuschläge → Offene Fragen beantworten (ja oder nein, eine Antwort gilt für alle Verträge, je Vertrag änderbar), den Rest unter Einstellungen → Zuschläge der KV und HZV-Pauschalen, danach je Quartal Zuschläge → Zahlen zum Quartal.

Der Weg in T2med steht unter Hilfe → „Abrechnung auswerten“.

## Regelpakete pflegen

Alles, was sich mit Land, Vertrag oder Quartal ändert, steht in Regelpaketen, nie im Programm. In `pakete/` liegen Bund und die KVen aller Länder außer Bayern; die KV Bayern und alle HZV-Verträge sind Zusatzinhalte im selben Aufbau und nicht im Repository:

| Ordner | Inhalt |
| --- | --- |
| `bund/<fach>/` | EBM, GOÄ, Prüfzeiten, bundesweite Vergleichswerte |
| `kv/<LAND>/<fach>/` | (zwei KVen in einem Land: `NW-NO`, `NW-WL`) Ziffern, Zuschläge, Prüfschwellen (`pruefung`) und Vergleichswerte der KV |
| `hzv/<LAND>/<vertrag>/<fach>/` | genau ein Vertrag: Namen und Beträge seiner Ziffern, Regeln, Pauschalen |
| `kranz/<LAND>/<vertrag>/` | Ziffernkranz: welche Ziffern der KV zum Vertrag gehören, mit Zeitraum und Seite |

Die Datei heißt nach dem ersten Quartal, für das sie gilt. Das Quartal der Statistik bestimmt den Stand. Eine Ziffer gilt nur mit ihrem Vertrag; fehlt etwas, springt nichts anderes ein. Aufbau, Felder und Beispiele: `docs/REGELPAKETE.md`.

Für Quartale nach `geprueft_bis` rechnet das Modul weiter, warnt aber deutlich. Einmal im Quartal, sobald der neue EBM da ist:

1. `php lib/regelstand.php` prüft alle Pakete und sagt, bis wann sie geprüft sind.
2. Die unter `quellen` genannten Seiten öffnen: EBM der KBV, Gebührenordnung und Honorarverteilung der KV, Honoraranlage je HZV-Vertrag.
3. Nichts geändert: nur `geprueft_bis` und `geprueft_am` weitersetzen. Geändert: neue Datei ab diesem Quartal, nur mit den geänderten Abschnitten. Beträge und Schwellen alter Dateien nie ändern, sonst stimmen frühere Quartale nicht mehr.
4. `php lib/regelstand.php <alt.json> <neu.json>` zeigt jede Änderung. Diese Liste von einer zweiten Person gegen die Quellen lesen lassen.
5. `php tests/pakete.php`, `php tests/regeln.php` (mit `PRAXISHERZ_ZUSATZ=<Ordner>`, sonst übersprungen), neue Version des Moduls, Release-Notiz.

Das Modul selbst holt nichts aus dem Internet. Neue Regelpakete kommen mit einer neuen Version oder über die Basis: Einrichtung → Verbindungen → Freischaltung, „Zusatzinhalte laden“, mit Freischaltung oder gültiger Lizenz. Das Modul prüft Unterschrift und Aufbau selbst. Passt ein geladenes Paket nicht, gilt das vorige, dann der Bestand Ihrer früheren Version, dann das mitgelieferte; der Grund steht unter Einstellungen → Regelpakete. Einzelne Beträge lassen sich weiter in den Einstellungen ändern.

**Bosch BKK und SVLFG (LKK):** Wie T2med diese beiden Verträge nennt, ist nicht belegt. Praxisherz erkennt sie am Namen der Kasse (`zuordnung` im Paket). Ohne Wahl unter Einstellungen zählen sie erst, wenn sie in der HZV-Statistik vorkommen; ist schon gewählt, setzt ein Admin den Haken selbst. Heißen sie in T2med anders, stehen sie wie jeder unbekannte Vertrag mit ihrem Kürzel und ohne Regeln da.

**Bosch BKK im BKK-Vertrag:** Laut Teilnahmeerklärung bilden Praxisprogramme die Bosch BKK und die übrigen Betriebskrankenkassen in einem gemeinsamen Modul ab. Führt T2med beide unter dem BKK-Vertrag, rechnet Praxisherz auch Patienten der Bosch BKK mit den Beträgen der BKK. Aus den Summen lässt sich das nicht trennen. Einige Kürzel der Bosch BKK (BBP, VP, ZP, GU, HKS) haben keine Zahl und kommen aus der Sicherung nicht an; danach fragt Praxisherz deshalb nie.

## Regeln der Hinweise pflegen

Abschnitte je Paket: `regeln` (Fragen je Patient), `impfungen` (Suche nach offenen Impfungen), `neu` (noch nie abgerechnet), `letzte` (Ziffern, deren letzten Tag der Agent mitschickt, zusammen höchstens 40). Jede Frage bleibt eine Frage und hat eine Quelle.

- Bedingungen in `wenn` stehen in `src/Patientenhinweise.php` (`WENN`); Unbekanntes lehnt das Modul ab. `teile` fasst mehrere Leistungen in einer Frage zusammen (`docs/REGELPAKETE.md`). Beispiele: `grenzen` (Höchstzahlen und Ausschlüsse eines Vertrags), `serie` (Folgedosis fällig), `alter_monate_ab|_bis`, `alter_ueber_je_ziffer`, `tag_von|tag_bis`, `monate`, `abgerechnet_ueber`, Zeitraum `saison`.
- Fehlt dem Agent eine Angabe (`braucht`), bleibt die Regel still und steht unter „Regeln“ mit dem Grund. Neue Ziffern in `letzte` wirken erst mit der nächsten Sicherung.
- Wer in Listen, Suchen und bei Potenzialen fehlt, entscheidet nur `Patienten::auslassen()`. Zahlen je Gruppe liefert `Pruefliste::summen()`.
- Nach jeder Änderung `php tests/hinweise.php` und `php tests/patienten.php` (mit `PRAXISHERZ_ZUSATZ`).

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
