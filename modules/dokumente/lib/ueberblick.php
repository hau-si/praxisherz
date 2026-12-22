<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls dokumente als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
echo json_encode(['items' => PraxisherzDokumente\Dokumente::ueberblick(), 'auskunft' => (static function (): ?array { try { return PraxisherzDokumente\Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
