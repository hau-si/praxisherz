<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Damit nichts zweimal gelesen oder gerechnet wird, was sich nicht geändert hat.
 * je(): nur im Arbeitsspeicher und nur für diese Anfrage. Verfällt mit jedem Schreiben über Speicher und Patienten, am nächsten Tag und in Tests mit einem anderen Ordner; innerhalb einer Transaktion gilt nichts Gemerktes.
 * datei(): über Anfragen hinweg, im flüchtigen Ordner des Moduls (Arbeitsspeicher, nie in der Datensicherung). Nur für die mitgelieferten Pakete, nie Zahlen der Praxis und nie etwas über einen Patienten: Das steht unverschlüsselt da.
 */
final class Merken {
    private static array $m = [];
    /** @var list<mixed> */
    private static array $lage = [];
    private static int $nr = 0;
    /** Nur für Tests: true = nichts merken, alles jedes Mal neu */
    public static bool $aus = false;
    private const DATEI = 'pakete-';

    public static function verwerfen(): void { self::$nr++; self::$m = []; }
    /** Nur dieses eine; für alles, was an den Hinweisen je Patient hängt (eigene Datenbank) */
    public static function vergessen(string $name): void { unset(self::$m[$name]); }
    private static function lage(): array { return [self::$nr, Quartal::heute(), Speicher::$data, Pakete::quellen()]; }

    /** @template T @param \Closure(): T $bau @return T */
    public static function je(string $name, \Closure $bau): mixed {
        if (self::$aus || Speicher::mitten()) return $bau();
        $l = self::lage(); if ($l !== self::$lage) { self::$m = []; self::$lage = $l; }
        if (array_key_exists($name, self::$m)) return self::$m[$name];
        $w = $bau();
        if (self::$lage === $l && self::lage() === $l) self::$m[$name] = $w;      // hat $bau geschrieben, gilt das Ergebnis nur dieses eine Mal
        return $w;
    }

    /** Aufbereitete Pakete; $schluessel nennt alles, wovon sie abhängen. Ein anderer Schlüssel ist eine andere Datei, die alten werden dabei gelöscht. $gut sagt, ob das Ergebnis aufgehoben werden darf. @param \Closure(): array<mixed> $bau @param \Closure(array<mixed>): bool $gut @return array<mixed> */
    public static function datei(string $schluessel, \Closure $bau, \Closure $gut): array {
        if (self::$aus) return $bau();
        $o = \PraxisherzModul::fluechtig(Speicher::$data); $f = $o . '/' . self::DATEI . substr(hash('sha256', $schluessel), 0, 32) . '.dat';
        if ($o === Speicher::$data) return $bau();      // kein Ordner im Arbeitsspeicher: nichts in die Datensicherung legen
        $t = @is_file($f) && !is_link($f) ? (string)@file_get_contents($f) : '';
        // Prüfwert davor: eine halbe oder fremde Datei gilt nicht
        if (strlen($t) > 32 && hash_equals(hash('xxh128', $schluessel . substr($t, 32)), substr($t, 0, 32)) && is_array($w = @unserialize(substr($t, 32), ['allowed_classes' => false]))) return $w;
        $w = $bau(); if (!$gut($w)) return $w;
        $t = serialize($w); $t = hash('xxh128', $schluessel . $t) . $t; $neu = "$o/." . self::DATEI . bin2hex(random_bytes(6));
        if (@file_put_contents($neu, $t) === strlen($t) && @chmod($neu, 0600) && @rename($neu, $f)) { foreach (@glob("$o/" . self::DATEI . '*.dat') ?: [] as $alt) if ($alt !== $f) @unlink($alt); } else @unlink($neu);
        return $w;
    }
}
