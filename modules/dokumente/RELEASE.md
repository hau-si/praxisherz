# Release-Notizen Dokumente

## 0.1.2-beta.11

- **Ein Knopf „Antworten“ für alle Wege zum Absender:** KIM, Fax, E-Mail und Anrufen stehen oben im Schreibfeld, das Dokument bleibt daneben lesbar. Gezeigt wird nur, was im Verzeichnis steht und eingerichtet ist.
- Vorgewählt ist der „Standardweg für Antworten“ aus dem Verzeichnis, sonst KIM vor Fax; auf eine E-Mail antworten Sie per E-Mail. Beim Wechseln bleibt der Text stehen.
- Ist das Fax vorgewählt, schreiben Sie wie bisher mit einem Klick direkt auf das Fax. Das geht jetzt auch bei Dokumenten aus KIM und E-Mail, wenn die Faxnummer des Absenders im Verzeichnis steht.
- **Mehrere PDF-Dateien per KIM:** bis zu fünf, zusammen höchstens 10 MB, auch durch Ziehen auf das Feld. Das Fax selbst lässt sich mit „✕“ weglassen.
- „Senden und erledigt“ legt das Dokument gleich weg; „Rückgängig“ holt es zurück. Die Antwort per E-Mail geht ohne Anhang und mit neutralem Betreff hinaus.
- **Ausgang:** Der Knopf heißt jetzt „KIM-Nachricht“, auch mit PDF-Dateien. KIM-Nachrichten aus einem Anliegen im Telefon stehen unter „Gesendet“.
- **„Senden“ am Dokument** geht jetzt auch per KIM.
- **KIM-Verzeichnis:** Hat ein Absender keine KIM-Adresse oder fehlt ein Empfänger, lässt sich gleich dort suchen. An KIM-Dokumenten von unbekannten Absendern steht „Als Kontakt anlegen“.
- Das Senden ist mit einem nachgebauten Clientmodul geprüft, nicht an einem echten.

## 0.1.2-beta.10

- **Vidieren:** Das Feld heißt jetzt „Text zur Aufgabe oder Vermerk“. Erst schreiben, dann die Aufgabe anklicken: „Medikamentenplan anpassen – Medikament halbieren“.
- Der Text steht jetzt auch bei Punkten aus dem Brief in der Aufgabe, bisher nur als Vermerk am Dokument.
- **Auf ein Fax per KIM antworten:** Hat der Absender im Verzeichnis eine KIM-Adresse, steht neben „Antworten“ auch „Per KIM antworten“. Das Fax geht als PDF mit, in die Akte wird diese Antwort nicht geschrieben.
- Das Antworten per KIM ist mit einem nachgebauten Clientmodul geprüft.

## 0.1.2-beta.9

- **KIM:** Lese- und Empfangsbestätigungen anderer Praxen gehen auch dann an T2med, wenn sie nur aus Text bestehen; sie werden kein Anliegen im Telefon.
- Nur mit Tests geprüft, nicht mit echten Bestätigungen.

## 0.1.2-beta.8

- **KIM-Textnachrichten anderer Praxen** landen auch dann als Anliegen im Telefon, wenn das Programm des Absenders keine KIM-Dienstkennung setzt oder die des Arztbriefs.
- **KIM-Filter:** Nachrichten ohne Dienstkennung warten, bis Praxisherz sie angesehen hat. Was es nicht übernimmt, bekommt T2med danach wie bisher.
- **KIM-Filter nur noch für Abholen und Senden zusammen:** T2med kennt nur eine KIM-Verbindung. Der Haken zum Senden entfällt; ohne SMTP-Port am KIM-Konto lässt sich der Filter nicht einschalten.
- Die Seite nennt die KIM-Dienstkennung der letzten Nachricht, die der KIM-Filter für T2med erkannt hat.
- Abholen, Senden und Textnachrichten sind in einer Praxis an einem echten Clientmodul erprobt, diese Änderung nur mit Tests.

## 0.1.2-beta.7

- **KIM-Filter** wird jetzt unter Einrichtung → Verbindungen → KIM eingestellt; alte Links führen dorthin.
- Statt eines eigenen SMTP-Ports gibt es den Haken „T2med sendet auch über Praxisherz“; den Port nimmt der Filter vom KIM-Konto. Braucht die Basis ab 0.22.4-beta.14.
- Nur mit Tests geprüft, nicht an einem echten T2med.

## 0.1.2-beta.6

- **KIM-Filter:** Scheitert die Verbindung von T2med vor der Anmeldung, nennt die Seite den Grund (Zertifikat, TLS nicht eingeschaltet, alte Verschlüsselung).
- Sendet T2med auch über Praxisherz, zeigt der KIM-Filter dabei dasselbe Zertifikat wie beim Abholen. Das hilft, wenn T2med sich nur einen Fingerprint merkt.
- Das Zertifikat des KIM-Filters lässt sich herunterladen, um es auf dem T2med-Server einzutragen.
- Nur mit Tests geprüft, nicht an einem echten T2med.

## 0.1.2-beta.5

- **KIM-Filter leichter einrichten:** Die Seite zeigt schon vor dem Einschalten, was in T2med bisher steht und was neu einzutragen ist, und ob die Firewall den Port freigibt.
- Steht bei den T2med-Rechnern die Adresse des Clientmoduls, weist die Seite darauf hin. Braucht die Basis ab 0.22.4-beta.12.
- **Vidieren übersichtlicher:** Die Knöpfe stehen in Reihen „Gesehen und Aufgabe“, „Gesehen und Nachricht“ und „Gesehen ohne Aufgabe“. Ein Klick genügt weiterhin.
- Punkte aus dem Brief („Zu tun“) sind jetzt Knöpfe in derselben Reihe. Mehrere oder eigene Aufgaben gehen über „Aufgabe“.
- Nachrichten an den Patienten erscheinen erst, wenn der Patient sicher zugeordnet ist.
- Beim Vidieren steht „Erledigt“ unter „Mehr“; die Taste E geht wie bisher.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2-beta.4

- **KIM-Nachricht nur mit Text schreiben:** im Ausgang über den Stift neben dem „+“, sobald ein KIM-Postfach eingerichtet ist. Zum Senden braucht es dort den SMTP-Port und den Mailserver für den Versand.
- **KIM-Adressen merken:** Eine neue Adresse lässt sich beim Senden mit Namen ins Verzeichnis (feste Nummern) aufnehmen und danach mit dem Namen wählen.
- Jede KIM-Nachricht geht genau einmal hinaus, auch bei Doppelklick oder an zwei PCs. Bricht das Senden ab, steht der Eintrag als „Ausgang ungeklärt“ da, und Praxisherz fragt vor dem zweiten Mal.
- Bei einer falschen KIM-Adresse bleiben Betreff und Text erhalten.
- Nur mit Tests und einem nachgebauten Clientmodul geprüft, nicht an einem echten KIM-Clientmodul und nicht auf der VM.

## 0.1.2-beta.3

- **Alle Anhänge aus KIM:** Jeder Anhang einer KIM-Nachricht wird ein eigenes Dokument, auch Word, TIFF und Text. Das Original lässt sich am Dokument herunterladen. Altes Word (.doc), Excel und ZIP kommen als Deckblatt mit Original. Nach vollständiger Übernahme wird die Nachricht gelöscht, das KIM-Postfach füllt sich nicht mehr.
- Im Postfach bleiben weiterhin: Daten für die Praxissoftware (eAU, eEB, Labordaten, DMP), Unvollständiges, zu Großes und Nachrichten mit ungültiger Signatur.
- **Patient nur einmal zuordnen:** Die Zuordnung gilt für alle Dokumente derselben Nachricht, mit „Rückgängig“ und „Nur dieses Dokument“. Nennt ein Anhang erkennbar jemand anderen, fragt Praxisherz dort nach.
- **KIM-Filter für T2med (ab Werk aus):** T2med holt KIM über Praxisherz ab und bekommt Arztbriefe nicht mehr doppelt. Dafür muss in T2med einmal der Server umgestellt werden; die Anleitung „KIM-Filter: T2med umstellen“ zeigt warum und wie. Bitte mit „Nur durchreichen zum Testen“ beginnen.
- **KIM-Nachrichten nur mit Text** erscheinen als Anliegen im Telefon, abschaltbar am KIM-Postfach. Ohne Telefon bleiben sie im KIM-Postfach.
- **Per KIM antworten** am Dokument aus KIM. Der Text der Nachricht steht an jedem ihrer Dokumente.
- Für Ausnahmen: Was für T2med bestimmt war, lässt sich bei eingeschaltetem KIM-Filter unter „Mehr“ an T2med geben. Im Alltag ist das nicht nötig.
- Neue Systempakete: python3-pil und openssl. Neue Ports 11995 und 11465 nur für den KIM-Filter.
- Braucht für Anliegen und Antworten das Telefon ab 0.1.3-beta.3.
- Nur mit Tests und nachgebauten KIM-Servern geprüft, nicht an einem echten KIM-Clientmodul, nicht mit T2med und nicht auf der VM.

## 0.1.2-beta.2

- **Abruf von KIM und E-Mail:** Eine Nachricht wird im Postfach nur noch gelöscht, wenn sie vollständig im Posteingang liegt. Hat sie weitere Anhänge (Word, TIFF, XML, Signaturdatei), bleibt sie liegen, und das Dokument nennt den Grund.
- Fehlermeldungen des KIM-Clientmoduls, nicht entschlüsselte und nicht abrufbare Nachrichten werden gemeldet statt übergangen.
- KIM-Dokumente mit ungültiger Signatur tragen eine deutliche Warnung.
- Der Text einer E-Mail oder KIM-Nachricht steht jetzt am Dokument.
- Kommt ein Dokument noch einmal, das im Papierkorb liegt, wird es zurückgeholt.
- Abruf und Senden über dasselbe KIM-Konto stören sich nicht mehr. Eine einzelne fehlerhafte Nachricht hält die übrigen nicht mehr auf, auch nicht im Spamordner.
- E-Mails von Messgeräten mit Anhängen, die QM nicht liest, bleiben im Postfach.
- Nachrichten, die vor diesem Update abgerufen wurden und noch im Postfach liegen, löscht Praxisherz dort nicht mehr nachträglich.
- Dadurch kann das KIM-Postfach langsamer leer werden als bisher. Was liegen bleibt, holt die Praxissoftware ab oder jemand von Hand.
- **Löschfristen:** Alle einstellbaren Fristen stehen jetzt unter Einrichtung → Übersichten → Löschfristen, mit Platzbedarf. Früher im Modul Eingestelltes gilt weiter.
- Der Abruf wurde nur an einem nachgestellten Postfach geprüft, nicht an einem echten KIM-Clientmodul.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.2-beta.1

- Alle E-Mail-Ordner sind sofort zu sehen, auch am Handy; die Reihe bricht um.
- „Später wieder zeigen“ heißt jetzt „Wieder vorlegen“, wie im Telefon.
- Je Dokument gibt es einen grünen Hauptknopf; beim Fotografieren steht dabei, warum „Fertig“ noch grau ist.
- „Von mir vergeben“ nennt Patienten als „Nachname, Vorname“.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.1: Der E-Mail-Abruf verlangt ausdrücklich mindestens TLS 1.2.

## 0.1.1-beta.1

- Der E-Mail-Abruf verlangt ausdrücklich mindestens TLS 1.2. Bisher galt dafür die Vorgabe des Systems.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.96. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.96

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.95

- Beispiele für die Benennung sind durchgehend erfunden, auch in der Anweisung an die KI. Eigene Anweisungen und Kürzel bleiben unverändert.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
