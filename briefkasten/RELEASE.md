# Briefkasten für Fragebögen – Release-Notizen

## 0.1.0-beta.3

- Nur Tests: Der Testserver sucht sich einen freien Port und wartet bis 15 s auf den Start (die Prüfung auf GitHub unter Ubuntu 26.04 scheiterte einmal beim Anlauf). Keine Änderung am Briefkasten selbst.

## 0.1.0-beta.2

- Sprachwahl auf der ersten Seite (Sprachfassungen der Praxis), Bedienwörter in elf Sprachen, Arabisch von rechts nach links; Felder für Telefonnummer und E-Mail;
  die gewählte Sprache geht verschlüsselt mit. Größere Fragebögen (bis 600 000 Zeichen mit Sprachfassungen).

## 0.1.0-beta.1

- Erste Fassung für das Modul „Fragebogen“: Patientenseite (eine Frage je Bildschirm, Unterschrift, Prüfseite), Verschlüsselung im Browser,
  Prüfung des Schlüsselabdrucks aus dem Link, SMS-Code (höchstens 5 Versuche), Spamschutz ohne fremde Dienste (Ticket, Mindestzeit, Rechenaufgabe, Fangfeld,
  Bremse je Anschluss nur als Prüfwert), Abgleich mit dem Praxisserver (HMAC, jede Unterschrift nur einmal), Einrichtung im Browser über `daten/einrichtung.txt`.
- Mit Tests geprüft (`php -S`, Node, Chromium); nicht auf einem echten Webspace.
