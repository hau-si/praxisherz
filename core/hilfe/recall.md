---
titel: Recall: an Termine erinnern
kurz: Patienten für eine Erinnerung vormerken, eine Liste aus T2med einlesen und die Nachrichten verschicken.
gruppe: Im Praxisalltag
reihe: 106
suche: recall von selbst automatisch tagesliste nachfassen vorschläge aortenscreening kontrolltermin erinnern erinnerung wieder einbestellen einbestellung impfung grippeimpfung vorsorge gesundheitsuntersuchung kontrolle liste csv einlesen massenversand sms e-mail zustimmung einwilligung abmelden warteliste
programm: /verwaltung/recall
symbol: glocke
seiten: /verwaltung/recall?neu=1#vormerken /verwaltung/recall?ansicht=einlesen#liste /verwaltung/recall?ansicht=einstellungen#einstellen /verwaltung/recall?vorschlag=1#vorschlaege
stand: 27.12.2026
---
Mit dem Recall laden Sie Patienten zur richtigen Zeit wieder ein, zum Beispiel zur Impfung. Sie finden ihn unter **Praxis → Recall**.

**Ohne Zustimmung geht nichts hinaus.** Wer nicht Ja gesagt hat, bekommt keine Nachricht. In der Nachricht steht nie der Name des Patienten.

## Einen Patienten vormerken {#vormerken}

#### Patienten suchen
Klicken Sie auf das Plus („Patient vormerken“) und suchen Sie den Patienten.

#### Anlass und Datum
Wählen Sie den Anlass, zum Beispiel „Grippeimpfung“, und wann er wieder dran ist. Für den Abstand genügt ein Klick, zum Beispiel auf „12 Monate“.

#### Zustimmung prüfen
Steht dort „Noch nicht gefragt“, fragen Sie den Patienten. Sagt er Ja, klicken Sie auf [[Zustimmung eintragen]].

#### Vormerken
Klicken Sie auf [[Vormerken]].

> Achtung: Vertretungspatienten bekommen keine Erinnerung. Vorgemerktes ruht, bis Sie die Marke im [Verzeichnis](/hilfe/verzeichnis#vertretung) zurücknehmen.

## Viele auf einmal: Liste aus T2med einlesen {#liste}

#### Liste in T2med speichern
Machen Sie in T2med eine Patientensuche und speichern Sie das Ergebnis als CSV-Datei. Die Spalte mit der Patientennummer muss dabei sein.

#### Datei hineinziehen
Klicken Sie auf [[Liste einlesen]]. Ziehen Sie die Datei in das Feld oder klicken Sie auf [[Datei auswählen]].

#### Prüfen und Anlass wählen
Praxisherz zeigt, wie viele Patienten es gefunden hat und wer noch nicht zugestimmt hat. Wählen Sie den Anlass und merken Sie die Patienten mit dem Knopf darunter vor.

> Danach: Es ist noch keine Nachricht verschickt. Das machen Sie im nächsten Abschnitt.

> Tipp: Löschen Sie die CSV-Datei danach vom PC. Darin stehen Patientendaten.

## Erinnerungen verschicken {#schicken}

#### Karte des Anlasses ansehen
Jeder Anlass hat eine Karte. Sie zeigt, wie viele Patienten fällig sind. „ohne Ja“ heißt: Zustimmung fehlt.

![Karten der Anlässe mit der Zahl der fälligen Patienten und dem Knopf zum Schicken](recall.png "Der grüne Knopf nennt, wie viele Nachrichten hinausgehen")

#### Schicken
Klicken Sie auf den grünen Knopf mit der Zahl, zum Beispiel „2 schicken“, und bestätigen Sie.

#### Nach und nach
Praxisherz verschickt langsam und nur zu den eingestellten Zeiten. So klingelt das Telefon nicht bei allen gleichzeitig. Mit [[Anhalten]] stoppen Sie den Rest. Nach dem [Zurückholen einer Sicherung](/hilfe/sicherung#zurueckholen) hält Praxisherz von selbst an, bis ein Admin bestätigt.

#### Anrufen, wo keine Nachricht ankommt
Unter „Bitte anrufen“ stehen Patienten, die Praxisherz nicht erreichen konnte. Nach dem Anruf klicken Sie auf den Haken („Angerufen“). Kam eine E-Mail zurück, steht das dabei. Prüfen Sie dann die Adresse oder schicken Sie eine SMS.

#### Noch einmal erinnern
Meldet sich jemand vier Wochen lang nicht, steht er einmal wieder unter „fällig“. Danach steht er unter „Bitte anrufen“. Mehr als zwei Nachrichten bekommt niemand.

> Danach: Unter [[Verlauf]] sehen Sie, was wann hinausging.

## Termin dazu vergeben {#termin}

#### Am Tresen
Öffnen Sie im Kalender „Termin vergeben“. Oben steht „Offen im Recall“ mit einem Knopf je Erinnerung. Ein Klick stellt die Zeit ein.

> Danach: Ist der Termin vergeben, ist die Erinnerung erledigt. Wird er abgesagt oder erscheint der Patient nicht, kommt sie wieder.

#### Über die Warteliste
Nimmt jemand über die Warteliste im Kalender einen Termin an, hakt Praxisherz die passende Erinnerung von selbst ab. Dazu muss am Anlass die Terminart gewählt sein (Stift am Anlass, „Terminart im Kalender“). Andere Erinnerungen des Patienten bleiben offen.

> Gut zu wissen: Unter „Erledigt“ steht, warum abgehakt wurde. Mit dem Pfeil nehmen Sie es zurück.

> Klappt nicht: Hat der Anlass keine Terminart oder passen mehrere, steht beim Patienten „Hat Termin am …“. Gehört der Termin dazu, klicken Sie auf [[Abhaken]].

#### Mit Fragebogen
Hat die Auswertung zum Kontrolltermin eingeladen, setzt Praxisherz den Link zum Fragebogen an die Stelle `{{fragebogen}}` im Text. Ist er zu lang für die SMS, geht nur der Terminlink hinaus; der Fragebogen folgt nach der Buchung.

#### Patient wählt selbst
Wählen Sie am Anlass eine Terminart. Dann steht in jeder Nachricht ein eigener Link zu den freien Zeiten. Das geht nur mit Terminarten, die Sie im Kalender für Terminlinks eingerichtet haben.

## Gesundheitsuntersuchung: jeder in seinem Abstand {#abstand}

#### Es zählt das Kalenderjahr
War die letzte Untersuchung im September 2025, steht die nächste ab dem 1. Januar wieder zu: bei jedem Jahr 2026, bei alle 2 Jahre 2027, bei der KV 2028.

#### Mit dem Modul Auswertung
Den Abstand und die letzte Untersuchung liefert das Modul Auswertung. Am Eintrag steht dann zum Beispiel „alle 2 Jahre (HZV)“. Alle Eingeschriebenen merken Sie dort unter **Patienten → Listen → Vorsorge** mit einem Klick vor. Klicken Sie später noch einmal, zum Beispiel nach neuen Einschreibungen: Praxisherz passt dann auch die Abstände an.

#### Von Hand
Klicken Sie am Eintrag auf den Kalender („Datum und Abstand“) und wählen Sie den Abstand. Ist die letzte Untersuchung bekannt und der Eintrag erst später fällig, geht das Datum mit. Ihre Wahl bleibt, auch „wie der Anlass“.

> Gut zu wissen: Was schon fällig ist oder einen Termin hat, wird nie verschoben. Der neue Abstand gilt dann ab dem nächsten Mal. Hat der Kalender den Termin vergeben, zählt der Tag des Termins: Bei einem Termin im Januar ist das schon das neue Jahr.

## Vorschläge nach Alter {#vorschlaege}

#### Liste öffnen
Unten auf der Recall-Seite steht „Vorschläge nach Alter“, zum Beispiel für Männer ab 65 das Aortenscreening.

#### Auswählen
Sehen Sie in der Akte nach, ob die Untersuchung schon war. Haken Sie an, wer erinnert werden soll, und klicken Sie auf [[Angehakte vormerken]]. Von selbst merkt Praxisherz hier niemanden vor.

## Von selbst verschicken {#selbst}

#### Einschalten
Das kann nur ein Admin, für jeden Anlass einzeln: Stift am Anlass, Haken bei „Von selbst verschicken“. Ab Werk ist das aus.

#### Morgens ansehen
Oben auf der Recall-Seite steht, wer heute eine Nachricht bekommt. Sie geht erst drei Stunden später hinaus. Mit dem Kreuz nehmen Sie einen Patienten heraus, mit [[Heute nicht]] alle.

## Einmal einrichten {#einstellen}

#### Voraussetzungen
Sie brauchen eine Verbindung für E-Mail oder SMS unter **Einrichtung → Verbindungen** und das Modul Fragebogen mit eingerichtetem Briefkasten. Über den Briefkasten läuft der Link zum Abmelden.

#### Zeiten und Menge
Öffnen Sie **Praxis → Recall → Einstellungen**. Legen Sie fest, zu welchen Uhrzeiten und wie viele Nachrichten in der Stunde hinausgehen.

#### Texte und Anlässe
Lesen Sie die Texte einmal durch und passen Sie sie an. Mit dem Plus („Neuer Anlass“) ergänzen Sie, was Ihrer Praxis fehlt.
