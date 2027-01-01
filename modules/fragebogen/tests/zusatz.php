<?php
declare(strict_types=1);
// Zusatzinhalte (src/Zusatz.php): geladene Scores und Bögen nur mit gültiger Unterschrift, einmal und ausgeschaltet; die Lücke im mitgelieferten Privatbogen ist nie eine
// Einwilligung. Alles erfunden; mit PRAXISHERZ_ZUSATZ=<Ordner> zusätzlich die echten Dateien.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Abrechnung, Boegen, Muster, Pad, Scores, Speicher, Zusatz};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$dir = sys_get_temp_dir() . '/fb-zusatz-' . bin2hex(random_bytes(4));
foreach (['daten', 'austausch', 'zusatz/scores', 'zusatz/muster', 'mit'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
preg_match_all('/^[A-Za-z0-9+\/]{40,}={0,2}$/m', implode("\n", array_map('file_get_contents', glob(dirname(__DIR__, 3) . '/installer/lizenz/keys/*.pem'))), $pem);
check(array_map(static fn($x) => base64_encode(substr((string)base64_decode($x), -32)), $pem[0]) === Zusatz::$schluessel, 'Schlüssel gleich installer/lizenz/keys');
$paar = sodium_crypto_sign_keypair(); $fremd = sodium_crypto_sign_keypair();
Zusatz::$ordner = "$dir/zusatz"; Zusatz::$schluessel = [base64_encode(sodium_crypto_sign_publickey($paar))];
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = "$dir/mit"; Pad::$austausch = "$dir/austausch";
$legen = static function (string $ort, string $t, ?string $mit = null) use ($dir, $paar): void { file_put_contents("$dir/zusatz/$ort.json", $t); file_put_contents("$dir/zusatz/$ort.json.sig", base64_encode(sodium_crypto_sign_detached($t, sodium_crypto_sign_secretkey($mit ?? $paar)))); };
$score = static fn(string $titel): string => (string)json_encode(['format' => 'praxisherz-score', 'version' => 1, 'scores' => [['titel' => $titel, 'kurz' => 'erfunden', 'hinweis' => 'Beispiel',
    'felder' => [['id' => 'a', 'typ' => 'auswahl', 'frage' => 'Erfundene Frage', 'optionen' => [['text' => 'nein', 'punkte' => 0], ['text' => 'ja', 'punkte' => 1]]]], 'ergebnisse' => [['id' => 'wert', 'titel' => 'Wert', 'formel' => 'summe', 'stufen' => []]], 'ausgabe' => 'Wert {{ergebnis}}']]], JSON_UNESCAPED_UNICODE);

// ---- Scores ------------------------------------------------------------------------------------------------------------------------------
$titel = static fn(): array => array_column(Scores::alle(), 'titel');
$legen('scores/beispiel-a', $score('Beispiel A')); $legen('scores/beispiel-b', $score('Beispiel B')); $legen('scores/fremd', $score('Fremd'), $fremd);
file_put_contents("$dir/zusatz/scores/ohne.json", $score('Ohne')); file_put_contents("$dir/zusatz/scores/Falsch.json", $score('Falsch'));
Scores::speichern(0, 'beispiel b', 'schon da', true, json_decode($score('x'), true)['scores'][0], 'Erika');
check(Scores::musterAnlegen(true) === 1 && $titel() === ['Beispiel A', 'beispiel b'] && array_column(Scores::alle(true), 'titel') === ['beispiel b'], 'nur mit Unterschrift, ausgeschaltet, nichts doppelt: ' . json_encode($titel()));
$a = Scores::alle()[0];
check($a['geaendert_von'] === 'Praxisherz' && Scores::musterAnlegen(true) === 0, 'einmal je Kennung');
$legen('scores/beispiel-a', $score('Beispiel A neu')); Scores::musterAnlegen(true);
check(Scores::eins($a['id']) === $a && count($titel()) === 2, 'eine neue Fassung ändert den installierten Score nie');
Scores::loeschen($a['id']); Scores::musterAnlegen(true);
check($titel() === ['beispiel b'], 'gelöschte kommen nicht wieder');
file_put_contents("$dir/mit/beispiel-c.json", $score('Mitgeliefert')); $legen('scores/beispiel-c', $score('Geladen')); Scores::musterAnlegen(true);
check($titel() === ['beispiel b', 'Mitgeliefert'], 'gleiche Kennung: der mitgelieferte, nicht beide');
// Bestand aus einer früheren Modulversion: ohne Unterschrift, zuletzt, auch statt einer ungültigen geladenen Datei
Zusatz::$bestand = "$dir/bestand"; mkdir("$dir/bestand/scores", 0700, true);
foreach (['beispiel-c' => 'Doppelt', 'fremd' => 'Fremd (Bestand)', 'nur-alt' => 'Nur alt'] as $n => $t) file_put_contents("$dir/bestand/scores/$n.json", $score($t));
Scores::musterAnlegen(true); check($titel() === ['beispiel b', 'Fremd (Bestand)', 'Mitgeliefert', 'Nur alt'] && count(Scores::alle(true)) === 1, 'Bestand: ' . json_encode($titel()));
foreach (Scores::alle() as $x) if (in_array($x['titel'], ['Fremd (Bestand)', 'Nur alt'], true)) Scores::loeschen($x['id']);
Zusatz::$bestand = "$dir/leer";

// ---- Lücke im mitgelieferten Bogen --------------------------------------------------------------------------------------------------------
$privat = array_column(Boegen::alle(), null, 'muster')['privat'];
$b = static fn(array $bogen): array => array_column($bogen['bausteine'], null, 'id');
$da = $b($privat['daten']); $gap = ['pvsinfo' => true, 'pvs' => true, 'pvssign' => true];
check(Abrechnung::luecke($da['pvsinfo']['text']) && Abrechnung::zaehlt($da['pvs']) && Abrechnung::ohneText($privat['daten']['bausteine']) === $gap, 'Lücke, Frage und Unterschrift erkannt');
check(!str_contains((string)file_get_contents(dirname(__DIR__) . '/muster/privat.json'), 'GmbH'), 'kein Text einer Verrechnungsstelle im Repository');
$fuer = Boegen::fuerPatient($privat['daten'], 'w', 40);
check(array_intersect_key($gap, $b($fuer)) === [] && count($fuer['bausteine']) > 25 && end($fuer['bausteine'])['typ'] === 'unterschrift', 'der Patient bekommt sie nicht');
foreach ($fuer['sprachen'] as $sp) check(array_intersect_key($gap, $sp['bausteine']) === [], 'auch in keiner Sprache');
$im = imagecreatetruecolor(60, 30); imageline($im, 2, 2, 55, 25, 0xffffff); ob_start(); imagepng($im); $png = 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
$ja = ['antworten' => ['pvs' => 'ja', 'pvssign' => $png, 'unterschrift' => $png]];
check(Abrechnung::text($privat) === null && Abrechnung::ausBogen($privat['daten'], $ja) === '', 'nie ein Einwilligungstext, ein unterschriebenes Ja zählt nicht');
Boegen::einschalten($privat['id'], true, 'Erika');
$q = Abrechnung::quelle();
check($q['text'] === null && str_contains($q['grund'], $privat['titel']) && str_contains($q['grund'], 'fehlt noch der Text'), 'Einstellungen nennen den Grund: ' . $q['grund']);
Abrechnung::bereitstellen(); check(!is_file("$dir/austausch/" . Abrechnung::DATEI), 'nichts für die Signatur');
$fehler = ''; try { Abrechnung::wahlSetzen($privat['id']); } catch (\InvalidArgumentException $x) { $fehler = $x->getMessage(); }
check($fehler !== '', 'nicht wählbar');
// Lücke in anderer Schreibweise oder mit Text drumherum bleibt eine Lücke; der eingetragene Text gilt sofort, in jeder Sprache ohne eigene Fassung der deutsche
$mit = static function (string $text, array $sp = []) use ($privat): array { $d = $privat['daten']; foreach ($d['bausteine'] as &$x) if ($x['id'] === 'pvsinfo') $x['text'] = $text; unset($x); foreach ($sp as $c => $t) $d['sprachen'][$c]['bausteine']['pvsinfo']['text'] = $t; return Boegen::pruefen($d); };
check(Abrechnung::text(['daten' => $mit("Die PVS Beispiel rechnet ab.\n\n[text ihrer  Verrechnungsstelle\nhier eintragen]")]) === null, 'halb eingetragen');
$voll = $mit('Die PVS Beispiel (erfunden) rechnet ab.', ['en' => '[Text Ihrer Verrechnungsstelle hier eintragen]']);
check(Abrechnung::text(['daten' => $voll])['text'] === 'Die PVS Beispiel (erfunden) rechnet ab.' && Abrechnung::ausBogen($voll, $ja) === 'ja' && array_diff_key($gap, $b(Boegen::fuerPatient($voll, 'w', 40))) === []
    && !isset($voll['sprachen']['en']['bausteine']['pvsinfo']['text']), 'eingetragener Text gilt');
// Gelöschter, leerer oder abgewandelter Platzhalter: genauso eine Lücke (gleiche Fälle in bausteine.test.js)
foreach (json_decode((string)file_get_contents(__DIR__ . '/luecke.json'), true) as $f) {
    $w = array_keys(Abrechnung::ohneText($f['bausteine'])); sort($w); $soll = $f['weg']; sort($soll);
    check($w === $soll, 'Fall „' . $f['name'] . '“: ' . json_encode($w));
    if ($soll) check(Abrechnung::ausBogen(['bausteine' => $f['bausteine']], ['antworten' => ['pvs' => 'ja', 'pvssign' => $png]]) === '', 'Fall „' . $f['name'] . '“: ein unterschriebenes Ja zählt nicht');
}
foreach (['', '...', 'Text der Verrechnungsstelle hier eintragen'] as $t) check(array_intersect_key($gap, $b(Boegen::fuerPatient($mit($t), 'w', 40))) === [] && Abrechnung::ausBogen($mit($t), $ja) === '', "Muster mit „{$t}“");
check(!isset($mit('Die PVS Beispiel (erfunden) rechnet ab.', ['en' => '...'])['sprachen']['en']['bausteine']['pvsinfo']['text']), 'Platzhalter in einer Übersetzung: dort gilt der deutsche Text');

// ---- Geladener Bogen ------------------------------------------------------------------------------------------------------------------------
$vorher = Boegen::eins($privat['id']);
check(!Muster::geladen('privat'), 'nichts geladen');
$d = json_decode((string)file_get_contents(dirname(__DIR__) . '/muster/privat.json'), true);
foreach ($d['daten']['bausteine'] as &$x) if ($x['id'] === 'pvsinfo') $x['text'] = 'Die PVS Beispiel (geladen) rechnet ab.';
unset($x); $t = (string)json_encode($d, JSON_UNESCAPED_UNICODE);
$legen('muster/privat', $t, $fremd); check(!Muster::geladen('privat') && Abrechnung::luecke($b(Muster::alle()['privat'])['pvsinfo']['text']), 'falsche Unterschrift: mitgelieferter Bogen');
$legen('muster/privat', '{"format":"praxisherz-fragebogen","titel":"Kaputt","daten":{"bausteine":[]}}'); check(Muster::alle()['privat']['titel'] === $privat['titel'], 'unbrauchbar: mitgelieferter Bogen');
$legen('muster/privat', $t); check(Muster::geladen('privat') && Muster::alle()['privat']['aktiv'] === false, 'geladene Fassung geht vor');
check(Boegen::eins($privat['id']) == $vorher && count(array_filter(Boegen::alle(), static fn($x) => $x['muster'] === 'privat')) === 1, 'der installierte Bogen bleibt unverändert');
Boegen::musterHinzufuegen('Erika');
$neu = array_values(array_filter(Boegen::alle(), static fn($x) => $x['titel'] === $privat['titel'] . ' (neues Muster)'))[0];
check(!$neu['aktiv'] && Abrechnung::text($neu)['text'] === 'Die PVS Beispiel (geladen) rechnet ab.' && Boegen::eins($privat['id']) == $vorher, '„Muster neu hinzufügen“ nimmt die geladene Fassung');

// ---- Die echten Dateien ----------------------------------------------------------------------------------------------------------------------
$echt = (string)getenv('PRAXISHERZ_ZUSATZ'); if ($echt !== '') $echt = rtrim($echt, '/') . '/fragebogen';
if ($echt === '' || !is_dir($echt)) { echo "Fragebogen-Zusatzinhalte: OK (echte Dateien übersprungen, PRAXISHERZ_ZUSATZ fehlt)\n"; exit(0); }
Zusatz::$ordner = "$dir/echt"; mkdir("$dir/echt/scores", 0700, true); mkdir("$dir/echt/muster"); Scores::$musterOrdner = null;
foreach ([...glob("$echt/scores/*.json"), ...glob("$echt/muster/*.json")] as $f) $legen('../echt/' . basename(dirname($f)) . '/' . basename($f, '.json'), (string)file_get_contents($f));
Speicher::pdo()->exec('DELETE FROM scores'); Speicher::pdo()->exec('DELETE FROM score_muster');
$geladen = Zusatz::scores(); $soll = count($geladen) + count(Scores::musterDateien());
check($geladen && !array_intersect_key($geladen, Scores::musterDateien()) && Scores::musterAnlegen(true) === $soll && count(Scores::alle()) === $soll && Scores::alle(true) === [], 'alle geladenen Scores angelegt, ausgeschaltet');
foreach ($geladen as $n => $f) { $s = Zusatz::lesen($f, Scores::FORMAT)['scores'][0]; $p = Scores::pruefen($s); check($p['felder'] !== [] && $p['ergebnisse'] !== [] && $p['quelle'] !== '' && ($s['verfasser'] ?? '') === '', "$n vollständig"); }
$p = Boegen::pruefen(Muster::alle()['privat']); $text = Abrechnung::text(['daten' => $p]);
check(Muster::geladen('privat') && $text !== null && $text['text'] === $b($p)['pvsinfo']['text'] && mb_strlen($text['text']) > 1000 && Abrechnung::ohneText($p['bausteine']) === [], 'echter Text wörtlich');
echo "Fragebogen-Zusatzinhalte: OK (auch die echten Dateien)\n";
