# Plan: Liste je Patient und Hausbesuche ohne Netz am iPhone

Stand 24.12.2026; am 25.12.2026 ist Teil 1 von Abschnitt „ohne Netz“ gebaut (`/unterwegs/`, ab Werk aus, noch nicht an einem iPhone geprüft; Beschreibung in
`docs/ARCHITEKTUR.md`). Der Rest ist Plan. Auslöser: Wünsche des Nutzers vom 24.12.2026 (offline am iPhone, Medikationsplan und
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
- Probelesen am Testpatienten am 25.12.2026: Beides steht darin, erkennbar nur am Titel („Medikationsplan“, „Impfung“).
  - Plan: ein Eintrag, je Mittel eine Zeile `<Mittel> (<Einnahme>)`. T2med legt höchstens einen je Tag an und ändert ihn am selben
    Tag unter demselben Datum. Der jüngste gilt, deshalb bei jedem Öffnen frisch lesen.
  - Impfung: `Impfung mit <Impfstoff> gegen <Krankheit> (Ch.B. <Charge>) Injektionsort: <Ort>`. Nur Impfungen aus der eigenen
    Praxis; nachgetragene stehen nur in ImpfDocNE. Nie als Impfstatus zeigen, nie für den Recall verwenden.
- **Gebaut (ausgeschaltet):** Karte „Medikamente und Impfungen“ am Hausbesuch und in der Patientenübersicht (`AkteLesen.php`,
  `akte_lesen.py`), Schalter unter Einrichtung → T2med, bis zur Freigabe nur Testpatienten, eigenes Recht „Akte“. Text wörtlich mit Datum.
- **Gebaut (Weg ohne Freigabe):** Drucker „Hausbesuch“: Medikationsplan und Impfliste als Ausdruck am Besuch, in der Übersicht und verschlüsselt am Handy (`Besuchsdruck`, Feld `drucke` der Tour). Das Feld `akte` der Tour bleibt für Daten aus T2med frei.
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

**Gebaut:** Felder, Bausteine und Weg in die Akte am PC und in „Unterwegs“ (`Besuchsdoku`, `Besuchsakte` im Telefon). Offen: Mittel aus dem Medikationsplan antippen.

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
## 5. Ziffervorschläge beim Hausbesuch (Wünsche des Nutzers vom 24.12.2026)

Regeln mit Prüffällen: `ebm-genau.json`, `hzv-genau.json`, GOÄ und Wege aus den Ausarbeitungen; als Datei mit „gültig ab“ ins Programm, änderbar.

- **Am Patienten:** Wohnform (eigene Wohnung | gemeinsamer Haushalt | betreutes Wohnen | Pflegeheim | Wohngruppe), Stockwerk/Tür, HZV-Vertrag (AOK, BKK, EK, TK, BAHN-BKK, Bosch BKK, IKK classic, SVLFG), „Betreuarzt sind wir“, palliativ (seit wann; SAPV ja/nein; Bedingungen nach § 2 Anlage 30 ja/nein), koordinierende Praxis im Heim.
  Palliativ ist eine Gesundheitsangabe: nur in der Datei der Basis, nicht in `patienten.sqlite` (lesen alle Module), nie in Nachrichten, Austauschdateien oder Startseite.
- **Am Heim:** Kooperationsvertrag § 119b mit gültig ab/bis und Datum der Berechtigung der KVB; Pflegepersonal ja/nein; „Wohnbereiche sind eigene Stationen“ (HZV).
- **Am Arzt (Benutzer):** Zusatzbezeichnung Palliativmedizin; Genehmigung der KVB nach Anlage 30 BMV-Ä mit Datum; 40-Stunden-Kurs (HZV 3730). Nur Genehmigung öffnet 37300, 37302, 37317, 37318; nur Zusatzbezeichnung öffnet 37314 (Konsil).
- **Am Besuch:** dringend, bestellt wann/von wem/Grund, besucht um, Sprechstunde unterbrochen, Dauer, derselbe Weg, Arzt oder VERAH/MFA.
- **Entfernung:** Luftlinie über Online-Dienst (nur Anschrift), Kilometer gespeichert, Zone je Kostenträger: KVB 2/5, GOÄ 2/5/10/25, HZV 5/10/15.
- **Vorschlag:** mit Grund, abwählbar, Strittiges gekennzeichnet und nie vorgewählt. Schalter „01410 je Station“ nur mit Datum der KVB-Auskunft. HZV: nie 01415 über die KVB.
- **Sperren im Quartal beachten:** 37305/37306/37302 sperren 37.2 (37100, 37102, 37105, 37113 …) im Behandlungsfall und umgekehrt – beide Wege mit Punktsumme zeigen, Arzt wählt.
