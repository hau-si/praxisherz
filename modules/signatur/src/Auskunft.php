<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        return ['fristen' => [
            ['was' => 'Abgeschlossene und abgebrochene Vorgänge', 'nach' => Seite::AUFBEWAHRUNG_TAGE . ' Tagen', 'link' => ''],
            ['was' => Seite::stiftImPdf() && Seite::stiftKennung() !== '' ? 'Stiftdaten der Unterschrift (verschlüsselt, auch im PDF)' : 'Stiftdaten der Unterschrift', 'nach' => 'mit dem Vorgang', 'link' => '/signatur/einstellungen#stiftdaten'],
            ['was' => 'Abgelaufene Einwilligungen', 'nach' => '1 Jahr nach dem Ablauf', 'link' => ''],
            ['was' => 'Offene Vorgänge und Vorlagen', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Vorlagen entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }
}
