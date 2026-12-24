<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). Nie Patientendaten. */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $t = Pflege::tage();
        return ['fristen' => [
            ['was' => 'Termine mit Patient, Anlass, AU und Handynummer', 'nach' => $t === 1 ? '1 Tag' : $t . ' Tagen', 'link' => '/kalender/einstellungen#aufbewahrung'],
            ['was' => 'Kennungen der Online-Buchungen (ohne Patienten, gegen doppelte Übernahme)', 'nach' => '45 Tagen', 'link' => ''],
            ...Zaehler::fristen(),
            ['was' => 'Terminarten, Zeiten und Anlässe (ohne Patienten)', 'nach' => '', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
