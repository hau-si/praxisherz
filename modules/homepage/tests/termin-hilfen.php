<?php
declare(strict_types=1);
// Gemeinsam für termin-plugin.php und termin-arten.php: Plugin im nachgebauten WordPress, erfundene Sendungen und Übertragungen, eigene MariaDB. Nur erfundene Daten.
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
if (getenv('WP_DB_WARTEN')) for ($t = 0; $t < 300 && !@mysqli_connect('localhost', 'root', '', 'wp', 0, (string)getenv('WP_DB_SOCKET')); $t++) usleep(100000);
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';

const PLUGIN = __DIR__ . '/../wordpress/praxisherz-hinweise';
function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
function kennung(): string { return bin2hex(random_bytes(16)); }
function paket(): array { return ['v' => 2, 'epk' => base64_encode(random_bytes(32)), 'kem' => base64_encode(random_bytes(1088)), 'iv' => base64_encode(random_bytes(12)), 'ct' => base64_encode(random_bytes(PRAXISHERZ_TERMIN_CT))]; }
/** Was der Browser schickt, mit gelöster Rechenaufgabe und einem $alter Sekunden alten Ticket. */
function sendung(string $id, string $platz, int $alter = 10): array {
    $ticket = praxisherz_anfrage_ticket(time() - $alter);
    for ($n = 0; !praxisherz_anfrage_pow_ok($ticket, (string)$n, PRAXISHERZ_ANFRAGE_BITS); $n++);
    return ['ticket' => $ticket, 'zahl' => (string)$n, 'webseite' => '', 'buchung' => $id, 'platz' => $platz] + paket();
}
function ip(): string { return '2001:db8:' . dechex(random_int(0, 65535)) . ':' . dechex(random_int(0, 65535)) . '::1'; }
function senden(string $id, string $platz, ?string $ip = null, array $anders = [], int $alter = 10): string { return praxisherz_termin_annehmen($anders + sendung($id, $platz, $alter), time(), $ip ?? ip()); }
/** Angebot: je Eintrag [Minuten ab jetzt, Kästchen]; Platz = Beginn.Dauer wie im Kalender. */
function zeit(int $minuten, array $zellen, int $dauer = 5): array {
    $b = intdiv(time(), 60) * 60 + $minuten * 60;
    return ['platz' => $b . '.' . $dauer, 'beginn' => $b, 'ende' => $b + $dauer * 60, 'bis' => $b - 15 * 60, 'zellen' => $zellen];
}
function lauf(): int { static $l = 0; return $l = max($l + 1, (int)(microtime(true) * 1000)); }
const TEXTE = ['anlaesse' => [['id' => 1, 'name' => 'Erkältung oder Husten', 'symbol' => 'virus', 'woerter' => ['grippe', 'schnupfen']], ['id' => 2, 'name' => 'Etwas anderes Akutes', 'symbol' => 'notiz', 'woerter' => []]],
    'notfall' => ['brustschmerz', 'atemnot'], 'krise' => ['suizid'], 'rezept' => ['dauermedikament'], 'ueberweisung' => ['facharzt'], 'hinweis' => 'Bitte Maske mitbringen.', 'telefon' => '030 23125100'];
function uebertragung(array $angebot, array $mehr = []): array {
    return $mehr + ['format' => 1, 'lauf' => lauf(), 'folge' => (int)(microtime(true) * 1000), 'gilt' => 900, 'buchen' => true, 'schluessel' => $GLOBALS['oeffentlich'], 'angebot' => $angebot, 'texte' => TEXTE, 'quittung' => [], 'frei' => []];
}
function abgleich(array $angebot, array $mehr = [], ?int $jetzt = null): array { return praxisherz_termine_abgleichen(uebertragung($angebot, $mehr), $jetzt ?? time())[0]; }
function frei(): array { return praxisherz_termin_frei_route(null)->data; }
function zahl(string $sql): int { return (int)$GLOBALS['wpdb']->get_var($sql); }
/** Jede Buchung hat genau ihre Kästchen, kein Kästchen gehört einer Buchung, die es nicht gibt. */
function stimmig(array $angebot): bool {
    $soll = array_column($angebot, 'zellen', 'platz');
    foreach ($GLOBALS['wpdb']->get_results("SELECT buchung, platz FROM wp_praxisherz_termin WHERE platz <> ''") as $b) {
        $ist = $GLOBALS['wpdb']->get_col("SELECT zelle FROM wp_praxisherz_termin_zelle WHERE buchung = '{$b['buchung']}' ORDER BY zelle");
        $s = $soll[$b['platz']];
        sort($s);
        if ($ist !== $s) return false;
    }
    return zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle z LEFT JOIN wp_praxisherz_termin t ON t.buchung = z.buchung WHERE t.buchung IS NULL') === 0;
}
function leeren(): void { foreach (['wp_praxisherz_termin', 'wp_praxisherz_termin_zelle'] as $t) $GLOBALS['wpdb']->query("DELETE FROM $t"); $GLOBALS['wpdb']->query("DELETE FROM wp_options WHERE option_name LIKE 'praxisherz\\_af%'"); }
/** Mehrere Prozesse zugleich starten; liefert ihre Ausgaben. */
function prozesse(array $aufrufe, array $php = [], array $umgebung = []): array {
    $los = tempnam(sys_get_temp_dir(), 'los');
    $p = [];
    foreach ($aufrufe as $a) { $r = proc_open(array_merge([PHP_BINARY], $php, [realpath((string)$_SERVER['SCRIPT_FILENAME']), 'prozess'], array_map('strval', $a)), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr, null, $umgebung + ['LOS' => $los] + getenv()); $p[] = [$r, $rohr]; }
    usleep(count($aufrufe) > 1 ? 1500000 : 0);
    unlink($los);
    $aus = [];
    foreach ($p as [$r, $rohr]) { $aus[] = trim((string)stream_get_contents($rohr[1])) . trim((string)stream_get_contents($rohr[2])); proc_close($r); }
    return $aus;
}
function warten_auf_los(): void { while (getenv('LOS') && is_file((string)getenv('LOS'))) { usleep(200); clearstatcache(); } }
$oeffentlich = base64_encode('PHQ1' . str_repeat("\x07", 1216));
$paar = sodium_crypto_sign_seed_keypair(str_repeat("\x05", 32));

/** Eigene MariaDB starten (nur Socket) und $wpdb darauf umstellen; ohne MariaDB endet der Test mit einem Hinweis. $GLOBALS['server'] wird am Ende mit beendet. @return string Ordner */
function datenbank(string $was): string {
    if (!extension_loaded('mysqli')) { echo "PHP ohne mysqli – $was mit echter Datenbank übersprungen.\n"; exit(0); }
    mysqli_report(MYSQLI_REPORT_OFF);
    $ordner = getenv('PRAXISHERZ_TEST_DB') ?: sys_get_temp_dir() . '/hp-termin-' . bin2hex(random_bytes(4));
    if (!is_dir($ordner)) mkdir($ordner, 0700, true);
    $db = proc_open(['sh', __DIR__ . '/mariadb.sh', $ordner], [], $r);
    $ich = getmypid();
    register_shutdown_function(static function () use (&$db, $ordner, $ich) {
        if (getmypid() !== $ich) return;
        foreach ([$GLOBALS['server'] ?? null, $db] as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
        PraxisherzHomepage\Speicher::zuruecksetzen();
        exec('rm -r ' . escapeshellarg($ordner));
    });
    $da = static fn(): bool => ($m = @mysqli_connect('localhost', 'root', '', 'wp', 0, "$ordner/s")) && $m->query('SELECT 1 FROM wp_options LIMIT 1') !== false;
    for ($t = 0; $t < 400 && !$da(); $t++) {
        $s = proc_get_status($db);
        if (!$s['running'] && $s['exitcode'] === 77) { echo "MariaDB fehlt – $was mit echter Datenbank übersprungen.\n"; exit(0); }
        check($s['running'], 'MariaDB startet nicht: ' . substr((string)@file_get_contents("$ordner/mariadb.log") . @file_get_contents("$ordner/einrichten.log"), -800));
        usleep(100000);
    }
    putenv("WP_DB_SOCKET=$ordner/s");
    putenv('WP_DB_NAME=wp');
    $GLOBALS['wpdb'] = new Wpdb_Echt();
    return $ordner;
}
