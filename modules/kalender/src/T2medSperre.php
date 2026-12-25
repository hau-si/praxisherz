<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „In T2med gesperrt“: Praxisherz und T2med wissen nichts voneinander, deshalb bestätigt das Team, dass dieselben Zeiten dort gesperrt sind. Einzige Stelle, die diese
 * Bestätigungen liest und schreibt: online_haken.<Terminart> = wer wann für welche Zeiten (Haken unter „Online buchen“), t2med_sperren = Terminzeiten geändert, noch nicht abgehakt.
 */
final class T2medSperre {
    private const HAKEN = 'online_haken.';
    private const OFFEN = 't2med_sperren';

    // ---- Haken unter „Online buchen“ ----------------------------------------------------------------------------------

    /** Wer hat die Zeiten dieser Terminart wann bestätigt? @return array{name:string, zeit:int}|null */
    public static function bestaetigt(string $art): ?array { $h = self::haken($art); return $h ? ['name' => (string)$h['name'], 'zeit' => (int)$h['zeit']] : null; }

    private static function haken(string $art): ?array { $d = json_decode(Speicher::wert(self::HAKEN . $art), true); return is_array($d) && is_array($d['zeiten'] ?? null) ? $d + ['name' => '', 'zeit' => 0] : null; }

    /** Hat jemand bestätigt, dass diese Zeit in T2med gesperrt ist? Erst danach geht sie online. $von, $bis = Minuten */
    public static function gilt(string $art, string $tag, int $von, int $bis): bool { return self::in(self::haken($art), array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1], $von, $bis); }

    private static function in(?array $haken, string $wochentag, int $von, int $bis): bool {
        return (bool)array_filter((array)($haken['zeiten'][$wochentag] ?? []), static fn(array $f): bool => $von >= $f[0] && $bis <= $f[1]);
    }

    /** Zeiten dieser Terminart, die noch niemand bestätigt hat, zum Anzeigen; '' = alle bestätigt */
    public static function unbestaetigt(string $art): string {
        $h = self::haken($art);
        $o = [];
        foreach (Terminarten::zeiten($art) as $t => $z) foreach ($z as [$von, $bis]) if (!self::in($h, $t, $von, $bis)) $o[] = Zeit::TAGE[$t] . ' ' . Zeit::uhr($von) . '–' . Zeit::uhr($bis);
        return implode(', ', $o);
    }

    // ---- Hinweis nach geänderten Terminzeiten -------------------------------------------------------------------------

    /** Die Terminzeiten haben sich geändert: Das Team muss in T2med nachziehen. */
    public static function geaendert(): void { Speicher::setzen(self::OFFEN, (string)Zeit::jetzt()); }

    /** Was noch in T2med zu sperren ist, je Terminart ein Posten; ohne Terminzeiten bleibt ein leerer (dort wieder freigeben). @return list<array{art:string, name:string, zeiten:string}> */
    public static function offen(): array {
        if (Speicher::wert(self::OFFEN) === '') return [];
        $o = [];
        foreach (Terminarten::liste() as $a) if (($z = Terminarten::zeitenText((string)$a['kennung'])) !== '') $o[] = ['art' => (string)$a['kennung'], 'name' => (string)$a['name'], 'zeiten' => $z];
        return $o ?: [['art' => '', 'name' => '', 'zeiten' => '']];
    }

    /** offen() als Satz für Tag, Einstellungen und Hinweise; '' = nichts offen */
    public static function hinweis(): string {
        if (!($o = self::offen())) return '';
        return $o[0]['art'] === '' ? 'Es gibt keine Terminzeiten mehr. Bitte die gesperrten Zeiten in T2med wieder freigeben.'
            : 'Bitte diese Zeiten auch in T2med sperren: ' . implode('; ', array_map(static fn(array $p): string => $p['name'] . ': ' . $p['zeiten'], $o)) . '.';
    }

    /** $art '' = Knopf „Erledigt“ am Hinweis; sonst der Haken unter „Online buchen“ für die Zeiten, die diese Terminart jetzt hat. */
    public static function bestaetigen(string $art = '', string $wer = ''): void {
        if ($art !== '') Speicher::setzen(self::HAKEN . $art, (string)json_encode(['name' => $wer, 'zeit' => Zeit::jetzt(), 'zeiten' => Terminarten::zeiten($art)], JSON_UNESCAPED_UNICODE));
        // Der Haken erledigt auch den Hinweis, wenn nur diese Terminart Zeiten hat
        if ($art === '' || !array_filter(Terminarten::liste(), static fn(array $x): bool => $x['kennung'] !== $art && Terminarten::zeitenText((string)$x['kennung']) !== '')) Speicher::setzen(self::OFFEN, '');
    }
}
