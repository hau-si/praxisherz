<?php
declare(strict_types=1);
// Gemeinsamer Ablauf der JSON-Schnittstellen der Kasse (api.php, settings-api.php, starter.php):
// Kopfzeilen setzen, den Körper einer POST-Anfrage als JSON-Objekt lesen und Fehler einheitlich beantworten.
// Wird nur von den Seiten eingebunden; der Router liefert diese Datei nie selbst aus.
use PraxisherzKasse\Problem;

/** Nur POST zulassen. */
function ks_json_nur_post(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new Problem('POST erforderlich.', 405);
}

/**
 * Körper der Anfrage als JSON-Objekt. $grenze ist die größte erlaubte Länge in Bytes; gemeldete und tatsächliche Länge
 * werden beide geprüft (gelesen wird ein Byte mehr, damit zu lange Körper auffallen).
 */
function ks_json_koerper(int $grenze): array {
    $zuGross = new Problem('Anfrage zu groß.', 413);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $grenze) throw $zuGross;
    $art = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_starts_with($art, 'application/json')) throw new Problem('JSON erforderlich.', 415);
    $text = ks_body($grenze + 1);
    if (strlen($text) > $grenze) throw $zuGross;
    try {
        $daten = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw new Problem('Ungültige JSON-Anfrage.');
    }
    if (!is_array($daten)) throw new Problem('Ungültige Anfrage.');
    return $daten;
}

/**
 * Führt $arbeit aus und schickt deren Ergebnis als JSON. Ein Problem wird mit seinem HTTP-Status und Text beantwortet
 * ($zusatz darf weitere Felder ergänzen), alles andere mit 500 und $notfall; ins Protokoll kommt nur die Fehlerklasse
 * (mit $mitText zusätzlich der Fehlertext), nie Anfrageinhalte, Tokens oder Patientendaten.
 */
function ks_json_antworten(callable $arbeit, int $flags, string $protokoll, string $notfall, bool $mitText = false, ?callable $zusatz = null): void {
    foreach (['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store',
        'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer'] as $name => $wert) {
        header($name . ': ' . $wert);
    }
    $fehlerFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    try {
        $text = json_encode($arbeit(), $flags | JSON_THROW_ON_ERROR);
    } catch (Problem $p) {
        http_response_code($p->http);
        $text = json_encode(['error' => $p->getMessage()] + ($zusatz ? $zusatz($p) : []), $fehlerFlags);
    } catch (\Throwable $t) {
        error_log($protokoll . ': ' . get_class($t) . ($mitText ? ': ' . $t->getMessage() : ''));
        http_response_code(500);
        $text = json_encode(['error' => $notfall], $fehlerFlags);
    }
    echo $text;
}
