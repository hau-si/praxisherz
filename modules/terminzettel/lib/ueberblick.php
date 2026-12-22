<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls terminzettel als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
echo json_encode(['items' => PraxisherzTerminzettel\Seite::ueberblick(), 'auskunft' => (static function (): ?array { try { return PraxisherzTerminzettel\Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
