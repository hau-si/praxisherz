# Basis – Release-Notizen

## 0.22.0-beta.503

- **Nur die Basis aktualisieren.** Einmal `install.sh` ist beim Update über die Weboberfläche nicht nötig; der neue Zeitgeber `praxisherz-neustart.timer` kommt mit.
- **Neu: Einrichtung → Sicherheit → „Schutz prüfen“.** Eine Liste mit Ampel, das Wichtigste zuerst: Authenticator-App, Verschlüsselung, Sicherung, Firewall, Updates, Neustart, Konten, Löschfristen und mehr. Zu jedem Punkt ein Satz und ein Knopf. Was Praxisherz nicht erkennen kann, haken Sie ab; nach einem Jahr fragt es neu.
- **Sicherheitsupdates von Praxisherz sind jetzt gekennzeichnet.** Wartet eines, steht auf der Startseite eine rote Karte, und Admins bekommen eine E-Mail. Übersprungene Versionen zählen mit.
- **Sicherheitsupdates der Basis und der Module spielt der Server von selbst ein**, zu jeder Uhrzeit, nach einer Ankündigung und mit einer Kopie des alten Stands. Schlägt es fehl, läuft die alte Version weiter. Zuerst kommt die Basis, dann kommen die Module; nie neben einer Sicherung, einer Wiederherstellung oder dem Installer. Wer von Hand zurückgeht, bekommt dieselbe Version nicht noch einmal von selbst. Ausschalten unter Einrichtung → Updates.
- **Wichtig:** Von selbst geht das nur mit gültig signierten Versionen. Die Vorabversionen im Beta-Kanal sind zurzeit nicht signiert; diese meldet Praxisherz nur, einspielen muss sie ein Admin.
- **Neustart nach Sicherheitsupdates von Ubuntu:** Ab Werk sofort mit Ankündigung, zehn Minuten vorher auf allen offenen Seiten. Praxisherz wartet auf Telefonate, Kartenzahlungen, Sicherungen und Updates. Admins können gleich neu starten oder dreimal um eine Stunde verschieben; läuft ein Telefonat, fragt Praxisherz vorher nach. Nachts bricht er nach einer Stunde Warten auch ein Telefonat ab. **Während des Neustarts (etwa 3 Minuten) sind Telefonanlage und Notfallruf nicht erreichbar.** Wählbar unter Einrichtung → Server → Neustart: sofort, nur nachts, nie von selbst.
- **Steht auf Ihrem Server schon ein solcher Neustart aus, wird er nach diesem Update bald angekündigt.** Wer das nicht möchte, stellt gleich nach dem Update auf „nur nachts“.
- **Am T2med-Server noch einmal die Setup-Datei ausführen.** Diese Fassung des Agents (2.35.0) bringt den Klick erst mit. Auf Rechnern mit eingespielter Zuordnung kommt sie deshalb nicht von selbst: Am T2med-Server Praxisherz im Browser öffnen, Einrichtung → Arbeitsplätze, „Praxisherz-Setup.exe“ laden und doppelklicken (Linux: ZIP und `sudo bash install-linux.sh`). Alle anderen PCs aktualisieren sich wie immer selbst.
- **Danach genügt am T2med-Server ein Klick:** Liegt in Praxisherz eine neuere Fassung, steht am Symbol neben der Uhr „Neue Agent-Version … bereit – hier klicken“. Das Fenster nennt die alte und die neue Version, und ein Administrator bestätigt sie mit „Ja“. Linux: `sudo /opt/praxisherz-agent/praxisherz-starter --agent-aktualisieren`.
- **Weiter nie von selbst und nie aus der Ferne:** Die Zustimmung gilt nur für genau diese Fassung, nur einmal und höchstens eine Stunde. Klappt die Aktualisierung nicht, bleibt die bisherige Version.
- **Zuordnung abgelehnt, weil der Agent zu alt ist:** Praxisherz sagt das jetzt schon beim Hochladen und auf der Karte „Zuordnung“, mit beiden Versionen und dem Weg. Nach der Aktualisierung holt der Agent die Zuordnung von selbst.
- **Einrichtung → Arbeitsplätze** zeigt beim T2med-Server, wenn dort eine ältere Version läuft.
- **Protokoll des Agents:** Eine abgelehnte Zuordnung steht nur noch einmal da, mit dem nächsten Schritt. „Drucker nicht eingerichtet“ und „Telefon nicht eingerichtet“ stehen auf einem Windows Server höchstens einmal je Start, mit dem Zusatz „auf einem Server normal“.
- **Hilfe:** neues Thema „Schutz prüfen und Verdacht auf einen Angriff“, auch mit der Meldung innerhalb von 72 Stunden.
- **E-Mails:** Fehlt die Adresse oder der Mailversand, steht das jetzt bei Updates, Neustart und „Schutz prüfen“.
- **Behoben:** Zwei Sicherungen laufen nie mehr gleichzeitig; die zweite wartet.
- **Diagnose-Paket:** enthält jetzt die Ampeln der Liste, ohne Namen.
- **Für die Entwicklung:** GitHub prüft täglich die Fremdpakete auf bekannte Lücken (`.github/workflows/sicherheit.yml`).
- Praxisherz-Agent 2.35.0, für Windows nur gebaut, nicht dort ausgeführt; das Symbol am PC kündigt den Neustart nicht an. Nur mit Tests und nachgestellten Systemprogrammen geprüft, nicht auf der VM und nicht mit einem echten Neustart.

## 0.22.0-beta.502

- **Zuerst die Basis, dann die Module Aufgaben (beta.59), Personal (beta.80), Fragebogen (beta.120) und Auswertung (beta.8) aktualisieren.** Einmal `install.sh` ist nicht nötig.
- **Neu: Einrichtung → Benutzer und Gruppen → Zuständigkeiten.** Wer kümmert sich um Impfungen, DMP oder die Abrechnung? Tragen Sie Personen oder eine Gruppe ein, auf Wunsch eine Vertretung. Die bisherigen „Funktionen“ des Moduls Aufgaben kommen von selbst herüber, samt Personen und Aufgaben. Sie tragen nichts neu ein.
- **Listen zum Abarbeiten:** Haken Sie an, welche Listen dazugehören: DMP ohne Termin, Vorsorge, Chroniker ohne Kontakt, HZV ohne Kontakt, „Nachmelden und prüfen“ und im Recall DMP, Vorsorge und Impfungen. Beginnt der Name mit „DMP“, sind die DMP-Listen von selbst angehakt, bis Sie einen Haken ändern.
- **Karte auf der Startseite und in „Mein Tag“:** je Zeile eine Zahl und ein Knopf, der die passende Liste öffnet. Nur Zahlen, keine Namen. Jede Zahl steht nur einmal da. Das Modul Aufgaben ist dafür nicht nötig.
- **Rechte vergibt Praxisherz nie von selbst.** Fehlt jemandem das Recht für eine Liste, nennt der Reiter das Recht mit einem Link dorthin, bei einer Gruppe gleich zu deren Rechten. Die Person sieht die Zahl und den Hinweis, sich zu melden.
- **Vertretung:** Sie sieht die Karte, sobald alle Zuständigen den ganzen Tag fehlen oder ihr Konto gesperrt ist. Wer an einem Tag fehlt, meldet das Modul Personal.
- **Alles erledigt?** „Nichts mehr offen“ steht nur da, wenn für alle Listen der Zuständigkeit aktuelle Zahlen vorliegen. Erinnerungen ohne Antwort zählen bei „bitte anrufen“ mit.
- **Aufnahmebogen fragt nach Vorarzt und Vorsorge** (Module Fragebogen und Auswertung): nur gesetzlich Versicherte, alles freiwillig. Die Antworten stehen beim Patienten unter „Laut Patient“, und die Hinweise zu Vorsorge und 03220H rechnen damit. In eigenen Aufnahmebögen einmal auf „Fragen ergänzen“ klicken. Neue Patienten ohne T2med-Nummer warten, bis die Nummer feststeht.
- **Auswertung:** Versorgungspauschale 03100 und Vorsorge je HZV-Vertrag (Hautkrebs-Screening, Bauchschlagader, Beratung zur Darmkrebs-Früherkennung), siehe Release-Notiz des Moduls.
- Praxisherz-Agent unverändert 2.34.0. Nur mit Tests und in der Vorschau geprüft, nicht auf der VM.

## 0.22.0-beta.501

- **Zuerst die Basis, dann die Module aktualisieren:** Auswertung 0.1.0-beta.7, Kalender 0.1.0-beta.13. Der T2med-Server braucht nichts Neues.
- **Recall zählt Kalenderjahre:** Die Gesundheitsuntersuchung ist jetzt ab dem 1. Januar wieder fällig, in jedem, jedem zweiten oder jedem dritten Kalenderjahr. Der mitgelieferte Anlass steht auf „alle 3 Jahre“. Hatten Sie den Abstand geändert, bleibt er. Von Praxisherz berechnete spätere Termine rücken auf den 1. Januar, von Hand gesetzte bleiben.
- **Eigener Abstand je Patient:** Mit dem Modul Auswertung kommt er aus dem HZV-Vertrag, sonst von der KV; am Eintrag steht „alle 2 Jahre (HZV)“. Ohne das Modul wählen Sie ihn am Eintrag unter „Datum und Abstand“. Er gilt auch nach dem Abhaken. Den Vertrag erfährt der Recall nicht.
- **In die HZV oder heraus:** Beim nächsten Übernehmen gilt der neue Abstand, mit „x Abstände angepasst“. Fälliges und Einträge mit Termin werden nicht verschoben, von Hand Gewähltes bleibt.
- **Der Termin zählt, nicht der Klick:** Vergibt der Kalender im Dezember einen Termin für Januar, gilt für die nächste Erinnerung der Tag des Termins (Kalender ab beta.13). Haken Sie im Januar etwas ab, das laut T2med im Dezember gemacht wurde, zählt der Dezember. Wird der Termin abgesagt, kommt die Erinnerung zurück, auch wenn der Abstand inzwischen angepasst wurde.
- **Wer am längsten wartet, zuerst:** in der Liste und beim Verschicken.
- **Hautkrebs-Screening** als Vorschlag für einen Anlass (Praxis → Recall → Einstellungen), ab Werk nicht angelegt.
- **Hilfe:** neue Abschnitte zu Bescheiden, „Nachmelden und prüfen“ und „Ärzte und Qualifikationen“ unter „Abrechnung auswerten“.
- **Suche im Menü** findet Bescheide, Richtigstellung, Nachmelden, Qualifikationen und „DMP ohne Termin“.
- **Recall:** neuer Anlass „DMP-Kontrolle“ für die Liste „DMP ohne Termin“ der Auswertung. Er entsteht beim ersten Benutzen; in der Nachricht steht nur „Kontrolltermin“. Gibt es schon einen Anlass mit diesem Namen, übernimmt Praxisherz ihn und setzt den Text auf „Kontrolltermin“. Aus der Auswertung kommt jetzt auch „Einladen oder anrufen“: Wer zugestimmt hat und erreichbar ist, wird vorgemerkt, alle anderen stehen unter „Bitte anrufen“.
- **Behoben:** Eine Auswahl aus der Auswertung mit dem Anlass „Kontrolltermin“ ging verloren, solange es ihn im Recall noch nicht gab.
- **Schneller:** Lange Listen mit Aufgabe je Zeile brauchten am Handy mehrere Sekunden, weil der Browser die Sternchen für Pflichtfelder auch an zugeklappten Formularen setzte. Jetzt erst beim Aufklappen.
- Praxisherz-Agent unverändert 2.34.0.

## 0.22.0-beta.500

- **Zuerst die Basis, dann das Modul Auswertung aktualisieren:** Auswertung 0.1.0-beta.6.
- **T2med-Server:** Für die DMP-Zahlen dort das Paket (Praxisherz-Setup.exe) einmal neu ausführen und danach eine neue Fassung der Zuordnung einspielen. Alles andere läuft auch ohne.
- **Menü links ohne unnötige Bildlaufleiste:** Die Zeilen passen sich jetzt an, wenn der Name in zwei Zeilen steht oder unten ein Knopf dazukommt. Gerollt wird nur noch, wenn der Bildschirm wirklich zu niedrig ist.
- **Hilfe:** neuer Abschnitt „Behandlungsprogramme (DMP)“ unter „Abrechnung auswerten“.

**Praxisherz-Agent 2.34.0**

- Zählt auf Wunsch die DMP-Dokumentationen je Programm und Quartal, mit dem Tag des Exports. Nur Zahlen, keine Patienten.
- Nicht unter Windows und nicht mit einer echten T2med-Sicherung geprüft.

## 0.22.0-beta.499

- **Zuerst die Basis, dann die Module aktualisieren:** Auswertung 0.1.0-beta.5, Kasse 2.3.4-beta.171, Telefon 0.1.0-beta.223, Fragebogen 0.1.0-beta.119, Dokumente 0.1.0-beta.89, Sono 0.1.0-beta.66, Terminzettel 1.3.0-beta.58, Kalender 0.1.0-beta.12.
- **T2med-Server:** Dort das Paket (Praxisherz-Setup.exe) einmal neu ausführen, wenn Sie eine Zuordnungsdatei selbst hochladen wollen oder den genauen Stand des Lesens sehen möchten.
- **Einrichtung erkennbar:** Das Menü ist hellblau, solange Sie in der Einrichtung sind, auch in der schmalen Leiste und am Handy.

**Zahlen aus T2med**

- **Woher kommen die Daten?** Jede Einstellung, die Daten aus T2med holt oder dorthin schreibt, nennt ihre Quelle: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand. Einrichtung → T2med zeigt oben „Was kommt woher?“.
- **Stand auf jeder Karte:** wartet, liest gerade, zuletzt gelesen mit Zahl, oder nicht geklappt mit Grund und nächstem Schritt. Die Seite erneuert sich von selbst. Meldet sich der T2med-Server zehn Minuten nicht, steht das da.
- **Kasten „Lesen“** mit einem Knopf „Alles jetzt lesen“ und dem Stand aller Bereiche; einzelne mit „nur diesen Bereich“. Solange gelesen wird, sind die Knöpfe gesperrt und sagen warum. Ein zweiter Klick löst kein zweites Lesen aus, auch nicht von einem anderen PC. Nach zehn Minuten ohne Antwort sind sie wieder frei, mit Grund.
- **Kürzere Seite:** Was eingerichtet oder ausgeschaltet ist, klappt zu und zeigt nur Name und Stand. Offen steht, was fehlt, einen Fehler meldet oder auf Ihre Entscheidung wartet.
- Sind Angaben der Zuordnung unbekannt und ist der Agent älter, rät die Seite zuerst, ihn zu aktualisieren.
- **Zuordnungsdatei selbst hochladen:** in der Karte „Zuordnung“ auswählen oder hineinziehen, ohne Lizenzserver. Es gilt die zuletzt geladene oder hochgeladene. Am T2med-Server fragt der Agent ausdrücklich nach, weil diese Datei nicht vom Hersteller unterschrieben ist; dort steht die Prüfsumme zum Vergleichen. Ein Nein merkt er sich.
- Wer die Datei mit den Summen und die Zuordnungsdatei verwechselt, liest, wohin sie gehört, auch im Fenster am T2med-Server.
- Verzeichnis: Der Abgleich aus der T2med-Sicherung und das Einlesen einer Liste sind getrennt.

**Recall und Warteliste**

- Nimmt ein Patient über die Warteliste im Kalender einen Termin an, wird die passende offene Erinnerung von selbst abgehakt; er wird nicht mehr angeschrieben. Passend heißt: Am Anlass ist genau diese Terminart gewählt. Andere Erinnerungen bleiben offen.
- Hat der Anlass keine Terminart oder passen mehrere, steht in der Liste „Hat Termin am …“ mit dem Knopf „Abhaken“.
- Unter „Erledigt“ steht, warum von selbst abgehakt wurde, mit Rückgängig. Wird der Termin abgesagt oder erscheint der Patient nicht, ist die Erinnerung wieder offen.
- Eine Nachricht, die zu einem vergebenen Termin noch im Ausgang wartet, wird zurückgeholt. Die Datenbank des Recalls stellt sich selbst um (Fassung 5).

**Praxisherz-Agent 2.33.0**

- Liest die kurzen Bereiche zuerst. Meldet, was er gerade liest, ob er auf die Sicherung von T2med wartet und was die Zuordnung erlaubt.
- Benutzt aus einer Zuordnungsdatei nur Werte, die er vorher geprüft hat.

Für Module: core_api 22 (`quelle`, `quellen`, `akteWege`, `akteQuellen`). Nur mit Tests und Vorschau geprüft, nicht auf der VM; Agent für Windows und macOS nur gebaut, dort nicht ausgeführt.

## 0.22.0-beta.498

- **Zuerst die Basis, dann die Module aktualisieren:** Kasse 2.3.4-beta.170, Telefon 0.1.0-beta.222, Fragebogen 0.1.0-beta.118, Sono 0.1.0-beta.65, Auswertung 0.1.0-beta.3. Auf dem Webspace: Briefkasten 0.1.0-beta.32 und Lizenzserver 0.1.0-beta.25.
- **T2med-Server:** Dort das Paket (Praxisherz-Setup.exe) einmal neu ausführen. Der Agent aktualisiert sich dort nicht von selbst.
- Was eingerichtet ist, läuft weiter: Vorhandene PCs, Tablets und Tischtelefone müssen Sie nicht neu verbinden, und die Firewall schaltet sich nicht von selbst um.

**Neue PCs erst nach Freigabe**

- Ein neu eingerichteter PC wartet, bis ein Admin auf der Startseite oder unter Einrichtung → Arbeitsplätze „Freigeben“ wählt. Bis dahin bekommt er keine Daten. Für viele PCs: „Neue PCs 60 Minuten lang ohne Rückfrage annehmen“.
- Ein PC, der in Praxisherz entfernt wurde („Arbeitsplatz unbekannt oder entfernt“), braucht einmal das Paket und danach die Freigabe.
- Der Starter-Schlüssel aus dem Paket gilt nur noch an freigegebenen PCs. Übergang: Solange sich ein PC mit einem Agent vor 2.32.0 meldet, dürfen unbekannte Adressen Module weiter aufrufen. Der T2med-Server, der sich absichtlich nicht selbst aktualisiert, und PCs, die 30 Tage still sind, zählen dabei nicht.

**Firewall**

- **Neue Server** schalten sie am Ende der Installation ein, auch Start-ISO und fertige VM. Erreichbar bleibt der Server aus allen privaten Netzen: Praxisherz, SSH, Drucken und die Ports der Module. Ports, die aus dem Internet erreichbar sein sollen (Telefonanbieter), gibt ein Admin selbst frei; die Seite nennt sie.
- Sie bleibt aus und sagt es, wenn der Server nur eine öffentliche Adresse hat, jemand von außen per SSH angemeldet ist oder das Laden scheitert.
- **Vorhandene Server:** Ist die Firewall aus, gibt es im Überblick und auf der Firewall-Seite den Knopf „Einschalten“; danach innerhalb von 2 Minuten bestätigen. Laufen auf dem Server noch andere eigene Programme, deren Ports vorher unter „Eigene Ports“ eintragen.
- Wird eine Änderung nicht bestätigt oder abgelehnt, bleibt die vorherige Einstellung aktiv und wird auch so angezeigt.
- Notweg an der Konsole: `sudo praxisherz-firewall aus`.

**Praxisherz-Agent 2.32.0**

- Zeigt „wartet auf Freigabe“ am Symbol und läuft danach von selbst weiter. Das Paket noch einmal auszuführen behält einen gültigen Zugang; nur kopierte oder unbekannte PCs melden sich neu an.
- Nennt bei Aufrufen seinen PC und erklärt eine Ablehnung verständlich.
- Windows: Die Einrichtung wartet auf das Anmelden. Vorher konnte der Agent danach ohne Verbindung bleiben, bis er neu gestartet wurde. Einen neuen Zugang übernimmt er jetzt auch im laufenden Betrieb.
- Windows Server ohne Internetdruckclient: Der Agent richtet dort keine Drucker ein und startet den Druckdienst nicht mehr immer wieder neu.
- **Behoben:** „Die Zahlen passen nicht zur Zuordnung – zu viele Angaben sind unbekannt“. Bei einzelnen Fällen in T2med steht kein mögliches Quartal. Dort gilt jetzt der Beginn des Falls, und einzelne solche Fälle halten das Lesen nicht mehr an. Woran der frühere Agent scheiterte, versucht der neue von selbst noch einmal. Eine neue Zuordnungsdatei ist dafür nicht nötig.
- Passt eine Datensicherung nicht zur Zuordnung, nennt das Protokoll am T2med-Server die Stellen, ohne Werte und ohne Patientendaten.

**Zahlen aus T2med: Zuordnung laden, Datensicherung einstellen**

- Die Zuordnung laden Sie mit einem Klick unter Einrichtung → T2med → Zahlen aus T2med. Dafür braucht es eine gültige Lizenz. Am T2med-Server erscheint dann am Symbol neben der Uhr „Zuordnung bereit – hier klicken“; gelesen wird erst, wenn dort ein Administrator zustimmt. Eine Datei von Hand einzuspielen geht weiter.
- Ordner der Sicherungen, Leseprogramm und Uhrzeiten stellen Sie je T2med-Server in Praxisherz ein. „Am T2med-Server suchen“ schlägt sie vor. Leere Felder nehmen die Angabe aus der Zuordnungsdatei.
- Ein neuer Ordner oder ein neues Leseprogramm gilt erst mit der Zustimmung am T2med-Server, Uhrzeiten gelten sofort. Netzwerkadressen und Verknüpfungen nimmt der Agent nicht an.
- Die Seite sagt, woran es liegt: Ordner nicht gefunden, keine Sicherung darin, älter als 7 Tage, Leseprogramm fehlt oder zu alt, wartet auf Zustimmung.

**Patientenverzeichnis aus T2med: Altpatienten auslassen**

- Unter Einrichtung → T2med → Zahlen aus T2med, „Welche Patienten?“: Statt aller Patienten kommen auf Wunsch nur die mit mindestens einer Abrechnungsziffer, seit einem Datum Ihrer Wahl und nur von bestimmten Ärzten. Ab Werk kommen weiter alle.
- Wer einen künftigen Termin, eine laufende HZV-Teilnahme oder einen Fall in diesem oder dem vorigen Quartal hat, ist immer dabei; im Zweifel kommt der Patient mit. Kommt ein Altpatient wieder, steht er nach der nächsten Sicherung von selbst im Verzeichnis.
- Ausgelassene Patienten verlassen den T2med-Server nicht. Wie viele es sind, steht in der Vorschau.
- Altpatienten, die schon im Verzeichnis stehen, entfernen Sie dort mit einem eigenen Knopf. Wer von Hand Eingetragenes, einen Wunsch, eine Einwilligung, ein Heim, einen Recall, einen Hausbesuch oder einen Rückruf hat, bleibt. Offenes in einem Modul, etwa ein Anliegen, prüft der Knopf nicht.
- Dafür muss auf dem T2med-Server einmal das neue Paket ausgeführt werden. Kann der Agent dort noch niemanden auslassen, übernimmt Praxisherz nichts und sagt es.

Datenbanken: Basis Fassung 12, Kasse Fassung 42, Fragebogen Fassung 25. Nur mit Tests und Vorschau geprüft, nicht auf der VM; Agent für Windows und macOS nur gebaut, dort nicht ausgeführt.

## 0.22.0-beta.497

- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh`. Grund: neue Wege für den Agent, neue Vorlage des Druckservers, neue Ordner zwischen den Modulen.
- **Reihenfolge:** zuerst die Basis, dann die Module. Auswertung 0.1.0-beta.2 und Telefon 0.1.0-beta.221 lassen sich mit einer älteren Basis nicht installieren; die Seite Module sagt das (Schnittstelle für Module 21).
- **Zahlen aus T2med:** Erst muss auf dem T2med-Server der Agent 2.31.0 laufen, danach die neue Zuordnungsdatei einspielen.
- **Sonogerät nach dem Update prüfen:** Es kommen nur noch eingerichtete Geräte an. Gerätename und IP-Adresse stehen unter Sono → Einstellungen → Geräte.
- **Auf dem Webspace aktualisieren:** Briefkasten 0.1.0-beta.31 und Lizenzserver 0.1.0-beta.24.
- Zusammen aktualisieren: Auswertung 0.1.0-beta.2, Kalender 0.1.0-beta.11, Kasse 2.3.4-beta.169, Telefon 0.1.0-beta.221, Dokumente 0.1.0-beta.88, Fragebogen 0.1.0-beta.117, Homepage 0.1.0-beta.67 (Plugin 0.21.0), Sono 0.1.0-beta.64.
- **Ab Werk aus:** alles, was etwas aus T2med liest, das Fenster „Offene Ziffern“ und das Abhaken in der Kasse.

**Zahlen aus T2med (Einrichtung → T2med → Zahlen aus T2med)**

- Der Praxisherz-Agent auf dem T2med-Server liest nachts eine fertige Datensicherung. An T2med ändert er nichts, die Sicherung bleibt dort. Vier Schalter: Summen, Patientenverzeichnis, Hinweise je Patient, Rechnungen. Eingeschaltet wird am T2med-Server und in Praxisherz, sonst kommt nichts.
- **Patientenverzeichnis:** gleicht sich jede Nacht ab, auf Wunsch mit HZV-Vertrag und Sterbedatum. Fehlen plötzlich viele Patienten, hält es an und fragt nach. Verstorbene bekommen keine Nachrichten und Anrufe mehr.
- **Pins:** Ein Admin wählt, welche Pins „nicht mehr bei uns“ bedeuten; vorher ist nichts angekreuzt. Von Hand geht es im Verzeichnis. Diese Patienten bekommen keinen Recall und keine Vorschläge; vereinbarte Termine, Rechnungen und Befunde laufen weiter.
- **Rechnungen:** Nummer, Betrag, Datum und Zahlungsstand der Privatrechnungen der letzten 24 Monate, ohne Namen und Patientennummern.
- **Fenster „Offene Ziffern“:** Ein Klick in T2med zeigt rechts unten am PC die Fragen zur Abrechnung dieses Patienten. Mit Patientendaten nur, wenn an diesem PC jemand mit dem Recht „Hinweise je Patient“ angemeldet ist; nach 60 Sekunden ist es weg.

- **Bundesland für die Auswertung:** kommt aus Praxis → Öffnungszeiten → Feiertage.

**Recall und Wiederherstellen**

- **Nach dem Wiederherstellen einer Datensicherung** verschicken Recall und Kalender nichts von selbst, bis ein Admin bestätigt. Sonst ginge ein zweites Mal hinaus, was nach der Sicherung schon verschickt wurde. Der Hinweis mit dem Knopf steht auf der Startseite, unter Praxis → Recall und oben im Kalender. Der Recall hält auch an, wenn Sie unter Einrichtung → Updates zur vorigen Version zurückgehen.
- Ändert Sono das Datum der Kontrolle, obwohl schon ein Termin vergeben ist, entsteht keine zweite Erinnerung. Wird der Termin abgesagt, gilt das neue Datum.
- Patienten aus der Auswertung kommen als Auswahl an, mit Zahl und Grund, wenn jemand nicht übernommen wurde.

**Sicherheit**

- Eine ausgeschaltete Firewall steht rot auf der Startseite und unter Einrichtung, mit Erklärung.
- Angaben zu Patienten gehen nur an den PC, der unter dieser Adresse verbunden ist. GDT-Ergebnisse ohne bekannten PC bleiben liegen und stehen im Protokoll.
- Druckserver: Fertige Aufträge vergisst der Server nach einer Minute. Abbrechen kann einen Auftrag nur, wer ihn geschickt hat, oder die Verwaltung.
- Nach der Anmeldung führt der Rückweg nur auf geprüfte Adressen.

Auswertungen gelten ohne Gewähr auf Richtigkeit und Aktualität, ohne Haftung für eventuelle Schäden. Datenbanken: `patienten.sqlite` Fassung 14, Kasse Fassung 41, Sono Fassung 13, Auswertung Fassung 4, Fragebogen Fassung 24; umgestellt wird beim ersten Öffnen.

Nicht geprüft: echtes T2med, Windows, Mac, VM, echte Geräte (Sonogerät, Telefon, Tablet, Drucker), Webspace. Gelesen wurde nur eine erfundene Datensicherung. Regeln und Beträge sind nicht fachlich, das Verfahren nicht rechtlich geprüft.

## 0.22.0-beta.496

- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh`. Grund: neue Dienste für Warteliste, Anrufe und Zettel, ein geänderter Dienst des Recalls, neue Ordner zwischen den Modulen und die neuen Grenzen des Systemprotokolls.
- **Und einmal nachsehen:** Haben Sie in Dokumente schon einmal eine Aufbewahrung gespeichert, gilt weiter Ihre Zahl. Damit die neuen 14 Tage gelten, leeren Sie Dokumente → Einstellungen → Aufbewahrung → „Erledigte Dokumente“.
- Zusammen aktualisieren: Kalender 0.1.0-beta.10, Homepage 0.1.0-beta.66 (Plugin 0.20.0), Telefon 0.1.0-beta.220, Terminzettel 1.3.0-beta.57, Fragebogen 0.1.0-beta.116, Sono 0.1.0-beta.63, Kasse 2.3.4-beta.168, Dokumente 0.1.0-beta.87, Signatur 0.1.0-beta.119, QM 0.1.0-beta.37.
  Die Arbeitsplätze holen sich den Agent 2.30.1 von selbst. Schnittstelle für Module unverändert.
- **Ab Werk aus:** alles, was von selbst handelt oder nach außen geht (Recall von selbst verschicken, Warteliste, automatischer Anruf, Anmelden am Eingang, andere Sprachen, Online-Sperre, KI-Suche).

**Hausbesuch dokumentieren**

- Am Besuch schreiben Sie Anamnese, Werte, Befund, Therapie und Notiz auf, mit Textbausteinen zum Antippen. Gespeichert wird von selbst. Schreiben zwei am selben Besuch, bleiben beide Texte erhalten.
- „In die Akte schreiben“ bringt alles nach T2med (über das Modul Telefon). Was noch fehlt, steht auf der Seite Hausbesuche unter „Noch nicht in der Akte“ und als Zahl auf der Startseite. Es wird nie von selbst gelöscht; Übertragenes nach 30 Tagen (einstellbar).
- „Unterwegs“ am Handy hat dieselben Felder, auch ohne Netz. Am PC übernimmt „In die Dokumentation“ alles mit einem Klick.
- Schreiben Sie über GDT, lesen Sie die Gerätedatei „SMS an Patienten“ in T2med einmal neu ein, sonst kommen vermutlich nur fünf Zeilen an.

**Recall**

- Meldet sich jemand vier Wochen nicht, wird er noch einmal fällig, danach steht er unter „Bitte anrufen“. Zurückgekommene E-Mails sehen Sie dort sofort.
- Je Anlass „Von selbst verschicken“: morgens eine Tagesliste, drei Stunden Bedenkzeit, „Heute nicht“ hält alles an. Höchstens zwei Nachrichten je Erinnerung.
- Auf Wunsch steht in der Nachricht ein eigener Link zu freien Zeiten im Kalender. „Vorschläge nach Alter“ merkt nur vor, wen Sie anhaken.

**Kalender und Module**

- Kontrolltermin mit einem Klick aus Sono und Recall, Stichwortsuche, Warteliste, Reihen, Wartende und mehr: siehe die Notizen der Module.

**Weniger schreiben, weniger Platz**

- **Sicherung:** Die Kopien der Datenbanken entstehen im Arbeitsspeicher, wenn sie höchstens ein Viertel des freien Speichers brauchen, sonst wie bisher auf der Platte. Inhalt und Wiederherstellen bleiben gleich.
- **Kopie der Moduldaten vor einem Update:** verschwindet 3 Tage nach dem gelungenen Update, sobald seitdem eine Sicherung gelungen ist. Ohne eingerichtete Sicherung bleibt sie bis zum nächsten Update.
- **Systemprotokoll:** höchstens 50 MB und 7 Tage statt 200 MB und 14 Tage. Eigene Werte des Servers gelten weiter.
- Ein überwachter Ordner im Netzwerkspeicher ohne neue Datei schreibt nichts mehr.
- In den Modulen: Dokumente, Kasse, Telefon, Fragebogen, Signatur, Sono und QM bewahren weniger doppelt und weniger lange auf. Zahlungen, Belege und Unterschriften bleiben wie bisher.

**Protokoll und Mitarbeiterkarten**

- Auflegen, Anmelden, Abnehmen, „Sichtschutz aufgehoben“ und Stempelwünsche stehen in einem eigenen Protokoll (Einrichtung → Sicherheit → Protokoll). Es ist nach 7 Tagen weg und kommt nicht in die Datensicherung. Stempeln und Zeiterfassung sind nicht betroffen.
- „Akte öffnen“ und gelungene Übergaben an T2med, auch die der Hausbesuche, stehen nicht mehr im Änderungsprotokoll. Fehler, Fehlversuche, Anmeldungen und Änderungen bleiben.
- „Zuletzt benutzt“ in der Kartenliste ist auf den Tag genau. Ältere Kartenzeilen bleiben im Änderungsprotokoll, bis sie dort von selbst herausfallen.
- Aufträge an die PCs: Der Inhalt (auch PDF) wird gelöscht, sobald der PC ihn übernommen hat oder ein Fehler endgültig ist.
- **Agent 2.30.1:** Kartenzeilen in `starter.log` nennen keine Namen mehr und sind nach 7 Tagen weg.
- Einrichtung → Übersichten nennt die neuen Löschfristen, auch für die Dokumentation der Hausbesuche.

Datenbanken: `recall.sqlite` Fassung 4, `hausbesuche.sqlite` Fassung 6, `kalender.db` Fassung 11, Dokumente Fassung 27; umgestellt wird beim ersten Öffnen.

Nicht geprüft: VM, T2med, iPhone, echte Telefonleitung, SMS, E-Mail, WordPress, Bondrucker, echte Mitarbeiterkarte, Windows und macOS. Die Sicherung ist mit echtem restic 0.16 und echtem Arbeitsspeicher-Ordner in der Testumgebung geprüft. Die Textbausteine und Altersgrenzen sind nicht ärztlich, der automatische Versand, die Anrufe und die Sperre nicht rechtlich geprüft.
Tests laufen jetzt auch kurz nach Mitternacht und an Feiertagen gleich.

## 0.22.0-beta.495

- **Seitenleiste mit mehr Platz für die Module:** Die Zeilen teilen sich die Höhe des Bildschirms und werden rund ein Drittel höher. Kopf, Notfall und Fuß brauchen weniger Platz.
- Oben links führt das Herz zur Startseite, daneben steht die angemeldete Person. Der runde Knopf mit den zwei Pfeilen neben dem Namen ist „Benutzer wechseln“.
- Unten stehen „Einrichtung“, „Hilfe“ und „Schmal“. „Tastatur“ steht auf der Seite Hilfe; F1 geht überall.
- Notfall und „Leise“ bedienen Sie wie bisher.

**Module, Updates und Lizenz: kein Blinken mehr**

- Während etwas läuft, lädt die Seite nicht mehr alle paar Sekunden neu. Sie fragt im Hintergrund nach und tauscht nur aus, was sich geändert hat. Erst am Ende lädt sie einmal.
- Beim runden Pfeil dreht sich nur noch der Pfeil selbst, ohne zweiten Kreis. Startet Praxisherz zwischendurch neu, steht das dabei.

**Behoben: „Fehler“ an der Kachel KI-Anbieter**

- Eine einmal gescheiterte „Verbindung prüfen“ blieb stehen, auch wenn die KI längst wieder ging. Der KI-Dienst fragt jetzt selbst nach: nach 10, 20 und 40 Minuten, danach stündlich, mit einer winzigen Anfrage ohne Praxisdaten und nur, solange etwas offen ist.
- Ist der KI-Rechner planmäßig aus (nach Praxisende, Wochenende, Feiertag), ist das kein Fehler mehr.
- Ein gescheitertes Herunterfahren steht als Hinweis beim KI-Rechner und färbt die Kachel nicht mehr rot. Es verschwindet, sobald es überholt ist, spätestens am nächsten Tag.
- Der betroffene Anbieter klappt auf und trägt die Marke „Fehler“. Nach dem Speichern geänderter Angaben ist das alte Ergebnis weg.

Module und Agent unverändert. Nur mit Tests geprüft (Browser: Chromium, KI-Server nachgestellt), nicht auf der VM.

## 0.22.0-beta.494

- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (neue und geänderte Dienste).
- **Vorher wissen:** Es bleiben nur noch die laufende und die vorige Programmversion. Ältere löscht der Installer; der Weg zurück geht danach nur noch eine Version weit. Die dafür nötige Kopie der Daten bleibt immer erhalten.
- Zusammen aktualisieren: Kasse 2.3.4-beta.167, Signatur 0.1.0-beta.118, Sono 0.1.0-beta.62, Fragebogen 0.1.0-beta.115, Dokumente 0.1.0-beta.86, Telefon 0.1.0-beta.219, Kalender 0.1.0-beta.9, Personal 0.1.0-beta.79, Homepage 0.1.0-beta.65.
  Schnittstelle für Module und Agent unverändert.

**Weniger schreiben**

- Praxisherz schreibt nur noch, wenn sich etwas ändert. Lebenszeichen der Arbeitsplätze und Karten und kurzlebige Zwischenstände liegen im Arbeitsspeicher. Ein neuer Dienst hält die Datenbanken offen, damit nicht nach jeder Anfrage alles umgeschrieben wird; er arbeitet mit den Rechten des jeweiligen Moduls, nie als root.
  Gemessen in einer Nachstellung mit vier PCs und zwei Modulen: 144 statt rund 1500 KB in der Minute.
- Systemprotokoll: keine Zeile mehr je Start und Ende eines Dienstes, höchstens 200 MB und 14 Tage. Fehler bleiben. Eigene Werte des Servers gelten weiter. Das doppelte Protokoll in /var/log (rsyslog) wird abgeschaltet, wenn dort nichts Eigenes eingestellt ist.
- Vor einem Update wird nicht noch einmal gesichert, wenn die letzte gelungene Sicherung höchstens sechs Stunden alt ist. Die Kopie der Daten für den Weg zurück entsteht immer.

**Neu**

- **Speicherplatz** (Einrichtung → Server → Zustand): zeigt, was Platz braucht und was wegkann. „Ausgewähltes aufräumen“ löscht nach einer Rückfrage; einmal in der Woche geschieht das von selbst. Patientendaten, Dokumente, Aufnahmen, Rechnungen, Sicherungen, Papierkörbe und Einstellungen bleiben immer, Unbekanntes wird nur genannt.
- **Ausführliches Protokoll** (Einrichtung → Sicherheit → Diagnose): für eine Stunde oder einen Tag, sonst aus. Am Server: `sudo praxisherz-admin protokoll an 1h`, `sudo praxisherz-admin speicherplatz`.
- Hilfe „Speicherplatz und Protokoll des Servers“; `docs/INSTALLATION.md`, „Die VM wächst“.

**Behoben**

- Zurück zur vorigen Version: Fehlt die passende Kopie der Daten, wird der Rücksprung abgelehnt, statt die alte Version mit neuen Daten zu starten. Nach einem gescheiterten Update bleibt die vorher laufende Version eines Moduls liegen.

**Für Entwickler:** Die Regeln stehen in `docs/SPARSAM-SCHREIBEN.md` und gelten für jede Änderung und jedes neue Modul; `tests/core/test_sparsam.py` prüft Dienste, Zeitgeber und jedes Modul im Leerlauf.

**Nicht geprüft:** auf der VM, unter Ubuntu 26.04, Freigeben von Speicher an den Datenträger (TRIM), Synology.

## 0.22.0-beta.493

- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (neuer Dienst für die Entfernung, Schlüsselspeicher für die T2med-Zugangsdaten, neue Verbindung für Kasse und Terminzettel).
- **Vorher ansehen:** Die Lehrpraxis löscht Abgelaufenes jetzt von selbst, der erste tägliche Lauf sofort und endgültig (`modules/personal/RELEASE.md`). Mit dem Modul Personal gelten Qualifikationen (NäPa, VERAH, Geriatrie, Palliativmedizin) nur noch aus der Personalakte.
- **Ab Werk aus:** Ziffernvorschläge, Entfernung, „Unterwegs“, Akuttermin im Telefonmenü, Ausfallmeldung des Telefons, Einspringen und das Lesen von Medikamenten und Impfungen aus der Akte.
- Zusammen aktualisieren: Kasse 2.3.4-beta.166, Signatur 0.1.0-beta.117, Sono 0.1.0-beta.61, Fragebogen 0.1.0-beta.114, Dokumente 0.1.0-beta.85, Telefon 0.1.0-beta.218, Kalender 0.1.0-beta.8, Personal 0.1.0-beta.78, Aufgaben 0.1.0-beta.58, Terminzettel 1.3.0-beta.56.
  Die Arbeitsplätze holen sich den Agent 2.30.0 von selbst. Schnittstelle für Module 20.

**Patientenleiste und Bedienung**

- **Schmale Patientenleiste:** eine Zeile mit Name, Geburtsdatum, Alter und Nummer, rechts kleine Symbole; in jedem Modul gleich hoch und an derselben Stelle. Die Farbe zeigt die Versicherung (Privat blau, HZV orange, Gesetzlich grün, dazu das Wort); ist sie offen, steht dort ein „?“.
  Offenes erscheint nur, wenn es etwas gibt. Der Stift führt in jedem Modul zu den Patientendaten im Verzeichnis und zurück. Am Handy zwei knappe Zeilen. Der Inhalt darunter rutscht beim Laden nicht mehr nach.
- **Hilfe nach Aufgaben:** kurze Anleitungen für alle Module, jede Aufgabe in wenigen Schritten. Das „?“ neben dem Titel einer Seite öffnet die passende Stelle. Die Suche versteht Alltagswörter („Drucker druckt nicht“).
- **Handy oder Tablet verbinden:** QR-Code unter Mein Konto und Einrichtung → Arbeitsplätze, Anleitung für iPhone, iPad und Android. iPhone und iPad laden das Zertifikat als Profil.
- **Pflichtfelder** tragen in Formularen einen roten Stern. Ohne Stern bleiben die Anmeldung und Formulare mit nur einem Feld.
- **Praxiskalender:** Jahr und Monat zeigen auch beantragte Abwesenheiten, Tage mit zu wenig Personal (nur mit eingestellter Mindestbesetzung) und den Bereitschaftsdienst.

**Hausbesuche**

- **Stammdaten:** Wohnform, Stockwerk, Tür, Klingel und Hinweis zum Weg, HZV-Vertrag, Pflegegrad, palliativ und letztes Assessment; am Heim Kooperationsvertrag und Wohnbereiche. Sortiert wird nach Haus, Stockwerk und Zimmer. Am Besuch steht, wer besucht hat und wann bestellt wurde.
- **Ziffern vorschlagen (ab Werk aus):** nach EBM, HZV Bayern und GOÄ, jede mit einem Satz warum. Liste „Ziffern der heutigen Tour“ zum Kopieren und Abhaken. Es ist nur ein Vorschlag, der Arzt entscheidet; Praxisherz trägt nichts in die Abrechnung ein.
  **Die Regeln sind nicht ärztlich gegengelesen** und gelten ab 01.01.2027; bis dahin steht das am Besuch.
- **Entfernung und Wegegeldzone (ab Werk aus):** Luftlinie und Zone unter der Anschrift, im Verzeichnis und am Besuch. An die Adresssuche Photon (komoot) gehen nur Straße, Hausnummer, PLZ und Ort: einmal für die Praxis und einmal je Patientenanschrift, erst wenn jemand sie öffnet. Bei einem Einfamilienhaus lässt das
  trotzdem auf eine Person schließen. Von Hand Eingetragenes geht vor. Datenschutz nicht rechtlich geprüft.
- **„Unterwegs“ (ab Werk aus):** Besuche von heute verschlüsselt aufs eigene Handy mitnehmen, ohne Netz eintragen, in der Praxis abgleichen. Nach 24 Stunden, fünf falschen Codes oder einer Sperre lassen sich die Besuche dort nicht mehr öffnen; Eingetragenes bleibt verschlüsselt, bis die Praxis es hat. Widerspricht sich etwas, gilt die Praxis.
  Ziffern, Diagnosen und Versicherung gehen nicht mit. **Vor der ersten Fahrt einmal im Flugmodus ausprobieren** (Hilfe „Hausbesuche ohne Netz am Handy“). Neues Recht, Vorgabe Admin und Arzt; geänderte Gruppen bekommen es von Hand.
- **Qualifikationen** kommen aus der Personalakte, sonst vom Benutzer. Ohne gemeldete Geriatrie erscheinen die Ziffern nicht, die sie verlangen.
- **Medikamente und Impfungen aus T2med (ab Werk aus):** jüngster Medikationsplan und die Impfungen aus der eigenen Praxis, wörtlich aus der Akte. Bis zur Freigabe durch T2med nur mit eingetragenen Testpatienten. Die Liste ist kein Impfstatus. Neues Recht „Akte“ (Vorgabe Admin und Arzt).

**Drucker, Telefon am PC und T2med**

- **Drucker je PC:** Bon-, Praxis- und Etikettendrucker je PC (Einrichtung → Arbeitsplätze), vorbelegt „wie für alle“. „Drucker an diesem PC“ unter Mein Konto gilt für heute, etwa bei Papierstau. Ein entfernter Drucker wird gemeldet, nie still ersetzt. Mit nur einem Drucker ändert sich nichts.
- **Agent 2.30.0:** Mikrofon, Lautsprecher und Klingeln fest wählen (noch einmal auf den Kopfhörer klicken). Wird das Headset abgezogen, sind Ton und Mikrofon aus, bis jemand „Über Lautsprecher weiter“ klickt. Das Fenster „Anruf“ zeigt, wer wartet, und kommt je PC auf Wunsch schon ab der Warteschlange.
- **Zugangsdaten für T2med** liegen verschlüsselt im Schlüsselspeicher des Servers; vorhandene Installationen stellen sich von selbst um. Ältere Sicherungen enthalten sie bis zu ihrem Ablauf in der bisherigen Form.
- **Nichts doppelt in T2med:** Bricht das Schreiben in die Akte ab, schreibt Praxisherz nichts von selbst noch einmal, sondern fragt „Steht der Eintrag in T2med?“.
- **Neue Kontaktdaten in T2med:** Bevor eine Nummer oder E-Mail-Adresse ersetzt wird, fragt Praxisherz bei Bedarf nach. Abschaltbar unter Einrichtung → T2med; bei einem Konflikt fragt es trotzdem.
- GDT: Module erfahren, ob der PC die Datei geschrieben hat (bisher wertet das nur Dokumente aus).

**Neues Modul und Tests**

- **Auswertung** 0.1.0-beta.1: Statistiken aus T2med (EBM, HZV, GOÄ) je Quartal einlesen und mit dem Vorjahr vergleichen, Zuschläge schätzen, die zehn Voraussetzungen der Vorhaltepauschale. Gespeichert werden nur Summen, keine Patientendaten. Installieren unter Einrichtung → Module.
- Tests laufen mehrere zugleich und werden gefunden statt aufgezählt.
- Alles nur mit Tests und in Chromium mit erfundenen Daten geprüft: nicht auf der VM, nicht mit echtem T2med, Drucker, Telefon oder Headset, nicht unter Windows oder am Mac und nicht auf einem echten Handy.

## 0.22.0-beta.492

- Kalender: „Arzt fällt aus“ mit Telefonliste, neuer Termin gleich in der Absage, Terminlink „Patient wählt selbst“, weitere Terminarten online, Telefontermin, mehrere Termine auf einmal (`modules/kalender/RELEASE.md`).
  Alles mit Außenwirkung ist ausgeschaltet, bis die Praxis es einschaltet. Zusammen aktualisieren: Kalender 0.1.0-beta.7, Homepage 0.1.0-beta.64 mit Plugin 0.19.0, Telefon 0.1.0-beta.217.
- Öffnungszeiten: Eine Schließung lässt sich über die Adresse mit Zeitraum, Art und Stunden vorbelegen (Knopf „Praxis geschlossen eintragen“ im Kalender).
- Suche: Arzt fällt aus, Telefonliste, Terminlinks, mehrere Termine, Telefontermin, Frage vor der Buchung.
- Nicht auf der VM geprüft.

## 0.22.0-beta.491

- Kalender: Terminerinnerung, Verschieben durch Patienten, neue Zeit nach einer Absage, andere Terminzeiten, Unterbesetzt, Höchstzahl, Personen und Geräte (`modules/kalender/RELEASE.md`). Alles mit Außenwirkung ist aus, bis die Praxis es einschaltet.
  Zusammen aktualisieren: Kalender 0.1.0-beta.6, Homepage 0.1.0-beta.63 mit Plugin 0.18.0, Personal 0.1.0-beta.77, Telefon 0.1.0-beta.216.
- Nachrichten-Ausgang: Eine wartende Nachricht lässt sich gezielt zurückholen (`nachrichtZurueck()`), ohne dass sie später doppelt kommt.
- Suche: Erinnerung, Verschieben, andere Terminzeiten, Höchstzahl, Unterbesetzt, Pausen.
- Alle Tests rechnen in deutscher Zeit und sind unabhängig von Uhrzeit, Wochentag und Jahreswechsel.
- Nicht auf der VM geprüft.

## 0.22.0-beta.490

- **Neuer Patientenkopf in allen Modulen** (Entwurf B, Wahl des Nutzers): Zeile mit Name und Notiz, darunter gleich große Kacheln mit Symbol, Fragen in einem Band darunter. Überall dieselbe Stelle und Breite, ohne Patient steht
  dort die Suche. Zusammen mit den Modulen aktualisieren: Kasse 2.3.4-beta.165, Signatur 0.1.0-beta.116, Sono 0.1.0-beta.60, Fragebogen 0.1.0-beta.113, Dokumente 0.1.0-beta.84, Telefon 0.1.0-beta.215, Kalender 0.1.0-beta.5.
- Am Handy ist der Kopf fast halb so hoch wie zuerst geplant: Offenes steht in einer wischbaren Zeile, das Dringendste zuerst; beim Laden rutscht nichts mehr nach.
- Behoben: Ein Doppelklick auf eine Antwort beantwortet nicht mehr die nächste Abfrage mit; bei schnellem Wechsel des Patienten erscheint nichts mehr auf der falschen Karte.
- Kalender: Zeit sperren, Luft lassen, Namen ausblenden, „Wir liegen zurück“, „Warum nicht online?“, Uhrzeit der Freigabe, Absage-Link für Termine des Teams (siehe `modules/kalender/RELEASE.md`).
- Nachrichten-Ausgang: SMS können eine Frist haben und gehen danach nicht mehr hinaus (`docs/MODUL-SCHNITTSTELLE.md`).
- Nur in Chromium mit erfundenen Daten geprüft, nicht mit T2med, nicht am echten Handy, nicht auf der VM.

## 0.22.0-beta.489

- **Akuttermine auf der Homepage buchen** (Kalender 0.1.0-beta.4, Homepage 0.1.0-beta.61 mit Plugin 0.16.0): Vorgabe aus, eingeschaltet unter Kalender → Einstellungen → Online buchen. Basis, Kalender und Homepage bitte zusammen aktualisieren.
- Die Suche der Seitenleiste findet die neuen Einstellungen, auch unter „Google“ und „Terminbuchung“.
- Neuer Austausch zwischen Kalender und Homepage (`docs/MODUL-SCHNITTSTELLE.md`, „Akuttermin online“).
- Nicht mit echter Homepage, echtem Versand, T2med und nicht auf der VM geprüft.

## 0.22.0-beta.488

- **Termin-SMS in ganzen Sätzen** (Kalender 0.1.0-beta.3, Telefon 0.1.0-beta.214): Wochentag und Monat ausgeschrieben, die Praxis steht am Ende.
- Schließt ein anderer Vorgang gerade die Datenbank der Basis, wartet die Prüfung der Schreibrechte jetzt länger, bevor sie einen Fehler meldet.
- Nicht mit echtem Versand und nicht auf der VM geprüft.

## 0.22.0-beta.487

- **Termin direkt am Telefon-Anliegen** (Telefon 0.1.0-beta.213, Kalender 0.1.0-beta.2): ein Klick auf eine der nächsten freien Zeiten vergibt, schickt die SMS und erledigt das Anliegen. Basis, Telefon und Kalender bitte zusammen aktualisieren.
- Kalender mit Wunschzeit („in 6 Wochen“), großer Ansicht für den Tresen und Terminzettel vom Bondrucker.
- Für Module: `Praxisherz.modul` nennt Pfad und CSRF-Marke eines anderen Moduls, wenn die angemeldete Person es öffnen darf (`docs/MODUL-SCHNITTSTELLE.md`).
- Behoben: Schloss sich die Datenbank der Basis im selben Augenblick, konnte eine Seite sehr selten mit „Die Datenbankdatei … ist für den Dienst nicht beschreibbar“ abbrechen.
- Nicht mit echtem Versand, Bondrucker, T2med und nicht auf der VM geprüft.

## 0.22.0-beta.486

- **Neues Modul Kalender 0.1.0-beta.1:** Akuttermine und weitere Terminarten, zunächst nur für das Team. Installieren unter Einrichtung → Module. Die Terminzeiten stehen auch unter Praxis → Öffnungszeiten → Zeiten (nur ansehen).
  Praxisherz und T2med kennen die Termine des anderen nicht: Die Zeiten bitte in T2med sperren.
- **Was Nachrichten nennen dürfen** (Praxis → Texte und Signatur): Name, Terminart und Grund der Erinnerung sind einzeln einschaltbar, Vorgabe aus. Einschalten kann nur ein Admin mit Bestätigung; wer und wann steht dort.
  Es gilt nur für Nummern und Adressen, die beim Patienten hinterlegt sind. Ohne Schalter beginnen SMS mit „Guten Tag“.
- **Verzeichnis:** Neue Handynummern gelten erst, wenn das Team „Nummer stimmt“ geklickt hat. Eine Liste zeigt die früher von selbst übernommenen Nummern; bitte einmal durchsehen.
- **Recall** nennt das Organ nur mit dem Schalter, sonst „Ultraschallkontrolle“.
- **Briefkasten 0.1.0-beta.30** auf dem Webspace aktualisieren, sonst bleiben Fragebögen dort unverschlüsselt und ohne Sperre.
- Dazu Fragebogen 0.1.0-beta.111, Telefon 0.1.0-beta.212, Homepage 0.1.0-beta.58, Dokumente 0.1.0-beta.83, Kasse 2.3.4-beta.164, Signatur 0.1.0-beta.115.
  Nicht mit echtem Versand, T2med, WordPress oder Webspace und nicht auf der VM geprüft. Nicht rechtlich geprüft.

## 0.22.0-beta.485

- **Zweiter USB-Stick für SMS:** Neben Sticks mit dem Modem Quectel EC25 geht jetzt der Huawei E3372-325 („Brovi E3372-325“), den es günstig bei vielen Händlern gibt.
  Welcher steckt, erkennt Praxisherz selbst; auf der Seite Einrichtung → Verbindungen → SMS bleibt es bei „USB-Stick am Server“.
- Der Server benutzt den Huawei-Stick nur für SMS: kein Internet über den Stick, und die mobile Datenverbindung wird am Stick ausgeschaltet.
- Verlangt der Huawei-Stick sein Passwort, lässt es sich auf derselben Seite eintragen. Ein abgelehntes Passwort wird nicht wiederholt, damit der Stick sich nicht sperrt.
- Höchstzahl, seven.io als Ersatz und Antworten als Anliegen gelten für beide Sticks gleich.
- Nur mit nachgebautem Stick geprüft, nicht mit einem echten Huawei-Stick, einer SIM-Karte oder durchgereicht an eine virtuelle Maschine.

## 0.22.0-beta.484

- **SMS über ein eigenes Gerät mit SIM-Karte:** unter Einrichtung → Verbindungen → SMS. Zwei Geräte gehen: ein altes Android-Handy im WLAN der Praxis (App „SMS Gateway for Android“, kostenlos) oder ein USB-Stick mit dem Modem Quectel EC25 am Server.
  seven.io kann als Ersatz einspringen, wenn das Gerät ausfällt. Die Anleitung steht auf der Seite.
- **Höchstzahl je Stunde und Tag** (Vorgabe 20 und 100). Was darüber hinausgeht, wartet bis zu vier Stunden oder geht über seven.io; Anmeldecodes warten nie.
- **Antworten von Patienten:** nicht abholen (Vorgabe), mit einem eigenen Text beantworten (höchstens einmal am Tag je Nummer, z. B. mit Verweis auf die Homepage) oder als Anliegen ins Telefon übernehmen.
- Fällt das Gerät länger als zehn Minuten aus oder ist der Akku fast leer, steht das rot unter Verbindungen und auf der Startseite.
- **Bitte den Tarif prüfen:** Viele SMS-Flats erlauben nur private, von Hand geschriebene SMS; der Anbieter kann die Karte sperren.
- Dazu Telefon 0.1.0-beta.211 und Personal 0.1.0-beta.76. Nur mit nachgebautem Handy und Modem geprüft, nicht mit einem echten Gerät, einer SIM-Karte oder auf der VM.

## 0.22.0-beta.483

- **Notfallruf an alle PCs (Agent 2.29.0):** „Notfall“ und „Leise“ stehen in der Seitenleiste und lösen nach 1 Sekunde Halten aus. An den anderen PCs erscheint ein großes Fenster mit Ton und Raum, bei „Leise“ ein kleines ohne Ton.
  Am rufenden PC steht, wer kommt und welche PCs nicht erreicht wurden. Einrichten unter Einrichtung → Arbeitsplätze → Notfallruf, Vorgabe aus. Ersetzt nicht den Notruf 112.
- **Notfallruf am Sichtschutz:** „Notfall“ und „Leise“ oben rechts, 1 Sekunde halten, ohne Karte und ohne Anmeldung. Wer kommt, „Fehlalarm“ und Rufe von anderen PCs erscheinen über dem Sichtschutz, ein leiser Ruf zeigt nur einen grünen Punkt.
  Der Sichtschutz bleibt dabei zu. Ist Windows selbst gesperrt (Win+L), ist nur der Ton zu hören, und von diesem PC lässt sich nicht rufen. Unter Windows wirken auch Strg+Alt+N (Notfall) und Strg+Alt+L (leise).
- Behoben: Unter Linux ließ sich der Sichtschutz über „Verkleinern“ an der Rückfrage „Herunterfahren“ wegklicken.
- **Liste „Für den nächsten Kontakt“:** An jeder Patientenkarte setzt „Auf die Liste“ einen Punkt, ein Klick öffnet die Liste. Sie steht auch in der Patientenübersicht und am Hausbesuch. Was zu lange wartet, meldet die Startseite nur als Zahl.
- **Geri-Assessment aus T2med:** neuer Aufruf `praxisherz://?aktion=fragebogen-geri&…` mit eigenem GDT-Gerät (PHFG), Knopf in der Übersicht des Patienten.
- **Praxisaushang:** „Anzahl der Ausdrucke“ einmal festlegen (Praxis → Öffnungszeiten → Einstellungen → Aushang), neuer Knopf „Drucken (n Stück)“ mit Rückfrage vor dem zweiten Druck.
- Die Texte „Rezept zum Abholen“ und „Überweisung zum Abholen“ sagen nicht mehr „ab morgen“; selbst geänderte Texte bleiben.
- **Hilfe:** Installationsanleitung Schritt für Schritt (`/hilfe/installation`) und Anleitung für den eigenen KI-Server (`/hilfe/ki-server`).
- **KI:** Die Kachel wird nach einer gelungenen Prüfung oder dem nächsten gelungenen Auftrag wieder grün. „Verbindung prüfen“ erkennt Server, die nur Aufnahmen umwandeln.
- Behoben: „Diesen PC erkennen“ erreichte den Server ohne Angaben.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (Dienst Recall, Ordner und nginx für den Notfallruf, Austausch zwischen Personal und QM).
- **Briefkasten 0.1.0-beta.29** auf dem Webspace aktualisieren (für die Kurzfragebögen).
- Dazu Fragebogen 0.1.0-beta.110, Telefon 0.1.0-beta.210, Dokumente 0.1.0-beta.82, Personal 0.1.0-beta.75, QM 0.1.0-beta.35, Aufgaben 0.1.0-beta.57.
  Nicht mit echtem T2med und nicht auf der VM geprüft; der Agent unter Linux und mit Wine, nicht auf echtem Windows oder Mac.

## 0.22.0-beta.482

- **Akte probelesen (Testpatient):** neue Karte unter Einrichtung → T2med, nur für Admins, ab T2med 26.11. Praxisherz liest die Akte eines Testpatienten einmal über die Anmeldung der Praxis und zeigt, ob Medikationsplan und Impfungen vorkommen.
  Das Ergebnis wird nur einmal gezeigt, spätestens nach 10 Minuten gelöscht und nirgends gespeichert. Module können die Akte nicht lesen. Für echte Patienten erst, wenn T2med das Lesen freigegeben hat (Anlage 2).
- **Nummer oder Adresse eines Heims:** Erinnerungen, SMS und E-Mails gehen nie von selbst an ein Pflegeheim oder an jemanden, dem der Patient die Auskunft entzogen hat. Von Hand steht vorher da, wem die Nummer gehört.
- Initialen ohne Titel, alle zwanzig Farben, deutsche Daten bei den Updates, Auswahlfelder bei Aushang und Karten ganz lesbar.
- Alle Bilder der Anleitung sind neu.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (neuer Dienst für „Akte probelesen“).
- Dazu Dokumente 0.1.0-beta.81, Fragebogen 0.1.0-beta.109, Kasse 2.3.4-beta.163, Telefon 0.1.0-beta.209, Aufgaben 0.1.0-beta.56, Personal 0.1.0-beta.74, Signatur 0.1.0-beta.114, Sono 0.1.0-beta.59, QM 0.1.0-beta.34, Homepage 0.1.0-beta.57, Terminzettel 1.3.0-beta.55. Nicht mit echtem T2med und nicht auf der VM geprüft.

## 0.22.0-beta.481

- **Hausbesuche:** neue Seite unter Praxis → Hausbesuche. Heute, diese Woche und später, zusammengefasst nach Heim und Ort, Dringendes zuerst. Ein Tipp auf „Erledigt“, Anrufen, Karte, Tag ändern;
  regelmäßige Besuche kommen von selbst wieder. Am Handy voll nutzbar, dazu ein Ausdruck für die Tasche.
- Vormerken mit einem Klick an der Patientenkarte in Telefon, Dokumenten und Patientenübersicht. Im Heim lassen sich fällige Erinnerungen der anderen Bewohner gleich dazunehmen.
- „Karte öffnen“ gibt nur Straße und Ort an den Kartendienst weiter, erst nach dem Tippen, nie den Namen.
- Neues Recht „Hausbesuche“ (Ärzte und MFA von Haus aus). **Haben Sie die Rechte Ihrer Gruppen selbst angepasst, vergeben Sie es bitte von Hand.** Erledigte Besuche werden nach 90 Tagen gelöscht, einstellbar.
- Ein Eintrag in die T2med-Akte entsteht beim Hausbesuch noch nicht.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (geänderter Dienst für Recall und Hausbesuche).
- Dazu Dokumente 0.1.0-beta.80, Aufgaben 0.1.0-beta.55, Kasse 2.3.4-beta.162, Telefon 0.1.0-beta.208. Nichts davon auf der VM geprüft.

## 0.22.0-beta.480

- **Auftrag oder Nachricht** an das Team oder eine Person, direkt auf der Startseite.
- **Patient von jeder Seite finden:** Strg+K und drei Buchstaben; Enter öffnet die Patientenübersicht. Nur mit dem Recht auf das Verzeichnis.
- **Anliegen notieren:** „Worum geht es?“ mit einem Tipp, danach steht es richtig einsortiert im Telefon.
- **Praxis geschlossen – wissen es alle?** Unter Praxis → Öffnungszeiten steht an jeder Schließung, ob Telefonansage, Homepage und Google sie schon kennen, mit „Anhören“ und „Beheben“.
- **Telefon ausgefallen** und **Warnzeichen im Fragebogen** stehen auf der Startseite ganz oben.
- „Rückgängig“ auch nach „Erledigt“ in Telefon und Dokumente.
- **Fehler behoben:** Die Startseite zeigte höchstens zwölf Hinweise je Modul; weitere fielen still weg.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (neue Verbindungen für Homepage und Dokumente, geänderte Dienste).
- Dazu Dokumente 0.1.0-beta.79, Fragebogen 0.1.0-beta.108, Homepage 0.1.0-beta.56, Kasse 2.3.4-beta.161, Personal 0.1.0-beta.73, Aufgaben 0.1.0-beta.54,
  Telefon 0.1.0-beta.207. Nichts davon auf der VM geprüft.

## 0.22.0-beta.479

- **Auskunftspersonen am Patienten:** Wer darf Auskunft bekommen? Name, Verhältnis, Telefon und Umfang, mit Unterschrift am Pad oder hochgeladenem PDF. Steht auf der Patientenkarte
  und beim Anruf dabei (Verzeichnis Fassung 12).
- **„In T2med übernehmen?“** Eine neue Handynummer oder E-Mail fragt die Patientenkarte einmal für alle Module; „Nein“ gilt dauerhaft für diesen Wert. **Bitte zuerst mit einem Testpatienten ausprobieren.**
- **Recall an der Patientenkarte:** Fälliges steht dort und ist mit einem Klick erledigt.
- **Ärztliche Vertretung an einer Stelle:** Einrichtung → Benutzer und Gruppen → Vertretung. Die bisherigen Einträge aus Dokumente und Telefon werden nicht übernommen, **bitte einmal neu eintragen.**
- **Praxis zu:** An Schließtagen und Tagen ohne Sprechzeit gibt es keine Aufgaben.
- **Andere Person hinter derselben Patientennummer:** Beim Einlesen aus T2med verschwinden Kontaktdaten, Einwilligungen, Notizen und Erinnerungen der früheren Person; die Vorschau nennt die Zahl.
  Heirat, Tippfehler oder ein berichtigtes Geburtsdatum löschen nichts.
- Nach einem Update stören sich gleichzeitig geöffnete Seiten beim Umstellen der Datenbanken nicht mehr.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (Dienst für den Recall, neue Ordner zwischen den Modulen).
- Dazu Dokumente 0.1.0-beta.78, Fragebogen 0.1.0-beta.107, Homepage 0.1.0-beta.55, Kasse 2.3.4-beta.160, Personal 0.1.0-beta.72, QM 0.1.0-beta.33, Signatur 0.1.0-beta.113,
  Sono 0.1.0-beta.58, Aufgaben 0.1.0-beta.53, Telefon 0.1.0-beta.206. Nichts davon auf der VM geprüft.

## 0.22.0-beta.478

- **Heimpatient:** Im Verzeichnis genügt ein Haken „Heimpatient“, dann wählen Sie Heim, Wohnbereich und Zimmer. Beides steht auf der Patientenkarte, das Heim zeigt seine
  Bewohner. Dazu ein Feld für die Anschrift, von Hand gepflegt (Verzeichnis Fassung 10). Das Einlesen aus T2med lässt alles stehen, außer hinter der Patientennummer steht jemand anderes.
- **T2med-Anmeldung mit der Karte (Agent 2.28.0):** Das Passwort wird nur noch getippt, wenn der Cursor nachweislich im Passwortfeld steht. Maus und Tastatur sind dabei wenige Sekunden
  gesperrt; sonst bricht der Agent ab und bittet, sich selbst anzumelden. Je Auflegen höchstens ein Versuch. **Nicht mit echtem Windows, T2med oder echter Karte geprüft, bitte zuerst an einem PC testen.**
  Holt der Agent T2med oder den Sichtschutz nach vorn, wählt Windows dabei kein Menü mehr an; das hatte unter Windows die erste Tastenkombination verschluckt.
- **Sperrbildschirm:** Pause, Ausstempeln, Abmelden und Herunterfahren sind große farbige Kacheln; ein Doppelklick bestätigt keine Rückfrage mehr. Nur mit Tests, Wine und Linux geprüft.
- **Einstellungen aller Module nach Thema** und direkte Links, wo etwas fehlt oder nicht eingerichtet ist. Alte Adressen führen weiter.
- **„Rückgängig“ nach dem Verschicken** steht jetzt zehn statt fünf Sekunden da (Praxis → Texte und Signatur). Eine von Ihnen gewählte Zeit bleibt; nur eine früher ungefragt mitgespeicherte 5 wird zu 10 (Datenbankfassung 10 der Basis).
- **Recall:** Kontrollen aus dem Sono kommen von selbst auf die Liste; je Anlass ein Vorlauf in Wochen und ein Text, der sagt, worum es geht (nie der Name).
- Lange Namen brechen am Handy mit Trennstrich um.
- **Nach dem Update einmal nötig:** `cd ~/praxisherz && git pull && sudo bash installer/install.sh` (Dienst für den Recall und Ordner für Sono).
- Dazu Dokumente 0.1.0-beta.77, Fragebogen 0.1.0-beta.106, Homepage 0.1.0-beta.54, Kasse 2.3.4-beta.159, Personal 0.1.0-beta.71, QM 0.1.0-beta.32, Signatur 0.1.0-beta.112, Sono 0.1.0-beta.57,
  Aufgaben 0.1.0-beta.52, Telefon 0.1.0-beta.205, Terminzettel 1.3.0-beta.54, Briefkasten 0.1.0-beta.28. Nichts davon auf der VM geprüft.

## 0.22.0-beta.477

- „Neu in Praxisherz“: Anmeldung zur Lehrpraxis auf Wunsch in Du-Form (Fragebogen 0.1.0-beta.104, Briefkasten 0.1.0-beta.26).

## 0.22.0-beta.476

- „Neu in Praxisherz“: Fragebögen mit einem Abschnitt je Seite (Fragebogen 0.1.0-beta.103, Briefkasten 0.1.0-beta.25).

## 0.22.0-beta.475

- **Seitenleiste aufgeräumt (Entwurf A):** Die Leiste zeigt nur noch Anwendungen und Praxis. „Einrichtung“ ist eine Zeile darunter; ein Klick zeigt an derselben Stelle nur deren Seiten,
  „← Alle Anwendungen“ führt zurück. Die Seite rechts bleibt dabei stehen, Eingetipptes geht nicht verloren. Auf Seiten der Einrichtung ist deren Liste gleich offen.
- „Benutzer und Gruppen“, „Drucker“ und „Neu starten“ stehen jetzt unter Einrichtung, dazu neu „Offene Punkte“. Die Zahlen für Updates und offene Punkte stehen auch an der Zeile „Einrichtung“.
- **Schmale Leiste:** Der Pfeil nach links oben in der Leiste lässt nur die Symbole stehen, der Pfeil nach rechts macht sie wieder breit. Der Browser merkt sich das. Der Name steht als Hinweis am Symbol, die Suche klappt beim Anklicken auf.
- Alle Hinweise und Anleitungen nennen die neuen Menüwege. Mit Tests und Chromium geprüft, nicht auf der VM.

## 0.22.0-beta.474

- „Neu in Praxisherz“: Abschnittsnamen beim Ausfüllen der Fragebögen (Fragebogen 0.1.0-beta.101, Briefkasten 0.1.0-beta.24).

## 0.22.0-beta.473

- „Neu in Praxisherz“: gegliederte Fragebögen (Fragebogen 0.1.0-beta.100).

## 0.22.0-beta.472

- Aufgaben 0.1.0-beta.50: Ablauf „EU-Abkommen (EHIC)“ und Abläufe „bei Bedarf“, auf Wunsch mit Patientennummer. Die Suche im Menü findet ihn unter EHIC, PEB, Ausland und SVA.

## 0.22.0-beta.471

- **Praxis → Verzeichnis sucht beim Tippen** (Wunsch des Nutzers 23.12.2026): Treffer und Filterzahlen erscheinen sofort, Namensteile in beliebiger
  Reihenfolge genügen („mus ma“). Ein rechts geöffneter Eintrag bleibt dabei stehen. Im Browser geprüft, nicht auf der VM.
- „Neu in Praxisherz“ und Menüsuche: Telefonbuch, Farbschema und Kennzeichen für Privatpatienten an den Snom-Telefonen (Telefon 0.1.0-beta.203).

## 0.22.0-beta.470

- **Patientenkopf aufgeräumt:** Einwilligungen stehen als kleine Symbole (E-Mail, SMS, Erinnerungen, PVS, Datenschutz, Rechnungsweg) mit ✓ ja, ? offen,
  ✕ nein. Ein Klick darauf zeigt wie bisher alles mit den nächsten Schritten. Groß vor dem Namen steht die Versicherung: P (blau), H = HZV
  (orange), G (grün) oder ?. Ändern geht in alle Richtungen, immer nur nach einer Rückfrage.
- **HZV als dritte Versicherung** im Verzeichnis mit eigenem Filter. HZV-Patienten gelten überall sonst als gesetzlich versichert. Einlesen als Liste (CSV)
  wie bei den Privatpatienten (Praxis → Verzeichnis → Liste einlesen): „Gesetzlich“ wird dabei „HZV“, „Privat“ bleibt stehen und wird genannt.
- **Verzeichnis: eine Karte „Wünsche und Einwilligungen“** statt zwei. Oben steht einmal, ob E-Mail erlaubt ist und was fehlt. SMS und Erinnerungen sind
  „Offen, Ja, Nein“. Gespeichert wird nur, was auf der Seite geändert wurde; eine Antwort des Patienten von eben geht nicht verloren.
- **„Allem mündlich zugestimmt“** setzt mit einem Klick alles Offene auf Ja (E-Mail, SMS, Erinnerungen, Rechnungen und Dokumente per E-Mail, Passwort per
  SMS). Ein „Nein“ und eine getroffene Wahl bleiben; die Abrechnung über die PVS gehört nie dazu. Bis zur Unterschrift kommt vor jedem Versand weiter eine
  Rückfrage. Wer Rechnungen oder Dokumente von Hand auf E-Mail stellt, vermerkt damit auch die mündliche Zustimmung.
- **Agent 2.27.0:** Symbole und Knöpfe im Fenster des Agenten und im Fenster „Anruf“ färben sich, wenn die Maus darauf steht (Windows, macOS, Linux). Nicht
  unter Windows oder am Mac geprüft.
- Schnittstelle der Karte: Feld `versicherung` statt `privat`, Schritte `versicherung` und `alles-muendlich`. Nicht auf der VM geprüft.

## 0.22.0-beta.469

- **Recall (Praxis → Recall):** Patienten an einen Termin erinnern, eine Karte je Anlass (Grippeimpfung, Gesundheitsuntersuchung, Sono-Kontrolle,
  Aortenscreening, Impfung auffrischen; änderbar). Vormerken über eine Liste aus T2med (CSV) mit Vorschau, über „+“ oder „Erinnern“ in der Patientenkarte.
- Verschickt wird nur nach Klick und nur mit Einwilligung „Erinnerungen“ – geprüft beim Einreihen und noch einmal unmittelbar vor dem Versand. Weg: E-Mail,
  sonst SMS, sonst „Bitte anrufen“. Der Text nennt nie den Anlass.
- **Langsamer Versand über eine Warteliste**, damit der E-Mail-Anbieter das Konto nicht sperrt: einstellbar unter Recall → Einstellungen (Vorgabe 20 in der
  Stunde, 200 am Tag). Rechnungen, Dokumente und Fragebögen gehen sofort und zählen beim Tag mit. Anhalten und Zurücknehmen jederzeit; nach drei Fehlschlägen
  hintereinander hält sie von selbst an. Nur an Praxistagen im eingestellten Zeitfenster.
- **Abbestellen mit einem Klick** in jeder Nachricht und über den Knopf „Abbestellen“ im Mailprogramm. Braucht Fragebogen 0.1.0-beta.97 und Briefkasten
  0.1.0-beta.22 auf dem Webspace; ohne ihn wird nichts verschickt.
- Eigenes Recht „Recall“ (MFA vorgewählt), eigene Datenbank nur für die Basis, in der Sicherung enthalten.
- Noch nicht dabei: automatischer Versand, zweite Erinnerung, Antwort über den Link, Zuordnung von Zustellfehlern, die erst nach dem Versand zurückkommen.
- Nicht mit echtem E-Mail- oder SMS-Versand, echter Liste aus T2med, echtem Webspace oder auf der VM geprüft. Texte und Einwilligung nicht rechtlich geprüft.

## 0.22.0-beta.468

- KI-Rechner (Einrichtung → Verbindungen → KI): Die Karte zeigt den wirklichen Zustand – „startet …“, „fährt herunter …“, „läuft“ oder „aus“ – und lädt sich dabei selbst neu. Die Meldung „Wird heruntergefahren.“ bleibt nicht mehr stehen: Danach steht dort „Ist ausgeschaltet.“ bzw. nach drei Minuten rot, dass es nicht geklappt hat. Genauso nach dem Einschalten („Läuft.“ oder nach fünf Minuten der Hinweis auf Wake-on-LAN).
- „Herunterfahren“ bei einem Rechner, der noch startet oder schon aus ist, meldet das verständlich statt „Connection timed out“.
- Nur mit Tests geprüft, nicht mit dem echten KI-Rechner.

## 0.22.0-beta.467

- **Privatpatienten als Liste markieren** (Praxis → Verzeichnis → Liste einlesen): CSV aus einer eigenen Patientensuche in T2med, nach einer Vorschau bekommen alle
  darin die Marke „Privat“. Sonst ändert sich nichts; ein anderes Geburtsdatum oder ein unbekannter Patient wird ausgelassen und genannt.
- Die Marke „Privat“ in der Patientenkarte lässt sich nicht mehr mit einem Klick entfernen: Sie ist dort nur Anzeige, geändert wird sie im Verzeichnis unter
  „Versicherung“. Setzen geht weiter in der Karte, mit Rückfrage.
- **„Daten prüfen“ fragt alles, was offen ist:** Ist die Versicherung unbekannt, fragt das Gerät danach und bei „Privat“ gleich nach Rechnungsweg und PVS.
  Was ein Gerät nicht fragen kann, steht nach dem Start am PC. Braucht Signatur 0.1.0-beta.109 bzw. Fragebogen 0.1.0-beta.96 mit Briefkasten 0.1.0-beta.21.
- „Mit Claude fragen“ unter Einrichtung → Sicherheit → Diagnose: öffnet claude.ai im Konto des Anwenders mit einer festen Frage ohne Angaben des Servers.
- Nicht mit einer echten Liste aus T2med, nicht am Pad, Tablet oder auf der VM geprüft.

## 0.22.0-beta.466

- Neue Symbole für Organe (Leber, Gallenblase, Gallenwege, Pankreas, Milz, Darm, Harnblase, Prostata, Uterus), genutzt von Sono 0.1.0-beta.55.

## 0.22.0-beta.465

- Zusammen mit Telefon 0.1.0-beta.202: Verschlüsselte Snom-Telefone vertrauen dem Zertifikat der Telefonanlage. An der Basis selbst ändert
  sich nur der Eintrag unter „Neu in Praxisherz“.

## 0.22.0-beta.464

- Agent 2.26.1: Telefonieren im Agent unter Windows (Meldung des Nutzers: Die Symbole Tischtelefon/Kopfhörer fehlten im Fenster). Vermutliche
  Ursache: Das Programm am Symbol prüfte den Dienst des Agents über dessen Prozess; eine angemeldete Person ohne Adminrechte darf den nicht
  abfragen. Jetzt fragt es den lokalen Kanal selbst.
- Klappt das Telefon an einem Rechner nicht, steht der Grund im Protokoll des Agents („Telefon an diesem Rechner: …“), je Grund einmal.
- Prüfung bei GitHub: Die Tests von Kanal, Telefon und T2med-Anmeldung des Agents laufen dort jetzt zusätzlich unter echtem Windows. Drei
  Tests, die je nach Uhrzeit oder Zufall scheiterten, sind behoben.
- Hier nur unter Wine und mit Tests geprüft, nicht an einem Praxis-PC.
- Verzeichnis: Fehlt der Bogen zur Einwilligung, nennt die Meldung die Stelle zum Einstellen (Fragebogen 0.1.0-beta.95, Dokumente 0.1.0-beta.75).

## 0.22.0-beta.463

- Telefon 0.1.0-beta.200 mitgeliefert: Einrichtung verschlüsselter Snom-Telefone berichtigt (siehe Release-Notizen des Telefons).

## 0.22.0-beta.462

- Agent 2.26.0: Ein Klick auf das rote Herz (Patient in T2med öffnen) holt T2med zusätzlich nach vorn – im Fenster am Symbol und im
  Fenster „Anruf“ (Wunsch des Nutzers). Vorher öffnete T2med die Akte hinter dem Browser. Windows: das Fenster mit dem Titel „T2med“ bzw.
  dem unter Sicherheit → Karten eingestellten Titel und Programm. Mac: das laufende Programm, dessen Name mit „T2med“ beginnt. Läuft T2med
  nicht, geschieht nichts.
- Linux: nicht gebaut. Unter Wayland (Vorgabe von Ubuntu) darf ein Programm kein fremdes Fenster nach vorn holen.
- Unter Windows und am Mac nur übersetzt bzw. auf Schreibfehler geprüft, nicht ausgeführt.

## 0.22.0-beta.461

- Firewall: Freigaben für Ports der Module gingen nach einem Update verloren oder zeigten auf einen anderen Port (Meldung: Die Freigabe für
  Sprache und Fax (RTP) des Telefons war aus, Gespräche blieben in beide Richtungen stumm). Ursache: Gemerkt war nur die laufende Nummer des
  Ports im Modul; das Telefon hat mit den Ports 5062 und 5063 zwei Einträge in der Mitte dazubekommen. Jetzt merkt sich die Firewall zu jeder
  Freigabe den Port selbst und findet ihn nach einem Update wieder. Gibt es den Port nicht mehr, entfällt die Freigabe; ein anderer Port wird
  nie geöffnet.
- Die Seite Einrichtung → Sicherheit zeigt bei aktiver Firewall die Haken der Modul-Ports so, wie sie wirklich gelten.
- Wer vor dieser Version aktualisiert hat: Unter Einrichtung → Sicherheit → Firewall die Haken der Modul-Ports einmal ansehen und neu
  speichern. Was dort schon verschoben war, kann die Basis nicht mehr zurückrechnen.
- Nur mit Tests und nachgebautem nftables geprüft, nicht auf der VM.

## 0.22.0-beta.460

- Agent 2.25.0 (Windows, Mac und Linux): Das Fenster „Anruf“ ist kleiner und zeigt runde Symbole statt beschrifteter Knöpfe (Wahl: Entwurf A).
  So breit wie das Fenster am Herz, unter Windows und Linux ohne Titelleiste. Grüner Hörer = annehmen, roter Hörer = ablehnen oder auflegen,
  Mikrofon = stumm, Pause = halten, Pfeile = verbinden, Punkte = Tasten; am Patienten rotes Herz = in T2med öffnen, grünes Herz = in Praxisherz
  öffnen. Was ein Symbol tut, steht da, sobald die Maus darauf zeigt. Geschlossen wird mit dem kleinen Kreuz oben rechts.
- Nur die seltenen Schritte der Rückfrage („Jetzt verbinden“, „Zurück zum Anrufer“), die Ziffern und „Alle anzeigen“ bleiben beschriftet.
- Unter Linux im Testbildschirm angesehen. Unter Windows und am Mac nur übersetzt bzw. auf Schreibfehler geprüft, nicht ausgeführt: Zeichen,
  Sprechblasen und Fensterrand dort bitte ansehen.

## 0.22.0-beta.459

- Liefert Dokumente 0.1.0-beta.74 mit: fertige Dokumente noch einmal per GDT an T2med schicken (mit Rückfrage).

## 0.22.0-beta.458

- Verbindungen → KI: „Verbindung prüfen“ meldete bei einem reinen Sprache-zu-Text-Dienst (z. B. Whisper) „Die KI hat nicht geantwortet (HTTP 422)“,
  obwohl der Dienst lief – die Prüfung stellte immer eine Text-Frage. Beantwortet ein Dienst mit eingetragenem „Modell für Aufnahmen“ die Text-Frage
  nicht, schickt die Prüfung jetzt eine halbe Sekunde Stille zum Umwandeln; klappt das, heißt es „… wandelt Aufnahmen in Text um“. Scheitert beides,
  bleibt die Meldung der Text-Frage.
- Nur mit nachgestelltem Dienst getestet, nicht mit einem echten Whisper-Server und nicht auf der VM.

## 0.22.0-beta.457

- Agent 2.24.0 (Windows, Mac und Linux): Der Rechner kann selbst das Telefon sein, ohne offenes Telefonfenster. Im Fenster am Symbol steht dafür neben dem Namen
  des Telefons ein Kopfhörer; ein Klick schaltet ein (keine Freigabe durch den Admin). Im Fenster „Anruf“: Annehmen, Ablehnen, Auflegen, Stumm,
  Halten, Verbinden (gleich oder nach Rückfrage) und Tasten, dazu wie bisher die Knöpfe für T2med und Praxisherz.
- Steht am Platz ein Tischtelefon, schalten Kopfhörer und Hörer um. Es klingelt nur das gewählte Gerät, gültig ab dem nächsten Anruf.
- Voraussetzung: Google Chrome, Microsoft Edge oder Chromium auf dem Rechner (läuft unsichtbar mit eigenem Profil) und ein Headset bzw. Mikrofon.
  Das Telefonfenster im Browser geht weiter. Unter Windows nur am Bildschirm des PCs, nicht über Remotedesktop.
- Neue Wege des Agents zum Telefon-Modul (`/agent/telefon`, `/agent/telefon/ws`), nur mit eigenem Zertifikat des Rechners. Ein Arbeitsplatz mit gerade
  laufendem Agent lässt sich nicht mehr von einem anderen Rechner übernehmen.
- Mit echter Telefonanlage (Asterisk) und Chromium unter Linux geprüft, Windows nur unter Wine ohne echten Browser, Mac nur nachgestellt; nicht an einem
  Rechner mit echtem Headset, nicht auf der VM.

## 0.22.0-beta.456

- „Benutzer wechseln“ führt nach der Anmeldung der nächsten Person auf deren Startseite, nicht mehr auf die Seite der vorigen Person (Meldung des Nutzers 23.12.2026:
  nach dem Wechsel kam „Seite nicht gefunden“ – die vorige Seite gab es für die neue Person oft nicht oder sie durfte sie nicht sehen). Gilt auch, wenn die
  Mitarbeiterkarte abgenommen wird. Ursache auf der VM nicht nachgestellt, nur Tests.

## 0.22.0-beta.455

- Neue Patientennummer: Der Patient steht gleich im Verzeichnis, wenn er von Hand mit Patientennummer eingegeben wird (alle Module mit Patientenkarte)
  oder ein Aufruf aus T2med kommt (FHIR und GDT). Vorhandene Einträge ändert das nicht (Ausnahme: nächster Punkt).
- GDT: Telefon, Handy und E-Mail aus dem Auftrag kommen mit ins Verzeichnis; bei bekannten Patienten nur in leere Felder (von Hand Geleertes bleibt leer).
- GDT-Gerätedateien: „Telefon übertragen“ und „E-Mail übertragen“ sind bei jedem Gerät an (vorher nicht bei Sono). Schon in T2med angelegte Geräte ändern sich
  dadurch nicht: dort die beiden Haken setzen oder die Datei neu importieren.
- Von Hand: Passt die Nummer nicht zum Verzeichnis, steht eine Warnung unter der Karte. Fehlt die Nummer an einem vorhandenen Eintrag, wird sie ergänzt.
- core_api 19 (`PraxisherzPatienten::neu`, `nur_neu`); Dokumente 0.1.0-beta.73, Sono 0.1.0-beta.54,
  Kasse 2.3.4-beta.157, Signatur 0.1.0-beta.108, Fragebogen 0.1.0-beta.94, Telefon 0.1.0-beta.197. Nicht mit echtem T2med geprüft.

## 0.22.0-beta.454

- Mitgeliefertes Modul Dokumente 0.1.0-beta.72: beim Vorlegen gleich in die Akte (Einstellung). An der Basis selbst ändert sich nichts.

## 0.22.0-beta.453

- Mitgeliefertes Modul Telefon 0.1.0-beta.196: Das Fenster „Anruf“ am PC erscheint jetzt wirklich. An der Basis selbst ändert sich nichts.

## 0.22.0-beta.452

- Agent 2.23.0: Fenster am Symbol schmaler und niedriger (264 statt 372 breit). Je Anrufer eine Zeile mit rotem Herz (T2med), grünem Herz (Praxisherz)
  und Hörer; „alles in Ordnung“ ist nur noch der grüne Punkt. Haben mehrere Patienten dieselbe Nummer, klappt „2 ▾“ sie auf, jeder mit eigenen Herzen.
- Agent: Schalter „Warteschlange“ für das Telefon dieses PCs (braucht Telefon 0.1.0-beta.195).
- Verzeichnis: Versicherung (nicht festgelegt, privat, gesetzlich) im Formular des Patienten einstellbar, mit Herkunft und Verlauf.
- Fenster unter Linux und mit Wine geprüft, nicht unter echtem Windows, nicht am Mac (nur Syntax), nicht auf der VM.

## 0.22.0-beta.451

- Mitgeliefertes Modul Telefon 0.1.0-beta.194: Bei freiem Telefon klingelt es sofort. An der Basis selbst ändert sich nichts.
- Browsertest „Seite verlassen“ der Kasse berichtigt (er beendete mit dem Tab den ganzen Browser).

## 0.22.0-beta.450

- Verzeichnis (Fassung 9): Geschlecht aus der T2med-Liste (Spalte „Geschlecht“), am Patienten wählbar. Von Hand Gewähltes bleibt, Leeres löscht
  nichts, ein Unterschied ist nie ein Konflikt. Die Liste danach einmal neu einlesen.
- Verzeichnis: eigene Einwilligung „Abrechnung über PVS“, nur bei Privatpatienten sichtbar. „Eingewilligt“ nur mit Unterschrift aus Fragebogen oder
  Signatur oder von Hand mit „Liegt unterschrieben vor“.
- Anrede in Nachrichten: „Guten Tag Frau/Herr …“ bei bekanntem Geschlecht, ab 18 Jahren und sicherer Zuordnung, sonst wie bisher.
- Patientenkarte: Die Datenschutz-Unterschrift aus dem Fragebogen zählt mit. Der Rechnungsversand gilt bei gesetzlich Versicherten nicht mehr als
  offen.
- „Daten prüfen“ fragt Privatpatienten nach der Einwilligung in die Abrechnung über die PVS, solange sie fehlt. Plan für Erinnerungen (Recall):
  docs/PLAN-RECALL.md.
- Nicht mit einer echten T2med-Liste und nicht auf der VM geprüft; Einwilligungen nicht rechtlich geprüft.

## 0.22.0-beta.449

- T2med: neuer Aufruf „Patientenübersicht“ (Aktion telefon-patient, GDT-Gerät PHTP): ein Klick in der Akte öffnet die Übersicht dieses Patienten.
  Zugeordnet wird nur über Patientennummer und Geburtsdatum; bei Widerspruch öffnet sich nichts. Neue Patienten lassen sich mit den Angaben aus
  T2med anlegen.
- Einrichtung → Arbeitsplätze → PCs: „Dieser Rechner ist das Telefon“ zur Auswahl. nginx reicht dafür den WebSocket des Telefons nur nach Anmeldung
  durch ([web] websocket in module.toml).
- Agent 2.22.0: Menüpunkt „Telefon öffnen“, Annehmen und Auflegen am Tischtelefon, Liste bei mehr als drei Patienten mit derselben Nummer. Nicht
  unter Windows und nicht am Mac ausgeführt.
- Nicht mit T2med und nicht auf der VM geprüft.

## 0.22.0-beta.448

- Fragebogen beta.91: Bewertung am Ende jedes Fragebogens. Basis sonst unverändert.

## 0.22.0-beta.447

- Patientenübersicht: Ein Klick auf einen Patienten (Verzeichnis, Patientenkarte, „In Praxisherz öffnen“ am PC) zeigt auf einer Seite, was noch
  offen ist, was zuletzt war (mit Filterblasen) und wer gerade anruft. Rechts lässt sich ein Notizzettel oder eine Aufgabe erfassen. Module liefern
  nur Art, Datum und Stand, nie Inhalte.
- „Daten prüfen“: Handynummer, E-Mail, Rechnungsweg und Einwilligungen lassen sich am Tablet, am Pad oder in der Karte bestätigen; Abstand
  einstellbar bis 5 Jahre oder nie (Vorgabe 12 Monate).
- Öffnungszeiten: Bei Urlaub und Schließung steht der Bereitschaftsdienst für Wochenenden und Feiertage von selbst dabei (Homepage, Aushang,
  Telefonansage, Google, Kalender). Neuer Haken „Jedes Jahr wiederholen“; in Bayern gelten Heiligabend und Silvester für den Dienst als Feiertag,
  sonst nur mit eigenem Eintrag. Rosenmontag und Brückentage zählen nicht als Feiertag.
- KI: Je Anbieter lässt sich ein Ersatz wählen, der einspringt, wenn der erste ausfällt. Aufträge warten bei einem Ausfall bis zu drei Tage, statt
  zu scheitern; das gilt auch bei abgelehntem Schlüssel.
- Agent 2.21.0: Im Fenster „Anruf“ öffnen Knöpfe den Patienten in T2med und in Praxisherz; dazu die letzten Anrufer (höchstens drei) und Rückrufe.
  Nicht unter Windows und nicht am Mac ausgeführt.
- Schneller: Einrichtungs-Überblick und Rechte werden je Seitenaufruf nur noch einmal gerechnet (Seiten der Basis mit großer Datenmenge meist unter
  25 statt rund 100 Millisekunden, auf dem Entwicklungsrechner gemessen).
- Nicht auf der VM, nicht mit T2med, echter Telefonanlage oder echtem KI-Ausfall geprüft.

## 0.22.0-beta.446

- Die Zeit für „Rückgängig“ nach dem Verschicken ist jetzt zentral einstellbar: Praxis → Texte und Signatur, 3 bis 30 Sekunden oder aus (Vorgabe 5
  Sekunden). Sie gilt für alle Module.
- Patientenkarte: Auch eine SMS aus der Karte lässt sich zurücknehmen, der Text steht dann wieder im Feld. Nicht mit echtem Versand und nicht auf
  der VM geprüft.

## 0.22.0-beta.445

- Hing ein Update auf „läuft“ und wird danach `install.sh` von Hand ausgeführt, gilt es jetzt als erledigt. Vorher hätte der nächste Neustart des
  Servers die neue Basis samt aller Änderungen seither zurückgenommen, und die Module wären alt geblieben.
- `install.sh` von Hand startet nicht, solange ein Update aus dem Webinterface läuft. Nicht auf einem echten Ubuntu 26.04 geprüft.

## 0.22.0-beta.444

- „Rückgängig“ nach dem Anfragen der Einwilligung: In der Patientenkarte und im Verzeichnis steht der Knopf fünf Sekunden da; erst danach geht der
  Fragebogen hinaus. Ein zu später Klick wird mit klarer Meldung abgelehnt.
- Module können SMS und E-Mails kurz zurückhalten und zurücknehmen ($warten, nachrichtZurueck). Nicht mit echtem Versand geprüft.

## 0.22.0-beta.443

- Dokumente 0.1.0-beta.67: „Patient stimmt“ gilt nach einem Klick für das ganze Dokument.
- Bereich und Telefon je PC lassen sich wieder speichern (Einrichtung → Arbeitsplätze). Bisher kam „gespeichert“, die Auswahl war danach leer.
- Derselbe Fehler behoben an drei weiteren Stellen: Umfang der Sicherung (gewählte Teile und Netzwerkordner), Absenderadresse je Modul (Verbindungen
  → E-Mail) und Notizen zu Vertretungsanfragen. Wer dort seit dem 20.12.2026 gespeichert hat, sollte die Auswahl einmal prüfen.

## 0.22.0-beta.442

- Update: Die Sicherheitsupdates von Ubuntu können ein laufendes Update, Modul-Updates oder eine Sicherung nicht mehr abbrechen. Wird ein Update
  trotzdem unterbrochen, geht die Basis gleich auf die vorherige Version zurück, statt stehen zu bleiben.
- Rückschrieb ohne Aufruf aus T2med wird seit beta.435 nur noch unter Einrichtung → T2med → Zugang je Modul geschaltet; frühere Schalter „ohne Akte“
  in den Modulen gelten nicht mehr. Bitte dort einmal prüfen, wo „ohne Aufruf“ gesetzt ist.
- Module werden nach einem Basis-Update erst nach bestandener Prüfung der neuen Basis aktualisiert; Rücksprung von Hand nur, wenn die installierten
  Module damit laufen; Module, die eine neuere Basis brauchen, blockieren nichts und sind gekennzeichnet; der Überblick eines Moduls geht wegen
  eines falschen Links nicht mehr verloren; nicht übernommene Postfächer bleiben unter Verbindungen und als Punkt in der Einrichtung gemeldet; Texte
  und Signatur bis zur Übernahme gesperrt mit Hinweis; Suche zeigt nur erlaubte Ziele; Verzeichnis mit gewähltem Patienten, Datumsfelder der
  Schließung und Speichern-Leiste der Texte behoben.

## 0.22.0-beta.441

- Neue Seite Praxis → Texte und Signatur mit allen fertigen Texten für SMS, E-Mail und Fax und einer Signatur für alle Module (Recht „texte“,
  einmalige Übernahme, Vorschau, Längenprüfung, Rückfrage bei Ungespeichertem). Patientenkarte in allen Modulen mit Anrufen, SMS, Einwilligungen und
  „Offen für diesen Patienten“; Zuordnung nie geraten, Rechnungsweg mit Rückgängig, Widerruf nimmt offene Anforderungen zurück. core_api 18.
- Nur mit Tests und in der Vorschau geprüft, nicht auf der VM, nicht mit echtem Telefon, Versand, T2med oder Pad.
- Suche nennt „Fax: Empfänger und Favoriten“ statt „Fax-Telefonbuch“; Schnittstellen- und Gestaltungsbeschreibung ergänzt; Bildschirmfotos und
  Bildunterschriften neu.

## 0.22.0-beta.440

- Regeln für den Druck an der Kasse in der Gestaltungsbeschreibung angepasst; Schriftprüfung gilt jetzt auch für die Kasse.
- Lange Patientennamen brechen auf schmalen Fenstern in der Patientenkarte um, statt abgeschnitten zu werden; runde Knöpfe sind am Handy überall
  gleich groß.
- Nur in der Vorschau (Chromium) geprüft, nicht auf der VM und nicht mit echten Geräten.
- Startseite: keine leere Trennlinie mehr unter der letzten Zeile, drei Spalten auch auf schmaleren Bildschirmen, in „Ihr Start“ ist nur der nächste
  Schritt grün.
- Einrichtung übersichtlicher: oben, was noch nötig ist, darunter Freiwilliges; Erledigtes und Ignoriertes ist zugeklappt. Nach dem Abhaken bleibt
  die Seite stehen. Startseite und Einrichtung nennen dieselbe Zahl offener Schritte.
- T2med: Datum der Freigabe in einer Zeile mit der Beschriftung, Dateinamen und Deep Links klein und grau, alle Reiter auch am Handy ohne Wischen
  sichtbar.
- Kleine Angleichungen an Übersichten, Einrichtungsassistent, Lizenz, Updates und Firewall; Skripte für die Bildschirmfotos an die neuen Seiten
  angepasst.
- Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht auf der VM und nicht auf echten Handys.

## 0.22.0-beta.439

- Alle Seiten haben ein ruhigeres, einheitliches Aussehen. In den Einstellungen aller Module hat jeder Bereich ein passendes Symbol; ein Punkt
  erscheint nur, wenn etwas zu tun ist. Zweitknöpfe sind weiß, je Formular ist die Hauptsache grün. Verbindungen: Speichern, Prüfen, Test und
  Entfernen stehen in einer Reihe. Sicherheit: Die Bereiche stehen als Liste links. Öffnungszeiten lassen sich am Handy und in schmalen Fenstern gut
  bedienen. „Firewall ausschalten“ fragt vorher nach.
- Nur mit Tests und in der Vorschau geprüft, nicht auf der VM. Kasse, Telefon, Signatur, Fragebogen und Sono folgen in der nächsten Etappe.

## 0.22.0-beta.438

- Suche findet den TIRADS-Rechner (Sono → Einstellungen). Enthält alle Änderungen aus 0.22.0-beta.437 (dort nicht veröffentlicht).

## 0.22.0-beta.437

- Unter Einrichtung → T2med → Zugang je Modul gibt es je Modul drei unabhängige Haken: GDT, FHIR mit Aufruf und Device Flow (nur mit Datum der
  Freigabe). Alle Kombinationen gehen; ein Satz je Modul sagt, was gilt, gelb, wenn ein Modul keinen Klick aus T2med bekommt. Die bisherige Wahl
  „GDT“ bleibt „nur GDT“. Für Module gibt es einen gemeinsamen Rückweg in die Akte (core_api 17): Aufruf aus T2med, sonst Device Flow, sonst GDT.
  Bei ungeklärtem Ausgang wird nie von selbst auf anderem Weg wiederholt. Passt der Patient in T2med nicht (nicht gefunden, nicht eindeutig, andere
  Nummer oder anderes Geburtsdatum), wird nichts abgelegt, auch nicht per GDT; nur die Antwort auf einen GDT-Auftrag von T2med selbst geht zurück.
  Lehnt T2med nur einen Teil ab, sucht nur dieser einen anderen Weg, und die Meldung nennt, was fehlt. GDT-Dateien ohne Auftrag gehen aus den
  Modulen nur an einen bekannten PC.
- Letzte Anrufer je PC abschaltbar (Einrichtung → Arbeitsplätze → PCs). ‚Akte öffnen‘ aus dem Fenster des Agenten. Zeigt eine Seite nach dem
  Knopfdruck den nächsten Vorgang, beginnt sie bei dessen Meldung. Suche findet ‚Rückfragen an Ärzte‘ und ‚Anliegen selbst aufschreiben‘.
- Agent 2.20.0: Fenster am Herz-Symbol mit Wählfeld und letzten Anrufern; der Zustand steht nur noch da, wenn etwas zu tun ist (Windows, Linux,
  macOS). Windows nur in Wine, Mac nur auf Syntax geprüft.
- Die E-Mail bei einer fehlgeschlagenen Sicherung geht jetzt von der Adresse aus, die unter Verbindungen für Systemmails gewählt ist.
- Nach dem Update einmal sudo bash installer/install.sh ausführen (neuer Austauschordner und geänderte Dienste).

## 0.22.0-beta.436

- KI-Aufträge gehen nicht mehr verloren, wenn der KI-Rechner aus ist oder ein KI-Dienst ausfällt. Sie warten bis zu drei Tage und werden der Reihe
  nach erledigt, sobald die KI wieder da ist (Telefon zuerst, sonst nach der eingestellten Reihenfolge). Solange etwas wartet, versucht Praxisherz
  den Rechner zu wecken, und fährt ihn abends erst herunter, wenn alles erledigt ist. Ein einzelner Auftrag, der immer wieder scheitert (z. B. eine
  zu große Aufnahme), hält die anderen nicht auf. Vergebliche Versuche wartender Aufträge zählen nicht zur Monatsgrenze, wenn der KI-Dienst sie gar
  nicht angenommen hat. Unter Einrichtung → Verbindungen → KI steht, wie viele Aufträge warten und warum. core_api 16.
- Hinweis: Nach dem Update einmal sudo bash installer/install.sh ausführen. Nur mit Tests geprüft, nicht mit echtem KI-Rechner und nicht auf der VM.
- Startseite als Morgenübersicht (PC drei Spalten, Handy eine Liste nach Wichtigkeit). Lange Spalten sind gekürzt, „Jetzt wichtig“ nie; fällt ein
  Modul aus, bleibt der Rest sichtbar, gesperrte Module gelten nicht als Störung. Der Server-Zustand steht unter Einrichtung → Server, auf der
  Startseite nur noch Störungen. Neu: Einrichtung → Übersichten (Löschfristen, KI, E-Mail-Empfänger) aus einer Auskunft der Module. Neu: Praxisdaten
  → Internet als einzige Quelle für Homepage, Impressum, Datenschutz und Terminbuchung (PraxisherzModul::internet()); vorhandene Einträge werden je
  Modul einmal übernommen. Vertretungspraxen aus dem Verzeichnis wählbar. Nicht auf der VM geprüft.

## 0.22.0-beta.435

- Suche in der Seitenleiste: Ziele im Telefon an die neue Gliederung der Einstellungen angepasst (Übersicht, Warteschlange, Fax-Leitung, Anrufe nach
  draußen, Signatur, Akteneintrag).
- Praxis → Verzeichnis (bisher „Patienten“): Menü, Seite, Suche, Recht und Hilfen umbenannt; Adresse /verwaltung/patienten unverändert, neu
  ?nr=<Patientennummer>.
- Gewählter Patient bleibt im Tab (Praxisherz.patient): Öffnen wählt ihn (data-ph-oeffnet), nach 4 Stunden ohne T2med-Zugang, höchstens 12 Stunden
  ab der ersten Wahl, geleert bei Abmelden und Benutzerwechsel. Ereignis ph-gewaehlt. Patientenkarte leer und gefüllt gleich hoch; am Handy verdeckt
  die Mülltonne den Namen nicht mehr.
- T2med je Modul in drei Stufen in einer Tabelle (am Handy je Modul ein Block): GDT, FHIR mit Aufruf, Device Flow ohne Aufruf (nur mit Datum der
  Freigabe). Geschaltet wird nur noch hier; für Module $k->ohneAufruf(), ohneAufrufBereit(), ohneAufrufMarke() und ohneAufrufZeile().
- Hinweise auf fehlende Einstellungen führen mit einem Link direkt zum Feld (Ziele.php, Praxisherz.verlinken), auch nach Anmeldung und Bestätigung.
  Karte „Installer ausführen“ unter Einrichtung → Server → Neustart. Meldungen in Alltagssprache.
- Handy: Praxiskalender passt in die Breite und steht zuerst, größere Felder und Knöpfe, Leisten rollen zum aktiven Knopf.
- Sicherheit: eigene Anmeldungen setzen die Bremse eines fremden Kontos nicht mehr zurück; Uhr stellen vor dem Code hebt keine Sperre auf und geht
  höchstens dreimal ohne passenden Code; HSTS auch bei festen Dateien.
- Schneller: Sitzung wird nur bei merklicher Verlängerung geschrieben, Suche im Verzeichnis über Indizes, feste Dateien mit Prüfsumme bleiben im
  Browser, nur noch ein Zeitgeber für die Abmeldewarnung.
- **Warnung vor voller Festplatte:** Wird der Platz auf dem Server knapp (unter 10 GB frei, oder unter 10 % und zugleich unter 100 GB), zeigt
  Praxisherz einen roten Punkt in der Einrichtung und schickt eine E-Mail (Empfänger der Sicherungsmeldungen, sonst Adresse der Monatsgrenzen).
  Neuer Zeitgeber praxisherz-platz; dafür einmal install.sh ausführen.
- **Netzwerkspeicher:** Fehler behoben: Dateien galten schon nach rund vier Stunden ohne Netzwerkspeicher als aufgegeben und kamen nie an. Jetzt
  versucht Praxisherz es ohne Frist weiter, früher Aufgegebenes wird einmal erneut übertragen. Einrichtung → Verbindungen → Netzwerkspeicher zeigt,
  was noch auf dem Server liegt und woran es zuletzt lag, mit „Jetzt versuchen“ bzw. „Erneut versuchen“ und „Löschen“.
- **Sicherung, Updates, Wiederherstellen:** Stimmige Kopien der Datenbanken aller Module; Platzprüfung, bevor etwas angehalten wird, auch bei der
  monatlichen Probe und beim Wiederherstellen nach einem Totalausfall; Wiederherstellen mit Rückweg bei Abbruch; bleiben danach alte Daten liegen,
  meldet die Seite Sicherung sie mit einem Knopf zum Löschen; liegen gebliebene Sperren werden gelöst, jeder Fehler wird gemeldet. Ein gescheitertes
  Modul-Update holt die Daten ohne zusätzlichen Platz zurück. Schnappschüsse der Modul-Updates werden nach 14 Tagen aufgeräumt. Mit nachgebautem
  restic getestet, nicht auf der VM.
- **Sicherheit und Tempo der Dienste:** Ein Modul kann den gemeinsamen Versand und den KI-Dienst nicht mehr aufhalten; Aufträge werden nie über
  untergeschobene Verweise gelesen oder geschrieben. Härtung der virtuellen Drucker und reinen Netzdienste, Zeitgrenze für hängende Anfragen,
  Vorrang für die Anmeldung bei Speichermangel, weniger Protokollzeilen, schnellere Starts. Anmeldebremse zählt verpackte IPv4-Adressen richtig.
  Nicht auf der VM geprüft.
- Ziehen und Ablegen als ein Bauteil (Praxisherz.ziehen: Griff, Maus, Finger, Alt + Pfeil, Rand-Rollen, Rückgängig), zuerst in der Seitenleiste.
  Daneben abgelegte Dateien verlassen die Seite nicht mehr, direkt auf Datei-Feldern geht das Ablegen wie gewohnt. Menüwege in Hinweisen und
  Meldungen sind für Berechtigte Links (Praxisherz.wege). Lange Listen filtern beim Tippen (data-filtert). Einstellungsbereiche überall als weiße
  Karte. Neues Symbol „ki“. Nur Tests und Chromium, nicht auf der VM.
- **Technik der Wege vereinheitlicht:** Hinweise mit „Einrichtung → …“ und „Praxis → …“ werden an einer Stelle aus der Tabelle `Ziele::ALLE` zu
  Links; `Praxisherz.wege` macht nur noch „Einstellungen → …“ innerhalb eines Moduls. **Nach dem Update einmal `sudo bash installer/install.sh`
  ausführen** (neuer Zeitgeber, geänderte Dienste und Rechte).

## 0.22.0-beta.434

- **Kein Sprung mehr nach oben** (Meldungen des Nutzers 21.12.2026): Nach jedem Absenden – Erfolg, Fehler oder zwischengeschaltete
  Passwortabfrage – steht derselbe Knopf wieder an derselben Stelle, die Meldung direkt darunter (`core.js`, `stelleHalten`; gilt für die Basis
  und alle Module im Rahmen). Ist der Eintrag weg (gelöscht), schwebt die Meldung kurz unten im Bild. Nach der Passwortabfrage sind auch die
  Eingaben noch da (nie Passwörter), und ein Satz sagt, welcher Knopf noch einmal zu drücken ist. `/bestaetigen` kehrt mit Reiter und Auswahl zurück.
- Abgelehnte Formulare der Basis führen zurück auf ihre Seite statt auf die Seite „Hinweis – Zur Startseite“ (`Web::herkunft`).
- Behoben: Bei mehreren gleichartigen Formularen auf einer Seite landeten gemerkte Eingaben nach einem Fehler im ersten statt im richtigen.
- **Hilfetexte nie abgeschnitten:** alle Hilfe-Knöpfe öffnen eine Sprechblase über allem, die am Rand ausweicht und bei langem Text in sich rollt.
- Tests `tests/browser/test_stelle.py`, `test_hilfe.py` (Chromium, PC und Handybreite); nicht auf der VM.

## 0.22.0-beta.433

- **E-Mail und KIM an einer Stelle** (Wunsch des Nutzers 21.12.2026): Einrichtung → Verbindungen → E-Mail zeigt jede Adresse einmal, mit den
  Schaltern „Senden“ und „Empfangen“, einer Anmeldung für beides, „Verbindung prüfen“ und dem Weg zu dem, was mit Eingegangenem geschieht. Neue
  Kachel „KIM“ (Clientmodul, Aufrufkontext, Senden, Zertifikat bestätigen). Gmail sendet weiter ohne Passwort; zum Empfangen braucht es ein App-Passwort.
  `core/lib/praxisherz/postfach.py` (Postfächer, höchstens 8), Aktionen `mail-adresse|mail-adresse-entfernen|mail-pruefen|kim|postfach-entfernen|
  postfach-pruefen|postfach-zertifikat` (statt `mail|mail-konto|mail-konto-entfernen`), Seite `core/php/MailSeite.php`. Neue Verbindung
  `postfaecher` für Module – **core_api 15**. Wird die erste Absenderadresse entfernt, rückt die nächste nach (vorher verschwanden alle).
- Die Postfächer aus dem Modul Dokumente übernimmt die Basis einmalig nach dessen Update, samt Passwort und bestätigtem Zertifikat.
- AVV-Zeile der E-Mail berücksichtigt auch Adressen, die nur empfangen.
- Nur Tests mit nachgebauten Servern und Vorschau; nicht auf der VM, nicht mit echtem Mailanbieter oder Clientmodul.

## 0.22.0-beta.432

- **Bereiche zentral, Bereich und Telefon je PC** (Wahl des Nutzers 21.12.2026: Vorschlag B „ein Plan, eine Ausnahme“, Seite Entwurf A, Telefon
  ebenfalls hier): Einrichtung → Arbeitsplätze hat die Reiter „Bereiche“ (`?ansicht=bereiche`: Liste mit Farbe, Name und PCs, „+“, Stift, Löschen
  mit Rückfrage; Löschen gesperrt, solange im Modul Aufgaben Aufgaben dazu gehören) und „PCs“ (Karte `#zuordnung`: je PC Bereich und Telefon).
  `core/php/Bereiche.php` (settings `bereiche.liste|pc|importiert|telefon_importiert`, Kennungen ab 1000, höchstens 30; `einsammeln` übernimmt
  einmal die bisherigen Arbeitsplätze aus Aufgaben und die Telefon-Zuordnung aus Telefon; `telefonMelden` → `telefon/pc-telefon.json`).
  Kopf `X-Praxisherz-Arbeitsplatz` mit `bereiche`, `bereich`, `telefon` (auch ohne erkannten PC) – **core_api 14**: `$k->bereiche()`,
  `$k->arbeitsplatz()['bereich'|'telefon']`. Format in `docs/MODUL-SCHNITTSTELLE.md`. Suche: „Bereiche“, „Telefon je PC“. Test `tests/php/bereiche.php`.
- Nicht auf der VM, nicht unter Windows geprüft.

## 0.22.0-beta.431

- **KI-Rechner: MAC-Adresse bleibt auch bei „Immer“** (Meldung des Nutzers 21.12.2026): Die MAC-Adresse zum Wecken wurde nur mit
  „Nur zu den Praxiszeiten“ gespeichert; nach dem Umschalten auf „Immer“ war sie weg, und „Einschalten“ meldete „Keine MAC-Adresse eingetragen“.
  Jetzt gilt sie bei eigenen Servern immer; geweckt wird von selbst weiter nur zu den Praxiszeiten, sonst nur über den Knopf. Nur Tests.

## 0.22.0-beta.430

- „Neu in Praxisherz“: Telefone verschlüsselt, Codecs je Leitung (Telefon 0.1.0-beta.180).

## 0.22.0-beta.429

- „Neu in Praxisherz“: zwei Geräte je Nebenstelle, Grund abgelehnter Anmeldungen, KIM löscht sofort (Telefon 0.1.0-beta.179, Dokumente 0.1.0-beta.59).

## 0.22.0-beta.428

- Suche: „Direktdurchwahl“ findet Telefon → Einstellungen → Rufnummern (Telefon 0.1.0-beta.178).

## 0.22.0-beta.427

- **Anrufen aus anderen Modulen ohne Umweg** (Wunsch des Nutzers 21.12.2026): `Praxisherz.anrufen(nummer, knopf)` in `core.js` holt die
  CSRF-Marke des Moduls Telefon (`GET <telefon>/anrufe/marke`) und lässt das Telefon des Arbeitsplatzes (sonst „Mein Telefon“) sofort wählen
  (`POST <telefon>/anrufe/waehlen`); ohne Telefon am Platz öffnet sich wie bisher die Seite des Telefons mit der Nummer. Genutzt von Dokumente
  (Telefon 0.1.0-beta.177, Dokumente 0.1.0-beta.58). Nicht im Browser und nicht auf der VM geprüft.

## 0.22.0-beta.426

- **Agent 2.19.0: Suchfeld zum Wählen am Symbol (nur Windows)** (Wunsch des Nutzers 21.12.2026): Rechtsklick auf das Symbol →
  „Namen oder Nummer suchen …“ öffnet ein kleines Fenster (`tel_suche_windows.go`): Namensteile (ab zwei Buchstaben) oder Ziffern (ab
  drei) suchen nach 300 ms über das Telefon-Modul im Patientenverzeichnis (`telSuche`, Aktion `suche`, Starter-Schlüssel), Treffer mit
  Nummer und Art in der Liste; Pfeiltasten blättern, Enter/Doppelklick/„Wählen“ lässt das Telefon des Arbeitsplatzes wählen, eine
  eingetippte Nummer wird direkt gewählt; Esc schließt. Die Nachrichtenschleife des Symbols reicht Tasten über `IsDialogMessageW` an das
  Fenster. Suchtext, Namen und Nummern nie ins Protokoll. `Verzeichnis::mitTelefonen` liefert zusätzlich `telefon_arten` (Art je Nummer,
  damit Faxnummern fester Einträge nicht in der Suche stehen). **Nur gebaut und mit Go-Tests geprüft, nie unter Windows ausgeführt;**
  Linux und macOS folgen.

## 0.22.0-beta.425

- **Praxiskalender, Wochenansicht: mehrere Vertretungen dunkler** (Wunsch des Nutzers 21.12.2026): Die Zeile „Wir vertreten: …“ im
  Tageskopf der Woche steht jetzt auf einem blauen Feld – hell bei einer Praxis, mittelblau bei zwei (`v2`), dunkelblau mit weißer
  Schrift ab drei (`v3`), wie im Jahr und im Monat. `core.css?v=115`. Nur Tests, nicht im Browser und nicht auf der VM.

## 0.22.0-beta.424

- **Praxiskalender: „Wir vertreten“ dunkler, je mehr Praxen** (Wunsch des Nutzers 21.12.2026): Vertreten wir an einem Tag zwei Praxen,
  ist der Tag im Jahreskalender und der Balken in der Monatsansicht mittelblau (Klasse `v2`), ab drei Praxen dunkelblau mit weißer
  Schrift (`v3`); eine Praxis bleibt hellblau. `ZeitenSeite::vStufe`, gezählt werden verschiedene Praxen je Tag. Geschlossene Tage und
  Feiertage behalten ihre Farbe. Legende „dunkler = mehrere Praxen“. `core.css?v=114`. Nur Tests, nicht im Browser und nicht auf der VM.

## 0.22.0-beta.423

- **Kopieren-Knöpfe (`data-copy`) mit Ersatzweg** (Meldung des Nutzers 21.12.2026: Webmenü-Passwort der Telefone ließ sich nicht
  übernehmen): Lehnt der Browser die Zwischenablage ab, kopiert `core.js` über ein verstecktes Feld (`.kopier-feld`); klappt beides
  nicht, zeigt der Knopf „Kopieren nicht möglich“ statt still nichts zu tun. `core.js?v=55`, `core.css?v=113`. Nicht in allen Browsern geprüft.

## 0.22.0-beta.422

- **Strg + Klick öffnet nicht mehr die Tastaturhilfe:** Zwei schnelle Klicks mit gedrückter Strg-Taste (z. B. mehrere E-Mails wählen) zählten
  als „zweimal Strg“. Ein Mausklick dazwischen hebt das jetzt auf. Im Browser (Chromium) geprüft.
- Sonst Versionsstand: Ergänzungen am E-Mail-Archiv in Dokumente (beta.55) und Telefon (beta.161), siehe deren Release-Notizen.

## 0.22.0-beta.421

- **Sicherung → Umfang: Netzwerkordner mit sichern** (Wunsch des Nutzers 20.12.2026: „alles klar auswählbar, damit nur eine
  Sicherung genügt“). Der Abschnitt zeigt jetzt übersichtlich, was in die Sicherung kommt: Basis und Module auf dem Server
  („immer dabei“), wählbare Teile der Module und neu die **Netzwerkordner** aus Einrichtung → Verbindungen (z. B. der Ordner mit
  exportierten Sonobildern, Befunden, Dokumenten). Mit Haken hängt die Sicherung den Ordner für ihre Dauer **nur lesend** ein
  (SMB über `mount -t cifs`, SFTP über `sshfs`) und nimmt ihn mit. Regeln: Ein Ordner kommt nie in eine Sicherung auf demselben
  Gerät (kein Gewinn), sondern in die erste Sicherung auf einem anderen Gerät und/oder in den Onlinespeicher; die Seite zeigt je
  Ordner, wohin er geht. Ablagen von restic im Ordner (die Sicherung selbst) bleiben immer draußen. Ist ein Ordner nicht
  erreichbar, läuft die Sicherung weiter und nennt ihn als Hinweis. Der Platzbedarf zeigt die Netzwerkordner als eigene Zeilen.
- **Zurückholen:** Knopf je gesichertem Netzwerkordner; die letzte Sicherung kommt in einen neuen Unterordner
  `aus-sicherung-JJJJ-MM-TT-hhmm` dieses Ordners, vorhandene Dateien bleiben unverändert. Die Komplett-Wiederherstellung nach
  Totalausfall lässt die Netzwerkordner aus (sie passen nicht auf den Server) – danach hier zurückholen.
- Für SFTP-Speicher installiert das Speichern einmalig `sshfs` aus den Paketquellen; neue Installationen haben es schon.
- Technik: `sicherung.py` (`Quellen`, `netzordner`, `netzordner_setzen`, `netzordner_zurueck`, `_restic_ordner`), Einstellung
  `netzordner`, Aktionen `umfang` (Feld `netzordner`) und `netz-zurueck`, Status `netzordner`, `Backup::netzordner`,
  `Web::umfangTeil`. Mit echtem Netzwerkspeicher noch nicht erprobt (Tests mit nachgebautem `mount`).

## 0.22.0-beta.420

- **Sicherung → Umfang** (Wunsch des Nutzers 20.12.2026): Neuer Abschnitt, der zeigt, welche Module gesichert werden, und wählbare Teile ein- oder
  ausschaltet. Module nennen in `module.toml` unter `[backup]` jetzt auch `exclude` (nie sichern: neu ladbar oder erzeugbar) und `[[backup.optional]]`
  (`id`, `label`, `paths`, `default`); abgewählte Teile zählen zu den Ausnahmen. Einstellung `umfang` der Sicherung (Aktion `umfang`,
  `sicherung.umfang_an`), Stand `umfang` für die Seite. **core_api 13** (Telefon nutzt es). Tests `test_sicherung…test_umfang_ausnahmen_und_waehlbare_teile`.

## 0.22.0-beta.419

- Suche der Seitenleiste kennt „E-Mails (Ordner und Archiv)“ und die Einstellungen dazu. Sonst nur Versionsstand: E-Mail-Archiv mit Ordnern in
  Dokumente (beta.54) und die Gegenseite im Telefon (beta.158), siehe deren Release-Notizen.

## 0.22.0-beta.418

- Nur Versionsstand: Antwortvorschläge und Antworttexte für E-Mails im Telefon (beta.157), siehe dessen Release-Notizen. Die Basis selbst ist unverändert.

## 0.22.0-beta.417

- Nur Versionsstand: Filterblasen in Telefon (beta.155) und Dokumente (beta.53), siehe deren Release-Notizen. Die Basis selbst ist unverändert.

## 0.22.0-beta.416

- **Virenschutz aus der Weboberfläche (Wunsch des Nutzers 20.12.2026):** Einrichtung → Sicherheit → neuer Reiter „Virenschutz“. Ein Knopf
  richtet ClamAV ein (Pakete `clamav-daemon` und `clamav-freshclam` aus den Paketquellen von Ubuntu, Virensignaturen laden, Dienste
  einschalten), ein zweiter entfernt es wieder. Die Seite zeigt den Stand (wird eingerichtet, eingerichtet, antwortet nicht, Fehler mit
  Grund) und das Alter der Signaturen. ClamAV ist frei und kostet nichts; es braucht etwa 1,5 GB Arbeitsspeicher und Internetzugang für
  die Signaturen. Genutzt wird es vom Modul Dokumente für Anhänge von E-Mails.
- Technik: `core/lib/praxisherz/virenschutz.py` (Auftrag über `verbindungen.py`, Aktion `virenschutz`; ausgeführt in einer
  vorübergehenden systemd-Einheit `praxisherz-virenschutz` über `systemd-run` – deshalb ist **kein** `install.sh` nötig), Stand in
  `/var/lib/praxisherz/verbindungen/virenschutz.json` und in der Statusansicht (`virenschutz`).
- **Nur mit nachgestellten Systembefehlen geprüft**, nie mit echtem `apt-get`/ClamAV und nicht auf der VM. Offen bleibt, ob der Abruf der
  Postfächer in Dokumente den Prüfdienst unter seiner Härtung erreicht (die Seite Dokumente → Einstellungen → E-Mail und KIM zeigt es).

## 0.22.0-beta.415

- **Wählen am Windows-PC über das Symbol des Agenten (Agent 2.18.0; Wunsch des Nutzers 20.12.2026):** Mit Telefon-Modul zeigt ein
  Rechtsklick auf das Herz-Symbol neben der Uhr ein Menü: „Aus der Zwischenablage wählen: <Nummer>“ und die Favoriten des Telefon-Moduls
  (Telefon ab beta.153, Einstellungen → Wählen am PC). **Strg + Alt + W** wählt die in einem beliebigen Programm markierte Nummer (der Agent
  schickt dem Programm dazu Strg + C; die Markierung liegt danach in der Zwischenablage; abschaltbar im Telefon-Modul). Einen eigenen
  Eintrag im Rechtsklick-Menü fremder Programme lässt Windows nicht zu. Gewählt wird am Telefon des Arbeitsplatzes; Rückmeldung als
  Sprechblase am Symbol. Text wird nur gewählt, wenn er allein eine Rufnummer ist (`nummerAusText`: Ziffern, übliche Trennzeichen, mindestens
  fünf Ziffern). Nummern stehen nie im Protokoll. Linksklick öffnet weiter das Statusfenster.
- **E-Mails der Module im selben Gesprächsfaden und mit Marke:** `PraxisherzModul::mailSenden(…, $anhang, $von, $kopf)` nimmt `antwort_auf`
  (Message-ID der Nachricht, auf die geantwortet wird → `In-Reply-To`, `References`) und `marke` (16 Hex-Zeichen → Message-ID
  `<ph.<marke>.<zufall>@<Domain des Absenders>>` und Kopf `X-Praxisherz-Marke`), damit ein Zustellfehler der richtigen Nachricht zugeordnet
  werden kann (Auftragsfelder `antwort_auf`, `marke` in `nachrichten.py`; `core_api` unverändert).
- **Nicht unter Windows ausgeführt** (nur für Windows gebaut; die Logik – Nummer aus Text, Favoriten abrufen, Wählen – ist getestet), nicht
  mit echtem Telefon, nicht mit echtem Mailserver (ob Gmail die eigene Message-ID übernimmt, ist offen – der Kopf `X-Praxisherz-Marke`
  ist der zweite Weg).

## 0.22.0-beta.414

- **Telefon-Links unter Linux und macOS von selbst der Standard (Agent 2.17.1; Wunsch des Nutzers 20.12.2026):** Unter Linux trägt der Agent
  Praxisherz als Vorgabe für `tel:`-Links aller Benutzer ein (`/etc/xdg/mimeapps.list`), solange dort kein anderes Programm dafür steht; die
  Deinstallation nimmt die Zeile wieder heraus. Am Mac macht das Symbol die Hilfs-App einmal je Benutzer zum Programm für `tel:`-Links
  (wer danach in FaceTime → Einstellungen etwas anderes wählt, behält das).
- Unter Linux ausprobiert (Vorgabe gesetzt, Klick auf einen `tel:`-Link startet das Starterprogramm mit der Nummer). **Am Mac nur auf
  Syntax geprüft, nie ausgeführt**; das Wählen selbst weiter nicht mit echtem Telefon.

## 0.22.0-beta.413

- Hinweis unter „Neu in Praxisherz“ auf den lernenden Spamfilter und die Virenprüfung der E-Mail-Anliegen (Dokumente beta.49, Telefon
  beta.152); Beschreibung des Austauschs in `docs/MODUL-SCHNITTSTELLE.md`. Am Code der Basis ändert sich nichts.

## 0.22.0-beta.412

- **Telefon-Links am PC (Agent 2.17.0; Wunsch des Nutzers 20.12.2026):** Mit installiertem Telefon-Modul meldet sich der Agent am PC für Links
  `tel:` an (Windows: als wählbares Programm „Praxisherz“ – Windows lässt sich den Standard nicht von einem Programm setzen, man wählt es beim
  ersten Klick einmal aus; Linux: Eintrag des Starters; macOS: Hilfs-App, Standard unter FaceTime → Einstellungen). Beim Klick schickt das
  Starterprogramm die Nummer mit der Kennung des PCs an das Telefon-Modul (`X-Praxisherz-Weg: tel`); die Basis lässt diesen Weg nur für das
  Telefon-Modul zu. Die Nummer steht in keinem Protokoll. Die Deinstallation entfernt die Anmeldung wieder.
- Nur Tests (Go, PHP) und Übersetzen für Windows/macOS; **nicht unter Windows oder am Mac ausgeführt**, nicht mit T2med, nicht auf der VM.

## 0.22.0-beta.411

- **Mehrere Absenderadressen für E-Mails** (Wunsch des Nutzers 20.12.2026): Unter Einrichtung → Verbindungen → E-Mail gibt es neben der ersten
  E-Mail-Verbindung bis zu fünf **weitere Absenderadressen**, jede mit eigenem SMTP-Zugang (anlegen, ändern, Anmeldung prüfen, entfernen).
  Sobald eine weitere Adresse eingerichtet ist, erscheint **„Welche Adresse verschickt was“**: eine Adresse für die Systemmails der Basis
  (Anmeldecodes, Passwort-Links, Warnungen) und je Modul mit Versand (z. B. Fragebogen) eine Adresse als Standard. Wird eine Adresse entfernt,
  geht ihr Versand wieder über die erste Verbindung. Module können je Nachricht eine Adresse wünschen (`PraxisherzModul::mailKonten()`,
  `mailSenden(…, $anhang, $von)`); sie sehen nur Kennung und Adresse, nie Zugangsdaten. Weitere Adressen gehen nur über SMTP, nicht über die
  Gmail-Anmeldung. Technik: `verbindungen.py` (`mail_weitere`, `mail_wahl`, Aktionen `mail-konto|mail-konto-entfernen|mail-wahl`),
  `nachrichten.py` (Auftragsfeld `von`).
- **Durchsicht Praxisdaten, Arbeitsplätze, Server, Benutzer und Gruppen** (Auftrag des Nutzers 20.12.2026 „auch die 9 Punkte“):
  Praxisdaten: Konto und Steuer in zwei Spalten, Erklärung hinter „?“. Arbeitsplätze: nur noch ein grüner Hauptknopf (ZIP-Pakete zweitrangig),
  lange Erklärung hinter „?“, „Schlüssel jetzt erneuern“ fragt nach. Server: „noch offen“ nur auf dem passenden Reiter, „Dienste neu starten“
  und „Server neu starten“ fragen nach, Erklärung zum Servernamen hinter „?“. Benutzer anlegen/bearbeiten: Reiter Benutzer | Gruppen bleiben,
  Formular in zwei Spalten; Rechte je Modul als Aufklappbereich mit Zähler („3 von 8“, offen, wo etwas einzeln geändert ist), der Modulname
  steht nicht mehr vor jedem Recht, „Speichern“ oben und unten.
- Nur Tests, nicht mit echtem Mailserver und nicht auf der VM geprüft.

## 0.22.0-beta.410

- **Patientenverzeichnis: Meldungen der Module mit `telefon`** (für Telefon 0.1.0-beta.148): Eine Meldung darf eine weitere Telefonnummer des
  Patienten nennen. Sie kommt zu seinen Nummern dazu (Vermerk im Verlauf), ersetzt nie eine vorhandene und wird nicht doppelt eingetragen.
  Hinweis: Liest man einen in T2med geänderten Patienten neu ein, gelten wieder die Nummern aus der Liste. Nur Tests.

## 0.22.0-beta.409

- **Patient über die E-Mail-Adresse finden** (für die E-Mail-Anliegen im Telefon, Auftrag des Nutzers 19./20.12.2026): `Verzeichnis::nachEmail()`
  liefert die Patienten mit dieser Adresse aus dem Patientenverzeichnis (nur lesen, nur ganze Adresse, höchstens 20). Die Suche der Seitenleiste
  kennt „E-Mail-Signatur“ und „E-Mails als Anliegen“. Vorschau und Bild `telefon-email` mit einer erfundenen E-Mail. Nur Tests und Vorschau.
## 0.22.0-beta.408

- **Einheitliche Bedienung über die Tastatur nach den Kürzeln von T2med** (Wünsche des Nutzers 20.12.2026) für die Basis und alle Module im Rahmen:
  `Strg+F` = Suche der Seite, `Strg+Leertaste` = Menü durchsuchen (wie `Strg+K`), `Strg+S` = Speichern (nur Knöpfe, auf denen „Speichern“ steht),
  `Strg+D` = Drucken (Drucker-Knopf), zweimal `Strg` oder `F1` = Übersicht der Kürzel (auch „Tastatur (F1)“ unten in der Seitenleiste), `Esc` = Feld verlassen
  oder schließen. Wo T2med `Strg+N`, `Strg+1…0` und `Strg+Bild↑/↓` benutzt, gilt hier **Alt** (der Browser gibt diese Strg-Tasten nicht her):
  `Alt+N` = Neu („+“), `Alt+1…0` = Knopf der Knopfleiste oben – die Ziffern erscheinen an den Knöpfen, solange Alt gedrückt ist –, `Alt+Bild↓/↑` =
  nächster/voriger Eintrag der Liste links.
- Zusätzlich einzelne Tasten, solange man nicht tippt: `/` Suche, `J`/`K` Liste, `N` Neu, `?` Übersicht – in der Übersicht je Browser abschaltbar, nie auf
  Seiten mit Scanner-Eingabe. Eigene Tasten eines Moduls gehen vor (Dokumente: E, L, Pfeile). Gewählte Listenzeilen haben einen sichtbaren Fokusrahmen.
  Regel in `docs/MODUL-GESTALTUNG.md`.
- Die Kürzel von T2med stammen aus dessen Online-Hilfe, soweit sie über die Suche lesbar war (die Seite selbst war aus der Sitzung nicht abrufbar); nicht
  übernommen sind Kürzel für Funktionen, die es hier nicht gibt (Karteikarte, Medikationsplan, Versichertenkarte). In der Kasse wirken die Tasten in der Liste
  links, nicht im eingebetteten Bezahlfeld. Im Browser getestet (`tests/browser/test_tasten.py`, Chromium) und in der Vorschau ausprobiert; nicht in
  Firefox, nicht am Mac, nicht auf der VM.

## 0.22.0-beta.407

- Neuigkeit, README und Arbeitsregeln zur aufgeräumten Knopfzeile in Dokumente (Dokumente 0.1.0-beta.46). Kein geänderter Code der Basis.

## 0.22.0-beta.406

- **Behoben: Es entstand keine Vorabversion mehr.** In der mitgelieferten Fremdbibliothek des Agents (Kartenleser am Mac) lag eine Datei
  `.gitignore`; der Release-Bau lehnt Dateien mit führendem Punkt ab, die Prüfung bei GitHub schlug deshalb seit Basis beta.398 fehl. Die Datei
  ist entfernt (für den Bau wird sie nicht gebraucht). Der Test dazu läuft nur mit eingechecktem Stand und fiel am Arbeitsrechner nicht auf.

## 0.22.0-beta.405

- **Feste Nummern mit Bereichen, Fax, E-Mail und KIM** (Wünsche des Nutzers 19.12.2026; Wahl: Entwurf C – jeder Bereich ein eigener kleiner
  Eintrag): Unter Praxis → Patienten → Feste Nummern hat ein Eintrag jetzt Name, **Kurzname** (für die Benennung von Dokumenten, z. B.
  „APH Kirchberg“), Gruppe, **Symbol** und die Felder Telefon, Fax, E-Mail und KIM-Adresse. Mit dem „+“ am Eintrag kommen **Bereiche** dazu
  (Wohnbereich, Station, Stockwerk), jeder mit eigenem Namen, Kurznamen (z. B. „WB Zwiesel“), Nummern, Adressen, Bemerkung und Symbol; für
  Stockwerke gibt es die Zeichen UG, EG, 1 bis 9. Die Bereiche stehen in der Liste eingerückt unter der Einrichtung. Neue Symbole:
  Pflegedienst, Sanitätshaus, Physiotherapie.
- Vorhandene feste Nummern werden von selbst umgestellt: die erste Telefon- und die erste Faxnummer gehören zur Einrichtung, weitere werden
  Bereiche mit der bisherigen Bezeichnung als Namen. Der Anrufername im Telefon findet weiter alle Nummern.
- **Das Fax-Telefonbuch des Moduls Dokumente zieht hierher um** (Dokumente ab beta.44): Module melden feste Einträge über den Meldeweg des
  Verzeichnisses (`fest`), die Basis legt nur an, was sie über die Fax- oder Telefonnummer noch nicht kennt.
- Nach einem Update stellt die Basis die Datei des Verzeichnisses beim nächsten Seitenaufruf von selbst um (vorher erst beim Öffnen von
  Praxis → Patienten; Module sahen bis dahin kein Verzeichnis).
- Die KIM-Adresse wird nur gespeichert; ein Versand per KIM ist noch nicht gebaut. Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.404

- **„Akte öffnen“ beim Anruf unter Linux und macOS (Agent 2.16.0; Wunsch des Nutzers 19.12.2026):** Klingelt das Telefon des Arbeitsplatzes und
  kennt Praxisherz die Nummer (ein bis drei Patienten), zeigen jetzt auch `symbol-linux.py` und `symbol-macos.js` rechts unten das Fenster „Anruf“ mit
  „Akte öffnen“ je Patient. Es nimmt der laufenden Arbeit nicht den Fokus und verschwindet, wenn der Anruf endet. Der Klick geht über den neuen Aufruf
  `--anruf-wahl <Kennung> <Nr>` an den Dienst, der wie unter Windows den GDT-Satz für T2med schreibt.
- **Geprüft:** unter Linux in einem nachgestellten Bildschirm (Fenster erscheint, Klick legt die Auswahl für den Dienst ab, Fenster schließt).
  **Nicht geprüft:** mit echtem Anruf, mit T2med, unter Wayland, am Mac (nur Syntax).
- **Nicht gebaut:** die Anmeldung in T2med mit der Karte unter Linux und macOS (Entscheidung des Nutzers steht aus, siehe `docs/KARTENANMELDUNG.md`).

## 0.22.0-beta.403

- **„Mit KI erstellen“ für Module** (Wunsch des Nutzers 19.12.2026, Wahl: Entwurf B): gemeinsamer Assistent in drei Schritten – beschreiben, prüfen (mit
  „Ändern lassen“), übernehmen. `Praxisherz.kiAssistent` in `core.js` (Knopf `[data-ki-entwurf]`), Klasse `PraxisherzKiEntwurf` in der Modulhilfe
  (**core_api 12**; `anfrage`, `route`, `json`). Hinaus geht nur die Beschreibung; externe Anbieter nur mit Haken bei jeder Anfrage; gespeichert wird erst
  beim Übernehmen, und die Module speichern ausgeschaltet. Den Anbieter wählt man im Assistenten aus den KI-Verbindungen der Basis (zuletzt gewählter je Browser gemerkt).
  Genutzt von Fragebogen 0.1.0-beta.81 (Bögen und Scores), Signatur 0.1.0-beta.100 und Homepage 0.1.0-beta.48. Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`.
- Nur mit Tests und im Browser mit nachgestellten Antworten geprüft, **nicht mit einem echten KI-Dienst** und nicht auf der VM.

## 0.22.0-beta.402

- **Aufbewahrung der Sicherungen erklärt, mit Zeitstrahl** (Wunsch des Nutzers 20.12.2026): Unter Verwaltung → Sicherung → Aufbewahrung je Feld (Tägliche,
  Wöchentliche, Monatliche, Jährliche) ein Fragezeichen mit Erklärung, ein Einleitungssatz und ein Zeitstrahl (SVG, heute rechts, logarithmisch zurück
  bis mindestens drei Jahre) mit einem farbigen Punkt je behaltener Sicherung; darunter „Zurückholen lässt sich: … – höchstens N Sicherungen bleiben.“
  `core.js` zeichnet beim Ändern neu. Behoben: Das Formular zeigte immer die Vorgaben (7/4/12/3) statt der gespeicherten Zahlen; `sicherung.set_status`
  schreibt jetzt `aufbewahren` in den Status (Speichern aktualisiert ihn), `Backup::status()['aufbewahren']`.
- **Platzbedarf der Sicherung** (Wunsch des Nutzers 20.12.2026): Neuer Abschnitt „Platzbedarf“: je Teil (Basis, Module) die Datenmenge der letzten
  Sicherung vor Kompression als Balken, größter zuerst (`sicherung.teile_groesse`, Status `platz.teile`); darunter „Alle vorhandenen Sicherungen“ je Ziel
  (NAS, Onlinespeicher): Anzahl, belegter Platz (`restic stats --mode raw-data`) und „einzeln zusammen“ (`--mode restore-size`), mit Erklärung.
  Gemessen nach jeder Sicherung; vorher steht „Steht nach der nächsten Sicherung hier.“

## 0.22.0-beta.401

- **Sichtschutz und Symbol für Linux und macOS (Agent 2.15.0; Wunsch des Nutzers 19.12.2026, keine Entwürfe gezeigt – Aussehen wie unter Windows):**
  Das Fenster zeichnet je System ein kleines Skript des Symbol-Programms (`--tray`); Inhalt und alles, was den Server braucht, kommen vom Agent-Programm
  über neue Aufrufe (`schutz_skript.go`: `--schutz`, `--schutz-anmelden` mit Anmeldename und Passwort über die Standardeingabe, `--schutz-stempel`,
  `--schutz-knopf`). Das Passwort liegt nie in einer Datei.
- **Linux:** `symbol-linux.py` (GTK 3 für Python) zeigt das Symbol in der Leiste (AppIndicator, sonst das ältere Statussymbol; Menü wie am Mac:
  Zustand, „Praxisherz öffnen“, „Drucker prüfen“, „Alte Drucker entfernen“, „Protokoll“) und den Sichtschutz über allen Bildschirmen (schwarz mit
  Uhrzeit oder Praxisfarbe; „Ohne Karte anmelden“, „Pause beginnen“, „Ausstempeln“, „Abmelden“, „Herunterfahren“ je nach Einstellung). Start bei jeder
  Anmeldung über `/etc/xdg/autostart/praxisherz-symbol.desktop`; nach einer Aktualisierung des Agents startet das Symbol-Programm sich neu. Auf dem
  GDT-Weg sieht das Symbol jetzt auch unter Linux nach Aufträgen von T2med.
- **macOS:** `symbol-macos.js` um den Sichtschutz erweitert (Fenster über allen Bildschirmen, dieselben Schaltflächen).
- Kartenseite: „der PC bleibt angemeldet“ statt „Windows bleibt angemeldet“.
- **Geprüft:** Sichtschutz unter Linux in einem nachgestellten Bildschirm (Xvfb): beide Aussehen, Anmeldefeld, Verschwinden nach dem Wegnehmen.
  **Nicht geprüft:** das Symbol in einer echten Leiste (GNOME braucht dafür die Erweiterung für AppIndicator, bei Ubuntu vorhanden), Wayland (dort kann ein
  Programm sich nicht selbst nach vorn zwingen), Stempeln/Anmelden/Abmelden gegen einen echten Server, und **alles am Mac** (nur Syntax geprüft).
  Wie unter Windows ist der Sichtschutz ein Schutz vor Blicken, kein Ersatz für die Bildschirmsperre.

## 0.22.0-beta.400

- **Gestaltungsregel „Drucken vor und nach einem Vorgang“** (Wunsch des Nutzers 19.12.2026; Kasse 2.3.4-beta.146, Signatur 0.1.0-beta.99): ein Drucker-Knopf `.dw` –
  Klick druckt sofort, sonst danach von selbst nach der Vorwahl in den Einstellungen, daneben „nicht drucken“; vorher gedruckt heißt danach nicht noch einmal, vor jedem
  zweiten Druck eine Rückfrage. Beschrieben in
  `docs/MODUL-GESTALTUNG.md`, Eintrag unter „Neu in Praxisherz“. Die Basis selbst ist sonst unverändert.

## 0.22.0-beta.399

- **Mitarbeiterkarte am Mac (Agent 2.14.0; Entscheidung des Nutzers 19.12.2026: Bibliothek purego einbinden):** `karte_darwin.go` spricht den
  Kartenleser über die Bibliothek von macOS an (PCSC.framework), geladen über purego 0.10.2 (The Ebitengine Authors, Apache-Lizenz 2.0), weil der
  Agent ohne C gebaut wird. Aufbau wie der Windows-Leser; je Aufruf wird ein Leser abgefragt (der Satz von macOS ist dicht gepackt). Damit sind
  An- und Abmelden mit der Karte und „Rechner sperren“ (`pmset displaysleepnow`) auch am Mac vorgesehen.
- purego liegt unverändert in `core/client/starter/vendor` (1,2 MB, `go.mod`/`go.sum`; gebaut wird damit ohne Netz, auch vom Installer auf dem
  Server). Hinweis und Urhebervermerk stehen im Anhang der `LICENSE` (alle fünf Kopien).
- **Nur gebaut, nicht ausgeführt:** Es gab keinen Mac. Ungeprüft sind der Kartenleser selbst, ob der Dienst (root, LaunchDaemon) den Kartendienst
  von macOS nutzen darf, und ob die übrigen Funktionen des Mac-Agents mit purego unverändert laufen (purego greift beim Start in die Laufzeit ein).

## 0.22.0-beta.398

- **Warnung bei niedrigem Guthaben** (Wunsch des Nutzers 19.12.2026): Unter Einrichtung → Verbindungen → Monatsgrenzen gibt es je Anbieter eine
  Schwelle in Euro (seven.io, Letterxpress; 0 = nie warnen). Praxisherz fragt das Guthaben einmal am Tag ab (morgens). Liegt es unter der
  Schwelle, steht es rot auf der Startseite, in der Kachel und bei der Verbindung, und es geht eine E-Mail an die Adresse für Warnungen –
  einmal, bis wieder aufgeladen ist. Ist der Anbieter nicht erreichbar, bleibt der letzte Wert stehen.
  Auf einem vorhandenen Server einmal `sudo bash installer/install.sh` ausführen (neuer Zeitgeber `praxisherz-guthaben.timer`); ohne ihn wird
  nur gewarnt, wenn jemand das Guthaben von Hand abfragt. Nur mit nachgestellten Anbietern getestet, nicht mit echtem seven.io oder
  Letterxpress, nicht auf der VM.

## 0.22.0-beta.397

- **Praxisherz-Agent für Linux (Agent 2.13.0; Wunsch des Nutzers 19.12.2026):** Bisher richtete das Linux-Paket nur den Starter für einen Benutzer ein.
  Jetzt läuft der Agent wie unter Windows und macOS als Hintergrunddienst (`praxisherz-agent.service`, root; Programm `/opt/praxisherz-agent`,
  Daten `/var/lib/praxisherz-agent`): eigener Zugang je PC, Selbstaktualisierung, Aufruf `praxisherz://` für alle Benutzer
  (`/usr/share/applications`), Zertifizierungsstelle im Speicher des Systems und als Richtlinie für Chrome, Chromium und Firefox, virtuelle Drucker
  über CUPS, „Akte öffnen“ über GDT (`/var/lib/praxisherz-agent/GDT`). `install-linux.sh` ist dafür neu geschrieben (braucht `sudo` und systemd,
  entfernt die frühere Einrichtung je Benutzer), neu `deinstallieren-linux.sh`.
- **Mitarbeiterkarte unter Linux:** `karte_linux.go` spricht den Kartendienst `pcscd` über dessen Socket (Protokoll 4:4 von pcsc-lite, ohne
  C-Bibliothek). Damit gehen An- und Abmelden mit der Karte und „Rechner sperren“ (`loginctl lock-sessions`) auch an Linux-PCs. Den Sichtschutz,
  das Symbol in der Taskleiste, das Fenster „Akte öffnen“ beim Anruf und die Anmeldung in T2med gibt es dort nicht.
- Der Drucker-Teil für CUPS steht jetzt gemeinsam für macOS und Linux in `cups_system.go` (macOS: nur verschoben).
- **Geprüft:** Kartenleser gegen einen echten `pcscd` 2.0 mit nachgestelltem Leser und nachgestellter Karte (Leser auflisten, verbinden, Befehle senden);
  Einrichten und Entfernen im Probelauf mit nachgestelltem `sudo`/`systemctl`. **Nicht geprüft:** echter Leser und echte Karte, ein Linux-PC mit systemd
  und Bildschirm, pcsc-lite 2.3 (Ubuntu 26.04), die Richtlinie `CACertificates` in Chrome, macOS. **macOS hat weiter keinen Kartenleser.**

## 0.22.0-beta.396

- **Servername auch im Linux-Paket (Wunsch des Nutzers 19.12.2026):** `install-linux.sh` prüft wie die Pakete für Windows und Mac, ob der PC den
  Servernamen kennt (`getent hosts`). Wenn nicht, trägt es ihn mit einer Adresse, unter der der Server auf Port 443 antwortet, in `/etc/hosts` ein
  (Marke „# Praxisherz“, braucht einmal das Passwort für `sudo`); ein eigener Eintrag mit toter Adresse wird ersetzt. Antwortet keine Adresse,
  gibt es einen Hinweis, die übrige Einrichtung läuft weiter. Das Mac-Paket ersetzt jetzt ebenfalls einen eigenen Eintrag mit toter Adresse. In einem Probelauf mit nachgestelltem Server geprüft, **nicht an einem Praxis-PC**.

## 0.22.0-beta.395

- **Einführung nach der Neuinstallation (Wunsch des Nutzers 19.12.2026; Wahl: Entwurf C mit der Tour aus A):** Die Startseite beginnt mit der Liste
  „Ihr Start mit Praxisherz“ (`Web::ersteSchritte`, ersetzt die Karten „Neu hier?“ und „Erste Schritte“). Admins sehen dort die nötigen
  Einrichtungen (`startPunkteAdmin`: Praxisname, Module, erster Praxis-PC, T2med – nur mit Modulen, die aus T2med starten –, Datensicherung; Konten
  als „empfohlen“), jede offene Zeile mit „Wozu?“ (Wozu, Sie brauchen, So geht es) und „Einrichten“; darunter für alle die eigenen Schritte
  (Name, E-Mail-Adresse, Arbeitsplatz). Erledigt wird nach dem tatsächlichen Zustand, „Ausblenden“ bleibt je Person.
- **Einführungstour:** Beim ersten Öffnen der Startseite bietet eine Sprechblase die Tour an (`tourSchritte`, `tourDaten`, `core.js`): Anwendungen,
  Praxis, Einrichtung (nur Admins), Suche, Mein Konto, Benutzer wechseln, „Ihr Start“ – der jeweilige Teil ist markiert. Tasten ←/→/Esc.
  Jedes Ende merkt `tour.gesehen.<uid>` (`POST /tour/gesehen`); erneut über „Kurze Tour“ in der Liste, die Suche („Tour“) oder `/?tour=1`.
  Am Handy entfallen die Schritte der Seitenleiste.
- **Servername am PC (Meldung des Nutzers 19.12.2026: ohne bekannten Namen scheiterte die Einrichtung des Agents):** Das Paket enthält jetzt die
  Adresse, über die es geladen wurde (`hosts_ip` in `client.json`). `install-windows.ps1` (`ServernameSichern`) und `install-macos.command` prüfen
  vor der Anmeldung des Agents, ob der PC den Servernamen kennt; wenn nicht, tragen sie ihn mit einer Adresse, unter der der Server auf Port 443
  antwortet, in die hosts-Datei ein (Zeile mit der Marke „# Praxisherz“; ein eigener Eintrag mit toter Adresse wird ersetzt). Antwortet keine
  Adresse, bricht die Einrichtung mit einer klaren Meldung ab. Das Entfernen nimmt die Zeile wieder heraus. Seite Arbeitsplätze und Assistent
  erklären den Weg (am neuen PC über die IP-Adresse öffnen, Paket dort laden). Linux-Paket unverändert.
- Tests `tests/php/startseite.php`, `module.php`, `starter.php`, `routen_rollen.php`, `tests/core/test_windows_skripte.py`; Liste und Tour in Chromium
  (PC und 390 px) angesehen. **Nicht unter Windows oder auf einem Mac ausgeführt, nicht auf der VM.**

## 0.22.0-beta.394

- **Behoben: SMTP-Server ließ sich auf der Seite nicht speichern.** Im Formular unter Einrichtung → Verbindungen → E-Mail-Versand fehlte seit dem
  23.11.2026 ein Zeichen; „Speichern“ hing an keinem Formular, und ein Stück Code stand als Text auf der Seite. Gmail war nicht betroffen.
- **Durchsicht Verbindungen, Dienste, Updates, Sicherheit** (Auftrag des Nutzers 19.12.2026 „alle neun bauen“):
  - Verbindungen: Einleitung hinter „?“, SMTP, Netzwerkspeicher und KI-Anbieter in zwei Spalten, lange Erklärungen hinter „?“; „Ziel hinzufügen
    oder ändern“ beim Netzwerkspeicher ist zugeklappt, sobald es ein Ziel gibt.
  - Dienste: Erklärung hinter „?“ über der Liste.
  - Updates: Rückfrage vor „Zurück auf diese Version“.
  - Sicherheit: Firewall nennt den Modulnamen bei den Ports nur noch einmal und wiederholt „Zustand: aus“ nicht; Zugang, Karten und Passwörter
    mit Erklärungen hinter „?“, Karten und Passwörter in zwei Spalten; der Kasten „Auf dieser Seite noch offen“ steht nur noch auf dem Reiter,
    zu dem der Punkt gehört.
  - Nur Tests und Vorschau, nicht auf der VM; nicht mit echtem Mailserver.

## 0.22.0-beta.393

- **Eingaben bleiben nach einer Fehlermeldung stehen** (Meldung des Nutzers 19.12.2026: viele Masken der Einstellungen waren nach einer Fehlermeldung
  leer, z. B. unter Einrichtung → Verbindungen). Gemeinsame Lösung für die Basis und alle Module im Rahmen: `core.js` (`eingabenBehalten`) merkt beim
  Absenden die Eingaben des Formulars im Tab und trägt sie nach dem Laden wieder ein, wenn die Seite eine Fehlermeldung und keine Erfolgsmeldung zeigt.
  Passwörter, Schlüssel, Codes, versteckte Felder und Dateien werden nie gemerkt und müssen neu eingegeben werden; die Anmeldeseiten sind ausgenommen.
  Felder, die beim Ändern von selbst absenden, lösen dabei nichts aus. Im echten Browser geprüft (`tests/browser/test_eingaben.py`, Chromium), nicht jede
  Maske einzeln und nicht auf der VM.

## 0.22.0-beta.392

- **Durchsicht Drucker, Sicherung, Module, T2med** (Auftrag des Nutzers 19.12.2026 „alle neun bauen“):
  - Drucker: „Drucker hinzufügen“ über das runde „+“ (Suchen und Eintragen von Hand stehen nicht mehr dauernd aufgeklappt; nach einer Suche
    öffnet sich der Bereich von selbst), Zuordnung in zwei Spalten, Rückfrage vor „Abbrechen“ und „Alle Aufträge … abbrechen“.
  - Sicherung: „Jetzt sichern“ ist Hauptknopf der Zustandskarte (stand in der Reiterzeile), das Schlüsselblatt steht nur noch an einer Stelle
    (Bereich „Schlüsselblatt“, aufgeklappt, solange es nicht gedruckt ist), Rückfrage vor „Wiederherstellen“.
  - Module: kein einzelner Strich mehr bei Modulen ohne Dienste, Erklärung hinter „?“. „Modul entfernen“ bleibt beim Eintippen des Namens.
  - T2med: Reiter heißt „Drittanbieter“, FHIR-Verbindung in zwei Spalten mit den langen Erklärungen hinter „?“, „Zugang je Modul“ zeigt das
    Datum der Freigabe erst mit gesetztem Haken „Ohne Aufruf“, „Was geht womit?“ und „GDT-Gerät in T2med anlegen“ sind zugeklappt.
  - Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.391

- **Praxiskalender: Dienste in der Woche** (Wahl des Nutzers 19.12.2026: Balken je Person mit Warnung im Tageskopf): Mit dem Modul Personal
  (ab beta.62) zeigt die Wochenansicht unter Praxis → Öffnungszeiten die veröffentlichten Dienste aus dem Dienstplan – je Person ein Balken in
  ihrer Farbe, beim Überfahren mit Zeit und Arbeitsplatz. Sind während der Sprechzeit weniger Personen im Dienst, als die Mindestbesetzung
  verlangt (Personal → Einstellungen → Urlaub), steht das rot im Kopf des Tages, z. B. „15:00–18:00 nur 1 MFA“. Über den Chip „Dienste“
  ausblendbar. Entwürfe des Dienstplans erscheinen nicht. Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.390

- **Praxiskalender, dritte Stufe: Monat und Woche** (Wahl des Nutzers 19.12.2026: Monat als Zeitstrahl, Woche als Zeitraster): Über dem Kalender
  unter Praxis → Öffnungszeiten steht ein Umschalter Jahr | Monat | Woche. Der **Monat** zeigt je Zeile, was gilt: Praxis geschlossen, wir
  vertreten, darunter jede Person des Teams (mit dem Modul Personal ab beta.61) und die Lehrpraxis – so sieht man, wer wann fehlt. Die **Woche**
  zeigt die Tage nebeneinander mit Uhrzeiten; die Sprechzeiten sind hell, im Kopf jedes Tages stehen Schließung, Vertretung und wer fehlt. In
  beiden Ansichten lassen sich Tage oben anklicken oder überstreichen, um etwas einzutragen. In das Wochenraster kommen später die
  Patiententermine. Noch nicht: Tagesansicht, Dienste aus dem Dienstplan. Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.389

- **Praxiskalender, zweite Stufe: Ebenen „Team“ und „Lehrpraxis“** (Auftrag des Nutzers 19.12.2026): Mit dem Modul Personal (ab beta.60) zeigt der
  Jahreskalender unter Praxis → Öffnungszeiten an jedem Werktag einen Strich je abwesender Person in ihrer Farbe und einen Punkt für die Lehrpraxis;
  der Tag nennt beim Überfahren die Namen. Über die Chips „Team“ und „Lehrpraxis“ lassen sich die Ebenen aus- und einblenden (je Browser gemerkt).
  Beim Eintragen eines Zeitraums steht dabei, wer in dieser Zeit fehlt. Zu sehen ist nur, was im Urlaubsplan ohnehin alle sehen: Name mit
  „Urlaub“ oder „abwesend“ – nie krank oder ein Grund. Neue Klasse `Kalenderebenen` (liest die Datei des Moduls geprüft, speichert nichts).
  Nach dem Update einmal `sudo bash installer/install.sh`. Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.388

- **KI-Rechner ein- und ausschalten aus Praxisherz** (Wunsch des Nutzers 19.12.2026, Wahl: Entwurf B = eigene Karte je Rechner): Unter Einrichtung →
  Verbindungen → KI-Anbieter steht je KI-Rechner (alle eigenen Server mit derselben Adresse, z. B. Ollama und Whisper) eine Karte mit Zustand
  (läuft/aus, Prüfung der Ports), wartenden Aufträgen, „Heute an“/„Aus ab“, den Knöpfen **Einschalten** (Wake-on-LAN an die MAC der Anbieter) und
  **Herunterfahren** sowie dem Haken **„Nach Praxisende automatisch herunterfahren, sobald nichts mehr wartet“** (frühestens 5 Minuten nach Ende der
  Praxiszeit, nur ohne wartende oder laufende Aufträge, einmal am Tag). Herunterfahren per SSH mit einem eigenen Schlüssel des KI-Dienstes
  (`/var/lib/praxisherz/ki/ssh`, eigene known_hosts) als Benutzer `ph-aus`, auf dem KI-Rechner mit `command="sudo /usr/bin/systemctl poweroff",restrict`
  eingetragen – der Schlüssel kann nur herunterfahren. Die vier Befehle zum Einrichten zeigt die Karte mit dem öffentlichen Schlüssel.
  Neu: `core/lib/praxisherz/ki_rechner.py` (Steuerung im KI-Dienst, Stand `/var/lib/praxisherz/ki/rechner.json` ohne Inhalte), Einstellung `ki.rechner`
  (`ki.rechner_setzen`), Aktionen `ki-rechner` und `ki-rechner-befehl` (Befehl als Datei `/var/spool/praxisherz/ki/_rechner/befehl.json`, Ordner gehört
  ph-ki), `Connections::kiRechner|kiRechnerBefehl|kiRechnerStand`, `KiSeite::rechnerKarten`. Tests `tests/core/test_ki_rechner.py`,
  `test_ablage.Ki.test_ki_rechner_einstellen_und_befehl`, `tests/php/verbindungen.php`. **Nicht mit echtem Rechner, SSH oder Wake-on-LAN geprüft.**

## 0.22.0-beta.387

- **Praxiskalender, erste Stufe** (Wünsche und Wahl des Nutzers 19.12.2026: Karten links, Jahreskalender rechts): Die Seite Öffnungszeiten hat im
  Kopf nur noch Kalender · Zeiten · Einstellungen (Aushang steht jetzt unter den Einstellungen) und ein „+“, das „Praxis geschlossen“ oder
  „Wir vertreten“ zur Wahl stellt. Links stehen die nächsten Schließungen als Karten mit einem Balken, wie viele Praxistage vertreten sind,
  den zugesagten Tagen je Praxis und offenen Anfragen; von dort geht es mit „Vertretung anfragen“ bzw. „Offene Tage anfragen“ direkt zur
  Anfrage dieses Urlaubs. Darunter die Liste „Wir vertreten“. Der weitere Ausbau (Ebenen Team und Lehrpraxis, Monats- und Wochenraster,
  Tagesansicht, Patiententermine mit T2med, Buchung über Homepage und Telefon) steht in `docs/PLAN-KALENDER.md`. Nur Tests und Vorschau.

## 0.22.0-beta.386

- **Praxisdaten: ein Formular in zwei Spalten** (Wahl des Nutzers 19.12.2026: Entwurf 5A): Name und Anschrift stehen links in einer Karte mit einem
  „Speichern“ (Aktion `stamm`; der Name geht nur bei Änderung an den Root-Dienst), das Logo rechts; die Erklärtexte stehen hinter dem „?“, die Felder
  sind nicht mehr über die ganze Seite breit. Nur Tests und Vorschau.

## 0.22.0-beta.385

- **Eigener KI-Server ohne „Denkmodus“** (Messung des Nutzers 19.12.2026 an seinem KI-Rechner, RTX 3060 mit Ollama und Gemma 4 12B QAT: über
  `/v1/chat/completions` 747 Wörter in 18 s, mit `reasoning_effort: none` 28 Wörter in 0,8 s): Bei Anbietern der Art „Eigener oder anderer Server“
  schickt der KI-Dienst `reasoning_effort: "none"`. Lehnt ein Server die Angabe ab (HTTP 400), fragt er einmal ohne (wie bei der JSON-Vorgabe).
  Externe Anbieter bekommen die Angabe nicht. Neuer Haken je Anbieter **„Denkmodus“** (Vorgabe aus, Feld `denken`): gründlicher, etwa zehnmal
  langsamer, gedacht als zweiter Eintrag nur für Dokumente, nie fürs Telefon. Tests `test_ablage.Ki`, `tests/php/verbindungen.php`.
  Nicht gegen andere Server als Ollama geprüft (vLLM, LM Studio, llama.cpp).

## 0.22.0-beta.384

- **Durchsicht der Basis-Seiten auf Einheitlichkeit (Auftrag des Nutzers 19.12.2026 „alle sieben bauen“), erster Teil:** Rückfrage mit ✓/✕ jetzt auch bei
  „Eintrag löschen“ (Schließung, Bereitschaftsdienst), „Praxis löschen“ (Vertretungspraxis), „Benutzer löschen“ und „Gruppe löschen“/„Auf Vorgabe
  zurücksetzen“ – vorher wurde dort sofort gelöscht. Startseite, „Mein Konto“ und der Einrichtungs-Überblick haben die kleine Zeile über dem Titel
  („Praxisherz“), der Titel springt nicht mehr. „Neu“ als rundes grünes „+“: Patient/feste Nummer anlegen, Benutzer anlegen, Gruppe hinzufügen;
  „Benutzer und Gruppen“ hat oben die Reiter Benutzer | Gruppen. Die Seite „Gruppen“ zeigt je Gruppe eine zugeklappte Zeile (vorher alle Rechte aller
  Gruppen untereinander). Erklärtexte von Aushang und Feiertagen stehen hinter dem „?“. Offen bis zur Wahl des Nutzers: Kopf der Öffnungszeiten
  (sieben Knöpfe) und Praxisdaten. Nur Tests und Vorschau; Drucker, Sicherung, Module und T2med nicht durchgesehen.

## 0.22.0-beta.383

- Durchsicht aller Module auf Einheitlichkeit (Auftrag des Nutzers 19.12.2026), kleine Punkte: Knöpfe mit Symbol (`button.mit-icon`) haben jetzt denselben
  Abstand wie `.button.mit-icon`; QM beta.26 und Homepage beta.45 (Knopfleiste auf gleicher Höhe), Aufgaben beta.43 („Neue Aufgabe“ als rundes „+“),
  Sono beta.44 (Marken, Suchfeld). Dazu nach Wahl des Nutzers: Filter-Chips in allen Modulen gefüllt und rund (auch Signatur beta.97, Telefon beta.134),
  „Neu“ als rundes „+“ in Homepage und QM, Terminzettel beta.47 neu aufgebaut (Einrichtung in Schritten, Schalter je Baustein, Schriftgrößen mit Namen).
  Nur Tests und Vorschau.

## 0.22.0-beta.382

- **Gerätedateien für T2med im Reiter „GDT“** (Wunsch des Nutzers 19.12.2026): Einrichtung → T2med → GDT zeigt oben „Gerätedateien für T2med“ mit allen Modulen,
  die auf GDT stehen (Gerät, GDT-ID, Auftrags-/Ergebnisdatei, Download je Gerät) und „Alle Gerätedateien (ZIP)“ (`Web::t2medGdtDownloads`). Ohne Modul mit GDT ein
  Hinweis auf „Zugang je Modul“. Die Links unter „Zugang je Modul“ bleiben. Import in T2med nicht geprüft.

## 0.22.0-beta.381

- Telefon beta.133: Anliegen neu aufgebaut (links lesen, rechts antworten), SMS nur mit Handynummer, Handynummer ins Patientenverzeichnis, Symbol je Art,
  Startseite breiter. In der Basis: Vorschau-Daten des Telefons mit nachgestelltem SMS-Ausgang, Eintrag unter „Neu in Praxisherz“, Hinweise für neue
  Sitzungen. Nur Tests und Vorschau.

## 0.22.0-beta.380

- Fragebogen beta.80 belegt Handynummer und E-Mail beim Schicken aus dem Patientenverzeichnis vor (Wunsch des Nutzers 19.12.2026); in der Basis nur
  der Eintrag unter „Neu in Praxisherz“ und die Hinweise für neue Sitzungen. Nur Tests und Vorschau.

## 0.22.0-beta.379

- **Durchsicht der Gestaltung (Wünsche des Nutzers 19.12.2026):** `html { scrollbar-gutter: stable; }` – der Platz für den Rollbalken bleibt auf jeder Seite
  frei, damit Breite und Knopfleiste beim Wechsel zwischen kurzen und langen Seiten nicht springen (bisher nur in Dokumente). Neues Bauteil
  `span.vg-kopf-knoepfe` im Kopf der Vorgangsspalte: „Neu“ ist in allen Modulen ein rundes grünes „+“ (`.ib.haupt`) vor dem Drehpfeil.
  Regeln in `docs/MODUL-GESTALTUNG.md` ergänzt (Patient nur in der Karte oben, Raster, „+“, Knopfzeile am Vorgang).
  Module dazu: Fragebogen beta.79, Telefon beta.132, Sono beta.43, Kasse beta.144, Signatur beta.96, Dokumente beta.42. Nur Tests und Vorschau.

## 0.22.0-beta.378

- Test `tests/core/test_dienst_ordner.py`: Hintergrunddienste von Modulen, die ins Patientenverzeichnis melden, brauchen
  `-/var/spool/praxisherz/patienten` in `ReadWritePaths` (Fragebogen beta.78, Signatur beta.95, Kasse beta.143, Dokumente beta.41 –
  Einwilligungen aus Fragebogen und Pad gingen still verloren, Meldung des Nutzers 17.12.2026). Nur Tests, nicht auf der VM.

## 0.22.0-beta.377

- **Vertretungsanfrage mit Antwortseite** (Wunsch des Nutzers 17.12.2026: Rückmeldung automatisch in den Urlaub): Ist das Modul Fragebogen
  (ab beta.77) installiert, gibt die Basis E-Mail-Anfragen als Auftrag über das Paket `zeiten` (`anfragen`, `Vertretungsanfrage::auftrag|fuerPaket`)
  an den Fragebogen; der verschickt das Anschreiben im Ton der Praxis mit Link zu einer Antwortseite im Briefkasten (ohne Geburtsdatum, je Urlaub
  ganz / an einzelnen Tagen / leider nicht, Notiz, Name). Stand und Antwort holt die Basis beim Öffnen der Öffnungszeiten und der Startseite
  (`Vertretungsanfrage::einsammeln`) und trägt sie in den Urlaub ein; die Matrix zeigt „E-Mail mit Antwortseite verschickt“ und „neu“,
  die Startseite „Neue Antwort auf Ihre Vertretungsanfrage“. Ohne Fragebogen bleibt es bei der E-Mail der Basis. Format in
  `docs/MODUL-SCHNITTSTELLE.md` „Vertretungsanfrage“; `ZEITEN_FELDER` um `anfragen` ergänzt.
- Nur Tests (Fragebogen mit echtem Briefkasten über `php -S`), nicht auf der VM, kein echter E-Mail-Versand.

## 0.22.0-beta.376

- **Reiter „Vertretung“: Vertretung für unsere Urlaube anfragen** (Übersicht als Matrix Urlaube × Praxen, Entwurf C, Wahl des Nutzers 17.12.2026):
  Zeilen = kommende Urlaube mit „Notiz für die Vertretung“, Spalten = Vertretungspraxen mit E-Mail oder Fax (und solche, die schon vorkommen),
  Zelle ankreuzen = anfragen; danach zeigt sie „offen seit …“, die Zusage als Zeitraum oder „nein“; „Abgedeckt“ = Praxistage mit Vertretung.
  Knopf zählt „Senden: 3 Anfragen an 2 Praxen (1 E-Mail, 1 Fax)“ (core.js). Je Praxis eine Anfrage mit allen ihren offenen Urlauben:
  per E-Mail im Ton der Praxis (`core/php/Vertretungsanfrage.php`, `brief`: kollegial, persönlich mit „ihr“, förmlich; HZV-Satz bei HZV-Praxen;
  Absender, Antwort-Fax und Frist werden gemerkt, `zeiten.anfrage`), sonst Fax-Bogen zum Ankreuzen (`pdf`, Route `/verwaltung/zeiten/vertretung.pdf?p=`:
  je Urlaub „ganz“, „leider nicht“, einzelne Praxistage; Notiz; **kein Stempel, keine Unterschrift – nur „Ausgefüllt von (Name)“**, Wunsch des
  Nutzers). „In den Fax-Ausgang“ legt den Bogen mit Nummer und Name als Entwurf in Dokumente (Dokumente beta.40). Antworten trägt die Praxis
  von Hand ein (`?ansicht=vertretung&a=&p=`, Aktion `vertretung-antwort`, ganz | teilweise mit Tagen | nicht möglich) – eine Erkennung des
  Fax-Bogens gibt es bewusst nicht (Wunsch des Nutzers). „So klingt die Anfrage“ zeigt das Anschreiben je Praxis. Aktion `vertretung-senden`.
- Personal beta.58: Tage „Wir vertreten“ blau „V“ im Urlaubs- und Dienstplan.
- Nur Tests und Vorschau, nicht auf der VM, kein echter E-Mail- oder Faxversand; die Online-Antwortseite (automatische Übernahme) folgt.

## 0.22.0-beta.375

- **Jahresplaner im Kalender der Öffnungszeiten** (Entwurf C, Wahl des Nutzers 17.12.2026): zwölf Monate (‹ › je sechs Monate), Tage mit der Maus
  überstreichen (core.js, `data-zt-jahr`) oder einen Tag anklicken, rechts „Praxis geschlossen | Wir vertreten“ (`ZeitenSeite::jahr|auswahl|vertretenKarte`).
  Rot = unsere Schließungen, gelb = Feiertage, blau umrandet = wir vertreten. „Praxis geschlossen“ legt den Eintrag an und öffnet ihn
  (Aktion `schliessen`), „Wir vertreten“ für eine oder mehrere Praxen, auch eine neue per Name (Aktion `vertreten`, `Zeiten::vertretenEintragen`
  vereinigt Zeiträume je Praxis); Zeiträume einzeln entfernen (`vertreten-weg`), Notiz (`vertreten-notiz`). „Als Nächstes“ zeigt
  „Vertretung für 2 Praxen: noch 9 Tage – … (4), … (5)“. Der Monatskalender ist ersetzt.
- **Startseite:** Karte „Praxiskalender“ (`Web::kalenderKarte`) mit dieser Zeile und der nächsten eigenen Schließung, nur für die kommenden 60 Tage.
- **Vertretungspraxen:** Haken „HZV-Vertretung“ (dauerhaft, Marke „HZV“) und Ton der Anfrage (`Zeiten::STILE` kollegial|persönlich mit Anrede|förmlich).
- Nur Tests und Vorschau (Chromium), nicht auf der VM; Ziehen mit der Maus nicht auf Touch-Geräten (dort Tag antippen und Datum im Formular ändern).

## 0.22.0-beta.374

- **Vertretungspraxen mit E-Mail und Fax** (Praxis → Öffnungszeiten → Einstellungen → Vertretungspraxen; für die geplante Vertretungsanfrage,
  Wunsch des Nutzers 17.12.2026). Beides geht nicht an die Homepage.
- **Datenteil „Wir vertreten“ und Vertretungsanfrage** (noch ohne Oberfläche – die Entwürfe liegen beim Nutzer zur Wahl): `Zeiten::vertretungen|
  vertretungSpeichern|vertretungLoeschen|vertretenAm|vertretenLage` (Einstellung `zeiten.vertreten`: je Praxis mehrere Zeiträume und eine Notiz;
  „noch x Tage“ = Werktage Mo–Fr ohne unsere Feiertage), Paket `zeiten` mit `vertreten` [{von, bis, praxis}] (auch im root-Dienst zugelassen);
  am Urlaub `vnotiz` (Notiz für die Vertretung) und `anfragen` je Praxis (offen|ganz|teil|nein, Tage, Notiz, Weg mail|fax|hand) –
  `anfrageMerken`, `antwortEintragen` (ersetzt die Vertretung dieser Praxis im Urlaub; zusammenhängende Praxistage werden ein Zeitraum,
  auch über Wochenende und Feiertage), `praxistageIn`, `abgedeckt`. Das Formular des Urlaubs behält Anfragen und Notiz beim Speichern.
- Nur Tests (`tests/php/zeiten.php`, `tests/core/test_zeiten.py`), nicht auf der VM.

## 0.22.0-beta.373

- Schnittstelle „Aus anderen Modulen in ‚Mein Tag‘“ beschrieben (`docs/MODUL-SCHNITTSTELLE.md`): Telefon, Dokumente und QM legen nur Zahlen je Tag
  und Ziel ab, Aufgaben zeigt sie (Wunsch des Nutzers 17.12.2026: Aufgaben nicht doppelt führen). Neuigkeiten-Eintrag, Gesamttestlauf um
  `modules/telefon/tests/wiedervorlage.php` ergänzt. Telefon beta.131, Dokumente beta.39, QM beta.25, Aufgaben beta.42.
- Nur Tests und Vorschau, nicht auf der VM.

## 0.22.0-beta.372

- Test mit dem Spaltenkopf der Patientenliste aus T2med, wie ihn der Nutzer am 17.12.2026 gezeigt hat (Tabulatoren, Spalte „E-Mail“, daneben
  „Bevorzugter Benachrichtigungsweg“; Zeile erfunden): E-Mail und Telefonnummern werden gelesen – auch mit dem Stand davor. Warum beim Nutzer keine
  Adressen ankamen, ist offen (altes Telefonbuch, Konfliktwahl „verwerfen“ oder leere Zellen); die Vorschau zeigt jetzt die Zahl der Adressen.
- Nur dieser Test (`tests/php/patienten.php`), kein vollständiger Testlauf (nur ein Test geändert).

## 0.22.0-beta.371

- Agent 2.12.4.
- **T2med-Anmeldung beim Kartenwechsel** (Protokoll des Nutzers 17.12.2026: T2med kommt nach vorn und zeigt die Anmeldemaske, getippt wird aber nichts;
  „danach keine Anmeldemaske erkannt (Farben: )“, danach „der Dienst hat nichts abgegeben“; erneutes Auflegen derselben Karte meldet an): Nach
  Strg+Umschalt+Q zeigt T2med die Maske offenbar als eigenes, neues Fenster; das Symbol prüfte weiter das alte (leere Farben) und brach ab, der zweite
  Versuch kam in die 10-Sekunden-Sperre des Dienstes. Jetzt übernimmt das Symbol ein neues Fenster desselben T2med-Prozesses mit Anmeldemaske und tippt
  mit denselben Zugangsdaten weiter (`t2medNeuesFenster`), wartet bis zu 6 s auf die Maske und bricht beim Warten nicht mehr ab, nur weil das neue Fenster
  vorn ist. Ursache aus dem Protokoll geschlossen, nicht unter Windows/T2med geprüft.
- **Patientenverzeichnis: erneut einlesen mit Regeln** (Wünsche des Nutzers 17.12.2026): Unter Praxis → Patienten → Einstellungen steht, wie erneutes
  Einlesen geht (Patientennummer als Schlüssel; neu = ergänzen, unverändert = bleibt, in T2med geändert = übernehmen, hier bearbeitet und in T2med anders =
  Konflikt; Handy, Wünsche, Einwilligungen und Verlauf ändert das Einlesen nie). Admins stellen die Regeln ein: Vorauswahl bei Konflikten (jedes Mal fragen,
  T2med, meine Fassung, zusammenführen), bei fehlenden Patienten (behalten, entfernen) und für E-Mail-Adressen, die in Praxisherz eingetragen wurden
  (behalten oder durch T2med ersetzen). **Eine leere Adresse in T2med löscht nie mehr eine in Praxisherz eingetragene** (vorher überschrieb das
  Einlesen z. B. eine Adresse aus dem Fragebogen mit „leer“). Bleibt eine Adresse nach der Regel, zählt das nicht als Konflikt.
- **E-Mail-Adressen aus der Liste** (Meldung des Nutzers 17.12.2026: beim letzten Einlesen kamen keine E-Mails an): Erkannt wurde nur eine Spalte
  „E-Mail“, „Email“ oder „E-Mail-Adresse“ mit genau einer Adresse. Jetzt zählt jede Spalte mit „mail“ im Namen, und aus der Zelle wird die erste gültige
  Adresse genommen („Name <adresse>“, „mailto:…“, mehrere). Die Vorschau nennt die Spalte und die Zahl der Adressen – oder sagt, dass die Datei keine
  E-Mail-Spalte hat (dann in der Patientensuche von T2med die Spalte einblenden). Wie die Spalte in der Ausgabe von T2med heißt, ist nicht bekannt.
- **Alle Patienten löschen** nur für Admins und erst, wenn „Alle Patienten löschen“ eingetippt ist (geprüft auch auf dem Server).
- Nur Tests (`tests/php/patienten.php`), nicht mit einer echten Liste aus T2med, nicht auf der VM.

## 0.22.0-beta.370

- **Neue Symbole „Einrichtungen“:** `arztpraxis`, `krankenhaus`, `apotheke`, `pflegeheim`, `labor` (`core/php/Symbole.php`, `symbole.svg`,
  `docs/MODUL-GESTALTUNG.md`), z. B. für die Empfänger im Fax-Telefonbuch des Moduls Dokumente (Wunsch des Nutzers 17.12.2026).
- Nur Tests und Vorschau.

## 0.22.0-beta.369

- Agent 2.12.3.
- **T2med-Anmeldung mit Karte: genaue Ursache, wenn das Symbol keine Zugangsdaten bekommt** (Meldung des Nutzers 17.12.2026: T2med kommt nach vorn, dann
  „Zugangsdaten vom Agent-Dienst nicht erhalten“; Praxisherz und Sichtschutz wechseln beim Kartenwechsel zuverlässig). Das Symbol nennt jetzt den Grund
  (Pipe nicht gefunden, belegt, Zugriff verweigert, Windows-Fehlernummer oder „der Dienst hat nichts abgegeben“) und versucht es bei fehlender oder belegter
  Pipe bis zu zweimal nach `WaitNamedPipeW` erneut (`t2medHolen`); der Dienst schreibt auch dann eine Zeile, wenn eine Abfrage kommt, aber keine Zugangsdaten
  bereitliegen. Nie Benutzernamen oder Passwörter im Protokoll. Ursache beim Nutzer noch nicht bekannt. `docs/KARTENANMELDUNG.md` (Fehlersuche).
- Nur `go vet` für Windows, nicht unter Windows, mit T2med oder auf der VM geprüft.

## 0.22.0-beta.368

- **Scanner an den Ordnern zum Ablegen** (Rückmeldung des Nutzers 17.12.2026: Multifunktionsgerät meldete erst „Server-Zeitlimit“, nach Öffnen der Firewall
  und Eintrag der IP-Adresse „STATUS_NOT_SUPPORTED“):
  - Samba nimmt jetzt ab SMB 2 an (`server min protocol = SMB2` in `installer/vorlagen/smb.conf`); viele Scanner können kein SMB 3. Windows-PCs verhandeln weiter
    SMB 3 mit Verschlüsselung, SMB 1 bleibt aus. Gilt nach dem Update (install.sh schreibt die Datei neu).
  - Praxis → Drucker → „Ordner zum Ablegen“: Eingeschaltete Freigaben zeigen den Pfad mit der IP-Adresse des Servers zum Kopieren (`Web::freigabePfade`,
    Adressen aus dem Zertifikat und die Adresse, über die der Browser den Server erreicht), danach mit dem Servernamen, und den Hinweis „IP-Adresse, NTLMv2“.
- Tests `tests/php/drucker.php` (`test_freigabe_pfad_mit_ip`), `tests/core/test_installer.py`. Nicht mit echtem Scanner oder auf der VM geprüft.

## 0.22.0-beta.367

- **Kartenwechsel meldet zuverlässiger um** (Meldung des Nutzers 17.12.2026: „beim Kartenwechsel wird nicht immer in Praxisherz umgemeldet“). Zwei Ursachen behoben:
  - Eine Sitzung ohne Karte (mit Passwort angemeldet, bevor die Karte lag) folgte dem Leser nicht. Jetzt gleicht der Server sie in Browsern am Leser bei jeder
    Anfrage ab (`Karten::sitzungAbgleichen`, `Web::kartenAbgleich|kartenBrowser`): eigene Karte liegt ⇒ Sitzung wird nachträglich gebunden; nach der
    Anmeldung hat eine andere Person ihre Karte aufgelegt ⇒ Sitzung endet und die Anmeldeseite meldet die neue Person an. Ausnahme: Konten ohne eigene Karte
    (z. B. Stempel-Terminal) und eine vor der Anmeldung schon liegende fremde Karte. Browser am Leser fragen dafür immer nach (`data-karte`).
  - Liegt der Browser hinter T2med, bremst er die Abfrage alle 3 s auf bis zu eine Minute. Jetzt fragt `core.js` sofort, sobald der Browser wieder sichtbar
    wird oder den Fokus bekommt (auch auf der Anmeldeseite).
- Test `tests/php/karten.php` (`test_sitzung_ohne_karte_folgt_dem_leser`). Nicht unter Windows, mit echter Karte oder auf der VM geprüft.

## 0.22.0-beta.366

- **PCs der Kartenanmeldung mit einem Speichern-Knopf** (Wunsch des Nutzers 17.12.2026: unübersichtlich, Speichern nur einzeln je Zeile und
  nur mit Blättern erreichbar): Die Tabelle unter Einrichtung → Sicherheit → Anmeldung mit Mitarbeiterkarte ist ein Formular für alle PCs
  (Aktion `platz-regeln`, Felder `<feld>_<platz>`, Kennzeichen `pc_<platz>`; fehlender Haken = aus). „Alle PCs speichern“ steht unter der Tabelle
  und bleibt beim Blättern unten am Bildschirm sichtbar (`.karten-speichern`, sticky). Spalten schmaler: „Verbunden“ und „Gilt“ stehen jetzt klein
  unter dem Namen des PCs (`KartenSeite::gilt`), damit die Tabelle ohne seitliches Blättern ins Fenster passt. Die Aktion `platz-regel` für einen
  PC bleibt.
- Test `tests/php/karten.php`. Nur in Chromium mit erfundenen PCs angesehen, nicht auf der VM.

## 0.22.0-beta.365

- **Mehr Befundzeilen auch für den Fragebogen** (Wunsch des Nutzers 17.12.2026): In der GDT-Gerätedatei steht „Anzahl der Zeilen“
  (`anzahlDerZeilen`) für die Geräte Fragebogen und Fragebogen-Scores jetzt ebenfalls auf 99 (`T2medZugang::ZEILEN`), die übrigen bleiben bei 5.
  Gilt erst nach erneutem Import der Gerätedatei in T2med (oder Änderung des Felds dort von Hand). Nicht mit T2med geprüft.
- Test `tests/php/verbindungen.php`.

## 0.22.0-beta.364

- **Mehr Befundzeilen für Sono in der GDT-Gerätedatei** (Meldung des Nutzers 17.12.2026: Sono-Befund nach 5 Zeilen abgeschnitten): „Anzahl der
  Zeilen“ (`anzahlDerZeilen`) steht für das Gerät Sono jetzt auf 99 (`T2medZugang::ZEILEN`), die anderen Geräte bleiben bei 5. Gilt erst nach erneutem
  Import der Gerätedatei in T2med (oder Änderung des Felds dort von Hand). Höchstwert in T2med nicht bekannt; Import nicht mit T2med geprüft.
- Test `tests/php/verbindungen.php`.

## 0.22.0-beta.363

- Agent 2.12.2.
- **T2med beim Auflegen nach vorn holen** (Wunsch des Nutzers 17.12.2026, je PC, Vorgabe aus): Unter Einrichtung → Sicherheit → Anmeldung mit
  Mitarbeiterkarte steht in der Tabelle der PCs in der Spalte T2med zusätzlich „nach vorn holen“ (`karte.platz.<id>` `t2med_vorn`,
  `Karten::platzSpeichern(…, $vorn)`, Feld `vorn` der T2med-Freigabe). Das Symbol sucht dann nach jedem Auflegen höchstens 15 s ein sichtbares
  Fenster mit dem eingestellten Titel (und Programm), holt es aus der Taskleiste und nach vorn (`T2medTipper.VornFaellig|VornErledigt`,
  `t2medFensterSuchen`, `fensterNachVorn`); danach laufen Anmeldung bzw. Benutzerwechsel wie bisher. Protokoll „T2med nach vorn geholt“ bzw.
  „Kein T2med-Fenster … gefunden“.
- Tests `tests/php/karten.php`, `core/client/starter/t2med_test.go` (`TestT2medVornHolen`). Nicht unter Windows und nicht mit T2med geprüft.

## 0.22.0-beta.362

- Agent 2.12.1.
- **Sichtschutz blieb beim Kartenwechsel manchmal liegen** (Meldung des Nutzers 17.12.2026): Windows setzt eine frisch aufgelegte Karte oft kurz
  zurück. Antwortete sie gerade dann nicht, lehnte der Server mit „Bitte neu auflegen“ ab, und der Agent fragte nicht noch einmal, bis die Karte
  abgenommen wurde. Jetzt gilt eine Karte mit gestörtem Lesen nicht als behandelt: bis zu vier Versuche im Abstand von einer Sekunde
  (`Kartenwaechter.gestoert`, `kartenVersuche`, `kartenNeuVersuch`), danach alle fünf Sekunden. Eine fremde Karte wird weiter nur einmal gefragt.
- **Schneller Kartenwechsel:** Alle DESFire-Karten melden dieselbe ATR; wurde in weniger als einer Sekunde gewechselt, arbeitete die zweite Person
  unter der ersten weiter. Der Agent liest jetzt den Ereigniszähler des Lesers (obere 16 Bit von `dwEventState`, `Leserstand.Zaehler`); zwei
  Ereignisse seit dem Auflegen ⇒ abgenommen und neu prüfen.
- **Nach dem Sichtschutz kommt das vorher vordere Fenster wieder nach vorn** (z. B. T2med); vorher stand oft ein beliebiges Fenster vorn, und die
  Anmeldung in T2med sah ihre Maske nicht.
- **T2med-Anmeldung mit Protokoll:** Das Symbol schreibt je Auflegen, was es sieht und warum es nicht tippt (Programm passt nicht, Farben an den
  Messpunkten, wenn keine Maske erkannt wird, unbekannt wer angemeldet ist, Zugangsdaten nicht erhalten, Abbruch, „eingetippt“) in
  `anstoss/symbol.log`; der Dienst übernimmt die Zeilen mit „Symbol:“ ins Protokoll `starter.log` (`symbolMelden`, `symbolMeldungen`). Der Dienst
  nennt, warum er die Pipe-Abfrage abgelehnt hat (andere Sitzung, anderes Programm). Nie Fenstertitel, Benutzernamen oder Passwörter.
  Scheitert das Abholen der Zugangsdaten, versucht das Symbol es nach drei Sekunden erneut (vorher galt das Fenster sofort als erledigt).
- **Tippen:** Zeichen, die es auf der Tastatur gibt, gehen als echte Tastendrücke (`VkKeyScanExW` mit dem Tastaturlayout von T2med, ohne tote
  Tasten und ohne AltGr), alle anderen und bei eingeschalteter Feststelltaste wie bisher als Unicode-Zeichen – manche Java-Programme nehmen
  Unicode-Eingaben nicht zuverlässig an.
- Tests `core/client/starter/karte_test.go` (`TestKarteGestoertNeuerVersuch`, `TestKarteSchnellerWechsel`), `t2med_test.go`. **Nicht unter Windows,
  nicht mit echtem Leser, echter Karte oder T2med geprüft;** ob Windows den Ereigniszähler des Omnikey-Lesers liefert, ist nicht geprüft (ohne ihn
  bleibt es wie bisher).

## 0.22.0-beta.361

- **Rückschrieb zuerst über die Anmeldung ohne Aufruf, GDT als Grundstufe** (Wunsch des Nutzers 17.12.2026: „priorisiert soll OAuth Device Flow sein,
  wenn aktiviert, aber als Basisstufe GDT … aber nur wenn aktiviert“): Unter Einrichtung → T2med → Zugang je Modul lässt sich „Ohne Aufruf“ (mit
  Datum der Freigabe durch T2med) jetzt auch bei Modulen mit Weg GDT einschalten. Nur dann – und nur mit gültiger Anmeldung ohne Aufruf – legt
  `PraxisherzGdt::senden` (damit auch `ablegen` und `zurueck` aller Module) das Ergebnis zuerst über den Device Flow ab (Kontext nach Patientennummer
  und Geburtsdatum, PDF als Anhang, Text als Freitext „b“); geht das nicht, wie bisher als GDT-Datei. Steht das PDF schon in der Akte, löst ein Fehler
  beim Text keinen zweiten Weg aus. Die Basis gibt solchen Modulen dafür die Verbindung zu T2med und das Zugangstoken (`verbindungen.zugang_von`,
  `distribute`). Ohne „Ohne Aufruf“ ändert sich nichts.
- Tests `tests/php/gdt.php` (`test_vorrang_device_flow`), `tests/core/test_t2med_zugang.py`. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.22.0-beta.360

- **Patient aus GDT zwischen den Modulen weitergeben** (Wunsch des Nutzers 17.12.2026: „wenn er per GDT kam, kann GDT ohne Messauftrag aus anderem
  Modul zurückgeschrieben werden“): Bisher lehnte die Übergabe im selben Tab GDT-Patienten ab. Jetzt gehen Patient, Arbeitsplatz und Frist des
  Auftrags verschlüsselt an das andere Modul (`PraxisherzUebergabe::schreiben(…, $daten)`, `lesen()` mit `art`), das daraus einen eigenen Kontext macht
  (`PraxisherzGdt::uebernehmen`, `patientPruefen`) und sein Ergebnis **ohne Messauftrag** an sein GDT-Gerät in T2med zurückschreibt (in den
  Gerätedateien ist „Annahme ohne Messauftrag“ an). Ein Modul mit Weg FHIR meldet stattdessen, den Patienten dort aus T2med zu öffnen. Eine
  FHIR-Übergabe trägt zusätzlich den Patienten (Nummer, Name, Geburtsdatum): ein Modul mit Weg GDT übernimmt ihn so ohne FHIR.
- Tests `tests/php/gdt.php` (`test_uebergabe_gdt`), `uebergabe.php`. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.22.0-beta.359

- **Fragebogen zur Einwilligung mit einem Klick** (Wünsche des Nutzers 17.12.2026: Einwilligung über einen Fragebogen, in dem der Patient den
  Versand von Rechnungen und Dokumenten wählt und unterschreibt; zuerst per E-Mail, sonst per SMS): Praxis → Patienten zeigt beim Patienten den
  Knopf „Fragebogen zur Einwilligung schicken“ (mit Modul Fragebogen und E-Mail-Adresse oder Handynummer). Die Basis merkt die Anforderung
  (`Verzeichnis::anfordern|anfragen`, Fassung 5 mit `anfrage`, `anfrage_stand`), das Modul Fragebogen schickt den Bogen in der nächsten Minute
  und meldet zurück; Gründe, warum es nicht ging, stehen beim Patienten. Module fordern über die Meldung `anfordern` an (Dokumente).
- **Einwilligung:** Ohne Rückfrage verschicken Kasse und Dokumente per E-Mail nur nach schriftlicher Einwilligung aus Fragebogen oder Signatur;
  sonst warnen sie, und wer trotzdem sendet, vermerkt damit eine mündliche Zustimmung (mit Name und Zeit). Nach dem Update stellt
  `install.sh` die Datei des Verzeichnisses jedes Mal auf die Fassung der Basis um (`patienten.einrichten`).
- Tests `tests/php/patienten.php`, Fragebogen, Signatur, Kasse, Dokumente. Nicht auf der VM, nicht mit echtem Versand (E-Mail, SMS) geprüft; der Text der Einwilligung ist ein Entwurf und nicht rechtlich geprüft.

## 0.22.0-beta.358

- **Patientenverzeichnis in der Basis: Praxis → Patienten** (Wunsch des Nutzers 17.12.2026 „ja zentralisieren“, Wahl: Entwurf A = Liste links,
  Eintrag rechts). Das Telefonbuch des Moduls Telefon (Patienten aus der CSV-Liste der T2med-Patientensuche, feste Nummern, Ortsvorwahl) zieht
  in die Basis um; dazu je Patient Handy und E-Mail, die Wünsche für Rechnungen (Post, Post + Duplikat, E-Mail) und Dokumente (nur in der Praxis,
  per E-Mail), der Weg des Passworts (SMS, Geburtsdatum) und die **Einwilligung in den Versand per E-Mail**: schriftlich nur aus Fragebogen oder
  Signatur (dann ohne Rückfrage), sonst mündlich mit Person und Zeit festgehalten (vor jedem Versand eine Warnung). Die Patientennummer aus T2med
  steht im Feld und lässt sich nur nach einer Warnung ändern. Verlauf je Eintrag ohne Inhalte. Liste aus T2med einlesen wie bisher im Telefon
  (in Teilen, mit Fortschritt, Vergleich, eine Wahl für alle). `core/php/Verzeichnis.php`, `core/php/PatientenSeite.php`, Route
  `/verwaltung/patienten…`, neues Recht der Basis „Patienten“ (`core:patienten`, MFA hat es; Datenbank 8 gibt es einmal allen Gruppen und
  Personen, die im Telefon das Telefonbuch durchsuchen oder bearbeiten durften).
- **Datei und Zugang:** `/var/lib/praxisherz/patienten/patienten.sqlite` (ph-core, Gruppe ph-patienten, 0640). Module mit der neuen Verbindung
  `patienten` (**core_api 11**) kommen in die Gruppe, lesen nur (`PraxisherzPatienten::verzeichnis|finden`) und melden Änderungen als Datei in
  `/var/spool/praxisherz/patienten` (`PraxisherzPatienten::melden`); der Dienst `praxisherz-patienten.path|service` (ph-core) übernimmt sie und
  erkennt das Modul am Besitzer der Datei. Format in `docs/MODUL-SCHNITTSTELLE.md` („Patientenverzeichnis“).
- **Übernahme:** `install.sh` (über `praxisherz-verbindungen patienten`) kopiert das Telefonbuch des Moduls Telefon einmal stimmig in die Basis
  (samt Ortsvorwahl) und stellt es gleich um; das Telefon löscht seine alte Datei erst, wenn die Basis mindestens so viele Einträge hat.
- **Patientenwahl aller Module** fragt jetzt die Basis (`GET /patienten/wahl`), nicht mehr das Telefon; die Suche der Seitenleiste kennt
  „Patienten“, „Feste Nummern“, „Liste einlesen“, „Ortsvorwahl“. Die Sicherung nimmt das Verzeichnis mit (`stand/patienten`).
- **Nach dem Update einmal `sudo bash installer/install.sh`** (Gruppe, Ordner, Dienst, Übernahme). Tests `tests/php/patienten.php` (auch mit
  80 000 erfundenen Patienten), `tests/core/test_patienten.py`, Bild `patienten.png`. **Nicht auf der VM und nicht mit echter Liste aus T2med geprüft.**
## 0.22.0-beta.357

- **Authenticator-App für Admins keine Pflicht mehr, sondern dringend empfohlen** (Wunsch des Nutzers 17.12.2026): Ersteinrichtung und Anmeldung von
  Admin-Konten gehen ohne App. Nach jeder Anmeldung eines Admins ohne App kommt zuerst die Seite „Authenticator-App einrichten“ mit rotem Kasten
  „Dringend empfohlen“ und „Später einrichten“ (`/konto/otp?empfohlen=1&weiter=…`); rot markiert außerdem unter Mein Konto, in der Benutzerliste
  („ohne App – dringend empfohlen“) und im Einrichtungs-Überblick (Punkt „Admin mit Authenticator-App“ rot). Ist die App eingerichtet, verlangt die
  Anmeldung wie bisher den Code. Neue Einstellung unter Einrichtung → Sicherheit → Zugang „Authenticator-App für Admin-Konten verlangen“
  (`sicherheit.otp_pflicht`, Vorgabe aus) = alte Pflicht; Einschalten beendet offene Sitzungen anderer Admins ohne App. `Users::stufe|otpPflicht|otpFehlt|codeNoetig`.
  Admin-Konten werden weiter nur an der Konsole zurückgesetzt.
- **Uhrzeit stellen, wenn der Code der App nicht passt** (Wunsch des Nutzers 17.12.2026, sonst droht Aussperren): Nach einem falschen Code zeigt die Code-Seite
  „Code wird nicht angenommen? Uhrzeit des Servers prüfen“ mit der Server-Zeit, „Mit dem Zeitserver abgleichen“ (`POST /uhrzeit/abgleichen`; Zeitsynchronisation
  aus/an, `systemd-timesyncd` neu, bis 20 s warten, höchstens einmal je Minute) und „Uhrzeit von Hand“ (`POST /uhrzeit/stellen`, vorbelegt mit der Uhrzeit des PCs,
  2025–2099, höchstens alle 5 Minuten, Protokoll `uhrzeit-von-hand` mit alter und neuer Zeit) – für Admins nach richtigem Passwort (Stufe „otp“) und für
  angemeldete Basis-Admins unter Einrichtung → Server → Zustand. Alte App-Codes werden dadurch nicht wieder gültig (`totp_last_step`). Notweg an der Konsole:
  `sudo praxisherz-admin uhrzeit` (Zeitserver) bzw. `sudo praxisherz-admin uhrzeit "JJJJ-MM-TT HH:MM"` (auch `praxisherz-servername uhrzeit`).
  `Server::uhrAbgleichen|uhrSetzen|uhr`, `servername.zeit_abgleichen|uhr_setzen`. Die automatische Korrektur aus einem Code mit anderer Uhrzeit bleibt.
  Nicht auf der VM und nicht mit echtem Zeitserver geprüft.

## 0.22.0-beta.356

- **T2med bei Kartenwechsel auf die richtige Person wechseln** (Wunsch des Nutzers 17.12.2026): Der Agent merkt sich, wen er selbst in T2med angemeldet hat
  (nach dem Tippen erscheint das Hauptfenster; Maske, Neustart von T2med oder Anmeldung von Hand = unbekannt). Legt eine andere Person ihre Karte auf, während
  das Hauptfenster vorn ist, wechselt er mit Strg+Umschalt+Q (Cursor steht danach im Benutzernamen – Angabe des Nutzers) und meldet sie an; dieselbe Person
  bleibt angemeldet. Die Einstellung „Auch wechseln …“ gilt jetzt nur noch, wenn unbekannt ist, wer angemeldet ist. Der Name im Hauptfenster wird nicht gelesen.
- **Agent 2.12.0** (`t2medKennung`, `T2medTipper.Sehen|Getippt|Merken`; `t2med.json` mit Prüfwert des Benutzernamens). Test `TestT2medWerIstAngemeldet`.
  **Nicht unter Windows, nicht mit T2med, nicht mit echter Karte und nicht auf der VM geprüft.**

## 0.22.0-beta.355

- **E-Mails der Module mit Anhang** (für „E-Mail an Patienten“ im Modul Dokumente, Wunsch des Nutzers 17.12.2026): `PraxisherzModul::mailSenden($an, $betreff, $text, $anhang)`
  nimmt eine Datei mit (PDF oder ZIP, höchstens `ANHANG_MAX` = 8 MB; Name, Art und Anfang der Datei werden geprüft). Die Modulhilfe legt sie als `<auftrag>.anhang`
  neben den Auftrag, `nachrichten.py` prüft sie noch einmal (kein Verweis, Größe, `%PDF-`/`PK`) und hängt sie an die E-Mail (`verbindungen.send_mail(…, anhang)`);
  liegengebliebene Anhänge ohne Auftrag löscht der Dienst nach einem Tag. **core_api 10** (Module mit 1–9 laufen weiter; die Liste der Fassungen ist jetzt nach Zahlen sortiert). Tests `test_ablage.Nachrichten.test_anhang`,
  `tests/php/verbindungen.php`. Nicht mit echtem Mailversand und nicht auf der VM geprüft.

## 0.22.0-beta.354

- **Anmeldung in T2med mit der Karte freigeschaltet** (nach Bildern und Angaben des Nutzers 17.12.2026): Anmeldemaske und Hauptfenster heißen beide
  „T2med“ – der Agent erkennt die Maske zusätzlich am Aussehen (acht Messpunkte neben Bild und Feldern müssen blau sein, im Hauptfenster liegen sie auf Weiß/Hellgrau;
  `t2medMaske`, gelesen in echten Bildpunkten). Der Titel muss genau passen (Vorgabe „T2med“; ein Browser-Reiter „T2med – …“ zählt nicht). Tippfolge in der Sperrmaske:
  Tab, Tab, Leertaste („Benutzer wechseln“; Enter löst dort nichts aus), warten bis die Maske mit Benutzername und Passwort da ist, Strg+A, Benutzername, Tab, Passwort,
  Tab, Leertaste („Anmelden“) – so geht ein Passwort nie an das Konto der gerade gezeigten Person. Neue Einstellung „Auch wechseln, wenn in T2med schon jemand
  angemeldet ist“ (Vorgabe aus): dann im Hauptfenster Strg+Umschalt+Q, einmal je Auflegen. In die Maske wird getippt, bis sie verschwindet; scheitert die Anmeldung,
  kein zweiter Versuch. Allgemeiner Schalter und Schalter je PC bleiben mit Vorgabe aus.
- **Agent 2.11.0.** **Nicht unter Windows, nicht mit T2med, nicht mit echter Karte und nicht auf der VM geprüft** – insbesondere nicht, ob T2med die
  Tastatureingaben annimmt, ob die Messpunkte bei jeder Fenstergröße passen und wo der Cursor nach Strg+Umschalt+Q steht.


## 0.22.0-beta.353

- **Anmeldung in T2med mit der Mitarbeiterkarte – erster Teil, noch ohne Tippen** (Wunsch des Nutzers 17.12.2026, „wie empfohlen bauen / optional einschaltbar“):
  Jede Person hinterlegt unter Mein Konto → „T2med-Anmeldung mit Karte“ selbst Benutzername und Passwort für T2med (`core/php/T2medKarte.php`). Gespeichert
  doppelt verschlüsselt: innen mit einem Schlüssel aus dem eigenen Praxisherz-Passwort (Argon2id), außen mit dem Schlüssel der Basis – kein Admin und keine kopierte
  Datenbank kann es lesen. Die Anmeldung mit Passwort legt eine Tageskopie bis Mitternacht an (nicht mit Passkey); Passwort ändern verschlüsselt neu, Zurücksetzen
  durch einen Admin löscht. Einrichtung → Sicherheit → Karten: Schalter „Anmeldung in T2med mit der Karte erlauben“ (Vorgabe aus), Fenstertitel und Programmdatei
  des Anmeldefensters, Schalter je PC (Vorgabe aus). Bei einer am Server geprüften Karte (DESFire) bekäme der Agent die Daten über seine Verbindung mit Zertifikat
  (`t2med` in der Antwort auf `/agent/karte`); im Protokoll steht nur „T2med-Anmeldung freigegeben“. **Noch gesperrt** (`T2medKarte::$agentBereit`, Agent
  `t2medTippenFrei`): Das Anmeldefenster von T2med heißt nur „T2med“ und ist eine Sperrmaske mit vorgewähltem Benutzer (Bild des Nutzers) – Erkennung und
  Tippfolge werden erst nach Rückmeldung des Nutzers festgelegt. Neue Route `POST /konto/t2med`. Tests `tests/php/karten.php` (`test_t2med_anmeldung`).
- **Agent 2.10.6:** `t2med.go` (Daten nur im Arbeitsspeicher, solange die Karte liegt, höchstens 3 Abgaben je Auflegen; `t2med.json` ohne Geheimnisse;
  Erkennung über Titel und Programm; je Fenster nur einmal), `t2med_windows.go` (lokale Pipe nur lesbar für Personen am PC, Gegenstelle muss dieses Programm in der
  Sitzung am Bildschirm sein; Tippen mit SendInput, Abbruch sobald ein anderes Fenster vorn ist). Tests `t2med_test.go`. **Nicht unter Windows, nicht mit echter
  Karte, nicht mit T2med, nicht auf der VM geprüft.**


## 0.22.0-beta.352

- **Eigener KI-Server nur zu den Praxiszeiten** (Wunsch des Nutzers 17.12.2026: „KI-Rechner nur während Praxisöffnungszeiten, dann Abarbeitung halbe Stunde vor
  Praxisöffnung“, „einstellbar wie lange vor Praxisbeginn“): Beim Anbieter der Art „Eigener oder anderer Server“ unter Einrichtung → Verbindungen → KI-Anbieter
  „Wann läuft der eigene Server?“ = Immer | Nur zu den Praxiszeiten, dazu „Arbeit beginnt so viele Minuten vor Praxisbeginn“ (0–240, Vorgabe 30) und freiwillig
  eine MAC-Adresse zum Wecken. Neues `core/lib/praxisherz/ki_zeiten.py`: Wachfenster je Tag = erster Beginn der Sprechzeiten minus Vorlauf bis letztes Ende
  (Mittagspause eingeschlossen; Sonderöffnung, Feiertage und ganztägige Schließungen aus Praxis → Öffnungszeiten). Außerhalb antwortet der KI-Dienst sofort mit
  einer Meldung mit „beschäftigt“ und der nächsten Startzeit – Telefon und Dokumente versuchen es dann später erneut, ohne Fehlversuch (wie bisher bei voller KI);
  eilige Aufträge (Gespräch am Telefon) scheitern dann gleich, das Telefon nimmt das Tastenmenü. Mit MAC schickt der Dienst zu Beginn des Fensters ein
  Wake-on-LAN-Paket (Broadcast, Port 9) und, solange der Server im Fenster nicht antwortet, alle 10 Minuten erneut. Ohne gespeicherte Öffnungszeiten gilt der
  Server immer als wach. `ki.json` bekommt die Öffnungszeiten (`fuer_dienst(…, zeiten)`), Module erfahren MAC und Zeiten nicht. Ausschalten nach Praxisende
  macht der Rechner selbst. Tests `tests/core/test_ki_zeiten.py`, `test_ablage.Ki.test_nur_praxiszeiten`, `tests/php/verbindungen.php`.
  **Nicht mit echtem Rechner geprüft** (Wake-on-LAN aus der VM: Netzwerkbrücke nötig, Broadcast muss die VM verlassen dürfen).

## 0.22.0-beta.351

- **Fertige VM: Anmeldebildschirm aufgeräumt** (Meldung des Nutzers 17.12.2026 mit Bild aus Synology VMM: Zeilen umgebrochen, `[ OK ]`-Meldungen unter dem
  Anmeldebildschirm, Adresse nicht zuletzt): alle Hinweise unter 80 Zeichen, die Browser-Adresse eingerückt ganz unten; Kernel-Optionen `quiet loglevel=3
  systemd.show_status=auto` (Startmeldungen nur noch bei Fehlern oder Verzögerung). Vom Bild bestätigt: `vmvga`, Gastagent und die Hinweise aus beta.346 laufen.

## 0.22.0-beta.350

- Workflow „Fertige VM“: Text des Releases „vm-abbild“ passt zu beta.346 (erster Admin im Browser ohne Code, Wartungspasswort muss nicht geändert werden).
  Lizenzserver 0.1.0-beta.20 (Download-Seite mit Uhrzeit in deutscher Zeit).

## 0.22.0-beta.349

- **Fertige VM: Bau hing bei der Installation des Gastagenten** (Bau nach beta.348 stand minutenlang bei `praxisherz-gastdienste`): Die Gastdienste werden
  nicht mehr beim Bauen installiert, sondern beim ersten Start der VM mit Netz durch `praxisherz-gastdienste.service` – nach der Installation von Praxisherz,
  ohne Start oder Anmeldung aufzuhalten, je nach Virtualisierung (`systemd-detect-virt`): KVM/QEMU (Synology VMM, Proxmox) `qemu-guest-agent`, Hyper-V
  `linux-cloud-tools-virtual`; apt höchstens 10 Minuten, bei Fehlschlag erneut beim nächsten Start. `--network` beim Bauen entfällt wieder.
  Test `vm/tests/test_vm.py`; nicht gebaut.

## 0.22.0-beta.348

- **Fertige VM: Bau brach weiter ab** (auch mit `--network`: „Temporary failure resolving archive.ubuntu.com“): `/etc/resolv.conf` des Cloud-Abbilds zeigt
  auf systemd-resolved, das in der Hilfs-VM von `virt-customize` nicht läuft. Neues Hilfsprogramm `vm/erststart/gastdienste.sh` (nur beim Bauen): eigene
  resolv.conf, `qemu-guest-agent` und `linux-cloud-tools-virtual` installieren, alte resolv.conf zurück, Hilfsprogramm wieder löschen. Klappt die Installation
  nicht, entsteht die VM trotzdem (Warnung im Bauprotokoll) statt gar keiner. Test `vm/tests/test_vm.py`; nicht gebaut.

## 0.22.0-beta.347

- **Fertige VM: Bau brach ab** (Workflow „Fertige VM“ nach beta.346: „Unable to locate package qemu-guest-agent“): `virt-customize` startet seine
  Hilfs-VM ohne Netz, `apt-get update` lief daher ins Leere. Jetzt mit `--network`. Test `vm/tests/test_vm.py`.

## 0.22.0-beta.346

- **Erster Admin direkt im Browser, ohne Ubuntu-Anmeldung und ohne Code** (Wunsch des Nutzers 17.12.2026: „erstanmeldung muss direkt funktionieren, auch ohne
  ubuntukrams“, „auch von anderem netz erlauben“): Solange es keinen aktiven Admin gibt und der Einrichtungslink des Installers noch gilt (3 Tage nach der
  Installation), leitet `/anmelden` zu `/einrichten` und das Formular „Ersten Admin anlegen“ geht ohne `?t=` – aus jedem Netz (der Server hat ohnehin keine
  offenen Ports nach außen). Danach ist der Weg zu (`Users::ersteEinrichtungSchliessen` löscht alle Links für den ersten Admin); zwei Browser gleichzeitig: nur
  der erste legt an. Protokoll `erster-admin-angelegt-ohne-link <IP>`. Nach den 3 Tagen bleibt `sudo praxisherz-admin einrichtungslink`. **Risiko:** In dieser Zeit
  kann jeder, der die Seite erreicht, den ersten Admin anlegen – also gleich nach der Installation einrichten. Test `tests/php/erste_einrichtung.php`.
- **Fertige VM: Wartungspasswort steht auf dem Schlüsselblatt und muss nicht geändert werden** (Wunsch des Nutzers 17.12.2026): `praxisherz-konto` setzt das
  Passwort von `praxisadmin` (= Ubuntu-Anmeldung, Konsole und SSH) ohne `passwd -e` und legt es nur für root in `/etc/praxisherz/wartungszugang.json` ab
  (mit dem Hash aus `/etc/shadow`). Das Schlüsselblatt der Sicherung zeigt es im Abschnitt „Wartungszugang (Anmeldung am Server)“, solange es nicht von Hand
  geändert wurde; nach „gedruckt bestätigt“ verschwindet es vom Anmeldebildschirm. Ändert jemand das Passwort, entfernt `praxisherz-konto --pruefen`
  (bei jedem Start über `praxisherz-vorbereiten`) Ablage und Hinweis. Bestehende VMs: unverändert (keine Ablage, nichts auf dem Blatt).
- **Fertige VM: Grafikkarte `vmvga` geht jetzt** (Synology VMM, Meldung des Nutzers 16.12.2026: Konsole fror ein): Kernel-Option `modprobe.blacklist=vmwgfx`
  in `/etc/default/grub.d/99-praxisherz.cfg`; die Konsole läuft über die einfache Grafik. `vga` geht weiter.
- **Fertige VM: QEMU-Gastagent und Hyper-V-Dienste** (Wunsch des Nutzers 17.12.2026) im Abbild: `qemu-guest-agent` (Synology VMM, Proxmox) und
  `linux-cloud-tools-virtual` (Hyper-V-Datenaustausch/KVP, für das VHDX-Abbild). Damit zeigen die Verwaltungen die IP, fahren die VM sauber herunter und
  können für Snapshots die Dateisysteme anhalten. Die übrigen Punkte oben gelten für OVA und Hyper-V gleich (gleiches Abbild).
- **Start-ISO:** Der erste Admin im Browser gilt auch dort (Basis). Das Ubuntu-Passwort wählt man bei der ISO selbst im Installationsprogramm; es steht
  daher nicht auf dem Schlüsselblatt.
- Anmeldebildschirm der VM: „im Browser öffnen und ersten Admin anlegen“.
- Tests `vm/tests/test_vm.py`, `tests/core/test_sicherung.py`. **Abbild hier nicht gebaut und nicht gestartet**; neue Abbilder entstehen aus `main`.

## 0.22.0-beta.345

- **Fertige VM und Start-ISO: Einrichtungsseite über die IP-Adresse ging nicht** (Meldung des Nutzers 17.12.2026, Synology VMM: „421 Misdirected Request“
  unter `https://<IP>`, der Adresse, die der Anmeldebildschirm nennt): `praxisherz-holen` übergab dem Installer nur `--name praxisherz`, die IP fehlte
  daher unter den Servernamen und nginx antwortete mit 421. Jetzt zuerst die IPv4-Adressen der VM (`ipv4_adressen` wie `hostname -I`, ohne 127.x und
  169.254.x, höchstens 5), dann der Name. Ändert sich die IP später (DHCP), gilt weiter 421: feste IP oder DHCP-Reservierung, sonst Einrichtung → Server
  bzw. `sudo praxisherz-servername setzen <IP> praxisherz`. Test `iso/tests/test_holen.py`. Nicht in einer VM gestartet; neue Abbilder entstehen aus `main`.
- **Hinweis Synology VMM:** Mit der Grafikkarte `vmvga` friert die Konsole beim Start ein (die VM läuft weiter); in VMM unter Bearbeiten → Andere → Grafikkarte
  `vga` wählen (nur Hinweis, keine Änderung am Abbild).

## 0.22.0-beta.344

- **Zwei weitere feste KI-Anbieter: STACKIT und noirdoc** (Auftrag des Nutzers 16.12.2026, nach seinem Preisvergleich von Anbietern mit Verschwiegenheit nach § 203 StGB):
  - **STACKIT AI Model Serving** (`ki.py` `ARTEN`/`FEST`, Adresse `https://api.openai-compat.model-serving.eu01.onstackit.cloud/v1`, Schlüssel = Auth-Token aus dem STACKIT-Portal). Vorschläge `KiSeite::STACKIT_TEXT` (Llama 3.3 70B = Vorgabe, gpt-oss 120B/20B, Qwen3-VL 235B), Empfehlung je Aufgabe in `PraxisherzModul::KI_EMPFEHLUNG['stackit']` (lang = gpt-oss 120B) und `kzf_live.EMPFEHLUNG`. STACKIT hat kein Modell für Sprache in Text – Aufnahmen weiter über Whisper in der Praxis oder einen zweiten Anbieter.
  - **noirdoc** (Adresse `https://api.noirdoc.de/v1`, Schlüssel beginnt mit „px-“): ohne vorgeschlagene Modelle; die Seite weist darauf hin, dass Ort und § 203 bei noirdoc je Modell gelten (Whisper über Azure laut noirdoc mit § 203-Vereinbarung, faster-whisper über Regolo ohne).
  - `KiSeite::ionosVorgaben` heißt jetzt `KiSeite::vorgaben` (Tabelle `VORGABEN` je Art), `core.js` belegt leere Modellfelder nach der Art und wechselt die Vorschlagsliste; AVV-Leiste und Suche kennen beide Namen.
  - **Nicht gegen den echten Dienst geprüft** (aus der Sitzung gesperrt); die Modellnamen bei STACKIT stammen aus deren Anleitungen und Preisliste, nicht aus der Liste der freigegebenen Modelle – bitte bei „Verbindung prüfen“ kontrollieren. Ob § 203 bei STACKIT für alle Modelle gilt, steht laut Anbieter in den allgemeinen Vertragsbedingungen; nicht am Vertragstext geprüft.

## 0.22.0-beta.343

- **Fertige VM (OVA) startet ohne Hänger und ohne Eingabe** (Meldung des Nutzers 16.12.2026: Start hing bei „cloud-init-main.service – Cloud-init: Single Process“, auch mit serieller Schnittstelle; Wunsch: „möglichst stabil ohne Nachfragen, egal ob serielle Schnittstelle“):
  - **Kein cloud-init mehr im Abbild** (`vm/bauen.sh`: `apt-get purge` von `cloud-init`/`cloud-init-base`, `/etc/cloud/cloud-init.disabled`; `vm/erststart/99-praxisherz.cfg` entfällt). Seine zwei Aufgaben übernimmt `praxisherz-vorbereiten.service` (`vm/erststart/vorbereiten.sh`, bei jedem Start vor SSH und Erststart, hält den Start nie auf): Wurzelpartition mit `growpart` und Dateisystem mit `resize2fs` vergrößern, fehlende SSH-Hostschlüssel mit `ssh-keygen -A` erzeugen.
  - **Netz:** `systemd-networkd-wait-online` wartet höchstens 30 s und auf irgendeine Karte (`--any`), statt bis zu 2 Minuten ohne DHCP.
  - **Keine serielle Konsole, auch nicht in GRUB** (`/etc/default/grub.d/99-praxisherz.cfg`: `GRUB_TERMINAL=console`, `console=tty1`); das GRUB-Menü steht 3 Sekunden für den Notfall. Der Bau bricht ab, wenn `grub.cfg` noch `ttyS0` oder eine serielle Ausgabe enthält.
  - **Keine Rückfragen:** `praxisherz-konto` setzt ein zufälliges erstes Passwort für `praxisadmin` (vier Gruppen zu vier Zeichen), läuft es ab (`passwd -e`, beim ersten Anmelden ändern) und zeigt es auf der ersten Konsole und am Anmeldebildschirm (`/etc/issue.d/praxisherz-passwort.issue`, 0600), bis es geändert ist. `praxisherz-holen --ohne-rueckfrage` (nur die VM) installiert eine nicht signierte Version mit Warnung, ohne „Trotzdem installieren? (j/n)“; die Start-ISO fragt weiter.
  - Tests `vm/tests/test_vm.py`. **Das Abbild wurde hier nicht gebaut und nicht gestartet**; neue Abbilder entstehen mit dem Workflow „VM“ aus `main`.

## 0.22.0-beta.342

- **Fertige VM (OVA) blieb beim Start hängen** (Meldung des Nutzers 16.12.2026: OVA mit 8 GB, Start erst bei 434 s, steht bei „Starting systemd-journald.service“): Das Ubuntu-Cloud-Abbild startet mit `console=ttyS0`; die OVA hat keine serielle Schnittstelle, VirtualBox/VMware werden dadurch extrem langsam oder hängen. `vm/bauen.sh` entfernt `console=ttyS0` aus den Grub-Einstellungen, ruft `update-grub` und bricht ab, wenn es danach noch in `grub.cfg` steht. Test `vm/tests/test_vm.py`. **Das Abbild wurde hier nicht gebaut und nicht gestartet** (Ubuntu-Cloud-Abbilder sind aus der Sitzung nicht erreichbar); neue Abbilder entstehen mit dem Workflow „VM“ aus `main`.

## 0.22.0-beta.341

- **„Akte öffnen“ hing nach mehreren schnellen Klicks** (Meldung des Nutzers 16.12.2026: die Aufrufdatei blieb in `C:\Praxisherz\GDT` liegen, weitere Aufrufe wirkten nicht, bis sie von Hand gelöscht wurde). **Agent 2.10.5:** liegt die vorige Aufrufdatei noch da, entfernt er sie zuerst (bis zu 1 s Versuche, falls T2med sie gerade geöffnet hat), wartet 0,5 s und legt die neue an – überschrieben bemerkte T2med die neue offenbar nicht. Zusätzlich räumt er Aufrufdateien weg, die länger als 30 s liegen (sonst öffnete T2med später noch einen alten Patienten). Beides steht im Protokoll des Agents (`starter.log`). Ergebnisdateien für T2med (`T2MD….gdt`) bleiben unberührt. Test `TestGDTAufrufHaengt`. Nicht unter Windows, nicht mit T2med, nicht auf der VM geprüft.

## 0.22.0-beta.340

- **Lange Titel per GDT nicht mehr abgeschnitten** (Meldung des Nutzers 16.12.2026: „FA Uro: TURP - Belastungsharninkontinenz Grad 1 - Beckenbode“): `PraxisherzGdt::senden` kürzte den Titel (6227, 6304) auf 60 Zeichen; jetzt `PraxisherzGdt::TITEL_MAX` = 160 (Benennungen in Dokumente bis 150). Test `tests/php/gdt.php`. Ob T2med bei 6304 eine eigene Grenze hat, ist nicht geprüft.

## 0.22.0-beta.339

- **GDT-Ergebnisse kamen nie beim Agent an** (Meldung des Nutzers 16.12.2026: Dokument per GDT „übergeben“, aber kein Eintrag in T2med; im Protokoll keine Zeile „gdt-ergebnis“): Der Webdienst der Basis (`praxisherz-core-php.service`, `ProtectSystem=strict`) durfte `/var/spool/praxisherz/arbeitsplatz` nur lesen. Die Basis übernimmt ein Ergebnis, indem sie die Datei löscht – das scheiterte still, die Datei blieb liegen und ging nie an den Agent. Jetzt `ReadWritePaths=… -/var/spool/praxisherz/arbeitsplatz` (wirkt nach dem Update, das `install.sh` ausführt). Liegengebliebene Ergebnisse (höchstens 7 Tage alt) gehen danach an ihren PC; ältere ohne festen PC an den nächsten Agent. Test `tests/core/test_installer.py`.
- **Nichts mehr still verwerfen:** `Arbeitsplaetze::gdtErgebnisse(…, $melden)` meldet nicht übernehmbare, verworfene, unlesbare, zu große und verfallene Ergebnisse; die Basis schreibt sie einmal je Datei als „gdt-ergebnis-fehler“ ins Protokoll (Einrichtung → Sicherheit → Protokoll), ebenso endgültig gescheiterte Rückmeldungen des Agents (`Arbeitsplaetze::ergebnis` liefert das). Test `tests/php/gdt.php`.
- **Agent 2.10.4:** schreibt jedes GDT-Ergebnis für T2med („geschrieben“, „belegt…“, Fehler) in sein Protokoll `starter.log` (ohne Patientendaten, „belegt“ nur bei Änderung).
- Nicht unter Windows, nicht mit T2med und nicht auf der VM geprüft.

## 0.22.0-beta.338

- **Aufgaben 0.1.0-beta.41 – Bereich je PC:** Eintrag „Neu in Praxisherz“ und Suchbegriff „Bereich je PC“ (`View::SUCHE_MODULE`). Sonst keine Änderung der Basis.

## 0.22.0-beta.337

- **Arbeitsplatz des Browsers automatisch über den Agent (Wunsch des Nutzers 16.12.2026: „automatische Erkennung einbauen, ersetzt das manuelle Abfragen“; Anlass: ein Dokument ging per GDT an einen falschen PC):** Bevor das Starterprogramm den Browser öffnet (Aufruf aus T2med, auch auf dem GDT-Weg, „Praxisherz öffnen“ am Symbol in der Taskleiste bzw. in der Menüleiste), holt es mit dem Starter-Schlüssel einen einmaligen Code für seinen PC (`POST /starter-arbeitsplatz`, `Arbeitsplaetze::koppelCode`: nur für einen verbundenen Agent und nur von dessen Adresse, 120 s) und öffnet zuerst `GET /arbeitsplatz/koppeln?code=&weiter=<Pfad mit #…>` (`Arbeitsplaetze::koppeln`: einmal, nur von der Adresse des Agents). Gilt der Code, merkt sich der Browser den Arbeitsplatz (Cookie `ph_platz`, ersetzt eine frühere Wahl, Protokoll „arbeitsplatz-erkannt“), dann geht es weiter zur eigentlichen Seite; sonst ohne Änderung weiter. Neuer Knopf „Diesen PC erkennen“ unter Mein Konto → Mein Arbeitsplatz (`praxisherz://?weiter=%2Fkonto%23arbeitsplatz`: das Starterprogramm öffnet die Seite neu, schon erkannt); die Auswahl von Hand steht nur noch eingeklappt als Notweg. Meldungen („Akte öffnen“, Erste Schritte, Einrichtung → T2med) verweisen auf den Weg über den Agent. Routen in `tests/php/routen_rollen.php`, Tests `tests/php/arbeitsplaetze.php`.
- **Agent 2.10.3:** `arbeitsplatzLink`/`browserOeffnen` (alle Stellen, die den Browser öffnen), `praxisherz://?weiter=<Pfad>` ohne Aktion öffnet diesen Pfad (nur Pfade auf dem Server). Ältere Server antworten nicht mit einem Code – dann öffnet der Agent den Link wie bisher. Test `TestArbeitsplatzLink`. **Nicht unter Windows/macOS, nicht mit echtem T2med und nicht auf der VM geprüft.**

## 0.22.0-beta.336

- **Verträge zur Auftragsverarbeitung (AVV) je Verbindung** (Wunsch des Nutzers 16.12.2026; drei Entwürfe gezeigt, gewählt Entwurf B mit „kein AVV nötig“ in Grün): Unter Einrichtung → Verbindungen trägt jede eingerichtete Verbindung unten an der Kachel (und oben in der geöffneten Verbindung) eine AVV-Leiste: „fehlt“ (gelb) mit runden Knöpfen PDF hochladen, als erledigt markieren (z. B. Vertrag auf Papier), ignorieren; „✓ hinterlegt“ mit Ansehen und Zurücksetzen; „✓ erledigt“, „ignoriert“; „✓ nicht nötig“ (grün) für Google-Öffnungszeiten, die Übersetzung auf diesem Server und Mailserver, KI oder Netzwerkspeicher im eigenen Netz (private Adressen, Namen ohne Punkt oder mit .local/.lan/.internal). Neu `core/php/Avv.php` (`bedarf`, `offen`, `setzen`, `zuruecksetzen`, `teil`, `datei`), Speicher `settings` `avv`, PDF in `<daten>/avv/<verbindung>.pdf` (0600, mit der Datensicherung), höchstens 10 MB, im Browser in Teilen zu 512 KB hochgeladen (die Basis nimmt keine Formular-Uploads und höchstens 1 MB je Anfrage; `core.js` `[data-avv-hochladen]`), Aktionen `avv-teil|avv-erledigt|avv-ignorieren|avv-zuruecksetzen`, Route `GET /verwaltung/verbindungen/avv?v=` (nur Admin, im Protokoll). Offene AVV als Punkt im Einrichtungs-Überblick („ignoriert“ zählt als erledigt). Keine Prüfung des Vertragsinhalts. Nicht im echten Browser mit großem PDF und nicht auf der VM geprüft.

## 0.22.0-beta.335

- Beschreibung der Datei `telefonbuch/index.sqlite` im Austauschordner `dokumente_telefon` (`docs/MODUL-SCHNITTSTELLE.md`) und Eintrag unter „Neu in Praxisherz“ zur Patientennummer aus dem Telefonbuch (Telefon beta.119, Dokumente beta.23).

## 0.22.0-beta.334

- **Import der GDT-Gerätedatei in T2med scheiterte mit „'gruppe': size must be between 0 and 16“** (Meldung des Nutzers 16.12.2026 bei Dokumente): Die eigene Gerätegruppe aus beta.332 war der ganze Gerätename. Jetzt „Praxisherz “ + Kürzel des Geräts (z. B. „Praxisherz PHDK“, höchstens 15 Zeichen, je Gerät eindeutig; Test). Import in T2med weiter nicht geprüft.

## 0.22.0-beta.333

- **Monatsgrenzen für SMS, Briefe und KI mit Warnung per E-Mail** (Wunsch des Nutzers 16.12.2026; keine Entwürfe gezeigt): Einrichtung → Verbindungen → Monatsgrenzen (`?v=grenzen`, `Web::grenzenAbschnitt`, `Connections::saveGrenzen|verbrauch`, root `grenzen.py`, Aktion `grenzen`). 0 = ohne Grenze. Gezählt je Kalendermonat: SMS der Module im Nachrichten-Ausgang (`nachrichten.py`, `STATE/monat.json`; Anmeldecodes der Basis zählen nie und werden nie gesperrt), KI-Anfragen aller Anbieter im KI-Dienst (`ki.monat_zaehlen`, `ki.json` mit `grenze`), Briefe in der Kasse (beta.138, Grenze kommt mit der Verbindung `letterxpress`). An der Grenze wird bis zum Monatsende nichts mehr verschickt, die Module arbeiten ohne den Dienst weiter (KI-Aufträge enden mit „Monatsgrenze … erreicht“, nicht mit „beschäftigt“). Warn-E-Mail ab dem eingestellten Anteil (Vorgabe 80 %) und bei 100 %, je Monat und Stufe einmal, ohne Empfänger, Inhalte oder Patientendaten; SMS und KI schickt `nachrichten.py`, Briefe die Kasse. Nicht mit echtem SMS-, Mail- oder KI-Dienst und nicht auf der VM geprüft.
- **Langer API-Schlüssel bei IONOS** (Meldung des Nutzers 16.12.2026: „API-Schlüssel: nur Buchstaben, Ziffern und - _ .“): IONOS-Tokens sind über 1000 Zeichen lang; erlaubt waren 300 (Formular schnitt bei 320 ab). Jetzt bis 4096 Zeichen, dazu + / =; Leerzeichen, Zeilenumbrüche und ein mitkopiertes „Bearer“ werden entfernt; zu lange Schlüssel melden die Länge. Test `test_langer_ionos_token`.

## 0.22.0-beta.332

- **GDT-Gerätedateien mit eigener Gerätegruppe:** T2med lehnte den Import eines zweiten Praxisherz-Geräts ab („An dieser Station ist bereits ein Gerät für die Gerätegruppe ‚Praxisherz‘ eingerichtet worden“, Meldung des Nutzers 16.12.2026). `T2medZugang::geraetDatei` setzt `gruppe` jetzt auf den Namen des Geräts. Bereits importierte Geräte behalten ihre Gruppe; der Import der übrigen sollte jetzt gehen. Nicht mit T2med geprüft.
- **Modell je Aufgabe bei IONOS** (Wahl des Nutzers 16.12.2026): Modulhilfe `PraxisherzModul::KI_EMPFEHLUNG` (ionos: kurz = Mistral Small 24B, lang = Llama 3.3 70B, gespraech = Mistral Small 24B, ton = Whisper large v3), `kiEmpfehlung`, `kiModell` (eigenes Modell vor Empfehlung, sonst '' = Modell des Anbieters), `KI_VORSCHLAEGE` (= `KiSeite::IONOS_TEXT|IONOS_TON`, Test), `kiVorschlagsliste`, `kiLeerText`. Genutzt von Telefon beta.118 und Dokumente beta.22 (mit `method_exists`, ältere Basis = wie bisher). core_api unverändert.

## 0.22.0-beta.331

- **KI-Dienst ausgelastet (HTTP 429/529):** `ki.py` wartet nach der Vorgabe „Retry-After“ (sonst kurz) und fragt bis zu `WIEDERHOLEN` = 3-mal erneut, höchstens `WARTEN_MAX` = 20 s bzw. ein Drittel der Zeit des Auftrags (eilige Aufträge am Telefon warten also kaum). Bleibt der Dienst ausgelastet, bekommt das Modul eine Meldung mit „beschäftigt“ (= später erneut, kein Fehlversuch). Anlass: Grenzen von IONOS (5 Anfragen je Sekunde und Modell). Nicht gegen echtes IONOS geprüft.
- Einrichtung → Verbindungen → KI: Hinweis unter dem Schlüsselfeld, dass bei IONOS der Token-Wert gehört, nicht die Token-ID (Frage des Nutzers 16.12.2026).

## 0.22.0-beta.330

- **IONOS-Modelle vorbelegt** (Wunsch des Nutzers 16.12.2026): Einrichtung → Verbindungen → KI schlägt bei IONOS eine Auswahl vor (`KiSeite::IONOS_TEXT`: `mistralai/Mistral-Small-24B-Instruct` = Vorgabe, `meta-llama/Llama-3.3-70B-Instruct`, `Qwen/Qwen3.5-397B-A17B`, `Qwen/Qwen3.5-9B`; `KiSeite::IONOS_TON`: `openai/whisper-large-v3`), als Vorschlagsliste (`datalist`, eigener Eintrag bleibt möglich). Wahl „IONOS“ füllt leere Felder (`core.js`), leere Felder bekommen beim Speichern die Vorgaben (`KiSeite::ionosVorgaben`). Bewusst nicht vorgeschlagen: Code-, Bild-, OCR-, Embedding- und Reasoning-Modelle. Nur die Schreibweise `Qwen/Qwen3.5-397B-A17B` hat der Nutzer bestätigt; die anderen Namen folgen demselben Muster „Hersteller/Modell“ und sind **nicht gegen IONOS geprüft** (mit „Prüfen“ beim Anbieter testen).

## 0.22.0-beta.329

- Test `test_hilfe_vom_autoloader` in `tests/php/gdt.php`: Die Autoloader von Fragebogen, Signatur, Sono, Telefon, Dokumente und Kasse müssen die Modulhilfe laden (GDT-Starter scheiterte sonst mit HTTP 500, Meldung des Nutzers 16.12.2026). Behoben in Fragebogen beta.73, Signatur beta.92, Sono beta.40, Telefon beta.117, Dokumente beta.21, Kasse beta.137.

## 0.22.0-beta.328

- **Einstiege „Akteneintrag aus Telefon“ und „Sono: Archiv des Patienten“ auch für FHIR entfernt** (Wunsch des Nutzers 16.12.2026). Damit entfällt die Sonderliste `T2medZugang::OHNE_GERAET` wieder. In T2med die Aktionen `telefon` und `sono-archiv` (Drittanbieter-Eintrag) bzw. die GDT-Geräte PHTF und PHSA löschen.

## 0.22.0-beta.327

- **Agent 2.10.2:** Falsche GDT-Einträge in `client.json` (die vertauschten Namen, die Agent 2.10.0 gespeichert hat, z. B. `T2MDPHFB.gdt`) lässt der Agent jetzt weg, statt die ganze Datei abzulehnen („ungültiger GDT-Eintrag“; Meldung des Nutzers 16.12.2026). Danach holt er den richtigen Sollzustand. PCs, auf denen 2.10.1 schon hängt, bekommen das Update nicht von selbst: dort `Praxisherz-Setup.exe` erneut ausführen oder den Abschnitt „gdt“ aus `C:\ProgramData\Praxisherz\client.json` löschen.
- Nicht unter Windows geprüft.

## 0.22.0-beta.326

- **Weniger GDT-Geräte (Wunsch des Nutzers 16.12.2026):** Für „Akteneintrag aus Telefon“ und „Sono: Archiv des Patienten“ gibt es kein eigenes GDT-Gerät mehr (`T2medZugang::OHNE_GERAET`). Akteneinträge des Telefons gehen ohne Auftrag über das Gerät „SMS an Patienten“ zurück (`T2MDPHTS.gdt`); das Archiv öffnet Sono vom Gerät „Sono“ aus. Die beiden Geräte können in T2med entfernt werden; die Aufrufe über FHIR bleiben.
- Nicht mit T2med, nicht unter Windows, nicht auf der VM geprüft.

## 0.22.0-beta.325

- **GDT ohne Auftrag an den richtigen PC (Wunsch des Nutzers 16.12.2026: in T2med „Annahme ohne Messauftrag“, Dokumente aus Praxisherz bei
  Telefonbuch-Patienten direkt an T2med):** `PraxisherzGdt::senden` nimmt ohne Angabe den Arbeitsplatz der Person, die gerade arbeitet
  (`PraxisherzModul::arbeitsplatz()`); nur im Hintergrund (ohne Seitenaufruf) geht das Ergebnis an den nächsten Agent. Die Gerätedateien hatten
  `annahmeOhneMessauftrag` schon an. Ohne Auftrag senden nach Patientennummer: Dokumente, Telefon, Signatur, Sono, Fragebogen und jetzt auch die
  Kasse (Kasse 2.3.4-beta.135). Nicht mit T2med geprüft.

## 0.22.0-beta.324

- **Start-ISO: Lizenzschlüssel im Browser (Wunsch des Nutzers 16.12.2026), wie bei der fertigen VM:** `iso.yml` holt die neueste Basis
  (`vm/basis_holen.py`), `iso/bauen.sh` legt sie mit `BASIS_ORDNER` nach `/praxisherz/basis` auf die ISO (rund 30 MB mehr). Ein `late-command` der
  Installation kopiert sie vom Startmedium (Bezeichnung CIDATA, sonst `/dev/sr0|sr1`) nach `/usr/share/praxisherz-iso/basis`; die Erstinstallation
  läuft mit `--lokal` ohne Download und ohne Schlüssel. Findet sie die Basis nicht, fragt sie wie früher am Bildschirm. `iso.yml` baut auch nach jedem
  Release-Lauf `core-v…` neu. **Nicht gebootet**; ob das Startmedium während der Installation (Laden von Ubuntu über `iso-url`) noch eingehängt werden
  kann, ist nicht geprüft.

## 0.22.0-beta.323

- **GDT: Dateinamen waren vertauscht (Meldung des Nutzers mit einem echten Auftrag aus T2med):** T2med schreibt den Auftrag nach dem GDT-Schema
  Empfänger + Absender als `<Kürzel>T2MD.gdt` (z. B. `PHFBT2MD.gdt`, in der Gerätedatei „Exportdatei“), das Ergebnis heißt `T2MD<Kürzel>.gdt`
  („Importdatei“). Agent 2.10.0 suchte `T2MD<Kürzel>.gdt` und fand den Auftrag nie. Jetzt Agent **2.10.1** (holt sich der PC selbst), Sollzustand und
  Ergebnisse mit den richtigen Namen; Ergebnisse bekommen erst Agents ab 2.10.1. Die Gerätedateien bleiben gleich (nicht neu importieren).
- Geprüft mit dem echten Auftrag (Satz 6302, Zeichensatz 3): Patient, Geburtsdatum, Telefon und E-Mail werden gelesen. Rückweg (6310 mit PDF)
  weiter nicht mit T2med geprüft, Agent nicht unter Windows.

## 0.22.0-beta.322

- **Fertige VM: Lizenzschlüssel im Browser statt beim ersten Start (Wunsch des Nutzers 16.12.2026).** Die OVA/VHDX bringt die neueste Basis
  mit (`vm/basis_holen.py` im Workflow `vm.yml`, `BASIS_ORDNER` in `vm/bauen.sh` → `/usr/share/praxisherz-iso/basis`). Der erste Start fragt nur noch
  das Wartungspasswort und installiert daraus ohne Download (`holen.py --lokal`; Prüfsumme und Signatur wie beim Download, unsigniert weiter nur nach
  Warnung und Rückfrage). Den Schlüssel trägt die Praxis danach unter Einrichtung → Lizenz ein (21 Tage Frist, Hinweis auf jeder Seite). Die
  mitgelieferten Dateien werden nach der Installation gelöscht. `vm.yml` baut zusätzlich nach jedem Release-Lauf eines Tags `core-v…` neu.
  **Hinweis:** Die öffentlich ladbare VM enthält damit Praxisherz selbst (bisher nur das Erststart-Programm); genutzt werden darf es weiter nur mit Schlüssel.
- **Erststart zeigte nach dem Schlüssel nichts mehr an (Meldung des Nutzers):** Warnungen und Fehler gingen über das Systemprotokoll auf die Konsole
  und kamen erst nach der Rückfrage „Trotzdem installieren? (j/n)“ an – die Frage war verdeckt, der Server wartete still. Jetzt `StandardError=tty`
  (VM und Start-ISO), Fortschritt am Bildschirm (Suchen, Download mit Prozent, Prüfen, Installation), bei Fehlern Hinweis auf den neuen Versuch und das Protokoll.
- Start-ISO fragt den Schlüssel weiter beim ersten Start (sie lädt Praxisherz erst dann). Nicht in einer echten VM und nicht im Workflow geprüft
  (der Bau läuft nur aus `main`).

## 0.22.0-beta.321

- **GDT-Weg in den Modulen (Schritt 2 von „Zugang je Modul“, Auftrag des Nutzers 16.12.2026):** Modulhilfe `\PraxisherzGdt` (**core_api 9**):
  Auftrag von T2med (Satz 6302, Zeichensatz nach 9206) lesen, Kontext `gdt-<32 Hex>` 24 Stunden merken, Ergebnis an den Auftrag (`ablegen`) oder ohne
  Auftrag nach Patientennummer (`senden`) als Datei in `/var/spool/praxisherz/arbeitsplatz/<modul>/gdt-<id>.json` (Ordner legt `verbindungen.py` bei
  Weg GDT an, `t2med_zugang.ordner`). Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`. Angepasst: Kasse, Signatur, Sono, Fragebogen, Telefon, Dokumente.
- Hinweg: Der Agent (**2.10.0**) schaut im Prozess des Symbols jede Sekunde in `C:\Praxisherz\GDT` nach `T2MD<Kürzel>.gdt`, nimmt die Datei, schickt sie
  mit Kopf `X-Praxisherz-Weg: gdt` an `/starter/<modul>` und öffnet den Link (unter macOS beim Abfragen des Symbols, zusätzlich `--gdt`). Die Zuordnung
  Datei → Aktion kommt im Sollzustand (`gdt.geraete`). `/_starter-pruefen/<modul>` lässt GDT-Aufrufe nur bei Weg GDT zu, FHIR-Aufrufe nur mit Aufruf.
- Rückweg: Beim Abruf eines Agents ab 2.10.0 baut die Basis aus der Ergebnisdatei den Satz 6310 (CP-1252, Befundzeilen 6220, PDF über 6302–6305,
  `T2medZugang::ergebnisAuftrag`) als Auftrag `gdt2`; der Agent schreibt PDF und `<Kürzel>T2MD.gdt`. Liegt die vorige Datei noch, wartet der Auftrag
  und kommt nach 30 Sekunden wieder (höchstens einen Tag). Ergebnisse mit Arbeitsplatz gehen nur dorthin, sonst an den nächsten Agent.
- Gerätedateien: „Alle Gerätedateien (ZIP)“ unter Einrichtung → T2med → Zugang je Modul (`GET /verwaltung/t2med/gdt/alle.zip`).
- Modul-Dienste (PHP und die Hintergrunddienste von Kasse, Signatur, Fragebogen, Dokumente) dürfen in ihren Ergebnisordner schreiben.
- **Nicht geprüft:** Import der Gerätedateien in T2med, Annahme der Sätze 6310 mit PDF, die Feldkennungen für Telefon/E-Mail (3618, 3626, 3619),
  Agent unter Windows und macOS, VM. Nach dem Update `install.sh` nicht nötig; Modul-Dienste werden beim Modul-Update neu geschrieben.

## 0.22.0-beta.320

- **Zugang je Modul zu T2med (Wunsch des Nutzers 16.12.2026, Entwurf A):** neuer Reiter Einrichtung → T2med → „Zugang je Modul“ (`T2medZugang`,
  `Web::t2medZugangTeil`). Je Modul genau ein Weg, hin und zurück: FHIR (mit Aufruf und/oder ohne Aufruf) oder GDT. „Ohne Aufruf“ nur mit Datum
  der Freigabe durch T2med für dieses Modul (Vorgabe von T2med 15.12.2026); ohne Freigabe bekommt kein Modul mehr das Zugangstoken des Device Flow
  (bisher bekamen es alle Module mit `t2med_geraet`, eingeschaltet wurde nur im Modul). Gespeichert und verteilt im root-Dienst
  (`verbindungen.py`, Aktion `t2med-zugang`, `zugang_von`, `set_zugang`); Module bekommen `t2med_zugang`, bei GDT keine FHIR-Zugangsdaten.
- Aufruf aus T2med je Modul abschaltbar: nginx prüft `/starter/<modul>` über `/_starter-pruefen/<modul>` (403, wenn der Aufruf aus ist),
  Sollzustand und Arbeitsplatz-Paket ohne die Aktionen solcher Module. Nach dem Update `install.sh` nicht nötig; nginx schreibt die Basis selbst neu.
- **GDT-Gerätedateien zum Import in T2med:** `GET /verwaltung/t2med/gdt/<aktion>.json` im Aufbau der Exporte aus der Geräteverwaltung von T2med
  (je Einstieg ein Gerät; GDT-ID `PRAXHZ<xx>`, Kürzel `PH<xx>`, Dateien `T2MDPH<xx>.gdt`/`PH<xx>T2MD.gdt`, Ordner `C:\Praxisherz\GDT`, Satzart 6302,
  „Programm läuft eigenständig“, Annahme ohne Messauftrag, Informationstyp Befund bzw. Sonographie). Feldwerte aus drei Exporten und Bildern des
  Nutzers abgelesen; **der Import in T2med ist nicht geprüft**. Der GDT-Weg in den Modulen (Auftrag lesen, Ergebnis zurück) folgt.
- Nicht auf der VM, nicht mit echtem T2med geprüft.

## 0.22.0-beta.319

- Aufgaben 0.1.0-beta.40 (Wochenraster, Zeitfenster, Pflicht/optional): Test `modules/tasks/tests/einteilung.php` in `tests/run-all.sh`, Suchziele
  Wochenraster, Neue Aufgabe und Zeitfenster in der Seitenleiste, „Neu in Praxisherz“. Sonst keine Änderung an der Basis.

## 0.22.0-beta.318

- **Deep Link mit `${fhirBasisUrl}` (kleines f):** T2med setzt nur diese Schreibweise ein; mit `${FHIRBasisUrl}` aus dem Integrationsleitfaden bleibt der Platzhalter stehen und T2med meldet „Der Drittanbieter … konnte nicht aufgerufen werden“ (am T2med-Demo geprüft). Die angezeigten Deep Links und Hilfetexte schreiben jetzt `fhirBasisUrl`; der Starter versteht weiter beide Schreibweisen.

## 0.22.0-beta.317

- **Module einzeln aktualisierbar:** Beim Update eines Moduls prüft die Basis alle installierten Module. Noch nicht aktualisierte Module mit Einstiegen im früheren Format (`schema`) brachen dabei das Update ab („starters[…].schema: gibt es nicht mehr“). Solche Einträge gelten jetzt einfach nicht mehr; das jeweilige Modul bekommt seine Einstiege mit dem eigenen Update.
- **Agent 2.9.1:** Agent 2.9.0 verband sich nicht mehr, solange am PC noch die `client.json` eines älteren Pakets lag (Meldung „keine Aktionen für T2med“), und holte deshalb nie die neue Zuordnung. Jetzt verbindet er sich auch ohne Aktionen und schreibt sie mit dem Sollzustand. PCs, die schon auf 2.9.0 stehen, brauchen einmal das Setup von Praxis → Arbeitsplätze. Nur mit Tests geprüft.

## 0.22.0-beta.316

- **Ein Aufruf aus T2med für ganz Praxisherz (Rückmeldung von T2med vom 15.12.2026):** T2med ruft nur noch `praxisherz://` auf; welches Modul
  und welche Funktion, sagt der Parameter `aktion` (z. B. `praxisherz://?aktion=sono-archiv&kontextId=${kontextId}&FHIRBasisUrl=${FHIRBasisUrl}&oAuthToken=${oAuthToken}`).
  Ohne `aktion` öffnet sich die Startseite. `module.toml`: `[[starters]] aktion = "<modul-id>[-name]"` statt `schema`. Seite T2med → Drittanbieter-Anbindung
  zeigt den Deep Link für den einen Eintrag „Praxisherz“ und die Liste der Aktionen; frühere Einträge je Modul in T2med entfernen.
- **Agent 2.9.0:** `client.json` und Sollzustand mit `aktionen`; registriert nur `praxisherz` und entfernt unter Windows die früheren `praxisherz-…`-Adressen.
  Platzhalter `FHIRBasisUrl`/`kontextId`/`oAuthToken` werden ohne Rücksicht auf Groß- und Kleinschreibung gelesen. Neues Paket bzw. Agent-Update nötig.
- Hinweis zum API-Schlüssel: gilt für eine T2med-Version; der Demo-Schlüssel ist nie für den Praxisbetrieb.
- Nur mit Tests geprüft, nicht mit echtem T2med, nicht unter Windows/macOS und nicht auf der VM.
- „Neu in Praxisherz“: ein Eintrag „Praxisherz“ in T2med für alle Module.

## 0.22.0-beta.315

- **Patientenkarte einheitlich nach Quelle (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** `PraxisherzModul::patientKarte` bzw.
  `Praxisherz.patientKarte` mit `quelle` telefonbuch|hand: T2med rot mit Herz, Telefonbuch blau mit Buch (`.pk-marke.buch`), von Hand grau; mit
  Patientennummer steht „Akte öffnen“ klein im linken Feld, Klick auf Feld oder Name öffnet die Akte. Die leere Karte der Patientenwahl zeigt eine Lupe.
  `core.css?v=91`, `core.js?v=41`. Regeln in `docs/MODUL-GESTALTUNG.md`. Angepasst: Kasse beta.130, Signatur beta.89, Sono beta.35, Fragebogen beta.70
  (Scores), Telefon beta.112, Dokumente beta.19. Nur mit Tests und in der Vorschau geprüft, nicht mit echtem T2med und nicht auf der VM.
- „Neu in Praxisherz“: einheitliche Patientenkarte.

## 0.22.0-beta.314

- **Gemeinsames Suchfeld für Patienten aus dem Telefonbuch (Wunsch des Nutzers 14.12.2026):** `Praxisherz.telefonbuchSuche(feld, {waehlen, ohne, nichts,
  leer, pfad, nach, liste})` in `core.js` (`?v=40`): ein Feld für Namensteile, Geburtsdatum und Patientennummer, Treffer ohne Telefonnummern, Pfeiltasten
  und Enter. Genutzt von `Praxisherz.patientWahl`, Dokumente (beta.17) und Telefon-Anliegen (beta.111). Regeln zentral in `docs/MODUL-GESTALTUNG.md`
  („Patient wählen – gemeinsame Regeln“).
- Meldungen nach einem Knopfdruck: ein Kasten mit `data-meldung-hier` nimmt die Meldung an seinem Ende auf (`meldungNahe` in `core.js`).
- „Neu in Praxisherz“: Patient zum Telefon-Anliegen wählen; Warteschlange auf der Startseite des Telefons an- und abmelden.

## 0.22.0-beta.313

- Suche der Seitenleiste: „Klingeln gleichzeitig oder nacheinander“ führt zur neuen Karte auf der Seite Rufgruppen des Telefons (Telefon 0.1.0-beta.110).
- „Neu in Praxisherz“: Telefone klingeln gleichzeitig oder nacheinander; Zustand der Telefone auf der Startseite des Telefons behoben.

## 0.22.0-beta.312

- **Anruf am Arbeitsplatz: Akte öffnen (Wunsch des Nutzers 14.12.2026; keine Entwürfe gezeigt):** Neue Verbindung `arbeitsplatz` für Module
  (`manifest.CONNECTIONS`): `verbindungen.distribute` legt `/var/spool/praxisherz/arbeitsplatz/<modul>` an (Besitzer Modul, Gruppe ph-core, 2770) und
  nennt ihn als `arbeitsplatz.ordner`. Das Modul legt dort `<Arbeitsplatz>.json` ab (Format in `docs/MODUL-SCHNITTSTELLE.md`);
  `Arbeitsplaetze::anruf` liest die Datei bei jeder Abfrage des Agents, prüft jedes Feld (höchstens `ANRUF_MAX` = 3 Patienten, Frist höchstens 1 h)
  und gibt `anruf` {kennung, titel, patienten [{text, gdt}]} an `/agent/abholen` – den GDT-Satz baut die Basis (`Arbeitsplaetze::gdt`).
  `open_basedir` der Basis um `/var/spool/praxisherz/arbeitsplatz/` ergänzt (**nach dem Update `sudo bash installer/install.sh`**).
- **Agent 2.8.4:** `anruf.go` übernimmt die Meldung, schreibt für das Symbol `anruf.json` (nur Kennung und Anzeigetexte, nie GDT) und öffnet nach
  einem Klick (`anstoss/akte`) die Akte des gewählten Patienten wie „Akte öffnen“; ein später Klick wirkt bis 2 Minuten nach dem Anruf.
  Unter Windows zeigt `anruf_windows.go` rechts unten über der Uhr ein kleines Fenster „Anruf – Praxisherz“ mit je einem Knopf „Akte öffnen: …“
  und „Schließen“; es nimmt der laufenden Arbeit nicht den Fokus und verschwindet, wenn der Anruf endet. macOS und Linux zeigen (noch) nichts an.
- Tests: `tests/php/arbeitsplaetze.php`, `tests/core/test_arbeitsplatz_verbindung.py`, `core/client/starter/anruf_test.go`. **Nicht unter Windows,
  nicht mit echtem Telefon, nicht auf der VM geprüft.**

## 0.22.0-beta.311

- **Begleitend zu Fragebogen 0.1.0-beta.69, Briefkasten 0.1.0-beta.15 und Personal 0.1.0-beta.56 (Lehrpraxis nur mit E-Mail-Adresse, Anschrift):**
  Beschreibung des Austauschordners `fragebogen_personal` (Feld `adresse`, `ohne_geb`) in `docs/MODUL-SCHNITTSTELLE.md`, Eintrag unter „Neu in
  Praxisherz“. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.310

- **Begleitend zu Personal 0.1.0-beta.55 und Homepage 0.1.0-beta.44 (Stellen und Bewerbungen):** Eintrag unter „Neu in Praxisherz“, Suchwörter in der
  Seitenleiste, Beschreibung des Austauschordners `homepage_personal` in `docs/MODUL-SCHNITTSTELLE.md`, neue Tests in `tests/run-all.sh`.
  Das nachgebaute WordPress der Tests zerlegt Anweisungen jetzt zeichenweise (große Teile der Bewerbungen). Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.309

- **Begleitend zu Personal 0.1.0-beta.54, Signatur 0.1.0-beta.88 und Fragebogen 0.1.0-beta.68:** Eintrag unter „Neu in Praxisherz“, Suchwörter
  in der Seitenleiste (Schweigepflicht, Praktikanten im Urlaubsplan), Beschreibung des Austauschordners `personal_signatur` in
  `docs/MODUL-SCHNITTSTELLE.md`. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.308

- **Begleitend zu Personal 0.1.0-beta.53 und Fragebogen 0.1.0-beta.67:** Eintrag unter „Neu in Praxisherz“, Beschreibung des Austauschordners
  `fragebogen_personal` in `docs/MODUL-SCHNITTSTELLE.md`. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.307

- **Begleitend zu Personal 0.1.0-beta.52:** Eintrag unter „Neu in Praxisherz“ und in der Suche der Seitenleiste (Lehrpraxis), Beispieldaten der
  Vorschau. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.306

- **Begleitend zu Personal 0.1.0-beta.51 und Homepage 0.1.0-beta.43:** Einträge unter „Neu in Praxisherz“ und in der Suche der Seitenleiste
  (Protokoll und Rohbuchungen der Zeiterfassung, Liste der Praxisurlaube). Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.305

- **Seitenleiste überall gleich breit (Meldung des Nutzers 13.12.2026: in Dokumente schmäler):** Die Leiste wuchs bisher nur, wenn der
  Inhalt seine Höchstbreite erreicht hatte; neben dem breiteren Posteingang der Dokumente (bis 1900 px) blieb sie deshalb bei Fenstern von
  etwa 1650 bis 2150 px bei 241 statt 260 px. Jetzt hat `aside.side` in `core.css` eine feste Breite von 260 px, der Inhalt nimmt den Rest
  (`core.css?v=90`). Mit Chromium in der Vorschau bei 390–2400 px gemessen; nicht auf der VM geprüft.

## 0.22.0-beta.304

- **Bilder der Online-Anfrage (Wunsch des Nutzers 13.12.2026):** neue Bilder `homepage-anfrage` (Fenster der Online-Anfrage auf einer erfundenen
  Praxis-Homepage, gerendert mit dem Plugin und dem nachgebauten WordPress der Tests, deutsches Datumsformat) und `telefon-anfrage` (wie sie im Modul Telefon
  ankommt). Die Vorschau-Daten des Telefons enthalten dafür eine Online-Anfrage mit zwei Anliegen (ohne „Anruf von“). README „So sieht es aus“ ergänzt;
  der Browser-Test zählt die zusätzliche Anfrage mit. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.303

- **Begleitend zu Dokumente 0.1.0-beta.14:** Eintrag unter „Neu in Praxisherz“. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.302

- **Begleitend zu Dokumente 0.1.0-beta.13 und Homepage 0.1.0-beta.41:** Eintrag unter „Neu in Praxisherz“, Suchziel „Dokument
  fotografieren“, Vorschau-Daten. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.301

- **Begleitend zu Dokumente 0.1.0-beta.12 und Personal 0.1.0-beta.50:** Eintrag unter „Neu in Praxisherz“, Suchziele „Vertretung beim
  Vidieren“ und „Wiedervorlage“, Beschreibung des Austauschordners `dokumente_personal` in `docs/MODUL-SCHNITTSTELLE.md`, Ausnahme für
  die Markierung der Fundstellen in `tests/core/test_symbole.py`, Vorschau-Daten. Keine Änderung am Verhalten der Basis.

## 0.22.0-beta.300

- **Ausschlussliste der Module verkürzt (Auftrag des Nutzers 12.12.2026, nachdem er die alten GitHub-Releases und Tags `fax-v…` und
  `unterschrift-v…` gelöscht hat; `sumup-v…` gab es auch nicht mehr):** `module.EXCLUDED` enthält nur noch `beispiel` (Testvorlage, nie
  installierbar). Test in `tests/core/test_module.py`. Nicht auf der VM geprüft.

## 0.22.0-beta.299

- **Begleitänderung zu Dokumente 0.1.0-beta.11 (Leseansicht mit Lesemodus):** Eintrag unter „Neu in Praxisherz“, Gestaltungsregel
  (Leseseiten dürfen breiter als 1400 px sein), Versionstabelle im README, Bilder. Am Code der Basis ändert sich nichts.

## 0.22.0-beta.298

- **Verständliche Fehler der Sicherung (Meldung des Nutzers 12.12.2026: nach einem Klick unter Sicherung stand nur „restic forget: sftp:…“).**
  Bisher zeigte die Oberfläche die letzte Zeile der Ausgabe von restic; bei „kein Sicherungsarchiv am Ziel“ steht dort nur die Adresse.
  Jetzt nennt `sicherung._restic_grund` bekannte Fälle in Worten (keine Sicherung am Ziel, gesperrt, Passwort passt nicht, keine
  Berechtigung, Ziel nicht erreichbar) und sonst die Zeile mit „Fatal:“. Test in `tests/core/test_sicherung.py`. Die Ursache beim Nutzer ist
  damit noch nicht geklärt; nicht auf der VM geprüft.

## 0.22.0-beta.297

- **Begleitänderung zu Dokumente 0.1.0-beta.10 und Telefon 0.1.0-beta.105 (zehn Verbesserungen im Posteingang):** Suche der Seitenleiste
  kennt „Regeln und Gelerntes“ und „Auswertung“, Eintrag unter „Neu in Praxisherz“, Versionstabelle im README, Vorschau-Daten. Am Code
  der Basis ändert sich sonst nichts.

## 0.22.0-beta.296

- **Schnittstellenbeschreibung nachgezogen (Auftrag des Nutzers 12.12.2026, weitere Übergänge entfernt):** `docs/MODUL-SCHNITTSTELLE.md` nennt keine
  Annahme alter Pakete mehr (Fragebogen/Bewertung/Online-Anfrage ohne alten geheimen Teil, Online-Anfrage nur mit `anliegen`) und keine
  Klartext-Übergabe Signatur → Kasse mehr. Am Code der Basis ändert sich nichts. Zugehörig: Homepage 0.1.0-beta.40, Fragebogen 0.1.0-beta.65,
  Personal 0.1.0-beta.49, Sono 0.1.0-beta.34, Kasse 2.3.4-beta.129.

## 0.22.0-beta.295

- **Gleichzeitige Anfragen je KI-Anbieter (Auftrag des Nutzers 12.12.2026: „lasse die zahl der ki slots für die einzelnen ki anbindungen
  festlegen, wenn extern dann können ja mehrere anfragen parallel erfolgen“; keine Entwürfe gezeigt).** Einrichtung → Verbindungen →
  KI-Anbieter: Feld „Gleichzeitige Anfragen (1 bis 8)“ je Anbieter, Vorgabe 1. Der Dienst `praxisherz-ki` arbeitet je Anbieter so viele
  Aufträge gleichzeitig ab (`ki.Verteiler`, `ki.plaetze`); verschiedene Anbieter laufen unabhängig voneinander. Module sehen die Zahl
  als `plaetze` in der Anbieterliste (`PraxisherzModul::kiAnbieter()`); `core_api` bleibt 8 (nur ein zusätzliches Feld).
- **Eilige Aufträge:** Aufträge, deren Name mit `eil-` beginnt (Telefon: Gespräch mit der KI), kommen vor allen anderen, haben kurze
  Fristen (Text 25 s, Ton 20 s; älter als 20 s = verworfen), werden getrennt gezählt (3000 je Stunde) und halten danach 20 s einen
  Platz des Anbieters frei – bei nur einem Platz warten andere Aufträge so lange. Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`.
- Tests `tests/core/test_ablage.py` (Klasse `Ki`). Nicht mit echtem KI-Dienst, nicht auf der VM geprüft.

## 0.22.0-beta.294

- **KI liest Dokumente bei OpenAI wieder (Meldung des Nutzers 12.12.2026: „HTTP 400: Response input messages must contain the word 'json' …“).**
  OpenAI nimmt die Vorgabe „Antwort als JSON-Objekt“ nur an, wenn das Wort „JSON“ im Text der Anfrage steht; die Anweisung allein zählt
  dafür nicht. `ki.py` stellt dem Text bei solchen Aufträgen deshalb einen Satz voran (`JSON_HINWEIS`) und fragt nach einer Ablehnung mit
  HTTP 400 einmal ohne die Vorgabe (wie schon bei anderen Anbietern). Test in `tests/core/test_ablage.py`. Nicht gegen echtes OpenAI geprüft
  (aus der Sitzung gesperrt).

## 0.22.0-beta.293

- **Begleitänderung zu Dokumente 0.1.0-beta.9 (E-Mail und KIM als Eingang):** Suche der Seitenleiste kennt „E-Mail und KIM“ (Wörter
  Postfach, IMAP, POP3, eFax, KIM, Clientmodul, kv.dox), Eintrag unter „Neu in Praxisherz“, Versionstabelle im README, Testlauf
  (`tests/run-all.sh`) um die beiden neuen Tests des Moduls ergänzt. Am Code der Basis ändert sich sonst nichts.

## 0.22.0-beta.292

- **Umzugscode entfernt (Auftrag des Nutzers 12.12.2026: „den Umzugcode löschen, verschlanke auch vorherige passagere Umzugsfunktionen,
  es gibt nur meine aktuelle Installation“).** Die Installation des Nutzers steht seit beta.291 mit allen Modulen auf den neuen Namen; der
  einmalige Umzug und alle Übergangsregeln für frühere Stände sind damit erledigt und weg:
  - `core/lib/praxisherz/umzug.py` samt Test und die Schritte `noetig|vorbereiten|abschluss|aufraeumen` in `installer/install.sh`;
  - `praxisherz-module nachziehen`, `module.install(…, erneuern=True)`, `installed_ids`, `alte_fassung`; `install()` ist wieder der einfache
    Weg „installieren oder aktualisieren“;
  - `module.ERSETZT`/`vorgaenger_entfernen` (Fax ist entfernt, Dokumente installiert) und `fax_telefonbuch_uebergeben` (das Telefonbuch
    ist übernommen); `Lizenz::FREI` nennt nur noch telefon und dokumente; `fax` steht in `module.EXCLUDED`, damit die alten
    GitHub-Releases `fax-v…` nicht mehr unter Einrichtung → Module angeboten werden;
  - Firewall: kein Entfernen der früheren nftables-Tabelle mehr; Release-Prüfung nimmt nur noch das Format `praxisherz-release-1`;
  - Sicherung: restic-Filter nur noch mit heutiger Marke und heutigem Rechnernamen, Zurückholen ohne alte Pfadnamen – **Schnappschüsse von
    vor dem 12.12.2026 (vor dem Umzug der Namen) werden nicht mehr gefunden und lassen sich über die Oberfläche nicht mehr zurückholen**;
  - Updater: die Sperre „Versionen vor beta.289 nicht einsetzen“ entfällt (ältere Basis-Fassungen sind ohnehin nicht mehr aufbewahrt);
  - Arbeitsplatz-Cookie nur noch `ph_platz`, Export-Dateien der Einstellungen nur noch mit dem Kopf `PRAXISHERZ-EINSTELLUNGEN`;
  - `Users::handy` liest nicht mehr die frühere „Handynummer für SMS-Code“ (`telefon.<uid>`).
  Dazu Kasse 2.3.4-beta.128, Dokumente 0.1.0-beta.8, Telefon 0.1.0-beta.103 (siehe dort). Unverändert bleibt das Aufräumen alter Agents in
  `core/client/install-windows.ps1|deinstallieren.ps1`: die Arbeitsplatz-PCs sind eigene Installationen. Nicht auf der VM geprüft.

## 0.22.0-beta.291

- **Umzug der Namen: installierte Module werden jetzt wirklich erneuert (Meldung des Nutzers von der VM, 12.12.2026).** Beim ersten Lauf
  nach beta.289 blieb es bei „Erneuert: keine Module“, die virtuellen Drucker vKasse, vBriefversand und vTermine fanden ihre Programme nicht,
  und die Weboberfläche meldete „Installierte Module ungültig“. Ursache: Der Umzug schrieb die neuen Namen auch in die `module.toml` der
  installierten (alten) Modulfassungen, deren Dateien (`bin/`, `printer/`, `systemd/`) aber noch die alten Namen tragen. Diese Fassungen
  galten deshalb als ungültig – die Modulverwaltung sah keine installierten Module mehr und erneuerte nichts; außerdem scheiterte jedes
  Erneuern am Modulverzeichnis, das alle Module zugleich prüft.
  Neu: `praxisherz-module nachziehen` geht über die Ordner unter `/opt/praxisherz` (`module.installed_ids`), liest die alte Version ohne
  Prüfung (`module.alte_fassung`) und ersetzt die Fassung wie bei einer Aktualisierung (Schnappschuss, Daten bleiben, `update`-Haken;
  `install(…, erneuern=True)` nimmt dafür auch eine gleich alte mitgelieferte Fassung); das Modulverzeichnis (nginx, AppArmor, Drucker)
  entsteht einmal am Ende. Module, die in einem anderen aufgegangen sind (Fax in Dokumente), werden nur entfernt, ihre Daten bleiben.
  Der Umzug lässt die installierten `module.toml` jetzt unverändert. Der Installer ruft nach dem Umzug `nachziehen --alle`, sonst bei
  jedem Lauf `nachziehen` – das erneuert nur Module, deren installierte Fassung ungültig geworden ist, und gleicht danach die Drucker an.
  **Für die VM des Nutzers heißt das: `git pull` und `sudo bash installer/install.sh` noch einmal ausführen; der zweite Lauf erneuert die
  elf Module und legt die Drucker neu an.** Nicht auf der VM geprüft; Tests `tests/core/test_module.py` (`test_nachziehen_*`), `test_umzug.py`.

## 0.22.0-beta.290

- Ende-zu-Ende-Prüfung (`tests/integration/nginx.sh`): Die Kopfzeile der Export-Datei ist seit dem Umzug der Namen länger; die Prüfung las zu wenige Bytes und scheiterte auf GitHub. Keine Änderung am Programm.

## 0.22.0-beta.289

- **Alle internen Namen umgezogen – „Kienzle“ kommt nicht mehr vor (Wunsch des Nutzers 12.12.2026).** Dienste heißen `praxisherz-…`
  (vorher `kienzle-…`), Systembenutzer `ph-core`, `ph-ablage`, `ph-nachrichten`, `ph-ki`, `ph-libretranslate` und `ph-<modul>` (vorher `ks-…`),
  Ordner `/opt/praxisherz`, `/var/lib/praxisherz`, `/etc/praxisherz`, `/var/spool/praxisherz`, `/run/praxisherz`, Programme `/usr/local/sbin/praxisherz-…`
  (`praxisherz-admin`, `praxisherz-module` …), Python-Paket `core/lib/praxisherz`, PHP-Namensraum `Praxisherz\Core`, Modulhilfe
  `core/php/modul/Praxisherz.php` mit `PraxisherzModul`, `PraxisherzFhir`, `PraxisherzDatei`, `PraxisherzUebergabe`, `PraxisherzT2med`,
  `PraxisherzEtikett` (**core_api 8**; alle Module umgestellt), Kopfzeilen `X-Praxisherz-…`, FastCGI-Werte `PRAXISHERZ_…`, Formularfeld
  `praxisherz-csrf`, Sitzungs-Cookie `praxisherz_sitzung` (einmal neu anmelden), Arbeitsplatz-Cookie `ph_platz` (der alte wird noch gelesen),
  nginx `/etc/nginx/conf.d/praxisherz.conf`, AppArmor-Marke „Praxisherz“, tmpfiles `praxisherz.conf`, Samba `praxisherz-drucker.conf`,
  CUPS-Backend `praxisherz-leer`, Release-Format `praxisherz-release-1` (alte Signaturen gelten weiter), Export-Kopfzeile
  `PRAXISHERZ-EINSTELLUNGEN` (alte Exporte lassen sich weiter einlesen), Start-ISO `praxisherz.vorab=1`, `/usr/share/praxisherz-iso`,
  Windows-Mutex `PraxisherzAgentDienst`, Browser-Speicher `praxisherz.menu.…` (Reihenfolge der Seitenleiste wird einmal zurückgesetzt).
- **Umzug bestehender Installationen** durch `core/lib/praxisherz/umzug.py`, vom Installer einmalig aufgerufen (`sudo bash installer/install.sh`
  oder Einrichtung → Updates): alte Einheiten anhalten und entfernen, Benutzer und Gruppen umbenennen (Nummern bleiben, damit Rechte und ACLs
  gelten), Ordner verschieben, Pfade in Konfigurationsdateien nachziehen (Datenbanken unberührt), alte AppArmor-Abschnitte entfernen, danach
  alle installierten Module mit den heutigen Namen neu einrichten (`praxisherz-module nachziehen`) und die Drucker angleichen. Verweise
  `/opt/kienzle` → `/opt/praxisherz` usw. bleiben einen Lauf lang stehen (für den noch laufenden alten Updater) und verschwinden beim nächsten
  Installer-Lauf. Sicherungen von vor dem Umzug werden weiter gefunden und zurückgespielt (alte Marke, alter Rechnername, alte Pfade), die
  Firewall entfernt die alte Tabelle. Ein Rücksprung auf eine Basis vor 0.22.0-beta.289 ist nicht mehr möglich. Während der Aktualisierung
  stehen Weboberfläche, Module und Telefonanlage einige Minuten. **Nicht auf der VM geprüft**, nur mit Wegwerfordnern (`tests/core/test_umzug.py`).
- Weiter mit altem Namen: die mitgenutzte Bibliothek Kienzlefon (`modules/telefon/kienzlefon`, MIT) samt Wählplan-Kontexten `kfx-…`,
  die Lizenzhinweise, die Release-Notizen und das Aufräumen alter Agents unter Windows (`Kienzle-Agent`). Ein Test (`tests/core/test_aussen_namen.py`)
  lehnt jedes neue Vorkommen ab.

## 0.22.0-beta.288

- **Fehler behoben: Dokumente ließ sich nicht aktualisieren, solange das frühere Modul Fax installiert war** („Drucker „vFax“ schon
  verwendet“, Rücksprung auf die alte Version). Beim Installieren oder Aktualisieren von Dokumente entfernt die Basis das Modul Fax jetzt
  von selbst (`module.ERSETZT`, `vorgaenger_entfernen`); dessen Daten bleiben liegen, das Telefonbuch wird wie bisher übernommen.
  Nur mit Tests geprüft, nicht auf der VM.
- Begleitänderung zu Dokumente 0.1.0-beta.6 (Benennungsregeln, Anweisung an die KI einstellbar): Suche der Seitenleiste, Neuigkeiten,
  Vorschau-Daten.

## 0.22.0-beta.287

- **Das Telefonbuch des früheren Moduls Fax geht an das Modul Dokumente** (Dokumente ab 0.1.0-beta.5): Beim Aktualisieren von Dokumente und
  bei der regelmäßigen Modulprüfung liest die Basis die Einträge (Name, Faxnummer, Notiz, Favorit) einmal aus dem Datenordner des früheren
  Moduls und legt sie dem Modul Dokumente hin. Das geht auch, wenn das Modul Fax schon entfernt wurde – nur nicht, wenn dabei „Daten
  löschen“ gewählt war. Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.286

- Nur Begleitänderung zu Personal 0.1.0-beta.47 (Fortbildungen im Team und für mehrere, Fortbildung melden, Gesprächsprotokolle, Fristen ändern,
  Checklisten Einarbeitung/Austritt, Arbeitszeugnis mit Klickvorlagen): Einträge in „Neu in Praxisherz“, Stichwörter der Suche, README, Hinweise
  für neue Sitzungen. Nicht auf der VM.

## 0.22.0-beta.285

- **Das Modul Fax ist entfernt; Fax senden gehört jetzt zum Modul Dokumente** (Dokumente 0.1.0-beta.4, Telefon 0.1.0-beta.101). Ein noch
  installiertes Modul Fax bitte unter Einrichtung → Module entfernen.
- Ohne Lizenz bleiben Telefon und Dokumente erreichbar (vorher Telefon und Fax). Suche der Seitenleiste: „Fax senden“, „Fax-Telefonbuch“
  und „Faxdrucker“ führen nach Dokumente. „Neu in Praxisherz“, README, Bilder, Vorschau und Testlauf angepasst. Nicht auf der VM.

## 0.22.0-beta.284

- Nur Begleitänderung zu Telefon 0.1.0-beta.100 und Fax 0.1.0-beta.49 (Faxversand neu geschrieben, Wiederholungen mit vorsichtigeren
  Einstellungen): Eintrag in „Neu in Praxisherz“, README, `docs/PLAN-EIGENER-CODE.md`, Testlauf ohne die entfernten Dateien.

## 0.22.0-beta.283

- Nur Begleitänderung zu Personal 0.1.0-beta.46 (Fortbildungseintrag ändern, Fortbildung aus dem Urlaubsplan, Sprünge aus den Fristen,
  Fortbildungskosten und Stunden-Soll, Dokumente suchen und zuordnen): Einträge in „Neu in Praxisherz“, Stichwörter der Suche, README, Hinweise für
  neue Sitzungen. Nicht auf der VM.

## 0.22.0-beta.282

- Nur Begleitänderung zu Fax 0.1.0-beta.48 und Dokumente 0.1.0-beta.3 (neue Faxe liegen nur noch im Posteingang des Moduls Dokumente):
  Austauschformat `uebernimmt.json` in `docs/MODUL-SCHNITTSTELLE.md`, Eintrag in „Neu in Praxisherz“, README.

## 0.22.0-beta.281

- **KI-Anbieter als Verbindung der Basis** (Einrichtung → Verbindungen → KI-Anbieter): mehrere Anbieter nebeneinander (eigener Server im
  Praxisnetz, IONOS AI Model Hub, OpenAI; höchstens 8), je mit Name, Modell für Texte und – freiwillig – Modell für Aufnahmen. Die Module
  wählen je Aufgabe einen Anbieter; Adresse und Schlüssel kennt nur die Basis. Externe Anbieter gelten erst nach Bestätigung der
  Datenschutz-Hinweise (mit Name und Zeit; neue Adresse = neue Bestätigung).
- Neuer Dienst `kienzle-ki` (eigener Benutzer `ks-ki`): Module legen Aufträge in ihren Ordner unter `/var/spool/kienzle/ki/<modul>`, der Dienst
  schickt sie nacheinander ab und legt das Ergebnis dazu. Reihenfolge der Module einstellbar (Vorgabe: Telefon zuerst), je Modul höchstens
  600 Aufträge je Stunde, Aufträge älter als 15 Minuten verfallen. Der Stand (`/var/lib/kienzle/ki/stand.json`) enthält keine Inhalte.
- Modulschnittstelle `core_api = "7"`: Verbindung `ki`, `KienzleModul::kiAnbieter|kiText|kiTon|kiErgebnis|kiWarten` (Beschreibung in
  `docs/MODUL-SCHNITTSTELLE.md`). Telefon 0.1.0-beta.99 und Dokumente 0.1.0-beta.2 nutzen sie; der Austauschordner „Telefon → Dokumente“ entfällt.
- **Nach dem Update einmal `sudo bash installer/install.sh` ausführen** (neuer Benutzer und Dienst). Nur mit Tests und nachgestellten
  Anbietern geprüft; nicht auf der VM, nicht mit echtem KI-Dienst.

## 0.22.0-beta.280

- **Neues Modul „Dokumente“** (0.1.0-beta.1) liegt bei: Posteingang für Faxe, gescannte Post und hochgeladene Dateien mit Aufbereitung, Erfassung durch
  eine KI, Vidieren und Ablage in T2med (Beschreibung `modules/dokumente/README.md`). In der Basis: Symbol des Moduls, Ziele in der Suche der Seitenleiste,
  Austauschformate „Fax → Dokumente“ und „Telefon → Dokumente“ in `docs/MODUL-SCHNITTSTELLE.md`, Vorschau und Tests. Fax 0.1.0-beta.47 und Telefon
  0.1.0-beta.98 liefern dem Modul zu. Nur mit Tests und in der Vorschau geprüft; nicht auf der VM, nicht mit echtem Scanner, KI-Dienst oder T2med.

## 0.22.0-beta.279

- Nur Begleitänderung zu Personal 0.1.0-beta.45 (Mindestbesetzung je Berufsgruppe): Eintrag in „Neu in Praxisherz“, Stichwörter der Suche, README
  und Arbeitsregeln.

## 0.22.0-beta.278

- Nur Begleitänderung zu Personal 0.1.0-beta.44 (offene Fortbildung → „Eintragen“, PDFs am Fortbildungseintrag): Eintrag in „Neu in Praxisherz“,
  README und Arbeitsregeln. Kein Code der Basis geändert.

## 0.22.0-beta.277

- Gehört zu Personal 0.1.0-beta.43 (Urlaubssperren, Warnung zur Mindestbesetzung beim Genehmigen): Eintrag unter „Neu in Praxisherz“ und Suchwörter
  „Urlaubssperre“ und „Mindestbesetzung“ in der Suche der Seitenleiste. Nicht auf der VM.

## 0.22.0-beta.276

- Gehört zu Personal 0.1.0-beta.42 (Nachtschicht bei der Zeitumstellung, Umkleidezeit bei schneller Rückkehr, Stempeln mit Karte unter Sperre). Die Basis
  selbst ist unverändert. Nicht auf der VM.

## 0.22.0-beta.275

- Aufgeräumt, ohne Änderung für Anwender: Die Seite „Einrichtung → Sicherheit → Karten“ steht in der eigenen Klasse `KartenSeite`
  (`core/php/KartenSeite.php`, aus `Web.php` herausgelöst; Aktionen bleiben in `Web::kartenAction`). Gehört zu Telefon 0.1.0-beta.97
  (Ansicht des Telefons aufgeteilt).

## 0.22.0-beta.274

- **Browser-Tests für die wichtigsten Abläufe:** `tests/browser/test_ablaeufe.py` klickt in einem echten Browser (Chromium über Playwright für
  Python) durch die Vorschau mit erfundenen Daten: Rechnung bar kassieren und abschließen (Kasse), Anliegen erledigen (Telefon), Fragebogen
  schicken (Fragebogen); jeder Test scheitert auch bei einem Skriptfehler der Seite. `tests/run-all.sh` führt sie aus, wenn Playwright
  installiert ist (sonst übersprungen); die Prüfung auf GitHub installiert Playwright und nutzt das Chrome des Runners. Keine Änderung am Programm.

## 0.22.0-beta.273

- Bilder in `docs/screenshots` neu erzeugt (Telefon-Startseite mit drei Spalten, Kasse mit neuer Kassenansicht u. a.), neu `telefon-tasten` und
  `tasks-ablaeufe`; README, Modul-README von Telefon und Aufgaben und die Szenenliste des Erklärvideos ergänzt. Die Vorschau der Module zeigt eine
  erfundene Tastenbelegung. Gehört zu Telefon 0.1.0-beta.96 und Aufgaben 0.1.0-beta.37.

## 0.22.0-beta.272

- Personal 0.1.0-beta.41 (Resturlaub verfällt nur nach bestätigtem Hinweis, eigene Zeiten nur mit zweiter Person, Krankheit im Stundenkonto, Prüfung beim
  Genehmigen; siehe `modules/personal/RELEASE.md`): Suche der Seitenleiste kennt die beiden neuen Einstellungen, „Neu in Praxisherz“ nennt die Änderungen.
  Nicht auf der VM geprüft.

## 0.22.0-beta.271

- Suche der Seitenleiste findet „Rufgruppen folgen mir“ und die neuen Tasten des Telefons; Eintrag unter „Neu in Praxisherz“. Gehört zu Telefon 0.1.0-beta.95.

## 0.22.0-beta.270

- **Einheitlich bedienen (Durchsicht nach Inkonsistenzen, Auftrag des Nutzers 11.12.2026, 20 Befunde in Basis und allen Modulen):** neues Bauteil `nav.unter-reiter` in `core.css` (zweite Reiterzeile unter dem Seitenkopf, Pillen mit `aria-current`, Zähler `.n`) und `vg-tab[aria-current]` als aktiv; `KienzleModul::wann()` für Zeitangaben in Listen („heute 14:30“, „gestern 14:30“, „03.12. 14:30“, anderes Jahr mit Jahr); `meldungNahe` in `core.js` rückt auch die Meldungen der Module (`p.notice`/`p.error` in ihrem Behälter) an das abgeschickte Formular; Rückfragen der Basis nennen das Objekt („Drucker „vKasse“ entfernen?“, „E-Mail-Zugang entfernen?“ … statt „Wirklich entfernen?“), Abo pausieren als `data-frage`, lange Erklärung der lokalen Übersetzung im `title`; Suche der Seitenleiste mit den Unterseiten von Personal (Dienstplan nach Arbeitsplätzen, Diensttausch, Urlaubsanträge, Mein Urlaubsjahr), Aufgaben (Leer melden, Bestellliste, Bestellt, Artikel und Lieferanten) und Terminzettel (alle Bereiche), doppelter Personal-Treffer entfernt. `a.button.pk-weg` (Patient entfernen als Link, Sono) weiß mit rotem Rand wie der Knopf. Regeln in `docs/MODUL-GESTALTUNG.md` (Reiter, Wortwahl Anlegen/Hinzufügen/Eintragen/Abbrechen, Meldungen, Suchfelder, Leerzustände, Zeiten) und `docs/MODUL-SCHNITTSTELLE.md`. `core.css?v=89`, `core.js?v=38`. Module: Kasse beta.126, Telefon beta.94, Signatur beta.86, Sono beta.32, Fragebogen beta.63, Fax beta.46, Aufgaben beta.36, Personal beta.40, QM beta.23, Homepage beta.38, Terminzettel beta.45. Nur mit Tests und in der Vorschau geprüft, nicht auf der VM.

## 0.22.0-beta.269

- Personal 0.1.0-beta.39 (Monatsabschluss, Arbeitszeitnachweis, Auffälligkeiten, Tabelle fürs Lohnbüro, Stundenlohn, Löschfrist; siehe `modules/personal/RELEASE.md`):
  Suche der Seitenleiste kennt die neuen Ziele, „Neu in Praxisherz“ nennt sie. Nicht auf der VM geprüft.

## 0.22.0-beta.268

- **Google-Beiträge blieben auf „wird übertragen“ (Meldung des Nutzers 11.12.2026):** Die Pfad-Einheit `kienzle-google-beitraege.path` achtete auf
  `/var/spool/kienzle/google/*/auftrag.json`; systemd bemerkt neue Dateien in den Unterordnern eines solchen Musters aber nicht. Der Auftrag eines
  Moduls wurde deshalb erst beim nächsten Auffrischen (alle 30 Minuten) oder gar nicht abgeholt. Jetzt sieht `kienzle-google-beitraege.timer` jede
  Minute nach (ohne Auftrag endet der Lauf sofort, ohne Sperre und ohne Netzverkehr); `install.sh` entfernt die Pfad-Einheit.
- Bricht der Abgleich unerwartet ab oder wird der Auftrag nicht angenommen (keine gewöhnliche Datei des Moduls), steht das jetzt im Stand für das
  Modul; vorher blieb der Stand leer und das Modul wartete ohne Ende. Der Zeitgeber zum Auffrischen holt einen abgebrochenen Abgleich nach.
- Mitgeliefertes Modul Homepage 0.1.0-beta.37. Nur mit Tests geprüft, nicht mit echtem systemd, nicht gegen Google, nicht auf der VM.

## 0.22.0-beta.267

- **Beim Abmelden melden:** Ein Modul kann in seiner Hinweis-Antwort das Feld `abmelden` (Ziel im eigenen Pfad, Marke der Sitzung) liefern. Die
  Basis ruft das Ziel einmal auf, bevor sie abmeldet („Abmelden“, „Benutzer wechseln“, „Gehen stempeln und abmelden“), und wartet darauf höchstens
  zwei Sekunden (`core.js?v=38`, Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`). Das Telefon meldet damit das Telefon des Arbeitsplatzes von der
  Warteschlange ab. Nicht im Browser geprüft.

## 0.22.0-beta.266

- Mitgeliefertes Modul Fragebogen 0.1.0-beta.62: „Neuen Fragebogen schicken“ als Liste mit festen Versandknöpfen rechts (siehe `modules/fragebogen/RELEASE.md`). Basis selbst unverändert.

## 0.22.0-beta.265

- Suche der Seitenleiste findet die neuen Einstellungen des Telefons (Tasten, Kurzwahl, Lampe/BLF, Warteschlange an/ab, Firmware); Eintrag unter
  „Neu in Praxisherz“. Gehört zu Telefon 0.1.0-beta.92.

## 0.22.0-beta.264

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Bauteil `Praxisherz.patientWahl` in `core.js`/`core.css`: ohne Patienten aus T2med ist die leere Patientenkarte ein Suchfeld im Telefonbuch des Moduls Telefon (Treffer klappen darunter auf, Pfeiltasten und Enter), daneben „Von Hand“; danach Karte mit Etikett „Telefonbuch“ bzw. „Von Hand“, mit Patientennummer öffnet ein Klick die Akte. `Praxisherz.patient.waehlen` merkt so einen Patienten für alle Module des Tabs (ohne T2med-Zugang, `holen()` übergibt ihn nie). Die Basis selbst sieht keine Patientendaten: der Browser fragt das Telefon direkt.
- Seitenleiste: `.menu-app` trägt `data-modul` (Kennung des Moduls), damit Bauteile ein Modul finden; `core.css?v=88`, `core.js?v=37`.
- Dokumentation: `docs/MODUL-GESTALTUNG.md` (Patientenwahl), `docs/MODUL-SCHNITTSTELLE.md` (Abfrage des Telefons, Ablage mit Patientennummer).
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.22.0-beta.263

- **Schneller:** Die Anmeldeprüfung rechnete bei jeder Anfrage einen Passwort-Prüfwert (Argon2) aus – nur als Ersatz für Anmeldungen mit unbekanntem
  Namen. Das kostete je Seite, je Datei und je Abfrage eines Moduls etwa 0,1–0,3 Sekunden Rechenzeit und 64 MB Speicher; die Kasse mit rund
  20 Anfragen beim Öffnen und einer Abfrage alle 2 Sekunden war dadurch spürbar langsam, alle anderen Module ebenfalls. Der Ersatz-Prüfwert
  entsteht jetzt einmal bei Bedarf und bleibt gespeichert (Einstellung `anmeldung.ersatzpruefwert`, Hash eines zufälligen Textes; neu, wenn sich
  das Verfahren ändert). Unbekannte Namen kosten bei der Anmeldung weiter dieselbe Zeit wie bekannte.
- CSS, Skripte und Symbole der Basis kommen gepackt (gzip, nur diese festen Dateien; Seiten und JSON mit Sitzungsmarken bleiben ungepackt).
  Wirkt, sobald die nginx-Einstellung neu erzeugt wird (Update der Basis).
- **core_api 6:** Modulhilfe `KienzleDatei` (`antwort`, `senden`, `pruefsumme`) liefert die festen Dateien der Module aus: mit `?v=<Prüfsumme>`
  bzw. `?v=<Version>` ein Jahr gültig und unveränderlich, sonst eine Stunde, ETag mit 304, Text ab 1 KB gepackt, nur erlaubte Endungen
  (Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`, Test `tests/php/modul_datei.php`, der auch prüft, dass jedes Modul seine Dateien vor jeder
  anderen Arbeit darüber ausliefert). Alle Module mit Webseite nutzen ihn (Kasse 2.3.4-beta.124, Terminzettel 1.3.0-beta.44, Signatur
  0.1.0-beta.84, QM 0.1.0-beta.22, Aufgaben 0.1.0-beta.35, Personal 0.1.0-beta.38, Fragebogen 0.1.0-beta.60, Sono 0.1.0-beta.29, Telefon
  0.1.0-beta.90, Fax 0.1.0-beta.45, Homepage 0.1.0-beta.36).
- Suche: „Rechnung drucken“, „Zahlungsart“, „Karte vorgewählt“, „nächste Rechnung“ führen zu Kasse → Einstellungen → Zahlung & Druck (Kasse 2.3.4-beta.124).
- Eintrag unter „Neu in Praxisherz“.
- Gemessen nur in der Testumgebung (Anmeldeprüfung vorher ~230 ms, nachher wenige Millisekunden), nicht auf der VM.

## 0.22.0-beta.262

- **Blaue Zahl an Modulen trotz fertiger Einrichtung** (Meldung des Nutzers 11.12.2026: Kasse zeigte eine blaue 4): Der root-Dienst, der die Einrichtungs-Überblicke der Module einsammelt (`ueberblick.check_output`), ließ das Feld `optional` weg – freiwillige Punkte (bei der Kasse: Bondrucker-Empfehlung, Letterxpress, Netzwerkspeicher, Buchhaltung) zählten deshalb als offen. Das Feld bleibt jetzt erhalten; nach dem Update sammelt `install.sh` die Überblicke neu (sonst „Module neu prüfen“ unter Startseite → Einrichtung).
- **Einrichtungsübersicht:** Module ohne eigene Einstellungsseite in `module.toml` (Homepage, QM, Aufgaben, Beispiel) waren nicht anklickbar; ihre Karte führt jetzt zur Startseite des Moduls.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.261

- **Dokumentation (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** `docs/MODUL-SCHNITTSTELLE.md` nennt alle Module mit Hinweisen und die Antwort des Telefons beim Einlösen einer Übergabe; Beispielmodul mit Datei `VERSION` (0.2.1-beta.2). Dazu Module: Kasse beta.121, Fragebogen beta.58, Terminzettel beta.43; Fax, Signatur, Telefon und Sono in den oben genannten Versionen.
- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Gefundene Drucker werden mit „Anlegen“ angelegt (wie beim Eintragen von Hand, vorher „Übernehmen“); die Suche der Seitenleiste nennt „Gerätebuch“ (Aufgaben) und „Bausteine“ (Sono) wie die Knöpfe. Dazu Module: Aufgaben beta.34, Signatur beta.83, Personal beta.37, Telefon beta.89, Sono beta.28, Homepage beta.35, Fax beta.44.
- Nicht auf der VM geprüft.

## 0.22.0-beta.260

- Suche: „Gruppe“, „mehrere Fragebögen“, „Favoriten“, „Kategorie“, „sortieren“ führen zum Schicken im Fragebogen (Fragebogen 0.1.0-beta.57); Eintrag unter „Neu in Praxisherz“. Nicht auf der VM geprüft.

## 0.22.0-beta.259

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** `p.leerstand[hidden]` bleibt versteckt (`core.css?v=87`); Suche findet „Einstellungen“ der Aufgaben. Dazu Module: Kasse beta.119, Signatur beta.82, Telefon beta.88, Personal beta.36, QM beta.21, Homepage beta.34, Fragebogen beta.56, Fax beta.43, Terminzettel beta.42, Aufgaben beta.33.
- Nicht auf der VM geprüft.

## 0.22.0-beta.258

- Suche: „Patient merken“, „Arbeitsplatz“, „Benutzer“ führen zu Telefon → Antworttexte (neue Einstellung Telefon 0.1.0-beta.87). Nicht auf der VM geprüft.

## 0.22.0-beta.257

- **Telefon nimmt am Patienten des Tabs teil (Wunsch des Nutzers):** `KienzleUebergabe::MODULE` um `telefon` ergänzt. Höchstzahl der Austauschordner je
  Modul (`manifest.LIMITS['exchange']`) von 5 auf 10, weil Telefon und Fragebogen nun je sechs haben. **Ältere Basis lehnt die neuen Module ab
  („höchstens 5 Einträge“): zuerst die Basis aktualisieren.** Nicht auf der VM geprüft.

## 0.22.0-beta.256

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026):** Nach Ablauf der Sitzung führt die Anmeldung zurück auf dieselbe Seite samt Abfrage
  (`Web::next` nimmt einen geprüften Abfrageteil an, `core.js` gibt `location.search` mit). Dazu Module: Telefon beta.85 (Akte und erledigt in einem
  Schritt, Akteneintrag ohne Aufruf aus T2med), Signatur beta.80, Kasse beta.117, Fragebogen beta.54, Fax beta.42, Sono beta.26.
- Nicht auf der VM geprüft.

## 0.22.0-beta.255

- **Patientenkarte als Bauteil für alle Module (core_api 5, Auftrag des Nutzers 11.12.2026: Patient aus T2med überall oben wie in der Kasse, mit großem
  rotem Herz):** `KienzleModul::patientKarte($p, $knoepfe)` und `patientWeg()` (`Symbole::patientKarte|patientWeg`), im Browser
  `Praxisherz.patientKarte({…})` und `Praxisherz.patientWeg()`. Mit Patientennummer, Modul und CSRF öffnet ein Klick auf Herz oder Name die Akte
  (`POST /arbeitsplatz/akte`, Hinweis in der Karte). Herz 28 px, Stile für klickbare Karten und Mülltonne jetzt in `core.css`. Umgestellt: Fragebogen,
  Scores, Sono, Signatur, Telefon (SMS, Akteneintrag). Dateifelder überall wie ein zweiter Knopf. Suche: „Automatisch in T2med eintragen“ (Kasse),
  Homepage „Einstellungen“. Gemeinsam mit Fragebogen 0.1.0-beta.50, Sono 0.1.0-beta.23, Signatur 0.1.0-beta.76, Telefon 0.1.0-beta.82, Fax 0.1.0-beta.41,
  QM 0.1.0-beta.20, Homepage 0.1.0-beta.33, Personal 0.1.0-beta.35 und Kasse 2.3.4-beta.112. Nur mit den Tests geprüft, nicht auf der VM.

## 0.22.0-beta.254

- **Patient für alle Module im selben Tab (Wunsch des Nutzers):** Wer einen Patienten aus T2med öffnet (Kasse, Signatur, Sono, Fragebogen), merkt ihn im
  Browser-Tab (`Praxisherz.patient` in `core.js`, `sessionStorage` `ph-patient`: Modul, Pfad, Verweis, CSRF-Marke des Moduls, Name – kein Token). Öffnet man
  im selben Tab ein anderes dieser Module, holt es sich den Patienten samt T2med-Zugang über eine einmalige Übergabe des abgebenden Moduls (neue Klasse
  `KienzleUebergabe` in der Modulhilfe: Fassung 2 wie Signatur → Kasse, gemeinsamer Austauschordner je Modulpaar, 2 Minuten, Zugang endet wie beim
  ursprünglichen Aufruf). Ein neuer Aufruf aus T2med ersetzt den Patienten überall, „Entfernen“ in einem Modul nimmt ihn überall heraus; nach 4 Stunden
  ist er vergessen. Telefon nimmt nicht teil. Tests `tests/php/uebergabe.php`, `tests/core/test_patient_js.py`. Nicht im Browser mit allen Modulen,
  nicht gegen echtes T2med, nicht auf der VM geprüft.
- „Neu in Praxisherz“: Eintrag dazu.

## 0.22.0-beta.253

- **T2med-Zugriff der Module schneller (Wunsch des Nutzers: Patientenaufruf dauert teils 10 s):** `KienzleFhir::anfrage` benutzt je Objekt einen cURL-Griff
  weiter (`curl_reset`): Folgeanfragen an T2med (Ablage mit Dokument + Eintrag + Kontaktdaten, Sono-Bundle, Signatur, Fragebogen, Telefon,
  `kontextOhneAkte` mit bis zu fünf Anfragen) sparen den TCP- und TLS-Aufbau. Gepackte Antworten werden angenommen (`CURLOPT_ENCODING`, Grenze gilt
  entpackt). `KienzleFhir::$zeiten` (Namensauflösung, Verbindung, TLS, Antwort, gesamt in ms) für Messungen der Module. Lokal gegen einen erfundenen
  HTTPS-Server geprüft (drei Anfragen, ein TLS-Aufbau), nicht gegen echtes T2med.
- **Agent 2.8.3:** Kennt ein PC den Servernamen nicht, fragte der Starter zweimal nach dem Namen (Verbindung und Browser-Adresse); eine gescheiterte
  Namensauflösung dauert unter Windows oft Sekunden. Jetzt merkt er sich die erste (`nameFehlt`). Nicht unter Windows geprüft.
- Gemeinsam mit Kasse 2.3.4-beta.114 (schneller Start aus T2med): „Neu in Praxisherz“. Nicht auf der VM geprüft.

## 0.22.0-beta.252

- **Agent 2.8.2: Aktualisierung über langsame Leitungen (VPN).** Die Selbstaktualisierung brach nach festen 3 Minuten ab („Übertragung abgebrochen:
  context deadline exceeded … reading body“). Jetzt bricht der Agent nur ab, wenn `DownloadStille` = 60 s lang keine Daten kommen (höchstens
  `DownloadFrist` = 30 Minuten insgesamt), und hält währenddessen das Lebenszeichen in `status.json` frisch. Dadurch meldet der Start der geplanten
  Aufgabe alle 5 Minuten während einer Aktualisierung nicht mehr fälschlich „ein anderer Agent läuft noch und gibt nicht frei“ (`AndererAgentLebt` zählt
  ein frisches Lebenszeichen jetzt auch während der Aktualisierung; hängt der Agent, veraltet es nach 3 Minuten wie bisher).
- **Prozentanzeige beim Aktualisieren** (Wunsch des Nutzers): Das Symbol in der Taskleiste zeigt „wird aktualisiert … 45 %“ und „lädt die neue Fassung:
  45 % (3,1 von 7,0 MB)“. Der Agent schreibt den Fortschritt alle 2 Sekunden (`LadenTakt`) nach `status.json` (`laden_bytes|laden_gesamt|laden_zeit`);
  die Größe kommt aus `Content-Length` oder der neuen Kopfzeile `X-Praxisherz-Groesse` der Basis (gepackt fehlt die Länge). Solange Daten kommen,
  zeigt das Symbol auch nach mehr als 6 Minuten nicht „Update hängt“. Den Fortschritt sieht man erst bei der nächsten Aktualisierung nach 2.8.2.
- **nginx am Agent-Port 8444 schickt das Programm gepackt** (`gzip_types application/octet-stream`, etwa halbe Datenmenge; Go entpackt selbst). Das hilft
  schon Agent 2.8.1 beim Laden von 2.8.2. JSON-Antworten mit Zugangsdaten bleiben ungepackt. Nicht auf der VM, nicht unter Windows und nicht über ein
  echtes VPN geprüft.

## 0.22.0-beta.251

- **Agent am Port 8444: „Unbekannter Servername“ behoben.** Am Zertifikats-Port schickt der Agent die Kopfzeile `Host: <name>:8444`; die Basis nahm
  nur den Namen ohne Port oder mit `:443` an und lehnte ab (Protokoll des Agents: „Eigenes Zertifikat noch nicht eingetragen: Server: Unbekannter
  Servername.“). `Config::ownHost($host, $port)` nimmt jetzt den Port des Eingangs: `:8444` nur für Anfragen über den Agent-Port (nginx setzt dort
  immer `KIENZLE_AGENT_ZERT`), `:443` nur über 443. Der Test schickt den Host jetzt wie der Agent mit Port.
- **Firewall-Seite zeigt die festen Ports einzeln** (443, 80, 8444 mit Zweck) und bei aktiver Firewall je Port „offen“ bzw. „fehlt in den geladenen
  Regeln“ – vorher stand Port 8444 nur in einem Satz. Nicht auf der VM und nicht unter Windows geprüft.

## 0.22.0-beta.250

- **Nach außen keine „Kienzle“-Namen mehr** (Wunsch des Nutzers 11.12.2026): Kennung beim Abruf der Updates von GitHub `praxisherz-update` (vorher
  `kienzle-suite-update`), Start-ISO `praxisherz-iso`; gemeinsam mit Kasse 2.3.4-beta.113, Signatur 0.1.0-beta.76 und Telefon 0.1.0-beta.82 (Kennungen gegenüber
  T2med, SIP-Kennung der Telefonanlage). Neuer Test `tests/core/test_aussen_namen.py` lehnt „Kienzle“ in User-Agent- und SIP-Kennungen ab. Interne Namen
  (Dienste, Ordner, Namensräume) bleiben bewusst; Patientenseiten, Briefkasten, WordPress-Plugin und Lizenzserver enthielten schon keinen solchen Namen.

## 0.22.0-beta.249

- Gemeinsam mit Aufgaben 0.1.0-beta.32 (Abläufe): Suche der Seitenleiste findet „Abläufe“ (auch „Workflow“, „Grippeimpfstoff“), „Neu in Praxisherz“.

## 0.22.0-beta.248

- **Fehlerbehebung zu beta.232 (Port 8444 für den Agent):** Die Firewall speichert bestätigte Regeln fest ab und erzeugte sie nur beim Laden über
  Einrichtung → Sicherheit → Firewall neu. Auf Servern, deren Firewall vor beta.232 bestätigt wurde, blieb Port 8444 deshalb zu; der Agent meldete
  „Eigenes Zertifikat noch nicht eingetragen … :8444: i/o timeout“. Neu: `kienzle-firewall nachziehen` (`firewall.nachziehen`) erzeugt die Regeln aus der
  letzten bestätigten Wahl (`status.json`: gleiche Netze, Art, Module, eigene Ports) neu und ergänzt nur die festen Ports der Basis; läuft im Installer
  und beim Start des Servers (`boot`). Die Firewall-Seite nennt Port 8444 und warnt, wenn er in den geladenen Regeln fehlt. Nicht auf der VM geprüft.
- **Firewall-Tabelle heißt jetzt `inet praxisherz`** (Wunsch des Nutzers, vorher `inet kienzle`). Jede geladene Regeldatei entfernt die alte Tabelle;
  `nachziehen` stellt gespeicherte Regeln beim Update und Start von selbst um, „nicht bestätigt“ bringt auch eine Firewall mit altem Namen zurück.
  Zum Aufheben im Notfall jetzt `sudo nft delete table inet praxisherz`.
- **Agent 2.8.1 – Drucker mit altem Servernamen** (gemeldet vom Nutzer 11.12.2026): Zeigte ein eigener virtueller Drucker (vKasse, vBriefversand, vTermine …) noch auf
  einen Namen, den der PC nicht mehr kennt (z. B. `kienzle.praxis.internal`), ließ Windows ihn weder umstellen noch löschen (0x80070002, 0x80070001). Jetzt nimmt
  `drucker-agent.ps1` (`RegistrierungEntfernen`) in diesem Fall nur den Eintrag dieses eigenen Druckers aus der Registrierung
  (`HKLM:\SYSTEM\CurrentControlSet\Control\Print\Printers\<Name>`, Druckwarteschlange dabei angehalten) und legt ihn neu an; der Anschluss bleibt. So am PC des Nutzers
  von Hand erfolgreich ausgeführt; der Agent selbst nicht unter Windows geprüft.

## 0.22.0-beta.247

- Gemeinsam mit Aufgaben 0.1.0-beta.31 (Vorrat aus Bestellartikeln anlegen, Ablaufdatum per Scan): „Neu in Praxisherz“.

## 0.22.0-beta.246

- Gemeinsam mit Fragebogen 0.1.0-beta.50 (Muster „Aufnahmebogen Vertretung“): „Neu in Praxisherz“.

## 0.22.0-beta.245

- Fehlerbehebung zu beta.241: Konnte `verbindungen.py` den Ordner für Google-Beiträge (`/var/spool/kienzle/google/<id>`) nicht anlegen, brach das Verteilen der
  Verbindungen ab. Jetzt nur ein Hinweis; die übrigen Verbindungen des Moduls kommen trotzdem an. Tests nutzen einen eigenen Ordner (`KIENZLE_GOOGLE_SPOOL`;
  auf GitHub liefen sie ohne root-Rechte rot). Nicht auf der VM geprüft.

## 0.22.0-beta.244

- Gemeinsam mit Fragebogen 0.1.0-beta.49 und Briefkasten 0.1.0-beta.14 („Sonstiges“ mit Textfeld bei Auswahlfragen): „Neu in Praxisherz“.

## 0.22.0-beta.243

- **Medizinische Symbole** (für die Symbolwahl der Fragebögen, Wahl des Nutzers: Entwurf C): neue Gruppe „Medizin“ in `Symbole::GRUPPEN` mit `puls`, `lunge`, `magen`,
  `niere`, `gehirn`, `knochen`, `tropfen`, `spritze`, `tablette`, `waage`, `thermometer`, `kind`, `rauchen`, `glas`, `schlaf`, `bewegung`, `ernaehrung`, `reise`,
  `schutz`, `stimmung`, `schmerz`, `virus`; `symbole.svg` neu erzeugt. Suche „Symbol des Fragebogens“. Gemeinsam mit Fragebogen 0.1.0-beta.48. Nicht auf der VM geprüft.

## 0.22.0-beta.242

- Gemeinsam mit Personal 0.1.0-beta.34 (Zeitmodelle, gestempelt/gewertet mit Rechenweg, Überstunden freigeben): Suchbegriffe „Zeitmodelle“ und
  „Zeit außerhalb des Rahmens freigeben“ (`View::SUCHE_MODULE`), „Neu in Praxisherz“.

## 0.22.0-beta.241

- **Beiträge im Google-Unternehmensprofil** (Wunsch des Nutzers, Wahl: Entwurf C mit Knopf „Mehr erfahren“ zur Homepage): neue Verbindung
  `google_beitraege` für Module. Das Modul legt die vollständige Liste der Beiträge in `/var/spool/kienzle/google/<id>/auftrag.json` ab; der
  root-Dienst `kienzle-google-beitraege` (`.path`, dazu `-auffrischen.timer` alle 30 Minuten; `core/lib/kienzle/google_beitraege.py`) legt sie mit dem
  Google-Zugang der Basis an (`mybusiness.googleapis.com/v4/…/localPosts`, Art STANDARD), ändert und löscht sie und meldet den Zustand
  (sichtbar, in Prüfung, abgelehnt, Fehler) ohne Texte nach `/etc/kienzle/verbindungen/google/<id>.json`. Standortwechsel löscht die Beiträge am alten Standort;
  bei Google von Hand gelöschte Beiträge legt der Dienst neu an. Ohne Beiträge kein Netzverkehr.
- Standorte merken jetzt ihr Google-Konto (`konto`, für ältere Einrichtungen beim ersten Beitrag nachgeschlagen). Verbinden, Trennen und Standortwahl verteilen neu.
- Einrichtung → Verbindungen → Google: Hinweis auf die Beiträge und auf die zusätzliche Schnittstelle „Google My Business API“. Suche „Google-Beiträge“.
- Module-Dienste dürfen in `/var/spool/kienzle/google/<id>` schreiben und den Stand lesen (`open_basedir`); wirkt nach `install.sh` bzw. Update und Neuinstallation des Moduls.
- **Nicht gegen das echte Google geprüft** (nur nachgestellte Schnittstelle; Beitrags-Schnittstelle braucht die Freigabe durch Google), nicht auf der VM.

## 0.22.0-beta.240

- **Verbindungen nach Google-/Gmail-Anmeldung:** Die Seite zeigte nach erfolgreicher Anmeldung zugleich „nicht verbunden“ und „verbunden“, Zähler erst nach
  dem Neuladen richtig. Ursache: `verbindungen.py` löscht die Auftragsdatei vor dem (langsamen) Tokentausch, die Seite hielt den Auftrag für erledigt und lud
  nicht mehr neu. Jetzt Marke `arbeitet.json` im Stand, solange ein Auftrag läuft (`Connections::arbeitet`, höchstens 180 s); bis dahin „Wird übernommen …“ und
  automatisches Neuladen. Gemeinsam mit Homepage 0.1.0-beta.31. Nicht mit echtem Google/Gmail geprüft.

## 0.22.0-beta.239

- Gemeinsam mit Personal 0.1.0-beta.33 (Schalter für Fortbildungen und Nachweise); in der Basis nur Versionsstand und „Neu in Praxisherz“.

## 0.22.0-beta.238

- **Öffnungszeiten wurden seit Basis beta.167 nicht mehr verteilt:** Das Paket enthält seitdem `feiertage`, der Dienst
  `verbindungen.py` kannte das Feld nicht (`ZEITEN_FELDER`) und lehnte jedes Paket ab – die Seite zeigte endlos „wird verteilt …“,
  Telefon, Homepage, Personal und Google bekamen keine Änderungen. Feld ergänzt; Test `test_felder_wie_php` vergleicht die Felder mit `Zeiten::paket`.
- Scheitert das Verteilen, merkt sich der Dienst die Meldung (`zeiten_fehler` im Stand), und die Seite Öffnungszeiten zeigt
  „nicht verteilt“ mit dem Grund. Haben die Module einen anderen Stand, obwohl nichts wartet und kein Fehler gemeldet ist, verteilt die Seite
  beim Öffnen erneut (nach diesem Update geschieht das von selbst). Nicht auf der VM geprüft.

## 0.22.0-beta.237

- Zusammen mit Fragebogen 0.1.0-beta.45 und Briefkasten 0.1.0-beta.13: Bewertung am Praxis-Tablet geht nach der Umstellung der Verschlüsselung wieder
  (das Tablet lernt den neuen Abdruck des Bewertungsschlüssels beim Abgleich). Neuigkeiten-Eintrag. Nicht am iPad, nicht auf der VM geprüft.

## 0.22.0-beta.236

- **Öffnungszeiten, Schließung eintragen:** „So hört es der Anrufer“ und „So steht es auf der Homepage“ aktualisieren sich beim Tippen
  (auch bei einem neuen Eintrag). `core.js` schickt das Formular mit `aktion=vorschau` an `/verwaltung/zeiten`; der Server rechnet die Texte
  (`Zeiten::ereignisPruefen|vorschau`) und speichert nichts. Unvollständige Eingabe: letzter Stand bleibt blass stehen.
- Nach „Speichern“ schließt sich der gespeicherte Eintrag; es erscheint ein leeres Formular (`?neu=1&monat=…`), damit der nächste Urlaub
  nicht den vorigen überschreibt (Wunsch des Nutzers). Nur in den Tests geprüft, nicht im Browser auf der VM.

## 0.22.0-beta.235

- **Ordnerliste auf dem Netzwerkspeicher für Module:** `KienzleModul::auflisten($ziel, $ordner)` / `aufgelistet($kennung)` (Anfrage mit
  `art: liste` im Ordner `holen`, Antwort mit den Dateinamen in `geholt`; `ablage.holen`). Nur Namen, nichts wird geholt oder gelöscht;
  Verbindungsfehler und fehlende Ordner liefern nie eine leere Liste (`Remote.listing(…, streng=True)`), höchstens `LISTE_MAX` = 5000 Namen.
  Genutzt vom Modul Fax 0.1.0-beta.40 (exportierte Faxe archivieren, wenn sie aus dem Exportordner entfernt wurden). Nicht mit echtem NAS geprüft.

## 0.22.0-beta.234

- Symbole `abspielen` und `anhalten` (für die Aufnahmen im Modul Telefon 0.1.0-beta.81); Neuigkeiten-Eintrag zur neuen Ansicht der Anliegen.

## 0.22.0-beta.233

- Neuigkeiten: Eintrag zur automatischen KI-Zusammenfassung im Modul Telefon (0.1.0-beta.79). Sonst keine Änderung an der Basis.

## 0.22.0-beta.232

- **Eigenes Zertifikat je Agent (Agent 2.8.0, enthält die Behebung aus 2.7.2; Wunsch des Nutzers):** Der Agent erzeugt beim ersten Start einen eigenen Schlüssel mit Zertifikat
  (ECDSA P-256, liegt geschützt in `agent.json`) und trägt es über den neuen Port **8444** einmal beim Server ein (`POST /agent/zertifikat`,
  nginx fordert dort ein Zertifikat an, die Basis vergleicht den SHA-256-Fingerabdruck; Tabelle `arbeitsplatz_zertifikate`, DB 7). Danach nimmt
  der Server Anfragen dieses Arbeitsplatzes nur noch mit genau diesem Zertifikat an – über Port 443 nicht mehr. Ein abgefangener Zugang
  allein nützt damit nichts. Ältere Agents arbeiten weiter wie bisher, bis sie sich aktualisiert haben. „Paket erneut ausführen“ löscht den
  Eintrag (neuer PC, kaputte `agent.json`). Liste unter Einrichtung → Arbeitsplätze mit Marke „Zertifikat“. Die Firewall öffnet 8444 für
  dieselben Netze wie 443 (nach dem Update einmal unter Einrichtung → Sicherheit → Firewall „Anwenden“ und bestätigen, falls eine eigene
  Firewall-Einstellung aktiv ist). Eigener Port, damit Browser an PCs mit Praxisausweis oder Arztausweis nicht nach einem Zertifikat fragen.
  Nur mit Tests (Go, PHP, nginx-Vorlage) geprüft; nicht unter Windows/macOS, nicht mit echtem nginx/Firewall auf der VM.

## 0.22.0-beta.231

- **Fehler behoben** (vom Nutzer gemeldet 10.12.2026: Praxisherz-Setup.exe nur wenige KB groß, Fehler beim Start): Wird die Basis aus einem Git-Klon
  installiert (`git pull` + `sudo bash installer/install.sh`), fehlten die Agent-Programme (`core/client-dist` ist nicht in git, nur im Release-Archiv).
  Einrichtung → Arbeitsplätze bot dann nur Pakete mit Skripten an, und Agents bekamen keine Programme zur Aktualisierung. `install.sh` baut sie jetzt in
  diesem Fall selbst (installiert dafür `golang-go` aus Ubuntu, `STARTER_ZIEL` für `scripts/starter-bauen`); geht das nicht, übernimmt es die Programme
  der zuletzt installierten Version und sagt das. Bauen in der Sitzung geprüft (Go 1.24, acht Dateien mit Prüfsummen); nicht auf der VM, nicht unter
  Windows.

## 0.22.0-beta.230

- **Fehler behoben, Praxisherz-Agent 2.7.2** (vom Nutzer gemeldet 10.12.2026: „json: cannot unmarshal array into Go struct field Soll.soll.programme“ jede
  Minute im Protokoll des Agents): Liegen auf dem Server keine gebauten Agent-Programme (`core/client-dist`, z. B. nach Aktualisierung per `git pull`
  statt über ein Release), schickte die Basis `programme` als leere Liste `[]` statt als Objekt. Agents bis 2.7.1 lasen dann gar keinen Sollzustand
  (keine Drucker, Aufrufadressen, Zertifikate). Die Basis schickt `programme` und `kontexte` jetzt immer als Objekt (`Web::agentSoll`); der Agent 2.7.2
  nimmt auch `[]` als leer an (`Zuordnung`). Auf dem betroffenen Server reicht das Update der Basis. Nicht unter Windows und nicht auf der VM geprüft.
- Lokale Übersetzung (LibreTranslate 1.10.0): Paketliste `core/lib/kienzle/libretranslate/requirements.lock` mit waitress 3.0.2 (vorher 2.1.2) und
  requests 2.34.2 (vorher 2.31.0) wegen bekannter Schwachstellen. flask 2.2.5 und werkzeug 2.3.8 bleiben, weil LibreTranslate genau diese Fassungen
  verlangt (auch die neueste Fassung); der Dienst lauscht nur auf 127.0.0.1 und verlangt den Schlüssel. Geprüft in der Sitzung mit nachgestellten
  Sprachmodellen (Übersetzen über waitress, 403 ohne Schlüssel); nicht mit echten Sprachmodellen, nicht auf der VM. Eingerichtete Übersetzung behält ihre
  Pakete, bis sie neu eingerichtet wird. Versionstabelle im README (Telefon beta.78: Sicherheitsupdates für Kokoro).

## 0.22.0-beta.229

- „Neu in Praxisherz“: Telefon wandelt Aufnahmen auf Knopfdruck mit KI in Text um und nimmt Anliegen auf Wunsch ohne Whisper an (Telefon beta.77). Versionstabelle im README.
- „Neu in Praxisherz“: Hybridverfahren in Fragebogen und Homepage auch auf Ubuntu 26.04 (Fragebogen beta.42, Homepage beta.28).
- Modulverwaltung: `ConditionPathExists=|…` gilt wie bei systemd als „eine davon genügt“ (`module._bedingung_offen`); vorher zählte jede einzeln, und ein Dienst mit zwei solchen Bedingungen galt als nicht eingerichtet. Nicht auf der VM.

## 0.22.0-beta.228

- Suche: Einträge „KI-Zusammenfassung“, „Einfacher Telefonablauf“ und „Ansage bei geschlossener Praxis“ und „Google-Stimme“ (Telefon beta.76). „Neu in Praxisherz“ und
  Versionstabelle im README. Sonst keine Änderung an der Basis.

## 0.22.0-beta.227

- **TLS nachquantensicher:** nginx bietet den hybriden Schlüsseltausch X25519MLKEM768 an (`ssl_ecdh_curve`), danach X25519, P-256, P-384. Kennt das OpenSSL des Servers ihn nicht, schreibt `kienzle-web` nach der Ablehnung durch `nginx -t` die klassische Liste und merkt den Stand in `/var/lib/kienzle/core/tls.json`; Anzeige unter Einrichtung → Sicherheit → Zugang. Neuigkeiten-Eintrag; Beschreibung des Hybridformats für Bewertung und Online-Anfrage in `docs/MODUL-SCHNITTSTELLE.md`. Nicht auf der VM (Ubuntu 26.04, OpenSSL 3.5) geprüft; hier nur OpenSSL 3.0 (Ersatzweg).

## 0.22.0-beta.226

- „Neu in Praxisherz“: Kasse zeigt neue Rechnungen sofort, Zahl in der Seitenleiste nur für offene Rechnungen (Kasse beta.111).
- Suche der Seitenleiste: „Vorgänge (alle Untersuchungen)“ in Sono, Patientensuche springt in die Vorgänge von Sono (Sono beta.22). „Neu in Praxisherz“, Versionstabelle im README.

## 0.22.0-beta.225

- „Neu in Praxisherz“: Kasse schneller (Kasse beta.110). Versionstabelle im README. Sonst keine Änderung an der Basis.

## 0.22.0-beta.224

- Fragebogen/Briefkasten: nachquantensichere Verschlüsselung (X25519 + ML-KEM-768); Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`, Neuigkeiten-Eintrag, Versionstabelle im README.

## 0.22.0-beta.223

- „Neu in Praxisherz“: Terminzettel mit „Nächste Urlaube“ (Terminzettel beta.40). Versionstabelle im README.

## 0.22.0-beta.222

- „Neu in Praxisherz“: Sono mit Indikation und den Abschnitten Prostata/Uterus (Sono beta.21). Versionstabelle im README. Sonst keine Änderung an der Basis.

## 0.22.0-beta.221

- „Neu in Praxisherz“: Kachel „Feedback“ in der Online-Anfrage der Homepage (Homepage beta.26). Versionstabelle im README. Sonst keine Änderung an der Basis.

## 0.22.0-beta.220

- **Echtheitsprüfung des Briefkastens (Fragebogen beta.37):** `scripts/briefkasten-soll.py` erzeugt die Soll-Prüfsummen der öffentlichen Briefkasten-Dateien; `tests/run-all.sh` prüft, dass sie zum Stand von `briefkasten/public` passen. Neuigkeiten-Eintrag. Nicht auf der VM geprüft.

## 0.22.0-beta.219

- „Neu in Praxisherz“: Online-Anfrage der Homepage mit Kacheln, mehreren Anliegen und Terminbuchung (Homepage beta.25, Telefon beta.75). Versionstabelle im README. Sonst keine Änderung an der Basis.

## 0.22.0-beta.218

- **Kontext ohne Patientennummer** (für die Kasse, Wunsch des Nutzers): `KienzleFhir::kontextOhneAkte` nimmt jetzt auch `'pruefen' => callable`
  (z. B. genauer Namensvergleich mit der gedruckten Rechnung); dann gilt nur genau ein Treffer mit demselben Geburtsdatum, für den die Prüfung
  zutrifft. Ohne Nummer, T2med-ID und Prüfung weiter kein Kontext; ohne Geburtsdatum nie. Test in `tests/php/fhir.php`. Nicht gegen echtes T2med.

## 0.22.0-beta.217

- **Herkunftsvermerke zu Projekten ohne MIT-Lizenz entfernt (Wunsch des Nutzers 08.12.2026):** Hinweise auf t2med-sumup und t2med-terminzettel in README, `docs/PLAN.md` und `docs/PLAN-EIGENER-CODE.md` gestrichen; die MIT-Hinweise für Kienzlefax und Kienzlefon (Fax, Telefon) bleiben unverändert. Zusammen mit Kasse beta.105 und Terminzettel beta.39. Nicht auf der VM geprüft.

## 0.22.0-beta.216

- **Anbindung an die Projekte von Thomas Kienzle beendet (Wunsch des Nutzers 08.12.2026):** Fax und Telefon werden hier eigenständig weiterentwickelt; nichts wird mehr aus seinen Repositories nachgezogen, und die Doku spricht nicht mehr von Abstimmung oder gemeinsamer Pflege (`docs/ARCHITEKTUR.md`, `docs/PLAN-FAX-TELEFON.md`, `docs/PLAN-EIGENER-CODE.md`). Die MIT-Lizenzhinweise der übernommenen Teile (`LICENSE`-Anhang, `modules/telefon/kienzlefon/HERKUNFT.md`, Dateiköpfe) bleiben unverändert bestehen. Mitgeliefertes Modul Telefon 0.1.0-beta.74. Nur Dokumentation, kein Verhalten geändert.

## 0.22.0-beta.215

- **Anmeldung ohne Aufruf aus der Akte wird nutzbar** (Wunsch des Nutzers): Unter Einrichtung → T2med → „Anmeldung ohne Aufruf aus der Akte“
  stehen jetzt LANR (Arzt) und BSNR (nur bei mehreren Betriebsstätten); beide gehen mit dem Zugang an die Module (`t2med_geraet.lanr|bsnr`,
  `KienzleModul::t2medZugang`). Neu `KienzleFhir::kontextOhneAkte()`: Patient über die T2med-ID lesen (Geburtsdatum muss passen) oder nach
  Name und Geburtsdatum suchen (nur genau ein Treffer mit derselben Patientennummer), Arztrolle über die LANR, Betriebsstätte, `POST /Encounter`,
  Kontrolle über den neuen Kontext. Antworten liefern jetzt auch den `Location`-Kopf. Genutzt von Sono 0.1.0-beta.20, Fragebogen 0.1.0-beta.36
  und Signatur 0.1.0-beta.75, jeweils nur mit eigener Einstellung (Vorgabe aus) und erst nach Freigabe durch T2med.
- Schritte im Bereich berichtigt: Das Client-Secret zeigt T2med einmal beim Anlegen des Drittanbieter-Zugangs (keinen eigenen Knopf).
- Tests: `tests/php/fhir.php` (Suche, Prüfung der Nummer, ID-Weg, BSNR, Verwechslungsschutz), `tests/php/verbindungen.php`,
  `tests/core/test_t2med_geraet.py`. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.22.0-beta.214

- **Sono-Bilder neu** (Wunsch des Nutzers): `sono-start`, `sono-vergleich` und `sono-geraete` zeigen den Stand von Sono 0.1.0-beta.19.
  Muster-Befund und Bausteine waren schon aktuell. Keine Änderung am Programm.

## 0.22.0-beta.213

- **Neues Erklärvideo und Schaubilder** (Wunsch des Nutzers): Das Video (`scripts/video-bauen.py`, 70 Szenen, knapp 9 Minuten) zeigt jetzt alle
  Bilder, auch Sono, Rechnungsversand, Scores, Patientenbefragung, Öffnungszeiten, Feiertage und Bereitschaftsdienst; der Schluss nennt nicht mehr
  „Open Source“. Das Schaubild „Weg der Rechnung“ zeigt nach der Kasse zwei Wege: Patient da = kassieren, Patient nicht da = Post über
  Letterxpress oder E-Mail mit Passwort per SMS, nach Wunsch aus Fragebogen oder Unterschriftenpad. Im Schaubild „Basis und Module“ fehlte Sono.
  Das Video liegt weiter nicht im Repository. Keine Änderung am Programm.

## 0.22.0-beta.212

- **Alle Bilder neu erzeugt** (Wunsch des Nutzers): Die Bildschirmfotos in `docs/screenshots` (Haupt-README und READMEs der Module) zeigen
  jetzt die aktuelle Oberfläche, u. a. die Seitenleiste mit neutralem Logo und der Farbe der Person nur im Bereich mit Avatar und Name
  (manche Bilder zeigten noch den früheren Eintrag „Mein Konto“ ohne Farbe). Nur erfundene Daten. Keine Änderung am Programm.

## 0.22.0-beta.211

- **T2med-Zugriff der Module an einer Stelle** (Entscheidung des Nutzers 08.12.2026): Signatur, Fragebogen, Sono und Telefon hatten je eine
  eigene Kopie für Anfragen an T2med (cURL, Zertifikat, Größengrenze, Fehlermeldungen). Die Modulhilfe enthält jetzt die Klasse `KienzleFhir`
  (Patient zum Kontext lesen, Kontaktdaten ändern, PDF ablegen, Transaktion senden, Antwort prüfen); die Module erben davon und enthalten nur
  noch ihre eigenen Ressourcen. Neue Schnittstellenfassung `core_api = "4"` (`core/API`), beschrieben in `docs/MODUL-SCHNITTSTELLE.md`.
  Die Kasse behält ihren eigenen Aufbau. Kleine Angleichung: Adressen aus dem Aufruf von T2med gelten jetzt in allen vier Modulen nur mit https
  (vorher nur im Telefon geprüft; http scheiterte ohnehin an der Verbindung). Test `tests/php/fhir.php`. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.22.0-beta.210

- **Device Flow: Hinweis auf die Anmeldung in T2med** (Angabe des Nutzers): Auf der Seite zur Eingabe des Gerätecodes muss man sich zuerst
  einmal mit den Benutzerdaten aus T2med anmelden. Das steht jetzt in den Schritten unter Einrichtung → T2med → „Anmeldung ohne Aufruf aus
  der Akte“ und im Kasten „In T2med bestätigen“. Nur Text; Test in `tests/php/verbindungen.php`.

## 0.22.0-beta.209

- `docs/KARTENANMELDUNG.md`: empfohlener Kartenleser HID OMNIKEY 5022 / 5022 CL und Karten MIFARE DESFire EV3 (Angabe des Nutzers; die bisherigen Beispiele bleiben als „ebenfalls möglich“). Keine Änderung am Programm. Mitgeliefertes Modul Aufgaben 0.1.0-beta.29 (Handscanner Inateck BCST-73 in der Beschreibung).

## 0.22.0-beta.208

- `README.md`: Abschnitt und Bilder zum Rechnungsversand der Kasse (E-Mail, Post, Sammelversand). `scripts/bildschirmfotos-seiten.py` erzeugt die Bilder `kasse-versand-mail`, `kasse-versand-post` und `kasse-sammelversand` (die Vorschau-Kasse hat weder Letterxpress noch E-Mail; das Skript schaltet beides nur in den Antworten an den Testbrowser ein). Dazu der Muster-Befund von Sono als Bild und PDF (`docs/beispiele/sono-befund-abdomen.pdf`). Keine Änderung am Programm. Mitgelieferte Module Kasse 2.3.4-beta.104, Sono 0.1.0-beta.17.

## 0.22.0-beta.207

- **Device Flow: eigenes Zertifikat des Anmeldeservers** (Fehler vom Nutzer gemeldet: „Der Anmeldeserver von T2med zeigt ein anderes
  Zertifikat als die FHIR-Verbindung“). Der Anmeldeserver von T2med (Port 16596) hat ein eigenes Zertifikat. Unter Einrichtung → T2med →
  „Anmeldung ohne Aufruf aus der Akte“ gibt es jetzt „Zertifikat des Anmeldeservers abrufen“ mit Fingerabdruck und „Übernehmen und fest
  hinterlegen“ (wie bei der FHIR-Verbindung). Ohne eigenes Zertifikat gilt weiter das feste Zertifikat der FHIR-Verbindung; die Meldung
  sagt jetzt, was zu tun ist. Ein neues Secret behält das Zertifikat, eine andere Adresse des Anmeldeservers verwirft es. Test mit
  getrennten Zertifikaten in `tests/core/test_t2med_geraet.py`. Nicht mit echtem T2med geprüft.

## 0.22.0-beta.206

- **Nach „Basis wiederherstellen“ funktionierten Export, Drucker und Sicherung der Module nicht mehr** (Fehler seit beta.203, gefunden von der
  Prüfung auf echtem Ubuntu 26.04 bei GitHub): Die Wiederherstellung gab das Modulverzeichnis dem Benutzer der Weboberfläche, und die Dienste
  mit root-Rechten lehnen es seit beta.203 dann als „nicht vertrauenswürdig“ ab. Das Modulverzeichnis wird jetzt nicht mehr zurückgespielt
  (es beschreibt, was gerade installiert ist) und bleibt bei root. Nicht auf der VM geprüft.

## 0.22.0-beta.205

Fehlerbehebungen nach der Durchsicht des ganzen Programms.

- **Module aktualisieren sich nachts jetzt wirklich von selbst.** Bisher scheiterte der nächtliche Lauf an einem Schreibschutz des Dienstes.
  Neu: eigener Dienst `kienzle-module-auto` (einmal je Nacht ab 02:10 Uhr).
- **Bricht ein Update ab,** zum Beispiel weil der Datenträger voll ist, läuft Praxisherz mit der bisherigen Version weiter und zeigt eine klare
  Fehlermeldung. Bisher blieb es bis zum Neustart stehen. Das gilt auch für Module.
- **Die Sicherung ist vollständiger:** Sie enthält jetzt auch die Liste der Module mit Versionen, den Update-Kanal und die Drucker der Praxis.
  Nach einem Totalausfall installiert die Wiederherstellung die Module wieder, legt die Drucker neu an, übernimmt den Zeitplan der Sicherung
  und listet auf, was noch von Hand zu tun ist. Kennwörter von Dateifreigaben stehen nicht in der Sicherung und müssen neu vergeben werden.
  Die neuen Angaben stehen erst in Sicherungen, die nach diesem Update laufen.
- **E-Mails, SMS-Codes und Änderungen an Verbindungen verdrängen sich nicht mehr gegenseitig:** je Auftrag eine eigene Datei statt einer
  gemeinsamen. Die Meldung „Eine Änderung wird gerade übernommen“ entfällt.
- **Neuer Test „jede Route mit jeder Rolle“** (`tests/php/routen_rollen.php`): 93 Routen der Basis mit nicht angemeldet, Mitarbeiterin, MFA und
  Administrator; eine neue Route ohne Eintrag lässt den Test scheitern. Er hat keine Lücke gefunden.
- **Veröffentlichung auf GitHub:** Schreibrecht nur noch im letzten Schritt; vor jeder Vorabversion läuft dieselbe vollständige Prüfung
  (mit `shellcheck` und `ruff`) wie bei jedem Push.
- Wer per `git pull` aktualisiert: einmal `sudo bash installer/install.sh` ausführen (neue Dienste). Nur mit Tests geprüft, nicht auf der VM;
  die geänderten Workflows sind noch nicht auf GitHub gelaufen.

## 0.22.0-beta.204

- **T2med-Verbindung prüfen ohne `/metadata` (Vorgabe von T2med):** „Verbindung prüfen“ unter Einrichtung → T2med ruft keine FHIR-Funktion mehr auf.
  Geprüft werden nur noch Erreichbarkeit und Zertifikat (bei festem Zertifikat der Fingerabdruck); der API-Schlüssel wird dabei nicht mehr gesendet.
  T2med hat `GET /metadata` als nicht freigegeben genannt, und jeder FHIR-Aufruf braucht ohnehin das Token aus dem Aufruf in der Akte.
  Schlüssel und Pfad der FHIR-Adresse zeigt deshalb erst der erste Aufruf eines Moduls aus T2med. Test prüft, dass kein HTTP-Aufruf ankommt.
  Nicht mit echtem T2med und nicht auf der VM geprüft.
- **Anmeldung bei T2med ohne Aufruf aus der Akte (OAuth Device Flow), vorbereitet** (Wunsch des Nutzers): nach dem Integrationsleitfaden
  von T2med (Abschnitte 1a, 5.1a, 11, 12; auf der Funktionsübersicht ab T2med 26.10 geführt). Unter Einrichtung → T2med, Reiter
  FHIR-Verbindung, steht zugeklappt „Anmeldung ohne Aufruf aus der Akte“: Client-ID, Client-Secret, freiwillig die Adresse des
  Anmeldeservers (Vorgabe: Rechner der FHIR-Adresse, Port 16596), Knöpfe „Anmelden“, „Ich habe bestätigt – jetzt prüfen“,
  „Anmeldung beenden“. Der root-Dienst (`core/lib/kienzle/t2med_geraet.py`, `verbindungen.geraet_lauf`, neuer Timer
  `kienzle-t2med-geraet.timer`, jede Minute) fragt die Bestätigung ab (`authorization_pending`, `slow_down` +5 s, `expired_token`,
  `access_denied`), erneuert das Zugangstoken 3 Minuten vor Ablauf über den Refresh-Token (auch getauschte Refresh-Tokens) und
  beendet die Anmeldung bei `invalid_grant`. Client-Authentifizierung nur im Kopf (Basic), nie im Körper; Zertifikat wie bei der
  FHIR-Verbindung (fester Fingerabdruck bzw. eigene CA). Client-Secret, Refresh-Token und Gerätecode bleiben root-eigen
  (`konfiguration.json`, 0600); Module bekommen nur das kurzlebige Zugangstoken, wenn sie die neue Verbindung `t2med_geraet`
  anmelden (`/etc/kienzle/verbindungen/zugang/<modul>.json`, 0640, im `open_basedir` nur die eigene Datei). PHP-Hilfen
  `KienzleModul::t2medZugang()` und `KienzleT2med` (Suche nach Patient, Arztrolle, Behandlungsort; Encounter für `createKontext`;
  Kontext-ID aus `Location`). Anfragen des Webinterfaces und der Timer sperren sich gegenseitig (`verbindungen.sperre`).
  **Noch nutzt kein Modul diese Anmeldung**; erst nach Freigabe durch T2med. Tests mit nachgebautem Anmeldeserver
  (`tests/core/test_t2med_geraet.py`, `tests/php/verbindungen.php`). Nicht mit echtem T2med, nicht auf der VM.
- **Für alle Fachrichtungen:** README und `docs/ARCHITEKTUR.md` beschreiben Praxisherz als Software für Arztpraxen aller
  Fachrichtungen, die mit T2med arbeiten (bisher „Hausarztpraxen“).

## 0.22.0-beta.203

Sicherheit: Behebungen aus der Durchsicht des ganzen Programms (Praxisherz-Agent 2.7.1).

- **Uhrzeit stellen nur noch als Administrator.** Vorher konnte jedes angemeldete Konto die Uhr des Servers stellen.
- **Zweiter Faktor lässt sich nicht mehr durchprobieren:** Nach zehn falschen Codes ist der zweite Schritt für dieses Konto eine Zeit lang
  gesperrt, egal von welchem Gerät. Auch „Passwort ändern“ bremst jetzt falsche Eingaben des alten Passworts.
- **Neue Administratoren müssen sich neu anmelden:** Bekommt ein Konto über eine Gruppe oder direkt Administratorrechte, enden seine
  laufenden Sitzungen. So gilt die Pflicht zum zweiten Faktor sofort und nicht erst nach der nächsten Anmeldung.
- **Dienste mit root-Rechten prüfen strenger, was sie lesen:**
  - Das Modulverzeichnis wird nur noch gelesen, wenn es eine gewöhnliche Datei von root ist, die sonst niemand ändern darf
    (`manifest.registry_lesen`); die Angaben eines virtuellen Druckers werden vor dem Schreiben der Dienstdatei geprüft.
  - Beim Zurückspielen (Sicherung, Rückweg nach einem Update) werden Verknüpfungen nie verfolgt, sondern als Verknüpfung behandelt.
  - Die Ordner `eingang`, `holen` und `geholt` der Ablage werden nur noch als echte Ordner angelegt und umgestellt.
  - Dienstdateien der Module dürfen Programme nur mit vollem Pfad und ohne Sonderzeichen für Vorrechte starten; Zeitgeber und
    Pfadwächter dürfen nur die Dienste des eigenen Moduls anstoßen.
- **Praxisherz-Agent 2.7.1 (Windows):** Der Zugang des Agents (`agent.json`) ist nur noch für das System und Administratoren lesbar. Das
  Setup übernimmt den Datenordner `ProgramData\Praxisherz` vollständig (Besitzer, Rechte), auch wenn ihn vorher jemand anderes angelegt hat,
  und GDT-Dateien werden nicht mehr in einen verknüpften Ordner geschrieben. **Für die neuen Ordnerrechte das Setup an den PCs einmal neu
  ausführen** (Einrichtung → Arbeitsplätze); der Agent selbst aktualisiert sich von allein.
- Nur mit Tests geprüft; nicht unter Windows, nicht auf der VM.

## 0.22.0-beta.202

- **Dokumentation auf den Stand vom 08.12.2026 gebracht** (keine Änderung am Programm):
  - `README.md`: Modultabelle mit allen Funktionen der letzten Tage (Rechnungsversand, Scores, Sono, SMS, Online-Anfrage, Stempeln mit Karte …),
    Arbeitsplätze mit allen Modulen aus T2med und dem Zertifikat für Handy und Tablet, neuer Abschnitt „Datenschutz und Datensicherheit auf einen Blick“,
    Verweis auf den Briefkasten.
  - `docs/ARCHITEKTUR.md`: Stand, Aufbau mit allen heutigen Modulen, Briefkasten, Lizenzserver, ISO und VM; Beschäftigtendaten jetzt im Modul Personal
    (statt Kienzlezeit); neue Tabelle „Daten, die den Praxisserver verlassen“.
  - READMEs der Module: Menüwege an die heutige Seitenleiste angepasst (Einrichtung → Module, Einrichtung → Verbindungen, Einrichtung → T2med),
    fehlende Rechte ergänzt (Sono, Telefon). Briefkasten: Abschnitt zum Schutz der Daten.
- Mitgelieferte Module: Kasse 2.3.4-beta.101, Terminzettel 1.3.0-beta.38, Signatur 0.1.0-beta.71, QM 0.1.0-beta.18, Personal 0.1.0-beta.30,
  Fragebogen 0.1.0-beta.33, Sono 0.1.0-beta.15, Telefon 0.1.0-beta.70, Fax 0.1.0-beta.38, Homepage 0.1.0-beta.22 (nur Beschreibung); Briefkasten 0.1.0-beta.10.

## 0.22.0-beta.201

- **Zertifikat für Handy und Tablet:** Unter Einrichtung → Arbeitsplätze steht „Zertifikat herunterladen und installieren (PC und Handy)“ jetzt als eigene Ausklappzeile
  (vorher doppelt eingeklappt unter „Von Hand einrichten“, deshalb kaum zu finden) mit großem Knopf `praxisherz-ca.crt`, einem Knopf „Zertifikat (auch Handy)“ oben rechts
  und der Adresse zum Eintippen am Handy. Neue Schritt-für-Schritt-Anleitung für Android (Chrome) und iPhone/iPad (Safari). Suche: „Zertifikat“, „Handy“, „nicht sicher“.
  Für Nicht-Admins steht die Zertifikat-Anleitung ebenfalls offen auf der Seite. Nicht auf echtem Handy geprüft.

## 0.22.0-beta.200

Fehlerbehebungen nach einer Durchsicht des ganzen Programms.

- **Modul-Update: der Rückweg konnte Daten löschen.** Die Sicherungsstände vor einem Update wurden nach dem Namen sortiert; ab der zehnten
  Vorabversion („beta.10“ steht dabei vor „beta.9“) wurde dadurch der gerade angelegte Stand als „ältester“ gelöscht. Scheiterte danach das
  Update, löschte der Rückweg den Datenordner des Moduls und fand nichts zum Zurückspielen. Jetzt wird nach der Zeit sortiert, der neue Stand
  nie gelöscht, und ohne Sicherungsstand bleiben die Daten unangetastet (Meldung im Protokoll). Zurückgespielt wird erst in einen
  Nachbarordner und dann getauscht.
- **Nach dem Rückweg gehörten die Daten root.** Sicherungsstand und zurückgespielte Daten behalten jetzt Besitzer und Gruppe je Datei; das
  Modul konnte vorher nach einem gescheiterten Update nicht mehr in seine Datenbank schreiben.
- **Lizenz: die Frist von 21 Tagen begann neu,** wenn derselbe oder ein anderer ungültiger Schlüssel noch einmal eingetragen wurde. Die Frist
  läuft jetzt vom ersten Tag ohne gültige Lizenz an weiter; erst ein gültiger Schlüssel beendet sie.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.199

- **Sichtschutz mit Schaltflächen (Praxisherz-Agent 2.7.0, Wünsche der Praxis; keine Entwürfe gezeigt):**
  - **„Abmelden“ und „Herunterfahren“** – je PC einstellbar unter Einrichtung → Sicherheit → Karten, Tabelle „PCs mit Kartenleser“
    (Vorgabe aus). Beide fragen vorher nach („Ja, …“ / „Abbrechen“); die Rückfrage verschwindet nach 12 Sekunden von selbst. Windows
    meldet ab bzw. fährt herunter, ohne Programme zum Beenden zu zwingen (Programme mit ungespeicherter Arbeit dürfen nachfragen).
  - **„Pause beginnen“ und „Ausstempeln“** – allgemeine Einstellung „Auf dem Sichtschutz Ausstempeln und Pause beginnen anbieten“
    (Vorgabe aus; braucht das Modul Personal ab 0.1.0-beta.29). Der Klick gilt für die Person, deren Karte zuletzt an diesem PC
    anerkannt wurde, und zählt mit der Uhrzeit des Klicks. Die Basis merkt ihn vor (`POST /agent/stempel` mit der Marke des PCs, je
    Abnehmen der Karte einmal Pause und einmal Ausstempeln, Eintrag im Protokoll) und gibt die Liste dem Modul Personal mit dessen nächster
    Anfrage (Kopf `X-Kienzle-Karte`, Feld `wuensche`, PHP `$k->kartenStempel()`; höchstens 7 Tage, 40 Einträge). Am Bildschirm steht
    deshalb „… gemerkt“. Den Namen der Person zeigt der Sichtschutz nicht.
  - Hinweis: Wer am Sichtschutz steht, kann für die zuletzt angemeldete Person Pause oder Ausstempeln auslösen (wie an einer Stempeluhr
    ohne Karte); einstempeln geht dort nicht.
- Hinweis-Antwort der Module: Feld `stempel.meldung` – hat ein Modul gerade von selbst gestempelt (Anmeldung mit der Mitarbeiterkarte), zeigt
  die Basis den Satz einmal an.
- Suche der Seitenleiste: „Herunterfahren“, „Abmelden“, „Ausstempeln“, „Pause“ führen zu den neuen Einstellungen.
- Mitgeliefertes Modul Personal 0.1.0-beta.29.
- **Nicht geprüft:** unter Windows (Fenster, Mausklick, Abmelden, Herunterfahren), mit echter Karte und echtem Leser, auf der VM. Geprüft mit
  Tests (Logik der Schaltflächen, Lage und Treffer, Anfrage an den Server, Seiten); das Programm baut für Windows und macOS.

## 0.22.0-beta.198

- Mitgelieferte Module Sono 0.1.0-beta.14 und Fragebogen 0.1.0-beta.31: Akteneinträge gehen mit den Kürzeln der Karteikartentypen von T2med
  in die Akte (Sono „s“, Familienanamnese „fa“, Sozialanamnese „soz“, Alkohol „alc“, Rauchen „nic“) und stehen dort nicht mehr unter „Sonstige“.
  Eintrag unter „Neu in Praxisherz“. Nicht mit echtem T2med geprüft.

## 0.22.0-beta.197

- **Module erfahren die aufliegende Mitarbeiterkarte:** Liegt am PC des Browsers eine geprüfte Karte auf dem Leser, reicht die Basis
  Anmeldename, Zeitpunkt des Auflegens und Arbeitsplatz an Modulseiten weiter (Kopf `X-Kienzle-Karte`, PHP `$k->karte()`; nur mit
  eingeschalteter Kartenanmeldung und mit dem Leser verbundenem Browser). Erste Nutzung: Stempeln mit Karte im Modul Personal
  0.1.0-beta.28. Die nginx-Einrichtung der Module bekommt dafür eine Zeile mehr (wirkt nach dem Update von selbst). Nicht mit echter
  Karte oder echtem Leser geprüft.

## 0.22.0-beta.196

- Mitgeliefertes Modul Sono 0.1.0-beta.13 (Bausteine als Tabelle mit Gliederung, Seitenangabe R/L/B an der Diagnose). Suche der
  Seitenleiste um passende Wörter ergänzt.

## 0.22.0-beta.195

- Mitgelieferte Module Kasse 2.3.4-beta.99 (Quittung automatisch drucken bei Kartenzahlung) und Telefon 0.1.0-beta.69 (Zeichen und Anzahl
  der SMS unter dem SMS-Text). Suche der Seitenleiste um passende Wörter ergänzt.

## 0.22.0-beta.194

- Mitgeliefertes Modul Fragebogen 0.1.0-beta.30 (Editor mit Gliederung zum Ziehen, Einstellung für neue Kontaktdaten). Suche der
  Seitenleiste: „Kontaktdaten ersetzen“ führt zur neuen Einstellung. Bildschirmfoto des Editors erneuert.

## 0.22.0-beta.193

- Mitgeliefertes Modul Sono 0.1.0-beta.12 (Anamnese als eigene Zeile in T2med, Voruntersuchungen aufgeklappt und sicherer zugeordnet).
  An der Basis selbst ändert sich nichts.

## 0.22.0-beta.192

- Mitgeliefertes Modul Sono 0.1.0-beta.11 (Aortenscreening: Ziffer 01747 und Zeile „Anamnese“). An der Basis selbst ändert sich nichts.

## 0.22.0-beta.191

- Mitgeliefertes Modul Sono 0.1.0-beta.10 (Leistungsziffern für Thorax und Urogenital vorbelegt). An der Basis selbst ändert sich nichts.

## 0.22.0-beta.190

- Mitgeliefertes Modul Sono 0.1.0-beta.9: Akteneintrag mit einer Zeile je Organ und abgesetzter Beurteilung, Schallbedingungen bei jeder Untersuchung.
- Sono außerdem: Leistungsziffern (Kasse/Privat) je Untersuchung, neue Untersuchung „Aortenscreening“. Neues Symbol `sono-aorta`.
- Einrichtung → Verbindungen → Netzwerkspeicher: Der Basisordner eines neuen Ziels ist mit „Praxisherz“ vorbelegt (Wunsch des Nutzers).
- Die Suche in der Seitenleiste findet „Leistung“, „Ziffern“, „Aortenscreening“ und „Schallbedingungen“. Eintrag unter „Neu in Praxisherz“. Nicht auf der VM.

## 0.22.0-beta.189

- Mitgeliefertes Modul Sono 0.1.0-beta.8 (Meldung nach dem Anlegen einer Untersuchung steht oben, nicht im Patientenfeld). An der Basis selbst ändert sich nichts.

## 0.22.0-beta.188

- Mitgeliefertes Modul Sono 0.1.0-beta.7: neue Standarduntersuchung „Thoraxsonographie“ mit Befundbausteinen (Bausteine nicht fachlich geprüft).
- Mitgeliefertes Modul Aufgaben 0.1.0-beta.27 (nur ein Test, der an festen Kalendertagen hing).
- Neues Symbol `sono-thorax` in der Symboltabelle (Gruppe „Sonographie“). Die Suche in der Seitenleiste findet „Thorax“, „Lunge“, „Pleura“
  und „Pleuraerguss“. Eintrag unter „Neu in Praxisherz“. Nicht auf der VM.

## 0.22.0-beta.187

- Mitgeliefertes Modul Fragebogen 0.1.0-beta.29: Rauchen mit Packungsjahren, Art des Eintrags in T2med je Frage (eigener Freitext mit
  Überschrift, Anamnese, Befund), überarbeitete Muster „Aufnahmebogen Privatpatienten“ und „Aufnahmebogen (ausführlich)“, neun neue Muster
  (Rechnungsversand, Reisemedizin mit Selbstzahler-Vertrag, Kopfschmerz, ACT als Gerüst, DMP Asthma/COPD/KHK/Diabetes Typ 2/Osteoporose).
- Suche in der Seitenleiste findet „Rauchen“, „Packungsjahre“, „Eintragsart“, „Reisemedizin“, „DMP“ und „Kopfschmerz“. Eintrag unter „Neu in Praxisherz“.
- **Lesezugriff auf den Netzwerkspeicher für Module:** Ein Modul mit der Verbindung „ablage“ kann einzelne Dateien, die es dort abgelegt hat,
  zurückholen lassen (`$k->holen($ziel, $ordner, $name)`, `$k->geholt($kennung)`, `$k->geholtLoeschen($kennung)`, `$k->holenMoeglich()`). Der
  Dienst der Ablage (`ablage.holen`) holt die Datei mit Prüfung durch zweites Lesen nach `<Modul>/geholt/`, löscht auf dem Netzwerkspeicher
  nichts und versucht jede Anfrage genau einmal; der schnelle Durchlauf (alle 15 Sekunden) erledigt Anfragen sofort. Nicht abgeholte Dateien
  verschwinden nach einer Stunde. Die Zugangsdaten bleiben bei der Basis. Die Ordner `holen` und `geholt` legt die Basis beim Verteilen der
  Verbindungen an (nach dem Update einmal Einrichtung → Verbindungen speichern oder den Server neu starten, falls „Bilder holen“ im Sono
  „nicht eingerichtet“ meldet). Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`. Nur mit nachgebautem Netzwerkspeicher getestet.
- **Symbole für die Sonographie** in der Symboltabelle (Gruppe „Sonographie“: `sono-abdomen`, `sono-urogenital`, `sono-carotis`, `sono-echo`,
  `sono-venen`, `sono-schilddruese`).
- Mitgeliefertes Modul Sono 0.1.0-beta.6: Symbol je Untersuchungsart, Diagnosen an allen mitgelieferten Vorlagen, Beispiel zum Aussehen des
  Befund-PDF, Bilder auslagern und über den Lesezugriff zurückholen.
- Nicht auf der VM geprüft.

## 0.22.0-beta.186

- Mitgeliefert: Fragebogen 0.1.0-beta.28 (Antworten als eigener Eintragstyp in T2med: Familienanamnese, Sozialanamnese, Alkohol, mit „Pat:“ davor).
  Die Suche findet „Eintragstypen in T2med“. Nicht mit echtem T2med und nicht auf der VM geprüft.
- Versionstabelle im README berichtigt (Aufgaben stand nach einer Zusammenführung eine Nummer zu hoch).

## 0.22.0-beta.185

- **SMS nur an gültige Handynummern** (Wunsch des Nutzers): Überall, wo Praxisherz eine SMS verschickt, wird die Nummer der Form nach geprüft
  (deutsche Nummern nur mit Mobilvorwahl 015x/016x/017x, ausländische mit Ländervorwahl); Festnetznummern werden abgelehnt – auch zentral im
  Nachrichten-Ausgang für alle Module (`KienzleModul::smsSenden`, neu `KienzleModul::handy`). Knöpfe mit `data-handy="feld"` graut `core.js` aus,
  solange im genannten Feld keine gültige Handynummer steht (`Praxisherz.handy`). Basis: „Test-SMS senden“ unter Einrichtung → Verbindungen;
  „Code per SMS senden“ bei der Anmeldung ist ausgegraut, wenn im Konto keine gültige Handynummer steht.
- Mitgeliefert: Kasse 2.3.4-beta.98 (neue Einstellung: ohne gültige Handynummer und ohne Einwilligung in das Geburtsdatum per Post),
  Telefon 0.1.0-beta.68, Fragebogen 0.1.0-beta.27.
- Der Lizenzserver (SMS an die eigene Nummer der Verwaltung) ist nicht geändert. Nicht im Browser und nicht auf der VM geprüft.

## 0.22.0-beta.184

- **Praxislogo für Briefkopf:** Einrichtung → Praxisdaten hat einen neuen Abschnitt. Ein Admin hinterlegt dort einmal das Logo (PNG oder JPEG,
  höchstens 300 KB); Module, die es brauchen, bekommen es von der Basis (neue Verbindung `briefkopf`, `docs/MODULE-TOML.md`). Als Erstes nutzt
  es das Modul Sono im Kopf des Befund-PDF. Die Datei liest der Browser und schickt sie im Formular mit; geprüft werden Art, Größe und Dateianfang.
- **Seitenleiste:** Das Praxisherz-Logo oben sieht wieder aus wie im übrigen Design. Die Farbe der angemeldeten Person trägt nur noch der
  Bereich mit Avatar und Name darunter (Wunsch des Nutzers); beim Überfahren erscheint der Rahmen in derselben Farbe.
- Mitgeliefertes Modul Sono 0.1.0-beta.5 (Diagnosen an Bausteinen, Procedere, drei Aussehen für das Befund-PDF mit Praxislogo); die Suche
  findet „Praxislogo“, „Briefkopf“, „Diagnose“ und „Procedere“.
- Nicht auf der VM geprüft.

## 0.22.0-beta.183

- Mitgeliefert: Kasse 2.3.4-beta.97 (hinterlegter Versandweg als Abzeichen am Patientennamen, Schaltfläche „Wunsch“ grün und vorgewählt).
  Keine Änderung am Programm der Basis.

## 0.22.0-beta.182

- Mitgeliefertes Modul Sono 0.1.0-beta.4 (genormte Echo-Messwerte ohne Zuordnung, Bilder auf Wunsch zusätzlich als TIFF in die Akte, Aufrufe
  „Archiv“ und „Schnellstart“ aus T2med, Kennung der Untersuchungsart in der Warteliste); die Suche findet „Schnellstart“ und „TIFF“. Nicht auf der VM.

## 0.22.0-beta.181

- Mitgeliefert: Fragebogen 0.1.0-beta.26 (Editor: „+“ zwischen den Bausteinen, Seite springt nicht mehr, Bedingung „nicht leer“). Dazu gehört
  Briefkasten 0.1.0-beta.9. Keine Änderung am Programm der Basis.

## 0.22.0-beta.180

- Mitgeliefert: Kasse 2.3.4-beta.96, Fragebogen 0.1.0-beta.25, Signatur 0.1.0-beta.70 (Patient wählt beim Rechnungsversand per E-Mail, ob das
  Passwort per SMS kommt oder sein Geburtsdatum ist, und unterschreibt das; vorbelegt ist E-Mail mit SMS). Dazu Briefkasten 0.1.0-beta.8.
  Keine Änderung am Programm der Basis. Nicht am Pad, nicht im Browser am Handy und nicht auf der VM geprüft.

## 0.22.0-beta.179

- Mitgeliefertes Modul Sono 0.1.0-beta.3 (Vorbefund vorbelegt, Untersuchungsart Schilddrüse); die Suche findet „Schilddrüse“. Nicht auf der VM.

## 0.22.0-beta.178

- Mitgeliefert: Signatur 0.1.0-beta.69 und Kasse 2.3.4-beta.95 (Patient wählt den Rechnungsversand am Unterschriftenpad, wie im Fragebogen).
  Keine Änderung am Programm der Basis. Nicht am Pad und nicht auf der VM geprüft.

## 0.22.0-beta.177

- Mitgeliefert: Kasse 2.3.4-beta.94 (Fehler behoben: Rechnung per E-Mail ließ sich unter Ubuntu 26.04 nicht verschlüsseln).

## 0.22.0-beta.176

- **Öffnungszeiten und Feiertage kommen von selbst bei den Modulen an:** Die Basis verteilt Wochenzeiten, Schließungen und Feiertage jetzt einmal am
  Tag von selbst (beim ersten Aufruf der Startseite oder einer Modulseite). Bisher geschah das nur nach einer Änderung oder beim Öffnen der Seite
  Öffnungszeiten – ein neu installiertes Modul Personal kannte die Feiertage sonst nicht und zählte sie als Urlaubstage.
- Mitgeliefert: Fragebogen 0.1.0-beta.24 und Kasse 2.3.4-beta.93 (Patient wählt den Rechnungsversand im Fragebogen), Personal 0.1.0-beta.27.
- Nicht auf der VM geprüft.

## 0.22.0-beta.175

- Mitgeliefertes Modul Sono 0.1.0-beta.2 (Übernahme erkennt Dateinamen der Form `35_20261015-172937_1`; Arbeitsplätze ohne Gerätevorwahl). Nicht auf der VM.
- Nur Tests: Der Test „SFTP-Speicher als zweites Ziel“ (beta.172) scheiterte auf Rechnern mit `ssh-keygen`, weil sein erfundener Schlüssel dort geprüft wurde; deshalb entstand auf GitHub keine Vorabversion. Am Programm ändert sich nichts.

## 0.22.0-beta.174

- **Suche und „Neu in Praxisherz“** kennen die neuen Funktionen der Module: „SMS an Patienten“ (Telefon 0.1.0-beta.67) und
  „Rechnungsversand“ mit E-Mail, Sammelversand und Duplikat (Kasse 2.3.4-beta.92). An der Basis selbst ändert sich sonst nichts.

## 0.22.0-beta.173

- Neues mitgeliefertes Modul **Sono** 0.1.0-beta.1 (Ultraschall: Patient aus T2med auf die Warteliste des Sonogeräts, Bilder und Clips zurück in den
  Netzwerkordner je Patientennummer, Befund aus Bausteinen mit vorgewähltem Normalbefund, Messwerte vom Gerät, Vergleich mit Voruntersuchungen,
  PDF und Eintrag in die T2med-Akte, Anleitungen für die Geräte, Übernahme alter Bilderordner). Einzelheiten: `modules/sono/RELEASE.md`.
- Seitenleiste: Symbol für Sono; Suche findet die Seiten und Einstellungen von Sono und springt in die Untersuchungsliste.
- Vorschau und Bildskript kennen Sono (`scripts/modul-vorschau/init-sono.php`, Bilder `sono-start`, `sono-vergleich`, `sono-geraete`).
- Nicht an einem echten Sonogerät, nicht mit echtem T2med, nicht auf der VM geprüft.
- Test „Storage Box als zweites Ziel“ läuft jetzt auch auf GitHub (dort prüft `ssh-keygen` den erfundenen Testschlüssel); beta.172 wurde deshalb
  nicht als Vorabversion veröffentlicht.

## 0.22.0-beta.172

- **Onlinespeicher: Hetzner Storage Box oder anderer Speicher mit SFTP-Zugang als zweites Ziel** (Wunsch des Nutzers). Der Speicher wird wie ein
  Netzwerkspeicher unter Einrichtung → Verbindungen als SFTP-Ziel eingetragen (Storage Box: Port 23) und erscheint dann unter
  Einrichtung → Sicherung → „Onlinespeicher (zweite Sicherung)“ in der Auswahl. Eigenes Repository mit eigenem Passwort wie beim S3-Speicher;
  das Schlüsselblatt nennt Server, Port, Benutzer, Ordner, Fingerabdruck, das Passwort der Online-Sicherung und den SSH-Schlüssel.
  Wiederherstellen nach Totalausfall: `install.sh --wiederherstellen`, Auswahl SFTP, Frage nach der zweiten Sicherung mit „ja“.
  Der Speicher darf nicht zugleich das erste Ziel sein; SMB-Freigaben gehen als zweites Ziel nicht.
- Nur mit Tests und nachgebautem Speicher geprüft: **nicht mit einer echten Storage Box, nicht auf der VM.**

## 0.22.0-beta.171

- **Onlinespeicher als zweite Sicherung** (Einrichtung → Sicherung → „Onlinespeicher (zweite Sicherung)“, Wunsch des Nutzers): zusätzlich zum
  Netzwerkspeicher sichert Praxisherz in einen Speicher mit S3-Schnittstelle. Zur Auswahl stehen Hetzner Object Storage (Falkenstein, Nürnberg),
  IONOS Object Storage (Berlin, Frankfurt) und Synology C2 Object Storage (Europa; laut Anbieter Frankfurt), dazu „Anderer Anbieter“ mit eigener Adresse.
  - Eigenes restic-Repository mit **eigenem Passwort**; verschlüsselt wird auf dem Server, der Anbieter sieht nur verschlüsselte Daten.
  - Gesichert wird bei jeder Sicherung in beide Ziele, auch wenn das erste Ziel ausfällt. Wöchentlich aufräumen (gleiche Aufbewahrung) und prüfen.
    Fehler erscheinen als Warnung und gehen per E-Mail an die eingetragenen Empfänger.
  - **Schlüsselblatt:** neuer Abschnitt mit Anbieter, Adresse, Bucket, Ordner, Zugangsschlüssel, geheimem Schlüssel und dem Passwort der
    Online-Sicherung. Nach dem Einrichten liegt ein neues Blatt zum Drucken bereit.
  - Wiederherstellen nach Totalausfall auch aus dem Onlinespeicher (`install.sh --wiederherstellen`, Auswahl 5). Jede der beiden Sicherungen
    enthält das Passwort der anderen, damit danach beide weiterlaufen.
  - Zugangsdaten liegen nur für root auf dem Server (`/etc/kienzle/sicherung/einstellungen.json`, `passwort-online`), nie im Status, den das
    Webinterface liest, nie im Protokoll.
- Keine Entwürfe gezeigt (ein weiterer Ausklappbereich im vorhandenen Stil). Nur mit Tests und nachgebautem Speicher geprüft: **nicht mit einem
  echten Anbieter, nicht mit echtem restic gegen S3, nicht auf der VM.** Standorte der Anbieter aus deren Dokumentation (Dezember 2026);
  Datenschutz (AV-Vertrag) nicht rechtlich geprüft.

## 0.22.0-beta.170

- Mitgeliefertes Modul Personal 0.1.0-beta.26 (Urlaubsplan: Jahr des Teams als Kalender mit einem Strich je abwesender Person). Nicht auf der VM.

## 0.22.0-beta.169

- Mitgeliefertes Modul Personal 0.1.0-beta.25 (Hinweis auf verfallenden Resturlaub mit Bestätigung in der Personalakte; krank rot im
  Urlaubsplan; Urlaubsplan mit Woche, Monat und Jahr). Suche: „Resturlaub“, „verfällt“, „Jahresübersicht“, „Urlaubskalender“ führen zu
  Personal → Urlaub. Nicht auf der VM.

## 0.22.0-beta.168

- Mitgeliefertes Modul Personal 0.1.0-beta.24 (Heiligabend und Silvester je Vertragsstand mit Vorgabe nach Tarif; Vertragsstand „ohne Gehalt“
  für Gesellschafterinnen und Gesellschafter). Suche: „Gesellschafter“, „ohne Gehalt“ führen zu Personal → Team. Nicht auf der VM.

## 0.22.0-beta.167

- Öffnungszeiten: Das Paket `zeiten` für die Module enthält zusätzlich `feiertage` (von, bis, tage mit Datum und Name): alle gewählten Feiertage
  vom Vorjahr bis zwei Jahre voraus, auch vergangene und solche in einer Schließung. Personal 0.1.0-beta.23 zählt damit an keinem Feiertag einen
  Urlaubstag. Andere Module lesen das Feld nicht. Suche: „Heiligabend“, „Silvester“. Nicht auf der VM.

## 0.22.0-beta.166

- „Neu in Praxisherz“ und Suche in der Seitenleiste („Tarif“, „Gehaltstabelle“, „TV-Ärzte“ → Personal → Einstellungen → Tarif): Tarife mit
  Gültigkeit, Tabelle aus dem Tarifvertrag übernehmen, TV-Ärzte/VKA – Personal 0.1.0-beta.22. Sonst keine Änderung an der Basis.

## 0.22.0-beta.165

- „Neu in Praxisherz“: Dienstplan (Arbeitsplatz wechselt zu einer Uhrzeit, Filter nach MFA/Arzt, Farben der Arbeitsplätze) und Gehalt und Kosten
  (Filter, Stundenlohn mit Krankheitstagen) – Personal 0.1.0-beta.21, Aufgaben 0.1.0-beta.26. `docs/MODUL-SCHNITTSTELLE.md`: `plaetze.json` kann je
  Arbeitsplatz `farbe` (1–20) nennen. Sonst keine Änderung an der Basis.

## 0.22.0-beta.164

- „Neu in Praxisherz“ und Suche: Urlaubsberechnung mit Rechenzettel, Zuschlägen, gesetzlichem und vertraglichem Urlaub sowie Sonderurlaub
  (Personal 0.1.0-beta.20). Sonst keine Änderung an der Basis.

## 0.22.0-beta.163

- **Meine Farbe: 20 Farben, Wahl am Avatar (Wunsch des Nutzers):** Unter „Mein Konto“ klappt ein Klick auf den runden Avatar mit den Initialen die
  Farbwahl auf; den eigenen Bereich „Meine Farbe“ gibt es nicht mehr. Zur Wahl stehen jetzt 20 statt 10 Farben (neu: Dunkelblau, Indigo, Lila, Weinrot,
  Braun, Dunkelgrün, Petrol, Himmelblau, Anthrazit, Magenta; weiße Schrift bleibt darauf lesbar). Module erhalten Farben bis 20
  (`KienzleModul::menue|personen`). Ohne eigene Wahl kann sich die bisher zugeteilte Farbe einzelner Konten ändern.
  Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.22.0-beta.162

- **„Mein Konto“ nur noch einmal in der Seitenleiste (Wunsch des Nutzers):** Der Eintrag unter dem Suchfeld entfällt; zu „Mein Konto“ führt der
  farbige Kopf mit Avatar und Name (darunter klein „Mein Konto“ und, wenn abweichend, der Anmeldename). `core.js` liest den Anmeldenamen jetzt aus
  `a.side-person[data-login]`. Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.161

- „Neu in Praxisherz“ und Suche: Dienstplan mit Balken, Pausen mit Uhrzeit, Arbeitsplatz je Block und Tagesansicht (Personal 0.1.0-beta.18).
  `docs/MODUL-SCHNITTSTELLE.md`: `dienstplan.json` nennt bei wechselndem Arbeitsplatz je Block eine Zeile. Sonst keine Änderung an der Basis.

## 0.22.0-beta.160

- **Farbe je Person – man sieht sofort, wer angemeldet ist (Entwurf B):** Der Kopf der Seitenleiste trägt jetzt die Farbe der angemeldeten Person, mit
  Avatar und Name (Klick führt zu „Mein Konto“); das gilt auf allen Seiten der Basis und der Module. Jede Person wählt ihre Farbe unter „Mein Konto →
  Meine Farbe“ aus zehn Farben; ohne Wahl vergibt Praxisherz die Farben der Reihe nach, damit sich die Konten von Anfang an unterscheiden. Die
  Praxisleitung kann die Farbe unter „Benutzer und Gruppen“ im Konto der Person ändern. Dieselbe Farbe haben die Avatare in der Benutzerliste, unter
  „Wer arbeitet jetzt?“ auf der Anmeldeseite und im Modul Personal (ab 0.1.0-beta.17).
- **Nur noch eine Handynummer:** Die Felder „Handynummer“ und „Handynummer für SMS-Code (Ersatz)“ unter „Mein Konto“ sind zusammengeführt. Der SMS-Code
  für Admin-Konten geht an die eine Handynummer des Kontos. Eine bisher nur für den SMS-Code hinterlegte Nummer wird übernommen und gilt weiter, bis Sie
  eine andere speichern. Für den SMS-Code muss die Nummer als Handynummer lesbar sein (01701234567 oder +491701234567); sonst weist die Seite darauf hin.
- Module: Menü-Kopf mit `name` und `farbe`, Personenliste mit `farbe` je Person (`$k->personen()`, 0 = unbekannt).
- Nur mit Tests und in der lokalen Vorschau (Chromium, auch 390 px) geprüft, nicht auf der VM. Nach dem Update einmal neu laden, falls die Seitenleiste
  noch die alte Darstellung zeigt.

## 0.22.0-beta.159

- „Neu in Praxisherz“ und die Suche der Seitenleiste kennen die neuen Schichten je Person und die Muster über mehrere Wochen im Dienstplan
  (Modul Personal ab 0.1.0-beta.16); mitgeliefertes Modul Personal in dieser Fassung.

## 0.22.0-beta.158

- **Handynummer im Benutzerkonto:** Unter „Mein Konto“ gibt es den Bereich „Handynummer“ (nur Ziffern, Leerzeichen und + / ( ) -; leer entfernt sie).
  E-Mail-Adresse und Handynummer werden damit an einer Stelle gepflegt; das Modul Personal (ab 0.1.0-beta.15) übernimmt beide in die Personalakte.
- **Module:** `[web] personen = "kontakt"` in `module.toml` liefert wie `"alle"` alle aktiven Konten, dazu je Konto die bestätigte E-Mail-Adresse und die
  Handynummer (`$k->personen()` mit `email` und `handy`). Nur für Module, die das brauchen (derzeit Personal); alle anderen bekommen wie bisher keine
  Kontaktdaten. Nach einer Änderung im Konto wird die zwischengespeicherte Personenliste sofort verworfen.
- Suche in der Seitenleiste: „Handy“, „Mobilnummer“ führen zu Mein Konto → Handynummer.
- **Nicht geprüft:** auf der VM und mit echtem nginx; nur Tests. Vorab wurden keine Entwürfe gezeigt.

## 0.22.0-beta.157

- „Neu in Praxisherz“ und Suche: Rechner für den Beginn der Berufsjahre (Personal 0.1.0-beta.14). Sonst keine Änderung an der Basis.

## 0.22.0-beta.156

- **Praxisurlaub für alle Mitarbeiter:** Bei einer Schließung der Art „Urlaub“ (Praxis → Öffnungszeiten) gibt es den Haken „Bei allen Mitarbeitern in diesem
  Zeitraum Urlaub eintragen“. Das Modul Personal (ab 0.1.0-beta.13) trägt den Zeitraum dann bei jeder Person als genehmigten Urlaub ein, bei Teilzeit nur an den
  Arbeitstagen. Nur bei ganztägiger Schließung; im Paket `zeiten` steht dafür das neue Feld `personal` je Eintrag (ältere Module übergehen es).
- **Nicht geprüft:** auf der VM; nur Tests. Vorab wurden keine Entwürfe gezeigt.

## 0.22.0-beta.155

- „Neu in Praxisherz“: Eintrag zur Übersicht bei Urlaubsanträgen (Personal 0.1.0-beta.12). Vorschau der Module: Die Beispieldaten für Personal ließen sich an
  manchen Wochentagen nicht anlegen (behoben). Sonst keine Änderung an der Basis.

## 0.22.0-beta.154

- „Neu in Praxisherz“: Eintrag zu den mitgelieferten Scores (Fragebogen 0.1.0-beta.23). Sonst keine Änderung an der Basis.

## 0.22.0-beta.153

- „Neu in Praxisherz“: Eintrag zum Urlaub bei Teilzeit und zum Zusatzurlaub (Personal 0.1.0-beta.11); Suchwörter „Teilzeit“, „Zusatzurlaub“, „Schwerbehinderung“,
  „Rundung“. Sonst keine Änderung an der Basis.

## 0.22.0-beta.152

- „Neu in Praxisherz“: Eintrag zum Urlaubsantrag mit Freizeitausgleich und Kalender (Personal 0.1.0-beta.10); Suchwörter „FZA“, „Freizeitausgleich“, „abfeiern“
  führen zur Urlaubsseite. Sonst keine Änderung an der Basis.

## 0.22.0-beta.151

- „Neu in Praxisherz“: Eintrag zum Schiebeschalter in den Vorlagen des Fragebogens (Fragebogen 0.1.0-beta.22), Suchwörter „einschalten“, „ausschalten“, „aktivieren“
  führen zu den Vorlagen. Sonst keine Änderung an der Basis.

## 0.22.0-beta.150

- „Neu in Praxisherz“: Eintrag zu den zwei neuen Fragebogen-Mustern (Fragebogen 0.1.0-beta.21). Sonst keine Änderung an der Basis.

## 0.22.0-beta.149

- Nur Versionsstand zum Briefkasten 0.1.0-beta.7 (Test läuft auch ohne Node). Keine Änderung an der Basis.

## 0.22.0-beta.148

- „Neu in Praxisherz“: Eintrag zur größeren Darstellung des Fragebogens auf Tablets und zur wählbaren Schriftgröße (Briefkasten 0.1.0-beta.6).
  Sonst keine Änderung an der Basis.

## 0.22.0-beta.147

- „Neu in Praxisherz“: Eintrag zum neuen QM-Handbuch (ein Baum mit Ordnern und Dokumenten, Verschieben per Ziehen, „+“ an jedem Ordner; QM 0.1.0-beta.17),
  Suchwörter „verschieben“ und „Unterordner“ führen zum Handbuch. Zusammenführung mit `beta`. Sonst keine Änderung an der Basis.

## 0.22.0-beta.146

- „Neu in Praxisherz“ und `docs/MODUL-SCHNITTSTELLE.md` kennen den Kommentar zu Scores (Fragebogen 0.1.0-beta.20, Platzhalter `{{kommentar}}`).
  Sonst keine Änderung an der Basis.

## 0.22.0-beta.145

- Nur Versionsstand: Fragebogen 0.1.0-beta.19 (Schalter der Scores farbig, „+ Tablet“ beim Ausgeben). Keine Änderung an der Basis.

## 0.22.0-beta.144

- Suche und „Neu in Praxisherz“ kennen den Reiter „Patientenbefragung“ im QM (QM 0.1.0-beta.16, Fragebogen 0.1.0-beta.18); Austauschordner `fragebogen_qm` in
  `docs/MODUL-SCHNITTSTELLE.md` beschrieben; Vorschau und Bildschirmfoto `qm-befragung`. Sonst keine Änderung an der Basis.

## 0.22.0-beta.143

- Suche und „Neu in Praxisherz“ kennen die neue Seite „Scores“ des Moduls Fragebogen (Fragebogen 0.1.0-beta.17); Format der Score-Datei in
  `docs/MODUL-SCHNITTSTELLE.md`; Vorschau mit drei erfundenen Beispiel-Scores, Bilder `fragebogen-scores.png` und `fragebogen-score-editor.png`. Sonst keine Änderung an der Basis.

## 0.22.0-beta.142

- „Neu in Praxisherz“ nennt das Einlesen großer Listen im Telefonbuch (Telefon 0.1.0-beta.66: Fortschrittsbalken, Ziehen und Ablegen). Sonst keine Änderung an der Basis.

## 0.22.0-beta.141

- Suche und „Neu in Praxisherz“ kennen den Knopf „Praxis bewerten“ der Homepage (Homepage 0.1.0-beta.21, Fragebogen 0.1.0-beta.16); Austauschordner
  `fragebogen_homepage` in `docs/MODUL-SCHNITTSTELLE.md` beschrieben. Sonst keine Änderung an der Basis.

## 0.22.0-beta.140

- Suche oben links und „Neu in Praxisherz“ kennen das neue Telefonbuch des Moduls Telefon (Telefon 0.1.0-beta.65: feste Nummern, Patienten bearbeiten, Liste aus T2med einlesen).
  Vorschau und Bilder: `telefon-telefonbuch.png`, feste Nummern in den Beispieldaten. Sonst keine Änderung an der Basis.

## 0.22.0-beta.139

- **Suche und „Neu in Praxisherz“** kennen die neuen Seiten des Moduls Fragebogen (ab Fragebogen 0.1.0-beta.15): „Tablet“, „iPad“, „Wartezimmer“ führen zu
  Fragebogen → Einstellungen → Tablets; „Bewertung“, „Zufriedenheit“, „Feedback“, „Aushang“ zur Praxisbewertung. Versionstabelle im Haupt-README nachgezogen.
- Sonst keine Änderung an der Basis.

## 0.22.0-beta.138

- „Neu in Praxisherz“: Einträge zur Warteliste beim Scannen und zu großen QR-Etiketten (Aufgaben 0.1.0-beta.25) sowie zum Umbenennen von Dokumenten der Personalakte
  (Personal 0.1.0-beta.9). Sonst keine Änderung an der Basis.

## 0.22.0-beta.137

- **Bilder für Sprachablauf, Anrufe und Rufgruppen des Telefons** (Wunsch des Nutzers): drei neue Bilder in `docs/screenshots`, eingebunden im Haupt-README und im README des Moduls Telefon.
  Die lokale Vorschau schaltet dafür Sprachmenü und Rufgruppen ein (erfundene Zeiten, erfundene bestätigte Teilnahme) und zeigt auf der Seite „Anrufe“ einen erfundenen Stand
  statt der Verbindung zur Anlage. Das Erklärvideo hat drei Szenen dazu. Die Versionstabelle im Haupt-README ist nachgezogen.
- Keine Änderung am Programm. Die Bilder stammen aus der Vorschau, nicht von einer echten Anlage.

## 0.22.0-beta.136

- **Lizenz:** Abschnitt 6 und Anhang nennen nur noch die aus Kienzlefax übernommenen Teile (MIT, Copyright wie im Original); die Teile aus t2med-sumup und
  t2med-terminzettel (ohne Lizenz veröffentlicht) werden durch eigenen Code ersetzt. Die Lizenzdatei liegt zusätzlich in den Modulen Fax, Telefon und Terminzettel;
  der Test hält alle Kopien gleich. Neu: `CONTRIBUTING.md` (Beiträge nur unter MIT, kein Code ohne Lizenz). Stand der Herkunft: `docs/PLAN-EIGENER-CODE.md`.
- **Eigener Code statt Übernahme (Basis):** Die wenigen Stellen aus t2med-sumup sind neu geschrieben: `core/php/Command.php` (ganz), `core/php/Database.php`
  (Verbindung, `migrate`, `query`, `one`, `transaction`; nebenbei: scheitert `BEGIN`, bleibt die Verschachtelungstiefe nicht mehr hängen, ein gescheitertes `ROLLBACK`
  verdeckt den ersten Fehler nicht), `core/client/install-linux.sh`, Abschnitte von `install-windows.ps1` (Architektur, Prüfsumme, Aufrufadressen) und des Go-Starters
  (Felder heißen intern `ServerAdresse`/`StarterSchluessel`, JSON-Namen unverändert). Neue Tests für verschachtelte Transaktionen und `Command`.
  Mit Tests geprüft; **`install-windows.ps1` nicht unter Windows, nichts auf der VM.**

## 0.22.0-beta.135

- **Einrichtung → T2med:** eigener Reiter „Drittanbieter-Anbindung“ vor „Funktionsleiste“ mit der Anleitung „Drittanbieter-Zugriffe verwalten“ und allen Aufrufadressen (FHIR-Platzhalter). Der Reiter „Funktionsleiste“ beschreibt nur noch den Knopf. Verweise (Arbeitsplätze, Suche) zeigen auf den neuen Reiter. Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.134

- **Beschreibungen und Bilder auf dem aktuellen Stand** (Wunsch des Nutzers): Alle Bilder in `docs/screenshots` sind mit dem heutigen Stand neu erzeugt. Neu sind Bilder vom Praxisaushang
  und von der Anmeldung mit Mitarbeiterkarte; das Schaubild oben im README zeigt jetzt auch Personal und Fragebogen. Das Haupt-README nennt die aktuellen Versionen, das Modul Fragebogen
  (mit Bildern), die Suche nach Einstellungen, den Praxisaushang, die Mitarbeiterkarte und die Prüfung im Dienstplan.
- Die README-Dateien aller Module sind nachgezogen; statt einer Versionsnummer, die immer wieder veraltete, steht dort der Verweis auf die Release-Notizen.
- Bildskripte: Die Basis-Seiten zeigen alle zehn Module in der Seitenleiste; das Erklärvideo hat Szenen für Aushang, Mitarbeiterkarte und Fragebogen.
- Keine Änderung am Programm. Sprachablauf, Anrufe und Rufgruppen des Telefons haben weiter kein Bild (die lokale Vorschau zeigt sie nur leer).

## 0.22.0-beta.133

- **Dokumentation:** `docs/PLAN-EIGENER-CODE.md` – was die MIT-Lizenz für den von Thomas Kienzle übernommenen Code erlaubt (Verkauf ohne Vertrag,
  Pflicht: MIT-Hinweis mitliefern), Bestand der übernommenen Teile und Plan: Hinweis auch in den Modularchiven von Fax, Telefon und Terminzettel,
  Regel für künftige Beiträge, optional interne Namen und Neubau. Keine Änderung am Programm. Keine Rechtsberatung.

## 0.22.0-beta.132

- **Suche in der Seitenleiste findet Einstellungen besser:** Sie finden jetzt auch einzelne Einstellungen mit eigenen Worten, zum Beispiel „Sichtschutz“ (Einrichtung → Sicherheit → Karten),
  „Töne“ oder „Ton aus“ (Mein Konto → Hinweise), „Rechner sperren“, „Etiketten“, „Lizenz“, „Abmeldung“. Die Suche verzeiht Mehrzahl und Endungen („Töne“ findet „Ton“) und beide
  Schreibweisen der Umlaute; Treffer im Titel stehen oben. Neu im Index: die Einstellungen des eigenen Kontos (für alle Konten, mit Sprung direkt zur Zeile) und viele einzelne
  Einstellungsbereiche der Module (Telefon, Kasse, Signatur, Personal, Fax, Fragebogen, Homepage, Terminzettel).
- Ein Sprungziel, das eine Ausklappzeile umschließt, öffnet diese Zeile.
- Nicht auf der VM geprüft. Die Suche kennt nur die im Index eingetragenen Einstellungen (`View::SUCHE_BASIS`, `SUCHE_KONTO`, `SUCHE_MODULE`), nicht jeden einzelnen Schalter.

## 0.22.0-beta.131

- **Neuigkeiten und Vorschau:** Eintrag unter „Neu in Praxisherz“ zum Dienstplan (Ruhezeit und Höchstarbeitszeit, Personal 0.1.0-beta.6); die Beispieldaten der Modul-Vorschau
  zeigen eine solche Warnung. Sonst unverändert. Nicht auf der VM geprüft.

## 0.22.0-beta.130

- **Suche und Neuigkeiten:** Seiten „Dienstplan“ und „Diensttausch“ des Moduls Personal (Personal 0.1.0-beta.5) in der Suche der Seitenleiste; Einträge unter „Neu in Praxisherz“
  (Dienstplan, Freigabe von Zeitkorrekturen). Sonst unverändert. Nicht auf der VM geprüft.

## 0.22.0-beta.129

- **Neuigkeiten:** Einträge zum Scannen von Packungen und zur Suche in langen Auswahlfeldern im Modul Aufgaben (Aufgaben 0.1.0-beta.22).

## 0.22.0-beta.128

- **Suche und Neuigkeiten:** Seiten „Urlaub“ und „Stundenkonto“ des Moduls Personal (Personal 0.1.0-beta.4) in der Suche der Seitenleiste; Eintrag unter „Neu in Praxisherz“.
- **Neuigkeiten:** Eintrag zu den Gesprächsvorlagen im Modul Personal (Personal 0.1.0-beta.3).
- **Nachfrage zur Zeiterfassung:** Meldet ein Modul in seiner Hinweis-Antwort das Feld `stempel` (Personal ab 0.1.0-beta.2), fragt die Basis nach der Anmeldung einmal am Tag
  „Arbeitsbeginn jetzt stempeln?“ und beim Abmelden unter „Mein Konto“ „Arbeitsende jetzt stempeln?“. Gestempelt wird nur auf Knopfdruck. „Benutzer wechseln“ fragt bewusst nicht.
  Beschreibung in `docs/MODUL-SCHNITTSTELLE.md`.
- **Personenliste für Module:** `[web] personen = "alle"` liefert auch aktive Konten, die noch kein Recht im Modul haben (ohne Rechte in der Liste). Anlass: Beim Anlegen einer Personalakte
  stand unter „Konto in Praxisherz“ nur das eigene Konto zur Wahl.
- Suche der Seitenleiste findet die Zeiterfassung im Modul Personal.
- Mit Tests und im Browser (nachgestellte Antworten) geprüft; nicht auf der VM.

## 0.22.0-beta.127

- **Feste Farbstufen:** Die Basis legt ihre Farben oben in `core.css` als Variablen fest (`--weiss`, `--grau-1…12`, `--gruen-1…10`, `--rot-1…11`, `--gelb-1…6`, `--blau-1…6`; hell = kleine Zahl) und nutzt sonst keine
  Einzelwerte mehr. Aus knapp 300 verschiedenen Farbwerten in Basis und Modulen sind 46 geworden; ähnliche Töne sind auf die nächste Stufe angeglichen. Die bisherigen Namen (`--teal`, `--line`, `--soft`, `--muted`,
  `--error`, `--ok`) bleiben und verweisen auf die Stufen. Module schreiben denselben Wert aus (sie müssen auch mit einer älteren Basis richtig aussehen). Test `test_farbstufen`.
- Im Browser geprüft (Bildschirmfotos neu), nicht auf der VM.

## 0.22.0-beta.126

- **Sichtschutz statt Sperre** (Wunsch des Nutzers, 02.12.2026; Wahl: Entwurf A „schwarz mit Uhrzeit“ als Vorgabe, Entwurf C „Praxisfarbe mit Praxisname“ je PC
  wählbar): Wird die Mitarbeiterkarte abgenommen, deckt der Agent alle Bildschirme des PCs mit einer ruhigen Seite ab. Windows bleibt angemeldet, die Programme
  laufen weiter; legt jemand eine Karte auf und wird sie anerkannt, verschwindet die Seite und man arbeitet an derselben Stelle weiter.
- **Zweiter Weg ohne Karte:** Eine beliebige Taste zeigt auf der Seite ein Feld für Anmeldename und Passwort. Geprüft wird am Server
  (`POST /agent/sichtschutz`, `Auth::passwortPruefen`, dieselben Bremsen wie bei der Anmeldung); der PC weist sich mit einer Marke aus, die der Agent zur letzten
  anerkannten Karte bekommen hat (in der Datenbank nur als Prüfsumme). Der Agent erfährt das Ergebnis bei seiner nächsten Abfrage (`sichtschutz_offen`) und
  nimmt dann auch ein vorgemerktes Sperren zurück. In Praxisherz selbst meldet man sich danach wie gewohnt im Browser an.
- **Einrichtung → Sicherheit → Karten:** „Sichtschutz“ und „Aussehen“ allgemein und je PC (Wie oben / Sichtschutz / Kein Sichtschutz); zusammen mit „Rechner
  sperren“ und der Verzögerung ergibt das je PC: nichts, nur Sichtschutz, Sichtschutz und nach einigen Minuten die Windows-Sperre, oder sofort sperren.
  Verzögerung jetzt bis 1800 Sekunden. `Karten::sichtschutz|aussehen|schutzRegel|schutzPlatz|schutzOeffnen|schutzOffen`.
- **Praxisherz-Agent 2.6.0:** Der Dienst schreibt `sichtschutz.json` in den Datenordner (`schutz.go`); das Symbol-Programm (`--tray`) zeigt das Fenster über alle
  Bildschirme (`schutz_windows.go`) und schluckt, solange es sichtbar ist, Windows-Tasten, Alt+Tab, Alt+Esc, Alt+F4, Alt+Leertaste und Strg+Esc.
- **Grenzen:** Der Sichtschutz schützt vor Blicken und schnellem Zugriff, er ist keine Sperre: Strg+Alt+Entf lässt sich unter Windows nicht abfangen, und läuft
  das Symbol-Programm nicht, erscheint keine Seite. Deshalb zusätzlich „Rechner sperren“ nach einigen Minuten einstellen. Nach dem Aufheben mit Passwort
  liegt kein Sichtschutz mehr, bis wieder eine Karte aufgelegt und abgenommen wird.
- **Nicht unter Windows geprüft** (auch nicht das Fenster selbst): Logik, Datei, Eingabefeld und Server sind getestet (`core/client/starter/schutz_test.go`,
  `tests/php/karten.php`), das Programm ist für Windows übersetzt. Nur unter Windows; macOS und Linux haben noch keinen Kartenleser.

## 0.22.0-beta.125

- **Karten: „Rechner sperren“ je PC und mit Verzögerung** (Wunsch des Nutzers, 02.12.2026). Einrichtung → Sicherheit → Karten: allgemein „Sperren erst nach …
  Sekunden“ (0 = sofort, höchstens 600); in der Liste „PCs mit Kartenleser“ je PC „Wie oben / Sperren / Nicht sperren“ und eine eigene Verzögerung
  (`Karten::platzRegel|platzSpeichern|sperrRegel`, Einstellungen `karte.verzoegerung`, `karte.platz.<id>`, Aktion `platz-regel`). Die Spalte „Gilt“ zeigt, was am PC wirkt.
- Abgemeldet wird in Praxisherz weiterhin sofort beim Abnehmen; die Verzögerung betrifft nur den Sperrbildschirm. Legt in dieser Zeit die nächste Person ihre
  Karte auf und wird sie anerkannt, sperrt der Rechner nicht (Wechsel am Empfang). Andere Programme auf dem Bildschirm bleiben bis zum Sperren sichtbar.
- **Praxisherz-Agent 2.5.1:** Antwort des Servers mit `sperren_nach` (Sekunden); der Agent merkt das Sperren vor und führt es nach der Frist aus (`karte.go`,
  `sperrenWennFaellig`), nimmt höchstens 600 Sekunden an und vergisst die Vormerkung, wenn die Kartenanmeldung ausgeschaltet wird.
- Nur mit Tests geprüft (nachgebaute Karte und nachgebauter Leser); nicht mit echter Karte, echtem Leser oder unter Windows.

## 0.22.0-beta.124

- **Kontrast:** Grauer Text (`--muted` und die festen Grautöne) ist jetzt `#5c6e69` und erreicht auf Weiß und auf dem Seitenhintergrund mindestens 4,5:1 (vorher teils darunter). Test `test_kontrast_grauer_text`.
- **Feste Stufen für abgerundete Ecken:** 0, 2, 4, 6, 8, 10, 12, 14, 16 px und 999 px (rund); Zwischenwerte in Basis und Modulen angeglichen. Test `test_radien`.
- **Einstellungs-Gerüst nachträglich einrichten:** `Praxisherz.einst(kasten)` baut die Bereichsleiste auch für Inhalte, die ein Modul erst per Skript erzeugt (Kasse 2.3.4-beta.87); Zustand der Punkte auch aus `.mark-icon.error|open`.
  Einträge der Leiste stehen immer linksbündig.
- Im Browser geprüft (PC und 390 px), nicht auf der VM. Feste Stufen für Farben (Variablen statt Einzelwerten) stehen noch aus.
- **Bilder und README neu:** Alle Bildschirmfotos in `docs/screenshots` sind mit dem aktuellen Stand neu erzeugt (nur erfundene Daten), dazu das neue Bild „Telefon – Einstellungen“; die Modultabelle im README nennt wieder die aktuellen Versionen, die Szenenliste des Erklärvideos ist ergänzt.


## 0.22.0-beta.123

- **Anmelden mit Mitarbeiterkarte** (Wunsch des Nutzers, 02.12.2026; Beschreibung `docs/KARTENANMELDUNG.md`): Karte auf den Leser am PC legen = angemeldet,
  Karte abnehmen = abgemeldet; auf Wunsch sperrt der Agent dabei den Rechner (Windows-Sperrbildschirm). Karten: MIFARE DESFire EV2/EV3; die Karte wird bei jedem
  Auflegen vom Server mit AES geprüft (`core/php/Desfire.php`), der Agent reicht nur Befehle durch (`POST /agent/karte`), am PC liegt kein Schlüssel. Der Schlüssel
  je Karte wird aus einem Hauptschlüssel der Praxis und der Kartennummer berechnet; in der Datenbank stehen weder Kartennummern noch Kartenschlüssel.
- **Einrichtung → Sicherheit → Karten:** einschalten, „Rechner sperren beim Abnehmen“, Passwort zusätzlich (einmal am Tag / nie / immer), Karten anlernen und
  entfernen, Browser eines PCs mit seinem Leser verbinden (einmal je PC durch einen Admin; Cookie `ph_leser`). Konten mit Admin-Rechten brauchen immer mindestens
  einmal am Tag die volle Anmeldung; nach einer Kartenanmeldung fragen Einstellungen und heikle Aktionen zusätzlich nach dem Passwort.
- Sitzungen einer Karte enden sofort beim Abnehmen, beim Ausschalten und wenn sich der Agent 90 Sekunden nicht meldet. Seiten wechseln dann von selbst zur Anmeldung
  (`body[data-karte]`, Abfrage alle 3 Sekunden; für Module im Menü-Kopf `karte`).
- **Praxisherz-Agent 2.5.0:** beobachtet unter Windows den Kartenleser (PC/SC über `winscard.dll`, ohne Zusatzpakete), `karte.go`, `karte_windows.go`.
  macOS und Linux: noch kein Kartenleser (der Agent bräuchte dort die Bibliotheken des Systems); die Einstellung „Rechner sperren“ ist vorbereitet.
- Datenbank der Basis: Fassung 6 (Tabellen `karten`, `karten_lage`, `karten_browser`, `karten_sitzungen`, `karten_vorgaenge`).
- **Nicht mit echter Karte, echtem Leser oder unter Windows geprüft:** Die Tests rechnen gegen eine nachgebaute Karte (`tests/php/karten.php`) und einen
  nachgebauten Leser (`core/client/starter/karte_test.go`). Vor dem Einsatz bitte mit einem Leser und wenigen Karten ausprobieren. Anmeldung in T2med mit der
  Karte ist nur geplant (siehe Beschreibung), nicht gebaut.
## 0.22.0-beta.122

- **Neues Modul „Personal“** (0.1.0-beta.1) wird mitgeliefert: Personalakte, Vertrag und Gehalt nach Tarif, Fortbildungen, Gespräche, Dokumente und Fristen (Einzelheiten: `modules/personal/RELEASE.md`).
  Die Basis kennt dafür das Symbol in der Seitenleiste und die Seiten des Moduls in der Suche.
- Mit Tests und im Browser (lokale Vorschau) geprüft; nicht auf der VM.

## 0.22.0-beta.121

- **Neues Symbol** `vorrat` (Paket) in der gemeinsamen Tabelle, für die Seite „Vorrat“ des Moduls Aufgaben (0.1.0-beta.18).
- Suche der Seitenleiste findet „Vorrat“ (Notfallkoffer, Medikamente, Ablaufdatum, SSB) im Modul Aufgaben.
- „Neu in Praxisherz“: Eintrag zu Vorrat, Gruppen und SSB.

## 0.22.0-beta.120

- **Feste Schriftstufen** (Paket 3, A8/B6): Basis und Module nutzen am Bildschirm nur noch 12, 13, 14, 15, 16, 18, 20, 24, 28 und 32 px; Zwischengrößen (12,5 · 13,5 · 17 · 21 …) sind angeglichen,
  nichts ist mehr kleiner als 12 px (Ausnahme: Beschriftung der Leiste unten am Handy). Test `tests/core/test_schrift.py` hält das fest; Druck- und Etikettenstile sind ausgenommen.
- Stichproben im Browser (PC und 390 px); nicht auf der VM. Farbkontraste sind noch nicht einzeln nachgemessen.

## 0.22.0-beta.119

- **Einstellungs-Leiste auch vom Server gebaut:** Die Bereichsleiste links (`.einst-nav`) gibt es jetzt auch als Links mit Zwischenüberschriften (`.einst-gruppe`) und grauem Punkt für „ausgeschaltet“
  (`.einst-pkt.grau`) – für Module, deren Einstellungen auf mehreren Seiten liegen (Telefon 0.1.0-beta.56).
- **Drei neue Symbole** in der gemeinsamen Tabelle: `ansage` (Lautsprecher), `musik`, `tasten`.
- Suche der Seitenleiste: Ziele des Telefons heißen wie die neuen Bereiche.
- Mit Tests und im Browser (lokale Vorschau) geprüft; nicht auf der VM.

## 0.22.0-beta.118

- **Abo-Rechner mit den Preisen des Lizenzservers:** Die Lizenzprüfung liefert jetzt die Preisangaben des Tarifs mit (Grundpreis, Preis je weiterer Stelle,
  Nachlass im Jahresabo; Lizenzserver 0.1.0-beta.12). Rechner, Preistext und „Jährlich zahlen – … % günstiger“ auf der Lizenzseite nutzen sie (`Lizenz::tarif`,
  `Lizenz::preisCent(…, $tarif)`, `kienzle-lizenz` übernimmt das Feld `tarif` geprüft). Ohne Angabe (älterer Lizenzserver) gelten die bisherigen festen Preise.
- Mit Tests geprüft (auch von Ende zu Ende mit dem echten Lizenzserver); nicht auf der VM.

## 0.22.0-beta.117

- **Einheitlicher Leerzustand** (Paket 3): Hinweise wie „Noch keine …“ stehen überall in demselben ruhigen Kasten (`p.leerstand`); neu `KienzleModul::leer(symbol, text, knopf)` bzw. `Symbole::leer` mit Symbol und Knopf.
- Mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.116

- **Einstellungen der Module einheitlich, zweiter Teil:** Das Gerüst `data-einst` versteht jetzt auch Seiten aus Karten (`section.card` mit Überschrift). Fax, Homepage und Fragebogen nutzen es.
- Mit Tests und im Browser geprüft, nicht auf der VM.

## 0.22.0-beta.115

- **Einheitliche Symbole in Basis und allen Modulen** (Wunsch des Nutzers, Paket 1 der Vereinheitlichung): eine Tabelle `core/php/Symbole.php` mit rund 85 Symbolen, Strichstärke überall 2.
  Module holen sie mit `KienzleModul::symbol()` (neue Schnittstelle `core_api = "3"`, `core/API`), Skripte mit `Praxisherz.symbol()` bzw. aus `/assets/symbole.svg`. Emoji und Zeichen als Symbol
  (Karte, Geld, Zahnrad, Herz, Brief, Hörer, Stern) sind durch gezeichnete Symbole ersetzt. Neuer Test `tests/core/test_symbole.py` lehnt eigene Zeichnungen, Emoji und andere Strichstärken in Modulen ab.
- **Patient aus T2med überall gleich gekennzeichnet** (Wunsch des Nutzers): Marke mit rotem Herz und „T2med“ (`.tag.t2med`, `KienzleModul::t2medMarke()`, `Praxisherz.t2medMarke()`).
- **Datumsfelder mit Tasten** (Wunsch des Nutzers): h = heute, g = gestern, m = morgen, + und − springen einen Tag; gilt auf allen Seiten der Basis und der Module im Rahmen.
- **Schließungen: Vertretungspraxen per „Weitere Vertretungspraxis“ ergänzen**, ohne vorher zu speichern; Von und Bis jeder Zeile sind mit dem ganzen Zeitraum vorbelegt und folgen ihm, solange sie niemand von Hand ändert.
- Letzte Anrede in Du-Form berichtigt (Verbindungen).
- Mit Tests und im Browser (Chromium) geprüft, nicht auf der VM.
- **Rückfragen ohne Browser-Fenster** (Paket 2, erster Teil): `data-frage="…?"` an Knopf oder Formular fragt an Ort und Stelle mit ✓/✕ (wie `data-loeschen`, neutrale Farbe); `Praxisherz.meldung(text, ok, bei)` ersetzt `alert()`. Fax, Telefon, QM, Homepage und Signatur nutzen das; die Kasse folgt mit den Geld-Rückfragen.
- **Ein Zähler- und ein Meldungs-Stil** für Basis und Module (rot = jetzt handeln, grau = zur Kenntnis; grün/rot umrandete Meldungen), deutlicherer Fokusrahmen bei Tastaturbedienung.
- **Ladezustand am Knopf:** Nach dem Absenden zeigt der Knopf, dass gearbeitet wird, und nimmt keinen zweiten Klick an (`aria-busy`, `data-ohne-warten` schaltet es ab).
- **Hilfe an Ort und Stelle** (Wahl des Nutzers: Entwurf A): `V::hilfe()` / `KienzleModul::hilfe()` ergeben einen „?“-Knopf, die Erklärung klappt direkt darunter auf. Die bisherigen „i“-Tipps der Basis nutzen ihn; erster Einsatz bei Vertretung (Öffnungszeiten).
- **Einstellungen der Module einheitlich** (Wahl des Nutzers: Entwurf C): Ein Behälter `data-einst` mit Ausklappzeilen wird zu „Bereiche links mit Zustandspunkt, Inhalt rechts“ (Rot zuerst; am Handy Leiste oben). Erstes Modul: Signatur; die übrigen folgen.

## 0.22.0-beta.114

- **Öffnungszeiten in der Seitenleiste auch auf Modulseiten** (Rückmeldung des Nutzers: Mitarbeiter mit dem Recht sahen den Eintrag nicht): `X-Kienzle-Menue` trägt jetzt die
  Basis-Rechte (`basis`), `KienzleModul::menue()|rahmen()` geben sie an die Seitenleiste weiter.
- **Urlaube für alle zum Ansehen** (Wunsch des Nutzers): Wer das Recht „Öffnungszeiten“ nicht hat, sieht unter Praxis den Eintrag „Urlaube“ und die Liste der Urlaube und
  Schließungen nur lesend (`/verwaltung/zeiten?ansicht=urlaube`, `ZeitenSeite::urlaubeSeite(true)`); alles andere bleibt dem Recht vorbehalten. Eintragen dürfen weiter alle mit dem
  Recht „Öffnungszeiten“ (bei der MFA vorgewählt). Mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.113

- **Etiketten (Zebra): kein Text mehr übereinander** (Rückmeldung des Nutzers: Wartungsdatum lag auf dem Geräte-Etikett über anderem Text). Ursache: ZPL druckt Text, der nicht in
  den Block (`^FB`) passt, über die letzte Zeile. `KienzleEtikett` bricht jetzt selbst um (`umbrechen`: nach Wörtern, lange Wörter mit Trennstrich, Rest mit „…“), jede Zeile mit eigenem
  `^FO`; QR-Code höchstens 40 % der Breite, Titel höchstens zwei Zeilen, wenn mehrere Zeilen folgen. Mit Tests geprüft (Zeilen untereinander, innerhalb der Etikettenhöhe); nicht am echten Drucker.

## 0.22.0-beta.112

- **Öffnungszeiten neu geordnet** (Wahl des Nutzers: Entwurf A): Reiter Kalender | Urlaube | Regelmäßige Zeiten | Aushang | Einstellungen. Unter „Einstellungen“
  liegen Feiertage, Bereitschaftsdienst und Vertretungspraxen als Unterreiter (`ZeitenSeite::EINSTELLUNGEN`, `nav.zt-unter`); Adressen bleiben gleich (`?ansicht=feiertage|dienst|praxen`).
  Symbol `st:zahnrad`, `core.css` v66. Mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.111

- **Etikettendrucker** (Wunsch des Nutzers, Zebra ZD411): neue Druckerart „Etikettendrucker Zebra (ZPL über Port 9100)“ unter Praxis → Drucker (`drucker.py` Art `zebra`,
  RAW-Warteschlange, Beschreibung „Praxisherz Etikettendrucker“, Testetikett in ZPL). Unter „Wofür welcher Drucker?“ die Rolle **Etikettendrucker**, die **Etikettengröße**
  (50 × 25 mm vorgewählt; 38 × 25, 57 × 32, 62 × 29, 76 × 51, 100 × 50, 102 × 76, 102 × 152 mm) und die Auflösung (203/300 dpi), Einstellungen `drucker.etikett`, `drucker.etikett_dpi`.
- Für Module: `X-Kienzle-Drucker` mit `etikett` und `etikettformat`; `KienzleModul::etikett()` und `etikettenDrucken()` (Klasse `KienzleEtikett`: ZPL mit QR-Code links,
  Titel und Zeilen rechts, Schriftgrößen nach Etikettenhöhe, Text umbrochen und gekürzt, `^` und `~` entfernt).
- **Öffnungszeiten:** neuer Reiter **„Urlaube“** (Wunsch des Nutzers) mit allen Urlauben, Fortbildungen, Schließungen und Sonderöffnungen (Art, Zeitraum, stundenweise, Dauer,
  Vertretung), vergangene eingeklappt; in der Suche der Seitenleiste. `core.css` v65 (`.tabelle-scroll`).
- Doku `docs/MODUL-SCHNITTSTELLE.md`: Etiketten, „Vom Pad nehmen“ (Fragebogen ↔ Signatur).
- Mit Tests geprüft; **nicht mit einem echten Zebra-Drucker** (ZPL-Ausgabe nur in Tests geprüft).

## 0.22.0-beta.110

- Doku: Anzeige am Unterschriftenpad über den Austauschordner Fragebogen ↔ Signatur (`docs/MODUL-SCHNITTSTELLE.md`); „Neu in Praxisherz“ für Fragebogen 0.1.0-beta.3
  (QR-Code direkt auf den Bondrucker, am Pad zeigen, Archiv, eigenes Recht zum Löschen) und Signatur 0.1.0-beta.61.

## 0.22.0-beta.109

- **Fehlgeschlagener Versand fällt auf** (Wunsch des Nutzers: Gmail-Anmeldung lief nach einer Woche ab, und niemand merkte, dass die Module keine E-Mails mehr verschickten):
  - Der Versanddienst der Module merkt sich je Art (E-Mail, SMS), ob der Versand klappt (`/var/lib/kienzle/nachrichten/stand.json`, ohne Empfänger und Inhalte). Ein Fehlschlag steht sofort beim ersten Versuch rot unter Einrichtung → Verbindungen (Kachel „Fehler“, Grund und seit wann) und als roter Punkt im Einrichtungs-Überblick der Startseite. Der nächste erfolgreiche Versand hebt das auf.
  - Abgelaufene oder widerrufene Google-Anmeldung („invalid_grant“) wird verständlich erklärt: neu verbinden, und läuft sie nach einer Woche wieder ab, steht die App bei Google noch auf „Test“ (Google Auth Platform → Zielgruppe → „App veröffentlichen“).
  - Für Module: `KienzleModul::nachrichtMerken|nachrichtGemerkt` (letzte Benachrichtigung eines Zwecks merken und anzeigen). `nachricht()` meldet bei einem Auftrag, der länger als zwei Minuten liegt, dass der Versand gerade scheitert. Regel in `docs/MODUL-SCHNITTSTELLE.md`.
  - Der Ordner `/var/lib/kienzle/nachrichten` ist jetzt lesbar (0755; der Zähler darin bleibt 0600), die Basis liest nur `stand.json`.
- Mit Tests geprüft (nachgestellter Versand und Google-Antwort); nicht mit echtem Gmail-Konto.

## 0.22.0-beta.108

- **Lokale Übersetzung ließ sich nicht einrichten** („[Errno 2] No such file or directory: 'runuser'“): Der Dienst `kienzle-uebersetzung-lokal` hat `/usr/sbin`
  nicht im Suchpfad. Systembefehle (`runuser`, `useradd`, `userdel`, `systemctl`, `apt-get`) laufen jetzt mit vollem Pfad (`_bin`); Fehler eines Befehls stehen mit
  seiner letzten Meldung auf der Seite. Fehlt `python3-venv`, installiert die Einrichtung es nach.
- **Deinstallieren** (Wunsch des Nutzers): Knopf „Deinstallieren“ unter Einrichtung → Verbindungen → „Übersetzung auf diesem Server“ in jedem Zustand außer „aus“,
  auch während oder nach einer gescheiterten Einrichtung. Entfernt Dienst, Programme, Sprachmodelle, Schlüssel und den Systembenutzer `ks-libretranslate`.
  Ein während des Laufs abgelegter Auftrag wird im selben Lauf erledigt.
- Mit Tests geprüft; nicht auf Ubuntu 26.04 (Sprachmodelle aus der Testumgebung nicht erreichbar).

## 0.22.0-beta.107

- **Übersetzung auf diesem Server** (Wunsch des Nutzers): Einrichtung → Verbindungen → „Übersetzung auf diesem Server“. LibreTranslate 1.10 (ohne Torch) läuft als Dienst
  `kienzle-libretranslate` nur auf 127.0.0.1:5005 und nur mit Schlüssel (Kopfzeile `X-Praxisherz-Schluessel`, eigene WSGI-Hülle `core/lib/kienzle/libretranslate_dienst.py`),
  ohne Netz nach außen (`IPAddressDeny=any`), als Systembenutzer `ks-libretranslate`. Texte verlassen den Server nicht; Module dürfen damit Antworten von Patienten übersetzen.
- Einrichten wählt die Sprachen (Deutsch und Englisch immer dabei); der Dienst `kienzle-uebersetzung-lokal.service` (angestoßen von `verbindungen.py`, Auftrag in
  `/var/lib/kienzle/verbindungen/uebersetzung-lokal-auftrag.json`) legt die Python-Umgebung aus `core/lib/kienzle/libretranslate/requirements.lock` (mit Prüfsummen, Python 3.13 und 3.14)
  an, lädt die Sprachmodelle (Internet) und erzeugt den Schlüssel `/etc/kienzle/libretranslate.key`. Entfernen löscht Programme und Modelle.
- Neue Verbindung für Module: `uebersetzung_lokal` (Adresse, Schlüssel, Sprachen; `docs/MODULE-TOML.md`).
- Mit Tests geprüft (Auftrag, Verteilung, Schlüsselprüfung, Paketliste mit Prüfsummen installiert); **echte Übersetzung nicht geprüft** (die Sprachmodelle liegen auf argos-net.com,
  das aus der Testumgebung gesperrt ist), nicht auf Ubuntu 26.04.

## 0.22.0-beta.106

- **Praxisherz-Agent 2.4.6:** Die geplante Aufgabe startet den Agent zur Sicherheit alle 5 Minuten; läuft er schon (Lebenszeichen in `status.json` jünger als
  3 Minuten, keine laufende Aktualisierung), endet der zweite Start jetzt still. Bisher stand dann alle 5 Minuten fälschlich „ein anderer Agent läuft noch und gibt
  nicht frei“ im Protokoll (`AndererAgentLebt`).
- Selbstaktualisierung: Bricht die Übertragung ab („unexpected EOF“) oder ist sie unvollständig, versucht der Agent es sofort noch zweimal statt erst nach 10 Minuten.
- Drucker: Scheitert der Anschluss `http://…` mit 0x80070002, fehlt meist das Internetdrucken von Windows; der Agent löscht dann seinen Merker und schaltet es
  beim nächsten Versuch wieder ein. Die Meldung sagt das.
- Mit Go-Tests geprüft; **nicht unter Windows**.

## 0.22.0-beta.105

- Neues Modul **Fragebogen** (0.1.0-beta.1) und Briefkasten (`briefkasten/`, 0.1.0-beta.1): Symbol und Suchziele in der Seitenleiste, Eintrag unter „Neu in Praxisherz“.
  Vorschau für Bildschirmfotos (`scripts/modul-vorschau`). Sonst keine Änderung an der Basis.

## 0.22.0-beta.104

- Suche in der Seitenleiste: Aufgaben → Bestellung. „Neu in Praxisherz“: Bestellliste mit QR-Etiketten (Aufgaben 0.1.0-beta.10). Sonst keine Änderung an der Basis.

## 0.22.0-beta.103

- „Neu in Praxisherz“: Eintrag zu Fälligkeit und Vorlauf der Aufgaben (Modul Aufgaben 0.1.0-beta.9). Sonst keine Änderung an der Basis.

## 0.22.0-beta.102

- **Nicht signierte Versionen mit Warnung zulassen** (Wunsch des Nutzers): Das Erststart-Programm (`iso/holen.py`, fertige VM und Start-ISO) zeigt vor einer nicht
  signierten Version eine deutliche Warnung und fragt am Bildschirm „Trotzdem installieren? (j/n)“; bei „n“ wird nichts ausgepackt und nach zwei Minuten erneut gefragt.
  Neue Option `--vorabversion-erlauben`: Der Kanal „stabil“ nimmt, solange es keine Endversion gibt, die neueste Vorabversion (nur zusammen mit `--unsigniert-erlauben`).
- Die fertige VM startet mit `--kanal stabil --unsigniert-erlauben --vorabversion-erlauben`: Gibt es eine signierte Endversion, wird sie ohne Warnung genommen,
  sonst die neueste Vorabversion nach Bestätigung. Download-Seite (Lizenzserver 0.1.0-beta.10) nennt das.
- **Start-ISO wie die VM:** Vorgabe im Startmenü ist jetzt die Endversion aus `main` (Kanal „stabil“), nicht signiert oder ersatzweise die neueste Vorabversion nur
  nach Warnung und Rückfrage (`kienzle.vorab=1`). Weitere Einträge: nur signierte Endversion, Beta-Vorabversionen. Die Einträge für die Zweige entfallen
  (holen über den Lizenzserver kennt keine Zweige). Die Updates in der Weboberfläche erlauben nicht signierte Versionen schon bisher in beiden Kanälen (Vorgabe „Ohne Signaturprüfung“).
- Mit Tests geprüft (Schein-GitHub-Server: Rückgriff, Warnung, Rückfrage; Startzeile der ISO); nicht auf einer echten VM.

## 0.22.0-beta.101

- **Praxisaushang als PDF** (Wunsch des Nutzers, Entwurf B): Praxis → Öffnungszeiten → **Aushang**. Vorlage mit Platzhaltern `{{titel}}`, `{{zeitraum}}`, `{{von}}`, `{{bis}}`,
  `{{wieder_da}}`, `{{grund}}`, `{{vertretung}}` (Kästen mit Anschrift und Telefon der Vertretungspraxen, je Zeitraum), `{{hinweis}}`, `{{praxis}}`; `#` = Überschrift, `**fett**`;
  Knöpfe fügen die Platzhalter ein, Vorschau mit der nächsten Schließung. „Große Schrift“ wahlweise. Unten immer der Notfallkasten (112, 116 117). An jeder Schließung
  „Aushang (PDF)“ und wahlweise ein eigener Text nur für diese Schließung. Eigener kleiner PDF-Schreiber (`core/php/Pdf.php`, Helvetica, ohne fremde Bibliotheken).
- **Automatischer Druck:** 1 bis 14 **Praxisöffnungstage** vor der Schließung (nur Tage mit Sprechzeiten; Feiertage und andere Schließungen zählen nicht), auf einem
  gewählten echten Drucker. Dienst `kienzle-aushang.timer` (täglich 07:05 und nach dem Start, als ks-core über `lp`), jede Schließung nur einmal; ändert sich der Zeitraum
  oder Text, wird neu gedruckt. „Zuletzt automatisch“ zeigt das Ergebnis.
- **Stundenweise Schließung:** neues Feld „Nur stundenweise geschlossen“ (z. B. `12-18`) bei Urlaub, Fortbildung und Geschlossen. Texte, Ansage und Aushang nennen die
  Stunden („jeweils von 12:00 bis 18:00 Uhr“), „wieder da“ rechnet mit den verbleibenden Sprechzeiten. Das Paket `zeiten` enthält dazu `stunden` und `offen` (verbleibende
  Sprechzeiten je Tag); Feiertage bleiben daneben bestehen. Google-Unternehmensprofil: solche Tage als Sonderzeiten mit den verbleibenden Sprechzeiten.
- Nach dem Update einmal `sudo bash installer/install.sh` (neuer Timer). Nur mit Tests und nachgestelltem `lp` geprüft; **nicht mit echtem Drucker**, nicht auf der VM.

## 0.22.0-beta.100

- **Fertige VM zum Herunterladen** (Wunsch des Nutzers, zusätzlich zur Start-ISO): `vm/bauen.sh` baut aus dem offiziellen Ubuntu-Server-26.04-Cloud-Abbild
  (Prüfsumme und Signatur geprüft) eine VM mit 50 GB Festplatte als `praxisherz-vm.ova` (VMware, VirtualBox, Proxmox ab 8.2; 4 Kerne, 8 GB vorgegeben) und
  `praxisherz-vm-hyperv.zip` (VHDX, Hyper-V Generation 2). Darin nur das Erststart-Programm der Start-ISO (`iso/holen.py`), Release-Schlüssel, Adressen des
  Lizenzservers und `vm/erststart` – kein Geheimnis, nichts Lizenzpflichtiges. Beim ersten Start: Passwort für den Wartungszugang `praxisadmin`
  (`vm/erststart/konto.py`), Lizenzschlüssel, Installation; Netz per DHCP, Platte wächst mit, eigene Maschinen- und SSH-Kennungen je VM.
- **Abbilder zum Herunterladen nur aus `main`** (Wunsch des Nutzers): Workflow `vm.yml` (neu, Release „vm-abbild“, auch monatlich) und `iso.yml` laufen nur noch auf `main`.
  Die VM installiert den Kanal „stabil“; sie funktioniert also erst, wenn es eine signierte Endversion gibt.
- Geprüft: Tests, Bau hier im Container (ohne Signaturprüfung, weil der Schlüsselserver von hier nicht erreichbar ist) und Start in QEMU (Passwortabfrage,
  Anmeldung, Netz, Plattengröße). **Nicht** mit VMware, Hyper-V, VirtualBox oder Proxmox und nicht bis zum Ende der Installation (Lizenzserver von hier nicht erreichbar).

## 0.22.0-beta.99

- **Neue Voraussetzungen** (Angabe des Nutzers): mindestens 2 Kerne, 4 GB Arbeitsspeicher, 50 GB Festplatte; empfohlen 4 Kerne, 8 GB, 200 GB. Der Installer
  (`install.sh`) warnt jetzt erst unter 50 GB statt unter 100 GB; README, `docs/INSTALLATION.md` und Schaubild angepasst.
- **Start-ISO braucht zum Installieren 8 GB Arbeitsspeicher**, nachgeprüft in einer Test-VM: mit 4 GB bricht der Ubuntu-Download bei 43 %, mit 6 GB bei 76 % ab
  („No space left on device“, danach „Unable to find a live file system“). Menüdatei und Release-Text nennen das jetzt. Danach genügen 4 GB.
- Download der Start-ISO über **https://download.praxisherz.de** (Lizenzserver 0.1.0-beta.8), weil das Repository privat ist.
- Nur Texte und Hinweise; die Start-ISO wird wegen der geänderten Menüdatei neu gebaut, ihr Verhalten ändert sich nicht.

## 0.22.0-beta.98

- **Praxisherz-Agent 2.4.5:** schickt beim Aufruf aus T2med die Aufrufadresse mit (`schema`), damit ein Modul mehrere Aufrufe unterscheiden kann (Telefon: Telefonverzeichnis und „Akteneintrag aus Telefon“). Ältere Agents gelten weiter als Telefonverzeichnis; die Agents aktualisieren sich selbst.
- Suche in der Seitenleiste: Telefon → Antworttexte. „Neu in Praxisherz“: Antworttexte, Akteneintrag, automatische Plugin-Aktualisierung.
- Agent nur mit Tests geprüft, nicht unter Windows oder macOS.

## 0.22.0-beta.97

- „Neu in Praxisherz“: Eintrag zur Online-Anfrage über die Homepage (Homepage 0.1.0-beta.11, Telefon 0.1.0-beta.50). Sonst keine Änderung an der Basis.

## 0.22.0-beta.96

- **Fehler behoben: Start-ISO bleibt nach den Startmeldungen stehen** (beim Nutzer erstmals gestartet). Zwei Ursachen, beide in einer Test-VM nachgestellt und behoben:
  - Das Startmenü lud Ubuntu mit dem Startparameter `url=`. Den liest auch cloud-init, lädt die ganze Ubuntu-ISO (rund 3 GB) noch einmal in den Arbeitsspeicher und wird vom Speicherwächter beendet; danach wartet das Installationsprogramm endlos. Jetzt `iso-url=` (versteht nur der Ubuntu-Start).
  - Das Installationsprogramm lehnte den Abschnitt „identity“ ab („Malformed autoinstall in 'identity' section“), weil es dort immer auch ein Passwort verlangt. Der Abschnitt entfällt; Servername und Benutzer gibt man selbst ein (Vorschlag `praxisherz`).
- Voraussetzungen für die Start-ISO jetzt 2 Prozessorkerne und 8 GB Arbeitsspeicher (Menüdatei, `docs/INSTALLATION.md`).
- Geprüft in einer Test-VM (QEMU, Ubuntu 26.04.1) bis zur Installationsmaske; die Installation selbst und der erste Start mit Lizenzschlüssel noch nicht.

## 0.22.0-beta.95

- „Neu in Praxisherz“: Eintrag zu den Rechnungsvorlagen der Kasse (Kasse 2.3.4-beta.79). Sonst keine Änderung an der Basis.

## 0.22.0-beta.94

- **Praxisherz-Agent für macOS** (Wunsch des Nutzers: gleiche Funktionen wie unter Windows), Agent 2.4.4:
  - Hintergrunddienst `de.praxisherz.agent` (LaunchDaemon, root, startet mit dem Mac und nach jedem Ende neu; Aktualisierung wie unter Windows). Daten in `/Library/Application Support/Praxisherz`.
  - Drucker über CUPS (`lpadmin`, IPP Everywhere): fehlende anlegen, Drucker mit alter Adresse umstellen, alte oder doppelte nach Bestätigung im Symbol entfernen; kennt der Mac den Servernamen nicht, mit der IP (Regeln in `cups.go`, unter Linux getestet).
  - Zertifizierungsstelle im Systemschlüsselbund (bei der Einrichtung; der Dienst prüft sie und meldet, wenn macOS das Passwort verlangt).
  - Aufrufe aus T2med über die Hilfs-App `/Applications/Praxisherz-Starter.app`, die der Agent bei neuen Modulen nachträgt.
  - Herz-Symbol in der Menüleiste (`de.praxisherz.symbol`, JavaScript for Automation über `osascript`, ohne Zusatzprogramme) mit denselben Zeilen und Knöpfen wie das Statusfenster unter Windows: Praxisherz öffnen, Drucker prüfen, Alte Drucker entfernen, Protokoll.
  - „Akte öffnen“ legt die GDT-Datei in `/Users/Shared/Praxisherz/GDT` ab.
  - `install-macos.command` richtet alles ein (fragt einmal nach dem Mac-Passwort), entfernt die frühere Einrichtung nur für einen Benutzer; neu `deinstallieren-macos.command`.
- Handanleitung „Mac“ für das Zertifikat (Seite „Zertifikat“): Eintragen über das Terminal statt Doppelklick (der scheiterte mit Fehler -25294).
- Mit Tests geprüft (Go-Tests auch für macOS übersetzt, Prüfung der Skripte). **Nicht auf einem Mac geprüft** – insbesondere Menüleisten-Symbol, launchd, Schlüsselbund und CUPS.

## 0.22.0-beta.93

- **Drucker am PC wie mit dem manuellen Skript (Agent 2.4.3):** Hat ein vorhandener Drucker (z. B. vKasse) eine alte Adresse und lässt er sich nicht umstellen, löscht der Agent ihn jetzt und legt ihn neu an – so wie `install-drucker.ps1`, das bei Ihnen funktionierte (Entscheidung des Nutzers vom 30.11.2026). Das geschieht nur, wenn der Server unter der neuen Adresse antwortet; sonst bleibt der Drucker, wie er ist. Wartende Druckaufträge dieses Druckers gehen dabei verloren. Neu angelegte Drucker stehen im Protokoll („neu angelegt (alte Fassung entfernt)“).
- **Alte und doppelte Drucker werden wieder zum Löschen angeboten** (Wunsch des Nutzers): Das Symbol in der Taskleiste bietet jetzt außer Druckern mit nicht mehr vorhandener Warteschlange auch Kopien der Praxisherz-Drucker unter anderem Namen (z. B. „vKasse (Kopie 1)“ oder früher von Hand mit der IP-Adresse angelegt) und Drucker auf eine frühere Adresse des Servers (Anschluss 631 mit einer Warteschlange von Praxisherz) an. Die eingerichteten Drucker selbst werden nie angeboten; gelöscht wird nur nach Bestätigung am PC.
- Fehlermeldungen von Windows nennen jetzt den Fehlercode (z. B. `HRESULT 0x8007007b`) ohne den Nachsatz „Weitere Informationen …“; das Protokoll schreibt nicht mehr „Drucker: Drucker: …“.
- Mit Tests geprüft (Go, Prüfung der Skripttexte). **Nicht unter Windows geprüft.**

## 0.22.0-beta.92

- **Fehler behoben: Praxisherz-Starter ließ sich am Mac nicht öffnen** („… kann nicht geöffnet werden, da Apple darin nicht nach Schadsoftware suchen kann“). Das Programm hat keine Apple-Signatur, und aus dem Browser geladene Dateien tragen die Kennzeichnung „aus dem Internet“. `install-macos.command` entfernt diese Kennzeichnung jetzt (nach der Prüfsumme) und versieht Starterprogramm und Hilfs-App mit einer lokalen Signatur.
- Die Anleitung im Mac-Paket (LIESMICH) erklärt den Start über das Terminal (`bash ` und die Datei hineinziehen) und den Weg „Systemeinstellungen → Datenschutz & Sicherheit → Dennoch öffnen“; Rechtsklick → „Öffnen“ wirkt seit macOS 15 nicht mehr.
- Mit Tests geprüft (Prüfung der Texte). **Nicht auf einem Mac geprüft.** Ganz ohne Rückfrage ginge es nur mit einer Signatur über ein Apple-Entwicklerkonto.

## 0.22.0-beta.91

- **Fehler behoben: Agent bleibt mit „agent.json fehlt“ stehen, wenn der PC den Servernamen nicht kennt** (kein Eintrag im Router oder in der hosts-Datei). Das Anmelden bei der Einrichtung scheiterte dann, und ohne Anmeldung tat der Agent nichts (keine Drucker, kein Entfernen alter Drucker). Jetzt:
  - Das Paket (Einrichtung → Arbeitsplätze) und der Sollzustand nennen die IPv4-Adressen des Servers (`server_ips`, aus den Namen unter Einrichtung → Server). Kennt der PC den Namen nicht, verbinden Agent und Starter über die IP-Adresse; das Zertifikat wird weiter auf den Servernamen geprüft. Der Browser öffnet die Seite dann über die IP-Adresse, die Drucker werden mit ihr eingerichtet.
  - Agent 2.4.2: Fehlt `agent.json`, meldet er sich selbst mit dem Starter-Schlüssel an (höchstens alle 10 Minuten; der Server erkennt den PC an Rechnername und Adresse wieder).
- **Protokoll im Symbol der Taskleiste:** Es gab die Datei `starter.log` nur nach einem Fehler, daher „Datei nicht gefunden“. Der Agent schreibt jetzt Start, Anmeldung, Ergebnis der Druckereinrichtung, gefundene und entfernte alte Drucker hinein (ohne Zugangsdaten, höchstens 512 KB, danach `starter.log.1`). Fehlt es noch, zeigt das Symbol einen Hinweis statt Notepad. Darf ein Benutzer im Datenordner nicht schreiben (Starter aus T2med), landet sein Eintrag in `%LOCALAPPDATA%\Praxisherz\starter.log`.
- **„Alte Drucker entfernen“ ging verloren**, wenn der Agent inzwischen neu gestartet war (z. B. nach einer Aktualisierung): Er kannte die alten Drucker noch nicht und verwarf die Bestätigung stumm. Jetzt sucht er erst neu und meldet auch „nicht mehr als alt erkannt“. Das Druckerskript liest die Namen als UTF-8 (Umlaute), löscht wartende Druckaufträge vor dem Entfernen, startet den Druckspooler mit Frist neu und gibt die Meldung von Windows weiter.
- **Bitte das Paket auf den betroffenen PCs einmal neu herunterladen und ausführen** (Einrichtung → Arbeitsplätze); das alte Paket kennt die IP-Adresse noch nicht.
- Mit Tests geprüft (Go: Verbindung über die IP-Adresse mit eigenem Zertifikat, Selbst-Anmeldung, Entfernen nach Neustart, Protokoll; PHP: Paket und Sollzustand). **Nicht auf einem Windows-PC geprüft.**

## 0.22.0-beta.90

- **Fehler behoben: Praxisherz-Agent „hängt“ und lässt sich nicht auf die neue Fassung bringen, auch nicht durch Neuinstallation.** Seit beta.44 entfernten Installation und Deinstallation die frühere Fassung des Agents aus der Zeit vor der Umbenennung (eigene geplante Aufgabe, eigener Programmordner) nicht mehr. Lief sie noch, hielt sie die Sperre „nur ein Agent je PC“; der neu installierte Agent wartete eine Minute und beendete sich wieder. Nach einer Änderung des Servernamens erreichte die alte Fassung den Server zudem nicht mehr und konnte sich auch selbst nicht aktualisieren. Jetzt halten beide Skripte die frühere Fassung an und entfernen Aufgabe, Autostart und Ordner.
- Agent 2.4.1: Wird er durch einen anderen laufenden Agent blockiert, steht das jetzt im Protokoll (`starter.log`), statt dass er sich stumm beendet.
- Mit Tests geprüft (Go-Tests, Prüfung des Skripttextes). **Nicht auf einem Windows-PC geprüft.**

## 0.22.0-beta.89

- **Suche der Seitenleiste für Telefon angepasst:** Einträge „Anliegen“, „Zustand der Anlage“, „Leitungen und Telefone“ und ein Sprung in die Suche der Telefon-Anliegen (`/telefon/?suche=…`), passend zur neuen Startseite von Telefon 0.1.0-beta.47.
- „Neu in Praxisherz“: Einträge zur neuen Telefon-Startseite und zur Rücksprache mit dem Arzt.
- Bildskript: Telefon-Bilder zeigen die neue Startseite und den Zustand der Anlage unter `/telefon/anlage`; Vorschau mit erfundenem Telefonverzeichnis.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.88

- **README neu gefasst, alter Name entfernt:** Haupt-README mit aktuellem Stand und Verweisen auf die neuen READMEs der Module (Kasse, Terminzettel, Signatur, Qualitätsmanagement, Aufgaben, Telefon, Fax, Homepage), Lizenzserver und Lizenz verlinkt; keine Erwähnung des alten Namens mehr (Verweis auf das alte Repository und Schlüsselnamen entfernt).
- **Neues Schaubild „Basis und Module“** (`docs/screenshots/architektur.png`, vom Bildskript gezeichnet) ersetzt das alte Bild mit dem früheren Namen und veralteten Modulen.
- **Alle Bilder neu erzeugt.** Das Bildskript bricht ab, wenn auf einer Seite „Kienzle“ sichtbar ist; die Basis-Seiten zeigen `praxisherz.example.org`, die Telefon-Vorschau eine laufende Anlage (Ersatzprogramm `scripts/modul-vorschau/asterisk-vorschau`, erfundene Zustände) statt eines Prüfbefehls mit internem Dienstnamen.
- Nur Dokumentation und Bildwerkzeuge, keine Änderung am Server. Bilder in der lokalen Vorschau erzeugt, nicht auf der VM.

## 0.22.0-beta.87

- **Neu: Abonnement auf der Lizenzseite** (Einrichtung → Updates → Reiter „Lizenz“; Entwurf C, Plan `docs/ABO.md`). Oben der Zustand („Abo aktiv – … im Monat“), darunter drei Kacheln
  **Stellen ändern**, **Abo pausieren/fortsetzen**, **Zahlung und Rechnungen**; der Rechner (je Stellenanteil − und +, Preis läuft mit) klappt auf. Ohne Abo: „Abo abschließen“ mit
  Rechner, Zahlweise (monatlich oder jährlich mit 15 % Nachlass), Empfehlungscode und Bestätigung der Stellen. Preis: 39,00 € im Monat mit der ersten Arztstelle, jede weitere Stelle
  19,00 € (Teilzeit anteilig), in Weiterbildung kostenlos. Verbindlich rechnet der Lizenzserver; die Seite zeigt den Knopf zur Bezahlseite des Zahlungsdienstes.
  Das Formular erscheint nur, wenn auf dem Lizenzserver eine Bezahlung eingerichtet ist (derzeit nur der **Testmodus ohne echtes Geld**).
- **Pausiertes Abo sperrt sofort** (ohne 21 Tage Frist): Module gesperrt, Telefon, Fax und Verwaltung laufen, Daten bleiben; „Fortsetzen“ schaltet wieder frei.
- **Neuinstallation mit Lizenzschlüssel am Bildschirm:** Die Start-ISO bringt die Adressen des Lizenzservers mit; beim ersten Start fragt der Server auf der ersten Konsole nach dem
  Lizenzschlüssel (so lange, bis einer passt), legt ihn mit der Server-Kennung nach `/etc/kienzle/lizenz` und lädt Praxisherz über den Lizenzserver (`iso/holen.py`, Optionen
  `--lizenz`, `--lizenz-server`, `--ohne-lizenz`). Damit geht die Installation auch aus dem privaten Repository.
- Dienst `kienzle-lizenz`: Abo-Aufträge (start, aendern, pause, portal) an den Lizenzserver, Ergebnis in `abo.json`; Abo-Auskunft aus der signierten Antwort in `status.json`.
- Mit Tests geprüft (auch von Ende zu Ende: Lizenzserver ↔ Dienst ↔ nachgestellte Bezahlseite; Rechner und Seite im Browser bei 1360 und 390 px). **Nicht geprüft:** auf der VM,
  mit dem echten Lizenzserver, mit einem echten Zahlungsdienst; die Schlüsselabfrage der Start-ISO wurde **nicht gebootet**.

## 0.22.0-beta.86

- **Lizenz geändert (Entscheidung des Nutzers vom 29.11.2026): kostenpflichtig, ohne Beschränkung auf Praxisformen.** Die „Nutzungslizenz von Praxisherz“
  (`LICENSE`, `core/LICENSE`, `modules/kasse/LICENSE`) erlaubt die Nutzung jetzt nur mit gültigem Lizenzschlüssel: Testlizenz, kostenpflichtiges Abonnement nach
  Arztstellen (Teilzeit anteilig, Weiterbildung zählt nicht) oder Zuteilung durch den Rechteinhaber. Die Grenze von 20 Ärztinnen und Ärzten und der Ausschluss von
  Medizinischen Versorgungszentren und investorengeführten Praxen entfallen. Weitergabe nur noch mit Zustimmung. Kienzlefon bleibt MIT, der MIT-Hinweis der
  übernommenen Teile bleibt im Anhang. **Der Text ist nicht anwaltlich geprüft.**
- Plan für das Abonnement im Programm: `docs/ABO.md` (Preise, Ablauf, Reihenfolge). Gebaut ist davon erst die Preisberechnung auf dem Lizenzserver.
- Kein Programmteil der Basis geändert. Mit Tests geprüft.

## 0.22.0-beta.85

- **Mobile Ansicht für Handy und schmale Fenster** (Wahl des Nutzers: Entwurf B „Leiste unten“). Bis 760 px Breite schaltet Praxisherz von selbst um – in der Basis und in allen Modulen:
  - **Leiste unten** mit Start, drei Anwendungen und „Mehr“. Welche drei dort stehen, bestimmt die Reihenfolge Ihrer Seitenleiste; die gerade geöffnete Anwendung ist immer dabei. Zähler sitzen an den Symbolen.
  - **„Mehr“** zeigt das ganze Menü samt Suche als eigene Seite.
  - Die Knopfleisten der Seiten (z. B. Start, Team, Gerätebuch) laufen in einer Zeile zum Wischen; Inhalte stehen einspaltig, breite Tabellen wischen in sich, Knöpfe und Felder sind fingergroß.
  - **Erkennung und Umschalter:** Maßgeblich ist die Bildschirmbreite. Unter „Mehr“ steht ganz unten „PC-Ansicht verwenden“ (und dort wieder „Mobile Ansicht verwenden“); die Wahl wird je Gerät im Browser gemerkt – gedacht vor allem für Tablets.
- Am PC ändert sich nichts. Die Einrichtungsseiten sind am Handy lesbar und bedienbar, aber nicht eigens gestaltet.
- Mit Tests und in Chromium mit Handy-Nachbildung geprüft (alle Module, 32 Seiten ohne seitliches Überlaufen). **Nicht auf echten Handys oder Tablets** (Safari auf dem iPhone, Chrome auf Android) und nicht auf der VM.

## 0.22.0-beta.84

- **Fehler behoben: Modul „teilweise gestoppt“, obwohl alles läuft** (Einrichtung → Module, z. B. Telefon). Dienste eines freiwilligen Teils, der nicht eingerichtet ist (im Telefon etwa Whisper oder die Rufgruppen), zählten als gestoppt. Solche Dienste warten auf eine Datei (`ConditionPathExists`) und werden jetzt weder mitgezählt noch stündlich vergeblich gestartet.
- Mit Tests geprüft, nicht auf der VM.

## 0.22.0-beta.83

- **Neue Lizenz (Entscheidung des Nutzers, mit Zustimmung von Dr. Thomas Kienzle laut Nutzer):** Statt MIT gilt ab dieser Version die „Nutzungslizenz von Praxisherz“
  (`LICENSE`, gleichlautend `core/LICENSE` und `modules/kasse/LICENSE`), Rechteinhaber Dr. Simon Hauck: kostenfrei für Einzelpraxen, Gemeinschaftspraxen und
  Praxisgemeinschaften mit höchstens 20 Ärztinnen und Ärzten (ohne Ärztinnen und Ärzte in Weiterbildung); **nicht** für Medizinische Versorgungszentren und
  investorengeführte Praxen; künftige Fassungen können anderen Bedingungen unterliegen. Kienzlefon bleibt unter MIT; der MIT-Hinweis für die aus der SumUp-Suite und
  Kienzlefax übernommenen Teile steht im Anhang. Früher veröffentlichte Stände bleiben unter MIT. **Der Text ist nicht anwaltlich geprüft.**
- Die Lizenz liegt jetzt auch im Update-Archiv der Basis (`core/LICENSE`). Untertitel im README: „Praxisherz – Software für die Arztpraxis“.
- Kein Programmteil geändert. Mit Tests geprüft.

## 0.22.0-beta.82

- **Behoben: Seit beta.77 wurde keine Vorabversion mehr veröffentlicht.** Die Abbruchmeldung in `installer/install.sh` enthielt typografische Anführungszeichen; die Shell-Prüfung auf GitHub (shellcheck, SC1111) wertete das als Fehler, deshalb schlug jede Prüfung fehl und Server im Beta-Kanal sahen kein Update. Die Meldung lautet jetzt „ABGEBROCHEN im Schritt: …“. In der Entwicklungsumgebung war shellcheck nicht installiert, dort wurde der Schritt übersprungen.
- Am Programm ändert sich sonst nichts. Geprüft mit shellcheck und dem Installer-Test; kein vollständiger Testlauf.

## 0.22.0-beta.81

- **Lizenzprüfung eingeschaltet:** Der öffentliche Schlüssel des Lizenzservers (`installer/lizenz/keys/praxisherz-lizenz-2026.pub.pem`, Fingerabdruck SHA-256
  `76135ed0ae05e730709d223423883f135f8a5bf775799524f40c5a7143d98287`) liegt jetzt bei. Nach diesem Update gilt auf jedem Server (Beschreibung: `docs/LIZENZ.md`):
  - Unter **Einrichtung → Updates → Reiter „Lizenz“** den Lizenzschlüssel eintragen. Ohne Schlüssel beginnt mit dem Update eine **Frist von 21 Tagen**
    (roter Hinweis für Admins); danach sind die Module außer Telefon und Fax gesperrt, bis ein gültiger Schlüssel eingetragen ist.
  - **Updates der Basis und der Module kommen nur noch über den Lizenzserver** (`lizenz.praxisherz.de`, ersatzweise `lizenz.praxis-reichenhall.de`) und nur mit gültigem Schlüssel.
- Hinweis in „Neu in Praxisherz“ für Admins.
- Nur mit Tests geprüft. **Nicht auf der VM und nicht gegen den echten Lizenzserver** (die Entwicklungsumgebung erreicht ihn nicht): Schlüssel eintragen, Prüfung,
  Update über den Lizenzserver bitte zuerst auf der Test-VM ausprobieren. Notweg, solange das Repository öffentlich ist: `git pull` und `sudo bash installer/install.sh`.

## 0.22.0-beta.80

- **Einrichtungsassistent** (Wahl des Nutzers: Entwurf A „Schritt für Schritt“): Einrichtung → Assistent führt in fünf Bildschirmen durch den Anfang – Praxisname, erstes Konto (mit Gruppe MFA oder Arzt und einmaligem Einrichtungslink), Module auswählen und installieren, ersten Praxis-PC einrichten, Datensicherung. „Später“ überspringt einen Schritt; die Häkchen in der Leiste zeigen den tatsächlichen Stand. Gewählte Module werden nacheinander installiert, Voraussetzungen zuerst (z. B. Telefon vor Fax). Die Startseite bietet den Assistenten an, bis er einmal durchlaufen ist; er steht auch in der Suche.
- Mitgeliefert: Aufgaben 0.1.0-beta.6 (Pinnwand im Team, Geräteakte mit PDF-Dokumenten und QR-Etikett).
- Mit Tests geprüft, Seiten im Browser aus der Testumgebung angesehen. **Nicht auf der VM**: echte Modulinstallation aus dem Assistenten, Übernahme des Praxisnamens durch den Root-Dienst.

## 0.22.0-beta.79

- **Neu (vorbereitet, noch ausgeschaltet): Lizenzprüfung und Updates über einen Lizenzserver** (Beschreibung: `docs/LIZENZ.md`). Hintergrund: Das Repository soll
  privat werden; Praxisserver bekommen Updates dann nur noch mit einem Lizenzschlüssel über den Lizenzserver des Herausgebers (neuer Ordner `lizenzserver/`).
  - Seite **Updates → Reiter „Lizenz“** (`/verwaltung/lizenz`): Schlüssel eintragen, Stand sehen, „Jetzt prüfen“.
  - Geprüft wird monatlich (Dienst `kienzle-lizenz`, signierte Antwort). Demo-Schlüssel laufen zum eingetragenen Datum ab.
  - Läuft die Lizenz ab, wird sie gesperrt oder gelingt die Prüfung nicht mehr, bleiben **21 Tage Frist** (roter Hinweis für Admins, Punkt im Überblick).
    Danach sind die Module gesperrt (Erklärseite) – **Telefon, Fax und die Verwaltung laufen weiter**, Daten bleiben erhalten.
  - **Aktiv wird das erst**, wenn der öffentliche Schlüssel des Lizenzservers in `installer/lizenz/keys/` liegt. Bis dahin ändert sich nichts:
    keine Prüfung, Updates wie bisher direkt von GitHub.
- nginx: Lehnt die Basis ein Modul wegen der Lizenz ab, leitet nginx auf `/gesperrt` (sonst bleibt es bei 403). Die Konfiguration wird beim Update neu erzeugt.
- Installer: Ordner `/etc/kienzle/lizenz` und `/var/lib/kienzle/lizenz`, Dienste `kienzle-lizenz.path`/`.timer`, Eintrag in `open_basedir` der Basis.
- Noch offen: Neuinstallation (Start-ISO, `git clone`) aus einem privaten Repository. Nicht auf der VM und nicht mit dem echten Lizenzserver geprüft, nur mit Tests
  (darunter ein Durchlauf Lizenzserver ↔ Prüfdienst ↔ Updater und `nginx -t`).

## 0.22.0-beta.78

- **„Neu in Praxisherz“ auf der Startseite:** Nach einem Update zeigt eine Karte in wenigen Sätzen, was sich geändert hat – nur zu den Modulen, die das Konto nutzt. Mit „Gelesen“ verschwindet sie bis zum nächsten Update. Die Texte stehen in `core/neuigkeiten.json` (von Hand in Alltagssprache, nicht die Release-Notizen).
- **Ton bei Neuem:** Kommt ein Fax, ein Anliegen am Telefon oder eine Rechnung neu an, ertönt in geöffneten Praxisherz-Seiten ein kurzer Zweiklang (einmal je Browser, auch bei mehreren Tabs). Je Person abschaltbar unter Mein Konto → Hinweise, dort auch „Probe hören“. Module kennzeichnen solche Hinweise mit `ton` (`docs/MODUL-SCHNITTSTELLE.md`).
- **Diagnose-Paket:** Einrichtung → Sicherheit → Reiter „Diagnose“ erzeugt eine Textdatei für die Fehlersuche (Versionen, Auslastung, offene Einrichtungspunkte, Update-Protokoll). Keine Patientendaten, keine Benutzernamen, keine Zugangsdaten; Adressen und Rechnernamen im Protokoll werden unkenntlich gemacht. Der Inhalt steht vorab auf der Seite.
- **Rechte-Vorlagen:** Module kennzeichnen in `module.toml`, welche Rechte die MFA im Alltag braucht (`mfa = true`). Haben Sie eine Gruppe schon angepasst, fragt „Benutzer und Gruppen“ nach dem Installieren eines Moduls: „Rechte geben“ oder „Nicht nötig“.
- **„Erste Schritte“ für neue Konten:** Karte auf der Startseite mit wenigen Punkten, die die Basis selbst abhakt (Name, E-Mail-Adresse für „Passwort vergessen“, Arbeitsplatz des PCs), dazu zwei Tipps. Verschwindet, wenn alles erledigt ist, oder mit „Ausblenden“.
- **Start-ISO:** Vorgabe im Startmenü ist jetzt „Beta“ (ohne signierte Endversion fand „stabil“ kein Release). Nach der Installation zeigt der Anmeldebildschirm am Server die Adresse für den Browser (`https://<Adresse>`) und den Befehl für den Fortschritt. Mit `iso/tests` geprüft; **die ISO ist weiterhin nicht gebootet**.
- Mitgeliefert: QM 0.1.0-beta.7, Signatur 0.1.0-beta.58, Homepage 0.1.0-beta.9 (nur die Kennzeichnung der Rechte), Aufgaben 0.1.0-beta.5 (einmalige Aufgaben, Mustervorlagen, Listen drucken), Kasse 2.3.4-beta.75, Fax 0.1.0-beta.24, Telefon 0.1.0-beta.41.
- Mit Tests geprüft, der Ton zusätzlich im Browser mit nachgestellter Seite. **Nicht auf der VM.** Der Browser spielt den Ton erst nach einer Eingabe auf der Seite; nach dem bloßen Öffnen eines Tabs bleibt er still.

## 0.22.0-beta.77

- **Adresse ohne „https://“ führt jetzt zum Ziel:** Port 80 leitet auf die sichere Adresse weiter (vorher blieb der Browser hängen). Die Firewall öffnet Port 80 für dieselben Netze wie 443; Anfragen ohne passenden Servernamen werden geschlossen. Module dürfen Port 80 nicht belegen.
- **Installation bricht verständlich ab:** `installer/install.sh` nennt bei einem Fehler den Schritt und häufige Ursachen und prüft vor dem Laden der Pakete, ob die Paketquelle erreichbar ist.
- **Anrede überall „Sie“** (Wunsch des Nutzers): Texte und E-Mails der Basis (Bestätigungscode, Einrichtungslink) duzen nicht mehr.
- Mitgeliefert: Kasse 2.3.4-beta.74 (Fehlermeldungen an der Stelle statt Meldefenster), Fax 0.1.0-beta.23 (Papierkorb im Eingang, 7 Tage), Terminzettel 1.3.0-beta.30 und Homepage 0.1.0-beta.8 (melden Störungen in „Mein Überblick“), Telefon 0.1.0-beta.40.
- Mit Tests geprüft (nginx-Konfiguration mit echtem nginx, Abbruchmeldung im Kleinen). **Nicht auf der VM**: Weiterleitung im Praxisnetz, Firewall-Regel und Installation auf Ubuntu 26.04.

## 0.22.0-beta.76

- **Abmeldung bei Untätigkeit auf allen Seiten:** Kasse, Telefon, Fax, Signatur und Aufgaben kennzeichnen ihre selbst wiederholten Abfragen jetzt als Hintergrund (`X-Praxisherz-Hintergrund`, seit beta.74 verlängert die Basis dafür nicht). Damit läuft die Sitzung auch auf der Kasse-Startseite und unter Telefon → Anrufe ab, und die Warnleiste erscheint dort.
- Das Modul `tasks` heißt sichtbar jetzt „Aufgaben“ (Suche der Seitenleiste angepasst).
- Mitgeliefert: Aufgaben 0.1.0-beta.4 (Messwert und Notiz beim Abhaken, E-Mail bei Abweichung), Kasse 2.3.4-beta.73, Telefon 0.1.0-beta.39, Fax 0.1.0-beta.22, Signatur 0.1.0-beta.57.
- An der Basis selbst ändert sich kein Programmteil. Mit Tests geprüft, **nicht auf der VM und nicht hinter echtem nginx**.

## 0.22.0-beta.75

- **Startseite: Karte „Team heute“ für die Praxisleitung** (Wunsch des Nutzers, Entwurf C mit den Balken aus A): Kacheln mit Ampelfarbe – Besetzung der Arbeitsplätze, Aufgaben heute, QM gelesen, Geräte. Ein Klick auf eine Kachel klappt die Einzelheiten darunter auf: Balken je Arbeitsplatz und Funktion, beim QM je Dokument die Namen derer, die es noch nicht gelesen haben.
- Die Kacheln liefern die Module im Feld `team` derselben Abfrage wie die Hinweise (`GET <pfad>/hinweise?team=1`, nur auf der Startseite; Format in `docs/MODUL-SCHNITTSTELLE.md`). Wer sie sieht, entscheidet das Modul: Tasks mit dem Recht „listen“, QM mit dem Recht „vorlegen“. Ohne Kacheln bleibt die Karte verborgen. Die Daten bleiben im Arbeitsspeicher der Seite und werden nicht im Browser abgelegt.
- Mitgeliefert: Tasks 0.1.0-beta.3 und QM 0.1.0-beta.6.
- Mit Tests und im Browser mit den Antworten der Module aus der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.22.0-beta.74

- **„Benutzer wechseln“** (Wunsch des Nutzers, Entwurf A): fester Knopf unten in der Seitenleiste, auf allen Seiten der Basis und der Module. Er meldet ab und führt nach der nächsten Anmeldung an dieselbe Stelle zurück.
- **Anmeldeseite mit Personen-Kacheln:** „Wer arbeitet jetzt?“ zeigt die Personen, die zuletzt an diesem PC angemeldet waren (höchstens sechs, neueste zuerst). Ein Klick wählt die Person, dann genügt das Passwort; „Andere Person“ zeigt das normale Formular. Die Liste liegt nur im Browser dieses PCs (unterschriebenes Cookie nur für die Anmeldeseite, 6 Monate), gesperrte Konten erscheinen nicht, „Diese Namen an diesem PC nicht mehr zeigen“ löscht sie. Abschaltbar unter Einrichtung → Sicherheit → Zugang.
- **Warnung vor der Abmeldung:** Zwei Minuten vorher erscheint oben eine gelbe Leiste mit „Angemeldet bleiben“. Die Restzeit kommt vom Server (`GET /sitzung/stand`, verlängert nicht), damit Arbeit in eingebetteten Ansichten und anderen Tabs mitzählt. Gemerkte Geräte bekommen keine Warnung.
- Die Zähler der Seitenleiste (seit beta.73) halten die Sitzung nicht mehr am Leben: Ihre Abfragen tragen `X-Praxisherz-Hintergrund: 1`, die Anmelde-Prüfung der Module verlängert dann nicht.
- Seiten in Modulen, die selbst laufend nachladen (z. B. Kasse-Startseite, Telefon → Anrufe), verlängern die Sitzung weiterhin; dort erscheint die Warnung deshalb nicht.
- Mit Tests und im Browser mit nachgestellten Antworten geprüft, **nicht auf der VM und nicht hinter echtem nginx** (Weitergabe der Kopfzeile an die Anmelde-Prüfung).

## 0.22.0-beta.73

- **Zähler in der Seitenleiste** (Wunsch des Nutzers): Neben jedem Modul steht auf jeder Seite, wie viel dort ansteht, z. B. neue Faxe, neue Anliegen, offene Rechnungen, offene Aufgaben. Rot, wenn etwas überfällig oder fehlgeschlagen ist, sonst gedeckt.
- **Zahl im Titel des Browser-Tabs:** „(3) Start – Praxisherz“, solange etwas offen ist. Aktualisiert sich jede Minute und beim Zurückkehren in den Tab.
- **„Mein Überblick“ mit allen Modulen:** Jetzt melden auch Kasse, Fax, Telefon und Signatur (bisher nur QM und Tasks). Karte, Zähler und Titel entstehen aus derselben Abfrage `GET <pfad>/hinweise`; neu ist das Feld `zahl` je Hinweis (`docs/MODUL-SCHNITTSTELLE.md`). Beim Wechsel zwischen Seiten gilt eine Antwort 45 Sekunden im Tab weiter, damit nicht jede Seite alle Module neu fragt.
- Das Menü für Modulseiten (`X-Kienzle-Menue`) nennt dazu die meldenden Module (`hinweise`); `KienzleModul::menue()` und `rahmen()` geben sie weiter.
- Mitgeliefert: Kasse 2.3.4-beta.72, Fax 0.1.0-beta.21, Telefon 0.1.0-beta.37, Signatur 0.1.0-beta.56, QM 0.1.0-beta.5, Tasks 0.1.0-beta.2 (Versäumtes im Verlauf).
- Mit Tests und im Browser mit nachgestellten Modulantworten geprüft, **nicht auf der VM**.

## 0.22.0-beta.72

- **Neues Bauteil „Vorgangsspalte“** (`vg-*` in `core.css`) für die linke Spalte von Arbeitsseiten: Kopf mit Drehpfeil, Reiter mit Anzahl, Suche, Filterchips, Zeilen mit farbigem Seitenstreifen und runden Symbolknöpfen. Kasse und Signatur nutzen es jetzt gleich (380 px). Regeln in `docs/MODUL-GESTALTUNG.md`.
- Runde Symbolknöpfe behalten ihre Form auch in Formularen (`form.inline`); `.ib.haupt` hebt die Hauptaktion grün hervor.
- Mit Tests und im Browser der Vorschau geprüft, **nicht auf der VM**.

## 0.22.0-beta.71

- **Seitenleiste neu gruppiert (Gruppierung C, Wahl des Nutzers):** „Praxis“ enthält das Tägliche (Öffnungszeiten, Benutzer und Gruppen, Drucker). Alles selten Gebrauchte steht unter „Einrichtung“ mit Zwischenüberschriften: Praxis und Geräte (Praxisdaten, Arbeitsplätze, Server), Anbindungen (T2med, Verbindungen, Dienste), System (Sicherung, Updates, Module, Sicherheit). Die Gruppe „Betrieb“ entfällt, die Seite „Praxis“ heißt „Praxisdaten“. Menüwege in allen Hinweistexten angepasst. Sortieren per Ziehen bleibt je Abschnitt.
- **Suche in der Seitenleiste (Entwurf A):** Feld oben (Strg + K), Ergebnisse darunter in drei Gruppen: Seiten, Einstellungen (auch Reiter und einzelne Einstellungen, z. B. „Papierbreite Bondrucker“, „IBAN“, „Passwortregeln“) und Vorgänge. Für Vorgänge führt der Treffer in die Suche des jeweiligen Moduls (Kasse, Signatur, Fax, QM) – die Basis selbst kennt keine Patientendaten und durchsucht deshalb keine Vorgänge. Pfeiltasten wählen, Enter öffnet, Esc schließt.
- **Offene Einrichtungspunkte nachvollziehbar (Entwurf A mit Zahl):** Statt des blauen Punkts steht in der Seitenleiste die **Anzahl** der offenen Punkte. Auf der betroffenen Seite nennt ein Kasten „Auf dieser Seite noch offen (N)“ jeden Punkt mit Erklärung; „Zeigen“ springt an die Stelle (richtiger Reiter, Abschnitt klappt auf und ist blau umrandet), „Erledigt“ bestätigt Handpunkte direkt dort und führt auf die Seite zurück. Ziele einiger Punkte genauer (Netzwerkspeicher → Verbindungen/Netzwerkspeicher, Schlüsselblatt und NAS-Schnappschüsse → Abschnitt der Sicherung).
  - Gilt für die Seiten der Basis. Bei Modulen zeigt die Zahl am Modulnamen, wie viele Punkte in dessen Einstellungen offen sind; den Kasten gibt es dort noch nicht.
- Mit Tests und im Browser der Vorschau (erfundene Daten) geprüft, **nicht auf der VM**.

## 0.22.0-beta.70

- **Startseite: Karte „Mein Überblick“** (Wunsch des Nutzers, Entwurf A): Jede Person sieht nach der Anmeldung, was für sie ansteht, z. B. Dokumente im QM zu lesen oder zu vidieren, offene Aufgaben, überfällige Gerätewartungen. Rotes steht oben; ein Klick führt an die Stelle im Modul.
- Dafür der neue Schalter `[web] hinweise = true` in `module.toml` (core_api 2): Die Startseite fragt solche Module im Browser mit `GET <pfad>/hinweise` ab (Format in `docs/MODUL-SCHNITTSTELLE.md`). Die Basis liest keine Daten der Module; Texte werden nie als HTML eingesetzt, Links nur in das meldende Modul. Module ohne den Schalter bleiben unverändert.
- Mitgeliefert: neues Modul Tasks 0.1.0-beta.1 (Aufgabenlisten, Team-Tafel, Gerätebuch) und QM 0.1.0-beta.4 (meldet Hinweise). Symbol für Tasks in der Seitenleiste, lokale Vorschau und Bildschirmfotos um Tasks erweitert.
- Urlaub erscheint noch nicht im Überblick (dafür gibt es noch keine Daten in Praxisherz).
- Mit Tests und im Browser mit nachgestellten Modulantworten geprüft, **nicht auf der VM**.

## 0.22.0-beta.69

- **Einheitliche Knöpfe (Entwurf A, Wahl des Nutzers am 28.11.2026):** neues Bauteil `.ib` in `core.css` (runder Symbolknopf, 34 px; `.ib.rot` für Löschen, `.ib.klein`) und **Löschen mit doppelter Absicherung** in `core.js`: Ein Knopf mit `data-loeschen="Frage"` zeigt beim ersten Klick an der Stelle „Wirklich löschen?“ mit ✓ und ✕; erst ✓ führt die Aktion aus (Formulare und Knöpfe mit eigenem Skript, auch per Tastatur, Esc bricht ab). Gilt für alle Module über den Rahmen der Basis.
- Basis-Seiten: Entfernen/Trennen bei Verbindungen, Diensten, Druckern, Arbeitsplätzen und Passkeys fragen jetzt so nach.
- Regeln in `docs/MODUL-GESTALTUNG.md` (Abschnitt „Knöpfe für Aktionen“).
- Mit Tests geprüft; die Rückfrage selbst (JavaScript) im Vorschau-Browser, **nicht auf der VM**.

## 0.22.0-beta.68

- **Praxis → Öffnungszeiten → Regelmäßige Zeiten (Entwurf A, Wahl des Nutzers):** Zeiten dürfen frei getippt werden, z. B. „8-12, 13-16 uhr“, „8 bis 12 Uhr und 14.30–18 h“ oder „8-12/14-18“; beim Verlassen des Feldes schreibt die Seite sie einheitlich um („✓ umgeschrieben zu 08:00-12:00, 13:00-16:00“), Unlesbares wird sofort rot angemerkt. Der Server versteht dieselben Schreibweisen (auch ohne JavaScript).
- Je Tag ein Knopf **„Kopieren“**: Zieltage anklicken, wahlweise mit Telefonzeiten, „Übertragen“; die übernommenen Zeilen sind markiert und werden mit „Speichern“ gespeichert.
- Gleiche Regeln in `core.js` und `Zeiten::fenster` (Test `tests/core/test_zeiten_js.py`). `core.css`/`core.js` mit neuer Versionsnummer.
- Mit Tests und in Chromium (Tippen, Umschreiben, Kopieren) geprüft, **nicht auf der VM**.

## 0.22.0-beta.67

- **Ärztlicher Bereitschaftsdienst jetzt unter Praxis → Öffnungszeiten** (neuer Reiter „Bereitschaftsdienst“, Wunsch des Nutzers): Einträge jede Woche gleich, an Feiertagen oder an einem Datum (ersetzt an diesem Tag alle anderen), „Bis“ früher als „Von“ = über Nacht; Praxis aus den Vertretungspraxen; Hinweis unter der Karte (Vorgabe „Ärztlicher Bereitschaftsdienst: 116 117“, leer = keiner). Dienste an vergangenen Tagen fallen nach einer Woche weg. Eine Praxis, die beim Bereitschaftsdienst steht, lässt sich nicht löschen.
- Die Verbindung `zeiten` enthält dazu `dienste` (wann, datum, von, bis, praxis) und `notdienst`; das Modul Homepage zeigt daraus die Öffnungszeiten-Karte.
- Mitgeliefert: Modul Homepage 0.1.0-beta.6. Bildschirmfoto „bereitschaftsdienst“ und README ergänzt.
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM**.

## 0.22.0-beta.66

- **Praxis → Server (Entwurf B):** Reiter Name | Zustand | Neustart (`?bereich=`). „Zustand“ zeigt die Kacheln des Server-Zustands (wie auf der Startseite), „Neustart“ die beiden Knöpfe „Dienste neu starten“ und „Server neu starten“.
- **Alle Seiten 1400 px breit** (Wunsch des Nutzers): auch Basis-Seiten ohne Knopfleiste (vorher 940 px); Fax und Terminzettel ebenfalls.
- **Seitenleiste:** Auch die Einträge unter „Praxis“ und „Betrieb“ lassen sich wie die Anwendungen per Ziehen oder Alt + Pfeil sortieren; die Reihenfolge merkt sich der Browser je Gruppe (`localStorage` `kienzle.menu.reihe.<gruppe>`).
- Mit Tests und im Browser der Vorschau geprüft, **nicht auf der VM**.

## 0.22.0-beta.65

- **Vertretungspraxen gibt es nur noch unter Praxis → Öffnungszeiten** (Wunsch des Nutzers): Die Verbindung `zeiten` enthält jetzt die ganze Liste (`praxen` mit `id`, Name, Anschrift, Telefon, Zusatz); das Modul Homepage pflegt keine eigene mehr und wählt den Bereitschaftsdienst aus dieser Liste.
- Mitgeliefert: Modul Homepage 0.1.0-beta.5 (Details in `modules/homepage/RELEASE.md`). Bildschirmfotos und Modul-Vorschau angepasst, Bild „homepage-praxen“ entfällt.
- Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.22.0-beta.64

- Mitgeliefert: Modul Homepage 0.1.0-beta.4 mit Öffnungszeiten-Karte und Bereitschaftsdienst (Details in `modules/homepage/RELEASE.md`).
- README, Bildschirmfoto „homepage-oeffnungszeiten“, Szenenliste des Videos und Modul-Vorschau (erfundene Öffnungszeiten für die Homepage) ergänzt; Testlauf um die Tests der Öffnungszeiten erweitert.
- Am Server der Basis ändert sich nichts. Nur mit Tests und in der lokalen Vorschau geprüft, nicht auf der VM.

## 0.22.0-beta.63

Neues Design, dritter Teil (Entwürfe vom 28.11.2026):
- **Mein Konto (B):** links Profil (Name mit Stift, Gruppen) und „Mein Arbeitsplatz“, rechts die Anmeldewege als Ausklappzeilen (E-Mail, Passwort, SMS-Code, Authenticator-App, Passkeys, Geräte); „Abmelden“ oben rechts.
- **Praxis → Öffnungszeiten (A):** Reiter Kalender | Regelmäßige Zeiten | Feiertage | Vertretungspraxen mit Symbolen und „+ Schließung“ oben rechts im Seitenkopf.
- **Startseite (A):** Titel „Guten Tag, <Vorname>“, breit; Einrichtung und Server-Zustand oben nebeneinander, die Module darunter.
- **Praxis → T2med:** gleicher Seitenkopf wie alle anderen Seiten (eigene Klassen `basis-kopf`/`basis-reiter` entfallen).
- Praxis → Server ist noch unverändert (noch kein Entwurf gewählt).
- Mit Tests und im Browser der Vorschau (erfundene Daten) geprüft, **nicht auf der VM**.

## 0.22.0-beta.62

Neues Design, zweiter Teil (Entwürfe vom 28.11.2026):
- **Praxis → Benutzer und Gruppen (C):** Benutzer als Liste (ganze Zeile öffnet den Benutzer, Gruppen als Marken, gesperrt/Einrichtung offen als Marke), darunter die Gruppen als Kacheln (Mitglieder, Module). Oben rechts „Benutzer anlegen“ und „Gruppe hinzufügen“. Eine Kachel öffnet nur diese Gruppe (`/verwaltung/gruppen?name=`), „Gruppe hinzufügen“ nur das Formular (`?neu=1`); nach dem Speichern zurück zur Liste.
- **Praxis → Verbindungen (A):** Kacheln je Verbindung mit Zustand (eingerichtet, nicht eingerichtet, Fehler); ein Klick öffnet sie allein (`?v=mail|sms|letterxpress|uebersetzung|ablage|nutzung`), „Alle Verbindungen“ oben rechts führt zurück. Nach dem Speichern bleibt die Verbindung offen. Kachel T2med führt zu Praxis → T2med.
- **Praxis → Arbeitsplätze (B, für Admins):** zuerst die Liste der eingerichteten PCs (Stand, Adresse, Version, „⋯“ mit Umbenennen und Entfernen), darunter eingeklappt Paket, Namen bekannt machen und „Von Hand einrichten“; „Arbeitsplatz einrichten“ oben rechts klappt das Paket auf. Ohne Anmeldung bleibt die Hilfeseite wie bisher.
- **Praxis → Praxis (A):** Reiter Name und Anschrift | Konto | Steuer (`?bereich=`).
- Mit Tests und im Browser der Vorschau (erfundene Daten) geprüft, **nicht auf der VM**.

## 0.22.0-beta.61

- **Google-Unternehmensprofil angebunden** (Praxis → Verbindungen → „Google-Unternehmensprofil“): Anmeldung wie bei Gmail mit dem eigenen Google-Zugang der Praxis (Desktop-App, Berechtigung `business.manage`, Code aus der Adresszeile), danach Standort wählen. Übertragen werden die **Öffnungszeiten** (Sprechzeiten der Woche) und die **Schließ-, Feier- und Sondertage** der nächsten gut 13 Monate als Sonderzeiten, automatisch nach jeder Änderung unter Praxis → Öffnungszeiten (und beim ersten Öffnen der Seite an einem neuen Tag); dazu „Jetzt übertragen“ und „Standorte neu laden“. Eine leere Woche wird nie geschickt, damit bei Google nichts gelöscht wird. Vertretungen kennt Google nicht.
- Öffnungszeiten: neuer Haken **„Google-Unternehmensprofil“** je Schließung/Sonderöffnung (bei verbundenem Google vorgewählt) und bei den Feiertagen; im Kopf der Seite steht das Ergebnis der letzten Übertragung.
- **Voraussetzung bei Google:** Die Schnittstellen für Unternehmensprofile gibt Google nur auf Antrag frei (Profil seit mindestens 60 Tagen bestätigt, Website der Praxis; Kontaktformular „Application for Basic API Access“; Prüfung bis zu 14 Tage). Die Anleitung steht im Abschnitt.
- Übertragung macht der root-Dienst `kienzle-verbindungen` (das Webinterface hat kein Netz); Zugangsdaten nur in `/etc/kienzle/verbindungen/konfiguration.json`, nie in der Anzeige.
- Geprüft mit Tests (Google-Schnittstelle nachgestellt); **nicht mit echtem Google-Konto, nicht auf der VM geprüft.**

## 0.22.0-beta.60

Neues Design für weitere Seiten (Entwürfe vom 28.11.2026, Seitenkopf mit Reitern oben rechts wie bei Module/Updates):
- **Betrieb → Sicherheit (A):** Reiter Firewall | Zugang | Passwörter | Protokoll (`?bereich=`), je Reiter ein Bereich; roter Zähler bei zu lockeren Passwortregeln oder unbestätigter Firewall.
- **Betrieb → Sicherung (B):** Zustand oben (letzte Sicherung, Prüfung, Probe, Aufräumen), alles andere eingeklappt (Zeitplan, Schutz, Benachrichtigung, Aufbewahrung, Schlüsselblatt, Wiederherstellen, Einstellungen exportieren) mit Zustandsmarke; Reiter Sicherung | Protokoll (Einträge der Sicherung aus dem Protokoll), „Jetzt sichern“ oben rechts.
- **Praxis → Dienste (A):** Liste wie bei den Modulen, „⋯“ mit Neues Geheimnis/Entfernen; „Dienst hinzufügen“ oben rechts öffnet das Formular (`?neu=1`). Seitentitel jetzt „Dienste“ wie in der Seitenleiste.
- **Praxis → Drucker (A):** Reiter Drucker | Virtuelle Drucker | Zuordnung | Aufträge (Zähler offener Aufträge), Drehpfeil = Drucker suchen; echte Drucker als Liste mit „⋯“ (Testseite, Entfernen); Suchen, von Hand eintragen, Ablage-Ordner und Windows-Netz eingeklappt. Nach einer Aktion bleibt der Reiter offen.
- Mit Tests und im Browser der Vorschau (erfundene Daten) geprüft, **nicht auf der VM**.

## 0.22.0-beta.59

- **Betrieb → Module neu (Entwurf B):** eine Liste statt Kacheln (Symbol, Name, Beschreibung, Version, Zustand mit Punkt, eine Pille „✓ aktuell ⟳“ bzw. „↑ Auf … aktualisieren“, „⋯“ mit Neustart und Entfernen). Oben ein Schalter „Automatische Updates“ und ein Hinweis „N Updates verfügbar“; noch nicht installierte Module eingeklappt unter „Weitere Module“. Die Knöpfe unten („Status der Dienste aktualisieren“, „Nach Modulen sehen“, „Automatische Updates …“) entfallen.
- **Seitenkopf wie in den Modulen für Module und Updates:** rechts oben die Reiter „Module“ bzw. „Updates“ (mit rotem Zähler) und „Protokoll“ (`?ansicht=protokoll`) und ein runder Drehpfeil (nach Updates sehen). Beim Modul-Dienst erneuert „Nach Updates sehen“ jetzt auch den Zustand der Dienste.
- Updates: „Kanal und Signaturprüfung“ und „Zurück auf eine frühere Version“ sind eingeklappt; das Protokoll steht im eigenen Reiter.
- Für Basis-Seiten: `V::page(…, ['werkzeuge' => …])` mit `V::reiter()` und `V::drehpfeil()` setzt den Seitenkopf und macht die Seite 1400 px breit; Rückmeldungen (`flash`) erscheinen unter dem Seitenkopf. `docs/MODUL-GESTALTUNG.md` ergänzt. (Praxis → T2med nutzt noch eigene Klassen `basis-kopf`/`basis-reiter`; beides wird beim Umbau der übrigen Seiten zusammengeführt.)
- Mit Tests und im Browser der Vorschau (erfundene Daten) geprüft, **nicht auf der VM**.

## 0.22.0-beta.58

- Ende-zu-Ende-Prüfung mit nginx: Die Seitenprüfungen lasen die Antwort mit `grep -q` aus einer Pipe; bei großen Seiten (Druckerseite) bricht `curl` dann mit einem Schreibfehler ab, und die Prüfung meldete einen Fehler, obwohl der Text da war. Jetzt wird die ganze Ausgabe gelesen. Am Programm ändert sich nichts. Sicherung, Servername und Drucker liefen im Container bereits durch.

## 0.22.0-beta.57

- **Seitenleiste:** Die Gruppe „Einrichten“ gibt es nicht mehr. „Server“ und „Arbeitsplätze“ stehen jetzt unter „Praxis“, dazu neu „T2med“ (Wunsch des Nutzers). Alle Menüwege in Texten heißen entsprechend „Praxis → Server/Arbeitsplätze/T2med“.
- **Neue Seite Praxis → T2med** (`/verwaltung/t2med`) mit einer Leiste oben wie in den Modulen: Reiter „FHIR-Verbindung“ (Adresse, API-Schlüssel, Zertifikat, Prüfen – bisher unter Praxis → Verbindungen), „GDT“ (Anleitung für „Akte öffnen“ mit Importdatei `C:\Praxisherz\GDT\AUFRUFi.gdt`, Feldern der Datei und Liste der Arbeitsplätze mit Agent) und „Funktionsleiste“ (Drittanbieter-Zugriff und Knopf in der T2med-Funktionsleiste, Aufrufadressen aller Module). Unter Praxis → Verbindungen steht nur noch ein Verweis.
- **Fehler behoben:** Unter Praxis → Server blieb das Feld „Name des Servers“ leer, wenn der Server einen Namen ohne Endung hat (z. B. `praxisherz`, so bei der Erstinstallation). Ursache: `substr($name, 0, -0)` ergibt einen leeren Text. Außerdem zeigt die Seite jetzt alle Adressen, unter denen Praxisherz gerade erreichbar ist.
- Mit Tests geprüft (`tests/php/server.php`, `verbindungen.php`, `starter.php`) und als Bild aus der Testumgebung angesehen; nicht auf der VM und nicht mit T2med geprüft (GDT-Gerät in T2med: Menüname nicht geprüft).

## 0.22.0-beta.56

- Dokumentation: `docs/MODUL-GESTALTUNG.md` beschreibt jetzt zentral Seitenbreite, Seitenkopf (Titel, Knopfleiste mit Symbolen, Zähler, Einstellungen zuletzt), Symbole und Meldungen für alle Module. Am Programm ändert sich nichts.

## 0.22.0-beta.55

- **Neu: Praxis → Öffnungszeiten** (Wunsch des Nutzers: zentrale Verwaltung in der Basis, Entwurf B mit dem Feiertagsteil aus A).
  - Links ein Monatskalender (geschlossen rot, Feiertag gelb, Sonderöffnung blau; Tag anklicken öffnet den Eintrag oder legt eine Schließung an) und „Als Nächstes“, rechts das Bearbeiten: Art (Urlaub, Fortbildung, Geschlossen, Sonderöffnung), Von/Bis, Bezeichnung, **Vertretung je Zeitraum** (mehrere Zeilen, auch je Tag eine andere Praxis), zusätzlicher Hinweis, „Wo erscheint es?“ (Homepage, Telefonansage) und die fertige Ansage („So hört es der Anrufer“) sowie der Satz für die Homepage.
  - **Regelmäßige Zeiten:** Sprechzeiten und getrennt pflegbare Telefonzeiten je Wochentag (leer = wie Sprechzeiten).
  - **Feiertage** je Bundesland ohne Internet berechnet (Ostern, Buß- und Bettag usw.), einzeln an- und abwählbar; die Wahl gilt jedes Jahr. Gesetzliche Feiertage sind vorgewählt; regionale (z. B. Fronleichnam in Sachsen, Mariä Himmelfahrt in Bayern), Rosenmontag, Heiligabend, Silvester und Brückentage zum Anhaken. Schalter für Ansage am Telefon und Ankündigung auf der Homepage.
  - **Vertretungspraxen** als eigene Liste (Name, Anschrift, Telefon, Zusatz); eine Praxis in einer kommenden Schließung lässt sich nicht löschen.
- **Neues Recht der Basis „Öffnungszeiten pflegen“** (`core:zeiten`), in der Gruppe MFA vorgewählt (Admin und Arzt ohnehin). Ohne Basis-Admin zeigt die Seitenleiste unter „Praxis“ nur „Öffnungszeiten“. Rechte-Matrix beim Benutzer und bei den Gruppen mit Abschnitt „Praxisherz (Basis)“.
- **Neue Verbindung `zeiten`** für Module (`[[connections]] id = "zeiten"`, Aufbau in `docs/MODUL-SCHNITTSTELLE.md`): Die Basis rechnet Wochenzeiten, kommende Schließungen und die gewählten Feiertage der nächsten drei Jahre mit fertigen Texten aus und lässt sie vom Dienst `kienzle-verbindungen` an die Module verteilen (nach jeder Änderung, sonst beim ersten Öffnen der Seite an einem neuen Tag). Erste Nutzer: Homepage und Telefon.
- Google-Unternehmenseintrag ist noch nicht angebunden (geplant als zweiter Schritt unter Praxis → Verbindungen).
- Geprüft mit Tests (`tests/php/zeiten.php`, `tests/core/test_zeiten.py`); **nicht auf der VM und nicht im echten Browser geprüft.**

## 0.22.0-beta.54

- Ende-zu-Ende-Prüfung mit echtem nginx (`tests/integration/nginx.sh`, Container Ubuntu 26.04 auf GitHub) auf den heutigen Stand gebracht: Sie erwartete auf der Update-Seite und der Modulseite noch Texte einer älteren Gestaltung. Seit dem Test der Start-ISO war der Container-Lauf vorher abgebrochen, deshalb fiel das nicht auf. Am Programm ändert sich nichts.
- Die Prüfung läuft nur unter Ubuntu 26.04 (Installer); hier nicht ausführbar, das Ergebnis zeigt der Lauf auf GitHub.

## 0.22.0-beta.53

- Prüfung auf GitHub: Nach beta.52 lief der Ubuntu-26.04-Container weiter und scheiterte an zwei Tests des Sprachmenüs (Kokoro-Installer prüft `ensurepip`). Das Paket `python3-venv` steht jetzt in der Paketliste des Containers. Am Programm ändert sich nichts.
- Lokal mit allen Tests geprüft; ob der Container-Lauf ganz grün wird, zeigt der nächste Lauf auf GitHub.

## 0.22.0-beta.52

- Prüfung auf GitHub: Der Testlauf im Ubuntu-26.04-Container brach seit dem Test der Start-ISO ab („No module named 'yaml'“). Das Paket `python3-yaml` steht jetzt in der Paketliste beider Testläufe. Am Programm selbst ändert sich nichts.
- Lokal mit allen Tests geprüft; ob der Container-Lauf auf GitHub grün wird, zeigt der nächste Lauf.

## 0.22.0-beta.51

- Bildschirmfotos: Die Seiten der Basis (Start, Benutzer, Gruppen, Einrichtung, Starter) zeigen jetzt auch das Modul Homepage im Menü und bei den Rechten (`scripts/bildschirmfotos.php`); Bilder neu erzeugt.
- Nur Bildwerkzeuge und Bilder, keine Änderung am Server. In der lokalen Vorschau erzeugt, nicht auf der VM.

## 0.22.0-beta.50

- **Alte Verweise aufgeräumt (Wunsch des Nutzers): Der Praxisherz-Agent ist der Hauptweg, Handanleitungen bleiben eingeklappt als Notweg.**
- Einrichtungs-Überblick: Die drei Handpunkte am PC („Zertifizierungsstelle eingerichtet“, „Virtuelle Drucker eingerichtet“, „Arbeitsplatz-Starter der Module neu installiert“) sind ein Punkt „Praxisherz-Agent auf allen Arbeitsplätzen installiert (Starter, Zertifikat, Drucker)“ mit der Zahl der angemeldeten Arbeitsplätze. Ohne Modul mit T2med-Start bleibt nur der Punkt zum Zertifikat. Ein früher bestätigter Starter-Punkt gilt weiter als erledigt.
- Seite Einrichtung, Arbeitsplätze, Servername, Installer und Anleitung im Paket (LIESMICH) verweisen auf das Paket bzw. den Agent; LIESMICH nennt `install-drucker.ps1` als Notweg, falls die Drucker fehlen, und den T2med-Menüpunkt „Drittanbieter-Zugriffe verwalten → Neue URL hinzufügen“.
- Menüwege in Texten wie in der Seitenleiste: „Einrichten → Server/Arbeitsplätze“, „Praxis → Praxis/Benutzer und Gruppen/Drucker/Verbindungen/Dienste“, „Betrieb → Sicherung/Updates/Module/Sicherheit“, „Startseite → Einrichtung“ statt „Verwaltung → …“.
- Entfernt: Weiterleitung des alten Kasse-Starters ohne Modulangabe (`data-starter`, `Modules::starterPath`; alle Module senden `&m=`), Symbol des nicht mehr vorhandenen Menüpunkts `/verwaltung/arbeitsplaetze`, Stil für den alten Abmelden-Link in der Leiste (`core.css?v=42`, `core.js?v=8`).
- Start-ISO heißt jetzt `praxisherz-start.iso`, vorbelegter Servername in Doku und Kommentaren `praxisherz`. Video: Titelbild mit Herz statt „K“.
- Doku (README, ARCHITEKTUR, INSTALLATION, VM-TEST mit neuem Abschnitt zum Agent, MODULE-TOML, MODUL-SCHNITTSTELLE) auf den aktuellen Stand; Bildschirmfotos neu erzeugt.
- Mit Tests geprüft. Nicht auf der VM, nicht unter Windows geprüft.

## 0.22.0-beta.49

- Neues Modul **Homepage** (`modules/homepage`, 0.1.0-beta.1) wird mitgeliefert: Mitteilungen (Vertretung, Impfstoff lieferbar, Sonderöffnungszeiten, freier Text) auf die WordPress-Homepage der Praxis, mit Plugin „Praxisherz-Hinweise“. Details in `modules/homepage/RELEASE.md`.
- Globus-Symbol für das Modul „Homepage“ in Seitenleiste und Startseite.
- Lokale Vorschau (`scripts/modul-vorschau`) und Bildschirmfotos um die Homepage erweitert.
- Mit Tests geprüft. Nicht auf der VM geprüft.

## 0.22.0-beta.48

- **README und Bilder aktualisiert:** Übersicht aller Module mit Stand und Funktionen (Kasse, Terminzettel, Signatur, Qualitätsmanagement, Telefon, Fax), neue Abschnitte und Bilder für Telefon (Vorgänge, Statistik, Anlage), Fax (Senden, Eingang) und den Signatur-Editor; alle vorhandenen Bilder neu erzeugt. Das Erklärvideo bekommt die neuen Szenen (`scripts/video-bauen.py`).
- Bildschirmfotos: Die Seiten der Basis zeigen jetzt die echten Module (Menü, Rechte, Gruppen, Starter) statt des Beispielmoduls; die Modul-Vorschau (`scripts/modul-vorschau/`) kann Fax und Telefon mit erfundenen Daten (`init-fax-telefon.php`), die Signatur zeigt eine erfundene Live-Ansicht des Pads.
- Nur Dokumentation und Werkzeuge für Bilder, keine Änderung am Server. Bilder mit Chromium in der lokalen Vorschau erzeugt, nicht auf der VM.

## 0.22.0-beta.47

- **Fehler behoben (Nutzer-Meldung): Webinterface ließ sich nach dem Update auf beta.46 nicht anpassen.** nginx lehnte die Konfiguration ab („fastcgi_busy_buffers_size must be less than the size of all fastcgi_buffers minus one buffer“), weil beta.46 in der Anmeldeprüfung `/_auth/` nur `fastcgi_buffer_size 32k` vergrößert hatte. Jetzt passen die Puffer zusammen (`fastcgi_buffers 8 32k`). Die alte Konfiguration blieb bis dahin aktiv; Module, die die Personenliste brauchen (QM: Vorlegen), gehen erst mit diesem Stand.
- Neuer Test: Die erzeugte Konfiguration aller Module wird mit echtem `nginx -t` geprüft (fängt genau diesen Fehler); nginx gehört jetzt zu den Paketen der Testläufe auf GitHub.
- Mit Tests geprüft (nginx 1.24 in der Testumgebung). Nicht auf der VM geprüft.

## 0.22.0-beta.46

- **Neu für Module: Personenliste (`[web] personen = true`, core_api 2).** Ein Modul, das es in `module.toml` anfordert, bekommt mit jeder Anfrage die aktiven Konten mit Zugang zu diesem Modul: Anmeldename, Anzeigename, Gruppen (Rollen) und Rechte im Modul (Kopfzeile `X-Kienzle-Personen` bzw. `KIENZLE_PERSONEN`, PHP `$k->personen()`). Keine E-Mail-Adressen, keine Rechte in anderen Modulen; die Liste wird 30 Sekunden zwischengespeichert. Erster Nutzer: Qualitätsmanagement (Dokumente an die Gruppe „MFA“ vorlegen). Andere Module bekommen die Kopfzeile nicht.
- nginx: größerer Puffer für die Antwort der Anmeldeprüfung (`fastcgi_buffer_size 32k` in `/_auth/`), damit Menü und Personenliste sicher hineinpassen. Wirkt nach dem nächsten Erzeugen der nginx-Konfiguration (Update bzw. `install.sh`).
- Symbol für das Modul „Qualitätsmanagement“ in Seitenleiste und Startseite.
- Fehler behoben: Die in beta.45 angelegte `core/client/starter/.gitignore` brach den Bau des Basis-Releases (Punktdateien sind im Archiv nicht erlaubt; Test `test_bauen_und_signieren`). Die Regel steht jetzt in der obersten `.gitignore`.
- Geprüft mit Tests (Weitergabe nur an anfordernde Module, Prüfung der Liste im PHP-Helfer, nginx-Vorlage, Manifest). **Nicht auf der VM geprüft.**

## 0.22.0-beta.45

- Gleicher Inhalt wie beta.44, ohne eine versehentlich mitgelieferte Programmdatei im Archiv. Die Vorabversion beta.44 bitte auf GitHub löschen (Release und Tag `core-v0.22.0-beta.44`).

## 0.22.0-beta.44

- **Keine Übergänge von „Kienzle“ mehr** (Wunsch des Nutzers): T2med-Aufrufe nur noch `praxisherz-…://` (die früheren `kienzle-…://` werden nicht mehr eingerichtet und vom Starter abgelehnt), kein früherer Programmname `kienzle-starter-…` für ältere Agenten, keine Ordner `C:\Kienzle` (GDT, Programm, Daten), keine alte Druckermarke „Kienzle-Suite“, keine alten Autostart- und Aufgabeneinträge, keine Ausweichsuche des Updaters und der Start-ISO nach dem früheren Repository-Namen. Zertifikate neuer Installationen heißen „Praxisherz“.
- Agent 2.4.0. **Bestehende PCs:** einmal `Praxisherz-Setup.exe` neu ausführen; in T2med die Aufrufadressen auf `praxisherz-…://` umstellen (Verwaltung → Verbindungen → T2med) und beim GDT-Gerät `C:\Praxisherz\GDT\AUFRUFi.gdt` eintragen.
- Mit Tests geprüft, nicht unter Windows und nicht auf der VM.

## 0.22.0-beta.43

- Neu veröffentlicht nach dem Bereinigen der Git-Geschichte (gleicher Inhalt wie die vorige Vorabversion). Die vorigen Vorabversionen bitte auf GitHub löschen.

## 0.22.0-beta.42

- Neue Verbindung **Übersetzung (DeepL)** unter Verwaltung → Verbindungen: Schlüssel der DeepL API Free (endet auf „:fx“) oder Pro, „Schlüssel prüfen“ zeigt die genutzten Zeichen des Monats. Module melden sie mit `[[connections]] id = "uebersetzung"` an (zuerst die Signatur für Sprachfassungen von Vorlagen). Mit Tests geprüft, nicht mit DeepL und nicht auf der VM.

## 0.22.0-beta.41

- **Fehler behoben (Nutzer-Meldung): Agent hing nach einem Neustart des PCs über 30 Minuten auf „wird aktualisiert“.** Scheiterte die Selbstaktualisierung (z. B. Laden dauerte länger als 20 Sekunden oder die alte Programmdatei ließ sich nicht austauschen), versuchte der Agent es alle 2 Sekunden erneut. Das Symbol zeigte dadurch dauerhaft den blauen Punkt, und der Grund stand nirgends. Jetzt: Laden darf bis zu 3 Minuten dauern; nach einem Fehlschlag wartet der Agent 10 Minuten bis zum nächsten Versuch; der Grund steht in `starter.log` und als gelbe Zeile „Aktualisierung“ im Statusfenster. Ist die frühere Programmdatei noch belegt, weicht der Agent auf einen eigenen Namen aus (wird beim nächsten Start aufgeräumt). Dauert eine Aktualisierung länger als 6 Minuten, zeigt das Symbol rot „Update hängt“ mit Hinweis statt endlos blau. Agent 2.3.13.
- Der Farbpunkt am Taskleisten-Symbol und im Statusfenster ist größer und hat einen weißen Rand, damit die Farbe auch klein zu erkennen ist.
- Mit Tests geprüft. **Nicht unter Windows geprüft.**

## 0.22.0-beta.40

- **Fehler behoben (Nutzer-Meldung): Drucker einrichten lief nach 3 Minuten in eine Zeitüberschreitung.** Abgleich mit dem bewährten Handskript `install-drucker.ps1`: gleiche Schritte, aber jeder Schritt, der bei einem festhängenden Druckspooler ewig warten kann (Spooler neu starten, Treiber, Anschluss, Drucker anlegen/umstellen), läuft mit eigener Frist. Hängt der Spooler, beendet der Agent ihn hart und startet ihn neu. Internetdrucken (DISM, als Systemdienst oft minutenlang) wird nur einmal eingeschaltet (`internetdrucken.ok`). Agent 2.3.12.
- Mit Tests geprüft. **Nicht unter Windows geprüft.**

## 0.22.0-beta.39

- **Fehler behoben (Nutzer-Meldung): Taskleisten-Symbol hing („reagiert nicht“).** Das Fenster war nicht an einen festen Thread gebunden; Go konnte die Nachrichtenschleife auf einen anderen Thread verlegen, danach kamen keine Fensternachrichten mehr an. Jetzt `runtime.LockOSThread()` (Agent 2.3.11).
- Mit Tests geprüft. **Nicht unter Windows geprüft.**

## 0.22.0-beta.38

- **Fehler behoben: Beim Setup blieb das PowerShell-Fenster leer** und schloss sich bei einem Fehler sofort. Das Setup startet die Einrichtung jetzt mit sichtbarem Fenster; bei einem Fehler bleibt es offen („FEHLER: …“), das Protokoll steht in `%TEMP%\praxisherz-einrichtung.log` (Agent 2.3.10).
- **Einrichten → Server:** Der heutige Servername wird wieder angezeigt, auch mit einer Endung, die nicht in der Auswahl steht (z. B. eigene Domain; erscheint als „(bisher)“).
- **Einrichten → Arbeitsplätze:** statt der Adressliste ein Verweis auf **Verwaltung → Verbindungen → T2med**. Dort stehen jetzt alle Aufrufadressen aller Module (neue Schreibweise, frühere funktioniert weiter).
- Sichtbares „Kienzle“ entfernt: GDT-Ordner im Hilfetext `C:\Praxisherz\GDT`, Druckerbeschreibungen und Druckermodell „Praxisherz …“ (bestehende Warteschlangen werden weiter erkannt).
- Mit Tests geprüft. **Nicht unter Windows und nicht auf der VM geprüft.**

## 0.22.0-beta.37

- **Fehler behoben (Nutzer-Meldung): Agent meldete „agent.json fehlt … C:\ProgramData\Praxisherz“.** Lagen im neuen Ordner schon Einstellungen, der Zugang des Agents aber nur im früheren Ordner „Kienzle“ (z. B. Paket nicht bis zum Ende gelaufen), suchte der Agent im neuen. Jetzt gilt der Ordner, in dem der Zugang liegt (Agent 2.3.9).
- Taskleisten-Symbol und Statusfenster zeigen das Herz statt „K“.
- Mit Tests geprüft. **Nicht unter Windows geprüft.**

## 0.22.0-beta.36

- **Windows: `Praxisherz-Setup.exe`** (Einrichten → Arbeitsplätze): eine Datei, Doppelklick, Windows fragt nach Administratorrechten, dann läuft die Einrichtung im eigenen Fenster. Technisch das Starterprogramm mit angehängtem Paket (entpackt in einen Temp-Ordner, der danach gelöscht wird). Das ZIP-Paket gibt es weiter. Ohne kostenpflichtige Code-Signatur warnt Windows beim ersten Start („Weitere Informationen“ → „Trotzdem ausführen“).
- **Deinstallieren:** Die Einrichtung trägt „Praxisherz-Agent“ unter Windows-Einstellungen → Apps ein. „Deinstallieren“ entfernt Aufgabe, Symbol, Autostart, Aufrufe aus T2med, Zertifikat und Ordner; die virtuellen Drucker nur nach Rückfrage (j/n). Den Eintrag des PCs auf dem Server löscht ein Admin unter Arbeitsplätze.
- Agent/Starter 2.3.8 mit Setup-Modus (`setup.go`, `setup_windows.go`).
- Mit Tests geprüft (Setup-Datei, Entpacken mit Pfadprüfung). **Nicht unter Windows geprüft.**

## 0.22.0-beta.35

- **Überall „Praxisherz“ statt „Suite“** in Oberfläche, Hinweisen und Anleitungen; die Seite während einer Aktualisierung („Einen Moment bitte“) sagt „Praxisherz wird gerade aktualisiert“. Auf einem Server erscheint das erst nach diesem Update (die Seite kommt sonst noch aus dem alten Stand).
- **Arbeitsplatz-Paket:** ZIP `praxisherz-starter-<system>.zip`, Programm `praxisherz-starter(.exe)`, Windows-Aufgabe „Praxisherz-Agent“, Autostart-Eintrag „Praxisherz“, Taskleisten-Knopf „Praxisherz öffnen“. Beim nächsten Ausführen des Pakets werden die alte Aufgabe „Kienzle-Agent“ und die alten Ordner entfernt.
- Agent 2.3.8: Ältere Agenten finden die neue Fassung unter ihrem früheren Namen `kienzle-starter-…` und aktualisieren sich selbst; die Aufgabe wird unter beiden Namen gefunden.
- Mit Tests geprüft. **Nicht unter Windows/macOS/Linux-Arbeitsplätzen, nicht auf der VM geprüft.**

## 0.22.0-beta.34

- **Ordner, die man sieht, heißen jetzt „Praxisherz“:**
  - „Akte öffnen“: GDT-Datei in `C:\Praxisherz\GDT\AUFRUFi.gdt` (in T2med beim GDT-Gerät „Telefonaufruf“ umstellen). Solange `C:\Kienzle\GDT` besteht, schreibt der Agent die Datei zusätzlich dorthin; nach dem Umstellen in T2med den Ordner `C:\Kienzle` löschen.
  - Windows: Programm in `C:\Program Files\Praxisherz`, Daten in `C:\ProgramData\Praxisherz`. Beim nächsten Ausführen des Pakets zieht der PC um und entfernt die alten Ordner „Kienzle“. Bis dahin läuft der Agent aus den alten Ordnern weiter.
  - macOS: `~/Applications/Praxisherz-Starter.app` und `~/Library/Application Support/Praxisherz-Starter` (alte „Kienzle-Starter“ werden entfernt); Linux: `~/.local/share/praxisherz-starter`.
  - NAS: Vorbelegung des Sicherungsordners `praxisherz-sicherung` (bestehende Ziele behalten ihren Ordner), Testdatei `praxisherz-verbindungstest-….txt`, Beispieladresse `…/praxisherz`.
  - Downloads: Zertifikat `praxisherz-ca.crt`, Einstellungs-Export `praxisherz-einstellungen-….kse` (ältere `kienzle-einstellungen-….kse` lassen sich weiter einspielen).
- Agent/Starter: wählt den Datenordner „Praxisherz“, sonst den früheren „Kienzle“ (PCs von vorher).
- Unverändert (intern): geplante Aufgabe „Kienzle-Agent“, Programmname `kienzle-starter.exe`, Ordner und Dienste auf dem Server.
- Mit Tests geprüft. **Nicht unter Windows/macOS, nicht auf der VM und nicht mit T2med geprüft.**

## 0.22.0-beta.33

- **Umzug des Repositorys nach `hau-si/praxisherz` vorbereitet.** Der Web-Updater (Verwaltung → Updates) und die Start-ISO fragen zuerst `hau-si/praxisherz` und, solange es das noch nicht gibt, den früheren Namen `hau-si/kienzlesuite-2.0`. Nach der Umbenennung auf GitHub funktionieren Updates also ohne weiteren Schritt; GitHub leitet zusätzlich den früheren Namen weiter.
- Anleitungen (Installation, VM-Test) nennen die neue Adresse.
- Mit Tests geprüft (Rückfall auf den früheren Namen). **Nicht auf der VM und nicht gegen das echte GitHub geprüft.**

## 0.22.0-beta.32

- **Neue Aufrufadressen aus T2med:** `praxisherz-kasse://`, `praxisherz-signatur://`, `praxisherz-telefonverzeichnis://` (Seite Einrichten → Arbeitsplätze zeigt sie). Die früheren Adressen `kienzle-…://` richtet die Basis an jedem Arbeitsplatz weiter mit ein; bestehende Einträge in T2med funktionieren also weiter und können nach und nach umgestellt werden.
- Agent/Starter 2.3.7 kennt beide Schreibweisen. Ältere Agenten bekommen nur die früheren Adressen, bis sie sich selbst aktualisiert haben (sie würden die neuen sonst ablehnen).
- `module.toml`: Startschemata heißen jetzt `praxisherz-<name>`; `kienzle-<name>` gilt weiter, beide zählen als dasselbe Schema.
- **Neuer Servername bei Neuinstallation:** Vorschlag `praxisherz` **ohne Endung** (Verwaltung → Server: neue Wahl „ohne Endung“, die anderen Endungen bleiben wählbar), Rechnername der Start-ISO `praxisherz`. Der Name muss im Router/DNS der Praxis bekannt sein (FRITZ!Box meist von selbst). Bestehende Server behalten ihren Namen; ein späterer Wechsel auf einen Namen ohne Endung braucht eine neue Zertifizierungsstelle (Häkchen auf der Seite Server).
- Reihenfolge beim Update: erst die Basis, dann die Module (eine ältere Basis lehnt Module mit `praxisherz-…`-Adressen ab).
- Mit Tests geprüft. **Nicht auf der VM, nicht unter Windows und nicht mit T2med geprüft.**

## 0.22.0-beta.31

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite; Wunsch von T2med nach einem unterscheidbaren Namen).
- Oben links steht jetzt das Herz-Symbol statt des Buchstabens. Agent und Starter heißen in Texten „Praxisherz-Agent“ bzw. „Praxisherz-Starter“.
- Interne Namen bleiben vorerst gleich, damit bestehende Installationen ohne Neueinrichtung weiterlaufen: Ordner und Dienste (`kienzle-…`, `/opt/kienzle`), die geplante Aufgabe „Kienzle-Agent“ unter Windows, die Programmordner am PC, die Aufrufadressen aus T2med (`kienzle-kasse://` usw.), Druckerkennungen und Zertifikatsfelder.
- Ersetzt 0.22.0-beta.30 (Zwischenstand mit anderem Namen, bitte nicht verwenden).
- Mit Tests geprüft. **Nicht auf der VM und nicht unter Windows geprüft.**

## 0.22.0-beta.29

- Verwaltung → Verbindungen → T2med: Hinweise auf den T2med-Demo-Schlüssel entfernt. Jede Praxis trägt ihren eigenen API-Schlüssel ein; ohne Schlüssel verbinden sich die Module nicht mit T2med.
- Mit Tests geprüft. **Nicht auf der VM geprüft.**

## 0.22.0-beta.28

- Modul-Schnittstelle: neuer Abschnitt **„Patientenübergabe zwischen Modulen“** (`docs/MODUL-SCHNITTSTELLE.md`). Ein Patient mit T2med-Zugang geht über den gemeinsamen Austauschordner an ein anderes Modul (Datei `uebergabe-<ziel>/<code>.json`, höchstens 5 Minuten, einmalig, im selben Tab). Nur Dokumentation.

## 0.22.0-beta.27

- **Fehler behoben: Das Statusfenster des Symbols in der Taskleiste konnte beim Klick auf einen Knopf komplett hängen bleiben** (Nutzer-Meldung: „bei Neustart des PC und dann Klick auf Tray-Icon öffnet sich das Statusfenster, dieses hängt sich aber bei Klick darauf ganz oft komplett auf“). Alle Knöpfe des Fensters (Suite öffnen, Drucker prüfen, Protokoll, Alte Drucker entfernen) schrieben Dateien oder starteten Programme (Browser, `notepad.exe`) bisher direkt im Fenster-Thread; läuft `CreateProcess` oder ein Dateizugriff dabei einmal langsam (z. B. weil der Virenscanner kurz nach dem Hochfahren jede neue Datei und jedes gestartete Programm prüft), blockiert das die ganze Nachrichtenschleife des Fensters – es reagiert dann auf nichts mehr, bis der Scan durch ist, und wirkt „komplett aufgehängt“. Diese Aktionen laufen jetzt in einem eigenen Hintergrund-Thread; das Fenster bleibt dabei immer reagierfähig (die Win32-Aufrufe selbst macht weiterhin nur der Fenster-Thread, der Hintergrund-Thread meldet nur sein Ergebnis zurück). Die Rückfrage „Alte Drucker entfernen?“ bleibt bewusst wartend (soll eine Antwort abwarten), nur das Schreiben danach ist jetzt asynchron.
- Programmversion 2.3.6. Geprüft mit Tests und Kreuz-Kompilierung für Windows. **Nicht auf einem echten Windows-PC geprüft** – die genaue Ursache des Hängens (vermutlich ein langsamer `CreateProcess`-/Dateizugriff kurz nach dem Hochfahren) ließ sich in dieser Sitzung nicht nachstellen.

## 0.22.0-beta.26

- **Fehler behoben: „Alte Drucker entfernen“ hängte den Agent trotz Frist weiter auf, Drucker blieben unentfernt** (Nutzer-Meldung: „bei Klick auf alte Drucker entfernen kommt jetzt die Nachfrage, bei Klick auf ja entfernen hängt sich der Agent wieder auf, Drucker sind nicht entfernt“). Die 90-Sekunden-Frist aus beta.23 schützte nur den Dienst-Prozess als Ganzes; `Remove-Printer` selbst konnte weiter unbegrenzt in Windows hängen bleiben, sodass innerhalb der Frist kein einziger Drucker entfernt wurde. Nach dem manuell bewährten Vorgehen (`install-windows.ps1`/„Gelöst“ in AGENTS.md: erst den Druckspooler neu starten, dann Drucker entfernen) startet `drucker-agent.ps1` beim Entfernen jetzt zuerst den Spooler-Dienst neu und entfernt danach jeden Drucker einzeln in einem eigenen Hintergrundauftrag mit eigener 20-Sekunden-Frist: Hängt ausgerechnet einer (z. B. noch ein Druckauftrag in seiner Warteschlange), werden die übrigen trotzdem entfernt, statt dass alles stehen bleibt. Die äußere Frist des Dienstes wurde dafür auf 180 Sekunden angehoben.
- Programmversion 2.3.5. Geprüft mit Tests und Kreuz-Kompilierung für Windows. **Nicht auf einem echten Windows-PC geprüft** – insbesondere nicht, ob der Spooler-Neustart und die Einzel-Frist je Drucker den konkreten Hänger beheben.

## 0.22.0-beta.25

- Gestaltungsregel der Module ergänzt (`docs/MODUL-GESTALTUNG.md`): Entfernen als Mülltonne, Klick auf Name oder T2med-Etikett öffnet die Akte, Umschalter für zwei Arbeitsflächen (Kasse: „T2m-Rechnung“ | „IGeL“), der Name hat Vorrang. Nur Dokumentation.

## 0.22.0-beta.24

- **Fehler behoben:** In der Patientenkarte ließen sich Knöpfe nicht ausblenden. In Signatur standen ohne Patient trotzdem „Zur Kasse“ und „Entfernen“. `core.css?v=39`.
- In der Vorschau geprüft. **Nicht auf der VM geprüft.**

## 0.22.0-beta.23

- **Fehler behoben: Der Agent konnte sich beim Entfernen alter Drucker für immer aufhängen** (Nutzer-Meldung: „bei Klick auf Alte Drucker entfernen hängt sich der Agent auf“). Das Druckerskript (Einrichten, Prüfen auf alte Drucker, Entfernen) rief PowerShell bisher ohne jede Frist auf; bleibt dort `Remove-Printer` oder der Windows-Druckspooler hängen (z. B. bei einem festsitzenden Druckauftrag auf dem zu entfernenden Drucker – ein bereits bekanntes Verhalten dieses Druckspoolers, siehe „Gelöst“ weiter unten in dieser Datei), blockierte das den ganzen Dienst-Prozess unbegrenzt: Er fragte die Suite nicht mehr ab, status.json blieb stehen, der Arbeitsplatz wirkte insgesamt hängen geblieben. Das Druckerskript bekommt jetzt eine Frist von 90 Sekunden; läuft sie ab, wird der PowerShell-Prozess beendet und der Agent macht normal weiter (Fehlermeldung „Zeitüberschreitung … Windows-Druckerverwaltung antwortet nicht; Druckspooler-Dienst neu starten“ auf der Seite „Arbeitsplätze“). Betrifft alle drei Aufrufarten (Einrichten, Prüfen, Entfernen).
- **Fehler behoben: Windows fragte bei jeder Anmeldung erneut, ob das Programm ausgeführt werden darf** (Nutzer-Meldung). Ursache: Das aus dem heruntergeladenen Paket kopierte `kienzle-starter.exe` behielt die Kennzeichnung „Datei stammt von einem anderen Computer“ (Zone.Identifier), die Windows beim Programmstart über die Taskleiste (`HKLM…\Run`, Symbol bei jeder Anmeldung) jedes Mal neu abfragt. `install-windows.ps1` entfernt die Kennzeichnung jetzt einmalig nach dem Einspielen (`Unblock-File`); dazu muss das Installationspaket einmal erneut ausgeführt werden (neues Paket von der Seite „Arbeitsplätze“ laden).
- Programmversion 2.3.4. Geprüft mit Kreuz-Kompilierung für Windows; beides lässt sich in dieser Sitzung nicht automatisiert testen (kein Windows vorhanden, wie der übrige Agent, und `install-windows.ps1` hat ohnehin keine Tests). **Nicht auf einem echten Windows-PC geprüft** – insbesondere nicht, ob 90 Sekunden im Einzelfall für das Druckerskript reichen.

## 0.22.0-beta.22

- **Neu: Gestaltungsregel für Module** (`docs/MODUL-GESTALTUNG.md`): Patient oben als Karte, Vorgänge links, der Patient bleibt im Tab erhalten (auch beim Wechsel zwischen Modulen), Wechsel zwischen Modulen im selben Tab, alle Seiten 1400 px breit, Liniensymbole statt Emojis.
- **Neu: Patientenkarte als Bauteil** in `core.css` (`.patient-karte`, `.pk-marke` mit Herz „T2med“ oder neutral, `.pk-text`, `.pk-knoepfe`, `.pk-knopf`, `.pk-weg`), zuerst genutzt von Kasse und Signatur. `core.css?v=38`.
- Nur Oberfläche, mit Tests und in der Vorschau geprüft. **Nicht auf der VM geprüft.** Vor Kasse und Signatur aktualisieren, sonst fehlt der Karte die Gestaltung.

## 0.22.0-beta.21

- **Neu: Symbol in der Taskleiste zeigt „wird aktualisiert“ (blau)**, solange der Hintergrunddienst eine neue Fassung lädt, austauscht und sich dafür beendet (Wunsch des Nutzers, nach dem Fehler in beta.20). Vorher blieb in dieser kurzen Zeit nur die Wahl zwischen „verbunden“ (veraltet) und dem alarmierenden „Agent läuft nicht“ (rot); jetzt schreibt der Dienst vor dem Laden `wird_aktualisiert: true` in status.json, das Symbol zeigt dafür bis zu 6 Minuten lang einen blauen Punkt mit dem Hinweis „lädt die neue Fassung und startet gleich neu, bitte kurz warten“ statt rot zu werden. Scheitert die Aktualisierung (z. B. falsche Prüfsumme), wird der Hinweis sofort wieder zurückgenommen. Nach Ablauf der 6 Minuten gilt wie gewohnt „Agent läuft nicht“.
- Programmversion 2.3.3. Geprüft mit Tests (Go, neue Tests für die blaue Anzeige und das Zurücksetzen bei einer gescheiterten Aktualisierung) und Kreuz-Kompilierung für Windows. **Nicht auf einem echten Windows-PC geprüft** (wie der übrige Agent).

## 0.22.0-beta.20

- **Fehler behoben: Symbol in der Taskleiste blieb nach einer Selbstaktualisierung des Agents hängen** (roter Punkt, lässt sich nicht mehr anklicken), obwohl der Agent selbst (Dienst) nach der Aktualisierung einwandfrei lief (Arbeitsplatz „verbunden“, Drucker eingerichtet). Ursache: Nur der Hintergrunddienst startet sich nach einer Aktualisierung selbst neu (beta.18); das Symbol in der Taskleiste ist ein zweiter, unabhängiger Prozess, der nur beim Anmelden startet und sonst unbegrenzt mit dem alten Programmstand weiterlief. Das Symbol erkennt jetzt an `status.json` (andere Programmversion als die eigene), dass der Dienst sich inzwischen aktualisiert hat, und startet sich selbst mit der neuen Fassung neu – ohne Zutun des Benutzers, in der Regel binnen weniger Sekunden nach der Aktualisierung des Dienstes.
- Wer gerade ein hängendes, rotes und nicht anklickbares Symbol hat: einmal abmelden und wieder anmelden (oder den PC neu starten) behebt es sofort; ab dieser Fassung tritt es nicht mehr auf.
- Programmversion 2.3.2. Geprüft mit Tests (Go, neuer Test `TestAgentAktualisiert`) und Kreuz-Kompilierung für Windows. **Nicht auf einem echten Windows-PC geprüft** (wie der übrige Agent).

## 0.22.0-beta.19

- **Fehler behoben: Agent richtete keine Drucker ein** („0 von 1 eingerichtet“ bei vier Druckern, „keine MSFT_Printer-Objekte … Name gleich …“). Windows PowerShell 5.1 reichte die Druckerliste als ein einziges Objekt weiter; dadurch standen alle vier Namen in einem Eintrag. Das Skript liest die Liste jetzt über eine Variable. Derselbe Fehler steckte im Entfernen alter Drucker.
- **Servername am PC unbekannt:** Der Agent übergibt jetzt die IP-Adresse, unter der er den Server erreicht. Kennt der PC den Namen nicht, richtet das Skript die Drucker mit dieser IP-Adresse ein, wie das bewährte Handskript. Vorhandene Drucker mit dieser Adresse gelten als eingerichtet.
- **Umlaute in der Rückmeldung** („unverÃ¤ndert“): Das Skript wird mit UTF-8-Kennung (BOM) geschrieben.
- Programmversion 2.3.1. Geprüft mit Tests (Go). **Nicht auf einem echten Windows-PC geprüft.**

## 0.22.0-beta.18

- **Fehler behoben: Agent blieb nach seiner Aktualisierung stehen** (Arbeitsplatz „zuletzt …“, alte Version). Die geplante Aufgabe startet ein Programm, das mit Fehlercode endet, nicht neu. Der Agent startet sich nach der Aktualisierung jetzt selbst neu. Zusätzlich startet die Aufgabe alle 5 Minuten; das trägt der Agent bei bestehenden Einrichtungen selbst nach. Ein benannter Mutex sorgt dafür, dass je PC nur ein Agent läuft.
- **Fehler behoben: Drucker galten als „unverändert mit alter Adresse“,** obwohl sie funktionierten. Ein Drucker, der mit der IP-Adresse des Servers auf dieselbe Warteschlange zeigt (z. B. früher von Hand eingerichtet), gilt jetzt als eingerichtet und wird nicht umgestellt.
- Die Prüfung von Port 631 versucht alle Adressen des Servers, IPv4 zuerst. Vorher meldete sie eine IPv6-Adresse wie `fe80::…` als nicht erreichbar.
- Beim Umstellen eines Anschlusses werden Name und Adresse ausdrücklich als Text übergeben. Vorher meldete Windows „Argumenttransformation für den Parameter PortName“.
- Programmversion 2.3.0. Geprüft mit Tests (Go, Ausdruck der Druckererkennung). **Nicht auf einem echten Windows-PC geprüft.** Ein Agent, der schon stehen geblieben ist, läuft erst nach einem Neustart des PCs oder einem erneuten Ausführen des Pakets wieder an.

## 0.22.0-beta.17

- **Neu: Alte Kienzle-Drucker entfernen, nach Rückfrage.** Der Kienzle-Agent sucht höchstens alle 10 Minuten (und nach „Drucker prüfen“) nach Druckern, die auf die Suite zeigen (Servername oder dessen IP-Adresse), deren Warteschlange es dort aber nicht mehr gibt, z. B. „Terminzettel“ oder „SumUp-Rechnung“ von früher. Das Symbol in der Taskleiste zeigt sie gelb unter „Alte Drucker“ und bietet „Alte Drucker entfernen …“ an. Gelöscht wird erst nach „Ja“ in der Rückfrage (Vorgabe ist „Nein“), und nur Drucker, die der Agent unmittelbar davor erneut als alt erkennt. Der freie Anschluss wird mit entfernt.
- Beim Einrichten löscht der Agent weiterhin nie einen Drucker. Die aktuellen Drucker der Suite und fremde Drucker bleiben unberührt.
- Umlaute in Druckernamen und Windows-Meldungen kommen jetzt unverfälscht an (Ausgabe des Skripts in UTF-8).
- Programmversion 2.2.0. Geprüft mit Tests (Go). **Nicht auf einem echten Windows-PC geprüft.**

## 0.22.0-beta.16

- **Neu: Symbol des Kienzle-Agents in der Taskleiste** (Entwurf B). Ein Klick öffnet über der Uhr ein kleines Statusfenster mit einer Ampel je Bereich: Verbindung zur Suite, Drucker (mit fehlenden Druckern und der Windows-Meldung), Aufrufe aus T2med, Zertifikat und „Akte öffnen“. Der Punkt am Symbol zeigt den schlechtesten Zustand (grün, gelb, rot; rot auch, wenn der Agent seit 3 Minuten nichts gemeldet hat). Unten gibt es drei Knöpfe: „Suite öffnen“, „Drucker prüfen“ (der Agent richtet fehlende Drucker sofort neu ein, statt 10 Minuten zu warten) und „Protokoll“ (öffnet `starter.log`).
- Der Agent schreibt dafür `C:\ProgramData\Kienzle\status.json` (ohne Schlüssel und ohne Patientendaten). Das Symbol läuft als angemeldeter Benutzer und liest nur diese Datei. „Drucker prüfen“ legt eine leere Datei im Ordner `anstoss` ab; nur dort dürfen Benutzer schreiben.
- Das Symbol startet bei jeder Anmeldung (`HKLM\…\Run`, `kienzle-starter --tray`, nur einmal je Sitzung). Den Eintrag setzt der Agent selbst, also auch auf PCs, die schon eingerichtet sind, sobald er sich nach dem Basis-Update aktualisiert hat. Sichtbar wird es dort nach der nächsten Anmeldung. Das Paket startet es sofort.
- Programmversion 2.1.0. Geprüft mit Tests (Go, Übersetzung für Windows). **Nicht auf einem echten Windows-PC geprüft**, auch nicht das Aussehen des Fensters.

## 0.22.0-beta.15

- **Fehler behoben: Kienzle-Agent richtete keine Drucker ein** („Drucker fehlen: vBriefversand, vFax1, vKasse, vTermine“). Anders als das bewährte `install-drucker.ps1` startete der Agent nach dem Einschalten des Windows-Internetdruckens die Druckwarteschlange nicht neu; ohne Neustart kennt Windows die `http://…`-Anschlüsse oft nicht. Der Agent geht jetzt genauso vor wie das Skript: Internetdrucken einschalten, **Spooler neu starten**, Treiber laden, je Drucker bis zu 4 Versuche mit Pausen (nur wenn etwas fehlt).
- **Ein vorhandener Drucker wird nie gelöscht:** Hat er eine andere Adresse (z. B. früher von Hand mit der IP eingerichtet), wird nur sein Anschluss umgestellt; klappt das nicht, bleibt er unverändert.
- Die Rückmeldung auf der Seite „Arbeitsplätze“ nennt jetzt die **Windows-Fehlermeldung** und prüft vorher, ob der Servername am PC bekannt und Port 631 erreichbar ist.
- Nach einem Fehlschlag versucht der Agent die Drucker höchstens alle 10 Minuten erneut (vorher bei jeder Abfrage alle 2 Sekunden). Programmversion 2.0.1; der Agent aktualisiert sich nach dem Update der Basis selbst.
- Geprüft mit Tests (Go). **Nicht auf einem echten Windows-PC geprüft.**

## 0.22.0-beta.14

- **Fehler behoben: Faxversand scheiterte mit „ghostscript pdf->tiff failed … Permission denied“.** Die AppArmor-Ergänzungen für `gs` und `qpdf` (Ubuntu 26.04) galten nur für den Datenordner eines Moduls, nicht für seine Austauschordner (`[[exchange]]`, z. B. `/var/spool/kienzle/austausch/fax_telefon`), in denen die Telefonanlage die Faxaufträge umwandelt. Jetzt werden sie mit eingetragen.
- Geprüft mit Tests (`tests/core/test_apparmor.py`). **Nicht geprüft:** echter Faxversand auf der VM.
## 0.22.0-beta.13

- **Neu: Dateifreigaben der Module (`[[fileshare]]`).** Ein Modul kann einen Ordner seines Datenverzeichnisses als Windows-Freigabe zum Ablegen anbieten. Unter Verwaltung → Drucker → „Ordner zum Ablegen“ schaltet ein Admin sie ein (Vorgabe: aus). Zugriff **mit Anmeldung**: Der Admin vergibt beim Einschalten ein Kennwort (Samba-Benutzer `ks-<modul>`, wird beim Ausschalten gelöscht), damit auch Windows 11 24H2 zugreifen kann. Nur aus den Netzen, für die die Firewall „Drucken über Windows-Freigabe (445)“ freigegeben ist; keine Symlinks, keine versteckten Dateien, Dateien gehören dem Modulbenutzer (0600). Erster Nutzer: Fax „Fax-Ausgang“ (Fax 0.1.0-beta.12). Nicht am echten Arbeitsplatz geprüft.

## 0.22.0-beta.12

- **Fehler behoben, Lauschordner:** Dateien mit Umlauten oder ß im Namen (z. B. „Datenschutzerklärung_2.pdf“) wurden vom Ablage-Dienst übersehen, weil er nur ASCII-Namen zuließ; sie blieben für immer auf dem NAS liegen. Jetzt sind Buchstaben aller Sprachen, Ziffern, Leerzeichen, Klammern, Punkt, Komma, Plus und Minus erlaubt (beim Holen auf NFC-Schreibweise gebracht, weil manche NAS Umlaute getrennt melden). Pfad-, Steuer- und Sonderzeichen wie `;` bleiben verboten. Gilt nur für den Lauschordner, Aufträge der Module bleiben streng. Test ergänzt.

## 0.22.0-beta.11

- **Lauschordner fast sofort:** Neuer Dienst `kienzle-ablage-lauschen` (Timer alle 15 Sekunden) prüft nur die Lauschordner auf dem NAS (`kienzle-ablage lauschen`); bisher geschah das nur alle 5 Minuten. Ohne Lauschordner-Anfrage endet er sofort, er überlappt sich nicht mit dem normalen Auftragsdurchlauf (Sperrdatei) und fasst Aufträge nicht an. Fehler stehen weiter in `status.json` (kein Fehlercode im Takt). Der Installer richtet den Timer ein. Test ergänzt.

## 0.22.0-beta.10

- **Kienzle-Agent (Windows):** Das Paket der Seite „Arbeitsplätze“ richtet jetzt ein Programm für alles ein: Starter für T2med **und** Dienst mit Systemrechten (geplante Aufgabe „Kienzle-Agent“ beim Start des PCs, startet nach Ende oder Aktualisierung neu). Programm in `C:\Program Files\Kienzle`, Einstellungen in `C:\ProgramData\Kienzle` (Benutzer dürfen nur lesen; der eigene Zugang `agent.json` nur System und Administratoren).
- Der Agent meldet sich einmal mit dem Starter-Schlüssel an und bekommt einen **eigenen Zugang je PC** (in der Suite nur als SHA-256). Danach fragt er etwa alle 2 Sekunden `/agent/abholen` und hält den PC selbst aktuell: **Starterprogramm** (lädt neue Fassungen aus der Suite, prüft die Prüfsumme, tauscht sich aus), **Aufrufe aus T2med** (für alle Benutzer, HKLM), `client.json` samt Starter-Schlüssel, **Zertifizierungsstelle** (vertrauenswürdig für den ganzen PC) und **virtuelle Drucker** (wie `install-drucker.ps1`, ohne Rückfragen). Ein Paket ist danach nur noch zur Reparatur nötig.
- **„Akte öffnen“ in T2med** als Dienst der Basis für alle Module: Die Modulseite schickt `POST /arbeitsplatz/akte {modul, csrf, patientennummer}` (CSRF-Marke des Moduls); die Basis baut den GDT-Satz 6301 (wie kienzlefon-t2med) und gibt ihn an den Agent des PCs, der ihn als `C:\Kienzle\GDT\AUFRUFi.gdt` ablegt. Aufrufe verfallen nach 60 Sekunden. Die Patientennummer kommt nicht ins Protokoll.
- **Welcher PC?** Der Agent, der gerade von derselben Adresse wie der Browser fragt; ist das nicht eindeutig (Terminalserver), einmal unter Mein Konto → „Mein Arbeitsplatz“ wählen (Cookie). Module sehen den Arbeitsplatz als `KIENZLE_ARBEITSPLATZ` (`$k->arbeitsplatz()`).
- Seite „Arbeitsplätze“: Liste der eingerichteten PCs (verbunden/zuletzt, Adresse, Version, Rückmeldung zu Druckern und Aktualisierung), umbenennen, entfernen (der Agent verliert den Zugang).
- Der Starter prüft das Serverzertifikat jetzt auch über die **Zertifizierungsstelle der Suite** (`ca.crt` im Paket), nicht nur über den Fingerabdruck des einzelnen Zertifikats: Nach neuem Servernamen oder Zertifikat bleibt die Verbindung bestehen.
- Datenbank Version 5 (Tabellen `arbeitsplaetze`, `arbeitsplatz_auftraege`).
- Sicherheit: Der Agent führt nur feste Aufgaben aus (Datei mit fester Endung in den festen GDT-Ordner, Drucker mit geprüften Namen und Adressen auf dem Server, Programm nur mit passender Prüfsumme); keine Befehle aus der Suite. Fehlversuche an `/agent/…` werden gebremst.
- Geprüft mit Tests (PHP: Anmelden, Abholen, Sollzustand, GDT, Zuordnung, Seiten; Go: Anmelden, Angleichen, GDT, Selbstaktualisierung, Zertifizierungsstelle; Windows-Teile nur übersetzt und mit `go vet` geprüft). **Nicht geprüft:** auf einem echten Windows-PC (geplante Aufgabe, Registrierung, Zertifikat, Drucker, Austausch des laufenden Programms), mit T2med und auf der VM. macOS und Linux bekommen vorerst nur den Starter ohne Dienst.

## 0.22.0-beta.9

- **Fehler behoben, Lauschordner auf dem NAS:** Der Ablage-Dienst legte die geholten Dateien mit Rechten 0660 (Gruppe ks-ablage) ab; das Modul ist Besitzer des Ordners, aber nicht in dieser Gruppe, und konnte sie nicht lesen („Permission denied“). Jetzt 0664 (der Ordner mit 2770 schließt andere Benutzer weiterhin aus); schon liegende Dateien werden beim nächsten Lauf (alle 5 Minuten) lesbar gemacht. Test ergänzt.

## 0.22.0-beta.8

- **Nachrichten-Ausgang für Module:** Module, die die Verbindung `nachrichten` anmelden, können SMS und E-Mail über die Zugänge der Basis verschicken, **ohne die Zugangsdaten zu kennen** (bisher bekam ein Modul für E-Mail das SMTP-Passwort; SMS gab es für Module gar nicht). Das Modul legt einen Auftrag in `/var/spool/kienzle/nachrichten/<modul>/` ab (PHP: `$k->smsSenden()`, `$k->mailSenden()`, Stand mit `$k->nachricht()`), der neue Dienst `kienzle-nachrichten` (eigener Benutzer `ks-nachrichten`, alle 20 Sekunden) verschickt ihn und meldet das Ergebnis zurück. Fehlschläge werden 30 Minuten lang wiederholt; je Modul höchstens 60 SMS und 120 E-Mails pro Stunde; ins Protokoll kommen nie Empfänger oder Inhalte. Die Zugänge liest nur `ks-nachrichten` (`/etc/kienzle/verbindungen/nachrichten.json`, 0640).
- Verwaltung → Verbindungen → „Wer nutzt was“ zeigt die Verbindungen mit Namen statt Kennung.
- Geprüft mit Tests (Verteilung, Dienst mit Ersatz-Versand, Wiederholung, Grenze, PHP-Hilfe). **Nicht geprüft:** echter Versand über seven.io und SMTP/Gmail aus dem Dienst, Anlegen des Benutzers und des Zeitgebers durch `install.sh` auf Ubuntu 26.04.

## 0.22.0-beta.7

- **Windows-Druckerskript** (`install-drucker.ps1` im Starter-Paket und Anleitung unter „Arbeitsplätze“): Bei „Drucker … nicht angelegt“ nennt die Meldung jetzt getrennt den Fehler beim Anlegen des Anschlusses und beim Anlegen des Druckers (vorher verdeckte der zweite den ersten) und prüft, ob die Druckeradresse vom Arbeitsplatz aus antwortet. Häufigste Ursache: Der Drucker fehlt auf dem Server (Verwaltung → Drucker → „Virtuelle Drucker der Module abgleichen“) oder Port 631 ist blockiert.
- **Umlaute in der PowerShell-Ausgabe** („unverändert“ statt „unverÃ¤ndert“): Die Skripte werden mit UTF-8-Kennung (BOM) ausgeliefert.
- Nicht auf Windows geprüft.

## 0.22.0-beta.6

- **Fehler behoben: Modul-Update scheiterte mit „Vorgang fehlgeschlagen (Error)“**, wenn das Modul im Datenordner Sockets oder Pipes hat. Betroffen war das Telefonmodul (laufendes Asterisk legt `asterisk.ctl` an): Der Schnappschuss vor dem Update brach beim Kopieren ab. Sockets, Pipes und Gerätedateien werden jetzt übersprungen (sie gehören nicht in einen Schnappschuss). Das Protokoll (`/var/lib/kienzle/module/module.log`) nennt bei unbekannten Fehlern jetzt die Ursache. Mit Test nachgestellt (Socket und Pipe im Datenordner). Nach dem Update der Basis das Telefonmodul erneut aktualisieren; es wurde beim Abbruch nichts verändert.

## 0.22.0-beta.5

- **Klicksperre bei Update-Abfragen von 30 auf 10 Sekunden** („Jetzt nach Updates suchen“, Basis und Module). Bei vielen Klicks hintereinander gilt weiter der Schutz vor dem GitHub-Limit (60 Abfragen pro Stunde und IP-Adresse ohne Anmeldung).

## 0.22.0-beta.4

- **Veränderbare Druckerliste für Module** (`[printer_list]` in `module.toml`, siehe `docs/MODULE-TOML.md`): Ein Modul pflegt die Namen virtueller Drucker selbst (Datei im Datenordner), die Basis legt sie beim Abgleichen an (Verwaltung → Drucker → „Virtuelle Drucker der Module abgleichen“, auch bei Installieren und Aktualisieren). Namen müssen mit einem festen Vorsatz beginnen (schützt Namen anderer Module); fehlt die Datei oder ist sie kaputt, gilt die Vorgabe. Der Druckername kommt als `KIENZLE_DRUCKER` im Umfeld des Druckprogramms an. Die Einheiten der IPP-Drucker bekommen diese Zeile, deshalb startet der erste Abgleich nach dem Update alle virtuellen Drucker einmal neu.
- **Lauschordner auf dem NAS** (Verbindung „ablage“): `$k->lauschen($ziel, $ordner, $endungen)` meldet einen Ordner auf dem NAS an; `ks-ablage` holt neue Dateien (höchstens 20 je Durchlauf) nach `$k->lauschenEingang()`, prüft sie durch zweites Lesen und löscht sie erst danach auf dem NAS. Gleichnamige Dateien werden nicht überschrieben. Geprüft mit dem nachgebauten NAS (SMB und SFTP); nicht an einem echten NAS.

## 0.22.0-beta.3

- **Abhängigkeiten zwischen Modulen** (`[module] requires` in `module.toml`, ab `core_api = "2"`): Ein Modul lässt sich erst installieren, wenn die genannten Module da sind; unter Verwaltung → Module steht dann „Braucht zuerst: …“ und „Installieren“ ist ausgegraut. Ein Modul, das noch gebraucht wird, lässt sich nicht entfernen („Wird noch gebraucht von: …“). Erster Fall: Fax braucht Telefon.
- **Symbole** für die Module Fax (Faxgerät mit Hörer) und Telefon (Hörer) in der Seitenleiste und unter Module.
- Nicht auf der VM geprüft.

## 0.22.0-beta.2

- **Passwortregeln einstellbar** (Verwaltung → Sicherheit → „Passwörter“): Mindestlänge (6–64), Zahl der Zeichenarten (1–4), Mindeststärke (0–4), Sperre häufiger Muster und Sperre des Anmeldenamens im Passwort. Standard wie bisher (10 Zeichen, Muster- und Namensprüfung); die Regeln gelten für neue und geänderte Passwörter, bestehende bleiben gültig.
- **Warnung bei zu lockeren Regeln** (rot: Länge unter 8 oder Mustersperre aus; gelb: Länge unter 10, Namensprüfung aus oder weder Stärke noch Zeichenarten bei unter 12 Zeichen). Der Abschnitt öffnet sich dann von selbst und trägt das Schild „Warnung“.
- **Stärkebalken** beim Festlegen und Ändern eines Passworts (Einrichtungslink, erster Admin, Konto → Passwort ändern): zeigt Stärke von „sehr schwach“ bis „sehr gut“ und was noch fehlt. Die Rechnung steht in `Passwords::score` und `passwort.js` (gleiche Ergebnisse). Nicht auf der VM geprüft.

## 0.22.0-beta.1

- **Schnittstelle für Module, Version 2 (`core_api = "2"`)**, für die neuen Module Fax und Telefon (`docs/PLAN-FAX-TELEFON.md`). Version 1 bleibt gültig; die bisherigen Module ändern sich nicht.
  - `[[exchange]]`: gemeinsamer Austauschordner zweier Module. Melden beide einander an, legt die Basis `/var/spool/kienzle/austausch/<a>_<b>` an (root, 0770, ACL nur für die beiden Modulbenutzer), trägt ihn in die Weboberfläche beider Module ein (`open_basedir`, `ReadWritePaths`) und startet deren Dienste neu. Kein anderes Modul kommt hinein.
  - `[system] disables`: Dienste aus Ubuntu-Paketen, die ein Modul selbst betreibt, werden gestoppt und maskiert (zugelassen nur `asterisk.service`); beim Entfernen wird die Maskierung aufgehoben.
- Der Installer installiert zusätzlich `acl` (für die Rechte des Austauschordners).
- Beschreibung in `docs/MODULE-TOML.md`. Geprüft mit Tests; **nicht auf der VM geprüft** (ACL und Maskierung brauchen root und systemd).

## 0.21.4-beta.67

- **Starter unter Windows ohne schwarzes Fenster:** Das Starterprogramm wird für Windows ohne Konsole gebaut (`-H=windowsgui`), beim Aufruf aus T2med öffnet sich nur noch der Browser. Fehler stehen weiter in `starter.log` neben dem Programm. Das Paket auf den Arbeitsplätzen einmal neu ausführen (aktualisiert nur das Programm). Nicht unter Windows geprüft.

## 0.21.4-beta.66

- **Paket-Download „Serverzertifikat der Suite nicht lesbar“ behoben:** Die PHP-Einstellung `open_basedir` erlaubte nur `ca.crt`, nicht `server.crt`; der Starter braucht das Serverzertifikat für Fingerabdruck und Paket. Jetzt ist `server.crt` lesend freigegeben (`installer/vorlagen/php-fpm-core.conf`). **Nach dem Update einmal `sudo bash installer/install.sh`**, das schreibt die PHP-Einstellung neu. Nicht auf dem Server geprüft.

## 0.21.4-beta.65

- **Seite „Arbeitsplätze“ neu geordnet:** Oben steht das **Paket** (Starter, Zertifikat, Drucker in einem Durchgang), danach der **Name der Suite** (immer nötig). Zertifikat und virtuelle Drucker stehen darunter nur noch zum Aufklappen als Einrichtung **von Hand**, falls das Paket nicht klappt (Anker `#zertifikat`, `#drucker`, `#name`, `#paket` bleiben). Nicht auf der VM geprüft.

## 0.21.4-beta.64

- **Starter gehört zu „Arbeitsplätze“:** Die eigene Seite „Starter“ im Menü entfällt. Auf der Seite „Arbeitsplätze“ steht unten der Abschnitt „Paket für einen Arbeitsplatz“ (Startkontexte, Download je System, Schlüssel erneuern, nur für angemeldete Admins). Die alte Adresse leitet dorthin weiter.
- **Ein Paket richtet den ganzen Arbeitsplatz ein:** Starterprogramm, Zertifikat, Aufruf aus T2med und die virtuellen Drucker der Module (vKasse, vTermine, vBriefversand) in einem Durchgang. Windows fragt für die Drucker einmal nach Administratorrechten (`install-drucker.ps1`), macOS und Linux nutzen `lpadmin` über sudo. Die Texte zur Druckereinrichtung bleiben als Rückfall auf der Seite.
- **Erneutes Ausführen aktualisiert nur Änderungen:** Jede Zeile meldet „neu“, „aktualisiert“ oder „unverändert“ (Starterprogramm, Einstellungen, Zertifikat, Aufruf je Kontext, Drucker). Nicht auf der VM geprüft.
- Das Erklärvideo liegt nicht mehr im Repository (zu groß, README-Link entfernt).
- Die Umbenennung „sumup“ → „kasse“ ist abgeschlossen; der einmalige Umzug (`replaces`, Daten und Rechte, Datenbank-Schritt) ist wieder aus dem Code entfernt. Die Datenbank-Versionsnummer bleibt bei 4.
- Prüfung von `module.toml`: der alte Schlüssel `web.starter` wird wieder angenommen (und ignoriert), damit ein installiertes altes Kasse-Modul die Basis-Aktualisierung nicht mehr blockiert.

## 0.21.4-beta.63

- **Starter nur noch an einer Stelle:** Die Hilfeseite „Arbeitsplätze“ und der Einrichtungs-Überblick verweisen auf die Seite „Starter“ (Verwaltung → Starter) statt auf das Paket der Kasse.
- **Starter-Schlüssel erneuern mit Rückfrage:** Der Knopf steckt in einem eingeklappten Bereich „nur im Fehlerfall“, verlangt ein Häkchen und wird sonst vom Server abgelehnt.
- **T2med-Aufruf der Kasse heißt jetzt `kienzle-kasse://`** (statt `kienzle-sumup://`). Die Adresse im T2med-Drittanbieter-Zugriff ändern und das Starter-Paket auf den Arbeitsplätzen neu ausführen. Nicht auf der VM geprüft.

## 0.21.4-beta.62

- **Erklärvideo im Repository:** `docs/video/Kienzle-Suite-Ueberblick.mp4` (2:38 Minuten, ohne Ton, erfundene Daten), in der README verlinkt. Keine Änderung am Programm.

## 0.21.4-beta.61

- **Neue Bildschirmfotos und Erklärvideo-Werkzeug:** Alle Bilder in `docs/screenshots` neu mit erfundenen Daten, dazu Starter, Kasse (Vorgänge, Ablage, IGeL, GOÄ-Rechner), Terminzettel, Signatur und ein Schaubild „Weg der Rechnung“. Neue Skripte: `scripts/bildschirmfotos-seiten.py`, `scripts/modul-vorschau/`, `scripts/video-bauen.py`. README und `AGENTS.md` angepasst. Keine Änderung am Programm.

## 0.21.4-beta.60

- **Virtuelle Drucker dürfen Aufträge an die Ablage abgeben:** Die Einheit eines Druckers (z. B. „vKasse“) lief mit `ProtectSystem=strict` und durfte nur in den Datenordner des Moduls schreiben. Der Auftragsordner der Ablage (`/var/spool/kienzle/ablage/<modul>`) war schreibgeschützt. Die Rechnung kam an, die PDF wurde aber nie zum Netzwerkspeicher übergeben. Jetzt steht der Ordner in `ReadWritePaths` (mit `-`, falls er fehlt). Die Drucker-Einheit wird beim nächsten Abgleich (Verwaltung → Drucker oder automatisch) neu geschrieben und der Drucker neu gestartet. Nicht auf der VM geprüft.

## 0.21.4-beta.59

- **Klicksperre bei Update-Abfragen:** „Jetzt nach Updates suchen“ (Basis und Module) geht höchstens alle 30 Sekunden (ab 0.22.0-beta.5: 10 Sekunden). Davor erscheint „Bitte kurz warten …“ mit der Restzeit. Grund: GitHub erlaubt ohne Anmeldung nur 60 Abfragen pro Stunde und IP-Adresse (Fehler „HTTP 403 rate limit exceeded“). Nicht auf der VM geprüft.

## 0.21.4-beta.58

- **Rückmeldung nach Knopfdruck überall:** Viele Aktionen leiteten nach dem Absenden ohne Meldung weiter, besonders **Updates** („Jetzt nach Updates suchen“, „Jetzt installieren“, Kanal speichern, Zurück auf frühere Version), aber auch Server, Dienste, Gruppen, Firewall, Module, Verbindungen, Drucker, Einrichtung und Sicherung. Jetzt merkt sich der Server einen kurzen Text zur Sitzung und zeigt ihn einmalig auf der nächsten Seite; `core.js` (v7) setzt ihn direkt hinter den angeklickten Knopf. Das gilt auch für die Meldungen der Signatur-Seiten. Nicht im Browser geprüft.

## 0.21.4-beta.57

- **Logo im Browser-Tab:** Kleines Herz mit Puls-Linie (eigene Zeichnung, `assets/favicon.svg`) als Tab-Symbol aller Seiten der Basis und der Module im Rahmen der Suite. Falls der Tab noch kein Herz zeigt: Strg+F5. Nicht im Browser geprüft.

## 0.21.4-beta.56

- **Zentraler Arbeitsplatz-Starter:** Neue Seite **Einrichten → Starter** (`/verwaltung/arbeitsplaetze`). Ein Starterprogramm je PC (Windows, macOS, Linux) und ein Starter-Schlüssel für alle Module. Die Seite listet die Startkontexte der installierten Module (`[[starters]]` in `module.toml`, z. B. `kienzle-sumup://…`) mit der Adresse für T2med und bietet das Paket mit Starterprogramm, Zertifikat, Schlüssel und Einrichtungsskript an. Neue Module erscheinen von selbst; danach das Paket am PC einmal erneut einrichten. Der Schlüssel liegt verschlüsselt in der Datenbank und lässt sich erneuern.
- nginx: je Modul mit Startkontexten `POST /starter/<modul>`, vorher prüft die Basis den Schlüssel (`/_starter-pruefen`, mit Bremse nach Fehlversuchen). Das Modul bekommt nur geprüfte Aufrufe. Der alte Weg `/api.php` der Kasse bleibt unverändert.
- `core.js` (v6) leitet `#launch=…&m=<modul>` nach der Anmeldung an das richtige Modul weiter.
- Das Starterprogramm (Go, `core/client/starter`) wird von `scripts/starter-bauen` gebaut und liegt im Basis-Archiv (`client-dist`); CI baut es vor dem Release.
- Nicht auf der VM, nicht mit T2med und nicht im Browser geprüft; Go-Tests und Cross-Kompilierung sind grün.

## 0.21.4-beta.55

- **Festplatten-Balken wird wieder angezeigt:** Die Sicherheitsrichtlinie der Seite erlaubt keine `style`-Angaben im HTML, deshalb blieb der Belegungsbalken leer. Die Breite wird jetzt per Skript gesetzt (`core.js?v=5`).
- Falls die Start-Kacheln (Server, Betrieb, Dienste, je drei pro Zeile) nach dem Update noch alt aussehen: einmal Strg+F5, damit `core.css?v=36` neu geladen wird. Nicht im Browser auf der VM geprüft.

## 0.21.4-beta.54

- **Meldungen bleiben bei der Aktion:** Die Rückmeldung nach einem Klick („Gespeichert.“, Fehlertext) erscheint nicht mehr ganz oben auf der Seite, sondern direkt hinter dem Block mit dem angeklickten Knopf und wird ins Bild gerollt (`core.js?v=4`, `core.css?v=36`). Fehlt der Block oder wechselt die Seite, bleibt sie oben.
- **Modulverwaltung:** Bei Installation und Aktualisierung eines Moduls zeigt ein Hinweisfeld mit **drehendem Kreis** „… läuft“, bleibt beim Scrollen sichtbar, und die Seite lädt sich selbst neu. Die Dienste des Moduls werden bei der Aktualisierung neu gestartet; die Meldung am Ende sagt jetzt „aktualisiert, Dienste neu gestartet“.
- Nicht im Browser auf der VM geprüft.

## 0.21.4-beta.53

- **Alte Erfolgsmeldungen** („Gespeichert. Die Suite ist jetzt erreichbar unter …“, „Virtuelle Drucker abgeglichen“, „Letterxpress gespeichert“, „Empfänger gespeichert“, Modul-Meldungen) erscheinen nur noch **10 Minuten** nach der Aktion, nicht mehr bei jedem späteren Aufruf der Seite.
- Startseite, **Server-Zustand**: Kacheln in **drei Spalten**, gegliedert in **Server** (Prozessor, Arbeitsspeicher, Festplatte, Temperatur), **Betrieb** (Läuft seit, Letzte Sicherung) und **Dienste** (Guthaben Letterxpress, seven.io).
- Mein Konto: Der Pfeil bei „Passwort ändern“ sitzt wie bei den anderen Zeilen rechts; „Authenticator-App“ hat ein eigenes Symbol (Schild mit Haken).
- Benutzer und Gruppen: Avatar und Anmeldename in einer Zeile, Name ohne Umbruch, „Zugang“ darf umbrechen.
- Nicht im Browser auf der VM geprüft (`core.css?v=35`).

## 0.21.4-beta.52

- Seitenleiste: Der Anmeldename steht jetzt unter **Mein Konto** (oben), unten entfällt „Abmelden (Name)“. **Abmelden** gibt es als Knopf auf der Seite „Mein Konto“ (neben dem Profil). Nicht im Browser geprüft.
- Mein Konto: Der Anzeigename steht als Text mit kleinem **Stift**; erst ein Klick darauf zeigt das Feld zum Ändern (mit „Speichern“).

## 0.21.4-beta.51

- Seitenleiste: Die Reihenfolge der Anwendungen ändert man jetzt **per Ziehen** (Ziehen und Ablegen) statt mit Pfeilen und „Reihenfolge ändern“. Per Tastatur: Alt + Pfeil nach oben/unten auf dem Eintrag. Die Reihenfolge merkt sich weiter der Browser. Auf Touch-Geräten (Handy, Tablet) funktioniert Ziehen nicht.
- Seitenleiste in Kasse und Terminzettel zeigte nach einem Basis-Update noch die alte Leiste (ohne Einklappfeile bei Praxis und Betrieb): Die Modul-Dienste (php-fpm) hielten die alte Datei im Zwischenspeicher, weil `current` ein Symlink ist. Jetzt lösen die Modul-Dienste den Symlink bei jedem Aufruf neu auf (`opcache.revalidate_path`), und der Installer startet sie neu. **Einmal `sudo bash installer/install.sh`** (startet die Modul-Dienste neu), danach erscheinen die Pfeile in allen Modulen. Nicht im Browser und nicht auf der VM geprüft.

- `module.toml`: neuer Schlüssel `[web] uploads = true` erlaubt Formular-Uploads (`$_FILES`, bis 3 MB je Datei) im Modul-Dienst; ohne ihn bleibt `file_uploads` aus. Beschreibung in `docs/MODULE-TOML.md`.  Bisher von keinem Modul genutzt (der Terminzettel sendet sein Logo roh per fetch).

## 0.21.4-beta.50

- Verwaltung → Module: Das alte, in „Signatur“ umbenannte Modul „unterschrift“ wird nicht mehr als verfügbar angeboten (stand wegen eines alten GitHub-Releases weiter in der Liste). Nicht auf der VM geprüft.

## 0.21.4-beta.49

- Seitenleiste: Die Gruppen **Praxis** und **Betrieb** lassen sich wie **Anwendungen** einklappen (Pfeil an der Überschrift). Die Gruppe mit der aktuellen Seite bleibt immer offen.
- Seitenleiste: Die Reihenfolge der **Anwendungen** (Module) ist frei wählbar: unter den Modulen auf „Reihenfolge ändern“ klicken, mit ▲ ▼ verschieben, „Fertig“. Zugeklappte Gruppen und Reihenfolge merkt sich der Browser (je Browser, nicht je Benutzerkonto); neue Module erscheinen hinten. Gilt in der Basis und in allen Modulseiten. Auf schmalen Bildschirmen (Handy) bleiben alle Gruppen offen. Nicht im Browser geprüft.

## 0.21.4-beta.48

- Uploads in Modulen über 1 MB scheiterten mit „client intended to send too large body“: Die Anmeldeprüfung (`/_auth/…`) fiel auf das Limit des Servers von 1 MB zurück, obwohl die Module bis 25 MB zulassen. Betrifft das Hochladen der Pad-Software im Modul Signatur (6,8 MB). Das Limit gilt jetzt auch dort mit 25 MB. Nach dem Update erzeugt die Basis die nginx-Einstellungen neu (`sudo bash installer/install.sh` oder Verwaltung → Module). Nicht auf dem Server geprüft.

## 0.21.4-beta.47

- PowerShell-Skript für die virtuellen Drucker (Arbeitsplatz einrichten): Fehler werden nicht mehr verschluckt. Das Skript meldet, wenn Windows nach dem Einschalten der IPP-Funktion neu starten muss, wenn der Server unter dem Namen oder auf Port 631 nicht erreichbar ist, und nennt am Ende den Grund, falls der Drucker nicht angelegt wurde. Nicht an einem Windows-PC geprüft.

## 0.21.4-beta.46

- Startseite → Server-Zustand: Prozessor, Arbeitsspeicher, Festplatte (mit Hochrechnung), Temperatur und Laufzeit fehlten auf dem echten Server ganz. Ursache: Die PHP-Einstellung `open_basedir` der Basis erlaubte weder `/proc` noch `/sys` noch den Plattenordner; die Tests liefen nur mit Testordnern. Jetzt sind genau diese Dateien lesend freigegeben (`installer/vorlagen/php-fpm-core.conf`), die Platte wird in `/var/lib/kienzle/core` gemessen, und ein Test prüft die Vorlage. **Nach dem Update einmal `sudo bash installer/install.sh`**, das schreibt die PHP-Einstellung neu; danach erscheinen die Kacheln. Nicht auf dem Server geprüft.

## 0.21.4-beta.45

- Das neue Modul heißt **Signatur** (vorher „Unterschrift“, Kennung `signatur`, Adresse `/signatur`). Seitenleisten-Symbol angepasst. Wer „Unterschrift“ 0.1.0-beta.1 schon installiert hat, entfernt es und installiert „Signatur“ neu; es gab noch keine Daten, die erhalten bleiben müssten. Nicht auf der VM geprüft.

## 0.21.4-beta.44

- Neues Modul **Unterschrift** (0.1.0-beta.1) liegt bei: Vorlagen und Vorgänge für Dokumente am Unterschriftenpad. Symbol in der Seitenleiste ergänzt. Pad-Anbindung und Rückschreiben nach T2med folgen; nicht auf der echten VM geprüft.

## 0.21.4-beta.43

- Virtuelle Drucker umbenannt: „SumUp-Rechnung“ → **vKasse**, „Letterxpress“ → **vBriefversand**, „Terminzettel“ → **vTermine**. Alle Beschreibungstexte, Anleitungen, PPD-Dateien (`vKasse-PDF.ppd`, `vBriefversand-PDF.ppd`, `vTermine-PDF.ppd`) und Tests sind angepasst. **Achtung:** Die alten Warteschlangen werden beim Abgleich entfernt, die neuen angelegt. An jedem Arbeitsplatz muss der Drucker neu eingerichtet und in T2med neu gewählt werden (Arbeitsplatz einrichten → Virtuelle Drucker). Die Zuordnung „Rechnungsdrucker“ in der Kasse bleibt auf dem Praxisdrucker.
- Verwaltung → Drucker: Jede Karte eines virtuellen Druckers nennt in einem Satz, was er macht.
- Nicht auf der echten VM geprüft (Abgleich der Warteschlangen nach der Umbenennung).

## 0.21.4-beta.42

- Tooltips (Info-Zeichen „i“): Sie ragen nicht mehr über den Fensterrand. Reicht der Platz nicht, wird der ganze Tooltip verschoben (im Zweifel in die Mitte), nicht schmaler gemacht. Gilt für die Basis und die Module; nicht auf der echten VM geprüft.

## 0.21.4-beta.41

- Startseite, Server-Zustand: Prozessor und Arbeitsspeicher als Kacheln mit Balken (Prozent belegt). Die Festplatte ist eine breite Kachel: Der Balken zeigt den heutigen Stand und schraffiert die Hochrechnung für in 12 Monaten, dazu den Zuwachs pro Monat und wie lange der Platz reicht.
- Die Hochrechnung braucht einen Verlauf: Beim Aufruf der Startseite wird einmal je Tag der belegte Platz gemerkt (bis zu 400 Tage). Gerechnet wird aus den letzten 90 Tagen; bis mindestens 3 Tage vorliegen, steht dort „Hochrechnung folgt“. Der Verlauf wächst nur an Tagen, an denen ein Admin die Startseite öffnet.
- Die Seite „Server“ verweist auf den Server-Zustand der Startseite (er bleibt dort, wo alle Admins zuerst hinsehen).
- Fällt eine Kachel (Sicherung, Guthaben) aus, verschwindet nicht mehr die ganze Karte „Server-Zustand“.
- Nicht auf der echten VM geprüft.

## 0.21.4-beta.40

- Arbeitsplatz einrichten: Der Hinweis zum Namen richtet sich nach dem eingestellten Servernamen (FRITZ!Box wird nur genannt, wenn der Name auf „.fritz.box“ endet).
- Neuer Schritt „Virtuelle Drucker einrichten“ (nach Zertifikat und Name, vor dem Kassen-Starter; nur wenn Module virtuelle Drucker anbieten), mit der vollständigen Anleitung je Drucker (Windows, PowerShell-Skript, Mac, T2med). Die Anleitung bei Verwaltung → Drucker bleibt unverändert.
- Verweise darauf in der Einrichtungsübersicht der Basis.
- Nicht getestet und nicht auf der echten VM geprüft.
- Einrichtung: Neuer Punkt „Virtuelle Drucker der Module auf den Arbeitsplätzen eingerichtet“ (nur wenn ein Modul virtuelle Drucker anbietet; wird nach einer Namensänderung wieder offen). Der Punkt „Arbeitsplatz-Starter“ führt jetzt in die Einstellungen des Moduls.
- Blauer Punkt: Er stand bei „Module“, obwohl der offene Punkt (Starter) beim Modul zu erledigen war. Er erscheint jetzt beim Modul selbst; die Seite „Module“ nennt außerdem, welche Einrichtungspunkte offen sind (bei der Basis und je Modul).
- SMS (seven.io): Die Guthabenabfrage liest den Betrag jetzt auch, wenn er als Text („20,50“) oder als Objekt (amount/balance) kommt; bisher stand dann „unbekannt“. Nicht mit dem echten Konto geprüft.

## 0.21.4-beta.39

- **Virtuelle Drucker: IPP immer an, Samba optional.** Verwaltung → Drucker zeigt jeden virtuellen Drucker als Karte: IPP-Adresse mit Knopf „Kopieren“, „Freigabe per IPP: immer an“, ein Schalter „Windows-Freigabe (Samba, alt)“ (speichert sofort, Erläuterung im Hinweis „i“: standardmäßig aus, von neuem Windows nicht mehr unterstützt, IPP ist der Standardweg für alle Betriebssysteme) und „Testseite“. Das Häkchen für IPP und „Freigabe speichern“ entfallen.
- Neue virtuelle Drucker starten nur mit IPP (`share = ["ipp"]` in allen Modulen). Der Druckerdienst gibt virtuelle Drucker immer per IPP frei, auch wenn ein Modul nichts nennt; die Samba-Wahl des Admins bleibt bei einem Abgleich erhalten (bisher setzte der Abgleich sie auf die Vorgabe des Moduls zurück). Bereits mit Samba freigegebene Drucker behalten es.
- Anleitung für die Arbeitsplätze: Voraussetzung neu formuliert (nur Firewall IPP 631), PPD-Datei je Drucker (auch „Letterxpress“), Hinweis zum Sammelversand.
- Nicht auf der echten VM geprüft (Seite, Kopieren, Sofort-Speichern mit Skript).

## 0.21.4-beta.38

- Verwaltung → Server: Der Verweis „Name, Anschrift, Konto und Steuer der Praxis“ (zeigte nur auf „Praxis“) entfällt.
- Arbeitsplätze einrichten: Ist die Kasse installiert, steht als dritter Schritt der **Starter** für T2med mit einem Knopf zu Kasse → Einstellungen → „Arbeitsplätze einrichten“, wo das Paket geladen wird.

## 0.21.4-beta.37

- „Mein Konto“ aufgeräumt: Oben steht das Profil, dort lässt sich jetzt der **Anzeigename ändern** (leer lassen zeigt den Benutzernamen; der Benutzername zum Anmelden bleibt). Darunter sind E-Mail-Adresse, Passwort, Handynummer (SMS-Ersatz, nur Admins), Authenticator-App, Passkeys und gemerkte Geräte Ausklappzeilen mit Statusmarke („bestätigt“, „nicht eingerichtet“ …) statt sieben Blöcken mit langem Text. Wartet eine E-Mail-Adresse auf Bestätigung, ist diese Zeile geöffnet.

## 0.21.4-beta.36

- Die Seitenleiste in den Modulen (Kasse, Terminzettel) sieht jetzt aus wie in der Verwaltung: Für Admins zeigt sie die roten Zähler (Updates, Module, Sicherung), den Punkt am Logo bei offener Einrichtung und den orangen Punkt an Modulen mit offener Einstellung. Mitarbeiter sehen davon nichts, wie bisher.
- Die Zähler werden 30 Sekunden zwischengespeichert, damit die Prüfung jeder Modul-Anfrage schnell bleibt. Die Modul-Hilfsklasse (`KienzleModul::menue()`) liefert sie mit; vorhandene Module brauchen keine Änderung.

## 0.21.4-beta.35

- Modulübersicht neu gestaltet: Das **Logo** der Kachel öffnet das Modul (kleines ↗ am Logo), der Knopf „Öffnen“ entfällt. Ein **rundes Pfeil-Symbol** unter dem Namen dient für beides: mit neuer Version steht dort „Auf 2.x aktualisieren“, sonst „aktuell“ mit einem Rundpfeil zum Suchen nach Updates („Nach Update suchen“ im Menü entfällt).
- Starten, Neu starten und Entfernen stehen weiter hinter „⋯“, jetzt mit einheitlichen Symbolen. **Entfernen ist doppelt abgesichert**: Nach „Entfernen …“ muss der Name des Moduls eingetippt werden (der Server prüft das ebenfalls), dazu optional „Auch alle Daten löschen“.

## 0.21.4-beta.34

- Dokumentation: README und Bildschirmfotos auf den aktuellen Stand gebracht (neu: Übersicht, Mein Konto, Gruppen, Einrichtung, Verbindungen, Kasse-Startseite und -Einstellungen); die Bilder entstehen jetzt reproduzierbar mit `scripts/bildschirmfotos.sh` (erfundene Daten, Vorschau der Kasse in `scripts/kasse-vorschau/`). AGENTS.md enthält den vollständigen Stand für neue Sitzungen. Keine Funktionsänderung.

## 0.21.4-beta.33

- Mein Konto: Die E-Mail-Adresse wird jetzt mit einem Zahlencode bestätigt (16 Ziffern in Vierergruppen, z. B. 1234-5678-9012-3456) statt mit einem Link, denn ein Link ist im lokalen Netz oft nicht erreichbar. Der Code wird in Mein Konto eingegeben, gilt eine Stunde und ist nach fünf falschen Eingaben verbraucht. Der Link zum Zurücksetzen des Passworts („Passwort vergessen?“) bleibt unverändert.

## 0.21.4-beta.32

- Module können ihre Seiten im Rahmen der Suite zeigen (Seitenleiste, Kopf, Praxisname): neue Kopfzeile `X-Kienzle-Menue` der Anmelde-Prüfung (schlank, ohne zusätzliche Anfrage und ohne Sitzungs-Marke) und die Helfer `menue()` und `rahmen()` im PHP-Modul-Helfer; Beschreibung in docs/MODUL-SCHNITTSTELLE.md.

## 0.21.4-beta.31

- Mein Konto: Profilkopf mit Avatar (Initialen, unten rechts das Symbol der wichtigsten Rolle: Admin, Arzt, MFA) und den Gruppen des Kontos als Rollen-Zeile; derselbe Avatar steht in der Benutzerliste.
- Neu: E-Mail-Adresse im Konto. Sie gilt erst, nachdem der Link in der Bestätigungs-Mail geöffnet wurde (24 Stunden gültig, nur angemeldet, eine Adresse nur für ein Konto). Der Versand läuft über die E-Mail-Verbindung der Suite (neue Aktion „mail-senden“ im root-Dienst); ohne sie weist die Seite darauf hin.
- Neu: „Passwort vergessen?“ auf der Anmeldeseite (nur sichtbar, wenn der E-Mail-Versand eingerichtet ist). Mit bestätigter Adresse kommt ein Link (3 Tage, einmal), unabhängig davon, ob die Adresse existiert, dieselbe Antwort; höchstens fünf Anfragen, dann Pause. Beim Verwenden werden – wie beim Admin-Link – Passwort, App, Passkeys und alle Anmeldungen zurückgesetzt. Admin-Konten mit Authenticator-App sind ausgenommen (nur Konsole).
- Datenbank: Änderungen innerhalb einer Transaktion dürfen jetzt verschachtelt sein.

## 0.21.4-beta.30

- Einrichtung: Die Liste ist in Gruppen gegliedert (Zugang und Konten, Servername und Arbeitsplätze, Datensicherung, Schutz und Updates), mit Zähler je Gruppe, Legende und klareren Zeilen.
- Ändert man den Servernamen oder eine Adresse (Verwaltung → Server), werden alle davon abhängigen Punkte zurückgesetzt und rot angezeigt („Erneut nötig“): Servername auf den Arbeitsplätzen (Router/hosts), Neuanmeldung unter dem neuen Namen, Passkeys, Arbeitsplatz-Starter der Module (Zertifikat) und – falls vorhanden – Dienste mit Anmeldung über die Suite; bei „neue Zertifizierungsstelle“ zusätzlich die Zertifizierungsstelle auf den Arbeitsplätzen. Oben erscheint ein Hinweis; jeder Punkt wird einzeln wieder bestätigt. Das Ändern des Praxisnamens setzt nichts zurück.
- Neue Einrichtungspunkte: „Arbeitsplatz-Starter … neu installiert“ und „Dienste mit Anmeldung … umgestellt“ (nur wenn Module mit Starter bzw. OIDC-Anbindung vorhanden sind).

## 0.21.4-beta.29

- Benutzer und Gruppen: Gruppen sind jetzt feste Rollen. Wer einer Gruppe angehört, behält sie dauerhaft; ändert man die Gruppe (Rechte, Modul-Admin), gilt das sofort für alle Mitglieder. Mehrere Rollen pro Benutzer sind möglich.
- Beim Benutzer gibt es eine Rechte-Matrix je Modul: Spalten = Rollen (✓ = die Rolle gewährt das Recht), letzte Spalte = Ergebnis für diesen Benutzer. Blau = von der Rolle, gelb mit Stift = einzeln geändert. Ein Klick ändert ein Recht einzeln, „zurück auf Rolle“ nimmt alle Einzeländerungen zurück.
- Standardsymbole: Admin = Schild mit Haken, Arzt = Stethoskop, MFA = Person mit Herz (auch in der Benutzerliste und bei den Gruppen, dort mit der Mitgliederliste).
- Update: bisherige Rechte werden als Einzelrechte ohne Rolle übernommen; für niemanden ändert sich der Zugang. Datenbank-Version 3 (neue Tabellen `user_groups`, `user_overrides`).

## 0.21.4-beta.28

- Der Name der Praxis steht jetzt unter Verwaltung → Praxis (ganz oben, mit Status „✓ eingetragen“); die Seite „Server“ enthält nur noch den Namen des Servers. Die Seitentitel und das Menü heißen kurz „Server“ und „Praxis“ (vorher „Server und Name“ und „Praxis und Daten“). Beim Speichern des Praxisnamens bleiben die Servernamen unverändert; der Root-Dienst übernimmt die Änderung wie bisher.
- Kasse 2.3.4-beta.9: Hinweistexte in den Kasse-Einstellungen nennen „Verwaltung → Praxis“.

## 0.21.4-beta.27

- Module: Die Seite zeigt Kacheln statt langer Kästen. Installierte Module mit Symbol, Status („✓ läuft“, „gestoppt“), Version und „Öffnen“; bei einem Update steht „Update x.y.z“ mit Knopf „Aktualisieren“ in der Kachel. Noch nicht installierte Module stehen gestrichelt im selben Raster mit „verfügbar“ und „Installieren“. Starten, Neu starten, Nach Update suchen und das rote „Modul entfernen“ (mit Wahl, ob die Daten gelöscht werden) sind im Drei-Punkte-Menü der Kachel. Die Funktionen sind unverändert.

## 0.21.4-beta.26

- Seitenleiste vereinfacht: Die Gruppe „Einstellungen“ entfällt (sie führte zu denselben Modulen wie „Anwendungen“). „Anwendungen“ ist einklappbar und zeigt je Modul das Symbol der Startseite; der rote Punkt neben einem Modul zeigt, dass dort noch etwas eingerichtet werden muss. Die Einstellungen eines Moduls öffnen sich im Modul selbst.
- Mein Konto: Alle Abschnitte (Passwort ändern, Handynummer, Authenticator-App, Passkeys, Gemerkte Geräte) sind einklappbar und beim Öffnen der Seite eingeklappt; der Status (z. B. „✓ eingerichtet“) steht in der Kopfzeile und bleibt eingeklappt sichtbar. Abschnitte mit Fehlermeldung bleiben offen.

## 0.21.4-beta.25

- Startseite (Admins): neue Karte „Server-Zustand“ mit Kacheln für freien Speicherplatz, Arbeitsspeicher, Prozessorlast (Minutenmittel je Kern), Temperatur (nur wenn der Server einen Sensor meldet, in einer VM meist nicht), Laufzeit seit dem Neustart, Datum der letzten Sicherung (gelb bei „nicht eingerichtet“ oder älter als drei Tage, rot bei Fehler; Klick öffnet die Sicherung) sowie Guthaben bei Letterxpress und seven.io (nur wenn eingerichtet; gelb unter 5 €). Warnfarben: Speicher und Arbeitsspeicher ab 85 % (rot ab 95 %) belegt, Prozessor ab 80 % (rot ab 95 %), Temperatur ab 75 °C (rot ab 85 °C). Mitarbeiter ohne Admin-Recht sehen die Karte nicht.
- Guthaben: Aktualisieren-Pfeil an der Kachel fragt den Betrag beim Anbieter ab und lädt die Startseite danach selbst neu. Neu: seven.io-Guthaben wird abgefragt (Schlüssel prüfen merkt den Betrag ebenfalls). Es wird nichts verschickt. Nur mit nachgebautem Aufruf getestet, nicht gegen echtes seven.io/Letterxpress; der root-Dienst muss neu starten (normales Update genügt).
- Symbole: Einrichtung, Server-Zustand, Ihre Module sowie je Modul (Kasse, Terminzettel; andere das Standardsymbol) erhalten ein Symbol.
- Technik: Neue Klasse `SystemStatus` liest nur /proc und /sys (keine Befehle, keine Rechte). Die Prüfen-Aktion der Verbindungen kennt `zurueck=start`.

## 0.21.4-beta.24

- Verbindungen → E-Mail: Ist Gmail (oder SMTP) verbunden, zeigt ein grüner Balken „Mit Google verbunden: …“ und die Überschrift „✓ eingerichtet“; die Anmeldung (Anleitung, Schritt 1) ist dann unter „Erneut einrichten oder anderes Konto verbinden“ eingeklappt. Knopfreihe (Anmeldung prüfen, Testnachricht mit Empfängerfeld, Entfernen) steht in einer Zeile; das Feld bleibt mit seinem Knopf zusammen (auch bei SMS und Letterxpress).

## 0.21.4-beta.23

- Gmail-Anleitung: Schritt „Branding“ ergänzt (App-Name, Support-E-Mail, Adressen für Startseite und Datenschutzerklärung, autorisierte Domain), den Google vor „In Produktion“ verlangt. Nur Text.

## 0.21.4-beta.22

- Testbetrieb überall gelb gekennzeichnet (wie die offenen Punkte): neues Schild `tag test`/„Testbetrieb“ bei Letterxpress in den Verbindungen; „Live“ grün.
- Verbindungen → Letterxpress: eigener Knopf „Guthaben abfragen“ mit Symbol; darüber steht der zuletzt abgefragte Wert mit Uhrzeit (auch nach „Zugang prüfen“). Nur mit nachgebautem Aufruf getestet, nicht gegen das echte Letterxpress. Der root-Dienst muss neu starten (normales Update genügt).

## 0.21.4-beta.21

- Einheitliches Aussehen der Kartenüberschriften im ganzen Projekt: ein passendes Symbol davor und, wo es sinnvoll ist, ein Status-Schild dahinter („✓ eingerichtet“ / „nicht eingerichtet“, „✓ ausgefüllt“, „✓ aktiv“, „✓ gedruckt“ …): Verbindungen, Praxis und Daten, Mein Konto (Authenticator-App, Passkeys, Handynummer), Sicherheit (Firewall), Sicherung (Schutz vor Erpressungstrojanern, Schlüsselblatt, Benachrichtigung). Neue Seiten setzen dafür nur `View::$status`.
- Gmail-Anleitung an die „Google Auth Platform“ von Google angepasst (Erste Schritte, Datenzugriff, Zielgruppe, Clients). Nur nach Googles Dokumentation geschrieben, nicht mit einem Konto durchgespielt.

## 0.21.4-beta.20

- Verbindungen → E-Mail-Versand: neben dem SMTP-Server jetzt auch ein Gmail-Konto per OAuth (Gmail-Schnittstelle, nur Berechtigung „E-Mails senden“). Jede Praxis legt dazu einmal einen eigenen Google-Zugang an (Anleitung auf der Seite); die Anmeldung geschieht über Weiterleitung auf localhost und Einfügen der Adresse. Module bekommen `art = gmail` mit Client und Refresh-Token. Nur mit nachgebautem Google getestet, nicht mit einem echten Konto.

## 0.21.4-beta.19

- Verbindungen: Hilfe-Tooltips (i) bei den Feldern von SMS (seven.io: welche Einstellungen und Berechtigungen der API-Key braucht – nur „sms“ und „balance“, Umgebung Live, unbegrenzt gültig) und Letterxpress. Nur Text, nicht im Browser geprüft.

## 0.21.4-beta.18

- Verbindungen: neuer Abschnitt „Letterxpress (Briefversand)“ mit Benutzername, API-Key und Betrieb Test/Live, Prüfung (Guthaben) und Entfernen. Module melden die Verbindung `letterxpress` in ihrer module.toml an und bekommen die Zugangsdaten wie bei E-Mail. Erfordert einmal den Installer bzw. ein normales Update. Nur mit nachgebautem Aufruf getestet, nicht gegen das echte Letterxpress.

## 0.21.4-beta.17

- Verbindungen: Alle Abschnitte (T2med, E-Mail, SMS, Netzwerkspeicher, Wer nutzt was) lassen sich einklappen. Eingerichtete sind zugeklappt und tragen ein grünes „✓ eingerichtet“; noch nicht eingerichtete oder fehlerhafte bleiben aufgeklappt. Nur mit Testdaten geprüft, nicht im Browser.

## 0.21.4-beta.16

- Einrichtung: Module erscheinen als eine einzige Karte mit Zähler („3 offen“, rot markiert, solange nötige Schritte offen sind); ein Klick führt in die Einstellungen des Moduls, wo die Schritte stehen. Nur mit Testdaten geprüft, nicht im Browser.

## 0.21.4-beta.15

- Updates: Zustand, installierte und neue Version stehen in einer einzigen Karte mit Statussymbol (✓ aktuell, ↑ neue Version, ! Fehler); die Karte „Verfügbar“ entfällt.
- Roter Punkt am K-Logo, solange die Einrichtung nicht abgeschlossen ist.
- Einrichtung: Jeder nötige Punkt lässt sich „Ignorieren“ (und wieder beachten); ignorierte Punkte zählen nicht als offen. Nur mit Testdaten geprüft, nicht im Browser.

## 0.21.4-beta.14

- Verwaltung → Module zeigt pro Modul den Zustand der Dienste („läuft“ / „gestoppt“) mit den Knöpfen „Starten“ bzw. „Neu starten“ und „Status der Dienste aktualisieren“. Der Status wird bei der täglichen Modulprüfung und auf Knopfdruck erneuert. Nur mit nachgebautem systemctl getestet, nicht auf dem echten Server (Ubuntu 26.04).

## 0.21.4-beta.13

- Modul-Dienste, die nach einem unterbrochenen Update gestoppt blieben (z. B. Terminzettel: Seite zeigte „Einen Moment bitte“), werden bei der täglichen Modulprüfung und bei „Neu prüfen“ wieder gestartet, wenn sie eingeschaltet sind und gerade kein Update läuft. Einmalige Dienste (Type=oneshot) bleiben unberührt. Nur mit nachgebautem systemctl getestet.

## 0.21.4-beta.12

- Fehler behoben: Auf der Updates-Seite (bei verfügbarer Version) rutschte der Inhalt unter die Seitenleiste. Ursache: Die Aufteilung in Karten schnitt an jeder Überschrift, auch an der im Update-Kasten, und ließ ein div offen. Karten beginnen jetzt nur noch an Überschriften auf oberster Ebene. Das betrifft ebenso andere Seiten mit Überschriften in Kästen (z. B. Gruppen). Im Test mit Beispiel-HTML geprüft, nicht im Browser.

## 0.21.4-beta.11

- Menü: Ein dezenter blauer Punkt hinter einem Menüeintrag zeigt, dass auf dieser Seite noch ein nötiger Schritt aus der Einrichtung offen ist (optionale Punkte zählen nicht); auch bei Modul-Einstellungen, wenn das Modul offene Schritte meldet.
- Lange Seiten: Selten gebrauchte Abschnitte sind eingeklappt (Überschrift mit Pfeil bleibt sichtbar): Drucker suchen, Drucker von Hand eintragen, Wer nutzt was, Danach (Server), Zeitplan/Benachrichtigung/Aufbewahrung (Sicherung), Kanal und frühere Version (Updates), Protokolle, Dienst hinzufügen, Neue Gruppe. Abschnitte mit Fehlermeldung bleiben offen. Nicht im Browser angesehen.

## 0.21.4-beta.10

- Fehler behoben: Ein Rückschritt des Updaters (automatisch nach fehlgeschlagenem Update oder von Hand) stellte die Datenbank als root wieder her; danach konnte der Dienst sie nicht mehr öffnen („Interner Fehler“, „Die Basis antwortet nicht“). Der Updater merkt sich jetzt beim Schnappschuss Besitzer und Gruppe aller Dateien und stellt sie beim Rückschritt wieder her (Schnappschüsse aus älteren Versionen: Besitzer des Zielordners).
- Gehört die Datenbank nicht dem Dienst, nennt das Systemprotokoll jetzt die Ursache samt Reparaturbefehl statt einer allgemeinen PDO-Meldung.
- Gleichzeitig Web-Update und `install.sh` zu starten bleibt zu vermeiden. Nur im Test mit Probeverzeichnissen geprüft, nicht mit einem echten Rückschritt auf dem Server.

## 0.21.4-beta.9

- Interne Fehler: Das Systemprotokoll (`journalctl -t kienzle-core-php`) enthält jetzt zusätzlich die gekürzte Meldung der Ausnahme sowie Methode und Pfad der Anfrage (ohne Eingaben, Query-Teil abgeschnitten).
- Der Neustart-Dienst (kienzle-neustart.path) steht in der open_basedir-Liste von PHP; sonst hätte die Seite ihn trotz Installation als „nicht eingerichtet“ gemeldet. Nach dem Update einmal `sudo bash installer/install.sh` (schreibt die PHP-Einstellung neu). Nicht auf dem Server getestet.

## 0.21.4-beta.8

- Einrichtung: „Mindestens zwei Admins“, „Netzwerkspeicher eingetragen“ und „Probe-Wiederherstellung erfolgreich“ sind jetzt als optional gekennzeichnet und zählen nicht für den Fortschritt.

## 0.21.4-beta.7

- Zugang (Abmeldezeiten): Zahlenfeld und Einheit stehen jetzt nebeneinander in sinnvoller Breite (vorher war das Zahlenfeld zusammengedrückt); der doppelte Rahmen im aufklappbaren Abschnitt ist weg. Nicht im Browser angesehen.

## 0.21.4-beta.6

- Updates: Während ein Update läuft, steht oben ein gelb hinterlegter, beim Scrollen mitlaufender Hinweis mit drehendem Symbol und dem aktuellen Schritt; die Knöpfe sind gesperrt, bis „fertig“ dasteht. Neu: Hinweis, dass Module beim Update automatisch mit aktualisiert werden, wenn unter Module die automatische Aktualisierung an ist. Nicht im Browser angesehen.

## 0.21.4-beta.5

- Menü links: Symbole vor allen Einträgen; „Start“ ist jetzt das Logo oben; „Neu starten“ (Dienste/Server) steht aufklappbar unten über „Abmelden“. Die Seitenleiste bleibt beim Scrollen stehen und läuft über die volle Höhe (vorher brach die Anzeige auf langen Seiten wie Updates um).
- Einrichtung: nicht mehr im Menü, sondern als Karte mit Fortschritt auf der Startseite (nur Admins). Die Schritte stehen in der nötigen Reihenfolge, jeder mit Ort (Webfenster, Arbeitsplätze, NAS/Router) und Kennzeichnung „optional“; optionale Punkte zählen nicht für den Fortschritt. Als optional gelten: Passkeys, Schnappschüsse am NAS, Signaturprüfung der Updates. Nicht im Browser/auf dem Server angesehen.

## 0.21.4-beta.4

- Neu im Menü links (nur Admins): aufklappbarer Punkt „Neu starten“ mit „Dienste neu starten“ (Webinterface, Module, nginx) und „Server neu starten“. Beides fragt erst auf einer eigenen Seite nach, wird protokolliert und läuft über einen neuen root-Dienst (kienzle-neustart.path); er wird vom Installer eingerichtet, also nach dem Update einmal `sudo bash installer/install.sh` ausführen. Nicht auf dem Server getestet, der Neustart selbst nur im Probelauf.

## 0.21.4-beta.3

- Neue zentrale Verbindung „SMS (seven.io)“ unter Verwaltung → Verbindungen: API-Schlüssel und optionaler Absendername, Schlüssel prüfen, Test-SMS. Der Versand läuft über den root-Dienst für Verbindungen; der Schlüssel wird nie wieder angezeigt. Gedacht auch für die spätere kienzlefon-App.
- Ersatz bei der Admin-Anmeldung: Admins hinterlegen unter „Mein Konto“ ihre Handynummer (nur nach Bestätigung mit Passwort und Code). Auf der Code-Seite gibt es dann „Code per SMS senden“: 6 Ziffern, 10 Minuten gültig, einmal verwendbar, höchstens 3 je Anmeldung, frühestens nach einer Minute erneut; protokolliert. Hinweis: Das schwächt die Zwei-Faktor-Anmeldung auf „Besitz der SIM-Karte“; wer das nicht will, richtet SMS nicht ein.
- Nicht auf dem Server und nicht gegen seven.io getestet (nur mit nachgebauter Schnittstelle).

## 0.21.4-beta.2

- Neue Seite „Praxis und Daten“ (Verwaltung → Praxis): Anschrift, Kontodaten für Überweisungen (Kontoinhaber, IBAN mit Prüfziffer, BIC, Bank) und Steuerangaben (Steuernummer/USt-IdNr., Kleinunternehmerregelung) an einer Stelle; die Module übernehmen sie. Die Anschrift ist von „Server und Name“ hierher gezogen. Nicht auf dem Server getestet.

## 0.21.4-beta.1

- Verwaltung entschlackt: „Sicherheit“ fasst Firewall, Zugang (Abmeldezeiten) und Protokoll in einer Karte mit aufklappbaren Abschnitten zusammen; „Benutzer und Gruppen“ stehen auf einer Seite. Die alten Adressen (/verwaltung/firewall, /zugang, /protokoll, /gruppen) funktionieren weiter.
- Zugang: Zeiten mit Einheit (Minuten, Stunden, Tage), bis höchstens 1 Jahr (vorher 183 Tage).
- Hinweis (Tooltip und Text) zum T2med-Demo-Schlüssel: Dabei darf kein eigener API-Schlüssel eingetragen sein.
- Noch offen: Stammdaten (Kontodaten, Steuernummer, USt) unter „Praxis und Daten“ zusammenführen. Nicht auf dem Server getestet.

## 0.21.3-beta.6

- Durchreich-PPD der virtuellen Drucker enthält nur noch die drei Filterzeilen des früheren Rechnungseingangs (PDF, PostScript, CUPS-PostScript). Die zusätzlichen Zeilen über „application/vnd.cups-pdf“ ließen CUPS weiter JPEG, PNG, TIFF, PWG-Raster und URF anbieten; Windows schickte JPEG-Seiten (Bild-PDF ohne Textebene, Texterkennung nötig). Die Warteschlangen werden beim nächsten Abgleich neu angelegt. Folge: `lp` einer reinen Textdatei an einen virtuellen Drucker funktioniert nicht mehr (Windows druckt PDF). Nicht mit Windows getestet.

## 0.21.3-beta.5

- Windows-Skript: Anschluss und Drucker werden bis zu viermal angelegt (Pause nach dem Spooler-Neustart, sonst Fehler 0x800703eb), am Ende zeigt es den angelegten Drucker. Nicht getestet (auf dem Windows-PC des Anwenders klappte der Befehl `Add-Printer` beim zweiten Versuch).

## 0.21.3-beta.4

- AGENTS.md: Hinweise für neue Sitzungen (Stand, Arbeitsweise, offene Punkte). Nur Dokumentation.

## 0.21.3-beta.3

- README: aktueller Stand und Abschnitt „So sieht es aus“ mit Bildschirmfotos (Anmeldung, Benutzer, Gruppen, Sicherung auf das NAS per SFTP, Updater; nur erfundene Beispieldaten). Nur Dokumentation, kein Programmcode geändert.

## 0.21.3-beta.2

- Virtuelle Drucker bieten nur noch das Papierformat des Moduls an (neu in module.toml: `paper`, Vorgabe A4; Kasse A4, Terminzettel A6) statt A6/A5/A4/Letter. Nicht mit Windows getestet.

## 0.21.3-beta.1

- Virtuelle Drucker der Module (Kasse „SumUp-Rechnung“, „Terminzettel“): Die CUPS-Warteschlange wird nicht mehr mit „everywhere“, sondern mit einer mitgelieferten Durchreich-PPD angelegt (PDF und PostScript unverändert, wie im früheren Rechnungseingang). Vorher bot CUPS zusätzlich Raster- und Bildformate (pwg-raster, urf, pclm, jpeg, …) an; der Windows-IPP-Treiber wählte so ein Format, das PDF hatte keine Textebene und die Rechnung musste per Texterkennung gelesen werden (Fehler „Rechnungsnummer nicht eindeutig (Texterkennung)“). Bestehende Warteschlangen werden beim nächsten Abgleich (Installer bzw. „Virtuelle Drucker der Module abgleichen“) automatisch umgestellt. Echte Drucker bleiben unverändert.
- Tests: tests/core/test_drucker.py. Nicht mit Windows/echtem T2med getestet.

## 0.21.2-beta.3

- Windows-Skript: „Set-PrintConfiguration -PaperSize“ entfernt (der IPP-Class-Treiber lehnt es ab; die Papiergröße kommt vom Drucker). Nicht getestet.

## 0.21.2-beta.2

- Windows-Skript korrigiert: Der Druckspooler wird nach dem Aktivieren der Windows-Funktion neu gestartet und es wird auf den laufenden Dienst gewartet (vorher „Spoolerdienst ist nicht erreichbar“). Nicht getestet.

## 0.21.2-beta.1

- Windows-Anleitung robuster: Das PowerShell-Skript startet den Druckspooler neu und entfernt zuerst den alten Drucker (behebt „Das Handle ist ungültig“ in den Druckereigenschaften); neuer Hinweis zur Fehlerbehebung. Nicht getestet (vom Anwender am Windows-PC bestätigt: Neueinrichtung per IPP-Adresse mit IPP-Class-Treiber funktioniert).

## 0.21.1-beta.1

- Verwaltung → Drucker: Die Anleitung für die virtuellen Drucker folgt dem Format der Kasse-Anleitung (SumUp-Rechnung): je Drucker Windows-Adresse mit „Microsoft IPP Class Driver“ (auch für den Terminzettel statt „Generic / Text Only“), Adresse per IP, PowerShell-Befehle, Mac mit PPD-Download. Nicht getestet (Tests auf Wunsch nicht ausgeführt).

## 0.21.0-beta.1

- Verwaltung → Drucker → „Wofür welcher Drucker?“: neu die **Papierbreite des Bondruckers** (58 mm Epson TM-m10 oder 80 mm TM-m30III). Sie gilt zentral für alle Module; die Module bekommen sie mit jeder Anfrage (`KienzleModul::bonBreite()`, ergänzende Schnittstelle, `core_api` bleibt 1).
- Nicht auf der echten VM getestet.

## 0.20.9-beta.1

- Verwaltung → Drucker: Freigaben (Samba/IPP) gibt es nur noch für die virtuellen Drucker der Module; echte Drucker und der Bondrucker brauchen keine (Auswahl beim Anlegen entfällt, Hinweis im Text).
- Neu: aufklappbare Anleitung „virtuelle Drucker an den Arbeitsplätzen einrichten“ unter den virtuellen Druckern (Windows per IPP mit Adresse und Treiber je Drucker, PowerShell-Befehle, Mac, T2med-Einstellung). Die Adresse enthält den Servernamen, unter dem die Seite aufgerufen wird.
- Nicht auf der echten VM getestet.

## 0.20.8-beta.1

- T2med: Das Feld heißt „API-Schlüssel der FHIR-Schnittstelle“ (nicht mehr „Client Secret“); der Hinweis erklärt, dass T2med bei einem unpassenden Wert „FHIR-API-Key fehlt oder ist ungültig“ (HTTP 403) meldet. Neu: „Gespeicherten Schlüssel entfernen“, dann nimmt die Kasse wie das alte Tool den hinterlegten T2med-Demo-Schlüssel. Vermutung, nicht an echtem T2med bestätigt: Der Wert, der im alten Tool funktionierte, war der Demo-Schlüssel, nicht das Client Secret des Drittanbieters.

## 0.20.7-beta.1

- T2med: Leerzeichen und Tabulatoren am Rand des API-Schlüssels (Client Secret) werden beim Speichern entfernt; beim Kopieren aus T2med werden sie leicht mitgenommen und führen zu „FHIR-API-Key fehlt oder ist ungültig“.

## 0.20.6-beta.1

- Verwaltung → Module: Bei jedem installierten Modul ohne bekanntes Update gibt es den Knopf „Jetzt nach einem Update suchen“. Gibt es eine neue Version, erscheint danach „Aktualisieren“ (mit Schnappschuss der Moduldaten vorher, bei Fehlern springt das Modul zurück). An der Konsole: `sudo kienzle-module installieren <modul>` aktualisiert ein installiertes Modul, `sudo kienzle-module pruefen --sofort` sucht sofort nach Angeboten.

## 0.20.5-beta.1

- Behoben: Im Einrichtungs-Überblick stand bei Modulen „Überblick nicht lesbar: [Errno 2] No such file or directory: 'runuser'“, weil der Dienst `runuser` (liegt in /usr/sbin) nicht im Suchpfad fand. Überblick, Update-Haken und Sicherungs-Haken der Module verwenden jetzt den vollen Pfad. Nicht auf der VM geprüft.

## 0.20.4-beta.1

- Verbindungen → T2med: Die Adresse für den Eintrag in T2med (`kienzle-sumup://?kontextId=…`) steht jetzt direkt unter dem Formular. Das Feld heißt „Erlaubte fhirBasisUrl aus T2med – weitere Adressen“ und erklärt, dass hier die von T2med mitgeschickte FHIR-Adresse gemeint ist, nicht die Abrufadresse.

## 0.20.3-beta.1

- Einrichtung: „Servername festgelegt“ gilt erst als erledigt, wenn die Schritte danach von Hand bestätigt sind: Namen im Router bzw. in der hosts-Datei eintragen, Suite unter dem neuen Namen öffnen und neu anmelden, Passkeys neu anlegen (oder keine vorhanden). Die zwei neuen Punkte stehen im Einrichtungs-Überblick neben dem bestehenden Punkt zum Servernamen.

## 0.20.2-beta.1

- T2med: Das Feld heißt „API-Schlüssel (Client Secret aus T2med)“ mit Hinweis, dass T2med es nur einmal anzeigt (verloren = Drittanbieter-Zugriff in T2med löschen und neu erstellen).
- Verbindungsprüfung: Antwortet T2med mit 401/403, meldet die Prüfung jetzt „erreichbar, Zertifikat stimmt, Secret nicht allein prüfbar“ statt „Zugriff abgelehnt“. Vermutung, nicht an echtem T2med bestätigt: T2med verlangt für die FHIR-Abfragen zusätzlich das OAuth-Token, das es nur beim Aufruf aus der Patientenakte mitgibt.

## 0.20.1-beta.1

- Verbindungen → Netzwerkspeicher: Das Formular „Ziel anlegen“ erklärt jede Angabe per Tooltip (Kennung, Bezeichnung, Server, Freigabe, Port, Basisordner, Benutzer, Passwort, Domäne), zeigt je nach Art nur die passenden Felder (SMB oder SFTP), empfiehlt SFTP und beschreibt kurz die Einrichtung an einem Synology-NAS (Menünamen nicht gegen ein echtes Gerät geprüft).
- SFTP: „Verbindung prüfen“ ohne bestätigten Serverschlüssel ruft den Schlüssel jetzt gleich ab, sodass die Schaltfläche „Übernehmen“ erscheint; vorher stand nur „noch nicht bestätigt“ ohne Weg weiter.

## 0.20.0-beta.1

- Basis-Admins dürfen in jedem installierten Modul alles: Sie gelten dort als Modul-Admin mit allen Rechten, ohne dass Haken gesetzt sein müssen (Menü, Einstellungen und Zugriff der Module; auch die Haken in der Benutzerverwaltung erscheinen gesetzt).
- Neu: Verwaltung → Gruppen. Vorgaben „Admin“ (Admin in allen Modulen, alle Rechte), „Arzt“ (alle Rechte) und „MFA“ (Kasse im Alltag: kassieren, bezahlt abhaken, Rechnungseingang). Gruppen sind änderbar, zurücksetzbar und um eigene ergänzbar. Beim Bearbeiten eines Benutzers übernimmt „Gruppe anwenden“ beim Speichern die Rechte der Gruppe; danach lassen sich die Haken einzeln ändern. Spätere Änderungen an einer Gruppe ändern bestehende Benutzer nicht. Ungeänderte Vorgaben schließen neue Module von selbst ein; die Gruppe „Admin“ macht in der Benutzerverwaltung zum Modul-Admin, was die Authenticator-App voraussetzt.
- Nicht in einem echten Browser angesehen.

## 0.19.9-beta.1

- Installer: `libnss-mdns` wird mitinstalliert (trägt mDNS in die Namensauflösung ein) und der Avahi-Dienst eingeschaltet. Damit löst der Server Namen wie `Drucker.local` selbst auf; bisher scheiterte das Einrichten und Drucken mit „Temporary failure in name resolution“. Nach dem Update den Installer erneut ausführen. Nicht auf echter Hardware geprüft: Funktioniert mDNS im Praxisnetz nicht (z. B. gesperrt im Router), bleibt nur die IP-Adresse des Druckers.

## 0.19.8-beta.1

- Drucker: Bereits angelegte Drucker der Suite, deren Adresse einen „.local“-Namen enthält, den der Server nicht auflösen kann, werden beim nächsten Lauf des Druckdienstes (z. B. beim Öffnen der Druckerseite oder bei der nächsten Anfrage) automatisch auf die IP-Adresse umgestellt. Das behebt den Fehler beim Testdruck „Der Name des Druckers lässt sich nicht auflösen“. Nicht an echter Hardware geprüft; die Auflösung braucht `avahi-utils` (Installer erneut ausführen).

## 0.19.7-beta.1

- Anmeldeseite: Hinweis mit Link „Arbeitsplatz einrichten“ (Zertifikat und Servername je PC), für den Fall, dass der Browser „Nicht sicher“ meldet oder die Adresse nicht öffnet.

## 0.19.6-beta.1

- T2med-Prüfung: Statt „antwortet nicht wie ein FHIR-Server“ nennt die Meldung jetzt den HTTP-Status und die wahrscheinliche Ursache (Schlüssel abgelehnt, Pfad falsch, Adresse zeigt nicht auf die FHIR-Schnittstelle). Nicht an einer echten T2med-Installation geprüft.

## 0.19.5-beta.1

- Updates: Beim Anhalten und Neustarten der Basis zeigte nginx kurz „502 Bad Gateway“. Stattdessen erscheint jetzt eine Seite „Einen Moment bitte“, die sich alle 3 Sekunden selbst neu lädt, bis die Suite wieder antwortet (gilt auch für die Modulpfade). Nicht auf einer echten VM geprüft; nginx-Syntax läuft erst im CI-Integrationstest gegen echtes nginx.

## 0.19.4-beta.1

- Drucker: Die Seite trennt jetzt „Drucker“ (echte Drucker und Bondrucker) von „Virtuelle Drucker“ (von Modulen angelegt, mit dem Knopf zum Abgleichen).
- Drucker einrichten: Namen wie `Drucker.local` (mDNS) löst der Server nun selbst in eine IP-Adresse auf (avahi-utils wird vom Installer mitinstalliert); gelingt das nicht, nennt die Meldung klar den Weg über die IP-Adresse statt „Temporary failure in name resolution“. Nicht an echten Druckern geprüft.

## 0.19.3-beta.1

- Verbindungen → T2med: Selbstsignierte Zertifikate lassen sich jetzt im Webinterface übernehmen. „Zertifikat des Servers abrufen“ holt das Zertifikat von T2med und zeigt den SHA-256-Fingerabdruck; nach dem Vergleich (z. B. im Browser unter „Zertifikat anzeigen“) hinterlegt „Übernehmen“ es fest (Pinning). Die Verbindung prüft dann nur noch diesen Fingerabdruck, auch wenn das Zertifikat selbstsigniert ist oder nicht auf den Servernamen lautet. Bei einem Zertifikatsfehler weist die Meldung auf diesen Weg hin.
- Nicht an einer echten T2med-Installation geprüft, nur gegen einen lokalen Testserver mit eigenem Zertifikat.

## 0.19.2-beta.1

- **Beta-Kanal automatisch:** Der Zweig `beta` veröffentlicht Vorabversionen selbst (`.github/workflows/beta.yml`), `main` nur noch mit Tag.
  Die Basis prüft stündlich nach Updates (bisher täglich); Module werden stündlich geprüft und nachts (02–05 Uhr) selbst installiert,
  nach einem Basis-Update sofort.
- Nur die Abläufe in den Workflows sind nicht auf GitHub erprobt, bis der erste Lauf auf `beta` grün war.

## 0.19.1

- `web.einstellungen = "/"` ist erlaubt (Einstellungsseite auf der Startseite des Moduls). Das Modul Terminzettel 1.0.0 liegt mit im Release.

## 0.19.0

- **Drucker zentral zuordnen:** Verwaltung → Drucker hat den Abschnitt „Wofür welcher Drucker?“ (Praxisdrucker A4, Bondrucker).
  Module bekommen die Zuordnung mit jeder Anfrage (`KienzleModul::druckerRollen()`, `X-Kienzle-Drucker`) und fragen nicht mehr selbst.
- **Einstellungen in der Seitenleiste:** Module können mit `web.einstellungen` (module.toml) eine Einstellungsseite angeben;
  Modul-Admins sehen sie unter „Einstellungen“ in der Seitenleiste.
- Wer ein Modul über die Weboberfläche installiert, wird beim nächsten Aufruf dessen Admin (einmalig).
- Nur mit nachgestelltem nginx/PHP geprüft, nicht auf einer echten VM.

## 0.18.0

- **Module aktualisieren sich selbst:** Die tägliche Prüfung (04:20, `kienzle-module pruefen`) installiert neuere Modulversionen
  von GitHub und aus der Basis automatisch. Ein Modul, das gerade beschäftigt ist (z. B. laufende Zahlung), wird übersprungen
  und am nächsten Tag erneut versucht; scheitert ein Update, springt die Basis wie bisher zurück. Das Ergebnis steht unter
  Verwaltung → Module. Abschaltbar ebendort („Automatische Updates ausschalten“).
- Nur mit nachgestellten Modulen geprüft, nicht auf einer echten VM.

## 0.17.0

- **Praxisdaten zentral:** Unter Verwaltung → Server und Name stehen jetzt neben dem Praxisnamen auch Anschrift und Kontakt
  (für Rechnungen und Belege). Die Module bekommen sie mit jeder Anfrage (`KienzleModul::praxis()`, Kopfzeile `X-Kienzle-Praxis`).
- **Seitenleiste:** Jedes installierte Modul, für das der Benutzer Zugang hat, erscheint unter „Anwendungen“ (z. B. „Kasse“).
- Nur mit nachgestelltem nginx/PHP geprüft, nicht auf einer echten VM.

## 0.16.1

- **Drucker anlegen:** Die Meldung „Der Druckdienst (CUPS) läuft nicht“ kam auch, wenn der *Drucker* die automatische
  Einrichtung ablehnte („Unable to query printer: Connection refused“). Jetzt steht dort, dass IPP Everywhere/AirPrint am
  Drucker fehlt. Vorher startet die Basis CUPS, falls er im Leerlauf beendet war. Für A4-Drucker probiert sie danach
  `ipps://…/ipp/print` und `ipp://…/ipp` und zuletzt, wenn Port 9100 offen ist, einen allgemeinen PCL- bzw. PostScript-Treiber.
- Nicht mit echten Druckern geprüft (Brother, HP …); nur mit nachgestelltem CUPS.

## 0.16.0

- **Module über das Webinterface installieren** (Verwaltung → Module): installieren, aktualisieren und entfernen, ohne Konsole.
  Quellen: mit der Basis mitgelieferte Module (im Release unter `modules/`, ohne Beispielmodul) und GitHub-Releases
  `<modul>-v<version>` (Prüfung wie bei der Basis: Manifest, SHA-256 jeder Datei, Signatur je nach Einstellung).
  Neuer root-Dienst `kienzle-module` (Anfragedatei, `.path`-Einheit, täglicher Timer für das Angebot):
  Pakete aus `[system] packages`, Systembenutzer `ks-<id>`, Datenordner 0700, Socket-Ordner, Versionsordner
  `/opt/kienzle/<id>/releases/<version>/<id>` mit Verweis `current`, eigene php-fpm-Instanz je FastCGI-Modul
  (`kienzle-<id>-php.service`, gehärtet, darf ins Netz, schreibt nur in eigene Ordner), Haken als `ks-<id>`,
  Gesundheitsprüfung. Beim Aktualisieren: Sperre bei „beschäftigt“, Daten-Schnappschuss, Rücksprung bei Fehler.
  Entfernen behält die Daten, außer der Admin wählt „Auch alle Daten löschen“.
  An der Konsole: `sudo kienzle-module liste|installieren <id>|entfernen <id>`.
- `kienzle-web module`: Modulverzeichnis aus den installierten Modulen; der Installer nutzt es bei jedem Lauf.
- **Arbeitsplatz-Starter** (`[web] starter = true`, höchstens ein Modul): `POST https://<server>/api.php` geht ohne
  Anmeldung an dieses Modul (nur POST, 64 KiB); der Starter weist sich mit seinem Schlüssel aus. Den einmaligen
  Startlink `https://<server>/#launch=…` gibt die Basis nach der Anmeldung an das Modul weiter (core.js).
- Release-Workflow und `scripts/release-bauen` bauen auch Modul-Releases (Tag `<modul>-v<version>`).
- Mitgeliefert: Modul **Kasse** (`sumup` 2.0.1, siehe `modules/sumup/RELEASE.md`).

Nicht auf echtem Ubuntu 26.04 geprüft: Installation eines Moduls über die Seite (apt, useradd, systemd, php-fpm
des Moduls, AppArmor), Starter 1.4.1 gegen `/api.php`, Weitergabe des Startlinks nach der Anmeldung im Browser.

## 0.15.0

- **Signaturprüfung der Updates vorerst optional** (Entscheidung vom 22.11.2026): Vorgabe ist „ohne Signaturprüfung“;
  „nur im Beta-Kanal ohne Signatur“ und „immer prüfen“ bleiben wählbar. Manifest und SHA-256 jeder Datei werden weiter
  geprüft, eine vorhandene, aber falsche Signatur wird weiter abgelehnt. Im Überblick ist die Signaturprüfung ein
  optionaler Hinweis statt eines offenen Punkts. Wer „immer prüfen“ gewählt hat, behält das.

## 0.14.1

- **Releases über GitHub Actions:** Ein Tag `core-v<version>` prüft die Version, führt alle Tests aus, baut Archiv und
  Manifest und veröffentlicht das Release. Signieren bleibt offline beim Herausgeber; die `.sig` wird danach hochgeladen
  (`docs/RELEASE-ABLAUF.md`). Bis dahin nur mit abgeschalteter Signaturprüfung installierbar.
- Erstes Release für das Update-Panel; davor gab es nur Commits, deshalb fand die Test-VM keine neue Version.

## 0.14.0

Neue Gestaltung nach Entwurf B (Rückmeldung von der Test-VM): Farben, Schrift, Karten und Einrichtungsliste wie im
Sumup-Zweig `rechnungseingang`.

- **Seitenleiste** mit gegliedertem Menü: Einrichten (Überblick, Server und Name, Arbeitsplätze), Praxis (Benutzer,
  Drucker, Verbindungen, Dienste), Betrieb (Sicherung, Updates, Firewall, Zugang, Protokoll); Zähler für offene Punkte,
  Sicherungshinweise und neue Versionen. Auf dem Telefon wird sie zur Leiste oben.
- **Karten:** Jeder Abschnitt einer Seite steht in einer Karte; Knöpfe stehen links in Reihen statt verstreut.
- **Überblick:** Fortschritt („x von y Schritten“), Punkte nach Ort gruppiert (In diesem Webfenster · Auf den
  Arbeitsplätzen · Am NAS und im Router) mit ✓/○-Zeichen; Module darunter je in einer Karte.
- **Server und Name einfacher:** Praxisname, ein Feld „Name des Servers“ (Vorgabe „kienzle“) und eine Endung zur Auswahl
  (.praxis.internal, .fritz.box, .local, .lan); die IP-Adresse bleibt automatisch erhalten. Weitere Namen und die neue
  Zertifizierungsstelle stehen aufgeklappt unter „Fachleute“. Danach-Schritte mit Anleitung.
- **Neue Seite „Arbeitsplätze einrichten“** (`/hilfe/arbeitsplatz`, auch ohne Anmeldung): Zertifikat herunterladen,
  Fingerabdruck, Anleitung für Windows (auch PowerShell), Mac, iPhone/iPad, Android, Firefox; Servername über den Router
  oder die hosts-Datei. Neuer Punkt im Überblick „Servername auf den Arbeitsplätzen bekannt“.

## 0.13.0

- **Uhrzeit des Servers** (Wunsch nach dem Test auf der VM): Der Installer schaltet die Zeitsynchronisation ein, stellt
  die Zeitzone auf Europe/Berlin (wenn noch UTC) und meldet, ob die Uhr synchronisiert ist.
- **Falsche Server-Uhr erkennen und stellen:** Passt ein Code der Authenticator-App (Einrichtung oder Anmeldung) zu einer
  anderen Uhrzeit innerhalb von 24 Stunden, nennt die Suite die Abweichung und bietet „Uhrzeit des Servers korrigieren“
  an. Die Abweichung kommt nur aus dem Code (nicht aus einer Eingabe), gilt einmal und 5 Minuten; gestellt wird über den
  root-Dienst `kienzle-servername` (`timedatectl`), protokolliert.
- Nach einem falschen Code bei der Einrichtung bleibt der Schlüssel derselbe – nicht neu scannen.
- php-fpm mit Zeitzone Europe/Berlin (Uhrzeiten auf den Seiten).

## 0.12.3

- **Formulare im echten Browser abgelehnt** („Anfrage von einer fremden Seite“, gefunden auf der Test-VM): Mit
  `Referrer-Policy: no-referrer` schicken Browser bei Formularen `Origin: null`. Jetzt `same-origin` (keine Adressen an
  fremde Seiten, eigene Herkunft bleibt), und `Origin: null` gilt nur zusammen mit `Sec-Fetch-Site: same-origin`.
  Die Tests liefen bisher nur mit gesetzter Herkunft; jetzt auch mit `null`.

## 0.12.2

- **Aufruf über die IP-Adresse ging nicht** (gefunden bei der ersten Installation auf der Test-VM): Browser schicken bei
  IP-Adressen kein SNI, und `ssl_reject_handshake` im Standard-Server brach die Verbindung ab. Der Standard-Server
  antwortet jetzt mit 421 auf unbekannte Namen; nginx wählt den Server über die Kopfzeile Host.
- Prüfung nach Installation und Update mit `curl --connect-to` statt `--resolve` (ging bei einer IP als erstem Namen nicht
  über 127.0.0.1, `/_health` lehnte dann ab).
- Ende-zu-Ende-Prüfung: Aufruf über eine IP ohne SNI, fremder Name mit 421.

## 0.12.1

- **Zertifizierungsstelle erlaubt interne Namensräume:** Neben den Namen bei der Installation auch `*.internal`, `*.local`,
  `*.lan`, `*.home.arpa`, `*.intranet`, `*.localdomain`, `*.fritz.box`, `*.corp`, `*.home`, `*.praxis` (und private IPs).
  So lässt sich der endgültige Name nach der einfachen Installation unter Verwaltung → Server festlegen, ohne die
  Zertifizierungsstelle zu tauschen. Gefunden von der Ende-zu-Ende-Prüfung (die Namensbeschränkung lehnte neue Namen ab).
- Namen außerhalb davon werden abgelehnt, außer ein Admin kreuzt „neue Zertifizierungsstelle“ an
  (`kienzle-zertifikat neue-ca`, alte bleibt als Kopie; alle Arbeitsplätze müssen sie neu einspielen).
- Gilt für neu angelegte Zertifizierungsstellen. Bestehende Test-VMs: bei Bedarf neu installieren.

## 0.12.0

- **Einfache Erstinstallation:** `sudo bash installer/install.sh` ohne Angaben. Der Installer nimmt die IPv4-Adressen und
  den Rechnernamen der VM (IP zuerst, damit der Einrichtungslink sofort funktioniert).
- **Verwaltung → Server:** Servernamen und Praxisname im Webinterface festlegen. Der root-Dienst `kienzle-servername`
  schreibt `core.json`, stellt das Server-Zertifikat für die neuen Namen aus (Zertifizierungsstelle bleibt) und schreibt
  nginx neu; lehnt nginx ab, kommt der vorige Stand zurück. An der Konsole: `sudo kienzle-servername setzen NAME …`.
  Hinweise zu Passkeys (an den ersten Namen gebunden) und zur Adresse der Anmeldung für Dienste. Punkt „Servername
  festgelegt“ im Einrichtungs-Überblick.
- `kienzle-web neu`: nginx neu schreiben und das Modulverzeichnis behalten. Der Installer nutzt das; ein zweiter Lauf
  leert das Modulverzeichnis nicht mehr.
- Virtuelle IPP-Drucker: `avahi-daemon` wird mitinstalliert (`ippeveprinter` braucht DNS-SD), Start ohne laufendes
  systemd erkannt wie `sd_booted`.

Nicht geprüft: Namensänderung auf einer echten VM mit systemd; automatische Namen bei mehreren Netzwerkkarten.

## 0.11.2

- **Release-Schlüssel des Herausgebers eingetragen** (`installer/release-keys/`): Hauptschlüssel `kienzle-release-2026`
  (`06dcb35f70c31d6f…`) und Reserve `kienzle-reserve-2026` (`ddacb5541655b3aa…`); volle Fingerabdrücke in `README.md`. Ab dieser Version
  nehmen neu installierte Server signierte Releases an.

## 0.11.1

- **Domänenbeitritt (Active Directory) wieder entfernt** (Entscheidung vom 22.11.2026). Unter Verwaltung → Drucker →
  Windows-Netz bleibt die wählbare Arbeitsgruppe; Paket `winbind` wird nicht mehr installiert.
- Privater SSH-Schlüssel auf dem Schlüsselblatt bestätigt (Frage 22).

## 0.11.0

Meilenstein 9 (`docs/PLAN.md`): Basis als OpenID-Connect-Anbieter für Dienste mit eigener Anmeldung.

- **Verwaltung → Dienste:** Dienst eintragen (Name, Weiterleitungsadressen, Adressen nach dem Abmelden, wer darf sich
  anmelden: alle, nur Admins oder nur mit Zugang zu einem Modul; vertraulich mit Geheimnis oder öffentlich mit PKCE).
  Client-ID und Geheimnis werden einmal angezeigt; Geheimnis erneuern, Dienst entfernen; alles protokolliert.
- **Ablauf:** Authorization Code mit PKCE (S256), Anmeldung mit Passwort+OTP oder Passkey wie bei den Modulen, Rückkehr
  zum Dienst nach der Anmeldung; ID-Token ES256 (Signaturschlüssel P-256, mit dem Schlüssel der Basis verschlüsselt in
  der Datenbank), Userinfo mit Zugangsmarke (1 Stunde), Abmelden mit Rücksprung nur an eingetragene Adressen.
- Gespeichert werden nur SHA-256 von Codes, Zugangsmarken und Geheimnissen; Codes einmalig und 60 Sekunden gültig, auch bei
  Fehlversuchen verbraucht. Gesperrte Benutzer verlieren sofort den Zugang (auch über Userinfo).
- Datenbank Version 2 (neue Tabellen `oidc_*`, Übernahme automatisch). Pfade `/oidc`, `/bestaetigen`, `/ca.crt` für die Basis reserviert.
- Tests: Ablauf über den nachgebauten Browser mit Signaturprüfung, Fehlerfälle (fremde Weiterleitung, Implicit Flow,
  PKCE plain/falsch, Code doppelt/abgelaufen, falsches Geheimnis), Zugang je Dienst, Abmelden, Verwaltung; Ende-zu-Ende
  Discovery, JWKS und Token über nginx.

Nicht geprüft: Anmeldung echter Dienste (z. B. Telefonanlage, Synology DSM), die dem Zertifikat der Suite vertrauen müssen.

## 0.10.0

Umsetzung der Antworten vom 22.11.2026, Teil 2: Drucker.

- **Druckaufträge** auf der Seite Drucker: offene Aufträge aller Warteschlangen (Nummer, Drucker, Benutzer, Größe, Zeit; ohne
  Titel), einzeln oder je Drucker abbrechen (protokolliert).
- **Windows-Netz wählbar:** Arbeitsgruppe frei, oder **Domänenbeitritt** (Active Directory, `net ads join` mit einem
  Domänen-Admin; das Passwort geht nur über die Umgebung an `net` und wird nicht gespeichert), Verlassen der Domäne.
  `smb.conf` bindet dafür `/etc/samba/kienzle-netz.conf` ein; `winbind` läuft nur im Domänenbetrieb.
- **Virtuelle Drucker als IPP Everywhere** (`[[printers]] command`, empfohlen): Die Basis startet je Drucker
  `ippeveprinter` als systemd-Dienst **als Modul-Benutzer** und nur auf localhost (Ports 47100–47199); CUPS-Warteschlange
  „everywhere“ davor, Freigabe wie bisher. Das Programm des Moduls bekommt jeden Auftrag als Datei. Keine PPD, kein
  Backend mit Rechten des Benutzers `lp`.
- **Virtuelle Drucker ohne Backend** (`ppd` ohne `backend`): Warteschlange mit dem Backend `kienzle-leer` der Basis
  (die Filter des Moduls erledigen die Arbeit, die Ausgabe wird verworfen).
- `module.toml`: `command`, `formats`; `ppd` nur noch für die ältere Art. Beispielmodul 0.2.0 mit einem IPP-Everywhere-Drucker.
- Installer: Pakete `cups-ipp-utils`, `winbind`; Backend `kienzle-leer`.

Nicht geprüft: Domänenbeitritt an einem echten Active Directory, Drucken von Windows-Domänenrechnern, ippeveprinter unter
systemd (im Container direkt gestartet).

## 0.9.0

Umsetzung der Antworten vom 22.11.2026 (`docs/OFFENE-FRAGEN.md`), Teil 1: Sicherung, E-Mail, Export.

- **Testnachricht** (Verwaltung → Verbindungen → E-Mail): echte Nachricht an eine eingegebene Adresse.
- **E-Mail bei Fehlern der Sicherung:** bis zu 5 Empfänger; verschickt über die zentrale E-Mail-Verbindung, wenn
  Sicherung, Prüfung oder Probe-Wiederherstellung fehlschlagen. Ergebnis des Versands auf der Seite Sicherung.
- **Zeitplan der Sicherung wählbar:** täglich, wöchentlich (Wochentag) oder monatlich (Tag 1–28), mit Uhrzeit
  (systemd-Timer mit Ergänzungsdatei). Aufräumen und Prüfen höchstens wöchentlich, Lesen und Probe-Wiederherstellung
  höchstens monatlich, jeweils nach Alter statt nach Wochentag. Die Warnung „zu alt“ richtet sich nach dem Zeitplan.
- **Schlüsselblatt für den Admin** (bisher Wiederherstellungsblatt): zusätzlich der private SSH-Schlüssel für das NAS
  (Text und QR-Code), dessen öffentlicher Teil, Fingerabdruck des NAS und der Zertifizierungsstelle. Jederzeit neu
  erzeugbar; nach „gedruckt“ wird es gelöscht. `install.sh --wiederherstellen` fragt nach dem SSH-Schlüssel vom Blatt
  (Datei), dann muss am NAS nichts geändert werden.
- **Export der Einstellungen mit Benutzerkonten** (Vorgabe an): stimmiger Stand der Datenbank der Basis (Benutzer, Rechte,
  Authenticator-Apps, Passkeys); beim Einspielen geprüft (`PRAGMA integrity_check`) und eingesetzt.
- Google-Sprachausgabe nur für Ansagen festgehalten (`docs/ARCHITEKTUR.md`).

Nicht geprüft: Versand über einen echten SMTP-Server, geänderter Timer unter systemd, QR-Code des SSH-Schlüssels mit einem
echten Lesegerät, Wiederherstellung mit dem Schlüssel vom Blatt auf einer frischen VM.

## 0.8.1

- `cupsd.conf`: Die Vorlage aus 0.7.0 beschränkte alle IPP-Abfragen auf @SYSTEM. Damit sahen Module (und Arbeitsplätze)
  keine Drucker und konnten nicht drucken. Jetzt wie in der Vorgabe von CUPS: Einrichten und Steuern der Drucker nur
  @SYSTEM und nur am Server, Abfragen und Drucken für alle. Gefunden von der Ende-zu-Ende-Prüfung mit echtem cupsd.
- `installer/autoinstall.yaml`: normales Ubuntu Server statt „minimized“ (Werkzeuge für die Fehlersuche bleiben).

## 0.8.0

Meilenstein 8 aus `docs/PLAN.md`: Druckerverwaltung in der Basis. Damit ist Schritt 1 (Basis) vollständig.

- **Verwaltung → Drucker:** Netzwerk und USB durchsuchen (`lpinfo`), Bondrucker (TM-m10, TM-m30III, allgemein ESC/POS) als RAW
  über `socket://…:9100`, A4-Drucker über IPP Everywhere, von Hand oder aus der Suche; Testseite (Bon bzw. PDF);
  Freigabe je Drucker für Windows (Samba) und/oder macOS (IPP); Entfernen nur von Druckern der Suite.
- **root-Dienst `kienzle-drucker`** (`.path`, Timer alle 5 Minuten für die Liste): einziger Aufrufer von `lpadmin`; weder
  ks-core noch ein Modul ist in der Gruppe `lpadmin`.
- **Virtuelle Drucker der Module** aus `[[printers]]`: Backend (root, 0755) und PPD (0644) aus dem Programmordner,
  Warteschlange mit Kennung der Suite, Freigaben laut `share`; `kienzle-web schreiben` gleicht nach jeder Änderung der
  Module ab und entfernt Warteschlangen, Backends und PPDs entfernter Module. Symbolische Verweise werden abgelehnt.
- **Samba gibt nur markierte Drucker frei:** `smb.conf` lädt keine Drucker mehr selbst (`load printers = no`), sondern
  bindet die erzeugte `/etc/samba/kienzle-drucker.conf` ein.
- **Für Module:** `KienzleModul::drucker()` (Auswahlliste) und `drucken()` (lp als Modul-Benutzer, geprüfte Optionen,
  Auftragsnummer) in `core/php/modul/Kienzle.php`; `docs/MODUL-SCHNITTSTELLE.md`, Abschnitt Drucken.
- Übernommen aus der Beta: `src/PrinterAdmin.php` (Druckerarten, Suche, URI-Prüfung, nur eigene entfernen, Fehlertexte),
  `src/Cups.php`/`src/OfficePrinter.php` (lp mit Auswertung der Auftragsnummer), `tests/printer-admin.php` als Muster.
- Tests: 7 Python-Tests mit nachgebautem CUPS, 3 PHP-Tests, Ende-zu-Ende im Container mit echtem cupsd: Bondrucker
  anlegen und entfernen, Samba-Freigabe per `testparm`, virtueller Drucker des Beispielmoduls anlegen, als Modul drucken,
  nach Entfernen des Moduls wieder weg.

Nicht geprüft: echte Bondrucker und A4-Drucker, Suche im echten Netz, Drucken von Windows über Samba und von macOS über IPP
(nur Test-VM), CUPS unter systemd mit AppArmor.

## 0.7.0

Meilenstein 7 aus `docs/PLAN.md`: Installer für Ubuntu Server 26.04.

- **CUPS und Samba als Druckserver** aus festen Vorlagen (`installer/vorlagen/cupsd.conf`, `smb.conf`): vor dem Übernehmen
  geprüft (`cupsd -t`, `testparm`), Original einmalig nach `/etc/kienzle/original/`, startet der Dienst nicht, kommt die
  vorige Datei zurück (Vorgehen aus `terminzettel/install.py`). CUPS ohne Weboberfläche und Verwaltung nur am Server,
  Samba nur mit `[printers]`, SMB 3, ohne NetBIOS. Erreichbar erst nach Freigabe in der Firewall.
- **Vorabprüfungen** (Kerne, Arbeitsspeicher, Plattenplatz als Hinweis), **automatische Sicherheitsupdates ohne Neustart**
  (aus der Beta, `scripts/install-server.sh`).
- **AppArmor:** `kienzle-web schreiben` ergänzt `/etc/apparmor.d/local/gs` bzw. `qpdf` in einem markierten Abschnitt um die
  Datenordner der Module, die das in `hooks.apparmor` anmelden; andere Zeilen bleiben (aus der Beta, Zeilen 41–51).
- **Einrichtungs-Überblick** (Verwaltung → Einrichtung): Punkte der Basis (Admins mit OTP, Vertretung, Wiederherstellungscodes,
  Zertifizierungsstelle auf den Arbeitsplätzen, Firewall, Signaturprüfung, Updates, Netzwerkspeicher, Sicherung, Blatt,
  NAS-Schnappschüsse, Probe), nicht prüfbare Punkte von Hand bestätigen; darunter die Überblicke der Module. Die Haken
  `[setup] overview` sammelt der root-Dienst `kienzle-ueberblick` als Modul-Benutzer ein (Timer alle 15 Minuten, „neu prüfen“),
  geprüft nach Format und Links.
- Installer-Optionen `--admin-reset NAME`, `--kanal stabil|beta`; `installer/autoinstall.yaml` für die Standard-ISO;
  Anleitung `docs/INSTALLATION.md`.
- Tests: Vorlagen (nur Drucker in Samba, CUPS-Verwaltung nur lokal, `open_basedir`, autoinstall), AppArmor-Abschnitt,
  Einsammeln der Überblicke, Seite Einrichtung; Ende-zu-Ende im Container mit echtem CUPS/Samba-Paket und `testparm`.

Nicht geprüft: Start von CUPS und smbd unter systemd (nur Test-VM), Drucken von Windows und macOS, autoinstall mit der
echten ISO, AppArmor auf echtem Ubuntu 26.04 (im Container gibt es keine Profile).

## 0.6.1

- **Einstellungen exportieren** (Verwaltung → Sicherung): alle Einstellungen der Basis (`/etc/kienzle`: Zertifizierungsstelle,
  Schlüssel, Verbindungen, Firewall, Updates) und der Module (neu: `[backup] settings` in `module.toml`) in einer Datei,
  verschlüsselt mit einem frei gewählten Passwort (mindestens 12 Zeichen): Schlüssel per Argon2id (4 Durchläufe, 256 MiB),
  Daten mit XChaCha20-Poly1305 (libsodium secretstream, jeder Block authentisiert). Das Passwort der Datensicherung nur auf Wunsch.
  Die Datei liegt 24 Stunden zum Herunterladen bereit (Download protokolliert), dann wird sie gelöscht.
  Einspielen an der Konsole: `sudo kienzle-sicherung einstellungen-pruefen DATEI ORDNER` (zur Ansicht) bzw.
  `einstellungen-einspielen DATEI`; nur Pfade unter `/etc/kienzle` und die angemeldeten Einstellungen der Module, Eigentümer nach Namen.
- **Signaturprüfung der Updates wählbar** (Verwaltung → Updates): „Immer prüfen“ (Vorgabe), „im Beta-Kanal auch unsignierte
  Versionen“ oder „ohne Signaturprüfung – alle Versionen“. Auch ohne Prüfung bleiben Manifest und SHA-256 jeder Datei Pflicht,
  und eine vorhandene, aber falsche Signatur wird abgelehnt. Die Wahl steht im Protokoll.
- php-fpm: `open_basedir` mit einzelnen Einheiten statt einer Vorsilbe (PHP kennt keine Vorsilben; CI-Fehler von 0.6.0).
- Neues Hilfsprogramm `core/bin/kienzle-tresor` (Ver- und Entschlüsseln).

Nicht geprüft: Einspielen eines Exports auf einer frischen VM; Export mit vielen Modulen.

## 0.6.0

Meilenstein 6 aus `docs/PLAN.md`: verschlüsselte Datensicherung mit restic.

- **Verwaltung → Sicherung:** Ziel wählen (Netzwerkspeicher aus „Verbindungen“ per SFTP oder SMB, restic-REST-Server,
  Ordner auf dem Server), dann einmal das **Wiederherstellungsblatt** drucken. Es enthält das zufällige Passwort
  (40 Zeichen in 8 Fünfergruppen), die Ablage und die Repository-ID. Nach „Blatt ist gedruckt“ wird es vom Server gelöscht;
  das Webinterface kann das Passwort danach nicht mehr lesen (`/etc/kienzle/sicherung/passwort`, root, 0600).
- **Ablauf (Timer 02:30):** täglich sichern; sonntags `forget --prune` (Vorgabe 7/4/12/3, einstellbar) und `check`;
  am ersten Sonntag im Monat `check --read-data-subset 5%` und Probe-Wiederherstellung der Datenbanken mit `PRAGMA integrity_check`.
  „Jetzt sichern“, „Prüfen“ und „Probe-Wiederherstellung“ auch von Hand.
- **Inhalt:** Stand der Datenbank der Basis per `VACUUM INTO`, `/etc/kienzle` (Zertifizierungsstelle, Schlüssel, Verbindungen),
  `/var/lib/kienzle/core`, der SSH-Schlüssel des Netzwerkspeichers und die `[backup] paths` der Module (vorher deren
  Schnappschuss-Haken als Modulbenutzer). Nicht gesichert: Programme, das Sicherungspasswort, das Blatt.
- **SMB nur während der Sicherung eingehängt** (`mount.cifs`, SMB 3.1.1 mit Verschlüsselung, Zugangsdatei 0600 im
  privaten Arbeitsordner), SFTP mit eigenem Schlüssel und festem Serverschlüssel.
- **Wiederherstellen:** Basis oder ein Modul auf den Stand einer Sicherung (Dienste anhalten, Daten ersetzen, Eigentümer
  setzen, starten), protokolliert. Nach Totalausfall: `sudo bash installer/install.sh --wiederherstellen` auf einer neuen VM
  fragt Ablage und Passwort ab und holt alles zurück (gleiche Zertifizierungsstelle, gleiche Benutzer).
- **Warnungen** in der Navigation: keine Sicherung seit 36 Stunden, Prüfung oder Probe fehlgeschlagen, Blatt nicht
  gedruckt, schreibgeschützte NAS-Schnappschüsse nicht bestätigt.
- Vor jedem Update eine Sicherung, falls eingerichtet (Fehler halten das Update nicht auf, stehen aber im Protokoll).
- root-Dienst `kienzle-sicherung` (`.path` für Anfragen, `.timer` für den täglichen Lauf); Installer bringt `restic` und `cifs-utils` mit.
- Übernommen aus Kienzlezeit (`kienzlezeit-backup-und-restore.sh`): geprüfte Wiederherstellung, zeitgesteuerter Ablauf,
  SFTP/SMB-Anbindung (über M5).
- Tests: 13 Python-Tests (in GitHub Actions mit echtem restic, lokal mit nachgebautem), 3 PHP-Tests, Ende-zu-Ende im
  Container mit echtem restic: einrichten, Blatt, sichern, Probe, Prüfung mit Lesen, Wiederherstellen der Basis.

**Fehlerbehebung aus M3–M5:** php-fpm durfte wegen `open_basedir` die Statusdateien der root-Dienste, deren Einheiten
und `qrencode`/`ip`/`ss` nicht lesen. Auf einem echten Server zeigten Firewall, Updates und Verbindungen deshalb „Dienst nicht
eingerichtet“, und der QR-Code für die OTP-Einrichtung fehlte. Jetzt sind genau diese Pfade lesbar; die Ende-zu-Ende-Prüfung deckt das ab.

Abweichend vom Plan: ein gemeinsamer Schnappschuss mit Tag `kienzle` statt Tags je Teil (Wiederherstellung je Teil über
die Pfade); SFTP- und REST-Server im CI-Container noch nicht.
Nicht geprüft: echtes NAS über SFTP und SMB (`mount.cifs` braucht Kernel-Rechte), REST-Server im Nur-Anfügen-Modus,
`--wiederherstellen` auf einer frischen Ubuntu-26.04-VM, Schnappschuss-Haken echter Module.

## 0.5.0

Meilenstein 5 aus `docs/PLAN.md`: Netzwerkspeicher und zentrale Verbindungen.

- **Verwaltung → Verbindungen:** T2med (FHIR-Adresse, erlaubte Start-Adressen, API-Schlüssel, Zertifikat, Pinning), E-Mail
  (SMTP), Ziele auf dem Netzwerkspeicher (SMB oder SFTP), je mit „Verbindung prüfen“, dazu „Wer nutzt was“.
- **Geheimnisse bleiben root-eigen** (`/etc/kienzle/verbindungen/konfiguration.json`, 0600). Das Webinterface sieht sie nach dem
  Speichern nie wieder; ein leeres Passwortfeld heißt „unverändert“.
- **Verteilung nur an anmeldende Module** (`[[connections]]`): `/etc/kienzle/verbindungen/module/<id>.json`, nur für `ks-<id>`
  lesbar. Jedes Modul bekommt einen eigenen Schlüssel für seine eigenen Geheimnisse.
- **Netzwerkspeicher ohne Mount:** Dienst `ks-ablage` überträgt Aufträge der Module per `smbclient` bzw. `sftp`, als `.part`,
  liest zurück, vergleicht SHA-256, benennt dann um; Wiederholung alle 5 Minuten, Aufgabe nach zwei Tagen.
  SFTP nur mit eigenem SSH-Schlüssel und bestätigtem Serverschlüssel (Fingerabdruck), nie mit Passwort.
- **Prüfungen:** T2med über `/metadata` (CapabilityStatement), mit eigenem Zertifikat bzw. Pinning; E-Mail nur Anmeldung, ohne
  Versand; NAS mit Testdatei (schreiben, zurücklesen, löschen).
- **Hilfsdatei für PHP-Module** `core/php/modul/Kienzle.php`: Benutzer und Rechte, CSRF, Bestätigung, Verbindungen, Ablage,
  eigene Geheimnisse (`docs/MODUL-SCHNITTSTELLE.md`).
- root-Dienst `kienzle-verbindungen` (`.path`), Dienst `kienzle-ablage` mit Timer; Installer legt `ks-ablage` mit SSH-Schlüssel an.
- Übernommen: Pfad- und Zeichenprüfung, SFTP-/SMB-Aufrufe und geprüftes Hochladen aus Kienzlezeit
  (`kienzlezeit-backup-und-restore.sh`), Zugangsdatei und NT_STATUS-Auswertung aus der Beta (`src/InvoiceExport.php`),
  Prüfung der FHIR-Adressen und Pinning aus der Beta (`src/Config.php`, `src/HttpClient.php`).
- Tests: 17 Python-Tests mit nachgebautem NAS und echtem HTTPS-Server, 4 PHP-Tests, Ende-zu-Ende-Prüfung der Dateirechte.

Nicht geprüft: echtes NAS (Synology/QNAP) über SMB und SFTP, echter T2med-Server, echter SMTP-Server.

## 0.4.1

- `scripts/release-bauen` bricht ab, wenn der git-Status nicht lesbar ist (bisher galt das als „alles eingecheckt“).
- GitHub Actions: git im Container für den Arbeitsordner freigegeben.

## 0.4.0

Meilenstein 4 aus `docs/PLAN.md`: Updater mit signierten Releases, Versionsordnern und Rücksprung.

- **Verwaltung → Updates:** installierte Version, verfügbare Versionen mit Notizen, Kanal stabil/beta, „Jetzt nach Updates
  sehen“, Installieren, Rücksprung von Hand auf eine aufbewahrte Version. Hinweis im Menü bei neuer Version.
- **Signierte Releases:** eigener Ed25519-Schlüssel (OpenSSL), keine externe Stelle. Geprüft werden Signatur, Manifest,
  Archiv und jede Datei; nur neuere Versionen; Archiv nur mit normalen Dateien.
- **Ablauf:** Schnappschuss der Daten und Einstellungen, Installer des neuen Releases (Versionsordner, Verweis `current`),
  Prüfung nach dem Start über `/_health` mit der neuen Version, sonst Rücksprung samt Daten. Unterbrochene Aktualisierung
  (z. B. Stromausfall) wird beim nächsten Start zurückgenommen. Die letzten 3 Versionen und 5 Schnappschüsse bleiben.
- **Unsignierte Beta-Versionen** nur nach ausdrücklicher Freigabe eines Admins im Beta-Kanal; falsche Signaturen werden
  immer abgelehnt, stabile Versionen brauchen immer eine Signatur.
- **Herausgeber:** `scripts/schluessel-erzeugen`, `scripts/release-bauen` (reproduzierbar, nur eingecheckte Dateien),
  `scripts/release-signieren`; Ablauf in `docs/RELEASE-ABLAUF.md`.
- root-Dienst `kienzle-update` mit `kienzle-update.path`, täglichem `kienzle-update-pruefen.timer` und
  `kienzle-update-start.service`; der Installer legt sich selbst im Versionsordner ab (für den Rücksprung) und kennt
  `--aktualisieren`.
- Übernommen aus der Beta: Anfragedatei, Status und bereinigtes Protokoll, nur HTTPS, Größenbegrenzung, Rücksicherung,
  Sperre während einer Zahlung (jetzt `hooks.busy`) aus `src/Updater.php` und `scripts/self-update.sh`.
- Tests: 26 Python-Tests mit echten Testschlüsseln, nachgebautem Installer und Ordner-Quelle, 4 PHP-Tests.

Nicht geprüft: Update über GitHub auf einer echten VM (es gibt noch keinen Release-Schlüssel und kein veröffentlichtes
Release), Rücksprung mit echtem systemd. Ohne Schlüssel sind Updates auf echten Servern gesperrt, außer unsignierten
Beta-Versionen nach Freigabe.

## 0.3.0

Meilenstein 3 aus `docs/PLAN.md`: Firewall.

- **Verwaltung → Firewall:** freigegebene Netze (Vorschlag: das Netz dieses Geräts), SSH, Drucken über IPP (631) und
  Samba (445), Ports der Module einzeln freischaltbar, eigene Ports.
- **Vorgabe „alles zu“** (policy drop); wahlweise wie in der Beta nur die verwalteten Ports auf die Netze beschränken.
  HTTPS (443) ist immer aus den freigegebenen Netzen offen.
- **Ports der Module** kommen aus `[[firewall]]` der `module.toml`. Der root-Dienst schlägt sie im root-eigenen
  Modulverzeichnis nach; die Anfrage des Webinterfaces nennt nur Kennungen wie `beispiel/1`.
- **Schutz vor Aussperren** (aus der Beta): Das anfragende Gerät muss in einem freigegebenen Netz liegen; ohne Bestätigung
  binnen 2 Minuten stellt der Dienst die vorherigen Regeln wieder her. Bestätigte Regeln werden beim Start vor dem Netz geladen.
- Root-Dienst `kienzle-firewall` (aus `scripts/firewall-apply.py` der Beta): eigene Tabelle `inet kienzle`, Regeln nur aus
  festen Vorlagen, Anfragen nur als echte, kleine Datei von `ks-core`, `nft -c` vor dem Laden.
- systemd: `kienzle-firewall.path`, `kienzle-firewall-anwenden.service`, `kienzle-firewall.service`; Installer richtet sie ein.
- Übernommen aus der Beta: `src/Network.php`, `src/Firewall.php`, `scripts/firewall-apply.py`, `tests/firewall.php`, `tests/firewall-apply.sh`.
- Tests: 12 Python-Tests für den Dienst (nachgebautes nft), Syntaxprüfung mit echtem nft (lokal und in GitHub Actions mit sudo),
  7 PHP-Tests für Seite und Prüfung.

Nicht geprüft: Laden der Regeln im echten Kernel auf Ubuntu 26.04 mit systemd, Aussperrschutz über das Netz (Prüfliste
`docs/VM-TEST.md`, Meilenstein 3).

## 0.2.4

- Stamm-CA 30 Jahre gültig statt 10 (Wunsch der Praxis: Arbeitsplätze nur einmal einrichten). Das Server-Zertifikat
  bleibt bei höchstens 825 Tagen (Vorgabe von macOS/iOS) und wird automatisch erneuert.
- Ende-zu-Ende-Prüfung: Kopfzeilen ohne `\r` vergleichen.

## 0.2.3

- php-fpm der Basis protokolliert ins Systemprotokoll (`journalctl -t kienzle-core-php`) statt nach `/proc/self/fd/2`, das sich als `ks-core` nicht öffnen lässt (gefunden in der Ende-zu-Ende-Prüfung).

## 0.2.2

- nginx: `server_tokens off` nur noch in den `server`-Blöcken. Ubuntu 26.04 setzt es schon in `nginx.conf`; doppelt lehnt nginx die Konfiguration ab (gefunden in der Ende-zu-Ende-Prüfung).

## 0.2.1

- Test der Zertifizierungsstelle unabhängig von der Schreibweise des Zertifikatsnamens (OpenSSL 3.0 und 3.5).

## 0.2.0

Meilenstein 2 aus `docs/PLAN.md`: Anmeldung, Benutzer und Rechte, Admin-OTP, Passkeys, lokale Zertifizierungsstelle.

- **Eine Anmeldung für alle Module:** nginx prüft jede Anfrage an ein Modul bei der Basis (`/_auth/<modul>`) und
  reicht Benutzer, Rolle, Rechte, CSRF-Marke und Zeit der letzten Bestätigung weiter (`docs/MODUL-SCHNITTSTELLE.md`).
  Kopfzeilen vom Browser werden ersetzt, bei FastCGI heißen die Werte `KIENZLE_*`.
- **Konten und Rollen:** beliebig viele Konten; Basis-Admin, Admin je Modul, Mitarbeiter mit Rechten je Modul.
  Ein Basis-Admin sieht Module nicht automatisch. Passwort legt jede Person selbst über einen einmaligen Link fest.
- **Admins nur mit Passwort und OTP** (TOTP nach RFC 6238, geprüft mit den Testwerten der RFC), Code nur einmal gültig,
  10 Wiederherstellungscodes zum Drucken. Admin-Konten werden nur an der Konsole zurückgesetzt (`kienzle-admin`).
- **Passkeys** (WebAuthn, ES256/Ed25519/RS256, nur mit Nutzerprüfung am Gerät): ersetzen Passwort und Code bei der
  Anmeldung und bei Bestätigungen; Admins behalten OTP als Rückfall. Nur über den Servernamen, nicht über IP-Adressen.
- **Sitzungen:** einstellbare Abmeldezeiten, „Gerät merken“ nur aus dem Netz der Anmeldung, heikle Aktionen und die
  Verwaltung verlangen alle 24 Stunden eine erneute Bestätigung. Neuer Sitzungsschlüssel nach jedem Anmeldeschritt.
- **Schutz:** Sperre je Absender mit wachsender Dauer und Gesamtbremse (aus der Beta), CSRF-Marken, Prüfung von Origin und
  Servername, CSP und weitere Schutz-Kopfzeilen, Cookies `Secure; HttpOnly; SameSite=Strict`. Änderungsprotokoll ohne
  Passwörter, Codes oder Patientendaten.
- **Lokale Zertifizierungsstelle** (`kienzle-zertifikat`): ECDSA P-256, Namensbeschränkung auf die eigenen Namen und private
  Netze, Server-Zertifikat 825 Tage, tägliche Prüfung und Erneuerung 60 Tage vor Ablauf; CA unter `/ca.crt`.
- **Dienste:** eigene php-fpm-Instanz als `ks-core` mit systemd-Härtung, Socket-Ordner je Teil (nur Teil und nginx),
  nginx-Konfiguration aus festen Vorlagen (`kienzle-web`), nur Port 443, fremde Servernamen bekommen keine Seite.
- **Installer** (`installer/install.sh`, Grundstock): Pakete, Benutzer, Ordner, Schlüssel, CA, Dienste, Einrichtungslink;
  wiederholbar ohne Verlust von Schlüssel, CA und Daten.
- **Format `module.toml`:** Socket jetzt `unix:/run/kienzle/<id>/web.sock`; neu `web.protocol` (`http`/`fastcgi`) und `web.entry`.
- Aus der Beta übernommen: Sitzungen, Gerät merken, Bestätigung, Passwortregeln, Sperren (`src/Admin.php`), `Throttle`,
  `AuditLog`, `Database`, `Command`, `Problem`, Warten auf die Paketsperre.
- Tests: 110 Python- und 57 PHP-Testfälle, darunter ein nachgebauter Passkey-Authenticator mit echten Schlüsseln;
  Ende-zu-Ende-Prüfung mit echtem nginx und php-fpm im Container `ubuntu:26.04` (`tests/integration/nginx.sh`).

Nicht geprüft: echte Ubuntu-26.04-VM mit systemd (Prüfliste `docs/VM-TEST.md`), echte Passkeys auf Windows, macOS,
iOS und Android, Namensbeschränkung der CA in allen Browsern, QR-Code mit echter Authenticator-App. Die
Ende-zu-Ende-Prüfung läuft erst in GitHub Actions; lokal gab es kein nginx und kein php-fpm.

## 0.1.1

- Neu im Format `module.toml`: `[[connections]]`. Ein Modul meldet an, welche zentrale Verbindung der Basis es nutzt
  (`t2med`, `mail`, `ablage`), wofür (`purpose`) und ob es ohne sie arbeitet (`required`). Nur anmeldende Module
  bekommen die Zugangsdaten. Zugänge, die nur ein Modul nutzt (Letterxpress, SumUp-API, Google), bleiben im Modul.
- Tests für das neue Feld.

Nicht geprüft: Lauf auf echtem Ubuntu 26.04 (lokal Python 3.13).

## 0.1.0

Meilenstein 1 aus `docs/PLAN.md`: Gerüst der Basis und Format der Modul-Beschreibung.

- Ordnerstruktur `core/`, `modules/`, `installer/`, `tests/`; Basis-Version 0.1.0, Modul-Schnittstelle `core_api` 1.
- Format `module.toml` festgelegt (`docs/MODULE-TOML.md`), mit neuen Feldern gegenüber dem ersten Entwurf:
  `hooks.busy`, `hooks.health`, `[setup] overview`, `[[printers]]`, `firewall.scope`.
- Prüfprogramm `core/bin/kienzle-modul-pruefen`: prüft eine `module.toml` streng (unbekannte Schlüssel, Typen,
  Namen, Pfade, Ports, Rechte, Sicherungspfade, Haken), die Dateien im Modulordner (vorhanden, keine Symlinks,
  ausführbar, nicht fremd beschreibbar) und Konflikte zwischen Modulen (Webpfad, Druckername, Ports).
  Ausgabe auf Deutsch, auf Wunsch als JSON.
- Beispielmodul `modules/beispiel` ohne Funktion, nur für Tests.
- Tests: `tests/run-all.sh` (85 Testfälle für das Prüfprogramm), GitHub Actions auch im Container `ubuntu:26.04`.

Nicht geprüft: Lauf auf echtem Ubuntu 26.04. Lokal getestet mit Python 3.13; der Container-Job in GitHub Actions
prüft mit Python aus Ubuntu 26.04.
