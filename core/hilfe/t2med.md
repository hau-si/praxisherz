---
titel: Praxisherz und T2med
kurz: Praxisherz aus der Akte öffnen, die Akte aus Praxisherz öffnen und Hilfe, wenn etwas nicht in der Akte ankommt.
gruppe: Für Admins: einrichten
reihe: 165
suche: t2med akte funktionsleiste knopf öffnen patient übernehmen zurückschreiben fhir gdt schnittstelle kommt nicht in der akte an verbindung drittanbieter quelle woher kommen die daten aus der sicherung per fhir per gdt unterschied steht der eintrag in t2med doppelt unklar kontaktdaten ersetzen freischaltung freischalten code anfrage zusatzinhalte regelpakete hzv-verträge zuordnung laden bestätigen forum öffnen forum anmelden einsprung
programm: /verwaltung/t2med
symbol: herz
stand: 01.01.2027
seiten: /verwaltung/t2med?reiter=fhir#quelle /verwaltung/t2med?reiter=zugang#nichts-in-akte /verwaltung/t2med?reiter=funktionsleiste#knopf /verwaltung/t2med?reiter=gdt#akte-oeffnen
---
Die Verbindung selbst richten Sie einmal ein: [T2med verbinden](/hilfe/installation#teil-5). Hier geht es um die tägliche Arbeit damit.

## Woher kommen die Daten? {#quelle}
Jede Karte in den Einstellungen nennt ihre Quelle. Eine Übersicht mit „an“ und „aus“ steht oben auf [Einrichtung → T2med](/verwaltung/t2med#woher).

- **aus der T2med-Sicherung:** Der Praxisherz-Agent am T2med-Server liest nachts die Datensicherung, er liest nur. Die Zahlen sind deshalb von gestern. Dazu gehört auch, welche DMP-Dokumentationen noch [nicht verschickt](/hilfe/auswertung#dmp) sind.
- **per GDT:** Bei jedem Aufruf geht eine kleine Datei über den PC hin und her. So arbeitet Praxisherz ab Werk.
- **per FHIR:** Das ist die Schnittstelle von T2med. Sie wirkt sofort, in beide Richtungen. Sie ist gesperrt, bis T2med sie für Praxisherz freigegeben hat; dann schalten Sie sie [mit einem Code frei](/hilfe/installation#fhir).
- **aus einer Datei:** Sie haben etwas aus T2med gespeichert oder gedruckt und hier eingelesen.
- **von Hand:** Das hat jemand in Praxisherz eingetragen.

> Tipp: Das „?“ neben der Quelle erklärt den Unterschied an Ort und Stelle.

## Knopf in T2med anlegen {#knopf}
Ein Knopf in der Funktionsleiste öffnet zum Beispiel die Kasse gleich mit dem richtigen Patienten. Das geht erst, wenn die FHIR-Schnittstelle [freigeschaltet](/hilfe/installation#fhir) ist. Bis dahin öffnen Sie Praxisherz in der Akte über das [GDT-Gerät](/hilfe/installation#teil-5).

#### Funktionsleiste öffnen
Suchen Sie in T2med nach „Funktionsleisten verwalten“ und bearbeiten Sie Ihre Leiste.

#### Aktion hinzufügen
Wählen Sie „Aktion hinzufügen“, suchen Sie „Kasse“ und bestätigen Sie.

#### Ausprobieren
Öffnen Sie einen Testpatienten und klicken Sie auf den neuen Knopf.

> Danach: Der Browser öffnet die Kasse. Oben steht der Patient mit einem roten Herz.

> Klappt nicht: Finden Sie „Kasse“ nicht, fehlt in T2med der Eintrag „Praxisherz“ (dort unter „Drittanbieter-Zugriffe verwalten“). Passiert beim Klicken nichts, ist der PC noch nicht verbunden: [Neuen PC verbinden](/hilfe/drucker#pc).

## Akte in T2med öffnen {#akte-oeffnen}
In Praxisherz öffnet ein Klick auf den Namen des Patienten oben auf der Seite die Akte in T2med. Dafür braucht jeder PC einmal ein Gerät in T2med.

#### Gerät in T2med anlegen
Legen Sie in T2med ein GDT-Gerät an, zum Beispiel mit dem Namen `Praxisherz`.

#### Datei und Kennungen eintragen
Tragen Sie als Importdatei `C:\Praxisherz\GDT\AUFRUFi.gdt` ein, als Absender `AUFRUF` und als Empfänger `T2MED_PX`. Speichern Sie.

#### PC erkennen lassen
Öffnen Sie in Praxisherz **Mein Konto → Mein Arbeitsplatz** und klicken Sie auf [[Diesen PC erkennen]].

> Danach: Ein Klick auf den Namen öffnet die Akte. Probieren Sie es mit einem Testpatienten.

> Klappt nicht: Öffnet sich die Akte an einem anderen PC, ist dieser Browser falsch zugeordnet. Klicken Sie noch einmal auf [[Diesen PC erkennen]].

## Freischaltung für Forum, Zuordnung und Zusatzinhalte {#freischaltung}
Den Zugang zum Praxisherz Forum, die Zuordnungsdatei und die Zusatzinhalte gibt es nach persönlicher Freischaltung. Sie ist für Praxen gedacht, die Ärztinnen und Ärzten gehören, die dort selbst arbeiten, und für Praxen in kommunaler Trägerschaft. Haben Sie schon einen gültigen Lizenzschlüssel, brauchen Sie keine. Alles andere in Praxisherz läuft auch ohne.

**Zusatzinhalte** sind die HZV-Verträge Ihres Bundeslands, die Regeln der KV Bayern und Fragebögen, deren Text anderen gehört. Für Mecklenburg-Vorpommern und Sachsen-Anhalt gibt es noch keine HZV-Verträge. Beim Laden erfährt der Hersteller das Kürzel Ihres Bundeslands aus Praxis → Öffnungszeiten, damit nur die passenden Dateien kommen. Ändern Sie es später, laden Sie einmal neu.

#### Anfragen
Öffnen Sie als Admin [Einrichtung → Verbindungen → Freischaltung und Forum](/verwaltung/verbindungen?v=freischaltung). Füllen Sie die Felder aus, bestätigen Sie beide Punkte und klicken Sie auf [[Anfrage senden]].

#### Code eingeben
Der Hersteller prüft die Anfrage persönlich. Den Code schickt er an die E-Mail-Adresse der Praxis. Tragen Sie ihn an derselben Stelle ein und klicken Sie auf [[Laden]]. Zuordnung und Zusatzinhalte kommen gleich mit. Der Code gilt 14 Tage und nur einmal.

#### Forum öffnen {#forum}
Ist Ihre Praxis freigeschaltet, steht unter [Hilfe](/hilfe) und auf der Karte der Knopf [[Forum öffnen]]. Ihn hat jede Person, nicht nur Admins. Er öffnet das Forum, auf Wunsch ohne Code.

Beim ersten Mal melden Sie sich im Forum einmal mit Ihrer E-Mail-Adresse und dem Code aus der E-Mail an. Setzen Sie dabei den Haken „Forum aus Praxisherz künftig ohne Code öffnen“, dann öffnet der Knopf das Forum danach direkt, für Ihren Benutzer in Praxisherz. Setzen Sie ihn nicht, wenn mehrere Personen denselben Benutzer in Praxisherz verwenden: Alle kämen sonst in Ihr Konto. Aufheben können Sie das im Forum unter „Mein Konto“. Jede Person braucht dafür einen eigenen Benutzer und eine eigene Einladung im Forum.

> Klappt nicht: Steht dort „Das Forum ist gerade geschlossen“, versuchen Sie es später noch einmal. Kommt keine Antwort, prüfen Sie die Internetverbindung des Servers.

#### Neue Fassungen laden
Später brauchen Sie keinen Code mehr. Gibt es etwas Neues, steht dort „Neue Fassung verfügbar“. Klicken Sie auf [[Zusatzinhalte laden]] oder [[Zuordnung laden]].

#### Angaben bestätigen
Von Zeit zu Zeit fragt der Hersteller, ob Ihre Angaben noch stimmen. Ob und wann, steht auf der Karte. Sie bekommen dann eine E-Mail. Klicken Sie auf [[Alles stimmt noch]]. Vergessen Sie es, gibt es nach 60 Tagen keine neuen Fassungen, bis Sie bestätigen. Was geladen ist, läuft weiter.

- **Etwas hat sich geändert:** Klicken Sie auf „Angaben haben sich geändert“ und fragen Sie neu an. Bis zum neuen Code gilt die bisherige Freischaltung.
- **Angaben löschen:** Klicken Sie auf [[Freischaltung und Angaben löschen]]. Neue Fassungen gibt es dann nicht mehr. Was geladen ist, bleibt.
- **Keine E-Mail da:** Klicken Sie auf [[Nachsehen]]. Steht dort „wartet auf Freischaltung“, ist die Anfrage noch nicht geprüft. Steht dort „Code eingeben“, ist die E-Mail unterwegs. Sehen Sie auch im Spam-Ordner nach.
- **E-Mail-Adresse vertippt:** Klicken Sie auf „Die E-Mail kommt nicht an“ (oder „Angaben ändern“), berichtigen Sie die Adresse und fragen Sie neu an. Ein Code, der schon unterwegs ist, gilt dann nicht mehr.
- **Code abgelaufen oder gesperrt:** Nach 14 Tagen oder fünf falschen Versuchen gilt der Code nicht mehr. Klicken Sie auf [[Neuen Code anfragen]].

## Es kommt nichts in der Akte an {#nichts-in-akte}

#### Weg des Programms prüfen
Öffnen Sie **Einrichtung → T2med** und klicken Sie auf [[Zugang je Modul]]. Beim Programm muss mindestens ein Weg auf „An“ stehen, meist GDT.

#### Bei GDT: PC und Gerät prüfen
Neben der Uhr muss das Herz des Praxisherz-Agents zu sehen sein. In T2med muss das Gerät des Programms angelegt sein: [T2med verbinden](/hilfe/installation#teil-5). Hat T2med das vorige Ergebnis noch nicht übernommen, wartet das nächste.

#### Bei FHIR: Verbindung prüfen
Klicken Sie unter **Einrichtung → T2med** auf [[Verbindung prüfen]]. Ein Aufruf aus der Akte gilt höchstens 4 Stunden.

#### Neu aus T2med öffnen
Öffnen Sie den Patienten in T2med und von dort noch einmal das Programm. Schicken Sie dann den Eintrag erneut ab.

> Danach: Der Eintrag steht in der Karteikarte des Patienten.

> Klappt nicht: Ist die Verbindung rot, hat sich in T2med meist der Schlüssel oder das Zertifikat geändert. Beides tragen Sie unter **Einrichtung → T2med → API-Schlüssel** und **Einrichtung → T2med → Zertifikat** neu ein.

## „Steht der Eintrag in T2med?“ {#frage}
Bricht die Verbindung beim Speichern ab, weiß Praxisherz nicht, ob der Eintrag angekommen ist. Dann fragt es nach und schreibt nichts von selbst ein zweites Mal.

#### In T2med nachsehen
Öffnen Sie die Akte des Patienten und suchen Sie den Eintrag oder das Dokument.

#### Antworten
Steht es dort, klicken Sie auf [[Ja]]. Fehlt es, klicken Sie auf [[Nein, erneut schreiben]].

> Achtung: Antworten Sie nicht auf Verdacht. Bei „Nein“ steht der Eintrag sonst doppelt in der Akte.

## Neue Telefonnummer oder E-Mail in T2med ersetzen? {#kontaktdaten}
Gibt ein Patient neue Kontaktdaten an, fragt Praxisherz manchmal, bevor es sie in T2med ändert. Sie sehen, was dort steht und was neu ist.

#### Vergleichen
Lesen Sie beide Angaben. Fragen Sie im Zweifel den Patienten.

#### Entscheiden
Mit [[Ersetzen]] gilt nur noch die neue Angabe. Mit [[Zusätzlich eintragen]] bleiben beide stehen. Mit [[Nicht ändern]] bleibt in T2med alles, wie es ist.

> Tipp: Ob gefragt wird, stellt der Admin unter **Einrichtung → T2med** bei „Neue Kontaktdaten in T2med“ ein.
