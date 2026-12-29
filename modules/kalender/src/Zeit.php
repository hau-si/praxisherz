<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Tage, Uhrzeiten und Zeiträume. Gespeichert wird Weltzeit (Unix), eingestellt und angezeigt Ortszeit der Praxis; Minuten = Minuten seit Mitternacht. */
final class Zeit {
    public const ZONE = 'Europe/Berlin';
    /** Schlüssel wie im Paket „zeiten“ der Basis; Nummer 1 = Montag. */
    public const TAGE = ['mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag', 'sa' => 'Samstag', 'so' => 'Sonntag'];
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    /** Nur Tests: fester Zeitpunkt. */
    public static ?int $jetzt = null;

    public static function jetzt(): int {
        if (self::$jetzt !== null) return self::$jetzt;
        $test = PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server' ? (string)getenv('PRAXISHERZ_KALENDER_JETZT') : '';
        return ctype_digit($test) ? (int)$test : time();
    }

    private static function zone(): \DateTimeZone { static $z; return $z ??= new \DateTimeZone(self::ZONE); }
    private static function am(string $tag): \DateTimeImmutable { return new \DateTimeImmutable($tag . ' 12:00', self::zone()); }
    private static function von(int $punkt): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $punkt))->setTimezone(self::zone()); }

    public static function heute(): string { return self::tagVon(self::jetzt()); }
    public static function tagVon(int $punkt): string { return self::von($punkt)->format('Y-m-d'); }
    /** Uhrzeit „10:05“ eines Zeitpunkts. */
    public static function uhrVon(int $punkt): string { return self::von($punkt)->format('H:i'); }
    public static function minuteVon(int $punkt): int { $d = self::von($punkt); return (int)$d->format('G') * 60 + (int)$d->format('i'); }
    public static function plus(string $tag, int $tage): string { return self::am($tag)->modify(($tage >= 0 ? '+' : '') . $tage . ' days')->format('Y-m-d'); }
    /** 1 = Montag … 7 = Sonntag */
    public static function wochentag(string $tag): int { return (int)self::am($tag)->format('N'); }
    public static function montag(string $tag): string { return self::plus($tag, 1 - self::wochentag($tag)); }
    /** Kalendertage von $a bis $b (negativ, wenn $b davor liegt). */
    public static function abstand(string $a, string $b): int { return (int)self::am($a)->diff(self::am($b))->format('%r%a'); }

    /** Geprüfter Tag JJJJ-MM-TT oder null. */
    public static function tag(mixed $t): ?string {
        return is_string($t) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/D', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $t : null;
    }

    /** Zeitpunkt der Minute an diesem Tag. null: Die Uhrzeit gibt es nicht oder zweimal (Zeitumstellung) – dann gibt es dort keinen Termin. */
    public static function punkt(string $tag, int $minute): ?int {
        if ($minute < 0 || $minute > 1440) return null;
        if ($minute === 1440) { $tag = self::plus($tag, 1); $minute = 0; }
        $soll = sprintf('%s %02d:%02d', $tag, intdiv($minute, 60), $minute % 60);
        $t = (new \DateTimeImmutable($soll, self::zone()))->getTimestamp();
        $ist = static fn(int $x): string => self::von($x)->format('Y-m-d H:i');
        return $ist($t) === $soll && $ist($t - 3600) !== $soll && $ist($t + 3600) !== $soll ? $t : null;
    }

    /** „10:05“ */
    public static function uhr(int $minute): string { return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60); }
    /** „12.01.“ */
    public static function datum(string $tag): string { return substr($tag, 8, 2) . '.' . substr($tag, 5, 2) . '.'; }
    /** „Di 12.01.“ */
    public static function kurz(string $tag): string { return ucfirst(array_keys(self::TAGE)[self::wochentag($tag) - 1]) . ' ' . self::datum($tag); }
    /** Für Nachrichten an Patienten: „Montag, 4. Januar um 11:00 Uhr“ (nach „am“), das Jahr nur bei Terminen in ferner Zukunft. $ab: „… ab 11:00 Uhr“, wenn die Uhrzeit nur ungefähr gilt. */
    public static function satz(string $tag, string $uhr, bool $ab = false): string {
        return array_values(self::TAGE)[self::wochentag($tag) - 1] . ', ' . self::tagMonat($tag, self::abstand(self::heute(), $tag) > 330) . ($ab ? ' ab ' : ' um ') . $uhr . ' Uhr';
    }

    /** „Dienstag, 12. Januar 2027“ */
    public static function lang(string $tag): string {
        return array_values(self::TAGE)[self::wochentag($tag) - 1] . ', ' . (int)substr($tag, 8, 2) . '. ' . self::MONATE[(int)substr($tag, 5, 2)] . ' ' . substr($tag, 0, 4);
    }

    /** „12. Januar“, mit Jahr „12. Januar 2027“ */
    public static function monat(string $tag): string { return self::MONATE[(int)substr($tag, 5, 2)]; }
    public static function tagMonat(string $tag, bool $jahr = false): string { return (int)substr($tag, 8, 2) . '. ' . self::MONATE[(int)substr($tag, 5, 2)] . ($jahr ? ' ' . substr($tag, 0, 4) : ''); }
    /** „Heute“, „Morgen“, sonst „Di 12.01.“ */
    public static function nah(string $tag): string { return match (self::abstand(self::heute(), $tag)) { 0 => 'Heute', 1 => 'Morgen', default => self::kurz($tag) }; }
    /** Überschrift eines Tages: „Heute, Dienstag 12. Januar“ */
    public static function titel(string $tag): string {
        $vorn = [-1 => 'Gestern, ', 0 => 'Heute, ', 1 => 'Morgen, '][self::abstand(self::heute(), $tag)] ?? '';
        return $vorn . array_values(self::TAGE)[self::wochentag($tag) - 1] . ' ' . self::tagMonat($tag, substr($tag, 0, 4) !== substr(self::heute(), 0, 4));
    }

    /**
     * Freie Eingabe wie unter Öffnungszeiten: „8-9“, „10–11, 14:30-16 Uhr“. Leer = keine Zeiten. Nur in 5-Minuten-Schritten, höchstens vier Zeiträume.
     * @return list<array{0:int,1:int}>
     */
    public static function zeitraeume(string $text): array {
        $text = trim((string)preg_replace('/\s*(uhr|h)\b/iu', '', str_replace(['–', '—', ' bis '], '-', $text)));
        if ($text === '') return [];
        $o = [];
        foreach (preg_split('/\s*(?:,|;|\bund\b|\+)\s*/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $f) {
            if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?\s*-\s*(\d{1,2})(?:[:.](\d{2}))?$/D', $f, $m, PREG_UNMATCHED_AS_NULL)) throw new \InvalidArgumentException('Zeit „' . mb_substr($f, 0, 30) . '“ nicht verstanden. Beispiel: 10-11 oder 8:30-9:15.');
            [$von, $bis] = [(int)$m[1] * 60 + (int)$m[2], (int)$m[3] * 60 + (int)($m[4] ?? 0)];
            if ((int)$m[2] > 59 || (int)($m[4] ?? 0) > 59 || $bis > 1440 || $von >= $bis) throw new \InvalidArgumentException('Zeit „' . mb_substr($f, 0, 30) . '“: Das Ende muss nach dem Anfang liegen.');
            if ($von % 5 || $bis % 5) throw new \InvalidArgumentException('Zeit „' . mb_substr($f, 0, 30) . '“: Bitte nur in 5-Minuten-Schritten.');
            $o[] = [$von, $bis];
        }
        sort($o);
        foreach ($o as $i => [$von]) if ($i > 0 && $von < $o[$i - 1][1]) throw new \InvalidArgumentException('Zwei Zeiträume überschneiden sich.');
        if (count($o) > 4) throw new \InvalidArgumentException('Höchstens vier Zeiträume an einem Tag.');
        return $o;
    }

    /** „10:00–11:00, 14:30–16:00“ @param list<array{0:int,1:int}> $z */
    public static function zeitraeumeText(array $z): string { return implode(', ', array_map(static fn(array $f): string => self::uhr($f[0]) . '–' . self::uhr($f[1]), $z)); }

    /** Zeiträume aus dem Paket der Basis („08:00-12:00“); Unlesbares fällt weg. @return list<array{0:int,1:int}> */
    public static function ausPaket(mixed $liste): array {
        $o = [];
        foreach (is_array($liste) ? $liste : [] as $f) if (is_string($f) && preg_match('/^(\d{2}):(\d{2})-(\d{2}):(\d{2})$/D', $f, $m)) $o[] = [(int)$m[1] * 60 + (int)$m[2], (int)$m[3] * 60 + (int)$m[4]];
        return $o;
    }
}
