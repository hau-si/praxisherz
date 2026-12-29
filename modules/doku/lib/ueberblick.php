<?php
declare(strict_types=1);
// Einrichtungs-Überblick des Moduls doku als JSON (Aufruf über bin/setup-overview).
require_once dirname(__DIR__) . '/src/bootstrap.php';
use PraxisherzDoku\{Anweisung, Auskunft, Ki, Speicher};

$k = doku_modul();
$ton = Ki::zustand($k, 'ton');
$text = Ki::zustand($k, 'text');
$frei = Anweisung::freigabe();
$t2 = PraxisherzGdt::haken($k);
$start = (int)Speicher::pdo()->query("SELECT EXISTS (SELECT 1 FROM sitzungen WHERE probe = 0)")->fetchColumn() === 1;
$punkte = [
    ['title' => 'Spracherkennung gewählt', 'state' => $ton['an'] ? 'done' : 'open', 'hint' => $ton['an'] ? 'Aufnahmen wandelt „' . $ton['anbieter']['name'] . '“ in Text um.' : $ton['grund'], 'link' => '/doku/einstellungen#ki'],
    ['title' => 'Anweisung für den Entwurf ärztlich freigegeben', 'state' => $frei ? 'done' : 'open', 'hint' => $frei ? 'Freigegeben von ' . $frei['name'] . '.' : 'Eine Ärztin oder ein Arzt liest die Anweisung und gibt sie frei; vorher schreibt die KI keinen Entwurf.', 'link' => '/doku/einstellungen#anweisung'],
    ['title' => 'KI für den Entwurf gewählt', 'state' => $text['an'] ? 'done' : 'open', 'hint' => $text['an'] ? 'Entwürfe schreibt „' . $text['anbieter']['name'] . '“.' : $text['grund'], 'link' => '/doku/einstellungen#ki'],
    ['title' => 'Weg zu T2med eingeschaltet', 'state' => $t2['gdt'] || $t2['fhir'] ? 'done' : 'open', 'hint' => $t2['gdt'] ? 'GDT ist eingeschaltet: T2med ruft das Gerät auf, der Eintrag geht an denselben PC zurück.' : ($t2['fhir'] ? 'Aufruf über FHIR ist eingeschaltet.' : 'Unter „Zugang je Modul“ GDT für Doku einschalten.'), 'link' => '/doku/einstellungen#akte'],
    ['title' => '„Gespräch dokumentieren“ aus T2med aufgerufen', 'state' => $start ? 'done' : 'open', 'optional' => true, 'hint' => 'Einrichtung → T2med zeigt, wie das Gerät bzw. der Knopf in T2med angelegt wird.', 'link' => ''],
];
echo json_encode(['items' => $punkte, 'auskunft' => (static function (): ?array { try { return Auskunft::sammeln(); } catch (Throwable) { return null; } })()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
