-- Bestand der Datenbank-Fassung 1, erzeugt mit dem damaligen Modul (Kalender 0.1.0-beta.1); nur erfundene Daten, verschlüsselt mit dem Schlüssel der Tests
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
INSERT INTO "einstellungen" VALUES('pruefwert','v1:7PxgK7IKt1YEun1Hs5svyFHhAY2cWa23EhGeCfiy6zid7u9nkodE/pHp/szqMg3U8ccgMxdN0131G6TBRJG8dWLJrg49zq/CfK584I1871UxE2Jh3QqJ3WXdWjtpHNavp61LhWEAkmk=');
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
INSERT INTO "nachrichten" VALUES(1,1,'neu',1,'20261224-210040-e2d628c24e84','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(2,2,'neu',1,'20261224-210040-030f6095426e','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(3,6,'neu',1,'20261224-210040-61c1efbd120a','wartet','',1799740800,'x');
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);
INSERT INTO "personen" VALUES(1,NULL,'34fa7da625b091ef9a893726231b18af7bd65c12c7f9fa704fe3a1e48482f80c','v1:RFOE7/HXsF362cq5GW0Sn6e9YHhWFF/ngg2LQfQ/MgZEWZ5FME2CvHwigng3FtAz5SMaBcyC9HHYSkKEHS+cOwAyZbSZVm3c86At9RT2kHAimcfQ+jMrOA1v7C0NjI01/sQPdbXmNuP6dv8zqWgaKTxquoEt','2027-01-12');
INSERT INTO "personen" VALUES(2,NULL,'5d83bcb25759adc0ba80d4365a59b96ac79b33db17679ffb1c3d6c03d210747e','v1:nhOA1uEdm+LkkyAtCc75rIMoosePebT/ZKk+NOYpnBW6qfZMK38KgeW5A4FjS3OrU0P4XAnhjjDuE2/N4cOFKyIfLBSN080Ejt+4yoQXhT9tYHMgm6jOfElillpKaIe8RqwXajcTIJPxSJVjVJv5cKpoOf62gQ==','2027-01-12');
INSERT INTO "personen" VALUES(3,NULL,'1d77784e6ccbe31c781fafb5f7675bf896580139f13cc7d944ebccca74af9ad5','v1:Wfzg2A+3tYbmHugQtZbdMWYgQQBgNq+JzLsCbphYvDlzD8O7Qc+1kf+BWMjVxe3NtSXJfl/OGQr1ji1LFNMYvF8eJ7oxMAg8b6QvSfcUduTeNoQKp5GD1s8Ti2G13aZvL4j2o4H2aZjKCwzh4t49QMON','2027-01-12');
INSERT INTO "personen" VALUES(4,NULL,'89a727d149c244c5bde28d4354253bae2d54e9760cd76e273d9f38ce35415784','v1:JKt5ZTyygp1vB6in/zaKIWXojQVe/DypN8zTzzj2gywBj2uAlC13/4KFi8MgPSOk+cmZDvFjP2bPxtZiaEC7+ZMyngn9kVok2JnH0OV24wE5Kz0ssnY3v+cD+5s5qBX+uoSctCWQ9MdB/g1RytuSfVy6dFuA','2027-01-12');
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
INSERT INTO "termine" VALUES(1,'8d36a892785421614b54462a6e0329e9','akut','2027-01-12',1799744400,1799744700,'gebucht',NULL,0,'team',1,0,'v1:UhVnVkEORdMrnvQq41JX+iLIdCPoeHWPZYfiFAv+VOEglMz92tXp88ng6z43j2kd2A5JV/uNKQKvBzi6K19mpgtPLd7+YusxM7eUVoj/GwXnRHG84rKdFXP4t0gOmCzhzH5SAP7sAkWqbm+goWqjcq4cRK85app8QSDmZ8mQuAJTR6zdt9rg/eIF5FM1tFqVhcsWVlWIevEmYk8BystviA==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(2,'a6524b1717624bebd554801a4636df41','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'team',2,0,'v1:gUueqw8mmLJgWWnWNI6ZCqkj9TD4PXaSZQ+DH4HZR4TLegOZN5YbHmFEEFD0N1ROya0ZNuXsaLbdbvg2w+EeqZ5oh1rGb0JeNXsy5HO518WsMLwBd4r7LjzpGF2Nww0t6P09shFhUmafEFnPyjzlmpNAEjVldrDETHmXQ9m3k6fAVVCl5/4nIttpIVCRM0vxCgFppjNg6+i5sPyau3tZzA==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(3,'9f01da85dd3402140f27c1d4bfc4f8f1','akut','2027-01-14',1799917800,1799918100,'verlegt',NULL,0,'team',2,0,'v1:YEj9ch52h0ZSj3e0uY0pIZf5n9Sr4tlabBWFlMFL7rwgX8QHbiiiipc7UVulRE2xWIOnHczRECeER6fOuT8mKe2xRXDna0i9dahTyc9HagNZDFAv3HpKGVCjx7UOvegn25uZsIxyGGi57t2ibRPKtDvu9GrNoAdkCWiBUlrak8gCW8mwzkO9/beFknHCWskFf+M4Ib5OBi7vfE/r1JO/wg==',NULL,NULL,2,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(4,'86cc32f5783e22580aeaea62d20a20b2','akut','2027-01-14',1799918400,1799918700,'gebucht',NULL,0,'team',2,0,'v1:QMQiwWWbWmn2jZoy0b6wsKSkV/LQZp53ZhE+h1gxoFqaYMGVtyLElJnBD/YfyGaCqXYvpZaNigKTGeY/rYMM7hoCKoTKyDMobo73PFM30XI+VPD+A0tWrO705Q7eCl25cY91+y4e/Kgm3jhGZl2CG9uw6qOhj+plOIoKWSnUF4qswLPsJZ+/Y9OK9Sjpa0qHTsvgLlQrIzZv/kLFURfITw==',NULL,NULL,3,0,3,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(5,'66eec01f38b364db4bbdfdfefa191b01','akut','2027-01-12',1799745000,1799745300,'abgesagt',NULL,0,'team',3,0,'v1:2W2rzLQyphc6q5pAMQEIvGfw1re3NcSzoO3C8IlKyracAh6pSD/vI7L2yZiIy4Pp2xnPBE6SK7q8bOX8GXycLnwy6Jmafv+iNfoRe/iyqNsAXu4rQyEPWriQUT0w57tKFRobdxV8J2AVBQfMn5YtCTY8HpLMYUAImMiLVJ1+Li+fDsh9XSjJYN16Qs4zKu/8Z63dIUirkRWiuom9pQ6UXA==',NULL,NULL,NULL,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(6,'dd9e07ed7064fd0c0489393ac762040c','akut','2027-01-12',1799745300,1799745600,'gebucht',NULL,0,'team',4,0,'v1:SDJ3oKSZubx0NnI5aZC6o9u8kKh81hDlvLhA1CZP3de7LXEKnQrszV0sGTH1zevnap20voRXhF3y2FyesvbZv5lNSsmMNUOgWHPSw2G7kDF02tErvruRAh26ar/Uq1Na/50iXHHYSnZO/PjqQJ3IcxRla/aaD6Nmh4Vwh4V+W3McLnISostWf0kg2FvdEziK4MKcJ+L38zAPis2n2nILew==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT);
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);
INSERT INTO "verlauf" VALUES(1,1,1,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(2,2,2,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(3,3,2,1799740800,'x','verlegt','v1:BP57Dc2iqi+7yNhZhUk9jRcjHZosJXWfk8lbuh0r9bxsYX+2TXyR6RkwVUh5bnJoWsv76RoXMw==');
INSERT INTO "verlauf" VALUES(4,4,2,1799740800,'x','verlegt','v1:2BovjvZG3YOBpRxjFgomg0rXOp+rZFu6ybOGueskqm9KHwVTSN1MlJjOrAaWLdD4uZh6fSmJBw==');
INSERT INTO "verlauf" VALUES(5,5,3,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(6,5,3,1799740800,'x','abgesagt','');
INSERT INTO "verlauf" VALUES(7,6,4,1799740800,'Carla','vergeben','');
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
PRAGMA user_version = 1;
