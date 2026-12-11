<?php
declare(strict_types=1);
// Arbeitsplatz-Starter: POST https://<server>/starter/kasse. Den Starter-Schlüssel prüft vorher die Basis (Einrichtung →
// Arbeitsplätze); eine Anmeldung an Praxisherz gibt es hier nicht. Erlaubt ist nur der Start aus T2med. Die Antwort ist ein
// einmaliger Link https://<server>/#launch=<code>&m=kasse, den die Basis nach der Anmeldung an /kasse/ weiterreicht.
use KienzleKasse\Problem;

require_once __DIR__ . '/json-rahmen.php';

ks_json_antworten(static function (): array {
    ks_json_nur_post();
    // Browser senden Sec-Fetch-Site bzw. Origin, der Starter nicht: So erreicht keine Webseite diese Adresse.
    $vomBrowser = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== '' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== '';
    if ($vomBrowser) throw new Problem('Nur für den Arbeitsplatz-Starter.', 403);
    $eingabe = ks_json_koerper(32768);
    $app = ks_app();
    // Merkmal der Basis (nginx auth_request) nach geprüftem Starter-Schlüssel; ohne es geschieht nichts.
    if (($_SERVER['KIENZLE_STARTER_GEPRUEFT'] ?? '') !== '1') throw new Problem('Starter nicht autorisiert.', 401);
    // Felder des T2med-Aufrufs: action = launch, context_id, fhir_base_url, oauth_token.
    $antwort = $app->launch($eingabe);
    // core.js der Basis erkennt am Zusatz „&m=kasse“, an welches Modul der Code geht.
    if (is_string($antwort['url'] ?? null)) $antwort['url'] = $antwort['url'] . '&m=kasse';
    return $antwort;
}, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 'kienzle-kasse starter',
    'Der Start konnte nicht verarbeitet werden. Bitte erneut aus T2med öffnen.');
