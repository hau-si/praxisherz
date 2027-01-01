# Kalender

Termine der Praxis: Terminarten mit eigenen Zeiten und eigener Dauer, Vergeben am Empfang, Ankunft, Absage, SMS. Stand und Änderungen: `RELEASE.md`.

## Was es kann

- **Terminarten:** „Akuttermin“ ist dabei, weitere legen Sie selbst an. Zeiten je Wochentag und Dauer stehen in den Einstellungen und sind anfangs leer.
- **In die Akte:** Anlass, eigene Worte, Rezept- und AU-Wunsch einer Buchung gehen auf Klick am Termin in die T2med-Akte, als GDT-Datei an den PC, an dem geklickt wurde (Gerät „Praxisherz Kalender“ einmal in T2med importieren). Nichts geht von selbst hinaus,
  nichts doppelt; Notiz und Telefonnummer bleiben hier. Mit freigegebener T2med-Schnittstelle wird daraus ein Eintrag der Art Anamnese.
- **Andere Zeiten** (Einstellungen → Terminzeiten → „Andere Zeiten“): an einem Tag, nach oder vor dem Praxisurlaub, am Quartalsanfang oder Quartalsende (je 1 bis 4 Wochen oder 1 bis 20 Praxistage lang) oder ab einem Datum. Alles steht in einer Liste,
  es gilt immer die oberste passende Zeile; „gilt heute“ zeigt, welche das gerade ist. Beim Tippen steht darunter, wie viele Termine es werden, wann es das nächste Mal gilt und welche vergebenen Termine dann außerhalb liegen. Vergebene Termine bleiben immer.
  „Nach dem Praxisurlaub“ heißt: ab dem ersten Tag, an dem wieder geöffnet ist. Danach gelten von selbst wieder die gewohnten Zeiten.
- **Besondere Wochen** (Einstellungen → Terminzeiten, unten): alle Terminarten mit Quartalsanfang, Quartalsende, vor und nach dem Praxisurlaub in einer Tabelle, mit dem nächsten Datum. Ein Klick auf ein Feld: wie immer, keine Termine oder andere Zeiten.
  Gezählt werden nur Tage und Wochen, an denen die Praxis geöffnet hat. Praxisurlaub zählt ab sieben Kalendertagen am Stück, Wochenenden und Feiertage daneben mitgerechnet; Brückentag und langes Wochenende nie.
- **Andere Zeiten an diesem Tag** unter der Tagesliste, zum Beispiel zusätzliche Zeiten am Nachmittag. „Wieder wie immer“ nimmt es zurück.
- **Erstvorstellung:** mit einem Klick angelegt, für neue Patienten. Auf der Homepage heißt die Kachel „Ich bin neu in der Praxis“ (Plugin ab 0.22.0).
- **Fragebogen je Terminart:** ein Bogen aus dem Modul Fragebogen, auf Klick oder nach jeder Buchung von selbst. Der Bogen des Anlasses geht vor. Antworten und Gründe, warum er noch nicht hinausging, stehen am Termin.
- **Erst- und Zweitbesuch im Quartal, Versicherung:** je Terminart unter „Für welche Patienten“. Es zählt die Angabe des Patienten, das Team entscheidet. Akuttermine sind ausgenommen.
- **Unterbesetzt:** Je Terminart legen Sie fest, was an so einem Tag bleibt (alle Zeiten, nur jede zweite, keine; Vorgabe: alle). Der Knopf „Unterbesetzt“ unter der Tagesliste schaltet es für diesen Tag ein, „Aufheben“ wieder aus. Er erscheint nur,
  wenn mindestens eine Terminart dann weniger Zeiten hat. „Trotzdem eintragen“ geht weiter; online gehen diese Zeiten nicht hinaus. Ist im Modul Personal eine Mindestbesetzung eingetragen, gilt ein Tag von selbst als unterbesetzt, sobald zu viele fehlen; „Trotzdem alle Zeiten“ hebt es für den Tag auf.
  Warum jemand fehlt, erfährt der Kalender nie.
- **Höchstzahl** je Terminart am Tag und in der Woche, leer = ohne Grenze. Ist sie erreicht, fragt der Kalender das Team vor jedem weiteren Termin nach („An diesem Tag sind schon 3 von 3 vergeben.“). Es zählen auch eingeschobene
  Termine und online angebotene Zeiten. Online geht nur der eingestellte Anteil der Höchstzahl hinaus, nie mehr.
- **Freie Zeiten abgeben** (ab zwei Terminarten, Vorgabe nein): Was am selben Tag oder 1 bis 10 Praxistage vorher noch frei ist, dürfen andere Terminarten nutzen, die Sie auswählen. Der Satz darunter nennt das nächste Datum.
  Danach gehören die Zeiten beiden, wer zuerst kommt, bekommt sie. In der Tagesliste steht „von Check-up“ dahinter. Pausen und Luft der abgebenden Terminart bleiben frei. Wer für einen Tag „keine Termine“ einträgt, bekommt dort auch keine abgegebenen.
- **Arbeitsplätze aus dem Dienstplan:** Braucht eine Terminart einen Arbeitsplatz (Bereich der Basis, z. B. „Labor“), ist eine Zeit nur frei, wenn dort laut Modul Personal den ganzen Termin über jemand eingeteilt ist.
  Gleichzeitig gehen so viele Termine, wie Personen eingeteilt sind, höchstens so viele, wie der Arbeitsplatz Plätze hat. Ohne Dienstplan und ohne Standard gelten die Terminzeiten. Fällt jemand weg, bleiben die Termine; die überzähligen stehen unter „Termine klären“.
- **Personen, Arbeitsplätze und Geräte** (erst ab zwei Terminarten zu sehen): Anfangs teilen sich alle Terminarten den Eintrag „Praxis“, es läuft also immer nur ein Termin. Tragen Sie zum Beispiel die MFA und den Arzt einzeln ein und wählen Sie an der
  Terminart unter „Wer oder was gebraucht wird“, wer sie macht, gehen Blutabnahme und Akuttermin zur selben Zeit. „Gleichzeitig 2“ steht für zwei Plätze, zum Beispiel zwei Stühle; Räume und Geräte müssen zusätzlich frei sein.
  - Machen mehrere dieselbe Terminart, steht der Name klein am Termin und in der freien Zeile („frei bei Dr. Muster“); unter „Termin vergeben“ wählen Sie „Bei: egal“ oder eine Person. Beim Verlegen bleibt zuerst dieselbe Person gewählt.
    „Jede Person hat eigene Zeiten“ zeigt die Wochenzeiten je Person. „Zeit sperren“ geht für alle oder nur für eine Person.
  - Ist an der Person das Konto in Praxisherz gewählt, gilt genehmigter Urlaub aus dem Modul Personal auch hier; schon vergebene Termine stehen dann oben unter „klären“. Online steht je Uhrzeit höchstens ein Angebot, nie ein Name.
- **Pausen** je Terminart: Zeit davor und danach sowie der Abstand, in dem Termine beginnen. Der Patient sieht nur den Beginn.
- **Freie Zeiten** richten sich nach Urlaub, Feiertagen und Schließungen unter Praxis → Öffnungszeiten.
- **Tag und Woche:** Tagesliste mit dem nächsten Termintag daneben, Wochenansicht, Druck der Tagesliste (ohne Handynummern).
- **Jahr:** Wandkalender mit einer Zeile je Monat (am Handy Monatsblätter): Abwesende, Praktikanten, fremde Praxen, die wir vertreten, weniger Personal, Schließungen, Feiertage; ein Klick öffnet den Tag. Dieselben Angaben stehen als Marken an Tag und Woche.
  Was wo zu sehen ist, schaltet man unter Einstellungen → Anzeige. Abwesende und Praktikanten kommen aus dem Modul Personal, nie mit Grund.
- **Patient oben:** Der Patientenkopf steht wie in allen Modulen über die ganze Breite unter dem Seitenkopf; ohne Patienten ist er das Suchfeld. In der Woche erscheint er nur, wenn schon jemand gewählt ist.
- **Schnell vergeben:** Name tippen, ein Klick auf den nächsten freien Termin. Mit „+“ auch andere Zeiten, Anlass, Rezept und AU.
- **Wunschzeit** unter „Termin vergeben“: „in 6 Wochen“ antippen oder schreiben („in 3 Monaten“, „nach dem 15.03.“), dazu Vormittag oder Nachmittag, Wochentage oder ein Datum. Alle passenden freien
  Zeiten stehen auf einen Blick da, die nächstliegende ist gewählt. Passt nichts, steht das dabei, und das Nächstliegende erscheint ohne Vorauswahl. „Groß zeigen“ zeigt nur die freien Zeiten,
  zum gemeinsamen Ansehen am Tresen, ohne Angaben zu Patienten. Beim Akuttermin ist die Wunschzeit zugeklappt: Dort zählt der nächste freie Termin. Beim Verlegen und nach „Andere Zeit“ im Telefon ist sie offen.
- **Telefontermin:** Bei der Terminart steht unter „Name, Dauer und Hinweise“ der Haken „Die Praxis ruft den Patienten an“. Beim Vergeben kommt dann das Feld „Nummer für den Anruf“ dazu, vorbelegt aus dem
  Verzeichnis. SMS, Zettel und Tagesliste sagen „ab 10:20 Uhr“ statt „um“. Am Termin stehen „Anrufen“ (mit dem Modul Telefon klingelt zuerst Ihr Apparat, sonst steht die Nummer da), „Erreicht“ und „Nicht erreicht“;
  der Kalender zählt mit und bietet „Noch einmal anrufen“ an. Fragen Sie am Telefon zuerst, wer am Apparat ist, und sagen Sie erst danach, worum es geht. Hat jemand online
  unter einer Nummer gebucht, die nicht beim Patienten steht, ist das gelb markiert.
- **Mehrere Termine auf einmal:** „Mehrere Termine“ unter den freien Zeiten schlägt eine Reihe vor (zum Beispiel jede Woche, insgesamt 6) oder einen zweiten Termin danach. Ist eine Zeit vergeben oder die Praxis zu, steht
  gleich die nächstgelegene freie da, mit dem Grund. Jede Zeile lässt sich ändern oder weglassen; vergeben wird erst mit „6 Termine vergeben“, alle oder keiner. Es geht eine SMS für alle hinaus, ohne Link zum Absagen.
  In der Tagesliste steht „2 von 6“; beim Absagen wählen Sie „nur dieser“ oder „ab hier alle 4“. Hat die Praxis nur Akuttermine, fehlt die Zeile „Mehrere Termine“.
- **Blutabnahme mit Zusatzwerten:** Terminart mit einem Klick angelegt, ausgeschaltet und ohne Buchung durch Patienten. Der Fragebogen „Blutabnahme“ bringt Grund und gewünschte Pakete an den Termin (verschlüsselt, nur ein Wunsch, kein Vertrag).
  Am Termintag steht der nächste Schritt am Termin und in der Übersicht: „Vertrag ans Pad“, „Blut abgenommen“, „Rechnung und Zahlung“ (mit den Modulen Kasse und Signatur). „Werte ändern“ ergänzt Pakete, einzelne Werte und Werte mit Rechnung vom Labor. Ein vergessenes „Blut abgenommen“ lässt sich später nachtragen; ohne Unterschrift abgenommen heißt „nicht anfordern“, bis jemand „Doch angefordert“ wählt.
- **Laborliste** (`/kalender/laborliste`): Blutabnahmen eines Tages mit Uhrzeit, Patient, Grund, Werten der Praxis, Zusatzwerten und Unterschrift, zum Abhaken und Drucken. Ein Klick auf den Tropfen im Kopf des Tages öffnet sie: von heute aus für den nächsten Praxistag, sonst für den gezeigten Tag. Auf dem Ausdruck fehlt der Grund.
  Der Wunsch zieht beim Verlegen mit, ruht bei einer Absage und verschwindet, wenn der Termin einem anderen Patienten gehört. Auf Wunsch (Vorgabe aus) kommt der Bogen zwei Praxistage vorher noch einmal, nur mit Einwilligung in Erinnerungen und mit neutralem Text.
- **Termin davor:** zum Beispiel Blutabnahme 5 bis 9 Tage vor dem Arzttermin, beide in einem Zug. Wird der Arzttermin verlegt, meldet der Kalender einen Abstand, der nicht mehr passt; wird er abgesagt, entfällt auch die Blutabnahme.
- **Eingeladene Patienten** (Modul Auswertung): Terminlink nur bis zum letzten möglichen Tag, der Link zum Fragebogen in derselben Nachricht oder nach der Buchung, nie zwei Bögen. „Blutabnahme fehlt“ steht am Termin, „Fragebogen da, Termin fehlt“ unter „Bitte klären“.
- **Zweiter Termin danach** (Einstellung der Terminart, ab zwei Terminarten): zum Beispiel nach der Blutabnahme die Besprechung, frühestens 3 Werktage später. Dann genügt beim Vergeben ein Klick auf „Vorschlagen“.
  Wird ein Termin verlegt und der Abstand zu klein, sagt der Kalender es; hat der Patient selbst verschoben, steht es unter „Bitte klären“. Werktage sind die Tage, an denen die Praxis laut Öffnungszeiten offen ist.
- **Termin aus dem Telefon:** Am Anliegen stehen die nächsten freien Zeiten; ein Klick vergibt, schickt die SMS und erledigt das Anliegen (`modules/telefon/README.md`, „Termin geben“). „Andere Zeit“
  öffnet „Termin vergeben“ mit Patient, Nummer, Anlass und Wunsch nach Rezept oder AU. Am Termin steht „Zurück zum Anliegen“.
- **Warteliste:** Vormerken, wenn nichts passt: vier Wochen bis ein Jahr oder bis auf Weiteres (bei der Erstvorstellung vorgewählt), „Frühestens ab“, Tageszeit und Wochentage. Eigene Seite, wer am längsten wartet, steht oben;
  Blasen je Terminart, „Zeit frei“ und „Angebot läuft“; die nächsten freien Zeiten je Patient mit einem Klick anbieten, online angebotene werden vorher geholt. Ist die Wartezeit vorbei oder wartet jemand sechs Monate, fragt Praxisherz
  das Team „Noch aktuell?“. Gelöscht wird niemand von selbst. Nimmt jemand einen Termin wahr, den er schon vor dem Vormerken hatte, wartet er nicht mehr.
- **Regeln je Patient, Wartende:** Hinweise fürs Team, wenn eine Terminart nicht passt (bekannt, Versicherung, Alter, Höchstzahl je Quartal); „Bitte ansprechen“ und Online-Sperre nur nach einem Gespräch;
  wer wartet und wie lange, auf Wunsch mit Anmeldung über einen Aushang mit QR-Code. **Zahlen je Woche** nur als Summen. **Sprachwahl** auf der Homepage (Englisch, Türkisch, Ukrainisch, Russisch). Alles ab Werk aus.
- **Zettel:** Ist ein Bondrucker zugeordnet, druckt der Haken „Zettel für den Patienten drucken“ beim Vergeben und Verlegen einen Terminzettel mit Praxis, Tag, Uhrzeit und Telefonnummer. Name, Terminart und Anlass
  stehen nicht darauf. Mit dem Modul Terminzettel erscheint der Zettel in dessen Layout: mit Logo und QR-Code, wenn sie dort eingeschaltet sind. Ob Sie Zettel möchten, merkt sich der Browser für jede angemeldete Person; die SMS ist immer vorgewählt.
  Hat ein PC einen eigenen Drucker (Einrichtung → Arbeitsplätze → „Drucker je PC“), kommt der Zettel dort heraus.
- **Alle Termine mit einem Klick:** Der runde Drucker in der Zeile des Patienten druckt alle Termine ab morgen auf einen Zettel, nie den von heute. Dasselbe geht in der Übersicht des Patienten mit „Alle Termine drucken“, dort auch je
  Termin. Ein zweiter Druck fragt nach. Ohne Bondrucker öffnet die Übersicht eine Terminliste zum Drucken auf A4.
- **QR-Code „Ändern oder absagen“ auf dem Zettel:** derselbe persönliche Link wie in der SMS, ein Code für alle Termine (höchstens acht, ab Plugin 0.26.0; vorher nur für den nächsten). Er erscheint nur, wenn der Link zum Absagen gilt.
- **Absagen:** Sie wählen, wer absagt. „Patient sagt ab“ ist vorgewählt: Er bekommt auf Wunsch eine kurze Bestätigung per SMS, sonst nichts, und steht nie auf der Telefonliste. „Praxis sagt ab“: Er bekommt von selbst eine SMS, sonst eine E-Mail,
  mit dem Link zu einer neuen Zeit, wenn es online welche gibt. Geht beides nicht oder kommt es nicht an, steht er auf der Telefonliste. Beim Absagen aus einem Anliegen im Telefon ist es dasselbe Formular.
- **Termine** vergeben, verlegen, absagen, zurückholen, einschieben; „Ist da“, „Fertig“, „Nicht erschienen“ (nur vermerkt).
- **Der nächste Anrufer:** Nach dem Vergeben ist oben niemand mehr gewählt, damit niemand den Termin des vorigen Patienten bekommt.
- **Termine klären:** Passt ein Termin nicht mehr (Arbeitsplatz laut Dienstplan nicht besetzt, Person nicht da, Praxis geschlossen, Terminzeiten geändert), bleibt er und steht oben am Tag in einem Kasten je Tag und Grund; alle zusammen unter `/kalender/klaeren`.
  Je Termin eine Zeile mit Weg (SMS, E-Mail, anrufen), Vorschlag für die nächste freie Zeit (gleiche Terminart, mindestens 24 Stunden vorher, alle Regeln, höchstens 28 Tage weiter) und „Verlegen“, „Andere Zeit“, „Absagen“, dazu „Alle verlegen“, „Alle absagen“, „Patienten wählen selbst“
  (nur mit Verschieben online) und „So lassen“ (gilt, bis es schlimmer wird). Drei Minuten rückgängig, so lange wartet die Nachricht. Beginnt der neue Termin in der nächsten Stunde, geht keine mehr hinaus, dann wird angerufen. Wer eine neue Zeit noch nicht kennt, dem wird die abgesagt, die er kennt (`Klaerung::bekannt`). Wer keine bekommt oder bei wem sie scheitert, steht auf der Telefonliste unter „Neue Zeit sagen“. Von selbst geschieht nichts.
- **Arzt fällt aus:** Knopf neben den Zahlen des Tages (in der Woche unter „…“). Zeitraum antippen (heute ab jetzt, morgen, bis Freitag, anderer Zeitraum), ab zwei Personen auch, wer ausfällt. Darunter steht, wie viele Termine es sind, wer eine
  SMS oder E-Mail bekommt, wen Sie anrufen müssen und wie der Text lautet. Ansehen ändert nichts; ein Klick sagt ab und sperrt die Zeit für neue Termine. Für heute sind es zwei Klicks.
  - Die Nachrichten gehen erst nach 3 Minuten hinaus; so lange nimmt „Rückgängig“ alles zurück. Reihenfolge: SMS an die hinterlegte Nummer, E-Mail nur mit Einwilligung im Verzeichnis, sonst die Telefonliste. Scheitert eine SMS, folgt die E-Mail
    oder die Telefonliste. Fallen mehrere Termine eines Patienten aus, steht alles in einer Nachricht. Zuerst kommt, wessen Termin am nächsten ist; höchstens 50 SMS je Stunde (40, wenn der Termin noch mehr als einen Tag hin ist, damit die Bestätigungen neuer Online-Termine nicht warten). Wer deshalb zu spät dran wäre, steht auf der Telefonliste.
  - Nehmen Sie einen eben vergebenen neuen Termin zurück, geht die Absage doch noch hinaus, oder der Patient steht wieder auf der Telefonliste. Niemand bleibt ohne Nachricht und ohne Zeile.
  - In der Nachricht steht nie ein Grund. Stehen die Zeiten der Terminart auf der Homepage, enthält sie einen Link zu einer neuen Zeit, sonst „Bitte rufen Sie uns an.“ Unter „Text ändern“ wählen Sie stattdessen eine Vertretung (nur für dringende Terminarten) oder „Wir rufen an“.
  - Die Zeiten des ersten Tages danach gehen gleich online, wenn die Terminart online buchbar ist. Wer für diese Zeit schon gebucht hat oder dazukommt, steht rot oben: „Auch absagen“ oder „Behalten“. Von selbst wird niemandem abgesagt.
  - **Früher zurück** und **Länger weg** stehen auf der Telefonliste. Wer noch nichts von der Absage weiß, dessen Termin steht dann einfach wieder; alle anderen kommen auf Wunsch auf die Telefonliste.
  - Sagen Sie einen einzelnen Termin ab, der aus einem Anliegen kam, und bekommt der Patient keine Nachricht, steht er ebenfalls auf der Telefonliste (nicht, wenn „Patient sagt ab“ gewählt ist).
  - Homepage und Telefonansage erfahren davon nichts. Ist die ganze Praxis zu, führt ein Knopf zu Praxis → Öffnungszeiten, Zeitraum und Art sind schon eingetragen.
- **Telefonliste** (Kasten oben auf Tag und Woche): frühester Termin zuerst, gleiche Nummer untereinander. „Anrufen“ wählt über das Modul Telefon und zeigt den anderen, dass Sie gerade anrufen; mehrere arbeiten gleichzeitig daran. Ruft ein Patient selbst an, suchen Sie oben seinen Namen, klicken auf „Neuer Termin“ und tippen eine Zeit an; wartet seine SMS noch, geht sie nicht mehr hinaus.
  In der Zeile stehen die nächsten freien Zeiten der Terminart: antippen, fertig. Sonst „Erreicht, kein neuer Termin“ oder „Nicht erreicht“ (kommt nach 15 Minuten wieder), dazu eine kurze Notiz. „Alle Absagen“ zeigt auch, wer eine Nachricht bekommen hat, falls jemand zurückruft. Druck für den Notfall.
- **Tag für neue Termine sperren:** Vergebene Termine bleiben, bewusst einschieben geht weiter, ein Klick hebt die Sperre auf. Die Sperre gilt nur in diesem Kalender, nicht für die Öffnungszeiten.
- **Zeit sperren**, zum Beispiel für Teambesprechung oder Hausbesuch: in der Tagesliste über „Zeit sperren“ oder „…“ an einer freien Zeit, in der Woche über „…“ am Tag. Nur dieses Mal oder jede Woche,
  auf Wunsch bis zu einem Datum und mit kurzem Grund (bitte ohne Patientennamen). Vorher steht da, welche Termine darin liegen; sie bleiben. Die Sperre ist eine Zeile mit „Freigeben“, bei „jede Woche“
  nur für diesen Tag oder ganz. Alle Sperren stehen unter Einstellungen → Gesperrte Zeiten. Öffnungszeiten, Mitteilungen und Telefonansagen ändern sich nicht.
- **Namen ausblenden:** Das Auge in Tag und Woche blendet Namen, Geburtsdaten, Nummern, Anlässe und Notizen aus, auch die gewählte Patientin oder den gewählten Patienten. Uhrzeiten und Knöpfe bleiben.
  An der Stelle des Patientenkopfs steht dann „Namen ausgeblendet“ mit dem Knopf „Namen einblenden“. Es gilt in diesem
  Tab, bis Sie wieder darauf klicken, auch nach dem Neuladen. Gedruckt wird wie immer. Eintragen, Verlegen und Angaben ändern geht erst, wenn zu sehen ist, um wen es geht.
- **Meldungen am Tag:** Höchstens zwei Streifen stehen offen über der Liste, das Wichtigste zuerst: Verzug, angehaltene Online-Buchung, gesperrter Tag, andere Zeiten, unterbesetzt. Weitere sind eine Zeile zum Aufklappen.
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
- **Akuttermin am Telefon buchen** (Vorgabe aus, nur mit dem Modul Telefon): Wer anruft, drückt nach „Termin“ die 1 und wählt mit einer Taste eine von höchstens drei freien Zeiten, heute oder am nächsten Termintag. Den Namen spricht er auf Band,
  bestätigt wird per SMS mit Link zum Absagen; ohne Handynummer hört er die Zeit zweimal. Alle anderen Terminwünsche nimmt das Telefon auf wie bisher.
  - Es gelten dieselben Regeln wie online (Minuten vorher, Luft, Höchstzahl, unterbesetzt, gesperrte Tage). An jedem Tag bleiben zwei freie Zeiten beim Team; was auf der Homepage steht, bleibt dort.
  - **Krankschreibung:** Nach der Buchung fragt das Telefon, ob eine gebraucht wird. Drückt der Anrufer die 1, steht am Termin „AU-Wunsch erfragen“ wie bei der Online-Buchung ohne Tage. Der Hinweis bleibt, bis Tage eingetragen sind oder jemand den Haken „AU-Wunsch noch offen“ herausnimmt. Abschaltbar im Modul Telefon unter „Akuttermin buchen“.
  - **Weitere Terminarten am Telefon:** je Terminart ein eigener Schalter, ab Werk aus, höchstens vier zusammen. Name in der Ansage, wie weit im Voraus (7, 14 oder 28 Tage) und bis wann vorher sind einstellbar; angeboten wird an bis zu drei verschiedenen Tagen die früheste Zeit.
  - Das Telefon spricht höchstens 600 verschiedene Zeitansagen. Bei Akutterminen von 5 Minuten reicht das für etwa 7 Stunden an jedem Werktag; sind es mehr, sagt der Kalender das und das Telefon nimmt auf wie bisher.
  - Solange jemand wählt, höchstens 5 Minuten, steht an der Zeit „wird gerade am Telefon vergeben“.
  - Der Termin heißt zuerst „ohne Namen“ und steht unter „Bitte klären“: „Aufnahme anhören“ öffnet das Anliegen im Telefon, dort ordnen Sie den Patienten zu. Von selbst geschieht das nie, denn Rufnummern lassen sich fälschen.
  - **Anhalten:** ein Klick auf der Tagesseite, ohne Rückfrage. Bei ungewöhnlich vielen Buchungen fragt der Kalender nach; höchstens 3 am Tag je Rufnummer, 10 je halbe Stunde und 30 am Tag insgesamt.
  - Geht etwas nicht, nimmt das Telefon auf wie bisher, und auf der Tagesseite steht, woran es liegt. Das Gespräch mit der KI am Telefon bucht nicht.
- **Weitere Terminarten online** (je Terminart unter „Online buchen und absagen“, Vorgabe aus; nötig: Plugin ab 0.19.0): „Nur mit Terminlink“ oder „Für alle auf der Homepage“. Dazu der Name auf der Homepage, bis wann im Voraus
  und bis wann vorher gebucht werden kann und wie viele Zeiten online gehen; darunter steht gleich, wie viele das sind. „Für alle“ geht erst, wenn die Notfall- und Krisenwörter geprüft sind. Der Akuttermin bleibt davon unberührt.
- **Frage vor der Buchung** (je Terminart, freiwillig): eine Ja/Nein-Frage, zum Beispiel „Haben wir die Blutabnahme mit Ihnen vereinbart?“, und ein Hinweis bei der anderen Antwort. Nur Organisatorisches, nie Beschwerden.
  Die Antwort bleibt im Browser des Patienten. Beim Terminlink wird nicht gefragt.
- **Patient wählt selbst** (Terminlink): Unter „Termin vergeben“ schickt ein Knopf dem Patienten per SMS einen Link, über den er selbst eine Zeit wählt, ohne Namen oder Geburtsdatum einzutippen. Sie wählen nur, ab wann. Der Link gilt
  14 Tage und für einen Termin; Zeiten werden erst reserviert, wenn ein Link unterwegs ist. Die SMS geht erst hinaus, wenn die Zeiten auf der Homepage stehen, und nie, wenn dort inzwischen keine passende mehr frei ist. Hat jemand den Link nicht benutzt oder kam die SMS nicht an,
  steht es unter „Bitte klären“ mit „Termin vergeben“, „Noch einmal schicken“ und „Erledigt“. Alle Links der letzten 30 Tage: „Terminlinks unterwegs“ auf der Tagesseite. „Noch einmal schicken“ behält „Frühestens“.
  Bucht jemand mit einem Link, der für diese Zeit nicht galt (schon benutzt, andere Terminart, zu früh), steht der Termin trotzdem da und zusätzlich unter „Bitte klären“. Am Anliegen im Telefon geht dasselbe.
- **Absagen per Link:** Ist das Modul Homepage mit Ihrer Internetseite verbunden, enthält auch die SMS zu Terminen, die Sie selbst vergeben oder verlegen, den Link „Absagen“. Sagt der Patient dort ab, ist die Zeit
  sofort frei; unter der Tagesliste steht „1 abgesagt, vom Patienten“, und das Anliegen im Telefon erfährt es. Ausschalten unter Einstellungen → Erinnerung und SMS; geht auch, wenn die Online-Buchung aus ist (dann mit Plugin ab 0.17.0).
- **Verschieben per Link** (je Terminart, Vorgabe aus; nötig: Plugin ab 0.18.0 und eine Terminart, die online für alle buchbar ist): Hinter dem Link der SMS wählt der Patient selbst eine neue Zeit. Der alte Termin
  wird erst frei, wenn der neue feststeht. Bei mehreren Ärzten bleibt es derselbe, wenn er dann da und frei ist. Wurde die gewählte Zeit gerade erst gesperrt, bleibt der alte Termin, und der Wunsch steht unter „Bitte klären“. Einstellen unter Einstellungen → Online buchen → „Wenn Patienten absagen oder verschieben“: bis wann das geht, ab wann vorher eine Warnung kommt und ihr Text.
  War der Praxisserver aus, zählt, wann die Absage auf der Homepage ankam. Geht ein Wunsch nicht auf (schon dreimal verschoben, Sprechstunde schon begonnen …), gilt der Termin weiter, und der Wunsch steht unter „Bitte klären“ mit „Verlegen“.
- **Die Praxis sagt ab, der Patient wählt neu:** Lässt die Terminart das Verschieben zu, enthält die SMS zur Absage einen Link zu einer neuen Zeit. Bei „Arzt fällt aus“ genügt es, dass die Zeiten der Terminart auf der Homepage stehen. Er gilt bis 7 Tage nach dem abgesagten Termin.
  Bei Terminarten „nur mit Terminlink“ steht stattdessen ein Terminlink darin, 14 Tage gültig. Sind weniger Zeiten frei als Patienten, bekommen ihn die frühesten Termine, die anderen lesen „Bitte rufen Sie uns an.“; die Vorschau sagt, wie viele. Hat die Homepage den Link nach 3 Minuten nicht bestätigt oder ist beim Versand keine Zeit mehr frei, geht die Absage ohne ihn hinaus.
  Gehörte der ausgefallene Termin zu einer Reihe oder folgt ihm ein zweiter, nimmt der neue seinen Platz ein; passt der Abstand nicht mehr, steht es unter „Bitte klären“.
  Sagt der Patient selbst ab, steht nie ein Link in der Bestätigung.
- **Terminerinnerung** (Vorgabe aus): einen Tag, zwei Tage oder eine Woche und einen Tag vorher, ab der Uhrzeit, die Sie wählen, per SMS oder E-Mail, nur bei den angehakten Terminarten. Sie geht nur an Patienten, bei denen
  „Terminerinnerung: ja“ im Verzeichnis steht, und nur an die dort hinterlegte Nummer oder Adresse. Wer am Telefon zustimmt, wird mit einem Klick eingetragen: beim Vergeben „Darf an Termine erinnert werden“ oder später „…“ → „Hat Erinnerungen zugestimmt“.
  In der Tagesliste steht je Termin, wann erinnert wird oder warum nicht. Verschickt wird nur zwischen 8 und 20 Uhr, je Termin und Zeitpunkt einmal, nie später als drei Stunden vorher und nie, wenn der Termin gerade erst vergeben wurde.
  Scheitert der Versand, steht „Erinnerung nicht verschickt“ am Termin und ein Hinweis auf der Startseite; von selbst wiederholt wird sie nicht. Alle anderen warten, bis der Versand wieder geht.
  Wird der Termin abgesagt oder verlegt oder die Zustimmung widerrufen, während die Erinnerung noch im Ausgang liegt, holt der Kalender sie zurück. Solange ein Termin unter „Termine klären“ steht (Praxis geschlossen, andere Zeiten, Arzt nicht da), wird nicht erinnert.
- **Automatischer Anruf vor dem Termin** (Vorgabe aus, mit dem Modul Telefon): für Patienten, die weder SMS noch E-Mail bekommen können und Anrufen ausdrücklich zugestimmt haben. Eine Computerstimme fragt nach dem Geburtsdatum, sagt dann Tag und Uhrzeit
  und nimmt eine Taste an: 1 ich komme, 2 anderer Termin, 3 absagen, 9 keine Anrufe mehr. Angerufen wird am letzten offenen Praxistag davor, in den eingestellten Stunden, höchstens dreimal und nur bis zur Höchstzahl am Tag; eine Leitung bleibt frei.
  Der Name wird nie gesagt, die Terminart nur mit Ihrer Freigabe (Praxis → Texte und Signatur). Wer nicht zu erreichen war oder einen anderen Termin möchte, steht unter „Bitte klären“. Mit „Probe anrufen“ hören Sie den Anruf vorher am eigenen Telefon.
- **Vorbereitung** (je Terminart, freiwillig), zum Beispiel „Bitte nüchtern kommen.“: Steht beim Vergeben als „Bitte sagen: …“, am Termin unter „…“ und auf dem Zettel. Auf der Homepage nur mit eigenem Haken, in SMS und E-Mail nie.
- **Verpasste Termine** (Vorgabe aus): zählt je Patient, was in den letzten 12 Monaten nicht erschienen, kurzfristig abgesagt oder verschoben war. Nur eine graue Zeile für das Team: Niemand wird gesperrt, niemand erfährt davon.
  Was die Praxis absagt oder verlegt, zählt nie; am Telefon zählt eine kurzfristige Absage nur mit dem Haken „Als kurzfristig abgesagt zählen“. „Entschuldigt“ löscht einen Eintrag, Ausschalten löscht alle. Bitte vorher rechtlich prüfen lassen.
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

Der Tag: wer kommt, wer schon da ist und was noch frei ist.

![Tagesliste im Kalender mit vergebenen und freien Akutterminen](../../docs/screenshots/kalender-tag.png)

Termin vergeben: Wunschzeit antippen, Zeit wählen, der Text der SMS steht daneben.

![Termin vergeben: Wunschzeit, freie Zeiten und der Text der SMS](../../docs/screenshots/kalender-vergeben.png)

![Wochenansicht im Kalender mit freien und vergebenen Terminen](../../docs/screenshots/kalender-woche.png)

![Jahr als Wandkalender mit Abwesenden, Praktikanten, Vertretungen und Praxisurlaub](../../docs/screenshots/kalender-jahr.png)

Arzt fällt aus: Vor dem Klick steht da, wer eine Nachricht bekommt und wen die Praxis anruft. Danach führt die Telefonliste durch die Anrufe.

![Arzt fällt aus: Zeitraum, betroffene Termine und Text der Nachricht](../../docs/screenshots/kalender-ausfall.png)

![Telefonliste mit Patienten, die angerufen werden müssen, und freien Zeiten zum Antippen](../../docs/screenshots/kalender-telefonliste.png)

Am Handy des Patienten: links Akuttermin auf der Homepage buchen, rechts der Terminlink „Patient wählt selbst“.

![Warteliste mit freien Zeiten zum Anbieten](../../docs/screenshots/kalender-warteliste.png)

<img src="../../docs/screenshots/kalender-online-handy.png" width="300" alt="Akuttermin am Handy buchen: nächster freier Termin und weitere Uhrzeiten"> <img src="../../docs/screenshots/kalender-terminlink-handy.png" width="300" alt="Terminlink am Handy: Patient wählt seinen Termin selbst">


## Was man braucht

Nichts außer der Basis. Für SMS eine SMS-Verbindung unter Einrichtung → Verbindungen, für Zettel einen Bondrucker unter Einrichtung → Drucker → „Wofür welcher Drucker?“,
für Termine am Anliegen das Modul Telefon, für „Am Telefon buchen“ ebenso, für „Online buchen“ das Modul Homepage mit Plugin ab 0.16.0 (Verschieben ab 0.18.0) und eine SMS-Verbindung,
für die Erinnerung eine SMS- oder E-Mail-Verbindung und die Zustimmung der Patienten,
damit unterbesetzte Tage, Urlaub einzelner Personen und der Dienstplan der Arbeitsplätze von selbst gelten, das Modul Personal.

## Einrichten

1. Kalender → Einstellungen → Terminzeiten: Zeiten je Wochentag eintragen, z. B. „10-11“. Name, Dauer, Hinweis in der SMS, Pausen, Luft, Höchstzahl und „Wenn wir unterbesetzt sind“ stehen darunter bei „Mehr zu dieser Terminart“.
2. Dieselben Zeiten in T2med sperren und „In T2med gesperrt“ drücken. Praxisherz und T2med wissen nichts voneinander. Kommen später andere Zeiten dazu, erscheint der Hinweis wieder, nur für das Neue. Nach jedem Urlaub und Quartal wird neu gefragt; ändern Sie „Jede Woche“, auch nach den anderen Zeiten, die bisher darin lagen.
3. Freiwillig, Kalender → Einstellungen → Online buchen: Notfall- und Krisenwörter ärztlich prüfen, beide Haken setzen, „Online-Buchung einschalten“. Name und Zeit der Bestätigung stehen dabei. Neue
   Terminzeiten gehen erst online, wenn auch sie bestätigt sind. Ob Buchungen ankommen, zeigen die Tagesseite und Homepage → Einstellungen → Online-Anfrage.
4. Freiwillig, Kalender → Einstellungen → Am Telefon buchen: Haken setzen, „Einschalten“. Nötig sind im Telefon der einfache Ablauf und eine Stimme; die Ansagen entstehen in den nächsten Minuten. Der Satz oben sagt, ob alles läuft.

## Rechte

| Recht | erlaubt |
|---|---|
| `kalender` (für MFA vorgeschlagen) | Termine sehen, vergeben, verlegen, absagen, abhaken, SMS, Verzug eintragen und Patienten informieren, Tag und Zeiten sperren und freigeben, Luft vergeben, Online-Zeiten holen, klären, Online-Buchung und Buchen am Telefon anhalten, Terminlinks schicken und zurückziehen, andere Zeiten an einem Tag, Unterbesetzt, Zustimmung zu Erinnerungen eintragen, „Entschuldigt“ |
| `absagen_alle` (für MFA vorgeschlagen) | „Arzt fällt aus“: eintragen und Termine absagen, zurücknehmen, früher zurück, länger weg. Die Telefonliste bearbeitet jeder mit dem Recht `kalender` |
| `sperren` | Nach einem Gespräch eine befristete Online-Sperre setzen und aufheben (Vorgabe: nicht für MFA) |
| `einstellen` | Terminarten, Zeiten, andere Zeiten, Pausen, Luft, Höchstzahl, unterbesetzt, freie Zeiten abgeben, Personen, Arbeitsplätze und Geräte, „In T2med gesperrt“, Anlässe, Online buchen (auch weitere Terminarten), Akuttermin am Telefon, Frage vor der Buchung, Verschieben, Erinnerung, Vorbereitung, Zähler, Notfallwörter, Löschfrist |

## Datenschutz

Name, Geburtsdatum, Patientennummer, Handynummer, Anlass und AU liegen verschlüsselt in `kalender.db`; im Klartext stehen nur Zeit, Terminart, Stand, die
angetippten Anlässe (als Nummer) und die Kennung des Anliegens, aus dem ein Termin kam. Der Pflege-Dienst löscht Termine samt Verlauf nach der Frist (Vorgabe 14 Tage). Hinweise, Adressen und Protokolle nennen keinen Patienten.
Bei „Arzt fällt aus“ wird nirgends gefragt oder gespeichert, warum jemand fehlt; Notizen der Telefonliste sind verschlüsselt und werden mit dem Termin gelöscht, offene Zeilen bleiben bis zu 14 Tage länger.
Gezählte Termine (nur wenn eingeschaltet) bleiben 12 Monate, auch wenn der Termin schon gelöscht ist: Tag, Art und Terminart. So lange bleiben auch die Angaben zur Person verschlüsselt gespeichert.

**In die Akte:** Zum Termin merkt sich der Kalender nur, wann und von wem übergeben wurde, und einen Prüfwert der Angaben, nie den Text. Der Vermerk wird mit dem Termin gelöscht.

**Automatischer Anruf:** Das Telefon erfährt die Nummer erst kurz vor dem Wählen und Tag, Uhrzeit und Terminart erst nach dem richtigen Geburtsdatum, alles verschlüsselt. Gespeichert wird am Termin nur, wie der Anruf ausging. Die Zustimmung steht als Prüfwert
mit Name des Teams und Datum im Kalender und gilt drei Jahre. Ob diese Form der Zustimmung genügt, bitte selbst rechtlich prüfen lassen.

**Online:** Nach außen ist immer alles gleich, ob jemand hier bekannt ist, schon einen Termin hat, ein falsches Geburtsdatum eintippt oder keine SMS möchte: Bildschirm, Länge der Antwort, Text und Zeitpunkt der SMS,
Angebot danach. Name und Terminart stehen nur mit Ihrer Freigabe und nur an die hinterlegte Nummer in der SMS. Eine eingetippte Handynummer kommt nie von selbst ins Verzeichnis. Das Angebot auf der Homepage nennt nur Uhrzeiten.

**Am Telefon gebucht:** Der Anrufer hört immer dasselbe, ob seine Nummer hinterlegt ist, er schon einen Termin hat oder eine Grenze erreicht ist (dann „nichts frei“). Die Rufnummer kommt verschlüsselt vom Telefon und steht nur am Termin;
die Beschwerden bleiben als Aufnahme im Telefon. Zeiten, die jemand hörte und nicht nahm, sind nach einem Tag gelöscht, Buchungen mit dem Termin.

## Für die Entwicklung

`$k` ist immer das Modul (`kal_modul()`), `$wer` der Name der Person. Zeiten sind Unix-Sekunden, Tage `JJJJ-MM-TT`, Uhrzeiten `HH:MM`. Fehler mit Meldung für das Team:
`InvalidArgumentException` (Eingabe) und `Belegt` (Zeit nicht zu haben; `->einschieben` und `->mehr` sagen, welche Rückfrage weiterhilft).

**Warum nichts doppelt vergeben wird:** Jeder Termin belegt Kästchen von 5 Minuten in der Tabelle `zellen` mit dem Schlüssel Ressource + Spur + Kästchen. Zwei Termine
auf demselben Kästchen lehnt die Datenbank ab. Alle Schreibwege gehen über `Termine`; nie direkt in `termine`, `zellen` oder `kontingent` schreiben. Zahlen in Ausdrücken
mit `CAST(? AS INTEGER)` binden (PDO bindet Text).

| Klasse | Methoden |
|---|---|
| `Tagesplan` | `tag($k, $tag)` Zeilen (Termine und freie Zeiten), Zahlen, Schließung · `naechsterTag($k, $nach)` · `woche($k, $tag)` sieben Tage ab Montag |
| `Termine` | `vergeben($k, $in, $wer)` → id, neu, hinweise · `verlegen($k, $id, $in, $wer)` · `absagen` · `zurueckholen` · `stand($k, $id, da\|fertig\|nicht_erschienen, $wer)` · `standZurueck` · `angabenAendern` · `eins($k, $id)` · `amTag($k, $tag, $auchWeg)` · `fuerPatient($k, $patient)` · `klaeren($k)` |
| `Akte` | Angaben der Buchung in die Akte über `PraxisherzRueckweg`: `text($termin)` einzige Stelle für den Wortlaut · `lage` für die Anzeige (schreibt nie) · `eintragen` · `nachgesehen` · `quittungen` · `umziehen` beim Verlegen. Knöpfe `AkteAnsicht`, `AkteAktionen` |
| `Terminarten` | `liste` · `eine` · `speichern($k, $kennung, $in)` · `zeiten` · `zeitenSpeichern($k, $kennung, $texte, $hoechstens)` · `zeitenText` · `ausserhalb` (nicht in der Sprechzeit) · `anliegen…`. Spalte `nr` = einzige Nummer nach außen (Link in der SMS, Homepage): fest, nie ein zweites Mal vergeben |
| `T2medSperre` | „In T2med gesperrt“ je Zeile und Zeitraum (`t2med_gesperrt`): `bestaetigt` · `gilt` · `amTag` · `unbestaetigt` · `bestaetigen` · `bestaetigenPosten` nur, was gezeigt wurde (Prüfwert); bei anderen Zeiten zählt die bestätigte gewöhnliche Woche nur, solange die Zeit dort noch steht · `offen` · `hinweis`; niemand liest die Bestätigungen sonst |
| `Zeitplan` | nur lesen: `fuer($kennung, $tag, $paket)` und `fenster(…)` **welche Zeile an einem Tag gilt** – Rang Tag > nach dem Urlaub > vor dem Urlaub > Quartalsanfang > Quartalsende > jede Woche (jüngster Stand) · `zeilen` für die Liste · `text` · `zahl`. Zeiten eines Tages nie an anderer Stelle bestimmen |
| `Zeitplaene` | schreiben: `speichern` · `loeschen` · `tagSetzen` · `tagWieImmer` · `probe` und `probeLoeschen` (rechnen den Satz mit Zahlen und die betroffenen Termine, schreiben nie) · `naechstes` · `aufraeumen` |
| `Kalendertage` | Praxistage, Praxisurlaub (ab `URLAUB_MIN` Kalendertagen am Stück) und Quartale: `am($regel, $tag, $wochen, $paket, $tage)` · `alle` · `naechstes` · `urlaube`. Gezählt wird nur, was offen ist; `$tage` > 0 geht vor den Wochen. `merken` hält beendete Urlaube (`praxisurlaube`) und offene Tage (Einstellung `praxistage`) fest, weil die Basis Vergangenes nicht mehr meldet |
| `BesondereWochenAnsicht` | Tabelle „Besondere Wochen“ und ihr Formular; keine eigenen Regeln, liest `Zeitplan`, schreibt über `Zeitplaene` (Aktion `woche-speichern`) |
| `Besetzung` | `knapp($tag)` ist der Tag unterbesetzt und woher (`quelle`) · `setzen` · `speichern($kennung, 100\|50\|0)`. `lesen` = Meldung des Moduls Personal (`besetzung.json` im Austauschordner `kalender_personal`), jede Angabe geprüft, `null` = nichts gemeldet · `weg($login, $tag)` ganz\|vm\|nm · `personal()` ''\|ohne\|an |
| `Obergrenze` | Höchstzahl am Tag und in der Woche: `rest($kennung, $tag, $ohne)` was noch geht, mit dem Satz für die Rückfrage · `speichern` · `wert`. Gezählt wird beim Vergeben noch einmal in der Schreibsperre |
| `Abgeben` | `fenster(…)` geliehene Zeiträume eines Tages (negative Kennung, `geliehen` = Name, `quelle` = Terminart) · `offenAb($art, $tag, $paket)` erster Tag, ab dem andere sie nutzen dürfen · `moeglich($von, $an)` Grund, warum nicht · `speichern` · `satz`. Geliehenes geht nie weiter; der Termin merkt es sich in `termine.reserve` |
| `Mitanzeige` | was Tag, Woche und Jahr mit anzeigen: `lesen` = `plan.json` des Moduls Personal, jede Angabe geprüft · `marken` je Tag · `zeitraeume` und `knappe` fürs Jahr · `an`/`setzen` je Angabe und Ansicht (`zeigt_<art>_<wo>`). Wirkt nie auf freie Zeiten |
| `JahrAnsicht` | Jahr als Wandkalender; `jahr.css` macht in schmalen Fenstern Monatsblätter daraus |
| `Dienstplan` | Meldung des Moduls Personal, wie viele wann an welchem Arbeitsplatz eingeteilt sind (`dienste.json` im Austauschordner `kalender_personal`, nur Zahlen, nie Namen): `lesen` prüft jede Angabe, `null` = keine Grenze · `amTag($bereich, $tag)` Zahl je fünf Minuten, `null` = keine Angabe · `zustand()` ''\|ohne\|an · `ueber` überzählige Termine · `bereiche`/`bereicheMerken` Bereiche der Basis · `fehlend` gelöschte Bereiche, die noch gebraucht werden |
| `Ressourcen` | Personen, Arbeitsplätze (`bereich` > 0, `spuren` = Plätze), Räume und Geräte: `liste` · `personen` · `bedarf($kennung)` eine der Personen, der Arbeitsplatz (`platz`) und alle Geräte · `arbeitsplatz($bereich, $name)` Eintrag dazu · `ausKonten` · `weg($ids, $tag)` wer laut Personal fehlt · `jeTermin($tag)` wer einen Termin hat · `speichern` · `schalten` · `loeschen` · `bedarfSpeichern`. Wer einen Termin hat, steht nur in den Kästchen (`zellen`). Eintrag 1 („Praxis“) bleibt immer |
| `Frei` | `tag($kennung, $tag, $paket)` alle Plätze mit Grund, warum nicht frei (auch Tagessperre, Zeitsperre, Unterbesetzt, Höchstzahl, Luft; **die einzige Stelle, die sagt, was frei ist**). Je Platz `luft` = liegt auf einer Luft, `sperre` = Id der Zeitsperre, `mehr` = nur nach Rückfrage · `luftZeiten($art, $von, $bis)` Luft eines Zeitraums, fest und unabhängig von Vergebenem · `mehrText` · `naechste($kennung, $paket, $anzahl, $ab, vm\|nm)`. Mit mehreren Personen je Uhrzeit ein Platz: `bei` = bei wem frei, `da` = wer dort überhaupt Zeiten hat; letzter Wert `$person` = nur bei ihr |
| `Tagessperre` | `gilt($tag)` · `setzen($tag, $sperren, $wer)` · `stand()` gesperrte Tage ab heute (Spalte `tage.gesperrt`) |
| `Zeitsperre` | gesperrte Zeiten (`zeitsperren`, Ausnahmen einzelner Tage in `zeitsperren_aus`): `setzen($in, $wer)` → id, neu (zweimal dasselbe oder ein Teil davon = eine Sperre) · `freigeben($id, $tag)` ohne Tag ganz · `zurueck` · `amTag` · `kommende` · `vorschau($in)` Termine und Online-Zeiten darin |
| `Kontakt` | `vorschlag($patient)` Handynummer aus dem Verzeichnis · `lage($eintrag, $handy)` ist die Nummer hinterlegt (`eigen`), steht dort eine andere (`anders`, `marke`), lässt sie sich eintragen? · `bestaetigen($patient, $handy, $wer)` beim Patienten eintragen, ersetzt nie · `sms($termin)` darf und kann eine SMS gehen? mit `fremd` für `PraxisherzPatienten::fremdFrage` und `lage` · `vonSelbst($sms)` auch ohne Rückfrage? · `mail($termin, $nurJa)` hinterlegte E-Mail-Adresse des Patienten oder der Grund, warum nicht; `$nurJa` = nur mit ausdrücklicher Zustimmung |
| `Nachricht` | `text($k, $termin, neu\|verlegt\|absage, $eigen)` einzige Stelle für den Wortlaut, auch für die Vorschau · `onlineText` ebenso für online Gebuchtes, mit Link zum Absagen (nie ein Punkt direkt dahinter: Am Handy gehörte er zur Adresse) · `senden` · `zurueck` · `abgleichen` · `gescheitert` · `kuerzen($fassungen, $wann)` die erste Fassung, die an jedem Tag in eine SMS passt · `gruss($k)` Unterschrift |
| `Rueckgaengig` | `merken` (auch den dabei gesperrten Tag) · `offen($k, $login)` für `PraxisherzModul::rueckLeiste` · `ausfuehren` · `merkenEigen($login, $aktion, $daten)` für eigene Klassen der Aktionen |
| `Wunsch` | `lesen($text)` „in 6 Wochen“ verstehen · `suchen($art, $paket, $text, vm\|nm, $tage, $ohne)` freie Zeiten nach Tagen mit Hinweis |
| `Anliegen` | Termin am Anliegen des Telefons: `da` · `angebot` · `vergeben` (mit dem Code der Übergabe) · `merken`/`gemerkt` („Andere Zeit“) · `stand` · `zurueck` · `abgleichen` schreibt die Standdateien. Ein zweiter Termin am selben Anliegen: `Schon` |
| `Online` | Angebot für die Homepage: `schritt($k)` = Eingang übernehmen, Rückmeldung auswerten, Angebot rechnen, `soll.json` schreiben, fällige SMS ablegen (im Dienst und nach jedem Klick, nach einem Abbruch holt der nächste nach) · `speichern` · `anhalten`/`weiter` · `holen`/`stand` · `zuruecknehmen` · `zustand` aus\|halt\|wartet\|gelb\|rot\|an · `freigabe($art, $tag)` ab wann ein Tag hinausgeht · `warum($k, $tage)` Grund je freier Zeit, nur für das Team, aus denselben Regeln wie das Angebot · `draussen($von, $bis)` was bei der Homepage noch buchbar sein kann |
| `Verzug` | `heute` · `setzen($k, $minuten, $wer)`, 0 = aufgeholt; hält wartende SMS mit der früheren Angabe an · `lage($k)` wer bekommt eine SMS, wen anrufen (mit Grund), wer weiß es schon · `informieren($k, $minuten, $ids, $wer)` je Termin höchstens eine, mit Frist (`FRIST`). Hat jemand online gebucht und ist seine Nummer nicht die hinterlegte, zählt „keine SMS“ nicht (wie bei der Bestätigung): Sonst verriete die fehlende SMS, wer hier Patient ist. Eigene Art `verzug` in `nachrichten`: Sie zählt nie als „die SMS zum Termin“ (Tagesliste, Telefon, „nicht verschickt“) |
| `Absagelink` | Link zum Absagen in der SMS des Teams: `an`/`setzen` · `fehlt($k)` Grund, warum er gerade nicht geht, leer = bereit · `gilt($k)` · `text($code)`. Der Code steht nie in der Datenbank, nur sein Prüfwert (`termine.link_hash`); nach dem Verlegen führt er zum neuen Termin |
| `Menue` | Akuttermin im Telefonmenü: `speichern` · `anhalten`/`weiter` · `nimmtAn` · `gehalten($tag)` für `Frei::tag` · `abgelaufen` · `zustand` ein Satz · `dienst`. `MenueAngebot` welche Zeiten, `MenueAuftrag` halten, buchen, loslassen, `MenuePatient` Patient aus dem Telefon zuordnen, `EinstMenue` und `MenueAktionen` Einstellungen und Knöpfe. Weitere Terminarten: Spalten `terminarten.telefon|telefon_name|telefon_tage|telefon_min`, `Menue::artenMelden` schreibt `arten.json` |
| `ArtenListe` | Einstellungen → Terminzeiten: alle Terminarten mit den Schaltern „Homepage“ und „Telefon“; fehlt noch etwas, führt der Schalter zum fehlenden Schritt |
| `OnlineArten` | weitere Terminarten online: `weg($a)` aus, link oder alle · `geht` Hindernis, `wartet` Plugin zu alt, leer = bereit · `speichern` · `wirksam($a)` was gerade wirklich gilt (**nie die Spalte `online` direkt lesen**) · `zahlen` für den Satz mit den Zeiten · `fuerHomepage` Felder `arten` und `links` |
| `Frage` | eine Ja/Nein-Frage je Terminart: `speichern` · `fuerHomepage` · `hinweis`; `beschwerden` lehnt Fragen nach Krankheiten ab |
| `Terminlink` | „Patient wählt selbst“: `grund` · `freiJe` · `ausFormular`/`anlegen` · `nochmal` · `zurueckziehen` · `vergeblich` · `liste` · `platz` (so viele Links mehr) · `inAbsage`/`absageEndet` (Link in einer Absage: gilt er, endet er); aus dem Telefon `angebot`, `ausAnliegen`, `anliegenZurueck`, `stand`. Der Code steht nirgends, gespeichert ist nur sein Prüfwert. `anlegen` mit `quelle` = absage und `ohne_sms` für den Link in einer Absage |
| `Aenderlink` | `adresse($k, $termin)` · `zettel($k, $termine)` ein Link für alle Termine eines Zettels · `mitCode($code)`: **einzige Stelle, die die Adresse dieses Links baut** |
| `Verschieben` | `an` · `buchbar($art)` · `erlaubt` · `annehmen` neue Zeit über den Link, in der Schreibsperre des Eingangs: erst der neue Termin, dann ist der alte frei; ein Abbruch dazwischen lässt den alten stehen · `regeln` · `speichern` |
| `Erinnerung` | `lauf($k)` im Dienst `praxisherz-kalender-erinnern` (alle 5 Minuten, Marke `erinnern.an`): erst beanspruchen (Tabelle `erinnerungen`), dann ablegen, deshalb nie doppelt; je Weg nichts Neues, solange dort noch etwas wartet (`frei`) · `anhalten` holt aus dem Ausgang zurück · `lage($k, $termin)` **einzige Stelle, die sagt, ob, wann und warum nicht erinnert wird** (Versand, Tagesliste, Zahlen) · `text` Wortlaut · `zustimmen` meldet die mündliche Zustimmung an das Verzeichnis |
| `Zaehler` | `eintragen`/`weg` aus `Termine` · `fuer($k, $patient)` · `entschuldigt`/`zurueck` · `ausschalten` löscht alles. Ohne Einschalten tut kein Aufruf etwas |
| `Klaeren` | „Bitte klären“: `melden($grund, $termin)` · `offen` · `erledigt` · `freigeben` (unlesbare oder fehlende Buchung). Gründe in `GRUENDE` |
| `Klaerung` | „Termine klären“: `kaesten($k)` je Tag und Grund aus `Termine::klaeren` · `vorschlaege($k, $ids)` (über `Mehrere::naechsteFuer`, jede Zeit nur einmal, schreibt nichts) · `verlegen($k, $marke, $wahl, …)` nur auf die gezeigte Zeit, Marke gegen den zweiten Klick · `absagen` · `lassen` (Tabelle `klaeren_lassen`, mit `grad`) · `offen`/`zurueck` 3 Minuten · `versenden` im Dienst der Absagen (`nachrichten.klaerung` 1 = wartet, 2 = erledigt) |
| `Ausfall` | Tabelle `ausfaelle` (wer, von, bis, sperrt; nie ein Grund), `ausfall_termine` (je betroffener Termin: Nachricht, Zeile der Telefonliste, neuer Termin, behalten): `vorschau($k, $q)` ändert nie etwas · `eintragen` (Marke gegen den zweiten Klick; sagt nur ab, was gezeigt wurde) · `rueckgaengig` · `frueher` · `stehtNoch` · `auch` · `lassen`. Ein Ausfall ist seine eigene Sperre: Früher und Länger ändern nur sein Ende |
| `Absage` | `weg($k, $termin)` SMS, E-Mail oder Telefonliste mit Grund · `text`/`mail` Wortlaut · `lauf($k)` im Dienst `praxisherz-kalender-absagen` (jede Minute, Marke `absagen.an`, nur solange etwas wartet): beansprucht zuerst, legt dann ab; `anhalten` holt aus dem Ausgang zurück, `doch` lässt eine angehaltene, die nie im Ausgang lag, doch hinaus. `Nachricht::platz($grenze)` = freie SMS der letzten 60 Minuten über alle Arten (50 Absagen, 55 mit Bestätigungen der Homepage; die Basis nimmt 60). `terminlink` ist die Einhängestelle für Terminarten „nur mit Terminlink“ (liefert noch nichts) |
| `Telefonliste` | `setzen` · `zeilen($k, $bereich, $suche)` · `stand($login)` für offene Seiten, ohne Patient · `rufen` beansprucht eine Zeile 5 Minuten · `vergeben`, `abhaken`, `nichtErreicht`, `kommt`: Jeder Knopf schickt die Fassung der Zeile mit, wer zu spät kommt, erfährt, was schon geschah |
| `Woerter` | Notfall- und Krisenwörter, Schlagwörter der Anlässe, `fuerHomepage` |
| `Bon` | `drucker($k)` zugeordneter Bondrucker, leer = keiner · `gedruckt($id)` · `alle($k, $patient, $wer, $nochmal)` alle Termine ab morgen, `alleZu($k, $id, …)` dasselbe zu einem Termin der Tagesliste · `amTag($k, $tag, $termine)` für die Tagesliste · `drucken($k, $id, $wer)` Terminzettel, wirft nie |
| `Aktionen` | `tun($k, $_POST, $login, $wer)` alle Knöpfe mit Recht; Liste in `RECHTE`, weitere in den eigenen Klassen aus `EIGENE` (jede mit `RECHTE`, `RUECK`, `tun`, `zurueck`, `rueckgaengig`, `nachVergeben`, `nachAbsagen`) · `recht($aktion)` · `zurueck($in, $fehler)` Seite nach einem Fehler |
| `Ansicht` | **Neue Stellen mit Angaben zum Patienten:** `self::name(…)` für Namen, sonst `data-kal-p` am Element; steht etwas in `title` oder `aria-label`, dazu `data-kal-kurz` mit dem Ersatz („Namen ausblenden“, `vorab.js`; Test `test_namen_ausblenden`). Rahmen, Kopf und gemeinsame Teile; davon erben `TagAnsicht`, `WocheAnsicht`, `VergebenAnsicht` (vergeben, verlegen, Angaben), `EinstAnsicht`, `ZeitenAnsicht` (Terminzeiten und „Mehr zu dieser Terminart“), `PersonenAnsicht`, `SperrAnsicht` (Zeit sperren: Formular, Zeile, Liste). `Druck` ist eine eigene Seite ohne Rahmen. |

**Einhängestellen.** Diese Klassen ruft der Kalender schon überall, wo sie gebraucht werden; liefern sie '' oder nichts, steht dort nichts. Neues dort ergänzen, nicht in den Seiten (Tests `tests/haken.php` und `tests/haken_buchung.php` rufen jede Stelle):

| Klasse | Wo sie steht |
|---|---|
| `ErinnerungAnsicht` | Tagesliste `zeile`, Menü „…“ `menue`, Formular „Absagen“ `absagen`; „Termin vergeben“ `haken` unter der SMS, `sagen` im Feld mit dem Knopf, bleibt dort beim Blättern im Bild (auch beim Verlegen), `auskunft` in der Antwort zum gewählten Patienten; Einstellungen `fold`, `wert`, `verpasst`, `aendern`, `vorbereitung` |
| `BuchungAnsicht` | „Termin vergeben“ `unterZeiten` unter den Zeiten (auch beim Verlegen), `nummer` über der Handynummer (auch „Angaben ändern“), `waehltSelbst` unter dem Knopf, `auskunft` in der Antwort zum Patienten; Tagesliste `vorUhr`, `marke`, `knoepfe` (statt „Ist da“, nur wenn nicht leer), Menü „…“ `menue`, Formular „Absagen“ `absagen`, „Bitte klären“ `linkZeilen` und darunter `unterwegs`; Seite `/links` `links`; Terminzeiten `anruf`, `online` mit `onlineWert`, `zweiter` mit `zweiterWert`; Online buchen `frage` mit `frageWert`, `weitere` |
| `BuchungAktionen`, `AusfallAktionen` | Knöpfe (`Aktionen::EIGENE`) |
| `Anruf` | `speichern` mit der Terminart, `angabe` beim Vergeben und Ändern (danach `rueckruf` am Termin), `istAnruf` |
| `Terminlink` | `schritt` in der Schreibsperre von `Online::schritt` vor dem Angebot, `versenden` danach; `ueberholt` bei jedem neuen Termin (nicht beim Verlegen); `angaben` bei `Termine::online(…, $link)`; Telefon `angebot`, `ausAnliegen`, `anliegenZurueck` (Schritte `link`, `link-zurueck`); „Rückgängig“ `rueckgaengig` (`Rueckgaengig::merken(…, link: $id)`); `pruefwert`, `hinweise`, `loeschen` |
| `Mehrere` | `POST /kalender/mehrere` `vorschlag` (`weg` = `reihe`, `folge`, `liste` oder `um` = freie Zeiten rund um eine Zeile) und `dazu` (Text der SMS); Aktion `vergeben` mit der Liste `mehr[]` `vergeben`, Aktion `absagen` mit `ab_hier` `absagen`; `umziehen` beim Verlegen, Verschieben, Zurücknehmen und wenn ein neuer Termin einen ausgefallenen ersetzt (`Ausfall::neuerTermin`), `hinweise` in der Meldung danach; „Rückgängig“ `rueckgaengig` (Aktion `mehrere`) |
| `Ausfall` | `trifft` sagt, wer wann ausfällt; `sperrt` und `da` fragen nur sie: freie Zeiten (`Frei::tag`, damit auch Homepage, Verschieben und Wunschzeiten), Einschieben, „frühere Zeit“. `freigegeben` für `OnlineAngebot::freigabe`, `amTag` in `Tagesplan::tag`, `neuerTermin`, `neuZurueck` (neuer Termin zurückgenommen), `behalten`, `geklaert` und `inListe` gegen doppelte Zeilen, `still` in der Standdatei des Anliegens, `stand`, `hinweise`, `loeschen` (vor Terminen und Nachrichten) |
| `Absage` | `einzeln` bei Aktion `absagen` (Feld `von` = `praxis`; sonst `null` = der Patient sagt ab, `Termine::WUNSCH` im Verlauf), `praxis` für einen oder mehrere Termine eines Patienten, `terminlinks` vor der Schreibsperre (wer bekommt einen Terminlink), `wartet` hält Erinnerungen zurück, `abgleichen` in der Pflege |
| `AusfallAnsicht` | Tag `knopf` neben den Zahlen, Woche `woche` im Menü „…“, `kasten` ganz oben auf beiden |
| `KlaerungAnsicht` | „Termine klären“: `tag` auf der Tagesseite, `seite` = `/klaeren`, `schritte` Zeilen mit „Rückgängig“ |
| `TagZeiten` | Kopf des Tages `ausnahme`, Streifen `streifen` (Reihenfolge und „höchstens zwei offen“ in `TagAnsicht::liste`; **neuer Streifen ⇒ dort einreihen**), Fußzeile `fuss`, Woche `woche`; `pruefwert` lässt die Liste neu laden |
| `Erinnerung`, `Zaehler`, `Zeitplaene`, `Kalendertage` | stündliche `Pflege`, `Hinweise`, Löschfristen (`Auskunft`), Zeile am Termin (`Zaehler::zeile`) |
| `Verschieben` | Pakete „verschieben“ der Homepage (`an`, `annehmen` in der Schreibsperre), eigene Felder der Terminart (`speichern`) |
| `erinnerung`, `zeiten`, `buchung`, `ausfall` (`.css`, `.js` in `public/assets`) | eingebunden, sobald die Datei da ist. Skripte hören am `document` auf `kal:zeit` {beginn, satz} und `kal:patient` (Antwort zum Patienten, `null` = keiner; beim Tippen der Nummer noch einmal) |

Felder für `vergeben`: `kennung` (32 Hex, je Formular neu – macht den zweiten Klick unschädlich), `terminart`, `beginn` oder `tag` + `uhr`, `patient[nummer|vorname|nachname|geburtsdatum]`,
`handy`, `anliegen[]`, `anlass`, `rezept`, `au` mit `au_ab` oder `au_vor` (0–3 Tage vor dem Termin) und `au_tage`, `notiz`, `bei` (Nummer der Person, 0 = egal), `einschieben`, `mehr[]` mit `mehr_art[]` und `mehr_weg` (mehrere auf einmal), `rueckruf` (Telefontermin), dazu in der Aktion `sms`, `fremd`, `stimmt`
(= die gezeigte Nummer: beim Patienten eintragen) und `anders` (= Marke aus `Kontakt::lage`: Abweichung wurde gezeigt; ohne sie geht nichts hinaus).

**Neue Datenbank-Fassung:** eigene Klasse `Umstellung…::tun(\PDO $pdo)`, eine Zeile in `Speicher::umstellen`, `VERSION` + 1, Rückbau in `tests/php/gleichzeitig_oeffnen.php`, Bestand der bisherigen in `tests/bestand`. Eine veröffentlichte Umstellung wird nie mehr geändert.
Eine Zeile in `nachrichten` verschickt nur, wer unter `takt` steht: `online` = Bestätigungen im Takt der Homepage (`Nachricht::online`), `absage` = Absagen durch die Praxis (`Absage`). Wer viele SMS auf einmal ablegt, fragt vorher `Nachricht::platz()`.
`termine.vereinbart` = wann der Termin vergeben, verlegt oder zurückgeholt wurde („Rückgängig“ ändert das nicht).

**Online-Zeiten gehören bis zur Bestätigung der Homepage:** Jede angebotene Zeit belegt eigene Kästchen (Tabelle `online`, Stand angeboten → wird_geholt → geholt, oder gebucht). `Termine::vergeben` lehnt sie ab wie
eine vergebene. Zurück kommt sie nur, wenn `ist.json` die Fassung ohne sie bestätigt, nie durch Zeitablauf; einzige Ausnahme ist „Zeiten zurücknehmen“ (Recht `einstellen`, mit Rückfrage). Neue Zeiten kommen gesammelt
zur vollen zehnten Minute dazu, SMS gehen im gemeinsamen Takt von zwei Minuten: So verrät nichts, was in der Praxis gerade geschah. **Neue Unterschiede zwischen bekannt und unbekannt gehören unter „Bitte klären“, nie nach außen**
(Test `online_gleich.php`). Dienst `praxisherz-kalender-online` (Marke `online.an`), Austausch mit dem Modul Homepage: `docs/MODUL-SCHNITTSTELLE.md`, „Akuttermin online“.

**Akuttermin im Telefonmenü** (Klassen `Menue…`): Der Kalender allein vergibt. Das Telefon legt versiegelte Aufträge nach `kalender_telefon/menue/auftraege` (halten, buchen, wunsch, loslassen), der Dienst `praxisherz-kalender-menue` (Marke `menue.an`) antwortet in Sekundenbruchteilen.
Eine gehaltene Zeit belegt eigene Kästchen (`zellen.art = gesperrt` ohne Termin) und eine Nummer in `kontingent`, höchstens 5 Minuten; `Menue::abgelaufen()` gibt sie frei, auch wenn der Dienst steht. Vor jeder Buchung wird neu gerechnet, nach der Frist nie mehr gebucht.
Haltungen ändern das Angebot der Homepage nicht (`Frei::tag(…, ohneMenue: true)`). `termine.menue` = vom Anrufer gebucht; ob ein Termin vom Patienten selbst kommt, fragt nur `Termine::selbstGebucht`. Bei Störung kein Lebenszeichen (`bereit.json`), dann fragt das Telefon nicht.
Format: `docs/MODUL-SCHNITTSTELLE.md`, „Akuttermin am Telefon“; gemeinsame Prüfdatei mit dem Modul Telefon: `tests/menue-beispiel.json`.

**Hinterlegt oder nicht** entscheidet nur `PraxisherzPatienten::seine`, **Name und Terminart** nur `$k->darfNennen()`. Hier keine eigenen Regeln ergänzen.

Eine Zeit bleibt buchbar, bis sie zu Ende ist (10:00–10:05 also bis 10:05). Ändert sich die Dauer, behalten vergebene Termine Uhrzeit und Länge.

Kleine Abfragen des Skripts (JSON): `POST /kalender/patient` (Handynummer, offene Termine, Lage der Nummer und Text der SMS zum gewählten Patienten), `GET /kalender/frei` (freie Zeiten eines Tages), `GET /kalender/stand`
(Prüfwert; ändert er sich, lädt die Tagesliste neu), `GET /kalender/wunsch` (freie Zeiten zur Wunschzeit), `GET /kalender/zeit-lage` (was in der Zeit liegt, die gesperrt werden soll), `POST /kalender/zeiten-probe` (Satz mit Zahlen beim Tippen, schreibt nie), `POST /kalender/mehrere` (Vorschlag für mehrere Termine, schreibt nie), `POST /kalender/anliegen` (Schritte des Telefons, `docs/MODUL-SCHNITTSTELLE.md`, „Termin am Anliegen“),
`POST /kalender/online/holen` und `/online/stand` (online angebotene Zeit zurückholen). Kein Patient steht je in einer Adresse.

Tests: `php modules/kalender/tests/termine.php`, `gleichzeitig.php` (20 Prozesse), `blutabnahme.php` (Zusatzwerte), `laborauftrag.php` (Termintag, Laborliste, Austausch mit der Kasse; mit den echten Modulen `tests/php/labor_zusammen.php`), `dienstplan.php` (Arbeitsplätze aus dem Dienstplan), `besondere_wochen.php` (Quartal und Urlaub), `klaerung.php` und `klaerung_seiten.php` (Termine klären), `sms.php`, `seiten.php`, `wunsch.php`, `anliegen.php`, `online.php`, `online_gleich.php` (nach außen gleich, Abbrüche, Gleichzeitigkeit), `menue.php`, `menue_wunsch.php` (Krankschreibung), `menue_gleich.php` (nach außen gleich, Menü, Team und Homepage gleichzeitig, Abbrüche, Dienst), `menue_seiten.php` und `menue_ausfall.php` (Telefonmenü, auch mit „Arzt fällt aus“), `menue_arten.php` (weitere Terminarten am Telefon), `artenliste.php` (Liste mit Schaltern), `onlinearten.php` (weitere Terminarten und Frage, Zeitgrenze für das Rechnen), `terminlink.php` (Link von der SMS bis zur Buchung, Abbrüche, Telefon), `terminlink_seiten.php` (Seiten dazu), `absage_terminlink.php` (Terminlink in der Absage der Praxis), `ausfall.php` und `telefonliste.php` („Arzt fällt aus“, wer anzurufen ist), `ausfall_last.php` (130 Termine an einem Morgen, Dienst stirbt; `LAEUFE=<Zahl> AB=<Zahl>` = mehr Zufall), `ausfall_zusammen.php` (dasselbe mit Terminlinks, Telefonterminen, Reihen, Erinnerungen und Online-Buchung zugleich; `NUR=einzeln` = nur die Einzelfälle, `NUR=zufall LAEUFE=<Zahl> AB=<Zahl>` = mehr Zufall), `absagelink.php` (Link in der SMS des Teams), `verschieben.php` (Verschieben per Link, Praxis hat abgesagt), `zusammenspiel.php` (Terminzeiten, Personen, Erinnerung, Verschieben und Absage zusammen, mit Höchstzahl, Sperren, Unterbesetzung, Pflege und Umstellung; `php zusammenspiel.php Durcheinander <Anfang> <Runden>` = mehr Zufall), `erinnerung.php`, `erinnerungsanruf.php` (automatischer Anruf: Fragen des Telefons, Versuche, Folgen der Tasten; der ganze Weg mit echter Anlage in `modules/telefon/tests/test_terminanruf.py`), `erinnerung_stau.php` (Versand gestört, Absage und Widerruf vor dem Versand, zwei Dienste zugleich), `zaehler.php`, `verzug.php` („Wir liegen zurück“), `umstellung.php` (Update aus jeder früheren Datenbank-Fassung mit echtem Bestand, `tests/bestand`; **neue Fassung ⇒ Bestand der bisherigen dort ablegen**), `alltag.php` (Zeit sperren, Luft, Freigabe, „Warum nicht online?“), `zeitplan.php` (Rangfolge, Urlaub, Quartal, Pausen, unterbesetzt), `zeitplan_online.php` (dasselbe online), `zufall.php` (zufällige Einstellungen gegen eine einfache Nachrechnung: geltende Zeile, freie Zeiten, Angebot; `php zufall.php <Anfang> <Runden>` für längere Läufe, **neue Regel für freie Zeiten ⇒ dort nachrechnen**), `besetzung.php` (Meldung des Moduls Personal), `obergrenze.php` (Höchstzahl, 20 Prozesse), `ressourcen.php` (Personen und Geräte, 20 Prozesse), `abgeben.php` (freie Zeiten abgeben, 20 Prozesse), `zeiten_seiten.php` (Seite „Terminzeiten“ und andere Zeiten am Tag), `aufbau.php` (gemeinsame Stellen, jede Aktion einmal und mit Recht), `haken.php` und `haken_buchung.php` (Einhängestellen), `anruf.php` (Telefontermin), `mehrere.php` (Reihen, zweiter Termin, alles oder nichts, Absagen „ab hier“, Verlegen, „Rückgängig“, eine SMS), `buchung_seiten.php` (Seiten dazu), `woerter.php` (Notfall- und Krisenwörter gegen die Wortsuche der Homepage), im Browser `tests/browser/test_kalender.py`, `test_kalender_buchung.py` (Telefontermin, mehrere Termine), `test_kalender_online.py` (Teamseiten), `test_kalender_links.py` (weitere Terminarten, Frage, Terminlinks), `test_kalender_alltag.py`, `test_kalender_zeiten.py`, der ganze Weg mit Homepage in `modules/homepage/tests/termin.php` und `tests/browser/test_termin_ablauf.py` (Akuttermin, Terminart „für alle“ mit Frage, Terminlink vom Anliegen im Telefon über SMS und Homepage bis zur Buchung und zurück; die Bühne läuft dafür mit `BUEHNE_PRAXIS=<Ordner der Vorschau>` auf deren Daten), und mit dem Telefon zusammen `tests/browser/test_termin_anliegen.py` und `test_terminlink_anliegen.py`. Vorschau: `scripts/modul-vorschau`, `/kalender/` (`PRAXISHERZ_KALENDER_JETZT` = fester Zeitpunkt, `VORSCHAU_KALENDER_ONLINE=1` = mit Online-Buchung und nachgestellter Homepage, `VORSCHAU_KALENDER_ALLTAG=1` = mit gesperrten Zeiten, Luft und Freigabe am Abend, `VORSCHAU_KALENDER_ZEITEN=1` = mit anderen Zeiten, Praxisurlaub und zweiter Terminart, `VORSCHAU_KALENDER_PERSONEN=1` = dazu zwei Ärzte, MFA, Gerät und abgegebene Zeiten; danach `init-kalender-erinnern.php` = mit Erinnerung und Zähler, danach `init-kalender-links.php` = „Blutabnahme“ mit Terminlinks).
