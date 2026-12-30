---
titel: Sicherung und Daten zurückholen
kurz: Sehen, ob die Sicherung läuft, und gelöschte Daten zurückholen.
gruppe: Für Admins: einrichten
reihe: 190
suche: sicherung backup datensicherung zurückholen gelöscht verloren daten weg festplatte nas onlinespeicher
programm: /verwaltung/sicherung
symbol: archiv
stand: 25.12.2026
---
Praxisherz sichert jede Nacht von selbst. Das Ziel legen Sie einmal fest: [Sicherung einrichten](/hilfe/installation#teil-6).

## Läuft die Sicherung? {#laeuft}

#### Zustand ansehen
Öffnen Sie **Einrichtung → Sicherung**. Oben steht „Letzte Sicherung“ mit Datum und „erfolgreich“ oder „fehlgeschlagen“.

#### Sofort sichern
Klicken Sie auf [[Jetzt sichern]], zum Beispiel vor einem Update. Die Seite lädt sich selbst neu, bis das Ergebnis da ist.

#### Probe machen
Klicken Sie ein paar Mal im Jahr auf [[Probe-Wiederherstellung]]. Praxisherz prüft dann, ob sich die Sicherung lesen lässt. Ihre Daten ändert das nicht.

> Danach: Oben steht „erfolgreich“.

> Tipp: Tragen Sie unter „Benachrichtigung bei Fehlern“ eine E-Mail-Adresse ein. Dann merken Sie es, wenn eine Sicherung ausfällt.

> Achtung: Haben Sie das Schlüsselblatt nicht mehr, klicken Sie weiter unten auf „Schlüsselblatt“ und dann auf [[Schlüsselblatt neu erzeugen]]. Auf dem Blatt steht auch der Schlüssel für die Stiftdaten der Unterschriften. Ohne dieses Blatt lässt sich die Sicherung nach einem Schaden am Server nicht mehr öffnen.

> Klappt nicht: Meist ist der Netzwerkspeicher aus oder sein Passwort wurde geändert. Den Grund lesen Sie im Protokoll der Sicherung.

## Gelöschte Daten zurückholen {#zurueckholen}

> Achtung: Das ersetzt alle Daten des gewählten Programms durch den alten Stand. Was danach eingetragen wurde, ist weg. Versuchen Sie zuerst den Papierkorb im Programm selbst.

#### Team Bescheid geben
In diesem Programm soll jetzt niemand arbeiten.

#### Sicherungen anzeigen
Öffnen Sie **Einrichtung → Sicherung** und klicken Sie auf „Vorhandene Sicherungen und Wiederherstellen“. Ist die Liste leer, klicken Sie auf [[Liste aktualisieren]].

#### Tag und Programm wählen
Suchen Sie die letzte Sicherung, in der die Daten noch da waren. Wählen Sie daneben das Programm, zum Beispiel „Aufgaben“.

![Liste der Sicherungen mit Auswahl des Programms und Knopf Wiederherstellen](sicherung-zurueck.png "Je Zeile eine Sicherung. Rechts das Programm wählen, dann wiederherstellen.")

#### Wiederherstellen
Klicken Sie auf [[Wiederherstellen]] und bestätigen Sie die Rückfrage.

#### Recall, Anrufe und Warteliste wieder freigeben
Haben Sie die Basis oder den Kalender zurückgeholt, geht nichts mehr von selbst an Patienten hinaus: kein Recall, keine Terminerinnerung, kein automatischer Anruf, keine SMS der Warteliste. Neue Online-Buchungen bestätigt der Kalender weiter. Praxisherz weiß dann nicht, was nach der Sicherung schon verschickt oder abgesagt wurde. Sehen Sie die Listen kurz durch. Dann klickt ein Admin auf [[Geprüft, weiter]], beim Recall auf der Startseite, sonst oben im Kalender.

> Danach: Nach einigen Minuten steht oben das Ergebnis. Öffnen Sie das Programm und prüfen Sie, ob die Daten wieder da sind.

> Klappt nicht: Ist der ganze Server kaputt, steht der Weg zu einem neuen Server auf dem Blatt, das Sie [beim Einrichten gedruckt haben](/hilfe/installation#schluesselblatt-drucken). Geben Sie es Ihrer IT-Betreuung.
