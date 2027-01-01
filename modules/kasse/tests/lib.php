<?php
declare(strict_types=1);
// Gemeinsame Hilfen der Tests: Kasse wie in Praxisherz, mit der echten Hilfsdatei der Basis (core/php/modul/Praxisherz.php)
// und Ordnern im Temp-Verzeichnis statt /etc/praxisherz und /var/lib/praxisherz. Nur Beispieldaten.
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzKasse\Suite;

const TEST_CSRF = 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd';

/** Angemeldet als Admin des Moduls (frisch bestätigt). */
function admin_server(array $extra = []): array {
    return $extra + ['PRAXISHERZ_BENUTZER' => 'anna', 'PRAXISHERZ_NAME' => 'Anna%20Beispiel', 'PRAXISHERZ_ROLLE' => 'admin', 'PRAXISHERZ_RECHTE' => '',
        'PRAXISHERZ_CSRF' => TEST_CSRF, 'PRAXISHERZ_BESTAETIGT' => (string)time(), 'PRAXISHERZ_PFAD' => '/kasse', 'HTTP_HOST' => 'kasse.example.org'];
}

/** Angemeldet als Mitarbeiter mit den genannten Rechten. */
function staff_server(array $rights): array {
    return ['PRAXISHERZ_BENUTZER' => 'ben', 'PRAXISHERZ_NAME' => 'Ben', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => implode(',', $rights),
        'PRAXISHERZ_CSRF' => TEST_CSRF, 'PRAXISHERZ_BESTAETIGT' => '0', 'PRAXISHERZ_PFAD' => '/kasse', 'HTTP_HOST' => 'kasse.example.org'];
}

/**
 * Suite-Umgebung anlegen. $verbindungen wie /etc/praxisherz/verbindungen/module/kasse.json („ablage.ausgang“ wird ersetzt),
 * $drucker: Warteschlangen von Praxisherz. Liefert den Ordner; Daten des Moduls in <ordner>/daten.
 */
function suite(array $server, array $verbindungen = [], array $drucker = [], ?string $data = null): string {
    $root = sys_get_temp_dir() . '/ks-suite-' . bin2hex(random_bytes(5));
    foreach (['verb', 'keys', 'daten', 'ausgang'] as $d) mkdir("$root/$d", 0700, true);
    file_put_contents("$root/keys/kasse.key", str_repeat('c', 64));
    if (isset($verbindungen['ablage'])) $verbindungen['ablage']['ausgang'] = "$root/ausgang";
    file_put_contents("$root/verb/kasse.json", json_encode($verbindungen));
    file_put_contents("$root/drucker.json", json_encode(['warteschlangen' => $drucker]));
    foreach ($server as $k => $v) $_SERVER[$k] = $v;
    Suite::use(new PraxisherzModul('kasse', $server, "$root/verb", "$root/keys", "$root/drucker.json", static fn(array $args, string $data) => ['code' => 0, 'output' => 'request id is ' . $args[2] . '-1 (1 file(s))', 'stderr' => '']), $data ?? "$root/daten");
    if ($data === null) Suite::ensureGrundwerte();
    return $root;
}

function rmtree(string $dir): void { if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir)); }
