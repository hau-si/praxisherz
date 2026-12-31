<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        return ['fristen' => [['was' => 'QM-Dokumente mit allen Fassungen und Lesebestätigungen', 'nach' => '', 'link' => ''],
            ['was' => 'Kühlschrank: einzelne Messwerte und Berichte des Messgeräts', 'nach' => Kuehl::jahre() . (Kuehl::jahre() === 1 ? ' Jahr' : ' Jahren'), 'link' => '/qm/kuehlschrank/einstellungen#aufbewahrung'],
            ['was' => 'Kühlschrank: Tageswerte, Abweichungen und Antworten (Monatsnachweis)', 'nach' => '', 'link' => ''],
            ['was' => 'Protokolle der Teambesprechung mit Nachträgen, Aufgaben und Lesebestätigungen', 'nach' => '', 'link' => ''],
            ['was' => 'Fehler und Beschwerden mit Maßnahmen (löschen mit dem Recht dafür)', 'nach' => '', 'link' => ''],
            ['was' => 'Schwarzes Brett: abgehängte Mitteilungen mit Anhängen und Lesebestätigungen', 'nach' => Brett::JAHRE . ' Jahr', 'link' => ''],
            ['was' => 'Team-Ecke: Danke-Karten, Fragen mit Antworten, Ziehungen, Ziele und Steckbriefe', 'nach' => Teamecke::JAHRE . ' Jahr', 'link' => ''],
            ['was' => 'Abgeschlossene Diskussionen mit Beiträgen, Umfragen und Unterlagen', 'nach' => Diskussion::JAHRE . ' Jahre', 'link' => ''],
            ['was' => 'Nachweise der internen Fortbildung', 'nach' => Lektionen::JAHRE . ' Jahre', 'link' => ''],
            ['was' => 'Gefährdungsbeurteilungen mit Maßnahmen (löschen mit dem Recht dafür)', 'nach' => '', 'link' => ''],
            ['was' => 'Reste abgebrochener Importe', 'nach' => '1 Tag', 'link' => '']], 'ki' => [], 'mails' => []];
    }
}
