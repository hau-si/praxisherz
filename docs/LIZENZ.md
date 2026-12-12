# Lizenzprüfung und Updates über den Lizenzserver

Stand: Basis 0.22.0-beta.81 (29.11.2026) – **eingeschaltet**: Schlüssel `installer/lizenz/keys/praxisherz-lizenz-2026.pub.pem`, Lizenzserver `lizenz.praxisherz.de`. Entscheidungen des Nutzers: Repository privat, eigener Lizenzserver auf Webspace,
Demo-Schlüssel mit frei wählbarem Ablaufdatum, monatliche Prüfung, 21 Tage Frist, danach Sperre – **Telefon und Fax (Modul Dokumente) laufen weiter**.

## Überblick

```
Praxisserver (Basis)  ── Schlüssel + Server-Kennung ──▶  Lizenzserver (lizenzserver/, Webspace)  ── Token ──▶  GitHub (privat)
   praxisherz-lizenz (root)  ◀── signierte Antwort ───────    Verwaltung: Schlüssel ausstellen/sperren
   praxisherz-update (root)  ◀── Release-Liste, Archive ──
```

- **Aus, solange nichts eingerichtet ist:** Die Prüfung ist nur aktiv, wenn `installer/lizenz/server.json` eine Adresse nennt **und** in
  `installer/lizenz/keys/` ein öffentlicher Schlüssel des Lizenzservers liegt. Sonst bleibt alles wie bisher (Updates direkt von GitHub).
- **Schlüssel:** `PH-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX`. Ein Admin trägt ihn unter **Updates → Reiter „Lizenz“** (`/verwaltung/lizenz`) ein.
  Er liegt danach nur in `/etc/praxisherz/lizenz/schluessel` (root, 0600), nie im Protokoll, nie im Status.
- **Prüfung:** `praxisherz-lizenz.timer` sieht täglich nach, gefragt wird der Lizenzserver aber nur, wenn die letzte gültige Antwort 30 Tage alt
  ist, die Lizenz nicht gültig war oder ihr Ablauf bevorsteht. Übertragen werden Schlüssel, eine zufällige Server-Kennung
  (`/etc/praxisherz/lizenz/server-id`) und die Version der Basis – keine Praxis- oder Patientendaten.
- **Antwort:** JSON mit Status (`gueltig`, `abgelaufen`, `gesperrt`, `anderer-server`, `unbekannt`), Praxis, Art, Ablaufdatum, dazu die
  Zufallszahl der Anfrage und die Server-Kennung; signiert mit Ed25519. Die Basis glaubt nur Antworten, die zu einem Schlüssel aus
  `/etc/praxisherz/lizenz/keys` passen. Ein gefälschter Lizenzserver kann also weder freischalten noch sperren.
- **Frist und Sperre:** `ablauf` in `/var/lib/praxisherz/lizenz/status.json` ist der Zeitpunkt, ab dem die Lizenz nicht mehr zählt:
  Ablaufdatum der Lizenz, letzte gültige Prüfung + 31 Tage, erste negative Antwort oder – ohne Schlüssel – der Tag, an dem die
  Lizenzprüfung auf diesem Server aktiv wurde. Danach 21 Tage Frist (roter Hinweis für Admins auf jeder Seite, Punkt im Überblick).
  Nach der Frist lehnt die Basis in `/_auth/<modul>` alle Module außer `telefon` und `dokumente` ab (`Lizenz::FREI`); nginx leitet auf
  die Erklärseite `/gesperrt`. Verwaltung, Sicherung und Lizenzseite bleiben erreichbar, Daten und Dienste der Module bleiben unberührt.
- **Updates:** Mit aktiver Lizenzprüfung holen `update.py` und `module.py` Liste und Archive nur noch vom Lizenzserver
  (`/v1/releases`, `/v1/datei/<tag>/<name>`). Ohne gültigen Schlüssel gibt es keine Updates. Signatur und Prüfsummen der Releases
  werden wie bisher geprüft.

## Reihenfolge der Umstellung

1. Lizenzserver einrichten (`lizenzserver/README.md`), öffentlichen Schlüssel nach `installer/lizenz/keys/<name>.pub.pem` legen, Adresse in
   `installer/lizenz/server.json` prüfen, als Beta veröffentlichen.
2. Auf jedem vorhandenen Server das Update einspielen (noch aus dem öffentlichen Repository) und den Schlüssel eintragen.
3. Erst dann das Repository auf privat stellen.

## Grenzen

- Der Programmcode liegt auf dem Praxisserver lesbar vor; wer root ist, kann die Prüfung entfernen. Die Prüfung ist eine Hürde und
  eine Erinnerung, der eigentliche Schutz ist die Lizenz (rechtlich).
- Gesperrt wird die Weboberfläche der Module. Hintergrunddienste (z. B. der virtuelle Drucker der Kasse) laufen weiter, damit nichts verloren geht.
- **Neuinstallation aus dem privaten Repository (Basis beta.87):** Die Start-ISO bringt die Adressen des Lizenzservers mit
  (`/usr/share/praxisherz-iso/lizenz/server.json`). Beim ersten Start fragt `praxisherz-holen` (`iso/holen.py`) auf der ersten Konsole nach dem
  Lizenzschlüssel, so lange, bis einer passt, legt Schlüssel und Server-Kennung nach `/etc/praxisherz/lizenz` (die Basis übernimmt beides) und lädt
  das neueste Release über den Lizenzserver. Ein Testschlüssel genügt. **Nicht gebootet geprüft** (nur Tests mit nachgestelltem Lizenzserver).
  Offen: Die Start-ISO selbst liegt als Release im Repository und ist nach der Umstellung auf privat nicht mehr öffentlich ladbar – sie muss
  dann anders verteilt werden (z. B. Download beim Herausgeber). `installer/autoinstall.yaml` und `git clone` auf dem Server gehen nur,
  solange das Repository öffentlich ist; von Hand geht `sudo python3 holen.py --lizenz-server https://lizenz.praxisherz.de --kanal beta --unsigniert-erlauben`.
- Wer den Lizenzserver übernimmt, kann Praxisservern veränderte Archive anbieten. Dagegen hilft die Signaturprüfung der Releases
  (Updates → Kanal und Signaturprüfung → „Immer prüfen“), sobald Releases signiert werden.
- Nicht auf der VM, nicht mit echtem nginx-Durchlauf (`/gesperrt`-Weiterleitung) und nicht mit dem echten Webspace geprüft.
