-- Auswertung: nur Summen je Ziffer und Quartal. Beträge in Milliardstel Euro (ganze Zahlen), damit nichts gerundet wird.
-- zeilen.punkte: Punktsumme beim EBM, sonst 0.
-- einlesungen: je Quartal und Bereich höchstens eine aktive; die davor bleibt für „Vorigen Stand zurückholen“. voll = 0: das Quartal lief beim Ausgeben noch (stand).
-- quelle: datei (Statistik-Datei) oder sicherung (T2med-Sicherung, höchstens eine je Quartal und Bereich). Beide bleiben nebeneinander stehen, gezählt wird nur die aktive (Einlesen::ordnen).
-- inhalt: Prüfwert über alles, was aus der Sicherung kam; zuordnung: Prüfwert der Zuordnung am T2med-Server; offen: Leistungen ohne berechenbaren Betrag
CREATE TABLE einlesungen(id INTEGER PRIMARY KEY AUTOINCREMENT, quartal TEXT NOT NULL, bereich TEXT NOT NULL CHECK(bereich IN ('ebm', 'hzv', 'goae')), zeit INT NOT NULL, stand TEXT NOT NULL, voll INT NOT NULL,
  wer TEXT NOT NULL, pruef TEXT NOT NULL, zeilen INT NOT NULL, summe INT NOT NULL, aktiv INT NOT NULL DEFAULT 1, lauf TEXT NOT NULL,
  quelle TEXT NOT NULL DEFAULT 'datei', inhalt TEXT NOT NULL DEFAULT '', zuordnung TEXT NOT NULL DEFAULT '', offen INT NOT NULL DEFAULT 0);
CREATE UNIQUE INDEX einlesungen_aktiv ON einlesungen(quartal, bereich) WHERE aktiv = 1;
CREATE INDEX einlesungen_pruef ON einlesungen(pruef);
CREATE TABLE zeilen(einlesung INT NOT NULL REFERENCES einlesungen(id) ON DELETE CASCADE, vertrag TEXT NOT NULL, ziffer TEXT NOT NULL, abr TEXT NOT NULL, text TEXT NOT NULL, anzahl INT NOT NULL, summe INT NOT NULL, punkte INT NOT NULL DEFAULT 0, offen INT NOT NULL DEFAULT 0,
  PRIMARY KEY(einlesung, vertrag, ziffer, abr)) WITHOUT ROWID;
-- anteile: Anzahl je Arzt- bzw. Benutzerkürzel (nie Beträge). art = benutzer nur, wenn die Praxis das eingeschaltet hat.
CREATE TABLE anteile(einlesung INT NOT NULL REFERENCES einlesungen(id) ON DELETE CASCADE, art TEXT NOT NULL CHECK(art IN ('arzt', 'benutzer')), kuerzel TEXT NOT NULL, vertrag TEXT NOT NULL, ziffer TEXT NOT NULL, abr TEXT NOT NULL,
  anzahl INT NOT NULL, PRIMARY KEY(einlesung, art, kuerzel, vertrag, ziffer, abr)) WITHOUT ROWID;
-- vorschau: geprüfte Summen einer Datei zwischen „Prüfen“ und „Übernehmen“, höchstens eine Stunde
CREATE TABLE vorschau(id TEXT PRIMARY KEY, login TEXT NOT NULL, zeit INT NOT NULL, bereich TEXT NOT NULL, stand TEXT NOT NULL, pruef TEXT NOT NULL, daten TEXT NOT NULL) WITHOUT ROWID;
CREATE TABLE geprueft(kennung TEXT PRIMARY KEY, quartal TEXT NOT NULL, wer TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID;
-- einstellungen: auch die Angaben für „Dazu kommt voraussichtlich“ (angaben, betraege, je Quartal „quartal:2026-4“)
CREATE TABLE einstellungen(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
-- sicherung: was es je Quartal nur aus der T2med-Sicherung gibt (Fälle, Patienten, HZV, Gruppen, Behandlungsprogramme, BG) als JSON. Nur Zahlen, nie Angaben zu einzelnen Patienten.
CREATE TABLE sicherung(quartal TEXT PRIMARY KEY, daten TEXT NOT NULL) WITHOUT ROWID;
-- pruefstatistik: Zahlen aus den PDFs der Prüfungsstelle je Quartal als JSON (ziffern = HW0021, gruppen = HW0024). Nie Name, Anschrift, LANR oder BSNR.
CREATE TABLE pruefstatistik(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('ziffern', 'gruppen')), zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art)) WITHOUT ROWID;
-- bescheide: Zahlen aus den Bescheiden der HÄVG und der KV je Quartal als JSON (hzv = Abrechnungsnachweis je Vertrag, honorar = Honorarzusammenstellung, napa = Bewertung des NäPa-Zuschlags, richtig = Richtigstellungsmitteilung).
-- Nie Namen, Geburtsdaten oder Versichertennummern aus den Listen, nie Anschrift, Konto, LANR oder BSNR (src/Bescheid.php). datum: Tag auf dem Bescheid.
-- stelle: Prüfwert des Arztes (hzv) oder der Betriebsstätte (KV) mit eigenem Schlüssel, '' = auf dem Bescheid nicht zu erkennen (src/BescheidTeile.php).
CREATE TABLE bescheide(quartal TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'honorar', 'napa', 'richtig')), vertrag TEXT NOT NULL, stelle TEXT NOT NULL, datum TEXT NOT NULL, zeit INT NOT NULL, wer TEXT NOT NULL, daten TEXT NOT NULL, PRIMARY KEY(quartal, art, vertrag, stelle)) WITHOUT ROWID;
-- nachmelden: Aufgaben aus der Richtigstellungsmitteilung (hzv = in der HZV nachmelden, chroniker = Chronikerpauschale prüfen) und aus der Liste der abgelehnten Leistungen eines HZV-Nachweises (abgelehnt, einschreibung).
-- quartal: der Leistungen; quelle: aus welchem Bescheid, „kv.2026-2“ oder „Vertrag.2026-3“, dahinter die Stelle, wenn sie bekannt ist. kennung: Prüfwert der Patientennummer mit eigenem Schlüssel.
-- inhalt: verschlüsselt, nur Patientennummer, Regelkennungen, gestrichene Ziffern mit Anzahl und Betrag, Kasse; aus dem HZV-Nachweis nur Leistung und Grund als Kennung mit Anzahl. Nie Name, Geburtsdatum oder Versichertennummer (src/Nachmelden.php).
CREATE TABLE nachmelden(quartal TEXT NOT NULL, kennung TEXT NOT NULL, art TEXT NOT NULL CHECK(art IN ('hzv', 'chroniker', 'abgelehnt', 'einschreibung')), quelle TEXT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('offen', 'erledigt', 'unnoetig')), grund TEXT NOT NULL, wer TEXT NOT NULL, zeit INT NOT NULL, inhalt TEXT NOT NULL, PRIMARY KEY(quartal, kennung, art, quelle)) WITHOUT ROWID;
-- dmp_vermerk: was die Praxis je Patient zum DMP festgelegt hat, eine Zeile je Patient. kennung: Prüfwert der Patientennummer mit eigenem Schlüssel; inhalt: verschlüsselt (src/DmpMerker.php).
CREATE TABLE dmp_vermerk(kennung TEXT PRIMARY KEY, inhalt TEXT NOT NULL) WITHOUT ROWID;
-- dmp_vorher: Stand vor den letzten Klicks für „Rückgängig“, höchstens 20 und zwei Stunden lang, verschlüsselt
CREATE TABLE dmp_vorher(folge INTEGER PRIMARY KEY, id TEXT NOT NULL, zeit INT NOT NULL, inhalt TEXT NOT NULL);
