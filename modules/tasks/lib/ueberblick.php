<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls tasks als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
echo json_encode(['items' => PraxisherzTasks\Aufgaben::ueberblick(), 'auskunft' => (static function (): ?array { try { return PraxisherzTasks\Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
