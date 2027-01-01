<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(Config $config): array {
        return ['fristen' => [...Aufbewahrung::auskunft($config),
            ['was' => 'Zahlungen, Belege und Stornos', 'nach' => '', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
