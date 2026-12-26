# Release-Notizen Personal (Modul `personal`)

## 0.1.0-beta.80

- **In der Akte steht, wofür jemand zuständig ist** („Zuständig für Impfmanagement, DMP“). Admins kommen von dort zum Ändern. Braucht die Basis ab 0.22.0-beta.502 und ein verknüpftes Konto. Nicht auf der VM geprüft.

## 0.1.0-beta.79

- Einstellungen werden nur noch bei einer Änderung geschrieben. An der Bedienung ändert sich nichts. Nicht auf der VM geprüft.

## 0.1.0-beta.78

- **Wichtig, Lehrpraxis löscht jetzt von selbst:** Angaben und Dokumente verschwinden zehn Jahre nach dem Ende des Praktikums endgültig (eine spätere Rechnung verlängert). Anmeldungen ohne Zusage: sechs Monate nach Absage oder Wunschzeitraum, ohne Zeitraum ein
  Jahr nach dem Eingang. **Der erste tägliche Lauf nach dem Update löscht alles, was schon abgelaufen ist.** Sehen Sie das Archiv der Lehrpraxis vorher durch. Das Löschdatum steht an der Person. Ein Ende, das mehr als zehn Jahre zurückliegt, lässt sich nicht mehr eintragen.
- **Qualifikationen für Hausbesuche:** In der Akte unter „Stammdaten“ tragen Sie NäPa, VERAH und Telemedizin ein, bei Ärztinnen und Ärzten Geriatrie und Palliativmedizin. **Mit diesem Modul gelten nur noch die Angaben aus der Akte**, nicht mehr die am Benutzer; auch Ärzte brauchen dafür
  eine Akte mit „Konto in Praxisherz“. Die Person sieht ihre Angaben nur lesend.
- **Einspringen (ab Werk aus):** Kolleginnen und Kollegen mit einem Klick per SMS oder E-Mail fragen (Einstellungen → Dienstplan). Die Nachricht nennt nur Tag, Uhrzeit und Arbeitsplatz. Eingetragen wird erst, wenn Sie den Namen antippen; danach bekommen alle Gefragten Bescheid.
  Klären Sie vorher mit dem Team, ob Sie privat fragen dürfen (nicht rechtlich geprüft). Braucht das Modul Fragebogen.
- Der Praxiskalender der Basis bekommt offene Anträge und Tage unter der Mindestbesetzung, ohne Gründe.
- Datenbank Fassung 27. Nicht mit echtem SMS- und E-Mail-Versand und nicht auf der VM geprüft.

## 0.1.0-beta.77

- Das Modul Kalender erfährt, an welchen Tagen die Mindestbesetzung unterschritten ist und wer wann fehlt: nur Anmeldename und Tag, ganz, vormittags oder nachmittags, nie der Grund. Es zählen nur genehmigte Abwesenheiten.
- Einstellungen → Dienstplan → Mindestbesetzung nennt die Folge im Kalender.
- Nicht auf einem echten Server geprüft.

## 0.1.0-beta.76

- **Lehrpraxis duzt:** Eingangsbestätigung und Zusage sind jetzt in Du-Form. Die Fassungen mit „Sie“ gibt es weiter in der Auswahl der Vorlagen. Haben Sie die Texte selbst geändert, bleiben sie, wie sie sind.

## 0.1.0-beta.75

- **Verbandbuch:** Jede Person mit Zugang trägt einen Unfall im Team ein, für sich oder andere, auch am Handy. Daneben stehen die nächsten Schritte, die Ihre Praxis je Unfallart festlegt (Einstellungen → Verbandbuch).
  Jede Person sieht nur ihre eigenen Einträge, alle nur mit dem neuen Recht „Verbandbuch“ (nicht vorgewählt). Nach dem Speichern sind nur Nachträge möglich. Druck je Eintrag, nach fünf vollen Jahren löscht Praxisherz von selbst.
- Meldet dem QM für die Teambesprechung, wer an welchem Tag abwesend ist (nur Anmeldenamen, nie der Grund).
- Nicht rechtlich geprüft; die mitgelieferten Schritte bitte mit Betriebsarzt oder Berufsgenossenschaft abstimmen. Nicht auf der VM geprüft.

## 0.1.0-beta.74

- Initialen ohne Titel („Dr. med.“ zählt nicht mit); kein doppelter Punkt mehr in den Hinweisen zu Mindestbesetzung und Schließtagen.

## 0.1.0-beta.73

- **Ausstempeln vergessen?** Beim nächsten Anmelden schlägt Praxisherz die Zeit aus dem Dienstplan vor: „16:00 stimmt“ oder „Andere Zeit“. Protokoll, Freigabe und Monatsabschluss gelten unverändert.

## 0.1.0-beta.72

- Der Dienstplan zeigt Sonderöffnungen (grün, mit Uhrzeit) und stundenweise Schließungen (gelb). Ein Samstag mit Sonderöffnung erscheint von selbst.

## 0.1.0-beta.71

- Einstellungen nach Thema geordnet (Zeiterfassung, Stundenkonto, Urlaub, Mindestbesetzung, Dienstplan, Arbeitsplätze und Lücken …), alle Löschfristen unter „Aufbewahrung“;
  fehlende Einrichtung mit direktem Link. Keine Einstellung ist weggefallen.

## 0.1.0-beta.70

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.69

- Stellen und Lehrpraxis: Texte frei wählbar, eigene Seite „Homepage“ unter Team, Weiterbildung und Ärzte als Stellen, Zahl der bisherigen
  Famulaturen und persönliche Ziele in der Anmeldung. Verdächtige Bewerbungen (zum Beispiel mit Links) werden markiert.
- Schneller: Urlaubsplan mit den Konten des Teams, Zeiten und Stundenkonto lesen Zeiträume auf einmal. Löschfristen und Texte nicht rechtlich
  geprüft.

## 0.1.0-beta.68

- Kennung „pe-heute“ behebt Skriptfehler auf Start- und Zeitenseite; Druckseiten zu Fortbildungen am Handy rollbar.

## 0.1.0-beta.67

- Dienstplan ruhiger: Auf den Karten stehen nur noch Schicht und Arbeitsplatz, die genaue Zeit erscheint beim Darüberfahren, in der Tageskarte und
  in der Tagesansicht.
- Dienstplan: Lange Namen brechen um und liegen nicht mehr über den Diensten, Wochen mit Samstag passen bei 1024 px ganz ins Bild, der heutige Tag
  wird nicht mehr verzerrt, am Handy brechen Filter und Knöpfe um.
- „Nach Arbeitsplätzen“ zeigt bei einem Wechsel am Tag die Uhrzeit des Abschnitts statt eines zufällig passenden Schichtnamens.

## 0.1.0-beta.66

- Die Überschrift nennt die geöffnete Ansicht. Dienstplan, Urlaubsplan, Lehrpraxis und Zeiten haben denselben Kopf zum Blättern. Bewerbungen passen
  auch in schmale Fenster, der Name öffnet die Bewerbung. Der Reiter „Gehalt und Kosten“ heißt kurz „Gehalt“.

## 0.1.0-beta.65

- Meldet dem Telefon, wer an welchem Tag fehlt (nur Anmeldename, nie der Grund).

## 0.1.0-beta.64

- Der Hinweis auf fällige Fristen nennt auf der Startseite nur noch die Zahl, keine Namen; „Urlaubsanträge offen“ statt „Anträge offen“; Auskunft.
- Der Dienstplan ist einfacher geworden. Tippen Sie einen Tag an: Rechts daneben (am Handy unten) wählen Sie Schicht, Arbeitsplatz oder „Krank“ mit
  einem Klick. Dienste lassen sich auf einen anderen Tag oder eine andere Person ziehen, mit der Maus oder mit dem Finger (gedrückt halten). An der
  Tastatur wählen Sie das Ziel mit Alt + Pfeil und bestätigen mit Enter. Ist das Feld belegt, fragt der Plan, ob Sie tauschen oder dazulegen
  möchten. Vor zu kurzer Ruhezeit oder zu vielen Stunden warnt er, bevor etwas gilt. Einzelne Änderungen nehmen Sie mit „Rückgängig“ zurück; was
  andere inzwischen geändert haben, bleibt dabei stehen.
- Über dem Plan stehen die Lücken der Woche. Ein Klick zeigt, wer einspringen kann und warum, zum Beispiel „frei, noch 6 Std.“; ein weiterer Klick
  teilt ein. Fehlt durch den zusätzlichen Dienst eine vorgeschriebene Pause, trägt der Vorschlag sie gleich mit ein. Fällt jemand aus, geben Sie nur
  an, bis wann. Danach stehen alle frei gewordenen Dienste untereinander. Ist niemand frei, schlägt der Plan vor, wessen Dienst Sie verlängern oder
  wen Sie umsetzen können. Kolleginnen und Kollegen sehen weiterhin nur „abwesend“. Praxisherz schreibt niemanden an.
- Sind beim Veröffentlichen noch Lücken offen, fragt der Plan nach. Arbeitsplätze, die nicht jeden Tag besetzt sein müssen, wählen Sie unter
  Einstellungen → Dienstplan ab.
- Nur mit Tests und in Chromium geprüft, nicht auf der VM und nicht auf einem echten Handy.

## 0.1.0-beta.63

- Hinweise auf fehlenden E-Mail-Versand und fehlende Feiertage führen direkt zur passenden Einstellung.
- Dienstplan: Vorwoche und Musterwoche lassen Schließtage frei; vor dem Genehmigen eines Urlaubs stehen die wegfallenden Dienste in der Karte,
  danach „Rückgängig“ (auch Tauschangebote kommen zurück). Praxisurlaub aus den Öffnungszeiten meldet weggefallene Dienste und bringt sie zurück,
  wenn die Schließung entfällt. Tageskarte mit Schichten zum Anklicken und „Abwesend eintragen“, „Woche füllen“ zusammengefasst, Bereiche direkt aus
  Einrichtung → Arbeitsplätze. Ablehnen und Genehmigen getrennt, Enter genehmigt nie. Start mit nächstem Dienst und Resturlaub, Übersicht für die
  Leitung ohne eigene Akte, Fristen nach Dringlichkeit, Gehaltstabelle passt in schmalere Fenster, Zeiten im Team neu geordnet, Kontakt im
  Aktenkopf, Handy-Ansicht. Nur Tests und Chromium, nicht auf der VM.

## 0.1.0-beta.62

- **Dienste im Praxiskalender der Basis** (ab Basis beta.391): Das Modul meldet die Dienste veröffentlichter Wochen (Name, Zeit, Arbeitsplatz,
  Berufsgruppe) und die Mindestbesetzung an den Kalender; Entwürfe nie. Nur Tests.

## 0.1.0-beta.61

- **Praxiskalender der Basis:** Die Meldung an den Kalender enthält jetzt auch die Liste aller aktiven Personen (Name und Anmeldename), damit
  der Monat dort je Person eine Zeile zeigt – auch für Personen ohne Abwesenheit. Nur Tests.

## 0.1.0-beta.60

- **Urlaube und Lehrpraxis im Praxiskalender der Basis** (ab Basis beta.389): Das Modul meldet genehmigte Abwesenheiten (Name, Zeitraum, „Urlaub“
  oder „abwesend“ – nie krank, Mutterschutz oder ein Grund; ohne Praxisurlaub) und geplante Zeiten der Lehrpraxis an den Kalender unter
  Praxis → Öffnungszeiten. Neue Verbindung `arbeitsplatz` (nur der Ordner für diese Datei). Nur Tests, nicht auf der VM.

## 0.1.0-beta.59

- **Fehlerbehebung Unterschrift am Pad:** Bestand die zufällige Kennung eines Auftrags nur aus Ziffern (etwa einer von 2000), ging der Auftrag
  verloren – die Seite zeigte „wartet“ nicht, und das unterschriebene PDF wäre nicht in die Akte gekommen. Aufgefallen durch einen gescheiterten
  Prüflauf auf GitHub. Mit Test.

## 0.1.0-beta.58

- **Wir vertreten andere Praxen:** Tage aus dem Paket `zeiten` der Basis (`vertreten`, ab Basis beta.374) stehen in `praxistage` (Art `vertreten`,
  Name = Praxen) und erscheinen im Urlaubsplan (blaues „V“, Tageskopf unterstrichen, Titel mit den Praxen) und im Dienstplan (Feld ohne Dienst = „V“).
  Kein Einfluss auf Soll, Urlaubstage oder Schließtage. Wunsch des Nutzers 17.12.2026 (Entwurf C).
- Nur Tests, nicht auf der VM.

## 0.1.0-beta.57

- **Urlaub von der Startseite aus öffnen (Wunsch des Nutzers 14.12.2026):** Ein Urlaub unter „Mein Überblick“ der Startseite (genehmigt,
  abgelehnt, Praxisurlaub eingetragen) führt jetzt direkt zu „Mein Jahr“ im Urlaub; die Tage dieses Eintrags sind dort hervorgehoben
  (`/personal/urlaub?ansicht=jahr&a=<id>`). Darüber steht der Eintrag mit seinem Stand und dem Knopf „Im Urlaubsplan des Teams“ (Monat des Urlaubs).
  In der Liste der eigenen Einträge zeigt ein Kalender-Knopf je Eintrag dieselbe Ansicht. Fremde Einträge werden nicht hervorgehoben.
  Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.56

- **Anschrift in der Lehrpraxis (Wunsch des Nutzers 14.12.2026):** Neues Feld „Anschrift“ je Person (Datenbank 23, Spalte `lehr_personen.adresse`),
  im Formular, in der Anzeige und aus der Anmeldung über den Fragebogen (`adresse`). Nicht auf der VM geprüft.

## 0.1.0-beta.55

- **Stellen und Bewerbungen (Auftrag des Nutzers 13.12.2026, Wahl: Entwurf C als Übersicht, Entwurf B für die einzelne Bewerbung):** Neuer Reiter
  Team → Bewerbungen mit dem neuen Recht „Stellen ausschreiben und Bewerbungen bearbeiten“ (nicht für MFA vorgewählt). Oben die offenen Stellen als
  Kacheln, darunter alle laufenden Bewerbungen mit Fortschritt (Eingang, Gespräch, Probearbeiten, Angebot, Eingestellt) und dem nächsten Schritt.
  Stellen lassen sich aus vier Vorlagen anlegen (MFA, Weiterbildung, Ausbildung, Reinigung; eigene Texte, ohne Gewähr) und mit einem Haken auf die
  Homepage stellen (Modul Homepage ab 0.1.0-beta.44). Der Knopf „Text kopieren“ liefert den Text für die Jobbörse der Arbeitsagentur, Indeed und andere.
- Je Bewerbung: Kontakt, Unterlagen als PDF (hochladen oder von der Homepage), nächster Schritt mit Termin und E-Mail aus einer Vorlage
  (Platzhalter für Name, Stelle, Termin, Praxis; die Vorlagen sind unter „E-Mail-Vorlagen für Bewerbungen“ änderbar), Notiz mit Sternen, Verlauf.
  „Einstellen“ legt die Personalakte mit Name, Kontakt, Art und Eintritt an und nimmt die Unterlagen mit. Bewerbungen von der Homepage bekommen
  automatisch eine Eingangsbestätigung per E-Mail (abschaltbar). Abgesagte Bewerbungen werden nach sechs Monaten von selbst gelöscht.
- Zähler am Reiter Team und Hinweis „neue Bewerbungen“. Austauschordner `homepage_personal` (Format in `docs/MODUL-SCHNITTSTELLE.md`);
  der Dienst „Erinnerung“ darf ihn beschreiben. Datenbank 22.
- Nicht rechtlich geprüft (Löschfrist, Texte der Vorlagen), nicht mit echtem E-Mail-Versand, nicht auf der VM.

## 0.1.0-beta.54

- **Schweigepflicht und Datenschutz am Pad (Auftrag des Nutzers 13.12.2026):** Knopf „Schweigepflicht und Datenschutz am Pad unterschreiben“
  in der Personalakte (Reiter Dokumente) und bei der Person in der Lehrpraxis (Recht „Akten pflegen“, braucht das Modul Signatur ab 0.1.0-beta.88).
  Der Knopf öffnet die Signatur mit der Vorlage „Team und Praktikum“ und schickt sie ans Pad. Das unterschriebene PDF kommt von selbst zurück:
  in die Personalakte unter „Erklärungen (Schweigepflicht, Datenschutz)“ bzw. zur Person in der Lehrpraxis unter „Datenschutzerklärung“ –
  nie nach T2med. Wohin ein PDF gehört, merkt sich nur Personal (`Unterschrift`, Einstellung `sig_auftraege`, höchstens 14 Tage);
  unbekannte Rückmeldungen werden verworfen. Austauschordner `personal_signatur` (Format in `docs/MODUL-SCHNITTSTELLE.md`).
- **Praktikanten im Urlaubsplan zuschaltbar (Auftrag des Nutzers):** Unter Urlaub → Urlaubsplan (Woche, Monat) mit dem Link
  „Praktikanten der Lehrpraxis zeigen“ eine eigene Zeile je Person mit bestätigten Zeiträumen. Vorgabe aus, die Wahl merkt der Browser
  (Cookie `pe_prakt`). Nur mit dem Recht „Akten pflegen“. Praktikanten zählen nicht zur Besetzung, stehen nicht im Dienstplan und stempeln nicht.
- **Hintergrunddienst:** Der stündliche Dienst darf jetzt in seine Austauschordner schreiben (vorher nur die Webseite; freie Wochen und
  Abwesenheiten wurden deshalb nur beim Öffnen einer Seite gemeldet).
- Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem Pad.

## 0.1.0-beta.53

- **Lehrpraxis: Anmeldung über den Fragebogen (Auftrag des Nutzers 13.12.2026):** Mit dem Modul Fragebogen (ab 0.1.0-beta.67) wählen
  Bewerberinnen und Bewerber ihre Wunschwochen selbst.
  - Personal meldet dem Fragebogen nur die freien Wochen (Montage, so weit im Voraus wie unter Lehrpraxis eingestellt) – nie Namen oder
    belegte Zeiten.
  - Ausgefüllte Anmeldungen erscheinen unter Team → Lehrpraxis als Person mit Zeiträumen im Stand „Anfrage“ (aufeinanderfolgende Wochen
    zusammengefasst). Die Praxis bestätigt oder sagt ab; erst danach gilt der Zeitraum. Wünsche, die inzwischen belegt sind, stehen in
    der Notiz.
  - Zähler am Knopf „Team“ und am Reiter „Lehrpraxis“, Hinweis „Anfrage für die Lehrpraxis“ in „Mein Überblick“, Knopf „Fragebogen schicken“.
  - Austauschordner `fragebogen_personal` (Format in `docs/MODUL-SCHNITTSTELLE.md`). Kein Schemawechsel.
  - Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem Briefkasten.

## 0.1.0-beta.52

- **Lehrpraxis: Blockpraktikum, Famulatur und PJ (Aufträge des Nutzers 13.12.2026, Wahl: Entwurf B):** Neuer Reiter Team → Lehrpraxis (Recht „Akten pflegen“).
  - **Getrennt vom Alltag:** Praktikantinnen und Praktikanten haben keine Personalakte. Sie stehen nicht in Team, Dienstplan, Urlaubsplan oder
    Zeiterfassung und stempeln nicht.
  - **Kalender:** zwölf Monate ab heute (blättern in Jahresschritten) mit Praxisurlaub aus Praxis → Öffnungszeiten, Feiertagen, belegten
    Zeiträumen je Art, Anfragen und gesperrten Zeiten; rechts Anfragen und Personen.
  - **Zeiträume:** mehrere je Person (z. B. 2 × 1 Woche, auch getrennt), Stand Anfrage, geplant, geleistet, abgesagt. Höchstzahl gleichzeitig
    einstellbar (Vorgabe 1); belegte und gesperrte Zeiten und Zeiträume ganz im Praxisurlaub werden abgelehnt, einzelne Schließtage nur gemeldet.
  - **Sperren:** eigene gesperrte Zeiträume mit Grund.
  - **Zusage mit Praxisinfos:** Antwortschreiben aus einer Vorlage der Praxis (Platzhalter für Name, Art, Zeitraum, Praxis), vor dem Senden
    änderbar, Versand über die E-Mail-Verbindung der Basis; verschickt wird vermerkt.
  - **Dokumente:** PDF je Person ablegen (eingescannter Bewertungsbogen, Rechnung, unterschriebene Erklärung zu Datenschutz und Schweigepflicht,
    Bescheinigung).
  - **Archiv:** wer seine Zeit geleistet hat, steht von selbst im Archiv mit Name, Telefon, E-Mail, geleistetem Zeitraum und Universität; mit Suche.
  - **Noch nicht gebaut:** Fragebogen an Bewerber mit Wahl eines freien Zeitraums (die Liste der freien Wochen gibt es schon:
    `Lehrpraxis::freieWochen`, „buchbar im Voraus“ einstellbar, Vorgabe 12 Monate), Unterschrift der Datenschutzerklärung am Pad über das Modul
    Signatur, Extraspalte im Urlaubsplan. Der mitgelieferte Text der Zusage ist ein Beispiel und muss an die Praxis angepasst werden.
  Datenbank 21. Mit Tests und in der Vorschau (Chromium) geprüft; nicht auf der VM, nicht mit echtem E-Mail-Versand.

## 0.1.0-beta.51

- **Zeiterfassung: Rohbuchungen und Protokoll vollständig (Auftrag des Nutzers 13.12.2026):**
  - **Jeder Stempel als Rohbuchung:** Kommen, Gehen, Pause beginnen und Pause beenden stehen sekundengenau in der neuen Tabelle `zeit_roh`
    (DB 20). Bisher gab es für Pausen keinen Rohwert. Vorhandene Stempel und Pausen werden einmal übernommen und sind als „übernommen“ gekennzeichnet
    (ältere Pausen nur auf die Minute). Korrekturen ändern die Rohbuchungen nie.
  - **Prüfsummenkette:** Rohbuchungen und das Änderungsprotokoll sind je Zeile mit der Zeile davor verkettet (SHA-256, `src/Kette.php`). Wird eine
    Zeile nachträglich geändert oder gelöscht, zeigt Team → Zeiten → „Protokoll und Rohbuchungen“ das an; der tägliche Dienst schreibt den aktuellen
    Prüfwert ins Systemprotokoll. Das erkennt Änderungen an der Datenbank vorbei am Programm; es schützt nicht gegen jemanden mit root-Zugang zum
    Server, der auch die Kette neu rechnet.
  - **Export:** „Rohbuchungen als Tabelle“ und „Protokoll als Tabelle“ je Monat (CSV; `GET /personal/zeiten-roh.csv`, `/personal/zeiten-protokoll.csv`,
    mit Recht „Zeiten“ alle, sonst nur die eigenen).
  - **Gesamtansicht:** Karte „Protokoll und Rohbuchungen“ unter Team → Zeiten zeigt alle Änderungen eines Monats über alle Personen.
  - **Protokoll bleibt beim Löschen der Akte:** Änderungsprotokoll und Rohbuchungen einer gelöschten Akte bleiben mit Name und Personalnummer
    erhalten, bis die eingestellte Aufbewahrungsfrist abläuft (Einstellung „Zeiten aufbewahren“; bei „nie löschen“ bleiben sie dauerhaft).
  Nicht rechtlich geprüft, nicht auf der VM; die Karte nur mit Tests geprüft.

## 0.1.0-beta.50

- **Abwesenheiten für die Vertretung beim Vidieren (Auftrag des Nutzers 13.12.2026):** Ist das Modul Dokumente installiert, schreibt Personal in den gemeinsamen Austauschordner `dokumente_personal` die Datei `abwesend.json`: je Tag von heute bis in drei Wochen die Anmeldenamen der Personen mit genehmigter ganztägiger Abwesenheit. **Nie** die Art (Urlaub, krank …), kein Name, kein Grund. Geschrieben wird nach Eintragen, Genehmigen und Streichen sowie einmal am Tag (`Urlaub::abwesendMelden`). Halbe Tage und offene Anträge zählen nicht. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.49

- **Übergangscode entfernt (Auftrag des Nutzers 12.12.2026):** Der Dienstplan kennt nur noch die Form „Minute:Platz“ für Arbeitsplatzwechsel (Felder `w1um/w1platz` …). Die frühere Form „1,2“ je Block und die Felder `platz2/platz3` gibt es nicht mehr; vorhandene Dienste, Schichten und Musterwochen in der alten Form stellt die Datenbank-Migration (DB 19) einmal um. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.48

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-personal` (vorher `ks-personal`), Datenordner `/var/lib/praxisherz/personal`, Dienste `praxisherz-personal-…`, Programm unter `/opt/praxisherz/personal`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.47

Sieben weitere Verbesserungen, dazu Arbeitszeugnis mit Klickvorlagen und Einarbeitungsplan (Onboarding); Auftrag des Nutzers vom 12.12.2026
(„alle sieben bauen, auch ein Führungszeugnis-Vorlage mit Klickvorlagen für mittel – gut – sehr gut, auch ein Onboarding planen“). Das
„Führungszeugnis“ ist als **Arbeitszeugnis** umgesetzt (ein behördliches Führungszeugnis stellt nur das Bundesamt für Justiz aus); „mittel“ heißt im
Zeugnis „befriedigend“. Keine Entwürfe gezeigt. **Nicht auf der VM, nicht im Browser angesehen**; nur mit Tests. Datenbankschema 18 (läuft beim
ersten Aufruf von selbst). Zeugnistexte und Checklisten sind Vorschläge, **nicht rechtlich geprüft**.

- **Team → Fortbildungen** (neue Ansicht, Recht `fortbildungen`): Tabelle Person × Art mit Stand (fehlt, fällig, in Ordnung), Knopf „Übersicht
  drucken“ (`GET /personal/fortbildungen-druck`, eigene Druckseite), offene Meldungen zum Entscheiden und **„Für mehrere eintragen“**
  (`Nachweise::fuerAlle`, Aktion `nachweis-alle`): eine Unterweisung einmal mit Art, Datum, Stunden und Häkchen je Person; vorgewählt sind alle,
  denen die Art fehlt oder bei denen sie fällig ist (`Nachweise::faelligFuer`, Knöpfe Alle/Keine/Fehlt oder fällig).
- **Fortbildungsnachweis je Person drucken** (`GET /personal/fortbildungen-nachweis?ma=&jahr=`): Einträge des Jahres mit Stundensumme und Soll,
  Unterschriftszeilen; die Person für sich selbst, mit dem Recht `fortbildungen` für jede. Knopf in „Mein Bereich“ und im Reiter Fortbildungen.
- **Fortbildung selbst melden** („Mein Bereich“ → Fortbildung melden, `Nachweise::melden`, Tabelle `nachweis_meldungen`): Art, Datum, Stunden,
  Anbieter, dazu PDFs (`/hochladen?ma=&meldung=`, nur die Person selbst, nur zu eigenen offenen Meldungen). Die Leitung bestätigt (→ normaler
  Eintrag, Kosten ergänzbar, PDFs hängen dann am Eintrag) oder lehnt mit Antwort ab (PDFs weg, Antwort bleibt der Person sichtbar, sie kann die
  Zeile entfernen). Hinweis „n gemeldete Fortbildungen warten auf Bestätigung“, Zähler am Reiter. Aktionen `nachweis-melden`, `meldung-zurueck`,
  `meldung-entscheiden`.
- **Gesprächsprotokoll als PDF am Gespräch** (Reiter Gespräche, `?pdf=<id>`, `/hochladen?ma=&gespraech=`, Kategorie `gespraech`): nur mit dem
  Recht `gespraeche` ablegen und öffnen; erscheint nicht in der Dokumentenliste der Akte (dort sehen Personen mit `akte` nichts davon), nicht
  umbenennbar; Löschen des Gesprächs löst die PDFs (bleiben als Gesprächsprotokolle). `Dokumente::liste(…, $gespraeche)`, `fuerGespraeche`.
- **Eigene Fristen ändern:** Stift an der Frist (Fristenliste und Stammdaten, `?reiter=stamm&frist=<id>#frist`), `Fristen::aendern`, Aktion
  `frist-aendern` (Recht `akte`); nicht für erledigte.
- **Checklisten Einarbeitung (Onboarding) und Austritt** (`src/Checklisten.php`, Tabelle `checkpunkte`, Stammdaten → Checklisten): „Einarbeitungsplan
  anlegen“ bzw. „Austritts-Checkliste anlegen“ legt je Punkt eine Frist an (Datum = Eintritt bzw. Austritt plus Abstand in Tagen; `fristen.gruppe`,
  `fristen.selbst`), „Fehlende Punkte nachtragen“ ergänzt nur neue Punkte. Punkte mit „darf die Person selbst abhaken“ erscheinen in „Mein Bereich“
  unter „Meine Einarbeitung“ mit Knopf; alle anderen hakt die Leitung ab (`Fristen::erledigen(…, $eigene)`). Mitgelieferte Punkte (12 + 8) in
  Einstellungen → Checklisten änderbar, löschbar, ergänzbar (Aktionen `checkpunkt-speichern|-loeschen`, `checkliste-anlegen`, Recht `akte`).
- **Arbeitszeugnis** (Reiter „Zeugnis“ in der Akte, Recht `akte`, `src/Zeugnis.php`, Tabelle `zeugnisse`, Entwurf verschlüsselt): Art Arbeits-,
  Zwischen- oder Ausbildungszeugnis (Vorgabe nach Akte), Anrede, Tätigkeit, Aufgaben (Vorschlag je Berufsgruppe), Zeitraum, Grund des Ausscheidens,
  **Klickvorlagen je Abschnitt** (Fachwissen, Arbeitsweise, Arbeitserfolg, Verhalten, Gesamt) in den Stufen **sehr gut / gut / befriedigend** in der
  üblichen Zeugnissprache, Stärken als Freitext, Haken „Fortbildungen des Zeitraums nennen“, „Text aus den Vorlagen erzeugen“ (`POST /zeugnis/vorschau`,
  JSON) füllt das Textfeld; steht dort Text, wird genau dieser gedruckt. „Speichern und drucken“ → Druckseite `GET /personal/zeugnis?ma=`.
  Aktionen `zeugnis-speichern|-loeschen`. **Nur Hilfe beim Formulieren**: Wortlaut vor der Übergabe prüfen.
- Suche der Basis kennt „Fortbildungen im Team“, „Checklisten“, „Arbeitszeugnis“.

## 0.1.0-beta.46

Sieben Verbesserungen rund um Fortbildungen und Dokumente, Auftrag des Nutzers vom 12.12.2026 („alle sieben bauen“). Keine Entwürfe gezeigt.
**Nicht auf der VM, nicht im Browser angesehen**; nur mit Tests. Keine Änderung am Datenbankschema (bleibt 17).

- **Fortbildungseintrag ändern:** Stift in der Zeile (`?reiter=fortbildungen&nw=<id>#nw`) öffnet das Formular mit den gespeicherten Werten;
  `Nachweise::aendern` (gleiche Prüfung wie beim Eintragen, „gültig bis“ wird neu gerechnet), Aktion `nachweis-aendern` (Recht `fortbildungen`),
  Verlaufseintrag „… geändert (jetzt …)“. Die PDFs bleiben am Eintrag.
- **Fortbildung aus dem Urlaubsplan:** Genehmigte Fortbildungstage der letzten zwölf Monate, zu denen im Zeitraum kein Eintrag (Bereich Fortbildung)
  steht, erscheinen im Reiter Fortbildungen unter „Aus dem Urlaubsplan“ (`Nachweise::ohneEintrag`); der „+“-Knopf belegt Datum, Stunden (Soll der
  Tage laut Vertrag, halbe Tage zur Hälfte) und Notiz im Formular „Eintragen“ vor (`?datum=&stunden=&notiz=`, nur geprüfte Werte).
- **Fristen mit direktem Sprung:** „Mitarbeitergespräch“ → neues Gespräch (Vorlagenwahl), „Nächste Stufe“ → Vertrag mit aufgeklapptem neuen Stand
  (`?reiter=vertrag&neu=1#stand`), „Neuer Vertragsstand“ → Vertragsstände, Probezeit/Befristung → Stammdaten (`#stammdaten`); je nach Recht
  (`Ansicht::sprung`, gleiches Bauteil wie der „+“ bei Fortbildungen).
- **Fortbildungskosten unter Team → Gehalt und Kosten:** Spalte „Fortbildung <Jahr>“ je Person und Kachel „Fortbildungen <Jahr>“ mit der Summe
  (`Nachweise::kostenJahr`, alle Bereiche, Kalenderjahr; auch für Personen ohne Vertragsstand oder ohne Gehalt). Nur mit Recht `gehalt`.
- **Fortbildungsstunden mit Soll:** Einstellung „Fortbildungsstunden je Jahr“ unter Einstellungen → Fortbildungen und Nachweise
  (`fortbildung_soll`, 0 = aus, Aktion `fortbildung-soll`); Akte und Mein Bereich zeigen „Fortbildungsstunden 2026: 12 von 20 Std.“ mit Marke
  (`Ansicht::stundenZeile`, `Nachweise::stundenJahr` = nur Bereich Fortbildung). Ohne Soll steht die Zahl der Stunden, sobald es welche gibt.
- **Dokumente suchen:** Suchfeld „Dokument suchen“ ab vier Dokumenten (`[data-pe-doksuche]`, Filter im Browser über `data-titel` = Titel und Bezug;
  leere Abschnitte verschwinden mit).
- **Dokument nachträglich zuordnen:** Im Bearbeiten-Formular (Stift) die Auswahl „Gehört zu Fortbildung“ (`Dokumente::aendern(…, ?int $nachweis)`,
  nur Einträge derselben Person, 0 löst den Bezug; Verlauf „zugeordnet zu …“ bzw. „vom Fortbildungseintrag gelöst“).

## 0.1.0-beta.45

Mindestbesetzung je Berufsgruppe, Wunsch des Nutzers vom 12.12.2026. Keine Entwürfe gezeigt. **Nicht auf der VM, nicht im Browser angesehen**; nur mit
Tests.

- **Mindestbesetzung je Berufsgruppe:** Unter Einstellungen → Urlaub und Stundenkonto gibt es neben der Zahl für alle je eine Zahl für MFA,
  Auszubildende, Ärztinnen/Ärzte und Sonstige (Einstellungen `urlaub_mindest_<art>`, 0 = nicht prüfen). Geprüft wird jede Zahl über 0
  (`Urlaub::mindest`, `Urlaub::knapp`).
- **Anzeige:** Im Urlaubsplan steht die Zahl der Anwesenden rot, sobald eine der Grenzen unterschritten ist; der Hinweis am Feld nennt die Gruppe
  („MFA 1 von 2“). Ebenso der rote Punkt im Jahresplan des Teams und in „Mein Jahr“.
- **Beim Genehmigen:** Am Antrag steht, welche Grenze an welchen Tagen unterschritten wäre. Für die Person zählen die Zahl für alle und die ihrer
  eigenen Berufsgruppe. Genehmigen fragt nach und bleibt möglich.
- Die Berufsgruppe ist die „Art der Beschäftigung“ aus der Personalakte, nicht eine Gruppe der Benutzerverwaltung.

## 0.1.0-beta.44

Fortbildungen schneller eintragen und Zertifikate dazulegen, Wünsche des Nutzers vom 12.12.2026. Keine Entwürfe gezeigt. **Nicht auf der VM, nicht im
Browser angesehen**; nur mit Tests.

- **Von der offenen Fortbildung direkt zum Eintragen:** In der Fristenliste (Team → Fristen), in „Mein Bereich“ und in der Stand-Liste des Reiters
  Fortbildungen hat jede fehlende oder fällige Fortbildung einen „+“-Knopf, der das Formular „Eintragen“ der Akte öffnet und die Art vorwählt
  (`?art=<id>#eintragen`, `Ansicht::eintragenLink`; nur mit dem Recht `fortbildungen`).
- **PDFs am Fortbildungseintrag:** Nach dem Eintragen führt die Seite zu einem Ablagefeld für diesen Eintrag (`?neu=<id>#neu`); dort lassen sich ein oder
  mehrere PDFs auf einmal ablegen (Zertifikat, Rechnung, Nachweis, Sonstiges). Die Dateien liegen wie bisher unter „Dokumente“ (neue Art „Rechnungen und
  Belege“), tragen aber den Bezug zum Eintrag (`dokumente.nachweis`, DB 17; `Dokumente::speichern(…, $nachweis)`, `fuerNachweise`, `loesen`;
  `Nachweise::eintrag`). Die Tabelle „Alle Einträge“ zeigt je Zeile die PDFs zum Öffnen und ein PDF-Symbol zum Dazulegen; unter „Dokumente“ steht
  „zu NäPA vom …“ mit Link. Hochladen zu einem Eintrag (`/hochladen?ma=&nachweis=`) und Öffnen solcher PDFs geht mit dem Recht `fortbildungen`, die
  Person selbst sieht ihre eigenen unter „Meine Zeit“; freie Dokumente der Akte brauchen weiter `akte`. Wird ein Eintrag gelöscht, bleiben die PDFs unter
  „Dokumente“, nur ohne Bezug (die Rückfrage sagt das).
- `personal.js`: Ablagefelder nehmen mehrere Dateien nacheinander an (`multiple`) und lesen die Art aus dem Feld in `data-kategorie` (Vorgabe
  `#pe-kategorie`).

## 0.1.0-beta.43

Urlaubssperren und Warnung zur Mindestbesetzung, Wunsch des Nutzers vom 12.12.2026. Keine Entwürfe gezeigt. **Nicht auf der VM, nicht im Browser
angesehen**; nur mit Tests.

- **Urlaubssperren** (Einstellungen → Urlaub und Stundenkonto → Urlaubssperren, Recht `urlaub`; Tabelle `urlaubssperren`, DB 16): Zeitraum, freiwilliger
  Grund (sehen alle) und „gilt für“ alle oder eine Art der Akte (MFA, Auszubildende …). In der Sperre lässt sich kein Urlaub und kein Freizeitausgleich
  beantragen (`Urlaub::sperreFuer` in `beantragen`); die Praxisleitung trägt weiter ein. Schon genehmigter Urlaub bleibt, ein vorher gestellter offener
  Antrag ist in der Liste der Anträge markiert. Das Antragsformular nennt die kommenden Sperren, der Kalender im Antrag und „Mein Jahr“ zeigen die Tage
  mit rotem Strich (`sp`). Aktionen `sperre-neu|sperre-loeschen`.
- **Mindestbesetzung beim Genehmigen:** Am Antrag stehen die Tage, an denen ohne die Person weniger Leute anwesend wären als unter „Mindestbesetzung“
  verlangt (`Urlaub::unterbesetzt`; offene Anträge anderer zählen schon als abwesend, Feiertage und Schließtage nicht). „Genehmigen“ fragt dann nach;
  es bleibt möglich. Vorher war der Antrag nur farbig markiert. Die Mindestbesetzung ist eine Zahl für die ganze Praxis, nicht je Berufsgruppe.

## 0.1.0-beta.42

Drei kleinere Punkte aus der Durchsicht, Auftrag des Nutzers vom 12.12.2026. **Nicht auf der VM, nicht mit echter Karte**; nur mit Tests.

- **Nachtschicht in der Nacht der Zeitumstellung:** Beim Nachtragen und Korrigieren über Mitternacht ist „Gehen“ (und eine Pause nach Mitternacht) jetzt
  die Uhrzeit am nächsten Kalendertag statt „plus 24 Stunden“ (`Zeiten::pruefen`); vorher stand das Gehen in dieser Nacht eine Stunde daneben. Die
  Nacht-, Sonntags- und Feiertagsminuten fürs Lohnbüro rechnen nach der Uhr (`Abschluss::zuschlag`). Gestempelte Zeiten waren schon richtig. Die doppelte
  Stunde im Herbst (2 bis 3 Uhr) lässt sich beim Eintragen von Hand weiterhin nicht unterscheiden.
- **Umkleidezeit bei schneller Rückkehr:** Wer wieder kommt, bevor die Umkleidezeit des letzten Gehens abgelaufen ist, bekam diese Minuten doppelt. Jetzt
  endet die Umkleidezeit des Gehens mit dem neuen Kommen (`um_geht` wird gekürzt, `geht_roh` bleibt).
- **Stempeln mit Karte:** Das Merken „dieses Auflegen ist schon verarbeitet“ geschieht unter der Schreibsperre der Datenbank (`Zeiten::gesperrt|einmal`;
  Terminal, Anmeldung mit der eigenen Karte, Stempel vom Sichtschutz). Zwei Anfragen im selben Augenblick konnten sonst beide stempeln (Kommen und sofort
  Gehen).

## 0.1.0-beta.41

Fünf Punkte aus der Durchsicht des Moduls, Auftrag des Nutzers vom 11.12.2026. Keine Entwürfe gezeigt. **Nicht rechtlich geprüft, nicht auf der VM,
nicht im Browser angesehen**; nur mit Tests.

- **Resturlaub verfällt nur nach bestätigtem Hinweis** (Einstellungen → Urlaub und Stundenkonto, `urlaub_verfall_hinweis`, Vorgabe an): Ist der Hinweis
  „Resturlaub verfällt“ des Jahres bis zum Verfallstag weder von der Person bestätigt noch von der Praxisleitung als übergeben vermerkt, bleibt der Rest aus dem
  Vorjahr stehen (`Urlaub::konto` → `bleibt`, `hinweis`; `Urlaub::kenntnis`). Er geht ins nächste Jahr und steht dort wieder im Hinweis. Die Kachel und die
  Übersicht nennen den Grund. Achtung: Reste, die in früheren Jahren ohne festgehaltenen Hinweis verfallen sind, leben damit wieder auf. Zwischen gesetzlichem
  und vertraglichem Urlaub wird dabei nicht unterschieden.
- **Eigene Zeiten nur mit zweiter Person** (Einstellungen → Zeiterfassung, `zeit_zweite`, Vorgabe an): Wer das Recht „Arbeitszeiten aller korrigieren“ hat, ändert
  die eigene Zeit nur noch wie alle anderen – sofort im Rahmen von „Eigene Korrektur gilt ohne Freigabe“, sonst als Antrag (für jeden Tag möglich), den eine andere
  Person mit dem Recht freigibt (`Zeiten::zweitePerson`, `Zeiten::beantragen(…, $immer)`). Gibt es keine zweite Person mit dem Recht, den Haken ausschalten.
- **Krank an einem Tag mit Arbeit ergibt keine Plusstunden mehr:** Die gearbeitete Zeit füllt das Soll des Tages auf; Plus entsteht erst über dem vollen Soll
  (`Konto::sollTage`, auch für die Monatssumme im Abschluss und in der Tabelle fürs Lohnbüro).
- **„Krank“ liegt auch über Freizeitausgleich, Sonderurlaub, Fortbildung und Berufsschule** (`Urlaub::UNTER_KRANK`), nicht nur über Urlaub. Der Eintrag darunter
  bleibt; andere sehen weiter nur ihn bzw. „abwesend“. Regel beim Freizeitausgleich: Er bleibt verbraucht, das Soll des Tages bleibt stehen. In der Monatssumme
  zählen solche Tage als krank, nicht doppelt.
- **Genehmigen prüft die Urlaubstage noch einmal** (`Urlaub::fehlt`): Reichen sie nicht mehr, steht der Fehlbetrag rot am Antrag, „Genehmigen“ fragt nach, und der
  Verlauf vermerkt die Überziehung. Genehmigen bleibt möglich. **Überzogener Urlaub geht als Minus ins nächste Jahr** (bisher fiel er weg); der Rest aus dem Vorjahr
  lässt sich auch von Hand mit Minus eintragen.

## 0.1.0-beta.40

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Unterreiter (Team, Dienstplan, Urlaub) als `nav.unter-reiter`, Reiter der Akte als `nav.vg-reiter` der Basis (eigene `pe-unter`/`pe-reiter`-Stile bis auf den Abstand entfallen); „Abbrechen“ statt „Schließen“ im Dienstformular; Suchziele der Seitenleiste für Dienstplan nach Arbeitsplätzen, Diensttausch, Urlaubsanträge und Mein Urlaubsjahr; doppelter Suchtreffer „Tarif und Gehaltstabelle“ entfernt. Nicht auf der VM.

## 0.1.0-beta.39

Wünsche des Nutzers vom 11.12.2026 nach der Frage, ob die Zeiterfassung den gesetzlichen Vorgaben genügt. Keine Entwürfe gezeigt. **Nicht rechtlich geprüft,
nicht auf der VM**; nur mit Tests und in der Vorschau (Chromium, auch 390 px).

- **Pflichtpause wahlweise nicht abziehen** (Einstellungen → Zeiterfassung, `zeit_pause_auto`, Vorgabe an wie bisher): Aus = der Tag wird als „Pause fehlt“ gemeldet,
  aber nichts abgezogen. Neu in beiden Fällen: Warnung „Pause zu spät“ (mehr als 6 Stunden am Stück, unter 18: 4,5). Die Grenzen 10 Stunden am Tag und 48 Stunden
  in der Woche prüfen jetzt die gearbeitete Zeit, nicht die gewertete (ein Zeitmodell verdeckte sonst Verstöße).
- **Zeit außerhalb des Zeitmodells entfällt nie stillschweigend:** Die Praxisleitung entscheidet über jede – „als Überstunden freigeben“ oder „Nicht werten“ mit Grund
  (`Zeiten::ausserhalbEntscheiden`, `zeit_freigaben.art|grund`); die Entscheidung steht mit Name im Rechenweg und im Verlauf. Ohne Entscheidung lässt sich der Monat
  nicht abschließen.
- **Monatsabschluss** (`src/Abschluss.php`, Tabelle `zeit_monate`, DB 15): Nach dem Monatsende bestätigt die Person ihre Zeiten („Meine Zeiten stimmen“, Hinweis auf
  der Startseite), die Praxisleitung schließt ab (Team → Zeiten, Karte „Monatsabschluss“, einzeln oder alle). Danach sind Zeiten, Korrekturen und Entscheidungen des
  Monats gesperrt; wieder öffnen nur mit dem Recht `zeiten`, vermerkt im Verlauf. Jede Änderung nimmt die Bestätigung zurück. Abwesenheiten sperrt der Abschluss nicht.
- **Arbeitszeitnachweis** je Person und Monat zum Drucken (`/personal/nachweis?monat=&ma=`; der eigene oder mit Recht `zeiten`): Tage, Pausen, Summen, Änderungen mit
  Grund, Stand, Unterschriftszeilen.
- **Auffälligkeiten** (Team → Zeiten): über 10 Stunden, fehlende oder zu späte Pause, Ruhezeit, über 48 Stunden in der Woche, fehlende Abmeldung, Arbeitstage ohne
  Zeit und ohne Abwesenheit, bei Minijob die Aufzeichnung innerhalb von sieben Tagen, Sonn- und Feiertagsarbeit ohne freien Werktag als Ersatz, Schutzzeit.
  Praxisherz meldet nur und sperrt nichts.
- **Tabelle fürs Lohnbüro** (`/personal/lohn.csv?monat=`, nur Recht `gehalt`): je Person Stunden, Urlaubs- und Krankheitstage, Sonntags-, Feiertags- und Nachtstunden
  (20–6 Uhr), ausgezahlte Überstunden, bei Stundenlohn der Betrag. Allgemeines Format; die Spalten eines bestimmten Lohnprogramms sind nicht bekannt. Zuschläge nur
  als Stunden, keine Sätze.
- **Stundenlohn als Vergütung** je Vertragsstand (`vertraege.lohn_cent`, Modus `stunde`): bezahlt werden die gearbeiteten Stunden; der Monatsbetrag in der Akte ist
  eine Schätzung aus den Wochenstunden. Hinweis, wenn der Stundenwert unter dem gesetzlichen Mindestlohn liegt (`Tarif::MINDESTLOHN`: 12,82 € ab 2025, 13,90 € ab 2026,
  14,60 € ab 2027).
- **Stundenkonto:** Buchungen haben eine Art – Korrektur, Startwert, Auszahlung, Verfall (`konto_buchungen.art`); Auszahlungen stehen in der Tabelle fürs Lohnbüro.
- **Krankheit:** Vermerk zur Bescheinigung (eAU abgerufen, Papier, nicht nötig; `abwesenheiten.au`); Karte „Krankheit“ unter Team → Zeiten (Recht `urlaub`) meldet
  fehlende Bescheinigung ab dem vierten Kalendertag und Krankheit über sechs Wochen am Stück. Ob es dieselbe Krankheit ist, weiß Praxisherz nicht.
- **Mutterschutz:** Abwesenheitsarten „Mutterschutz / Beschäftigungsverbot“ (wie krank: nur Praxisleitung, nie im Verlauf, andere sehen „abwesend“) und „Elternzeit“
  (kürzt den Urlaub nicht von selbst); Schutzzeit je Akte (Reiter Zeiten, `mitarbeiter.schutz_von|schutz_bis`, ohne Grund): meldet mehr als 8,5 Stunden, Arbeit
  zwischen 20 und 6 Uhr, Sonn- und Feiertagsarbeit.
- **Löschfrist** (Einstellungen → Zeiterfassung, `zeit_aufbewahren`, Vorgabe nie, mindestens 2 Jahre): der tägliche Dienst löscht Arbeitszeiten ganzer Kalenderjahre
  vor der Frist samt Pausen, Protokoll, Anträgen und Abschlüssen (`Abschluss::aufraeumen`).
- Behoben: Gleichzeitiges Stempeln konnte einen Serverfehler geben (Schreibsperre zuerst); das Löschen einer Akte ließ das Änderungsprotokoll der Zeiten stehen;
  CSV-Zellen, die mit Tabulator oder Wagenrücklauf beginnen, werden wie Formeln entschärft.
- Test `tests/abschluss.php`. Vor dem Zusammenführen mit dem Stand von `beta` (beta.38) vollständig getestet, danach nur die Tests des Moduls und der Basis-PHP erneut.

## 0.1.0-beta.38

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.37

- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Hinweis „Dienste zum Tausch angeboten“ mit Stufe `warn` (vorher ungültig: ohne Farbe, nicht gezählt).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.36

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** „Letzte Woche entfernen“ (Musterwochen im Dienstplan) mit Löschrückfrage. Das Stempel-Terminal fragt weiter bewusst ohne Hintergrund-Kennung (hält seine Sitzung wach).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.35

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Knopf „Meine Zeit“ mit Haus-Symbol; höchstens fünf Knöpfe: Wer das Recht „Team“ hat, findet das
  Stempel-Terminal unter Einstellungen → Zeiterfassung (Konten nur mit Terminal-Recht sehen den Knopf weiter). Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.34

- **Gestempelt und gewertet (Wahl des Nutzers 10.12.2026: Entwurf C, Überstunden freigeben, ohne Kernzeit):** Die Monatsliste (Meine Zeit und Akte → Zeiten)
  zeigt je Tag „Gestempelt“ und „Gewertet“; ein Klick auf die gewertete Zeit klappt den Rechenweg auf (gestempelt, Pause, ergänzte Pflichtpause, Zeit vor bzw. nach dem Rahmen,
  freigegebene Überstunden, gewertet; `Zeiten::rechnen` liefert `weg`, `gearbeitet`, `vor`, `nach`, `draussen`, `frei`, `offen`).
- **Zeitmodelle** (Einstellungen → Zeitmodelle, Recht `zeiten`): Arbeitszeit zählt frühestens ab / höchstens bis (Tabelle `zeitmodelle`, DB 14), Vorgabe der Praxis
  `zeit_modell` für alle ohne eigenes, je Person in der Akte (`mitarbeiter.zeitmodell`: 0 = Vorgabe, −1 = ohne Rahmen). Die Pflichtpause wird auf die echte Arbeit gerechnet,
  danach zählt Zeit außerhalb des Rahmens nicht.
- **Überstunden freigeben:** Zeit außerhalb des Rahmens zählt erst nach Freigabe durch das Recht `zeiten` (nie die eigene; Tabelle `zeit_freigaben`, je Person und Tag,
  Verlauf der Akte); Knopf im Rechenweg und Karte „Zeit außerhalb des Rahmens“ unter Team → Zeiten (letzte zwei Monate). Stundenkonto und CSV rechnen mit der gewerteten Zeit;
  die CSV hat die neue Spalte „Außerhalb des Rahmens nicht gewertet (Min.)“.
- Nicht rechtlich geprüft, nicht auf der VM.

## 0.1.0-beta.33

- **Fortbildungen und Nachweise mit Schalter:** In Einstellungen → Fortbildungen und Nachweise hat jede Art in der Liste einen Schalter
  „an/aus“ (Aktion `art-aktiv`, `Nachweise::einschalten`, Recht `fortbildungen`). Ausgeschaltete Arten fehlen beim Eintragen und unter Fristen,
  vorhandene Einträge bleiben. Wunsch des Nutzers. Nicht auf der VM geprüft.

## 0.1.0-beta.32

- **Resturlaub aus dem Vorjahr,** der am Verfallstag wegfällt, lässt sich nur noch für Tage bis zu diesem Tag beantragen. Bisher konnte man ihn
  für später einplanen, und das Urlaubskonto rutschte nach dem Verfallstag ins Minus. Die Praxisleitung kann weiter frei eintragen.
- **Krank im Urlaub:** Die Praxisleitung trägt „krank“ einfach über den Urlaub ein. Die Krankheitstage kosten dann keinen Urlaub, der Urlaubseintrag
  bleibt stehen. Kolleginnen und Kollegen sehen an diesen Tagen weiter nur „Urlaub“.
- **Ein Doppelklick legt keinen zweiten Urlaubsantrag mehr an.** Beim Diensttausch bekommt nur noch die erste Person die Zusage.
- Nicht rechtlich geprüft, nicht auf der VM.

## 0.1.0-beta.31

- **Sicherheit: das eigene Konto lässt sich nicht mehr selbst mit einer Akte verknüpfen.** Wer Akten pflegen, aber keine Gehälter sehen darf,
  konnte sein Konto mit einer fremden Akte verbinden und sah dann unter „Mein Bereich“ deren Gehalt. Das Verknüpfen des eigenen Kontos
  braucht jetzt das Recht „Gehalt“. Nur mit Tests geprüft.

## 0.1.0-beta.30

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: „Was man braucht“ um das Stempeln mit der Mitarbeiterkarte ergänzt (Kartenanmeldung der Basis, Sichtschutz-Schaltflächen). Keine Änderung am Programm.

## 0.1.0-beta.29

- **Stempeln mit der Mitarbeiterkarte am eigenen PC** (Wunsch der Praxis; keine Entwürfe gezeigt). Zwei neue Einstellungen unter
  Einstellungen → Zeiterfassung:
  - „Die erste Anmeldung mit der Karte am Tag stempelt den Arbeitsbeginn von selbst“ (Vorgabe aus). Gestempelt wird nur, wenn es an dem
    Tag noch keinen Eintrag gibt; wer später am Tag wiederkommt, stempelt selbst. Es zählt der Augenblick des Auflegens (kommt die erste
    Anfrage des Browsers mehr als zehn Minuten später, deren Zeit).
  - „Das Auflegen der Karte am eigenen PC beendet eine laufende Pause“ (Vorgabe an).
  Beides gilt nur, wenn die angemeldete Person die eigene Karte aufgelegt hat (nicht am Stempel-Terminal mit fremdem Konto), je Auflegen
  einmal. Die Basis zeigt danach kurz „Kommen um … gestempelt. (Mitarbeiterkarte)“.
- **„Pause beginnen“ und „Ausstempeln“ auf dem Sichtschutz** (Basis ab 0.22.0-beta.199, dort einzuschalten unter Einrichtung →
  Sicherheit → Karten): Die Basis merkt den Klick vor; das Modul stempelt mit der nächsten Anfrage irgendeiner Person – spätestens also,
  bevor wieder jemand stempelt oder die Zeiten ansieht – mit der Uhrzeit des Klicks und der Quelle „Mitarbeiterkarte“. Was nicht zum
  Stand passt (nicht eingestempelt, Pause läuft schon), verfällt.
- Nicht mit echter Karte, echtem Leser oder unter Windows geprüft; nicht auf der VM. Nicht rechtlich geprüft.

## 0.1.0-beta.28

- **Stempeln mit der Mitarbeiterkarte am PC** (Wunsch der Praxis; der Kartenleser tippt keine Nummer wie ein Tastaturleser, deshalb ging der
  bisherige Chip-Weg damit nicht): Ist auf einem PC mit Kartenleser und Praxisherz-Agent die Seite „Stempel-Terminal“ geöffnet, stempelt
  jedes Auflegen der Karte einmal – Kommen, Gehen oder Pause beenden. Die Basis prüft die Karte wie bei der Anmeldung (kopiersicher) und
  meldet der Seite nur, wessen Karte liegt; zugeordnet wird über das Benutzerkonto der Personalakte. Bestätigung groß am Bildschirm und
  mit Ton (Kommen steigend, Gehen fallend, Fehler tief; für den Ton einmal auf die Seite tippen). Die liegende Karte stempelt nicht erneut;
  wird sie binnen zwei Minuten nochmals aufgelegt, ändert sich nichts („Schon um … gestempelt“). In den Zeiten steht als Quelle
  „Mitarbeiterkarte“. Der Chip-Weg (Tastaturleser) bleibt.
- Voraussetzungen: Basis ab 0.22.0-beta.197, Anmeldung mit Karte eingeschaltet, Karte angelernt, Browser des PCs mit dem Leser verbunden
  (Einrichtung → Sicherheit → Karten), Konto mit dem Recht „Stempel-Terminal bedienen“ dort angemeldet. Der Leser selbst gibt kein Zeichen
  (kein Ton, keine Farbe) – das bestätigt der PC.
- **Nicht mit echter Karte, echtem Leser oder unter Windows geprüft**, nur mit Tests (nachgebaute Karte).

## 0.1.0-beta.27

- **Feiertage aus Praxis → Öffnungszeiten** (Wunsch des Nutzers): An Feiertagen kostet Urlaub keinen Urlaubstag, und das Soll im Stundenkonto ist 0 –
  das galt schon; neu ist:
  - Unter Einstellungen → „Urlaub und Stundenkonto“ sehen Sie die **übernommenen Feiertage** dieses und des nächsten Jahres als Liste. Steht dort
    nichts, fehlt unter Praxis → Öffnungszeiten → Einstellungen → Feiertage das Bundesland.
  - Der **Gehaltsrechner** („je anwesender Stunde“) zählt die Feiertage des Jahres auf Montag bis Freitag von dort; die Zahl in den Einstellungen
    gilt nur noch, solange keine Feiertage übernommen sind.
  - Mit Basis 0.22.0-beta.176 kommen die Feiertage **von selbst** an – bisher erst, nachdem jemand die Seite Öffnungszeiten geöffnet hatte.
- **Nicht geprüft:** auf der VM. Keine Entwürfe gezeigt.

## 0.1.0-beta.26

- **Urlaubsplan → Jahr als Kalender** (Wahl: Entwurf A; ersetzt den Zeitstrahl aus beta.25): je Monat ein Kalenderblatt wie in „Mein Jahr“,
  an jedem Tag ein farbiger Strich je abwesender Person (Farbe = Art, krank rot, beantragt gestreift; ab sechs Abwesenden steht der letzte,
  dunkle Strich für die weiteren). Ein Klick auf den Tag zeigt darunter, wer fehlt und wie viele anwesend sind; ein Klick auf den
  Monatsnamen zeigt den Monat groß. Roter Punkt: unter der Mindestbesetzung. Wer das Recht „Urlaub genehmigen“ nicht hat, sieht bei anderen
  außer Urlaub nur „abwesend“ (grauer Strich). Adresse `?zeit=jahr&jahr=<Jahr>&tag=<Tag>`.
- Geprüft mit Tests und in der Vorschau (Chromium, auch 390 px); nicht auf der VM.

## 0.1.0-beta.25

- **Hinweis „Resturlaub verfällt“ mit Bestätigung in der Akte:** Hat eine Person Urlaub aus dem Vorjahr, für den bis zum Verfallstag
  (Einstellungen → Urlaub, Vorgabe 31.03.) weder Urlaub genommen noch eingetragen oder beantragt ist, steht vom 1. Januar bis zum Verfallstag
  oben auf ihrer Startseite und auf der Seite „Urlaub“ ein Hinweis mit der Zahl der Tage, dem Verfallstag und dem Knopf „Zur Kenntnis
  genommen“; dazu ein Punkt in „Mein Überblick“. Die Bestätigung wird mit Wortlaut, Tagen, Datum, Uhrzeit und Name dauerhaft gespeichert
  (Team → Person → Verlauf und „Mein Jahr“; nicht änderbar, gelöscht nur mit der ganzen Akte). Wer keinen Resturlaub hat oder ihn schon
  verplant hat, sieht nichts. Die Praxisleitung (Recht „Urlaub genehmigen“) sieht unter Urlaub → Übersicht, wer noch nicht bestätigt hat,
  und kann mit „Übergeben“ vermerken, dass der Hinweis auf anderem Weg übergeben wurde (z. B. für Personen ohne Konto). Es geht keine
  E-Mail hinaus. Nicht rechtlich geprüft – ob der Hinweis in dieser Form für den Verfall genügt, klären Sie bitte mit Ihrer Beratung.
- **Krank ist rot** im Urlaubsplan, in „Mein Jahr“ und in der Legende (bisher grau). Wer das Recht „Urlaub genehmigen“ nicht hat, sieht bei
  anderen weiterhin nur „abwesend“ in Grau.
- **Urlaubsplan mit Woche | Monat | Jahr:** Der Reiter „Monatsplan“ heißt „Urlaubsplan“ und hat einen Umschalter. **Woche:** breite Felder
  mit der Art im Klartext und der Zahl der Anwesenden. **Monat:** wie bisher. **Jahr:** das ganze Team auf einen Blick, jeder Tag ein
  Strich, Monate als Spalten (Klick auf den Monat zeigt ihn groß). Adressen `?zeit=woche&woche=<Tag>` und `?zeit=jahr&jahr=<Jahr>`.
- Datenbank-Fassung 13 (Tabelle `urlaub_kenntnis`). Keine Entwürfe gezeigt. Geprüft mit Tests und in der Vorschau (Chromium, auch 390 px);
  nicht auf der VM.

## 0.1.0-beta.24

- **Heiligabend und Silvester je Vertrag:** Im Vertragsstand (Team → Person → Vertrag und Gehalt) gibt es je Tag die Wahl „Vorgabe nach Tarif“,
  ganzer, halber oder kein Urlaubstag. Die Vorgabe richtet sich nach dem Tarif: Bei Gehalt nach **TV-Ärzte/VKA ist der ganze Tag frei**
  (§ 7 Abs. 3: am 24. und 31. Dezember unter Fortzahlung des Entgelts freigestellt, soweit die betrieblichen Verhältnisse es zulassen) –
  **das ändert für solche Verträge bereits eingetragenen Urlaub an diesen Tagen von ½ auf 0 Tage**. Für alle anderen gilt weiter die
  Einstellung der Praxis (Einstellungen → Urlaub, Vorgabe halber Tag nach dem Manteltarifvertrag MFA). Was gilt, steht beim Stand.
- **Vertragsstand „ohne Gehalt“** (z. B. für Ärztinnen und Ärzte, die Gesellschafter sind): keine Beträge, kein Rechner, keine Tarifstufe,
  keine Sonderzahlung, keine Erinnerung an eine Stufe; in „Gehalt und Kosten“ steht die Person nur mit ihren Stunden und zählt in keiner Summe
  mit; auf der eigenen Startseite fehlt „Mein Gehalt“. Wochenstunden, Arbeitstage, Urlaub, Zeiterfassung, Stundenkonto und der Dienstplan mit
  Arbeitsplätzen bleiben unverändert. Datenbank 12.
- Keine Entwürfe gezeigt. Tarifwortlaut aus einer Lesefassung im Internet (Stand 01.01.2026), nicht rechtlich geprüft; nicht auf der VM.

## 0.1.0-beta.23

- **Feiertage kosten keinen Urlaub:** Das Modul übernimmt jetzt die vollständige Feiertagsliste aus Praxis → Öffnungszeiten (ab Basis
  0.22.0-beta.167), vom Vorjahr bis zwei Jahre voraus. Bisher fehlten Feiertage, die in einem Praxisurlaub lagen (z. B. Weihnachten in der
  Schließung) oder schon vergangen waren – an ihnen wurde ein Urlaubstag gezählt. Urlaubskonten rechnen sich von selbst neu; ein in der Basis
  abgewählter Feiertag zählt wieder als Arbeitstag. Die Liste kommt, sobald jemand nach dem Update einmal Praxis → Öffnungszeiten öffnet.
- **Heiligabend und Silvester:** Einstellungen → Urlaub: je Tag „ganzer Urlaubstag“, „halber Urlaubstag (ab Mittag frei)“ oder „kein Urlaubstag“.
  Vorgabe ist der halbe Tag (Manteltarifvertrag MFA: ab 12 Uhr frei bei Fortzahlung des Gehalts) – **das ändert bereits eingetragenen Urlaub
  an diesen Tagen von 1 auf ½ Tag**. Das Soll des Tages im Stundenkonto folgt der Wahl. Die Einstellung gilt für alle Personen, nicht je Tarif.
- Nicht rechtlich geprüft, nicht auf der VM.

## 0.1.0-beta.22

- **Tarife mit Gültigkeit von – bis:** Jede Gehaltstabelle hat „Gültig ab“ und freiwillig „Gültig bis“. Ist das Ende überschritten und keine neuere
  Tabelle hinterlegt, rechnet Praxisherz mit der letzten weiter und weist in den Einstellungen darauf hin.
- **Tabelle aus dem Tarifvertrag übernehmen:** Unter Einstellungen → Tarif wählen Sie, für wen die Tabelle gilt, tragen den Zeitraum ein und fügen
  die Tabelle aus dem Tarifvertrag ein (im PDF markieren, kopieren, einfügen). Praxisherz liest die Beträge, zeigt eine Vorschau und speichert erst
  nach „Tabelle übernehmen“. Die bisher offene Fassung endet dann am Vortag. Ein Abruf aus dem Internet ist bewusst nicht eingebaut.
- **Ärztinnen und Ärzte nach TV-Ärzte/VKA:** eigener Tarif mit den Entgeltgruppen I bis IV und eigenen Stufen je Gruppe (6, 6, 3, 2). **Es sind
  keine Beträge mitgeliefert** – die Tabelle übernehmen Sie selbst. Im Vertragsstand wählen Sie Tarif und Gruppe in einer Auswahl; die Stufe ergibt
  sich aus dem „Beginn der Berufsjahre“ der Akte. Die Stufenjahre (Gruppe II: 1, 4, 7, 9, 11, 13; III: 1, 4, 7; IV: 1, 4) sind nicht am
  Vertragstext geprüft; Zulagen, Bereitschaftsdienste und Sonderzahlungen dieses Tarifs sind nicht abgebildet (Sonderzahlung 0).
- Datenbank Fassung 11 (`tarife.bereich|bis`, `vertraege.tarif`). Keine Entwürfe gezeigt. Nur mit Tests und in der Vorschau geprüft, nicht auf der VM,
  nicht mit dem Text eines echten Tarifvertrags.

## 0.1.0-beta.21

- **Dienstplan – Arbeitsplatz wechselt zu einer Uhrzeit:** Bei Diensten und Schichten tragen Sie unter „Arbeitsplatz wechselt im Laufe des
  Dienstes“ bis zu vier Wechsel mit Uhrzeit ein (z. B. ab 10:00 Labor) – unabhängig von den Pausen. Bisherige Einträge „nach der Pause“ bleiben
  gültig und erscheinen als Wechsel am Ende der Pause.
- **Dienstplan – Filter:** Die Wochenansicht lässt sich nach MFA, Auszubildenden, Ärztin/Arzt und Sonstigen filtern (Art der Personalakte).
- **Dienstplan – Farben der Arbeitsplätze:** Die Balken zeigen die Farbe, die im Modul Aufgaben für den Arbeitsplatz gewählt ist
  (ab Aufgaben 0.1.0-beta.26 und Basis 0.22.0-beta.163); ohne Wahl wie bisher.
- **Schichten übersichtlicher:** In den Einstellungen stehen die Schichten nach „Für alle“ und je Person geordnet, jede als Zeile zum Aufklappen.
- **Gehalt und Kosten:** Filter nach MFA, Ärztin/Arzt usw.; die Summen oben gelten für die Auswahl. Neue Spalte „mit Krankheit“ und im Rechner der
  Akte der Wert „Mit Krankheitstagen“: fiktiver Stundenlohn je tatsächlich anwesender Stunde, zusätzlich um die eingetragenen Krankheitstage der
  letzten zwölf Monate gemindert. Nur eine Rechenhilfe, ohne Gewähr.
- **Mein Bereich:** Das eigene Gehalt steht nicht mehr offen auf der Startseite des Moduls; es erscheint erst nach einem Klick auf
  „Mein Gehalt anzeigen“ (Tätigkeitsgruppe, Monatsgehalt, Stufen).
- Nur mit Tests und teils in der Vorschau (Chromium) geprüft, nicht auf der VM; keine Entwürfe gezeigt.

## 0.1.0-beta.20

- **Urlaub übersichtlich berechnen (Wahl des Nutzers 05.12.2026: Entwurf A):** Im Vertragsstand gibt es einen Abschnitt „Urlaub“ mit einzelnen Feldern:
  Standardurlaub, Zuschlag wegen Alter (leer = automatisch wie bisher ab dem eingestellten Alter, eine Zahl gilt immer), Zuschlag wegen Behinderung,
  weitere Urlaubstage mit eigener Bezeichnung (zum Beispiel Betriebszugehörigkeit) und der Haken „Tage gelten für die 5-Tage-Woche – umrechnen und runden“.
  Rechts daneben steht der Rechenzettel „So wird gerechnet“ Zeile für Zeile; derselbe Zettel lässt sich unter „Vertrag und Gehalt“ und „Mein Vertrag“ aufklappen.
- **Gesetzlicher Mindesturlaub und vertraglicher Zusatzurlaub getrennt:** Der Rechenzettel und die Kachel „Anspruch“ weisen beide Teile aus (gesetzlich:
  4 Wochen, dazu der Zuschlag wegen Behinderung). Ist weniger als der gesetzliche Mindesturlaub eingetragen, gilt der gesetzliche.
- **Unter 18 Jahren:** Mindesturlaub nach dem Jugendarbeitsschutzgesetz – 30, 27 oder 25 Werktage, je nach Alter am 1. Januar, umgerechnet auf die Arbeitstage.
- **Eintritt und Austritt im Jahr:** je vollem Monat der Beschäftigung (ab dem Eintrittstag gezählt, bisher nur ganze Kalendermonate) ein Zwölftel.
  Mindestens aber der gesetzliche Anspruch: Nach sechs Monaten Wartezeit und bei Austritt nach dem 30.06. bleibt der gesetzliche Mindesturlaub ungekürzt,
  nur der vertragliche Zusatzurlaub wird gezwölftelt. **Dadurch können sich Ansprüche in Eintritts- und Austrittsjahren ändern.**
  Urlaub aus einem früheren Arbeitsverhältnis im selben Jahr kennt Praxisherz nicht (bei Bedarf über die Korrektur im Urlaubskonto).
- **Sonderurlaub** als eigene Art: selbst beantragbar, kostet keine Urlaubstage, senkt das Soll im Stundenkonto wie eine Fortbildung; eigene Farbe im Plan.
- Datenbank-Fassung 10 (`vertraege.urlaub_alter|urlaub_extra|urlaub_extra_text`). Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM;
  die Regeln sind nicht rechtlich geprüft.

## 0.1.0-beta.19

- **Fehler behoben – Dienstplan, Schicht wählen:** Wählen Sie beim Eintragen eine Schicht, trägt Praxisherz deren Uhrzeit, Pausen und Arbeitsplätze
  jetzt sofort in die Felder ein. Bisher blieben bei einem schon eingetragenen Dienst die alten Uhrzeiten stehen, und die Pause der Schicht wurde
  nicht übernommen und fehlte im Balken. Hinweis: Im Balken erscheint eine Pause nur mit Uhrzeit (z. B. 12:00–13:00); eine Schicht, bei der nur
  Minuten hinterlegt sind, zieht die Dauer ab, zeigt aber keinen Pausenabschnitt.
- Avatare zeigen die neuen Farben 11–20 der Basis (ab Basis 0.22.0-beta.163).
- Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.18

- **Dienstplan mit Balken (Wahl des Nutzers 05.12.2026: Entwurf B mit der Tagesansicht aus C):** In der Wochenübersicht steht jeder Dienst als Balken von
  links nach rechts auf einer Zeitleiste (7 bis 19 Uhr, bei früheren oder späteren Diensten weiter); die Länge zeigt die Dauer, die Farbe den Arbeitsplatz,
  die Uhrzeit steht klein darunter.
- **Pausen mit Uhrzeit:** Bei Diensten und Schichten tragen Sie die Pause mit „von“ und „bis“ ein (zum Beispiel 12:00–13:00), auf Wunsch eine zweite.
  Die Pause erscheint im Balken in eigener, heller Farbe. „Pause ohne Uhrzeit (Min.)“ bleibt möglich; dann wird nur die Dauer abgezogen. Alte Einträge bleiben, wie sie sind.
- **Arbeitsplatz je Block:** Vor und nach der Pause kann ein anderer Arbeitsplatz gelten (zum Beispiel vormittags Anmeldung, nachmittags Labor) – einstellbar am
  einzelnen Dienst und in der Schicht. Eine Schicht bringt Uhrzeit, Pausen und Arbeitsplätze mit; was Sie am Dienst zusätzlich eintragen, geht vor.
  „Nach Arbeitsplätzen“ und „im Dienst … ohne“ rechnen je Block; das Modul Aufgaben bekommt je Block den richtigen Arbeitsplatz.
- **Tagesansicht:** Ein Klick auf den Wochentag zeigt alle Personen untereinander auf einer langen, stundengenauen Zeitleiste. Darunter steht, wie viele
  gleichzeitig anwesend sind (Pausen zählen nicht); nur eine Person oder niemand ist rot.
- Musterwochen und „Vorwoche kopieren“ übernehmen Pausen und Arbeitsplätze. Datenbank-Fassung 9 (Spalten `pausen`, `plaetze`; Schichten zusätzlich `platz`).
- **Nicht geprüft:** auf der VM; nur Tests und lokale Vorschau (Chromium, auch 390 px). Die Prüfung von Ruhezeit und Höchstarbeitszeit rechnet wie bisher mit der Summe der Pausen.

## 0.1.0-beta.17

- Avatare in der Farbe der Person: Hat das verknüpfte Benutzerkonto eine Farbe (Basis ab 0.22.0-beta.160, „Mein Konto → Meine Farbe“), erscheinen die
  Kürzel-Kreise in Team, Akte und Urlaub in dieser Farbe. Mit älterer Basis bleibt alles wie bisher.

## 0.1.0-beta.16

- **Schichten für alle oder nur für eine Person:** Unter Einstellungen → Dienstplan hat jede Schicht das Feld „Gilt für“ (alle oder eine Person), zum
  Beispiel für eigene Arbeitszeiten in Teilzeit. Beim Eintragen im Dienstplan stehen in der Auswahl zuerst die Schichten der Person, darunter die für alle;
  Schichten anderer Personen erscheinen nicht und lassen sich auch nicht eintragen. Bisherige Schichten gelten weiter für alle. Gleiche Namen sind bei
  verschiedenen Personen erlaubt. Höchstens 80 Schichten (bisher 20).
- **Muster über mehrere Wochen:** Eine Musterwoche kann jetzt mehrere Wochen haben, die sich abwechseln (z. B. Früh-/Spätwoche oder ein Wechsel über vier
  Wochen, bis zu 12). Unter dem Plan („Diese Woche als Musterwoche speichern“) hängen Sie die aktuelle Woche als nächste Woche an ein Muster an oder ersetzen
  eine einzelne Woche; so viele Wochen das Muster hat, nach so vielen wiederholt es sich. Auch eine freie Woche lässt sich anhängen. Beim Anwenden wählen
  Sie, für wie viele Wochen eingetragen wird (bis 26) und – bei einem Wechsel – mit welcher Woche begonnen wird; „der Reihe nach“ setzt den bisherigen Lauf
  fort, die Auswahl zeigt, welche Woche gerade an der Reihe ist. Eingetragen wird wie bisher nur in freie, künftige Tage ohne Abwesenheit und Feiertag.
  Unter Einstellungen → Dienstplan steht die Länge des Wechsels, „Letzte Woche entfernen“ kürzt ihn.
- Datenbank-Fassung 8. Nur mit Tests geprüft, nicht auf der VM; für die neuen Felder wurden keine Entwürfe gezeigt.

## 0.1.0-beta.15

- **E-Mail und Handynummer aus dem Benutzerkonto (braucht Basis 0.22.0-beta.158):** Ist eine Akte mit einem Konto in Praxisherz verknüpft, kommen
  E-Mail-Adresse und Handynummer aus dem Konto – die Person pflegt sie selbst unter „Mein Konto“, die Akte zieht beim nächsten Aufruf nach (Handynummer im
  Feld „Telefon“). Die beiden Felder sind in der Akte dann gesperrt und als „aus dem Benutzerkonto“ gekennzeichnet. Solange im Konto nichts hinterlegt ist,
  gilt der Eintrag der Akte und lässt sich dort ändern. Akten ohne Konto und die Anschrift bleiben wie bisher in der Akte.
- **Gehaltsrechner ohne Gewähr:** An jedem Rechner (Akte → Vertrag und Gehalt, Team → Gehalt, Einstellungen → Rechner) steht jetzt ausdrücklich, dass er nur
  eine Hilfe zur Orientierung ist, die Abrechnung des Lohnbüros nicht ersetzt und sich aus den Zahlen kein Anspruch ableiten lässt.
- Zusatzurlaub bei Schwerbehinderung: Der Rechenweg des Jahresurlaubs nennt jetzt die Summe („… dazu 3 Tage Zusatzurlaub – zusammen 21 Tage im Jahr“);
  bisher stand dort nur der Grundurlaub und der Zusatz einzeln. An der Rechnung selbst hat sich nichts geändert.
- Das Modul verlangt in `module.toml` jetzt `personen = "kontakt"`; mit einer älteren Basis lässt es sich nicht installieren.
- **Nicht geprüft:** auf der VM; nur Tests.

## 0.1.0-beta.14

- **Beginn der Berufsjahre berechnen (Akte → Stammdaten, Recht „Akte“):** neuer Ausklappbereich unter den Stammdaten mit zwei Wegen.
  **Aus der Stufe:** Stufe und „in dieser Stufe seit“ eintragen – Praxisherz rechnet die Berufsjahre davor zurück und trägt den Beginn ein
  (Beispiel: Stufe 7 seit 01.06.2026 → Beginn 01.06.2002). **Aus den Abschnitten:** Tabelle mit Tätigkeit im Beruf, Elternzeit, Teilzeit während der Elternzeit,
  Ausbildung, anderer Tätigkeit und Unterbrechung, je mit Von/Bis und „zählt ganz / zur Hälfte / nicht“ (Vorgabe nach dem Manteltarifvertrag: Elternzeit zur Hälfte,
  Teilzeit in der Elternzeit ganz, Ausbildung nicht; je Zeile änderbar). Darunter steht die angerechnete Zeit und der Beginn, der sich ergibt; ein Knopf übernimmt
  ihn in die Stammdaten. Gerechnet wird auf den Tag; überschneiden sich Abschnitte, gilt der höhere Anteil. Datenbank-Fassung 7 (Tabelle `werdegang`).
- **Nicht geprüft:** auf der VM; nur Tests und lokale Vorschau (Chromium, auch 390 px). Die Anrechnung ist nicht rechtlich geprüft (Mutterschutz, Voraussetzung
  „aktives Arbeitsverhältnis“ und Ähnliches entscheiden Sie über „Zählt“). Vorab wurden keine Entwürfe gezeigt.

## 0.1.0-beta.13

- **Praxisurlaub aus den Öffnungszeiten (braucht Basis 0.22.0-beta.156):** Hat eine Schließung der Art „Urlaub“ unter Praxis → Öffnungszeiten den Haken „Bei allen
  Mitarbeitern in diesem Zeitraum Urlaub eintragen“, steht der Zeitraum bei jeder Person als genehmigter Urlaub („Praxisurlaub“) und zählt im Urlaubskonto.
  Gezählt werden nur die Arbeitstage laut Vertrag – bei Teilzeit an einzelnen Tagen also nur diese; der Eintrag reicht vom ersten bis zum letzten Arbeitstag.
  Tage, an denen schon etwas eingetragen ist (krank, Fortbildung, eigener Urlaub), bleiben unberührt. Wer erst im Zeitraum eintritt, bekommt den Urlaub ab dem
  Eintritt. Geplante Dienste dieser Tage fallen weg. Die Person sieht einen Hinweis.
- Wird die Schließung geändert oder gelöscht oder der Haken entfernt, zieht Personal nach: heutige und künftige Tage verschwinden, vergangene bleiben.
  Streicht die Praxisleitung den Praxisurlaub bei einer einzelnen Person (Urlaub → Team bzw. Jahr der Person), kommt er für sie nicht wieder.
- Es wird nicht geprüft, ob die Urlaubstage der Person reichen; das Urlaubskonto kann dadurch ins Minus gehen. Datenbank-Fassung 6 (Spalte `praxis`).
- **Nicht geprüft:** auf der VM und mit echter Basis (Paket `zeiten`); nur Tests. Nicht rechtlich geprüft.

## 0.1.0-beta.12

- **Anträge mit Übersicht (Recht „Urlaub genehmigen“):** Unter „Urlaub → Anträge“ steht zum gewählten Antrag gleich der Monatsplan des Teams – im Monat des
  Antrags, die beantragten Tage orange umrandet, die Zeile der Person hervorgehoben, darunter die Zahl der Anwesenden. Über „Jahr (Name)“ sehen Sie stattdessen
  das ganze Jahr der Person mit den markierten Tagen. Das Kalender-Symbol an jedem Antrag zeigt diesen Antrag im Plan; ohne Auswahl ist der älteste offene gewählt.
  In Monat und Jahr lässt sich blättern, der Antrag bleibt gewählt.
- **Nicht geprüft:** auf der VM; nur Tests und lokale Vorschau (Chromium, auch 390 px). Vorab wurden keine Entwürfe gezeigt.

## 0.1.0-beta.11

- **Urlaub bei Teilzeit automatisch umrechnen:** Im Vertragsstand tragen Sie den Urlaub der vollen Woche ein (zum Beispiel 29 Tage) und setzen den Haken
  „Urlaubstage gelten für die 5-Tage-Woche – bei weniger Arbeitstagen umrechnen“. Praxisherz rechnet dann Tage × Arbeitstage ÷ 5 (29 Tage bei 3 Arbeitstagen = 17,4).
  Der Rechenweg steht beim Vertrag. Bestehende Vertragsstände bleiben unverändert (ohne Haken zählen die Tage wie eingetragen).
- **Rundung:** Einstellungen → Urlaub → „Bruchteile von Urlaubstagen“. Vorgabe nach § 5 Abs. 2 Bundesurlaubsgesetz: ab einem halben Tag wird aufgerundet,
  kleinere Bruchteile bleiben stehen. Wahlweise „darunter abrunden“ (wenn Tarif- oder Arbeitsvertrag das vorsieht) oder „nicht runden“.
  **Geändert:** Bei angefangenen Jahren (Eintritt, Austritt, Vertragswechsel) wurde bisher immer auf halbe Tage aufgerundet; jetzt gilt auch dort diese Regel.
- **Zusatzurlaub ab Alter:** Ab dem Kalenderjahr, in dem jemand das eingestellte Alter erreicht (Vorgabe 55 Jahre, 2 Tage; 0 = keiner), kommen die Zusatztage
  vor dem Umrechnen dazu. Gilt für Vertragsstände mit dem Haken; das Geburtsdatum muss in den Stammdaten stehen.
- **Zusatzurlaub bei Schwerbehinderung:** neues Feld im Vertragsstand (Tage bei 5 Arbeitstagen, gesetzlich 5); wird auf die Arbeitstage umgerechnet.
- Datenbank 5. **Nicht geprüft:** auf der VM; die Regeln sind nicht rechtlich geprüft (Tarifvertrag und Arbeitsvertrag können abweichen).

## 0.1.0-beta.10

- **Freizeitausgleich (FZA) beantragen:** Die Art „Überstunden-Ausgleich“ heißt jetzt „Freizeitausgleich (FZA)“ und steht im Antrag immer zur Wahl – auch wenn
  das Stundenkonto der Praxis nicht eingeschaltet ist. Der Knopf im Monatsplan heißt „Urlaub oder FZA beantragen“.
- **Letzter Tag folgt dem ersten:** Sobald der erste Tag eingetragen ist, steht im Feld „Letzter Tag“ dasselbe Datum; es lässt sich danach frei ändern.
- **Kalender im Antrag:** Unter den Feldern stehen zwei Monate. Der erste Klick setzt den ersten Tag, der zweite den letzten; der Zeitraum dazwischen ist farbig
  markiert, darüber steht die Dauer in Kalendertagen. Wochenenden, Feiertage und Schließtage der Praxis sind hinterlegt. Ohne Skript bleiben die Datumsfelder.
- **Nicht geprüft:** auf der VM; nur in der lokalen Vorschau (Chromium, auch 390 px). Für den Kalender wurden vorab keine Entwürfe gezeigt.

## 0.1.0-beta.9

- **Dokumente der Personalakte umbenennen und einordnen:** Der Stift neben einem Dokument öffnet Titel und Art (Arbeitsvertrag, Zeugnisse, Zertifikate, Pflichtnachweise,
  Erklärungen, Abmahnung, Sonstiges) zum Ändern; die Datei bleibt. Die Änderung steht im Verlauf der Akte. Recht „akte“.
- **Nicht geprüft:** auf der VM.

## 0.1.0-beta.8

- Beschreibung des Moduls (`README.md`): Bilder von Zeiterfassung, Urlaub und Dienstplan eingebunden; Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.7

- **Warnung beim Bestätigen eines Tauschs:** Unter Dienstplan → Tausch sieht die Praxisleitung bei einem zugesagten Tausch, wenn die übernehmende Person damit die Ruhezeit oder die
  Höchstarbeitszeit (Tag oder Woche) nicht einhält – gerechnet, als wäre der Tausch schon bestätigt. „Bestätigen“ fragt dann nach; gesperrt wird nichts.
- **Nicht geprüft:** auf der VM; nicht arbeitsrechtlich geprüft.

## 0.1.0-beta.6

- **Dienstplan prüft Ruhezeit und Höchstarbeitszeit:** Die Praxisleitung sieht im Wochenplan eine rote Marke am Tag und darunter die Liste „Arbeitszeit prüfen“, wenn zwischen zwei
  Arbeitstagen weniger als 11 Stunden Ruhe liegen (auch zum Sonntag davor und zum Montag danach), mehr als 10 Stunden Arbeitszeit an einem Tag (ohne Pausen) oder mehr als 48 Stunden
  in der Woche geplant sind. Unter 18 Jahren gelten 12 Stunden Ruhe, 8 Stunden am Tag und 40 Stunden in der Woche. Der Hinweis steht auch in der Karte des Tages; vor dem
  Veröffentlichen fragt der Plan nach. Er warnt nur und sperrt nicht – Ausnahmen entscheiden Sie selbst.
- **Zeitkorrektur: Vorgabe „laufende Woche“.** Eigene Korrekturen und Nachträge gelten ab Montag der laufenden Woche sofort, ältere brauchen die Freigabe. Bisher war die Vorgabe „nie“.
  Wer die Regel in den Einstellungen schon gespeichert hat, behält seine Wahl.
- **Nicht geprüft:** auf der VM; nicht arbeitsrechtlich geprüft (die Grenzen sind die allgemeinen Werte, keine Ausnahmen aus Tarifvertrag, keine Pausen- oder Wochenendregeln).

## 0.1.0-beta.5

Stufe 4 von 4: **Dienstplan**. Dazu: Korrekturen eigener Zeiten brauchen jetzt eine Freigabe.

- **Seite „Dienstplan“** für alle: die Woche nach Personen (Dienste mit Uhrzeit und Arbeitsplatz, Urlaub und andere Abwesenheiten, Stunden laut Plan neben dem Soll, Besetzung je Tag
  mit fehlenden Arbeitsplätzen) und umschaltbar nach Arbeitsplätzen. Mitarbeiter sehen nur veröffentlichte Wochen, oben ihre eigenen nächsten Dienste.
- **Dienste eintragen** (neues Recht „Dienstplan schreiben, veröffentlichen und Tausch bestätigen“): je Person und Tag bis zu drei Dienste, als Schicht (Vorlage mit Uhrzeit und Pause)
  oder mit freier Uhrzeit, mit Arbeitsplatz. Nicht an Tagen mit genehmigter ganztägiger Abwesenheit; wird später Urlaub genehmigt, entfallen die Dienste dieser Tage.
- **Entwurf und Veröffentlichen:** Eine Woche ist ein Entwurf, bis Sie sie veröffentlichen. Danach sehen die Mitarbeiter sie; neue und geänderte Wochen stehen als Hinweis auf der Startseite.
- **Vorwoche kopieren und Musterwochen:** Mehrere Musterwochen mit Namen (z. B. „Normal“ und „Unterbesetzt“ für eine Person weniger) aus einer Woche speichern, beim Anwenden auswählen,
  unter Einstellungen → Dienstplan löschen. Beides füllt nur freie Tage ab heute und lässt Feiertage und Abwesenheiten aus.
- **Tauschwunsch:** Eigene Dienste zum Tausch anbieten (an alle oder eine Person), eine Kollegin übernimmt, die Praxisleitung bestätigt. Erst dann wechselt der Dienst.
- **Feste Stunden je Wochentag** im Vertragsstand (z. B. Mo 8, Di 6; die Summe muss die Wochenstunden ergeben). Daraus kommen Arbeitstage, Soll je Tag, Urlaubstage und Stundenkonto.
  Das Soll richtet sich immer nach dem Vertrag, nie nach dem Plan: Ein getauschter Dienst ändert das Wochensoll nicht.
- **Arbeitsplätze aus dem Modul Aufgaben** (ab Aufgaben 0.1.0-beta.23, neuer Austauschordner): Der im veröffentlichten Dienstplan eingetragene Platz gilt dort als Arbeitsplatz des Tages.
  Ohne das Modul Aufgaben gibt es Dienste ohne Arbeitsplatz.
- **Korrektur eigener Zeiten nur mit Freigabe:** Wer das Recht „Arbeitszeiten aller sehen, korrigieren, Korrekturen freigeben“ nicht hat, beantragt Korrektur, Nachtrag oder Streichen.
  Die Zeit ändert sich erst mit der Freigabe (Team → Zeiten, Karte „Korrekturen zur Freigabe“, Hinweis auf der Startseite); abgelehnt wird mit freiwilliger Bemerkung. Niemand gibt die
  eigene Korrektur frei. Im Protokoll stehen Antragsteller, Grund und wer freigegeben hat. Für die Freigabe gibt es kein eigenes Recht: Sie gehört zum vorhandenen Recht für die Zeiten des Teams.
- **Regel einstellbar** (Einstellungen → Zeiterfassung, „Eigene Korrektur gilt ohne Freigabe“): nie (Vorgabe), am selben Tag, in der laufenden Woche, im laufenden Monat oder immer.
  Alles Ältere – bis zum vorigen Monat – wird ein Antrag.
- Datenbank Fassung 4.
- **Nicht geprüft:** auf der VM; der Austauschordner mit dem Modul Aufgaben mit echter Basis (nur in Tests und in der Vorschau); nicht arbeitsrechtlich geprüft (z. B. Ruhezeiten und
  Höchstarbeitszeit prüft der Dienstplan nicht, Ankündigungsfristen für Dienstpläne ebenso wenig).

## 0.1.0-beta.4

Stufe 3 von 4: **Urlaub, Abwesenheiten und Stundenkonto**. Der Dienstplan folgt.

- **Seite „Urlaub“** für alle: Monatsplan des Teams (Personen × Tage, mit Feiertagen, Schließtagen der Praxis und der Zahl der Anwesenden), „Mein Jahr“ als Jahreskalender
  (freien Tag antippen = ab diesem Tag beantragen; roter Punkt = es wird eng im Team) und die eigenen Urlaubstage als Kacheln (Anspruch, Rest aus dem Vorjahr, genommen und geplant, noch frei).
- **Antrag und Genehmigung:** Mitarbeiter beantragen Urlaub, Überstunden-Ausgleich oder Fortbildung, auch halbe Tage. Mit dem neuen Recht „Urlaub genehmigen, Abwesenheiten und Stundenkonten führen“ (`urlaub`) genehmigt oder lehnt die
  Praxisleitung ab (mit freiwilliger Antwort); am Antrag steht, wer gleichzeitig fehlt und wie viele mindestens anwesend sind. Neue Anträge kommen auf Wunsch per E-Mail an die Adressen
  unter „Erinnerungen“ (ohne die Notiz); das Ergebnis sieht die Person als Hinweis auf der Startseite und auf der Urlaubsseite.
- **Abwesenheiten:** Die Praxisleitung trägt Krank, Fortbildung, Berufsschule, Urlaub und Ausgleich für alle ein (gilt sofort). Bei „Krank“ wird nie ein Grund gespeichert, es steht nicht
  im Verlauf der Akte, und andere sehen im Plan außer bei Urlaub nur „abwesend“.
- **Urlaubskonto je Jahr:** Anspruch aus dem Vertragsstand (je vollem Monat ein Zwölftel, auf halbe Tage aufgerundet; Vertragswechsel im Jahr anteilig), Rest aus dem Vorjahr automatisch
  oder von Hand, Verfall des Rests an einem einstellbaren Tag (Vorgabe 31.03.), Korrektur in Tagen (z. B. Sonderurlaub). Übersicht aller Konten für die Praxisleitung.
- **Arbeitstage im Vertragsstand:** Wochentage als Haken (Mo–So). Danach zählen Urlaubstage und das Soll; ohne Auswahl gelten die ersten Tage ab Montag. Feiertage zählen nie als Urlaubstag.
- **Stundenkonto** (Einstellung „führen ab“): gestempelte Zeit gegen das Soll (Wochenstunden geteilt durch die Arbeitstage) je Monat mit laufendem Stand. Feiertage, Urlaub, Krankheit,
  Fortbildung und Berufsschule senken das Soll, ein Überstunden-Ausgleich nicht. Startwert, Auszahlung und Korrektur sind Buchungen mit Grund (Praxisleitung).
- **Feiertage und Schließtage** kommen aus Praxis → Öffnungszeiten (neue freiwillige Verbindung `zeiten`); das Modul merkt sie sich, damit auch vergangene Monate stimmen.
  Ohne gewähltes Bundesland dort kennt das Modul keine Feiertage (Hinweis in den Einstellungen).
- Einstellungen → „Urlaub und Stundenkonto“: Verfallstag, erstes vollständig geführtes Jahr, Mindestbesetzung (rote Zahl im Plan), Stichtag des Stundenkontos, E-Mail bei Anträgen.
- Datenbank Fassung 3.
- Farben nur noch aus den festen Stufen der Basis (aus der gleichzeitig entstandenen Fassung 0.1.0-beta.2 des Zweigs übernommen).
- **Nicht geprüft:** auf der VM; mit echter Verbindung zu den Öffnungszeiten der Basis (nur nachgestellt); E-Mail-Versand echt. Die Regeln (Anspruch, Verfall, Soll, Stundenkonto) sind
  nicht arbeitsrechtlich geprüft und bilden Sonderfälle (z. B. voller Anspruch nach sechs Monaten, Langzeitkranke, unterschiedlich lange Arbeitstage) nicht ab – dafür gibt es die Korrektur.

## 0.1.0-beta.3

- **Fehler behoben:** „Neues Gespräch“ in einer Akte öffnete das Formular für eine neue Akte. Jetzt öffnet sich das Gespräch.
- **Gesprächsvorlagen:** Nach „Neues Gespräch“ wählen Sie die Art (Jahres-, Probezeit-, Feedback-, Gehalts-, Rückkehr-, Kritik-, Ausbildungsgespräch oder leeres Blatt).
  Jede Vorlage bringt Leitfragen für den Inhalt und ein Gerüst für die Vereinbarungen mit; Jahres- und Ausbildungsgespräch schlagen das Datum des nächsten Gesprächs vor.
  Alles bleibt frei änderbar. Die Leitfragen sind Vorschläge, nicht arbeitsrechtlich geprüft.
- Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.2

Stufe 2 von 4: **Zeiterfassung**. Urlaub und Dienstplan folgen. Braucht die Basis ab 0.22.0-beta.128.

- **Meine Zeit** (neue Startseite, Entwurf A): große Stempeluhr mit Kommen, Pause, Pause beenden und Gehen; daneben „Heute“ und „Meine Woche“ mit Ist und Soll aus dem Vertragsstand;
  darunter die eigenen Zeiten des Monats, der Vertrag und was ansteht.
- **Nachfragen statt Automatik:** Nach der Anmeldung fragt Praxisherz „Arbeitsbeginn jetzt stempeln?“ (einmal am Tag), beim Abmelden „Arbeitsende jetzt stempeln?“. Beides ist abschaltbar.
- **Umkleidezeit pauschal** für Kommen und Gehen einstellbar (0 bis 30 Minuten). Die gestempelte Uhrzeit bleibt zusätzlich gespeichert.
- **Pausen** werden gestempelt. Fehlt die Pflichtpause (über 6 Stunden 30 Minuten, über 9 Stunden 45 Minuten; unter 18 Jahren 30 Minuten nach 4,5 und 60 Minuten nach 6 Stunden),
  ergänzt Praxisherz sie und markiert den Tag – nie unter die Grenze, ab der die Pause nötig ist. Als Pause zählen nur Abschnitte ab 15 Minuten; die Mittagsunterbrechung zwischen zwei
  Anwesenheiten zählt mit. Die Praxisleitung kann für einen Tag festhalten, dass durchgearbeitet wurde (bleibt markiert).
- **Warnungen:** kurz vor und über 10 Stunden am Tag (unter 18: 8 Stunden), fällige Pause, Ruhezeit unter 11 Stunden, über 48 Stunden in der Woche, fehlende Abmeldung
  (auch als Hinweis auf der Startseite von Praxisherz).
- **Korrigieren und Nachtragen nur mit Grund:** Jede Änderung steht mit Fassung vorher und nachher, Name, Zeit und Grund im Protokoll; der Augenblick des Stempelns wird nie überschrieben,
  gestrichene Einträge bleiben erhalten. Mitarbeiter dürfen eigene Zeiten des laufenden und des vorigen Monats ändern (abschaltbar), die Praxisleitung alle.
- **Team → Zeiten** (neues Recht „Arbeitszeiten aller sehen, korrigieren und auswerten“): wer ist da, heute, Woche gegen Soll, Monat, Tage zum Prüfen; Reiter „Zeiten“ in der Akte.
  **Monat als Tabelle (CSV)** für das Lohnbüro, auch für die eigenen Zeiten.
- **Chip-Leser vorbereitet:** Seite „Terminal“ für einen Rechner am Eingang (neues Recht „Stempel-Terminal bedienen“); ein Lesegerät, das sich wie eine Tastatur verhält, stempelt je nach Stand
  Kommen, Gehen oder Pause beenden. Chips ordnet man in der Akte zu; gespeichert wird nur ein Prüfwert.
- **Behoben:** Unter „Konto in Praxisherz“ stehen jetzt alle aktiven Konten zur Wahl, nicht nur die mit einem Recht in diesem Modul (Konten ohne Recht sind gekennzeichnet).
- Noch nicht enthalten: Stundenkonto/Saldo über Wochen (kommt mit Urlaub und Feiertagen in Stufe 3). Die Zeiten werden nicht automatisch gelöscht (das Arbeitszeitgesetz verlangt mindestens zwei Jahre).
- Datenbank-Fassung 2. Mit Tests und im Browser (lokale Vorschau) geprüft; **nicht auf der VM und nicht mit einem echten Chip-Leser**. Die Regeln folgen dem Arbeitszeitgesetz und dem
  Jugendarbeitsschutzgesetz nach bestem Wissen, sind aber nicht rechtlich geprüft.

## 0.1.0-beta.1

Erste Fassung (Stufe 1 von 4: Akte und Gehalt). Zeiterfassung, Urlaub und Dienstplan folgen in den nächsten Fassungen.

- **Team:** Liste links, rechts die Personalakte mit Reitern Stammdaten | Vertrag und Gehalt | Gespräche | Fortbildungen | Dokumente | Verlauf.
  Eine Akte lässt sich mit einem Konto von Praxisherz verknüpfen; die Person sieht dann unter „Mein Bereich“ ihre eigenen Daten.
- **Vertragsstände mit „gültig ab“:** Wochenstunden, Arbeitstage, Urlaubstage, Tätigkeitsgruppe oder frei vereinbartes Gehalt – Stunden erhöhen oder senken bleibt im Verlauf sichtbar,
  auch künftige Stände lassen sich vorab eintragen.
- **Gehalt nach Tarif:** Vorgabe ist der Tarifvertrag für Medizinische Fachangestellte (Gehaltstabelle ab 01.01.2026, Tätigkeitsgruppen I–VI, Berufsjahrstufen, Ausbildungsvergütung).
  Das Modul zeigt Berufsjahr, Stufe, Monatsgehalt bei Teilzeit und **wann die nächste Stufe beginnt** (mit Betrag). Neue Tarifabschlüsse trägt man unter Einstellungen als neue Fassung ein
  (Helfer „alle Beträge um … % erhöhen“); frühere Fassungen bleiben für Rückblicke erhalten.
- **Rechner:** Stundenlohn mit Urlaub, ohne Urlaub und je anwesender Stunde (ohne Urlaub und Feiertage, mit Sonderzahlung), Sonderzahlung (Weihnachtsgeld) nach Tarif
  (erstes Jahr / danach, Wartezeit, anteilig nach Monaten), Jahresgehalt und Kosten für die Praxis mit pauschalen Arbeitgeberanteilen.
- **Gehalt und Kosten:** Übersicht über alle – Stellen in Vollzeit, Gehälter, Sonderzahlung, Kosten im Monat und Jahr.
- **Fortbildungen und Nachweise:** Arten mit Auffrischung (z. B. NäPA alle 3 Jahre, Strahlenschutz alle 5 Jahre, jährliche Unterweisungen, Masernschutz); die Liste ist änderbar.
  Fehlendes und Fälliges steht in den Fristen.
- **Mitarbeitergespräche** mit Inhalt, Vereinbarungen und Termin des nächsten Gesprächs; der Inhalt liegt verschlüsselt in der Datenbank.
- **Dokumente** je Akte als PDF (Vertrag, Zeugnis, Zertifikat …), höchstens 7 MB.
- **Fristen:** Probezeit, Befristung, letzter Arbeitstag, Jubiläum, nächste Stufe, neuer Vertragsstand, Auffrischungen, Gespräche und eigene Fristen – nach Datum, Überfälliges rot.
  Auf Wunsch einmal am Tag per E-Mail an die Praxisleitung (ohne Gehalt und ohne Gesprächsinhalte), dazu Hinweise auf der Startseite von Praxisherz.
- **Rechte getrennt:** eigener Bereich (für die MFA vorgewählt), Akten, Gehalt, Gespräche, Fortbildungen. Ohne das Recht „Gehalt“ erscheint nirgends ein Betrag.
- **Datensparsam:** keine Bankverbindung, Steuer- oder Sozialversicherungsnummer; der Verlauf nennt, wer was geändert oder geöffnet hat, aber keine Inhalte.

Stand der Prüfung: mit Tests und im Browser (lokale Vorschau mit erfundenen Daten, auch bei 390 px) geprüft; **nicht auf der VM**, E-Mail-Versand nur bis zum Auftrag im Ausgang der Basis.
Die Tarifzahlen stammen aus öffentlich zugänglichen Auszügen und sind **nicht am Vertragstext geprüft** – bitte einmal mit dem Tarifvertrag der eigenen Ärztekammer vergleichen
(Einstellungen → Tarif). Der Rechner ersetzt nicht die Abrechnung des Lohnbüros (Elternzeit, Krankheit, Rückzahlung der Sonderzahlung sind nicht berücksichtigt).
