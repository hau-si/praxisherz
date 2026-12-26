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
