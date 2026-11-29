# Terminzettel – Modul von Praxisherz

Termine aus T2med groß und lesbar auf dem Bondrucker – mit Praxislogo, Kalender-QR-Code je Termin und QR-Code zum Absagen.

Version 1.3.0-beta.31 (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![terminzettel](../../docs/screenshots/terminzettel.png)

## Was es kann

- In T2med die Terminliste auf den Drucker „vTermine“ drucken; der Zettel kommt sofort aus dem Bondrucker.
- Layout mit Vorschau: Logo (links, Mitte oder rechts), Kopf- und Endtext, Schriftgrößen, Patientenname ein oder aus.
- Kalender-QR je Termin (Termin direkt ins Handy übernehmen) und Absage-QR (vorbereitete E-Mail an die Praxis).
- Protokoll der letzten Druckaufträge mit der Dauer jedes Schritts.

## Was man braucht

- Bondrucker (z. B. Epson TM-m30III), eingerichtet unter Praxis → Drucker.
- Praxisherz-Agent auf den Arbeitsplätzen (virtueller Drucker „vTermine“).

## Einrichten

1. Unter Betrieb → Module den Terminzettel installieren.
2. Terminzettel öffnen: Bondrucker wählen, Logo hochladen, Texte anpassen, „Beispiel-Terminzettel drucken“.

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Layout, Texte und Kalender-QR ändern** (`layout`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
