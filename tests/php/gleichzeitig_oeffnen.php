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
    if (in_array($was, ['basis', 'verzeichnis', 'recall', 'hausbesuche', 'kontaktliste'], true)) require WURZEL . '/core/php/bootstrap.php';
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
    'verzeichnis' => ['patienten.sqlite', 8, 'ALTER TABLE patienten DROP COLUMN geschlecht; DROP TABLE auskunft; DROP TABLE t2med_offen'],
    'recall' => ['recall.sqlite', 2, 'ALTER TABLE sono_offen DROP COLUMN woher'],
    'hausbesuche' => ['hausbesuche.sqlite', 0, 'DROP TABLE besuche; DROP TABLE quellen; DROP TABLE reihenfolge'],
    'kontaktliste' => ['kontaktliste.sqlite', 0, 'DROP TABLE punkte'],
    'dokumente' => ['dokumente.db', 24, 'DROP TABLE merkblatt_versand; DROP TABLE merkblatt_favoriten; DROP TABLE merkblaetter; DROP TABLE mitteilungen; '
        . 'ALTER TABLE dokumente DROP COLUMN frist; ALTER TABLE dokumente DROP COLUMN frist_ki; ALTER TABLE dokumente DROP COLUMN frist_von; ALTER TABLE dokumente DROP COLUMN beantwortet_von; ALTER TABLE dokumente DROP COLUMN frist_zeit; ALTER TABLE dokumente DROP COLUMN beantwortet'],
    'kalender' => ['kalender.db', 7, 'DROP INDEX termine_verbund; DROP TABLE terminlinks; ALTER TABLE terminarten DROP COLUMN anruf; ALTER TABLE terminarten DROP COLUMN online_weg; ALTER TABLE terminarten DROP COLUMN online_name; ALTER TABLE terminarten DROP COLUMN frage; ALTER TABLE terminarten DROP COLUMN frage_richtig; ALTER TABLE terminarten DROP COLUMN frage_hinweis; ALTER TABLE termine DROP COLUMN versuche; ALTER TABLE termine DROP COLUMN versuch_zeit; ALTER TABLE verbund DROP COLUMN art; ALTER TABLE verbund DROP COLUMN sms; ALTER TABLE verbund DROP COLUMN absage; ALTER TABLE rueck DROP COLUMN link; ALTER TABLE nachrichten DROP COLUMN weg; ALTER TABLE nachrichten DROP COLUMN takt; ALTER TABLE nachrichten DROP COLUMN link'],
    'fragebogen' => ['fragebogen.db', 19, 'ALTER TABLE einladungen DROP COLUMN pvs_offen'],
    'homepage' => ['homepage.db', 4, ''],
    'kasse' => ['payments.sqlite', 38, 'ALTER TABLE vertraege DROP COLUMN bis'],
    'personal' => ['personal.db', 22, 'ALTER TABLE lehr_personen DROP COLUMN adresse; DROP TABLE verdacht; DROP TABLE textvorlagen; DROP TABLE verbandbuch; DROP TABLE verbandbuch_zusatz'],
    'qm' => ['qm.db', 4, 'DROP TABLE besprechungen; DROP TABLE besprechung_serien; DROP TABLE besprechung_themen; DROP TABLE besprechung_aufgaben; DROP TABLE besprechung_anwesend; DROP TABLE besprechung_lesen; DROP TABLE besprechung_nachtrag'],
    'signatur' => ['signatur.db', 28, "DELETE FROM vorlagen WHERE art = 'auskunft'"],
    'sono' => ['sono.db', 10, 'DROP INDEX studien_recall; DROP TABLE recall_weg; ALTER TABLE studien DROP COLUMN recall_offen; ALTER TABLE studien DROP COLUMN recall'],
    'tasks' => ['tasks.db', 15, 'DROP TABLE praxis_zu'],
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
    if ($was === 'signatur') check((int)$db->query("SELECT COUNT(*) FROM vorlagen WHERE art = 'auskunft'")->fetchColumn() === 1, 'signatur: Muster nur einmal ergänzt');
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
    if (!in_array($was, ['verzeichnis', 'recall', 'hausbesuche', 'kontaktliste', 'telefon'], true)) {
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
