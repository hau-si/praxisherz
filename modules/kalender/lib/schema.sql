-- Datenbank des Moduls Kalender, Fassung 1 (kalender.db). Grundsatz: Jeder Termin belegt je Person, Raum oder Gerät die 5-Minuten-Kästchen seiner Zeit
-- (Tabelle zellen, Nummer = Weltzeit durch 300). Der Schlüssel (ressource, spur, zelle) ist einmalig: Zwei Termine auf derselben Zeit lehnt die Datenbank ab.
-- Was danach dazukam, steht in Speicher::umstellen und den Klassen Umstellung…. Von den hier vorbereiteten Tabellen sind inzwischen in Gebrauch: zaehler (ab Fassung 6), folgearten, verbund und
-- verbund_schritte (ab Fassung 8, „Mehrere Termine“), terminarten.telefon (ab Fassung 10, Telefonmenü), anliegen.dauer und .bogen, warteliste, terminarten.fuer_wen, grenzen, rueckfragen und sperren (ab Fassung 11). serien bleibt leer.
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
CREATE TABLE anliegen(id INTEGER PRIMARY KEY, name TEXT NOT NULL, symbol TEXT, terminart TEXT REFERENCES terminarten(kennung), dauer INT, bogen INT,
  hinweis TEXT DEFAULT '', selbstzahler TEXT DEFAULT '', baustein INT DEFAULT 1, pos INT, aktiv INT DEFAULT 1);
CREATE TABLE anliegen_woerter(anliegen INT NOT NULL REFERENCES anliegen(id), wort TEXT NOT NULL, norm TEXT NOT NULL, PRIMARY KEY(anliegen, norm)) WITHOUT ROWID;
CREATE TABLE ressourcen(id INTEGER PRIMARY KEY, art TEXT NOT NULL CHECK(art IN ('praxis','person','raum','geraet')), name TEXT, login TEXT DEFAULT '', spuren INT DEFAULT 1, aktiv INT DEFAULT 1);
CREATE TABLE bedarf(terminart TEXT NOT NULL, gruppe INT NOT NULL, ressource INT NOT NULL REFERENCES ressourcen(id), PRIMARY KEY(terminart, gruppe, ressource)) WITHOUT ROWID;
CREATE TABLE muster(kennung TEXT PRIMARY KEY, name TEXT, regel TEXT CHECK(regel IN ('normal','quartal_anfang','quartal_ende','ferien','hand')), wochen INT DEFAULT 0, zeitraeume TEXT DEFAULT '[]');   -- nicht mehr vorgesehen: andere Zeiten je Terminart stehen seit Fassung 7 in zeitplaene
CREATE TABLE wochen_wahl(montag TEXT PRIMARY KEY, muster TEXT NOT NULL, wer TEXT, zeit INT);   -- nicht mehr vorgesehen (siehe muster)
CREATE TABLE fenster(id INTEGER PRIMARY KEY, muster TEXT NOT NULL, ressource INT NOT NULL, wochentag INT, von INT, bis INT,
  frei_ab_tage INT, frei_ab_uhr INT);   -- Minuten; frei_ab = spät freigegeben
CREATE TABLE fenster_arten(fenster INT NOT NULL REFERENCES fenster(id), terminart TEXT NOT NULL, hoechstens INT, nur_team INT DEFAULT 0, PRIMARY KEY(fenster, terminart)) WITHOUT ROWID;   -- nur_team = in freie Sprechstunde legen
CREATE TABLE tage(tag TEXT PRIMARY KEY, besetzung TEXT DEFAULT '' CHECK(besetzung IN ('','knapp','normal')), online_aus INT DEFAULT 0, gesperrt INT NOT NULL DEFAULT 0, wer TEXT);   -- gesperrt = keine neuen Termine (Tagessperre)
CREATE TABLE personen(id INTEGER PRIMARY KEY, nummer_hash TEXT UNIQUE, name_hash TEXT, daten TEXT NOT NULL, zuletzt TEXT);   -- daten verschlüsselt, hash = HMAC
CREATE TABLE serien(id INTEGER PRIMARY KEY, terminart TEXT, person INT, regel TEXT, anzahl INT, wer TEXT);
CREATE TABLE folgearten(terminart TEXT, folge TEXT, mindestens INT, hoechstens INT, einheit TEXT CHECK(einheit IN ('tage','werktage')), PRIMARY KEY(terminart, folge)) WITHOUT ROWID;
CREATE TABLE verbund(id INTEGER PRIMARY KEY, wer TEXT);                          -- zwei oder mehr zusammenhängende Termine
CREATE TABLE verbund_schritte(verbund INT NOT NULL REFERENCES verbund(id), nr INT NOT NULL, mindestens INT, hoechstens INT, einheit TEXT, PRIMARY KEY(verbund, nr)) WITHOUT ROWID;   -- Abstand zum Schritt davor, wie er bei der Vergabe galt
-- AUTOINCREMENT: Die Nummer eines gelöschten Termins kommt nie wieder; sonst träfe ein Klick auf einer alten Seite den Termin eines anderen Patienten
CREATE TABLE termine(id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT NOT NULL UNIQUE, terminart TEXT NOT NULL REFERENCES terminarten(kennung), tag TEXT NOT NULL, beginn INT NOT NULL, ende INT NOT NULL,
  stand TEXT NOT NULL CHECK(stand IN ('halten','vorgemerkt','gebucht','da','fertig','nicht_erschienen','abgesagt','verlegt')), halten_bis INT, eingeschoben INT DEFAULT 0,
  quelle TEXT CHECK(quelle IN ('homepage','telefon','team')), person INT REFERENCES personen(id), sicher INT DEFAULT 0, daten TEXT, nummer_hash TEXT, link_hash TEXT,
  ersetzt INT, geaendert INT DEFAULT 0, fassung INT DEFAULT 1, serie INT, verbund INT, verbund_nr INT, fuehrt TEXT DEFAULT 'praxisherz', fremd_kennung TEXT);
CREATE UNIQUE INDEX termine_ersetzt ON termine(ersetzt) WHERE ersetzt IS NOT NULL AND stand IN ('halten','vorgemerkt','gebucht');
CREATE TABLE termin_anliegen(termin INT NOT NULL REFERENCES termine(id), anliegen INT NOT NULL REFERENCES anliegen(id), PRIMARY KEY(termin, anliegen)) WITHOUT ROWID;
CREATE TABLE zellen(ressource INT NOT NULL, spur INT NOT NULL, zelle INT NOT NULL, art TEXT NOT NULL CHECK(art IN ('termin','puffer','homepage','wird_geholt','gesperrt')),
  termin INT REFERENCES termine(id), PRIMARY KEY(ressource, spur, zelle)) WITHOUT ROWID;
CREATE TABLE kontingent(fenster INT NOT NULL, tag TEXT NOT NULL, terminart TEXT NOT NULL, nr INT NOT NULL CHECK(nr >= 1), termin INT REFERENCES termine(id),
  PRIMARY KEY(fenster, tag, terminart, nr), FOREIGN KEY(fenster, terminart) REFERENCES fenster_arten(fenster, terminart)) WITHOUT ROWID;   -- termin leer = an die Homepage gegeben oder am Telefonmenü gehalten
CREATE TRIGGER kontingent_voll BEFORE INSERT ON kontingent WHEN NEW.nr > (SELECT hoechstens FROM fenster_arten WHERE fenster = NEW.fenster AND terminart = NEW.terminart)
  BEGIN SELECT RAISE(ABORT, 'Höchstzahl erreicht'); END;
CREATE TABLE warteliste(id INTEGER PRIMARY KEY, person INT, terminart TEXT, daten TEXT, von TEXT, bis TEXT, zeiten TEXT, stand TEXT, angebot INT REFERENCES termine(id), angebot_bis INT);   -- angebot = gehaltener Termin
CREATE UNIQUE INDEX warteliste_angebot ON warteliste(angebot) WHERE angebot IS NOT NULL;
CREATE UNIQUE INDEX warteliste_person ON warteliste(person) WHERE stand = 'angeboten';
CREATE TABLE grenzen(terminart TEXT, versicherung TEXT CHECK(versicherung IN ('gesetzlich','hzv','privat','unbekannt')), je_quartal INT DEFAULT 0, PRIMARY KEY(terminart, versicherung)) WITHOUT ROWID;
CREATE TABLE zaehler(id INTEGER PRIMARY KEY, person INT NOT NULL, tag TEXT, was TEXT CHECK(was IN ('termin','verschoben','verschoben_kurz','abgesagt_kurz','nicht_erschienen')),
  terminart TEXT, termin_kennung TEXT, entschuldigt TEXT DEFAULT '', UNIQUE(termin_kennung, was, tag));
CREATE TABLE rueckfragen(id INTEGER PRIMARY KEY, person INT NOT NULL, grund TEXT, seit INT, stand TEXT DEFAULT 'offen', weg TEXT, ergebnis TEXT, wer TEXT, zeit INT);
CREATE TABLE sperren(id INTEGER PRIMARY KEY, person INT NOT NULL, rueckfrage INT NOT NULL REFERENCES rueckfragen(id), von TEXT NOT NULL, bis TEXT NOT NULL,
  begruendung TEXT NOT NULL CHECK(length(begruendung) >= 10), wer TEXT NOT NULL CHECK(wer <> ''), aufgehoben INT, aufgehoben_wer TEXT, CHECK(bis > von AND bis <= date(von, '+12 months')));
CREATE TRIGGER sperren_nur_nach_rueckfrage BEFORE INSERT ON sperren WHEN NOT EXISTS (SELECT 1 FROM rueckfragen r WHERE r.id = NEW.rueckfrage AND r.person = NEW.person
  AND r.stand = 'fertig' AND r.ergebnis = 'sperren' AND r.wer <> '') BEGIN SELECT RAISE(ABORT, 'Erst Rückfrage abschließen'); END;
CREATE TABLE verlauf(id INTEGER PRIMARY KEY, termin INT, person INT, zeit INT, wer TEXT, was TEXT, inhalt TEXT);         -- inhalt verschlüsselt
CREATE INDEX termine_tag ON termine(tag);
CREATE INDEX termine_person ON termine(person);
CREATE INDEX personen_name ON personen(name_hash);
CREATE INDEX zellen_termin ON zellen(termin);
CREATE INDEX kontingent_termin ON kontingent(termin);
CREATE INDEX verlauf_termin ON verlauf(termin);
CREATE TABLE einstellungen(name TEXT PRIMARY KEY, wert TEXT NOT NULL) WITHOUT ROWID;
CREATE TABLE nachrichten(id INTEGER PRIMARY KEY, termin INT NOT NULL REFERENCES termine(id), art TEXT NOT NULL CHECK(art IN ('neu','verlegt','absage')), fassung INT NOT NULL,
  job TEXT NOT NULL DEFAULT '', stand TEXT NOT NULL CHECK(stand IN ('wartet','gesendet','fehler','zurueck')), meldung TEXT NOT NULL DEFAULT '', zeit INT NOT NULL, wer TEXT NOT NULL DEFAULT '');   -- nie Nummer oder Text
CREATE INDEX nachrichten_termin ON nachrichten(termin);
CREATE TABLE rueck(id INTEGER PRIMARY KEY, login TEXT NOT NULL, aktion TEXT NOT NULL, termine TEXT NOT NULL, nachrichten TEXT NOT NULL, zeit INT NOT NULL,
  gesperrt TEXT NOT NULL DEFAULT '');   -- „Rückgängig“, nur Nummern; gesperrt = Tag, den derselbe Klick gesperrt hat
