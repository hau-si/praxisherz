<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * T2med über FHIR R4: Patient zum Aufrufkontext lesen, Zahlungen und Signatur-Einträge
 * als Freitext (Observation) schreiben, unterschriebene PDFs als DocumentReference ablegen.
 * Nur Funktionen aus dem Integrationsleitfaden von T2med (kein /metadata, keine Suche
 * nach Observation, kein bedingtes Anlegen).
 */
final class FhirClient {
    public const CONTEXT = 'https://fhir.t2med.de/identifier/kontext';
    /** Kennung der Zahlung am Akteneintrag; bleibt wegen bestehender Einträge unverändert. */
    public const NUMMER = 'https://fhir.t2med.de/identifier/patientennummer';
    public const ANHANG = 'https://fhir.t2med.de/StructureDefinition/FhirApiDocumentReferenceAnhang|1.0.0';

    private const PROFIL_PATIENT = 'https://fhir.t2med.de/StructureDefinition/FhirApiPatient|1.0.0';
    private const PROFIL_FREITEXT = 'https://fhir.t2med.de/StructureDefinition/FhirApiObservationFreitext|1.0.0';
    private const KUERZEL = 'https://fhir.t2med.de/StructureDefinition/FhirApiFreitextKuerzel';
    private const KONTEXT_MUSTER = '/^[A-Za-z0-9._-]{1,128}$/D';

    public function __construct(private Config $config, private HttpClient $http) {}

    /** Zeiten der letzten Anfrage (HttpClient::zeitenVon), null ohne Anfrage oder bei nachgestellter Verbindung in Tests. */
    public function zeiten(): ?array { return $this->http->zeiten; }

    // ---- Verbindung -----------------------------------------------------

    private function senden(string $methode, string $pfad, string $token, ?array $inhalt = null, bool $alsPatient = false): array {
        $schluessel = (string)$this->config->get('fhir', 'api_key', '');
        if ($schluessel === '') throw new TransportError(Settings::T2MED_OHNE_SCHLUESSEL, false);
        $version = trim((string)file_get_contents(dirname(__DIR__) . '/VERSION'));
        $kopf = [
            'Accept: application/fhir+json',
            'Content-Type: application/fhir+json',
            'Authorization: Bearer ' . $token,
            'X-API-Key: ' . $schluessel,
            'X-TreatWarningAsError: true',
            'Prefer: return=OperationOutcome',
            'User-Agent: praxisherz-kasse/' . $version,
        ];
        if ($alsPatient) $kopf[] = 'X-FHIR-Profile: ' . self::PROFIL_PATIENT;
        $basis = rtrim((string)$this->config->get('fhir', 'base_url'), '/');
        $ca = $this->config->get('fhir', 'ca_file', '');
        $binden = $this->config->get('fhir', 'pin_certificate', false);
        return $this->http->request($methode, $basis . $pfad, $kopf, $inhalt, $ca, $binden);
    }

    private static function einzeilig(string $text): string {
        return trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $text) ?? '');
    }

    private static function hatFehler(array $meldungen): bool {
        foreach ($meldungen as $meldung) {
            $stufe = is_array($meldung) ? ($meldung['severity'] ?? '') : '';
            if ($stufe === 'fatal' || $stufe === 'error') return true;
        }
        return false;
    }

    private static function kuerzelEintrag(string $kontext, string $kuerzel, string $zeitpunkt, string $text): array {
        return [
            'resourceType' => 'Observation',
            'meta' => ['profile' => [self::PROFIL_FREITEXT]],
            'identifier' => [['system' => self::CONTEXT, 'value' => $kontext]],
            'extension' => [['url' => self::KUERZEL, 'valueString' => $kuerzel]],
            'status' => 'final',
            'effectiveDateTime' => $zeitpunkt,
            'valueString' => $text,
        ];
    }

    private static function alsTransaktion(array $ressource): array {
        return [
            'resourceType' => 'Bundle',
            'type' => 'transaction',
            'entry' => [['request' => ['method' => 'POST', 'url' => 'Observation'], 'resource' => $ressource]],
        ];
    }

    // ---- Patient --------------------------------------------------------

    /** Text für einen gescheiterten Patientenabruf: Status, vermutliche Ursache, Auskunft von T2med (ohne Patientendaten). */
    private static function kontextFehler(int $status, mixed $antwort): string {
        if ($status === 401 || $status === 403) {
            $ursache = 'T2med verweigert den Zugriff. Bitte das Client Secret prüfen (Einrichtung → T2med → API-Schlüssel) und ob der Drittanbieter-Zugriff in T2med noch dazu passt. Außerdem muss der Aufruf frisch sein: bitte erneut aus der Patientenakte öffnen.';
        } elseif ($status === 404) {
            $ursache = 'T2med kennt Adresse oder Kontext nicht. Bitte erneut aus der Patientenakte öffnen und die FHIR-Adresse prüfen.';
        } elseif ($status === 0) {
            $ursache = 'T2med hat nicht geantwortet.';
        } else {
            $ursache = 'Bitte erneut aus T2med öffnen.';
        }
        $auskunft = '';
        if (is_array($antwort) && ($antwort['resourceType'] ?? '') === 'OperationOutcome') {
            $erste = $antwort['issue'][0] ?? [];
            $text = self::einzeilig((string)($erste['details']['text'] ?? $erste['diagnostics'] ?? ''));
            if ($text !== '') $auskunft = ' Auskunft von T2med: ' . mb_substr($text, 0, 160);
        }
        return "Der Patient zum Aufruf ließ sich nicht aus T2med laden (HTTP $status). " . $ursache . $auskunft;
    }

    public function patient(string $context, string $token): array {
        if ($this->config->get('fhir', 'mode') === 'mock') {
            return [
                'id' => 'demo-' . $context, 'nummer' => '1001', 'name' => 'Erika Musterfrau', 'birthdate' => '1980-04-12',
                'email' => 'erika@example.invalid', 'address' => ['Musterstraße 1', '12345 Musterstadt'],
            ];
        }
        $suche = '/Patient?' . http_build_query(['identifier' => self::CONTEXT . '|' . $context]);
        try {
            $antwort = $this->senden('GET', $suche, $token, null, true);
        } catch (TransportError $e) {
            throw new Problem('T2med lieferte den Patienten nicht: ' . $e->getMessage(), 502);
        }
        if ($antwort['status'] !== 200) throw new Problem(self::kontextFehler((int)$antwort['status'], $antwort['body']), 502);

        $treffer = self::patientenAus($antwort['body']);
        if (count($treffer) !== 1 || empty($treffer[0]['id'])) throw new Problem('Zum Aufruf gehört nicht genau ein Patient.', 502);
        return self::patientDaten($treffer[0]);
    }

    /** Patient direkt oder alle Patienten aus einem Bundle. */
    private static function patientenAus(mixed $inhalt): array {
        $art = $inhalt['resourceType'] ?? '';
        if ($art === 'Patient') return [$inhalt];
        if ($art !== 'Bundle') return [];
        $liste = [];
        foreach ($inhalt['entry'] ?? [] as $eintrag) {
            if (($eintrag['resource']['resourceType'] ?? '') === 'Patient') $liste[] = $eintrag['resource'];
        }
        return $liste;
    }

    private static function patientDaten(array $p): array {
        $name = $p['name'][0] ?? [];
        $anzeige = trim(implode(' ', $name['given'] ?? []) . ' ' . ($name['family'] ?? ''));
        $kontakte = is_array($p['telecom'] ?? null) ? $p['telecom'] : [];
        $mail = self::besterKontakt($kontakte, ['email'], static fn(string $wert): bool =>
            strlen($wert) <= 254 && filter_var($wert, FILTER_VALIDATE_EMAIL) !== false);
        $telefon = self::besterKontakt($kontakte, ['phone', 'sms'], static fn(string $wert): bool =>
            preg_match('/^[0-9 +()\/.-]{3,40}$/D', trim($wert)) === 1);
        $vornamen = array_filter((array)($name['given'] ?? []), 'is_string');
        $familie = $name['family'] ?? null;
        $geschlecht = $p['gender'] ?? '';
        return [
            'id' => (string)$p['id'],
            'nummer' => self::patientennummer($p['identifier'] ?? null),
            'name' => $anzeige ?: 'Patient ' . $p['id'],
            'birthdate' => $p['birthDate'] ?? '',
            'email' => $mail ?? '',
            'given' => mb_substr(trim(implode(' ', $vornamen)), 0, 80),
            'family' => mb_substr(is_string($familie) ? trim($familie) : '', 0, 80),
            'gender' => in_array($geschlecht, ['male', 'female', 'other', 'unknown'], true) ? $geschlecht : 'unknown',
            'phone' => $telefon !== null ? trim($telefon) : '',
            'address' => self::anschrift($p['address'] ?? null),
        ] + \array_intersect_key(\PraxisherzFhir::patientLesen($p), ['telefone' => 1, 'emails' => 1]);      // alle, für den Abgleich mit dem Verzeichnis
    }

    /** Wert des aktuellen Kontakts mit kleinstem Rang (ohne Rang zuletzt, sonst in Reihenfolge). */
    private static function besterKontakt(array $kontakte, array $arten, callable $gueltig): ?string {
        $beste = null;
        $besterRang = null;
        foreach ($kontakte as $k) {
            if (!is_array($k) || !in_array($k['system'] ?? '', $arten, true) || ($k['use'] ?? '') === 'old') continue;
            $wert = $k['value'] ?? null;
            if (!is_string($wert) || !$gueltig($wert)) continue;
            $rang = $k['rank'] ?? PHP_INT_MAX;
            if ($beste === null || ($rang <=> $besterRang) < 0) {
                $beste = $wert;
                $besterRang = $rang;
            }
        }
        return $beste;
    }

    /** Erste noch gültige Anschrift: bis zu vier Straßenzeilen plus „PLZ Ort“, höchstens fünf Zeilen. */
    private static function anschrift(mixed $liste): array {
        $heute = date('Y-m-d');
        foreach (is_array($liste) ? $liste : [] as $a) {
            if (!is_array($a) || ($a['use'] ?? '') === 'old') continue;
            $ende = $a['period']['end'] ?? '';
            if (is_string($ende) && $ende !== '' && substr($ende, 0, 10) < $heute) continue;
            $zeilen = array_values(array_filter(is_array($a['line'] ?? null) ? $a['line'] : [], 'is_string'));
            $zeilen[] = trim((string)($a['postalCode'] ?? '') . ' ' . (string)($a['city'] ?? ''));
            $ergebnis = [];
            foreach (array_slice($zeilen, 0, 5) as $zeile) {
                $sauber = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $zeile), 0, 200);
                if ($sauber !== '' && $sauber !== '0') $ergebnis[] = $sauber;
            }
            if ($ergebnis !== []) return $ergebnis;
        }
        return [];
    }

    /** Patientennummer für „Akte öffnen“ (GDT) – nur wenn genau eine gültige vorkommt. */
    private static function patientennummer(mixed $kennungen): string {
        $gefunden = [];
        foreach (is_array($kennungen) ? $kennungen : [] as $k) {
            if (!is_array($k) || ($k['system'] ?? '') !== self::NUMMER) continue;
            $wert = $k['value'] ?? null;
            if (is_string($wert) && preg_match('/^[1-9][0-9]{0,11}$/D', $wert)) $gefunden[$wert] = true;
        }
        return count($gefunden) === 1 ? (string)array_key_first($gefunden) : '';
    }

    // ---- Zahlung in die Akte --------------------------------------------

    public function resource(array $visit, array $payment): array {
        $zone = new \DateTimeZone($this->config->get('app', 'timezone'));
        $bezahlt = (new \DateTimeImmutable('@' . $payment['paid_at']))->setTimezone($zone);
        $posten = json_decode($payment['services_json'], true, 32, JSON_THROW_ON_ERROR);
        $art = $payment['payment_method'] ?? 'card';
        [$titel, $abschluss] = match ($art) {
            'transfer' => ['Überweisung', 'per Überweisung eingegangen.'],
            'cash' => ['Barzahlung', 'bar erhalten.'],
            default => ['Kartenzahlung', 'über SumUp erfolgreich.'],
        };
        $zeilen = [
            $titel . ' – ' . Money::format($payment['amount_cents']),
            implode('; ', array_map([self::class, 'postenText'], $posten)),
            'Zahlung am ' . $bezahlt->format(App::nurTag($payment, $zone) ? 'd.m.Y' : 'd.m.Y \u\m H:i \U\h\r') . ' ' . $abschluss,
            'Transaktionsreferenz: ' . $payment['reference'],
        ];
        if (!empty($payment['invoice_json'])) {
            $rechnung = json_decode($payment['invoice_json'], true, 32, JSON_THROW_ON_ERROR);
            $karte = $art !== 'cash' && $art !== 'transfer';
            $transaktion = (string)($payment['transaction_id'] ?? '');
            if (($payment['doc_number'] ?? '') !== '') {
                $zeilen[] = 'Rechnungsnummer: ' . $payment['doc_number'];
                if ($karte) $zeilen[] = 'SumUp-Transaktion: ' . $transaktion;
            } else {
                // Ohne eigene Nummer gilt bei Karte die Transaktions-ID von SumUp als Rechnungsnummer.
                $zeilen[] = ($karte ? 'Rechnungsnummer (SumUp): ' : 'Rechnungsnummer: ') . $transaktion;
            }
            $zeilen[] = 'Leistungsdatum: ' . $rechnung['service_date'];
        }
        $kuerzel = $this->config->get('fhir', 'entry_code', 'ZAHLUNG');
        return self::kuerzelEintrag($visit['context_id'], $kuerzel, $bezahlt->format(DATE_ATOM), implode("\n", $zeilen));
    }

    private static function postenText(array $s): string {
        $text = '';
        if (($s['goae_code'] ?? '') !== '') $text = 'GOÄ ' . $s['goae_code'] . ', Faktor ' . str_replace('.', ',', (string)$s['factor']) . ': ';
        $text .= $s['label'] . ' ' . Money::format($s['price_cents']);
        if (!empty($s['on_request'])) $text .= ' (auf Verlangen)';
        if (($s['hoechstwert'] ?? '') !== '') $text .= ' (einzeln ' . Money::format((int)($s['einzeln_cents'] ?? 0)) . ', im Höchstwert ' . $s['hoechstwert'] . ')';
        if (!empty($s['reason'])) $text .= '; Begründung: ' . $s['reason'];
        return $text;
    }

    /** Schreibt den Zahlungseintrag als Transaktion und gibt „Observation/<id>“ zurück, sofern T2med sie nennt. */
    public function write(array $visit, array $payment, string $token): string {
        $antwort = $this->senden('POST', '', $token, self::alsTransaktion($this->resource($visit, $payment)));
        $code = $antwort['status'];
        if ($code < 200 || $code > 299) {
            $unklar = $code < 400 || $code === 408 || $code >= 500;
            throw new TransportError("T2med hat den Akteneintrag nicht bestätigt. (HTTP $code)", $unklar, $code);
        }
        $inhalt = $antwort['body'];
        $eindeutig = ($inhalt['resourceType'] ?? '') === 'Bundle' && ($inhalt['type'] ?? '') === 'transaction-response'
            && count($inhalt['entry'] ?? []) === 1;
        if (!$eindeutig) throw new TransportError('Die Bestätigung von T2med war nicht eindeutig.');
        $ergebnis = $inhalt['entry'][0]['response'] ?? [];
        $status = (int)($ergebnis['status'] ?? 0);
        if ($status < 200 || $status > 299 || self::hatFehler($ergebnis['outcome']['issue'] ?? [])) {
            // Ein klarer 4xx-Fehler (außer 408) heißt: sicher nicht geschrieben.
            $klar = $status >= 400 && $status <= 499 && $status !== 408;
            throw new TransportError('T2med hat den Akteneintrag zurückgewiesen. Bitte noch einmal versuchen.', !$klar, $status);
        }
        $ort = (string)($ergebnis['location'] ?? '');
        return preg_match('~(?:^|/)(Observation/[A-Za-z0-9.-]+)(?:/|$)~', $ort, $teil) ? $teil[1] : '';
    }

    // ---- Signatur -------------------------------------------------------

    /** Unterschriebenes PDF als DocumentReference (Profil „Anhang“) in die Akte des Kontexts. */
    public function dokument(string $context, string $token, string $pdf, string $titel, int $zeit): void {
        if (!preg_match(self::KONTEXT_MUSTER, $context)) throw new Problem('Der T2med-Kontext ist ungültig.');
        $zeitpunkt = date('c', $zeit);
        $beschreibung = self::einzeilig($titel);
        if ($beschreibung === '') $beschreibung = 'Unterschriebenes Dokument';
        $dateiname = trim(preg_replace('/[^A-Za-z0-9ÄÖÜäöüß _.-]+/u', '', $beschreibung) ?? '');
        if ($dateiname === '') $dateiname = 'dokument';
        $anhang = [
            'contentType' => 'application/pdf',
            'title' => mb_substr($dateiname, 0, 80) . '.pdf',
            'creation' => $zeitpunkt,
            'data' => base64_encode($pdf),
        ];
        $antwort = $this->senden('POST', '/DocumentReference', $token, [
            'resourceType' => 'DocumentReference',
            'meta' => ['profile' => [self::ANHANG]],
            'identifier' => [['system' => self::CONTEXT, 'value' => $context]],
            'status' => 'current',
            'date' => $zeitpunkt,
            'description' => mb_substr($beschreibung . ' (unterschrieben)', 0, 200),
            'content' => [['attachment' => $anhang]],
        ]);
        $code = $antwort['status'];
        $auskunft = null;
        $inhalt = $antwort['body'];
        if (is_array($inhalt) && ($inhalt['resourceType'] ?? '') === 'OperationOutcome') {
            foreach ($inhalt['issue'] ?? [] as $hinweis) {
                if (!self::hatFehler([$hinweis])) continue;
                $auskunft = mb_substr(self::einzeilig((string)($hinweis['details']['text'] ?? $hinweis['diagnostics'] ?? '')), 0, 160);
                break;
            }
        }
        if ($code >= 200 && $code <= 299 && $auskunft === null) return;
        if ($code === 401 || $code === 403) {
            $grund = 'T2med verweigert den Zugriff (Aufruf älter als 4 Stunden oder falscher Schlüssel).';
        } elseif ($code === 413) {
            $grund = 'Das PDF ist für T2med zu groß.';
        } else {
            $grund = "T2med hat das Dokument nicht angenommen (HTTP $code).";
        }
        if ($auskunft !== null && $auskunft !== '') $grund .= ' Auskunft von T2med: ' . $auskunft;
        throw self::nichtAngenommen($grund, $code);
    }

    /** Freitext-Eintrag mit Kürzel aus der Signatur (Text je Baustein in der Vorlage) als Transaktion. */
    public function eintrag(string $context, string $token, string $kuerzel, string $text, int $zeit): void {
        if (!preg_match(self::KONTEXT_MUSTER, $context)) throw new Problem('Der T2med-Kontext ist ungültig.');
        $eintrag = self::kuerzelEintrag($context, $kuerzel, date(DATE_ATOM, $zeit), mb_substr($text, 0, 4000));
        $antwort = $this->senden('POST', '', $token, self::alsTransaktion($eintrag));
        $code = $antwort['status'];
        $ergebnis = is_array($antwort['body']) ? ($antwort['body']['entry'][0]['response'] ?? []) : [];
        $status = (int)($ergebnis['status'] ?? 0);
        $abgelehnt = $code < 200 || $code > 299 || $status < 200 || $status > 299 || self::hatFehler($ergebnis['outcome']['issue'] ?? []);
        if ($abgelehnt) {
            $gemeldet = $status !== 0 ? $status : $code;
            throw self::nichtAngenommen("T2med hat den Akteneintrag nicht angenommen (HTTP $gemeldet).", $gemeldet);
        }
    }

    /** Nur ein klarer 4xx-Fehler (außer 408) heißt „sicher nicht geschrieben“; sonst sieht ein Mensch in der Akte nach. */
    private static function nichtAngenommen(string $grund, int $code): TransportError {
        $unklar = $code < 400 || $code === 408 || $code >= 500;
        return new TransportError($grund . ($unklar ? ' Ob er trotzdem gespeichert ist, ist unklar: bitte zuerst in der Akte nachsehen.' : ''), $unklar, $code);
    }
}
