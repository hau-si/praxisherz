<?php
declare(strict_types=1);
// Mitgelieferte Notfall- und Krisenwörter gegen die Wortsuche der Homepage (anfrage.js, über Node): Was Patienten wirklich tippen, muss die 112 bzw. die Telefonseelsorge zeigen,
// Alltägliches darf es nicht. Ohne Node übersprungen. Kein Ersatz für die ärztliche Prüfung der Liste.
require __DIR__ . '/../src/Woerter.php';
use PraxisherzKalender\Woerter;

$js = dirname(__DIR__, 2) . '/homepage/wordpress/praxisherz-hinweise/anfrage.js';
if (trim((string)shell_exec('command -v node')) === '' || !is_file($js)) { echo "Wörter: übersprungen (Node fehlt)\n"; exit(0); }
$c = (new ReflectionClass(Woerter::class))->getConstants();
$anlaesse = [];
foreach ($c['ANLAESSE'] as $name => $w) $anlaesse[] = ['id' => count($anlaesse) + 1, 'name' => $name, 'symbol' => 'puls', 'woerter' => $w];
$liste = ['anlaesse' => $anlaesse, 'notfall' => $c['NOTFALL'], 'krise' => $c['KRISE']] + $c['OHNE_TERMIN'];
$soll = [
    'notfall' => ['Brustschmerzen', 'Brust tut weh', 'Stechen in der Brust', 'Enge in der Brust', 'Herzschmerzen', 'Herzinfakt', 'Atemnot', 'Atemprobleme', 'bekomme kaum Luft', 'bekomme schlecht Luft', 'Schlaganfal', 'gelaehmt', 'Mundwinkel hängt', 'Sprache weg',
        'Ohnmacht', 'bewustlos', 'Krampfanfall', 'Epilepsie Anfall', 'Blut gespuckt', 'blutet nicht auf zu laufen', 'Zunge schwillt an', 'zu viele Tabletten genommen', 'stärkste Kopfschmerzen', 'Baby trinkt nicht mehr'],
    'krise' => ['möchte nicht mehr leben', 'will mich umbringen', 'bringe mich um', 'mir was antun', 'Selbstmordgedanken'],
    '' => ['Husten', 'Kopfschmerzen', 'starke Kopfschmerzen', 'keine Lust', 'Blutdruck hoch', 'Wadenkrampf', 'Hals tut weh', 'Bauch tut weh', 'Blutabnahme', 'Brustdrüse', 'zu viele Termine', 'Mund trocken', 'Übelkeit', 'umgeknickt', 'Haut juckt', 'Tabletten alle'],
];
$fragen = array_merge(...array_values($soll));
$p = proc_open(['node', '-e', 'const a = require(process.argv[1]); let s = ""; process.stdin.on("data", (x) => { s += x; }).on("end", () => { const d = JSON.parse(s); process.stdout.write(JSON.stringify(d.fragen.map((t) => { const r = a.wortsuche(t, d.liste); return [r.notfall.length > 0, r.krise.length > 0, r.vorschlaege.map((v) => v.name)]; }))); });', $js], [['pipe', 'r'], ['pipe', 'w'], STDERR], $r);
fwrite($r[0], (string)json_encode(['liste' => $liste, 'fragen' => [...$fragen, 'Ausschlag', 'Ohrenentzündung', 'gestochen', 'mir ist schlecht']], JSON_UNESCAPED_UNICODE)); fclose($r[0]);
$ist = json_decode((string)stream_get_contents($r[1]), true); proc_close($p);
$fehler = [];
foreach ($soll as $art => $saetze) foreach ($saetze as $satz) {
    [$notfall, $krise] = array_shift($ist);
    if (($art === 'notfall') !== $notfall || ($art === 'krise') !== $krise) $fehler[] = $satz;
}
foreach (['Hautausschlag oder Insektenstich', 'Ohr oder Auge', 'Hautausschlag oder Insektenstich', 'Durchfall oder Erbrechen'] as $name) if (!in_array($name, array_shift($ist)[2], true)) $fehler[] = 'Anlass ' . $name;
if ($fehler) { fwrite(STDERR, 'Falsch erkannt: ' . implode(' | ', $fehler) . "\n"); exit(1); }
echo "Notfall- und Krisenwörter: ok\n";
