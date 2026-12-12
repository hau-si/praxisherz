<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * T2med lesen (FHIR) für das Telefonverzeichnis, wie kienzlefon-t2med (fhir-importer) und das Modul Signatur: GET {basis}/Patient,
 * Weiterblättern nur über Bundle.link „next“ auf demselben Server. Verbindungsdaten (Adresse, API-Schlüssel, Zertifikat) liefert die
 * Basis (Einrichtung → T2med), der Zugriff selbst aus der Basis (\PraxisherzFhir, core_api 4); das Zugriffstoken kommt beim Aufruf aus T2med und wird nie gespeichert außer verschlüsselt
 * für die Dauer des Ladens.
 */
class T2med extends \PraxisherzFhir {
    public const PATIENTENNUMMER = self::NUMMER;
    protected const AGENT = 'praxisherz-telefon';
    /** Seiten der Patientenliste können groß sein. */
    protected const GRENZE = 16 * 1024 * 1024;
    protected const ZEIT_LESEN = 30;
    protected const ZEIT_SCHREIBEN = 30;
    protected const PREFER_LESEN = false;

    /** Nächste Seite nur auf demselben Server und unter derselben Basis, https, ohne Zugangsdaten in der Adresse. */
    public static function naechste(array $bundle, string $basis): ?string {
        foreach ((array)($bundle['link'] ?? []) as $l) {
            if (!is_array($l) || ($l['relation'] ?? '') !== 'next' || !is_string($l['url'] ?? null)) continue;
            $u = parse_url($l['url']);
            $b = parse_url($basis);
            if (!is_array($u) || !is_array($b) || ($u['scheme'] ?? '') !== 'https' || isset($u['user']) || isset($u['pass'])) return null;
            if (strtolower((string)($u['host'] ?? '')) !== strtolower((string)($b['host'] ?? '')) || (int)($u['port'] ?? 443) !== (int)($b['port'] ?? 443)) return null;
            if (!str_starts_with((string)($u['path'] ?? ''), rtrim((string)($b['path'] ?? ''), '/') . '/')) return null;
            return $l['url'];
        }
        return null;
    }

    /**
     * Patienten aus einem Bundle: id, Patientennummer (genau eine, sonst ''), Vor- und Nachname (offizieller Name zuerst, alte und
     * Geburtsnamen übersprungen), Geburtsdatum (JJJJ-MM-TT) und Telefonnummern.
     * @return list<array{id:string,nummer:string,vorname:string,nachname:string,geburt:string,telefone:list<string>}>
     */
    public static function patienten(array $bundle): array {
        $out = [];
        foreach ((array)($bundle['entry'] ?? []) as $e) {
            $p = is_array($e) ? ($e['resource'] ?? null) : null;
            if (!is_array($p) || ($p['resourceType'] ?? '') !== 'Patient' || !is_string($p['id'] ?? null) || !preg_match('/^[A-Za-z0-9.-]{1,64}$/D', $p['id'])) continue;
            $nummern = [];
            foreach ((array)($p['identifier'] ?? []) as $i) {
                if (is_array($i) && ($i['system'] ?? '') === self::PATIENTENNUMMER && is_string($i['value'] ?? null) && preg_match('/^[1-9][0-9]{0,11}$/D', $i['value'])) $nummern[] = $i['value'];
            }
            $namen = array_values(array_filter((array)($p['name'] ?? []), fn($n) => is_array($n) && !in_array($n['use'] ?? '', ['old', 'maiden'], true)));
            usort($namen, fn($a, $b) => (['official' => 0, 'usual' => 1][$a['use'] ?? ''] ?? 2) <=> (['official' => 0, 'usual' => 1][$b['use'] ?? ''] ?? 2));
            $n = $namen[0] ?? [];
            $sauber = static fn(string $s): string => mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $s)), 0, 80);
            $vorname = $sauber(implode(' ', array_filter((array)($n['given'] ?? []), 'is_string')));
            $nachname = $sauber(is_string($n['family'] ?? null) ? $n['family'] : '');
            if ($vorname === '' && $nachname === '' && is_string($n['text'] ?? null)) $nachname = $sauber($n['text']);
            $tel = [];
            foreach ((array)($p['telecom'] ?? []) as $c) {
                if (is_array($c) && in_array($c['system'] ?? '', ['phone', 'sms'], true) && ($c['use'] ?? '') !== 'old' && is_string($c['value'] ?? null) && preg_match('/^[0-9 +()\/.-]{3,40}$/D', trim($c['value']))) $tel[] = trim($c['value']);
            }
            $geb = is_string($p['birthDate'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $p['birthDate']) ? $p['birthDate'] : '';
            $out[] = ['id' => $p['id'], 'nummer' => count(array_unique($nummern)) === 1 ? $nummern[0] : '', 'vorname' => $vorname, 'nachname' => $nachname, 'geburt' => $geb, 'telefone' => array_values(array_unique($tel))];
        }
        return $out;
    }

    /** Eine Seite der Patientenliste (erste: {basis}/Patient). */
    public function seite(string $url, string $token): array {
        $a = $this->anfrage($url, $token);
        if ($a['status'] === 401 || $a['status'] === 403) throw new \RuntimeException('T2med lehnt den Zugriff ab (HTTP ' . $a['status'] . '). Den API-Schlüssel (Einrichtung → T2med) und den Drittanbieter-Zugriff in T2med prüfen; das Telefonverzeichnis frisch aus T2med aktualisieren.');
        if ($a['status'] !== 200 || !is_array($a['body']) || ($a['body']['resourceType'] ?? '') !== 'Bundle') throw new \RuntimeException('T2med hat keine Patientenliste geliefert (HTTP ' . $a['status'] . ').');
        return $a['body'];
    }

    /**
     * Patient zum Kontext eines Aufrufs aus T2med (Akte, aus der die Mitarbeiterin „Akteneintrag aus Telefon“ geklickt hat).
     * @return array{id:string,nummer:string,vorname:string,nachname:string,geburt:string,telefone:list<string>}
     */
    public function patientZumKontext(string $basis, string $kontext, string $token): array {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        $a = $this->senden(rtrim($basis, '/') . '/Patient?' . http_build_query(['identifier' => self::KONTEXT . '|' . $kontext]), $token);
        if ($a['status'] === 401 || $a['status'] === 403) throw new \RuntimeException('T2med lehnt den Zugriff ab (HTTP ' . $a['status'] . '). Bitte frisch aus der Patientenakte aufrufen; den API-Schlüssel unter Einrichtung → T2med prüfen.');
        if ($a['status'] !== 200 || !is_array($a['body'])) throw new \RuntimeException('Der Patient ließ sich nicht aus T2med lesen (HTTP ' . $a['status'] . ').');
        $b = $a['body'];
        $liste = self::patienten(($b['resourceType'] ?? '') === 'Patient' ? ['entry' => [['resource' => $b]]] : $b);
        if (count($liste) !== 1) throw new \RuntimeException('Der Patient in T2med ist nicht eindeutig. Bitte die Akte neu öffnen und erneut aufrufen.');
        return $liste[0];
    }

    /** Akteneintrag als Freitext mit Kürzel (Transaktion mit Observation, wie Kasse und Signatur; nur dokumentierte Funktionen). */
    public static function eintragRessource(string $kontext, string $kuerzel, string $text, int $zeit): array {
        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => [['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => [
            'resourceType' => 'Observation', 'meta' => ['profile' => ['https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0']],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]],
            'extension' => [['url' => 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel', 'valueString' => $kuerzel]],
            'status' => 'final', 'effectiveDateTime' => date(DATE_ATOM, $zeit), 'valueString' => mb_substr($text, 0, 4000)]]]];
    }

    public function eintragSchreiben(string $basis, string $kontext, string $token, string $kuerzel, string $text, int $zeit): void {
        $a = $this->senden(rtrim($basis, '/'), $token, 'POST', self::eintragRessource($kontext, $kuerzel, $text, $zeit), '');
        $b = $a['body'];
        $antwort = is_array($b) && ($b['resourceType'] ?? '') === 'Bundle' ? ($b['entry'][0]['response'] ?? null) : null;
        $status = $a['status'] >= 200 && $a['status'] < 300 && is_array($antwort) ? (int)($antwort['status'] ?? 0) : $a['status'];
        $outcome = is_array($antwort) ? ($antwort['outcome'] ?? null) : $b;
        $f = self::fehlerText($outcome);
        $fehler = $f === null ? '' : ($f !== '' ? $f : 'Fehler');
        if ($status >= 200 && $status < 300 && $fehler === '') return;
        throw new \RuntimeException(match (true) {
            $status === 401, $status === 403 => 'T2med lehnt den Akteneintrag ab (Aufruf älter als 4 Stunden oder API-Schlüssel falsch). Bitte die Akte frisch öffnen und erneut aufrufen.',
            default => 'T2med hat den Akteneintrag nicht angenommen (HTTP ' . $status . ($fehler !== '' ? ': ' . $fehler : '') . ').',
        });
    }

    /**
     * Anfrage über den gemeinsamen Zugriff der Basis (\PraxisherzFhir::anfrage); Tests ersetzen diese Methode.
     * @return array{status:int,body:mixed}
     */
    protected function senden(string $url, string $token, string $methode = 'GET', ?array $koerper = null, string $profil = self::PATIENT): array {
        return $this->anfrage($url, $token, $methode, $koerper, [], $profil);
    }
}
