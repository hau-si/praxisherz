<?php
declare(strict_types=1);
// Klingel des Rechnungseingangs (App::eingangMelden): nur ein Wert, der sich bei jeder neuen Rechnung ändert. Ohne Datenbank und
// ohne Patientendaten, damit offene Kassenfenster ihn alle 2 s abfragen können. Nur mit dem Recht „kassieren“.
use PraxisherzKasse\{App, Suite};

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo '{"error":"Nur GET."}'; exit; }
if (Suite::modul()->benutzer() === '' || !Suite::can('kassieren')) { http_response_code(403); echo '{"error":"Nicht erlaubt."}'; exit; }
try {
    echo json_encode(['stand' => App::eingangStand((string)ks_base_config()->get('app', 'state_dir'))]);
} catch (Throwable $e) {
    error_log('kasse eingang-stand: ' . get_class($e));
    http_response_code(500);
    echo '{"error":"Nicht erreichbar."}';
}
