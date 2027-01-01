<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $e = Einladungen::einstellungen();
        $s = Scores::einstellungen();
        $hier = '/fragebogen/einstellungen';
        return ['internet' => array_filter(Postfach::rechtlichesEigen()), 'fristen' => [
            ['was' => 'In T2med abgelegte Fragebögen', 'nach' => $e['behalten_tage'] . ' Tagen', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Abgelaufene Einladungen', 'nach' => $e['abgelaufen_tage'] . ' Tagen', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Zurückgezogene Einladungen (sobald der Briefkasten sie gelöscht hat)', 'nach' => Einladungen::zurueckTage() . (Einladungen::zurueckTage() === 1 ? ' Tag' : ' Tagen'), 'link' => ''],
            ['was' => 'Über feste Links ausgefüllt und keinem Patienten zugeordnet', 'nach' => $e['ohne_tage'] . ' Tagen', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Verlauf der Scores', 'nach' => $s['verlauf_tage'] . ' Tagen', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Gemerkte Angaben für die Scores', 'nach' => Mappe::angabenTage() . ' Tagen', 'link' => $hier . '#scores'],
            ['was' => 'Ausgefüllte, noch nicht abgelegte Fragebögen', 'nach' => '', 'link' => ''],
            ...(Stiftdaten::an() ? [['was' => 'Strichverlauf der Unterschrift (nur verschlüsselt, auch im PDF)', 'nach' => 'mit dem Fragebogen', 'link' => $hier . '#stiftdaten']] : []),
            ['was' => 'Dokumente, die Patienten hochladen (nie vor der Prüfung)', 'nach' => 'mit dem Fragebogen', 'link' => $hier . '#aufbewahrung'],
            ['was' => 'Anonyme Bewertungen', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Fragebögen und Scores entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }
}
