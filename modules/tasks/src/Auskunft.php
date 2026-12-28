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
            ['was' => 'Abgehakte Aufgaben und Messwerte', 'nach' => Aufgaben::ERLEDIGT_JAHRE . ' Jahren (beim nächsten Update)', 'link' => ''],
            ['was' => 'Arbeitsplatzwahl je Tag', 'nach' => Aufgaben::WAHL_TAGE . ' Tagen (beim nächsten Update)', 'link' => ''],
            ['was' => 'Übernommene Aufgaben Abwesender', 'nach' => Uebernahme::AUFBEWAHREN . ' Tagen', 'link' => ''],
            ['was' => 'Gerätebuch mit Wartungen und Dokumenten', 'nach' => '', 'link' => '']], 'ki' => [],
            'mails' => [['was' => 'Messwert außerhalb des Sollbereichs', 'an' => Aufgaben::meldeAdressen(), 'noetig' => true, 'link' => '/tasks/listen#benachrichtigung']]];
    }
}
