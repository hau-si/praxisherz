# Release-Notizen Fragebogen (Modul `fragebogen`)

## 0.1.0-beta.1

- **Neues Modul** (Wunsch des Nutzers, 01.12.2026; Oberfläche Entwurf A, Patientenseite Entwurf B, eigener Briefkasten statt WordPress):
  Patientinnen und Patienten füllen Fragebögen zu Hause aus; die Antworten kommen Ende-zu-Ende-verschlüsselt zurück.
- **Ablauf:** In T2med beim Patienten „Fragebogen“ klicken (Aufruf `praxisherz-fragebogen://`, Patient per FHIR) oder den Patienten von Hand eintragen →
  Fragebogen wählen → Link als QR-Bon (Druck über den Browser, 80 mm oder A4), per SMS oder per E-Mail (Nachrichten-Ausgang der Basis). Der QR-Code lässt sich
  auch direkt vom Bildschirm scannen.
- **Sicherheit:** je Einladung eigenes Schlüsselpaar P-256 (geheimer Teil verschlüsselt auf dem Server); in den Briefkasten gehen nur Kennung, Ablauf, öffentlicher
  Schlüssel und Aufbau des Fragebogens, nie Name oder Geburtsdatum. Der Link trägt hinter `#` den Schlüsselabdruck (erreicht keinen Server). Der Browser
  verschlüsselt (ECDH, HKDF-SHA-256, AES-256-GCM, gebunden an die Einladung). Abholen jede Minute (Dienst `kienzle-fragebogen-abgleich.timer`), HMAC-unterschrieben
  mit Zufallswert, danach im Briefkasten gelöscht. Antworten liegen verschlüsselt im Modul.
- **Zweiter Schutz (Einstellungen):** nur Geburtsdatum, Geburtsdatum und SMS-Code (eigene SMS, höchstens 5 Versuche) oder je Einladung wählbar. Das Geburtsdatum
  prüft der Praxisserver; passt es nicht, ist „In T2med ablegen“ gesperrt, bis jemand „Geprüft – freigeben“ klickt.
- **Zeiten (Einstellungen):** Gültigkeit des Links, Aufbewahrung nach der Ablage, Aufbewahrung abgelaufener Einladungen. Ausgefüllte, nicht abgelegte Bögen werden nie von selbst gelöscht.
- **Startseite (Entwurf A):** links die Liste (Ausgefüllt | Verschickt | Abgelegt | Abgelaufen, Suche, Filter je Fragebogen), rechts Patientenkarte, Antworten (Skalen
  als Punktreihe, Punktzahl mit Stufe, Unterschrift als Bild), „In T2med ablegen“ (PDF als DocumentReference; nur wenn der in T2med geöffnete Patient passt:
  T2med-Kennung bzw. Name und Geburtsdatum), „PDF ansehen“, „Neuen Fragebogen schicken“.
- **Vorlagen:** Editor mit Bausteinen (Hinweistext, Ja/Nein, Auswahl, Mehrfachauswahl, Skala, kurzer/langer Text, Datum, Zahl, Unterschrift), Pflichtfragen,
  Folgefragen („nur wenn …“), Punkte und Stufen; Export/Import als Datei. Muster: Aufnahmebogen, Datenschutzerklärung mit Unterschrift, Gesundheitsuntersuchung,
  CAT-Test (nur Gerüst mit Punkten, Wortlaut selbst eintragen – urheberrechtlich geschützt; bis dahin ausgeschaltet).
- Rechte `einladen`, `lesen` (beide MFA-Vorlage), `vorlagen`; Einstellungen nur für Admins. Hinweise an die Basis (Zahl der ausgefüllten Bögen, Ton) ohne Namen.
- Geprüft mit Tests (echter Briefkasten über `php -S`, Verschlüsselung mit `formular.js` unter Node) und Chromium (Modulseiten und Patientenseite in Handygröße).
  **Nicht geprüft:** echte T2med-Ablage, echter Webspace mit HTTPS, echter SMS-/E-Mail-Versand, Bondrucker, Ubuntu 26.04.
