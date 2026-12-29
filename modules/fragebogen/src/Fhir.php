<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * T2med-Zugriff des Fragebogens. Lesen des Patienten, Kontaktdaten ändern (auch zusätzlich), Anfragen und Antwortprüfung kommen
 * aus der Basis (\PraxisherzFhir, core_api 4); hier stehen nur die eigenen Ressourcen (PDF des Bogens, Akteneinträge).
 */
class Fhir extends \PraxisherzFhir {
    protected const AGENT = 'praxisherz-fragebogen';

    /** DocumentReference (Profil „Anhang“) für das PDF des ausgefüllten Bogens, wie im T2med-Integrationsleitfaden (1.10). */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit): array {
        $titel = self::titel($titel, 'Fragebogen');
        return self::anhangRessource($kontext, $pdf, $titel . ' (online ausgefüllt)', self::dateiname($titel, '.pdf'), $zeit);
    }

    /** Ein Akteneintrag: Freitext mit Kürzel oder die Art Anamnese bzw. Befund von T2med. */
    private static function beobachtung(string $kontext, string $art, string $kuerzel, string $text, int $zeit): array {
        return in_array($art, ['anamnese', 'befund'], true) ? \PraxisherzRueckweg::eintrag($kontext, $art, $text, $zeit) : \PraxisherzRueckweg::freitext($kontext, $kuerzel, $text, $zeit)['entry'][0];
    }

    /** Akteneintrag des Fragebogens und – falls vorhanden – die eigenen Einträge einzelner Fragen ($weitere: art, titel, text) als eine Transaktion. */
    public static function eintragRessource(string $kontext, string $kuerzel, string $text, int $zeit, array $weitere = []): array {
        $e = [self::beobachtung($kontext, 'freitext', $kuerzel, $text, $zeit)];
        foreach ($weitere as $w) $e[] = self::beobachtung($kontext, (string)$w['art'], (string)$w['titel'], (string)$w['text'], $zeit);
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => $e];
    }

    /** Schreibt den Akteneintrag des Vorgangs in die T2med-Akte. Wirft mit verständlicher Meldung. */
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $weitere = []): void {
        self::kontextPruefen($kontext);
        $this->transaktionSenden($token, self::eintragRessource($kontext, $kuerzel, $text, $zeit, $weitere));
    }
}
