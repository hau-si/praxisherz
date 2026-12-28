---
titel: Hilfe mit KI (Claude)
kurz: Eine KI einrichten, die Fehlermeldungen und Fragen zur Installation mit der Hilfe und dem Quelltext von Praxisherz beantwortet.
gruppe: Erste Schritte
reihe: 40
suche: support hilfe claude ki chat frage fehler fehlermeldung problem github quelltext projekt anthropic assistent forum kontakt sicherheitslücke schwachstelle melden
programm: /verwaltung/lizenz
symbol: stern
stand: 28.12.2026
---
Hilfe und Quelltext von Praxisherz sind öffentlich. Claude, eine KI von Anthropic, kann beides lesen und Ihnen damit bei Fehlern und bei der Installation helfen. Die Einrichtung dauert etwa zehn Minuten.

> Achtung: Geben Sie nie Patientendaten, Passwörter oder Schlüssel ein. Verdecken Sie auf Bildschirmfotos alle Namen. Eine KI kann sich irren: Prüfen Sie Befehle, bevor Sie sie ausführen, und sichern Sie vorher.

## Claude einrichten {#einrichten}

Die Knöpfe bei Claude können inzwischen anders heißen. Anthropic beschreibt sie in [der eigenen Hilfe](https://support.claude.com/de/articles/10167454-github-integration-verwenden).

#### Anmelden
Öffnen Sie claude.ai im Browser und legen Sie ein Konto an. Zum Ausprobieren genügt das kostenlose; es hat ein Limit, das sich alle paar Stunden erneuert.

#### Projekt anlegen
Klicken Sie links auf „Projekte“ und legen Sie ein neues an, zum Beispiel „Praxisherz Hilfe“. Teilen Sie es nicht: In geteilte Projekte lässt sich GitHub nicht einbinden.

#### Anweisung eintragen
Öffnen Sie im Projekt die Projektanweisungen, fügen Sie diesen Text ein und speichern Sie:

```text
Du hilfst einer Arztpraxis bei der Software Praxisherz. Antworte auf Deutsch, kurz und Schritt für Schritt, mit den genauen Namen der Menüs. Suche zuerst in den Dateien des Projekts, dann auf https://praxisherz.de/hilfe/ und in https://github.com/hau-si/praxisherz (Zweig beta). Nenne immer die Stelle, auf die du dich stützt. Findest du nichts, sage das und rate nicht. Frage nach der Version, wenn sie wichtig ist. Bevor etwas gelöscht oder überschrieben wird, weise auf die Sicherung hin. Frage nie nach Patientendaten, Passwörtern oder Schlüsseln.
```

#### GitHub einbinden
Klicken Sie im Projekt beim Projektwissen auf „+“ und dann auf „GitHub“. Beim ersten Mal melden Sie sich bei GitHub an; ein kostenloses Konto genügt. Fügen Sie diese Adresse ein und wählen Sie den Zweig **beta**:

```text
https://github.com/hau-si/praxisherz
```

Wählen Sie nicht alles aus, das wäre zu viel. Diese Teile genügen:

- der Ordner **core/hilfe**: alle Hilfeseiten
- die Dateien **README.md** und **docs/INSTALLATION.md**
- für Neuigkeiten und bekannte Lücken: **core/neuigkeiten.json**

#### Websuche einschalten
Klicken Sie im Chat auf „+“ und schalten Sie „Websuche“ ein. Gibt es den Schalter nicht, sucht Claude bei Bedarf von selbst.

> Danach: Fragen Sie zum Test: „Wie richte ich die Sicherung ein?“ Claude nennt die Schritte und die Hilfeseite dazu.

> Klappt nicht: Fehlt GitHub bei Ihnen, geht es auch ohne. Schreiben Sie dann in jede Frage dazu: „Lies zuerst https://praxisherz.de/hilfe/“.

## Gut fragen {#fragen}

Diese Angaben helfen Claude am meisten:

- **Version:** Sie steht unter **Einrichtung → Updates**.
- **Seite:** Wo waren Sie, und was haben Sie angeklickt?
- **Meldung:** der genaue Wortlaut, ohne Namen von Patienten
- **Umgebung:** zum Beispiel Windows-PC, Mac, virtuelle Maschine

Ein Beispiel: „Praxisherz 0.22.0-beta.513. Unter Einrichtung → Drucker steht nach der Testseite ‚nicht erreichbar‘. Der Drucker hängt am Netzwerk. Was prüfe ich zuerst?“

Unter **Einrichtung → Sicherheit**, Reiter „Diagnose“, laden Sie eine Textdatei über den Zustand des Servers herunter. Adressen und Rechnernamen macht Praxisherz darin unkenntlich. Lesen Sie die Datei trotzdem durch, bevor Sie sie weitergeben.

> Tipp: Nach einem Update klicken Sie im Projekt bei GitHub auf „Sync now“. Dann kennt Claude den neuen Stand.

## Kein Erfolg? {#kontakt}

Schreiben Sie uns über das Kontaktformular auf praxisherz.de.

Eine Sicherheitslücke melden Sie bitte nicht öffentlich, sondern über das Kontaktformular oder die [Sicherheitsseite bei GitHub](https://github.com/hau-si/praxisherz/security). Schicken Sie keine Patientendaten mit. Beide Links stehen auch unter **Einrichtung → Sicherheit → Schutz prüfen**.
