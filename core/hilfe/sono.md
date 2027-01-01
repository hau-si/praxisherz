---
titel: Sono: Untersuchung und Befund
kurz: Untersuchung auf das Gerät schicken, Bilder und Befund in die Akte bringen und ein neues Sonogerät verbinden.
gruppe: Im Praxisalltag
reihe: 100
suche: sono ultraschall sonographie untersuchung befund befundung bilder bild messwerte warteliste worklist gerät sonogerät verbinden anschließen dicom ae titel port 11112 11113 textbausteine normalbefund vorbefund pdf akte abdomen schilddrüse kontrolle bilder kommen nicht an frühere finden suchen vorgänge bausteine ändern satz normal auffällig
programm: /sono/
symbol: sono-abdomen
seiten: /sono/einstellungen#geraet /sono/bausteine#bausteine /sono/vorgaenge#finden
stand: 01.01.2027
---
Praxisherz schickt den Patienten auf die Liste des Sonogeräts, nimmt die Bilder an und hilft beim Befund. Öffnen Sie links [[Sono]]. Die Beurteilung bleibt immer Ihre.

## Untersuchen und befunden {#befund}

#### Untersuchung anlegen
Klicken Sie in T2med beim Patienten auf „Sono“. Oder klicken Sie in Praxisherz auf das runde Plus („Neue Untersuchung“) und suchen den Patienten. Wählen Sie Untersuchung und Gerät und klicken Sie auf [[Auf die Warteliste des Geräts]].

#### Am Gerät untersuchen
Wählen Sie am Gerät den Patienten aus der Liste. Name und Geburtsdatum müssen Sie dort nicht eintippen. Speichern Sie die Bilder wie gewohnt und beenden Sie die Untersuchung.

#### Bilder ansehen
Die Bilder erscheinen nach kurzer Zeit bei der Untersuchung. Ein Klick macht ein Bild groß. Mit dem Haken kommt es in das PDF, höchstens zwölf Bilder.

#### Befund ändern, wo nötig
Der Normalbefund steht schon da, oder der letzte Befund derselben Untersuchung. Klicken Sie nur an, was anders ist. Messwerte vom Gerät tragen die Marke „Gerät“. Lesen Sie den Text einmal ganz durch.

#### In die Akte schicken
Prüfen Sie Beurteilung, Procedere und Leistung. Klicken Sie dann auf [[In die Akte]] oder auf [[Akte und nächste]].

![Untersuchung mit Bildern, Befund und dem Knopf „In die Akte“](sono-befund.png "Klicken Sie nur das an, was vom Normalbefund abweicht")

> Danach: PDF und Eintrag stehen in T2med in der Akte. Die Untersuchung hat die Marke „in T2med“.

> Tipp: Eigene Sätze und Vorschläge ändern Sie unter [[Bausteine]].

## Kontrolltermin geben und an die Kasse {#weiter}

#### Kontrolltermin
Haben Sie im Befund eine Kontrolle vereinbart, steht nach dem Abschluss der Knopf [[Kontrolltermin geben]]. Der Kalender öffnet sich mit dem Patienten und dem richtigen Tag.

#### Selbstzahler
Unter „Bausteine“ haken Sie einmal je Untersuchung an, welche Leistungen der Kasse dazugehören. Am Befund steht dann [[An die Kasse]]. Dort sind die Leistungen schon angehakt.

## Frühere Untersuchung finden {#finden}

#### Suchen
Klicken Sie auf [[Vorgänge]]. Tippen Sie Name, Patientennummer oder Geburtsdatum ein. Oben grenzen Sie Zeitraum und Untersuchung ein.

#### Öffnen
Klicken Sie auf den Namen.

> Klappt nicht: Kein Treffer? Klicken Sie auf [[In allen Zeiträumen suchen]].

## Sätze im Befund ändern {#bausteine}
Dafür brauchen Sie das Recht für die Bausteine.

#### Untersuchung wählen
Klicken Sie auf [[Bausteine]] und oben auf die Untersuchung. Links wählen Sie den Abschnitt, zum Beispiel ein Organ.

#### Sätze ändern
„Normal“ ist beim Befunden vorgewählt. „Auffällig“ erscheint in der Beurteilung. Dazu können Sie eine Diagnose eintragen. Die mitgelieferten Codes sind nur Vorschläge, bitte prüfen.

#### Speichern
Klicken Sie auf [[Speichern]]. Schon geschriebene Befunde ändern sich nicht.

> Tipp: Mit [[Zurück zur mitgelieferten Fassung]] verwerfen Sie Ihre Änderungen an dieser Untersuchung.

## Ein Sonogerät verbinden {#geraet}
Das macht der Admin einmal je Gerät. Sie brauchen Zugang zu den Netzwerk-Einstellungen am Gerät; oft hilft dabei der Kundendienst des Herstellers.

#### Gerät in Praxisherz anlegen
Öffnen Sie in Sono oben „Einstellungen“ (Zahnrad) und dort „Sonogeräte“. Klicken Sie auf das Plus („Gerät hinzufügen“). Tragen Sie eine Bezeichnung und den Namen des Geräts ein. Dieser Name heißt am Gerät „AE Title“. Klicken Sie auf [[Hinzufügen]].

#### Werte am Gerät eintragen
Klicken Sie beim neuen Gerät auf den Stift („Bearbeiten und Anleitung“). Dort steht genau, was am Gerät einzutragen ist. Nehmen Sie die Adresse mit Zahlen, nicht den Namen des Servers:

| Am Gerät | Wert |
|---|---|
| Adresse des Servers | die IP-Adresse von Praxisherz, zum Beispiel 192.0.2.10 |
| AE Title des Servers | steht in der Anleitung, zum Beispiel PHSONO1 |
| Port der Warteliste | 11112 |
| Port für Bilder und Messwerte | 11113 |

#### Netz erlauben
Öffnen Sie **Einrichtung → Sicherheit → Firewall**. Bei „Ports der Module“ müssen die Ports 11112 und 11113 von Sono angehakt sein. Auf neuen Servern ist das von selbst so. Fehlen die Haken, setzen Sie sie, klicken auf [[Firewall laden]] und dann auf [[Firewall bestätigen]].

#### Speichern-Taste am Gerät prüfen
Am Gerät muss eingestellt sein, dass gespeicherte Bilder an den Server gehen. Sonst bleiben sie nur im Gerät.

#### Ausprobieren
Machen Sie eine Untersuchung mit einem erfundenen Namen. In den Einstellungen steht beim Gerät dann „zuletzt heute“ und die Uhrzeit.

> Klappt nicht: Steht dort „Noch nichts empfangen“, stimmt meist die Adresse, der AE Title oder die Firewall nicht. Vergleichen Sie jeden Wert einzeln.
