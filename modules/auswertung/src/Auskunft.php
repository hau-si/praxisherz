<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $j = Einst::aufheben();
        return ['fristen' => [
            ['was' => 'Eingelesene Quartale (Summen je Ziffer, ohne Patienten) und Zahlen zum Quartal', 'nach' => $j > 0 ? $j . ' Jahren' : '', 'link' => '/auswertung/einstellungen#aufbewahrung'],
            ['was' => 'Geprüfte, aber nicht übernommene Dateien (nur Summen)', 'nach' => '1 Stunde', 'link' => ''],
            ['was' => 'Statistikdateien aus T2med', 'nach' => 'dem Lesen sofort', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
