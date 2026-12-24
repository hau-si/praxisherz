# Kalender – Release-Notizen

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
