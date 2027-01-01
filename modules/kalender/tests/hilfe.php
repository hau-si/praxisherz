<?php
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');      // wie auf dem Server
// Gemeinsames der Tests: Datenordner, erfundenes Paket „zeiten“ der Basis, nachgestellter Nachrichten-Ausgang. Nur erfundene Daten; heute = Dienstag, 12.01.2027, 09:00 Uhr.
require_once dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();                              // Löschfristen der Basis: nichts eingestellt
use PraxisherzKalender\{Speicher, Terminarten, Zeit};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
/** Muss mit genau dieser Art Fehler scheitern; liefert die Meldung. */
function scheitert(callable $tun, string $klasse, string $msg): string {
    try { $tun(); } catch (Throwable $e) { check($e instanceof $klasse, "$msg: " . get_class($e) . ' ' . $e->getMessage()); return $e->getMessage(); }
    check(false, "$msg: hätte scheitern müssen");
    return '';
}
/** Datenordner, Schlüssel und Verbindungen anlegen. */
function einrichten(): string {
    $dir = sys_get_temp_dir() . '/kal-' . bin2hex(random_bytes(4));
    foreach (['daten', 'schluessel', 'verb', 'ausgang', 'arbeitsplatz'] as $o) mkdir("$dir/$o", 0700, true);
    file_put_contents("$dir/schluessel/kalender.key", str_repeat('ab', 32));
    $pid = getmypid();
    register_shutdown_function(static function () use ($dir, $pid) { if (getmypid() === $pid) exec('rm -r ' . escapeshellarg($dir)); });
    return $dir;
}
/** Paket der Basis: Sprechzeiten Mo–Fr 8–12, dazu Einträge und Feiertage des Tests. */
function verbinden(string $dir, array $ereignisse = [], array $feiertage = [], array $mehr = []): void {
    file_put_contents("$dir/verb/kalender.json", json_encode($mehr + ['zeiten' => ['format' => 1, 'woche' => ['sprech' => ['mo' => ['08:00-12:00'], 'di' => ['08:00-12:00'], 'mi' => ['08:00-12:00'], 'do' => ['08:00-12:00'], 'fr' => ['08:00-12:00'], 'sa' => [], 'so' => []]],
        'ereignisse' => $ereignisse, 'feiertage' => ['tage' => $feiertage]], 'nachrichten' => ['ausgang' => "$dir/ausgang", 'sms' => true, 'mail' => false], 'arbeitsplatz' => ['ordner' => "$dir/arbeitsplatz"], 'texte' => ['rueck' => 10]], JSON_UNESCAPED_UNICODE));
}
function modul(string $dir, array $server = []): PraxisherzModul {
    return new PraxisherzModul('kalender', $server + ['PRAXISHERZ_BENUTZER' => 'carla', 'PRAXISHERZ_NAME' => 'Carla%20Muster', 'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => 'kalender,absagen_alle,einstellen', 'PRAXISHERZ_CSRF' => str_repeat('b', 64),
        'PRAXISHERZ_PRAXIS' => rawurlencode(json_encode(['name' => 'Praxis Dr. Beispiel']))], "$dir/verb", "$dir/schluessel");
}
const WOCHE = ['mo' => '10-11', 'di' => '10-11', 'mi' => '8-9', 'do' => '10–11 Uhr', 'fr' => '10:00-11:00'];
function uhr(string $tag, string $uhr): int { return (int)Zeit::punkt($tag, (int)substr($uhr, 0, 2) * 60 + (int)substr($uhr, 3, 2)); }
const MAX = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
/** Kästchen in der Datenbank. */
function kaestchen(): int { return Speicher::zahl('SELECT COUNT(*) FROM zellen'); }
PraxisherzPatienten::$ordner = '/nirgends';
Zeit::$jetzt = (new DateTimeImmutable('2027-01-12 09:00', new DateTimeZone('Europe/Berlin')))->getTimestamp();
