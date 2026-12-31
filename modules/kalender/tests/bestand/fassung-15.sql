-- Bestand der Datenbank-Fassung 15, erzeugt mit dem damaligen Modul (Kalender vor „In die Akte“) aus dem Bestand der Fassung 14, dazu ein Wunsch zur Blutabnahme; nur erfundene Daten
BEGIN TRANSACTION;
CREATE TABLE anliegen(id INTEGER PRIMARY KEY, name TEXT NOT NULL, symbol TEXT, terminart TEXT REFERENCES terminarten(kennung), dauer INT, bogen INT,
  hinweis TEXT DEFAULT '', selbstzahler TEXT DEFAULT '', baustein INT DEFAULT 1, pos INT, aktiv INT DEFAULT 1, bogen_titel TEXT NOT NULL DEFAULT '');
INSERT INTO "anliegen" VALUES(1,'Erkältung oder Husten','virus','akut',NULL,NULL,'','',1,0,1,'');
INSERT INTO "anliegen" VALUES(2,'Halsschmerzen','schmerz','akut',NULL,NULL,'','',1,1,1,'');
INSERT INTO "anliegen" VALUES(3,'Fieber','thermometer','akut',NULL,NULL,'','',1,2,1,'');
INSERT INTO "anliegen" VALUES(4,'Durchfall oder Erbrechen','magen','akut',NULL,NULL,'','',1,3,1,'');
INSERT INTO "anliegen" VALUES(5,'Bauchschmerzen','schmerz','akut',NULL,NULL,'','',1,4,1,'');
INSERT INTO "anliegen" VALUES(6,'Rücken- oder Gelenkschmerzen','knochen','akut',NULL,NULL,'','',1,5,1,'');
INSERT INTO "anliegen" VALUES(7,'Kopfschmerzen','gehirn','akut',NULL,NULL,'','',1,6,1,'');
INSERT INTO "anliegen" VALUES(8,'Brennen beim Wasserlassen','harnblase','akut',NULL,NULL,'','',1,7,1,'');
INSERT INTO "anliegen" VALUES(9,'Schwindel oder Blutdruck','puls','akut',NULL,NULL,'','',1,8,1,'');
INSERT INTO "anliegen" VALUES(10,'Hautausschlag oder Insektenstich','schutz','akut',NULL,NULL,'','',1,9,1,'');
INSERT INTO "anliegen" VALUES(11,'Ohr oder Auge','ansehen','akut',NULL,NULL,'','',1,10,1,'');
INSERT INTO "anliegen" VALUES(12,'Kleine Verletzung','pflaster','akut',NULL,NULL,'','',1,11,1,'');
INSERT INTO "anliegen" VALUES(13,'Etwas anderes Akutes','notiz','akut',NULL,NULL,'','',1,12,1,'');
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
CREATE TABLE anruf_ja(patient TEXT PRIMARY KEY, ja INT NOT NULL, zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
CREATE TABLE anrufe(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT REFERENCES termine(id), ruf TEXT NOT NULL UNIQUE, stand TEXT NOT NULL CHECK(stand IN ('wartet','laeuft','fertig')), ausgang TEXT NOT NULL DEFAULT '',
                falsch INT NOT NULL DEFAULT 0, gehoert INT NOT NULL DEFAULT 0, zeit INT NOT NULL, ende INT NOT NULL DEFAULT 0);
CREATE TABLE ausfaelle(id INTEGER PRIMARY KEY AUTOINCREMENT, marke TEXT NOT NULL UNIQUE, ressource INT NOT NULL DEFAULT 0, von INT NOT NULL, bis INT NOT NULL CHECK(bis >= von), sperrt INT NOT NULL DEFAULT 1,
                weiter TEXT NOT NULL CHECK(weiter IN ('link','anruf','vertretung','wir')), vertretung TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL, zeit INT NOT NULL, geaendert INT NOT NULL, fassung INT NOT NULL DEFAULT 1);
CREATE TABLE ausfall_termine(termin INT PRIMARY KEY REFERENCES termine(id), ausfall INT NOT NULL REFERENCES ausfaelle(id), behalten INT NOT NULL DEFAULT 0, nachricht INT NOT NULL DEFAULT 0,
                zeile INT REFERENCES telefonliste(id), neu INT REFERENCES termine(id)) WITHOUT ROWID;
CREATE TABLE bedarf(terminart TEXT NOT NULL, gruppe INT NOT NULL, ressource INT NOT NULL REFERENCES ressourcen(id), PRIMARY KEY(terminart, gruppe, ressource)) WITHOUT ROWID;
INSERT INTO "bedarf" VALUES('akut',1,1);
INSERT INTO "bedarf" VALUES('t8b770a5655',1,1);
CREATE TABLE bogen_faellig(termin INTEGER PRIMARY KEY REFERENCES termine(id), quelle TEXT NOT NULL CHECK(quelle IN ('online','telefon','team')), zeit INT NOT NULL, grund TEXT NOT NULL DEFAULT '', wieder INT NOT NULL DEFAULT 0);
CREATE TABLE einladungen(kennung TEXT PRIMARY KEY, person TEXT NOT NULL, quartal TEXT NOT NULL, daten TEXT NOT NULL, art TEXT NOT NULL DEFAULT '', boegen TEXT NOT NULL DEFAULT '[]', vor_art TEXT NOT NULL DEFAULT '',
                vor_von INT NOT NULL DEFAULT 0, vor_bis INT NOT NULL DEFAULT 0, von TEXT NOT NULL, bis TEXT NOT NULL, zeit INT NOT NULL, link TEXT NOT NULL DEFAULT '', auftrag TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL DEFAULT '',
                bogen_zeit INT NOT NULL DEFAULT 0, antwort TEXT NOT NULL DEFAULT '', achtung INT NOT NULL DEFAULT 0, mit INT NOT NULL DEFAULT 0, mit_link TEXT NOT NULL DEFAULT '', am INT NOT NULL DEFAULT 0, termin INT, ohne INT NOT NULL DEFAULT 0, weg INT NOT NULL DEFAULT 0, UNIQUE(person, quartal)) WITHOUT ROWID;
CREATE TABLE einstellungen(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
INSERT INTO "einstellungen" VALUES('absage_schluessel','v1:brkmLuR8JSjrhyBa1RW5OQsGnH5HFTgzTZjX/9539kxY2J9yVJYeJA5I/Q29k+oDzHQNWrLDtDB35M6707tVa+r9L/OaRwfJrgTO7p0VNN6cmu3dzU/6MTm4NcQLaIC+3tiO2BQl56U=');
INSERT INTO "einstellungen" VALUES('dienst_schluessel','v1:Jxj23Zvlt5q8Xg+v03ttVTCIwxBP/mnlT/dkhyLbaUPnwI8WTDPzZg05nfOdDrxIrBZeYdfdMlivORWQBmyrPCPwoTaumuW1hdZAurnzA7fyYPeGw0CiyVeeeInYHkl3qHqiW7DM+lg6OyvdW3M1DT5/iubVnKtiLki6x8XBSCA5fsMFZojj/d6randpMk1EhTjO3+uE6yLlLH/Pfgv3Y5ZkbOpohEA5');
INSERT INTO "einstellungen" VALUES('erinnern_an','1');
INSERT INTO "einstellungen" VALUES('erinnern_tage','1');
INSERT INTO "einstellungen" VALUES('erinnern_uhr','10');
INSERT INTO "einstellungen" VALUES('erinnern_weg','sms');
INSERT INTO "einstellungen" VALUES('online_adresse','https://www.example.org');
INSERT INTO "einstellungen" VALUES('online_art','akut');
INSERT INTO "einstellungen" VALUES('online_folge','1799740800926');
INSERT INTO "einstellungen" VALUES('online_inhalt','6609fa1bd4c23165929b4fa4a4a1f6773ec3f5809aa7e7c2a54eefe48a80afd6');
INSERT INTO "einstellungen" VALUES('online_sammel','2999568');
INSERT INTO "einstellungen" VALUES('pruefwert','v1:D0dGv3gNTQiRWIxMwiW1xv/BzUBmdEJ5W5IG0+ao/XXp1UoTVdhhboMB5B8rpGSS9T3YxFL/8rYxhgIGthXG2tXhcg/f9FudbQ3uEHwuJogmjZn3mlfit98j3XHU5X0p9blO48bERG4=');
INSERT INTO "einstellungen" VALUES('ressource_nr','3');
INSERT INTO "einstellungen" VALUES('terminart_nr','2');
INSERT INTO "einstellungen" VALUES('woerter_haken','{"name":"x","zeit":1799740800}');
CREATE TABLE erinnerungen(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT NOT NULL REFERENCES termine(id), stufe INT NOT NULL,
                weg TEXT NOT NULL CHECK(weg IN ('sms','mail')), stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler')),
                job TEXT NOT NULL DEFAULT '', meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, UNIQUE(termin, stufe));
CREATE TABLE fenster(id INTEGER PRIMARY KEY, muster TEXT NOT NULL, ressource INT NOT NULL, wochentag INT, von INT, bis INT,
  frei_ab_tage INT, frei_ab_uhr INT, plan INT NOT NULL DEFAULT 0);
INSERT INTO "fenster" VALUES(1,'normal',0,1,600,660,NULL,NULL,1);
INSERT INTO "fenster" VALUES(2,'normal',0,2,600,660,NULL,NULL,1);
INSERT INTO "fenster" VALUES(3,'normal',0,3,480,540,NULL,NULL,1);
INSERT INTO "fenster" VALUES(4,'normal',0,4,600,660,NULL,NULL,1);
INSERT INTO "fenster" VALUES(5,'normal',0,5,600,660,NULL,NULL,1);
INSERT INTO "fenster" VALUES(6,'normal',0,4,480,540,NULL,NULL,2);
INSERT INTO "fenster" VALUES(7,'normal',0,5,840,960,NULL,NULL,3);
INSERT INTO "fenster" VALUES(8,'normal',0,1,420,540,NULL,NULL,4);
CREATE TABLE fenster_arten(fenster INT NOT NULL REFERENCES fenster(id), terminart TEXT NOT NULL, hoechstens INT, nur_team INT DEFAULT 0, PRIMARY KEY(fenster, terminart)) WITHOUT ROWID;
INSERT INTO "fenster_arten" VALUES(1,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(2,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(3,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(4,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(5,'akut',NULL,0);
INSERT INTO "fenster_arten" VALUES(6,'t8b770a5655',NULL,0);
INSERT INTO "fenster_arten" VALUES(7,'t8b770a5655',NULL,0);
INSERT INTO "fenster_arten" VALUES(8,'t8b770a5655',NULL,0);
CREATE TABLE folgearten(terminart TEXT, folge TEXT, mindestens INT, hoechstens INT, einheit TEXT CHECK(einheit IN ('tage','werktage')), PRIMARY KEY(terminart, folge)) WITHOUT ROWID;
CREATE TABLE grenzen(terminart TEXT, versicherung TEXT CHECK(versicherung IN ('gesetzlich','hzv','privat','unbekannt')), je_quartal INT DEFAULT 0, PRIMARY KEY(terminart, versicherung)) WITHOUT ROWID;
CREATE TABLE klaeren(id INTEGER PRIMARY KEY AUTOINCREMENT, termin INT, platz TEXT NOT NULL DEFAULT '', buchung TEXT NOT NULL DEFAULT '', grund TEXT NOT NULL, zeit INT NOT NULL, erledigt INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '');
CREATE TABLE klaeren_lassen(termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('zu','zeiten','weg','platz')), grad INT NOT NULL, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL,
                PRIMARY KEY(termin, art)) WITHOUT ROWID;
INSERT INTO "klaeren_lassen" VALUES(1,'zeiten',1,'Carla Muster',1799740800);
CREATE TABLE kontingent(fenster INT NOT NULL, tag TEXT NOT NULL, terminart TEXT NOT NULL, nr INT NOT NULL CHECK(nr >= 1), termin INT REFERENCES termine(id),
  PRIMARY KEY(fenster, tag, terminart, nr), FOREIGN KEY(fenster, terminart) REFERENCES fenster_arten(fenster, terminart)) WITHOUT ROWID;
CREATE TABLE laborwuensche(termin INT PRIMARY KEY REFERENCES termine(id), kennung TEXT NOT NULL UNIQUE, fassung INT NOT NULL DEFAULT 1, daten TEXT NOT NULL, quelle TEXT NOT NULL CHECK(quelle IN ('patient','team')),
                gesehen INT NOT NULL DEFAULT 0, vertrag TEXT NOT NULL DEFAULT '', zahlung TEXT NOT NULL DEFAULT '', abgenommen INT NOT NULL DEFAULT 0, abgenommen_von TEXT NOT NULL DEFAULT '', ohne INT NOT NULL DEFAULT 0, geaendert INT NOT NULL) WITHOUT ROWID;
INSERT INTO "laborwuensche" VALUES(1,'52f8b9c1afafbae3a5e1d42ee2c009dd',1,'v1:zIw9U0aTlX7YgknSehyFNxbeNDe9poLtpGPxrL3q+u5uSDqIQ4ar0e676/TkBc5Y9X4Jtg8f9BawphraZRtDayHmwPeLoiH3WfGjvg6ewnRyu7vczvrLHa7MM63Fos+YQ/Wp46x1wHD9uaIVUo0M7DjyWE2XRrB5lu9HDWOQp8Rd','patient',0,'','',0,'',0,1799740800);
CREATE TABLE menue(nr INTEGER PRIMARY KEY AUTOINCREMENT, anruf TEXT NOT NULL, wahl INT NOT NULL, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL,
                beginn INT NOT NULL, ende INT NOT NULL, bis INT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('gehalten','frei','gebucht')), zellen TEXT NOT NULL,
                fenster INT NOT NULL DEFAULT 0, kontingent INT NOT NULL DEFAULT 0, nummer TEXT NOT NULL, termin INT REFERENCES termine(id), zeit INT NOT NULL,
                vorgang TEXT, patient INT NOT NULL DEFAULT 0);
CREATE TABLE menue_auftraege(auftrag TEXT PRIMARY KEY, zeit INT NOT NULL, antwort TEXT NOT NULL) WITHOUT ROWID;
CREATE TABLE muster(kennung TEXT PRIMARY KEY, name TEXT, regel TEXT CHECK(regel IN ('normal','quartal_anfang','quartal_ende','ferien','hand')), wochen INT DEFAULT 0, zeitraeume TEXT DEFAULT '[]');
INSERT INTO "muster" VALUES('normal','Normal','normal',0,'[]');
CREATE TABLE "nachrichten"(id INTEGER PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('neu','verlegt','absage','verzug')), fassung INT NOT NULL, job TEXT NOT NULL DEFAULT '',
                stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler','zurueck')), meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '', ab INT NOT NULL DEFAULT 0, nummer TEXT NOT NULL DEFAULT '', weg TEXT NOT NULL DEFAULT 'sms' CHECK(weg IN ('sms','mail')), takt TEXT NOT NULL DEFAULT 'online' CHECK(takt IN ('online','absage')), link INT NOT NULL DEFAULT 0, klaerung INT NOT NULL DEFAULT 0);
INSERT INTO "nachrichten" VALUES(1,1,'neu',1,'20261224-222159-64cfd77d2f9d','gesendet','',1799740800,'Carla',0,'b593642d53d724151e30ae96ee7ad10c42e271765cc1a4e9a85a2d85cd115adf','sms','online',0,0);
INSERT INTO "nachrichten" VALUES(2,2,'neu',1,'20261224-222159-e9e1bc1564b3','gesendet','',1799740800,'Carla',0,'b593642d53d724151e30ae96ee7ad10c42e271765cc1a4e9a85a2d85cd115adf','sms','online',0,0);
INSERT INTO "nachrichten" VALUES(3,6,'neu',1,'20261224-222159-a5f7a88c56fd','wartet','',1799740800,'Carla',0,'b593642d53d724151e30ae96ee7ad10c42e271765cc1a4e9a85a2d85cd115adf','sms','online',0,0);
INSERT INTO "nachrichten" VALUES(4,7,'neu',1,'','wartet','',1799740800,'Homepage',1799740975,'','sms','online',0,0);
INSERT INTO "nachrichten" VALUES(5,8,'neu',1,'','zurueck','',1799740800,'Homepage',1799740966,'','sms','online',0,0);
CREATE TABLE online(nr INTEGER PRIMARY KEY AUTOINCREMENT, platz TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL, tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL, bis INT NOT NULL,
                stand TEXT NOT NULL CHECK(stand IN ('angeboten','wird_geholt','geholt','gebucht','gesperrt')), folge INT NOT NULL DEFAULT 0, bleibt INT NOT NULL DEFAULT 0, zellen TEXT NOT NULL, fenster INT NOT NULL DEFAULT 0, kontingent INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', seit INT NOT NULL);
INSERT INTO "online" VALUES(1,'1799744700.1','akut','2027-01-12',1799744700,1799745000,1799743800,'gebucht',0,0,'[[1,0,5999149,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(2,'1799745600.2','akut','2027-01-12',1799745600,1799745900,1799744700,'gebucht',0,0,'[[1,0,5999152,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(3,'1799745900.3','akut','2027-01-12',1799745900,1799746200,1799745000,'angeboten',0,0,'[[1,0,5999153,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(4,'1799746500.4','akut','2027-01-12',1799746500,1799746800,1799745600,'angeboten',0,0,'[[1,0,5999155,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(5,'1799746800.5','akut','2027-01-12',1799746800,1799747100,1799745900,'angeboten',0,0,'[[1,0,5999156,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(6,'1799747400.6','akut','2027-01-12',1799747400,1799747700,1799746500,'angeboten',0,0,'[[1,0,5999158,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(7,'1799747700.7','akut','2027-01-12',1799747700,1799748000,1799746800,'angeboten',0,0,'[[1,0,5999159,"termin"]]',2,0,'',1799740800);
INSERT INTO "online" VALUES(8,'1799823900.8','akut','2027-01-13',1799823900,1799824200,1799823000,'angeboten',0,0,'[[1,0,5999413,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(9,'1799824200.9','akut','2027-01-13',1799824200,1799824500,1799823300,'angeboten',0,0,'[[1,0,5999414,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(10,'1799824800.10','akut','2027-01-13',1799824800,1799825100,1799823900,'angeboten',0,0,'[[1,0,5999416,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(11,'1799825100.11','akut','2027-01-13',1799825100,1799825400,1799824200,'angeboten',0,0,'[[1,0,5999417,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(12,'1799825700.12','akut','2027-01-13',1799825700,1799826000,1799824800,'angeboten',0,0,'[[1,0,5999419,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(13,'1799826000.13','akut','2027-01-13',1799826000,1799826300,1799825100,'angeboten',0,0,'[[1,0,5999420,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(14,'1799826600.14','akut','2027-01-13',1799826600,1799826900,1799825700,'angeboten',0,0,'[[1,0,5999422,"termin"]]',3,0,'',1799740800);
INSERT INTO "online" VALUES(15,'1799826900.15','akut','2027-01-13',1799826900,1799827200,1799826000,'angeboten',0,0,'[[1,0,5999423,"termin"]]',3,0,'',1799740800);
CREATE TABLE online_eingang(buchung TEXT PRIMARY KEY, art TEXT NOT NULL, termin INT, platz TEXT NOT NULL DEFAULT '', ergebnis TEXT NOT NULL, frei INT NOT NULL DEFAULT 0, zeit INT NOT NULL) WITHOUT ROWID;
INSERT INTO "online_eingang" VALUES('010acaaa425fdb1f1c63154d946560e4','buchung',8,'1799745600.2','ok',1,1799740800);
INSERT INTO "online_eingang" VALUES('fcf0ea5146d96d35e6c7f47125375f1f','buchung',7,'1799744700.1','ok',0,1799740800);
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);
INSERT INTO "personen" VALUES(1,NULL,'65b409d498792fc8f00836fa1e8f158f92fe7af3269ea3aeda1734cfc6b00178','v1:a4cbEqluEJsiTsMtzEJXe6+HcHsYjp7x1xxVw8YCHk0i5W7hoPS1m9/Hxj2p3IC3iHs8hdXp59/W6h3rZQE8BoCzo7aygOA5zbY4NoVMMJXqGJLVaOTRw7B7YA7aTdNDJ6N8EuXylaGvOocoWc6i1h9kWxXD','2027-01-12');
INSERT INTO "personen" VALUES(2,NULL,'a5e7f783ce26daea8315731894fa43f89a50a8c8e6784eace77b116ea62082d5','v1:LRDJ0+zH/wBChiW5MNjr75/oulEoP/S+ykl21h38bt9UPKv1ftBpCd4BaTd2TuQXj/lBZH8idnEJzHoA5SLAinkygljP7O6kiyzrqqRqZMWdL4ejzAim1zVkCVynO3lR+IXIEc8dtyRBysEuHgw8clIQTCQ=','2027-01-12');
INSERT INTO "personen" VALUES(3,NULL,'67dfbb78f6290de189534b50300e9f7c7590935ab6b620063309b00f880ab588','v1:Cr31NdH+f/rooC+XA0KGOsbhiTNkwTlPjXZldfhvTP8OZU2SIwhZ/2+Y3PJYyRRdASFyLsPZJ60sLuNZjbYXq2CvklzJ2cgheGozMqoSBCDHNW9L/kC2mMEMSTwzIVdKXfA1JnL6DI7e6yH7e60u86MHA6A06Co=','2027-01-12');
INSERT INTO "personen" VALUES(4,NULL,'3ff82ef3ce4da22a4448b16a222ee7022fce197d825daf1c765e7c6cab67cd0e','v1:Qx+9mFa+B7qWnbsdyQ49CdnXULthePYm6uo62KL/b6eQd9Q/W26ydhB0d986/7hU4yGUDRmTwCxAyroMNW8gk2itdkFMx9ZOZ3N5iE6q2iqjODvo3FMCicYV/fNsuNRsTxSbLf7GIDDwn7mSQFQZh4ej6V9vyfsHAg==','2027-01-12');
INSERT INTO "personen" VALUES(5,NULL,'af9e94254f5db75df265c702ca0c24bb7cf092af18834f1282a5039f66b4f78e','v1:y8Pnts2UVsoaO7nBReNh0MvToR18LuWZUCUhTI+XMy6UTYNFUmkLDzZVKKi8K8D7u6kmgED6UEvK07VrQbtV5gfc6qKqDm/47apFsWWw9h3Wg1zwje/RiW5RVbRpvJu/eWysMcoWBtPDX5UZY+xnvBIMqZ0=','2027-01-12');
INSERT INTO "personen" VALUES(6,NULL,'14acc6d683cdcd6cdacf2d620ee4c5e9000395a6b83188ebb12c0e615c6a9aee','v1:XohGfWStWu+2c/ZMaxDr1KoZ/tnm2bsIkAOwElk+kNaMula/QNE6Qnyps08r3FezWlGT88EMSC4jq3lyMrjnLCtv+hcWVBnxaSfZq4JFCF1PAp7XV+bEGdX/1n52FBQopwsYFuw+pR1n3MSG/ud2w+uqjQ==','2027-01-12');
INSERT INTO "personen" VALUES(7,NULL,NULL,'v1:jQsB1Y6S6Y/JT1vVikQQUYowwQJPvK1CIb/XRcHtZ/43D8k5eXWZRFQ45yJdv4gVTf5Luo2CLsfDJXmL3+4N/SFmP/Dmpd2CDZEzUQbWgupZGGYq1VZPoxAqlqGm51pBooLdYjKONqIQvUsEuaAV','2027-01-12');
CREATE TABLE praxisurlaube(ereignis TEXT PRIMARY KEY, von TEXT NOT NULL, bis TEXT NOT NULL, nach TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
CREATE TABLE reserve_fuer(terminart TEXT NOT NULL, an TEXT NOT NULL, PRIMARY KEY(terminart, an)) WITHOUT ROWID;
CREATE TABLE ressourcen(id INTEGER PRIMARY KEY, art TEXT NOT NULL CHECK(art IN ('praxis','person','raum','geraet')), name TEXT, login TEXT DEFAULT '', spuren INT DEFAULT 1, aktiv INT DEFAULT 1, bereich INT NOT NULL DEFAULT 0);
INSERT INTO "ressourcen" VALUES(1,'praxis','Praxis','',1,1,0);
INSERT INTO "ressourcen" VALUES(2,'person','MFA','carla',2,1,0);
INSERT INTO "ressourcen" VALUES(3,'geraet','Ultraschall','',1,1,0);
CREATE TABLE rueck(id INTEGER PRIMARY KEY, login TEXT NOT NULL, aktion TEXT NOT NULL, termine TEXT NOT NULL, nachrichten TEXT NOT NULL, zeit INT NOT NULL,
  gesperrt TEXT NOT NULL DEFAULT '', sperre INT NOT NULL DEFAULT 0, link INT NOT NULL DEFAULT 0);
INSERT INTO "rueck" VALUES(1,'carla','absagen','[5]','[]',1799740800,'',0,0);
CREATE TABLE rueckfragen(id INTEGER PRIMARY KEY, person INT NOT NULL, grund TEXT, seit INT, stand TEXT DEFAULT 'offen', weg TEXT, ergebnis TEXT, wer TEXT, zeit INT);
CREATE TABLE serien(id INTEGER PRIMARY KEY, terminart TEXT, person INT, regel TEXT, anzahl INT, wer TEXT);
CREATE TABLE sperren(id INTEGER PRIMARY KEY, person INT NOT NULL, rueckfrage INT NOT NULL REFERENCES rueckfragen(id), von TEXT NOT NULL, bis TEXT NOT NULL,
  begruendung TEXT NOT NULL CHECK(length(begruendung) >= 10), wer TEXT NOT NULL CHECK(wer <> ''), aufgehoben INT, aufgehoben_wer TEXT, CHECK(bis > von AND bis <= date(von, '+12 months')));
CREATE TABLE t2med_gesperrt(plan INT NOT NULL, ab TEXT NOT NULL DEFAULT '', zeiten TEXT NOT NULL, name TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, PRIMARY KEY(plan, ab)) WITHOUT ROWID;
INSERT INTO "t2med_gesperrt" VALUES(1,'','{"mo":[[600,660]],"di":[[600,660]],"mi":[[480,540]],"do":[[600,660]],"fr":[[600,660]]}','x',1799740800);
CREATE TABLE tage(tag TEXT PRIMARY KEY, besetzung TEXT DEFAULT '' CHECK(besetzung IN ('','knapp','normal')), online_aus INT DEFAULT 0, gesperrt INT NOT NULL DEFAULT 0, wer TEXT, verzug INT NOT NULL DEFAULT 0, verzug_seit INT NOT NULL DEFAULT 0, verzug_wer TEXT NOT NULL DEFAULT '', besetzung_wer TEXT NOT NULL DEFAULT '');
INSERT INTO "tage" VALUES('2027-01-15','',0,1,'x',0,0,'','');
CREATE TABLE telefonliste(id INTEGER PRIMARY KEY AUTOINCREMENT, ausfall INT NOT NULL REFERENCES ausfaelle(id), person INT NOT NULL REFERENCES personen(id), art TEXT NOT NULL CHECK(art IN ('absage','doch')), grund TEXT NOT NULL,
                stand TEXT NOT NULL DEFAULT 'offen' CHECK(stand IN ('offen','erreicht','termin','kommt','kommt_nicht','abgeschlossen')), beginn INT NOT NULL, versuche INT NOT NULL DEFAULT 0, versuch_zeit INT NOT NULL DEFAULT 0,
                ruft_login TEXT NOT NULL DEFAULT '', ruft_name TEXT NOT NULL DEFAULT '', ruft_seit INT NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, fassung INT NOT NULL DEFAULT 1, sagen INT NOT NULL DEFAULT 0);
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
  hinweis TEXT DEFAULT '', vorbereitung TEXT DEFAULT '', erinnerung TEXT DEFAULT '[]', bogen INT, luft INT NOT NULL DEFAULT 0, freigabe TEXT NOT NULL DEFAULT 'abend' CHECK(freigabe IN ('sofort','abend','tag')), freigabe_uhr INT NOT NULL DEFAULT 1080, nr INT NOT NULL DEFAULT 0, verschieben INT NOT NULL DEFAULT 0, vorbereitung_link INT NOT NULL DEFAULT 0, max_tag INT, max_woche INT, reserve_tage INT, anruf INT NOT NULL DEFAULT 0, online_weg TEXT NOT NULL DEFAULT 'alle' CHECK(online_weg IN ('alle','link')), online_name TEXT NOT NULL DEFAULT '', frage TEXT NOT NULL DEFAULT '', frage_richtig TEXT NOT NULL DEFAULT 'ja' CHECK(frage_richtig IN ('ja','nein')), frage_hinweis TEXT NOT NULL DEFAULT '', telefon_name TEXT NOT NULL DEFAULT '', telefon_tage INT NOT NULL DEFAULT 14, telefon_min INT NOT NULL DEFAULT 1440, neu INT NOT NULL DEFAULT 0, bogen_titel TEXT NOT NULL DEFAULT '', bogen_auto INT NOT NULL DEFAULT 0, besuch TEXT NOT NULL DEFAULT '' CHECK(besuch IN ('','erst','zweit')), zweit_ab INT NOT NULL DEFAULT 0, zweit_wen TEXT NOT NULL DEFAULT '' CHECK(zweit_wen IN ('','gesetzlich','privat')), labor INT NOT NULL DEFAULT 0);
INSERT INTO "terminarten" VALUES('akut','Akuttermin',6,'thermometer',0,1,5,0,0,5,'praxisherz','',1,0,15,0,67,'sofort',1,'{}','',100,30,120,'',3,'Nur für akute Beschwerden, keine anderen Anliegen.','','[]',NULL,0,'sofort',1080,1,1,0,NULL,NULL,NULL,0,'alle','','','ja','','',14,1440,0,'',0,'',0,'',0);
INSERT INTO "terminarten" VALUES('t8b770a5655','Blutabnahme',1,'kalender',1,1,10,0,0,10,'praxisherz','',0,0,15,14,50,'sofort',0,'{}','',100,60,1440,'',3,'','','[1]',NULL,3,'abend',1080,2,0,0,4,NULL,NULL,0,'link','Blut abnehmen','','ja','','',14,1440,0,'',0,'',0,'',1);
CREATE TABLE terminboegen(auftrag TEXT PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), bogen INT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('unterwegs','pruefen','da','abgelaufen','zurueck','fehler')),
                zeit INT NOT NULL, daten TEXT NOT NULL, warn INT NOT NULL DEFAULT 0, gesehen INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', neutral INT NOT NULL DEFAULT 0, melden TEXT NOT NULL DEFAULT '' CHECK(melden IN ('','zurueck','patient')), melden_ab INT NOT NULL DEFAULT 0, geloest INT NOT NULL DEFAULT 0) WITHOUT ROWID;
CREATE TABLE termine(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL,
  stand TEXT NOT NULL CHECK(stand IN ('halten','vorgemerkt','gebucht','da','fertig','nicht_erschienen','abgesagt','verlegt')), halten_bis INT, eingeschoben INT DEFAULT 0,
  quelle TEXT CHECK(quelle IN ('homepage','telefon','team')), person INT REFERENCES personen(id), sicher INT DEFAULT 0, daten TEXT, nummer_hash TEXT, link_hash TEXT,
  ersetzt INT, geaendert INT DEFAULT 0, fassung INT DEFAULT 1, serie INT, verbund INT, verbund_nr INT, fuehrt TEXT DEFAULT 'praxisherz', fremd_kennung TEXT, link_kennung TEXT NOT NULL DEFAULT '', vereinbart INT NOT NULL DEFAULT 0, reserve INT NOT NULL DEFAULT 0, versuche INT NOT NULL DEFAULT 0, versuch_zeit INT NOT NULL DEFAULT 0, menue INT NOT NULL DEFAULT 0, angemeldet INT NOT NULL DEFAULT 0, bogen_wieder TEXT NOT NULL DEFAULT '');
INSERT INTO "termine" VALUES(1,'e4454e77c6463d4c924a0bc0a343d8a0','akut','2027-01-12',1799744400,1799744700,'gebucht',NULL,0,'team',1,0,'v1:EjZINiqfmts9fav/sXCw6kkZVornmISQtZRn2i4VGf1THhLZug2iNV39PK0FhC8UGOuSWz0TB3gBeuH3sKrWZkd30XM4Kasv3uZJNC9Aj9iz2ZNxsXJZB0RIh6n/m/afYfPt5EAhT8FS7rC65QD7S7jPzMyEdfGgPUEUYJWh+4ggXy5FInBkBp1wpDWxGMT/1Sr8xXMK7DBdhj6a7B/P',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(2,'22572b8fa8418a4300480f1a5b8d0c7c','akut','2027-01-12',1799744700,1799745000,'verlegt',NULL,0,'team',2,0,'v1:nb6HtBVO8xbMSCM8pLSOhz3VMt7V6tD7J8wkuL6EiEzgJZY11xsKtyc0nOT2Zd8sqECOHM7BI1M59rnSHcXSXtR0r3bL/wqjkVTdnr9RvTLAcO1Nk3cPHP90QFGqG1LGKtJa2W9ElKvUQsL/28jc7w8xLOcXccaeYty/u6DLXmldUJOqBwMZBrsjGJqmraq2WiHwb2Wc7fzXrAVLrZZE',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(3,'29c4226f20943525ccb210393e0ba280','akut','2027-01-14',1799917800,1799918100,'verlegt',NULL,0,'team',2,0,'v1:PoEZQxiQ8m/13j2Oje00wVhNS//kFzKGcetjTiTPrpGwAGeoe2PZqvLxTZRGAv5FTsGECeBmO96SVsjZGeFx51zLab8cUhwHFetNt4Oj8VlFgWvyn5rnsCW9r7fMCHwOyB3ulvBYqzbH3AnlZ4Jglw52BjwyznXDgG0VBx6iMl5dbnYF/wPaSRobWLNtdZivXKCd2iZUuYMpL7WatQ25',NULL,NULL,2,0,2,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(4,'3573f49b2e89a3d345e6e84f79b92eb7','akut','2027-01-14',1799918400,1799918700,'gebucht',NULL,0,'team',2,0,'v1:8avrh067xFrCEawPHZ7IyBsa4ZQXTILXEwAiAm/Xqh1+b8BswD5UgzVmjUNGF3b8EG5kgZ5u0LV04BgfpV79NOPMuSXX8VCkFsQGzEmzrcJePSmAsjcuWhLUtMBWk9GUpaR2x3DdixdwMTyWSISkHSvEb+qx+xCSrigXIn6RZlhKcysS070XUdN4HHHTwRy/AZkkqmgqlAL7v6VIrAyz',NULL,NULL,3,0,3,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(5,'3ac719c21beb2f30c9c2646bd65ccd78','akut','2027-01-12',1799745000,1799745300,'abgesagt',NULL,0,'team',3,0,'v1:epNjUUqEWe2Z8fG9AbeKfo0a2pzl/1RsYXqy5wKwECwys8eydhqnKLLgAO7uzi45c6AiJXhSApq9QnsBWi+y1+uC8faScHEHJpR4NPr1jiDwBURUqDJArXfjho4M5HcBbgvBpcHtt4bq5+gydetC4jXebz7gadR+tmTCihogkB8eWkJisubb5HHnGjdmqNM8D/Ij7vkWQgvExAokOqOB',NULL,NULL,NULL,0,2,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(6,'02bea6b27bf65bebd772777ee8e0e12e','akut','2027-01-12',1799745300,1799745600,'gebucht',NULL,0,'team',4,0,'v1:Iqi/mooq8U/g7PnkEDWB1w9t4nt9eyhrIYQPpouYHfvWeD+azLOgJc/UIEMvZ5wDODXt+7KtFxPvfviIoS763SzyxM0jogT0AQNeT55j1YPcYXJ8jhmX/7kfTkSLP8BHP6hpBmjT+rCix9UcqNyfRmOCLxSVdqe4Pvt5kJG6Fq47L7XYStqD0YEQzzhyhKVMnR8EclzXRq2cclpPWWHj',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(7,'fcf0ea5146d96d35e6c7f47125375f1f','akut','2027-01-12',1799744700,1799745000,'gebucht',NULL,0,'homepage',5,0,'v1:FAtzmXRBE0gUZxK3o2oPaU1TF0ZdVWZGrRy9zcBPhVNFs1mrItyfr+MZTbry7vja+ie07cPiBntNR429TLH1+InoB+ybDOlKWO5MjXr8yLFP1t9TfeJWBJ91HD6TzEtiFSXu9A5I03225TmWoSNb9j3LE43cinv1zuigmGC6lhsOGYX2E6o6UQhX32FN4mrRHiW4LpCqLzR0oXnHVS05T8zObvmhbpuBpOQci3/+OZZqkpjzfQS9L9Y1Y6sPkQK/SNQ=',NULL,'3f064aad2622bd34ac8696883d3e537a7d9ace8ddac06a5312f8df7af7a299d4',NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'fcf0ea5146d96d35e6c7f47125375f1f',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(8,'010acaaa425fdb1f1c63154d946560e4','akut','2027-01-12',1799745600,1799745900,'verlegt',NULL,0,'homepage',6,0,'v1:wqzKIv7zcq1YGWQtlxrpj1wsCQAP0OxmSCwi1gPDVo6pxYuggVmFZvucx1xQ7lNa9pA6gK+JoKO/ZbmWXhoxY65J0YYVcUCLB7ajv0D9lyzaQmdUnfRSu2MYb3kyjA4ZYOL0vABNuHbeMLuJo0iW16IOX3wtypqueFCHpA/qEgaTB+QlkTJM//91qbQvgvbFAUr3fku55fc9LTuTheZeAU42+XqmIjkypPhyvxs07wcy5C8thTJrxv41qQf0/WsyUqY=',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(9,'68c4e879e0155e0705e09ef46cea69a0','akut','2027-01-14',1799919600,1799919900,'gebucht',NULL,0,'homepage',6,0,'v1:EtpxWzrpattpuhSm9LDCUzfF44RKLiU47d1LNlsujSatJ3KKDyJWOKt8kpqCvZrM+5b+XMewf4gx/MXIeXpdrEg2UQFCbsQeOyKT+LjXXIgeEPuaeSF8jaZUW/w5rAgUd7lYUKxog3nggQGGs3zai2IePJsR06QI2wBpND/raR72hSbt/0VuO1664AAACOfrzhJyBfpIZC6SYfjwAYPVBfbNcDKNyTrvd++it+VsD8uoBRWMTMmd6de28hyZF9KMgwM=',NULL,'e585dad7a6efa1940cbd652b038b36f492a291a1060e57d40f5875fd848090d4',8,0,2,NULL,NULL,NULL,'praxisherz',NULL,'010acaaa425fdb1f1c63154d946560e4',1799740800,0,0,0,0,0,'');
INSERT INTO "termine" VALUES(10,'1311ad4620e805b0e5233b3c0d5691dc','akut','2027-01-20',1800429000,1800429300,'gebucht',NULL,0,'telefon',7,0,'v1:743YZ5uxNQ77zVeR/7ZR7D7ythESz6sD9dU8IQg2PIJmEm3jYfR/Zto9dKe8hl3NJEcij0e6bGzyLOvb9RFzAHQQhZZPjzzlTEKUMCcc3Fko6yba1gQjXzzPyyjKJrJBjIfze3qwkUzXMOJbapSgxz4wktCtsPXHsbqts0+zyr39SrXI',NULL,NULL,NULL,0,1,NULL,NULL,NULL,'praxisherz',NULL,'',1799740200,0,0,0,0,0,'');
CREATE TABLE terminlinks(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, code_hash TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung),
                person INT NOT NULL REFERENCES personen(id), daten TEXT NOT NULL, quelle TEXT NOT NULL CHECK(quelle IN ('team','anliegen','recall','absage')), vorgang TEXT NOT NULL DEFAULT '', fuer TEXT NOT NULL DEFAULT '',
                ab TEXT NOT NULL DEFAULT '', bis TEXT NOT NULL, stand TEXT NOT NULL CHECK(stand IN ('wartet','offen','gebucht','abgelaufen','fehler','zurueck','ersetzt','erledigt')), folge INT NOT NULL DEFAULT 0,
                job TEXT NOT NULL DEFAULT '', sms TEXT NOT NULL DEFAULT 'wartet' CHECK(sms IN ('wartet','gesendet','fehler')), meldung TEXT NOT NULL DEFAULT '', termin INT, fassung INT NOT NULL DEFAULT 1,
                gemeldet INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, geaendert INT NOT NULL, ende TEXT NOT NULL DEFAULT '');
CREATE TABLE uebergaben(id TEXT PRIMARY KEY, login TEXT NOT NULL, daten TEXT NOT NULL, zeit INT NOT NULL) WITHOUT ROWID;
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT, art TEXT NOT NULL DEFAULT 'folge' CHECK(art IN ('folge','reihe')), sms INT NOT NULL DEFAULT 0, absage INT NOT NULL DEFAULT 0, haupt INT NOT NULL DEFAULT 0);
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);
INSERT INTO "verlauf" VALUES(1,1,1,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(2,2,2,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(3,3,2,1799740800,'Carla','verlegt','v1:B5XrrAU//ZckOVZGt82Xw8tlA+UKWb2955yKCkjd/Q4PJkgiEtwKuBRfJUsAQbxOphxsHxfNWA==');
INSERT INTO "verlauf" VALUES(4,4,2,1799740800,'Carla','verlegt','v1:gRBDwg/+v2jMi/pgXgNfA8agGqdgiPjsVcCRDwiTHrWQp7AdFPJ9HA9QedwGUM+uNW0PaMQ40g==');
INSERT INTO "verlauf" VALUES(5,5,3,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(6,6,4,1799740800,'Carla','vergeben','');
INSERT INTO "verlauf" VALUES(7,7,5,1799740800,'Patient','online gebucht','');
INSERT INTO "verlauf" VALUES(8,8,6,1799740800,'Patient','online gebucht','');
INSERT INTO "verlauf" VALUES(9,9,6,1799740800,'Carla','verlegt','v1:ZC3frFmNalPmfI5V4OWAYjOfRH6P0S70x5HOuDLQDUHHmZE62cAHCg4/OdolmMs/2Yc+1UJ+4Q==');
INSERT INTO "verlauf" VALUES(10,5,3,1799740800,'x','abgesagt','');
INSERT INTO "verlauf" VALUES(11,10,7,1799740200,'Carla Muster','vergeben','');
CREATE TABLE verzug_info(termin INT NOT NULL REFERENCES termine(id), minuten INT NOT NULL, zeit INT NOT NULL, nachricht INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', PRIMARY KEY(termin, minuten)) WITHOUT ROWID;
CREATE TABLE vorgaenge(vorgang TEXT PRIMARY KEY, termin INT NOT NULL UNIQUE REFERENCES termine(id), fuer TEXT NOT NULL DEFAULT '', fassung INT NOT NULL DEFAULT 0, gemeldet TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
INSERT INTO "vorgaenge" VALUES('20270112_085000_abc',10,'',1799740200,'60eae6331a2131da75b11b17ec6f3a98');
CREATE TABLE warteliste(id INTEGER PRIMARY KEY, person INT, terminart TEXT, daten TEXT, von TEXT, bis TEXT, zeiten TEXT, stand TEXT, angebot INT REFERENCES termine(id), angebot_bis INT, zeit INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', abgelehnt TEXT NOT NULL DEFAULT '[]', beendet INT NOT NULL DEFAULT 0);
CREATE TABLE wochen(montag TEXT NOT NULL, terminart TEXT NOT NULL, was TEXT NOT NULL, zahl INT NOT NULL, PRIMARY KEY(montag, terminart, was)) WITHOUT ROWID;
CREATE TABLE wochen_wahl(montag TEXT PRIMARY KEY, muster TEXT NOT NULL, wer TEXT, zeit INT);
CREATE TABLE zaehler(id INTEGER PRIMARY KEY, person INT NOT NULL, tag TEXT, was TEXT CHECK(was IN ('termin','verschoben','verschoben_kurz','abgesagt_kurz','nicht_erschienen')),
  terminart TEXT, termin_kennung TEXT, entschuldigt TEXT DEFAULT '', UNIQUE(termin_kennung, was, tag));
CREATE TABLE zeitplaene(id INTEGER PRIMARY KEY AUTOINCREMENT, terminart TEXT NOT NULL REFERENCES terminarten(kennung),
                regel TEXT NOT NULL CHECK(regel IN ('normal','tag','nach_urlaub','vor_urlaub','quartal_anfang','quartal_ende')),
                ab TEXT NOT NULL DEFAULT '', wochen INT NOT NULL DEFAULT 0 CHECK(wochen BETWEEN 0 AND 4), je_person INT NOT NULL DEFAULT 0, wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL DEFAULT 0, tage INT NOT NULL DEFAULT 0 CHECK(tage BETWEEN 0 AND 20),
                CHECK((regel IN ('normal','tag')) = (wochen = 0)), CHECK(regel <> 'tag' OR ab <> ''), CHECK(regel IN ('normal','tag') OR ab = ''));
INSERT INTO "zeitplaene" VALUES(1,'akut','normal','',0,0,'',0,0);
INSERT INTO "zeitplaene" VALUES(2,'t8b770a5655','normal','',0,0,'',0,0);
INSERT INTO "zeitplaene" VALUES(3,'t8b770a5655','tag','2027-01-29',0,0,'Carla Muster',1799740800,0);
INSERT INTO "zeitplaene" VALUES(4,'t8b770a5655','quartal_anfang','',1,0,'Carla Muster',1799740800,0);
INSERT INTO "zeitplaene" VALUES(5,'t8b770a5655','vor_urlaub','',2,0,'Carla Muster',1799740800,0);
CREATE TABLE zeitsperren(id INTEGER PRIMARY KEY AUTOINCREMENT, wochentag INT NOT NULL, woche INT NOT NULL DEFAULT 0, ab TEXT NOT NULL, bis_tag TEXT NOT NULL DEFAULT '', von INT NOT NULL, bis INT NOT NULL CHECK(bis > von),
                grund TEXT NOT NULL DEFAULT '', wer TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, weg INT NOT NULL DEFAULT 0, ressource INT NOT NULL DEFAULT 0);
INSERT INTO "zeitsperren" VALUES(1,4,0,'2027-01-21','2027-01-21',630,645,'Teambesprechung','Carla',1799740800,0,0);
CREATE TABLE zeitsperren_aus(sperre INT NOT NULL REFERENCES zeitsperren(id), tag TEXT NOT NULL, PRIMARY KEY(sperre, tag)) WITHOUT ROWID;
CREATE TABLE zellen(ressource INT NOT NULL, spur INT NOT NULL, zelle INT NOT NULL, art TEXT NOT NULL CHECK(art IN ('termin','puffer','homepage','wird_geholt','gesperrt')),
  termin INT REFERENCES termine(id), PRIMARY KEY(ressource, spur, zelle)) WITHOUT ROWID;
INSERT INTO "zellen" VALUES(1,0,5999148,'termin',1);
INSERT INTO "zellen" VALUES(1,0,5999149,'termin',7);
INSERT INTO "zellen" VALUES(1,0,5999151,'termin',6);
INSERT INTO "zellen" VALUES(1,0,5999153,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999155,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999156,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999158,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999159,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999413,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999414,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999416,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999417,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999419,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999420,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999422,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999423,'homepage',NULL);
INSERT INTO "zellen" VALUES(1,0,5999728,'termin',4);
INSERT INTO "zellen" VALUES(1,0,5999732,'termin',9);
INSERT INTO "zellen" VALUES(1,0,6001430,'termin',10);
CREATE UNIQUE INDEX termine_ersetzt ON termine(ersetzt) WHERE ersetzt IS NOT NULL AND stand IN ('halten','vorgemerkt','gebucht');
CREATE UNIQUE INDEX warteliste_angebot ON warteliste(angebot) WHERE angebot IS NOT NULL;
CREATE UNIQUE INDEX warteliste_person ON warteliste(person) WHERE stand = 'angeboten';
CREATE INDEX termine_tag ON termine(tag);
CREATE INDEX termine_person ON termine(person);
CREATE INDEX personen_name ON personen(name_hash);
CREATE INDEX zellen_termin ON zellen(termin);
CREATE INDEX kontingent_termin ON kontingent(termin);
CREATE INDEX verlauf_termin ON verlauf(termin);
CREATE INDEX online_tag ON online(tag, stand);
CREATE INDEX online_eingang_termin ON online_eingang(termin);
CREATE UNIQUE INDEX termine_link ON termine(link_hash) WHERE link_hash IS NOT NULL;
CREATE INDEX nachrichten_termin ON nachrichten(termin);
CREATE INDEX erinnerungen_stand ON erinnerungen(stand, zeit);
CREATE UNIQUE INDEX terminarten_nr ON terminarten(nr);
CREATE UNIQUE INDEX zeitplaene_eins ON zeitplaene(terminart, regel, ab);
CREATE INDEX fenster_plan ON fenster(plan, wochentag);
CREATE INDEX termine_verbund ON termine(verbund) WHERE verbund IS NOT NULL;
CREATE UNIQUE INDEX terminlinks_vorgang ON terminlinks(vorgang) WHERE vorgang <> '' AND stand IN ('wartet','offen');
CREATE UNIQUE INDEX terminlinks_person ON terminlinks(person, terminart) WHERE stand IN ('wartet','offen');
CREATE INDEX ausfaelle_zeit ON ausfaelle(bis, von);
CREATE UNIQUE INDEX telefonliste_person ON telefonliste(ausfall, person) WHERE stand = 'offen';
CREATE INDEX ausfall_termine_ausfall ON ausfall_termine(ausfall);
CREATE INDEX ausfall_termine_neu ON ausfall_termine(neu) WHERE neu IS NOT NULL;
CREATE UNIQUE INDEX menue_wahl ON menue(anruf, wahl);
CREATE UNIQUE INDEX menue_gebucht ON menue(anruf) WHERE stand = 'gebucht';
CREATE UNIQUE INDEX menue_termin ON menue(termin) WHERE termin IS NOT NULL;
CREATE UNIQUE INDEX menue_vorgang ON menue(vorgang) WHERE vorgang IS NOT NULL;
CREATE INDEX menue_nummer ON menue(nummer, zeit);
CREATE INDEX menue_gehalten ON menue(tag) WHERE stand = 'gehalten';
CREATE INDEX terminboegen_termin ON terminboegen(termin);
CREATE INDEX anrufe_termin ON anrufe(termin);
CREATE TRIGGER kontingent_voll BEFORE INSERT ON kontingent WHEN NEW.nr > (SELECT hoechstens FROM fenster_arten WHERE fenster = NEW.fenster AND terminart = NEW.terminart)
  BEGIN SELECT RAISE(ABORT, 'Höchstzahl erreicht'); END;
CREATE TRIGGER sperren_nur_nach_rueckfrage BEFORE INSERT ON sperren WHEN NOT EXISTS (SELECT 1 FROM rueckfragen r WHERE r.id = NEW.rueckfrage AND r.person = NEW.person
  AND r.stand = 'fertig' AND r.ergebnis = 'sperren' AND r.wer <> '') BEGIN SELECT RAISE(ABORT, 'Erst Rückfrage abschließen'); END;
CREATE INDEX einladungen_termin ON einladungen(termin) WHERE termin IS NOT NULL;
CREATE UNIQUE INDEX ressourcen_bereich ON ressourcen(bereich) WHERE bereich > 0;
DELETE FROM "sqlite_sequence";
INSERT INTO "sqlite_sequence" VALUES('termine',10);
INSERT INTO "sqlite_sequence" VALUES('zeitsperren',1);
INSERT INTO "sqlite_sequence" VALUES('online',15);
INSERT INTO "sqlite_sequence" VALUES('zeitplaene',5);
COMMIT;
PRAGMA user_version = 15;
