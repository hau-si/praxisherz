<?php
declare(strict_types=1);
// Zettel zum Termin über das Modul Terminzettel: Auftrag ohne Patientendaten, Rückfall auf den schlichten Zettel, nie zwei. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require __DIR__ . '/hilfe.php';
use PraxisherzKalender\{Bon, Speicher, Terminarten, Termine, Zeit};

$dir = einrichten(); verbinden($dir); Speicher::$data = "$dir/daten"; mkdir("$dir/zettel", 0770); Bon::$austausch = "$dir/zettel"; Bon::$warten = 0.3;
$gedruckt = 0; file_put_contents("$dir/drucker.json", json_encode(['warteschlangen' => [['name' => 'Bon']]]));
$k = new PraxisherzModul('kalender', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_RECHTE' => 'kalender', 'PRAXISHERZ_DRUCKER' => rawurlencode('{"bon":"Bon","bonbreite":58}')], "$dir/verb", "$dir/schluessel", "$dir/drucker.json",
    static function () use (&$gedruckt): array { $gedruckt++; return ['code' => 0, 'output' => 'request id is Bon-1 (1 file(s))']; });
$B = Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => '10', 'vorbereitung' => 'Bitte nüchtern kommen']);
Terminarten::zeitenSpeichern($k, $B, ['mi' => '8-12', 'do' => '8-12']);
$t = Termine::vergeben($k, ['terminart' => $B, 'beginn' => uhr('2027-01-13', '09:00'), 'patient' => MAX, 'anliegen' => 'Kontrolle'], 'x')['id'];
$u = Termine::vergeben($k, ['terminart' => $B, 'beginn' => uhr('2027-01-14', '09:10'), 'patient' => MAX, 'schon' => 1], 'x')['id'];
/** Das andere Modul: nimmt einen Auftrag und antwortet nach $ms Millisekunden (Stand '' = nimmt ihn, antwortet aber nie) */
$modul = static function (string $stand, int $ms = 60) use ($dir): array {
    $code = 'for ($i = 0; $i < 400; $i++) { if ($f = glob($argv[1] . "/*.json")) { $id = basename($f[0], ".json"); rename($f[0], $argv[1] . "/../auftrag"); if ($argv[2] === "") exit; usleep(1000 * (int)$argv[3]); file_put_contents($argv[1] . "/x", json_encode(["stand" => $argv[2]])); rename($argv[1] . "/x", $argv[1] . "/$id.ergebnis"); exit; } usleep(5000); }';
    $p = proc_open([PHP_BINARY, '-r', $code, '--', "$dir/zettel", $stand, (string)$ms], [], $r); return [$p];
};
Bon::$warten = 3.0; $p = $modul('gedruckt');
check(str_starts_with($m = Bon::drucken($k, $t, 'x'), 'Zettel wird') && $gedruckt === 0 && Bon::gedruckt($t), "über Terminzettel: $m"); proc_close($p[0]);
$a = json_decode((string)file_get_contents("$dir/auftrag"), true);
check(array_diff_key($a, ['zeit' => 1]) === ['format' => 1, 'drucker' => 'Bon', 'breite' => $k->bonBreite(), 'hinweise' => ['Bitte beachten: Bitte nüchtern kommen'], 'termine' => [['tag' => '2027-01-13', 'uhr' => '09:00', 'art' => '']]], json_encode($a, JSON_UNESCAPED_UNICODE));
foreach (['Mustermann', 'Max', 'Blutabnahme', 'Kontrolle', '4711'] as $w) check(!str_contains(json_encode($a, JSON_UNESCAPED_UNICODE), $w), "$w geht nicht hinaus");
check(glob("$dir/zettel/*") === [], 'nichts bleibt liegen');
$p = $modul('gedruckt'); check(Bon::druckenMehrere($k, [$t, $u], 'x')[0] && $gedruckt === 0 && count(json_decode((string)file_get_contents("$dir/auftrag"), true)['termine']) === 2, 'mehrere Termine, ein Zettel'); proc_close($p[0]);
$p = $modul('fehler'); Bon::drucken($k, $t, 'x'); check($gedruckt === 1, 'Fehler: schlichter Zettel'); proc_close($p[0]);
Bon::$warten = 0.2; Bon::drucken($k, $t, 'x'); check($gedruckt === 2 && glob("$dir/zettel/{,.}*[a-z]", GLOB_BRACE) === [], 'keine Antwort: zurückgezogen, schlichter Zettel');
Bon::$warten = 0.6; $p = $modul(''); Bon::drucken($k, $t, 'x'); check($gedruckt === 2, 'genommen ohne Antwort: kein zweiter'); proc_close($p[0]);
rmdir("$dir/zettel"); Bon::drucken($k, $t, 'x'); check($gedruckt === 3, 'ohne das Modul');
echo "Zettel über das Modul Terminzettel, mit Rückfall: in Ordnung.\n";
