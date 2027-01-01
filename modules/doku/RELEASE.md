# Release-Notizen Doku (Modul `doku`)

## 0.1.1-beta.2

- **Löschfristen** für übertragene und offene Gespräche und erledigte Aufgaben sind jetzt unter Einrichtung → Übersichten → Löschfristen einstellbar, mit Platzbedarf.
- Die Liste der Gespräche lässt sich blättern.
- Braucht die Basis ab 0.22.4-beta.9; bitte Basis und Module zusammen aktualisieren.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.1-beta.1

- Am Handy und am Tablet hochkant führt oben „Offene Aufnahmen“ direkt zur Liste.
- Der Knopf „Aufgaben“ zeigt, wie viele Aufgaben am Empfang offen sind.
- Der Knopf zum Übertragen heißt jetzt „In die Akte“, mit demselben Symbol wie in Dokumente und Telefon.
- Nur mit Tests geprüft, nicht auf der VM.

## 0.1.0

- **Erste Endversion**, gleicher Stand wie 0.1.0-beta.5. Gespräch aufnehmen oder diktieren, als Text lesen, von der KI einen Entwurf mit Anamnese, Befund, Therapie und Prozedere bekommen, prüfen und in die Akte übertragen. Dazu Wörterliste und „Danach zu tun“ für den Empfang.

## 0.1.0-beta.5

- **Diktieren:** Der Knopf „Diktieren“ neben „Aufnahme starten“ nimmt nur Sie auf, ohne Haken und ohne Sprechertrennung. Der Text kommt als eigener Abschnitt „Diktat“ unter das Gespräch und fließt in den Entwurf ein.
- **Direkt in ein Feld diktieren:** Mikrofon neben Anamnese, Befund, Therapie und Prozedere. Ein Klick beginnt, noch einmal klicken beendet. Der Text steht so im Feld, wie ihn die Spracherkennung liefert; ein neuer Entwurf der KI lässt ihn stehen. Was Sie inzwischen tippen, bleibt.
- **Danach zu tun:** Unter dem Entwurf Aufgaben anhaken oder dazuschreiben und mit einem Klick an den Empfang geben. Angehakt ist nie etwas. Die Vorschläge der Praxis stehen unter Einstellungen → Danach zu tun; auf Wunsch schlägt die KI zusätzlich vor, was im Gespräch genannt wurde (ab Werk aus).
- **Seite „Aufgaben“ für den Empfang:** eigenes Recht, ohne Einblick in Gespräch oder Entwurf. Offene Aufgaben bleiben, bis jemand sie abhakt, Erledigtes verschwindet nach 7 Tagen. Im Modul Aufgaben (ab 0.1.1-beta.1) steht ihre Zahl in „Mein Tag“.
- Zwei Fenster am selben Entwurf: Änderungen in verschiedenen Feldern bleiben beide, nur dasselbe Feld gibt noch eine Rückfrage.
- Nur mit Tests geprüft, nicht mit einem echten Mikrofon und nicht mit einer echten KI.

## 0.1.0-beta.4

- **Wörterliste (Einstellungen → Wörterliste):** Namen, die die Spracherkennung oft falsch schreibt. Was Sie dazu als „gehört“ eintragen, ersetzt Doku in jeder neuen Aufnahme als ganzes Wort; Zahlen fasst es nie an. Alle Wörter gehen als Schreibhilfe mit an die KI, die den Entwurf schreibt.
- Nur mit Tests geprüft, nicht mit einer echten KI.

## 0.1.0-beta.3

- **Gleich aufnehmen (ab Werk aus):** Ein Admin kann unter Einstellungen → Aufnahme starten festlegen, dass die Aufnahme nach „Gespräch dokumentieren“ in T2med von selbst beginnt, sobald der Haken zum Einverständnis gesetzt ist. Ist dieser Haken ausgeschaltet, beginnt sie sofort. Nur, solange zum Patienten an diesem Tag noch nichts da ist.
- Nur mit Tests und nachgestelltem Mikrofon geprüft, nicht mit einem echten Aufruf aus T2med.

## 0.1.0-beta.2

- **Über die T2med-API** wird jedes Feld der passende Eintrag in T2med: Anamnese, Befund, Therapie, Prozedere. Die Einstellung für Kürzel und Art der Einträge entfällt. Braucht `core_api` 25.
- **Gewohnter Aufbau:** oben die Patientenleiste mit Suche, links die Aufnahmen (offen und übertragen, mit Suche), rechts Aufnahme, Gespräch und Entwurf.
- **Patient später zuordnen:** Aufnehmen geht auch ohne Patient. Der Patient lässt sich danach wählen und bis zum Übertragen ändern; mit Patientennummer muss das Geburtsdatum im Verzeichnis passen. Die bisherige „Probeaufnahme“ ist damit eine Aufnahme ohne Patient. Ohne Patient geht nichts in die Akte.
- **Patient bleibt beim Modulwechsel:** Wer in Kasse, Signatur, Sono, Fragebogen oder Telefon aus T2med geöffnet wurde, steht in Doku bei einer neuen Aufnahme gleich oben, und umgekehrt. Braucht die Basis ab 0.22.1-beta.4 und die aktuellen Fassungen dieser Module. Einer vorhandenen Aufnahme ohne Patient wird nie von selbst jemand zugeordnet.
- **Haken ausschaltbar:** Ein Admin kann den Haken zum Einverständnis und den Haken „mit dem Gespräch verglichen“ unter Einstellungen → Bestätigungen für die ganze Praxis ausschalten. Ab Werk sind beide an.
- Nur mit Tests geprüft, nicht mit einem echten T2med, Mikrofon oder KI-Rechner.

## 0.1.0-beta.1

- **Neues Modul:** Gespräch mit dem Patienten nach Einverständnis im Browser aufnehmen, von der eingestellten KI in Text umwandeln lassen (mit Sprechern, wenn der Anbieter es kann) und daraus einen Entwurf für die Akte schreiben lassen: Anamnese, Befund, Therapie, Prozedere. In die Akte kommt nur, was jemand geprüft und mit einem Klick übertragen hat.
- **Start und Rückweg über GDT:** T2med ruft „Gespräch dokumentieren“ auf, der geprüfte Entwurf geht als ein Eintrag an denselben PC zurück. Ob der PC ihn geschrieben hat, steht am Gespräch.
- **Vorbereitet, aber gesperrt:** Aufruf über den Link mit FHIR-Kontext, Einträge je Feld mit eigenem Kürzel und der Device Flow. Sie gehen erst, wenn die T2med-API freigeschaltet und unter Einrichtung → T2med → Zugang je Modul eingeschaltet ist.
- **Ab Werk aus:** Keine KI ist gewählt, und die Anweisung für den Entwurf gilt erst nach ärztlicher Freigabe. Externe KI-Dienste brauchen eine eigene Zustimmung im Modul.
- **Vorrang am eigenen KI-Rechner:** Gespräche aus Doku kommen vor Dokumenten und Telefon dran; nur laufende Gespräche der KI mit Anrufern gehen vor.
- **Zahlen prüfen:** Zahlen im Entwurf, die so nicht im Gespräch stehen, sind markiert.
- **Aufbewahrung:** Ton wird gelöscht, sobald der Text da ist; Übertragenes nach 7 Tagen, Offenes nach 30 Tagen mit Hinweis vorher.
- Braucht die Basis ab 0.22.1-beta.2 (`core_api = "24"`).
- Nur mit Tests geprüft: nicht mit einem echten T2med, nicht mit einem echten KI-Anbieter, nicht unter Ubuntu 26.04 und nicht an einem echten Mikrofon. Die Anweisung für den Entwurf ist noch nicht ärztlich durchgesehen.
