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
        $hier = '/fragebogen/einstellungen';
        return ['internet' => array_filter(Postfach::rechtlichesEigen()), 'fristen' => [
            ...Aufbewahrung::auskunft(),
            ['was' => 'Ausgefüllte, noch nicht abgelegte Fragebögen', 'nach' => '', 'link' => ''],
            ...(Stiftdaten::an() ? [['was' => 'Strichverlauf der Unterschrift (nur verschlüsselt, auch im PDF)', 'nach' => 'mit dem Fragebogen', 'link' => $hier . '#stiftdaten']] : []),
            ['was' => 'Dokumente, die Patienten hochladen (nie vor der Prüfung)', 'nach' => 'mit dem Fragebogen', 'link' => ''],
            ['was' => 'Anonyme Bewertungen', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Fragebögen und Scores entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }
}
