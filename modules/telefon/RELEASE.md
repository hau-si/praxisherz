# Release-Notizen Telefon

## 0.1.0-beta.223

- Akteneintrag, SMS und Verzeichnis nennen jetzt, woher die Daten kommen und auf welchem Weg sie in die Akte gehen: aus der T2med-Sicherung, per FHIR, per GDT, aus einer Datei oder von Hand.
- Braucht die Basis ab 0.22.0-beta.499. Nicht auf der VM geprüft.

## 0.1.0-beta.222

- **Tischtelefone einrichten nur mit Erlaubnis:** Zugangsdaten gibt die Anlage nur 30 Minuten lang heraus, für alle oder ein Telefon. Der Zeitraum öffnet sich von selbst bei neuer MAC-Adresse, neuem Passwort, beim Einschalten und mit „Einstellungen neu laden“.
- Eingerichtete Telefone laufen weiter, auch nach einem Neustart. Geänderte Tasten oder Töne holen sie einmal ohne Erlaubnis; hat ein Telefon eine neue Adresse im Netz, sagt die Telefonliste, was zu tun ist.
- Möchte ein nicht angemeldetes Telefon eingerichtet werden, steht das mit einem Knopf in der Telefonliste.
- Nicht mit echten Tischtelefonen oder auf der VM geprüft.

## 0.1.0-beta.221

- **Braucht die Basis ab 0.22.0-beta.497:** zuerst die Basis aktualisieren.
- Nach draußen gewählt wird nur eine reine Rufnummer; die Sperren für Ausland und Sonderrufnummern prüfen immer die ganze Nummer.
- Das Telefonbuch am Tischtelefon nimmt höchstens 30 Suchen je Minute an.
- Aufrufe vom PC (Suche, Anrufer, Akte) gelten nur für einen verbundenen PC. Kommt „Dieser Rechner ist gerade nicht mit Praxisherz verbunden“, prüfen Sie bitte dort den Praxisherz-Agent.
- Anhänge, die der Virenschutz nicht prüfen konnte, sind am Anliegen gekennzeichnet.
- Wählen mit einer Testanlage geprüft, nicht mit echten Telefonen, echter Leitung oder auf der VM.

## 0.1.0-beta.220

- **Hausbesuch in die Akte:** schreibt die Dokumentation eines Hausbesuchs nach T2med: nach einem Aufruf aus der Akte, ohne Aufruf nur mit Freigabe, oder über GDT. Dieselbe Dokumentation wird nie zweimal geschrieben; bei unklarem Ausgang fragt die Seite nach.
- **Automatischer Anruf vor dem Termin (ab Werk aus):** wählt und spricht für den Kalender. Eine Leitung bleibt frei, und niemand wird angerufen, während jemand wartet. Nummer und Geburtsdatum stehen in keinem Protokoll.
- **Terminart am Anliegen** wählbar, wenn der Kalender mehrere hat.
- **Protokoll der Anmeldungen** an der Anlage: nur noch im Arbeitsspeicher, 2 Tage und höchstens 5 MB (bisher 7 Tage auf der Platte). Warum ein Telefon abgelehnt wurde, sehen Sie weiter unter Einstellungen → Telefone; nach einem Neustart des Servers beginnt die Anzeige neu. Warnungen und Fehler bleiben 7 Tage gespeichert.
- Nach dem Update einmal `install.sh`, zusammen mit dem Kalender ab 0.1.0-beta.10. Nur mit einer Testanlage (Asterisk 20) geprüft, nicht mit echten Telefonen, echter Leitung, T2med oder auf der VM.

## 0.1.0-beta.219

- Der Stand der Anlage, laufende Anrufe, „Anna hat es offen“ und das Lebenszeichen des Telefonfensters liegen im Arbeitsspeicher statt auf der Platte. Bisher wurden sie bei offener Seite alle paar Sekunden neu geschrieben.
- Geladene Pakete der Sprachausgabe und Texterkennung liegen nicht mehr doppelt auf der Platte und nicht mehr in der Datensicherung.
- Nicht auf der VM geprüft.

## 0.1.0-beta.218

- **Akuttermin im Telefonmenü buchen (ab Werk aus, eingeschaltet wird im Kalender):** Wer „Termin“ wählt und akut krank ist, hört den Hinweis auf die 112 und dann bis zu drei freie Zeiten. Er wählt mit einer Taste und sagt seinen Namen. „Gebucht“ hört er erst,
  wenn der Termin im Kalender steht; an eine Handynummer geht eine SMS. Alle anderen Terminwünsche bleiben Anliegen.
- Das Anliegen „Termin · Akut“ zeigt die gebuchte Zeit. „Zuordnen und erledigt“ trägt den Namen im Kalender ein; von selbst schließt es sich nie. Texte ändern und anhören: Sprachablauf → „Akuttermin buchen“.
- Fällt der Kalender aus, fehlt eine Ansage oder ist die Nummer unterdrückt, läuft der Anruf wie bisher. Das Gespräch mit der KI bucht nicht.
- **Ausfall melden (ab Werk aus):** Kommen keine Anrufe mehr an, geht auf Wunsch zusätzlich eine E-Mail oder SMS hinaus, zu den Sprechzeiten oder immer, bei langem Ausfall alle vier Stunden noch einmal. Mit Probe-Knopf. Ohne Internet kommt auch diese Nachricht nicht an.
- **Fenster „Anruf“ ab Warteschlange:** Je PC einschaltbar (Einrichtung → Arbeitsplätze → PCs). „Annehmen“ kommt dazu, sobald es an diesem Platz klingelt.
- **E-Mail-Anliegen:** „Mehr“ → „Nach Dokumente geben“ übergibt die ganze E-Mail mit Patient und Notizen. Hier liegt das Anliegen noch 7 Tage im Papierkorb.
- **Schmale Patientenleiste** am Anliegen, bei SMS und im Fenster „Anruf“: Lupe = anderer Patient, Stift = Patientendaten im Verzeichnis.
- **Nichts doppelt in T2med:** Bricht „In die Akte schreiben“ ab, fragt das Anliegen „Steht der Eintrag in T2med?“.
- Braucht die Basis ab 0.22.0-beta.493. Mit echtem Asterisk 20 und nachgestelltem Anrufer geprüft; nicht mit echtem Telefon, Headset, SMS- und E-Mail-Versand, T2med oder auf der VM.

## 0.1.0-beta.217

- „Patient wählt selbst“ am Anliegen: Das Team schickt dem Patienten einen Link, er wählt seine Zeit. Solange der Link gilt, steht das Anliegen unter „Später“; danach erledigt es sich oder steht wieder unter „Neu“.
- Nach einer Absage durch den Patienten steht am Anliegen „abgesagt vom Patienten“.
- Nicht mit echtem SMS-Versand und nicht auf der VM geprüft.

## 0.1.0-beta.216

- Vorbereitet für Terminlinks: Am Anliegen kann das Team den Patienten bald selbst eine Zeit wählen lassen. Zu sehen ist das erst mit einem Kalender, der es anbietet.
- Sagt der Patient einen Termin ab, der zu einem Anliegen gehört, kann das auch still im Verlauf stehen, wenn der Kalender schon alles erledigt hat.

## 0.1.0-beta.215

- **Neuer Patientenkopf** (wie in allen Modulen): eine Zeile mit Name, Geburtsdatum und Notiz, darunter gleich große Kacheln mit Symbol. Weiß = etwas tun, Farbe = Stand einer Abfrage.
  Eine offene Abfrage antippen öffnet ihre Frage in einem Band darunter; nach der Antwort kommt die nächste. Er steht überall an derselben Stelle, direkt unter dem Seitenkopf. Braucht die Basis ab 0.22.0-beta.490.
- „Patient stimmt“ ist jetzt ein Knopf im Kopf.
- Behoben: Öffneten zwei Anfragen den Kurzverlauf zum allerersten Mal im selben Augenblick, konnte eine mit einem Fehler enden.

## 0.1.0-beta.214

- Am Anliegen zeigt „Termin geben“ den neuen Wortlaut der SMS (Kalender 0.1.0-beta.3) genau so, wie er verschickt wird.

## 0.1.0-beta.213

- **Termin mit einem Klick am Anliegen:** Steht der Patient fest, zeigt der Kasten „Termin geben“ die nächsten drei freien Zeiten aus dem Kalender. Ein Klick vergibt den Termin, schickt die SMS und erledigt das Anliegen.
  Der Text der SMS steht vorher da, „Rückgängig“ nimmt alles zusammen zurück. Von selbst wird nie ein Termin vergeben.
- Geht keine SMS (Festnetz, andere Nummer hinterlegt, keine SMS gewünscht), bleibt das Anliegen offen: „Der Patient weiß es noch nicht“ mit „Weiß Bescheid – erledigt“.
- „Andere Zeit“ öffnet den Kalender mit Patient, Nummer, Anlass und Wunsch nach Rezept oder AU. Verlegte und abgesagte Termine stehen danach auch am Anliegen.
- Braucht das Modul Kalender ab 0.1.0-beta.2, eingetragene Terminzeiten und das Recht „Kalender“; sonst bleibt alles wie bisher. Nicht mit echter SMS oder auf der VM geprüft.

## 0.1.0-beta.212

- **Handynummern aus einem Anliegen werden nie mehr von selbst eingetragen oder ersetzt.** Am Anliegen steht „Andere Nummer als hinterlegt“ mit dem Rat nachzufragen und dem Knopf „Ersetzen“.
- **Neutrale Nachrichten:** An Nummern und Adressen, die nicht beim Patienten hinterlegt sind, geht als fertige Nachricht nur „Bitte rufen Sie uns an“. „Nummer stimmt – eintragen und senden“ macht beides mit einem Klick.
  Eigene Texte bleiben möglich, mit Rückfrage.
- Namen stehen in Nachrichten nur, wenn das unter Praxis → Texte und Signatur eingeschaltet ist.
- Einfacher Telefonablauf: Ob nach dem Geburtsdatum gefragt wird, folgt meistens dem Verzeichnis und manchmal dem Zufall; je Nummer bleibt es ein Quartal lang gleich. Fehlt das Datum, trägt das Anliegen „Geburtsdatum fehlt“.
- Nicht mit echtem Anruf, echter SMS oder auf der VM geprüft.

## 0.1.0-beta.211

- **SMS als Anliegen:** Antwortet ein Patient auf eine SMS der Praxis, erscheint das unter „Neu“, mit Verweis auf das frühere Anliegen. Geantwortet wird mit dem Knopf „SMS schreiben“. Nötig ist ein eigenes Gerät mit SIM-Karte
  (Einrichtung → Verbindungen → SMS, „Als Anliegen ins Telefon übernehmen“) und Basis 0.22.0-beta.484. Nicht mit einem echten Gerät geprüft.

## 0.1.0-beta.210

- **„Auf die Liste“ für den nächsten Kontakt:** Der Knopf neben „Erledigt“ legt ein Anliegen auf die Liste des Patienten. Es wartet unter „Später“ und ist erledigt, sobald der Punkt abgehakt ist.
  Offene Fragen beim Arzt, ungelesene Antworten, Dringendes und Unzustellbares holen es vorher nach vorn.
- **Kurzfragebogen schicken:** Am Anliegen geht einer der eingeschalteten Kurzfragebögen per SMS hinaus, mit „Rückgängig“. Die Antworten stehen verschlüsselt gespeichert am Anliegen, Warnzeichen oben in Rot.
- „Patient stimmt“ bestätigt einen vermuteten Patienten mit einem Klick. Nicht mit echter SMS und nicht auf der VM geprüft.

## 0.1.0-beta.209

- **Heimnummern:** Steht beim Patienten die Nummer oder Adresse eines Pflegeheims oder einer Auskunftsperson, sagt Praxisherz das vorher und fragt beim Heim nach; von selbst geht dorthin nichts mehr. Das gilt für SMS und E-Mail am Anliegen und für „Rezept ist fertig“.

## 0.1.0-beta.208

- **Hausbesuch:** Knopf am Anliegen; Patient, Heim und Grund sind schon eingetragen.
- **Fehler behoben:** Rief das Pflegeheim vom Stationshandy an, hätte eine Nachricht an den Bewohner dort landen können, und die Nummer wurde als seine eigene gespeichert. Beides passiert nicht mehr.
- **Merkblatt geben:** an der Patientenkarte des Anliegens (Modul Dokumente).

## 0.1.0-beta.207

- **„SMS: Rezept ist fertig“ mit einem Klick:** schickt den sichtbaren Text, erledigt das Anliegen und zeigt das nächste, mit „Rückgängig“ für beides.
- **„Karte fehlt“ und „Termin mitteilen“** als Nachricht; das Anliegen wartet so lange unter „Später“.
- **„Ich rufe selbst an“** für die Ärztin, mit Erinnerung und Übernahme durch die Vertretung.
- **„Nicht erreicht“:** in einer Stunde, morgen oder SMS an den Patienten; die Versuche werden gezählt.
- **Die Liste aktualisiert sich selbst** und zeigt „Carla ruft an“ oder „Dr. Beispiel hat es offen“.
- **Rückfragen antippen:** häufige Fragen und kurze Antworten; die Antwort bestimmt den nächsten Knopf.
- **Ruft eine Angehörige an,** steht an jeder Nachricht, wem die Nummer gehört; mit einem Klick geht dann nichts hinaus.
- **Telefon ausgefallen:** Nach etwa zwei Minuten steht es rot auf der Startseite.
- **Fehler behoben:** Ein zweiter Klick auf „Papierkorb“ löschte das Anliegen endgültig. Nicht mit echter Anlage oder echtem Versand geprüft.

## 0.1.0-beta.206

- **Auskunftspersonen:** Ruft eine eingetragene Person an, steht „ruft an für …“ dabei. Zugeordnet wird nie von selbst.
- Ein angeklicktes Anliegen mit sicher zugeordnetem Patienten wählt ihn auch in den anderen Modulen.
- E-Mail-Anliegen: „Adresse beim Patienten speichern“ mit einem Klick.
- **Ärztliche Vertretung** steht jetzt unter Einrichtung → Benutzer und Gruppen → Vertretung und muss einmal neu eingetragen werden.
- **Fehler behoben:** Haben Patient und Angehörige denselben Anschluss, gilt der Patient nicht mehr allein deshalb als sicher zugeordnet. Nicht mit echter Anlage geprüft.

## 0.1.0-beta.205

- **Heimpatienten:** An der Patientenkarte stehen „Wohnbereich anrufen“ und „Heim anrufen“.
- **Fehler behoben:** Bei Rezeptwünschen vom Anrufbeantworter fehlte der passende SMS-Text „Rezept ist fertig“.
- Einstellungen in acht Themen (Übersicht, Telefone, Warteschlange, Ansagen und Sprachmenü, Rückrufe, Anliegen, In die Akte, Leitungen), fehlende Einrichtung mit direktem Link.
- Kopf der Liste wie in den anderen Modulen: Aktualisieren und Ablage oben.

## 0.1.0-beta.204

- Hinweise und Anleitung nennen den neuen Menüweg: Drucker sowie Benutzer und Gruppen stehen jetzt unter „Einrichtung“ (Basis 0.22.0-beta.475).

## 0.1.0-beta.203

- **Name beim Rauswählen** (Meldung des Nutzers 23.12.2026): Die Anlage fand den Namen im Verzeichnis, schickte ihn dem Telefon aber nie. Jetzt geht er
  mit (P-Asserted-Identity und Remote-Party-ID). Gilt, wenn die Nummer zu genau einem Eintrag gehört.
- **Telefonbuch vom Server:** Die Taste „Verzeichnis“ der Snom-Telefone öffnet eine Suche; auf dem Gerät liegt nichts. Einstellbar unter
  Einstellungen → Tasten und Töne für alle: aus, Telefone der Praxis und feste Einträge (Vorgabe) oder zusätzlich Patienten. Patienten erst ab drei Buchstaben, höchstens
  30 Treffer, nie Faxnummern. Suchwörter stehen nicht im Protokoll.
- **Farbschema** der Snom-Telefone wählbar: dunkel (Vorgabe) oder hell.
- **Privatpatienten kennzeichnen** (Vorgabe aus): „Privat:“ vor dem Namen, auf Wunsch zusätzlich ein blaues Bild (Call-Info mit `purpose=icon`).
- Die Übertragung des Namens ist mit echtem Asterisk geprüft. Nicht an einem Snom-Telefon geprüft: Suche über die Taste „Verzeichnis“, helles
  Farbschema und ob das Bild erscheint.

## 0.1.0-beta.202

- **Verschlüsselte Snom-Telefone (Port 5063) meldeten sich weiter nicht an** (Meldung des Nutzers 23.12.2026, D785): Das Telefon lehnte das
  Zertifikat der Anlage ab („Unbekannte Zertifikate“). Die Anlage hat jetzt eine eigene Zertifikatsstelle nur für die Telefone, und im
  Zertifikat stehen Name und Adressen des Servers. Telefone mit Port 5063 bekommen das Vertrauen mit ihrer Einrichtung.
- Nach dem Update startet die Anlage neu, sobald kein Gespräch mehr läuft. Danach das verschlüsselte Telefon neu starten.
- Telefone, die nicht über Praxisherz eingerichtet werden, müssen das Zertifikat von Hand annehmen.
- Mit Asterisk 22.5 unter Ubuntu 26.04 und einer prüfenden Gegenstelle geprüft, nicht an einem Snom-Telefon.

## 0.1.0-beta.201

- Telefonfenster im Browser: Steht dort „nicht verbunden“, nennt der Hinweis jetzt den Grund (Anmeldung abgelaufen, Telefonanlage antwortet nicht,
  dieser Browser baut die Verbindung nicht auf, Server nicht erreichbar) mit einer Meldungsnummer. Anlass: Meldung des Nutzers vom Mac; die
  Ursache dort ist noch nicht bekannt. Mit Asterisk 22.5 unter Ubuntu 26.04 klappt die Anmeldung über denselben Weg. Nicht mit Safari geprüft.

## 0.1.0-beta.200

- **Verschlüsselte Snom-Telefone (Port 5063) meldeten sich nicht an** (Meldung des Nutzers 23.12.2026, D785): Das Telefon zeigte beim
  Registrar „user-host1-illegal-host-port“. Snom nimmt im Registrar nur Name und Port, nicht den Zusatz „;transport=tls“. Die Einrichtung
  schreibt jetzt den Registrar als `<Server>:5063` und den Weg über TLS in den Outbound-Proxy (`sip:<Server>:5063;transport=tls`). Bei allen
  anderen Telefonen bleibt der Outbound-Proxy leer.
- Nach dem Update das Telefon einmal neu starten, damit es die Einrichtung neu holt.
- Nicht an einem Snom-Telefon geprüft (Schreibweise nach der Beschreibung des Herstellers); ob die Anmeldung und die Sprache (SRTP) danach
  gehen, zeigt erst der Versuch am Gerät.

## 0.1.0-beta.199

- **G.722 (HD) aus allen Vorgaben genommen** (Meldung des Nutzers 23.12.2026: ging weder an den Telefonen in der Praxis noch über die Leitungen). Telefone und
  Leitungen ohne eigene Codec-Wahl sprechen jetzt nur alaw und ulaw (vorher G.722 zuerst, außer bei voip2gsm und Fonial). Bei einer Leitung, für die
  G.722 von Hand gewählt ist, bleibt die Wahl stehen – dort unter Einstellungen → Leitungen „1. Wahl“ auf „Vorgabe des Anbieters“ oder alaw stellen.
  Der Browser als Telefon nutzt weiter Opus, wenn vorhanden. Nicht mit echten Telefonen geprüft.
- Die zentrale Einrichtung der Snom-Telefone gibt jetzt auch die Codecs vor: `codec_priority_list` = pcma, pcmu, telephone-event (am Telefon:
  Identity 1 → RTP → Codec). Gilt nach dem nächsten Abruf der Einrichtung durch das Telefon (z. B. Neustart). Name der Einstellung nur aus der
  Dokumentation, nicht an einem echten Snom geprüft.

## 0.1.0-beta.198

- Telefon an diesem Rechner: Der Agent (ab 2.24.0; Windows, Mac und Linux) telefoniert selbst; jede Person schaltet es am Symbol ein. Das Modul legt die
  Nebenstelle von selbst an. Unter Einstellungen → Anlage stehen die Rechner, der Admin kann sie entfernen.
- Platz mit Tischtelefon: Umschalten am Symbol, Vorgabe ist das Tischtelefon. Ist der Rechner gewählt, gehen interne Anrufe, Durchwahl und Warteschlange
  dorthin; ist er aus oder abgestürzt, klingelt nach etwa fünf Sekunden wieder das Tischtelefon. Eine Abmeldung von der Warteschlange wandert mit.
- Braucht Basis 0.22.0-beta.457. Mit echtem Asterisk und nachgestelltem Tischtelefon geprüft, nicht mit echten Telefonen.

## 0.1.0-beta.197

- Aufruf aus T2med mit einer neuen Patientennummer: Der Patient steht gleich im Verzeichnis. Braucht Basis 0.22.0-beta.455.
- „Patientenübersicht“ aus T2med öffnet bei neuen Patienten von selbst die Übersicht; „Anlegen“ kommt nur noch, wenn das nicht geht.

## 0.1.0-beta.196

- Fehler behoben: Das Fenster „Anruf“ am PC erschien nie. Der Telefondienst legte den Hinweis so ab, dass die Basis ihn nicht lesen durfte; unter
  „Letzte Anrufe“ stand trotzdem „Fenster angeboten“.
- Klingelt ein Tischtelefon, kommt das Fenster jetzt auch bei unbekannter und unterdrückter Nummer, nicht mehr nur mit eingeschaltetem „Annehmen“.
- Ist der PC oder Mac selbst das Telefon, hat das Fenster „Anruf“ des Agenten jetzt auch „Annehmen“, „Ablehnen“ und „Auflegen“ und kommt bei jedem Anruf.
  Das Telefonfenster muss dafür offen sein; ist es zu, sagt der Agent das statt „nicht verbunden“.
- Sprachablauf: eigener Baustein „Rotes Telefon“ mit der Ansage, die Fachpersonal nach der Taste hört. In allen Textfeldern steht jetzt der gesprochene Text.
- Mit echter Telefonanlage und nachgestelltem Tischtelefon und Chromium geprüft, mit und ohne Sprachmenü; nicht mit echtem Telefon oder auf der VM.

## 0.1.0-beta.195

- Fenster am Symbol des Agenten: Schalter meldet das Telefon dieses PCs an der Warteschlange an oder ab, genauso wie die Taste am Telefon. Er bleibt
  auch, wenn die letzten Anrufer an diesem PC ausgeschaltet sind. Braucht Agent 2.23.0.
- Nur mit nachgestellter Telefonanlage geprüft, nicht mit echtem Telefon oder auf der VM.

## 0.1.0-beta.194

- Warteschlange: Ist ein Telefon frei, klingelt es sofort. Bisher hörte auch der erste Anrufer zuerst seinen Platz („Sie sind der nächste …“), das
  dauerte rund 7 Sekunden. Der Platz wird weiter angesagt, wenn alle Telefone besetzt sind oder nach einem Rufversuch niemand abgehoben hat.
- Mit Asterisk geprüft, mit und ohne Sprachmenü; nicht mit echter Leitung oder auf der VM.

## 0.1.0-beta.193

- Anrede in SMS und E-Mail-Antworten mit „Frau/Herr“, wenn der Patient sicher zugeordnet ist und selbst schreibt oder anruft. Schreibt jemand
  anderes, steht dessen Name oder nur „Guten Tag“.
- Geschlecht aus T2med geht beim Anlegen eines Patienten ins Verzeichnis.
- Telefon am PC: Stürzte der Browser ab, in dem das Telefonfenster offen war, blieb ein neu geöffnetes Fenster auf „in einem anderen Fenster
  offen“ stehen, bis jemand „Hier übernehmen“ anklickte; so lange klingelte es dort nicht. Jetzt übernimmt es nach spätestens etwa einer Minute von selbst.

## 0.1.0-beta.192

- PC oder Mac als Telefon: Telefonfenster mit Annehmen, Stumm, Halten, Weiterverbinden, Tasten, Wahl von Mikrofon, Lautsprecher und Klingeln,
  Probeanruf; daneben Patient, offene Anliegen und Notiz. Nur an einem Rechner mit verbundenem Agent. Die Sprache läuft direkt zum Server (UDP
  12000–12999), dieses Netz muss freigegeben sein.
- Lehnt die Anlage die Anmeldung des Telefonfensters einmal ab, versucht es das Fenster von selbst weiter.
- Tischtelefon: Anrufe am PC annehmen und auflegen, soweit das Telefon es kann (Probe je Telefon). Bei mehreren Patienten mit derselben Nummer drei
  gleich zur Auswahl, der Rest als durchsuchbare Liste.
- Rückruf aus der Warteschlange (Vorgabe aus, Einstellungen → Warteschlange → Rückruf): nach einstellbarer Zeit (1 bis 15 Minuten, Vorgabe 2) mit
  der 5. Der Wunsch steht sofort bei den Anliegen und geht am Tagesende nicht verloren. Braucht das Sprachmenü.
- Aufruf „Patientenübersicht“ aus T2med. Patientennummern mit führenden Nullen aus T2med werden nicht mehr verworfen.
- Leitungen erkennt die Anlage nur noch an der Adresse des Anbieters, nicht mehr am Namen im Anruf.
- Rückruf, Leitungen und Sprachmenü mit Asterisk 22.5 geprüft, Gespräche am PC mit Asterisk 20 und Chromium; nicht mit echtem Headset, Telefon oder
  Anbieter.

## 0.1.0-beta.191

- Anliegen vom Band erscheinen sofort, auch wenn Umwandlung oder KI gerade nicht geht; der Text wird nachgetragen. Aufnahmen offener Anliegen
  bleiben erhalten, gelöscht wird 14 Tage nach dem Erledigen.
- Rückrufliste und letzte Anrufer: verpasste Anrufe zum Zurückrufen, einstellbar, zum Tagesende geleert. Aus der Liste öffnet ein Klick den
  Patienten.
- Patientenübersicht: offene Anliegen, SMS und Anrufe des Patienten, „Ruft gerade an“, Aufgabe als Anliegen mit Wiedervorlage oder Frage an den
  Arzt. Neuer „Kurzer Verlauf“ ohne Inhalte (aus oder 3 bis 24 Monate, Vorgabe 12), verschlüsselt.
- Ansage bei Schließung nennt den Bereitschaftsdienst an Wochenenden und Feiertagen; Ersatz-Anbieter für die KI.
- Schneller: Inhaltsschlüssel offener Anliegen werden verschlüsselt gemerkt, Einstellungen fragen die Anlage nur noch, wo es nötig ist (die
  Zustandsmarke kann dort bis zu 45 Sekunden alt sein). Nicht mit echtem Anruf geprüft.

## 0.1.0-beta.190

- „Rückgängig“ nach SMS aus der Patientenkarte, auf der Seite SMS und am Anliegen sowie nach E-Mail-Antworten. Ein dadurch erledigtes Anliegen ist
  danach wieder offen wie zuvor, der Text steht wieder im Feld.
- Wird zugleich in die T2med-Akte geschrieben, bleibt die SMS bis zu 30 Sekunden länger liegen, damit der Knopf erreichbar bleibt; der Akteneintrag
  selbst wird nicht zurückgenommen. Nicht mit echtem Versand geprüft.

## 0.1.0-beta.189

- Aufnahmen spielen wieder ab; alte Antworttexte und Signatur bleiben nach der Übernahme 90 Tage aufgehoben.

## 0.1.0-beta.188

- Antworttexte und Signatur kommen aus der Basis; Anrufen und SMS in jeder Patientenkarte (Rechte „Patienten suchen“ und „Wählen“ bzw. „Anliegen“),
  Telefon direkt in der Karte wählen, SMS nach verlorener Antwort nie doppelt; „Patient ändern“ als Stift.

## 0.1.0-beta.187

- Die Seiten „Anliegen“, „Anrufe“, „Statistik“ und die Einstellungen sehen ruhiger und einheitlicher aus. In der Liste stehen Name und Marke in
  einer Zeile, die Marke „neu“ entfällt. Die Filterblasen sind hell mit Häkchen und brauchen am PC höchstens zwei Zeilen.
- Die Patientenkarte zeigt „Nachname, Vorname“. „Patient ändern“ steht direkt in der Karte; der vorbelegte Name wird beim Tippen ersetzt.
- „Mehr“ mit der Wiedervorlage ragt nicht mehr über den Rand. Lange E-Mail-Adressen brechen um. Am Handy stehen die Knöpfe am Anliegen in zwei statt
  drei Reihen, „Mehr“ dort als „…“.
- Einstellungen mit höchstens einem grünen Knopf je Karte und kurzen Erklärungen; Einzelheiten stehen hinter dem „?“. Klingeltöne, Ansagen und „Neue
  Firmware laden“ sind eigene Karten auf derselben Seite.
- Behoben: „Standards nach Neustart und Rufstufen“ ließ sich mit der Maus nicht öffnen. „Zustand der Anlage“ und die Firmware-Liste waren am Handy
  rechts abgeschnitten.
- Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echten Telefonen und nicht auf der VM.

## 0.1.0-beta.186

- Akteneinträge gehen ersatzweise über den Device Flow oder per GDT an den PC, an dem Sie arbeiten; der Verlauf des Anliegens nennt den Weg.
- Anliegen übersichtlicher: eine Knopfzeile mit dem Hauptschritt in Grün, Zurückrufen immer direkt, Seltenes unter ‚Mehr‘, SMS und E-Mail erst auf
  Klick; nach ‚Erledigt‘ öffnet sich das nächste, die Bestätigung steht darüber. Hat inzwischen jemand anderes das Anliegen erledigt, sagt es die
  Seite. Aufnahmen mit 5 Sekunden zurück und vor, 1,5-fachem Tempo und Spulen in der Kurve. Texte der KI direkt ändern und wiederherstellen;
  Zusammenfassung von selbst nur bei längeren Texten. Rezepte und Überweisungen der Homepage als Tabelle mit ‚Kopieren‘. ‚Bearbeitung‘ zeigt nur,
  was das Team getan hat. ‚+‘: Anliegen selbst aufschreiben. Rückfragen an Ärzte mit Kurzantworten und Vertretung; Anliegen fehlender Personen mit
  einem Klick übernehmen. Tagesliste der Anrufer, Rückrufliste ‚Hat aufgelegt‘ und Zusammenführen mit offenen Anliegen; ein vergeblicher Anruf holt
  ein Anliegen aus ‚Später‘ zurück. Nicht mit echter Leitung und nicht auf der VM geprüft.
- Anliegen fehlender Personen erscheinen auch in der Morgenübersicht. „In die Akte“ geht auch, wenn für das Telefon nur GDT eingeschaltet ist.
  Vorbereitete Dringlichkeitsprüfungen warten auf den KI-Rechner; von Hand geänderte KI-Texte werden nie überschrieben.

## 0.1.0-beta.185

- Zusammenfassung, Text der Aufnahme und Antwortvorschläge werden nachgeholt, sobald die KI wieder da ist, auch nach einem Knopfdruck.
- Auskunft zu Löschfristen und KI mit dem wirklich benutzten Modell und dem Grund je gesperrter Aufgabe; Angabe „Telefon läuft“ für die Startseite.

## 0.1.0-beta.184

- Interne Prüfung der gemerkten Zuordnung hängt nicht mehr vom Tempo des Rechners ab; am Programm selbst nichts geändert.

## 0.1.0-beta.183

- Anliegen neu geordnet: Leiste mit Mein Telefon, Anrufe annehmen, Wartenden und einem Feld für Name oder Nummer; Reiter Neu, In Arbeit, Beim Arzt,
  Später; Erledigt, Papierkorb und Spam als Ablage darunter; feste Knopfzeile am Anliegen; mehrere Anliegen einer Meldung einzeln abhaken. Bei
  Rückruf- und Terminwünschen steht „Zurückrufen“ vorn, auch zusammen mit einem Rezept. Am Handy und in schmalen Fenstern entweder Liste oder
  Anliegen. Einstellungen in neun Punkten mit Übersicht, was noch fehlt; je Punkt eine Liste, ein Klick öffnet den Eintrag; ein Telefon hat die
  Reiter Telefon, Tasten, Technik; am Handy erreichen alle Personen ihre Einstellungen. Hinweise auf fehlende Einstellungen mit direktem Link. Eine
  Nummer aus einem anderen Modul bleibt stehen, wenn erst ein Telefon gewählt wird. Zugang zu T2med ohne geöffnete Akte wird nur noch in der Basis
  geschaltet. Seiten und Abfragen brauchen weniger Arbeit auf dem Server. Nicht mit echten Telefonen, T2med oder auf der VM geprüft.
- Austausch mit Dokumente: Das Telefon meldet, wenn ein E-Mail-Anliegen trotz Einsortieren bleibt, weil schon jemand daran arbeitet, und wer
  Anliegen lesen darf (nur Anmeldenamen). Nur Tests, nicht auf der VM geprüft.
- Telefonanlage mit Vorrang bei Rechen- und Speichermangel; Spracherkennung und Ansagen treten zurück. Weniger Protokollzeilen. Nicht auf der VM
  geprüft.

## 0.1.0-beta.182

- **Kleinere Filterblasen** (Meldung des Nutzers 21.12.2026: die Blasen Rezepte, Überweisungen, Sonstiges und E-Mail nahmen je eine ganze Zeile ein): Die Reihe trug denselben Klassennamen wie das Raster der Rufgruppen (Spalten ab 280 px). Sie heißt jetzt `tf-blasen`; die Blasen sind schmaler und ohne Symbol, damit alle vier in eine Zeile der linken Spalte passen. Die gemerkte Auswahl im Browser bleibt. Nur in Chromium geprüft.

## 0.1.0-beta.181

- **Telefon je PC aus der Basis** (Wunsch des Nutzers 21.12.2026): Unter Einrichtung → Arbeitsplätze → PCs ordnen Admins jedem PC ein Telefon
  zu. `Anrufe::telefoneMelden` legt die Telefone und die bisherige Zuordnung „@<PC>“ in den Ordner der Verbindung `arbeitsplatz`
  (`telefone.json`, die Basis übernimmt sie einmal); sobald die Basis `pc-telefon.json` dorthin legt, gilt nur diese (`Anrufe::basisTelefone`,
  `plaetze()`; Python `plaetze_fuer` für „Akte öffnen“ beim Klingeln). Auf der Seite Anrufe steht das Telefon des PCs dann nur zur Ansicht.
- `telefon-ereignisse` löscht beim Start nur noch Anrufhinweise (`"art": "anruf"`), nicht die Dateien der Basis im selben Ordner.
- Nicht auf der VM, nicht mit echten Telefonen geprüft.

## 0.1.0-beta.180

- **Telefone verschlüsselt (TLS + SRTP)** (Wunsch des Nutzers 21.12.2026, keine Entwürfe gezeigt): je Telefon unter „Port“ die dritte Wahl
  „Port 5063, verschlüsselt“ (`PHONE_PORT_TLS`; 5061 gehört der TLS-Leitung von 1&1). Transport `transport-kfx-phone-tls` (TLS 1.2, eigenes
  selbst unterschriebenes Zertifikat der Anlage `tls_zertifikat` in `<daten>/tls/`, einmal erzeugt, 10 Jahre; Telefone ohne eigenes Zertifikat),
  am Endpunkt `media_encryption=sdes` ohne Rückfall. Snom-Einrichtung: `user_host` `…:5063;transport=tls`, `user_srtp` an, `user_savp`
  mandatory (bei allen anderen Telefonen ausdrücklich aus), Lampentasten mit `;transport=tls`. Firewall-Eintrag 5063/TCP (nach dem Update
  `install.sh` bzw. Firewall prüfen). Die Telefone prüfen das Zertifikat nicht gegen eine Stelle: Schutz gegen Mitlesen im Netz, nicht gegen
  einen untergeschobenen Server. Mit echtem Asterisk 20 geprüft (Transport, Endpunkt, TLS-Handschlag); **nicht mit einem echten Snom-Telefon**
  (Namen der Snom-Einstellungen nach der Beschreibung des Herstellers), nicht auf der VM.
- **Codecs je Leitung wählbar** (Wunsch des Nutzers 21.12.2026: voip2gsm mit „HD nutzen, falls verfügbar“): drei Auswahlfelder 1.–3. Wahl
  (`leitungen[].codecs` „g722,alaw,ulaw“, `CODECS`, `_codecs`, `codecs_von`); leer = Vorgabe wie bisher (voip2gsm/Fonial alaw/ulaw, sonst G.722
  zuerst); alaw oder ulaw muss dabei sein; Leitungen mit Fax bleiben immer alaw/ulaw. Hinweis bei voip2gsm (G.722 nur mit der Einstellung im
  Kundenbereich, keine Verschlüsselung). Nicht mit echtem voip2gsm geprüft.

## 0.1.0-beta.179

- **Zwei Geräte je Nebenstelle** (Wunsch des Nutzers 21.12.2026, keine Entwürfe gezeigt): je Telefon Auswahl „Geräte unter dieser Nummer“
  (ein | zwei, `nebenstellen[].geraete`, nur `nebenstelleGeraet` setzt es) ⇒ `max_contacts=2`; `geraete_anwenden` ersetzt zuletzt in allen
  Dateien `Dial(PJSIP/<n>` dieser Telefone und den Rufversuch der Warteschlange `Dial(PJSIP/${EXTEN}` durch `PJSIP_DIAL_CONTACTS` mit Rückfall auf
  `PJSIP/<n>` (ohne Anmeldung wie bisher). Wählen vom PC klingelt nur am zuletzt angemeldeten Gerät; die automatische Einrichtung kennt je Nummer
  nur eine MAC – das zweite Gerät wird von Hand mit denselben Zugangsdaten eingerichtet.
- **Warum sich ein Telefon nicht anmeldet** (Frage des Nutzers 21.12.2026): Asterisk protokolliert abgelehnte Anmeldungen als Sicherheitsereignis
  (`res_security_log`, `logger.conf` `anmeldung.log => security`); `anmeldung_gruende()` liefert je Nebenstelle den letzten Grund der letzten
  24 Stunden (Passwort falsch | Nebenstelle unbekannt | Netz nicht erlaubt; eine spätere erfolgreiche Anmeldung löscht ihn), `status()['abgelehnt']`,
  Anzeige „Abgelehnt“ beim Telefon unter Einstellungen → Telefone; kam gar nichts an, ein Hinweis auf Firewall, VPN und Port 5062.
- voip2gsm mit Sprachmenü: die doppelte Regel „_+X.“ von Kienzlefon in `kfx-phone-local` wird entfernt (`plus_doppelt_entfernen`; sie wirkte nie,
  Asterisk meldete sie als „already in use“). Am Verhalten ändert sich nichts.
- Mit echtem Asterisk 20 geprüft (Wählplan lädt, zwei Anmeldungen erlaubt, Rückfall ohne Anmeldung); **nicht mit zwei echten Telefonen, nicht über VPN, nicht auf der VM.**

## 0.1.0-beta.178

- **Direktdurchwahl rund um die Uhr** (Wunsch des Nutzers 21.12.2026, keine Entwürfe gezeigt): Unter Einstellungen → Rufnummern
  bis zu 10 Durchwahlen (`anlage.json` `durchwahlen` [{leitung, nummer, ziel}], `Anlage::DURCHWAHL_MAX` = `DURCHWAHL_MAX` in
  `lib/anlage.py`). Anrufe auf diese Rufnummer – ohne Rufnummer: alle Anrufe auf dieser Leitung – klingeln immer direkt an der gewählten
  Nebenstelle, ohne Sprachmenü, Warteschlange und Öffnungszeiten (`durchwahlen_pruefen`, `roles`, Kontext `ph-durchwahl` mit Namen aus dem
  Verzeichnis; besetzt ⇒ Besetztzeichen, sonst klingelt es, bis der Anrufer auflegt). Rufnummern dürfen nicht doppelt sein; „ganze Leitung“ nur
  für eine Leitung ohne andere Aufgabe. Leitung und Telefon mit Durchwahl lassen sich erst nach dem Entfernen löschen. Die Kanalgrenze des
  Hauptanschlusses zählt Durchwahlen nicht mit. Mit echtem Asterisk 20 geprüft, dass der Wählplan lädt (auch mit Sprachmenü); **nicht mit
  echter Leitung, Telefon oder auf der VM.**

## 0.1.0-beta.177

- **Marke zum Wählen aus anderen Modulen** (Wunsch des Nutzers 21.12.2026): `GET /telefon/anrufe/marke` (nur gleiche Herkunft, Recht „Wählen“,
  `Cache-Control: no-store`) liefert die CSRF-Marke des Telefons und ob ein Telefon bereitsteht – für `Praxisherz.anrufen` der Basis
  (z. B. „Absender anrufen“ und „Patient anrufen“ in Dokumente wählen sofort am Telefon des Arbeitsplatzes). Nur Tests.

## 0.1.0-beta.176

- **Suche für das Suchfeld am Symbol des Agenten** (Wunsch des Nutzers 21.12.2026, Agent 2.19.0): Aktion `suche` am Starter-Weg
  (`Anrufe::pcSuche`): Namensteile oder Ziffern im Patientenverzeichnis, Patienten und feste Einträge mit ihren Telefonnummern (ohne
  Faxnummern), höchstens `PC_SUCHE_MAX` 12 Nummern. Nur für einen PC, dem ein Telefon zugeordnet ist (`plaetze.json` „@<Arbeitsplatz>“),
  höchstens `PC_SUCHE_JE_MINUTE` 30 Suchen je Arbeitsplatz und Minute (`<daten>/pc-suche.json` unter Sperre). **Hinweis:** Wer den
  Starter-Schlüssel und die Kennung eines solchen PCs hat, kann damit Namen und Nummern abfragen (gebremst). Nicht unter Windows und
  nicht auf der VM geprüft.

## 0.1.0-beta.175

- **Anzeige: Warum kam am PC kein Fenster „Akte öffnen“?** (Meldung des Nutzers 21.12.2026: Haken gesetzt, Telefone Arbeitsplätzen
  zugeordnet, trotzdem kein Fenster): `lib/telefon-ereignisse` merkt je Anruf von außen an einem Telefon das Ergebnis in
  `<daten>/anruf-stand.json` (höchstens 15, neuester zuerst; nur Zeit, Nebenstelle, Zahl der Arbeitsplätze und Grund – nie Nummern oder
  Namen): angeboten | kein_platz | kein_ordner | unterdrueckt | unbekannt | viele | ohne_nummer | aus | verzeichnis
  (`patienten_grund`, `stand_merken`, `STAND_GRUENDE`). Interne Anrufe zählen nicht. Die Liste steht unter Einstellungen → Telefonbuch
  (`Ansicht::anrufStand`, `ANRUF_GRUENDE`). Die Ursache beim Nutzer ist damit noch nicht gefunden; nicht auf der VM geprüft.

## 0.1.0-beta.174

- **Rauswählen mit Namen** (Wunsch des Nutzers 21.12.2026): Vor jedem Anruf nach draußen sucht die Anlage die gewählte Nummer im
  Patientenverzeichnis (`lib/anrufername.agi` mit `ziel,<Nummer>`); passt genau ein Eintrag (Patient oder fester Eintrag), setzt sie
  `CONNECTEDLINE(num/name)`, und das Telefon zeigt „Nachname, Vorname“ neben der Nummer. Dial läuft dann mit „I“, damit die Leitung den
  Namen nicht wieder durch die bloße Nummer ersetzt (`zielname_anwenden` in `lib/anlage.py`, gilt ohne und mit Sprachmenü, nie für
  Faxe und interne Anrufe). Beim Wählen vom PC trägt schon der Anruf an das eigene Telefon den Namen (`Anrufe::zielName`). Es gilt der
  bisherige Schalter „Namen am Telefon anzeigen“ (Patienten-Einstellungen des Telefons). Nicht mit echtem Asterisk-Gespräch über eine
  Leitung und nicht an einem Snom-Telefon geprüft (zeigt das Telefon die Aktualisierung des Gegenübers an?).

## 0.1.0-beta.173

- **Wählen vom PC, während die Warteschlange klingelt** (Wunsch des Nutzers 21.12.2026: Rauswählen soll über den Praxisherz-Agent und
  am Telefon gehen, auch wenn ein Anrufer wartet). Snom `answer_after_policy` jetzt `always` statt `idle`: Das Telefon nimmt den Anruf
  zum Wählen auch an, wenn gerade ein Anruf aus der Warteschlange klingelt (der klingelt als zweiter weiter; `call_waiting` ist an).
  Damit das kein laufendes Gespräch stört, wählt `Anrufe::waehlenVon` nicht, solange das Telefon im Gespräch ist (CoreShowChannels,
  Kanal `PJSIP/<nr>-…` im Zustand Up/Busy) und meldet das. Am Telefon selbst nimmt Abheben beim Klingeln weiter den wartenden Anruf
  an; dort erst „Ablehnen“ drücken (klingelt dann nur an diesem Telefon nicht mehr) oder eine freie Leitungstaste nehmen.
- **Weiterverbinden einstellbar** (Wunsch des Nutzers 21.12.2026): Einstellungen → Telefone → Für alle: „mit Ankündigung“ (Vorgabe)
  oder „direkt“ → Snom `transfer_dialing_on_transfer` und `quick_transfer` attended|blind (`provisionierung.weiterverbinden`,
  `WEITERVERBINDEN` in `lib/anlage.py` und `Anlage.php`). Namen der Einstellungen nach Hersteller-Wiki und Praxisberichten, nicht am
  Gerät geprüft; wirkt nach „Einstellungen neu laden“.

## 0.1.0-beta.172

- **Rufversuch der Warteschlange einstellbar, Vorgabe 120 Sekunden** (Meldung des Nutzers 21.12.2026: beim Abnehmen wurde manchmal
  „aufgelegt“ und der Patient landete wieder in der Warteschlange). Die Warteschlange klingelt in Abschnitten: bisher 19 Sekunden,
  dann 1 Sekunde Pause und von vorn. Nimmt jemand genau an dieser Grenze ab, hat die Anlage den Ruf schon abgebrochen. Neu unter
  Einstellungen → Kanäle und Warteschlange: „Rufversuch in Sekunden“ (10–600, `warteschlange.rufversuch`, `RUFVERSUCH_VORGABE` 120)
  → `timeout` der Warteschlange `praxis` (Kienzlefon teilt seine Rufversuche danach ein). Nachteil: Telefone, die frei werden oder sich
  anmelden, und spätere Rufstufen kommen erst beim nächsten Rufversuch dazu. Gilt nicht bei „nacheinander klingeln“. Der falsche Satz
  „alle 20 Sekunden kommt das nächste hinzu“ ist entfernt. Ursache nur aus dem Code abgeleitet, nicht am echten Telefon geprüft.

## 0.1.0-beta.171

- **Snom-Telefone: dunkles Farbschema und Webmenü auf Deutsch** (Wunsch des Nutzers 21.12.2026): Die Einstellungsdatei setzt
  `ui_theme` = Dark (Snom: Einstellungen → Darstellung → „UI Color Theme“) und `web_language` = Deutsch. Beides als Vorgabe
  (`perm=""`), am Telefon weiter änderbar; wirkt nach „Einstellungen neu laden“. Wert `Dark` nach dem Snom-Wiki (Seite `ui_theme`),
  nicht am echten Telefon geprüft.
- **„Zugang und Webmenü“ nach der Admin-Bestätigung** (Wunsch des Nutzers 21.12.2026): Nach der Bestätigung (Passwort/Passkey) öffnet
  sich dasselbe Telefon wieder mit den Zugangsdaten (`?tel=<nr>&zugang=<nr>`; nur Admin, nur mit frischer Bestätigung, nur vorhandene
  Telefone; `$zugangLaden` im Router). Neben dem Webmenü-Passwort steht ein Knopf „Kopieren“. Das Kopieren hat in der Basis jetzt
  einen Ersatzweg (Basis beta.423).

## 0.1.0-beta.170

- **Empfänger der Antwort auf ein E-Mail-Anliegen wählbar** (Wunsch des Nutzers 20.12.2026): vorgewählt ist die Adresse, von der der Patient
  geschrieben hat; daneben die Adresse des gewählten bzw. sicher zugeordneten Patienten aus dem Patientenverzeichnis und Adressen, die der
  Patient im Text nennt (höchstens sechs). Nie eine Adresse der Praxis, an die er geschrieben hat; der Server nimmt nur Adressen dieser Auswahl an.
  Im Verlauf steht bei einer anderen Adresse als dem Absender, wohin die Antwort ging.
- Nur Tests, nicht mit echtem Mailversand und nicht auf der VM.

## 0.1.0-beta.169

- **Rufgruppen hingen bei abgemeldeten Telefonen** (Meldungen des Nutzers 20.12.2026: „Asterisk meldet abweichende Mitgliedschaften“,
  „Steuerungsdienst hat den letzten Stand noch nicht bestätigt“, alle Telefone wieder in der Warteschlange): Der Steuerungsdienst
  zählte ein über „Warteschlange an/ab“ pausiertes Telefon als falsche Mitgliedschaft, hob die Pause auf, Praxisherz pausierte
  wieder – der Dienst bestätigte nie einen Stand, Schalten scheiterte. Jetzt zählt ein pausiertes Telefon mit seiner Rufstufe als
  Mitglied (`kzf_anpassung.inventar_mit_pause` ersetzt `AsteriskPlant.inventory`, Kienzlefon unverändert); Mitgliedschaft und
  Pause sind getrennt. Test mit echtem Asterisk (Pause bleibt, Schalten geht); nicht an der Anlage der Praxis geprüft.

## 0.1.0-beta.168

- **Rufgruppen: Klick schaltet jetzt zuverlässig.** Weiter gemeldet nach beta.166 (20.12.2026): „Rufgruppenstand geändert oder noch
  nicht bestätigt. Bitte neu laden.“ bei Klick auf die Rufgruppen. Ursache: Der Steuerungsdienst gleicht laufend mit der Anlage ab
  und erhöht dabei den Stand; zwischen dem Lesen des Stands und dem Schalten lag keine Sperre, deshalb passte der Stand beim
  Schalten oft nicht mehr. Jetzt lesen und schalten unter derselben Sperre wie der Dienst (`rufgruppen_schalten`, `_OhneSperre`).
  Test in `kienzlefon/tests/test_telephony_control.py`.
- Am echten Gerät noch nicht bestätigt.

## 0.1.0-beta.167

- **Webmenü der Telefone: Link ohne Passwort, Knopf zum Kopieren.** Meldung des Nutzers (20.12.2026): Anmeldung am Webmenü scheitert
  bei einigen Telefonen. Prüfung vom Server aus zeigte, dass die Telefone das Passwort aus der Einrichtung kennen, aber nach
  Fehlversuchen eine Weile jede Anmeldung ablehnen. Der Link „Webmenü öffnen (angemeldet)“ hatte das Passwort in der Adresse
  (`http://admin:…@…`); Browser lassen es weg und erzeugen so bei jedem Klick einen abgelehnten Versuch. Jetzt: Link nur mit der
  Adresse, Knopf „Webmenü-Passwort kopieren“, Hinweis auf die Sperre und auf private Fenster.

## 0.1.0-beta.166

- **Rufgruppen: Die Wahl wird gemerkt** (Wunsch des Nutzers 20.12.2026: Nach einem Neustart waren wieder alle Telefone in der
  Warteschlange der Praxis angemeldet). Ein Klick auf ein Telefon auf der Seite „Rufgruppen“ setzt jetzt auch dessen Standard
  (`rufgruppen_schalten` mit `merken`, `Anlage::rufgruppeSchalten(…, true)`); nach einem Neustart der Anlage klingeln damit die
  zuletzt gewählten Telefone. Lässt sich der Standard nicht setzen, gilt die Wahl wie bisher bis zum Neustart; die Meldung sagt,
  was gilt.
- Unverändert bis zum Neustart gilt, was „Meine Rufgruppen folgen mir“ beim An- und Abmelden von selbst schaltet.
- **„Rufgruppenstand geändert oder noch nicht bestätigt. Bitte neu laden.“** (Meldung des Nutzers 20.12.2026: kein Telefon ließ sich
  abmelden): Ein Klick nimmt jetzt den aktuellen Stand des Steuerungsdienstes statt des Stands beim Laden der Seite (der Klick ist
  eindeutig: dieses Telefon an oder aus). Hängt der Dienst wirklich, nennt die Meldung den Grund (`steuerung_grund`: Anlage seit dem
  Start nicht übernommen, Standards nicht übernommen, Auftrag wartet), ebenso der Hinweis „Steuerung startet …“ oben auf der Seite
  (`rufgruppen_lesen` vergleicht den bestätigten Stand mit dem Journal, Feld `grund`).
- Mit echtem Asterisk im Test geprüft, nicht an der Anlage der Praxis.

## 0.1.0-beta.165

- **Rufgruppen: Admins lassen ein Telefon mit einem Klick zu** (Meldung des Nutzers 20.12.2026: „Warum darf ich als Administrator nicht
  festlegen, welche Telefone bei ROT klingeln?“). Graue, nicht zugelassene Telefone in den Karten „Normal“ und „ROT“ waren auch für
  Admins nicht anklickbar; zulassen ging nur über den Haken im zugeklappten Bereich „Standards nach Neustart“. Jetzt ist das graue
  Telefon für Admins ein Knopf (Aktion `rufgruppe-zulassen`, `Anlage::rufgruppeZulassen` → `rufgruppen-speichern` mit
  `zugelassen`); der nächste Klick meldet es an. Die Standards bleiben unverändert.
- Nur Tests, nicht an der laufenden Anlage geprüft.

## 0.1.0-beta.164

- **Snom-Telefone: feste Einstellungs-Adresse, PnP aus, täglicher Abruf** (Meldung des Nutzers 20.12.2026: Das Webmenü-Passwort
  galt nur bei einem Teil der Telefone). Bisher holte ein Telefon seine Einstellungen nur beim Start oder auf Knopfdruck, und die
  Adresse des Dienstes stand nur dort, wo sie einmal von Hand oder über Option 66 hinkam. Die Einstellungsdatei setzt jetzt
  `setting_server` (Adresse dieses Dienstes mit der **IP-Adresse des Servers**, nicht dem Namen – Wunsch des Nutzers; Platzhalter
  `{{IP}}`, den `lib/prov-dienst` aus der eigenen Adresse der Verbindung einsetzt), `pnp_config` = off und
  `settings_refresh_timer` = 86400 (`ABRUF_SEKUNDEN`). Wirkt, sobald ein Telefon die Datei einmal neu geholt hat
  („Einstellungen neu laden“).
- Folge: Eine neu bereitgestellte Firmware installieren die Telefone spätestens beim Abruf am nächsten Tag von selbst (Hinweistext
  an der Firmware angepasst). Ändert sich die IP-Adresse des Servers, muss die Einstellungs-Adresse an den Telefonen neu
  eingetragen werden.
- Namen der Snom-Einstellungen aus dem Gedächtnis, nicht an der Snom-Anleitung und nicht am echten Telefon geprüft.

## 0.1.0-beta.163

- **Telefone: „Einstellungen neu laden“ ohne Neustart** (Wunsch des Nutzers 20.12.2026). Bisher löste „Neu einrichten“ immer einen
  Neustart aus. Jetzt zwei Knöpfe, je Telefon und für alle: „Einstellungen neu laden“ (SIP NOTIFY `check-sync;reboot=false`,
  Abschnitt `[snom-laden]`, ohne Rückfrage) als Normalfall nach Änderungen an Tasten, Klingelton oder Namen, und „Neu starten“
  (`check-sync;reboot=true` wie bisher) für Firmware, Port oder ein hängendes Telefon. „Jetzt installieren“ an der Firmware
  startet weiter neu. Technik: `telefone_neu` (Feld `neustart`), `Anlage::telefoneNeu(…, $neustart)`, Formularfeld `neustart=0`.
- Am echten Telefon noch nicht bestätigt.

## 0.1.0-beta.162

- **Firmware-Update der Snom-Telefone: Adresse nur noch in der eigenen Firmware-Datei.** Das Telefon holte weiter nur die
  Einstellungen und fragte die Firmware nicht an (Protokoll des Nutzers 20.12.2026). Nach der Snom-Anleitung („Firmware Update
  XML Settings“) gehört in die Einstellungsdatei nur der Zeiger `firmware_status`; der Block `<firmware-settings>` darf dort nicht
  stehen. Praxisherz schrieb bisher beides. Jetzt: Einstellungsdatei mit `update_policy` und `firmware_status`, Firmware-Adresse
  nur in `fw-<MODELL>.xml` (`snom_datei(nur_firmware=True)`).
- `lib/prov-dienst` schreibt bei ungültigen Abrufen die angefragte Adresse mit (Schlüssel unkenntlich), um zu sehen, was ein
  Telefon sonst noch sucht.
- Am echten Telefon noch nicht bestätigt.

## 0.1.0-beta.161

- Antworten und Stand werden auch für E-Mails gemeldet, die zuerst als Spam eingingen und dann „Kein Spam“ bekamen – sie liegen jetzt
  ebenfalls im E-Mail-Archiv von Dokumente (Dokumente beta.55). Nur Tests.

## 0.1.0-beta.160

- **Firmware-Update der Snom-Telefone: Originalname in der Adresse.** Meldung des Nutzers (20.12.2026): Das Telefon startet nach
  „Jetzt installieren“ sofort neu, ohne die Firmware zu laden. Ursache nach Snom-Anleitung: Das Telefon erkennt ein Update am
  Dateinamen in der Adresse (`snomD785-10.1.241.12-SIP-r.bin`) und lädt eine Adresse, die es schon kennt, kein zweites Mal. Die
  zentrale Verteilung nutzte die feste Adresse `…/firmware/D785.bin`. Jetzt: `…/firmware/<MODELL>/<Originalname>` (Name aus dem
  Link oder der hochgeladenen Datei; `lib/prov-dienst` liefert dieselbe Datei, die alte Adresse geht weiter).
- Die Firmware-Datei für `firmware_status` hat jetzt die Form aus der Snom-Anleitung (`<firmware-settings>` als oberstes Element).
- Am echten Telefon noch nicht bestätigt.

## 0.1.0-beta.159

- **Installierte Firmware im Reiter „Firmware“** (Wunsch des Nutzers 20.12.2026): Tabelle je Telefon mit Modell, installierter Version, bereitgestellter
  Version und der neuesten bei Snom gefundenen; grün „aktuell“ bzw. gelb „älter“ gegenüber der höheren der beiden. Die Spalte „Firmware“ in der
  Geräte-Liste entfällt dafür wieder. Test `tests/seiten.php`.
- **Firmware zentral vom Server** (Wunsch des Nutzers 20.12.2026): Die Telefone holen die Firmware wieder vom Praxisherz-Server (auch die über einen Link
  geladene Datei liegt dort). „Direkt bei Snom im Internet“ ist eine Auswahl im Reiter Firmware (`provisionierung.firmware_direkt`, Aktion
  `firmware-quelle`).
- **Sicherung: jetzt auch die Anliegen** (Frage des Nutzers 20.12.2026: bisher nur `anlage.json` und `ami.json`): Gesichert wird der ganze Datenordner –
  Anliegen mit Schlüssel und Tonaufnahmen, Antworttexte, Ansagetexte, Wartemusik, Statistik. Ausgenommen (`exclude`): Firmware, Sprachmodelle,
  erzeugte Asterisk-Dateien und Protokolle, Einrichtungsdateien, Kopie des Telefonbuchs. Wählbar unter Sicherung → Umfang: die erzeugten
  Sprachdateien der Ansagen (Vorgabe aus). Braucht Basis mit `exclude`/`optional` (siehe Basis-Notizen).

## 0.1.0-beta.158

- **E-Mail-Archiv in Dokumente** (Dokumente beta.54): Antworten auf E-Mail-Anliegen sowie Erledigen, Wieder-Öffnen und Löschen werden an
  Dokumente gemeldet und stehen dort an der archivierten E-Mail. Legt Dokumente eine E-Mail in einen Ordner (z. B. Rechnungen, Werbung),
  wandert das Anliegen hier in den Papierkorb – aber nur, solange es noch niemand angefasst hat (Stand „Neu“, kein Kommentar, keine
  Antwort, keine Wiedervorlage, kein gewählter Patient). Nur Tests.

## 0.1.0-beta.157

- **Antwortvorschläge der KI gehen auf die E-Mail ein** (Meldung des Nutzers 20.12.2026): Für E-Mail-Anliegen gilt eine eigene Anweisung
  (Antwort als E-Mail-Text in zwei bis fünf Sätzen statt einer SMS mit 160 Zeichen), der Betreff geht mit, und ein Vorschlag darf bis
  900 Zeichen lang sein. Personenfelder (Name, Adresse, Geburtsdatum) gehen weiter nicht hinaus. Ist „Antworten vorschlagen“ nicht
  eingeschaltet, steht am Antwortfeld, wo man es einschaltet (Einstellungen → KI).
- **Antworttexte für E-Mails:** Unter Einstellungen → Antworttexte gibt es die Art „E-Mail“. An einem E-Mail-Anliegen stehen diese Texte
  zuerst, danach die für „Sonstiges“ und „Alle Anliegen“.
- Nur mit Tests und nachgestellter KI geprüft, nicht mit einem echten KI-Dienst.

## 0.1.0-beta.156

- **Firmware-Update wie bei 3CX** (Hinweis des Nutzers 20.12.2026: Telefon startet neu und richtet sich ein, aktualisiert aber die Firmware nicht):
  Zusätzlich zum Firmware-Block in der Einstellungsdatei setzt Praxisherz `firmware_status` auf eine eigene Firmware-Datei je Modell
  (`/<Schlüssel>/firmware/<MODELL>.xml`, vom Einrichtungsdienst aus `prov/<Schlüssel>/fw-<MODELL>.xml`), die nur die Firmware-Adresse enthält.
  Tests in `test_anlage.py`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.155

- **Filterblasen der Anliegen** (Wunsch des Nutzers 20.12.2026): eine Reihe mit **Rezepte, Überweisungen, Sonstiges, E-Mail** (je mit Zahl)
  statt der beiden bisherigen Reihen (Art zum Umschalten, Herkunft zum Abwählen). Jede Blase lässt sich an- und abwählen; abgewählte
  sind blass, nicht mehr durchgestrichen. „Rezept/Überweisung“ aus dem Sprachmenü zählt zu beiden Blasen, Termin und Rückruf zu
  „Sonstiges“, E-Mails nur zu „E-Mail“. Die Wahl bleibt im Browser gemerkt. Nur Tests, nicht im Browser angesehen.

## 0.1.0-beta.154

- **Installierte Firmware in der Übersicht** (Wunsch des Nutzers 20.12.2026): Die Geräte-Liste hat eine Spalte „Firmware“. Modell und Firmware kommen
  jetzt auch aus der laufenden Anmeldung des Telefons (`pjsip show contact` → `user_agent`, `anlage.kontakt_details`, eine Minute zwischengespeichert),
  nicht nur aus dem letzten Abruf der Einstellungen; gilt auch für das „automatische“ Modell.
- **Telefone hinter einem VPN-Router**: Unter „Zustand“ steht die eigene Adresse des Telefons (aus dem Via der Anmeldung), wenn sie von der gesehenen
  abweicht. Neues Feld „Adresse fürs Webmenü“ beim Telefon (`nebenstellen[].webmenue`, z. B. Weiterleitung am Router `192.0.2.7:8080`); „Zugang und
  Webmenü“ bietet Knöpfe für die eingetragene bzw. gesehene Adresse und für die eigene Adresse (von einem PC im Netz des Telefons).
- **Ein Feld für Suchen und Wählen** (Hinweis des Nutzers 20.12.2026: auf „Anrufe“ standen Suchfeld und „Nummer wählen“ nebeneinander): Das Suchfeld
  oben wählt jetzt auch – bei einer eingetippten Nummer steht als erste Zeile „<Nummer> wählen“, Enter wählt. Das eigene Wählfeld auf „Anrufe“ gibt es
  nur noch ohne Suchfeld (kein Recht auf das Telefonbuch).
  Tests `test_anlage…test_kontakt_details`, `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.153

- **Zustellfehler am Anliegen** (Wunsch des Nutzers 20.12.2026; braucht Dokumente ab beta.50 und Basis ab beta.415): Jede Antwort per E-Mail
  trägt eine Marke. Kommt sie als unzustellbar zurück, steht das rot am Anliegen („Unzustellbar“, mit Grund in Alltagssprache: Adresse gibt
  es nicht, Postfach voll, abgelehnt), in der Liste und als Hinweis „E-Mail kam nicht an“; ein schon erledigtes Anliegen kommt zurück unter
  „Neu“. „Gesehen“ nimmt den Hinweis weg. Gemerkt wird nur Marke → Anliegen (`<daten>/mail-marken.json`, 90 Tage), keine Adresse.
- **Antwort im selben Gesprächsfaden:** Die Antwort bezieht sich auf die Nachricht des Patienten (`In-Reply-To`), sein Mailprogramm zeigt sie
  im selben Verlauf. Antwortet der Patient darauf, verweist das neue Anliegen auf das frühere („früheres Anliegen öffnen“).
- **Wählen am PC:** Einstellungen → „Wählen am PC“ (nur Admins): bis zu 15 Favoriten (Name, Rufnummer – nur Einrichtungen, keine Patienten)
  für das Menü am Symbol des Agenten und der Schalter für Strg + Alt + W (Agent ab 2.18.0, Basis beta.415). Der Agent holt die Liste mit dem
  Starter-Schlüssel (`action: favoriten`).
- Nur Tests; nicht mit echtem Mailserver, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.152

- **Rückmeldungen an den Spamfilter** (Stufe 2, Auftrag des Nutzers 20.12.2026; braucht Dokumente ab beta.49): Entscheidungen zu
  E-Mail-Anliegen gehen als Rückmeldung an den lernenden Spamfilter in Dokumente (`Vorgaenge::spamMelden`, nur Kennung und ja/nein, nie
  Inhalte): „Als Spam einordnen“ und Spam in den Papierkorb = Spam; „Kein Spam“, beantwortet und erledigt = erwünscht.
- Befallene Anhänge (Virenprüfung in Dokumente) stehen am Anliegen mit Namen und „Virus gefunden – der Anhang wurde gelöscht“.
- Nur Tests, nicht mit echten Nachrichten oder auf der VM.

## 0.1.0-beta.151

- **Telefon-Link vom PC wählt sofort** (Wunsch des Nutzers 20.12.2026): Klickt man an einem PC mit Praxisherz-Agent auf eine Telefonnummer
  (Link `tel:`, z. B. „Anrufen“ in T2med), wählt das Telefon, das diesem PC zugeordnet ist (Anrufe → „Telefon am Arbeitsplatz“). Hat der PC
  kein Telefon, öffnet sich die Seite des Telefons mit der Nummer im Wählfeld. Braucht Basis 0.22.0-beta.412 und Agent 2.17.0.
- **Das Telefon wählt direkt:** Beim Wählen vom PC (auch „Zurückrufen“ und das Wählfeld) ruft die Anlage das eigene Telefon mit dem Vermerk
  „selbst annehmen“ an; es geht über Lautsprecher oder Headset an und wählt, ohne vorher zu klingeln. Je Telefon abschaltbar
  (Einstellungen → Telefone → Gerät: „Wählt direkt, wenn am PC gewählt wird“). Snom-Telefone bekommen die Einstellung dafür mit der
  automatischen Einrichtung (`intercom_enabled`, `answer_after_policy`).
- **Geprüft:** mit Asterisk 20, dass beide Vermerke (Alert-Info `info=alert-autoanswer`, Call-Info `answer-after=0`) im Anruf an das Telefon
  stehen. **Nicht geprüft:** echtes Snom-Telefon (nimmt es sofort an? stimmen die Namen der Einstellungen?), Windows, T2med, VM.

## 0.1.0-beta.150

- **Antwort auf E-Mails von der Adresse, an die geschrieben wurde** (Wunsch des Nutzers 20.12.2026; braucht Basis ab beta.411 und Dokumente ab
  beta.48): Ist die Adresse, an die der Patient geschrieben hat, in der Basis als Absender eingerichtet, geht die Antwort von dort hinaus; sonst
  von der Adresse, die in der Basis für das Telefon eingestellt ist. Gibt es mehrere Absenderadressen, steht an der Antwort eine Auswahl „von“
  (vorgewählt nach dieser Regel). `Vorgaenge::mailAbsender`. Nur Tests, nicht mit echtem Mailversand.

## 0.1.0-beta.149

- **Rückrufnummer ohne eigene Kachel** (Wunsch des Nutzers 20.12.2026): Im Anliegen steht die Rückrufnummer nicht mehr als eigenes Feld. Sie steht
  am Knopf „Zurückrufen“; weicht sie von der Nummer des Anrufers ab, zusätzlich klein im Kopf („Rückruf an …“). Hat der Anrufer die Nummer
  aufgesprochen, bleibt die Aufnahme zum Nachhören.
- **Nummer beim Patienten speichern:** Ist ein Patient gewählt oder eindeutig zugeordnet und steht die Nummer noch nicht bei ihm, bietet die
  Patientenkarte „… beim Patienten speichern“ an (Recht Patienten). Die Nummer geht als Meldung ans Patientenverzeichnis der Basis (ab
  0.22.0-beta.410) und kommt dort als weitere Telefonnummer dazu. Steht sie schon dort, erscheint nichts. Nur Tests, nicht auf der VM.

## 0.1.0-beta.148

- **E-Mails von Patienten als Anliegen** (Auftrag des Nutzers 19./20.12.2026, Wahl: Entwurf A; braucht Dokumente ab beta.47 und ein
  E-Mail-Postfach mit dem Haken „als Anliegen“): E-Mails stehen bei den Anliegen neben Anrufen und Online-Anfragen – Betreff und Text (nur Text,
  Verweise nicht anklickbar), Absender, Anhänge. Ist die Absenderadresse nicht bestätigt, steht ein Hinweis darüber.
- **Blasen nach Herkunft:** „Anrufe“, „E-Mails“, „Online-Anfragen“ mit Anzahl über der Liste; ein Klick blendet die Herkunft aus oder ein
  (gemerkt im Browser, mindestens eine bleibt an).
- **Spam:** Verdächtige E-Mails liegen im eigenen Reiter „Spam“ (nur sichtbar mit Inhalt), zählen nicht unter „Neu“, lösen keinen Ton aus und
  bekommen kein Antwortfeld. „Kein Spam“ holt eine Nachricht nach „Neu“, „Als Spam einordnen“ legt sie dorthin.
- **Patient:** Die E-Mail-Adresse aus dem Patientenverzeichnis zählt als Merkmal für die Zuordnung (Vorschlag; eine Absenderadresse lässt sich
  fälschen – sicher zugeordnet ist erst mit einem zweiten Merkmal oder von Hand).
- **Antwort per E-Mail statt SMS:** Bei E-Mail-Anliegen steht rechts „Antwort per E-Mail“ mit großem Textfeld (bis 6000 Zeichen), den
  Antworttexten und den Vorschlägen der KI; die Antwort geht an die Absenderadresse („Re: Betreff“) über die E-Mail-Verbindung der Basis und
  steht danach im Verlauf. Darunter hängt die **Signatur**, einstellbar unter Einstellungen → Antworttexte → „Signatur für E-Mails“.
- **Anhänge in den Posteingang:** Knopf am Anliegen; Dokumente legt PDF und Bilder innerhalb einer Minute ab, mit dem hier zugeordneten Patienten.
- KI-Zusammenfassung und Antwortvorschläge gelten auch für E-Mails (wie bisher nur der Text des Anliegens, nie Name oder Adresse).
- **Nicht geprüft:** mit echtem Postfach und echtem Mailversand, mit einem KI-Dienst, auf der VM. Tests `tests/telefon.php`.

## 0.1.0-beta.147

- **Einstellungen → Telefone neu gegliedert** (Wahl des Nutzers 20.12.2026: Variante 1 mit Telefon-Seite nach Entwurf B): Eine Karte „Telefone“ mit vier
  Reitern statt der drei Karten Telefone / Einrichtung / Tasten (`?b=telefone&t=alle|firmware|einrichtung`; die alten Adressen `b=tasten` und
  `b=einrichtung` führen dorthin). **Geräte:** schlanke Liste (Modell, Firmware, angemeldet, Warteschlange, Tasten), ein Klick öffnet die Seite des
  Telefons (`&tel=201`) mit Gerät (Name, Modell, MAC, Port, Warteschlange in einem Formular, Aktion `nebenstelle-geraet`), Zustand, Aktionen und Tasten.
  **Für alle Telefone:** Tasten für alle, Klingeltöne, Zeitserver (Aktion `telefone-alle`). **Firmware** und **Einrichtung** (an/aus, Adresse) getrennt.
  Ohne Admin bleibt die Liste mit Name und Warteschlange.
- **Modell wird erkannt** (das Feld stand unter „Tasten“ und war Pflicht für die Firmware – vermutlich der Grund für das ausgebliebene Update): Modell ist
  eine Auswahl, Vorgabe „automatisch“ = das Modell, das das Telefon beim Abruf nennt (`anlage.modell_erkannt`, `Anlage::modellVon`); gilt für die
  Firmware-Adresse, die Zählung und „Jetzt installieren“.
- **Behoben:** Nach dem Laden einer Firmware über einen Link bekamen die Telefone die Firmware-Adresse erst beim nächsten Speichern irgendeiner
  Einstellung. Jetzt schreibt der Auftrag die Einstellungsdateien neu (`lib/haken.php anwenden`), und „Neu einrichten“/„Jetzt installieren“ tun es
  vor dem Anstoßen ebenfalls.
- **Behoben:** Der Einrichtungsdienst konnte seinen Merkordner (Modell, Firmware, letzter Abruf) nicht beschreiben, wenn es ihn bei seinem Start noch
  nicht gab; jetzt `StateDirectory=praxisherz/telefon/prov-stand`.
  Tests `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.146

- **SMS mit dem Namen des zugeordneten Patienten** (Hinweis des Nutzers 20.12.2026): Ohne Whisper stand in der SMS „Guten Tag (Aufnahme anhören) (Aufnahme anhören)“,
  obwohl der Patient zugeordnet war. Die Antworttexte nehmen Vor- und Nachname jetzt vom gewählten oder sicher erkannten Patienten aus dem Telefonbuch
  (`Antworttexte::einsetzen(..., $patient)`); „(Aufnahme anhören)“ gilt nie als Name. Test `tests/antworten.php`.
- **Firmware-Update der Telefone** (Hinweis des Nutzers 20.12.2026: Update kam auch nach Neustart nicht an): Über einen Link von snom.com geladene
  Firmware holt das Telefon jetzt direkt dort per **https** (neuere Snom-Firmware lehnt Updates über http teils ab); hochgeladene weiter vom
  Einrichtungsdienst. In der Firmware-Tabelle je Modell der Knopf **„Jetzt installieren“** (Rückfrage): alle Telefone dieses Modells holen ihre
  Einstellungen und starten neu (`Anlage::telefoneNeu('modell:D735')`). Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.145

- **Bis zu drei vorbereitete Antworten der KI bei „Sonstiges“** (Wunsch des Nutzers 19.12.2026, Entwurf C): Unter Einstellungen → KI gibt es die dritte Aufgabe
  „Antworten vorschlagen“ mit eigener Wahl des Anbieters. Ist einer gewählt, bereitet der Dienst `praxisherz-telefon-ki` zu jedem neuen Anliegen „Sonstiges“
  bis zu drei kurze Antworten vor; sie stehen als Vorschläge über dem SMS-Feld, Antippen übernimmt den Text. Geschickt wird nichts von selbst. Fehlen sie,
  holt der Knopf „Antworten vorschlagen (KI)“ sie auf Wunsch. An die KI geht nur der Text des Anliegens (`Ki::FELDER`), nie Name, Geburtsdatum oder Nummern;
  externe Anbieter nur mit der Zustimmung in den Einstellungen (`Ki::vorschlagen|antworten|fuerAntwort`, Kommentar-Art `kisms`, Aktion `vorgang-ki-antwort`).
- Jede vorbereitete Antwort ist eine KI-Anfrage und zählt auf die Monatsgrenze der Basis. Nicht mit einem echten KI-Dienst oder Anruf, nicht auf der VM.

## 0.1.0-beta.144

- `LICENSE`: Hinweis auf die Bibliothek purego im Praxisherz-Agent für macOS ergänzt (Basis 0.22.0-beta.399); die Datei muss in allen Teilen gleich sein. Keine Änderung am Modul selbst.

## 0.1.0-beta.143

- **Firmware über einen Link und Hinweis auf neue Firmware** (Wunsch des Nutzers 19.12.2026): Unter Einrichtung der Telefone → Firmware ein Feld
  „Link zur Firmware (snom.com)“: Praxisherz lädt die Datei selbst (Dienst praxisherz-telefon-ansagen, Auftrag `firmware-laden`; nur https auf
  `*.snom.com`, Modell und Version aus dem Dateinamen, höchstens 300 MB) und stellt sie wie eine hochgeladene bereit (`firmware/<MODELL>.json` mit Version).
  Einmal am Tag (Pflege 03:17) und per Knopf „Jetzt nach neuer Firmware suchen“ (Auftrag `firmware-pruefen`) liest Praxisherz die Firmware-Seite von
  Snom, nimmt die neuesten Versionsnummern 10.1.x und prüft je Modell (bereitgestellt oder an einem Telefon gesehen), ob die Datei unter
  `https://downloads.snom.com/fw/<v>/bin/snom<M>-<v>-SIP-r.bin` liegt. Ist sie neuer als die bereitgestellte bzw. die der Telefone, steht ein Hinweis
  mit Knopf „Herunterladen“ (mit Rückfrage) da. Installiert wird nie von selbst. Ändert Snom die Seite, steht das als Hinweis da; der Link geht weiter.
  Tests `test_ansagen.FirmwareLink`, `tests/seiten.php`. Nicht gegen die echten Snom-Server geprüft.

## 0.1.0-beta.142

- **„Erledigt“ und „Senden und erledigt“ schreiben auf Wunsch auch in die Akte** (Wunsch des Nutzers 19.12.2026): Steht der Patient fest (in T2med
  aufgerufen und passend, oder eindeutig ohne Aufruf aus der Akte), tragen beide Knöpfe einen Haken „Auch in die Akte“ (vorbelegt). Der Eintrag ist der
  Vorschlag aus „In die Akte“ (KI-Zusammenfassung bzw. Transkription, „Erledigt von …“), bei der SMS dazu „SMS an <Nummer>: <Text>“. Ohne festen
  Patienten bleibt es wie bisher; ein Fehler beim Eintrag steht in der Meldung, das Erledigen gilt trotzdem.
- **Neue Stimme = alle Ansagen neu, auch Urlaub, Vertretung, Feiertage** (Hinweis des Nutzers 19.12.2026: nach dem Wechsel der Google-Stimme sprachen
  diese noch mit der alten): Die Prüfsummen der Ansagen enthalten jetzt Sprachausgabe, Stimme und Tempo (`kzf_einfach.stimme_kennung`, Google aus
  `google-tts.conf`), ebenso die Sonderansagen aus den Öffnungszeiten (`metadata.json` „stimme“, Stand des Abgleichs) und das Gespräch mit der KI.
  „Alle neu erzeugen“ spricht mit `PRAXISHERZ_ALLE_NEU=1` auch diese neu (über `lib/zeiten-abgleich`); Rückfrage nennt das. Beim Speichern einer
  anderen Stimme, eines anderen Tempos oder einer anderen Sprachausgabe fragt die Seite vorher nach (app.js setzt `data-frage`).
- **Symbol nach erkannter Art** (Wunsch des Nutzers 19.12.2026): Das Symbol eines Anliegens (Liste und Kopf) folgt der erkannten Art: Art laut
  Telefonmenü, Teilanliegen, Felder (Medikamente → Rezept, Fachrichtung → Überweisung) und Anfang der KI-Zusammenfassung („Rezept …“, „Überweisung …“,
  „Termin …“). Mehrere erkannte Arten zeigt ein Mischsymbol mit bis zu drei kleinen Zeichen. `Ansicht::erkannteArten`.
- **Kleine Symbole an den Haken** (Wunsch des Nutzers): Erledigt (Haken), Akte (Dokument), KI-Zusammenfassung (Stern), Transkription (Notiz).
  Tests `tests/antworten.php` (Anzeige); der Eintrag selbst nutzt `Akte::schreiben`/`schreibenOhneAkte` wie bisher.
- **Dringend von der KI erkannt → Anliegen dringend markiert** (Wunsch des Nutzers 19.12.2026): An die Anweisung der Zusammenfassung (auch an eine eigene)
  hängt `Ki::DRINGEND_ANWEISUNG`: Eilige Anliegen beginnen mit „DRINGEND:“. Beginnt die Antwort so (`Ki::dringend`, auch fett oder mit Warnzeichen davor), setzt
  Praxisherz das Anliegen auf dringend (nur an, nie aus); es steht damit oben. Gilt für Knopf und Automatik. Test `tests/ki.php`.

## 0.1.0-beta.141

- **Anklopfen an den Snom-Telefonen von selbst an** (Wunsch des Nutzers 19.12.2026): Die Einstellungsdatei der Telefone setzt `call_waiting` auf `on`
  (Ton und Anzeige), damit ein Anruf über die Taste 9 (Rufgruppe „ROT“) auch während eines Gesprächs ankommt. Die Telefone übernehmen das beim nächsten
  Abruf ihrer Einstellungen (Neustart des Telefons). Am Telefon bleibt es änderbar. Name und Werte der Einstellung aus der Snom-Dokumentation,
  **nicht an einem echten Telefon geprüft**.

## 0.1.0-beta.140

- **Kürzere Ansagen im einfachen Ablauf** (Wunsch des Nutzers 19.12.2026): Menü „Rezept oder Überweisung: die 1. Termin: die 2. Persönlich sprechen: die 3.
  Fachpersonal und Rettungsdienst: die 9.“, Hinweis auf die Aufnahme, Fragen und Abschluss in je einem kurzen Satz (`kzf_einfach.TEXTE` = `Einfach::TEXTE`).
  Begrüßung und Notfallsatz von Kienzlefon werden mit dem einfachen Ablauf gekürzt („Praxis …, guten Tag.“, „Im Notfall wählen Sie eins eins zwei.“) – nur, wenn dort
  noch die unveränderte Vorgabe steht (`anlage.ANSAGEN_KURZ`, `ansagen_kuerzen` in `kienzlefon_toml`); eigene Texte bleiben. Nach dem Update erzeugt das Modul die
  geänderten Ansagen von selbst neu. Ablauf, Tasten und die Ansage „geschlossen“ unverändert. Nicht mit echtem Anruf, echter Sprachausgabe oder auf der VM geprüft.
- **Taste 9 klingelt auch an besetzten Telefonen** (Wunsch des Nutzers 19.12.2026): Die Vorrang-Warteschlange (Rufgruppe „ROT“, Telefone wählbar auf der Seite
  Rufgruppen) klopft jetzt an, wenn ein Telefon gerade im Gespräch ist (`anlage.rot_anklopfen`: `ringinuse=yes` nur in `[kienzlefon-sonder]` der Datei
  `queues-kienzlefon.conf`; „Normal“ klopft weiter nicht an). Am Telefon selbst muss „Anklopfen“ eingeschaltet sein. Mit echtem Asterisk geprüft
  (Mitglieder ohne „ringinuse disabled“), **nicht mit echten Telefonen im Gespräch** und nicht auf der VM.

## 0.1.0-beta.139

- **Klingelton je Rufgruppe** (Wunsch des Nutzers 19.12.2026): Unter Einstellungen → Einrichtung der Telefone je ein Klingelton für Anrufe aus der
  Warteschlange (Normal) und aus ROT (Sonderqueue, rotes Telefon): wie am Telefon, Klingelton 1–10 oder lautlos. Die Anlage setzt vor jedem `Queue()`
  `__PH_RUF=normal|rot` (Sonderqueue von Kienzlefon = rot) und vor dem Dial zum roten Telefon `rot`; der Rufversuch zum Telefon (Mitgliedskontext von
  Kienzlefon, rotes Telefon; ohne Sprachmenü Queue-Option `b()`) läuft über `ph-klingelton`, das `Alert-Info: <http://127.0.0.1>;info=praxis-<gruppe>`
  setzt. Die Einstellungsdatei der Snom-Telefone ordnet `praxis-normal` über `alert_group_ring_text/sound` und `praxis-rot` über
  `alert_external_ring_text/sound` zu. Ohne Einstellung bleibt alles wie bisher. `anlage.klingelton_anwenden`, `Anlage::KLINGELTOENE`.
- **Webmenü des Telefons öffnen**: In „Zugang“ (nach frischer Bestätigung) ein Knopf, der das Webmenü des Telefons mit Benutzer `admin` und dessen
  Passwort öffnet (Adresse aus der Anmeldung an der Anlage, sonst aus dem letzten Abruf der Einstellungen); geht nur, wenn der PC das Telefon erreicht.
  Tests `test_anlage…test_klingelton_je_rufgruppe`, `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.138

- **Lampen-Tasten (BLF) in der Schreibweise von MikoPBX/3CX** (Hinweis des Nutzers 19.12.2026: dort leuchtete die Lampe einer freien Nebenstelle grün,
  Eintrag `<sip:12@…;user=phone>|*20*`): Die Einstellungsdatei schreibt jetzt `blf <sip:202@HOST;user=phone>|*8` (bei Port 5062 mit `:5062`);
  Codes (Warteschlange, Ruhe, Umleitung) und Parkplätze ohne Vorwahl. Druck auf die Taste, während die Nebenstelle klingelt, holt den Anruf heran:
  neuer Wählplan `_*8XXX`/`_*8XXXX` → `PickupChan(PJSIP/<Nummer>)`. Ob die Lampe damit grün leuchtet, ist mit einem echten Telefon noch nicht geprüft.

## 0.1.0-beta.137

- **Admin-Zugang je Telefon** (Wahl des Nutzers 19.12.2026, Punkt 1): Jedes Telefon bekommt ein eigenes Webmenü-Passwort (Benutzer `admin`, 20 Zeichen) und
  eine Admin-PIN (8 Ziffern), verschlüsselt in `anlage.json` (`nebenstellen[].admin`, Zweck `telefon-admin`; ältere Telefone bekommen ihn beim nächsten
  Anwenden). Die Einstellungsdatei setzt `http_user`, `http_pass` und `admin_mode_password`; „Zugang“ zeigt beides nur nach frischer Bestätigung.
- **Zeitserver** (Punkt 2): Einstellung „Zeitserver der Telefone“ unter Einrichtung (Vorgabe `de.pool.ntp.org`), in der Einstellungsdatei `ntp_server`.
- **Telefonliste mit Einzelheiten** (Punkt 3, nur Admins): unter „Angemeldet“ die Adresse der Anmeldung (IP:Port aus `pjsip show contacts`, Status `adressen`),
  Modell und Firmware aus der Kennung des Telefons und der letzte Abruf der Einstellungen (`lib/prov-dienst` schreibt `<Daten>/prov-stand/<mac>.json`,
  Dienst mit `ReadWritePaths=-…/prov-stand`).
  Tests in `test_anlage.py` und `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.136

- **Telefone aus Praxisherz neu einrichten** (Wunsch des Nutzers 19.12.2026): Unter Einstellungen → Telefone hat jedes Telefon den Knopf **„Neu einrichten“**,
  darunter **„Alle Telefone neu einrichten“** (nur Admins, mit Rückfrage). Die Anlage schickt dem Telefon ein SIP-NOTIFY `check-sync;reboot=true`
  (`pjsip_notify.conf` `[snom-neu]`, Modul `res_pjsip_notify`): Das Snom holt die Einstellungsdatei neu und startet neu. Telefone im Gespräch und nicht
  angemeldete Telefone werden ausgelassen und in der Meldung genannt. `anlage.py telefone-neu` (`{'nummern': [...]}`), `Anlage::telefoneNeu`.
  Tests `test_anlage…test_telefone_neu_einrichten`, `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.135

- **Zweiter Port 5062 für Telefone im VPN** (Fall des Nutzers 19.12.2026: Snom im Homeoffice über WireGuard hinter einem UniFi-Router; Einrichtung per HTTP
  klappte, die Anmeldung auf UDP 5060 kam nie an der Anlage an, weil der Router SIP auf 5060 abfängt – SIP-ALG). Unter Einstellungen → Telefone steht neben
  der MAC-Adresse die Wahl „Port 5060“ / „Port 5062 (VPN)“. Mit 5062 bekommt das Telefon einen eigenen Transport `transport-kfx-phone-vpn` (bind 5062,
  gleiche `local_net`), die Einstellungsdatei trägt `{{HOST}}:5062` als Server und für die Lampen-Tasten ein, „Zugang“ zeigt den Port, die Firewall gibt
  5062/udp für die Praxisnetze frei. Der zusätzliche Transport startet Asterisk einmal neu (wie jede Transportänderung, erst ohne laufendes Gespräch).
  Außerdem leert die Einstellungsdatei den **Outbound-Proxy** des Telefons (`user_outbound`): Ein von früher eingetragener Proxy (im Fall des Nutzers die alte
  Anlage) blieb sonst stehen, das Telefon schickte die Anmeldung dorthin und fragte nach dem Passwort.
  Tests `test_anlage.EinrichtungTelefone.test_zweiter_port_fuer_vpn`, `tests/seiten.php`. Nicht mit echtem Telefon geprüft.

## 0.1.0-beta.134

- Filter-Chips sehen in allen Modulen gleich aus (Wahl des Nutzers 19.12.2026: gefüllt und rund, Auswahl dunkelgrün – wie in den Vorgangsspalten). Betrifft die Telefone auf der Seite Rufgruppen. Nur Tests.

## 0.1.0-beta.133

- **Anliegen neu aufgebaut (Wahl des Nutzers 19.12.2026: Entwurf B „links lesen, rechts antworten“):** Der Patient steht nur noch in der Patientenkarte oben; der Kopf des Anliegens zeigt Symbol und Art (Rezept, Überweisung, Termin, Rückruf, Anliegen), den Namen des Anrufers nur, solange oben kein Patient zugeordnet ist. Links stehen Zusammenfassung, Angaben, Aufnahmen und der Verlauf mit Kommentarfeld (immer offen), rechts die Wege zum Patienten: SMS (vorbelegt aus den Antworttexten, „Senden und erledigt“), „Zurückrufen“, „In die Akte“, „Erledigt“ und „Wieder vorlegen“, Rücksprache mit Arzt. Die Reiter unter dem Anliegen und die dritte Patientenkarte am Akteneintrag entfallen (dort steht nur noch eine Zeile, wohin der Eintrag geht). Das Geburtsdatum steht nicht doppelt.
- **SMS nur mit Handynummer:** Hat das Anliegen keine Handynummer (Rückrufnummer oder Nummer des Anrufers), erscheint keine SMS-Karte; von Hand geht es weiter über die Seite „SMS“.
- **Handynummer ins Patientenverzeichnis:** Fehlt die Handynummer aus dem Anliegen im Verzeichnis oder ist sie dort anders, meldet das Telefon sie der Basis (`Verzeichnis::handyUebernehmen`; nur bei von Hand gewähltem oder sicher zugeordnetem Patienten mit Patientennummer, je Anliegen einmal, Merkliste `kontakt-gemeldet.json` ohne Nummern). Eine E-Mail-Adresse kennt ein Telefon-Anliegen nicht, deshalb wird keine übernommen.
- **Symbol je Art** in der Liste links und im Kopf des Anliegens (`Ansicht::ART_SYMBOL`); die Liste zeigt außerdem, wer schon etwas dazugeschrieben hat.
- **Startseite breiter:** Die rechte Spalte (Warteschlange, Telefone) steht nur noch auf der Seite „Anrufe“ (Knopf wieder im Kopf; „Statistik“ erreichen Sie von dort). Über der Startseite bleibt eine schmale Leiste mit Zustand der Anlage, Warteschlange an/ab, „Mein Telefon“ und dem Wählfeld. Das Suchfeld „Name oder Nummer suchen“ im Seitenkopf der Startseite ist weg (das Suchfeld der Liste bleibt).
- Vorschau: SMS-Ausgang nachgestellt, damit die SMS-Karte im Bild erscheint. Nur Tests und Vorschau; nicht mit echtem Anruf, SMS-Versand, T2med oder auf der VM.

## 0.1.0-beta.132

- **Anliegen (Durchsicht der Gestaltung, Wahl des Nutzers 19.12.2026):** Die Patientenkarte steht ohne grünen Kasten und ohne Überschrift über dem Anliegen, wie in Kasse und Sono (`section.tf-patient.mit-karte`). Knopfzeile nach Entwurf B: „Zurückrufen“, „Erledigt“ und „Wieder vorlegen“ in einer Zeile unter dem Kopf (`.tf-knoepfe-haupt`), Übernehmen, Dringend und Löschen rund oben rechts neben dem Namen (`.tf-knoepfe-rund`).
- Nur Tests und Vorschau, nicht auf der VM.

## 0.1.0-beta.131

- **Wiedervorlage** (Wunsch des Nutzers 17.12.2026, Wahl: Entwurf B): Am Anliegen legt „Morgen wieder vorlegen“ es mit einem Klick auf den nächsten
  Praxistag; geschlossene Tage, Feiertage und Wochenenden ohne Sprechzeiten (aus den Öffnungszeiten der Basis) werden übersprungen – ist morgen zu,
  heißt der Knopf z. B. „Am Mi, 23.12. wieder vorlegen“. Der Pfeil daneben öffnet die Auswahl: nächster, übernächster Praxistag, nächste Woche oder
  ein Datum; für alle, einen Arbeitsplatz aus dem Modul Aufgaben (z. B. Anmeldung), nur mich oder eine Person; dazu eine Notiz (verschlüsselt im
  Verlauf). Bis zum Tag steht das Anliegen unter dem neuen Reiter „Später“, am Tag kommt es mit der Marke „Wiedervorlage“ oben in seinen Reiter zurück.
  Oben im Anliegen steht, wann und für wen, mit „Aufheben“. Erledigen oder Löschen beendet die Wiedervorlage.
- **In Aufgaben nur als Zahl** (Wunsch des Nutzers: nichts doppelt führen): „Mein Tag“ zeigt „Telefon: 3 Wiedervorlagen für Anmeldung“ mit Link
  hierher; abgehakt wird hier. Übertragen werden nur Tag, Ziel und Zahl (Austauschordner `telefon_tasks`), nie Patientendaten.
- Nur Tests und Vorschau (Chromium), nicht auf der VM.

## 0.1.0-beta.130

- **Verlauf als eigene Fläche** (Wunsch des Nutzers 17.12.2026: Kommentare verschwanden unten in einem Reiter): Die Kommentare eines Anliegens stehen jetzt
  immer sichtbar als Fläche „Verlauf“ direkt unter dem Anliegen (Ältestes zuerst, Name und Zeit je Eintrag, Frage und Antwort der Rücksprache blau),
  mit dem Feld für einen neuen Kommentar am Ende (`section.tf-verlauf`). Der Reiter „Kommentare“ entfällt; die Reiter darunter sind In die Akte, SMS und Rücksprache.
  Nur in Tests und in der Vorschau (Chromium) geprüft, nicht auf der VM.

## 0.1.0-beta.129

- **Patient zwischen den Modulen (Basis 0.22.0-beta.360):** Patient aus GDT von einem anderen Modul übernehmen (Akteneintrag ohne Messauftrag an das GDT-Gerät des Telefons) und weitergeben; FHIR-Übergaben tragen den Patienten mit. Nicht mit T2med, nicht unter Windows und nicht auf der VM geprüft.

## 0.1.0-beta.128

- **Telefonbuch steht jetzt in der Basis** (Praxis → Patienten, Basis 0.22.0-beta.358; Wunsch des Nutzers 17.12.2026): Patienten, feste Nummern,
  Liste aus T2med einlesen und die Ortsvorwahl pflegt die Basis. Das Telefon liest nur (Verbindung `patienten`, `core_api = "11"`): Suche oben,
  Namen in „Anrufe“, Zuordnung der Anliegen, Anrufername am Telefon und „Akte öffnen“ beim Klingeln (`lib/anrufername.agi`, `kzf_einfach`,
  `telefon-ereignisse` lesen dieselbe Datei). Die Seite `/telefon/telefonbuch` leitet in die Basis weiter; das Recht „Telefonbuch bearbeiten“, das
  Einlesen im Telefon, „Alle Patienten löschen“ und der Index für Dokumente (`Buchindex`) sind entfallen. Unter Einstellungen bleiben „Name des
  Anrufers am Telefon“ und „Akte des Anrufers am PC anbieten“.
- Die alte Datei `t2med/patienten.sqlite` löscht der Haken nach dem Update erst, wenn das Verzeichnis der Basis lesbar ist und mindestens so viele
  Einträge hat (`Verzeichnis::altesEntfernen`). Ändert sich die Ortsvorwahl in der Basis, schreibt das Telefon die Wahlregeln der Anlage mit
  Sprachmenü beim nächsten Hinweis-Abruf neu (`Anlage::vorwahlNachziehen`).
- Tests angepasst (`tests/zentral.php` beschreibt ein Testverzeichnis wie die Basis). Nicht mit echter Anlage, echten Telefonen oder auf der VM geprüft.

## 0.1.0-beta.127

- **Postleitzahl der Vertretungspraxis Ziffer für Ziffer** (Meldung des Nutzers 16.12.2026: „83Tausendvierhundertelf“): Der einfache Ablauf liest fünfstellige Zahlen im Ort einzeln vor (`kzf_einfach.plz_sprechen`, „8 3 4 1 1 Beispielstadt“), wie schon die Telefonnummer. Wirkt, sobald die Ansagen neu erzeugt werden (nach dem Update von selbst beim nächsten Abgleich der Öffnungszeiten). Test `tests/test_einfach.py`. Nicht mit echter Sprachausgabe geprüft.

## 0.1.0-beta.126

- **Hinweis vor den Fragen ohne KI** (Wunsch des Nutzers 16.12.2026: die Praxis nutzt nur lokale KI): Vorgabe des Textes „Hinweis auf die Aufnahme
  (vor den Fragen)“ jetzt „Ihre Angaben werden aufgezeichnet. Wenn Sie das nicht möchten, legen Sie bitte auf. Sprechen Sie bitte jeweils nach der Frage.“
  Ein selbst geänderter Text bleibt (Telefon → Sprachablauf); die Ansage erzeugt der nächste Abgleich neu. Die Begrüßung des Gesprächs mit der KI nennt die
  KI weiter (Pflicht nach Art. 50 KI-VO). Test `tests/test_einfach.py`. Nicht mit echtem Anruf, nicht auf der VM.

## 0.1.0-beta.125

- Gespräch mit der KI kennt die Empfehlung für STACKIT (`kzf_live.EMPFEHLUNG`, gleich der Basis beta.344); Hinweistext nennt STACKIT und noirdoc. Nicht mit echtem Anbieter geprüft.

## 0.1.0-beta.124

- **Hinweis auf Aufnahme und KI nur, wo aufgenommen wird** (Wunsch des Nutzers 16.12.2026: kurz, wer nicht will, legt auf; Warteschlange ohne Hinweis): Vorgabe des Textes „Hinweis auf Aufnahme und KI (vor den Fragen)“ jetzt „Ihre Angaben werden aufgezeichnet und mit KI verarbeitet. Wenn Sie das nicht möchten, legen Sie bitte auf. Sprechen Sie bitte jeweils nach der Frage.“ – er kommt vor Rezept/Überweisung und Terminwunsch und neu auch vor der Aufnahme bei geschlossener Praxis ohne Tastenwahl. Das Gespräch mit der KI begrüßt mit „Sie sprechen mit dem KI-Assistenten der Praxis, das Gespräch wird aufgezeichnet. Wenn Sie das nicht möchten, legen Sie bitte auf. …“. Taste „Praxis“ (Warteschlange) und Fachpersonal: kein Hinweis. Selbst geänderte Texte bleiben; die Ansagen erzeugt der nächste Abgleich neu. Test `tests/test_einfach.py`. Nicht rechtlich geprüft, nicht mit echtem Anruf, nicht auf der VM.

## 0.1.0-beta.123

- **Fettschrift statt Sternen in der KI-Zusammenfassung** (Meldung des Nutzers 16.12.2026: „**Art:** Rezept“): Die KI schreibt Markdown. Die Anzeige am Anliegen macht daraus Fettschrift (`Ki::alsHtml`: HTML-sicher, `**…**`/`__…__` fett, `#`-Überschriften ohne Zeichen), der Akteneintrag für T2med lässt die Zeichen weg (`Ki::ohneMarkdown`). Gilt auch für schon vorhandene Zusammenfassungen. Test `tests/ki.php`.

## 0.1.0-beta.122

- **GDT-Eintrag ohne Aufruf nur an den PC dieses Browsers** (Wunsch des Nutzers 16.12.2026): „In die Akte“ ohne Aufruf aus T2med ging auf dem Zugang GDT ohne erkannten PC an den nächsten beliebigen Agent (Gefahr: Eintrag landet an einem PC, an dem T2med ihn nicht übernimmt). Jetzt `Akte::gdtPlatz`: nur an den PC des Browsers; ohne erkannten PC Meldung mit „Diesen PC erkennen“, bei Agent ohne Verbindung Meldung – das Anliegen bleibt dann ohne Vermerk. Test `tests/antworten.php`. Nicht mit T2med, nicht unter Windows, nicht auf der VM geprüft.

## 0.1.0-beta.121

- **Name des Anrufers auch in der Zusammenfassung** (Wunsch des Nutzers 16.12.2026): Ist „Name des Anrufers mit in Text umwandeln“ an, bekommt die KI-Zusammenfassung die Zeile „Name des Anrufers: …“ (`Ki::anrufer`, aus KI-Text oder Whisper, nie „(Aufnahme anhören)“), und an die Anweisung hängt `Ki::NAME_ERLAUBT` (hebt „Nennen Sie keine Namen“ der Vorgabe auf). Ohne die Einstellung wie bisher ohne Namen. Test `tests/ki.php`. Nicht mit echtem KI-Dienst geprüft.

## 0.1.0-beta.120

- **Patient automatisch zuordnen** (Wunsch des Nutzers 16.12.2026; keine Entwürfe gezeigt): `Verzeichnis::zuordnen` – passt genau ein Patient sicher (zwei Merkmale) oder überhaupt nur einer über Rückruf-/Anrufernummer oder Name, gilt er von selbst („automatisch zugeordnet“ an der Karte); sonst höchstens `VORSCHLAEGE` = 3 Vorschläge zum Wählen; bei mehr nur die Suche im Telefonbuch. „(Aufnahme anhören)“ zählt nie als Name (`Verzeichnis::zumAnliegen`, `Vorgaenge::OHNE_TEXT`; vorher wurde es beim einfachen Ablauf sogar in Vor- und Nachname geteilt). Der Akteneintrag ohne Aufruf aus der Akte verlangt weiter zwei Merkmale.
- **Linke Spalte zeigt den zugeordneten Patienten** statt „(Aufnahme anhören)“: von Hand gewählt oder eindeutig im Telefonbuch (`Vorgaenge::patientNamen`, nur mit Recht auf das Telefonbuch bzw. bei Wahl von Hand), ebenso die Überschrift des Anliegens.
- **Name des Anrufers an die KI** (Einstellung „Name des Anrufers mit in Text umwandeln“ unter Einstellungen → KI-Zusammenfassung, Vorgabe aus): die Aufnahme von Vor- und Nachname geht mit „Mit KI in Text umwandeln“ bzw. automatisch an den Anbieter für Aufnahmen (`Ki::NAMEN`, `Ki::aufnahmen(…, $namen)`); `Vorgaenge::kiNamen` nimmt den KI-Text dann als Namen (Liste, Zuordnung). In die Zusammenfassung geht der Name nie. Tests `tests/t2med.php`, `tests/ki.php`. Nicht mit echtem Anruf, KI-Dienst oder auf der VM geprüft.

## 0.1.0-beta.119

- **Telefonbuch für das Modul Dokumente** (Wunsch des Nutzers 16.12.2026): `Buchindex::aktualisieren` schreibt bei jeder Änderung des Telefonbuchs (geprüft beim Abruf der Hinweise und nach dem Update) `telefonbuch/index.sqlite` in den Austauschordner `dokumente_telefon` – je Patient nur SHA-256-Prüfwerte von Nachname + Geburtsdatum und Vorname, dazu die Patientennummer; keine Namen, keine Telefonnummern. Ohne Modul Dokumente nichts. Format in `docs/MODUL-SCHNITTSTELLE.md`. Test `tests/telefonbuch.php`. Nicht auf der VM geprüft.

## 0.1.0-beta.118

- **Modell je Aufgabe bei IONOS vorbelegt** (Wahl des Nutzers 16.12.2026: ein IONOS-Eintrag, Modell je Aufgabe): Bleibt ein Modellfeld leer und ist der gewählte Anbieter IONOS, nimmt das Telefon die Empfehlung der Basis – Zusammenfassen Mistral Small 24B, Umwandeln und Verstehen Whisper large v3, Gespräch mit der KI Mistral Small 24B (`Ki::modell`, `kzf_live.modell`/`EMPFEHLUNG`, gleich `PraxisherzModul::KI_EMPFEHLUNG`, Test). Die Modellfelder bieten die IONOS-Modelle zur Auswahl. Nicht gegen echtes IONOS, nicht mit echtem Anruf geprüft.

## 0.1.0-beta.117

- **GDT-Aufruf aus T2med scheiterte mit „Der Start konnte nicht verarbeitet werden“** (Meldung des Nutzers 16.12.2026): Der Starter rief `PraxisherzGdt::istAufruf(…)`, bevor die Modulhilfe der Basis geladen war; PHP sucht die Klasse vor den Argumenten (Fehler „Class not found“). Der Autoloader des Moduls lädt die Modulhilfe jetzt für alle Klassen der Basis (`Praxisherz…` ohne Namensraum). Test `tests/php/gdt.php`. Nicht mit T2med, nicht auf der VM geprüft.

## 0.1.0-beta.116

- **Nur noch ein Einstieg aus T2med: „SMS an Patienten“** (`aktion=telefon-sms`). Der Einstieg „Akteneintrag aus Telefon“ (`aktion=telefon`) ist entfernt (Wunsch des Nutzers 16.12.2026); der Aufruf „SMS an Patienten“ wählt den Patienten auch für den Akteneintrag. Anleitungen im Anliegen nennen jetzt diesen Knopf. Nicht mit T2med geprüft.

## 0.1.0-beta.115

- **Ein GDT-Gerät:** Akteneinträge ohne Aufruf gehen auf dem GDT-Weg über das Gerät „SMS an Patienten“ zurück (Wunsch des Nutzers 16.12.2026); das Gerät „Akteneintrag aus Telefon“ entfällt (braucht Basis 0.22.0-beta.326). Nicht mit T2med geprüft.

## 0.1.0-beta.114

- **GDT-Weg zu T2med:** Steht Telefon auf GDT, öffnen die GDT-Geräte in T2med das Telefon mit dem Patienten (`Akte::ausGdt`). „In die Akte“ geht als GDT-Ergebnis zurück, mit Aufruf an den Auftrag, ohne Aufruf nach der Patientennummer des Anliegens.
- Braucht Basis 0.22.0-beta.321 (core_api 9) und den Agent 2.10.0. Nur mit Tests geprüft, nicht mit T2med, nicht unter Windows, nicht auf der VM.

## 0.1.0-beta.113

- **Aufruf aus T2med über `praxisherz://?aktion=telefon` bzw. `telefon-sms` (Rückmeldung von T2med vom 15.12.2026).** Braucht Basis 0.22.0-beta.316.
- **Telefonverzeichnis nur noch per CSV-Import (Wahl des Nutzers):** Das Laden aller Patienten über die FHIR-Schnittstelle entfällt, T2med bietet keine Abfrage geänderter Patienten. Bereits geladene Einträge bleiben bis zum nächsten Import oder „Patienten löschen“. Nur mit Tests geprüft.

## 0.1.0-beta.112

- **Patientenkarte einheitlich (Wahl des Nutzers 14.12.2026: Entwurf A, „alle Module anpassen“):** Im Anliegen steht der gewählte oder eindeutig erkannte Patient aus dem Telefonbuch als blaue Karte „Telefonbuch“ (Klick öffnet die Akte, Mülltonne = Wahl aufheben); kein rotes T2med-Herz mehr für Telefonbuch-Daten, auch nicht beim Akteneintrag ohne Aufruf aus der Akte. Mehrere Treffer bleiben eine Liste mit „Diesen wählen“. Nur mit Tests und in der Vorschau (Chromium) geprüft, nicht mit echtem T2med und nicht auf der VM.

## 0.1.0-beta.111

- **Patient zum Anliegen wählen (Wunsch des Nutzers 14.12.2026; keine Entwürfe gezeigt, gleiche Auswahl wie in Dokumente):** Kommen mehrere Patienten
  in Frage oder passt keiner, steht an jedem Treffer „Diesen wählen“, darunter das Suchfeld der Basis über das Telefonbuch (`Praxisherz.telefonbuchSuche`,
  Name, Geburtsdatum oder Patientennummer, Pfeiltasten und Enter). Die Wahl steht am Anliegen (`Vorgaenge::patientWaehlen|gewaehlt`, Aktion `vorgang-patient`,
  Rechte `vorgaenge` und `patienten`; im Stand nur verschlüsselt mit Zweck `vorgaenge-patient`, dazu wer und wann; Kommentar „Patient gewählt …“),
  „Wahl aufheben“ und „Anderen Patienten wählen“. Für den Akteneintrag entscheidet dann die Patientennummer: die in T2med geöffnete Akte muss dieselbe
  Nummer haben (`Akte::passtZu`), ohne Aufruf aus der Akte gilt der gewählte Patient (`Akte::ohneAkteTreffer(…, $gewaehlt)`). Regeln zentral in
  `docs/MODUL-GESTALTUNG.md` („Patient wählen – gemeinsame Regeln“).
- **Warteschlange an/ab auf der Startseite (Fehler vom Nutzer gemeldet 14.12.2026):** Mit Sprachmenü trägt Kienzlefon die Telefone als
  `Local/<n>@kienzlefon-queue-member` in die Warteschlange ein; Knopf, Taste `*40`, Lampe der Taste und das Wieder-Abmelden nach einem Neustart nahmen
  `PJSIP/<n>` und griffen deshalb nicht. Jetzt liest `Anrufe::mitglied` die eingetragene Schnittstelle aus der Anlage, der Wählplan nimmt
  `ws_schnittstelle` (`lib/anlage.py`) und `telefon-ereignisse` die Schnittstelle aus dem Ereignis. Auf der Startseite steht ein Schalter
  „Warteschlange“ (angemeldet | abgemeldet | nicht eingetragen); steht das Telefon gar nicht in der Warteschlange, nimmt „Anmelden“ es auf – mit
  Rufgruppen über die Gruppe „Normal“ (nur wenn dort zugelassen), sonst direkt bis zum nächsten Neustart der Anlage.
- Tests: `tests/antworten.php`, `tests/telefon.php`, `tests/test_anlage.py`, `tests/test_t2med.py`, `tests/test_sprachmenue.py` (echtes Asterisk mit dem
  Steuerungsdienst: Pause über den Browser-Weg und Taste `*40`). **Nicht mit echtem Telefon und nicht auf der VM geprüft.**

## 0.1.0-beta.110

- **Startseite: Telefone standen immer auf „nicht angemeldet“ (Fehler vom Nutzer gemeldet 14.12.2026):** Die Abfrage `DeviceStateList` braucht das
  Asterisk-Modul `res_manager_devicestate`, das die Anlage nicht lud. Es steht jetzt in der Modulliste; eine laufende Anlage lädt neu aufgenommene
  Module beim nächsten Anwenden der Einstellungen (auch nach dem Update) nach. Fehlt die Antwort trotzdem, gilt der Gerätezustand aus der Warteschlange.
- **Klingeln gleichzeitig oder nacheinander (Wunsch des Nutzers 14.12.2026; keine Entwürfe gezeigt):** Neue Karte „Klingeln in „Normal““ auf der Seite
  Rufgruppen (nur Admins): alle Telefone gleichzeitig oder nacheinander. Nacheinander: Reihenfolge per Ziehen, Pfeilknöpfen oder Alt + Pfeil, je Telefon
  5 bis 120 Sekunden bis zum nächsten (zusammen höchstens 600), danach beginnt die Reihe von vorn; auf Wunsch klingeln die früheren Telefone weiter.
  Die bisherigen Rufstufen gelten bis zum ersten Speichern und werden dann auf 0 gesetzt. ROT klingelt weiter überall gleichzeitig.
- Tests `tests/test_anlage.py` (`test_klingeln`), `tests/test_sprachmenue.py` (Wählplan und `DeviceStateList` mit echtem Asterisk), `tests/telefon.php`,
  `tests/seiten.php`. **Nicht mit echten Telefonen und nicht auf der VM geprüft.**

## 0.1.0-beta.109

- **Telefonbuch mit E-Mail-Adresse (Wunsch des Nutzers 14.12.2026; keine Entwürfe gezeigt):** Beim Einlesen der CSV-Liste aus T2med speichert das
  Telefonbuch zu Patientennummer, Vorname, Nachname, Geburtsdatum und Telefonnummern jetzt auch die E-Mail-Adresse (Spalte „E-Mail“, auch
  „E-Mail-Adresse“; nur gültige Adressen, klein geschrieben). Spalte `patienten.email` (Fassung 3 der Datei `t2med/patienten.sqlite`), Feld
  „E-Mail-Adresse“ am Patienten im Telefonbuch (von Hand änderbar).
- Abgleich: Die E-Mail-Adresse zählt beim Vergleich mit. Zusammenführen nimmt die Adresse aus T2med; fehlt sie dort, bleibt die eigene. Patienten
  ohne Adresse in der Liste gelten nicht als geändert (Prüfsumme wie bisher). Die Patientenwahl der anderen Module liefert weiter keine Kontaktdaten.
- Nicht mit einer echten Liste aus T2med geprüft (Spaltenname „E-Mail“ wie im Testbeispiel), nicht auf der VM.

## 0.1.0-beta.108

- **Akte des Anrufers am Arbeitsplatz (Wunsch des Nutzers 14.12.2026; keine Entwürfe gezeigt):** Klingelt ein Telefon, das unter „Anrufe“ →
  „Mein Telefon“ einem Arbeitsplatz zugeordnet ist (`plaetze.json`, Schlüssel `@<Arbeitsplatz>`), sucht `lib/telefon-ereignisse` die Nummer im
  Telefonbuch (nur Patienten, Nummernschlüssel wie `anrufername.agi`). Passen ein bis drei Patienten, legt die Klasse `Anrufhinweise` je Arbeitsplatz
  eine Datei in den Ordner der neuen Verbindung `arbeitsplatz` der Basis (ab 0.22.0-beta.312); der Praxisherz-Agent (ab 2.8.4) zeigt dort
  „Akte öffnen“ bzw. die Auswahl. Mehr Treffer oder unbekannte Nummer: nichts. Die Datei verschwindet, wenn woanders abgenommen
  (`DialEnd` ≠ ANSWER) oder aufgelegt wird (`Hangup`), spätestens nach 15 Minuten. Der AMI-Zugang `praxisherz-ereignisse` liest dafür auch `call`.
- Einstellung „Akte des Anrufers am PC anbieten“ unter Einstellungen → Telefonverzeichnis (`anrufakte`, Vorgabe an).
- Nach dem Update: `sudo bash installer/install.sh` (Ordner und Rechte), die Anlage übernimmt den geänderten AMI-Zugang beim nächsten Anwenden der
  Einstellungen. Tests `tests/test_t2med.py` (Klasse `AnrufAmArbeitsplatz`), `tests/seiten.php`. **Nicht mit echtem Telefon, Windows oder auf der VM geprüft**;
  ob Asterisk bei Anrufen über die Warteschlange in `DialBegin` die Nummer des Anrufers meldet, ist nur aus der Beschreibung von Asterisk abgeleitet.

## 0.1.0-beta.107

- **Filter der Anliegen wirken wieder (Fehler vom Nutzer gemeldet 14.12.2026):** Suchfeld und Art-Knöpfe blendeten die Zeilen nicht aus,
  weil `a.vg-zeile { display: block }` das Attribut `hidden` überschrieb; jetzt `a.vg-zeile[hidden] { display: none }`.
- **Älteste Anliegen oben (Wunsch des Nutzers 14.12.2026):** `Vorgaenge::liste` ordnet Neu, In Bearbeitung und Rücksprache nach dem
  Eingang, älteste zuerst (dringende bleiben ganz oben); Erledigt und Papierkorb bleiben neueste zuerst. `fehlerZusammenfassen` behält
  weiter die neueste Karte eines Systemfehlers, unabhängig von der Reihenfolge der Liste. Tests in `tests/telefon.php`.
  Nur mit Tests geprüft, nicht im Browser und nicht auf der VM.

## 0.1.0-beta.106

- **README:** Bild einer Online-Anfrage von der Homepage (Basis 0.22.0-beta.304). Keine Änderung am Verhalten.

## 0.1.0-beta.105

- **Wählfeld lässt sich vorbelegen (für „Absender anrufen“ im Modul Dokumente, Auftrag des Nutzers 12.12.2026):** Die Startseite nimmt
  `/telefon/?waehlen=<Nummer>` an und trägt die Nummer ins Wählfeld ein (nur Ziffern mit freiwilligem „+“, 3 bis 20 Stellen; alles andere
  wird übergangen). Gewählt wird weiter erst mit dem Knopf. Test in `tests/seiten.php`. Nicht mit echter Anlage, nicht auf der VM geprüft.

## 0.1.0-beta.104

- **Gespräch mit der KI am Telefon (Auftrag des Nutzers 12.12.2026: „baue das live-gespräch am telefon mit der ki, wenn kein slot frei,
  dann weiter im workflow wie jetzt“; keine Entwürfe gezeigt).** Einstellungen → KI → „Gespräch mit der KI am Telefon“ (nur Admin, Vorgabe
  aus). Braucht den einfachen Telefonablauf, einen KI-Anbieter der Basis für die Antworten und einen mit Modell für Aufnahmen
  (Sprache → Text) sowie eine eingerichtete Sprachausgabe.
  - Ablauf: Die Begrüßung der Praxis läuft wie bisher; währenddessen prüft die Anlage, ob ein Platz frei ist und die KI antwortet.
    Wenn ja, fragt die KI nach dem Anliegen, hört zu, fragt höchstens einige Male nach und fasst zusammen. Danach fragen feste Ansagen
    nach Name, Geburtsdatum und Rückrufnummer (wie im einfachen Ablauf) – **diese Angaben gehen nie an die KI**.
  - **Kein Platz frei, KI nicht bereit oder Fehler:** weiter wie bisher (Tastenmenü bzw. Aufnahme des Anliegens). Jede Taste führt
    jederzeit ins Tastenmenü. Fällt die KI mitten im Gespräch aus, wird das Gesagte als Aufnahme zum Anliegen.
  - Plätze = „Gleichzeitige Anfragen“ der gewählten KI-Anbieter (Basis beta.295); bei einem Platz führt die Anlage ein Gespräch zur Zeit.
  - Wann: immer, nur wenn die Praxis geschlossen ist oder nur wenn geöffnet ist. Runden (3–12, Vorgabe 8), eigene Zusatzanweisung,
    Texte der festen Ansagen änderbar. Erkennt die KI einen Notfall, folgt die Ansage mit der 112 und das Anliegen ist markiert.
  - Das Anliegen erscheint wie gewohnt (Rezept/Überweisung, Termin oder „Anliegen“) mit dem Vermerk „KI-Gespräch“, der Zusammenfassung,
    dem Wortlaut und der Aufnahme des Anrufers. Welche KI gearbeitet hat, steht nirgends.
  - Externe Dienste (KI-Anbieter außerhalb der Praxis, Google-Stimme) nur nach Zustimmung im Modul; ein neues Ziel braucht eine neue.
  - Technik: `lib/kzf_live.py` (Unterklasse-Haken in `kzf_einfach.py`, Kienzlefon unverändert), `src/Live.php`, `<daten>/live.json`,
    feste Ansagen `kienzlefon/live/*.ulaw` (von `einfach-erzeugen`), eilige KI-Aufträge `eil-…`; der Asterisk-Dienst darf in den
    KI-Auftragsordner schreiben (nach dem Update einmal `install.sh` bzw. Update über die Oberfläche).
  - Tests `tests/test_live.py` (echter KI-Verteiler der Basis mit nachgestelltem Anbieter, nachgestellter Kanal) und `tests/live.php`.
  - **Nicht geprüft:** echter Anruf, echter KI-Server, echte Sprachausgabe, VM. Je Antwort entstehen einige Sekunden Pause
    (Sprache → Text, Antwort, Stimme). Anweisung an die KI und Datenschutztext nicht fachlich bzw. rechtlich geprüft.

## 0.1.0-beta.103

- **Übergangsregel entfernt (Basis 0.22.0-beta.292, Auftrag des Nutzers 12.12.2026):** `anlage.ami_secret` schreibt den Benutzernamen der
  `ami*.json` nicht mehr nach (das war nur für den Umzug der Namen nötig).

## 0.1.0-beta.102

- **Interne Namen umgezogen (Basis 0.22.0-beta.289):** Systembenutzer heißt jetzt `ph-telefon` (vorher `ks-telefon`), Datenordner `/var/lib/praxisherz/telefon`, Dienste `praxisherz-telefon-…`, Programm unter `/opt/praxisherz/telefon`, Kopfzeilen und Umgebungswerte der Basis `X-Praxisherz-…`/`PRAXISHERZ_…`, Modulhilfe `PraxisherzModul` (core_api 8). Bestehende Installationen zieht der Installer der Basis um (`sudo bash installer/install.sh`); Daten und Einstellungen bleiben. Nur mit Tests geprüft, nicht auf der VM. AMI-Zugänge heißen `praxisherz-web|-fax|-ereignisse` (die Zugangsdateien `ami*.json` bekommen beim Anwenden den neuen Namen, das Geheimnis bleibt); Wählplan-Kontexte `kfx-…`, die Hilfen `kzf_…` und die mitgenutzte Bibliothek Kienzlefon (MIT, eigener Ordner) behalten ihre Namen. Beispiel-Hostnamen in Tests heißen `praxisherz.example.org`.

## 0.1.0-beta.101

- **Gefaxt wird jetzt im Modul Dokumente** (ab Dokumente 0.1.0-beta.4); das Modul Fax entfällt. Der Austauschordner heißt
  `dokumente_telefon` (vorher `fax_telefon`), das Format ist gleich geblieben (`docs/AUSTAUSCH-FAX.md`). Faxe, die beim Update gerade im
  alten Ordner warteten, werden nicht mehr gesendet. Texte der Oberfläche nennen „Dokumente“. Nur mit Tests geprüft.

## 0.1.0-beta.100

- **Faxversand neu geschrieben (eigener Code von Praxisherz):** Der Dienst für ausgehende Faxe, die Auswertung des Ergebnisses und die
  Kopfzeile stammen nicht mehr aus Kienzlefax. Neu: `lib/kfx/faxdienst.py`; entfernt: der übernommene Worker, das AGI-Skript und das
  Kopfzeilen-Skript. Der Wählplan für Fax (senden und empfangen) ist neu; die Anlage meldet jeden Schritt als Ereignis an den Dienst,
  statt Dateien zu schreiben. Die Pakete `python3-reportlab` und `python3-pypdf` braucht das Modul nicht mehr.
- **Faxe kommen zuverlässiger an (Meldung: Senden schlug oft fehl):**
  - Der Jitterpuffer ist bei Faxen aus; er hat die Faxtöne verfälschen können.
  - Scheitert die Übertragung, obwohl die Gegenstelle abgenommen hat, folgt der nächste Versuch vorsichtiger: erst langsamer (7200 statt
    9600 bit/s), dann ohne Fehlerkorrektur, zuletzt mit 4800 bit/s. Bis zu vier Übertragungsversuche.
  - Besetzt: bis zu sechs Versuche im Abstand von drei Minuten; nimmt niemand ab: drei Versuche im Abstand von fünf Minuten. Sind alle
    Leitungen der Praxis belegt, wartet das Fax, ohne einen Versuch zu verbrauchen.
  - Neu einstellbar an der Faxleitung (Einstellungen → Rufnummern): „Faxe über T.38 übertragen“. Vorgabe aus; nur einschalten, wenn der
    Telefonanbieter T.38 anbietet.
- **Der Bericht zeigt jeden Versuch** mit Uhrzeit, Ergebnis, Einstellung und der Meldung der Gegenstelle – daran lässt sich sehen, woran
  ein Fax scheitert.
- Ein durch einen Neustart unterbrochenes Fax wird nie von selbst noch einmal gesendet (kein doppeltes Fax), sondern steht als
  Fehlerbericht „durch Neustart unterbrochen“ zum erneuten Senden bereit.
- Empfang: Was angekommen ist, wird auch dann abgelegt, wenn die Gegenstelle mittendrin auflegt.
- Die Anzeige „Seite x von y“ während des Sendens entfällt vorerst (es steht nur die Seitenzahl da).
- Mit echtem Asterisk in einer Schleife geprüft (Fax an sich selbst), die Wiederholungen mit nachgestellter Anlage. **Nicht mit echter
  Leitung, echtem Faxgerät oder T.38, nicht auf der VM.** Ob die Faxe damit beim Nutzer besser durchgehen, ist offen.

## 0.1.0-beta.99

- **Die KI kommt jetzt aus der Basis** (ab Basis 0.22.0-beta.281, Einrichtung → Verbindungen → KI-Anbieter) **und ist je Aufgabe wählbar:**
  unter Einstellungen → KI-Zusammenfassung getrennt für „Anliegen zusammenfassen“ und „Aufnahmen in Text umwandeln“, zum Beispiel
  Zusammenfassen auf dem eigenen Server und Umwandeln bei einem externen Anbieter. Adresse und Schlüssel liegen nicht mehr im Modul.
- **Nach dem Update neu einstellen:** Die frühere KI-Einstellung (Anbieter und Schlüssel im Modul) gilt nicht mehr; die KI bleibt aus, bis
  in der Basis ein Anbieter angelegt und hier gewählt ist. Der Schlüssel muss in der Basis neu eingetragen werden.
- Externe Anbieter weiter nur mit Zustimmung zu den Datenschutz-Hinweisen (je Anbieter; ein weiterer externer Anbieter = neue Zustimmung).
  Hinaus geht wie bisher nur das Anliegen, nie Name, Geburtsdatum oder Nummern.
- Die Meldung an das Modul Dokumente (Vorrang beim KI-Server) entfällt; die Reihenfolge regelt die Basis. Knöpfe „Mit KI …“ warten auf den
  Dienst der Basis und können ein bis zwei Sekunden länger brauchen.
- Nur mit Tests und nachgestelltem Anbieter geprüft; nicht auf der VM, nicht mit echtem KI-Dienst.

## 0.1.0-beta.98

- **Vorrang vor dem neuen Modul „Dokumente“ beim KI-Server im Praxisnetz:** Arbeitet das Telefon mit einem eigenen KI-Server und ist das Modul
  Dokumente installiert, meldet der Dienst für die automatische KI dorthin, wie viele Anliegen noch auf die KI warten (nur diese Zahl und
  die Uhrzeit). Der Posteingang lässt dem Telefon dann den Vortritt. Bei einem externen Dienst oder ohne das Modul geschieht nichts.
- Die automatische KI sammelt erst, was ansteht, und bearbeitet dann wie bisher höchstens vier Anfragen je Lauf.
- Nur mit Tests geprüft, nicht mit echtem KI-Server und nicht auf der VM.

## 0.1.0-beta.97

- Aufgeräumt, ohne Änderung für Anwender: `src/Ansicht.php` (über 2000 Zeilen) aufgeteilt – Einstellungen und Sprachablauf stehen in
  `src/EinstAnsicht.php`, das Telefonbuch in `src/BuchAnsicht.php`, die Statistik in `src/StatistikAnsicht.php`; Rahmen und Formularbausteine
  bleiben in `Ansicht` und werden geerbt. Mit den Tests des Moduls und den Browser-Tests geprüft.

## 0.1.0-beta.96

- Startseite bei schmalem Fenster: Die drei Spalten gibt es erst ab etwa 1560 px Breite (vorher wurde die Mitte zu schmal, die KI-Zusammenfassung
  überdeckte Text); darunter stehen Wählen, Warteschlange und Telefone oben. Neben Liste und Seitenspalte steht die KI-Zusammenfassung über den
  Aufnahmen statt daneben. Nur in der Vorschau (Chromium) geprüft.
- README mit neuem Bild „Tasten und Kurzwahlen“; Bilder der Startseite, Rufgruppen und Einstellungen neu erzeugt.

## 0.1.0-beta.95

- **Rufgruppen folgen der Person (Auftrag des Nutzers 11.12.2026):** Rufgruppen → „Meine Rufgruppen folgen mir“: Jede Person mit dem Recht für
  die Rufgruppen wählt, in welchen Gruppen (Normal, ROT) ihr Telefon klingeln soll. Meldet sie sich an einem Arbeitsplatz an, klingelt dessen
  Telefon in diesen Gruppen; wechselt sie den Platz oder meldet sich ab, wird das vorige Telefon wieder abgemeldet – außer es ist ein
  Standard-Telefon der Gruppe oder dort sitzt noch jemand mit demselben Wunsch. Geschaltet wird, sobald nach der Anmeldung eine Seite geöffnet ist.
- **Weitere Tasten für Snom-Telefone:** „Bitte nicht stören an/aus“ (Lampe an = Ruhe; interne Anrufer hören „besetzt“, das Telefon ist an der
  Warteschlange abgemeldet), „Rufumleitung an/aus“ mit festem Ziel (nur interne Anrufe; Anrufe aus der Warteschlange werden nicht umgeleitet),
  „Klingelnden Anruf heranholen“ (auch als Nummer `*8`), „Parkplatz 701–704“ (Gespräch an 700 weiterleiten parkt es, die Lampe des Parkplatzes
  leuchtet, ein Druck holt es; nach 3 Minuten klingelt es wieder beim Parkenden). Parken gibt es nur, wenn kein Telefon 700–704 heißt.
- Mit Tests und echtem Asterisk 20 geprüft (Lampen, Umschalten, Parken und Zurückholen über nachgestellte Anrufe). **Nicht mit echtem Telefon**
  (Weiterleiten an 700, Heranholen, Schreibweise der Tasten), nicht auf der VM.

## 0.1.0-beta.94

- **Einheitlich bedienen (Durchsicht, Auftrag des Nutzers 11.12.2026):** Zeitraum der Statistik als `nav.unter-reiter` der Basis (eigene `tf-reiter`-Stile entfallen); Zeiten in Listen „heute 14:30“ / „gestern 14:30“ / „03.12. 14:30“ wie in allen Modulen (`kurzzeit`); Meldungen `p.notice`/`p.error` wie die Basis (`p.ok`/`p.fehler` entfallen); Hinweise aus Skripten: Fehler bleiben stehen (`role="alert"`); Rückfragen: „Offene Gespräche beenden“ als `data-frage` (kein Löschen), Wartemusik mit kurzer Frage und Erklärung im `title`; Platzhalter der Suchfelder nach dem Muster „… suchen“. Nicht auf der VM.

## 0.1.0-beta.93

- **Abmeldung von der Warteschlange bleibt (Auftrag des Nutzers 11.12.2026):** Wer sein Telefon mit der Taste oder im Browser abmeldet, bleibt
  abgemeldet – auch nach einem Neustart der Telefonanlage und nach einem Wechsel der Rufgruppe. Der Dienst der Anrufstatistik merkt die
  abgemeldeten Telefone (nur die Nebenstellen, Datei `warteschlange-ab.json`) und meldet sie wieder ab, sobald die Anlage sie anmeldet; sein
  Zugang zur Anlage darf dafür die Warteschlange schalten, sonst weiter nichts.
- **Beim Abmelden am PC (Einstellung, Vorgabe aus):** Einstellungen → Kanäle und Warteschlange → „Telefon des Arbeitsplatzes von der
  Warteschlange abmelden“. Bei „Abmelden“, „Benutzer wechseln“ und „Gehen stempeln und abmelden“ klingelt das Telefon der Person bei Anrufen
  von außen nicht mehr. Meldet sich an dem Telefon wieder jemand mit dem Recht an, ist es von selbst wieder angemeldet (nicht, wenn es von Hand
  abgemeldet wurde). Stempeln im Modul Personal oder am Terminal meldet das Telefon nicht ab. Braucht Basis 0.22.0-beta.267.
- Geprüft mit Tests und echtem Asterisk 20 (merken, wieder abmelden, Lampe). Nicht mit echtem Telefon, der Ablauf beim Abmelden nicht im Browser,
  nicht auf der VM.

## 0.1.0-beta.92

- **Startseite neu (Wahl des Nutzers 11.12.2026: Entwurf B mit den Reitern aus A):** drei Spalten – links die Anliegen, in der Mitte das gewählte
  Anliegen, rechts „Telefon jetzt“ (Nummer wählen, mein Telefon, wer wartet, wer telefoniert, Zahlen von heute). Die eigene Seite „Anrufe“ steht
  dadurch nicht mehr im Kopf (mit Startseite); „Statistik“ ist ein eigener Knopf. Im Anliegen steht der Patient oben, die nächsten Schritte sind
  Reiter: In die Akte, Antwort per SMS, Rücksprache, Kommentare.
- **Tasten der Snom-Telefone (Wunsch des Nutzers):** Einstellungen → Tasten und Kurzwahlen. Je Taste: Lampe (BLF) einer Nebenstelle (zeigt frei,
  klingelt, besetzt; Druck ruft an), Kurzwahl oder „Warteschlange an/ab“. Eine Liste für alle Telefone, auf Wunsch eine eigene je Telefon
  (höchstens 24 Tasten). Die Anlage meldet dafür den Zustand jeder Nebenstelle (Hinweise im Wählplan, `allow_subscribe`, Module
  `res_pjsip_exten_state` samt Zubehör).
- **Warteschlange an/ab (Wunsch des Nutzers):** Eine Taste meldet das Telefon von der Warteschlange ab und wieder an (Nummer `*40`); ihre Lampe
  leuchtet, solange es abgemeldet ist. Dasselbe im Browser: Wer das neue Recht „eigenes Telefon an der Warteschlange an- und abmelden“ hat, sieht
  auf der Startseite und unter „Anrufe“ den Zustand seines Telefons (das Telefon des Arbeitsplatzes geht vor) mit Knopf „Abmelden“/„Anmelden“.
  Abgemeldet klingelt das Telefon bei Anrufen von außen nicht; interne Anrufe und Wählen gehen weiter. Nach einem Neustart der Anlage sind alle
  wieder angemeldet. Mit eingeschalteten Rufgruppen meldet ein Wechsel der Rufgruppe das Telefon ebenfalls wieder an.
- **Firmware zentral (Wunsch des Nutzers):** Einstellungen → Einrichtung der Telefone: je Modell (z. B. D735) eine Firmware-Datei hochladen
  (bis 300 MB, in Teilen, mit SHA-256-Anzeige). Telefone mit eingetragenem Modell bekommen die Adresse mit der automatischen Einrichtung und
  laden die Datei vom Praxisserver (nur mit dem Schlüssel der Einrichtung). Die Datei liegt nur im Datenordner des Moduls.
- Geprüft mit Tests, echtem Asterisk 20 (Module laden, Lampe der Warteschlangen-Taste wechselt) und in der Vorschau. **Nicht mit einem echten
  Snom-Telefon geprüft:** Schreibweise der Tasten und der Firmware-Angabe in der Einstellungsdatei stammt aus der Beschreibung des Herstellers,
  die Erkennung des eigenen Telefons beim Druck auf die Taste (`CHANNEL(endpoint)`) lief nicht mit echtem Telefon. Nicht auf der VM.

## 0.1.0-beta.91

- **Patientenwahl (Wahl des Nutzers 11.12.2026: Entwurf A):** Neue Abfrage `GET /telefon/patienten/wahl?q=` (Recht „im Telefonbuch suchen“) für die gemeinsame Patientenwahl der anderen Module: nur Patienten, nur Patientennummer, Namen und Geburtsdatum (nie Telefonnummern), jedes Wort muss passen (Name, TT.MM.JJJJ oder Patientennummer, auch mit führenden Nullen), höchstens 10 Treffer.
- **SMS an Patienten ohne Aufruf aus T2med:** Patient aus dem Telefonbuch oder von Hand wählen; mit Patientennummer bietet die Seite dessen Handynummern aus dem Telefonbuch an (`Verzeichnis::nachPatientennummer`, ohne Akteneintrag).
- Mit Tests und in der Modul-Vorschau (Chromium, erfundene Daten) geprüft; nicht mit echtem T2med, nicht auf der VM.

## 0.1.0-beta.90

- **Schneller (Frage des Nutzers 11.12.2026):** CSS und Skripte kommen über den gemeinsamen Baustein `KienzleDatei` der Basis (core_api 6, Basis ab 0.22.0-beta.263): Mit Prüfsumme in der Adresse behält der Browser sie ein Jahr (ändert sich die Datei, ändert sich die Adresse), sonst eine Stunde und danach nur Nachfrage per ETag (Antwort 304 ohne Inhalt); Text kommt gepackt. Die Dateien liefert das Modul jetzt vor jeder anderen Arbeit aus (vorher erst nach Rechten, Datenbank und Vorbereitung der Seite).
- Braucht Basis 0.22.0-beta.263 oder neuer. Den größten Teil der Wartezeit behebt die Basis selbst (Anmeldeprüfung je Anfrage). Nicht auf der VM gemessen.

## 0.1.0-beta.89

- **Sicherer (Auftrag des Nutzers 11.12.2026, vierte Durchsicht):** Schreibende Anfragen nur von Seiten dieses Servers; Live-Leiste (`/telefon/leiste`) nur mit dem Recht für die Anliegen; Fehler der Patientensuche erscheinen als Meldung; Textfeld des Akteneintrags mit Beschriftung für Bildschirmleser. Die Abfrage neuer Anliegen mit Ton läuft wie gewünscht auch im Hintergrund-Tab weiter (nur Kommentar).
- **Einheitlicher (Auftrag des Nutzers 11.12.2026, dritte Durchsicht):** Knopf „Akte in T2med öffnen“ überall gleich; Akteneintrag heißt überall „In die Akte schreiben“ (Überschrift „Akteneintrag“).
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.88

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026, Durchsicht auf Inkonsistenzen):** „Wartemusik löschen“ mit Löschrückfrage am Knopf; Leerzustand der Anliegenliste als `p.leerstand`.
- Nur mit Tests, nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.87

- **Einstellbar, wo der Patient aus T2med gemerkt wird (Wunsch des Nutzers):** Telefon → Einstellungen → Antworttexte, Feld „Patient aus T2med merken“ (nur Admins): „je Arbeitsplatz (Browser)“ (Vorgabe, wie bisher) oder „je Benutzer“ (gilt an allen PCs derselben Person, Marke `patient-je-benutzer.an` im Ordner `akte`, `Akte::merken|merkenSetzen`). Beim Umstellen ist ein schon gemerkter Patient nicht mehr gewählt und muss einmal neu aus T2med aufgerufen werden. Nicht im Browser, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.86

- **Patient gilt nur an diesem Arbeitsplatz und im Tab für alle Module (Wunsch des Nutzers):** Der Patient aus T2med („Akteneintrag aus Telefon“, „SMS an Patienten“) gilt nicht mehr je Person, sondern je Browser (Cookie `tf_platz`, `Akte::$platz`): Öffnet dieselbe Person an einem anderen Browser einen anderen Patienten, bleibt hier der eigene. Teilnahme an der Übergabe im Tab: `/patient-uebergabe` (`Akte::uebergeben`, nur der gerade gemerkte Kontext), `/uebergabe-einloesen` (`Akte::ausUebergabe`), `/patient-vergessen`; `app.js` übernimmt beim Öffnen den Patienten des Tabs (Seite lädt neu), „Patienten aus T2med vergessen“ nimmt ihn überall heraus. Austauschordner mit Kasse, Signatur, Sono, Fragebogen. Braucht Basis 0.22.0-beta.257. Nicht im Browser mit allen Modulen, nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.85

- **Weniger Klicks (Auftrag des Nutzers 11.12.2026: unnötige Klicks entfernen):** Akteneintrag mit Haken „Danach als erledigt markieren“ (vorgewählt) – „In die Akte schreiben und erledigt“
  in einem Schritt, die Vorschau zeigt schon die Zeile „Erledigt von …“. Bei bekannter Handynummer ist der SMS-Bereich am Anliegen gleich offen.
- **Akteneintrag ohne Aufruf aus T2med (Einstellung unter Antworttexte, nur Admin, Vorgabe aus):** Passt genau ein Patient aus dem Telefonbuch
  sicher zum Anliegen (Nummer und Geburtsdatum), schreibt „In die Akte“ über den Gerätezugang der Basis (`KienzleFhir::kontextOhneAkte`,
  Verbindung `t2med_geraet`) ohne Starter aus der Akte. `Akte::ohneAkteAn|ohneAkteSetzen|ohneAkteTreffer|schreibenOhneAkte`, Marke `<daten>/akte/ohne-akte.an`.
  Erst einschalten, wenn T2med den Zugang freigegeben hat (Anlage 2). Braucht Basis 0.22.0-beta.256.
- Nicht gegen echtes T2med, nicht mit echtem Anruf, nicht auf der VM geprüft.

## 0.1.0-beta.84

- **Einheitliches Design (Auftrag des Nutzers 11.12.2026):** SMS an Patienten: Patient aus T2med in der Patientenkarte der Basis oben über der Seite
  (rotes Herz, Klick öffnet die Akte, Mülltonne = Patient vergessen; vorher kleine Marke in einer Karte). Akteneintrag im Anliegen: der in T2med geöffnete
  Patient ebenfalls als Patientenkarte („passt“ bzw. „passt nicht zu diesem Anliegen“). Seitenkopf mit höchstens fünf Knöpfen: „Statistik“ ist jetzt ein
  Reiter unter „Anrufe“ (`Ansicht::ANRUFE`). core_api 5, braucht Basis 0.22.0-beta.255. Nur mit den Tests geprüft, nicht im Browser mit echten Daten, nicht auf der VM.

## 0.1.0-beta.83

- **Schneller Aufruf aus T2med (Wunsch des Nutzers, wie Kasse, Signatur, Sono und Fragebogen):** „Akteneintrag aus Telefon“ und „SMS an Patienten“ antworten dem Starter sofort, der Browser öffnet direkt `/telefon/#launch=…&m=telefon` (ohne Umweg über die Startseite), der Patient wird erst danach aus T2med gelesen (`Akte::nachDerAntwort`, Patient bzw. Fehler in der verschlüsselten Startdatei). Das Einlösen wartet bis `Akte::LADEN_SEKUNDEN` = 25 s und fragt T2med nicht noch einmal; Startdateien von vor dem Update funktionieren weiter. Der Browser liest den Code auch nach der Anmeldung (`kienzle-launch` im Tab). Auch der (ausgesetzte) Aufruf des Telefonverzeichnisses geht direkt ins Modul. Nicht gegen echtes T2med, nicht auf der VM geprüft.

## 0.1.0-beta.82

- Nach außen sichtbare Namen ohne „Kienzle“: Die Telefonanlage meldet sich beim SIP-Anbieter als `Praxisherz` (vorher `KienzleSuite`, wirkt nach dem nächsten Anwenden der Anlage), die Kennung gegenüber T2med heißt `praxisherz-telefon`. Kienzlefon selbst bleibt unverändert. Wunsch des Nutzers 11.12.2026. Nicht gegen echtes T2med bzw. den echten SIP-Anbieter geprüft.

## 0.1.0-beta.81

- **Neue Ansicht der Anliegen (Entwurf B, Wahl des Nutzers 10.12.2026):** links je Angabe eine Kachel mit erkanntem Text und – bei einer Aufnahme – Abspielknopf
  und Lautstärkekurve; ein Klick in die Kurve springt an die Stelle (auch Ziehen), es spielt immer nur eine Aufnahme. Rechts die KI-Zusammenfassung; ist das
  Anliegen dringend, ist der Kasten rot. Kein Aufklappen mehr für Aufnahmen. Die Aufnahmen werden in Teilen ausgeliefert (Range), damit das Springen geht.
  Den Text der KI zeigt die Kachel der jeweiligen Aufnahme; KI-Kommentare stehen nicht mehr doppelt bei den Kommentaren.
- **Akteneintrag zum Auswählen:** KI-Zusammenfassung, Transkription und „Erledigt, von wem und wann“ an- und abwählbar, Vorschau zum Ändern; „Erledigt“
  merkt jetzt Person und Zeit. Auch erledigte Anliegen lassen sich noch in die Akte schreiben. Name, Geburtsdatum und Nummern stehen nie im Eintrag.
- **Name in einer Aufnahme:** Der einfache Ablauf fragt „Bitte nennen Sie Ihren Vor- und Nachnamen.“ statt zweimal; das letzte Wort gilt als Nachname
  (Doppelnamen ohne Bindestrich werden dabei falsch geteilt – bitte im Telefonbuch prüfen). Eigene Texte für Vor- und Nachname entfallen; die Ansage wird
  nach dem Update neu erzeugt. Ältere Anliegen bleiben wie sie sind.
- Nur in der Vorschau mit erfundenem Ton geprüft; nicht mit echtem Anruf, Whisper, T2med oder auf der VM.

## 0.1.0-beta.80

- **Kein Name der KI am Anliegen** (Wunsch des Nutzers 10.12.2026): KI-Zusammenfassung und KI-Text stehen nur noch mit „KI“ statt „KI (Modell)“ bei den
  Kommentaren (auch bereits vorhandene), der Hinweis unter dem Knopf nennt den Anbieter nicht mehr. Die Einstellungen zeigen Anbieter und Modell weiter.

## 0.1.0-beta.79

- **KI-Zusammenfassung bei OpenAI über „Responses“** (Fehler vom Nutzer gemeldet 10.12.2026: „HTTP 401 … Missing scopes: model.request“ beim Zusammenfassen,
  das Umwandeln in Text ging mit demselben Schlüssel): Bei OpenAI fragt das Modul jetzt `/v1/responses` statt `/v1/chat/completions` (mit `store: false`).
  IONOS und ein eigener KI-Server bleiben bei Chat completions. Nicht gegen das echte OpenAI geprüft (aus der Sitzung gesperrt), nur mit nachgestellter Antwort.
- **Automatisch an die KI** (Wunsch des Nutzers): unter Einstellungen → KI-Zusammenfassung „Automatisch an die KI senden“ – nur auf Knopfdruck (Vorgabe),
  zusammenfassen, in Text umwandeln oder beides. Neuer Dienst `kienzle-telefon-ki.timer` (jede Minute; startet nur, wenn die Einstellung an ist) nimmt
  nur Anliegen ab dem Einschalten, je Anliegen und Art einmal; bei Fehlern bis zu drei Versuche im Abstand von fünf Minuten, danach bleibt der Knopf.
  Ins Protokoll gehen nur Zahlen. Nicht auf der VM geprüft.

## 0.1.0-beta.78

- **Sicherheitsupdates für Kokoro** (GitHub-Sicherheitshinweise, Auftrag des Nutzers 10.12.2026): Paketliste `lib/kokoro/requirements-cpu.lock.txt`
  mit torch 2.15.0+cpu (vorher 2.8.0), transformers 5.27.0 (vorher 4.57.6), huggingface-hub 2.6.0, tokenizers 0.23.3, filelock 4.4.2, hf-xet 1.8.2;
  neu als Abhängigkeiten von transformers 5: httpcore2, httpx2, kernels, tomlkit, truststore. Kokoro nutzt aus transformers nur `AlbertModel`/`AlbertConfig`
  und lädt mit `weights_only=True`. Geprüft in der Sitzung (Python 3.13): Auflösung ohne Konflikte (`pip check`), Kokoro-Modell mit zufälligen Gewichten
  speichern, laden und rechnen, deutsche Lautschrift (misaki, `lang_code="d"`). **Nicht mit dem echten Modell** (Hugging Face aus der Sitzung gesperrt),
  nicht mit der CPU-Fassung von torch (Paketquelle von PyTorch gesperrt; geprüft mit derselben Version von PyPI), nicht auf der VM. Bereits eingerichtetes
  Kokoro behält seine Pakete; neu einrichten (Kokoro entfernen und wieder einrichten) holt die neuen.
- Die Warnungen zu `kienzlefon/scripts/kokoro/requirements-cpu.lock.txt` betreffen die unveränderte Datei von Kienzlefon, die nicht benutzt wird.

## 0.1.0-beta.77

- **Mit KI in Text umwandeln** (Wunsch des Nutzers 10.12.2026): Knopf am Anliegen, sobald die KI eingeschaltet und ein Modell für die Umwandlung in Text
  eingetragen ist. Wandelt die Aufnahmen des Anliegens über den eingestellten KI-Dienst (`/audio/transcriptions`) in Text um, unabhängig von Whisper;
  Ergebnis verschlüsselt als Kommentar „KI-Text“ (`Ki::inText`, Aktion `vorgang-ki-text`, Recht `vorgaenge`). Nur Aufnahmen der Anliegenfelder gehen
  hinaus, nie die Aufnahmen von Name oder Geburtsdatum. Whisper bleibt für die Annahme der Anrufe nötig. Keine Entwürfe gezeigt.
- **Ohne Whisper** (Wunsch des Nutzers 10.12.2026, Einstellungen → Aufnahme, nur Admin): Anliegen werden auch ohne Whisper angenommen. Der Worker läuft
  dann ohne Sprachmodell (`kzf_anpassung.OhneUmwandlung`, Marke `<daten>/whisper/ohne.json`, Aktion `ohne-whisper`), legt jedes Anliegen mit seinen
  Aufnahmen ab und schreibt statt Text „(Aufnahme anhören)“; Text gibt es über „Mit KI in Text umwandeln“. Wechsel der Wahl startet den Worker neu
  (`wahl_beobachten`, Exit 75). Dienst `kienzle-telefon-whisper` startet bei `bereit.json` **oder** `ohne.json` (Bedingungen mit „|“). Namen bleiben ohne
  Whisper nur als Aufnahme (gehen nie an einen KI-Dienst). Piper erkennt keine Sprache (nur Sprachausgabe).
- Nicht gegen OpenAI, IONOS oder einen echten KI-Server geprüft (nachgestellt), nicht mit echtem Anruf, systemd des Servers oder auf der VM.

## 0.1.0-beta.76

- **Einfacher Telefonablauf** (Wunsch des Nutzers, Vorgabe für alle): 1 = Rezept oder Überweisung, 2 = Terminwunsch, 3 = Warteschlange der Praxis
  (nur zu Telefonzeiten), 9 = medizinisches Fachpersonal. 1 und 2 gehen auch bei geschlossener Praxis. Bekannte Nummer im Telefonbuch: nur Vor- und
  Nachname; unbekannte Nummer: zusätzlich das Geburtsdatum; ohne übertragene Nummer eine Rückrufnummer; danach das Anliegen als eine Aufnahme. Es steht
  wie bisher unter „Anliegen“ (Art „Rezept/Überweisung“ bzw. „Termin“) mit Tonaufnahme; Whisper wandelt im Hintergrund in Text um.
  Ablauf `lib/kzf_einfach.py` (Unterklasse des IVR von Kienzlefon; Kienzlefon selbst unverändert), Start über `lib/kzf-bin/kienzlefon-agi`; solange die
  Ansagen fehlen, läuft das bisherige Menü.
- **Praxis geschlossen:** Ansage mit Vertretungspraxis bzw. Bereitschaftsdienst aus Praxis → Öffnungszeiten (mit Telefonnummer) und wann die Praxis
  wieder öffnet; vorab erzeugt je Zeitabschnitt für acht Tage (`lib/einfach-erzeugen`, beim Auftrag „Ansagen erzeugen“, nach Änderungen der Zeiten
  und täglich).
- **Grafisch einstellbar** unter Sprachablauf: Kette „geöffnet“/„geschlossen“ mit Bausteinen (Tasten, Rezept, Termin, Name und Geburtsdatum,
  Praxis, Vertretung und Wiederöffnung mit Vorschau der nächsten Ansagen); Umschalter „einfach/ausführlich“ (`src/Einfach.php`, Aktion
  `einfach-speichern`, Recht `sprachmenue`). Keine Entwürfe gezeigt.
- **KI-Zusammenfassung** (freiwillig, Einstellungen → KI-Zusammenfassung, nur Admin; `src/Ki.php`): eigener KI-Server mit OpenAI-kompatibler
  Schnittstelle (z. B. Ollama, LM Studio), IONOS AI Model Hub (Rechenzentrum in Deutschland, Wunsch des Nutzers) oder OpenAI; Modell, Umwandlung der Aufnahme (Whisper hier oder beim Dienst) und Anweisung (Prompt)
  einstellbar. Knopf „Mit KI zusammenfassen“ am Anliegen; gesendet werden nur die Angaben zum Anliegen (Medikamente, Fachrichtung, Grund, Anliegen bzw.
  deren Aufnahmen), nie Name, Geburtsdatum oder Nummern. Ergebnis verschlüsselt als Kommentar „KI-Zusammenfassung“. Schlüssel verschlüsselt gespeichert.
- **Datenschutz-Warnung:** Ein externer Dienst (OpenAI oder Server außerhalb des Praxisnetzes) lässt sich erst speichern, wenn die Hinweise bestätigt
  sind (Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO, Rechtsgrundlage nach Art. 9 DSGVO, Schweigepflicht § 203 StGB, Information der Patienten,
  Datenschutz-Folgenabschätzung); Name und Zeit der Bestätigung werden vermerkt, ein neues Ziel verlangt eine neue Bestätigung. Nicht rechtlich geprüft.
- **Google-Stimme wählen und anhören** (Einstellungen → Sprachmenü und Stimme → Google): Auswahl aller 30 deutschen Chirp3-HD-Stimmen (weiblich/männlich,
  Vorgabe Enceladus; eine früher eingetragene andere Stimme bleibt wählbar), Knopf „Anhören“ spielt einen festen Beispielsatz (`src/Stimmprobe.php`,
  Route `/telefon/stimmprobe`, nur Admin; an Google geht nur dieser Satz, Proben zwischengespeichert in `<daten>/stimmproben/`). Nach einem Wechsel von
  Stimme oder Tempo werden die Ansagen von selbst neu erzeugt, wenn Google sie spricht. Keine Entwürfe gezeigt.
- Nicht mit echtem Asterisk-Anruf, nicht auf der VM, nicht gegen OpenAI, IONOS, Google oder einen echten KI-Server geprüft (nur nachgestellt).

## 0.1.0-beta.75

- **Online-Anfragen mit mehreren Anliegen** (zusammen mit Homepage beta.25): Vorschlag für den Akteneintrag nennt jedes Anliegen der Karte
  („1. Rezept (…). 2. Überweisung (…)“), die Platzhalter {{medikamente}} und {{fachrichtung}} der Antworttexte nehmen die Angaben aller Anliegen.
  Die Karte „Mehrere Anliegen“ mit Haken je Anliegen gab es schon. Nicht auf der VM geprüft.

## 0.1.0-beta.74

- Nur Dokumentation: `kienzlefon/HERKUNFT.md` vermerkt, dass die Anbindung an die Projekte von Thomas Kienzle seit dem 08.12.2026 beendet ist (kein Nachziehen aus seinem Repository mehr); Urheber- und Lizenzhinweise bleiben. Kein Verhalten geändert.

## 0.1.0-beta.73

- **T2med-Zugriff über die Basis:** Für die Praxis ändert sich nichts Sichtbares; Anfragen, Prüfung des Zertifikats und Fehlermeldungen kommen jetzt aus der Basis (`\KienzleFhir`). Braucht Basis 0.22.0-beta.211 oder neuer (`core_api = "4"`); eine ältere Basis lehnt das Modul ab, also zuerst die Basis aktualisieren. Nicht gegen echtes T2med und nicht auf der VM geprüft.

## 0.1.0-beta.72

- **Gleichzeitige Änderungen an einem Anliegen gehen nicht mehr verloren** (Kommentar, Übernehmen, Erledigen, Rücksprache); dasselbe gilt für „Mein Telefon“.
- **Weniger Last:** Der Zustand der Anlage wird für alle offenen Plätze gemeinsam nur noch alle paar Sekunden abgefragt. Die Leiste auf der Startseite
  kann dadurch bis zu etwa 8 Sekunden hinter der Anlage liegen; nach einer Änderung an der Anlage ist die Anzeige sofort frisch.
- **Datensparsamkeit:** Das Wahlprotokoll der Anlage (gewählte Rufnummern) und das Protokoll der Ansagen-Bedienung werden täglich gekürzt:
  Einträge älter als 30 Tage werden gelöscht, mehr als 20 000 Zeilen bleiben nie stehen.
- Nicht mit echter Anlage und nicht auf der VM geprüft.

## 0.1.0-beta.71

- **Sicherheit: Sperren beim Wählen wirken jetzt.** Mit Sprachmenü galt bisher eine Beispiel-Ortsvorwahl, und die Sperren für Ausland und
  teure Sondernummern (0900, 0137, 118, 019) waren wirkungslos. Die Anlage nimmt jetzt die Ortsvorwahl aus den Einstellungen des Moduls
  (Telefon → Einstellungen) und schaltet die Sperren ein. **Ist keine Ortsvorwahl eingetragen, lassen sich Nummern ohne führende 0 nicht
  wählen** – bitte eintragen. Nach dem Ändern der Ortsvorwahl wird die Anlage von selbst neu eingerichtet.
- **Fax: teure Sondernummern sind auch in der Anlage gesperrt** (0900, 0137, 0138, 118, 019; auch mit 0049 oder +49 davor), ebenso am
  Telefon ohne Sprachmenü.
- Nur mit Tests geprüft; nicht mit echter Anlage oder Leitung, nicht auf der VM.

## 0.1.0-beta.70

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht: Menüweg angepasst (Einrichtung → Module); fehlendes Recht „Telefonbuch bearbeiten und Liste aus T2med einlesen“ (`telefonbuch`) ergänzt. Keine Änderung am Programm.

## 0.1.0-beta.69

- **SMS: Zeichen und Anzahl der SMS** (Wunsch des Nutzers): Unter jedem SMS-Text („SMS an Patienten“ und „Antwort per SMS“ am Anliegen)
  steht beim Tippen, wie viele Zeichen der Text hat und als wie viele SMS er verschickt wird: bis 160 Zeichen eine SMS, darüber je 153
  Zeichen eine weitere. Mit Zeichen außerhalb des SMS-Alphabets (z. B. Emojis, Gedankenstrich „–“) passen nur 70 bzw. je 67 Zeichen in eine
  SMS – das steht dann dabei. Die Zeichen ^ { } [ ] ~ | \ € zählen doppelt. Die Abrechnung macht der SMS-Anbieter; die Anzeige rechnet nach
  der allgemeinen SMS-Regel und wurde nicht gegen dessen Rechnung geprüft. Vollständiger Testlauf auf Wunsch ausgelassen.

## 0.1.0-beta.68

- **SMS nur an Handynummern** (Wunsch des Nutzers): „SMS senden“ am Anliegen und auf der Seite „SMS an Patienten“ ist ausgegraut, bis eine der Form
  nach gültige Handynummer eingetragen oder gewählt ist (deutsche Nummern mit 015x/016x/017x, ausländische mit Ländervorwahl). Festnetznummern aus
  der T2med-Akte lassen sich nicht mehr wählen (bisher nur Warnung). Der Server lehnt solche Nummern ebenfalls ab.
- Das Ausgrauen im Browser braucht Basis 0.22.0-beta.185; mit älterer Basis prüft nur der Server. Nicht im Browser und nicht auf der VM geprüft.

## 0.1.0-beta.67

- **SMS an Patienten** (Wunsch des Nutzers): neue Seite „SMS“ im Kopf des Moduls.
  - Aufruf **aus T2med** mit dem neuen Eintrag „SMS an Patienten“ (Aufrufadresse `praxisherz-sms://…`, steht unter Einrichtung → T2med →
    Drittanbieter-Anbindung): der Patient erscheint mit seinen Handynummern, die SMS ist sofort schreibbar. Der Patient bleibt höchstens drei
    Stunden je Mitarbeiterin gemerkt („Anderen Patienten“ entfernt ihn).
  - **Vorgegebene Texte** mit einem Klick, z. B. das neue Muster „Rezept versandt“; eigene Texte legen Sie wie bisher unter „Antworttexte“ an
    (Platzhalter für Anrede und Praxis werden eingesetzt).
  - Auf Wunsch entsteht dazu ein **Akteneintrag** in T2med. Ohne Aufruf aus T2med lässt sich eine Nummer von Hand eintragen.
  - Liste „Zuletzt gesendet“ mit dem Stand jeder SMS von heute. Versand über die SMS-Verbindung der Basis; Recht „Anliegen“.
- **Nicht geprüft:** echter SMS-Versand, Aufruf aus echtem T2med, die VM. Für die Seite wurden keine Entwürfe gezeigt.

## 0.1.0-beta.66

- **Telefonbuch: große Listen aus T2med einlesen** (Wunsch des Nutzers: 5 000 bis 80 000 Patienten, Fortschrittsbalken, Ziehen und Ablegen):
  - Die Datei geht in Teilen von 2 MB an den Server (vorher eine Anfrage, höchstens 7,5 MB – 80 000 Patienten sind etwa 20 bis 40 MB); jetzt bis 64 MB.
  - Der Server liest die Liste danach in kurzen Schritten in eine Zwischentabelle und rechnet den Vergleich; die Seite zeigt einen **Fortschrittsbalken**
    („Wird hochgeladen … %“, „Liste wird gelesen … n Patienten“, „Vergleich mit dem Telefonbuch …“). Keine Anfrage läuft mehr in eine Zeitgrenze.
  - **Ziehen und Ablegen:** Datei auf die Fläche ziehen oder „Datei auswählen“; das Einlesen beginnt sofort (den Knopf „Prüfen“ gibt es nicht mehr).
    Fehler (Excel-Datei, fremde Liste, keine Verbindung) stehen rot an der Stelle; danach kann man gleich eine andere Datei wählen.
  - Der Vergleich braucht wenig Speicher: Unveränderte Patienten zählt die Datenbank, nur neue und geänderte laufen stapelweise durch. Die hochgeladene Datei
    wird gelöscht, sobald sie gelesen ist (nicht erst nach der Entscheidung); in der Zwischentabelle steht nur, was das Telefonbuch braucht.
  - Knopf „Einlesen“ zeigt den Wartezustand.
- **Behoben: „bei Klick auf Prüfen passiert nichts“.** Das Skript der Seite (`app.js`) wurde ohne Prüfsumme eingebunden; der Browser hielt nach dem Update eine Stunde
  lang das alte Skript vor, in dem der Knopf noch nicht vorkam. Jetzt trägt die Adresse die Prüfsumme der Datei (wie `style.css`).
- Geprüft mit einer erzeugten, erfundenen Liste im Spaltenformat der T2med-Patientensuche (34 Spalten): 5 000 und 80 000 Patienten (18 MB) im Test und in der lokalen
  Vorschau mit Chromium (Dateiwahl und Ziehen; 80 000 Patienten in wenigen Sekunden gelesen, eingelesen in etwa einer Sekunde, zweites Einlesen mit 3 000 Änderungen).
  Nicht auf der VM und nicht mit einer echten Liste geprüft; dort dauert es je nach Rechner länger.
- Die Zwischentabelle wird geleert statt verworfen: Unter PHP 8.5 (Ubuntu 26.04, Prüfung auf GitHub) lehnte SQLite das Verwerfen ab, solange noch eine Abfrage offen war
  („database table is locked“); hier mit PHP 8.3 fiel das nicht auf.

## 0.1.0-beta.65

- **Telefonbuch** (neue Seite, Wunsch des Nutzers; Entwurf: Liste links, Eintrag rechts): zwei Reiter.
  - **Feste Nummern** (Apotheken, Labor, Pflegedienste, Kollegen …): Name, Gruppe, bis zu acht Nummern mit Art, Bemerkung. Unabhängig von T2med; sie bleiben bei jedem Einlesen
    und beim Löschen der Patienten stehen. Ruft eine feste Nummer an, steht ihr Name am Telefon und unter „Anrufe“; das Suchfeld oben findet sie.
  - **Patienten:** ansehen, von Hand ändern, anlegen, löschen. Ein geänderter Patient aus T2med trägt die Marke „geändert“.
- **Liste aus T2med einlesen** (statt des Ladens über die Schnittstelle, das T2med nicht gestattet): In T2med die Patientensuche als CSV-Liste ausgeben, auf der Seite auswählen.
  Praxisherz zeigt zuerst, was sich ändern würde (neu, unverändert, in T2med geändert, abweichend, fehlend); eingelesen wird erst nach Bestätigung.
  - Abweichend = hier von Hand geändert **und** in T2med anders. Dafür gilt eine Wahl für alle: **T2med übernehmen**, **verwerfen** (eigene Fassung bleibt) oder
    **zusammenführen** (Name und Geburtsdatum aus T2med, Nummern beider Seiten). Ist ein Patient in T2med seit dem letzten Einlesen unverändert, bleibt die eigene Änderung ohne Rückfrage.
  - Patienten, die in der Datei fehlen, bleiben stehen; auf Wunsch (Haken) werden sie entfernt. Von Hand angelegte Patienten und feste Nummern bleiben immer.
  - Gespeichert werden nur Patientennummer, Name, Geburtsdatum und die Spalten „Telefon (…)“ mit ihrer Art; Anschrift, E-Mail usw. nicht. Verstorbene und Zeilen ohne Patientennummer
    werden ausgelassen. Die Datei wird nach dem Einlesen gelöscht (liegen gelassen: nach einer Stunde). Höchstens 7,5 MB.
  - Die Nummern bleiben, wie sie in T2med stehen; es wird keine 0 ergänzt. Nummern ohne Vorwahl gelten mit der eingestellten Ortsvorwahl; was sich keinem Anrufer zuordnen lässt, zählt die Vorschau.
- Neues Recht „Telefonbuch bearbeiten“ (für die MFA vorgeschlagen); ansehen und suchen wie bisher mit „Patienten suchen“.
- Einstellungen → Patienten aus T2med: verweist auf das Telefonbuch; „Löschen“ entfernt nur noch die Patienten.
- Technik: gleiche Datei wie bisher (`t2med/patienten.sqlite`), neue Spalten kommen beim ersten Öffnen dazu (Fassung 2); `lib/anrufername.agi` unverändert.
- Getestet mit erfundenen Listen im Aufbau der Beispieldatei des Nutzers (Tests `telefonbuch.php`, `seiten.php`) und in der lokalen Vorschau.
  **Nicht geprüft:** auf der VM, mit einer großen echten Liste (Dauer bei mehreren tausend Patienten), mit dem Anrufernamen an echten Telefonen.
  In der Beispieldatei gibt T2med nur vier Arten aus (Privat, Mobil, Arbeit, Sonstiges); weitere Arten in T2med („Mobil privat“ …) fehlen im Export.

## 0.1.0-beta.64

- Beschreibung des Moduls (`README.md`): Bilder von Sprachablauf, Anrufen und Rufgruppen ergänzt (Wunsch des Nutzers; erfundene Beispieldaten aus der lokalen Vorschau). Keine Änderung am Programm.

## 0.1.0-beta.63

- **Lizenzdatei im Modul:** `LICENSE` mit dem MIT-Hinweis für die aus Kienzlefax übernommenen Teile (`lib/kfx`, Vorlagen der Anlage) liegt jetzt auch im Modularchiv (Pflicht der MIT-Lizenz); Kienzlefon behält seine eigene MIT-Lizenz im Ordner `kienzlefon/`. Keine Änderung am Programm.

## 0.1.0-beta.62

- **Laden des Telefonverzeichnisses aus T2med vorübergehend ausgesetzt.** Die Funktionsübersicht der T2med-FHIR-Schnittstelle (https://fhir.t2med.de/funktionsumfang/) erlaubt bei Patienten nur die Suche über Kontext-Identifier, die Suche nach Name und Geburtsdatum und das Lesen per ID; alles andere gilt als nicht unterstützt. Das Verzeichnis holte dagegen alle Patienten über `GET …/Patient` ohne Parameter. Bis mit T2med geklärt ist, ob und wie ein solcher Abgleich freigegeben wird, stößt das Modul keinen neuen Ladevorgang mehr an (Risiko sonst: Sperre des API-Schlüssels oder des Drittanbieter-Zugriffs).
- Bereits geladene Namen, die Anrufererkennung daraus und die Suche funktionieren unverändert weiter. Die Einstellungen zeigen einen Hinweis; der Aufruf aus T2med meldet die Aussetzung, statt zu laden.
- Schalter im Code: `Verzeichnis::$ausgesetzt`. Geprüft mit Tests (`tests/t2med.php`, `tests/seiten.php`). **Nicht mit echtem T2med geprüft.**

## 0.1.0-beta.61

- Verweise auf die Aufrufadressen zeigen auf den neuen Reiter Einrichtung → T2med → Drittanbieter-Anbindung (Basis 0.22.0-beta.135).

## 0.1.0-beta.60

- Beschreibung des Moduls (`README.md`) auf den aktuellen Stand gebracht (Antworttexte, Akteneintrag in T2med, Einstellungen mit Bild, Gespräche beenden); Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.59

- Farben nur noch aus den festen Stufen der Basis (rund 45 statt vieler Einzelwerte); einzelne Töne sind dadurch minimal angeglichen. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.58

- **Erklärungen hinter dem „?“:** Lange Hinweise an Feldern und Häkchen der Einstellungen erscheinen nicht mehr nur beim Überfahren mit der Maus, sondern nach einem Klick auf das runde „?“ direkt darunter (auch am Handy erreichbar).
- Grauer Text ist dunkler und damit besser lesbar (Kontrast mindestens 4,5:1), abgerundete Ecken nutzen nur noch die festen Stufen der Basis. Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.57

- Schriftgrößen auf die festen Stufen der Basis gebracht (12, 13, 14, 15, 16, 18, 20, 24, 28 px; nichts mehr unter 12 px). Im Browser stichprobenartig geprüft, nicht auf der VM.

## 0.1.0-beta.56

- **Einstellungen übersichtlicher** (Wahl des Nutzers 02.12.2026: Entwurf A): Statt fünf Reitern und langer Ausklappliste gibt es links eine Leiste mit Bereichen unter Zwischenüberschriften –
  Anschluss (Rufnummern, Leitungen, Kanäle und Warteschlange, Netz), Geräte (Telefone, Einrichtung der Telefone, Rufgruppen, Zustand der Anlage), Ansage (Sprachablauf, Sprachmenü und Stimme),
  Anliegen (Aufnahme, Antworttexte, Patienten aus T2med). Rechts steht genau ein Bereich. Ein Punkt zeigt den Zustand (rot = fehlt, gelb = offen, grau = aus); ohne Wahl öffnet sich zuerst, was rot ist.
  Der Bereich steht in der Adresse (`?b=…`); frühere Links mit Anker (`#leitungen`) führen weiter ans Ziel. Die Aufnahme von Anliegen (Whisper) hat einen eigenen Bereich.
- **Sprachablauf als Diagramm** (Entwurf A): Die Seite „Sprachmenü“ heißt „Sprachablauf“ und zeigt den Weg eines Anrufs als Kette von oben nach unten – Anruf kommt → Ist die Praxis geöffnet? →
  geöffnet: Begrüßung → Auswahl mit Tasten → Ist Telefonzeit? → Warteschlange → Wartemusik → Telefone klingeln; geschlossen: Ansage → Anliegen aufnehmen; darunter die eigenen Wege (Apotheken, Fachstellen)
  und weitere Texte. Jeder Baustein zeigt kurz, was eingestellt ist; ein Klick öffnet rechts seine Zeiten, Texte oder Tasten. Die Reihenfolge selbst ist fest (sie gehört zur Anlage).
- „Zeiten der Praxis übernehmen“ bringt die Öffnungszeiten jetzt selbst mit, weil sie in einem anderen Baustein stehen.
- Braucht Basis 0.22.0-beta.119 (Leiste, Symbole). Mit Tests und im Browser (lokale Vorschau, auch 390 px) geprüft; nicht auf der VM, nicht mit laufender Anlage oder echten Telefonen.

## 0.1.0-beta.55

- **Hot Desking** (Wunsch des Nutzers): Auf der Seite „Anrufe“ lässt sich das Telefon dem Arbeitsplatz zuordnen („Telefon am Arbeitsplatz …“). Wer an diesem PC arbeitet, wählt von selbst mit diesem Telefon; ohne Zuordnung gilt weiter das selbst gewählte Telefon. Voraussetzung: Arbeitsplatz unter „Mein Konto“ gewählt (Praxisherz-Agent). Zuordnung in `plaetze.json` unter „@<Arbeitsplatz>“ (`Anrufe::platzTelefon`). Mit Tests geprüft, nicht auf der VM und nicht mit echten Telefonen; die Zugehörigkeit zu Rufgruppen ändert sich dadurch nicht.
- Leere Listen zeigen ihren Hinweis im einheitlichen Kasten (braucht Basis 0.22.0-beta.117 für das Aussehen; ältere Basis: wie bisher).

## 0.1.0-beta.54

- **Einheitliche Symbole** (Wunsch des Nutzers): Symbole kommen jetzt aus der gemeinsamen Tabelle der Basis (einheitliche Zeichnung und Strichstärke, keine Emoji mehr). Braucht Basis 0.22.0-beta.115 (`core_api = "3"`). Mit Tests geprüft, nicht auf der VM. „In T2med geöffnet“ am Anliegen zeigt die gemeinsame Marke mit rotem Herz und „T2med“.
- **Rückfragen an Ort und Stelle** statt Browser-Fenster (z. B. vor dem Löschen oder erneuten Senden): Frage mit ✓ und ✕ direkt am Knopf; Fehlermeldungen erscheinen auf der Seite.

## 0.1.0-beta.53

- Anliegen von der Homepage mit fehlerhaften Angaben zeigen oben den Hinweis „Achtung – Bitte prüfen: …“ (Feld `pruefen`, Homepage 0.1.0-beta.14).

## 0.1.0-beta.52

- **Stundenweise Schließung** (Basis 0.22.0-beta.101): Für Schließungen mit Stunden legt der Abgleich je Tag und Zeitraum eine eigene Sonderansage an, die nur in diesen
  Stunden gilt (mit Sperre der Telefonzeiten); davor und danach läuft das Sprachmenü normal. Ganze Schließungen wie bisher.
- Nur mit Tests geprüft, nicht mit echter Anlage.

## 0.1.0-beta.51

- **Antworttexte für SMS** (Wunsch des Nutzers): neue Seite Einstellungen → **Antworttexte** (Recht „Anliegen“). Je Text Name, Art (Rezept, Überweisung, Termin, Rückruf, Sonstiges oder alle) und Text mit Platzhaltern `{{anrede}}`, `{{vorname}}`, `{{nachname}}`, `{{medikamente}}`, `{{fachrichtung}}`, `{{praxis}}`, `{{praxis_telefon}}`, `{{datum}}` (Knöpfe fügen sie ein). Am Anliegen stehen unter „Antwort per SMS“ die passenden Texte als Knöpfe (erst die der eigenen Art, dann „alle“); ein Klick setzt den Text ein, „SMS senden und erledigt“ schickt und erledigt. Muster für den Anfang; gilt auch für Anrufe.
- **Akteneintrag in T2med** zum Anliegen: „Akte öffnen“, dann in T2med in der Funktionsleiste **„Akteneintrag aus Telefon“** (neue Aufrufadresse `praxisherz-telefon://`, unter Einrichtung → T2med → Funktionsleiste). Praxisherz liest den Patienten zur geöffneten Akte und zeigt am passenden Anliegen den Vorschlag (änderbar) mit „In die Akte schreiben“ – nur wenn Name und Geburtsdatum passen, sonst eine Warnung. Eintrag als Freitext mit Kürzel (einstellbar, Vorgabe TEL), vermerkt am Anliegen. Token und Patient nur verschlüsselt, höchstens 3 Stunden, je Person. Braucht den Praxisherz-Agent 2.4.5 (Basis 0.22.0-beta.98).
- Mit Tests geprüft (T2med nachgestellt); **nicht mit echtem T2med**, nicht auf der VM.

## 0.1.0-beta.50

- **Online-Anfragen von der Homepage** (Modul Homepage 0.1.0-beta.11): Rezeptwünsche, Überweisungen und sonstige Anliegen aus dem Formular der Homepage erscheinen unter **Anliegen** als „Homepage · Rezept“ usw., mit Medikamenten, Abgabeweg und Patientenkasten wie bei Anrufen. Übernahme über den neuen Austauschordner `homepage_telefon` (`Vorgaenge::einsammeln`, beim Öffnen der Seite und bei der Abfrage der Hinweise); dort stellt das Modul seinen öffentlichen Schlüssel bereit. Neues Format 2 der Anliegen (RSA-OAEP + AES-256-GCM) neben dem bisherigen.
- Hinweistext „Vom Anrufbeantworter oder von der Homepage“.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.49

- **Neu: „Offene Gespräche beenden“** (Wunsch des Nutzers) unter Einstellungen → Telefonanlage, nur für Admins. Die Seite zeigt die offenen Kanäle der Anlage (Kanal, Bereich, Zustand, wie lange offen; ohne Rufnummern). Der Knopf legt nach einer Rückfrage alle auf. Gedacht für Gespräche, deren Ende bei der Anlage nicht angekommen ist (die Leiste zeigt dann „2 Gespräche“, obwohl niemand telefoniert). Er beendet auch echte Gespräche und laufende Faxe.
- Mit Tests geprüft (Ersatz-Asterisk). **Nicht auf der VM und nicht mit echter Anlage geprüft.**

## 0.1.0-beta.48

- **Faxe werden bei jedem Fehlschlag erneut versucht** (Wunsch des Nutzers: manche Faxe gehen erst beim zweiten Mal durch). Bisher gab der Faxversand bei einem Abbruch der Leitung, einem unbekannten Status oder wenn die Telefonanlage den Anruf nicht annahm sofort auf. Jetzt gibt es in diesen Fällen insgesamt drei Versuche mit 60 Sekunden Abstand. Die übrigen Regeln bleiben: besetzt bis 15 Versuche, keine Antwort und kein Faxgerät 3 Versuche, gestörte Übertragung bis 30 Versuche. Ein von Hand abgebrochenes Fax wird nicht wiederholt; ebenso nicht ein Fax, das schon angenommen wurde, dessen Ende aber fehlt (sonst ginge es womöglich doppelt hinaus).
- Mit Tests geprüft (neuer Test `tests/test_fax_wiederholen.py`), nicht auf der VM und nicht mit echter Leitung.

## 0.1.0-beta.47

- **Neue Startseite „Anliegen“ (Entwurf A, Wahl des Nutzers):** oben eine Leiste mit Zustand der Anlage, Gesprächen, Warteschlange (alle 10 Sekunden neu) und „Nummer wählen“; links die Anliegen als Liste im Stil von Kasse und Signatur (Reiter Neu, In Bearbeitung, Rücksprache, Erledigt, Papierkorb; Suche nach Name oder Nummer; Filter nach Art), rechts das gewählte Anliegen mit „Zurückrufen“, „Erledigt“ und runden Knöpfen (Übernehmen, Dringend, Löschen mit Rückfrage). `/telefon/vorgaenge` zeigt dieselbe Seite.
- **Weniger Knöpfe oben:** Start | Anrufe | Statistik | Einstellungen. Unter „Einstellungen“ stehen als Reiter Zustand der Anlage (neue Seite `/telefon/anlage`, früher die Startseite), Leitungen und Telefone, Rufgruppen und Sprachmenü. Wer keine Anliegen sehen darf, bekommt auf `/telefon/` weiter den Zustand der Anlage.
- **Rücksprache mit dem Arzt:** „Rücksprache mit Arzt“ schickt ein Anliegen mit einer Frage an eine Person mit dem neuen Recht `ruecksprache` (oder einen Admin; Personenliste der Basis, `[web] personen = true`). Dort erscheint es im Reiter „Rücksprache“ und als Hinweis in der Seitenleiste; „Zurück zur Bearbeitung“ (mit freiwilliger Antwort) gibt es an die fragende Person zurück („Antwort“-Hinweis, bis sie es öffnet). Frage und Antwort stehen nur verschlüsselt in den Kommentaren, der Klartext-Stand enthält nur Anmeldenamen. Wer nur das Recht `ruecksprache` hat, sieht nur die an sich gerichteten Anliegen und darf nur antworten und kommentieren.
- **Patient in T2med am Anliegen** (nach dem Vorbild der Middleware Kienzlefon-T2med von Thomas Kienzle): Treffer aus dem Telefonverzeichnis über Rückruf- und Anrufernummer (gemeinsame Nummern: alle Patienten), Vor-/Nachname und Geburtsdatum (auch „12. Mai 1985“); passen zwei Merkmale, wird der Patient als gefunden gezeigt, sonst alle Kandidaten zur Wahl; „Akte öffnen“ wie in der Suche. Es wird nur das lokale Verzeichnis gelesen, keine neue Abfrage an T2med (`Verzeichnis::passende`, `alleNachNummer`, `datum`). **Hinweis:** Das Verzeichnis selbst wird weiterhin per `GET /Patient` mit Seiten geladen; das ist laut T2med nicht dokumentiert und muss noch ersetzt werden.
- Mit Tests und in der lokalen Vorschau (Chromium) geprüft, nicht auf der VM, nicht mit echtem T2med.

## 0.1.0-beta.46

- Neues README des Moduls (`README.md`): was es kann, was man braucht, Einrichten, Rechte, mit Bildern. Bilder neu erzeugt. Keine Änderung am Programm.

## 0.1.0-beta.45

- **Fehler behoben: weiterhin einzelne Vorgänge „Technischer Fehler“ mit „No module named piper“.** Piper galt als eingerichtet, sobald seine Marke vorhanden war – auch wenn die zugehörige Python-Umgebung fehlte (etwa nach einem abgebrochenen „Piper einrichten“). Jetzt zählt Piper nur mit Marke **und** Umgebung als eingerichtet (Einstellungen, Öffnungszeiten-Abgleich, Startprogramm der Ansagen); „Piper einrichten“ setzt die Marke erst nach vollständiger Einrichtung.
- Letzte Sicherung im Startprogramm der Ansagen: Kennt das Python, mit dem Piper gestartet würde, das Paket nicht, wird nichts erzeugt und kein Vorgang angelegt; die Meldung nennt „Piper einrichten“.
- Zeigen die Einstellungen danach „Piper nicht geladen“, bitte „Piper einrichten“ erneut ausführen (oder einen Google-Schlüssel speichern, dann spricht Google).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.44

- **Fehler behoben: weiterhin Vorgang „Technischer Fehler“ mit „No module named piper“.** Seit beta.42 ließ sich „Ansagen erzeugen“ auch mit gewähltem, aber nicht eingerichtetem Piper starten, sobald ein Google-Schlüssel gespeichert war; erzeugt wurde dann trotzdem mit Piper. Jetzt prüft das Startprogramm der Ansagen selbst, für jeden Aufrufer (Knopf, Speichern im Sprachmenü, Öffnungszeiten): Mit Google-Schlüssel spricht Google, ohne jede Sprachausgabe bricht es mit einer klaren Meldung ab und legt keinen Vorgang mehr an.
- Mit Tests geprüft, nicht auf der VM und nicht mit echtem Google-Zugang.

## 0.1.0-beta.43

- Nur Quelltext: eine zu lange Zeile in `lib/anlage.py` umbrochen (die Stilprüfung brach den Testlauf ab). Am Verhalten ändert sich nichts.

## 0.1.0-beta.42

- **Ursache der minütlichen Vorgänge „Technischer Fehler“ behoben** (Meldung „piper-Erzeugung fehlgeschlagen … No module named piper“): Der Abgleich der Öffnungszeiten wollte Ansagen für Schließungen und Feiertage erzeugen, obwohl die Sprachausgabe Piper nicht eingerichtet ist, und versuchte es bei jeder Änderung der Verbindungsdatei erneut. Ohne eingerichtetes Piper wird jetzt nichts mehr versucht; die Wochenzeiten werden trotzdem übernommen, die Ansagen folgen von selbst, sobald Piper eingerichtet ist (Telefon → Sprachmenü).
- **Google spricht, wenn Piper fehlt** (Wunsch des Nutzers): Ist Piper gewählt, aber nicht eingerichtet, und ein Google-Schlüssel gespeichert, erzeugt Google die Ansagen – auch die aus den Öffnungszeiten. Die Einstellungen zeigen das an; sobald Piper eingerichtet ist, gilt wieder die Auswahl. Wie bisher gehen nur die festen Ansagetexte an Google. Nicht mit echtem Google-Zugang geprüft.
- Scheitert die Erzeugung aus einem anderen Grund, wird derselbe Stand frühestens nach einer Stunde erneut versucht.
- Mit Tests geprüft (Ersatz-Piper), nicht auf der VM. Warum die Verbindungsdatei dort etwa jede Minute neu geschrieben wird, ist noch offen; es richtet jetzt keinen Schaden mehr an.

## 0.1.0-beta.41

- **Rechte-Vorlage:** Die Rechte für die tägliche Arbeit sind als Vorschlag für die Gruppe MFA gekennzeichnet (`mfa = true`, Basis ab 0.22.0-beta.78). An bestehenden Rechten ändert sich nichts.
- **Ton bei Neuem:** Der Hinweis für ein neues Anliegen trägt die Kennung `ton`; die Basis (ab 0.22.0-beta.78) spielt dann in geöffneten Praxisherz-Seiten einen kurzen Ton. Abschalten je Person: Mein Konto → Hinweise.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.40

- **Anrede „Sie“** in allen Texten (Wunsch des Nutzers). Sonst keine Änderung.

## 0.1.0-beta.39

- **Abmeldung bei Untätigkeit wirkt jetzt auch hier** (Wunsch des Nutzers): Abfragen, die die Seite von selbst wiederholt (Live-Ansicht der Anrufe, Zähler neuer Anliegen), tragen die Kennung `X-Praxisherz-Hintergrund` und verlängern die Sitzung nicht mehr. Zwei Minuten vor der Abmeldung erscheint die gelbe Leiste der Basis mit „Angemeldet bleiben“.
- Mit Tests geprüft, nicht auf der VM und nicht hinter echtem nginx.

## 0.1.0-beta.38

- **Fehler behoben: jede Minute ein neuer Vorgang „Technischer Fehler“.** Stürzt der Whisper-Dienst beim Start ab, startet er alle 30 Sekunden neu und legte jedes Mal einen Vorgang an. Derselbe Fehler wird jetzt höchstens alle 6 Stunden gemeldet (`lib/kzf_anpassung.py`, `fehlerbremse`; der Code von Kienzlefon bleibt unverändert).
- Schon vorhandene gleiche Meldungen werden beim Öffnen von „Vorgänge → Neu“ zu einer Karte zusammengefasst („n-mal gemeldet“); die älteren liegen 7 Tage im Papierkorb.
- Die Karte nennt die Ursache (Meldung, Fehlercode, Phase) und heißt bei Fehlern ohne Anruf „Meldung der Telefonanlage“ statt „Name nicht verstanden“; dort gibt es keine SMS an den Anrufer.
- Die eigentliche Ursache des Absturzes behebt das nicht; sie steht jetzt auf der Karte und im Protokoll (`journalctl -u kienzle-telefon-whisper`).
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.37

- **Meldet an die Startseite und die Seitenleiste von Praxisherz** (Wunsch des Nutzers): `GET /telefon/hinweise` liefert mit dem Recht „vorgaenge“ die Zahl neuer Anliegen. Daraus entstehen die Karte „Mein Überblick“, der Zähler neben „Telefon“ in der Seitenleiste und die Zahl im Titel des Browser-Tabs. Nur Zahlen, keine Inhalte. Braucht Basis 0.22.0-beta.73.
- Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.36

- Menüwege in Hinweisen und Hilfetexten nach der neuen Seitenleiste der Basis (0.22.0-beta.71): „Einrichtung → Praxisdaten/Server/Arbeitsplätze/T2med/Verbindungen/Dienste/Sicherung/Updates/Module/Sicherheit“ statt „Praxis → …“ bzw. „Betrieb → …“. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.35

- Knöpfe einheitlich (Entwurf A, `docs/MODUL-GESTALTUNG.md`): Löschen ist ein runder roter Mülleimer und fragt beim ersten Klick an der Stelle nach („Wirklich löschen?“ mit ✓ und ✕) statt in einem Browserfenster. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.34

- Hinweise im Telefonverzeichnis verweisen auf „Praxis → T2med“ bzw. „Praxis → T2med → Funktionsleiste“ (neue Seite der Basis ab beta.57) und „Praxis → Arbeitsplätze“. Mit Tests geprüft.

## 0.1.0-beta.33

- Gestaltung wie Kasse, Signatur und Fax (`docs/MODUL-GESTALTUNG.md`): Seiten 1400 px breit; im Seitenkopf auf jeder Seite dieselben Knöpfe mit Symbol (Übersicht, Anrufe, Vorgänge, Rufgruppen, Sprachmenü, Statistik, Einstellungen), die aktuelle Seite ist hervorgehoben; „← Übersicht“ entfällt. Offene Vorgänge als roter Zähler am Knopf. Mit Tests und im Browser der Vorschau geprüft, nicht auf der VM.

## 0.1.0-beta.32

- **Öffnungszeiten aus der Basis im Sprachmenü** (Verbindung `zeiten`, Praxis → Öffnungszeiten): Öffnungs- und Telefonzeiten kommen von dort und sind auf der Seite „Sprachmenü“ nur noch zu sehen (Link zur Basis); Speichern überschreibt sie nicht.
- **Ansagen bei Urlaub, Feiertagen und Sonderöffnungen** mit Vertretung: Für jede kommende Schließung bzw. jeden gewählten Feiertag mit Haken „Telefonansage“ legt `lib/zeiten-abgleich` eine geplante Sonderansage von Kienzlefon an (statt Begrüßung, Anrufer werden nicht durchgestellt; Sonderöffnung vor der Begrüßung), erzeugt den Ton mit der eingestellten Sprachausgabe und schaltet sie erst nach dem Erzeugen ein. Urlaub hat Vorrang vor einem Feiertag darin; belegte Prioritäten eigener Sonderansagen werden ausgelassen, andere Sonderansagen bleiben unberührt.
- Neue Dienste `kienzle-telefon-zeiten` (.path auf die Verbindungsdatei, dazu täglich um 00:07). Ohne Sprachmenü passiert nichts.
- Braucht Basis 0.22.0-beta.55. Geprüft mit Tests (Ersatz-Piper, echtes ffmpeg, Kienzlefon lädt die Konfiguration); **nicht mit echter Telefonanlage und nicht auf der VM geprüft.**

## 0.1.0-beta.31

- T2med-Telefonverzeichnis: Verweis auf die gesammelten Aufrufadressen (Praxis → Verbindungen → T2med), die Adresse für den Eintrag steht eingeklappt darunter; nur noch der Praxisherz-Agent als Voraussetzung am PC (ohne alten Starter-Hinweis).
- Menüwege nach der neuen Seitenleiste (Praxis → Verbindungen/Praxis, Betrieb → Module, Betrieb → Sicherheit → Firewall), ungenutzte Stilregel entfernt. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.30

- Texte ohne „Kienzle“ (Modulbeschreibung, Sprachmenü-Hinweis, Kennung der Telefon-Einrichtung). Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.29

- Texte: „die Suite“/„der Suite“ heißt jetzt überall „Praxisherz“. Nur Texte geändert, mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.28

- **Neue Aufrufadresse aus T2med: `praxisherz-telefonverzeichnis://…`** (Einstellungen). Die frühere Adresse `kienzle-telefonverzeichnis://…` funktioniert weiter. Braucht Basis 0.22.0-beta.32. Mit Tests geprüft, nicht auf der VM und nicht mit T2med.

## 0.1.0-beta.27

- **Neuer Name: „Praxisherz – freie Software für die Arztpraxis“** (vorher Kienzle-Suite) in Texten, Hinweisen und Dienstbeschreibungen; der Agent heißt „Praxisherz-Agent“. Programmteile von Thomas Kienzle (Kienzlefon) unverändert. Mit Tests geprüft, nicht auf der VM.

## 0.1.0-beta.26

- **Kein Demo-Schlüssel mehr (Vorgabe von T2med).** Ohne T2med-API-Schlüssel in der Basis lädt das Telefonverzeichnis nicht und meldet das klar; die Begrenzung für den Demo-Schlüssel entfällt.
- Mit Tests geprüft. **Nicht auf der VM und nicht mit echtem T2med geprüft.**

## 0.1.0-beta.25

- **Fehler behoben: „Einstellungen“ und „Statistik“ ließen sich nicht öffnen** („Die Telefon-Seite ist gerade nicht erreichbar“). Statistik und Telefonverzeichnis öffneten ihre Datenbanken über eine `file:…?mode=ro`-Adresse. Die Schutzeinstellung `open_basedir` der Module lehnt solche Adressen ab, sobald die Datenbank existiert. Jetzt wird die Datei normal geöffnet und nur lesend gekennzeichnet (`SQLITE_OPEN_READONLY`).
- Die Seitentests laufen jetzt mit `open_basedir` wie auf dem Server und mit vorhandenen Datenbanken; so wäre der Fehler aufgefallen.
- **Nicht auf der VM geprüft.**

## 0.1.0-beta.24

- **Fax-Worker (`kienzlefax-worker.py`) auf 1.3.20:** Bei erfolgreich gesendeten Faxen wird das Original jetzt zusätzlich nach `sendeberichte/eingang/` kopiert (`copy_original_to_ok_in`, analog zum bestehenden `copy_original_to_fail_in` bei Fehlern), damit das Modul Fax erfolgreich gesendete Faxe für begrenzte Zeit erneut senden kann (Wunsch des Nutzers). Einzige bewusste Abweichung vom unveränderten Original-Worker von Dr. Thomas Kienzle, siehe Kommentar im Dateikopf. Zugleich trägt der Dateiname eines zum erneuten Senden aufbewahrten Originals (Erfolg wie Fehler) jetzt immer die Auftrags-ID, nicht nur bei einer Namenskollision, damit das Modul Fax das richtige Original eindeutig findet.
- Format des Austauschordners entsprechend ergänzt (`modules/telefon/docs/AUSTAUSCH-FAX.md`).

## 0.1.0-beta.23

- **Sicherheitsupdates für die optionale Sprachausgabe Kokoro** (GitHub-Sicherheitswarnungen): Das Modul lädt Kokoro jetzt mit einer eigenen Paketliste `lib/kokoro/requirements-cpu.lock.txt` – die Liste von Kienzlefon mit neueren Fassungen von `certifi` (2026.10.18), `filelock` (4.2.1), `setuptools` (84.1.0), `transformers` (4.57.6) und dazu `tokenizers` (0.22.2). Die Liste von Thomas bleibt unverändert (übernommener Code); die Modellliste mit den Prüfsummen kommt weiter von dort.
- Verbleibende Hinweise zu `transformers` betreffen nur das Laden fremder, manipulierter Modelle oder Konfigurationen; Kokoro lädt ausschließlich feste Modelle mit geprüften Prüfsummen. Ein Wechsel auf `transformers` 5 würde sie beheben, ist aber ein großer Versionssprung und erst nach einem echten Test sinnvoll.
- Wer Kokoro schon eingerichtet hat: unter „Sprachmenü“ Kokoro einmal neu laden, dann entsteht eine neue Umgebung mit den aktualisierten Paketen. Piper (Standard) und Whisper waren nicht betroffen.
- Geprüft mit Tests (Paketliste, Aufruf des Installers mit der Liste des Moduls) und einer Abhängigkeitsprüfung mit pip (Auflösung ohne Konflikt). **Nicht geprüft:** echte Kokoro-Installation und Ansagen mit den neuen Paketen (PyTorch-Quelle aus der Sitzung nicht erreichbar), VM.

## 0.1.0-beta.22

- **Schutz des T2med-Demo-Schlüssels:** Ist in der Basis kein eigener T2med-API-Schlüssel hinterlegt (öffentlicher Demo-Schlüssel), lädt das Telefonverzeichnis je Aufruf höchstens 3 Seiten, also höchstens 3 Anfragen an T2med. So wird der Demo-Schlüssel nicht wegen zu vieler Anfragen gesperrt. Die Einstellungen und die Meldung nach dem Laden weisen darauf hin; mit eigenem Schlüssel wird wie bisher alles geladen.
- Geprüft mit Tests (nachgestelltes T2med mit 6 Seiten: Demo 3 Anfragen, eigener Schlüssel alle). **Nicht mit echtem T2med geprüft.**

## 0.1.0-beta.21

- **Fehler behoben: Anrufe auf die Telefonnummer landeten beim Fax (Faxton).** Melden sich Telefon- und Faxleitung beim selben Anbieter-Server an (z. B. zwei voip2gsm-Leitungen), kann Asterisk einen eingehenden Anruf nicht sicher der richtigen Leitung zuordnen und nahm die Faxleitung. Jetzt kennt jede Leitung alle eingetragenen Rufnummern; die gewählte Nummer entscheidet, ob der Anruf zum Telefon, zum Fax oder in den Überlauf geht.
- **Fehler behoben: Mit Sprachmenü (Kienzlefon) ging kein Anruf nach draußen über voip2gsm** („Everyone is busy/congested“). Kienzlefon wählte die Nummer als „49…“; voip2gsm nimmt nur „0…“ bzw. „00…“ an. Die Anlage setzt dafür jetzt `sip_zielformate` (Format `national`) für jede voip2gsm-Leitung in `kienzlefon.toml`.
- **Fehler behoben: Faxversand mit „Permission denied“** (Ghostscript/qpdf unter AppArmor): Das Modul meldet `gs` und `qpdf` jetzt bei der Basis an (`apparmor = ["gs", "qpdf"]`); zusammen mit Basis 0.22.0-beta.14 dürfen beide im Austauschordner arbeiten.
- Nach dem Update werden die Dateien der Anlage automatisch neu erzeugt; nichts neu einzustellen.
- Geprüft mit Tests (Dialplan, Zielformat über die Wahlprüfung von Kienzlefon). **Nicht geprüft:** echte Anrufe über voip2gsm auf der VM.

## 0.1.0-beta.20

- **Telefonverzeichnis aus T2med** (Einstellungen → „T2med-Telefonverzeichnis“): In T2med einen Drittanbieter-Eintrag `kienzle-telefonverzeichnis://?kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}` anlegen und aufrufen. Die Suite lädt dann alle Patienten (Name, Geburtsdatum, Telefonnummern, Patientennummer) Schritt für Schritt mit Fortschritt oben auf der Seite; die alte Fassung bleibt bis zum Ende gültig. Nur die in der Basis freigegebene FHIR-Adresse wird angefragt; das Token liegt nur verschlüsselt und höchstens 4 Stunden auf dem Server. Datei `<daten>/t2med/patienten.sqlite` (0600). Einstellbar: Ortsvorwahl (für Nummern ohne Vorwahl), Anrufername an/aus, Verzeichnis löschen.
- **Anrufername am Telefon:** Bei eingehenden Anrufen (Hauptanschluss und Überlauf) zeigt das Telefon „Nachname, Vorname“, wenn die Nummer genau zu einem Patienten passt (`lib/anrufername.agi`, liest nur; Nummernabgleich wie kienzlefon-t2med: 030…, +49…, 0049…, „(0)“).
- **Suchfeld oben auf jeder Telefon-Seite** (Entwurf C, Recht „patienten“): Name oder Teile davon (Reihenfolge egal, ä = ae), Telefonnummer oder Patientennummer; Treffer mit Geburtsdatum, Nummern zum Anrufen (eigenes Telefon klingelt zuerst) und Knopf **„Akte“**; Pfeiltasten und Enter öffnen die Akte.
- **„Akte“ öffnet den Patienten in T2med am eigenen PC** über die Basis und den Kienzle-Agent (Basis 0.22.0-beta.10 oder neuer, GDT-Datei `C:\Kienzle\GDT\AUFRUFi.gdt`).
- **Seite „Anrufe“ (Entwurf B):** Wartende und Gesprächspartner mit Namen aus dem Verzeichnis und Knopf „Akte“, unbekannte Nummern mit „Im Verzeichnis suchen“; oben eine Leiste mit den Zahlen von heute.
- **Seite „Statistik“** (Reiter oben, Recht „statistik“): Anrufe heute und im Zeitraum (7 Tage, 30 Tage, 3 Monate), Anteil angenommen, Ø Wartezeit, Anrufe je Tag, Anliegen aus dem Sprachmenü, Wochenmuster (Wochentag × Stunde). Erfasst vom neuen Dienst `kienzle-telefon-ereignisse` (AMI-Zugang nur lesen: Statistik-Haken von Kienzlefon und Warteschlange). **Gespeichert werden nur Zeitpunkte, Anliegen und Wartezeiten, keine Nummern oder Namen**; nach zwei Jahren gelöscht.
- Asterisk-Module `app_userevent`, `func_sha1`, `func_rand` ergänzt; `UUID()` der Statistik-Haken (im Ubuntu-Paket fehlt `func_uuid`) wird durch eine gleich aufgebaute Kennung ersetzt. Neue Pakete: `php-curl`, `php-sqlite3`.
- Geprüft mit Tests (nachgestelltes T2med mit zwei Seiten, Suche, Nummern gleich in PHP und Python, Statistik, Seiten) und mit echtem Asterisk (Anrufername am Kanal gesetzt, Statistik erfasst, keine Nummer gespeichert); Seiten im Browser gegen den PHP-Testserver. **Nicht geprüft:** mit echtem T2med (Paging, Größe, Demo-Schlüssel), echten Telefonen, auf der VM.

## 0.1.0-beta.19

- **Sprachmenü, Zeitschemata:** Bei „Telefonzeiten“, „Apotheken und Pflege“ und „Krankenhaus, Notarzt und Kollegen“ gibt es den Knopf „Zeiten der Praxis übernehmen“: Er kopiert die Zeiten aus „Öffnungszeiten“ mit einem Klick in alle sieben Tage des Schemas. Gespeichert wird erst mit „Speichern“, davor lassen sich einzelne Tage noch ändern. Das Kopieren läuft im Browser (nicht am echten Gerät geprüft).

## 0.1.0-beta.18

- **Mehrere Netze:** „Netz der Telefone“ und „Anmelden erlaubt aus“ nehmen jetzt mehrere Netze, getrennt durch Komma (bis zu 8, nur IPv4). Nötig z. B. für Telefone über VPN: Das Telefon meldet sich aus dem VPN-Netz (z. B. 192.168.113.0/24), nennt aber als Kontakt die Adresse seines Heimnetzes (192.168.1.x); beide Netze gehören dann unter „Anmelden erlaubt aus“.
- **Erklärungen als Tooltips** (Maus über Feld oder Beschriftung) für die Felder im Abschnitt „Netz“, die MAC-Adresse und den Schalter der automatischen Einrichtung.
- Firewall: Das Netz, aus dem sich die Telefone melden (Port 5060/UDP), muss zusätzlich unter Verwaltung → Firewall zu den Praxisnetzen zählen. Nicht am echten Telefon über VPN geprüft.

## 0.1.0-beta.17

- **Automatische Einrichtung der Snom-Telefone (D785 u. a.) über die MAC-Adresse:** Admins tragen bei jedem Telefon die MAC-Adresse ein und schalten unter „Einrichtung der Telefone (Snom)“ den Dienst ein. Die Seite zeigt die Adresse `http://<Server>:8780/<Schlüssel>/{mac}.xml`; sie wird einmal im Telefon (Einstellungs-URL) oder im DHCP-Server (Option 66) eingetragen. Das Telefon holt sich Benutzer, Passwort, Server und Anzeigename selbst.
- **Sicherheit:** Eigener Dienst `kienzle-telefon-prov` (Port 8780/TCP, nur Praxisnetze in der Firewall, nie Internet). Ohne den geheimen 128-Bit-Schlüssel in der Adresse und die richtige MAC-Adresse gibt es 404; mehr als 20 Fehlversuche pro Minute und Adresse werden gebremst. Dateien 0600, Schlüssel jederzeit mit „Neuen Schlüssel vergeben“ ersetzbar. MAC-Adressen und der Schalter sind nur für Admins (sonst könnten Mitarbeiter mit dem Recht „Telefone“ fremde Zugangsdaten abrufen). Das Telefon-Passwort wird im Klartext in die Datei geschrieben (Snom lädt sie unverschlüsselt per HTTP); das Netz muss daher vertrauenswürdig sein.
- Geprüft mit Tests (MAC-Prüfung, Dateien, Schlüsselwechsel, Dienst-Abruf, Seiten und Rechte). **Nicht geprüft:** echtes Snom D785. Namen der Einstellungen in der XML-Datei und der Platzhalter `{mac}` stammen aus der Snom-Dokumentation von Hand und müssen am Gerät bestätigt werden; ggf. in `SNOM_VORLAGE` (`lib/anlage.py`) anpassen.

## 0.1.0-beta.16

- **Neue Seite „Anrufe“** (`/telefon/anrufe`, Entwurf B, Knopf in der Übersicht; Entscheidung des Nutzers: im Modul Telefon statt eigenem Modul): links die Warteschlange mit Nummer und Wartezeit (ROT markiert), Anzahl im Sprachmenü; rechts alle Telefone mit Zustand (frei, klingelt, im Gespräch mit Nummer und Dauer, nicht angemeldet). Aktualisiert sich alle 3 Sekunden, frisch aus Asterisk; gespeichert wird dabei nichts.
- **Wählen per Klick:** „Mein Telefon“ einmal wählen; dann klingelt beim Wählen zuerst das eigene Telefon, nach dem Abheben wählt die Anlage die Nummer (wie am Telefon gewählt, mit denselben Sperren und Kanalgrenzen). Zurückrufen per Klick auf eine wartende Nummer und mit „Zurückrufen“ an jeder Vorgangskarte.
- Neue Rechte `anrufe` („Live-Übersicht sehen“) und `waehlen` („per Klick wählen und zurückrufen“). Eigener AMI-Zugang `kienzle-web` nur von 127.0.0.1, ohne Systembefehle (lesen; wählen).
- Geprüft mit Tests, davon einer mit echtem Asterisk (Anrufer in der Warteschlange erkannt, Wählauftrag angenommen). **Nicht geprüft:** VM, echte Telefone (Klingeln und Verbinden), Browser.

## 0.1.0-beta.15

- **Tonaufnahmen anhören** (Seite „Vorgänge“, an jeder Karte „Aufnahmen anhören“): je aufgesprochenem Feld (Vorname, Nachname, Geburtsdatum, Rückrufnummer, Medikament 1, 2 …, Grund) ein Abspielfeld. Gilt für alle Vorgänge aus der Spracherkennung ab diesem Stand; ältere Aufnahmen wurden bisher sofort gelöscht.
- **Löschfrist der Aufnahmen 14 Tage** nach dem Anruf (Pflege, `TON_TAGE`). Die Klartext-Abschrift im Arbeitsordner von Kienzlefon wird weiterhin nach 2 Tagen gelöscht (sie steht verschlüsselt im Vorgang). „Endgültig löschen“ im Papierkorb löscht die Aufnahmen sofort mit.
- Technik: `audio_beilegen` wird aus `kienzlefon.toml` entfernt; dann behält Kienzlefon die Aufnahmen in `spool/ready/<id>/audio`. Abspielen nur mit dem Recht `vorgaenge`, ohne Zwischenspeichern im Browser.
- Geprüft mit Tests (Worker behält die Aufnahmen, Fristen der Pflege, Abspielen, Rechte, Löschen). **Nicht geprüft:** VM, echte Anrufe, Wiedergabe im Browser.

## 0.1.0-beta.14

- **Seite „Vorgänge“ ausgebaut** (Funktionen aus der Praxis-App kienzlefon-app, ohne eigenes Modul):
  - Reiter **Neu / In Bearbeitung / Erledigt / Papierkorb** mit Zählern.
  - **Übernehmen**: der angemeldete Benutzer bearbeitet den Vorgang („In Bearbeitung von … seit …“); andere können ihn übernehmen, „zurück zu Neu“ gibt ihn frei.
  - **Dringend** (rote Marke, steht oben).
  - **Teilanliegen abhaken** bei mehreren Anliegen eines Anrufs (wer, wann).
  - **Kommentare** je Vorgang (verschlüsselt mit dem Modulschlüssel; Bearbeitungsstand ohne Patientendaten daneben).
  - **Papierkorb**: „Löschen“ legt den Vorgang 7 Tage in den Papierkorb (wiederherstellbar), dort „Endgültig löschen“.
  - **Hinweis auf neue Vorgänge**: Die Seite fragt alle 20 Sekunden nur die Anzahl ab und zeigt dann einen Hinweis mit kurzem Ton (kein Neuladen, damit angefangene Texte bleiben).
- Bewusst nicht übernommen: eigene Anmeldung, Quellserver und SMS-Empfang (Entscheidung des Nutzers), Anhören der Tonaufnahmen (werden nach dem Umwandeln gelöscht).
- Geprüft mit Tests. **Nicht geprüft:** VM, Browser (Ton, Hinweis).

## 0.1.0-beta.13

- **Seite „Rufgruppen“** (`/telefon/rufgruppen`, Entwurf C, Knopf in der Übersicht): je Gruppe eine Karte („Normal“ = Taste 1, „ROT“ = Taste 9) mit den Telefonen als Knöpfe; farbig = klingelt, ein Klick meldet sofort an oder ab (bis zum nächsten Neustart der Anlage). Admins stellen darunter die Standards nach einem Neustart und die Rufstufen ein. Die letzte Nummer einer Gruppe lässt sich nicht abmelden.
- Einschalten unter Einstellungen → Sprachmenü → „Rufgruppen“ (braucht das Sprachmenü). Neues Recht `rufgruppen` („Telefone in den Rufgruppen an- und abmelden“), z. B. für MFA.
- Geprüft mit Tests (Seite, Rechte, Ein-/Ausschalten; Schalten gegen echtes Asterisk im Test von beta.12). **Nicht geprüft:** VM, echte Telefone.

## 0.1.0-beta.12

- **Unterbau für die Rufgruppen „Normal“ und „ROT“** (wer bei Taste 1 bzw. 9 klingelt; Telefone live an- und abmelden, Standards nach einem Neustart der Anlage). Steuerungsdienst von Kienzlefon als `kienzle-telefon-steuerung` (nur auf 127.0.0.1:8767, startet über `kienzle-telefon-steuerung.path`, sobald die Rufgruppen eingeschaltet sind), eigener AMI-Zugang nur von diesem Rechner (`manager_kienzlefon_control.conf`), Auftragsjournal im Datenordner, Befehle `anlage.py rufgruppen-lesen|-schalten|-speichern`. Kienzlefon bleibt unverändert; `lib/kzf_anpassung.py` biegt Journalordner und Prozesskennung (eigene Asterisk-Instanz statt `asterisk.service`) um.
- **Noch ausgeschaltet und ohne Seite** (die Seite „Rufgruppen“ folgt nach Wahl des Entwurfs); am Verhalten der Anlage ändert sich nichts.
- Geprüft mit echtem Asterisk (Telefone werden eingetragen, live abgemeldet, Standards gespeichert, nach einem Neustart von Asterisk wieder eingetragen). **Nicht geprüft:** VM, echte Telefone.

## 0.1.0-beta.11

- **SMS an Anrufer** (Seite „Vorgänge“, aufklappbar an jeder Karte „SMS an den Anrufer“): Handynummer aus der Anrufernummer vorbelegt (sonst aus der Akte eintragen), Textvorschlag je Art ohne Gesundheitsangaben (z. B. „Ihr Rezept liegt zur Abholung bereit. Ihre Praxis …“), vor dem Senden änderbar, wahlweise danach als erledigt markieren. Der Stand („wird verschickt“, „verschickt“, „nicht verschickt“ mit Grund) steht an der Karte. Verschickt wird über den Nachrichten-Ausgang der Basis (Verbindung `nachrichten`, braucht Basis 0.22.0-beta.8 und eine SMS-Verbindung unter Verwaltung → Verbindungen); das Modul kennt den SMS-Zugang nicht und merkt sich je Vorgang nur die Auftragskennung.
- Geprüft mit Tests (Nummer, Vorlage, Auftrag, Rechte, Anzeige). **Nicht geprüft:** echter SMS-Versand, VM.

## 0.1.0-beta.10

- **Aufnahme von Anliegen mit Whisper** (Einstellungen → Sprachmenü → „Whisper einrichten“, nur Admins): Anrufer sprechen Rezept, Überweisung, Termin, Rückruf oder Sonstiges auf; der Worker von Kienzlefon wandelt die Aufnahmen **auf dem Server** in Text um (faster-whisper, CPU). Whisper wird wie Piper nur auf Knopfdruck geladen: eigene Python-Umgebung aus `lib/whisper/requirements-cp314.lock` (23 Pakete mit Prüfsummen) und das Modell large-v3-turbo (etwa 1,6 GB); wahlweise „Namen genauer erkennen“ mit large-v3 (zusätzlich etwa 3 GB). Neuer Dienst `kienzle-telefon-whisper` (startet, sobald Whisper bereit ist, über `kienzle-telefon-whisper.path`; offline, ohne Telemetrie). Ohne Whisper landen diese Anrufer wie bisher in der Warteschlange.
- **Neue Seite „Vorgänge“** (`/telefon/vorgaenge`, Knopf mit Zähler in der Übersicht, neues Recht `vorgaenge`): je Anliegen eine Karte mit Art, Zeit, Anrufernummer, Name, Geburtsdatum, Rückrufnummer, Medikamenten, Fachrichtung bzw. Grund; mehrere Anliegen eines Anrufs untereinander. Knöpfe „Erledigt“, „Wieder öffnen“, „Löschen“.
- **Datenschutz:** Vorgänge liegen verschlüsselt im Datenordner (Format von Kienzlefon, RSA 3072 + AES-256). Das Schlüsselpaar erzeugt das Modul; der geheime Teil liegt nur verschlüsselt mit dem Modulschlüssel der Basis vor, der Worker kann Vorgänge also schreiben, aber nicht lesen. Tonaufnahmen löscht der Worker nach dem Umwandeln. Die Pflege löscht erledigte Vorgänge nach 7 Tagen und verarbeitete Anrufe im Spool nach 2 Tagen (fehlgeschlagene nach 7). Inhalte stehen nie im Protokoll.
- Geprüft mit Tests (Worker von Kienzlefon mit Ersatz-Whisper vom Spool bis zur Ablage, Entschlüsseln in PHP, Rechte, Pflege, Paketliste). **Nicht geprüft:** echtes Laden von Whisper und den Modellen, Erkennungsgüte und Dauer auf dem Prozessor der VM, echte Anrufe.

## 0.1.0-beta.9

- **Wartemusik** (Telefon → Sprachmenü → „Wartemusik“, unter der Warteschlange): Klingelzeichen, die Wartemelodie von Johannes Plachetka (41 s, MIT-Lizenz mit seiner Freigabe, als MP3 im Modul unter `medien/`, 1,6 MB) oder **eigene Musik zum Hochladen** (MP3, WAV, OGG, FLAC, M4A; höchstens 7 MB und 30 Minuten). Umgewandelt wird mit `hold_music.install_media` aus Kienzlefon (Lautheit angeglichen, alle Asterisk-Formate) in den Datenordner (`kienzlefon/wartemusik`); die hochgeladene Datei wird danach gelöscht. Abspielfeld auf der Seite, am Telefon über Nebenstelle 8805; „Wartemusik löschen“ stellt auf Klingelzeichen zurück.
- Hochgeladen wird roh per `fetch` (Module haben keine Formular-Uploads); Prüfung am Dateikopf und mit `ffprobe`. Hinweis auf der Seite: nur Musik mit Nutzungsrecht (GEMA).
- Bedienbar mit dem Recht `sprachmenue`.
- Geprüft mit Tests (echtes ffmpeg: Umwandlung der Plachetka-Musik und einer erzeugten WAV, Ablehnung fremder Dateien, Warteschlange mit `musicclass`). **Nicht geprüft:** Hochladen im Browser, Wiedergabe in einem echten Gespräch, VM.

## 0.1.0-beta.8

- **Faxkennung (Name im Faxkopf) leer = Praxisname:** Bleibt das Feld unter Einstellungen → Rufnummern → Fax → „Faxkennung“ leer, nimmt die Anlage den Praxisnamen aus Verwaltung → Praxis (ohne Sonderzeichen, Umlaute als ae/oe/ue), sonst „Fax“. **Bis 60 statt 20 Zeichen:** Der volle Name steht als Kopfzeile (`FAXOPT(headerinfo)`) auf jeder Seite; die Stationskennung im Faxprotokoll erlaubt technisch nur 20 Zeichen und bekommt die an Wortgrenze gekürzte Form. Das Feld ist deutlicher beschriftet; das Modul Fax verweist darauf. Nicht an einem echten Faxgerät geprüft (ob der Kopf beim Empfänger vollständig erscheint, hängt auch vom Gerät ab).

## 0.1.0-beta.7

- **Neue Seite „Sprachmenü“** (`/telefon/sprachmenue`, Knopf in der Übersicht und unter Einstellungen → Sprachmenü): Ausklappzeilen für Öffnungszeiten, Telefonzeiten, Apotheken und Pflege, Krankenhaus/Notarzt/Kollegen (je Wochentag, mehrere Zeiträume mit Komma), Begrüßung und Notfall, Menü und Tasten (alle vier Auswahlmenüs), Aufnahme von Anliegen, Warteschlange (Zahlwörter eingeklappt), Ansagen-Telefon 777 und weitere Texte. Je Text „Spielen: immer / nur wenn geöffnet / nur wenn geschlossen / nie“, wo Kienzlefon das vorsieht, die Vorgabe als Hinweis und ein Abspielfeld, sobald die Ansage erzeugt ist.
- Gespeichert wird in `kienzlefon.toml`; geprüft wird mit der Prüfung der Weboberfläche von Kienzlefon 2.7 (unverändert übernommen) und danach mit dem Laden der ganzen Konfiguration. Ein zweiter Bearbeiter, der inzwischen gespeichert hat, wird erkannt („bitte neu laden“). Danach wendet das Modul die Anlage neu an (die KI-Taste steht im Wählplan) und erzeugt die geänderten Ansagen, wenn die Sprachausgabe bereit ist. Die Werte bleiben beim Neu-Erzeugen der Anlage erhalten.
- Neues Recht `sprachmenue` („Zeiten, Ansagetexte und Menütasten des Sprachmenüs ändern“), z. B. für die Praxisleitung; die übrigen Einstellungen bleiben bei Admins.
- Geprüft mit Tests (Lesen/Schreiben mit echter Prüfung von Kienzlefon, Rechte, Abspielen). **Nicht geprüft:** VM, echte Anrufe mit den geänderten Zeiten und Tasten.

## 0.1.0-beta.6

- **Google wahlweise zuschaltbar** (Einstellungen → Sprachmenü → „Google (wahlweise)“): API-Schlüssel (verschlüsselt gespeichert, nie wieder angezeigt, leer lassen = behalten, eigener Haken zum Löschen), Stimme und Sprechtempo. Für den Generator von Kienzlefon steht der Schlüssel nur in `kienzlefon/google-tts.conf` (0600), nicht in `kienzlefon.toml`. Es gehen nur die festen Ansagetexte an Google.
- **Kokoro wahlweise nachladen** („Kokoro einrichten“/„Kokoro entfernen“): Der Installer aus Kienzlefon läuft unverändert (feste Modell-Prüfsummen, eigene Python-Laufzeit 3.12, Paketliste), aber mit Ziel im Datenordner und ohne root (`lib/kokoro-einrichten`). Groß (mehrere GB) und langsam; deshalb nur auf ausdrücklichen Knopfdruck.
- „Ansagen erzeugen“ erscheint, sobald die gewählte Sprachausgabe bereit ist (Piper geladen, Kokoro geladen bzw. Google-Schlüssel gespeichert).
- Neue Pakete für Kokoro: `espeak-ng`, `libsndfile1`, `libgomp1`, `git` (der Installer lädt zwei Pakete aus Git-Quellen).
- Geprüft mit Tests (Prüfung der Google-Angaben, Generator-Datei 0600, Aufrufer des Kokoro-Installers mit Ersatz-Installer). **Nicht geprüft:** echter Abruf bei Google, echtes Laden von Kokoro, VM.

## 0.1.0-beta.5

- **Piper wird optional nachgeladen** (Einstellungen → Sprachmenü → „Piper einrichten“), damit das Modul klein bleibt: eigene Python-Umgebung im Datenordner mit festen Versionen und Prüfsummen (`lib/piper/requirements-cp314.lock`, Piper 1.8.0 mit onnxruntime, für Python 3.14) und die Stimme „Thorsten“ (de_DE-thorsten-high) aus der festen Fassung v1.0.0 der Piper-Stimmen. Zusammen etwa 200 MB. „Piper entfernen“ löscht beides; erzeugte Ansagen bleiben.
- **Ansagen erzeugen** („Geänderte Ansagen erzeugen“, „Alle neu erzeugen“): Kienzlefon 2.7 erzeugt die Ansagen mit Piper in den Ansagenordner des Moduls (alle Asterisk-Formate). Die Arbeit macht der Dienst `kienzle-telefon-ansagen` (Auftragsdatei); die Seite zeigt den Stand und lädt sich während eines Auftrags neu.
- Sprachmenü einschalten geht nur, wenn mindestens ein Telefon in der Warteschlange ist und diese Telefone fortlaufend nummeriert sind (Vorgabe von Kienzlefon).
- Neue Pakete: `ffmpeg`, `python3-venv`.
- Geprüft mit Tests (Ansagen mit einem nachgestellten Piper und echtem ffmpeg). **Nicht geprüft:** echtes Laden von Piper und der Stimme (aus der Testumgebung gesperrt; die Prüfsumme der Stimme wird beim ersten Laden ermittelt und gespeichert, nicht vorher festgelegt), Google und Kokoro (folgen), VM.

## 0.1.0-beta.4

- Beschreibung nennt, dass Telefon die Faxleitung für das Modul Fax bereitstellt und Fax erst danach installiert werden kann.
- Eigenes Symbol (Hörer).
- Nicht auf der VM geprüft.

## 0.1.0-beta.3

- **Sprachmenü von Kienzlefon angeschlossen** (Einstellungen → Sprachmenü, Vorgabe aus): Die Anlage erzeugt ihre Asterisk-Dateien jetzt in der Aufteilung von Kienzlefax (`extensions-kfx-telefonie.conf`, `pjsip-kfx-telefonie.conf`, `queues-kfx.conf`, `queuerules-kfx.conf`). Ist das Sprachmenü an, setzt Kienzlefon 2.7 unverändert darauf auf (`install_asterisk_config`), und das Modul ersetzt die festen Pfade von Kienzlefon durch die eigenen Ordner. Der Praxiseingang geht dann an `kienzlefon-entry` statt direkt in die Warteschlange.
- `kienzlefon.toml` liegt im Datenordner (`kienzlefon/`, 0600) und bekommt die Ordner des Moduls, Leitung und Absendernummer der Anlage und ein eigenes Passwort für das rote Telefon. Startskripte für alle Programme von Kienzlefon unter `lib/kzf-bin/`.
- Sprachausgabe wählbar: Piper (Standard), Google und Kokoro wahlweise zuschaltbar. **Noch nicht gebaut:** Erzeugen der Ansagen, Seiten für Zeiten und Texte, Wartemusik, Aufnahme von Anliegen (Whisper). Ohne Ansagen spielt das Menü nichts ab; deshalb vorerst ausgeschaltet lassen.
- Neues Paket `python3-cryptography` (braucht Kienzlefon für den Faxkanal-unabhängigen Teil des Sprachmenüs).
- Geprüft mit Tests und Asterisk 20.6 in der Testumgebung: Ein Anruf in den Praxiseingang erreicht das Sprachmenü, das AGI läuft mit der Konfiguration des Moduls und fordert die Ansagen aus dem Modulordner an. Nicht auf der VM und nicht mit echtem Telefon geprüft.

## 0.1.0-beta.2

- **Kienzlefon 2.7 übernommen** (Stufe 2 beginnt): Python-Paket, Tests, Dokumentation und Vorlagen unverändert unter `kienzlefon/` (Herkunft und Einbauweg: `kienzlefon/HERKUNFT.md`). Noch nicht eingebunden: Die Anlage arbeitet wie in beta.1; Sprachmenü, Zeiten und Ansagen folgen in den nächsten Versionen.
- Sprachausgabe entschieden: Piper (Standard) und Google (nur feste Praxistexte), Kokoro wahlweise; Python-Pakete aus PyPI mit festen Versionen.
- Die 597 Tests von Kienzlefon laufen in `tests/run-all.sh` und in der CI mit (ohne die nicht übernommenen Bash-Installer).

## 0.1.0-beta.1

- **Neues Modul „Telefon“** auf Grundlage von Kienzlefax 3.5.0 und Kienzlefon 2.7 (Dr. Thomas Kienzle, MIT-Lizenz). Stufe 1 von 5 (`docs/PLAN-FAX-TELEFON.md`): die Telefonanlage aus Kienzlefax.
- **Eigene Asterisk-Instanz** aus dem Ubuntu-Paket (kein Bau aus dem Quellcode), als `ks-telefon` mit Konfiguration im Datenordner; der Paketdienst `asterisk.service` wird von der Basis abgeschaltet. Nur die benötigten Asterisk-Module werden geladen; Protokoll nur Warnungen und Fehler, sieben Tage; keine Anrufliste (CDR) mit Rufnummern.
- **Leitungen** der Anbieter wie in Kienzlefax: 1&1 (UDP und TLS mit SRTP), Telekom, sipgate, voip2gsm, Fonial/Plusnet, sipgate trunking (Überlauf), andere. Passwörter verschlüsselt mit dem Modulschlüssel der Basis; in der Seite nie sichtbar.
- **Rufnummern:** eingehende Telefonleitung, ausgehende Leitung und Absendernummer, Faxleitung mit Faxnummer und Kennung, Sipgate-Überlauf. Mehrere Rufnummern auf einer Leitung werden nach Nummer verteilt.
- **Gemeinsame Kanalgrenze** für Telefon und Fax (wie Kienzlefax: Hauptanschluss insgesamt, Telefon, Fax, Überlauf), Warteschlange „praxis“ mit wachsender Rufgruppe (alle 20 Sekunden ein Telefon mehr), deutsche Positionsansage, höchstens N Wartende, Überlast mit „besetzt“ vor der Annahme.
- **Telefone (Nebenstellen)** ab 201 mit eigenem Passwort; Anmeldung nur aus dem eingetragenen Netz; Zugangsdaten nur nach frischer Bestätigung (Passwort+OTP oder Passkey). Interne Anrufe klingeln nur bei freiem Telefon. Notrufe 110/112 immer; Auslandsgespräche und Sonderrufnummern (0900, 0137, 118…) sind gesperrt, bis sie in den Einstellungen erlaubt werden (neu gegenüber Kienzlefax).
- **Faxkanal** für das Modul Fax: Fax-Worker und AGI-Status aus Kienzlefax unverändert (Wiederholungen bei Besetzt/keine Antwort, Sendebericht mit Dokument, Kopfzeile mit Praxisnamen aus der Basis), Empfang als PDF in den Austauschordner (`docs/AUSTAUSCH-FAX.md`).
- Seiten: Übersicht (Anlage, Leitungen angemeldet, Telefone angemeldet, Gespräche, Wartende) und Einstellungen; Rechte `status` und `nebenstellen`; Firewall-Einträge für Telefone (5060/UDP), Anbieter (5070/UDP) und Sprache (12000–12999/UDP).
- Geprüft mit Tests und mit Asterisk 20.6 aus Ubuntu 24.04 in der Testumgebung: Die erzeugte Konfiguration lädt ohne Fehler, ein Fax läuft über eine lokale Schleife vom Auftrag bis zum empfangenen PDF. **Nicht geprüft:** echtes Ubuntu 26.04 (Asterisk 22.5), echte Leitung eines Anbieters, echte Telefone, echtes Faxgerät, Firewall, systemd-Härtung der Dienste.
