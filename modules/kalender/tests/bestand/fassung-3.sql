-- Bestand der Datenbank-Fassung 3, erzeugt mit dem damaligen Modul (Kalender 0.1.0-beta.3); nur erfundene Daten, verschlüsselt mit dem Schlüssel der Tests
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
INSERT INTO "einstellungen" VALUES('pruefwert','v1:YYUXEsboLFaRypthV7rCIorI/JZq7S0l6DjW9ExkENx62g/rZGgzDCKpWKqU9y+TBdGPvHWOnJDb8lXHEIxiMTDkld0xIchyZERjM0cTwY8dbpjVCw5y6Hlam4QUpPrmLjrScYSIiKY=');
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
INSERT INTO "nachrichten" VALUES(1,1,'neu',1,'20261224-210008-59ed789550ad','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(2,2,'neu',1,'20261224-210008-830067784c54','gesendet','',1799740800,'x');
INSERT INTO "nachrichten" VALUES(3,6,'neu',1,'20261224-210008-3a32c4af84ca','wartet','',1799740800,'x');
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);
INSERT INTO "personen" VALUES(1,NULL,'09c9a0d6ffa7acb5f8453689b3fcd99c888ae76471c01c54d47a128f0ca2076a','v1:gvmmFlXEOdeKO5ZaPagydfFGd+3vkf4awZf3+xDuN18N8FLoCibgRI1PnUfNPdZUpAVMQxIduOWXlYjnrkInxtbgB4i+NYkUHRtNcwnmG5AdeSLrRjaaPpaC+0EALAwWGBtAEswNqH+AXYC7VCTeRd9RIDkG','2027-01-12');
INSERT INTO "personen" VALUES(2,NULL,'a54744362f91b0eb9c9c32d88f80f571d3fe8e18875fbf22d0a8343b439b6601','v1:uYSTly3bhupjS2PGxFHErBdGkFGJp8xuyaLvxx9JoaixXwSdn0UWb1kJB4UgVY6+sS9+MHYaG/65yQemDmcugIWW9sY4PzDiiaOYzKMh/V8VqmLnAD13uoMq9jsz3pGUKDpeSDBmnuEyWuJhPBs+Ud4i/F5Mlg==','2027-01-12');
INSERT INTO "personen" VALUES(3,NULL,'35169dc839f558a2239558018804c46ff6a41fdab4a8efc058b907325aab55ee','v1:pExtRu+hOjJ2kzZW7R3CvBoim/Ycbmr7QzGJ5ICirUMkSnSE8dEuFFSbqvzXOybwjzvPDbBfKosvDe8P7obkO2E3H3fvHseHfc1KJT6he+xycMuFyC2Rbx/U4Fp4imVEac7lXrczX6+kK3sClkPSojto','2027-01-12');
INSERT INTO "personen" VALUES(4,NULL,'a93aa90fb0a9cac4dc3416630b4290a76645d2b1d94cc070496bb5531383e9fb','v1:LcHezHd5cK/iB4Ybt9ruEuArohFXiQVtbxBEDiMm1idl4zaVgnn9RbU0pyGx8rqrZOQqqUR5o8xUCDsSXqkyXWvunSRZ6hS7lwCQopJQp0dAmq1DQ9X9UpQ9dENjxJmws4nqSJ6oNywJScbOZKQRssRHWwCO','2027-01-12');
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
INSERT INTO "terminarten" VALUES('akut','Akuttermin',6,'thermometer',0,1,5,0,0,5,'praxisherz','',0,0,15,14,50,'sofort',1,'{}','',100,15,0,'',3,'Nur für akute Beschwerden, keine anderen Anliegen.','','[]',NULL);
CREATE TABLE termine(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL,
  stand TEXT NOT NULL CHECK(stand IN ('halten','vorgemerkt','gebucht','da','fertig','nicht_erschienen','abgesagt','verlegt')), halten_bis INT, eingeschoben INT DEFAULT 0,
  quelle TEXT CHECK(quelle IN ('homepage','telefon','team')), person INT REFERENCES personen(id), sicher INT DEFAULT 0, daten TEXT, nummer_hash TEXT, link_hash TEXT,
  ersetzt INT, geaendert INT DEFAULT 0, fassung INT DEFAULT 1, serie INT, verbund INT, verbund_nr INT, fuehrt TEXT DEFAULT 'praxisherz', fremd_kennung TEXT);
INSERT INTO "termine" VALUES(1,'906f61bc12a13e88070d77f66f7bcc56','akut','2027-01-12',1799744400,1799744700,'gebucht',NULL,0,'team',1,0,'v1:/ozt9aIGGCAYMBD8YcMjfDDki7DHazZSqOMGDbojavIXWy3gZy73zMBW0mFfERh8TQs1LMbyOcUHdgqmqPZxNwm6mpoNV6wQPPHM68rb/YO6hsmSdzv3KdMjd8lfjj2mgKFtNC68s2DU78ePkvuEr4tw+H/qAYjzO21HEXeAdH3jKh773q0a6wLMuEmHiqEgwQcnPoDdin/+mcjI0EtfBA==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(2,'b81361b91c68ce6b2300b066583cf287','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'team',2,0,'v1:ukKTbnFHxgLac+Xii4YzGOPcr/RuvyrTGg/xPbJPEjhdJ4xAGTamyQQWtwWTh64SqASligE+JuvxzjCs706BR+08RyiYs9AN+pBmlZBtjVftqwEjOyDTdVcERqw+yBU9uqPcjO51TtglO5coH+CPeRqK3wriEKEVMLFWsZnj1zj7ATtPU+No576wPe8pa5RWMOl1GW482lZc7WcfKX9EEQ==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(3,'b9e7b755654ba7cd7ee1218bfdd077f5','akut','2027-01-14',1799917800,1799918100,'verlegt',NULL,0,'team',2,0,'v1:K7vr6uvWDAaL+/iAgRU+Gvq28FGdCSM0rsfwdMBnreb14VJvCTDuCE19xKtXnI2V0b7C1AZtXIdLuDH7e0C43tTmlJiPtnjnnd3KSGzP5l78kTSKel98uwJO3jCH9SUO20JZoaYclRn+NbfPveZXLE0kAcAuw16dHX/zT1K4BaFzXl8YEt0zDtj5IoSvuYqLT8je9zBi40SPng9wi+w5bw==',NULL,NULL,2,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(4,'f896920d67a081840bbcc0417a737cb9','akut','2027-01-14',1799918400,1799918700,'gebucht',NULL,0,'team',2,0,'v1:NGz/PWOhQbMLV2KmyDl/r7f8Jdg/jA8XJtxT2iJwxJQvKj8H1m6b6m7aWlBcATMOk87M+dCXe65eEtqMofXQp4Wacg34143pTvRAKO6yLqXOcI3WTAOKNEgQ8zcVm3aa3Yll8u+kqlPQ1/34gfGeo22lszx3maNDrptKJv60naStgYhBXkEhV7WaUwhbsqQdiHqbLG4Z79zs3SdH9d82BA==',NULL,NULL,3,0,3,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(5,'65c2c0492bde08170357dc2307168882','akut','2027-01-12',1799745000,1799745300,'abgesagt',NULL,0,'team',3,0,'v1:6Wgvyfx/roqJH6jUCIHqFHjv04tV1KUDvv+CrWjVbk0cvLq53B9RtQKNR/72D1N2UdgX3ZxaYOpcdiEaMbzPXdudAWuBtjELRYjFTn+7IBdyQJo+P4JPADiXdHTBHwEiKZdFCNd6UxilaOaJpQxhZfNm5v1WDPiFyvWR8urBlPTFFIUTT4+MZgdu+1D1vCmTv6THdn7O4oD/gXOhOvdawg==',NULL,NULL,NULL,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(6,'108797daf788eeb6611e39986540b70f','akut','2027-01-12',1799745300,1799745600,'gebucht',NULL,0,'team',4,0,'v1:n3VM7ve6RqxS8JMhgeIVVN3gvIbhp6FcnqJkvlBzPvu+T/K50bOot6EOF2hc7qdyXX0ZJ/ZfIKPfsMcBh2uO1jNcZ0ZED1lYx1TP31knXpxxBzY7dPVPevxJbijJWJUu637o3Rfdoniw5CN8duCOcJSBdP1mLwl9aA0TgdvFvFHPSwEfjc8lMUbwNOZpEpBmJ5rq5Zelor6LMsVbvD1XfA==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
CREATE TABLE uebergaben(id TEXT PRIMARY KEY, login TEXT NOT NULL, daten TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID;
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT);
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);
INSERT INTO "verlauf" VALUES(1,1,1,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(2,2,2,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(3,3,2,1799740800,'x','verlegt','v1:aqUWoMRciCtFAHmGRtxL8JAkp1uZAHpewdtgKbuL0L3x3p1UHDO9OWKhpBh+exFvGa5JUFOpfw==');
INSERT INTO "verlauf" VALUES(4,4,2,1799740800,'x','verlegt','v1:AT8uh+VqYt6btzgfwpq5LUP2/7fZIaejyJYsxw7xbz78kfkJGFYlhFl4n5S5YcMWJb5PbSqudg==');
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
PRAGMA user_version = 3;
