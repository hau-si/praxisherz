<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        return ['fristen' => [
            ['was' => 'Erledigte Notizen der Pinnwand', 'nach' => Notizen::AUFBEWAHREN . ' Tagen', 'link' => ''],
            ['was' => 'Bestellte Artikel (Verlauf)', 'nach' => Bestellung::AUFBEWAHREN . ' Tagen', 'link' => ''],
            ['was' => 'Abgehakte Aufgaben, Messwerte, Gerätebuch', 'nach' => '', 'link' => '']], 'ki' => [],
            'mails' => [['was' => 'Messwert außerhalb des Sollbereichs', 'an' => Aufgaben::meldeAdressen(), 'noetig' => true, 'link' => '/tasks/listen#benachrichtigung']]];
    }
}
