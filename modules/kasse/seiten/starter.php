<?php
declare(strict_types=1);
// Arbeitsplatz-Starter: POST https://<server>/starter/kasse. Den Starter-Schlüssel prüft vorher die Basis (Einrichtung →
// Arbeitsplätze); eine Anmeldung an Praxisherz gibt es hier nicht. Erlaubt ist nur der Start aus T2med. Die Antwort ist ein
// einmaliger Link https://<server>/kasse/#launch=<code>&m=kasse (direkt in die Kasse; ohne Anmeldung merkt sich die Anmeldeseite der Basis
// den Code und die Kasse nimmt ihn danach aus dem Tab).
// Schnell: Die Antwort geht sofort zurück, damit der Browser schon öffnet; den Patienten lädt derselbe PHP-Prozess danach aus T2med
// (fastcgi_finish_request). Das Einlösen des Startlinks im Browser wartet darauf.
use PraxisherzKasse\Problem;
use PraxisherzKasse\Suite;

require_once __DIR__ . '/json-rahmen.php';

ks_json_antworten(static function (): array {
    ks_json_nur_post();
    // Browser senden Sec-Fetch-Site bzw. Origin, der Starter nicht: So erreicht keine Webseite diese Adresse.
    $vomBrowser = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '';
    if ($vomBrowser) throw new Problem('Nur für den Arbeitsplatz-Starter.', 403);
    $eingabe = ks_json_koerper(32768);
    $app = ks_app();
    // Merkmal der Basis (nginx auth_request) nach geprüftem Starter-Schlüssel; ohne es geschieht nichts.
    if (($_SERVER['PRAXISHERZ_STARTER_GEPRUEFT'] ?? '') !== '1') throw new Problem('Starter nicht autorisiert.', 401);
    // Aufruf über GDT: die Datei von T2med liegt im Aufruf; kein Abruf bei T2med nötig, deshalb in einem Schritt.
    try {
        $gdt = \PraxisherzGdt::istAufruf(Suite::modul(), $eingabe);
    } catch (\InvalidArgumentException $f) {
        throw new Problem($f->getMessage(), 409);
    }
    if ($gdt) {
        try {
            $antwort = $app->launchGdt(Suite::modul(), $eingabe);
        } catch (\InvalidArgumentException $f) {
            throw new Problem($f->getMessage());
        }
        $antwort['url'] = str_replace('/#launch=', Suite::base() . '/#launch=', $antwort['url']) . '&m=kasse';
        return $antwort;
    }
    // Felder des T2med-Aufrufs: action = launch, context_id, fhir_base_url, oauth_token.
    [$antwort, $weiter] = $app->launchVorbereiten($eingabe);
    register_shutdown_function(static function () use ($weiter): void {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();   // Antwort ist beim Starter, der Browser öffnet schon
        $weiter();
    });
    // Direkt unter /kasse/ (spart die Startseite der Basis); „&m=kasse“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss.
    $antwort['url'] = str_replace('/#launch=', Suite::base() . '/#launch=', $antwort['url']) . '&m=kasse';
    return $antwort;
}, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 'praxisherz-kasse starter',
    'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.');
