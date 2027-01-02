# Praxisherz – Architektur

Grundsätze, Aufbau und Sicherheitskonzept. Was jedes Modul kann, steht in seinem README; was sich geändert hat, in den Release-Notizen.

## Ziel

Eine Praxis-Appliance für Arztpraxen aller Fachrichtungen, die mit T2med arbeiten: **eine Basis**, die einmal installiert wird, und **Module**,
die einzeln dazukommen. Alles wird im Webinterface verwaltet; Firewall, Benutzer, Updates und Sicherung gibt es nur
einmal, in der Basis.

Module: Kasse, Terminzettel, Signatur, Fragebogen, Sono, Telefon (mit Telefonanlage), Dokumente (mit Fax), QM, Aufgaben, Personal, Homepage,
Kalender und Auswertung.

Telefon und Fax beruhen zum Teil auf MIT-lizenziertem Code von Dr. Thomas Kienzle (`THIRD_PARTY_NOTICES.md`, `modules/telefon/kienzlefon/HERKUNFT.md`), das Modul Doku auf Ideen daraus (`modules/doku/HERKUNFT.md`).
Sie werden hier eigenständig weiterentwickelt; die Lizenzhinweise der übernommenen Teile bleiben bestehen.

## Plattform

- **Ubuntu Server 26.04 LTS** (aktuelles Abbild, derzeit 26.04.1) als einzige unterstützte Basis,
  Sicherheitsupdates bis Mai 2031. Debian 13 wäre technisch gleichwertig; wegen der vorhandenen Installationen bleibt es bei Ubuntu.
- VM auf dem Praxisserver: mindestens 2 Kerne, 4 GB RAM, 30 GB Speicher; empfohlen 4 Kerne, 8 GB, 200 GB. Mit Telefon-Transkription mehr RAM einplanen.
- Bekannte Eigenheiten von 26.04, die der Installer bzw. die Modul-Haken einmal lösen:
  - AppArmor sperrt `gs` und `qpdf` außerhalb erwarteter Pfade: lokale Regeln unter `/etc/apparmor.d/local/` je Datenordner.
  - sudo-rs statt sudo: in sudoers keine Platzhalter in Befehlsargumenten verwenden.
  - Python 3.14: jedes Python-Modul bekommt eine eigene virtuelle Umgebung mit festen Versionen (z. B. Obergrenze für `av`).
- Installation: Standard-ISO mit einer `autoinstall`-Datei (Vorlage `installer/autoinstall.yaml`) oder die kleine Start-ISO
  aus `iso/` (verkleinerte Ubuntu-ISO, lädt Ubuntu beim Start; die Basis bringt sie mit) oder die fertige VM (`vm/`).

## Aufbau

```
praxisherz/
  core/                 Basis: Webinterface, Benutzer, Firewall, Updates, Backup, Netzwerkspeicher, Zertifikate
  modules/
    kasse/              Kasse (Kartenzahlung, Rechnungseingang, Rechnungsversand)
    terminzettel/       Terminzettel für den Bondrucker
    signatur/           Unterschriften am signotec-Pad
    fragebogen/         Fragebögen am Handy des Patienten (über den Briefkasten), Scores, Tablet, Praxisbewertung
    sono/               Ultraschall: DICOM-Warteliste, Bilder, Befund aus Bausteinen
    doku/               Gespräch aufnehmen, in Text umwandeln, Entwurf für die Akte
    telefon/            Telefonanlage (Asterisk, Sprachmenü aus Kienzlefon), Anliegen, SMS
    dokumente/          Posteingang (Scan, Fax, Hochladen) und Fax senden über die Leitung des Moduls Telefon
    qm/                 Qualitätsmanagement
    tasks/              Aufgabenlisten je Arbeitsplatz und Zuständigkeit, Team-Tafel, Gerätebuch, Bestellung, Vorrat
    personal/           Personalakte, Vertrag und Gehalt nach Tarif, Fortbildungen, Gespräche, Fristen, Zeiterfassung, Urlaub, Stundenkonto, Dienstplan, Verbandbuch
    homepage/           Mitteilungen auf die WordPress-Homepage (mit Plugin „Praxisherz-Hinweise“), Online-Anfrage
    kalender/           Termine der Praxis: Terminarten mit eigenen Zeiten und eigener Dauer, vergeben, verlegen, absagen, SMS
    auswertung/         Abrechnung aus T2med je Quartal vergleichen, Hinweise je Patient
    beispiel/           Vorlage für neue Module
  briefkasten/          Briefkasten für Fragebögen (PHP, eigene Subdomain der Praxis, kein Teil des Praxisservers)
  lizenzserver/         Freischaltung, Zuordnungsdatei, Zusatzinhalte, Forum und Download-Seite (Webspace des Herausgebers)
  installer/            Erstinstallation, autoinstall-Vorlage
  iso/, vm/             Start-ISO und fertige VM
  docs/
```

Ein Repository mit Ordnern (kein Branch je Projekt). Branches nur für stabil/beta. Jedes Modul hat eine eigene Version,
die Basis eine API-Version, gegen die Module geprüft werden.

### Die Basis

| Bereich | Aufgabe |
|---|---|
| Webinterface und Anmeldung | eine Anmeldung für alle Module, Menü aus den installierten Modulen |
| Benutzer, Gruppen, Rechte | Gruppen mit Rechten je Modul, Abweichungen je Person; die Rechte kommen aus den Modulen |
| Admin-Zugang | Passkey oder Passwort, mit Code aus einer Authenticator-App (TOTP, RFC 6238; dringend empfohlen, als Pflicht einstellbar), Wiederherstellungscodes |
| Arbeitsplätze (PCs) | CA-Zertifikat zum Herunterladen; ein Paket je PC aus der Basis (Einrichtung → Arbeitsplätze) richtet den Praxisherz-Agent ein: Starter für alle Module, Zertifikat, virtuelle Drucker; von Hand als Notweg |
| Firewall und Netzwerk | nftables, nur Praxisnetz/VPN; Ports kommen aus den Modulen |
| Zertifikat und Zugang | lokale Zertifizierungsstelle auf dem Server (siehe unten), ein Zugang über Port 443 (nginx) mit Pfaden je Modul |
| Einrichtungs-Überblick | eigener Überblick der Basis, darunter die Überblicke der Module |
| Updates | je Modul, Kanal stabil/beta, Sicherung vor dem Update, Rücksprung |
| Module | installieren, aktualisieren, entfernen über Einrichtung → Module (root-Dienst `praxisherz-module`, Basis 0.16.0) |
| Netzwerkspeicher | gemeinsamer Dienst für SMB-Ziele |
| Backup | verschlüsselte Sicherung aller Module auf den Netzwerkspeicher; Export aller Einstellungen als passwortverschlüsselte Datei |
| CUPS, Samba, Protokolle | gemeinsame Dienste; Basis installiert und verwaltet Drucker, Module drucken darauf und melden eigene virtuelle Drucker an |

### Modul-Beschreibung (`module.toml`)

Jedes Modul bringt eine Datei mit, die die Basis liest. Beispiel:

```toml
[module]
id = "kasse"
name = "Kartenzahlung und Rechnungen"
version = "2.0.0"
core_api = "1"

[system]
packages = ["php-fpm", "php-sqlite3", "qpdf", "poppler-utils"]
services = ["praxisherz-kasse-worker.service"]
user = "ph-kasse"                 # eigener Systembenutzer
data = "/var/lib/praxisherz/kasse"   # eigener Datenordner, 0700

[web]
path = "/kasse"
upstream = "unix:/run/praxisherz/kasse/web.sock"
protocol = "fastcgi"                # PHP-Modul über php-fpm
entry = "public/index.php"

# [[firewall]]: Ports, die das Modul selbst anbietet (Beispiel Kienzlefon: port = 8766, proto = "tcp").
# Die Drucker unten erreichen die Arbeitsplätze über Samba/CUPS der Basis, ohne eigenen Eintrag.

[[rights]]
id = "paid"
label = "Kasse: T2med-Rechnungen in den Vorgängen abhaken"

[backup]
paths = ["/var/lib/praxisherz/kasse"]
snapshot = "bin/backup-snapshot"  # erzeugt eine konsistente Kopie der Datenbank

[[printers]]
name = "vKasse"
label = "T2med-Rechnung an SumUp-Terminal"
ppd = "printer/kasse-rechnung.ppd"
backend = "printer/praxisherz-kasse-backend"
share = ["samba", "ipp"]

[[connections]]                   # zentrale Verbindung der Basis, die das Modul nutzt
id = "t2med"
purpose = "Akteneintrag nach erfolgreicher Zahlung"

[setup]
overview = "bin/setup-overview"   # Einrichtungs-Überblick des Moduls als JSON

[hooks]
install = "bin/install"
update = "bin/update"
remove = "bin/remove"
busy = "bin/busy"                 # „gerade beschäftigt“ (z. B. laufende Kartenzahlung): kein Update
health = "bin/health"             # Prüfung nach dem Start
apparmor = ["gs", "qpdf"]         # Programme, die Zugriff auf den Datenordner brauchen
```

Das vollständige Format mit allen Prüfregeln steht in `docs/MODULE-TOML.md`.
Gelesen wird `module.toml` nur vom Prüfprogramm der Basis; das Webinterface liest dessen geprüfte Ausgabe.

## Zugänge zu anderen Diensten

Regel (entschieden am 22.11.2026): **Was mehrere Module brauchen oder zur Praxis als Ganzes gehört, verwaltet die
Basis zentral. Ein Zugang, den nur ein Modul nutzt, bleibt im Modul.**

| Zugang | Wer braucht ihn | Wo |
|---|---|---|
| T2med (FHIR: Server-Adresse, erlaubte Start-Adressen, API-Schlüssel, T2med-Zertifikat) | Kasse, Signatur, Fragebogen, Sono, Telefon, Dokumente, Auswertung | zentral |
| E-Mail (senden und empfangen) | Belege, Meldungen der Basis, Module; Abruf durch Dokumente | zentral, je Adresse ein Zugang |
| KIM (Clientmodul) | Abruf und Versand durch Dokumente | zentral |
| SMS-Anbieter | Anmeldecodes der Basis; Module über den Nachrichten-Ausgang der Basis | zentral |
| KI-Anbieter (eigener Server oder extern) | Telefon, Dokumente, Fragebogen, Signatur, Homepage, Kalender | zentral; Module geben Aufträge ab und sehen den Schlüssel nie |
| Übersetzung (DeepL oder lokal auf dem Server) | Fragebogen (beides), Signatur (DeepL) | zentral |
| Google-Unternehmensprofil | Öffnungszeiten der Basis, Beiträge aus Homepage | zentral |
| Netzwerkspeicher | Kasse, Sono, Dokumente, Sicherung der Basis | zentral |
| Letterxpress | Kasse | zentral |
| SumUp-API | Kasse | im Modul |
| Google (Sprachausgabe) | Telefon | im Modul |

- Die Basis hat eine Seite „Verbindungen“: eintragen, Verbindung testen. Passwörter sind nur für root und die Module lesbar, die sie
  brauchen, und werden nach dem Speichern nie mehr angezeigt.
- Ein Modul meldet in `module.toml` an, welche zentrale Verbindung es nutzt (`[[connections]]`, mit Zweck).
  Nur diese Module bekommen die Zugangsdaten, lesbar nur für ihren Systembenutzer.
- Modul-eigene Zugänge speichert das Modul mit demselben Verschlüsselungsverfahren der Basis, aber mit eigenem
  Schlüssel: Die Basis und Admins anderer Module können sie nicht lesen.
- Die Zugangstoken je Patientenaufruf liefert T2med weiter beim Start des Moduls mit.
- **T2med-API freischalten:** Alles über FHIR (Aufruf aus der Akte, Device Flow, Lesen der Akte) ist ab Werk gesperrt, bis T2med es für Praxisherz freigegeben hat.
  Ein Admin gibt dann unter Einrichtung → T2med den Code des Herausgebers ein. Geprüft und gespeichert wird im root-Dienst (`core/lib/praxisherz/t2med_api.py`); im Quelltext
  steht nur ein Prüfwert (scrypt mit Salz). Gesperrt heißt: Module bekommen weder API-Schlüssel noch Zugangstoken, die Basis fragt T2med nichts über FHIR, `praxisherz://` öffnet
  kein Modul. GDT und das Lesen der Datensicherung bleiben. Die Sperre verhindert die versehentliche oder zu frühe Nutzung; wer den offenen Quelltext selbst ändert, kann sie entfernen.
- **Akte probelesen** (Einrichtung → T2med, nur Admin, nur Testpatient): Ein eigener root-Dienst liest die Akte einmal über die Anmeldung der
  Praxis. Auftrag und Ergebnis liegen nur im Arbeitsspeicher (`/run/praxisherz/probelesen`, nur für `ph-core`), nie in Datenbank, Sicherung oder
  Protokoll; das Ergebnis wird beim ersten Anzeigen gelöscht, sonst nach spätestens 10 Minuten. Module können die Akte nicht lesen.
- **Suche im KIM-Verzeichnis** (Einrichtung → Verbindungen → KIM → „Konnektor“, ab Werk aus): Ein eigener root-Dienst fragt über den Konnektor der Praxis das Verzeichnis der
  Telematikinfrastruktur, nur auf Klick und nie im Hintergrund. Es gehen nur Name, Ort oder KIM-Adresse einer Praxis oder Einrichtung hinaus, nie Angaben zu Patienten. Verbunden wird nur zu
  einer Adresse im Praxisnetz und nur mit bestätigtem Zertifikat. Aufträge und Treffer liegen höchstens 5 Minuten im Arbeitsspeicher (`/run/praxisherz/kimsuche`), der Schlüssel bleibt bei root.
- Ohne Aufruf aus T2med wählt man den Patienten in jedem Modul gleich (Patientenwahl der Basis in `core.js`): Suche im
  **Patientenverzeichnis der Basis** (Praxis → Verzeichnis) oder von Hand. So ein Patient hat keinen Zugang zu T2med; mit Patientennummer können Module die Akte öffnen (GDT) und, wenn die Praxis es einschaltet, über die
  Anmeldung der Basis (Device Flow) ohne geöffnete Akte ablegen.
- **Patientenverzeichnis der Basis** (seit Basis 0.22.0-beta.358, Wunsch des Nutzers 17.12.2026): Telefonbuch (Patienten aus der
  CSV-Liste der T2med-Patientensuche oder von Hand, feste Nummern), Geschlecht, Handy, E-Mail, Wünsche für Rechnungen und Dokumente und die
  Einwilligung in den Versand per E-Mail stehen an einer Stelle: `/var/lib/praxisherz/patienten/patienten.sqlite` (ph-core, Gruppe
  ph-patienten, 0640). Das ist die einzige Stelle, an der die Basis selbst Patientendaten hält; sie geht mit der Sicherung mit, Protokolle
  nennen nie Inhalte. Module mit der Verbindung `patienten` lesen die Datei nur (`PraxisherzPatienten`) und melden Änderungen als Datei
  in `/var/spool/praxisherz/patienten`; die Basis übernimmt sie (Dienst `praxisherz-patienten`) und erkennt das Modul am Besitzer der
  Datei. Ohne Rückfrage per E-Mail verschickt ein Modul nur mit schriftlicher Einwilligung aus Fragebogen oder Signatur; eine mündliche
  Zustimmung hält die Praxis mit Person und Zeit fest, vor jedem Versand kommt dann eine Warnung. Recht der Basis „Patienten“ (MFA).
- **„Unterwegs“: Hausbesuche ohne Netz am Handy** (Praxis → Hausbesuche → Handy; ab Werk aus; Recht „Hausbesuche aufs eigene Handy mitnehmen“, Vorgabe nur
  Admin und Arzt): eigene Seite `/unterwegs/` ohne Anmeldung und ohne Daten (`core/public/unterwegs`, feste Dateiliste, strenge CSP, Service Worker hält nur diese Dateien).
  Ein Handy wird mit einem Einmalcode gekoppelt (10 Minuten, fünf Versuche) und bekommt zwei Zugänge: einen zum Lesen (liegt am Handy verschlüsselt) und einen nur zum Abgeben.
  Der Server kennt davon nur Prüfwerte (`unterwegs.sqlite`, bewusst nicht in der Sicherung: Ein gesperrtes Handy wäre nach dem Zurückspielen sonst wieder frei). Am Handy liegen die
  Besuche mit AES-256-GCM in IndexedDB; der Schlüssel entsteht aus dem eigenen Code (PBKDF2) und einem nicht auslesbaren Schlüssel des Browsers. Fünf falsche Codes, 24 Stunden,
  eine zurückgestellte Uhr oder die Sperre löschen ihn. Eintragungen werden sofort als Umschlag nur für die Praxis verschlüsselt (P-256 + HKDF + AES-256-GCM) und bleiben, bis die Praxis
  sie quittiert. In der Praxis steht der Bericht neben dem Besuch und überschreibt nichts; ein gesperrtes Handy darf abgeben, bewirkt aber nichts. Protokolliert werden nur Person und Zahl.
  Mit aufs Handy gehen auch Stockwerk, Tür, Klingel, Hinweis zum Weg und die schon bekannte Entfernung (nur Kilometer, keine Zone oder Stufe, sonst wäre die Versicherung zu erkennen; gefragt wird dafür niemand), nie palliativ, Pflegegrad, Diagnosen oder Ziffern. Ausnahme mit Inhalten der Akte: Ausdrucke aus T2med (nächster Punkt). „Erledigt“ am Handy zählt
  wie der Klick in der Praxis: „Besucht von“ ist die Person des Handys (außer am Besuch steht schon jemand), die Uhrzeit kommt vom Handy, wenn sie zwischen dem Holen der Besuche und dem Abgleich liegt, und die Ziffern
  der Tour rechnen sich neu. „Rückgängig“ oder eine neue Uhrzeit vom Handy gilt nur, solange die Praxis am erledigten Besuch nichts berichtigt und nichts als „In T2med eingetragen“ abgehakt hat;
  widersprechen sich beide, bleibt der Stand der Praxis, und der Bericht steht offen daneben. Die Berichte stehen in `hausbesuche.sqlite` (Fassung 5, Tabelle `berichte`).
  Grenzen: Der Code allein hält Angreifer mit Zugriff auf den Speicher des Handys nicht auf; eine Sperre wirkt erst beim nächsten Kontakt.
- **Ausdrucke aus T2med für den Hausbesuch** (`core/php/Besuchsdruck.php`, `BesuchsdruckSeite.php`): Medikationsplan und Impfliste kommen über den Drucker „Hausbesuch“ des Moduls Dokumente (höchstens 10 Seiten).
  Das Modul macht daraus Text und Seitenbilder, versiegelt beides mit dem öffentlichen Schlüssel der Basis (libsodium, `docs/MODUL-SCHNITTSTELLE.md`) und löscht das PDF; nichts davon steht im Posteingang, im
  Protokoll oder bei einer KI. Die Basis ordnet nur zu, wenn auf jeder Seite derselbe eine Patient mit zwei Merkmalen steht (Name und Geburtsdatum, oder Patientennummer dazu) und kein zweiter vorkommt; sonst wartet der Ausdruck
  auf eine Person. Auch ein fremder Geburtstag oder „Name, Vorname Datum“ eines Unbekannten hält ihn an. Der gelesene Text wird danach verworfen. Bilder liegen einzeln verschlüsselt unter `/var/lib/praxisherz/core/besuchsdruck` (0700), die Zeilen dazu in `hausbesuche.sqlite` (Fassung 8, Tabelle `drucke`).
  Beides ist in der Sicherung, damit nach einem Ausfall die Pläne für die nächste Fahrt da sind, aber nicht im Schnappschuss vor Updates. Sehen, zuordnen und löschen nur mit dem Recht „Akte“; in Adressen steht nur eine Zufallskennung, im Protokoll nur, dass gelesen wurde (mit dem ersten Seitenbild, gleich auf welcher Seite).
  Je Patient und Art gilt der zuletzt gedruckte, bis 12 Monate (einstellbar) kein Hausbesuch war (unter „Sonstiges“ ersetzt sich nichts, ältere gehen nach derselben Frist ab dem Druck); ein ersetzter und einer ohne Patienten bleiben 14 Tage. Gezeigt wird immer das Datum, nie „aktuell“ oder „Impfstatus“.
  Mit „Unterwegs“ kommen sie aufs Handy, wenn die Person des Handys das Recht „Akte“ hat (abschaltbar, zusammen höchstens 20 MB, Pläne zuerst). Jede Seite wird einzeln geholt und dabei neu geprüft, mit dem Schlüssel
  der Besuche verschlüsselt und mit ihnen gelöscht. Die Tour merkt sich, was mitging (`touren.drucke`): Wird ein Ausdruck in der Praxis gelöst, umgehängt oder gelöscht, steht das am PC, und das Handy löscht ihn beim nächsten Abgleich, auch ohne Code. Daraus lassen sich Krankheiten ablesen: Ein verlorenes Handy sofort sperren.
- **Hausbesuche der Basis** (Praxis → Hausbesuche, Recht „Hausbesuche“, MFA): eigene Datei `/var/lib/praxisherz/core/hausbesuche.sqlite` (0600, nur ph-core, in der
  Sicherung), weil Grund und Aufgabe etwas über die Gesundheit sagen. Der Patient steht dort nur als Nummer seines Eintrags; Name, Anschrift und Telefon kommen aus dem
  Verzeichnis. Kein Modul liest die Datei: Der Knopf an der Patientenkarte schickt Grund und Vorgang an die Basis, an das Modul Aufgaben geht nur eine Zahl. In Adressen,
  Protokoll und auf der Startseite steht nie ein Name. „Karte öffnen“ gibt erst nach dem Tipp und nur die Adresse an den Kartendienst. Erledigtes löscht der Dienst
  `praxisherz-recall` einmal am Tag nach der eingestellten Frist (Vorgabe 90 Tage).
- **Dokumentation der Hausbesuche** (`core/php/Besuchsdoku.php`, Seite `BesuchsdokuSeite.php`): Anamnese, Werte, Befund, Therapie und Notiz verschlüsselt in `hausbesuche.sqlite` (Fassung 6,
  Tabelle `dokus`), je Besuch höchstens eine offene. Gespeichert wird je Feld gegen den Stand, den die Seite gezeigt hat; haben zwei dasselbe Feld geändert, entscheidet eine Person
  (`DokuKonflikt`). In die Akte schreibt nach einem Klick das Modul Telefon (`Besuchsakte`, Format in `docs/MODUL-SCHNITTSTELLE.md`), weil die Seiten der Basis kein Netz haben. Ab dann ist sie
  gesperrt (`schreibt | unterwegs | unklar`), bis feststeht, was daraus wurde; das Modul merkt sich je Kennung nur den Ausgang, nie Text oder Patient, und schreibt dieselbe nie zweimal. Fertige
  löscht die Basis nach der Frist (Vorgabe 30 Tage); was noch nicht in der Akte steht, hält seinen Besuch und wird nie von selbst gelöscht, auch wenn der Patient aus dem Verzeichnis verschwindet.
  Text geht nur vom Browser an das Modul, nie über einen Austauschordner. Protokoll und Startseite kennen nur Zahlen.
- **Stammdaten für Hausbesuche** (`core/php/Besuchsdaten.php`): Wohnform, Stockwerk, Tür, Klingel und Hinweis zum Weg, HZV-Vertrag, Vertrag und Stationen eines Heims, Stockwerk eines Wohnbereichs. Sie stehen in
  `hausbesuche.sqlite`, nicht im Verzeichnis, das alle Module lesen. Pflegegrad, geriatrische Diagnose, palliativ und Assessment sind Gesundheitsangaben: Sie sieht und ändert nur, wer die Rechte „Patienten“ und
  „Hausbesuche“ hat; am Besuch selbst steht nur „palliativ“. Sie stehen nie in Verlauf, Protokoll, Nachrichten, Austauschdateien, Adressen, auf der Startseite oder der gedruckten Fahrtliste. Wird der Patient
  gelöscht, gehen sie mit. Genehmigungen und Qualifikationen (NäPa, VERAH, Palliativmedizin, Geriatrie) kommen aus der Personalakte: Das Modul Personal schreibt eine Datei, die Basis liest sie geprüft und speichert
  nichts davon (`core/php/Qualifikationen.php`). Solange es sie gibt, gelten nur die Akten. Ohne das Modul trägt ein Admin sie am Benutzerkonto ein; sie stehen dann in den Einstellungen der Basis und gehen mit dem Konto.
- **Ziffern zum Hausbesuch, Rechnung:** Vorschläge nach EBM, HZV (je Vertrag) und GOÄ. Die bundesweiten Regeln stehen in `core/ziffern/<gültig ab>.json`, jede mit Quelle; Regeln der KV und der Hausarztverträge kommen als Zusatzinhalt (docs/REGELPAKETE.md); es gilt die jüngste Datei bis zum
  Besuchstag, ein neuer Stand ist eine neue Datei, alte werden nie geändert. Ein unbekannter Schlüssel oder ein unbekanntes Merkmal ist ein Fehler beim Laden. `core/php/Ziffernlage.php` macht aus Uhrzeit, Ort, Fahrt,
  Vertrag und Genehmigungen die Merkmale (`null` = nicht bekannt), `core/php/Ziffern.php` rechnet daraus ohne Datenbank und Uhr den Vorschlag: Fehlt eine Angabe, wird gefragt und nichts vorgewählt; Strittiges und
  Unklares ist gekennzeichnet und trägt nie von selbst einen Haken. Ein Stockwerk ist kein Merkmal. `core/php/Ziffernmerker.php` hält in `hausbesuche.sqlite` (Fassung 4) die Angaben am Besuch (`ziffern`, gehen mit dem
  Besuch) und welche Ziffern wann eingetragen sind (`merker`, neun Quartale, gehen mit dem Patienten; Zurücknehmen und Wiederöffnen entfernt sie). Beides steht nirgends sonst. Nichts geht an eine Abrechnung.
- **Ziffern zum Hausbesuch, Oberfläche** (`core/php/ZiffernSeite.php`; ab Werk aus, schaltet ein Admin unter Praxis → Hausbesuche → Einstellungen ein, Einstellung `ziffern.einst`): Karte am Besuch, Liste
  „Ziffern der heutigen Tour“ (`?ansicht=ziffern`) und Einstellung mit dem Stand der Regeln. Ausgeschaltet steht nirgends etwas davon, und es wird nichts gemerkt. Jeder Klick ist ein Absendeknopf mit einem
  Befehl (`Hausbesuche::ziffernKlick`), wird einzeln gespeichert und geht auch ohne Skript. Nach „erledigt“, „Rückgängig“ und jeder Berichtigung rechnet die Basis die ganze Tour dieser Person an diesem Tag neu;
  ein Fehler dabei hält den Besuch nie auf. „In T2med eingetragen“ merkt den Wortlaut: Ändert sich der Vorschlag danach, geht der Haken weg und der alte Wortlaut steht daneben. Ziffern stehen nie in Adressen,
  Protokoll, Fahrtliste, Startseite oder Austausch; das Kopieren geschieht nur im Browser.
- **Entfernung und Wegegeldzone der Basis** (Zeile bei der Anschrift im Verzeichnis, am Heim und am Hausbesuch; ab Werk aus, schaltet ein Admin unter Praxis → Hausbesuche → Einstellungen ein): Luftlinie und Stufe
  rechnet der Server (`core/php/Entfernung.php`; dort stehen die Stufen der GOÄ, die Zonen der KV und der Hausarztverträge kommen als Zusatzinhalt). Die Lage einer Anschrift erfragt der Dienst `praxisherz-entfernung` (ph-core, als einziger Teil davon mit Netz)
  einmal bei der Adresssuche Photon: nur Straße, Hausnummer, PLZ und Ort (`Entfernung::teile`; Namen, Stockwerk und alles hinter der Hausnummer bleiben weg, im Zweifel wird nicht gefragt), höchstens eine Anfrage je Sekunde, nie für das ganze Verzeichnis, sondern nur für Anschriften, die gerade jemand ansieht. Gemerkt wird sie
  in `hausbesuche.sqlite` (Tabelle `orte`) unter einem Prüfwert der Anschrift mit einem Schlüssel des Servers; die Anschrift steht dort nur, bis die Antwort da ist. Kein Modul liest das. Lagen, deren Anschrift
  niemand mehr hat, löscht die Basis. Bei einem Einfamilienhaus kann eine Anschrift auch ohne Namen auf eine Person schließen lassen.
- **Liste „Für den nächsten Kontakt“ der Basis** (Patientenkarte, Übersicht, Hausbesuch; Recht „Patienten“, MFA): eigene Datei `/var/lib/praxisherz/core/kontaktliste.sqlite` (0600, nur ph-core, in der
  Sicherung), der Patient nur als Nummer seines Eintrags. Kein Modul liest die Datei: Der Knopf an der Patientenkarte schickt Text und Vorgang an die Basis, Telefon und Dokumente bekommen nur Kennung und Stand
  ihrer eigenen Vorgänge. In Adressen, Protokoll und auf der Startseite steht nie ein Name oder Text. Wird der Patient gelöscht, gehen seine Punkte mit; Abgehaktes löscht der Dienst `praxisherz-recall` nach der
  eingestellten Frist (Vorgabe 90 Tage), Gelöschtes nach einem Tag.

## Zugang, Zertifikat und Drucken

- **nginx** auf Port 443 vor allen Modulen; Port 80 leitet nur auf `https://` weiter (ohne Servernamen in der Anfrage wird die Verbindung geschlossen). Jede Anfrage wird per `auth_request` von der Basis geprüft; die Basis
  reicht Benutzer und Rechte als Kopfzeilen `X-Praxisherz-*` an das Modul (Unix-Socket) weiter. Gleichnamige Kopfzeilen
  von außen verwirft nginx immer.
- **Lokale Zertifizierungsstelle** ohne externe Stelle:
  - Der Installer erzeugt auf dem Server eine Stamm-CA (ECDSA P-256, 30 Jahre). Ihr Schlüssel liegt nur für root lesbar.
  - Die CA hat eine **Namensbeschränkung** auf die Namen und privaten Netze der Praxis; selbst mit gestohlenem Schlüssel
    lassen sich keine Zertifikate für fremde Seiten ausstellen.
  - Das Server-Zertifikat gilt höchstens 825 Tage (Vorgabe von macOS/iOS) und wird automatisch erneuert.
  - Arbeitsplätze vertrauen der CA einmal (über das Paket des Praxisherz-Agent oder von Hand per Download mit Fingerabdruck). Starter pinnen die
    CA statt des Server-Zertifikats.
  - **Eigenes Zertifikat je Agent (Basis 0.22.0-beta.232):** Der Agent erzeugt einen Schlüssel (ECDSA P-256) mit selbst
    unterschriebenem Zertifikat und trägt dessen SHA-256 einmal über Port 8444 ein (nginx `ssl_verify_client optional_no_ca`, nur die
    Pfade des Agents; Tabelle `arbeitsplatz_zertifikate`). Danach gilt der Zugang des Agents nur noch zusammen mit genau diesem
    Zertifikat, über Port 443 gar nicht mehr. Eigener Port, damit Browser an Praxis-PCs mit Karten (eHBA, SMC-B) nicht nach einem
    Zertifikat gefragt werden. Das Paket erneut auszuführen behält einen gültigen Zugang; eine neue Anmeldung gilt erst nach der Freigabe, erst dann wird der Eintrag gelöscht. Port 8444 öffnet die Firewall für dieselben
    Netze wie 443.
  - Die CA ist Teil der Sicherung.
- **Notfallruf an alle PCs** (`core/php/Notruf.php`, `NotrufSeite.php`; Einrichtung → Arbeitsplätze → Notfallruf, Vorgabe aus, einschalten erst nach
  einem Probealarm). Er ersetzt nicht den Notruf 112 und steht so auch überall.
  - **Weg:** Der Ruf steht in der Datenbank (`notrufe`, `notruf_geraete`, `notruf_kommt`). Jede Änderung schreibt einen neuen Zufallswert in die Datei
    `/run/praxisherz/core/notruf/<32 Hex>`. nginx liefert sie ohne Anmeldung, PHP und Datenbank aus (`/notruf-stand/…`); sie sagt nur „es hat sich etwas
    geändert“. Offene Seiten fragen sie alle 1,5 Sekunden aus einem eigenen Arbeiter (`notruf-takt.js`, damit verdeckte Tabs nicht gebremst werden) und
    holen erst dann die Lage (`GET /notruf`, mit Sitzung). Fehlt die Datei, antwortet die Basis und legt sie neu an.
  - **Agent:** Die Lage kommt mit seiner Abfrage alle 2 Sekunden (`/agent/abholen`, Feld `notruf`). Das Symbol zeigt Fenster und Ton auch ohne Browser, über
    anderen Programmen und über dem Sichtschutz. Seine Aufträge gehen an `POST /starter-notruf` (Starter-Schlüssel und Adresse des PCs, Fehlversuche gebremst).
    Aufbau und Texte der Fenster stehen nur in `notruf.go`; Windows, Linux und macOS zeichnen sie. Zeigt der Agent einen Ruf, schweigt der Browser dieses PCs.
    Bekommt der Dienst länger als 5 Sekunden keine Antwort (Pause nach einem Ausfall, neues Programm, Drucker), fragt eine eigene Wache die Lage direkt ab.
  - **„Erreicht“** heißt gesehen oder gehört: Ein verborgener Tab zählt nur mit laufendem Ton, ein leiser Ruf nie an einem gesperrten Bildschirm. Es gilt immer
    die jüngste Antwort und die Zeit des Servers. Endet ein leiser Ruf, erscheint am rufenden PC kein Satz.
  - **Sichtschutz:** Oben rechts stehen „Notfall“ und „Leise“ (`schutz_ruf.go`), sobald der Notfallruf eingeschaltet und der Raum bekannt ist. Sie brauchen weder
    Karte noch Anmeldung, lösen erst nach einer Sekunde Halten aus und nehmen denselben Weg wie das Menü am Symbol. Der Sichtschutz bleibt dabei zu; die
    Fenster eines Rufs liegen darüber. Ist Windows selbst gesperrt (Win+L), kommt nur der Ton an, und von diesem PC lässt sich nicht rufen.
  - **Grenzen:** Rufen darf jede angemeldete Person (eigene Marke gegen CSRF). Ab dem vierten Ruf in zehn Minuten fragt Praxisherz einmal nach (nie bei „Leise“), gesperrt wird
    nie. Ein Ruf endet nach 15 Minuten von selbst. PCs, an denen niemand angemeldet ist, erreicht er nicht; bei gesperrtem Bildschirm kommt nur der Ton an;
    Handys nur, solange die Seite offen und angemeldet und der Bildschirm an ist. „Leise“ zeigt an PCs im selben Raum nichts; Handys und PCs ohne Agent kennen
    ihren Raum nicht und zeigen ihn dort doch.
  - **Protokoll:** wann, Art, Raum, wer rief, wer kam, wie es endete – 30 Tage, nur für Admins, nie Angaben zu Patienten.
- **Drucken:** CUPS und Samba installiert und konfiguriert die Basis aus festen Vorlagen. Samba nur als Druckserver,
  nur SMB 3, ohne Dateifreigaben. Warteschlangen legt nur ein root-Dienst der Basis an; kein Modul ist in der Gruppe `lpadmin`.
  Module drucken mit `lp` und melden virtuelle Drucker über `[[printers]]` an.

## Updates

Ablauf je Teil (Basis oder Modul):

1. **Releases:** je Teil ein Archiv mit `manifest.json` (Teil, Version, Kanal, `core_api` bzw. Mindestversion
   der Basis, SHA-256 jeder Datei), veröffentlicht als GitHub-Release (`core-v…`, `<modul>-v…`;
   Beta = Vorabversion).
   - Endversionen und Sicherheitsupdates sind signiert, andere Beta-Versionen in der Regel nicht (`docs/SIGNIEREN.md`).
   - Signiert wird mit einem eigenen Ed25519-Schlüssel (OpenSSL), **ohne externe Zertifizierungsstelle**:
     Der Installer bringt den öffentlichen Schlüssel mit, sein Fingerabdruck steht in der Dokumentation.
   - Der private Schlüssel liegt beim Herausgeber und als Geheimnis in einem GitHub-Environment, das er bei jedem Signieren freigibt. Der Reserveschlüssel
     kommt nie zu GitHub.
   - Ein Schlüsselwechsel geht nur über ein Release, das mit einem vertrauten Schlüssel signiert ist.
2. **Prüfung vor dem Auspacken:** Signatur, Teil, Kanal, nur neuere Versionen, Prüfsummen, `module.toml`,
   API-Verträglichkeit.
3. **Versionsordner:** `/opt/praxisherz/<teil>/releases/<version>/`, aktiv über den Verweis `current`. Was sich nicht geändert hat, teilen sich die neue und die
   vorige Fassung (harte Verweise, `core/lib/praxisherz/teilen.py`): beim Auspacken nur mit der Prüfsumme aus dem Manifest, sonst nach Vergleich mit der neuen
   Datei, und nur bei gleichem Besitzer, gleichen Rechten und demselben Datenträger; sonst entsteht eine Kopie. Deshalb schreibt nichts je in eine Datei einer
   Fassung hinein: anlegen und umbenennen oder löschen (`tests/core/test_teilen.py`). Auch von Hand dort nichts mit einem Editor ändern, es träfe beide.
   Die laufende und die vorige Version bleiben erhalten.
4. **Sicherung vorher:** restic-Sicherung, falls eingerichtet (entfällt, wenn die letzte gelungene höchstens sechs Stunden alt ist), und immer ein lokaler Daten-Schnappschuss des Teils.
   Bei Modulen fällt er weg, wenn das Update drei Tage gelungen ist und seitdem eine Sicherung gelang; ohne eingerichtete Sicherung bleibt der jüngste.
   Kein Update, solange ein Modul über `hooks.busy` „beschäftigt“ meldet.
5. **Umschalten:** Dienste stoppen, Migration, Verweis atomar umsetzen, starten.
6. **Prüfung nach dem Start:** Dienste aktiv und Gesundheitsprüfung (`/_health` bzw. `hooks.health`) binnen 60 Sekunden.
7. **Rücksprung** bei Fehler oder abgebrochenem Update: alter Verweis, Daten-Schnappschuss zurück, Start, Meldung in der Glocke.
   Von Hand ist der Rückweg auf eine der aufbewahrten Versionen möglich, mit Hinweis auf möglichen Datenverlust.
8. **Signaturprüfung wählbar:** Vorgabe „ohne Signaturprüfung“; ein Basis-Admin kann „nur Beta ohne Signatur“ oder „immer prüfen“ wählen. Prüfsummen bleiben, eine vorhandene falsche Signatur wird immer abgelehnt.

Ablauf für den Herausgeber: `docs/RELEASE-ABLAUF.md`.

## Sicherheitskonzept

Praxisherz verarbeitet Gesundheitsdaten (Art. 9 DSGVO): Namen, Geburtsdaten, Rechnungen mit Leistungen, Faxe,
Anrufe und Transkripte, Fragebögen und Ultraschallbefunde, dazu Zugangsdaten zu Zahlungs- und Postdiensten. Das Modul Personal
verarbeitet Beschäftigtendaten (Verträge, Gehalt, Arbeitszeiten, Urlaub, Krankheit, Mitarbeitergespräche); diese sind nur mit den
Rechten des Moduls Personal sichtbar, nicht für Admins anderer Module, und jede Person sieht unter „Mein Bereich“ nur ihre eigenen Daten.
Grundsatz: **so wenig Daten wie möglich, so wenig Rechte wie möglich, nichts aus dem Internet erreichbar.**

### Netz

- Kein Dienst soll aus dem Internet erreichbar sein: Der Server steht hinter dem Router der Praxis (keine Portfreigaben), Zugriff nur aus dem Praxisnetz
  und optional aus dem VPN.
- Neue Server schalten die Firewall bei der Installation ein (`praxisherz-firewall neu` am Ende von `install.sh`, ISO und VM genauso): Praxisherz, SSH und
  Drucken aus allen privaten Netzen, dazu die Ports installierter Module (nicht die „von überall“), bis ein Admin selbst wählt (Marke `werk` in `status.json`).
  Sie bleibt aus und sagt es, wenn der Server nur eine öffentliche Adresse hat, jemand von einer öffentlichen Adresse per SSH angemeldet ist oder das Laden scheitert.
  Vorhandene Server schaltet kein Update um; Startseite und Einrichtung nennen eine ausgeschaltete Firewall rot, mit „Einschalten“. Schutz vor Aussperren:
  Das anfragende Gerät muss freigegeben sein, unbestätigte Regeln nimmt der Server zurück; Notweg an der Konsole `sudo praxisherz-firewall aus`.
- Neue PCs (Praxisherz-Agent) bekommen erst nach der Freigabe durch einen Admin Zugang (Einrichtung → Arbeitsplätze, Tabelle `arbeitsplaetze_wartend`).
  Bis dahin beantwortet der Server jede Anfrage nur mit „wartet“. Der gemeinsame Starter-Schlüssel genügt allein auch für Aufrufe der Module nicht
  (`Arbeitsplaetze::starterDarf`: Adresse oder Kennung eines freigegebenen PCs).
- Geräte im Praxisnetz, die Praxisherz ansprechen (Telefone, Sonogeräte, Unterschriftenpads, Drucker), bekommen nur ihren
  Endpunkt frei; wo das Gerät es kann, mit HTTPS und Zertifikatsprüfung, sonst nur aus dem freigegebenen Netz.
- Ausgehend nur, was ein Modul braucht (SumUp-API, Letterxpress, Paketquellen); optional als Freigabeliste.
- TLS für alles, auch intern. Die Starter auf den Arbeitsplätzen prüfen das Zertifikat fest (kein Vertrauen auf Zuruf).

### Anmeldung und Rechte

- Eine Anmeldung in der Basis; die Basis prüft die Sitzung und reicht Benutzer und Rechte an das Modul weiter
  (Reverse-Proxy). Module prüfen Rechte selbst noch einmal.
- **Admin mit Passwort und OTP (dringend empfohlen) oder mit Passkey.** Ein Passkey (WebAuthn, nur mit Nutzerprüfung am Gerät) ersetzt
  Passwort und OTP; OTP ist für Admins dringend empfohlen und rot markiert (Pflicht nur mit der Einstellung unter Sicherheit → Zugang; Vorgabe aus seit Basis 0.22.0-beta.357); mit eingerichteter App verlangt die Anmeldung den Code. Wiederherstellungscodes werden einmal angezeigt und zum Ausdrucken angeboten.
  Zurücksetzen nur lokal an der Server-Konsole (root). Passt der Code wegen falscher Server-Uhr nicht, lässt sich die Uhr nach richtigem Passwort auf der
  Code-Seite abgleichen oder stellen (protokolliert); alte Codes bleiben ungültig. Notweg: `sudo praxisherz-admin uhrzeit`.
- Mitarbeiter mit eigenen Konten und Rechten je Modul, ohne Zugriff auf Schlüssel und Einstellungen.
- **Mitarbeiterkarte (seit Basis 0.22.0-beta.123, abschaltbar, `docs/KARTENANMELDUNG.md`):** Eine vom Server mit AES geprüfte DESFire-Karte auf dem Leser
  des PCs meldet an; Abnehmen meldet sofort ab. Nur Browser, die ein Admin mit dem Leser verbunden hat. Für Admin-Konten ersetzt die Karte Passwort und OTP
  nicht: mindestens einmal am Tag volle Anmeldung, und Verwaltung sowie heikle Aktionen verlangen nach einer Kartenanmeldung weiter Passwort und OTP.
- **Eine Anmeldung (SSO) für alle Module:** Module haben keine eigene Anmeldung; Schnittstelle in `docs/MODUL-SCHNITTSTELLE.md`.
  Dienste mit eigener Anmeldung (Telefonanlage, NAS, …) melden über die Basis als **OpenID-Connect-Anbieter** an
  (seit Basis 0.11.0, Einrichtung → Dienste): Code-Ablauf mit PKCE, ID-Token ES256, nur eingetragene Dienste und
  Weiterleitungsadressen, Zugang je Dienst auf Admins oder auf Benutzer eines Moduls beschränkbar.
- Admin-Rechte je Modul: wer die Kasse verwaltet, sieht nicht automatisch Arbeitszeiten und umgekehrt.
- Das Stempel-Terminal des Moduls Personal (Chip-Leser am Eingang) läuft unter einem eigenen Konto mit dem Recht `terminal`;
  Stempeln per Chip gibt keinen Zugang zu anderen Modulen.
- Sitzungen mit einstellbarer Abmeldezeit, „Gerät merken“ nur aus dem Netz der Anmeldung, widerrufbar.
  Heikle Aktionen fragen einmal je 24 Stunden erneut nach Passwort und OTP.
- Sperre nach Fehlversuchen je Absender, wachsend; CSRF-Schutz, Origin-Prüfung, sichere Cookies.

### Schreiben und Speicherplatz

Der Server läuft oft als VM, deren Datenträger jeden einmal beschriebenen Block behält. Regeln für
Änderungen und neue Module: [SPARSAM-SCHREIBEN.md](SPARSAM-SCHREIBEN.md). So setzt die Basis sie um:

- **Nur bei einer Änderung schreiben.** Statusdateien vergleicht `dateien.unveraendert()` bzw. `verbindungen._steht_schon()`; Einstellungen in SQLite mit
  `… DO UPDATE SET wert = excluded.wert WHERE wert IS NOT excluded.wert`. Unverändertes bekommt höchstens alle paar Minuten eine neue Uhrzeit.
- **Lebenszeichen und kurzlebige Zwischenspeicher der Basis** liegen in `/run/praxisherz/core/fluechtig` (`core/php/Fluechtig.php`), nicht in der Datenbank. Nach einem
  Neustart sind sie leer; was dauerhaft gelten muss, gehört nie dorthin.
- **Mitarbeiterkarten:** Der Alltag (aufgelegt, abgenommen …) steht in `karten-protokoll/<Tag>.log`, 7 Tage lang und nie in Sicherung oder Update-Kopie; die laufende
  Kartenprüfung in `Fluechtig`. Abgelehnte, angelernte und entfernte Karten bleiben im Änderungsprotokoll.
- **Sicherung:** Die Kopien der Datenbanken entstehen im Arbeitsspeicher (`sicherung._im_speicher`, höchstens ein Viertel des freien), sonst auf der Platte.
- **Kopie eines Moduls vor dem Update:** weg, wenn das Update 3 Tage gelungen und seitdem gesichert ist (`module.entbehrlich`). Was darin nur verlinkt wird
  (`module.UNVERAENDERLICH`), dürfen Module nie an Ort und Stelle ändern, nur ersetzen (umbenennen).
- **`praxisherz-datenbanken.service`** hält je Datenbank eine Verbindung offen, je Datenordner in einem eigenen Prozess mit den Rechten des Besitzers (root öffnet nie eine Datenbank eines Moduls). Ohne sie schriebe SQLite nach jeder kurzen Anfrage das ganze Schreibprotokoll um
  (gemessen: 549 statt 160 KB in der Minute). `synchronous=FULL` bleibt. Fehlt der Dienst, läuft alles wie sonst.
- **Systemprotokoll:** Ein Zusatz für alle `praxisherz-*.service` (`core/lib/praxisherz/protokoll.py`) lässt die Start- und Endzeilen von systemd weg. Fehler und die eigenen
  Ausgaben der Programme bleiben. Das Journal ist auf 50 MB und 7 Tage begrenzt; eigene Werte unter `/etc/systemd/journald.conf*` gehen vor. rsyslog wird nur
  abgeschaltet, wenn dort nichts Eigenes eingestellt ist.
- **Ausführliches Protokoll** (Einrichtung → Sicherheit → Diagnose, `sudo praxisherz-admin protokoll an 1h`): Vorgabe aus, endet von selbst nach einer Stunde oder einem Tag,
  liegt nur unter `/run`. Dauernd laufende Dienste sehen in `/run/praxisherz/protokoll/stand.json` nach. Nie Patientendaten, Rufnummern oder Geheimnisse, auch dann nicht.
- **Aufräumen** (Einrichtung → Server → Zustand, dazu einmal in der Woche; `core/lib/praxisherz/aufraeumen.py`): Der Auftrag der Weboberfläche nennt nur Punkte, nie
  Pfade; root ermittelt jedes Mal neu, was dazugehört. Nie angefasst werden Patientendaten, Dokumente, Aufnahmen, Rechnungen, Sicherungen, Papierkörbe, Einstellungen und
  Schlüssel; Unbekanntes wird nur genannt. Unter der Sperre von Updates und Modulen, nie während einer Sicherung.

### Trennung der Module

- Jedes Modul läuft als eigener Systembenutzer, mit eigenem Datenordner (0700) und eigener Datenbank.
- Jedes Modul hat einen eigenen Socket-Ordner `/run/praxisherz/<id>/` (0750, Gruppe `www-data`): nur das Modul und nginx kommen
  hinein, kein anderes Modul kann es an der Anmeldung vorbei ansprechen.
- systemd-Härtung je Dienst (`NoNewPrivileges`, `ProtectSystem=strict`, `ReadWritePaths` nur auf den Datenordner,
  `PrivateTmp` bzw. bei Diensten im Minutentakt ein eigenes `/tmp` im Arbeitsspeicher, eingeschränkte Adressfamilien).
- Ein Modul bekommt nur seine eigenen Geheimnisse. Root-Aktionen (Firewall, Drucker, Updates) laufen nur über
  geprüfte Anfragedateien an kleine root-Dienste, wie heute bei Firewall und Update.

### Geheimnisse und Daten

- Zentrale Zugangsdaten (E-Mail, SMS, KI, Netzwerkspeicher und andere) liegen unverschlüsselt in Dateien, die nur root und der zuständige Dienst der Basis lesen dürfen; ein Modul bekommt nur die Zugänge, die
  es angemeldet hat, in einer Datei nur für sein Konto. Davor schützen Dateirechte, nicht Verschlüsselung. Eigene Geheimnisse verschlüsseln Module mit einem Schlüssel in ihrem
  Datenordner. Im Webinterface erscheint nach dem Speichern keines mehr.
- Der Zugang zu T2med ist zusätzlich verschlüsselt (Client-Secret, Refresh-Token, laufende Anmeldung, API-Schlüssel der Basis): im Schlüsselspeicher des Systems (`systemd-creds`, AES-256-GCM,
  Schlüssel des Servers in `/var/lib/systemd/credential.secret`, nur root, in keiner Sicherung). Das schützt Kopien der Einstellungen und Sicherungen, nicht vor
  root auf dem Server und nicht, wenn jemand die ganze unverschlüsselte Festplatte hat. Module, die T2med über FHIR nutzen, bekommen eine Kopie des API-Schlüssels,
  lesbar nur für ihr Konto. Die Sicherung enthält die Zugangsdaten verschlüsselt mit ihrem eigenen Passwort, damit ein Umzug ohne neue Anmeldung gelingt;
  geht das nicht, sagen Installer, Startseite und Einrichtung → T2med, was neu einzutragen ist.
- Optional Festplattenverschlüsselung der VM (Ubuntu 26.04 unterstützt TPM-gestützte Verschlüsselung; in der VM über vTPM).
- Datensparsamkeit: an externe Dienste nur, was nötig ist (SumUp: Betrag und Referenz, keine Patientendaten).
  Für Anbieter, die Patientendaten verarbeiten (z. B. Letterxpress, SMS, externe KI), braucht die Praxis Verträge zur Auftragsverarbeitung.
- **Löschfristen** stellt nur ein Admin der Basis ein, alle an einer Stelle (Einrichtung → Übersichten, `Fristen.php`, Format in `docs/MODUL-SCHNITTSTELLE.md`). Jede Frist ist in `fristen.json` beschrieben: Vorgabe,
  kleinster und größter Wert mit Grund; was nicht einstellbar ist, nennt den Grund. Module lesen nur (`$k->fristen()`), sie speichern keine eigene Frist.
  Ein Update ändert ohne Zutun keine Frist. Kürzen gilt erst nach 24 Stunden und lässt sich bis dahin zurücknehmen. **Im Zweifel wird nichts gelöscht:** Fehlen die Angaben der Basis, sind sie unlesbar oder wurde
  eine Sicherung zurückgespielt (bis ein Admin bestätigt), ruhen alle einstellbaren Fristen. Ein Jahr zählt 366 und ein Monat mindestens 30,5 Tage: gelöscht wird eher einige Tage später, nie früher.
  Der Platzbedarf kommt als Summe aus den Modulen (Anzahl und Bytes, nie Inhalte). Gesetzliche Aufbewahrungsfristen prüft Praxisherz nicht, dafür ist die Praxis verantwortlich.
- Das Modul Aufgaben speichert als einzigen Patientenbezug die Patientennummer von Abläufen „bei Bedarf“ und löscht den Durchgang nach dem Abschluss von selbst (Vorgabe 30 Tage).
- Protokolle ohne Patientendaten; ein Änderungsprotokoll hält fest, wer wann welche Einstellung geändert hat.

### Daten, die den Praxisserver verlassen

Ohne eigene Einstellung der Praxis verlässt nichts mit Patientenbezug den Server. Je nach Modul und Einstellung:

| Wohin | Was | Wann |
|---|---|---|
| T2med-Server der Praxis (Praxisnetz) | Patient lesen, Dokumente und Einträge in die Akte | Module mit T2med-Anbindung, mit dem in T2med geöffneten Patienten (Aufruf aus T2med) |
| T2med-Server der Praxis (Praxisnetz) | Akte probelesen: Suche und Akte eines Testpatienten, nur lesend | Basis (root-Dienst), nur auf Knopfdruck eines Admins |
| Konnektor der Praxis (Praxisnetz), dahinter das KIM-Verzeichnis der Telematikinfrastruktur | Suchwörter zu Praxen und Einrichtungen (Name, Ort, KIM-Adresse), keine Patientendaten | Basis (root-Dienst), ab Werk aus, nur auf Knopfdruck |
| Briefkasten (Subdomain der Praxis) | Fragebogen verschlüsselt (Schlüssel nur im Link hinter „#“, dazu das Geburtsdatum, wenn die Praxis es kennt), feste Links lesbar; zurück nur Geheimtext | Modul Fragebogen; der Server holt selbst ab |
| WordPress der Praxis | Mitteilungen und Öffnungszeiten (HMAC-signiert); zurück nur Geheimtext der Online-Anfragen | Modul Homepage |
| Adresssuche Photon (komoot, photon.komoot.io) | Straße, Hausnummer, PLZ und Ort einer Anschrift, kein Name und kein Hinweis auf die Praxis; dazu einmal die Anschrift der Praxis | Entfernung und Wegegeldzone, wenn ein Admin sie einschaltet; je Anschrift einmal, sobald jemand sie ansieht |
| SumUp | Betrag, Rechnungsnummer bzw. Referenz | Kasse, Kartenzahlung |
| E-Mail-Server, SMS-Anbieter | Belege, Rechnungen (verschlüsselt), Einladungen, SMS-Texte | wenn eingetragen |
| Eigenes SMS-Gerät mit SIM-Karte (Handy im Praxisnetz über http, nur private Adressen, oder USB-Stick am Server; der Huawei-Stick nur über seine eigene Netzwerkkarte, ohne Route ins Internet) | SMS-Texte und Nummern; Antworten von Patienten nur auf Wunsch | wenn eingetragen; weiter über den Mobilfunkanbieter |
| Externer KI-Anbieter (IONOS, STACKIT, noirdoc, OpenAI) | je nach Aufgabe Texte (z. B. der erkannte Text eines Dokuments) und Aufnahmen zum Umwandeln | ab Werk aus; erst wenn ein Admin den Anbieter einträgt und je Aufgabe zustimmt. Ein eigener KI-Server im Praxisnetz geht genauso |
| KIM (über das Clientmodul im Praxisnetz) | Dokumente an andere Praxen und Kliniken, verschlüsselt durch das Clientmodul; Abruf der eingehenden Nachrichten | Dokumente, wenn eingetragen |
| T2med über den KIM-Filter (im Praxisnetz, POP3 11995 und auf Wunsch SMTP 11465, TLS mit eigenem Zertifikat) | KIM-Nachrichten, die Praxisherz nicht als Dokument übernimmt, unverändert. Zugelassen sind nur eingetragene Rechner; Benutzername und Passwort reicht der Dienst an das Clientmodul weiter und speichert sie nicht | Dokumente, ab Werk aus |
| Google-Unternehmensprofil | Öffnungszeiten, Schließungen und ausgewählte Mitteilungen der Praxis | wenn verbunden |
| Letterxpress | Rechnungen und Briefe als PDF mit Name und Anschrift | Kasse, wenn eingetragen |
| Lexware Office, DATEV-Datei | Buchungen; Patientennamen nur, wenn eingeschaltet | Kasse, wenn eingetragen |
| DeepL | Texte der Vorlagen für Sprachfassungen | Fragebogen, Signatur, wenn eingetragen |
| Google Text-to-Speech | feste Ansagetexte | Telefon, wahlweise |
| Netzwerkspeicher, Onlinespeicher (Deutschland) | verschlüsselte Sicherung, Ablage von PDFs | wenn eingetragen |
| GitHub | Abfrage der Versionen, Laden der Updates (dabei ist wie bei jedem Abruf die Internetadresse der Praxis zu sehen) | stündlich |
| Lizenzserver | zufällige Server-Kennung, Zugangswert oder Schlüssel, Version; bei der Freischaltung die Angaben im Formular | nur mit Freischaltung oder eingetragenem Schlüssel (`docs/LIZENZ.md`) |
| SIP-Anbieter | Telefonate und Faxe | Telefon, Fax |

Spracherkennung (Whisper), Sprachausgabe (Piper, Kokoro), Texterkennung und die Übersetzung von Antworten laufen auf dem Server, solange die Praxis dafür keinen externen Anbieter wählt.

### Updates und Lieferkette

- Updates nur aus dem eigenen Repository, mit Prüfsummen, Endversionen signiert; Sicherung vor jedem Update, Prüfung nach dem
  Start, Rücksprung bei Fehler (Abschnitt „Updates“).
- Automatische Sicherheitsupdates des Systems (unattended-upgrades), mit Warten auf die Paketsperre.
- Feste Versionen für Python- und PHP-Abhängigkeiten der Module.

**Sicherheitsupdates** sind im unterschriebenen Manifest gekennzeichnet (`sicherheit`, `von_hand`). `praxisherz-update pruefen` sieht stündlich nach; gekennzeichnete
Versionen mit gültiger Signatur im gewählten Kanal spielt der Server von selbst ein (Schalter, Vorgabe an; höchstens drei Versuche; vorher Schnappschuss, sonst
Rückkehr). Unsignierte und solche mit einem Schritt von Hand werden nur gemeldet; neben Sicherung, Wiederherstellung und Installer wartet es. Den Neustart nach Sicherheitsupdates von Ubuntu regelt
`core/lib/praxisherz/neustart.py` (sofort mit Ankündigung | nachts | nie; höchstens einer in zwölf Stunden). „Schutz prüfen“ (`core/php/Schutz.php`) sammelt die
vorhandenen Beurteilungen; was nicht messbar ist, wird nie grün angezeigt, sondern abgehakt.

### Tests und Screenshots

- Nur erfundene Testdaten. Keine echten Namen, IP-Adressen oder Zugangsdaten in Code, Tests, Screenshots, Videos.
- Sicherheitstests je Modul (Rechte, CSRF, Pfade, Eingaben) laufen vor jeder Version.

## Backup

**Entscheidung: restic** als Grundlage der Datensicherung für alle Module, Ziel Netzwerkspeicher (NAS).

### Warum restic

- Alle Daten im Repository werden mit AES-256 (CTR) verschlüsselt und mit Poly1305-AES gegen Veränderung
  gesichert; der Schlüssel wird aus dem Passwort mit scrypt abgeleitet. Verschlüsselt sind auch Datei- und
  Ordnernamen (wichtig, weil Dateinamen z. B. abgelegter Rechnungen Patientennamen enthalten können). Bei
  AES-verschlüsselten ZIP-Archiven bleiben die Dateinamen lesbar.
- Jeder Block ist über seine SHA-256-Prüfsumme adressiert; `restic check` (mit `--read-data-subset` bzw.
  `--read-data`) erkennt Beschädigung oder Manipulation. Seit 0.16.4 prüft restic Daten zusätzlich vor dem Hochladen.
- Inkrementell mit Deduplizierung und Kompression: viele Versionen bei wenig Platz.
- Seit Jahren verbreitet, quelloffen, reproduzierbare Programmdateien, in Ubuntu enthalten, auch für Windows und
  macOS verfügbar (Notfall-Wiederherstellung ohne Praxisherz).
- Es gibt kein formales Sicherheitsaudit; eine Durchsicht der Kryptografie durch Filippo Valsorda (2017) fand
  das Design gut, mit der Anmerkung, dass die Kombination AES-CTR + Poly1305-AES ungewöhnlich ist.

### Ablauf

1. **Konsistenter Schnappschuss:** Jedes Modul liefert über seinen `backup.snapshot`-Haken eine stimmige Kopie
   seiner Daten (SQLite z. B. per `VACUUM INTO`). Gesichert werden Datenordner und Konfiguration, keine Programme.
   Zusätzlich kopiert die Basis alle SQLite-Datenbanken der Module selbst (als Benutzer des Moduls, nach `stand/<modul>/`); die
   laufende Datei bleibt dann außen vor. Brauchen alle Kopien zusammen höchstens ein Viertel des freien Arbeitsspeichers, ist `stand` für die Dauer
   der Sicherung dort eingehängt (tmpfs mit dieser Obergrenze), sonst oder bei einem Fehler liegt er auf der Platte. Gelingt eine Kopie nicht, wird die laufende Datei gesichert (mit Hinweis). Vor Sicherung, Modul-Schnappschuss, Update und
   Wiederherstellen prüft die Basis den freien Platz und bricht **vor** dem Anhalten von Diensten ab. Unter 10 GB (oder unter
   10 % und 100 GB) frei warnen Startseite und E-Mail (`praxisherz-platz.timer`).
2. **Verschlüsselung auf dem Server:** Repository-Passwort wird bei der Einrichtung zufällig erzeugt (mindestens
   32 Zeichen), liegt nur für root lesbar auf dem Server und auf dem ausgedruckten **Wiederherstellungsblatt**
   (Praxistresor). Nie auf dem NAS, nie im Webinterface nach der Einrichtung.
   Auf dem Blatt steht auch der **Schlüssel für die Stiftdaten** der Unterschriften (`stiftschluessel.py`): ein P-256-Paar,
   fest aus dem Passwort der Sicherung abgeleitet und nicht eigens gespeichert. Das Modul Signatur bekommt nur den
   öffentlichen Teil (`/var/lib/praxisherz/sicherung/stiftdaten.json`) und verschlüsselt damit die Stiftdaten im PDF
   (ab Werk an, abschaltbar). Der Fragebogen verschlüsselt damit (ab Werk an, abschaltbar) den Strichverlauf der Unterschrift vor dem ersten Speichern. Wer das Passwort der Sicherung hat, kann diesen Schlüssel berechnen, umgekehrt nicht.
3. **Ziel:** NAS mit eigenem Benutzer, der nur den Backup-Ordner sieht. Kein Gastzugriff.
   - **Empfohlen: SFTP** mit eigenem SSH-Schlüssel und fest geprüftem Server-Schlüssel des NAS.
   - Optional: restic-REST-Server im Nur-Anfügen-Modus.
   - Nur wenn das NAS kein SFTP kann: SMB 3.1.1 mit Verschlüsselung über `mount.cifs`, eingehängt nur für die Dauer
     der Sicherung. Den SMB-Treiber von rclone verwenden wir bewusst nicht, weil er weniger erprobt ist.
4. **Schutz vor Erpressungstrojanern:** schreibgeschützte Schnappschüsse des Backup-Ordners **auf dem NAS**
   (z. B. täglich, 30 Tage); wo möglich zusätzlich restic-REST-Server im Nur-Anfügen-Modus. Ein Angreifer auf dem
   Praxisserver kann dann Sicherungen nicht endgültig löschen.
5. **Zweite Kopie außer Haus** (3-2-1-Regel), optional: **Onlinespeicher** mit S3-Schnittstelle und Rechenzentrum in
   Deutschland (Einrichtung → Sicherung; Hetzner, IONOS, Synology C2 oder ein anderer Anbieter) oder ein Speicher mit
   SFTP-Zugang aus „Verbindungen“ (z. B. Hetzner Storage Box). Eigenes
   restic-Repository mit eigenem Passwort, damit ein Fehler im einen Ziel das andere nicht betrifft; gesichert wird in
   beide Ziele bei jedem Lauf, auch wenn das erste ausfällt. Zugangsdaten und Passwort nur für root auf dem Server und
   auf dem Schlüsselblatt. Empfohlen: Versionierung oder Objektsperre am Bucket (Schutz vor Löschen vom Server aus).
6. **Zeitplan:** täglich nachts; Aufbewahrung einstellbar, Vorgabe 7 täglich, 4 wöchentlich, 12 monatlich,
   3 jährlich; Aufräumen (`forget --prune`) wöchentlich.
   **Umfang** (Sicherung → Umfang): Basis und Datenordner der Module immer; wählbare Teile der Module (`[[backup.optional]]`);
   auf Wunsch die **Netzwerkordner** aus Verbindungen – für die Dauer der Sicherung nur lesend eingehängt
   (`/run/praxisherz/sicherung-quellen/<Kennung>`), nie in eine Sicherung auf demselben Gerät, nie eine restic-Ablage darin.
7. **Prüfen:** wöchentlich `restic check`, monatlich zusätzlich Lesetest eines Teils der Daten und eine
   **automatische Probe-Wiederherstellung** der Datenbanken in einen Testordner mit Unversehrtheitsprüfung.
   Fehler oder eine zu alte letzte Sicherung meldet die Glocke, optional per E-Mail.
8. **Wiederherstellung:** einzelne Dateien oder ein Modul im Webinterface; Totalausfall: neue VM, Basis
   installieren, „Aus Sicherung wiederherstellen“ mit dem Wiederherstellungsblatt. Das Blatt beschreibt auch die
   Wiederherstellung von Hand mit restic.
   Zur Sicherung gehört ein kleiner Systemstand (Liste der Module mit Versionen, Update-Kanal, Drucker der Praxis; nie
   Passwörter, nur die Zugangsdaten für T2med, verschlüsselt mit dem Passwort dieser Sicherung): Daraus installiert die Komplett-Wiederherstellung die Module wieder – nur, wenn mindestens die gesicherte
   Version angeboten wird –, legt die Drucker neu an, setzt Kanal und Zeitplan und meldet, was von Hand zu tun bleibt.

**Abwägung:** Das Passwort muss auf dem Server liegen, damit die Sicherung nachts ohne Eingabe läuft. Wer den
Server übernimmt, kann die Sicherungen lesen, hat die Daten dann aber ohnehin. Deshalb ist Punkt 4 entscheidend:
Löschen der Sicherung durch einen Angreifer wird durch die NAS-Schnappschüsse aufgefangen.

## Lizenz

MIT (`LICENSE`, gleichlautend in `core`, `modules/kasse`, `modules/telefon`, `modules/terminzettel`, `modules/doku`). Kein Lizenzschlüssel, keine Sperre.
Fremde Teile und Inhalte, die nicht unter MIT stehen: `THIRD_PARTY_NOTICES.md` (gleiche Kopien).
