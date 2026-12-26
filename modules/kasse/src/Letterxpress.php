<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Rechnung (Original-PDF aus T2med) per Post über Letterxpress versenden (REST-API v3).
 * Die Empfängeradresse liest Letterxpress aus dem Adressfenster des PDFs; an die API gehen nur
 * das PDF, die Druckoptionen und eine Notiz mit der Rechnungsnummer (kein Patientenname).
 */
final class Letterxpress {
    public const BASE = 'https://api.letterxpress.de/v3';
    public function __construct(private Config $config, private HttpClient $http, private Database $db) {}

    /** Versand der Warn-E-Mail (Tests ersetzen ihn): fn(string $an, string $betreff, string $text). Sonst über den Nachrichten-Ausgang der Basis. */
    public static ?\Closure $mailer = null;

    /** Monatsgrenze aus der Basis (Einrichtung → Verbindungen → Monatsgrenzen): briefe (0 = ohne), warnung in %, mail = Empfänger der Warnung. */
    public function grenze(): array {
        $g = $this->config->get('letterxpress', 'grenze', []);
        $g = is_array($g) ? $g : [];
        $w = (int)($g['warnung'] ?? 80);
        return ['briefe' => max(0, (int)($g['briefe'] ?? 0)), 'warnung' => $w >= 50 && $w <= 99 ? $w : 80, 'mail' => filter_var($g['mail'] ?? '', FILTER_VALIDATE_EMAIL) ? (string)$g['mail'] : ''];
    }

    /** Live verschickte Briefe in diesem Kalendermonat (Testmodus zählt nicht). */
    public function imMonat(?int $jetzt = null): int {
        $ab = mktime(0, 0, 0, (int)date('n', $jetzt ?? time()), 1, (int)date('Y', $jetzt ?? time()));
        return (int)($this->db->one("SELECT COUNT(*) AS n FROM invoice_inbox WHERE lxp_mode='live' AND lxp_status='sent' AND lxp_sent_at >= ?", [$ab])['n'] ?? 0);
    }

    /** Ab warnung % und bei 100 % je Monat einmal eine E-Mail an die Adresse aus der Basis (ohne Rechnungs- oder Patientendaten). */
    public function warnen(?int $jetzt = null): void {
        $g = $this->grenze();
        if ($g['briefe'] <= 0 || $g['mail'] === '') return;
        $n = $this->imMonat($jetzt);
        $stufe = $n >= $g['briefe'] ? 'voll' : ($n * 100 >= $g['briefe'] * $g['warnung'] ? 'warnung' : '');
        $key = 'grenze.briefe.' . date('Y-m', $jetzt ?? time());
        $alt = (string)($this->db->one('SELECT value FROM settings WHERE key=?', [$key])['value'] ?? '');
        if ($stufe === '' || $alt === $stufe || $alt === 'voll') return;
        [$betreff, $text] = $stufe === 'voll'
            ? ['Praxisherz: Monatsgrenze für Briefe (Letterxpress) erreicht', "Die Monatsgrenze für Briefe (Letterxpress) ist erreicht: $n von {$g['briefe']}. Bis zum Monatsende verschickt Praxisherz keine weiteren Briefe; Rechnungen lassen sich weiter drucken."]
            : ['Praxisherz: Briefe (Letterxpress) – ' . intdiv($n * 100, $g['briefe']) . ' % der Monatsgrenze erreicht', "In diesem Monat sind $n von {$g['briefe']} Briefen (Letterxpress) verbraucht. Ist die Grenze erreicht, verschickt Praxisherz bis zum Monatsende keine weiteren."];
        $text .= "\n\nDie Grenze lässt sich unter Einrichtung → Verbindungen → Monatsgrenzen ändern.\n\n-- \nDiese Nachricht hat Praxisherz automatisch verschickt.";
        try {
            $senden = self::$mailer ?? static function (string $an, string $b, string $t): void { Suite::modul()->mailSenden($an, $b, $t); };
            $senden($g['mail'], $betreff, $text);
        } catch (\Throwable) {
            return;       // nächster Versuch beim nächsten Brief
        }
        $this->db->query('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at', [$key, $stufe, time()]);
    }

    public function enabled(): bool { return (bool)$this->config->get('letterxpress', 'enabled', false); }
    public function mode(): string { return (string)$this->config->get('letterxpress', 'mode', 'test') === 'live' ? 'live' : 'test'; }

    private function auth(): array {
        return ['username' => (string)$this->config->get('letterxpress', 'username', ''), 'apikey' => (string)$this->config->get('letterxpress', 'api_key', ''), 'mode' => $this->mode()];
    }
    private function request(string $method, string $path, array $body): array {
        return $this->http->request($method, self::BASE . $path, ['Accept: application/json', 'Content-Type: application/json'], ['auth' => $this->auth()] + $body);
    }
    /** Fehlermeldung der API ohne Zugangsdaten, kurz und ohne Steuerzeichen. */
    /** T2med-PDFs tragen teils eine Rechte-Verschlüsselung (ohne Kennwort), die Letterxpress ablehnt: mit qpdf entfernen. */
    private static function unprotected(string $pdf): string {
        $binary = null;
        foreach (['/usr/bin/qpdf', '/usr/local/bin/qpdf', '/opt/homebrew/bin/qpdf'] as $path) if (is_executable($path)) { $binary = $path; break; }
        if (!$binary) return $pdf;
        $file = $target = '';
        try {
            // Endung .pdf für beide Dateien: Etwas anderes darf qpdf unter Ubuntu 26.04 (AppArmor) nicht anfassen.
            $file = Command::pdfDatei('ks-lxp-');
            $target = substr($file, 0, -4) . '-aus.pdf';
            if (file_put_contents($file, $pdf) !== strlen($pdf)) return $pdf;
            // In eine Datei statt nach stdout (verhält sich bei allen qpdf-Versionen gleich); 3 = nur Warnungen.
            $result = Command::run([$binary, '--decrypt', '--warning-exit-0', $file, $target], '', 30);
            $out = in_array($result['code'], [0, 3], true) ? (string)@file_get_contents($target) : '';
            return str_starts_with($out, '%PDF-') ? $out : $pdf;
        } catch (\Throwable) { return $pdf; }
        finally { if ($file !== '') { @unlink($file); @unlink($target); } }
    }

    private function reason(array $response): string {
        if ($response['status'] === 401 || $response['status'] === 403) return 'Letterxpress lehnt Benutzername oder API-Key ab.';
        $message = is_array($response['body']) && is_string($response['body']['message'] ?? null) ? preg_replace('/[\x00-\x1f\x7f]/u', ' ', $response['body']['message']) : '';
        if (stripos($message, 'could not be determined') !== false) return 'Letterxpress findet im PDF keine lesbare Anschrift (Adressfenster der Rechnung) und kann Inland/Ausland nicht bestimmen. Anschrift im T2med-Rechnungsformular im Adressfenster prüfen oder (empfohlen) die Versandart fest auf „Nur Inland“ stellen (Einstellungen → Letterxpress), weil die automatische Erkennung von Letterxpress fehleranfällig ist. (HTTP ' . $response['status'] . ')';
        if (stripos($message, 'verschl') !== false) return 'Letterxpress lehnt das PDF ab (verschlüsselt oder nicht A4-Hochformat). Das PDF muss A4 hoch und ohne Kennwortschutz sein (Papierformat des Windows-Druckers „vKasse“ prüfen). (HTTP ' . $response['status'] . ')';
        return 'Letterxpress antwortet mit HTTP ' . $response['status'] . ($message !== '' ? ': ' . mb_substr($message, 0, 160) : '.');
    }

    /** Verbindungstest für die Einstellungsseite: Zugangsdaten und Guthaben. */
    public function check(): string {
        if (!$this->enabled()) throw new Problem('Letterxpress ist nicht eingeschaltet (Einstellungen → Letterxpress).', 409);
        try { $response = $this->request('GET', '/balance', []); }
        catch (TransportError $e) { throw new Problem($e->getMessage(), 502); }
        if ($response['status'] !== 200) throw new Problem($this->reason($response), 502);
        $data = is_array($response['body']['data'] ?? null) ? $response['body']['data'] : [];
        $balance = isset($data['balance']) && is_numeric($data['balance']) ? number_format((float)$data['balance'], 2, ',', '.') . ' ' . (($data['currency'] ?? 'EUR') === 'EUR' ? '€' : preg_replace('/[^A-Za-z]/', '', (string)$data['currency'])) : 'unbekannt';
        return 'Verbunden. Guthaben: ' . $balance . '. Betrieb: ' . ($this->mode() === 'live' ? 'Live (echter Postversand)' : 'Test (nichts wird verschickt)') . '.';
    }

    /** Status einer Rechnung für Anzeige: sent_at, mode, status, error. */
    /** Live gesendet oder unklar: kein zweiter Versand. */
    public static function locked(array $row): bool { return ($row['lxp_status'] ?? '') !== '' && ($row['lxp_mode'] ?? '') === 'live'; }

    public static function state(array $row): array {
        return ['locked' => self::locked($row), 'status' => (string)($row['lxp_status'] ?? ''), 'sent_at' => isset($row['lxp_sent_at']) ? (int)$row['lxp_sent_at'] : null,
            'mode' => (string)($row['lxp_mode'] ?? ''), 'duplikat' => !empty($row['lxp_duplikat']), 'job_id' => (string)($row['lxp_job_id'] ?? ''), 'error' => (string)($row['lxp_error'] ?? '')];
    }

    /**
     * Rechnung versenden. Eine live gesendete (oder in ihrem Ausgang unklare) Rechnung wird nie ein zweites Mal gesendet;
     * Testbriefe sperren nicht.
     * Bei unklarem Ausgang (Zeitüberschreitung) wird nichts wiederholt; der Postausgang bei Letterxpress zeigt den Stand.
     */
    public function send(string $inboxId, bool $duplikat = false, bool $nochmal = false, int $seit = 0): array {
        if (!$this->enabled()) throw new Problem('Der Versand per Post ist nicht eingeschaltet (Einstellungen → Letterxpress).', 409);
        if (!preg_match('/^[a-f0-9]{32}$/D', $inboxId)) throw new Problem('Ungültige Rechnung.', 422);
        return $this->db->locked('letterxpress-' . $inboxId, function () use ($inboxId, $duplikat, $nochmal, $seit): array {
            $row = $this->db->one('SELECT * FROM invoice_inbox WHERE id=?', [$inboxId]);
            if (!$row) throw new Problem('Diese Rechnung gibt es nicht (mehr).', 404);
            if ($this->db->one("SELECT 1 AS x FROM payments WHERE (inbox_id=? OR t2med_invoice=?) AND payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND storno_at IS NULL AND created_at < CAST(? AS INTEGER) LIMIT 1", [$inboxId, $row['invoice_number'], Versand::zahlungVor($seit)]))
                throw new Problem('Diese Rechnung ist bezahlt oder wird gerade kassiert und wird nicht mehr per Post verschickt.', 409);
            if (self::locked($row) && !$nochmal) throw new Problem($row['lxp_status'] === 'unknown'
                ? 'Der Versand dieser Rechnung ist unklar. Bitte zuerst den Postausgang bei Letterxpress prüfen.' : 'Diese Rechnung wurde bereits per Post gesendet.', 409);
            if ($row['pdf'] === null || !str_starts_with((string)$row['pdf'], '%PDF-')) throw new Problem('Original-PDF liegt nicht mehr vor. Bitte die Rechnung in T2med erneut auf „vKasse“ drucken.', 409);
            $g = $this->grenze();
            if ($this->mode() === 'live' && $g['briefe'] > 0 && $this->imMonat() >= $g['briefe'])
                throw new Problem('Die Monatsgrenze für Briefe (Letterxpress) ist erreicht (' . $g['briefe'] . '); bis zum Monatsende wird nichts mehr verschickt. Die Rechnung lässt sich drucken. Ändern unter Einrichtung → Verbindungen → Monatsgrenzen.', 409);
            $beidseitig = (bool)$this->config->get('letterxpress', 'duplex', false);
            $file = base64_encode($duplikat ? Duplikat::anhaengen((string)$row['pdf'], $beidseitig) : self::unprotected((string)$row['pdf']));
            $letter = ['base64_file' => $file, 'base64_file_checksum' => md5($file),
                'filename_original' => 'Rechnung-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $row['invoice_number']) . '.pdf',
                'specification' => ['color' => (string)$this->config->get('letterxpress', 'color', '1'),
                    'mode' => $this->config->get('letterxpress', 'duplex', false) ? 'duplex' : 'simplex',
                    'shipping' => (string)$this->config->get('letterxpress', 'shipping', 'auto')],
                'notice' => 'Rechnung ' . $row['invoice_number']];
            $registered = (string)$this->config->get('letterxpress', 'registered', 'none');
            if ($registered !== 'none') $letter['registered'] = $registered;
            try {
                $response = $this->request('POST', '/printjobs', ['letter' => $letter]);
            } catch (TransportError $e) {
                if (!$e->ambiguous) throw new Problem($e->getMessage(), 502);
                $this->db->query("UPDATE invoice_inbox SET brief_wartet=NULL,brief_info='',lxp_status='unknown',lxp_sent_at=?,lxp_mode=?,lxp_error=? WHERE id=?", [time(), $this->mode(), 'Antwort blieb aus', $inboxId]);
                throw new Problem('Letterxpress hat nicht rechtzeitig geantwortet. Ob der Brief angenommen wurde, ist unklar: bitte den Postausgang bei Letterxpress prüfen und nicht erneut senden.', 502);
            }
            if ($response['status'] !== 200) throw new Problem($this->reason($response), 502);
            $id = $response['body']['data']['id'] ?? '';
            $job = is_scalar($id) ? preg_replace('/[^0-9A-Za-z_-]/', '', (string)$id) : '';
            $this->db->query("UPDATE invoice_inbox SET brief_wartet=NULL,brief_info='',lxp_status='sent',lxp_job_id=?,lxp_sent_at=?,lxp_mode=?,lxp_error='',lxp_duplikat=? WHERE id=?", [$job, time(), $this->mode(), $duplikat ? 1 : 0, $inboxId]);
            if ($this->mode() === 'live') $this->warnen();
            return ['status' => 'sent', 'job_id' => $job, 'mode' => $this->mode(), 'message' => $this->mode() === 'live'
                ? 'Rechnung ' . $row['invoice_number'] . ' wurde an Letterxpress übergeben' . ($job !== '' ? ' (Auftrag ' . $job . ')' : '') . ' und wird per Post verschickt' . ($duplikat ? ' (mit Duplikat)' : '') . '. Bei Letterxpress lässt sich der Auftrag noch etwa 15 Minuten im Postausgang ändern oder löschen.'
                : 'Testmodus: Rechnung ' . $row['invoice_number'] . ' liegt im Postausgang bei Letterxpress' . ($job !== '' ? ' (Auftrag ' . $job . ')' : '') . '. Es wird nichts gedruckt oder verschickt.'];
        });
    }
}
