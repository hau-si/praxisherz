# Release-Notizen Fragebogen (Modul `fragebogen`)

## 0.1.3-beta.4

- **Löschfristen** stehen jetzt unter Einrichtung → Übersichten → Löschfristen statt in den Einstellungen des Moduls. Ihre bisherigen Werte gelten weiter.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.3

- Der Knopf zum Ablegen heißt jetzt überall „In die Akte“, auch bei Scores und im Geri-Assessment.
- Passt das Geburtsdatum nicht, steht unter dem grauen Knopf, was zu tun ist, mit Sprung an die richtige Stelle.
- Die Liste zeigt „Nachname, Vorname“, wenn der Patient im Verzeichnis steht; die Suche findet beide Reihenfolgen.
- Die Seiten heißen jetzt „Fragebögen“ und „Vorlagen“, und die Pfeile für Importieren und Sichern sind nicht mehr vertauscht.
- Der Knopf für den QR-Code am Bildschirm heißt kurz „Zeigen“ und passt auch am Handy in sein Feld; die Angabe zur Verschlüsselung ist kürzer.
- Am Handy stehen die Beschreibungen der Bögen vollständig da.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.3-beta.2

- **Patienten schicken Unterlagen mit:** neue Frageart „Dokumente hochladen“ im Editor, freiwillig oder als Pflicht. Der Patient fotografiert mit dem Handy oder wählt Fotos und PDF aus (JPEG, PNG, HEIC, PDF), ordnet und dreht die Seiten und tippt an, was es ist. In allen elf Sprachen.
- Aus den Fotos eines Dokuments wird eine PDF mit allen Seiten, verkleinert und ohne Aufnahmeort. Eine PDF wird immer neu geschrieben wie bei E-Mail-Anhängen: Nur die Seiten bleiben, Programmteile, eingebettete Dateien und Links fallen weg.
- **Virenprüfung:** Ist der Virenschutz eingerichtet (Einrichtung → Sicherheit → Virenschutz), prüft er jede Datei vor dem Umwandeln. Befallene werden gelöscht. Antwortet er nicht, wartet das Dokument bis zu 30 Minuten und kommt dann mit „nicht auf Viren geprüft“. Ohne Virenschutz steht dabei, dass nichts geprüft wird.
- Die Dokumente stehen am ausgefüllten Fragebogen. Nach „Ansehen“ und „Geprüft, in T2med ablegen“ liegt jedes als eigene PDF in der Akte, nie von selbst. Ein Bogen mit ungeprüften Dokumenten wird nicht aufgeräumt.
- Grenzen: 10 Dokumente, je 20 Seiten, zusammen 60 Dateien und 40 MB, eine Datei höchstens 10 MB. Nicht über feste Links, denn die kann jeder öffnen.
- **Von Hand:** zuerst den Briefkasten 0.1.2-beta.2 auf den Webspace laden. Mit einem älteren gehen Bögen mit dieser Frage nicht hinaus, alle anderen wie bisher.
- Die Virenprüfung ist mit ClamAV unter Ubuntu 24.04 und einer Testdatei geprüft, nicht auf einem Praxisserver. Sonst nur mit Tests in Chromium geprüft, nicht mit echten Handys, nicht mit Safari und nicht mit einem echten T2med.

## 0.1.3-beta.1

- **Blutabnahme:** Bei den Zusatzwerten steht „Nein, danke“ jetzt ganz oben und ist schon gewählt. Wer nichts möchte, tippt einfach auf „Weiter“; ein Paket ist nie vorausgewählt.
- Bei jedem Paket stehen alle enthaltenen Werte, meist abgekürzt, zum Beispiel „Enthält: GPT, GGT, Kreatinin“ (mit Kasse 2.3.6-beta.1).
- Fragt die Praxis vor dem Termin noch einmal nach, ist nichts vorbelegt, damit Weitertippen keinen früheren Wunsch löscht.
- Vorbelegt ist es erst mit dem Briefkasten 0.1.2-beta.1 auf dem Webspace. Mit einem älteren steht „Nein, danke“ schon oben, der Patient tippt es aber selbst an. Nur in Chromium geprüft.

## 0.1.2

- **Strichverlauf der Unterschrift:** Verlauf und Tempo, mit einem Stift auch der Druck, liegen verschlüsselt im PDF, auch bei „Daten prüfen“ am Tablet.
- **Neu gegenüber 0.1.2-beta.5:** Das ist jetzt ab Werk an. Aufgezeichnet wird erst mit dem Briefkasten 0.1.1 auf dem Webspace und einer eingerichteten Datensicherung. Am Unterschriftenfeld steht kein Hinweis mehr.
- **Von Hand:** Es sind biometrische Daten. Vor dem Hochladen des Briefkastens 0.1.1 Rechtsgrundlage mit der Datenschutzberatung klären und den Verlauf in die Datenschutzinformation der Praxis aufnehmen, sonst abschalten: Einstellungen → Strichverlauf der Unterschrift.
- Nur mit Tests in Chromium geprüft, nicht mit Safari, iPad oder echtem Stift, und nicht, ob T2med den Anhang im PDF behält.

## 0.1.2-beta.5

- „Daten prüfen“ am Tablet zeigt keinen Satz zum Strichverlauf mehr. Wer den Verlauf eingeschaltet hat, nennt ihn in der Datenschutzinformation an der Anmeldung; die Einstellungen weisen darauf hin. In den Fragebögen bleibt der Hinweis am Feld. **Von Hand:** Briefkasten 0.1.1-beta.5 auf den Webspace laden.

## 0.1.2-beta.4

- Kennt den Briefkasten 0.1.1-beta.4 („Stimmen Ihre Daten?“ passt mit dem Hinweis zum Strichverlauf auf eine Seite). **Von Hand:** diese Fassung auf den Webspace laden.

## 0.1.2-beta.3

- Kennt den Briefkasten 0.1.1-beta.3: „Stimmen Ihre Daten?“ passt mit dem Hinweis zum Strichverlauf auch mit breiter Schrift auf eine Seite. **Von Hand:** diese Fassung auf den Webspace laden.

## 0.1.2-beta.2

- **Strichverlauf auch bei „Daten prüfen“ am Tablet:** Ist er eingeschaltet, liegt der Verlauf der Unterschrift auch im Nachweis „Einwilligungen“, verschlüsselt wie bei den anderen Bögen. Am Unterschriftenfeld steht der gleiche Hinweis.
- Wird das Tablet beim Unterschreiben gedreht, bleiben Bild und Verlauf im selben Maßstab.
- **Von Hand:** Dafür den Briefkasten 0.1.1-beta.2 auf den Webspace laden. Mit einer älteren Fassung geht „Daten prüfen“ wie bisher, nur ohne Verlauf.
- Nur mit Tests in Chromium geprüft, nicht mit Safari, iPad oder echtem Stift.

## 0.1.2-beta.1

- **Strichverlauf der Unterschrift (ab Werk aus):** Bisher speichert der Fragebogen nur das Bild der Unterschrift. Auf Wunsch zeichnet er auch Verlauf und Tempo auf, mit einem Stift auch den Druck, und legt sie verschlüsselt ins PDF. Einschalten: Einstellungen → Strichverlauf der Unterschrift.
- Der Schlüssel zum Öffnen steht auf dem Schlüsselblatt der Sicherung, derselbe wie bei der Signatur. PDF und Schlüssel bleiben beim Öffnen im Browser.
- Der Patient sieht am Unterschriftenfeld einen Hinweis, in allen elf Sprachen. Für „Daten prüfen“ gilt der Verlauf nicht.
- **Von Hand:** Zum Einschalten den Briefkasten 0.1.1-beta.1 auf den Webspace laden und Rechtsgrundlage und Patienteninformation mit der Datenschutzberatung klären.
- Braucht Basis 0.22.3-beta.2 und eine eingerichtete Datensicherung. Nur mit Tests in Chromium geprüft, nicht mit Safari, iPad oder echtem Stift, und nicht, ob T2med den Anhang im PDF behält.

## 0.1.1

- Endversion, gleicher Stand wie 0.1.1-beta.3. Neu seit der letzten Endversion: „Muster neu hinzufügen“ legt nichts mehr doppelt an, „Neue Muster löschen“ räumt überzählige weg. Bei der Blutabnahme steht genau, was berechnet wird.

## 0.1.1-beta.3

- **Blutabnahme:** Berechnet die Praxis nur die Beratung oder nur die Blutabnahme, nennt der Fragebogen genau das statt immer beides. Braucht Kasse ab 2.3.5-beta.3; sonst bleibt der bisherige Satz.

## 0.1.1-beta.2

- **„Muster neu hinzufügen“ legt nichts mehr doppelt an:** Es kommen nur Muster dazu, die es mit diesem Inhalt noch nicht gibt. Ein älteres, unbenutztes „neues Muster“ wird durch die neue Fassung ersetzt.
- **Neuer Knopf „Neue Muster löschen“** unter Vorlagen → Fragebögen: entfernt alle hinzugefügten Muster auf einmal, die ausgeschaltet, nie geändert, nie verschickt und nirgends hinterlegt sind. Er erscheint nur, wenn es solche gibt.

## 0.1.1-beta.1

- **Anamnese und Befund über die T2med-API** nutzen jetzt die gemeinsame Stelle der Basis; am Eintrag ändert sich nichts. Braucht `core_api` 25.
- **Patient auch an Doku weitergeben:** Beim Wechsel zwischen den Modulen bleibt der Patient samt Zugang zu T2med jetzt auch in Doku erhalten, in beide Richtungen.

## 0.1.0

- Erste Endversion ohne „beta“, gleicher Stand wie 0.1.0-beta.129. Auch Server im stabilen Kanal bekommen sie.

## 0.1.0-beta.129

- README: Das Modul ist im Praxisalltag erprobt. Am Programm ist nichts geändert.

## 0.1.0-beta.128

- **DMP-Bögen KHK, Diabetes Typ 2 und COPD:** neue Frage „Belastet Sie Ihre Erkrankung seelisch?“ (Ja, oft / Manchmal / Nein). Schon angelegte Bögen bleiben, wie sie sind.
- Umstellungen aus früheren Vorabversionen sind entfernt.
- **Neuer Startstand:** Das öffentliche Repository beginnt mit dieser Fassung neu. Frühere Release-Notizen sind nicht enthalten.
- Nur mit Tests geprüft, nicht auf der VM.
