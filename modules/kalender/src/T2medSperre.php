<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „In T2med gesperrt“: Praxisherz und T2med wissen nichts voneinander, deshalb bestätigt das Team, dass dieselben Zeiten dort gesperrt sind. Einzige Stelle, die diese
 * Bestätigungen liest und schreibt (Tabelle t2med_gesperrt): je Zeile der Terminzeiten und je Eintreten (ab = erster Tag; '' = jede Woche). Eine Zeit gilt als bestätigt, wenn sie ganz in
 * einer bestätigten Zeit derselben Zeile liegt oder in der bestätigten gewöhnlichen Woche, solange sie dort steht: Was jede Woche gesperrt ist, ist es auch in der Urlaubswoche.
 * $paket = Oeffnung::paket(); ohne es sind Urlaub und Schließungen nicht bekannt.
 */
final class T2medSperre {
    /** So viele Tage vorher fragt der Hinweis nach Zeiten, die wiederkehren (Urlaub, Quartal). */
    private const VORHER = 21;

    /** Bestätigte Zeiten einer Zeile bei diesem Eintreten. @return array<string, list<array{0:int,1:int}>>|null */
    private static function zeiten(int $plan, string $ab): ?array {
        $d = json_decode((string)(Speicher::zeile('SELECT zeiten FROM t2med_gesperrt WHERE plan = ? AND ab = ?', [$plan, $ab])['zeiten'] ?? ''), true);
        return is_array($d) ? $d : null;
    }

    /** @param list<array{0:int,1:int}> $zeiten */
    private static function in(array $zeiten, int $von, int $bis): bool { return (bool)array_filter($zeiten, static fn(array $f): bool => $von >= $f[0] && $bis <= $f[1]); }

    /** Bestätigte Zeiten dieses Tages: aus der geltenden Zeile und aus der gewöhnlichen Woche. @return list<array{0:int,1:int}> */
    public static function amTag(string $art, string $tag, array $paket = []): array {
        $t = array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1];
        $p = Zeitplan::fuer($art, $tag, $paket);
        $o = self::zeiten(Zeitplan::normal($art, $tag), '')[$t] ?? [];
        if ($p['regel'] === 'normal') return $o;
        // Aus der gewöhnlichen Woche nur, was dort noch steht: Wer sie ändert, verschiebt auch die Sperre in T2med
        $woche = Zeitplan::woche($art, $tag)[$t]; $noch = [];
        foreach ($o as [$von, $bis]) foreach ($woche as [$x, $y]) if (max($von, $x) < min($bis, $y)) $noch[] = [max($von, $x), min($bis, $y)];
        return [...$noch, ...(self::zeiten($p['plan'], $p['von'])[$t] ?? [])];
    }

    /** Hat jemand bestätigt, dass diese Zeit in T2med gesperrt ist? Erst danach geht sie online. $von, $bis = Minuten */
    public static function gilt(string $art, string $tag, int $von, int $bis, array $paket = []): bool { return self::in(self::amTag($art, $tag, $paket), $von, $bis); }

    /** Wer hat die gewöhnliche Woche dieser Terminart zuletzt wann bestätigt? Aus einer Zeit vor dem Namen ist er leer. @return array{name:string, zeit:int}|null */
    public static function bestaetigt(string $art): ?array {
        $z = Speicher::zeile('SELECT name, zeit FROM t2med_gesperrt WHERE plan = ? AND ab = \'\'', [Zeitplan::normal($art, Zeit::heute())]);
        return $z ? ['name' => (string)$z['name'], 'zeit' => (int)$z['zeit']] : null;
    }

    // ---- Was noch zu sperren ist ----------------------------------------------------------------------------------------

    /**
     * Je Terminart und Zeile ein Posten mit den Zeiten, die noch niemand bestätigt hat: „Jede Woche“, Tage und „ab einem Datum“ sofort, Urlaub und Quartal 21 Tage vorher (online buchbare so früh, wie
     * sie buchbar sind). Fallen Zeiten weg, ist nichts zu tun: Eine zu lange Sperre in T2med schadet nicht. kennung und pruef gehören in das Formular (bestaetigenPosten).
     * @return list<array{art:string, name:string, zeiten:string, wann:string, was:string, satz:string, kennung:string, pruef:string}> zeiten = nur die offenen; wann = „Mo 22. bis Fr 26. Februar“, '' = jede Woche; was = beides zusammen; satz = mit dem Namen
     */
    public static function offen(array $paket = [], string $nur = ''): array { return array_map(static fn(array $p): array => array_diff_key($p, ['offen' => 1]), self::alle($paket, $nur)); }

    /** offen() mit den offenen Zeiten selbst (Feld offen) */
    private static function alle(array $paket, string $nur = ''): array {
        $o = [];
        foreach (Terminarten::liste() as $a) if ($nur === '' || $a['kennung'] === $nur) foreach (self::posten($a, $paket) as $p) $o[] = $p;
        return $o;
    }

    private static function posten(array $a, array $paket): array {
        $art = (string)$a['kennung']; $heute = Zeit::heute();
        $bis = Zeit::plus($heute, max(self::VORHER, (int)$a['online'] ? (int)$a['vorlauf_tage'] : 0));
        $o = [];
        $normal = Zeitplan::normal($art, $heute);
        foreach (Zeitplan::plaene($art) as $p) {
            $id = (int)$p['id']; $regel = (string)$p['regel']; $ab = (string)$p['ab'];
            $zeiten = Zeitplan::zeiten($id);
            if (!array_filter($zeiten)) continue;
            if ($regel === 'normal') {
                if ($id !== $normal && $ab <= $heute) continue;
                $offen = self::ohne($zeiten, self::zeiten($id, '') ?? []);
                if (array_filter($offen)) $o[] = self::einPosten($a, $id, '', $zeiten, $offen, $ab > $heute ? 'ab ' . Zeit::tagMonat($ab, substr($ab, 0, 4) !== substr($heute, 0, 4)) : '', '');
                continue;
            }
            foreach ($regel === 'tag' ? ($ab >= $heute ? [['von' => $ab, 'bis' => $ab]] : []) : Kalendertage::alle($regel, (int)$p['wochen'], $paket, $bis, (int)$p['tage']) as $s) {
                // Nur Tage, an denen diese Zeile bei diesem Eintreten wirklich gilt (nach dem nächsten Urlaub ist es ein neues) und die Praxis offen ist
                $offen = array_fill_keys(array_keys(Zeit::TAGE), []); $tage = [];
                for ($tag = max($s['von'], $heute); $tag <= $s['bis']; $tag = Zeit::plus($tag, 1)) {
                    $t = array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1];
                    if (!$zeiten[$t] || ($g = Zeitplan::fuer($art, $tag, $paket))['plan'] !== $id || $g['von'] !== $s['von'] || Oeffnung::tag($paket, $tag)['zu'] !== '') continue;
                    $weg = array_values(array_filter($zeiten[$t], static fn(array $z): bool => !self::gilt($art, $tag, $z[0], $z[1], $paket)));
                    if ($weg) { $offen[$t] = [...$offen[$t], ...array_values(array_filter($weg, static fn(array $z): bool => !in_array($z, $offen[$t], true)))]; sort($offen[$t]); $tage[] = $tag; }
                }
                if ($tage) $o[] = self::einPosten($a, $id, $s['von'], $zeiten, $offen, Kalendertage::spanne($tage[0], end($tage)), $regel === 'tag' ? '' : ' ' . lcfirst(Zeitplan::WIEDER[$regel]), $tage);
            }
        }
        return $o;
    }

    /** Zeiten, die nicht ganz in bestätigten liegen. @return array<string, list<array{0:int,1:int}>> */
    private static function ohne(array $zeiten, array $da): array {
        foreach ($zeiten as $t => $z) $zeiten[$t] = array_values(array_filter($z, static fn(array $x): bool => !self::in($da[$t] ?? [], $x[0], $x[1])));
        return $zeiten;
    }

    /** @param list<string> $tage */
    private static function einPosten(array $a, int $plan, string $ab, array $zeiten, array $offen, string $wann, string $wozu, array $tage = []): array {
        $text = Zeitplan::text($offen);
        // Gelten an allen genannten Tagen dieselben Zeiten, genügt die Uhrzeit
        $verschieden = array_unique(array_map(Zeit::zeitraeumeText(...), array_filter($offen)));
        $was = $wann === '' ? $text : ($tage && count($verschieden) === 1 ? $wann . ', ' . end($verschieden) : $wann . ': ' . $text);
        return ['art' => (string)$a['kennung'], 'name' => (string)$a['name'], 'zeiten' => $text, 'wann' => $wann, 'was' => $was, 'satz' => $a['name'] . $wozu . ', ' . $was, 'kennung' => $plan . '.' . $ab, 'pruef' => substr(hash('sha256', $plan . '|' . $ab . '|' . json_encode([$zeiten, $offen])), 0, 16), 'offen' => $offen];
    }

    /** offen() als ein Satz für Seitenleiste und Startseite; '' = nichts offen */
    public static function hinweis(array $paket = []): string {
        $o = self::offen($paket);
        return $o ? 'Bitte in T2med sperren: ' . implode('; ', array_column($o, 'satz')) . '.' : '';
    }

    /** Unbestätigte Zeiten einer Terminart zum Anzeigen unter „Online buchen“, mit Tag oder Datum; '' = alle bestätigt */
    public static function unbestaetigt(string $art, array $paket = []): string { return implode('; ', array_column(self::offen($paket, $art), 'was')); }

    // ---- Bestätigen -----------------------------------------------------------------------------------------------------

    /** Bestätigt ist nur, was gezeigt wurde ($offen; null = die ganze Zeile), dazu was für dieses Eintreten schon bestätigt war und noch gilt. Was nur wegen der gewöhnlichen Woche gesperrt ist, hängt weiter an ihr. */
    private static function merken(int $plan, string $ab, string $wer, ?array $offen = null): void {
        $zeiten = Zeitplan::zeiten($plan); $da = self::zeiten($plan, $ab) ?? [];
        if ($offen !== null) foreach ($zeiten as $t => $z) $zeiten[$t] = array_values(array_filter($z, static fn(array $x): bool => in_array($x, $offen[$t] ?? [], true) || self::in($da[$t] ?? [], $x[0], $x[1])));
        Speicher::tun('INSERT OR REPLACE INTO t2med_gesperrt(plan, ab, zeiten, name, zeit) VALUES(?, ?, ?, ?, ?)', [$plan, $ab, (string)json_encode((object)array_filter($zeiten)), mb_substr($wer, 0, 120), Zeit::jetzt()]);
    }

    /** Alles Offene bestätigen; mit $art nur diese Terminart, auch ihre gewöhnliche Woche noch einmal (Haken unter „Online buchen“). */
    public static function bestaetigen(string $art = '', string $wer = '', array $paket = []): void {
        Speicher::schreiben(static function () use ($art, $wer, $paket): void {
            if ($art !== '' && ($n = Zeitplan::normal($art, Zeit::heute()))) self::merken($n, '', $wer);
            foreach (self::alle($paket, $art) as $p) self::merken(...[...self::teile($p['kennung']), $wer, $p['offen']]);
        });
    }

    /** @return array{0:int, 1:string} Zeile, Eintreten */
    private static function teile(string $kennung): array { [$plan, $ab] = explode('.', $kennung, 2); return [(int)$plan, $ab]; }

    /** Knopf „In T2med gesperrt“: genau die gezeigten Posten. Hat sich inzwischen etwas geändert, geschieht nichts. @param list<string> $gezeigt „kennung:pruef“ */
    public static function bestaetigenPosten(array $gezeigt, string $wer, array $paket): void {
        Speicher::schreiben(static function () use ($gezeigt, $wer, $paket): void {
            $offen = [];
            foreach (self::alle($paket) as $p) $offen[$p['kennung'] . ':' . $p['pruef']] = $p;
            if (!$gezeigt || array_diff($gezeigt, array_keys($offen))) throw new \InvalidArgumentException('Die Zeiten haben sich geändert, bitte noch einmal ansehen.');
            foreach ($gezeigt as $g) self::merken(...[...self::teile($offen[$g]['kennung']), $wer, $offen[$g]['offen']]);
        });
    }

    /** „Ab einem Datum“ übernimmt die Bestätigung der bisherigen Woche: Gefragt wird nur nach neuen Zeiten. */
    public static function uebernehmen(int $von, int $nach): void { Speicher::tun("INSERT OR IGNORE INTO t2med_gesperrt(plan, ab, zeiten, name, zeit) SELECT CAST(? AS INTEGER), '', zeiten, name, zeit FROM t2med_gesperrt WHERE plan = ? AND ab = ''", [$nach, $von]); }

    /** Mit der Zeile fallen auch ihre Bestätigungen weg. */
    public static function loeschen(int $plan): void { Speicher::tun('DELETE FROM t2med_gesperrt WHERE plan = ?', [$plan]); }

    /** Bestätigungen vergangener Urlaube, Quartale und Tage (Zeitplaene::aufraeumen) */
    public static function aufraeumen(): void {
        $vor = Zeit::plus(Zeit::heute(), -60);
        if (Speicher::zahl("SELECT COUNT(*) FROM t2med_gesperrt WHERE ab <> '' AND ab < ?", [$vor])) Speicher::tun("DELETE FROM t2med_gesperrt WHERE ab <> '' AND ab < ?", [$vor]);
    }
}
