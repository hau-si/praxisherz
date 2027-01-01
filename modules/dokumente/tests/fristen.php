<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
use PraxisherzDokumente\{Anliegen, Auskunft, Dokumente, Faxen, Mailarchiv, Spamfilter, Speicher, Wissen};
// Löschfristen des Moduls Dokumente: je Löschweg kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht und der frühere Wert des Moduls. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
ini_set('error_log', '/dev/null');      // die Warnungen „es wird nichts gelöscht“ sind hier gewollt
$dir = sys_get_temp_dir() . '/dk-fristen-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'patienten'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -rf ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
Speicher::$data = "$dir/daten";
file_put_contents("$dir/schluessel/dokumente.key", bin2hex(random_bytes(32)));
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', [], $dir, "$dir/schluessel");
$jetzt = time();
const ALTER = [5, 20, 45, 100, 800];      // Tage
$pdo = Speicher::pdo();
$werbung = Mailarchiv::fest('werbung');

/** Alles frisch anlegen, je Frist einmal in jedem Alter, und aufräumen. Liefert je Frist die Alter, die übrig sind. */
$rest = static function () use ($pdo, $jetzt, $werbung, $dir): array {
    foreach (['dokumente', 'faxe', 'absender_wissen'] as $t) $pdo->exec("DELETE FROM $t");
    exec('rm -rf ' . escapeshellarg("$dir/daten/anliegen") . ' ' . escapeshellarg("$dir/daten/dateien"));
    Speicher::setzen('wissen_geprueft', '');
    $dok = static function (string $art, int $alter, array $f) use ($pdo, $jetzt): void {
        $f += ['kennung' => bin2hex(random_bytes(8)), 'quelle' => 'scan', 'datei' => "$art-$alter.pdf", 'eingang' => $jetzt - $alter * 86400, 'geaendert' => $jetzt - $alter * 86400, 'titel_hand' => "$art-$alter", 'groesse' => 1000];
        $f = array_intersect_key($f, array_flip(array_column($pdo->query('PRAGMA table_info(dokumente)')->fetchAll(), 'name')));
        $pdo->prepare('INSERT INTO dokumente (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
        file_put_contents(Speicher::ordner('dateien') . "/$art-$alter.pdf", 'x');
    };
    foreach (ALTER as $a) {
        $zeit = $jetzt - $a * 86400;
        $dok('akte', $a, ['status' => 'erledigt', 'erledigt' => $zeit, 'dok_ok' => 1, 'dok_bestaetigt' => $zeit]);
        $dok('erledigt', $a, ['status' => 'erledigt', 'erledigt' => $zeit]);
        $dok('papierkorb', $a, ['status' => 'papierkorb']);
        $dok('werbung', $a, ['status' => 'offen', 'quelle' => 'mail', 'mail_ordner' => $werbung]);
        $dok('offen', $a, ['status' => 'offen']);
        foreach (['faxe' => 'gesendet', 'entwuerfe' => 'entwurf'] as $art => $stand)
            $pdo->prepare("INSERT INTO faxe (status, quelle, titel, datei, erstellt, geaendert, fertig, weg, groesse) VALUES (?, 'ordner', ?, ?, ?, ?, ?, 'fax', 500)")->execute([$stand, "$art-$a", "$art-$a.pdf", $zeit, $zeit, $art === 'faxe' ? $zeit : 0]);
        $pdo->prepare("INSERT INTO absender_wissen (schluessel, art, kurz, absender, zeit) VALUES (?, '', '', ?, ?)")->execute(["fax:+4930555$a", "absender-$a", $zeit]);
        mkdir($o = Speicher::ordner('anliegen') . '/' . sprintf('20260101_120000_mail-%012d', $a));
        file_put_contents("$o/1.pdf", 'x');
        touch($o, $zeit);
    }
    Mailarchiv::aufraeumen($jetzt);
    $pdo->exec("UPDATE dokumente SET geaendert = $jetzt WHERE titel_hand LIKE 'werbung-%'");      // liegt ab jetzt im Papierkorb
    Dokumente::aufraeumen($jetzt); Faxen::aufraeumen($jetzt); Wissen::aufraeumen($jetzt); Anliegen::aufraeumen($jetzt);
    $z = array_fill_keys(['akte', 'erledigt', 'papierkorb', 'werbung', 'offen', 'faxe', 'entwuerfe', 'absender', 'mailanhaenge'], []);
    foreach ([...$pdo->query("SELECT titel_hand FROM dokumente WHERE status != 'papierkorb' OR titel_hand LIKE 'papierkorb-%'")->fetchAll(PDO::FETCH_COLUMN), ...$pdo->query('SELECT titel FROM faxe')->fetchAll(PDO::FETCH_COLUMN), ...$pdo->query('SELECT absender FROM absender_wissen')->fetchAll(PDO::FETCH_COLUMN)] as $n) {
        [$art, $a] = explode('-', $n);
        $z[$art][] = (int)$a;
    }
    foreach (ALTER as $a) if (is_file(Speicher::ordner('anliegen') . '/' . sprintf('20260101_120000_mail-%012d', $a) . '/1.pdf')) $z['mailanhaenge'][] = $a;
    foreach ($z as &$l) sort($l);
    return $z;
};
$soll = static function (array $ist, array $soll, string $was): void { foreach ($soll as $n => $l) check($ist[$n] === $l, "$was, $n: " . json_encode($ist[$n]) . ' statt ' . json_encode($l)); };
$vorgabe = ['akte' => [5], 'erledigt' => [5, 20], 'papierkorb' => [5], 'werbung' => [5, 20], 'offen' => ALTER, 'faxe' => [5, 20, 45], 'entwuerfe' => [5, 20], 'absender' => [5, 20, 45, 100], 'mailanhaenge' => [5, 20]];
fristen_attrappe();
$soll($rest(), $vorgabe, 'ohne Wert die bisherigen Fristen');
foreach (['akte' => 3, 'erledigt' => 10, 'papierkorb' => 3, 'werbung' => 10, 'faxe' => 30, 'entwuerfe' => 10, 'absender' => 60, 'mailanhaenge' => 30] as $n => $kurz) {
    $nach = static fn(int $t): array => array_values(array_filter(ALTER, static fn(int $a): bool => $a < $t));
    fristen_attrappe(["dokumente.$n" => $kurz]); $soll($rest(), [$n => $nach($kurz)] + $vorgabe, 'kürzer');
    fristen_attrappe(["dokumente.$n" => 760]); $soll($rest(), [$n => [5, 20, 45, 100]] + $vorgabe, 'länger');
    fristen_attrappe(["dokumente.$n" => 0]); $soll($rest(), [$n => ALTER] + $vorgabe, 'unbegrenzt');
    fristen_attrappe(["dokumente.$n" => ['wert' => '7', 'ab' => 0, 'vorher' => null]]); $soll($rest(), [$n => ALTER] + $vorgabe, 'ungültig gespeichert');
}
$alle = array_fill_keys(array_keys($vorgabe), ALTER);
foreach (['fehlt' => null, 'kaputt' => '{"fristen":', 'ohne Fristen' => '[]'] as $was => $inhalt) { fristen_attrappe($inhalt); $soll($rest(), $alle, "Datei $was"); }
fristen_attrappe(['dokumente.erledigt' => 3], true); $soll($rest(), $alle, 'ruht');

// Früher hier Eingestelltes gilt weiter, „aufbewahren“ für beide Arten von Erledigtem; der Wert der Basis geht vor
fristen_attrappe();
foreach (['aufbewahren' => '60', 'fax_tage' => '10', 'mail_werbung_tage' => '60'] as $s => $w) Speicher::setzen($s, $w);
$eigen = ['akte' => [5, 20, 45], 'erledigt' => [5, 20, 45], 'faxe' => [5], 'werbung' => [5, 20, 45]];
$soll($rest(), $eigen + $vorgabe, 'früherer Wert');
fristen_attrappe(['dokumente.akte' => 14, 'dokumente.faxe' => 90]); $soll($rest(), ['akte' => [5], 'faxe' => [5, 20, 45]] + $eigen + $vorgabe, 'Basis vor früherem Wert');
foreach (['aufbewahren', 'fax_tage', 'mail_werbung_tage'] as $s) Speicher::setzen($s, '0');
fristen_attrappe(); $soll($rest(), ['akte' => ALTER, 'erledigt' => ALTER, 'faxe' => ALTER, 'werbung' => ALTER] + $vorgabe, 'früher 0 = nie');
foreach (['aufbewahren', 'fax_tage', 'mail_werbung_tage'] as $s) Speicher::vergessen($s);

// Feste Frist: unabhängig von der Datei der Basis
mkdir("$dir/daten/anliegen-merkmale");
foreach ([59, 61] as $a) { file_put_contents($f = "$dir/daten/anliegen-merkmale/m$a.json", '{}'); touch($f, time() - $a * 86400); }
fristen_attrappe(null); Spamfilter::rueckmeldungen();
check(array_map('basename', glob("$dir/daten/anliegen-merkmale/*") ?: []) === ['m59.json'], 'Merkmale des Spamfilters nach 60 Tagen');

// Auskunft und Platzbedarf
fristen_attrappe(['dokumente.faxe' => 0]); $rest();
putenv('PRAXISHERZ_ZAHLEN=1');
$z = array_column(Auskunft::sammeln()['fristen'], null, 'kennung');
check($z['dokumente.faxe']['nach'] === '' && $z['dokumente.akte']['nach'] === '14 Tagen' && $z['dokumente.merkmale']['fest'] !== '', 'Auskunft');
foreach (['akte' => 1, 'erledigt' => 2, 'faxe' => 5, 'entwuerfe' => 2, 'werbung' => 2, 'mailanhaenge' => 2, 'absender' => 4] as $n => $zahl)
    check(($z["dokumente.$n"]['zahlen']['anzahl'] ?? -1) === $zahl && $z["dokumente.$n"]['zahlen']['bytes'] > 0, "Platzbedarf $n: " . json_encode($z["dokumente.$n"]['zahlen']));
check($z['dokumente.faxe']['zahlen']['weg']->{'60'} === 2, 'wie viele bei 60 Tagen wegfielen: ' . json_encode($z['dokumente.faxe']['zahlen']));
echo "Dokumente Löschfristen: alle Tests bestanden\n";
