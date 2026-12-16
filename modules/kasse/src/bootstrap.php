<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    // Klassen der Modulhilfe der Basis (\PraxisherzModul, \PraxisherzGdt …) laden, falls noch nicht geschehen:
    // PHP sucht bei \PraxisherzGdt::istAufruf(Suite::modul(), …) die Klasse, bevor es die Argumente auswertet.
    if (str_starts_with($class, 'Praxisherz') && !str_contains($class, '\\')) {
        if (class_exists('PraxisherzModul', false)) return; // Hilfe schon geladen (dann fehlt die Klasse wirklich)
        foreach ([(string)getenv('PRAXISHERZ_SUITE_HILFE'), '/opt/praxisherz/core/current/php/modul/Praxisherz.php', dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php'] as $helfer) {
            if ($helfer !== '' && @is_file($helfer)) { require_once $helfer; return; }
        }
        return;
    }
    if (str_starts_with($class, 'PraxisherzKasse\\')) {
        $file = __DIR__ . '/' . substr($class, strlen('PraxisherzKasse\\')) . '.php';
        if (is_file($file)) require $file;
    }
});

// Zusätzliche Schutz-Header für jede Web-Antwort (zusätzlich zu denen von nginx).
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header_remove('X-Powered-By');
}

/** Anfragen anderer Websites ablehnen: Browser melden Sec-Fetch-Site; Starter und Druckserver senden den Header nicht. */
function ks_require_same_site(): void {
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($site !== '' && $site !== 'same-origin' && $site !== 'none') throw new PraxisherzKasse\Problem('Unzulässiger Ursprung.', 403);
}

function ks_app(): PraxisherzKasse\App {
    static $app;
    return $app ??= new PraxisherzKasse\App(PraxisherzKasse\Settings::effective(ks_base_config()));
}

/** Grundwerte aus Praxisherz (Vorgaben, Schlüssel, Verbindungen der Basis); Weboberflächen-Einstellungen liegen darüber. */
function ks_base_config(): PraxisherzKasse\Config {
    static $config;
    return $config ??= PraxisherzKasse\Suite::baseConfig();
}

/** Pfad innerhalb des Moduls, z. B. ks_url('api.php') → „/kasse/api.php“. */
function ks_url(string $rel = ''): string { return PraxisherzKasse\Suite::base() . '/' . ltrim($rel, '/'); }

/** Inhalt der Anfrage (höchstens $max Bytes). Tests setzen $GLOBALS['KS_TEST_BODY'], da php://input in der CLI leer ist. */
function ks_body(int $max): string {
    if (PHP_SAPI === 'cli' && isset($GLOBALS['KS_TEST_BODY'])) return substr((string)$GLOBALS['KS_TEST_BODY'], 0, $max);
    return (string)file_get_contents('php://input', false, null, 0, $max);
}

// Datenordner und Hilfsdatei der Basis: Vorgaben von Praxisherz; die Haken bekommen PRAXISHERZ_DATEN von der Basis.
if (preg_match('#^/[A-Za-z0-9/_.-]{1,200}$#D', (string)getenv('PRAXISHERZ_DATEN')) && !str_contains((string)getenv('PRAXISHERZ_DATEN'), '..')) PraxisherzKasse\Suite::$data = (string)getenv('PRAXISHERZ_DATEN');
if (PHP_SAPI === 'cli' && is_file((string)getenv('PRAXISHERZ_SUITE_HILFE'))) PraxisherzKasse\Suite::$helper = (string)getenv('PRAXISHERZ_SUITE_HILFE');

function ks_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
