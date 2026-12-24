# Plan: Liste je Patient und Hausbesuche ohne Netz am iPhone

Stand 24.12.2026. Noch nichts gebaut. Auslöser: Wünsche des Nutzers vom 24.12.2026 (offline am iPhone, Medikationsplan und
letzte Impfungen fest dabei, Anliegen je Patient sammeln und dann abarbeiten).

## 1. Liste je Patient („für den nächsten Kontakt“)

- Gehört der Basis, je Patient über die Patientennummer. Punkt = Text (höchstens 200 Zeichen), Herkunft (Telefon, Dokumente,
  Recall, von Hand) mit Link, wer, wann, wahlweise fällig am. Erledigt = wer, wann, bei welchem Kontakt.
- Hinein mit einem Klick: „Auf die Liste“ am Anliegen im Telefon und am Dokument (auch beim Vidieren), „+“ an der Patientenkarte.
  Fälliger Recall erscheint nur als Vorschlag.
- Nichts doppelt: Das Anliegen bleibt im Telefon und steht dort als „wartet auf den nächsten Kontakt“; Abhaken erledigt es dort.
- Sichtbar an der Patientenkarte in allen Modulen (Zahl, Klick öffnet), in der Patientenübersicht und am Hausbesuch.
- Nichts bleibt liegen: Punkte mit Datum erscheinen am Tag auf der Startseite (nur Zahl), Punkte ohne Datum nach vier Wochen
  (einstellbar). Offenes bleibt nach dem Besuch stehen.
- Dringende Anliegen: Rückfrage, bevor sie auf die Liste kommen.

## 2. T2med: eAkte lesen

Quelle: fhir.t2med.de, Funktionsumfang vom 28.10.2026 und Leitfaden 1.2 vom 29.10.2026 (gelesen am 24.12.2026).

- `GET /Patient/{id}/$eakte?start=&end=` ab T2med 26.11. Liefert je Eintrag Titel, Zeitpunkt, Text, Arzt, Ort, dazu Verweise auf
  Dokumente. Umfang wie die Ansicht der eAkte in T2med, Sichtbarkeiten des angemeldeten Benutzers gelten.
- Nur Text, keine eigenen Felder für Mittel, Dosis oder Impfstoff, kein Filter nach Eintragsart (geplant, ohne Termin).
- **Offen:** Ob der aktuelle Medikationsplan und die Impfungen darin stehen und wie, sagt die Anleitung nicht.
- Deshalb zuerst „Akte probelesen“ (Einrichtung → T2med, nur Admin): für einen Testpatienten Titel und Zahl der Einträge ansehen,
  nichts speichern. Danach entscheiden:
  a) Einträge eindeutig erkennbar: Text wörtlich mit Datum zeigen, nie umrechnen oder deuten.
  b) Plan fehlt: Medikationsplan aus T2med auf den Praxisherz-Drucker drucken, Data-Matrix-Code auslesen.
- Verwendung mit Praxisdaten erst, wenn T2med das Lesen in Anlage 2 für Praxisherz freigegeben hat. Vorgabe aus.
- Immer mit Stand („vom …“). Kein Fund heißt „nichts gefunden“, nie „keine Medikamente“ oder „nicht geimpft“.

## 3. iPhone

- Web-App: Safari → Teilen → „Zum Home-Bildschirm“. Kein App Store.
- Abgleich beim Öffnen und mit Knopf, im WLAN der Praxis oder über VPN. iOS gleicht Web-Apps nicht im Hintergrund ab.
- Auf dem Gerät nur die Besuche der gewählten Tour: Name, Geburtsdatum, Ort, Telefon, Liste, Medikationsplan, Impfungen, Notizen.
- Verschlüsselt (AES-GCM), Schlüssel aus eigenem Code mit mindestens sechs Ziffern; nach fünf falschen Eingaben gelöscht. Prüfen, ob
  Face ID den Schlüssel freigeben kann.
- Gelöscht nach vollständigem Abgleich, spätestens nach 24 Stunden – außer noch nicht übertragenen Notizen (deutliche Warnung).
  Gerät in der Praxis sperrbar; wirkt beim nächsten Kontakt.
- Abgleich: Haken und Notizen werden angehängt, nie überschrieben; jede Änderung hat eine Kennung und zählt nur einmal. Hat die Praxis
  den Besuch inzwischen geändert, stehen beide Fassungen da.
- Voraussetzung: Das iPhone vertraut dem Zertifikat der Praxis (Profil laden, dann „Volles Vertrauen“). Ohne das geht offline nichts –
  zuerst auf einem echten iPhone prüfen.

## 4. Dokumentation beim Besuch (Wunsch des Nutzers vom 24.12.2026)

- Felder: Anamnese, Werte (RR, Puls, SpO2, Temperatur, Blutzucker), Befund mit eigenen Bausteinen, Therapie. Bausteine nur auf Tippen,
  nie vorausgewählt. Werte ohne Bewertung (keine Ampel, kein Hinweis „zu hoch“).
- Rückschrieb nach Bestätigung in der Praxis: Anamnese und Befund als Observation, Therapie als Procedure (dokumentiert), Werte als Text
  im Befund. Eigene Felder für Blutdruck nennt die Anleitung nicht.
- Rezepte: nur Auftrag an die Anmeldung; ein Rezept anlegen kann die Schnittstelle nicht. Mittel aus dem Plan antippen geht nur,
  wenn der Plan lesbar ankommt, sonst freier Text.
- Ziffern: Vorschlag aus Tatsachen (dringend, Uhrzeit, Wochenende, Heim, weiterer Patient am selben Ort, Kasse/HZV/privat), immer mit
  Begründung und zum Abwählen. Übernahme in die Abrechnung macht die Anmeldung in T2med. Regeln vor dem Bau an EBM, GOÄ und
  HZV-Ziffernliste prüfen; die Ziffern im Entwurf sind nur Beispiele. Liste in den Einstellungen änderbar.

## Reihenfolge

1. Liste je Patient (nützt sofort, auch ohne iPhone) und „Akte probelesen“.
2. Probe am iPhone: Zertifikat, Symbol, Öffnen im Flugmodus.
3. Offline-Ansicht mit Liste, Dokumentation, Rezepten, Ziffern und Abgleich.
4. Medikationsplan und Impfungen nach dem Ergebnis von 1.
