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

    /** Akteneintrag (Freitext mit Kürzel) als Transaktion – wie die Kasse ihre Zahlungen dokumentiert (nur dokumentierte Funktionen). */
    private const PROFILE = ['freitext' => 'FhirApiObservationFreitext', 'anamnese' => 'FhirApiObservationAnamnese', 'befund' => 'FhirApiObservationBefund'];

    /** Ein Akteneintrag: Freitext mit Kürzel, Anamnese oder Befund (nur diese drei Arten sind dokumentiert). */
    private static function beobachtung(string $kontext, string $art, string $kuerzel, string $text, int $zeit): array {
        $r = ['resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/' . (self::PROFILE[$art] ?? self::PROFILE['freitext']) . '|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]]];
        if (!isset(self::PROFILE[$art]) || $art === 'freitext') $r['extension'] = [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]];
        return ['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => $r + ['status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]];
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
