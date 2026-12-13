<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * T2med-Zugriff der Signatur. Lesen des Patienten, Kontaktdaten ändern, Anfragen und Antwortprüfung kommen aus der Basis
 * (\PraxisherzFhir, core_api 4); hier stehen nur die eigenen Ressourcen (unterschriebenes PDF, Akteneintrag).
 */
class Fhir extends \PraxisherzFhir {
    protected const AGENT = 'praxisherz-signatur';

    /** DocumentReference (Profil „Anhang“) für das unterschriebene PDF, wie im T2med-Integrationsleitfaden (1.10). */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit): array {
        $titel = self::titel($titel, 'Unterschriebenes Dokument');
        return self::anhangRessource($kontext, $pdf, $titel . ' (unterschrieben)', self::dateiname($titel, '.pdf'), $zeit);
    }

    /** Akteneintrag (Freitext mit Kürzel) als Transaktion – wie die Kasse ihre Zahlungen dokumentiert (nur dokumentierte Funktionen). */
    public static function eintragRessource(string $kontext, string $kuerzel, string $text, int $zeit): array {
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => [['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => [
            'resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]],
            'status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]]]];
    }

    /** Schreibt den Akteneintrag des Vorgangs in die T2med-Akte. Wirft mit verständlicher Meldung. */
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {
        self::kontextPruefen($kontext);
        $this->transaktionSenden($token, self::eintragRessource($kontext, $kuerzel, $text, $zeit));
    }
}
