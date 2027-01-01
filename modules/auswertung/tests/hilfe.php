<?php
declare(strict_types=1);
// Gemeinsames der Tests des Moduls Auswertung. Heute ist Montag, 05.10.2026, 10:00 Uhr (abgeschlossen: 3. Quartal 2026). Nur erfundene Zahlen.
date_default_timezone_set('Europe/Berlin');
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/beispiel.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
use PraxisherzAuswertung\{CsvQuelle, Einlesen, Einst, Pakete, Speicher};

/** Ordner mit den Zusatzinhalten, die nicht im Repository liegen (Aufbau: pakete/hzv/…, pakete/kranz/…, pakete/kv/BY/…); '' = nicht da */
define('AW_ZUSATZ', is_dir((string)getenv('PRAXISHERZ_ZUSATZ') . '/pakete') && getenv('PRAXISHERZ_ZUSATZ') ? (string)realpath((string)getenv('PRAXISHERZ_ZUSATZ')) . '/pakete' : '');
/** Für Tests, die die Pakete der KV Bayern und der HZV-Verträge wirklich brauchen: ohne sie „übersprungen“, Ende 0 */
function nur_mit_zusatz(string $name): void { if (AW_ZUSATZ === '') { echo "$name: übersprungen (Zusatzinhalte fehlen, PRAXISHERZ_ZUSATZ)\n"; exit(0); } }
const AW_TESTS = __DIR__;
/** Tests, die echte Beträge und Listen aus den Verträgen nennen, liegen bei den Zusatzinhalten (.tests/auswertung/<name>.php) und laufen von hier aus. */
function zusatztest(string $name, string $datei): string {
    nur_mit_zusatz($name); $f = dirname(AW_ZUSATZ) . '/.tests/auswertung/' . basename($datei);
    if (!is_file($f)) { echo "$name: übersprungen (.tests/auswertung/" . basename($datei) . " fehlt bei den Zusatzinhalten)\n"; exit(0); }
    return $f;
}
/** Vergleichswert der KV Bayern aus dem Zusatzpaket, das neueste Quartal: Er steht nie im Test. @return array{name:string, je_fall:float, faelle_je_arzt:int} */
function fachgruppe_by(): array {
    $h = json_decode((string)file_get_contents(AW_ZUSATZ . '/kv/BY/hausarzt/2026-4.json'), true)['vergleich']['honorar']; $q = (string)max(array_keys($h['quartale']));
    return ['name' => $h['name'] . ', ' . PraxisherzAuswertung\Quartal::kurz($q)] + $h['quartale'][$q];
}
/** Pakete für diesen Test und die Prozesse, die er startet, als Bestand in seinen Ordner legen (open_basedir) */
function bestand(string $dir, string $von): void {
    if (!is_dir("$dir/bestand")) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($von, FilesystemIterator::SKIP_DOTS)) as $f) { $z = "$dir/bestand" . substr($f->getPathname(), strlen($von)); if (!is_dir(dirname($z))) mkdir(dirname($z), 0700, true); copy($f->getPathname(), $z); }
    putenv("PRAXISHERZ_REGELPAKETE_BESTAND=$dir/bestand"); Pakete::$bestand = "$dir/bestand";
}
/** Datei eines Pakets, gleich ob mitgeliefert oder Zusatzinhalt: paket('kv/BY/hausarzt/2026-4') @return array<string,mixed> */
function paket(string $ort): array { foreach ([Pakete::$bestand, dirname(__DIR__) . '/pakete'] as $o) if (is_file("$o/$ort.json")) return json_decode((string)file_get_contents("$o/$ort.json"), true); throw new RuntimeException("Paket fehlt: $ort"); }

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
    copy(fristen_attrappe(), "$dir/fristen.json"); putenv("PRAXISHERZ_FRISTEN_DATEI=$dir/fristen.json");      // Löschfristen der Basis: nichts eingestellt
    Speicher::$data = $dir . '/daten'; Pakete::$geladen = $dir . '/geladen'; Pakete::$bestand = '';
    if (AW_ZUSATZ !== '') bestand($dir, AW_ZUSATZ);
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
einrichten();       // von Anfang an ein eigener Ordner: Schon das Lesen der Regeln öffnet die Datenbank
