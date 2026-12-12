<?php
declare(strict_types=1);
// JSON-Schnittstelle der Einstellungsseite. Angemeldet über Praxisherz; die CSRF-Marke von Praxisherz kommt als Kopfzeile
// (X-Praxisherz-Csrf, ersatzweise X-CSRF-Token). Die Prüfung der Rechte und der Aktionen übernimmt SettingsPage.
use PraxisherzKasse\{App, Problem, SettingsPage, Suite};

require_once __DIR__ . '/json-rahmen.php';

ks_json_antworten(static function (): array {
    ks_json_nur_post();
    ks_require_same_site();
    $eingabe = ks_json_koerper(65536);
    $grundwerte = ks_base_config();
    $herkunft = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $erwartet = rtrim((string)$grundwerte->get('app', 'base_url'), '/');
    if ($herkunft !== '' && $herkunft !== $erwartet) throw new Problem('Unzulässiger Ursprung.', 403);
    $marke = $_SERVER['HTTP_X_PRAXISHERZ_CSRF'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    return (new SettingsPage($grundwerte))->handle(App::string($eingabe, 'action', 32), $eingabe, $marke);
}, JSON_UNESCAPED_UNICODE, 'praxisherz-kasse settings', 'Interner Fehler. Details im Systemprotokoll: journalctl -t praxisherz-kasse-php.', true,
    // Heikle Änderung ohne frische Bestätigung: Die Seite schickt den Browser zur Bestätigung der Basis und danach wieder zurück.
    static fn(Problem $p): array => $p->getMessage() === SettingsPage::CONFIRM_ERROR
        ? ['bestaetigen' => Suite::modul()->bestaetigenAdresse(ks_url('settings.php'))] : []);
