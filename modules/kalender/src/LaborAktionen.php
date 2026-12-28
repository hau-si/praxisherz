<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe zur Blutabnahme am Termintag. Form und Regeln: Aktionen::EIGENE. „Blut abgenommen“ nimmt der Knopf daneben zurück, nicht Rueckgaengig: Vertrag und Zahlung liegen in der Kasse. */
final class LaborAktionen {
    public const RECHTE = ['labor-speichern' => 'kalender', 'labor-blut' => 'kalender', 'labor-blut-zurueck' => 'kalender', 'labor-doch' => 'kalender', 'labor-abhaken' => 'kalender'];
    /** @var array<string,string> */
    public const RUECK = [];

    private static function id(array $in): int { return is_scalar($in['id'] ?? null) && ctype_digit((string)$in['id']) && strlen((string)$in['id']) < 12 ? (int)$in['id'] : 0; }
    private static function ziel(array $in): string {
        $id = self::id($in); $tag = (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$id])['tag'] ?? Zeit::heute());
        return ($in['seite'] ?? '') === 'laborliste' ? '/laborliste?tag=' . $tag . '#l' . $id : '/?tag=' . $tag . '&id=' . $id;
    }

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = self::id($in);
        $text = match ((string)$in['aktion']) {
            'labor-speichern' => Laborauftrag::speichern($k, $id, $in, $wer),
            'labor-blut' => Laborauftrag::blut($k, $id, ($in['ohne'] ?? '') === '1', $wer),
            'labor-blut-zurueck' => Laborauftrag::blutZurueck($k, $id, $wer),
            'labor-doch' => Laborauftrag::doch($k, $id, $wer),
            'labor-abhaken' => (static function () use ($k, $id, $in): string { Laborauftrag::abhaken($k, $id, ($in['an'] ?? '') === '1'); return ''; })(),
        };
        return [$text, self::ziel($in)];
    }

    /** Nach einem Fehler: „Werte ändern“ bleibt offen, alles andere führt dorthin, wo der Knopf stand */
    public static function zurueck(array $in, \Throwable $e): string { return ($in['aktion'] ?? '') === 'labor-speichern' && self::id($in) ? '/labor?id=' . self::id($in) . (($in['seite'] ?? '') === 'laborliste' ? '&seite=laborliste' : '') : self::ziel($in); }
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
    /** Schon bezahlt: Die Kasse storniert nie von selbst */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        return match ((string)(Speicher::zeile('SELECT zahlung FROM laborwuensche WHERE termin = ?', [$termin])['zahlung'] ?? '')) { 'bezahlt', 'rechnung' => 'Zusatzwerte sind schon bezahlt oder berechnet: Bitte Rückzahlung prüfen.', 'laeuft' => 'Für die Zusatzwerte läuft gerade eine Kartenzahlung: Bitte in der Kasse abbrechen.', default => '' };
    }
}
