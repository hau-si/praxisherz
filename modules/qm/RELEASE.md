# Release-Notizen QM

## 0.1.0-beta.37

- Reste abgebrochener Importe werden nach einem Tag gelöscht, auch ohne einen neuen Import. Nicht auf der VM geprüft.

## 0.1.0-beta.36

- Nur eine Prüfung im Testlauf angepasst (Suchwörter im Menü); am Programm ändert sich nichts.

## 0.1.0-beta.35

- **Teambesprechung:** Termine einzeln oder wiederkehrend, bei geschlossener Praxis am nächsten Praxistag. Alle mit Zugang schlagen Themen vor. Punkte aus dem Fehlerbuch (ohne Namen), Fragen der Patientenbefragung unter dem Ziel
  und neu gültige Dokumente kommen von selbst dazu. Mehrere schreiben gleichzeitig, „Vorführen“ zeigt ein Thema groß.
- „Abschließen“ erzeugt ein festes Protokoll, legt es allen zum Lesen vor und gibt offene Themen an den nächsten Termin. Zehn Minuten lang lässt es sich wieder öffnen.
- Patientenbefragung sowie Fehler und Beschwerden stehen zusammen unter „Rückmeldungen“. Das Dokumentgerüst „Teambesprechung“ entfällt, vorhandene Dokumente bleiben.
- Das Recht „Dokumente zur Kenntnis vorlegen“ umfasst jetzt auch das Leiten der Teambesprechung. Nicht auf der VM geprüft.

## 0.1.0-beta.34

- Knopfleiste bei schmaleren Bildschirmen (1280 Punkte) in einer Zeile.

## 0.1.0-beta.33

- **Kühlschrank:** Ampel je Kühlschrank, Monatskalender mit niedrigstem und höchstem Wert, bei Abweichungen die Frage „Was wurde unternommen?“ zum Antippen, Monatsnachweis zum
  Drucken und als PDF. Messwerte kommen als CSV-Datei per E-Mail oder durch Hineinziehen. Das ist kein Alarm; den gibt weiter das Messgerät.
- **Fehler und Beschwerden:** Beinahefehler, Fehler oder Beschwerde in einer Minute eintragen, auf Wunsch ohne Namen. Daraus entstehen Maßnahmen und Punkte für die Teambesprechung,
  dazu ein Nachweis ohne Namen. Maßnahmen und Löschen brauchen das neue Recht „Fehlerbuch“ (nicht für MFA vorgewählt).
- „Import“ steht jetzt im Handbuch. Datenbankfassung 4. Nur mit erfundenen Messdateien geprüft.

## 0.1.0-beta.32

- Fehlende Einrichtung mit direktem Link; Bedienung an die anderen Module angeglichen.

## 0.1.0-beta.31

- Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.30

- Nach „Gelesen“ und nach dem Vidieren öffnet sich gleich das nächste Dokument, von oben und mit Bestätigung.

## 0.1.0-beta.29

- Handbuch und Patientenbefragung im gemeinsamen Aufbau, Filter am Handy zum Wischen.

## 0.1.0-beta.28

- Hinweise sprechen von „QM-Dokumenten“; Auskunft.

## 0.1.0-beta.27

- Listen laden Dokumenttexte nur noch bei der Volltextsuche (schneller bei vielen Dokumenten).
- Word-Import: Dateien lassen sich auf die Seite ziehen, daneben abgelegte verlassen sie nicht; Zeitraum der Patientenbefragung mit denselben
  Reitern wie überall. Nur Tests und Chromium.

## 0.1.0-beta.26

- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten). „Neues Dokument“ im Handbuch ist das runde grüne „+“.
- **Einheitlicher Seitenkopf** (Durchsicht aller Module, Auftrag des Nutzers 19.12.2026): Die Knopfleiste sitzt auf derselben Höhe wie in den anderen Modulen, die Startseite heißt „Meine Lesemappe“ statt der Begrüßung, die Suchfelder heißen „Dokument suchen“ (Beispiele im Tooltip). Nur Tests und Vorschau.

## 0.1.0-beta.25

- **„Mein Tag“ im Modul Aufgaben** zeigt je Person die Zahl der Dokumente zum Lesen mit Link in die Lesemappe (Wunsch des Nutzers 17.12.2026).
  Übertragen werden nur Tag der Vorlage, Anmeldename und Zahl (Austauschordner `qm_tasks`), nie Titel.
- Nur Tests, nicht auf der VM.

## 0.1.0-beta.24

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-qm` (vorher `ks-qm`), Datenordner `/var/lib/praxisherz/qm`, Dienste `praxisherz-qm-…`, Programm unter `/opt/praxisherz/qm`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.23

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** „Neues Dokument“ steht als Hauptknopf oben in der Handbuch-Spalte (im gewählten Ordner), nicht mehr als Seite in der Knopfleiste; neben der Sofortsuche kein Knopf „Suchen“ mehr; Reiter der Fassungen (gültig/Entwurf) als `nav.vg-reiter`, Zeitraum der Befragung als `nav.unter-reiter` der Basis; Platzhalter „Dokument suchen, z. B. „desinf““; „Von Ihnen gelesen“ als `p.notice`. Nicht auf der VM.

## 0.1.0-beta.22

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.21

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Löschen zeigt die genaue Frage; „QM“ über dem Dokumenttitel, der Ordner steht als Verweis bei den Schlagwörtern; Leerzustände als `p.leerstand`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.20

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Lesemappe mit runden Knöpfen (Lesen, Prüfen und vidieren, Öffnen) statt großer Textknöpfe;
  Knopf „Meine Lesemappe“ mit Haus-Symbol. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.19

- **Vidieren gibt nur noch die Fassung frei, die Sie vor sich hatten.** Wurde der Entwurf inzwischen geändert, bittet die Seite, die neue Fassung zu lesen.
- **Gleichzeitiges Bearbeiten überschreibt nichts mehr unbemerkt.** Die zweite Person sieht, wer gespeichert hat; ihr Text bleibt im Editor, und sie
  entscheidet selbst. Titel, Ordner, Tags und Text werden zusammen gespeichert oder gar nicht.
- Nur mit Tests geprüft, nicht im Browser und nicht auf der VM.

## 0.1.0-beta.18

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüweg an die heutige Seitenleiste angepasst (Einrichtung → Module). Keine Änderung am Programm.

## 0.1.0-beta.17

- **Handbuch als ein Baum** (Wunsch und Wahl des Nutzers: Entwurf B): Die Dokumente stehen direkt in ihren Ordnern, Ordner klappen auf und zu (der Browser merkt
  sich das). Die mittlere Liste entfällt, die Vorschau rechts ist größer. Suche, Zustände und Tags filtern den Baum; Ordner ohne Treffer verschwinden dabei.
- **Verschieben per Ziehen:** Dokumente und ganze Ordner lassen sich in einen anderen Ordner oder ganz nach oben ziehen. Das Ziel leuchtet auf, zugeklappte Ordner
  öffnen sich nach kurzem Darüberhalten. Danach erscheint eine Meldung mit „Rückgängig“.
- **„Verschieben nach …“ ohne Ziehen** (Handy, Tablet, Tastatur): Knopf in der Vorschau eines Dokuments und im Menü „…“ eines Ordners, mit Ordnersuche.
- **Kleines „+“ an jedem Ordner in jeder Tiefe:** Neues Dokument, neuer Unterordner oder Dateien importieren – jeweils gleich in diesem Ordner. Das Menü „…“
  daneben ersetzt „Ordner verwalten“ (umbenennen, verschieben, nur diesen Ordner zeigen, löschen).
- Technik: `Dokumente::bewegen` (alles oder nichts, liefert den Rückweg), `POST /qm/verschieben` (JSON, Recht „schreiben“). Beim Verschieben eines Ordners
  gelten jetzt dieselben Regeln wie beim Anlegen (höchstens sieben Ebenen, kein gleicher Name am Ziel). Der Verlauf eines Dokuments nennt das neue Ziel.
- Geprüft mit Tests und in Chromium (lokale Vorschau, auch 390 px breit). Nicht auf der VM, Ziehen nicht mit Firefox oder Safari, „Verschieben nach …“ nicht
  auf einem echten Handy geprüft.

## 0.1.0-beta.16

- **Neuer Reiter „Patientenbefragung“** (Wunsch des Nutzers; gewählt: Quartalsbericht mit Maßnahmen, dazu Ziele je Frage mit Ampel): zeigt das Ergebnis der
  anonymen Praxisbewertung aus dem Modul Fragebogen – je Frage Durchschnitt, Balken mit Zielstrich und Ampel (Ziel erreicht, knapp darunter, unter Ziel),
  darunter die Tabelle nach Quartalen. Zeitraum 30 Tage, 90 Tage, 12 Monate oder alles.
- **Ziele** je Frage (1,0 bis 4,0). Die Ampel erscheint erst ab 5 Antworten. Liegt eine Frage in den letzten 90 Tagen unter dem Ziel, steht das in „Mein Überblick“.
- **Maßnahmen:** was beschlossen wurde, wann, wer zuständig ist, wann die Wirkung geprüft wird, Stand (offen, erledigt) und Ergebnis. Eine fällige Prüfung
  erscheint ebenfalls in „Mein Überblick“.
- **„Als Nachweis drucken“:** Ergebnis, Ziele, Quartale und Maßnahmen auf einer Seite mit Unterschriftszeile.
- Neues Recht „Patientenbefragung auswerten, Ziele und Maßnahmen pflegen“ (`befragung`); bitte unter Praxis → Benutzer und Gruppen vergeben.
- Das QM liest nur Summen aus dem Austauschordner `fragebogen_qm` (braucht Fragebogen ab 0.1.0-beta.18). Einzelne Bewertungen und die Anmerkungen der
  Patienten bleiben im Fragebogen; Fragen und Aushang werden weiter dort gepflegt. Datenbank Fassung 2.
- Nur mit Tests und im Browser der lokalen Vorschau geprüft (auch 390 px), **nicht auf der VM**; der Austauschordner entsteht erst nach dem Update der Module.

## 0.1.0-beta.15

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Hinweise, „Team heute“); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.14

- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.13

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.12

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.11

- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.10

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM.
- **Rückfragen an Ort und Stelle** statt Browser-Fenster (z. B. vor dem Löschen oder erneuten Senden): Frage mit ✓ und ✕ direkt am Knopf; Fehlermeldungen erscheinen auf der Seite.
- Seitenkopf wie in den anderen Modulen (Knöpfe mit Symbol); die Adresse eines Links wird im Editor in einem Feld neben dem Knopf eingegeben.

## 0.1.0-beta.9

- **Import aus Confluence (Atlassian):** Unter „Import“ lässt sich der HTML-Export eines Confluence-Bereichs als ZIP übernehmen („Bereich exportieren → HTML“). Jede Seite wird ein Entwurf, Seiten mit Unterseiten werden Ordner, die Startseite des Bereichs liegt oben. Übernommen werden Überschriften, Listen, Tabellen, Info-Kästen (als Zitat), Aufgabenlisten (als Checkliste), Bilder und Links zwischen den Seiten (zeigen auf die neuen Dokumente); Inhaltsverzeichnisse, Smileys und Personenverweise entfallen, angehängte Dateien werden nur gezählt. Erneut übernommene Seiten werden übersprungen (`quelle = confluence:<Seiten-ID>`).
- **Große ZIP-Dateien:** Der Browser sendet ein ZIP in Teilen von 7 MB (`POST /qm/import/teil`, bis 500 MB), danach übernimmt `POST /qm/import/schritt` die Einträge in Schritten von etwa 15 Sekunden. Abgebrochene Übertragungen löscht das Modul nach einem Tag. Gilt auch für ZIPs mit Word-Dateien.
- **Neues Gerüst „Teambesprechung“** (Wunsch des Nutzers): Kopfdaten, offene Punkte, Tagesordnung, Beschlüsse, Aufgabentabelle, nächster Termin.
- Mit Tests (nachgebauter Confluence-Export) und in der lokalen Vorschau mit Chromium geprüft; **nicht mit einem echten Confluence-Export**, nicht auf der VM.

## 0.1.0-beta.8

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.7

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.

## 0.1.0-beta.6

- **Kachel „QM gelesen“ für „Team heute“ auf der Startseite von Praxisherz** (Wunsch des Nutzers, mit Namen): Mit dem Recht „vorlegen“ liefert das Modul je gültigem Dokument, wer es noch nicht gelesen hat, mit Frist; überfällige Fristen rot (`GET /qm/hinweise?team=1`, Basis 0.22.0-beta.75).
- Mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.5

- Die Hinweise an Praxisherz tragen jetzt eine Zahl (`zahl`): Sie erscheint als Zähler neben „QM“ in der Seitenleiste und im Titel des Browser-Tabs (Basis 0.22.0-beta.73).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.4

- **Meldung an die Startseite von Praxisherz** (Wunsch des Nutzers: Überblick für die MFA): `GET /qm/hinweise` liefert der Karte „Mein Überblick“, wie viele Dokumente die angemeldete Person lesen muss (überfällige Fristen rot), mit dem Recht „vidieren“ die zu vidierenden und mit „vidieren“ oder „schreiben“ die zur Wiedervorlage fälligen. Nur Zahlen, keine Dokumenttitel. Braucht Basis 0.22.0-beta.70 (`[web] hinweise = true`).
- Mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.3

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.2

- Sichtbarer Name jetzt „QM“ (Wunsch des Nutzers): Seitenleiste, Modulverwaltung, Seitentitel und Kopfzeile der Seiten. Webpfad `/qm` und Rechte bleiben gleich. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.1

Erste Fassung des Moduls `qm` (Webpfad `/qm`), Entwurf „Lesemappe zuerst + Handbuch + Dokumentseite“ (Vorschläge B, A und C vom 28.11.2026).

- **Meine Lesemappe (Startseite):** Zähler „Für mich zu lesen“, „Von mir zu vidieren“, „Prüfung fällig“, Suche mit Tags; Listen der vorgelegten Dokumente (mit Frist, überfällig rot), zu vidierender Entwürfe, fälliger Prüfungen und eigener Entwürfe; zuletzt freigegebene Dokumente.
- **Handbuch:** Ordnerbaum (Vorgabe: acht eigene Kapitel, frei änderbar, Unterordner), Tags, Suche nach **Namensschnipseln** im Titel und in den Tags (sofort beim Tippen) und auf Wunsch im Text der Dokumente, Filter Entwurf/Zur Prüfung/Freigegeben/Prüfung fällig/Archiv, Vorschau rechts mit Freigabe und Lesestand. „Alle Dokumente dieser Auswahl vorlegen“ (z. B. Tag „Einarbeitung“ an eine neue MFA).
- **Dokument:** Freigabeweg als Schritte (Entwurf → zur Prüfung → vidiert → vorgelegt → gelesen → Wiedervorlage). **Vidieren** mit Kürzel (aus dem Namen vorgeschlagen, z. B. „EB“); Änderungen nach der Freigabe entstehen als neuer Entwurf, die gültige Fassung bleibt gültig, bis der Entwurf vidiert ist. Zurückweisen mit Grund, Entwurf verwerfen, „Geprüft, bleibt unverändert gültig“ (Wiedervorlage nach 6/12/24/36 Monaten), Archivieren. Versionen und Verlauf bleiben erhalten.
- **Vorlegen und Lesebestätigung:** an Gruppen (z. B. „MFA“) oder einzelne Personen mit Frist; die MFA bestätigt „gelesen und verstanden“. Bei einer neuen Fassung sind die Änderungen gegenüber der Vorversion markiert, und auf Wunsch wird sie allen erneut vorgelegt. Lesestand je Person (gelesen, offen, überfällig).
- **Editor:** Absatz, Überschriften, fett, kursiv, unterstrichen, durchgestrichen, Listen, Checklisten, Tabellen (Zeile/Spalte einfügen), Links, Bilder (Knopf, Einfügen mit Strg+V oder Hineinziehen; PNG, JPEG, GIF, WebP bis 5 MB, roh per `fetch` hochgeladen). Der Server reinigt jedes HTML (feste Liste von Elementen, keine Skripte, keine Stile, keine fremden Bilder).
- **Import (QEP der KBV und andere Word-Dateien):** einzelne .docx, ein ZIP (bis 7,5 MB) oder ein ganzer entpackter Ordner (Dateien einzeln übertragen); Unterordner werden QM-Ordner, Dateien werden Entwürfe mit Tag (Vorgabe „QEP“). Übernommen werden Überschriften, Absätze, fett/kursiv/unterstrichen, Listen (auch über Formatvorlagen), Tabellen, Links und Bilder; Titel aus dem QEP-Kopf „PRAXISINTERNES QM-Dokument: …“, der ersten Überschrift oder dem Dateinamen. Kopf-/Fußzeilen und EMF-Grafiken entfallen (Hinweis). Gleiche Datei wird nicht zweimal übernommen. Die Muster selbst liegen nicht bei (Rechte der KBV); die Importseite verweist auf QEP und den Musterhygieneplan der KVen.
- **Gerüste:** neun eigene, frei verwendbare Gliederungen (Verfahrensanweisung, Checkliste, Verantwortlichkeiten, Notfallplan, Hygieneplan, Medizinprodukt, Einarbeitung, Rückmeldungen/Beschwerden, Datenschutz am Empfang).
- **Drucken / PDF:** Druckansicht mit Kopf (Praxis, Ordner, Version, Freigabe, nächste Prüfung) und Fußzeile.
- Rechte: `lesen`, `schreiben`, `vidieren`, `vorlegen`. Benötigt Basis 0.22.0-beta.46 (Personenliste, `core_api = "2"`).
- Sicherheit: CSRF (Formulare und Kopfzeile) plus Prüfung von `Sec-Fetch-Site`, Fehlermeldungen in Adressen nur mit Unterschrift der Sitzung, CSP ohne Inline-Skripte/-Stile, Bilder nur über die eigene Adresse mit Prüfsumme als Namen (0600), Word-Dateien ohne DOCTYPE/Entitäten und mit Größengrenzen. Keine Patientendaten vorgesehen; der Verlauf enthält nur Namen der Mitarbeitenden und Aktionen.
- Geprüft mit Tests (Logik, HTML-Reinigung, Word-Import mit erfundenen Dateien, alle Seiten) und im Browser (Chromium, lokale Vorschau mit erfundenen Daten: Editor, Tabelle, Bild, Speichern, Vidieren, Vorlegen an MFA, Lesebestätigung). Der Import wurde nur mit selbst erzeugten Word-Dateien (python-docx, LibreOffice) geprüft, **nicht mit echten QEP-Musterdokumenten** und nicht mit Microsoft Word. **Nicht auf der VM geprüft.**
