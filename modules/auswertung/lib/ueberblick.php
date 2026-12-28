<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls auswertung als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzAuswertung\{Auskunft, Einst, Speicher};

$da = Speicher::zahl('SELECT COUNT(DISTINCT quartal) FROM einlesungen WHERE aktiv = 1');
$punkte = [
    ['title' => 'Fachrichtung gewählt', 'state' => Einst::gefragt() ? 'done' : 'open', 'hint' => 'Danach richten sich Leistungsgruppen und Regeln.', 'link' => '/auswertung/einstellungen#paket', 'optional' => true],
    ['title' => 'Erste Zahlen da', 'state' => $da > 0 ? 'done' : 'open', 'hint' => $da > 0 ? $da . ($da === 1 ? ' Quartal ist' : ' Quartale sind') . ' da.' : 'In T2med die Statistiken EBM-Ziffern, GOÄ-Ziffern und HZV für ein Quartal ausgeben und hier hineinziehen. Oder die Zahlen nachts aus der T2med-Sicherung holen lassen.', 'link' => '/auswertung/einlesen', 'optional' => true],
];
echo json_encode(['items' => $punkte, 'auskunft' => (static function (): ?array { try { return Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
