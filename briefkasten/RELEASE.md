# Briefkasten für Fragebögen – Release-Notizen

## 0.1.2-beta.2

- **Dokumente hochladen:** Patienten schicken mit dem Fragebogen Fotos und PDF mit, schon auf dem Handy verschlüsselt und in Teilen unter 1 MB. Der Praxisserver holt sie ab, danach werden sie gelöscht; nie abgesendete nach einem Tag.
- Braucht freien Platz auf dem Webspace: bis zu 48 MB je Einladung und 1 GB insgesamt, in der Regel nur für ein bis zwei Minuten.
- **Von Hand:** diese Fassung auf den Webspace laden, dann das Modul Fragebogen 0.1.3-beta.2 einspielen. Nur in Chromium und mit einem Testserver geprüft, nicht auf einem echten Webspace.

## 0.1.2-beta.1

- Auch bei Fragen mit mehreren Antworten kann eine schon gewählt sein: „Nein, danke“ bei den Zusatzwerten zur Blutabnahme. Wählt der Patient alles wieder ab, gilt sie wieder.
- Lange Antworten sind besser zu lesen: Name und Preis stehen fett oben, die Erklärung kleiner darunter. Nur in Chromium geprüft.

## 0.1.1

- Mit dieser Fassung zeichnet das Unterschriftenfeld auch Verlauf und Tempo auf, verschlüsselt wie die Antworten. Im Modul Fragebogen ist das ab Werk an und lässt sich abschalten (Einstellungen → Strichverlauf der Unterschrift).
- Am Feld steht kein Hinweis darauf. Nehmen Sie den Verlauf vor dem Hochladen in die Datenschutzinformation Ihrer Praxis auf oder schalten Sie ihn ab.
- Ältere Fassungen laufen weiter und zeichnen nichts auf (0.1.0) oder zeigen den Hinweis noch (0.1.1-beta). Nur in Chromium geprüft.

## 0.1.1-beta.5

- „Stimmen Ihre Daten?“ am Tablet: ohne den Satz zum Strichverlauf, das Unterschriftenfeld ist wieder so groß wie vorher.

## 0.1.1-beta.4

- „Stimmen Ihre Daten?“ am quer gehaltenen Tablet: Der Hinweis zum Strichverlauf steht neben dem Unterschriftenfeld. So passt mit jeder geprüften Schrift alles auf eine Seite, quer und hochkant.

## 0.1.1-beta.3

- „Stimmen Ihre Daten?“: Mit dem Hinweis zum Strichverlauf passt am quer gehaltenen Tablet auch mit breiter Schrift alles auf eine Seite.

## 0.1.1-beta.2

- „Stimmen Ihre Daten?“ am Tablet: Hat die Praxis es eingeschaltet, geht zur Unterschrift auch ihr Verlauf verschlüsselt mit, und ein Satz am Feld weist darauf hin. Nur in Chromium geprüft.

## 0.1.1-beta.1

- Hat die Praxis es eingeschaltet, zeichnet das Unterschriftenfeld auch Verlauf und Tempo auf und weist darauf hin. Der Verlauf geht wie die Antworten verschlüsselt an die Praxis; auf dem Webspace ist er nicht lesbar.
- Ohne diese Einstellung ändert sich nichts. Ältere Fassungen laufen weiter und zeichnen nichts auf. Nur in Chromium geprüft.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.35. Wer diese Fassung schon auf dem Webspace hat, muss nichts tun.

## 0.1.0-beta.35

- Große Schrift am Handy: Lange Wörter in den Antworten brechen um, die Seite wird nicht mehr breiter als der Bildschirm.

## 0.1.0-beta.34

- **Robuster:** Unsinnige Anfragen aus demselben WLAN halten Tablets, Abgleich und das Öffnen von Fragebögen nicht mehr auf. Fehlversuche beim SMS-Code zählen auch nach einem erneuten Abgleich weiter.
- Strengere Sicherheitsregeln für den Browser. Unerwartete Eingaben bekommen immer eine klare Antwort. Grenzen für Umfang und Anzahl ergänzt.
- Die Datenbank im Ordner `daten` bekommt einen zufälligen Namen (`briefkasten-….sqlite`). Der Briefkasten benennt sie beim ersten Aufruf selbst um; Sie müssen nichts tun.
- Hinterlässt eine veränderte Seite etwas im Browser eines Geräts, räumt der Briefkasten es beim nächsten Aufruf weg.
- README: am sichersten ein eigenes Abonnement für den Briefkasten, und was zu tun ist, wenn die Prüfung eine Veränderung meldet.
- Passt zu älteren Fassungen des Moduls Fragebogen und umgekehrt. **Bitte zuerst Praxisherz, dann den Webspace aktualisieren**, sonst steht dort bis zum nächsten Update „nicht vergleichbar“.
- Nur mit Tests und lokal in Chromium geprüft, nicht auf einem echten Webspace und nicht mit Safari oder iPad.

## 0.1.0-beta.33

- **Behoben:** Bei sehr großer Schrift am Handy konnte ein langes Wort wie „Gesundheitsuntersuchung“ die Seite breiter machen als den Bildschirm. Es bricht jetzt um. Diese Fassung ist freiwillig, alles andere läuft auch mit der bisherigen.

## 0.1.0-beta.32

- **Tablet verbinden:** Der QR-Code gilt nur einmal und 60 Minuten. Das Tablet denkt sich danach ein eigenes Geheimnis aus, das der Briefkasten nicht lesen kann. Schon verbundene Tablets laufen weiter.
- Passt zu älteren Fassungen des Moduls Fragebogen; dann gilt der bisherige Code.
- **Muss auf dem Webspace aktualisiert werden**, damit neue Codes nur einmal gelten. Nicht auf einem echten iPad oder Webspace geprüft.

## 0.1.0-beta.31

- **Tablet:** Nutzen mehrere Geräte denselben Koppel-Code, erfährt es die Praxis, auch bei wechselnden Gerätekennungen. Der Code steht nicht mehr in der Adresszeile, sobald ein Patient das Tablet benutzt.
- Löschfristen gelten auch, wenn der Praxisserver längere Zeit aus ist. Nach 14 Tagen ohne Abgleich nehmen feste Links und die Bewertung nichts Neues mehr an; danach geht es von selbst weiter.
- Grenzen gegen massenhaftes Absenden verbessert.
- Die Einrichtung bricht mit einer Erklärung ab, wenn die Subdomain auf den falschen Ordner zeigt.
- **Muss auf dem Webspace aktualisiert werden.** Nicht auf einem echten iPad oder Webspace geprüft.

## 0.1.0-beta.30

- **Fragebögen liegen nur noch verschlüsselt auf dem Webspace:** Titel und Fragen einer Einladung öffnet erst der Browser, mit dem Link. Kennt die Praxis das Geburtsdatum, fragt die
  Seite zuerst danach und zeigt den Bogen erst, wenn es stimmt. Schon verschickte Einladungen gelten weiter.
- Hat die Praxis das Geburtsdatum geändert, nachdem der Patient am Handy angefangen hat, sagt die Seite, warum er von vorn beginnt. Kann ein Browser den Bogen nicht öffnen, steht das
  da, mit dem Rat, die Praxis anzurufen oder einen anderen Browser zu nehmen.
- **Muss auf dem Webspace aktualisiert werden.** Nicht auf einem echten Webspace, Handy oder Tablet geprüft.

## 0.1.0-beta.29

- Kurzfragebögen vor dem Rückruf: Tippt der Patient ein Warnzeichen an, steht sofort darunter, was zu tun ist, mit Anrufknopf 112 oder 116117, auch in der Übersicht und nach
  dem Absenden. „Nichts davon“ wählt die anderen Antworten ab.
- **Muss auf dem Webspace aktualisiert werden.** Mit einem älteren Briefkasten verschickt Praxisherz keine Kurzfragebögen. Nicht auf einem echten Webspace oder Handy geprüft.

## 0.1.0-beta.28

- „Daten prüfen“ passt am quer gehaltenen Tablet wieder auf eine Seite.

## 0.1.0-beta.27

- Bei sehr großer Schrift am Handy brechen lange Antworten („Schilddrüsenerkrankung“) um, statt über den Rand zu ragen.

## 0.1.0-beta.26

- Bögen mit der Einstellung „Studierende duzen“ (Anmeldung zur Lehrpraxis) zeigen die festen Hinweise in Du-Form. Braucht Fragebogen 0.1.0-beta.104.
  **Muss auf dem Webspace aktualisiert werden**, sonst bleibt es dort beim „Sie“.

## 0.1.0-beta.25

- **Ein Abschnitt je Seite:** Fragen eines Abschnitts stehen beisammen, Nachfragen klappen unter ihrer Frage auf, am Tablet stehen kurze Fragen in zwei Spalten.
  Oben „Schritt 3 von 8“ statt „Frage 7 von 35“. Fehlt etwas, steht der Hinweis an jeder betroffenen Frage. Enter springt ins nächste Feld, nach einer
  Wahl holt die Seite die nächste offene Frage ins Bild. Unterschrift, Zeichnung und lange Texte bleiben für sich.
- Bögen ohne Abschnitte zeigen wie bisher eine Frage je Bildschirm. Aus der Übersicht geöffnete Abschnitte führen mit „Weiter“ gleich dorthin zurück.
- „Weiter“ bleibt am Tablet immer sichtbar. **Muss auf dem Webspace aktualisiert werden.** In Chromium in fünf Bildschirmgrößen geprüft, nicht auf
  echten Geräten.

## 0.1.0-beta.24

- Über jeder Frage steht der Name des Abschnitts (z. B. „Medikamente und Allergien“), ebenso in der Übersicht vor dem Absenden. In anderen Sprachen nur,
  wenn er übersetzt ist. Braucht Fragebogen 0.1.0-beta.101. **Muss auf dem Webspace aktualisiert werden**, sonst fehlen nur diese Namen.

## 0.1.0-beta.23

- Neue Seite „Kontakt und Einwilligungen“ in Fragebögen (elf Sprachen) mit „Ja, mit allem einverstanden“; bei festen Links wird eine schon angegebene
  E-Mail-Adresse oder Handynummer nicht noch einmal gefragt.
- „Stimmen Ihre Daten?“ am Tablet: Der Knopf „Ja, mit allem einverstanden“ beantwortet alle offenen Fragen mit einem Tipp (bei Privatpatienten auch
  Rechnungen per E-Mail). Nichts ist vorangekreuzt, ein „Nein“ bleibt, die Abrechnung über die PVS wird immer eigens gefragt.

## 0.1.0-beta.22

- **Erinnerungen abbestellen** (Seite `/a/<Kennung>`): Ein Klick auf den Link genügt, „War ein Versehen“ nimmt es zurück; dazu der Knopf „Abbestellen“ im
  Mailprogramm. Der Briefkasten kennt dabei weder Namen noch Anlass. Nur Abrufen ohne sichtbare Seite (Virenscanner) bestellt nichts ab.
  **Muss auf dem Webspace aktualisiert werden**, sonst verschickt der Recall nichts.

## 0.1.0-beta.21

- „Stimmen Ihre Daten?“ am Tablet: „Wie sind Sie versichert?“, solange es die Praxis nicht weiß; nach „Privat“ erscheinen Rechnungsweg und
  Verrechnungsstelle. **Muss auf dem Webspace aktualisiert werden.**

## 0.1.0-beta.20

- **Schon erteilte Einwilligungen** und der gespeicherte Rechnungsweg stehen im Fragebogen nur als Zustand mit „Ändern“ (elf Sprachen); „Weiter“ genügt.
- **„Stimmen Ihre Daten?“ am Tablet:** Einwilligung in die Abrechnung über die Verrechnungsstelle mit vollem Text und Unterschrift.

## 0.1.0-beta.19

- **Am Ende jedes Fragebogens** wird die anonyme Bewertung der Praxis angeboten (elf Sprachen, die Bewertung selbst ist auf Deutsch), auch am Tablet und bei
  festen Links. Nur solange die Bewertung geöffnet ist; vom Bogen geht nichts mit.

## 0.1.0-beta.18

- **Neue Bausteine:** „Rauchen“, „Größe und Gewicht“ und „Auf Bild zeichnen“ (Finger, Stift oder Maus, Farben mit Bedeutung, Rückgängig), feste Texte in
  elf Sprachen; Skala mit großen Feldern. Ein Doppeltipp überspringt keine Frage mehr, vor dem Absenden werden alle Pflichtfragen noch einmal geprüft.
- **„Stimmen Ihre Daten?“ am Tablet der Praxis** (`/d/<Kennung>`, `daten.js`, `daten.css`): Handynummer, E-Mail, Rechnungsweg und offene Einwilligungen auf
  einer Seite. Der Briefkasten kennt keine dieser Angaben. Nimmt die Praxis den Auftrag zurück, verschwindet die Seite von selbst.
- **Muss auf dem Webspace aktualisiert werden;** bis dahin hält Praxisherz Bögen mit den neuen Bausteinen zurück und bietet „Daten prüfen“ am Tablet nicht an.
  Nicht auf einem echten iPad oder Handy und nicht auf dem Webspace geprüft.

## 0.1.0-beta.17

- SMS-Code: Auch viele gleichzeitige Anfragen bekommen zusammen nur fünf Versuche; ein leerer oder richtiger Code zählt nicht als Fehlversuch.
  Bremsen zählen in einem Schritt und je IPv6-Netz (/64). Muss auf dem Webspace aktualisiert werden.

## 0.1.0-beta.16

- **Datenschutz und Impressum (Auftrag des Nutzers 16.12.2026):** Unten auf der Fragebogen-Seite, der Bewertung und der Startseite stehen Links zur
  Datenschutzerklärung und zum Impressum der Praxis (`footer.rechtliches`). Die Adressen kommen mit dem Abgleich (`rechtliches` {datenschutz, impressum},
  nur https, Tabelle `rechtliches`; fehlt der Schlüssel, bleibt der Stand). Am Tablet der Praxis ersetzt `formular.js` die Links durch „Hinweise zum
  Datenschutz erhalten Sie an der Anmeldung.“ (die Tablet-Seite selbst zeigt nur diesen Satz). **Briefkasten auf dem Webspace aktualisieren**
  (`public/index.php`, `src/Briefkasten.php`, `public/formular.js`, `public/formular.css`, `public/tablet.css`); braucht Fragebogen 0.1.0-beta.74. Nicht im echten Browser und nicht auf dem Webspace geprüft.

## 0.1.0-beta.15

- **Ohne Geburtsdatum:** Trägt der Bogen `ohne_geb: true` (Anmeldung zur Lehrpraxis), zeigt `formular.js` auf der Startseite kein Geburtsdatum und
  schickt keines mit. **Briefkasten auf dem Webspace aktualisieren** (`public/formular.js`). Nicht im echten Browser geprüft.

## 0.1.0-beta.14

- **„Sonstiges“ mit Textfeld:** `formular.js` zeigt bei Auswahl und Mehrfachauswahl mit `sonstiges` einen letzten Knopf „Sonstiges“ (11 Sprachen) und
  darunter ein Textfeld; die Antwort ist dann der eingegebene Text. **Briefkasten auf dem Webspace aktualisieren** (`public/formular.js`). Nur in Chromium
  mit nachgestelltem Server geprüft.

## 0.1.0-beta.13

- **Bewertung am Praxis-Tablet ging nach der Umstellung auf die nachquantensichere Verschlüsselung nicht mehr:** Das Tablet hatte beim Koppeln den Abdruck
  des alten Bewertungsschlüssels gespeichert und lehnte den neuen Schlüssel ab („Link unvollständig oder verändert“). Jetzt schickt die Praxis (Fragebogen
  beta.45) beim Abgleich je Tablet den aktuellen Abdruck mit, verschlüsselt nur für dieses Tablet (AES-256-GCM, Schlüssel aus dem Koppel-Geheimnis, Info
  `praxisherz-tablet-bewertung`); der Briefkasten speichert das Paket (Spalte `tablets.bw`, wird beim Start ergänzt) und gibt es bei `/t/<id>/abholen` als
  `bw` weiter. `tablet.js` übernimmt den neuen Abdruck, ohne neu zu koppeln. Der Briefkasten kann den Abdruck weder lesen noch fälschen.
  **Briefkasten auf dem Webspace aktualisieren** (`src/Briefkasten.php`, `public/tablet.js`). Nicht auf dem Webspace und nicht am iPad geprüft.

## 0.1.0-beta.12

- **Bewertung nachquantensicher:** `/b/senden` nimmt auch Pakete der Fassung 2 (X25519 + ML-KEM-768) an, die Bewertungsseite lädt `pq.js`. Größere Anfragen erlaubt (Platz für die Hybrid-Teile). Der Praxisserver stellt die Bewertung erst um, wenn dieser Briefkasten läuft (Fragebogen beta.41): **Briefkasten auf dem Webspace aktualisieren.** Nicht auf dem Webspace geprüft.

## 0.1.0-beta.11

- **Nachquantensicher (hybrid):** Neue Einladungen verwenden einen Schlüssel „PHQ1“ aus X25519 und ML-KEM-768 (FIPS 203). Der Browser verschlüsselt mit beiden Verfahren zugleich (HKDF-SHA-256 über beide Geheimnisse, AES-256-GCM); wer eines knackt, kommt trotzdem nicht an die Antworten. Neue Datei `public/pq.js` (gebündelt aus @noble/post-quantum und @noble/curves, MIT, Lizenztext `pq.LICENSE.txt`; kein Nachladen von fremden Servern). Der Briefkasten nimmt Schlüssel und Pakete beider Fassungen an; bestehende Einladungen (P-256, Fassung 1) bleiben gültig. **Der Briefkasten auf dem Webspace muss aktualisiert werden** (auch `pq.js` hochladen). Tablet-Kopplung und Bewertung bleiben bei P-256. Nicht auf dem Webspace und nicht im echten Browser geprüft (nur Node).

## 0.1.0-beta.10

- `README.md`: neuer Abschnitt „So schützt der Briefkasten die Daten“ (Einladung, Link, Verschlüsselung im Browser, Abholen und Löschen, Restrisiko). Keine Änderung am Programm.

## 0.1.0-beta.9

- Folgefragen können jetzt auch von einer freien Eingabe abhängen: zeigen, wenn ein Textfeld (auch Zahl, Datum, Telefon, E-Mail) „nicht leer“ bzw.
  „leer“ ist (gehört zu Fragebogen 0.1.0-beta.26). Nicht auf dem Webspace geprüft.

## 0.1.0-beta.8

- Auswahlfragen können eine **vorbelegte Antwort** haben (Feld `vorwahl` des Fragebogens ab 0.1.0-beta.25, z. B. Rechnungsversand per E-Mail mit
  Passwort per SMS). Der Patient kann sie ändern. Nicht im Browser geprüft.

## 0.1.0-beta.7

- Nur der Test: Die Prüfung der Schriftstufen im Skript entfällt, wenn Node fehlt (Prüfung auf GitHub unter Ubuntu 26.04). Keine Änderung am Briefkasten selbst.

## 0.1.0-beta.6

- **Größere Darstellung auf Tablets:** Fragebogen und Bewertung nutzen auf Tablets und großen Bildschirmen die Breite (bisher ein schmaler Kasten in der Mitte) und
  zeigen eine größere Schrift; das Unterschriftsfeld ist dort höher. Alle Maße hängen an der Schriftgröße.
- **Schriftgröße wählbar:** drei Knöpfe „A“ oben rechts (normal, groß, sehr groß). Am eigenen Gerät merkt der Browser die Wahl; am Tablet der Praxis gilt sie nur
  bis zur Rückkehr zum Ruhebild, der nächste Patient beginnt wieder normal.
- Geprüft in Chromium in den Größen eines iPads (hoch und quer) und eines Handys; nicht auf einem echten iPad und nicht auf einem echten Webspace.
  **Der Briefkasten muss auf dem Webspace aktualisiert werden**, das Modul Fragebogen bleibt unverändert.

## 0.1.0-beta.5

- Bewertung: Der Link trägt hinter dem Schlüsselabdruck wahlweise die Herkunft („.a“ = Aushang, „.h“ = Homepage). Sie steht nur hinter `#`, erreicht den
  Briefkasten nie und geht verschlüsselt mit der Bewertung an die Praxis, damit die Auswertung Tablet, Aushang, Homepage und Link unterscheiden kann.
  Ältere Links ohne Anhang gelten weiter. Nicht auf einem echten Webspace geprüft.

## 0.1.0-beta.4

- **Tablet im Wartezimmer:** neue Seite `/t/<Kennung>` für ein fest aufgestelltes Tablet (Ruhebild mit Uhrzeit und Praxisname). Die Praxis schickt einen Fragebogen
  direkt dorthin; angezeigt werden nur die Anfangsbuchstaben, der Fragebogen öffnet sich erst nach dem richtigen Geburtsdatum (fünf Versuche, geprüft im Tablet gegen
  einen Prüfwert – der Briefkasten kennt weiterhin weder Namen noch Geburtsdatum). Der Auftrag liegt hier nur verschlüsselt; den Schlüssel dazu trägt allein das
  gekoppelte Tablet (hinter `#` im Koppel-Link, erreicht nie den Server), der Briefkasten kennt nur einen Prüfwert des Zugangs. Nach dem Absenden oder nach
  drei Minuten ohne Eingabe kehrt das Tablet zum Ruhebild zurück.
- **Anonyme Praxisbewertung:** neue Seite `/b` (vier Gesichter, eine Frage je Bildschirm, Freitext), erreichbar vom Tablet, per QR-Code oder Link. Fragen und Texte
  kommen von der Praxis. Die Bewertung wird im Browser für die Praxis verschlüsselt; gespeichert wird dazu nur der Tag, keine Uhrzeit, keine Adresse; abgeholt
  wird in zufälliger Reihenfolge. Schutz vor Unfug: Einmal-Ticket mit Rechenaufgabe, Mindestzeit, Obergrenzen je Anschluss und je Tablet.
- Der Abgleich mit dem Praxisserver kennt dafür neue Felder (`tablets`, `tablet_auftrag`, `tablet_weg`, `umfrage`, `bewertung_quittung`); ältere Module arbeiten unverändert weiter.
- **Nach dem Update des Moduls Fragebogen muss auch der Briefkasten auf dem Webspace aktualisiert werden**, sonst gibt es Tablet und Bewertung nicht.
- Geprüft mit Tests und Chromium; nicht auf einem echten Webspace und nicht mit einem echten iPad.

## 0.1.0-beta.3

- Nur Tests: Der Testserver sucht sich einen freien Port und wartet bis 15 s auf den Start (die Prüfung auf GitHub unter Ubuntu 26.04 scheiterte einmal beim Anlauf). Keine Änderung am Briefkasten selbst.

## 0.1.0-beta.2

- Sprachwahl auf der ersten Seite (Sprachfassungen der Praxis), Bedienwörter in elf Sprachen, Arabisch von rechts nach links; Felder für Telefonnummer und E-Mail;
  die gewählte Sprache geht verschlüsselt mit. Größere Fragebögen (bis 600 000 Zeichen mit Sprachfassungen).

## 0.1.0-beta.1

- Erste Fassung für das Modul „Fragebogen“: Patientenseite (eine Frage je Bildschirm, Unterschrift, Prüfseite), Verschlüsselung im Browser,
  Prüfung des Schlüsselabdrucks aus dem Link, SMS-Code (höchstens 5 Versuche), Spamschutz ohne fremde Dienste (Ticket, Mindestzeit, Rechenaufgabe, Fangfeld,
  Bremse je Anschluss nur als Prüfwert), Abgleich mit dem Praxisserver (HMAC, jede Unterschrift nur einmal), Einrichtung im Browser über `daten/einrichtung.txt`.
- Mit Tests geprüft (`php -S`, Node, Chromium); nicht auf einem echten Webspace.
