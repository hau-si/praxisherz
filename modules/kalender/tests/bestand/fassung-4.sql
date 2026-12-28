-- Bestand der Datenbank-Fassung 4, erzeugt mit dem damaligen Modul (Kalender 0.1.0-beta.4); nur erfundene Daten, verschlüsselt mit dem Schlüssel der Tests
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
INSERT INTO "anliegen_woerter" VALUES(1,'corona','corona');
INSERT INTO "anliegen_woerter" VALUES(1,'erkältet','erkaeltet');
INSERT INTO "anliegen_woerter" VALUES(1,'grippe','grippe');
INSERT INTO "anliegen_woerter" VALUES(1,'infekt','infekt');
INSERT INTO "anliegen_woerter" VALUES(1,'nebenhöhlen','nebenhoehlen');
INSERT INTO "anliegen_woerter" VALUES(1,'schlapp','schlapp');
INSERT INTO "anliegen_woerter" VALUES(1,'schnupfen','schnupfen');
INSERT INTO "anliegen_woerter" VALUES(2,'halsweh','halsweh');
INSERT INTO "anliegen_woerter" VALUES(2,'kratzen im hals','kratzen im hals');
INSERT INTO "anliegen_woerter" VALUES(2,'schluckweh','schluckweh');
INSERT INTO "anliegen_woerter" VALUES(3,'schüttelfrost','schuettelfrost');
INSERT INTO "anliegen_woerter" VALUES(3,'temperatur','temperatur');
INSERT INTO "anliegen_woerter" VALUES(4,'dünnpfiff','duennpfiff');
INSERT INTO "anliegen_woerter" VALUES(4,'kotzen','kotzen');
INSERT INTO "anliegen_woerter" VALUES(4,'magen darm','magen darm');
INSERT INTO "anliegen_woerter" VALUES(4,'mir ist schlecht','mir ist schlecht');
INSERT INTO "anliegen_woerter" VALUES(4,'übel','uebel');
INSERT INTO "anliegen_woerter" VALUES(4,'übelkeit','uebelkeit');
INSERT INTO "anliegen_woerter" VALUES(4,'übergeben','uebergeben');
INSERT INTO "anliegen_woerter" VALUES(5,'bauchweh','bauchweh');
INSERT INTO "anliegen_woerter" VALUES(5,'magen','magen');
INSERT INTO "anliegen_woerter" VALUES(5,'regelschmerzen','regelschmerzen');
INSERT INTO "anliegen_woerter" VALUES(6,'hexenschuss','hexenschuss');
INSERT INTO "anliegen_woerter" VALUES(6,'ischias','ischias');
INSERT INTO "anliegen_woerter" VALUES(6,'knie','knie');
INSERT INTO "anliegen_woerter" VALUES(6,'kreuzschmerzen','kreuzschmerzen');
INSERT INTO "anliegen_woerter" VALUES(6,'nacken','nacken');
INSERT INTO "anliegen_woerter" VALUES(6,'schulter','schulter');
INSERT INTO "anliegen_woerter" VALUES(7,'kopfweh','kopfweh');
INSERT INTO "anliegen_woerter" VALUES(7,'migräne','migraene');
INSERT INTO "anliegen_woerter" VALUES(8,'blase','blase');
INSERT INTO "anliegen_woerter" VALUES(8,'blasenentzündung','blasenentzuendung');
INSERT INTO "anliegen_woerter" VALUES(8,'harnwegsinfekt','harnwegsinfekt');
INSERT INTO "anliegen_woerter" VALUES(8,'pinkeln','pinkeln');
INSERT INTO "anliegen_woerter" VALUES(8,'pipi','pipi');
INSERT INTO "anliegen_woerter" VALUES(8,'urin','urin');
INSERT INTO "anliegen_woerter" VALUES(9,'dreht sich','dreht sich');
INSERT INTO "anliegen_woerter" VALUES(9,'kreislauf','kreislauf');
INSERT INTO "anliegen_woerter" VALUES(9,'schwindlig','schwindlig');
INSERT INTO "anliegen_woerter" VALUES(10,'gestochen','gestochen');
INSERT INTO "anliegen_woerter" VALUES(10,'juckreiz','juckreiz');
INSERT INTO "anliegen_woerter" VALUES(10,'juckt','juckt');
INSERT INTO "anliegen_woerter" VALUES(10,'pickel','pickel');
INSERT INTO "anliegen_woerter" VALUES(10,'wespenstich','wespenstich');
INSERT INTO "anliegen_woerter" VALUES(10,'zecke','zecke');
INSERT INTO "anliegen_woerter" VALUES(11,'auge rot','auge rot');
INSERT INTO "anliegen_woerter" VALUES(11,'augenentzündung','augenentzuendung');
INSERT INTO "anliegen_woerter" VALUES(11,'bindehaut','bindehaut');
INSERT INTO "anliegen_woerter" VALUES(11,'ohrenentzündung','ohrenentzuendung');
INSERT INTO "anliegen_woerter" VALUES(11,'ohrenschmerzen','ohrenschmerzen');
INSERT INTO "anliegen_woerter" VALUES(12,'geschnitten','geschnitten');
INSERT INTO "anliegen_woerter" VALUES(12,'gestürzt','gestuerzt');
INSERT INTO "anliegen_woerter" VALUES(12,'hingefallen','hingefallen');
INSERT INTO "anliegen_woerter" VALUES(12,'umgeknickt','umgeknickt');
INSERT INTO "anliegen_woerter" VALUES(12,'verbrannt','verbrannt');
INSERT INTO "anliegen_woerter" VALUES(12,'verletzt','verletzt');
INSERT INTO "anliegen_woerter" VALUES(12,'verstaucht','verstaucht');
INSERT INTO "anliegen_woerter" VALUES(12,'wunde','wunde');
CREATE TABLE bedarf(terminart TEXT NOT NULL, gruppe INT NOT NULL, ressource INT NOT NULL REFERENCES ressourcen(id), PRIMARY KEY(terminart, gruppe, ressource)) WITHOUT ROWID;
INSERT INTO "bedarf" VALUES('akut',1,1);
CREATE TABLE einstellungen(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
INSERT INTO "einstellungen" VALUES('absage_schluessel','v1:jsFSrJr3FY7Tbfh296hsNX5AYfAyIPH6n3lF2AT7hIzR3aj6TtoQ/hhvhCwqh17VALcJidyZsdECc/QJNNnhmTKZM9FaC7A0ywGe1IyvoNsnYMNdk+KzQWlJFA9qUbDr3Jk7m5dhn60=');
INSERT INTO "einstellungen" VALUES('dienst_schluessel','v1:AHhdMLqMo92KwyLJbwGMORV2cnGgzIiJiwZet2ROn3hfoQg5skJrnRZ4LrcTZWmRU8RBawaS55gokS2hwGO9ha8/azZ4kpJMP6naI3f4L7aTqXp+bacz/2oNBXOop21zrZaWSryrzqCt4NeFFDm15942j0fQeiys5GowJcGIgZa4Gx6hOPuIvi3LgJFcRVCr+wl64mqGAUnugSJ/cSgvo+Ui8x5+x3DT');
INSERT INTO "einstellungen" VALUES('online_adresse','https://www.example.org');
INSERT INTO "einstellungen" VALUES('online_art','akut');
INSERT INTO "einstellungen" VALUES('online_folge','1799740800058');
INSERT INTO "einstellungen" VALUES('online_haken.akut','{"name":"x","zeit":1799740800,"zeiten":{"mo":[[600,660]],"di":[[600,660]],"mi":[[480,540]],"do":[[600,660]],"fr":[[600,660]],"sa":[],"so":[]}}');
INSERT INTO "einstellungen" VALUES('online_inhalt','0a10dacbb807cc365b571a82794571a12c76963996e1aa7ad514d5d594936c51');
INSERT INTO "einstellungen" VALUES('online_sammel','2999568');
INSERT INTO "einstellungen" VALUES('pruefwert','v1:RxUwOqbgQJugko0yfO/JrwVne9sIQ9sC2yDhoNwAoV3DuHABpdU6lLnutmOmgoER5niBi6vL4ErTsu6+XHX38k1K36g+ZgBy6tGXeVcd07aSxamNlIc+9WStggej7DEKB6RMesQzEEg=');
INSERT INTO "einstellungen" VALUES('t2med_sperren','');
INSERT INTO "einstellungen" VALUES('woerter_haken','{"name":"x","zeit":1799740800}');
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
CREATE TABLE klaeren(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT, platz TEXT NOT NULL DEFAULT '', buchung TEXT NOT NULL DEFAULT '', grund TEXT NOT NULL, zeit INT NOT NULL, erledigt INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '');
CREATE TABLE kontingent(fenster INT NOT NULL, tag TEXT NOT NULL, terminart TEXT NOT NULL, nr INT NOT NULL CHECK(nr >= 1), termin INT REFERENCES termine(id),
  PRIMARY KEY(fenster, tag, terminart, nr), FOREIGN KEY(fenster, terminart) REFERENCES fenster_arten(fenster, terminart)) WITHOUT ROWID;
CREATE TABLE muster(kennung TEXT PRIMARY KEY, name TEXT, regel TEXT CHECK(regel IN ('normal','quartal_anfang','quartal_ende','ferien','hand')), wochen INT DEFAULT 0, zeitraeume TEXT DEFAULT '[]');
INSERT INTO "muster" VALUES('normal','Normal','normal',0,'[]');
CREATE TABLE nachrichten(id INTEGER PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('neu','verlegt','absage')), fassung INT NOT NULL,
  job TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler','zurueck')), meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '', ab INT NOT NULL DEFAULT 0);
INSERT INTO "nachrichten" VALUES(1,1,'neu',1,'20261224-210009-518a0aa75871','gesendet','',1799740800,'x',0);
INSERT INTO "nachrichten" VALUES(2,2,'neu',1,'20261224-210009-4fed68677536','gesendet','',1799740800,'x',0);
INSERT INTO "nachrichten" VALUES(3,6,'neu',1,'20261224-210009-c25f693591aa','wartet','',1799740800,'x',0);
INSERT INTO "nachrichten" VALUES(4,7,'neu',1,'','wartet','',1799740800,'Homepage',1799740955);
INSERT INTO "nachrichten" VALUES(5,8,'neu',1,'','zurueck','',1799740800,'Homepage',1799740958);
CREATE TABLE online(nr INTEGER PRIMARY KEY AUTOINCREMENT, platz TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL, tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL, bis INT NOT NULL,
                stand TEXT NOT NULL CHECK(stand IN ('angeboten','wird_geholt','geholt','gebucht','gesperrt')), folge INT NOT NULL DEFAULT 0, bleibt INT NOT NULL DEFAULT 0, zellen TEXT NOT NULL, fenster INT NOT NULL DEFAULT 0, kontingent INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', seit INT NOT NULL);
INSERT INTO "online" VALUES(1,'1799744700.1','akut','2027-01-12',1799744700,1799745000,1799743800,'gebucht',0,0,'[[1,0,5999149,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(2,'1799745900.2','akut','2027-01-12',1799745900,1799746200,1799745000,'gebucht',0,0,'[[1,0,5999153,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(3,'1799746500.3','akut','2027-01-12',1799746500,1799746800,1799745600,'angeboten',0,0,'[[1,0,5999155,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(4,'1799747100.4','akut','2027-01-12',1799747100,1799747400,1799746200,'angeboten',0,0,'[[1,0,5999157,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(5,'1799747700.5','akut','2027-01-12',1799747700,1799748000,1799746800,'angeboten',0,0,'[[1,0,5999159,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(6,'1799823900.6','akut','2027-01-13',1799823900,1799824200,1799823000,'angeboten',0,0,'[[1,0,5999413,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(7,'1799824500.7','akut','2027-01-13',1799824500,1799824800,1799823600,'angeboten',0,0,'[[1,0,5999415,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(8,'1799825100.8','akut','2027-01-13',1799825100,1799825400,1799824200,'angeboten',0,0,'[[1,0,5999417,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(9,'1799825700.9','akut','2027-01-13',1799825700,1799826000,1799824800,'angeboten',0,0,'[[1,0,5999419,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(10,'1799826300.10','akut','2027-01-13',1799826300,1799826600,1799825400,'angeboten',0,0,'[[1,0,5999421,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(11,'1799826900.11','akut','2027-01-13',1799826900,1799827200,1799826000,'angeboten',0,0,'[[1,0,5999423,"termin"]]',3,0,'',1799740800);
CREATE TABLE online_eingang(buchung TEXT PRIMARY KEY, art TEXT NOT NULL, termin INT, platz TEXT NOT NULL DEFAULT '', ergebnis TEXT NOT NULL, frei INT NOT NULL DEFAULT 0, zeit INT NOT NULL) WITHOUT ROWID;
INSERT INTO "online_eingang" VALUES('2bab19d07fc15a6dc7e7ffbede04f1ad','buchung',7,'1799745900.2','ok',0,1799740800);
INSERT INTO "online_eingang" VALUES('96aed61f2a0a02087d7a93a0d4d642e6','buchung',8,'1799744700.1','ok',1,1799740800);
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);
INSERT INTO "personen" VALUES(1,NULL,'d25cab611ab64f2c0996f20a8832c0f41aff323a89ebd5f33348029b89f50de3','v1:CfdnAcCva9TrnYjUf+Ju8hoBOJG1cbsj5E1iMaGuAdLnUQoBkdVRTS9le3z2h7+xZJRl8LyTGqxwBaIcMoeQTFZmNnYqWVL/WgfkxUES34cHjRup1ak2FeFautu0xy8Kh6MpiO+eZtd92q4fJobVggW0g5BO','2027-01-12');
INSERT INTO "personen" VALUES(2,NULL,'7d2b8d254cb32573f62178254eb9b2a4a7b9aeb51f46490b9bc75e0ad17b5ded','v1:x4B+5gzR5qLFEsf2kXgCM8YiNWLN0bPRwClAoI3RzSwFlBKSOICsjjwODZRzJ4MX8j9sllRonvQyiDK2M3l0ZxpBYxJVuJjsnYOSrOr6Jfj9/o6JeXOcWV4aJpKkfWltpXEtSlFbZZTXD7iHDLqShr0NbAceWw==','2027-01-12');
INSERT INTO "personen" VALUES(3,NULL,'3c59d96652e1c7b53126732c1a32fa93cc807297dbe711ae9d4f52b30ed9a242','v1:T1hDNRy4wlTx4DUSu0lbyzDeeSjYvxSGTQqje+wvwHbNZrRpMgNF2yfL3sPJ92MkZbqxw/G8Qw6fLVwUH+i0DEJFop3uCXYLhKpPMBRrmiWA0ZYDd6bCVHF+0Z6EPyEFNQNP32lSuyBJmhaQSYzSWRI1','2027-01-12');
INSERT INTO "personen" VALUES(4,NULL,'b702cc5a88294dfa138a6ee63846ed7de73743ef71e15a7d2663fdf205b701fc','v1:MaUYD6rlAnBZlXaeuP+dIBO1ETKsIvySlxgRalVa4L7ELZTN9tiQbFS7f5ttfkmwZ7MnqXmDIfxUgi6ZN8cEd/xU2J2K/kOGtgtpRJY/QKRnSWMUtLO9m9R5fbD4+EEXNDz7s8c6uZA5e6g+KrLXJKeKiB27','2027-01-12');
INSERT INTO "personen" VALUES(5,NULL,'6da92260883cf3addba16941316d2af3cb85cd126552219d359433a80a434780','v1:YE+kN8HK/5X5FYs8tsZ8cEThh92f53dSCPfQvdiTfJm3eVk23L+TL/6Ny4lklRcq9yEkNnvCGMy9agSTEhaOvig7sKQUNzggzsEdVZ1xk5ALWFFFcifzD28y/oIF/KruQNsRUn7L6F64CYX2wwnVjENuGB2q','2027-01-12');
INSERT INTO "personen" VALUES(6,NULL,'9ddc39814a28642322f754d089cfcf8b29c81623206e0bc3912cd4e2df980d76','v1:sM7GBG73cNb3A0cjefJ+qQLE1NhkYgfBOanG8VN6l7wcQl6MsG9KPbxrv5bGLS4/znR3X11Dw+ImqnnhdTjMEY95e13Pxg/mtqm7+vDMgyd1oFbIdAkLkIecb/WTZkuesjdE6Xo/OfxG6zraafZngv4qNxSNyb7BYA==','2027-01-12');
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
INSERT INTO "termin_anliegen" VALUES(7,1);
INSERT INTO "termin_anliegen" VALUES(7,3);
INSERT INTO "termin_anliegen" VALUES(8,1);
INSERT INTO "termin_anliegen" VALUES(8,3);
INSERT INTO "termin_anliegen" VALUES(9,1);
INSERT INTO "termin_anliegen" VALUES(9,3);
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
INSERT INTO "terminarten" VALUES('akut','Akuttermin',6,'thermometer',0,1,5,0,0,5,'praxisherz','',1,0,15,0,50,'sofort',1,'{}','',100,15,0,'',3,'Nur für akute Beschwerden, keine anderen Anliegen.','','[]',NULL);
CREATE TABLE termine(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL,
  stand TEXT NOT NULL CHECK(stand IN ('halten','vorgemerkt','gebucht','da','fertig','nicht_erschienen','abgesagt','verlegt')), halten_bis INT, eingeschoben INT DEFAULT 0,
  quelle TEXT CHECK(quelle IN ('homepage','telefon','team')), person INT REFERENCES personen(id), sicher INT DEFAULT 0, daten TEXT, nummer_hash TEXT, link_hash TEXT,
  ersetzt INT, geaendert INT DEFAULT 0, fassung INT DEFAULT 1, serie INT, verbund INT, verbund_nr INT, fuehrt TEXT DEFAULT 'praxisherz', fremd_kennung TEXT);
INSERT INTO "termine" VALUES(1,'e252c48dcb77c93f5a11b0be4e8e684d','akut','2027-01-12',1799744400,1799744700,'gebucht',NULL,0,'team',1,0,'v1:A0pUdEKRGqJA38YcPBhfbPrPmDb8hO3UldzvfW1WFvib24KU4zkbEJ7de4fmtjzKS7QmP/hutuR8eiXgSSO44bjnxEuxAyAUNLuT+ALRSfCm/YljjKsVjWlDsATEs9I6mk1FJWpIDjlqfSgvRufKQivux/3VxpqX8rFlcVQQmbdtAO3hczWXdQPzLSlKl5YaiHmQWDVdnUNlbbCeLk/Vvg==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(2,'1a47bc2a3fc53e07da14c9a83eaa8be5','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'team',2,0,'v1:XabnX53vhk+d7a10yPAwohY27FS8w+dKb3QEQj5yS0ImbxWOPXcojgEcDoKWMfArFQ8nrCom2IybLceF8se3/Ribs2/2NO0qYplnj6tjy1v7TgpTeqFicDj8189UV8RU8Gvq0f7gtQaj1pevNtxPwi7M6A3snwZAvzDLHKlr3s9/azYxQYQIdYlAX87a4AfOHSb0T5fXCDdwkHr9x22cEA==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(3,'9abd583444817f61811be46d1d5098ab','akut','2027-01-14',1799917800,1799918100,'verlegt',NULL,0,'team',2,0,'v1:vTqr6E8/oONreUMcEuk9gsUzK3Y1xMs59PhbscC4Zy8S5moN9J8X4r+BxrxKAqfsxQMOCcz6b1YWfImp1kKwuPF9QHhIjCo5irUfvwryu79iGcDLBVS074ud9anOb7ph1bhtcB8g92CCaksUzi1ZFmyRwcUccUDhfja0cjSeP6weZqyY0Cz/ZdGooHknX0v1ZP22Du+warC8Po3wVcVpgg==',NULL,NULL,2,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(4,'6dce195a00dda3bde5e5f6f12c68ec51','akut','2027-01-14',1799918400,1799918700,'gebucht',NULL,0,'team',2,0,'v1:CVS/dq3hGrvDJhIuVM2Hsofcg2ctq4OgYwFb/hnf82VoDuwcNQUlezYnp/vLCKmWY9yW6GXXgOJtb5ndb19nn9PxKkY98y07jWQIGsyImA+rXZTHfvfJ/EOotfwXyg5/8s/0btQuTbTDa4WYTa/+NwiNFdwaRtPXtuc8c5DnXvEhgZ6r5Dy32u6iP2Bj0QD2zsv5dYmS6qwvtIhrtKQB2Q==',NULL,NULL,3,0,3,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(5,'6a5962b1831460abb0c530df409fcb82','akut','2027-01-12',1799745000,1799745300,'abgesagt',NULL,0,'team',3,0,'v1:NuIzrt6R8pV3aoqDHyK1m9WWaZrGeHd0ZkT0KqNH0TcuSnKlbhNfQbaTUPUmzA22QwlB0WlLh3l9ruUTrEDdRBYI1+OQ6O16D+QJVHJ9JUZ/PsGc520uXhAE6sQL0tvP6sZ2nlSVlGLU005ZrFjQ/6wVMnwmOjy2YrYcuPgdwYpJtFAtSkhqAqlakDTxLxVUiXwMfn9bnPnXV6dydVWoAg==',NULL,NULL,NULL,0,2,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(6,'a04b81bb46c223509ecbfa7344b5b026','akut','2027-01-12',1799745300,1799745600,'gebucht',NULL,0,'team',4,0,'v1:yjvRWIBE+pfJkfO1fvu5kdC5QTblYrqfxu1vo5VWI5HdOIqm9Ig0Mnf6UVRCTkZWiPwXYwlv7cfO6XedyKuMKUB6zMpksMgLtbV9qW/psLfe8mJv2Gt388rUD/K8R4iqonq+8Y6Ea5bRDgG85ODids8EsbvgfUSt3JLbmL/66XurJcnAIP2pUMZxTlK4K/IqsqFitiNe86EU7osqaoZHgQ==',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(7,'2bab19d07fc15a6dc7e7ffbede04f1ad','akut','2027-01-12',1799745900,1799746200,'gebucht',NULL,0,'homepage',5,0,'v1:Fa3akATL+6GXoIzw6CNQhwc5CwkAVAx5GdyN4C68OQSb5YyMKEUp/M3wpdYBfoiAWKCFcJJW6/HVgywWJNZhZ4YMy32nQOPECfXV+ttJS1ZWGRgEucEhiHhPznT25oe5WeNbSrUEir+04ekYqG4OXtrIJpADfw8gMiLjaFz370cKHdZqI26P7LiQzT8xYqxaTOsOHiJ8HoU7/O2Eiwc8a/FbsHtEazP+7D1t+DGSlEpZQIe/a03Em9gZSB8l+vcjtKRM',NULL,'ca68a87577843c0c9e7927f7c2eb1ff6880e5ef835d72074f75c038bcde0d0b5',NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(8,'96aed61f2a0a02087d7a93a0d4d642e6','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'homepage',6,0,'v1:BJ7R2uRfkRnLuJw0v46Ruaro+Yn54JbdnrZyXErla6eSi0RajGvVwgvRvSGmMEe+DLo9B4xuNW+ksvD8KxBC7NjklEBN/pOFaMBJuu+LU3Q2BXCS9ux1nxibAeDU3BbVZarjbBqPmkctVloLj4iDTtfDYsLJUZzdR0dwIpRpP3Tni9oCrfqmV0mZ/RHT/KlEzSNmbttl0xjtDWEchSwDyzH0ryGWvw12T5iIPwF0BABXGRSlbWfG2eVnnFA47DnGKaU=',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL);
INSERT INTO "termine" VALUES(9,'bf82470d1bd4db7ec8374740bea7f077','akut','2027-01-14',1799919600,1799919900,'gebucht',NULL,0,'homepage',6,0,'v1:sgumxBJat9EPkdMvlYVEDtZdRBZHzCItUfnfdMeeCPwYXtbqfkVK+ZYESwKewk6kaIVa1oZdCURrMpqXOSi1ErVymm2IOVSW5s4oUEaX75j4QQt1NCxxG845fqSx8YTb9Z4gmCkaccEd0prJqAXc+omqYgfKY/yoJIHvoR7DML7VTlVBQhLwJ4VkMe7ULNHXErCbZBrS3CY4CJH1T9qFnz1Kps0rhjmcMe7ml3NCztkET8g7YMAWBcB9xkpL6/foTq4=',NULL,'7ea49e36ab9d02457a4b33ab32622568557be2c349dfea299e180ccbd304c2a1',8,0,2,NULL,NULL,NULL,'praxisherz',NULL);
CREATE TABLE uebergaben(id TEXT PRIMARY KEY, login TEXT NOT NULL, daten TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID;
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT);
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);
INSERT INTO "verlauf" VALUES(1,1,1,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(2,2,2,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(3,3,2,1799740800,'x','verlegt','v1:3pAUOTl5kWdiEC4Wj3Ci0OjZetoOJIbWd4swh6/xYGVGwmVl5apSSGZ1f8iBNNnxw2it5Tvqzg==');
INSERT INTO "verlauf" VALUES(4,4,2,1799740800,'x','verlegt','v1:oAEBMX84xZzwj9MZ1nSlLyDJQdyE4RnVchJAds/TWyVOQtLZwC1/Mn8+mnbVYXxW5Yy5Tua8GA==');
INSERT INTO "verlauf" VALUES(5,5,3,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(6,5,3,1799740800,'x','abgesagt','');
INSERT INTO "verlauf" VALUES(7,6,4,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(8,7,5,1799740800,'Patient','online gebucht','');
INSERT INTO "verlauf" VALUES(9,8,6,1799740800,'Patient','online gebucht','');
INSERT INTO "verlauf" VALUES(10,9,6,1799740800,'x','verlegt','v1:Y3hOFvbKT1ZHdkk2j4kS7C4DnXAV/UN2NOctSOiKcENjTMY8B61M7a3YI1trYdd+zarwPVHBNA==');
CREATE TABLE vorgaenge(vorgang TEXT PRIMARY KEY, termin INT NOT NULL UNIQUE REFERENCES termine(id), fuer TEXT NOT NULL DEFAULT '', fassung INT NOT NULL DEFAULT 0, gemeldet TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
CREATE TABLE warteliste(id INTEGER PRIMARY KEY, person INT, terminart TEXT, daten TEXT, von TEXT, bis TEXT, zeiten TEXT, stand TEXT, angebot INT REFERENCES termine(id), angebot_bis INT);
CREATE TABLE wochen_wahl(montag TEXT PRIMARY KEY, muster TEXT NOT NULL, wer TEXT, zeit INT);
CREATE TABLE zaehler(id INTEGER PRIMARY KEY, person INT NOT NULL, tag TEXT, was TEXT CHECK(was IN ('termin','verschoben','verschoben_kurz','abgesagt_kurz','nicht_erschienen')),
  terminart TEXT, termin_kennung TEXT, entschuldigt TEXT DEFAULT '', UNIQUE(termin_kennung, was, tag));
CREATE TABLE zellen(ressource INT NOT NULL, spur INT NOT NULL, zelle INT NOT NULL, art TEXT NOT NULL CHECK(art IN ('termin','puffer','homepage','wird_geholt','gesperrt')),
  termin INT REFERENCES termine(id), PRIMARY KEY(ressource, spur, zelle)) WITHOUT ROWID;
INSERT INTO "zellen" VALUES(1,0,5999148,'termin',1);
INSERT INTO "zellen" VALUES(1,0,5999151,'termin',6);
INSERT INTO "zellen" VALUES(1,0,5999153,'termin',7);
INSERT INTO "zellen" VALUES(1,0,5999155,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999157,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999159,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999413,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999415,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999417,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999419,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999421,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999423,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999728,'termin',4);
INSERT INTO "zellen" VALUES(1,0,5999732,'termin',9);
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
CREATE INDEX online_tag ON online(tag, stand);
CREATE INDEX online_eingang_termin ON online_eingang(termin);
CREATE UNIQUE INDEX termine_link ON termine(link_hash) WHERE link_hash IS NOT NULL;
DELETE FROM "sqlite_sequence";
INSERT INTO "sqlite_sequence" VALUES('termine',9);
INSERT INTO "sqlite_sequence" VALUES('online',11);
COMMIT;
PRAGMA user_version = 4;
