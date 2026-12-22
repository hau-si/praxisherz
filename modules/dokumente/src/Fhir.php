<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * T2med-Zugriff des Posteingangs. Anfragen und Antwortprüfung kommen aus der Basis (\PraxisherzFhir, core_api 4); hier stehen nur die
 * Suche nach dem Patienten eines Dokuments (einzeln, mit Name und Geburtsdatum – dokumentierte Suchparameter) und der Akteneintrag
 * mit der Zusammenfassung. Nur dokumentierte Funktionen, keine Massenabfragen.
 */
class Fhir extends \PraxisherzFhir {
    protected const AGENT = 'praxisherz-dokumente';

    /** Eine klare Ablehnung (HTTP 4xx) heißt: nichts geschrieben. Alles andere (Zeit überschritten, Abbruch, 5xx) bleibt offen. */
    public static function antwortPruefen(int $status, mixed $body): void {
        try { parent::antwortPruefen($status, $body); } catch (\RuntimeException $e) {
            if ($status >= 400 && $status < 500 && $status !== 408) throw new Abgelehnt($e->getMessage());
            throw $e;
        }
    }

    /**
     * Patienten mit diesem Nachnamen, Vornamen und Geburtsdatum suchen (eine Anfrage). Liefert nur Treffer mit genau diesem Geburtsdatum.
     * @return list<array> wie patientLesen
     */
    public function patientSuchen(array $zugang, string $nachname, string $vorname, string $geburtsdatum): array {
        $token = (string)($zugang['token'] ?? '');
        if ($token === '') throw new \RuntimeException('Die Anmeldung von Praxisherz bei T2med ist abgelaufen. Ein Admin erneuert sie unter Einrichtung → T2med.');
        if (trim($nachname) === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburtsdatum)) throw new \InvalidArgumentException('Für die Suche braucht es Nachname und Geburtsdatum.');
        $a = $this->anfrage($this->basisUrl() . \PraxisherzT2med::patientSuche($nachname, $vorname, $geburtsdatum), $token);
        if ($a['status'] !== 200) throw new \RuntimeException('T2med hat die Suche abgelehnt (HTTP ' . $a['status'] . ').' . (in_array($a['status'], [401, 403], true) ? ' Ein Admin prüft bitte Anmeldung und Schlüssel unter Einrichtung → T2med.' : ''));
        $b = $a['body'];
        $roh = [];
        if (($b['resourceType'] ?? '') === 'Patient') $roh[] = $b;
        elseif (($b['resourceType'] ?? '') === 'Bundle') foreach ($b['entry'] ?? [] as $e) if (($e['resource']['resourceType'] ?? '') === 'Patient') $roh[] = $e['resource'];
        $treffer = [];
        foreach ($roh as $r) {
            $p = self::patientLesen($r);
            if ($p['geburtsdatum'] === $geburtsdatum && preg_match('/^[A-Za-z0-9._-]{1,64}$/D', (string)$p['id'])) $treffer[$p['id']] = $p;
        }
        return array_values($treffer);
    }

    /**
     * DocumentReference (Profil „Anhang“) für das Dokument. Der Titel steht in description und – lesbar, ohne Dateiendung – in
     * attachment.title (laut FAQ von T2med das Feld für den Titel). Mit einem Dateinamen dort zeigte T2med nur „Dokument <Datum>“.
     */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit): array {
        $titel = mb_substr(self::titel($titel, 'Dokument'), 0, 160);
        return self::anhangRessource($kontext, $pdf, $titel, $titel, $zeit);
    }

    /** Akteneintrag (Freitext mit Kürzel) mit der Zusammenfassung, als Transaktion wie in den anderen Modulen. */
    public static function eintragRessource(string $kontext, string $kuerzel, string $text, int $zeit): array {
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => [['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => [
            'resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]],
            'status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]]]];
    }

    public function eintragAblegen(string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {
        self::kontextPruefen($kontext);
        $this->transaktionSenden($token, self::eintragRessource($kontext, $kuerzel, $text, $zeit));
    }
}

/** T2med hat eindeutig abgelehnt (HTTP 4xx): Es steht nichts in der Akte, ein neuer Versuch ist gefahrlos. */
final class Abgelehnt extends \RuntimeException {}
