<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $hier = '/personal/einstellungen';
        $jahre = (int)Zeiten::einstellung('zeit_aufbewahren');
        $an = Fristen::mailAdressen();
        $urlaub = Urlaub::einstellung('urlaub_mail') === '1';
        return ['fristen' => [
            ['was' => 'Zeiterfassung (Arbeitszeiten, Protokoll)', 'nach' => $jahre >= Zeiten::AUFBEWAHREN_MIN ? $jahre . ' vollen Jahren' : '', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Abgesagte Bewerbungen mit Unterlagen', 'nach' => intdiv(Bewerbungen::LOESCHEN_TAGE, 30) . ' Monaten', 'link' => ''],
            ['was' => 'Lehrpraxis: nach einer Zusage, mit allen Dokumenten', 'nach' => Lehrpraxis::LOESCHEN_JAHRE . ' Jahren (ab Ende des Praktikums)', 'link' => ''],
            ['was' => 'Lehrpraxis: Bewerbungen über Homepage oder Fragebogen ohne Zusage', 'nach' => intdiv(Bewerbungen::LOESCHEN_TAGE, 30) . ' Monaten (ab Absage oder Wunschzeitraum), sonst 1 Jahr', 'link' => ''],
            ['was' => 'Anträge zu Arbeitskleidung, Fahrtkosten und Arzttermin', 'nach' => 'einem Jahr (ab der Entscheidung)', 'link' => ''],
            ['was' => 'Verbandbuch', 'nach' => Verbandbuch::JAHRE . ' Jahren', 'link' => ''],
            ['was' => 'Meldung an Telefon und Dokumente, wer fehlt (nur Anmeldename)', 'nach' => 'dem jeweiligen Tag', 'link' => ''],
            ['was' => 'Meldung an die Basis: Qualifikationen für Hausbesuche (nur Anmeldename)', 'nach' => 'dem Austritt', 'link' => ''],
            ['was' => 'Personalakten, Verträge, Dokumente', 'nach' => '', 'link' => '']], 'ki' => [],
            'mails' => [['was' => 'Fristen (Nachweise, Verträge, Gespräche)', 'an' => $an, 'noetig' => true, 'link' => $hier . '#erinnerungen'],
                ['was' => 'Neuer Urlaubsantrag', 'an' => $urlaub ? $an : [], 'noetig' => $urlaub, 'hinweis' => $urlaub ? '' : 'ausgeschaltet', 'link' => $hier . '#urlaub'],
                ['was' => 'Eingangsbestätigung einer Bewerbung', 'an' => [], 'noetig' => false, 'hinweis' => Bewerbungen::autoEingang() ? 'geht an die Person, die sich bewirbt' : 'ausgeschaltet', 'link' => '/personal/team?ansicht=bewerbungen']]];
    }
}
