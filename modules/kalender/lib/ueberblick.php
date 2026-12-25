<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls kalender als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzKalender\{Oeffnung, T2medSperre, Terminarten, Zeitplan};

$zeiten = array_filter(Terminarten::liste(), static fn(array $a): bool => Zeitplan::hatZeiten((string)$a['kennung']));
$t2med = T2medSperre::hinweis(Oeffnung::paket(kal_modul()));
$punkte = [
    ['title' => 'Terminzeiten eingetragen', 'state' => $zeiten ? 'done' : 'open', 'hint' => $zeiten ? 'Zeiten stehen für: ' . implode(', ', array_column($zeiten, 'name')) . '.' : 'Wochentage, Uhrzeiten und Dauer eintragen. Vorher gibt es keine freien Termine.', 'link' => '/kalender/einstellungen#zeiten'],
];
if ($zeiten) $punkte[] = ['title' => 'Terminzeiten auch in T2med gesperrt', 'state' => $t2med === '' ? 'done' : 'open', 'hint' => $t2med === '' ? 'Als erledigt abgehakt.' : 'Sonst kann dieselbe Zeit in T2med noch einmal vergeben werden. Danach in den Einstellungen abhaken.', 'link' => '/kalender/einstellungen#zeiten'];
echo json_encode(['items' => $punkte, 'auskunft' => (static function (): ?array { try { return PraxisherzKalender\Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
