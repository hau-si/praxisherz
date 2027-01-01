<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul Dokumente: Was jede offene Seite jede Minute abfragt, liest nur Verzeichnisse der Datenbank und die Praxiszeiten nur einmal; Texterkennung mit ungepackten Seitenbildern.
// Gezählt werden Zugriffe, nie Zeit. Nur erfundene Daten.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/hilfe.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();      // Löschfristen: nichts eingestellt, es gelten die Vorgaben
use PraxisherzDokumente\{Dokumente, Faxen, Praxistage, Speicher, Verarbeitung};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
/** Merkt sich jede Abfrage. */
final class Abfrage extends PDOStatement {
    /** @var list<string> */
    public static array $alle = [];
    protected function __construct() { self::$alle[] = $this->queryString; }
}
/** Ordner „zaehl://…“: zählt, wie oft die Datei mit den Verbindungen der Basis gelesen wird. */
final class Zaehler {
    public static int $gelesen = 0;
    public static string $inhalt = '';
    /** @var resource|null */
    public $context;
    private int $stelle = 0;
    public function stream_open(string $pfad, string $modus, int $wahl, ?string &$offen): bool { self::$gelesen++; return true; }
    public function stream_read(int $n): string { $s = substr(self::$inhalt, $this->stelle, $n); $this->stelle += strlen($s); return $s; }
    public function stream_eof(): bool { return $this->stelle >= strlen(self::$inhalt); }
    public function stream_stat(): array { return []; }
    public function url_stat(string $pfad, int $wahl): array|false { return false; }
}
stream_wrapper_register('zaehl', Zaehler::class);
$paket = static fn(array $zu): string => (string)json_encode(['zeiten' => ['format' => 1, 'zu' => ['von' => date('Y-m-d', time() - 200 * 86400), 'bis' => date('Y-m-d', time() + 200 * 86400), 'tage' => $zu]]]);

if (($argv[1] ?? '') === 'seite') {      // eine Anfrage im Browser, eigener Prozess: Wie oft liest sie die Praxiszeiten?
    Speicher::$data = $argv[2];
    Zaehler::$inhalt = $paket([]);
    $_SERVER = ['REQUEST_URI' => '/dokumente/hinweise', 'REQUEST_METHOD' => 'GET', 'PRAXISHERZ_PFAD' => '/dokumente', 'PRAXISHERZ_BENUTZER' => 'erika', 'PRAXISHERZ_NAME' => 'Erika', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'eingang,vidieren', 'PRAXISHERZ_CSRF' => str_repeat('b', 64)] + $_SERVER;
    $GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', $_SERVER, 'zaehl://verbindungen', $argv[3]);
    register_shutdown_function(static function (): void { echo "\n", Zaehler::$gelesen; });
    require dirname(__DIR__) . '/public/index.php';
}
if (($argv[1] ?? '') === 'knapp') {      // Zwischenbilder über 4 MB gehen nicht: wie ein zu kleiner Arbeitsspeicher
    Speicher::$data = $argv[2];
    pcntl_signal(SIGXFSZ, SIG_IGN);
    posix_setrlimit(POSIX_RLIMIT_FSIZE, 4 << 20, 4 << 20);
    $lesen = new ReflectionMethod(Verarbeitung::class, 'seiteLesen');
    foreach ([['pgm'], ['pgm', 'png']] as $arten) echo json_encode($lesen->invoke(null, $argv[3], 1, $argv[4], false, microtime(true) + 120, $arten)['text']), "\n";
    exit(0);
}

$dir = sys_get_temp_dir() . '/dokumente-last-' . bin2hex(random_bytes(4));
foreach (['daten', 'schluessel', 'arbeit'] as $o) mkdir("$dir/$o", 0700, true);
$pid = getmypid();
register_shutdown_function(static function () use ($dir, $pid) { if (getmypid() === $pid) exec('rm -r ' . escapeshellarg($dir)); });
file_put_contents("$dir/schluessel/dokumente.key", str_repeat('ab', 32));
$kind = static function (string ...$w): string {
    $p = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', __FILE__, ...$w], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $r);
    $aus = (string)stream_get_contents($r[1]); $err = (string)stream_get_contents($r[2]); proc_close($p);
    check($err === '', "Meldung: $err");
    return $aus;
};
Speicher::$data = "$dir/daten";
Speicher::ordner('dateien');

// --- Praxiszeiten: je Anfrage einmal, gleich wie viele Dokumente warten; im Dienst gilt immer der aktuelle Stand ---
$neu = static function (int $tage, array $f = []): int {
    $f += ['quelle' => 'scan', 'datei' => 'x.pdf', 'eingang' => time() - $tage * 86400, 'status' => 'arzt', 'arzt' => 'erika', 'arzt_zeit' => time() - $tage * 86400];
    Speicher::pdo()->prepare('INSERT INTO dokumente (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    return (int)Speicher::pdo()->lastInsertId();
};
$seite = static function () use ($kind, $dir): array { $z = explode("\n", $kind('seite', "$dir/daten", "$dir/schluessel")); return [(int)array_pop($z), (array)json_decode(implode("\n", $z), true)['hinweise']]; };
$erstes = $neu(3);
[$wenig, $h] = $seite();
check($h[0]['marke'] === '1 wartet länger als einen Tag', 'ein Dokument wartet: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
for ($i = 0; $i < 25; $i++) $neu(5 + $i, ['frist' => date('Y-m-d', time() + (5 + $i) * 86400)]);
[$viel, $h] = $seite();
check($h[0]['marke'] === '26 warten länger als einen Tag', 'alle warten: ' . json_encode($h, JSON_UNESCAPED_UNICODE));
check($viel === $wenig, "Verbindungen der Basis bei einem wartenden Dokument $wenig-mal gelesen, bei 26 und Fristen $viel-mal");
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', [], 'zaehl://verbindungen', "$dir/schluessel");
Zaehler::$inhalt = $paket([]);
check(!Praxistage::$merken, 'nur Seiten merken sich etwas');
$tag = date('Y-m-d', time() + 86400);
check(Praxistage::offen($tag), 'offen laut Paket');
Zaehler::$inhalt = $paket([$tag]);
check(!Praxistage::offen($tag) && Praxistage::ab($tag) === Praxistage::plus($tag, 1), 'Dienst: Eine Schließung während des Laufs gilt sofort');
Zaehler::$gelesen = 0;
Praxistage::seit(Praxistage::plus($tag, -40), $tag);
check(Zaehler::$gelesen === 1, 'einmal zählen, einmal lesen: ' . Zaehler::$gelesen);

// --- Datenbank: kein Durchlauf durch die Dokumente selbst, auch nicht für „Frühere Dokumente“ ---
$pdo = Speicher::pdo();
$pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Abfrage::class]);
Dokumente::hinweise(['eingang' => true, 'vidieren' => true, 'fax' => true, 'admin' => true], 'erika', '/dokumente', 'Erika');
Faxen::hinweise('/dokumente');
Dokumente::stand();
$d = Dokumente::eins($erstes);
foreach ([['p_pid' => 'abc'], ['p_nummer' => '0012'], ['p_nachname' => 'Beispiel', 'p_geb' => '1970-04-01']] as $x) Dokumente::fruehere($x + $d);
$abfragen = array_values(array_unique(array_filter(Abfrage::$alle, static fn(string $q): bool => str_contains($q, 'FROM dokumente'))));
check(count($abfragen) >= 10, 'Abfragen gesehen: ' . count($abfragen));
foreach ($abfragen as $q) foreach ($pdo->query('EXPLAIN QUERY PLAN ' . $q)->fetchAll(PDO::FETCH_ASSOC) as $z)
    check(preg_match('/^SCAN (dokumente|d)\b(?! USING COVERING INDEX)/', $z['detail']) !== 1, 'liest alle Dokumente: ' . $z['detail'] . ' bei ' . $q);
$plan = implode(' ', array_column($pdo->query("EXPLAIN QUERY PLAN SELECT status, (status IN ('offen','vidiert') AND wieder > '2026-12-27' AND fehler = '') AS s, COUNT(*) n, SUM(dringend) d FROM dokumente WHERE mail_ordner = 0 OR status = 'arzt' GROUP BY status, s")->fetchAll(PDO::FETCH_ASSOC), 'detail'));
check(str_contains($plan, 'COVERING INDEX dokumente_zahlen'), "Zähler ohne Zugriff auf die Dokumente: $plan");
// „Frühere Dokumente“ findet weiter dasselbe: genau diese Nummer, führende Nullen zählen
$f = ['status' => 'erledigt', 'p_nachname' => 'Beispiel', 'p_vorname' => 'Anna', 'p_geb' => '1970-04-01'];
[$a, $b, $c] = [$neu(40, $f + ['p_nummer' => '0012']), $neu(41, $f + ['p_nummer' => '12']), $neu(42, $f + ['p_pid' => 'abc'])];
$find = static fn(array $x): array => array_column(Dokumente::fruehere($x + ['p_vorname' => 'Anna', 'p_nachname' => 'Beispiel', 'p_geb' => '1970-04-01'] + $d), 'id');
check($find(['p_nummer' => '0012']) === [$a] && $find(['p_nummer' => '12']) === [$b] && $find(['p_pid' => 'abc']) === [$c] && $find([]) === [$a, $b, $c], 'frühere Dokumente: ' . json_encode([$find(['p_nummer' => '0012']), $find(['p_nummer' => '12']), $find(['p_pid' => 'abc']), $find([])]));

// Gleichzeitig Vidiertes steht unter „Von mir vergeben“ in fester Reihenfolge, gleich welches Verzeichnis die Datenbank nimmt
$v = ['status' => 'vidiert', 'vidiert_von' => 'erika', 'vidiert_name' => 'Erika', 'vidiert_zeit' => time() - 600, 'vidiert_notiz' => 'Termin vereinbaren'];
$gleich = [$neu(3, $v + ['art' => 'labor']), $neu(2, $v + ['art' => 'arztbrief', 'frist' => '2026-01-02']), $neu(4, $v + ['art' => 'arztbrief'])];
check(array_column(Dokumente::aufgabenVergeben('Erika', 'erika')['offen'], 'dokument') === $gleich, 'gleichzeitig Vidiertes: ' . json_encode(array_column(Dokumente::aufgabenVergeben('Erika', 'erika')['offen'], 'dokument')));

// --- Seitenbilder der Texterkennung ---
foreach (['/usr/bin/gs', '/usr/bin/qpdf', '/usr/bin/pdftotext', '/usr/bin/tesseract'] as $p) if (!is_executable($p)) { echo "dokumente: Abfragen sparsam ok, Seitenbilder übersprungen ($p fehlt)\n"; exit(0); }
$bild = "$dir/arbeit/b";
$ganz = static function (string $s) use ($bild): bool { file_put_contents($bild, $s); return Verarbeitung::bildGanz($bild); };
$pgm = "P5\n# erfunden\n40 30\n255\n" . str_repeat("\x0a", 1200);
check($ganz($pgm) && !$ganz(substr($pgm, 0, -1)) && !$ganz($pgm . 'x') && !$ganz('') && !$ganz(str_repeat('x', 5000)) && !$ganz("P5\n40 30\n65535\n" . str_repeat('x', 1200)), 'PGM: genau so viele Bildpunkte wie im Kopf');
$png = dk_scan_png("$dir/arbeit", ['Befund']);
check($ganz($png) && !$ganz(substr($png, 0, -20)), 'PNG: nur mit Schluss');
unlink($bild);
check(!Verarbeitung::bildGanz($bild), 'kein Bild');
$zeilen = ['Klinikum Beispielstadt', 'Entlassbrief vom 12.12.2026', '', 'Patientin Erika Mustermann, geboren am 01.04.1970', 'Die Echokardiographie war unauffaellig.', 'Kontrolle in drei Monaten empfohlen.'];
file_put_contents("$dir/scan.pdf", Verarbeitung::alsPdf(dk_scan_png("$dir/arbeit", $zeilen)));
$lesen = new ReflectionMethod(Verarbeitung::class, 'seiteLesen');
$o = [];
foreach (['pgm', 'png'] as $art) {
    $e = $lesen->invoke(null, "$dir/scan.pdf", 1, "$dir/arbeit", false, microtime(true) + 120, [$art]);
    check($e['bild'] && is_file($e['ebene']) && !glob("$dir/arbeit/seite.*"), "$art: gelesen, Bild weg");
    exec('/usr/bin/pdftotext -layout ' . escapeshellarg($e['ebene']) . ' ' . escapeshellarg("$dir/arbeit/$art.txt"));
    exec('/usr/bin/pdfinfo ' . escapeshellarg($e['ebene']) . ' | grep "Page size"', $masse[$art]);
    $o[$art] = [$e['text'], (string)file_get_contents("$dir/arbeit/$art.txt")];
}
check($o['pgm'] === $o['png'] && $masse['pgm'] === $masse['png'] && str_contains($o['pgm'][0], 'Echokardiographie') && str_contains($o['pgm'][1], 'Echokardiographie'), 'Text und Textebene wie mit PNG: ' . json_encode([$o, $masse], JSON_UNESCAPED_UNICODE));
check((new ReflectionClassConstant(Verarbeitung::class, 'MALEN'))->getValue() === ['pgm', 'png'], 'zuerst ungepackt');
if (function_exists('pcntl_signal') && function_exists('posix_setrlimit')) {
    [$nurPgm, $dannPng] = array_map(static fn(string $z): mixed => json_decode($z, true), explode("\n", trim($kind('knapp', "$dir/daten", "$dir/scan.pdf", "$dir/arbeit"))));
    check($nurPgm === null && $dannPng === $o['png'][0], 'kein Platz für das ungepackte Bild: nie ein halbes lesen, dafür gepackt: ' . json_encode([$nurPgm, $dannPng]));
    check(!glob("$dir/arbeit/seite.*"), 'keine Reste');
}
echo "dokumente: Abfragen und Texterkennung sparsam ok\n";
