---
titel: PCs und Drucker
kurz: Einen neuen PC verbinden, Drucker anlegen und festlegen, welcher Drucker wofür da ist.
gruppe: Für Admins: einrichten
reihe: 160
suche: drucker drucken bondrucker praxisdrucker etikettendrucker belegdrucker papier druckt nicht geht nicht testseite pc computer agent neuer arbeitsplatz einrichten zwei drucker mehrere anmeldeplatz je pc
programm: /verwaltung/drucker
symbol: drucken
stand: 25.12.2026
seiten: /hilfe/arbeitsplatz#pc /verwaltung/drucker?neu=1#anlegen /verwaltung/drucker?bereich=zuordnung#zuordnen /verwaltung/drucker?bereich=auftraege#druckt-nicht /verwaltung/drucker?bereich=virtuell#virtuell
---
Drucker schließen Sie einmal am Server an. Danach drucken alle PCs darüber.

## Neuen PC verbinden {#pc}

#### Seite am neuen PC öffnen
Melden Sie sich am neuen PC in Praxisherz an und öffnen Sie **Einrichtung → Arbeitsplätze → PC einrichten**.

#### Programm laden
Klicken Sie auf den Knopf „Windows: Praxisherz-Setup.exe“ und starten Sie die geladene Datei. Bestätigen Sie die Rückfragen von Windows.

#### Namen vergeben
Öffnen Sie **Einrichtung → Arbeitsplätze → PCs**. Klicken Sie beim neuen PC auf die drei Punkte, tippen Sie einen Namen ein, zum Beispiel `Anmeldung 1`, und klicken Sie auf [[Umbenennen]].

#### Bereich zuordnen
Wählen Sie weiter unten auf der Seite in der Zeile des PCs den Bereich und das Telefon, das daneben steht. Klicken Sie auf [[Speichern]].

> Danach: In der Liste steht „verbunden“. Drucker, Zertifikat und die Knöpfe in T2med richtet der PC selbst ein.

> Klappt nicht: Warnt der Browser vor der Seite, lesen Sie die [Anleitung Schritt für Schritt](/hilfe/installation#teil-4).

## Neuen Drucker anlegen {#anlegen}

#### Drucker anschließen
Verbinden Sie den Drucker mit dem Praxisnetz und schalten Sie ihn ein.

#### Drucker suchen
Öffnen Sie **Einrichtung → Drucker → Drucker hinzufügen** und klicken Sie auf [[Netzwerk und USB durchsuchen]].

#### Anlegen
Klicken Sie in der Liste „Gefunden“ beim richtigen Drucker auf [[Anlegen]]. Wird er nicht gefunden, wählen Sie unter „Von Hand eintragen“ die Art und tippen seine Adresse ein, zum Beispiel `192.0.2.40`.

#### Testseite drucken
Klicken Sie beim Drucker auf die drei Punkte und dann auf [[Testseite]].

> Danach: Neben dem Drucker steht „bereit“, und die Testseite liegt im Fach.

> Tipp: Geben Sie dem Drucker in Ihrem Router eine feste Adresse. Sonst findet Praxisherz ihn nach einem Stromausfall vielleicht nicht mehr.

## Festlegen, welcher Drucker wofür da ist {#zuordnen}

#### Zuordnung öffnen
Öffnen Sie **Einrichtung → Drucker → „Wofür welcher Drucker?“**.

#### Drucker wählen
Wählen Sie je einen Drucker für Rechnungen und Briefe (A4), für Belege (Bondrucker) und für Etiketten. Was Sie nicht haben, lassen Sie leer.

#### Papier einstellen
Wählen Sie beim Bondrucker die Papierbreite und beim Etikettendrucker die Etikettengröße. Klicken Sie auf [[Zuordnung speichern]].

> Danach: Kasse, Terminzettel und Aufgaben drucken auf diesen Geräten.

> Klappt nicht: Ist der Ausdruck abgeschnitten, passt meist die Papierbreite oder die Etikettengröße nicht.

## Zwei Anmeldeplätze: eigener Drucker je PC {#je-pc}
So druckt jeder Platz auf dem Drucker, der daneben steht.

#### Beide Drucker anlegen
Legen Sie zuerst beide Drucker an: [Neuen Drucker anlegen](#anlegen).

#### Drucker je PC wählen
Öffnen Sie **Einrichtung → Arbeitsplätze → PCs**. Unter „Drucker je PC“ wählen Sie in der Zeile des PCs den Bondrucker, den Praxisdrucker und den Etikettendrucker. „(wie für alle)“ heißt: Es gilt die Zuordnung der ganzen Praxis.

#### Speichern
Klicken Sie auf [[Speichern]].

> Danach: Drucken Sie an jedem Platz einen Beleg zur Probe.

> Tipp: Ist ein Drucker heute kaputt, öffnen Sie an diesem PC **Mein Konto**. Unter „Drucker an diesem PC“ wählen Sie einen anderen und klicken auf [[Für heute speichern]]. Um Mitternacht gilt wieder die normale Einstellung.

> Klappt nicht: Fehlt die Auswahl, ist für diese Aufgabe erst ein Drucker angelegt.

## Der Drucker druckt nicht {#druckt-nicht}

#### Gerät ansehen
Ist der Drucker an? Liegt Papier darin? Steckt das Netzwerkkabel? Beim Bondrucker muss die bedruckbare Seite der Rolle zum Druckkopf zeigen.

#### Aufträge ansehen
Öffnen Sie **Einrichtung → Drucker** und klicken Sie auf [[Aufträge]]. Hängt dort ein Auftrag, klicken Sie auf [[Abbrechen]].

#### Testseite drucken
Klicken Sie auf [[Drucker]], beim Gerät auf die drei Punkte und dann auf [[Testseite]].

#### Zuordnung prüfen
Kommt die Testseite, aber kein Beleg? Dann ist der falsche Drucker gewählt: [Festlegen, welcher Drucker wofür da ist](#zuordnen).

> Danach: „Keine offenen Aufträge.“ heißt: Alles ist an den Drucker gegangen.

> Klappt nicht: Kommt auch keine Testseite, hat der Drucker meist eine neue Adresse. Entfernen Sie ihn und legen Sie ihn neu an.

## Rechnungen aus T2med kommen nicht an {#virtuell}
Praxisherz stellt eigene Drucker bereit, zum Beispiel „vKasse“. Was T2med dorthin druckt, landet im passenden Programm und nicht auf Papier.

Der Drucker „Hausbesuch“ ist nur für [Medikationsplan und Impfliste](/hilfe/hausbesuche#ausdrucke) eines Patienten. Drucken Sie nichts anderes dorthin.

#### Drucker in Windows prüfen
Öffnen Sie in Windows die Liste der Drucker. Dort muss „vKasse“ stehen. Fehlt er, ist der PC noch nicht verbunden: [Neuen PC verbinden](#pc).

#### Firewall prüfen
Öffnen Sie **Einrichtung → Sicherheit → Firewall**. Die Freigabe für die virtuellen Drucker (IPP, 631) muss für das Netz Ihrer PCs eingeschaltet sein.

#### Drucker neu abgleichen
Öffnen Sie **Einrichtung → Drucker → Virtuelle Drucker** und klicken Sie auf [[Virtuelle Drucker der Module abgleichen]].

> Danach: Drucken Sie in T2med eine Rechnung auf „vKasse“. Sie erscheint in der Kasse unter den offenen Rechnungen.
