<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Übersicht aller Vorgänge (T2med-Rechnungen und IGeL) für einen Tag, eine Woche, einen Monat oder ein Jahr:
 * Liste zum Ansehen, Abhaken der T2med-Rechnungen („in T2med als abgerechnet markiert“) und Excel-Export.
 */
final class Vorgaenge {
    public const ARTEN = ['tag' => 'Tag', 'woche' => 'Woche', 'monat' => 'Monat', 'jahr' => 'Jahr'];
    private const MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public function __construct(private Database $db, private Config $config) {}
    private function zone(): \DateTimeZone { return new \DateTimeZone($this->config->get('app', 'timezone')); }

    /** Zeitraum: [von, bis (ausschließlich), Beschriftung, Dateiname-Teil]. $date = beliebiger Tag im Zeitraum (Y-m-d). */
    public function period(string $art, string $date): array {
        if (!isset(self::ARTEN[$art]) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2000 || (int)$m[1] > 2100) throw new Problem('Ungültiger Zeitraum.', 422);
        $day = new \DateTimeImmutable($date . ' 00:00:00', $this->zone());
        switch ($art) {
            case 'tag': $from = $day; $to = $day->modify('+1 day'); $label = $day->format('d.m.Y'); $file = $day->format('Y-m-d'); break;
            case 'woche':
                $from = $day->modify('monday this week'); $to = $from->modify('+7 days');
                $label = 'Woche ' . $from->format('W/o') . ' (' . $from->format('d.m.') . ' – ' . $to->modify('-1 day')->format('d.m.Y') . ')'; $file = $from->format('o-\WW'); break;
            case 'monat': $from = $day->modify('first day of this month'); $to = $from->modify('+1 month'); $label = self::MONATE[(int)$from->format('n')] . ' ' . $from->format('Y'); $file = $from->format('Y-m'); break;
            default: $from = new \DateTimeImmutable($m[1] . '-01-01 00:00:00', $this->zone()); $to = $from->modify('+1 year'); $label = $from->format('Y'); $file = $from->format('Y');
        }
        return ['from' => $from->getTimestamp(), 'to' => $to->getTimestamp(), 'label' => $label, 'file' => $file];
    }

    /** Unix-Zeit => [Tag, Uhrzeit] in der Zeitzone der Praxis. */
    private function zeit(): \Closure {
        $zone = $this->zone();
        return static fn(int $t): array => [(new \DateTimeImmutable('@' . $t))->setTimezone($zone)->format('Y-m-d'), (new \DateTimeImmutable('@' . $t))->setTimezone($zone)->format('H:i')];
    }

    /** Zahlungen als Zeilen der Liste, neueste zuerst; Testzahlungen nur im Testmodus. $wo: Bedingung aus diesem Quelltext, Werte gebunden. */
    private function zahlungen(string $wo, array $werte, int $hoechstens = 0): array {
        $test = $this->config->get('sumup', 'mode') === 'mock';
        $zone = $this->zone();
        $when = $this->zeit();
        $out = [];
        $rows = $this->db->query("SELECT p.*, v.patient_name AS pname, v.patient_birthdate AS pbirth, v.patient_nummer AS pnr, s.id AS sid, s.number AS snumber, s.akte AS sakte,
            (SELECT i.pdf IS NOT NULL FROM invoice_inbox i WHERE i.id=p.inbox_id) AS hat_pdf FROM payments p JOIN visits v ON v.id=p.visit_id LEFT JOIN stornos s ON s.payment_id=p.id
            WHERE $wo ORDER BY COALESCE(p.paid_at,p.issued_at,p.created_at) DESC, p.rowid DESC" . ($hoechstens > 0 ? ' LIMIT ' . $hoechstens : ''), $werte)->fetchAll();
        foreach ($rows as $r) {
            $mock = $r['reader_id'] === 'mock-reader' || (!empty($r['invoice_json']) && !empty(json_decode($r['invoice_json'], true)['mock'] ?? null));
            if ($mock && !$test) continue;
            $zeit = (int)($r['paid_at'] ?? $r['issued_at'] ?? $r['created_at']);   // bezahlt am, offene Rechnung: ausgestellt am
            [$day, $time] = $when($zeit);
            if (App::nurTag($r, $zone)) $time = '';   // nachgetragener Geldeingang: nur der Tag ist bekannt
            $t2med = $r['t2med_invoice'] !== null;
            $amount = (int)($r['corrected_cents'] ?? $r['amount_cents']);
            $status = $r['storno_at'] !== null ? 'storniert' : ($r['payment_status'] === 'transfer_open' ? 'Überweisung offen' : 'bezahlt');
            $method = (string)($r['payment_method'] ?: 'card');
            $vat = 0;
            if (!$t2med && $r['invoice_json']) { foreach (Tax::totals(json_decode($r['invoice_json'], true)['items'] ?? []) as $rate => $sum) if ($rate > 0) $vat += (int)$sum['vat']; }
            $number = (string)($r['t2med_invoice'] ?: ($r['doc_number'] ?: ($r['transaction_id'] ?: $r['reference'])));
            // Akteneintrag der Zahlung (Dokumentation per FHIR) – etwas anderes als der Haken „abgerechnet“ (t2med_done_at).
            $res = (string)($r['fhir_resource_id'] ?? '');
            $akte = match ((string)$r['doc_status']) {
                'written' => $res === 'manuell' ? 'hand' : (str_starts_with($res, 'Mock') ? 'test' : 'ok'),
                'failed' => 'fehler', 'unknown', 'writing' => 'unklar', default => 'offen',
            };
            $out[] = ['id' => $r['id'], 'source' => 'payment', 'date' => $day, 'time' => $time, 'art' => $t2med ? 'T2med' : 'IGeL', 'number' => $number, 'patient' => (string)$r['pname'], 'birthdate' => (string)$r['pbirth'],
                'method' => $method, 'status' => $status, 'invoice_cents' => $amount, 'vat_cents' => $vat, 'net_cents' => $t2med ? 0 : $amount - $vat, 'paid_cents' => $status === 'bezahlt' ? $amount : 0, 'storno' => (string)($r['snumber'] ?? ''),
                'ohne_unterschrift' => (string)($r['ohne_unterschrift_von'] ?? '') !== '' ? ['von' => (string)$r['ohne_unterschrift_von'], 'zeit' => $when((int)$r['ohne_unterschrift_at'])[1]] : null,
                'pdf' => $t2med ? (int)($r['hat_pdf'] ?? 0) === 1 : $r['invoice_json'] !== null, 'nummer' => preg_match('/^[1-9][0-9]{0,11}$/D', (string)($r['pnr'] ?? '')) ? (string)$r['pnr'] : '',
                'akte' => $akte, 'akte_text' => $akte === 'hand' ? (string)$r['error_message'] : '', 'akte_date' => $akte === 'ok' && $r['fhir_written_at'] !== null ? $when((int)$r['fhir_written_at'])[0] : '',
                'done_date' => $r['t2med_done_at'] !== null ? $when((int)$r['t2med_done_at'])[0] : '', 'done_von' => (string)($r['t2med_done_von'] ?? ''), 'laut_t2med' => $t2med ? $this->lautT2med($r) : null, 't2med_hinweis' => $t2med && ($this->lautT2med($r)['stand'] ?? '') === 'storniert' ? 'in T2med storniert' : '', 'can_done' => $t2med && $r['payment_status'] === 'successful' && $r['storno_at'] === null, 'can_geld' => $method === 'transfer' && $r['payment_status'] === 'transfer_open' && $r['storno_at'] === null, 'can_storno' => $r['storno_at'] === null && in_array($r['payment_status'], ['successful', 'transfer_open'], true), 'sort' => $zeit,
                // Tag der eigenen Rechnung (steht seit dem Ausstellen fest), Stornorechnung zum Öffnen und ob das Storno von Hand in die Akte gehört
                'rechnung_am' => $r['issued_at'] !== null ? $when((int)$r['issued_at'])[0] : '', 'storno_id' => (string)($r['sid'] ?? ''), 'storno_hand' => ($r['sakte'] ?? '') === 'hand'];
        }
        return $out;
    }

    /** So viele Zeilen zeigt „Noch in T2med buchen“ höchstens auf einmal (die übrigen rücken nach). */
    public const BUCHEN_MAX = 500;
    /** Ansicht „Noch in T2med buchen“ eingeschaltet? (Einstellungen → In die Akte) */
    public function buchenAn(): bool { return $this->config->get('fhir', 'buchen_liste', true) === true; }

    private ?array $sicherung = null;
    /** Zeit der Datensicherung, aus der der Zahlungsstand von T2med stammt; 0 = keine Lieferung, dann gilt nur der Haken. */
    private function sicherung(): int { $this->sicherung ??= (new T2medBezahlt($this->db, $this->config))->stand() ?? []; return (int)($this->sicherung['stand'] ?? 0); }
    /** Was T2med zu einer hier bezahlten Rechnung sagt; null = nichts bekannt. neu = nach der letzten Sicherung bezahlt, wieder = schon abgehakt, in T2med aber weiter offen. */
    private function lautT2med(array $r): ?array {
        $s = $this->sicherung(); if ($s === 0 || $r['payment_status'] !== 'successful' || $r['storno_at'] !== null) return null;
        $neu = (int)($r['paid_at'] ?? $r['created_at']) > $s; $stand = (string)($r['t2med_stand'] ?? '');
        return ['stand' => $stand, 'rest' => (int)($r['t2med_rest'] ?? 0), 'neu' => $neu, 'wieder' => $r['t2med_done_at'] !== null && (int)$r['t2med_done_at'] < $s && in_array($stand, ['offen', 'teilweise'], true),
            'pruefen' => !$neu && in_array($stand, ['betrag', 'fehlt', 'unklar'], true)];
    }

    /**
     * Bezahlte T2med-Rechnungen ohne Haken „in T2med gebucht“, über alle Tage. Offene Überweisungen und Storniertes gehören nicht dazu. Mit dem Stand aus der Datensicherung
     * fällt weg, was T2med schon als bezahlt oder storniert führt; Abgehaktes kommt zurück, wenn eine spätere Sicherung es weiter offen zeigt.
     */
    private function buchenWo(): string {
        return "p.t2med_invoice IS NOT NULL AND p.payment_status='successful' AND p.storno_at IS NULL AND p.voided_at IS NULL AND p.t2med_stand NOT IN ('bezahlt','storniert')
            AND (p.t2med_done_at IS NULL OR (p.t2med_stand IN ('offen','teilweise') AND p.t2med_done_at < " . $this->sicherung() . '))'
            . ($this->config->get('sumup', 'mode') === 'mock' ? '' : " AND p.reader_id<>'mock-reader'");
    }
    public function buchenZahl(): int { return (int)$this->db->one('SELECT COUNT(*) AS n FROM payments p WHERE ' . $this->buchenWo())['n']; }
    public function buchen(): array {
        if (!$this->buchenAn()) throw new Problem('Diese Ansicht ist ausgeschaltet (Einstellungen → In die Akte).', 404);
        return ['heute' => $this->zeit()(time())[0], 'buchhaltung' => null, 'zahl' => $this->buchenZahl(), 'sicherung' => $this->sicherung() > 0 ? $this->sicherung() : null, 'items' => $this->zahlungen($this->buchenWo(), [], self::BUCHEN_MAX)];
    }

    /** Alle Vorgänge des Zeitraums, neueste zuerst. */
    public function list(string $art, string $date): array {
        $p = $this->period($art, $date);
        $when = $this->zeit();
        $out = $this->zahlungen("(p.payment_status IN ('successful','transfer_open') OR p.storno_at IS NOT NULL) AND COALESCE(p.paid_at,p.issued_at,p.created_at) >= CAST(? AS INTEGER) AND COALESCE(p.paid_at,p.issued_at,p.created_at) < CAST(? AS INTEGER)", [$p['from'], $p['to']]);
        // Noch nicht bezahlte T2med-Rechnungen aus dem Eingang (offen, zurückgestellt, überwiesen, abgelaufen).
        $limit = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        foreach ($this->db->query("SELECT i.id, i.received_at, i.invoice_number, i.patient_name, i.patient_birthdate, i.amount_cents, i.lxp_status, i.lxp_mode, i.parked_at, i.transfer_at, i.t2med_bezahlt, i.t2med_bezahlt_am, i.t2med_hinweis, i.brief_wartet,
            i.pdf IS NOT NULL AS hat_pdf FROM invoice_inbox i WHERE i.superseded_at IS NULL AND i.received_at >= CAST(? AS INTEGER) AND i.received_at < CAST(? AS INTEGER)
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice=i.invoice_number AND p.payment_status IN ('starting','pending','unknown','cancel_requested','successful') AND p.storno_at IS NULL)
            ORDER BY i.received_at DESC", [$p['from'], $p['to']])->fetchAll() as $i) {
            [$day, $time] = $when((int)$i['received_at']);
            // Per Post über Letterxpress verschickt (Drucker „vBriefversand“ oder Knopf „Per Post“): Zahlung folgt per Überweisung.
            $post = in_array($i['lxp_status'], ['sent', 'unknown'], true);
            $laut = $i['t2med_bezahlt'] !== null;      // nur ein Vermerk: zählt hier nie als bezahlter Betrag
            $status = $laut ? 'bezahlt laut T2med' . ($i['t2med_bezahlt_am'] !== '' ? ' am ' . implode('.', array_reverse(explode('-', (string)$i['t2med_bezahlt_am']))) : '') : ($post ? ($i['lxp_status'] === 'unknown' ? 'Postversand unklar' : 'per Letterxpress verschickt' . ($i['lxp_mode'] === 'live' ? '' : ' (Test)'))
                : ($i['brief_wartet'] !== null ? 'Brief wartet auf Bestätigung' : ((int)$i['received_at'] < $limit ? 'abgelaufen' : ($i['parked_at'] !== null ? 'zurückgestellt' : ($i['transfer_at'] !== null ? 'überwiesen (offen)' : 'offen')))));
            $out[] = ['id' => $i['id'], 'source' => 'inbox', 'date' => $day, 'time' => $time, 'art' => 'T2med', 'number' => (string)$i['invoice_number'], 'patient' => (string)$i['patient_name'], 'birthdate' => (string)$i['patient_birthdate'],
                'method' => $post ? 'transfer' : '', 'status' => $status, 'laut_t2med' => $laut, 't2med_hinweis' => ['teilweise' => 'in T2med teilweise bezahlt', 'storniert' => 'in T2med storniert', 'betrag' => 'in T2med anderer Betrag', 'unklar' => 'in T2med nicht eindeutig'][$i['t2med_hinweis']] ?? '', 'post' => $post, 'can_post' => $this->config->get('letterxpress', 'enabled', false) && $i['lxp_status'] === '' && (int)$i['hat_pdf'] === 1, 'pdf' => (int)$i['hat_pdf'] === 1, 'invoice_cents' => (int)$i['amount_cents'], 'vat_cents' => 0, 'net_cents' => 0, 'paid_cents' => 0, 'storno' => '', 'done_date' => '', 'can_done' => false, 'sort' => (int)$i['received_at']];
        }
        usort($out, static fn($a, $b) => $b['sort'] <=> $a['sort']);
        // Stand der Buchhaltung je Zahlung (nur wenn DATEV oder Lexware Office eingeschaltet ist).
        $buch = new Buchhaltung($this->db, $this->config);
        $buchAn = $buch->datev() || $buch->lexware();
        if ($buchAn) {
            $stand = $buch->stand(array_column(array_filter($out, static fn($r) => $r['source'] === 'payment'), 'id'));
            foreach ($out as &$r) {
                if ($r['source'] !== 'payment') continue;
                $s = $stand[$r['id']] ?? [];
                $r['buchung'] = ['datev' => !empty($s['datev']), 'lexware' => (string)($s['lexware'] ?? '')];
            }
            unset($r);
        }
        return ['heute' => $when(time())[0], 'buchhaltung' => $buchAn ? ['datev' => $buch->datev(), 'lexware' => $buch->lexware()] : null, 'period' => ['art' => $art, 'label' => $p['label'], 'file' => $p['file'], 'from' => $p['from'], 'to' => $p['to']], 'items' => $out, 'now' => time()];
    }

    public function filename(string $art, string $date): string { return 'Vorgaenge-' . $this->period($art, $date)['file'] . '.xlsx'; }

    public function workbook(string $art, string $date, string $kind = 'alle', string $pay = 'alle'): string {
        $data = $this->list($art, $date);
        $rows = [];
        foreach ($data['items'] as $r) {
            if ($kind === 't2med' && $r['art'] !== 'T2med' || $kind === 'igel' && $r['art'] !== 'IGeL') continue;
            if ($pay !== 'alle' && $r['method'] !== $pay) continue;
            $rows[] = [$r['date'], $r['time'], $r['art'], $r['number'], $r['patient'], $r['birthdate'] ?: null, ['card' => 'Karte', 'cash' => 'Bar', 'transfer' => 'Überweisung', '' => ''][$r['method']] ?? '',
                $r['status'], $r['invoice_cents'], $r['net_cents'], $r['vat_cents'], $r['paid_cents'], $r['storno'], $r['art'] === 'T2med' ? ($r['done_date'] ?: null) : null, ($r['rechnung_am'] ?? '') ?: null];
        }
        $columns = [['title' => 'Datum', 'type' => 'date', 'width' => 12], ['title' => 'Uhrzeit', 'width' => 8], ['title' => 'Art', 'width' => 8], ['title' => 'Rechnungsnummer', 'width' => 24], ['title' => 'Patient', 'width' => 28],
            ['title' => 'Geburtsdatum', 'type' => 'date', 'width' => 14], ['title' => 'Zahlungsart', 'width' => 14], ['title' => 'Status', 'width' => 18], ['title' => 'Rechnungsbetrag', 'type' => 'money', 'width' => 16], ['title' => 'davon Netto', 'type' => 'money', 'width' => 14], ['title' => 'davon MwSt.', 'type' => 'money', 'width' => 14],
            ['title' => 'Bezahlt (ohne Storno)', 'type' => 'money', 'width' => 20], ['title' => 'Stornonummer', 'width' => 22], ['title' => 'In T2med abgehakt am', 'type' => 'date', 'width' => 20], ['title' => 'Rechnungsdatum (eigene)', 'type' => 'date', 'width' => 22]];
        $x = new Xlsx(); $x->sheet('Vorgänge', $columns, $rows, true);
        return $x->build();
    }

    /** Offene T2med-Rechnung aus der Vorgänge-Liste einmalig per Post (Letterxpress) versenden; schon versandte (auch im Test) und bezahlte werden abgelehnt. */
    public function post(string $inboxId, Letterxpress $letter, InvoiceExport $export, callable $file, int $seit = 0): array {
        if (!preg_match('/^[a-f0-9]{32}$/D', $inboxId)) throw new Problem('Ungültige Rechnung.', 422);
        $row = $this->db->one('SELECT lxp_status FROM invoice_inbox WHERE id=? AND superseded_at IS NULL', [$inboxId]);
        if (!$row) throw new Problem('Diese Rechnung gibt es nicht (mehr). Bitte die Liste neu laden.', 404);
        if ($row['lxp_status'] !== '') throw new Problem('Diese Rechnung wurde schon an Letterxpress übergeben und wird nicht noch einmal verschickt.', 409);
        $sent = $letter->send($inboxId, false, false, $seit);
        if ($export->letterInvoices()) {
            $status = $file($inboxId);
            $sent['message'] .= $status['status'] === 'done' ? ' PDF in der Ablage gespeichert.' : ' PDF NICHT in der Ablage gespeichert: ' . $status['error'];
        }
        return $sent;
    }

    /** T2med-Rechnungen als „in T2med abgerechnet“ abhaken oder zurücknehmen. */
    public function markDone(array $ids, bool $done, ?array &$geaendert = null, string $wer = ''): int { return (new TaxExport($this->db, $this->config))->markT2medDone($ids, $done, $geaendert, $wer); }
}
