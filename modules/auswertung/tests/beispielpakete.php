<?php
declare(strict_types=1);
// Die wichtigsten Wege mit dem kleinen erfundenen Satz (beispiel/pakete) statt der echten Zusatzinhalte: alle Seiten ganz ohne Pakete, Bestand, Vorrang des Geladenen, Regeln, Ziffernkranz, Fenster. Läuft immer, auch ohne PRAXISHERZ_ZUSATZ. Alles erfunden.
if (($argv[1] ?? '') === 'anfrage') {
    $a = json_decode(base64_decode($argv[3]), true); $dir = $argv[2];
    $_SERVER = $a['server'] + $_SERVER; $_GET = $a['get']; $_POST = $a['post']; $_COOKIE = $a['server']['cookie'] ?? [];
    require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
    $GLOBALS['aw_test_modul'] = new PraxisherzModul('auswertung', $_SERVER, "$dir/verb", "$dir/schluessel");
    register_shutdown_function(static function (): void { echo "\n@@" . json_encode(['code' => http_response_code() ?: 200, 'ort' => $GLOBALS['aw_ort'] ?? '']); });
    require dirname(__DIR__) . '/public/index.php';
    exit;
}
require __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require __DIR__ . '/beispiel-patienten.php';
use PraxisherzAuswertung\{Einst, Empfang, Fenster, Merken, Nachmelden, Pakete, Patienten, Regelwerk};

$dir = einrichten(); $wurzel = dirname(__DIR__, 3); file_put_contents("$dir/schluessel/auswertung.key", bin2hex(random_bytes(32))); $_SERVER['PRAXISHERZ_BASIS'] = '/auswertung';
const CSRF = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
/** @return array{code:int, ort:string, html:string} */
function anfrage(string $pfad, ?array $post = null, string $rechte = 'admin', array $server = [], ?string $koerper = null): array {
    global $dir, $wurzel;
    parse_str((string)parse_url($pfad, PHP_URL_QUERY), $get);
    $a = ['server' => $server + ['REQUEST_METHOD' => $post === null && $koerper === null ? 'GET' : 'POST', 'REQUEST_URI' => '/auswertung' . $pfad, 'PRAXISHERZ_PFAD' => '/auswertung', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Dr.%20Erika%20Beispiel', 'PRAXISHERZ_ROLLE' => $rechte === 'admin' ? 'admin' : 'mitarbeiter',
        'PRAXISHERZ_RECHTE' => $rechte === 'admin' ? '' : $rechte, 'PRAXISHERZ_CSRF' => CSRF, 'PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['t2med_zahlen' => ['marke' => '', 'hinweise' => '0123456789abcdef']])), 'PRAXISHERZ_MENUE' => rawurlencode((string)json_encode(['apps' => ['/auswertung/' => 'Auswertung', '/tasks/' => 'Aufgaben'], 'ids' => ['/auswertung/' => 'auswertung', '/tasks/' => 'tasks']]))], 'get' => $get, 'post' => $post ?? []];
    $p = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'date.timezone=Europe/Berlin', '-d', "open_basedir=$dir:$wurzel", __FILE__, 'anfrage', $dir, base64_encode((string)json_encode($a))], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r, null,
        ['PRAXISHERZ_FRISTEN_DATEI' => "$dir/fristen.json", 'PRAXISHERZ_DATEN' => "$dir/daten", 'PRAXISHERZ_REGELPAKETE_BESTAND' => (string)getenv('PRAXISHERZ_REGELPAKETE_BESTAND'), 'PRAXISHERZ_SUITE_HILFE' => "$wurzel/core/php/modul/Praxisherz.php", 'PRAXISHERZ_AUSWERTUNG_JETZT' => (string)getenv('PRAXISHERZ_AUSWERTUNG_JETZT'), 'PRAXISHERZ_PATIENTEN_ORDNER' => "$dir/patienten"]);
    fwrite($r[0], (string)$koerper); fclose($r[0]);
    $aus = (string)stream_get_contents($r[1]); $fehler = (string)stream_get_contents($r[2]); proc_close($p);
    check($fehler === '', "$pfad: $fehler");
    [$html, $rest] = explode("\n@@", $aus . "\n@@{}");
    return ['html' => glatt($html)] + (array)json_decode($rest, true) + ['code' => 0, 'ort' => ''];
}

const LINK = 'href="/verwaltung/verbindungen?v=freischaltung"';
const SEITEN = ['/uebersicht', '/uebersicht?ansicht=grenzen', '/ziffern', '/zuschlaege', '/einlesen', '/bescheide', '/sicherung', '/einstellungen', '/dmp', '/patienten', '/patienten/uebersicht', '/patienten/suche', '/patienten/suche?z=03100', '/patienten/listen', '/patienten/listen?l=chroniker', '/patienten/nachmelden', '/patienten/regeln', '/hinweise'];
$da = $dir . '/satz'; $quelle = __DIR__ . '/beispiel/pakete';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($quelle, FilesystemIterator::SKIP_DOTS)) as $f) { $z = $da . substr($f->getPathname(), strlen($quelle)); if (!is_dir(dirname($z))) mkdir(dirname($z), 0700, true); copy($f->getPathname(), $z); }
$satz = static function (string $o): void { putenv("PRAXISHERZ_REGELPAKETE_BESTAND=$o"); Pakete::$bestand = $o; Merken::verwerfen(); Patienten::zuruecksetzen(); };

// ---- Zahlen und Patienten: die beiden erfundenen Verträge
heute('2026-12-20'); praxis(); $satz(''); aw_verzeichnis("$dir/patienten"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
foreach (['ebm', 'hzv', 'goae'] as $art) lies(aw_beispiel($art), '2026-3');
$k = new PraxisherzModul('auswertung', [], "$dir/verb", "$dir/schluessel"); file_put_contents("$dir/verb/auswertung.json", json_encode(['t2med_zugang' => ['gdt' => true, 'aufruf' => false]]));
$fall = static fn(string $v, string $z): array => ['q' => '2026-4', 'b' => 'hzv', 'v' => $v, 'l' => [['2026-12-14', 1, explode(' ', $z), 'persoenlich']], 'd' => [['I10.90', 'G']], 'gesichert' => true];
$p = static fn(string $nr, string $v, string $z): array => ['nr' => $nr, 'faelle' => [$fall($v, $z)], 'dauer' => [['I10.90', 'G']], 'letzte' => new stdClass(), 'hzv' => [[$v, 'aktiv', '2024-1']]];
$leute = [$p('61522', 'AOK_BY_HZV', '0000'), $p('61815', 'AOK_BY_HZV', '0000 0003'), $p('61931', 'TK_HZV', '0000'), $p('61377', 'TK_HZV', '0000 9011'), ...array_values(array_filter(aw_patienten('2026-12-18'), static fn(array $x): bool => in_array($x['nr'], ['61204', '61688'], true)))];
$agent = static fn(array $in): array => Empfang::antwort($k, '0123456789abcdef', ['marke' => '', 'hinweise' => '0123456789abcdef'], $in + ['lieferung' => 'hinweise']);
$a = $agent(['action' => 'bereit', 'zuordnung' => 'aaaaaaaaaaaaaaaa', 'sicherung' => str_repeat('a', 64), 'stand' => '2026-12-20T01:10:00Z', 'marke' => '']); check($a['weiter'] ?? false, 'Lieferung ohne Pakete möglich: ' . json_encode($a));
$x = $agent(['action' => 'teil', 'lauf' => $a['lauf'], 'nr' => 1, 'von' => 1, 'paket' => aw_packen(aw_lieferung($leute, '2026-12-20T01:10:00Z')[0], $a, 1, 1)]); check(Patienten::da(), 'Lieferung angenommen: ' . json_encode($x, JSON_UNESCAPED_UNICODE));

// ---- Ohne Zusatzinhalte: jede Seite geht, EBM und GOÄ bleiben, ein Hinweis mit Link
$alle = static function (string $wo, bool $fehlt): void { foreach (SEITEN as $s) {
    $x = anfrage($s); check($x['code'] === 200 && $x['html'] !== '', "$wo, $s: " . $x['code']); if ($s === '/hinweise') continue;
    check(str_contains($x['html'], 'aw-zusatz') === $fehlt && (!$fehlt || str_contains($x['html'], LINK)), "$wo, $s: Hinweis " . ($fehlt ? 'fehlt' : 'zu viel'));
} };
$alle('Bayern ohne Pakete', true); check(Pakete::fehlt('BY', 'hausarzt') === ['kv', 'hzv'] && Einst::vertraege() === [] && !Regelwerk::mitHzv(), 'Bayern: KV und HZV fehlen');
$x = anfrage('/ziffern', null, 'ansehen,betraege')['html']; check(str_contains($x, 'aw-zusatz') && !str_contains($x, LINK) && str_contains($x, 'ein Admin'), 'ohne Adminrecht kein Link, sondern der Weg'); check(str_contains($x, '03230'), 'EBM bleibt');
$n = array_column(Patienten::paket('2026-4')['regeln'], 'kennung'); check(count($n) > 50 && !preg_grep('/^hzv-/', $n), 'Bundesregeln laufen allein');
praxis('BW', 'Baden-Württemberg'); $alle('Baden-Württemberg ohne Pakete', true); check(Pakete::fehlt('BW', 'hausarzt') === ['hzv'] && Pakete::reihe('kv', 'hausarzt', 'BW') !== [], 'Baden-Württemberg: nur die HZV fehlt');
praxis('MV', 'Mecklenburg-Vorpommern'); $alle('Mecklenburg-Vorpommern', false); check(Pakete::fehlt('MV', 'hausarzt') === [], 'für Mecklenburg-Vorpommern gibt es keine Zusatzinhalte');

// ---- Bestand: dieselbe Prüfung, keine Unterschrift nötig
praxis(); $satz($da); $f = null; Pakete::alle($f); check($f === [], 'erfundener Satz gilt: ' . json_encode($f, JSON_UNESCAPED_UNICODE));
check(Pakete::fehlt('BY', 'hausarzt') === [] && Pakete::vertraege('BY', 'hausarzt') === ['AOK_BY_HZV' => 'AOK Bayern (Beispiel)', 'TK_HZV' => 'Techniker Krankenkasse (Beispiel)'], 'zwei Verträge: ' . json_encode(Pakete::vertraege('BY', 'hausarzt'), JSON_UNESCAPED_UNICODE));
$alle('Bayern mit Bestand', false); check(str_contains(anfrage('/einstellungen')['html'], 'früheren Version'), 'Herkunft in den Einstellungen');
$h = "$da/hzv/BY/TK_HZV/hausarzt/2026-4.json"; $echt = (string)file_get_contents($h); file_put_contents($h, str_replace('"einheit": "€"', '"einheit": 5', str_replace('"kurz"', '"kurzx"', $echt))); $satz($da); Pakete::$bestand = "$da/."; $f = null; Pakete::alle($f);
check(preg_grep('/^bestand: /', array_keys($f)) !== [] && !isset(Pakete::vertraege('BY', 'hausarzt')['TK_HZV']) && isset(Pakete::vertraege('BY', 'hausarzt')['AOK_BY_HZV']), 'Fehler im Bestand: nur dieser Vertrag fällt weg: ' . json_encode($f, JSON_UNESCAPED_UNICODE)); file_put_contents($h, $echt);

// ---- Geladenes geht vor, aber nur mit Unterschrift und neuerer Fassung
$paar = sodium_crypto_sign_keypair(); $vorher = Pakete::$schluessel; Pakete::$schluessel = [base64_encode(sodium_crypto_sign_publickey($paar))]; $n = 0;
$lade = static function (int $fassung, bool $unterschrift) use ($dir, $echt, $paar, &$n, $da): array {
    $o = "$dir/geladen/hzv/BY/TK_HZV/hausarzt"; if (!is_dir($o)) mkdir($o, 0700, true); $t = (string)json_encode(['fassung' => $fassung, 'name' => 'TK, geladen'] + json_decode($echt, true)); file_put_contents("$o/2026-4.json", $t); @unlink("$o/2026-4.json.sig");
    if ($unterschrift) file_put_contents("$o/2026-4.json.sig", base64_encode(sodium_crypto_sign_detached($t, sodium_crypto_sign_secretkey($paar))));
    Pakete::$bestand = $da . str_repeat('/.', ++$n + 1); $d = Pakete::reihe('hzv', 'hausarzt', 'BY', 'TK_HZV')[0] ?? []; return [$d['name'] ?? '', $d['woher'] ?? '']; };
check($lade(2, false) === ['Techniker Krankenkasse (Beispiel)', 'bestand'], 'ohne Unterschrift: Bestand'); check($lade(2, true) === ['TK, geladen', 'geladen'], 'unterschrieben und neuer: geladen'); check($lade(1, true)[1] === 'geladen', 'gleiche Fassung: die unterschriebene geht vor');
foreach (['', '.sig'] as $e) @unlink("$dir/geladen/hzv/BY/TK_HZV/hausarzt/2026-4.json$e"); Pakete::$schluessel = $vorher; $satz($da);

// ---- Regeln: je Vertrag nur die eigene Ziffer
Patienten::rechnen($k); $q = '2026-4';
$fragen = static fn(string $nr): array => array_values(preg_grep('/^hzv-beispiel/', array_column(Patienten::treffer($k, $q)[(string)Patienten::zurNummer($k, $nr)]['offen'] ?? [], 'kennung')) ?: []);
check([$fragen('61522'), $fragen('61815'), $fragen('61931'), $fragen('61377'), $fragen('61204')] === [['hzv-beispiel-aok'], [], ['hzv-beispiel-tk'], [], []], 'je Vertrag die eigene Ziffer: ' . json_encode([$fragen('61522'), $fragen('61815'), $fragen('61931'), $fragen('61377'), $fragen('61204')]));
$seite = anfrage('/patienten?p=' . Patienten::zurNummer($k, '61522'))['html']; check(str_contains($seite, 'Beispiel AOK: Fehlt die 0003?') && !str_contains($seite, 'Beispiel TK'), 'Frage auf der Seite des Patienten');
check(str_contains(anfrage('/patienten/suche?z=0003')['html'], '0003'), 'Ziffernsuche');

// ---- Ziffernkranz: Pauschale, eigene Ziffer, KV
$x = Nachmelden::kranz('AOK_BY_HZV', $q, ['95001', '95002', '95099', '95555']); check($x['kv'] === ['95099'] && $x['fremd'] === ['95555'] && str_contains($x['text'], '9011'), 'Kranz: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
check(Nachmelden::kranz('EK_BY_HZV', $q, ['95001'])['text'] === '', 'unbekannter Vertrag: nichts erraten');

// ---- Fenster am PC
$z = static fn(string $f, string $w): string => sprintf('%03d', strlen($w) + 9) . "$f$w\r\n"; $pc = str_repeat('a', 16);
$ruf = static fn(string $nr): ?array => Fenster::antwort($k, $pc, ['PRAXISHERZ_ARBEITSPLATZ' => rawurlencode((string)json_encode(['id' => $pc, 'fenster' => ['person' => str_repeat('b', 16), 'darf' => true, 'aufgaben' => true, 'hinweise' => '0123456789abcdef', 'angebot' => null]]))], ['art' => 'gdt', 'aktion' => 'auswertung-offen', 'gdt' => base64_encode($z('8000', '6302') . $z('9206', '3') . $z('3000', $nr) . $z('3101', aw_leute()[$nr][1]) . $z('3102', aw_leute()[$nr][0]))])['fenster'];
$t = (string)json_encode($ruf('61522'), JSON_UNESCAPED_UNICODE); check(str_contains($t, 'Fehlt die 0003 (AOK)?') && !str_contains($t, 'I10'), "Fenster: $t"); check(str_contains((string)json_encode($ruf('61931'), JSON_UNESCAPED_UNICODE), 'Fehlt die 9011 (TK)?'), 'Fenster TK');
$satz(''); Patienten::rechnen($k); check(!str_contains($t = (string)json_encode($ruf('61522'), JSON_UNESCAPED_UNICODE), '(AOK)') && $ruf('61522')['patient'] === true, "Fenster ohne Zusatzinhalte: nur Bund: $t");
echo "Auswertung, erfundene Pakete: ok\n";
