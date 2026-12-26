---
titel: Abrechnung auswerten
kurz: Die Statistiken aus T2med je Quartal einlesen und sehen, was sich geändert hat.
gruppe: Team und Praxis
reihe: 155
suche: richtigstellung richtigstellungsmitteilung nachmelden nachmeldung nachreichen abgelehnt chronikerpauschale abgelehnt einschreibung prüfen chroniker gestrichen honorarbescheid bescheid abrechnungsnachweis hävg kvb honorarzusammenstellung auszahlungsquote werte übernehmen pauschale abzug abweichung mengenbegrenzung kürzung obergrenze nachgeholt erfahrung aus bescheiden voraussichtlich dmp ohne termin dmp einladen dmp dokumentation disease management mehraufwand folgedokumentation fachgruppe prüfungsstelle hw0021 hw0024 wirtschaftlichkeitsprüfung auffälligkeit warnung rot gelb psychosomatik 03230 35100 35110 video prüfzeit auswertung statistik abrechnung controlling quartal ebm hzv goä ziffern export csv einlesen vergleich vorjahr arztkontakte 0000 summe auszahlung zuschläge vorhaltepauschale 03040 laborbonus voraussetzungen regelstand regelpakete bundesland hzv-verträge 97009 grundpauschale schätzung datensicherung sicherung automatisch ohne csv zuordnungsdatei t2med-server agent einrichten jetzt lesen alles jetzt lesen doppelt geklickt liest gerade wartet knopf gesperrt noch nicht geprüft patienten hinweise vergessene ziffer gestrichen chroniker hzv ohne kontakt ausblenden ziffern suchen kennzahlen acht quartale diagramm tabelle fallwert euro je patient hzv-anteil chroniker prüfzeit gesprächsvolumen fachgruppe vorher nachher excel pdf beträge ausblenden zuordnung zuordnungsdatei
programm: /auswertung/
symbol: statistik
seiten: /auswertung/uebersicht#uebersicht /auswertung/patienten#patienten /auswertung/patienten/uebersicht#jeregel /auswertung/patienten/suche#ziffernsuche /auswertung/patienten/listen#ziffernsuche /auswertung/patienten/nachmelden#nachmelden /auswertung/patienten/regeln#regeln /auswertung/ziffern?ansicht=vergleich#fachgruppe /auswertung/ziffern?ansicht=grenzen#grenzen /auswertung/einlesen#einlesen /auswertung/bescheide#bescheide /auswertung/sicherung#sicherung /verwaltung/t2med?reiter=auswertung#sicherung /auswertung/zuschlaege#zuschlaege /auswertung/zuschlaege?ansicht=voraussetzungen#voraussetzungen
stand: 26.12.2026
---
Das Modul „Auswertung“ vergleicht die Abrechnungsstatistik eines Quartals mit dem Vorjahr. Es zeigt, welche Ziffern deutlich häufiger oder seltener vorkommen, neu sind oder fehlen. Die Zahlen kommen aus drei Dateien aus T2med oder [nachts von selbst aus der Datensicherung](#sicherung).

## Dateien aus T2med holen {#dateien}
#### Statistik öffnen
Öffnen Sie in T2med „Statistiken“ und wählen Sie „EBM-Ziffern“.

#### Zeitraum einstellen
Stellen Sie genau ein Quartal ein, zum Beispiel 01.07. bis 30.09. Klicken Sie dann auf „Aktualisieren“.

> Achtung: Der Zeitraum steht nicht in der Datei. Praxisherz kann also nicht prüfen, ob er stimmt.

#### Exportieren
Klicken Sie auf „Export“ und speichern Sie die Datei.

#### Wiederholen
Machen Sie dasselbe mit „GOÄ-Ziffern“ und „HZV“. Lassen Sie den Zeitraum gleich.

> Klappt nicht: Heißen die Punkte bei Ihnen etwas anders, suchen Sie in T2med die Statistik der abgerechneten Ziffern. Wichtig ist nur der Export dieser Tabelle.

## Einlesen {#einlesen}
#### Quartal wählen
Klicken Sie in der Auswertung auf [[Einlesen]] und wählen Sie dasselbe Quartal. Vorgeschlagen ist das zuletzt abgeschlossene.

#### Dateien hineinziehen
Ziehen Sie alle drei Dateien zusammen in das Feld. Praxisherz erkennt an der ersten Zeile, welche welche ist.

> Danach: Sie sehen je Datei Art, Zahl der Zeilen und Summe. Gespeichert ist noch nichts.

#### Übernehmen
Stimmt alles, klicken Sie auf [[Übernehmen]]. Mit [[Rückgängig]] nehmen Sie es zurück.

> Tipp: Lesen Sie am Anfang auch das Quartal aus dem Vorjahr ein. Ohne früheres Quartal gibt es keinen Vergleich.

## Zahlen aus der Sicherung, ohne Dateien {#sicherung}
T2med sichert seine Daten jede Nacht. Der Praxisherz-Agent auf dem T2med-Server kann daraus die Zahlen für die Auswertung zählen. An Praxisherz gehen nur Summen: wie oft eine Ziffer vorkam, mit welchem Betrag, wie viele Fälle es waren und wie viele DMP-Dokumentationen verschickt sind. Namen, Diagnosen und Patientennummern bleiben auf dem T2med-Server. Ab Werk ist das ausgeschaltet.

> Achtung: Das ist kein Angebot von T2med. Klären Sie vorher mit Ihrem Betreuer für T2med und Ihrem Datenschutz, ob Sie es nutzen dürfen.

Sie brauchen den Praxisherz-Agent auf dem T2med-Server und die Zuordnung. Sie sagt dem Agent, wo in der Datensicherung was steht. Praxisherz lädt sie vom Hersteller, dafür braucht es eine gültige Lizenz. Haben Sie die Datei schon, laden Sie sie selbst hoch.

#### Einschalten
Öffnen Sie als Admin [Einrichtung → T2med → Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung). Wählen Sie den T2med-Server, lesen Sie die Warnung und klicken Sie auf [[Einschalten]].

#### Zuordnung laden
Auf derselben Seite unter „Zuordnung“ klicken Sie auf [[Zuordnung laden]]. Steht darüber, dass der Agent dort älter ist, aktualisieren Sie ihn zuerst. Der Agent holt sie dann von selbst ab. Das dauert meist unter einer Minute.

#### Oder: Datei selbst hochladen
Haben Sie die Zuordnungsdatei vom Hersteller bekommen (Endung .json), ziehen Sie sie in das Feld darunter oder klicken auf [[Datei auswählen]]. Das geht ohne Lizenzserver. Ist schon eine Zuordnung geladen, steht das Feld unten auf der Karte unter „Datei selbst hochladen“.

> Achtung: Eine hochgeladene Datei ist nicht vom Hersteller unterschrieben. Das Fenster am T2med-Server sagt das deutlich. Vergleichen Sie dort die Prüfsumme mit der in Praxisherz und stimmen Sie nur zu, wenn Sie wissen, woher die Datei kommt.

Es gilt immer nur eine: die zuletzt geladene oder hochgeladene. Welche das ist, steht auf der Karte. Mit [[Hochgeladene Datei entfernen]] nehmen Sie Ihre Datei wieder heraus. Was am T2med-Server schon eingespielt ist, läuft weiter.

#### Ordner und Uhrzeiten prüfen
Darunter steht „Datensicherung auf …“. Der Agent sucht nach dem Einschalten einmal selbst und schlägt vor, was er findet: den Ordner der Sicherungen, das Leseprogramm und die Uhrzeiten, zu denen T2med sichert. Prüfen Sie die Angaben und klicken Sie auf [[Speichern]]. Noch einmal suchen lassen Sie mit [[Am T2med-Server suchen]]. Steht dort schon „gilt“, brauchen Sie nichts zu tun.

#### Am T2med-Server zustimmen
Melden Sie sich am T2med-Server als Administrator an.
**Windows:** Klicken Sie auf das Symbol von Praxisherz neben der Uhr und dann auf „Zuordnung bereit – hier klicken“.
**Linux:** Geben Sie im Terminal ein: `sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-einrichten`
Lesen Sie, was dort steht, und stimmen Sie zu. Zuordnung, Ordner und Leseprogramm bestätigen Sie zusammen. Vorher liest der Agent nichts.

#### Zum ersten Mal lesen
Öffnen Sie Auswertung → Einlesen → [[Zahlen aus T2med]] und klicken Sie auf [[Alles jetzt lesen]]. Das dauert meist ein bis drei Minuten. Je Bereich zeigt eine Zeile, ob er wartet, gerade gelesen wird oder fertig ist.

Solange gelesen wird, ist der Knopf gesperrt. Ein zweiter Klick schadet nicht: Es wird nie doppelt gelesen, auch nicht von zwei Rechnern aus. Mit [[nur diesen Bereich]] lesen Sie einen einzelnen.

> Danach: Der Agent liest jede Nacht von selbst. Rund um die Sicherungszeit von T2med wartet er.

> Klappt nicht: Unter [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung) steht auf jeder der vier Karten der Stand: „wartet“, „liest gerade“, „gelesen“ mit Zahl oder „nicht geklappt“ mit Grund und nächstem Schritt.

#### Einmal vergleichen
Geben Sie die Statistik für das letzte ganze Quartal noch einmal als Datei aus und lesen Sie sie ein. Praxisherz vergleicht jede Ziffer. Bis dahin steht „noch nicht geprüft“.

- **Weicht ab:** Sie sehen jede abweichende Ziffer mit beiden Zahlen. Oft wurde nach dem Export noch etwas nachgetragen. Geben Sie die Datei dann neu aus. Bleibt der Unterschied, benutzen Sie weiter die Dateien.
- **Datei und Sicherung zugleich:** Für ein ganzes Quartal gilt die Datei. Doppelt gezählt wird nie. Entfernen Sie die Datei unter [[Einlesen]], gelten die Zahlen aus der Sicherung.
- **Beträge unvollständig:** Bei einigen Leistungen fehlt der Betrag. Dann stimmt die Anzahl, die Summe ist zu niedrig. Was genau fehlt und was Sie tun können, steht unter „Fehlende Beträge“.
- **T2med hat den Aufbau geändert:** Das kommt nach Updates von T2med vor. Der Agent liest dann nicht weiter, damit keine falschen Zahlen entstehen. Sie brauchen eine neue Zuordnung. Gibt es sie, steht unter [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#zuordnung) „Neue Fassung verfügbar“. Laden Sie sie und stimmen Sie am T2med-Server noch einmal zu. Die alten Zahlen bleiben stehen.
- **„Zuordnung bereit“ erscheint nicht:** Auf der Seite [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#zuordnung) steht, woran es liegt: Lizenz, Lizenzserver, Rechner nicht verbunden oder Agent zu alt. Für eine hochgeladene Datei muss der Agent auf dem T2med-Server neuer sein als für eine geladene.
- **Hochgeladene Datei abgelehnt:** Wer am T2med-Server „Nein“ sagt, bekommt diese Datei dort nicht noch einmal angeboten. War es ein Versehen, wählen Sie die Datei direkt am T2med-Server aus. Wie das geht, steht unten auf der Karte unter „Datei von Hand einspielen“.
- **Falsche Datei:** Es gibt zwei Dateien mit der Endung .json. Die Zuordnungsdatei kommt vom Hersteller und gehört unter [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#zuordnung). Die Datei mit den Summen (praxisherz-summen-…) speichert der T2med-Server und gehört unter [[Einlesen]].
- **Keine Datensicherung gefunden:** Unter [Datensicherung](/verwaltung/t2med?reiter=auswertung#datensicherung) steht, ob der Ordner fehlt, leer ist oder nur alte Sicherungen enthält. Nach einem Umzug von T2med lassen Sie dort neu suchen und speichern.
- **„Wartet auf Zustimmung“:** Einen neuen Ordner oder ein neues Leseprogramm muss ein Administrator am T2med-Server bestätigen. So kann niemand aus der Ferne ändern, was der Agent dort liest und startet. Neue Uhrzeiten gelten sofort.
- **„keine Antwort“:** Der T2med-Server hat sich zehn Minuten nicht gemeldet. Der Knopf ist wieder frei. Lesen Sie noch einmal und sehen Sie nach, ob der Rechner läuft.
- **„nicht erlaubt“:** Die Zuordnungsdatei am T2med-Server erlaubt diesen Teil noch nicht, zum Beispiel „Hinweise je Patient“. Laden Sie die neueste Fassung und stimmen Sie am Server zu.
- **Server ohne Internet:** Der Hersteller von Praxisherz kann Ihnen die Zuordnungsdatei auch schicken. Laden Sie sie dann selbst hoch. Der Weg ganz ohne Praxisherz steht auf derselben Seite ganz unten unter „Zuordnung“.
- **Agent auf dem T2med-Server ist älter:** Dort aktualisiert er sich absichtlich nicht selbst. Ein Administrator bestätigt die neue Version direkt am T2med-Server. Unter Windows klickt er auf das Symbol von Praxisherz neben der Uhr und dann auf „Neue Agent-Version … bereit – hier klicken“ und im Fenster auf „Ja“. Unter Linux gibt er im Terminal ein: `sudo /opt/praxisherz-agent/praxisherz-starter --agent-aktualisieren`. Den Klick gibt es erst ab Agent 2.35.0. Ältere aktualisieren Sie noch einmal mit der Setup-Datei. Wie das geht, steht unter [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#agent-neu).
- **„Der Agent kann diese Datei noch nicht lesen“:** Aktualisieren Sie zuerst den Agent am T2med-Server. Danach holt er die Zuordnung von selbst, Sie brauchen sie nicht noch einmal zu laden.

> Tipp: Soll der T2med-Server nichts übertragen, kann er die Summen als Datei speichern. In Windows drücken Sie die Windows-Taste und R zusammen und geben ein: `"C:\Program Files\Praxisherz\praxisherz-starter.exe" --sicherung-datei`. In Linux heißt der Befehl `sudo /opt/praxisherz-agent/praxisherz-starter --sicherung-datei`. Die Datei ziehen Sie unter [[Einlesen]] in das Feld.

## Patienten prüfen {#patienten}
Auf Wunsch zeigt Praxisherz, bei welchen Patienten sich ein Blick in die Abrechnung lohnt. Ab Werk ist das ausgeschaltet. Ein Admin schaltet es unter [Einrichtung → T2med → Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#hinweise) ein. Sie brauchen dafür das Recht „Hinweise je Patient ansehen und erledigen“.

#### Patient ansehen
Öffnen Sie die Auswertung. Links stehen die Patienten vom letzten Tag, das Wichtigste zuerst. Rechts stehen die Fragen zum gewählten Patienten und seine bisherigen Ziffern. Ein Klick auf eine Frage zeigt Grund und Quelle.

#### Frage erledigen
Sehen Sie in der Akte nach. Klicken Sie dann auf den Haken [[Geprüft]]. Passt die Frage nicht, klicken Sie auf das Kreuz [[Ausblenden]].

> Danach: Sind alle Fragen erledigt, kommt von selbst der nächste Patient.

> Achtung: Jeder Hinweis ist nur eine Frage. Tragen Sie nur ein, was gemacht und dokumentiert ist.

- **Gestrichen:** Diese Ziffern gehen nach den Regeln nicht zusammen.
- **Nachtrag:** Diese Ziffer steht sonst da und fehlt diesmal.
- **Prüfen:** Ziffer und Diagnose passen nicht zusammen.
- **Potenzial:** Alter, Diagnose oder Abstand passen zu einer Leistung. Ob sie nötig war und gemacht wurde, wissen nur Sie.
- **Geprüft:** Das gilt für den jetzigen Stand. Kommt eine Ziffer dazu, kann die Frage wieder erscheinen.
- **Ausblenden:** Das gilt bis zum Ende des Quartals. Bei „Potenzial“ geht auch „für immer“.
- **Aufgabe:** Der Text nennt nur ein kurzes Zeichen statt des Namens. Geben Sie es links in die Suche ein, dann sehen Sie den Patienten.

## Offene Hinweise je Regel {#jeregel}
Unter [[Je Regel]] steht jede Frage einmal, mit Zahl der Patienten und Betrag. Ein Klick auf den Kopf einer Spalte sortiert, ein Klick auf die Frage zeigt die Patienten.

Darunter stehen Ziffern, die Sie noch nie abgerechnet haben, mit Voraussetzung und Quelle. Machen Sie eine Leistung nicht, blendet das Kreuz [[Machen wir nicht]] sie aus. Zurückholen geht auf derselben Seite.

## Fenster „Offene Ziffern“ am PC {#fenster}
Ein Klick in der geöffneten Akte in T2med zeigt rechts unten am PC die offenen Fragen zu diesem Patienten. Ein Browser öffnet sich dafür nicht.

#### Einmal einrichten
Ein Admin schaltet GDT für die Auswertung ein: [Einrichtung → T2med → Zugang je Modul](/verwaltung/t2med?reiter=zugang). Danach importiert er die Gerätedatei „Offene Ziffern“ in T2med.

#### In Praxisherz anmelden
Melden Sie sich an diesem PC im Browser an und lassen Sie die Seite offen. Sie brauchen das Recht „Hinweise je Patient“.

#### In T2med klicken
Öffnen Sie die Akte und klicken Sie auf „Offene Ziffern“.

> Danach: Oben steht „Heute ansprechen“, darunter „Zur Abrechnung“. [[In Praxisherz öffnen]] zeigt alles zum Patienten.

> Achtung: Das Fenster kennt nur den Stand der letzten Datensicherung. Was heute eingetragen wurde, fehlt noch.

- **Es geht von selbst zu:** nach 60 Sekunden, beim Abmelden, beim Sperren und beim nächsten Aufruf aus T2med.
- **Bitte in Praxisherz anmelden:** An diesem PC ist niemand angemeldet, oder die Seite ist länger als 5 Minuten zu.
- **Nächster Patient in T2med:** Das merkt Praxisherz nicht. Schließen Sie das Fenster dann selbst oder klicken Sie neu.
- **Ohne Klick:** Auf Wunsch kommt das Fenster auch, wenn ein Patient aus T2med in Praxisherz geöffnet wird oder im Kalender „Ist da“ geklickt wird. Ein Admin wählt das unter [Einrichtung → T2med → Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#fenster).

## Ziffern suchen und Listen {#ziffernsuche}
Unter [[Ziffern suchen]] sehen Sie, bei wem eine Leistung in diesem Quartal noch nicht steht. Wählen Sie eine Gruppe wie „Geriatrie“ oder geben Sie eigene Ziffern ein. Häufige Suchen können Sie sich merken. Unter „Impfungen“ sehen Sie, bei wem in Ihrer Praxis keine Ziffer steht. Geimpft wurde vielleicht woanders.

Bei [[Zuschläge]] → [[Vorhaltepauschale]] führt ein Klick unter einer Voraussetzung zu den Patienten mit genau diesen Ziffern.

Unter [[Listen]] stehen Chroniker, HZV-Patienten ohne Kontakt, mögliche HZV-Patienten, alte DMP-Dokumentationen, „Vorsorge“, „Palliativ offen“ und [DMP ohne Termin](#dmpohnetermin).

- **Noch ein Kontakt nötig:** Die Vorquartale reichen, in diesem fehlt noch etwas.
- **Nicht da:** Sonst regelmäßig da, in diesem Quartal noch nicht.
- **Ziffer fehlt:** War da, die Chronikerziffer steht noch nicht.
- **Bitte prüfen:** Die Ziffer steht, die Voraussetzungen sind nicht zu sehen.
- **Nur ein Dauermittel?** 03000 und 03220 stehen da, aber es fällt nur eine Dauerkrankheit aus der Liste zur 03100 auf. Medikamente sieht Praxisherz nicht, deshalb ist es eine Frage.

**Palliativ:** Wählen Sie in der Ziffernsuche „Palliativ“, dann [[Palliativ geführt]] oder [[Noch nicht palliativ]]. Die zweite Liste zeigt nur Patienten mit einer schweren Dauererkrankung. Ob jemand palliativ ist, entscheidet nur der Arzt. Sagen Sie am Patienten [[Nein, nicht palliativ]], fragt Praxisherz zwölf Monate nicht mehr, außer es kommt eine neue Dauerdiagnose dazu.

Die Chroniker lassen sich drucken und als Tabelle speichern.

**Vorsorge:** Unter [[Listen]] → [[Vorsorge]] sehen Sie, ab wann Eingeschriebenen die nächste Gesundheitsuntersuchung zusteht. Ein Klick merkt alle im [Recall](/hilfe/recall#abstand) vor, auch wer erst später dran ist. Verschickt wird dadurch nichts. Wer nicht mehr über die HZV kommt, geht mit seiner Nummer mit, damit ein vorhandener Eintrag den Abstand der KV bekommt; neu vorgemerkt wird er nicht.

> Achtung: Bestellen Sie niemanden nur wegen einer Ziffer ein.

## DMP ohne Termin: einladen oder anrufen {#dmpohnetermin}
Unter [[Patienten]] → [[Listen]] → [[DMP ohne Termin]] steht, wer in den letzten vier Quartalen eine DMP-Dokumentation hatte, in diesem Quartal aber noch keine und auch keinen Termin bis zum Quartalsende. „Dringend“ heißt: Schon für ein früheres Quartal fehlt eine Dokumentation. Reicht die Sicherung nicht bis zum Ende dieses Quartals, steht es nicht da.

#### Einladen oder anrufen
Klicken Sie in der Zeile auf [[Einladen]] oder [[Anrufen]]. Oder haken Sie mehrere an und klicken Sie unten auf [[Einladen oder anrufen]]. Wer Erinnerungen zugestimmt hat und E-Mail oder Handynummer hat, wird unter [Recall](/hilfe/recall) vorgemerkt, alle anderen stehen dort unter „Bitte anrufen“. Laden Sie die Seite nach etwa einer Minute neu, dann stehen oben die Zahlen. Wer nicht dazukam, zum Beispiel weil er keine Erinnerungen möchte, steht weiter in der Liste. In der Nachricht steht „Kontrolltermin“, solange Sie den Text am Anlass nicht ändern. Verschickt wird sie erst im Recall.

#### Wenn der Patient schon da war
Dann steht dort „War am … da“. Sehen Sie in der Akte nach, ob die Dokumentation noch fehlt. Bei „Hatte am … einen Termin“ ist die Sicherung älter als dieser Termin; ob es weitere gibt, zeigt erst die nächste.

#### Jedes 2. Quartal
Praxisherz geht von jedem Quartal aus. Ist jedes 2. Quartal vereinbart, zum Beispiel bei gut eingestelltem Asthma, klicken Sie auf [[Jedes 2. Quartal]]. Bei den anderen Programmen steht das hinter den drei Punkten. Zurück geht es genauso. Das bleibt gemerkt, auch wenn Sie den Rechner wechseln oder eine Datensicherung zurückspielen, bis jemand vier Quartale lang nicht mehr im DMP war.

#### Von Hand erledigen
Hinter den drei Punkten stehen [[Erledigt für dieses Quartal]] und [[Nicht mehr im Programm]]. Bei mehreren Programmen beenden Sie jedes für sich, bis dort wieder eine Dokumentation kommt. Unter „Ausgeblendet“ holen Sie den Patienten zurück. Mit einem Termin oder einer Dokumentation verschwindet er nach der nächsten Sicherung von selbst.

> Klappt nicht: Steht oben „Termine sind nicht bekannt“, schalten Sie sie unter [Einstellungen](/auswertung/einstellungen#termine) ein oder prüfen Sie, ob die Sicherung noch ankommt. Solange kann jemand auf der Liste stehen, der schon einen Termin hat.

## Regeln der Hinweise {#regeln}
Unter [[Regeln]] steht jede Frage mit ihrer Quelle. Bei manchen steht „Nicht prüfbar“ mit dem Grund. Ein Admin kann Regeln ausschalten. Genehmigungen stehen in den Einstellungen unter „Ärzte und Qualifikationen“.

## Ärzte und Qualifikationen {#qualifikationen}
In den Einstellungen unter [[Ärzte und Qualifikationen]] steht an einer Stelle, was Ihre Ärzte und Ihre Praxis dürfen. Danach richten sich Zuschläge und Hinweise. Das kann nur der Admin.

#### Arzt eintragen
Klicken Sie auf [[Arzt hinzufügen]] und geben Sie den Namen ein. Was nicht an einer Person hängt, zum Beispiel NäPa oder Telemedizin, steht unter [[Praxis]].

#### Teilnahme an der HZV
Bei jedem Arzt steht [[Nimmt an der HZV teil]]. Wählen Sie alle Verträge, einzelne oder „nein“ und, wenn Sie es wissen, seit wann. Scheidet ein Arzt aus, tragen Sie „bis“ ein: Danach zählen seine Haken für die HZV nicht mehr, und sein Abrechnungsnachweis wird nicht mehr vermisst. Frühere Quartale bleiben, wie sie sind. Ist nur ein Arzt eingetragen, gelten ohne Antwort alle Verträge der Praxis. Bei mehreren Ärzten zählen Haken für die HZV erst, wenn Sie das beantwortet haben. Nimmt ein Arzt nicht teil, zählen seine Haken nur bei Verträgen, die auch Praxispartner gelten lassen.

#### Haken setzen
Haken Sie an, was KV oder HÄVG bestätigt haben, und klicken Sie auf [[Speichern]]. KV und HZV haben je einen eigenen Haken: Eine Genehmigung der KV ist noch keine Meldung zur HZV und umgekehrt.
- **Gültig ab und bis:** Ohne Datum gilt der Haken für alle Quartale. Abgelaufenes zählt nicht mehr.
- **Mehr:** Dort stehen die Quelle, ein eigenes Datum für die HZV, die Gerätegemeinschaft und je Vertrag, ob es gemeldet, nicht gemeldet oder noch offen ist. Gilt bei einem Vertrag ein anderes Datum, wählen Sie dort „gemeldet, anderes Datum“.
- **Mehrere Ärzte:** Hat es einer, zählt es für die Praxis, bei der HZV nur nach seiner Teilnahme. Wo ein Vertrag es je Arzt verlangt, steht das dabei.

#### Aus Abrechnungsnachweisen übernehmen
Haben Sie Nachweise der HÄVG eingelesen, stehen oben Vorschläge. Bei mehreren Ärzten wählen Sie zuerst, wessen Nachweis es ist. Hat jeder Arzt einen eigenen Nachweis, bekommt er nur seine Merkmale; wem ein Nachweis gehört, wählen Sie unter [Bescheide](#bescheide). „Bei … nicht gemeldet. Vielleicht nachmelden?“ heißt: Bei einem anderen Vertrag ist es gemeldet, dort nicht. Ein Nachweis ändert nur seinen eigenen Vertrag. Steht bei Ihnen schon etwas anderes, ist der Vorschlag nicht angehakt. Den Haken der KV setzen Sie immer selbst.

#### Liste abschließen
Ohne Haken gilt eine Frage als offen. Haben Sie alles eingetragen, klicken Sie auf [[Liste ist vollständig]]. Dann fehlt, was keinen Haken hat.

## Bescheide der HZV und der KV {#bescheide}
Unter Auswertung → Einlesen → [[Bescheide]] lesen Sie die PDFs der HÄVG und der KV ein und vergleichen sie mit der Rechnung von Praxisherz. Sie brauchen dafür das Recht auf Geldbeträge.

#### Bescheide einlesen
1. Speichern Sie die PDFs auf dem PC: je HZV-Vertrag und Quartal den Abrechnungsnachweis der HÄVG, von der KV die Honorarzusammenstellung, die Bewertung des Zuschlags 03060 und die Richtigstellungsmitteilung.
2. Ziehen Sie alle zusammen in das Feld. Vertrag und Quartal erkennt Praxisherz selbst.
3. Klicken Sie am Ende auf [[Fertig, Zahlen ansehen]].

> Danach: Je Datei steht eine Zeile mit dem Ergebnis da. Kommt ein neuerer Bescheid zum selben Vertrag und Quartal, ersetzt er den alten. Der Bescheid eines anderen Arztes oder einer anderen Betriebsstätte kommt dazu.

> Klappt nicht: Eine Datei, die sich nicht lesen lässt, hält die anderen nicht auf. Nehmen Sie das vollständige PDF, keinen Scan und kein Foto.

#### Mehrere Ärzte mit eigenem Nachweis
Lesen Sie die Nachweise aller Ärzte ein. Praxisherz zählt sie zusammen und zeigt darunter jeden einzeln zum Aufklappen. Dort wählen Sie als Admin, wessen Nachweis es ist, oder löschen nur diesen einen. Mit zwei Betriebsstätten geht es bei der KV genauso.
- **Fehlt noch einer:** Nehmen laut [Ärzte und Qualifikationen](#qualifikationen) mehr Ärzte am Vertrag teil, als Nachweise da sind, sagt Praxisherz das und hakt nichts an. Ist jemand ausgeschieden, tragen Sie dort bei seiner Teilnahme „bis“ ein.
- **Nicht übernommen:** Auf einem der beiden fehlt die Nummer des Arztes. Fehlt sie auf dem vorhandenen, lesen Sie erst ihn noch einmal ein, dann den anderen. Fehlt sie auf dem neuen, lässt er sich nicht dazuzählen.
- **Nur die Summe zu sehen:** Einzelne Nachweise zeigt Praxisherz nur mit dem Recht „Zahlen je Arzt sehen“.

#### Werte übernehmen
Als Admin sehen Sie Vorschläge aus allen Bescheiden zusammen, zum Beispiel Eingeschriebene, Patienten mit Kontakt und die Kürzung. Angehakt ist, was bei Ihnen noch leer ist. Steht schon etwas anderes da, sehen Sie beides und entscheiden selbst. Klicken Sie dann auf [[Angehakte übernehmen]].

#### Berechnung und Bescheid
Die Karte zeigt je Vertrag und für die KV, wie weit die Berechnung von Praxisherz neben Ihren Bescheiden lag. Daraus schlägt Praxisherz einen pauschalen Zuschlag oder Abzug für Quartale vor, zu denen noch kein Bescheid da ist.

1. Sehen Sie zuerst unter „Quartale und größte Unterschiede“ nach. Lässt sich etwas gezielt einstellen, ist das besser als eine Pauschale.
2. Prüfen Sie die Zahl im Feld. Sie können sie ändern, von -30 bis +30 Prozent.
3. Klicken Sie auf [[Übernehmen]]. Steht dort „Trotzdem übernehmen“, ist der Vorschlag noch unsicher; der Grund steht daneben.
> Danach: Bei Umsatz, Fallwerten und Zuschlägen steht die Zeile „Erfahrung aus Bescheiden“ und darunter „voraussichtlich“. Die reine Berechnung bleibt stehen.

Die Pauschale gilt, bis Sie auf [[Ausschalten]] klicken. Ist der Bescheid eines Quartals eingelesen, wirkt sie dort nicht mehr. Bei einem neuen Bescheid bleibt Ihre Zahl, der neue Vorschlag steht daneben. Übernehmen kann ein Admin.

#### Abzug wegen Mengenbegrenzung {#mengenbegrenzung}
Die Karte „Abzug der HZV wegen Mengenbegrenzung“ zeigt je Vertrag, wie viel die HZV in Quartalen ohne Nachweis voraussichtlich abzieht. Grundlage sind nur die Abzüge, die Sie aus Ihren Nachweisen übernommen haben: der mittlere Wert aus höchstens vier Quartalen, nicht älter als zwei Jahre.

- **Schon abgezogen:** Umsatz und Zuschläge stehen nach diesem Abzug da. Prozent, Betrag und Quartale stehen darunter.
- **Kann noch steigen:** Holt die HZV Abzüge später nach, zählen sie zu dem Quartal, für das sie gelten. Ist das bei mindestens zwei Quartalen belegt, rechnet Praxisherz die übliche Nachholung ein.
- **Unbekannt:** Ohne Nachweis zieht Praxisherz nichts ab und sagt das. Lesen Sie einen Nachweis ein.
- **Selbst eintragen:** [[Von Hand eintragen]] gilt für alle Quartale ohne Nachweis. [[Zurück auf automatisch]] nimmt die Zahl zurück. Das kann ein Admin.

#### Vergleich lesen
Die Links ganz oben auf der Seite führen direkt hin: [[Berechnung und Bescheid]] zeigt den Überblick, [[Unterschied je Leistung]] die einzelnen Zeilen im gewählten Quartal.

- **Größter Unterschied oben:** Links steht der Bescheid, daneben Praxisherz. „–“ heißt, dass es dazu keine Zahl gibt. Auch solche Zeilen stehen oben, wenn es um viel Geld geht.
- **Kürzung für frühere Quartale:** Holt ein Nachweis eine Kürzung nach, steht sie dort als eigene Zeile. Unter „Werte übernehmen“ wird sie dem Quartal vorgeschlagen, für das sie gilt. Sie zählt nur einmal, auch wenn Sie den Nachweis noch einmal einlesen.
- **Beanstandete Leistungen:** Praxisherz zählt, wie oft welcher Grund vorkommt. Für abgelehnte Leistungen mit Wert entsteht eine Aufgabe unter [Nachmelden](#nachmelden).
- **Summen gehen nicht auf:** Dann ist nichts angehakt. Bitte erst mit dem Papier vergleichen.

> Achtung: Gespeichert werden Zahlen, nie die Datei und nie ein Name. Nur die Aufgaben zum [Nachmelden und Prüfen](#nachmelden) merken sich verschlüsselt die Patientennummer. Die PDFs selbst enthalten Patientendaten. Bewahren Sie sie so sicher auf wie die Akten.

## Nachmelden und prüfen {#nachmelden}
In der Richtigstellungsmitteilung steht, was die KV gestrichen hat, im Nachweis der HÄVG, was die HZV abgelehnt hat. Praxisherz macht daraus eine Aufgabenliste unter Auswertung → Patienten → [[Nachmelden]]. Sie brauchen dafür das Recht auf Hinweise je Patient.

#### Aufgaben anlegen
Lesen Sie die Mitteilung und die Nachweise unter [Bescheide](#bescheide) ein. Praxisherz sucht die betroffenen Patienten mit Name und Geburtsdatum im Verzeichnis der Praxis.

> Klappt nicht: Passt niemand oder passen zwei, entsteht keine Aufgabe. Dann stehen die Zahl und die Seite im PDF da. Sehen Sie dort selbst nach.

#### Das steht in der Liste
- **In der HZV nachmelden:** Die KV hat Leistungen gestrichen, weil der Patient in der HZV eingeschrieben ist. Sie sehen Vertrag, Ziffern, was in der HZV eine eigene Ziffer hat und die Frist. Dasselbe gilt, wenn die KV einen ganzen Fall gestrichen hat.
- **Chronikerpauschale gestrichen:** Prüfen Sie Dauerdiagnose, Kontakte in den Vorquartalen und ob der Patient als chronisch krank eingetragen ist. Der Hinweis steht auch beim Patienten.
- **Abgelehnt, bitte prüfen:** Die HZV hat eine Leistung nicht bezahlt, zum Beispiel die Chronikerpauschale. Der Grund steht dabei, als Frage. Tragen Sie nur ein, was wirklich zutrifft.
- **Einschreibung prüfen:** Der Patient war laut Nachweis am Tag der Leistung nicht im Vertrag.
- **Kleine Beträge:** Patienten mit weniger als einem Euro stehen ganz unten.

#### Aufgabe erledigen
1. Öffnen Sie den Patienten in der Liste.
2. Prüfen Sie, was dort steht. Zum Nachmelden legen Sie in T2med einen HZV-Fall für das Quartal an und übertragen die Leistungen. Tragen Sie nur ein, was gemacht und dokumentiert ist.
3. Klicken Sie auf [[Erledigt]]. Ist nichts zu tun, wählen Sie unter [[Nicht nötig]] den Grund.

> Danach: Der nächste Patient erscheint. Unter „Erledigt“ öffnen Sie eine Aufgabe wieder.

> Gut zu wissen: Kommt ein neuerer Bescheid, bleibt Erledigtes erledigt. Nur wenn Leistungen dazukommen, steht die Aufgabe wieder da. Zeigt T2med, dass vermutlich nichts mehr zu tun ist, steht das dabei. Abhaken müssen Sie selbst.

## Vergleich mit der Fachgruppe {#fachgruppe}
Unter [[Ziffern]] → [[Vergleich]] sehen Sie, wie oft Sie eine Ziffer im Vergleich zu anderen Hausarztpraxen abrechnen. Das gilt nur für die KV.

#### PDFs der Prüfungsstelle einlesen
Laden Sie im Portal der Prüfungsstelle Ärzte Bayern die Häufigkeitsstatistik (HW0021) und die Gesamtübersicht (HW0024) herunter. Ziehen Sie beide unter [[Einlesen]] in das Feld. Das Quartal steht in der Datei.

> Danach: Unter „Prüfungsstelle“ stehen beide Dateien. Praxisherz übernimmt nur Zahlen, keine Namen und keine LANR oder BSNR.

> Klappt nicht: Stimmt eine Summe nicht oder fehlt eine Seite, übernimmt Praxisherz nichts. Laden Sie die Datei noch einmal herunter. Ein Scan geht nicht.

#### Warnfarben lesen
- **Rot:** Alle bekannten Punkte treffen zu, nach denen eine Praxis auf die Auswahlliste der Wirtschaftlichkeitsprüfung kommen kann. Bei einer Ziffer: mindestens 200 % über der Fachgruppe, mehr als 2.500 Euro, und mindestens die Hälfte der Praxen rechnet sie ab. Bei einer Leistungsgruppe: mindestens 60 % und 10.000 Euro.
- **Gelb:** Sie sind kurz davor. Ein Admin kann Gelb unter „Einstellungen → Übersicht“ noch früher kommen lassen.
- **Keine Farbe:** Keine der bekannten Schwellen ist erreicht. Es kann auch andere Gründe für eine Prüfung geben.
- **Geschätzt:** Für dieses Quartal fehlt die Statistik der Prüfungsstelle. Praxisherz nimmt die Fachgruppe aus dem nächsten Quartal, das da ist.
- **Bund:** Hier gibt es nur einen bundesweiten Wert. Rot wird es damit nie.
- **Noch x bis Gelb, noch y bis Rot:** Das steht im laufenden Quartal und ist hochgerechnet.
- **Je 100 mit Pauschale:** Eine eigene Rechnung von Praxisherz, hilfreich bei vielen HZV-Patienten. Die Prüfungsstelle rechnet nicht so.

> Achtung: Öfter oder seltener als andere heißt nicht richtig oder falsch. Rechnen Sie nur ab, was gemacht wurde und nötig war.

## Grenzen einzeln ansehen {#grenzen}
Unter [[Ziffern]] → [[Grenzen]] wählen Sie oben, was Sie ansehen möchten: Gespräche 03230, Psychosomatik 35100 oder 35110, Psychosomatik AOK, Video oder Prüfzeit. Sie sehen den Stand der Praxis, acht Quartale und was zur Leistung gehört.

- **Je Arzt:** Das sieht nur, wer das Recht „Zahlen je Arzt“ hat. Die meisten Grenzen gelten für die ganze Praxis; die Zahlen je Arzt sind dann nur zur Information.
- **35100 und 35110:** Bei der KV gibt es keine feste Höchstzahl. Deshalb steht dort der Vergleich mit der Fachgruppe.
- **Prüfzeit:** Sie gilt je Arzt. Je Arzt zeigt Praxisherz sie nur, wenn ein Admin das eingeschaltet hat.

## Die Übersicht: acht Quartale auf einen Blick {#uebersicht}
Oben stehen die vier wichtigsten Zahlen der Praxis, nie der Name eines Patienten. Ein Klick auf eine Kachel zeigt ihren Verlauf über acht Quartale; die gestrichelte Linie ist jeweils das Jahr davor. Weitere Zahlen wie Chroniker oder Gespräche wählen Sie unter dem Diagramm. Mit [[Tabelle]] sehen Sie alle Zahlen nebeneinander. Die Wahl merkt sich der Browser.

- **Umsatz und Fallwerte:** mit allem, was KV und HÄVG zusetzen, nach den Regeln von Praxisherz. Klein darunter steht die Zahl aus T2med. Mehr dazu unter [Was die Summen bedeuten](#summen).
- **Je Kassenpatient:** KV und HZV zusammen, geteilt durch alle Kassenpatienten. Wer in beidem vorkommt, zählt einmal. Daneben stehen KV je Fall und HZV je Patient.
- **Fachgruppe:** ein veröffentlichter Durchschnitt aus Bayern, siehe [Vergleich](#fachgruppe). Er enthält die Zuschläge der KV wie Ihre Zahl, aber keine TI-Pauschale und keine HZV. „Je Arzt“ heißt: Teilen Sie Ihre Fälle durch die Zahl Ihrer Ärzte.
- **HZV-Anteil:** Wie viele Ihrer Kassenpatienten im Quartal über die HZV abgerechnet wurden.
- **Fehlt:** Diese Zahl steht nicht in den Dateien. Sie kommt mit der [T2med-Sicherung](#sicherung) von selbst. Ein Admin kann sie sonst unter „Zuschläge → Zahlen zum Quartal“ eintragen. Praxisherz schreibt nie eine 0, wenn etwas fehlt.
- **Vergleich mit dem Vorjahr:** Steht keiner da, ist ein Quartal nicht ganz da, oder es ist anders gerechnet, zum Beispiel weil dort eine Angabe fehlt. Unter dem Diagramm steht, welche Quartale das sind.

Ist eine Schwelle der Prüfvereinbarung überschritten, steht ganz oben ein roter Kasten. Gelb steht als Satz bei den Grenzen.

#### Abrechnung prüfen
Vier Zeilen, je nach KV, HZV und Privat: Nachtrag, Bitte prüfen, Wird gestrichen, Potenziale. Ein Klick auf eine Zahl zeigt die Patienten dazu. Beträge sind geschätzt. Tritt eine Ziffer an die Stelle einer anderen, zählt nur der Unterschied; ist deren Betrag nicht bekannt, steht dort keiner. Bei Potenzialen steht nie ein Betrag, denn ob die Leistung nötig ist, entscheidet der Arzt. Unten auf der Seite steht dasselbe [je Regel](#jeregel). Sie sehen beides nur mit dem Recht für die Hinweise je Patient.

#### EBM, HZV und GOÄ
Je Bereich eine kleine Linie über acht Quartale, gestrichelt das Jahr davor. Jede Linie hat ihren eigenen Maßstab; vergleichen Sie den Verlauf, nicht die Höhe.

#### Prüfzeit je Tag {#pruefkalender}
Ein Kalender mit den Stunden, die Ihre KV-Ziffern an jedem Tag nach den Prüfzeiten im EBM ergeben, für die ganze Praxis. Je dunkler, desto mehr. Gelb mit „!“ sind Tage mit mehr als 12 Stunden je Arztstelle. Die Zahl der Ärzte trägt ein Admin in den Einstellungen ein. Es ist eine Näherung und kein Vorwurf.

#### Alter der Patienten {#alter}
Links Frauen, rechts Männer, jeder Patient einmal im Quartal. Gruppen unter fünf Patienten stehen nur als „unter 5“ da. Kalender und Alter gibt es nur mit dem Schalter „Hinweise je Patient“. Hat T2med für das gewählte Quartal nichts geliefert, stehen dort die Zahlen des laufenden Quartals, mit Namen des Quartals.

#### Grenzen im Quartal
Hier sehen Sie, wie viele Gespräche 03230 die KV noch bezahlt, wie weit Sie bei der Psychosomatik der AOK Bayern sind und wie viele Stunden Ihre Ziffern nach den Prüfzeiten der KV ergeben. Alles sind Näherungen. „Auffällig“ heißt nur, dass die KV genauer nachfragen kann, nicht dass etwas falsch ist. Ob ein Gespräch nötig ist, entscheidet nie die Zahl der freien Plätze. Ein Klick auf den Namen öffnet die [einzelne Grenze](#grenzen).

#### Vorher und nachher vergleichen
Haben Sie etwas Neues eingeführt? Klicken Sie auf [[Vorher und nachher vergleichen]], schreiben Sie kurz, was es ist, und wählen Sie das Quartal. Im Diagramm steht dann ein Strich, darunter der Vergleich mit denselben Quartalen im Jahr davor. Ob die Neuerung der Grund ist, zeigt die Zahl nicht.

#### Vergleich mit anderen Hausarztpraxen
Der Vergleichswert ist ein veröffentlichter Durchschnitt und älter als Ihre Zahlen. Das Quartal steht dabei. Haben Sie einen neueren Wert aus Ihrem Honorarbescheid, trägt ihn ein Admin unter „Einstellungen → Übersicht“ ein. Dann gilt Ihrer.

#### Beträge ausblenden
Der Schalter oben nimmt alle Eurobeträge weg, zum Beispiel wenn jemand mit auf den Bildschirm schaut. Er gilt nur in diesem Browser. Soll jemand die Beträge nie sehen, nehmen Sie der Person das Recht „Geldbeträge der Praxis sehen“. Genauso gibt es ein Recht für „Zahlen je Arzt“.

#### Excel und PDF
Die beiden runden Knöpfe oben speichern die Tabelle. Sind die Beträge ausgeblendet, fehlen sie auch dort.

## Was die Hinweise auf der Übersicht bedeuten {#hinweise}
Ein Hinweis heißt nur: Diese Zahl hat sich deutlich geändert. Den Grund zeigt sie nicht. In T2med sehen Sie in der Statistik per Doppelklick auf die Anzahl, bei welchen Patienten die Ziffer steht.

- **Vergleich:** Verglichen wird mit demselben Quartal im Vorjahr. Fehlt es, nimmt Praxisherz das Quartal davor. Dann schwankt manches schon wegen der Jahreszeit.
- **EBM:** Verglichen wird auch die Anzahl je Versichertenpauschale. Waren insgesamt weniger Patienten da, ist das allein kein Hinweis.
- **HZV:** Verglichen wird die Anzahl je Arztkontakt (0000) im selben Vertrag.
- **Privat:** Eine Zahl der Patienten steht nicht in der Datei. Deshalb zählt nur die Anzahl selbst.
- **Laufendes Quartal:** Praxisherz zeigt den Zwischenstand, aber nie „weniger“.

Ist alles in Ordnung, klicken Sie auf [[Geprüft, ist in Ordnung]]. Ändert sich die Zahl später, steht der Hinweis wieder da.

### Arztkontakte (0000) sind keine Patientenzahl
Die Ziffer 0000 wird bei jedem Arztkontakt angesetzt. Bezahlt wird sie einmal je Patient und Quartal. So rechnet Praxisherz sie auch, selbst wenn T2med 0 € nennt. Wie viele HZV-Patienten da waren, steht nicht in der Datei. Die Zahl kommt aus der [T2med-Sicherung](#sicherung), oder ein Admin trägt sie unter „Zuschläge → Zahlen zum Quartal“ ein.

## Was die Summen bedeuten {#summen}
Auf der Übersicht, in Excel und im PDF steht der Umsatz **mit Zuschlägen**. Praxisherz nimmt die Zahlen aus T2med und rechnet dazu, was KV und HÄVG selbst zusetzen, zum Beispiel Vorhaltepauschale und Grundpauschalen. Sagt T2med etwas anderes, gelten die Regeln von Praxisherz.

- **Was Praxisherz dazurechnet:** Ein Klick darauf zeigt die Summe für KV und HZV mit den drei größten Posten. Darunter lassen sich alle anderen aufklappen, jeder mit Rechenweg und Quelle.
- **Noch nicht drin:** Hier fehlen Angaben, je Vertrag zusammengefasst, das Größte zuerst. Die Beträge sind ungefähr. Über [[hier eintragen]] oder [[beantworten]] kommen Sie zum richtigen Feld.
- **Vergleich mit dem Vorjahr:** Fehlt in einem Quartal eine Angabe, bleibt der Posten auf beiden Seiten draußen. Ein Satz unter dem Diagramm nennt ihn. Das gilt auch für die gestrichelte Linie. Gab es einen Posten im Vorjahr noch gar nicht, zählt er als Änderung.
- **Näherung:** Für manche früheren Quartale gibt es nicht zu jedem Posten einen Beleg. Dann steht dabei, mit den Beträgen welches Quartals gerechnet ist.
- **Ohne Zuschläge:** Für Quartale vor dem 4. Quartal 2024 hat Praxisherz keine geprüften Beträge. Dort stehen nur die Zahlen aus T2med.
- **Verwaltungskosten:** Sie sind nicht abgezogen. Die Abzüge stehen nur unter [[Zuschläge]].

Unter [[Ziffern]] stehen die Summen ohne Zuschläge.

> Achtung: Alle Beträge sind geschätzt, nicht der Honorarbescheid.

#### Fehlende Beträge {#preise}
T2med nennt nicht zu jeder Leistung einen Betrag. Praxisherz ergänzt ihn, wenn der Preis für Vertrag, Ziffer und Quartal veröffentlicht und geprüft ist.
- **Ergänzt:** Diese Beträge fehlten und sind jetzt in den Summen. Klicken Sie auf die Zeile, dann sehen Sie jede Ziffer mit Quelle und Seite.
- **Anders als T2med:** Hier nennt T2med einen anderen Betrag. Es zählt der von Praxisherz, beide stehen nebeneinander.
- **Kein Preis bekannt:** Der Preis ist nicht öffentlich, zum Beispiel bei Impfungen in Bayern. Tragen Sie ihn unter [[Einstellungen]], „Eigene Beträge je Ziffer“ ein, mit dem Quartal, ab dem er gilt.
- **Noch nicht berechnet:** GOÄ-Leistungen bekommen ihren Betrag in T2med erst mit der Rechnung. Bis dahin steht eine Schätzung mit den üblichen Sätzen daneben. Sie zählt in keiner Summe mit.

Der Vergleich mit den Dateien und die Warnfarben rechnen weiter mit den Beträgen aus T2med.

## Was voraussichtlich dazukommt {#zuschlaege}
Manche Ziffern setzen KV und HÄVG selbst zu. In der Statistik fehlen sie. Unter [[Zuschläge]] schätzt Praxisherz diese Beträge und zieht die Verwaltungskosten ab. Ein Klick auf eine Zeile zeigt Rechenweg und Quelle.

#### Angaben eintragen
Unter [[Offene Fragen]] steht alles untereinander, was sich mit ja oder nein beantworten lässt. Das kann nur der Admin.
- **Eine Antwort für alle:** Fragen mehrere HZV-Verträge dasselbe, zum Beispiel nach der VERAH, antworten Sie einmal. Ist es bei einem Vertrag anders, klappen Sie „Bei einem Vertrag anders?“ auf.
- **Vorschlag:** Steht unter einer Frage „Wahrscheinlich“, schließt Praxisherz das aus Ihren Zahlen. Gerechnet wird erst nach Ihrer Antwort.
- **Unsicher?** Lassen Sie die Frage frei. Sie bleibt offen, und der Posten zählt nicht mit.

Ändern lässt sich alles in den Einstellungen unter „Zuschläge der KV“, „HZV-Pauschalen“ und [Ärzte und Qualifikationen](#qualifikationen). Dort stehen auch die Zahl der Ärzte und der Laborbonus.

#### Zahlen zum Quartal
Unter [[Zahlen zum Quartal]] stehen Zahlen, die sich jedes Quartal ändern, zum Beispiel die Eingeschriebenen je HZV-Vertrag. Zahlen aus dem Vorquartal schlägt Praxisherz nur vor.

**Kürzung in der HZV:** Manche Verträge haben eine Obergrenze je Eingeschriebenem, zum Beispiel die AOK Bayern. Sie gilt für den Durchschnitt aller Ärzte, deshalb kann Praxisherz die Kürzung nicht selbst ausrechnen. Tragen Sie aus dem Abrechnungsnachweis (erste Seite) die Kürzung und die Gesamtsumme ein, oder [lesen Sie den Nachweis ein](#bescheide). Der Betrag wird vom Umsatz abgezogen. Quartale ohne Nachweis schätzt Praxisherz aus Ihren letzten Abzügen, siehe [Abzug wegen Mengenbegrenzung](#mengenbegrenzung).

> Achtung: Das ist eine Schätzung, nicht der Honorarbescheid. „Näherung“ heißt: Die Datei oder die Veröffentlichung reicht nicht für eine genaue Rechnung.

- **Bitte eintragen:** Hier fehlt eine Angabe. Der Posten ist noch nicht gerechnet.
- **Freiwillig:** Diese Felder dürfen leer bleiben.
- **Regeln geprüft am:** So aktuell sind Beträge und Voraussetzungen. Steht dort eine Warnung, können sie veraltet sein. Neue Regeln kommen mit einer neuen Version des Moduls.
- **Eigener Betrag:** Unter „Beträge und Regelstand“ lässt sich jeder Betrag ändern und auf die Vorgabe zurücksetzen.

## Behandlungsprogramme (DMP) {#dmp}
Die Dokumentationen für Diabetes, KHK, Asthma, COPD und Osteoporose bezahlt die KV getrennt. In der Statistik von T2med stehen sie nicht. Praxisherz zählt sie aus der [T2med-Sicherung](#sicherung) und rechnet sie in Bayern zum Umsatz der KV dazu. Unter [[Zuschläge]] steht je Programm, wie viele Erst- und Folgedokumentationen es sind.

- **Es zählt der Tag des Exports:** Gerechnet wird nur, was spätestens 10 Tage nach Quartalsende verschickt war. Bis dahin muss es bei der Datenstelle sein. Verschicken Sie also besser früher.
- **Nimmt Ihre Praxis nicht teil?** Dann antworten Sie unter „Offene Fragen“ mit „nein“. Praxisherz fragt nicht mehr danach.
- **Noch nicht verschickt:** Darunter steht, wie viele Dokumentationen fehlen, was sie wert sind und bis wann Sie sie verschicken müssen.
- **Asthma und COPD:** Den Mehraufwand gibt es nur bis zum 20. des zweiten Monats im Quartal.
- **Zu spät:** Der Betrag steht daneben und zählt nicht mit. Verschicken Sie trotzdem sofort, solange die Korrekturfrist läuft. Den letzten Tag nennt Praxisherz.
- **Verfallen:** Nach der Korrekturfrist bezahlt die KV nicht mehr. Bei Folgedokumentationen endet sie 52 Tage nach Quartalsende, bei Erstdokumentationen ein Quartal später.
- **Andere Programme:** Für Herzinsuffizienz, Brustkrebs und unbekannte Programme ist kein Betrag hinterlegt. Sie stehen dabei, zählen aber nicht mit.
- **Schulungen** sind keine Dokumentationen und zählen nur mit dem Betrag aus T2med.
- **Je KV-Fall:** Dort zählen die Dokumentationen nicht mit, weil auch die der HZV-Patienten darin stecken.
- **Keine Lücken lassen:** Fehlen zwei fällige Dokumentationen hintereinander, endet die Teilnahme. Dann braucht der Patient eine neue Einschreibung und eine neue Erstdokumentation. Als Lücke gilt auch, was dokumentiert, aber nicht rechtzeitig verschickt wurde. Praxisherz nennt, wie viele nach einer langen Pause kamen. Ob die Kasse jemanden ausgeschrieben hat, steht nicht in T2med.
- **Näherung:** Die Beträge sind für das 4. Quartal 2025 belegt. Andere Quartale rechnet Praxisherz genauso. Eigene Beträge tragen Sie unter „Beträge und Regelstand“ ein.

> Klappt nicht: Steht „DMP-Dokumentationen“ unter „Noch nicht drin“, fehlen die Zahlen vom T2med-Server. Aktualisieren Sie dort den Agent mit einem Klick am Symbol neben der Uhr und spielen Sie eine neue Fassung der Zuordnung ein. Beides steht unter [Zahlen aus T2med](/verwaltung/t2med?reiter=auswertung#zuordnung).

## Die 10 Voraussetzungen der Vorhaltepauschale {#voraussetzungen}
Ab zwei erfüllten Voraussetzungen gibt es einen Zuschlag, ab acht einen höheren. Das gilt seit dem 1. Quartal 2026. Unter [[Vorhaltepauschale]] steht je Punkt, welcher Anteil der Fälle erreicht ist und welcher nötig ist. Das Fragezeichen nennt die Ziffern.

- **Knapp:** Der Anteil liegt höchstens einen halben Prozentpunkt neben der Schwelle.
- **Offen:** Hier fehlt eine Angabe. Offene Punkte zählen nicht als erfüllt. Der Zuschlag kann dann höher sein.

Praxisherz zählt nur, was in der Statistik steht. Eintragen dürfen Sie nur, was wirklich erbracht wurde und für den Patienten nötig war.

## Regelpakete: Bundesland und HZV-Verträge {#regelpakete}
Die Regeln und Beträge stecken in Paketen: eines für ganz Deutschland, eines für Ihre KV, eines je HZV-Vertrag. Unter [[Einstellungen]] → „Regelpakete“ sieht ein Admin, was gilt, mit Stand und Quelle.

- **Bundesland:** Es kommt aus Praxis → Öffnungszeiten, Feiertage. Ändert es sich dort, fragt Praxisherz erst nach. Bis dahin gilt das alte.
- **HZV-Verträge:** Wählen Sie, welche für Ihre Praxis gelten. Vorgewählt sind die, die in Ihren Zahlen vorkommen.
- **Bosch BKK:** Führt T2med sie zusammen mit den anderen Betriebskassen unter „BKK“, rechnet Praxisherz ihre Patienten mit den Beträgen der BKK. Trennen lässt sich das aus den Zahlen nicht.
- **Kein Paket für Ihr Land:** Dann gelten nur die bundesweiten Regeln. Zuschläge, Warnfarben und HZV-Hinweise fehlen. Die Summe der HZV sehen Sie trotzdem.

Dieselbe Ziffer kann in jedem Vertrag etwas anderes heißen und kosten. Praxisherz nimmt Namen und Betrag deshalb nur aus dem Vertrag, zu dem sie gehört.

## Was gespeichert wird {#daten}
Gespeichert werden je Ziffer nur Anzahl und Summe und wie oft jeder Arzt sie eingetragen hat. Die Datei selbst bleibt nicht auf dem Server. Eine Datei mit Angaben zu Patienten lehnt Praxisherz ab. LANR und BSNR übernimmt es nicht.

**Hinweise je Patient:** Sind sie eingeschaltet, speichert Praxisherz je Patient Ziffern, Tage und einige Diagnosen, verschlüsselt und nur den letzten Stand. Namen kommen erst beim Anzeigen dazu. Nach 30 Tagen ohne neue Sicherung und beim Ausschalten wird alles gelöscht. In der Datensicherung ist es nicht enthalten. Länger bleiben nur Ihre Vermerke „jedes 2. Quartal“ und „nicht mehr im Programm“ aus der Liste „DMP ohne Termin“ und die Liste „Nachmelden“, ebenfalls verschlüsselt.

Zahlen je Benutzer, also auch je MFA, sind ausgeschaltet. Das wäre eine Leistungskontrolle von Beschäftigten. Wer sie einschaltet, sollte das vorher im Team klären.

Auch die Prüfzeit je Arzt ist ausgeschaltet. Ist sie an, kommt aus der Sicherung je Arzt die Zahl der Tage mit mehr als 12 Stunden dazu. Beim Ausschalten wird das sofort gelöscht.

Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.
