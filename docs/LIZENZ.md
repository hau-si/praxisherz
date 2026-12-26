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

## Zuordnungsdatei für „Zahlen aus T2med“

Sagt dem Agent auf dem T2med-Server, wo in der Datensicherung was steht (`docs/MODUL-SCHNITTSTELLE.md`, „Zuordnung“). Sie enthält keine Patientendaten, gehört aber nie
ins öffentliche Repository: Der Herausgeber lädt sie in der Verwaltung des Lizenzservers hoch (Reiter „Zuordnungsdatei“), Praxen holen sie mit gültiger Lizenz ab.

```
Verwaltung ─▶ Lizenzserver (daten/lizenzen.sqlite) ── unterschrieben ─▶ praxisherz-lizenz (root) ── unverändert ─▶ Agent auf dem T2med-Server ── Administrator stimmt zu ─▶ gilt
```

- **Wer sie bekommt:** dieselbe Regel wie bei Updates, nur Status `gueltig`. Gesperrt, pausiert, abgelaufen, anderer Server, unbekannt: nichts, auch nicht, welche Fassung gilt. Die
  Zuordnung ist Teil der laufenden Pflege wie ein Update; wer die nicht hat, behält, was schon da ist (geladen und eingespielt), bekommt aber nichts Neues. Eine Frist wie bei der
  Sperre der Module braucht es deshalb nicht.
- **Adressen** (nach der Lizenzprüfung, mit `X-Praxisherz-Lizenz` und `X-Praxisherz-Server`): `GET /v1/zuordnung/stand` = welche gilt, ohne Inhalt (60 in der Stunde je Lizenz);
  `GET /v1/zuordnung` = Paket (10 in der Stunde). Jede Auslieferung steht im Protokoll, nur mit Nummer und Lizenznummer. 404 = Lizenzserver zu alt, 410 bzw. Nummer 0 = es gilt keine.
- **Unterschrift:** `{daten, signatur}` wie bei der Lizenzprüfung, Ed25519 mit demselben Schlüssel über den ganzen Text `daten`. Paket: `format` = `praxisherz-zuordnung-1`, `zweck` =
  `t2med-zahlen`, `nummer`, `fassung`, `pruef` (SHA-256 des Inhalts), `inhalt` (Base64, höchstens 256 KB). Stand: `format` = `praxisherz-zuordnung-stand-1`, dazu `server` und `zeit`. Weil
  derselbe Schlüssel auch anderes unterschreibt, prüfen Basis und Agent Format **und** Zweck.
- **Nummer:** steigt mit jeder hochgeladenen Datei und wird nie neu vergeben. Lässt der Herausgeber eine frühere wieder gelten, ist ihre Nummer kleiner: Die Basis lädt sie nur über den
  eigenen Knopf „Ältere Fassung laden“ mit Rückfrage, der Agent warnt vor der Zustimmung. Das gilt auch, wenn die neuere vorher zurückgezogen wurde. Eine Fassung mit
  einem Datum in der Zukunft nimmt der Lizenzserver nicht an, sonst wäre danach jede richtige „älter“.
- **Basis:** `core/lib/praxisherz/zuordnung.py` (im Dienst `praxisherz-lizenz`), Ablage `/var/lib/praxisherz/lizenz/zuordnung.json` (0640 root:ph-core) und `zuordnung-stand.json` (ohne Inhalt).
  Geladen wird nur auf Klick; ob es eine neue gibt, prüft der tägliche Lauf und „Jetzt prüfen“, und nur, wenn schon eine geladen war. Seite und Weitergabe: `core/php/T2medZuordnung.php`.
- **Agent:** holt das Paket über die an sein Zertifikat gebundene Verbindung (`POST /agent/zuordnung`) und prüft die Unterschrift **selbst** mit dem Schlüssel im Programm
  (`core/client/starter/schluessel`, gleich `installer/lizenz/keys`, Test). Ein übernommener Praxisserver kann ihm also keine eigene Zuordnung als unterschrieben unterschieben, höchstens eine ältere echte –
  davor warnt das Fenster. Grenze: Bis zur ersten Zustimmung aktualisiert sich der Agent noch vom Praxisserver; dieser Schutz gilt also erst ab dem Einspielen. Eingespielt wird erst, wenn ein Administrator am T2med-Server zustimmt (`sicherung_geladen.go`).
- **Von Hand hochgeladen** (`core/php/ZuordnungDatei.php`, `core/client/starter/sicherung_hand.go`): Ein Admin kann die Datei auch ohne Lizenzserver auf derselben Seite hochladen. Browser → `POST /verwaltung/t2med/zuordnung`
  (`aktion=hochladen`, Base64, höchstens 256 KB), geprüft gegen `core/t2med/zuordnung.schema.json` (gleich dem Schema des Agents, Test). Ordner, Leseprogramm und Uhrzeiten werden weggelassen. Ablage: `zuordnung-hand.json` im
  Datenordner der Basis (0600), Angaben in `settings` `t2med.zuordnung.hand`; höchstens eine. **Es gilt die zuletzt geladene oder hochgeladene**, auch nach dem Zurückziehen (`zuletzt` in `zuordnung-stand.json`).
  - **Ohne Unterschrift:** Das Paket ist `{format: praxisherz-zuordnung-hand-1, inhalt}`. Als unterschrieben gilt nur, was der Agent selbst mit dem Schlüssel im Programm geprüft hat; was der Praxisserver dazu sagt, zählt nicht.
  - **Zustimmung:** Das Fenster beginnt mit „VON HAND in Praxisherz hochgeladen … NICHT vom Hersteller unterschrieben“, dann Fassung und Prüfsumme (erste 16 Zeichen von SHA-256, auch auf der Seite), dann was erlaubt wird.
    Vorgabe Nein; Abbrechen heißt später.
  - **Was ein übernommener Praxisserver dadurch mehr kann:** Er kann eine beliebige Zuordnung anbieten, vorher nur echte. Sagt am T2med-Server jemand Ja, kann sie andere Spalten weitergeben, als das Fenster nennt. Die Prüfsumme auf der
    Seite schützt vor Verwechslung, nicht davor: Dann zeigt er auch eine passende an. Sicher ist nur der Vergleich mit der Angabe des Herstellers.
  - **Grenzen dagegen:** Zuordnungen enthalten nie Befehle oder Abfragen (der Agent benutzt nur die Werte, die das Schema geprüft hat, auch bei doppelten Namen in der Datei); hochgeladene auch nie Ordner, Programm oder Uhrzeiten (der Agent lehnt sie sonst ab). Immer nur ein Angebot, geholt höchstens jede Minute; das Fenster öffnet nur ein
    Mensch dort. Ein Nein wird gemerkt (`sicherung-abgelehnt.json`): dieselbe Datei nie wieder, eine andere erst nach einer Stunde, nach dem dritten Nein keine mehr, bis dort jemand selbst eine Datei auswählt. Unterschriebene
    sind davon nicht betroffen.
  - **Agents bis 2.32.0** kennen den Weg nicht (Feld `hand` fehlt in ihrer Meldung) und bekommen nichts angeboten; die Seite sagt, dass der Agent zuerst aktualisiert werden muss.
- **Neuer Schlüssel des Lizenzservers:** Der Agent auf dem T2med-Server aktualisiert sich nur, wenn dort ein Administrator zustimmt. Einen neuen Schlüssel deshalb zuerst zusätzlich ausliefern (beide Ordner) und erst damit
  unterschreiben, wenn die Agents dort aktualisiert sind.
- **Neue Fassung des Agents auf dem T2med-Server** (`agent_neu.go`, ab Agent 2.35.0): Mit eingespielter Zuordnung aktualisiert er sich nie von selbst. Er zeigt eine neuere Fassung am Symbol; ein Administrator bestätigt sie dort
  (`--agent-aktualisieren`). Die Zustimmung liegt in `sicherung-agent.json` (Prüfsumme, Version, Zeit), nur für Administratoren und das System schreibbar; sie gilt für genau diese Prüfsumme, einmal und höchstens eine Stunde. Aus Praxisherz heraus geht
  es nicht. Grenze: Das Programm trägt keine Unterschrift des Herstellers. Ein übernommener Praxisserver könnte eines anbieten; sagt am T2med-Server jemand Ja, läuft es dort. Das Fenster sagt deshalb, wann man zustimmen soll.
- **Zurückziehen:** Praxisserver geben die Datei nicht mehr weiter. Schon eingespielte bleiben und werden nicht aus der Ferne entfernt.
- **Eine Datei für alle Praxen:** Ordner der Sicherungen, Leseprogramm und Uhrzeiten (`sicherung.ordner|werkzeug|zeiten`) dürfen fehlen, nur `muster` ist Pflicht. Jede Praxis trägt sie in Praxisherz ein
  (`docs/MODUL-SCHNITTSTELLE.md`, „Datensicherung je T2med-Server“); die unterschriebene Datei bleibt dabei unverändert. Beim Hochladen weist der Lizenzserver auf solche Angaben hin und
  lässt sie auf Wunsch weg (Haken, vorgewählt; `Zuordnung::ohneJePraxis`). Die Datei hat danach einen neuen Prüfwert, am T2med-Server braucht es also eine neue Zustimmung. Was dort schon galt, gilt
  weiter. **Ein älterer Agent nimmt eine Datei ohne diese Angaben nicht an:** erst die Agents auf den T2med-Servern aktualisieren, dann eine solche Datei hochladen.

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
