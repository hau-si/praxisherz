<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');
// Vertrag „Zusätzliche Laborwerte“ (Übergabe der Kasse vor der Blutabnahme): Vorlage, getrennte Beträge, Meldung mit der Kennung des Angebots. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSignatur\{Ablage, Ansicht, Seite, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $wort, string $msg): void { try { $f(); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), $wort), "$msg: " . $e->getMessage()); return; } check(false, "$msg: kein Fehler"); }

$dir = sys_get_temp_dir() . '/sg-labor-' . bin2hex(random_bytes(4));
mkdir("$dir/kasse", 0700, true); mkdir("$dir/daten", 0700);
Speicher::$data = "$dir/daten"; Ablage::$austausch = "$dir/kasse";
register_shutdown_function(static function () use ($dir): void {
    Speicher::zuruecksetzen();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
});
$praxis = ['name' => 'Praxis Dr. Beispiel'];
$muster = static fn(): array => array_values(array_filter(Seite::vorlagen(), static fn(array $v): bool => Seite::fuerLabor($v)));
$v = $muster();
check(count($v) === 1 && $v[0]['titel'] === 'Zusätzliche Laborwerte (Muster)' && (int)$v[0]['muster'] === 1, 'neue Installation mit Muster');
check(!preg_match('/Kasse (?:zahlt|übernimmt)|krankenversicherung/iu', $v[0]['text']) && str_contains($v[0]['text'], 'Für diese Werte schickt mir das Labor eine eigene Rechnung.') && !str_contains($v[0]['text'], '§'), 'Wortlaut des Musters');
$vor = (int)$v[0]['id'];
$igel = (int)array_values(array_filter(Seite::vorlagen(), static fn(array $x): bool => $x['titel'] === 'IGeL-Vertrag (Muster)'))[0]['id'];
$html = Ansicht::seite('/', 'x', [], Seite::vorlagen(), true, true, '', '', null, null, [], null, '');
check(substr_count($html, 'data-labor="1"') === 1 && str_contains($html, 'name="labor_json"'), 'Startseite kennt die Vorlage');

$id = str_repeat('a', 32);
$liste = [['code' => '250', 'label' => 'Blutentnahme (1,8-fach)', 'cent' => 420], ['code' => '3560', 'label' => 'Glukose (1,15-fach)', 'cent' => 268]];
$werte = [['name' => 'Vitamin D', 'preis' => 3217], ['name' => 'Zink', 'preis' => null], ['name' => 'TSH', 'preis' => 0]];
$neu = static fn(int $vorlage, array $l, ?array $lab): int => Seite::vorgangAnlegen(['vorlage_id' => $vorlage, 'patient' => 'Max Mustermann', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-01-01', 'nummer' => '4711',
    'leistungen_json' => $l ? json_encode($l) : '', 'labor_json' => $lab === null ? '' : json_encode($lab), 'quelle' => 'kasse', 'quelle_ref' => 'v1'], 'anna', $praxis);
wirft(fn() => $neu($igel, $liste, ['id' => $id, 'werte' => $werte]), '{{laborwerte}}', 'andere Vorlage');
wirft(fn() => $neu($vor, $liste, ['id' => 'x', 'werte' => $werte]), 'ungültig', 'falsche Kennung');
wirft(fn() => $neu($vor, $liste, ['id' => $id, 'werte' => [['name' => 'Zink', 'preis' => -1]]]), 'Preis', 'falscher Preis');
wirft(fn() => $neu($vor, [], ['id' => $id, 'werte' => []]), 'keine Laborwerte', 'nichts gewählt');

$vid = $neu($vor, $liste, ['id' => $id, 'werte' => $werte]);
$z = Seite::vorgang($vid);
foreach (['– GOÄ 3560: Glukose (1,15-fach) – 2,68 €', 'Summe: 6,88 Euro', '– Vitamin D: etwa 32,17 €', '– Zink: Preis nennt das Labor', '– TSH: schon enthalten', 'Geboren am: 01.01.1970'] as $t) check(str_contains($z['text'], $t), "Text: $t");
check(!str_contains($z['text'], '39,05') && !str_contains($z['leistungen'], 'Vitamin'), 'Werte des Labors nie in der Summe der Praxis');
check(json_decode($z['vertrag'], true) === ['leistungen' => [['id' => $id, 'name' => 'Zusätzliche Laborwerte', 'code' => 'labor']], 'betrag' => 688], 'Vertrag nennt nur das Angebot: ' . $z['vertrag']);
check(array_column(json_decode($z['deckt'], true), 'id') === [$id], 'deckt nur das Angebot');
// Nur Werte vom Labor
$z2 = Seite::vorgang($neu($vor, [], ['id' => str_repeat('b', 32), 'werte' => [$werte[0]]]));
check(str_contains($z2['text'], "Rechnung der Praxis nach GOÄ:\n– keine\nSumme: 0,00 Euro") && json_decode($z2['vertrag'], true)['betrag'] === null, 'ohne Rechnung der Praxis: ' . $z2['text']);
// Nur Werte der Praxis: Der Absatz zur Rechnung vom Labor fehlt ganz
$z3 = Seite::vorgang($neu($vor, $liste, ['id' => str_repeat('c', 32), 'werte' => []]));
check(!preg_match('/Rechnung vom Labor|eigene Rechnung|keine/', $z3['text']) && str_contains($z3['text'], 'Summe: 6,88 Euro') && str_contains($z3['text'], 'Ich wünsche diese Laborwerte'), 'ohne Werte vom Labor: ' . $z3['text']);
// Bis 60 Zeilen, darüber eine Meldung statt einer stillen Kürzung; im Browser gilt dieselbe Grenze
$lang = array_fill(0, Seite::MAX_LEISTUNGEN, $liste[1]); check(str_contains(Seite::vorgang($neu($vor, $lang, ['id' => str_repeat('d', 32), 'werte' => []]))['text'], 'Summe: 160,80 Euro'), '60 Zeilen');
wirft(fn() => $neu($vor, [...$lang, $liste[1]], ['id' => str_repeat('d', 32), 'werte' => []]), 'ungültig', '61 Zeilen');
$js = (string)file_get_contents(dirname(__DIR__) . '/public/assets/app.js'); check(Seite::MAX_LEISTUNGEN === 60 && str_contains($js, 'x.length > 60') && !preg_match('/(?:leistungen|werte)\.slice/', $js), 'gleiche Grenze in app.js');
preg_match('/ZEILEN_MAX = (\d+)/', (string)@file_get_contents(dirname(__DIR__, 2) . '/kasse/src/Laborauftraege.php'), $m); check((int)($m[1] ?? 60) === Seite::MAX_LEISTUNGEN, 'gleiche Grenze in der Kasse');
// Ohne Übergabe bleibt alles wie vorher
check(json_decode(Seite::vorgang($neu($igel, $liste, null))['vertrag'], true)['leistungen'][0]['code'] !== 'labor', 'IGeL-Vertrag unverändert');
// Drucken vor der Unterschrift (Papierweg)
check(str_contains(Seite::entwurf(['vorlage_id' => $vor, 'patient' => 'Max Mustermann', 'leistungen_json' => json_encode($liste), 'labor_json' => json_encode(['id' => $id, 'werte' => $werte])], $praxis)['text'], 'Vitamin D: etwa 32,17 €'), 'Entwurf zum Drucken');

// Erst die Unterschrift am Pad meldet etwas an die Kasse
check((glob("$dir/kasse/vertrag/*.json") ?: []) === [] && !PraxisherzSignatur\Vertrag::melden($z), 'vor der Unterschrift nichts');
Speicher::pdo()->prepare("UPDATE vorgaenge SET status='unterschrieben', unterschrieben=? WHERE id=?")->execute([1790000000, $vid]);
check(PraxisherzSignatur\Vertrag::melden(Seite::vorgang($vid)), 'gemeldet');
$d = json_decode((string)file_get_contents(glob("$dir/kasse/vertrag/*.json")[0]), true);
check($d['leistungen'] === [['id' => $id, 'name' => 'Zusätzliche Laborwerte', 'code' => 'labor']] && $d['nummer'] === '4711' && $d['betrag'] === 688 && !str_contains(json_encode($d), 'Vitamin'), 'Meldung ohne Werte: ' . json_encode($d));

// Gelöschtes Muster kommt nicht wieder
Speicher::pdo()->exec("DELETE FROM vorlagen WHERE titel LIKE 'Zusätzliche Laborwerte%'"); Speicher::zuruecksetzen();
check($muster() === [], 'gelöscht bleibt gelöscht');
echo "Vertrag über zusätzliche Laborwerte: ok\n";
