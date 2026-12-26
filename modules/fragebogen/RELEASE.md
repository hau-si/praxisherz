# Release-Notizen Fragebogen (Modul `fragebogen`)

## 0.1.0-beta.120

- **Neu im Aufnahmebogen für gesetzlich Versicherte: „Vorarzt und Vorsorge“.** Waren Sie wegen einer Dauerkrankheit in einer anderen Hausarztpraxis, wie oft und wo? Ab 18: Wann war der letzte Check-up? Ab 35: Wann war die letzte Hautkrebs-Vorsorge? Ab 50: Schon zur Darmkrebs-Früherkennung beraten, schon eine Darmspiegelung? Männer ab 65: Bauchschlagader schon mit Ultraschall untersucht? Alles freiwillig, bis auf eine Frage nur zum Antippen, auch auf Englisch und Ukrainisch.
- **Bitte einmal klicken:** Ihre vorhandenen Aufnahmebögen ändert Praxisherz nicht von selbst. Unter Vorlagen und im Editor steht dort „Fragen ergänzen“. Ein Klick setzt die Fragen vor Kontakt und Unterschrift ein; danach können Sie alles ändern. „Nicht nötig“ blendet den Hinweis bei diesem Bogen aus. Für andere Bögen gibt es die Gruppe unter „+ Gruppe“.
- **„Für die Abrechnung prüfen“** am ausgefüllten Bogen, nur für die Praxis: ob nach einem Hausarztwechsel die 03220H gelten kann (KV, nicht HZV), ob Check-up und Hautkrebs-Screening wieder zustehen, ob die einmaligen Leistungen noch offen sind. Immer als Hinweis; weder im PDF noch in der Akte.
- **In der Akte** stehen die Antworten knapp in höchstens drei Zeilen mit „Pat:“, mit dem Jahr statt „letztes Jahr“.
- **Mit dem Modul Auswertung** (ab 0.1.0-beta.8) zählen die Angaben dort mit. Weitergegeben werden nur feste Werte zur Patientennummer, nie Name, Krankheit oder freier Text.
- **Neue Patienten ohne Patientennummer:** Die Angaben warten am Bogen und gehen von selbst hinüber, sobald die Nummer feststeht: beim Ablegen in T2med oder wenn im Verzeichnis genau ein Patient mit diesem Namen und Geburtsdatum steht. Bei mehreren wählen Sie dort „Patient wählen“.
- Weitere Sprachen, die Sie selbst angelegt haben, zeigen die neuen Fragen auf Deutsch, bis Sie sie übersetzen. Der Briefkasten braucht keine neue Fassung. Nach dem Update einmal `sudo bash installer/install.sh`. Übersetzungen nicht von Muttersprachlern geprüft; nicht auf der VM geprüft.
- **Briefkasten 0.1.0-beta.33 ist freiwillig:** Bei sehr großer Schrift am Handy brechen lange Wörter jetzt um.

## 0.1.0-beta.119

- Ablage, Eintragstypen und neue Kontaktdaten nennen jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 0.1.0-beta.118

- **Tablet verbinden:** Der QR-Code gilt nur noch einmal und 60 Minuten. Ist er abgelaufen, klicken Sie auf „Neuen Code zeigen“. Die Seite merkt von selbst, wenn das Tablet verbunden ist. Am iPad verbindet sich erst das Symbol auf dem Home-Bildschirm.
- Schon verbundene Tablets laufen ohne Zutun weiter.
- **Bitte den Briefkasten auf dem Webspace auf 0.1.0-beta.32 aktualisieren.** Bis dahin gilt für neue Tablets der bisherige Code.
- Datenbank Fassung 25. Nicht mit echtem iPad oder Webspace geprüft.

## 0.1.0-beta.117

- **Tablet:** Nutzen mehrere Geräte denselben Koppel-Code, steht das rot in den Einstellungen, mit dem Weg „Neu koppeln“.
- **„Verbindung trennen“** holt vorher alles ab und leert den Briefkasten. Offene Links öffnen sich dann nicht mehr; nach dem erneuten Verbinden gelten sie wieder.
- Lange Listen lassen sich weiterblättern („Ältere zeigen“).
- Die Prüfung des Briefkastens umfasst auch die Abmeldeseite der Erinnerungen und meldet Ordner, die offen im Internet liegen.
- **Bitte den Briefkasten auf dem Webspace auf 0.1.0-beta.31 aktualisieren.** Nicht mit echtem iPad oder Webspace geprüft.

## 0.1.0-beta.116

- **Fragebogen zum Termin:** Der Kalender kann beim Vergeben einen Ihrer eingeschalteten Bögen per SMS schicken. Die Antworten stehen danach verschlüsselt am Termin.
- Zurückgezogene Einladungen werden nach 7 Tagen gelöscht, sobald der Briefkasten sie entfernt hat (vorher wie abgelaufene).
- Der Bogen zum Termin braucht Kalender ab 0.1.0-beta.10. Nicht mit echter SMS oder auf der VM geprüft.

## 0.1.0-beta.115

- Einstellungen und Stände werden nur noch bei einer Änderung geschrieben, sonst höchstens alle paar Minuten. An der Bedienung ändert sich nichts. Nicht auf der VM geprüft.

## 0.1.0-beta.114

- **Schmale Patientenleiste** bei Einladungen und Scores. Handynummer und E-Mail bzw. „Für Formeln rechnen als“ hängen als weißer Streifen darunter. Nach dem Geschlecht fragt die Seite erst, wenn es auch im Verzeichnis fehlt.
- **Nichts doppelt in T2med:** Nach einem Abbruch fragt der Bogen „Steht der Eintrag in T2med?“. Lehnt T2med eine Ablage ab, versucht Praxisherz es höchstens zehnmal.
- **Kontaktdaten:** Die Rückfrage nennt den Wert aus T2med, die Regeln nennen, wer sie wann geändert hat. „Automatisch eintragen, wenn in T2med nichts steht“ sieht unmittelbar vor dem Schreiben noch einmal nach.
- **Einspringen:** verschickt die Frage „Können Sie einspringen?“ aus dem Modul Personal und gibt die Antwort zurück (dort ab Werk aus). Eine neue Fassung des Briefkastens ist nicht nötig.
- **Lehrpraxis:** Die Kopie der Anmeldung wird 30 Tage nach der Übergabe an Personal gelöscht.
- QR-Code und Bon drucken am Drucker dieses PCs.
- Datenbank Fassung 23. Braucht die Basis ab 0.22.0-beta.493. Nicht mit echtem T2med, SMS- und E-Mail-Versand, Briefkasten oder auf der VM geprüft.

## 0.1.0-beta.113

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.
- Scores im Vollbild nutzen die knappe Form des Kopfs.

## 0.1.0-beta.112

- Nur die automatische Prüfung: Der Test sucht sich für die nachgestellte Übersetzung einen wirklich freien Netzwerk-Port und versucht es bei einem belegten erneut. Vorher konnte er zufällig scheitern
  und eine Veröffentlichung aufhalten. Am Modul selbst ändert sich nichts.

## 0.1.0-beta.111

- **Fragebögen liegen verschlüsselt auf dem Webspace und öffnen sich erst mit dem richtigen Geburtsdatum.** Vorher steht dort nur „Fragebogen Ihrer Praxis“. Nach fünf falschen Versuchen kommt der Rat, die Praxis anzurufen;
  der Link bleibt gültig. Keine Sperre bei Lehrpraxis, Vertretungsanfragen, festen Links, Bewertung und „Stimmen Ihre Daten?“. Früher verschickte Links gelten weiter.
- **„Geburtsdatum ändern und neu schicken“** an der offenen Einladung, mit demselben Link. Fehlt das Datum beim Schicken, steht ein Hinweis unter den Patientenfeldern.
- **Kurzfragebögen:** Der Patient wird nur noch bei Schmerz oder Druck in der Brust und bei starker, plötzlicher Luftnot sofort gewarnt. Alle anderen Warnzeichen warnen nur die Praxis, dort weiter rot und dringend.
  Neu ist die Antwort „Andere Luftnot“ (nur Praxis). Vorhandene Kurzfragebögen werden angepasst, selbst geänderte Antworten nicht. Im Editor gibt es je Antwort drei Stufen.
- Geht ein Bogen an eine Nummer oder E-Mail-Adresse, die nicht beim Patienten steht, zeigt er nichts schon Gespeichertes. Neue Kontaktdaten und Einwilligungen daraus gelten erst nach „Geklärt – übernehmen“.
- Einladungen nennen weder Titel noch Anlass des Bogens. Am festen Link sind angefangene Antworten nur noch einen Tag gemerkt.
- Braucht den Briefkasten 0.1.0-beta.30; mit einem älteren gehen Einladungen wie bisher hinaus, mit Hinweis.
- Ein Geburtsdatum ist kein Passwort; mehr Schutz gibt der SMS-Code. Übersetzungen nicht gegengelesen. Nicht auf einem echten Webspace, Handy oder Tablet geprüft.

## 0.1.0-beta.110

- **Geri-Assessment auf einer Seite:** Barthel-Index in den Spalten „geht“, „mit Hilfe“ und „geht nicht“, Gehzeit mit Stoppuhr, Stürze und Uhrentest. Ein Klick in T2med öffnet es mit dem Patienten,
  alles vom letzten Mal ist mit Datum vorbelegt. „Heute geprüft, alles unverändert“ speichert und schreibt nach der Zeit für „Rückgängig“ den Akteneintrag. Darin steht, was heute gemessen und was nur bestätigt ist.
- Das „?“ zeigt die Anleitung zu Alltag, Gehzeit und Uhrentest, „Vorlage drucken“ druckt das Blatt für den Uhrentest. Die Zeile „03360“ ist nur ein Hinweis, abgerechnet wird nichts.
- Kommt ein Eintrag nicht in T2med an, steht der Patient unter „Noch nicht in der Akte“.
- **Sechs Kurzfragebögen vor dem Rückruf** (Husten und Atemwege, Wasserlassen, Rückenschmerzen, Magen-Darm, Blutdruck oder Schwindel, anderes Anliegen), höchstens acht Fragen, nur für Erwachsene.
  Alle ausgeschaltet: Einschalten ist die fachliche Freigabe durch die Praxis. Bei Warnzeichen steht beim Patienten sofort, dass er 112 oder die Praxis anrufen soll.
  Braucht den Briefkasten 0.1.0-beta.29; mit einem älteren gehen sie nicht hinaus.
- Das Recht für Scores und Geri-Assessment ist für die MFA vorgewählt.
- **Behoben:** Bei Aufrufen per GDT teilten sich alle Patienten einen Verlauf und die gemeinsamen Angaben der Scores. Jetzt hat jeder Patient seine eigene Mappe. Die alten gemeinsamen Einträge werden nicht mehr gezeigt,
  weil sie keinem Patienten sicher zuzuordnen sind. Bitte Akteneinträge aus dieser Zeit ansehen. Aufrufe per FHIR waren nicht betroffen.
- Im Editor lässt sich je Antwort wählen: „nur als Hinweis, ohne Warnung beim Patienten“.
- Fragen, Grenzwerte und Ziffernregeln sind nicht fachlich geprüft. Nicht mit echtem T2med, echter SMS, echtem Handy oder auf der VM geprüft.

## 0.1.0-beta.109

- **Heimnummern:** Steht beim Patienten die Nummer oder Adresse eines Pflegeheims oder einer Auskunftsperson, sagt Praxisherz das vorher und fragt beim Heim nach; von selbst geht dorthin nichts mehr.
- Einzahl richtig („1 Punkt“, „1 Tag“); Muster Kopfschmerz mit der Einheit „Tage“. Schon angelegte Kopfschmerz-Bögen behalten die alte Einheit, bitte im Editor ändern.

## 0.1.0-beta.108

- **Warnzeichen:** Ein Bogen mit Warnzeichen steht ganz oben und auf der Startseite unter „Jetzt wichtig“, bis jemand mit dem neuen Recht „Warnzeichen“ „Gesehen“ tippt. Patienten sehen an diesen Fragen den Hinweis
  auf die 112.
- **Haben Sie die Rechte Ihrer Gruppe für Ärzte selbst angepasst, vergeben Sie das Recht „Warnzeichen“ bitte einmal von Hand;** sonst können es nur Admins abhaken.
- Datenbankfassung 21. Übersetzungen des 112-Hinweises nicht von Muttersprachlern geprüft.

## 0.1.0-beta.107

- **Vertrag mit Leistung und Betrag:** Am Baustein „Unterschrift“ wählen Sie Leistungen aus der Liste der Kasse, den Betrag und wie lange der Vertrag gilt. Die Kasse zeigt dann
  „Vertrag unterschrieben am …“.
- Neue Handynummer oder E-Mail: Gefragt wird nur noch einmal, an der Patientenkarte. Festnetznummern bleiben beim Eintragen in T2med stehen.
- Unterschriften einer früheren Person hinter derselben Patientennummer gelten nicht für die neue.
- Editor: Haben Sie einen Bogen selbst in einem anderen Fenster geändert, sagt die Meldung das jetzt so, statt Ihren eigenen Namen zu nennen.
- Der Briefkasten braucht dafür keine neue Fassung.

## 0.1.0-beta.106

- Einstellungen nach Thema geordnet (Ausfüllen, In die Akte, Einwilligung, Scores, Aufbewahrung), fehlende Einrichtung mit direktem Link.
- Scores: Liste links wie in den anderen Modulen.
- Beim Schicken fehlt die E-Mail-Adresse? Das steht sofort am Feld, nicht erst nach dem Absenden.
- Einwilligung zu Erinnerungen nennt, dass der Anlass im Text stehen kann. Vorhandene Bögen bitte selbst ergänzen (Vorlage im Muster „Aufnahmebogen“).
- „Daten prüfen“ passt am quer gehaltenen Tablet wieder auf eine Seite (Briefkasten 0.1.0-beta.28).

## 0.1.0-beta.105

- Patientenansicht im Editor wie im Briefkasten 0.1.0-beta.27: Lange Antworten brechen bei sehr großer Schrift um.

## 0.1.0-beta.104

- **Anmeldung zur Lehrpraxis auf Wunsch in Du-Form** (Wunsch des Nutzers 23.12.2026): neuer Haken „Studierende duzen“ in den Bogen-Einstellungen dieses Bogens. Dann duzen die
  E-Mail, die SMS und die festen Hinweise beim Ausfüllen. Die Fragen selbst ändert der Haken nicht; ohne ihn bleibt alles beim „Sie“.
- Die festen Hinweise brauchen Briefkasten 0.1.0-beta.26 auf dem Webspace; E-Mail und SMS nicht. Schon verschickte Bögen ändern sich nicht. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.103

- **Schneller ausfüllen: ein Abschnitt je Seite** (Wahl des Nutzers 23.12.2026: Entwurf B). Der ausführliche Aufnahmebogen hat damit rund 10 Seiten statt
  etwa 30. Gilt für alle Bögen mit mindestens zwei Abschnitten; Bögen ohne Abschnitte bleiben bei einer Frage je Bildschirm. Die Patientenansicht im
  Editor zeigt es genauso. Braucht Briefkasten 0.1.0-beta.25 auf dem Webspace, vorher erscheint der Bogen wie bisher.

## 0.1.0-beta.102

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.101

- **Abschnittsnamen beim Ausfüllen** (Wunsch des Nutzers 23.12.2026): Über jeder Frage steht klein, zu welchem Abschnitt sie gehört, und die Übersicht vor
  dem Absenden ist danach gegliedert. Das gilt für alle Bögen mit mindestens zwei Abschnitten, auch für eigene – **Namen selbst angelegter Abschnitte sind
  damit für Patienten sichtbar**. „Neuer Abschnitt“ wird nie gezeigt.
- Englisch und Ukrainisch sind für die Aufnahmebögen mitgeliefert; in anderen Sprachen erscheint der Name, sobald die Sprachfassung ihn enthält.
- Braucht Briefkasten 0.1.0-beta.24 auf dem Webspace. In Chromium am Handy- und Tabletformat geprüft, nicht auf echten Geräten.

## 0.1.0-beta.100

- **Mitgelieferte Bögen in Abschnitte gegliedert und neu sortiert** (Wunsch des Nutzers 23.12.2026): Aufnahmebögen, Gesundheitsuntersuchung, Reisemedizin,
  Kopfschmerz und die DMP-Bögen. Zuerst Anlass und Gesundheit, dann Rauchen, Größe und Gewicht, Beruf; Versicherung, Kontakt und Einwilligungen
  gegen Ende; „Möchten Sie uns noch etwas mitteilen?“ und die Unterschrift zuletzt. Wortlaut und Antworten sind unverändert.
- Schon angelegte Bögen mit diesen Fragen werden beim Update einmal genauso gegliedert, auch Kopien „(neues Muster)“; eigene Fragen bleiben bei ihrer
  Nachbarfrage. Bögen mit eigenen Abschnitten oder geänderter Reihenfolge bleiben, wie sie sind.
- Im Editor sortiert „In Abschnitte gliedern“ solche Bögen auf Wunsch genauso; gültig erst mit „Übernehmen“. Patienten sehen die neue Reihenfolge, aber
  keine Abschnittstitel. Verschickte Bögen ändern sich nicht. Reihenfolge der DMP-Bögen nicht fachlich geprüft, nicht auf der VM.

## 0.1.0-beta.99

- **Aufnahmebogen setzt „Daten geprüft“** (Wunsch des Nutzers 23.12.2026) mit dem Tag des Ausfüllens, auch wenn eine ältere oder eigene Fassung nicht
  nach Handynummer und E-Mail fragt. Erkannt am Titel („Aufnahme…“, „Erstaufnahme“, „Anamnesebogen“). Bei falschem Geburtsdatum wie bisher erst nach der
  Freigabe.
- Schon ausgefüllte Aufnahmebögen, die noch gespeichert sind, werden nach dem Update einmal nachgetragen – nur das Datum. Nicht auf der VM geprüft.

## 0.1.0-beta.98

- **Kontakt und Einwilligungen auf einer Seite:** Hat ein Bogen Fragen nach E-Mail, Handynummer, Rechnungsweg und Einwilligungen, rücken sie beim Schicken von
  selbst zusammen (auch in vorhandenen Bögen). „Ja, mit allem einverstanden“ beantwortet alles Offene; nichts ist vorangekreuzt, ein „Nein“ bleibt. Fehlt zu
  einem Ja die Adresse oder Handynummer, fragt die Seite danach. Bereits Festgelegtes steht mit „Ändern“ da.
- **E-Mail-Adresse und Telefonnummer nur einmal:** doppelte Fragen in einem Bogen und in mehreren Bögen eines Links entfallen, ebenso bei festen Links, wenn die
  Angabe schon auf der ersten Seite steht. Der Notfallkontakt wird weiter gefragt.
- Patienten mit der Versicherung „HZV“ bekommen die Fragen für gesetzlich Versicherte.
- Fehlen einem Bogen Fragen nach der Einwilligung, zeigt der Editor das wie bisher und ergänzt sie mit einem Klick.
- „Daten prüfen“ am Tablet mit „Ja, mit allem einverstanden“; braucht Briefkasten 0.1.0-beta.23 auf dem Webspace.

## 0.1.0-beta.97

- Reicht Abbestellungen von Erinnerungen (Praxis → Recall) vom Briefkasten an die Basis weiter und meldet, ob er erreichbar ist. Braucht Basis
  0.22.0-beta.469 und Briefkasten 0.1.0-beta.22 auf dem Webspace. Nicht mit echtem Webspace geprüft.

## 0.1.0-beta.96

- „Daten prüfen“ am Tablet fragt bei unbekannter Versicherung danach und bei „Privat“ gleich nach Rechnungsweg und PVS. Braucht Basis 0.22.0-beta.467 und
  Briefkasten 0.1.0-beta.21 auf dem Webspace; bis dahin fehlt nur diese Frage, und die Meldung am PC nennt es.

## 0.1.0-beta.95

- „Fragebogen zur Einwilligung schicken“ (Dokumente, Verzeichnis) findet den Bogen jetzt auch, wenn das mitgelieferte Muster gelöscht oder ausgeschaltet
  ist und ein anderer eingeschalteter Bogen dieser Art da ist, etwa ein importierter. Eine Wahl unter Einstellungen → Versand und Einwilligung geht vor.

## 0.1.0-beta.94

- Aufruf aus T2med mit einer neuen Patientennummer: Der Patient steht gleich im Verzeichnis. Braucht Basis 0.22.0-beta.455.

## 0.1.0-beta.93

- Beim Schicken ist „Patient fragen“ vorgewählt: Der Patient gibt gesetzlich oder privat selbst an, die Antwort geht ins Verzeichnis. Ist die
  Versicherung dort schon eingetragen, gilt sie weiter. Die Meldung „Bitte wählen“ entfällt.

## 0.1.0-beta.92

- Schon erteilte Einwilligungen und der festgelegte Rechnungsweg erscheinen nur als Zustand mit „Ändern“; „Weiter“ genügt. Ein Widerruf oder „Nein“
  aus der Zwischenzeit geht vor. Nicht bei festen Links. Braucht Briefkasten 0.1.0-beta.20.
- Eine Unterschrift im Fragebogen zählt als Datenschutz-Unterschrift (Haken am Baustein, vorgewählt, wenn die Frage „Datenschutz“ enthält); schon
  ausgefüllte, noch gespeicherte Bögen werden nachgetragen.
- Einwilligung in die Abrechnung über die PVS geht mit Unterschrift ins Verzeichnis, auch aus schon ausgefüllten Bögen. Am Tablet fragt „Daten
  prüfen“ danach, mit dem Text aus dem eigenen Bogen der Praxis; Nachweis als PDF.
- Geschlecht aus dem Verzeichnis vorbelegt, auch in den Scores. Scores rechnen nach einem Patientenwechsel nicht mehr mit dem Geschlecht des vorigen
  Patienten.
- Datenbank Fassung 20. Nicht auf echtem Handy, Tablet, mit T2med oder auf der VM geprüft.

## 0.1.0-beta.91

- Am Ende jedes Fragebogens wird die anonyme Bewertung der Praxis angeboten: per Link, QR-Code, fester Link und am Tablet, solange die Bewertung
  eingeschaltet ist. Nicht bei Anfragen an Vertretungspraxen und Anmeldungen zur Lehrpraxis.
- Braucht den Briefkasten 0.1.0-beta.19 auf dem Webspace. Nur in Chromium geprüft, nicht am echten Tablet.

## 0.1.0-beta.90

- Neuer Editor mit Bereichen, neue Bausteine „Rauchen“ (mit Packungsjahren), „Größe und Gewicht“ und „Auf Bild zeichnen“, große Skala, Kurzfassung
  für den Arzt mit GROSSGESCHRIEBENEN Hinweisen.
- Feste Links: ein dauerhafter Link oder QR-Code je Anliegen, zum Beispiel für neue Patienten. Antworten werden nie von selbst zugeordnet.
- Vier Wege für einen gemeinsamen Aufnahmebogen (gesetzlich, privat, Vertretung), „Zwischenspeichern“ für Patienten, QR-Code als erster Weg beim
  Verschicken.
- „Daten prüfen“ am Tablet. Der Briefkasten auf dem Webspace braucht dafür Version 0.1.0-beta.18. Nicht mit echtem Tablet, Webspace oder T2med
  geprüft.

## 0.1.0-beta.89

- Die Zeit für „Rückgängig“ kommt aus der zentralen Einstellung (Praxis → Texte und Signatur).

## 0.1.0-beta.88

- „Rückgängig“ nach dem Verschicken eines Fragebogens per SMS oder E-Mail (fünf Sekunden). Eine neue Einladung wird dabei ganz zurückgezogen, der
  Link gilt dann nicht mehr; beim erneuten Schicken bleibt sie bestehen.

## 0.1.0-beta.87

- Einladungstexte aus der Basis; ausgefüllte und verschickte Bögen in der Patientenkarte.
- Nach dem Ablegen öffnet sich gleich der nächste ausgefüllte Bogen, auch beim Weg über GDT; ist am abgelegten Bogen noch etwas von Hand zu tun,
  bleibt er offen.

## 0.1.0-beta.86

- Alle Versandwege (QR-Code, Drucken, Pad, SMS, E-Mail, Tablet) sind auf jeder Fenstergröße ohne Scrollen mit einem Klick erreichbar.
- Listen, Editor, Vorlagen, Scores, Bewertung und Einstellungen ruhiger gestaltet; Abgelegt, Abgelaufen und Archiv in einer eigenen Zeile „Ablage“.
- Lange Namen von Tablets passen in die Knöpfe.

## 0.1.0-beta.85

- Bögen und Scores nutzen denselben Rückweg (Aufruf, Device Flow, GDT). „In T2med ablegen“ geht damit auch ohne geöffnete Akte, wenn die
  Patientennummer bekannt ist. Am Bogen steht der Weg. Nach einer ungeklärten Antwort von T2med wird das Ablegen nicht mehr automatisch wiederholt,
  auch nicht nach einem Versuch von Hand. Von selbst geht ein Bogen per GDT nur an den PC, an dem er verschickt wurde; ist der nicht bekannt, wartet
  er auf einen Klick. Kontaktdaten, die bei GDT nicht mit T2med verglichen werden konnten, sind so gekennzeichnet; beim nächsten Öffnen aus T2med
  wird verglichen, und stimmt alles, verschwindet die Frage.

## 0.1.0-beta.84

- Datenschutz und Impressum für den Briefkasten aus den Praxisdaten, eigene Adresse möglich und markiert; Auskunft mit den Fristen der Scores.
  Briefkasten unverändert.

## 0.1.0-beta.83

- **QR-Code ist der Hauptweg beim Schicken** (Wahl des Nutzers 22.12.2026): oben „QR-Code zum Scannen“ mit Drucken, Pad und Bildschirm, darunter
  SMS, E-Mail und Tablet; jeder Weg bleibt ein Klick. Groß und grün ist der erste QR-Weg, der wirklich geht (Bondrucker, sonst Pad, sonst Bildschirm) –
  kein grauer Hauptknopf mehr. Nur Tests und Chromium (PC, Tablet- und Handybreite), nicht auf der VM.
- Behoben: Die Echtheitsprüfung kannte die Dateien des Briefkastens 0.1.0-beta.17 noch nicht (sie hätte „unbekannte Version“ gemeldet).

## 0.1.0-beta.82

- Schalter „ohne Akte“ entfällt; ein geöffneter Bogen wählt seinen Patienten; Scores am Tablet in einer Spalte mit dem Patienten oben; klare
  Meldung, wenn die Anmeldung bei T2med fehlt; Etikett „Verzeichnis“. Behoben: „Erneut an die Kasse geben“ hatte keine Wirkung.
- Der Abgleich im Minutentakt schreibt keine Start- und Endzeilen mehr ins Protokoll.
- Editor, Bogenliste und Korb mit dem gemeinsamen Ziehen; graue Versandknöpfe sagen darunter, was fehlt und wo man es einstellt; Versandknöpfe
  stehen auch bei schmaleren Fenstern neben der Liste; Suchfeld in den Vorlagen für Fragebögen und Scores; einheitliche Reiter in Bewertung und
  Vorlagen, gewählter Zeitraum der Bewertung wieder markiert; Verschlüsselungsverfahren unter Einstellungen → Briefkasten. Nur Tests und Chromium,
  nicht auf der VM.

## 0.1.0-beta.81

- **Fragebögen und Scores mit KI erstellen** (Wunsch des Nutzers 19.12.2026, Entwurf B; Basis ab 0.22.0-beta.403, core_api 12): Unter Vorlagen steht bei
  Fragebögen und bei Scores der Knopf „Mit KI“. Sie beschreiben, was gebraucht wird, wählen den KI-Anbieter, sehen das Ergebnis, lassen nachbessern und
  übernehmen es als **ausgeschalteten** Entwurf in den Editor. An die KI geht nur Ihre Beschreibung. Die Antwort läuft durch dieselbe Prüfung wie ein Import
  (`KiEntwurf::bogen|score`, Route `POST /fragebogen/ki-entwurf[?art=score]`, Recht „Vorlagen“); Fragebögen ohne Unterschrift, Bedingungen und Rechenfelder,
  Scores ohne Verfasser und mit dem Hinweis „ohne Gewähr“. Neue Verbindung `ki` (freiwillig).
- **Von der KI entworfene Scores sind nicht geprüft:** Punktwerte, Formeln und Grenzen vor dem Einschalten mit der Originalarbeit vergleichen.
  Nicht mit einem echten KI-Dienst geprüft (ob ein Modell gültige Formeln liefert, zeigt erst die Praxis), nicht auf der VM.

## 0.1.0-beta.80

- **Handynummer und E-Mail aus dem Patientenverzeichnis vorbelegt** (Wunsch des Nutzers 19.12.2026): Ist oben ein Patient gewählt (Telefonbuch, von Hand oder aus T2med), fragt die Seite `POST /fragebogen/kontakt` (JSON, CSRF-Marke im Kopf, Recht „einladen“) und trägt Handynummer und E-Mail in die leeren Felder unter der Patientenkarte ein (`Zentral::kontakt`: über die Patientennummer, sonst Name und Geburtsdatum bei genau einem Treffer; ohne eigenes Handyfeld die erste Handynummer unter den Telefonnummern, Festnetz nie). Was Sie selbst eingetragen haben, bleibt; beim Entfernen des Patienten werden beide Felder geleert. Nur Tests und Vorschau (dort mit nachgestellter Antwort), nicht auf der VM.

## 0.1.0-beta.79

- **Patient nur noch oben (Durchsicht der Gestaltung, Wahl des Nutzers 19.12.2026: Entwurf B):** Auf „Schicken“ gab es den Patienten zweimal – oben die Patientenkarte, rechts noch einmal Name, Geburtsdatum und Geschlecht. Der zweite Kasten ist weg. Handynummer und E-Mail (dazu Geburtsdatum und Geschlecht nur, solange sie fehlen) hängen jetzt unten an der Patientenkarte (`Ansicht::kontaktFelder`, Felder mit `form="fb-einladen"`); ohne Patienten meldet „Schicken“: „Bitte oben einen Patienten wählen.“ Bei der Anmeldung zur Lehrpraxis erscheint dort nur die E-Mail.
- **Scores im selben Raster wie die anderen Module:** links die Spalte „Scores“ (Suche, Fachgebiete, Liste), rechts oben die Patientenkarte, darunter Score, „Angaben für alle Scores“, Mappe und Verlauf. Der Kasten „Patient“ ist eine Zeile „Für Formeln rechnen als“ unter der Karte.
- Rundes „+“ im Spaltenkopf „Fragebögen“ (führt zu „Neuen Fragebogen schicken“; Basis ab 0.22.0-beta.379).
- Nur Tests und Vorschau, nicht auf der VM.

## 0.1.0-beta.78

- **Einwilligung kam nicht im Patientenverzeichnis an:** Antworten holt meist der Dienst `praxisherz-fragebogen-abgleich`.
  Der Hintergrunddienst durfte nicht in den Meldeordner des Patientenverzeichnisses (`/var/spool/praxisherz/patienten`) schreiben; nur die Web-Einheit
  bekommt ihn von der Basis. Meldungen aus dem Hintergrund gingen dadurch still verloren (Meldung des Nutzers 17.12.2026: Dokumente zeigt trotz
  zurückgekommenem Einwilligungsbogen „Keine schriftliche Einwilligung“). Ordner in `ReadWritePaths` ergänzt; Test `tests/core/test_dienst_ordner.py`.
  Neu: `Zentral::meldenMerken` merkt eine gescheiterte Meldung an der Einladung (Spalte `zentral_offen`, DB 14), `Zentral::nachholen` meldet sie im
  Abgleich nach; DB 14 markiert ausgefüllte Bögen der letzten 60 Tage einmal zum Nachmelden (ohne Wahl im Bogen passiert nichts).
- Nach dem Update auf der VM einmal `sudo bash installer/install.sh` (neue Dienstdatei). Nicht auf der VM geprüft.

## 0.1.0-beta.77

- **Vertretungsanfrage der Basis** (Basis beta.377): `src/Vertretung.php` übernimmt Aufträge aus dem Paket `zeiten` (Feld `anfragen`), legt je
  Auftrag eine Einladung ohne Geburtsdatum an (`Einladungen::anlegenVertretung`, Spalte `vertretung`, DB 13; nie in den Listen und Zählern),
  schickt das Anschreiben mit Link per E-Mail und meldet Versand und Antwort an die Basis (Verbindung `arbeitsplatz`). Antwortseite: je Urlaub
  „Ja, den ganzen Zeitraum“, „An einzelnen Tagen“ (mit den Praxistagen) oder „Leider nicht möglich“, Notiz, Name – kein Stempel.
  Neue Verbindungen `zeiten` und `arbeitsplatz` in `module.toml`.
- **Behoben:** Dem Hintergrunddienst `praxisherz-fragebogen-abgleich` fehlte der Nachrichten-Ausgang in `ReadWritePaths`; E-Mails und SMS aus dem
  Abgleich (z. B. angeforderte Einwilligungsbögen) konnten deshalb nicht abgelegt werden. Nicht auf der VM bestätigt.
- Nur Tests (echter Briefkasten über `php -S`), nicht auf der VM, kein echter E-Mail-Versand.

## 0.1.0-beta.76

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient aus GDT von einem anderen Modul übernehmen und weitergeben (wie Signatur); FHIR-Übergaben tragen den Patienten mit. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.1.0-beta.75

- **Versand und Einwilligung ins Patientenverzeichnis der Basis** (Wunsch des Nutzers 17.12.2026; Verbindung `patienten`, `core_api = "11"`):
  Was der Patient zu Rechnungen, Dokumenten, Passwort, E-Mail und Handy wählt, geht nach dem Ausfüllen (richtiges Geburtsdatum bzw. nach der
  Freigabe) als Meldung an Praxis → Patienten (`src/Zentral.php`). Neue Bedeutungen je Antwort einer Auswahlfrage im Editor: **Dokumentenversand**
  (per E-Mail | nur in der Praxis) und **Einwilligung in den Versand per E-Mail** (ja | nein; gilt nur mit Unterschrift im Bogen als schriftlich).
- **Neues Muster „Versand und Einwilligung“** (eingeschaltet, Kategorie Aufnahme und Verwaltung): Rechnungen, Dokumente, E-Mail, Handy,
  Einwilligungstext (Entwurf, nicht rechtlich geprüft), Ja/Nein, Unterschrift. Die Muster **„Rechnungsversand (Privatpatienten)“** und
  **„Aufnahmebogen Privatpatienten“** fragen jetzt auch nach Dokumenten und der Einwilligung (Privatbogen auch Englisch und Ukrainisch).
  Vorhandene Installationen bekommen das neue Muster einmal; geänderte Muster kommen über „Muster neu hinzufügen“.
- **Angeforderte Fragebögen verschicken:** Der Abgleich (jede Minute) schickt die unter Praxis → Patienten oder in Dokumente angeforderten
  Fragebögen zur Einwilligung – per E-Mail, ohne E-Mail-Adresse per SMS – und meldet das Ergebnis zurück. Text der E-Mail/SMS: Dokumente kann die
  Praxis nur mit Einwilligung elektronisch schicken. Welcher Bogen: Einstellungen → „Versand und Einwilligung“ (Vorgabe: das Muster).
- Nicht auf der VM, nicht mit echtem Versand (E-Mail, SMS) geprüft; der Text der Einwilligung ist ein Entwurf und nicht rechtlich geprüft.

## 0.1.0-beta.74

- **Datenschutz und Impressum im Briefkasten (Auftrag des Nutzers 16.12.2026):** Einstellungen → Briefkasten → „Datenschutz und Impressum“
  (`#rechtliches`, Aktion `briefkasten-rechtliches`, nur Admin, gleich danach ein Abgleich): Adressen der Datenschutzerklärung und des Impressums der
  Praxis (nur https, `Postfach::rechtliches|rechtlichesSpeichern`, Speicher `bk_rechtliches`); sie gehen mit jedem Abgleich als `rechtliches` an den
  Briefkasten (ab Briefkasten 0.1.0-beta.16; ältere übergehen den Schlüssel). Die Prüfung auf Veränderung lässt Links nur in genau dieser Fußzeile zu
  (`Pruefung::fuss`, gleich halten mit `$fuss` in `briefkasten/public/index.php`). Soll-Prüfsummen für Briefkasten 0.1.0-beta.16 eingetragen.
  Die Adressen werden nicht aus dem Modul Homepage übernommen (dafür gibt es keinen Weg); einmal von Hand eintragen. Nicht auf der VM geprüft.

## 0.1.0-beta.73

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.72

- **GDT-Weg zu T2med:** Steht der Fragebogen auf GDT, öffnen die GDT-Geräte in T2med den Fragebogen bzw. die Scores mit dem Patienten (`Start::ausGdt`). Ausgefüllte Bögen (Text und PDF) und Scores gehen als GDT-Ergebnis nach Patientennummer zurück (`Uebertragung::gdtAblegen`, `Mappe::gdtAblegen`), auch bei automatischer Ablage. Kontaktdaten schreibt der GDT-Weg nicht zurück.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.71

- **Aufruf aus T2med über `praxisherz://?aktion=fragebogen` bzw. `aktion=fragebogen-scores` (Rückmeldung von T2med vom 15.12.2026)** statt eigener Schemata. Braucht Basis 0.22.0-beta.316. Nur mit Tests geprüft.

## 0.1.0-beta.70

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Die Seite Scores nimmt die Patientenwahl der Basis (Suche im Telefonbuch, „Von Hand“, Patient gilt für den ganzen Tab) statt eigener Felder; übrig bleibt die Wahl des Geschlechts für Formeln. Mit der Einstellung „ohne Aufruf aus der Akte“ legt „In T2med ablegen“ Scores von Patienten aus dem Telefonbuch über den automatischen Abgleich ab (Patientennummer + Geburtsdatum, `Mappe::ablegbar`, `Mappe::ablegen`). Test `tests/scores.php`. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 0.1.0-beta.69

- **Anmeldung zur Lehrpraxis nur mit E-Mail-Adresse (Wunsch des Nutzers 14.12.2026):** Ist beim Schicken nur das Muster „Anmeldung Lehrpraxis“
  (bzw. ein Bogen mit freien Wochen) gewählt, genügt die E-Mail-Adresse; Name und Geburtsdatum sind keine Pflicht, ein SMS-Code entfällt, ein
  Patient aus T2med wird nicht verknüpft. Der Bogen fragt Name (`lpname`) und Anschrift (`lpadr`) selbst – ältere Fassungen des Musters bekommen
  beide Fragen beim Schicken vorn ergänzt. Der Briefkasten erhält im Bogen `ohne_geb` und fragt kein Geburtsdatum; die E-Mail nennt es nicht.
  Nach dem Eingang geht die Anmeldung gleich an Personal (mit Anschrift), der Name aus dem Bogen erscheint in der Liste. Ans Tablet geht eine
  solche Einladung nicht. Mit einem älteren Briefkasten fragt die Seite noch nach dem Geburtsdatum (wird ignoriert). Nicht auf der VM geprüft.

## 0.1.0-beta.68

- **Behoben: Abgleich-Dienst durfte nicht in die Austauschordner schreiben.** Der Dienst `praxisherz-fragebogen-abgleich` läuft mit
  `ProtectSystem=strict` und hatte nur den eigenen Datenordner frei. Was er nach dem Ausfüllen meldet – Rechnungsversand an die Kasse, Zahlen
  der Praxisbewertung an QM und Homepage, Anmeldungen zur Lehrpraxis an Personal –, kam deshalb nur an, wenn die Meldung von der Webseite aus
  geschah („Geprüft – freigeben“). Jetzt stehen die Austauschordner in `ReadWritePaths`. Nicht auf der VM geprüft.

## 0.1.0-beta.67

- **Neues Muster „Anmeldung Lehrpraxis“ (Auftrag des Nutzers 13.12.2026):** Für Blockpraktikum, Famulatur und PJ: Art, Universität, Semester,
  Telefon, E-Mail, Anmerkung und die Wunschwochen zum Ankreuzen.
  - Die Wochen kommen beim Schicken aus dem Modul Personal (ab 0.1.0-beta.53, Team → Lehrpraxis): Baustein „Mehrfachauswahl“ mit dem Feld
    `quelle = lehrwochen`. An den Briefkasten gehen nur die freien Wochen, nie Namen oder belegte Zeiten. Ist nichts frei oder gemeldet,
    lehnt das Schicken mit einer Meldung ab.
  - Nach dem Ausfüllen (bei richtigem Geburtsdatum bzw. nach „Geprüft – freigeben“) geht die Anmeldung an Personal; dort bestätigt die Praxis.
  - Vorhandene Installationen bekommen das Muster ausgeschaltet (Vorlagen → einschalten).
  - Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem Briefkasten.

## 0.1.0-beta.66

- **Nur Test:** Die Prüfung „Auftrag fürs Pad ohne Patientendaten“ suchte das Geburtsjahr im ganzen Auftrag und scheiterte, wenn das Ablaufdatum (eine Zahl) zufällig dieselben Ziffern enthielt. Sie lässt dieses Feld jetzt aus. Keine Änderung am Verhalten.

## 0.1.0-beta.65

- **Übergangscode entfernt (Auftrag des Nutzers 12.12.2026):** keine Versionsprüfung des Briefkastens mehr (`BK_HYBRID`, Hinweise „Briefkasten zu alt“ für Tablets) – der Briefkasten auf dem Webspace muss mindestens 0.1.0-beta.12 sein (aktuell beta.14). Einladungen und Bewertung nutzen das hybride Verfahren, sobald ML-KEM verfügbar ist; der alte Bewertungsschlüssel (`bw_geheim_alt`) wird nicht mehr gelesen – noch liegende Bewertungen mit dem alten Schlüssel werden verworfen. Nur mit Tests geprüft, nicht auf dem Webspace, nicht auf der VM.

## 0.1.0-beta.64

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-fragebogen` (vorher `ks-fragebogen`), Datenordner `/var/lib/praxisherz/fragebogen`, Dienste `praxisherz-fragebogen-…`, Programm unter `/opt/praxisherz/fragebogen`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.63

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Zeiten in Listen auch mit Jahr, wenn es nicht das laufende ist; Rückfragen: „Einladung zurückziehen“ und „Neu übersetzen“ als `data-frage` (kein Löschen), „Verbindung zum Briefkasten trennen?“ kurz mit Erklärung im `title`, Score löschen ebenso; Leerzustand der Tablet-Liste; Suchfeld „Fragebogen suchen“. Nicht auf der VM.

## 0.1.0-beta.62

- **„Neuen Fragebogen schicken“ übersichtlicher (Rückmeldung des Nutzers 11.12.2026: die Kacheln waren unübersichtlich, die Versandknöpfe standen ganz unten; Wahl: neuer Entwurf C):** links eine schlichte Liste mit Haken – Favoriten oben, darunter die gespeicherten Gruppen, „Zuletzt geschickt“ und die Kategorien zum Aufklappen –, rechts fest der Patient, die gewählten Bögen und die Versandknöpfe (bleiben beim Scrollen der Liste stehen). Die Kategorienspalte und die Kacheln entfallen.
- Steht der Patient schon fest (aus T2med oder oben gewählt), zeigt die rechte Spalte nur eine Zeile mit Name und Geburtsdatum und darunter Handynummer und E-Mail (Wunsch des Nutzers: der Patient steht ja schon oben).
- Stern, eigene Reihenfolge (Ziehen oder Alt + Pfeil, je Abschnitt), Gruppen und mehrere Bögen mit einem Link bleiben; ein Stern holt den Bogen nach oben zu den Favoriten, ohne Stern steht er wieder in seiner Kategorie. Die Suche klappt alle Abschnitte auf.
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht auf der VM.

## 0.1.0-beta.61

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Beim Schicken ohne Patienten aus T2med oben dieselbe Auswahl wie in den anderen Modulen (Telefonbuch oder von Hand); sie füllt Name, Geburtsdatum und Patientennummer.
- **Ablage mit Patientennummer:** Einladungen merken die Patientennummer (DB 12, Spalte `nummer`, auch beim Aufteilen mehrerer Bögen); mit der Einstellung „ohne Akte“ werden auch diese Bögen über die Anmeldung der Basis abgelegt (Suche nach Nachname und Geburtsdatum, die Patientennummer muss genau passen).
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.60

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.59

- „Zuletzt geschickt“ ordnet Einladungen aus derselben Sekunde richtig (die zuletzt angelegte vorn) und hält die Teile einer aufgeteilten Gruppe in ihrer Reihenfolge beisammen. Fiel nur in der Prüfung auf GitHub auf (Test lief dort langsamer). Nur mit Tests geprüft.

## 0.1.0-beta.58

- **Barrierefreier (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Felder der Sprachfassungen nennen für Bildschirmleser Sprache und Ausgangstext.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.57

- **Mehrere Fragebögen als Gruppe, Kacheln mit eigener Reihenfolge, Favoriten und Kategorien (Wunsch des Nutzers 11.12.2026; Wahl: Entwurf C mit den gespeicherten Gruppen aus Entwurf B):**
  „Neuen Fragebogen schicken“ hat links die Kategorien (Favoriten, je Kategorie, Alle), in der Mitte die Kacheln mit Stern und Suche, rechts den Korb mit
  Patient, den gewählten Bögen in ihrer Reihenfolge und den Knöpfen zum Schicken. Kacheln lassen sich je Benutzer per Ziehen oder Alt + Pfeil ordnen
  (Tabelle `bogen_wahl`), auf „Favoriten“ oder in den Korb ziehen; „Zuletzt geschickt“ darunter.
- **Gruppen:** gewählte Bögen „Als Gruppe merken“ (Tabelle `gruppen`, für alle in der Praxis, mindestens 2, höchstens 6 Bögen, `Auswahl::GRUPPEN_MAX` 30); ein Klick auf die Gruppe füllt den Korb.
  JSON-Route `POST /fragebogen/auswahl` (favorit, ordnen, gruppe-speichern, gruppe-loeschen; Kopf `X-Kienzle-Csrf`, Recht `einladen`).
- **Ein Link für mehrere Bögen** (`Sammelbogen`): der Praxisserver fügt die Bögen zu einem Bogen zusammen (vor jedem Teil ein Zwischentitel, doppelte Kennungen
  umbenannt, Zuordnung in `einladungen.teile`). Nach dem Abholen teilt `Einladungen::uebernehmen` die Antworten wieder auf: jeder Bogen wird eine eigene
  Zeile (`einladungen.gruppe` = Kennung der Einladung) mit eigenem PDF und Akteneintrag wie bisher. **Der Briefkasten bleibt unverändert** (kein Update auf dem Webspace nötig).
- Kategorie je Bogen im Editor (Feld neben dem Titel, Vorschläge aus den Mustern; ohne Angabe nach Muster, sonst „Weitere“). DB 11.
- Nur mit Tests (Ende-zu-Ende mit echtem Briefkasten unter `php -S`) und in der Vorschau (Chromium) geprüft; nicht auf der VM, nicht am iPad/Handy, nicht gegen echtes T2med.

## 0.1.0-beta.56

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Verweis auf „Einstellungen“ der Homepage (vorher „Einrichtung“); Leerzustand der Bewertungsfragen als `p.leerstand`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.55

- Hinweis „Die Bewertung ist seit … nachquantensicher verschlüsselt … Aushang und QR-Codes bitte neu drucken“ unter Bewertung entfernt, ebenso die Einträge dazu unter „Neu in Praxisherz“ (Wunsch des Nutzers: noch nicht im Betrieb, es gibt keine alten Aushänge). `Bewertung::umgestellt` und `bw_umgestellt` entfallen; liegende Bewertungen mit dem alten Schlüssel bleiben lesbar.
- Austauschordner mit Telefon (Patient des Tabs auch im Telefon, Basis 0.22.0-beta.257 nötig – ältere Basis lehnt mehr als fünf Austauschordner ab). Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.54

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** Passt das Geburtsdatum zum Patienten aus T2med, gibt „Geprüft – freigeben und ablegen“ den Bogen frei
  und legt ihn in einem Schritt in die Akte (`freigeben` mit `und=ablegen`).
- Nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.53

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** Ein Patient aus T2med steht oben in der Patientenkarte der Basis – rotes Feld mit großem
  Herz und „T2med“, Name groß, Geburtsdatum und Patientennummer, Mülltonne zum Entfernen; ein Klick auf Herz oder Name öffnet die Akte in T2med
  (`KienzleModul::patientKarte`/`Praxisherz.patientKarte`, core_api 5). Vorher war die Karte grau mit „Patient“ und ohne Herz. Auf der Seite Scores
  steht der Patient aus T2med jetzt ebenfalls in dieser Karte oben über der Seite (links bleibt nur die Wahl des Geschlechts, wenn es fehlt). Der Startcode
  merkt die Patientennummer mit. Seitenkopf: „Fragebogen“ statt „Anwendungen“ über der Überschrift, Startseite heißt „Einladungen“, Knopf „Start“ mit
  Haus-Symbol. Braucht Basis 0.22.0-beta.255. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.52

- **Patient gilt in allen Modulen dieses Tabs (Wunsch des Nutzers, braucht Basis 0.22.0-beta.254):** Routen `/patient-uebergabe` und `/uebergabe-einloesen` (wie Signatur); Austauschordner neu mit Sono (damit fünf). `fragebogen.js` übernimmt beim Öffnen den Patienten des Tabs (auch auf der Score-Seite, Ereignis `ph-patient`), „Entfernen“ vergisst ihn auch für die anderen Module. Mit älterer Basis bleibt alles wie bisher. Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.51

- **Schneller Aufruf aus T2med (Wunsch des Nutzers, wie Kasse 2.3.4-beta.114):** Der Starter antwortet sofort, der Browser öffnet direkt das Modul (`/#launch=…&m=fragebogen` unter dem Modulpfad, ohne Umweg über die Startseite), der Patient wird erst danach aus T2med geladen (`Start::nachDerAntwort` mit `fastcgi_finish_request`). Das Einlösen wartet bis `Start::LADEN_SEKUNDEN` = 25 s; ein Fehler beim Laden erscheint im Browser (Spalten `starts.laedt|fehler`, DB 10). Der Browser zeigt solange „Patient wird aus T2med geladen …“. T2med-Abrufe nutzen die wiederverwendete Verbindung der Basis (`KienzleFhir`). Nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.50

- **Neues Muster „Aufnahmebogen Vertretung“ (Wunsch des Nutzers):** `muster/vertretung.json` (Kürzel FBV, Symbol Checkliste) für Patienten, die zur
  Vertretung kommen – nur das Wichtigste: Anlass, eigene Praxis, Telefon und E-Mail (beide Pflicht), Schwangerschaft (nur Frauen), Erkrankungen, Medikamente,
  Allergien, Sonstiges, Datenschutzhinweis und Unterschrift; mit englischer und ukrainischer Fassung. Vorhandene Installationen bekommen es einmal
  ausgeschaltet dazu (`Boegen::musterAnlegen`). Datenschutztext nicht rechtlich geprüft; nicht mit T2med, nicht auf der VM.

## 0.1.0-beta.49

- **„Sonstiges“ mit Textfeld bei Auswahl und Mehrfachauswahl (Wunsch des Nutzers):** Haken „Zusätzlich ‚Sonstiges‘ mit Textfeld anzeigen“ im Editor
  (Baustein-Feld `sonstiges`, geht an den Briefkasten). Der Patient sieht „Sonstiges“ als letzte Antwort; wählt er sie, erscheint ein Textfeld (höchstens
  300 Zeichen, leer wird bemängelt). Die Antwort ist dann ein Text (Auswahl) bzw. ein Text am Ende der Liste (Mehrfachauswahl); Ansicht, PDF und Akte zeigen
  „Sonstiges: …“, Punkte zählt sie nicht, Bedingungen auf eine Antwortnummer passen nie zum eigenen Text (`Boegen::sonstigesGueltig|optionText`, gleich in
  `formular.js`, Test). **Briefkasten 0.1.0-beta.14 nötig** – ein älterer Briefkasten zeigt „Sonstiges“ nicht an. Nur mit nachgestelltem Briefkasten in
  Chromium geprüft, nicht am echten Handy, nicht auf dem Webspace oder der VM.

## 0.1.0-beta.48

- **Symbol und Farbe je Fragebogen** (Wunsch des Nutzers, Wahl: Entwurf C): im Editor links neben dem Titel ein Knopf, der eine Übersicht der Symbole
  (Medizin, Sonographie, Allgemein) und 20 Farben aufklappt. Das Symbol steht in den Kacheln „Neuen Fragebogen schicken“, klein vor dem Namen des Bogens in der
  Liste der Einladungen und in der Vorlagenliste. Gespeichert in den Daten des Bogens (`symbol`, `farbe`; `Boegen::SYMBOLE`, `FARBEN`, `aussehen`), unbekannte Werte
  fallen auf „Dokument“ bzw. die Vorgabefarbe zurück. Mitgelieferte Muster zeigen ein passendes Symbol, solange keines gewählt ist (`MUSTER_SYMBOL`, auch in
  vorhandenen Installationen). Geht nicht an den Briefkasten. Die medizinischen Symbole kommen aus der Basis 0.22.0-beta.243; mit älterer Basis bietet der Editor nur
  die vorhandenen an. Nur in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.47

- **Muster „Aufnahmebogen Privatpatienten“ neu sortiert (Wunsch des Nutzers):** Grund und Hausarzt, Kontakt, Beruf, Gesundheit (Schwangerschaft,
  Erkrankungen, Operationen, Medikamente, Allergien, Rauchen mit Packungsjahren, Größe/Gewicht/BMI), Mitteilung, dann Versicherung, Rechnungsempfänger,
  Rechnungsversand, GOÄ-Hinweis, Einwilligung PVS und Unterschrift. Sprachfassungen in derselben Reihenfolge. E-Mail und Telefon werden nur einmal
  gefragt; die Hilfetexte sagen, dass dorthin auch Rechnung bzw. SMS-Passwort gehen (`Rechnungsversand::wahl` nimmt die ersten des Bogens).
  Übersetzung „no memories“ → „no reminders“ (Englisch, Ukrainisch). Vorhandene Installationen bekommen das geänderte Muster nur über „Muster neu
  hinzufügen“. Nicht auf der VM geprüft.

## 0.1.0-beta.46

- **Editor, Gliederung:** Nach dem Verschieben einer Zeile (Ziehen oder Alt + Pfeil) bleibt die Liste an ihrer Stelle stehen; vorher sprang sie nach oben,
  weil das Neuzeichnen die eigene Bildlaufstelle der Gliederung verlor. Beim Ziehen rollt die Gliederung (und bei Bedarf die Seite) von selbst, sobald die Maus
  in die Nähe des oberen oder unteren Rands kommt – je näher am Rand, desto schneller. Nur in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.45

- **Bewertung am Praxis-Tablet nach der Umstellung der Verschlüsselung:** `Tablets::fuerBriefkasten` schickt je Tablet `bw` = aktueller Abdruck des
  Bewertungsschlüssels, nur für dieses Tablet verschlüsselt (`Tablets::bewertungPaket`, Nonce aus dem Abdruck – gleicher Abdruck, gleiches Paket). So lernt ein
  vor der Umstellung gekoppeltes Tablet den neuen Schlüssel ohne neuen QR-Code. Braucht Briefkasten 0.1.0-beta.13; bis dahin hilft nur neu koppeln
  (Einstellungen → Tablets → „Neu koppeln“ und QR-Code am iPad scannen). Soll-Prüfsummen für Briefkasten beta.13. Nicht am iPad, nicht auf der VM geprüft.

## 0.1.0-beta.44

- Änderungen von 0.1.0-beta.43 am Fehlermanagement der ML-KEM-Prüfung zurückgenommen (Wunsch des Nutzers): Stand wie 0.1.0-beta.42. Das Hybridverfahren lief auf der
  VM schon mit 0.1.0-beta.42; der Hinweis zeigte nur kurz noch das alte Ergebnis der Prüfung (Zwischenspeicher, nach 5 Minuten erneut geprüft).

## 0.1.0-beta.43

- Hybridverfahren: Scheitert die Prüfung von `lib/mlkem.py`, nennt der Hinweis jetzt die Fehlermeldung (letzte Zeile der Fehlerausgabe, maskiert;
  `Mlkem::fehler`, Speicher `mlkem_fehler`). Nach einem Modul-Update wird sofort neu geprüft (Zwischenspeicher mit Dateistand). Die Selbstprobe
  hängt nicht mehr an der Bibliothek des Servers; deren Abstürze (auch der Rust-Bindung) werden abgefangen. Anlass: auf der VM des Nutzers weiter
  „Ersatzverfahren“ nach beta.42, Ursache dort noch offen. Nicht auf der VM geprüft.

## 0.1.0-beta.42

- **Hybridverfahren auch auf Ubuntu 26.04** (Einladungen und Bewertung): Ubuntu liefert `python3-cryptography` in Fassung 46, ML-KEM gibt es dort erst ab 47 – der Server
  blieb deshalb beim bisherigen Verfahren P-256, und „Modul neu installieren“ half nicht. Neu: `lib/mlkem_rein.py` = ML-KEM-768 nach FIPS 203 in reinem
  Python (gleiche Formate: Seed 64, Schlüssel 1184, Chiffrat 1088 Byte), benutzt von `lib/mlkem.py`, wenn die Bibliothek es nicht kann; kann sie es,
  wird sie bevorzugt. Bitgleich gegen cryptography 50 geprüft (Schlüssel, Kapseln, Entkapseln, implizite Ablehnung; Test
  `modules/fragebogen/tests/test_mlkem.py`). Nicht in konstanter Zeit (Entkapseln nur im Hintergrund-Abgleich). Fragebogen und Homepage liefern
  dieselben Dateien (Test). Hinweistext korrigiert. Nicht auf der VM geprüft. Offene Einladungen mit dem alten Verfahren bleiben, bis sie neu verschickt werden.

## 0.1.0-beta.41

- **Bewertung nachquantensicher** (Wunsch des Nutzers): Sobald der Briefkasten beta.12 meldet und ML-KEM geht, bekommt die Bewertung einen Hybridschlüssel (X25519 + ML-KEM-768). Damit ändert sich ihr Link: **ältere Aushänge und QR-Codes führen nicht mehr zur Bewertung** (Wunsch des Nutzers); die Bewertungsseite erinnert 60 Tage lang daran, den Aushang neu zu drucken. Der Knopf auf der Homepage stellt sich von selbst um. Bewertungen, die vor der Umstellung abgegeben wurden, bleiben lesbar. Fällt ML-KEM beim Abholen aus, bleiben Bewertungen im Briefkasten liegen statt verworfen zu werden. Nicht auf der VM geprüft.

## 0.1.0-beta.40

- **Nachquantensicher (hybrid), Wunsch des Nutzers:** Neue Einladungen werden mit X25519 + ML-KEM-768 geschützt (Briefkasten beta.11). ML-KEM rechnet `lib/mlkem.py` mit „python3-cryptography“ (neu in den Paketen des Moduls); fehlt es, gilt das bisherige P-256-Verfahren als Ersatz. Unten auf der Startseite zeigt eine Zeile, ob das Hybridverfahren aktiv ist oder das Ersatzverfahren, und wie viele offene Einladungen noch das bisherige nutzen. Bereits verschickte Einladungen bleiben lesbar. Format in `docs/MODUL-SCHNITTSTELLE.md`. Nicht auf der VM geprüft.

## 0.1.0-beta.39

- Die Ansicht der Praxis zeigt bei „Rechnungsversand laut Patient“, ob die Wahl noch für die Kasse bereitliegt oder schon übernommen wurde (zur Fehlersuche). Die Kasse ordnet die Wahl jetzt auch bei zweitem Vornamen zu (Kasse beta.109). Nicht auf der VM geprüft.

## 0.1.0-beta.38

- **„Erneut an die Kasse geben“** an ausgefüllten Bögen mit Rechnungsversand-Wahl (nach der Freigabe): schreibt die Wahl noch einmal in den Austauschordner und meldet Erfolg oder den Grund des Scheiterns,
  statt wie bisher ohne Nachprüfung „an die Kasse gegeben“ zu zeigen.

## 0.1.0-beta.37

- **Echtheitsprüfung des Briefkastens** (Wunsch des Nutzers 08.12.2026): `src/Pruefung.php` ruft in zufälligen Abständen (20–90 Minuten, aus dem Abgleich-Dienst) die öffentlichen
  Seiten (`/f/…`, `/b`, `/t/…`) und alle darin verlinkten Skripte und Stile wie ein Patient ab (wechselnde Browserkennung, zufällige Adressen, keine Patientendaten) und prüft:
  strenge Content-Security-Policy, nur bekannte Dateien aus dem eigenen Ordner, nichts Eingebettetes, keine Ereignis-Attribute/iframes, SHA-256 gegen `briefkasten-soll.json`.
  Bei Abweichung: roter Hinweis (Seitenleiste, Überblick, Einstellungen → Briefkasten), Einstellung „Neue Einladungen sperren“ (Vorgabe aus). Knopf „Auf Veränderung prüfen“.
  Unbekannte Briefkasten-Versionen sind nur „nicht vergleichbar“ (kein Alarm). Grenze: Ein Angreifer könnte der Prüfung die echten Dateien zeigen (Frühwarnung, kein Beweis).
  Den Briefkasten auf dem Webspace müssen Sie dafür nicht aktualisieren. Soll-Prüfsummen mit `scripts/briefkasten-soll.py` (Test in `tests/run-all.sh`). Nicht mit echtem Webspace.

## 0.1.0-beta.36

- **Ablage ohne geöffnete Akte** (Wunsch des Nutzers): Einstellungen → „Auch ohne geöffnete Akte ablegen“ (Vorgabe aus, nur nach Freigabe
  durch T2med). Die automatische Ablage wartet dann nicht mehr auf den Aufruf aus der Akte: Für Einladungen mit T2med-ID holt sie einen
  Kontext über die Anmeldung der Basis (`KienzleFhir::kontextOhneAkte`, Geburtsdatum muss passen). Einladungen ohne T2med-ID warten weiter.
  Braucht Basis 0.22.0-beta.215 für diese Einstellung. Verbindung `t2med_geraet` (freiwillig). Nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.35

- **T2med-Zugriff über die Basis:** Für die Praxis ändert sich nichts Sichtbares; Anfragen, Prüfung des Zertifikats und Fehlermeldungen kommen jetzt aus der Basis (`\KienzleFhir`). Braucht Basis 0.22.0-beta.211 oder neuer (`core_api = "4"`); eine ältere Basis lehnt das Modul ab, also zuerst die Basis aktualisieren. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.1.0-beta.34

- **Ein übergroßes Unterschrift-Bild** wird nicht mehr angenommen und kann die automatische Ablage nicht mehr lahmlegen. Im PDF steht dann ein
  Hinweis „Bitte prüfen“. Scheitert die Ablage an einem einzelnen Bogen, werden die übrigen trotzdem abgelegt. Der Briefkasten ist unverändert.
- Nicht mit T2med und nicht auf der VM geprüft.

## 0.1.0-beta.33

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Karteikartentypen mit den vorbelegten Kürzeln (fa, soz, alc, nic) genannt. Keine Änderung am Programm.

## 0.1.0-beta.32

Fehlerbehebungen nach einer Durchsicht des ganzen Programms.

- **Spät abgeholte Fragebögen gehen nicht mehr verloren.** Füllte ein Patient kurz vor Ablauf aus und holte der Praxisserver erst nach dem
  Ablauf ab (Server aus, Internet gestört), war der Schlüssel schon gelöscht und die Antworten ließen sich nicht mehr lesen. Der Schlüssel
  bleibt jetzt 31 Tage über den Ablauf hinaus; in dieser Zeit werden Antworten noch übernommen.
- **Eine ungültige Eingabe verwirft nicht mehr den ganzen Bogen.** Passt eine freie Eingabe nicht (z. B. „1,80 m“ im Zahlenfeld), wird der
  Rest übernommen; die Eingabe steht mit „Bitte prüfen – Eingabe nicht übernommen“ beim Fragebogen und im PDF.
- Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem Webspace.

## 0.1.0-beta.31

- **Kürzel wie in T2med vorbelegt** (Wunsch des Nutzers, nach der Liste der Karteikartentypen von T2med): Familienanamnese „fa“, Sozialanamnese
  „soz“, Alkohol „alc“ gelten, solange unter Einstellungen → „Eintragstypen in T2med“ nichts gespeichert wurde. Wer die Felder leer speichert,
  behält die Antworten wie bisher im Eintrag des Fragebogens.
- **Rauchen geht an den Karteikartentyp Nikotin:** Die fertige Gruppe „Rauchen (mit Packungsjahren)“ und die mitgelieferten Muster schicken den
  eigenen Eintrag mit dem Kürzel „nic“ statt „Rauchen“. Vorhandene Fragebögen ändern sich nicht: dort im Editor bei den Rauchen-Fragen die
  Überschrift auf „nic“ stellen oder das Muster neu hinzufügen.
- Eine leere Antwort erzeugt keinen eigenen Eintrag mehr („Pat: –“).
- Nicht mit echtem T2med geprüft.

## 0.1.0-beta.30

- **Editor übersichtlicher** (Wunsch des Nutzers, gewählt: Entwurf A): Links steht die **Gliederung** – jede Frage eine kurze Zeile mit Nummer,
  Art und Marken („wenn …“, „Pflicht“, „nur Praxis“). Eine Zeile anklicken: Rechts steht nur dieser Baustein zum Bearbeiten. **Verschieben:**
  Zeile mit der Maus an die neue Stelle ziehen, oder Alt + Pfeil nach oben/unten, oder wie bisher die Pfeilknöpfe. Ein neuer Baustein kommt
  hinter den gewählten (die kleinen „+“ zwischen den Fragen gibt es nicht mehr). Seltene Angaben sind eingeklappt, der Stand steht daneben:
  „Nur zeigen, wenn …“, „Nur für bestimmte Patienten“, „Eintrag in T2med“. Einleitung, Kürzel und Punkte des Bogens stehen unter
  „Bogen-Einstellungen“. Passt eine Bedingung nach dem Verschieben nicht mehr (die Frage steht jetzt vor der, auf die sie sich bezieht),
  zeigt die Gliederung das rot an. Am Tablet (ohne Maus) verschieben die Pfeilknöpfe. Nur in der Vorschau (Chromium) geprüft.
- **Neue Kontaktdaten aus dem Fragebogen** (Wunsch des Nutzers): Unter Einstellungen → „Schutz und Zeiten“ lässt sich getrennt für
  Telefonnummer und E-Mail-Adresse wählen, was beim Ablegen geschieht, wenn der Patient etwas anderes angibt als in T2med steht:
  Rückfrage (wie bisher, Vorgabe), automatisch eintragen, wenn in T2med nichts steht (sonst Rückfrage), immer automatisch ersetzen,
  automatisch zusätzlich eintragen (Vorhandenes bleibt) oder nie in die Patientendaten (nur Akteneintrag). Die Rückfrage hat dazu den
  dritten Knopf „Zusätzlich eintragen“. Scheitert das Schreiben in T2med, bleibt es bei der Rückfrage. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.29

- **Rauchen mit Packungsjahren** (Wunsch des Nutzers): Im Editor gibt es unter „+“ die fertige Gruppe „Rauchen (mit Packungsjahren)“: „Rauchen Sie?“,
  „Wie viele Zigaretten pro Tag?“, „Seit wie vielen Jahren?“ und ein Rechenfeld. Das Rechenfeld kennt neben Summe und BMI jetzt die
  **Packungsjahre** (Zigaretten pro Tag ÷ 20 × Jahre, eine Nachkommastelle). Fehlt eine der beiden Angaben, steht nichts in der Akte.
- **Art des Eintrags je Frage** (Wunsch des Nutzers): Bei jeder Frage und jedem Rechenfeld lässt sich wählen, wohin die Antwort in T2med geht:
  in den gemeinsamen Eintrag des Bogens (wie bisher), in einen **eigenen Freitext-Eintrag mit Überschrift** (z. B. „Rauchen“, höchstens
  20 Zeichen), in die **Anamnese** oder in den **Befund**. Fragen mit derselben Wahl landen zusammen in einem Eintrag. Alles geht in einer
  Übertragung an T2med; die Vorschau der Einladung zeigt die eigenen Einträge getrennt.
- **Muster „Aufnahmebogen Privatpatienten“ und „Aufnahmebogen (ausführlich)“ ersetzt** durch die Fassungen des Nutzers, überarbeitet:
  Kurztexte für die Akte bei allen Fragen (ohne doppelten Doppelpunkt), Hinweise wie „Medis:“ stehen nicht mehr sichtbar unter der Frage,
  Rauchen mit Jahren und Packungsjahren (auch für frühere Raucher) als eigener Eintrag „Rauchen“, BMI mit Einstufung, Fragen zur Arbeit nur
  nach ausgefülltem Beruf, Schwangerschaft nur bei Frauen von 14 bis 49. Im Privatbogen steht die Unterschrift zur Einwilligung für die
  Verrechnungsstelle direkt hinter der Einwilligung; die Frage zum Rechnungsversand ist die des Nutzers (E-Mail mit SMS vorbelegt), die
  eigenen Unterschriften je Versandweg entfallen – die Unterschrift am Ende bestätigt alle Angaben. Englische und ukrainische Fassung ergänzt.
  In vorhandenen Installationen: Vorlagen → „Muster neu hinzufügen“ oder die Datei importieren.
- **Neun neue Muster** (Wünsche des Nutzers), alle ausgeschaltet und zum Anpassen gedacht:
  - **Rechnungsversand (Privatpatienten):** für bekannte Privatpatienten nur die Frage nach dem Versandweg; „E-Mail, Passwort per SMS“ ist
    vorgewählt, dazu E-Mail-Adresse, Handynummer und Unterschrift. Die Wahl geht wie beim Privatbogen an die Kasse.
  - **Reisemedizinische Beratung:** Land, Reiseziel, Reisebeginn und -ende, Art der Reise (Hotelaufenthalt, Trekking, Langzeitaufenthalt, enge
    soziale Kontakte) und Reisezweck in der Reihenfolge der Eingabemaske des Nutzers; dazu Vorerkrankungen, Immunschwäche, Medikamente,
    Allergien, Schwangerschaft, Impfpass, frühere Reiseimpfungen, Malaria, Reiseapotheke. Am Ende Kostenhinweis (keine Kassenleistung, Rechnung
    nach GOÄ, **viele Kassen erstatten Reiseimpfungen** – vorher nachfragen), Behandlungsvertrag über die Selbstzahler-Leistung und Unterschrift.
    Ohne festen Betrag; **nicht rechtlich geprüft**.
  - **Kopfschmerz-Fragebogen:** eigene Fragen (Tage im Monat, Dauer, Ort, Art, Stärke, Begleitzeichen, Auslöser, Schmerzmitteltage,
    Warnzeichen, Ausfalltage).
  - **ACT – Asthmakontrolltest:** nur Gerüst mit Punkten 1–5 und Wertung (ab 20 gut, 25 vollständig kontrolliert); der Wortlaut ist geschützt
    und muss von der Praxis eingetragen werden (wie beim CAT-Test).
  - **DMP-Verlaufsbögen** für Asthma, COPD, KHK, Diabetes mellitus Typ 2 und Osteoporose: eigene Fragen der Praxis für die Zeit seit dem letzten
    Termin (Beschwerden, Notfälle, Medikamente, Rauchen mit Packungsjahren, Bewegung, Impfungen, BMI, Schulung, eigenes Ziel). Sie ersetzen
    nicht die DMP-Dokumentation und sind **nicht fachlich geprüft**.
- **Neue Muster kommen auch in vorhandene Installationen:** jedes später mitgelieferte Muster wird einmal ausgeschaltet angelegt (gelöschte
  kommen nicht wieder). Geänderte Muster wie die beiden Aufnahmebögen holt „Muster neu hinzufügen“ unter Vorlagen (legt alle Muster mit dem
  Zusatz „neues Muster“ zusätzlich an).
- Die neuen Muster haben keine Sprachfassungen.
- Der Briefkasten bleibt unverändert (Rechenfelder und die Art des Eintrags gehen nie dorthin).
- Nicht mit echtem T2med geprüft (Anamnese-/Befund-Eintrag und eigene Überschrift als Kürzel nur nach der Beschreibung der Schnittstelle),
  nicht auf der VM. Die ukrainischen Texte der neuen Fragen sind nicht von einer Muttersprachlerin geprüft. Keine Entwürfe gezeigt.
- **Ein Auswahlfeld für beide Wege in die Akte:** „Art des Eintrags in T2med“ im Editor bietet jetzt zusammen an: eigener Freitext mit
  Überschrift, Anamnese, Befund (neu in dieser Version) und die festen Eintragstypen Familienanamnese, Sozialanamnese, Alkohol aus beta.28
  (Kürzel in den Einstellungen, „Pat:“ davor). Intern heißt die Liste der neuen Arten `Boegen::EINTRAGSARTEN`, die der Eintragstypen bleibt
  `Boegen::EINTRAEGE` (`akteEintraegeTyp`).

## 0.1.0-beta.28

- **Eigener Eintragstyp in T2med je Frage** (Wunsch des Nutzers): Im Editor (Baustein → „Akteneintrag und nur für bestimmte Patienten“) wählen Sie
  für eine Frage „Familienanamnese“, „Sozialanamnese“ oder „Alkohol“. Die Antwort steht dann nicht im Akteneintrag des Fragebogens, sondern als
  eigener Eintrag dieser Art in der Akte – immer mit „Pat:“ davor (Angabe des Patienten). Es gibt nur diese drei Arten.
- **Einmal einrichten:** Einstellungen → „Eintragstypen in T2med“: je Art das Kürzel eintragen, das die Zeilenart in Ihrem T2med hat. Ohne Kürzel
  bleibt die Antwort wie bisher im Akteneintrag des Fragebogens. Die Kürzel sind nicht vorbelegt.
- Keine Entwürfe gezeigt. Nicht mit echtem T2med, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.27

- **SMS nur an Handynummern** (Wunsch des Nutzers): „Per SMS“ ist beim Anlegen einer Einladung ausgegraut, bis eine der Form nach gültige Handynummer
  eingetragen ist; an der Einladung ebenso, wenn die gespeicherte Nummer keine Handynummer ist. Festnetznummern gelten nicht mehr (auch nicht für den SMS-Code).
- Das Ausgrauen beim Anlegen braucht Basis 0.22.0-beta.185; mit älterer Basis prüft nur der Server. Nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.26

- **Editor: „+“ zwischen den Bausteinen** (Wunsch des Nutzers): Vor jedem Baustein steht ein kleines „+“. Ein Klick zeigt die Arten; nach der Wahl
  steht der neue Baustein genau an dieser Stelle. „Baustein hinzufügen“ am Ende bleibt.
- **Fehler behoben: Die Seite sprang bei Änderungen nach oben.** Nach dem Verschieben, Einfügen oder Ändern einer Bedingung bleibt die Seite jetzt
  an ihrer Stelle; auch nach dem Speichern kehrt sie dorthin zurück.
- **Bedingung „nicht leer“:** „Zeigen: nur wenn …“ geht jetzt auch nach freien Eingaben (kurzer und langer Text, Zahl, Datum, Telefonnummer,
  E-Mail-Adresse) – mit „nicht leer (ausgefüllt)“ oder „leer (nicht ausgefüllt)“. **Dafür muss der Briefkasten auf dem Webspace mindestens
  0.1.0-beta.9 sein;** ein älterer zeigt Fragen mit dieser Bedingung nie an.
- Im Browser der Vorschau geprüft; nicht auf der VM, nicht mit dem Briefkasten auf dem Webspace. Es wurden keine Entwürfe gezeigt.

## 0.1.0-beta.25

- **Rechnungsversand: Passwortweg wählen und unterschreiben** (Wunsch des Nutzers): Die Frage „Rechnungsversand“ kennt jetzt zwei E-Mail-Antworten:
  „per E-Mail, Passwort per SMS“ und „per E-Mail, Passwort ist das Geburtsdatum“. Im Editor lässt sich eine Antwort **vorbelegen**
  („Vorbelegte Antwort“); der Patient kann sie ändern. Die Kasse verschickt dem Patienten danach so, wie er es gewählt hat.
- Muster „Privatpatient“: vorbelegt ist „per E-Mail als geschützte Datei – das Passwort kommt per SMS“; bei beiden E-Mail-Antworten bestätigt der
  Patient seinen Wunsch mit einer **Unterschrift** (bei SMS zusätzlich Pflichtfeld Handynummer). Die Unterschrift steht im PDF des Fragebogens.
- **Vorhandene Installationen:** Muster werden nicht neu angelegt. Bitte unter Vorlagen die Frage zum Rechnungsversand im Editor anpassen
  (Antworten, Bedeutung, Vorbelegung, Unterschrift mit „nur wenn“). Die bisherige Bedeutung „per E-Mail“ bleibt gültig (Passwort nach Einstellung der Kasse).
- Die Vorbelegung zeigt der Briefkasten erst ab 0.1.0-beta.8 – **bitte den Briefkasten auf dem Webspace aktualisieren**.
- Keine Entwürfe gezeigt. Wortlaut der Einwilligung nicht rechtlich geprüft; nicht im Browser am Handy und nicht auf der VM geprüft.

## 0.1.0-beta.24

- **Rechnungsversand im Fragebogen** (Wunsch des Nutzers): Der Patient wählt selbst, ob er Privatrechnungen **per Brief** (auf Wunsch mit Duplikat)
  oder **per E-Mail** bekommt. Die Wahl geht an das Modul Kasse und ist dort die Voreinstellung für diesen Patienten (Einzel- und Sammelversand).
  - Im Editor hat jede Auswahlfrage den Haken „Rechnungsversand“; darunter legen Sie je Antwort fest, was sie bedeutet (Brief, Brief mit Duplikat,
    E-Mail, keine Bedeutung).
  - E-Mail-Adresse und Handynummer (für das Passwort per SMS) nimmt der Fragebogen zuerst aus Fragen, die nur bei der Antwort „E-Mail“ erscheinen,
    sonst aus den ersten Fragen dieser Art im Bogen, sonst aus der Einladung.
  - Gemeldet wird, sobald der Bogen ausgefüllt ist und das Geburtsdatum stimmt – sonst erst nach „Geprüft – freigeben“. Beim ausgefüllten Bogen
    steht, was der Patient gewählt hat.
  - Das Muster **„Aufnahmebogen Privatpatienten“** enthält die drei Fragen jetzt (auch auf Englisch). Ein schon angelegter Bogen ändert sich nicht:
    dort die Frage im Editor ergänzen.
- Der Briefkasten auf dem Webspace braucht dafür keine neue Fassung.
- **Nicht geprüft:** auf der VM, mit echtem Briefkasten auf dem Webspace. Für den Editor wurden keine Entwürfe gezeigt.

## 0.1.0-beta.23

- **51 Scores sind jetzt mitgeliefert – alle ausgeschaltet** (Wunsch des Nutzers; bisher gab es sie nur als Datei zum Importieren). Sie stehen unter
  Vorlagen → Scores mit der Marke „bitte prüfen“; die Praxis prüft Formeln, Grenzwerte und Wortlaut und schaltet per Schiebeschalter ein, was sie nutzen will.
  Ohne Gewähr: Die Rechenwege sind mit Proben geprüft, die Sollwerte aber nicht an den Originalarbeiten. Fragebögen mit geschütztem Wortlaut sind nur in
  Stichworten enthalten; ob die Praxis sie verwenden darf, klärt sie selbst.
- Jeder mitgelieferte Score wird nur einmal angelegt (Ordner `scores` des Moduls, `Scores::musterAnlegen`, Merkliste `score_muster`, Datenbank-Fassung 9):
  Gelöschte kommen nicht wieder, geänderte bleiben unverändert, und gibt es schon einen Score mit gleichem Namen (z. B. aus einer früher importierten Datei),
  wird nichts doppelt angelegt. Was eine Praxis schon eingeschaltet hat, bleibt eingeschaltet.
- Der Verfasser-Vermerk der früher verteilten Score-Dateien entfällt: Die mitgelieferten Scores tragen keinen, und bei schon importierten wird er entfernt.
- Geprüft mit Tests und in Chromium in der lokalen Vorschau; nicht auf der VM, nicht mit echtem T2med.

## 0.1.0-beta.22

- **Ein- und Ausschalten per Schiebeschalter** direkt in der Liste unter Vorlagen, für Fragebögen und für Scores (Wunsch des Nutzers: das Häkchen beim
  Bearbeiten wurde kaum gefunden). Ein Klick schaltet sofort um; ausgeschaltete Zeilen sind blasser. Das Häkchen „Eingeschaltet“ beim Bearbeiten bleibt.
  Bei den Scores ersetzt der Schalter den Knopf „Einschalten/Ausschalten“; nicht eingeschaltete Scores tragen weiter die Marke „bitte prüfen“.
- Neue Aktion `bogen-aktiv` (`Boegen::einschalten`, Recht „Vorlagen“). Auf dem Handy stehen Schalter und Knöpfe unter dem Text.
- Das Dateifeld hinter „Importieren“ ist jetzt sicher versteckt (war je nach Browser neben dem Knopf sichtbar).
- Geprüft mit Tests und in Chromium in der lokalen Vorschau (breit und 390 px); nicht auf der VM.

## 0.1.0-beta.21

- **Zwei neue Muster** (Wunsch des Nutzers, aus seinen Bögen übernommen), als Dateien im Ordner `muster/` des Moduls (`Muster::dateien`, gleiches Format wie der
  Export unter Vorlagen), jeweils mit englischer Fassung und **ausgeschaltet** angelegt:
  - „Aufnahmebogen (ausführlich)“: zusätzlich Einwilligung in Erinnerungen per SMS/E-Mail, Notfallkontakt, Beruf (Stunden, sitzend/stehend, geistig/körperlich),
    Schwangerschaftsfrage nur bei Frauen, Unterschrift.
  - „Aufnahmebogen Privatpatienten“: dazu Anschrift, private Krankenversicherung, Art der Versicherung, Tarif, Rechnungsempfänger, Hinweis zur GOÄ sowie die
    Einwilligung zur Abrechnung über eine Verrechnungsstelle mit eigener Unterschrift. **Der Einwilligungstext nennt die Verrechnungsstelle des Nutzers; jede
    Praxis muss ihn vor dem Einschalten durch den Text ihrer eigenen Stelle ersetzen oder die Bausteine löschen.**
- Neue Installationen bekommen die Muster von selbst; bestehende über Vorlagen → „Muster neu hinzufügen“.
- Texte nicht rechtlich geprüft; nicht auf der VM geprüft.

## 0.1.0-beta.20

- Scores: Feld „Kommentar“ unter den Fragen (freiwillig, höchstens 500 Zeichen). Der Kommentar steht im Akteneintrag, beim Kopieren und im Verlauf der Mappe
  (verschlüsselt gespeichert); im Ausgabetext am Platzhalter `{{kommentar}}`, sonst als eigene Zeile „Kommentar: …“ am Ende. Vorhandene und importierte
  Scores brauchen keine Änderung. Nur mit Tests und im Testbrowser geprüft, nicht auf der VM und nicht mit echtem T2med.

## 0.1.0-beta.19

- Scores (Vorlagen → Scores): „Einschalten“ ist jetzt grün, „Ausschalten“ rot (Wunsch des Nutzers; beide Knöpfe sahen fast gleich aus).
- Ausgeben ohne eingerichtetes Tablet: Admins sehen neben „Am Pad zeigen“ einen kleinen Knopf „+ Tablet“, der zur Karte „Tablets“ der Einstellungen führt
  (Wunsch des Nutzers; der Knopf „Ans Tablet“ erscheint wie bisher erst, wenn ein Tablet angelegt ist). Ohne Adminrecht bleibt die Stelle leer.
- Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.18

- **Zahlen der Praxisbewertung für das QM:** Beim Abgleich schreibt das Modul die Summen der Bewertung (Anzahl, Durchschnitt und Verteilung je Frage, für
  30 Tage, 90 Tage, 12 Monate, alles und die letzten Quartale) in den Austauschordner `fragebogen_qm`. Das QM zeigt sie im neuen Reiter „Patientenbefragung“
  (QM ab 0.1.0-beta.16). Einzelne Bewertungen und Anmerkungen verlassen das Modul nicht. Nicht auf der VM geprüft.

## 0.1.0-beta.17

- **Scores für die Sprechstunde** (Wunsch des Nutzers, Wahl: Entwurf C mit dem Verlauf aus B): neue Seite „Scores“. Links der Patient (aus T2med über den
  Knopf „Scores“ oder „Fragebogen“, sonst von Hand), rechts die Scores mit Suche, Fachgebieten als Filter und eigenen Favoriten. Der Score rechnet beim
  Ausfüllen mit; Alter und Geschlecht kommen vom Patienten. „In die Mappe“ merkt das Ergebnis, „Verlauf dieses Patienten“ zeigt frühere Werte, mit geöffnetem
  T2med-Patienten legt „In T2med ablegen“ alle Ergebnisse von heute als **einen Akteneintrag** ab; sonst „Text kopieren“.
- **Angaben für alle Scores:** Größe, Gewicht, Kreatinin, Blutdruck, Bluthochdruck, Diabetes und weitere feste Angaben gibt man je Patient nur einmal ein; jeder
  Score, der sie braucht, übernimmt sie (mit Datum, ältere werden als „alt“ markiert). Größe und Gewicht kommen auch aus einem ausgefüllten Fragebogen.
  **Aus T2med lassen sie sich nicht lesen** – die Schnittstelle gibt nur Name, Geburtsdatum und Geschlecht her (Vorgabe von T2med: nur dokumentierte Funktionen).
- **Praxisherz liefert keine Scores mit** (Entscheidung des Nutzers). Unter Vorlagen → Scores legt man sie im **Editor** an: Felder (Ja/Nein, Auswahl,
  Mehrfachauswahl, Zahl) mit Punkten, beliebig viele Ergebnisse mit **Formel** (rechnen, vergleichen, `wenn`, `min`, `max`, `runden`, `ln`, `exp` …), Stufen mit
  Farbe, und der **Ausgabetext** mit Platzhaltern (`{{titel}}`, `{{ergebnis}}`, `{{stufe}}`, `{{angaben}}`, `{{datum}}`, jede Kennung). Rechts „Ausprobieren“ rechnet sofort mit.
- **Export und Import** als Datei (`praxisherz-score`, Format in `docs/MODUL-SCHNITTSTELLE.md`) zum Weitergeben, z. B. im Forum. Die Datei enthält nie
  Patientendaten. Übernommene Scores sind **ausgeschaltet, bis jemand sie geprüft und eingeschaltet hat**; jede Datei und jede Seite trägt den Hinweis „ohne Gewähr“.
- Gerechnet wird nur auf dem Praxisserver, mit einer eigenen kleinen Formelsprache (kein Programmcode aus der Datei). Angaben und Verlauf liegen verschlüsselt in
  der Datenbank, der Patient nur als Prüfsumme. Einstellungen → Scores: Aufbewahrung des Verlaufs (Vorgabe 2 Jahre), ab wann eine Angabe als alt gilt, Kürzel des Akteneintrags.
- Neues Recht „Scores ausfüllen“ (`scores`, für die MFA nicht vorgewählt); anlegen, ändern, importieren mit dem Recht `vorlagen`. Zweiter T2med-Aufruf
  `praxisherz-scores://` („Scores“, Adresse unter Einrichtung → T2med → Drittanbieter-Anbindung). Datenbank Fassung 8.
- Nicht geprüft: echtes T2med (Akteneintrag nur gegen die nachgestellte Schnittstelle), VM. Kein PDF für Scores. Ob das Rechnen von Scores unter das
  Medizinprodukterecht fällt und welche Scores urheberrechtlich geschützt sind, ist nicht geklärt – auch deshalb liefert das Modul keine mit.

## 0.1.0-beta.16

- **Bewertung auch über die Homepage** (Wunsch des Nutzers): Das Modul meldet dem Modul Homepage den Link zur Bewertung (Austauschordner `fragebogen_homepage`,
  nur Adresse und Schlüsselabdruck); dort gibt es unter Einrichtung den Knopf „Praxis bewerten“. Daten, Schlüssel, Fragen und Auswertung bleiben hier.
- **Herkunft in der Auswertung:** Tablet, Aushang, Homepage und Link werden getrennt gezählt. Der QR-Code des Aushangs trägt dafür ein eigenes Kürzel –
  **einen schon gedruckten Aushang bitte neu drucken**, sonst zählt er als „Link“ (er funktioniert weiter). Braucht den Briefkasten ab 0.1.0-beta.5.
- Nach dem Update einmal `sudo bash installer/install.sh` bzw. das Update der Basis, damit der Austauschordner entsteht. Nicht auf der VM geprüft.

## 0.1.0-beta.15

- **Tablet im Wartezimmer** (Wunsch des Nutzers, Wahl: Entwurf B mit Geburtsdatum aus C): Unter Einstellungen → Tablets ein Tablet anlegen und einmal mit dem
  QR-Code koppeln (Seite des Briefkastens, als Symbol auf den Home-Bildschirm legen, am iPad „Geführter Zugriff“; keine App aus dem App Store). Beim Ausgeben
  gibt es dann den Weg „Ans Tablet“: Der Fragebogen erscheint dort ohne Scannen, mit den Anfangsbuchstaben; der Patient tippt sein Geburtsdatum ein und füllt aus.
  „Vom Tablet nehmen“ holt ihn zurück; nach 60 Minuten verfällt der Auftrag am Tablet von selbst (die Einladung bleibt). Läuft über das Internet, das Tablet muss nicht im Praxisnetz sein.
- **Anonyme Praxisbewertung** (Wahl: Entwurf 2, vier Gesichter): neue Seite „Bewertung“ mit Auswertung (Durchschnitt, Vergleich mit dem Zeitraum davor,
  Verlauf nach Wochen bzw. Monaten, Verteilung je Frage, Anmerkungen nur mit Monat), Reiter „Fragen“ (Fragen, Einleitung und Dank frei änderbar, Fragen ergänzen,
  umsortieren, entfernen) und Reiter „QR-Code und Aushang“ (Link, QR-Code, **Aushang A4 als PDF** fürs Wartezimmer). Erreichbar auch über den Knopf am Tablet.
  Bewertungen kommen ohne Namen an; gespeichert wird nur der Tag. Abschaltbar.
- Neues Recht „Auswertung der Praxisbewertung ansehen“ (`bewertung`); Fragen ändern mit dem Recht `vorlagen`, Anmerkungen löschen mit `loeschen`, Tablets nur Admins.
- Zeigt der Briefkasten auf dem Webspace noch die alte Fassung, steht das als Hinweis bei den Tablets (dort den Briefkasten aktualisieren, ab 0.1.0-beta.4).
- Datenbank-Fassung 7. Geprüft mit Tests (echter Briefkasten per `php -S`, Entschlüsselung unter Node) und in Chromium; **nicht mit einem echten iPad, nicht auf
  einem echten Webspace, nicht auf der VM**. Bildschirmfotos für das README fehlen noch.

## 0.1.0-beta.14

- Anleitung im README: Adresse unter Einrichtung → T2med → Drittanbieter-Anbindung, Knopf unter Funktionsleiste.

## 0.1.0-beta.13

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht, jetzt mit Bildern (Startseite, Vorlagen-Editor); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.12

- **Erklärungen hinter dem „?“:** Lange graue Erklärtexte unter Überschriften der Einstellungen erscheinen jetzt erst nach einem Klick auf das runde „?“ neben der Überschrift.
- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.11

- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.10

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.9

- **Einstellungen im neuen einheitlichen Aufbau** (Wahl des Nutzers: Entwurf C): Bereiche links mit Zustandspunkt, Inhalt rechts; am Handy als Leiste oben. Braucht Basis 0.22.0-beta.116. Im Browser geprüft, nicht auf der VM.

## 0.1.0-beta.8

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Einladungen für Patienten aus T2med tragen die gemeinsame Marke mit rotem Herz und „T2med“. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.7

- **Automatisch nach T2med** (Wunsch des Nutzers): Ausgefüllte Bögen mit passendem Geburtsdatum gehen als PDF samt Akteneintrag von selbst in die Akte, sobald ein gültiger
  T2med-Zugang für diesen Patienten da ist (Start aus T2med mit „Fragebogen“, höchstens 4 Stunden alt; Prüfung jede Minute im Dienst `kienzle-fragebogen-abgleich`,
  `src/Uebertragung.php`). Abgelegt von „automatisch“; Fehler stehen am Bogen und werden nach 10 Minuten erneut versucht. Einstellung „Ausgefüllte Fragebögen automatisch in
  T2med ablegen“ (Vorgabe an). Der Knopf „In T2med ablegen“ bleibt.
- **Andere Telefonnummer oder E-Mail:** nicht mehr per Häkchen, sondern als Frage am Bogen: „Ja, in T2med ersetzen“ (PUT Patient, nur telecom) oder „Nein, nur als Akteneintrag“
  (eigener Eintrag mit den neuen Angaben). Ohne gültigen Zugang wird die Wahl gemerkt und beim nächsten Öffnen des Patienten ausgeführt. Offene Fragen als Hinweis
  „Fragebogen: neue Kontaktdaten“ und Marke „Kontakt prüfen“ in der Liste. Spalten `kontakt_offen` (verschlüsselt), `auto_fehler`, `auto_versuch` (DB 6).
- Mit Tests geprüft (nachgestellte T2med-Schnittstelle); nicht mit echtem T2med.

## 0.1.0-beta.6

- **Größe und Gewicht für T2med vorbereitet** (Wunsch des Nutzers): Zahl-Fragen haben im Editor die Auswahl „In T2med als: Körpergröße (cm) / Gewicht (kg)“ (`t2med`, `Boegen::T2MED`).
  Im Akteneintrag stehen sie immer als „Körpergröße: 180 cm“ und „Gewicht: 81 kg“; `Boegen::messwerte` liefert die Werte (auch aus den Feldern eines BMI-Rechenfelds, Meter werden
  in cm umgerechnet). Die Ansicht zeigt „Für T2med vorgemerkt“. Als eigener Messwert geht noch nichts an T2med: dafür gibt es bisher keine dokumentierte Schnittstelle. Die Muster
  (Aufnahmebogen) sind markiert. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.5

- **Akteneintrag in T2med: eine Zeile je Frage** (Wunsch des Nutzers): erst der Titel des Fragebogens, darunter jede Antwort, jedes Rechenfeld und die Punkte in einer eigenen Zeile (statt mit „;“ hintereinander). Die Vorschau in der Ansicht zeigt es genauso. Nicht mit echtem T2med geprüft.

## 0.1.0-beta.4

- **Vom Pad nehmen** (Wunsch des Nutzers): Steht der QR-Code am Unterschriftenpad oder wartet er auf ein freies Pad, zeigt die Einladung das an, mit Knopf „Vom Pad nehmen“
  (Aktion `pad-weg`, `Pad::stand|wegnehmen`, Spalte `einladungen.pad`, DB 5). Wartende Aufträge löscht das Modul, angezeigte beendet der Pad-Dienst der Signatur über `<kennung>.weg`.
- Mit Tests geprüft; nicht am echten Pad.

## 0.1.0-beta.3

- **Ausgeben mit einem Klick** (Wunsch des Nutzers): „QR-Code drucken“ legt die Einladung an und druckt den Bon sofort auf dem Bondrucker der Praxis (Praxis → Drucker,
  ESC/POS roh über `$k->drucken(…, ['raw'])`, `src/Bon.php`: Text in Codepage 858, QR-Code als Rasterbild aus dem eigenen QR-Erzeuger, 58 oder 80 mm) – ohne Druckdialog.
  „Erneut drucken“ an offenen Einladungen ebenso. „Am Bildschirm zeigen“ legt nur an (QR-Code in der Ansicht).
- **QR-Code am Unterschriftenpad** (Wunsch des Nutzers): Knopf „Am Pad zeigen“; Auftrag `pad-qr/<kennung>.json` (QR-Matrix, Titel, Praxis, Frist 5 Minuten, keine Patientendaten)
  im neuen Austauschordner mit der Signatur (`[[exchange]] module = "signatur"`, `src/Pad.php`). Die Signatur meldet ihre Pads in `pads.json`; ohne Pad ist der Knopf gesperrt.
- **Archiv:** Reiter „Archiv“, runde Knöpfe „Archivieren“/„Zurückholen“ in jeder Zeile der Liste und in der Ansicht (Recht `lesen`), Spalte `einladungen.archiviert` (DB 4).
  Archivierte Bögen zählen nicht mehr in Hinweisen und Zählern; gelöscht wird nach denselben Fristen wie bisher.
- **Löschen mit eigenem Recht** `loeschen` (nicht für die MFA vorgewählt): Mülleimer in jeder Zeile und in der Ansicht, mit Rückfrage. Offene Einladungen erst zurückziehen.
- Mit Tests geprüft; nicht mit echtem Bondrucker oder Pad.

## 0.1.0-beta.2

- **Sprachen** (Wunsch des Nutzers): Sprachfassungen je Fragebogen (Englisch, Türkisch, Arabisch, Russisch, Ukrainisch, Polnisch, Rumänisch, Französisch, Italienisch, Spanisch)
  mit DeepL erzeugen (Verbindung `uebersetzung`, nur Texte der Vorlage) und von Hand verbessern (Vorlagen → Fragebogen → Sprachfassungen). Der Patient wählt die Sprache auf
  der ersten Seite; Bedienwörter in allen diesen Sprachen, Arabisch von rechts nach links. Die Antworten zum Ankreuzen erscheinen in der Praxis auf Deutsch.
- **Freitexte lokal übersetzen:** Knopf „Freitexte übersetzen“ an einem ausgefüllten Bogen (Verbindung `uebersetzung_lokal`, LibreTranslate auf dem Praxisserver, Basis
  0.22.0-beta.107); die Übersetzung steht unter der Antwort, im PDF und im Akteneintrag.
- **Nur für bestimmte Patienten:** je Frage Geschlecht und Alter; entschieden beim Einladen auf dem Praxisserver (Geschlecht und Geburtsdatum aus T2med oder von Hand),
  der Briefkasten erfährt beides nie. Folgefragen („nur wenn …“) wie bisher.
- **Rechenfelder:** Summe der Punkte gewählter Fragen (z. B. CAT-Wert) oder BMI aus Größe und Gewicht, mit Stufen; nur für die Praxis sichtbar.
- **Akteneintrag:** Kurztexte je Frage und je Antwort („Text | Punkte | Kurztext“), Schalter „in den Akteneintrag“, Kürzel je Bogen; beim Ablegen schreibt Praxisherz nach dem PDF
  einen Freitext-Eintrag (Observation mit Kürzel) mit Vorschau in der Ansicht.
- **Telefonnummer und E-Mail:** neue Bausteine; weichen sie von T2med ab, schlägt die Ansicht vor, sie beim Ablegen zu übernehmen (`PUT /Patient` mit If-Match, nur `telecom`).
- **Versand sichtbar:** an jeder Einladung der Stand jeder SMS/E-Mail („wird verschickt“, „verschickt“, „nicht verschickt“ mit Meldung des Versanddienstes).
- Muster aktualisiert (Kurztexte, BMI, Schwangerschaft nur Frauen 12–55, Telefon/E-Mail, CAT-Wert als Rechenfeld); „Muster neu hinzufügen“ legt sie zusätzlich an. DB 3.
- Geprüft mit Tests und Chromium; nicht mit echtem T2med (Akteneintrag, Kontakt), echtem DeepL oder echten Sprachmodellen.

## 0.1.0-beta.1

- **Neues Modul** (Wunsch des Nutzers, 01.12.2026; Oberfläche Entwurf A, Patientenseite Entwurf B, eigener Briefkasten statt WordPress):
  Patientinnen und Patienten füllen Fragebögen zu Hause aus; die Antworten kommen Ende-zu-Ende-verschlüsselt zurück.
- **Ablauf:** In T2med beim Patienten „Fragebogen“ klicken (Aufruf `praxisherz-fragebogen://`, Patient per FHIR) oder den Patienten von Hand eintragen →
  Fragebogen wählen → Link als QR-Bon (Druck über den Browser, 80 mm oder A4), per SMS oder per E-Mail (Nachrichten-Ausgang der Basis). Der QR-Code lässt sich
  auch direkt vom Bildschirm scannen.
- **Sicherheit:** je Einladung eigenes Schlüsselpaar P-256 (geheimer Teil verschlüsselt auf dem Server); in den Briefkasten gehen nur Kennung, Ablauf, öffentlicher
  Schlüssel und Aufbau des Fragebogens, nie Name oder Geburtsdatum. Der Link trägt hinter `#` den Schlüsselabdruck (erreicht keinen Server). Der Browser
  verschlüsselt (ECDH, HKDF-SHA-256, AES-256-GCM, gebunden an die Einladung). Abholen jede Minute (Dienst `kienzle-fragebogen-abgleich.timer`), HMAC-unterschrieben
  mit Zufallswert, danach im Briefkasten gelöscht. Antworten liegen verschlüsselt im Modul.
- **Zweiter Schutz (Einstellungen):** nur Geburtsdatum, Geburtsdatum und SMS-Code (eigene SMS, höchstens 5 Versuche) oder je Einladung wählbar. Das Geburtsdatum
  prüft der Praxisserver; passt es nicht, ist „In T2med ablegen“ gesperrt, bis jemand „Geprüft – freigeben“ klickt.
- **Zeiten (Einstellungen):** Gültigkeit des Links, Aufbewahrung nach der Ablage, Aufbewahrung abgelaufener Einladungen. Ausgefüllte, nicht abgelegte Bögen werden nie von selbst gelöscht.
- **Startseite (Entwurf A):** links die Liste (Ausgefüllt | Verschickt | Abgelegt | Abgelaufen, Suche, Filter je Fragebogen), rechts Patientenkarte, Antworten (Skalen
  als Punktreihe, Punktzahl mit Stufe, Unterschrift als Bild), „In T2med ablegen“ (PDF als DocumentReference; nur wenn der in T2med geöffnete Patient passt:
  T2med-Kennung bzw. Name und Geburtsdatum), „PDF ansehen“, „Neuen Fragebogen schicken“.
- **Vorlagen:** Editor mit Bausteinen (Hinweistext, Ja/Nein, Auswahl, Mehrfachauswahl, Skala, kurzer/langer Text, Datum, Zahl, Unterschrift), Pflichtfragen,
  Folgefragen („nur wenn …“), Punkte und Stufen; Export/Import als Datei. Muster: Aufnahmebogen, Datenschutzerklärung mit Unterschrift, Gesundheitsuntersuchung,
  CAT-Test (nur Gerüst mit Punkten, Wortlaut selbst eintragen – urheberrechtlich geschützt; bis dahin ausgeschaltet).
- Rechte `einladen`, `lesen` (beide MFA-Vorlage), `vorlagen`; Einstellungen nur für Admins. Hinweise an die Basis (Zahl der ausgefüllten Bögen, Ton) ohne Namen.
- Geprüft mit Tests (echter Briefkasten über `php -S`, Verschlüsselung mit `formular.js` unter Node) und Chromium (Modulseiten und Patientenseite in Handygröße).
  **Nicht geprüft:** echte T2med-Ablage, echter Webspace mit HTTPS, echter SMS-/E-Mail-Versand, Bondrucker, Ubuntu 26.04.
