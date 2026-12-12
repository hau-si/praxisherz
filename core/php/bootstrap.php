<?php
declare(strict_types=1);

// Klassen der Basis laden (eine Klasse je Datei, Namensraum Praxisherz\Core).
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Praxisherz\\Core\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('Praxisherz\\Core\\')) . '.php';
        if (is_file($file)) require $file;
    }
});
