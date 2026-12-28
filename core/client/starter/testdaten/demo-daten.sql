-- Erfundene Daten zu demo.sql. Daraus entsteht demo.sicherung (siehe sicherung_test.go); „Mustermann“, „Erika“ und „Geheim“ dürfen nie in Summen oder Hinweisen stehen, „Geheim“ auch nicht im Verzeichnis.
INSERT INTO demo.mitglied VALUES ('arzt-1','AB'),('arzt-2','CD'),('arzt-3','Erika Mustermann');
INSERT INTO demo.gast (nr,geboren,vorname,nachname) SELECT 'p'||n, CASE n WHEN 3 THEN date '2022-05-05' WHEN 4 THEN date '1950-10-20' ELSE date '1980-01-01' END, 'Erika', E'Muster\tmann\\Geheim' FROM generate_series(1,12) n;
INSERT INTO demo.modell VALUES ('m1',501,9001),('m2',502,9002),('m3',599,9003);
INSERT INTO demo.modellname VALUES (501,'AOK_XX_HZV_S15'),(502,'BKK_XX_HZV_S2');
INSERT INTO demo.police (nr,person,modell,von,bis,fuer_andere,tarif,satz) VALUES
 ('v1','p1',NULL,'2020-01-01',NULL,false,NULL,NULL),('v2','p2',NULL,'2020-01-01',NULL,false,NULL,NULL),
 ('v3','p3','m1','2026-01-01',NULL,false,NULL,NULL),('v4','p4','m1','2026-10-01',NULL,false,NULL,NULL),
 ('v5','p5','m2','2026-01-01','2026-09-30',false,NULL,NULL),('v6','p6','m1','2026-10-01',NULL,true,NULL,NULL),
 ('v2h','p2','m1','2026-07-01',NULL,false,NULL,NULL),
 ('v7','p7',NULL,'2020-01-01',NULL,false,'Standard (normal)',NULL),('v8','p8',NULL,'2020-01-01',NULL,false,'Hausregel',NULL),
 ('v9','p9',NULL,'2020-01-01',NULL,false,'Erika Mustermann',2),('v10','p10',NULL,'2020-01-01',NULL,false,NULL,NULL);
INSERT INTO demo.akte (nr,sorte,police,quartalszahl,offen_seit,ohne_rechnung,zettel,satz,notiz) VALUES
 ('a1',1,'v1',20264,'2026-10-02',false,'z1',NULL,E'Mustermann\nGeheim'),('a2',1,'v2',NULL,'2026-10-05',true,'z2',NULL,'Geheim'),
 ('a3',2,'v3',20264,'2026-10-02',false,NULL,NULL,NULL),('a4',2,'v4',20264,'2026-10-02',false,NULL,NULL,NULL),
 ('a5',2,'v5',20263,'2026-07-02',false,NULL,NULL,NULL),('a6',2,'v6',20264,'2026-10-02',false,NULL,NULL,NULL),
 ('a7',3,'v7',NULL,'2026-10-02',false,NULL,NULL,NULL),('a8',3,'v8',NULL,'2026-10-02',false,NULL,NULL,NULL),
 ('a9',3,'v9',NULL,'2026-10-02',false,NULL,NULL,NULL),('a10',4,'v10',NULL,'2026-10-02',false,NULL,NULL,NULL),
 ('a11',1,'v1',20263,'2026-07-02',false,'z3',NULL,NULL),('a12',9,'v1',20264,'2026-10-02',false,NULL,NULL,NULL);
INSERT INTO demo.zettel VALUES ('z1',1,'Geheim'),('z2',3,'Geheim'),('z3',77,'Geheim');
INSERT INTO demo.treffen (nr,akte,mitglied,wann,beleg) VALUES
 ('t1','a1','arzt-1','2026-10-02 09:00+02',NULL),('t1b','a1','arzt-2','2026-12-01 09:00+01',NULL),
 ('t2','a2','arzt-1','2026-10-05 09:00+02',NULL),('t3','a3','arzt-1','2026-10-06 09:00+02',NULL),
 ('t3b','a3','arzt-1','2026-10-06 09:20+02',NULL),('t1c','a1','arzt-2','2026-12-01 11:00+01',NULL),('t1d','a1','arzt-2','2026-12-01 00:00+01',NULL), -- t3b: derselbe Kontakt, t1c: ein zweiter, t1d: Uhrzeit unbekannt
 ('t4','a4','arzt-2','2026-10-21 09:00+02',NULL),('t4b','a4','arzt-2','2026-10-19 09:00+02',NULL),
 ('t5','a5','arzt-1','2026-09-30 23:30+02',NULL),('t6','a6','arzt-1','2026-10-07 09:00+02',NULL),
 ('t7','a7','arzt-3','2026-10-08 09:00+02','b1'),('t7b','a7','arzt-1','2026-10-09 09:00+02','b2'),
 ('t8','a8',NULL,'2026-10-08 09:00+02',NULL),('t9','a9','arzt-1','2026-10-08 09:00+02',NULL),
 ('t10','a10','arzt-1','2026-10-08 09:00+02',NULL),
 ('t11','a11','arzt-1','2026-09-30 22:30+00',NULL), -- in Deutschland schon der 1. Oktober
 ('t12','a12','arzt-1','2026-10-08 09:00+02',NULL),('t13','a1','arzt-1','2027-03-01 09:00+01',NULL);
INSERT INTO demo.posten VALUES
 ('l1','t1','03230'),('l2','t1','03220'),('l3','t1b','03220H'),('l4','t1b','40100'),('l5','t1b','99999'),('l6','t1d','88888'),('l7','t1c','77777'),
 ('l8','t2','89111'),('l9','t2','88115'),('l10','t11','03230'),
 ('l11','t3','0000'),('l12','t3','0003'),('l13','t4','0000'),('l14','t4b','0000'),('l15','t5','0000'),('l16','t6','0000'),('l17','t3b','56789'),
 ('l18','t7','1'),('l19','t7','1'),('l20','t7','5'),('l21','t7b','1'),
 ('l22','t8','5'),('l23','t8','IGEL9'),('l24','t8','Mustermann'),('l25','t8','70'),('l26','t9','1'),('l27','t10','6'),('l28','t12','03230'),('l29','t13','03230'),('l30','t8','250'),('l31','t8','800');
INSERT INTO demo.posten_extra VALUES ('l1',1,3,NULL),('l22',2,NULL,3.5),('l4',9,NULL,NULL),('l27',3,NULL,12.34),('l12',1,2,NULL);
INSERT INTO demo.beleg (nr,mappe,ungueltig) VALUES ('b1','mp1',false),('b2','mp2',true);
INSERT INTO demo.beleg_zeile VALUES ('mp1','1','2026-10-08 09:00+02',2,21.44),('mp1','5','2026-10-08 09:00+02',1,10.72),('mp2','1','2026-10-09 09:00+02',1,999);
INSERT INTO demo.liste_k VALUES ('k1','03230','2020-01-01',NULL),('k2','03220','2020-01-01','2026-09-30'),('k2n','03220','2026-10-01',NULL),('k3','03220H','2020-01-01',NULL),('k4','40100','2020-01-01',NULL),
 ('k5','99999','2020-01-01','2025-12-31'),('k6','88888','2020-01-01',NULL),('k7','77777','2020-01-01',NULL),('k8','89111','2020-01-01',NULL),('k9','88115','2020-01-01',NULL);
INSERT INTO demo.liste_k_wert VALUES ('k1',1,128,7),('k1',1,999,3),('k2',1,100,7),('k2n',1,130,NULL),('k3',1,130,7),('k4',2,3.05,7),('k6',1,10,7),('k6',1,20,NULL),('k7',5,10,7),('k8',2,11.0000001,7);
INSERT INTO demo.jahreswert VALUES (2025,12.3934),(2026,12.7404);
INSERT INTO demo.liste_m VALUES ('h1',9001,'0000','2020-01-01',NULL),('h2',9002,'0','2020-01-01',NULL),('h3',9001,'3','2020-01-01',NULL),('h4',9001,'56789','2020-01-01',NULL),
 ('h5',9001,'0001A','2020-01-01',NULL),('h6',9001,'0001B','2020-01-01',NULL),('h7',9002,'0001A','2020-01-01',NULL);
INSERT INTO demo.liste_m_form VALUES ('f1','h1',true),('f1b','h1',false),('f2','h2',true),('f3','h3',true),('f4','h4',true),('f4b','h4',true);
INSERT INTO demo.liste_m_preis VALUES ('f1',60,'2020-01-01'),('f1',65,'2026-10-20'),('f1',70,'2027-01-01'),('f1b',1,'2020-01-01'),('f2',50,NULL),('f3',20.50,'2020-01-01'),('f4',1,'2020-01-01'),('f4b',2,'2020-01-01');
INSERT INTO demo.liste_p VALUES ('1','B',80,NULL,NULL),('5','B',80,NULL,NULL),('6','B',100,NULL,NULL),('70','B',40,NULL,NULL),('250','M',40,NULL,NULL);
INSERT INTO demo.liste_p_haus VALUES ('IGEL9','B',NULL,NULL,25,NULL),('Mustermann','B',NULL,30,NULL,NULL),('70','B',40,NULL,NULL,1);
INSERT INTO demo.tarif VALUES ('c1','Standard (normal)',5.82873),('c2','Leer',5.82873);
INSERT INTO demo.tarif_haus VALUES ('c3','Hausregel',5.82873);
INSERT INTO demo.tarif_satz VALUES ('c1',1,2.3),('c1',2,1.8);
INSERT INTO demo.tarif_haus_satz VALUES ('c3',1,2.3),('c3',2,1.8);
-- Verzeichnis und Hinweise: Die Nummer des Patienten ist 1000 + n, p12 hat keine.
UPDATE demo.gast SET kundennr = 1000 + substr(nr,2)::int, sex = CASE WHEN nr IN ('p3','p5') THEN 1 WHEN nr = 'p6' THEN 9 ELSE 2 END WHERE nr <> 'p12';
UPDATE demo.gast SET nachname = E'Muster\tmann' WHERE nr <> 'p12';
UPDATE demo.gast SET nachname = 'Beispiel', vorname = 'Max', anrede = 'Dr.', vorsilbe = 'von', weg = 'Musterweg', hausnr = '1a', beiwerk = 'Hinterhaus', postzahl = '00000', stadt = 'Musterstadt', staat = 'D', dauergast = true WHERE nr = 'p1';
UPDATE demo.gast SET verstorben = '2026-11-02' WHERE nr = 'p9';
UPDATE demo.gast SET pflegestufe = 3, dauergast = false WHERE nr = 'p4';
UPDATE demo.police SET form = 1, kassennr = '109900001', stammkasse = '109900001' WHERE nr IN ('v1','v2');
UPDATE demo.police SET form = 2 WHERE nr IN ('v7','v8','v9');
UPDATE demo.police SET form = 3 WHERE nr = 'v10';
INSERT INTO demo.police (nr,person,von,fuer_andere,form,kassennr,stammkasse) VALUES ('v11','p11','2020-01-01',false,1,'9900003','9900003'),('v7b','p7','2019-01-01',false,8,NULL,NULL);
INSERT INTO demo.rufnummer VALUES ('u1','030 23125 101','Privat','Geheim'),('u2','0171 3920001','Handy','Geheim'),('u3','siehe Geheim','Privat',NULL),('u4','030 23125 102','Tante Erika',NULL);
INSERT INTO demo.gast_ruf VALUES ('p1','u2',1),('p1','u1',0),('p2','u3',0),('p3','u4',0);
INSERT INTO demo.postfach VALUES ('e1','max@example.org','Privat'),('e2','keine','Privat');
INSERT INTO demo.gast_postfach VALUES ('p1','e1',0),('p2','e2',0);
-- 1 = aktiv, 2 = Vertretung, 3 = nicht, 4 = beantragt; p2: Vertrag läuft, aber für dieses Quartal steht nichts da; p5: Vertrag beendet
INSERT INTO demo.meldung VALUES ('p3',501,20263,1),('p3',501,20264,1),('p4',501,20264,1),('p2',501,20263,1),('p5',502,20263,1),('p6',501,20264,2),('p7',502,20263,1),('p7',502,20264,3),('p8',501,20264,4),('p10',501,20264,7);
INSERT INTO demo.vorlage VALUES ('v1','2026-10-02',false),('v3','2026-10-06',true),('v4','2026-10-21',false),('v2',NULL,false);
INSERT INTO demo.verabredung (nr,gast,wann,bemerkung) VALUES ('k1','p3','2026-10-06 09:00+02','Geheim'),('k2','p1','2026-12-01 09:00+01','Geheim');
INSERT INTO demo.verabredung_bild VALUES ('k2','raum-1');
-- grad 1 = G, 2 = V, 3 = A, 4 = Z; dauer 1 = akut, 2 = Dauerdiagnose, 3 = anamnestisch. F10 ist gesperrt, „-“ ein Platzhalter, die Diagnose von p2 ist beendet
INSERT INTO demo.befund VALUES ('d1','p1','I10.90',1,2,'2020-01-01',NULL,'Geheim'),('d2','p1','F10.2',1,2,'2020-01-01',NULL,'Geheim'),('d3','p1','J44.90',2,1,'2026-10-02',NULL,'Geheim'),('d4','p1','-',0,1,'2026-10-02',NULL,'Geheim'),
 ('d5','p2','E11.90',1,2,'2020-01-01','2026-06-30',NULL),('d6','p3','C50.9',1,2,'2024-01-01',NULL,NULL),('d7','p4','F00.1',1,2,'2025-01-01',NULL,NULL),('d8','p4','I25.9',1,3,'2010-01-01',NULL,NULL),('d9','p4','E10.90',9,2,'2020-01-01',NULL,NULL),('d10','p1','ABC',1,1,'2026-10-02',NULL,'Geheim'),('d11','p6','K52.9',1,1,'2026-10-07',NULL,NULL);
INSERT INTO demo.akte_befund VALUES ('a1','d1'),('a1','d2'),('a1','d3'),('a1','d4'),('a11','d1'),('a3','d6'),('a4','d7'),('a6','d11');
INSERT INTO demo.programm VALUES ('p1',2,'2026-05-05 09:00+02'),('p1',2,'2026-08-15 09:00+02'),('p4',9,'2026-10-21 09:00+02');
-- n1 gilt überall, n2 nur anderswo, n3 hier; einmal mit neun, einmal mit sieben Stellen
INSERT INTO demo.kassenliste VALUES ('n1',501,'109900001','109900001','2020-01-01',NULL),('n2',502,'109900003','109900003','2020-01-01',NULL),('n3',502,'9900004','9900004','2020-01-01',NULL);
INSERT INTO demo.kassenliste_land VALUES ('n2',3,'2020-01-01',NULL),('n3',7,'2020-01-01',NULL);
INSERT INTO demo.liste_m_regel VALUES ('r1',5,'h5','2020-01-01',NULL),('r2',5,'h6','2020-01-01','2025-12-31'),('r3',6,'h5','2020-01-01',NULL),('r4',5,'h6','2026-01-01',NULL);
INSERT INTO demo.liste_m_regel_code VALUES ('r1','C50',true,true,NULL,1),('r2','I50.1',true,false,NULL,1),('r3','Z99',true,true,NULL,1),('r4','I50',true,true,NULL,1),('r4','F10',true,true,NULL,1);
-- Pins, Terminarten, Rechnungen; form 2 = Platzhalter ohne Patient, sorte 2 = keine Privatrechnung. „Tante Erika“ kommt nur einmal vor und darf nie als Name mitgehen
INSERT INTO demo.reiter VALUES ('x1','STOP','Stop'),('x2','k, "2"','Vorsorge'),('x3','k3','Tante Erika');
INSERT INTO demo.notizblatt SELECT 'nb'||n, 'p'||n, CASE WHEN n IN (1,4) THEN array['STOP','k, "2"'] WHEN n <= 7 THEN array['STOP'] WHEN n = 8 THEN array['k3',NULL] END, 'Geheim' FROM generate_series(1,12) n;
INSERT INTO demo.notizblatt VALUES ('nb20','p2',NULL,'Geheim'),('nb21','p1',array['STOP'],'Geheim'),('nb22','p10',array['unbekannt'],'Geheim');
INSERT INTO demo.anlass VALUES ('an1','Sprechstunde'),('an2','Notiz intern'),('an3','Tante Erika');
INSERT INTO demo.verabredung SELECT 'kn'||n, 'p2', timestamptz '2026-12-21 09:00+01' + n * interval '1 day', 'Geheim', 'an2', 1 FROM generate_series(0,5) n;
INSERT INTO demo.verabredung SELECT 'ks'||n, 'p1', timestamptz '2027-01-11 09:00+01' + n * interval '7 days', 'Geheim', 'an1', 1 FROM generate_series(0,4) n;
INSERT INTO demo.verabredung VALUES ('kx1','p3','2026-12-20 23:30+01','Geheim','an1',1),('kx2','p3','2027-02-01 09:00+01','Geheim','an3',1),('kx3',NULL,'2026-12-22 09:00+01','Geheim','an1',2),('kx4','p4','2026-12-23 09:00+01','Geheim','an1',2);
INSERT INTO demo.beleg SELECT 'r'||n, 'mr'||n, n = 5, x.k, x.z, x.s, x.d::date, CASE WHEN n = 9 THEN 2 ELSE 1 END, 'Erika Geheim' FROM (VALUES
 (1,'RG-2026-00017',0,81.21,'2026-10-08'),(2,'RG-2026-00018',0,120,'2026-10-09'),(3,'2026/77',2,45.5,'2026-11-02'),(4,'A 1204',0,60,'2026-11-03'),(5,'RG-2026-00020',0,99,'2026-11-04'),
 (6,'RG-2026-00021',0,33.33,'2026-12-01'),(7,'RG-2023-00001',0,10,'2023-10-01'),(8,NULL,0,10,'2026-12-02'),(9,'BG-1',0,10,'2026-12-03'),(10,'Erika Mustermann',0,10,'2026-12-04')) x(n,k,z,s,d);
INSERT INTO demo.beleg_eingang VALUES ('r1',81.20,'2026-10-20 23:30+00',0),('r2',50,'2026-10-21 09:00+02',0),('r2',20,'2026-11-21 09:00+01',3),('r3',40,'2026-11-20 09:00+01',0),('r3',5.5,'2026-11-25 09:00+01',0),('r5',99,'2026-11-26 09:00+01',0),('r6',10,'2026-12-02 09:00+01',0),('r6',-10,'2026-12-03 09:00+01',0),('r7',10,'2023-10-05 09:00+02',0);
