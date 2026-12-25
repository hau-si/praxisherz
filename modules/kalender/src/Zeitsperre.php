<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einzelne Zeiten für neue Termine sperren, zum Beispiel für Teambesprechung oder Hausbesuch: nur dieses Mal oder jede Woche. Gilt für alle Terminarten und nur in diesem
 * Kalender: Homepage-Mitteilungen, Telefonansage und Öffnungszeiten ändern sich nicht. Vergebene Termine bleiben; freie Zeiten gibt es dort keine (Frei::tag), bewusst einschieben
 * geht weiter. Der Grund steht nur beim Team, nie auf der Homepage. (Tabelle zeitsperren; „sperren“ sind Personen.)
 */
final class Zeitsperre {
    public const VORSCHLAEGE = ['Teambesprechung', 'Hausbesuch', 'Fortbildung', 'Pause'];
    public const GRUND_MAX = 60;
    private const HOECHSTENS = 200;
    /** So viele Tage voraus sucht die Vorschau bei „jede Woche“ nach vergebenen Terminen. */
    private const VORSCHAU = 92;

    /** Sperren, die an diesem Tag gelten, früheste zuerst. @return list<array{id:int, woche:bool, ab:string, bis_tag:string, von:int, bis:int, grund:string, wer:string, zeit:int}> */
    public static function amTag(string $tag): array {
        return array_map(self::lesen(...), Speicher::zeilen("SELECT * FROM zeitsperren s WHERE weg = 0 AND wochentag = ? AND ab <= ? AND (bis_tag = '' OR bis_tag >= ?) AND NOT EXISTS (SELECT 1 FROM zeitsperren_aus a WHERE a.sperre = s.id AND a.tag = ?) ORDER BY von, id",
            [Zeit::wochentag($tag), $tag, $tag, $tag]));
    }

    private static function lesen(array $z): array {
        return ['id' => (int)$z['id'], 'woche' => (int)$z['woche'] === 1, 'ab' => (string)$z['ab'], 'bis_tag' => (string)$z['bis_tag'], 'von' => (int)$z['von'], 'bis' => (int)$z['bis'], 'grund' => (string)$z['grund'], 'wer' => (string)$z['wer'], 'zeit' => (int)$z['zeit'], 'wochentag' => (int)$z['wochentag'], 'person' => (int)$z['ressource']];
    }

    /** Erste Sperre für alle, in die diese Zeit hineinreicht; mit $person auch eine nur für sie. @param list<array<string,mixed>> $sperren amTag() @return array<string,mixed>|null */
    public static function trifft(array $sperren, int $von, int $bis, int $person = 0): ?array {
        foreach ($sperren as $s) if ($von < $s['bis'] && $bis > $s['von'] && in_array($s['person'], [0, $person], true)) return $s;
        return null;
    }

    /** „gesperrt: Teambesprechung“ */
    public static function text(array $s): string { return 'gesperrt' . ($s['grund'] !== '' ? ': ' . $s['grund'] : ''); }
    /** „10:20–10:40“ */
    public static function spanne(array $s): string { return Zeit::uhr($s['von']) . '–' . Zeit::uhr($s['bis']); }

    /** „jeden Dienstag bis 30.03.“ oder „Di 12.01.“ */
    public static function wann(array $s): string {
        if (!$s['woche']) return Zeit::kurz($s['ab']);
        return 'jeden ' . array_values(Zeit::TAGE)[$s['wochentag'] - 1] . ($s['ab'] > Zeit::heute() ? ' ab ' . Zeit::datum($s['ab']) : '') . ($s['bis_tag'] !== '' ? ' bis ' . Zeit::datum($s['bis_tag']) . substr($s['bis_tag'], 0, 4) : '');
    }

    /** „Di 12.01., 10:20–10:40 gesperrt“ nach dem Klick: Wer sich vertippt hat, sieht es sofort. $tag = nur an diesem Tag freigegeben */
    public static function satz(int $id, bool $gesperrt, string $tag = ''): string {
        $z = Speicher::zeile('SELECT * FROM zeitsperren WHERE id = ?', [$id]);
        if (!$z) return $gesperrt ? 'Zeit gesperrt' : 'Zeit freigegeben';
        $s = self::lesen($z);
        return ($tag !== '' ? Zeit::kurz($tag) : ucfirst(self::wann($s))) . ', ' . self::spanne($s) . ($s['person'] ? ' für ' . (Ressourcen::namen([$s['person']])[0] ?? 'eine Person') : '') . ($gesperrt ? ' gesperrt' : ' wieder frei');
    }

    /**
     * Angaben des Formulars prüfen: tag, von und bis („10:20“), wie (einmal | woche), bis_tag (nur bei „jede Woche“, leer = ohne Ende), grund.
     * $paket = Oeffnung::paket(): Rund um den Urlaub gelten vielleicht andere Zeiten. fuer = nur für diese Person, 0 = alle. @return array{tag:string, von:int, bis:int, woche:bool, bis_tag:string, grund:string, person:int}
     */
    public static function pruefen(array $in, array $paket = []): array {
        $tag = Zeit::tag($in['tag'] ?? null) ?? throw new \InvalidArgumentException('Bitte den Tag angeben.');
        $minute = static fn(mixed $u): ?int => is_string($u) && preg_match('/^([01]?\d|2[0-4])(?:[:.]([0-5]\d))?$/D', trim($u), $m) && (int)$m[1] * 60 + (int)($m[2] ?? 0) <= 1440 ? (int)$m[1] * 60 + (int)($m[2] ?? 0) : null;
        $von = $minute($in['von'] ?? null); $bis = $minute($in['bis'] ?? null);
        if ($von === null || $bis === null) throw new \InvalidArgumentException('Bitte zwei Uhrzeiten eintragen, zum Beispiel 10:20 und 10:40.');
        if ($bis <= $von) throw new \InvalidArgumentException('Das Ende muss nach dem Anfang liegen.');
        $woche = ($in['wie'] ?? '') === 'woche';
        if ($tag < Zeit::heute() || (!$woche && $tag === Zeit::heute() && $bis <= Zeit::minuteVon(Zeit::jetzt()))) throw new \InvalidArgumentException('Diese Zeit ist schon vorbei.');
        if ($tag > Zeit::plus(Zeit::heute(), 366)) throw new \InvalidArgumentException('Sperren geht höchstens ein Jahr voraus.');
        $ende = '';
        if ($woche && !in_array($in['bis_tag'] ?? '', ['', null], true)) {
            $ende = Zeit::tag($in['bis_tag']) ?? throw new \InvalidArgumentException('Bitte das letzte Datum prüfen.');
            if ($ende < $tag) throw new \InvalidArgumentException('Das letzte Datum liegt vor dem ersten Tag.');
        }
        $grund = is_string($in['grund'] ?? null) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $in['grund'])), 0, self::GRUND_MAX) : '';
        $person = is_scalar($in['fuer'] ?? null) && ctype_digit((string)$in['fuer']) ? (int)$in['fuer'] : 0;
        if ($person && !isset(Ressourcen::personen()[$person])) throw new \InvalidArgumentException('Diese Person gibt es nicht mehr. Bitte die Seite neu laden.');
        // Wo es keine Terminzeiten gibt, wäre die Sperre wirkungslos: eher ein Tippfehler
        $zeiten = [];
        foreach (Terminarten::liste() as $a) foreach ([...array_map(static fn(array $f): array => [$f['von'], $f['bis']], Zeitplan::fenster((string)$a['kennung'], $tag, $paket)), ...($woche ? Zeitplan::woche((string)$a['kennung'], $tag)[array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]] : [])] as $z) $zeiten[Zeit::zeitraeumeText([$z])] = $z;
        if (!array_filter($zeiten, static fn(array $z): bool => $von < $z[1] && $bis > $z[0])) throw new \InvalidArgumentException($zeiten ? 'In dieser Zeit gibt es keine Termine. Terminzeiten am ' . Zeit::kurz($tag) . ' ' . implode(', ', array_keys($zeiten)) . '.' : 'An diesem Tag gibt es keine Terminzeiten.');
        return ['tag' => $tag, 'von' => $von, 'bis' => $bis, 'woche' => $woche, 'bis_tag' => $woche ? $ende : $tag, 'grund' => $grund, 'person' => $person];
    }

    /** Sperren. Steht dieselbe Sperre schon da (zwei klicken, oder einer zweimal), entsteht keine zweite. @return array{id:int, neu:bool} */
    public static function setzen(array $in, string $wer, array $paket = []): array {
        $s = self::pruefen($in, $paket);
        return Speicher::schreiben(static function () use ($s, $wer): array {
            $w = [Zeit::wochentag($s['tag']), (int)$s['woche'], $s['tag'], $s['bis_tag'], $s['von'], $s['bis'], $s['person']];
            // Sperrt an diesem Tag schon eine andere die ganze Zeit, brächte eine zweite nur, dass man später zwei freigeben muss
            if (!$s['woche'] && ($da = array_values(array_filter(self::amTag($s['tag']), static fn(array $x): bool => $x['von'] <= $s['von'] && $x['bis'] >= $s['bis'] && in_array($x['person'], [0, $s['person']], true))))) return ['id' => $da[0]['id'], 'neu' => false];
            if ($da = Speicher::zeile('SELECT id FROM zeitsperren s WHERE weg = 0 AND wochentag = ? AND woche = ? AND ab = ? AND bis_tag = ? AND von = ? AND bis = ? AND ressource = ? AND NOT EXISTS (SELECT 1 FROM zeitsperren_aus a WHERE a.sperre = s.id AND a.tag = s.ab)', $w)) return ['id' => (int)$da['id'], 'neu' => false];
            if (Speicher::zahl('SELECT COUNT(*) FROM zeitsperren WHERE weg = 0') >= self::HOECHSTENS) throw new \InvalidArgumentException('Es gibt schon sehr viele gesperrte Zeiten. Bitte zuerst alte freigeben (Einstellungen → Gesperrte Zeiten).');
            Speicher::tun('INSERT INTO zeitsperren(wochentag, woche, ab, bis_tag, von, bis, ressource, grund, wer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$w, $s['grund'], mb_substr($wer, 0, 120), Zeit::jetzt()]);
            return ['id' => (int)Speicher::pdo()->lastInsertId(), 'neu' => true];
        });
    }

    /**
     * Freigeben: $tag = nur an diesem Tag (bei „jede Woche“), '' = ganz. @return string Tag, der freigegeben wurde, '' = ganz
     */
    public static function freigeben(int $id, string $tag = ''): string {
        return Speicher::schreiben(static function () use ($id, $tag): string {
            $z = Speicher::zeile('SELECT * FROM zeitsperren WHERE id = ? AND weg = 0', [$id]);
            if (!$z) throw new \InvalidArgumentException('Diese Zeit ist schon wieder frei.');
            if (!(int)$z['woche'] || $tag === '') { Speicher::tun('UPDATE zeitsperren SET weg = ? WHERE id = ?', [Zeit::jetzt(), $id]); return ''; }
            if (!in_array($id, array_column(self::amTag($tag), 'id'), true)) throw new \InvalidArgumentException('An diesem Tag ist die Zeit schon frei.');
            Speicher::tun('INSERT INTO zeitsperren_aus(sperre, tag) VALUES(?, ?)', [$id, $tag]);
            return $tag;
        });
    }

    /** „Rückgängig“: was derselbe Klick gerade getan hat. $gesperrt = true: Die Sperre war neu; sonst wurde sie an $tag ('' = ganz) freigegeben. */
    public static function zurueck(int $id, bool $gesperrt, string $tag): void {
        Speicher::schreiben(static function () use ($id, $gesperrt, $tag): void {
            $z = $gesperrt || $tag !== '' ? null : Speicher::zeile('SELECT * FROM zeitsperren WHERE id = ?', [$id]);
            if ($z && Speicher::zahl('SELECT COUNT(*) FROM zeitsperren WHERE weg = 0 AND wochentag = ? AND woche = ? AND ab = ? AND bis_tag = ? AND von = ? AND bis = ? AND ressource = ?', [$z['wochentag'], $z['woche'], $z['ab'], $z['bis_tag'], $z['von'], $z['bis'], $z['ressource']])) throw new \InvalidArgumentException('Das hat inzwischen schon jemand geändert.');
            $n = $gesperrt ? Speicher::tun('UPDATE zeitsperren SET weg = ? WHERE id = ? AND weg = 0', [Zeit::jetzt(), $id])
                : ($tag !== '' ? Speicher::tun('DELETE FROM zeitsperren_aus WHERE sperre = ? AND tag = ?', [$id, $tag]) : Speicher::tun('UPDATE zeitsperren SET weg = 0 WHERE id = ? AND weg > 0', [$id]));
            if (!$n) throw new \InvalidArgumentException('Das hat inzwischen schon jemand geändert.');
        });
    }

    /** Alle Sperren, die noch gelten oder kommen: wöchentliche zuerst. aus = Tage, an denen eine wöchentliche nicht gilt. @return list<array<string,mixed>> */
    public static function kommende(): array {
        $o = array_map(self::lesen(...), Speicher::zeilen("SELECT * FROM zeitsperren WHERE weg = 0 AND (bis_tag = '' OR bis_tag >= ?) ORDER BY woche DESC, CASE woche WHEN 1 THEN wochentag ELSE 0 END, ab, von, id", [Zeit::heute()]));
        foreach ($o as &$s) $s['aus'] = array_column(Speicher::zeilen('SELECT tag FROM zeitsperren_aus WHERE sperre = ? AND tag >= ? ORDER BY tag', [$s['id'], Zeit::heute()]), 'tag');
        return array_values(array_filter($o, static fn(array $s): bool => $s['woche'] || !$s['aus']));
    }

    /** Vor dem Sperren sagen, was darin liegt: „2 Termine liegen darin und bleiben: 10:20, 10:30.“ '' = nichts. */
    public static function vorschau(array $in, array $paket = []): string {
        $s = self::pruefen($in, $paket);
        $o = [];
        $ende = $s['bis_tag'] === '' ? '9999-12-31' : $s['bis_tag'];
        $bei = static fn(array $t): bool => !$s['person'] || Speicher::zahl('SELECT COUNT(*) FROM zellen WHERE termin = ? AND ressource = ?', [$t['id'], $s['person']]) > 0;
        $da = array_values(array_filter(Speicher::zeilen("SELECT id, tag, beginn, ende FROM termine WHERE tag BETWEEN ? AND ? AND ende > CAST(? AS INTEGER) AND stand IN ('halten', 'vorgemerkt', 'gebucht', 'da') ORDER BY beginn, id", [$s['tag'], min($ende, Zeit::plus($s['tag'], self::VORSCHAU)), Zeit::jetzt()]),
            static fn(array $t): bool => Zeit::wochentag((string)$t['tag']) === Zeit::wochentag($s['tag']) && Zeit::minuteVon((int)$t['beginn']) < $s['bis'] && (Zeit::minuteVon((int)$t['ende']) ?: 1440) > $s['von'] && $bei($t)));
        if ($n = count($da)) $o[] = ($n === 1 ? '1 Termin liegt darin und bleibt: ' : $n . ' Termine liegen darin und bleiben: ')
            . implode(', ', array_map(static fn(array $t): string => ($s['woche'] ? Zeit::kurz((string)$t['tag']) . ' ' : '') . Zeit::uhrVon((int)$t['beginn']), array_slice($da, 0, 6))) . ($n > 6 ? ' und ' . ($n - 6) . ' weitere' : '') . '.';
        $online = $s['person'] ? 0 : count(array_filter(Online::draussen($s['tag'], $ende), static fn(array $z): bool => Zeit::wochentag($z['tag']) === Zeit::wochentag($s['tag']) && Zeit::minuteVon($z['beginn']) < $s['bis'] && (Zeit::minuteVon($z['ende']) ?: 1440) > $s['von']));
        if ($online) $o[] = $online === 1 ? '1 Zeit steht gerade online und wird zurückgeholt.' : $online . ' Zeiten stehen gerade online und werden zurückgeholt.';
        return implode(' ', $o);
    }

    /** Für den Prüfwert der Tagesliste. */
    public static function stand(): string { return implode('.', array_map('strval', (array)Speicher::zeile('SELECT COALESCE(MAX(id), 0) AS a, COALESCE(SUM(weg = 0), 0) AS b, (SELECT COUNT(*) FROM zeitsperren_aus) AS c FROM zeitsperren'))); }

    /** Pflege: Freigegebenes und Vergangenes. */
    public static function loeschen(): void {
        $alt = "SELECT id FROM zeitsperren WHERE (weg > 0 AND weg < CAST(? AS INTEGER)) OR (bis_tag <> '' AND bis_tag < ?)";
        $w = [Zeit::jetzt() - 3600, Zeit::heute()];
        Speicher::tun("DELETE FROM zeitsperren_aus WHERE sperre IN ($alt) OR tag < ?", [...$w, Zeit::heute()]);
        Speicher::tun("DELETE FROM zeitsperren WHERE id IN ($alt)", $w);
    }
}
