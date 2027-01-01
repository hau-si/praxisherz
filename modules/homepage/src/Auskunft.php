<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $e = Anfragen::einstellungen();
        $f = hp_modul()->fristen();      // alle fest: die Daten liegen beim Hoster, gelöscht wird dort vom Plugin
        return ['internet' => array_filter(['homepage' => Homepage::adresse(), 'termin' => $e['eigen']]), 'fristen' => [
            $f->auskunft('anfragen'), $f->auskunft('bewerbungen'), $f->auskunft('verworfen')],
            'ki' => [['aufgabe' => 'Mitteilungen entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }
}
