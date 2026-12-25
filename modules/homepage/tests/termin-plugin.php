<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Modul homepage: Akuttermine im WordPress-Plugin. Gegen eine echte MariaDB (eigener Ordner, nur Socket): gleichzeitige Buchungen, Abgleich des
// Praxisservers, Abbrüche, Grenzen, Aufräumen, Webspaces ohne passende Tabellen; mit Node der ganze Weg Angebot → Buchung → Abholen → Quittung → Absage.
// Ohne MariaDB laufen nur die Prüfungen, die keine brauchen. Nur erfundene Daten.
// Aufruf mit „prozess <was> …“: ein einzelner Aufruf wie ein PHP-Prozess des Webservers (startet dieser Test selbst).
require dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require dirname(__DIR__) . '/src/bootstrap.php';
if (getenv('WP_DB_WARTEN')) for ($t = 0; $t < 300 && !@mysqli_connect('localhost', 'root', '', 'wp', 0, (string)getenv('WP_DB_SOCKET')); $t++) usleep(100000);
require __DIR__ . '/wp-nachbau.php';
require dirname(__DIR__) . '/wordpress/praxisherz-hinweise/praxisherz-hinweise.php';
use PraxisherzHomepage\{Anfragen, Homepage, Speicher};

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
    foreach ($aufrufe as $a) { $r = proc_open(array_merge([PHP_BINARY], $php, [__FILE__, 'prozess'], array_map('strval', $a)), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohr, null, $umgebung + ['LOS' => $los] + getenv()); $p[] = [$r, $rohr]; }
    usleep(count($aufrufe) > 1 ? 1500000 : 0);
    unlink($los);
    $aus = [];
    foreach ($p as [$r, $rohr]) { $aus[] = trim((string)stream_get_contents($rohr[1])) . trim((string)stream_get_contents($rohr[2])); proc_close($r); }
    return $aus;
}
function warten_auf_los(): void { while (getenv('LOS') && is_file((string)getenv('LOS'))) { usleep(200); clearstatcache(); } }
$oeffentlich = base64_encode('PHQ1' . str_repeat("\x07", 1216));
$paar = sodium_crypto_sign_seed_keypair(str_repeat("\x05", 32));

// ---- einzelne Aufrufe ----
if (($argv[1] ?? '') === 'prozess') {
    [, , $was] = $argv;
    if ($was === 'buchen') {      // ganze Annahme mit Ticket
        $d = sendung($argv[3], $argv[4]);
        warten_auf_los();
        $g = praxisherz_termin_annehmen($d, time(), ip());
        echo $g === '' ? 'ok' : $g;
    } elseif ($was === 'schleife') {     // immer wieder irgendeine Zeit buchen, bis die Datei verschwindet
        $n = ['ok' => 0, 'weg' => 0, 'zu' => 0];
        while (is_file($argv[3])) {
            clearstatcache();
            $plaetze = array_keys(praxisherz_termin_stand()['angebot'] ?? []);
            if (!$plaetze) { usleep(500); continue; }
            $g = praxisherz_termin_speichern(kennung(), (string)$plaetze[array_rand($plaetze)], paket(), time());
            $n[$g === '' ? 'ok' : $g]++;
        }
        echo json_encode($n);
    } elseif ($was === 'abbruch') {      // Prozess stirbt vor bzw. gleich nach dem COMMIT
        $nach = false;
        $wpdb->vorher = function (string $sql) use (&$nach, $argv) { if ($nach || ($sql === 'COMMIT' && $argv[5] === 'vor')) posix_kill(getmypid(), SIGKILL); if ($sql === 'COMMIT') $nach = true; };
        senden($argv[3], $argv[4]);
        echo 'lebt';
    } elseif ($was === 'getrennt') {     // die Datenbank trennt die Verbindung vor der Anweisung, die so beginnt
        $einmal = true;
        $wpdb->vorher = function (string $sql, $db) use (&$einmal, $argv) {
            if (!$einmal || strpos($sql, $argv[5]) !== 0) return;
            $einmal = false;
            $id = (int)$db->get_var('SELECT CONNECTION_ID()');
            mysqli_connect('localhost', 'root', '', 'wp', 0, (string)getenv('WP_DB_SOCKET'))->query("KILL $id");
            usleep(100000);
        };
        echo senden($argv[3], $argv[4]) ?: 'ok';
    } elseif ($was === 'angebot') {      // für tests/browser/test_termin_homepage.py: Homepage mit Akuttermin einrichten bzw. Angebot ersetzen
        $d = json_decode($argv[3], true);
        update_option('praxisherz_hinweise_signaturschluessel', bin2hex(sodium_crypto_sign_publickey($paar)));
        if (!get_option('test_schluessel')) update_option('test_schluessel', base64_encode('PHQ1' . sodium_crypto_scalarmult_base(random_bytes(32)) . PraxisherzHomepage\Mlkem::erzeugen()['ek']));
        if ($d['arten']) update_option('praxisherz_anfrage', ['schluessel' => get_option('test_schluessel'), 'arten' => $d['arten'], 'knopf' => true, 'termin' => $d['termin'] ?? '']); else delete_option('praxisherz_anfrage');
        praxisherz_ablage_aelter(PRAXISHERZ_ANFRAGE_ZAEHLER, 9999999999);   // alle Tests kommen vom selben Anschluss
        $a = praxisherz_termine_abgleichen(['schluessel' => get_option('test_schluessel'), 'angebot' => array_map(static fn($z) => ['platz' => (time() + $z) . '.5', 'beginn' => time() + $z, 'ende' => time() + $z + 300, 'bis' => time() + $z - 900, 'zellen' => ["b.$z"]], $d['zeiten'])] + $d + uebertragung([]), time())[0];
        echo json_encode($a);
    } elseif ($was === 'gesperrt') {     // hält den Stand gesperrt wie ein hängender Abgleich
        $wpdb->query('START TRANSACTION');
        praxisherz_termin_stand(' FOR UPDATE');
        touch($argv[3]);
        sleep(12);
    } elseif ($was === 'ohne') {         // Webspace ohne passende Tabellen bzw. ohne sodium: kein Angebot, alles andere läuft
        update_option('praxisherz_hinweise_signaturschluessel', bin2hex(sodium_crypto_sign_publickey($paar)));
        update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => ['rezept'], 'knopf' => true, 'termin' => '']);
        delete_option('praxisherz_termin');
        $vorher = praxisherz_anfrage_knopf();
        $z = zeit(60, ['1.1']);
        $a = abgleich([$z]);
        check($a['ok'] === false && $a['grund'] === $argv[3] && ($argv[3] !== 'tabellen' || $a['tabellen'] === false) && strlen($a['message']) > 20, 'Antwort: ' . json_encode($a));
        $f = frei();
        check($f['buchen'] === false && $f['zeiten'] === [], 'kein Angebot');
        check(praxisherz_termin_route(new WP_REST_Request(json_encode(sendung(kennung(), $z['platz'])), []))->data === ['ok' => false, 'grund' => 'zu'], 'Buchen sagt „zu“');
        check(praxisherz_anfrage_knopf() === $vorher && str_contains($vorher, 'value="rezept"') && !str_contains($vorher, 'ph-t-'), 'übrige Seite unverändert');
        check(praxisherz_anfrage_ticket_route(null)->status === 200, 'Online-Anfrage läuft weiter');
        echo 'gut';
    }
    exit(0);
}

$node = trim((string)shell_exec('command -v node')) !== '';
// ---- Seite ohne Akuttermin genau wie bisher; ohne Tabellen kein Angebot (Nachbau ohne echte Datenbank) ----
check(prozesse([['ohne', 'tabellen']]) === ['gut'], 'Webspace ohne Tabellen: ' . json_encode(prozesse([['ohne', 'tabellen']])));
check(praxisherz_termin_kachel() === '' && praxisherz_termin_formular('x', []) === '' && $wp_kurzcodes['praxisherz_termin']([]) === '' && praxisherz_anfrage_knopf() === '', 'nicht eingerichtet: nichts zu sehen');

// ---- Oberfläche (HTML) ----
update_option('praxisherz_termin', ['an' => true, 'telefon' => '030 23125100']);
check(praxisherz_anfrage_ticket_route(null)->status === 200, 'Tickets auch ohne Online-Anfrage');
$nur = praxisherz_anfrage_knopf();
check(str_contains($nur, '<span>Akuttermin</span></button>') && str_contains($nur, 'class="ph-anfrage ph-termin"') && !str_contains($nur, 'ph-af-huelle') && !str_contains($nur, 'class="ph-af"'), 'ohne Online-Anfrage zeigt das Fenster nur den Akuttermin');
update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => ['rezept', 'sonstiges'], 'knopf' => true, 'termin' => 'https://termine.example.org/']);
$beides = praxisherz_anfrage_knopf();
check(str_contains($beides, '<span>Termin · Rezept · Anfrage</span>') && strpos($beides, 'ph-t-kachel') < strpos($beides, 'ph-af-termin') && str_contains($beides, 'href="https://termine.example.org/"'), 'Kachel „Ich bin akut krank“ zuerst, der Link zur Terminbuchung bleibt');
// Alle anderen Termine: dieselbe Kachel mit dem Link der Praxis, neben dem Akuttermin mit eigener Vorgabe; eigene Texte gelten unverändert
check(str_contains($beides, '<b>' . PraxisherzHomepage\Texte::NEBEN_AKUT['af_termin'] . ' ') && str_contains($beides, '<small>' . PraxisherzHomepage\Texte::NEBEN_AKUT['af_termin_klein'] . '</small>') && !str_contains($beides, 'Termin buchen <svg') && !str_contains($beides, 'öffnet die Terminbuchung'), 'neben dem Akuttermin heißt sie „Andere Termine“');
foreach ([[['af_termin' => 'Vorsorge buchen'], '<b>Vorsorge buchen ', '<small>z. B. Vorsorge oder'], [['af_termin_klein' => 'nicht bei Beschwerden'], '<b>Andere Termine ', '<small>nicht bei Beschwerden</small>'], [['af_termin_klein' => ''], '<b>Andere Termine ', '</b></span></a>']] as [$t, $titel, $klein]) {
    update_option('praxisherz_texte', $t);
    preg_match('~<a class="ph-af-kachel ph-af-termin".*?</a>~s', praxisherz_anfrage_knopf(), $m);
    check(str_contains($m[0], $titel) && str_contains($m[0], $klein), 'eigener Text: ' . json_encode($t, JSON_UNESCAPED_UNICODE));
}
delete_option('praxisherz_texte');
delete_option('praxisherz_termin');
check(str_contains(praxisherz_anfrage_knopf(), '<b>Termin buchen ') && str_contains(praxisherz_anfrage_knopf(), '<small>öffnet die Terminbuchung in neuer Seite</small>'), 'ohne Akuttermin wie bisher');
update_option('praxisherz_termin', ['an' => true, 'telefon' => '030 23125100']);
check(str_contains($beides, 'Brustschmerz oder plötzliche starke Atemnot') && !str_contains($beides, 'Lähmung') && str_contains($beides, 'Nur für akute Beschwerden, keine anderen Anliegen.'), 'Notfallzeile und Hinweis');
$kurz = $wp_kurzcodes['praxisherz_termin']([]);
check(strpos($kurz, 'ph-termin"') > strpos($kurz, 'ph-t-zuerst') && str_contains($kurz, '<div hidden><div class="ph-anfrage" data-route'), 'Kurzcode beginnt mit dem Akuttermin, die Anfrage wartet dahinter');
check(str_contains($beides, '<div hidden><div class="ph-anfrage ph-termin"'), 'im Fenster zuerst die Kacheln');
// Auf der Seite mit [praxisherz_termin] sieht man die Kacheln nicht, und der schwebende Knopf ist weg: Der Weg zu allen anderen Terminen steht dann im Akuttermin
$andere = '<a class="ph-t-weg ph-t-andere" href="https://termine.example.org/" target="_blank" rel="noopener">';
check(substr_count($kurz, $andere) === 2 && str_contains($kurz, '<b>Andere Termine ') && !str_contains($beides, 'ph-t-andere') && !str_contains($nur, 'ph-t-andere'), 'Kurzcode: „Andere Termine“ bei Schritt 1 und bei „Bitte rufen Sie uns an“');
update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => ['rezept'], 'knopf' => true, 'termin' => '']);
check(!str_contains($wp_kurzcodes['praxisherz_termin']([]), 'ph-t-andere') && !str_contains(praxisherz_anfrage_knopf(), 'ph-af-termin'), 'ohne Link nichts');
foreach ([$nur, $beides, $kurz] as $html) check(formular_offen($html) === [], 'ohne Skript ist nichts bedienbar: ' . json_encode(formular_offen($html)));
check(str_contains($kurz, 'Online gerade nicht möglich, bitte rufen Sie uns an.') && str_contains($kurz, 'href="tel:03023125100"') && str_contains($kurz, 'href="tel:112"') && str_contains($kurz, 'href="tel:116117"'), 'ohne Skript stehen die Telefonnummern da');
check(!preg_match('/kein Notfall\b/i', $kurz), 'die Seite behauptet nie „kein Notfall“');
check(!str_contains($kurz, 'Erkältung') && !str_contains($kurz, 'data-angebot'), 'Anlässe und Zeiten nicht in der Seite (Zwischenspeicher)');
update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => ['rezept'], 'knopf' => false, 'termin' => '']);
check(praxisherz_anfrage_knopf() === '' && !str_contains($wp_kurzcodes['praxisherz_termin']([]), 'data-weg="sonstiges"') && str_contains($wp_kurzcodes['praxisherz_termin']([]), 'Nur ein Rezept?'), 'Knopf laut Praxisherz aus; nur eingerichtete Wege');
$ab = praxisherz_termin_huelle(praxisherz_termin_absageseite());
check(str_contains($ab, 'Möchten Sie den Termin aus unserer SMS absagen?') && str_contains($ab, 'Ja, absagen') && str_contains($ab, 'tel:03023125100') && !preg_match('~(src|href)="(?!https://www\.example\.org/|tel:)~', $ab) && str_contains($ab, 'noindex'), 'Absage-Seite: keine fremden Adressen');
check(formular_offen($ab) === [] && str_contains($ab, 'ph-ab-ja" disabled'), 'Absage-Seite ohne Skript gesperrt');
check(str_contains($ab, 'data-telefon="030 23125100" data-kontakt=""') && str_contains($ab, '<div class="ph-l-ansicht" hidden></div>'), 'ohne schwebenden Knopf kein Weg zur Online-Anfrage');
// Seite hinter dem Link (ab 0.18.0): immer dieselbe, auch bei ausgeschaltetem Akuttermin; der Weg „Nachricht an die Praxis“ nur, wenn der Direktlink ihn öffnet
update_option('praxisherz_termin', ['an' => false, 'telefon' => '030 23125100']);
delete_option('praxisherz_anfrage');
check((praxisherz_anfrage_ticket_route(null)->data['ok'] ?? null) === true, 'Ticket für die Seite hinter dem Link auch, wenn Akuttermin und Online-Anfrage aus sind');
foreach ([[['sonstiges'], true, 'https://www.example.org/?anfrage=kontakt'], [['rezept'], true, ''], [['sonstiges'], false, '']] as [$arten, $knopf, $soll]) {
    update_option('praxisherz_anfrage', ['schluessel' => $oeffentlich, 'arten' => $arten, 'knopf' => $knopf, 'termin' => '']);
    check(str_contains($s = praxisherz_termin_absageseite(), 'data-telefon="030 23125100" data-kontakt="' . $soll . '"') && str_contains($s, 'href="tel:03023125100"'), 'Weg zur Praxis: ' . json_encode([$arten, $knopf]));
}
update_option('praxisherz_termin', ['an' => true, 'telefon' => '030 23125100']);
// Symbole der Anlässe gleich der Basis
require_once dirname(__DIR__, 3) . '/core/php/Symbole.php';
$sym = Praxisherz\Core\Symbole::ALLE;
foreach (['akut' => 'thermometer', 'anruf' => 'telefon', 'tablette' => 'tablette', 'au' => 'dokument', 'zurueck' => 'zurueck', 'weiter' => 'weiter'] as $n => $s) check(PRAXISHERZ_ANFRAGE_SYMBOLE[$n] === $sym[$s], "Symbol $n wie in der Basis");
if ($node) {
    $js = json_decode((string)shell_exec('node -e ' . escapeshellarg('process.stdout.write(JSON.stringify(require(' . json_encode(realpath(PLUGIN . '/anfrage.js')) . ').ANLASS_SYMBOLE))')), true);
    check(count($js) > 15, 'Symbole in anfrage.js');
    foreach ($js as $n => $s) check(($sym[$n] ?? null) === $s, "Symbol $n in anfrage.js wie in der Basis");
}
// Prüfung der Übertragung
$z = zeit(60, ['1.1', '1.2']);
$gut = praxisherz_termine_bereinigen(uebertragung([$z]), time());
check($gut !== null && $gut['stand']['angebot'][$z['platz']]['zellen'] === ['1.1', '1.2'] && $gut['stand']['texte'] == TEXTE, 'gültige Übertragung');
foreach (['format' => 2, 'lauf' => 0, 'folge' => '5', 'buchen' => 1, 'schluessel' => 'AAAA', 'angebot' => 'x'] as $f => $w) check(praxisherz_termine_bereinigen([$f => $w] + uebertragung([$z]), time()) === null, "abgelehnt: $f");
check(praxisherz_termine_bereinigen(['lauf' => (time() + 200000) * 1000] + uebertragung([$z]), time()) === null, 'lauf aus der Zukunft machte die Homepage taub');
foreach ([['platz' => "1'2"], ['zellen' => []], ['zellen' => ["a'b"]], ['zellen' => ['1', '1']], ['ende' => $z['beginn']], ['bis' => $z['ende']], ['beginn' => '5']] as $w) check(praxisherz_termine_bereinigen(uebertragung([$w + $z]), time()) === null, 'Angebot abgelehnt: ' . json_encode($w));
check(praxisherz_termine_bereinigen(uebertragung([$z, $z]), time()) === null && praxisherz_termine_bereinigen(uebertragung(array_map(fn($i) => zeit(60 + $i, ["$i"]), range(1, 201))), time()) === null, 'doppelte Zeit, zu viele Zeiten');
$t = praxisherz_termin_texte(['anlaesse' => [['id' => 3, 'name' => '<b>Fieber</b>', 'symbol' => '"><script>', 'woerter' => ['a' => 5, 'heiß']], ['id' => 'x', 'name' => 'y']], 'telefon' => 'javascript:1', 'notfall' => 'x']);
check($t['anlaesse'] === [['id' => 3, 'name' => 'b Fieber /b', 'symbol' => '', 'woerter' => ['heiß']]] && $t['telefon'] === '' && $t['notfall'] === [], 'Texte gesäubert: ' . json_encode($t));
// Regeln je Terminart (ab 0.18.0): festes Format, gegen dieselbe Datei prüfen anfrage.js und der Kalender
$beispiel = json_decode((string)file_get_contents(__DIR__ . '/termin-link-beispiel.json'), true);
check(praxisherz_termin_texte($beispiel['texte'] + TEXTE) == $beispiel['texte'] + TEXTE, 'Beispiel kommt unverändert an');
check(praxisherz_termin_regeln([]) === [] && praxisherz_termin_regeln(['regeln' => 'x', 'nr' => '3', 'neu' => '7', 'vermerk' => 1]) === [], 'älterer Praxisserver oder Unsinn: keine Regeln');
$r = praxisherz_termin_regeln(['nr' => 64, 'neu' => 99, 'vermerk' => true, 'regeln' => [0 => ['v' => true, 'bis' => 5], 64 => ['v' => true, 'bis' => 5], 'x' => ['v' => true, 'bis' => 5], 1 => 'x', 2 => [], 3 => ['v' => 1, 'bis' => 5], 4 => ['v' => true, 'bis' => '60'],
    5 => ['v' => true, 'bis' => -5, 'warn' => 999999, 'text' => "<b>Bitte</b>\n" . str_repeat('ä', 400), 'vor' => str_repeat('ö', 200), 'a' => 'ja', 'name' => 'Blutabnahme'], 63 => ['v' => true, 'bis' => 10081, 'a' => true]]]);
check(array_keys($r['regeln']) === [2, 3, 4, 5, 63] && $r['nr'] === 0 && $r['neu'] === 14 && $r['vermerk'] === true, 'nur Nummern von 1 bis 63: ' . json_encode($r));
check($r['regeln'][2] === ['v' => false, 'bis' => 0, 'warn' => 0, 'text' => '', 'vor' => '', 'a' => false] && !$r['regeln'][3]['v'] && !$r['regeln'][4]['v'], 'ohne eindeutige Erlaubnis und Frist kein Verschieben');
check($r['regeln'][5]['bis'] === 0 && $r['regeln'][5]['warn'] === 20160 && mb_strlen($r['regeln'][5]['text']) <= 300 && !preg_match('/[<>\n]/', $r['regeln'][5]['text']) && mb_strlen($r['regeln'][5]['vor']) <= 160 && $r['regeln'][5]['a'] === false && !isset($r['regeln'][5]['name']) && $r['regeln'][63]['bis'] === 10080 && $r['regeln'][63]['a'], 'begrenzt, nur Text, der Name der Terminart geht nie hinaus');

// ---- echte Datenbank ----
if (!extension_loaded('mysqli')) { echo "PHP ohne mysqli – Prüfungen der Akuttermine mit echter Datenbank übersprungen.\n"; exit(0); }
$ordner = getenv('PRAXISHERZ_TEST_DB') ?: sys_get_temp_dir() . '/hp-termin-' . bin2hex(random_bytes(4));
if (!is_dir($ordner)) mkdir($ordner, 0700, true);
$db = proc_open(['sh', __DIR__ . '/mariadb.sh', $ordner], [], $r);
$ich = getmypid();
$server = null;
register_shutdown_function(static function () use (&$db, &$server, $ordner, $ich) {
    if (getmypid() !== $ich) return;
    foreach ([$server, $db] as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
    Speicher::zuruecksetzen();
    exec('rm -r ' . escapeshellarg($ordner));
});
for ($t = 0; $t < 400 && !@mysqli_connect_ok($ordner); $t++) {
    $s = proc_get_status($db);
    if (!$s['running'] && $s['exitcode'] === 77) { echo "MariaDB fehlt – Prüfungen der Akuttermine mit echter Datenbank übersprungen.\n"; exit(0); }
    check($s['running'], 'MariaDB startet nicht: ' . substr((string)@file_get_contents("$ordner/mariadb.log") . @file_get_contents("$ordner/einrichten.log"), -800));
    usleep(100000);
}
function mysqli_connect_ok(string $ordner): bool { mysqli_report(MYSQLI_REPORT_OFF); $m = @mysqli_connect('localhost', 'root', '', 'wp', 0, "$ordner/s"); return $m && $m->query('SELECT 1 FROM wp_options LIMIT 1') !== false; }
putenv("WP_DB_SOCKET=$ordner/s");
putenv('WP_DB_NAME=wp');
$wpdb = $GLOBALS['wpdb'] = new Wpdb_Echt();

// ---- Voraussetzungen fehlen: nur kein Angebot ----
check(prozesse([['ohne', 'tabellen']], [], ['WP_DB_BENUTZER' => 'ohneanlegen']) === ['gut'], 'Datenbankbenutzer darf keine Tabellen anlegen');
$wpdb->query('CREATE TABLE wp_praxisherz_termin (buchung CHAR(32) PRIMARY KEY, platz VARCHAR(24), paket MEDIUMTEXT, eingang INT, bis INT) ENGINE=MyISAM');
$aus = prozesse([['ohne', 'tabellen']]);
check($aus === ['gut'], 'Tabelle nicht InnoDB: ' . json_encode($aus));
$wpdb->query('DROP TABLE wp_praxisherz_termin, wp_praxisherz_termin_zelle');
update_option('praxisherz_hinweise_signaturschluessel', bin2hex(sodium_crypto_sign_publickey($paar)));
$z = zeit(60, ['1.1']);
$a = abgleich([$z]);
check($a['ok'] && $a['tabellen'] && $a['vorher'] === 0 && count(frei()['zeiten']) === 1, 'erste Übertragung legt die Tabellen an: ' . json_encode($a));
check($wpdb->get_row("SHOW TABLE STATUS LIKE 'wp\\_praxisherz\\_termin'")['Engine'] === 'InnoDB', 'InnoDB');
$aus = prozesse([['ohne', 'signatur']], ['-d', 'disable_functions=sodium_crypto_sign_verify_detached']);
check($aus === ['gut'], 'ohne sodium trotz vorhandenem Angebot: ' . json_encode($aus));
$sig = get_option('praxisherz_hinweise_signaturschluessel');
delete_option('praxisherz_hinweise_signaturschluessel');
check(frei()['zeiten'] === [] && abgleich([$z])['grund'] === 'signatur' && senden(kennung(), $z['platz']) === 'zu', 'ohne gemerkten Signaturschlüssel kein Angebot');
update_option('praxisherz_hinweise_signaturschluessel', $sig);

// ---- Route des Praxisservers: Unterschrift ----
$unterschrift = static function (array $d, string $route = 'termine') use ($paar): array {
    $zeit = (string)time();
    $k = (string)json_encode(['zeit' => (int)$zeit] + $d);
    return [$k, ['X-Praxisherz-Zeit' => $zeit, 'X-Praxisherz-Signatur' => hash_hmac('sha256', $zeit . "\n" . $k, praxisherz_hinweise_schluessel()), 'X-Praxisherz-Unterschrift' => bin2hex(sodium_crypto_sign_detached("praxisherz-uebertragung-v1\n$route\n$zeit\n$k", sodium_crypto_sign_secretkey($paar)))]];
};
$r = praxisherz_termine_route(new WP_REST_Request(...$unterschrift(uebertragung([$z]))));
check($r->status === 200 && $r->data['ok'] && $r->data['signatur'] === 'bekannt' && $r->data['schluessel'] === hash('sha256', $oeffentlich) && abs($r->data['uhr'] - time()) < 3, 'unterschrieben: angenommen');
check(praxisherz_termine_route(new WP_REST_Request(...$unterschrift(uebertragung([]), 'anfragen')))->status === 403, 'Unterschrift einer anderen Route gilt nicht');
[$k1, $kopf] = $unterschrift(uebertragung([]));
unset($kopf['X-Praxisherz-Unterschrift']);
check(praxisherz_termine_route(new WP_REST_Request($k1, $kopf))->status === 403 && count(frei()['zeiten']) === 1, 'nur HMAC genügt nicht, Angebot unverändert');
check(praxisherz_termine_route(new WP_REST_Request(...$unterschrift(['format' => 1])))->status === 422, 'falscher Aufbau');

// ---- Angebot und freie Zeiten ----
$f = frei();
check($f['ok'] && $f['buchen'] && array_keys($f['zeiten'][0]) === ['platz', 'beginn', 'ende'] && $f['anlaesse'] == TEXTE['anlaesse'] && $f['notfall'] === TEXTE['notfall'] && $f['telefon'] === '030 23125100' && $f['schluessel'] === $oeffentlich, 'freie Zeiten mit Texten');
check(json_encode([$f['regeln'], $f['nr'], $f['neu'], $f['vermerk']]) === '[{},0,0,false]', 'älterer Praxisserver: keine Regeln, für die Seite hinter dem Link bleiben Tag, Absagen und Handykalender');
abgleich([], ['buchen' => false, 'texte' => $beispiel['texte'] + TEXTE]);
$f = json_decode((string)json_encode(frei()), true);
check(array_intersect_key($f, $beispiel['texte']) == $beispiel['texte'] && !$f['buchen'] && str_contains((string)json_encode(frei()), '"regeln":{"3":{'), 'Regeln auch bei angehaltener Buchung, Nummern als Schlüssel');
abgleich([zeit(10, ['x.1']), zeit(90, ['x.3']), zeit(60, ['x.2'])]);
check(array_column(frei()['zeiten'], 'beginn') === [zeit(60, [])['beginn'], zeit(90, [])['beginn']], 'zu knappe Zeit fehlt, Reihenfolge nach Uhrzeit');
check(senden(kennung(), zeit(10, [])['platz']) === 'weg', 'zu knappe Zeit ist weg');
abgleich([$z], ['buchen' => false]);
check(frei()['zeiten'] === [] && frei()['schluessel'] !== '' && senden(kennung(), $z['platz']) === 'zu', 'angehalten: keine Zeit, Buchen sagt „zu“');
check(senden(kennung(), '') === '', 'angehalten: Absagen geht weiter');
abgleich([$z], [], time() - 1000);
check(frei()['zeiten'] === [] && senden(kennung(), $z['platz']) === 'zu', 'Praxisserver seit 15 Minuten still: kein Angebot');

// ---- alte Übertragungen ----
leeren();
$l = lauf();
$fo = $l;
check(abgleich([$z], ['lauf' => $l, 'folge' => $fo])['ok'], 'Stand gesetzt');
foreach ([['lauf' => $l, 'folge' => $fo], ['lauf' => $l - 5, 'folge' => $fo], ['folge' => $fo - 1]] as $alt) {
    $a = abgleich([], $alt);
    check(!$a['ok'] && $a['grund'] === 'alt' && $a['lauf'] === $l && $a['folge'] === $fo, 'alte Übertragung abgelehnt: ' . json_encode($a));
}
check(count(frei()['zeiten']) === 1, 'Angebot blieb');
$a = abgleich([$z], ['folge' => $fo]);
check($a['ok'] && $a['vorher'] === $fo, 'gleiche folge, neuer lauf: angenommen, vorher = letzte folge');

// ---- eine Buchung ----
$id = kennung();
$s = sendung($id, $z['platz']);
check(praxisherz_termin_annehmen($s, time(), '192.0.2.1') === '' && frei()['zeiten'] === [], 'gebucht, Zeit ist weg');
check(senden(kennung(), $z['platz']) === 'weg', 'zweite Buchung: weg');
check(praxisherz_termin_annehmen($s, time(), '192.0.2.1') === '' && senden($id, $z['platz'], null, ['ticket' => 'x']) === '' && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE buchung = '$id'") === 1, 'Wiederholung mit derselben Kennung: wieder ja, nur einmal gespeichert');
check(senden($id, zeit(90, [])['platz']) === 'zu' && senden($id, '') === 'zu', 'dieselbe Kennung für etwas anderes: nein');
check(!str_contains(json_encode($wpdb->get_results('SELECT * FROM wp_praxisherz_termin WHERE platz <> \'\'')), '192.0.2') && $wpdb->get_col('SHOW COLUMNS FROM wp_praxisherz_termin') === ['buchung', 'platz', 'paket', 'eingang', 'bis'], 'gespeichert ist nur Geheimtext');
$a = abgleich([$z]);
check($a['buchungen'] === [['buchung' => $id, 'platz' => $z['platz']]] && count($a['pakete']) === 1 && $a['pakete'][0]['ct'] === $s['ct'] && $a['pakete'][0]['v'] === 2 && !$a['mehr'], 'Praxisserver bekommt Buchung und Paket');
check(count(abgleich([])['pakete']) === 1, 'ohne Quittung kommt das Paket wieder');
$a = abgleich([$z], ['quittung' => [$id]]);
check($a['pakete'] === [] && count($a['buchungen']) === 1 && $wpdb->get_var("SELECT paket FROM wp_praxisherz_termin WHERE buchung = '$id'") === null && frei()['zeiten'] === [], 'quittiert: Geheimtext gelöscht, Zeit bleibt belegt');
$a = abgleich([$z], ['frei' => [$id]]);
check($a['buchungen'] === [] && count(frei()['zeiten']) === 1 && senden($id, $z['platz']) === '' && frei()['zeiten'] !== [], 'freigegeben: Zeit wieder da, verspätete Wiederholung bucht nicht neu');

// ---- ungültige Sendungen ----
leeren();
abgleich([$z]);
foreach (['webseite' => 'https://example.org'] as $f => $w) check(senden(kennung(), $z['platz'], null, [$f => $w]) === '' && count(frei()['zeiten']) === 1, 'Fangfeld: scheinbar angenommen, nichts gebucht');
foreach ([['ct' => base64_encode(random_bytes(8207))], ['ct' => base64_encode(random_bytes(16400))], ['iv' => 'AAAA'], ['kem' => ''], ['v' => 3], ['buchung' => 'xyz'], ['buchung' => PRAXISHERZ_TERMIN_STAND], ['platz' => "1' OR 1"], ['platz' => null], ['epk' => ['x']], ['zahl' => 'x'], ['ticket' => 'x']] as $w) {
    check(senden(kennung(), $z['platz'], null, $w) === 'zu', 'ungültig: ' . substr(json_encode($w), 0, 60));
}
check(senden(kennung(), $z['platz'], null, [], 1) === 'zu' && senden(kennung(), $z['platz'], null, [], 7300) === 'zu', 'Ticket zu jung oder abgelaufen');
check(praxisherz_termin_annehmen(null, time(), '192.0.2.1') === 'zu' && praxisherz_termin_route(new WP_REST_Request(str_repeat('x', 40000), []))->data === ['ok' => false, 'grund' => 'zu'], 'kein JSON, zu groß');
$s = sendung(kennung(), $z['platz']);
check(praxisherz_termin_annehmen($s, time(), ip()) === '' && praxisherz_termin_annehmen(['buchung' => kennung(), 'platz' => ''] + $s, time(), ip()) === 'zu', 'Ticket gilt nur einmal');
check(count(frei()['zeiten']) === 0 && stimmig([$z]), 'genau eine Buchung');

// ---- Antwort nach außen immer gleich ----
$roh = static fn(string $id, string $platz) => praxisherz_termin_route(new WP_REST_Request((string)json_encode(sendung($id, $platz)), []));
$z2 = zeit(120, ['2.1']);
abgleich([$z, $z2]);
$antworten = [$roh(kennung(), $z2['platz']), $roh(kennung(), ''), $roh(kennung(), '')];
foreach ($antworten as $x) check($x == $antworten[0] && json_encode($x->data) === '{"ok":true}' && $x->status === 200 && $x->kopf === ['Cache-Control' => 'no-store'], 'Buchung und Absage: dieselbe Antwort, Byte für Byte');
check($roh(kennung(), $z2['platz'])->status === 200, 'auch „weg“ mit HTTP 200');

// ---- Grenzen je Anschluss, getrennt von der Online-Anfrage ----
leeren();
$viele = array_map(fn($i) => zeit(60 + $i * 5, ["g.$i"]), range(0, 19));
abgleich($viele);
$ip = '2001:db8:1:2::5';
for ($i = 0; $i < 3; $i++) check(senden(kennung(), $viele[$i]['platz'], $ip) === '', "Buchung $i");
for ($i = 0; $i < 4; $i++) check(senden(kennung(), $viele[0]['platz'], $ip) === 'weg', 'vergebene Zeit');
check(senden(kennung(), '', $ip) === '' && senden(kennung(), $viele[4]['platz'], '2001:db8:1:2:ffff::9') === '', 'vergebliche Versuche zählen nicht mit; ganzes Netz ist ein Anschluss');
check(senden(kennung(), $viele[5]['platz'], $ip) === 'zu' && senden(kennung(), '', $ip) === 'zu', 'die sechste in einer Stunde: zu (Buchung und Absage zusammen)');
check(senden(kennung(), $viele[5]['platz'], '2001:db8:1:3::5') === '', 'anderer Anschluss geht weiter');
check(zahl("SELECT COUNT(*) FROM wp_options WHERE option_name LIKE 'praxisherz\\_afz\\_h\\_%' OR option_name LIKE 'praxisherz\\_afz\\_d\\_%'") === 0, 'Zähler der Online-Anfrage unberührt');
check(zahl("SELECT COUNT(*) FROM wp_options WHERE option_name LIKE '%2001%' OR option_value LIKE '%2001:db8%'") === 0, 'keine Anschlüsse im Klartext');
$std = intdiv(time(), 3600);
for ($i = 0; $i < 120; $i++) praxisherz_ablage_neu(PRAXISHERZ_ANFRAGE_ZAEHLER . 'tg_' . $std . '_' . $i, '9999999999');
check(senden(kennung(), $viele[8]['platz']) === 'zu', 'alle zusammen höchstens 120 je Stunde');
$wpdb->query("DELETE FROM wp_options WHERE option_name LIKE 'praxisherz\\_afz\\_tg%'");
for ($i = 0; $i < 500; $i++) $wpdb->query($wpdb->prepare("INSERT INTO wp_praxisherz_termin VALUES (%s, '', '{}', %d, %d)", kennung(), time(), time() + 9999));
check(senden(kennung(), $viele[8]['platz']) === 'zu', 'höchstens 500 nicht abgeholte Zeilen');

// ---- Aufräumen ----
leeren();
$jetzt = time();
abgleich([$z]);
$neu = kennung(); $alt = kennung(); $offen = kennung(); $uralt = kennung();
foreach ([[$neu, 'NULL', 500], [$alt, 'NULL', -5], [$offen, "'{}'", -5], [$uralt, "'{}'", -7 * 86400]] as [$b, $p, $bis]) $wpdb->query("INSERT INTO wp_praxisherz_termin VALUES ('$b', '', $p, 1, " . ($jetzt + $bis) . ')');
abgleich([$z]);
$da = $wpdb->get_col("SELECT buchung FROM wp_praxisherz_termin WHERE buchung <> '" . PRAXISHERZ_TERMIN_STAND . "'");
check(count($da) === 2 && in_array($neu, $da, true) && in_array($offen, $da, true), 'einen Tag nach dem Termin gelöscht, nicht Abgeholtes sechs Tage später');
$wpdb->query("UPDATE wp_praxisherz_termin SET bis = 1 WHERE buchung <> '" . PRAXISHERZ_TERMIN_STAND . "'");
$wpdb->query($wpdb->prepare('UPDATE wp_praxisherz_termin SET paket = %s, bis = 4294967295 WHERE buchung = %s', json_encode(['gilt_bis' => time() - 90000] + praxisherz_termin_stand()), PRAXISHERZ_TERMIN_STAND));
frei();
check(zahl('SELECT COUNT(*) FROM wp_praxisherz_termin') === 1, 'auch wenn sich der Praxisserver nicht mehr meldet');

// ---- gleichzeitig: 20 Prozesse wollen dieselbe Zeit ----
leeren();
$voll = zeit(60, ['p.1', 'p.2', 'p.3', 'p.4']);
abgleich([$voll]);
$aus = array_count_values(prozesse(array_map(fn() => ['buchen', kennung(), $voll['platz']], range(1, 20))));
check($aus == ['ok' => 1, 'weg' => 19], '20 gleichzeitig: ' . json_encode($aus));
check(stimmig([$voll]) && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 4 && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === 1, 'genau eine Zeile mit allen Kästchen');
// zwanzigmal dieselbe Buchung zugleich (ungeduldiges Handy): alle ja, eine Zeile
leeren();
abgleich([$voll]);
$id = kennung();
$aus = array_count_values(prozesse(array_map(fn() => ['buchen', $id, $voll['platz']], range(1, 10))));
check($aus == ['ok' => 10] && stimmig([$voll]) && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === 1, 'dieselbe Buchung zehnmal zugleich: ' . json_encode($aus));
// überlappende Zeiten mit mehreren Kästchen in verschiedener Reihenfolge: nie eine halbe Belegung, kein gegenseitiges Warten
leeren();
$ueber = [zeit(60, ['q.1', 'q.2', 'q.3']), zeit(65, ['q.4', 'q.3', 'q.2']), zeit(70, ['q.5', 'q.3', 'q.4']), zeit(75, ['q.6', 'q.5', 'q.1'])];
abgleich($ueber);
$aus = array_count_values(prozesse(array_map(fn($i) => ['buchen', kennung(), $ueber[$i % 4]['platz']], range(1, 20))));
$n = zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''");
check(!isset($aus['zu']) && ($aus['ok'] ?? 0) === $n && $n >= 1 && $n <= 2 && stimmig($ueber) && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 3 * $n, 'überlappende Zeiten: ' . json_encode($aus));

// die Datenbank bricht wegen gegenseitigen Wartens ab: dreimal hintereinander merkt der Patient nichts davon, danach „geht gerade nicht“ ohne Rest
$wpdb->query("CREATE TRIGGER stau BEFORE INSERT ON wp_praxisherz_termin_zelle FOR EACH ROW BEGIN IF @stau > 0 THEN SET @stau = @stau - 1; SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213; END IF; END");
foreach ([3 => '', 4 => 'zu'] as $mal => $soll) {
    leeren();
    abgleich($ueber);
    $wpdb->query("SET @stau = $mal");
    check(praxisherz_termin_speichern(kennung(), $ueber[0]['platz'], paket(), time()) === $soll && zahl('SELECT @stau') === 0 && stimmig($ueber) && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === ($soll === '' ? 1 : 0), $mal . ' Abbrüche hintereinander');
}
$wpdb->query('DROP TRIGGER stau');

// ---- Buchen gegen Abgleich: Was der Praxisserver holt, wird nie zugleich gebucht ----
leeren();
$an = "$ordner/an";
touch($an);
$p = [];
for ($i = 0; $i < 6; $i++) $p[] = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'prozess', 'schleife', $an], [1 => ['file', "$ordner/schleife$i", 'w']], $x);
$geholt = $gebucht = [];
$ende = microtime(true) + 6;
for ($i = 0; microtime(true) < $ende; $i++) {
    $runde = [];
    for ($j = 0; $j < 6; $j++) $runde[] = zeit(60 + ($i * 6 + $j) % 15000, ["r$i.$j", "s$i.$j"]);
    check(abgleich($runde)['ok'], 'Angebot der Runde');
    usleep(random_int(0, 6000));
    $a = abgleich([]);      // alles auf einmal holen
    check($a['ok'], 'geholt');
    $belegt = array_column($a['buchungen'], 'platz');
    foreach ($runde as $r) if (in_array($r['platz'], $belegt, true)) $gebucht[$r['platz']] = 1; else $geholt[$r['platz']] = 1;
}
unlink($an);
$summe = 0;
foreach ($p as $i => $x) { proc_close($x); $e = json_decode((string)file_get_contents("$ordner/schleife$i"), true); check(is_array($e) && $e['zu'] === 0, 'keine Störung: ' . json_encode($e)); $summe += $e['ok']; }
$zeilen = $wpdb->get_col("SELECT platz FROM wp_praxisherz_termin WHERE platz <> ''");
check(count($geholt) > 30 && count($gebucht) > 30, 'die Prüfung hat beides gesehen: ' . count($geholt) . ' geholt, ' . count($gebucht) . ' gebucht');
check(array_intersect($zeilen, array_map('strval', array_keys($geholt))) === [], 'keine geholte Zeit wurde gebucht');
check(count($zeilen) === $summe && count($gebucht) === $summe && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 2 * $summe, "jede zugesagte Buchung ist gespeichert und gemeldet: $summe");

// ---- Abbrüche ----
leeren();
abgleich([$voll]);
$id = kennung();
check(prozesse([['abbruch', $id, $voll['platz'], 'vor']]) === [''], 'Prozess stirbt vor dem Festschreiben');
check(zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === 0 && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 0 && count(frei()['zeiten']) === 1, 'nichts gespeichert, Zeit frei');
check(prozesse([['abbruch', $id, $voll['platz'], 'nach']]) === [''] && stimmig([$voll]) && frei()['zeiten'] === [], 'stirbt gleich danach: gebucht');
check(senden($id, $voll['platz'], null, ['ticket' => 'x']) === '' && senden(kennung(), $voll['platz']) === 'weg', 'das Handy fragt noch einmal und bekommt ja');
foreach (['INSERT INTO wp_praxisherz_termin_zelle', 'COMMIT'] as $vor) {
    leeren();
    abgleich([$voll]);
    $aus = prozesse([['getrennt', kennung(), $voll['platz'], $vor]]);
    check($aus === ['zu'] && zahl("SELECT COUNT(*) FROM wp_praxisherz_termin WHERE platz <> ''") === 0 && zahl('SELECT COUNT(*) FROM wp_praxisherz_termin_zelle') === 0, "Verbindung zur Datenbank weg vor $vor: nichts Halbes (" . json_encode($aus) . ')');
}
// hängender Abgleich: niemand wartet länger als nötig, danach geht es weiter
$marke = "$ordner/gesperrt";
$h = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', __FILE__, 'prozess', 'gesperrt', $marke], [], $x);
for ($t = 0; $t < 100 && !is_file($marke); $t++) { usleep(50000); clearstatcache(); }
$ab = microtime(true);
$g = prozesse([['buchen', kennung(), $voll['platz']]])[0];
check($g === 'zu' && microtime(true) - $ab < 10, 'Datenbank gesperrt: nach Sekunden „zu“ (' . round(microtime(true) - $ab, 1) . ' s)');
proc_terminate($h, SIGKILL);
proc_close($h);
usleep(300000);
check(senden(kennung(), $voll['platz']) === '', 'danach wieder buchbar');

// ---- der ganze Weg mit dem Skript des Browsers: Angebot → Buchung → Abholen → Quittung → Absage ----
if ($node) {
    leeren();
    delete_option('praxisherz_hinweise_signaturschluessel');
    mkdir("$ordner/daten2", 0700);
    mkdir("$ordner/schluessel", 0700);
    file_put_contents("$ordner/schluessel/homepage.key", bin2hex(random_bytes(32)));
    Speicher::$data = "$ordner/daten2";
    $k = new PraxisherzModul('homepage', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ordner/verbindungen", "$ordner/schluessel");
    for ($port = 0; !$port;) { $x = random_int(20000, 60000); if ($s = @stream_socket_server("tcp://127.0.0.1:$x")) { fclose($s); $port = $x; } }
    $server = proc_open([PHP_BINARY, '-d', 'date.timezone=Europe/Berlin', '-S', "127.0.0.1:$port", __DIR__ . '/wp-server.php'], [1 => ['file', "$ordner/server.log", 'w'], 2 => ['file', "$ordner/server.log", 'a']], $x, __DIR__, ['WP_HOME' => "http://127.0.0.1:$port", 'PATH' => '/usr/bin:/bin'] + getenv());
    for ($t = 0; $t < 50 && !@fsockopen('127.0.0.1', $port); $t++) usleep(100000);
    Homepage::einrichten($k, "http://127.0.0.1:$port", praxisherz_hinweise_schluessel());
    $eigen = Anfragen::schluessel($k, 'termin');
    $geheim = $k->entschluesseln($eigen['geheim'], 'termin');
    $rest = static function (array $d) use ($k): array { [$ok, $j, $m] = Homepage::rest($k, '/?rest_route=/praxisherz/v1/termine', $d); check($ok, 'Abgleich über das Netz: ' . $m); return $j; };
    [$ok, , $m] = Homepage::rest($k, '/?rest_route=/praxisherz/v1/termine', uebertragung([$voll], ['schluessel' => $eigen['oeffentlich']]));
    check(!$ok, 'vor der ersten Übertragung der Mitteilungen ist der Signaturschlüssel unbekannt');
    check(Homepage::uebertragen($k)['ok'], 'Signaturschlüssel gemerkt');
    $rest(uebertragung([$voll], ['schluessel' => $eigen['oeffentlich']]));
    $js = 'const a = require(process.argv[1]), r = process.argv[2], d = JSON.parse(process.argv[3]); (async () => { const f = await (await fetch(r + "/termin/frei")).json(), v = a.ticketVorrat(r), p = d.art === "absage" ? "" : f.zeiten[0].platz;'
        . 'if (p) d.platz = p; console.log(await a.terminSenden(r, v, f.schluessel, d, p, "")); })().catch(e => { console.error(e); process.exit(1); });';
    $browser = static function (array $d) use ($js, $port): string { return trim((string)shell_exec('node -e ' . escapeshellarg($js) . ' ' . escapeshellarg((string)realpath(PLUGIN . '/anfrage.js')) . ' ' . escapeshellarg("http://127.0.0.1:$port/?rest_route=/praxisherz/v1") . ' ' . escapeshellarg((string)json_encode($d)) . ' 2>&1')); };
    $id = kennung();
    $buchung = ['art' => 'buchung', 'buchung' => $id, 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01', 'handy' => '+491701234567', 'fuer' => 'selbst', 'anlaesse' => [1], 'text' => 'Husten seit gestern', 'beratung' => true, 'rezept' => false, 'au' => ['ab' => date('Y-m-d'), 'tage' => 3], 'einwilligung' => true];
    check(($e = $browser($buchung)) === 'ok', 'Buchung aus dem Browser: ' . $e);
    check(str_contains((string)file_get_contents("http://127.0.0.1:$port/?rest_route=/praxisherz/v1/termin/frei"), '"zeiten":[]'), 'Zeit weg');
    $a = $rest(uebertragung([$voll], ['schluessel' => $eigen['oeffentlich']]));
    check($a['buchungen'] === [['buchung' => $id, 'platz' => $voll['platz']]] && count($a['pakete']) === 1, 'abgeholt');
    $klar = Anfragen::entschluesseln($a['pakete'][0], $geheim, 'praxisherz-termin-v1', 'praxisherz-termin-v2');
    unset($klar['fuell']);
    check($klar == $buchung + ['platz' => $voll['platz']], 'entschlüsselt genau das Eingegebene: ' . json_encode($klar));
    check(!str_contains((string)json_encode($wpdb->get_results('SELECT * FROM wp_praxisherz_termin')) . json_encode($wpdb->get_results('SELECT * FROM wp_options')) . file_get_contents("$ordner/server.log"), 'Mustermann'), 'kein Klartext auf dem Webspace');
    check($rest(uebertragung([], ['schluessel' => $eigen['oeffentlich'], 'quittung' => [$id]]))['pakete'] === [], 'quittiert');
    $absage = ['art' => 'absage', 'buchung' => kennung(), 'code' => 'AbCdEfGhIjKlMnOpQrSt-_'];
    check(($e = $browser($absage)) === 'ok', 'Absage aus dem Browser: ' . $e);
    $a = $rest(uebertragung([], ['schluessel' => $eigen['oeffentlich']]));
    $klar = Anfragen::entschluesseln($a['pakete'][0], $geheim, 'praxisherz-termin-v1', 'praxisherz-termin-v2');
    check($a['pakete'][0]['platz'] === '' && $klar['code'] === $absage['code'] && $klar['art'] === 'absage', 'Absage abgeholt');
    $a = $rest(uebertragung([$voll], ['schluessel' => $eigen['oeffentlich'], 'quittung' => [$absage['buchung']], 'frei' => [$id]]));
    check($a['buchungen'] === [] && $a['pakete'] === [] && count(frei()['zeiten']) === 1, 'Zeit ist wieder frei');
    // Verschieben: für den Webspace eine gewöhnliche Buchung (gleiche Felder, gleiche Länge); worum es geht, steht nur im Paket
    $neu = array_replace($beispiel['verschieben'], ['buchung' => kennung()]);
    check(($e = $browser($neu)) === 'ok', 'Verschieben aus dem Browser: ' . $e);
    $zeile = $wpdb->get_row("SELECT * FROM wp_praxisherz_termin WHERE buchung = '{$neu['buchung']}'");
    check($zeile['platz'] === $voll['platz'] && strlen((string)base64_decode(json_decode($zeile['paket'], true)['ct'])) === 8208 && !str_contains(json_encode($zeile), 'verschieben'), 'in der Datenbank nicht von einer Buchung zu unterscheiden');
    $a = $rest(uebertragung([$voll], ['schluessel' => $eigen['oeffentlich']]));
    $klar = Anfragen::entschluesseln($a['pakete'][0], $geheim, 'praxisherz-termin-v1', 'praxisherz-termin-v2');
    unset($klar['fuell']);
    check(count($a['pakete']) === 1 && $klar == ['platz' => $voll['platz']] + $neu && array_keys($klar) == array_keys($beispiel['verschieben']), 'Verschieben abgeholt: ' . json_encode($klar));
    // Seite zum Absagen: eigene Antwort ohne Zwischenspeicher
    $seite = (string)file_get_contents("http://127.0.0.1:$port/?pt");
    $kopf = strtolower(implode("\n", $http_response_header));
    check(str_contains($seite, 'Ja, absagen') && str_contains($kopf, 'cache-control: no-store') && str_contains($kopf, 'referrer-policy: no-referrer') && str_contains($kopf, 'x-robots-tag: noindex') && str_contains($kopf, 'x-frame-options: deny') && str_contains($kopf, "default-src 'none'"), 'Absage-Seite mit Kopfzeilen: ' . $kopf);
}

// ---- Löschen des Plugins ----
praxisherz_hinweise_entfernen();
check($wpdb->get_results("SHOW TABLES LIKE 'wp\\_praxisherz%'") === [] && zahl("SELECT COUNT(*) FROM wp_options WHERE option_name LIKE 'praxisherz%'") === 0, 'Plugin gelöscht: Tabellen und Einstellungen weg: ' . json_encode($wpdb->get_col("SELECT option_name FROM wp_options WHERE option_name LIKE 'praxisherz%'")));
echo 'Akuttermine im WordPress-Plugin: alle Tests bestanden' . ($node ? '' : ' (ohne Node: ganzer Weg nicht geprüft)') . ".\n";
