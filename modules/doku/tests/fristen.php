<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
use PraxisherzDoku\{Aufgaben, Auskunft, Sitzungen, Speicher};
// Löschfristen des Moduls Doku: je Löschweg kein Wert, kürzer, länger, unbegrenzt, Datei fehlt oder kaputt, ruht, Kürzen noch nicht wirksam. Nur erfundene Daten.
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
ini_set('error_log', '/dev/null');      // die Warnungen „es wird nichts gelöscht“ sind hier gewollt
$dir = sys_get_temp_dir() . '/doku-fristen-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'fluechtig'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -rf ' . escapeshellarg($dir)); });
putenv("PRAXISHERZ_FLUECHTIG=$dir/fluechtig");
Speicher::$data = "$dir/daten";
file_put_contents("$dir/schluessel/doku.key", bin2hex(random_bytes(32)));
$k = $GLOBALS['doku_test_modul'] = new PraxisherzModul('doku', [], $dir, "$dir/schluessel");
$jetzt = strtotime('2026-07-15 12:00:00');
const ALTER = [1, 5, 10, 20, 40, 400];      // Tage
$pdo = Speicher::pdo();

/** Je Alter eine übertragene, eine offene und eine erledigte Aufgabe, dazu eine alte offene Aufgabe; dann aufräumen. @return array{uebertragen:list<int>,offen:list<int>,aufgaben:list<int>} was übrig ist */
$rest = static function () use ($pdo, $k, $jetzt): array {
    foreach (['sitzungen', 'aufgaben'] as $t) $pdo->exec("DELETE FROM $t");
    $an = static fn(string $stand, int $alter) => $pdo->prepare('INSERT INTO sitzungen (id, probe, kontext, patient, erstellt, erstellt_von, geaendert, uebertragen, stand, gespraech) VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([bin2hex(random_bytes(16)), '', '', $alter, '', $jetzt - $alter * 86400, $stand === 'offen' ? 0 : $jetzt - $alter * 86400, $stand, $k->verschluesseln('x', 'gespraech')]);
    foreach (ALTER as $a) {
        $an('offen', $a); $an('uebertragen', $a);
        $pdo->prepare("INSERT INTO aufgaben (gabe, sitzung, patient, text, stand, zeit, erledigt) VALUES (?, '', '', '', 'erledigt', 0, ?)")->execute([(string)$a, $jetzt - $a * 86400]);
    }
    $pdo->exec("INSERT INTO aufgaben (gabe, sitzung, patient, text, stand, zeit, erledigt) VALUES ('0', '', '', '', 'offen', 0, 0)");
    Sitzungen::aufraeumen($k, $jetzt);
    check(Aufgaben::zahl() === 1, 'offene Aufgaben bleiben immer');
    $z = static fn(string $sql): array => array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    return ['uebertragen' => $z("SELECT erstellt FROM sitzungen WHERE stand = 'uebertragen' ORDER BY erstellt"), 'offen' => $z("SELECT erstellt FROM sitzungen WHERE stand = 'offen' ORDER BY erstellt"),
        'aufgaben' => $z("SELECT gabe FROM aufgaben WHERE stand = 'erledigt' ORDER BY CAST(gabe AS INTEGER)")];
};
$vorgabe = ['uebertragen' => [1, 5], 'offen' => [1, 5, 10, 20], 'aufgaben' => [1, 5]];
fristen_attrappe();
check($rest() === $vorgabe, 'ohne Wert gelten die bisherigen Fristen: ' . json_encode($rest()));
foreach (['uebertragen' => 3, 'offen' => 7, 'aufgaben' => 3] as $name => $kurz) {
    $nur = static fn(array $da): array => [$name => $da] + $vorgabe;
    $gleich = static function (array $soll, string $was) use ($rest, $name): void { $ist = $rest(); ksort($ist); ksort($soll); check($ist === $soll, "$name, $was: " . json_encode($ist)); };
    fristen_attrappe(["doku.$name" => $kurz]); $gleich($nur($name === 'offen' ? [1, 5] : [1]), 'kürzer');
    fristen_attrappe(["doku.$name" => 60]); $gleich($nur([1, 5, 10, 20, 40]), 'länger');
    fristen_attrappe(["doku.$name" => 0]); $gleich($nur(ALTER), 'unbegrenzt');
    fristen_attrappe(["doku.$name" => ['wert' => -1, 'ab' => 0, 'vorher' => null]]); $gleich($nur(ALTER), 'ungültig gespeichert');
    fristen_attrappe(["doku.$name" => ['wert' => $kurz, 'ab' => $jetzt + 60, 'vorher' => 0]]); $gleich($nur(ALTER), 'Kürzen noch nicht wirksam');
}
$alle = array_fill_keys(['uebertragen', 'offen', 'aufgaben'], ALTER);
foreach (['fehlt' => null, 'kaputt' => '{"fristen":', 'ohne Fristen' => '{}'] as $was => $inhalt) { fristen_attrappe($inhalt); check($rest() === $alle, "Datei $was: nichts gelöscht"); }
fristen_attrappe(['doku.offen' => 7], true); check($rest() === $alle, 'ruht: nichts gelöscht');

// Hinweis „wird bald gelöscht“ und Datum an der Zeile
$s = ['stand' => 'offen', 'geaendert' => $jetzt - 28 * 86400, 'uebertragen' => 0];
fristen_attrappe(); $rest();
$pdo->exec('UPDATE sitzungen SET geaendert = ' . ($jetzt - 28 * 86400) . " WHERE stand = 'offen' AND erstellt = 1");
check(Sitzungen::zahlen($jetzt)['bald'] === 1 && Sitzungen::loeschtAm($s, $k->fristen()) === $jetzt + 2 * 86400, 'bald gelöscht');
fristen_attrappe(['doku.offen' => 0]); check(Sitzungen::zahlen($jetzt)['bald'] === 0 && Sitzungen::loeschtAm($s, $k->fristen()) === null, 'unbegrenzt: kein Hinweis');
fristen_attrappe(null); check(Sitzungen::zahlen($jetzt)['bald'] === 0 && Sitzungen::loeschtAm($s, $k->fristen()) === null, 'Datei fehlt: kein Datum behaupten');

// Auskunft: dieselben Werte, Platzbedarf nur auf Nachfrage
fristen_attrappe(['doku.uebertragen' => 0]);
$z = array_column(Auskunft::sammeln()['fristen'], null, 'kennung');
check($z['doku.uebertragen']['nach'] === '' && $z['doku.uebertragen']['zahlen'] === null && $z['doku.offen']['nach'] === '30 Tagen' && $z['doku.leer']['nach'] === '1 Tag' && $z['doku.leer']['fest'] !== '', 'Auskunft');
putenv('PRAXISHERZ_ZAHLEN=1');
$z = array_column(Auskunft::sammeln()['fristen'], null, 'kennung');
foreach (['uebertragen', 'offen', 'aufgaben'] as $n) check(($z["doku.$n"]['zahlen']['anzahl'] ?? 0) === $pdo->query($n === 'aufgaben' ? "SELECT COUNT(*) FROM aufgaben WHERE stand = 'erledigt'" : "SELECT COUNT(*) FROM sitzungen WHERE stand = '$n'")->fetchColumn()
    && $z["doku.$n"]['zahlen']['bytes'] > 0, "Platzbedarf $n: " . json_encode($z["doku.$n"]['zahlen']));
echo "Doku Löschfristen: alle Tests bestanden\n";
