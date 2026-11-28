# Praxisherz-Lizenzserver

Kleines PHP-Programm für einen Webspace (PHP ab 8.1 mit `sodium`, `pdo_sqlite`, `curl`, `mbstring`). Es

- stellt **Lizenzschlüssel** aus (Demo mit Ablaufdatum oder Vollschlüssel) und sperrt sie,
- beantwortet die **monatliche Lizenzprüfung** der Praxisserver (Antwort signiert, nicht fälschbar),
- reicht **Updates** aus dem privaten GitHub-Repository nur an Server mit gültigem Schlüssel weiter.

Wie die Praxisserver damit umgehen (Frist 21 Tage, Sperre, Telefon und Fax laufen weiter): `docs/LIZENZ.md`.

## Einrichten (einmalig)

1. **Subdomain anlegen**, z. B. `lizenz.example.org`, mit SSL-Zertifikat (Let's Encrypt) und „immer HTTPS“.
2. **Ordner `lizenzserver` hochladen** (SFTP), z. B. nach `~/lizenzserver`.
3. **Zielordner der Subdomain** auf `lizenzserver/public` stellen. Nur dieser Ordner darf aus dem Internet erreichbar sein.
   (Geht das nicht: Die Ordner `src`, `daten`, `tests` und der Hauptordner sperren sich per `.htaccess` selbst.)
4. **GitHub-Zugang anlegen** (damit der Lizenzserver die Updates aus dem privaten Repository holen kann):
   GitHub → Profilbild → **Settings** → **Developer settings** → **Personal access tokens** → **Fine-grained tokens** →
   **Generate new token**. „Repository access“: **Only select repositories** → das Repository wählen. „Permissions“ →
   „Repository permissions“ → **Contents: Read-only**. Token kopieren (wird nur einmal gezeigt). Läuft er ab, im Schritt 5 neu eintragen.
5. **Per SSH einrichten:**

   ```bash
   cd ~/lizenzserver
   ```

   ```bash
   php einrichten.php
   ```

   Das Programm fragt nach einem Passwort für die Verwaltung (mindestens 12 Zeichen), dem Repository, dem GitHub-Token und der
   Adresse (`https://lizenz.example.org`). Am Ende zeigt es den **öffentlichen Schlüssel** (beginnt mit `-----BEGIN PUBLIC KEY-----`).
   Dieser Text ist nicht geheim; er kommt als Datei nach `installer/lizenz/keys/` ins Repository.
6. **Prüfen:** `https://lizenz.example.org/verwaltung` öffnen, anmelden, „GitHub-Zugang prüfen“ anklicken.

Später noch einmal `php einrichten.php` ändert Passwort oder Token; das Schlüsselpaar bleibt.
`php einrichten.php --schluessel` zeigt den öffentlichen Schlüssel erneut.

## Wichtig

- `daten/config.php` enthält den **geheimen Signierschlüssel** und den GitHub-Token. Nie weitergeben, nie ins Repository.
  **Sichern** (zusammen mit `daten/lizenzen.sqlite`): Geht der Signierschlüssel verloren, braucht jeder Praxisserver ein Update mit dem neuen
  öffentlichen Schlüssel – das er dann nicht mehr bekommt.
- Der Schlüssel einer Praxis wird nur **einmal** angezeigt (gespeichert wird nur sein Prüfwert). Verloren? Neuen ausstellen, alten sperren.
- Ein Schlüssel gilt für **einen** Server. Setzt die Praxis ihren Server neu auf: in der Verwaltung „Server lösen“.
- Gespeichert werden je Schlüssel: Praxisname, Notiz, Server-Kennung (Zufallswert), letzte Prüfung, Version der Basis. Keine Patientendaten.
  Der Webspace protokolliert wie üblich die IP-Adressen der anfragenden Praxisserver.
- Umzug auf eine andere Adresse: Lizenzserver unter der neuen Adresse zusätzlich einrichten (Ordner `daten` mitnehmen), neue Adresse in
  `installer/lizenz/server.json` ergänzen, die alte erst abschalten, wenn alle Praxisserver das Update haben.

## Tests

```bash
php lizenzserver/tests/lizenzserver.php
```

Von Ende zu Ende mit dem Prüfdienst der Basis: `tests/core/test_lizenz.py`.
