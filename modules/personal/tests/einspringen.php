<?php
declare(strict_types=1);
// Modul personal: „Können Sie einspringen?“ – fragen (ausgeschaltet, SMS, E-Mail, mit Link), antworten, Bescheid nach dem Besetzen, zurückziehen. Nur erfundene Daten.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzPersonal\{Dienst, Einspringen, Lehrpraxis, Luecken, Personal, Speicher, Urlaub, Zeiten};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function fehler(callable $f, string $teil): bool { try { $f(); } catch (InvalidArgumentException $e) { return str_contains($e->getMessage(), $teil); } return false; }
$dir = sys_get_temp_dir() . '/personal-einspringen-' . bin2hex(random_bytes(4));
foreach (['plan', 'fragebogen', 'ausgang', 'verbindungen', 'schluessel'] as $o) mkdir("$dir/$o", 0700, true);
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Speicher::$data = "$dir/daten";
Dienst::$austausch = "$dir/plan";
Lehrpraxis::$austausch = "$dir/fragebogen";
file_put_contents("$dir/schluessel/personal.key", bin2hex(random_bytes(32)));
file_put_contents("$dir/verbindungen/personal.json", json_encode(['nachrichten' => ['sms' => true, 'mail' => true, 'ausgang' => "$dir/ausgang"]]));
$k = new PraxisherzModul('personal', ['PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Beispiel']))], "$dir/verbindungen", "$dir/schluessel");
$erika = ['login' => 'erika', 'name' => 'Dr. med. Erika Beispiel'];
Zeiten::$jetzt = (int)strtotime('2027-06-07 07:00');   // Montag
$neu = static function (string $vor, array $mehr) use ($erika): array {
    $id = Personal::speichern(0, ['vorname' => $vor, 'nachname' => 'Probe', 'art' => 'mfa', 'geburt' => '1990-01-01', 'eintritt' => '2024-01-01'] + $mehr, [], $erika);
    Personal::vertragSpeichern($id, 0, ['ab' => '2024-01-01', 'stunden' => '20', 'tage' => '5', 'urlaub' => '28', 'modus' => 'frei', 'gehalt' => '1000', 'sonder' => 'keine'], $erika);
    return Personal::mitarbeiter($id, Zeiten::heute());
};
$cleo = $neu('Cleo', []);
$dora = $neu('Dora', ['telefon' => '0170 1234567', 'email' => 'dora@example.org']);
$emma = $neu('Emma', ['telefon' => '01234 000001', 'email' => 'emma@example.org']);
$fay = $neu('Fay', []);
$tag = '2027-06-09';
$luecke = static function () use ($cleo, $tag, $erika): string {
    $d = Dienst::speichern(0, $cleo, ['datum' => $tag, 'von' => '8', 'bis' => '12']);
    $w = Urlaub::beantragen($cleo, ['art' => 'krank', 'von' => $tag, 'bis' => $tag], $erika, true);
    Dienst::abwesenheit((int)$cleo['id'], $tag, $tag, $w);
    return "a$w-$d";
};
$post = static function () use ($dir): array { $o = array_map(static fn($f) => json_decode((string)file_get_contents($f), true), glob("$dir/ausgang/*.json") ?: []); array_map('unlink', glob("$dir/ausgang/*.json") ?: []); return $o; };
$frage = static fn(array $m, string $key) => Einspringen::fragen($k, $key, 0, 'neu', (int)$m['id'], 0, $erika);
$stand = static fn(array $m, string $key): string => Einspringen::zurLuecke($key)[(int)$m['id']]['stand'] ?? '';

$key = $luecke();
check(Einspringen::art() === '' && fehler(fn() => $frage($dora, $key), 'ausgeschaltet') && $post() === [], 'Vorgabe aus: nichts geht hinaus');
check(fehler(fn() => Einspringen::einstellen('fax'), 'Weg wählen'), 'unbekannter Weg');
Einspringen::einstellen('sms');

// Ohne Briefkasten: SMS an die Handynummer, sonst E-Mail; nie Name oder Grund der fehlenden Person
$frage($dora, $key); $frage($emma, $key);
$p = $post();
usort($p, static fn($a, $b) => $b['art'] <=> $a['art']);
check(array_column($p, 'art') === ['sms', 'mail'] && $p[0]['an'] === '+491701234567' && str_starts_with($p[0]['text'], 'Praxis Beispiel: Können Sie einspringen? Mi 09.06., 8:00–12:00 Uhr. Das ist freiwillig.') && $p[1]['an'] === ['emma@example.org'], 'je Person ihr Weg: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
check(!str_contains((string)json_encode($p, JSON_UNESCAPED_UNICODE), 'Cleo') && !str_contains((string)json_encode($p), 'krank'), 'wer fehlt und warum, steht nie in der Nachricht');
check(fehler(fn() => $frage($dora, $key), 'schon gefragt') && fehler(fn() => $frage($fay, $key), 'fehlt eine Handynummer') && fehler(fn() => $frage($cleo, $key), 'passt inzwischen nicht mehr') && fehler(fn() => $frage($dora, 'a9-9'), 'schon besetzt') && $post() === [], 'nicht doppelt, nicht ohne Weg, nicht der Fehlenden');

// Antworten: nur die eigene; eine Zusage trägt nichts ein
$a = Einspringen::fuer((int)$dora['id'])[0];
check(fehler(fn() => Einspringen::antworten($a['id'], (int)$emma['id'], true), 'erledigt'), 'fremde Anfrage nicht beantwortbar');
Einspringen::antworten($a['id'], (int)$dora['id'], true);
check($stand($dora, $key) === 'ja' && $stand($emma, $key) === 'geschickt' && Luecken::eine($key) !== null && Dienst::amTag((int)$dora['id'], $tag) === [], 'Zusage wartet auf die Leitung');
Einspringen::abgleichen($k);
check($post() === [], 'solange die Lücke offen ist, kein Bescheid');

// Besetzt: erst nach zwei Minuten Bescheid (Rückgängig), dann je Person der richtige, nur einmal
Luecken::fuellen($key, 0, 'neu', (int)$dora['id'], 0);
Einspringen::abgleichen($k);
check($post() === [] && Einspringen::fuer((int)$emma['id']) === [], 'noch kein Bescheid, aber nichts mehr zu beantworten');
Dienst::loeschen((int)Dienst::amTag((int)$dora['id'], $tag)[0]['id']);
Zeiten::$jetzt += 300; Einspringen::abgleichen($k);
check($post() === [] && $stand($dora, $key) === 'ja' && count(Einspringen::fuer((int)$emma['id'])) === 1, 'zurückgenommen: niemand hat etwas gehört');
Luecken::fuellen($key, 0, 'neu', (int)$dora['id'], 0);
Einspringen::abgleichen($k); Zeiten::$jetzt += 130; Einspringen::abgleichen($k);
$p = array_column($post(), 'text', 'art');
check(str_contains($p['sms'] ?? '', 'Sie sind eingetragen: Mi 09.06.') && str_contains($p['mail'] ?? '', 'hat sich erledigt'), 'Bescheid: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
Zeiten::$jetzt += 600; Einspringen::abgleichen($k);
check($post() === [], 'nur einmal');

// Mit Briefkasten: Auftrag an das Modul Fragebogen, Stand und Antwort zurück
$tag = '2027-06-10';
$key = (static function () use ($cleo, $erika): string {
    $d = Dienst::speichern(0, $cleo, ['datum' => '2027-06-10', 'von' => '8', 'bis' => '12']);
    $w = Urlaub::beantragen($cleo, ['art' => 'krank', 'von' => '2027-06-10', 'bis' => '2027-06-10'], $erika, true);
    Dienst::abwesenheit((int)$cleo['id'], '2027-06-10', '2027-06-10', $w);
    return "a$w-$d";
})();
file_put_contents("$dir/fragebogen/einspringen-bereit.json", json_encode(['format' => 1, 'zeit' => time(), 'sms' => true, 'mail' => false]));
$a = $frage($dora, $key); $b = $frage($emma, $key);
$datei = "$dir/fragebogen/einspringen/{$a['id']}.json";
$auf = json_decode((string)file_get_contents($datei), true);
check($a['online'] && $a['stand'] === 'wartet' && $auf['an'] === '+491701234567' && str_ends_with($auf['text'], '{{link}}') && !str_contains((string)json_encode($auf, JSON_UNESCAPED_UNICODE), 'Dora') && substr(sprintf('%o', fileperms($datei)), -3) === '660', 'Auftrag mit Link, ohne Namen');
check(!$b['online'] && count($post()) === 1, 'ohne E-Mail im Fragebogen schickt Personal selbst');
mkdir("$dir/fragebogen/einspringen-antwort");
$melden = static function (string $id, string $art, array $d) use ($dir): void { file_put_contents("$dir/fragebogen/einspringen-antwort/$id.$art.json", json_encode(['format' => 1, 'kennung' => $id, 'zeit' => 1] + $d)); };
unlink($datei);
$melden($a['id'], 'stand', ['ok' => true]); $melden($a['id'], 'antwort', ['ja' => false]); $melden(str_repeat('0', 16), 'antwort', ['ja' => true]);
Einspringen::abgleichen($k);
check($stand($dora, $key) === 'nein' && (glob("$dir/fragebogen/einspringen-antwort/*") ?: []) === [] && count(Einspringen::liste()) === 4, 'Antwort über den Link übernommen, Fremdes verworfen');
// Zurückziehen: Bescheid nur, wenn die Frage hinausging und nicht schon abgesagt ist
Einspringen::zurueckziehen($a['id']); Einspringen::zurueckziehen($b['id']);
check($stand($dora, $key) === '', 'nach dem Zurückziehen wieder fragbar');
$c = $frage($dora, $key);
Einspringen::zurueckziehen($c['id']);
check(!is_file("$dir/fragebogen/einspringen/{$c['id']}.json"), 'noch nicht verschickt: Auftrag weg');
Zeiten::$jetzt += 200; Einspringen::abgleichen($k);
$p = $post();
check(count($p) === 1 && $p[0]['an'] === ['emma@example.org'] && str_contains($p[0]['text'], 'hat sich erledigt'), 'Bescheid nur an Emma');
$d = $frage($dora, $key);
$melden($d['id'], 'stand', ['ok' => false, 'meldung' => 'SMS-Text ist zu lang.']); Einspringen::abgleichen($k);
check($stand($dora, $key) === 'fehler' && str_contains(Einspringen::standText(Einspringen::zurLuecke($key)[(int)$dora['id']]), 'zu lang'), 'gescheiterter Versand sichtbar');
$e = $frage($dora, $key);
check($e['stand'] === 'wartet' && !in_array('fehler', array_column(Einspringen::liste(), 'stand'), true), 'danach noch einmal fragbar, der Fehler ist weg');
// Fragebogen holt den Auftrag nicht ab: nach zehn Minuten sagen, die Nachricht geht nicht mehr hinaus
Zeiten::$jetzt += 700; Einspringen::abgleichen($k);
check($stand($dora, $key) === 'fehler' && !is_file("$dir/fragebogen/einspringen/{$e['id']}.json") && $post() === [], 'nicht abgeholt: gemeldet statt endlos „wird verschickt“');
// Ohne Link gefragt; danach ausgeschaltet: Der Bescheid geht trotzdem hinaus. Lücke wieder offen: noch einmal fragbar
unlink("$dir/fragebogen/einspringen-bereit.json");
$e = $frage($dora, $key); Einspringen::antworten($e['id'], (int)$dora['id'], true); $post();
Einspringen::einstellen('');
Luecken::fuellen($key, 0, 'neu', (int)$dora['id'], 0);
Einspringen::abgleichen($k); Zeiten::$jetzt += 130; Einspringen::abgleichen($k);
$p = $post();
check(count($p) === 1 && str_contains($p[0]['text'], 'Sie sind eingetragen'), 'Bescheid auch nach dem Ausschalten');
Dienst::loeschen((int)Dienst::amTag((int)$dora['id'], $tag)[0]['id']);
Einspringen::einstellen('sms');
check($stand($dora, $key) === '' && $frage($dora, $key)['stand'] === 'geschickt', 'Lücke wieder offen: noch einmal fragbar');
// Fehlen zwei Personen, bleibt die Lücke nach der ersten offen: Die Eingetragene bekommt trotzdem Bescheid, die andere bleibt gefragt
$post();
$fr = '2027-06-11';
Speicher::einstellen('urlaub_mindest_mfa', '3'); Urlaub::vergessen();
$fd = Dienst::speichern(0, $fay, ['datum' => $fr, 'von' => '8', 'bis' => '12']);
$key = "mmfa-$fr";
$frage($dora, $key); $frage($emma, $key);
check(count($post()) === 2, 'zwei gefragt');
Dienst::speichern(0, $dora, ['datum' => $fr, 'von' => '8', 'bis' => '12']);
Einspringen::abgleichen($k); Zeiten::$jetzt += 130; Einspringen::abgleichen($k);
$p = $post();
check(Luecken::eine($key) !== null && count($p) === 1 && $p[0]['art'] === 'sms' && str_contains($p[0]['text'], 'Sie sind eingetragen') && $stand($emma, $key) === 'geschickt', 'Bescheid bei noch offener Lücke: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
// Fällt am selben Tag noch jemand aus, steht im Plan nur noch dieser Ausfall: Emma darf kein „hat sich erledigt“ bekommen
$w = Urlaub::beantragen($fay, ['art' => 'krank', 'von' => $fr, 'bis' => $fr], $erika, true);
Dienst::abwesenheit((int)$fay['id'], $fr, $fr, $w);
check(Luecken::eine($key) === null && Luecken::eine("a$w-$fd") !== null, 'nur noch der Ausfall steht da');
Einspringen::abgleichen($k); Zeiten::$jetzt += 130; Einspringen::abgleichen($k);
check($post() === [] && $stand($emma, $key) === 'geschickt', 'weiter gefragt, kein falscher Bescheid');
$melden(str_repeat('0', 16), 'antwort', ['ja' => true]);
Zeiten::$jetzt = (int)strtotime('2027-06-12 07:00');
Einspringen::abgleichen($k);
check(Einspringen::liste() === [] && Speicher::einstellung('einspringen_anfragen', '') === '[]' && (glob("$dir/fragebogen/einspringen-antwort/*") ?: []) === [] && $post() === [], 'nach dem Tag ist nichts mehr gemerkt');
echo "personal: Einspringen in Ordnung\n";
