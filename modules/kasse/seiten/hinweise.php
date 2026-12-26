<?php
declare(strict_types=1);
// Was ansteht, für Seitenleiste und Morgenübersicht der Basis (docs/MODUL-SCHNITTSTELLE.md): offene Rechnungen im Eingang, Briefe zur Bestätigung.
// Nur lesend und nur Zahlen, keine Patientennamen. Ohne das Recht „kassieren“ eine leere Liste.
use PraxisherzKasse\Suite;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
if (Suite::modul()->benutzer() === '') { http_response_code(403); echo '{"error":"Keine Anmeldung."}'; exit; }
try {
    $liste = Suite::can('kassieren') ? ks_app()->hinweise(Suite::base()) : [];
    if (Suite::can('letter')) $liste = [...$liste, ...ks_app()->briefHinweise(Suite::base())];
    // Fehlgeschlagene Übertragungen an die Buchhaltung sehen nur Admins.
    // Sie zählen nicht in die Zahl am Menüeintrag (nur offene Rechnungen), stehen aber im Überblick.
    if (Suite::isAdmin()) $liste = [...$liste, ...array_map(static fn(array $h): array => ['zahl' => 0] + $h, ks_app()->buchhaltung()->hinweise(Suite::base()))];
    echo json_encode(['hinweise' => $liste], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('kasse hinweise: ' . get_class($e));
    http_response_code(500);
    echo '{"error":"Nicht erreichbar."}';
}
