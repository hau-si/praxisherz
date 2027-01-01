<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Löschfristen der Kasse (fristen.json, eingestellt nur unter Einrichtung → Übersichten). null heißt überall: nichts löschen; das gilt auch, wenn die Angaben der Basis fehlen.
 * Wie lange offene Rechnungen angeboten werden (invoice_inbox.max_age_days), bleibt eine Einstellung der Kasse; kürzer als das wird keine Rechnung aufgehoben.
 */
final class Aufbewahrung {
    private static function fristen(): ?\PraxisherzFristen { try { return Suite::modul()->fristen(); } catch (\Throwable) { return null; } }

    private static function anbieten(Config $c): int { return (int)$c->get('invoice_inbox', 'max_age_days', 14); }

    /** Zeitpunkt, vor dem gelöscht wird, oder null = nichts löschen. Rechnungen aus dem Eingang nur über rechnungen(). */
    public static function grenze(string $name, ?int $jetzt = null): ?int { return self::fristen()?->grenze($name, null, $jetzt); }

    /** Dasselbe als Tag JJJJ-MM-TT */
    public static function tag(string $name, ?int $jetzt = null): ?string { return self::fristen()?->tag($name, null, $jetzt); }

    /** Rechnungen aus dem Eingang samt PDF. Ohne Wert der Basis gilt wie früher die Zahl der Tage, die sie angeboten werden. */
    public static function rechnungen(Config $c, ?int $jetzt = null): ?int {
        $jetzt ??= time();
        $grenze = self::fristen()?->grenze('rechnungen', self::anbieten($c), $jetzt);
        return $grenze === null ? null : min($grenze, $jetzt - self::anbieten($c) * 86400);
    }

    /** Was für die Rechnungen gilt, in Worten: „14 Tage“ oder „unbegrenzt“ */
    public static function rechnungenText(Config $c, bool $nach = false): string {
        $f = self::fristen();
        $tage = $f === null ? self::anbieten($c) : $f->wert('rechnungen', self::anbieten($c));
        return $f === null || ($tage !== null && $tage < self::anbieten($c)) ? \PraxisherzFristen::dauer(self::anbieten($c), 'tage', $nach) : \PraxisherzFristen::dauer($tage, 'tage', $nach);
    }

    /** „sie wird nach 7 Tagen gelöscht“ für nicht erkannte Rechnungen, '' ohne Löschfrist */
    public static function nichtErkannt(): string {
        $f = self::fristen();
        return $f === null || $f->wert('nicht_erkannt') === null ? '' : 'nach ' . $f->text('nicht_erkannt', null, true) . ' wird sie gelöscht';
    }

    // ---- Zeilen für die Übersicht der Basis ---------------------------------------------------------------------------

    /** @return list<array<string,mixed>> */
    public static function auskunft(Config $c): array {
        $f = Suite::modul()->fristen();
        $buch = Buchhaltung::pdfHalten($c);
        $db = null;
        $sql = static function (string $sql) use (&$db, $c): array {
            if (!is_file($c->get('app', 'state_dir') . '/payments.sqlite')) throw new \RuntimeException('keine Datenbank');
            $db ??= new Database($c->get('app', 'state_dir'));
            return array_map('array_values', $db->query($sql)->fetchAll());
        };
        // Bezahlte Rechnungen zählen zur Buchhaltung, solange sie ihre PDF braucht, sonst alle zum Eingang: nie in beiden
        $bezahlt = "SELECT inbox_id, MAX(paid_at) AS am FROM payments WHERE inbox_id IS NOT NULL AND payment_status='successful' GROUP BY inbox_id";
        $pdf = static function (array $zeilen) use (&$db): \Generator { foreach ($zeilen as [$id, $zeit, $hat]) yield [(int)$zeit, 500 + ($hat ? (int)@filesize(RechnungPdf::datei($db, (string)$id)) : 0)]; };
        $rechnung = $f->auskunft('rechnungen', self::anbieten($c), static fn(): \Generator => $pdf($sql("SELECT i.id, i.received_at, i.pdf IS NOT NULL FROM invoice_inbox i LEFT JOIN ($bezahlt) p ON p.inbox_id=i.id WHERE "
            . ($buch ? 'p.inbox_id IS NULL' : '(p.inbox_id IS NULL OR i.pdf IS NOT NULL)'))), $buch ? 'Übrige Rechnungen im Eingang (PDF)' : null);
        if ($rechnung['nach'] !== '') $rechnung['nach'] = self::rechnungenText($c, true);
        return [
            ...($buch ? [$f->auskunft('buchhaltung_pdf', null, static fn(): \Generator => $pdf($sql("SELECT i.id, p.am, 1 FROM invoice_inbox i JOIN ($bezahlt) p ON p.inbox_id=i.id WHERE i.pdf IS NOT NULL")))] : []),
            $rechnung,
            $f->auskunft('nicht_erkannt', null, static fn(): array => (new InboxLog($c->get('app', 'state_dir')))->belegt()),
            $f->auskunft('besuche', null, static fn(): array => $sql('SELECT MAX(expires_at), 800 * COUNT(*), COUNT(*) FROM visits WHERE signatur_offen = 0 AND signiert_at = 0
                AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.visit_id = visits.id) GROUP BY expires_at / 86400')),
            $f->auskunft('laborauftraege', null, static fn(): array => array_map(static fn(array $z): array => [(int)strtotime($z[0] . ' -' . Laborauftraege::BEHALTEN_TAGE . ' days +1 day') - 1, $z[1]], $sql('SELECT bis, 200 + LENGTH(daten) FROM laborauftraege'))),
            $f->auskunft('vertraege', null, static fn(): array => $sql("SELECT am, 300 + LENGTH(leistungen) FROM vertraege WHERE bis < date('now')")),
        ];
    }
}
