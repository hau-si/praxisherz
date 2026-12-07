<?php
declare(strict_types=1);
namespace KienzleSono;

/**
 * Patient aus T2med lesen und Befund zurückschreiben (FHIR), nur nach dem Start aus T2med (praxisherz-sono://…). Verbindungsdaten liefert
 * die Basis (Einrichtung → T2med). Nur dokumentierte Funktionen (Patient zum Kontext lesen, DocumentReference „Anhang“, Freitext-Eintrag).
 * Keine Weiterleitungen, nur HTTPS; Fehlermeldungen enthalten keine Zugangsdaten.
 */
class Fhir {
    public const KONTEXT = 'https://fhir.t2med.de/identifier/kontext';
    public const NUMMER = 'https://fhir.t2med.de/identifier/patientennummer';
    /** Ohne API-Schlüssel der Praxis gibt es keinen Ersatz (der Schlüssel steht nie im Quelltext). */
    public const OHNE_SCHLUESSEL = 'Kein T2med-API-Schlüssel eingetragen. Bitte unter Einrichtung → T2med den API-Schlüssel der Praxis eintragen.';

    /** @param array<string,mixed> $v Verbindung „t2med“ der Basis */
    public function __construct(private array $v, private string $caDatei = '') {}

    /** Adresse, die T2med beim Aufruf übergibt, ist nur erlaubt, wenn sie in der Basis hinterlegt ist. */
    public function erlaubt(string $url): bool {
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        $liste = array_map(static fn($u) => rtrim((string)$u, '/'), (array)($this->v['launch_urls'] ?? []));
        if ($basis !== '') $liste[] = $basis;
        return $url !== '' && in_array(rtrim($url, '/'), $liste, true);
    }

    /** @return array{id:string,nummer:string,name:string,vorname:string,nachname:string,geschlecht:string,geburtsdatum:string,telefon:string,email:string,adresse:string} */
    public function patient(string $kontext, string $token): array {
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        if ($basis === '') throw new \RuntimeException('T2med ist in der Basis nicht eingerichtet (Einrichtung → T2med).');
        $antwort = $this->anfrage($basis . '/Patient?' . http_build_query(['identifier' => self::KONTEXT . '|' . $kontext]), $token);
        if ($antwort['status'] !== 200) throw new \RuntimeException('Patient konnte nicht aus T2med geladen werden (HTTP ' . $antwort['status'] . '). ' . match (true) {
            $antwort['status'] === 401, $antwort['status'] === 403 => 'T2med lehnt den Zugriff ab: den API-Schlüssel (Einrichtung → T2med) und den Drittanbieter-Zugriff in T2med prüfen; außerdem muss der Aufruf frisch aus der Patientenakte kommen.',
            $antwort['status'] === 404 => 'Die Adresse oder der Kontext ist T2med unbekannt. Bitte frisch aus der Patientenakte öffnen und die FHIR-Adresse prüfen.',
            default => 'Bitte frisch aus der Patientenakte öffnen.',
        });
        $body = $antwort['body']; $liste = [];
        if (($body['resourceType'] ?? '') === 'Patient') $liste[] = $body;
        elseif (($body['resourceType'] ?? '') === 'Bundle') foreach ($body['entry'] ?? [] as $e) if (($e['resource']['resourceType'] ?? '') === 'Patient') $liste[] = $e['resource'];
        if (count($liste) !== 1 || empty($liste[0]['id'])) throw new \RuntimeException('Der Patientenkontext ist nicht eindeutig.');
        $p = $liste[0]; $n = $p['name'][0] ?? [];
        $name = trim(implode(' ', array_filter((array)($n['given'] ?? []), 'is_string')) . ' ' . (is_string($n['family'] ?? null) ? $n['family'] : ''));
        $name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name) ?? '');
        $geb = is_string($p['birthDate'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $p['birthDate']) ? $p['birthDate'] : '';
        $tel = ''; $mail = '';
        $kontakte = array_filter(is_array($p['telecom'] ?? null) ? $p['telecom'] : [], static fn($c) => is_array($c) && ($c['use'] ?? '') !== 'old' && is_string($c['value'] ?? null));
        usort($kontakte, static fn($a, $b) => ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX));
        foreach ($kontakte as $c) {
            $w = trim($c['value']);
            if ($mail === '' && ($c['system'] ?? '') === 'email' && strlen($w) <= 254 && filter_var($w, FILTER_VALIDATE_EMAIL)) $mail = $w;
            if ($tel === '' && in_array($c['system'] ?? '', ['phone', 'sms'], true) && preg_match('/^[0-9 +()\/.-]{3,40}$/D', $w)) $tel = $w;
        }
        $adresse = '';
        foreach (is_array($p['address'] ?? null) ? $p['address'] : [] as $a) {
            if (!is_array($a) || ($a['use'] ?? '') === 'old') continue;
            $ende = $a['period']['end'] ?? '';
            if (is_string($ende) && $ende !== '' && substr($ende, 0, 10) < date('Y-m-d')) continue;
            $teile = array_filter(is_array($a['line'] ?? null) ? $a['line'] : [], 'is_string');
            $teile[] = trim((string)($a['postalCode'] ?? '') . ' ' . (string)($a['city'] ?? ''));
            $adresse = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', implode(', ', array_filter(array_slice($teile, 0, 5)))) ?? ''), 0, 200);
            if ($adresse !== '') break;
        }
        $vorname = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', implode(' ', array_filter((array)($n['given'] ?? []), 'is_string'))) ?? '');
        $nachname = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_string($n['family'] ?? null) ? $n['family'] : '') ?? '');
        $geschlecht = in_array($p['gender'] ?? '', ['male', 'female', 'other', 'unknown'], true) ? $p['gender'] : 'unknown';
        $nummern = [];
        foreach (is_array($p['identifier'] ?? null) ? $p['identifier'] : [] as $i) {
            if (is_array($i) && ($i['system'] ?? '') === self::NUMMER && is_string($i['value'] ?? null) && preg_match('/^[1-9][0-9]{0,11}$/D', $i['value'])) $nummern[$i['value']] = true;
        }
        return ['id' => (string)$p['id'], 'nummer' => count($nummern) === 1 ? (string)array_key_first($nummern) : '', 'name' => mb_substr($name !== '' ? $name : 'Patient ' . $p['id'], 0, 80), 'vorname' => mb_substr($vorname, 0, 80), 'nachname' => mb_substr($nachname, 0, 80), 'geschlecht' => $geschlecht,
            'geburtsdatum' => $geb, 'telefon' => $tel, 'email' => $mail, 'adresse' => $adresse];
    }

    public const ANHANG = 'https://fhir.t2med.de/StructureDefinition/FhirApiDocumentReferenceAnhang|1.0.0';

    /**
     * DocumentReference (Profil „Anhang“) für ein PDF in der Akte des Kontexts, wie im T2med-Integrationsleitfaden (1.10).
     */
    public static function dokumentRessource(string $kontext, string $pdf, string $titel, int $zeit, string $typ = 'application/pdf'): array {
        $iso = date('c', $zeit);
        $titel = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $titel) ?? '') ?: 'Sonographie';
        $datei = trim(preg_replace('/[^A-Za-z0-9ÄÖÜäöüß _.-]+/u', '', $titel) ?? '') ?: 'dokument';
        return ['resourceType' => 'DocumentReference', 'meta' => ['profile' => [self::ANHANG]],
            'identifier' => [['system' => self::KONTEXT, 'value' => $kontext]], 'status' => 'current', 'date' => $iso,
            'description' => mb_substr($titel, 0, 200),
            'content' => [['attachment' => ['contentType' => $typ, 'title' => mb_substr($datei, 0, 80) . ($typ === 'image/tiff' ? '.tif' : '.pdf'), 'creation' => $iso, 'data' => base64_encode($pdf)]]]];
    }

    /** Legt das PDF des Befunds in der T2med-Akte ab (POST DocumentReference). Wirft mit verständlicher Meldung. */
    public function dokumentAblegen(string $kontext, string $token, string $pdf, string $titel, int $zeit): void {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if (!str_starts_with($pdf, '%PDF-') || strlen($pdf) > 10 * 1024 * 1024) throw new \InvalidArgumentException('Das PDF ist ungültig oder zu groß.');
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        if ($basis === '') throw new \RuntimeException('T2med ist in der Basis nicht eingerichtet (Einrichtung → T2med).');
        $a = $this->anfrage($basis . '/DocumentReference', $token, 'POST', self::dokumentRessource($kontext, $pdf, $titel, $zeit), ['Content-Type: application/fhir+json'], '');
        self::antwortPruefen($a['status'], $a['body']);
    }

    /** Legt die Bilder als mehrseitige TIFF-Datei in der T2med-Akte ab (gleicher Weg wie das PDF; ob T2med TIFF anzeigt, ist nicht dokumentiert). */
    public function bilderAblegen(string $kontext, string $token, string $tiff, string $titel, int $zeit): void {
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if (!str_starts_with($tiff, "II*\0") || strlen($tiff) > 10 * 1024 * 1024) throw new \InvalidArgumentException('Die Bilddatei ist ungültig oder zu groß.');
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        if ($basis === '') throw new \RuntimeException('T2med ist in der Basis nicht eingerichtet (Einrichtung → T2med).');
        $a = $this->anfrage($basis . '/DocumentReference', $token, 'POST', self::dokumentRessource($kontext, $tiff, $titel, $zeit, 'image/tiff'), ['Content-Type: application/fhir+json'], '');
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
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        $basis = rtrim((string)($this->v['base_url'] ?? ''), '/');
        if ($basis === '') throw new \RuntimeException('T2med ist in der Basis nicht eingerichtet (Einrichtung → T2med).');
        $a = $this->anfrage($basis, $token, 'POST', self::eintragRessource($kontext, $kuerzel, $text, $zeit, $diagnosen, $procedere, $weitere), ['Content-Type: application/fhir+json'], '');
        $body = $a['body'];
        $teile = is_array($body) && ($body['resourceType'] ?? '') === 'Bundle' && is_array($body['entry'] ?? null) && $body['entry'] ? $body['entry'] : null;
        if ($a['status'] >= 200 && $a['status'] < 300 && $teile !== null) {
            foreach ($teile as $teil) {   // jeder Teil der Transaktion muss angenommen sein
                $antwort = is_array($teil['response'] ?? null) ? $teil['response'] : [];
                self::antwortPruefen((int)($antwort['status'] ?? 0) ?: 500, $antwort['outcome'] ?? null);
            }
            return;
        }
        self::antwortPruefen($a['status'] >= 200 && $a['status'] < 300 ? 502 : $a['status'], $body);
    }

    /** 2xx ohne Fehler im OperationOutcome = abgelegt; sonst Ausnahme mit Grund (ohne Patientendaten, höchstens 160 Zeichen von T2med). */
    public static function antwortPruefen(int $status, mixed $body): void {
        $detail = '';
        $fehler = false;
        if (is_array($body) && ($body['resourceType'] ?? '') === 'OperationOutcome') {
            foreach ((array)($body['issue'] ?? []) as $i) {
                if (!is_array($i) || !in_array($i['severity'] ?? '', ['fatal', 'error'], true)) continue;
                $fehler = true;
                $t = (string)($i['details']['text'] ?? $i['diagnostics'] ?? '');
                $detail = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t) ?? ''), 0, 160);
                break;
            }
        }
        if ($status >= 200 && $status < 300 && !$fehler) return;
        $grund = match (true) {
            $status === 401, $status === 403 => 'T2med lehnt den Zugriff ab (Aufruf älter als 4 Stunden oder API-Schlüssel falsch). Bitte frisch aus der Patientenakte öffnen und erneut ablegen.',
            $status === 413 => 'Das PDF ist für T2med zu groß.',
            default => 'T2med hat den Eintrag nicht angenommen (HTTP ' . $status . ').',
        };
        throw new \RuntimeException($grund . ($detail !== '' ? ' Auskunft von T2med: ' . $detail : ''));
    }

    /** @return array{status:int,body:mixed} */
    protected function anfrage(string $url, string $token, string $methode = 'GET', ?array $body = null, array $mehr = [], string $profil = 'https://fhir.t2med.de/StructureDefinition/FhirApiPatient|1.0.0'): array {
        $key = (string)($this->v['api_key'] ?? '');
        if ($key === '') throw new \RuntimeException(self::OHNE_SCHLUESSEL);
        $kopf = array_merge(['Accept: application/fhir+json', 'Authorization: Bearer ' . $token, 'X-API-Key: ' . $key],
            $profil !== '' ? ['X-FHIR-Profile: ' . $profil] : [], ['X-TreatWarningAsError: true', 'Prefer: return=OperationOutcome', 'User-Agent: praxisherz-sono'], $mehr);
        $roh = ''; $zuGross = false;
        $curl = curl_init($url);
        $opt = [CURLOPT_HTTPHEADER => $kopf, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $methode === 'GET' ? 20 : 60, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $c) use (&$roh, &$zuGross): int {
                if (strlen($roh) + strlen($c) > 1024 * 1024) { $zuGross = true; return 0; }
                $roh .= $c; return strlen($c);
            }];
        if ($methode !== 'GET') {
            $opt[CURLOPT_CUSTOMREQUEST] = $methode;
            $opt[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($this->caDatei !== '') $opt[CURLOPT_CAINFO] = $this->caDatei;
        if (!empty($this->v['pin']) && $this->caDatei !== '') {
            $opt[CURLOPT_PINNEDPUBLICKEY] = self::pin($this->caDatei);
            $opt[CURLOPT_SSL_VERIFYHOST] = 0;
        }
        curl_setopt_array($curl, $opt);
        curl_exec($curl);
        $fehler = curl_errno($curl); $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curl = null;
        if ($fehler || $zuGross) throw new \RuntimeException('T2med ist nicht erreichbar oder das Zertifikat passt nicht (cURL ' . $fehler . '). Verbindung unter Einrichtung → T2med prüfen.');
        $json = json_decode($roh, true);
        return ['status' => $status, 'body' => is_array($json) ? $json : null];
    }

    private static function pin(string $datei): string {
        $pem = (string)@file_get_contents($datei, false, null, 0, 65537);
        $cert = @openssl_x509_read($pem);
        $key = $cert === false ? false : @openssl_pkey_get_public($cert);
        $d = $key === false ? false : openssl_pkey_get_details($key);
        $der = is_array($d) ? base64_decode(str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\r", "\n"], '', (string)($d['key'] ?? '')), true) : false;
        if (!$der) throw new \RuntimeException('Zertifikatsbindung benötigt genau ein lesbares T2med-Serverzertifikat.');
        return 'sha256//' . base64_encode(hash('sha256', $der, true));
    }
}
