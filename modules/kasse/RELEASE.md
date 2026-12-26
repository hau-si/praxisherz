# Modul „Kasse“ (sumup) – Release-Notizen

## 2.3.4-beta.171

- Rechnungen aus T2med und „In die Akte“ nennen jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 2.3.4-beta.170

- **Briefe erst nach Bestätigung:** Was Sie in T2med auf „vBriefversand“ drucken, wartet unter Kasse → Briefe. Dort sehen Sie Anschrift und Vorschau und klicken auf „Verschicken“ oder „Verwerfen“. Nötig ist das Recht „Rechnungen per Post oder E-Mail versenden“.
- Der Knopf „Briefe“ mit Zahl erscheint, sobald etwas wartet; dazu ein Hinweis im Menü. Wartende Briefe werden nie von selbst gelöscht oder verschickt.
- **Wie bisher sofort verschicken:** Kasse → Einstellungen → Letterxpress, Bestätigung ausschalten. „Per Post“ an der Rechnung bleibt ohne weitere Rückfrage.
- Jeder Brief geht nur einmal hinaus, auch bei Doppelklick oder zwei Arbeitsplätzen.
- Datenbank Fassung 42. Nicht mit echtem Versand oder auf der VM geprüft.

## 2.3.4-beta.169

- **In T2med schon bezahlt (ab Werk aus):** Die Kasse hakt Rechnungen selbst ab, wenn Nummer und Betrag stimmen und alles bezahlt ist. Es entsteht keine Einnahme, ein Klick macht es rückgängig. Einschalten: Kasse → Einstellungen → Rechnungseingang. Dafür muss der Agent auf dem T2med-Server die Rechnungen lesen (Einrichtung → T2med → Zahlen aus T2med).
- Teilzahlungen stehen mit dem Rest in der Liste, ein anderer Betrag unter „Bitte prüfen“. In T2med Storniertes fehlt in der Liste und ist unter „Alle Vorgänge“ gekennzeichnet.
- **„Noch in T2med buchen“:** Filter nach Zahlungsart und Tagen, Summen je Art, mehrere zusammen abhaken, Drucken.
- Unter dem Abgleich steht: „Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.“
- Datenbank Fassung 41. Nicht mit echtem T2med oder auf der VM geprüft.

## 2.3.4-beta.168

- **Leistungen aus dem Ultraschall:** Klicken Sie im Sono-Befund auf „An die Kasse“, sind die hinterlegten Leistungen für diesen Patienten einmal angehakt. Kassiert wird erst, wenn Sie in der Kasse klicken.
- Sono bekommt dafür die Liste Ihrer Leistungen, ohne Preise.
- **Aufrufe ohne Zahlung:** Wurde ein Patient nur aufgerufen und nie eine Zahlung begonnen, löscht die Kasse den Aufruf nach 90 Tagen. Alle Zahlungen, auch gescheiterte und stornierte, und Aufrufe mit Unterschrift bleiben.
- **Datensicherung:** Die Datenbank wird nicht mehr ein zweites Mal neben die laufende geschrieben. Die Sicherung enthält sie weiter vollständig (mit Test nachgewiesen). Das Update löscht die alte Kopie, wenn keine Zahlung nur dort steht.
  Der Export der Einstellungen enthält diese Kopie nicht mehr.
- Nicht auf der VM geprüft.

## 2.3.4-beta.167

- Der Hintergrunddienst für offene Zahlungen legt Zwischendateien im Arbeitsspeicher an. Nicht auf der VM geprüft.

## 2.3.4-beta.166

- **Schmale Patientenleiste:** „T2m-Rechnung“ und „IGeL“ stehen als kleine Umschalter neben den Symbolen. Der Stift öffnet die Patientendaten im Verzeichnis. Rechnungsliste und Kassenansicht rutschen beim Laden nicht mehr nach.
- **Drucker je PC:** Quittung und Rechnung kommen am Drucker des PCs heraus, an dem die Zahlung begann. Nach der Zahlung steht da, an welchem Bondrucker der Beleg liegt.
- **Nichts doppelt in T2med:** Unterschriebene Dokumente legt die Kasse nach einem Abbruch nicht ein zweites Mal ab. Konnte sie ihre Antwort an Signatur nicht speichern, holt sie das nach. Wurde der Akteneintrag zu einer Zahlung unterbrochen, fragt sie „Steht der Eintrag in T2med?“.
- Pflichtfelder in der Kassenansicht sind gekennzeichnet.
- Datenbank Fassung 40. Braucht die Basis ab 0.22.0-beta.493. Nicht mit echtem Drucker, Kartenterminal, T2med oder auf der VM geprüft.

## 2.3.4-beta.165

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.
- Behoben: Die Abfrage „Rechnung“ (künftig per Post) fehlte, sobald der Versandweg schon am Namen stand.
- Beim Wechsel der Rechnung steht der Patient sofort im Kopf, die Liste darunter springt nicht mehr.

## 2.3.4-beta.164

- Freie Kartenzahlungen nennen SumUp nur noch eine Nummer statt der Leistung. Die Leistung steht in der Kasse unter „Vorgänge“.
- Die SMS mit dem Passwort nennt weder Namen noch Anlass. Bei „Geburtsdatum als Passwort“ steht, dass es nicht vor Personen schützt, die es kennen. Nicht mit echtem Kartenterminal geprüft.

## 2.3.4-beta.163

- **Heimadressen:** Steht beim Patienten die Nummer oder Adresse eines Pflegeheims oder einer Auskunftsperson, sagt Praxisherz das vorher und fragt beim Heim nach; von selbst geht dorthin nichts mehr.
- Feld „Feste Begründung“ im Stil der übrigen Felder, Marken in den Vorgängen ohne Umbruch, Hinweise nennen den richtigen Bereich „Einstellungen → Versand“, lange Auswahlen ganz lesbar.

## 2.3.4-beta.162

- **Fehler behoben:** Unter „Vorgänge“ konnte die Rückfrage „Ja, versenden“ verschwinden, wenn sich die Liste im selben Moment neu lud.

## 2.3.4-beta.161

- **Fehler behoben:** Wer kurz nach dem Öffnen einer Rechnung „Per E-Mail“ wählte und die Adresse tippte, verlor beides, wenn die Karte sich neu aufbaute.

## 2.3.4-beta.160

- **Vertrag unterschrieben:** Hat der Patient am Pad oder im Fragebogen einen Vertrag unterschrieben, steht das über der Leistungsliste, und die Leistung ist mit einem Klick gewählt.
  Steht der Betrag im Vertrag, fragt die Kasse nicht mehr nach der Unterschrift. Ein Vertrag gilt für eine Behandlung oder für alle Behandlungen in einem Zeitraum, z. B. ein Jahr.
- **Noch in T2med buchen:** eigener Reiter in den Vorgängen über alle Tage; ein Haken genügt, „Rückgängig“ nimmt ihn zurück. Abschaltbar unter Einstellungen → „In die Akte“.
- **Beleg per E-Mail:** Die Adresse kommt aus dem Verzeichnis und lässt sich mit einem Klick beim Patienten speichern.
- Datenbankfassung 39. Nicht mit echtem Pad, T2med oder Terminal geprüft; Vertragstexte nicht rechtlich geprüft.

## 2.3.4-beta.159

- **„Geld ist da“:** Eine offene Überweisung lässt sich jetzt auch Tage später bestätigen, unter Vorgänge (Filter „Offen“) und in der Einzelansicht der Startseite.
  Vorher ging das nur am selben Tag, danach blieb die Zahlung offen und fehlte in der Buchhaltung.
- **Rechnungsnummer sofort:** Eigene Rechnungen per Überweisung haben Nummer und Datum ab dem Ausstellen, auch im Verwendungszweck. Der Geldeingang ändert beides nicht mehr.
  Zahlt der Patient doch mit Karte oder bar, bleibt es dieselbe Rechnung.
- **Storno bei IGeL:** Eigene und T2med-Rechnungen lassen sich gleich stornieren: nach der Zahlung, auf der Startseite und unter Vorgänge, mit eigener Stornonummer und Stornorechnung.
  Offene Überweisungen darf stornieren, wer kassieren darf; bezahlte Rechnungen nur, wer das Recht „Rechnungen stornieren“ hat. Geld wird nie von selbst zurückgezahlt.
- **Unterschrift je Leistung:** Bei zwei Leistungen mit eigenem Vertrag gilt die Unterschrift nur für die unterschriebene. Bitte in der Signatur im Editor zuordnen,
  welcher Vertrag zu welcher Leistung gehört.
- **Verschicken mit zehn Sekunden Bedenkzeit:** Nach dem Klick auf „Verschicken“ läuft unten eine Zeile mit „Rückgängig (10)“, danach geht Brief oder E-Mail von selbst hinaus.
  Die Kasse ist dabei sofort frei, auch für mehrere Rechnungen hintereinander. Wird eine Rechnung in dieser Zeit storniert, geht sie nicht mehr hinaus.
- Tageswerte zählen Überweisungen nicht mehr als Kartenzahlung.
- Einstellungen in acht Themen, fehlende Einrichtung mit direktem Link; Rückfragen passen am Handy auf den Bildschirm.
- Datenbankfassung 37. Bitte zusammen mit Signatur 0.1.0-beta.112 installieren. Nicht mit echtem T2med, Lexware oder Drucker geprüft, steuerlich nicht geprüft.

## 2.3.4-beta.158

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 2.3.4-beta.157

- Aufruf aus T2med mit einer neuen Patientennummer: Der Patient steht gleich im Verzeichnis. Braucht Basis 0.22.0-beta.455.

## 2.3.4-beta.156

- Das Geschlecht geht mit an die Signatur (Anrede).

## 2.3.4-beta.155

- Patientenübersicht: offene Rechnungen und Zahlungen (nur mit dem Recht „kassieren“); die Vorgänge lassen sich für einen bestimmten Tag öffnen.
- Schneller: Hinweise und offene Rechnungen bei großem Patientenverzeichnis (gemessen 5 bis 20 statt rund 700 Millisekunden).

## 2.3.4-beta.154

- „Rückgängig“ nach dem Verschicken von Rechnungen und Belegen per E-Mail oder Post, auch beim Sammelversand. Erst nach Ablauf der eingestellten
  Zeit geht etwas hinaus; wer weitergeht, schickt sofort ab.
- Bricht die Verbindung oder die Anmeldung in dieser Zeit ab, meldet die Kasse „Versand nicht bestätigt“. Nur in Chromium geprüft, nicht mit echtem
  Versand.

## 2.3.4-beta.153

- Einstellungen ohne Admin-Bereiche und ohne roten Zähler für Mitarbeiter; Zähler der Seitenleiste und Patientenkarte bei schmalem Fenster
  korrigiert.

## 2.3.4-beta.152

- Begleittext der Rechnung aus der Basis; offene Rechnungen in der Patientenkarte („Noch 1 weitere Rechnung offen“), Anrufen und SMS neben den
  Umschaltern.

## 2.3.4-beta.151

- Karte, Bar, Überweisung, Rechnung drucken und Verschicken sind an jeder Rechnung direkt sichtbar und je ein Klick.
- „Verschicken“ nimmt den gemerkten Weg des Patienten (Post oder E-Mail) und fragt nur, wenn noch keiner gemerkt ist.
- Der Haken „Rechnung nach der Zahlung drucken“ ersetzt den Drucker-Knopf mit derselben Wirkung; vorher gedruckt wird danach nicht noch einmal
  gedruckt.
- IGeL und freie Eingabe mit direkten Zahlknöpfen; fehlt noch etwas, sagt die Kasse beim Klick, was. Ein Doppelklick bucht nur einmal.
- „Terminal belegt“ steht mit „Anderen Vorgang abbrechen“ jetzt auch bei Rechnungen sichtbar da.
- Patient nur noch in der Patientenkarte, lange Namen brechen um; Liste ruhiger, Bezahlt und Alle unter „Ablage“.
- Einstellungen aufgebaut wie in den anderen Modulen, lange Erklärungen hinter „?“, auf schmalen Bildschirmen einspaltig.
- Vorgänge mit einheitlichem Zeitraum und Filtern, passt auch bei 1024 Pixel Breite.
- Nur in der Vorschau geprüft, nicht mit echtem Drucker, SumUp, Letterxpress, E-Mail-Versand, T2med oder auf der VM.

## 2.3.4-beta.150

- Ist der Zugang aus T2med nach 4 Stunden abgelaufen oder abgelehnt, geht der Zahlungseintrag über den Device Flow oder per GDT in die Akte, ebenso
  unterschriebene Dokumente aus Signatur. Die Zahlungsansicht zeigt, auf welchem Weg und warum. Bezahlte, noch nicht eingetragene Rechnungen bleiben
  dafür 8 Stunden länger erreichbar. Serverfehler von T2med beim Ablegen gelten als ungeklärt; kommt gar keine Verbindung zustande (auch bei
  Zeitablauf), gilt der Eintrag als nicht geschrieben und der Ersatzweg übernimmt.

## 2.3.4-beta.149

- Auskunft; mit eingeschalteter Buchhaltung steht dort auch die längere Frist der bezahlten Rechnungen.

## 2.3.4-beta.148

- Schalter „ohne Akte“ entfällt (Basis entscheidet); die Einstellungen zeigen den Stand mit Link zum Zugang je Modul, an der Zahlung ohne
  Akteneintrag steht der Grund. Der Patient des Tabs wird übernommen: seine offene Rechnung, sonst die freie Eingabe mit seinem Namen. Am Tablet
  steht er über der Liste. Etikett „Verzeichnis“, Hinweise mit Link zum Feld auch in der eingebetteten Ansicht.
- Buchhaltung (DATEV, Lexware Office) läuft im Dienst des Zahlungsabgleichs mit, nach dem Abgleich und zeitlich begrenzt, auch wenn der Abgleich
  scheitert; der Zeitgeber praxisherz-kasse-buchhaltung entfällt.
- Vorgänge am Handy als Karten; Kassenansicht nicht mehr zu breit; Menüwege in Meldungen als Links; daneben abgelegte Dateien verlassen die Kasse
  nicht; Hilfe-Knöpfe wie überall mit „?“. Nur Tests und Chromium, nicht auf der VM.
- Texterkennung rechnet mit einem Faden: Auf einem stark ausgelasteten Server wird sie deutlich schneller fertig und scheitert nicht mehr an der Zeitgrenze.

## 2.3.4-beta.147

- Einstellungen: Nach einer Meldung und nach der Passwortabfrage bleibt die Seite an derselben Stelle; Meldungen schweben kurz unten im Bild,
  wenn sie oben nicht zu sehen wären. Hilfetexte werden nie mehr abgeschnitten (`tipfit.js` gleichlautend mit `core.js`). Verlangt
  das Speichern erst das Passwort, stehen die Eingaben danach wieder im Formular (Passwörter, Schlüssel und Zertifikate nie). Nur Tests.

## 2.3.4-beta.146

- **Rechnung drucken mit einem Drucker-Knopf** (Wünsche des Nutzers 19.12.2026, in Kasse und Signatur gleich; Basis ab 0.22.0-beta.400): An der T2med-Rechnung
  steht ein Drucker – ein Klick druckt die Rechnung sofort am Praxisdrucker. Ohne Klick druckt die Kasse sie nach der Zahlung von selbst, wenn das in
  Einstellungen → Zahlung & Druck so vorgewählt ist; „nicht drucken“ bzw. „danach drucken“ daneben ändert das für diese eine Rechnung (`druck_danach` ja|nein an
  `start_invoice` und `invoice_later`). Wurde die Rechnung vorher gedruckt, wird sie nach der Zahlung nie noch einmal gedruckt.
- **Rückfrage vor jedem zweiten Druck:** noch einmal auf den Drucker, „Rechnung nochmals drucken“ und „Beleg noch einmal drucken“ nach
  einem Druck von selbst fragen erst nach.
- Für eigene Rechnungen (IGeL/GOÄ) bleibt es bei der Einstellung; sie entstehen erst mit der Zahlung. Nur mit Tests und in der Vorschau (Chromium, Praxisdrucker
  nachgestellt) geprüft, nicht mit echtem Drucker und nicht auf der VM.

## 2.3.4-beta.145

- `LICENSE`: Hinweis auf die Bibliothek purego im Praxisherz-Agent für macOS ergänzt (Basis 0.22.0-beta.399); die Datei muss in allen Teilen gleich sein. Keine Änderung am Modul selbst.

## 2.3.4-beta.144

- **„Freie Eingabe (IGeL, GOÄ)“ als rundes „+“ im Spaltenkopf** „Vorgänge“ (`#free-entry`, Wahl des Nutzers 19.12.2026: Entwurf A, in allen Modulen gleich; Basis ab 0.22.0-beta.379) statt der gestrichelten Zeile über der Liste. Nur Tests, nicht im Browser und nicht auf der VM geprüft.

## 2.3.4-beta.143

- Hintergrunddienste (Buchhaltung, Signatur-Ablage, Zahlungen) dürfen in den Meldeordner des Patientenverzeichnisses schreiben
  (`ReadWritePaths`), wie die Web-Einheit. Vorsorglich, kein bekannter Fehler. Nicht auf der VM geprüft.

## 2.3.4-beta.142

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient aus GDT von einem anderen Modul übernehmen (`uebergabeEinloesen`, `launchGdt` mit übernommenem Kontext; Zahlung geht ohne Messauftrag an das GDT-Gerät der Kasse) und weitergeben; FHIR-Übergaben tragen den Patienten mit. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 2.3.4-beta.141

- **Versandwunsch aus dem Patientenverzeichnis der Basis** (Praxis → Patienten; Verbindung `patienten`, `core_api = "11"`): Rechnungen gehen
  nach dem Wunsch, der E-Mail-Adresse, Handynummer und dem Passwortweg aus dem Verzeichnis; nur ohne Wunsch dort gilt der hier gemerkte. Gemerkte
  Wünsche gehen auch ins Verzeichnis. **Per E-Mail ohne schriftliche Einwilligung** (Fragebogen, Unterschrift am Pad; ein hier aus Fragebogen
  oder Signatur übernommener Wunsch zählt auch) nur nach der Warnung in der Rückfrage – an der Kasse und beim Sammelversand; das wird als
  mündliche Zustimmung mit Ihrem Namen vermerkt. Nicht mit echtem Versand und nicht auf der VM geprüft.

## 2.3.4-beta.140

- **GDT-Eintrag ohne Aufruf nur an den PC dieses Browsers** (Wunsch des Nutzers 16.12.2026 „der Auftrag soll immer an den Agenten, wo der Browser gerade aktiv ist“): Die Zahlung aus der freien Eingabe mit Telefonbuch-Patient ging bisher ohne erkannten PC an den nächsten beliebigen Agent. Jetzt nur an den PC des Browsers; ist er nicht erkannt oder der Agent nicht verbunden, wird nichts geschickt, und die Zahlung trägt den Hinweis, sie in der Akte von Hand zu dokumentieren. Test `tests/ohne-akte.php`. Nicht mit T2med, nicht unter Windows, nicht auf der VM geprüft.

## 2.3.4-beta.139

- **„Live“ ließ sich auf dem GDT-Weg nicht speichern** (Meldung des Nutzers 16.12.2026: „Für T2med (FHIR) wird eine feste HTTPS-Basisadresse benötigt.“, oben weiter „LIVE · T2MED TESTMODUS“): Die Prüfung der Einstellungen verlangte für live eine FHIR-Adresse, die es auf dem GDT-Weg nicht gibt. Die Kasse übernimmt jetzt den Weg aus der Basis (`fhir.gdt`) und prüft die FHIR-Adresse nur ohne GDT. Test `tests/settings.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 2.3.4-beta.138

- **Monatsgrenze für Briefe (Letterxpress)** (Wunsch des Nutzers 16.12.2026): Die Grenze kommt aus der Basis (Einrichtung → Verbindungen → Monatsgrenzen) mit der Verbindung `letterxpress`. Live verschickte Briefe des Kalendermonats zählen (`Letterxpress::imMonat`); ist die Grenze erreicht, lehnt die Kasse den Versand ab (Rechnung lässt sich drucken). Ab dem eingestellten Anteil und bei 100 % je einmal eine E-Mail an die Adresse aus der Basis, ohne Rechnungs- oder Patientendaten (`Letterxpress::warnen`, Merker in `settings`). Testmodus zählt nicht. Ein zweiter Versand derselben Rechnung zählt nur einmal. Test `tests/letterxpress.php`. Nicht mit echtem Letterxpress geprüft.

## 2.3.4-beta.137

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 2.3.4-beta.136

- **T2med-Anbindung „Live“ auch auf dem GDT-Weg:** Steht die Kasse unter Einrichtung → T2med → Zugang je Modul auf GDT, gibt es keine FHIR-Verbindung; das Speichern auf „Live“ wurde trotzdem abgelehnt (Meldung des Nutzers 16.12.2026). Jetzt geht es, und die Einstellungen sowie der Einrichtungsüberblick zeigen „über GDT angebunden“ statt „nicht eingerichtet“ (`Suite::gdt`). Nicht mit T2med, nicht auf der VM geprüft.

## 2.3.4-beta.135

- **GDT ohne Auftrag:** Mit Zugang „GDT“ geht die Zahlung einer freien Eingabe mit Patient aus dem Telefonbuch (Patientennummer) nach der
  Patientennummer an T2med (`App::gdtOhneAuftrag`, `gdtDokument`), an den PC, an dem kassiert wurde; die Bezahlseite kündigt es an. Rechnungen aus dem
  Eingang (ohne Patientennummer) weiter nicht. Braucht Basis 0.22.0-beta.325. Nur mit Tests geprüft, nicht mit T2med.

## 2.3.4-beta.134

- **GDT-Weg zu T2med (Schritt 2 von „Zugang je Modul“):** Steht die Kasse unter Einrichtung → T2med → Zugang je Modul auf GDT, öffnet das GDT-Gerät in T2med die Kasse mit dem Patienten aus der GDT-Datei (`App::launchGdt`, Kontext `gdt-…`, ohne Abruf bei T2med). Die Zahlung geht als GDT-Ergebnis (Satz 6310, Text wie der Akteneintrag) an den Auftrag zurück (`App::gdtDokument`); geht das nicht, schließt die Zahlung mit Hinweis „von Hand dokumentieren“ ab. Unterschriebene PDFs aus Signatur gehen bei GDT ebenso zurück. Rechnungen aus dem Eingang und freie Eingaben schreibt die Kasse bei GDT nicht in die Akte.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 2.3.4-beta.133

- **Deep Link mit `${fhirBasisUrl}` (kleines f):** T2med setzt nur diese Schreibweise ein; mit `${FHIRBasisUrl}` aus dem Integrationsleitfaden bleibt der Platzhalter stehen und T2med meldet „Der Drittanbieter … konnte nicht aufgerufen werden“ (am T2med-Demo geprüft). Hilfe und Anleitung der Kasse schreiben jetzt `fhirBasisUrl`.

## 2.3.4-beta.132

- **Keine eigene Kennung der Zahlung mehr im Akteneintrag (Rückmeldung von T2med vom 15.12.2026, Wahl des Nutzers):** Der Eintrag „ZAHLUNG“ trägt nur noch die Kontext-Kennung von T2med; `https://praxisherz.de/fhir/identifier/zahlung` entfällt (wurde nie gesucht). Nur mit Tests geprüft.

## 2.3.4-beta.131

- **Aufruf aus T2med über `praxisherz://?aktion=kasse` (Rückmeldung von T2med vom 15.12.2026):** Hilfe unter Einstellungen → Zahlung & T2med und `docs/T2MED-EINRICHTUNG.md` zeigen den neuen Deep Link mit `FHIRBasisUrl`; der Eintrag „praxisherz-kasse“ in T2med entfällt. Braucht Basis 0.22.0-beta.316. Nur mit Tests geprüft.

## 2.3.4-beta.130

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Patient aus dem Telefonbuch in der freien Eingabe: blaues Feld „Telefonbuch“ mit „Akte öffnen“ (`#pk-akte-text`). Die Kasse merkt die Patientennummer (`visits.patient_nummer`, nur mit Geburtsdatum); mit der Einstellung „Zahlung … auch ohne Aufruf aus der Akte“ (`invoice_inbox.ohne_akte`) schreibt „Dokumentation in der Akte“ auch für diese Patienten über den automatischen Abgleich (`App::buchKontext`, `PraxisherzFhir::kontextOhneAkte`; Patient von Hand ohne Nummer nie). Die Übergabe an Signatur nimmt die Nummer mit. Test `tests/ohne-akte.php`. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 2.3.4-beta.129

- **Übergangscode entfernt (Auftrag des Nutzers 12.12.2026):** Die Patientenübergabe aus der Signatur nimmt nur noch Fassung 2 an (verschlüsselt, höchstens 2 Minuten); die frühere Klartext-Datei `<code>.json` älterer Signatur-Fassungen wird abgelehnt. Nur mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.128

- **Übergangsregeln entfernt (Basis 0.22.0-beta.292, Auftrag des Nutzers 12.12.2026):** keine Vorgabe `de.kienzle.sumup` mehr für einen
  Affiliate-Key ohne gespeicherte App-ID – **bitte unter Einstellungen → SumUp prüfen, dass die App-ID zum Affiliate-Key passt**;
  `Versand` liest den Prüfwert der ersten Fassung (Kasse beta.92) nicht mehr; `App::ablauf` nimmt ohne gespeicherte Werte feste Vorgaben
  (Rechnung immer, eigene Rechnungen nie, Karte, 15 s) statt der früheren Einstellungen `office_printing.invoice_auto` und
  `auto_print|app_print_target` (`App::eigeneAlt` entfällt). Nicht auf der VM, nicht mit echtem SumUp geprüft.

## 2.3.4-beta.127

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-kasse` (vorher `ks-kasse`), Datenordner `/var/lib/praxisherz/kasse`, Dienste `praxisherz-kasse-…`, Programm unter `/opt/praxisherz/kasse`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM. Vorgabe der SumUp-App-ID jetzt `de.praxisherz.sumup`; wer schon einen Affiliate-Key ohne eigene App-ID gespeichert hat, behält die bisherige Vorgabe (sie muss zum Key passen). Konfigurationsvorlage `config/praxisherz-kasse.example.toml`, Programm `bin/praxisherz-kasse`.

## 2.3.4-beta.126

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Vorgänge: Zeitraum als Reiterzeile der Basis (`nav.unter-reiter`), Blättern mit den Symbolknöpfen der Basis, Excel-Knopf mit Symbol, eigene Klassen `ks-vg-*` (vorher kollidierten `vg-*` mit dem Bauteil der Vorgangsspalte); Knopfleiste als `<nav>`; „Vorgänge“ als Überschrift der Liste; Meldungskasten `#ks-meldung` in den Farben `notice`/`error` der Basis; Erklärtexte hinter dem „?“-Knopf (`Kopf::hilfe`) statt grauer Absätze (Vorgänge, Rechnungseingang, Sicherheitsprotokoll, Leistungen); Suchfeld „Ziffer oder Name suchen“; „Knopf“ statt „Button“. Nicht auf der VM.

## 2.3.4-beta.125

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Ohne Patienten und ohne Rechnung rechts steht oben die gemeinsame Patientenwahl (Telefonbuch oder von Hand); die Wahl öffnet die freie Eingabe und trägt Name und Geburtsdatum für Beleg und Rechnung ein. In die Akte schreibt die freie Eingabe weiterhin nicht.
- Nur mit Tests geprüft; die Kasse nicht in der Vorschau im Browser, nicht auf der VM.

## 2.3.4-beta.124

- **Schnellerer Seitenaufbau (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis
  (core_api 6): mit Versionsangabe (`?v=`) behält der Browser sie ein Jahr (nach einem Update ändert sich die Adresse), sonst eine Stunde und danach
  nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert die Kasse vor jeder anderen Arbeit aus.
- Startseite: offene und erledigte Rechnungen werden gleichzeitig geholt (vorher nacheinander), gleichzeitige Aktualisierungen zusammengefasst;
  die eingebettete Kassenansicht meldet beim ersten Laden kein „Liste neu laden“ mehr (das waren drei überflüssige Anfragen bei jedem Öffnen).
- Klingel des Rechnungseingangs: In der Startseite fragt nur noch die Startseite alle 2 s nach und gibt eine Änderung an die eingebettete
  Kassenansicht weiter (`ks-klingel`); vorher fragten beide.
- Braucht Basis 0.22.0-beta.263 oder neuer; den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

- **Kassenansicht Entwurf A (Wahl des Nutzers 11.12.2026):** Das Häkchen „Rechnung nach der Zahlung drucken“ und die „Druckeinstellungen“ sind aus der Kasse verschwunden; neu ist der Bereich
  Einstellungen → Zahlung & Druck (`ablauf`): vorgewählte Zahlungsart (Karte, Vorgabe | Bar; ein Versandwunsch des Patienten geht vor), T2med-Rechnung drucken (nach Karte, Bar und
  bei „Später“ = bisherige Vorgabe | nur nach Karte und Bar | nie von selbst), eigene Rechnungen (nicht | Praxisdrucker | Bondrucker), nach der Zahlung (nach 15 s | gleich (3 s) zur
  nächsten offenen Rechnung | stehen lassen). Frühere Werte (`office_printing.invoice_auto`, Häkchen und Ziel der Kassenansicht) gelten, bis der Bereich gespeichert ist.
- Druck-Symbol an der Rechnung (`rechnung_vorab`, `App::rechnungVorab`): druckt das Original sofort am Praxisdrucker, daneben „gedruckt HH:MM“; ein zweiter Klick druckt noch einmal.
  Nach der Zahlung druckt die Kasse eine vorher gedruckte Rechnung nicht erneut.
- Nach der Zahlung: grüne Karte „Bezahlt · Betrag mit Karte“ mit Liste des Erledigten (Rechnung gedruckt – auch „schon vor der Zahlung, nicht erneut“ –, Beleg von selbst gedruckt
  (`beleg_auto`), Eintrag in der T2med-Akte), darunter „Nächste offene Rechnung“ mit Zeitanzeige und „Hier bleiben“; jeder andere Knopf hält das Weitergehen an.
- Nur mit Tests und in der Vorschau (Chromium, nachgestellter Praxisdrucker) geprüft; nicht mit echtem Drucker, SumUp, T2med oder auf der VM.

## 2.3.4-beta.123

- **Vorgänge: Drucken und Akte je Zeile** (Wunsch des Nutzers 11.12.2026: Druck nur 14 Tage, Sprung in die Akte): runder Knopf „Drucken“ öffnet die Rechnung als PDF (`beleg.php?r=<Zahlung>` bzw. `?e=<Eingang>`, `App::rechnungPdf`) – Rechnungen der Kasse jederzeit (aus den gespeicherten Angaben erzeugt), T2med-Rechnungen als Original, solange gespeichert; Herz-Knopf öffnet die Akte des Patienten in T2med (`/arbeitsplatz/akte`, nur mit Patientennummer aus dem Aufruf aus T2med).
- **T2med-Rechnung bleibt die Frist des Eingangs gespeichert** (`invoice_inbox.max_age_days`, Vorgabe 14 Tage): `storeInvoice` behält das PDF jetzt immer (vorher nur mit Ablage, Praxisdrucker, Post oder E-Mail), `releaseInboxPdf` löscht es erst nach der Frist, danach räumt `purgeInbox` wie bisher auf (Buchhaltung mit PDF weiter bis zur Übertragung, höchstens 100 Tage). Die Vorgänge lesen dafür nur `pdf IS NOT NULL`, nie das PDF selbst.
- Nur mit Tests geprüft, nicht im Browser, nicht auf der VM und nicht mit echtem T2med (Akte öffnen braucht den Praxisherz-Agent am PC).

## 2.3.4-beta.122

- **Vorgänge: Akteneintrag sichtbar** (Meldung des Nutzers 11.12.2026: Strich in „In T2med“, obwohl die Zahlung in der Akte steht): Die Spalte zeigte nur den Haken „in T2med als abgerechnet markiert“ (von Hand). Jetzt zusätzlich der Stand des Akteneintrags je Zahlung (`Vorgaenge::list` → `akte` ok|hand|test|unklar|fehler|offen, `akte_date`): „✓ Akte“ mit Datum, „Akte von Hand“, „? Akte prüfen“, „! Akte fehlt“, „Akte offen“; daneben „✓ abgerechnet“ bzw. „nicht abgehakt“. Hinweistext unter der Tabelle angepasst. Excel-Liste unverändert.
- Nur mit Tests geprüft, nicht im Browser und nicht auf der VM.

## 2.3.4-beta.121

- **Barrierefreier (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Felder für E-Mail-Adresse und Handynummer in der Versandwahl der Patientenkarte mit Beschriftung für Bildschirmleser.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 2.3.4-beta.120

- **Auswahl des Versandwegs am Patienten aufgeräumt** (Meldung des Nutzers 11.12.2026: „schaut schrecklich aus“): Die Auswahlknöpfe wurden von der Regel der Basis für Eingabefelder auf volle Breite gezogen und schoben den Text nach rechts; dazu galt eine Regel für die Passwortwahl wegen eines doppelten Selektors nie. Jetzt je Weg eine Zeile mit Knopf links (gewählte Zeile grün hinterlegt), E-Mail, Handynummer und Passwortwahl eingerückt unter „Per E-Mail“ mit Überschrift „Passwort für die verschlüsselte Rechnung“, „Abbrechen“ als zweitrangiger Knopf.
- Nur mit den Stilen in Chromium geprüft, nicht auf der VM.

## 2.3.4-beta.119

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** Kassenansicht im Rahmen mit normaler Knopfleiste (`Kopf::knoepfe`) statt „← Zur Kasse“; Patientenkarte, Logo und Reiter mit Symbolen der Basis statt eigener Zeichnungen; Leistungen und Kombinationen verwalten mit runden Knöpfen (Bearbeiten, roter Mülleimer, Rückfrage bleibt `ksRueckfrage`); Datum immer TT.MM.JJJJ; Leerzustände als `p.leerstand`; Statusabfrage der Kartenzahlung als Hintergrundabfrage; Hilfetext der Nachbearbeitung in Sie-Form.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 2.3.4-beta.118

- Austauschordner mit Telefon (Patient des Tabs auch im Telefon, Basis 0.22.0-beta.257 nötig – ältere Basis lehnt mehr als fünf Austauschordner ab). Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 2.3.4-beta.117

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** Nach dem Kassieren aus dem Eingang zeigt die Karte „Nächste offene Rechnung“ (öffnet sie direkt in der
  Startseite, `ks-naechste`); ist ein Vorgang fertig, meldet der eingebettete Teil `ks-fertig`, statt das Fenster zu schließen, und die Startseite
  wählt die neueste offene Rechnung. Barzahlung behält ihre Rückfrage (Schutz vor Storno mit neuer Nummer).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 2.3.4-beta.116

- **Nach der Bezahlung automatisch in T2med eintragen (Wunsch des Nutzers 11.12.2026):** neue Einstellung unter Einstellungen → Zahlung & T2med →
  T2med-Anbindung (`fhir.auto_document`, Vorgabe aus). Ist sie an, schreibt die Kasse die Zahlung sofort nach dem Erfolg (Karte, bar, bestätigte
  Überweisung) in die Akte – ohne Klick auf „Dokumentation in der Akte“ (`app.js` `autoDokument`, je Zahlung ein Versuch; Zustand `auto_dokument`). Bei einem
  Fehler bleibt der Knopf mit Hinweis stehen; ein ungeklärter Schreibversuch wird nie von selbst wiederholt (sonst stünde der Eintrag doppelt in der Akte).
  Gilt auch für gedruckte Rechnungen mit „Zahlung ohne Aufruf aus der Akte eintragen“, nicht für freie Eingaben ohne Akte. Seitenbreite 1400 px auch im
  Grundgerüst (vorher 1240 px, überschrieben). Nicht mit echtem T2med, SumUp oder auf der VM geprüft.

## 2.3.4-beta.115

- **Patient gilt in allen Modulen dieses Tabs (Wunsch des Nutzers, braucht Basis 0.22.0-beta.254):** Gibt einen Patienten aus T2med an Signatur, Sono und Fragebogen weiter (API `patient_uebergabe`, `App::uebergabeAn`) und übernimmt ihn von dort (`uebergabe_einloesen` mit `von`); Austauschordner neu mit Sono. `start.js`: Patient oben mit Kennung `ph`, gilt sie nicht mehr (anderswo entfernt oder neuer Patient aus T2med), verschwindet er; „Entfernen“ vergisst ihn auch für die anderen Module. Mit älterer Basis bleibt alles wie bisher. Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 2.3.4-beta.114

- **Schneller Start aus T2med (Wunsch des Nutzers: Patientenaufruf dauert teils 10 s):**
  - Der Starter bekommt den Startlink sofort (`App::launchVorbereiten` legt einen Platzhalter-Besuch mit `laedt = 1` an); den Patienten lädt derselbe
    PHP-Prozess erst nach der Antwort (`fastcgi_finish_request`, `App::launchAbschliessen`). So öffnet der Browser, während T2med noch antwortet.
    Das Einlösen des Startlinks (`exchange`) wartet höchstens `LADEN_SEKUNDEN` = 25 s darauf und zeigt „Patient wird aus T2med geladen …“.
    Fehler von T2med erscheinen jetzt im Browser statt nur im Protokoll des Starters. Ist schon ein offener Besuch desselben Patienten im selben
    Kontext da, zeigt der Startlink auf ihn, der Platzhalter verschwindet. Übergabe aus Signatur und Testpatient bleiben einstufig (`launch`).
  - Startlink direkt nach `/kasse/#launch=…&m=kasse` statt über die Startseite der Basis (die dafür ganz aufgebaut wurde).
  - Kontaktdaten (Telefon, E-Mail, Namen, Anschrift) aus dem Start werden 10 Minuten verschlüsselt am Besuch gemerkt (`kontakt_cipher`, `KONTAKT_FRISCH`);
    Versandwahl, „Zur Unterschrift“ und Beleg per E-Mail brauchen dann keinen zweiten Abruf bei T2med. Gelöscht mit dem Ablauf des Besuchs.
  - `HttpClient` benutzt die Verbindung innerhalb eines Aufrufs weiter (kein neuer TLS-Aufbau) und nimmt gepackte Antworten an.
  - **Messung:** Jeder Patientenabruf beim Start schreibt Dauer, Namensauflösung, Verbindung, TLS und Wartezeit auf T2med nach `aufrufzeiten.json`
    (höchstens 30, nie Patient, Kontext oder Token; `Aufrufzeiten`). Anzeige unter Einstellungen → T2med („Dauer der letzten Patientenaufrufe“).
  - DB 34 (`visits.laedt|ladefehler|kontakt_cipher|kontakt_at`). Test `tests/schnellstart.php`.
  - Nicht auf der VM, nicht gegen echtes T2med und nicht mit echtem Starter am PC geprüft.

## 2.3.4-beta.113

- Kennung gegenüber T2med (User-Agent) heißt jetzt `praxisherz-kasse/<Version>` statt `kienzle-kasse/…`. Wunsch des Nutzers 11.12.2026. Nicht gegen echtes T2med bzw. den echten SIP-Anbieter geprüft.

## 2.3.4-beta.112

- Startseite, Sammelversand (Frage des Nutzers): Die Marke des vorgesehenen Versandwegs heißt jetzt „geplant: Post“ bzw. „geplant: E-Mail“, grau mit
  gestricheltem Rand, und erklärt beim Darüberfahren, dass noch nichts verschickt ist und ob der Weg beim Patienten gespeichert ist oder aus der Einstellung
  „Sammelversand: Patienten ohne gespeicherten Versandweg“ kommt. Vorher sah „Post“ aus wie „verschickt“. Nur die Anzeige geändert; nicht auf der VM geprüft.

## 2.3.4-beta.111

- **Neue Rechnung erscheint sofort (Wunsch des Nutzers):** Statt alle 10 s (Kassenansicht) bzw. 15 s (Liste der Startseite) erscheint eine gerade gedruckte
  Rechnung nach etwa 1–2 s. Der Eingang setzt nach jeder neuen Rechnung eine Klingel (`App::eingangMelden`, Datei `eingang.stand` im Datenordner);
  offene Seiten fragen sie alle 2 s über `GET /kasse/eingang-stand` ab (ohne Datenbank, ohne Patientendaten, Recht „kassieren“, Kopf
  `X-Praxisherz-Hintergrund`) und laden die Rechnungen nur bei einer Änderung neu. Die bisherige Abfrage bleibt als Rückfall (Kassenansicht jetzt alle 30 s).
  Kein dauerhaftes Push: das hielte je offenem Fenster einen PHP-Prozess der Kasse belegt. In der Vorschau (Chromium) nach etwa 1 s geprüft.
- **Zahl in der Seitenleiste nur für offene Rechnungen (Wunsch des Nutzers):** Hinweise zu Kartenzahlungen und zur Buchhaltung stehen weiter in
  „Mein Überblick“, zählen aber nicht mehr in die Zahl am Menüeintrag (zahl 0).
- Nicht auf der VM geprüft.

## 2.3.4-beta.110

- **Schneller (Wunsch des Nutzers: Seitenaufbau langsam, Erkennung früher schneller):**
  - Startseite: Die Liste der offenen Rechnungen las bei jedem Aufruf und jeder Aktualisierung (alle 15 s) den ganzen Inhalt jeder gespeicherten PDF
    (`substr()` lädt in SQLite den ganzen Inhalt); jetzt nur noch „vorhanden“. Offene Vorgänge aus T2med werden einmal je Abfrage gelesen statt je Patient,
    der Versandweg je Rechnung nur noch einmal ermittelt, und die Basis wird je Liste nur einmal gefragt, ob SMS eingerichtet ist.
  - Datenbank 33: Index auf der Eingangszeit der Rechnungen und auf der Zuordnung Zahlung → Rechnung (Startseite und Aufräumen beim Rechnungseingang).
  - Texterkennung: Die (höchstens vier) Seiten einer Bild-Rechnung werden gleichzeitig gerendert und erkannt, die Prozessorkerne auf die Seiten verteilt
    (`Command::runParallel`, `OMP_THREAD_LIMIT`). In der Testumgebung (4 Kerne) 3 Seiten 2,9 s → 1,2 s; eine Seite unverändert etwa 1 s.
  - Nicht auf der VM gemessen.

## 2.3.4-beta.109

- **Neue Gruppe „Versandt“ (Wunsch des Nutzers):** Rechnungen, die per Post oder E-Mail verschickt (auch im Testmodus), in der Praxis gedruckt oder als überwiesen gemerkt wurden – auch die offene Überweisung aus der Kasse –, stehen nicht mehr unter „Offen“, sondern unter „Versandt“ (neuer Reiter). Die Abzeichen „E-Mail/Post nicht möglich“ und das Kästchen für den Sammelversand entfallen dort. Die Zahl im Menü zählt sie nicht mehr als offen.
- **Doppelversand nur nach Rückfrage:** Eine schon per Post oder E-Mail gesendete Rechnung lässt sich weiter senden, aber nur nach der Rückfrage „wurde schon … gesendet – wirklich noch einmal?“ (Feld `nochmal`); ohne sie lehnt der Server ab, auch bei E-Mail (bisher nur Post). Der Sammelversand überspringt Versandtes weiter.
- **E-Mail und Handynummer aus T2med:** Kommt der Patient aus T2med, trägt das Feld „Wie soll die Rechnung verschickt werden?“ am Patientennamen Adresse und Handynummer aus der Akte schon ein (nur wenn nichts gespeichert ist).
- **Fehlerbehebung Fragebogen-Wahl:** Die Wahl des Patienten wird auch zugeordnet, wenn auf einer Seite ein zweiter Vorname steht (Prüfwert aus erstem und letztem Namensteil, zusätzlich zum vollen). Die Austauschdatei wird erst gelöscht, wenn das Speichern gelang.
  Test `tests/versand.php`. Nur in der Vorschau geprüft, nicht auf der VM.

## 2.3.4-beta.108

- **Passwortweg von Hand wählen:** Im Feld am Patientennamen gibt es bei „Per E-Mail“ jetzt auch die Wahl des Passworts (nach Einstellung der Kasse, per SMS, Geburtsdatum TTMMJJJJ); die Wahl des Patienten aus dem Fragebogen ist vorbelegt.
- **Fehlerbehebung:** Eine Versandwahl „E-Mail“ aus Fragebogen oder Pad ohne Adresse wurde verworfen (Datei gelöscht, „?“ blieb). Jetzt bleibt der Wunsch gemerkt, die Adresse trägt die Praxis nach.
  Test `tests/versand.php`. Nur in der Vorschau geprüft, nicht auf der VM.

## 2.3.4-beta.107

- **Versandweg an der Patientenkarte festlegen** (Wunsch des Nutzers): Ein Klick auf das Abzeichen „? Versand“ (bzw. „E-Mail“/„Post“) am Patientennamen oben öffnet ein Feld:
  Per Post, mit Duplikat, per E-Mail (Adresse, Handynummer) oder „kein fester Weg“. „Merken“ speichert den Weg für den Patienten, die Rechnungsansicht darunter
  wird sofort neu geladen. Gilt für Patienten aus T2med und aus dem Rechnungseingang.
- **Fehlerbehebung:** Die Versandwahl aus Fragebogen und Unterschriftenpad wurde nur beim Öffnen des Rechnungseingangs übernommen. Wurde der Patient
  direkt aus T2med geöffnet, blieb „?“ stehen, obwohl er der E-Mail zugestimmt hatte. Jetzt übernimmt auch das Laden der Rechnungen eines Patienten die Wahl.
  Test `tests/versand.php`. Nur in der Vorschau geprüft, nicht auf der VM.

## 2.3.4-beta.106

- **Gedruckte Rechnung kassiert: Zahlung trotzdem in die Akte** (Wunsch des Nutzers): Einstellungen → T2med-Rechnungen übernehmen → „Zahlung zu
  gedruckten Rechnungen auch ohne Aufruf aus der Akte in T2med eintragen“ (Vorgabe aus, nur nach Freigabe durch T2med, nur im Live-Betrieb).
  Mit Anmeldung der Basis (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte) schreibt „Abschließen und in T2med eintragen“ den Zahlungseintrag:
  Kam der Patient früher schon aus T2med (gleicher Name und Geburtsdatum, genau eine T2med-ID), wird er über diese ID gelesen, sonst nach Name
  und Geburtsdatum gesucht; der Name in T2med muss zum Namen auf der Rechnung passen und genau ein Patient übrig bleiben. Klappt etwas nicht, ist
  die Zahlung trotzdem abgeschlossen und die Kasse zeigt „Nicht in T2med eingetragen … von Hand dokumentieren“ (bei unklarem Ausgang: in der Akte
  nachsehen); das Fenster bleibt dann offen. Verbindung `t2med_geraet` (freiwillig), braucht Basis 0.22.0-beta.218. Test `tests/ohne-akte.php`.
  Nicht mit echtem T2med, nicht auf der VM.

## 2.3.4-beta.105

- Herkunftsvermerk zu einem Projekt ohne Lizenz aus dem Kopf der `module.toml` entfernt (Wunsch des Nutzers 08.12.2026). Nicht auf der VM geprüft.

## 2.3.4-beta.104

- Beschreibung (`README.md`): drei neue Bilder zum Rechnungsversand – Rechnung aus T2med per E-Mail (verschlüsselt, Passwort per SMS), per Post über Letterxpress mit Duplikat, Sammelversand mit Rückfrage. Keine Änderung am Programm. Die Bilder zeigen erfundene Daten; Letterxpress und E-Mail sind dafür im Testbrowser eingeschaltet.

## 2.3.4-beta.103

Fehlerbehebungen nach der Durchsicht.

- **Kartenterminal bleibt nicht mehr dauerhaft belegt.** Bleibt eine Kartenzahlung ungeklärt, weil die Antwort von SumUp verloren ging, und kennt
  SumUp zehn Minuten lang keinen Umsatz dazu, gilt die Zahlung als nicht erfolgt. Wer stornieren darf, kann sie auch sofort mit
  „Am Terminal geprüft: nicht bezahlt“ beenden (frühestens nach zwei Minuten, nur wenn SumUp keinen Umsatz meldet; wird mit dem Anmeldenamen protokolliert).
  Einen Tag lang fragt die Kasse bei SumUp nach, ob die Zahlung doch noch eingegangen ist, und meldet das dann.
- **Kartenzahlungen werden im Hintergrund abgeglichen** (neuer Dienst, jede Minute). Wird das Fenster während der Zahlung geschlossen, erfasst die
  Kasse die Zahlung trotzdem und zeigt den Hinweis „Kartenzahlung ohne Abschluss“.
- **Lexware Office: keine doppelten Belege mehr.** Ist unklar, ob ein Beleg angekommen ist, sendet die Kasse ihn nicht mehr von selbst erneut.
  Unter Einstellungen → Buchhaltung steht dann „bitte prüfen“; nach dem Nachsehen in Lexware Office wählen Sie „vorhanden“ oder „erneut senden“.
- **Übergabe aus der Signatur:** wird nach dem Einlösen sofort gelöscht, gilt nur noch zwei Minuten und ist verschlüsselt (Signatur ab 0.1.0-beta.73;
  Übergaben einer älteren Signatur funktionieren weiter).
- Datenbank der Kasse: Version 32. Nicht gegen echtes SumUp oder Lexware Office, nicht im Browser und nicht auf der VM geprüft.

## 2.3.4-beta.102

- **Kennung der Zahlung im Namensraum von Praxisherz** (Wunsch von T2med: keine Verwechslung mit Produkten von Dr. Kienzle): Der Akteneintrag einer
  Zahlung trägt als `identifier` jetzt `https://praxisherz.de/fhir/identifier/zahlung` statt der Adresse des früheren Projekts `t2med-sumup`.
  Die Kennung wird nur geschrieben, nie gesucht; ältere Einträge in T2med bleiben unverändert. Test in `tests/fhir-error.php`. Nicht mit echtem T2med geprüft.
- README: „Kassieren in der Arztpraxis“ statt „in der Hausarztpraxis“ (Praxisherz ist für alle Fachrichtungen).

## 2.3.4-beta.101

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüwege an die heutige Seitenleiste angepasst (Einrichtung → Module, Einrichtung → Verbindungen, Einrichtung → T2med → Drittanbieter-Anbindung); ergänzt: Abzeichen des Versandwegs am Patientennamen, SMS nur an gültige Handynummern und Postversand ohne Handynummer, erneutes Kassieren nach Storno, Protokoll bei Änderungen an Leistungen. Keine Änderung am Programm.

## 2.3.4-beta.100

Fehlerbehebungen nach einer Durchsicht des ganzen Programms.

- **Nach einem Storno lässt sich wieder kassieren.** Eine stornierte Zahlung zählte weiter als „Zahlung dieses Vorgangs“; ein neuer Versuch
  für dieselbe Rechnung scheiterte mit einem Datenbankfehler. Doppelte Zahlungen für einen Vorgang bleiben ausgeschlossen (Datenbank-Stand 31).
- **Rechnungen aus dem Eingang ohne Aufruf aus T2med werden abgeschlossen.** Nach der Zahlung versuchte die Kasse einen Akteneintrag ohne
  Patientenbezug; der Vorgang blieb auf „Akteneintrag offen“ stehen. Solche Vorgänge schließen jetzt wie die freie Eingabe ohne Akteneintrag ab
  („Vorgang abschließen“). Mit Aufruf aus T2med bleibt alles wie bisher.
- **Startseite zeigt alle offenen Rechnungen,** nicht mehr nur die 30 neuesten Zeilen des Eingangs (bezahlte und ersetzte zählten dabei mit).
- **Leistungen und Preise ändern nur noch mit dem Recht „Leistungen verwalten“.** Bisher genügte das Recht zu kassieren; der Knopf erscheint
  jetzt nur mit dem Recht, und jede Änderung steht mit Anmeldename im Protokoll.
- Nur mit Tests geprüft; nicht auf der VM, nicht mit echtem T2med oder Kartengerät.

## 2.3.4-beta.99

- **Quittung automatisch drucken bei Kartenzahlung** (Wunsch des Nutzers): neue Einstellung unter Einstellungen → Bondrucker, neben der für
  Barzahlung. Nach jeder erfolgreichen Kartenzahlung kommt der Beleg von selbst aus dem Bondrucker (derselbe wie bei „Beleg drucken“), je
  Zahlung nur einmal. Scheitert der Druck, bleibt die Zahlung gültig; „Beleg drucken“ druckt erneut. Vorgabe: aus. Im Testmodus wird nur
  vermerkt, nichts gedruckt. Nicht mit echtem Bondrucker und Kartengerät geprüft; vollständiger Testlauf auf Wunsch ausgelassen.

## 2.3.4-beta.98

- **Neue Einstellung** (Einstellungen → Rechnungsversand, Wunsch des Nutzers): „Per Post senden, wenn die gültige Handynummer für das Passwort per
  SMS fehlt und der Patient dem Geburtsdatum als Passwort nicht zugestimmt hat“. Der Sammelversand wählt für solche Patienten dann von selbst den
  Brief (mit Duplikat, wenn so gemerkt). Hat der Patient im Fragebogen oder am Pad das Geburtsdatum als Passwort gewählt, bleibt es bei der E-Mail.
  Vorgabe: aus. Braucht den eingeschalteten Postversand.
- **Handynummer wird der Form nach geprüft:** Für das Passwort per SMS gilt nur eine Handynummer (deutsche Nummern mit 015x/016x/017x, ausländische
  mit Ländervorwahl); Festnetznummern nicht mehr. In der Rechnungskarte bleibt der Knopf „per E-Mail senden“ ausgegraut, bis die Nummer stimmt.
- Keine Entwürfe gezeigt. Nicht im Browser, nicht mit echtem Versand und nicht auf der VM geprüft.

## 2.3.4-beta.97

- **Hinterlegter Versandweg an der Kasse sichtbar und vorgewählt** (Wunsch des Nutzers, Entwurf A): Ist für den Patienten ein Versandweg
  hinterlegt (in der Kasse gemerkt, im Fragebogen oder am Unterschriftenpad gewählt), steht er als grünes Abzeichen am Patientennamen
  („E-Mail · SMS“, „E-Mail · Geburtsdatum“, „Post“, „Post · Duplikat“). Bei Rechnungen, die über „vKasse“ kamen, ist die passende
  Schaltfläche grün mit „Wunsch“ markiert und vorgewählt – also „Per E-Mail“ statt Letterxpress, wenn der Patient das wünscht.
  Alle anderen Wege (Karte, Bar, Überweisung, Per Post) bleiben wählbar. Ohne hinterlegten Weg steht „? Versand“ am Namen, vorgewählt bleibt Karte.
- Unverändert: Bei Post mit Duplikat und beidseitigem Druck fügt die Kasse bei ungerader Seitenzahl eine Leerseite ein, damit das Duplikat
  auf einem neuen Blatt beginnt (seit beta.92, Test vorhanden).
- Nur in der Vorschau (Chromium) geprüft; nicht mit echtem Mail-/SMS-Versand, Letterxpress oder auf der VM.

## 2.3.4-beta.96

- **Passwortweg nach Wunsch des Patienten** (Wunsch des Nutzers): Hat der Patient im Fragebogen oder am Unterschriftenpad gewählt, ob das Passwort
  der Rechnung per SMS kommt oder sein Geburtsdatum ist, verschickt die Kasse diesem Patienten so – unabhängig von der Einstellung unter
  Einstellungen → Rechnungsversand, die nur noch gilt, wenn der Patient nichts gewählt hat. Der Wunsch steht in der Rechnungskarte („per E-Mail,
  Passwort per SMS“) und bleibt, wenn Sie nur die Adresse ändern; bei „per Post“ entfällt er. Wünscht der Patient die SMS und fehlt die
  Handynummer oder der SMS-Versand, nennt die Kasse das als Hindernis (Ersatz per Post nach Ihrer Einstellung).
- Keine Entwürfe gezeigt. Nicht mit echtem Mail-/SMS-Versand und nicht auf der VM geprüft.

## 2.3.4-beta.95

- **Versandweg vom Unterschriftenpad:** Wählt der Patient den Rechnungsversand im Modul Signatur am Pad, übernimmt die Kasse das ebenso als
  Voreinstellung wie aus dem Fragebogen; in der Rechnung steht dann „Vom Patienten am Unterschriftenpad gewählt“. Nicht auf der VM geprüft.

## 2.3.4-beta.94

- **Fehler behoben: Rechnung per E-Mail ließ sich unter Ubuntu 26.04 nicht verschlüsseln** („Die Rechnung ließ sich nicht verschlüsseln. Es wurde
  nichts verschickt.“). Ubuntu 26.04 erlaubt dem Programm qpdf (AppArmor) nur Dateien mit der Endung `.pdf`; die Kasse gab ihm eine Zwischendatei
  ohne Endung und das Passwort über eine Datei, die es nicht lesen durfte. Jetzt enden alle Zwischendateien auf `.pdf`, das Passwort kommt über
  eine Pipe (weiterhin nie auf der Befehlszeile). Aus demselben Grund blieb vor dem Versand per Post oder E-Mail der Rechteschutz der
  T2med-Rechnung bestehen, und das Duplikat konnte die Seitenzahl nicht lesen – beides behoben.
- Aufgefallen durch die Prüfung auf GitHub (dort ist AppArmor aktiv). **Nicht geprüft:** auf der VM.

## 2.3.4-beta.93

- **Versandweg aus dem Fragebogen** (Wunsch des Nutzers): Wählt der Patient im Modul Fragebogen, wie er Rechnungen bekommen möchte (Brief, Brief mit
  Duplikat oder E-Mail), übernimmt die Kasse das als Voreinstellung für diesen Patienten – für die einzelne Rechnung und den Sammelversand. In der
  Rechnung steht dann „Vom Patienten im Fragebogen gewählt“. Wer den Weg in der Kasse von Hand ändert, ersetzt die Wahl; es gilt immer die jüngste.
  „E-Mail“ ohne gültige Adresse wird nicht übernommen.
- Der Patient wird jetzt auch erkannt, wenn der Name anders geschrieben ist („Mustermann, Max“, „Max Mustermann“, mit oder ohne Titel); bisher
  gemerkte Versandwege bleiben gültig.
- Technik: Austauschordner mit dem Modul Fragebogen, Datenbank-Fassung 30.
- **Nicht geprüft:** auf der VM (Austauschordner mit echten Rechten).

## 2.3.4-beta.92

- **Rechnung per E-Mail, verschlüsselt** (Wunsch des Nutzers; Einstellungen → „Rechnungsversand“): Rechnungen aus dem Eingang gehen auf Wunsch per
  E-Mail an den Patienten. Die Rechnung ist dabei geschützt, wahlweise
  - als **verschlüsseltes PDF** (AES-256) oder
  - als **ZIP-Datei mit Passwort** (AES-256); nach dem Entpacken ist das PDF frei und lässt sich ohne Passwort weiterleiten, z. B. an die Versicherung.
  Das Passwort kommt wahlweise **per SMS** auf das Handy (zwölf Zeichen, zweiter Weg; braucht Einrichtung → Verbindungen → SMS) oder ist das
  **Geburtsdatum** des Patienten (TTMMJJJJ; bequem, aber deutlich schwächer – der Hinweis steht in den Einstellungen).
  In der Rechnung gibt es dafür die neue Zahlungsart „Per E-Mail“; E-Mail-Adresse und Handynummer kommen, wenn vorhanden, aus T2med.
- **Versandweg je Patient dauerhaft merken:** Post oder E-Mail, bei Post zusätzlich „mit Duplikat“ (Haken „Für diesen Patienten merken“).
  Gespeichert wird unter einem Prüfwert aus Name und Geburtsdatum; Adresse und Handynummer liegen verschlüsselt in der Datenbank der Kasse.
- **Duplikat beim Postversand:** Auf Wunsch hängt die Kasse eine Kopie mit dem Aufdruck „Duplikat“ an den Brief (einzeln wählbar, je Patient merkbar,
  Vorgabe in den Einstellungen).
- **Sammelversand:** In der Liste „Offen“ lassen sich Rechnungen anhaken („Alle markieren“) und mit einem Knopf versenden. Jede Rechnung geht den
  für den Patienten gemerkten Weg, sonst den in den Einstellungen gewählten Standard (nichts oder Post); geht E-Mail nicht (keine Adresse, keine
  Handynummer), auf Wunsch ersatzweise per Post. Vor dem Versand zeigt eine Rückfrage, wie viele Rechnungen welchen Weg nehmen; danach steht bei
  jeder Rechnung, was geschehen ist. Höchstens 50 Rechnungen auf einmal; nötig ist das Recht „Rechnungen versenden“.
- Im Testmodus der Kasse wird nichts verschickt (weder Brief noch E-Mail noch SMS).
- Technik: neues Paket `php-zip`, Verbindung `nachrichten` der Basis, Datenbank-Fassung 29.
- **Nicht geprüft:** echter E-Mail- und SMS-Versand, Letterxpress mit Duplikat, die VM. Geprüft mit Tests (`tests/versand.php`: PDF und ZIP werden
  mit dem Passwort wieder geöffnet) und in der lokalen Vorschau. Für die Oberfläche wurden keine Entwürfe gezeigt. ZIP-Dateien mit AES öffnen
  nicht alle Geräte ohne Zusatzprogramm (der Windows-Explorer älterer Fassungen z. B. nicht).

## 2.3.4-beta.91

- **Eigener Code statt Übernahme:** Die Teile der Kasse, die aus t2med-sumup 1.4.1 von Dr. Thomas Kienzle stammten (dort ohne Lizenz veröffentlicht), sind neu geschrieben:
  Kernklassen (`App.php` in den betroffenen Funktionen, `SumUpClient`, `FhirClient`, `HttpClient`, `Command`, `Config`, `Database`, `InvoiceReceipt`, `ReceiptPdf`,
  `ReceiptPrinter`, `ReceiptMailer`, `Catalog`, `ServiceCatalog`, `Money`, `TransportError`, Beispiel-Konfiguration), Oberfläche (`app.js`, `seiten/api.php`, `index.php`,
  `receipt.php`, `starter.php`, `settings-api.php`, neu `json-rahmen.php`) und die zugehörigen Tests (neu `tests/kassen-hilfe.php`). Öffentliche Schnittstellen, Datenbank,
  gespeicherte Daten, JSON-Felder und Belegausgabe (Byte für Byte verglichen) bleiben gleich; einzelne Fehlermeldungen sind neu formuliert. Gleiche Zeilen mit dem Original
  (ab 25 Zeichen): vorher bis 100 % je Datei, jetzt höchstens 8 % und nur allgemeine Zeilen (Signaturen, Standardaufrufe). Das Tabellenschema (`schema.sql`) bleibt als Datenformat.
- **Lizenzdatei:** Anhang nennt nur noch die aus Kienzlefax übernommenen Teile. Stand der Herkunft: `docs/PLAN-EIGENER-CODE.md`.
- Mit allen Tests der Kasse und Chromium in der lokalen Vorschau geprüft; **nicht auf der VM, nicht mit echtem SumUp-Terminal, T2med oder Bondrucker.**

## 2.3.4-beta.90

- Beschreibung des Moduls (`README.md`): statt einer veralteten Versionsnummer steht dort der Verweis auf die Release-Notizen; Bilder neu erzeugt. Keine Änderung am Programm.

## 2.3.4-beta.89

- Kassieren ohne Unterschrift wird mit Namen protokolliert: Wer die Rückfrage bestätigt, steht mit Namen, Anmeldenamen und Uhrzeit an der Zahlung (Datenbank 28). Unter Vorgänge trägt die Zahlung die Marke „ohne Unterschrift“ mit dem Namen; das Protokoll der Einstellungen vermerkt Anmeldename und Zahlungskennung (ohne Patientendaten).
- Nur mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.88

- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 2.3.4-beta.87

- **Einstellungen mit Bereichen links:** Die Einrichtung der Kasse zeigt ihre Gruppen (Zahlung & T2med, Rechnungseingang, Praxis & Rechnungen, Drucker, Buchhaltung, Arbeitsplätze, Protokoll) jetzt wie die anderen Module in einer Leiste links, Rotes zuerst; rechts steht immer nur ein Bereich. Am Handy liegt die Leiste oben (braucht Basis 0.22.0-beta.124; mit älterer Basis wie bisher).
- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 2.3.4-beta.86

- Test `tests/hoechstwert.php` vergleicht die Rechnung im Browser nur, wenn Node.js vorhanden ist (die Prüfung im Ubuntu-26.04-Container hat keins). Keine Änderung am Programm.

## 2.3.4-beta.85

- **Neu: Höchstwerte der Laborziffern** (Wunsch des Nutzers). Laborleistungen mit der Kennung H1 bis H4 (z. B. „3562.H1“ Cholesterin) dürfen zusammen höchstens den Höchstwert ihrer Gruppe kosten (GOÄ Abschnitt M, Allgemeine Bestimmung 6: 3541.H = 480 Punkte, 3630.H = 870, 3631.H = 1400, 3633.H = 550). Ist die Summe höher, bleiben die Einzelleistungen auf der Rechnung (mit „Einzeln … €, im Höchstwert enthalten“ und 0,00 €), und die Kasse setzt die Höchstwert-Ziffer mit dem Höchstbetrag dazu. Sie rechnet mit dem niedrigsten Faktor der Gruppe, so wird nie zu viel berechnet. Das gilt in der Auswahl, auf Beleg und Rechnung, im Akteneintrag, in der Übergabe an Signatur und in der Buchhaltung.
- **GOÄ-Verzeichnis ergänzt:** Die 63 Laborziffern mit H-Kennung und die 4 Höchstwert-Ziffern fehlten bisher (das Einleseprogramm erkannte „3562.H1“ nicht als Nummer). Die Suche findet sie auch ohne Kennung („3562“); vorhandene Einträge sind unverändert.
- **Neu: Rückfrage bei fehlender Unterschrift** (Wunsch des Nutzers). Ist bei einer gewählten Leistung „Unterschrift erforderlich“ angehakt und aus Signatur noch kein unterschriebenes Dokument eingegangen, fragt die Kasse vor dem Kassieren an der Stelle nach („Ohne Unterschrift kassieren?“). Ohne Bestätigung lehnt auch der Server die Zahlung ab. Als unterschrieben gilt der Besuch, sobald das PDF aus Signatur bei der Kasse ankommt, bei Patienten aus T2med auch eine Unterschrift desselben Patienten aus den letzten 12 Stunden. Datenbank 27.
- Mit Tests und in der lokalen Vorschau geprüft, **nicht auf der VM** und nicht mit echtem Signatur-Pad. Die Höchstwert-Regel bitte einmal an einer echten Laborrechnung mit der Abrechnungsstelle gegenprüfen.


## 2.3.4-beta.84

- **Neu: Buchhaltung** (Wahl des Nutzers: Entwurf C mit den Monatskacheln aus B; Patientennamen standardmäßig aus, einstellbar). Unter Einstellungen → Buchhaltung (nur Admins):
  - **DATEV-Datei:** am Ersten jedes Monats wird der Vormonat als Buchungsstapel (DATEV-Format EXTF 7.0, Windows-1252) erstellt und als ZIP mit den Rechnungs-PDFs bereitgestellt, auf Wunsch im Netzwerkspeicher abgelegt (Ordner `Buchhaltung/{jahr}`). Konten für SKR03/SKR04 mit Vorschlägen (Karte, bar, Überweisung, Erlöse steuerfrei/7 %/19 %), Berater- und Mandantennummer. Storno als Gegenbuchung. Jede Buchung steht in genau einer Datei; was später dazukommt, geht in einen Nachtrag. Gespeicherte Dateien bleiben unverändert herunterladbar.
  - **Lexware Office:** jede Zahlung sofort als Beleg (Storno als Gutschrift), Sammelkontakt statt Patientenkontakt, auf Wunsch mit Rechnungs-PDF; bei Störungen bis zu 8 Versuche, Fehler erscheinen als Hinweis. „Erneut senden“ je Monat.
  - **Monatskacheln** mit dem Stand je Monat (läuft, bereit, übertragen, Nachtrag), Knöpfe „DATEV-Datei jetzt erstellen“ und Herunterladen; Spalte „Buchhaltung“ in den Vorgängen.
  - Erfasst wird erst ab dem Monat des Einschaltens; Zahlungen im Testmodus gehen nie an Lexware Office.
  - Rechnungs-PDFs aus T2med bleiben höchstens 100 Tage, solange die Buchhaltung sie noch braucht.
- Neuer Dienst `kienzle-kasse-buchhaltung.timer` (jede Minute, tut nichts, solange beides aus ist). Datenbank 26.
- Mit Tests geprüft (auch ZIP und CSV-Aufbau, Lexware mit nachgestellter Schnittstelle). **Nicht geprüft:** Import der Datei in DATEV, echtes Lexware-Office-Konto (die Beschreibung der Schnittstelle war aus der Sitzung nicht erreichbar, der Aufbau folgt dem bekannten Stand), nicht auf der VM. Konten bitte mit der Steuerkanzlei abstimmen.


## 2.3.4-beta.83

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 2.3.4-beta.82

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM. Zahlungsarten, Zahnrad und Druckhinweis mit gezeichneten Symbolen; Patienten aus T2med tragen die gemeinsame Marke mit rotem Herz und „T2med“.
- **Rückfragen bei Geld ohne Browser-Fenster** (Wahl des Nutzers: Entwurf B): Bei „bar erhalten?“, Storno, Zahlungseingang, Versand per Post und Löschen klappt unter der Zeile ein Feld mit Patient, Betrag und Folge auf (`rueckfrage.js`, `window.ksRueckfrage`); der Storno-Grund wird dort eingetragen.
- **Kasse am Handy** (Wahl des Nutzers: Entwurf A): Unter 760 px zeigt die Startseite zuerst die Rechnungen; Antippen öffnet die Kassenansicht als ganze Seite, „Rechnungen“ führt zurück. Im Browser bei 390 px geprüft, nicht am echten Handy.

## 2.3.4-beta.81

- Test `tests/cash.php` rechnet in der Zeitzone der Praxis (Europe/Berlin); am Monatsletzten kurz vor Mitternacht UTC schlug er sonst fehl. Keine Änderung am Programm.

## 2.3.4-beta.80

- **Fehler behoben: Im Vorlagen-Editor ließ sich nur das erste Rechteck setzen, danach oft „Fehler 504“.** Bei Rechnungen ohne Textebene startete jedes Rechteck eine neue Texterkennung über bis zu vier Seiten; das dauerte auf dem Server länger als die 120 Sekunden, die er auf eine Antwort wartet, und mehrere Rechtecke liefen gleichzeitig. Jetzt:
  - Texterkennung nur für die gezeigte Seite; das Ergebnis wird je Rechnung und Seite gemerkt, jedes weitere Rechteck ist sofort da.
  - Die Texterkennung beim Eingang über „vKasse“ bleibt für nicht erkannte Rechnungen gemerkt, „Testen“ muss nicht neu erkennen. Bei erkannten Rechnungen wird sie sofort gelöscht.
  - Rechtecke werden nacheinander geschickt; solange eines gelesen wird, zeigt die Vorschau „Wird gelesen …“. Bei einer Zeitüberschreitung steht dort, dass es beim nächsten Versuch meist klappt.
  - „Testen“ und „Speichern“ prüfen weitere nicht erkannte Rechnungen höchstens 45 Sekunden lang und sagen, wie viele offen geblieben sind.
- Der Zwischenspeicher liegt im Ordner der nicht erkannten Rechnungen (Rechte 0700/0600) und wird mit der Rechnung gelöscht (Übernahme, Löschen, Liste leeren, spätestens nach 7 Tagen).
- Mit Tests (auch Bild-PDF mit Texterkennung) geprüft, **nicht auf der VM**.

## 2.3.4-beta.79

- **Neu: Rechnungsvorlagen** (Wahl des Nutzers: Liste aus Entwurf C, Rechteck ziehen aus A, Probe aus B). Es kann mehrere Rechnungsformate aus T2med geben. Unter Einstellungen → Rechnungseingang stehen die Vorlagen: die eingebaute „T2med-Liquidation“ und eigene, jede mit Bearbeiten und Löschen (mit Rückfrage an der Stelle) und der Zahl erkannter Rechnungen.
- **Nicht erkannte Rechnung** (über „vKasse“, kein Format passte): „Als neue Vorlage“, „Nur diese Rechnung von Hand“ oder Löschen. Im Editor wählt man ein Feld und zieht auf der Seitenvorschau ein Rechteck um den Wert; Praxisherz liest den Text darin (Textebene, sonst Texterkennung) und schlägt die Beschriftung links davon bzw. darüber vor (änderbar). Felder: Erkennungsmerkmal (Text, der nur auf dieser Rechnungsart steht), Rechnungsnummer, Rechnungsdatum, Gesamtbetrag, Patient, freiwillig Geburtsdatum (wenn getrennt vom Namen) und Zahlbetrag (Gegenprobe).
- **„Testen“** liest die Rechnung nur mit der neuen Vorlage und zeigt die Werte; dazu, wie viele der übrigen nicht erkannten Rechnungen passen (nur die Zahl, keine fremden Patientendaten). **„Speichern“** übernimmt danach alle passenden nicht erkannten Rechnungen in den Eingang.
- Erkennung: Steht das Merkmal einer Vorlage auf der Rechnung, wird zuerst nur mit ihren Beschriftungen gelesen, danach wie bisher mit der eingebauten; gleiche Prüfungen (eindeutige Werte, Betrag im erlaubten Bereich, bei Texterkennung mit Zahlbetrag die Gegenprobe). Die Vorlage speichert nur Name, Merkmal und Beschriftungen (Tabelle `invoice_templates`, Datenbank 25), nie Werte oder die Rechnung.
- „Patient, *TT.MM.JJJJ“ (Sternchen vor dem Geburtsdatum) wird jetzt auch bei der eingebauten Vorlage gelesen.
- Mit Tests (erfundene „Privatrechnung“) und im Browser der lokalen Vorschau geprüft, **nicht mit echten T2med-Rechnungen und nicht auf der VM**.

## 2.3.4-beta.78

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 2.3.4-beta.77

- **Lizenz geändert:** `LICENSE` des Moduls wie die Basis ab 0.22.0-beta.86 – Nutzung nur mit gültigem Lizenzschlüssel (Testlizenz, kostenpflichtiges Abonnement
  oder Zuteilung), keine Beschränkung auf Praxisformen mehr. Kein Programmteil geändert.

## 2.3.4-beta.76

- **Neue Lizenz:** `LICENSE` des Moduls ist jetzt die „Nutzungslizenz von Praxisherz“ (wie die Basis ab 0.22.0-beta.83) statt MIT: kostenfrei für Einzelpraxen,
  Gemeinschaftspraxen und Praxisgemeinschaften bis 20 Ärztinnen und Ärzte, nicht für MVZ und investorengeführte Praxen. Kein Programmteil geändert.

## 2.3.4-beta.75

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.
- **Ton bei Neuem:** Der Hinweis für eine neue Rechnung im Eingang trägt die Kennung `ton`; die Basis (ab 0.22.0-beta.78) spielt dann in geöffneten Praxisherz-Seiten einen kurzen Ton. Abschalten je Person: Mein Konto → Hinweise.
- Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.74

- **Fehlermeldungen an der Stelle statt als Meldefenster:** Startseite, Vorgänge und Kassenansicht zeigen Meldungen in einem Kasten auf der Seite (zum Wegklicken). Technische Angaben wie „HTTP 502“ stehen nicht mehr im Text, sondern hinter „Details“.
- **Anrede „Sie“** in allen Texten und Hilfen (Wunsch des Nutzers).
- Mit Tests geprüft, nicht auf der VM und nicht im Browser am Kartenleser.

## 2.3.4-beta.73

- **Abmeldung bei Untätigkeit wirkt jetzt auch hier** (Wunsch des Nutzers): Abfragen, die die Seite von selbst wiederholt (Rechnungsliste und Tageswerte der Startseite, neue Rechnungen in der Kassenansicht); Abfragen während einer laufenden Zahlung zählen weiter als Arbeit, tragen die Kennung `X-Praxisherz-Hintergrund` und verlängern die Sitzung nicht mehr. Zwei Minuten vor der Abmeldung erscheint die gelbe Leiste der Basis mit „Angemeldet bleiben“.
- Mit Tests geprüft, nicht auf der VM und nicht hinter echtem nginx.

## 2.3.4-beta.72

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): `GET /kasse/hinweise` liefert mit dem Recht „kassieren“ die Zahl offener Rechnungen im Eingang (ohne zurückgestellte und überwiesene). Daraus entstehen die Karte „Mein Überblick“, der Zähler neben „Kasse“ in der Seitenleiste und die Zahl im Titel des Browser-Tabs. Nur Zahlen, keine Patientennamen. Braucht Basis 0.22.0-beta.73.
- Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.71

- **Vorgangsspalte der Startseite neu (wie in der Signatur, Wahl des Nutzers):** 380 px breit; oben „Vorgänge“ mit Drehpfeil, Reiter Offen | Bezahlt | Zurückgestellt | Alle mit Anzahl, Suche nach Name oder Rechnungsnummer, Chips Alle | T2med | IGeL. Jede Rechnung ist eine Zeile mit farbigem Seitenstreifen (grün offen, gelb zurückgestellt/Überweisung offen, blau überwiesen, grau bezahlt, rot storniert). Zurückstellen, Überwiesen und Löschen sind runde Symbolknöpfe; Löschen fragt an der Stelle nach („Rechnung löschen?“ ✓/✕). Braucht Basis 0.22.0-beta.72. Mit Tests und im Vorschau-Browser geprüft, nicht auf der VM.

## 2.3.4-beta.70

- Menüwege in Hinweisen und Hilfetexten nach der neuen Seitenleiste der Basis (0.22.0-beta.71): „Einrichtung → Praxisdaten/Server/Arbeitsplätze/T2med/Verbindungen/Dienste/Sicherung/Updates/Module/Sicherheit“ statt „Praxis → …“ bzw. „Betrieb → …“. Die Suche der Seitenleiste springt mit `?suche=` in die Namenssuche der Startseite. Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.69

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM. Gilt für Leistungen und Kombinationen in den Einstellungen; die Kassenansicht selbst folgt mit der neuen Vorgangsspalte.

## 2.3.4-beta.68

- Menüwege wie in der Basis ab beta.57: „Praxis → Arbeitsplätze“ statt „Einrichten → Arbeitsplätze“; die T2med-Verbindung und die Aufrufadressen stehen unter „Praxis → T2med“ (Link der Einstellungen „Zahlung & T2med“ führt dorthin). Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.67

- **Einrichtung über den Praxisherz-Agent:** Der Einrichtungs-Überblick nennt statt der früheren Einzelschritte (Zertifikat, Starter, Drucker „vKasse“/„vBriefversand“ am PC) nur noch einen Punkt: Praxisherz-Agent auf den Kassen-PCs installieren (Einrichten → Arbeitsplätze); er richtet Starter, Zertifikat und die Drucker selbst ein. Ob die Drucker auf dem Server bereitstehen, zeigt der Überblick weiter.
- Karten „Drucker vKasse“ und „Drucker vBriefversand“: ein Satz zum Agent, die Anleitung für Windows (IPP, PowerShell), Mac und Fehlerfälle steht als Notweg eingeklappt unter „Von Hand einrichten“ (Stil von Praxisherz). Die Karte „Arbeitsplätze“ und die T2med-Anleitung nennen den Agent; die T2med-Anleitung verweist auf die gesammelten Aufrufadressen unter Praxis → Verbindungen → T2med.
- Menüwege in allen Hinweisen und Fehlermeldungen wie in Praxisherz heute (Praxis → Praxis/Drucker/Verbindungen/Benutzer und Gruppen, Betrieb → Module, Einrichten → Arbeitsplätze); Praxisname, Anschrift, Kontodaten und Umsatzsteuer verweisen auf Praxis → Praxis. Rechte heißen in Meldungen wie in der Rechte-Übersicht.
- Aufgeräumt: der nicht mehr genutzte eigene Starter-Schlüssel der Kasse (`launcher_key`; vorhandene Grundwerte damit laden weiter), ungenutzte Hilfetexte und Stilregeln aus der alten Gestaltung. Mit Tests geprüft, nicht auf der VM und nicht im Browser.

## 2.3.4-beta.66

- Hinweise auf die frühere Aufrufadresse `kienzle-kasse://` und die alte Einrichtung entfernt. Mit Tests geprüft.

## 2.3.4-beta.65

- Neu veröffentlicht nach dem Bereinigen der Git-Geschichte (gleicher Inhalt wie die vorige Vorabversion). Die vorigen Vorabversionen bitte auf GitHub löschen.

## 2.3.4-beta.64

- Ablage aus Signatur: Enthält der Auftrag einen Akteneintrag (Text und Kürzel aus der Signaturvorlage), schreibt die Kasse ihn nach dem PDF als Freitext in die T2med-Akte. Scheitert nur der Eintrag, meldet sie einen Hinweis; das PDF bleibt abgelegt. Mit Tests geprüft, nicht mit T2med.

## 2.3.4-beta.63

- Drucker und Excel tragen „Praxisherz“ statt „Kienzle-SumUp“ (Druckauftrag, Belegdruck, Dateieigenschaften, Druckermodell vKasse/vBriefversand). Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.62

- Texte: „die Suite“/„der Suite“ heißt jetzt überall „Praxisherz“. Nur Texte geändert, mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.61

- Testdatei beim Verbindungstest der Ablage heißt jetzt `praxisherz-kasse-verbindungstest.txt`. Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.60

- **Neue Aufrufadresse aus T2med: `praxisherz-kasse://…`** (Einstellungen, Anleitung). Die frühere Adresse `kienzle-kasse://…` funktioniert weiter. Braucht Basis 0.22.0-beta.32. Mit Tests geprüft, nicht auf der VM und nicht mit T2med.

## 2.3.4-beta.59

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite; Wunsch von T2med nach einem unterscheidbaren Namen).
- Nur Texte geändert, in der Kassenansicht das Herz-Symbol oben links. Ersetzt 2.3.4-beta.58 (Zwischenstand mit anderem Namen, bitte nicht verwenden).
- Mit Tests geprüft, nicht auf der VM.

## 2.3.4-beta.57

- **Kein Demo-Schlüssel mehr (Vorgabe von T2med).** Fehlt der T2med-API-Schlüssel unter Verwaltung → Verbindungen → T2med, verbindet sich die Kasse nicht mit T2med und meldet das klar. Live-Betrieb lässt sich ohne Schlüssel nicht einschalten.
- **Nur noch dokumentierte T2med-Funktionen.** Die Kasse fragt nicht mehr `GET /metadata` ab, sucht nicht mehr nach vorhandenen Zahlungseinträgen (`GET /Observation`) und legt nicht mehr bedingt an (`ifNoneExist`).
- Ist ein Schreibversuch in die Akte ungeklärt (z. B. Antwort verloren), schreibt die Kasse erst nach Rückfrage erneut: „Akte geprüft – erneut schreiben“. Vorher bitte in der T2med-Akte nachsehen, ob der Zahlungseintrag schon da ist.
- Mit Tests geprüft. **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 2.3.4-beta.56

- **Neu: Patientenübergabe aus Signatur.** Wurde ein Patient direkt aus T2med in der Signatur geöffnet, führt dort „Zur Kasse“ in die Kasse. Die Kasse übernimmt den T2med-Zugang der Signatur, legt einen Besuch an wie beim Aufruf aus T2med (Patientenkarte oben, Aktenaufruf) und schreibt die Zahlung in die Akte. Der Zugang endet spätestens 4 Stunden nach dem ursprünglichen Aufruf.
- Die Übergabe gilt einmal und höchstens 5 Minuten (`/kasse/#uebergabe=<code>`, Datei im gemeinsamen Ordner mit Signatur, wird beim Einlösen gelöscht).
- Mit Tests und in der Vorschau geprüft. **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 2.3.4-beta.55

- **„T2m-Rechnung“ und „IGeL“ oben in der Patientenkarte.** Liegt für den Patienten eine offene T2med-Rechnung vor, ist „T2m-Rechnung“ vorgewählt: Die Rechnung steht in der Mitte, wo sonst die IGeL-Liste steht. „IGeL“ zeigt dort wieder die Leistungsliste. Das gilt für Patienten aus T2med und für Rechnungen aus dem Eingang.
- **Das Bezahlfeld steht immer rechts an derselben Stelle**, auch bei Rechnungen (Zahlart mit Symbolen, darunter der große Knopf).
- **Akte öffnen:** Ein Klick auf den Namen oder das T2med-Etikett (Herz) öffnet die Patientenakte in T2med am eigenen PC. Das läuft über den GDT-Aufruf der Basis und den Kienzle-Agent, wie im Telefon. Dafür merkt sich die Kasse die T2med-Patientennummer (Datenbank Version 24); bei Rechnungen aus dem Eingang gibt es keinen Aktenaufruf.
- „Entfernen“ ist nur noch eine Mülltonne, der Name hat Vorrang: Er wird nicht gekürzt, die Knöpfe rücken notfalls in eine zweite Zeile. Bei einer Rechnung eines anderen Patienten zeigt die Karte diesen, „Zum Patienten“ führt zum gemerkten Patienten zurück.
- In der Vorschau mit erfundenen Daten geprüft (Wechsel der Knöpfe, Aktenaufruf mit nachgestellter Antwort der Basis). **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 2.3.4-beta.54

- **Wechsel zu Signatur im selben Tab:** „Zur Unterschrift“ öffnet Signatur jetzt im selben Tab statt in einem neuen. Der Patient bleibt oben erhalten, und Signatur springt nach der Unterschrift hierher zurück zum Bezahlen. Die gewählten Leistungen stehen dann noch da.
- Die Patientenkarte nutzt das neue Bauteil der Basis (ab Basis 0.22.0-beta.22, `docs/MODUL-GESTALTUNG.md`).
- **Nicht auf der VM geprüft.**

## 2.3.4-beta.53

- **Neu: Patient aus T2med bleibt oben (Entwurf B3).** Über der Kasse steht eine Karte mit großem Herz-Etikett „T2med“, dem Namen und dem Geburtsdatum. Sie bleibt stehen, auch wenn man eine Rechnung aus der Liste öffnet, zur freien Eingabe, zu „IGeL“, „Vorgänge“ oder „Einstellungen“ wechselt und zurückkommt; sie gilt für diesen Browser-Tab.
  - **„Zum Patienten“** holt ihn wieder in die Kasse.
  - **„Entfernen“** nimmt ihn heraus.
  - Läuft der T2med-Zugang ab (4 Stunden), verschwindet die Karte von selbst. Die doppelte Namenszeile in der Kasse entfällt.
- **Einfache Symbole auf den Zahlungsknöpfen** (Karte, Bar, Überweisung, Per Post) in der freien Eingabe und bei Rechnungen, als Linien wie die übrigen Symbole der Suite statt Emojis.
- **Alle Seiten der Kasse sind gleich breit** wie die Startseite. „IGeL“ und „Einstellungen“ waren schmaler.
- In der Vorschau mit erfundenen Daten geprüft (Ablauf: Patient kommt, Wechsel zu IGeL und zurück, Rechnung, „Zum Patienten“, „Entfernen“). **Nicht auf der VM geprüft.**

## 2.3.4-beta.52

- **Fehler behoben: Leistungen ließen sich nicht auswählen, die Zahlungsknöpfe lagen falsch,** wenn ein Patient aus T2med kam und für ihn eine offene T2med-Rechnung vorlag. Die Rechnung rutschte dann in die linke Spalte, die Leistungsliste in die schmale rechte und die Zahlung darunter. Jetzt steht die offene Rechnung in einer eigenen Zeile über „Leistungen | Zahlung“.
- In der Vorschau mit erfundenen Daten geprüft. **Nicht auf der VM geprüft.**

## 2.3.4-beta.51

- **Neu: Unterschriebene Dokumente aus Signatur in die T2med-Akte.** Bei „Zur Unterschrift“ merkt sich die Kasse den T2med-Zugang dieses Besuchs. Nach der Unterschrift legt Signatur das PDF in den gemeinsamen Austauschordner (`/var/spool/kienzle/austausch/kasse_signatur`). Der neue Dienst `kienzle-kasse-signatur` (ausgelöst über `.path`) schreibt es als `DocumentReference` (Profil „Anhang“) in die Akte und meldet das Ergebnis an Signatur zurück.
- Der T2med-Zugang bleibt dafür nach dem Kassieren erhalten, solange eine Unterschrift offen ist, höchstens bis zum Ablauf nach 4 Stunden. Danach und nach dem Ablegen wird er gelöscht. Ist er abgelaufen, nimmt die Kasse einen anderen noch gültigen Aufruf desselben Patienten.
- Neu als Voraussetzung: `core_api = "2"` (Basis ab 0.22.0), Datenbank Version 23 (Spalte `visits.signatur_offen`).
- Geprüft mit Tests (`tests/signatur-ablage.php`). **Nicht gegen echtes T2med und nicht auf der VM geprüft: bitte zuerst mit einem Testpatienten.**

## 2.3.4-beta.50

- Nur Tests: Startseite-, vBriefversand- und Letterxpress-Test rechnen das Datum in der Zeitzone der Kasse (Europe/Berlin) (scheiterte sonst zwischen 23 und 24 Uhr UTC). Keine Änderung am Programm.

## 2.3.4-beta.49

- **Hinweis zur Versandart:** „Nur Inland“ ist als empfohlen gekennzeichnet, „Automatisch“ als fehleranfällig (Letterxpress erkennt die Anschrift im PDF nicht immer); die Fehlermeldung „keine lesbare Anschrift“ empfiehlt dasselbe.

## 2.3.4-beta.48

- **Knopf „Per Post senden“ in der Vorgänge-Liste** (Spalte „Post“, nur mit dem Recht „Rechnungen per Post senden“): Er erscheint bei T2med-Rechnungen aus dem Rechnungseingang, die noch nicht an Letterxpress gingen, und fragt vor dem Versand nach. Eine Rechnung lässt sich nur einmal verschicken: Nach dem Versand (auch im Testbetrieb) verschwindet der Knopf, und der Server lehnt einen zweiten Versand ab. Bezahlte oder gerade kassierte Rechnungen werden nicht verschickt. Voraussetzungen wie bei „Per Post senden“ an der Kasse (Letterxpress eingeschaltet, Original-PDF noch vorhanden).
- **Erfolgsmeldungen an der Kasse grün statt rot** (z. B. „Rechnung … wurde an Letterxpress übergeben“, „Rechnung gedruckt“); Fehlermeldungen bleiben rot.

## 2.3.4-beta.47

- **Einheitlicher Seitenkopf:** Alle Seiten der Kasse haben oben dieselben Knöpfe mit denselben Symbolen wie das Modul Signatur: Start, Vorgänge, IGeL, Einstellungen (die aktuelle Seite ist hervorgehoben).
- **Neue Seite „IGeL“** (neben den Einstellungen): Die Leistungs- und IGeL-Liste (GOÄ, Preise, „Unterschrift erforderlich“) ist aus den Einstellungen dorthin umgezogen. Der Zahnrad-Link in der Kassenansicht führt dorthin.
- **Einstellungen ohne Reiter:** Die drei Reiter entfallen. Es bleibt die Einrichtung; der „Einrichtung – Überblick“ lässt sich zuklappen (zeigt „n offen“ oder „fertig“). Der Rechnungseingang steht darunter.
- **Aktualisieren** der Rechnungsliste: kleiner Knopf (↻) oben an der Liste der Startseite.
- **Kürzere Zahlungsknöpfe:** „Karte“, „Bar“ und „Überweisung“, mit Betrag davor (z. B. „15,00 € · Karte“). Nicht auf dem Server geprüft.

## 2.3.4-beta.46

- **Fehler behoben (beta.45):** Auf Servern mit bestehender Datenbank zeigte die Kasse nur „Der Vorgang konnte nicht verarbeitet werden“, weil die neue Spalte „Unterschrift erforderlich“ nicht angelegt wurde (Datenbankversion nicht erhöht). Die Datenbank wird jetzt beim Start auf Version 22 gebracht; ein Test deckt die Migration von Version 21 ab. Bitte beta.45 überspringen.

## 2.3.4-beta.45

- **Haken „Unterschrift erforderlich“ je Leistung** (Einstellungen → Leistungskatalog, in der Liste als Spalte „Unterschrift“). Der Knopf „Zur Unterschrift“ erscheint in der Kasse nur noch, wenn mindestens eine gewählte Leistung diesen Haken hat.
- Einrichtungsleitfaden: erster Punkt „Benötigte Hardware“ (Bondrucker Epson TM-m30III empfohlen). Nicht auf dem Server geprüft.

## 2.3.4-beta.44

- **Aufruf aus T2med öffnet die normale Kasse mit Seitenleiste:** Statt einer eigenen Vollbildseite ohne Menü öffnet sich die Startseite der Kasse (Seitenleiste, Rechnungsliste links) und rechts gleich die Kassenansicht mit dem Patienten aus T2med. Die Rechnungsliste schaltet dabei nicht von selbst auf eine andere Rechnung um. Die direkte Adresse `/kasse/kassieren` zeigt die Kassenansicht ebenfalls im Rahmen der Suite. Nicht auf dem Server geprüft.

## 2.3.4-beta.43

- „Zur Unterschrift“ übergibt auch Vor- und Nachname und das Geschlecht des Patienten (für `{{anrede}}` und `{{briefanrede}}` in Signatur). Nicht auf dem Server geprüft.

## 2.3.4-beta.42

- **„Zur Unterschrift“ übergibt auch Telefon, E-Mail, Geburtsdatum und Anschrift des Patienten** (frisch aus T2med) an Signatur, für die Platzhalter in den Dokumenten. Ist T2med nicht erreichbar, öffnet Signatur trotzdem, die Felder bleiben leer. Nicht auf dem Server geprüft.

## 2.3.4-beta.41

- **Knopf „Zur Unterschrift (Signatur)“ vor dem Kassieren:** Ist das Modul Signatur installiert und für den Benutzer sichtbar, übergibt der Knopf Patient und die gewählten Positionen (mit GOÄ-Ziffer und Preis, einschließlich „Sonstiger Betrag“) an Signatur, in einem neuen Tab. Dort Dokument wählen und den Vorgang anlegen, danach hier wie gewohnt kassieren. Nicht auf der VM geprüft.

## 2.3.4-beta.40

- **Vorgänge: Stornieren direkt in der Liste.** Bei bezahlten und offenen Rechnungen steht rechts der Knopf „Stornieren“ (mit Rückfrage und optionalem Grund; es entsteht wie bisher eine Stornorechnung mit neuer Nummer). Sichtbar und erlaubt nur mit dem Recht „Rechnungen stornieren“, das jetzt auch allein zum Öffnen der Vorgänge genügt.
- **Vorgänge: Sortieren per Klick auf die Spaltenüberschrift** (Datum, Art, Nummer, Patient, Zahlung, Status, Betrag, In T2med); noch einmal klicken kehrt die Reihenfolge um. Nicht auf der VM geprüft.

## 2.3.4-beta.39

- Verweise auf die neue Seite „Arbeitsplätze“ (Paket für den Arbeitsplatz) statt auf „Starter“. Die Migration von „sumup“ ist entfernt. Nicht auf der VM geprüft.

## 2.3.4-beta.38

- **Startkontext heißt `kienzle-kasse`** statt `kienzle-sumup`. In T2med unter „Drittanbieter-Zugriffe verwalten“ die Adresse auf `kienzle-kasse://?kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}` ändern, danach auf den Arbeitsplätzen das Paket von Verwaltung → Starter neu ausführen.
- **Kein eigenes Starter-Paket mehr in den Einstellungen:** Unter „Arbeitsplätze“ steht ein Punkt „Starter“ mit Knöpfen zur zentralen Seite der Suite. Der Überblick führt dorthin. Nicht auf der VM geprüft.

## 2.3.4-beta.37

- **Ablage der T2med-Rechnung beim Drucken auf „vKasse“:** Bei „jede gedruckte“ blieb die Ablage im Netzwerkordner leer, obwohl die Rechnung ankam. Ursache war der Drucker selbst (Basis beta.60). Zusätzlich: Schlägt die Ablage beim Drucken fehl, steht im Protokoll des Druckers jetzt eine Warnung statt „übernommen“, und **das Bezahlen der Rechnung holt die Ablage nach**. Bereits Abgelegtes wird nie doppelt abgelegt. Mit Prüfablage getestet, nicht auf der VM.

## 2.3.4-beta.36

- **Drucker „vBriefversand“ einklappbar:** Die Karte hing bisher unter jedem Reiter der Einstellungen (z. B. unten bei „Leistungen“). Sie steht jetzt unter Einrichtung → „Praxis & Rechnungen“ nach Letterxpress, als Ausklappzeile mit Schild: **erledigt** (zugeklappt), sobald der Drucker in der Suite bereit ist, sonst **fehlt** (aufgeklappt). Ob der Drucker am Windows-PC eingerichtet ist, kann der Server nicht erkennen. Der Punkt im Einrichtungs-Überblick führt direkt dorthin. Im Browser (Vorschau mit erfundenen Daten) geprüft, nicht auf der VM.

## 2.3.4-beta.35

- **GOÄ-Verzeichnis eingebaut:** Das Feld „GOÄ-Ziffer“ beim Anlegen einer Leistung (Einstellungen → Leistungen und Kassenansicht → Leistungen verwalten) kennt jetzt alle 2.775 Ziffern des amtlichen Gebührenverzeichnisses der GOÄ. Eine Ziffer (z. B. `250`, `250a`, `K1`) zeigt Leistungstext, Punktzahl, Einfachsatz und Gebührenrahmen. Ein Stichwort (z. B. „Blutentnahme“, „Ultraschall Organ“) zeigt bis zu acht Treffer zum Anklicken. „Übernehmen“ trägt Einfachsatz, Gebührenrahmen (ärztlich, technisch für Abschnitt A/E/O, Labor für M und Nr. 437) und den Schwellenfaktor (2,3 / 1,8 / 1,15; Zuschläge 1,0) ein, eine leere Bezeichnung wird mit dem Leistungstext gefüllt, und der Preis wird berechnet. Ein Stichwort ohne Ziffer wird nicht als GOÄ-Ziffer gespeichert.
- **Gebühr genau nach § 5 GOÄ:** Passt der Einfachsatz zur Ziffer im Verzeichnis, rechnen Rechner und Prüfung beim Speichern mit Punktzahl × 5,82873 Cent × Faktor und runden erst am Ende (Nr. 3 × 2,3 = 20,11 € statt 20,10 € über den gerundeten Einfachsatz). Bei eigenen Einfachsätzen (Analogziffern) bleibt es bei Einfachsatz × Faktor. Gespeicherte Leistungen ändern sich nicht.
- Daten: `public/assets/goae-verzeichnis.json`, erzeugt von `scripts/goae-verzeichnis.py` aus dem amtlichen Text (Spiegel von gesetze-im-internet.de im Repository `bundestag/gesetze`, Stand der GOÄ: zuletzt geändert 21.10.2019). Gegenprobe mit der DM-Spalte der Quelle. Korrigiert: Lithium (Quelle 4114, richtig 4214). Nicht enthalten sind Nr. 441 und 5298, weil sie als Prozentsatz berechnet werden, sowie Analogziffern und Abrechnungsempfehlungen. Neuer Test `tests/goae-verzeichnis.php`.
- Im lokalen Browser mit erfundenen Daten geprüft (Suche, Übernehmen, Speichern), nicht auf der VM.

## 2.3.4-beta.34

- **Zahlungsknöpfe passen wieder:** In der eingebetteten Kassenansicht der Startseite (Freie Eingabe und Rechnung aus dem Eingang) ragte die Schrift der Knöpfe Karte/Bar/Überweisung über den Rand, weil vier Spalten in die schmale rechte Spalte gepresst wurden. Dort stehen die Zahlungsarten jetzt in zwei festen Spalten (Karte | Bar, darunter Überweisung | Per Post), die Schrift darf umbrechen. In kleinen Fenstern stehen Leistungen und Zahlung untereinander. Im Browser (Chromium, Vorschau mit erfundenen Daten) geprüft, nicht auf der VM. Test in `tests/suite.php`.

## 2.3.4-beta.33

- **Zentraler Starter:** Die Kasse meldet ihren Startkontext `kienzle-sumup` bei der Basis an (Verwaltung → Starter). Dort gibt es ein Paket für alle Module; der bisherige Weg über `/api.php` und das Kassen-Paket bleibt unverändert. Der zentrale Aufruf (`/starter/sumup`) wird von der Basis geprüft, die Kasse nimmt ihn nur mit dieser Prüfung an. Neuer Test in `tests/suite.php`. Nicht mit T2med und nicht im Browser geprüft.

## 2.3.4-beta.32

- **Zahlungsversuch verwerfen (IGeL):** Nach „Zahlung nicht erfolgt“ oder „Zahlung abgebrochen“ gibt es zusätzlich zu „Erneut versuchen“ den Knopf **Verwerfen**, solange noch keine Rechnungsnummer vergeben wurde. Er setzt Auswahl und Betrag zurück; die erfolglosen Versuche verschwinden aus der Ansicht, bleiben aber mit Status „discarded“ in der Datenbank. Nicht möglich bei bezahlten oder überwiesenen Zahlungen (Nummer vergeben) und bei T2med-Rechnungen. Neuer Test `tests/discard.php`. Nicht im Browser geprüft.

## 2.3.4-beta.31

- **Zahlart springt nicht mehr zurück:** Die Rechnungsliste in der Kassenansicht wird nur noch neu gezeichnet, wenn sich die Rechnungen geändert haben (vorher alle 10 Sekunden). Eine gewählte Zahlart (z. B. „Per Post“) und der Fokus bleiben stehen. Gilt für Start aus T2med (FHIR) wie für die Ansicht mit Seitenleiste.
- **Zahlungsknöpfe an festem Platz:** Karte, Bar, Überweisung und Per Post stehen in einem festen Raster aus vier Spalten; beim Wechsel zwischen IGeL- und T2med-Rechnung ändern sich Lage und Breite nicht mehr.
- Einstellungen: „Wird geladen …“ statt leerer Seite, Breite wie die Seiten der Basis (940 px; Startseite und Vorgänge bleiben breit).
- Nicht im Browser geprüft.

## 2.3.4-beta.30

- Kassenansicht: Eine von Hand gewählte Zahlart (Bar, Überweisung, Per Post) **springt nicht mehr nach einigen Sekunden auf „Karte“ zurück**. Ursache war die automatische Aktualisierung alle 10 Sekunden, die die Auswahl neu aufbaute. „Karte“ ist nur noch die Vorauswahl; die Wahl wird je Rechnung gemerkt, solange die Seite offen ist. Nicht im Browser geprüft.

## 2.3.4-beta.29

- **Nicht erkannte T2med-Rechnungen von Hand nachbearbeiten** (Kasse → Einstellungen → Rechnungseingang → „Abgelehnte Drucke“ → „Von Hand nachbearbeiten“): Die Rechnung wird in der Seite gesucht, und zu Rechnungsnummer, Datum, Gesamtbetrag (mit Zahlbetrag) sowie Patient und Geburtsdatum erscheint je ein **Bildausschnitt** der Rechnung neben einem Eingabefeld mit Vorschlag (gelesen, unsicher oder nicht gefunden; bei mehreren Werten zum Anklicken). Bei Bild-PDFs per Texterkennung, sonst aus der Textebene. Darunter lässt sich die ganze Rechnung ansehen. „Übernehmen und zuordnen“ prüft die Eingaben (Datum, Betrag im erlaubten Bereich, Nummer, Name), legt die Rechnung in den Rechnungseingang und löscht die PDF; „Verwerfen“ löscht sie ebenfalls.
- Dafür bleibt die abgelehnte PDF (mit Patientendaten) **höchstens 7 Tage** in einem privaten Ordner des Moduls (`rejected/`, Rechte 0700/0600) und wird danach, beim Leeren der Liste und nach der Übernahme gelöscht. Die Liste selbst zeigt weiter nur maskierte Zeilen.
- Recht „Rechnungseingang“ (Mitarbeiter) umfasst die Nachbearbeitung; Aktionen stehen im Änderungsprotokoll.
- Gilt für den Rechnungseingang (Drucker vKasse). Rechnungen, die der Drucker vBriefversand ablehnt, werden nicht gemerkt (kein Postversand ohne geprüfte Rechnung). Nicht im Browser und nicht mit echten T2med-Rechnungen geprüft, nur mit erfundenen Beispiel-PDFs (Text und Bild).

## 2.3.4-beta.28

- Drucker umbenannt: „SumUp-Rechnung“ → vKasse, „Letterxpress“ → vBriefversand; Texte, Anleitungen und PPD-Dateien angepasst. Drucker an den Arbeitsplätzen neu einrichten und in T2med neu wählen.
- Fußzeile „Kasse v… auf Grundlage von …“ entfernt.
- Die Schalter „T2med-Rechnung“ (mit Herz) und „IGeL-Leistungen“ (mit Igel) tragen Symbole.
- Leistungen lassen sich einer Gruppe zuordnen (z. B. Blutwerte, Sonographie, Bescheinigungen, Beratung, Untersuchungen); die Auswahlliste zeigt sie mit Überschriften, die Suche blendet leere Gruppen aus. Neues Feld „Gruppe“ beim Anlegen und Bearbeiten (Datenbankversion 21, bestehende Leistungen bleiben ohne Gruppe).
- Nicht auf der echten VM geprüft.

## 2.3.4-beta.27

- Behoben: Die Einstellungen der Kasse zeigten nur „CLIENT_STEPS is not defined“. Die Anleitung für die Arbeitsplatz-Pakete (Windows, Mac, Linux) fehlte im Skript und ist wieder da; ein Test prüft das jetzt.

## 2.3.4-beta.26

- Tooltips der Kasse (Einstellungen und eingebettete Kassenansicht) bleiben im sichtbaren Bereich; Themenblöcke schneiden sie nicht mehr am Rand ab.

## 2.3.4-beta.25

- Kassenansicht in der Startseite: kein waagerechter Scrollbalken mehr unter dem rechten Anzeigebereich (der eingebettete Rahmen schneidet Überstand ab). Ursache nicht am Bildschirm nachgestellt; nicht auf der echten VM geprüft.

## 2.3.4-beta.24

- Seitenleiste der Suite in der Kasse: Stile der Kasse (Logo-Schrift, Abstand unter dem Namen) machten sie höher als in den anderen Modulen. Dadurch gab es einen Scrollbalken und beim Seitenwechsel einen Sprung. Beides ist behoben, die Leiste sieht wie im Terminzettel aus. Nicht auf der echten VM geprüft.

## 2.3.4-beta.23

- Einstellungen → Arbeitsplätze verweist auf den neuen Schritt „Virtuelle Drucker“ unter „Arbeitsplatz einrichten“ der Basis.
- Einrichtungs-Überblick der Suite enthält jetzt auch die optionalen Punkte „Rechnung per Post über Letterxpress“ und „Rechnungen im Netzwerkspeicher ablegen“ (in den Einstellungen kommen sie von dort).

## 2.3.4-beta.22

- Die virtuellen Drucker „SumUp-Rechnung“ und „Letterxpress“ werden nur noch per IPP freigegeben (`share = ["ipp"]`); Samba schaltet der Admin bei Bedarf unter Verwaltung → Drucker ein.
- Einstellungen → Arbeitsplätze: Neben der Hilfe für „SumUp-Rechnung“ gibt es jetzt eine Karte „Drucker „Letterxpress““ (IPP-Adresse, Windows-Skript, Mac-Datei `Letterxpress-PDF.ppd`, Hinweis zum Sammelversand) und einen Punkt in der Einrichtungsliste. Der Starter selbst richtet keine Drucker ein; er öffnet nur die Kasse aus T2med.

## 2.3.4-beta.21

- **Neuer virtueller Drucker „Letterxpress“** (wird wie „SumUp-Rechnung“ von der Basis angelegt und freigegeben, Papier A4, PDF/PostScript, eigene Durchreich-PPD `Letterxpress-PDF.ppd` für den Mac). Jede aus T2med darauf gedruckte Rechnung wird wie im Rechnungseingang gelesen (gleiche Rechnungen, gleiche Erkennung, Rechnungseingang muss dafür nicht eingeschaltet sein) und **sofort per Post an Letterxpress** gesendet. Voraussetzung: Letterxpress ist eingeschaltet (Einstellungen → Letterxpress, Zugang unter Verwaltung → Verbindungen).
- **Lesbarer Text:** Letterxpress nimmt nur PDFs mit Textebene an. Hat das PDF keine (z. B. reines Bild von einem Windows-Treiber), ergänzt die Texterkennung (tesseract, 300 dpi, bis 10 Seiten) den Text vor dem Versand; die vorhandenen Pakete reichen, es wird nichts nachinstalliert.
- **Sammelversand:** Der Drucker ist dafür gedacht, viele T2med-Rechnungen auf einmal zu versenden: in T2med vorübergehend den Rechnungsdrucker auf „Letterxpress“ umstellen, drucken, danach zurückstellen.
- **Ablage für die Steuerberatung:** Neue Einstellung „Über den Drucker „Letterxpress“ verschickte Rechnungen ablegen“ (Einstellungen → Ablage im Netzwerkordner, ab dort wie bei den Zahlungen: gleiches Ziel und gleicher Unterordner). Dann landet jede per Post verschickte Rechnung zusätzlich als PDF im Netzwerkordner, Dateiname endet auf `_Post`. Gilt auch für „Per Post senden“ an der Kasse. Ein Fehler der Ablage stoppt den Versand nicht, er steht im Protokoll. Standardmäßig aus.
- Ein zweiter Druck derselben Rechnung verschickt keinen zweiten Brief, wenn der erste live gesendet wurde (Testbriefe sperren nicht). Schlägt der Versand fehl, liegt die Rechnung trotzdem im Eingang (mit Fehlertext), der Drucker meldet es im Protokoll.
- **Vorgänge:** Per Post versandte Rechnungen stehen in der Liste mit Zahlungsart **Überweisung**, Status „per Letterxpress verschickt“ (im Testmodus mit „(Test)“, bei unklarem Ausgang „Postversand unklar“) und im Excel-Export; neuer Status-Filter „Per Post“. Das gilt auch für Rechnungen, die über „Per Post senden“ an der Kasse verschickt werden. Diese Rechnungen werden nicht mehr nach 14 Tagen aus dem Eingang gelöscht (das PDF schon).
- Einrichtungs-Überblick: Punkt „Drucker Letterxpress bereit/fehlt“ bei eingeschaltetem Letterxpress.
- Nicht auf der echten VM und nicht mit echtem Letterxpress geprüft (nur Nachbildung der API und Texterkennung mit erfundenen Beispielrechnungen).

## 2.3.4-beta.20

- **Die neue Vorgänge-Liste ersetzt „Export für die Steuerberatung“ und „T2med-Rechnungen als bezahlt abhaken“** in den Einstellungen; beide Bereiche und die Download-Adresse `tax-export.php` entfallen. Die Excel-Liste enthält zusätzlich die Spalten „davon Netto“ und „davon MwSt.“ für IGeL-Rechnungen. Die nachträgliche Betragskorrektur an T2med-Zahlungen entfällt (dafür gibt es das Storno).
- **Neue Benutzerrechte** (Verwaltung → Benutzer): „Monats- und Jahresansicht der Vorgänge“ (`periods`); die Ansichten Tag und Woche gehören zum Recht „Kassieren“. „Excel-Export der Vorgänge“ (`export`) und „T2med-Rechnungen in den Vorgängen abhaken“ (`paid`) gelten jetzt für die neue Liste. Wer nur diese Rechte hat, bekommt keinen Zugang zu den Einstellungen mehr (nur Rechnungseingang, Post und Leistungen öffnen sie).
- **Neues Benutzerrecht „Rechnungen stornieren“** (`storno`): Ohne dieses Recht fehlt die Stornieren-Funktion in der Detailansicht, und die Anfrage wird abgelehnt.
- Neue Schaltflächen in der Liste: **Alle Zahlungen · 💳 SumUp (Karte) · 💶 Bar · 🏦 Überweisung**; sie wirken auch auf die Excel-Liste.

## 2.3.4-beta.19

- **Neue Seite „Vorgänge“** (Startseite → „📋 Vorgänge & Export“): alle T2med-Rechnungen und IGeL-Zahlungen eines **Tages, einer Woche, eines Monats oder eines Jahres** (mit Blättern ◀ ▶ und Datumswahl) als übersichtliche Liste mit Art (T2med/IGeL), Nummer, Patient, Zahlungsart, Status (bezahlt, offen, zurückgestellt, storniert) und Betrag, dazu Filter nach Art und Status, Namenssuche und Summe. **Excel-Export** der angezeigten Liste (Recht „Excel-Listen“).
- **Abhaken bei T2med-Rechnungen**: Spalte „In T2med“ zeigt, ob die bezahlte Rechnung in T2med als abgerechnet markiert wurde; mehrere markieren und abhaken oder Haken entfernen (Recht „Bezahlt-Liste abhaken“).
- Diese Liste **ersetzt die alte Rechnungseingangsliste** in den Einstellungen; dort bleiben nur der Hinweis und die abgelehnten Drucke. Rechnungen aus dem Eingang löschen geht jetzt über „Löschen“ an der Rechnung in der Startseite (Recht „Rechnungseingang“). Das Versenden per Post bleibt an der einzelnen Rechnung; der Sammelversand entfällt.
- **Offene Rechnungen lassen sich stornieren** (z. B. IGeL mit Überweisung, die noch nicht bezahlt ist): Die Rechnung bekommt dafür ihre Nummer und eine Stornorechnung mit neuer Nummer.
- In den Listen der Startseite lässt sich zusätzlich nach **Art T2med / IGeL** filtern.

## 2.3.4-beta.18

- **Verarbeitete Rechnungen der letzten 7 Tage** stehen links in der Liste: neue Reiter **Offen · Bezahlt · Zurückgestellt · Alle**. „Bezahlt“ zeigt Karte, Bar und bezahlte Überweisungen (mit Symbol je Zahlungsart, T2med-Rechnungen und IGeL), „Zurückgestellt“ zeigt zurückgestellte und per Überweisung offene Rechnungen. Der frühere Reiter „Überwiesen“ ist darin aufgegangen.
- **Storno bei allen Zahlungsarten** (Karte, Bar, Überweisung; IGeL und T2med-Rechnungen): Klick auf eine verarbeitete Rechnung → „Stornieren …“. Es entsteht eine **Stornorechnung mit eigener neuer Nummer** (PDF); die ursprüngliche Rechnung bleibt unverändert für die Buchhaltung erhalten, zählt aber nicht mehr in Tageswerten und Steuerliste. Eine stornierte T2med-Rechnung wird wieder offen. Die Rückzahlung selbst (Karte am Terminal/im SumUp-Konto, Bargeld, Überweisung) erfolgt nicht automatisch; die Abfrage vor dem Storno weist darauf hin.
- **Rechnungsnummern für IGeL-Leistungen frei gestaltbar** unter Einstellungen → „Rechnungsnummern“: Platzhalter `{JJJJ}`, `{JJ}`, `{MM}`, `{NNNN}` (Voreinstellung `IGEL-{JJJJ}-{NNNN}`); ebenso das Format der Stornonummer (`STORNO-{JJJJ}-{NNNN}`). Die Nummer wird beim Bezahlen vergeben, gilt für Karte, Bar und Überweisung (bisher: SumUp-Transaktions-ID bzw. BAR-/UEB-Nummern), zählt jährlich neu, wenn das Jahr im Format steht, und wird nie ein zweites Mal vergeben. Bereits bezahlte ältere Rechnungen behalten ihre Nummer.
- Intern: Datenbankversion 20 (Tabellen `doc_numbers`, `stornos`, Spalten `doc_number`, `storno_at`), neue API-Aktionen `processed` und `storno`, neue Seite `beleg.php` für die PDFs.

## 2.3.4-beta.17

- **Patient aus T2med wird gemerkt**: Hat T2med den Patienten kürzlich per FHIR an die Kasse übergeben und liegt eine passende T2med-Rechnung vor (Name + Geburtsdatum), läuft die Zahlung über diesen Vorgang. Karte, Bar und auch IGeL-Zahlungen werden dann wie beim Start aus T2med in der Akte dokumentiert.
- Kopfzeile der Rechnungsansicht zeigt den Patienten, bei Verbindung mit ❤ **T2med**; in der Rechnungsliste steht dieselbe Marke.
- Neuer Umschalter **T2med-Rechnung | IGeL-Leistungen**: für denselben Patienten lassen sich zusätzlich IGeL-Leistungen kassieren.
- Zahlungsknöpfe der T2med-Rechnung vereinheitlicht: dieselben Symbolfelder wie in der freien Eingabe (💳 Karte, 💶 Bar, 🏦 Überweisung, ✉ Per Post) und ein großer Knopf.

## 2.3.4-beta.16

- Startseite der Kasse neu gestaltet, ohne Scrollen: links die Rechnungen aus dem Eingang, rechts die Kassenansicht in zwei Spalten (Leistungen und Zahlung). Die Marke „Kasse“ in der Arbeitsfläche entfällt.
- Rechnungsliste: Filter **Offen / Zurückgestellt / Überwiesen / Alle** mit Zählern, Namenssuche, Marken je Rechnung („neu · vor 3 Min“ für Rechnungen der letzten 10 Minuten, „zurückgestellt“, „überwiesen“, „per Post“). Neueste Rechnung zuerst; beim Öffnen der Startseite ist die neueste offene Rechnung vorgewählt, **Karte ist vorbelegt** (ein Klick kassiert). Eine später aus T2med eintreffende Rechnung wird nur dann automatisch vorgewählt, wenn gerade nichts in Arbeit ist.
- **Zurückstellen** (neu): die Rechnung bleibt im Rechnungseingang, verschwindet aber aus der Liste „Offen“ und lässt sich unter „Zurückgestellt“ direkt anklicken und bezahlen. „Überwiesen“ lässt sich von Hand setzen und wird bei „Patient zahlt später (Überweisung)“ automatisch gesetzt (diese Taste druckt weiterhin, falls eingestellt).
- Freie Eingabe: Suche nach GOÄ-Ziffer oder Namensteilen in der Leistungsliste (mehrere Wörter, alle müssen vorkommen), Zahnrad oben rechts in der Liste führt zur Bearbeitung der Leistungen.
- Rechnungen aus dem Eingang sieht jeder mit dem Recht „Kassieren“ (bisher zusätzlich „Rechnungseingang“ nötig); die Einstellungen bleiben an ihre Rechte gebunden.
- Intern: neue Spalten `parked_at` und `transfer_at`, neue API-Aktion `inbox_tag`; eingebettete Ansicht mit `embed.css`.

## 2.3.4-beta.15

- In der Startseite eingebettete Kassenansicht: Marke „Kasse“ und Willkommenskarte werden dort nicht mehr doppelt gezeigt.

## 2.3.4-beta.14

- Anonymisierte Beispielrechnung im Aufbau der T2med-Liquidation (`tests/fixtures/t2med-beispielrechnung.pdf`, vollständig erfunden, mit Erzeugungsskript und Beschreibung) und ein Test, der sie mit dem Rechnungsleser prüft. Nur Tests und Dokumentation.

## 2.3.4-beta.13

- Einrichtung in den Einstellungen im Stil der Basis: Themenblöcke als Ausklappzeilen mit Statuspunkt und Etikett („n rot“, „n offen“, „fertig“). Rotes (erneut nötig, Fehler) steht oben, dann Offenes, dann Fertiges; Rotes und Offenes ist aufgeklappt.
- Startseite: am Zahnrad „Einstellungen“ steht eine rote Zahl mit den noch nicht erledigten Einrichtungspunkten (nur für Benutzer mit Einstellungsrechten).
- Intern: neue API-Aktion `setup_count`.

## 2.3.4-beta.12

- Neue Startseite der Kasse (im Rahmen der Suite, zwei Spalten): Links steht gleich die Eingabemaske für Leistungen, IGeL und GOÄ bereit – auch ohne T2med-Rechnung, mit frei eingebbarem Betrag, Name und Geburtsdatum (beides optional) und der vorhandenen Kartenzahlung, Bar und Überweisung. Rechts die offenen T2med-Rechnungen mit Direktwahl **Karte, Bar, Überweisung oder Per Post (Letterxpress)** sowie die Tageswerte.
- Die schlanke Ansicht für den Start aus T2med liegt jetzt unter „…/kassieren“ (weiterhin ohne Menü); der Starter ändert sich nicht.
- Intern: neue Aktionen `manual_open`, `inbox_visit`, `open_inbox`, `day_stats`; Anzeige der Kasse darf im Rahmen der Suite (gleiche Herkunft) eingebettet werden.

## 2.3.4-beta.11

- Die Einstellungen der Kasse stehen jetzt im Rahmen der Suite: Seitenleiste mit der Kasse als aktivem Eintrag, Kopf „Kasse – Einstellungen“, gleiche Schrift und Abstände wie die übrigen Seiten. Die Kassieren-Ansicht (aus T2med) bleibt schlank und ohne Menü.
- Erster Schritt der Umgestaltung (Startseite mit Offenem und Zahlen, Einstellungen als einklappbare Zeilen folgen).

## 2.3.4-beta.10

- Einrichtungs-Überblick: „Starter auf den Kassen-PCs installieren“ steht rot („Erneut nötig“), wenn sich das Serverzertifikat geändert hat (z. B. nach einer Änderung des Servernamens), statt nur als offen.

## 2.3.4-beta.9

- Hinweise in den Einstellungen verweisen auf „Verwaltung → Praxis“ (Praxisname, Anschrift, Konto, Steuer stehen dort gemeinsam; die Seite „Praxis und Daten“ heißt jetzt „Praxis“). Nur Text.

## 2.3.4-beta.8

- Testbetrieb gelb: Die Anzeige „TESTMODUS“/„T2MED TESTMODUS“ oben in der Kasse und den Einstellungen ist gelb; im Rechnungseingang steht bei Letterxpress im Testbetrieb ein gelbes Schild „TESTBETRIEB Post“. Nicht im Browser geprüft.

## 2.3.4-beta.7

- E-Mail-Beleg: Wird in der Basis ein Gmail-Konto verbunden, versendet die Kasse Belege über die Gmail-Schnittstelle statt per SMTP. Voraussetzung: Basis 0.21.4-beta.20. Nicht mit einem echten Gmail-Konto getestet.

## 2.3.4-beta.6

- Letterxpress-Zugang (Benutzername, API-Key, Test/Live) kommt jetzt zentral aus der Basis (Verwaltung → Verbindungen) und steht nicht mehr in den Einstellungen der Kasse. Bisher hier eingetragene Werte werden nicht mehr verwendet: bitte einmal in der Basis eintragen. Druck, Beidseitig, Versandart und Einschreiben bleiben in der Kasse. Voraussetzung: Basis 0.21.4-beta.18. Nicht gegen das echte Letterxpress getestet.

## 2.3.4-beta.5

- Rechnungseingang: In der Liste stand in der Spalte „Eingang“ „[object Observable]“ statt Datum und Uhrzeit, weil die Datumsfunktion in der Einstellungsseite fehlte; behoben. Auch das Datum im Protokoll der abgelehnten Drucke ist davon betroffen gewesen. Nicht im Browser getestet.

## 2.3.4-beta.4

- Einrichtung der Kasse im Aufbau der Basis: eine nummerierte Liste in der nötigen Reihenfolge (Suite, dann Kassen-PCs, dann T2med) mit Fortschrittsbalken und Schildern „In diesem Webfenster“, „Auf den Kassen-PCs“, „In T2med“ sowie „optional“.
- Rechnungsnummern: Das eingetragene Kürzel wird auch bei Text-PDFs zugeordnet (z. B. wird „1IG2026-309“ zu „IG2026-309“), nicht nur nach Texterkennung. Voraussetzung: das Kürzel ist unter Rechnungseingang eingetragen. Nicht mit echten T2med-Rechnungen getestet.

## 2.3.4-beta.3

- Kontodaten (Kontoinhaber, IBAN, BIC, Bank), Steuernummer und Kleinunternehmerregelung kommen jetzt zentral aus der Basis (Verwaltung → Praxis und Daten) und stehen nicht mehr in den Einstellungen der Kasse. Bisher hier eingetragene Werte werden nicht mehr verwendet: bitte einmal in der Basis eintragen. Voraussetzung: Basis 0.21.4-beta.2. Nicht auf dem Server getestet.

## 2.3.4-beta.2

- Hinweis zum T2med-Demo-Schlüssel (kein eigener API-Schlüssel eintragen, sonst 403) in Einstellungshilfe.

## 2.3.4-beta.1

- Neue Einstellung „Kürzel der Rechnungsnummern“ (T2med-Rechnungen übernehmen, ein Kürzel pro Zeile, mehrere Rechnungsgruppen möglich): Die Texterkennung liest das Kürzel oft verschieden („1IG“, „16G“, „162“); die Kasse ordnet es dem eingetragenen Kürzel zu (Verwechslungen I/1, G/6, O/0 …), sodass dieselbe Rechnung immer dieselbe Nummer erhält und beim erneuten Druck „Ersetzt“ wird. Nur mit erfundenen Nummern getestet, nicht mit echten T2med-Rechnungen.

## 2.3.3-beta.4

- Windows-Skript: Anschluss und Drucker werden bis zu viermal angelegt (Pause nach dem Spooler-Neustart, sonst Fehler 0x800703eb), am Ende zeigt es den angelegten Drucker. Nicht getestet (auf dem Windows-PC des Anwenders klappte der Befehl `Add-Printer` beim zweiten Versuch).

## 2.3.3-beta.3

- Nach einer nicht erfolgten oder abgebrochenen Zahlung heißt die Überweisung überall „Patient zahlt später (Überweisung)“. Bei internen Rechnungen (Leistungsauswahl) wechselt sie in die offene Überweisung mit Kontodaten und QR-Code (Bon druckbar); bei T2med-Rechnungen, deren Überweisungs-QR-Code schon auf der Rechnung steht, kehrt sie zur Rechnungsliste zurück (Rechnung wird gedruckt, wenn der Rechnungsdruck eingeschaltet ist). Dieselbe Beschriftung gilt in der Rechnungsliste.
- Nicht auf echter Hardware getestet.

## 2.3.3-beta.2

- Virtuelle Drucker bieten nur noch das Papierformat des Moduls an (neu in module.toml: `paper`, Vorgabe A4; Kasse A4, Terminzettel A6) statt A6/A5/A4/Letter. Nicht mit Windows getestet.

## 2.3.3-beta.1

- Rechnungseingang mit Texterkennung: Liest die Texterkennung dieselbe Rechnungsnummer an mehreren Stellen leicht verschieden (z. B. O statt 0, Abweichung um höchstens ein Zeichen), gilt die häufigste bzw. zuerst gelesene Nummer, statt die Rechnung mit „nicht eindeutig“ abzulehnen. Betrag, Zahlbetrag, Patient und Geburtsdatum werden weiterhin streng gegengeprüft; ohne Texterkennung (Textebene) bleibt die Prüfung unverändert streng.
- Hinweis: Die Meldung „[object Observable]“ vor dem Fehlertext ist der Dokumentname, den T2med beim Drucken mitschickt (kommt nicht aus der Kasse).
- Nicht mit echten T2med-Rechnungen getestet.

## 2.3.2-beta.3

- Windows-Skript: „Set-PrintConfiguration -PaperSize“ entfernt (der IPP-Class-Treiber lehnt es ab; die Papiergröße kommt vom Drucker). Nicht getestet.

## 2.3.2-beta.2

- Windows-Skript korrigiert: Der Druckspooler wird nach dem Aktivieren der Windows-Funktion neu gestartet und es wird auf den laufenden Dienst gewartet (vorher „Spoolerdienst ist nicht erreichbar“). Nicht getestet.

## 2.3.2-beta.1

- Windows-Anleitung robuster: Das PowerShell-Skript startet den Druckspooler neu und entfernt zuerst den alten Drucker (behebt „Das Handle ist ungültig“ in den Druckereigenschaften); neuer Hinweis zur Fehlerbehebung. Nicht getestet (vom Anwender am Windows-PC bestätigt: Neueinrichtung per IPP-Adresse mit IPP-Class-Treiber funktioniert).

## 2.3.1-beta.1

- Die Papierbreite des Bondruckers (58/80 mm) wird nicht mehr in den Kasse-Einstellungen gewählt, sondern zentral in der Basis (Verwaltung → Drucker → Wofür welcher Drucker?, ab Basis 0.21.0-beta.1). Die Felder „Modell“ und „Druckbreite in Punkten“ entfallen; bei einer älteren Basis gilt 58 mm.
- Nicht auf echtem Bondrucker getestet.

## 2.3.0-beta.3

- Neu: **Manuelle Kartenzahlung** auf der Startseite der Kasse (ohne Patientenakte): Betreff und Betrag eingeben, die Zahlung startet am Kartenterminal; der Betreff wird als Beschreibung an SumUp übergeben (keine Patientendaten eintragen). „Vorgang abschließen“ beendet sie, es wird nichts in T2med geschrieben. Beleg und Rechnung wie bei anderen Zahlungen.
- Auf der Startseite gibt es jetzt einen großen Knopf „Einstellungen der Kasse“.
- Nicht mit echtem SumUp-Terminal getestet (nur Testmodus).

## 2.3.0-beta.2

- Bei einer offenen Überweisung gibt es „Überweisungsdaten als PDF“ und „Überweisungsdaten drucken“: ein Bon mit Empfänger, IBAN, BIC, Betrag, Verwendungszweck und dem EPC-QR-Code zum Mitgeben (Bondrucker oder PDF). Der gedruckte QR-Code wurde mit einem OpenCV-Decoder gegengelesen; Druck auf echtem Bondrucker nicht getestet.

## 2.3.0-beta.1

- Neu: Zahlart **Überweisung**. In den Einstellungen (Abschnitt „Überweisung“) werden Kontoinhaber, IBAN (mit Prüfziffernkontrolle), optional BIC und Bank sowie eine Vorlage für den Verwendungszweck fest hinterlegt (`{nummer}`, `{betrag}`).
- Die Kasse zeigt für eine Überweisung die Kontodaten und einen **EPC-QR-Code („GiroCode“)** mit Betrag und Verwendungszweck; die Banking-App füllt die Überweisung damit selbst aus. Der QR-Code wird ohne externe Bibliothek im Modul erzeugt.
- Eine Überweisung bleibt „offen“, bis der Zahlungseingang bestätigt wird; erst dann entstehen Rechnungsnummer (`UEB-JJJJ-NNNN`), Beleg bzw. Quittung und die Dokumentation in der Akte. Offene Überweisungen lassen sich abbrechen.
- Nach fehlgeschlagener oder abgebrochener Zahlung (und bei offener Überweisung) kann direkt auf **Bar** oder **Überweisung** gewechselt werden – bei der Leistungsauswahl („IGeL“) wie bei T2med-Rechnungen; Positionen und Betrag werden übernommen. Überweisung mit QR-Code gibt es nur bei internen Rechnungen der Leistungsauswahl (dritte Zahlart); bei T2med-Rechnungen steht der QR-Code schon auf der Rechnung, dort bleibt es bei Karte und Bar („Später (Überweisung)“ wie bisher).
- Akteneintrag, Beleg und Steuerexport (neue Spalte „davon Überweisung“) kennzeichnen Überweisungen.
- Nicht auf echter Hardware, nicht mit einer echten Banking-App getestet; der QR-Code wurde mit zwei OpenCV-Decodern gegengelesen.

## 2.2.6-beta.1

- Ist in der Suite kein API-Schlüssel für T2med gespeichert, nimmt die Kasse wie das alte Tool den hinterlegten T2med-Demo-Schlüssel (Basis 0.20.8-beta.1 bietet „Schlüssel entfernen“). Nicht an einer echten T2med-Installation geprüft.

## 2.2.5-beta.1

- Meldung „Patientenkontext konnte nicht aus t2med geladen werden“ nennt jetzt den HTTP-Status, die wahrscheinliche Ursache (Secret/Token, Kontext abgelaufen, Adresse) und die Auskunft von T2med, soweit sie keine Patientendaten enthält. Nicht an einer echten T2med-Installation geprüft.

## 2.2.4-beta.1

- Begriffe zur T2med-Anbindung vereinheitlicht: „Erlaubte fhirBasisUrl aus T2med“ in Anleitung, Fehlermeldung und Dokumentation, wie auf der Verbindungsseite der Basis (Basis 0.20.4-beta.1).

## 2.2.3-beta.1

- Einstellungen → T2med-Anbindung: Die Kasse zeigt, ob die T2med-Verbindung der Suite eingerichtet ist, und verlinkt direkt auf Verwaltung → Verbindungen. Dort lässt sich auch ein selbstsigniertes T2med-Zertifikat übernehmen (benötigt Basis 0.19.3-beta.1). Nicht an einer echten T2med-Installation geprüft.

## 2.2.2-beta.1

- Hinweise bei den SumUp-Feldern (API-Key, Händlercode, Reader-ID) erklären, woher die Werte kommen und wie man die Reader-ID des Solo über die SumUp-Cloud-API erhält. Die genauen Menünamen bei SumUp sind nicht gegen das aktuelle Händlerkonto geprüft.

## 2.2.1

- Aufgeräumt: Hilfetexte zum Terminzettel entfernt (der Terminzettel ist ein eigenes Modul).

## 2.2.0

- Der Drucker für Praxisdrucker (A4) und Bondrucker wird nicht mehr in der Kasse gewählt, sondern in der Basis
  (Verwaltung → Drucker → „Wofür welcher Drucker?“). In der Kasse bleiben nur Modell, Papier und Schalter.
  **Nach dem Update dort einmal zuordnen**, sonst druckt die Kasse auf die Namen „TM-m10“ bzw. „Praxisdrucker“, falls es sie gibt.
- Die Kasse-Einstellungen stehen in der Seitenleiste der Basis („Einstellungen → Kasse“).
- Benötigt Basis ab 0.19.0.

## 2.1.0

- Praxisname, Anschrift und Kontakt kommen aus der Basis (Verwaltung → Server und Name) und sind aus den Kasse-Einstellungen
  entfallen. Die Kasse übernimmt sie bei jedem Aufruf durch einen angemeldeten Benutzer; bis dahin (z. B. direkt nach dem
  Update) fehlen sie auf Belegen, bis jemand die Kasse im Browser öffnet. Zuvor in der Kasse eingetragene Werte werden nicht übernommen.
- Benötigt Basis ab 0.17.0.

## 2.0.1

- Test der Barzahlung unabhängig von der Reihenfolge gleichzeitiger Zahlungen (schlug gelegentlich fehl).
- Rechnungseingang: Fehler der Textauswertung werden als solche gemeldet statt als „Bezeichnung fehlt“.
- Rechnungseingang mit PCRE2 10.46 (Ubuntu 26.04, PHP 8.5): Beschriftungen wie „Rechnungsdatum:“ werden einzeln gesucht;
  in einer gemeinsamen Alternation fand 10.46 die Werte hinter der zweiten Beschriftung nicht.
- Letterxpress: Entschlüsseln mit qpdf schreibt in eine Datei statt nach stdout (gleiches Verhalten bei allen qpdf-Versionen).

## 2.0.0

Erste Fassung als Modul der Kienzle-Suite 2.0, übernommen aus kienzle-sumup, Branch `rechnungseingang`,
Version 1.4.1-rechnung.57 (Commit `50daac0`). Funktionen der Kasse unverändert: Kartenzahlung am SumUp Solo,
Barzahlung, T2med-Rechnungseingang, GOÄ-Leistungen und Kombinationen, Belege per PDF, E-Mail und Bondrucker,
Rechnung per Post (Letterxpress), Excel-Export, Bezahlt-Liste.

Umgebaut für die Suite:
- **Anmeldung über die Suite** statt eigenem Admin-Passwort. Rechte: Kassieren, Bezahlt-Liste, Rechnungseingang, Post,
  Leistungen, Excel-Export (Verwaltung → Benutzer). Admins des Moduls sehen alle Einstellungen; heikle Änderungen
  verlangen eine Bestätigung mit Passwort und Code bzw. Passkey (höchstens 24 Stunden alt).
- **Adresse /kasse/**. Der bisherige Starter 1.4.1 auf den Arbeitsplätzen bleibt nutzbar: Er ruft weiter
  `https://<server>/api.php` auf; die Basis leitet den Start nach der Anmeldung an die Kasse weiter. Der Startcode gilt
  jetzt 5 statt 1,5 Minuten (Zeit für die Anmeldung).
- **T2med, E-Mail, Netzwerkspeicher** kommen aus den zentralen Verbindungen der Suite; die Ablage geht über den
  Netzwerkspeicher-Dienst der Basis (Zugangsdaten kennt das Modul nicht mehr, Wiederholung bei Fehlern übernimmt die Basis).
- **Drucker** richtet die Suite ein (Verwaltung → Drucker); Bon- und Praxisdrucker werden aus deren Liste gewählt.
  Der Drucker „SumUp-Rechnung“ ist ein virtueller Drucker des Moduls (IPP Everywhere), den die Basis anlegt.
- Entfallen, weil die Basis sie übernimmt: Firewall, Aktualisierung, Druckerverwaltung, Admin-Passwort und
  Mitarbeiter-Zugang, „Gerät merken“. Der Terminzettel wird ein eigenes Modul.
- Testpatient im Testmodus direkt in der Kasse (ohne T2med).

Nicht auf echtem Ubuntu 26.04 und nicht mit echter Hardware geprüft: Installation über Verwaltung → Module,
php-fpm-Instanz des Moduls, virtueller Drucker „SumUp-Rechnung“ mit T2med, Starter 1.4.1 gegen /api.php der Suite,
SumUp Solo, Letterxpress, Bondrucker.
