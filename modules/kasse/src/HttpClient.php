<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Schmaler HTTPS-Zugang für SumUp, T2med (FHIR) und Letterxpress.
 *
 * Grundsätze: nur HTTPS, keine Weiterleitungen (Zugangsdaten bleiben beim
 * eingetragenen Ziel), Antworten höchstens 2 MB, Fehlermeldungen ohne
 * Rohtext von cURL (der könnte Adresse samt Schlüssel enthalten).
 */
class HttpClient {
    private const GRENZE = 2097152;

    /** Zeiten der letzten Anfrage in Millisekunden ab Beginn (dns, verbindung, tls, antwort, gesamt), ohne Inhalte; null ohne Anfrage. */
    public ?array $zeiten = null;
    /** Ein cURL-Griff für alle Anfragen dieses Aufrufs: Folgeanfragen an denselben Server sparen TCP- und TLS-Aufbau. */
    private ?\CurlHandle $griff = null;

    /** cURL-Fehler, bei denen sicher nichts beim Gegenüber angekommen ist. */
    private const VOR_DEM_SENDEN = [
        CURLE_UNSUPPORTED_PROTOCOL, CURLE_URL_MALFORMAT, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT,
        CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CACERT, CURLE_SSL_CACERT_BADFILE, CURLE_SSL_PINNEDPUBKEYNOTMATCH,
    ];

    public function request(string $method, string $url, array $headers, ?array $body = null, string $caFile = '', bool $pinCertificate = false): array {
        $antwort = $this->senden($method, $url, $headers, $body, $caFile, $pinCertificate);
        return ['status' => $antwort['status'], 'body' => self::alsJson($antwort['body'])];
    }

    /** Lädt den Originalbeleg von SumUp – bewusst ganz ohne Schlüssel oder Token. */
    public function download(string $url): array {
        return $this->senden('GET', $url, ['Accept: image/svg+xml, image/png'], null, '', false);
    }

    private static function alsJson(string $text): mixed {
        if ($text === '') return null;
        try {
            return json_decode($text, true, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    private function senden(string $methode, string $adresse, array $kopf, ?array $daten, string $ca, bool $binden): array {
        $puffer = '';
        $sammeln = static function ($handle, string $teil) use (&$puffer): int {
            if (strlen($puffer) + strlen($teil) > self::GRENZE) return 0; // bricht die Übertragung ab
            $puffer .= $teil;
            return strlen($teil);
        };
        $einstellungen = [
            CURLOPT_URL => $adresse,
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_HTTPHEADER => $kopf,
            CURLOPT_ENCODING => '',   // gepackte Antworten annehmen (gzip u. a.); die Grenze gilt für den entpackten Inhalt
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => $sammeln,
        ];
        if ($daten !== null) {
            $einstellungen[CURLOPT_POSTFIELDS] = json_encode($daten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if ($ca !== '') $einstellungen[CURLOPT_CAINFO] = $ca;
        if ($binden) {
            // Für ein eingetragenes T2med-Zertifikat, dessen Namen nicht zur Adresse passen:
            // Statt des Namensvergleichs muss der öffentliche Schlüssel stimmen. Kette und
            // Laufzeit prüft cURL weiterhin, und zwar bevor Anfragedaten hinausgehen.
            $einstellungen[CURLOPT_SSL_VERIFYHOST] = 0;
            $einstellungen[CURLOPT_PINNEDPUBLICKEY] = self::schluesselAbdruck($ca);
        }

        // curl_reset() löscht die Einstellungen, behält aber offene Verbindungen, TLS-Sitzungen und die Namensauflösung.
        if ($this->griff === null) $this->griff = curl_init();
        else curl_reset($this->griff);
        $handle = $this->griff;
        if (!curl_setopt_array($handle, $einstellungen)) {
            throw new TransportError('Die Verbindung ließ sich nicht sicher einstellen.', false);
        }
        curl_exec($handle);
        $nummer = curl_errno($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $this->zeiten = self::zeitenVon($handle);

        if ($nummer !== 0) {
            $unklar = !in_array($nummer, self::VOR_DEM_SENDEN, true);
            throw new TransportError(self::fehlerText($nummer) . " (cURL $nummer)", $unklar, $status);
        }
        return ['status' => $status, 'body' => $puffer];
    }

    /** Zeitpunkte einer cURL-Anfrage in Millisekunden ab Beginn (gleich in der Basis: PraxisherzFhir::zeitenVon). */
    public static function zeitenVon(\CurlHandle $c): array {
        $ms = static fn(int $was): int => (int)round((int)curl_getinfo($c, $was) / 1000);
        return ['dns' => $ms(CURLINFO_NAMELOOKUP_TIME_T), 'verbindung' => $ms(CURLINFO_CONNECT_TIME_T), 'tls' => $ms(CURLINFO_APPCONNECT_TIME_T),
            'antwort' => $ms(CURLINFO_STARTTRANSFER_TIME_T), 'gesamt' => $ms(CURLINFO_TOTAL_TIME_T)];
    }

    private static function fehlerText(int $nummer): string {
        return match ($nummer) {
            CURLE_UNSUPPORTED_PROTOCOL => 'Für die Schnittstelle ist nur eine HTTPS-Adresse erlaubt.',
            CURLE_URL_MALFORMAT => 'Die eingetragene Adresse der Schnittstelle ist fehlerhaft.',
            CURLE_COULDNT_RESOLVE_HOST => 'Zum Servernamen der Schnittstelle wurde keine Adresse gefunden.',
            CURLE_COULDNT_CONNECT => 'Unter Adresse und Port der Schnittstelle antwortet niemand.',
            CURLE_SSL_CONNECT_ERROR => 'Eine verschlüsselte Verbindung (TLS) zur Schnittstelle kam nicht zustande.',
            CURLE_SSL_CACERT => 'Dem Zertifikat der Schnittstelle wird nicht vertraut, oder es gilt nicht für diesen Namen bzw. diese IP-Adresse.',
            CURLE_SSL_CACERT_BADFILE => 'Die eingetragene CA-Zertifikatsdatei ist nicht vorhanden, nicht lesbar oder fehlerhaft.',
            CURLE_SSL_PINNEDPUBKEYNOTMATCH => 'Der Server zeigt einen anderen öffentlichen Schlüssel als das eingetragene T2med-Zertifikat.',
            CURLE_OPERATION_TIMEDOUT => 'Die Schnittstelle antwortete zu spät. Ob ein Schreibauftrag ausgeführt wurde, ist offen.',
            default => 'Die Schnittstelle ist nicht erreichbar, oder die Antwort brach ab.',
        };
    }

    /** sha256-Abdruck des öffentlichen Schlüssels aus genau einem PEM-Zertifikat. */
    private static function schluesselAbdruck(string $datei): string {
        $fehler = new TransportError('Für die Zertifikatsbindung muss ca_file genau ein lesbares T2med-Serverzertifikat (öffentlich) enthalten.', false);
        if ($datei === '' || !is_file($datei) || !is_readable($datei)) throw $fehler;
        $pem = @file_get_contents($datei, false, null, 0, 65537);
        $muster = '~\A\s*-----BEGIN CERTIFICATE-----[A-Za-z0-9+/=\s]+-----END CERTIFICATE-----\s*\z~D';
        if (!is_string($pem) || strlen($pem) > 65536 || preg_match($muster, $pem) !== 1) throw $fehler;

        $zertifikat = @openssl_x509_read($pem);
        if ($zertifikat === false) throw $fehler;
        $schluessel = @openssl_pkey_get_public($zertifikat);
        if ($schluessel === false) throw $fehler;
        $angaben = openssl_pkey_get_details($schluessel);
        $text = is_array($angaben) ? (string)($angaben['key'] ?? '') : '';
        $kern = preg_replace('~-----(BEGIN|END) PUBLIC KEY-----|\s+~', '', $text);
        $der = base64_decode((string)$kern, true);
        if ($der === false || $der === '') throw $fehler;
        return 'sha256//' . base64_encode(hash('sha256', $der, true));
    }
}
