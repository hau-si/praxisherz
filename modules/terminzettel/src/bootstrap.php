<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'PraxisherzTerminzettel\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzTerminzettel\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

$daten = (string)getenv('PRAXISHERZ_DATEN');
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', $daten) && !str_contains($daten, '..')) PraxisherzTerminzettel\Seite::$data = $daten;
if (PHP_SAPI === 'cli' && is_file((string)getenv('PRAXISHERZ_SUITE_HILFE'))) PraxisherzTerminzettel\Seite::$helper = (string)getenv('PRAXISHERZ_SUITE_HILFE');

function tz_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tz_modul(): PraxisherzModul {
    static $k;
    if (!$k) {
        if (!class_exists('PraxisherzModul', false)) {
            if (!is_file(PraxisherzTerminzettel\Seite::$helper)) throw new RuntimeException('Praxisherz nicht gefunden.');
            require_once PraxisherzTerminzettel\Seite::$helper;
        }
        $k = new PraxisherzModul('terminzettel');
    }
    return $k;
}
