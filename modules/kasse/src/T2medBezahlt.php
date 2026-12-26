<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Zahlungsstand der T2med-Rechnungen aus der nächtlichen Datensicherung (Modul Auswertung, Austauschordner auswertung_kasse, docs/MODUL-SCHNITTSTELLE.md).
 * 1. Rechnungen im Eingang, die in T2med ganz bezahlt sind, von selbst abhaken (Einstellung, ab Werk aus): nur ein Vermerk, nie eine Einnahme der Kasse, der Buchhaltung oder von DATEV
 *    und Lexware. 2. Umgekehrt an jeder hier bezahlten T2med-Rechnung merken, ob T2med sie noch offen führt (Vorgänge → „Noch in T2med buchen“).
 * Kassieren und Verschicken bleiben davon unberührt: keine Prüfung, keine Sperre, keine Rückfrage. In T2med wird nichts geschrieben. Ins Protokoll keine Rechnungsnummern und keine Namen.
 */
final class T2medBezahlt {
    /** Nur Tests: Austauschordner mit der Auswertung */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_kasse';
    private const MAX_BYTES = 40_000_000;

    public function __construct(private Database $db, private Config $config) {}

    public function an(): bool { return $this->config->get('invoice_inbox', 'bezahlt_abhaken', false) === true; }
    private function merker(): string { return rtrim((string)$this->config->get('app', 'state_dir'), '/') . '/t2med-rechnungen.json'; }
    /** Letzte übernommene Lieferung: stand = Zeit der Datensicherung; null = es gibt keine. @return ?array{stand:int, ab:string, sig:string} */
    public function stand(): ?array { $w = json_decode((string)@file_get_contents($this->merker()), true); return is_array($w) && is_int($w['stand'] ?? null) ? $w : null; }

    /**
     * Rechnungsnummern vergleichen: Folgen aus Buchstaben und aus Ziffern, ohne Groß und Klein, gleich wie getrennt (RE-2026/0042 = re2026 0042). Die Grenzen zwischen den Zahlen bleiben:
     * 2026-1-12 und 2026-11-2 sind zwei Rechnungen.
     */
    public static function norm(string $nummer): string { return preg_match_all('/[A-Z]+|[0-9]+/', strtoupper($nummer), $m) ? implode('-', $m[0]) : ''; }

    /** Jede Minute vom Dienst praxisherz-kasse-zahlungen. Schreibt nur, wenn Lieferung, Einstellung oder Rechnungen sich geändert haben. @return list<string> fürs Protokoll, nur Zahlen */
    public function abgleichen(?int $jetzt = null): array {
        $jetzt ??= time(); $datei = self::$austausch . '/rechnungen.json'; clearstatcache(true, $datei);
        if (!@is_file($datei) || is_link($datei)) { $this->ohne(); return []; }
        $sig = implode('|', [@filemtime($datei), @fileinode($datei), (int)$this->an(), ...array_map('strval', $this->db->one("SELECT (SELECT COUNT(*) || '.' || COALESCE(MAX(received_at), 0) FROM invoice_inbox) AS a,
            (SELECT COUNT(*) || '.' || COALESCE(SUM(payment_status='successful'), 0) || '.' || COALESCE(SUM(payment_status IN (" . App::AKTIV_SQL . ")), 0) || '.' || COUNT(storno_at) FROM payments WHERE t2med_invoice IS NOT NULL) AS b") ?? [])]);
        if (($this->stand()['sig'] ?? '') === $sig) return [];
        $d = self::lesen($datei, $jetzt);
        if ($d === null) return [];
        [$neu, $zurueck] = $this->eingang($d, $jetzt); $this->zahlungen($d);
        $tmp = $this->merker() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, (string)json_encode(['stand' => $d['stand'], 'ab' => $d['ab'], 'sig' => $sig])) === false || !@chmod($tmp, 0600) || !@rename($tmp, $this->merker())) @unlink($tmp);
        if ($neu + $zurueck > 0) App::eingangMelden((string)$this->config->get('app', 'state_dir'));
        return array_values(array_filter([$neu > 0 ? "Bezahlt laut T2med: $neu abgehakt" : '', $zurueck > 0 ? "Bezahlt laut T2med: $zurueck wieder offen" : '']));
    }

    /** Die Lieferung ist ausgeschaltet: Was T2med zuletzt sagte, gilt nicht mehr. Schon Abgehaktes bleibt. */
    private function ohne(): void {
        if (!is_file($this->merker())) return;
        $this->db->transaction(function (): void {
            $this->db->query("UPDATE payments SET t2med_stand='', t2med_rest=0 WHERE t2med_stand<>''");
            $this->db->query("UPDATE invoice_inbox SET t2med_hinweis='' WHERE t2med_hinweis<>''");
        });
        @unlink($this->merker());
    }

    /** @return ?array{stand:int, ab:string, je:array<string, list<array{int, string, string, int, string, bool}>>} je = Nummer → Rechnungen [Cent, Stand, bezahlt am, Rest, Rechnungstag, ganze Nummer] */
    private static function lesen(string $datei, int $jetzt): ?array {
        if ((int)@filesize($datei) > self::MAX_BYTES) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_int($d['stand'] ?? null) || $d['stand'] < 1 || $d['stand'] > $jetzt + 86400 || !is_string($d['ab'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d['ab']) || !is_array($d['rechnungen'] ?? null)) return null;
        $je = [];
        foreach ($d['rechnungen'] as $r) {
            if (!is_array($r) || !is_string($r['nr'] ?? null) || !is_int($r['cent'] ?? null) || !in_array($r['stand'] ?? '', ['bezahlt', 'teilweise', 'offen', 'storniert'], true) || ($n = self::norm($r['nr'])) === '') continue;
            $am = is_string($r['bezahlt_am'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $r['bezahlt_am']) ? $r['bezahlt_am'] : '';
            $x = [$r['cent'], $r['stand'], $am, is_int($r['rest'] ?? null) ? $r['rest'] : 0, is_string($r['datum'] ?? null) ? $r['datum'] : ''];
            // Gedruckt steht die Nummer mit oder ohne ihren Zusatz. Fehlt er, reichen Nummer und Betrag nicht (suchen)
            $zusatz = is_int($r['zusatz'] ?? null) && $r['zusatz'] > 0;
            $je[$n][] = [...$x, !$zusatz]; if ($zusatz) $je[$n . '-' . $r['zusatz']][] = [...$x, true];
        }
        return ['stand' => $d['stand'], 'ab' => $d['ab'], 'je' => $je];
    }

    /**
     * Genau eine Rechnung mit dieser Nummer und diesem Betrag, sonst [0, betrag|fehlt|unklar, '', 0]. Steht der Zusatz nicht auf dem Druck oder passen mehrere, muss auch der Tag der Rechnung
     * gleich sein. @return array{int, string, string, int}
     */
    private static function suchen(array $d, string $nummer, int $cent, string $vom): array {
        $alle = $d['je'][self::norm($nummer)] ?? [];
        $gleich = array_values(array_filter($alle, static fn(array $x): bool => $x[0] === $cent));
        if (!$gleich) return [0, $alle ? 'betrag' : 'fehlt', '', 0];
        if (count($gleich) > 1 || !$gleich[0][5]) $gleich = array_values(array_filter($gleich, static fn(array $x): bool => $vom !== '' && $x[4] === $vom));
        return count($gleich) === 1 ? array_slice($gleich[0], 0, 4) : [0, 'unklar', '', 0];
    }

    /** @return array{int, int} abgehakt, wieder geöffnet */
    private function eingang(array $d, int $jetzt): array {
        $an = $this->an(); $neu = $zurueck = 0;
        $this->db->transaction(function () use ($d, $an, $jetzt, &$neu, &$zurueck): void {
            // Laufende, hier bezahlte und als Überweisung geführte bleiben außen vor; storno = hier kassiert und wieder storniert, dann ist unklar, was T2med meint
            foreach ($this->db->query("SELECT i.id, i.invoice_number, i.invoice_date, i.amount_cents, i.t2med_bezahlt, i.t2med_bezahlt_am, i.t2med_bezahlt_nein, i.t2med_hinweis,
                EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice=i.invoice_number AND p.storno_at IS NOT NULL) AS storno
                FROM invoice_inbox i WHERE i.superseded_at IS NULL AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice=i.invoice_number AND p.storno_at IS NULL AND p.payment_status IN ('transfer_open'," . App::AKTIV_SQL . '))')->fetchAll() as $i) {
                [, $stand, $am, ] = self::suchen($d, (string)$i['invoice_number'], (int)$i['amount_cents'], (string)$i['invoice_date']);
                $da = $i['t2med_bezahlt'] !== null;
                if ($da && in_array($stand, ['offen', 'teilweise', 'storniert', 'betrag'], true)) {      // in T2med zurückgenommen oder geändert: hier genauso
                    $this->db->query("UPDATE invoice_inbox SET t2med_bezahlt=NULL, t2med_bezahlt_am='' WHERE id=?", [$i['id']]); $this->protokoll('zurueck', $i['id']); $zurueck++; $da = false;
                }
                $hinweis = !$da && $an && in_array($stand, ['teilweise', 'storniert', 'betrag', 'unklar'], true) ? $stand : '';
                if (!$da && $an && $stand === 'bezahlt' && (int)$i['t2med_bezahlt_nein'] === 0 && !(bool)$i['storno']) {
                    $this->db->query('UPDATE invoice_inbox SET t2med_bezahlt=?, t2med_bezahlt_am=? WHERE id=?', [$jetzt, $am, $i['id']]); $this->protokoll('abgehakt', $i['id']); $neu++;
                }
                if ($hinweis !== $i['t2med_hinweis']) $this->db->query('UPDATE invoice_inbox SET t2med_hinweis=? WHERE id=?', [$hinweis, $i['id']]);
            }
        });
        return [$neu, $zurueck];
    }

    private function protokoll(string $was, string $id): void { (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('t2med-bezahlt-' . $was, 'T2med-Sicherung ' . $id); }

    /** Was T2med zu den hier bezahlten Rechnungen sagt. Rechnungen vor dem Beginn der Lieferung bleiben ohne Angabe. */
    private function zahlungen(array $d): void {
        $this->db->transaction(function () use ($d): void {
            foreach ($this->db->query("SELECT p.id, p.t2med_invoice, COALESCE(p.corrected_cents, p.amount_cents) AS cent, p.created_at, p.t2med_stand, p.t2med_rest, (SELECT i.invoice_date FROM invoice_inbox i WHERE i.id=p.inbox_id) AS vom
                FROM payments p WHERE p.t2med_invoice IS NOT NULL AND p.payment_status='successful' AND p.storno_at IS NULL AND p.voided_at IS NULL AND p.reader_id<>'mock-reader'")->fetchAll() as $p) {
                [, $stand, , $rest] = self::suchen($d, (string)$p['t2med_invoice'], (int)$p['cent'], (string)($p['vom'] ?? ''));
                if ($stand === 'fehlt' && ((string)($p['vom'] ?? '') ?: date('Y-m-d', (int)$p['created_at'])) < $d['ab']) $stand = '';
                if ($stand !== $p['t2med_stand'] || $rest !== (int)$p['t2med_rest']) $this->db->query('UPDATE payments SET t2med_stand=?, t2med_rest=? WHERE id=?', [$stand, $rest, $p['id']]);
            }
        });
    }

    /** „Doch offen“: ein Klick, danach hakt der Abgleich diese Rechnung nie wieder von selbst ab. */
    public function dochOffen(string $id, string $wer): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new Problem('Ungültige Rechnung.', 422);
        if ($this->db->query("UPDATE invoice_inbox SET t2med_bezahlt=NULL, t2med_bezahlt_am='', t2med_bezahlt_nein=1 WHERE id=? AND t2med_bezahlt IS NOT NULL", [$id])->rowCount() !== 1) throw new Problem('Diese Rechnung ist schon wieder offen.', 409);
        (new AuditLog((string)$this->config->get('app', 'state_dir')))->write('t2med-bezahlt-doch-offen', $wer . ' ' . $id);
        App::eingangMelden((string)$this->config->get('app', 'state_dir'));
        return ['message' => 'Die Rechnung ist wieder offen.'];
    }

    /** Zuletzt abgehakte für den Reiter „Bezahlt“ der Startseite, im Aufbau von App::processed(). @return list<array> */
    public function zuletzt(int $seit): array {
        return array_map(static fn(array $i): array => ['id' => $i['id'], 'number' => $i['invoice_number'], 'patient' => (string)$i['patient_name'], 'amount_cents' => (int)$i['amount_cents'], 'method' => 't2med', 'at' => (int)$i['t2med_bezahlt'],
            'open_transfer' => false, 'nur_tag' => true, 'rechnungstag' => (string)$i['invoice_date'], 'bezahlt' => true, 't2med' => true, 'storno' => null, 'laut_t2med' => (string)$i['t2med_bezahlt_am'], 'pdf' => (int)$i['hat_pdf'] === 1],
            $this->db->query('SELECT i.id, i.invoice_number, i.invoice_date, i.patient_name, i.amount_cents, i.t2med_bezahlt, i.t2med_bezahlt_am, i.pdf IS NOT NULL AS hat_pdf FROM invoice_inbox i
                WHERE i.superseded_at IS NULL AND i.t2med_bezahlt >= CAST(? AS INTEGER) AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice=i.invoice_number AND p.storno_at IS NULL AND p.payment_status IN (' . App::AKTIV_SQL . ')) ORDER BY i.t2med_bezahlt DESC LIMIT 200', [$seit])->fetchAll());
    }
}
