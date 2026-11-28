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

$daten = getenv('LIZENZSERVER_DATEN') ?: __DIR__ . '/daten';
$fehlt = array_filter(['sodium', 'pdo_sqlite', 'curl', 'mbstring'], fn($e) => !extension_loaded($e));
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

if (!isset($config['signierschluessel'])) {
    $paar = sodium_crypto_sign_keypair();
    $config['signierschluessel'] = base64_encode(sodium_crypto_sign_secretkey($paar));
    $config['salz'] = bin2hex(random_bytes(16));
    echo "Neues Schlüsselpaar zum Signieren erzeugt.\n";
}
$pw = frage(isset($config['passwort_hash']) ? 'Neues Passwort für die Verwaltung (leer = unverändert): ' : 'Passwort für die Verwaltung (mindestens 12 Zeichen): ', true);
if ($pw !== '' || !isset($config['passwort_hash'])) {
    if (mb_strlen($pw) < 12) { fwrite(STDERR, "Das Passwort braucht mindestens 12 Zeichen. Nichts geändert.\n"); exit(1); }
    $config['passwort_hash'] = password_hash($pw, PASSWORD_DEFAULT);
}
$repo = frage('GitHub-Repository [' . (isset($config['quelle']) ? substr($config['quelle'], 7) : 'hau-si/praxisherz') . ']: ');
if ($repo === '') $repo = isset($config['quelle']) ? substr($config['quelle'], 7) : 'hau-si/praxisherz';
if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#D', $repo)) { fwrite(STDERR, "Repository ungültig (Form: besitzer/name).\n"); exit(1); }
$config['quelle'] = 'github:' . $repo;
$token = frage('GitHub-Zugang (Token, nur Lesen; leer = ' . (isset($config['github_token']) && $config['github_token'] !== '' ? 'unverändert' : 'keiner, nur bei öffentlichem Repository') . '): ', true);
if ($token !== '') $config['github_token'] = $token;
$config['github_token'] ??= '';
$adresse = frage('Öffentliche Adresse des Lizenzservers, z. B. https://lizenz.example.org [' . ($config['adresse'] ?? 'automatisch') . ']: ');
if ($adresse !== '') {
    if (!preg_match('#^https://[A-Za-z0-9.-]+(/[A-Za-z0-9._/-]*)?$#D', $adresse)) { fwrite(STDERR, "Adresse ungültig (muss mit https:// beginnen).\n"); exit(1); }
    $config['adresse'] = rtrim($adresse, '/');
}
$tmp = $datei . '.neu';
file_put_contents($tmp, "<?php\n// Praxisherz-Lizenzserver: Einstellungen. GEHEIM – nie weitergeben, nie ins Repository.\nreturn " . var_export($config, true) . ";\n");
chmod($tmp, 0600);
rename($tmp, $datei);
new Lizenzen($daten . '/lizenzen.sqlite', base64_decode($config['signierschluessel']));
echo "\nEingerichtet. Öffentlicher Schlüssel (diesen Text an den Entwickler geben; er ist nicht geheim):\n\n"
    . Lizenzen::pem(sodium_crypto_sign_publickey_from_secretkey(base64_decode($config['signierschluessel']))) . "\n";
