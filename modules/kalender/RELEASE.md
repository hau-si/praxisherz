# Kalender – Release-Notizen

## 0.1.0-beta.1

Neues Modul: Termine der Praxis, zunächst nur für das Team.

- Terminart „Akuttermin“ ist dabei. Weitere Terminarten legen Sie in den Einstellungen an, jede mit eigener Dauer und eigenen Zeiten je Wochentag. Am Anfang sind keine Zeiten eingetragen.
- Urlaub, Feiertage und stundenweise Schließungen kommen aus Praxis → Öffnungszeiten. An diesen Zeiten ist nichts frei; schon vergebene Termine bleiben und erscheinen unter „Termine klären“.
- Vergeben, verlegen, absagen, allen absagen, „Ist da“, „Fertig“, „Nicht erschienen“. Eine Zeit kann nie zweimal vergeben werden, auch nicht bei zwei Klicks im selben Augenblick. Eingeschobene Termine sind bewusst möglich.
- AU: Beginn höchstens 3 Tage vor dem Termin, höchstens 14 Tage; wird beim Verlegen neu geprüft.
- SMS mit Praxis, Tag und Uhrzeit, ohne Name und Anlass. Solange „Rückgängig“ dasteht, geht sie noch nicht hinaus.
- Wird ein Termin abgesagt, verlegt oder die Handynummer berichtigt, bevor die SMS hinaus ist, hält der Kalender diese SMS an. „Noch einmal schicken“ geht erst, wenn die vorige hinaus ist.
- Eine Höchstzahl je Zeitraum zählt alle Termine darin mit, auch vorher vergebene und bewusst zusätzliche.
- Kommen keine Öffnungszeiten an, warnt die Seite: Urlaub und Feiertage sind dann nicht bekannt.
- Angaben zum Patienten liegen verschlüsselt und werden 14 Tage nach dem Termin gelöscht (einstellbar).
- Erinnerung, die Terminzeiten auch in T2med zu sperren.

- Seite „Tag“: Tagesliste mit dem nächsten Termintag daneben. Oben Name tippen, ein Klick auf den nächsten freien Termin, fertig. Seite „Woche“ mit allen freien und vergebenen Zeiten.
- „Termin vergeben“ mit freien Zeiten (egal, vormittags, nachmittags, anderer Tag), Anlass zum Antippen, Rezept, AU und Vorschau der SMS. Tagesliste zum Drucken.

Nur mit Tests und in der Vorschau (Chromium, auch 390 px breit) geprüft, nicht mit echtem SMS-Versand, nicht auf einem Server mit Ubuntu 26.04.
