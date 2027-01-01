<?php
declare(strict_types=1);
// Fragebogen „Blutabnahme“ mit den Zusatzwerten aus der Kasse (src/Laborwahl.php): was je Alter, Geschlecht und Anlass dasteht, nichts vorausgewählt, nur verschlüsselt an den Briefkasten,
// neutrale SMS, Antwort an den Kalender. Die Liste baut die Kasse selbst. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
use PraxisherzFragebogen\{Boegen, Einladungen, Entwurf, FesteLinks, Kurzbogen, Laborwahl, Postfach, Rechnungsversand, Scores, Speicher};

date_default_timezone_set('Europe/Berlin');
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
$repo = dirname(__DIR__, 3); $dir = sys_get_temp_dir() . '/fb-blut-' . bin2hex(random_bytes(4));
foreach (['daten', 'schl', 'verb', 'ausgang', 'kasse', 'kalender/auftraege'] as $d) mkdir("$dir/$d", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten"; Scores::$musterOrdner = ''; PraxisherzPatienten::$ordner = "$dir/keine"; Rechnungsversand::$austausch = "$dir/kasse"; Kurzbogen::$kalender = "$dir/kalender";
file_put_contents("$dir/schl/fragebogen.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verb/fragebogen.json", json_encode(['nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => true]]));
$k = $GLOBALS['fb_test_modul'] = new PraxisherzModul('fragebogen', ['X' => '1'], "$dir/verb", "$dir/schl");
$wirft = static function (callable $x): string { try { $x(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return ''; };
$geb = static fn(int $alter): string => (new DateTimeImmutable('-' . $alter . ' years -30 days'))->format('Y-m-d');      // seit 30 Tagen so alt

// ---- Muster ------------------------------------------------------------------------------------------------------------------------
Boegen::musterAnlegen(); $m = array_column(Boegen::alle(), null, 'muster')['blutabnahme']; $id = (int)$m['id'];
check(!$m['aktiv'] && Laborwahl::hat($m['daten']) && Boegen::aussehen($m)['symbol'] === 'tropfen' && Boegen::pruefen($m['daten']) == $m['daten'] && !$m['daten']['akte'], 'ausgeschaltet; Speichern im Editor behält den Baustein');
$nuechtern = $m['daten']['bausteine'][0]['text'];
check(str_contains($nuechtern, '12 Stunden') && str_contains($nuechtern, 'Wasser ist erlaubt') && preg_match('/Insulin.*vorher an/us', $nuechtern) === 1, 'Hinweise');
// Ohne Liste der Kasse bleibt die Frage nach dem Grund; Unlesbares ist wie keine
foreach ([null, '{', '{"format":2}', (string)json_encode(['format' => 1, 'stand' => 'x'])] as $roh) {
    if ($roh !== null) file_put_contents("$dir/kasse/labor.json", $roh);
    check(array_column(array_slice(Laborwahl::einsetzen($m['daten'], 50, 'm')['bausteine'], 1), 'typ') === ['text', 'text'], 'ohne Liste zwei freie Fragen');
}
// Die Liste, wie die Kasse sie schreibt
$bau = 'require $argv[1] . "/modules/kasse/src/bootstrap.php"; PraxisherzKasse\Versand::$austausch = $argv[3]; $db = new PraxisherzKasse\Database($argv[2]); $db->migrate(); PraxisherzKasse\Laboranlaesse::listeSchreiben($db);';
exec('php -r ' . escapeshellarg($bau) . ' ' . escapeshellarg($repo) . ' ' . escapeshellarg("$dir/kdb") . ' ' . escapeshellarg("$dir/kasse") . ' 2>&1', $aus, $code); check($code === 0, implode("\n", $aus));
$roh = (string)file_get_contents("$dir/kasse/labor.json"); $liste = json_decode($roh, true); $angebot = Laborwahl::angebot();
check($angebot !== null && count($angebot['pakete']) === count($liste['pakete']) && array_column($angebot['anlaesse'], 'id') === ['gu', 'kontrolle', 'arzt', 'vitamine', 'sport', 'kinderwunsch', 'beruf'], 'Liste gelesen');

// ---- Fragen je Alter und Geschlecht --------------------------------------------------------------------------------------------------
$fragen = static fn(?int $alter, string $g): array => Laborwahl::einsetzen($m['daten'], $alter, $g);
$pakete = static function (array $b, string $wenn = ''): array { $o = []; foreach ($b['bausteine'] as $x) if (($x['labor'] ?? '') === 'pakete' && ($wenn === '' || $x['wenn'] === ['id' => 'lbgrund', 'wert' => (int)$wenn])) foreach ($x['optionen'] as $p) if (isset($p['paket'])) $o[] = $p['paket']['id']; return $o; };
$b = $fragen(50, 'm'); $x = array_column($b['bausteine'], null, 'id');
check($pakete($b, '0') === ['leber-niere', 'blutbild', 'langzeitzucker', 'gu-plus', 'vitamin-d', 'schilddruese', 'psa'], 'Gesundheitsuntersuchung, Mann 50: ' . json_encode($pakete($b, '0')));
foreach ([[44, 'm'], [50, 'w'], [50, ''], [null, 'm']] as [$a, $g]) check(!in_array('psa', $pakete($fragen($a, $g)), true), "kein PSA bei $a $g");
check(in_array('psa', $pakete($fragen(45, 'm')), true), 'PSA ab 45');
foreach ([34 => true, 35 => false] as $a => $da) check(in_array('check-unter-35', $pakete($fragen($a, 'w')), true) === $da, "Check unter 35 mit $a");
$psa = array_values(array_filter($x['lba0l']['optionen'], static fn(array $o): bool => ($o['paket']['id'] ?? '') === 'psa'))[0]['text'];
check(str_contains($psa, 'Nur nach einem Gespräch mit dem Arzt.') && str_contains($psa, 'ca. '), "PSA: $psa");
check(str_starts_with($x['lba0p']['optionen'][4]['text'], "GU plus, 31,50\u{a0}€.\n") && $x['lba0p']['frage'] === 'Möchten Sie zusätzliche Werte? Rechnung von der Praxis' && str_contains($x['lba0l']['frage'], 'Rechnung vom Labor'), 'Name, Preis, Satz: ' . $x['lba0p']['optionen'][4]['text']);
foreach ($b['bausteine'] as $y) if (($y['labor'] ?? '') === 'pakete') check(array_column(array_filter($y['optionen'], static fn(array $o): bool => isset($o['allein'])), 'text') === ['Nein, danke'] && $y['pflicht'] && $y['vorwahl'] === 0 && $y['optionen'][0]['text'] === 'Nein, danke' && count(array_unique(array_column(array_column(array_filter($y['optionen'], static fn(array $o): bool => isset($o['paket'])), 'paket'), 'rechnung'))) === 1, $y['id'] . ': „Nein, danke“ oben und vorbelegt, sonst nichts vorausgewählt, „Nein, danke“ steht dabei, jede Rechnung für sich');
check(!isset($x['lba2p'], $x['lbm2']) && isset($x['lbm0']) && $x['lbb0p']['wenn'] === ['id' => 'lbm0', 'wert' => 'ja'] && !array_intersect($pakete($b, '0'), array_column(array_column(array_filter($x['lbb0p']['optionen'], static fn(array $o): bool => isset($o['paket'])), 'paket'), 'id')), 'Vom Arzt angeordnet ohne Angebot; „Weitere“ zeigt nur die übrigen');
$dazu = array_keys(array_filter($x, static fn(array $y): bool => $y['frage'] === 'Beratung und Blutabnahme'));
check(array_slice($dazu, 0, 2) === ['lbd0v2', 'lbd0v3'] && str_contains($x['lbd0v3']['text'], "14,92\u{a0}€") && !array_filter($dazu, static fn(string $i): bool => !preg_match('/v[23]$/', $i) || str_starts_with($i, 'lbd2v')), 'Beratung und Blutabnahme nur bei privat und anderer Hausarztpraxis, nie ohne Angebot: ' . json_encode($dazu));
check($x['lbende']['text'] === 'Das ist ein Wunsch, noch kein Vertrag. Sie unterschreiben erst in der Praxis.' && $x['lbgrund']['hilfe'] === $liste['texte']['beschwerden'] && $x['lbgrund']['labor'] === 'grund', 'Schluss und Satz zu Beschwerden');
check(str_contains($x['lba0p']['optionen'][1]['text'], ' Enthält: GPT, GGT, Kreatinin, Harnsäure, Kalium.') && !str_contains($psa, 'Enthält'), 'alle Werte, abgekürzt: ' . $x['lba0p']['optionen'][1]['text']);
$alt = $liste; foreach ($alt['pakete'] as &$q) unset($q['enthaelt']); unset($q); file_put_contents("$dir/kasse/labor.json", (string)json_encode($alt, JSON_UNESCAPED_UNICODE));
check(!str_contains((string)json_encode($fragen(50, 'm'), JSON_UNESCAPED_UNICODE), 'Enthält'), 'eine ältere Kasse nennt keine Werte'); file_put_contents("$dir/kasse/labor.json", $roh);
// Nur die Beratung bei gesetzlich Versicherten; eine ältere Kasse sagt nicht, was es ist
foreach (['Beratung' => 'Beratung', '' => 'Beratung und Blutabnahme', '<b>x' => 'Beratung und Blutabnahme'] as $was => $soll) {
    file_put_contents("$dir/kasse/labor.json", (string)json_encode(['dazu' => ['kasse' => 1072] + $liste['dazu'], 'dazu_was' => ['kasse' => $was]] + $liste, JSON_UNESCAPED_UNICODE));
    $y = array_column($fragen(50, 'm')['bausteine'], null, 'id')['lbd0v0'];
    check($y['frage'] === $soll && str_contains($y['text'], "10,72\u{a0}€ für $soll dazu"), "Wofür der Betrag steht: $was");
}
file_put_contents("$dir/kasse/labor.json", $roh);
$alles = (string)json_encode($b, JSON_UNESCAPED_UNICODE);
check(!preg_match('/Kasse (zahlt|übernimmt|erstattet)|erstatte|Röhrchen|heil(t|en)\b|schützt/iu', $alles), 'kein Satz zur Kostenübernahme, kein Heilversprechen');
check(count(array_unique(array_column($b['bausteine'], 'id'))) === count($b['bausteine']) && !array_filter($b['bausteine'], static fn(array $y): bool => !preg_match('/^[a-z][a-z0-9]{0,11}$/D', $y['id'])), 'gültige Kennungen');
$eigen = $m['daten']; $eigen['bausteine'][0]['id'] = 'lbgrund'; $eigen['sprachen'] = ['en' => ['bausteine' => ['werte' => ['frage' => 'x'], 'lbgrund' => ['frage' => 'y']]]]; $y = Laborwahl::einsetzen($eigen, 50, 'm');
check(count(array_unique(array_column($y['bausteine'], 'id'))) === count($y['bausteine']) && array_keys($y['sprachen']['en']['bausteine']) === ['lbgrund'], 'eigene Kennungen der Praxis stoßen nicht zusammen');
check(str_contains((string)json_encode(Entwurf::vorschau(['titel' => 'Blutabnahme', 'daten' => $m['daten']], [], []), JSON_UNESCAPED_UNICODE), 'GU plus'), 'Vorschau im Editor zeigt die Pakete');

// ---- Gleiche Regeln in formular.js: was der Patient nacheinander sieht -----------------------------------------------------------------
if (trim((string)shell_exec('command -v node')) === '') echo "ohne Node: formular.js übersprungen\n"; else {
$js = 'const f = require(process.argv[1]), b = JSON.parse(require("fs").readFileSync(0, "utf8")); const s = w => f.folge(b, w, {}).map(x => x.id);'
    . 'const pak = b.bausteine.find(x => x.id === "lba0p"); process.stdout.write(JSON.stringify([s({}), s({lbgrund: 0, lbvers: 0}), s({lbgrund: 0, lbvers: 2, lbm0: "ja"}), s({lbgrund: 2, lbvers: 2}), f.mehrfachTipp(pak, [1, 2], 0), f.mehrfachTipp(pak, [0], 1), f.vorgabe(pak), f.mehrfachTipp(pak, [0], 0), f.mehrfachTipp(pak, [1], 1), f.mehrfachTipp({typ: "mehrfach", optionen: [{}, {}]}, [1], 1)]));';
$p = proc_open(['node', '-e', $js, "$repo/briefkasten/public/formular.js"], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $rohre);
fwrite($rohre[0], (string)json_encode(Boegen::fuerBriefkasten($b), JSON_UNESCAPED_UNICODE)); fclose($rohre[0]); $o = json_decode((string)stream_get_contents($rohre[1]), true); $f = stream_get_contents($rohre[2]); proc_close($p);
check(is_array($o), "formular.js: $f");
check($o[0] === ['nuechtern', 'lbgrund', 'lbvers', 'lbfrei', 'lbende'], 'am Anfang kein Paket: ' . json_encode($o[0]));
check($o[1] === ['nuechtern', 'lbgrund', 'lbvers', 'lba0p', 'lba0l', 'lbm0', 'lbfrei', 'lbende'] && $o[2] === ['nuechtern', 'lbgrund', 'lbvers', 'lbd0v2', 'lba0p', 'lba0l', 'lbm0', 'lbb0p', 'lbb0l', 'lbfrei', 'lbende'] && $o[3] === ['nuechtern', 'lbgrund', 'lbvers', 'lbfrei', 'lbende'], 'je Anlass: ' . json_encode($o));
check([$o[4], $o[5]] === [[0], [1]], '„Nein, danke“ und Pakete schließen sich aus');
check([$o[6], $o[7], $o[8], $o[9]] === [[0], [0], [0], []], 'vorbelegt; noch einmal angetippt bleibt es, ohne Paket gilt es wieder; ohne Vorbelegung wie bisher');
}

// ---- Nur verschlüsselt: ohne Umschlag gibt es den Bogen nicht ------------------------------------------------------------------------------
Boegen::einschalten($id, true, 'erika'); $max = ['name' => 'Max Mustermann', 'geburtsdatum' => $geb(50), 'telefon' => '+4915100000001', 'geschlecht' => 'm', 'nummer' => '4711'];
$kal = static fn(): array => Kurzbogen::fuerKalender(static fn(): array => array_column(Kurzbogen::liste(), 'id'));
Postfach::einrichten($k, 'https://fragebogen.example.org', str_repeat('ab', 32)); Speicher::setzen('bk_version', '0.1.0-beta.28');
foreach (['', '-', '0'] as $u) { Speicher::setzen('bk_umschlag', $u); check(!in_array($id, $kal(), true) && str_contains($wirft(fn() => Einladungen::anlegen($k, $id, $max, false, 'erika')), 'aktualisieren'), "Briefkasten „{$u}“: nicht angeboten"); }
Speicher::setzen('bk_umschlag', '1'); check(in_array($id, $kal(), true), 'mit Umschlag im Kalender wählbar');
Speicher::setzen('bk_feste', '1'); check(str_contains($wirft(fn() => FesteLinks::schalten($k, $id, true)), 'Alter'), 'kein fester Link');
$e = Einladungen::eins(Einladungen::anlegen($k, $id, $max, false, 'erika')['id']);
$bk = (new ReflectionMethod(Einladungen::class, 'fuerBriefkasten'))->invoke(null, $k, $e, 'Praxis Beispiel'); $klar = (string)json_encode($bk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
foreach (['Blut', 'nüchtern', 'GU plus', 'Vitamin', '31,50', 'Kinderwunsch', 'Mustermann', $geb(50), 'Versicherung', 'Gesetzlich'] as $w) check(!str_contains($klar, $w), "„{$w}“ steht im Klartext beim Briefkasten");
check(isset($bk['inhalt']['paket']) && ($innen = (new ReflectionMethod(Einladungen::class, 'aussen'))->invoke(null, $e, $e['bogen'])[0]) === Laborwahl::NEUTRAL && !preg_match('/"(paket|labor|laborstand|anlass|versicherung)"/', (string)json_encode(Boegen::fuerBriefkasten($e['bogen']))), 'auch innen: neutraler Titel, keine Merkfelder');

// ---- Auftrag des Kalenders: neutrale SMS, Antwort mit dem Wunsch ---------------------------------------------------------------------------
$paar = sodium_crypto_box_keypair(); file_put_contents("$dir/kalender/antwort-schluessel", base64_encode(sodium_crypto_box_publickey($paar)));
Kurzbogen::fuerKalender(static fn() => Kurzbogen::bereitstellen($k)); $l = json_decode((string)file_get_contents("$dir/kalender/kurzboegen.json"), true); check(in_array('labor', $l['kann'], true) && $l['labor'] === [$id], 'Kalender erfährt, dass es geht und welcher Bogen es ist');
$schicken = static function (array $dazu = []) use ($dir, $l, $id, $max, $k): array {
    foreach (glob("$dir/ausgang/*") ?: [] as $f) unlink($f);
    $a = bin2hex(random_bytes(16)); $v = bin2hex(random_bytes(16));
    file_put_contents("$dir/kalender/auftraege/$a.json", json_encode(['format' => 1, 'anliegen' => $v, 'ab' => time(), 'box' => base64_encode(sodium_crypto_box_seal((string)json_encode($dazu + ['auftrag' => $a, 'anliegen' => $v, 'bogen' => $id, 'wer' => 'Carla'] + $max), base64_decode($l['schluessel'])))]));
    check(Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::auftraege($k, 'Praxis Beispiel')) === 1, 'verschickt');
    return [$a, Einladungen::eins((string)Speicher::pdo()->query('SELECT id FROM einladungen ORDER BY rowid DESC LIMIT 1')->fetchColumn())];
};
$fuelle = static fn(string $id, array $antworten, string $geb) => (new ReflectionMethod(Einladungen::class, 'uebernehmen'))->invoke(null, $k, Einladungen::eins($id), ['id' => $id, 'antworten' => $antworten, 'geburtsdatum' => $geb], time());
$post = static function () use ($dir, $paar, $k): array { Kurzbogen::fuerKalender(static fn(): int => Kurzbogen::melden($k)); $o = []; foreach (glob("$dir/kalender/antworten/*.json.enc") ?: [] as $f) { $o[] = json_decode((string)sodium_crypto_box_seal_open((string)base64_decode((string)file_get_contents($f)), $paar), true); unlink($f); } return $o; };
[$a, $e] = $schicken(); $sms = json_decode((string)file_get_contents(glob("$dir/ausgang/*.json")[0]), true)['text'];
check(!preg_match('/blut|labor|nüchtern|werte|paket/iu', $sms) && str_contains($sms, 'https://fragebogen.example.org/f/'), "SMS: $sms");
// Die Kasse ändert inzwischen Namen und Preis: Es gilt, was der Patient gelesen hat
file_put_contents("$dir/kasse/labor.json", str_replace(['"GU plus"', '"preis_cents":3150'], ['"Anders"', '"preis_cents":9999'], $roh));
$antworten = ['lbgrund' => 0, 'lbvers' => 2, 'lba0p' => [4], 'lba0l' => [1], 'lbm0' => 'nein', 'lbfrei' => ' Zink ', 'lbb0p' => [1], 'lba1p' => [1]];
$fuelle($e['id'], $antworten, $geb(40)); $p = $post();
check(count($p) === 1 && $p[0]['stand'] === 'pruefen' && !isset($p[0]['labor']), 'falsches Geburtsdatum: noch kein Wunsch');
Einladungen::freigeben($e['id'], 'erika'); $p = $post()[0];
$vd = array_column($liste['pakete'], null, 'id')['vitamin-d'];
check($p['stand'] === 'da' && $p['labor'] === ['stand' => $liste['stand'], 'anlass' => ['id' => 'gu', 'name' => 'Gesundheitsuntersuchung'], 'versicherung' => 'privat',
    'pakete' => [['id' => 'gu-plus', 'name' => 'GU plus', 'rechnung' => 'praxis', 'preis_cents' => 3150], ['id' => 'vitamin-d', 'name' => $vd['name'], 'rechnung' => 'labor', 'preis_cents' => $vd['preis_cents']]], 'frei' => 'Zink'], 'Wunsch; ausgeblendete Fragen zählen nicht: ' . json_encode($p['labor'] ?? null, JSON_UNESCAPED_UNICODE));
file_put_contents("$dir/kasse/labor.json", $roh);
// „Nein, danke“ und ein Bogen zusammen mit einem anderen
[$a, $e] = $schicken(); $x = array_column($e['bogen']['bausteine'], null, 'id'); $n = static fn(string $i): int => array_search('Nein, danke', array_column($x[$i]['optionen'], 'text'), true);
$fuelle($e['id'], ['lbgrund' => 0, 'lbvers' => 0, 'lba0p' => [$n('lba0p')], 'lba0l' => [$n('lba0l')]], $geb(50)); $p = $post()[0]; check($p['labor']['pakete'] === [] && $p['labor']['frei'] === '', '„Nein, danke“ ist kein Wunsch');
// Zum Ergänzen noch einmal: anderer Satz in der SMS, und der Bogen sagt, dass nur die neue Antwort gilt
[$a, $e] = $schicken(['ergaenzen' => true]); $sms = json_decode((string)file_get_contents(glob("$dir/ausgang/*.json")[0]), true)['text'];
check(str_contains($sms, 'noch etwas ergänzen?') && !preg_match('/blut|labor|nüchtern|werte|paket/iu', $sms) && $e['bogen']['bausteine'][1]['text'] === Laborwahl::ERSETZT && $e['bogen']['bausteine'][2]['id'] === 'lbgrund', "Ergänzen: $sms");
$e2 = array_filter($e['bogen']['bausteine'], static fn(array $y): bool => ($y['labor'] ?? '') === 'pakete');
check($e2 && !array_filter($e2, static fn(array $y): bool => isset($y['vorwahl']) || $y['optionen'][0]['text'] !== 'Nein, danke'), 'beim Ergänzen nichts vorbelegt: Weitertippen löscht keinen früheren Wunsch');
$check = Boegen::speichern(0, 'Zweiter Bogen', '', true, ['bausteine' => [['id' => 'lbgrund', 'typ' => 'text', 'frage' => 'Etwas anderes?']]], 'erika');
[$a, $e] = $schicken(['boegen' => [$check, $id], 'titel' => 'neutral']); $ids = [];
foreach ($e['bogen']['bausteine'] as $y) if (isset($y['labor'])) $ids[$y['labor']][] = $y['id'];
$fuelle($e['id'], [$ids['grund'][0] => 0, $ids['versicherung'][0] => 0, $ids['pakete'][0] => [4], $ids['pakete'][1] => [$n('lba0l')]], $geb(50)); $p = $post()[0]; check($p['stand'] === 'da' && array_column($p['labor']['pakete'], 'id') === ['gu-plus'], 'zwei Bögen in einem Link: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
foreach (Speicher::pdo()->query('SELECT antworten FROM einladungen')->fetchAll(PDO::FETCH_COLUMN) as $z) check(!str_contains((string)$z, 'Zink') && !str_contains((string)$z, 'lba0p'), 'Antworten nur verschlüsselt gespeichert');
echo "Fragebogen Blutabnahme ok\n";
