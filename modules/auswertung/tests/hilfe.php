<?php
declare(strict_types=1);
// Gemeinsames der Tests des Moduls Auswertung. Heute ist Montag, 05.10.2026, 10:00 Uhr (abgeschlossen: 3. Quartal 2026). Nur erfundene Zahlen.
date_default_timezone_set('Europe/Berlin');
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/beispiel.php';
use PraxisherzAuswertung\{CsvQuelle, Einlesen, Einst, Speicher};

function check(bool $ok, string $msg): void { if (!$ok) { fwrite(STDERR, "FEHLER: $msg\n"); exit(1); } }
/** Muss mit genau dieser Art Fehler scheitern; liefert die Meldung. */
function scheitert(callable $tun, string $msg, string $klasse = InvalidArgumentException::class): string {
    try { $tun(); } catch (Throwable $e) { check($e instanceof $klasse, "$msg: " . get_class($e) . ' ' . $e->getMessage()); return $e->getMessage(); }
    check(false, "$msg: hätte scheitern müssen");
    return '';
}
/** Geschützte Leerzeichen (vor € und %) wie gewöhnliche vergleichen */
function glatt(string $t): string { return str_replace("\u{A0}", ' ', $t); }
function tag(string $t, string $uhr = '10:00'): int { return (new DateTimeImmutable("$t $uhr", new DateTimeZone('Europe/Berlin')))->getTimestamp(); }
function heute(string $t): void { putenv('PRAXISHERZ_AUSWERTUNG_JETZT=' . tag($t)); }
function einrichten(): string {
    $dir = sys_get_temp_dir() . '/ph-aw-' . bin2hex(random_bytes(6));
    foreach (['', '/daten', '/verb', '/schluessel'] as $o) mkdir($dir . $o, 0700);
    register_shutdown_function(static function () use ($dir): void {
        if (getmypid() !== $GLOBALS['aw_pid']) return;
        Speicher::zuruecksetzen();
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($dir);
    });
    Speicher::$data = $dir . '/daten';
    return $dir;
}
$GLOBALS['aw_pid'] = getmypid();
/** Praxis mit Hausarzt im Land (Vorgabe Bayern, wo es alle Pakete gibt) */
function praxis(string $land = 'BY', string $name = 'Bayern', string $fach = 'hausarzt'): void { Einst::fachSetzen($fach); Einst::setzen('land', ['id' => $land, 'name' => $name]); }
/** Datei für ein Quartal einlesen (wie über die Seite, ohne Browser) */
function lies(string $csv, string $quartal, bool $ersetzen = false, string $wer = 'Dr. Erika Beispiel', int $zeit = 0): array {
    $v = Einlesen::pruefen(new CsvQuelle($csv), 'erika', $zeit);
    return Einlesen::uebernehmen([['id' => $v['id'], 'quartal' => $quartal, 'ersetzen' => $ersetzen]], 'erika', $wer);
}
heute('2026-10-05');
