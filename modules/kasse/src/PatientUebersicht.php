<?php
declare(strict_types=1);

namespace PraxisherzKasse;

/**
 * Teil der Kasse an der Übersicht des Patienten (Praxis → Verzeichnis, PraxisherzKarte „uebersicht“): offene Rechnungen, Zahlungen und Stornos mit Betrag,
 * Datum und Zahlungsart – keine Leistungen. Zahlungen kennen Name, Geburtsdatum und oft die Patientennummer, Rechnungen aus dem Eingang nur Name und Geburtsdatum.
 */
final class PatientUebersicht {
    private const ART = ['card' => 'mit Karte', 'cash' => 'bar', 'transfer' => 'per Überweisung'];

    public function __construct(private Database $db, private Config $config) {}

    public function daten(array $patient, string $base): array {
        $offen = $verlauf = [];
        $eintrag = static fn(int $zeit, int $cent, string $text, string $stand, string $stufe, string $link): array => \PraxisherzKarte::eintrag($zeit, 'Rechnung ' . number_format($cent / 100, 2, ',', '.') . ' €',
            ['text' => $text, 'stand' => $stand, 'stufe' => $stufe, 'symbol' => 'rechnung', 'link' => $link, 'bereich' => 'Rechnungen']);
        // Liste „Vorgänge“ an genau diesem Tag
        $tag = fn(int $zeit): string => $base . '/vorgaenge?tag=' . (new \DateTimeImmutable('@' . $zeit))->setTimezone(new \DateTimeZone($this->config->get('app', 'timezone')))->format('Y-m-d');
        $frist = time() - $this->config->get('invoice_inbox', 'max_age_days', 14) * 86400;
        foreach ($this->rechnungen($patient) as $i) {
            $zeit = (int)$i['received_at'];
            $verschickt = $i['transfer_at'] !== null || $i['printed_at'] !== null || $i['lxp_status'] === 'sent' || in_array($i['mail_status'], ['sent', 'simulated'], true);
            if ($i['t2med_bezahlt'] !== null) $verlauf[] = $eintrag($zeit, (int)$i['amount_cents'], 'laut T2med', 'bezahlt', 'ok', $tag($zeit));
            elseif (!$verschickt && $zeit >= $frist) $offen[] = $eintrag($zeit, (int)$i['amount_cents'], 'aus T2med, ' . \PraxisherzKarte::wann($zeit), $i['parked_at'] !== null ? 'zurückgestellt' : 'noch offen', '', $base . '/?rechnung=' . $i['id']);
            else $verlauf[] = $eintrag($zeit, (int)$i['amount_cents'], $verschickt ? 'mitgegeben oder verschickt' : '', $verschickt ? 'Zahlung folgt' : 'hier nicht bezahlt', '', $tag($zeit));
        }
        foreach ($this->zahlungen($patient) as $p) {
            $zeit = (int)($p['paid_at'] ?? $p['issued_at'] ?? $p['created_at']);
            $art = self::ART[$p['payment_method']] ?? '';
            [$stand, $stufe] = $p['storno_at'] !== null ? ['storniert', 'warn'] : ($p['payment_status'] === 'transfer_open' ? ['Überweisung offen', ''] : ['bezahlt', 'ok']);
            $verlauf[] = $eintrag($zeit, (int)($p['corrected_cents'] ?? $p['amount_cents']), implode(' · ', array_filter([$p['t2med_invoice'] === null ? 'IGeL' : '', $stand === 'bezahlt' ? $art : ''])), $stand, $stufe, $tag($zeit));
        }
        usort($verlauf, static fn(array $a, array $b): int => $b['zeit'] <=> $a['zeit']);
        return ['offen' => $offen, 'verlauf' => $verlauf];
    }

    /** Unbezahlte T2med-Rechnungen aus dem Eingang, neueste zuerst. @return list<array> */
    private function rechnungen(array $patient): array {
        if ($patient['geburtsdatum'] === '' || !$this->config->get('invoice_inbox', 'enabled', false)) return [];
        $zeilen = $this->db->query("SELECT i.id, i.amount_cents, i.patient_name, i.patient_birthdate, i.received_at, i.printed_at, i.transfer_at, i.parked_at, i.lxp_status, i.mail_status, i.t2med_bezahlt FROM invoice_inbox i
            WHERE i.patient_birthdate = ? AND i.superseded_at IS NULL AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.t2med_invoice = i.invoice_number AND p.storno_at IS NULL AND p.payment_status IN (" . App::AKTIV_SQL . "))
            ORDER BY i.received_at DESC LIMIT 300", [$patient['geburtsdatum']])->fetchAll();
        return array_values(array_filter($zeilen, static fn(array $r): bool => \PraxisherzKarte::passt(['nummer' => ''] + $patient, ['nachname' => $r['patient_name'], 'geburtsdatum' => $r['patient_birthdate']])));
    }

    /** Zahlungen (auch stornierte), neueste zuerst; Probezahlungen nur im Testmodus. @return list<array> */
    private function zahlungen(array $patient): array {
        $test = $this->config->get('sumup', 'mode') === 'mock';
        $zeilen = $this->db->query("SELECT p.amount_cents, p.corrected_cents, p.created_at, p.issued_at, p.paid_at, p.payment_status, p.payment_method, p.storno_at, p.t2med_invoice, p.reader_id, p.invoice_json,
            v.patient_name, v.patient_birthdate, v.patient_nummer FROM visits v JOIN payments p ON p.visit_id = v.id
            WHERE (ltrim(v.patient_nummer, '0') = ? OR v.patient_birthdate = ?) AND (p.payment_status IN ('successful', 'transfer_open') OR p.storno_at IS NOT NULL)
            ORDER BY COALESCE(p.paid_at, p.issued_at, p.created_at) DESC LIMIT 300", [$patient['nummer'] ?: '-', $patient['geburtsdatum'] ?: '-'])->fetchAll();
        return array_values(array_filter($zeilen, static function (array $r) use ($patient, $test): bool {
            if (!$test && ($r['reader_id'] === 'mock-reader' || !empty(json_decode((string)$r['invoice_json'], true)['mock']))) return false;
            return \PraxisherzKarte::passt($patient, ['nummer' => (string)$r['patient_nummer'], 'nachname' => (string)$r['patient_name'], 'geburtsdatum' => (string)$r['patient_birthdate']]);
        }));
    }
}
