<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Buchhaltung: bezahlte Rechnungen als Buchungen für DATEV (Buchungsstapel im DATEV-Format, je Monat) und für Lexware Office.
 *
 * Ein Posten ist ein Zahlungseingang ('z:<Zahlung>', Datum = bezahlt am) oder die Gegenbuchung eines Stornos
 * ('s:<Storno>', Datum = Storno). Gebucht wird Geldkonto (Karte, Bar, Überweisung) an Erlöskonto je Steuersatz;
 * ein Storno mit Haben-Kennzeichen auf dieselben Konten. Offene Überweisungen kommen erst mit dem Zahlungseingang.
 * Jeder Posten geht genau einmal in einen DATEV-Stapel (später Kommendes als Nachtrag) und einmal an Lexware Office.
 * Patientennamen nur, wenn eingeschaltet; Testzahlungen nur im Testmodus und nie an Lexware Office.
 */
final class Buchhaltung {
    /** Vorschläge je Kontenrahmen (mit der Steuerkanzlei abstimmen); Erlöskonten mit Umsatzsteuer sind Automatikkonten. */
    public const VORGABEN = [
        'skr03' => ['karte' => '1360', 'bar' => '1000', 'ueberweisung' => '1200', 'frei' => '8100', 'ust19' => '8400', 'ust7' => '8300'],
        'skr04' => ['karte' => '1460', 'bar' => '1600', 'ueberweisung' => '1800', 'frei' => '4100', 'ust19' => '4400', 'ust7' => '4300'],
    ];
    private const MONATE = ['', 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
    /** Nach so vielen Fehlversuchen gilt eine Übertragung an Lexware Office als fehlgeschlagen (erneut senden von Hand). */
    public const VERSUCHE = 8;
    /** Lexware Office: Ausgang einer Übertragung unklar; wird nicht von selbst wiederholt (Stand „pruefen“). */
    private const UNKLAR = 'Ausgang unklar. Bitte in Lexware Office nachsehen, ob der Beleg schon angelegt ist.';

    /** $pdf: fn(string $posten): ?string liefert die Rechnung bzw. den Stornobeleg als PDF (App::buchhaltungPdf). */
    /** So lange nach der Zahlung bleibt die Rechnungs-PDF höchstens für die Buchhaltung liegen. */
    public const PDF_TAGE = 100;
    /** Hält die Buchhaltung bezahlte Rechnungen länger als die Frist des Eingangs (Export mit PDF eingeschaltet)? */
    public static function pdfHalten(Config $c): bool {
        $w = static fn(string $n): bool => $c->get('buchhaltung', $n, Settings::SCHEMA['buchhaltung']['fields'][$n]['default'] ?? '') === true;
        return $w('pdf') && ($w('datev') || $w('lexware'));
    }

    public function __construct(private Database $db, private Config $config, private ?\Closure $pdf = null) {}

    private function zone(): \DateTimeZone { return new \DateTimeZone($this->config->get('app', 'timezone')); }
    public function wert(string $name): mixed { return $this->config->get('buchhaltung', $name, Settings::SCHEMA['buchhaltung']['fields'][$name]['default'] ?? ''); }
    public function datev(): bool { return $this->wert('datev') === true; }
    public function lexware(): bool { return $this->wert('lexware') === true; }
    private function testmodus(): bool { return $this->config->get('sumup', 'mode') === 'mock'; }

    /** Eingaben der Einstellungen prüfen (vor dem Speichern, Werte wie gespeichert). */
    public static function pruefen(array $v): void {
        $berater = (string)($v['berater'] ?? ''); $mandant = (string)($v['mandant'] ?? '');
        if ($berater !== '' && (!preg_match('/^\d{4,7}$/D', $berater) || (int)$berater < 1001)) throw new Problem('Beraternummer: 4 bis 7 Ziffern (ab 1001).', 422);
        if ($mandant !== '' && (!preg_match('/^\d{1,5}$/D', $mandant) || (int)$mandant < 1)) throw new Problem('Mandantennummer: 1 bis 5 Ziffern.', 422);
        if (!empty($v['datev']) && ($berater === '' || $mandant === '')) throw new Problem('Für die DATEV-Datei bitte Berater- und Mandantennummer der Steuerkanzlei eintragen.', 422);
        $ordner = (string)($v['datev_ordner'] ?? '');
        if (!preg_match('#^[A-Za-z0-9 _.{}/-]{0,80}$#D', $ordner) || str_contains($ordner, '..')) throw new Problem('Unterordner: nur Buchstaben, Ziffern, Leerzeichen und / _ . - sowie {jahr}.', 422);
        $konten = self::kontenAus($v);
        foreach (['karte', 'bar', 'ueberweisung', 'frei', 'ust19', 'ust7'] as $k) {
            $eigen = (string)($v['konto_' . $k] ?? '');
            if ($eigen !== '' && !preg_match('/^\d{4,8}$/D', $eigen)) throw new Problem('Konten: nur 4 bis 8 Ziffern.', 422);
        }
        if (count(array_unique(array_map('strlen', $konten))) !== 1) throw new Problem('Alle Konten brauchen gleich viele Stellen (Sachkontenlänge), z. B. alle vierstellig.', 422);
        foreach (['lexware_frei', 'lexware_ust'] as $k) {
            $id = (string)($v[$k] ?? '');
            if ($id !== '' && !self::uuid($id)) throw new Problem('Kategorie von Lexware Office: bitte aus der Liste wählen.', 422);
        }
        if (!empty($v['lexware']) && (string)($v['lexware_key'] ?? '') === '') throw new Problem('Für Lexware Office bitte den API-Schlüssel eintragen.', 422);
        if (!empty($v['lexware']) && (string)($v['lexware_frei'] ?? '') === '') throw new Problem('Für Lexware Office bitte die Kategorie für Erlöse ohne Umsatzsteuer wählen („Kategorien laden“).', 422);
    }
    public static function uuid(string $id): bool { return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id); }

    private static function kontenAus(array $v): array {
        $rahmen = isset(self::VORGABEN[$v['kontenrahmen'] ?? '']) ? $v['kontenrahmen'] : 'skr03';
        $out = self::VORGABEN[$rahmen];
        foreach ($out as $k => $_) if ((string)($v['konto_' . $k] ?? '') !== '') $out[$k] = (string)$v['konto_' . $k];
        return $out;
    }
    /** Wirksame Konten (eigene Eingaben, sonst Vorschlag des Kontenrahmens). */
    public function konten(): array { return self::kontenAus((array)($this->config->values['buchhaltung'] ?? [])); }
    public function kontenrahmen(): string { return $this->wert('kontenrahmen') === 'skr04' ? 'skr04' : 'skr03'; }

    // ---- Merker in der Tabelle settings (ab wann automatisch) ---------------------------------------------------------

    public function merker(string $name): ?int {
        $row = $this->db->one('SELECT value FROM settings WHERE key=?', ['buchhaltung.' . $name]);
        return $row ? (int)$row['value'] : null;
    }
    private function merken(string $name, ?int $wert): void {
        if ($wert === null) { $this->db->query('DELETE FROM settings WHERE key=?', ['buchhaltung.' . $name]); return; }
        $this->db->query('INSERT INTO settings(key,value,updated_at) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=excluded.updated_at', ['buchhaltung.' . $name, (string)$wert, time()]);
    }
    /** Nach dem Speichern: Ab dem Einschalten gilt Automatik (DATEV ab diesem Monat, Lexware Office ab jetzt); Ausschalten vergisst den Beginn. */
    public function beginnMerken(int $jetzt): void {
        foreach (['datev' => $this->datev(), 'lexware' => $this->lexware()] as $name => $an) {
            if ($an && $this->merker($name . '_ab') === null) $this->merken($name . '_ab', $jetzt);
            if (!$an) $this->merken($name . '_ab', null);
        }
    }

    // ---- Posten -------------------------------------------------------------------------------------------------------

    private static function mock(array $p): bool {
        return $p['reader_id'] === 'mock-reader' || (!empty($p['invoice_json']) && !empty(json_decode((string)$p['invoice_json'], true)['mock'] ?? null));
    }
    private static function nummer(array $p): string { return (string)($p['t2med_invoice'] ?: ($p['doc_number'] ?: ($p['transaction_id'] ?: $p['reference']))); }

    /** Beträge je Steuersatz [[Cent, Satz]]; T2med-Rechnungen sind ohne Umsatzsteuer. */
    private static function zeilen(array $p, int $betrag): array {
        if ($p['t2med_invoice'] !== null) return [[$betrag, 0]];
        $invoice = $p['invoice_json'] ? json_decode((string)$p['invoice_json'], true) : null;
        $items = is_array($invoice['items'] ?? null) ? $invoice['items'] : (json_decode((string)$p['services_json'], true) ?: []);
        $zeilen = []; $summe = 0;
        foreach (Tax::totals(array_filter($items, 'is_array')) as $satz => $s) { $zeilen[$satz] = (int)$s['gross']; $summe += (int)$s['gross']; }
        // Abweichung (z. B. ältere Zahlung ohne Positionen): Rest ohne Umsatzsteuer, nie negativ.
        if ($summe !== $betrag) {
            $zeilen[0] = ($zeilen[0] ?? 0) + $betrag - $summe;
            if ($zeilen[0] < 0) $zeilen = [0 => $betrag];
        }
        $out = [];
        foreach ($zeilen as $satz => $c) if ($c > 0) $out[] = [$c, (int)$satz];
        return $out;
    }

    private function posten(array $p, ?array $s): array {
        $zeit = $s ? (int)$s['created_at'] : (int)$p['paid_at'];
        $betrag = $s ? (int)$s['amount_cents'] : (int)($p['corrected_cents'] ?? $p['amount_cents']);
        return ['key' => $s ? 's:' . $s['id'] : 'z:' . $p['id'], 'art' => $s ? 'storno' : 'zahlung', 'zeit' => $zeit,
            'monat' => (new \DateTimeImmutable('@' . $zeit))->setTimezone($this->zone())->format('Y-m'), 'datum' => (new \DateTimeImmutable('@' . $zeit))->setTimezone($this->zone())->format('Y-m-d'),
            'nummer' => $s ? (string)$s['number'] : self::nummer($p), 'bezug' => $s ? self::nummer($p) : '',
            'methode' => in_array($p['payment_method'] ?? 'card', ['cash', 'transfer'], true) ? $p['payment_method'] : 'card',
            't2med' => $p['t2med_invoice'] !== null, 'zeilen' => self::zeilen($p, $betrag), 'summe' => $betrag,
            'patient' => (string)($p['pname'] ?? ''), 'test' => self::mock($p), 'payment_id' => $p['id']];
    }

    /** Alle Posten mit Datum in [$von, $bis), nach Datum sortiert, Schlüssel = Posten. */
    public function liste(int $von, int $bis): array {
        $test = $this->testmodus(); $out = [];
        // Bezahlte Zahlungen; früher ohne Storno „ungültig“ gesetzte (alte Korrektur) zählen nicht.
        foreach ($this->db->query("SELECT p.*, v.patient_name AS pname FROM payments p JOIN visits v ON v.id=p.visit_id WHERE p.payment_status='successful' AND p.paid_at IS NOT NULL
            AND p.paid_at>=? AND p.paid_at<? AND NOT (p.voided_at IS NOT NULL AND p.storno_at IS NULL)", [$von, $bis])->fetchAll() as $p) {
            if (self::mock($p) && !$test) continue;
            $out['z:' . $p['id']] = $this->posten($p, null);
        }
        foreach ($this->db->query("SELECT s.id AS sid, s.number AS snumber, s.amount_cents AS samount, s.created_at AS sat, p.*, v.patient_name AS pname FROM stornos s JOIN payments p ON p.id=s.payment_id JOIN visits v ON v.id=p.visit_id
            WHERE s.created_at>=? AND s.created_at<? AND p.payment_status='successful' AND p.paid_at IS NOT NULL", [$von, $bis])->fetchAll() as $p) {
            if (self::mock($p) && !$test) continue;
            $out['s:' . $p['sid']] = $this->posten($p, ['id' => $p['sid'], 'number' => $p['snumber'], 'amount_cents' => $p['samount'], 'created_at' => $p['sat']]);
        }
        uasort($out, static fn($a, $b) => $a['zeit'] <=> $b['zeit'] ?: strcmp($a['key'], $b['key']));
        return $out;
    }

    /** Ein Posten nach Schlüssel (für Lexware Office und PDFs). */
    public function einzeln(string $key): ?array {
        if (!preg_match('/^([zs]):([a-f0-9]{32})$/D', $key, $m)) return null;
        if ($m[1] === 'z') {
            $p = $this->db->one("SELECT p.*, v.patient_name AS pname FROM payments p JOIN visits v ON v.id=p.visit_id WHERE p.id=? AND p.payment_status='successful' AND p.paid_at IS NOT NULL", [$m[2]]);
            return $p ? $this->posten($p, null) : null;
        }
        $p = $this->db->one("SELECT s.id AS sid, s.number AS snumber, s.amount_cents AS samount, s.created_at AS sat, p.*, v.patient_name AS pname FROM stornos s JOIN payments p ON p.id=s.payment_id JOIN visits v ON v.id=p.visit_id WHERE s.id=? AND p.paid_at IS NOT NULL", [$m[2]]);
        return $p ? $this->posten($p, ['id' => $p['sid'], 'number' => $p['snumber'], 'amount_cents' => $p['samount'], 'created_at' => $p['sat']]) : null;
    }

    /** Erster Tag des Monats „JJJJ-MM“ als [von, bis]. */
    public function zeitraum(string $monat): array {
        if (!preg_match('/^(\d{4})-(\d{2})$/D', $monat, $m) || (int)$m[2] < 1 || (int)$m[2] > 12 || (int)$m[1] < 2000 || (int)$m[1] > 2100) throw new Problem('Ungültiger Monat.', 422);
        $von = new \DateTimeImmutable($monat . '-01 00:00:00', $this->zone());
        return [$von->getTimestamp(), $von->modify('+1 month')->getTimestamp()];
    }

    /** Text der Buchung (höchstens 60 Zeichen); Patientenname nur, wenn eingeschaltet. */
    public function text(array $posten): string {
        $weg = ['card' => 'Karte', 'cash' => 'Bar', 'transfer' => 'Überweisung'][$posten['methode']];
        $text = $posten['art'] === 'storno' ? 'Storno ' . $posten['bezug'] : ($posten['t2med'] ? 'Privatliquidation' : 'IGeL') . ' ' . $weg;
        if ($posten['test']) $text = 'TEST ' . $text;
        if ($this->wert('namen') === true && $posten['patient'] !== '') $text .= ' ' . $posten['patient'];
        return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f";]+/u', ' ', $text)), 0, 60);
    }

    public function erloeskonto(int $satz): string {
        $k = $this->konten();
        return match ($satz) { 0 => $k['frei'], 1900 => $k['ust19'], 700 => $k['ust7'],
            default => throw new Problem('Für den Steuersatz ' . Tax::percent($satz) . ' gibt es kein Erlöskonto. Bitte die Steuerkanzlei fragen.', 409) };
    }

    // ---- DATEV-Format ---------------------------------------------------------------------------------------------

    /** Spalten des Buchungsstapels (DATEV-Format, Formatversion 13). */
    private const SPALTEN = ['Umsatz (ohne Soll/Haben-Kz)', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs', 'Basis-Umsatz', 'WKZ Basis-Umsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum',
        'Belegfeld 1', 'Belegfeld 2', 'Skonto', 'Buchungstext', 'Postensperre', 'Diverse Adressnummer', 'Geschäftspartnerbank', 'Sachverhalt', 'Zinssperre', 'Beleglink',
        'Beleginfo - Art 1', 'Beleginfo - Inhalt 1', 'Beleginfo - Art 2', 'Beleginfo - Inhalt 2', 'Beleginfo - Art 3', 'Beleginfo - Inhalt 3', 'Beleginfo - Art 4', 'Beleginfo - Inhalt 4',
        'Beleginfo - Art 5', 'Beleginfo - Inhalt 5', 'Beleginfo - Art 6', 'Beleginfo - Inhalt 6', 'Beleginfo - Art 7', 'Beleginfo - Inhalt 7', 'Beleginfo - Art 8', 'Beleginfo - Inhalt 8',
        'KOST1 - Kostenstelle', 'KOST2 - Kostenstelle', 'Kost-Menge', 'EU-Land u. UStID (Bestimmung)', 'EU-Steuersatz (Bestimmung)', 'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L',
        'BU 49 Hauptfunktionstyp', 'BU 49 Hauptfunktionsnummer', 'BU 49 Funktionsergänzung',
        // 48–87: Zusatzinformation – Art/Inhalt 1–20 (unten ergänzt)
        'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr', 'Zugeordnete Fälligkeit', 'Skontotyp', 'Auftragsnummer', 'Buchungstyp', 'USt-Schlüssel (Anzahlungen)',
        'EU-Land (Anzahlungen)', 'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)', 'Erlöskonto (Anzahlungen)', 'Herkunft-Kz', 'Buchungs GUID', 'KOST-Datum', 'SEPA-Mandatsreferenz',
        'Skontosperre', 'Gesellschaftername', 'Beteiligtennummer', 'Identifikationsnummer', 'Zeichnernummer', 'Postensperre bis', 'Bezeichnung SoBil-Sachverhalt', 'Kennzeichen SoBil-Buchung',
        'Festschreibung', 'Leistungsdatum', 'Datum Zuord. Steuerperiode', 'Fälligkeit', 'Generalumkehr (GU)', 'Steuersatz', 'Land', 'Abrechnungsreferenz', 'BVV-Position',
        'EU-Land u. UStID (Ursprung)', 'EU-Steuersatz (Ursprung)', 'Abw. Skontokonto'];

    public static function spalten(): array {
        $zusatz = [];
        for ($i = 1; $i <= 20; $i++) array_push($zusatz, 'Zusatzinformation - Art ' . $i, 'Zusatzinformation- Inhalt ' . $i);
        return [...array_slice(self::SPALTEN, 0, 47), ...$zusatz, ...array_slice(self::SPALTEN, 47)];
    }

    private static function q(string $s): string { return '"' . str_replace('"', '""', $s) . '"'; }
    private static function betrag(int $cent): string { return number_format($cent / 100, 2, ',', ''); }
    /** Belegfeld 1: höchstens 36 Zeichen, nur Buchstaben, Ziffern und $ & % * + - / */
    private static function belegfeld(string $s): string { return substr((string)preg_replace('#[^A-Za-z0-9$&%*+/-]#', '-', $s), 0, 36); }

    /** Buchungsstapel als CSV (Windows-1252, Semikolon, CRLF) für die Posten eines Monats. */
    public function csv(array $posten, string $monat, int $jetzt): string {
        [$von, $bis] = $this->zeitraum($monat);
        $zone = $this->zone();
        $d = static fn(int $t, string $f): string => (new \DateTimeImmutable('@' . $t))->setTimezone($zone)->format($f);
        $konten = $this->konten();
        $erzeugt = (new \DateTimeImmutable('@' . $jetzt))->setTimezone($zone);
        $kopf = ['"EXTF"', '700', '21', '"Buchungsstapel"', '13', $erzeugt->format('YmdHis') . '000', '', '"RE"', self::q('Praxisherz Kasse'), '""',
            (string)(int)$this->wert('berater'), (string)(int)$this->wert('mandant'), $d($von, 'Y') . '0101', (string)strlen($konten['frei']), $d($von, 'Ymd'), $d($bis - 1, 'Ymd'),
            self::q(($this->testmodus() ? 'TEST ' : '') . 'Kasse ' . $monat), '""', '1', '0', '0', '"EUR"', '', '""', '', '', self::q(substr($this->kontenrahmen(), 3)), '', '', '""', '""'];
        $zeilen = [implode(';', $kopf), implode(';', self::spalten())];
        $leer = count(self::spalten());
        foreach ($posten as $p) {
            $geld = $konten[['card' => 'karte', 'cash' => 'bar', 'transfer' => 'ueberweisung'][$p['methode']]];
            foreach ($p['zeilen'] as [$cent, $satz]) {
                $f = array_fill(0, $leer, '');
                $f[0] = self::betrag($cent); $f[1] = self::q($p['art'] === 'storno' ? 'H' : 'S'); $f[2] = self::q('EUR');
                $f[6] = $geld; $f[7] = $this->erloeskonto($satz); $f[8] = '""';
                $f[9] = $d($p['zeit'], 'dm'); $f[10] = self::q(self::belegfeld($p['nummer'])); $f[11] = self::q($p['art'] === 'storno' ? self::belegfeld($p['bezug']) : '');
                $f[13] = self::q($this->text($p));
                $zeilen[] = implode(';', $f);
            }
        }
        return (string)mb_convert_encoding(implode("\r\n", $zeilen) . "\r\n", 'Windows-1252', 'UTF-8');
    }

    // ---- Stapel ----------------------------------------------------------------------------------------------------

    /** Noch in keinem DATEV-Stapel enthaltene Posten eines Monats. */
    public function offen(string $monat): array {
        [$von, $bis] = $this->zeitraum($monat);
        $drin = array_flip(array_column($this->db->query('SELECT posten FROM buch_datev WHERE monat=?', [$monat])->fetchAll(), 'posten'));
        return array_filter($this->liste($von, $bis), static fn($p) => !isset($drin[$p['key']]));
    }

    /** Neuen Stapel aus den offenen Posten des Monats; null, wenn nichts offen ist. Legt ihn bei gewähltem Ziel im Netzwerkspeicher ab. */
    public function stapelErzeugen(string $monat, string $art, int $jetzt): ?array {
        $stapel = $this->db->locked('buchhaltung-' . $monat, fn() => $this->db->transaction(function () use ($monat, $art, $jetzt): ?array {
            $posten = $this->offen($monat);
            if (!$posten) return null;
            $csv = $this->csv($posten, $monat, $jetzt);
            $summe = array_sum(array_map(static fn($p) => $p['art'] === 'storno' ? -$p['summe'] : $p['summe'], $posten));
            $this->db->query('INSERT INTO buch_stapel(monat,erstellt,art,anzahl,summe_cents,csv) VALUES(?,?,?,?,?,?)', [$monat, $jetzt, $art === 'auto' ? 'auto' : 'hand', count($posten), $summe, $csv]);
            $id = (int)$this->db->pdo->lastInsertId();
            foreach ($posten as $p) $this->db->query('INSERT INTO buch_datev(posten,stapel,monat) VALUES(?,?,?)', [$p['key'], $id, $monat]);
            return ['id' => $id, 'anzahl' => count($posten), 'summe' => $summe];
        }));
        if ($stapel && (string)$this->wert('datev_ziel') !== '') $this->ablegen($stapel['id']);
        return $stapel;
    }

    public function stapel(int $id): array {
        return $this->db->one('SELECT * FROM buch_stapel WHERE id=?', [$id]) ?? throw new Problem('Diese DATEV-Datei gibt es nicht.', 404);
    }

    /** Dateiname und Inhalt des ZIP: Buchungsstapel und (wenn eingeschaltet) die Belege als PDF. */
    public function zip(int $id): array {
        $s = $this->stapel($id);
        $test = $this->testmodus() ? 'TEST_' : '';
        $dateien = [$test . 'EXTF_Buchungsstapel_' . $s['monat'] . '_' . $id . '.csv' => (string)$s['csv']];
        $fehlend = [];
        if ($this->wert('pdf') === true && $this->pdf) {
            foreach ($this->db->query('SELECT posten FROM buch_datev WHERE stapel=? ORDER BY rowid', [$id])->fetchAll() as $r) {
                $p = $this->einzeln($r['posten']);
                if (!$p) continue;
                $pdf = ($this->pdf)($r['posten']);
                $name = 'Belege/' . self::belegfeld($p['nummer']) . '.pdf';
                if (is_string($pdf) && str_starts_with($pdf, '%PDF-')) $dateien[$name] = $pdf; else $fehlend[] = $p['nummer'];
            }
            if ($fehlend) $dateien['Belege/fehlende-Belege.txt'] = "Für diese Nummern lag kein PDF mehr vor (z. B. Rechnung aus T2med schon gelöscht):\r\n" . implode("\r\n", $fehlend) . "\r\n";
        }
        return ['name' => $test . 'DATEV_' . $s['monat'] . '_' . $id . '.zip', 'daten' => Zip::bauen($dateien), 'fehlend' => $fehlend];
    }

    /** ZIP an den Netzwerkspeicher geben (Basis überträgt); Ergebnis am Stapel vermerken. */
    public function ablegen(int $id): bool {
        $s = $this->stapel($id);
        $ziel = (string)$this->wert('datev_ziel');
        try {
            if ($ziel === '' || !isset(Suite::targets()[$ziel])) throw new \RuntimeException('Kein gültiges Ziel im Netzwerkspeicher gewählt.');
            $zip = $this->zip($id);
            $ordner = trim(str_replace('{jahr}', substr($s['monat'], 0, 4), (string)$this->wert('datev_ordner')), '/');
            Suite::modul()->ablegen($ziel, $zip['daten'], $zip['name'], $ordner);
            $this->db->query("UPDATE buch_stapel SET ablage='ok', ablage_text=? WHERE id=?", [($ordner !== '' ? $ordner . '/' : '') . $zip['name'], $id]);
            return true;
        } catch (\RuntimeException $e) {
            error_log('praxisherz-kasse: DATEV-Ablage: ' . $e->getMessage());
            $this->db->query("UPDATE buch_stapel SET ablage='fehler', ablage_text=? WHERE id=?", [mb_substr($e->getMessage(), 0, 200), $id]);
            return false;
        }
    }

    // ---- Monatskacheln -------------------------------------------------------------------------------------------

    /** Zustand je Monat des Jahres bis zum aktuellen Monat (neuester zuletzt). */
    public function monate(int $jahr, int $jetzt): array {
        $zone = $this->zone();
        $start = new \DateTimeImmutable($jahr . '-01-01 00:00:00', $zone);
        $alle = $this->liste($start->getTimestamp(), $start->modify('+1 year')->getTimestamp());
        $jetztMonat = (new \DateTimeImmutable('@' . $jetzt))->setTimezone($zone)->format('Y-m');
        $datev = []; foreach ($this->db->query('SELECT posten,monat FROM buch_datev WHERE monat LIKE ?', [$jahr . '-%'])->fetchAll() as $r) $datev[$r['posten']] = true;
        $lex = []; foreach ($this->db->query('SELECT posten,status,fehler FROM buch_lexware WHERE monat LIKE ?', [$jahr . '-%'])->fetchAll() as $r) $lex[$r['posten']] = $r;
        $stapel = [];
        foreach ($this->db->query('SELECT id,monat,erstellt,art,anzahl,summe_cents,ablage,ablage_text FROM buch_stapel WHERE monat LIKE ? ORDER BY id', [$jahr . '-%'])->fetchAll() as $s) $stapel[$s['monat']][] = $s;
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $monat = sprintf('%04d-%02d', $jahr, $m);
            if ($monat > $jetztMonat) break;
            $posten = array_filter($alle, static fn($p) => $p['monat'] === $monat);
            $offen = count(array_filter($posten, static fn($p) => !isset($datev[$p['key']])));
            $hat = !empty($stapel[$monat]);
            $zustand = !$posten ? 'leer' : ($offen === 0 ? 'uebertragen' : ($monat === $jetztMonat ? 'laeuft' : ($hat ? 'nachtrag' : 'bereit')));
            $l = ['ok' => 0, 'offen' => 0, 'fehler' => 0, 'pruefen' => 0, 'text' => '', 'unklar' => []];
            foreach ($posten as $p) if (isset($lex[$p['key']])) {
                $r = $lex[$p['key']]; $l[in_array($r['status'], ['ok', 'fehler', 'pruefen'], true) ? $r['status'] : 'offen']++;
                if ($r['status'] === 'fehler' && $l['text'] === '') $l['text'] = $r['fehler'];
                // Unklare Übertragungen einzeln (ohne Patientennamen): Belegnummer, Datum und Betrag zum Nachsehen in Lexware Office.
                if ($r['status'] === 'pruefen') $l['unklar'][] = ['posten' => $p['key'], 'nummer' => $p['nummer'], 'datum' => $p['datum'], 'summe' => $p['summe'], 'storno' => $p['art'] === 'storno', 'text' => $r['fehler']];
            }
            $out[] = ['monat' => $monat, 'label' => self::MONATE[$m] . ' ' . $jahr, 'anzahl' => count($posten),
                'summe' => array_sum(array_map(static fn($p) => $p['art'] === 'storno' ? -$p['summe'] : $p['summe'], $posten)),
                'offen' => $offen, 'zustand' => $zustand, 'stapel' => array_map(static fn($s) => ['id' => (int)$s['id'], 'erstellt' => (int)$s['erstellt'], 'art' => $s['art'],
                    'anzahl' => (int)$s['anzahl'], 'summe' => (int)$s['summe_cents'], 'ablage' => $s['ablage'], 'ablage_text' => $s['ablage_text']], $stapel[$monat] ?? []),
                'lexware' => $l];
        }
        return $out;
    }

    /** Jahre mit Zahlungen (für die Auswahl), neuestes zuerst. */
    public function jahre(int $jetzt): array {
        $zone = $this->zone();
        $jahr = (int)(new \DateTimeImmutable('@' . $jetzt))->setTimezone($zone)->format('Y');
        $erste = $this->db->one("SELECT MIN(paid_at) AS t FROM payments WHERE payment_status='successful' AND paid_at IS NOT NULL")['t'] ?? null;
        $von = $erste ? (int)(new \DateTimeImmutable('@' . $erste))->setTimezone($zone)->format('Y') : $jahr;
        return range($jahr, max(min($von, $jahr), $jahr - 10));
    }

    /** Vorgänge-Liste: Stand je Zahlung (DATEV-Stapel und Lexware Office). */
    public function stand(array $zahlungen): array {
        if (!$zahlungen) return [];
        $keys = array_map(static fn($id) => 'z:' . $id, $zahlungen);
        $marks = implode(',', array_fill(0, count($keys), '?'));
        $out = [];
        foreach ($this->db->query("SELECT posten FROM buch_datev WHERE posten IN ($marks)", $keys)->fetchAll() as $r) $out[substr($r['posten'], 2)]['datev'] = true;
        foreach ($this->db->query("SELECT posten,status FROM buch_lexware WHERE posten IN ($marks)", $keys)->fetchAll() as $r) $out[substr($r['posten'], 2)]['lexware'] = $r['status'];
        return $out;
    }

    /** Hinweise für Admins (Seitenleiste der Basis): fehlgeschlagene Übertragungen. */
    public function hinweise(string $base): array {
        $out = [];
        $pruefen = (int)($this->db->one("SELECT COUNT(*) AS n FROM buch_lexware WHERE status='pruefen'")['n'] ?? 0);
        if ($pruefen) $out[] = ['titel' => $pruefen . ($pruefen === 1 ? ' Buchung' : ' Buchungen') . ' bitte in Lexware Office prüfen', 'text' => 'Ausgang der Übertragung unklar. Kasse → Einstellungen → Buchhaltung',
            'marke' => 'Buchhaltung', 'stufe' => 'err', 'zahl' => $pruefen, 'link' => $base . '/einstellungen#s-buchhaltung'];
        $fehler = (int)($this->db->one("SELECT COUNT(*) AS n FROM buch_lexware WHERE status='fehler'")['n'] ?? 0);
        if ($fehler) $out[] = ['titel' => $fehler . ($fehler === 1 ? ' Buchung' : ' Buchungen') . ' nicht an Lexware Office übertragen', 'text' => 'Kasse → Einstellungen → Buchhaltung', 'marke' => 'Buchhaltung', 'stufe' => 'err', 'zahl' => $fehler, 'link' => $base . '/einstellungen#s-buchhaltung'];
        $ablage = (int)($this->db->one("SELECT COUNT(*) AS n FROM buch_stapel WHERE ablage='fehler'")['n'] ?? 0);
        if ($ablage) $out[] = ['titel' => 'DATEV-Datei nicht abgelegt', 'text' => 'Netzwerkspeicher prüfen; die Datei liegt zum Herunterladen bereit.', 'marke' => 'Buchhaltung', 'stufe' => 'warn', 'zahl' => $ablage, 'link' => $base . '/einstellungen#s-buchhaltung'];
        return $out;
    }

    /** Ob die Original-PDF einer T2med-Rechnung noch für die Buchhaltung gebraucht wird (höchstens PDF_TAGE). */
    public function pdfGebraucht(string $inboxId, int $jetzt): bool {
        if (!self::pdfHalten($this->config)) return false;
        foreach ($this->db->query("SELECT id,paid_at FROM payments WHERE inbox_id=? AND payment_status='successful' AND paid_at>?", [$inboxId, $jetzt - self::PDF_TAGE * 86400])->fetchAll() as $p) {
            $key = 'z:' . $p['id'];
            if ($this->datev() && !$this->db->one('SELECT 1 FROM buch_datev WHERE posten=?', [$key])) return true;
            $ab = $this->merker('lexware_ab');
            if ($this->lexware() && $ab !== null && (int)$p['paid_at'] >= $ab && !$this->db->one("SELECT 1 FROM buch_lexware WHERE posten=? AND status IN ('ok','fehler')", [$key])) return true;
        }
        return false;
    }

    // ---- Automatik (Dienst praxisherz-kasse-zahlungen, jede Minute nach dem Abgleich der Zahlungen) -------------------------------------------------

    /** DATEV: am Monatsanfang den Vormonat (ab dem Monat des Einschaltens) und Nachträge; Lexware Office: neue Posten senden. */
    public function lauf(int $jetzt, ?Lexware $api = null, int $max = 30, int $sekunden = 240): array {
        $zeilen = [];
        $bis = microtime(true) + $sekunden;
        if ($this->datev()) {
            $ab = $this->merker('datev_ab') ?? $jetzt;
            if ($this->merker('datev_ab') === null) $this->merken('datev_ab', $jetzt);
            $zone = $this->zone();
            $diesen = (new \DateTimeImmutable('@' . $jetzt))->setTimezone($zone)->format('Y-m');
            $abMonat = (new \DateTimeImmutable('@' . $ab))->setTimezone($zone)->format('Y-m');
            $erster = (string)($this->db->one('SELECT MIN(monat) AS m FROM buch_stapel')['m'] ?? $abMonat);
            $monat = new \DateTimeImmutable(min($abMonat, $erster ?: $abMonat) . '-01 00:00:00', $zone);
            for ($i = 0; $i < 36 && $monat->format('Y-m') < $diesen; $i++, $monat = $monat->modify('+1 month')) {
                $m = $monat->format('Y-m');
                $hat = (bool)$this->db->one('SELECT 1 FROM buch_stapel WHERE monat=?', [$m]);
                if ($m < $abMonat && !$hat) continue;
                $s = $this->stapelErzeugen($m, 'auto', $jetzt);
                if ($s) $zeilen[] = 'DATEV ' . $m . ': ' . $s['anzahl'] . ' Buchungen' . ($hat ? ' (Nachtrag)' : '');
            }
            // Fehlgeschlagene Ablage einmal je Lauf erneut versuchen.
            $f = $this->db->one("SELECT id FROM buch_stapel WHERE ablage='fehler' ORDER BY id LIMIT 1");
            if ($f && (string)$this->wert('datev_ziel') !== '' && $this->ablegen((int)$f['id'])) $zeilen[] = 'DATEV-Datei ' . $f['id'] . ' nachträglich abgelegt';
        }
        if ($this->lexware() && $api) {
            $ab = $this->merker('lexware_ab');
            if ($ab === null) { $this->merken('lexware_ab', $jetzt); $ab = $jetzt; }
            // Ein Lauf brach mitten im Senden ab (der Dienst läuft nie doppelt): Ob der Beleg ankam, ist offen.
            $this->db->query("UPDATE buch_lexware SET status='pruefen', fehler=?, versuche=versuche+1 WHERE status='sendet'", ['Übertragung abgebrochen. ' . self::UNKLAR]);
            foreach ($this->liste($ab, $jetzt + 1) as $p) {
                if ($p['test']) continue;   // Testzahlungen nie in die echte Buchhaltung
                $this->db->query('INSERT OR IGNORE INTO buch_lexware(posten,monat) VALUES(?,?)', [$p['key'], $p['monat']]);
            }
            $n = 0;
            foreach ($this->db->query("SELECT * FROM buch_lexware WHERE status='offen' AND naechster<=? ORDER BY rowid LIMIT " . (int)$max, [$jetzt])->fetchAll() as $r) {
                if ($n && microtime(true) >= $bis) break;      // der Rest folgt im nächsten Lauf
                if ($n++) $api->pause();
                $zeilen[] = $this->lexwareSenden($r, $api, $jetzt);
            }
        }
        return $zeilen;
    }

    /**
     * Lexware Office: nachgetragenen Geldeingang (App::geldeingang) gleich einreihen. lauf() sucht nur Zahlungen ab dem Einschalten; läge der Eingangstag
     * davor, käme die Buchung nie an, obwohl sie erst jetzt entsteht.
     */
    public function einreihen(string $zahlung): void {
        $p = $this->lexware() ? $this->einzeln('z:' . $zahlung) : null;
        if ($p && !$p['test']) $this->db->query('INSERT OR IGNORE INTO buch_lexware(posten,monat) VALUES(?,?)', [$p['key'], $p['monat']]);
    }

    /** DATEV: Was mit einer Buchung in einem schon abgelaufenen Monat geschieht (Satz für die Meldung); '' = nichts Besonderes. */
    public function nachtragText(string $monat, int $jetzt): string {
        if (!$this->datev() || $monat >= (new \DateTimeImmutable('@' . $jetzt))->setTimezone($this->zone())->format('Y-m')) return '';
        $name = self::MONATE[(int)substr($monat, 5, 2)] . ' ' . substr($monat, 0, 4);
        if ($this->db->one('SELECT 1 FROM buch_stapel WHERE monat=?', [$monat])) return 'Die Buchung kommt als Nachtrag in eine weitere DATEV-Datei für ' . $name . '.';
        $ab = $this->merker('datev_ab') ?? $jetzt;
        return $monat < (new \DateTimeImmutable('@' . $ab))->setTimezone($this->zone())->format('Y-m') ? 'Für ' . $name . ' erstellt die Kasse keine DATEV-Datei von selbst (Einstellungen → Buchhaltung).' : '';
    }

    private function lexwareSenden(array $r, Lexware $api, int $jetzt): string {
        $p = $this->einzeln($r['posten']);
        if (!$p) { $this->db->query("UPDATE buch_lexware SET status='fehler', fehler='Zahlung nicht mehr vorhanden.' WHERE posten=?", [$r['posten']]); return 'Lexware: Posten fehlt'; }
        try {
            $pdf = $this->wert('pdf') === true && $this->pdf ? ($this->pdf)($p['key']) : null;
            // Vor dem Senden vermerken: Bricht der Lauf danach ab, wird der Posten nicht noch einmal gesendet, sondern zum Prüfen vorgelegt.
            $this->db->query("UPDATE buch_lexware SET status='sendet' WHERE posten=?", [$r['posten']]);
            $ergebnis = $api->beleg($p, $this->text($p), ['frei' => (string)$this->wert('lexware_frei'), 'ust' => (string)$this->wert('lexware_ust')], is_string($pdf) && str_starts_with($pdf, '%PDF-') ? $pdf : null);
            $this->db->query("UPDATE buch_lexware SET status='ok', extern_id=?, fehler=?, gesendet=?, versuche=versuche+1 WHERE posten=?", [$ergebnis['id'], $ergebnis['hinweis'], $jetzt, $r['posten']]);
            return 'Lexware: ' . $p['nummer'] . ' übertragen';
        } catch (LexwareFehler $e) {
            $versuche = (int)$r['versuche'] + 1;
            if ($e->unklar) {
                // Kann angekommen sein: nie von selbst wiederholen (sonst womöglich doppelter Beleg), sondern nachsehen lassen.
                $this->db->query("UPDATE buch_lexware SET status='pruefen', fehler=?, versuche=? WHERE posten=?", [mb_substr($e->getMessage() . ' ' . self::UNKLAR, 0, 300), $versuche, $r['posten']]);
                return 'Lexware: ' . $p['nummer'] . ' unklar, bitte in Lexware Office prüfen: ' . $e->getMessage();
            }
            $endgueltig = !$e->wiederholen || $versuche >= self::VERSUCHE;
            $this->db->query('UPDATE buch_lexware SET status=?, fehler=?, versuche=?, naechster=? WHERE posten=?',
                [$endgueltig ? 'fehler' : 'offen', mb_substr($e->getMessage(), 0, 300), $versuche, $jetzt + min(6 * 3600, 60 * 2 ** $versuche), $r['posten']]);
            return 'Lexware: ' . $p['nummer'] . ' ' . ($endgueltig ? 'fehlgeschlagen' : 'später erneut') . ': ' . $e->getMessage();
        }
    }

    /**
     * Unklare Übertragung nach dem Nachsehen in Lexware Office erledigen: $vorhanden = der Beleg ist dort (gilt als übertragen),
     * sonst wird der Posten neu eingereiht. Nur für Posten im Stand „pruefen“.
     */
    public function unklarErledigen(string $posten, bool $vorhanden, int $jetzt): bool {
        if ($vorhanden) {
            return $this->db->query("UPDATE buch_lexware SET status='ok', fehler='Nach Prüfung von Hand bestätigt: Beleg in Lexware Office vorhanden.', gesendet=? WHERE posten=? AND status='pruefen'", [$jetzt, $posten])->rowCount() === 1;
        }
        return $this->db->query("UPDATE buch_lexware SET status='offen', versuche=0, naechster=0, fehler='' WHERE posten=? AND status='pruefen'", [$posten])->rowCount() === 1;
    }

    /** Fehlgeschlagene Übertragungen eines Monats (oder aller, $monat = '') erneut einreihen. */
    public function erneutSenden(string $monat): int {
        if ($monat !== '') $this->zeitraum($monat);
        return $this->db->query("UPDATE buch_lexware SET status='offen', versuche=0, naechster=0, fehler='' WHERE status='fehler'" . ($monat !== '' ? ' AND monat=?' : ''), $monat !== '' ? [$monat] : [])->rowCount();
    }
}
