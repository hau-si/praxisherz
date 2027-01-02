# Praxisherz – Software für die Arztpraxis

> **Bitte zuerst lesen**
> - **Im Praxisalltag erprobt.** Alle Module sind in einer Praxis im produktiven Einsatz. Nicht jede Funktion ist an jedem Gerät geprüft.
> - **Kein Medizinprodukt.** Praxisherz stellt keine Diagnosen und ersetzt keine ärztliche Entscheidung. Scores, Ziffern, Hinweise und KI-Texte bitte immer selbst prüfen.
> - **Kein externes Sicherheitsgutachten**, keine Zertifizierung.
> - **Einsatz in eigener Verantwortung** und ohne Gewähr. Fangen Sie mit erfundenen Daten an und richten Sie die Sicherung ein, bevor echte dazukommen.

Praxis-Appliance für Arztpraxen aller Fachrichtungen, die mit T2med arbeiten: **eine Basis**, einmal auf einer VM installiert, und **Module**, die
einzeln dazukommen. Verwaltung komplett im Webinterface; Anmeldung, Benutzer und Rechte, Firewall, Admin-Zugang mit OTP,
Updates, verschlüsselte Sicherung und die Verbindungen zu T2med, E-Mail, SMS und Netzwerkspeicher gibt es nur einmal, in der Basis.

Stand (02.01.2027): **Basis 0.22.4-beta.18** mit den Modulen (jedes Modul hat ein eigenes README mit Bildern, Voraussetzungen und Rechten)

| Modul | Version | Was es kann |
|---|---|---|
| [**Kasse**](modules/kasse/README.md) | 2.3.6-beta.3 | Kartenzahlung am SumUp-Terminal, bar oder per Überweisung mit QR-Code. Rechnungen aus T2med kommen über den Drucker „vKasse“ an und werden gelesen (auch per Texterkennung, mit Nachbearbeitung und eigenen Rechnungsvorlagen). IGeL und GOÄ ohne T2med-Rechnung, Storno, Vorgänge mit Excel-Export, DATEV-Datei und Lexware Office. Rechnungsversand per Post (Letterxpress, auf Wunsch mit Duplikat) oder per E-Mail als verschlüsseltes PDF mit Passwort per SMS oder Geburtsdatum, Weg je Patient gemerkt, Sammelversand. PDF-Ablage im Netzwerkordner. |
| [**Terminzettel**](modules/terminzettel/README.md) | 1.3.1-beta.2 | Termine aus T2med groß und lesbar auf dem Bondrucker, mit Praxislogo, Kalender-QR je Termin und Absage-QR (vorbereitete E-Mail). Druckt auch die Zettel des Moduls Kalender. |
| [**Signatur**](modules/signatur/README.md) | 0.1.3-beta.2 | IGeL-Verträge, Aufklärungen und Datenschutzerklärungen am signotec-Pad unterschreiben lassen, mit Live-Ansicht des Pads. Eigene Dokumente im Baustein-Editor (Text, Patientendaten, Ankreuzfelder, Auswahl, Bilder), Sprachfassungen, Einwilligungen mit Gültigkeit. Patient aus T2med, Übergabe an die Kasse, Wahl des Rechnungsversands am Pad, unterschriebenes PDF zurück in die Akte. |
| [**Qualitätsmanagement**](modules/qm/README.md) | 0.1.2-beta.3 | QM-Handbuch als Baum mit Ordnern, Tags und Suche; Dokumente schreiben oder aus Word und Confluence übernehmen (z. B. QEP-Muster der KBV), vidieren, zur Kenntnis vorlegen, Lesebestätigung und Wiedervorlage. Patientenbefragung mit Quartalen, Zielen und Maßnahmen. Gefährdungsbeurteilung mit Freigabe, interne Fortbildung mit Wissenscheck, Lesepfade für die Einarbeitung, Schwarzes Brett mit Team-Ecke (Danke-Karten, Frage der Woche, Schätzfrage), Diskussionen mit Umfragen, Wissen, Notfallseite, Platzhalter und Briefvorlagen für T2med; Wundbehandlung nach eigenem Standard (ab Werk aus). |
| [**Aufgaben**](modules/tasks/README.md) | 0.1.2-beta.2 | Wiederkehrende Aufgaben als Abhaklisten und Abläufe aus mehreren Schritten (z. B. Grippeimpfstoff bestellen): je Arbeitsplatz (Empfang, Labor …) oder Zuständigkeit (Impfmanagement …), täglich bis jährlich, Pflicht oder optional. Wochenraster je Arbeitsplatz: Reihenfolge per Ziehen, je Wochentag und Zeitfenster (vormittags, nachmittags) andere Aufgaben. Arbeitsplatz für heute (auch je Zeitfenster) selbst wählen, aus dem Dienstplan, dem Bereich des PCs oder dem Wochenplan, Team-Tafel, Verlauf. Gerätebuch mit Wartungsintervallen, Fälligkeiten und Ansprechpartnern. Bestellliste je Lieferant mit QR-Etiketten, Vorrat mit Ablaufdaten (Notfallkoffer, Medikamente) und Scannen der Packungen. |
| [**Personal**](modules/personal/README.md) | 0.1.3-beta.2 | Personalakte je Person mit Vertragsständen (Stunden erhöhen oder senken im Verlauf), Gehalt nach dem Tarifvertrag für Medizinische Fachangestellte mit nächster Stufe, Sonderzahlung, Stundenlohn mit und ohne Urlaub und Kosten für die Praxis. Fortbildungen und Pflichtnachweise mit Auffrischung (z. B. NäPA), Mitarbeitergespräche, Dokumente und Fristen mit Erinnerung per E-Mail. Zeiterfassung mit Stempeluhr (auch mit der Mitarbeiterkarte am PC), Pausen, Warnungen, Auswertung für das Lohnbüro und unveränderlichem Protokoll aller Stempel und Änderungen. Urlaub mit Stundenkonto und Dienstplan mit Schichten, Musterwochen und Tausch; der Dienstplan warnt bei zu kurzer Ruhezeit und zu langen Tagen oder Wochen. Lehrpraxis: Blockpraktikum, Famulatur und PJ mit Kalender, Zusage, Dokumenten und Archiv. Stellen ausschreiben und Bewerbungen vom Eingang bis zur Einstellung begleiten. Ausbildungsweg der Auszubildenden mit Stufen zum Abzeichnen; Anträge für Arbeitskleidung, Fahrtkosten und Arzttermin. Verbandbuch für Arbeitsunfälle, verschlüsselt, mit nächsten Schritten. |
| [**Fragebogen**](modules/fragebogen/README.md) | 0.1.3-beta.4 | Fragebögen (Aufnahmebogen, Vertretung, Datenschutz mit Unterschrift, Vorsorge, Reisemedizin, DMP-Verlauf, Kopfschmerz, Skalen mit Punkten) füllen Patienten am eigenen Handy aus: QR-Code vom Bondrucker oder Pad, SMS oder E-Mail. Die Antworten werden auf dem Handy verschlüsselt, über den Briefkasten der Praxis abgeholt und kommen als PDF mit Akteneintrag in T2med. Auf Wunsch schickt der Patient Unterlagen mit (Impfpass, Entlassungsbericht, Medikamentenplan): als Foto oder PDF, nach Prüfung als eigenes Dokument in der Akte. Eigene Fragebögen aus Bausteinen, auch in mehreren Sprachen. Dazu 41 Scores für die Sprechstunde, ein Tablet im Wartezimmer (Fragebogen ohne Scannen) und eine anonyme Praxisbewertung mit Auswertung und Aushang. |
| [**Sono**](modules/sono/README.md) | 0.1.2-beta.2 | Ultraschall: Patient aus T2med auf die Warteliste des Sonogeräts (DICOM), Bilder als JPEG und Clips als MP4 zurück in den Netzwerkordner je Patientennummer, Befund aus Bausteinen mit vorgewähltem Normalbefund oder Vorbefund, Messwerte vom Gerät, Vergleich mit Voruntersuchungen, Leistungsziffern, Diagnosen und Procedere; PDF und Eintrag in die T2med-Akte. Kontrolltermin und Leistungen für Selbstzahler mit einem Klick an Kalender und Kasse. Anleitungen für gängige Geräte, Übernahme alter Bilderordner. |
| [**Doku**](modules/doku/README.md) | 0.1.1-beta.2 | Gespräch mit dem Patienten nach Einverständnis im Browser aufnehmen oder diktieren, als Text lesen (auf Wunsch nach Sprechern getrennt) und von der KI einen Entwurf mit Anamnese, Befund, Therapie und Prozedere schreiben lassen. Ein Mensch prüft und überträgt ihn mit einem Klick in die T2med-Akte; Aufgaben gehen mit einem Klick an den Empfang. KI im Praxisnetz oder extern, ab Werk aus. Neu, noch nicht im Praxisalltag erprobt. |
| [**Telefon**](modules/telefon/README.md) | 0.1.3-beta.3 | Eigene Telefonanlage (Asterisk) mit Leitungen, Telefonen und Warteschlange. Klingelt das Telefon am Arbeitsplatz, bietet der PC die Akte des Anrufers an. Einfaches Sprachmenü (1 Rezept/Überweisung, 2 Termin, 3 Praxis, 9 Fachpersonal; geschlossen mit Vertretung und Wiederöffnung) mit Ansagen und Wartemusik; aufgesprochene Anliegen (Rezept, Termin, Überweisung, Rückruf) werden auf dem Server als Text erkannt und als Vorgänge abgearbeitet, mit Rücksprache beim Arzt, Rückruf und SMS. SMS an Patienten aus T2med, Hausbesuche in die Akte schreiben, Rufgruppen, Anrufübersicht, Namen der Anrufer aus Praxis → Verzeichnis, Anrufstatistik ohne Nummern und Namen. Freiwillig KI-Zusammenfassung der Anliegen über die KI-Anbieter der Basis (je Aufgabe wählbar), auf Wunsch automatisch; auf Wunsch fragt die KI Anrufer im Gespräch nach dem Anliegen (sonst Ablauf wie bisher). |
| [**Dokumente**](modules/dokumente/README.md) | 0.1.2-beta.10 | Posteingang für Faxe, gescannte Post, E-Mail-Anhänge, KIM-Nachrichten und hochgeladene Dateien: leere Seiten entfernen, drehen, Text erkennen, verkleinern; eine KI (im Praxisnetz oder extern) schlägt Absender, Art, Zusammenfassung, Patient und Dringendes vor; einheitliche Namen nach einstellbaren Benennungsregeln (z. B. „FA Neurologie: …“); Aufgaben, Vorlage bei Ärztin oder Arzt (Vidieren), Ablage in der T2med-Akte mit Eintrag. **Fax senden** über die Leitung des Moduls Telefon: auf einen Faxdrucker drucken, Dateien hineinziehen oder ein Dokument aus dem Posteingang nehmen; Telefonbuch mit Favoriten, jeder Versuch im Bericht. **E-Mail an Patienten:** Dokument als ZIP oder PDF mit Passwort, Passwort per SMS oder Geburtsdatum. |
| [**Homepage**](modules/homepage/README.md) | 0.1.1-beta.3 | Mitteilungen auf die WordPress-Homepage: Urlaub mit Vertretung, Feiertage und Sonderöffnungen von selbst aus den Öffnungszeiten, dazu Impfstoff lieferbar oder freier Text; je Mitteilung ein- und ausschaltbar, mit Zeitraum und Ort (Leiste, Kasten, Fenster, Kurzcode). Öffnungszeiten-Karte (geöffnet/Mittagspause/geschlossen, Bereitschaftsdienst), Liste der Praxisurlaube der nächsten zwölf Monate, verschlüsselte Online-Anfrage (Rezept, Überweisungen, Sonstiges – auch mehreres auf einmal) ans Modul Telefon, Kacheln „Termin buchen“ mit dem Link der Praxis und „Feedback“, Knopf „Praxis bewerten“, offene Stellen mit verschlüsseltem Bewerbungsformular und Angaben für die Jobsuche und auf Wunsch Beiträge im Google-Unternehmensprofil. Plugin „Praxisherz-Hinweise“ für WordPress liegt bei. |
| [**Kalender**](modules/kalender/README.md) | 0.1.3-beta.3 | Akuttermine und weitere Terminarten für das Team: nächster freier Termin mit einem Klick, Tagesliste, Woche, Jahr, SMS ohne Anlass; auf Wunsch Online-Buchung, Buchen im Telefonmenü (je Terminart), Terminlink, Erinnerung (auch als automatischer Anruf), Warteliste und Anmelden am Eingang; Stichwort findet die Terminart; Reihen, Hinweise nach Alter und Versicherung; „Arzt fällt aus“ mit Telefonliste; Urlaub und Feiertage gelten von selbst |
| [**Auswertung**](modules/auswertung/README.md) | 0.1.1-beta.4 | Abrechnung aus T2med je Quartal (EBM, HZV, GOÄ) mit Vorjahr und Fachgruppe vergleichen, mit Warnfarben und einzelnen Grenzen; Zuschläge der KV und HZV-Pauschalen schätzen, die zehn Voraussetzungen der Vorhaltepauschale als Karte. Auf Wunsch (ab Werk aus) liest der Agent die Zahlen aus der T2med-Datensicherung, zeigt offene Fragen je Patient und per Klick in T2med die offenen Ziffern direkt am PC. EBM und GOÄ sind dabei; die Regeln der KVen für Hausärzte ebenso (außerhalb von Bayern und Baden-Württemberg ohne Zuschläge); HZV-Verträge aus 14 Bundesländern und die Regeln der KV Bayern kommen als Zusatzinhalte nach der Freischaltung; ohne Gewähr. |

Installation: https://praxisherz.de/hilfe/ (Schritt für Schritt) oder [docs/INSTALLATION.md](docs/INSTALLATION.md) (für die IT). Was an echten Geräten noch zu prüfen ist, steht in [docs/VM-TEST.md](docs/VM-TEST.md) und bei jedem Modul unter „Stand“.

![Praxisherz: Basis und Module](docs/screenshots/architektur.png)

## Datenschutz und Datensicherheit auf einen Blick

- **Lokal in der Praxis:** Praxisherz läuft als VM auf dem Server der Praxis. Kein Dienst muss aus dem Internet erreichbar sein; mit der
  Firewall (bei neuen Servern von Anfang an eingeschaltet) geht der Zugriff nur aus dem Praxisnetz (und auf Wunsch aus dem VPN der Praxis). Die Verbindung zu T2med läuft im Praxisnetz vom Praxisherz-Server zum T2med-Server der Praxis.
- **Geschützt im Haus:** TLS auch intern (eigenes Zertifikat der Praxis). Zugangsdaten sind nur für root und das jeweilige Modul lesbar, der Zugang zu T2med
  zusätzlich verschlüsselt. Telefon-Anliegen, Gespräche und Scores liegen verschlüsselt in der Datenbank des Moduls. Spracherkennung (Telefon), Texterkennung
  (Kasse, Dokumente) und die Übersetzung von Freitexten laufen auf dem Server.
- **KI nur, wenn Sie wollen:** Auf Wunsch gehen Texte und Aufnahmen an einen externen KI-Anbieter (IONOS, STACKIT, noirdoc oder OpenAI); ab Werk aus, nur nach
  Zustimmung des Admins. Mit einem eigenen KI-Server bleiben sie in der Praxis.
- **Getrennte Module:** jedes Modul mit eigenem Systembenutzer, eigenem Datenordner und eigener Datenbank; Rechte je Modul und Person;
  Admin-Konten mit Passkey oder Passwort, für das Passwort dringend empfohlen mit Code aus einer Authenticator-App (OTP); die App lässt sich zur Pflicht machen.
- **Briefkasten für Fragebögen:** Patienten füllen am Handy auf einer eigenen Subdomain der Praxis aus. Dort liegen keine Namen und keine
  Geburtsdaten; der Browser verschlüsselt die Antworten mit einem Schlüssel nur für diese Einladung, und nur der Praxisserver kann sie lesen. Der
  Praxisserver holt sie selbst ab (jede Minute), danach löscht der Briefkasten sie ([briefkasten/README.md](briefkasten/README.md)). Die
  Online-Anfrage der Homepage arbeitet genauso: WordPress speichert nur Geheimtext.
- **Nach außen nur, was die Praxis einschaltet:** SumUp bekommt Betrag und Rechnungsnummer bzw. Referenz, keine Patientendaten. E-Mail, SMS,
  Letterxpress, DeepL (nur für Sprachfassungen der Vorlagen in Fragebogen und Signatur), Google-Sprachausgabe (wahlweise, nur die festen Ansagetexte
  des Telefons), Lexware Office, KIM (Dokumente an andere Praxen), das Google-Unternehmensprofil (Öffnungszeiten und Mitteilungen), die Adresssuche Photon (Anschriften ohne Namen,
  für Entfernungen bei Hausbesuchen) und der Onlinespeicher werden nur genutzt, wenn die Praxis sie einträgt oder einschaltet. Rechnungen per E-Mail gehen als verschlüsseltes PDF (AES-256), das Passwort getrennt per SMS oder als Geburtsdatum.
- **Sicherung:** täglich verschlüsselt (restic, AES-256) auf den Netzwerkspeicher der Praxis, auf Wunsch zusätzlich getrennt verschlüsselt in einen
  Onlinespeicher mit Rechenzentrum in Deutschland; Passwort nur auf dem Server und auf dem ausgedruckten Schlüsselblatt.
- **Updates:** direkt von GitHub, mit Prüfsummen; Endversionen signiert, Beta-Versionen in der Regel nicht. Sicherung vor jedem Update, Rücksprung bei Fehlern. Ein Lizenzschlüssel ist nicht nötig.
- **Freischaltung:** Zuordnungsdatei und Zusatzinhalte (HZV-Verträge, Regeln der KV Bayern, Fragebögen, deren Text anderen gehört) gibt es nach persönlicher Freischaltung. Übertragen werden dabei nur die Angaben im Formular und beim Laden das Kürzel des Bundeslands, nie Patientendaten.

Ausführlich: Sicherheitskonzept in [docs/ARCHITEKTUR.md](docs/ARCHITEKTUR.md#sicherheitskonzept). Sicherheitslücke gefunden? Bitte vertraulich melden: [SECURITY.md](SECURITY.md).

## So sieht es aus

Alle Bilder zeigen erfundene Beispieldaten (Praxis Beispiel, example.org); neu erzeugen mit `bash scripts/bildschirmfotos.sh` ([Hinweise](docs/screenshots/README.md)).

**Eine Anmeldung für alle Module** – mit Passwort, Passkey oder Mitarbeiterkarte. Für Admins empfehlen wir zusätzlich einen Code aus einer Authenticator-App (OTP); unter Einrichtung → Sicherheit lässt er sich zur Pflicht machen.

![Anmeldung](docs/screenshots/anmelden.png)

**Startseite:** „Jetzt wichtig“, wer fehlt und wer wo arbeitet, und was zu tun ist – Aufträge und Nachrichten aus dem Team lassen sich gleich dort abhaken.

**Übersicht und Menü:** Die Seitenleiste von Praxisherz führt zu den Anwendungen und (für Admins) zu Praxis und Einrichtung; oben steht „Mein Konto“ mit dem Anmeldenamen. Die Suche darüber (Strg + K) findet Seiten und einzelne Einstellungen auch mit eigenen Worten, z. B. „Sichtschutz“ oder „Töne“; mit dem Recht auf das Verzeichnis auch Patienten (ab drei Buchstaben, mit Geburtsdatum) – Enter öffnet die Übersicht des Patienten. Die Anwendungen lassen sich per Ziehen sortieren, die Gruppen einklappen (gemerkt im Browser). Auch die Seiten der Module erscheinen im selben Rahmen.

![Start](docs/screenshots/start.png)

**Mein Konto:** Profil mit Avatar, Gruppen und Abmelden-Knopf (der Name lässt sich über den kleinen Stift ändern), E-Mail-Adresse (Bestätigung per Zahlencode), Passwort, Handynummer, Authenticator-App und Passkeys.

![Mein Konto](docs/screenshots/konto.png)

**Benutzer und Gruppen:** Jeder Benutzer hat ein Konto für ganz Praxisherz. Gruppen (voreingestellt: Admin, Arzt, MFA = Medizinische Fachangestellte) sind dauerhafte Rollen mit Rechten je Modul; beim Benutzer lassen sich einzelne Rechte abweichend erlauben oder entziehen. Die Module melden ihre Rechte selbst an.

![Benutzer](docs/screenshots/benutzer.png)

![Gruppen](docs/screenshots/gruppen.png)

**Einrichtung:** Der Überblick zeigt, was noch zu tun ist; nach einer Änderung des Servernamens stehen abhängige Punkte wieder rot („Erneut nötig“).

![Einrichtung](docs/screenshots/einrichtung.png)

**Zuständigkeiten:** Wer kümmert sich um DMP, Impfungen, Vorsorge oder Abrechnung, und wer vertritt? Die Person sieht ihre Listen auf der Startseite.

![Zuständigkeiten](docs/screenshots/zustaendigkeiten.png)

**Schutz prüfen:** Eine Liste unter Einrichtung → Sicherheit zeigt, was gut ist und was Sie ansehen sollten: Anmeldung der Admins, Verschlüsselung, Datensicherung, Updates, Löschfristen. Der Knopf daneben führt zur Einstellung.

![Schutz prüfen](docs/screenshots/schutz.png)

**Arbeitsplätze:** Ein Paket je PC richtet den Praxisherz-Agent ein (Windows-Setup mit einem Klick): Starter für T2med, Zertifikat, virtuelle Drucker und „Akte öffnen“. Ein Schlüssel gilt für alle Module; T2med startet damit Kasse, Signatur, Fragebogen, Sono und Telefon mit dem aktuellen Patienten. Den Agent gibt es für Windows, Mac und Linux; jeder Schritt steht eingeklappt auch zum Einrichten von Hand bereit. Auf dem T2med-Server liest er auf Wunsch nachts die Datensicherung für das Modul Auswertung. Für Handys und Tablets (z. B. Aufgaben, Bestellung per QR-Etikett) gibt es dort das Zertifikat `praxisherz-ca.crt` zum Herunterladen, mit Anleitung für Android und iPhone/iPad.

![Starter](docs/screenshots/starter.png)

**Öffnungszeiten:** Unter Praxis → Öffnungszeiten pflegt die Praxis (auch die MFA mit dem Recht „Öffnungszeiten pflegen“) Sprech- und Telefonzeiten, Urlaub, Fortbildung und Sonderöffnungen mit Vertretung je Zeitraum sowie die Feiertage des Bundeslands, einzeln an- und abwählbar. Homepage und Telefon übernehmen alles von selbst: Mitteilung auf der Homepage, Ansage mit Vertretung am Telefon. Der Kalender zeigt das ganze Jahr, dazu, wen die Praxis vertritt und wer im Team fehlt; eingetragen wird durch Überstreichen der Tage.

![Öffnungszeiten](docs/screenshots/zeiten.png)

![Feiertage](docs/screenshots/feiertage.png)

Der **ärztliche Bereitschaftsdienst** (jede Woche gleich, an Feiertagen oder einzelnen Tagen abweichend) steht ebenfalls dort; die Öffnungszeiten-Karte der Homepage zeigt ihn außerhalb der Sprechzeiten.

![Bereitschaftsdienst](docs/screenshots/bereitschaftsdienst.png)

**Recall (Praxis → Recall):** Patienten an Impfung, Vorsorge oder Kontrolle erinnern – vorgemerkt über eine Liste aus T2med oder einzeln, verschickt nach einem Klick oder auf Wunsch von selbst, nur mit Einwilligung und langsam über eine Warteliste mit einstellbarer Grenze. Meldet sich niemand, fasst der Recall einmal nach; in der Nachricht kann ein Link zu freien Terminen stehen. Jede Nachricht lässt sich mit einem Klick abbestellen.

**Vertretungspatient:** Wer nur zur Vertretung kommt, lässt sich in seiner Übersicht (Praxis → Verzeichnis) oder in der Auswertung mit einem Klick und einer Rückfrage markieren. Dann gibt es für ihn keine Vorschläge zu DMP, Recall und Chronikerziffer mit H; Termine, Rechnungen und Befunde gehen weiter. Dazu lässt sich angeben, ob er bei einem anderen Arzt in der HZV ist; die Auswertung warnt, wenn die HZV-Vertretung in T2med vergessen wurde.

![Recall](docs/screenshots/recall.png)

**Hausbesuche (Praxis → Hausbesuche):** Alle Besuche in einer Liste – heute, diese Woche, noch ohne Tag, Routine –, zusammengefasst nach Heim und Ort und in der Reihenfolge der Fahrt. Vorgemerkt mit einem Klick am Anliegen im Telefon, am Dokument oder in der Patientenübersicht. Dokumentation mit Textbausteinen, auch ohne Netz am Handy, mit einem Klick in die T2med-Akte. Medikationsplan und Impfliste, in T2med auf den Drucker „Hausbesuch“ gedruckt, stehen mit Datum am Besuch. Unterwegs am Handy abhaken, anrufen, die Karte öffnen (nur mit der Adresse, nie mit dem Namen) und der Anmeldung eine Aufgabe hinterlassen. Regelmäßige Besuche kommen von selbst wieder. Einschaltbar: Vorschläge für Ziffern (nur Vorschlag, der Arzt entscheidet), Entfernung mit Wegegeldzone und „Unterwegs“ – die Besuche von heute verschlüsselt am eigenen Handy, auch ohne Netz.

![Hausbesuche](docs/screenshots/hausbesuche.png)

Dieselbe Liste unterwegs am Handy:

<img src="docs/screenshots/hausbesuche-handy.png" alt="Hausbesuche am Handy" width="300">

**Patienten (Praxis → Verzeichnis):** Ein Verzeichnis für alle Module – Telefonbuch mit festen Nummern wie Apotheken und Labor, die Patienten aus einer Liste von T2med, Handy und E-Mail, dazu die Wünsche des Patienten für Rechnungen und Dokumente und die Einwilligung in den Versand per E-Mail. Ruft eine bekannte Nummer an, steht der Name am Telefon. „Wer darf Auskunft bekommen?“: Angehörige, Betreuer oder Pflegedienst mit Umfang und Gültigkeit eintragen, am Pad unterschreiben lassen oder das unterschriebene PDF hochladen; die Patientenkarte zeigt sie, und ruft eine dieser Personen an, steht am Telefon, für wen.

![Patienten](docs/screenshots/patienten.png)

**Patientenübersicht:** Ein Klick auf „Übersicht“ an der Patientenkarte zeigt alles, was in den Modulen zu diesem Patienten offen ist, was zuletzt war und die Notizen des Teams. Während eines Anrufs steht oben, dass er gerade am Telefon ist.

![Patientenübersicht](docs/screenshots/patientenuebersicht.png)

**Notfallruf an alle PCs:** „Notfall“ mit Ton oder „Leise“ bei einer Bedrohung, 1 Sekunde halten, auch am Sichtschutz. An den anderen PCs erscheint der Raum, am rufenden PC, wer kommt. Ersetzt nicht den Notruf 112.

![Notfallruf](docs/screenshots/notfallruf.png)

**Kalender:** Akuttermine, Blutabnahme und eigene Terminarten an einem Ort. Die Tagesliste zeigt, wer wartet, was frei ist und was auf der Homepage angeboten wird; online gebuchte Termine tragen die Marke „online“.

![Kalender-Tag](docs/screenshots/kalender-tag.png)

![Kalender-Woche](docs/screenshots/kalender-woche.png)

![Kalender-Jahr](docs/screenshots/kalender-jahr.png)

**Kalender – Termin vergeben:** „in 6 Wochen, vormittags“ anklicken, Zeit wählen, SMS geht mit. Der Anlass steht nie in der SMS.

![Termin vergeben](docs/screenshots/kalender-vergeben.png)

**Kalender – online buchen:** Patienten buchen einen freien Termin am Handy über die Homepage oder über einen Link der Praxis.

<img src="docs/screenshots/kalender-online-handy.png" alt="Termin am Handy buchen" width="300"> <img src="docs/screenshots/kalender-terminlink-handy.png" alt="Termin über einen Link der Praxis" width="300">

**Kalender – Warteliste:** Ist gerade nichts frei, wartet der Patient auf der Liste, vier Wochen, ein Jahr oder bis auf Weiteres. Wer am längsten wartet, steht oben, daneben die nächsten freien Zeiten. Ein Klick bietet eine davon per SMS an. Niemand verschwindet unbemerkt.

![Warteliste](docs/screenshots/kalender-warteliste.png)

**Kalender – Arzt fällt aus:** Alle betroffenen Termine auf einmal absagen, per SMS oder E-Mail; wer keine Handynummer hat, steht auf der Telefonliste mit freien Zeiten.

![Arzt fällt aus](docs/screenshots/kalender-ausfall.png)

![Telefonliste](docs/screenshots/kalender-telefonliste.png)

**Auswertung – Übersicht:** Umsatz, Fälle und Fallwerte über acht Quartale, geschätzt mit den Zuschlägen von KV und HZV, aus den Statistikdateien von T2med oder nachts aus dessen Datensicherung. „Abrechnung prüfen“ gibt es nur auf Wunsch (ab Werk aus): Dafür liest der Agent auf dem T2med-Server die Datensicherung. Hinweise und Beträge sind eine Hilfe; abgerechnet wird nur, was wirklich erbracht wurde.

![Auswertung-Übersicht](docs/screenshots/auswertung-start.png)

**Auswertung – Patienten:** Bei wem fehlt etwas, was passt nicht zusammen? Links die Liste, rechts die Frage mit Grund und Quelle. Die Seite „DMP“ zeigt, wer in diesem Quartal dran ist, und lädt ein oder setzt auf die Anrufliste. Auch das gibt es nur mit der Datensicherung von T2med (freiwillig, ab Werk aus).

![Auswertung-Patienten](docs/screenshots/auswertung-patienten.png)

![DMP: wer ist dran?](docs/screenshots/auswertung-dmp.png)

**Auswertung – Bescheide:** Abrechnungsnachweise der HZV und Honorarbescheide als PDF hineinziehen; Praxisherz stellt sie neben die eigene Rechnung und schlägt fehlende Werte vor.

![Bescheide](docs/screenshots/auswertung-bescheide.png)

**Auswertung – Vorhaltepauschale:** Jede der zehn Voraussetzungen mit Anteil, Schwelle und wie viele Leistungen noch fehlen, „knapp verfehlt“ farbig und mit einem Klick zu den Patienten. Daneben, wo die KV ihn zahlt (in Bayern die 97009), der Sicherstellungszuschlag mit seinen vier Bereichen. Alle Zahlen auf dem Bild sind erfunden.

![Vorhaltepauschale und Sicherstellungszuschlag](docs/screenshots/auswertung-vorhaltepauschale.png)

**Auswertung – Zuschläge:** Was KV und HÄVG selbst noch dazugeben (Vorhaltepauschale, NäPa, Laborbonus, Sicherstellungszuschlag, HZV-Pauschalen), je Posten mit Rechenweg und Quelle, nach Abzug der Verwaltungskosten mit Gesamtschätzung. Alle Zahlen auf dem Bild sind erfunden.

![Zuschläge und Pauschalen](docs/screenshots/auswertung-zuschlaege.png)

**Auswertung – Ziffern und Vergleich:** Jede Ziffer mit dem Vorjahr, dazu der Vergleich mit der Fachgruppe.

![Ziffern](docs/screenshots/auswertung-ziffern.png)

![Vergleich mit der Fachgruppe](docs/screenshots/auswertung-vergleich.png)

![Zahlen einlesen](docs/screenshots/auswertung-einlesen.png)

**Praxisaushang:** Zu Urlaub, Fortbildung und Schließungen entsteht aus einer Vorlage mit Platzhaltern ein Aushang als PDF, mit Vertretungspraxen und Notfallnummern; auf Wunsch druckt Praxisherz ihn einige Öffnungstage vorher von selbst.

![Praxisaushang](docs/screenshots/aushang.png)

**Anmelden mit Mitarbeiterkarte:** Karte auf den Leser am PC legen: angemeldet; Karte abnehmen: abgemeldet. Je nach Einstellung wird der Rechner gesperrt (sofort oder nach einer Frist) oder ein Sichtschutz deckt den Bildschirm ab. Einstellbar unter Einrichtung → Sicherheit → Karten; noch nicht mit echter Karte und echtem Leser geprüft.

![Mitarbeiterkarte](docs/screenshots/karten.png)

**Verbindungen:** Zugänge, die mehrere Module brauchen (E-Mail, KIM, SMS, Letterxpress, Übersetzung, KI-Anbieter, Ablage per SFTP oder SMB; T2med hat eine eigene Seite), werden einmal eingetragen; ein Modul bekommt nur die, die es anmeldet. SMS gehen über seven.io oder über ein eigenes Gerät mit SIM-Karte (altes Android-Handy oder USB-Stick: Huawei E3372-325 oder Quectel EC25); dann können Patienten auch antworten.

![Verbindungen](docs/screenshots/verbindungen.png)

**Kasse – Startseite:** Links die Rechnungen (offen, versandt, zurückgestellt; bezahlte unter „Ablage“) mit Suche nach Name oder Nummer; die neueste ist vorgewählt, Karte ist vorbelegt, ein Klick kassiert. „Zurückstellen“ blendet eine Rechnung aus der Liste aus, ohne sie zu drucken. Oben der Patient, daneben Rechnung und Zahlung; das „+“ öffnet die freie Eingabe für IGeL und GOÄ (Suche nach Ziffer oder Namen, auch ohne T2med-Rechnung). Aus T2med öffnet sich dieselbe Startseite mit dem Patienten in der Patientenkarte.

![Kasse](docs/screenshots/kasse-start.png)

**Kasse – Einstellungen:** Die Einrichtung zeigt links ihre Bereiche, Rotes zuerst, rechts immer nur einen Bereich; am Zahnrad der Startseite zeigt eine rote Zahl, wie viel noch offen ist.

![Kasse-Einstellungen](docs/screenshots/kasse-einstellungen.png)

**Kasse – Vorgänge:** Tag, Woche, Monat und Jahr mit Filtern, Abhaken in T2med und Excel-Liste für die Steuerberatung.

![Kasse-Vorgänge](docs/screenshots/kasse-vorgaenge.png)

**Der Weg einer Rechnung:** Der Aufruf aus T2med, das Drucken der Rechnung, die freie Eingabe (IGeL) und die Blutabnahme mit Zusatzwerten führen in die Kasse. Ist der Patient da, wird mit Karte, bar oder per Überweisung kassiert. Ist er nicht da, geht die Rechnung per Post über Letterxpress (auf Wunsch mit Duplikat) oder als verschlüsselte E-Mail mit Passwort per SMS – so, wie der Patient es im Fragebogen oder am Unterschriftenpad gewählt hat; auch mehrere Rechnungen auf einmal. Jede Rechnung landet zusätzlich als PDF im Netzwerkordner.

![Weg der Rechnung](docs/screenshots/weg-der-rechnung.png)

**Kasse – IGeL und GOÄ:** Leistungen ohne T2med-Rechnung kassieren; beim Anlegen einer Leistung genügt der Endpreis, der Faktor wird nach § 5 GOÄ errechnet.

![IGeL](docs/screenshots/kasse-igel.png)

![GOÄ-Rechner](docs/screenshots/kasse-goae.png)

**Kasse – Ablage im Netzwerkordner:** Rechnungen als PDF (bezahlte oder jede gedruckte) in einen Ordner auf dem Netzwerkspeicher, Unterordner wie `Rechnungen/{jahr}/{monat}` werden bei Bedarf angelegt.

![Kasse-Ablage](docs/screenshots/kasse-ablage.png)

**Kasse – Rechnung verschicken, wenn der Patient nicht da ist:** Eine Rechnung aus T2med geht per E-Mail als verschlüsseltes PDF (Passwort getrennt per SMS oder als Geburtsdatum) oder per Post über Letterxpress, auf Wunsch mit Duplikat. Der Weg lässt sich je Patient merken.

![Kasse-Versand per E-Mail](docs/screenshots/kasse-versand-mail.png)

![Kasse-Versand per Post](docs/screenshots/kasse-versand-post.png)

**Kasse – Sammelversand:** Offene Rechnungen anhaken und mit einem Knopf verschicken; jede geht den für ihren Patienten gemerkten Weg, vorher zeigt eine Rückfrage, wie viele per Post und per E-Mail gehen.

![Kasse-Sammelversand](docs/screenshots/kasse-sammelversand.png)

**Terminzettel:** Großer, lesbarer Zettel für den Bondrucker mit Kalender-QR-Code je Termin.

![Terminzettel](docs/screenshots/terminzettel.png)

**Signatur:** Patient oben (aus T2med oder per Namen), Dokument wählen, ans Pad am Arbeitsplatz senden. Links die offenen Vorgänge; liegt ein Dokument am Pad, zeigt die Live-Ansicht, was der Patient gerade sieht. Dokumente lassen sich vor und nach der Unterschrift drucken.

![Signatur-Vorgänge](docs/screenshots/signatur-vorgaenge.png)

**Signatur – Editor:** Dokumente aus Bausteinen (Text mit Platzhaltern wie `{{patient}}`, Patientendaten, Ankreuzfeld, Einzel- und Mehrfachauswahl, Aufzählung, Bild, Trennlinie, Seitenumbruch); rechts die Vorschau, wie das Pad das Dokument zeigt.

![Signatur-Editor](docs/screenshots/signatur-editor.png)

**Signatur – Einstellungen:** Pads je Arbeitsplatz (Suche im Netzwerk, Anleitung für das Servicemenü) und die Pad-Software von signotec (wird nicht mitgeliefert, Upload als ZIP).

![Signatur-Pads](docs/screenshots/signatur-pads.png)

![Signatur-Software](docs/screenshots/signatur-software.png)

**Qualitätsmanagement:** QM-Handbuch mit Ordnern, Tags und Suche nach Namensschnipseln. Dokumente entstehen im einfachen Editor (Überschriften, Listen, Checklisten, Tabellen, Bilder) oder aus Word-Dateien (z. B. den QEP-Mustern der KBV), werden vidiert, den MFA zur Kenntnis vorgelegt und von ihnen als gelesen bestätigt; nach „Gelesen“ und „Vidieren“ öffnet sich gleich das nächste Dokument. Wiedervorlage nach Prüffrist.

![QM-Lesemappe](docs/screenshots/qm-lesemappe.png)

![QM-Handbuch](docs/screenshots/qm-handbuch.png)

![QM-Dokument](docs/screenshots/qm-dokument.png)

![QM-Editor](docs/screenshots/qm-editor.png)

![QM-Import](docs/screenshots/qm-import.png)

Patientenbefragung im QM: Ergebnis nach Quartalen, Ziele mit Ampel, Maßnahmen:

![QM-Patientenbefragung](docs/screenshots/qm-befragung.png)

Kühlschrank im QM: Temperaturen kommen vom Messgerät per E-Mail oder als Datei, Abweichungen werden beantwortet, der Monatsnachweis entsteht von selbst:

![QM-Kühlschrank](docs/screenshots/qm-kuehlschrank.png)

Fehler, Beinahefehler und Beschwerden im QM: eintragen, besprechen, etwas ändern:

![QM-Fehler und Beschwerden](docs/screenshots/qm-fehlerbuch.png)

Teambesprechung im QM: Themen sammeln, gemeinsam mitschreiben, Aufgaben verteilen, das Protokoll entsteht nebenbei:

![QM-Teambesprechung](docs/screenshots/qm-besprechung.png)

**QM – Schwarzes Brett:** Mitteilungen ans Team mit „Gelesen“ und Ablaufdatum, Dateien und Videos dazu.

![QM-Schwarzes Brett](docs/screenshots/qm-brett.png)

**QM – Gefährdungsbeurteilung:** Gefährdungen mit Risiko, was schon getan ist und was noch zu tun bleibt.

![QM-Gefährdungsbeurteilung](docs/screenshots/qm-gefaehrdung.png)

**Aufgaben:** Wiederkehrende Aufgaben der Praxis zum Abhaken, auf Wunsch mit Messwert (z. B. Kühlschrank-Temperatur mit Sollbereich) und Notiz. Jede Person sieht auf „Meine Aufgaben“, was heute an ihrem Arbeitsplatz und in ihren Funktionen ansteht; die Team-Tafel zeigt alle Arbeitsplätze. Das Gerätebuch führt Wartungsintervalle, Fälligkeiten und Ansprechpartner. Unter „Bestellung“ melden alle per Kachel oder QR-Etikett, was leer wird; daraus entsteht je Lieferant die Bestellliste. Die Startseite von Praxisherz fasst zusammen, was in den Modulen ansteht.

![Aufgaben-Start](docs/screenshots/tasks-start.png)

![Aufgaben-Team](docs/screenshots/tasks-team.png)

![Aufgaben-Gerätebuch](docs/screenshots/tasks-geraete.png)

![Aufgaben-Bestellung](docs/screenshots/tasks-bestellung.png)

![Aufgaben-Vorrat](docs/screenshots/tasks-vorrat.png)

**Aufgaben – Abläufe:** Mehrschrittige Abläufe, die jedes Jahr oder Quartal wiederkommen (z. B. Grippeimpfstoff bestellen): Schritt für Schritt mit Zahlen, Rechnung und Fälligkeit. Andere starten Sie bei Bedarf je Patient, etwa „EU-Abkommen (EHIC)“ für Patienten mit europäischer Krankenversicherung oder „Pflegeheim: Erstkontakt im Quartal“ und „Pflegeheim: Verlauf im selben Quartal“ zur Abrechnung von Heimbesuchen oder „Hausbesuch durch NäPa, VERAH oder MFA“ für Besuche ohne Arzt, mit und ohne HZV.

![Aufgaben-Abläufe](docs/screenshots/tasks-ablaeufe.png)

**Aufgaben – Wochenraster:** Je Arbeitsplatz festlegen, welche Aufgaben an welchem Wochentag vormittags, nachmittags oder ganztags anstehen – per Ziehen in der gewünschten Reihenfolge, als Pflicht oder optional; ein Tag lässt sich auf andere Tage übernehmen.

![Aufgaben-Wochenraster](docs/screenshots/tasks-raster.png)

**Personal:** Je Person eine Akte mit Vertragsständen, Gehalt nach Tarif, Fortbildungen, Gesprächen und Dokumenten. Die Fristenliste zeigt, was ansteht; jede Person sieht unter „Meine Zeit“ nur ihre eigenen Daten. Dazu Zeiterfassung mit Stempeluhr (Korrekturen der laufenden Woche gelten sofort, ältere gibt die Praxisleitung frei), Urlaub mit Stundenkonto und der Dienstplan, der bei zu kurzer Ruhezeit und zu langen Tagen oder Wochen warnt – auch vor dem Bestätigen eines Tauschs.

![Personal-Team](docs/screenshots/personal-team.png)

![Personal-Fristen](docs/screenshots/personal-fristen.png)

![Personal-Start](docs/screenshots/personal-start.png)

![Personal-Zeiten](docs/screenshots/personal-zeiten.png)

![Personal-Urlaub](docs/screenshots/personal-urlaub.png)

![Personal-Dienstplan](docs/screenshots/personal-dienstplan.png)

**Personal – Bewerbungen und Lehrpraxis:** Bewerbungen von der Homepage oder von Hand, mit Vorlagen für jeden Schritt von der Eingangsbestätigung bis zur Zusage. Die Lehrpraxis zeigt Blockpraktikum, Famulatur und PJ als Jahreskalender mit freien Wochen und Anfragen.

![Personal-Bewerbungen](docs/screenshots/personal-bewerbungen.png)

![Personal-Lehrpraxis](docs/screenshots/personal-lehrpraxis.png)

**Personal – Verbandbuch:** Unfall im Team eintragen, die nächsten Schritte abhaken, bei Bedarf ausdrucken. Jede Person sieht nur ihre eigenen Einträge; nach fünf Jahren werden sie von selbst gelöscht.

![Personal-Verbandbuch](docs/screenshots/personal-verbandbuch.png)

**Fragebogen:** Patienten füllen Fragebögen am eigenen Handy aus – ein Abschnitt je Seite, Unterschrift mit dem Finger. Die Praxis gibt den QR-Code mit einem Klick aus (Bondrucker, Unterschriftenpad, SMS oder E-Mail); die Antworten sind auf dem Handy verschlüsselt und kommen als PDF mit Akteneintrag in T2med. Eigene Fragebögen entstehen aus Bausteinen, mit Folgefragen, Punktwerten und Sprachfassungen.

![Fragebogen](docs/screenshots/fragebogen-start.png)

![Fragebogen-Editor](docs/screenshots/fragebogen-editor.png)

So sieht der Patient den Fragebogen am Handy:

<img src="docs/screenshots/fragebogen-handy.png" alt="Fragebogen am Handy" width="300">

**Warnzeichen:** Kreuzt ein Patient etwas an, das nicht warten kann, steht der Fragebogen rot ganz oben, bis ihn jemand gesehen hat.

![Fragebogen-Warnzeichen](docs/screenshots/fragebogen-warnzeichen.png)

**„Stimmen Ihre Daten?“ am Tablet:** Handynummer und E-Mail prüfen lassen, Einwilligung in Nachrichten gleich unterschreiben.

![Daten prüfen am Tablet](docs/screenshots/fragebogen-tablet.png)

**Geri-Assessment:** Barthel-Index, Aufstehen und Gehen, Stürze und Uhrentest in einem. Mit einem Klick aus der Akte offen, vom letzten Mal vorbelegt, mit einem Klick bestätigt und als Eintrag in der Akte.

![Geri-Assessment](docs/screenshots/fragebogen-geri.png)

**Scores:** Für die Sprechstunde – Score suchen, ausfüllen, das Ergebnis rechnet mit; Verlauf je Patient, Ablage als Akteneintrag in T2med. 41 Scores sind mitgeliefert, aber ausgeschaltet (ohne Gewähr; erst prüfen, dann einschalten); zehn weitere, deren Text anderen gehört, kommen mit den Zusatzinhalten; eigene legt die Praxis im Editor an oder übernimmt sie als Datei.

![Scores](docs/screenshots/fragebogen-scores.png)

**Sono** – links die Untersuchungen, rechts der Befund als kurze Übersicht je Organ (Normalbefund vorgewählt, Messwerte vom Gerät), Bilder als Streifen oder Spalte, Knöpfe in einer festen Leiste oben.

![Sono](docs/screenshots/sono-start.png)

**Sono: Muster-Befund** – so sieht das fertige PDF aus (Sonographie Abdomen, Layout C, erfundene Daten; [als PDF](docs/beispiele/sono-befund-abdomen.pdf)).

![Sono-Befund](docs/screenshots/sono-befund.png)

**Sono: Vergleich** – die Voruntersuchung mit Befund, Messwerten und Bildern direkt über dem heutigen Befund.

![Sono-Vergleich](docs/screenshots/sono-vergleich.png)

**Sono: Gerät einrichten** – die Werte für das Sonogerät und die Anleitung je Hersteller.

![Sono-Geräte](docs/screenshots/sono-geraete.png)

**Sono: Bausteine** – links die Abschnitte, rechts die Bausteine des gewählten Abschnitts als Tabelle.

![Sono-Bausteine](docs/screenshots/sono-bausteine.png)

**Telefon – Startseite „Anliegen“:** Links die Anliegen, rechts das gewählte mit Patient, Aufnahme zum Anhören, Text und KI-Zusammenfassung; die Hauptschritte (Zurückrufen, SMS schreiben, Erledigt) stehen als Knöpfe darüber, Akteneintrag und Bearbeitung daneben. Fehlt heute jemand, übernimmt man seine Anliegen mit einem Klick. Anrufer sprechen im Sprachmenü ihr Anliegen auf; die Spracherkennung (Whisper, auf dem Server) macht daraus eine Karte mit Name, Geburtsdatum, Rückrufnummer und Anliegen. Reiter Neu, In Arbeit, Beim Arzt und Später, darunter die Ablage mit Erledigt, Papierkorb und Spam. Die Vorgänge liegen verschlüsselt auf dem Server, die Tonaufnahme lässt sich 14 Tage anhören.

![Telefon-Vorgänge](docs/screenshots/telefon-vorgaenge.png)

**Telefon – „SMS: Rezept ist fertig“:** Bei einem Rezeptwunsch schickt ein Klick die fertige Nachricht und erledigt das Anliegen; der Text steht vorher darunter.

![SMS: Rezept ist fertig](docs/screenshots/telefon-rezept.png)

**Telefon – Statistik:** Anrufe je Tag, gewählte Anliegen, angenommene Anrufe und Wartezeit, dazu die Zeiten, in denen am meisten angerufen wird. Gespeichert werden nur Zeitpunkte und Anliegen, keine Nummern oder Namen.

![Telefon-Statistik](docs/screenshots/telefon-statistik.png)

**Telefon – Anlage:** Zustand der Anlage, Leitungen der Anbieter und Telefone der Praxis (mit automatischer Einrichtung für Snom-Telefone), Warteschlange, Rufgruppen, Sprachmenü mit Ansagen (Sprachausgabe auf dem Server) und Wartemusik. Ruft eine Nummer aus dem Verzeichnis an, steht der Name am Telefon, und die Akte öffnet sich mit einem Klick am Arbeitsplatz.

![Telefonanlage](docs/screenshots/telefon-anlage.png)

**Telefon – Einstellungen:** Links die Bereiche, rechts immer nur einer. Der Sprachablauf zeigt den Weg eines Anrufs als Kette von Bausteinen.

![Telefon-Einstellungen](docs/screenshots/telefon-einstellungen.png)

![Telefon-Sprachablauf](docs/screenshots/telefon-sprachablauf.png)

**Telefon – Anrufe:** Wer wartet, wer telefoniert, welches Telefon klingelt – mit Namen aus dem Verzeichnis und „Akte“, darunter die letzten Anrufer; eine Nummer wählt man per Klick über das eigene Telefon.

![Telefon-Anrufe](docs/screenshots/telefon-anrufe.png)

**Fenster „Anruf“ am PC:** Der Praxisherz-Agent zeigt, wer gerade anruft und wer zuletzt angerufen hat; Annehmen, Auflegen, Akte und Übersicht mit einem Klick (Bild: Fenster unter Linux).

<img src="docs/screenshots/telefon-anruf.png" alt="Fenster Anruf am PC" width="480">

**Telefon – Rufgruppen:** Welche Telefone bei Taste 1 (Normal) und Taste 9 (ROT: Krankenhäuser, Rettungsdienst, Kollegen) klingeln; ein Klick meldet ein Telefon an oder ab.

![Telefon-Rufgruppen](docs/screenshots/telefon-rufgruppen.png)

**Telefon – Tasten und Kurzwahlen:** Die Funktionstasten der Snom-Telefone belegen Sie für alle Telefone gemeinsam oder je Telefon: Lampe einer Nebenstelle, Kurzwahl, Warteschlange an/ab, „Bitte nicht stören“, Rufumleitung, Anruf heranholen und Parkplätze.

![Telefon-Tasten](docs/screenshots/telefon-tasten.png)

**Fax senden (Modul Dokumente):** Am PC auf einen Faxdrucker (vFax1 …, auch mit fester Nummer, z. B. „Labor“) drucken, Dateien in die Seite ziehen oder ein Dokument aus dem Posteingang nehmen. Links stehen alle Faxe vom Entwurf bis zum gesendeten, in der Mitte das Dokument, rechts die Empfänger aus dem Verzeichnis der Praxis (Favoriten als Knopf) und jeder Versuch mit Ergebnis. Empfangene Faxe kommen in den Posteingang.

![Fax senden](docs/screenshots/dokumente-ausgang.png)

**Dokumente – Posteingang:** Faxe, Scans und Anhänge mit Zusammenfassung der KI, Markierungen im Dokument und dem, was zu tun ist. Fehlt heute jemand, steht oben „fehlt heute“ mit der Zahl der Aufgaben – „Ich übernehme“ holt sie mit einem Klick, ärztliche Vorlagen nur an die Vertretung.

![Dokumente-Posteingang](docs/screenshots/dokumente-start.png)

**Dokumente – Lesemodus:** Das Dokument über das ganze Fenster, zwei Seiten nebeneinander; oben Patient, „Dringend“ und die Zusammenfassung. Pfeiltasten blättern zum nächsten Dokument, Enter bestätigt „Gesehen und weiter“.

![Dokumente im Lesemodus](docs/screenshots/dokumente-lesen.png)

**Dokumente – auf dem Fax antworten:** Die Antwort steht direkt auf dem Fax und geht mit einem Klick zurück.

![Antwort auf dem Fax](docs/screenshots/dokumente-antwort.png)

**Dokumente – Befund mitteilen:** Dem Patienten Bescheid geben, per SMS oder E-Mail mit festen Texten ohne Befund.

![Befund mitteilen](docs/screenshots/dokumente-mitteilen.png)

**Dokumente – Anfragen mit Frist:** Anfragen von Kasse, Versicherung oder Amt mit dem Tag, bis zu dem sie beantwortet sein müssen.

![Anfragen mit Frist](docs/screenshots/dokumente-fristen.png)

**Dokumente – E-Mails:** Alle E-Mails der Praxis in Ordnern, mit Vorschlag der KI zum Einsortieren.

![E-Mails mit Ordnern](docs/screenshots/dokumente-emails.png)

**Dokumente – Merkblätter:** Eigene Merkblätter drucken oder dem Patienten per E-Mail oder SMS schicken.

![Merkblätter](docs/screenshots/dokumente-merkblaetter.png)

**Doku:** Gespräch aufnehmen oder diktieren, den Entwurf prüfen und in die Akte geben; Aufgaben gehen an den Empfang.

![Doku-Gespräch](docs/screenshots/doku-gespraech.png)

![Doku-Aufgaben](docs/screenshots/doku-aufgaben.png)

**Homepage:** Mitteilungen auf die WordPress-Homepage der Praxis schicken: Impfstoff lieferbar oder freier Text. Urlaub mit Vertretung, Feiertage und Sonderöffnungen kommen von selbst aus Praxis → Öffnungszeiten (die Vertretungspraxen stehen nur dort). Jede Mitteilung lässt sich ein- und ausschalten, hat einen Zeitraum und erscheint wahlweise als Leiste oben, Kasten auf der Startseite, Fenster beim Öffnen oder an der Stelle eines Kurzcodes. Vorschau beim Tippen; in WordPress zeigt das mitgelieferte Plugin „Praxisherz-Hinweise“ die Mitteilungen an.

![Homepage-Mitteilungen](docs/screenshots/homepage-mitteilungen.png)

**Homepage – Öffnungszeiten:** Eine Karte für die Homepage (`[praxisherz_oeffnungszeiten]`) zeigt immer die Sprechzeiten aus Praxis → Öffnungszeiten und darüber, ob die Praxis gerade geöffnet hat, Mittagspause macht oder wann sie wieder öffnet. Außerhalb der Sprechzeiten steht der gerade zuständige ärztliche Bereitschaftsdienst (gepflegt unter Praxis → Öffnungszeiten), bei Urlaub die Vertretung.

![Homepage-Öffnungszeiten](docs/screenshots/homepage-oeffnungszeiten.png)

**Homepage – Online-Anfrage:** Patienten wählen auf der Homepage Rezept, Überweisung oder Sonstiges – auch mehreres auf einmal –, dazu „Termin buchen“ mit dem Link der Praxis. Der Browser verschlüsselt die Anfrage (X25519 und ML-KEM-768), WordPress speichert nur Geheimtext. Der Praxisserver holt sie ab; im Modul Telefon steht sie als **eine** Karte „Homepage · Mehrere Anliegen“ mit den Anliegen einzeln zum Abhaken, mit Rückruf, SMS und Akteneintrag.

![Homepage-Online-Anfrage](docs/screenshots/homepage-anfrage.png)

![Telefon-Online-Anfrage](docs/screenshots/telefon-anfrage.png)

**Homepage – Stellen und Bewerbungen:** Offene Stellen und Plätze für Studierende aus dem Modul Personal erscheinen als Liste auf der Homepage, mit Formular für die Bewerbung; verschlüsselt wie die Online-Anfrage.

![Stellenliste auf der Homepage](docs/screenshots/homepage-stellen.png)

![Bewerbungsformular auf der Homepage](docs/screenshots/homepage-bewerbung.png)

**E-Mails von Patienten als Anliegen:** Ein E-Mail-Postfach der Praxis (Zugang unter Einrichtung → Verbindungen → E-Mail, in Dokumente der Haken „als Anliegen“) erscheint im Telefon neben Anrufen und Online-Anfragen: Text ohne anklickbare Verweise, Spam im eigenen Reiter, Patient über die E-Mail-Adresse vorgeschlagen, Antwort per E-Mail mit der Signatur der Praxis, Anhänge mit einem Klick in den Posteingang von Dokumente.

![Telefon-E-Mail-Anliegen](docs/screenshots/telefon-email.png)

**Updater:** Updates je Modul und Basis direkt von GitHub (Kanal stabil oder beta), mit Prüfsummen; Endversionen signiert, Beta-Versionen in der Regel nicht. Sicherung vor dem Update, automatischer Rücksprung bei einem Fehler. Die Datensicherung läuft verschlüsselt auf den Netzwerkspeicher und auf Wunsch zusätzlich in einen Onlinespeicher mit Rechenzentrum in Deutschland. Kein Update, solange z. B. eine Kartenzahlung läuft.

![Updates](docs/screenshots/updates.png)

- Architektur und Sicherheitskonzept: [docs/ARCHITEKTUR.md](docs/ARCHITEKTUR.md)
- Installation Schritt für Schritt, ohne Fachsprache: https://praxisherz.de/hilfe/, dieselbe Hilfe steht im Programm unter „Hilfe“ (Quelltexte: [core/hilfe](core/hilfe))
- Installation für die IT: [docs/INSTALLATION.md](docs/INSTALLATION.md)
- Eigener KI-Server mit Grafikkarte: ebenfalls in der Hilfe
- Briefkasten für Fragebögen (eigene Subdomain der Praxis): [briefkasten/README.md](briefkasten/README.md)
- Schnittstelle für Module: [docs/MODUL-SCHNITTSTELLE.md](docs/MODUL-SCHNITTSTELLE.md), Format [docs/MODULE-TOML.md](docs/MODULE-TOML.md)
- Mitmachen: [CONTRIBUTING.md](CONTRIBUTING.md), Arbeitsregeln: [AGENTS.md](AGENTS.md); Beispielrechnung aus T2med (erfunden): [modules/kasse/tests/fixtures](modules/kasse/tests/fixtures/README.md)
- Freischaltung, Zusatzinhalte und Zuordnungsdatei: [docs/LIZENZ.md](docs/LIZENZ.md), [lizenzserver/README.md](lizenzserver/README.md)

Plattform: Ubuntu Server 26.04 LTS (aktuelles Abbild, derzeit 26.04.1) in einer VM: mindestens 2 Kerne, 4 GB Arbeitsspeicher, 30 GB Festplatte;
empfohlen 4 Kerne, 8 GB, 200 GB. Zum Installieren mit der Start-ISO sind 8 GB Arbeitsspeicher nötig. Download als fertige VM (OVA bzw. Hyper-V) oder als Start-ISO: **https://download.praxisherz.de** (nur aus `main` gebaut).

Lizenz: [MIT](LICENSE). Ausnahmen bei fremden Teilen und Inhalten: [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

Release-Schlüssel (Fingerabdruck SHA-256, siehe [docs/RELEASE-ABLAUF.md](docs/RELEASE-ABLAUF.md)):

- Hauptschlüssel (2027): `209ddb09346a031fda3397b1c7b2aebe203ef4cfe4aeb1c1461b1b15086467ff`
- Reserveschlüssel (2027): `a10c516b0323692e34e65e3e877490bf6b6f8399e9b8d4d2b549eb81b16f92bb`
