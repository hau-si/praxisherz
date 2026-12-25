---
titel: Abrechnung auswerten
kurz: Die Statistiken aus T2med je Quartal einlesen und sehen, was sich geändert hat.
gruppe: Team und Praxis
reihe: 155
suche: auswertung statistik abrechnung controlling quartal ebm hzv goä ziffern export csv einlesen vergleich vorjahr arztkontakte 0000 summe auszahlung zuschläge vorhaltepauschale 03040 laborbonus voraussetzungen regelstand 97009 grundpauschale schätzung
programm: /auswertung/
symbol: statistik
seiten: /auswertung/einlesen#einlesen /auswertung/zuschlaege#zuschlaege /auswertung/zuschlaege?ansicht=voraussetzungen#voraussetzungen
stand: 25.12.2026
---
Das Modul „Auswertung“ vergleicht die Abrechnungsstatistik eines Quartals mit dem Vorjahr. Es zeigt, welche Ziffern deutlich häufiger oder seltener vorkommen, neu sind oder fehlen. Dafür braucht es drei Dateien aus T2med.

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

## Was die Hinweise bedeuten {#hinweise}
Ein Hinweis heißt nur: Diese Zahl hat sich deutlich geändert. Den Grund zeigt sie nicht. In T2med sehen Sie in der Statistik per Doppelklick auf die Anzahl, bei welchen Patienten die Ziffer steht.

- **Vergleich:** Verglichen wird mit demselben Quartal im Vorjahr. Fehlt es, nimmt Praxisherz das Quartal davor. Dann schwankt manches schon wegen der Jahreszeit.
- **EBM:** Verglichen wird auch die Anzahl je Versichertenpauschale. Waren insgesamt weniger Patienten da, ist das allein kein Hinweis.
- **HZV:** Verglichen wird die Anzahl je Arztkontakt (0000) im selben Vertrag.
- **Privat:** Eine Zahl der Patienten steht nicht in der Datei. Deshalb zählt nur die Anzahl selbst.
- **Laufendes Quartal:** Praxisherz zeigt den Zwischenstand, aber nie „weniger“.

Ist alles in Ordnung, klicken Sie auf [[Geprüft, ist in Ordnung]]. Ändert sich die Zahl später, steht der Hinweis wieder da.

### Arztkontakte (0000) sind keine Patientenzahl
Die Ziffer 0000 wird bei jedem Arztkontakt angesetzt. Abgerechnet wird sie in der Regel nur einmal im Quartal. Wie viele HZV-Patienten da waren, steht nicht in der Datei.

## Was die Summen bedeuten {#summen}
Die Beträge sind die Summen, wie sie in der Statistik stehen. Sie sind **nicht der Auszahlungsbetrag**. Es fehlen Abzüge und Zuschläge der KV (Quotierung, Vorhaltepauschale) und die HZV-Grundpauschalen. Was davon voraussichtlich dazukommt, steht unter [[Zuschläge]].

## Was voraussichtlich dazukommt {#zuschlaege}
Manche Ziffern setzen KV und HÄVG selbst zu. In der Statistik fehlen sie. Unter [[Zuschläge]] schätzt Praxisherz diese Beträge. Ein Klick auf eine Zeile zeigt Rechenweg und Quelle.

#### Angaben eintragen
Füllen Sie in den Einstellungen „Zuschläge der KV“ und „HZV-Pauschalen“ aus. Das kann nur der Admin.

#### Zahlen zum Quartal
Unter [[Zahlen zum Quartal]] stehen Zahlen, die sich jedes Quartal ändern, zum Beispiel die Eingeschriebenen je HZV-Vertrag. Zahlen aus dem Vorquartal schlägt Praxisherz nur vor.

> Achtung: Das ist eine Schätzung, nicht der Honorarbescheid. „Näherung“ heißt: Die Datei oder die Veröffentlichung reicht nicht für eine genaue Rechnung.

- **Bitte eintragen:** Hier fehlt eine Angabe. Der Posten ist noch nicht gerechnet.
- **Freiwillig:** Diese Felder dürfen leer bleiben.
- **Regeln geprüft am:** So aktuell sind Beträge und Voraussetzungen. Steht dort eine Warnung, können sie veraltet sein. Neue Regeln kommen mit einer neuen Version des Moduls.
- **Eigener Betrag:** Unter „Beträge und Regelstand“ lässt sich jeder Betrag ändern und auf die Vorgabe zurücksetzen.

## Die 10 Voraussetzungen der Vorhaltepauschale {#voraussetzungen}
Ab zwei erfüllten Voraussetzungen gibt es einen Zuschlag, ab acht einen höheren. Unter [[Vorhaltepauschale]] steht je Punkt, welcher Anteil der Fälle erreicht ist und welcher nötig ist. Das Fragezeichen nennt die Ziffern.

- **Knapp:** Der Anteil liegt höchstens einen halben Prozentpunkt neben der Schwelle.
- **Offen:** Hier fehlt eine Angabe. Offene Punkte zählen nicht als erfüllt. Der Zuschlag kann dann höher sein.

Praxisherz zählt nur, was in der Statistik steht. Eintragen dürfen Sie nur, was wirklich erbracht wurde und für den Patienten nötig war.

## Was gespeichert wird {#daten}
Gespeichert werden je Ziffer nur Anzahl und Summe und wie oft jeder Arzt sie eingetragen hat. Die Datei selbst bleibt nicht auf dem Server. Eine Datei mit Angaben zu Patienten lehnt Praxisherz ab. LANR und BSNR übernimmt es nicht.

Zahlen je Benutzer, also auch je MFA, sind ausgeschaltet. Das wäre eine Leistungskontrolle von Beschäftigten. Wer sie einschaltet, sollte das vorher im Team klären.
