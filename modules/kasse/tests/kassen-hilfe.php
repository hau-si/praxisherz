<?php
declare(strict_types=1);
// Kleine Hilfen für die Ablauftests der Kasse (kritisch, rechnung, terminal-abbruch, druckformat, mail-mime):
// Prüfen, erwartete Ablehnung, Testeinstellungen in einem eigenen Temp-Ordner, Besuch über Startcode öffnen, Aufräumen.
// Nur erfundene Daten; es gibt keine Netzwerkaufrufe (die Tests ersetzen HttpClient, Mailer und Drucker).
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__, 3) . '/tests/fristen_attrappe.php';
fristen_attrappe();   // Löschfristen der Basis: nichts eingestellt
PraxisherzKasse\Suite::$helper = dirname(__DIR__, 3) . '/core/php/modul/Praxisherz.php';
use PraxisherzKasse\{App, Config, HttpClient, Problem, ReceiptPrinter, TransportError};

/** Bricht den Test mit $fehler ab, wenn $ok nicht gilt. */
function pruefe(bool $ok, string $fehler): void {
    if (!$ok) throw new RuntimeException('FEHLER: ' . $fehler);
}

/** Erwartet, dass $aufruf mit einem Problem (Nutzerfehler) endet, und gibt es zurück. */
function abgelehnt(callable $aufruf, string $fehler): Problem {
    try {
        $aufruf();
    } catch (Problem $p) {
        return $p;
    }
    throw new RuntimeException('FEHLER (nicht abgelehnt): ' . $fehler);
}

/** Neuer, leerer Ordner im Temp-Verzeichnis; wird in $GLOBALS['ks_testordner'] für das Aufräumen gemerkt. */
function testordner(string $name): string {
    $ordner = sys_get_temp_dir() . '/ks-' . $name . '-' . bin2hex(random_bytes(5));
    $GLOBALS['ks_testordner'][] = $ordner;
    return $ordner;
}

/** Einstellungen aus der Beispieldatei, Datenordner und Schlüssel für den Test; $mehr ersetzt ganze Abschnitte. */
function testwerte(string $ordner, array $mehr = []): array {
    $werte = Config::parse((string)file_get_contents(dirname(__DIR__) . '/config/praxisherz-kasse.example.toml'));
    $werte['app']['state_dir'] = $ordner;
    $werte['app']['encryption_key'] = str_repeat('e', 64);
    foreach ($mehr as $abschnitt => $inhalt) $werte[$abschnitt] = $inhalt;
    return $werte;
}

/** SumUp im Live-Modus mit erfundenen Zugangsdaten (Netz wird im Test ersetzt). */
function sumupLive(string $terminal = 'terminal-a'): array {
    return ['mode' => 'live', 'api_key' => 'sumup-schluessel-test', 'affiliate_key' => 'partner-test', 'app_id' => 'org.example.kasse',
        'merchant_code' => NetzNachbau::HAENDLER, 'reader_id' => $terminal];
}

/**
 * Öffnet einen Besuch wie beim Start aus T2med: Startlink erzeugen, Code einlösen, Browser binden.
 * Liefert [Besuch, Browser, Startcode].
 */
function besuchOeffnen(App $app, string $kontext, string $token = '', string $fhir = ''): array {
    $start = $app->launch(['context_id' => $kontext, 'oauth_token' => $token, 'fhir_base_url' => $fhir]);
    $fragment = [];
    parse_str((string)parse_url($start['url'], PHP_URL_FRAGMENT), $fragment);
    $code = (string)($fragment['launch'] ?? '');
    pruefe($code !== '', 'Startlink ohne Code');
    $getauscht = $app->exchange($code, null);
    $browser = $app->browser($getauscht['cookie']);
    return [$app->visit($browser, $getauscht['visit_id']), $browser, $code];
}

/** Eine Zeile der Zahlungstabelle (für Vorher/Nachher-Vergleiche). */
function zahlungZeile(App $app, string $id): array {
    return $app->db->one('SELECT * FROM payments WHERE id=?', [$id]) ?: [];
}

/** Anzahl Zeilen einer Tabelle. */
function zeilen(App $app, string $tabelle): int {
    return (int)$app->db->query('SELECT COUNT(*) FROM ' . $tabelle)->fetchColumn();
}

/**
 * Nachgebautes Netz für SumUp (Kartenterminal) und T2med (FHIR). SumUp führt je Checkout einen Zustand
 * (pending, successful, failed, cancelled), den der Test umstellt; Transaktionen gibt es erst nach Erfolg.
 * Störungen: $stoerung['start'|'abbruch'|'status'] = true. Nicht dokumentierte T2med-Funktionen brechen den Test ab.
 */
final class NetzNachbau extends HttpClient {
    public const HAENDLER = 'MBEISPIEL';
    /** @var list<array{0:string,1:string,2:?array}> */
    public array $aufrufe = [];
    /** client_transaction_id → Checkout */
    public array $kassen = [];
    public array $stoerung = [];
    public int $abbrueche = 0;
    public bool $falscherBetrag = false;
    public bool $ohneTransaktionsId = false;
    public ?string $zahlzeit = null;
    public array $belegLinks = [];
    /** Beleg-URL → [HTTP-Status, Inhalt] */
    public array $belege = [];
    public int $belegAbrufe = 0;
    public ?array $patient = null;
    public bool $patientGestoert = false;
    /** ok | ablehnen | verloren */
    public string $akte = 'ok';
    public ?array $letzterEintrag = null;
    /** Aufrufe nicht dokumentierter T2med-Funktionen (bleibt leer; auch falls die Kasse die Ausnahme abfängt). */
    public array $undokumentiert = [];

    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        $this->aufrufe[] = [$method, $url, $body];
        $teile = parse_url($url);
        $pfad = (string)($teile['path'] ?? '');
        $frage = [];
        parse_str((string)($teile['query'] ?? ''), $frage);
        if (($teile['host'] ?? '') === 'api.sumup.com') return $this->sumup($method, $pfad, $frage, $body);
        $undokumentiert = ($method === 'GET' && (str_ends_with($pfad, '/metadata') || str_contains($pfad, '/Observation')))
            || str_contains((string)json_encode($body), 'ifNoneExist');
        if ($undokumentiert) $this->undokumentiert[] = $method . ' ' . $pfad;
        if ($undokumentiert) throw new LogicException('Nicht dokumentierte T2med-Funktion aufgerufen: ' . $method . ' ' . $pfad);
        return $this->fhir($method, $pfad, $body);
    }

    public function download(string $url): array {
        $this->aufrufe[] = ['GET', $url, null];
        $this->belegAbrufe++;
        if (!isset($this->belege[$url])) throw new LogicException('Unerwarteter Belegabruf: ' . $url);
        [$status, $inhalt] = $this->belege[$url];
        return ['status' => $status, 'body' => $inhalt];
    }

    /** Anzahl schreibender Aufrufe an einen Rechner (Teil des Namens genügt). */
    public function schreibend(string $rechner): int {
        return count(array_filter($this->aufrufe, static fn(array $a): bool => $a[0] === 'POST' && str_contains($a[1], $rechner)));
    }

    /** Aufrufe an SumUp insgesamt. */
    public function anSumup(): int {
        return count(array_filter($this->aufrufe, static fn(array $a): bool => str_contains($a[1], 'sumup.com')));
    }

    /** Zustand eines Checkouts bei SumUp ändern (z. B. Zahlung am Terminal bestätigt). */
    public function amTerminal(string $client, string $status): void {
        if (!isset($this->kassen[$client])) throw new LogicException('Unbekannter Checkout ' . $client);
        $this->kassen[$client]['status'] = $status;
    }

    private function sumup(string $method, string $pfad, array $frage, ?array $body): array {
        if ($method === 'POST' && str_ends_with($pfad, '/checkout')) {
            $nr = count($this->kassen) + 1;
            $this->kassen['cl-' . $nr] = ['checkout' => 'co-' . $nr, 'ref' => $body['affiliate']['foreign_transaction_id'] ?? '',
                'cent' => $body['total_amount']['value'] ?? 0, 'status' => 'pending', 'start' => $body];
            if (!empty($this->stoerung['start'])) throw new TransportError('Antwort auf den Start ging verloren.');
            return ['status' => 201, 'body' => ['data' => ['checkout_id' => 'co-' . $nr, 'client_transaction_id' => 'cl-' . $nr]]];
        }
        if ($method === 'POST' && str_ends_with($pfad, '/terminate')) {
            $this->abbrueche++;
            if (!empty($this->stoerung['abbruch'])) throw new TransportError('Antwort auf den Abbruch ging verloren.');
            return ['status' => 202, 'body' => []];
        }
        if ($method !== 'GET') throw new LogicException('Unerwarteter SumUp-Aufruf ' . $method . ' ' . $pfad);
        if (!empty($this->stoerung['status'])) return ['status' => 503, 'body' => []];
        if (str_ends_with($pfad, '/transactions')) {
            foreach ($this->kassen as $client => $k) {
                $passt = ($frage['client_transaction_id'] ?? null) === $client || ($frage['foreign_transaction_id'] ?? null) === $k['ref']
                    || ($frage['id'] ?? null) === 'tx-' . $client;
                if (!$passt || $k['status'] !== 'successful') continue;
                return ['status' => 200, 'body' => array_filter([
                    'id' => $this->ohneTransaktionsId ? '' : 'tx-' . $client, 'client_transaction_id' => $client, 'foreign_transaction_id' => $k['ref'],
                    'merchant_code' => self::HAENDLER, 'currency' => 'EUR', 'amount' => $this->falscherBetrag ? 0.01 : $k['cent'] / 100,
                    'status' => 'SUCCESSFUL', 'timestamp' => $this->zahlzeit, 'links' => $this->belegLinks,
                ], static fn($wert): bool => $wert !== null)];
            }
            return ['status' => 404, 'body' => []];
        }
        foreach ($this->kassen as $client => $k) {
            if (!str_ends_with($pfad, '/checkout/' . $k['checkout'])) continue;
            return ['status' => 200, 'body' => ['data' => ['checkout_id' => $k['checkout'], 'client_transaction_id' => $client,
                'total_amount' => ['currency' => 'EUR', 'minor_unit' => 2, 'value' => $k['cent']], 'status' => $k['status']]]];
        }
        throw new LogicException('Unbekannter SumUp-Pfad ' . $pfad);
    }

    private function fhir(string $method, string $pfad, ?array $body): array {
        if ($method === 'GET' && str_ends_with($pfad, '/Patient')) {
            if ($this->patientGestoert) throw new TransportError('Zertifikat nicht vertrauenswürdig (cURL 60)', false);
            if ($this->patient === null) throw new LogicException('Patientenabruf nicht erwartet');
            return ['status' => 200, 'body' => $this->patient];
        }
        if ($method === 'POST') {
            $this->letzterEintrag = $body['entry'][0]['resource'] ?? null;
            if ($this->akte === 'verloren') throw new TransportError('Antwort von T2med ging verloren.');
            if ($this->akte === 'ablehnen') return ['status' => 422, 'body' => ['resourceType' => 'OperationOutcome']];
            return ['status' => 200, 'body' => ['resourceType' => 'Bundle', 'type' => 'transaction-response',
                'entry' => [['response' => ['status' => '201 Created', 'location' => 'Observation/eintrag-' . count($this->aufrufe) . '/_history/1']]]]];
        }
        throw new LogicException('Unerwarteter T2med-Aufruf ' . $method . ' ' . $pfad);
    }
}

/** Bondrucker ohne Gerät: zählt Aufträge, prüft ESC/POS; $verloren simuliert eine verlorene Antwort. */
final class DruckerNachbau extends ReceiptPrinter {
    public int $auftraege = 0;
    public bool $verloren = false;
    public ?bool $schnittErwartet = null;
    public function send(string $data): void {
        pruefe(str_starts_with($data, "\x1b\x40\x1d\x28\x4c"), 'Druckdaten beginnen nicht mit ESC/POS-Grafik');
        if ($this->schnittErwartet !== null) pruefe(str_ends_with($data, "\x1d\x56\x42\x00") === $this->schnittErwartet, 'Schnitt am Bonende falsch');
        $this->auftraege++;
        if ($this->verloren) throw new Problem('Antwort des Druckers ging verloren.', 502);
    }
}

/** Alle mit testordner() angelegten Ordner samt Inhalt entfernen. */
function aufraeumen(): void {
    foreach ($GLOBALS['ks_testordner'] ?? [] as $ordner) {
        if (!is_dir($ordner)) continue;
        $alle = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ordner, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($alle as $eintrag) $eintrag->isDir() ? rmdir($eintrag->getPathname()) : unlink($eintrag->getPathname());
        rmdir($ordner);
    }
    $GLOBALS['ks_testordner'] = [];
}
register_shutdown_function('aufraeumen');
