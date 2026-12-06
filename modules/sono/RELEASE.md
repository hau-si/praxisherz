# Release-Notizen Sono (Modul `sono`)

## 0.1.0-beta.1

Erste Fassung (Wahl: Entwurf A mit drei Spalten und der PDF-Vorschau aus Entwurf B).

- **Untersuchung aus T2med:** Der Knopf „Sono“ in der Patientenakte (Aufruf `praxisherz-sono://…`, Einrichtung → T2med) legt den Patienten auf die
  **Warteliste des Sonogeräts** (DICOM Worklist). Auch von Hand möglich (Name, Geburtsdatum, Patientennummer).
- **Bilder kommen zurück** (DICOM Storage): als **JPEG**, Clips als **MP4** oder – einstellbar – als Einzelbilder bzw. beides. Bilder ohne Auftrag
  erscheinen als eigene Untersuchung und lassen sich einem Patienten zuordnen (in T2med erneut „Sono“ anklicken).
- **Netzwerkordner:** Bilder, Clips und der Befund als PDF liegen im Netzwerkspeicher der Basis, **Ordner je Patientennummer aus T2med**
  (`Sono/<Patientennummer>/<Datum>_<Untersuchung>_<Auftragsnummer>`).
- **Befund zusammenklicken:** Abdomen, Urogenital, Carotis-Duplex, Echokardiographie, Beinvenen und freier Befund. **Der Normalbefund ist immer
  vorgewählt**; Auffälliges anklicken, Unzutreffendes abwählen, freier Text je Organ. Die Beurteilung schlägt Praxisherz aus dem Auffälligen vor.
  Die Bausteine lassen sich je Untersuchung ändern (Recht „Befundbausteine ändern“).
- **Messwerte vom Gerät** (Messbericht, DICOM SR) stehen von selbst im Befund. Je Gerät wird einmal zugeordnet, welcher Wert des Geräts zu welchem
  Standardwert gehört (mit Umrechnung, z. B. cm → mm); dieses **Geräteprofil** lässt sich exportieren und an einem anderen Gerät oder in einer
  anderen Praxis einlesen (Format `praxisherz-sono-profil`, ohne Patientendaten).
- **Mehrere Geräte**, jedes mit eigener Warteliste; ein Gerät lässt sich einem **Arbeitsplatz** zuordnen und ist dort vorgewählt.
- **Vergleich mit Voruntersuchungen:** frühere Untersuchungen desselben Patienten stehen über dem Befund; ein Klick zeigt Befund und Bilder daneben,
  frühere Messwerte stehen unter dem Eingabefeld („zuletzt …“), der frühere Befund lässt sich als Ausgangspunkt übernehmen.
- **PDF und T2med:** Vorschau des PDFs neben dem Befund, Bilder fürs PDF einzeln wählbar (höchstens 12). „An T2med senden“ legt das PDF als Dokument
  und einen Eintrag mit dem Kürzel „SONO“ (einstellbar, voller Befund oder nur Beurteilung) in die Akte. Das Dokument wird nie doppelt geschickt.
- **Anleitungen für die Geräte:** Schritt für Schritt für Samsung (HS40 u. a.), Siemens Healthineers, GE HealthCare, Philips, Canon/Toshiba, Mindray,
  Esaote und allgemein – mit den Werten, die am Gerät einzutragen sind (Einstellungen → Sonogeräte; auch `docs/GERAETE.md`).
- **Bilder übernehmen:** vorhandene Bilderordner eines früheren Programms (JPEG, PNG, MP4, DICOM; Patientenangaben aus GDT-Dateien) lassen sich
  in den Einstellungen einlesen und stehen dann als Voruntersuchungen bereit. Die Patientennummer wird aus dem Ordnernamen gelesen
  (welche Ordnerebene, ist wählbar; mit Vorschau vor dem Einlesen).
- Technik: Hintergrunddienst `kienzle-sono-dicom` (DCMTK `wlmscpfs` und `storescp`, Ports 11112 und 11113), pydicom, Pillow, ffmpeg.
- **Nicht geprüft:** an keinem echten Sonogerät, nicht mit echtem T2med, nicht auf der VM. Die Menünamen in den Geräteanleitungen stammen nicht
  vom Gerät selbst und können abweichen. Welche Messwerte ein Gerät im Messbericht schickt, zeigt sich erst am Gerät. Der Ordneraufbau des
  bisherigen Programms war nicht bekannt; die Übernahme ist deshalb einstellbar. Geprüft mit Tests (auch echte DICOM-Übertragung mit DCMTK
  auf dem Testrechner) und in der Vorschau (Chromium, auch 390 px).
