# Homepage – Modul von Praxisherz

Mitteilungen und Öffnungszeiten auf die WordPress-Homepage der Praxis – Urlaub mit Vertretung, Feiertage und Sonderöffnungen kommen von selbst
aus Praxis → Öffnungszeiten.

Version 0.1.0-beta.10 (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![homepage-mitteilungen](../../docs/screenshots/homepage-mitteilungen.png)

![homepage-oeffnungszeiten](../../docs/screenshots/homepage-oeffnungszeiten.png)

## Was es kann

- **Mitteilungen:** Impfstoff lieferbar oder freier Text; je Mitteilung ein- und ausschaltbar, mit Zeitraum und Ort (Leiste oben, Kasten auf der Startseite,
  Fenster beim Öffnen, Kurzcode). Vorschau beim Tippen.
- **Automatisch:** Urlaub mit Vertretungspraxen, Feiertage und Sonderöffnungen aus Praxis → Öffnungszeiten.
- **Öffnungszeiten-Karte** (`[praxisherz_oeffnungszeiten]`): Sprechzeiten, „jetzt geöffnet / Mittagspause / geschlossen“, außerhalb der Sprechzeiten
  der ärztliche Bereitschaftsdienst.
- Übertragung signiert (HMAC) an das WordPress-Plugin „Praxisherz-Hinweise“, das mitgeliefert wird.

## Was man braucht

- Eine WordPress-Homepage (ab WordPress 5.3, PHP 7.4) mit https und das Plugin „Praxisherz-Hinweise“ (Download auf der Seite „Einrichtung“).

## Einrichten

1. Unter Betrieb → Module „Homepage“ installieren.
2. Homepage → Einrichtung: Plugin herunterladen und in WordPress installieren, Adresse und Schlüssel eintragen.
3. Mitteilungen anlegen; Öffnungszeiten unter Praxis → Öffnungszeiten pflegen.

## Rechte

Vergeben unter Praxis → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Mitteilungen anlegen, ändern, ein- und ausschalten** (`mitteilungen`)

## Stand

Vorabversion im Zweig `beta`. Was schon auf echter Hardware geprüft ist und was noch nicht, steht in den [Release-Notizen](RELEASE.md). Alle Bilder zeigen erfundene Beispieldaten.
