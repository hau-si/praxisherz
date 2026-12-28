# Terminzettel – Modul von Praxisherz

Termine aus T2med groß und lesbar auf dem Bondrucker – mit Praxislogo, Kalender-QR-Code je Termin und QR-Code zum Absagen.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![terminzettel](../../docs/screenshots/terminzettel.png)

## Was es kann

- In T2med die Terminliste auf den Drucker „vTermine“ drucken; der Zettel kommt sofort aus dem Bondrucker.
- Layout mit Vorschau: Logo (links, Mitte oder rechts), Kopf- und Endtext, Schriftgrößen, Patientenname ein oder aus.
- Auf Wunsch ganz unten die nächsten Urlaube mit Vertretungspraxis (aus Praxis → Öffnungszeiten, Zeitraum einstellbar).
- Kalender-QR je Termin (Termin direkt ins Handy übernehmen); bei vielen Terminen (Vorgabe ab fünf) entfällt er auf Zetteln aus dem Kalender mit gemeinsamem Code „Ändern oder absagen“, und je Termin steht nur eine Zeile da. Zettel aus T2med behalten ihn.
- Zettel aus T2med: Absage-QR (vorbereitete E-Mail an die Praxis). Zettel aus dem Modul Kalender: ein QR-Code „Ändern oder absagen“ für alle Termine, der die Homepage der Praxis öffnet. Nie beides.
- Protokoll der letzten Druckaufträge mit der Dauer jedes Schritts.
- **Hinweis bei Druckfehler:** Schlägt der letzte Druck fehl, meldet das Modul es bis zu 3 Tage lang in der Seitenleiste und auf der Startseite von Praxisherz.
- **Kopf und Logo aus den Praxisdaten:** Name, Anschrift und Logo kommen aus Einrichtung → Praxisdaten und ändern sich dort für alle Module. Eigener Text (Schalter „Name und Anschrift aus den Praxisdaten“) und eigenes Logo sind weiter möglich.

## Was man braucht

- Bondrucker (z. B. Epson TM-m30III), eingerichtet unter Einrichtung → Drucker.
- Zettel aus dem Modul Kalender: Sie bekommen dasselbe Layout mit Logo und QR-Codes, aber nie Namen oder Terminart.
- Mehrere Anmeldeplätze: Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), kommt der Zettel dort heraus, wo die Terminliste abgeschickt wurde. Erkannt wird der PC an seiner Adresse im Praxisnetz (Praxisherz-Agent auf dem PC); ist sie nicht eindeutig, etwa über VPN, gilt der Bondrucker für alle.
- Praxisherz-Agent auf den Arbeitsplätzen (virtueller Drucker „vTermine“).

## Einrichten

1. Unter Einrichtung → Module den Terminzettel installieren.
2. Terminzettel öffnen: Bondrucker wählen, Logo hochladen, Texte anpassen, „Beispiel-Terminzettel drucken“.

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Layout, Texte und Kalender-QR ändern** (`layout`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
