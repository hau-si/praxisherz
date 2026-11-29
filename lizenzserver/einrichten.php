<?php
declare(strict_types=1);
/**
 * Lizenzserver einrichten (einmal per SSH auf dem Webspace):  php einrichten.php
 * Prüft die PHP-Erweiterungen, erzeugt das Schlüsselpaar zum Signieren, fragt nach Verwaltungs-Passwort und GitHub-Zugang und
 * schreibt daten/config.php. Erneuter Aufruf: ändert nur Passwort bzw. GitHub-Zugang, das Schlüsselpaar bleibt (sonst würden alle
 * Praxisserver die Antworten ablehnen).  php einrichten.php --schluessel  zeigt nur den öffentlichen Schlüssel.
 */
namespace Praxisherz\Lizenzserver;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/src/Lizenzen.php';
require __DIR__ . '/src/Einrichtung.php';

$daten = getenv('LIZENZSERVER_DATEN') ?: __DIR__ . '/daten';
$fehlt = array_filter(Einrichtung::ERWEITERUNGEN, fn($e) => !extension_loaded($e));
if (PHP_VERSION_ID < 80100 || $fehlt) {
    fwrite(STDERR, 'Voraussetzungen fehlen: PHP ab 8.1' . ($fehlt ? ' und die Erweiterungen ' . implode(', ', $fehlt) : '') . ". Im Kundenmenü des Webspace einschalten.\n");
    exit(1);
}
if (!is_dir($daten) && !mkdir($daten, 0700, true)) { fwrite(STDERR, "Ordner $daten lässt sich nicht anlegen.\n"); exit(1); }
$datei = $daten . '/config.php';
$config = is_file($datei) ? require $datei : [];

function frage(string $text, bool $geheim = false): string {
    fwrite(STDOUT, $text);
    if ($geheim && stream_isatty(STDIN)) shell_exec('stty -echo 2>/dev/null');
    $a = trim((string)fgets(STDIN));
    if ($geheim && stream_isatty(STDIN)) { shell_exec('stty echo 2>/dev/null'); fwrite(STDOUT, "\n"); }
    return $a;
}

if (in_array('--schluessel', $argv, true)) {
    if (!isset($config['signierschluessel'])) { fwrite(STDERR, "Noch nicht eingerichtet.\n"); exit(1); }
    echo Lizenzen::pem(sodium_crypto_sign_publickey_from_secretkey(base64_decode($config['signierschluessel'])));
    exit(0);
}

$pw = frage(isset($config['passwort_hash']) ? 'Neues Passwort für die Verwaltung (leer = unverändert): ' : 'Passwort für die Verwaltung (mindestens 12 Zeichen): ', true);
$repo = frage('GitHub-Repository [' . (isset($config['quelle']) ? substr($config['quelle'], 7) : 'hau-si/praxisherz') . ']: ');
$token = frage('GitHub-Zugang (Token, nur Lesen; leer = ' . (isset($config['github_token']) && $config['github_token'] !== '' ? 'unverändert' : 'keiner, nur bei öffentlichem Repository') . '): ', true);
$adresse = frage('Öffentliche Adresse des Lizenzservers, z. B. https://lizenz.example.org [' . ($config['adresse'] ?? 'automatisch') . ']: ');
try {
    $config = (new Einrichtung($daten))->speichern($config, $pw, $repo, $token, $adresse);
} catch (Fehler $e) {
    fwrite(STDERR, $e->getMessage() . " Nichts geändert.\n");
    exit(1);
}
echo "\nEingerichtet. Öffentlicher Schlüssel (diesen Text an den Entwickler geben; er ist nicht geheim):\n\n" . Einrichtung::oeffentlich($config) . "\n";
