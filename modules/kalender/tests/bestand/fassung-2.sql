-- Bestand der Datenbank-Fassung 2, erzeugt mit dem damaligen Modul (Kalender 0.1.0-beta.2); nur erfundene Daten, verschlüsselt mit dem Schlüssel der Tests
BEGIN TRANSACTION;
CREATE TABLE anliegen(id INTEGER PRIMARY KEY, name TEXT NOT NULL, symbol TEXT, terminart TEXT REFERENCES terminarten(kennung), dauer INT, bogen INT,
  hinweis TEXT DEFAULT '', selbstzahler TEXT DEFAULT '', baustein INT DEFAULT 1, pos INT, aktiv INT DEFAULT 1);
INSERT INTO "anliegen" VALUES(1,'Erkältung oder Husten','virus','akut',NULL,NULL,'','',1,0,1);
INSERT INTO "anliegen" VALUES(2,'Halsschmerzen','schmerz','akut',NULL,NULL,'','',1,1,1);
INSERT INTO "anliegen" VALUES(3,'Fieber','thermometer','akut',NULL,NULL,'','',1,2,1);
INSERT INTO "anliegen" VALUES(4,'Durchfall oder Erbrechen','magen','akut',NULL,NULL,'','',1,3,1);
INSERT INTO "anliegen" VALUES(5,'Bauchschmerzen','schmerz','akut',NULL,NULL,'','',1,4,1);
INSERT INTO "anliegen" VALUES(6,'Rücken- oder Gelenkschmerzen','knochen','akut',NULL,NULL,'','',1,5,1);
INSERT INTO "anliegen" VALUES(7,'Kopfschmerzen','gehirn','akut',NULL,NULL,'','',1,6,1);
INSERT INTO "anliegen" VALUES(8,'Brennen beim Wasserlassen','harnblase','akut',NULL,NULL,'','',1,7,1);
INSERT INTO "anliegen" VALUES(9,'Schwindel oder Blutdruck','puls','akut',NULL,NULL,'','',1,8,1);
INSERT INTO "anliegen" VALUES(10,'Hautausschlag oder Insektenstich','schutz','akut',NULL,NULL,'','',1,9,1);
INSERT INTO "anliegen" VALUES(11,'Ohr oder Auge','ansehen','akut',NULL,NULL,'','',1,10,1);
INSERT INTO "anliegen" VALUES(12,'Kleine Verletzung','pflaster','akut',NULL,NULL,'','',1,11,1);
INSERT INTO "anliegen" VALUES(13,'Etwas anderes Akutes','notiz','akut',NULL,NULL,'','',1,12,1);
CREATE TABLE anliegen_woerter(anliegen INT NOT NULL REFERENCES anliegen(id), wort TEXT NOT NULL, norm TEXT NOT NULL, PRIMARY KEY(anliegen, norm)) WITHOUT ROWID;
CREATE TABLE bedarf(terminart TEXT NOT NULL, gruppe INT NOT NULL, ressource INT NOT NULL REFERENCES ressourcen(id), PRIMARY KEY(terminart, gruppe, ressource)) WITHOUT ROWID;
INSERT INTO "bedarf" VALUES('akut',1,1);
CREATE TABLE einstellungen(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
INSERT INTO "einstellungen" VALUES('pruefwert','v1:pHsG12zVR03EYwxZY77NeFAZvVgjC6Pj1I8bDQM4Xn4jvv+6iaYKRxniRjtZo67aYmckyQvOrUuIukIpmLTdHraAY0UixDIlmWop3d9UFChk1UdjFWnQT8n1ciNy1QozWePdQ6yD4D4=');
INSERT INTO "einstellungen" VALUES('t2med_sperren','1799740800');
CREATE TABLE fenster(id INTEGER PRIMARY KEY, muster TEXT NOT NULL, ressource INT NOT NULL, wochentag INT, von INT, bis INT,
  frei_ab_tage INT, frei_ab_uhr INT);
INSERT INTO "fenster" VALUES(1,'normal',1,1,600,660,NULL,NULL);
INSERT INTO "fenster" VALUES(2,'normal',1,2,600,660,NULL,NULL);
INSERT INTO "fenster" VALUES(3,'normal',1,3,480,540,NULL,NULL);
INSERT INTO "fenster" VALUES(4,'normal',1,4,600,660,NULL,NULL);
INSERT INTO "fenster" VALUES(5,'normal',1,5,600,660,NULL,NULL);
CREATE TABLE fenster_arten(fenster INT NOT NULL REFERENCES fenster(id), terminart TEXT NOT NULL, hoechstens INT, nur_team INT DEFAULT 0, PRIMARY KEY(fenster, terminart)) WITHOUT ROWID;
INSERT INTO "fenster_arten" VALUES(1,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(2,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(3,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(4,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(5,'akut',NULL,0);
CREATE TABLE folgearten(terminart TEXT, folge TEXT, mindestens INT, hoechstens INT, einheit TEXT CHECK(einheit IN ('tage','werktage')), PRIMARY KEY(terminart, folge)) WITHOUT ROWID;
CREATE TABLE grenzen(terminart TEXT, versicherung TEXT CHECK(versicherung IN ('gesetzlich','hzv','privat','unbekannt')), je_quartal INT DEFAULT 0, PRIMARY KEY(terminart, versicherung)) WITHOUT ROWID;
CREATE TABLE kontingent(fenster INT NOT NULL, tag TEXT NOT NULL, terminart TEXT NOT NULL, nr INT NOT NULL CHECK(nr >= 1), termin INT REFERENCES termine(id),
  PRIMARY KEY(fenster, tag, terminart, nr), FOREIGN KEY(fenster, terminart) REFERENCES fenster_arten(fenster, terminart)) WITHOUT ROWID;
CREATE TABLE muster(kennung TEXT PRIMARY KEY, name TEXT, regel TEXT CHECK(regel IN ('normal','quartal_anfang','quartal_ende','ferien','hand')), wochen INT DEFAULT 0, zeitraeume TEXT DEFAULT '[]');
INSERT INTO "muster" VALUES('normal','Normal','normal',0,'[]');
CREATE TABLE nachrichten(id INTEGER PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('neu','verlegt','absage')), fassung INT NOT NULL,
  job TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler','zurueck')), meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '');
INSERT INTO "nachrichten" VALUES(1,1,'neu',1,'20261224-210008-b1d521b7b8f4','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(2,2,'neu',1,'20261224-210008-f5bff1fc3ecc','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(3,6,'neu',1,'20261224-210008-3cb476a11a94','wartet','',1799740800,'x');
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);
INSERT INTO "personen" VALUES(1,NULL,'b07cdf8899bcfa33f8c1f268e2035dcd1f52d3d4b2588fb875366fbeab6c767a','v1:RdinaegxnedqnwsF2vKP72Fxrz7s3yUvgmIHy5eSYJ9yXS9UU7+e1r907tT2kZGy+qMpnP3wnd5IqmnqqHmItgjOHf99IvN9juBbR5keGD02QInPFnrwSp9uZEb9TnLEGkYoC0z9fBNC9LUB0dYjb2Se9KXN','2027-01-12');
INSERT INTO "personen" VALUES(2,NULL,'ba87cbdc0c3c2a8183e1c23eb26a8eb87524718266ae9ae6bf9e1ae40ac64fbf','v1:alyrElDuNNn+JWZEAI3hI+m7V3w+T0+uEW0InZ/sZqZLnkwUt75i9m23MW0uV8Tpo7+PdMlUmFZ4UaYbyMyLnrGkeBJlCEDW6asW/pMq1dJdZx/OIEfhLnJuIL32acWk5XA0hXjRWImQpqByycfVW34At4y0FA==','2027-01-12');
INSERT INTO "personen" VALUES(3,NULL,'5e60bda981de532311252c8ac2b9d8eb97ea6ae41113b6214090a3df4f399b82','v1:BpsfRcE/xgBvHc4bD2PwvWDtW4rmikreFcCT+Xs5NH0+MwNso03D2Xm5Sjjh2rg7F9UozfpI44QwpLQ9uDJ4pL8KfKDoyXsrS5v/m7fqxYhfrHQnxdCacRS2WxwSEZnVNzQQ9hYfz59b8i78ONYKyIKJ','2027-01-12');
INSERT INTO "personen" VALUES(4,NULL,'c5d736c332c8fdde0f44b6c260a1efddf01e5cfd7ab9cc6faff0984a35814ef5','v1:1v6nVcrgWWVTv7phKc38DIBIz1m02grQAS3xiN4Ofa0TsIbzyYvAyhr9FX31rxMyU4CIsw5vGhY4zMxtsIki4nq2lV4Kp58BiEvF1xnvWHE9CQT1+N2a/MsKv3LurrhVzJ6dZPKt75oK7UwTtZO7786SP++s','2027-01-12');
CREATE TABLE ressourcen(id INTEGER PRIMARY KEY, art TEXT NOT NULL CHECK(art IN ('praxis','person','raum','geraet')), name TEXT, login TEXT DEFAULT '', spuren INT DEFAULT 1, aktiv INT DEFAULT 1);
INSERT INTO "ressourcen" VALUES(1,'praxis','Praxis','',1,1);
CREATE TABLE rueck(id INTEGER PRIMARY KEY, login TEXT NOT NULL, aktion TEXT NOT NULL, termine TEXT NOT NULL, nachrichten TEXT NOT NULL, zeit INT NOT NULL,
  gesperrt TEXT NOT NULL DEFAULT '');
INSERT INTO "rueck" VALUES(1,'carla','absagen','[5]','[]',1799740800,'');
CREATE TABLE rueckfragen(id INTEGER PRIMARY KEY, person INT NOT NULL, grund TEXT, seit INT, stand TEXT DEFAULT 'offen', weg TEXT, ergebnis TEXT, wer TEXT, zeit INT);
CREATE TABLE serien(id INTEGER PRIMARY KEY, terminart TEXT, person INT, regel TEXT, anzahl INT, wer TEXT);
CREATE TABLE sperren(id INTEGER PRIMARY KEY, person INT NOT NULL, rueckfrage INT NOT NULL REFERENCES rueckfragen(id), von TEXT NOT NULL, bis TEXT NOT NULL,
  begruendung TEXT NOT NULL CHECK(length(begruendung) >= 10), wer TEXT NOT NULL CHECK(wer <> ''), aufgehoben INT, aufgehoben_wer TEXT, CHECK(bis > von AND bis <= date(von, '+12 months')));
CREATE TABLE tage(tag TEXT PRIMARY KEY, besetzung TEXT DEFAULT '' CHECK(besetzung IN ('','knapp','normal')), online_aus INT DEFAULT 0, gesperrt INT NOT NULL DEFAULT 0, wer TEXT);
INSERT INTO "tage" VALUES('2027-01-15','',0,1,'x');
CREATE TABLE termin_anliegen(termin INT NOT NULL REFERENCES termine(id), anliegen INT NOT NULL REFERENCES anliegen(id), PRIMARY KEY(termin, anliegen)) WITHOUT ROWID;
CREATE TABLE terminarten(
  kennung TEXT PRIMARY KEY, name TEXT NOT NULL, farbe INT, symbol TEXT, pos INT, aktiv INT NOT NULL DEFAULT 0,
  dauer INT NOT NULL CHECK(dauer % 5 = 0 AND dauer BETWEEN 5 AND 240), puffer_vor INT DEFAULT 0 CHECK(puffer_vor % 5 = 0), puffer_nach INT DEFAULT 0 CHECK(puffer_nach % 5 = 0),
  takt INT DEFAULT 5, fuehrt TEXT DEFAULT 'praxisherz', t2med_typ TEXT DEFAULT '',
  online INT DEFAULT 0, telefon INT DEFAULT 0, vorlauf_min INT DEFAULT 15, vorlauf_tage INT DEFAULT 14, homepage_anteil INT DEFAULT 50,
  bestaetigung TEXT DEFAULT 'sofort' CHECK(bestaetigung IN ('sofort','pruefen')), dringend INT DEFAULT 0,       -- dringend = nie wegen Sperre oder Grenze abweisen
  fuer_wen TEXT DEFAULT '{}',                       -- JSON: bekannt, versicherung[], alter_von, alter_bis, geschlecht
  knapp_art TEXT DEFAULT '' CHECK(knapp_art IN ('','anteil','hoechstens')), knapp_wert INT DEFAULT 100,
  aendern_bis INT DEFAULT 60, warn_minuten INT DEFAULT 1440, warn_text TEXT DEFAULT '', aendern_hoechstens INT DEFAULT 3,
  hinweis TEXT DEFAULT '', vorbereitung TEXT DEFAULT '', erinnerung TEXT DEFAULT '[]', bogen INT);
INSERT INTO "terminarten" VALUES('akut','Akuttermin',6,'thermometer',0,1,5,0,0,5,'praxisherz','',0,0,15,14,50,'sofort',1,'{}','',100,15,0,'',3,'Nur Akutabklärung, keine anderen Anliegen.','','[]',NULL);
CREATE TABLE termine(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL,
  stand TEXT NOT NULL CHECK(stand IN ('halten','vorgemerkt','gebucht','da','fertig','nicht_erschienen','abgesagt','verlegt')), halten_bis INT, eingeschoben INT DEFAULT 0,
  quelle TEXT CHECK(quelle IN ('homepage','telefon','team')), person INT REFERENCES personen(id), sicher INT DEFAULT 0, daten TEXT, nummer_hash TEXT, link_hash TEXT,
  ersetzt INT, geaendert INT DEFAULT 0, fassung INT DEFAULT 1, serie INT, verbund INT, verbund_nr INT, fuehrt TEXT DEFAULT 'praxisherz', fremd_kennung TEXT);
INSERT INTO "termine" VALUES(1,'c29ec6441715bed0fd561ce885bc3d30','akut','2027-01-12',1799744400,1799744700,'gebucht',NULL,0,'team',1,0,'v1:9ZTpvND8Z2y5N/3mM8tDbvA7EEHZfnNvfKgcZ5z7i259cfQheQPWdEej25RNRq8hkDH7joK28AxE13CJLrhXgbvbUbfQYBaOXZYjCSfyna1L2ELP+jpOvPs/xl400XfGqN00hjFv5pgqwliBszFhKpRvrn/hD70n3isjbvQUV0wikIlHME6hyO4kDZ5AwAukoh0m10DEq9bZU8AfmjBRPQ==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(2,'47ae8b4a809f79a17f626d61d85d8c6b','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'team',2,0,'v1:qgwDtbfZT30wSQAo9ahCcvnJ4/hvAR7zPeD4stvrto9TQFzPClXWR5QMzOVT/zuwQlD1d2q7trp8ixi11K7JJ+pculcC4mrslJ+TukxunX4tgLERJieiNIbgYyDrVaIk3r2k55Yf89vqzJd0Ja/s17eRKwrmZSUohwP1be3Zmpx2cwG0Bfg/BgOTJuMBi/hf+x8g8sKV+fEjTqFOML8W/w==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(3,'c9d45f2f3164e95ebe9ed51c3e4941fe','akut','2027-01-14',1799917800,1799918100,'verlegt',NULL,0,'team',2,0,'v1:F90rg2l2SjK9dP5ZBmKmAVB6psdYFa4Atd+n0cdyPJKnqmxXNGQUFenyRGdOqLSPtDPQW6aHDHh1a7yss+1HLLdCpSbkXudASCH2cB0JRN+wqPi6aJ+kqZ4SFH8jdWQBoR0X5kYXFgiCtUSU66Ka1yHTeYuZ1WLqNa0XzSb/dzbWssaY5OLt44YfxxYQ0fJEtfGoBkRQaG3j06XC1B0OyA==',NULL,NULL,2,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(4,'ccb29f7d12a697d5e674a69e204f3a80','akut','2027-01-14',1799918400,1799918700,'gebucht',NULL,0,'team',2,0,'v1:cP1wk7sNbodLRvIuRx+QwyxO5Of4AXTwKnlRH0pXhip/MrsV7zJFuX/muJhN/Hl0JKO6I+1CjUznrtDRvUrnFZU0McBdK45VK+wB+6p8inNuNMYWAxrJ6H1oqPin2FcdrOmJFTsCrCfxlKBBrIP3Li2S1m+j7EeYa7+9hyVI4eCuHZHTiOdx5KcwaHU3wn++9s8FVnJGD5/Rxo+Seyv4AQ==',NULL,NULL,3,0,3,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(5,'da4a7663df3f7f003208e8464c931178','akut','2027-01-12',1799745000,1799745300,'abgesagt',NULL,0,'team',3,0,'v1:u1pIwh1zI4e64tHfUheS/gC2BNMQi8+e6RSBgDRWcr/px97OT8CwY2l2oPP2tBiHxnjJHjnPc603mOVX0vHXlfulqJ6psutLGhvdYcB4FkMJ6ylVafEbJ2VShtxtOGWu0QsSR9wuiJ0UrGIbbKy5u7gT08yCM9aZuJvjqKbKm2bcD9SZ0ZX1/2m2Bq/jPLeOXnr8tXhW8ZVYgvEEgqb1IQ==',NULL,NULL,NULL,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(6,'cbfb46a9696e3411bf5f58487aaa3307','akut','2027-01-12',1799745300,1799745600,'gebucht',NULL,0,'team',4,0,'v1:9kf+Z1yG7brCiDhf6PYPcjk06O42TxzhDgP0dUDuyTPDImQup8KH+g7Fl8js1Hu139X0uImwelu7NMBIiwsQKY3xtTO4EDwr+QgmpuCM8AgXHTYZNoqzsKKvpGePey6ZoVGLus60PQ6oLHWlwfRoFOymzKG45nY7n/TWq5jmmpau81CPpt+bSylo26Z8+idTcv4D0R4oO/CLi3PYZCwe0Q==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
CREATE TABLE uebergaben(id TEXT PRIMARY KEY, login TEXT NOT NULL, daten TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID;
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT);
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);
INSERT INTO "verlauf" VALUES(1,1,1,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(2,2,2,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(3,3,2,1799740800,'x','verlegt','v1:E0LpiVsRpuC6y6LKWIkAHfK2l0QphtcITKiMcBOf91ziStMdNRn7CA3wis0CEeYdnR03WPIhLA==');
INSERT INTO "verlauf" VALUES(4,4,2,1799740800,'x','verlegt','v1:iyjDyFIlIxjFW1hYadxSlWCiRYiyGSEQicgpMzS7xp9cwKLsAGKyBI/ZTUXvfY7WPLtx8MQIRQ==');
INSERT INTO "verlauf" VALUES(5,5,3,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(6,5,3,1799740800,'x','abgesagt','');
INSERT INTO "verlauf" VALUES(7,6,4,1799740800,'Carla','vergeben','');
CREATE TABLE vorgaenge(vorgang TEXT PRIMARY KEY, termin INT NOT NULL UNIQUE REFERENCES termine(id), fuer TEXT NOT NULL DEFAULT '', fassung INT NOT NULL DEFAULT 0, gemeldet TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
CREATE TABLE warteliste(id INTEGER PRIMARY KEY, person INT, terminart TEXT, daten TEXT, von TEXT, bis TEXT, zeiten TEXT, stand TEXT, angebot INT REFERENCES termine(id), angebot_bis INT);
CREATE TABLE wochen_wahl(montag TEXT PRIMARY KEY, muster TEXT NOT NULL, wer TEXT, zeit INT);
CREATE TABLE zaehler(id INTEGER PRIMARY KEY, person INT NOT NULL, tag TEXT, was TEXT CHECK(was IN ('termin','verschoben','verschoben_kurz','abgesagt_kurz','nicht_erschienen')),
  terminart TEXT, termin_kennung TEXT, entschuldigt TEXT DEFAULT '', UNIQUE(termin_kennung, was, tag));
CREATE TABLE zellen(ressource INT NOT NULL, spur INT NOT NULL, zelle INT NOT NULL, art TEXT NOT NULL CHECK(art IN ('termin','puffer','homepage','wird_geholt','gesperrt')),
  termin INT REFERENCES termine(id), PRIMARY KEY(ressource, spur, zelle)) WITHOUT ROWID;
INSERT INTO "zellen" VALUES(1,0,5999148,'termin',1);
INSERT INTO "zellen" VALUES(1,0,5999151,'termin',6);
INSERT INTO "zellen" VALUES(1,0,5999728,'termin',4);
CREATE UNIQUE INDEX termine_ersetzt ON termine(ersetzt) WHERE ersetzt IS NOT NULL AND stand IN ('halten','vorgemerkt','gebucht');
CREATE TRIGGER kontingent_voll BEFORE INSERT ON kontingent WHEN NEW.nr > (SELECT hoechstens FROM fenster_arten WHERE fenster = NEW.fenster AND terminart = NEW.terminart)
  BEGIN SELECT RAISE(ABORT, 'Höchstzahl erreicht'); END;
CREATE UNIQUE INDEX warteliste_angebot ON warteliste(angebot) WHERE angebot IS NOT NULL;
CREATE UNIQUE INDEX warteliste_person ON warteliste(person) WHERE stand = 'angeboten';
CREATE TRIGGER sperren_nur_nach_rueckfrage BEFORE INSERT ON sperren WHEN NOT EXISTS (SELECT 1 FROM rueckfragen r WHERE r.id = NEW.rueckfrage AND r.person = NEW.person
  AND r.stand = 'fertig' AND r.ergebnis = 'sperren' AND r.wer <> '') BEGIN SELECT RAISE(ABORT, 'Erst Rückfrage abschließen'); END;
CREATE INDEX termine_tag ON termine(tag);
CREATE INDEX termine_person ON termine(person);
CREATE INDEX personen_name ON personen(name_hash);
CREATE INDEX zellen_termin ON zellen(termin);
CREATE INDEX kontingent_termin ON kontingent(termin);
CREATE INDEX verlauf_termin ON verlauf(termin);
CREATE INDEX nachrichten_termin ON nachrichten(termin);
DELETE FROM "sqlite_sequence";
INSERT INTO "sqlite_sequence" VALUES('termine',6);
COMMIT;
PRAGMA user_version = 2;
