# Freischaltung, Zusatzinhalte und Zuordnungsdatei

Praxisherz steht unter der MIT-Lizenz und braucht keinen Lizenzschlüssel. Updates kommen direkt von GitHub. Der Lizenzserver (`lizenzserver/`, `lizenz.praxisherz.de`) gibt nur
weiter, was nicht im öffentlichen Repository liegen darf: die Zuordnungsdatei für „Zahlen aus T2med“ und Zusatzinhalte. Dafür braucht eine Praxis die Freischaltung.

**Lizenzschlüssel** (`PH-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX`) sind der ältere Weg zu denselben Dateien. Die Basis fragt damit etwa alle 30 Tage `/v1/pruefen`; übertragen werden Schlüssel, zufällige
Server-Kennung und Version der Basis. Er liegt in `/etc/praxisherz/lizenz/schluessel` (root, 0600), nie in Protokoll oder Status. Ohne gültigen Schlüssel wird nichts gesperrt.

Alle Antworten sind mit Ed25519 unterschrieben. Die Basis glaubt nur, was zu einem Schlüssel aus `installer/lizenz/keys` passt.

## Freischaltung für Zuordnungsdatei und Zusatzinhalte

**Zusatzinhalte** sind Dateien, die nicht im öffentlichen Repository liegen, weil ihr Text oder ihre Listen anderen gehören: Regelpakete der Auswertung (HZV-Verträge und Ziffernkränze der Länder, KV Bayern) sowie einzelne Scores und
Musterbögen für den Fragebogen. In Praxisherz lädt sie ein einziger Knopf, nach dem Einlösen des Codes kommen sie von selbst.

Zuordnungsdatei und Zusatzinhalte bekommt eine Praxis mit **aktiver Freischaltung oder gültiger Lizenz**. Das entscheidet genau eine Stelle, `Zugang::fuer()` im Lizenzserver. Fällt die Lizenz später weg, entfällt dort der zweite Teil.

```
offen ─ freischalten ─▶ code ─ Code richtig ─▶ aktiv ─ beenden ─▶ beendet
  └──── ablehnen ─▶ abgelehnt    (code ─ neuer Code ─▶ code; code ─ Praxis fragt neu an ─▶ offen)
```

- **Zugangswert:** 64 Hex-Zeichen, zufällig, vom Praxisserver vor der ersten Anfrage erzeugt, Kopfzeile `X-Praxisherz-Freischaltung`. Der Lizenzserver speichert nur den SHA-256-Wert. Er gilt nur zusammen mit der Server-Kennung. Nach der Freischaltung weist sich
  der Praxisserver damit aus, deshalb brauchen spätere Fassungen keinen neuen Code, und der Lizenzserver muss nie ein Geheimnis zurückschicken.
- **Code:** 12 Zeichen (`K7PM-4XRT-9HDW`), nur in der E-Mail, 14 Tage, einmal, fünf Versuche, nur mit dem Zugangswert und der Server-Kennung der Anfrage. Gespeichert ist ein HMAC mit dem Salz des Lizenzservers.
- **`POST /v1/freischaltung`** (höchstens 8 KB, ohne Lizenzschlüssel): `{art, nonce, angaben?, kennung?, code?, marke?, nutzer?}` mit `art` = `anfrage`, `code`, `stand`, `bestaetigen`, `loeschen` oder `forum` (siehe „Einsprung ins Forum“). `angaben` = `praxis`, `anschrift`, `name`, `aufgabe`, `email`, `internet` (Text), `gehoert`, `melden` (beide `true`). `kennung` = 16 Hex, zufällig, Pflicht bei `anfrage`.
  Antwort `{daten, signatur}` wie bei der Zuordnung, darin `format` = `praxisherz-freischaltung-1`, `zweck` = `freischaltung`, `server`, `nonce`, `zeit`, `stand` (`keine`, `offen`, `code`, `aktiv`, `abgelehnt`, `beendet`), `neu` (nur neben `aktiv`: `offen`, `code` oder
  `abgelehnt` für geänderte Angaben), `angaben` und `neu_angaben` (die Kennungen der Anfragen, deren Angaben gelten bzw. geprüft werden, oder leer), `code_bis` (0 bei Stand `code` = gesperrt), `faellig`, `frist_bis` (Zeitstempel oder 0), `darf` (bekommt gerade Dateien). Nie Angaben, Nummer, Notiz oder Begründung.
  Fehler: 400 Form, 409 Code schon unterwegs, 422 Angaben oder Code, 429 Bremse. **Nie 403 oder 404**; daran erkennt die Basis einen älteren Lizenzserver.
- **Keine Auskunft über andere:** Jede gültige Anfrage ergibt `offen`. Dass Praxis oder E-Mail schon bekannt sind, sieht nur der Herausgeber. Bei der Anfrage geht keine E-Mail an die angegebene Adresse, sonst könnte jeder fremde Postfächer anschreiben lassen.
- **Geänderte Angaben:** Eine aktive Praxis fragt neu an. Der alte Zugang läuft weiter, bis der neue Code eingelöst ist; danach stehen die neuen Angaben unter derselben Nummer.
- **Code kommt nicht an, ist abgelaufen oder gesperrt:** Die Praxis fragt noch einmal an. Der alte Code gilt dann nicht mehr, der Herausgeber bekommt eine neue Meldung. Nur mit denselben Angaben innerhalb eines Tages bleibt der Code gültig (409).
- **Angaben neu bestätigen:** Wie oft, stellt der Herausgeber in der Verwaltung für alle ein (1, 2, 3, 5, 10 Jahre oder nie; Vorgabe 3 Jahre). Bei „nie“ sind `faellig` und `frist_bis` 4102444800 (1.1.2100), nie 0. Ein längerer Abstand hebt laufende Fristen auf, ein kürzerer gibt immer die volle Frist. Die Frist von 60 Tagen beginnt erst, wenn der Lizenzserver die Fälligkeit bemerkt, nie rückwirkend. Zwei E-Mails: sofort und 14 Tage vor dem Ende. Danach ruht die Freischaltung: keine neuen Fassungen,
  bis die Praxis bestätigt. Ruht sie ein Jahr, endet sie von selbst. Geladenes wird nie entfernt. Lehnt ein Postfach die Erinnerung ab, folgt der nächste Versuch am nächsten Tag; andere Praxen warten nicht darauf, und die Verwaltung zeigt es an.
- **Löschen:** nie bearbeitet nach 180 Tagen, Code nie benutzt 30 Tage nach Ablauf, abgelehnt und beendet nach 90 Tagen, auf Wunsch sofort. Löscht der Herausgeber eine aktive, geht alles aus demselben Zugang mit, auch ein laufender Code. Die Fristen laufen bei jeder Anfrage an `/v1/` mit, zweimal am Tag.
- **Nur, was zu sehen war:** Freischalten, Ablehnen und die beiden Merkhaken gelten nur für die Angaben auf der geladenen Seite. Hat die Praxis sie inzwischen geändert, kommt eine Meldung.
- **Keine Links in den Angaben:** Praxis, Anschrift, Name und Aufgabe nehmen keine Internetadressen an. In der E-Mail an den Herausgeber steht der echte Link vor den Angaben.
- **Bremsen:** je Anschluss (IPv6: /64) 5 Anfragen am Tag, je /48 zusätzlich 10 neue, je Anschluss 10 Codes und 60 Aufrufe in der Stunde; insgesamt 60 neue Anfragen am Tag und 200 offene; 20 E-Mails am Tag an den Herausgeber. Mehrere offene Anfragen lassen sich in der Verwaltung auf einmal löschen.
- **`GET /v1/regelpakete/stand`** (60 in der Stunde je Zugang): `format` = `praxisherz-regelpakete-stand-1`, `zweck` = `regelpakete`, `server`, `zeit`, `nummer`, `anzahl`. Nummer 0 = keine; sonst steigt sie bei jeder Änderung.
- **`GET /v1/regelpakete?land=HE`** (10 in der Stunde): `land` ist das Kürzel des Bundeslands aus Praxis → Öffnungszeiten. Dann kommen nur die Pakete dieses Landes und die gemeinsamen (Bund, Fragebogen). Das Kürzel wird nicht gespeichert. Ohne `land` (ältere Basis oder kein Bundesland eingetragen) kommt alles, solange es in eine Antwort passt; sonst fehlen ganze Länder, zuerst die mit dem höchsten `modul_ab`.
  Antwort: `format` = `praxisherz-regelpakete-1`, `zweck`, `nummer`, `pakete` und `zusatz` = je eine Liste aus `pfad` (ohne `.json`), `fassung`, `modul_ab`, `pruef` (SHA-256), `signatur` (Ed25519 über die rohe Datei, Base64), `inhalt` (Base64). 410 = keine.
  `zusatz` enthält Dateien für das Modul Fragebogen mit `pfad` = `fragebogen/scores/<name>` (Format `praxisherz-score`) oder `fragebogen/muster/<name>` (Format `praxisherz-fragebogen`), Name aus `[a-z0-9-]`, höchstens 60 Zeichen. Sie haben keine eigene Fassung: `fassung` zählt der
  Lizenzserver je geändertem Inhalt weiter, `modul_ab` ist immer `0.0.0`. Ältere Praxisserver übergehen das Feld.
  Grenzen: 512 KB je Datei; je Land mit allem Gemeinsamen 200 Dateien und 8 MB (die Antwort ist dann etwa 15 MB groß); alle Länder zusammen 64 MB. Der Lizenzserver unterschreibt nur Regelpakete (`format` = Zahl 2) und Dateien in den beiden Formaten für den Fragebogen, auf oberster Ebene nur mit deren festen Namen; alle anderen
  Antworten nennen einen anderen Text als `format`.
- **Hochladen beim Herausgeber:** Verwaltung → „Regelpakete und Zusatzinhalte“. Alles auf einmal geht mit einer Sammeldatei `{format: "praxisherz-zusatz-sammlung-1", dateien: [{ort, inhalt}]}` (.json, höchstens 8 MB, alles oder nichts; größere Ordner teilt das Skript in `<Ziel>-1.json`, `<Ziel>-2.json` …, sie werden nacheinander hochgeladen): `ort` = `pakete/<pfad>` oder `fragebogen/…`, ohne
  `.json`, `inhalt` = Text der Datei. `scripts/zusatz-buendeln <Ordner> <Ziel.json>` baut sie aus einem Ordner mit genau diesem Aufbau, der nicht im Repository liegt. Was schon genau so verteilt wird, bleibt liegen; ein geändertes Regelpaket braucht eine höhere Fassung.
- **Basis, Seite:** Einrichtung → Verbindungen, Kachel „Freischaltung und Forum“ (`core/php/Freischaltung.php`, `POST /verwaltung/verbindungen/freischaltung`, nur Admins). Die Seite legt nur einen Auftrag mit einer Kennung ab und wartet, bis diese in einem der
  beiden Stände steht. Eigene Angaben liegen je Kennung in `settings` `freischaltung.angaben`; gezeigt werden die, deren Kennung der Lizenzserver nennt. Sie verschwinden, sobald der Lizenzserver das Löschen bestätigt hat. Im Protokoll stehen nie Angaben oder Code.
- **Einsprung ins Forum** (`art` = `forum`, „Forum öffnen“ unter Hilfe und auf der Kachel, für jede angemeldete Person): Die Seite erzeugt eine Marke (64 Hex) und behält sie bis zum Lesen in `settings` (`forum-einsprung:<Sitzung>`); zum Dienst und zum Lizenzserver geht nur `marke` = ihr SHA-256-Wert,
  dazu `nutzer` = HMAC über Benutzernummer und Zeitpunkt der Anlage mit einem Zufallswert dieses Servers (`settings` `forum.nutzer_salz`). Der Lizenzserver prüft Zugangswert und Server-Kennung (aktive Freischaltung, ruhend genügt) und ob das Forum an ist (sonst 409), und legt im Forum einen Einsprung an: 60 Sekunden, einmal, nur als Prüfwert.
  Der Dienst schreibt nur `{id, ok, fehler, text}` nach `forum-stand.json`; danach schickt die Seite die Marke per POST (`aktion` = `einsprung`) ans Forum, ohne Referrer. Das Forum meldet das Konto an, das mit diesem Benutzer verknüpft ist. Verknüpft wird beim ersten Mal:
  Die Person meldet sich wie sonst mit E-Mail und Code an, und setzt dort den Haken „künftig ohne Code“ (`verknuepfen`, nie vorbelegt: an einem gemeinsamen PC kann ein anderer den Weg begonnen haben). Erst dann hängt der Prüfwert am Konto, und nur in der Praxis, aus der sie kam. Ein Benutzer gehört zu höchstens einem Konto.
  Aufheben: „Mein Konto“ → „Verknüpfung aufheben“ oder „Auf allen Geräten abmelden“.
- **Basis, Dienst:** `praxisherz-lizenz` (root), `core/lib/praxisherz/freischaltung.py` und `regelpakete.py`. Zugangswert in `/etc/praxisherz/lizenz/freischaltung` (0600), Stände ohne Inhalte in `/var/lib/praxisherz/lizenz/freischaltung-stand.json` und
  `regelpakete-stand.json`. Nach dem ersten richtigen Code lädt der Dienst alles. Danach sieht der tägliche Lauf nach neuen Fassungen, geladen wird nur auf Klick.
  Kommt auf Anfrage oder Code keine brauchbare Antwort, holt der Dienst gleich den Stand: Oft ging nur die Antwort verloren. Umleitungen folgt er mit dem Zugangswert nie.
- **Regelpakete in der Praxis:** Ablage `/var/lib/praxisherz/lizenz/regelpakete/<pfad>.json` mit `.json.sig`, die letzten fünf früheren Fassungen daneben als `<quartal>.<fassung>.vorher`. Der Dienst prüft je Datei Unterschrift, SHA-256, Größe, Pfad und Fassung und lehnt Programmcode ab. Er löscht nur ältere Reserven und ersetzt
  nie durch eine ältere. Braucht ein Paket eine neuere Auswertung (`modul_ab`), wartet es. Das Modul prüft Unterschrift und Schema noch einmal selbst (`Pakete::lesen`). Passt etwas nicht, gilt die neueste frühere Fassung, die passt, sonst Bestand oder mitgeliefertes Paket.
- **Bestand:** Bevor die Basis die Auswertung aktualisiert (oder ohne Löschen der Daten entfernt), hebt sie jedes Regelpaket auf, das die neue Version nicht mehr mitbringt (`module.bestand_sichern`): `/var/lib/praxisherz/lizenz/regelpakete-bestand/<pfad>.json`, root, nie durch eine kleinere Fassung
  ersetzt, ohne Unterschrift. Das Modul prüft diese Dateien genauso; Vorrang: geladen, Bestand, mitgeliefert. Wegen dieses Schritts verlangt die Auswertung `core_api = "23"`. Ebenso hebt sie beim Fragebogen Scores auf, die nur die bisherige Version mitbrachte
  (`…/lizenz/zusatz-bestand/fragebogen/scores/<name>.json`, gelesen von `Zusatz::bestand`, zuletzt nach Mitgeliefertem und Geladenem). Bestand und Geladenes kommen in die Sicherung; läuft noch eine ältere Modulversion, hebt jede Sicherung vorher auf (`sicherung._bestand`). Fehlt er nach einer
  Komplett-Wiederherstellung aus einer älteren Sicherung, nennt `nacharbeit()` das Laden der Zusatzinhalte unter „offen“.
- **Zusatzinhalte für den Fragebogen:** Ablage `/var/lib/praxisherz/lizenz/zusatz/fragebogen/scores|muster/<name>.json` mit `.json.sig`, immer die zuletzt geladene. Der Dienst prüft Unterschrift, SHA-256, Größe, Ort, Format und lehnt Programmcode ab; das Modul prüft Unterschrift und Inhalt noch
  einmal. Geladen wird auch, wenn nur eines der beiden Module installiert ist; Regelpakete kommen erst mit der Auswertung (die Seite bietet das Laden dann noch einmal an). Entfernt wird nie etwas.
- **Forum:** `Freischaltungen::aktive()` und `aktiv($nr)` sind die einzige Lesestelle (Nummer, Praxis, E-Mail, seit, ruht). Eine ruhende Freischaltung zählt im Forum nicht (`forum/src/Praxen.php`).
- **Grenze:** Der Herausgeber prüft Angaben, keine Beweise. Weitergabe lässt sich technisch nicht verhindern. Nicht auf dem echten Webspace und nicht mit echtem Postfach geprüft.

## Forum für freigeschaltete Praxen

Das Forum (`lizenzserver/forum`, erreichbar unter `praxisherz.de/forum`) läuft auf dem Webspace des Lizenzservers und liest von dort nur Nummer, Praxisname, E-Mail-Adresse und Beginn der Freischaltung.
Endet oder ruht sie, endet der Zugang beim nächsten Klick. Der Praxisserver hat mit dem Forum nichts zu tun. Einrichten: `lizenzserver/README.md`, „Forum“.
Dateien an Beiträgen (`forum/src/Dateien.php`) kommen als gewöhnliches Formular, weil das Forum ohne Skript gehen muss. JSON wird geprüft und wie Text nach Patientendaten durchsucht, Bilder werden neu gezeichnet.
Vor dem Senden bleibt nichts auf dem Server liegen: Nach einer Rückfrage reisen die Dateien im Formular mit.

## Zuordnungsdatei für „Zahlen aus T2med“

Sagt dem Agent auf dem T2med-Server, wo in der Datensicherung was steht (`docs/MODUL-SCHNITTSTELLE.md`, „Zuordnung“). Sie enthält keine Patientendaten, gehört aber nie
ins öffentliche Repository: Der Herausgeber lädt sie in der Verwaltung des Lizenzservers hoch (Reiter „Zuordnungsdatei“), Praxen holen sie mit Freischaltung oder gültiger Lizenz ab.

```
Verwaltung ─▶ Lizenzserver (daten/lizenzen.sqlite) ── unterschrieben ─▶ praxisherz-lizenz (root) ── unverändert ─▶ Agent auf dem T2med-Server ── Administrator stimmt zu ─▶ gilt
```

- **Wer sie bekommt:** Praxen mit aktiver Freischaltung (oben) oder gültiger Lizenz; bei der Lizenz nur Status `gueltig`. Gesperrt, abgelaufen, anderer Server, unbekannt: nichts, auch nicht, welche Fassung gilt. Was
  schon geladen und eingespielt ist, behält die Praxis; sie bekommt nur nichts Neues.
- **Adressen** (mit `X-Praxisherz-Server` und `X-Praxisherz-Lizenz` oder `X-Praxisherz-Freischaltung`): `GET /v1/zuordnung/stand` = welche gilt, ohne Inhalt (60 in der Stunde je Lizenz oder Freischaltung);
  `GET /v1/zuordnung` = Paket (10 in der Stunde). Jede Auslieferung steht im Protokoll, nur mit ihrer Nummer und der Nummer der Lizenz oder Freischaltung. 404 = Lizenzserver zu alt, 410 bzw. Nummer 0 = es gilt keine.
- **Unterschrift:** `{daten, signatur}` wie bei der Lizenzprüfung, Ed25519 mit demselben Schlüssel über den ganzen Text `daten`. Paket: `format` = `praxisherz-zuordnung-1`, `zweck` =
  `t2med-zahlen`, `nummer`, `fassung`, `pruef` (SHA-256 des Inhalts), `inhalt` (Base64, höchstens 256 KB). Stand: `format` = `praxisherz-zuordnung-stand-1`, dazu `server` und `zeit`. Weil
  derselbe Schlüssel auch anderes unterschreibt, prüfen Basis und Agent Format **und** Zweck.
- **Nummer:** steigt mit jeder hochgeladenen Datei und wird nie neu vergeben. Lässt der Herausgeber eine frühere wieder gelten, ist ihre Nummer kleiner: Die Basis lädt sie nur über den
  eigenen Knopf „Ältere Fassung laden“ mit Rückfrage, der Agent warnt vor der Zustimmung. Das gilt auch, wenn die neuere vorher zurückgezogen wurde. Eine Fassung mit
  einem Datum in der Zukunft nimmt der Lizenzserver nicht an, sonst wäre danach jede richtige „älter“.
- **Basis:** `core/lib/praxisherz/zuordnung.py` (im Dienst `praxisherz-lizenz`), Ablage `/var/lib/praxisherz/lizenz/zuordnung.json` (0640 root:ph-core) und `zuordnung-stand.json` (ohne Inhalt).
  Geladen wird auf Klick (Ausnahme: „Schalter auf dem T2med-Server“); ob es eine neue gibt, prüft der tägliche Lauf und „Jetzt prüfen“, und nur, wenn schon eine geladen war. Seite und Weitergabe: `core/php/T2medZuordnung.php`. Beim Einlösen des Codes der Freischaltung kommt sie gleich mit.
- **Agent:** holt das Paket über die an sein Zertifikat gebundene Verbindung (`POST /agent/zuordnung`) und prüft die Unterschrift **selbst** mit dem Schlüssel im Programm
  (`core/client/starter/schluessel`, gleich `installer/lizenz/keys`, Test). Ein übernommener Praxisserver kann ihm also keine eigene Zuordnung als unterschrieben unterschieben, höchstens eine ältere echte –
  davor warnt das Fenster. Grenze: Bis zur ersten Zustimmung aktualisiert sich der Agent noch vom Praxisserver; dieser Schutz gilt also erst ab dem Einspielen. Eingespielt wird erst, wenn ein Administrator am T2med-Server zustimmt (`sicherung_geladen.go`) oder dort den Schalter dafür eingeschaltet hat (unten).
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
  - **Was mit einer neuen Zuordnung dazukommt**, zählt das Fenster auf, seit Agent 2.36.0 auch den Stand der DMP-Dokumentationen mit Arztkürzel. Dazu muss in Praxisherz der Schalter „Hinweise je Patient“ einmal neu bestätigt werden.
  - **Agents bis 2.32.0** kennen den Weg nicht (Feld `hand` fehlt in ihrer Meldung) und bekommen nichts angeboten; die Seite sagt, dass der Agent zuerst aktualisiert werden muss.
- **Neuer Schlüssel des Lizenzservers:** Der Agent auf dem T2med-Server aktualisiert sich nur, wenn dort ein Administrator zustimmt oder das eingeschaltet hat. Einen neuen Schlüssel deshalb zuerst zusätzlich ausliefern (beide Ordner) und erst damit
  unterschreiben, wenn die Agents dort aktualisiert sind.
- **Neue Fassung des Agents auf dem T2med-Server** (`agent_neu.go`, ab Agent 2.35.0): Mit eingespielter Zuordnung aktualisiert er sich ab Werk nicht von selbst. Er zeigt eine neuere Fassung am Symbol; ein Administrator bestätigt sie dort
  (`--agent-aktualisieren`). Die Zustimmung liegt in `sicherung-agent.json` (Prüfsumme, Version, Zeit), nur für Administratoren und das System schreibbar; sie gilt für genau diese Prüfsumme, einmal und höchstens eine Stunde. Aus Praxisherz heraus geht
  es nicht. Grenze: Das Programm trägt keine Unterschrift des Herstellers. Ein übernommener Praxisserver könnte eines anbieten; sagt am T2med-Server jemand Ja, läuft es dort. Das Fenster sagt deshalb, wann man zustimmen soll.
- **Schalter auf dem T2med-Server** (`sicherung_schalter.go`, ab Agent 2.39.0, beide ab Werk aus): „Updates des Agents ohne Bestätigung einspielen“ und „Neue Zuordnungsdatei automatisch einspielen“. Umschalten kann nur ein
  Administrator an diesem Rechner (`--automatik`; Windows auch über „Details“ am Symbol). Sie stehen in `sicherung-auto.json`, geschützt wie die Zustimmung oben; fehlt die Datei, ist sie unlesbar oder dürften andere sie ändern, sind beide aus.
  `--sicherung-aus` entfernt sie mit. Praxisherz erfährt nur, wie sie stehen, und zeigt es unter „Zuordnung“; es gibt keinen Weg, sie von dort zu setzen.
  - **Agent:** Er verhält sich dann wie auf jedem anderen PC (Prüfsumme, Pause nach einem Fehlschlag, Rückfall auf die bisherige Version). Damit fällt der Schutz gegen einen übernommenen Praxisserver weg: Der könnte dort Programme mit Systemrechten
    starten. Das Fenster sagt das vor dem Einschalten. Weil ein solches Programm auch die Zuordnung austauschen könnte, ist Schalter 1 der weiter reichende.
  - **Zuordnung:** Von selbst eingespielt wird nur, was die Unterschrift des Herstellers trägt und eine höhere Nummer hat als die eingespielte (`autoGrund`). Weiter gefragt wird bei der ersten Zuordnung, bei von Hand hochgeladenen Dateien, wenn die
    bisherige von Hand eingespielt oder unlesbar ist, bei älteren oder gleichen, wenn sie mehr erlaubt (neue Lieferung, Stand der DMP-Dokumentationen) und wenn sich Ordner oder Leseprogramm ändern würden. Der Grund steht im Fenster, im Protokoll und auf
    der Seite. Angaben aus Praxisherz, die noch auf Zustimmung warten, gelten danach nicht mit. Eine Kopie des Leseprogramms macht er dabei nie neu.
  - **Gleichzeitig:** Dienst und Befehle des Administrators teilen sich eine Sperre (`sicherung_sperre.go`, Datei `sicherung-sperre`). Der Dienst prüft und schreibt nur, solange er sie hält. Vor dem Austausch des Programms sieht er noch einmal nach,
    ob Schalter 1 an ist. Die Nummer wird vor dem Tausch gemerkt, die bisherige dazu (`mitNummer`); so stimmt sie auch nach einem Abbruch.
  - **Holen:** Nennt die tägliche Nachfrage eine neuere, holt Praxisherz sie ohne Klick (`T2medZuordnung::nachladen`, Auftrag `nachladen` an `praxisherz-lizenz`), wenn der gewählte T2med-Server meldet, dass Schalter 2 an ist, seine eingespielte eine Nummer
    hat und keine hochgeladene Datei gilt; höchstens alle sechs Stunden. Eine ältere kommt nie von selbst. Den vorigen Stand hebt niemand auf: Zurück geht es wie bisher: Der Herausgeber lässt die frühere wieder gelten, die Praxis lädt sie mit „Ältere Fassung laden“ und stimmt am T2med-Server zu.
- **Zurückziehen:** Praxisserver geben die Datei nicht mehr weiter. Schon eingespielte bleiben und werden nicht aus der Ferne entfernt.
- **Eine Datei für alle Praxen:** Ordner der Sicherungen, Leseprogramm und Uhrzeiten (`sicherung.ordner|werkzeug|zeiten`) dürfen fehlen, nur `muster` ist Pflicht. Jede Praxis trägt sie in Praxisherz ein
  (`docs/MODUL-SCHNITTSTELLE.md`, „Datensicherung je T2med-Server“); die unterschriebene Datei bleibt dabei unverändert. Beim Hochladen weist der Lizenzserver auf solche Angaben hin und
  lässt sie auf Wunsch weg (Haken, vorgewählt; `Zuordnung::ohneJePraxis`). Die Datei hat danach einen neuen Prüfwert, am T2med-Server braucht es also eine neue Zustimmung. Was dort schon galt, gilt
  weiter. **Ein älterer Agent nimmt eine Datei ohne diese Angaben nicht an:** erst die Agents auf den T2med-Servern aktualisieren, dann eine solche Datei hochladen.
