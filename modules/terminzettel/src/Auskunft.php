<?php
declare(strict_types=1);
namespace PraxisherzTerminzettel;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        return ['fristen' => [['was' => 'Terminzettel werden nicht gespeichert; Druckprotokoll ohne Patientendaten', 'nach' => '40 Aufträgen', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
