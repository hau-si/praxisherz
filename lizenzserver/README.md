# Praxisherz-Lizenzserver

Kleines PHP-Programm für einen Webspace (PHP ab 8.1 mit `sodium`, `pdo_sqlite`, `curl`, `mbstring`). Es

- stellt **Lizenzschlüssel** aus (Demo mit Ablaufdatum oder Vollschlüssel) und sperrt sie,
- beantwortet die **monatliche Lizenzprüfung** der Praxisserver (Antwort signiert, nicht fälschbar),
- reicht **Updates** aus dem privaten GitHub-Repository nur an Server mit gültigem Schlüssel weiter.

Wie die Praxisserver damit umgehen (Frist 21 Tage, Sperre, Telefon und Dokumente (mit Fax) laufen weiter): `docs/LIZENZ.md`.

## Einrichten (einmalig)

1. **Subdomain anlegen**, z. B. `lizenz.example.org`, mit SSL-Zertifikat (Let's Encrypt) und „immer HTTPS“.
2. **Ordner `lizenzserver` hochladen** (SFTP), z. B. nach `~/lizenzserver`.
3. **Zielordner der Subdomain** auf `lizenzserver/public` stellen. Nur dieser Ordner darf aus dem Internet erreichbar sein.
   (Geht das nicht: Die Ordner `src`, `daten`, `tests` und der Hauptordner sperren sich per `.htaccess` selbst.)
4. **GitHub-Zugang anlegen** (damit der Lizenzserver die Updates aus dem privaten Repository holen kann):
   GitHub → Profilbild → **Settings** → **Developer settings** → **Personal access tokens** → **Fine-grained tokens** →
   **Generate new token**. „Repository access“: **Only select repositories** → das Repository wählen. „Permissions“ →
   „Repository permissions“ → **Contents: Read-only**. Token kopieren (wird nur einmal gezeigt). Läuft er ab, wie in Schritt 5 beschrieben neu eintragen.
5. **Einrichten – ohne SSH (im Browser):**
   1. Auf dem eigenen PC eine Textdatei `einrichtung.txt` anlegen. Inhalt: ein selbst gewählter Einrichtungscode, mindestens 12 Zeichen
      (z. B. drei Wörter und eine Zahl). Sonst nichts.
   2. Die Datei per FTP in den Ordner `lizenzserver/daten` hochladen.
   3. `https://lizenz.example.org/einrichten` öffnen. Einrichtungscode, Passwort für die Verwaltung (mindestens 12 Zeichen, zweimal),
      Repository, GitHub-Token und Adresse eintragen, **Einrichten** anklicken.
   4. Die Seite zeigt den **öffentlichen Schlüssel** (beginnt mit `-----BEGIN PUBLIC KEY-----`). Dieser Text ist nicht geheim; er kommt als
      Datei nach `installer/lizenz/keys/` ins Repository. Er steht später auch in der Verwaltung unter „Verbindung“.

   Die Datei `einrichtung.txt` wird danach von selbst gelöscht; ohne sie gibt es die Seite `/einrichten` nicht.
   Passwort oder Token später ändern: Datei mit neuem Code erneut hochladen, Seite erneut öffnen, nur die zu ändernden Felder ausfüllen.

   **Mit SSH** geht es stattdessen so: im Ordner `lizenzserver` `php einrichten.php` ausführen (fragt dasselbe ab);
   `php einrichten.php --schluessel` zeigt den öffentlichen Schlüssel erneut.
6. **Prüfen:** `https://lizenz.example.org/verwaltung` öffnen, anmelden, „GitHub-Zugang prüfen“ anklicken.

Zeigt der Webspace bei `/einrichten` oder `/verwaltung` „nicht gefunden“, wertet er die mitgelieferte `.htaccess` nicht aus. Dann
`/index.php/einrichten` bzw. `/index.php/verwaltung` verwenden und als Adresse `https://lizenz.example.org/index.php` eintragen.

### Dateien per Git statt FTP (Plesk „Git“)

Repository als entferntes Repository einbinden (Zweig `beta`), Bereitstellung in einen Ordner außerhalb des Zielordners der Subdomain, und den
Zielordner der Subdomain auf `<dieser Ordner>/lizenzserver/public` stellen. Der Ordner `lizenzserver/daten` (Einstellungen, Lizenzen, Cache) ist nicht
im Repository; nach der ersten Bereitstellung prüfen, dass er eine weitere Bereitstellung übersteht, und ihn regelmäßig sichern.
Sobald das Repository privat ist, braucht auch dieser Abruf einen Zugang (Deploy-Schlüssel oder Token).

## Download-Seite (download.praxisherz.de)

Dieselben Dateien liefern auch die öffentliche Download-Seite aus (ohne Lizenzschlüssel; Anleitung je VM-Programm, Prüfsummen): die **fertige VM**
(`praxisherz-vm.ova`, `praxisherz-vm-hyperv.zip`, Release „vm-abbild“) und die **Start-ISO** (Release „start-iso“). Beide werden nur aus `main` gebaut.
Der Knopf leitet den Browser direkt zu GitHub weiter: Der Lizenzserver fragt mit seinem GitHub-Zugang nach der Datei und gibt die kurzlebige, signierte
Adresse weiter (wenige Minuten gültig). Das geht bei öffentlichem wie privatem Repository; der Token verlässt den Server nicht, im Webspace wird nichts aufgehoben.

1. Im Webspace eine **Subdomain** `download.praxisherz.de` anlegen, mit SSL-Zertifikat (Let's Encrypt) und „immer HTTPS“.
2. Als **Zielordner** (Dokumentstammverzeichnis) den Ordner `lizenzserver/download` angeben – neben `lizenzserver/public` des Lizenzservers, z. B. `praxisherz/lizenzserver/download`.
   Kein zweites Einrichten nötig: Er nutzt dieselben Einstellungen. (Mit `public` als Zielordner erschiene die Verwaltung, weil manche Webspaces den Namen der Subdomain nicht weitergeben.)
3. `https://download.praxisherz.de` öffnen.
   Welche Dateien gefunden werden, zeigt auch die Verwaltung unter „Verbindung“ → Zugang prüfen („zum Herunterladen: …“).
   Die Dateien erscheinen erst, wenn die Workflows „Fertige VM“ und „Start-ISO“ auf `main` gelaufen sind.

Ohne Subdomain ist die Seite unter `https://lizenz.praxisherz.de/download` erreichbar. Je Adresse sind höchstens 10 Downloads in der Stunde möglich.

## Verwaltung (Adminpanel)

`https://lizenz.praxisherz.de/verwaltung` – Reiter:

- **Lizenzen:** Schlüssel ausstellen, Datum setzen, sperren, Server lösen; je Lizenz einen **Tarif** zuteilen (z. B. Sonderpreis).
- **Tarife:** Grundpreis (mit der ersten Arztstelle), Preis je weiterer Stelle, Nachlass im Jahresabo. Neue Abos bekommen den Standardtarif.
  Ein Preis wird nie nachträglich geändert: „Neue Fassung“ gilt für neue Abos, bestehende stellen Sie mit „Abos auf neue Fassung umstellen“ um (Stripe rechnet anteilig).
- **Empfehlungen und Partner:** Übersicht „Praxis wirbt Praxis“; Vertriebspartner mit Code, Link `…/download?ref=<CODE>` und Provision, Abrechnung je Monat.
- **Zahlungen:** bezahlte Rechnungen und Monatssummen (netto). Für die Buchhaltung zählen die Belege bei Stripe.
- **Zuordnungsdatei:** Datei für „Zahlen aus T2med“ hochladen (.json, höchstens 256 KB, wird geprüft und gilt danach sofort), ansehen, welche gilt, eine frühere wieder gelten lassen, zurückziehen.
  Angaben, die nur zu einer Praxis passen (Ordner der Sicherungen, Leseprogramm, Uhrzeiten), lässt der vorgewählte Haken weg. Jede Änderung verlangt das Passwort. Sie liegt nur in `daten/lizenzen.sqlite`; abholen können sie Praxen mit gültiger Lizenz (`docs/LIZENZ.md`).
- **Einstellungen:** Bezahlung (aus, Testmodus ohne Zahlungsdienst, Stripe), Stripe-Schlüssel, Zwei-Faktor-Anmeldung, GitHub-Zugang.
- **Protokoll:** Änderungen in der Verwaltung, Meldungen von Stripe und welche Lizenz die Zuordnungsdatei geholt hat.

### Stripe (vorerst nur Testmodus)

1. Bei **stripe.com** anmelden, oben rechts **Testmodus** einschalten.
2. **Entwickler → API-Schlüssel** → beim Geheimschlüssel „Testschlüssel anzeigen“, kopieren (`sk_test_…`).
3. Verwaltung → **Einstellungen** → Stripe: Schlüssel und Umsatzsteuer eintragen, Passwort, **Speichern**.
4. **Bei Stripe einrichten** anklicken. Das legt Produkt, Preise, Kundenportal und die Meldungen an `…/zahlung/stripe` an.
5. Oben unter **Bezahlung** „Stripe“ wählen, Passwort, Speichern.
6. Ausprobieren: In Praxisherz unter Einrichtung → Updates → Lizenz ein Abo abschließen, auf der Bezahlseite die Testkarte `4242 4242 4242 4242`
   (beliebiges künftiges Datum, beliebige Prüfnummer) verwenden, danach „Jetzt prüfen“. Die Lizenz ist verlängert; Verwaltung → Zahlungen und Protokoll zeigen es.

Echte Schlüssel (`sk_live_…`) nimmt diese Fassung nicht an. Vorher nötig: Firma, Geschäftskonto, AGB/Widerruf, Impressum, Rechnungsangaben bei Stripe.

### Zwei-Faktor-Anmeldung

Nach dem Passwort fragt die Anmeldung nach einem zweiten Schritt. Wege (einzeln oder beide):

- **Authenticator-App:** Einstellungen → Zwei-Faktor-Anmeldung → **Einrichten**, QR-Code scannen, Code und Passwort eintragen. „Neues Gerät einrichten“ ersetzt die App bei einem Handywechsel.
- **Code per SMS:** Konto bei seven.io (gleicher Anbieter wie die SMS-Verbindung in Praxisherz), unter „Zugang zu seven.io“ den API-Schlüssel eintragen, dann die Handynummer;
  sie gilt erst nach Eingabe des Bestätigungscodes. Bei der Anmeldung „Code per SMS schicken“. Höchstens 3 SMS je 10 Minuten und Anschluss, 10 je Stunde insgesamt; ein Code gilt 5 Minuten und 5 Versuche.
- **Wiederherstellungscodes:** Beim ersten Einschalten erscheinen einmalig zehn Codes (ABCD-EFGH). Ausdrucken oder im Passwortmanager speichern. Jeder ersetzt einmal den zweiten Schritt
  („Kein Zugriff auf App oder Handy?“); danach App bzw. Nummer neu einrichten. „Neue Codes erzeugen“ macht die alten ungültig. Gespeichert sind nur Prüfwerte.

Notweg ohne Codes: per FTP in `daten/config.php` die Zeilen `'totp' => '…'` und `'sms_nummer' => '…'` löschen.

## Wichtig

- `daten/config.php` enthält den **geheimen Signierschlüssel**, den GitHub-Token, den Stripe-Schlüssel und das Webhook-Geheimnis. Nie weitergeben, nie ins Repository.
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
php lizenzserver/tests/download.php
php lizenzserver/tests/stripe.php       # Tarife, Partner, Stripe (nachgestellt: tests/stripe-nachbau.php)
php lizenzserver/tests/verwaltung.php   # Adminpanel über den echten Eingang
```

Von Ende zu Ende mit dem Prüfdienst der Basis: `tests/core/test_lizenz.py`.
