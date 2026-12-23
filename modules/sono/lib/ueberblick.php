<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls sono als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzSono\{Geraete, Speicher};

$geraete = Geraete::liste(true);
$gesehen = array_filter($geraete, static fn($g) => $g['gesehen'] > 0);
$dienst = Geraete::dienst();
$ziel = Speicher::wert('ablage_ziel');
$punkte = [
    ['title' => 'Benötigte Hardware', 'state' => 'done', 'optional' => true, 'hint' => 'Ultraschallgerät mit Netzwerkanschluss und freigeschalteter DICOM-Funktion (Worklist und Storage).', 'link' => '/sono/einstellungen#geraete'],
    ['title' => 'Sonogerät eingerichtet', 'state' => $geraete ? 'done' : 'open', 'hint' => $geraete ? count($geraete) . ' Gerät(e) eingetragen.' : 'Gerät eintragen; danach zeigt die Seite die Werte und eine Anleitung für das Gerät.', 'link' => '/sono/einstellungen?g=neu#geraete'],
];
if ($geraete) {
    $punkte[] = ['title' => 'Empfang für die Sonogeräte läuft', 'state' => $dienst['laeuft'] && $dienst['warteliste'] && $dienst['bilder'] ? 'done' : 'error', 'hint' => $dienst['laeuft'] ? 'Warteliste Port ' . $dienst['ports']['warteliste'] . ', Bilder Port ' . $dienst['ports']['bilder'] . '.' : 'Der Dienst läuft nicht (Einrichtung → Module → Sono).', 'link' => '/sono/einstellungen#zustand'];
    $punkte[] = ['title' => 'Sonogerät hat Bilder geschickt', 'state' => $gesehen ? 'done' : 'open', 'hint' => $gesehen ? 'Verbindung steht.' : 'Am Gerät Server, Ports und Namen eintragen und die Ports in der Firewall für das Netz des Geräts freigeben; dann ein Probebild schicken.', 'link' => '/sono/einstellungen#geraete'];
}
$punkte[] = ['title' => 'Netzwerkordner für Bilder gewählt', 'state' => $ziel !== '' ? 'done' : 'open', 'optional' => true, 'hint' => $ziel !== '' ? 'Bilder und Befunde werden nach Patientennummer abgelegt.' : 'Ohne Netzwerkordner bleiben die Bilder nur auf dem Server.', 'link' => '/sono/einstellungen#bilder'];
$punkte[] = ['title' => 'Knopf „Sono“ in T2med angelegt', 'state' => (int)Speicher::pdo()->query("SELECT COUNT(*) FROM studien WHERE quelle = 't2med'")->fetchColumn() > 0 ? 'done' : 'open', 'optional' => true, 'hint' => 'Adresse für die Drittanbieter-Anbindung steht unter Einrichtung → T2med → Drittanbieter.', 'link' => ''];
echo json_encode(['items' => $punkte, 'auskunft' => (static function (): ?array { try { return PraxisherzSono\Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
