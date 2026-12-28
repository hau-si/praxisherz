<?php
declare(strict_types=1);
// Kasten „Lesen“ (T2medLesen): ein Knopf für alle Lieferungen. Ein zweiter Klick löst nie ein zweites Lesen aus, auch nicht gleichzeitig aus zwei Prozessen; ohne Antwort wird der Knopf wieder frei;
// eine gescheiterte Lieferung hält die anderen nicht auf; ältere Agents; Recht und Marke. Nur erfundene Daten.
require __DIR__ . '/verbindungen_hilfe.php';
require __DIR__ . '/browser.php';

use Praxisherz\Core\{Arbeitsplaetze, Auth, Bereiche, Config, Database, Modules, Request, Response, SicherungsWeg, Starter, T2medDatensicherung, T2medLesen, T2medLieferstand, Users, VerzeichnisAbgleich, Web};

$kasten = static function (Database $db): T2medLesen {
    $w = []; foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) $w[$a] = new SicherungsWeg($db, $a);
    return new T2medLesen($db, new T2medLieferstand($db, '/auswertung'), $w, array_column((new Arbeitsplaetze($db))->liste(), null, 'id'), (new T2medDatensicherung($db))->bericht(...));
};
// Zweiter Prozess für die gleichzeitigen Klicks: wartet auf den Startschuss, klickt einmal
if (($argv[1] ?? '') === 'klick') {
    Bereiche::$wurzel = $argv[3]; $db = new Database($argv[2]); $l = $kasten($db);
    while (microtime(true) < (float)$argv[4]) usleep(200);
    echo json_encode($l->bitte('')['neu']); exit(0);
}

[$env, $con] = con_env();
$mods = array_values($env->modules->all()); $v = $env->modules->all()['kasse'];
$v['module'] = ['id' => 'auswertung', 'name' => 'Auswertung'] + $v['module']; $v['web'] = ['path' => '/auswertung', 'agent' => true] + $v['web'];
$v['rights'] = array_map(static fn(string $r): array => ['id' => $r, 'label' => $r], ['ansehen', 'einlesen', 'patienten']); $mods[] = $v;
$env->modules = Modules::fromArray($mods); $env->users = new Users($env->db, $env->secrets, $env->modules);
Bereiche::$wurzel = $env->dir . '/spool'; mkdir(Bereiche::$wurzel . '/auswertung', 0700, true);
$st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $env->dir . '/server.crt');
[$b] = admin_browser($env);
$web = static fn(string $ip): Web => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $ip), $env->passkeys, $env->modules, $env->audit, static fn(string $u) => '<svg/>', null, null, $con, null, null, null, null, null, null, $st);
$b->web = static fn(): Web => $web($b->ip);
Web::$clientDist = $env->dir . '/dist'; mkdir(Web::$clientDist); file_put_contents(Web::$clientDist . '/VERSION', "2.33.0\n"); file_put_contents(Web::$clientDist . '/SHA256SUMS', '');
$agent = static fn(string $pfad, array $json, string $token, ?string $zert = null): Response => $web('192.0.2.50')->handle(new Request('POST', $pfad, [], [], [], ['host' => 'praxisherz.example.org' . ($zert === null ? '' : ':8444'), 'authorization' => 'Bearer ' . $token], '192.0.2.50', (string)json_encode($json), $zert));
(new Arbeitsplaetze($env->db))->annahme(true);
exec('openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -keyout ' . escapeshellarg("$env->dir/a.key") . ' -out ' . escapeshellarg("$env->dir/a.crt") . ' -subj /CN=Praxisherz-Agent -days 2 2>/dev/null');
$pc = json_decode($agent('/agent/anmelden', ['rechner' => 'T2MED-SERVER', 'system' => 'windows'], $st->key())->body, true); $zert = rawurlencode((string)file_get_contents("$env->dir/a.crt")); $agent('/agent/zertifikat', [], $pc['token'], $zert);
$gilt = ['stand' => 'gilt', 'fehler' => '', 'programm' => '', 'ordner' => 'E:\\Beispiel', 'werkzeug' => 'E:\\Beispiel\\pg_restore.exe', 'zeiten' => [date('H:i', time() + 6 * 3600)], 'seit' => time() - 9000, 'zahl' => 3, 'neueste' => time() - 3600];
$neu = $gilt + ['erlaubt' => ['summen', 'verzeichnis', 'hinweise', 'rechnungen']];
/** Eine Abfrage des Agents. @return array<string,string> Lieferung → Marke */
$holen = static function (?array $bericht = null, string $version = '2.33.0') use ($agent, &$pc, $zert): array {
    $x = json_decode($agent('/agent/abholen', ['version' => $version] + ($bericht === null ? [] : ['datensicherung' => $bericht]), $pc['token'], $zert)->body, true);
    return array_filter(array_map(static fn(string $n): string => $x[$n]['marke'] ?? '', array_combine($a = ['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'], $a)));
};
$seite = static fn(): string => $b->get('/verwaltung/t2med?reiter=auswertung')->body;
$json = static fn(): array => json_decode($b->get('/verwaltung/t2med/stand')->body, true);
$klick = static fn(string $art = ''): Response => $b->post('/verwaltung/t2med/lesen', ['aktion' => 'lesen', 'art' => $art]);
$setzen = static function (string $art, array $x) use ($env): void { $env->db->store($art . '.sicherung', (string)json_encode($x + json_decode($env->db->setting($art . '.sicherung'), true))); };
$frueher = static function (int $s) use ($setzen): void { foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) $setzen($a, ['lesen' => time() - $s, 'gestellt' => time() - $s]); };
/** Antwort des Moduls bzw. des Verzeichnisses zur jetzigen Marke. @param array<string,string> $gruende */
$antwort = static function (array $gruende = []) use ($env): void {
    $d = ['format' => 1];
    foreach (['auswertung' => 'summen', 'hinweise' => 'hinweise', 'rechnungen' => 'rechnungen'] as $a => $l) { $x = ['zeit' => time() - 2, 'marke' => (new SicherungsWeg($env->db, $a))->conf()['marke']]; $d[$l] = isset($gruende[$a]) ? ['fehler' => $x + ['grund' => $gruende[$a]]] : ['zuletzt' => $x + ['stand' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600), 'zahl' => 12]]; }
    file_put_contents(Bereiche::ordner('auswertung') . '/' . T2medLieferstand::DATEI, json_encode($d));
    $env->db->store(VerzeichnisAbgleich::KEY . 'letzte', (string)json_encode(['zeit' => time() - 2, 'marke' => (new SicherungsWeg($env->db, 'verzeichnis'))->conf()['marke'], 'stand' => '', 'wer' => 'anna', 'zahlen' => ['zeilen' => 40, 'neu' => 0, 'geaendert' => 0, 'mehr' => 0, 'lebt' => 0]]));
};
/** Als wäre nie etwas angekommen */
$still = static function () use ($env): void { file_put_contents(Bereiche::ordner('auswertung') . '/' . T2medLieferstand::DATEI, '{"format":1}'); $env->db->store(VerzeichnisAbgleich::KEY . 'letzte', 'null'); };

// ---- Nichts eingeschaltet: kein Kasten
check(!str_contains($h = $seite(), 'data-t2-lesen') && substr_count($h, 'klappkarte') === 3 && preg_match('#<section class="card"><h2>(?:<svg.*?</svg>)?Zahlen aus T2med#s', $h) === 1 && $klick()->status === 422, 'nichts eingeschaltet');
$wort = (new SicherungsWeg($env->db, 'hinweise'))->wortlaut();
foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) check($b->post('/verwaltung/t2med/' . $a, ['aktion' => 'an', 'gelesen' => '1', 'pc' => $pc['id'], 'wortlaut' => $wort])->status === 303, "$a eingeschaltet");
$x = $holen($neu); $h = $seite();
check(count($x) === 4 && substr_count($h, 'data-t2-stand=') === 4 && substr_count($h, 'data-t2-marke=') === 4 && substr_count($h, 'data-t2-knopf="alles" disabled') === 1 && substr_count($h, 'nur diesen Bereich') === 4 && str_contains($h, 'zwischen 21 und 5 Uhr'), 'vier Zeilen, gleich nach dem Einschalten gesperrt');
check(strpos($h, 'data-t2-lesen') < strpos($h, 'id="zahlen"') && substr_count($h, 'id="lesen"') === 1, 'steht oben');
// Eingerichtetes ist zugeklappt, was fehlt (hier die Zuordnung) steht offen; der Kasten „Lesen“ immer
$zu = static function (string $h): array { preg_match_all('#<details class="card klappkarte"><summary><h2>(?:<svg.*?</svg>)?([^<]*)#s', $h, $m); return array_map(trim(...), $m[1]); };
check($zu($h) === ['Zahlen aus T2med', 'Patientenverzeichnis', 'Hinweise je Patient', 'Bezahlte Rechnungen'] && preg_match('#<section class="card"><h2>(?:<svg.*?</svg>)?Lesen#s', $h) === 1 && str_contains($h, '</summary><span id="zahlen">'), 'zugeklappt: ' . json_encode($zu($h), JSON_UNESCAPED_UNICODE));
check($zu($b->post('/verwaltung/t2med/hinweise', ['aktion' => 'gibtsnicht'])->body) === [], 'nach einer Fehlermeldung steht alles offen');

// ---- Gesperrt, solange es läuft
check($klick()->status === 303 && $holen($neu) === $x && str_contains($seite(), 'Es läuft schon'), 'zweiter Klick: derselbe Auftrag, dazu ein Satz');
$antwort(); check(!str_contains($seite(), ' disabled><') && $json()['knopf'] === ['alles' => '', 'auswertung' => '', 'verzeichnis' => '', 'hinweise' => '', 'rechnungen' => ''], 'fertig: wieder frei');
$frueher(100); $antwort(); $r = $klick(); $y = $holen($neu); check($r->header('Location') === T2medLesen::HIER && count(array_diff_assoc($y, $x)) === 4, 'alle vier mit einem Klick');
foreach (['', 'hinweise'] as $a) $klick($a); check($holen($neu) === $y, 'wartet: nichts Neues, auch nicht einzeln');
$holen(['liest' => ['rechnungen' => time() - 3]] + $neu); $d = $json();
check($d['knopf']['alles'] === 'liest gerade …' && $d['knopf']['rechnungen'] === 'liest gerade …' && str_contains($d['stand']['hinweise'], 'Kommt danach dran. Gerade liest der T2med-Server „Bezahlte Rechnungen“') && $d['marke']['rechnungen'] === ['warn', 'liest gerade'], 'nacheinander: ' . json_encode($d['knopf'], JSON_UNESCAPED_UNICODE));
$antwort(); check($klick('rechnungen')->status === 303 && $holen(['liest' => ['rechnungen' => time() - 3]] + $neu) === $y, 'er liest noch: kein neuer Auftrag, auch wenn schon eine Antwort da ist');
$holen($neu); $klick('rechnungen'); check($holen($neu) === $y && str_contains($seite(), 'Gerade eben wurde schon gelesen'), 'gleich nach der Antwort noch einmal: Doppelklick');
$frueher(100); $antwort(); $klick('rechnungen'); $z = $holen($neu); check(array_keys(array_diff_assoc($z, $y)) === ['rechnungen'] && $json()['knopf']['hinweise'] === '' && $json()['knopf']['alles'] !== '', 'nur ein Bereich: die anderen bleiben frei, der gemeinsame Knopf nicht');
$klick(); check($holen($neu) === $z, 'gemeinsamer Knopf wartet auf den einen');

// ---- Gleichzeitig aus mehreren Prozessen: genau einer zählt
foreach ([1, 2, 3] as $runde) {
    $frueher(100); $antwort(); $vor = $holen($neu); $los = microtime(true) + 0.7; $p = []; $aus = [];
    for ($i = 0; $i < 4; $i++) { $p[$i] = proc_open([PHP_BINARY, __FILE__, 'klick', $env->db->directory, Bereiche::$wurzel, (string)$los], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr); $aus[$i] = $rohr; }
    $sum = []; foreach ($p as $i => $q) { $t = stream_get_contents($aus[$i][1]); $e = stream_get_contents($aus[$i][2]); check(proc_close($q) === 0 && $e === '', "Prozess $i: $e$t"); $sum[] = count(json_decode($t)); }
    sort($sum); check($sum === [0, 0, 0, 4] && count(array_diff_assoc($holen($neu), $vor)) === 4, 'gleichzeitig: ' . json_encode($sum));
}

// ---- Eine scheitert, die anderen sind da
$antwort(['hinweise' => 'aufbau']); $d = $json();
check($d['marke']['hinweise'] === ['err', 'nicht geklappt'] && str_contains($d['stand']['hinweise'], 'Neue Fassung der Zuordnung laden') && $d['marke']['auswertung'][0] === 'ok' && $d['marke']['rechnungen'][0] === 'ok' && $d['marke']['verzeichnis'][0] === 'ok' && $d['knopf']['alles'] === '', 'einer scheitert: ' . json_encode($d['marke']));

// ---- Keine Antwort: nach zehn Minuten wieder frei, mit Grund
$frueher(100); $antwort(); $klick(); $x = $holen($neu); $still(); $frueher(T2medLieferstand::STUMM - 5); check($json()['knopf']['alles'] !== '', 'kurz vor zehn Minuten noch gesperrt');
$frueher(T2medLieferstand::STUMM + 1); $d = $json(); check(array_unique(array_values($d['knopf'])) === [''] && str_contains($d['stand']['hinweise'], 'keine Antwort') && str_contains($d['stand']['hinweise'], 'Bitte noch einmal lesen'), 'nach zehn Minuten frei');
$klick(); $y = $holen($neu); check(count(array_diff_assoc($y, $x)) === 4, 'dann zählt der Klick wieder');
$env->db->query('UPDATE arbeitsplaetze SET zuletzt=?', [time() - 900]); $env->db->fluechtig->verwerfen('platz-'); $d = $json();
if ($d['marke']['hinweise'][1] === 'nicht verbunden') {
    check($d['knopf']['alles'] === 'wartet auf den Server …', 'Agent aus: erst noch gesperrt');
    $frueher(T2medLieferstand::STUMM + 1); check($json()['knopf']['alles'] === '' && str_contains($json()['stand']['hinweise'], 'nicht verbunden'), 'Agent aus: nach zehn Minuten frei, der Grund steht da');
    $klick(); check(str_contains($seite(), 'sobald der T2med-Server wieder verbunden ist'), 'Gemerkt');
} else check(false, 'Rechner gilt noch als verbunden: ' . json_encode($d['marke']));

// ---- Andere Auswahl oder „Einschalten“ auf einer alten Seite, während der Agent liest
$holen($neu); $frueher(100); $antwort(); $klick('verzeichnis'); $x = $holen(['liest' => ['verzeichnis' => time() - 3]] + $neu); $frueher(100); $sw = new SicherungsWeg($env->db, 'verzeichnis');
$sw->neu(); $m = $sw->conf()['marke']; $l = json_decode($env->db->setting(VerzeichnisAbgleich::KEY . 'letzte'), true); $env->db->store(VerzeichnisAbgleich::KEY . 'letzte', (string)json_encode(['zeit' => time(), 'marke' => $x['verzeichnis']] + $l)); $holen($neu);
$klick('verzeichnis'); check($m !== $x['verzeichnis'] && $json()['marke']['verzeichnis'][1] === 'wartet auf den Server' && $sw->conf()['marke'] === $m, 'die Antwort auf die vorige Bitte gibt den Knopf nicht frei: der Agent liest gleich noch einmal');
$antwort(); foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) $setzen($a, ['zeit' => time() - 500]); $vor = $holen($neu); $c = $sw->conf();
foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) $b->post('/verwaltung/t2med/' . $a, ['aktion' => 'an', 'gelesen' => '1', 'pc' => $pc['id'], 'wortlaut' => $wort]);
check($holen($neu) === $vor && $sw->conf() === $c, 'schon eingeschaltet: noch einmal einschalten liest nicht noch einmal');

// ---- T2med sichert: gesperrt mit Grund, aber nicht für immer
$frueher(100); $antwort(); $klick(); $still(); foreach (['auswertung', 'verzeichnis', 'hinweise', 'rechnungen'] as $a) $setzen($a, ['zeit' => time() - 90000]);
foreach ([['haelt' => true] + $neu, ['zeiten' => [date('H:i')]] + $neu] as $bericht) {
    $holen($bericht); $frueher(T2medLieferstand::STUMM + 1); $x = $holen($bericht); $d = $json(); $klick(); check($d['knopf']['alles'] === 'T2med sichert gerade …' && !str_contains($d['stand']['hinweise'], 'Nächster Schritt') && $holen($bericht) === $x, 'T2med sichert: gesperrt');
    $frueher(T2medLieferstand::LANGE + 1); $d = $json(); check($d['knopf']['alles'] === '' && str_contains($d['stand']['hinweise'], 'Nächster Schritt'), 'nach drei Stunden frei, mit nächstem Schritt: ' . $d['stand']['hinweise']);
}
$holen($neu);

// ---- Älterer Agent: meldet nichts über das Lesen; der begonnene Lauf im Modul sperrt trotzdem
$frueher(100); $antwort(); $holen(null, '2.31.0'); $klick('hinweise'); $x = $holen(null, '2.31.0');
file_put_contents(Bereiche::ordner('auswertung') . '/' . T2medLieferstand::DATEI, json_encode(['format' => 1, 'hinweise' => ['lauf' => ['zeit' => time(), 'marke' => $x['hinweise']]]])); $setzen('hinweise', ['zeit' => time() - 5000]);
check($json()['knopf']['hinweise'] === 'liest gerade …', 'älterer Agent liest'); $klick('hinweise'); check($holen(null, '2.31.0') === $x, 'älterer Agent: kein zweites Lesen');

check(!in_array('Hinweise je Patient', $zu($seite()), true), 'Agent zu alt: der Hinweis steht offen');

// ---- Ausschalten während des Lesens
check($b->post('/verwaltung/t2med/hinweise', ['aktion' => 'aus'])->status === 303 && !isset($holen($neu)['hinweise']) && !isset($json()['stand']['hinweise']) && $klick('hinweise')->status === 422, 'ausschalten geht jederzeit');

// ---- Im Modul: Recht, Marke, nur die eigenen Lieferungen
$marke = static fn(Browser $x): string => (string)$x->get('/_auth/auswertung')->header('X-Praxisherz-Csrf');
$neuer = static function (string $name, array $rechte, string $ip) use ($env, $web): Browser { [$id] = $env->user($name); $env->users->setAccess($id, 'auswertung', false, $rechte); $c = new Browser($env, $ip); $c->web = static fn(): Web => $web($ip); $c->post('/anmelden', ['login' => $name, 'password' => 'Wiesen-Blume-Fahrrad-7']); return $c; };
$carla = $neuer('carla', ['ansehen', 'einlesen'], '192.0.2.11'); $dora = $neuer('dora', ['ansehen'], '192.0.2.12'); $emil = $neuer('emil', [], '192.0.2.13');
$teil = static fn(Browser $x, string $q = 'seite=sicherung&html=1'): Response => (static function () use ($x, $q): Response { parse_str($q, $a); return $x->req('GET', '/arbeitsplatz/auswertung-stand?' . $q); })();
$b->post('/verwaltung/t2med/hinweise', ['aktion' => 'an', 'gelesen' => '1', 'pc' => $pc['id'], 'wortlaut' => $wort]); $frueher(100); $antwort(['rechnungen' => 'aufbau']); $holen($neu);
$h = json_decode($teil($carla)->body, true)['html'] ?? ''; check(substr_count($h, 'data-t2-stand=') === 3 && !str_contains($h, 'Patientenverzeichnis') && str_contains($h, 'name="praxisherz-csrf" value="' . $marke($carla) . '"') && !str_contains($h, '<a ') && str_contains($h, '(Admin)'), 'im Modul: drei Bereiche, Wege nur für Admins');
$h = json_decode($teil($dora)->body, true)['html'] ?? ''; check(substr_count($h, 'data-t2-stand=') === 3 && !str_contains($h, '<button'), 'nur ansehen: ohne Knopf');
check($teil($emil)->status === 403 && $carla->get('/verwaltung/t2med/stand')->status === 403 && $carla->post('/verwaltung/t2med/lesen', [])->status === 403, 'ohne Recht nichts');
$h = json_decode($teil($b, 'seite=patienten&html=1')->body, true)['html'] ?? ''; check(substr_count($h, 'data-t2-stand=') === 1 && str_contains($h, 'Jetzt lesen') && !str_contains($h, 'nur diesen Bereich'), 'Seite „Patienten“: ein Bereich, ein Knopf');
$x = $holen($neu); $lesen = static fn(Browser $q, array $p): Response => $q->req('POST', '/arbeitsplatz/auswertung-lesen', $p);
check($lesen($carla, ['praxisherz-csrf' => str_repeat('a', 64)])->status === 403 && $lesen($carla, [])->status === 403 && $lesen($dora, ['praxisherz-csrf' => $marke($dora)])->status === 403 && $holen($neu) === $x, 'fremde Marke, ohne Recht');
$r = $lesen($carla, ['praxisherz-csrf' => $marke($carla), 'seite' => 'sicherung']); $y = $holen($neu); check($r->header('Location') === '/auswertung/sicherung' && array_keys(array_diff_assoc($y, $x)) === ['auswertung', 'hinweise', 'rechnungen'], 'im Modul: seine drei, nie das Patientenverzeichnis');
$lesen($carla, ['praxisherz-csrf' => $marke($carla), 'art' => 'verzeichnis']); $klick(); check($holen($neu) === $y, 'andere Person, andere Seite: derselbe Auftrag');
check($b->req('POST', '/verwaltung/t2med/lesen', ['art' => ''])->status >= 400, 'ohne Marke gegen fremde Seiten');
check(str_contains((string)file_get_contents($env->config->dataDir . '/audit.log'), 't2med-lesen auswertung hinweise rechnungen'), 'festgehalten');

// ---- Uhrzeiten wie im Agent; Abfragen schreiben nichts
$go = (string)file_get_contents(dirname(__DIR__, 2) . '/core/client/starter/sicherung.go'); check(preg_match('/sFensterVon = (\d+)/', $go, $m) && (int)$m[1] === T2medLesen::VON && preg_match('/sFensterBis = (\d+)/', $go, $m) && (int)$m[1] === T2medLesen::BIS, 'Nachtfenster wie im Agent');
$alle = static fn(): array => $env->db->query("SELECT key, value, updated_at FROM settings WHERE key NOT LIKE 'flash:%' ORDER BY key")->fetchAll(); $vor = $alle(); for ($i = 0; $i < 3; $i++) { $json(); $teil($b); } check($alle() === $vor, 'Abfragen schreiben nichts');
Bereiche::$wurzel = null;
echo "t2med_lesen.php: alles in Ordnung\n";
