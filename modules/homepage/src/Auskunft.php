<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $e = Anfragen::einstellungen();
        return ['internet' => array_filter(['homepage' => Homepage::adresse(), 'termin' => $e['eigen']]), 'fristen' => [
            ['was' => 'Online-Anfragen auf der Homepage, falls der Server sie nicht abholt', 'nach' => '7 Tagen', 'link' => ''],
            ['was' => 'Bewerbungen auf der Homepage, falls der Server sie nicht abholt', 'nach' => '14 Tagen', 'link' => ''],
            ['was' => 'Liste verworfener Anfragen (nur Zeit und Grund)', 'nach' => '30 Tagen', 'link' => '']],
            'ki' => [['aufgabe' => 'Mitteilungen entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }
}
