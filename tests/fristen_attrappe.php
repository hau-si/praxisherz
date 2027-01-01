<?php
declare(strict_types=1);
/**
 * Verbindungsdatei mit Löschfristen für Tests, ohne root und ohne Basis:
 *   require dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
 *   fristen_attrappe();                                         // Datei da, nichts eingestellt: bisherige Werte und Vorgaben
 *   fristen_attrappe(['kalender.termine' => 30]);               // 0 = unbegrenzt
 *   fristen_attrappe(['kalender.termine' => ['wert' => 7, 'ab' => time() + 86400, 'vorher' => 30]]);
 *   fristen_attrappe([], true);                                 // ruht nach dem Zurückspielen
 *   fristen_attrappe(null);                                     // Datei fehlt
 *   fristen_attrappe('{"fristen":');                            // Datei kaputt
 * Gilt auch für Unterprozesse (PRAXISHERZ_FRISTEN_DATEI). Liefert den Pfad.
 */
function fristen_attrappe(array|string|null $werte = [], bool $ruht = false): string {
    static $datei = null;
    if ($datei === null) {
        $datei = sys_get_temp_dir() . '/ph-fristen-' . bin2hex(random_bytes(6)) . '.json';
        $pid = getmypid();
        register_shutdown_function(static function () use ($datei, $pid): void { if (getmypid() === $pid) @unlink($datei); });
        putenv('PRAXISHERZ_FRISTEN_DATEI=' . $datei);
    }
    if ($werte === null) { @unlink($datei); return $datei; }
    if (is_array($werte)) {
        $werte = array_map(static fn($w) => is_int($w) ? ['wert' => $w, 'ab' => 0, 'vorher' => null] : $w, $werte);
        $werte = json_encode(['fristen' => ['format' => 1, 'stand' => str_repeat('ab', 16), 'werte' => (object)$werte, 'ruht' => $ruht]], JSON_THROW_ON_ERROR);
    }
    file_put_contents($datei, $werte);
    return $datei;
}
