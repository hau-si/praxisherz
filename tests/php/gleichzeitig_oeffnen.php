<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Nach einem Update öffnen Seiten und Dienste dieselbe Datenbank im selben Augenblick. Umstellen darf nur einer; die anderen warten und finden sie fertig vor
// (früher „table already exists“ oder „duplicate column name“). Für die Basis und jedes Modul: neue Datei, Datei der vorigen Fassung und – ist die Fassung
// aktuell – Öffnen ohne Schreibsperre. Mehrere echte Prozesse, nur erfundene Daten.
const PROZESSE = 8;
const WURZEL = __DIR__ . '/../..';

/** Öffnet die Datenbank $was im Ordner $dir so, wie es Seiten und Dienste tun. */
function oeffnen(string $was, string $dir): void {
    switch ($was) {
        case 'basis': (new Praxisherz\Core\Database($dir))->migrate(); break;
        case 'verzeichnis': Praxisherz\Core\Verzeichnis::$ordner = $dir; (new ReflectionMethod(Praxisherz\Core\Verzeichnis::class, 'schreiben'))->invoke(null); break;
        case 'recall':
            Praxisherz\Core\Verzeichnis::$ordner = $dir;
            $db = new Praxisherz\Core\Database("$dir/basis"); $db->migrate();
            (new Praxisherz\Core\Recall($db, new Praxisherz\Core\Zeiten($db), $dir))->anlaesse();
            break;
        case 'hausbesuche':
            Praxisherz\Core\Verzeichnis::$ordner = $dir;
            $db = new Praxisherz\Core\Database("$dir/basis"); $db->migrate();
            (new Praxisherz\Core\Hausbesuche($db, new Praxisherz\Core\Zeiten($db), $dir))->zahlen();
            break;
        case 'unterwegs':
            $db = new Praxisherz\Core\Database($dir); $db->migrate();
            $m = Praxisherz\Core\Modules::fromArray([]);
            file_put_contents($schluessel = tempnam($dir, 'k'), Praxisherz\Core\Secrets::generateKey());
            (new Praxisherz\Core\Unterwegs($db, new Praxisherz\Core\Users($db, Praxisherz\Core\Secrets::fromFile($schluessel), $m), new Praxisherz\Core\AuditLog($dir)))->gekoppelt();
            break;
        case 'kontaktliste':
            Praxisherz\Core\Verzeichnis::$ordner = $dir;
            $db = new Praxisherz\Core\Database("$dir/basis"); $db->migrate();
            (new Praxisherz\Core\Kontaktliste($db, $dir))->offen(1);
            break;
        case 'kasse': (new PraxisherzKasse\Database($dir))->migrate(); break;
        case 'telefon':
            PraxisherzTelefon\Anlage::$data = $dir;
            (new ReflectionMethod(PraxisherzTelefon\Kurzverlauf::class, 'db'))->invoke(null, true)->query('SELECT COUNT(*) FROM kurz')->fetchColumn();
            break;
        default:
            $k = 'Praxisherz' . ucfirst($was) . '\\Speicher';
            $k::$data = $dir;
            $k::pdo()->query('SELECT COUNT(*) FROM sqlite_master')->fetchColumn();
    }
}

if (($argv[1] ?? '') === 'oeffnen') {
    [, , $was, $dir, $start] = $argv;
    if (in_array($was, ['basis', 'verzeichnis', 'recall', 'hausbesuche', 'kontaktliste', 'unterwegs'], true)) require WURZEL . '/core/php/bootstrap.php';
    else { require WURZEL . '/core/php/modul/Praxisherz.php'; require WURZEL . "/modules/$was/src/bootstrap.php"; }
    foreach (['Speicher', 'Database', 'Kurzverlauf', 'Anlage', 'Seite'] as $k) class_exists('Praxisherz' . ucfirst($was) . '\\' . $k);      // vorher laden: dann zählt nur das Öffnen
    while (microtime(true) < (float)$start) usleep(200);
    $t = microtime(true);
    oeffnen($was, $dir);
    echo 'ok ', round(microtime(true) - $t, 2);
    exit(0);
}

require __DIR__ . '/lib.php';

/** $zahl Prozesse öffnen gleichzeitig; liefert ihre Ausgaben. $weg: So viele davon werden mittendrin hart beendet (wie bei Stromausfall oder Neustart) und fehlen im Ergebnis. */
function alle(string $was, string $dir, int $zahl, int $weg = 0): array {
    $start = sprintf('%.3f', microtime(true) + 0.35);
    $p = [];
    for ($i = 0; $i < $zahl; $i++) {
        $p[$i] = [proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, 'oeffnen', $was, $dir, $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r), $r];
    }
    $aus = [];
    if ($weg > 0) {
        time_sleep_until((float)$start);
        foreach (array_splice($p, 0, $weg) as [$proz, $r]) { usleep(random_int(0, 6000)); proc_terminate($proz, 9); proc_close($proz); }
    }
    foreach ($p as [$proz, $r]) { $aus[] = trim(stream_get_contents($r[1]) . strtok(stream_get_contents($r[2]) . "\n", "\n")); proc_close($proz); }
    return $aus;
}
function schema(PDO $db): array { return $db->query("SELECT name, sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR); }
/** Tabelle => sortierte Spalten (nach ALTER TABLE steht eine Spalte woanders). */
function spalten(PDO $db): array {
    $o = [];
    foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $t) { $o[$t] = $db->query("SELECT name FROM pragma_table_info('$t') ORDER BY name")->fetchAll(PDO::FETCH_COLUMN); }
    return $o;
}
$pdo = static fn(string $f): PDO => new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fassung = static fn(PDO $db): int => (int)$db->query('PRAGMA user_version')->fetchColumn();

// Datei je Datenbank und wie aus der heutigen eine der vorigen Fassung wird: [Datei, Fassung davor, Rückbau]; null = es gibt nur eine Fassung
$arten = [
    'basis' => ['core.sqlite', 10, 'DROP TABLE notruf_kommt; DROP TABLE notruf_geraete; DROP TABLE notrufe'],
    'verzeichnis' => ['patienten.sqlite', 8, 'ALTER TABLE patienten DROP COLUMN geschlecht; DROP INDEX patienten_vertretung; ALTER TABLE patienten DROP COLUMN vertretung; ALTER TABLE patienten DROP COLUMN vertretung_hzv; ALTER TABLE patienten DROP COLUMN vertretung_hzv_ab; ALTER TABLE patienten DROP COLUMN antwortweg; ALTER TABLE patienten DROP COLUMN fach; ALTER TABLE patienten DROP COLUMN aerzte; DROP TABLE auskunft; DROP TABLE t2med_offen'],
    'recall' => ['recall.sqlite', 2, 'ALTER TABLE posten DROP COLUMN bogen_url; ALTER TABLE posten DROP COLUMN quartal; ALTER TABLE posten DROP COLUMN auswahl; ALTER TABLE anlaesse DROP COLUMN fuer; ALTER TABLE posten DROP COLUMN abstand; ALTER TABLE posten DROP COLUMN abstand_von; ALTER TABLE posten DROP COLUMN letzte; ALTER TABLE posten DROP COLUMN untersucht; DROP INDEX posten_meldung; ALTER TABLE posten DROP COLUMN termin_m; ALTER TABLE posten DROP COLUMN termin_tag; ALTER TABLE posten DROP COLUMN termin_ab; ALTER TABLE sono_offen DROP COLUMN woher; DROP INDEX posten_marke; DROP INDEX posten_nach; DROP INDEX posten_termin; DROP TABLE fruehere; DROP TABLE unzustellbar; DROP TABLE vorschlag_weg; '
        . 'ALTER TABLE anlaesse DROP COLUMN auto; ALTER TABLE anlaesse DROP COLUMN nachfassen; ALTER TABLE anlaesse DROP COLUMN ab_alter; ALTER TABLE anlaesse DROP COLUMN geschlecht; ALTER TABLE anlaesse DROP COLUMN terminart; '
        . 'ALTER TABLE posten DROP COLUMN versuch; ALTER TABLE posten DROP COLUMN frei; ALTER TABLE posten DROP COLUMN hand; ALTER TABLE posten DROP COLUMN termin_zeit; ALTER TABLE posten DROP COLUMN nach; '
        . 'ALTER TABLE posten DROP COLUMN marke; ALTER TABLE posten DROP COLUMN an; ALTER TABLE posten DROP COLUMN termin_k; ALTER TABLE posten DROP COLUMN termin_url; ALTER TABLE posten DROP COLUMN vorher'],
    'hausbesuche' => ['hausbesuche.sqlite', 1, 'DROP TABLE dokus; DROP TABLE berichte; DROP TABLE orte; DROP TABLE angaben; DROP TABLE heime; DROP TABLE stockwerke; DROP TABLE ziffern; DROP TABLE merker; ALTER TABLE besuche DROP COLUMN bestellt; ALTER TABLE besuche DROP COLUMN besucht; ALTER TABLE besuche DROP COLUMN von'],
    'unterwegs' => ['unterwegs.sqlite', 0, 'DROP TABLE geraete; DROP TABLE kopplung; DROP TABLE touren'],
    'kontaktliste' => ['kontaktliste.sqlite', 0, 'DROP TABLE punkte'],
    'dokumente' => ['dokumente.db', 24, 'DROP INDEX dokumente_frist; DROP INDEX dokumente_dringend; DROP INDEX dokumente_pid; DROP INDEX dokumente_zahlen; CREATE INDEX dokumente_zahlen ON dokumente (mail_ordner, status, wieder, dringend); DROP TABLE uebergaben; DROP TABLE merkblatt_versand; DROP TABLE merkblatt_favoriten; DROP TABLE merkblaetter; DROP TABLE mitteilungen; '
        . 'ALTER TABLE dokumente DROP COLUMN frist; ALTER TABLE dokumente DROP COLUMN frist_ki; ALTER TABLE dokumente DROP COLUMN frist_von; ALTER TABLE dokumente DROP COLUMN beantwortet_von; ALTER TABLE dokumente DROP COLUMN frist_zeit; ALTER TABLE dokumente DROP COLUMN beantwortet; ALTER TABLE dokumente DROP COLUMN dok_bestaetigt; '
        . 'DROP TABLE mail_antworten; DROP TABLE kim_anhaenge; DROP TABLE kim_antworten; DROP TABLE kim_nachrichten; DROP TABLE kim_dokumente; DROP TABLE kim_frei; DROP TABLE beilagen; DROP INDEX dokumente_nachricht; DROP INDEX dokumente_kim; ALTER TABLE dokumente DROP COLUMN nachricht; ALTER TABLE dokumente DROP COLUMN kim'],
    'doku' => ['doku.db', 1, 'DROP TABLE aufgaben; ALTER TABLE aufnahmen DROP COLUMN ziel; ALTER TABLE sitzungen DROP COLUMN diktate; ALTER TABLE sitzungen DROP COLUMN vorschlaege; ALTER TABLE sitzungen DROP COLUMN a_stand; '
        . 'ALTER TABLE sitzungen DROP COLUMN a_quelle; ALTER TABLE sitzungen DROP COLUMN a_fehler; ALTER TABLE sitzungen DROP COLUMN a_versuche; ALTER TABLE sitzungen DROP COLUMN a_zeit'],
    'auswertung' => ['auswertung.db', 1, 'DROP TABLE dmp_vermerk; DROP TABLE dmp_vorher; DROP TABLE pruefstatistik; DROP TABLE sicherung; ALTER TABLE zeilen DROP COLUMN offen; ALTER TABLE einlesungen DROP COLUMN offen; ALTER TABLE einlesungen DROP COLUMN zuordnung; ALTER TABLE einlesungen DROP COLUMN inhalt; ALTER TABLE einlesungen DROP COLUMN quelle'],
    'kalender' => ['kalender.db', 9, 'DROP TABLE akte; DROP TABLE laborwuensche; ALTER TABLE terminarten DROP COLUMN labor; DROP TABLE klaeren_lassen; DROP INDEX ressourcen_bereich; ALTER TABLE ressourcen DROP COLUMN bereich; ALTER TABLE zeitplaene DROP COLUMN tage; ALTER TABLE nachrichten DROP COLUMN klaerung; ALTER TABLE telefonliste DROP COLUMN sagen; '
        . 'DROP TABLE einladungen; ALTER TABLE verbund DROP COLUMN haupt; ALTER TABLE terminlinks DROP COLUMN ende; DROP TABLE menue; DROP TABLE menue_auftraege; ALTER TABLE termine DROP COLUMN menue; '
        . 'ALTER TABLE anliegen DROP COLUMN bogen_titel; DROP TABLE terminboegen; DROP TABLE anrufe; DROP TABLE anruf_ja; DROP TABLE wochen; ALTER TABLE termine DROP COLUMN angemeldet; ALTER TABLE warteliste DROP COLUMN zeit; ALTER TABLE warteliste DROP COLUMN wer; ALTER TABLE warteliste DROP COLUMN abgelehnt; ALTER TABLE warteliste DROP COLUMN beendet;'
        . ' DROP TABLE bogen_faellig; ALTER TABLE termine DROP COLUMN bogen_wieder; ALTER TABLE terminarten DROP COLUMN telefon_name; ALTER TABLE terminarten DROP COLUMN telefon_tage; ALTER TABLE terminarten DROP COLUMN telefon_min; ALTER TABLE terminarten DROP COLUMN neu; ALTER TABLE terminarten DROP COLUMN bogen_titel; ALTER TABLE terminarten DROP COLUMN bogen_auto; ALTER TABLE terminarten DROP COLUMN besuch; ALTER TABLE terminarten DROP COLUMN zweit_ab; ALTER TABLE terminarten DROP COLUMN zweit_wen'],
    'fragebogen' => ['fragebogen.db', 19, 'ALTER TABLE einladungen DROP COLUMN pvs_offen'],
    'homepage' => ['homepage.db', 4, ''],
    'kasse' => ['payments.sqlite', 38, 'DROP TABLE laborpakete; DROP TABLE laborauftraege; DROP INDEX payment_labor; ALTER TABLE payments DROP COLUMN labor; ALTER TABLE vertraege DROP COLUMN bis; ALTER TABLE payments DROP COLUMN druck_platz'],
    'personal' => ['personal.db', 22, 'ALTER TABLE lehr_personen DROP COLUMN adresse; DROP TABLE verdacht; DROP TABLE textvorlagen; DROP TABLE verbandbuch; DROP TABLE verbandbuch_zusatz; DROP TABLE qualifikationen; DROP TABLE ausbildung_stufen; DROP TABLE ausbildung_kompetenzen; DROP TABLE ausbildung_bereiche; DROP TABLE antraege; ALTER TABLE mitarbeiter DROP COLUMN ausbildung_ab'],
    'qm' => ['qm.db', 5, 'DROP TABLE team_danke; DROP TABLE team_fragen; DROP TABLE team_antworten; DROP TABLE team_held; DROP TABLE team_ziele; DROP TABLE team_steck; DROP TABLE team_vorrat; DROP TABLE dateien; DROP TABLE brett; DROP TABLE brett_gelesen; DROP TABLE diskussionen; DROP TABLE diskussion_beitraege; DROP TABLE umfragen; DROP TABLE umfrage_wahl; DROP TABLE umfrage_stimmen; DROP TABLE wissen; DROP TABLE markierungen; DROP TABLE gefaehrdungen; DROP TABLE gefaehrdung_punkte; DROP TABLE lektionen; DROP TABLE lektion_fragen; DROP TABLE lektion_nachweise; DROP TABLE pfade; DROP TABLE pfad_schritte; DROP TABLE pfad_personen; DROP TABLE wundauflagen; DROP TABLE t2vorlagen; ALTER TABLE dokumente DROP COLUMN bereiche; ALTER TABLE dokumente DROP COLUMN notfall'],
    'signatur' => ['signatur.db', 28, ''],
    'sono' => ['sono.db', 10, 'DROP INDEX studien_recall; DROP TABLE recall_weg; ALTER TABLE studien DROP COLUMN recall_offen; ALTER TABLE studien DROP COLUMN recall'],
    'tasks' => ['tasks.db', 15, "DROP TABLE praxis_zu; CREATE TABLE alt (aufgabe INTEGER NOT NULL REFERENCES aufgaben(id) ON DELETE CASCADE, periode TEXT NOT NULL, login TEXT NOT NULL, name TEXT NOT NULL, kuerzel TEXT NOT NULL, zeit INTEGER NOT NULL, wert REAL, "
        . "abweichung INTEGER NOT NULL DEFAULT 0, notiz TEXT NOT NULL DEFAULT '', PRIMARY KEY (aufgabe, periode)); INSERT INTO alt SELECT * FROM erledigt; DROP TABLE erledigt; ALTER TABLE alt RENAME TO erledigt; CREATE INDEX erledigt_zeit ON erledigt (zeit)"],
    'telefon' => ['kurzverlauf.sqlite', 0, 'DROP TABLE meta'],
];
// Neue Datenbank ⇒ oben eintragen
$speicher = array_map(static fn(string $f): string => basename(dirname($f, 2)), glob(WURZEL . '/modules/*/src/{Speicher,Database}.php', GLOB_BRACE) ?: []);
check(array_diff($speicher, array_keys($arten)) === [], 'Module ohne diesen Test: ' . implode(', ', array_diff($speicher, array_keys($arten))));

// Schließt gerade ein anderer, verschwinden -wal und -shm zwischen zwei Blicken: Das ist kein Rechtefehler. Eine wirklich gesperrte Datei wird weiter gemeldet.
require_once WURZEL . '/core/php/bootstrap.php';
$pruefen = new ReflectionMethod(Praxisherz\Core\Database::class, 'beschreibbar');
$fluechtig = tmpdir() . '/core.sqlite-wal';
$p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-r', '$b = microtime(true) + 1.5; while (microtime(true) < $b) { file_put_contents($argv[1], "x"); unlink($argv[1]); }', $fluechtig], [], $r);
for ($bis = microtime(true) + 1.2, $n = $falsch = 0; microtime(true) < $bis; $n++) if (!$pruefen->invoke(null, $fluechtig)) $falsch++;
proc_close($p);
check($n > 100 && $falsch === 0, "Datei verschwindet gerade: $falsch von $n falsch als gesperrt gemeldet");
touch($fluechtig); chmod($fluechtig, 0400);
check($pruefen->invoke(null, $fluechtig) === (posix_getuid() === 0), 'wirklich gesperrte Datei wird gemeldet');      // root darf immer

// hausbesuche.sqlite aus jeder früheren Fassung: Dabei bleibt, was schon drinsteht; die Umstellung legt nur an, was noch fehlt
$dir = tmpdir();
alle('hausbesuche', $dir, 1);
$db = $pdo("$dir/hausbesuche.sqlite");
[$jetzt, $soll] = [$fassung($db), spalten($db)];
check($jetzt === 8, "hausbesuche: Fassung $jetzt – neue Fassung hier eintragen");
$db = null;
$ab = [7 => 'DROP TABLE drucke', 6 => 'ALTER TABLE angaben DROP COLUMN hzv_stand; ALTER TABLE angaben DROP COLUMN hzv_quartal; ALTER TABLE angaben DROP COLUMN hzv_name; ALTER TABLE angaben DROP COLUMN hzv_quelle; ALTER TABLE angaben DROP COLUMN chronisch', 5 => 'DROP TABLE dokus', 4 => 'DROP TABLE berichte', 3 => 'DROP TABLE ziffern; DROP TABLE merker', 2 => 'DROP TABLE angaben; DROP TABLE heime; DROP TABLE stockwerke; ALTER TABLE besuche DROP COLUMN bestellt; ALTER TABLE besuche DROP COLUMN besucht; ALTER TABLE besuche DROP COLUMN von', 1 => 'DROP TABLE orte'];
foreach ([7, 6, 5, 4, 3, 2, 1] as $von) {
    $dir = tmpdir(); alle('hausbesuche', $dir, 1);
    $db = $pdo("$dir/hausbesuche.sqlite");
    $db->exec("INSERT INTO besuche (rid, grund, erstellt, geaendert) VALUES (7, 'Kontrolle', 1, 1)");
    if ($von >= 2) $db->exec("INSERT INTO orte (schluessel, stand, hand) VALUES ('x', 'offen', 'Z2')");
    if ($von >= 3) $db->exec("INSERT INTO angaben (rid, stock) VALUES (7, '2. OG')");
    if ($von >= 4) $db->exec("INSERT INTO ziffern (besuch) VALUES (1)");
    foreach ($ab as $f => $sql) if ($f >= $von) foreach (explode('; ', $sql) as $s) $db->exec($s);
    $db->exec("PRAGMA user_version = $von");
    $db = null;
    $aus = alle('hausbesuche', $dir, PROZESSE);
    $db = $pdo("$dir/hausbesuche.sqlite");
    $zahl = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();
    check(array_filter($aus, static fn(string $a): bool => !str_starts_with($a, 'ok ')) === [] && $fassung($db) === $jetzt && spalten($db) === $soll, "hausbesuche aus Fassung $von: " . implode(' | ', array_unique($aus)));
    check($zahl("SELECT COUNT(*) FROM besuche WHERE grund = 'Kontrolle'") === 1 && $zahl('SELECT COUNT(*) FROM orte') === (int)($von >= 2) && $zahl('SELECT COUNT(*) FROM angaben') === (int)($von >= 3) && $zahl('SELECT COUNT(*) FROM ziffern') === (int)($von >= 4), "hausbesuche aus Fassung $von: Inhalt bleibt");
}
echo "-- hausbesuche aus jeder Fassung\n";

foreach ($arten as $was => [$name, $davor, $rueckbau]) {
    $dir = tmpdir();
    $ok = static fn(array $aus): bool => array_filter($aus, static fn(string $a): bool => !str_starts_with($a, 'ok ')) === [];
    // Neue Datei
    $aus = alle($was, $dir, PROZESSE);
    check($ok($aus), "$was, neue Datei: " . implode(' | ', array_unique($aus)));
    $db = $pdo("$dir/$name");
    [$jetzt, $soll] = [$fassung($db), schema($db)];
    check($jetzt > $davor && count($soll) > 1, "$was: Fassung $jetzt");
    // Datei der vorigen Fassung
    foreach (array_filter(explode('; ', $rueckbau)) as $sql) $db->exec($sql);
    $db->exec("PRAGMA user_version = $davor");
    $db = null;
    $aus = alle($was, $dir, PROZESSE);
    check($ok($aus), "$was, vorige Fassung: " . implode(' | ', array_unique($aus)));
    $db = $pdo("$dir/$name");
    check($fassung($db) === $jetzt && array_keys(schema($db)) === array_keys($soll), "$was: vollständig umgestellt");
    // Abbruch mittendrin: Nichts Halbes bleibt stehen, die übrigen stellen fertig um
    $sollSpalten = spalten($db);
    for ($runde = 0; $runde < 4; $runde++) {
        foreach (array_filter(explode('; ', $rueckbau)) as $sql) $db->exec($sql);
        $db->exec("PRAGMA user_version = $davor");
        $db = null;
        $aus = alle($was, $dir, PROZESSE, PROZESSE / 2);
        $db = $pdo("$dir/$name");
        check($ok($aus) && $fassung($db) === $jetzt && spalten($db) === $sollSpalten && $db->query('PRAGMA integrity_check')->fetchColumn() === 'ok', "$was, Abbruch: " . implode(' | ', array_unique($aus)));
    }
    // Neue Datei, alle brechen ab: Der Nächste findet nichts Halbes vor
    $neu = tmpdir();
    alle($was, $neu, 3, 3);
    $aus = alle($was, $neu, 1);
    check($ok($aus) && spalten($pdo("$neu/$name")) === $sollSpalten, "$was, neue Datei nach Abbruch: " . implode(' | ', $aus));
    // Beschädigte Datei: gleich ein Fehler, keine Seite wartet darauf
    if (!in_array($was, ['verzeichnis', 'recall', 'hausbesuche', 'kontaktliste', 'unterwegs', 'telefon'], true)) {
        $kaputt = tmpdir();
        file_put_contents("$kaputt/$name", str_repeat('keine Datenbank ', 300));
        $t = microtime(true);
        check(!$ok(alle($was, $kaputt, 1)) && microtime(true) - $t < 5, "$was: beschädigte Datei wartet nicht");
    }
    // Fassung aktuell: Während jemand schreibt, öffnet jeder andere ohne zu warten
    $db->exec('BEGIN IMMEDIATE');
    $aus = alle($was, $dir, 1);
    $db->exec('ROLLBACK');
    check($ok($aus) && (float)substr($aus[0], 3) < 2, "$was: aktuelle Datei ohne Schreibsperre öffnen: " . $aus[0]);
    echo "-- $was\n";
}
echo "Gleichzeitiges Öffnen in Ordnung.\n";
