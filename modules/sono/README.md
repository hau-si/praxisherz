# Sono – Modul von Praxisherz

Ultraschall ohne Abtippen: Patient aus T2med auf die Warteliste des Sonogeräts, Bilder zurück in den Netzwerkordner, Befund zusammenklicken, PDF und Eintrag in die Akte.

Aktuelle Version und Änderungen: [Release-Notizen](RELEASE.md) (Zweig `beta`). Teil von [Praxisherz](../../README.md); Basis und andere Module stehen dort.

![sono-start](../../docs/screenshots/sono-start.png)

![sono-vergleich](../../docs/screenshots/sono-vergleich.png)

![sono-geraete](../../docs/screenshots/sono-geraete.png)

![sono-bausteine](../../docs/screenshots/sono-bausteine.png)

**Muster-Befund** (Sonographie Abdomen, Layout C, erfundene Daten): [PDF](../../docs/beispiele/sono-befund-abdomen.pdf)

![sono-befund](../../docs/screenshots/sono-befund.png)

## Was es kann

- **Warteliste am Gerät:** Der Knopf „Sono“ in der T2med-Akte legt den Patienten auf die Warteliste des Sonogeräts (DICOM Worklist). Kein Eintippen am Gerät. Ohne Aufruf aus T2med: oben den Patienten im Verzeichnis (Praxis → Verzeichnis) suchen oder von Hand eingeben (mit Patientennummer geht der Befund auch ohne Aufruf in die Akte, wenn in der Basis der Device Flow für Sono eingeschaltet ist: Einrichtung → T2med → Zugang je Modul).
- **Bilder zurück:** Das Gerät schickt Bilder und Clips an Praxisherz. Bilder werden als JPEG gespeichert, Clips als MP4 – oder als Einzelbilder (einstellbar).
- **Organe anklicken:** Über dem Befund (Abdomen, Nieren und Harnwege) stehen Organsymbole; ein Klick öffnet die Bausteine des Organs, Auffälliges zuerst, gelb markiert ist, was auffällig ist.
- **Netzwerkordner:** Alles liegt im Netzwerkspeicher, ein Ordner je Patientennummer aus T2med, darin je Untersuchung ein Ordner mit Datum.
- **Schallbedingungen** bei jeder Untersuchung (gut oder eingeschränkt beurteilbar); im Akteneintrag steht jedes Organ in einer eigenen Zeile, die Beurteilung abgesetzt darunter.
- **Leistung:** Kasse oder Privat wählen, die Ziffern der Untersuchung sind vorbelegt (unter „Bausteine“ änderbar, bei Beinvenen mit rechts/links) und gehen als Zeile „Leistung“ an T2med.
- **Befundseite mit kurzer Übersicht:** oben eine Leiste, die beim Scrollen stehen bleibt (Untersuchungsart, „Alles normal“, PDF, „In die Akte“, „Akte und nächste“), darunter je Organ eine Zeile mit Kurztext und Messwert. Ein Klick auf die Zeile zeigt Bausteine, freien Text und Herde dieses Organs. „Akte und nächste“ überträgt und öffnet gleich die nächste offene Untersuchung; klappt die Übertragung nicht, bleibt die Seite stehen. Ist derselbe Befund in zwei Fenstern offen, überschreibt das ältere nichts, sondern bittet um Neuladen.
- **Bilder:** bis sechs Bilder als Streifen über dem Befund, ab sieben als eigene Spalte rechts daneben (nur, wenn daneben genug Platz für den Befund bleibt, etwa ab 1400 Pixel Fensterbreite; sonst immer als Streifen zum Wischen). Klick = groß, Haken = im PDF.
- **Herde:** Knoten, Zysten, Hämangiome, Raumforderungen usw. mit Lage und drei Maßen in mm; das Volumen wird errechnet (a × b × c × 0,52). Gibt es einen Vorbefund, stehen die letzten Maße mit Datum daneben. Relevantes Wachstum = mindestens zwei Durchmesser um 20 % und 2 mm größer oder das Volumen um mehr als 50 %. „1,8 cm“ wird in 18 mm umgerechnet. Ungewöhnliche Maße (180 statt 18 mm, Zentimeter statt Millimeter) und nicht lesbare Eingaben („<18“) werden vor dem Übertragen nachgefragt.
- **TIRADS-Rechner für Schilddrüsenknoten (Vorgabe aus, nur zu Testzwecken – kein geprüftes Medizinprodukt; ein Admin muss dem einmal zustimmen):** errechnet aus Aufbau, Echogenität, Form, Rand, Mikrokalk, Lymphknoten und Maßen die EU-TIRADS-Stufe und schlägt Kontrolle oder Überweisung vor. Stufe und Vorschlag kommen erst mit „Übernehmen“ in den Befund; ändert sich danach eine Angabe und damit das Ergebnis, muss neu übernommen werden. Fehlt etwas oder widersprechen sich Angaben, gibt es kein Ergebnis. Die Stufe lässt sich jederzeit von Hand wählen. Größen und Abstände sind unter **Einstellungen → TIRADS-Rechner** änderbar.
- **Vorgehen nie vorbelegt:** Das Procedere beginnt bei jeder Untersuchung leer. Vorschläge und das Procedere vom letzten Mal stehen zum Anklicken daneben, ebenso eine früher selbst geschriebene Beurteilung. Eine ergänzte Beurteilung behält den eigenen Zusatz; der Vorschlagsteil darin geht bei Änderungen mit. Nennt ein geänderter Text noch frühere Maße oder eine frühere Stufe, wird vor dem Übertragen nachgefragt.
- **Befund zusammenklicken:** Abdomen, Urogenital, Carotis-Duplex, Echokardiographie, Beinvenen, Schilddrüse, Thoraxsonographie, Aortenscreening, freier Befund. Gibt es zum Patienten einen Vorbefund derselben Untersuchung, ist dieser vorbelegt (mit Hinweis), sonst der Normalbefund. Der Normalbefund ist vorgewählt; nur das Auffällige wird angeklickt. Die Bausteine lassen sich ändern (Seite „Bausteine“: Abschnitte links, rechts eine Tabelle mit Art, Text, ICD-Code, Dauer/akut und Seite R/L/B).
- **Messwerte vom Gerät** stehen von selbst im Befund. Genormte Echo-Messwerte (z. B. LVEDD, EF, TAPSE) werden ohne Zuordnung erkannt; für alle anderen wird je Gerät einmal zugeordnet, welcher Messwert wohin gehört. Das Profil lässt sich exportieren und einlesen.
- **Unklare Einheit:** Fehlt bei einem Messwert die Einheit oder passt sie nicht, steht er nicht von selbst im Befund. Unter „Messwerte bestätigen“ sehen Sie den Wert des Geräts und klicken die richtige Einheit an (z. B. „4,8 cm = 48 mm“). Kommt das immer wieder vor, ordnet der Admin den Wert einmal mit Faktor zu. Gab es in derselben Untersuchung schon eine Messung mit Einheit, steht sie mit zur Wahl.
- **Mehrere Geräte**, jedes einem Arbeitsplatz zuordenbar (dort vorgewählt). Arbeitsplätze wie die Anmeldung lassen sich ohne festes Gerät führen: dort wird das Gerät bei jeder Untersuchung gewählt.
- **Vorgänge:** alle Untersuchungen als Tabelle, auch alle übernommenen alten (Marke „Importiert“). Bedient wie die Vorgänge der Kasse: Tag, Woche, Monat, Jahr oder Alle, Pfeile, Datum und „Heute“, Stand und Untersuchung zum Anklicken, die Suche wirkt beim Tippen. Die Liste links zeigt die letzten 14 Tage und alle offenen; Enter im Suchfeld sucht dort in allen.
- **Voruntersuchungen:** frühere Befunde und Bilder desselben Patienten mit einem Klick daneben; frühere Messwerte stehen am Eingabefeld. Auch übernommene Bilder aus alten Ordnern erscheinen dort (gleiche Patientennummer, sonst Name und Geburtsdatum); sie haben keinen Befundtext.
- **Übernommene Bilder zuordnen und befunden:** Wird ein Patient einmal aus T2med in Sono geöffnet, bekommen alle übernommenen Untersuchungen mit seiner Patientennummer Name, Geburtsdatum und Geschlecht (so findet die Suche sie). An einer übernommenen Untersuchung legt „Befund anlegen“ eine neue Untersuchung mit Kopien der Bilder an; den Befund schreibt man dort wie gewohnt und überträgt ihn bei Bedarf an T2med. T2med erlaubt keine Suche nach der Patientennummer, deshalb geht die Zuordnung nur über den Aufruf aus T2med. Nach Freigabe durch T2med lässt sich ein Befund auch ohne Aufruf aus der Akte übertragen (Einstellung, nutzt die Anmeldung der Basis: Suche nach Name und Geburtsdatum, nur mit gleicher Patientennummer).
- **Anamnese:** Ein Abschnitt „Anamnese“ geht als eigene Anamnese-Zeile in die T2med-Akte.
- **PDF und T2med:** PDF mit den gewählten Bildern als Dokument und ein Sono-Eintrag in die Akte (Karteikartentyp „s“ wie in T2med, änderbar); auf Wunsch die Bilder zusätzlich als eigenes PDF (eine Seite je Bild) oder als mehrseitige TIFF-Datei (bei T2med nicht dokumentiert). Übertragen wird erst mit „In die Akte“ oder „Akte und nächste“ (Recht `befund`, für die MFA nicht vorgewählt).
- **Diagnosen und Procedere:** An einem Baustein kann eine Diagnose hängen (ICD-Code, akut oder Dauerdiagnose). Sie geht als gesichert an T2med, eine Dauerdiagnose je Patient nur beim ersten Mal. Das Procedere (z. B. „Kontrolle in 6 Monaten“) wird im Befund gewählt und ebenfalls übertragen.
- **Kasse oder Privat laut Verzeichnis:** Steht beim Patienten die Versicherung (gesetzlich oder HZV = Kasse, privat = Privat), ist die Leistung danach vorgewählt, mit dem Vermerk „laut Verzeichnis“. Ein Klick ändert sie; eine gespeicherte Wahl bleibt. Nur mit Patientennummer.
- **Kontrolle mit einem Klick:** Unter dem Procedere stehen „6 Wochen“, „3 Monate“, „6 Monate“, „12 Monate“ und „2 Jahre“. Ein Klick trägt die Kontrolle ein oder tauscht den Abstand; der übrige Text bleibt, der Termin für den Recall geht mit. „keine Kontrolle“ nimmt sie wieder heraus.
- **Kontrolltermin geben und an die Kasse:** Am abgeschlossenen Befund öffnet ein Klick den Kalender mit Patient und Wunschzeit, ein zweiter die Kasse mit den hinterlegten Leistungen für Selbstzahler.
- **Kontrolle vormerken:** Steht im Procedere eine Kontrolle mit Abstand („Kontrolle Sono Schilddrüse in 6 Monaten“, auch Wochen oder Jahre; bei „3–5 Jahren“ zählt der frühere Termin, bei mehreren Kontrollen die früheste), steht darunter vor dem Abschluss eine Zeile wie „Recall: Ultraschallkontrolle Schilddrüse, Juni 2027“ mit änderbarem Termin und Haken. Beim Abschluss kommt die Kontrolle auf die Liste unter **Praxis → Recall**; verschickt wird dort erst nach einem Klick und nur mit Einwilligung des Patienten. Die nächste Untersuchung derselben Art erledigt sie; wird eine Untersuchung gelöscht, geht auch ihre Kontrolle aus dem Recall. Nicht vorgemerkt werden Kontrollen ohne Ultraschall („TSH-Kontrolle“, „Kontrolle Labor“), in einer anderen Praxis oder nur bei Bedarf. Zwischen „Kontrolle“ und dem Abstand darf kein Komma stehen. Nötig sind Patientennummer und Geburtsdatum. Abstellen unter **Einstellungen → Kontrolle vormerken** (dann ist der Haken leer).
- **Befund-PDF in drei Aussehen** mit dem Praxislogo aus Einrichtung → Praxisdaten; in den Einstellungen zeigt ein Beispiel das gewählte Aussehen.
- **Bilder auslagern:** Nach einer einstellbaren Zeit liegen die großen Dateien nur noch im Netzwerkordner, auf dem Server bleibt die Vorschau. „Bilder holen“ bringt sie für den Vergleich zurück.
- **Schnellstart und Archiv:** weitere Knöpfe in T2med – „Schnellstart“ setzt den Patienten mit einem Klick auf die Warteliste (Untersuchung je Knopf einstellbar), „Archiv“ zeigt seine bisherigen Untersuchungen.
- **Alte Bilder übernehmen:** vorhandene Bilderordner einlesen (JPEG, PNG, MP4, DICOM, Patientenangaben aus GDT).
- **Weg in die Akte:** Aufruf aus T2med (FHIR, bis 4 Stunden), sonst Device Flow (nur mit Freigabe durch T2med), sonst GDT – je nachdem, was unter Einrichtung → T2med → Zugang je Modul an ist. Per GDT fehlen kodierte Diagnosen und Bilder als eigenes Dokument; das steht dann an der Untersuchung.

## Was man braucht

- Ein Sonogerät mit Netzwerkanschluss und freigeschalteter DICOM-Funktion (Worklist und Storage; für Messwerte zusätzlich „Structured Report“). Bei manchen Herstellern ist das eine kostenpflichtige Option.
- T2med mit eingerichteter Verbindung (Einrichtung → T2med) und den Praxisherz-Agent am Arbeitsplatz.
- Für die Ablage: einen Netzwerkspeicher unter Einrichtung → Verbindungen, für Sono freigegeben.

## Einrichten

1. **Einrichtung → Module:** „Sono“ installieren.
2. **Sono → Einstellungen → Sonogerät → „Gerät hinzufügen“:** Bezeichnung und den Namen des Geräts (AE-Titel) eintragen. Danach zeigt die Seite die Werte, die am Gerät einzutragen sind, und die Anleitung für den Hersteller ([Anleitungen](docs/GERAETE.md)).
3. **Einrichtung → Sicherheit → Firewall:** die Ports 11112 und 11113 müssen für das Netz offen sein, in dem das Gerät steht (auf neuen Servern von selbst, bis ein Admin die Firewall eingrenzt).
4. **Einrichtung → T2med → Drittanbieter:** die Einstiege im Eintrag „Praxisherz“ von T2med: „Sono“ (`aktion=sono`; das Archiv des Patienten öffnet der Knopf auf „Neue Untersuchung“) und die Schnellstarts (`aktion=sono-schnell-1` bis `-3`; welche Untersuchung, steht in Sono → Einstellungen → In die Akte).
5. **Sono → Einstellungen → Bilder:** Netzwerkspeicher wählen; Clips als Film oder Einzelbilder. Wie lange Bilder auf dem Server bleiben, stellt ein Admin unter **Einrichtung → Übersichten** ein (ab Werk unbegrenzt; bitte die Ordner im Netzwerkordner nicht umbenennen, sonst lassen sich ausgelagerte Bilder nicht zurückholen). Wie lange Aufträge auf der Warteliste stehen, steht unter **Einstellungen → Aufbewahrung**.
6. Nach der ersten Untersuchung mit Messungen: **Einstellungen → Sonogerät → Messwerte** – die Messwerte des Geräts den Standardwerten zuordnen.
7. Nur für die Schilddrüse und nur, wenn gewünscht: **Einstellungen → TIRADS-Rechner** – Regeln und Werte fachlich prüfen, „fachlich geprüft“ anhaken und einschalten (Name und Tag werden gemerkt).

## Rechte

Vergeben unter Einrichtung → Benutzer und Gruppen (je Gruppe, einzelne Benutzer abweichend). Admins des Moduls dürfen alles.

- **Untersuchung anlegen (Warteliste des Geräts) und Bilder ansehen** (`auftrag`, für die MFA vorgewählt)
- **Befund schreiben, an T2med übertragen, Untersuchungen löschen** (`befund`; ärztliche Aufgabe, für die MFA nicht vorgewählt)
- **Befundbausteine ändern** (`bausteine`)
- Einstellungen: nur Admins.

## Stand

Im Praxisalltag erprobt und im produktiven Einsatz. Die Befundbausteine sind Vorschläge und ersetzen nicht die ärztliche Prüfung des Befunds. Die Regeln und Grenzwerte des TIRADS-Rechners sind nicht am Wortlaut der Leitlinien geprüft; ob Praxisherz mit eingeschaltetem Rechner als Medizinprodukt gilt, ist nicht geklärt.
