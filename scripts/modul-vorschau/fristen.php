<?php
declare(strict_types=1);
// Vorschau: Löschfristen wie auf einem Server, auf dem nichts verstellt ist (sonst gälte „Angaben fehlen, es wird nichts gelöscht“). $ordner = Datenordner der Vorschau.
(static function (string $ordner): void {
    if ((string)getenv('PRAXISHERZ_FRISTEN_DATEI') !== '') return;
    $datei = $ordner . '/fristen-vorschau.json';
    if (!is_file($datei) && is_dir($ordner)) file_put_contents($datei, json_encode(['fristen' => ['format' => 1, 'stand' => str_repeat('0', 32), 'werte' => (object)[], 'ruht' => false]]), LOCK_EX);
    putenv('PRAXISHERZ_FRISTEN_DATEI=' . $datei);
})($fristenOrdner);
unset($fristenOrdner);
