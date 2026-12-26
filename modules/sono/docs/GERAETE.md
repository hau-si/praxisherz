# Sonogerät mit Praxisherz verbinden

Diese Anleitungen stehen auch im Modul unter **Sono → Einstellungen → Sonogerät** – dort mit den Werten Ihres Geräts.

## Welche Werte am Gerät einzutragen sind

Zuerst das Gerät in Praxisherz anlegen (Sono → Einstellungen → Sonogerät → „Gerät hinzufügen“). Danach zeigt die Seite diese Tabelle mit Ihren Werten:

| Wofür | AE Title des Servers | IP-Adresse (Host) | Port |
|---|---|---|---|
| Warteliste (Worklist) | z. B. `PHK7M2QXWA` | Adresse des Praxisherz-Servers, z. B. `192.0.2.10` | `11112` |
| Bilder und Messwerte (Storage) | z. B. `PHK7M2QXWA` | wie oben | `11113` |
| Das Gerät selbst (eigener AE Title) | z. B. `HS40` | | |

- Jedes Gerät bekommt in Praxisherz einen eigenen, zufälligen Servernamen (früher eingerichtete behalten `PHSONO1`, `PHSONO2` …). So sieht jedes Gerät nur seine Warteliste.
- Tragen Sie in Praxisherz auch die **IP-Adresse des Geräts** ein. Dann bekommt nur dieses Gerät die Warteliste mit den Namen der Patienten, und nur von dort kommen Bilder an. Das Gerät braucht dafür eine feste Adresse (am Gerät eingestellt oder im Router fest zugeteilt).
- Als IP-Adresse die Adresse des Servers eintragen, nicht den Namen.
- Unter **Einrichtung → Sicherheit → Firewall** müssen die Ports 11112 und 11113 für das Netz freigegeben sein, in dem das Gerät steht.
- Für Messwerte im Befund muss das Gerät den Messbericht mitschicken („Structured Report“, „Storage SR“).

**Wichtig:** Die Menünamen können je nach Softwarestand des Geräts abweichen. Die DICOM-Funktion muss am Gerät freigeschaltet sein (bei manchen Herstellern eine kostenpflichtige Option) – im Zweifel hilft der Gerätetechniker; er braucht nur die Werte aus der Tabelle oben. Diese Anleitungen wurden nicht an den Geräten geprüft.

## Samsung (HS40, HS50, HS60, HS70, RS80, V-Serie)

1. Am Gerät die Taste „Setup“ drücken (bei manchen Modellen „Utility“ → „Setup“), dann den Reiter „Connectivity“ (Verbindungen) und darin „DICOM“ öffnen.
2. Oben bei „AE Title“ den Namen des Geräts eintragen (siehe Tabelle, z. B. HS40) und bei „Station Name“ dasselbe. „Port No.“ des Geräts bleibt, wie er ist (meist 104).
3. Netzwerk prüfen: Reiter „Connectivity“ → „TCP/IP“ bzw. „Network“: Das Gerät braucht eine feste Adresse im Praxisnetz (oder DHCP mit fester Zuteilung im Router).
4. Unter „DICOM“ auf „Add“ (Hinzufügen) tippen. Bei „Services“ den Dienst „Worklist“ wählen. „Alias“: Praxisherz Warteliste; „AE Title“, „IP Address“ und „Port No.“ aus der Zeile „Warteliste“ der Tabelle. Mit „Save“ speichern.
5. Noch einmal „Add“: Dienst „Storage“. „Alias“: Praxisherz Bilder; Werte aus der Zeile „Bilder“. „Transfer Mode“: „Send As You Go“ (jedes Bild sofort) oder „Batch“ (alles beim Beenden der Untersuchung). „Compression“: JPEG Baseline, wenn angeboten. „Send Cine Loops“ einschalten, wenn Clips übertragen werden sollen.
6. Für Messwerte (z. B. Echo): noch einmal „Add“: Dienst „Storage SR“ mit denselben Werten wie „Bilder“. Das Gerät schickt die Messungen dann als Messbericht mit.
7. Jeden Eintrag in der Liste markieren und „Test“ bzw. „Verify“ antippen: Es muss „Success“ bzw. „Normal“ erscheinen. Dann „Close“.
8. Untersuchung beginnen: Taste „Patient“ → Reiter „Worklist“ → „Search“ (Suchen). Der Patient aus Praxisherz erscheint in der Liste; auswählen und „Apply“.
9. Bilder kommen mit der Taste, die mit „Store“ belegt ist (Vorgabe: „Freeze“, dann „Store“ bzw. P1). Welche Taste an den DICOM-Speicher schickt, steht unter „Setup“ → „Peripherals“ bzw. „User Defined Key“.

## Siemens Healthineers (Acuson Juniper, Redwood, Sequoia, NX2/NX3, X-Serie, P-Serie)

1. Am Gerät die Systemeinstellungen öffnen (Taste bzw. Symbol „System Config“ / Zahnrad), dann „Network“ bzw. „DICOM“.
2. Unter „Local Host“ bzw. „This System“ bei „AE Title“ den Namen des Geräts eintragen (siehe Tabelle). Netzwerkadresse unter „TCP/IP“ fest eintragen.
3. Unter „Worklist Server“ einen neuen Server anlegen („New“/„Add“): Alias Praxisherz Warteliste, dazu AE Title, IP-Adresse (Host) und Port aus der Zeile „Warteliste“.
4. Unter „Storage Server“ bzw. „Store“ einen neuen Server anlegen: Werte aus der Zeile „Bilder“. Als Bildformat JPEG (lossy/Baseline) wählen, wenn angeboten; „Store Clips“ einschalten, wenn Clips gewünscht sind.
5. Für Messwerte: „Structured Report“ bzw. „SR Storage“ für denselben Server einschalten.
6. Mit „Verify“, „Echo“ oder „Ping“ jeden Eintrag prüfen, dann speichern. Manche Geräte verlangen einen Neustart.
7. Untersuchung beginnen: Patientenfenster öffnen → „Worklist“ → „Search“/„Query“. Patienten auswählen.

## GE HealthCare (Logiq, Vivid, Voluson, Versana, Venue)

1. Am Gerät „Utility“ (bzw. „Config“ beim Vivid) drücken, dann den Reiter „Connectivity“ öffnen (dafür ist meist die Anmeldung als Administrator „ADM“ nötig).
2. Reiter „TCP/IP“: „Computer Name“ und „AE Title“ des Geräts eintragen (siehe Tabelle), feste IP-Adresse eintragen. Speichern; das Gerät startet eventuell neu.
3. Reiter „Device“: mit „Add“ ein Ziel anlegen, Name Praxisherz, IP-Adresse des Praxisherz-Servers.
4. Reiter „Service“: Ziel „Praxisherz“ wählen, Dienst „Worklist“ hinzufügen („Add“): AE Title und Port aus der Zeile „Warteliste“. Dann Dienst „DICOM Image Storage“ hinzufügen: AE Title und Port aus der Zeile „Bilder“; „Compression“: JPEG; „Allow Multiframe“ bzw. „Allow Clips“ für Clips einschalten. Für Messwerte „Enable Structured Reporting“ bzw. „Allow SR“ einschalten.
5. Jeden Dienst mit „Verify“ prüfen (grüner Haken bzw. Smiley).
6. Reiter „Dataflow“: einen Datenfluss wählen oder anlegen (z. B. „Worklist/Local Archive/DICOM Server“), die beiden Dienste hineinlegen und als „Default“ setzen.
7. Reiter „Button“: der Taste „P1“ den Dienst „DICOM Image Storage“ zuordnen.
8. Untersuchung beginnen: „Patient“ → „Worklist“ → „Query“.

## Philips (Affiniti, EPIQ, ClearVue, Compact 5000)

1. Am Gerät „Support“ bzw. „Setups“ antippen, dann „System Settings“ → „Network/DICOM“ (bei manchen Ständen „Utilities“ → „Setups“ → „DICOM“).
2. Unter „This System“ bzw. „DICOM Setup“ den „AE Title“ des Geräts eintragen (siehe Tabelle) und eine feste IP-Adresse einstellen.
3. Unter „Servers & Roles“ bzw. „Server Configuration“ einen neuen Server anlegen: Name Praxisherz Bilder, IP-Adresse, Port und AE Title aus der Zeile „Bilder“. Einen zweiten Server Praxisherz Warteliste mit den Werten der Zeile „Warteliste“.
4. Bei „Roles“ zuordnen: „Primary Storage Server“ = Praxisherz Bilder, „Modality Worklist Server“ = Praxisherz Warteliste. Für Messwerte „Structured Report Server“ = Praxisherz Bilder.
5. Bildformat: „JPEG Lossy“ bzw. „Palette/RGB“ – beides wird angenommen. „Send images after each print/acquire“ für sofortiges Senden.
6. Mit „Ping“ und „DICOM Verify“ prüfen und speichern.
7. Untersuchung beginnen: „Patient“ → „Worklist“ → Patienten wählen.

## Canon / Toshiba (Aplio, Xario)

1. Am Gerät das Menü für die Voreinstellungen öffnen („Preset“ bzw. „Maintenance“/„System Setting“), dann „DICOM“. Bei manchen Ständen ist dieser Bereich dem Service vorbehalten.
2. Unter „Own System“/„Station“ den AE Title des Geräts eintragen (siehe Tabelle).
3. Unter „Storage“ („Image Storage Server“) einen Server mit den Werten der Zeile „Bilder“ anlegen, unter „MWM“ (Modality Worklist) einen Server mit den Werten der Zeile „Warteliste“.
4. Für Messwerte „SR“ bzw. „Structured Report“ für den Storage-Server einschalten.
5. Mit „Echo“/„Verify“ prüfen, speichern, Gerät neu starten, wenn es das verlangt.
6. Untersuchung beginnen: Patientenanmeldung → „Worklist“ → „Search“.

## Mindray (DC-, Resona-, M-, TE-Serie, Consona, Imagyn)

1. Am Gerät „Setup“ (F10 bzw. Taste „Setup“) → „Network Preset“ öffnen.
2. Reiter „Local TCP/IP“: feste IP-Adresse des Geräts. Reiter „DICOM Local“: „AE Title“ des Geräts eintragen (siehe Tabelle), Port bleibt.
3. Reiter „DICOM Server Setting“: „Device“ Praxisherz, „IP Address“ des Praxisherz-Servers, „Add“.
4. Reiter „DICOM Service Preset“ → „Storage“: Device Praxisherz, „Service Name“ Bilder, AE Title und Port aus der Zeile „Bilder“, „Compression Mode“: JPEG, „Allow Multiframe“ für Clips, dann „Add“ und als „Default“ setzen. Für Messwerte „SR Storage Option“: „Attach SR When Store Images“.
5. Reiter „Worklist“: Device Praxisherz, AE Title und Port aus der Zeile „Warteliste“, „Add“, „Default“.
6. Jeden Dienst mit „Verify“ prüfen, dann „Save“.
7. Untersuchung beginnen: „Patient“ → „Worklist“ → „Query“. Bilder mit der Taste „Save“ senden (Zuordnung unter „Setup“ → „System Preset“ → „Key Config“: „Send image to DICOM storage“).

## Esaote (MyLab)

1. Am Gerät „Menu“ → „DICOM Configuration“ öffnen.
2. Reiter „General“: AE Title des Geräts eintragen (siehe Tabelle); die Netzwerkadresse steht unter „Menu“ → „Network“.
3. Reiter „Storage Server“: Werte aus der Zeile „Bilder“ eintragen; „Structured Report“ für Messwerte einschalten. Reiter „Worklist“: Werte aus der Zeile „Warteliste“.
4. Mit „Test“ prüfen und speichern.
5. Untersuchung beginnen: „Start/End“ → „Worklist“ → „Query“.

## Anderes Gerät

1. Im Einstellungsmenü des Geräts den Bereich „DICOM“ bzw. „Network“/„Connectivity“ suchen.
2. Dem Gerät einen eigenen Namen („AE Title“) geben – genau den, der hier in Praxisherz beim Gerät eingetragen ist – und eine feste IP-Adresse.
3. Einen Server für die Warteliste anlegen („Worklist“, „MWL“ oder „Modality Worklist“) mit den Werten der Zeile „Warteliste“.
4. Einen Server für die Bilder anlegen („Storage“, „Store“ oder „Image Storage“) mit den Werten der Zeile „Bilder“. Bildformat JPEG, wenn wählbar.
5. Für Messwerte „Structured Report“ („SR“) für denselben Server einschalten, wenn das Gerät es anbietet.
6. Beide Einträge mit „Verify“, „Echo“ oder „Test“ prüfen.

## Wenn es nicht klappt

- **Test am Gerät schlägt fehl:** Adresse und Port prüfen; Firewall in Praxisherz (Ports 11112, 11113); steht das Gerät im selben Netz wie der Server?
- **Warteliste bleibt leer:** Der AE Title des Servers muss genau dem Servernamen aus der Tabelle entsprechen; der Patient muss in Praxisherz unter „Offen“ mit „Am Gerät“ stehen.
- **Bilder kommen nicht an:** In Praxisherz unter Sono → Einstellungen → Sonogerät erscheint ein Hinweis, wenn ein Gerät mit unbekanntem Namen geschickt hat – dann stimmt der eigene AE Title des Geräts nicht mit dem eingetragenen überein.
- **Umlaute falsch:** beim Gerät in Praxisherz „Umlaute in Patientennamen“ umstellen.
- **Zustand:** Sono → Einstellungen → Sonogerät → Zustand zeigt, ob der Empfang läuft.
