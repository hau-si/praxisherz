<?php
declare(strict_types=1);
// Zusatzinhalte, der ganze Weg: Ordner → scripts/zusatz-buendeln → Verwaltung des Lizenzservers → root-Dienst → Auswertung und Fragebogen benutzen sie. Dazu das Update einer
// früheren Auswertung, die ihre Verträge noch mitbrachte. Läuft immer mit erfundenen Dateien und mit PRAXISHERZ_ZUSATZ=<Ordner> zusätzlich mit den echten.
namespace Praxisherz\Lizenzserver;

require dirname(__DIR__, 2) . '/lizenzserver/tests/hilfe.php';
$pub = sodium_crypto_sign_publickey_from_secretkey($geheim);
$beispiel = $repo . '/modules/auswertung/tests/beispiel/pakete'; $mit = $repo . '/modules/auswertung/pakete';
/** Dateien unter $o, die auf dieses Muster passen: Ort ohne .json => Datei. @return array<string,string> */
function dateien(string $o, string $muster = '~~'): array {
    $aus = []; foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($o, \FilesystemIterator::SKIP_DOTS)) as $f) if (str_ends_with((string)$f, '.json') && preg_match($muster, $n = substr((string)$f, strlen($o) + 1, -5))) $aus[$n] = (string)$f;
    ksort($aus); return $aus;
}
function kopiere(string $von, string $nach): void { foreach (dateien($von) as $n => $f) lege("$nach/$n.json", (string)file_get_contents($f)); }
function lege(string $f, string $t): void { if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true); file_put_contents($f, $t); }
/** Eigener Prozess mit eigenem open_basedir, wie im Betrieb. */
function lauf(array $befehl, array $env = []): string {
    $p = proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['file', $GLOBALS['d'] . '/lauf.log', 'w']], $r, null, $env + getenv()); $t = (string)stream_get_contents($r[1]); $c = proc_close($p);
    pruefe($c === 0, implode(' ', array_slice($befehl, 0, 3)) . " endet mit $c: " . $t . file_get_contents($GLOBALS['d'] . '/lauf.log')); return $t;
}
/** Was die Module sehen: Fassung und Herkunft je Vertrag, was fehlt; Scores, geladener Bogen, Text der Verrechnungsstelle */
function module(string $o): array {
    global $repo, $pub, $d; $basis = static fn(string ...$x): array => [PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'open_basedir=' . implode(':', ["$repo/", ...$x]), '-r'];
    foreach (['aw', 'fb'] as $x) if (!is_dir("$o/$x")) mkdir("$o/$x");
    $aw = '[, $r, $o, $k] = $argv; require "$r/modules/auswertung/src/bootstrap.php"; use PraxisherzAuswertung\{Pakete, Speicher}; Speicher::$data = "$o/aw"; Pakete::$geladen = "$o/lizenz/regelpakete"; Pakete::$bestand = "$o/lizenz/regelpakete-bestand"; Pakete::$schluessel = [$k];
        $aus = ["BY" => [], "BW" => []]; foreach (Pakete::alle($f) as $n => $l) if (preg_match("~^(hzv|kv)/(BY|BW)/~", $n, $m)) $aus[$m[2]][$n] = [end($l)["name"], end($l)["woher"]];
        echo json_encode([$aus, Pakete::fehlt("BY", "hausarzt"), Pakete::fehlt("BW", "hausarzt"), $f]);';
    $fb = '[, $r, $o, $k] = $argv; require_once "$r/core/php/modul/Praxisherz.php"; require "$r/modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\{Abrechnung, Muster, Scores, Speicher, Zusatz}; Speicher::$data = "$o/fb"; Zusatz::$ordner = "$o/lizenz/zusatz/fragebogen"; Zusatz::$bestand = "$o/lizenz/zusatz-bestand/fragebogen"; Zusatz::$schluessel = [$k];
        Scores::musterAnlegen(true); $m = Muster::alle()["privat"]; echo json_encode([array_column(Scores::alle(), "titel"), count(Scores::alle(true)), Muster::geladen("privat"), Abrechnung::text(["daten" => $m["daten"] ?? $m])["text"] ?? ""]);';
    $k = [$repo, $o, base64_encode($pub)];
    return [(array)json_decode(lauf([...$basis("$o/aw/", "$o/lizenz/regelpakete/", "$o/lizenz/regelpakete-bestand/"), $aw, ...$k]), true), (array)json_decode(lauf([...$basis("$o/fb/", "$o/lizenz/zusatz/fragebogen/", "$o/lizenz/zusatz-bestand/fragebogen/"), $fb, ...$k]), true)];
}

// Im Repository liegt nichts davon
$weg = ['ess', 'cat', 'act', 'mmst', 'phq-9', 'gad-7', 'findrisk', 'ipss', 'midas', 'stop-bang'];
pruefe(dateien($mit, '~^(hzv|kranz|kv/BY)/~') === [] && !array_filter($weg, static fn(string $n): bool => is_file("$repo/modules/fragebogen/scores/$n.json")), 'im Repository nur, was frei ist');

$satz = "$d/satz"; kopiere($beispiel, "$satz/pakete");
$score = json_decode((string)file_get_contents("$repo/modules/fragebogen/scores/bmi.json"), true); $score['scores'][0]['titel'] = 'Beispiel-Score (erfunden)'; lege("$satz/fragebogen/scores/beispiel.json", (string)json_encode($score));
$bogen = json_decode((string)file_get_contents("$repo/modules/fragebogen/muster/privat.json"), true); foreach ($bogen['daten']['bausteine'] as &$b) if ($b['id'] === 'pvsinfo') $b['text'] = 'Die PVS Beispiel (erfunden) rechnet ab.'; unset($b);
lege("$satz/fragebogen/muster/privat.json", (string)json_encode($bogen, JSON_UNESCAPED_UNICODE));
$bsp = ['format' => 'praxisherz-ziffern', 'version' => 1, 'gueltig_ab' => '2027-01-01', 'geprueft' => '2026-12-28', 'stand' => 'erfunden', 'quellen' => ['BSP' => 'erfunden'], 'nie' => ['09999' => 'erfunden'],
    'zonen' => ['land' => 'BY', 'stand' => 'erfunden', 'quelle' => 'erfunden', 'kvb' => [[3000, 'Z1'], [null, 'Z2']], 'hzv' => [[4000, 'A'], [null, 'B']]],
    'regeln' => [['system' => 'ebm', 'land' => 'BY', 'ziffer' => '9039', 'name' => 'Weg', 'grund' => 'erfunden', 'wenn' => ['von' => 'arzt'], 'vor' => true, 'quelle' => 'BSP'],
        ['system' => ['hzv-aok'], 'ziffer' => '9001', 'gruppe' => 'besuch', 'name' => 'Besuch', 'grund' => 'erfunden', 'wenn' => ['von' => 'arzt'], 'cent' => 100, 'vor' => true, 'quelle' => 'BSP']]];
lege("$satz/basis/ziffern/2027-01-01.json", (string)json_encode($bsp)); lege("$satz/notizen/liesmich.txt", 'kommt nicht mit');

// Update 515/516 → 517: Regeln der KV (dort noch ohne „land“) und der Verträge aus alten Versionsordnern, die Zonen aus Entfernung.php. Die KV bekommt einen eigenen Ordner; schon Aufgehobenes bleibt
// bytegleich, damit es nach einem Rücksprung auch Basis 516 noch liest
$alt = "$d/releases"; $regel = static fn(string $z, string $q, string|array $s = 'ebm', array $x = []): array => ['system' => $s, 'ziffer' => $z, 'name' => 'x', 'grund' => 'x', 'wenn' => ['von' => 'arzt'], 'quelle' => $q] + $x;
$hzv = $regel('9001', 'BSP', ['hzv-aok']); $kopf = ['format' => 1, 'gueltig_ab' => '2027-01-01', 'geprueft' => '2026-12-01', 'stand' => 'x', 'quellen' => ['EBM' => 'x', 'WEGE' => 'x', 'PSEUDO' => 'x', 'BSP' => 'x'], 'nie' => ['01420' => 'frei', '09999' => 'Setzt die KVB zu.']];
$frueher = [$regel('01410', 'EBM S. 52'), $regel('9039', 'PSEUDO; WEGE S. 2'), $regel('99011', 'PSEUDO', 'ebm', ['vor' => true]), $regel('9040', 'WEGE', 'ebm', ['rang' => 3])];
lege("$alt/0.22.0-beta.515/ziffern/2027-01-01.json", (string)json_encode(['regeln' => [...$frueher, $hzv]] + $kopf)); lege("$alt/0.22.0-beta.516/ziffern/2027-01-01.json", (string)json_encode(['regeln' => $frueher] + $kopf));
lege("$alt/0.22.0-beta.516/php/Entfernung.php", "<?php\n    public const STAND = '01.10.2026';\n    public const KVB = [[3000, 'Z1'], [null, 'Z2']];\n    public const HZV = [[4000, 'A'], [null, 'B (Beispiel: A)']];\n");
$aufheben = static fn(string $o): string => trim(lauf(['python3', '-B', '-c', 'import sys; from pathlib import Path; sys.path.insert(0, sys.argv[1] + "/core/lib"); from praxisherz import regelpakete as r; print(r.bestand_basis(Path(sys.argv[2])), r.bestand_basis(Path(sys.argv[2])))', $repo, $alt], ['PRAXISHERZ_LIZENZ_STATE' => $o]));
[$ziel, $zielKv] = ['/zusatz-bestand/basis/ziffern/2027-01-01.json', '/zusatz-bestand/basis/ziffern-kv/2027-01-01.json']; $zonen = ['land' => 'BY', 'stand' => '01.10.2026', 'quelle' => 'KV Bayern und Hausarztverträge in Bayern', 'kvb' => [[3000, 'Z1'], [null, 'Z2']], 'hzv' => [[4000, 'A'], [null, 'B (Beispiel: A)']]];
$kv = [['9039', 'BY', 47], ['99011', 'BY', 49], ['9040', 'BY', 3]]; $kurz = static fn(array $b): array => array_map(static fn(array $r): array => [$r['ziffer'], $r['land'] ?? '', $r['rang'] ?? 0], $b['regeln']);
$les = static fn(string $f): array => (array)json_decode((string)@file_get_contents($f), true); $kvGut = static fn(array $b): bool => $kurz($b) === $kv && $b['nie'] === ['09999' => 'Setzt die KVB zu.'] && $b['zonen'] === $zonen && $b['format'] === 'praxisherz-ziffern';
pruefe($aufheben("$d/b1") === '2 0' && $kurz($b = $les("$d/b1$ziel")) === [['9001', '', 0]] && array_keys($b) === ['format', 'version', 'gueltig_ab', 'geprueft', 'stand', 'quellen', 'regeln'] && $kvGut($les("$d/b1$zielKv")), 'aufgehoben: ' . json_encode([$b, $les("$d/b1$zielKv")]));
$eigen = (string)json_encode(['regeln' => [['name' => 'schon da'] + $hzv], 'stand' => 'schon da'] + array_diff_key($bsp, ['nie' => 1, 'zonen' => 1]), JSON_PRETTY_PRINT); lege("$d/b2$ziel", $eigen);
pruefe($aufheben("$d/b2") === '1 0' && file_get_contents("$d/b2$ziel") === $eigen && $kvGut($les("$d/b2$zielKv")), 'Aufgehobenes bleibt bytegleich, die KV kommt daneben: ' . json_encode($les("$d/b2$zielKv")));
$liest = lauf([PHP_BINARY, '-r', 'require $argv[1] . "/core/php/bootstrap.php"; use Praxisherz\Core\{Entfernung, Ziffern as Z}; $c = (new ReflectionClassConstant(Z::class, "ZUSATZ"))->getValue(); Z::$zusatz = array_map(fn($o) => str_replace("/var/lib/praxisherz/lizenz", $argv[2], $o), $c);
    echo json_encode([array_column(array_filter(Z::satz("2027-03-01")["regeln"], fn($r) => isset($r["land"]) || str_starts_with($r["system"][0], "hzv-")), "ziffer"), isset(Z::satz("2027-03-01")["nie"]["09999"]), Entfernung::zonen("2027-03-01")["kvb"]]);', $repo, "$d/b2"]);
pruefe($liest === json_encode([['9039', '99011', '9040', '9001'], true, $zonen['kvb']]), "die Basis liest beide Ordner: $liest");
aktion('/regelpakete', ['aktion' => 'anmelden', 'passwort' => PASSWORT]);
$echt = rtrim((string)getenv('PRAXISHERZ_ZUSATZ'), '/');
$n = 0;
foreach (['erfunden' => $satz] + ($echt !== '' && is_dir("$echt/pakete") ? ['echt' => $echt] : []) as $was => $quelle) {
    $o = "$d/server" . ++$n; mkdir("$o/lizenz", 0755, true); $by = '~^(hzv|kv)/BY/~';
    $soll = static fn(string $land): array => array_values(array_unique(array_map(dirname(...), array_keys(dateien("$quelle/pakete", "~^(hzv|kv)/$land/~")))));
    $reihen = static function (array $aw): array { $x = array_keys($aw[0]['BY']); sort($x); return $x; };
    [$aw, $fb] = module($o); $scores = count($fb[0]);
    pruefe($aw[0]['BY'] === [] && $aw[1] === ['kv', 'hzv'] && $aw[2] === ['hzv'] && $aw[3] === [] && $fb[1] === 0 && $fb[2] === false && $fb[3] === '', "$was, neu installiert: läuft ohne: " . json_encode([$aw, $fb]));

    // Update: Die frühere Auswertung brachte die Verträge mit, die neue nicht mehr. Die Basis hebt sie auf (module.install ruft das vor dem Wechsel)
    kopiere($mit, "$o/opt/auswertung/1/pakete"); kopiere("$quelle/pakete", "$o/opt/auswertung/1/pakete"); symlink("$o/opt/auswertung/1", "$o/opt/auswertung/current");
    $heben = static fn(string $m): string => lauf(['python3', '-B', '-c', 'import sys; from pathlib import Path; sys.path.insert(0, sys.argv[1] + "/core/lib"); from praxisherz import module as m; m.PROGRAMS = Path(sys.argv[2] + "/opt"); m.DATA = Path(sys.argv[2]); m.log = lambda *a: None; print(m.bestand_sichern(sys.argv[3], Path(sys.argv[1] + "/modules/" + sys.argv[3])))', $repo, $o, $m]);
    $heben('auswertung');
    $f = dateien("$o/lizenz/regelpakete-bestand"); $q = dateien("$quelle/pakete");
    pruefe(array_keys($f) === array_keys($q) && !array_filter(array_keys($q), static fn(string $x): bool => file_get_contents($f[$x]) !== file_get_contents($q[$x])), "$was: Bestand aufgehoben, unverändert");
    [$aw] = module($o); $herkunft = static fn(array $aw): array => array_values(array_unique(array_column($aw[0]['BY'], 1)));
    pruefe($reihen($aw) === $soll('BY') && $herkunft($aw) === ['bestand'] && $aw[1] === [] && $aw[3] === [], "$was, nach dem Update: alle Verträge bleiben: " . json_encode($aw, JSON_UNESCAPED_UNICODE));

    // Ebenso ein Fragebogen, dessen Seite „Scores“ vor dem Update nie offen war: Datenbank leer, die alten Dateien aufgehoben
    kopiere("$quelle/fragebogen/scores", "$o/opt/fragebogen/1/scores"); symlink("$o/opt/fragebogen/1", "$o/opt/fragebogen/current"); $heben('fragebogen');
    pruefe(count(dateien("$o/lizenz/zusatz-bestand/fragebogen/scores")) === count(dateien("$quelle/fragebogen/scores")), "$was: Scores aufgehoben");
    rename("$o/fb", "$o/fb-leer"); [, $fb] = module($o); pruefe(count($fb[0]) === $scores + count(dateien("$quelle/fragebogen/scores")) && $fb[1] === 0, "$was: kein Score verschwindet, alle ausgeschaltet: " . count($fb[0]));

    // Herausgeber: Sammeldatei bauen und hochladen
    lauf(["$repo/scripts/zusatz-buendeln", $quelle, "$o/sammlung.json"]); $zahl = count(json_decode((string)file_get_contents("$o/sammlung.json"), true)['dateien']); $db->exec('DELETE FROM bremse');
    $h = aktion('/regelpakete', ['aktion' => 'regel-hochladen', 'passwort' => PASSWORT, 'dateien[0]' => new \CURLStringFile((string)file_get_contents("$o/sammlung.json"), 'sammlung.json', 'application/json')]);
    pruefe(str_contains($h, "$zahl Dateien hochgeladen"), "$was: Sammeldatei angenommen: " . strip_tags($h));

    // Praxisserver: Der Dienst lädt alles mit einem Auftrag
    lege("$o/etc/server.json", (string)json_encode(['adresse' => "http://127.0.0.1:$port"])); lege("$o/etc/keys/test.pub.pem", Lizenzen::pem($pub)); lege("$o/etc/schluessel", $lizenzen->ausstellen("Praxis Beispiel $n", 'voll', 0) . "\n"); lege("$o/etc/server-id", str_repeat((string)$n, 32) . "\n");
    $stand = json_decode(lauf(['python3', '-B', '-c', 'import sys, json; sys.path.insert(0, sys.argv[1] + "/core/lib"); from praxisherz import regelpakete; print(json.dumps(regelpakete.laden()))', $repo], ['PRAXISHERZ_LIZENZ_ETC' => "$o/etc", 'PRAXISHERZ_LIZENZ_STATE' => "$o/lizenz",
        'PRAXISHERZ_LIZENZ_TEST_HTTP' => '1', 'PRAXISHERZ_LIZENZ_AUSWERTUNG' => "$repo/modules/auswertung/VERSION"]), true);
    $g = $stand['geladen'] ?? []; pruefe(($stand['fehler'] ?? 'x') === '' && $g['anzahl'] + $g['zusatz'] === $zahl && $g['zusatz'] === count(dateien("$quelle/fragebogen")) + count(dateien("$quelle/basis")) && $g['wartet'] === 0 && $g['abgelehnt'] === 0, "$was: geladen: " . json_encode($stand));

    $zf = lauf([PHP_BINARY, '-r', 'require $argv[1] . "/core/php/bootstrap.php"; use Praxisherz\Core\Ziffern as Z; Z::$zusatz = [$argv[2]]; echo count(array_filter(Z::satz("2027-03-01")["regeln"], fn($r) => isset($r["land"]) || $r["system"][0] !== "ebm" && $r["system"][0] !== "goae")), Praxisherz\Core\Entfernung::zonen("2027-03-01")["kvb"] ? "z" : "";', $repo, "$o/lizenz/zusatz/basis/ziffern"]);
    pruefe($zf === count(json_decode((string)file_get_contents("$quelle/basis/ziffern/2027-01-01.json"), true)['regeln']) . 'z', "$was: Hausbesuche benutzen Ziffern und Zonen der KV und der Verträge: $zf");

    // Beide Module benutzen es; bei gleicher Fassung geht das Unterschriebene dem Bestand vor
    [$aw, $fb] = module($o);
    pruefe($reihen($aw) === $soll('BY') && $herkunft($aw) === ['geladen'] && $aw[3] === [] && ($was === 'erfunden' || (count($aw[0]['BW']) > 5 && $aw[2] === [])), "$was: Auswertung nimmt das Geladene: " . json_encode($aw, JSON_UNESCAPED_UNICODE));
    pruefe(count($fb[0]) === $scores + count(dateien("$quelle/fragebogen/scores")) && $fb[1] === 0 && $fb[2] === true && $fb[3] !== '' && ($was === 'echt' || (in_array('Beispiel-Score (erfunden)', $fb[0], true) && $fb[3] === 'Die PVS Beispiel (erfunden) rechnet ab.')),
        "$was: Fragebogen legt die Scores ausgeschaltet an und nimmt den Bogen mit Text: " . json_encode([count($fb[0]), $fb[1], $fb[2], mb_substr($fb[3], 0, 40)]));
    // Neuer Server ohne Bestand: das Geladene genügt
    rename("$o/lizenz/regelpakete-bestand", "$o/bestand-weg"); [$aw] = module($o); pruefe($reihen($aw) === $soll('BY') && $aw[1] === [], "$was: auch ohne Bestand");
    $db->exec('DELETE FROM regelpakete');
}
if ($n === 1) echo "echte Zusatzinhalte: übersprungen (PRAXISHERZ_ZUSATZ fehlt)\n";
ende('Zusatzinhalte');
