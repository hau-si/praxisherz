# Praxisherz-Briefkasten für Fragebögen

Kleines PHP-Programm für eine eigene Subdomain der Praxis (PHP ab 8.1 mit `pdo_sqlite` und `mbstring`, kein WordPress). Hier öffnen Patientinnen und Patienten
den Link aus dem Modul **Fragebogen**. Der Briefkasten kennt keine Namen und keine Geburtsdaten; die Antworten liegen hier nur verschlüsselt, bis der
Praxisserver sie abholt (jede Minute), danach werden sie gelöscht.

## Einrichten (einmalig)

1. **Subdomain anlegen**, z. B. `fragebogen.example.org`, mit SSL-Zertifikat (Let's Encrypt) und „immer HTTPS“.
2. **Dateien bringen:** den Ordner `briefkasten` aus dem Repository per Git (Plesk „Git“, wie beim Lizenzserver) oder FTP auf den Webspace legen.
3. **Zielordner (Dokumentstamm) der Subdomain** auf `briefkasten/public` stellen. Nur dieser Ordner darf aus dem Internet erreichbar sein
   (`src`, `daten` und `tests` sperren sich zusätzlich per `.htaccess`).
4. Auf dem eigenen PC eine Textdatei `einrichtung.txt` anlegen, Inhalt: ein selbst gewählter Code mit mindestens 12 Zeichen. Per FTP oder Dateimanager in den
   Ordner `briefkasten/daten` hochladen.
5. `https://fragebogen.example.org/einrichten` öffnen, Code eingeben, **Einrichten** klicken. Die Seite zeigt **Adresse** und **Verbindungsschlüssel**.
6. In Praxisherz: **Fragebogen → Einstellungen → Briefkasten** beide Angaben eintragen, **Speichern und prüfen**.

Die Datei `einrichtung.txt` wird danach von selbst gelöscht. Neuer Schlüssel: Datei erneut hochladen und `/einrichten` erneut öffnen; danach den neuen Schlüssel
in Praxisherz eintragen. Zeigt der Webspace bei `/einrichten` „nicht gefunden“, wertet er die `.htaccess` nicht aus: `/index.php/einrichten` verwenden und als
Adresse `https://fragebogen.example.org/index.php` eintragen.

## Tablet und Bewertung

Ab 0.1.0-beta.4 liefert der Briefkasten zwei weitere Seiten, eingerichtet wird beides im Modul Fragebogen:

- `/t/<Kennung>` – Seite für ein Tablet im Wartezimmer (Koppeln per QR-Code aus Fragebogen → Einstellungen → Tablets).
- `/b` – anonyme Praxisbewertung (Link, QR-Code und Aushang unter Fragebogen → Bewertung).

Auch hier kennt der Briefkasten keine Namen und keine Geburtsdaten; Bewertungen liegen nur verschlüsselt und nur mit dem Tag hier, bis der Praxisserver sie abholt.

## Aktualisieren

Wie beim Lizenzserver: in Plesk unter „Git“ **Pull** und **Deploy** (Zweig `beta` bzw. später `main`). Die Fassung steht unten auf der Startseite der Subdomain.
Der Ordner `briefkasten/daten` (Einstellungen und Datenbank) ist nicht im Repository und muss eine Bereitstellung überstehen.

## Tests

```bash
php briefkasten/tests/briefkasten.php
php modules/fragebogen/tests/fragebogen.php
```
