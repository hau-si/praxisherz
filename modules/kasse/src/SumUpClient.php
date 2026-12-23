<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Anbindung an die SumUp-API (Kartenterminal „Solo“ über die Reader-Schnittstelle).
 * Im Modus „mock“ wird nichts gesendet; Zahlungen bleiben dann nachgestellt.
 */
final class SumUpClient {
    private const API = 'https://api.sumup.com';

    public function __construct(private Config $config, private HttpClient $http) {}

    private function wert(string $schluessel): mixed {
        return $this->config->get('sumup', $schluessel);
    }

    private function nachgestellt(): bool {
        return $this->wert('mode') === 'mock';
    }

    private function haendler(): string {
        return '/v0.1/merchants/' . rawurlencode((string)$this->wert('merchant_code'));
    }

    private function aufruf(string $methode, string $pfad, ?array $daten = null): array {
        $kopf = [
            'Authorization: Bearer ' . $this->wert('api_key'),
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        return $this->http->request($methode, self::API . $pfad, $kopf, $daten);
    }

    private function terminal(array $zahlung): string {
        return $this->haendler() . '/readers/' . rawurlencode($zahlung['reader_id']);
    }

    private function umsaetze(array $filter): string {
        return '/v2.1/merchants/' . rawurlencode((string)$this->wert('merchant_code')) . '/transactions?' . http_build_query($filter);
    }

    /** Betrag in Euro aus SumUp gegen die Cents der Zahlung prüfen. */
    private static function betragPasst(mixed $euro, mixed $cent): bool {
        if (!is_int($euro) && !is_float($euro)) return false;
        return abs((float)$euro * 100 - (float)$cent) <= 0.001;
    }

    /** Für die Einstellungen: Stimmen Zugang und Händler, und ist das Terminal gekoppelt? */
    public function check(): string {
        if ($this->nachgestellt()) return 'Testmodus: Es wird keine Verbindung zu SumUp aufgebaut.';
        $antwort = $this->aufruf('GET', $this->haendler() . '/readers');
        $code = $antwort['status'];
        if (in_array($code, [401, 403], true)) throw new Problem('SumUp akzeptiert API-Key oder Händlercode nicht.', 502);
        if ($code !== 200) throw new Problem("SumUp meldet HTTP $code.", 502);
        $liste = $antwort['body']['items'] ?? $antwort['body'];
        $gesucht = $this->wert('reader_id');
        foreach (is_array($liste) ? $liste : [] as $geraet) {
            if (($geraet['id'] ?? '') !== $gesucht) continue;
            $text = 'Verbindung steht. Terminal „' . ($geraet['name'] ?? $geraet['id']) . '“ ist gekoppelt';
            if (isset($geraet['status'])) $text .= ' (Status: ' . $geraet['status'] . ')';
            return $text . '.';
        }
        throw new Problem('Der Zugang stimmt, doch die Reader-ID gehört zu keinem gekoppelten Terminal dieses Händlerkontos.', 502);
    }

    public function start(array $payment): array {
        if ($this->nachgestellt()) {
            $kennung = 'mock-' . $payment['id'];
            return ['checkout_id' => $kennung, 'client_transaction_id' => $kennung];
        }
        $auftrag = [
            'total_amount' => ['currency' => 'EUR', 'minor_unit' => 2, 'value' => $payment['amount_cents']],
            'description' => self::buchungstext($payment),
            'affiliate' => [
                'app_id' => $this->wert('app_id'),
                'key' => $this->wert('affiliate_key'),
                'foreign_transaction_id' => $payment['reference'],
            ],
        ];
        $antwort = $this->aufruf('POST', $this->terminal($payment) . '/checkout', $auftrag);
        $code = $antwort['status'];
        $this->erfolgVerlangen($antwort, match (true) {
            in_array($code, [401, 403], true) => 'SumUp nimmt den Zugang nicht an (Einstellungen → SumUp).',
            $code >= 400 && $code < 500 && $code !== 408 => 'Das Terminal hat die Zahlung nicht angenommen. Bitte prüfen, ob es eingeschaltet und mit dem WLAN verbunden ist, dann noch einmal starten.',
            default => 'SumUp hat den Start nicht bestätigt. Der Stand der Zahlung wird nachgefragt.',
        });
        $daten = $antwort['body']['data'] ?? null;
        $kunde = is_array($daten) ? ($daten['client_transaction_id'] ?? null) : null;
        if (!is_string($kunde) || $kunde === '') {
            throw new TransportError('SumUp hat den Start nur unvollständig bestätigt. Der Stand der Zahlung wird nachgefragt.');
        }
        return ['checkout_id' => $daten['checkout_id'] ?? null, 'client_transaction_id' => $kunde];
    }

    /**
     * Text in den SumUp-Umsätzen: eigene Beschreibung, sonst die T2med-Rechnungsnummer,
     * sonst die neutrale Referenz. Patientendaten gehören nicht hinein.
     */
    private static function buchungstext(array $zahlung): string {
        if (!empty($zahlung['description'])) return mb_substr((string)$zahlung['description'], 0, 120);
        if (!empty($zahlung['t2med_invoice'])) return 'Rechnung ' . $zahlung['t2med_invoice'];
        return $zahlung['reference'];
    }

    /** Wirft bei jeder Antwort außerhalb 2xx; unklar bleibt sie bei 5xx, 408 und Nicht-Fehlercodes. */
    private function erfolgVerlangen(array $antwort, string $text): void {
        $code = $antwort['status'];
        if ($code >= 200 && $code <= 299) return;
        $unklar = $code < 400 || $code === 408 || $code >= 500;
        throw new TransportError("$text (HTTP $code)", $unklar, $code);
    }

    public function receipt(array $payment): string {
        return ReceiptPdf::convert($this->receiptSource($payment));
    }

    public function receiptSource(array $payment): string {
        if ($this->nachgestellt()) return self::testbeleg($payment);
        $adresse = $this->receiptLink($payment);
        if ($adresse === '') throw new Problem('Zu dieser Zahlung nennt SumUp keinen Link zum Originalbeleg.', 502);
        try {
            $antwort = $this->http->download($adresse);
        } catch (TransportError) {
            throw new Problem('Der Originalbeleg von SumUp ließ sich nicht abrufen. Bitte noch einmal versuchen.', 502);
        }
        if ($antwort['status'] !== 200) throw new Problem('SumUp stellt den Originalbeleg noch nicht bereit. Bitte noch einmal versuchen.', 502);
        return $antwort['body'];
    }

    private static function testbeleg(array $zahlung): string {
        $xml = static fn(string $s): string => htmlspecialchars($s, ENT_XML1, 'UTF-8');
        $zeilen = [
            [35, 19, 'TESTBELEG - keine echte Zahlung'],
            [90, 28, Money::format($zahlung['amount_cents'])],
            [130, 14, 'Simulierte Kartenzahlung'],
            [170, 10, $zahlung['reference']],
        ];
        $text = '';
        foreach ($zeilen as [$y, $groesse, $inhalt]) {
            $text .= sprintf('<text x="20" y="%d" font-size="%d">%s</text>', $y, $groesse, $xml((string)$inhalt));
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="380" height="240"><rect width="100%" height="100%" fill="white"/>'
            . '<g font-family="sans-serif" fill="black">' . $text . '</g></svg>';
    }

    public function receiptLink(array $payment): string {
        if ($this->nachgestellt()) return '';
        $kennung = $payment['transaction_id'] ?? '';
        if (!is_string($kennung) || $kennung === '') throw new Problem('Zu dieser Zahlung ist keine Transaktions-ID von SumUp gespeichert.', 409);
        $haendler = $this->wert('merchant_code');
        try {
            $antwort = $this->aufruf('GET', $this->umsaetze(['id' => $kennung]));
        } catch (TransportError) {
            throw new Problem('Der Link zum Beleg ließ sich bei SumUp nicht abfragen. Bitte noch einmal versuchen.', 502);
        }
        $umsatz = $antwort['body'];
        $stimmt = $antwort['status'] === 200 && is_array($umsatz)
            && ($umsatz['id'] ?? null) === $kennung
            && ($umsatz['merchant_code'] ?? null) === $haendler
            && ($umsatz['status'] ?? null) === 'SUCCESSFUL'
            && ($umsatz['currency'] ?? null) === 'EUR'
            && self::betragPasst($umsatz['amount'] ?? null, $payment['amount_cents']);
        if (!$stimmt) throw new Problem('Der Link zum Beleg passt nicht sicher zu dieser Zahlung. Bitte noch einmal versuchen.', 502);

        $verweise = is_array($umsatz['links'] ?? null) ? $umsatz['links'] : [];
        foreach ($verweise as $verweis) {
            if (!is_array($verweis) || ($verweis['rel'] ?? null) !== 'receipt') continue;
            $href = $verweis['href'] ?? null;
            if (is_string($href) && self::belegadresseErlaubt($href)) return $href;
        }
        return '';
    }

    /**
     * Nur https-Adressen auf receipts(-xyz).sumup.com ohne Zugangsdaten, Anker
     * oder fremden Port – so wie sie in der geprüften Transaktion stehen.
     */
    private static function belegadresseErlaubt(string $href): bool {
        if (strlen($href) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) return false;
        $teile = parse_url($href);
        if (!is_array($teile) || ($teile['scheme'] ?? '') !== 'https') return false;
        if (isset($teile['user']) || isset($teile['pass']) || isset($teile['fragment'])) return false;
        if (isset($teile['port']) && $teile['port'] !== 443) return false;
        return preg_match('/^receipts(?:-[a-z0-9]+)?\.sumup\.com$/D', strtolower($teile['host'] ?? '')) === 1;
    }

    public function cancel(array $payment): void {
        if ($this->nachgestellt()) return;
        $antwort = $this->aufruf('POST', $this->terminal($payment) . '/terminate');
        // 2xx heißt nur „Auftrag angenommen“, nicht „Zahlung abgebrochen“.
        $this->erfolgVerlangen($antwort, 'SumUp hat den Abbruch nicht bestätigt.');
    }

    public function status(array $payment): array {
        if ($this->nachgestellt()) return ['status' => $payment['payment_status']];
        $feld = $payment['client_transaction_id'] ? 'client_transaction_id' : 'foreign_transaction_id';
        $gesucht = $payment['client_transaction_id'] ?: $payment['reference'];
        $antwort = $this->aufruf('GET', $this->umsaetze([$feld => $gesucht]));
        $code = $antwort['status'];
        if ($code >= 200 && $code < 300) return $this->umsatzAuswerten($antwort['body'], $feld, $gesucht, $payment);
        if ($code !== 404) throw new TransportError('Der Zahlungsstand bei SumUp ist gerade nicht abrufbar.');

        // Ohne Umsatz kann das Terminal schon „fehlgeschlagen“ oder „abgebrochen“
        // melden. Ein Erfolg zählt dagegen nur über die Umsätze.
        $ende = $this->terminalEnde($payment);
        if ($ende !== null) return ['status' => $ende];
        $bisher = $payment['payment_status'];
        // „ohne_umsatz“: SumUp kennt zu dieser Zahlung (noch) nichts, und auch das Terminal nennt kein Ende.
        return ['status' => in_array($bisher, ['starting', 'unknown'], true) ? 'unknown' : $bisher, 'ohne_umsatz' => true];
    }

    private function umsatzAuswerten(mixed $umsatz, string $feld, mixed $gesucht, array $zahlung): array {
        $passt = is_array($umsatz)
            && ($umsatz[$feld] ?? null) === $gesucht
            && ($umsatz['merchant_code'] ?? null) === $this->wert('merchant_code')
            && ($umsatz['currency'] ?? null) === 'EUR'
            && self::betragPasst($umsatz['amount'] ?? null, $zahlung['amount_cents']);
        if (!$passt) throw new TransportError('Die Zahlung bei SumUp ließ sich nicht sicher zuordnen.');

        $stand = match ($umsatz['status'] ?? null) {
            'SUCCESSFUL' => 'successful',
            'PENDING' => 'pending',
            'FAILED' => 'failed',
            'CANCELLED' => 'cancelled',
            default => 'unknown',
        };
        $id = $umsatz['id'] ?? null;
        if ($stand === 'successful' && (!is_string($id) || $id === '')) {
            throw new TransportError('SumUp meldet Erfolg, aber ohne Transaktions-ID. Der Stand wird erneut abgefragt.');
        }
        $bezahlt = $stand === 'successful' ? self::zeitpunkt($umsatz['timestamp'] ?? null) : null;
        return ['status' => $stand, 'transaction_id' => $id, 'paid_at' => $bezahlt];
    }

    /** ISO-Zeitpunkt von SumUp als Unix-Zeit; unplausible Werte (≤ 0, mehr als 5 Min. in der Zukunft) ergeben null. */
    private static function zeitpunkt(mixed $text): ?int {
        $form = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D';
        if (!is_string($text) || preg_match($form, $text) !== 1) return null;
        try {
            $sekunden = (new \DateTimeImmutable($text))->getTimestamp();
        } catch (\Exception) {
            return null;
        }
        return ($sekunden > 0 && $sekunden <= time() + 300) ? $sekunden : null;
    }

    /** Endstand „failed“/„cancelled“ direkt vom Terminal, sofern alles zur Zahlung passt. */
    private function terminalEnde(array $zahlung): ?string {
        if (!$zahlung['checkout_id']) return null;
        $antwort = $this->aufruf('GET', $this->terminal($zahlung) . '/checkout/' . rawurlencode($zahlung['checkout_id']));
        $d = $antwort['body']['data'] ?? [];
        if ($antwort['status'] !== 200 || !is_array($d)) return null;
        $summe = $d['total_amount'] ?? [];
        $passt = ($d['checkout_id'] ?? null) === $zahlung['checkout_id']
            && ($d['client_transaction_id'] ?? null) === $zahlung['client_transaction_id']
            && ($summe['currency'] ?? null) === 'EUR'
            && ($summe['minor_unit'] ?? null) === 2
            && ($summe['value'] ?? null) === $zahlung['amount_cents'];
        $ende = $d['status'] ?? '';
        return ($passt && in_array($ende, ['failed', 'cancelled'], true)) ? $ende : null;
    }
}
