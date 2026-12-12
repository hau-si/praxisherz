# Release-Notizen Fax

## 0.1.0-beta.49

- Fehlerberichte zeigen die Gründe des neuen Faxversands (Telefon ab 0.1.0-beta.100): „Übertragung abgebrochen“, „Nummer gesperrt“,
  „durch Neustart unterbrochen“, „Dokument nicht lesbar“, „Zeit überschritten“. Der Bericht selbst listet jeden Versuch auf.

## 0.1.0-beta.48

- **Neue Faxe nur noch im Modul Dokumente (erster Schritt der Zusammenlegung von Fax und Dokumente):** Ist das Modul Dokumente installiert
  und übernimmt es die Faxe (dort Einstellungen → Eingänge, Vorgabe an), liegt ein empfangenes Fax nur noch im Posteingang von Dokumente und
  nicht mehr zusätzlich im Faxeingang. Der Faxeingang zeigt dann einen Hinweis; früher empfangene Faxe und gescheiterte Empfänge bleiben dort.
- Für solche Faxe entfallen im Modul Fax Texterkennung, Archiv und die Ablage im Netzwerkordner (die Aufbereitung macht Dokumente). Die
  E-Mail „Neues Fax“ kommt weiter und nennt dann „Dokumente“ als Ort.
- Sicherheit gegen Verlust: Meldet sich das Modul Dokumente länger als 10 Minuten nicht (entfernt, Übernahme ausgeschaltet, Dienst steht)
  oder lässt sich das Fax nicht übergeben, bleibt es wie bisher im Faxeingang.
- „Fax senden“, Telefonbuch und Sendeberichte bleiben vorerst im Modul Fax. Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem Fax.

## 0.1.0-beta.47

- **Empfangene Faxe gehen zusätzlich an das neue Modul „Dokumente“** (Posteingang mit Aufbereitung, KI-Erfassung und Vidieren), wenn es
  installiert ist: eine Kopie der PDF mit Absendernummer und Empfangszeit im Austauschordner beider Module. Der Faxeingang selbst bleibt
  unverändert; ohne das Modul Dokumente geschieht nichts.
- Nur mit Tests geprüft, nicht auf der VM (Austauschordner mit echten Rechten).

## 0.1.0-beta.46

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Reiter Eingang | Sendeprotokoll als `nav.unter-reiter` der Basis (eigene `fx-reiter`-Stile entfallen); Zeiten in allen Listen (auch Sendeprotokoll und Telefonbuch) als „heute 14:30“ / „gestern 14:30“ / „03.12. 14:30“, mit Jahr, wenn es nicht das laufende ist; Meldungen `p.notice`/`p.error` wie die Basis; Suchfeld „Absender oder Faxtext suchen“. Nicht auf der VM.

## 0.1.0-beta.45

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.44

- **Sicherer (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Schreibende Anfragen nur noch von Seiten dieses Servers (Kopf `Sec-Fetch-Site`, wie in den übrigen Modulen); ein Fax im Eingang gilt nur dann als gelesen, wenn die Seite des Moduls es öffnet (nicht über einen Link einer fremden Seite). Test dazu.
- **README (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Faxdrucker „vFax“ (weitere unter Einstellungen → Faxdrucker) statt „vFax1 …“.
- Nur Dokumentation.

## 0.1.0-beta.43

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Startknopf mit Symbol „Start“; alter Upload-Weg per Formular (`Fax::hochladen`, `$_FILES`, `[web] uploads`) entfernt – Dateien gehen nur noch roh an `/fax/hochladen`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.42

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** „Erneut senden“ an einem Fehlerbericht erledigt den Bericht gleich mit; der neue Versuch bekommt
  seinen eigenen Bericht (Sendeprotokoll oder wieder Fehlerberichte).
- Nicht mit echter Anlage, nicht auf der VM geprüft.

## 0.1.0-beta.41

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Seitenkopf mit fünf Knöpfen – „Fehlerberichte“ ist ein Reiter unter „Sendeprotokoll“
  (Gesendet | Fehlerberichte, Zähler am Knopf). Zähler im Stil der Basis (`.zaehler`). In den Listen runde Knöpfe statt Textknöpfen: Fax öffnen,
  Bericht ansehen, Erneut senden, Erledigt. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.40

- **Archiv im Faxeingang; aus dem Exportordner entfernte Faxe werden von selbst archiviert** (Wunsch des Nutzers). Liest ein anderes Programm
  (z. B. T2med) die exportierten Faxe aus dem Exportordner auf dem Netzwerkspeicher ein und löscht sie dort, markiert das Modul das Fax als
  gelesen und legt es ins Archiv (Einstellung unter Fax → Einstellungen → Netzwerkspeicher, Vorgabe an). Etwa alle zwei Minuten fragt das
  Modul die Dateinamen der Exportordner ab (nur Namen, über die Basis 0.22.0-beta.235). Archiviert wird nur, wenn die Ablage auf dem NAS
  bestätigt ist und eine spätere, vollständige Liste die Datei nicht mehr enthält; ist der Netzwerkspeicher nicht erreichbar oder fehlt der
  Ordner, passiert nichts. Faxe, die vor diesem Update exportiert wurden, gleicht das Modul nicht ab.
- Im Eingang gibt es je Fax einen Knopf „Archivieren“, im Archiv „Zurück in den Eingang“. Archivierte Faxe zählen nicht als neu, die Suche
  funktioniert auch im Archiv; die Aufbewahrungsfrist gilt wie im Eingang.
- Nur mit Tests (nachgestellter Netzwerkspeicher) geprüft; nicht mit echtem NAS, T2med oder auf der VM.

## 0.1.0-beta.39

- **Sicherheit: Sperren für Faxziele.** Faxe an teure Sondernummern (0900, 0137, 0138, 118, 019) werden abgelehnt. **Faxe ins Ausland sind
  ab jetzt gesperrt**, bis ein Administrator sie unter Fax → Einstellungen → „Sperren“ erlaubt. Vorher konnte jedes Konto mit dem Recht
  „Senden“ an beliebige Nummern faxen. Nur mit Tests geprüft; nicht mit echter Leitung.

## 0.1.0-beta.38

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüweg an die heutige Seitenleiste angepasst (Einrichtung → Module). Keine Änderung am Programm.

## 0.1.0-beta.37

- **Lizenzdatei im Modul:** `LICENSE` mit dem MIT-Hinweis für die aus Kienzlefax übernommenen Teile liegt jetzt auch im Modularchiv (Pflicht der MIT-Lizenz). Keine Änderung am Programm.

## 0.1.0-beta.36

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Papierkorb, Hinweise, Einstellungen); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.35

- **Erklärungen hinter dem „?“:** Lange graue Erklärtexte unter Überschriften der Einstellungen erscheinen jetzt erst nach einem Klick auf das runde „?“ neben der Überschrift.
- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.34

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.33

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.32

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.31

- **Einstellungen im neuen einheitlichen Aufbau** (Wahl des Nutzers: Entwurf C): Bereiche links mit Zustandspunkt, Inhalt rechts; am Handy als Leiste oben. Braucht Basis 0.22.0-beta.116. Im Browser geprüft, nicht auf der VM.

## 0.1.0-beta.30

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM. Favoriten-Stern und Verlauf sind gezeichnete Symbole.
- **Rückfragen an Ort und Stelle** statt Browser-Fenster (z. B. vor dem Löschen oder erneuten Senden): Frage mit ✓ und ✕ direkt am Knopf; Fehlermeldungen erscheinen auf der Seite.

## 0.1.0-beta.29

- **Rückmeldung zur E-Mail bei Faxeingang** (Wunsch des Nutzers): Einstellungen → Benachrichtigung zeigt, ob die letzte E-Mail verschickt wurde, noch wartet oder scheiterte (mit Grund, z. B. abgelaufene Google-Anmeldung). Scheiterte sie, bekommen Admins einen roten Hinweis im Überblick und an „Fax“ in der Seitenleiste. Braucht Basis 0.22.0-beta.109 (ältere Basis: nichts ändert sich).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.28

- **Text im Fax markierbar** (Wunsch des Nutzers): Die Texterkennung legt die erkannte Schrift jetzt unsichtbar über die Seiten (durchsuchbare PDF). Das Fax sieht unverändert aus; Text lässt sich markieren, kopieren und mit Strg+F suchen. Ein Lauf je Seite liefert Text und Textebene (Tesseract `textonly_pdf`), qpdf legt sie über das Fax (`Fax::textebeneEinfuegen`); hat die PDF schon Text, kommt keine zweite Ebene dazu. Gilt für neu empfangene Faxe.
- **Ablage im Netzwerkordner erst, wenn alles fertig ist** (Wunsch des Nutzers): Ist die Texterkennung an, legt das Modul ein Fax erst ab, wenn Drehen und Texterkennung abgeschlossen sind – auch wenn das Drehen ausgeschaltet ist. Hängt die Erkennung, nach 2 Stunden trotzdem (mit Eintrag im Protokoll; bisher nach 15 Minuten). Die Ablage selbst schreibt wie bisher erst unter einem Zwischennamen (`.part`) und benennt danach um.
- Neues Paket `poppler-utils` (Prüfung auf vorhandenen Text).
- Mit Tests geprüft (echtes Ghostscript, Tesseract, qpdf und pdftotext, erfundenes Fax). **Nicht auf der VM und nicht mit echten Faxen geprüft.**

## 0.1.0-beta.27

- Drehen falsch herum empfangener Seiten (beta.26) funktioniert jetzt auch unter Ubuntu 26.04: Die Zwischendatei von qpdf endet auf `.pdf`, sonst verweigert der AppArmor-Schutz von qpdf das Schreiben. Meldungen im Protokoll nennen die erkannte Richtung bzw. den Grund, wenn das Drehen scheitert.
- Fehlerbericht nennt die Gründe der neuen Wiederholungen im Modul Telefon (ab 0.1.0-beta.48): „Verbindung abgebrochen“ und „Übertragung gestört“. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.26

- **Falsch herum empfangene Seiten werden gedreht** (Wunsch des Nutzers): Die Texterkennung prüft jede Seite eines empfangenen Faxes auf ihre Richtung (Tesseract-Richtungserkennung) und dreht quer oder kopfüber liegende Seiten in der Fax-PDF selbst richtig herum (qpdf). Danach wird der Text der gedrehten Seiten gelesen. Seiten ohne genug Text oder mit unsicherer Erkennung bleiben, wie sie sind. Aufbewahrungsfrist und Dateirechte ändern sich nicht.
- Schalter unter Einstellungen → Texterkennung („Quer oder kopfüber empfangene Seiten dabei richtig herum drehen“, an als Vorgabe).
- Die Ablage im Netzwerkordner wartet bis zu 15 Minuten auf die Texterkennung, damit dort schon die gedrehte Fassung landet.
- Neue Pakete `tesseract-ocr-osd` und `qpdf` (AppArmor-Ergänzung für `qpdf`).
- Mit Tests geprüft (echtes Ghostscript, Tesseract und qpdf, erfundenes Fax), nicht auf der VM und nicht mit echten Faxen.

## 0.1.0-beta.25

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.24

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.
- **Ton bei Neuem:** Der Hinweis für ein neues Fax im Eingang trägt die Kennung `ton`; die Basis (ab 0.22.0-beta.78) spielt dann in geöffneten Praxisherz-Seiten einen kurzen Ton. Abschalten je Person: Mein Konto → Hinweise.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.23

- **Papierkorb im Faxeingang** (Wunsch des Nutzers): „Löschen“ legt ein Fax in den Papierkorb; dort bleibt es 7 Tage und lässt sich wiederherstellen oder endgültig löschen (Eingang → Knopf „Papierkorb“). Der Lesestand bleibt beim Wiederherstellen erhalten.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.22

- **Abmeldung bei Untätigkeit wirkt jetzt auch hier** (Wunsch des Nutzers): Abfragen, die die Seite von selbst wiederholt (Stand laufender Faxe), tragen die Kennung `X-Praxisherz-Hintergrund` und verlängern die Sitzung nicht mehr. Zwei Minuten vor der Abmeldung erscheint die gelbe Leiste der Basis mit „Angemeldet bleiben“.
- Mit Tests geprüft, nicht auf der VM und nicht hinter echtem nginx.

## 0.1.0-beta.21

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): `GET /fax/hinweise` liefert die Zahl ungelesener Faxe (Recht „eingang“) und nicht gesendeter Faxe (Recht „senden“). Daraus entstehen die Karte „Mein Überblick“, der Zähler neben „Fax“ in der Seitenleiste und die Zahl im Titel des Browser-Tabs. Nur Zahlen, keine Absender. Braucht Basis 0.22.0-beta.73.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.20

- Menüwege in Hinweisen und Hilfetexten nach der neuen Seitenleiste der Basis (0.22.0-beta.71): „Einrichtung → Praxisdaten/Server/Arbeitsplätze/T2med/Verbindungen/Dienste/Sicherung/Updates/Module/Sicherheit“ statt „Praxis → …“ bzw. „Betrieb → …“. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.19

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM. Im Faxeingang „Öffnen“ mit Symbol, im Telefonbuch Bearbeiten als Stift.

## 0.1.0-beta.18

- Seiten 1400 px breit wie alle anderen Seiten (`docs/MODUL-GESTALTUNG.md`). Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.17

- Menüweg in Hinweisen: „Praxis → Arbeitsplätze“ statt „Einrichten → Arbeitsplätze“ (die Basis hat die Gruppe „Einrichten“ ab beta.57 unter „Praxis“ eingeordnet). Mit Tests geprüft.

## 0.1.0-beta.16

- Faxdrucker: Der Hinweis nennt jetzt den Praxisherz-Agenten (Einrichten → Arbeitsplätze), der die Faxdrucker auf jedem Windows-PC selbst einrichtet und neue Drucker selbst übernimmt; die Handeinrichtung steht als Notweg eingeklappt darunter. Nach einer Änderung der Druckerliste bleibt der Abgleich unter Praxis → Drucker nötig.
- Menüwege nach der neuen Seitenleiste (Praxis → Drucker/Verbindungen/Praxis, Betrieb → Module), ungenutzte Stilregeln entfernt. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.15

- Texte: „die Suite“/„der Suite“ heißt jetzt überall „Praxisherz“. Nur Texte geändert, mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.14

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite) in Texten, Hinweisen und Dienstbeschreibungen. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.13

- **„Erneut senden“ direkt in Sendeprotokoll und Fehlerberichte:** Statt wie bisher über die Dokumentliste von „Fax senden“ (Quelle „Sendefehler“) gibt es jetzt einen Knopf **„Erneut senden“** direkt an jedem Eintrag, mit Rückfrage; er sendet an denselben Empfänger mit denselben Einstellungen (Auflösung, ECM) erneut. Der Knopf erscheint nur, solange das Original noch vorliegt.
- **Original auch bei erfolgreich gesendeten Faxen aufbewahrt:** Der Fax-Worker (Modul Telefon, ab 1.3.20) legt das Original jetzt auch bei Erfolg zusätzlich ab (`sendeberichte/eingang/`, analog zum bisherigen Verhalten bei Fehlern). Das Modul Fax hebt es **7 Tage** auf (`Fax::PROTOKOLL_ORIGINAL_TAGE`, fest, unabhängig von der Aufbewahrungsfrist des Sendeprotokolls selbst); danach bleibt nur noch der Bericht, das Original wird beim Aufräumen gelöscht.
- Hover-Vorschau im Faxeingang vergrößert (360px → 480px Breite).
- Drag-and-Drop-Bereich auf „Fax senden“ vergrößert (mehr Innenabstand, Mindesthöhe).
- Braucht Modul Telefon ≥ 0.1.0-beta.21 (Worker-Änderung); mit einer älteren Version fehlt nur der Resend-Knopf im Sendeprotokoll, sonst unverändert nutzbar.

## 0.1.0-beta.12

- **Windows-Freigabe „Fax-Ausgang“ für sofortige Faxübernahme:** Das Modul bietet den Ordner `ablage` als Freigabe an (`[[fileshare]]`, Basis 0.22.0-beta.13). Ein Admin schaltet sie unter Verwaltung → Drucker ein; danach genügt es, ein PDF oder Bild auf `\\<Server>\Fax-Ausgang` zu ziehen. Die Pfad-Einheit `kienzle-fax-lauschen.path` überwacht den Ordner, die Datei erscheint in „Fax senden“ (Quelle NAS) nach etwa ein bis zwei Sekunden. Dateien, die noch kopiert werden, werden erst übernommen, wenn sie sich eine Sekunde nicht mehr ändern.
- Zugriff mit Anmeldung: Benutzer `ks-fax` und das beim Einschalten vergebene Kennwort (in Windows beim Verbinden „andere Anmeldedaten“ wählen und speichern lassen). Nur aus Netzen erreichbar, für die die Firewall „Drucken über Windows-Freigabe (445)“ freigegeben ist. Nicht am echten Arbeitsplatz geprüft.

## 0.1.0-beta.11

- **Neue Datei im Lauschordner sofort übernehmen:** Neue Pfad-Einheit `kienzle-fax-lauschen.path` startet die Pflege, sobald der Ablage-Dienst eine Datei vom NAS in den Eingang legt (bisher bis zu eine Minute Wartezeit). Zusammen mit dem Lauschdienst der Basis (alle 15 Sekunden, Basis 0.22.0-beta.11) erscheint die Datei nach etwa 15 bis 30 Sekunden. Nicht am echten NAS geprüft.
- Lauschordner: Eine für das Modul nicht lesbare Datei wird nicht mehr als „leer“ gemeldet und in den Fehlerordner geschoben, sondern bleibt liegen und wird im Protokoll genannt. (Ursache der Nichtübernahme war ein Rechtefehler im Ablage-Dienst der Basis, siehe Basis 0.22.0-beta.9.)

## 0.1.0-beta.10

- **Texterkennung empfangener Faxe:** Ein eigener Dienst (`kienzle-fax-ocr`, jede Minute, niedrige Priorität, höchstens 5 Faxe je Lauf) liest neue Faxe mit Tesseract (Deutsch, 300 dpi, höchstens 30 Seiten). Alles bleibt auf dem Server; der Text liegt als `<fax>.txt` (0600) neben dem Fax und wird mit ihm gelöscht. Neue Pakete: `tesseract-ocr`, `tesseract-ocr-deu`.
- **Suche im Faxeingang:** Suchfeld oben; alle Wörter müssen vorkommen (Absender, Name aus dem Telefonbuch, Nummer und erkannter Text). Treffer zeigen einen kurzen Textausschnitt; noch nicht gelesene Faxe zeigen „Text wird erkannt …“.
- Einstellungen → „Texterkennung“: an (Standard) oder aus; aus löscht alle erkannten Texte.
- Ein Fax, das sich nicht lesen lässt, bekommt einen leeren Text (kein endloses Wiederholen); der Grund steht im Protokoll des Moduls.
- Geprüft mit Tests (echtes Ghostscript und Tesseract). **Nicht auf der VM geprüft** (neue Pakete, Dienst mit systemd-Härtung, Dauer bei echten Faxen).

## 0.1.0-beta.9

- **Fehler behoben: Vorschau blieb leer** (bei „Fax senden“ und im Faxeingang). Ghostscript wurde mit `/dev/null` als Eingabe gestartet; `/dev/null` liegt außerhalb der Ordner, die das Modul-PHP öffnen darf (`open_basedir`), deshalb startete Ghostscript auf dem Server gar nicht. Seitenzahl (Ersatzweg) und Zusammenfügen mehrerer Dokumente waren ebenso betroffen. Jetzt nur noch Pipes; Fehler von Ghostscript stehen im Protokoll des Moduls.
- Die Seitentests laufen jetzt mit derselben `open_basedir`-Sperre wie auf dem Server (der Test schlug mit dem alten Stand fehl).
- **Nicht auf der VM geprüft.**

## 0.1.0-beta.8

- Lauschordner: Eine für das Modul nicht lesbare Datei wird nicht mehr als „leer“ gemeldet und in den Fehlerordner geschoben, sondern bleibt liegen und wird im Protokoll genannt. (Ursache der Nichtübernahme war ein Rechtefehler im Ablage-Dienst der Basis, siehe Basis 0.22.0-beta.9.)

## 0.1.0-beta.7

- **„Fax senden“ neu (Entwurf A „Liste mit Häkchen“):** Alle Dokumente aus allen Quellen (Faxdrucker, NAS-Ordner, hochgeladen, Sendefehler) stehen in **einer** Liste, neueste oben, mit Quelle, Zeit und **Seitenzahl**. Das **neueste ist vorgewählt**. Rechts die **Vorschau** (oberer Teil der ersten Seite, in Graustufen wie beim Faxgerät); sie folgt der Maus über der Liste.
- **Mehrere Dokumente an eine Nummer:** Angehakte Dokumente werden in der **Reihenfolge des Anhakens** (Zahl im Kästchen) zu **einem Fax** zusammengefügt (ein Anruf, ein Sendebericht, Titel „Erstes + N weitere“). Unter „Erweitert“: „Jedes Dokument als eigenes Fax“, Auflösung, Fehlerkorrektur. Bei mehr als 15 Seiten erscheint der Hinweis, dass einzelne Faxe zuverlässiger sein können.
- **Empfänger:** Standard ist **ein** Empfänger, weitere über „+ weiterer Empfänger“ (mit × wieder entfernen). Darüber die **Favoriten** (★) und die zuletzt angefaxten Empfänger (⟲) zum Anklicken. Das Namensfeld sucht im Telefonbuch nach **Namensteilen** (Pfeiltasten und Enter) oder nimmt direkt eine **Faxnummer** an; der Name ist dann nicht nötig. „Im Telefonbuch speichern“ erscheint nur bei einer neuen Nummer.
- Der Knopf nennt, was passiert, z. B. „2 Dokumente (3 Seiten) an Labor Beispiel faxen“. Bei einem Fehler bleiben Auswahl und Eingaben erhalten.
- **Telefonbuch:** Stern ★ je Eintrag (und Haken im Bearbeiten-Formular) markiert Favoriten.
- **Faxeingang:** Fährt man mit der Maus über ein Fax, zeigt sich die Vorschau des oberen Seitenteils (öffnet das Fax nicht, es bleibt „neu“).
- Vorschaubilder liegen im Datenordner des Moduls (0700) und werden nach einem Tag gelöscht. Faxdrucker mit fester Nummer belegen den Empfänger weiterhin vor.
- Geprüft mit Tests und im Browser (Chromium) gegen den PHP-Testserver mit erfundenen Daten. **Nicht auf der VM geprüft** (Ghostscript von Ubuntu 26.04 für Seitenzahl, Vorschau und Zusammenfügen, nginx/php-fpm), kein echtes Fax gesendet.

## 0.1.0-beta.6

- **Fehler behoben: Dateien hochladen hing** („Dateien wählen“ bzw. Ziehen auf die Fläche: die Fläche wurde grau, nach langer Zeit kam „Hochladen nicht möglich“). Ursache war der Formular-Upload (`multipart`), der auf dem Server ohne Meldung hängen bleibt (gleiche Falle wie früher beim Logo im Terminzettel). Jetzt geht jede Datei einzeln roh an `/fax/hochladen` (wie Logo und Pad-Software), mit **Fortschrittsbalken** („Datei 2 von 3: … – 45 %“), Zeitgrenze von 60 Sekunden je Datei und klarer Fehlermeldung. Bis 7 MB je Datei (vorher 3 MB).
- Geprüft mit Tests (auch über einen echten HTTP-Server) und im Browser (Chromium) gegen den PHP-Testserver. **Nicht auf der VM geprüft** (nginx und php-fpm des Moduls).

## 0.1.0-beta.5

- Fehler behoben: Bei „Fax senden“ stand der Reiter „Sendefehler“ doppelt (der Zähler enthielt ihn schon, die Seite hängte ihn nochmals an). Test ergänzt.

## 0.1.0-beta.4

- **E-Mail bei Faxeingang** (Einstellungen → „Benachrichtigung bei Faxeingang“, bis zu fünf Adressen): Bei neuen Faxen geht eine kurze E-Mail hinaus, nur mit Anzahl und Seiten, **ohne Absender, Inhalt oder Anhang** (Faxe enthalten Gesundheitsdaten). Mehrere Faxe innerhalb einer Minute ergeben eine E-Mail. Verschickt wird über den Nachrichten-Ausgang der Basis (Verbindung `nachrichten`, braucht Basis 0.22.0-beta.8 und eine E-Mail-Verbindung unter Verwaltung → Verbindungen).
- Geprüft mit Tests. **Nicht geprüft:** echter Versand, VM.

## 0.1.0-beta.3

- **Obere Leiste mit Symbolen** (Fax senden, Faxeingang, Sendeprotokoll, Fehlerberichte, Telefonbuch, Einstellungen) wie in Signatur und Kasse.
- **Faxdrucker einstellbar:** Standard ist nur noch **ein** Drucker „vFax“. Weitere trägt der Admin unter Einstellungen → Faxdrucker ein (Namen beginnen mit `vFax`, höchstens 10). Die Liste liegt in `drucker.json`; die Basis (ab 0.22.0-beta.4) legt die Drucker beim Abgleichen an. **Nach jeder Änderung** Verwaltung → Drucker → „Virtuelle Drucker der Module abgleichen“ (oder das Modul neu installieren bzw. aktualisieren); der Hinweis steht auf der Seite. **Wer die erste Beta schon nutzt, behält vFax1 bis vFax5** (Erkennung am vorhandenen Telefonbuch), bis er die Liste ändert.
- **Feste Faxnummer je Faxdrucker** (mit Bezeichnung): Dokumente von diesem Drucker tragen die Nummer unter „Fax senden“ schon als Empfänger 1 ein (änderbar). Wahlweise **„sofort senden“**: Dokumente gehen ohne Rückfrage an diese Nummer (Zeitgeber jede Minute).
- **Drag and Drop** unter „Fax senden“: PDF, PostScript und Bilder (JPEG, PNG, GIF, BMP, WebP; ein Bild wird eine A4-Seite) auf die Fläche ziehen oder über „Dateien wählen“; sie landen unter „Hochgeladen“ und sind schon angekreuzt. Höchstens 3 MB je Datei. Word- und LibreOffice-Dokumente werden abgelehnt (bitte als PDF speichern oder auf den Faxdrucker drucken). Neues Paket `php-gd`.
- **NAS** (Verbindung „ablage“ der Basis): **Export** jedes neu empfangenen Faxes als PDF in einen einstellbaren Ordner (Name mit Datum und Absender, wahlweise Unterordner Jahr/Monat) und **Lauschordner**: Dateien in einem NAS-Ordner erscheinen unter „Fax senden“ → „NAS-Ordner“ (Abholen etwa jede Minute, danach auf dem NAS gelöscht; nicht lesbare Dateien landen in `lausch-fehler/`).
- **Aufbewahrung unbegrenzt** wählbar (je Eingang, Protokoll/Fehler, gedruckte Dokumente). Ordner entfernter Drucker werden mitgeräumt.
- **Faxkennung:** Einstellungen verweisen auf Telefon → Einstellungen → Rufnummern → Fax; leer gilt der Praxisname.
- Neuer Zeitgeber `kienzle-fax-pflege` (jede Minute): Ergebnisse abholen, „sofort senden“, Lauschordner, Export, Aufräumen – das geschieht jetzt auch ohne geöffnete Seite.
- Geprüft mit Tests (Druckerliste, Umwandlung von JPEG/PNG, Hochladen, Export- und Lauschordner mit nachgebauter Verbindung, unbegrenzt). **Nicht geprüft:** echte VM, ob `ippeveprinter` den Druckernamen (`KIENZLE_DRUCKER`) an das Druckprogramm weitergibt, Ghostscript-Umwandlung von PostScript (hier nicht installiert), echtes NAS.

## 0.1.0-beta.2

- **Braucht das Modul Telefon** (`requires`): Unter Verwaltung → Module lässt sich Fax erst nach Telefon installieren; die Beschreibung nennt die Abhängigkeit. Eine Praxis nur mit Fax richtet in Telefon nur die Faxleitung ein.
- Eigenes Symbol (Faxgerät mit Hörer).
- Nicht auf der VM geprüft.

## 0.1.0-beta.1

- **Neues Modul „Fax“** auf Grundlage von Kienzlefax 3.5.0 (`kienzlefax.php`, Dr. Thomas Kienzle, MIT-Lizenz). Senden und Empfangen über die Telefonanlage des Moduls Telefon (gemeinsamer Austauschordner der Basis).
- **Faxdrucker vFax1 bis vFax5** (virtuelle Drucker der Basis, IPP und Samba): Am PC drucken, das Dokument erscheint unter „Fax senden“. PostScript wird in PDF gewandelt.
- **Fax senden:** Dokumente wählen, bis zu fünf Empfänger (aus dem Telefonbuch oder neu, auf Wunsch gespeichert), Auflösung und Fehlerkorrektur; je Dokument und Empfänger ein Auftrag im Format von Kienzlefax. Laufende Aufträge mit Stand (wartet, wählt, Seite x von y, Versuch) und Abbrechen, alle 5 Sekunden aktualisiert.
- **Sendeprotokoll** und **Fehlerberichte** (mit Grund und Zahl der Versuche, Bericht als PDF, „Erledigt“ übernimmt ins Protokoll); das Original eines fehlgeschlagenen Faxes lässt sich unter „Sendefehler“ erneut senden.
- **Faxeingang:** empfangene Faxe mit Absender (Name aus dem Telefonbuch), Seiten, „neu“-Markierung, Öffnen und Löschen.
- **Telefonbuch** (SQLite) mit Suche.
- **Aufbewahrung** einstellbar (Vorgabe: Eingang und Berichte 90 Tage, gedruckte, nicht gesendete Dokumente 14 Tage). Berichte und empfangene Faxe holt das Modul sofort aus dem Austauschordner in seinen eigenen Datenordner.
- Rechte `senden`, `eingang`, `telefonbuch`; Einstellungen nur für Admins; keine Anmeldung mehr ohne Passwort wie bei der alten Weboberfläche.
- **Noch nicht übernommen** (folgt): Texterkennung (OCR) empfangener Faxe und Scans, Mail-Hinweis bei neuem Fax, Ablage in T2med.
- Geprüft mit Tests (auch ein durchgehender Faxversand mit Asterisk in der Testumgebung, siehe Modul Telefon). **Nicht geprüft:** echte VM, Drucken von einem Windows-PC auf vFax1 bis vFax5, echtes Faxgerät.
