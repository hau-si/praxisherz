# Modul-Beschreibung `module.toml`

Gilt für `core_api = "1"` (Basis ab 0.2.0) und `core_api = "2"` (Basis ab 0.22.0: zusätzlich `[system] disables`, `[[exchange]]` und `[[fileshare]]`) sowie `core_api = "3"` (Basis ab 0.22.0-beta.115: zusätzlich die gemeinsamen Symbole `PraxisherzModul::symbol()` und die Marke `PraxisherzModul::t2medMarke()`; sonst wie 2) und `core_api = "4"` (Basis ab 0.22.0-beta.211: zusätzlich der gemeinsame T2med-Zugriff `\PraxisherzFhir`; sonst wie 3), `core_api = "5"` (Basis ab 0.22.0-beta.255: zusätzlich die Patientenkarte als Bauteil) und `core_api = "6"` (Basis ab 0.22.0-beta.263: zusätzlich die Auslieferung fester Dateien `\PraxisherzDatei`; sonst wie 5) und `core_api = "7"` (Basis ab 0.22.0-beta.281: zusätzlich die Verbindung `ki` mit `PraxisherzModul::kiText|kiTon`; sonst wie 6) und `core_api = "8"` (Basis ab 0.22.0-beta.289: die internen Namen heißen `praxisherz-…`/`ph-<id>`/`PRAXISHERZ_…`/`PraxisherzModul`; ältere Module laufen mit dieser Basis nicht mehr, alle mitgelieferten sind umgestellt) und `core_api = "9"` (Basis ab 0.22.0-beta.321: zusätzlich der GDT-Weg `\PraxisherzGdt`, siehe `docs/MODUL-SCHNITTSTELLE.md`; sonst wie 8), `core_api = "10"` (Basis ab 0.22.0-beta.355: E-Mails der Module mit Anhang) und `core_api = "11"` (Basis ab 0.22.0-beta.358: zusätzlich die Verbindung `patienten` mit `\PraxisherzPatienten`; sonst wie 10) und `core_api = "12"` (Basis ab 0.22.0-beta.403: zusätzlich „Mit KI erstellen“ mit `\PraxisherzKiEntwurf`; sonst wie 11) und `core_api = "16"` (zusätzlich die KI-Warteschlange `$k->kiSchlange()`, siehe `docs/MODUL-SCHNITTSTELLE.md`) und `core_api = "17"` (zusätzlich drei unabhängige Haken je Modul in `t2med_zugang` und der gemeinsame Rückweg in die Akte `\PraxisherzRueckweg`; sonst wie 16) und `core_api = "18"` (zusätzlich die Verbindung `texte` mit `$k->texte()`, `$k->festerText()` und `$k->signatur()` sowie die Patientenkarte mit `[web] patient` und `\PraxisherzKarte`; sonst wie 17), `core_api = "19"` (`PraxisherzPatienten::neu`) und `core_api = "20"` (zusätzlich `\PraxisherzMarke` und die Rückfrage `\PraxisherzKontaktFrage` sowie der Drucker eines bestimmten PCs mit `$k->druckerFuer()`, `$k->druckerFuerAlle()` und `$k->amDrucker()`, siehe `docs/MODUL-SCHNITTSTELLE.md`, „Drucker je PC“; sonst wie 19) sowie `core_api = "21"` (Basis ab 0.22.0-beta.497: zusätzlich `[web] agent` und `agent_fenster` sowie `wie` an einem Recht und die Arbeitsplätze am Aufruf vom PC (`PRAXISHERZ_STARTER_PLAETZE`); sonst wie 20), `core_api = "22"` (zusätzlich `$k->akteWege()` und die Marken „Quelle“; sonst wie 21) und `core_api = "23"` (die Basis hebt Regelpakete der Auswertung beim Aktualisieren auf und gibt dem Fragebogen geladene Zusatzinhalte zum Lesen, siehe `docs/LIZENZ.md`; sonst wie 22), `core_api = "24"` (zusätzlich `sprecher` bei Aufnahmen an die KI, siehe `docs/MODUL-SCHNITTSTELLE.md`, „Nach Sprechern getrennt“; sonst wie 23) `core_api = "25"` (zusätzlich `PraxisherzRueckweg::eintrag()` und `transaktion()`: Anamnese, Befund, Therapie und Procedere als eigene Eintragsarten von T2med; sonst wie 24), `core_api = "26"` (öffentlicher Schlüssel für die Stiftdaten im Modul Signatur; sonst wie 25) `core_api = "27"` (derselbe Schlüssel auch im Fragebogen; sonst wie 26) sowie `core_api = "28"` (zentrale Löschfristen mit `fristen.json` und `$k->fristen()`, siehe `docs/MODUL-SCHNITTSTELLE.md`, „Löschfristen“; sonst wie 27) und `core_api = "31"` (zusätzlich `\PraxisherzPatienten::antwortKontakt()`, das Schreibfeld „Antworten“ `.ph-antwort` und der Knopf `data-kim-suche`; sonst wie 30). Jedes Modul liegt in `modules/<id>/` und bringt dort eine `module.toml` mit.
Geprüft wird sie mit

```
core/bin/praxisherz-modul-pruefen modules/<id>          # ein Modul
core/bin/praxisherz-modul-pruefen --alle modules        # alle Module und Konflikte zwischen ihnen
core/bin/praxisherz-modul-pruefen --json modules/<id>   # geprüfte Fassung als JSON
```

Rückgabe 0 = gültig, 1 = ungültig (alle Fehler werden aufgelistet), 2 = falscher Aufruf.

Nur dieses Prüfprogramm liest `module.toml`. Installer, Updater, Firewall, Druckerverwaltung und Webinterface lesen
seine Ausgabe (`--alle --json`), die die Basis als `/var/lib/praxisherz/core/modules.json` ablegt.

## Installation

Module installiert, aktualisiert und entfernt die Basis (Einrichtung → Module bzw. `sudo praxisherz-module …`). Quellen: die mit
der Basis gelieferten Module (`modules/<id>/` im Release der Basis, ohne `beispiel`) und GitHub-Releases `<id>-v<version>`
mit dem Archiv `modules/<id>/…` (`scripts/release-bauen <id>`). Das Programm landet in `/opt/praxisherz/<id>/releases/<version>/<id>/`
(nur root beschreibbar), aktiv über `/opt/praxisherz/<id>/current`. FastCGI-Module bekommen eine eigene php-fpm-Instanz
(`praxisherz-<id>-php.service`, Konfiguration `/etc/praxisherz/module/<id>/php-fpm.conf`, `open_basedir` auf die eigenen Ordner).

## Grundregeln

- **Streng:** unbekannte Abschnitte und Schlüssel sowie falsche Typen sind Fehler.
- Datei höchstens 64 KiB, UTF-8.
- Texte (`name`, `label` …): ohne Steuerzeichen, nicht leer, höchstens 80 Zeichen (`description` 300).
- **Pfade im Modulordner** (Haken, PPD, Backend): relativ, nur `A–Z a–z 0–9 _ . -` und `/`, kein `..`.
  Bei der Prüfung eines Ordners müssen die Dateien existieren und echte Dateien sein; kein Teil des Pfads darf ein Verweis (Symlink) sein.
  Die Dateien dürfen für Gruppe und andere nicht beschreibbar sein. Haken und Backends müssen ausführbar sein.
- Der Modulordner muss so heißen wie `module.id`.

## Abschnitte

### `[module]` – Pflicht

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `id` | ja | Kleinbuchstaben, Ziffern, einzelne Bindestriche, beginnt mit Buchstaben, 2 bis 29 Zeichen. Reserviert: `core`, `praxisherz`, `admin`, `ablage`, `sicherung`, `drucker`, `zertifikat`, `firewall`, `update`, `updates`, `beta`, `stabil`, `requests`, `run` |
| `name` | ja | Anzeigename im Menü |
| `version` | ja | `X.Y.Z`, optional mit Vorabkennung: `2.1.0-beta.3` |
| `core_api` | ja | Text, z. B. `"1"`; muss in `core/API` stehen |
| `description` | nein | kurze Beschreibung (höchstens 300 Zeichen) |
| `requires` | nein | nur `core_api = "2"`: Module, die vorher installiert sein müssen (IDs, höchstens 5), z. B. `["telefon"]`. Installieren geht erst danach, Entfernen der gebrauchten Module erst ohne dieses Modul |

### `[system]` – Pflicht

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `user` | ja | genau `ph-<id>`; der Systembenutzer, unter dem alle Dienste und Haken des Moduls laufen |
| `data` | ja | genau `/var/lib/praxisherz/<id>`; eigener Datenordner (0700) |
| `packages` | nein | Ubuntu-Pakete, höchstens 50, Muster `[a-z0-9][a-z0-9+.-]+`. Die Basis installiert sie. |
| `disables` | nein | nur `core_api = "2"`: Dienste aus Ubuntu-Paketen, die das Modul selbst betreibt; die Basis stoppt und maskiert sie bei der Installation und hebt die Maskierung beim Entfernen auf. Erlaubt: `asterisk.service` (Modul Telefon betreibt eine eigene Asterisk-Instanz) |
| `services` | nein | systemd-Einheiten des Moduls, höchstens 20, nur `praxisherz-<id>[-…].service/.timer/.path/.socket`. Die Dateien liegen im Modul unter `systemd/<name>`; jeder Dienst muss genau `User=ph-<id>` enthalten (keine Gruppen, keine Befehle mit Vorrechten). Takt, Bedingung und Journalstufe: [SPARSAM-SCHREIBEN.md](SPARSAM-SCHREIBEN.md) |

### `[web]` – optional

`einstellungen` (optional, z. B. `"/settings.php"`): Seite unter dem Webpfad, die Modul-Admins unter „Einstellungen“ in der Seitenleiste der Basis sehen.

Ohne `[web]` erscheint das Modul nicht im Menü (z. B. ein reines Druckmodul).

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `path` | ja | `/` und 1–31 Zeichen aus `a–z 0–9 -`. Reserviert: `/anmelden`, `/abmelden`, `/verwaltung`, `/einrichtung`, `/konto`, `/hilfe`, `/assets`, `/api`, `/_auth`, `/_health`, `/core`, `/praxisherz` |
| `upstream` | ja | genau `unix:/run/praxisherz/<id>/web.sock`. Der Ordner gehört `ph-<id>`, Gruppe `www-data`, Rechte 0750: nur das Modul und nginx kommen hinein, andere Module nicht |
| `protocol` | nein | `"http"` (Vorgabe: das Modul spricht HTTP über den Socket) oder `"fastcgi"` (PHP über php-fpm) |
| `entry` | bei `fastcgi` | Einstiegsdatei im Modulordner, z. B. `public/index.php`; alle Anfragen unter `path` gehen an sie |
| `websocket` | nein | Port (1024–65535, nicht reserviert) eines Dienstes des Moduls auf 127.0.0.1: nginx leitet `<pfad>/ws` als WebSocket dorthin (`/ws`), nur mit Anmeldung und Zugang zum Modul und nur von Seiten des eigenen Servers (Origin). Cookie, Anmeldekopf und Origin gibt nginx nicht weiter. Der Dienst darf nur auf 127.0.0.1 hören. Dazu gibt es bei PHP-Modulen `<pfad>/ws/zu` für `sendBeacon` beim Schließen einer Seite: nur POST von eigenen Seiten, höchstens 1 KB, **ohne** Anmeldung (`PRAXISHERZ_OEFFENTLICH=ws-zu`); das Modul prüft selbst eine geheime Zufallskennung |
| `agent` | nein | `true` (ab `core_api = "21"`): Der Praxisherz-Agent darf dem Modul am Zertifikats-Port schicken: `POST /agent/<modul>`, höchstens 1 MB, nur mit Zugang und eingetragenem Zertifikat. Das Modul sieht `PRAXISHERZ_OEFFENTLICH=agent` und in `PRAXISHERZ_ARBEITSPLATZ` den Rechner; welcher durchkommt, entscheidet die Basis (heute nur Auswertung, `docs/MODUL-SCHNITTSTELLE.md`, „Summen aus der T2med-Sicherung“). Nur mit `fastcgi`. Vorgabe `false` |
| `agent_fenster` | nein | `true` (ab `core_api = "21"`): Das Modul füllt ein eigenes Fenster des Praxisherz-Agents: `POST /agent/<modul>/fenster` am Zertifikats-Port, höchstens 64 KB, für jeden PC mit Zugang und eingetragenem Zertifikat. In `PRAXISHERZ_ARBEITSPLATZ` steht unter `fenster`, ob an diesem PC jemand mit dem Recht angemeldet ist (heute nur Auswertung, `docs/MODUL-SCHNITTSTELLE.md`, „Fenster „Offene Ziffern““). Nur mit `fastcgi`. Vorgabe `false` |
| `uploads` | nein | `true`: Formular-Uploads (`multipart/form-data`, `$_FILES`) sind erlaubt, bis 3 MB je Datei. Sonst ist `file_uploads` im Modul-Dienst aus. Nur mit `fastcgi`. Vorgabe `false` |
| `personen` | nein | `true`: Das Modul bekommt mit jeder Anfrage die Personen mit Zugang zu diesem Modul (Anmeldename, Name, Gruppen, Rechte im Modul; `X-Praxisherz-Personen`, PHP `$k->personen()`), z. B. um an eine Gruppe vorzulegen. `"alle"` (Basis ab 0.22.0-beta.123): zusätzlich die aktiven Konten ohne Zugang zum Modul, ohne Rechte in der Liste (z. B. Personal: eine Akte mit einem Konto verknüpfen). `"kontakt"` (Basis ab 0.22.0-beta.158): wie `"alle"`, dazu je Konto die bestätigte E-Mail-Adresse und die Handynummer (`email`, `handy`; leer = nicht hinterlegt) – nur für Module, die Kontaktdaten wirklich brauchen (Personal: die Akte übernimmt sie aus dem Konto). Erst mit `core_api = "2"` (Basis ab 0.22.0-beta.46). Vorgabe `false` |
| `patient` | nein | `true` (ab `core_api = "18"`): Das Modul beantwortet `POST <path>/patient-karte` mit dem, was für einen Patienten offen ist (Patientenkarte jeder Modulseite), siehe `docs/MODUL-SCHNITTSTELLE.md`, „Patientenkarte“. Vorgabe `false` |
| `hinweise` | nein | `true`: Das Modul meldet der Startseite, was für die angemeldete Person ansteht. Die Seiten rufen dazu `GET <path>/hinweise` auf (Morgenübersicht, Zähler in der Seitenleiste, Zahl im Tab-Titel; Format in `docs/MODUL-SCHNITTSTELLE.md`). Erst mit `core_api = "2"` (Basis ab 0.22.0-beta.70). Vorgabe `false` |

### `[[firewall]]` – optional, höchstens 20

Ports, die das Modul im Praxisnetz anbietet. Der Admin schaltet sie in der Firewall frei. Solange auf einem neuen Server die Einstellung der Installation gilt, öffnen sich `scope = "nets"` für private Netze von selbst; `any` nie.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `name` | ja | Bezeichnung in der Firewall-Seite |
| `port` | ja | Zahl (`8766`) oder Bereich als Text (`"10000-20000"`), 1–65535 |
| `proto` | ja | `"tcp"` oder `"udp"` |
| `scope` | nein | `"nets"` (Vorgabe: nur aus den freigegebenen Praxisnetzen) oder `"any"` (von überall, z. B. VPN-Gegenstellen) |

Der Basis vorbehalten und daher abgelehnt: tcp 22 (SSH), tcp 443 (HTTPS), tcp 445 (Samba), tcp/udp 631 (CUPS).
Drucker, die ein Modul per Samba oder IPP freigibt, brauchen deshalb keinen eigenen Firewall-Eintrag.
Bereiche eines Moduls dürfen sich nicht überschneiden, auch nicht mit denen anderer Module.

### `[[rights]]` – optional, höchstens 30

Rechte, die der Admin Mitarbeitern als Kästchen zuweist. Admin-Rechte je Modul vergibt die Basis selbst.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `id` | ja | `[a-z][a-z0-9_]*`, höchstens 31 Zeichen, eindeutig im Modul; `admin` ist reserviert |
| `label` | ja | Text des Kästchens |
| `mfa` | nein | `true`: Vorschlag, dieses Recht der Gruppe MFA zu geben (Basis ab 0.22.0-beta.78). Unveränderte Gruppen enthalten es von selbst; hat der Admin die Gruppe angepasst, fragt die Seite „Benutzer und Gruppen“ nach dem Installieren nach. Nur für Rechte der täglichen Arbeit setzen, nie für Einstellungen. |
| `wie` | nein | ab `core_api = "21"`: `id` eines Rechts, das weiter oben in derselben Datei steht: Dieses neue Recht war bisher Teil davon. Gruppen und Benutzer, die das andere Recht haben, behalten es nach der Aktualisierung; die Seite „Benutzer und Gruppen“ fragt nach, ob das so bleiben soll („Behalten“ oder „Entziehen“). |

### `[backup]` – optional

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `paths` | ja | 1–20 absolute Pfade innerhalb von `/var/lib/praxisherz/<id>` |
| `snapshot` | nein | Haken, der vor der Sicherung eine stimmige Kopie erzeugt (z. B. SQLite per `VACUUM INTO`) |
| `settings` | nein | 0–20 Dateien oder Ordner mit den Einstellungen des Moduls (innerhalb von `/var/lib/praxisherz/<id>`); kommen in den verschlüsselten Export der Einstellungen (Einrichtung → Sicherung) |

### `[[printers]]` – optional, höchstens 10

Virtuelle Drucker des Moduls. Die Druckerverwaltung der Basis legt sie an und entfernt sie wieder.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `name` | ja | Warteschlangenname, 1–40 Zeichen aus `A–Z a–z 0–9 _ -`, über alle Module eindeutig (ohne Groß-/Kleinschreibung) |
| `label` | ja | Beschreibung |
| `command` | eins von beiden | **Empfohlen.** Programm im Modulordner; die Basis startet dafür einen IPP-Everywhere-Drucker (`ippeveprinter`) als `ph-<id>`, nur auf localhost. Das Programm bekommt jeden Auftrag als Datei (Pfad als Argument) und läuft als Modul-Benutzer |
| `paper` | nein | nur mit `command`: Papierformat der Warteschlange für Windows/Mac: `A4` (Vorgabe), `A5` oder `A6` |
| `formats` | nein | nur mit `command`: angenommene Dateitypen, Vorgabe `["application/pdf"]`, höchstens 5 |
| `ppd` | eins von beiden | Ältere Art: CUPS-Warteschlange mit PPD-Datei aus dem Modulordner (CUPS behandelt PPDs als veraltet) |
| `backend` | nein | nur mit `ppd`: CUPS-Backend im Modulordner (ausführbar, läuft als Benutzer `lp`). Ohne Backend verwirft die Warteschlange die Ausgabe der Filter (Backend `praxisherz-leer` der Basis) |
| `share` | nein | Liste aus `"samba"` und `"ipp"`: wie die Arbeitsplätze den Drucker erreichen. IPP ist bei virtuellen Druckern immer an (Standardweg für alle Betriebssysteme), auch wenn es hier fehlt; Samba (alte Windows-Freigabe) ist nur eine Vorgabe für neue Drucker, der Admin schaltet es unter Einrichtung → Drucker ein oder aus |

### `[printer_list]` – optional

Veränderbare Druckerliste (z. B. Faxdrucker, die der Admin in den Einstellungen des Moduls erweitert). Das Modul schreibt die Namen
nach `/var/lib/praxisherz/<id>/<file>` (`{"drucker": [{"name": "vFax"}, …]}`); die Basis legt beim Abgleichen (Einrichtung → Drucker →
„Virtuelle Drucker der Module abgleichen“, auch bei Installieren und Aktualisieren des Moduls) für jeden Namen einen virtuellen Drucker an.
Alle Drucker der Liste teilen sich Programm, Beschreibung und Papier. Das Programm bekommt den Druckernamen in der Umgebungsvariablen
`PRAXISHERZ_DRUCKER`. Zusammen mit `[[printers]]` höchstens 10 Drucker.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `prefix` | ja | Jeder Name muss so beginnen (z. B. `vFax`); schützt Namen anderer Module |
| `label` | ja | Beschreibung |
| `command` | ja | Programm im Modulordner wie bei `[[printers]]` |
| `file` | ja | Dateiname im Datenordner, `*.json`, höchstens 64 KB |
| `default` | nein | Namen, solange die Datei fehlt oder kaputt ist (Vorgabe: nur `prefix`) |
| `max` | nein | höchstens so viele Drucker aus der Liste (Vorgabe 10) |
| `paper`, `formats`, `share` | nein | wie bei `[[printers]]` |

### `[[starters]]` – optional

Einstiege aus T2med für den zentralen Arbeitsplatz-Starter der Basis. Nur mit `[web] protocol = "fastcgi"`. Höchstens 5 Einträge je Modul.
T2med ruft Praxisherz nur über **ein** Schema auf: `praxisherz://?aktion=<aktion>&kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}`
(Vorgabe von T2med, Rückmeldung vom 15.12.2026). Ohne `aktion` öffnet der Starter die Startseite von Praxisherz.

| Feld | Pflicht | Bedeutung |
|---|---|---|
| `aktion` | ja | Wert des Parameters `aktion`: die Modul-ID oder `<modul-id>-<name>` (Kleinbuchstaben, Ziffern, einzelne Bindestriche, höchstens 30 Zeichen); über alle Module eindeutig |
| `label` | ja | Name des Kontexts für die Anzeige der T2med-Einträge (Einrichtung → T2med) |

Das Starterprogramm sendet `POST https://<server>/starter/<modul-id>` (JSON mit `aktion`, `context_id`, `fhir_base_url`, `oauth_token`, `action = "launch"`).
Die Basis prüft vorher den Starter-Schlüssel; das Modul sieht `PRAXISHERZ_OEFFENTLICH=starter` und `PRAXISHERZ_STARTER_GEPRUEFT=1` und antwortet mit
`{"url": "https://<server>/#launch=<64 Hex-Zeichen>&m=<modul-id>"}`. Die Basis leitet nach der Anmeldung an `<web.path>/#launch=…` weiter; das Modul
löst den Code ein.

### `[[connections]]` – optional

Zentrale Verbindungen, die die Basis verwaltet (Seite „Verbindungen“). Nur Module, die eine Verbindung hier anmelden,
bekommen deren Zugangsdaten; sie sind dann nur für `ph-<id>` lesbar. Zugänge, die nur ein Modul braucht
(z. B. SumUp-API, Google), verwaltet das Modul selbst.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `id` | ja | `"texte"` (ab `core_api = "18"`: Texte zum Anklicken, Begleittexte und Signatur aus Praxis → Texte und Signatur), `"briefkopf"` (Praxislogo aus Einrichtung → Praxisdaten: `typ` = `png` oder `jpeg`, `daten` = Base64, `stand`, `groesse`; fehlt, solange kein Logo hinterlegt ist), `"postfaecher"` (nur `core_api = "15"`: Postfächer zum Empfangen von E-Mail und KIM), `"t2med"` (FHIR-Zugang zu T2med), `"t2med_geraet"` (Zugangstoken aus der Anmeldung ohne Aufruf aus der Akte, OAuth Device Flow, vorbereitet ab Basis 0.22.0-beta.204; nur zusammen mit `"t2med"`, siehe `docs/MODUL-SCHNITTSTELLE.md`), `"mail"` (E-Mail-Versand: `art` = `smtp` mit Server und Zugang oder `gmail` mit `client_id`, `client_secret`, `refresh_token` für die Gmail-API, Umfang gmail.send; ein Modul muss beide Arten unterstützen oder `art` prüfen), `"letterxpress"` (Briefversand: `username`, `api_key`, `modus` = `test`/`live`), `"ablage"` (Netzwerkspeicher), `"uebersetzung"` (DeepL: `api_key`, `url` = Gratis- oder Pro-Adresse; nur Vorlagentexte, keine Patientendaten), `"uebersetzung_lokal"` (LibreTranslate auf dem Praxisserver: `url` = `http://127.0.0.1:5005`, `api_key` als Kopfzeile `X-Praxisherz-Schluessel`, `sprachen`; Texte verlassen den Server nicht, deshalb auch für Antworten von Patienten) `"zeiten"` (Öffnungszeiten, Schließungen, Feiertage und Vertretungen aus Praxis → Öffnungszeiten; Aufbau in `docs/MODUL-SCHNITTSTELLE.md`), `"google_beitraege"` (Beiträge im Google-Unternehmensprofil über den Zugang der Basis, ab Basis 0.22.0-beta.241; siehe `docs/MODUL-SCHNITTSTELLE.md`) `"arbeitsplatz"` (Hinweise an einzelne Arbeitsplätze, z. B. „Anruf: Akte öffnen“; Ordner `arbeitsplatz.ordner`, ab Basis 0.22.0-beta.312, siehe `docs/MODUL-SCHNITTSTELLE.md`), `"nachrichten"` (SMS und E-Mail über den Nachrichten-Ausgang der Basis, ohne Zugangsdaten im Modul; siehe `docs/MODUL-SCHNITTSTELLE.md`), `"patienten"` (Patientenverzeichnis der Basis aus Praxis → Verzeichnis, ab `core_api = "11"`: das Modul kommt in die Gruppe ph-patienten, liest die Datei nur über `PraxisherzPatienten` und meldet Änderungen über dessen `melden()`; siehe `docs/MODUL-SCHNITTSTELLE.md`, „Patientenverzeichnis“) oder `"ki"` (KI-Anbieter der Basis, nur `core_api = "7"`: Aufträge über den Dienst der Basis, das Modul bekommt nur Kennung, Name und Modell der Anbieter, nie Adresse oder Schlüssel; siehe `docs/MODUL-SCHNITTSTELLE.md`); je einmal |
| `purpose` | ja | wofür das Modul die Verbindung nutzt, höchstens 120 Zeichen; wird dem Admin angezeigt |
| `required` | nein | `true` (Vorgabe): ohne die Verbindung arbeitet das Modul nicht; `false`: nur einzelne Funktionen fehlen |

### `[[exchange]]` – optional, höchstens 5, nur `core_api = "2"`

Gemeinsamer Austauschordner mit einem anderen Modul (z. B. Fax ↔ Telefon). Die Basis legt ihn erst an, wenn **beide** Module
installiert sind und einander anmelden: `/var/spool/praxisherz/austausch/<a>_<b>` (IDs alphabetisch), root, 0770, ACL nur für
`ph-<a>` und `ph-<b>` (auch als Vorgabe für neue Dateien). Danach starten die Dienste beider Module neu.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `module` | ja | ID des anderen Moduls |
| `purpose` | ja | wofür der Ordner dient, höchstens 120 Zeichen |

- Die Weboberfläche (php-fpm) des Moduls darf den Ordner lesen und schreiben (`open_basedir`, `ReadWritePaths`).
- Eigene Dienste des Moduls tragen ihn selbst ein: `ReadWritePaths=… -/var/spool/praxisherz/austausch/<a>_<b>` (mit `-`, falls er noch fehlt).
- Neue Dateien bekommen die Rechte über die Vorgabe-ACL nur, wenn sie mit Gruppenrechten angelegt werden (Modus 0660 bzw. 0770,
  z. B. `chmod` nach `tempnam`). Inhalt und Format des Ordners legen die beiden Module fest.

### `[[fileshare]]` – optional, höchstens 3, nur `core_api = "2"`

Ordner im Datenverzeichnis des Moduls, den ein Admin unter Einrichtung → Drucker als **Windows-Freigabe zum Ablegen** einschalten kann
(Vorgabe: aus). Beim Einschalten vergibt der Admin ein Kennwort (8 bis 64 Zeichen); angemeldet wird mit dem Samba-Benutzer `ph-<id>`, Gastzugriff gibt es nicht (Windows 11 24H2 verlangt eine Anmeldung). Dateien gehören `ph-<id>` (Modus 0600, Ordner 0700); beim Ausschalten wird der Samba-Zugang gelöscht. Erreichbar
nur, wenn die Firewall „Drucken über Windows-Freigabe (445)“ für das Netz freigegeben ist. Das Modul überwacht den Ordner selbst
(z. B. mit einer `.path`-Einheit) und muss unvollständig kopierte Dateien abwarten.

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `id` | ja | Kennung, klein geschrieben, innerhalb des Moduls eindeutig |
| `name` | ja | Freigabename (Buchstaben, Ziffern, `_`, `-`; höchstens 31 Zeichen), darf kein Druckername sein |
| `label` | ja | Beschreibung für den Admin, höchstens 80 Zeichen |
| `path` | ja | Ordner relativ zu `[system] data` (z. B. `ablage`); die Basis legt ihn beim Einschalten an |

### `[setup]` – optional

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `overview` | nein | Haken, der den Einrichtungs-Überblick des Moduls als JSON ausgibt (Format unten) |

### `[hooks]` – optional

| Schlüssel | Bedeutung |
|---|---|
| `install`, `update`, `remove` | beim Installieren, nach dem Aktualisieren, vor dem Entfernen |
| `busy` | Rückgabe 0 = frei, 75 = gerade beschäftigt (z. B. laufende Kartenzahlung); dann kein Update |
| `health` | Prüfung nach dem Start; Rückgabe 0 = gesund. Der Updater springt sonst zurück |
| `apparmor` | Programme, die Zugriff auf den Datenordner brauchen; erlaubt: `gs`, `qpdf` |

Alle Haken laufen als Modul-Benutzer `ph-<id>`, nie als root. Was root braucht (Pakete, Drucker, Firewall, AppArmor),
erledigt die Basis anhand der Angaben in dieser Datei.

## Einrichtungs-Überblick (`setup.overview`)

Der Haken gibt auf der Standardausgabe aus:

```json
{"items": [
  {"title": "SumUp-Schlüssel eingetragen", "state": "done", "hint": "", "link": "/kasse/einstellungen"},
  {"title": "Bondrucker gewählt", "state": "open", "hint": "Unter Einstellungen → Drucken", "link": "/kasse/einstellungen#drucken"}
]}
```

`state`: `done`, `open` oder `error`. `link` muss mit dem eigenen `web.path` beginnen (ein anderer entfällt). Höchstens 30 Punkte.

### Auskunft für „Einrichtung → Übersichten“ (freiwillig, erwünscht)

Neben `items` kann der Haken `auskunft` liefern. Die Basis zeigt daraus für Admins, was wie lange aufbewahrt wird, welche KI was macht
und wer welche automatische E-Mail bekommt. Die Werte kommen aus den **echten Einstellungen** des Moduls, nie Patientendaten oder Schlüssel:

```json
{"items": [], "auskunft": {
  "fristen": [{"was": "Erledigte Dokumente", "nach": "30 Tagen", "link": "/dokumente/einstellungen#aufbewahrung"}],
  "ki": [{"aufgabe": "Briefe erkennen", "anbieter": "KI-Rechner", "modell": "beispiel-7b", "extern": false, "an": true, "grund": "", "link": "/dokumente/einstellungen#ki"}],
  "mails": [{"was": "Neues Fax eingegangen", "an": ["praxis@example.org"], "noetig": false, "hinweis": "", "link": "/dokumente/einstellungen#fax"}]
}}
```

- `fristen`: `nach` leer = wird nie gelöscht; `link` leer = Frist ist fest.
- `ki`: `anbieter` leer = Aufgabe ist aus; `extern` true/false, `null` = je nach Wahl; `an` = arbeitet wirklich (bei externen erst nach Zustimmung); `grund` = warum nicht.
- `mails`: `an` = Empfänger; `noetig` = ohne Empfänger rot („niemand“); `hinweis` = z. B. „ausgeschaltet“.
- `internet` (freiwillig): `{"termin": "https://…"}` = Internetadressen, die das Modul **selbst** gespeichert hat (`homepage`, `impressum`, `datenschutz`, `termin`).
  Die Basis übernimmt sie einmal in Einrichtung → Praxisdaten → Internet und zeigt später dort, wenn ein Modul eine andere Adresse benutzt. Ohne eigenen Wert nichts melden.
- `texte` (nur zur einmaligen Übernahme): `{"liste": null | [{id, titel, text, art, wege, orte}], "signatur": "…"}` = Texte, die das Modul **selbst** gespeichert hat;
  `liste` `null` = nie geändert. Nennt die Verbindung `texte` das Modul unter `uebernommen`, meldet es nichts mehr und legt seine alte Ablage 90 Tage beiseite; nennt sie es später nicht mehr (Rücksprung der Basis), meldet es sie wieder.
- `fristen` ab `core_api = "28"`: Zeilen baut `$k->fristen()->auskunft(…)` aus der `fristen.json`; `link` ist dort leer, eingestellt wird in der Basis. Felder, Platzbedarf und Aufrufe:
  `docs/MODUL-SCHNITTSTELLE.md`, „Löschfristen“. Zeilen ohne `kennung` gelten weiter wie bisher (nur Anzeige).
- Je Liste höchstens 30 Zeilen (`fristen` und `texte` 60), ganze Ausgabe höchstens 200 KB, `link` nur im eigenen `web.path`. Ungültige Zeilen fallen weg. In den Modulen liegt das in
  `src/Auskunft.php`; **neue Aufbewahrungsfrist, KI-Aufgabe oder automatische E-Mail ⇒ dort eintragen.** Die Ablage ist nur für die Basis lesbar.

## Vollständiges Beispiel

Entspricht `modules/beispiel/module.toml`; die Tests prüfen, dass dieses Beispiel gültig ist.

```toml
[module]
id = "beispiel"
name = "Beispielmodul"
version = "0.2.2-beta.1"
core_api = "1"
description = "Zeigt alle Felder der Modul-Beschreibung; nur für Tests."

[system]
packages = ["sqlite3"]
services = ["praxisherz-beispiel-worker.service"]
user = "ph-beispiel"
data = "/var/lib/praxisherz/beispiel"

[web]
path = "/beispiel"
upstream = "unix:/run/praxisherz/beispiel/web.sock"

[[firewall]]
name = "Beispiel-Schnittstelle für Geräte im Praxisnetz"
port = 8766
proto = "tcp"

[[firewall]]
name = "Beispiel-Bereich für Sprachdaten"
port = "10000-10010"
proto = "udp"

[[rights]]
id = "ansehen"
label = "Beispiel-Liste ansehen"

[[rights]]
id = "bearbeiten"
label = "Beispiel-Einträge bearbeiten"

[backup]
paths = ["/var/lib/praxisherz/beispiel"]
snapshot = "bin/backup-snapshot"
settings = ["/var/lib/praxisherz/beispiel/einstellungen.json"]

[[printers]]
name = "Beispiel-Drucker"
label = "Beispiel: Nimmt Druckaufträge für das Beispielmodul an."
ppd = "printer/beispiel.ppd"
backend = "printer/praxisherz-beispiel-backend"
share = ["samba", "ipp"]

[[printers]]
name = "Beispiel-PDF"
label = "Beispiel: Nimmt PDF-Aufträge für das Beispielmodul an."
command = "printer/praxisherz-beispiel-druck"
formats = ["application/pdf"]
share = ["ipp"]

[[connections]]
id = "t2med"
purpose = "Beispiel: Patient zum Vorgang lesen"

[[connections]]
id = "mail"
purpose = "Beispiel: Nachricht an die Praxis senden"
required = false

[setup]
overview = "bin/setup-overview"

[hooks]
install = "bin/install"
update = "bin/update"
remove = "bin/remove"
busy = "bin/busy"
health = "bin/health"
apparmor = ["gs"]
```

## Ausgabe (`--json`)

Die geprüfte Fassung enthält alle Abschnitte, fehlende mit Vorgaben (`web`/`backup`: `null`, Listen leer, Haken `null`).
Firewall-Ports stehen vereinheitlicht als `from`/`to` (Zahlen). `--alle --json` liefert
`{"core_api": ["1"], "modules": [...]}`, sortiert nach Ordnername.
