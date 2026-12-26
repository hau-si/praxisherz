# Release-Notizen Sono (Modul `sono`)

## 0.1.0-beta.66

- „In die Akte“, Schnellstart und Bilder übernehmen nennen jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 0.1.0-beta.65

- Nur die Beschreibung: Auf neuen Servern sind die Ports 11112 und 11113 für private Netze schon offen.

## 0.1.0-beta.64

- **Bitte nach dem Update am Sonogerät prüfen:** Warteliste und Bildempfang nehmen nur noch eingerichtete Geräte an. Der Gerätename am Sonogerät muss mit Einstellungen → Geräte übereinstimmen. Tragen Sie dort auch die IP-Adresse ein; dann gilt nur diese. „Zuletzt kam das Gerät von …“ hilft dabei.
- Berichtigen Sie ein Gerät in den Einstellungen, gilt das sofort, auch wenn es vorher oft abgewiesen wurde.
- Bilder werden einer Untersuchung nur zugeordnet, wenn die Patientennummer passt.
- Neue Geräte bekommen einen zufälligen Servernamen, vorhandene behalten ihren.
- Meldet sich ein Gerät nicht mehr, endet die Verbindung nach 10 Minuten. Je Gerät sind acht Verbindungen gleichzeitig möglich. Bei fast voller Festplatte nimmt der Dienst keine Bilder mehr an.
- Bilder und Clips lädt der Browser erst nach erneuter Prüfung von Anmeldung und Recht.
- Datenbank Fassung 13. Nicht mit einem echten Gerät oder auf der VM geprüft.

## 0.1.0-beta.63

- **Kontrolltermin geben:** Steht im abgeschlossenen Befund eine Kontrolle, öffnet ein Klick den Kalender mit Patient und Wunschzeit. Der Kalender merkt sich die Terminart je Untersuchung.
- **An die Kasse:** Haken Sie unter „Bausteine“ einmal an, welche Leistungen für Selbstzahler dazugehören. Am Befund genügt dann ein Klick.
- Das Lebenszeichen des Empfangsdienstes liegt im Arbeitsspeicher statt auf der Platte. Bilder und Warteliste sind unverändert.
- Braucht Kalender ab 0.1.0-beta.10 und Kasse ab 2.3.4-beta.168. Nicht mit einem Sonogerät oder auf der VM geprüft.

## 0.1.0-beta.62

- Einstellungen und der Stand des Bilderdienstes werden nur noch bei einer Änderung geschrieben, der Stand spätestens alle 30 Sekunden. Nicht auf der VM geprüft.

## 0.1.0-beta.61

- **Nichts doppelt in T2med:** Solange unklar ist, ob ein Befund angekommen ist, steht dort „Steht der Eintrag in T2med?“ statt „In die Akte“. Diagnosen und Procedere werden dabei nicht doppelt gemerkt.
- Hinweise nennen den Reiter „Drittanbieter“ statt der alten Bezeichnung.
- Datenbank Fassung 12. Braucht die Basis ab 0.22.0-beta.493. Nicht mit echtem T2med oder auf der VM geprüft.

## 0.1.0-beta.60

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.

## 0.1.0-beta.59

- Lange Auswahlen in den Einstellungen ganz lesbar; Muster-Befund mit dem Geburtsdatum der übrigen Beispiele.

## 0.1.0-beta.58

- „Kasse“ oder „Privat“ ist laut Verzeichnis vorgewählt (HZV wie Kasse), ein Klick ändert es.
- Voruntersuchungen einer anderen Person hinter derselben Patientennummer erscheinen nicht mehr.

## 0.1.0-beta.57

- **Kontrolle mit einem Klick:** Unter dem Procedere stehen „6 Wochen“ bis „2 Jahre“. Ein Klick trägt die Kontrolle ein oder tauscht den Abstand.
- **Kontrolle kommt auf die Recall-Liste:** Beim Abschluss wird sie von selbst vorgemerkt, erinnert wird vier Wochen vorher. Je Untersuchung und in den Einstellungen abschaltbar.
  Verschickt wird erst nach einem Klick im Recall und nur mit Einwilligung.
- Vorgänge mit Tag, Woche, Monat, Jahr wie in der Kasse; Einstellungen nach Thema geordnet.
- Datenbankfassung 11. Nach dem Update einmal den Installer laufen lassen (siehe Basis 0.22.0-beta.478).

## 0.1.0-beta.56

- Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.55

- Organsymbole über dem Befund: Ein Klick, zum Beispiel auf die Leber, öffnet deren Bausteine direkt darunter, Auffälliges steht zuerst. Organe
  mit auffälligem Befund sind gelb. Gibt es bei Abdomen und Nieren/Harnwegen.
- Neuer Abschnitt „Darm“ in der Sonographie des Abdomens. Wer eigene Bausteine für das Abdomen hat, bekommt ihn dazu.
- Die Patientennummer steht nicht mehr im Befund-PDF.
- Braucht Basis 0.22.0-beta.466 (Symbole). Bausteine und Diagnosen zum Darm sind nicht fachlich geprüft.

## 0.1.0-beta.54

- Neue Patienten aus einem Aufruf aus T2med oder von Hand mit Patientennummer stehen gleich im Verzeichnis (neue Verbindung „Verzeichnis“). Braucht Basis 0.22.0-beta.455.

## 0.1.0-beta.53

- Geschlecht aus dem Verzeichnis: Prostata oder Uterus erscheinen auch ohne Aufruf aus T2med passend.

## 0.1.0-beta.52

- Patientenübersicht: Warteliste, fehlende Befunde und frühere Untersuchungen des Patienten.

## 0.1.0-beta.51

- Offene Untersuchungen in der Patientenkarte.

## 0.1.0-beta.50

- Listen, Bausteine, Neue Untersuchung, Vorgänge und Einstellungen angeglichen; die Aufteilung der Befundseite bleibt. Tabellen sind am Handy
  lesbar.
- Patientenkarte zeigt Nachname und Vorname, Namenszusätze wie „von der“ gehören zum Nachnamen.

## 0.1.0-beta.49

- Gemeinsame Gestaltung der Basis übernommen (Symbole in den Einstellungen, Knöpfe und Reiter).

## 0.1.0-beta.48

- Neue Befundseite: kurze Übersicht, Knöpfe oben. Oben eine Leiste, die beim Scrollen stehen bleibt: Untersuchungsart, „Alles normal“, PDF, „In die
  Akte“, „Akte und nächste“ (überträgt und öffnet die nächste offene Untersuchung; bei einem Fehler bleibt die Seite stehen).
- Je Organ eine Zeile mit Kurztext und Messwert, ein Klick zeigt Bausteine, freien Text und Herde.
- Bilder: bis sechs als Streifen über dem Befund, ab sieben als Spalte daneben, wenn genug Platz ist (etwa ab 1400 Pixel Fensterbreite), sonst als
  Streifen.
- Herde (Knoten, Zysten, Raumforderungen usw.) mit Lage, drei Maßen, Volumen und Vergleich zur Voruntersuchung. Zentimeter werden umgerechnet,
  ungewöhnliche und nicht lesbare Maße nachgefragt.
- TIRADS-Rechner für Schilddrüsenknoten (Vorgabe aus, Einstellungen → TIRADS-Rechner): schlägt Stufe und Vorgehen vor, beides kommt erst mit
  „Übernehmen“ in den Befund und muss nach Änderungen neu übernommen werden.
- Das Procedere ist nie vorbelegt; Vorschläge werden angehängt, eigener Text bleibt.
- Eigene Zusätze in der Beurteilung bleiben; nennt der Text noch frühere Maße oder eine frühere Stufe, wird vor dem Übertragen nachgefragt.
- Eingaben während des Speicherns gehen nicht verloren; ist derselbe Befund in zwei Fenstern offen, überschreibt das ältere nichts.
- Nicht mit echtem T2med, Sonogerät oder auf der VM geprüft. TIRADS-Regeln nicht am Wortlaut der Leitlinien geprüft.

## 0.1.0-beta.47

- Befunde gehen nach Ablauf des Aufrufs ersatzweise über den Device Flow oder per GDT in die Akte, per GDT nur an den PC, an dem Sie arbeiten. Die
  Untersuchung zeigt den Weg und was dabei fehlt (kodierte Diagnosen, Bilder als eigenes Dokument). Dauerdiagnosen, die per GDT nur als Text
  ankamen, schreibt die nächste Übertragung über FHIR kodiert nach, wenn sie dort wieder im Befund stehen. Lehnt T2med die zusätzlichen Bilder ab,
  wird der Befund trotzdem übertragen.

## 0.1.0-beta.46

- sprechendere Hinweise; offene Befunde gelten jetzt als „zu tun“; Auskunft mit allen Löschfristen.

## 0.1.0-beta.45

- Schalter „ohne Akte“ entfällt; eine geöffnete Untersuchung wählt ihren Patienten für den Tab; am Tablet eine Spalte mit lesbarer Patientenkarte
  oben; Etikett „Verzeichnis“, Hinweise mit Link zum Feld.
- **Keine verlorenen Bilder bei voller Festplatte:** Kann der Server gerade nicht speichern oder fehlt ein Wandelprogramm, bleiben empfangene Bilder
  liegen und werden von selbst erneut verarbeitet; die Einstellungen zeigen einen Hinweis. Nicht lesbare Dateien bleiben 30 Tage im Ordner „fehler“.
  Reste abgebrochener Übernahmen verschwinden nach einem Tag. Filme werden mit niedriger Priorität gewandelt. Nicht am Gerät geprüft.
- Bausteine und Abschnitte am Griff ordnen, auch mit dem Finger und mit „Rückgängig“; Link zur Einrichtung, wenn noch kein Sonogerät angelegt ist;
  „Wieder öffnen“ mit dem Rückgängig-Symbol. Nur Tests und Chromium, nicht auf der VM.

## 0.1.0-beta.44

- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten).
- **Kleinigkeiten in der Liste und der Befundkarte** (Durchsicht aller Module, Auftrag des Nutzers 19.12.2026): Die Marken „Am Gerät“ und „Bilder da“ brechen nicht mehr um, das Suchfeld heißt „Name oder Nummer suchen“ (Eingabetaste sucht weiter in allen), das Symbol am Knopf „Normalbefund“ hat Abstand (Basis ab 0.22.0-beta.383). Nur Tests und Vorschau.

## 0.1.0-beta.43

- **„Neue Untersuchung“ als rundes „+“ im Spaltenkopf** (`#so-plus`, Wahl des Nutzers 19.12.2026: Entwurf A, in allen Modulen gleich; Basis ab 0.22.0-beta.379) statt des breiten Knopfs über der Liste. Nur Tests und Vorschau.

## 0.1.0-beta.42

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient aus GDT von einem anderen Modul übernehmen und weitergeben (wie Signatur); eine FHIR-Übergabe trägt den Patienten mit, damit ein Modul mit Weg GDT ihn übernehmen kann. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.1.0-beta.41

- Hinweise „PC nicht als Arbeitsplatz erkannt“ verweisen auf die Erkennung über den Agent (Basis beta.337) statt auf die Auswahl von Hand.

## 0.1.0-beta.40

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.39

- **Einstieg „Sono: Archiv des Patienten“ entfernt** (`aktion=sono-archiv`, Wunsch des Nutzers 16.12.2026): Das Archiv öffnet der Knopf auf „Neue Untersuchung“ nach dem Aufruf „Sono“. Nicht mit T2med geprüft.

## 0.1.0-beta.38

- **Knopf „Archiv des Patienten“** auf der Seite „Neue Untersuchung“, wenn ein Patient gewählt ist (`Ansicht::archivZiel`, auch für den Aufruf „Archiv“). Auf dem GDT-Weg gibt es dafür kein eigenes Gerät mehr, „Sono“ genügt (Wunsch des Nutzers 16.12.2026). Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.37

- **GDT-Weg zu T2med:** Steht Sono auf GDT, öffnen die GDT-Geräte in T2med Sono mit dem Patienten (`Start::ausGdt`). Beim Abschließen geht der Befund (Text mit Diagnosen und Procedere als Zeilen, PDF als Anhang) als GDT-Ergebnis zurück (`Uebertragung::gdtSenden`). Diagnosen gehen bei GDT nur als Text, nicht als eigene Diagnose in T2med.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.36

- **Aufruf aus T2med über `praxisherz://?aktion=sono`, `sono-archiv` und `sono-schnell-1` bis `-3` (Rückmeldung von T2med vom 15.12.2026)** statt eigener Schemata; Bezeichnungen der Schnellstarts neutral. Braucht Basis 0.22.0-beta.316. Nur mit Tests geprüft.

## 0.1.0-beta.35

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Untersuchungen mit einem Patienten aus dem Telefonbuch merken die Quelle (`quelle = telefonbuch`, Feld `pquelle` beim Anlegen) und zeigen die blaue Karte „Telefonbuch“; mit Patientennummer öffnet ein Klick die Akte – auch bei Patienten von Hand. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 0.1.0-beta.34

- **Übergangscode entfernt (Auftrag des Nutzers 12.12.2026):** Die frühere Einstellung `akte_tiff` wird nicht mehr bei jedem Aufruf gelesen; die Datenbank-Migration (DB 7) übernimmt sie einmal als „Bilder zusätzlich als TIFF“ und löscht sie. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.33

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-sono` (vorher `ks-sono`), Datenordner `/var/lib/praxisherz/sono`, Dienste `praxisherz-sono-…`, Programm unter `/opt/praxisherz/sono`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.32

- **Löschen nur noch in der Befundkarte (Wunsch des Nutzers 11.12.2026):** Der rote Löschknopf mit Rückfrage steht unten in der Befundkarte neben „PDF ansehen“ (offene wie fertige Befunde; „Von der Warteliste nehmen“ ebenso dort). In der Patientenkarte oben gibt es wie in den anderen Modulen nur noch „Patient entfernen“: Der Patient verschwindet aus der Ansicht und aus dem Tab, die Untersuchung bleibt.
- Nur in der Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.31

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Zeiten in der Liste „heute 14:30“ / „gestern 14:30“ / „03.12. 14:30“ wie in allen Modulen (vorher „14:30 Uhr“ und Datum); Zeitraum-Reiter der Vorgänge mit `aria-current`; Warnungen (kein Gerät, fehlgeschlagene Übertragung) als `p.error`; „Abbrechen“ statt „Schließen“ im Geräteformular; Rückfrage „Zurück zur mitgelieferten Fassung“ als `data-frage`; Suchfeld „Name, Nummer oder Geburtsdatum suchen“. Nicht am Gerät, nicht auf der VM.

## 0.1.0-beta.30

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Auf der Startseite und bei „Neue Untersuchung“ ohne Patienten aus T2med dieselbe Auswahl wie in den anderen Modulen (Telefonbuch oder von Hand); die Wahl öffnet „Neue Untersuchung“ mit Name, Geburtsdatum und Patientennummer – damit klappt die Ablage „ohne Akte“.
- Abstand unter der Patientenkarte behoben (die lange Liste links streckte die obere Zeile).
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.29

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Warten auf Bilder: Die offene Untersuchung fragt alle 8 s nur noch nach der Zahl der Bilder (`GET /sono/bilder-zahl?id=`, `Studien::bilderZahl`) statt die ganze Seite mit Befund und PDF-Vorschau neu zu bauen.
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.28

- **Sicherer (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Stand beim Zurückholen von Bildern (`/sono/holen-stand`) nur noch per POST mit Marke (sammelt Geholtes ein, schreibt also); fragt nicht im Hintergrund-Tab und zeigt Fehler des Servers an.
- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Meldungen nach „Untersuchungsart ändern“ und „Wieder öffnen“.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.27

- Austauschordner mit Telefon (Patient des Tabs auch im Telefon, Basis 0.22.0-beta.257 nötig – ältere Basis lehnt mehr als fünf Austauschordner ab). Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.26

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** Kasse/Privat und Seite der Leistung werden wie bei der letzten Untersuchung derselben Art vorbelegt
  (Ziffern aus der heutigen Vorbelegung), sichtbar markiert „Wie zuletzt“ (`Studien::befund`, `leistung_vor`).
- Nicht am Gerät, nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.25

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Patientenkarte aus der Basis (core_api 5): großes rotes Herz, ein Klick auf Herz oder Name
  öffnet die Akte in T2med (mit Patientennummer). Die Karte steht jetzt oben über Befund und PDF-Vorschau (vorher nur über der mittleren Spalte);
  „Anderer Patient“ ist eine Mülltonne. Seitenkopf: „Sono“ statt „Anwendungen“, Überschrift = Name der Seite (z. B. „Untersuchungen“), erster Knopf
  mit Haus-Symbol. Braucht Basis 0.22.0-beta.255. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.24

- **Patient gilt in allen Modulen dieses Tabs (Wunsch des Nutzers, braucht Basis 0.22.0-beta.254):** Routen `/patient-uebergabe` und `/uebergabe-einloesen` (wie Signatur); Austauschordner mit Kasse, Signatur und Fragebogen. `sono.js`: Beim Öffnen von Sono geht es einmal je Patient zu dessen offener bzw. neuer Untersuchung (wie beim Aufruf aus T2med); der Startcode liefert dafür `patient` mit. Mit älterer Basis bleibt alles wie bisher. Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.23

- **Schneller Aufruf aus T2med (Wunsch des Nutzers, wie Kasse 2.3.4-beta.114):** Der Starter antwortet sofort, der Browser öffnet direkt das Modul (`/#launch=…&m=sono` unter dem Modulpfad, ohne Umweg über die Startseite), der Patient wird erst danach aus T2med geladen (`Start::nachDerAntwort` mit `fastcgi_finish_request`). Das Einlösen wartet bis `Start::LADEN_SEKUNDEN` = 25 s; ein Fehler beim Laden erscheint im Browser (Spalten `starts.laedt|fehler`, DB 6). Der Browser zeigt solange „Patient wird aus T2med geladen …“. T2med-Abrufe nutzen die wiederverwendete Verbindung der Basis (`KienzleFhir`). Nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.22

- **Vorgänge (Wunsch des Nutzers):** neuer Knopf „Vorgänge“ im Seitenkopf (`/sono/vorgaenge`): alle Untersuchungen als Tabelle (Datum, Patient, Geburtsdatum,
  Nummer, Untersuchung, Bilder, Stand), auch alle übernommenen alten mit der Marke „Importiert“. Filter Zeitraum (Alle/Jahr/Monat/Woche/Tag mit Vor/Zurück),
  Stand (Offen/Fertig/Importiert), Untersuchung und Suche nach Name, Patientennummer (auch ohne führende Nullen) oder Geburtsdatum; 100 je Seite.
  `Studien::vorgaenge|zeitraum|passtSuche`, `Ansicht::vorgaenge`. Keine Entwürfe gezeigt (wie die Vorgänge der anderen Module).
- **Liste links nur die letzten 14 Tage** (`Studien::LISTE_TAGE`; offene Untersuchungen immer). Mit Enter im Suchfeld sucht sie auf dem Server in allen
  Untersuchungen (`?q=`); so findet auch der Aufruf „Archiv“ aus T2med weiterhin alle Untersuchungen des Patienten.
- **Fehler behoben:** Die Suche links blendete nichts aus (`display: block` des Moduls überdeckte `hidden`) und fand nur die neuesten 200 Untersuchungen.
  Jetzt muss jedes eingegebene Wort passen; findet die Liste nichts, steht dort „Enter sucht in allen Untersuchungen“.
- Übernommene Untersuchungen heißen in der Liste „Importiert“ statt „Übernommen“.
- Nur in der Vorschau (Chromium) geprüft, nicht auf der VM.
## 0.1.0-beta.21

- **Abdomen: Prostata und Uterus** (Wunsch des Nutzers): neue Abschnitte nach der Harnblase, „Prostata“ nur bei männlichen, „Uterus“ nur bei
  weiblichen Patienten (Geschlecht aus T2med bzw. GDT). Ist das Geschlecht unbekannt oder divers, stehen beide da, aber ohne Vorwahl.
  Unter „Bausteine“ gibt es je Abschnitt „Gilt für“ (für alle / nur männlich / nur weiblich). Frühere Befunde bleiben zugeordnet
  (feste Kennungen). **Praxen mit eigenen Abdomen-Bausteinen** bekommen die Abschnitte nicht von selbst: dort ergänzen oder „Zurücksetzen“.
  Diagnosen N40 (Prostatahyperplasie) und D25.9 (Leiomyom) nicht fachlich geprüft.
- **Indikation** bei jeder Untersuchung (Wunsch des Nutzers): Feld oben in der Befundkarte mit Vorschlägen zum Anklicken (mehrere werden mit
  Komma verbunden), z. B. Abdomen „Kontrolle, Bauchschmerzen“, Echo „Dyspnoe“, Beinvenen „Beinschmerzen, Beinschwellung“, Carotis
  „Hypercholesterinämie, Schwindel“, Schilddrüse „Hypothyreose, Hyperthyreose, Knoten“; Vorschläge je Art unter „Bausteine“ änderbar.
  Steht als erste Zeile im Befund, im PDF und im Akteneintrag (voll). Wird nicht aus dem Vorbefund übernommen.
- Nur mit Tests geprüft; nicht im Browser, nicht mit T2med, nicht auf der VM.

## 0.1.0-beta.20

- **Übertragen ohne Aufruf aus der Akte** (Wunsch des Nutzers): Einstellungen → Eintrag in T2med → „Ohne Aufruf aus der Akte übertragen“
  (Vorgabe aus, nur nach Freigabe durch T2med). Fehlt ein gültiger Kontext (z. B. neuer Befund zu übernommenen Bildern, Aufruf älter als
  4 Stunden), holt Sono einen über die Anmeldung der Basis (`KienzleFhir::kontextOhneAkte`, T2med-ID oder Suche mit Prüfung der
  Patientennummer); ohne Patientennummer nie. Ein Kontext eines anderen Patienten bleibt gesperrt. Braucht Basis 0.22.0-beta.215 für
  diese Einstellung (sonst ohne Wirkung). Verbindung `t2med_geraet` (freiwillig). Nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.19

- **Übernommene Bilder: Name und Geburtsdatum aus T2med** (Wunsch des Nutzers): Jeder Aufruf aus T2med (`/start-einloesen`, alle Starter)
  ergänzt übernommene Untersuchungen mit derselben Patientennummer (führende Nullen zählen nicht) um Name, Geburtsdatum, Geschlecht und die
  Patienten-ID, soweit sie fehlen (`Import::ausT2med`); spätere Übernahmen dieser Nummer bekommen den Namen ebenfalls (`import_patienten`).
  Ebenso beim Anfordern einer Untersuchung aus dem T2med-Kontext („Auf die Warteliste“). Einzeln je Patient, keine Massenabfrage: T2med
  erlaubt keine Suche nach der Patientennummer und keine Liste aller Patienten (auch nicht mit dem Device Flow). Übernommen werden nur Daten,
  die T2med zum Kontext geliefert hat; von Hand eingegebene Namen ergänzen übernommene Untersuchungen nie.
- **Neuer Befund zu übernommenen Bildern** (Wunsch des Nutzers): An einer übernommenen Untersuchung mit Name und Geburtsdatum gibt es „Neuer
  Befund zu diesen Bildern“ mit Wahl der Untersuchungsart (Aktion `befund-uebernahme`, Recht `befund`). `Studien::ausUebernahme` legt eine neue
  Untersuchung im Stand „Befund“ an und kopiert die Bilder (Voll, Vorschau, Film; gelten als abgelegt, gehen nicht noch einmal in den
  Netzwerkordner); die Übernahme bleibt unverändert. Ist der Patient gerade aus T2med geöffnet (`Start::kontextFuer`), bekommt sie den Kontext
  und lässt sich übertragen; sonst später beim nächsten Aufruf aus T2med. Ohne Name/Geburtsdatum steht ein Hinweis statt des Knopfs.
  Braucht wie beta.18 Basis 0.22.0-beta.211. Tests in `tests/sono.php` und `tests/seiten.php`. Nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.18

- **T2med-Zugriff über die Basis:** Für die Praxis ändert sich nichts Sichtbares; Anfragen, Prüfung des Zertifikats und Fehlermeldungen kommen jetzt aus der Basis (`\KienzleFhir`). Braucht Basis 0.22.0-beta.211 oder neuer (`core_api = "4"`); eine ältere Basis lehnt das Modul ab, also zuerst die Basis aktualisieren. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.1.0-beta.17

- Beschreibung (`README.md`): Muster-Befund als PDF (`docs/beispiele/sono-befund-abdomen.pdf`) und Bild (`docs/screenshots/sono-befund.png`), erzeugt über die Beispiel-Route `/sono/beispiel/c.pdf` der Modul-Vorschau, erfundene Daten. Keine Änderung am Programm.

## 0.1.0-beta.16

- **Bilder als eigenes PDF in die Akte** (Wunsch des Nutzers, Alternative zum TIFF): Einstellungen → Eintrag in T2med → „Bilder in der Akte“ mit
  „Nur im Befund-PDF“ (Vorgabe), „Zusätzlich als eigenes PDF (eine Seite je Bild)“ und „Zusätzlich als TIFF-Datei“. Das Bilder-PDF geht über den
  dokumentierten Weg (DocumentReference, `application/pdf`), je Bild eine A4-Seite, Bild so groß wie möglich, darüber Titel und Bildnummer, unten Patient
  und Auftrag; über 9 MB werden die Bilder kleiner gerechnet (`Pdf::bilderSeiten`, `Uebertragung::bilderPdf|bilderArt`). TIFF ist als „nicht von T2med
  dokumentiert“ gekennzeichnet. Einstellung `akte_bilder`; ein gesetzter Haken der früheren Einstellung `akte_tiff` gilt weiter als TIFF. Nie doppelt
  (`tiff_ok` gilt für beide Arten). Nicht mit echtem T2med und nicht auf der VM geprüft.

## 0.1.0-beta.15

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Rechte mit Kennungen und Vorwahl für die MFA, Karteikartentyp „s“ und Übertragung erst mit „An T2med übertragen“ beschrieben. Keine Änderung am Programm.

## 0.1.0-beta.14

- **Kürzel des Akteneintrags jetzt „s“** (Wunsch des Nutzers): T2med führt Sonographie als Karteikartentyp mit dem Kürzel „s“. Mit der früheren
  Vorgabe „SONO“ kannte T2med den Typ nicht, der Befund stand unter „Sonstige“. Neue Installationen schicken „s“; stand in den Einstellungen
  noch „SONO“, wird es einmalig auf „s“ umgestellt (DB 5). Ein anderes eingetragenes Kürzel bleibt. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.13

- **Bausteine komfortabler bearbeiten** (Wunsch der Praxis, Wahl: Entwurf C): Links steht die Gliederung mit allen Abschnitten (anklicken
  wählt, ziehen oder Alt + Pfeil sortiert, „+ Abschnitt“ legt einen neuen an) und darunter Überschrift und Beurteilung,
  Procedere-Vorschläge, Leistungsziffern und Messwerte. Rechts steht der gewählte Abschnitt als Tabelle: je Baustein eine Zeile mit
  Schalter Normal/Neutral/Auffällig, Text, ICD-Code, Diagnosetext, Dauer/akut und Seite. Die Zeichen `+`, `!` und `|` muss niemand mehr
  tippen. Enter springt in die nächste Zeile, Alt + ↑/↓ verschiebt, Alt + 1/2/3 stellt die Art um; Zeilen lassen sich am Griff ziehen.
  „Als Text bearbeiten“ zeigt die bisherige Schreibweise (z. B. zum Einfügen ganzer Listen). Beim Verlassen der Seite mit ungespeicherten
  Änderungen fragt der Browser nach. Ohne Skript stehen wie bisher alle Textfelder untereinander.
- **Seitenangabe der Diagnose (R, L, B)** (Wunsch der Praxis): Je Baustein mit ICD-Code lässt sich die Seite wählen (rechts, links,
  beidseits); in der Schreibweise als fünfter Teil, z. B. `!Harnstau | N13.3 | Harnstauungsniere | akut | R`. Sie steht im Befund hinter
  dem Code („N13.3 G R“) und geht mit der Diagnose an T2med. **Nicht mit T2med geprüft:** Der Leitfaden von T2med nennt für die
  Seitenangabe nur das Code-System (L, R, B), nicht die Stelle in der Diagnose; verwendet wird die Erweiterung der deutschen Basisprofile
  am ICD-Code (wie bei der Diagnosesicherheit). Lehnt T2med das ab, scheitert die Übertragung dieser Untersuchung mit Meldung – dann die
  Seite am Baustein wieder auf „–“ stellen. Die mitgelieferten Bausteine haben deshalb keine Seitenangabe.
- Nur in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.12

- **Anamnese als eigene Zeile in T2med** (Wunsch der Praxis): Ein Abschnitt „Anamnese“ (mitgeliefert beim Aortenscreening; gilt auch für eigene
  Abschnitte mit diesem Namen) geht nicht mehr als Zeile im Sono-Eintrag in die Akte, sondern als eigener Anamnese-Eintrag in derselben
  Übertragung. Im Befund und im PDF bleibt er stehen. Nicht mit T2med geprüft.
- **Voruntersuchungen, auch übernommene Bilder** (Meldung der Praxis: nach der Übernahme alter Ordner erschien bei einer neuen Untersuchung
  nichts): Die Liste „Voruntersuchungen“ ist bei offenen Untersuchungen jetzt aufgeklappt (vorher zugeklappt und leicht zu übersehen). Die
  Zuordnung ist nachsichtiger: führende Nullen der Patientennummer zählen nicht („00123“ = „123“), und fehlt die Nummer auf einer Seite,
  gelten Name und Geburtsdatum. Zwei verschiedene Nummern gelten nie als derselbe Patient. Übernommene Bilder haben keinen Befundtext –
  deshalb gibt es dazu keinen vorbelegten Vorbefund, nur den Bildvergleich (Hinweis in der Liste). Nicht auf der VM geprüft.

## 0.1.0-beta.11

- **Aortenscreening** (Wunsch der Praxis): Leistung Kasse jetzt „01747, 01748“ (Beratung und Untersuchung). Neue erste Zeile „Anamnese“ mit dem
  vorgewählten Satz „Aufklärungsgespräch Aortenscreening erfolgt. Pat. stimmt Untersuchung zu.“ – sie steht im Befund, im PDF und im
  Akteneintrag und lässt sich abwählen oder unter „Bausteine“ ändern. Nicht mit T2med geprüft.

## 0.1.0-beta.10

- **Leistungsziffern für Thorax und Urogenital vorbelegt** (auf Wunsch der Praxis nachgeschlagen, nicht von ihr genannt): Thoraxsonographie
  Kasse 33040, Privat 410 (Pleura rechts) und 420 × 3 (Pleura links, Lunge rechts, Lunge links); Urogenital Kasse 33043, Privat 410 (Niere
  rechts) und 420 × 2 (Niere links, Harnblase). **Bitte prüfen:** Ob Pleura und Lunge je Seite als eigene Organe abrechenbar sind, ist nicht
  geklärt; wird die Prostata mit untersucht, die Anzahl bei 420 erhöhen. Änderbar unter „Bausteine“. Eigene Fassungen der Bausteine bleiben, wie sie sind.

## 0.1.0-beta.9

- **Akteneintrag in T2med mit Zeilen** (Wunsch der Praxis): Nach der Überschrift folgt eine Leerzeile, dann steht jedes Organ in einer
  eigenen Zeile (davor Schallbedingungen und Messwerte); die Beurteilung steht nach einer weiteren Leerzeile für sich. Das gilt für alle
  Untersuchungen und auch für geänderte Bausteine der Praxis. Der kurze Eintrag (nur Beurteilung) bleibt eine Zeile.
  Ob T2med die Zeilenumbrüche im Eintrag so anzeigt, ist **nicht mit T2med geprüft**.
- **Schallbedingungen bei jeder Untersuchung:** „gut“ (vorgewählt) oder „eingeschränkt beurteilbar“, als erste Zeile im Befund, im PDF und
  im Akteneintrag. Die Angabe wird nicht aus dem Vorbefund übernommen. Schon abgeschlossene Befunde bleiben unverändert.
- **Leistung** (Wunsch der Praxis): Im Befund wählt man „Kasse“ oder „Privat“; die Leistungsziffern der Untersuchung sind dann vorbelegt und
  lassen sich ändern. Ohne Auswahl wird keine Leistung übertragen. Vorbelegt nach Angabe der Praxis: Abdomen (Kasse 33042, Privat 410/420/401/404
  mit Organen, Anzahl, Faktor und Begründung), Echokardiographie privat (424, 404, 406, 410, 420), Carotis-Duplex privat (410, 420, 645),
  Schilddrüse privat (417, 401, 404, 420) und Kasse 33012, Aortenscreening Kasse 01748, Beinvenen privat (410, 420, 401, 404) mit Auswahl **rechts/links**. Die Vorbelegung je Untersuchung
  steht unter „Bausteine“ (Platzhalter `{seite}` = Auswahl rechts/links). **Die Ziffern sind nicht geprüft** – bitte selbst durchsehen.
- **Leistung in T2med:** als **eigene Freitextzeile** mit dem Kürzel „Leistung“ (Angabe der Praxis; änderbar unter Einstellungen → Eintrag in
  T2med → „Kürzel der Zeile Leistung“), im selben Vorgang wie der Sono-Eintrag; gibt es die Zeilenart in T2med nicht, lehnt T2med alles ab.
  Mit leerem Kürzel steht sie abgesetzt als „Leistung (Kasse/Privat): …“ am Ende des Sono-Eintrags. Im PDF steht die Leistung nicht. Nicht mit T2med geprüft.
- **Neue Untersuchung „Aortenscreening“** (Ultraschallscreening auf Bauchaortenaneurysmen) mit Bausteinen, Messwert Aorta abdominalis und
  eigenem Symbol (Basis ab 0.22.0-beta.190); Bausteine und Diagnosen nicht fachlich geprüft.
- Nur mit Tests und in der Vorschau geprüft; nicht auf der VM.

## 0.1.0-beta.8

- Die Meldung „Der Patient steht jetzt auf der Warteliste des Geräts.“ steht wieder oben auf der Seite und nicht mehr im Patientenfeld, das
  dadurch sehr hoch wurde (Wunsch der Praxis). Nur mit Tests geprüft.

## 0.1.0-beta.7

- **Neue Standarduntersuchung „Thoraxsonographie“** (Wunsch der Praxis): Bausteine für Pleura, Pleuraraum und Lunge je Seite, Zwerchfell,
  Thoraxwand und (orientierend) Herzbeutel; der Normalbefund ist wie überall vorgewählt. Diagnosen an den auffälligen Bausteinen, z. B.
  Pleuraerguss J90, Pneumothorax J93.9, Pneumonie J18.9, Atelektase J98.1, Rippenfraktur S22.32 (Vorschläge, **nicht fachlich geprüft**).
  Vier neue Standard-Messwerte: Pleuraerguss rechts/links Tiefe (mm) und geschätzte Menge (ml).
- Die Untersuchung steht bei „Neue Untersuchung“, unter „Bausteine“ und bei den Schnellstarts zur Wahl; eigenes Symbol (mit Basis ab
  0.22.0-beta.188, sonst nur der Name). In der Warteliste des Geräts heißt sie „Thoraxsonographie“ (Kennung THX), im Netzwerkordner „Thorax“.
- Nur mit Tests geprüft; nicht am Gerät, nicht mit T2med, nicht auf der VM.

## 0.1.0-beta.6

- **Symbol je Untersuchungsart** (Abdomen, Urogenital, Carotis-Duplex, Echokardiographie, Beinvenen, Schilddrüse): bei „Neue Untersuchung“, in der
  Liste und bei den Voruntersuchungen. Die Symbole stehen in der Symboltabelle der Basis (Gruppe „Sonographie“); mit einer älteren Basis
  erscheint der Text ohne Symbol.
- **Diagnosen an allen mitgelieferten Vorlagen:** Zu den auffälligen Bausteinen aller Untersuchungsarten ist jetzt eine Diagnose hinterlegt
  (116 neue), jeweils als akut oder als Dauerdiagnose – z. B. Nierenzyste N28.1 (Dauer), Nierenstein N20.0 (akut), Aortenaneurysma I71.4 (Dauer),
  Aszites R18 (akut), Carotisstenose I65.2 (Dauer), Klappenfehler I34/I35 (Dauer), Perikarderguss I31.3 (akut), tiefe Beinvenenthrombose I80.2x
  (akut), Varikose I83.9 (Dauer), Struma nodosa E04.1 (Dauer). Die Zuordnung ist ein Vorschlag und **nicht fachlich geprüft**; einige
  fünfstellige Codes (z. B. D18.03, I50.19, I80.28, I87.00) bitte mit dem ICD-Verzeichnis abgleichen. Jede Diagnose lässt sich im Befund
  abwählen und auf der Seite „Bausteine“ ändern. **Praxen mit eigenen (geänderten) Bausteinen** behalten ihre Fassung; dort kommen die neuen
  Diagnosen erst nach „Zurück zur mitgelieferten Fassung“ (Seite „Bausteine“) oder von Hand.
- **Beispiel zum Aussehen des Befund-PDF:** Unter Einstellungen → Befund-PDF steht unter der Auswahl ein Beispiel-Befund im gewählten Aussehen
  (erfundener Patient, gezeichnete Bilder, Briefkopf und Logo der Praxis). Beim Wechsel der Auswahl wechselt das Beispiel sofort; gespeichert
  wird erst mit „Speichern“. Adresse `/sono/beispiel/<a|b|c>.pdf` (nur Admins). Die Anzeige in der Seite braucht einen Browser, der PDF
  eingebettet zeigt (Chrome, Edge, Firefox am PC); sonst hilft der Link „Beispiel in neuem Fenster öffnen“. Die Anzeige in der Seite wurde nur
  als Datei geprüft, nicht in einem Browser mit PDF-Anzeige.
- **Bilder auslagern und zurückholen:** Die Einstellung „Bilder auf dem Server behalten (Monate)“ löscht ältere Untersuchungen nicht mehr aus
  der Liste. Stattdessen werden die großen Dateien (Bild, bei Clips der Film) auf dem Server entfernt, sobald sie im Netzwerkordner liegen;
  die kleine Vorschau und der Eintrag bleiben. Über den Bildern steht dann „n Bilder liegen nur noch im Netzwerkordner“ mit dem Knopf
  **„Bilder holen“** – auch bei einer Voruntersuchung im Vergleich. Die Basis holt die Dateien über ihren neuen Lesezugriff zurück (meist in
  weniger als einer Minute, die Seite lädt von selbst neu); im Netzwerkordner bleiben sie liegen. Nach einer Woche liegen zurückgeholte Bilder
  wieder nur im Netzwerkordner. Braucht Basis 0.22.0-beta.187; mit einer älteren Basis erscheint eine klare Meldung.
  Datenbank-Fassung 4 (Spalten `nas`, `ausgelagert`, `geholt`, `hol_job`, `hol_zeit` an den Bildern); der Ort im Netzwerkordner wird beim
  Ablegen gemerkt und für schon abgelegte Bilder so nachgetragen, wie er heute gebildet würde. Grenzen: Wurden Ordner im Netzwerkordner
  umbenannt oder verschoben oder hat sich die Patientennummer nach dem Ablegen geändert, findet „Bilder holen“ die Datei nicht (Meldung).
  Bilder, die eine frühere Version schon ganz vom Server gelöscht hat, kommen nicht von selbst zurück. Wie bisher gilt ein Bild als abgelegt,
  sobald der Auftrag an die Basis erteilt ist.
- Nicht am Gerät, nicht mit echtem Netzwerkspeicher, nicht mit T2med und nicht auf der VM geprüft.

## 0.1.0-beta.5

- **Diagnosen an Bausteinen:** Auf der Seite „Bausteine“ lässt sich hinter einem Baustein eine Diagnose hinterlegen, z. B.
  `!Konkremente | K80.20 | Cholezystolithiasis | dauer` (ICD-Code, Klartext, `dauer` oder `akut`). Ist der Baustein im Befund gewählt, steht die
  Diagnose unter „Diagnosen“ (abwählbar), im PDF und geht mit dem Sono-Eintrag als **gesicherte** Diagnose an T2med. Eine **Dauerdiagnose** wird
  je Patient nur beim ersten positiven Befund geschickt; später zeigt die Seite „seit … in T2med, wird nicht erneut geschickt“. Akute Diagnosen
  gehen bei jeder Untersuchung mit. Mitgeliefert für Abdomen und Urogenital: Steatose → K76.0 (Dauer), Konkremente der Gallenblase → K80.20
  (Dauer), Harnstau → N13.3 (akut). Die Codes sind Vorschläge und **nicht fachlich geprüft** – bitte ansehen und anpassen. Praxen mit eigenen
  Bausteinen behalten ihre Texte; dort die Diagnosen von Hand ergänzen.
- **Procedere:** neues Feld im Befund mit Vorschlägen zum Anklicken („Kontrolle Sono Abdomen in 3, 6, 12 Monaten“, je Untersuchungsart; eigene
  Vorschläge auf der Seite „Bausteine“). Es steht im PDF und geht als Procedere an T2med.
- **Übertragung:** Sono-Eintrag, Diagnosen und Procedere gehen in einem Schritt an T2med – entweder alles oder nichts. Was geschickt wurde,
  merkt sich das Modul ohne Namen (Patientennummer, ICD-Code, Zeitpunkt; DB 3), damit nichts doppelt in der Akte landet.
- **Drei Aussehen für das Befund-PDF** (Einstellungen → Befund-PDF, gilt für alle Untersuchungsarten): „Klassisch“ (Logo links, Anschrift
  rechts, Bilder am Ende zu zweit), „Farbiger Kopf“ (Befund links, Bilder in einer Spalte rechts), „Ergebnis zuerst“ (Logo mittig, Beurteilung,
  Diagnose und Procedere oben im Kasten, Bilder zu dritt) – **Vorgabe ist „Ergebnis zuerst“**.
- **Praxislogo im Kopf des Befunds:** kommt aus der Basis (Einrichtung → Praxisdaten → Praxislogo für Briefkopf, ab Basis 0.22.0-beta.184).
- Nicht geprüft: Diagnosen und Procedere mit echtem T2med (die Schreibweise der Diagnosesicherheit folgt der veröffentlichten Beschreibung der
  Schnittstelle – **bitte zuerst mit einem Testpatienten**), Druckbild der PDF auf Papier, VM.

## 0.1.0-beta.4

- **Genormte Echo-Messwerte ohne Zuordnung:** Messungen der Echokardiographie mit herstellerübergreifender Kennung (LVEDD, LVESD, Septum,
  Hinterwand, EF, FS, linker Vorhof, Aortenwurzel, Aorta ascendens, RV, TAPSE, E/A, E/e', sPAP, V. cava) kommen von selbst in den Befund; die
  Einheit (cm/mm) rechnet Praxisherz aus dem Messbericht um. Auf der Zuordnungsseite tragen sie die Marke „genormt“. Eine eigene Zeile im
  Geräteprofil geht vor. Ein fertiges Profil mit Samsung-eigenen Kennungen ist **nicht** hinterlegt: dafür lag keine Unterlage vor, und
  Kennungen werden nicht geraten. Allgemeine Kennungen (z. B. „Vmax“ ohne Klappe) brauchen weiter die Zuordnung.
- **Bilder zusätzlich als TIFF in die Akte (Einstellung, aus):** Die fürs PDF gewählten Bilder stehen wie bisher im Befund-PDF. Mit dem Haken
  unter Einstellungen → Eintrag in T2med gehen sie beim Übertragen zusätzlich als eine mehrseitige TIFF-Datei (eine Seite je Bild) in die Akte,
  nie doppelt. Ob T2med TIFF annimmt und anzeigt, ist nicht dokumentiert – bitte zuerst mit einem Testpatienten prüfen.
- **Neue Aufrufe aus T2med:** „Sono: Archiv des Patienten“ (`praxisherz-sono-archiv`) zeigt die bisherigen Untersuchungen des geöffneten
  Patienten. „Sono: Schnellstart 1–3“ (`praxisherz-sono-1` … `-3`) setzt den Patienten mit einem Klick auf die Warteliste des Geräts an diesem
  Arbeitsplatz; welche Untersuchung, steht unter Einstellungen → Eintrag in T2med (Vorgabe Abdomen, Echo, Schilddrüse). Muss am Arbeitsplatz
  das Gerät gewählt werden, ist nur die Untersuchung vorgewählt. Ein zweiter Klick legt nichts doppelt an. Die Aufrufe müssen in T2med einmal
  eingetragen werden (Einrichtung → T2med → Drittanbieter-Anbindung); der Praxisherz-Agent holt sie sich von selbst.
- **Kennung der Untersuchungsart in der Warteliste:** zusätzlich zur Bezeichnung eine feste Kennung (ABD, URO, CAR, ECHO, VEN, SD, SONO;
  Schema 99PH). Geräte, die Kennungen einer Voreinstellung zuordnen können, lassen sich damit einrichten; sonst stört sie nicht.
- Datenbank 2. Nicht am Gerät, nicht mit T2med, nicht auf der VM geprüft (nur Tests; die TIFF-Datei wurde mit einem zweiten Programm gelesen).

## 0.1.0-beta.3

- **Vorbefund vorbelegt:** Gibt es zum Patienten schon einen Befund derselben Untersuchungsart, beginnt die neue Untersuchung mit diesem
  Vorbefund statt mit dem Normalbefund (Bausteine, Freitext und Beurteilung; **nicht** die damaligen Messwerte). Ein Hinweis nennt das Datum;
  der Knopf „Normalbefund“ setzt zurück. Bei „Freier Befund“ wird nichts vorbelegt.
- **Neue Untersuchungsart Schilddrüse** mit Bausteinen (Lappen, Isthmus, Durchblutung, Lage, Halslymphknoten, Nebenschilddrüsen) und den
  Messwerten Volumen rechts/links/gesamt und Isthmus. Wie alle Bausteine unter „Bausteine“ anpassbar.
- Nicht am Gerät, nicht mit T2med, nicht auf der VM geprüft (nur Tests).

## 0.1.0-beta.2

- **Arbeitsplätze ohne festes Gerät** (z. B. Anmeldung): Unter Einstellungen → Sonogeräte lässt sich am jeweiligen PC einstellen, dass dort kein
  Gerät vorgewählt ist. Bei jeder neuen Untersuchung muss dann das passende Gerät gewählt werden (bei mehreren Geräten; „Alle Geräte“ gibt es dort
  nicht). Die Einstellung und die Zuordnung zu einem Gerät schließen sich aus.
- **Bilder übernehmen:** Dateinamen der Form `35_20261015-172937_1.jpg` (Patientennummer, Datum, Uhrzeit, laufende Nummer; Ordner
  `SonoGDT\35\20261015`) werden erkannt: Nummer, Datum, Uhrzeit und die Reihenfolge der Serie kommen direkt aus dem Namen, unabhängig von der
  gewählten Ordnerebene. Die Dateien werden in der Reihenfolge ihrer Namen hochgeladen (…_2 vor …_10).
- Nicht mit dem echten Bilderordner, nicht am Gerät und nicht auf der VM geprüft (nur Tests).

## 0.1.0-beta.1

Erste Fassung (Wahl: Entwurf A mit drei Spalten und der PDF-Vorschau aus Entwurf B).

- **Untersuchung aus T2med:** Der Knopf „Sono“ in der Patientenakte (Aufruf `praxisherz-sono://…`, Einrichtung → T2med) legt den Patienten auf die
  **Warteliste des Sonogeräts** (DICOM Worklist). Auch von Hand möglich (Name, Geburtsdatum, Patientennummer).
- **Bilder kommen zurück** (DICOM Storage): als **JPEG**, Clips als **MP4** oder – einstellbar – als Einzelbilder bzw. beides. Bilder ohne Auftrag
  erscheinen als eigene Untersuchung und lassen sich einem Patienten zuordnen (in T2med erneut „Sono“ anklicken).
- **Netzwerkordner:** Bilder, Clips und der Befund als PDF liegen im Netzwerkspeicher der Basis, **Ordner je Patientennummer aus T2med**
  (`Sono/<Patientennummer>/<Datum>_<Untersuchung>_<Auftragsnummer>`).
- **Befund zusammenklicken:** Abdomen, Urogenital, Carotis-Duplex, Echokardiographie, Beinvenen und freier Befund. **Der Normalbefund ist immer
  vorgewählt**; Auffälliges anklicken, Unzutreffendes abwählen, freier Text je Organ. Die Beurteilung schlägt Praxisherz aus dem Auffälligen vor.
  Die Bausteine lassen sich je Untersuchung ändern (Recht „Befundbausteine ändern“).
- **Messwerte vom Gerät** (Messbericht, DICOM SR) stehen von selbst im Befund. Je Gerät wird einmal zugeordnet, welcher Wert des Geräts zu welchem
  Standardwert gehört (mit Umrechnung, z. B. cm → mm); dieses **Geräteprofil** lässt sich exportieren und an einem anderen Gerät oder in einer
  anderen Praxis einlesen (Format `praxisherz-sono-profil`, ohne Patientendaten).
- **Mehrere Geräte**, jedes mit eigener Warteliste; ein Gerät lässt sich einem **Arbeitsplatz** zuordnen und ist dort vorgewählt.
- **Vergleich mit Voruntersuchungen:** frühere Untersuchungen desselben Patienten stehen über dem Befund; ein Klick zeigt Befund und Bilder daneben,
  frühere Messwerte stehen unter dem Eingabefeld („zuletzt …“), der frühere Befund lässt sich als Ausgangspunkt übernehmen.
- **PDF und T2med:** Vorschau des PDFs neben dem Befund, Bilder fürs PDF einzeln wählbar (höchstens 12). „An T2med senden“ legt das PDF als Dokument
  und einen Eintrag mit dem Kürzel „SONO“ (einstellbar, voller Befund oder nur Beurteilung) in die Akte. Das Dokument wird nie doppelt geschickt.
- **Anleitungen für die Geräte:** Schritt für Schritt für Samsung (HS40 u. a.), Siemens Healthineers, GE HealthCare, Philips, Canon/Toshiba, Mindray,
  Esaote und allgemein – mit den Werten, die am Gerät einzutragen sind (Einstellungen → Sonogeräte; auch `docs/GERAETE.md`).
- **Bilder übernehmen:** vorhandene Bilderordner eines früheren Programms (JPEG, PNG, MP4, DICOM; Patientenangaben aus GDT-Dateien) lassen sich
  in den Einstellungen einlesen und stehen dann als Voruntersuchungen bereit. Die Patientennummer wird aus dem Ordnernamen gelesen
  (welche Ordnerebene, ist wählbar; mit Vorschau vor dem Einlesen).
- Technik: Hintergrunddienst `kienzle-sono-dicom` (DCMTK `wlmscpfs` und `storescp`, Ports 11112 und 11113), pydicom, Pillow, ffmpeg.
- **Nicht geprüft:** an keinem echten Sonogerät, nicht mit echtem T2med, nicht auf der VM. Die Menünamen in den Geräteanleitungen stammen nicht
  vom Gerät selbst und können abweichen. Welche Messwerte ein Gerät im Messbericht schickt, zeigt sich erst am Gerät. Der Ordneraufbau des
  bisherigen Programms war nicht bekannt; die Übernahme ist deshalb einstellbar. Geprüft mit Tests (auch echte DICOM-Übertragung mit DCMTK
  auf dem Testrechner) und in der Vorschau (Chromium, auch 390 px).
