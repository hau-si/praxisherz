<?php
declare(strict_types=1);
// Luftlinie und Wegegeldzone: Rechnung, Grenzen, Anzeige, Anschrift zerlegen, Vormerken nur für Angesehenes, Handeintrag, Einstellung nur für Admins, Löschen,
// Dienst mit nachgestellter Adresssuche. Nur erfundene Anschriften.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Bereiche, Entfernung as E, HausbesuchSeite, Verzeichnis, Zeiten, Ziffern};

date_default_timezone_set('Europe/Berlin');
$env = new Env();
$dir = $env->config->dataDir;
Verzeichnis::$ordner = tmpdir(); Verzeichnis::zuruecksetzen();
Bereiche::$wurzel = tmpdir();
Ziffern::$zusatz = [tmpdir()]; hzv_beispiel(Ziffern::$zusatz[0]);          // Zonen der KV und der Hausarztverträge kommen als Zusatzinhalt: hier erfundene

// ---- Rechnen: Vergleich mit der Geodäte (Vincenty) auf WGS84 ----
foreach ([[48.137154, 11.576124, 48.155054, 11.586124, 2124.917], [48.0, 11.5, 48.2, 11.7, 26766.481], [47.6, 12.9, 47.61, 12.95, 3920.613]] as [$a, $b, $c, $d, $soll])
    check(abs(E::luftlinie($a, $b, $c, $d) - $soll) < 0.1, "Luftlinie $soll: " . E::luftlinie($a, $b, $c, $d));
check(E::luftlinie(48.1, 11.5, 48.1, 11.5) === 0.0, 'gleicher Ort');

// ---- Grenzen: die Obergrenze gehört dazu, verglichen wird ungerundet ----
foreach ([[2000, 'Z1', 'bis 2 km', 'A'], [2000.4, 'Z1', 'über 2 bis 5 km', 'A'], [2500, 'Z1', 'über 2 bis 5 km', 'A'], [2501, 'Z2', 'über 2 bis 5 km', 'A'], [4001, 'Z2', 'über 2 bis 5 km', 'B'], [5001, 'Z2', 'über 5 bis 10 km', 'B'],
    [5501, 'Z3', 'über 5 bis 10 km', 'B'], [10000, 'Z3', 'über 5 bis 10 km', 'C'], [10001, 'Z3', 'über 10 bis 25 km', 'C'], [14001, 'Z3', 'über 10 bis 25 km', 'D (Beispiel: C)'], [25000, 'Z3', 'über 10 bis 25 km', 'D (Beispiel: C)'], [25001, 'Z3', 'über 25 km (Reiseentschädigung nach § 9)', 'D (Beispiel: C)']] as [$m, $kvb, $goae, $hzv])
    check(E::text($m, '') === "KVB Zone $kvb" && E::text($m, 'gesetzlich') === "KVB Zone $kvb" && E::text($m, 'privat') === "GOÄ $goae" && E::text($m, 'hzv') === "HZV Zone $hzv", "Stufen bei $m m");
// Die gerundete Zahl widerspricht der Stufe nie
foreach ([[3412, '3,4 km'], [1960, '2,0 km'], [2000, '2,0 km'], [2000.4, 'knapp über 2 km'], [2001, '2,001 km'], [2030, '2,03 km'], [4999.6, '5,0 km'], [5001, '5,001 km'], [5060, '5,1 km'], [25000.1, 'knapp über 25 km']] as [$m, $soll])
    check(E::km($m) === $soll, "$m m: " . E::km($m));

// Dicht an der Grenze: nur an einer, die für diese Versicherung gilt
$f = static fn(float $m, array $mehr = []): array => $mehr + ['stand' => 'ok', 'm' => $m, 'zone' => '', 'wer' => '', 'ungefaehr' => false, 'umzug' => false];
foreach ([[2549, '', true], [2551, '', false], [2451, 'gesetzlich', true], [10010, 'gesetzlich', false], [10010, 'privat', true], [9010, 'hzv', true], [2010, 'hzv', false], [14010, 'privat', false], [14010, 'hzv', true], [24960, 'privat', true]] as [$m, $v, $soll])
    check((E::hinweis($f($m), $v) !== '') === $soll, "Hinweis bei $m m, „{$v}“");
// Ohne Zusatzinhalte: nur die Luftlinie, bei Privat weiter die Stufe der GOÄ; ein früherer Handeintrag bleibt lesbar
[$mit, Ziffern::$zusatz] = [Ziffern::$zusatz, [tmpdir()]]; $nurZone = ['m' => null, 'zone' => 'Z2'] + $f(0);
check(E::anzeige($f(3412), '') === '3,4 km Luftlinie' && E::anzeige($f(3412), 'hzv') === '3,4 km Luftlinie' && E::anzeige($f(3412), 'privat') === '3,4 km Luftlinie · GOÄ über 2 bis 5 km' && E::anzeige($nurZone, '') === 'KVB Zone Z2' && E::anzeige($nurZone, 'hzv') === 'HZV: Für die Zone bitte Kilometer eintragen' && E::hinweis($f(2500), '') === '', 'ohne Zusatzinhalte keine Zone');
Ziffern::$zusatz = $mit;
check(E::anzeige($nurZone, 'hzv') === 'HZV Zone A oder höher (dafür bitte Kilometer eintragen)' && E::anzeige(['zone' => 'Z3'] + $nurZone, 'privat') === 'GOÄ über 5,5 km (für die Stufe bitte Kilometer eintragen)', 'nur Zone: ' . E::anzeige(['zone' => 'Z3'] + $nurZone, 'privat'));
check(E::hinweis($f(3000, ['ungefaehr' => true]), '') === 'Lage nur ungefähr' && E::hinweis($f(2001, ['stand' => 'hand']), '') === '', 'ungefähr; von Hand ohne Hinweis');

// ---- Anschrift: nur Straße, Hausnummer, PLZ und Ort; Namen und Zusätze bleiben weg ----
foreach (["Musterstraße 12 a\n12345 Musterstadt" => ['Musterstraße', '12a', '12345', 'Musterstadt'], "Max Muster\nc/o Frau Beispiel 3\nHauptstr. 3-5\n2. Stock\nD-12345 Bad Muster" => ['Hauptstr.', '3-5', '12345', 'Bad Muster'],
    'Straße des 17. Juni 5, 12345 Musterstadt' => ['Straße des 17. Juni', '5', '12345', 'Musterstadt'], "Weg 7\nZimmer 214\n12345 Musterstadt" => ['Weg', '7', '12345', 'Musterstadt'],
    // Schreibweisen aus dem Alltag
    "Hauptstr.5\n12345 Musterstadt" => ['Hauptstr.', '5', '12345', 'Musterstadt'], 'Weg 12 12345 Musterstadt' => ['Weg', '12', '12345', 'Musterstadt'], 'Weg 12 D 12345 Musterstadt' => ['Weg', '12', '12345', 'Musterstadt'],
    "Zimmermannstr. 5\n12345 Musterstadt" => ['Zimmermannstr.', '5', '12345', 'Musterstadt'], "Stockacher Str. 5\n12345 Musterstadt" => ['Stockacher Str.', '5', '12345', 'Musterstadt'], "Frau-Holle-Weg 3\n12345 Musterstadt" => ['Frau-Holle-Weg', '3', '12345', 'Musterstadt'],
    "Weg 5 1/2\n12345 Musterstadt" => ['Weg', '5 1/2', '12345', 'Musterstadt'], "Weg 5½\n12345 Musterstadt" => ['Weg', '5 1/2', '12345', 'Musterstadt'], "Weg 3 – 5\n12345 Musterstadt" => ['Weg', '3-5', '12345', 'Musterstadt'], "Beispiel Nr. 7\n12345 Musterstadt" => ['Beispiel', '7', '12345', 'Musterstadt'],
    // Stockwerk, Heim und Namen gehen nie hinaus
    "Weg 4\nOG 2\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4 OG 2\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4 / 2. OG\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4 (Hinterhaus)\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'],
    "Weg 4 c/o Muster\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4 bei Muster 2\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4\nbei Muster\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Weg 4\nSeniorenheim Beispiel, Zi. 12\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'],
    "Weg 4 Max Muster\n12345 Musterstadt" => ['Weg', '4', '12345', 'Musterstadt'], "Max Muster 3\nAm Bach\n12345 Musterstadt" => null, "Max Muster 1940\n12345 Musterstadt" => null, "Weg 12 5\n12345 Musterstadt" => null,
    // Ausland
    "Weg 12\nA-5020 Anderswo" => null, "Weg 12\n12345 Anderswo\nItalien" => null, "Weg 12\n5020 Anderswo\nÖsterreich" => null,
    "Am Bach\n12345 Musterstadt" => null, '12345 Musterstadt' => null, "Postfach 12\n12345 Musterstadt" => null, "Musterweg 3\n1234 Anderswo" => null] as $a => $soll)
    check(E::teile($a) === $soll, "Anschrift: $a → " . json_encode(E::teile($a), JSON_UNESCAPED_UNICODE));

// ---- Ausgeliefert ausgeschaltet: niemand sieht etwas, nur Admins den Weg dorthin; nichts wird vorgemerkt ----
$heim = Verzeichnis::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest', 'Test');
$pat = static fn(string $nr, string $vor, string $anschrift, array $mehr = []): int => Verzeichnis::speichern(0, ['nummer' => $nr, 'vorname' => $vor, 'nachname' => 'Beispiel', 'geburt' => '01.02.1940', 'anschrift' => $anschrift] + $mehr, 'patient', 'Test');
$eva = $pat('1', 'Eva', "Hauptstr. 5a\n12345 Musterstadt", ['versicherung' => 'privat']);
$udo = $pat('2', 'Udo', "Hauptstraße 5 A, 12345 Musterstadt");
$kai = $pat('3', 'Kai', "Altweg 9\n12345 Musterstadt");
Verzeichnis::heimSetzen($kai, $heim, 0, '12', 'Test');
$ohne = $pat('4', 'Ina', "Musterstadt");

[$cid] = $env->user('carla'); $env->users->setRoles($cid, ['MFA']);
$carla = new Browser($env);
$carla->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
[$anna] = admin_browser($env);
$seite = static fn(Browser $b, int $rid, string $art = ''): string => $b->get("/verwaltung/patienten?{$art}id=$rid")->body;
check(!str_contains($seite($carla, $eva), 'class="ent') && str_contains($carla->last->body, 'id="vz-haupt"'), 'aus: MFA sieht nichts davon');
check(str_contains($seite($anna, $eva), 'Entfernung und Wegegeldzone anzeigen lassen') && !str_contains($anna->last->body, 'ent-form'), 'aus: Admin sieht den Weg zur Einstellung');
check(!is_file("$dir/hausbesuche.sqlite"), 'aus: keine Datei angelegt');

// ---- Einstellung: nur Admins ----
$einst = HausbesuchSeite::PFAD . '?ansicht=einstellungen';
$carla->get($einst);
check(str_contains($carla->last->body, 'id="entfernung"') && !str_contains($carla->last->body, 'value="entfernung"') && str_contains($carla->last->body, 'Einschalten kann es ein Admin'), 'MFA sieht den Stand, aber keinen Schalter');
check($carla->post(HausbesuchSeite::PFAD, ['aktion' => 'entfernung', 'an' => '1'])->status === 403 && !E::an($env->db), 'MFA kann nicht einschalten');
$anna->get($einst);
$teil = (string)strstr((string)strstr($anna->last->body, 'id="entfernung"'), '</section>', true);   // nur diese Karte: Die Menüsuche darf das Wort kennen
check($teil !== '' && str_contains($teil, 'nur Straße, Hausnummer, PLZ und Ort, kein Name') && !str_contains(mb_strtolower($teil), 'anonym') && str_contains($anna->last->body, 'Einfamilienhaus') && str_contains($anna->last->body, 'openstreetmap.org/copyright') && str_contains($anna->last->body, 'Anschrift der Praxis fehlt'), 'Einstellung erklärt sich');
$anna->post(HausbesuchSeite::PFAD, ['aktion' => 'entfernung', 'an' => '1']);
check($anna->last->status === 303 && E::an($env->db), 'eingeschaltet');

$pdo = new PDO("sqlite:$dir/hausbesuche.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$orte = static fn(string $wo = '1=1'): array => $pdo->query("SELECT * FROM orte WHERE $wo ORDER BY schluessel = 'praxis' DESC, seit, rowid")->fetchAll();
// Ohne Lage der Praxis geht keine Anschrift aus dem Verzeichnis hinaus
check(str_contains($seite($carla, $eva), 'Die Lage der Praxis fehlt noch') && $orte() === [], 'erst die Praxis');
$env->db->store('praxis.anschrift', json_encode(['street' => 'Praxisweg 2', 'city' => '12345 Musterstadt', 'contact' => '']));
check(str_contains($seite($carla, $eva), 'wird berechnet') && array_column($orte(), 'schluessel') === ['praxis'] && $orte()[0]['adresse'] === "Praxisweg\t2\t12345\tMusterstadt" && is_file("$dir/entfernung.anstoss"), 'nur die Praxis ist vorgemerkt, der Dienst geweckt');

// ---- Dienst (Python) mit nachgestellter Adresssuche: ein echter Server auf 127.0.0.1, der mitschreibt, was ankommt ----
$antworten = "$dir/antworten.json"; $log = "$dir/anfragen.log";
$dienst = static function (array $antwort) use ($dir, $antworten, $log): string {
    file_put_contents($antworten, json_encode($antwort, JSON_UNESCAPED_UNICODE)); @unlink($log);
    exec('python3 -IB ' . escapeshellarg(__DIR__ . '/entfernung-dienst.py') . ' ' . escapeshellarg($dir) . ' ' . escapeshellarg($antworten) . ' ' . escapeshellarg($log) . ' 2>&1', $aus, $code);
    check($code === 0, 'Dienst: ' . implode("\n", $aus));
    clearstatcache();
    return implode("\n", $aus);
};
$haus = static fn(string $str, string $nr, float $b, float $l, array $mehr = []): array => ['properties' => $mehr + ['countrycode' => 'DE', 'type' => 'house', 'street' => $str, 'housenumber' => $nr, 'postcode' => '12345', 'city' => 'Musterstadt', 'osm_key' => 'building', 'osm_value' => 'yes'],
    'geometry' => ['type' => 'Point', 'coordinates' => [$l, $b]]];
$aus = $dienst(['Praxisweg 2, 12345 Musterstadt' => [$haus('Praxisweg', '2', 48.0, 11.5)]]);
$p = $orte()[0];
check($p['stand'] === 'ok' && $p['gefunden'] === 'Praxisweg 2, 12345 Musterstadt' && !is_file("$dir/entfernung.anstoss") && !str_contains($aus, 'Praxisweg') && !str_contains($aus, '48'), 'Praxis gefunden, Ausgabe ohne Anschrift: ' . $aus);
check(str_contains($anna->get($einst)->body, 'Praxisweg 2, 12345 Musterstadt') && str_contains($anna->last->body, 'Auf der Karte prüfen'), 'gefundene Anschrift zum Prüfen');

check(str_contains($seite($carla, $eva), 'data-ent-warten') && str_contains($seite($carla, $udo), 'data-ent-warten') && count($orte("stand = 'wartet'")) === 1, 'gleiche Anschrift in anderer Schreibweise: eine Zeile');
$seite($carla, $kai);
check(str_contains($seite($carla, $ohne), 'Dafür braucht es Straße mit Hausnummer') && count($orte()) === 3, 'ungenau: nichts vorgemerkt');
// „1-3“ und „13“ sind verschiedene Häuser
$pw = new ReflectionMethod(E::class, 'schluessel'); $ent = new E($env->db, $pdo, $dir);
$key = static fn(string $a): string => $pw->invoke($ent, "$a\n12345 Musterstadt");
check($key('Weg 1-3') !== $key('Weg 13') && $key('Weg 12/1') !== $key('Weg 121') && $key('Weg 5 1/2') !== $key('Weg 51/2') && $key('Weg 3 - 5') === $key('Weg 3–5') && $key('Müllerstraße 12 A') === $key('Muellerstr.12a'), 'Prüfwert der Hausnummer');
check(array_column($orte("stand = 'wartet'"), 'adresse') === ["Hauptstr.\t5a\t12345\tMusterstadt", "Parkweg\t1\t12345\tMusterstadt"], 'Heimpatient: Anschrift des Heims, nicht die eigene');
// Dienst nicht erreichbar: später noch einmal, keine Fehlermeldung
$dienst(['status' => 503]);
check(count(file($log)) === 1 && (int)$orte("stand = 'wartet'")[0]['versuche'] === 1 && str_contains($seite($carla, $eva), 'wird später ergänzt') && !str_contains($carla->last->body, 'class="error"'), 'überlastet: nach der ersten Anfrage Schluss');
$dienst([]);
check(!is_file($log), 'in der Pause fragt der Dienst nicht');
$pdo->exec('UPDATE orte SET gefragt = 0');
$dienst(['Hauptstr. 5a, 12345 Musterstadt' => [$haus('Hauptstraße', '5 a', 48.03, 11.5)], 'Parkweg 1, 12345 Musterstadt' => [$haus('Parkweg', '1', 48.0, 11.57, ['osm_key' => 'place', 'osm_value' => 'house_number'])]]);
$l = array_map(static fn(string $z): array => json_decode($z, true), file($log));
check(count($l) === 2, 'je Anschrift eine Anfrage');
foreach ($l as $x) {
    parse_str((string)parse_url($x['pfad'], PHP_URL_QUERY), $q);
    check(parse_url($x['pfad'], PHP_URL_PATH) === '/api/' && array_keys($q) === ['q', 'lang', 'limit', 'layer'] && preg_match('/^(Hauptstr\. 5a|Parkweg 1), 12345 Musterstadt$/D', $q['q']), 'hinaus geht nur die Anschrift: ' . $x['pfad']);
    $k = array_change_key_case($x['kopf']); ksort($k);
    check(array_keys($k) === ['accept', 'accept-encoding', 'connection', 'host', 'user-agent'] && $k['user-agent'] === 'Adresssuche/1.0', 'Kopfzeilen verraten nichts: ' . json_encode($k));
}
check(array_filter($orte("schluessel <> 'praxis'"), static fn(array $z): bool => $z['adresse'] !== '' || $z['gefunden'] !== '') === [], 'nach der Antwort steht keine Anschrift mehr in der Tabelle');
check(str_contains($seite($carla, $eva), '<strong>3,3 km Luftlinie · GOÄ über 2 bis 5 km</strong>') && str_contains($seite($carla, $udo), '<strong>3,3 km Luftlinie · KVB Zone Z2</strong>'), 'Zeile nach Versicherung');
check(str_contains($seite($carla, $kai), '5,2 km Luftlinie · KVB Zone Z2') && str_contains($carla->last->body, 'Lage nur ungefähr – bitte prüfen'), 'geschätzte Hausnummer: bitte prüfen');
check(str_contains($seite($carla, $heim, 'art=fest&'), '5,2 km Luftlinie · KVB Zone Z2'), 'am Heim');
$dienst([]);
check(!is_file($log), 'jede Anschrift nur einmal');
// Viele Seiten zugleich: Eine hat die Zeile noch ohne Antwort gelesen und merkt erst danach vor
$vor = new ReflectionMethod(E::class, 'vormerken');
foreach (["Hauptstr. 5a\n12345 Musterstadt" => "orte.stand = 'offen'"] as $a => $wenn) $vor->invoke($ent, $pw->invoke($ent, $a), E::teile($a), $wenn);
$vor->invoke($ent, 'praxis', E::teile("Praxisweg 2\n12345 Musterstadt"), 'orte.adresse <> excluded.adresse');
check($orte("stand = 'wartet'") === [] && !is_file("$dir/entfernung.anstoss"), 'Antwort bleibt, keine zweite Anfrage');

// ---- Treffer streng prüfen ----
$faelle = [[[], 'nicht'], [[$haus('Teststraße', '8', 48.1, 11.5)], 'nicht'], [[$haus('Testweg', '7', 48.1, 11.5)], 'nicht'], [[$haus('Teststr.', '7', 48.1, 11.5, ['postcode' => '54321'])], 'nicht'],
    [[$haus('Teststr.', '7', 48.1, 11.5, ['countrycode' => 'AT'])], 'nicht'], [[$haus('Teststraße', '7', 48.1, 11.5), $haus('Teststraße', '7', 48.2, 11.5)], 'nicht'], [[$haus('Teststraße', '7', 48.1, 11.5), $haus('Teststraße', '7', 48.2, 11.5, ['city' => 'Nachbarort'])], 'ok'],
    [[$haus('Teststraße', '7', 48.1, 11.5, ['city' => 'Nachbarort'])], 'ungefaehr'], [[$haus('TESTSTRASSE', '7', 48.1, 11.5), 'Unsinn', ['geometry' => null]], 'ok'], [['status' => 400], 'nicht']];
$tim = $pat('5', 'Tim', "Teststraße 7\n12345 Musterstadt");
$seite($carla, $tim);
foreach ($faelle as $i => [$antwort, $soll]) {
    $dienst(isset($antwort['status']) ? $antwort : ['Teststraße 7, 12345 Musterstadt' => $antwort]);
    $z = $pdo->query('SELECT stand FROM orte ORDER BY rowid DESC LIMIT 1')->fetchColumn();
    check($z === $soll, "Treffer $i: $z statt $soll");
    $carla->post('/verwaltung/entfernung', ['aktion' => 'neu', 'von' => "r$tim"]);
}
foreach ([['roh' => '<html>'], ['roh' => '{"features": 3}'], ['roh' => str_repeat('x', 300000)], ['status' => 302, 'ziel' => '/api/?q=x']] as $i => $kaputt) {
    $pdo->exec('UPDATE orte SET gefragt = 0');
    $dienst($kaputt);
    check(count(file($log)) === 1 && $orte("stand = 'wartet'") !== [], "unbrauchbare Antwort $i: später noch einmal, keine Weiterleitung");
}

// ---- Von Hand: geht vor, ist erkennbar, gilt für die Anschrift; danach geht sie nicht mehr hinaus ----
$carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$tim", 'km' => '2,001', 'zone' => '']);
check($carla->last->status === 303 && $carla->last->header('Location') === "/verwaltung/patienten?id=$tim" && $orte("stand = 'wartet'") === [], 'Handeintrag');
check(str_contains($seite($carla, $tim), '2,001 km Luftlinie · KVB Zone Z1') && str_contains($carla->last->body, 'von Hand</span>') && str_contains($carla->last->body, 'eingetragen von '), 'als Handeintrag erkennbar');
$carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva", 'zone' => 'Z1']);
check(str_contains($seite($carla, $eva), '<strong>GOÄ: Für die Stufe bitte Kilometer eintragen</strong>') && str_contains($seite($carla, $udo), '<strong>KVB Zone Z1</strong>'), 'nur Zone; gilt für beide an dieser Anschrift');
foreach ([['km' => 'weit'], ['zone' => 'Z9'], [], ['km' => '-3'], ['km' => '501'], ['km' => '1,9', 'zone' => 'Z3'], ['km' => '3<b>']] as $x) { $carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva"] + $x); check(str_contains($carla->follow()->body, 'class="error"') && str_contains($carla->last->body, 'GOÄ: Für die Stufe'), 'falsche Eingabe ändert nichts: ' . json_encode($x)); }
$carla->post('/verwaltung/entfernung', ['aktion' => 'weg', 'von' => "r$eva"]);
check(str_contains($seite($carla, $eva), '3,3 km Luftlinie · GOÄ über 2 bis 5 km'), 'Handeintrag entfernt: wieder berechnet, ohne neue Anfrage');
$carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva", 'km' => '2 km', 'zone' => 'Z1']);
check(str_contains($seite($carla, $eva), '2,0 km Luftlinie · GOÄ bis 2 km') && str_contains($carla->last->body, 'value="2"'), 'mit „km“ dahinter, passende Zone dazu');
$carla->post('/verwaltung/entfernung', ['aktion' => 'weg', 'von' => "r$eva"]);
check($carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva", 'km' => '1', 'csrf' => 'falsch'])->status === 403 && str_contains($seite($carla, $eva), '3,3 km'), 'ohne gültige Marke nichts');
[$did] = $env->user('dora');
$dora = new Browser($env); $dora->post('/anmelden', ['login' => 'dora', 'password' => 'Wiesen-Blume-Fahrrad-7']);
check($dora->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva", 'km' => '1'])->status === 403 && $dora->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => 'b1', 'km' => '1'])->status === 403 && str_contains($seite($carla, $eva), '3,3 km'), 'ohne Recht nichts');
// Seite im Hintergrund nachladen nimmt der sichtbaren die Meldung nicht weg
$carla->post('/verwaltung/entfernung', ['aktion' => 'weg', 'von' => "r$eva"]);
$carla->get("/verwaltung/patienten?id=$eva", ['x-praxisherz-hintergrund' => '1']);
check(!str_contains($carla->last->body, 'Handeintrag entfernt') && str_contains($seite($carla, $eva), 'Handeintrag entfernt'), 'Meldung bleibt für die sichtbare Seite');
check($carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => 'x1', 'km' => '1'])->status === 400 && $carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => 'r999999', 'km' => '1'])->status === 404, 'nur zu einem Eintrag');
check((new Browser($env))->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$eva", 'km' => '1'])->status !== 200 && str_contains($seite($carla, $eva), '3,3 km'), 'ohne Anmeldung nichts');

// ---- Hausbesuch ----
$carla->post(HausbesuchSeite::PFAD, ['aktion' => 'neu', 'rid' => (string)$udo, 'wert' => 'heute', 'grund' => 'Verband']);
$ort = (string)$carla->last->header('Location'); preg_match('/id=(\d+)/', $ort, $m);
check(str_contains($carla->get($ort)->body, '3,3 km Luftlinie · KVB Zone Z2') && str_contains($carla->last->body, 'name="von" value="b' . $m[1] . '"'), 'Zeile am Hausbesuch');
$carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => 'b' . $m[1], 'km' => '4.9']);
check($carla->last->header('Location') === HausbesuchSeite::PFAD . '?id=' . $m[1] && str_contains($carla->follow()->body, '4,9 km Luftlinie'), 'Handeintrag am Hausbesuch');

// ---- Lage der Praxis: neue Anschrift wird neu gefragt, von Hand geht vor ----
$env->db->store('praxis.anschrift', json_encode(['street' => 'Neuer Weg 8', 'city' => '12345 Musterstadt', 'contact' => '']));
check(str_contains($seite($carla, $kai), 'wird berechnet') && $orte("schluessel = 'praxis'")[0]['stand'] === 'wartet', 'Praxis umgezogen');
check(str_contains($seite($carla, $tim), '2,001 km') && str_contains($carla->last->body, 'andere Praxisanschrift als beim Eintragen – bitte prüfen'), 'Handeintrag von vor dem Umzug: bitte prüfen');
$carla->post('/verwaltung/entfernung', ['aktion' => 'hand', 'von' => "r$tim", 'km' => '2,001']);
check(!str_contains($seite($carla, $tim), 'bitte prüfen'), 'neu bestätigt');
$anna->post(HausbesuchSeite::PFAD, ['aktion' => 'entfernung', 'an' => '1', 'breite' => '48', 'laenge' => '11,5']);
check($anna->last->status === 422 && str_contains($anna->last->body, 'Breite: bitte als Zahl') && str_contains($anna->last->body, 'value="11,5"'), 'zu grobe Angabe: Meldung, Eingabe bleibt');
$anna->post(HausbesuchSeite::PFAD, ['aktion' => 'entfernung', 'an' => '1', 'breite' => '48,000', 'laenge' => '11.570']);
check(str_contains($seite($carla, $kai), '0,0 km Luftlinie · KVB Zone Z1'), 'Lage von Hand');
$env->db->store('praxis.anschrift', json_encode(['street' => 'Praxisweg 2', 'city' => '12345 Musterstadt', 'contact' => '']));
$seite($carla, $kai);
check($orte("schluessel = 'praxis'")[0]['adresse'] === "Praxisweg\t2\t12345\tMusterstadt", 'andere Anschrift: die alte Lage von Hand gilt nicht mehr');
$pdo->exec('UPDATE orte SET gefragt = 0');
$dienst(['Praxisweg 2, 12345 Musterstadt' => [$haus('Praxisweg', '2', 48.0, 11.5)]]);

// ---- Neue Anschrift, Ausschalten, Löschen ----
Verzeichnis::speichern($udo, ['nummer' => '2', 'vorname' => 'Udo', 'nachname' => 'Beispiel', 'geburt' => '01.02.1940', 'anschrift' => "Neubau 1\n12345 Musterstadt"], 'patient', 'Test');
check(str_contains($seite($carla, $udo), 'wird berechnet'), 'umgezogen: neu fragen');
$anna->post(HausbesuchSeite::PFAD, ['aktion' => 'entfernung']);
$dienst([]);
check(!E::an($env->db) && !is_file($log) && $orte("stand = 'wartet'") === [], 'ausgeschaltet: nichts Wartendes geht mehr hinaus');
check(str_contains($seite($carla, $kai), '5,2 km Luftlinie') && !str_contains($seite($carla, $udo), 'class="ent'), 'ausgeschaltet: Gemerktes bleibt sichtbar, sonst nichts');
$vorher = count($orte());
Verzeichnis::entfernen($tim, 'Test');
(new Praxisherz\Core\Hausbesuche($env->db, new Zeiten($env->db), $dir))->aufraeumen();
check(count($orte()) === $vorher - 1 && str_contains($seite($carla, $kai), '5,2 km Luftlinie'), 'Patient gelöscht: Lage und Handeintrag seiner Anschrift auch');
(new Praxisherz\Core\Hausbesuche($env->db, new Zeiten($env->db), $dir))->leeren();
check(array_column($orte(), 'schluessel') === ['praxis'], 'alle Patienten gelöscht');

// ---- Datei von Basis 0.22.0-beta.492 (Fassung 1): wird beim Öffnen ergänzt, Besuche bleiben; der Dienst rührt die alte Fassung nicht an ----
$alt = tmpdir();
$q = new PDO("sqlite:$alt/hausbesuche.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ($pdo->query("SELECT sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' AND tbl_name NOT IN ('orte', 'angaben', 'heime', 'stockwerke', 'ziffern', 'merker')")->fetchAll(PDO::FETCH_COLUMN) as $sql) $q->exec($sql);
foreach (['bestellt', 'besucht', 'von'] as $spalte) $q->exec("ALTER TABLE besuche DROP COLUMN $spalte");
$q->exec("INSERT INTO besuche (rid, grund, erstellt, geaendert) VALUES ($eva, 'Verband', 1, 1)"); $q->exec('PRAGMA user_version = 1');
exec('python3 -IBc ' . escapeshellarg('import sys; from pathlib import Path; sys.path.insert(0, "' . dirname(__DIR__, 2) . '/core/lib"); from praxisherz import entfernung; print(entfernung.lauf(Path(sys.argv[1])))') . ' ' . escapeshellarg($alt), $aus2);
check($aus2 === ['(0, True)'], 'alte Fassung: ' . implode($aus2));
$h2 = new Praxisherz\Core\Hausbesuche($env->db, new Zeiten($env->db), $alt);
check((int)$q->query('PRAGMA user_version')->fetchColumn() === (int)$pdo->query('PRAGMA user_version')->fetchColumn() && $q->query('SELECT grund FROM besuche')->fetchColumn() === 'Verband' && $q->query('SELECT COUNT(*) FROM orte')->fetchColumn() == 0 && $h2->entfernung()->fuer("Weg 1\n12345 Musterstadt")['stand'] === 'aus', 'umgestellt, weiter ausgeschaltet');

// ---- Nichts davon im Protokoll ----
$audit = (string)file_get_contents($env->audit->path());
check(!preg_match('/Hauptstr|Weg |Parkweg|Teststra|Praxisweg|48\.0/', $audit) && str_contains($audit, 'entfernung-einstellung'), 'Protokoll ohne Anschrift und Lage');
echo "Entfernung: ok\n";
