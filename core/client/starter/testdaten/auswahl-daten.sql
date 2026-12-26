-- Erfundene Daten zu demo.sql für die Auswahl der Patienten im Verzeichnis. Daraus entsteht auswahl.sicherung (siehe sicherung_test.go). Nummer = 1000 + n, Stand 20.12.2026.
INSERT INTO demo.mitglied VALUES ('arzt-1','AB'),('arzt-2','CD'),('arzt-3','Erika Mustermann');
INSERT INTO demo.gast (nr,geboren,vorname,nachname,kundennr,sex) SELECT 'p'||n, date '1980-01-01', 'Erika', 'Beispiel'||n, 1000 + n, 2 FROM generate_series(1,15) n;
INSERT INTO demo.modell VALUES ('m1',501,9001);
INSERT INTO demo.modellname VALUES (501,'AOK_XX_HZV_S15');
INSERT INTO demo.police (nr,person,von,fuer_andere,form) SELECT 'v'||n, 'p'||n, date '2015-01-01', false, CASE WHEN n = 12 THEN 2 WHEN n = 13 THEN 3 ELSE 1 END FROM generate_series(1,15) n;
-- p8 nimmt teil, p9 ist woanders eingeschrieben, p14 abgelehnt, p15 beendet
INSERT INTO demo.police (nr,person,modell,von,bis,fuer_andere) VALUES ('h8','p8','m1','2020-01-01',NULL,false),('h9','p9','m1','2020-01-01',NULL,true),('h14','p14','m1','2020-01-01',NULL,false),('h15','p15','m1','2020-01-01','2024-12-31',false);
INSERT INTO demo.meldung VALUES ('p8',501,20264,1),('p9',501,20264,2),('p14',501,20264,3),('p15',501,20244,1);
INSERT INTO demo.akte (nr,sorte,police,quartalszahl,offen_seit) VALUES
 ('a1',1,'v1',20192,'2019-05-06'),('a2',1,'v2',20234,'2023-12-31'),('a3',1,'v3',20241,'2024-01-01'),('a4',1,'v4',20251,'2025-03-03'),('a5',1,'v5',20192,'2019-05-06'),('a5b',1,'v5',20251,'2025-03-03'),
 ('a9',1,'v9',20192,'2019-05-06'),('a10',1,'v10',20263,'2026-07-01'),('a11',1,'v11',20251,'2025-03-03'),('a12',3,'v12',NULL,'2025-03-03'),('a13',4,'v13',20251,'2025-03-03'),('a15',2,'h15',20241,'2024-02-02');
INSERT INTO demo.treffen (nr,akte,mitglied,wann) VALUES
 ('t1','a1','arzt-1','2019-05-06 09:00+02'),('t2','a2','arzt-1','2023-12-31 22:30+00'),('t3','a3','arzt-1','2023-12-31 23:30+00'), -- 23.30 Uhr am 31. und 0.30 Uhr am 1. in Deutschland
 ('t4','a4','arzt-2','2025-03-03 09:00+01'),('t5','a5','arzt-1','2019-05-06 09:00+02'),('t5b','a5b','arzt-2','2025-03-03 09:00+01'),('t9','a9','arzt-1','2019-05-06 09:00+02'),
 ('t11','a11','arzt-1','2025-03-03 09:00+01'),('t11b','a11','arzt-1','2025-03-04 09:00+01'),('t11c','a11','arzt-1','2027-03-04 09:00+01'), -- ohne Ziffer, ohne Eintrag, erst künftig
 ('t12','a12','arzt-3','2025-03-03 09:00+01'),('t13','a13','arzt-1',NULL),('t15','a15',NULL,'2024-02-02 09:00+01');
INSERT INTO demo.posten VALUES ('l1','t1','03230'),('l2','t2','03230'),('l3','t3','03230'),('l4','t4','03230'),('l5','t5','03230'),('l5b','t5b','03230'),('l9','t9','03230'),
 ('l11',  't11',''),('l11b','t11',' '),('l11d','t11',NULL),('l11c','t11c','03230'),('l12','t12','1'),('l13','t13','6'),('l15','t15','0000');
INSERT INTO demo.verabredung (nr,gast,wann) VALUES ('k7','p7','2027-02-01 09:00+01'),('k1','p1','2026-12-19 09:00+01');

-- Im Zweifel dabei: p16 nimmt teil, ohne dass ein Vertrag dasteht; p17 hat einen Fall ohne Quartal und Beginn; p18 einen Tag, den niemand lesen kann
INSERT INTO demo.gast (nr,geboren,vorname,nachname,kundennr,sex) SELECT 'p'||n, date '1980-01-01', 'Erika', 'Beispiel'||n, 1000 + n, 2 FROM generate_series(16,18) n;
INSERT INTO demo.police (nr,person,von,fuer_andere,form) SELECT 'v'||n, 'p'||n, date '2015-01-01', false, 1 FROM generate_series(16,18) n;
INSERT INTO demo.meldung VALUES ('p16',501,20264,1);
INSERT INTO demo.akte (nr,sorte,police,quartalszahl,offen_seit) VALUES ('a17',1,'v17',NULL,NULL),('a18',1,'v18',20192,'2019-05-06');
INSERT INTO demo.treffen (nr,akte,mitglied,wann) VALUES ('t18','a18','arzt-1','0044-03-15 09:00+01 BC');
INSERT INTO demo.posten VALUES ('l18','t18','03230');
