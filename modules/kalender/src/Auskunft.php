<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). Nie Patientendaten. */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $t = Pflege::tage();
        return ['fristen' => [
            ['was' => 'Termine mit Patient, Anlass, AU, Handynummer und Vermerk „in der Akte“', 'nach' => $t === 1 ? '1 Tag' : $t . ' Tagen', 'link' => '/kalender/einstellungen#aufbewahrung'],
            ['was' => 'Kennungen der Online-Buchungen (ohne Patienten, gegen doppelte Übernahme)', 'nach' => '45 Tagen', 'link' => ''],
            ...Zaehler::fristen(),
            ['was' => 'Warteliste: Einträge, die erledigt oder zurückgezogen sind', 'nach' => Warteliste::BLEIBT . ' Tagen', 'link' => ''],
            ['was' => 'Online-Sperren mit Begründung und Gespräch (nach ihrem Ende)', 'nach' => '12 Monaten', 'link' => ''],
            ['was' => 'Antwort, ob der Computer anrufen darf (nur Prüfwert der Patientennummer)', 'nach' => intdiv(Erinnerungsanruf::JA_TAGE, 365) . ' Jahren', 'link' => ''],
            ['was' => 'Zahlen je Woche (ohne Patienten)', 'nach' => Auswertung::MONATE . ' Monaten', 'link' => ''],
            ['was' => 'Terminarten, Zeiten und Anlässe (ohne Patienten)', 'nach' => '', 'link' => '']], 'ki' => [self::ki()], 'mails' => []];
    }

    /** KI-Suche nach dem Anlass (Vorgabe aus); „an“ heißt: Sie darf gerade wirklich fragen. */
    private static function ki(): array {
        $k = \kal_modul(); $id = AnlassKi::einstellung()['anbieter'];
        $a = $id !== '' ? $k->kiAnbieterMit($id) : null; $an = AnlassKi::anbieter($k) !== null;
        return ['aufgabe' => 'Anlass zu einem Stichwort finden (ohne Angaben zum Patienten)', 'anbieter' => (string)($a['name'] ?? ''), 'modell' => $a ? \PraxisherzModul::kiModell('', $a, 'kurz') : '', 'extern' => $a ? (bool)$a['extern'] : null,
            'an' => $an, 'grund' => match (true) { $id === '' || $an => '', !$a => 'Der Anbieter ist in der Basis entfernt.', !$a['bereit'] => 'Der Anbieter ist nicht bereit.', default => 'Die Zustimmung zum externen Anbieter fehlt.' }, 'link' => '/kalender/einstellungen#anlass-ki'];
    }
}
