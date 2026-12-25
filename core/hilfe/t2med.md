---
titel: Praxisherz und T2med
kurz: Praxisherz aus der Akte öffnen, die Akte aus Praxisherz öffnen und Hilfe, wenn nichts in der Akte ankommt.
gruppe: Für Admins: einrichten
reihe: 165
suche: t2med akte funktionsleiste knopf öffnen patient übernehmen zurückschreiben fhir gdt schnittstelle kommt nicht in der akte an verbindung drittanbieter
programm: /verwaltung/t2med
symbol: herz
stand: 25.12.2026
seiten: /verwaltung/t2med?reiter=zugang#nichts-in-akte /verwaltung/t2med?reiter=funktionsleiste#knopf /verwaltung/t2med?reiter=gdt#akte-oeffnen
---
Die Verbindung selbst richten Sie einmal ein: [T2med verbinden](/hilfe/installation#teil-5). Hier geht es um die tägliche Arbeit damit.

## Knopf in T2med anlegen {#knopf}
Ein Knopf in der Funktionsleiste öffnet zum Beispiel die Kasse gleich mit dem richtigen Patienten.

#### Funktionsleiste öffnen
Suchen Sie in T2med nach „Funktionsleisten verwalten“ und bearbeiten Sie Ihre Leiste.

#### Aktion hinzufügen
Wählen Sie „Aktion hinzufügen“, suchen Sie „Kasse“ und bestätigen Sie.

#### Ausprobieren
Öffnen Sie einen Testpatienten und klicken Sie auf den neuen Knopf.

> Danach: Der Browser öffnet die Kasse. Oben steht der Patient mit einem roten Herz.

> Klappt nicht: Finden Sie „Kasse“ nicht, fehlt in T2med der Eintrag „Praxisherz“ (dort unter „Drittanbieter-Zugriffe verwalten“). Passiert beim Klicken nichts, ist der PC noch nicht verbunden: [Neuen PC verbinden](/hilfe/drucker#pc).

## Akte in T2med öffnen {#akte-oeffnen}
In Praxisherz öffnet ein Klick auf den Namen in der Patientenkarte die Akte in T2med. Dafür braucht jeder PC einmal ein Gerät in T2med.

#### Gerät in T2med anlegen
Legen Sie in T2med ein GDT-Gerät an, zum Beispiel mit dem Namen `Praxisherz`.

#### Datei und Kennungen eintragen
Tragen Sie als Importdatei `C:\Praxisherz\GDT\AUFRUFi.gdt` ein, als Absender `AUFRUF` und als Empfänger `T2MED_PX`. Speichern Sie.

#### PC erkennen lassen
Öffnen Sie in Praxisherz **Mein Konto → Mein Arbeitsplatz** und klicken Sie auf [[Diesen PC erkennen]].

> Danach: Ein Klick auf den Namen öffnet die Akte. Probieren Sie es mit einem Testpatienten.

> Klappt nicht: Öffnet sich die Akte an einem anderen PC, ist dieser Browser falsch zugeordnet. Klicken Sie noch einmal auf [[Diesen PC erkennen]].

## Es kommt nichts in der Akte an {#nichts-in-akte}

#### Verbindung prüfen
Öffnen Sie **Einrichtung → T2med** und klicken Sie auf [[Verbindung prüfen]].

#### Weg des Programms prüfen
Klicken Sie auf [[Zugang je Modul]]. Beim Programm muss mindestens ein Weg auf „An“ stehen.

#### Neu aus T2med öffnen
Ein Aufruf aus der Akte gilt höchstens 4 Stunden. Öffnen Sie den Patienten in T2med und klicken Sie noch einmal auf den Knopf der Funktionsleiste. Schicken Sie dann den Eintrag erneut ab.

> Danach: Der Eintrag steht in der Karteikarte des Patienten.

> Klappt nicht: Ist die Verbindung rot, hat sich in T2med meist der Schlüssel oder das Zertifikat geändert. Beides tragen Sie unter **Einrichtung → T2med → API-Schlüssel** und **Einrichtung → T2med → Zertifikat** neu ein.
