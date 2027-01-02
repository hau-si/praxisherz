<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// „Antworten“ mit mehreren Wegen, KIM zu Anliegen, die nicht per KIM kamen, und PDFs dazu. Nur erfundene Daten; das Modul Dokumente ist nachgestellt.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/zentral.php';
use PraxisherzTelefon\{Anlage, Ansicht, Kim, KimAnhang, Sofort, Vorgaenge};

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { if (!(error_reporting() & $no)) return false; throw new ErrorException($msg, 0, $no, $file, $line); });
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function wirft(callable $f, string $msg, string $text = ''): void {
    try { $f(); } catch (InvalidArgumentException $e) { if ($text === '' || str_contains($e->getMessage(), $text)) return; fwrite(STDERR, "FEHLER: $msg (Meldung: {$e->getMessage()})\n"); exit(1); }
    fwrite(STDERR, "FEHLER: $msg\n"); exit(1);
}

$dir = sys_get_temp_dir() . '/tf-kimneu-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'verbindungen', 'ax/kim', 'patienten', 'eingang'] as $o) mkdir("$dir/$o", 0700, true);
file_put_contents("$dir/schluessel/telefon.key", bin2hex(random_bytes(32)));
register_shutdown_function(static function () use ($dir) { exec('rm -r ' . escapeshellarg($dir)); });
Anlage::$data = "$dir/daten";
Vorgaenge::$austauschDokumente = "$dir/ax";
Vorgaenge::$austauschHomepage = "$dir/fehlt";
Vorgaenge::$eingangSms = "$dir/fehlt/eingang";
putenv('PRAXISHERZ_ASTERISK=/bin/false');
$server = ['PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_CSRF' => 'c' . str_repeat('0', 31), 'PRAXISHERZ_PRAXIS' => rawurlencode((string)json_encode(['name' => 'Praxis Dr. med. Erika Beispiel'])), 'REQUEST_URI' => '/telefon/'];
$k = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel'] + $server, "$dir/verbindungen", "$dir/schluessel");
$k2 = new PraxisherzModul('telefon', ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster'] + $server, "$dir/verbindungen", "$dir/schluessel");
$GLOBALS['tf_test_modul'] = $k;
Vorgaenge::schluesselSicherstellen($k);
$verzeichnis = static fn(callable $f): mixed => zentral("$dir/patienten", $f);
$heim = ['name' => 'Pflegeheim Beispiel', 'gruppe' => 'Pflege', 'telefon' => '030 1234595', 'kim' => 'heim@beispiel.kim.telematik'];
$rid = $verzeichnis(static fn($v) => $v::speichern(0, $heim, 'fest', 'Test'));
$verzeichnis(static fn($v) => $v::speichern(0, ['name' => 'Praxis Ohne', 'gruppe' => 'Kollegen', 'telefon' => '030 1234596'], 'fest', 'Test'));
$pat = $verzeichnis(static fn($v) => $v::speichern(0, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.02.1960', 'handy' => '0170 1234567'], 'patient', 'Test'));

$paar = sodium_crypto_box_keypair();
$kann = static function (array $mehr) use ($dir, $paar): void {
    file_put_contents("$dir/ax/kim/dokumente.json", json_encode($mehr + ['format' => 1, 'pub' => base64_encode(sodium_crypto_box_publickey($paar)), 'senden' => true, 't2med' => false]));
};
$auftraege = static fn(): array => array_map(static fn(string $f): string => basename($f, '.json'), glob("$dir/ax/kim/auftraege/*.json") ?: []);
$lies = static function (string $job) use ($dir, $paar): array {
    $a = json_decode((string)file_get_contents("$dir/ax/kim/auftraege/$job.json"), true);
    return ['box' => json_decode((string)sodium_crypto_box_seal_open(base64_decode($a['box']), $paar), true)] + $a;
};
$anruf = static fn(string $tel, array $mehr = []): string => Vorgaenge::anlegen($k, $mehr + ['art' => 'rueckruf', 'text' => 'Bitte Medikamentenplan schicken.', 'telefon' => $tel]);
$seite = static function (string $id, ?array $patient = null) use ($k): string {
    Ansicht::$admin = true;
    $v = Vorgaenge::eins($k, $id);
    return Ansicht::start([$v], 'neu', Vorgaenge::anzahl(), $v, ['csrf' => $k->csrf(), 'sms' => ['bereit' => true, 'mail_bereit' => true, 'praxis' => 'Praxis Beispiel'], 'ich' => 'anna', 'waehlen' => true, 'zugeordnet' => $patient, 'patienten' => [], 'fertig' => Sofort::angebote($k, $v)], null, null);
};
$wege = static function (string $html): array {
    preg_match_all('/<button type="button" data-weg="(\w+)" aria-pressed="(true|false)"( hidden)?>/', $html, $m, PREG_SET_ORDER);
    $aus = [];
    foreach ($m as $x) $aus[] = ($x[2] === 'true' ? '*' : '') . $x[1] . (isset($x[3]) ? '-' : '');
    return $aus;
};
$pdf = static fn(string $s): string => "%PDF-1.4\n$s\n%%EOF\n";

// ---- Wegwahl: ohne „neu“ kein KIM, mit „neu“ vorgewählt; Standardweg aus dem Verzeichnis
$id = $anruf('030 1234595');
$kann([]);
check(!in_array('*kim', $wege($seite($id)), true) && !str_contains($seite($id), 'data-kim-suche'), 'älteres Dokumente: kein KIM zu einem Anruf');
$kann(['neu' => true, 'anhaenge' => 2, 'anhang_max' => 400]);
$html = $seite($id);
check($wege($html) === ['*kim'] && str_contains($html, 'name="kim_an" value="heim@beispiel.kim.telematik"') && str_contains($html, 'value="' . Kim::BETREFF . '"') && str_contains($html, 'data-tf-pdf') && !str_contains($html, 'data-kim-suche'), 'Heim mit KIM-Adresse: KIM vorgewählt: ' . json_encode($wege($html)));
check(substr_count($html, '</svg>Antworten</button>') === 1 && preg_match('/class="primary[^>]*>(?:<svg.*?<\/svg>)?Zurückrufen/s', $html) === 1, '„Antworten“ steht neben „Zurückrufen“');
$ohne = $anruf('030 1234596');
$html = $seite($ohne);
check($wege($html) === ['kim-'] && str_contains($html, 'data-kim-suche data-name="Praxis Ohne"') && str_contains($html, 'data-tf-kim-fehlt') && preg_match('/data-antwort-auf="tf-schreiben"[^>]* hidden>/', $html) === 1, 'Praxis ohne KIM-Adresse: nur die Suche, „Antworten“ wartet');
$fremd = $anruf('030 5557799');
$html = $seite($fremd);
check(str_contains($html, 'tf-kontakt-neu" data-kim-suche data-telefon="') && str_contains($html, 'Als Kontakt anlegen</button>') && !str_contains($html, 'KIM-Adresse suchen'), 'Unbekannter Anrufer: „Als Kontakt anlegen“');
$max = $anruf('0170 1234567', ['nummer' => '4711']);
$eintrag = $verzeichnis(static fn($v) => $v::eintrag($pat));
$html = $seite($max, $eintrag);
check($wege($html) === ['*sms'] && !str_contains($html, 'data-kim-suche') && !str_contains($html, 'tf-kim'), 'Patient: SMS, nie KIM, nie „Als Kontakt anlegen“');
$verzeichnis(static fn($v) => $v::speichern($pat, ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburt' => '01.02.1960', 'handy' => '0170 1234567', 'antwortweg' => 'telefon'], 'patient', 'Test'));
$rezept = Vorgaenge::anlegen($k, ['art' => 'rezept', 'text' => 'Ramipril', 'telefon' => '0170 1234567', 'nummer' => '4711']);
check(preg_match('/class="primary[^>]*>(?:<svg.*?<\/svg>)?Zurückrufen/s', $seite($rezept, $verzeichnis(static fn($v) => $v::eintrag($pat)))) === 1, 'Standardweg Telefon: „Zurückrufen“ ist hervorgehoben');

// ---- PDFs: nur PDF, Zahl und Größe begrenzt, nur für dieses Formular und diese Person, nie lesbar abgelegt
$job = bin2hex(random_bytes(16));
wirft(static fn() => KimAnhang::dazu($k, $job, $id, 'a.pdf', 'PK kein PDF'), 'kein PDF', 'kein PDF');
$eins = KimAnhang::dazu($k, $job, $id, "../Plan\n1.PDF", $pdf('Plan eins'));
check(count($eins) === 1 && !str_contains($eins[0]['name'], '/') && str_ends_with($eins[0]['name'], '.pdf'), 'Name bereinigt: ' . $eins[0]['name']);
wirft(static fn() => KimAnhang::dazu($k, $job, $id, 'gross.pdf', $pdf(str_repeat('x', 400))), 'zusammen zu groß', 'höchstens');
$zwei = KimAnhang::dazu($k, $job, $id, 'Plan 2.pdf', $pdf('Plan zwei'));
wirft(static fn() => KimAnhang::dazu($k, $job, $id, 'drei.pdf', $pdf('3')), 'mehr als erlaubt', 'Mehr als 2');
check(KimAnhang::liste($k2, $job, $id) === [] && KimAnhang::liste($k, $job, $ohne) === [], 'nur für diese Person und dieses Anliegen');
foreach (glob("$dir/daten/kim-anhang/*") as $f) check(!str_contains((string)file_get_contents($f), 'Plan'), 'Anhänge liegen nur verschlüsselt da');
check(count(KimAnhang::weg($k, $job, $id, $zwei[1]['nr'])) === 1, '✕ nimmt eins weg');
$zwei = KimAnhang::dazu($k, $job, $id, 'Plan 2.pdf', $pdf('Plan zwei'));

// ---- Auftrag „neu“
$neu = ['betreff' => 'Ihre Anfrage', 'an' => 'heim@beispiel.kim.telematik', 'rid' => $rid];
wirft(static fn() => Vorgaenge::kimSenden($k, $id, 'Text', $job, 0, 0, '', $neu), 'Anhänge anders als gezeigt', 'geändert');
wirft(static fn() => Vorgaenge::kimSenden($k, $id, 'Text', $job, 0, 0, KimAnhang::marken($zwei), ['betreff' => ' '] + $neu), 'ohne Betreff', 'Betreff');
wirft(static fn() => Vorgaenge::kimSenden($k, $id, 'Text', $job, 0, 0, KimAnhang::marken($zwei), ['an' => 'anders@beispiel.kim.telematik'] + $neu), 'andere Adresse als gezeigt');
wirft(static fn() => Vorgaenge::kimSenden($k, $max, 'Text', bin2hex(random_bytes(16)), 0, 0, '', $neu), 'ein Patient bekommt nie KIM');
check($auftraege() === [] && Vorgaenge::eins($k, $id)['kommentare'] === array_filter(Vorgaenge::eins($k, $id)['kommentare'], static fn($x) => $x['art'] !== 'kim'), 'Abgelehntes hinterlässt nichts');
check(Vorgaenge::kimSenden($k, $id, 'Der Plan liegt bei.', $job, 0, 0, KimAnhang::marken($zwei), $neu) && $auftraege() === [$job], 'Auftrag liegt bereit');
check(!Vorgaenge::kimSenden($k, $id, 'Der Plan liegt bei.', $job, 0, 0, KimAnhang::marken($zwei), $neu) && count($auftraege()) === 1, 'zweiter Klick tut nichts');
$a = $lies($job);
check($a['art'] === 'neu' && $a['kennung'] === $id && array_keys($a['box']['an']) === ['rid', 'bid', 'wert'] && $a['box']['an']['rid'] === $rid && $a['box']['an']['wert'] === hash('sha256', 'heim@beispiel.kim.telematik') && $a['box']['betreff'] === 'Ihre Anfrage', 'Empfänger nur als Verweis');
check(!str_contains((string)file_get_contents("$dir/ax/kim/auftraege/$job.json"), 'telematik') && !str_contains(json_encode($a['box']), 'telematik'), 'die Adresse steht nirgends im Auftrag');
foreach ($a['box']['anhaenge'] as $i => $x) {
    $roh = (string)sodium_crypto_box_seal_open((string)file_get_contents("$dir/ax/kim/anhaenge/$job-" . ($i + 1) . '.enc'), $paar);
    check($x['n'] === $i + 1 && hash('sha256', $roh) === $x['sha256'] && strlen($roh) === $x['groesse'] && str_starts_with($roh, '%PDF-'), 'Anhang ' . ($i + 1));
}
$html = $seite($id);
check(count($a['box']['anhaenge']) === 2 && str_contains($html, 'KIM-Nachricht an Pflegeheim Beispiel') && str_contains($html, 'Angehängt: ') , 'Verlauf nennt Empfänger und Anhänge');

// ---- Stand aus Dokumente: Zurückgekommenes liegt wieder unter „Neu“, nichts wird wiederholt
rename("$dir/ax/kim/auftraege/$job.json", "$dir/$job.inarbeit");
mkdir("$dir/ax/kim/stand", 0770);
Vorgaenge::abschliessen($k, $id, 'erledigt', 0);
file_put_contents("$dir/ax/kim/stand/$job.json", json_encode(['format' => 1, 'kennung' => $id, 'art' => 'neu', 'stand' => 'fehler', 'grund' => 'Empfänger hat sich geändert', 'zeit' => time()]));
Vorgaenge::einsammeln();
check(Vorgaenge::ort($id) === 'offen' && str_contains($seite($id), 'KIM-Nachricht') && $auftraege() === [], 'nicht hinaus: wieder unter „Neu“, kein zweiter Versand');

// ---- Anhänge: Umzug ins neue Formular, Vergessenes ist nach einem Tag weg
$b = bin2hex(random_bytes(16));
$c = bin2hex(random_bytes(16));
KimAnhang::dazu($k, $b, $ohne, 'x.pdf', $pdf('x'));
check(count(KimAnhang::umziehen($k, $b, $c, $ohne)) === 1 && KimAnhang::liste($k, $b, $ohne) === [] && count(KimAnhang::liste($k, $c, $ohne)) === 1, 'Anhänge ziehen mit um');
KimAnhang::aufraeumen(time() + 60);
check(count(KimAnhang::liste($k, $c, $ohne)) === 1, 'Frisches bleibt');
KimAnhang::aufraeumen(time() + KimAnhang::VERGESSEN + 60);
check(!is_dir("$dir/daten/kim-anhang"), 'Vergessenes und Abgeschicktes ist weg');
echo "kim_neu.php: alles in Ordnung\n";
