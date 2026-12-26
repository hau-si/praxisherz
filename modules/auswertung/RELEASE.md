# Auswertung – Release-Notizen

## 0.1.0-beta.8

**Braucht die Basis ab 0.22.0-beta.502.** Alle Beträge von Praxisherz sind geschätzt, nicht der Honorarbescheid. Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.

- **Zahlen für die Zuständigen:** Wer unter Einrichtung → Benutzer und Gruppen → Zuständigkeiten steht, sieht auf der Startseite, wie viele Patienten auf seinen Listen stehen. An die Basis gehen nur Zahlen, nie Namen oder Diagnosen.
- **DMP das ganze Quartal:** Für Zuständige steht die Zahl immer da. Der Hinweis für alle anderen kommt weiter erst sechs Wochen vor dem Quartalsende.
- **Vorsorge zählt nur, was noch zu tun ist:** Wer schon in den Recall gegeben ist oder einen Termin hat, zählt für Zuständige nicht mehr. Die Liste Vorsorge nennt beide Zahlen. Vor diesem Update Vorgemerkte zählen einmal wieder mit, bis Sie noch einmal auf „vormerken“ klicken; doppelt vorgemerkt wird niemand.
- **Bescheide:** Oben auf der Seite führen Links direkt zu „Berechnung und Bescheid“, zum Unterschied je Leistung und zu den übrigen Karten. Nach vielen Bescheiden lagen sie weit unten.
- **Nichts doppelt:** Wer eine Zahl über seine Zuständigkeit sieht, bekommt dafür keinen zweiten Hinweis.
- **Neu: Nur eine Dauerkrankheit (03100).** Unter Patienten → Listen → Chroniker gibt es die Gruppe „Nur ein Dauermittel?“. Dort steht, bei wem 03000 und 03220 abgerechnet sind, obwohl in der Akte nur eine Dauerkrankheit aus der Liste zur 03100 auffällt. Dann zählt, ob ein Dauermittel reicht. Medikamente sieht Praxisherz nicht, deshalb bleibt es eine Frage, und sie steht vor allem in dieser Liste, nicht unter „Abrechnung prüfen“. Ebenso, wenn die 03100 schon einmal dastand und wieder gelten könnte.
- **Im Zweifel keine Frage:** Schon ein Verdacht auf eine zweite Dauerkrankheit genügt, und der Patient fehlt in der Liste. Nicht jede Krankheit kommt aus T2med mit, Suchtkrankheiten nie.
- **Neue Prüfungen zur 03100:** zu wenige eigene Kontakte (Kontakte beim Vorarzt zählen hier nicht), Alter unter 18 oder ab 75, weitere Dauerkrankheit, weder persönlicher Kontakt noch Video. Neben der 03100 und im Quartal danach fallen jetzt auch 01437, 37314 und die Richtlinien-Psychotherapie auf.
- **Neue Prüfungen zur 03110:** ohne 03100 im Vorquartal, und zusammen mit der 88230.
- **Höchstens 8 %:** Unter Zuschläge steht, wie viele 03110 die Statistik zählt und wie viele die KV höchstens bezahlt. **Berichtigt:** Die Grenze wird kaufmännisch gerundet, wie der EBM es verlangt (bei 10 Fällen eine, vorher keine). Die Kürzung macht die KV; sie ist nicht eingerechnet.
- **Chronikerregeln im Vergleich** haben eine Zeile zur 03100: Voraussetzungen, Krankheiten in Worten, Alter und Betrag. Dazu ein Satz zur HZV: Dort gibt es keine eigene Regel dafür, die Chronikerpauschale gilt wie bisher.
- **Berichtigt:** Ein Tag nur mit der 03110 zählt jetzt als Kontakt. Wer im Quartal nach der 03100 nicht kommt, steht nicht mehr unter „Nicht da“.
- Die Hilfe zu „Fälle KV“ und „Euro je Fall“ erklärt, was die 03100 für zwei Quartale am Vergleich ändert.
- **Mehr Diagnosen aus T2med:** Um eine zweite Dauerkrankheit zu erkennen, holt Praxisherz einige weitere mit (zum Beispiel Vorhofflimmern, Herzschwäche, Epilepsie, Rheuma, Schuppenflechte). Sie bleiben verschlüsselt auf Ihrem Server.
- **Ruhiger rund um die 03100:** je Ursache nur noch eine Frage. An die 88230 erinnert Praxisherz nur, wenn der Patient persönlich da war oder per Video, nicht nach einem Telefonat. Stand im letzten Jahr die 03100, fragt es zuerst danach und nicht nach der 03220. Zwei Schlüssel für dieselbe Krankheit gelten nicht als zwei Krankheiten. Palliativ- und Geriatriefragen kommen jetzt auch neben der 03100.
- **Neu: Bauchschlagader in jedem Vertrag, einmal im Leben.** Bisher fragte Praxisherz nur bei AOK und KV. TK und BAHN-BKK bezahlen 01747 und 01748 selbst; bei BKK, Ersatzkassen, IKK classic, SVLFG und Bosch BKK steht dabei, dass beide über die KV laufen. Nach der Beratung fragt es einmal, ob der Ultraschall noch offen ist. Nach einem Wechsel aus der AOK zählt, was dort schon abgerechnet ist.
- **Neu: Beratung zur Darmkrebs-Früherkennung bei der BKK** (01740, 20,00 €, einmal ab 50 Jahren, seit 1. Oktober 2026). Bei den anderen Verträgen steht bei der Gesundheitsuntersuchung, worin sie enthalten ist.
- **Neu: 1790 schon vor der Gesundheitsuntersuchung (AOK).** Die Frage nennt alles, was am selben Tag dazugehört: 01732, ab 45 Jahren die 1790 und das Hautkrebs-Screening 01746, jeweils nur, wenn es wieder fällig ist. **Berichtigt:** Stand die 1790 im letzten Kalenderjahr da, fragt Praxisherz nicht mehr danach. Zweimal in zwei Kalenderjahren fällt auf.
- **Neu: Hautkrebs-Screening bei TK, BAHN-BKK, BKK und SVLFG,** auch in der Liste Vorsorge und im Recall. TK, BAHN-BKK und BKK einmal in zwei Kalenderjahren, SVLFG jedes Kalenderjahr, jeweils ab 35 und nur mit eingetragener Genehmigung. Sind bei AOK, TK, BAHN-BKK oder BKK Untersuchung und Hautkrebs-Screening beide fällig, ist es eine Zeile.
- **Berichtigt:** Bei Ziffern der HZV mit führender Null konnte ein einziger Eintrag doppelt zählen, wenn eine Frage weiter als fünf Quartale zurückblickt.
- **Berichtigt: Hautkrebs-Screening über die KV** zählt jetzt nach Kalenderjahren (2025 gemacht, 2027 wieder), nicht mehr nach 24 Monaten.
- **„Laut Patient“ beim Patienten:** Vorarzt und Vorsorge in anderen Praxen (Check-up, Hautkrebs-Vorsorge, Darmkrebs-Beratung, Darmspiegelung, Bauchschlagader), aus dem Aufnahmebogen (Modul Fragebogen ab 0.1.0-beta.120) oder dort von Hand eingetragen, geändert und gelöscht, mit Name und Tag. Das Jahr genügt. Was von Hand eingetragen ist, bleibt, auch wenn ein neuer Bogen kommt; sonst gilt der neueste.
- **Die Hinweise rechnen damit:** Einmaliges (Beratung zur Darmkrebs-Früherkennung, Bauchschlagader) entfällt, wenn es schon war. Check-up und Hautkrebs-Screening stehen erst nach ihrem Abstand wieder an, ebenso unter Listen → Vorsorge und beim Vormerken im Recall. Was Ihre Praxis im selben oder einem späteren Jahr abgerechnet hat, geht vor. „Weiß nicht“ und „noch nie“ zählen nicht als erledigt.
- **Hausarztwechsel (03220H):** Die Antwort des Patienten steht bei der Frage; hat er „nein“ angegeben, entfällt sie.
- Gespeichert werden nur feste Werte zur Patientennummer, verschlüsselt und mit in der Datensicherung. Neue Bögen zählen ab der nächsten täglichen Berechnung, Eingaben von Hand sofort. Nicht auf der VM geprüft.
- **Nicht geprüft:** nur mit erfundenen Patienten getestet, nicht mit einer echten Abrechnung. Welche Krankheiten als zweite Dauerkrankheit gelten, ist eine Auswahl von Praxisherz, keine amtliche Liste.

## 0.1.0-beta.7

**Braucht die Basis ab 0.22.0-beta.501.** Alle Beträge von Praxisherz sind geschätzt, nicht der Honorarbescheid. Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.

- **Neu: Einlesen → Bescheide.** Ziehen Sie die PDFs hinein, gern viele auf einmal: Abrechnungsnachweise der HÄVG, Honorarzusammenstellung der KV Bayerns, Bewertung des Zuschlags 03060 und die Statistiken der Prüfungsstelle. Vertrag und Quartal erkennt Praxisherz selbst. Je Datei steht das Ergebnis da; eine unlesbare hält die anderen nicht auf.
- **Vergleich je Quartal:** Bescheid und Praxisherz Zeile für Zeile, der größte Unterschied zuerst. Dazu Kürzung, Verwaltungskosten, Korrekturen früherer Quartale und die Auszahlungsquoten.
- **Werte übernehmen:** Eingeschriebene, Patienten mit Kontakt, Chroniker, Kürzung, Fälle der KV, Mitgliedschaft im Hausärzteverband, aus allen Bescheiden auf einmal. Angehakt ist nur, was noch leer ist. Steht schon etwas anderes da, entscheiden Sie. Fehlen Seiten oder passen die Summen nicht zusammen, ist nichts angehakt.
- **Mehrere Ärzte:** Bekommt jeder Arzt einen eigenen Nachweis, lesen Sie einfach alle ein. Praxisherz zählt sie zusammen („2 Nachweise (2 Ärzte)“); jeder lässt sich aufklappen und einzeln löschen. Eine Berichtigung ersetzt nur den Nachweis desselben Arztes. Gehört genau ein Arzt aus „Ärzte und Qualifikationen“ dazu, steht sein Name da, sonst wählen Sie ihn; seine Merkmale gehen nur an ihn. Fehlt vermutlich noch ein Nachweis, steht das dabei, und es ist nichts vorgewählt. Ist ein Arzt ausgeschieden, tragen Sie bei seiner Teilnahme an der HZV „bis“ ein. Die einzelnen Nachweise sieht nur, wer „Zahlen je Arzt sehen“ darf; alle anderen sehen die Summe. Bei zwei Betriebsstätten gilt das ebenso für Honorarbescheid, Zuschlag und Richtigstellungsmitteilung.
- **Datenschutz dabei:** Gespeichert werden weder Name noch HÄVG-ID, LANR oder Betriebsstättennummer aus dem Bescheid, nur ein Prüfwert mit eigenem Schlüssel. Fehlt die Nummer auf einem Nachweis und passen die Zahlen nicht zum vorhandenen, wird er wie bisher nicht übernommen.
- **Nicht geprüft:** Mehrere Ärzte und Betriebsstätten sind nur mit erfundenen Bescheiden getestet.
- **Beanstandete Leistungen** werden gezählt, je Leistung und Grund. Für abgelehnte mit eigenem Wert entsteht eine Aufgabe (siehe unten).
- **Neu: Patienten → Listen → Vorsorge.** Ab wann steht Eingeschriebenen die nächste Gesundheitsuntersuchung zu? Ein Klick merkt sie für alle im Recall vor, auch für die, die erst später dran sind, mit Zahl und Rückfrage. Verschickt wird dadurch nichts. Ebenso beim Hautkrebs-Screening, wo ein Vertrag es regelt (AOK, Ersatzkassen).
- **Abstand geht mit in den Recall:** BKK und SVLFG jedes Kalenderjahr, AOK, Ersatzkassen, TK, BAHN-BKK und IKK classic jedes zweite, KV jedes dritte, zwischen 18 und 34 Jahren einmal. An den Recall gehen Patientennummer, Abstand, Datum der letzten Untersuchung und ob er aus der HZV kommt, nie der Vertrag. Bei „für alle“ gehen auch Patienten mit, die nicht mehr eingeschrieben sind, damit ein vorhandener Eintrag den Abstand der KV bekommt; neu vorgemerkt werden sie nicht.
- Reichen die Zahlen aus T2med nicht weit genug zurück, steht niemand zu Unrecht als fällig da: Diese Patienten fehlen in der Liste, mit Zahl.
- **Auch die KV-Hinweise zählen Kalenderjahre** (vorher 36 Monate; die Warnung „zu früh“ kam erst unter 24 Monaten). Die Richtlinie des G-BA war im Original nicht erreichbar; Grundlage sind ein Auszug und die Angabe der Praxis. Beim Hautkrebs-Screening der KV bleiben es zwei Jahre.
- **Neu: Einstellungen → Ärzte und Qualifikationen.** Je Arzt und für die Praxis setzen Sie Haken mit „gültig ab“ und „gültig bis“, zum Beispiel für Hautkrebs-Screening, Ultraschall, Langzeit-EKG, Psychosomatik, Akupunktur oder die NäPa. Jede Bezeichnung steht einmal da, mit getrennten Haken für KV und HZV und den Verträgen, für die sie zählt.
- **Eine Stelle statt vieler:** Genehmigungen unter „Regeln“ und die Schalter für NäPa, Psychosomatik, Telemedizin, arriba und die Bausteine einzelner Verträge kommen jetzt von dort. Ihre bisherigen Antworten sind übernommen, ohne Datum; frühere Genehmigungen stehen als „Noch keinem Arzt zugeordnet“ da. Tragen Sie dort den Namen ein. Der frühere Haken „Ultraschall“ steht jetzt bei Abdomen, Schilddrüse und Bauchaorta. Bitte prüfen. Eine frühere Antwort gilt nur für die Verträge, die danach gefragt haben; bei den anderen steht „noch offen“.
- **Das Datum zählt:** Zuschläge richten sich nach dem Quartal, fehlende Genehmigungen nach dem Tag der Leistung. Abgelaufenes zählt nicht mehr. Hat es ein Arzt der Praxis, zählt es für die Praxis.
- **HZV und KV gemischt:** Je Arzt steht dabei, an welchen HZV-Verträgen er teilnimmt und seit wann. Für einen Vertrag zählt ein Haken nur, wenn dieser Arzt teilnimmt oder der Vertrag auch Praxispartner gelten lässt. Kommt ein Arzt dazu, bleiben frühere Quartale unverändert.
- **Aus dem Abrechnungsnachweis vorgeschlagen:** Steht eine Qualifikation bei einem Vertrag, bei einem anderen nicht, lesen Sie „Bei … nicht gemeldet. Vielleicht nachmelden?“. Ein Nachweis ändert nur seinen eigenen Vertrag, auch mit eigenem Datum. Widerspricht er Ihrem Eintrag, ist nichts angehakt. Der Haken der KV wird daraus nie gesetzt.
- Welche Leistung eine Genehmigung der KV braucht, ist aus dem EBM belegt; die Fundstelle steht an der Zeile. Für Belastungs-EKG, Langzeit-Blutdruck, Allergologie und kleine Chirurgie gibt es keinen Beleg, deshalb nur den Haken der HZV.
- **Datenschutz:** Gespeichert werden Zahlen, bei Aufgaben zum Nachmelden und Prüfen dazu die Patientennummer und welche Qualifikation mit welchem Datum gemeldet ist. Die Datei, Namen, Geburtsdaten, Versichertennummern, Anschrift, Kontonummer, LANR und BSNR werden nicht gespeichert und nicht protokolliert.
- **Neu: Richtigstellungsmitteilung der KV Bayerns.** Je Regel sehen Sie, was gestrichen, ersetzt oder zugesetzt wurde, der größte Betrag zuerst.
- **Neu: Patienten → Nachmelden.** Hat die KV gestrichen, weil ein Patient in der HZV ist, entsteht daraus eine Aufgabe mit Vertrag, Ziffern, kurzer Anleitung und Frist. Eine gestrichene Chronikerpauschale steht dort und beim Patienten zum Prüfen. Ein Klick erledigt. Eine neuere Mitteilung ersetzt die alte, Erledigtes bleibt. Zwei Betriebsstätten mit eigener Mitteilung stehen nebeneinander, jede mit ihren Aufgaben.
- **Neu: Abgelehnte Leistungen aus den HZV-Nachweisen.** Hat die HZV eine Chronikerpauschale oder eine andere Leistung mit Wert abgelehnt, steht das unter Patienten → Nachmelden und beim Patienten: mit Grund und Regel des Vertrags, als Frage. Zeigt T2med inzwischen genug Kontakte oder eine passende gesicherte Diagnose, steht das dabei. War jemand am Tag der Leistung nicht im Vertrag, heißt die Aufgabe „Einschreibung prüfen“. Doppelt gemeldete Kontakte, Zurückgehaltenes und Korrigiertes werden nur gezählt.
- **Neu: Patienten → Listen → DMP ohne Termin.** Hier steht, wer im DMP ist und in diesem Quartal noch keine Dokumentation und keinen Termin bis zum Quartalsende hat. Oben steht, wem schon ein früheres Quartal fehlt. „Einladen“, „Anrufen“ oder für alle Angehakten „Einladen oder anrufen“: Praxisherz teilt dann selbst auf und nennt die Zahlen. Wer nicht dazukam, steht weiter in der Liste.
- **Jedes Quartal oder jedes 2. Quartal:** Vorgabe ist jedes Quartal. Mit einem Klick stellen Sie einen Patienten je Programm um. Das und „Nicht mehr im Programm“ bleiben auf Dauer gemerkt, auch in der Datensicherung. Den vereinbarten Abstand liefert T2med hier nicht mit.
- **War schon da?** Dann schlägt die Liste vor, die Dokumentation nachzusehen, statt einzuladen. „Erledigt für dieses Quartal“ und „Nicht mehr im Programm“ lassen sich zurücknehmen.
- **Zahl im Menü** in den letzten sechs Wochen des Quartals, abschaltbar unter Einstellungen → Hinweise. Kennt Praxisherz die Termine nicht, sagt die Liste das.
- **Behoben:** „In den Recall“ und „Auf die Anrufliste“ meldeten bei angehakten Patienten „Bitte zuerst Patienten anhaken“. Nach einem Klick in einer Zeile sprang die Seite in langen Listen ans Ende.
- **Patienten finden:** Name und Geburtsdatum vergleicht Praxisherz nur im Arbeitsspeicher mit dem Patientenverzeichnis. Zur Aufgabe gespeichert wird verschlüsselt die Patientennummer, nie Name oder Geburtsdatum. Passt niemand oder passen zwei, sagt Praxisherz nur die Zahl und die Seite im PDF.
- Die Nachreichfristen stammen vom Bayerischen Hausärzteverband, bei der BAHN-BKK aus dem Vertrag. Für Quartale vor dem 4. Quartal 2026 gilt der heutige Ziffernkranz als Anhalt.
- Übersicht und Zuschläge weisen darauf hin, wenn es zum Quartal einen Bescheid gibt. Der Umsatz bleibt die eigene Rechnung.
- **Alle HZV-Verträge Bayerns außer der Bosch BKK:** AOK, Ersatzkassen, TK, BKK, BAHN-BKK, IKK classic und SVLFG (LKK), auch die Impfungen. Eine Leistung, die im 3. Quartal 2026 auf keinem Nachweis stand, kann noch als „nicht erkannt“ dastehen; ihr Betrag zählt mit.
- **Kürzungen früherer Quartale:** Holt ein Nachweis eine Kürzung nach (zum Beispiel Ersatzkassen für 2025), schlägt Praxisherz sie dem Quartal vor, für das sie gilt, und nie zweimal. Steht dort schon ein anderer Betrag, sagt der Hinweis, was dazukäme; bitte prüfen, ob es schon enthalten ist.
- **Ersatzkassen:** Die Obergrenze steht je Kasse da. **BKK:** Patienten mit Kontakt je Altersstufe. **TK, IKK, SVLFG:** Bezahlte Zuschläge kommen als Vorschlag in die Angaben.
- **Neu: Berechnung und Bescheid.** Je Vertrag und für die KV steht da, wie weit die Berechnung von Praxisherz von Ihren Bescheiden abweicht, in Euro und Prozent. Daraus entsteht ein Vorschlag für einen pauschalen Zuschlag oder Abzug: der mittlere Wert der letzten höchstens vier vergleichbaren Quartale. Mit einem Klick gilt er für Quartale ohne Bescheid; die Zahl lässt sich ändern und wieder ausschalten.
- **Nur, wenn es passt:** Aus einem einzigen Quartal, bei wechselndem Vorzeichen oder großer Spanne steht „Trotzdem übernehmen“ da. Unter 0,5 % passt die Berechnung. Über 15 % gibt es keinen Vorschlag, sondern die drei größten Unterschiede und den Weg zur Einstellung. Bei großer Streuung um null heißt es „Schwankt, im Mittel ausgeglichen“. Lässt sich für denselben Unterschied noch ein Wert gezielt übernehmen, ist die Pauschale nicht vorgewählt. Passt die Berechnung später auch ohne Pauschale, steht das am Quartal; so zählt nichts doppelt.
- **„Erfahrung aus Bescheiden“** steht als eigene Zeile mit Betrag, Quartalen und der Summe „voraussichtlich“ bei Umsatz, Fallwerten und Zuschlägen, als Satz auch in Tabelle, Excel und PDF. Die reine Berechnung bleibt daneben stehen. Liegt der Bescheid vor, wirkt die Pauschale dort nicht mehr. Ein neuer Bescheid ändert Ihre Zahl nicht; der neue Vorschlag steht daneben. Warnfarben, Grenzen und der Vergleich mit der Fachgruppe rechnen nie damit.
- **Neu: Abzug der HZV wegen Mengenbegrenzung.** Bisher zählte nur der Anteil des letzten Nachweises. Jetzt schätzt Praxisherz je Vertrag aus den letzten höchstens vier Quartalen mit Nachweis (mittlerer Wert, höchstens zwei Jahre alt) und zeigt Prozent, Betrag, Spanne und Quartale bei Umsatz, Zuschlägen, Grenzen und in der Übersicht. Leistungen, die der Vertrag voll bezahlt (bei der AOK zum Beispiel die Strukturpauschale), zählen dabei nicht mit.
- **Später nachgeholte Abzüge** zählen zu dem Quartal, für das sie gelten. Für die neuesten Quartale steht dann „kann noch steigen“; ist eine Nachholung aus mindestens zwei Quartalen belegt, wird sie eingerechnet. Ohne Nachweis heißt es „unbekannt“, nicht 0. Der Anteil lässt sich unter „Bescheide“ von Hand eintragen und wieder auf automatisch stellen.
- **Nachträglich bezahlte Leistungen** stehen getrennt von den beanstandeten.
- **Neu: Chronikerziffer nach Hausarztwechsel.** Ist ein Patient mit gesicherter Dauerkrankheit erst seit Kurzem (wieder) bei Ihnen, fragt Praxisherz, ob er deswegen vorher bei einem anderen Hausarzt war. Dann zählen die Kontakte dort mit, und es gilt die 03220H, beim zweiten persönlichen Kontakt dazu die 03221H. Die Kontakte beim Vorarzt müssen in der Akte stehen. Praxisherz fragt nur, wenn die Zahlen vier Quartale zurückreichen. Ob jemand vor mehr als einem Jahr schon bei Ihnen war, sieht es meist nicht; nach einer bloßen Pause gilt das H nicht. Auch nicht, wenn der Vorarzt in diesem oder im vorigen Quartal die 03100 abgerechnet hat.
- **H vergessen, doppelt oder nicht mehr nötig:** Fehlt das H bei jemandem, der erst seit Kurzem da ist, oder steht es nur an einer der beiden Ziffern, fragt Praxisherz nach. Mit H entfällt die Frage nach fehlenden Kontakten. Ab dem vierten Quartal bei Ihnen fragt Praxisherz, ob das H noch nötig ist, und sagt dazu, wenn die eigenen Kontakte nicht reichen; vorgeschlagen wird das H dann nicht mehr. Waren es schon drei Quartale in Folge, steht ein ruhiger Hinweis in der Chronikerliste. Wer aus Ihrer HZV zur KV zurückkommt, wird erst gefragt, wenn er in drei Quartalen über die KV da war. Diese Fragen gelten für Bayern.
- **Vier-Quartale-Regel überall gleich erklärt**, mit den Ausnahmen des EBM: Hausarztwechsel, Neugeborene und Säuglinge, 03100 zwei Quartale zuvor. Bei Säuglingen fragt Praxisherz nicht mehr nach fehlenden Kontakten.
- **Neu: Chronikerregeln im Vergleich.** Unter Patienten → Listen → Chroniker steht zum Aufklappen, was die KV und Ihre HZV-Verträge verlangen, mit Quelle.
- **HZV:** Auch bei TK, BAHN-BKK und IKK classic fragt Praxisherz jetzt, ob eine erste 0003 zutrifft. Bei der AOK ersetzen zwei Hausbesuche der VERAH einen der beiden Kontakte, und die Frage nach einer ersten 0003 kommt nur, wenn die Diagnose auch im Vorquartal gesichert war. Ein H und die Vier-Quartale-Regel gibt es in der HZV nicht.
- **03220H und 03221H** zählen auch im Vergleich mit dem Bescheid der KV zur 03220 und 03221, wenn der Bescheid sie nicht getrennt nennt.
- Nicht belegt: ob die KVB ihre Regel zum H seit 2016 geändert hat. Eine neuere Angabe wurde nicht gefunden.
- Nur mit nachgebauten PDFs geprüft, nicht auf der VM.

## 0.1.0-beta.6

**Braucht die Basis ab 0.22.0-beta.500.** Alle Beträge sind geschätzt, nicht der Honorarbescheid. Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.

- **Grenzen im Quartal auf einen Blick:** Ziffern → Grenzen zeigt zuerst alle zusammen: Gespräche, Psychosomatik, Video, Prüfzeit und jede Ziffer, die einer Prüfschwelle nahe kommt. Die Karte auf der Übersicht zeigt dasselbe. Einzelheiten zu einer Grenze öffnen Sie mit einem Klick auf den Namen.
- **Obergrenze je Eingeschriebenem in der HZV:** AOK 85 €, Ersatzkassen 78 bis 82 €, TK, BAHN-BKK und Bosch BKK 76 € je Quartal. Ihr eigener Wert steht daneben. Die Grenze gilt für den Durchschnitt aller Ärzte im Vertrag, nicht für Ihre Praxis allein. Sie ist nicht fest eingebaut: Unter Zuschläge → Zahlen zum Quartal tragen Sie Kürzung, Gesamtsumme und Obergrenze aus dem Abrechnungsnachweis ein. Die Kürzung wird vom Umsatz abgezogen; Quartale ohne Nachweis schätzt Praxisherz mit dem Anteil aus dem letzten. Der Höchstanteil der Psychosomatik wird bei der AOK jetzt kaufmännisch gerundet. Bei den Ersatzkassen zusätzlich: eilige Besuche (1410Z), höchstens 10 % der Besuche.
- **DMP-Dokumentationen im Umsatz (Bayern):** Erst- und Folgedokumentationen für Diabetes, KHK, Asthma, COPD und Osteoporose, dazu der Mehraufwand, je Programm mit Rechenweg. Es zählt der Tag des Exports: gerechnet wird nur, was spätestens 10 Tage nach Quartalsende verschickt war. Noch nicht verschickte, verspätete und verfallene Dokumentationen stehen mit Betrag und Frist daneben. Fehlen zwei Folgedokumentationen hintereinander, weist Praxisherz darauf hin. Beträge belegt für das 4. Quartal 2025, sonst Näherung. Nötig sind der Agent ab 2.34.0 am T2med-Server und eine neue Fassung der Zuordnung.
- **Zusatzmodule der HZV Bayern je Patient:** Früherkennung bei Diabetes und Bluthochdruck (Blase, Nerven, Gefäße, Niere, bei der TK auch Leber). Ein Hinweis nennt, was in diesem Jahr noch offen ist; vorher schaltete eine erbrachte Untersuchung alle ab. Dazu Nachsorge (N-Ziffern, 3101N), Hautkrebs-Screening (AOK ab 18, Ersatzkassen jährlich), Bauchschlagader und zusätzliche Kinder- und Jugendvorsorge (AOK, J2 auch BKK), Onkologie 0002, Rufbereitschaft 3730, Pflegeheim 0008K, Geriatrie-Modul 3250, COPD (IKK) und Telemedizin der VERAH (BKK, ab 1. Quartal 2027). Je Patient zeigt sich nur, was es in seinem Vertrag gibt.
- **„Noch nie abgerechnet“** nennt diese Module ebenfalls; bei der Früherkennung bleiben die Untersuchungen stehen, die noch nie dabei waren.
- **Angaben der Praxis:** Neu ist „Module und Geräte für die HZV“ (Knöchel-Arm-Index, Lungenfunktion, Geriatrie-Modul, Heimvertrag, Rufbereitschaft). Danach fragt Praxisherz erst, wenn Sie es dort ankreuzen. Auch die 3003 (Gefäße) erscheint deshalb erst nach diesem Kreuz. Ultraschall (Leber, Bauchschlagader) und Hautkrebs-Screening der HZV brauchen das Kreuz bei der Genehmigung.
- **0002 oder 0003 bei der AOK:** Beide gehen nicht im selben Quartal. Die Frage nach der 0003 kommt erst, wenn die nach der 0002 beantwortet ist.
- **0000 und 0003 neben der Palliativpauschale 0001:** Bei Ersatzkassen, TK und BAHN-BKK fragt Praxisherz jetzt auch dann danach, bei den Ersatzkassen auch neben der 0002.
- **„Geprüft“** bleibt bei Fragen mit mehreren Leistungen stehen, wenn Sie danach eine davon eintragen.
- **„Noch nie abgerechnet“** zählt in der HZV je Vertrag. Die Patienten dazu sind nur noch die, bei denen eine dieser Ziffern offen ist.
- COPD-Früherkennung der IKK: Die Risiken stehen jetzt so da wie im Vertrag (Anhang 5).
- **HZV oder KV:** Steht bei einem eingeschriebenen Patienten etwas bei der KV, das zu seinem Vertrag gehört, fragt Praxisherz einmal je Quartal nach. Dabei steht, was in der Pauschale steckt und was als welche HZV-Ziffer läuft. Umgekehrt genauso, zum Beispiel bei der RSV-Impfung. Grundlage sind die Ziffernkränze aller sechs Verträge.
- **Grenzen der HZV-Verträge:** Ein Hinweis nennt Höchstzahlen und Ziffern, die nicht zusammen gehen, zum Beispiel 0004 und 0005 am selben Tag.
- **Grundpauschale:** Bei TK, BKK und BAHN-BKK zählt auch der Kontakt am Telefon oder per Video. Neben 0001 (TK, BAHN-BKK, Ersatzkassen) und 0002 (Ersatzkassen) wird jetzt ebenfalls gefragt.
- **BKK:** Besuche laufen seit 01.10.2026 als 1400. Stehen noch die alten Ziffern da, fragt Praxisherz nach. Liefert T2med zu 1400 keinen Betrag, rechnet Praxisherz mit 32,00 €.
- **Berichtigt:** Impfungen je Vertrag nach dem Ziffernkranz; die Impffragen gelten auch nach dem 4. Quartal 2026. Bei der IKK zählen 3250 und das geriatrische Assessment als Kontakt.
- **Neu in Bayern: HZV der Bosch BKK und der SVLFG (LKK)** mit Beträgen ab dem 4. Quartal 2024, Pauschalen, Zuschlägen und Fragen je Patient. Bei der Bosch BKK gelten ab dem 1. Quartal 2027 die neuen Beträge (Grundpauschale 44 statt 40 €, Videosprechstunde 11 statt 10 €, Zuschlag für PCM oder PA). Für die SVLFG ist für 2027 noch keine neue Honoraranlage veröffentlicht.
- **Wer nicht teilnimmt, merkt nichts davon:** Beide zählen erst, wenn sie in Ihrer HZV-Statistik vorkommen oder Sie den Haken unter Einstellungen → Regelpakete setzen. Haben Sie die Verträge schon gewählt, setzen Sie den Haken bitte selbst.
- **Name in T2med nicht belegt:** Praxisherz erkennt beide Verträge am Namen der Kasse. Steht im Namen etwas, das nicht dazu passt, zum Beispiel ein anderes Land, bleibt er ein unbekannter Vertrag. Führt T2med die Bosch BKK unter dem BKK-Vertrag mit, gelten für ihre Patienten weiter die Beträge der BKK.
- Zuschläge der Bosch BKK ohne eigene Ziffer (zum Beispiel für Vorsorge und Impfung) können Sie je Quartal eintragen.
- **Eine Frage nach der anderen:** Fragt Praxisherz nach der Palliativpauschale, wartet die Frage nach einer Pauschale, die daneben wegfiele, bis die erste erledigt ist. Das gilt für alle HZV-Verträge.
- **Anteil der Chroniker:** T2med liefert die Chronikerpauschale der Bosch BKK nicht als Zahl. Ihre Patienten bleiben beim Anteil der HZV deshalb außen vor.
- Nicht auf der VM geprüft, nicht mit echten Daten der Bosch BKK und der SVLFG.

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
