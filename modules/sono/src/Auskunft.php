<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $m = (int)Speicher::wert('behalten_monate', '0');
        return ['fristen' => [
            ['was' => 'Bilder auf dem Server (danach nur noch im Netzwerkordner)', 'nach' => $m > 0 ? ($m === 1 ? '1 Monat' : $m . ' Monaten') : '', 'link' => '/sono/einstellungen#bilder'],
            ['was' => 'Unbekannte Messwert-Kennungen der Geräte', 'nach' => '30 Tagen', 'link' => ''],
            ['was' => 'Untersuchungen und Befunde', 'nach' => '', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
