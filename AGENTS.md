# Arbeitsregeln

Anleitung für Entwickler und KI-Sitzungen. Konzept und Sicherheitskonzept: `docs/ARCHITEKTUR.md`. Vor jeder größeren Änderung lesen.

> **Neustart des Repositorys:** Die Geschichte beginnt mit einem einzigen Startcommit. Klone aus der Zeit davor nicht mehr verwenden, nichts daraus zusammenführen
> oder pushen. Die ausführliche Vorgeschichte ist nicht öffentlich; hier steht, was heute gilt.

Inhalt: Regeln · Aufbau · Schnittstellen der Basis · Querschnittsregeln · Module · Außenteile · Agent · Fallen aus der Praxis · Werkzeuge

## Sprache

- Oberfläche, Hilfetexte, Dokumentation und Commit-Nachrichten auf Deutsch, kurz und wahr.
- Anrede überall „Sie“. Einzige Ausnahme: die Anmeldung zur Lehrpraxis duzt, wenn die Praxis es am Bogen einschaltet.
- Menüwege in Texten genau wie in der Seitenleiste („Einrichtung → Verbindungen → SMS“); die gültigen Wege stehen in `core/php/Ziele.php`.
- „MFA“ in Gruppen und Rechten heißt Medizinische Fachangestellte, nicht Multi-Faktor.
- Keine Namen fremder Produkte als Vorbild in Code, Doku oder Release-Notizen.

## Versionierung

- Jedes Modul (`modules/<id>/module.toml`) und die Basis (`core/VERSION`) haben eine eigene Version; `modules/<id>/VERSION` und `module.toml` müssen übereinstimmen.
  Eigene Versionen haben auch `briefkasten/`, `lizenzserver/`, das WordPress-Plugin (Kopf der Plugin-Datei) und der Agent (`core/client/starter`).
- Bei jeder Änderung die Version des betroffenen Teils erhöhen, auch bei Fehlerbehebungen und Dokumentation.
  Zusammengehörige Änderungen eines Auftrags erhalten gemeinsam eine neue Version.
- Ändert sich die Schnittstelle der Basis für Module, die `core_api`-Version erhöhen (`core/API`) und alle Module anpassen, die sie brauchen.
- Release-Notizen je Teil in `docs/RELEASE.md` bzw. `modules/<id>/RELEASE.md`. Neue Versionen auch in der Versionstabelle des `README.md` nachziehen.
- Für Anwender sichtbare Neuerungen zusätzlich in `core/neuigkeiten.json` (neueste zuerst, Alltagssprache, Version höchstens `core/VERSION`).
- Schließt eine Version eine Sicherheitslücke: Zeile `- **Sicherheitsupdate:** <neutraler Satz>` im RELEASE-Abschnitt, ohne Hinweis auf die Ausnutzung.
  Braucht das Update einen Handgriff: zusätzlich `- **Von Hand:** …` (`docs/RELEASE-ABLAUF.md`).

## Sicherheit und Daten

- Nie echte Patientendaten, Namen, IP-Adressen, Zugangsdaten oder Schlüssel in Code, Tests, Screenshots oder Videos.
  Nur erfundene Beispieldaten und Platzhalter-Adressen (192.0.2.0/24, example.org).
- Neue Funktionen prüfen gegen das Sicherheitskonzept in `docs/ARCHITEKTUR.md`: Rechte, CSRF, Eingaben, Pfade,
  Datensparsamkeit, Protokolle ohne Patientendaten.
- Module schreiben nur in ihren eigenen Datenordner; root-Aktionen nur über die Dienste der Basis.
- Geheimnisse nie ausgeben, nie protokollieren. Kein API-Schlüssel von T2med im Repository, auch kein Demo-Schlüssel als Vorgabe.
- Namen, Patientennummern und Gesundheitsangaben nie in Adressen (URL), Protokolle, Hinweise der Startseite, Datei- oder Drucknamen.
- Echte Abrechnungen, Bescheide, Statistiken, Exporte und Ausgaben fremder Druckertreiber nie einchecken, auch nicht verfremdet. Tests erzeugen ihre Dateien selbst.
- Fremder Code nur mit passender Lizenz und Eintrag in `THIRD_PARTY_NOTICES.md` (`CONTRIBUTING.md`). `LICENSE` ist MIT; ihre Kopien bleiben gleich (Test).
- Neue eingecheckte JavaScript-Bibliothek ⇒ in `JS` in `scripts/sicherheit-pruefen.py` eintragen.
- Sicherheitsprüfungen nie abschwächen, um einen Test oder eine Funktion durchzubekommen.

## Zusatzinhalte: nie ins öffentliche Repository

- **Nie einchecken:** Regelpakete zu HZV-Verträgen samt Ziffernkränzen, Regeln der KV Bayern, HZV-Ziffern der Hausbesuche, die zehn Scores mit geschütztem Wortlaut
  (ACT, CAT, ESS, FINDRISK, GAD-7, IPSS, MIDAS, MMST, PHQ-9, STOP-BANG) und Einwilligungstexte von Verrechnungsstellen. Auch keine echten Beträge oder Ziffernlisten
  daraus in Code, Kommentaren, Tests, Notizen oder Bildern.
- Sie liegen außerhalb und werden nach einer Freischaltung über den Lizenzserver geladen. Aufbau eines Ordners: `pakete/…`, `fragebogen/scores|muster/<name>`,
  `basis/ziffern/<gültig ab>`; Sammeldatei mit `scripts/zusatz-buendeln <Ordner> <Ziel.json>`.
- Vorrang beim Lesen: geladen > aufgehobener Bestand (`regelpakete-bestand`, `zusatz-bestand`) > mitgeliefert. Geladenes ist nie Programmcode.
- Neue Art ⇒ `ZUSATZ_FORM` in `core/lib/praxisherz/regelpakete.py` und `Regelpakete::ZUSATZ` im Lizenzserver gleich halten.
- Tests mit echten Inhalten: `PRAXISHERZ_ZUSATZ=<Ordner> bash tests/run-all.sh`; ohne den Ordner überspringen sie sich. Beschreibung: `docs/LIZENZ.md`.

## Sparsam schreiben

Gilt für jede Änderung und jedes neue Modul; Tabelle, Prüfung und Messbefehl: `docs/SPARSAM-SCHREIBEN.md`.

- Nur schreiben, wenn sich etwas geändert hat, mehrere Änderungen in einer Transaktion. Abfragen (GET, `/hinweise`, Hintergrund) schreiben nichts.
- Lebenszeichen und Zwischenspeicher nach `/run` (`Fluechtig`, `PraxisherzModul::fluechtig`), nie in die Datenbank.
- Zeitgeber so selten wie möglich, mit Begründung (`# Takt: …`), Bedingung und ohne Startzeilen im Journal. Protokoll nur Warnungen und Fehler.
- Alles, was wächst, bekommt Grenze und Löschfrist. Nichts doppelt ablegen, Zwischendateien aufräumen und beim „Aufräumen“ anmelden.
- **Ausnahme:** Patientendaten, Zahlungen und Unterschriften immer sofort und sicher speichern; nie etwas still verwerfen.

## Tests

- Jede Änderung mit Tests; alle Tests müssen vor einem Commit grün sein: `bash tests/run-all.sh` (Gruppen und `--nur <Wort>` siehe `tests/laeufer.py`).
  Vor dem Push das Ergebnis wirklich lesen, nicht im selben Befehl pushen. Während eines vollen Laufs nichts anderes ändern.
- Was nicht auf echter Hardware oder einem echten Ubuntu 26.04 getestet wurde, in Commit bzw. Release-Notiz so benennen.
- Einzeln: `TZ=Europe/Berlin XDEBUG_MODE=off php <datei>` bzw. `python3 -m unittest <modul>`. Python höchstens 180 Zeichen je Zeile (`ruff check --select E,F,W,B --line-length 180`).
- Tests nie vom heutigen Datum, Wochentag, Jahr oder der Uhrzeit abhängig machen; Unterprozesse mit `-d date.timezone=Europe/Berlin`.
- Kurze Prüfungen ohne Testdatei stehen in `tests/schritte.sh`; Testdateien werden gefunden, nicht aufgezählt (`tests/aufgaben.py`).
- `shellcheck`, `ruff`, `ssh-keygen` und Node lokal installieren. Fehlen sie, überspringt der Lauf Schritte, die auf GitHub Pflicht sind.

## Git

- Keine Tags setzen und nicht auf `main` pushen. Gepusht wird nach grünen Tests auf `beta`.
- **Zweige:** Auf `beta` tragen die geänderten Teile eine Vorabversion (`0.20.0-beta.1`, `2.3.0-beta.2`; je Änderung hochzählen).
  `.github/workflows/beta.yml` veröffentlicht daraus nach grünen Tests automatisch eine Vorabversion, die Server im Beta-Kanal selbst erkennen.
  Seit 0.22.0 tragen alle Teile Endversionen: Die nächste Änderung beginnt darüber (nach `0.1.0` kommt `0.1.1-beta.1`, nie wieder `0.1.0-beta.…`; Server böten das nicht an).
  Ein neues Modul beginnt mit `0.1.0-beta.1` und darf so auch auf `main` liegen; es erscheint dann nur im Beta-Kanal.
  Endversionen veröffentlicht der Herausgeber aus `main`: „Actions“ → „Release“ → „Run workflow“ (alle neuen zusammen) oder ein Tag `<teil>-v<version>` für einen Teil.
- **Commits ohne Zusatzzeilen:** keine `Co-Authored-By`- oder Sitzungszeilen, auch wenn ein Werkzeug sie vorschlägt. Als Autor nie eine private E-Mail-Adresse.
- Nach jedem Push auf `beta` die Läufe „Prüfung“ und „Beta-Release“ ansehen; alle Jobs der Prüfung zählen (`tests`, `windows`, `ubuntu-26-04`).
- Signiert wird auf GitHub (`signieren.yml`) nur von `main` aus und nur nach Freigabe durch den Herausgeber (`docs/SIGNIEREN.md`). Nie nach dem privaten Schlüssel fragen.
  Vorher holen: Auf `beta` können Signaturdateien (`signaturen/`) dazugekommen sein.
- Modulnamen vor dem ersten Push klären: Jede neue Version erzeugt ein Release, das Server dauerhaft anbieten.

## Gestaltung

`docs/MODUL-GESTALTUNG.md` **vor jeder neuen Seite lesen.** Das Wichtigste:

- Bei neuen Oberflächen zuerst Entwürfe zeigen und auswählen lassen, dann bauen. Immer im Stil der Basis (`core/public/assets/core.css`).
- Häufiges geht mit genau einem Klick auf einen sichtbaren Knopf, nur Seltenes steht hinter „Mehr“. Eine Änderung verlangt nie mehr Klicks als vorher.
- Ein grüner Hauptknopf je Seite, nie ausgegraut ohne lesbaren Grund daneben. Farbe nur für Zustände. Keine Karte in der Karte.
- Kopfleiste auf jeder Seite des Moduls gleich, höchstens fünf Knöpfe, Einstellungen zuletzt. Seitenbreite 1400 px (Dokumente 1900 px).
- Symbole nur aus `core/php/Symbole.php` (danach `core/public/assets/symbole.svg` neu erzeugen); Schrift-, Radien- und Farbstufen sind fest (`tests/core/test_schrift.py`).
- Löschen immer mit `data-loeschen="…?"`, andere Folgen mit `data-frage`; nie `window.confirm`. „Neu“ = rundes „+“ (`.ib.haupt`) im Spaltenkopf.
- Erfolg als `p.notice role="status"`, Fehler als `p.error`; nach einem POST mit Weiterleitung nie stumm (`Web::flash`).
- Jede Seite bei 390, 820 und 1024 px prüfen. Kein `style`-Attribut (CSP), Breiten und Farben über Klassen.
- Ein- und Ausschalten in Listen über `button.schalter`, nie als verstecktes Häkchen im Formular.
- Ändert sich ein Knopf, Menüweg oder Ablauf: Anleitung in `core/hilfe/*.md` und das `README.md` des Moduls mitziehen.
- Texte auf der Produktseite nennen nur Veröffentlichtes; ab Werk Ausgeschaltetes auch so nennen. Nur erfundene Daten in Texten und Bildern.

# Aufbau

| Ordner | Inhalt |
|---|---|
| `core/php` | Webinterface der Basis; `Web.php` hat die Routen, neue Seiten als eigene Klasse `…Seite.php`; `View.php` Rahmen, Menü, Suche |
| `core/php/modul/Praxisherz.php` | Modulhilfe: einzige PHP-Schnittstelle der Basis für Module |
| `core/lib/praxisherz`, `core/bin` | Dienste der Basis (Python, meist root) und ihre Befehle `praxisherz-…` |
| `core/public/assets` | `core.css`, `core.js`, Symbole; Nummern `?v=` in `View.php` bei Änderung erhöhen |
| `core/public/unterwegs` | Hausbesuche ohne Netz am Handy |
| `core/client` | Agent für die PCs (`starter`, Go) und Einrichtungsskripte |
| `core/hilfe`, `core/ziffern` | Anleitungen je Aufgabe, Ziffernregeln der Hausbesuche (je Stand eine Datei) |
| `modules/<id>` | Module, jedes mit eigenem Benutzer, Datenordner, Datenbank und eigener Version |
| `briefkasten` | Fragebögen und Bewertung auf dem Webspace der Praxis |
| `modules/homepage/wordpress` | WordPress-Plugin „Praxisherz-Hinweise“ |
| `lizenzserver` | Freischaltung, Zuordnungsdatei, Zusatzinhalte, Forum, Download-Seite |
| `werkzeuge/signieren` | Signierprogramm für Windows (Ersatzweg) |
| `installer`, `iso`, `vm` | Installation, Start-ISO, fertige VM |

## Ablauf einer Anfrage

nginx → `auth_request` `/_auth/<modul>` (Basis prüft Sitzung und Rechte, liefert `X-Praxisherz-…`) → PHP des Moduls mit `PRAXISHERZ_…` → `PraxisherzModul` in der Modulhilfe.
Die Seite eines Moduls kommt über `$k->rahmen()` in den gemeinsamen Rahmen. Neue Module: `modules/beispiel` als Vorlage, `docs/MODULE-TOML.md`, `docs/MODUL-SCHNITTSTELLE.md`.

- Feste Dateien ganz am Anfang des Routers über `PraxisherzDatei` ausliefern. Der Autoloader jedes Moduls lädt die Modulhilfe für alle Klassen `Praxisherz…`.
- Uploads immer roh (`fetch`/`XMLHttpRequest` mit `application/octet-stream`, große Dateien in Teilen), nie als `multipart`.
- Selbst wiederholte Abfragen tragen `X-Praxisherz-Hintergrund: 1`, sonst läuft die Sitzung nie ab.
- `/hinweise` je Modul liefert Zahlen und Texte für Startseite und Menü: ohne Patientennamen, ohne Modulnamen verständlich, Links nur ins eigene Modul.
- Rechte des Alltags mit `mfa = true` in `module.toml`. Modulseite mit eigenem Recht ⇒ `View::SUCHE_RECHTE`; neue Seite oder Einstellung ⇒ `View::SUCHE_MODULE` bzw. `SUCHE_BASIS` mit Alltagswörtern.
- Jedes Modul nennt in `src/Auskunft.php` Löschfristen, KI-Aufgaben und automatische E-Mails; einstellbare Fristen nur über `$k->fristen()->auskunft(…)`, feste aus derselben Konstante wie das Löschen.

## Dienste und Austausch

- Oberfläche → root-Dienst nur über geprüfte Auftragsdateien (`Connections`, `anfragen/…`); root glaubt nie einem Pfad aus einem Modul. Modulverzeichnis in root-Diensten nur über `manifest.registry_lesen`.
- Dateien in Ordnern, die einem anderen Benutzer gehören: Python nur `dateien.lesen|kopie_holen|schreiben`, PHP der Basis nur `Bereiche::hinlegen()`.
- **Austauschordner** zwischen zwei Modulen (`[[exchange]]`): `/var/spool/praxisherz/austausch/<a>_<b>`, Namen immer alphabetisch. Mit der Basis: `/var/spool/praxisherz/arbeitsplatz/<modul>`.
  Alle Formate stehen in `docs/MODUL-SCHNITTSTELLE.md`; ein neues Format dort zuerst beschreiben. Das andere Modul kann fehlen. Alles Gelesene prüfen, nichts still verwerfen.
- Nie Gesundheitstexte im Klartext über einen Austauschordner; wo Inhalte nötig sind, verschlüsselt oder nur Kennungen und Zahlen.
- Verbindungen (`[[connections]]`) bringen Zugänge zu Modulen. **Zugangsdaten nie in einem Modul abfragen**, sie gehören nach Einrichtung → Verbindungen.
- Module sprechen nie direkt miteinander über PHP-Klassen; aus dem Browser nur über `Praxisherz.modul`.
- Neuer Zeitgeber oder Dienst: Vorlage `modules/beispiel/systemd/`, Regeln prüfen `test_sparsam.py` und `test_dienst_ordner.py`.
- Neuer langer Dienst der Basis, den kein Sicherheitsupdate des Systems unterbrechen darf ⇒ `RefuseManualStop=yes` und Eintrag in `installer/vorlagen/needrestart-praxisherz.conf`.

# Schnittstellen der Basis

Diese Aufgaben haben genau eine Stelle. Module und neue Funktionen nutzen sie und führen keine eigene Liste.

| Aufgabe | Nur über |
|---|---|
| Patientenverzeichnis lesen | `PraxisherzPatienten::verzeichnis()`, `finden()`; automatisch zuordnen nur mit `Verzeichnis::sicher()` |
| Patientenverzeichnis ändern | `PraxisherzPatienten::melden()`, neue Patientennummer `PraxisherzPatienten::neu()` |
| Patient wählen und anzeigen | `Praxisherz.patientWahl`, `Praxisherz.telefonbuchSuche`, `PraxisherzModul::patientKarte()`, `PraxisherzKarte` |
| „Antworten“ an den Absender | `PraxisherzPatienten::antwortKontakt()`, `antwortWeg()`, Voreinstellung `antwortVorgabe()`; ein Knopf, Wege nur aus hinterlegten Angaben |
| KIM-Adresse im KIM-Verzeichnis suchen | `core/php/KimSuche.php` mit Dienst `kim_suche.py`; Knöpfe mit dem Dialog in `core.js` |
| Patient im Tab, Übergabe an ein Modul | `Praxisherz.patient`, `PraxisherzUebergabe` |
| T2med lesen | `PraxisherzFhir` (kein eigenes cURL; Ausnahme `FhirClient` der Kasse) |
| In die Akte schreiben | `PraxisherzRueckweg::ablegen()` mit `PraxisherzMarke`; Anamnese, Befund, Therapie, Procedere nur mit `eintrag()` (feste Eintragsart, kein Kürzel, keine Auswahl) |
| Telefon und E-Mail in T2med | `PraxisherzFhir::kontaktSchreiben`, `PraxisherzT2medKontakt`, `PraxisherzKontaktFrage` |
| GDT | `PraxisherzGdt` |
| SMS und E-Mail | `$k->smsSenden()`, `$k->mailSenden()`; Python `verbindungen.send_sms`, Systemmails `mail_system` |
| Texte und Signatur | `$k->texte()`, `textEinsetzen()`, `festerText()`, `signatur()`; neue feste Texte in `Texte::FEST` |
| „Rückgängig“ nach dem Versand | `$k->rueckSekunden()`, `rueckWarten()`, `PraxisherzModul::rueckLeiste()`; keine eigenen Zeiten |
| KI | `$k->kiSchlange()` im Hintergrund, `kiText()`, `kiTon()`; Assistent `PraxisherzKiEntwurf` |
| Öffnungszeiten, Feiertage, Schließungen | Verbindung `zeiten` (`core/php/Zeiten.php`) |
| Bereiche, PCs, Telefon am Platz | `$k->bereiche()`, `$k->arbeitsplatz()` |
| Zuständigkeiten | `$k->zustaendigkeiten()`, `zustaendigFuer()` |
| Ärztliche Vertretung | `core/php/ArztVertretung.php`, kommt mit `$k->personen()` |
| Drucker | `druckerRollen()`; später oder im Hintergrund `druckerFuer(rolle, pc)` |
| Netzwerkspeicher | `$k->ablegen()`, `holen()`, `auflisten()` |
| Löschfristen | `fristen.json` je Modul, `$k->fristen()` (Python: `lib/fristen.py`, Kopie aus `modules/beispiel`); eingestellt nur unter Einrichtung → Übersichten |
| Internetadressen der Praxis | `$k->internet()` |

## Patientenverzeichnis (`Verzeichnis.php`, Praxis → Verzeichnis)

- Einzige Stammdaten zu Patienten: `/var/lib/praxisherz/patienten/patienten.sqlite`. Module öffnen sie nur lesend; Änderungen gehen als Meldung an `praxisherz-patienten`.
  Weitere Patientenbezüge der Basis liegen in eigenen Dateien und nennen den Patienten nur als `rid`: `recall.sqlite`, `kontaktliste.sqlite`, `hausbesuche.sqlite`, `unterwegs.sqlite`.
- Einlesen aus einer CSV von T2med; Schlüssel ist die Patientennummer. Von Hand Geändertes wird nie still überschrieben; eine leere Adresse löscht nie eine eingetragene.
- Automatisch zugeordnet wird nur bei genau einem Treffer mit zwei übereinstimmenden Merkmalen. Trefferlisten zeigen nie Telefonnummern.
- Geschlecht nie aus Anrede oder Vornamen raten. Versicherung: auf „gesetzlich“ nie direkt prüfen, sondern `Verzeichnis::KASSE` (schließt HZV ein).
- **Gestorben, nicht mehr bei uns, Vertretungspatient:** neue Vorschläge der Praxis (Recall, DMP, Einladungen) nur über `Verzeichnis::ohneAngebot`. Vereinbarte Termine, Rechnungen und Befunde nie sperren.
- Feste Einträge (Praxen, Heime, Apotheken) mit Bereichen; Verweise von außen nur über `FesteEintraege`, nie `rid` oder `bid` merken.
- Neue Fassung einer Datenbank ⇒ Rückbau in `tests/php/gleichzeitig_oeffnen.php` ergänzen.

## Nachrichten an Patienten

- **Vor jeder neuen Nachricht zwei Fragen, auf dem Server:** Ist es seine hinterlegte Nummer oder Adresse (`PraxisherzPatienten::seine`)? Was darf darin stehen (`darfNennen`)? An alle anderen nur `PraxisherzModul::neutralerText()`.
- Gehört der Kontakt einem Heim oder einer Auskunftsperson: `PraxisherzPatienten::fremd` und die zugehörige Rückfrage.
- Einwilligungen nie vorankreuzen, nie aus einer Adresse ableiten. Dokumente und Rechnungen per E-Mail ohne Rückfrage nur bei `Verzeichnis::ohneRueckfrage` (schriftlich).
- Handynummern: deutsche nur `+491[567]…`; überall dieselbe Prüfung (`PraxisherzModul::handy`, `Praxisherz.handy`), SMS-Knöpfe mit `data-handy`.
- Anrede nur über `PraxisherzModul::anrede()`. Diagnosen, Beschwerden, Anlass oder Art eines Befunds nie in SMS, E-Mail oder Betreff.
- Eine Nachricht mit ungeklärtem Ausgang nie von selbst noch einmal senden. „Rückgängig“ steht kürzer da, als der Server wartet; nie „zurückgenommen“ behaupten, wenn sie schon hinaus ist.
- Nach dem Wiederherstellen einer Sicherung ruht alles, was von selbst hinausgeht, bis ein Admin bestätigt (`sicherung.HALT_TEILE`, `Sicherungshalt`). **Neues dieser Art dort anbinden.**
- Kostenpflichtiger Versand zählt gegen `core/lib/praxisherz/grenzen.py`. Fehlgeschlagener Versand erscheint immer als Hinweis.
- Neue Verbindung mit Daten an Dritte ⇒ `Avv::SCHLUESSEL` und `Avv::bedarf`.

## T2med

- **Nur dokumentierte FHIR-Funktionen:** kein `GET /metadata`, kein Suchen von Observation, kein `ifNoneExist`, kein Laden aller Patienten. Aufbau, Tabellen und Pfade der T2med-Datenbank nie ins Repository.
- **Die T2med-API ist ab Werk gesperrt** (`t2med_api.py`), frei nur mit dem Code des Herausgebers. Der Code steht nirgends im Repository, nur sein Prüfwert. Neuer Weg über FHIR ⇒ `t2med_api.frei` prüfen, neuer Auftrag ⇒ `NUR_API`.
- Drei unabhängige Wege je Modul (GDT, FHIR mit Aufruf, ohne Aufruf nur mit eingetragener Freigabe), geschaltet **nur** unter Einrichtung → T2med (`T2medZugang`). Kein Schalter in Modulen; fragen mit `$k->ohneAufrufBereit()`, `PraxisherzRueckweg::moeglich`.
- Aufruf aus T2med: `praxisherz://?aktion=<modul-id>[-name]&…`. Neuer Einstieg ⇒ `[[starters]]` in `module.toml` und `T2medZugang::KUERZEL`.
- Modulstarter prüfen immer zuerst `PraxisherzGdt::istAufruf`, dann FHIR. Bei „nur GDT“ gibt es keine Verbindung `t2med`: `basisUrl()` nie davor aufrufen.
- **Ausgang ungeklärt (`PraxisherzUnklar`) ⇒ nie von selbst wiederholen**, sondern fragen, ob der Eintrag in T2med steht. `PraxisherzPatientUnpassend` nie abfangen und auf anderem Weg weitermachen.
- GDT ohne Auftrag geht an einen bestimmten PC (`PraxisherzGdt::platzHier`), im Hintergrund an den gemerkten; nie an irgendeinen.
- Geheimnisse des Zugangs liegen in `systemd-creds` (`t2med_geheim.py`); nur über `verbindungen.load()` und `save()`.
- „Zahlen aus T2med“ liest der Agent aus einer fertigen Datensicherung, nie aus der laufenden Datenbank. Was er liest, steht nur in der Zuordnungsdatei. Jede Lieferung hat einen eigenen Schalter und darf nie still scheitern.
- Seiten nennen die Herkunft der Daten (`V::quelle`, `PraxisherzModul::quelle`); vorher im Code nachsehen, welcher Weg es wirklich ist.

## KI

- Anbieter und Schlüssel nur in der Basis (`ki.py`, `KiSeite.php`); Module bekommen nie Adresse oder Schlüssel. Externe Anbieter nur nach ausdrücklicher Zustimmung, in der Basis und zusätzlich im Modul.
- **Felder mit Personenangaben (Name, Geburtsdatum, Nummern) nie in einen Auftrag.** Zwei Ausnahmen:
  - Telefon: der Name des Anrufers, wenn die Praxis es dort einschaltet (Vorgabe aus).
  - Dokumente (`Ki.php`): Der Text des Dokuments geht samt Name und Geburtsdatum an die KI, weil sonst kein Patient zugeordnet werden kann.
- Freie Texte (E-Mail, Anliegen, Aufnahme) können trotzdem Personenangaben enthalten. Nie behaupten, es gingen keine hinaus.
- Hintergrundaufgaben über `$k->kiSchlange()`: `null` heißt „wartet“, nicht Fehlversuch. Eilige Aufträge nur, wenn ein Mensch wartet.
- KI schlägt vor, ein Mensch entscheidet. Von Hand Geändertes überschreibt sie nie. Neue KI-Aufgabe ⇒ Modellempfehlung in `PraxisherzModul::KI_EMPFEHLUNG` und `src/Auskunft.php`.

## Weitere Teile der Basis

- **Recall** (`Recall.php`, `RecallAblauf.php`, Dienst `praxisherz-recall`): ohne „ja“ bei der Einwilligung zur Erinnerung nie etwas senden, nie der Name, nie ohne Abmeldelink. Je Patient und Anlass höchstens ein offener Eintrag.
  Untersuchungsart und Termin stehen nur in `recall.sqlite`. Abgehakt wird über die Terminart am Anlass, nie über Namen.
- **Liste „Für den nächsten Kontakt“** (`Kontaktliste.php`): Modul übergibt `liste` an `patientKarte()`; nie zwei Knöpfe für dasselbe. Weiteres Modul ⇒ `Kontaktliste::QUELLEN`.
- **Hausbesuche** (`Hausbesuche.php`, `Besuchsdaten.php`, `Besuchsdoku.php`, `Besuchsdruck.php`): Pflegegrad, Diagnosen, Ziffern nur in `hausbesuche.sqlite`, nie in Nachrichten, Austausch oder Fahrtliste.
  Ausdrucke nie raten, wem sie gehören; nie „aktueller Plan“ oder „Impfstatus“ schreiben, sondern „Ausdruck vom …“.
- **Ziffern** (`Ziffern.php`, `Ziffernlage.php`, `core/ziffern/<gültig ab>.json`): neuer Stand = neue Datei, alte nie ändern, jede Regel mit `quelle`. Strittiges nie vorwählen.
- **Unterwegs** (`Unterwegs.php`, `Handyberichte.php`): die Praxis geht vor dem Handy, ein Bericht überschreibt nie etwas. Aufs Handy nur über `Unterwegs::fuersHandy`.
- **eAkte lesen** (`AkteLesen.php`, `akte_lesen.py`): Texte wörtlich zeigen, nie deuten; Inhalte nur flüchtig unter `/run`, nie in Datenbank, Protokoll oder KI.
- **Entfernung** (`Entfernung.php`): `teile()` legt als einzige Stelle fest, was hinausgeht. Die Webseiten der Basis haben kein Netz; Abfragen nach außen nur über einen eigenen Dienst.
- **Notfallruf** (`Notruf.php`): „Ersetzt nicht den Notruf 112“ überall stehen lassen; „erreicht“ heißt gesehen oder gehört; am leise rufenden PC nie ein Text.
- **Karten** (`Karten.php`, `Desfire.php`, `docs/KARTENANMELDUNG.md`), **T2med-Anmeldung mit Karte** (`T2medKarte.php`): nie Namen, Titel oder Geheimnisse ins Protokoll.
- **Anmeldung** (`Auth.php`, `Users.php`): Stellen, die einen zweiten Faktor verlangen, nur über `Users::stufe` und `codeNoetig`. Nie teure Arbeit in Konstruktoren, die jede Anfrage baut.
- **PCs** (`Arbeitsplaetze.php`): alles in der Tabelle `arbeitsplaetze` ist freigegeben, Wartende stehen in `arbeitsplaetze_wartend`. Aufrufe des Agents mit Patientenbezug nur über den Port 8444 mit eigenem Zertifikat.
- **Firewall** (`firewall.py`): Ein Update sperrt nie jemanden aus und öffnet nichts ins Internet. Neue `[[firewall]]`-Einträge eines Moduls nur am Ende anhängen.
- **Updates** (`update.py`, `module.py`, `neustart.py`, `schutz.py`): Sicherheitsupdates werden nur mit gültiger Signatur von selbst eingespielt. Die nächtlichen Modul-Updates nehmen auch
  Fassungen ohne Signatur, wenn die Einstellung der Praxis das zulässt (`update.allow_unsigned`: Vorabversionen im Beta-Kanal oder alle; Vorgabe: alle). Eine falsche Signatur wird immer abgelehnt.
  Dateien installierter Versionen nie an Ort und Stelle ändern (`teilen.py` verlinkt sie hart).
  Was ein Neustart nicht unterbrechen darf ⇒ `neustart.harte_sperren` bzw. `weiche_sperren`. Neuer Schutz-Punkt ⇒ `Schutz::punkte()`; nicht Messbares nie grün.
- **Sicherung** (`sicherung.py`): neue Datenbank der Basis ⇒ `NUR_BASIS`. Ausnahme `unterwegs.sqlite` (`NIE`): nie sichern, sonst wäre ein gesperrtes Handy nach dem Zurückspielen wieder frei.
  Aus einem Zwischenordner Umgezogenes ist oft das einzige Exemplar und darf nie gelöscht werden.
- **Aufräumen** (`aufraeumen.py` `PUNKTE`, `Wartung.php`): nur, was sich neu erzeugen lässt; Unbekanntes nur nennen.
- **Einrichtungs-Überblick** (`Overview.php`): neuer Punkt mit genauem Sprungziel und verständlichem Hinweis; nötige Einrichtung der Basis auch in `Web::ersteSchritte`.
- **Löschfristen** (`Fristen.php`, `PraxisherzFristen`, `docs/MODUL-SCHNITTSTELLE.md`): `grenze()` bzw. `tag()` liefern `null` = nichts löschen (unbegrenzt, ruht, Datei fehlt oder kaputt); `null` nie als 0 lesen.
  Kein Feld für Löschfristen in Modulen. Neue Löschstelle ⇒ Eintrag in `fristen.json` mit Vorgabe wie im Code, Platzbedarf und Test `fristen.php`; eine Vorgabe nie kürzen. Kürzen gilt erst nach 24 Stunden.
  Nach dem Zurückspielen und nach dem Einspielen von Einstellungen ruhen die Fristen (`fristen-ruhen`), bis ein Admin bestätigt.
- **Verarbeitungsverzeichnis** (`Verarbeitungen.php`): neues Modul oder neuer Teil der Basis mit Personenbezug ⇒ Zeile in `KATALOG`. Fristen und Empfänger nie speichern, sie kommen aus `Auskunft` und `Avv::bedarf`.

# Querschnittsregeln

- **Rückgängig und Doppelklick:** Neu laden schickt ein Formular erneut, ein zweiter PC auch. Jede Aktion darf beim zweiten Mal nichts oder nur eine Meldung bewirken.
- **Zwei Geräte:** Formulare schicken mit, was sie gezeigt haben (`vorher…`, `stand`, `marke`); gespeichert wird nur Geändertes, bei Widerspruch 409 oder Rückfrage.
- **Prüfen und Schreiben in einem Schritt:** Lesen, Entscheiden und Speichern in derselben Transaktion oder unter derselben Sperre.
- **Erst speichern, dann senden** und den Vorgang vorher in Besitz nehmen, damit nichts doppelt hinausgeht.
- **Fehlt eine Angabe, ist sie nie 0 und nie „in Ordnung“.** Unbekanntes als unbekannt zeigen.
- **Abrechnung:** Texte sind Fragen, keine Aufforderungen; nie „vergessen“ oder entgangenes Geld nennen, nie Diagnosen vorschlagen, nie von selbst abrechnen. Haftungssatz auf jeder Seite und jedem Ausdruck.
- **Medizinisches:** keine Diagnosen, Bewertungen oder Handlungsanweisungen von selbst. Fachliche Muster ausgeschaltet ausliefern; das Einschalten ist die Freigabe der Praxis.
- **Personal:** nie Grund oder Art einer Abwesenheit an andere zeigen, auch nicht im Austausch.
- **Öffentliche Teile** (Homepage, Telefonmenü, Briefkasten) antworten immer gleich, ob jemand Patient ist oder nicht.
- **Ziehen** nur über `Praxisherz.ziehen`, nie für Zahlung, Akte, Versand, Löschen oder Patientenwahl.
- **Tastatur:** Kürzel stehen in `core.js`; nie Kürzel auf Tasten legen, die der Browser selbst belegt (Strg+N, Strg+Ziffer, Strg+Tab).
- **Wege als Links:** Text wie in `Ziele::ALLE` schreiben, `Praxisherz.verlinken` macht ihn zum Link; Wege innerhalb eines Moduls über `Praxisherz.wege`.
- **Pflichtfelder:** nur `required` setzen, Stern und Hinweis macht `core.js`.
- **Hilfe:** nur `V::hilfe` bzw. `PraxisherzModul::hilfe`, keine eigenen Tooltips.
- **Tempo:** Schleifen über Tage oder Personen lesen Zeiträume auf einmal (`tests/php/tempo.php` zählt Abfragen). In die Abfrage des Agents alle zwei Sekunden nichts Teures einbauen.

# Module

## Kasse (`modules/kasse`, `/kasse`)

- Router `public/index.php`, Seiten in `seiten/`, Logik in `src/App.php`. Startseite (`start.js`) mit der Kassenansicht (`app.js`) im iframe; Nachrichten dazwischen per `postMessage`. Das iframe hat kein `core.js`: Rückfragen über `ksRueckfrage`.
- Rechnungen kommen als PDF über den virtuellen Drucker „vKasse“ (`T2medInvoice::fromPdf`, `Rechnungsvorlagen`). PDFs nur über `RechnungPdf` als Datei, nie als BLOB in Listen abfragen.
- **Rechnungsnummer nur über `App::numberIssued`**; `payments.issued_at` ist das Rechnungsdatum und ändert sich nie. Nie eine Zahlung mit `doc_number` beenden, ohne die Nummer weiterzugeben oder zu stornieren.
- Storno nur über `App::storno`: `kassieren` genügt für offene, unbezahlte Überweisungen, alles Bezahlte verlangt das Recht `storno`; geprüft in der Transaktion, nie aus der Anfrage.
- **Versand** (`Versand`, `RechnungMail`, `Briefe`, `Letterxpress`) im Browser nur über `ksVerschicken` (wartet mit „Rückgängig“); ob es wirklich genau einmal hinausgeht, entscheidet `Versand::geschuetzt` auf dem Server.
- Ungeklärte Buchungen (Kartenleser, Lexware) nie wiederholen, sondern prüfen lassen. Test- und Echtbetrieb berühren sich nie. Im Testmodus wird nichts verschickt.
- Gedrucktes nie ungefragt ein zweites Mal drucken. Ein vorher gedrucktes Dokument wird danach nicht noch einmal gedruckt.
- Verträge (`Vertraege`): eine Unterschrift deckt eine Zahlung nur mit Betrag, passendem Patienten und Leistung. Leistungsliste an Signatur und Fragebogen über `Vertraege::listeSchreiben`.
- Laboraufträge vom Kalender: einzige Rechenstelle `Laborpakete::auswahl`; vor jeder Buchung `App::laborFrisch`, nie in einer Transaktion.
- `Hoechstwert` und `goae-calc.js` rechnen gleich (Test); Verzeichnis `public/assets/goae-verzeichnis.json` aus `modules/kasse/scripts`.
- `T2medBezahlt` hakt nur bei gleicher Nummer, gleichem Betrag und ganz bezahlt ab. `Buchhaltung`: jeder Posten steht in genau einem DATEV-Stapel.
- Neue Spalte ⇒ `src/schema.sql` **und** `Database::nachtraege()`, nie `tests/fixtures/alter-stand.sql`.

## Telefon (`modules/telefon`, `/telefon`)

- Eigene Asterisk-Instanz als `ph-telefon`. `lib/anlage.py` prüft `anlage.json` und erzeugt die Konfiguration; PHP spricht damit nur über `src/Anlage.php` (Passwörter per stdin). Neue AMI-Aktion ⇒ Asterisk-Modul in `MODULES`.
- `kienzlefon/` ist übernommener MIT-Code (`HERKUNFT.md`) und bleibt unverändert; Anpassungen in `lib/kzf_*.py`. Fax: `lib/kfx/faxdienst.py`, Format `modules/telefon/docs/AUSTAUSCH-FAX.md`.
- Anliegen: `Vorgaenge` (verschlüsselt, Stand daneben ohne Patientendaten). **Jedes Lesen-Ändern-Schreiben unter `Anlage::gesperrt`.** Handlungen von Menschen als `Vorgaenge::tat`, Technisches unter `Vorgaenge::TECHNISCH`. Den Reiter immer über `Vorgaenge::reiter()` bestimmen.
- Automatik fasst nie an, was jemand in der Hand hat (`Vorgaenge::inHand`). Knöpfe, die sofort etwas verschicken, nur über die Marke in `Sofort`.
- Neue Aktion am Anliegen ⇒ an allen vier Stellen in `public/index.php`; neuer Einstellungsbereich ⇒ `Ansicht::BEREICHE` und `BEREICH_ZUR_AKTION`.
- Rückfragen an Ärzte `Rueckfragen`, Wiedervorlage `Wiedervorlage`, Rückrufliste `Anrufer`, SMS `Sms`, Akteneintrag `Akte`, KI `Ki`, Gespräch mit der KI `Live` und `lib/kzf_live.py`.
- **Sprachmenü:** Jede Störung endet in einer Aufnahme wie ohne Zusatzfunktion. „Gebucht“ nur nach gelesener Antwort des Kalenders. Freiwillige Ansagen nie in die Pflichtliste (`kzf_einfach.bereit`, `TEXTE`), sonst steht das Menü bis zum Erzeugen.
  Listen in Python und PHP (`Einfach`, `Akut`, `Anlage`) gleich halten (Tests).
- Warteschlange: Mitglieder sind je nach Sprachmenü `PJSIP/<n>` oder `Local/<n>@…`; nur `Anrufe::mitglied` weiß es. Ist ein Telefon frei, klingelt es sofort: nichts vor das erste Klingeln setzen.
- Bedingungen im Wählplan müssen 0 oder 1 liefern. Wählplan-Änderungen immer mit echtem Asterisk testen (`tests/test_sprachmenue.py`, `test_fax_schleife.py`); zwei Anlagen zugleich belegen sich die Ports.
- PC als Telefon: `PcTelefon`, `AgentTelefon`, `FensterAnsicht`. Nie von selbst annehmen, was nicht an diesem Rechner ausgelöst wurde. Namen, Nummern und das Passwort der Nebenstelle nie in Dateien.
- Tischtelefone holen ihre Einrichtung nur im geöffneten Fenster (`lib/prov-dienst`, `Anlage::provErlauben`). Das Telefonbuch liegt nie auf dem Gerät.
- Ausfall meldet `Stoerung`; der Schritt steht im Minutendienst vorn, jeder Schritt dort läuft für sich.

## Dokumente (`modules/dokumente`, `/dokumente`)

- Posteingang für Scan, Fax, Foto, Upload, E-Mail und KIM (`Dokumente`, `Verarbeitung`, `Post`, `Faxen`), Ausgang für Fax, E-Mail (`Patientenpost`) und KIM (`Kim`). E-Mails liegen im Archiv mit Ordnern (`Mailarchiv`).
- `verarbeiten` enthält nur schnelle Schritte; Texterkennung läuft im Dienst `praxisherz-dokumente-aufbereiten`.
- Ob der Patient zum Text passt, nur über `Akte::zweifel()` fragen, nie direkt über `Wissen::patientPasst`. Rang der Angaben: eArztbrief > Regel > Verzeichnis > Gelerntes > KI.
- Vor jedem Erledigen ohne eigenen Klick `Dokumente::haelt()` prüfen (offene Aufgabe, laufende Frist). Ungesehenes Dringendes bleibt unter „Zu vidieren“ und wird nie aufgeräumt.
- Aktion, die ein Dokument weglegt ⇒ `Rueck::stand` und `Rueck::merken`. Neue Aktion am Dokument ⇒ Zeile im Menü „Mehr“, kein weiterer runder Knopf.
- Faxe zum Dokument nur über `Faxen::dokumentSenden`; die Marke lehnt ab, wenn sich Patient oder Nummer geändert haben. Empfänger stehen im Verzeichnis, nicht im Modul.
- Befund mitteilen (`Mitteilen`): nur feste Texte ohne Name, Wert oder Art des Befunds. Frist (`Frist`): Texterkennung und KI schlagen nur vor. `Erinnern::vormerken` hat genau einen Aufrufer, den Klick.
- Betreff, Text, Datei- und ZIP-Name an Patienten nie mit Titel oder Inhalt. ZIP-Namen sind auch im verschlüsselten Archiv lesbar.
- Abruf (`Post`, `lib/postabruf.py`): Im Postfach gelöscht wird nur Stand „ok“ = vollständig übernommen; fehlt etwas oder ist die Art unbekannt, bleibt die Nachricht liegen und das Dokument nennt den Grund.
  Aus KIM wird jeder Anhang ein Dokument (`lib/umwandeln.py`), Beiwerk und Originale sind `Beilagen`. Patient einmal für alle Dokumente einer Nachricht nur über `Geschwister`; wer im Text erkennbar jemand anderen nennt, wird nie mitgezogen.
- KIM-Filter (`KimFilter`, `lib/kimfilter.py`, ab Werk aus): verbirgt vor T2med nur, was der Abruf übernimmt; im Zweifel bekommt T2med die Nachricht, außer bei Schadsoftware und nicht Entschlüsseltem. Abruf, Senden und Filter teilen sich die Sperre des KIM-Kontos.
  Übernommenes bleibt `KimFilter::BEHALTEN` liegen; beim Ausschalten erst löschen, dann T2med umstellen. „An T2med geben“ bleibt eine Ausnahme ganz unten in „Mehr“, nie ein sichtbarer Knopf.
- KIM-Texte und Antworten (`KimAustausch`, im Telefon `Kim`): Der Empfänger steht nie im Auftrag, gesendet wird genau einmal. Nie per E-Mail oder SMS an den Absender, der Absender ist nie ein Patient.
  Im Ausgang (`Kim`) steht ein Eintrag vor dem Senden auf „wartet“; Abgebrochenes ist „ungeklärt“ und geht nur nach Rückfrage noch einmal hinaus. Quelle `kimtext` hat keine Datei und 0 Seiten.
- E-Mail: `Anliegen` übergibt ans Telefon, `Spamfilter` speichert nur Prüfwerte, `Virenscan` prüft alle Anhänge einer Nachricht zusammen, PDFs nur über `Verarbeitung::sauber` ausliefern. Nie eine Meldung verwerfen, nach der die andere Seite etwas löscht.
- Zusammenfassung nur über `Dokumente::zusammenfassungSpeichern`; vor Änderungen von Hand `Ki::vorHand`.
- Dateien in `dateien/`, `ausgang/`, `mailanhang/`, `anliegen/` nur ersetzen (neu schreiben, umbenennen), nie überschreiben. Neue Tabelle mit Verweis auf ein Dokument ⇒ Bedingung in `Dokumente::aufraeumen`.
- Neue Dokumentart ⇒ `Dokumente::ARTEN`, `Benennung::KUERZEL` und `Ki::PROMPT`.

## Kalender (`modules/kalender`, `/kalender`)

- Fachlogik `Termine`, `Frei`, `Terminarten`, `Zeitplan`; alle Knöpfe über `Aktionen` (neue Aktion ⇒ eine Klasse aus `Aktionen::EIGENE`). Plan: `docs/PLAN-KALENDER.md`.
- **Neue Schreibwege nur über `Termine`:** Doppelte Vergabe lehnt die Datenbank ab. Was frei ist, sagt nur `Frei::tag`, welche Zeiten gelten, nur `Zeitplan`, Praxistage und Praxisurlaub nur `Kalendertage`.
- Was Tag, Woche und Jahr mit anzeigen (Abwesende, Praktikanten, weniger Personal, Vertretungen), nur über `Mitanzeige`; es wirkt nie auf freie Zeiten.
- Terminart, Laborbogen, Erstvorstellung nie am Namen erkennen, sondern an der Einstellung.
- Jede angebotene Online-Zeit gehört bis zur Bestätigung der Homepage (`Online`); fürs Team vorher zurückholen (`Online::holen`). Vor dem Vergeben von Zeiten `Menue::abgelaufen()`.
- Wortlaut: SMS nur `Nachricht::text`, Uhrzeiten `Zeit::satz`; Absagen nur `Absage` (Weg und Text), Erinnern nur `Erinnerung::lage`, Links nur `Aenderlink`, `Terminlink`, `Absagelink`.
- Von selbst wird nie abgesagt oder verlegt; Wartende nie nur wegen der Zeit beenden. Nirgends ein Feld oder Wort für den Grund eines Ausfalls.
- Fragebögen zum Termin gehen nur über `Terminbogen` hinaus: buchen ⇒ `vormerken`, absagen ⇒ `anhalten`, zuordnen ⇒ `zugeordnet`.
- Laborwünsche: `Laborwunsch`, `Laborauftrag`; der Kalender führt sie, die Kasse rechnet, Signatur unterschreibt.
- Neuer Weg zu buchen, abzusagen oder zu verschieben ⇒ in `tests/ausfall_zusammen.php` und `tests/zufall.php`; neue Datenbank-Fassung ⇒ Bestand der alten in `tests/bestand`.

## Auswertung (`modules/auswertung`, `/auswertung`)

- Statistik nur als Summen (`CsvQuelle`, `Einlesen`, `Vergleich`); Hinweise je Patient nur nach Einschalten, in eigener verschlüsselter Datei ohne Datensicherung.
- **Regeln stehen in Paketen, nicht im Programm** (`docs/REGELPAKETE.md`, `Pakete`, `Regelwerk`): kein Land, Fach, Vertrag und keine Ziffer im Code. Pakete der KV nur über `Einst::kvLand()` holen (ein Land kann zwei KVen haben). Schlüssel ist immer Vertrag + Ziffer, nie Rückgriff auf einen anderen Vertrag.
- Ein falsch aufgebautes Paket hält nie eine Seite an; neuer Abschnitt ⇒ `Pakete::ABSCHNITTE`. Jede Regel mit Quelle, sonst offen lassen.
- `Merken` und `Patienten` rechnen nur, was sich geändert hat. **Hängt eine Regel von etwas Neuem ab, muss es in `Patientenhinweise::pruefwerte()` und `Patienten::voll()` stehen**, neue Einstellungen nur über `Speicher::schreiben` (Test `umstellen.php`).
- Wer in Potenzialen und Listen fehlt, entscheidet nur `Auslassen`; abgewählte Ziffern `ZifferAus::ist`; Genehmigungen nur `Qualifikationen`.
- Bescheide (`Bescheid…`): Namen nur im Arbeitsspeicher; LANR, BSNR, IBAN nie speichern. Tests nur mit `tests/beispiel-*.php`.
- DMP (`Dmp…`): Programm in Adressen nur als Platz, nie als Name. Grün nur ohne Offenes; ist der Termin unbekannt oder die Lieferung zu alt, nie einladen.
- `0000` zählt Arztkontakte, nie Patienten. Warnfarben Rot nur mit eigenen Werten der Prüfungsstelle.
- Vergleich KV und HZV (`HzvVergleich`): nur gerechnet, nie gespeichert; offen oder ohne Betrag zählt bei der HZV nicht mit und wird genannt. Nie eine Aufforderung, nie „entgangen“ oder „vergessen“.
- Reiter: `Ansicht::hauptreiter` (fünf auf jeder Seite der Übersicht), `PatientenAnsicht::UNTER` (drei), alles Weitere als zweite Zeile (`teilzeile`). Keine Seite daneben, keine dritte Zeile; alte Adressen gelten weiter.
- Echte Beträge, Ziffernkränze und HZV-Pakete liegen nur auf dem Lizenzserver, nie hier, auch nicht in Tests, Bildern oder Texten.
- Jede Patientenzeile endet mit `Ansicht::akte()`. Haftungssatz `Ansicht::HAFTUNG` auf jeder Seite und jedem Export; neue Route in `tests/seiten.php`.

## Fragebogen (`modules/fragebogen`, `/fragebogen`)

- Bögen aus Bausteinen (`Boegen`), Einladungen (`Einladungen`), mehrere Bögen als ein Link (`Sammelbogen`), Muster in `muster/*.json` mit `Gliederung`, Ablage `Uebertragung`, Kontaktseite `Kontaktseite`.
- **Auf dem Webspace nur Verschlüsseltes** (`Umschlag`, `Mlkem`): Schlüssel nur hinter „#“ im Link. Titel, Fragen oder Namen nie im Klartext an den Briefkasten (`Boegen::fuerBriefkasten` entfernt, was die Praxis allein angeht).
- Alles vom Briefkasten kann jede Gestalt haben: Typ prüfen, jeden Eintrag einzeln absichern, Unlesbares quittieren und zeigen. Bricht der Abgleich ab, bleibt es liegen (`Postfach`).
- Bedingungen (`Boegen::sichtbar`) und Warnzeichen (`Warnzeichen::stopp`) rechnen in PHP und `formular.js` gleich. Neuer Fragetyp ⇒ auch in `abschnittSeite`.
- Warnzeichen: Hinweis sofort beim Patienten und in der Praxis; ein Bogen mit offenem Warnzeichen wird nie aufgeräumt. **Wortlaut der Kurzfragebögen nur mit neuer ärztlicher Durchsicht ändern** (Prüfwerte im Test).
- Kennungen der Bausteine in Mustern nie umbenennen (andere Module lesen sie). Geänderte Muster kommen nicht von selbst in vorhandene Installationen.
- Scores (`Scores`, `Formel`, `Mappe`): gerechnet wird nur auf dem Server; mitgelieferte und importierte ausgeschaltet; `ANGABEN` nur ergänzen. Geri-Assessment (`Geri`): Bestätigtes nie als „heute gemessen“ schreiben.
- Neue Stelle, die ausgefüllte Bögen auswertet ⇒ dort auch `Vertrag::melden`, `Rechnungsversand::melden` und `Zentral::melden`. Feste Links (`FesteLinks`) nie von selbst zuordnen.
- Bewertung (`Bewertung`) bleibt anonym: nur Tag und Werte, nie dem Bogen zuzuordnen. Text einer Verrechnungsstelle (`Abrechnung`) nie ändern.
- Dokumente vom Patienten (`Anlagen`, `Dokumentbau`): nie von selbst ablegen; PDF immer neu schreiben, nie die Datei des Patienten weitergeben; Umwandeln nur im Dienst; nicht über feste Links. Vorher `Virenscan` über den Anschluss des Prüfdienstes; keine Antwort heißt nie „sauber“, ungeprüft steht immer dabei.
- Tablets (`Tablets`): ändert sich ein Schlüssel, den ein Gerät gespeichert hat, immer einen Weg zum Nachreichen vorsehen.

## Signatur (`modules/signatur`, `/signatur`)

- Vorlagen aus Bausteinen (`Bausteine`, Editor), Vorgänge (`Seite`), Pad-Dienst `lib/paddienst.py` mit `padauftrag.py`, PDF `lib/padpdf.py`, Ablage `Ablage`.
- Die Bibliotheken des Pad-Herstellers nie ins Repository; ein Admin lädt sie hoch (`Pad`). Fremde Binärdateien nicht ausführen, auch nicht zum Testen.
- Stiftdaten (`padnachweis.py`, `stiftdaten.js`, Basis `stiftschluessel.py`): Format und Ableitung des Schlüssels nie ändern, sonst lassen sich alte PDFs nicht mehr öffnen; Neues nur unter neuem Formatnamen.
  Fragebogen (`Stiftdaten`, ab Werk an): Strichverlauf nie lesbar speichern. Am Feld steht auf Wunsch des Herausgebers kein Hinweis; Einstellungen und Anleitung verweisen deshalb immer auf die Datenschutzinformation der Praxis und das Abschalten; `stiftdaten.js` in beiden Modulen gleich.
  Lesbare Stiftdaten erst löschen, wenn Nachweis und PDF liegen. Schlüssel und PDF gehen beim Öffnen nie an den Server.
- Vom PC aus wird nur geblättert (`Seite::FERN`), nie „OK“ oder eine Unterschrift ausgelöst.
- Aufträge aus anderen Modulen: Personal `Personalauftrag`, Auskunftspersonen `Auskunftsauftrag`, Kasse und Kalender über den Austausch. Diese Vorlagenarten stehen nicht in der Auswahl für Patienten.
- Texte in Vorgängen werden beim Anlegen festgehalten. `Vertrag` und Zeitraum gelten nur, wenn Betrag bzw. Zeitraum im Text stehen.

## Sono (`modules/sono`, `/sono`)

- DICOM-Dienst `lib/sonodienst.py` (Warteliste und Bilder, DCMTK) mit `sonobild.py`, `sonosr.py`, `sonotor.py`; Befund aus Bausteinen (`Bausteine`), `Studien`, `Uebertragung`, `Pdf`.
- **Ein Datenweg:** alle Bedienelemente sind Felder von `form#so-befund`; nie ein eigener Speicherweg. Getipptes geht beim Neuzeichnen nie verloren; zwei Fenster ⇒ 409.
- Messwerte nur über feste Kennungen oder das Geräteprofil (`Messwerte`); Einheit unklar ⇒ fragen, nie mit Faktor 1 raten.
- `Tirads` ab Werk aus; Stufe, Beurteilung und Procedere nie von selbst eintragen, eigenen Text nie überschreiben. Kennungen der Herde nie neu vergeben.
- Serverfehler löschen nie eine Bilddatei. Neue Untersuchungsart ⇒ `Bausteine::ARTEN`, `Uebertragung::ORDNER_ART`, `sonodienst.ARTEN`, `Recall::NAMEN` und `Recall::SONO_ARTEN` der Basis.
- Programme für fremde Dateien nur über `sonotor.an_programm` mit Zeit- und Platzgrenze.

## Personal (`modules/personal`, `/personal`)

- Akten und Verträge (`Personal`, `Tarif`), Zeiten (`Zeiten`, `Kette`, `Abschluss`), Urlaub (`Urlaub`, `Konto`), Dienstplan (`Dienst`, `Luecken`, `Umplanen`), Lehrpraxis, Bewerbungen, Verbandbuch, Zeugnis.
- Wort „Gehalt“; ohne Recht `gehalt` nirgends ein Betrag. Korrekturen an der eigenen Zeit gibt eine zweite Person frei (Einstellung `zeit_zweite`, Vorgabe an). IBAN, Steuer- und SV-Nummern werden nicht gespeichert.
- **Änderungsprotokoll und Rohbuchungen nur über `Kette::anhaengen`, nie ändern oder löschen.** Jeder Schreibweg an `zeiten` prüft `Abschluss::gesperrt` und ruft danach `Abschluss::geaendert`.
- Mindestbesetzung nur über `Urlaub::mindest` und `Urlaub::knapp`; Soll nur über `Konto::sollTage`. Prüfungen im Dienstplan warnen, sie sperren nicht.
- Schreibwege am Dienstplan unter `Speicher::gesperrt`, einzelne Änderungen in `Umplanen::merken`; Abwesenheiten, die Dienste entfernen, mit Kennung an `Dienst::abwesenheit`, beim Entfallen `zurueckholen`. Änderungen an Abwesenheiten ⇒ `Besetzungsplan::melden()`.
- Verbandbuch: nie ändern oder löschen, nur nachtragen; Name und Texte nie in Adresse, Protokoll oder Hinweis. Krankheit steht nie im Verlauf, andere sehen nur „abwesend“.
- Einspringen (ab Werk aus): ein Ja trägt nie von selbst ein; nie nennen, wer fehlt.
- Qualifikationen meldet das Modul an die Basis; mit Modul Personal gilt nur die Akte.
- Ausbildung (`Ausbildung`): ein Plan für alle, mitgeliefert nur als Vorschlag; abzeichnen erst nach „Plan übernehmen“, nie für sich selbst und nur mit der Stufe, die zu sehen war (`$war`). Das Recht `ausbildung` öffnet keine Akten.
- Weitere Anträge (`Antraege`): beim Arzttermin nie ein Textfeld; Art und Name stehen nie in Verlauf, Hinweis oder Austausch.
- Tarife, Zeugnistexte und Fristen sind nicht rechtlich geprüft; das bleibt an den Seiten stehen (`Ansicht::OHNE_GEWAEHR`).

## Aufgaben (`modules/tasks`, `/tasks`)

- Wiederkehrende Aufgaben (`Aufgaben::durchgang`), Wochenraster (`Einteilung`), Abläufe (`Ablaeufe`), Bestellung, Vorrat, Gerätebuch, Aufträge im Team (`Auftraege`).
- **Praxis zu = keine Aufgaben:** Zähler, Hinweise und Karten fragen zuerst `Praxistage::zu()`.
- Patientennummer nur in Abläufen „bei Bedarf“, nie in Adresse, Schlüssel, Meldung oder Hinweis; erledigte Durchgänge löschen sich selbst.
- Aufgabenlisten anderer Module bleiben dort; hier erscheinen nur Zahlen (`AndereModule`). Nie Aufgaben in zwei Modulen führen.
- Bereiche kommen aus der Basis; Dienstplan (Personal) geht vor eigener Wahl, diese vor dem Wochenplan.

## QM (`modules/qm`, `/qm`)

- Handbuch (`Dokumente`, `Html` als Reiniger mit fester Liste, `Docx`, `Import`), Lesepflichten, Patientenbefragung (`Befragung`), Fehlerbuch, Teambesprechung (`Besprechung`), Kühlschranktemperaturen (`Kuehl`).
- Fehlerbuch ohne Namen heißt ohne: kein Login, keine Uhrzeit, nichts im Verlauf. Neue Spalten oder Protokolle dürfen das nicht unterlaufen.
- Maßnahmen gibt es nur einmal (Tabelle `massnahmen`), auch für das Fehlerbuch.
- Besprechung: jedes Feld schickt Ausgangswert und neuen Wert (`Besprechung::mischen`); neue Teile der Live-Ansicht brauchen `data-bs-k`, neue Felder `data-bs-feld`.
- Kühlschrank: keine Alarmanlage, keine Bewertung von Impfstoffen; fehlende Werte heißen nie „in Ordnung“. CSV nimmt Dokumente nur von eingetragenen Absendern an.
- Gefährdungsbeurteilung (`Gefaehrdung`): Maßnahmen in `massnahmen` mit `eintrag` = −Nummer des Punkts; Beurteilungen zu Personen verschlüsselt und nur mit dem Recht `leitung`, auch in Zählern, Kacheln und Hinweisen.
- Formulare zum Ändern schicken „vorher“ mit (`Helfer::vorher`), geprüft in der Transaktion mit `Helfer::schonSo`; das versteckte Feld trägt `data-stand`, sonst überschreibt der zweite Klick nach der Meldung doch; neues Feld ⇒ auch in `FORMULAR` der Klasse.
- Anonyme Umfragen (`Diskussion`): nie Person und Wahl zusammen speichern, unter `MINDEST_ANONYM` Stimmen kein Ergebnis. Nicht bestandene Wissenschecks (`Lektionen`) werden nirgends gespeichert.
- Team-Ecke (`Teamecke`): Tipps und Lösung stehen vor der Auflösung nie in der Seite, auch nicht beim Spaßamt; keine Rangliste, keine Zahl je Person. Ansehen schreibt nichts, Hinweise nennen weder Namen noch Text.
  Auf die Startseite kommt sie nur über das Feld `teamecke` der Antwort `/hinweise`: eigene Karten und die eigene Frage, nie etwas über andere.
- Wundbehandlung (`Wunde`): keine fachlichen Inhalte mitliefern; gilt nur eingeschaltet, freigegeben und unverändert. Die Auswahl geht nie an den Server.
- T2med-Platzhalter (`Platzhalter::GRUPPEN`): Unbekanntes ist ein Hinweis, kein Fehler. Anhänge (`Dateien`) nur über `Seiten::anhangDarf`.
- Keine fremden Texte (Regelwerke, Fachverlage, Leitlinien) mitliefern, nur eigene Stichworte.

## Homepage (`modules/homepage`, `/homepage`) und Plugin

- Der Praxisserver schickt, WordPress ruft nie auf dem Server an. Übertragung unterschrieben (`Homepage`, HMAC und Ed25519), Anfragen holt der Server ab (`Anfragen`, `Termine`, `Bewerbungen`), Inhalte nur verschlüsselt.
- Texte: `Texte::KATALOG` und `PRAXISHERZ_TEXTE` im Plugin gleich halten, Ausgabe nur maskiert, JSON in Attributen mit `PRAXISHERZ_JSON_ATTRIBUT`.
- Farben, Symbole und Karten im Modul und im Plugin müssen übereinstimmen (Tests). Zeiträume prüft wegen des Seitencaches zusätzlich der Browser.
- Neue Fähigkeiten des Plugins an dessen gemeldete Version knüpfen. Das Plugin läuft ab PHP 7.4 und WordPress 5.3.
- `Google` legt Beiträge über den root-Dienst `google_beitraege.py` ab; Öffnungszeiten und Vertretungspraxen kommen nur aus der Basis.
- Terminvorschläge und Besuchsregeln rechnen in `anfrage.js` und im Kalender gleich (`tests/besuch-beispiel.json`, `tests/termin-link-beispiel.json`).

## Terminzettel (`modules/terminzettel`, `/terminzettel`)

- Virtueller Drucker „vTermine“ → `lib/auftraege.py` → Bild für den Bondrucker (`terminzettel.py`, `bonbild.py`). Oberfläche `Seite`, `Ansicht`.
- Zettel des Kalenders kommen über den Austausch `kalender_terminzettel`; Beschriftungen mit `Bon` im Kalender gleich halten. `link_*` nur für Kalender-Zettel, `cancel_*` nur für Zettel aus T2med.
- Den PC erkennt der Dienst an der Adresse des Druckauftrags (`lib/absender.py`).

# Außenteile

## Briefkasten (`briefkasten/`)

- PHP auf dem Webspace der Praxis, der Praxisserver holt ab (`POST /v1/abgleich`, HMAC). Er kennt weder Namen noch Geburtsdatum noch Inhalt.
- Grenzen nur über `zaehlen()` und `plaetze()` (prüfen und zählen in einem Schritt), Adressen über `Briefkasten::netz`. Nicht abgeholte Abbestellungen nie löschen.
- `formular.js`, `daten.js` und Teile im Fragebogen sind gleich zu halten. **Erst `briefkasten/VERSION` erhöhen, dann `scripts/briefkasten-soll.py`** (Soll für die Echtheitsprüfung `Pruefung`).
- Neue Fähigkeit ⇒ im Fragebogen an die gemeldete Version knüpfen; ein älterer Briefkasten muss weiter gehen. Seiten in `rem`, für Handy und Tablet.

## Lizenzserver (`lizenzserver/`)

- Praxisherz braucht keinen Schlüssel, hat keine Frist und keine Sperre; Updates kommen von GitHub. Der Lizenzserver liefert Zuordnungsdatei und Zusatzinhalte an freigeschaltete Praxen. Beschreibung: `docs/LIZENZ.md`.
- Wer etwas bekommt, entscheidet nur `Zugang::fuer`. Antworten sind unterschrieben. `installer/lizenz` und `lizenz.py` bleiben: Zuordnung und Agent brauchen sie.
- Prüfungen von Geheimnissen immer mit `Lizenzen::versuch` und `erlassen`. Neue Löschfrist auch im Formular nennen.
- Forum (`forum/`): Rechte je Aktion nur in `Eingang::AKTIONEN`; nie Titel, Texte oder Namen in E-Mails oder Protokolle. Neue Muster in `Text::funde` mit Gegenbeispielen in `tests/forum.php`.
- `daten/` nie ins Repository.

# Agent (`core/client/starter`, Go)

- Ein Programm für alles am PC: Dienst (Einrichtung, Drucker, Zertifikat, Aufträge), Symbol in der Leiste, Starter `praxisherz://`, Kartenleser, Sichtschutz, Telefon, Fenster „Offene Ziffern“, Lesen der T2med-Sicherung.
- **Bei jeder Änderung die Version des Agents erhöhen.** Neue Fähigkeiten nie an eine schon veröffentlichte Version knüpfen, sondern an die nächste.
- Fenster und Knöpfe immer in allen dreien: Windows (`*_windows.go`), `symbol-linux.py`, `symbol-macos.js`. Gemeinsame Inhalte in `fenster.go`, `anruf.go`, `notruf.go`.
- Namen und Rufnummern nie in Dateien oder Protokolle; Skripte bekommen sie über stdin. Patientennummern gehen nur mit GDT und Akte an den Agent.
- Teile mit eingespielter Zuordnung (T2med-Server) aktualisieren sich nur mit Zustimmung eines Administrators an diesem Rechner; nie eine Zustimmung aus Praxisherz annehmen (`agent_neu.go`). Neue Teile im Schema ⇒ `ZuordnungDatei::brauchtAgent`.
- T2med-Sicherung (`sicherung_*.go`): unpassende Werte über `falsch`, nie raten; an Praxisherz gehen nur Kennwörter und geprüfte Felder.
- Sollzustand aus PHP: Zuordnungen immer als `(object)`, ein leeres Array wird sonst zur Liste.
- Win32-Fenster nur mit `runtime.LockOSThread()`; sichtbare Kindprozesse mit `ShellExecuteExW`. In `install-windows.ps1` den Agent nur über `StarterRufen`.
- PowerShell 5.1: JSON immer erst in eine Variable, Skripte mit BOM schreiben. Alte Drucker nur nach Bestätigung löschen.
- `go get` ⇒ danach `go mod vendor`; keine Punkt-Dateien in `vendor` (der Release-Bau lehnt sie ab).

# Fallen aus der Praxis

**Rechte und Härtung** (Tests laufen als root ohne systemd und merken das nicht)

- Neuer Schreibzugriff der Basis-Seiten außerhalb `/var/lib/praxisherz/core` ⇒ `ReadWritePaths` in `installer/vorlagen/praxisherz-core-php.service`; neuer Lesezugriff ⇒ `open_basedir` in `php-fpm-core.conf`. Danach einmal `sudo bash installer/install.sh`.
- Hintergrunddienste der Module bekommen Ordner der Basis und Austauschordner nicht von selbst: in ihre `ReadWritePaths` eintragen (`tests/core/test_dienst_ordner.py`).
- Dienste laufen mit `UMask=0077`: Dateien für andere nach dem Anlegen mit `fchmod` freigeben. In Diensten mit `RestrictSUIDSGID` nie Setgid setzen; den Ordner `eingang` der Nachrichten nie per `chmod` anfassen.
- `open_basedir` gilt auch für `proc_open`: nur Pipes, nie `['file', '/dev/null', …]`. SQLite dort nie über eine URI öffnen, sondern mit `SQLITE_OPEN_READONLY`.
- qpdf und Ghostscript sind unter Ubuntu 26.04 per AppArmor begrenzt: Zwischendateien mit Endung `.pdf`, keine Ausgabe über stdout. Vor `-dPDFFitPage` immer `qpdf --flatten-rotation`.
- Das Pad braucht `AF_NETLINK` in `RestrictAddressFamilies`, sonst kommen keine Stiftpunkte an.

**Dienste und Installation**

- `.path`-Einheiten bemerken Dateien nur, wenn das Muster im letzten Teil des Pfads steht. Freiwillige Dienste mit `ConditionPathExists`, sonst gilt das Modul als „teilweise gestoppt“.
- `sudo praxisherz-update start` springt auf den Schnappschuss zurück, es räumt nichts auf. Beim Update nur `praxisherz-module-auto` starten; Module warten auf die Basis.
- Gehaltene Datenbankverbindungen (`datenbanken.py`) nie einzeln schließen, die Sperren gingen verloren.

**PHP und Datenbank**

- Neue Route der Basis mit JSON- oder rohem Körper ⇒ in `Request::fromGlobals` eintragen, sonst kommt sie leer an; dazu in die Tabelle von `tests/php/routen_rollen.php`.
- PDO bindet Werte als Text: Vergleiche mit Ausdrücken brauchen `CAST(? AS INTEGER)`. Kennungen aus Arrayschlüsseln mit `(string)` vergleichen (PHP macht aus Ziffern Zahlen).
- Zeiten der Praxis nie mit bloßem `date()` in Hintergrunddiensten rechnen, sie können in UTC laufen. Über Mitternacht nie „+ 86400“.
- `Verzeichnis::$ordner` in Tests gewechselt ⇒ `Verzeichnis::zuruecksetzen()`. Anfragen in Tests nur über den Testbrowser `tests/php/browser.php`.
- Seitentests prüfen, dass Formular und Knopf wirklich im HTML stehen, nicht nur die Aktion.

**Browser**

- Enter löst den ersten Absendeknopf aus: gegensätzliche Entscheidungen nie in ein Formular mit Eingabefeld.
- Gleichartige Formulare auf einer Seite brauchen ein unterscheidendes verstecktes Feld (`id`, `punkt`, `art`), sonst landen gemerkte Eingaben im falschen. Vertrauliche Formulare mit `data-nicht-merken`.
- Nach dem Abmelden kommt die Anmeldeseite mit HTTP 200: bei Hintergrundabfragen immer `ok` in der Antwort prüfen.
- In einem MutationObserver den DOM nur ändern, wenn sich wirklich etwas ändert, sonst friert der Tab ein.
- Eigene `display`-Regeln brauchen `[hidden] { display: none }`. Eine überzählige Klammer im CSS verschluckt die nächste Regel. Klasse und Kennung `heute` gehören der Startseite.
- Die CSP verbietet `eval`: in Playwright über Locator warten, nie `wait_for_function` mit Text. Kein `blob:` für Ton im Telefon.
- Bilder mit Patientendaten nur mit `private, no-cache` und ETag.

**Arbeiten mit mehreren Ständen**

- Eigene Blöcke in `core.js` und `core.css` am Ende ergänzen (Handy-Regeln stehen in `core.css` zuletzt). Nach dem Mischen von `Symbole.php` die `symbole.svg` neu erzeugen.
- Globale Variablen in `bootstrap.php` eines Moduls überschreiben die der Vorschau-Skripte: eigene Namen nehmen.

# Werkzeuge

| Zweck | Aufruf |
|---|---|
| Alle Tests, eine Gruppe, ein Wort | `bash tests/run-all.sh`, `… kern telefon`, `… --nur kalender`, `… --liste` |
| Browser-Tests (Playwright, Chromium) | `tests/browser/test_*.py`; starten die Vorschau selbst |
| Vorschau eines Moduls | `scripts/modul-vorschau` (`router.php`, `init-*.php`), Kasse `scripts/kasse-vorschau`, Basis `scripts/basis-vorschau`; immer mit eigenem Datenordner in `VORSCHAU_DATEN`, bei der Basis in `BASIS_DATEN` |
| Rolle in der Vorschau | `?als=carla` (MFA), `?als=arzt` |
| Bildschirmfotos | `bash scripts/bildschirmfotos.sh` (`docs/screenshots/README.md`), Hilfebilder `scripts/hilfe-bilder.py <Name>` |
| Agent bauen | `scripts/starter-bauen`; Tests mit `go test` in `core/client/starter` |
| Release bauen und prüfen | `scripts/release-bauen`, `scripts/release-pruefcode` |
| Fremdpakete prüfen | `scripts/sicherheit-pruefen.py`; Ausnahmen mit Grund und Datum in `.github/sicherheit-ausnahmen.json` |
| Soll des Briefkastens | `scripts/briefkasten-soll.py`, prüfen mit `--pruefen` |
| Modulbeschreibung prüfen | `core/bin/praxisherz-modul-pruefen` |
| Echtes Ubuntu 26.04 im Container | `tests/integration/ubuntu-26-04.sh`, `tests/integration/nginx.sh` |

Neues Modul mit Webseite: Beispieldaten in `scripts/modul-vorschau`, Eintrag in `tests/core/test_auskunft.py`, Ablauf in `tests/browser`, `README.md` und Anleitung in `core/hilfe`.
Aktualisieren eines Servers aus dem Klon: `git pull`, dann `sudo bash installer/install.sh`, oder in der Weboberfläche unter „Updates“.
