# Terminzettel – Release-Notizen

## 1.3.0-beta.58

- Die Einrichtung nennt jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 1.3.0-beta.57

- **Zettel aus dem Kalender:** druckt sie im eigenen Layout mit Logo und QR-Codes. Name und Terminart stehen nie darauf.
- Nach dem Update einmal `install.sh` (neuer Dienst). Nicht mit echtem Bondrucker oder auf der VM geprüft.

## 1.3.0-beta.56

- **Drucker je PC:** Der Zettel kommt am Bondrucker des PCs heraus, der die Terminliste aus T2med geschickt hat; das Protokoll nennt den PC. Ist der PC nicht erkennbar (Terminalserver, mehrere PCs mit einer Adresse), gilt der Drucker für alle.
- Braucht die Basis ab 0.22.0-beta.493. Nicht mit T2med, echtem Bondrucker oder auf der VM geprüft.

## 1.3.0-beta.55

- Die Beispiele in der Vorschau passen zusammen (Termine vor dem Urlaub, Vertretung mit eigenem Namen).

## 1.3.0-beta.54

- Fehlende Einrichtung mit direktem Link.

## 1.3.0-beta.53

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 1.3.0-beta.52

- Links zu Druckern und Firewall nur noch für Admins.

## 1.3.0-beta.51

- Bausteine in einer Karte, nur „Speichern“ ist grün, einheitliche Abstände.

## 1.3.0-beta.50

- Name, Anschrift und Logo aus den Praxisdaten; die Kopffelder sind dann gesperrt, für einen eigenen Text den Haken entfernen. Eigenes Logo weiter
  möglich; neue Verbindung „briefkopf“; Auskunft. Nicht mit Bondrucker geprüft.

## 1.3.0-beta.49

- „Zu den Druckern“ führt direkt zur Auswahl des Bondruckers.
- Einrichtungsschritte am Handy lesbar; Ablagefläche für das Logo. Nur Tests und Chromium, nicht auf der VM.
- Behoben: Die Texterkennung eines Bild-Belegs konnte auf einem stark ausgelasteten Server an der Zeitgrenze scheitern; sie rechnet jetzt mit einem Faden.

## 1.3.0-beta.48

- `LICENSE`: Hinweis auf die Bibliothek purego im Praxisherz-Agent für macOS ergänzt (Basis 0.22.0-beta.399); die Datei muss in allen Teilen gleich sein. Keine Änderung am Modul selbst.

## 1.3.0-beta.47

- **Seite neu aufgebaut (Wahl des Nutzers 19.12.2026: Entwurf B, „Einrichtung nur anfangs“):** Oben „Einrichtung“ in drei Schritten (Bondrucker zugeordnet, Terminliste aus T2med angekommen, Probedruck) – solange etwas fehlt, offen über dem Zettel, danach zugeklappt darunter; Protokoll der Druckaufträge und die Anleitung von Hand stehen darin. Kalender-QR, Absage per E-Mail und Nächste Urlaube haben den Ein/Aus-Schalter im Kopf des Bausteins. Schriftgröße als „Klein · Mittel · Groß · Sehr groß“ (1×1, 1×2, 2×2, 3×3) statt sieben Kürzeln; ein früher gewählter anderer Wert bleibt wählbar, bis er geändert wird (2×1, 2×3 und 4×4 sind neu nicht mehr wählbar). „Bon abschneiden“ steht im Endtext, der Erklärtext hinter dem „?“. Überschrift „Zettel gestalten“. Nur Tests und Vorschau, nicht mit Bondrucker.

## 1.3.0-beta.46

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-terminzettel` (vorher `ks-terminzettel`), Datenordner `/var/lib/praxisherz/terminzettel`, Dienste `praxisherz-terminzettel-…`, Programm unter `/opt/praxisherz/terminzettel`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.45

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Meldungen `p.notice`/`p.error` wie die Basis; alle Bereiche der Einstellungen mit Kennung (`#termine`, `#endtext`, `#qr`, `#absage`, `#urlaub`, `#protokoll`), die Suche der Seitenleiste findet sie einzeln. Der gemeinsame Rahmen `[data-einst]` bleibt bewusst aus (ein Formular mit Vorschau). Nicht mit echtem Drucker.

## 1.3.0-beta.44

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 1.3.0-beta.43

- **Sicherer (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Schreibende Anfragen nur noch von Seiten dieses Servers (Kopf `Sec-Fetch-Site`, wie in den übrigen Modulen).
- Nur mit Tests, nicht auf der VM geprüft.

## 1.3.0-beta.42

- **Aufgeräumt (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** alter Logo-Upload per Formular (`Seite::uploadBytes`, `$_FILES`) entfernt; das Logo geht nur noch roh an `/terminzettel/logo`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 1.3.0-beta.41

- Fehlerbehebung (gemeldet vom Nutzer 11.12.2026): Zwischen Anfangs- und Enddatum der nächsten Urlaube druckte der Bondrucker „?“ statt des Strichs. Die Codepage
  des Druckers (cp858) kennt den langen Strich „–“ nicht. Typografische Zeichen, die die Codepage nicht kennt (Striche, deutsche Anführungszeichen, „…“, schmale Leerzeichen),
  druckt der Bon jetzt in ihrer einfachen Form (`EINFACH` in `lib/terminzettel.py`). Test `tests/test_urlaub.py`. Nicht mit dem echten Drucker geprüft.

## 1.3.0-beta.40

- **Nächste Urlaube mit Vertretung** (Wunsch des Nutzers 09.12.2026): Einstellungen → „Nächste Urlaube“ (Vorgabe aus). Ganz unten auf dem Bon, nach dem Endtext, stehen die Schließungen
  (Urlaub, Fortbildung, Geschlossen) der nächsten 1, 2, 3, 6 Monate oder des nächsten Jahres mit den Vertretungspraxen aus Praxis → Öffnungszeiten (höchstens sechs; Feiertage,
  Sonderöffnungen und stundenweise Schließungen nicht). Überschrift und Schriftgröße einstellbar. Neue Verbindung `zeiten` (nicht Pflicht). Vorschau mit erfundenem Beispiel.
  Tests `tests/test_urlaub.py`, `tests/seite.php`. Nicht auf der VM, nicht mit dem echten Drucker geprüft.

## 1.3.0-beta.39

- Herkunftsvermerk zu einem Projekt ohne Lizenz aus dem Kopf der `module.toml` entfernt (Wunsch des Nutzers 08.12.2026). Nicht auf der VM geprüft.

## 1.3.0-beta.38

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüweg an die heutige Seitenleiste angepasst (Einrichtung → Module). Keine Änderung am Programm.

## 1.3.0-beta.37

- **Eigener Code statt Übernahme:** Der Code aus t2med-terminzettel 1.3.1 von Dr. Thomas Kienzle (dort ohne Lizenz veröffentlicht) ist vollständig neu geschrieben:
  `lib/terminzettel.py` neu gegliedert, `lib/kalender_qr.py` statt `calendar_qr.py`, `lib/bonbild.py` statt `escpos.py`, `lib/config.toml` neu gefasst, Tests neu
  (`test_auswertung`, `test_einlesen`, `test_kalender`, `test_bon_qr`, `test_druckdienst`, `hilfen.py`). 693 Vergleichsfälle (Auswertung des Terminblatts, Druckdaten für
  viele Layouts, Kalendereinträge, QR-Bilder) liefern Byte für Byte dasselbe wie vorher. Geändert: Wortlaut einiger Fehlermeldungen, Ausgabe von `--version`.
  Gleiche Zeilen mit dem Original: vorher bis 100 % je Datei, jetzt höchstens 6 % (allgemeine Zeilen).
- **Lizenzdatei im Modul:** `LICENSE` (Nutzungslizenz von Praxisherz) liegt jetzt auch im Modularchiv.
- Mit Tests geprüft (auch echte Texterkennung); **nicht auf der VM, nicht mit echtem Bondrucker.**

## 1.3.0-beta.36

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Hinweis bei Druckfehler); Bild neu erzeugt. Keine Änderung am Programm.

## 1.3.0-beta.35

- **Erklärungen hinter dem „?“:** Lange graue Erklärtexte unter Überschriften der Einstellungen erscheinen jetzt erst nach einem Klick auf das runde „?“ neben der Überschrift.
- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 1.3.0-beta.34

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 1.3.0-beta.33

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 1.3.0-beta.32

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.31

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 1.3.0-beta.30

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): Wurde der letzte Terminzettel nicht gedruckt, steht das rot in „Mein Überblick“ und als Zähler neben „Terminzettel“ (höchstens drei Tage; der nächste gelungene Druck räumt den Hinweis weg). Dafür `core_api = "2"` und `[web] hinweise = true`.
- Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.29

- Menüwege in Hinweisen und Hilfetexten nach der neuen Seitenleiste der Basis (0.22.0-beta.71): „Einrichtung → Praxisdaten/Server/Arbeitsplätze/T2med/Verbindungen/Dienste/Sicherung/Updates/Module/Sicherheit“ statt „Praxis → …“ bzw. „Betrieb → …“. Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.28

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.27

- Seite 1400 px breit wie alle anderen Seiten (`docs/MODUL-GESTALTUNG.md`). Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.26

- Menüweg in Hinweisen: „Praxis → Arbeitsplätze“ statt „Einrichten → Arbeitsplätze“ (Basis ab beta.57). Mit Tests geprüft.

## 1.3.0-beta.25

- Drucker „vTermine“: Der Hinweis nennt jetzt den Praxisherz-Agenten (Einrichten → Arbeitsplätze), der den Drucker auf jedem Windows-PC selbst einrichtet; die Handanleitung (Windows, PowerShell, Mac) steht als Notweg eingeklappt darunter. Der Verweis auf den entfallenen Schritt „Virtuelle Drucker“ ist weg. Ohne angekommenen Auftrag verweist der Hinweis auf „Drucker prüfen“ im Praxisherz-Symbol der Taskleiste.
- Menüwege nach der neuen Seitenleiste (Praxis → Drucker, Betrieb → Sicherheit), Herstellerzeile der PPD „Praxisherz“, ungenutzte Stilregel entfernt. Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.24

- Alte Bezeichnung in einem Test entfernt (keine Änderung der Funktion).

## 1.3.0-beta.23

- Druckermodell vTermine heißt „Praxisherz vTermine PDF“. Nicht auf der VM geprüft.

## 1.3.0-beta.22

- Texte: „die Suite“/„der Suite“ heißt jetzt überall „Praxisherz“. Nur Texte geändert, mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.21

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite; Wunsch von T2med nach einem unterscheidbaren Namen).
- Nur Texte geändert. Ersetzt 1.3.0-beta.20 (Zwischenstand mit anderem Namen, bitte nicht verwenden).
- Mit Tests geprüft, nicht auf der VM.

## 1.3.0-beta.19

- **Neuer Standardtext der Absage-Mail:** „Guten Tag, leider muss ich meinen Termin am {{termine}} absagen. Viele Grüße, {{patient}}“, Betreff „Terminabsage {{patient}}“. Die bisherigen Standardtexte werden beim Öffnen der Einstellungen durch den neuen ersetzt; selbst geänderte Texte bleiben unverändert. Nicht auf der VM geprüft.

## 1.3.0-beta.18

- **Absage-QR mit Patientenname und Terminen:** Der Betreff lautet standardmäßig „Terminabsage {{patient}}“ (der alte Standard „Terminabsage“ wird so übernommen). Im Betreff und im Text der Mail stehen die Platzhalter `{{patient}}`, `{{termine}}` (alle Termine mit Art), `{{termine_kurz}}` (nur Tag und Uhrzeit) und `{{erster_termin}}`; Einfüge-Knöpfe unter dem Textfeld. Passt die Liste nicht in den QR-Code, wird sie erst gekürzt, dann weggelassen. Nicht auf der VM geprüft.

## 1.3.0-beta.17

- Einrichtungsleitfaden: erster Punkt „Benötigte Hardware“ (Bondrucker Epson TM-m30III empfohlen).

## 1.3.0-beta.16

- **Keine blauen Punkte mehr:** Die Hinweise der Einrichtung (Bondrucker, Zettel aus T2med angekommen) bleiben in der Übersicht sichtbar, zählen aber nicht mehr als „noch zu tun“ und setzen keinen Punkt im Menü.

## 1.3.0-beta.15

- **Vorschau wieder gut lesbar:** Das Bild wurde in der schmalen Spalte ohne Glättung verkleinert, Buchstaben fransten aus. Die Vorschau ist jetzt ein Graustufenbild, wird vom Browser glatt verkleinert, und die Spalte ist etwas breiter. Der Ausdruck selbst ändert sich nicht. Nicht auf der VM geprüft.

## 1.3.0-beta.14

- Die beiden fast gleichen Blöcke „Letzter Auftrag und Dauer der Schritte“ und „Letzte Druckaufträge“ sind zu einem Block **„Druckaufträge und Dauer der Schritte“** zusammengefasst: oben der letzte Auftrag mit jeder Zeit in einer eigenen Zeile, darunter „Davor“ mit bis zu 12 Zeilen der früheren Aufträge (ohne den letzten Auftrag doppelt zu zeigen). Ohne Auftrag steht wie bisher der Hinweis zur Einrichtung von „vTermine“. Nur in den Tests geprüft, nicht auf der VM.

## 1.3.0-beta.13

- **Zeitmessung je Auftrag:** Das Druckprotokoll nennt nach jedem Auftrag die Dauer der Schritte: Umwandlung (PostScript/XPS zu PDF), Textlesen, **Texterkennung** (nur wenn der Beleg keinen Text enthält), Auswertung, Bon aufbauen (mit Logo und QR), Übergabe an den Drucker und gesamt. Bei Fehlern steht die Zeit bis zum Fehler dabei. Es wird nur die Zeit im Modul gemessen, nicht die Wartezeit in der Druckwarteschlange oder im Bondrucker.
- Auf der Seite gibt es unten einen eingeklappten Block **„Letzter Auftrag und Dauer der Schritte“** (jede Zeit in einer eigenen Zeile), zusätzlich zu „Letzte Druckaufträge“.
- Messung am Beispiel: Logo laden und umwandeln etwa 5 ms, Absage-Block etwa 20 ms; sie bremsen den Druck nicht.

## 1.3.0-beta.12

- **Absage-QR neu gestaltet:** Oben ein runder schwarzer **Balken** mit Kalender-Symbol und der Aufforderung in zwei Zeilen, darunter der QR-Code in **dickem, rundem Rahmen**; Balken und Rahmen sind gleich breit. Der Satz „Termin absagen: Code mit dem Handy scannen“ entfällt.
- Neuer Standardtext der Aufforderung: **„Verhindert? Bitte absagen.“** (der alte Standardtext wird bei bestehenden Einstellungen automatisch ersetzt; selbst geänderte Texte bleiben). Das Feld heißt jetzt „Aufforderung im Balken über dem QR-Code“.
- Fehler behoben, den es sonst beim größten QR-Code gegeben hätte: Der Block (QR plus Rahmen) darf höchstens 384 Punkte breit sein; der QR-Code wird dafür passend verkleinert.
- Ohne Schrift oder Bildbibliothek bleibt es beim bisherigen Text über einem schlichten QR-Code. Neuer Test `test_absage_block.py`; echte Ausgabe mit `python3-qrcode` und am Bondrucker nicht geprüft.

## 1.3.0-beta.11

- Einstellungen: Die Formularspalte hat dieselbe Breite wie die Seiten der Basis (860 px), die Vorschau steht rechts daneben. Nicht im Browser geprüft.

## 1.3.0-beta.10

- **Logo-Upload hing beim Hochladen** (Chrome drehte ewig, keine Meldung): Das Logo wird jetzt wie die Pad-Software der Signatur **roh per fetch** gesendet (kein Multipart-Formular mehr), Fehler und Erfolg stehen unter dem Knopf, danach lädt die Seite neu. `uploads = true` ist nicht mehr nötig und wurde wieder entfernt. Die genaue Ursache des Hängens ist nicht geklärt (nicht reproduzierbar ohne VM); der neue Weg ist der, der bei der Signatur auf der VM funktioniert.

## 1.3.0-beta.9

- **Logo-Upload ging nicht** („Bitte zuerst ein Bild auswählen“): Der Modul-Dienst nahm keine Formular-Uploads an. (Ersetzt durch beta.10.)
- Logo: Lage **links, Mitte oder rechts** wählbar (Kopf → „Lage“).
- Neu: **Absage per E-Mail**. Unten auf dem Bon steht ein QR-Code, der eine vorbereitete E-Mail öffnet (Empfänger, Betreff und Nachrichtentext frei wählbar; Größe Klein/Mittel/Groß; Text über dem Code). Standardmäßig aus. Der Nachrichtentext darf höchstens 400 Zeichen haben; ist der Code zu dicht, wird der Bon ohne ihn gedruckt. Nicht mit echtem Drucker und nicht mit einem Handy gescannt; die QR-Erzeugung ist hier nur ohne `python3-qrcode` getestet (Test übersprungen).

## 1.3.0-beta.8

- Drucker umbenannt: „Terminzettel“ → vTermine (PPD `vTermine-PDF.ppd`, Texte angepasst). Am Arbeitsplatz neu einrichten und in T2med neu wählen.

## 1.3.0-beta.7

- Tooltips bleiben im sichtbaren Bereich (verschoben statt schmaler).

## 1.3.0-beta.6

- Verweis auf den Schritt „Virtuelle Drucker“ unter „Arbeitsplatz einrichten“ der Basis; die Anleitung auf der Seite bleibt.
- Neuer Einrichtungs-Überblick (`bin/setup-overview`): Bondrucker zugeordnet, Praxisname im Kopf (optional), erster Terminzettel aus T2med am Bondrucker angekommen. Die Bereiche „Kopf“ und „Drucker“ klappen beim Sprung aus der Übersicht auf.

## 1.3.0-beta.5

- Der Haken „Terminzettel … drucken“ entfällt: Der Bondruck ist mit dem Modul immer aktiv.
- Kurze Beschreibung oben (Terminliste A6 aus T2med → virtueller Drucker → Bondrucker).
- Alle Bereiche sind standardmäßig zugeklappt; neue Tabler-Symbole statt Zeichen.
- „Speichern“ sitzt in einer unten mitlaufenden Leiste statt oben in der Ecke.
- Nicht auf der echten VM geprüft (Aussehen der Symbole, mitlaufende Leiste).

## 1.3.0-beta.4

- Der virtuelle Drucker „Terminzettel“ wird nur noch per IPP freigegeben; Samba ist optional (Verwaltung → Drucker).

## 1.3.0-beta.3

- Die Einstellungsseite steht jetzt im Rahmen der Suite: Die Seitenleiste mit dem Menü bleibt links sichtbar (wie bei der Kasse), die eigene Kopfzeile entfällt.
- Neu aufgebaut: Kopf, Termine, Endtext, Kalender-QR, Letzte Druckaufträge und die Einrichtung der Arbeitsplätze sind Ausklappzeilen im Stil der Basis. Die Vorschau mit „Beispiel-Terminzettel drucken“ bleibt rechts stehen, auch beim Scrollen. „Speichern“ steht oben rechts.
- Das eigene Stylesheet ist kleiner, weil Karten, Knöpfe und Hintergrund jetzt von der Basis kommen. Funktionen und Rechte unverändert.

## 1.3.0-beta.2

- Fehler behoben: Nach dem Update zeigte der Browser noch das alte Skript und den alten Stil (eine Stunde Zwischenspeicher). Das alte Skript las die neuen Auswahlleisten falsch (immer die größte Stufe), daher wirkte die Vorschau viel zu groß und die Seite zerstört. Skript und Stil tragen jetzt eine Versionskennung in der Adresse und laden nach jeder Änderung neu.
- Formular kompakter: kleinere Auswahlleisten, „F“ statt „Fett“, weniger Abstand, Beschriftungen statt Zwischenüberschriften.

## 1.3.0-beta.1

- Einstellungsseite neu geordnet: je ein Block für Kopf, Termine, Endtext, Kalender-QR und Drucken, in der Reihenfolge des Bons. Schriftgröße und Fett stehen als kleine Auswahlleiste direkt beim jeweiligen Text (statt vieler Aufklapplisten).
- Praxisname (erste Zeile) und Adressblock sind jetzt getrennte Felder mit eigener Schrift. Bereits gespeicherte Einstellungen werden beim Öffnen automatisch aufgeteilt (erste Zeile des alten Kopfes = Praxisname, Rest = Adressblock; Größe und Fett bleiben erhalten).
- Neu: Praxislogo. Auf der Einstellungsseite hochladen (PNG, JPEG oder GIF bis 2 MB); es wird in Schwarz-Weiß umgerechnet und oben mittig auf den Bon gedruckt, Breite Klein/Mittel/Groß, die Vorschau zeigt es mit. Ein Logo ohne lesbare Datei verhindert den Ausdruck nie. Nicht auf echtem Bondrucker getestet (Raster `GS v 0`, wie bisher bei anderen Grafiken).

## 1.2.4-beta.2

- Windows-Skript: Anschluss und Drucker werden bis zu viermal angelegt (Pause nach dem Spooler-Neustart, sonst Fehler 0x800703eb), am Ende zeigt es den angelegten Drucker. Nicht getestet (auf dem Windows-PC des Anwenders klappte der Befehl `Add-Printer` beim zweiten Versuch).

## 1.2.4-beta.1

- Virtuelle Drucker bieten nur noch das Papierformat des Moduls an (neu in module.toml: `paper`, Vorgabe A4; Kasse A4, Terminzettel A6) statt A6/A5/A4/Letter. Nicht mit Windows getestet.

## 1.2.3-beta.2

- Windows-Skript korrigiert: Der Druckspooler wird nach dem Aktivieren der Windows-Funktion neu gestartet und es wird auf den laufenden Dienst gewartet (vorher „Spoolerdienst ist nicht erreichbar“). Nicht getestet.

## 1.2.3-beta.1

- Windows-Anleitung robuster: Das PowerShell-Skript startet den Druckspooler neu und entfernt zuerst den alten Drucker (behebt „Das Handle ist ungültig“ in den Druckereigenschaften); neuer Hinweis zur Fehlerbehebung. Nicht getestet (vom Anwender am Windows-PC bestätigt: Neueinrichtung per IPP-Adresse mit IPP-Class-Treiber funktioniert).

## 1.2.2-beta.1

- Die Anleitung auf der Einstellungsseite folgt dem Format der Kasse (SumUp-Rechnung): Windows mit „Microsoft IPP Class Driver“ (nicht mehr „Generic / Text Only“), Adresse per IP, PowerShell-Befehle, Mac mit PPD. Nicht getestet (Tests auf Wunsch nicht ausgeführt).

## 1.2.1-beta.1

- Neu: Auf der Einstellungsseite steht „Letzte Druckaufträge“: Zeit, Art des Auftrags (PDF, PostScript, XPS, Text), Größe und Ergebnis („Bon an die Warteschlange übergeben“ oder die Fehlermeldung). Es werden nur feste Texte protokolliert, keine Patientendaten. Kommt nach dem Drucken aus T2med kein Eintrag, erreicht der Auftrag den virtuellen Drucker nicht.
- Nicht auf der echten VM getestet.

## 1.2.0-beta.1

- Die Papierbreite des Bondruckers (58/80 mm) kommt zentral aus der Basis (Verwaltung → Drucker → Wofür welcher Drucker?, ab Basis 0.21.0-beta.1); das Feld „Bondrucker-Modell“ entfällt, die Seite zeigt die eingestellte Breite an. Ändert sich die Breite, wird das gespeicherte Layout für den Druckdienst automatisch neu erzeugt. Bei einer älteren Basis gilt 58 mm.
- Nicht auf echtem Bondrucker getestet.

## 1.1.3-beta.1

- Behoben: Druckt T2med mit dem Windows-Treiber „Generic / Text Only“ (reiner Text), wurde der Auftrag vom virtuellen Drucker „Terminzettel“ nicht angenommen, weil er nur PDF, PostScript und XPS erlaubte. Jetzt werden auch `text/plain` und rohe Aufträge (`application/octet-stream`, so sendet der Text-Treiber über Samba/IPP) angenommen.
- Reiner Text aus dem Windows-Treiber (Windows-1252, Umlaute) wird erkannt, wenn er kein gültiges UTF-8 ist.
- Nicht auf der echten VM mit T2med getestet. Nach dem Update den Drucker „Terminzettel“ neu synchronisieren lassen (Basis startet den virtuellen Drucker mit der neuen Formatliste).

## 1.1.2-beta.1

- Behoben: Die Größe „Klein“ des Kalender-QR-Codes (160 Druckpunkte) war für den Kalendereintrag zu klein, der QR-Code wurde weder in der Vorschau noch beim Druck erzeugt. Die Größen sind jetzt Klein 224, Mittel 292 und Groß 384 Druckpunkte (je mindestens 3 Punkte pro Modul).
- Die Vorschau erklärt jetzt, warum ein QR-Code nicht auf den Bon passt, und weist darauf hin, wenn Änderungen noch nicht gespeichert sind (gedruckt wird nur der gespeicherte Stand, z. B. das Papierformat 80 mm).
- Nicht auf echtem Drucker getestet.

## 1.1.1-beta.1

- Neue Vorgaben: QR-Code mittig unter dem Termin, erste Zeile des Kopfes 2×2, Adressbereich 1×1, Termine 2×2. Bereits gespeicherte Layouts bleiben unverändert.
- Tooltip beim Kalender-Titel (Präfix): erklärt, dass der Text im Kalendereintrag steht, der beim Scannen des QR-Codes entsteht.

## 1.1.0-beta.1

- Gestaltung an die Suite angepasst (Petrol, Karten, Kopfzeile mit Logo, gleiche Knöpfe und Eingabefelder).
- Der Kopf des Bons ist beim ersten Öffnen mit den Praxisdaten der Basis vorbelegt (Name, Straße, Ort, Kontakt aus Verwaltung → Server und Name) und bleibt frei änderbar; ein gespeicherter Kopf wird nicht überschrieben. Beim ersten Besuch wird dieses Layout angelegt, damit schon ohne Speichern gedruckt wird.
- Nicht auf einem echten Bondrucker geprüft; das neue Aussehen nicht in einem echten Browser angesehen.

## 1.0.1-beta.1

- Behoben: Nach der Installation meldete der Gesundheitstest „Das Modul antwortet nach dem Start nicht“, weil er das Programm
  `gxps2pdf` verlangte, das Ubuntu nicht liefert (Paket libgxps-utils enthält `xpstopdf`). Der Test verlangt jetzt nur noch
  die Programme für PDF, PostScript und Texterkennung; für XPS wird `xpstopdf` bzw. `gxps2pdf` genommen, was vorhanden ist.
- Nicht auf echtem Ubuntu 26.04 geprüft; die Ursache ist aus der Programmliste abgeleitet, nicht aus dem Protokoll der VM.

## 1.0.0

- Der T2med-Terminzettel (t2med-terminzettel 1.3.1 von Dr. Thomas Kienzle) ist ein eigenes Modul der Kienzle-Suite 2.0
  und nicht mehr Teil der Kasse. Installation über Verwaltung → Module.
- Virtueller Drucker „Terminzettel“ (IPP und Windows-Freigabe über die Druckverwaltung der Basis): T2med druckt das
  Terminblatt (PDF, PostScript, XPS; Bild-PDFs mit Texterkennung), das Modul gibt einen Bon mit Kalender-QR je Termin aus.
- Der Bondrucker kommt aus Verwaltung → Drucker → „Wofür welcher Drucker?“, nicht aus dem Modul.
- Layout (Kopf, Überschrift, Termine, Endtext, QR) mit Live-Vorschau und Testdruck: Seitenleiste → Einstellungen → Terminzettel.
  Recht „Layout“; Admins des Moduls haben es immer.
- Aufträge werden nur im Arbeitsspeicher des Druckdienstes verarbeitet und nach dem Lesen sofort entfernt; es gehen keine
  Patientendaten in Druckauftrag-Namen, Protokolle oder Fehlermeldungen.
- Nicht übernommen: Layout-Einstellungen aus der alten Kasse bzw. /etc/terminzettel (einmal neu einstellen).
- Nur mit nachgestelltem Drucker (ohne echten Bondrucker, ohne Windows-/Mac-Arbeitsplatz) geprüft.
