# Praxisherz-Lizenzserver

Kleines PHP-Programm für einen Webspace (PHP ab 8.1 mit `sodium`, `pdo_sqlite`, `curl`, `mbstring`). Praxisherz selbst ist frei (MIT) und braucht ihn nicht.
Der Name stammt aus der Anfangszeit. Heute dient das Programm dazu:

- **Freischaltungen:** Praxen fragen an, der Herausgeber prüft und schaltet frei.
- **Zuordnungsdatei, Regelpakete und Zusatzinhalte** gehen signiert an freigeschaltete Praxen.
- **Forum** für freigeschaltete Praxen.
- **Download-Seite** für fertige VM und Start-ISO.

Früher ausgestellte Lizenzschlüssel öffnen denselben Weg zur Zuordnungsdatei und zu den Regelpaketen. Zum Benutzen von Praxisherz sind sie nicht nötig.
Wie die Praxisserver damit umgehen: [docs/LIZENZ.md](../docs/LIZENZ.md).

## Einrichten (einmalig)

1. **Subdomain anlegen**, z. B. `lizenz.example.org`, mit SSL-Zertifikat und „immer HTTPS“.
2. **Ordner `lizenzserver` hochladen** (SFTP), z. B. nach `~/lizenzserver`.
3. **Zielordner der Subdomain** auf `lizenzserver/public` stellen. Nur dieser Ordner darf aus dem Internet erreichbar sein.
   (Geht das nicht: Die Ordner `src`, `daten`, `tests` und der Hauptordner sperren sich per `.htaccess` selbst.)
4. **Einrichten im Browser:**
   1. Eine Textdatei `einrichtung.txt` mit einem selbst gewählten Einrichtungscode (mindestens 12 Zeichen) per FTP nach `lizenzserver/daten` legen.
   2. `https://lizenz.example.org/einrichten` öffnen. Code, Passwort für die Verwaltung (mindestens 12 Zeichen, zweimal), Repository und Adresse eintragen, **Einrichten** anklicken.
   3. Die Seite zeigt den **öffentlichen Schlüssel**. Er ist nicht geheim und gehört nach `installer/lizenz/keys/` ins Repository. Er steht später auch in der Verwaltung unter „Verbindung“.

   Die Datei `einrichtung.txt` wird danach gelöscht; ohne sie gibt es die Seite nicht. Passwort oder Token später ändern: Datei mit neuem Code erneut hochladen und nur die Felder ausfüllen, die sich ändern.
   Mit SSH geht es auch im Ordner `lizenzserver` mit `php einrichten.php`; `php einrichten.php --schluessel` zeigt den öffentlichen Schlüssel erneut.
5. **Prüfen:** `https://lizenz.example.org/verwaltung` öffnen, anmelden, unter Einstellungen „GitHub-Zugang prüfen“ anklicken.
6. **Zwei-Faktor-Anmeldung** einrichten (siehe unten).

Der **GitHub-Token** ist freiwillig: Das Repository ist öffentlich, die Download-Seite liest es auch ohne. Ein Token (nur Lesen) hilft nur, wenn GitHub den Webspace wegen zu vieler Abfragen bremst.
Läuft ein eingetragener Token ab, lehnt GitHub die Abfragen ab: dann einen neuen eintragen oder in `daten/config.php` den Wert von `'github_token'` leeren (`''`).

Zeigt der Webspace bei `/einrichten` „nicht gefunden“, wertet er die mitgelieferte `.htaccess` nicht aus. Dann `/index.php/einrichten` bzw. `/index.php/verwaltung` verwenden
und als Adresse `https://lizenz.example.org/index.php` eintragen.

### Dateien per Git statt FTP (Plesk „Git“)

Repository einbinden (Zweig `main`), in einen Ordner außerhalb des Zielordners der Subdomain bereitstellen und den Zielordner auf `<dieser Ordner>/lizenzserver/public` stellen.
Der Ordner `lizenzserver/daten` ist nicht im Repository. Vor jeder Änderung an der Einbindung **sichern** und nach der ersten Bereitstellung prüfen, dass er noch da ist.
Beginnt das Repository mit neuer Geschichte, passt ein vorhandener Klon nicht mehr: `daten` sichern, Einbindung entfernen und neu anlegen.

## Download-Seite

Fertige VM (`praxisherz-vm.ova`, `praxisherz-vm-hyperv.zip`, Release „vm-abbild“) und Start-ISO (Release „start-iso“), beide nur aus `main` gebaut. Der Knopf leitet den Browser direkt zu GitHub weiter.

1. **Subdomain** `download.praxisherz.de` mit SSL-Zertifikat anlegen, **Zielordner** `lizenzserver/download`. Ein zweites Einrichten ist nicht nötig.
2. Die Adresse öffnen. Die Dateien erscheinen erst, wenn die Workflows „Fertige VM“ und „Start-ISO“ auf `main` gelaufen sind; „GitHub-Zugang prüfen“ zeigt, welche gefunden werden.

Ohne Subdomain ist die Seite unter `/download` erreichbar. Je Anschluss sind höchstens 10 Downloads in der Stunde möglich.

## Verwaltung

`https://lizenz.praxisherz.de/verwaltung`, Reiter:

- **Lizenzen:** früher ausgestellte Schlüssel: Datum setzen, sperren, Server lösen; bei Bedarf einen neuen ausstellen.
- **Freischaltungen:** Anfragen ansehen, zwei Merkhaken und eine Notiz setzen, **Freischalten** (die Praxis bekommt einen Code per E-Mail) oder **Ablehnen** (mit kurzer Begründung an die Praxis).
  Kommen viele falsche Anfragen: „Mehrere Anfragen löschen“, ohne E-Mail. Bei freigeschalteten Praxen: Code neu schicken, Zugang beenden, Angaben löschen.
  Freischalten geht nur mit Zwei-Faktor-Anmeldung und eingerichteten E-Mails. Hat die Praxis noch einen gültigen Lizenzschlüssel, bekommt sie die Dateien auch nach „Zugang beenden“ weiter.
- **Zuordnungsdatei:** Datei für „Zahlen aus T2med“ hochladen (.json, höchstens 256 KB, wird geprüft und gilt sofort), eine frühere wieder gelten lassen, zurückziehen. Jede Änderung verlangt das Passwort.
  Angaben, die nur zu einer Praxis passen (Ordner der Sicherungen, Leseprogramm, Uhrzeiten), lässt der vorgewählte Haken weg.
- **Regelpakete und Zusatzinhalte:** Regelpakete für die Auswertung (.json, je höchstens 512 KB, je Bundesland mit allem Gemeinsamen 8 MB), auch mehrere auf einmal (alle oder keine), oder **eine Sammeldatei** mit allem
  (`scripts/zusatz-buendeln <Ordner> <Ziel.json>`, höchstens 8 MB; was größer ist, teilt das Skript in mehrere, bitte nacheinander hochladen). Jede Praxis bekommt nur die Pakete ihres Bundeslands. Ein geändertes Regelpaket braucht eine höhere Fassung. Bitte vorher `php modules/auswertung/lib/regelstand.php` laufen lassen.
  „Nicht mehr verteilen“ entfernt in den Praxen nichts.
- **Forum:** ein- und ausschalten, als Herausgeber öffnen, Praxen und Personen, Texte, Export und Sicherung.
- **Einstellungen:** E-Mail, Zwei-Faktor-Anmeldung, GitHub-Zugang.
- **Protokoll:** Änderungen in der Verwaltung und wer welche Datei geholt hat. Bei Freischaltungen nur Nummern, nie Name, E-Mail oder Code.

### Freischaltungen einrichten

1. Im Kundenmenü des Webspace ein **eigenes Postfach** anlegen, z. B. `freischaltung@example.org`, und Postausgangsserver, Benutzername und Passwort notieren. SPF und DKIM für die Domain einschalten, wenn das Kundenmenü es anbietet.
2. Verwaltung → **Einstellungen → Zwei-Faktor-Anmeldung** einrichten, falls noch nicht geschehen.
3. **Einstellungen → E-Mail:** Ihre Adresse (dorthin gehen neue Anfragen), Absender und Postfach eintragen, Passwort der Verwaltung, **Speichern**.
4. **Test-E-Mail schicken** anklicken und nachsehen, ob sie ankommt (auch im Spam-Ordner).

Kann der Webspace kein SMTP, bleibt „Über den Webspace“ (`mail()`). Die Zugangsdaten stehen nur in `daten/config.php` und werden nie angezeigt.
Ein Zeitdienst ist nicht nötig: Die Löschfristen laufen mit, sobald sich irgendein Praxisserver meldet. Meldungen an Sie und Erinnerungen gehen heraus, sobald sich ein Praxisserver mit Freischaltung oder Anfrage meldet, je Aufruf eine.

### Zwei-Faktor-Anmeldung

Nach dem Passwort fragt die Anmeldung nach einem zweiten Schritt. Wege (einzeln oder beide):

- **Authenticator-App:** Einstellungen → Zwei-Faktor-Anmeldung → **Einrichten**, QR-Code scannen, Code und Passwort eintragen. „Neues Gerät einrichten“ ersetzt die App bei einem Handywechsel.
- **Code per SMS:** Konto bei seven.io (gleicher Anbieter wie die SMS-Verbindung in Praxisherz), unter „Zugang zu seven.io“ den API-Schlüssel eintragen, dann die Handynummer;
  sie gilt erst nach Eingabe des Bestätigungscodes. Bei der Anmeldung „Code per SMS schicken“. Höchstens 3 SMS je 10 Minuten und Anschluss, 10 je Stunde insgesamt; ein Code gilt 5 Minuten und 5 Versuche.
- **Wiederherstellungscodes:** Beim ersten Einschalten erscheinen einmalig zehn Codes (ABCD-EFGH). Ausdrucken oder im Passwortmanager speichern. Jeder ersetzt einmal den zweiten Schritt
  („Kein Zugriff auf App oder Handy?“); danach App bzw. Nummer neu einrichten. „Neue Codes erzeugen“ macht die alten ungültig. Gespeichert sind nur Prüfwerte.

Notweg ohne Codes: per FTP in `daten/config.php` die Zeilen `'totp' => '…'` und `'sms_nummer' => '…'` löschen.

## Forum für freigeschaltete Praxen (praxisherz.de/forum)

Nur Praxen, die der Herausgeber freigeschaltet hat, und ihre Mitarbeitenden kommen hinein: E-Mail-Adresse eintragen, Code aus der E-Mail, fertig. Ein Passwort gibt es nicht.
Endet oder ruht eine Freischaltung, ist der Zugang beim nächsten Klick weg; Beiträge bleiben stehen. Leitung einer Praxis ist die E-Mail-Adresse der Freischaltung.
Das Programm liegt in `lizenzserver/forum`, die Daten in `lizenzserver/daten/forum.sqlite`. In `httpdocs/forum` stehen nur zwei kleine Dateien. WordPress auf derselben Adresse bleibt unverändert.

Vorher: Freischaltungen, Zwei-Faktor-Anmeldung und E-Mail sind eingerichtet.

1. **Sichern:** Plesk → Websites & Domains → Backup-Manager → Sichern.
2. **Eine Entscheidung vorweg:** WordPress, Lizenzserver und Forum laufen im selben Abonnement mit denselben Rechten. Wer in WordPress einbricht (meist über ein Plugin), kann auch `daten/config.php` mit dem Signierschlüssel und `forum.sqlite` lesen.
   WordPress und Plugins deshalb aktuell halten und wenige Plugins nutzen. Sicherer ist ein eigenes Abonnement nur für Lizenzserver und Forum mit eigener Adresse, zum Beispiel `forum.praxisherz.de` (siehe unten, „eigene Subdomain“).
   **Gleiches Abonnement?** `praxisherz.de` und `lizenz.praxisherz.de` müssen unter Websites & Domains auf derselben Seite stehen. Sonst darf PHP den Ordner nicht lesen.
3. **Adresse frei?** In WordPress unter Seiten nachsehen, ob es schon eine Seite mit der Adresse „forum“ gibt. Falls ja, umbenennen.
4. **Programm aktualisieren:** Git → „Jetzt bereitstellen“ (oder `lizenzserver` per FTP hochladen, ohne den Ordner `daten`). Notieren, in welchem Ordner `lizenzserver` liegt.
5. **Startordner:** Datei-Manager → `httpdocs` → „+“ → Verzeichnis erstellen → `forum`. `index.php` und `.htaccess` aus `lizenzserver/forum-start` dorthin kopieren.
6. **Pfad prüfen:** In `httpdocs/forum/index.php` steht oben `/../../praxisherz/lizenzserver/…`. Heißt der Ordner anders, `praxisherz` in dieser Zeile ersetzen.
7. **PHP:** `praxisherz.de` → PHP-Einstellungen: Version 8.4, `open_basedir` auf der Vorgabe mit `{WEBSPACEROOT}` lassen, Erweiterungen `pdo_sqlite`, `curl`, `mbstring`, `sodium` an.
   Vorher prüfen, ob WordPress mit 8.4 läuft.
8. **Verwaltung → Forum:** Adresse `https://praxisherz.de/forum`, Impressum und Passwort eintragen, **Speichern**. Noch nicht einschalten.
9. **Texte** ansehen und alle eckigen Klammern ausfüllen.
10. **Einschalten**, `https://praxisherz.de/forum` öffnen: Die Anmeldung erscheint. `https://praxisherz.de/` muss aussehen wie vorher.
11. **Forum als Herausgeber öffnen** und ein erstes Thema unter Neuigkeiten schreiben.
12. Mit einer eigenen Testpraxis anmelden, antworten, am Handy ansehen.
13. Gibt es in WordPress einen Zwischenspeicher oder eine Firewall: `/forum/` dort ausnehmen.
14. `praxisherz.de` → Protokolle → Protokollrotation einschalten, kurze Aufbewahrung.

Zurück: im Reiter „Forum“ **Sofort ausschalten**. Ganz weg: Ordner `httpdocs/forum` löschen.
Eine eigene Subdomain geht auch: Zielordner `lizenzserver/forum-start` und in der Verwaltung die Adresse ohne Unterordner eintragen.

**Dateien in Beiträgen:** Vorgabe sind nur Vorlagen (JSON). Unter „Einstellungen“ im Reiter „Forum“ lassen sich auch Bilder und PDF erlauben oder alle Dateien abschalten. Höchstens 3 je Beitrag, je 2 MB, zusammen 4,5 MB, im ganzen Forum 150 MB.
Sie liegen in `daten/forum.sqlite`. PHP braucht dafür `upload_max_filesize` ab 2M, `post_max_size` ab 8M und `file_uploads` an (übliche Vorgaben), für Bilder die Erweiterung `gd`.

**Sicherung zurückspielen:** Forum ausschalten, `daten/forum.sqlite` ersetzen, `forum.sqlite-wal` und `forum.sqlite-shm` löschen, einschalten. Danach gelöschte Konten noch einmal entfernen.
**Löschfristen:** Aufgeräumt wird bei der Benutzung und beim Öffnen des Reiters „Forum“, auch wenn das Forum aus ist. Damit die Fristen immer laufen, empfohlen: Plesk → Geplante Aufgaben → PHP-Skript `lizenzserver/forum/start.php`, einmal täglich.
**Einsprung aus Praxisherz:** „Forum öffnen“ in Praxisherz meldet die Person ohne Code an, nachdem sie sich dort einmal mit E-Mail und Code angemeldet hat. Der Praxisserver fragt dafür über `/v1/freischaltung` eine Marke an, die 60 Sekunden gilt (docs/LIZENZ.md). Dafür ist nichts einzurichten; ist das Forum aus, sagt Praxisherz das.
**Mitglieder ohne Zugang:** Wer entfernt wurde, bekommt per E-Mail eine Kennung. Damit finden Sie unter „Praxen und Personen“ → „Ehemaliges Mitglied“ die Beiträge zum Herunterladen oder Löschen.

## Wichtig

- `daten/config.php` enthält den **geheimen Signierschlüssel**, die Zugänge für E-Mail und SMS und gegebenenfalls den GitHub-Token. Nie weitergeben, nie ins Repository.
  **Sichern** (zusammen mit `daten/lizenzen.sqlite`): Geht der Signierschlüssel verloren, nehmen die Praxisserver Dateien erst nach einem Update mit dem neuen öffentlichen Schlüssel wieder an.
- **Gespeichert je Freischaltung:** Praxis, Anschrift, Name, Aufgabe, E-Mail, freiwillig die Internetseite, Ihre Notiz. Von selbst gelöscht werden abgelehnte und beendete nach 90 Tagen, nie benutzte Codes
  30 Tage nach ihrem Ablauf, nie bearbeitete Anfragen nach 180 Tagen. Wie oft Praxen ihre Angaben neu bestätigen, steht unter „Freischaltungen → Erneute Bestätigung“ (Vorgabe alle 3 Jahre, auch „nie“). Bleibt eine fällige Bestätigung aus, ruht die Freischaltung und endet nach einem weiteren Jahr von selbst.
  Auf Wunsch sofort: „Angaben löschen“. Die Praxis kann es auch selbst in Praxisherz.
- **Gespeichert je Lizenzschlüssel:** Praxisname, Notiz, Server-Kennung (Zufallswert), letzte Prüfung, Version der Basis. Vom Schlüssel selbst nur ein Prüfwert. Ein Schlüssel gilt für **einen** Server.
- Keine Patientendaten. Der Webspace protokolliert wie üblich die IP-Adressen.
- Datenbanken früherer Fassungen laufen weiter; nicht mehr benutzte Tabellen bleiben darin liegen.
- Umzug auf eine andere Adresse: Lizenzserver dort zusätzlich einrichten (Ordner `daten` mitnehmen), neue Adresse in `installer/lizenz/server.json` ergänzen, die alte erst abschalten, wenn alle Praxisserver das Update haben.

## Tests

```bash
for t in lizenzserver download zuordnung freischaltung regelpakete verwaltung forum forum-schutz forum-dateien forum-verwaltung; do php lizenzserver/tests/$t.php; done
python3 tests/browser/test_forum.py     # Forum im Browser
python3 tests/core/test_lizenz.py       # mit dem Prüfdienst der Basis
```
