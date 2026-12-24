<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminarten mit Dauer, Zeiten je Wochentag und Anlässen. Diese Stelle führt die Zeiten allein; Praxis → Öffnungszeiten zeigt sie nur an (Terminzeiten).
 * Bis die Wochenmuster kommen, gibt es nur das Muster „normal“ und die eine Ressource „Praxis“ (Nummer 1).
 */
final class Terminarten {
    public const MUSTER = 'normal';
    public const DAUER_MIN = 5;
    public const DAUER_MAX = 240;
    public const LUFT_MIN = 3;
    public const LUFT_MAX = 12;
    private const PRAXIS = 1;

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
            $dauerAlt = (int)$n['dauer'];
            if (array_key_exists('dauer', $in) || !$alt) $n['dauer'] = self::minuten($in['dauer'] ?? null, 'Dauer', self::DAUER_MIN, self::DAUER_MAX);
            foreach (['puffer_vor' => 'Zeit davor', 'puffer_nach' => 'Zeit danach'] as $f => $was) if (array_key_exists($f, $in)) $n[$f] = self::minuten($in[$f], $was, 0, 60);
            // Ohne eigene Angabe beginnt alle „Dauer“ Minuten ein Termin, auch nach einer Änderung der Dauer
            if (array_key_exists('takt', $in)) $n['takt'] = self::minuten($in['takt'], 'Takt', 5, self::DAUER_MAX);
            elseif (!$alt || ((int)$n['takt'] === $dauerAlt)) $n['takt'] = $n['dauer'];
            if (array_key_exists('farbe', $in)) $n['farbe'] = max(1, min(20, (int)$in['farbe']));
            if (array_key_exists('symbol', $in)) $n['symbol'] = is_string($in['symbol']) && preg_match('/^[a-z0-9-]{1,30}$/D', $in['symbol']) ? $in['symbol'] : 'kalender';
            if (array_key_exists('hinweis', $in)) $n['hinweis'] = self::text($in['hinweis'], 120);
            // Der Hinweis steht in der SMS. Der Name der Terminart verriete den Grund des Termins.
            if ($n['hinweis'] !== '' && mb_stripos($n['hinweis'], $n['name']) !== false) throw new \InvalidArgumentException('Der Hinweis steht in der SMS. Bitte dort den Namen der Terminart weglassen.');
            if (array_key_exists('luft', $in)) {
                $n['luft'] = is_scalar($in['luft']) && ctype_digit(trim((string)$in['luft'])) ? (int)$in['luft'] : -1;
                if ($n['luft'] !== 0 && ($n['luft'] < self::LUFT_MIN || $n['luft'] > self::LUFT_MAX)) throw new \InvalidArgumentException('Luft lassen: bitte nach je ' . self::LUFT_MIN . ' bis ' . self::LUFT_MAX . ' Terminen.');
            }
            if (array_key_exists('pos', $in)) $n['pos'] = max(0, min(999, (int)$in['pos']));
            if (array_key_exists('aktiv', $in)) $n['aktiv'] = $in['aktiv'] ? 1 : 0;
            $werte = [$n['name'], $n['dauer'], $n['puffer_vor'], $n['puffer_nach'], $n['takt'], $n['farbe'], $n['symbol'], $n['hinweis'], $n['luft'], $n['pos'], $n['aktiv']];
            if ($alt) {
                Speicher::tun('UPDATE terminarten SET name=?, dauer=?, puffer_vor=?, puffer_nach=?, takt=?, farbe=?, symbol=?, hinweis=?, luft=?, pos=?, aktiv=? WHERE kennung = ?', [...$werte, $kennung]);
                return $kennung;
            }
            $neu = 't' . bin2hex(random_bytes(5));
            Speicher::tun('INSERT INTO terminarten(name, dauer, puffer_vor, puffer_nach, takt, farbe, symbol, hinweis, luft, pos, aktiv, kennung) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [...$werte, $neu]);
            Speicher::tun('INSERT INTO bedarf(terminart, gruppe, ressource) VALUES(?, 1, ?)', [$neu, self::PRAXIS]);
            return $neu;
        });
        Terminzeiten::schreiben($k);
        return $kennung;
    }

    /** Zeiten je Wochentag. @return array<string, list<array{0:int,1:int}>> Schlüssel mo … so */
    public static function zeiten(string $kennung): array {
        $o = array_fill_keys(array_keys(Zeit::TAGE), []);
        $tage = array_keys(Zeit::TAGE);
        foreach (Speicher::zeilen('SELECT f.wochentag, f.von, f.bis FROM fenster f JOIN fenster_arten a ON a.fenster = f.id WHERE f.muster = ? AND a.terminart = ? ORDER BY f.wochentag, f.von', [self::MUSTER, $kennung]) as $z)
            $o[$tage[(int)$z['wochentag'] - 1]][] = [(int)$z['von'], (int)$z['bis']];
        return $o;
    }

    /** Höchstzahl je Zeitraum (null = keine). */
    public static function hoechstens(string $kennung): ?int {
        $z = Speicher::zeile('SELECT a.hoechstens FROM fenster_arten a JOIN fenster f ON f.id = a.fenster WHERE a.terminart = ? AND f.muster = ? ORDER BY f.id LIMIT 1', [$kennung, self::MUSTER]);
        return $z && $z['hoechstens'] !== null ? (int)$z['hoechstens'] : null;
    }

    /**
     * Zeiten je Wochentag speichern, z. B. ['mo' => '10-11', 'mi' => '8-9']; fehlende Tage = keine Termine. $hoechstens = so viele je Zeitraum (null = so viele wie passen).
     * Vergebene Termine bleiben unverändert stehen (siehe Termine::klaeren).
     */
    public static function zeitenSpeichern(\PraxisherzModul $k, string $kennung, array $texte, ?int $hoechstens = null): void {
        if ($hoechstens !== null && ($hoechstens < 1 || $hoechstens > 200)) throw new \InvalidArgumentException('Höchstzahl: bitte 1 bis 200 oder leer lassen.');
        $neu = [];
        foreach (Zeit::TAGE as $t => $name) {
            try { $neu[$t] = Zeit::zeitraeume(is_string($texte[$t] ?? null) ? $texte[$t] : ''); }
            catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException($name . ': ' . $e->getMessage()); }
        }
        $geaendert = Speicher::schreiben(static function () use ($kennung, $neu, $hoechstens): bool {
            $art = self::eine($kennung);
            if (!$art) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
            foreach ($neu as $t => $z) foreach ($z as [$von, $bis]) if ($bis - $von < (int)$art['dauer']) throw new \InvalidArgumentException(Zeit::TAGE[$t] . ': Der Zeitraum ist kürzer als ein Termin (' . $art['dauer'] . ' Minuten).');
            if (self::zeiten($kennung) === $neu && self::hoechstens($kennung) === $hoechstens) return false;
            $anders = self::zeiten($kennung) !== $neu;
            foreach (array_keys(Zeit::TAGE) as $i => $t) {
                // Vorhandene Zeiträume behalten ihre Nummer, damit die gezählten Termine („höchstens“) dazu passen
                $da = array_map('intval', array_column(Speicher::zeilen('SELECT f.id FROM fenster f JOIN fenster_arten a ON a.fenster = f.id WHERE f.muster = ? AND a.terminart = ? AND f.wochentag = ? ORDER BY f.von', [self::MUSTER, $kennung, $i + 1]), 'id'));
                foreach ($neu[$t] as $n => [$von, $bis]) {
                    if (isset($da[$n])) { Speicher::tun('UPDATE fenster SET von = ?, bis = ? WHERE id = ?', [$von, $bis, $da[$n]]); continue; }
                    Speicher::tun('INSERT INTO fenster(muster, ressource, wochentag, von, bis) VALUES(?, ?, ?, ?, ?)', [self::MUSTER, self::PRAXIS, $i + 1, $von, $bis]);
                    Speicher::tun('INSERT INTO fenster_arten(fenster, terminart) VALUES(?, ?)', [(int)Speicher::pdo()->lastInsertId(), $kennung]);
                }
                foreach (array_slice($da, count($neu[$t])) as $weg) {
                    Speicher::tun('DELETE FROM kontingent WHERE fenster = ?', [$weg]);
                    Speicher::tun('DELETE FROM fenster_arten WHERE fenster = ?', [$weg]);
                    Speicher::tun('DELETE FROM fenster WHERE id = ?', [$weg]);
                }
            }
            Speicher::tun('UPDATE fenster_arten SET hoechstens = ? WHERE terminart = ?', [$hoechstens, $kennung]);
            if ($anders) Speicher::setzen('t2med_sperren', (string)Zeit::jetzt());
            return true;
        });
        if ($geaendert) Terminzeiten::schreiben($k);
    }

    /** Kurzer Wortlaut der Zeiten, gleiche Tage zusammengefasst: „Mo Di Do Fr 10:00–11:00, Mi 08:00–09:00“; '' = keine. */
    public static function zeitenText(string $kennung): string {
        $je = [];
        foreach (self::zeiten($kennung) as $t => $z) if ($z) $je[Zeit::zeitraeumeText($z)][] = ucfirst($t);
        return implode(', ', array_map(static fn(string $zeit, array $tage): string => implode(' ', $tage) . ' ' . $zeit, array_keys($je), $je));
    }

    /** Zeiten außerhalb der Sprechzeiten (erlaubt, nur ein gelber Hinweis). @return list<string> „Montag 07:00–08:00“ */
    public static function ausserhalb(array $paket, string $kennung): array {
        $sprech = is_array($paket['woche']['sprech'] ?? null) ? $paket['woche']['sprech'] : [];
        $o = [];
        if (array_filter($sprech)) foreach (self::zeiten($kennung) as $t => $z) foreach ($z as [$von, $bis]) {
            if (!array_filter(Zeit::ausPaket($sprech[$t] ?? []), static fn(array $f): bool => $von >= $f[0] && $bis <= $f[1])) $o[] = Zeit::TAGE[$t] . ' ' . Zeit::uhr($von) . '–' . Zeit::uhr($bis);
        }
        return $o;
    }

    /** Muss nach einer Änderung noch in T2med gesperrt werden? Praxisherz kann das nicht prüfen, das Team hakt es ab. '' = nichts offen. */
    public static function t2medHinweis(): string {
        if (Speicher::wert('t2med_sperren') === '') return '';
        $t = [];
        foreach (self::liste() as $a) if (($z = self::zeitenText((string)$a['kennung'])) !== '') $t[] = $a['name'] . ': ' . $z;
        return $t ? 'Bitte diese Zeiten auch in T2med sperren: ' . implode('; ', $t) . '.' : 'Es gibt keine Terminzeiten mehr. Bitte die gesperrten Zeiten in T2med wieder freigeben.';
    }
    public static function t2medErledigt(): void { Speicher::setzen('t2med_sperren', ''); }

    // ---- Anlässe zum Antippen ---------------------------------------------------------------------------------------

    /** @return list<array<string,mixed>> Anlässe dieser Terminart (terminart leer = für alle) */
    public static function anliegen(string $kennung = '', bool $nurAktive = true): array {
        return Speicher::zeilen('SELECT id, name, symbol, terminart, pos, aktiv FROM anliegen WHERE (? = \'\' OR terminart = ? OR terminart IS NULL)' . ($nurAktive ? ' AND aktiv = 1' : '') . ' ORDER BY pos, id', [$kennung, $kennung]);
    }

    /** Anlass anlegen ($id = 0) oder ändern: name, symbol, terminart ('' = alle), pos, aktiv. */
    public static function anliegenSpeichern(int $id, array $in): int {
        $name = self::text($in['name'] ?? null, 60);
        if ($name === '') throw new \InvalidArgumentException('Bitte den Anlass eintragen.');
        $art = is_string($in['terminart'] ?? null) && $in['terminart'] !== '' ? $in['terminart'] : null;
        if ($art !== null && !self::eine($art)) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $symbol = is_string($in['symbol'] ?? null) && preg_match('/^[a-z0-9-]{1,30}$/D', $in['symbol']) ? $in['symbol'] : 'notiz';
        $w = [$name, $symbol, $art, max(0, min(999, (int)($in['pos'] ?? 0))), ($in['aktiv'] ?? true) ? 1 : 0];
        if ($id > 0) {
            if (!Speicher::tun('UPDATE anliegen SET name = ?, symbol = ?, terminart = ?, pos = ?, aktiv = ? WHERE id = ?', [...$w, $id])) throw new \InvalidArgumentException('Diesen Anlass gibt es nicht mehr.');
            return $id;
        }
        if (Speicher::zahl('SELECT COUNT(*) FROM anliegen') >= 150) throw new \InvalidArgumentException('Höchstens 150 Anlässe.');
        Speicher::tun('INSERT INTO anliegen(name, symbol, terminart, pos, aktiv) VALUES(?, ?, ?, ?, ?)', $w);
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
