# Kalender – Release-Notizen

## 0.1.3-beta.3

- **Löschfristen** stellt ein Admin jetzt unter Einrichtung → Übersichten → Löschfristen ein, mit Anzahl und belegtem Platz. Bisherige Werte gelten weiter.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.2

- Die Laborliste öffnet sich mit einem Klick auf den Tropfen oben am Tag, von heute aus gleich für den nächsten Praxistag.
- „Arzt fällt aus“ sagt klar, wenn niemand abzusagen ist, aber noch Patienten warten.
- Beim Sperren einer Zeit ist nur noch „Sperren“ grün.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.1

- **In die Akte:** Was bei der Buchung gewählt wurde (Anlass, eigene Worte, Rezept, Krankschreibung mit Zeitraum), geht mit einem Klick am Termin in die Patientenakte, als GDT-Datei an den PC, an dem Sie arbeiten. Von selbst geht nichts hinaus; Notiz und Telefonnummer bleiben im Kalender.
- Ein zweiter Klick schreibt nichts doppelt. Ändern sich die Angaben, steht dort „Neu in die Akte“. Ist unklar, ob der Eintrag angekommen ist, fragt der Kalender nach.
- Vorbereitet: Hat T2med die Schnittstelle freigegeben und ist „ohne Aufruf“ eingeschaltet, wird daraus ein Eintrag der Art Anamnese.
- Braucht Basis 0.22.4-beta.1. Vorher in T2med das Gerät „Praxisherz Kalender“ importieren (Einrichtung → T2med). Nur mit Tests geprüft, nicht mit einem echten T2med.

## 0.1.2

- Endversion, gleicher Stand wie 0.1.2-beta.1. Behoben: Ein sehr schneller Klick auf „Termin vergeben“ ließ SMS und Fragebogen aus.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2-beta.1

- Behoben: Wer direkt nach der Patientenwahl sehr schnell auf „Termin vergeben“ klickte, vergab den Termin ohne SMS und ohne Fragebogen. Der Klick wartet jetzt, bis Nummer und Hinweise da sind; hat der Patient schon einen Termin, steht das erst da.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.1. Neu seit der letzten Endversion: Umschalter Tag | Woche | Jahr. Abwesende, Praktikanten, Vertretungen und Tage mit weniger Personal stehen an allen drei Ansichten, je Angabe abschaltbar.

## 0.1.1-beta.1

- **Jahr:** Oben rechts steht jetzt der Umschalter Tag | Woche | Jahr. Das Jahr zeigt je Monat eine Zeile, am Handy Monatsblätter: wer abwesend ist, Praktikanten, fremde Praxen, die Sie vertreten, Tage mit weniger Personal, Schließungen und Feiertage. Ein Klick auf einen Tag öffnet die Tagesansicht. Im Dezember steht zuerst das nächste Jahr da.
- **Auch an Tag und Woche** stehen diese Angaben als kleine Marken. Von Abwesenden steht nur „abwesend“ da, nie der Grund.
- **Einstellungen → Anzeige:** je Angabe und Ansicht ein Schalter, ab Werk alles an.
- Praktikanten, Abwesende und weniger Personal braucht das Modul Personal ab 0.1.1-beta.2; ohne fehlen nur diese Angaben.
- Der Umschalter behält den gewählten Tag.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.22. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.22

- Eine Prüfung im Selbsttest schlug selten zufällig an. Am Programm ist nichts geändert.

## 0.1.0-beta.21

- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
