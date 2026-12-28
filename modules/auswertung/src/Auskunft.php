<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $j = Einst::aufheben();
        return ['fristen' => [
            ['was' => 'Quartale aus Dateien und aus der T2med-Sicherung (Summen je Ziffer, ohne Patienten) und Zahlen zum Quartal', 'nach' => $j > 0 ? $j . ' Jahren' : '', 'link' => '/auswertung/einstellungen#aufbewahrung'],
            ['was' => 'Geprüfte, aber nicht übernommene Dateien (nur Summen)', 'nach' => '1 Stunde', 'link' => ''],
            ['was' => 'Hinweise je Patient und die Angaben dazu aus der T2med-Sicherung (nur der letzte Stand); beim Ausschalten sofort', 'nach' => Patienten::TAGE . ' Tagen ohne neue Lieferung', 'link' => ''],
            ['was' => 'Statistikdateien aus T2med', 'nach' => 'dem Lesen sofort', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
