# Release-Notizen Signatur

## 0.1.0-beta.119

- Die Live-Vorschau des Unterschriften-Pads liegt nur noch im Arbeitsspeicher. Unterschriften und PDFs werden wie bisher sofort gespeichert. Nicht am Pad geprüft.

## 0.1.0-beta.118

- Einzelne Tasten am Pad stehen nur noch im ausführlichen Protokoll. Nicht auf der VM geprüft.

## 0.1.0-beta.117

- **Schmale Patientenleiste** mit Stift zu den Patientendaten im Verzeichnis; das Namensfeld blitzt beim Laden nicht mehr kurz auf.
- **Drucker je PC:** Das unterschriebene Dokument druckt am Praxisdrucker des PCs, an dem der Vorgang begann.
- **Nichts doppelt in T2med:** PDF und Akteneintrag entstehen auch nach einem Abbruch nur einmal. Ist der Ausgang unklar, fragt die Vorgangsliste „Steht der Eintrag in T2med?“. Das gilt auch, wenn die Kasse beim Ablegen abgebrochen hat.
- Vor neuen Kontaktdaten in T2med fragt Praxisherz bei Bedarf nach (Einstellung der Basis).
- Datenbank Fassung 30. Braucht die Basis ab 0.22.0-beta.493. Nicht mit echtem Pad, Drucker, T2med oder auf der VM geprüft.

## 0.1.0-beta.116

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.

## 0.1.0-beta.115

- Bei „Geburtsdatum als Passwort“ steht im Editor, dass es nicht vor Personen schützt, die es kennen.

## 0.1.0-beta.114

- Startseite bei 1280 Punkten Breite ohne Überlappung; die Dokumentart im Editor ist ganz lesbar.

## 0.1.0-beta.113

- **Vertrag für eine Leistung der Kasse:** Im Editor wählen Sie Leistung, Betrag und Zeitraum („eine Behandlung“ oder z. B. 12 Monate). Fehlt etwas im Text, fügt ein Klick es ein.
- **Auskunft an Angehörige:** Muster zum Unterschreiben am Pad. Bitte vor dem ersten Einsatz lesen und anpassen; rechtlich nicht geprüft.
- **Fehler behoben:** Nach der Unterschrift erschien manchmal zu Unrecht „Diesen Auftrag gibt es nicht (mehr)“.
- Datenbankfassung 29. Bitte zusammen mit Kasse 2.3.4-beta.160 installieren. Nicht am Pad geprüft.

## 0.1.0-beta.112

- **Nicht in der Akte:** Kommt ein unterschriebenes Dokument nicht in T2med an, steht das rot auf der Startseite. Ein Klick zeigt den Grund und „Erneut ablegen“; selbst abgelegte
  PDFs vermerken Sie mit dem Haken. Nach dem Update kann hier gleich eine Zahl stehen: Das sind ältere Dokumente, die nie angekommen sind.
- Meldet der Kasse, für welche Leistung unterschrieben wurde.
- Neue Seite „Vorgänge“ mit Tag, Woche, Monat, Jahr und Filtern wie in der Kasse.
- Einstellungen nach Thema geordnet, fehlende Einrichtung mit direktem Link.
- Datenbankfassung 26. Bitte zusammen mit Kasse 2.3.4-beta.159 installieren. Nicht am Pad geprüft.

## 0.1.0-beta.111

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.110

- „Daten prüfen“ am Pad: Ein Tipp auf „Ja, mit allem einverstanden“ beantwortet alle offenen Fragen, danach die Unterschrift. Ein „Nein“ bleibt, die
  Abrechnung über die PVS wird immer eigens gefragt. Nicht am echten Pad geprüft.

## 0.1.0-beta.109

- „Daten prüfen“ am Pad fragt bei unbekannter Versicherung danach; nach „Privat“ folgen Rechnungsweg und PVS auf eigenen Seiten. Braucht Basis
  0.22.0-beta.467. Nicht am echten Pad geprüft.

## 0.1.0-beta.108

- Aufruf aus T2med mit einer neuen Patientennummer: Der Patient steht gleich im Verzeichnis. Braucht Basis 0.22.0-beta.455.

## 0.1.0-beta.107

- Anrede aus dem Verzeichnis vorbelegt, unter 18 Jahren neutral. Nach einem Aufruf aus T2med bleibt nie die Anrede des vorigen Patienten stehen;
  Eingaben überstehen eine Fehlermeldung.
- „Daten prüfen“ am Pad: Einwilligung in die Abrechnung über die PVS mit vollem Text und Unterschrift. Lange Wörter werden am Pad umbrochen.
- Gültigkeit und Widerruf der Datenschutz-Unterschrift gelten gemeinsam mit dem Fragebogen.
- Nicht am echten Pad geprüft.

## 0.1.0-beta.106

- „Daten prüfen“ am Unterschriftenpad; offene Unterschriften und Einwilligungen in der Patientenübersicht. Nicht am Pad geprüft.

## 0.1.0-beta.105

- Offene Unterschriften und Datenschutzerklärung mit Quelle, Ansehen und Widerruf in der Patientenkarte; ältere Erklärungen werden wiedergefunden
  (Datenbank 23).

## 0.1.0-beta.104

- Startseite, Vorgänge, Editor und Einstellungen ruhiger gestaltet; Archiv und Alle stehen in einer eigenen Zeile „Ablage“.
- „Ans Pad schicken“ bleibt auf Tablet und Handy immer sichtbar; fehlt die Wahl des Pads, springt die Seite sichtbar zum Feld.
- Filter der Vorgänge werden nicht mehr abgeschnitten, Knöpfe sind am Handy gleich groß.

## 0.1.0-beta.103

- Unterschriebene Dokumente gehen nach Ablauf der 4 Stunden ersatzweise über den Device Flow oder per GDT in die Akte; der Vorgang zeigt den Weg.
  Per GDT geht es an den PC, an dem der Vorgang angelegt wurde; „Erneut ablegen“ nimmt den PC, an dem Sie gerade sitzen. Geänderte Kontaktdaten kann
  GDT nicht schreiben, das wird gemeldet.

## 0.1.0-beta.102

- Auskunft für die Übersichten der Basis (Löschfristen, KI).

## 0.1.0-beta.101

- Schalter „ohne Akte“ entfällt; „Ablage möglich“ nur noch bei gültiger Anmeldung bei T2med. Patient des Tabs bleibt auch nach Ablauf des
  T2med-Zugangs gewählt, am Tablet und Handy über der Liste. Etikett „Verzeichnis“, Hinweise mit Link zum Feld.
- Editor: Bausteine am Griff ordnen (auch mit dem Finger), „Rückgängig“ nach dem Entfernen, Vorlagen in eigener Karte. Eigenschaften stehen auch bei
  schmaleren Fenstern neben dem Dokument; am Handy führt das Antippen einer Zeile direkt dorthin und ein Knopf zurück. Hinweis mit Link, wenn kein
  Pad eingerichtet ist. Nur Tests und Chromium, nicht am Pad oder auf der VM.

## 0.1.0-beta.100

- **Vorlagen mit KI erstellen** (Wunsch des Nutzers 19.12.2026, Entwurf B; Basis ab 0.22.0-beta.403, core_api 12): Im Editor steht unter „+ Neue Vorlage“
  der Knopf „Mit KI erstellen“. Beschreiben, Anbieter wählen, Ergebnis ansehen, nachbessern lassen, als **ausgeschaltete** Vorlage übernehmen. Die KI darf nur
  Text, Ankreuzfelder, Auswahl, Listen, Trennlinie und Seitenumbruch anlegen (keine Bilder, keine Patientendaten-Felder, keine Bedeutung für Versand oder
  Einwilligung); unbekannte Platzhalter werden abgelehnt (`KiEntwurf`, Route `POST /signatur/ki-entwurf`, Recht „Vorlagen“). Neue Verbindung `ki` (freiwillig).
- Inhalt und Rechtliches eines KI-Entwurfs prüft die Praxis. Nicht mit einem echten KI-Dienst, nicht am Pad, nicht auf der VM.

## 0.1.0-beta.99

- **Drucken vor und nach der Unterschrift** (Wünsche des Nutzers 19.12.2026, ein Drucker-Knopf gleich wie in der Kasse; Basis ab 0.22.0-beta.400). Bisher wurden die beiden
  Haken nur gespeichert, gedruckt hat die Signatur nichts. Jetzt in der rechten Spalte ein Drucker: Ein Klick druckt das gewählte Dokument mit den
  Angaben des Patienten sofort am Praxisdrucker (Exemplar zum Mitlesen, ohne Vorgang anzulegen). Ohne Klick gilt „danach drucken“ (daneben ab- oder anwählbar): Das
  unterschriebene PDF kommt dann von selbst aus dem Praxisdrucker, je Vorgang einmal (Pad-Dienst oder die nächste geöffnete Seite). Die Vorwahl dafür steht
  unter Einstellungen → „Drucken nach der Unterschrift“ (Vorgabe aus); die Merkfunktion je Browser entfällt. Wurde vorher gedruckt, schaltet „Danach“ von selbst aus
  (kein doppelter Ausdruck); wer das unterschriebene Exemplar zusätzlich möchte, schaltet es wieder ein oder druckt es am Vorgang.
- **Drucker-Symbol an jedem Vorgang** der linken Liste: offen = Dokument zum Mitlesen, unterschrieben = PDF mit Unterschrift. Wurde schon gedruckt (oder druckt
  „Danach“ gleich von selbst), fragt der Knopf nach; ein Fehlschlag steht rot am Vorgang.
- Technik: `src/Druck.php` (`vorher|vorgang|lauf|danachSetzen|vorwahl`), `POST /signatur/druck`, `Seite::entwurf`, `padpdf.py` als Aufruf mit `entwurf`,
  `vorgaenge.gedruckt_vor|gedruckt_nach` (DB 21; alte Haken werden nicht nachträglich gedruckt), Druckaufträge ohne Patientendaten im Titel.
- Gedruckt wird am Praxisdrucker aus Praxis → Drucker. Nur mit Tests und in der Vorschau geprüft, **nicht mit echtem Drucker, nicht am Pad, nicht auf der VM**
  (ob der Pad-Dienst im Hintergrund drucken darf, zeigt erst die VM; sonst druckt die nächste geöffnete Seite der Signatur).

## 0.1.0-beta.98

- **Startseite wie im Fragebogen** (Wahl des Nutzers 19.12.2026: Entwurf A): Die Vorlagen stehen in Abschnitten zum Aufklappen – Favoriten zuerst, dann je Gruppe –
  mit Symbol und Farbe je Vorlage; rechts eine feste Spalte mit dem gewählten Dokument, Pad, Druck-Haken und dem Knopf „Ans Pad schicken“. Die Filter-Chips
  entfallen (die Suche findet auch Gruppen), „Zuletzt“ bleibt. Symbol und Farbe wählt man im Editor unter „Weitere Einstellungen“; ohne Wahl gilt ein Symbol je
  Dokumentart (`vorlagen.symbol|farbe`, DB 20, `Seite::aussehen`). Die Live-Vorschau des Pads in der Vorgangsliste bleibt.
- **Am Pad blättern vom PC aus** (Wunsch des Nutzers 19.12.2026): Unter der Live-Vorschau stehen „Zurück“ und „Weiter“; die Praxis kann damit für den Patienten
  blättern (`POST /signatur/pad-taste`, `Seite::padTaste`, `vorgaenge.fern`, `padauftrag.fern_taste`). Unterschreiben und „OK“ bleiben beim Patienten; fehlen
  Pflichtangaben, springt „Weiter“ wie am Pad zur ersten offenen Angabe. Der Pad-Dienst übernimmt den Wunsch innerhalb etwa einer Sekunde.
- Nur mit Tests und in der Vorschau (Chromium) geprüft, **nicht am echten Pad** und nicht auf der VM. Symbol und Farbe stehen nicht im Export der Vorlagen.


- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten). Auf der Startseite gab es vorher zwei Größen. Nur Vorschau.

## 0.1.0-beta.96

- **Rundes „+“ im Spaltenkopf „Vorgänge“** („Neuer Vorgang“, führt zur Dokumentwahl rechts; Wahl des Nutzers 19.12.2026: Entwurf A, in allen Modulen gleich; Basis ab 0.22.0-beta.379). Nur Tests und Vorschau.

## 0.1.0-beta.95

- **Einwilligung vom Pad kam nicht im Patientenverzeichnis an:** Die Ablage läuft im Dienst `praxisherz-signatur-pad`.
  Der Hintergrunddienst durfte nicht in den Meldeordner des Patientenverzeichnisses (`/var/spool/praxisherz/patienten`) schreiben; nur die Web-Einheit
  bekommt ihn von der Basis. Meldungen aus dem Hintergrund gingen dadurch still verloren (Meldung des Nutzers 17.12.2026: Dokumente zeigt trotz
  zurückgekommenem Einwilligungsbogen „Keine schriftliche Einwilligung“). Ordner in `ReadWritePaths` ergänzt; Test `tests/core/test_dienst_ordner.py`.
  Bereits verlorene Einwilligungen werden nicht nachgemeldet (bitte im Patientenverzeichnis eintragen oder erneut unterschreiben lassen).
- Nicht auf der VM geprüft.

## 0.1.0-beta.94

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient aus GDT von einem anderen Modul übernehmen (`Start::ausUebergabe` mit Art „gdt“ bzw. Patient, `ausGdt` mit übernommenem Kontext) und weitergeben (Datenordner an `PraxisherzUebergabe`); Rückschrieb ohne Messauftrag an das GDT-Gerät der Signatur. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.1.0-beta.93

- **Versand und Einwilligung ins Patientenverzeichnis der Basis** (Wunsch des Nutzers 17.12.2026; Verbindung `patienten`, `core_api = "11"`):
  Nach der Unterschrift gehen Rechnungswunsch, Dokumentenwunsch, Passwortweg, E-Mail, Handy und die Einwilligung in den Versand per E-Mail an
  Praxis → Patienten (`src/Zentral.php`); eine Einwilligung am Pad gilt dort als schriftlich. Neue Bedeutungen je Möglichkeit einer
  Einzelauswahl im Editor: Dokumentenversand und Einwilligung. Neue Mustervorlage **„Versand und Einwilligung (Muster)“** (DB 19, auch in
  vorhandenen Installationen einmal). Nicht am Pad und nicht auf der VM geprüft; der Text ist ein Entwurf und nicht rechtlich geprüft.

## 0.1.0-beta.92

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.91

- **GDT-Weg zu T2med:** Steht Signatur auf GDT, öffnet das GDT-Gerät in T2med Signatur mit dem Patienten aus der GDT-Datei (`Start::ausGdt`); das unterschriebene PDF und der Akteneintrag gehen als GDT-Ergebnis an den Auftrag zurück (`Ablage::lauf`). Der Pad-Dienst darf dafür in `/var/spool/praxisherz/arbeitsplatz/signatur` schreiben.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.90

- **Aufruf aus T2med über `praxisherz://?aktion=signatur` (Rückmeldung von T2med vom 15.12.2026)** statt eigenem Schema. Braucht Basis 0.22.0-beta.316. Nur mit Tests geprüft.

## 0.1.0-beta.89

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Auch der Patient aus T2med hat jetzt „Akte öffnen“ (Klick auf das linke Feld oder den Namen): `starts.nummer` (DB 18), `Start::einloesen` liefert die Patientennummer, `akteSetzen` in `app.js`. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 0.1.0-beta.88

- **Erklärungen für Team und Praktikum (Auftrag des Nutzers 13.12.2026):** Neue Vorlagenart „Team und Praktikum (Erklärung)“ mit dem Muster
  „Schweigepflicht und Datenschutz (Team und Praktikum)“ (nur ein Gerüst, nicht rechtlich geprüft – bitte unter Vorlagen anpassen; DB 17 legt es
  in vorhandenen Installationen einmal an). Ausgelöst wird es im Modul Personal (ab 0.1.0-beta.54): `/signatur/?personal=<Kennung>` löst den
  Auftrag ein (`Personalauftrag`, höchstens eine Stunde alt, nur einmal) und schickt den Vorgang ans Pad des Arbeitsplatzes. Nach der
  Unterschrift geht das PDF an Personal (Ablage „In der Akte im Modul Personal abgelegt“), nie nach T2med; keine Einwilligung, kein
  Rechnungsversand. Vorlagen dieser Art stehen nicht in der Auswahl für Patienten. Austauschordner `personal_signatur`; der Pad-Dienst darf
  dort schreiben.
- Nur mit Tests geprüft; nicht am Pad, nicht auf der VM.

## 0.1.0-beta.87

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-signatur` (vorher `ks-signatur`), Datenordner `/var/lib/praxisherz/signatur`, Dienste `praxisherz-signatur-…`, Programm unter `/opt/praxisherz/signatur`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.86

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Meldungen `p.notice`/`p.error` wie die Basis (auch im Editor, Fehler mit `role="alert"`); Pad aus der Suche „Anlegen“ statt „Hinzufügen“; Leerzustand der Vorlagenliste als `leerstand`; Suchfelder „Patient, Vorgang oder Dokument suchen“, „Vorlage suchen“. Nicht am Pad, nicht auf der VM.

## 0.1.0-beta.85

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Ohne Patienten aus T2med ist die leere Patientenkarte ein Suchfeld im Telefonbuch, daneben „Von Hand“; die Wahl füllt Name, Geburtsdatum und Patientennummer des neuen Vorgangs und gilt für alle Module im selben Tab.
- **Ablage mit Patientennummer:** Vorgänge merken die Patientennummer (DB 16, Spalten `nummer`, `vorname`, `nachname`); mit der Einstellung „ohne Akte“ legt Signatur auch solche Vorgänge über die Anmeldung der Basis in T2med ab (Suche nach Nachname und Geburtsdatum, die Patientennummer muss genau passen), sonst wie bisher „manuell“.
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.84

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.83

- **Sicherer und sparsamer (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Schreibende Anfragen nur von Seiten dieses Servers; Live-Vorschau des Pads fragt alle 2 s (vorher 1,5 s) und nicht im Hintergrund-Tab; scheitert das Speichern eines Favoriten, erscheint eine Meldung.
- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Einrichtungspunkt „Vertragstexte der Praxis anpassen“ führt in den Editor (vorher zu einer Stelle der Einstellungen, die es nicht mehr gibt).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.82

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Löschen fragt immer mit der Löschrückfrage der Basis und der genauen Frage (`data-loeschen`, auch beim Textknopf); Dokumentansicht mit „Signatur“ über dem Titel, Patient darunter.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.81

- Austauschordner mit Telefon (Patient des Tabs auch im Telefon, Basis 0.22.0-beta.257 nötig – ältere Basis lehnt mehr als fünf Austauschordner ab). Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.80

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** Vorgemerkte Kontaktdaten (Telefon/E-Mail) schreibt die Ablage in T2med nach der Unterschrift von selbst
  zurück (`Ablage` ruft `Seite::kontaktUebernehmen`, einmal, Fehler nur ins Protokoll). Das zuletzt gewählte Pad (`sg-pad`) und die Druck-Haken
  (`sg-druck`) merkt sich der Browser.
- Nicht am Pad, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.79

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Patientenkarte mit Herz und Personensymbol aus den Symbolen der Basis (vorher eigene
  Zeichnung), „Entfernen“ ist eine Mülltonne (`KienzleModul::patientWeg`, core_api 5). „Einstellungen“ im Seitenkopf mit Zahnrad **und** Text; Seite
  durchgehend 1400 px breit (alte Regeln mit 940/1180 px entfernt). Akte per Klick auf die Karte gibt es in Signatur noch nicht (der Startcode kennt die
  Patientennummer nicht). Braucht Basis 0.22.0-beta.255. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.78

- **Patient gilt in allen Modulen dieses Tabs (Wunsch des Nutzers, braucht Basis 0.22.0-beta.254):** Routen `/patient-uebergabe` (weitergeben, `Start::uebergeben`) und `/uebergabe-einloesen` (übernehmen, `Start::ausUebergabe`, Patient sofort geladen, Zugang endet wie beim ursprünglichen Aufruf); Austauschordner neu mit Sono. `app.js`: übernimmt beim Öffnen den Patienten des Tabs, „Entfernen“ vergisst ihn auch für die anderen Module. Mit älterer Basis bleibt alles wie bisher. Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.77

- **Schneller Aufruf aus T2med (Wunsch des Nutzers, wie Kasse 2.3.4-beta.114):** Der Starter antwortet sofort, der Browser öffnet direkt das Modul (`/#launch=…&m=signatur` unter dem Modulpfad, ohne Umweg über die Startseite), der Patient wird erst danach aus T2med geladen (`Start::nachDerAntwort` mit `fastcgi_finish_request`). Das Einlösen wartet bis `Start::LADEN_SEKUNDEN` = 25 s; ein Fehler beim Laden erscheint im Browser (Spalten `starts.laedt|fehler`, DB 15). Der Browser zeigt solange „Patient wird aus T2med geladen …“. T2med-Abrufe nutzen die wiederverwendete Verbindung der Basis (`KienzleFhir`). Nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.76

- Kennung gegenüber T2med (User-Agent) heißt jetzt `praxisherz-signatur` statt `kienzle-signatur`. Wunsch des Nutzers 11.12.2026. Nicht gegen echtes T2med bzw. den echten SIP-Anbieter geprüft.

## 0.1.0-beta.75

- **Ablage nach mehr als 4 Stunden** (Wunsch des Nutzers): Einstellungen → „Ablage nach mehr als 4 Stunden“ (nur Admin, Vorgabe aus, nur nach
  Freigabe durch T2med). Ist der Aufruf aus der Akte abgelaufen, holt die Ablage im Hintergrund einen neuen Kontext über die Anmeldung der
  Basis (T2med-ID des Patienten, Geburtsdatum muss passen). Vorgänge aus der Kasse und ohne T2med-Aufruf bleiben wie bisher. Braucht Basis
  0.22.0-beta.215 für diese Einstellung. Verbindung `t2med_geraet` (freiwillig). Nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.74

- **T2med-Zugriff über die Basis:** Für die Praxis ändert sich nichts Sichtbares; Anfragen, Prüfung des Zertifikats und Fehlermeldungen kommen jetzt aus der Basis (`\KienzleFhir`). Braucht Basis 0.22.0-beta.211 oder neuer (`core_api = "4"`); eine ältere Basis lehnt das Modul ab, also zuerst die Basis aktualisieren. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.1.0-beta.73

- **„Zur Kasse“ ist sicherer:** Der T2med-Zugang liegt bei der Übergabe nicht mehr lesbar auf dem Server, sondern verschlüsselt; der Schlüssel steht
  nur in der einmaligen Adresse im Browser. Nicht eingelöste Übergaben verschwinden nach zwei Minuten von selbst.
  **Bitte die Kasse zusammen mit der Signatur aktualisieren** (Kasse ab 2.3.4-beta.103), sonst meldet „Zur Kasse“ „Übergabe abgelaufen“.
- Nicht mit T2med, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.72

- **Sicherheit: Der Patient eines Vorgangs gehört fest zum Aufruf aus T2med.** Bisher kamen Name und Patienten-Kennung aus dem Formular;
  ein Dokument oder eine geänderte Telefonnummer hätte so in der Akte eines anderen Patienten landen können. Jetzt merkt sich das Modul
  beim Aufruf aus T2med den Patienten (Kennung, Name, Geburtsdatum) und nimmt die Kennung nur noch von dort; passen Name oder
  Geburtsdatum nicht dazu, wird der Vorgang abgelehnt. Ist der Aufruf älter als vier Stunden, muss der Patient neu aus T2med
  aufgerufen werden (oder „Anderen Patienten wählen“). Nur mit Tests geprüft; nicht mit T2med.

## 0.1.0-beta.71

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüwege an die heutige Seitenleiste angepasst (Einrichtung → Module, Einrichtung → T2med, Einrichtung → Verbindungen). Keine Änderung am Programm.

## 0.1.0-beta.70

- **Rechnungsversand: Passwortweg wählen** (Wunsch des Nutzers, wie im Fragebogen): Die Einzelauswahl „Rechnungsversand“ kennt zusätzlich
  „per E-Mail, Passwort per SMS“ und „per E-Mail, Passwort ist das Geburtsdatum“. Im Editor lässt sich eine Möglichkeit **vorbelegen**
  („Vorbelegt“); am Pad ist sie dann schon angekreuzt und kann geändert werden. Die Kasse verschickt dem Patienten so, wie er es gewählt hat.
- Der Patient bestätigt die Wahl mit seiner Unterschrift unter dem Dokument (Wahl und Unterschrift stehen im selben PDF). Schreiben Sie in den
  Text der Frage, dass er den Versand so wünscht. Vorhandene Vorlagen ändern sich nicht von selbst: Frage im Editor anpassen.
- Keine Entwürfe gezeigt. Wortlaut nicht rechtlich geprüft; nicht am Pad und nicht auf der VM geprüft.

## 0.1.0-beta.69

- **Rechnungsversand am Pad wählen** (Wunsch des Nutzers, wie im Modul Fragebogen): Im Editor bekommt eine Einzelauswahl den Haken
  „Rechnungsversand“; je Möglichkeit legen Sie fest, was sie bedeutet (Brief, Brief mit Duplikat, E-Mail). Nach der Unterschrift geht die Wahl an
  die Kasse und ist dort die Voreinstellung für diesen Patienten. E-Mail-Adresse und Handynummer kommen aus dem Baustein „Patientendaten“ (am Pad
  bestätigt oder geändert), sonst aus dem Vorgang. Nötig sind Name und Geburtsdatum des Patienten (Start aus T2med oder aus der Kasse). In der
  Vorgangsliste steht „Rechnungsversand laut Patient: …“.
- Nur mit Tests geprüft; nicht am Pad, nicht auf der VM. Es wurden keine Entwürfe gezeigt (Aufbau wie im Fragebogen).

## 0.1.0-beta.68

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Vorgangsliste, QR-Code vom Pad nehmen, Einstellungen); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.67

- **Erklärungen hinter dem „?“:** Lange graue Erklärtexte unter Überschriften der Einstellungen erscheinen jetzt erst nach einem Klick auf das runde „?“ neben der Überschrift.
- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.66

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.65

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.64

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.63

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM. Vorgänge mit Patient aus T2med tragen die gemeinsame Marke mit rotem Herz und „T2med“.
- **Rückfragen an Ort und Stelle** statt Browser-Fenster (z. B. vor dem Löschen oder erneuten Senden): Frage mit ✓ und ✕ direkt am Knopf; Fehlermeldungen erscheinen auf der Seite.
- **Einstellungen im neuen einheitlichen Aufbau** (Bereiche links mit Zustandspunkt, Inhalt rechts).

## 0.1.0-beta.62

- **QR-Code vom Pad nehmen:** `padqr.py` beendet die Anzeige, sobald der Fragebogen `pad-qr/<kennung>.weg` ablegt (`weg_marke`, Ergebnis „weggenommen“); der Pad-Dienst räumt
  übrig gebliebene Marken nach 10 Minuten weg. Mit Tests geprüft; nicht am echten Pad.

## 0.1.0-beta.61

- **QR-Code des Fragebogens am Pad** (Wunsch des Nutzers): neuer Austauschordner mit dem Modul Fragebogen (`[[exchange]] module = "fragebogen"`,
  `/var/spool/kienzle/austausch/fragebogen_signatur`, im Pad-Dienst als `KIENZLE_AUSTAUSCH_FRAGEBOGEN` und in `ReadWritePaths`). Der Pad-Dienst meldet die Namen der
  eingerichteten Pads in `pads.json` (`paddienst.pads_melden`) und zeigt Aufträge `pad-qr/<kennung>.json` auf dem ersten freien Pad (`qr_einsammeln` → `lib/padqr.py`,
  Seite `padseiten.qrseite` mit Knopf „Fertig“). Die Anzeige endet mit „Fertig“, nach 3 Minuten oder sobald ein Vorgang der Signatur für dieses Pad wartet. Aufträge,
  die 5 Minuten kein freies Pad finden, verfallen. Nur das erwartete Format wird angenommen (quadratische 0/1-Matrix, kurze Texte).
- Mit Tests geprüft (Ersatzgerät); nicht an einem echten Pad.

## 0.1.0-beta.60

- **Aus der Kasse direkt ans Pad** (Wunsch des Nutzers): Ist für eine der übergebenen IGeL-Leistungen eine Vorlage hinterlegt (GOÄ-Ziffer oder Name unter „IGeL-Leistungen“ der Vorlage), legt Signatur den Vorgang sofort an und schickt ihn ans Pad – ohne Klick auf „Vorgang anlegen und ans Pad senden“. Passen mehrere Vorlagen, erscheint oben der Kasten „Für diese Leistungen sind mehrere Vorlagen hinterlegt“ mit je einem Knopf; ein Klick schickt die gewählte ans Pad. Ohne hinterlegte Vorlage bleibt es wie bisher beim vorgewählten IGeL-Vertrag zum Bestätigen.
- **Pad-Vorwahl bei mehreren Pads:** das Pad, dessen Arbeitsplatz wie der PC heißt (Praxisherz-Agent), sonst das in diesem Browser zuletzt gewählte. Ist keines bekannt, bittet die Seite einmal um die Wahl.
- Mit Tests und in der lokalen Vorschau mit Chromium geprüft, nicht auf der VM und nicht am Pad.

## 0.1.0-beta.59

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.58

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.

## 0.1.0-beta.57

- **Abmeldung bei Untätigkeit wirkt jetzt auch hier** (Wunsch des Nutzers): Abfragen, die die Seite von selbst wiederholt (Live-Vorschau des Pads), tragen die Kennung `X-Praxisherz-Hintergrund` und verlängern die Sitzung nicht mehr. Zwei Minuten vor der Abmeldung erscheint die gelbe Leiste der Basis mit „Angemeldet bleiben“.
- Mit Tests geprüft, nicht auf der VM und nicht hinter echtem nginx.

## 0.1.0-beta.56

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): `GET /signatur/hinweise` liefert mit dem Recht „vorgaenge“ die Zahl der Vorgänge, die auf die Unterschrift warten, und der Vorgänge mit Fehler. Daraus entstehen die Karte „Mein Überblick“, der Zähler neben „Signatur“ in der Seitenleiste und die Zahl im Titel des Browser-Tabs. Nur Zahlen, keine Patientennamen. Braucht Basis 0.22.0-beta.73.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.55

- **Vorgangsspalte der Startseite neu (wie in der Kasse, Wahl des Nutzers):** 380 px breit; Reiter Offen | Erledigt | Archiv | Alle mit Anzahl, Suche nach Name oder Dokument, Chips nach Dokumentart, Drehpfeil. Jede Zeile hat einen farbigen Seitenstreifen (gelb wartet, blau am Pad, grün unterschrieben/abgelegt, rot Fehler, grau abgebrochen). Alle Aktionen sind runde Symbolknöpfe im selben Stil: Ansehen, **Zum Pad senden** (grün hervorgehoben), Vom Pad nehmen, **Abbrechen** (am Pad), Archivieren bzw. Zurückholen, Löschen mit Rückfrage. Archivierte Vorgänge der letzten 7 Tage stehen im Reiter „Archiv“. Braucht Basis 0.22.0-beta.72. Mit Tests und im Vorschau-Browser geprüft, nicht auf der VM und nicht mit Pad.

## 0.1.0-beta.54

- Menüwege in Hinweisen und Hilfetexten nach der neuen Seitenleiste der Basis (0.22.0-beta.71): „Einrichtung → Praxisdaten/Server/Arbeitsplätze/T2med/Verbindungen/Dienste/Sicherung/Updates/Module/Sicherheit“ statt „Praxis → …“ bzw. „Betrieb → …“. Die Suche der Seitenleiste springt mit `?suche=` in die Vorgangsliste (auch Archiv). Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.53

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.52

- Meldungen zur T2med-Verbindung verweisen auf „Praxis → T2med“ (neue Seite der Basis ab beta.57) statt auf „Praxis → Verbindungen“. Mit Tests geprüft.

## 0.1.0-beta.51

- Menüwege in Meldungen nach der neuen Seitenleiste (Praxis → Verbindungen, Betrieb → Module), ungenutzte Stilregeln entfernt. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.50

- Hinweise auf die früheren Aufrufadressen `kienzle-signatur://` entfernt (nur noch `praxisherz-signatur://`). Mit Tests geprüft.

## 0.1.0-beta.49

- Neu veröffentlicht nach dem Bereinigen der Git-Geschichte (gleicher Inhalt wie die vorige Vorabversion). Die vorigen Vorabversionen bitte auf GitHub löschen.

## 0.1.0-beta.48

- **Kleinere PDFs in Fremdsprachen:** Statt der ganzen Schrift (etwa 0,7 MB) wird nur noch der Ausschnitt mit den benutzten Zeichen eingebettet (meist unter 30 KB). Dafür kommt das Paket `python3-fonttools` dazu (wird mit dem Modul installiert); fehlt es, wird wie bisher die ganze Schrift eingebettet.
- Verweise auf fremde Produkte aus Code und Texten entfernt.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.47

- **Vorlage je IGeL-Leistung:** Im Editor unter „Weitere Einstellungen“ GOÄ-Ziffern oder Leistungsnamen eintragen. Kommt eine dieser Leistungen aus der Kasse, ist diese Vorlage vorgewählt; sonst der Standard-IGeL-Vertrag.
- **Gültigkeit von Einwilligungen:** Häkchen „Einwilligung mit Ablauf“ je Vorlage (Datenschutz vorbelegt), Dauer zentral unter Einstellungen (Standard 24 Monate). Bei der Dokumentwahl steht je Patient „Einwilligung gültig bis …“ bzw. „abgelaufen am …“. Gemerkt werden nur ein Schlüssel des Patienten (T2med-Nummer oder Prüfsumme aus Name und Geburtsdatum), Vorlage und Zeitraum; ein Jahr nach Ablauf gelöscht.
- **Zweite Unterschrift** (z. B. Ärztin/Arzt bei der Aufklärung): Bezeichnung je Vorlage; am Pad folgt nach dem OK des Patienten ein zweites Feld, im PDF eine zweite Unterschriftszeile.
- **Sprachfassungen mit DeepL:** Im Editor „Übersetzen in …“ (Englisch, Türkisch, Russisch, Ukrainisch, Polnisch, Französisch, Italienisch, Spanisch, Rumänisch, Griechisch). Platzhalter und Formatierung bleiben erhalten, der Eintrag für die Akte bleibt deutsch. Das Ergebnis ist eine eigene, zunächst nicht freigegebene Vorlage zum Prüfen; auf der Startseite wählt man die Sprache an der deutschen Vorlage. Am Pad erscheinen auch die Bedienwörter in der Sprache, im PDF wird bei Bedarf die Schrift DejaVu Sans eingebettet (dann etwa 0,7 MB je PDF). Arabisch fehlt noch (Schrift von rechts nach links).
- Datenbank 13. Mit Tests (DeepL und Pad nachgebaut) und im Browser ohne Server geprüft, **nicht mit DeepL, nicht am Pad, nicht auf der VM**.

## 0.1.0-beta.46

- **Vorlagen exportieren und importieren:** Im Editor unter den Vorlagen „Alle exportieren“ und „Importieren …“, oben am Dokument ein Symbol zum Exportieren der gewählten Vorlage. Die Datei (JSON) enthält Titel, Art, Gruppen, Kürzel und Bausteine samt Bildern, keine Vorgänge und keine Patientendaten.
- Der Import legt immer neue Vorlagen an (gleicher Titel → „(Import)“), prüft alles wie beim Speichern im Editor und übernimmt nur ganz oder gar nicht. Höchstens 20 MB, roh hochgeladen.
- Mit Tests und im Browser (ohne Server) geprüft, nicht auf der VM.

## 0.1.0-beta.45

- **Dokumentliste auf der Startseite:** Suchfeld oben (Namensteile), Filter „Alle“, „★ Favoriten“ und je Gruppe, Zeile „Zuletzt“ mit den zuletzt verwendeten Vorlagen (Klick wählt sie). Stern je Vorlage: Favoriten stehen oben (gilt für die ganze Praxis, wie im Fax). Vorgewählt ist die zuletzt verwendete Vorlage.
- **Gruppen (Tags) je Vorlage:** Feld „Gruppen“ im Editor (mit Komma trennen, Vorschläge Aufklärungen, Administratives, IGeL); bestehende Vorlagen bekommen die Gruppe aus ihrer Dokumentart. Die Vorlagenliste im Editor ist nach Gruppen geordnet und durchsuchbar.
- Editor: Zeilen im Dokument nutzen die volle Breite (Art des Bausteins steht darüber), Titel über die ganze Zeile.
- Datenbank 12 (`vorlagen.favorit|gruppen`). Mit Tests und im Browser (ohne Server) geprüft, nicht auf der VM.

## 0.1.0-beta.44

- **Eintrag in die Akte je Baustein:** Im Editor hat jeder Baustein (außer Trennlinie und Seitenumbruch) ein Feld „Eintrag in die Akte“ mit eigenem, meist kürzerem Text; `{{antwort}}` setzt die Antwort am Pad ein (ja/nein, gewählte Möglichkeit, Werte). Leer = der Baustein erscheint nicht im Eintrag.
- **Kürzel der Vorlage** (Feld neben der Dokumentart, z. B. „EINW“; ohne Angabe „SIGN“). Nach der Unterschrift geht zuerst das PDF, dann der Eintrag als Freitext mit diesem Kürzel an T2med – direkt (Start aus T2med) oder über die Kasse. Scheitert nur der Eintrag, bleibt das PDF abgelegt und der Vorgang zeigt einen Hinweis.
- **Neuer Vorgang:** „Leistung oder Thema“ und „Betrag in Euro“ entfallen (Inhalte stehen jetzt in der Vorlage; Werte aus der Kasse kommen weiter mit).
- Datenbank 11 (`vorlagen.kuerzel`, `vorgaenge.kuerzel|akte`). Mit Tests geprüft, **nicht mit T2med und nicht auf der VM**.

## 0.1.0-beta.43

- **Bausteine am Pad:** Das Pad zeichnet die Bausteine selbst (`lib/padformular.py`): Ankreuzfelder und Auswahl durch Antippen, Text mit Formatierung, Aufzählungen, Bilder, Trennlinien, Seitenumbrüche. Fragen bleiben mit ihren Möglichkeiten auf einer Seite.
- **Pflichtfelder:** „Weiter zur Unterschrift“ geht erst, wenn alle mit * markierten Angaben ausgefüllt sind; sonst springt das Pad zur ersten fehlenden Angabe und zeigt einen Hinweis.
- **E-Mail und Telefon am Pad ändern:** „Ändern“ öffnet eine Bildschirmtastatur (E-Mail: Buchstaben und „123“, Telefon: Ziffern), die Eingabe wird geprüft. Geänderte Werte stehen im PDF („am Pad geändert“) und werden für T2med vorgemerkt (Knopf „Kontaktdaten in T2med übernehmen“ in der Liste, nur bei Start aus T2med).
- **Antworten:** gespeichert am Vorgang, im PDF als „[X]“/„( )“.
- Höchstens 32 Tastflächen je Seite (die Grenze des Pads ist nicht dokumentiert). Mit Tests (Ersatz-Pad) geprüft, **nicht am echten Pad und nicht auf der VM**.

## 0.1.0-beta.42

- **Neuer Editor (Entwurf C):** links die Bausteine (anklicken oder ins Dokument ziehen) und die Vorlagen, in der Mitte das Dokument als Zeilen (verschieben per Griff oder Pfeil, kopieren, entfernen), rechts die Eigenschaften der gewählten Zeile und eine Vorschau am Pad mit Beispielwerten.
- Bausteine: **Text** mit Formatierung (fett, kursiv, unterstrichen, Aufzählung, nummerierte Liste, Überschrift, Platzhalter), **Patientendaten** (E-Mail/Telefon, „am Pad änderbar“), **Ankreuzfeld**, **Einzel-** und **Mehrfachauswahl** (je mit „Pflichtfeld“), **Aufzählung**, **Bild** (PNG/JPEG bis 3 MB, Breite wählbar), **Trennlinie**, **Seitenumbruch**.
- **Fassungen:** Jede inhaltliche Änderung einer Vorlage zählt die Fassung hoch; der Vorgang merkt sich die unterschriebene Fassung (klein in der Liste „Vorgänge“) und den festen Stand der Bausteine.
- Bestehende Vorlagen werden zu einem Text-Baustein (Datenbank 10). Bis der Pad-Dienst die Bausteine selbst zeichnet (nächster Schritt), zeigt das Pad sie als Text mit „[ ]“ und „( )“.
- Mit Tests und im Browser (Editor, ohne Server) geprüft, nicht auf der VM.

## 0.1.0-beta.41

- **Kopf wie in der Kasse:** Reiter **Start · Vorgänge · Editor**, rechts ein kleines Zahnrad für die Einstellungen. Die Vorlagen stehen jetzt unter „Editor“ (der neue Baustein-Editor folgt), die Einstellungen enthalten die Pads.
- **Archivieren:** In der linken Spalte der Startseite hat jeder Vorgang die Symbole **Archivieren** und **Löschen** (rot, mit Rückfrage). Archivierte Vorgänge stehen unter „Vorgänge“ mit dem Filter „Archiv“ und lassen sich zurückholen (Datenbank 9, Spalte `archiviert`).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.40

- Texte: „die Suite“/„der Suite“ heißt jetzt überall „Praxisherz“. Nur Texte geändert, mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.39

- **Neue Aufrufadresse aus T2med: `praxisherz-signatur://…`**. Die frühere Adresse `kienzle-signatur://…` funktioniert weiter. Braucht Basis 0.22.0-beta.32. Mit Tests geprüft, nicht auf der VM und nicht mit T2med.

## 0.1.0-beta.38

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite; Wunsch von T2med nach einem unterscheidbaren Namen).
- Nur Texte geändert. Ersetzt 0.1.0-beta.37 (Zwischenstand mit anderem Namen, bitte nicht verwenden).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.36

- **Kein Demo-Schlüssel mehr (Vorgabe von T2med).** Ohne T2med-API-Schlüssel in der Basis (Verwaltung → Verbindungen → T2med) gibt es keine Verbindung zu T2med; die Signatur meldet das klar.
- Mit Tests geprüft. **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 0.1.0-beta.35

- **Neu: „Zur Kasse“ auch bei Patienten direkt aus T2med.** Der Knopf in der Patientenkarte gibt den Patienten samt T2med-Zugang an die Kasse weiter: über den gemeinsamen Ordner, einmalig, höchstens 5 Minuten, im selben Tab. Dort kann gleich kassiert werden, und die Zahlung geht in die Akte. Voraussetzung: Kasse ist installiert und für den Benutzer sichtbar, der Aufruf aus T2med ist höchstens 4 Stunden alt.
- Mit Tests geprüft. **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 0.1.0-beta.34

- **Neu: Live-Vorschau des Pads** (Vorschlag A). Liegt ein Vorgang am Pad, zeigt seine Karte links in „Vorgänge“ ein kleines Bild der Seite, die der Patient gerade sieht. Darunter steht der Stand, z. B. „Live · Unterschriftsseite 3 von 3 · wird unterschrieben“; die Anzeige erneuert sich etwa alle 1,5 Sekunden. So kann man am Empfang helfen, etwa „bitte auf Weiter tippen“.
  - Die Striche der Unterschrift selbst erscheinen nicht im Bild, nur ob schon unterschrieben wird.
  - Bild und Stand schreibt der Pad-Dienst in den Datenordner (`vorschau/`) und löscht sie nach dem Vorgang; abrufbar nur mit dem Recht „Vorgänge“.
- Die Seite lädt jetzt erst neu, wenn der Vorgang das Pad verlässt, statt alle 5 Sekunden.
- Mit Tests und in der Vorschau geprüft. **Nicht am echten Pad und nicht auf der VM geprüft.**

## 0.1.0-beta.33

- **Patientenkarte oben (Entwurf B3, wie in der Kasse):**
  - Etikett mit Herz „T2med“ bei Patienten aus T2med, sonst neutral; Name groß.
  - Knopf **„Zur Kasse“** bei Übergaben aus der Kasse.
  - Knopf **„Entfernen“** statt „Anderen Patienten wählen“.
  - Ohne Patient trägt die Karte das Namensfeld.
- **Der Patient bleibt erhalten** (in diesem Browser-Tab): beim Wechsel zu „Alle Vorgänge“ oder „Einstellungen“, nach dem Anlegen eines Vorgangs und beim Wechsel zur Kasse und zurück, bis „Entfernen“.
- **Zurück zur Kasse nach der Unterschrift:** Ein Vorgang aus der Kasse springt nach der Unterschrift von selbst zur Kasse zurück, damit gleich bezahlt werden kann (IGeL mit Unterschrift). Bei Übergaben aus der Kasse ist der IGeL-Vertrag vorgewählt.
- **Ein Klick weniger:** „Vorgang anlegen und ans Pad senden“ schickt den neuen Vorgang gleich ans Pad, wenn es frei ist; sonst wartet er wie bisher.
- Seiten so breit wie die Kasse (1400 px).
- In der Vorschau und mit Tests geprüft. **Nicht am Pad und nicht auf der VM geprüft.**

## 0.1.0-beta.32

- **Neu: Unterschriebenes PDF in die T2med-Akte.** Kurz nach „OK“ am Pad legt die Signatur das PDF als Anhang (`DocumentReference`, Profil „Anhang“) in der Akte des Patienten ab:
  - **Vorgang aus der Kasse** („Zur Unterschrift“): Das PDF geht über einen gemeinsamen Austauschordner an die Kasse. Die Kasse schreibt es mit ihrem T2med-Zugang in die Akte und meldet das Ergebnis zurück (Entscheidung: Rückgabe an die Kasse).
  - **Vorgang mit Start aus T2med:** Die Signatur schreibt selbst, solange der Aufruf höchstens 4 Stunden alt ist.
  - **Ohne T2med** (Patient von Hand eingegeben): Das PDF bleibt in der Signatur („Nicht automatisch in T2med abgelegt“).
- In der Vorgangsliste steht der Stand der Ablage. Nach einem Fehler, etwa einem abgelaufenen Zugang, gibt es „Erneut in T2med ablegen“; die Meldung nennt den Grund und die Auskunft von T2med.
- Neu als Voraussetzung: `core_api = "2"` (Austauschordner mit der Kasse, Basis ab 0.22.0) und das Paket `php-curl`. Vorgänge, die vor diesem Update unterschrieben wurden, werden nicht von selbst abgelegt; dafür gibt es den Knopf „In T2med ablegen“.
- Geprüft mit Tests (Aufbau der `DocumentReference` nach dem T2med-Integrationsleitfaden, Austausch mit der Kasse, Fehlerfälle). **Nicht gegen echtes T2med und nicht auf der VM geprüft: bitte zuerst mit einem Testpatienten.**

## 0.1.0-beta.31

- **Neu: PDF des unterschriebenen Dokuments** (Entwurf C). Kopf mit Praxis links und Patient (mit Geburtsdatum) rechts, Titel, Dokumenttext (mehrseitig mit „Seite x von y“). Unten links ein Kasten „Unterschriftsnachweis“ mit Zeitpunkt, Pad, Vorgang und Prüfsumme der Unterschriftsdaten, rechts die Unterschrift. Echtes Text-PDF (durchsuchbar, wenige KB), erzeugt vom Pad-Dienst direkt nach „OK“ und für schon unterschriebene Vorgänge nachträglich. Es liegt nur im Datenordner (0600).
- **Neu: „Ansehen“ in der Vorgangsliste:** Unterschriebene Vorgänge öffnen das PDF in einem neuen Fenster („PDF ansehen“), alle anderen zeigen den eingesetzten Text.
- Vorgänge merken sich Geburtsdatum und Praxisangaben für das PDF (Schema 7).
- Löschen eines Vorgangs (von Hand oder nach 30 Tagen) entfernt auch Unterschrift, Unterschriftsdaten und PDF. Vorher blieben sie liegen.
- Geprüft mit Tests (PDF-Aufbau, Text, Seitenumbruch, Nachholen). **Nicht am echten Pad und nicht im Browser auf der VM geprüft.** Das PDF entsteht erst, wenn der Pad-Dienst nach dem Update läuft.

## 0.1.0-beta.30

- **Fehler behoben: Unterschrift kam am Pad nicht an** („Stiftereignisse 0“, „Noch keine Unterschrift erkannt“ in Dauerschleife). Ursache war die Absicherung des Pad-Dienstes: Er durfte keine Netlink-Abfragen stellen (`RestrictAddressFamilies`), mit denen die signotec-Bibliothek die Netzwerkadressen des Servers ermittelt. Die Tasten kamen trotzdem an, die Stiftpunkte nicht. Jetzt ist `AF_NETLINK` erlaubt, alle anderen Schutzeinstellungen bleiben.
- Am echten Pad (signotec Delta, Ethernet) mit dem Ablauftest unter denselben Schutzeinstellungen geprüft: ohne Netlink 0, mit Netlink 64 Stiftpunkte. Der Dienst selbst wird nach dem Update geprüft.

## 0.1.0-beta.29

- Neu: `lib/padablauf.py` (Ablauftest am Pad mit mehreren Seiten, Wegwerf-Datenbank): `sudo systemctl stop kienzle-signatur-pad; sudo -u ks-signatur python3 /opt/kienzle/signatur/current/lib/padablauf.py <IP> 1002`; danach Dienst wieder starten. Zeigt im Protokoll Aufnahmestart, Stiftereignisse und Ergebnis. Mit `PADABLAUF=direkt` (vor `python3`: `sudo -u ks-signatur env PADABLAUF=direkt python3 …`) ohne Textseiten, gleich die Unterschriftsseite. Nur Werkzeug zur Fehlersuche, nicht am Pad geprüft.

## 0.1.0-beta.28

- **Pad-Dienst an den funktionierenden Aufnahmetest angeglichen** (im Test `padsign.py` kommen die Stiftpunkte an, im Dienst bisher keine): Anzeigeziel wird wie im Test nach dem Löschen der Seite gesetzt, kein Statusabruf mehr zwischen Aufnahmestart und Unterschrift. **Nicht geprüft:** echtes Pad; falls weiterhin 0 Stiftereignisse, Protokoll `journalctl -u kienzle-signatur-pad` schicken.

## 0.1.0-beta.27

- **Aufnahmetest mit Varianten (Fehlersuche „keine Stiftpunkte“):** Der einfache Test (`padsign.py`) nimmt am Delta eine Unterschrift auf (Rohdaten 1268 Bytes), der Pad-Dienst bekommt dagegen keine Stiftpunkte. Der Test lässt sich jetzt mit `PADSIGN=bild` (Seite wie im Dienst, als Bild) und/oder `PADSIGN=stop` (mit Anhalten statt Bestätigen abschließen) starten und meldet am Ende die Zahl der Stiftereignisse. Damit lässt sich eingrenzen, was im Dienst anders ist. Nicht am echten Pad geprüft.

## 0.1.0-beta.26

- **Fehlersuche Pad: Bereich der Stiftpunkte im Protokoll.** Bei „OK“ nennt die Protokollzeile jetzt zusätzlich, in welchem Bereich (x, y) und mit welchem größten Druck Stiftpunkte ankamen („Bereich keine“, wenn das Pad nichts meldet). Daran sieht man, ob die Punkte außerhalb des Unterschriftsfelds liegen oder gar nicht ankommen. Nicht am echten Pad geprüft.

## 0.1.0-beta.25

- **Patient immer oben rechts wie in der Kasse:** Der Kasten ist stets sichtbar; ohne Vorwahl steht darin das Namensfeld (manuelle Eingabe), nach Übernahme aus T2med oder Kasse der Name mit „Anderen Patienten wählen“. Darunter die Dokumentauswahl.
- **IGeL-Vertrag der Kasse ist fest:** Die älteste Vorlage der Art IGeL kann nicht gelöscht oder abgeschaltet werden und bleibt Art IGeL; der Text ist frei bearbeitbar.
- **Vorgangsliste wie in der Kasse:** Links die Vorgänge der letzten 7 Tage, neuester oben, mit „Zum Pad senden“ und „Löschen“; „Abbrechen“ nur, solange der Vorgang am Pad liegt (dann kein Löschen). Löschen geht nun in jedem Status außer „am Pad“.
- Einrichtungsleitfaden: erster Punkt „Benötigte Hardware“ (signotec Delta, Ethernet oder PoE-Ethernet). Nicht auf dem Server geprüft.

## 0.1.0-beta.24

- **Start aus T2med: HTTP 403 behoben (wahrscheinliche Ursache):** Die Kasse nimmt den öffentlichen T2med-Demo-Schlüssel, wenn unter Verwaltung → Verbindungen → T2med kein API-Schlüssel steht; Signatur schickte dann einen leeren Schlüssel und T2med lehnte den Abruf des Patienten ab. Signatur macht es jetzt wie die Kasse. Bei 401/403 nennt die Meldung (und `starter.log` am PC) den API-Schlüssel und den Drittanbieter-Zugriff als Ursache. Nicht gegen echtes T2med geprüft.

## 0.1.0-beta.23

- **Neues Layout der Startseite wie in der Kasse:** Links die offenen Vorgänge (am Pad zuerst, mit den Knöpfen zum Vorgang), rechts groß der Patient und darunter die Dokumentauswahl als Liste mit Auswahlpunkten (statt Auswahlfeld) und dem Knopf „Vorgang anlegen“. Auf schmalen Bildschirmen stehen die Spalten untereinander.
- Symbole vor „Start“, „Alle Vorgänge“ und „Einstellungen“ im Seitenkopf. Nicht auf dem Server geprüft.

## 0.1.0-beta.22

- **Vorgewählter Patient oben:** Beim Start aus T2med (und bei der Übergabe aus der Kasse) erscheint oben ein Kasten mit Name und Geburtsdatum des Patienten. Das Patientenfeld in „Neuer Vorgang“ ist dann ausgeblendet; „Anderen Patienten wählen“ im Kasten setzt alles zurück. Nicht auf dem Server geprüft.

## 0.1.0-beta.21

- **Name und Anrede als Platzhalter:** `{{vorname}}`, `{{nachname}}`, `{{anrede}}` (Herr oder Frau) und `{{briefanrede}}` („Sehr geehrter Herr Mustermann“, „Sehr geehrte Frau Musterfrau“, bei divers, unbestimmt oder unbekannt „Guten Tag Vorname Nachname“). Vor- und Nachname sowie das Geschlecht kommen aus T2med und lassen sich in „Neuer Vorgang“ ändern. Einen Titel (Dr., Prof.) kennt die T2med-Schnittstelle nicht.
- **Telefon und E-Mail in T2med übernehmen:** Bei einem Start aus T2med gibt es in „Neuer Vorgang“ das Häkchen „… nach der Unterschrift in T2med übernehmen“. Sind Telefon oder E-Mail geändert, steht der Vorgang mit „Für T2med vorgemerkt“ in der Liste; nach der Unterschrift schreibt der Knopf „Kontaktdaten in T2med übernehmen“ nur diese Angaben (Patient frisch lesen, nur Telefon und E-Mail ersetzen, mit Versionsprüfung zurückschreiben). Es wird nie automatisch geschrieben und nichts gelöscht. Das Zugriffstoken liegt dafür verschlüsselt höchstens 4 Stunden auf dem Server. Bei der Übergabe aus der Kasse gibt es das noch nicht (kommt mit der Rückgabe an die Kasse). Nicht auf dem Server und nicht gegen echtes T2med geprüft: bitte zuerst mit einem Testpatienten.
- **Keine blauen Punkte mehr** im Menü: Auch „Pad-Software hochladen“ ist nur noch ein Hinweis.

## 0.1.0-beta.20

- **Platzhalter für Telefon, E-Mail, Geburtsdatum und Anschrift:** `{{telefon}}`, `{{email}}`, `{{geburtsdatum}}`, `{{adresse}}` stehen in Vorlagen zur Verfügung. Die Daten kommen aus T2med (Start aus T2med und Übergabe aus der Kasse) und lassen sich in „Neuer Vorgang“ unter „Weitere Patientendaten“ noch ändern.
- **Platzhalter per Klick einfügen:** Unter dem Textfeld jeder Vorlage stehen Knöpfe für alle Platzhalter; ein Klick fügt den Platzhalter an der Cursorstelle ein.
- **Übergabe aus der Kasse** öffnet „Neuer Vorgang“ mit Patient, Kontaktdaten und Leistungsliste; Dokument (und Pad) wählt man dort selbst. Nicht auf dem Server geprüft.

## 0.1.0-beta.18

- **Leistungsliste aus der Kasse:** „Neuer Vorgang“ nimmt eine Liste von Leistungen samt Patient entgegen (Übergabe über die Adresse, `#uebergabe=…`). Summe und Leistungen kommen aus der Liste ins Dokument, neuer Platzhalter `{{leistungen}}` (ohne Liste die eingegebene Leistung). Der Vorgang merkt sich Herkunft („kasse“), Verweis auf den Kassenvorgang und die Liste (Schema 4). Das Muster „IGeL-Vertrag“ nutzt `{{leistungen}}`; bereits gespeicherte Vorlagen bleiben unverändert und können den Platzhalter selbst einbauen. PDF, Rückgabe an die Kasse und Speichern in T2med folgen. Nicht auf der VM geprüft.

## 0.1.0-beta.17

- **Abgebrochene Vorgänge wieder aufnehmen:** In der Vorgangsliste hat ein abgebrochener Vorgang jetzt den Knopf „Wieder aufnehmen“. Er kehrt zu „Wartet auf Unterschrift“ zurück, war er schon unterschrieben, zu „Unterschrieben“; am Vorgang steht „Wieder aufgenommen.“ Eine abgelaufene T2med-Verbindung wird wie bisher angezeigt. Nicht im Browser geprüft.

## 0.1.0-beta.16

- **Unterschrift am Pad: Fehlersuche und Umbau beim „OK“.** Das Protokoll aus beta.15 zeigte „0 Punkte erfasst“ bei sichtbarer Unterschrift und keine Stift-Ereignisse der Pad-Bibliothek. Ob die Zahl von `STSignatureStop` überhaupt die Punktzahl ist, ist unklar; deshalb entscheidet jetzt die Größe der Unterschriftsdaten (`STSignatureGetSignData` nach dem Anhalten). Sind Daten da, werden sie gespeichert (ohne `Confirm`, das nur das Display leert).
- Das Protokoll nennt beim Start der Aufnahme das Unterschriftsfeld, die Rückgabe und ob sie läuft, und bei „OK“ Zustand, Stopp-Rückgabe, Datengröße und die Zahl der Ereignisse je Art (4 = Stiftpunkte). Stiftpunkte füllen die Ereignisliste nicht mehr.
- Nicht am echten Pad geprüft. Bitte nach einem Versuch `sudo journalctl -u kienzle-signatur-pad -n 30 --no-pager` ausgeben.

## 0.1.0-beta.15

- Meldungen („Vorgang angelegt“, Fehler) erscheinen direkt beim angeklickten Knopf statt oben auf der Seite (Skript der Basis, Basis ab beta.58). Nicht im Browser geprüft.

## 0.1.0-beta.14

- **Pads: feste Zeilen statt Eingabefelder.** Eingerichtete Pads erscheinen als Zeile mit Name, Arbeitsplatz, Adresse:Port und Status; am Ende ein **Stift** (Bearbeiten, nur dann erscheinen die Felder) und ein **Mülleimer** (Löschen mit Rückfrage). Neu anlegen bleibt darunter.
- **Pad im Netzwerk suchen** (ähnlich der Druckersuche): Die Suche prüft die Adressen 1–254 eines privaten Netzes (Vorgabe: Netz dieses Servers) auf offenen Port 1002 und bietet Treffer zum Hinzufügen an; das gilt für feste Adressen und DHCP. Es gibt kein Suchprotokoll des Herstellers; gefunden wird, was auf Port 1002 antwortet. Gesucht wird nie außerhalb privater Netze (10.x, 172.16–31.x, 192.168.x). Nicht an echtem Pad und echtem Netz geprüft.
- **Anleitung „Pad ins Netzwerk bringen (Servicemenü)“** für Delta und Alpha: Strom trennen, Stift an die obere rechte Ecke, Strom wieder anschließen, Ethernet und feste Adresse oder DHCP wählen, Adresse eintragen. Nach Angaben von signotec.
- **Pad-Software:** Mit hochgeladener Software zeigt der Bereich „✓ erledigt“ und ist zugeklappt; sonst „offen“.
- Neue Tests in `tests/signatur.php`.

## 0.1.0-beta.13

- **Unterschrift verschwand bei „OK“:** Laut Protokoll lag es nicht an der Taste, sondern daran, dass beim Bestätigen keine Unterschrift erfasst war (Fehler -17, „keine Aufnahme gestartet“). Die Pad-Bibliothek leert beim Bestätigen das ganze Display, dadurch erschien das Feld leer und die Aufnahme begann von vorn. Jetzt wird zuerst angehalten (Display bleibt) und die Zahl der erfassten Punkte geprüft: bei 0 Punkten bleibt das Feld stehen, die Aufnahme läuft weiter und die Liste zeigt „Noch keine Unterschrift erkannt“. Das Protokoll nennt die Zahl der Punkte („N Punkte erfasst“).
- Wird auch beim Unterschreiben 0 Punkte gemeldet, liegt es an der Aufnahme selbst; dann bitte das Protokoll erneut ausgeben. Nicht am echten Pad geprüft.

## 0.1.0-beta.12

- **Fehlersuche Pad:** Im Protokoll des Pad-Dienstes steht jetzt auch jedes Ereignis, das keiner Taste zugeordnet werden konnte, samt den bekannten Tasten. Hinweis: Das bisherige Protokoll stammte noch von einer älteren Version ohne diese Zeilen; bitte Signatur auf beta.12 aktualisieren und den Ablauf mit `sudo journalctl -u kienzle-signatur-pad -n 30 --no-pager` erneut ausgeben.

## 0.1.0-beta.11

- **Start aus T2med:** Eigener Startkontext `kienzle-signatur` (zentraler Starter der Basis, Verwaltung → Starter). In T2med als Eintrag anlegen: `kienzle-signatur://?kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}`. Das Modul liest den Patienten aus T2med und trägt ihn in „Neuer Vorgang“ ein; der T2med-Kontext wird am Vorgang gemerkt (für das spätere Zurückschreiben, das noch nicht umgesetzt ist). Voraussetzung: T2med unter Verwaltung → Verbindungen eingerichtet.
- Neue Datenbank-Tabelle für einmalige Startcodes (5 Minuten gültig). Neue Tests in `tests/signatur.php`. Nicht mit T2med und nicht im Browser geprüft.

## 0.1.0-beta.10

- **Seiten wie in der Kasse:** Die Signatur hat jetzt eine **Startseite** mit dem Vorgang, der gerade am Pad ist (sonst der zuletzt angelegte offene), samt Patient, Dokument, Pad, Status und Knöpfen, darunter „Neuer Vorgang“. Die **Vorgangsliste** (Knopf „Alle Vorgänge“) hat ein Suchfeld für Patient, Vorgang und Dokumentart sowie Filter nach Dokumentart und Status. **Vorlagen, Pads und Pad-Software** liegen unter „Einstellungen“ (auch in der Seitenleiste der Basis für Admins).
- **Abgebrochene Vorgänge lassen sich löschen** (Knopf „Löschen“ mit Rückfrage, nur bei Status „Abgebrochen“).
- **Fehlersuche bei „OK“ am Pad:** Meldet die Pad-Bibliothek beim Bestätigen einen Fehler oder liefert keine Unterschriftsdaten, steht der Grund (Rückgabewert, Größe) jetzt am Vorgang in der Liste und im Protokoll des Dienstes (`journalctl -u kienzle-signatur-pad`). Ohne Unterschrift im Feld erscheint „Bitte zuerst im Feld unterschreiben.“ Jeder Tastendruck am Pad wird mit Seitennummer protokolliert. Behebt noch nicht die Ursache, dass nach „OK“ das Feld wieder leer war; dafür werden diese Angaben gebraucht. Nicht an echter Hardware geprüft.

## 0.1.0-beta.9

- **Unterschreiben am Pad:** In der Vorgangsliste gibt es den Knopf **„Am Pad zeigen“** (Vorgang braucht ein zugeordnetes, aktives Pad; je Pad immer nur ein Vorgang). Das Pad zeigt dann den Vertragstext seitenweise (Abbrechen, Zurück, Weiter), danach die Unterschriftsseite mit Feld und den Schaltflächen Abbrechen, Zurück, Löschen und OK. Nach OK steht der Vorgang auf „Unterschrieben“; Bild (PNG) und Rohdaten mit Druckstärke liegen im Datenordner unter `unterschriften/<Nummer>.png` und `.sdb`. „Vom Pad nehmen“ räumt das Display wieder.
- Wird am Pad abgebrochen oder 10 Minuten nichts bedient, geht der Vorgang zurück auf „Wartet auf Unterschrift“ mit Hinweis; bei Verbindungsfehlern steht „Fehler“ mit Text, und der Vorgang lässt sich erneut zeigen. Die Liste lädt sich alle 5 Sekunden neu, solange ein Vorgang am Pad ist.
- Neuer Dauerdienst `kienzle-signatur-pad.service` (Benutzer ks-signatur, gehärtet): startet je Pad einen eigenen Arbeitsprozess, weil die Pad-Bibliothek je Prozess nur ein Gerät öffnet. Nach einem Neustart gehen Vorgänge „am Pad“ zurück auf „wartet“. Neue Pakete: python3, python3-pil, fonts-dejavu-core (Modul aktualisieren).
- Noch nicht eingebaut: PDF mit Unterschrift, Ablegen in T2med, Knopf in der Kasse. Nur mit Testgerät geprüft, nicht an echter Hardware und nicht auf der VM; das Aussehen der Pad-Seiten ist ein erster Entwurf.

## 0.1.0-beta.8

- **Mehrere Pads:** Neuer Bereich „Unterschriftenpads“ (nur Admins): je Arbeitsplatz ein Pad mit Name, Arbeitsplatz, Adresse (IP oder Rechnername), Port (Vorgabe 1002) und Haken „aktiv“. Beim Anlegen eines Vorgangs wird bei genau einem aktiven Pad dieses automatisch genommen, bei mehreren muss das Pad gewählt werden. Die Vorgangsliste zeigt eine Spalte „Pad“. Löschen eines Pads entzieht wartenden Vorgängen die Zuordnung.
- Datenbank-Schema 2 (Tabelle `pads`, Spalte `pad_id` an den Vorgängen); bestehende Daten bleiben erhalten.
- Noch nicht eingebaut: der Dienst, der die Vorgänge am Pad anzeigt und die Unterschrift aufnimmt (kommt als Nächstes). Nicht im Browser geprüft.

## 0.1.0-beta.7

- Verbindungstest: Das Programm wechselt in den Ordner der Pad-Bibliothek, weil sie dort `STPad.ini` sucht. Vorher brach es ab, wenn der Arbeitsordner für `ks-signatur` nicht lesbar war (Fehler „Permission denied: ./STPad.ini“). Nicht an echter Hardware geprüft.
- **Aufnahmetest:** Neues Programm `lib/padsign.py`. Es zeigt auf dem Pad eine Testseite mit Unterschriftsfeld und den Schaltflächen Abbrechen, Löschen und OK, nimmt die Unterschrift auf und speichert sie als `unterschrift-test.png` und `unterschrift-test.sdb` (Rohdaten mit Druckstärke) im Ordner der Pad-Bibliothek. Aufruf: `sudo -u ks-signatur python3 /opt/kienzle/signatur/current/lib/padsign.py <IP> 1002`. Noch ohne Knopf auf der Seite und ohne PDF. Nicht an echter Hardware geprüft; die Schaltflächen sind nur Text mit Berührungsfläche, das Aussehen ist ein erster Entwurf.

## 0.1.0-beta.6

- **Verbindungstest zum Pad:** Neues Programm `lib/padtest.py`. Es sucht das signotec Delta per IP (Ethernet), liest Typ, Seriennummer und Firmware, öffnet das Pad und zeigt 5 Sekunden einen Testtext. Aufruf auf dem Server: `sudo -u ks-signatur python3 /opt/kienzle/signatur/current/signatur/lib/padtest.py <IP> 1002`. Noch ohne Knopf auf der Seite.
- Die Pad-Bibliothek verlangt `libtiff.so.5`, das es auf Ubuntu 24.04 nicht mehr gibt (dort `libtiff.so.6`). Das Testprogramm legt dafür im Bibliotheksordner einen Verweis an. Lädt die Bibliothek ohne Fehler, ist das für den späteren Dienst die Lösung.
- Nicht an echter Hardware geprüft; lokal nur mit einer nicht vorhandenen IP (meldet „Kein Pad gefunden“).

## 0.1.0-beta.5

- Seite mit Kategorie-Zeile „Signatur“ und Titel „Unterschriften“ wie die anderen Seiten; Formularfelder in voller Kartenbreite; Seitenbreite wie die Basis (940 px). Nicht im Browser geprüft.

## 0.1.0-beta.4
- Pad-Software hochladen: Meldungen bei Fehlern genauer. Kommt keine JSON-Antwort, steht der HTTP-Status mit dem Anfang der Antwort da; interne Fehler des Servers werden mit Typ und Text gemeldet und ins Protokoll geschrieben. Nicht auf der VM geprüft.

## 0.1.0-beta.3
- Pad-Software: Die Anleitung auf der Seite beschreibt das Hochladen Schritt für Schritt (Herunterladen, nicht entpacken, Lizenz, Hochladen, Ergebnis, Neue Version) mit direktem Link zur Version 9.0.1. Nicht auf der VM geprüft.

## 0.1.0-beta.2
- Das Modul heißt jetzt **Signatur** (vorher „Unterschrift“): neue Kennung `signatur`, Adresse `/signatur`, Datenordner `/var/lib/kienzle/signatur`, Benutzer `ks-signatur`.
- Pad-Software von signotec (signoPAD-API Linux) wird nicht mitgeliefert: Der Admin lädt die ZIP-Datei bei signotec herunter und auf der Seite „Signatur“ unter „Pad-Software von signotec“ hoch (Anleitung und Lizenzhinweis dort). Übernommen werden nur die zwei Bibliotheken und der Lizenztext nach Prüfung (ZIP, Dateinamen, Linux x86-64); Entfernen per Knopf.
- Neues Paket `php-zip` (Modul aktualisieren). Nicht an echter Hardware und nicht auf der VM geprüft.

## 0.1.0-beta.1
- Neues Modul: Vorlagen (IGeL-Vertrag, Aufklärung, Datenschutz, eigene) mit Platzhaltern, Vorgänge mit Status (wartet, unterschrieben, übertragen, Fehler, abgebrochen), zeitversetzt nutzbar.
- Noch nicht enthalten: Pad-Anbindung (signotec Delta per IP), PDF-Erzeugung, Druck, Rückschreiben nach T2med, Knopf in der Kasse.
- Nicht an echter Hardware getestet.
