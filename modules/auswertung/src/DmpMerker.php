<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Was die Praxis je DMP-Patient auf Dauer festgelegt hat: „jedes 2. Quartal“ und „nicht mehr im Programm“, beides je Programm. Liegt als ein verschlüsselter Eintrag in auswertung.db und damit in der Datensicherung,
 * anders als patient.db: Die ist nach 30 Tagen ohne Lieferung, beim Wechsel des Rechners und nach dem Zurückspielen leer. Weg ist ein Eintrag, wenn der Patient vier Quartale lang nicht mehr im DMP war (pflege).
 */
final class DmpMerker {
    private const NAME = 'dmp.merk';
    private const ZWECK = 'auswertung-dmp';

    public static function da(): bool { return Einst::lesen(self::NAME) !== null; }
    /** @return array<string, array{geb:string, zwei:list<string>, raus:array<string,array{q:string, wer:string, zeit:int}>, da:string}> Patientennummer → …; da = letztes Quartal im DMP. Steht hinter der Nummer jetzt jemand anderes (Geburtsdatum), fehlt er hier. */
    public static function alle(\PraxisherzModul $k): array {
        $l = self::roh($k); $p = $l ? Personen::namen(array_map('strval', array_keys($l))) : [];
        return array_filter($l, static fn(array $x, int|string $nr): bool => $x['geb'] === '' || ($p[$nr]['geburt'] ?? '') === '' || $p[$nr]['geburt'] === $x['geb'], ARRAY_FILTER_USE_BOTH);
    }
    private static function roh(\PraxisherzModul $k): array {
        $w = Einst::lesen(self::NAME); if (!is_string($w)) return [];
        try { return (array)json_decode($k->entschluesseln($w, self::ZWECK), true); } catch (\RuntimeException) { return []; }      // Schlüssel passt nicht mehr: wie nie gemerkt
    }
    private static function ablegen(\PraxisherzModul $k, array $l): void {
        if ($l) Einst::setzen(self::NAME, $k->verschluesseln((string)json_encode($l, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR), self::ZWECK)); elseif (self::da()) Einst::weg(self::NAME);
    }
    /** @param callable(array):array $neu bekommt den Eintrag und gibt ihn geändert zurück */
    public static function aendern(\PraxisherzModul $k, string $nr, callable $neu): void {
        Speicher::schreiben(static function () use ($k, $nr, $neu): void {
            $l = self::roh($k); $x = $neu(self::alle($k)[$nr] ?? ['zwei' => [], 'raus' => []]); unset($l[$nr]);
            if ($x['zwei'] || $x['raus']) $l[$nr] = ['geb' => Personen::namen([$nr])[$nr]['geburt'] ?? '', 'da' => Quartal::laufend()] + $x;
            self::ablegen($k, $l);
        });
    }
    /** Einmal am Tag. @param list<string> $nummern wer laut letzter Lieferung im DMP ist */
    public static function pflege(\PraxisherzModul $k, array $nummern): void {
        if (!self::da()) return;
        Speicher::schreiben(static function () use ($k, $nummern): void {
            $alt = $l = self::roh($k); $da = array_flip($nummern); $q = Quartal::laufend(); $tot = Personen::verstorben();
            foreach ($l as $nr => $x) { if (isset($da[$nr])) $l[$nr]['da'] = $q; if (isset($tot[$nr]) || $l[$nr]['da'] < Quartal::minus($q, 4)) unset($l[$nr]); }
            if ($l !== $alt) self::ablegen($k, $l);
        });
    }
}
