<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe „In die Akte“ und „Steht der Eintrag in T2med?“ (Klasse Akte). Form und Regeln: Aktionen::EIGENE. */
final class AkteAktionen {
    public const RECHTE = ['akte' => 'kalender', 'akte-nachgesehen' => 'kalender'];
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = is_scalar($in['id'] ?? null) ? (int)$in['id'] : 0;
        $f = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : '';
        $ziel = '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute()) . '&id=' . $id;
        if (($in['aktion'] ?? '') === 'akte') return [Akte::eintragen($k, $id, $f('inhalt'), $wer), $ziel];
        if (!in_array($f('steht'), ['ja', 'nein'], true)) throw new \InvalidArgumentException('Bitte „Ja“ oder „Nein“ wählen.');
        return [Akte::nachgesehen($k, $id, $f('steht') === 'ja', $f('kennung'), $f('inhalt'), $wer), $ziel];
    }

    public static function zurueck(array $in, \Throwable $e): string {
        $id = is_string($in['id'] ?? null) && ctype_digit($in['id']) ? $in['id'] : '';
        return $id !== '' && ($tag = Zeit::tag($in['von_tag'] ?? null)) !== null ? '/?tag=' . $tag . '&id=' . $id : '';
    }
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
