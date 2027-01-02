<?php
declare(strict_types=1);
// Modul Dokumente: Aktualisierung der Datenbank auf die neueste Fassung von den Ständen 16 bis 18 und von 21 (ausgeliefert mit Basis beta.478); das frühere Fax-Telefonbuch wartet danach auf das Verzeichnis. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDokumente\{Dokumente, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/dokumente-mig-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
$spalten = static fn(PDO $p): array => array_column($p->query('PRAGMA table_info(dokumente)')->fetchAll(PDO::FETCH_ASSOC), 'name');

Speicher::$data = "$dir/neu";
$soll = $spalten(Speicher::pdo());
check(count($soll) === count(array_unique($soll)) && !array_diff(['akte_unklar', 'zus_ki', 'zus_von', 'p_bestaetigt', 'abs_ki'], $soll) && Speicher::VERSION >= 22, 'neue Datenbank mit allen Spalten');
// Was Fassung 24 dazubrachte: „Rückgängig“, Auftraggeber, Frist und Löschmarke an der Aufgabe
// Was Fassung 25 dazubrachte: Frist einer Anfrage, mitgeteilte Befunde, Merkblätter
// Was Fassung 26 dazubrachte: per GDT unterwegs
// Was Fassung 27 dazubrachte: Annahme durch T2med bestätigt
// Was Fassung 28 dazubrachte: Verzeichnisse für Zähler und Hinweise
// Was Fassung 30 dazubrachte: mehrere Anhänge einer Nachricht, Beilagen, KIM-Filter, KIM-Nachricht hinter dem Dokument und Antworten
// Was Fassung 31 dazubrachte: mehrere PDF-Anhänge per KIM, Antworten per E-Mail
$nach30 = 'DROP TABLE kim_anhaenge; DROP TABLE mail_antworten; ALTER TABLE kim_antworten DROP COLUMN mit_dok; ALTER TABLE kim_antworten DROP COLUMN danach; ';
$nach29 = str_replace(['ALTER TABLE kim_antworten DROP COLUMN mit_dok; ', 'ALTER TABLE kim_antworten DROP COLUMN danach; '], '', $nach30) . 'DROP TABLE beilagen; DROP TABLE kim_frei; DROP INDEX dokumente_nachricht; ALTER TABLE dokumente DROP COLUMN nachricht; '
    . 'DROP TABLE IF EXISTS kim_dokumente; DROP TABLE kim_antworten; DROP TABLE kim_nachrichten; DROP INDEX dokumente_kim; ALTER TABLE dokumente DROP COLUMN kim; ';
$nach27 = $nach29 . 'DROP INDEX dokumente_frist; DROP INDEX dokumente_dringend; DROP INDEX dokumente_pid; DROP INDEX dokumente_zahlen; CREATE INDEX dokumente_zahlen ON dokumente (mail_ordner, status, wieder, dringend);';
$nach25 = $nach27 . ' DROP TABLE uebergaben; ALTER TABLE dokumente DROP COLUMN dok_bestaetigt;';
$nach24 = $nach25 . ' ' . implode(' ', array_map(static fn(string $s): string => "ALTER TABLE dokumente DROP COLUMN $s;", ['frist', 'frist_ki', 'frist_von', 'frist_zeit', 'beantwortet', 'beantwortet_von'])) . ' DROP TABLE mitteilungen; DROP TABLE merkblatt_favoriten; DROP TABLE merkblatt_versand; DROP TABLE merkblaetter;';
$nach23 = $nach24 . ' DROP TABLE rueck; ALTER TABLE aufgaben DROP COLUMN von_login; ALTER TABLE aufgaben DROP COLUMN bis; ALTER TABLE aufgaben DROP COLUMN weg;';
foreach ([16 => ['zus_ki', 'zus_von', 'akte_unklar', 'p_bestaetigt', 'abs_ki'], 17 => ['zus_ki', 'zus_von', 'p_bestaetigt', 'abs_ki'], 18 => ['p_bestaetigt', 'abs_ki']] as $alt => $fehlen) {
    mkdir("$dir/v$alt", 0700);
    Speicher::pdo()->exec('VACUUM INTO ' . Speicher::pdo()->quote("$dir/v$alt/dokumente.db"));
    $p = new PDO("sqlite:$dir/v$alt/dokumente.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ($fehlen as $s) $p->exec("ALTER TABLE dokumente DROP COLUMN $s");
    $p->exec('DROP TABLE uebernahmen; DROP TABLE fax_melden; DROP TABLE erinnerungen');
    $p->exec($nach23);
    $p->exec("CREATE TABLE fax_kontakte (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, nummer TEXT NOT NULL UNIQUE, notiz TEXT NOT NULL DEFAULT '', favorit INTEGER NOT NULL DEFAULT 0, symbol TEXT NOT NULL DEFAULT '', telefon TEXT NOT NULL DEFAULT '', gemeldet INTEGER NOT NULL DEFAULT 0)");
    $p->exec("INSERT INTO fax_kontakte (name, nummer, notiz, favorit, symbol, telefon, gemeldet) VALUES ('Labor Beispiel', '49309876543', 'Befunde', 1, 'labor', '49309876500', 1), ('Heim Beispiel', '49305550100', '', 0, '', '', 0)");
    $p->exec("INSERT INTO dokumente (quelle, datei, eingang, status, zusammenfassung, ki_stand) VALUES ('scan', 'a.pdf', 1, 'offen', 'Echo normal.', 'ok')");
    if ($alt === 17) $p->exec("UPDATE dokumente SET akte_unklar = 'dok_ok|100|1'");
    $p->exec("PRAGMA user_version = $alt");
    unset($p);
    Speicher::$data = "$dir/v$alt";
    $p = Speicher::pdo();
    $d = Dokumente::eins(1);
    check((int)$p->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION && !array_diff($soll, $spalten($p)), "Fassung $alt: aktualisiert");
    check($d['zusammenfassung'] === 'Echo normal.' && $d['zus_ki'] === '' && $d['zus_von'] === '' && $d['akte_unklar'] === ($alt === 17 ? 'dok_ok|100|1' : ''), "Fassung $alt: Inhalt bleibt");
    check($p->query('SELECT nummer, name, notiz, symbol, telefon, gemeldet FROM fax_melden ORDER BY nummer')->fetchAll(PDO::FETCH_NUM) === [['49305550100', 'Heim Beispiel', '', '', '', 0], ['49309876543', 'Labor Beispiel', 'Befunde', 'labor', '49309876500', -1]]
        && $p->query('SELECT nummer FROM fax_favoriten')->fetchAll(PDO::FETCH_COLUMN) === ['49309876543'] && !$p->query("SELECT 1 FROM sqlite_master WHERE name = 'fax_kontakte'")->fetchColumn(), "Fassung $alt: Fax-Telefonbuch: noch nicht Übergebenes wartet aufs Verzeichnis, früher Übergebenes geht nicht noch einmal hin, Favoriten bleiben");
    Dokumente::zusammenfassungSpeichern(1, 'Selbst geschrieben.', 'Anna Muster');
    $d = Dokumente::eins(1);
    check([$d['zusammenfassung'], $d['zus_ki'], $d['zus_von']] === ['Selbst geschrieben.', 'Echo normal.', 'Anna Muster'], "Fassung $alt: neue Spalten werden benutzt");
    check($p->query('SELECT COUNT(*) FROM erinnerungen')->fetchColumn() === 0 && $p->query("SELECT 1 FROM sqlite_master WHERE name = 'erinnerungen_dokument'")->fetchColumn(), "Fassung $alt: Tabelle für vorgemerkte Kontrollen, leer");
    Speicher::$data = "$dir/neu";
}
// Fassung 21 → neueste: Die Teilschritte (vorgemerkte Kontrollen, gelesener Absender) ergeben zusammen dasselbe Schema wie eine neue Datenbank, der Bestand bleibt
$schema = static fn(PDO $p): array => $p->query("SELECT type, name, tbl_name FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_NUM);
$sollSchema = $schema(Speicher::pdo());
mkdir("$dir/v21", 0700);
Speicher::pdo()->exec('VACUUM INTO ' . Speicher::pdo()->quote("$dir/v21/dokumente.db"));
$p = new PDO("sqlite:$dir/v21/dokumente.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p->exec("ALTER TABLE dokumente DROP COLUMN abs_ki; DROP TABLE erinnerungen; $nach23 PRAGMA user_version = 21");
$p->exec("INSERT INTO dokumente (quelle, datei, eingang, status, absender) VALUES ('scan', 'a.pdf', 1, 'offen', 'Klinikum Beispielstadt')");
unset($p);
Speicher::$data = "$dir/v21";
$p = Speicher::pdo();
check((int)$p->query('PRAGMA user_version')->fetchColumn() === Speicher::VERSION && $schema($p) === $sollSchema && $spalten($p) === $soll, 'Fassung 21: gleiches Schema wie eine neue Datenbank');
check([Dokumente::eins(1)['absender'], Dokumente::eins(1)['abs_ki']] === ['Klinikum Beispielstadt', ''] && (int)$p->query('SELECT COUNT(*) FROM erinnerungen')->fetchColumn() === 0, 'Fassung 21: Bestand bleibt, neue Felder leer');
// Fassung 23 → 24: Aufgaben von früher bleiben, ohne Anmeldenamen des Auftraggebers
Speicher::$data = "$dir/neu";
mkdir("$dir/v23", 0700);
Speicher::pdo()->exec('VACUUM INTO ' . Speicher::pdo()->quote("$dir/v23/dokumente.db"));
$p = new PDO("sqlite:$dir/v23/dokumente.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p->exec("$nach23 PRAGMA user_version = 23");
$p->exec("INSERT INTO dokumente (id, quelle, datei, eingang, status) VALUES (77, 'scan', 'a.pdf', 1, 'offen')");
$p->exec("INSERT INTO aufgaben (dokument, text, erstellt, von) VALUES (77, 'Termin vereinbaren', 5, 'Dr. med. Erika Beispiel')");
unset($p);
Speicher::$data = "$dir/v23";
$p = Speicher::pdo();
check($schema($p) === $sollSchema && Dokumente::aufgaben(77)[0]['text'] === 'Termin vereinbaren' && [Dokumente::aufgaben(77)[0]['von_login'], Dokumente::aufgaben(77)[0]['bis'], Dokumente::aufgaben(77)[0]['weg']] === ['', '', 0], 'Fassung 23: Aufgabe bleibt');
check(array_column(Dokumente::aufgabenVergeben('Dr. med. Erika Beispiel', 'erika')['offen'], 'text') === ['Termin vereinbaren'] && Dokumente::aufgabenVergeben('Anna Muster', 'anna')['offen'] === [], 'frühere Aufgabe gehört dem Namen nach zur Ärztin');
// Fassung 27 → 28: nur Verzeichnisse, gleicher Aufbau wie neu, der Bestand bleibt
Speicher::$data = "$dir/neu";
mkdir("$dir/v27", 0700);
Speicher::pdo()->exec('VACUUM INTO ' . Speicher::pdo()->quote("$dir/v27/dokumente.db"));
$p = new PDO("sqlite:$dir/v27/dokumente.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$p->exec("$nach27 PRAGMA user_version = 27; INSERT INTO dokumente (quelle, datei, eingang, status, p_pid) VALUES ('scan', 'a.pdf', 1, 'offen', 'abc')");
$p->exec("INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES ('p', 'a', 'ok', 1, 5), ('p', 'b', 'teil', 1, 5)");
unset($p);
$sql = static fn(PDO $p): array => $p->query("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
$soll = $sql(Speicher::pdo());
Speicher::$data = "$dir/v27";
check($sql(Speicher::pdo()) === $soll && str_contains($soll['dokumente_zahlen'], 'fehler') && Dokumente::eins(1)['p_pid'] === 'abc', 'Fassung 27: Verzeichnisse erneuert, Bestand bleibt');
check(Speicher::pdo()->query('SELECT kennung, stand FROM post_gesehen ORDER BY kennung')->fetchAll(PDO::FETCH_KEY_PAIR) === ['a' => 'gesehen', 'b' => 'teil'], 'vor Fassung 29 Abgerufenes wird im Postfach nie nachträglich gelöscht');
echo "dokumente: Datenbank-Aktualisierung ok\n";
