<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * T2med-Zugriff der Sonographie, nur nach dem Start aus T2med (praxisherz://?aktion=sono…). Lesen des Patienten (mit Patientennummer),
 * Anfragen und Antwortprüfung kommen aus der Basis (\PraxisherzFhir, core_api 4); hier stehen nur die eigenen Ressourcen
 * (Befund-PDF, Bilder als TIFF, Akteneintrag mit Diagnosen und Procedere). Nur dokumentierte Funktionen.
 */
class Fhir extends \PraxisherzFhir {
    protected const AGENT = 'praxisherz-sono';

    /** DocumentReference (Profil „Anhang“) für das Befund-PDF oder die Bilder (TIFF), wie im T2med-Integrationsleitfaden (1.10). */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit, string $typ = 'application/pdf'): array {
        $titel = self::titel($titel, 'Sonographie');
        return self::anhangRessource($kontext, $pdf, $titel, self::dateiname($titel, $typ === 'image/tiff' ? '.tif' : '.pdf'), $zeit, $typ);
    }

    /** Legt die Bilder als mehrseitige TIFF-Datei in der T2med-Akte ab (gleicher Weg wie das PDF; ob T2med TIFF anzeigt, ist nicht dokumentiert). */
    public function bilderAblegen(string $kontext, string $token, string $tiff, string $titel, int $zeit): void {
        self::kontextPruefen($kontext);
        if (!str_starts_with($tiff, "II*\0") || strlen($tiff) > 10 * 1024 * 1024) throw new \InvalidArgumentException('Die Bilddatei ist ungültig oder zu groß.');
        $a = $this->anfrage($this->basisUrl() . '/DocumentReference', $token, 'POST', self::dokumentRessource($kontext, $tiff, $titel, $zeit, 'image/tiff'), [], '');
        self::antwortPruefen($a['status'], $a['body']);
    }

    /** Gesicherte Diagnose (Condition, Profil „Diagnose“ des Leitfadens): ICD-10-GM mit Sicherheit G, Relevanz akut oder dauerhaft. $d: icd, text, rel, seite (R|L|B, freiwillig). */
    public static function diagnoseRessource(string $kontext, array $d, int $zeit): array {
        $zusatz = [['url' => 'http://fhir.de/StructureDefinition/icd-10-gm-diagnosesicherheit', 'valueCoding' => ['system' => 'https://fhir.kbv.de/CodeSystem/KBV_CS_SFHIR_ICD_DIAGNOSESICHERHEIT', 'code' => 'G']]];
        // Seitenangabe R/L/B: Der Leitfaden nennt nur das Code-System; die Stelle (Erweiterung der deutschen Basisprofile am ICD-Code) ist dort nicht beschrieben.
        if (isset(Bausteine::DX_SEITEN[(string)($d['seite'] ?? '')])) $zusatz[] = ['url' => 'http://fhir.de/StructureDefinition/seitenlokalisation', 'valueCoding' => ['system' => 'https://fhir.kbv.de/CodeSystem/KBV_CS_SFHIR_ICD_SEITENLOKALISATION', 'code' => (string)$d['seite']]];
        return ['resourceType' => 'Condition', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiConditionDiagnose|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiDiagnoseRelevanz', 'valueCode' => $d['rel'] === 'dauerhaft' ? 'dauerhaft' : 'akut']],
            'code' => ['coding' => [['system' => 'http://fhir.de/CodeSystem/bfarm/icd-10-gm', 'code' => (string)$d['icd'],
                'extension' => $zusatz]],
                'text' => mb_substr((string)$d['text'], 0, 200)],
            'onsetDateTime' => date(DATE_ATOM, $zeit)];
    }

    /** Procedere (Procedure, Profil „Procedere“ des Leitfadens): freier Text. */
    public static function procedereRessource(string $kontext, string $text, int $zeit): array {
        return ['resourceType' => 'Procedure', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiProcedureProcedere|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]], 'code' => ['text' => mb_substr($text, 0, 300)],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFeststellungszeitpunkt', 'valueDateTime' => date(DATE_ATOM, $zeit)]]];
    }

    /** Akteneintrag (Freitext mit Kürzel), dazu Diagnosen und Procedere, als eine Transaktion: alles oder nichts (nur dokumentierte Funktionen). */
    public static function eintragRessource(string $kontext, string $kuerzel, string $text, int $zeit, array $diagnosen = [], string $procedere = '', array $weitere = []): array {
        $e = [['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => [
            'resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]],
            'status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]]];
        foreach ($weitere as $w) {   // weitere Zeilen: Freitext mit eigenem Kürzel (z. B. Leistung) oder Anamnese ('art' => 'anamnese', ohne Kürzel)
            $z = $e[0];
            if (($w['art'] ?? '') === 'anamnese') {
                $z['resource']['meta']['profile'] = ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationAnamnese|1.0.0'];
                unset($z['resource']['extension']);
            } else $z['resource']['extension'][0]['valueString'] = (string)$w['kuerzel'];
            $z['resource']['valueString'] = mb_substr((string)$w['text'], 0, 4000);
            $e[] = $z;
        }
        foreach ($diagnosen as $d) $e[] = ['request' => ['method' => 'POST', 'url' => 'Condition'], 'resource' => self::diagnoseRessource($kontext, $d, $zeit)];
        if (trim($procedere) !== '') $e[] = ['request' => ['method' => 'POST', 'url' => 'Procedure'], 'resource' => self::procedereRessource($kontext, trim($procedere), $zeit)];
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => $e];
    }

    /** Schreibt den Akteneintrag der Untersuchung – mit Diagnosen und Procedere – in die T2med-Akte. Wirft mit verständlicher Meldung. */
    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit, array $diagnosen = [], string $procedere = '', array $weitere = []): void {
        self::kontextPruefen($kontext);
        $this->transaktionSenden($token, self::eintragRessource($kontext, $kuerzel, $text, $zeit, $diagnosen, $procedere, $weitere));
    }
}
