<?php
declare(strict_types=1);
/**
 * Praxisherz Forum: Eingang. Aufgerufen von der kleinen Startdatei im Internet-Ordner (forum-start/index.php), selbst nie direkt erreichbar.
 * Alle Adressen sind Parameter der Startdatei (/forum/?t=12); deshalb braucht es keine Umschreiberegeln, und WordPress daneben bleibt unberührt.
 * Auf der Kommandozeile (freiwillige geplante Aufgabe): verschickt wartende E-Mails und räumt auf.
 */
namespace Praxisherz\Forum;

use Praxisherz\Lizenzserver\{Lizenzen, Post};

// Meldungen von PHP könnten Pfade und Zeilen aus config.php zeigen: immer nur ins Protokoll
ini_set('display_errors', '0');
$wurzel = dirname(__DIR__);
require_once $wurzel . '/src/Lizenzen.php';
foreach (['Daten', 'Praxen', 'Text', 'Dateien', 'Texte', 'Boten', 'Konten', 'Themen', 'Zugang', 'Ansicht', 'Eingang'] as $k) require_once __DIR__ . '/src/' . $k . '.php';

date_default_timezone_set('Europe/Berlin');
$basis = PHP_SAPI === 'cli' ? '' : rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
try {
    // Freischaltungen und E-Mail kommen vom Lizenzserver. Fehlen sie, bleibt das Forum geschlossen.
    foreach (['Freischaltungen', 'Post'] as $k) if (is_file($wurzel . '/src/' . $k . '.php')) require_once $wurzel . '/src/' . $k . '.php';
    $test = (bool)getenv('LIZENZSERVER_TEST');
    $ordner = getenv('LIZENZSERVER_DATEN') ?: $wurzel . '/daten';
    // Die Verwaltung läuft unter einer anderen Adresse mit eigenem Zwischenspeicher: Ohne das gälte „Sofort ausschalten“ hier erst später
    if (function_exists('opcache_invalidate')) @opcache_invalidate($ordner . '/config.php', true);
    $c = is_file($ordner . '/config.php') ? require $ordner . '/config.php' : [];
    $c = is_array($c) ? $c : [];
    $salz = (string)($c['salz'] ?? '');
    // Nur das Nötige behalten: Signierschlüssel, GitHub-Token und Passwort gehen das Forum nichts an
    $einst = ['forum' => is_array($c['forum'] ?? null) ? $c['forum'] : [], 'post' => is_array($c['post'] ?? null) ? $c['post'] : [], 'bindung' => Eingang::bindung($c)];
    unset($c);

    $senden = null;
    if ($test && getenv('FORUM_POST')) {
        $senden = static function (string $an, string $betreff, string $text): void {
            if (is_file(getenv('FORUM_POST') . '.fehler')) throw new \RuntimeException('Nachbau: Versand scheitert');
            file_put_contents((string)getenv('FORUM_POST'), json_encode(['an' => $an, 'betreff' => $betreff, 'text' => $text], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        };
    } elseif (class_exists(Post::class) && ($post = new Post($einst['post']))->bereit()) {
        $senden = static function (string $an, string $betreff, string $text) use ($post): void { $an === '' ? $post->anHerausgeber($betreff, $text) : $post->anPraxis($an, $betreff, $text); };
    }
    $eingang = new Eingang($ordner . '/' . Daten::DATEI, $salz, $einst, static fn(): Praxen => Praxenquelle::oeffnen($ordner, $salz), $senden, $basis, Lizenzen::netz((string)($_SERVER['REMOTE_ADDR'] ?? '')), !$test);
} catch (\Throwable $e) {
    error_log('Forum (Start): ' . get_class($e) . ' in ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Wortlaut
    if (PHP_SAPI === 'cli') exit(1);
    http_response_code(503);
    foreach (["Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; frame-ancestors 'none'", 'X-Robots-Tag: noindex', 'Cache-Control: no-store'] as $h) header($h);
    echo Ansicht::schlicht($basis, 'Das Forum ist gerade nicht erreichbar.', 'Bitte versuchen Sie es in ein paar Minuten noch einmal.');
    return;
}
PHP_SAPI === 'cli' ? $eingang->dienst() : $eingang->bedienen();
