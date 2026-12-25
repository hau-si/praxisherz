<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminarten mit Dauer, Takt und Anlässen, dazu ihre gewöhnliche Woche. Welche Zeiten an einem bestimmten Tag gelten, sagt Zeitplan; geschrieben werden sie in Zeitplaene.
 * Praxis → Öffnungszeiten zeigt die gewöhnliche Woche nur an (Terminzeiten). Gebraucht wird vorerst nur die eine Ressource „Praxis“ (Nummer 1).
 */
final class Terminarten {
    public const DAUER_MIN = 5;
    public const DAUER_MAX = 240;
    public const LUFT_MIN = 3;
    public const LUFT_MAX = 12;
    private const PRAXIS = 1;

    /** Anlässe, die ein Patient selbst wählen darf: ohne die mit längerer eigener Dauer, denn online zählt die Dauer der Terminart. @return list<array<string,mixed>> */
    public static function anliegenOnline(array $art): array { return array_values(array_filter(self::anliegen((string)$art['kennung']), static fn(array $a): bool => (int)$a['dauer'] <= (int)$art['dauer'])); }

    /** @return list<array<string,mixed>> in der eingestellten Reihenfolge */
    public static function liste(bool $nurAktive = true): array {
        return Speicher::zeilen('SELECT * FROM terminarten' . ($nurAktive ? ' WHERE aktiv = 1' : '') . ' ORDER BY pos, name, kennung');
    }

    public static function eine(string $kennung): ?array { return Speicher::zeile('SELECT * FROM terminarten WHERE kennung = ?', [$kennung]); }

    private static function text(mixed $t, int $max): string { return is_string($t) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t)), 0, $max) : ''; }

    private static function minuten(mixed $w, string $was, int $min, int $max): int {
        $n = is_int($w) || (is_string($w) && ctype_digit(trim($w))) ? (int)$w : -1;
        if ($n < $min || $n > $max || $n % 5) throw new \InvalidArgumentException("$was: bitte $min bis $max Minuten in 5er-Schritten.");
        return $n;
    }

    /** Zeit davor und danach, Takt und Luft aus einem Formular in $n eintragen; $vonSelbst = der Takt war bisher nicht eigens eingestellt */
    private static function pausen(array $n, array $in, bool $vonSelbst): array {
        foreach (['puffer_vor' => 'Zeit davor', 'puffer_nach' => 'Zeit danach'] as $f => $was) if (array_key_exists($f, $in)) $n[$f] = self::minuten($in[$f], $was, 0, 60);
        // Ohne eigene Angabe (oder mit leerem Feld) folgt ein Termin auf den anderen, samt Zeit davor und danach; das bleibt so, wenn sich eines davon ändert
        if (array_key_exists('takt', $in) && $in['takt'] !== '') $n['takt'] = self::minuten($in['takt'], 'Ein Termin beginnt alle … Minuten', 5, self::DAUER_MAX);
        elseif ($vonSelbst || array_key_exists('takt', $in)) $n['takt'] = self::taktSelbst($n);
        if (array_key_exists('luft', $in)) {
            $n['luft'] = is_scalar($in['luft']) && ctype_digit(trim((string)$in['luft'])) ? (int)$in['luft'] : -1;
            if ($n['luft'] !== 0 && ($n['luft'] < self::LUFT_MIN || $n['luft'] > self::LUFT_MAX)) throw new \InvalidArgumentException('Luft lassen: bitte nach je ' . self::LUFT_MIN . ' bis ' . self::LUFT_MAX . ' Terminen.');
        }
        return $n;
    }

    /** Terminart, wie sie mit diesen Pausen wäre, ohne zu speichern (für die Vorschau) */
    public static function geaendert(array $a, array $in): array { return self::pausen($a, $in, self::taktVonSelbst($a)); }

    /**
     * Anlegen ($kennung = '') oder ändern; nur mitgegebene Felder ändern sich: name, dauer, puffer_vor, puffer_nach, takt, farbe (1–20), symbol, hinweis, luft (0 = aus oder 3–12), pos, aktiv.
     * Vergebene Termine behalten Uhrzeit und Länge. @return string Kennung
     */
    public static function speichern(\PraxisherzModul $k, string $kennung, array $in): string {
        $kennung = Speicher::schreiben(static function () use ($kennung, $in): string {
            $alt = $kennung !== '' ? self::eine($kennung) : null;
            if ($kennung !== '' && !$alt) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
            $n = $alt ?? ['name' => '', 'dauer' => 0, 'puffer_vor' => 0, 'puffer_nach' => 0, 'takt' => 0, 'farbe' => 1, 'symbol' => 'kalender', 'hinweis' => '', 'luft' => 0, 'pos' => Speicher::zahl('SELECT COALESCE(MAX(pos), -1) + 1 FROM terminarten'), 'aktiv' => 1];
            if (array_key_exists('name', $in)) $n['name'] = self::text($in['name'], 60);
            if ($n['name'] === '') throw new \InvalidArgumentException('Bitte einen Namen für die Terminart eintragen.');
            if (Speicher::zahl('SELECT COUNT(*) FROM terminarten WHERE lower(name) = lower(?) AND kennung <> ?', [$n['name'], $kennung])) throw new \InvalidArgumentException('Eine Terminart mit diesem Namen gibt es schon.');
            $vonSelbst = !$alt || self::taktVonSelbst($n);
            if (array_key_exists('dauer', $in) || !$alt) $n['dauer'] = self::minuten($in['dauer'] ?? null, 'Dauer', self::DAUER_MIN, self::DAUER_MAX);
            $n = self::pausen($n, $in, $vonSelbst);
            if (array_key_exists('farbe', $in)) $n['farbe'] = max(1, min(20, (int)$in['farbe']));
            if (array_key_exists('symbol', $in)) $n['symbol'] = is_string($in['symbol']) && preg_match('/^[a-z0-9-]{1,30}$/D', $in['symbol']) ? $in['symbol'] : 'kalender';
            if (array_key_exists('hinweis', $in)) $n['hinweis'] = self::text($in['hinweis'], 120);
            // Der Hinweis steht in der SMS. Der Name der Terminart verriete den Grund des Termins.
            if ($n['hinweis'] !== '' && mb_stripos($n['hinweis'], $n['name']) !== false) throw new \InvalidArgumentException('Der Hinweis steht in der SMS. Bitte dort den Namen der Terminart weglassen.');
            if (array_key_exists('pos', $in)) $n['pos'] = max(0, min(999, (int)$in['pos']));
            if (array_key_exists('aktiv', $in)) $n['aktiv'] = $in['aktiv'] ? 1 : 0;
            $werte = [$n['name'], $n['dauer'], $n['puffer_vor'], $n['puffer_nach'], $n['takt'], $n['farbe'], $n['symbol'], $n['hinweis'], $n['luft'], $n['pos'], $n['aktiv']];
            if ($alt) {
                Speicher::tun('UPDATE terminarten SET name=?, dauer=?, puffer_vor=?, puffer_nach=?, takt=?, farbe=?, symbol=?, hinweis=?, luft=?, pos=?, aktiv=? WHERE kennung = ?', [...$werte, $kennung]);
                Verschieben::speichern($kennung, $in); Anruf::speichern($kennung, $in);
                return $kennung;
            }
            $neu = 't' . bin2hex(random_bytes(5));
            Speicher::tun('INSERT INTO terminarten(name, dauer, puffer_vor, puffer_nach, takt, farbe, symbol, hinweis, luft, pos, aktiv, kennung, nr) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$werte, $neu, self::nummer()]);
            Speicher::tun('INSERT INTO bedarf(terminart, gruppe, ressource) VALUES(?, 1, ?)', [$neu, self::PRAXIS]);
            Speicher::tun("INSERT INTO zeitplaene(terminart, regel) VALUES(?, 'normal')", [$neu]);
            Verschieben::speichern($neu, $in); Anruf::speichern($neu, $in);
            return $neu;
        });
        Terminzeiten::schreiben($k);
        return $kennung;
    }

    /** Nächste feste Nummer einer Terminart (Spalte nr, einzige Nummer nach außen): nie zweimal, auch nicht nach dem Löschen. Im Link der SMS stünden 62 und 63 als „-“ und „_“ am Ende und
     *  gehörten für manches Handy nicht mehr zur Adresse; ab 64 passt sie nicht mehr hinein. */
    private static function nummer(): int {
        $nr = max((int)Speicher::wert('terminart_nr'), Speicher::zahl('SELECT COALESCE(MAX(nr), 0) FROM terminarten')) + 1;
        if ($nr === 62 || $nr === 63) $nr = 64;
        Speicher::setzen('terminart_nr', (string)$nr);
        return $nr;
    }

    /** Abstand zweier Beginne ohne eigene Angabe: Zeit davor + Dauer + Zeit danach */
    public static function taktSelbst(array $a): int { return (int)$a['puffer_vor'] + (int)$a['dauer'] + (int)$a['puffer_nach']; }
    public static function taktVonSelbst(array $a): bool { return (int)$a['takt'] === self::taktSelbst($a); }

    /** Die gewöhnliche Woche, wie sie an diesem Tag ('' = heute) gilt, ohne andere Zeiten an einzelnen Tagen, rund um den Urlaub oder am Quartal. @return array<string, list<array{0:int,1:int}>> Schlüssel mo … so */
    public static function zeiten(string $kennung, string $tag = ''): array { return Zeitplan::woche($kennung, $tag !== '' ? $tag : Zeit::heute()); }

    /** Höchstzahl je Zeitraum (null = keine); sie gilt für alle Zeiträume dieser Terminart. */
    public static function hoechstens(string $kennung): ?int {
        $z = Speicher::zeile('SELECT hoechstens FROM fenster_arten WHERE terminart = ? ORDER BY fenster LIMIT 1', [$kennung]);
        return $z && $z['hoechstens'] !== null ? (int)$z['hoechstens'] : null;
    }

    /**
     * Zeiten der gewöhnlichen Woche speichern, z. B. ['mo' => '10-11', 'mi' => '8-9']; fehlende Tage = keine Termine. $hoechstens = so viele je Zeitraum (null = so viele wie passen).
     * Vergebene Termine bleiben unverändert stehen (siehe Termine::klaeren). Andere Zeiten: Zeitplaene.
     */
    public static function zeitenSpeichern(\PraxisherzModul $k, string $kennung, array $texte, ?int $hoechstens = null, string $wer = ''): void {
        if ($hoechstens !== null && ($hoechstens < 1 || $hoechstens > 200)) throw new \InvalidArgumentException('Höchstzahl: bitte 1 bis 200 oder leer lassen.');
        Zeitplaene::speichern($k, $kennung, 'normal', ['zeit' => $texte], $wer, 0, $hoechstens);
    }

    /** Kurzer Wortlaut der gewöhnlichen Woche, gleiche Tage zusammengefasst: „Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00“; '' = keine. */
    public static function zeitenText(string $kennung): string { return Zeitplan::text(self::zeiten($kennung)); }

    /** Zeiten außerhalb der Sprechzeiten (erlaubt, nur ein Hinweis). $tag '' = je Wochentag, sonst genau dieser Tag (Sonderöffnung). @param array<string, list<array{0:int,1:int}>> $zeiten @return list<string> „Montag 07:00–08:00“ */
    public static function ausserSprechzeit(array $paket, array $zeiten, string $tag = ''): array {
        $sprech = is_array($paket['woche']['sprech'] ?? null) ? $paket['woche']['sprech'] : [];
        $o = [];
        if (array_filter($sprech)) foreach ($zeiten as $t => $z) foreach ($z as [$von, $bis]) {
            if (!array_filter($tag !== '' ? Oeffnung::tag($paket, $tag)['sprech'] ?? [] : Zeit::ausPaket($sprech[$t] ?? []), static fn(array $f): bool => $von >= $f[0] && $bis <= $f[1])) $o[] = ($tag !== '' ? '' : Zeit::TAGE[$t] . ' ') . Zeit::uhr($von) . '–' . Zeit::uhr($bis);
        }
        return $o;
    }

    /** Die gewöhnliche Woche außerhalb der Sprechzeiten. @return list<string> */
    public static function ausserhalb(array $paket, string $kennung): array { return self::ausserSprechzeit($paket, self::zeiten($kennung)); }

    /** Name für einen Satz in der Mehrzahl: „Akuttermine“, sonst „Termine „Blutabnahme““ */
    public static function mehrzahl(string $name): string { return str_ends_with(mb_strtolower($name), 'termin') ? $name . 'e' : 'Termine „' . $name . '“'; }

    // ---- Anlässe zum Antippen ---------------------------------------------------------------------------------------

    /** @return list<array<string,mixed>> Anlässe dieser Terminart (terminart leer = für alle) */
    public static function anliegen(string $kennung = '', bool $nurAktive = true): array {
        return Speicher::zeilen('SELECT id, name, symbol, terminart, pos, aktiv, dauer, bogen, bogen_titel FROM anliegen WHERE (? = \'\' OR terminart = ? OR terminart IS NULL)' . ($nurAktive ? ' AND aktiv = 1' : '') . ' ORDER BY pos, id', [$kennung, $kennung]);
    }

    /** Dauer eines Termins mit diesen Anlässen: die längste, die einer von ihnen verlangt, sonst die der Terminart. @param list<int> $anliegen */
    public static function dauer(array $art, array $anliegen): int {
        $n = $anliegen ? Speicher::zahl('SELECT COALESCE(MAX(dauer), 0) FROM anliegen WHERE (terminart = ? OR terminart IS NULL) AND id IN (SELECT value FROM json_each(?))', [$art['kennung'] ?? '', json_encode(array_values($anliegen))]) : 0;
        return $n ?: (int)($art['dauer'] ?? 0);
    }

    /** Anlass anlegen ($id = 0) oder ändern: name, symbol, terminart ('' = alle), pos, aktiv, dauer ('' = wie die Terminart), bogen ('' = keiner). */
    public static function anliegenSpeichern(int $id, array $in): int {
        $name = self::text($in['name'] ?? null, 60);
        if ($name === '') throw new \InvalidArgumentException('Bitte den Anlass eintragen.');
        $art = is_string($in['terminart'] ?? null) && $in['terminart'] !== '' ? $in['terminart'] : null;
        if ($art !== null && !self::eine($art)) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $symbol = is_string($in['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,30}$/D', $in['symbol']) ? $in['symbol'] : 'notiz';
        $da = $id > 0 ? Speicher::zeile('SELECT dauer, bogen, bogen_titel FROM anliegen WHERE id = ?', [$id]) : null;
        $dauer = !array_key_exists('dauer', $in) ? $da['dauer'] ?? null : (trim((string)$in['dauer']) === '' ? null : self::minuten($in['dauer'], 'Dauer dieses Anlasses', self::DAUER_MIN, self::DAUER_MAX));
        [$bogen, $titel] = [$da['bogen'] ?? null, (string)($da['bogen_titel'] ?? '')];
        if (array_key_exists('bogen', $in) && (string)$in['bogen'] !== (string)$bogen) {
            $b = Terminbogen::liste()[(int)$in['bogen']] ?? null;
            if ((string)$in['bogen'] !== '' && !$b) throw new \InvalidArgumentException('Diesen Fragebogen gibt es nicht mehr oder er ist ausgeschaltet.');
            [$bogen, $titel] = $b ? [$b['id'], $b['titel']] : [null, ''];
        }
        $w = [$name, $symbol, $art, max(0, min(999, (int)($in['pos'] ?? 0))), ($in['aktiv'] ?? true) ? 1 : 0, $dauer, $bogen, $titel];
        if ($id > 0) {
            if (!Speicher::tun('UPDATE anliegen SET name = ?, symbol = ?, terminart = ?, pos = ?, aktiv = ?, dauer = ?, bogen = ?, bogen_titel = ? WHERE id = ?', [...$w, $id])) throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
            return $id;
        }
        if (Speicher::zahl('SELECT COUNT(*) FROM anliegen') >= 150) throw new \InvalidArgumentException('Höchstens 150 Anlässe.');
        Speicher::tun('INSERT INTO anliegen(name, symbol, terminart, pos, aktiv, dauer, bogen, bogen_titel) VALUES(?, ?, ?, ?, ?, ?, ?, ?)', $w);
        return (int)Speicher::pdo()->lastInsertId();
    }

    /** Löschen; steht der Anlass noch an einem Termin, wird er nur ausgeschaltet. @return bool true = gelöscht */
    public static function anliegenLoeschen(int $id): bool {
        return Speicher::schreiben(static function () use ($id): bool {
            if (Speicher::zahl('SELECT COUNT(*) FROM termin_anliegen WHERE anliegen = ?', [$id])) { Speicher::tun('UPDATE anliegen SET aktiv = 0 WHERE id = ?', [$id]); return false; }
            Speicher::tun('DELETE FROM anliegen_woerter WHERE anliegen = ?', [$id]);
            return Speicher::tun('DELETE FROM anliegen WHERE id = ?', [$id]) > 0;
        });
    }
}
