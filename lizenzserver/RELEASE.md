# Lizenzserver – Release-Notizen

## 0.1.2-beta.2

- **Forum: bis zu 3 Stimmen je Praxis und Wunsch.** „Brauchen wir auch“ zählt jetzt je Person. Aus einer Praxis stimmen höchstens 3 Personen für denselben Wunsch; danach steht dort „Ihre Praxis hat schon 3 Stimmen“. Liste und Thema zeigen „Stimmen“ statt „Praxen“.
- Vorhandene Stimmen bleiben und zählen weiter als je eine Stimme. Die Datenbank `forum.sqlite` stellt sich beim ersten Aufruf selbst um.
- **Forum: Einsprung aus Praxisherz.** „Forum öffnen“ in Praxisherz (ab Basis 0.22.4-beta.6) meldet die Person direkt an. Beim ersten Mal meldet sie sich einmal mit E-Mail und Code an, danach genügt auf Wunsch der Knopf (eigener Haken beim Code), je Benutzer in Praxisherz. Aufheben unter „Mein Konto“ oder mit „Auf allen Geräten abmelden“. Neu dafür: `art` = `forum` an `/v1/freischaltung`, eine Marke für 60 Sekunden, im Forum nur als Prüfwert.
- Der Text „Datenschutzhinweis“ nennt in der Vorgabe jetzt die Verknüpfung mit Praxisherz. Eigene Texte bleiben, wie sie sind; bitte dort selbst ergänzen.
- **Von Hand:** Dateien auf dem Webspace ersetzen, vorher den Ordner `daten` sichern. Nicht auf dem echten Webspace geprüft.

## 0.1.2-beta.1

- **Regelpakete je Bundesland:** Eine Praxis bekommt nur die Pakete ihres Landes und die gemeinsamen. Die Grenzen (200 Dateien, 8 MB) gelten je Land, zusammen sind 64 MB möglich. Ältere Praxisserver nennen kein Land und bekommen alles, solange es in eine Antwort passt.
- Große Sammlungen teilt `scripts/zusatz-buendeln` in mehrere Dateien; bitte nacheinander hochladen.
- **Von Hand:** Zuerst die Dateien auf dem Webspace ersetzen (vorher den Ordner `daten` sichern), dann die neuen Sammeldateien hochladen. Nicht auf dem echten Webspace geprüft.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.2. Neu seit 0.1.0: Dateien an Beiträgen im Forum und ein einstellbarer Abstand der erneuten Bestätigung.
- **Von Hand:** Dateien auf dem Webspace ersetzen, vorher den Ordner `daten` sichern. Nicht auf dem echten Webspace geprüft.

## 0.1.1-beta.2

- **Forum: Dateien an Beiträgen.** Praxen hängen Vorlagen aus Praxisherz (JSON, z. B. Fragebögen, Scores, Signatur-Vorlagen) an Themen und Antworten an, andere laden sie herunter. Bis zu 3 Dateien je Beitrag mit je 2 MB.
- Das Forum sucht auch in diesen Dateien nach möglichen Patientendaten und fragt vor dem Senden nach. Heruntergeladen wird nur mit Anmeldung. Mit dem Beitrag oder dem Konto samt Texten verschwinden auch die Dateien.
- Verwaltung → Forum → „Dateien in Beiträgen“: keine, nur Vorlagen (Vorgabe) oder zusätzlich Bilder und PDF. In Bilder und PDF kann das Forum nicht hineinsehen, dort bestätigt jede Person selbst. Bilder werden neu gespeichert, Angaben wie der Aufnahmeort fallen dabei weg.
- Die Texte „Forumsregeln“ und „Datenschutzhinweis“ nennen in der Vorgabe jetzt auch Dateien. Eigene Texte bleiben, wie sie sind; bitte dort selbst ergänzen.
- **Von Hand:** Dateien auf dem Webspace ersetzen, vorher den Ordner `daten` sichern. Nicht auf dem echten Webspace geprüft.

## 0.1.1-beta.1

- Verwaltung → Freischaltungen → „Erneute Bestätigung“: Sie stellen ein, wie oft Praxen ihre Angaben neu bestätigen: jedes Jahr, alle 2, 3, 5 oder 10 Jahre oder nie. Gilt sofort für alle und auch fürs Forum. Neue Vorgabe: alle 3 Jahre (bisher jedes Jahr).
- Ein längerer Abstand gibt ruhende Freischaltungen wieder frei, wenn sie damit nicht mehr fällig sind. Ein kürzerer sperrt nie sofort, die Frist von 60 Tagen beginnt neu.
- **Von Hand:** Dateien auf dem Webspace ersetzen, vorher den Ordner `daten` sichern. Nicht auf dem echten Webspace geprüft.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.32. Wer diese Fassung schon auf dem Webspace hat, muss nichts tun.

## 0.1.0-beta.32

- Abo, Tarife, Vertriebspartner, Zahlungen und die Weitergabe von Updates sind entfernt. Freischaltung, Zuordnungsdatei, Zusatzinhalte, Forum und Download-Seite bleiben. Vorhandene Daten bleiben liegen.
- Zusatzinhalte: Die Sammeldatei enthält jetzt auch die Regeln und Wegezonen der KV Bayern für Hausbesuche.
- Muss auf dem Webspace aktualisiert werden, bevor Sie die Sammeldatei hochladen. Vorher den Ordner `daten` sichern. Kommt die Datei dort nicht an, im Kundenmenü `upload_max_filesize` auf 9M stellen.
- Frühere Release-Notizen sind nicht enthalten. Nicht auf dem echten Webspace geprüft.
