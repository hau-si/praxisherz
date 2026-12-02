<?php
declare(strict_types=1);
// Nachgestelltes seven.io für die Tests (eingebauter PHP-Server): nimmt POST /sms an, merkt Empfänger und Text in SMS_NACHBAU (JSON-Liste).
// Schlüssel „falsch…“ wird mit 401 abgelehnt.
$datei = (string)getenv('SMS_NACHBAU');
$pfad = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_ends_with($pfad, '/sms')) { http_response_code(404); echo '{}'; return; }
$schluessel = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($schluessel === '' || str_starts_with($schluessel, 'falsch')) { http_response_code(401); echo '{"success":"900"}'; return; }
$j = json_decode((string)file_get_contents('php://input'), true);
$liste = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
$liste[] = ['an' => $j['to'] ?? '', 'text' => $j['text'] ?? '', 'von' => $j['from'] ?? '', 'schluessel' => $schluessel];
file_put_contents($datei, json_encode($liste));
echo '{"success":"100","total_price":0.075}';
