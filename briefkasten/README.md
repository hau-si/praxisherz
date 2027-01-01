# Praxisherz-Briefkasten für Fragebögen

Kleines PHP-Programm für eine eigene Subdomain der Praxis (PHP ab 8.1 mit `pdo_sqlite` und `mbstring`, kein WordPress). Hier öffnen Patientinnen und Patienten
den Link aus dem Modul **Fragebogen**. Der Briefkasten kennt keine Namen und keine Geburtsdaten; die Antworten liegen hier nur verschlüsselt, bis der
Praxisserver sie abholt (jede Minute), danach werden sie gelöscht.

## So schützt der Briefkasten die Daten

1. **Einladung:** Der Praxisserver legt für jede Einladung ab: eine zufällige Kennung, den Ablauf und den Fragebogen als Geheimtext
   mit einem öffentlichen Schlüssel nur für diese Einladung (bei SMS-Schutz zusätzlich einen Prüfwert des Codes). Namen, Geburtsdatum oder Patientennummer
   kommen nicht hierher. Der Praxisserver verbindet sich dafür selbst (ausgehend, HMAC-unterschrieben); er ist aus dem Internet nicht erreichbar.
2. **Link:** Hinter dem „#“ im Link steht der Schlüssel, mit dem der Browser den Fragebogen öffnet. Dieser Teil des Links erreicht nie einen Server.
   Kennt die Praxis das Geburtsdatum, braucht es zum Öffnen zusätzlich dieses Datum; vorher steht auf der Seite nur „Fragebogen Ihrer Praxis“.
3. **Ausfüllen:** Der Browser des Patienten verschlüsselt die Antworten, bevor sie den Briefkasten erreichen (seit Briefkasten beta.11 hybrid und
   nachquantensicher: X25519 und ML-KEM-768 zugleich, je mit einem Schlüssel nur für diese Sendung, HKDF-SHA-256, AES-256-GCM; ältere Einladungen
   ECDH P-256). `pq.js` enthält dafür @noble/post-quantum und @noble/curves (MIT, `pq.LICENSE.txt`). Das eingetippte Geburtsdatum geht verschlüsselt mit und wird erst auf dem
   Praxisserver geprüft. Keine Cookies, kein Speicher im Browser, keine fremden Dienste; gegen massenhaftes Absenden eine kleine Rechenaufgabe im Browser.
4. **Abholen:** Der Praxisserver fragt jede Minute nach, holt den Geheimtext ab, entschlüsselt ihn und quittiert. Danach löscht der Briefkasten
   die Antwort. Einladungen enden mit ihrem Ablauf, nicht abgeholte Antworten und Bewertungen nach 30 Tagen, auch wenn der Praxisserver sich nicht mehr meldet. Nach 14 Tagen ohne Abgleich nehmen feste Links und die Bewertung nichts Neues mehr an. Protokolliert werden nur Fehler, ohne Inhalt.

**Dokumente:** Lädt der Patient Fotos oder PDF hoch, verschlüsselt sie sein Browser mit einem Schlüssel, der nur in der verschlüsselten Antwort steht (AES-256-GCM, Teile von höchstens 768 KB). Der Briefkasten kennt nur eine zufällige Kennung, Zahl und ungefähre Größe der Teile,
nicht Art oder Bezeichnung. Sie liegen in `daten/…-dateien`, angenommen nur vor dem Absenden und mit dem Ticket der geöffneten Seite (höchstens 80 Dateien und 48 MB je Einladung, 1 GB insgesamt). Heraus kommen sie nur an den Praxisserver (`POST /v1/datei`, HMAC).
Gelöscht wird nach dem Abholen, ohne Absenden nach einem Tag, sonst nach 30 Tagen. Der Webspace muss Anfragen bis 1 MB annehmen (üblich).

**Hinweis bei Warnzeichen:** Trägt eine Frage `stopp` (Modul Fragebogen, Editor: Antworten mit „Patient und Praxis warnen“), erscheint beim Antippen einer solchen Antwort sofort ein roter Kasten mit dem Rat, jetzt die 112 bzw. noch heute die
Praxis (sonst 116117) anzurufen, am Handy mit Knopf zum Wählen, am Tablet der Praxis mit der Bitte, sich an der Anmeldung zu melden. Das rechnet nur der Browser; gemeldet wird dabei nichts.
Antworten, die nur die Praxis warnen sollen, erfährt der Briefkasten nicht.

**Datenschutz und Impressum:** Unten auf jeder Seite stehen Links zur Datenschutzerklärung und zum Impressum der Praxis. Die Adressen trägt die Praxis
im Modul Fragebogen ein (Einstellungen → Briefkasten → Datenschutz und Impressum), sie kommen mit dem Abgleich (`rechtliches`). Am Tablet der Praxis
stehen dort keine Links, sondern „Hinweise zum Datenschutz erhalten Sie an der Anmeldung.“ Die Prüfung auf Veränderung lässt Links nur in genau
dieser Fußzeile mit genau diesen Adressen zu.

Der Praxisserver prüft die ausgelieferten Dateien in zufälligen Abständen auf Veränderung (Fragebogen → Einstellungen → Briefkasten, `scripts/briefkasten-soll.py` erzeugt die Soll-Prüfsummen; bei jeder Änderung an `briefkasten/public` neu ausführen). Ab 0.1.0-beta.22 vergleicht er auch den Text der Seiten und die Sicherheitsregel Zeichen für Zeichen.

**Restrisiko:** Wer den Webspace übernimmt, kann die Seite so verändern, dass künftige Eingaben abfließen. Die Prüfung ist nur ein Frühwarnsystem: Wer sie kennt, kann ihr die echten und nur
Patienten veränderte Dateien zeigen. Entscheidend ist deshalb, dass niemand auf den Webspace kommt:

- Eigene Subdomain ohne WordPress und ohne andere Programme, **am sichersten in einem eigenen Abonnement (eigener Systembenutzer)**. Im selben Abonnement laufen meist alle Seiten unter demselben
  Benutzer: Eine gehackte Homepage könnte dann die Dateien des Briefkastens lesen und ändern. Fragen Sie im Zweifel Ihren Anbieter.
- Zwei-Faktor-Anmeldung beim Webspace-Anbieter und bei GitHub, Bereitstellung nur von Hand auslösen.
- Ein Gäste-WLAN der Praxis, am besten mit eigener Internetadresse: Der Briefkasten bremst Fehlversuche je Anschluss.

## Wenn die Prüfung eine Veränderung meldet

Haben Sie den Briefkasten gerade selbst aktualisiert, genügt „Auf Veränderung prüfen“ und danach „Geprüft, Hinweis beenden“. Sonst:

1. Webspace neu aufsetzen, Passwörter dort ändern. Am sichersten eine **neue Subdomain** nehmen.
2. Briefkasten neu einrichten (neuer Verbindungsschlüssel) und in Praxisherz eintragen.
3. Offene Einladungen zurückziehen und neu schicken.
4. Auf jedem Tablet die Websitedaten im Browser löschen und das Tablet neu koppeln. Eine veränderte Seite kann im Browser etwas hinterlassen, das nach dem Aufräumen weiterläuft. Der Briefkasten räumt
   so etwas beim nächsten Aufruf selbst weg, wenn der Webspace die `.htaccess` auswertet; verlassen Sie sich nicht allein darauf (in Chromium geprüft, nicht mit Safari).

## Einrichten (einmalig)

1. **Subdomain anlegen**, z. B. `fragebogen.example.org`, mit SSL-Zertifikat (Let's Encrypt) und „immer HTTPS“.
2. **Dateien bringen:** den Ordner `briefkasten` aus dem Repository per Git (Plesk „Git“, wie beim Lizenzserver) oder FTP auf den Webspace legen.
3. **Zielordner (Dokumentstamm) der Subdomain** auf `briefkasten/public` stellen. Nur dieser Ordner darf aus dem Internet erreichbar sein
   (`src`, `daten` und `tests` sperren sich zusätzlich per `.htaccess`; die Datenbank hat einen Namen, den niemand erraten kann).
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
  Ab 0.1.0-beta.32 gilt der Code aus dem QR-Code nur einmal und 60 Minuten: Das Tablet erzeugt beim Koppeln seinen eigenen Schlüssel und tauscht den Code dagegen
  (`POST /t/<Kennung>/koppeln`). Der Briefkasten kennt weder Code noch Schlüssel, nur Prüfwerte. Schon gekoppelte Tablets laufen unverändert weiter.
- `/b` – anonyme Praxisbewertung (Link, QR-Code und Aushang unter Fragebogen → Bewertung).

Auch hier kennt der Briefkasten keine Namen und keine Geburtsdaten; Bewertungen liegen nur verschlüsselt und nur mit dem Tag hier, bis der Praxisserver sie abholt.

## Aktualisieren

Wie beim Lizenzserver: in Plesk unter „Git“ **Pull** und **Deploy** (Zweig `main`, für Vorabversionen `beta`). Die Fassung steht unten auf der Startseite der Subdomain.
Der Ordner `briefkasten/daten` (Einstellungen und Datenbank) ist nicht im Repository und muss eine Bereitstellung überstehen.

## Tests

```bash
php briefkasten/tests/briefkasten.php
php modules/fragebogen/tests/fragebogen.php
```
