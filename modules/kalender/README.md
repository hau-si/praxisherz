# Kalender

Termine der Praxis: Terminarten mit eigenen Zeiten und eigener Dauer, Vergeben am Empfang, Ankunft, Absage, SMS. Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Terminarten:** „Akuttermin“ ist dabei, weitere legen Sie selbst an. Zeiten je Wochentag und Dauer stehen in den Einstellungen und sind anfangs leer.
- **Freie Zeiten** richten sich nach Urlaub, Feiertagen und Schließungen unter Praxis → Öffnungszeiten.
- **Tag und Woche:** Tagesliste mit dem nächsten Termintag daneben, Wochenansicht, Druck der Tagesliste (ohne Handynummern).
- **Patient oben:** Der Patientenkopf steht wie in allen Modulen über die ganze Breite unter dem Seitenkopf; ohne Patienten ist er das Suchfeld. In der Woche erscheint er nur, wenn schon jemand gewählt ist.
- **Schnell vergeben:** Name tippen, ein Klick auf den nächsten freien Termin. Mit „+“ auch andere Zeiten, Anlass, Rezept und AU.
- **Wunschzeit** unter „Termin vergeben“: „in 6 Wochen“ antippen oder schreiben („in 3 Monaten“, „nach dem 15.03.“), dazu Vormittag oder Nachmittag, Wochentage oder ein Datum. Alle passenden freien
  Zeiten stehen auf einen Blick da, die nächstliegende ist gewählt. Passt nichts, steht das dabei, und das Nächstliegende erscheint ohne Vorauswahl. „Groß zeigen“ zeigt nur die freien Zeiten,
  zum gemeinsamen Ansehen am Tresen, ohne Angaben zu Patienten.
- **Termin aus dem Telefon:** Am Anliegen stehen die nächsten freien Zeiten; ein Klick vergibt, schickt die SMS und erledigt das Anliegen (`modules/telefon/README.md`, „Termin geben“). „Andere Zeit“
  öffnet „Termin vergeben“ mit Patient, Nummer, Anlass und Wunsch nach Rezept oder AU. Am Termin steht „Zurück zum Anliegen“.
- **Zettel:** Ist ein Bondrucker zugeordnet, druckt der Haken „Zettel für den Patienten drucken“ beim Vergeben und Verlegen einen Terminzettel mit Praxis, Tag, Uhrzeit und Telefonnummer. Name, Terminart und Anlass
  stehen nicht darauf. Ob Sie Zettel möchten, merkt sich der Browser für jede angemeldete Person; die SMS ist immer vorgewählt.
- **Termine** vergeben, verlegen, absagen, zurückholen, einschieben; „Ist da“, „Fertig“, „Nicht erschienen“ (nur vermerkt).
- **Der nächste Anrufer:** Nach dem Vergeben ist oben niemand mehr gewählt, damit niemand den Termin des vorigen Patienten bekommt.
- **Tag für neue Termine sperren**, zum Beispiel wenn der Arzt ausfällt: Vergebene Termine bleiben, bewusst einschieben geht weiter, ein Klick hebt die Sperre auf.
  „Allen absagen“ sperrt den Tag gleich mit (Haken vorgewählt), „Rückgängig“ nimmt beides zurück. Die Sperre gilt nur in diesem Kalender, nicht für die Öffnungszeiten.
- **Zeit sperren**, zum Beispiel für Teambesprechung oder Hausbesuch: in der Tagesliste über „Zeit sperren“ oder „…“ an einer freien Zeit, in der Woche über „…“ am Tag. Nur dieses Mal oder jede Woche,
  auf Wunsch bis zu einem Datum und mit kurzem Grund (bitte ohne Patientennamen). Vorher steht da, welche Termine darin liegen; sie bleiben. Die Sperre ist eine Zeile mit „Freigeben“, bei „jede Woche“
  nur für diesen Tag oder ganz. Alle Sperren stehen unter Einstellungen → Gesperrte Zeiten. Öffnungszeiten, Mitteilungen und Telefonansagen ändern sich nicht.
- **Namen ausblenden:** Das Auge in Tag und Woche blendet Namen, Geburtsdaten, Nummern, Anlässe und Notizen aus, auch die gewählte Patientin oder den gewählten Patienten. Uhrzeiten und Knöpfe bleiben.
  An der Stelle des Patientenkopfs steht dann „Namen ausgeblendet“ mit dem Knopf „Namen einblenden“. Es gilt in diesem
  Tab, bis Sie wieder darauf klicken, auch nach dem Neuladen. Gedruckt wird wie immer. Eintragen, Verlegen und Angaben ändern geht erst, wenn zu sehen ist, um wen es geht.
- **Wir liegen zurück:** Knopf an der Tagesliste von heute, 15, 30, 45 oder 60 Minuten. Danach steht für alle ein gelber Streifen da, bis jemand „Aufgeholt“ drückt. Darin schickt ein Knopf allen, die noch
  kommen, eine neutrale SMS; der Text steht vorher da, „Rückgängig“ geht wie immer. Sie geht nur an die Nummer, an die schon die SMS zu diesem Termin ging, nie bei „keine SMS“ und je Verzug nur einmal (bei mehr Verspätung
  auf Wunsch noch einmal). Wer keine bekommt, steht unter „Bitte anrufen“ mit Nummer und Grund. Von selbst geht nichts hinaus.
  Ändert sich der Verzug oder ist er aufgeholt, werden SMS angehalten, die noch warten. Länger als eine Viertelstunde und über den Beginn des Termins hinaus wartet keine (in einer Stunde gehen höchstens 60 hinaus):
  Diese Patienten stehen dann unter „Bitte anrufen“. Ausschalten unter Einstellungen → Erinnerung und SMS.
- **Luft lassen** (je Terminart, Vorgabe aus): nach je 3 bis 12 Terminen bleibt eine Zeit frei. Welche das sind, steht gleich unter Einstellungen → Terminzeiten → Pausen und Luft. Luft wird nie vorgeschlagen und geht nie online; das Team
  vergibt sie über „Trotzdem“ mit einem Haken; ohne den Haken führt „Termin vergeben“ dorthin.
- **Online buchen:** Patienten nehmen auf der Homepage selbst einen Akuttermin und sagen ihn über den Link in der SMS ab. Vorgabe aus, zuerst nur Akuttermine. Alle anderen Termine laufen dort weiter über den Link der Praxis (Kachel „Andere Termine“). Ein Teil der freien Zeiten geht online
  (jede dritte, jede zweite oder zwei von drei), der Rest bleibt sofort für das Team. Online Gebuchtes trägt in der Tagesliste die Marke „online“.
  - **Holen und vergeben:** Braucht das Team eine online angebotene Zeit, holt ein Klick sie zurück; das dauert wenige Sekunden. War ein Patient schneller, steht sein Termin da. Antwortet die Homepage nicht,
    nennt die Seite die nächste sofort freie Zeit; „Trotzdem einschieben“ geht auch. Doppelt vergeben wird nie.
  - **Bitte klären:** Steht jemand nicht im Verzeichnis, hat schon einen Termin oder keine gültige Handynummer oder stehen schon zwei Online-Termine mit derselben Handynummer, zeigt die Tagesseite das mit der angegebenen Handynummer und einem Knopf „Erledigt“. Der Patient erfährt davon nichts.
  - **Zeiten für den nächsten Termintag gehen online:** sofort, am Abend vorher ab 18 Uhr (Vorgabe) oder am selben Tag ab 7 Uhr, die Uhrzeit wählen Sie. „Abend vorher“ ist immer der Kalendertag davor,
    für Montag also Sonntagabend. Was heute noch frei ist, bleibt online.
  - **Warum nicht online?** An jeder freien Zeit steht der Grund: bleibt fürs Team, Luft, ab 18 Uhr online, zu kurz vorher, nicht bestätigt, angehalten … Antippen zeigt den ganzen Satz. Die Homepage erfährt davon nichts.
  - **Eine Zeit sperren, die gerade online steht:** Der Kalender holt sie zurück. Bis die Homepage das bestätigt, steht an der Sperre, was noch gebucht werden kann und wie lange höchstens.
  - **Anhalten:** ein Klick auf der Tagesseite, für alle mit dem Recht `kalender`. Gebuchte Termine bleiben.
- **Absagen per Link:** Ist das Modul Homepage mit Ihrer Internetseite verbunden, enthält auch die SMS zu Terminen, die Sie selbst vergeben oder verlegen, den Link „Absagen“. Sagt der Patient dort ab, ist die Zeit
  sofort frei; unter der Tagesliste steht „1 abgesagt, vom Patienten“, und das Anliegen im Telefon erfährt es. Ausschalten unter Einstellungen → Erinnerung und SMS; geht auch, wenn die Online-Buchung aus ist (dann mit Plugin ab 0.17.0).
- **Verschieben per Link** (je Terminart, Vorgabe aus; nötig: Plugin ab 0.18.0 und eine Terminart, die online für alle buchbar ist): Hinter dem Link der SMS wählt der Patient selbst eine neue Zeit. Der alte Termin
  wird erst frei, wenn der neue feststeht. Einstellen unter Einstellungen → Online buchen → „Wenn Patienten absagen oder verschieben“: bis wann das geht, ab wann vorher eine Warnung kommt und ihr Text.
  War der Praxisserver aus, zählt, wann die Absage auf der Homepage ankam. Geht ein Wunsch nicht auf (schon dreimal verschoben, Sprechstunde schon begonnen …), gilt der Termin weiter, und der Wunsch steht unter „Bitte klären“ mit „Verlegen“.
- **Die Praxis sagt ab, der Patient wählt neu:** Lässt die Terminart das Verschieben zu, enthält die SMS zur Absage einen Link zu einer neuen Zeit, auch bei „Allen absagen“. Er gilt bis 7 Tage nach dem abgesagten Termin.
- **Terminerinnerung** (Vorgabe aus): einen Tag, zwei Tage oder eine Woche und einen Tag vorher, ab der Uhrzeit, die Sie wählen, per SMS oder E-Mail, nur bei den angehakten Terminarten. Sie geht nur an Patienten, bei denen
  „Terminerinnerung: ja“ im Verzeichnis steht, und nur an die dort hinterlegte Nummer oder Adresse. Wer am Telefon zustimmt, wird mit einem Klick eingetragen: beim Vergeben „Darf an Termine erinnert werden“ oder später „…“ → „Hat Erinnerungen zugestimmt“.
  In der Tagesliste steht je Termin, wann erinnert wird oder warum nicht. Verschickt wird nur zwischen 8 und 20 Uhr, je Termin und Zeitpunkt einmal, nie später als drei Stunden vorher und nie, wenn der Termin gerade erst vergeben wurde.
  Scheitert der Versand, steht „Erinnerung nicht verschickt“ am Termin und ein Hinweis auf der Startseite; von selbst wiederholt wird sie nicht. Alle anderen warten, bis der Versand wieder geht.
  Wird der Termin abgesagt oder verlegt oder die Zustimmung widerrufen, während die Erinnerung noch im Ausgang liegt, holt der Kalender sie zurück. Ist die Praxis dann inzwischen geschlossen, wird nicht erinnert.
- **Vorbereitung** (je Terminart, freiwillig), zum Beispiel „Bitte nüchtern kommen.“: Steht beim Vergeben als „Bitte sagen: …“, am Termin unter „…“ und auf dem Zettel. Auf der Homepage nur mit eigenem Haken, in SMS und E-Mail nie.
- **Verpasste Termine** (Vorgabe aus): zählt je Patient, was in den letzten 12 Monaten nicht erschienen, kurzfristig abgesagt oder verschoben war. Nur eine graue Zeile für das Team: Niemand wird gesperrt, niemand erfährt davon.
  Was die Praxis absagt oder verlegt, zählt nie; am Telefon zählt eine kurzfristige Absage nur mit dem Haken „Patient hat selbst kurzfristig abgesagt“. „Entschuldigt“ löscht einen Eintrag, Ausschalten löscht alle. Bitte vorher rechtlich prüfen lassen.
- **SMS** mit Praxis, Tag und Uhrzeit. Der Anlass steht nie darin. Lange Striche und deutsche Anführungszeichen (etwa im Praxisnamen) werden schlicht geschrieben, sonst würden aus einer SMS mehrere. Was sonst noch darin steht, hängt von der Nummer ab:

| Nummer | Text der SMS |
|---|---|
| beim Patienten hinterlegt | dazu der Hinweissatz der Terminart; Name und Terminart nur, wenn die Praxis das unter Praxis → Texte und Signatur eingeschaltet hat |
| noch keine hinterlegt | nur Praxis, Tag und Uhrzeit. Mit dem Haken „Nummer stimmt, beim Patienten eintragen“ gilt sie sofort als hinterlegt |
| beim Patienten steht eine andere | nur Praxis, Tag und Uhrzeit, erst nach Warnung und Rückfrage. Die hinterlegte Nummer wird nie ersetzt |
| Person von Hand eingetragen | nur Praxis, Tag und Uhrzeit |
| online gebucht | Praxis, Tag und Uhrzeit, dazu der Link zum Absagen; Name, Terminart und Hinweissatz nur mit der Freigabe und nur an die hinterlegte Nummer. Geht immer an die eingetippte Nummer, wenige Minuten nach der Buchung |

Jeder Text ist ein ganzer Satz und passt ohne Name und Terminart in eine SMS, auch mit dem Link zum Absagen. Reicht der Platz mit dem Link nicht, entfällt zuerst „Guten Tag,“, dann der Hinweissatz; das hängt nur an Praxisname und Adresse der Homepage,
nie am Datum oder an der Person.

Unter „Termin vergeben“ und „Verlegen“ steht vorher genau der Text, der hinausgeht. Nur der Code im Link erscheint als Punkte, er entsteht erst beim Abschicken.

![kalender-tag](../../docs/screenshots/kalender-tag.png)

![kalender-vergeben](../../docs/screenshots/kalender-vergeben.png)

![kalender-woche](../../docs/screenshots/kalender-woche.png)

Noch nicht dabei: weitere Terminarten online, Buchen am Telefonmenü, Serien, Warteliste und Sperren einzelner Patienten.

## Was man braucht

Nichts außer der Basis. Für SMS eine SMS-Verbindung unter Einrichtung → Verbindungen, für Zettel einen Bondrucker unter Einrichtung → Drucker → „Wofür welcher Drucker?“,
für Termine am Anliegen das Modul Telefon, für „Online buchen“ das Modul Homepage mit Plugin ab 0.16.0 (Verschieben ab 0.18.0) und eine SMS-Verbindung,
für die Erinnerung eine SMS- oder E-Mail-Verbindung und die Zustimmung der Patienten.

## Einrichten

1. Kalender → Einstellungen → Terminzeiten: Zeiten je Wochentag eintragen, z. B. „10-11“. Name, Dauer, Hinweis in der SMS und Luft stehen darunter bei „Mehr zu dieser Terminart“.
2. Dieselben Zeiten in T2med sperren und in den Einstellungen abhaken. Praxisherz und T2med wissen nichts voneinander.
3. Freiwillig, Kalender → Einstellungen → Online buchen: Notfall- und Krisenwörter ärztlich prüfen, beide Haken setzen, „Online-Buchung einschalten“. Name und Zeit der Bestätigung stehen dabei. Neue
   Terminzeiten gehen erst online, wenn auch sie bestätigt sind. Ob Buchungen ankommen, zeigen die Tagesseite und Homepage → Einstellungen → Online-Anfrage.

## Rechte

| Recht | erlaubt |
|---|---|
| `kalender` (für MFA vorgeschlagen) | Termine sehen, vergeben, verlegen, absagen, abhaken, SMS, Verzug eintragen und Patienten informieren, Tag und Zeiten sperren und freigeben, Luft vergeben, Online-Zeiten holen, klären, Online-Buchung anhalten, Zustimmung zu Erinnerungen eintragen, „Entschuldigt“ |
| `absagen_alle` | Allen Patienten eines Tages absagen |
| `einstellen` | Terminarten, Zeiten, Luft, Anlässe, Online buchen, Verschieben, Erinnerung, Vorbereitung, Zähler, Notfallwörter, Löschfrist |

## Datenschutz

Name, Geburtsdatum, Patientennummer, Handynummer, Anlass und AU liegen verschlüsselt in `kalender.db`; im Klartext stehen nur Zeit, Terminart, Stand, die
angetippten Anlässe (als Nummer) und die Kennung des Anliegens, aus dem ein Termin kam. Der Pflege-Dienst löscht Termine samt Verlauf nach der Frist (Vorgabe 14 Tage). Hinweise, Adressen und Protokolle nennen keinen Patienten.
Gezählte Termine (nur wenn eingeschaltet) bleiben 12 Monate, auch wenn der Termin schon gelöscht ist: Tag, Art und Terminart. So lange bleiben auch die Angaben zur Person verschlüsselt gespeichert.

**Online:** Nach außen ist immer alles gleich, ob jemand hier bekannt ist, schon einen Termin hat, ein falsches Geburtsdatum eintippt oder keine SMS möchte: Bildschirm, Länge der Antwort, Text und Zeitpunkt der SMS,
Angebot danach. Name und Terminart stehen nur mit Ihrer Freigabe und nur an die hinterlegte Nummer in der SMS. Eine eingetippte Handynummer kommt nie von selbst ins Verzeichnis. Das Angebot auf der Homepage nennt nur Uhrzeiten.

## Für die Entwicklung

`$k` ist immer das Modul (`kal_modul()`), `$wer` der Name der Person. Zeiten sind Unix-Sekunden, Tage `JJJJ-MM-TT`, Uhrzeiten `HH:MM`. Fehler mit Meldung für das Team:
`InvalidArgumentException` (Eingabe) und `Belegt` (Zeit nicht zu haben; `->einschieben` und `->mehr` sagen, welche Rückfrage weiterhilft).

**Warum nichts doppelt vergeben wird:** Jeder Termin belegt Kästchen von 5 Minuten in der Tabelle `zellen` mit dem Schlüssel Ressource + Spur + Kästchen. Zwei Termine
auf demselben Kästchen lehnt die Datenbank ab. Alle Schreibwege gehen über `Termine`; nie direkt in `termine`, `zellen` oder `kontingent` schreiben. Zahlen in Ausdrücken
mit `CAST(? AS INTEGER)` binden (PDO bindet Text).

| Klasse | Methoden |
|---|---|
| `Tagesplan` | `tag($k, $tag)` Zeilen (Termine und freie Zeiten), Zahlen, Schließung · `naechsterTag($k, $nach)` · `woche($k, $tag)` sieben Tage ab Montag |
| `Termine` | `vergeben($k, $in, $wer)` → id, neu, hinweise · `verlegen($k, $id, $in, $wer)` · `absagen` · `zurueckholen` · `allenAbsagen($k, $tag, $ids, $wer)` · `stand($k, $id, da\|fertig\|nicht_erschienen, $wer)` · `standZurueck` · `angabenAendern` · `eins($k, $id)` · `amTag($k, $tag, $auchWeg)` · `offeneAm($tag)` · `fuerPatient($k, $patient)` · `klaeren($k)` |
| `Terminarten` | `liste` · `eine` · `speichern($k, $kennung, $in)` · `zeiten` · `zeitenSpeichern($k, $kennung, $texte, $hoechstens)` · `zeitenText` · `ausserhalb` (nicht in der Sprechzeit) · `anliegen…`. Spalte `nr` = einzige Nummer nach außen (Link in der SMS, Homepage): fest, nie ein zweites Mal vergeben |
| `T2medSperre` | „In T2med gesperrt“ je Terminart: `bestaetigt` · `gilt` · `unbestaetigt` · `bestaetigen` · `offen` · `hinweis`; niemand liest die Bestätigungen sonst |
| `Frei` | `tag($kennung, $tag, $paket)` alle Plätze mit Grund, warum nicht frei (auch Tagessperre, Zeitsperre, Höchstzahl, Luft; **die einzige Stelle, die sagt, was frei ist**). Je Platz `luft` = liegt auf einer Luft, `sperre` = Id der Zeitsperre, `mehr` = nur nach Rückfrage · `luftZeiten($art, $von, $bis)` Luft eines Zeitraums, fest und unabhängig von Vergebenem · `mehrText` · `naechste($kennung, $paket, $anzahl, $ab, vm\|nm)` |
| `Tagessperre` | `gilt($tag)` · `setzen($tag, $sperren, $wer)` · `stand()` gesperrte Tage ab heute (Spalte `tage.gesperrt`) |
| `Zeitsperre` | gesperrte Zeiten (`zeitsperren`, Ausnahmen einzelner Tage in `zeitsperren_aus`): `setzen($in, $wer)` → id, neu (zweimal dasselbe oder ein Teil davon = eine Sperre) · `freigeben($id, $tag)` ohne Tag ganz · `zurueck` · `amTag` · `kommende` · `vorschau($in)` Termine und Online-Zeiten darin |
| `Kontakt` | `vorschlag($patient)` Handynummer aus dem Verzeichnis · `lage($eintrag, $handy)` ist die Nummer hinterlegt (`eigen`), steht dort eine andere (`anders`, `marke`), lässt sie sich eintragen? · `bestaetigen($patient, $handy, $wer)` beim Patienten eintragen, ersetzt nie · `sms($termin)` darf und kann eine SMS gehen? mit `fremd` für `PraxisherzPatienten::fremdFrage` und `lage` · `vonSelbst($sms)` auch ohne Rückfrage? · `mail($termin, $nurJa)` hinterlegte E-Mail-Adresse des Patienten oder der Grund, warum nicht; `$nurJa` = nur mit ausdrücklicher Zustimmung |
| `Nachricht` | `text($k, $termin, neu\|verlegt\|absage, $eigen)` einzige Stelle für den Wortlaut, auch für die Vorschau · `onlineText` ebenso für online Gebuchtes, mit Link zum Absagen (nie ein Punkt direkt dahinter: Am Handy gehörte er zur Adresse) · `senden` · `sendenAlle` · `zurueck` · `abgleichen` · `gescheitert` · `kuerzen($fassungen, $wann)` die erste Fassung, die an jedem Tag in eine SMS passt · `gruss($k)` Unterschrift |
| `Rueckgaengig` | `merken` (auch den dabei gesperrten Tag) · `offen($k, $login)` für `PraxisherzModul::rueckLeiste` · `ausfuehren` · `merkenEigen($login, $aktion, $daten)` für eigene Klassen der Aktionen |
| `Wunsch` | `lesen($text)` „in 6 Wochen“ verstehen · `suchen($art, $paket, $text, vm\|nm, $tage, $ohne)` freie Zeiten nach Tagen mit Hinweis |
| `Anliegen` | Termin am Anliegen des Telefons: `da` · `angebot` · `vergeben` (mit dem Code der Übergabe) · `merken`/`gemerkt` („Andere Zeit“) · `stand` · `zurueck` · `abgleichen` schreibt die Standdateien. Ein zweiter Termin am selben Anliegen: `Schon` |
| `Online` | Angebot für die Homepage: `schritt($k)` = Eingang übernehmen, Rückmeldung auswerten, Angebot rechnen, `soll.json` schreiben, fällige SMS ablegen (im Dienst und nach jedem Klick, nach einem Abbruch holt der nächste nach) · `speichern` · `anhalten`/`weiter` · `holen`/`stand` · `zuruecknehmen` · `zustand` aus\|halt\|wartet\|gelb\|rot\|an · `freigabe($art, $tag)` ab wann ein Tag hinausgeht · `warum($k, $tage)` Grund je freier Zeit, nur für das Team, aus denselben Regeln wie das Angebot · `draussen($von, $bis)` was bei der Homepage noch buchbar sein kann |
| `Verzug` | `heute` · `setzen($k, $minuten, $wer)`, 0 = aufgeholt; hält wartende SMS mit der früheren Angabe an · `lage($k)` wer bekommt eine SMS, wen anrufen (mit Grund), wer weiß es schon · `informieren($k, $minuten, $ids, $wer)` je Termin höchstens eine, mit Frist (`FRIST`). Hat jemand online gebucht und ist seine Nummer nicht die hinterlegte, zählt „keine SMS“ nicht (wie bei der Bestätigung): Sonst verriete die fehlende SMS, wer hier Patient ist. Eigene Art `verzug` in `nachrichten`: Sie zählt nie als „die SMS zum Termin“ (Tagesliste, Telefon, „nicht verschickt“) |
| `Absagelink` | Link zum Absagen in der SMS des Teams: `an`/`setzen` · `fehlt($k)` Grund, warum er gerade nicht geht, leer = bereit · `gilt($k)` · `text($code)`. Der Code steht nie in der Datenbank, nur sein Prüfwert (`termine.link_hash`); nach dem Verlegen führt er zum neuen Termin |
| `Aenderlink` | `adresse($k, $termin)` · `mitCode($code)`: **einzige Stelle, die die Adresse dieses Links baut** |
| `Verschieben` | `an` · `buchbar($art)` · `erlaubt` · `annehmen` neue Zeit über den Link, in der Schreibsperre des Eingangs: erst der neue Termin, dann ist der alte frei; ein Abbruch dazwischen lässt den alten stehen · `regeln` · `speichern` |
| `Erinnerung` | `lauf($k)` im Dienst `praxisherz-kalender-erinnern` (alle 5 Minuten, Marke `erinnern.an`): erst beanspruchen (Tabelle `erinnerungen`), dann ablegen, deshalb nie doppelt; je Weg nichts Neues, solange dort noch etwas wartet (`frei`) · `anhalten` holt aus dem Ausgang zurück · `lage($k, $termin)` **einzige Stelle, die sagt, ob, wann und warum nicht erinnert wird** (Versand, Tagesliste, Zahlen) · `text` Wortlaut · `zustimmen` meldet die mündliche Zustimmung an das Verzeichnis |
| `Zaehler` | `eintragen`/`weg` aus `Termine` · `fuer($k, $patient)` · `entschuldigt`/`zurueck` · `ausschalten` löscht alles. Ohne Einschalten tut kein Aufruf etwas |
| `Klaeren` | „Bitte klären“: `melden($grund, $termin)` · `offen` · `erledigt` · `freigeben` (unlesbare oder fehlende Buchung). Gründe in `GRUENDE` |
| `Woerter` | Notfall- und Krisenwörter, Schlagwörter der Anlässe, `fuerHomepage` |
| `Bon` | `drucker($k)` zugeordneter Bondrucker, leer = keiner · `gedruckt($id)` · `drucken($k, $id, $wer)` Terminzettel, wirft nie |
| `Aktionen` | `tun($k, $_POST, $login, $wer)` alle Knöpfe mit Recht; Liste in `RECHTE`, weitere in den eigenen Klassen aus `EIGENE` (jede mit `RECHTE`, `RUECK`, `tun`, `zurueck`, `rueckgaengig`, `nachVergeben`, `nachAbsagen`) · `recht($aktion)` · `zurueck($in, $fehler)` Seite nach einem Fehler |
| `Ansicht` | **Neue Stellen mit Angaben zum Patienten:** `self::name(…)` für Namen, sonst `data-kal-p` am Element; steht etwas in `title` oder `aria-label`, dazu `data-kal-kurz` mit dem Ersatz („Namen ausblenden“, `vorab.js`; Test `test_namen_ausblenden`). Rahmen, Kopf und gemeinsame Teile; davon erben `TagAnsicht`, `WocheAnsicht`, `VergebenAnsicht` (vergeben, verlegen, Angaben), `EinstAnsicht`, `SperrAnsicht` (Zeit sperren: Formular, Zeile, Liste). `Druck` ist eine eigene Seite ohne Rahmen. |

**Einhängestellen.** Diese Klassen ruft der Kalender schon überall, wo sie gebraucht werden; liefern sie '' oder nichts, steht dort nichts. Neues dort ergänzen, nicht in den Seiten (Test `tests/haken.php` ruft jede Stelle):

| Klasse | Wo sie steht |
|---|---|
| `ErinnerungAnsicht` | Tagesliste `zeile`, Menü „…“ `menue`, Formular „Absagen“ `absagen`; „Termin vergeben“ `haken` unter der SMS, `sagen` über dem Knopf (auch beim Verlegen), `auskunft` in der Antwort zum gewählten Patienten; Einstellungen `fold`, `wert`, `verpasst`, `aendern`, `vorbereitung` |
| `BuchungAnsicht` | `unterZeiten` unter den Zeiten von „Termin vergeben“ und „Verlegen“; Einstellungen `anruf` |
| `TagZeiten` | Kopf des Tages `ausnahme`, Streifen `streifen` (ab dem dritten als Zeile zum Aufklappen), Fußzeile `fuss`, Woche `woche`; `pruefwert` lässt die Liste neu laden |
| `Erinnerung`, `Zaehler`, `Zeitplaene`, `Kalendertage` | stündliche `Pflege`, `Hinweise`, Löschfristen (`Auskunft`), Zeile am Termin (`Zaehler::zeile`) |
| `Verschieben` | Pakete „verschieben“ der Homepage (`an`, `annehmen` in der Schreibsperre), eigene Felder der Terminart (`speichern`) |
| `erinnerung`, `zeiten`, `buchung` (`.css`, `.js` in `public/assets`) | eingebunden, sobald die Datei da ist. Skripte hören am `document` auf `kal:zeit` {beginn, satz} und `kal:patient` (Antwort zum Patienten, `null` = keiner; beim Tippen der Nummer noch einmal) |

Felder für `vergeben`: `kennung` (32 Hex, je Formular neu – macht den zweiten Klick unschädlich), `terminart`, `beginn` oder `tag` + `uhr`, `patient[nummer|vorname|nachname|geburtsdatum]`,
`handy`, `anliegen[]`, `anlass`, `beratung`, `rezept`, `au` mit `au_ab` oder `au_vor` (0–3 Tage vor dem Termin) und `au_tage`, `notiz`, `einschieben`, `mehr`, dazu in der Aktion `sms`, `fremd`, `stimmt`
(= die gezeigte Nummer: beim Patienten eintragen) und `anders` (= Marke aus `Kontakt::lage`: Abweichung wurde gezeigt; ohne sie geht nichts hinaus). `alle-absagen` nimmt `sperren`.

**Neue Datenbank-Fassung:** eigene Klasse `Umstellung…::tun(\PDO $pdo)`, eine Zeile in `Speicher::umstellen`, `VERSION` + 1, Rückbau in `tests/php/gleichzeitig_oeffnen.php`, Bestand der bisherigen in `tests/bestand`. Eine veröffentlichte Umstellung wird nie mehr geändert.
`termine.vereinbart` = wann der Termin vergeben, verlegt oder zurückgeholt wurde („Rückgängig“ ändert das nicht).

**Online-Zeiten gehören bis zur Bestätigung der Homepage:** Jede angebotene Zeit belegt eigene Kästchen (Tabelle `online`, Stand angeboten → wird_geholt → geholt, oder gebucht). `Termine::vergeben` lehnt sie ab wie
eine vergebene. Zurück kommt sie nur, wenn `ist.json` die Fassung ohne sie bestätigt, nie durch Zeitablauf; einzige Ausnahme ist „Zeiten zurücknehmen“ (Recht `einstellen`, mit Rückfrage). Neue Zeiten kommen gesammelt
zur vollen zehnten Minute dazu, SMS gehen im gemeinsamen Takt von zwei Minuten: So verrät nichts, was in der Praxis gerade geschah. **Neue Unterschiede zwischen bekannt und unbekannt gehören unter „Bitte klären“, nie nach außen**
(Test `online_gleich.php`). Dienst `praxisherz-kalender-online` (Marke `online.an`), Austausch mit dem Modul Homepage: `docs/MODUL-SCHNITTSTELLE.md`, „Akuttermin online“.

**Hinterlegt oder nicht** entscheidet nur `PraxisherzPatienten::seine`, **Name und Terminart** nur `$k->darfNennen()`. Hier keine eigenen Regeln ergänzen.

Eine Zeit bleibt buchbar, bis sie zu Ende ist (10:00–10:05 also bis 10:05). Ändert sich die Dauer, behalten vergebene Termine Uhrzeit und Länge.

Kleine Abfragen des Skripts (JSON): `POST /kalender/patient` (Handynummer, offene Termine, Lage der Nummer und Text der SMS zum gewählten Patienten), `GET /kalender/frei` (freie Zeiten eines Tages), `GET /kalender/stand`
(Prüfwert; ändert er sich, lädt die Tagesliste neu), `GET /kalender/wunsch` (freie Zeiten zur Wunschzeit), `GET /kalender/zeit-lage` (was in der Zeit liegt, die gesperrt werden soll), `POST /kalender/anliegen` (Schritte des Telefons, `docs/MODUL-SCHNITTSTELLE.md`, „Termin am Anliegen“),
`POST /kalender/online/holen` und `/online/stand` (online angebotene Zeit zurückholen). Kein Patient steht je in einer Adresse.

Tests: `php modules/kalender/tests/termine.php`, `gleichzeitig.php` (20 Prozesse), `sms.php`, `seiten.php`, `wunsch.php`, `anliegen.php`, `online.php`, `online_gleich.php` (nach außen gleich, Abbrüche, Gleichzeitigkeit), `absagelink.php` (Link in der SMS des Teams), `verschieben.php` (Verschieben per Link, Praxis hat abgesagt), `erinnerung.php`, `erinnerung_stau.php` (Versand gestört, Absage und Widerruf vor dem Versand, zwei Dienste zugleich), `zaehler.php`, `verzug.php` („Wir liegen zurück“), `umstellung.php` (Update aus jeder früheren Datenbank-Fassung mit echtem Bestand, `tests/bestand`; **neue Fassung ⇒ Bestand der bisherigen dort ablegen**), `alltag.php` (Zeit sperren, Luft, Freigabe, „Warum nicht online?“), `aufbau.php` (gemeinsame Stellen, jede Aktion einmal und mit Recht), `haken.php` (Einhängestellen), `woerter.php` (Notfall- und Krisenwörter gegen die Wortsuche der Homepage), im Browser `tests/browser/test_kalender.py`, `test_kalender_online.py` (Teamseiten), `test_kalender_alltag.py`, der ganze Weg mit Homepage in `modules/homepage/tests/termin.php` und `tests/browser/test_termin_ablauf.py`, und mit dem Telefon zusammen `tests/browser/test_termin_anliegen.py`. Vorschau: `scripts/modul-vorschau`, `/kalender/` (`PRAXISHERZ_KALENDER_JETZT` = fester Zeitpunkt, `VORSCHAU_KALENDER_ONLINE=1` = mit Online-Buchung und nachgestellter Homepage, `VORSCHAU_KALENDER_ALLTAG=1` = mit gesperrten Zeiten, Luft und Freigabe am Abend; danach `init-kalender-erinnern.php` = mit Erinnerung, Zähler und zweiter Terminart).
