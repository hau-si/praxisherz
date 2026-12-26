# Kalender – Release-Notizen

## 0.1.0-beta.13

- **Recall:** Mit „Termin vergeben“ und nach dem Verlegen erfährt der Recall den Tag des Termins (ohne Uhrzeit). So zählt bei der Gesundheitsuntersuchung das Kalenderjahr des Termins und nicht das des Klicks.
- Wirkt mit der Basis ab 0.22.0-beta.501. Nur Tests, nicht auf der VM.

## 0.1.0-beta.12

- **Warteliste und Recall:** Ein über die Warteliste zugesagter Termin wird dem Recall gemeldet (Patientennummer, Geburtsdatum, Terminart und Tag; nie Name oder Uhrzeit). Passt die Terminart zum Anlass, ist die Erinnerung erledigt.
- „Nicht erschienen“ öffnet die Erinnerung im Recall wieder, auch wenn es bis zu sieben Tage später vermerkt wird. Bisher blieb sie erledigt.
- Braucht die Basis ab 0.22.0-beta.499. Nur Tests, nicht auf der VM.

## 0.1.0-beta.11

- **Nach dem Wiederherstellen einer Datensicherung** stehen Terminerinnerungen, automatische Anrufe, die SMS der Warteliste und Bestätigungen oder Absagen, die in der Sicherung noch warteten. Der Kalender weiß dann nicht, was seitdem abgesagt oder schon verschickt wurde. Ein Admin sieht kurz nach und klickt oben auf „Geprüft, weiter“. Erinnerungen, die bis dahin fällig waren, werden nicht nachgeholt; ungeklärte SMS stehen unter „SMS nicht verschickt“ oder in der Telefonliste. Neue Buchungen werden weiter bestätigt.
- **Fenster „Offene Ziffern“:** „Ist da“ kann es am selben PC öffnen (ab Werk aus, geschaltet unter Einrichtung → T2med).
- **Nächster Termin für die Auswertung:** nur der Tag je Patientennummer, ohne Uhrzeit und Terminart, und nur, wenn die Auswertung Termine lesen darf (ab Werk aus).
- **Online-Buchung:** Eine Handynummer, die nicht beim Patienten steht, bekommt höchstens drei Bestätigungen in 24 Stunden. Der Termin gilt trotzdem und steht unter „Bitte klären“.
- Eine unlesbare Buchung sperrt nur noch ihre eigene Zeit. Angehalten wird erst nach dreien nacheinander.
- Nicht mit echter Homepage, echten Anrufen, echter SMS oder auf der VM geprüft.

## 0.1.0-beta.10

Alles, was nach außen geht oder von selbst handelt, ist ab Werk aus.

- **Nach dem Update einmal nötig:** `sudo bash installer/install.sh` (neue Dienste für Warteliste und Anrufe, neue Austauschordner).
- **Kontrolltermin mit einem Klick:** Aus dem Sono-Befund oder über „Offen im Recall“ kommen Wunschzeit und Terminart mit. Ist der Termin vergeben, ist die Erinnerung erledigt; wird er abgesagt, kommt sie wieder.
- **Stichwort:** „Was braucht der Patient?“ findet Terminart, Dauer und Fragebogen. Die Antworten des Bogens stehen am Termin. Eine KI hilft auf Wunsch, wenn die Liste nichts findet; sie bekommt nur das Stichwort.
- **Warteliste:** Wird etwas frei, bieten Sie es per SMS mit Frist an, einem nach dem anderen. Zugesagt wird am Telefon. Wer inzwischen selbst gebucht hat, bekommt kein Angebot mehr.
- **Reihen:** auch im Abstand von Monaten; mit „ab hier alle“ verlegen Sie den Rest auf einmal.
- **Automatischer Anruf vor dem Termin** für Patienten ohne SMS und E-Mail, nur mit Zustimmung. Tag und Uhrzeit sagt der Computer erst nach dem Geburtsdatum. „Probe anrufen“ geht vor dem Einschalten. Braucht Telefon ab 0.1.0-beta.220.
- **Regeln je Terminart** (Alter, Versicherung, Höchstzahl) und „Bitte ansprechen“ sind nur Hinweise fürs Team. Eine Online-Sperre gibt es nur nach einem Gespräch und mit dem neuen Recht „Online-Sperre“, das niemand von selbst hat.
- **Wartende** mit Wartezeit, Selbst anmelden per QR-Aushang, Zahlen je Woche als Summen, Sprachwahl für die Homepage. Anmelden und Sprachen brauchen das Plugin ab 0.20.0.
- **Zettel** druckt das Modul Terminzettel mit Logo und QR-Codes. Antwortet es nicht, kommt der schlichte Zettel.
- Einrichtung → Übersichten nennt die Löschfristen von Warteliste, Sperren und Anrufen und ob die KI-Suche an ist.
- Datenbank-Fassung 11, die Umstellung läuft beim ersten Öffnen.
- **Vor dem Einschalten rechtlich prüfen lassen:** Höchstzahl je Versicherung, Zählen verpasster Termine, Online-Sperre, automatische Anrufe.
- Nicht geprüft: VM, echte Telefonleitung, SMS, WordPress, KI-Dienst, Bondrucker. Dokumente vor dem Termin hochladen ist nicht gebaut.

## 0.1.0-beta.9

- Einstellungen und Stände werden nur noch bei einer Änderung geschrieben, sonst höchstens alle paar Minuten. An der Bedienung ändert sich nichts. Nicht auf der VM geprüft.

## 0.1.0-beta.8

- **Akuttermin am Telefon buchen (ab Werk aus):** Wer anruft, drückt nach „Termin“ die 1 und wählt mit einer Taste eine von höchstens drei freien Zeiten. Bestätigt wird per SMS. Alle anderen Terminwünsche werden aufgenommen wie bisher.
- Einschalten unter Einstellungen → Am Telefon buchen. Nötig sind das Modul Telefon ab 0.1.0-beta.218 mit einfachem Ablauf und eine eingerichtete Stimme.
- Der Termin heißt zuerst „ohne Namen“ und steht unter „Bitte klären“. „Aufnahme anhören“ führt zum Anliegen, dort ordnen Sie den Patienten zu.
- An jedem Tag bleiben zwei freie Zeiten beim Team, und was auf der Homepage steht, bietet das Telefon nicht an. „Anhalten“ auf der Tagesseite wirkt sofort. Schiebt das Team dort ein, wo gerade jemand am Telefon wählt, gehört die Zeit dem Team.
- Grenze: höchstens 600 Zeitansagen. Bei Akutterminen von 5 Minuten reicht das für etwa 7 Stunden an jedem Werktag; sind es mehr, sagt der Kalender das.
- Zettel drucken am Bondrucker dieses PCs. Der Hinweis „Namen ausgeblendet“ ist so niedrig wie die neue Patientenleiste.
- Datenbank Fassung 10, neuer Dienst für das Telefonmenü; beides richtet das Update des Moduls ein. Mit echtem Asterisk 20 und nachgestelltem Anrufer geprüft; nicht mit echtem Telefon, SMS-Versand, T2med oder auf der VM.

## 0.1.0-beta.7

- **Arzt fällt aus:** Zeitraum antippen, ansehen, absagen. Vorher steht da, wer eine SMS oder E-Mail bekommt und wen Sie anrufen müssen. Die Nachrichten gehen erst nach 3 Minuten hinaus, so lange nimmt „Rückgängig“ alles zurück. Ein Grund steht nie in der Nachricht. „Früher zurück“ und „Länger weg“ ändern den Zeitraum später.
- **Neuer Termin gleich dabei:** Die Absage enthält einen Link zu einer neuen Zeit, wenn die Terminart online steht. Sonst steht dort „Bitte rufen Sie uns an.“
- **Telefonliste:** Wer keine SMS oder E-Mail bekommen kann, steht dort, der früheste Termin zuerst. Die nächsten freien Zeiten stehen als Knöpfe in der Zeile. Mehrere können gleichzeitig telefonieren.
- **Absagen fragt, wer absagt:** „Patient sagt ab“ ist vorgewählt; auf Wunsch geht eine kurze Bestätigung hinaus, auf der Telefonliste steht er nie. „Praxis sagt ab“: SMS, sonst E-Mail, sonst Telefonliste, alles von selbst. Gilt auch beim Absagen aus einem Anliegen im Telefon.
- Fallen mehrere Termine eines Patienten aus, bekommt er eine Nachricht für alle. Ein Link zu einer neuen Zeit geht nur hinaus, wenn auf der Homepage gerade eine passende Zeit frei ist.
- „Allen absagen“ ist darin aufgegangen. Höchstens 50 Absagen und Erinnerungen je Stunde per SMS, die frühesten Termine zuerst.
- **Weitere Terminarten online:** je Terminart „Aus“, „Nur mit Terminlink“ oder „Für alle auf der Homepage“, auf Wunsch mit einer Ja/Nein-Frage davor. Vorgabe aus. Nötig ist das Plugin ab 0.19.0.
- **Patient wählt selbst:** Sie schicken einen Link per SMS, der Patient wählt seine Zeit. Der Link gilt 14 Tage und für einen Termin. Nicht benutzte Links stehen unter „Bitte klären“, alle auf der Seite „Terminlinks“.
- **Telefontermin:** „Die Praxis ruft an“ je Terminart. Am Termin stehen „Anrufen“, „Erreicht“ und „Nicht erreicht“. Eine online angegebene Nummer, die nicht beim Patienten steht, ist gelb markiert.
- **Mehrere Termine auf einmal:** eine Reihe oder ein zweiter Termin danach, zum Beispiel Besprechung frühestens 3 Werktage nach der Blutabnahme. Alle oder keiner, eine SMS, ein Zettel. Absagen: „nur dieser“ oder „ab hier alle“.
- **„Termin vergeben“ ist ruhiger:** Beim Akuttermin stehen die nächsten freien Zeiten zuerst, die „Wunschzeit“ klappen Sie bei Bedarf auf. Am Handy liegt kein Knopf mehr unter der Leiste.
- Datenbank Fassung 9, neuer Dienst für die Absagen; beides richtet das Update selbst ein. Nicht mit echter SMS, E-Mail, Homepage, Telefonanlage oder auf der VM geprüft.

## 0.1.0-beta.6

- **Terminerinnerung** per SMS oder E-Mail: 1 Tag, 2 Tage oder 1 Woche und 1 Tag vorher. Vorgabe aus. Nur für Patienten, die zugestimmt haben, und nur an hinterlegte Nummern und Adressen. Am Termin steht, wann erinnert
  wird oder warum nicht. Wird der Termin abgesagt oder verlegt, kommt keine Erinnerung mehr. Nie nachts.
- **Patienten verschieben selbst** über den Link der SMS (Vorgabe aus, Plugin ab 0.18.0). Frist und Warnung sind einstellbar.
- **Neue Zeit nach einer Absage der Praxis:** Der Patient wählt sie über den Link in der SMS selbst, auch bei „Allen absagen“.
- **Andere Zeiten je Terminart:** an einem Tag, vor oder nach dem Praxisurlaub, am Quartalsanfang oder -ende, ab einem Datum. Es gilt immer die oberste passende Zeile, danach von selbst wieder „Jede Woche“. Vergebene Termine bleiben.
- **Unterbesetzt:** unter der Tagesliste mit einem Klick oder von selbst nach der Mindestbesetzung im Modul Personal. Was dann bleibt, legen Sie je Terminart fest (Vorgabe: alle Zeiten).
- **Höchstzahl** je Terminart am Tag und in der Woche, **Pausen** vor und nach dem Termin, eigener Abstand der Termine.
- Ab zwei Terminarten: **Personen und Geräte** (Arzt und MFA gleichzeitig, auf Wunsch eigene Zeiten je Person) und **freie Zeiten abgeben**.
- **Vorbereitung** je Terminart, zum Beispiel „Bitte nüchtern kommen.“: beim Vergeben und auf dem Zettel, nie in der SMS.
- **Verpasste und kurzfristig abgesagte Termine zählen** (Vorgabe aus, nur fürs Team). Bitte vorher rechtlich prüfen lassen.
- „In T2med gesperrt“ bestätigt genau die gezeigten Zeiten und fragt nach jedem Urlaub neu.
- Verschiebt ein Patient per Link, bleibt er bei demselben Arzt, wenn dieser dann frei ist. Solange ein Termin noch zu klären ist, wird nicht an ihn erinnert.
- Über der Tagesliste stehen höchstens zwei Meldungen offen, das Wichtigste zuerst; weitere sind eine Zeile zum Aufklappen.
- Einstellungen neu geordnet: neun Bereiche, rechts steht der Zustand.
- Datenbank Fassung 7. Den neuen Dienst für die Erinnerung richtet das Update selbst ein. Nicht mit echter SMS, echter Homepage, T2med oder auf der VM geprüft.

## 0.1.0-beta.5

- **Patientenkopf wie in allen Modulen** bei „Termin vergeben“: ganze Breite direkt unter dem Seitenkopf, die freien Zeiten darunter.
- **Zeit sperren**, einmal oder jede Woche, mit kurzem Grund. Vergebene Termine bleiben; online angebotene Zeiten werden zurückgeholt.
- **Luft lassen:** nach je 3 bis 12 Terminen bleibt eine Zeit frei (Einstellungen → Terminzeiten, Vorgabe aus). Das Team kann sie mit einem Haken trotzdem vergeben.
- **Namen ausblenden:** das Auge in Tag und Woche macht alle Namen und Angaben unsichtbar, bis man wieder klickt. Gilt nur für die Seiten des Kalenders.
- **Wir liegen zurück:** Verzug für heute eintragen, auf Knopfdruck eine neutrale SMS an alle, die noch kommen; wer keine bekommt, steht unter „Bitte anrufen“. Ändert sich der Verzug, gehen alte SMS nicht mehr hinaus.
- **Warum nicht online?** An jeder freien Zeit steht ein Wort, z. B. „bleibt fürs Team“; Antippen zeigt den Satz dazu. Nur fürs Team.
- **Uhrzeit der Freigabe:** Zeiten für den nächsten Termintag gehen am Abend vorher ab 18 Uhr online, sofort oder erst am selben Tag. Eine schon eingeschaltete Online-Buchung bleibt bei „sofort“.
- **Absage-Link auch in der SMS für Termine des Teams**, sobald auf der Homepage das Plugin ab 0.17.0 läuft (Schalter unter Einstellungen → Online buchen). Reicht der Platz nicht, entfällt der Hinweissatz.
- Datenbank Fassung 5. Nicht mit echter SMS, echter Homepage oder auf der VM geprüft.

## 0.1.0-beta.4

- **Akuttermine online buchen** (Einstellungen → Online buchen, Vorgabe aus): Patienten nehmen auf der Homepage selbst eine freie Akutzeit und sagen sie über den Link in der SMS ab.
  Nur ein Teil der Zeiten geht online, Vorgabe jede zweite, für heute und den nächsten Termintag. Zwei Bestätigungen vorher: Zeiten in T2med gesperrt, Notfall- und Krisenwörter ärztlich geprüft.
- Braucht das Team eine online angebotene Zeit, holt „Holen und vergeben“ sie zurück; war ein Patient schneller, steht sein Termin da. „Anhalten“ stoppt die Online-Buchung mit einem Klick.
- **Bitte klären:** Wer nicht im Verzeichnis steht oder auffällig oft bucht, steht dort. Die Homepage sagt davon nichts, auch nicht dem Patienten.
- Einstellungen → Notfall- und Krisenwörter: Tippt ein Patient eines ein, zeigt die Homepage 112 bzw. Telefonseelsorge. Die Liste vor dem Einschalten bitte ärztlich prüfen.
- Datenbank Fassung 4. Braucht das Modul Homepage ab 0.1.0-beta.61 und eine SMS-Verbindung. Nicht mit echter Homepage, echter SMS, T2med oder auf der VM geprüft.

## 0.1.0-beta.3

- **SMS in ganzen Sätzen:** „Guten Tag, Ihr Termin ist am Montag, 4. Januar um 11:00 Uhr. Nur für akute Beschwerden, keine anderen Anliegen. Ihre Praxis Dr. Beispiel“. Genauso beim Verlegen und Absagen.
- Der Hinweissatz des Akuttermins ist neu formuliert; einen selbst geänderten lässt das Update stehen. Datenbank Fassung 3.
- Der Text passt in eine SMS (160 Zeichen). Bei langem Praxisnamen entfällt dafür „Guten Tag“; mit sehr langem Namen, eigenem Hinweissatz oder eingeschaltetem Patientennamen können es zwei werden. Nicht mit echter SMS geprüft.

## 0.1.0-beta.2

- **Wunschzeit beim Vergeben:** „in 6 Wochen“ antippen oder schreiben, dazu Vormittag oder Nachmittag, Wochentage oder ein Datum. Die nächstliegende freie Zeit ist gewählt; passt nichts, steht das klar da.
- **„Groß zeigen“** zeigt nur die freien Zeiten, zum gemeinsamen Ansehen am Tresen. Ohne Angaben zu Patienten.
- **Terminzettel** auf dem zugeordneten Bondrucker: Praxis, Tag, Uhrzeit und Telefonnummer, ohne Name, Terminart und Anlass. Noch ohne Logo und QR-Code.
- Termine direkt aus dem Telefon-Anliegen; je Anliegen höchstens ein Termin, auch wenn zwei Personen gleichzeitig klicken. Datenbank Fassung 2.
- Nicht mit echtem Bondrucker, echter SMS oder auf der VM geprüft.

## 0.1.0-beta.1

Neues Modul: Termine der Praxis, zunächst nur für das Team.

- Terminart „Akuttermin“ ist dabei. Weitere Terminarten legen Sie in den Einstellungen an, jede mit eigener Dauer und eigenen Zeiten je Wochentag. Am Anfang sind keine Zeiten eingetragen.
- Urlaub, Feiertage und stundenweise Schließungen kommen aus Praxis → Öffnungszeiten. An diesen Zeiten ist nichts frei; schon vergebene Termine bleiben und erscheinen unter „Termine klären“.
- Vergeben, verlegen, absagen, allen absagen, „Ist da“, „Fertig“, „Nicht erschienen“. Eine Zeit kann nie zweimal vergeben werden, auch nicht bei zwei Klicks im selben Augenblick. Eingeschobene Termine sind bewusst möglich.
- AU: Beginn höchstens 3 Tage vor dem Termin, höchstens 14 Tage; wird beim Verlegen neu geprüft.
- SMS mit Praxis, Tag und Uhrzeit, nie mit dem Anlass. Der Hinweissatz der Terminart geht nur an eine Nummer, die beim Patienten hinterlegt ist. Name und Terminart nur dort und nur,
  wenn die Praxis das unter Praxis → Texte und Signatur eingeschaltet hat. Das Formular zeigt vorher genau den Text der SMS.
- Hat der Patient noch keine Handynummer, trägt der Haken „Nummer stimmt, beim Patienten eintragen“ sie im Verzeichnis ein. Steht dort eine andere, warnt der Kalender und fragt vor dem Senden nach; ersetzt wird nichts.
  „Allen absagen“ schickt an eine andere Nummer keine SMS, sondern zählt den Patienten unter „Bitte noch anrufen“.
  Danach klappt die Liste der Abgesagten auf; „Absage ohne SMS“ zeigt, wen Sie anrufen.
- Wird ein Termin abgelehnt, weil die Zeit inzwischen vergeben ist, bleiben die Eingaben für diesen Patienten stehen, auch eine abgewählte SMS. Wählen Sie danach jemand anderen, sind Nummer und Haken leer.
- Solange „Rückgängig“ dasteht, geht sie noch nicht hinaus.
- Wird ein Termin abgesagt, verlegt oder die Handynummer berichtigt, bevor die SMS hinaus ist, hält der Kalender diese SMS an. „Noch einmal schicken“ geht erst, wenn die vorige hinaus ist.
- Tag für neue Termine sperren, auf der Tagesseite unten rechts oder gleich mit „Allen absagen“. Der Tag zeigt es deutlich, ein Klick hebt es auf. „Rückgängig“ nach „Allen absagen“ öffnet auch den Tag wieder.
- Eine Höchstzahl je Zeitraum zählt alle Termine darin mit, auch vorher vergebene und bewusst zusätzliche.
- Kommen keine Öffnungszeiten an, warnt die Seite: Urlaub und Feiertage sind dann nicht bekannt.
- Angaben zum Patienten liegen verschlüsselt und werden 14 Tage nach dem Termin gelöscht (einstellbar).
- Erinnerung, die Terminzeiten auch in T2med zu sperren.

- Seite „Tag“: Tagesliste mit dem nächsten Termintag daneben. Oben Name tippen, ein Klick auf den nächsten freien Termin, fertig. Danach ist die Leiste leer für den nächsten Anrufer. Seite „Woche“ mit allen freien und vergebenen Zeiten.
- „Termin vergeben“ mit freien Zeiten (egal, vormittags, nachmittags, anderer Tag), Anlass zum Antippen, Rezept, AU und Vorschau der SMS. Tagesliste zum Drucken.

Nur mit Tests und in der Vorschau (Chromium, auch 390 px breit) geprüft, nicht mit echtem SMS-Versand, nicht auf einem Server mit Ubuntu 26.04.
