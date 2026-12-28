<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Lexware Office (früher lexoffice), öffentliche Schnittstelle: jede Zahlung als Beleg („salesinvoice“), ein Storno als
 * Gutschrift („salescreditnote“), Sammelkontakt statt Patientenkontakt, auf Wunsch mit PDF.
 * Höchstens 2 Anfragen je Sekunde (pause()). Der API-Schlüssel verlässt den Server nur in der Anfrage an Lexware Office.
 * Nicht mit einem echten Lexware-Office-Konto geprüft (Aufbau nach der öffentlichen Beschreibung der Schnittstelle).
 */
final class Lexware {
    public const URL = 'https://api.lexware.io';
    private const MAX_PDF = 5 * 1024 * 1024;
    /** cURL-Fehler, bei denen sicher nichts gesendet wurde: Protokoll, Adresse, Proxy/Name nicht auflösbar, keine Verbindung, TLS-Aufbau, Zertifikat. */
    private const VOR_DEM_SENDEN = [1, 3, 5, 6, 7, 35, 51, 58, 59, 60, 77];

    /** $senden (für Tests): fn(string $methode, string $url, array $kopf, ?string $koerper): array{0:int,1:string} */
    public function __construct(private string $schluessel, private ?\Closure $senden = null, private ?\Closure $warten = null) {
        if ($schluessel === '') throw new LexwareFehler('Kein API-Schlüssel für Lexware Office gespeichert.', true);
    }

    public static function ausConfig(Config $config, ?\Closure $senden = null): self {
        return new self((string)$config->get('buchhaltung', 'lexware_key', ''), $senden);
    }

    /** Wartezeit zwischen zwei Anfragen (Grenze der Schnittstelle: 2 je Sekunde). */
    public function pause(): void { $this->warten ? ($this->warten)() : usleep(600000); }

    /** Verbindung prüfen: Name der Firma im Lexware-Office-Konto. */
    public function pruefen(): string {
        $j = $this->json('GET', '/v1/profile');
        $name = trim((string)($j['companyName'] ?? ''));
        return 'Verbindung zu Lexware Office steht' . ($name !== '' ? ' (Konto „' . mb_substr($name, 0, 80) . '“)' : '') . '.';
    }

    /** Kategorien für Einnahmen: [{id, name, gruppe}], nach Gruppe und Name sortiert. */
    public function kategorien(): array {
        $out = [];
        foreach ((array)$this->json('GET', '/v1/posting-categories') as $k) {
            if (!is_array($k) || ($k['type'] ?? '') !== 'income' || !Buchhaltung::uuid((string)($k['id'] ?? ''))) continue;
            $out[] = ['id' => (string)$k['id'], 'name' => mb_substr((string)($k['name'] ?? ''), 0, 120), 'gruppe' => mb_substr((string)($k['groupName'] ?? ''), 0, 120)];
        }
        usort($out, static fn($a, $b) => strcmp($a['gruppe'] . $a['name'], $b['gruppe'] . $b['name']));
        return $out;
    }

    /** Beleg anlegen (und PDF anhängen); ['id' => Beleg-ID, 'hinweis' => '' oder Grund, warum das PDF fehlt]. */
    public function beleg(array $posten, string $text, array $kategorien, ?string $pdf): array {
        $items = []; $steuer = 0;
        foreach ($posten['zeilen'] as [$cent, $satz]) {
            $kategorie = $satz > 0 ? $kategorien['ust'] : $kategorien['frei'];
            if (!Buchhaltung::uuid($kategorie)) throw new LexwareFehler('Für Erlöse ' . ($satz > 0 ? 'mit' : 'ohne') . ' Umsatzsteuer ist keine Kategorie gewählt (Kasse → Einstellungen → Buchhaltung).', false);
            $mwst = Tax::included($cent, $satz); $steuer += $mwst;
            $items[] = ['amount' => round($cent / 100, 2), 'taxAmount' => round($mwst / 100, 2), 'taxRatePercent' => round($satz / 100, 2), 'categoryId' => $kategorie];
        }
        $datum = new \DateTimeImmutable($posten['datum'] . ' 00:00:00', new \DateTimeZone('Europe/Berlin'));
        $j = $this->json('POST', '/v1/vouchers', ['type' => $posten['art'] === 'storno' ? 'salescreditnote' : 'salesinvoice', 'voucherNumber' => mb_substr($posten['nummer'], 0, 50),
            'voucherDate' => $datum->format('Y-m-d\TH:i:s.000P'), 'totalGrossAmount' => round($posten['summe'] / 100, 2), 'totalTaxAmount' => round($steuer / 100, 2), 'taxType' => 'gross',
            'useCollectiveContact' => true, 'remark' => $text, 'voucherItems' => $items]);
        $id = (string)($j['id'] ?? '');
        if (!Buchhaltung::uuid($id)) throw new LexwareFehler('Lexware Office hat keine Beleg-Nummer zurückgegeben.', true, true);
        $hinweis = '';
        if ($pdf !== null) {
            try {
                if (strlen($pdf) > self::MAX_PDF) throw new LexwareFehler('PDF größer als 5 MB.', false);
                $this->pause();
                $grenze = '----praxisherz' . bin2hex(random_bytes(12));
                $name = (string)preg_replace('/[^A-Za-z0-9._-]/', '_', $posten['nummer']) . '.pdf';
                $body = "--$grenze\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$name\"\r\nContent-Type: application/pdf\r\n\r\n" . $pdf . "\r\n--$grenze--\r\n";
                $this->roh('POST', '/v1/vouchers/' . $id . '/files', $body, 'multipart/form-data; boundary=' . $grenze);
            } catch (LexwareFehler $e) {
                $hinweis = 'Beleg angelegt, PDF nicht angehängt: ' . $e->getMessage();
            }
        }
        return ['id' => $id, 'hinweis' => $hinweis];
    }

    private function json(string $methode, string $pfad, ?array $body = null): mixed {
        $raw = $this->roh($methode, $pfad, $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'application/json');
        try { return $raw === '' ? [] : json_decode($raw, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new LexwareFehler('Lexware Office hat unverständlich geantwortet.', true, true); }
    }

    private function roh(string $methode, string $pfad, ?string $body, string $typ): string {
        $kopf = ['Authorization: Bearer ' . $this->schluessel, 'Accept: application/json'];
        if ($body !== null) $kopf[] = 'Content-Type: ' . $typ;
        [$status, $antwort] = $this->senden ? ($this->senden)($methode, self::URL . $pfad, $kopf, $body) : $this->curl($methode, self::URL . $pfad, $kopf, $body);
        if ($status >= 200 && $status < 300) return $antwort;
        $grund = self::grund($antwort);
        throw match (true) {
            $status === 401 || $status === 403 => new LexwareFehler('Lexware Office lehnt den API-Schlüssel ab (HTTP ' . $status . '). Bitte einen neuen Schlüssel eintragen.', true),
            $status === 429 => new LexwareFehler('Lexware Office: zu viele Anfragen, später erneut (HTTP 429).', true),
            // Serverfehler oder gar keine Antwort: Die Anfrage kann trotzdem verarbeitet worden sein.
            $status >= 500 || $status === 0 => new LexwareFehler('Lexware Office nicht erreichbar (HTTP ' . $status . ').', true, true),
            default => new LexwareFehler('Lexware Office lehnt den Beleg ab (HTTP ' . $status . ')' . ($grund !== '' ? ': ' . $grund : '.'), false),
        };
    }

    /** Fehlertext aus der Antwort (IssueList oder message), ohne Steuerzeichen, gekürzt. */
    private static function grund(string $antwort): string {
        $j = json_decode($antwort, true);
        $teile = [];
        if (is_array($j)) {
            foreach ((array)($j['IssueList'] ?? []) as $i) if (is_array($i)) $teile[] = trim(($i['source'] ?? '') . ' ' . ($i['i18nKey'] ?? ($i['type'] ?? '')));
            if (!$teile && isset($j['message'])) $teile[] = (string)$j['message'];
        }
        return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', implode('; ', array_filter($teile)))), 0, 200);
    }

    private function curl(string $methode, string $url, array $kopf, ?string $body): array {
        $curl = curl_init($url); $raw = '';
        $optionen = [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $kopf, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $teil) use (&$raw): int { if (strlen($raw) + strlen($teil) > 1024 * 1024) return 0; $raw .= $teil; return strlen($teil); }];
        if ($body !== null) $optionen[CURLOPT_POSTFIELDS] = $body;
        if (!curl_setopt_array($curl, $optionen)) throw new LexwareFehler('Verbindungsoptionen nicht gesetzt.', true);
        curl_exec($curl);
        $fehler = curl_errno($curl); $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curl = null;
        // Keine Rohmeldung von cURL ausgeben (kann Adressen enthalten). Sicher nicht angekommen ist die Anfrage nur, wenn schon
        // die Verbindung scheiterte (Adresse, Namensauflösung, Verbindungsaufbau, TLS); alles andere gilt als unklar.
        if ($fehler) throw new LexwareFehler('Lexware Office nicht erreichbar (cURL ' . $fehler . ').', true, !in_array($fehler, self::VOR_DEM_SENDEN, true));
        return [$status, $raw];
    }
}
