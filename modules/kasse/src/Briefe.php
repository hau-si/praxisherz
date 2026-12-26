<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Briefe aus dem Drucker „vBriefversand“, die auf die Bestätigung in der Kasse warten (invoice_inbox.brief_wartet = seit wann, sonst NULL).
 * Verschickt wird erst mit „Verschicken“ (App::briefSenden). Wartende Briefe löscht die Kasse nie von selbst (App::purgeInbox).
 */
final class Briefe {
    /** Adressfenster nach DIN 5008 in Punkten (von links, von oben, Breite, Höhe). */
    private const FENSTER = [50, 122, 260, 138];

    public function __construct(private Config $config, private Database $db) {}

    /** Erst bestätigen? Vorgabe ja (Einstellungen → Letterxpress). */
    public function bestaetigen(): bool { return (bool)$this->config->get('letterxpress', 'bestaetigen', true); }

    /** Rechnung auf die Bestätigung warten lassen (in der Transaktion, die sie speichert); Seiten und Anschrift ergänzt danach lesbar(). */
    public function merken(string $id): void { $this->db->query('UPDATE invoice_inbox SET brief_wartet=? WHERE id=?', [time(), $id]); }

    /** Seitenzahl und Anschrift zur Anzeige nachtragen; ist der Brief inzwischen verschickt oder verworfen, bleibt es dabei. */
    public function lesbar(string $id, string $pdf): void {
        $this->db->query('UPDATE invoice_inbox SET brief_info=? WHERE id=? AND brief_wartet IS NOT NULL', [json_encode(self::lesen($pdf), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
    }

    public function zahl(): int { return (int)$this->db->one('SELECT COUNT(*) AS n FROM invoice_inbox WHERE brief_wartet IS NOT NULL AND superseded_at IS NULL')['n']; }

    /** Wartet dieser Brief noch? */
    public function wartet(string $id): bool {
        return $this->db->one('SELECT 1 AS x FROM invoice_inbox WHERE id=? AND brief_wartet IS NOT NULL AND superseded_at IS NULL', [$id]) !== null;
    }

    /** Wartende Briefe, älteste zuerst; „grund“ = warum er wohl nicht mehr hinaus soll (dann nicht vorgewählt). */
    public function liste(): array {
        $out = [];
        foreach ($this->db->query("SELECT i.id, i.invoice_number, i.invoice_date, i.amount_cents, i.patient_name, i.patient_birthdate, i.brief_wartet, i.brief_info, i.lxp_error, i.mail_status, i.t2med_bezahlt,
                EXISTS(SELECT 1 FROM payments p WHERE (p.inbox_id=i.id OR p.t2med_invoice=i.invoice_number) AND p.storno_at IS NULL AND p.payment_status IN ('starting','pending','unknown','cancel_requested','successful')) AS bezahlt
                FROM invoice_inbox i WHERE i.brief_wartet IS NOT NULL AND i.superseded_at IS NULL ORDER BY i.brief_wartet, i.invoice_number")->fetchAll() as $r) {
            $info = json_decode((string)$r['brief_info'], true);
            $out[] = ['id' => $r['id'], 'nummer' => $r['invoice_number'], 'datum' => $r['invoice_date'], 'betrag' => (int)$r['amount_cents'], 'patient' => $r['patient_name'], 'geburtsdatum' => $r['patient_birthdate'],
                'seit' => (int)$r['brief_wartet'], 'seiten' => (int)($info['seiten'] ?? 0), 'anschrift' => array_values(array_filter((array)($info['anschrift'] ?? []), 'is_string')), 'fehler' => (string)$r['lxp_error'],
                'grund' => $r['bezahlt'] ? 'schon bezahlt' : ($r['t2med_bezahlt'] !== null ? 'laut T2med bezahlt' : (in_array($r['mail_status'], ['sent', 'simulated'], true) ? 'schon per E-Mail verschickt' : ''))];
        }
        return $out;
    }

    /** Nicht verschicken; die Rechnung selbst bleibt (offen) im Rechnungseingang. */
    public function verwerfen(string $id): string {
        $r = $this->db->one('SELECT invoice_number FROM invoice_inbox WHERE id=?', [$id]);
        $n = $this->db->query('UPDATE invoice_inbox SET brief_wartet=NULL, brief_info=\'\', lxp_error=\'\' WHERE id=? AND brief_wartet IS NOT NULL AND superseded_at IS NULL', [$id])->rowCount();
        if ($r === null || $n === 0) throw self::weg();
        return 'Brief zur Rechnung ' . $r['invoice_number'] . ' verworfen. Er wird nicht verschickt.';
    }

    public static function weg(): Problem { return new Problem('Dieser Brief wartet nicht mehr: Er wurde schon verschickt oder verworfen.', 409); }

    /** So druckt Letterxpress (Einstellungen), in einem Satzteil. */
    public function druckart(): string {
        return ((string)$this->config->get('letterxpress', 'color', '1') === '4' ? 'Farbe' : 'Schwarz-Weiß') . ', ' . ($this->config->get('letterxpress', 'duplex', false) ? 'beidseitig' : 'einseitig')
            . match ((string)$this->config->get('letterxpress', 'registered', 'none')) { 'r1' => ', Einwurf-Einschreiben', 'r2' => ', Einschreiben', default => '' };
    }

    /** Seitenzahl und Text im Adressfenster der ersten Seite (für die Anzeige; entscheidend ist, was Letterxpress liest). */
    public static function lesen(string $pdf): array {
        $aus = ['seiten' => 0, 'anschrift' => []];
        try {
            $werkzeug = static function (string $name): string {
                foreach (['/usr/bin/', '/usr/local/bin/', '/opt/homebrew/bin/'] as $ort) if (is_executable($ort . $name)) return $ort . $name;
                throw new \RuntimeException($name . ' fehlt.');
            };
            [$x, $y, $b, $h] = self::FENSTER;
            $r = Command::run([$werkzeug('pdftotext'), '-r', '72', '-x', (string)$x, '-y', (string)$y, '-W', (string)$b, '-H', (string)$h, '-l', '1', '-layout', '-enc', 'UTF-8', 'fd://0', '-'], $pdf, 20, 65536);
            if ($r['code'] === 0) {
                foreach (preg_split('/[\r\n\f]+/', $r['output']) ?: [] as $zeile) {
                    $zeile = trim((string)preg_replace('/\s+/u', ' ', $zeile));
                    if ($zeile !== '' && count($aus['anschrift']) < 8) $aus['anschrift'][] = mb_substr($zeile, 0, 80);
                }
            }
            // Seiten: über alle Seiten gelesen, je Seite ein Seitenvorschub
            $r = Command::run([$werkzeug('pdftotext'), '-enc', 'UTF-8', 'fd://0', '-'], $pdf, 20, 4 * 1024 * 1024);
            if ($r['code'] === 0) $aus['seiten'] = substr_count($r['output'], "\f");
        } catch (\Throwable) {
        }
        return $aus;
    }
}
