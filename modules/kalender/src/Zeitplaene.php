<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Terminzeiten schreiben: „Jede Woche“ und andere Zeiten (an einem Tag, rund um den Urlaub, am Quartal, ab einem Datum). Welche gelten, sagt Zeitplan. Vergebene Termine
 * werden nie verschoben oder abgesagt; probe() nennt vorher, welche dann außerhalb liegen. $regel wie zeitplaene.regel; „ab einem Datum“ ist normal mit dem Feld ab.
 */
final class Zeitplaene {
    /** So viele Tage voraus */
    public const VORAUS = 366;
    private const TAGE_JE_ART = 60;
    private const STAENDE_JE_ART = 3;
    public const WOCHEN_MAX = 4;

    /**
     * Angaben eines Formulars prüfen. $in: zeit[mo … so] (beim Tag ein Feld zeiten), wochen, ab. $zeile = vorhandene Zeile, 0 = neue (oder „Jede Woche“, wenn ab fehlt).
     * @return array{art:array<string,mixed>, id:int, regel:string, ab:string, wochen:int, zeiten:array<string, list<array{0:int,1:int}>>}
     */
    private static function pruefen(string $kennung, string $regel, array $in, int $zeile, array $paket): array {
        $art = Terminarten::eine($kennung) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        if (!in_array($regel, Zeitplan::RANG, true)) throw new \InvalidArgumentException('Bitte wählen, wann die anderen Zeiten gelten.');
        $heute = Zeit::heute();
        $da = $zeile ? Zeitplan::einer($zeile) : null;
        if ($zeile && (!$da || $da['terminart'] !== $kennung || $da['regel'] !== $regel)) throw new \InvalidArgumentException('Diese Zeile gibt es nicht mehr. Bitte die Seite neu laden.');
        $ab = ''; $wochen = 0;
        if ($regel === 'tag' || ($regel === 'normal' && (array_key_exists('ab', $in) || ($da && $da['ab'] > $heute)))) {
            $ab = Zeit::tag($in['ab'] ?? $da['ab'] ?? null) ?? throw new \InvalidArgumentException($regel === 'tag' ? 'Bitte den Tag angeben.' : 'Bitte das Datum angeben.');
            if ($regel === 'tag' ? $ab < $heute : $ab <= $heute) throw new \InvalidArgumentException($regel === 'tag' ? 'Dieser Tag ist schon vorbei.' : 'Bitte ein Datum ab morgen wählen. Was heute schon gelten soll, ändern Sie bei „Jede Woche“.');
            if ($ab > Zeit::plus($heute, self::VORAUS)) throw new \InvalidArgumentException('Andere Zeiten gehen höchstens ein Jahr voraus.');
        } elseif ($regel !== 'normal') {
            $w = $in['wochen'] ?? $da['wochen'] ?? 1;
            $wochen = is_scalar($w) && ctype_digit((string)$w) ? (int)$w : 0;
            if ($wochen < 1 || $wochen > self::WOCHEN_MAX) throw new \InvalidArgumentException('Bitte 1 bis ' . self::WOCHEN_MAX . ' Wochen wählen.');
        }
        $zeiten = array_fill_keys(array_keys(Zeit::TAGE), []);
        if ($regel === 'tag') {
            $lage = Oeffnung::tag($paket, $ab);
            if ($lage['zu'] !== '') throw new \InvalidArgumentException('An diesem Tag ist die Praxis geschlossen (' . $lage['zu'] . '). ' . (Oeffnung::feiertag($paket, $ab) !== null ? 'Am Feiertag geht nur Einschieben.' : 'Bitte zuerst unter Praxis → Öffnungszeiten öffnen.'));
            $zeiten[array_keys(Zeit::TAGE)[Zeit::wochentag($ab) - 1]] = Zeit::zeitraeume(is_string($in['zeiten'] ?? null) ? $in['zeiten'] : '');
        } else foreach (Zeit::TAGE as $t => $name) {
            try { $zeiten[$t] = Zeit::zeitraeume(is_string($in['zeit'][$t] ?? null) ? $in['zeit'][$t] : ''); }
            catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException($name . ': ' . $e->getMessage()); }
        }
        foreach ($zeiten as $t => $z) foreach ($z as [$von, $bis]) if ($bis - $von < (int)$art['dauer']) throw new \InvalidArgumentException(($regel === 'tag' ? '' : Zeit::TAGE[$t] . ': ') . 'Der Zeitraum ist kürzer als ein Termin (' . $art['dauer'] . ' Minuten).');
        $id = $zeile ?: ($regel === 'normal' && $ab === '' ? Zeitplan::normal($kennung, $heute) : (int)(Speicher::zeile('SELECT id FROM zeitplaene WHERE terminart = ? AND regel = ? AND ab = ?', [$kennung, $regel, $ab])['id'] ?? 0));
        return ['art' => $art, 'id' => $id, 'regel' => $regel, 'ab' => $ab, 'wochen' => $wochen, 'zeiten' => $zeiten];
    }

    /**
     * Speichern; dieselbe Zeile zweimal angelegt (zwei Personen) ist eine Zeile. $hoechstens = Höchstzahl je Zeitraum für alle Zeilen dieser Terminart, false = bleibt. @return int Nummer der Zeile
     */
    public static function speichern(\PraxisherzModul $k, string $art, string $regel, array $in, string $wer, int $zeile = 0, int|null|false $hoechstens = false): int {
        $paket = Oeffnung::paket($k);
        $id = Speicher::schreiben(static function () use ($art, $regel, $in, $wer, $zeile, $hoechstens, $paket): int {
            $p = self::pruefen($art, $regel, $in, $zeile, $paket);
            $stand = $regel === 'normal' && $p['ab'] === '';                                          // „Jede Woche“ behält, seit wann sie gilt
            $da = $p['id'] ? Zeitplan::einer($p['id']) : null;
            if ($da && !$stand && $da['ab'] !== $p['ab'] && Speicher::zahl('SELECT COUNT(*) FROM zeitplaene WHERE terminart = ? AND regel = ? AND ab = ?', [$art, $regel, $p['ab']])) throw new \InvalidArgumentException('Für dieses Datum gibt es schon eine Zeile.');
            if (!$da && $regel === 'tag' && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE terminart = ? AND regel = 'tag' AND ab >= ?", [$art, Zeit::heute()]) >= self::TAGE_JE_ART) throw new \InvalidArgumentException('Höchstens ' . self::TAGE_JE_ART . ' einzelne Tage je Terminart. Bitte zuerst alte löschen.');
            if (!$da && $regel === 'normal' && !$stand && Speicher::zahl("SELECT COUNT(*) FROM zeitplaene WHERE terminart = ? AND regel = 'normal' AND ab > ?", [$art, Zeit::heute()]) >= self::STAENDE_JE_ART) throw new \InvalidArgumentException('Höchstens ' . self::STAENDE_JE_ART . ' kommende Daten je Terminart. Bitte zuerst eines löschen.');
            $grenze = $hoechstens === false ? Terminarten::hoechstens($art) : $hoechstens;
            if ($da) Speicher::tun('UPDATE zeitplaene SET ab = ?, wochen = ?, wer = ?, zeit = ? WHERE id = ?', [$stand ? $da['ab'] : $p['ab'], $p['wochen'], mb_substr($wer, 0, 120), Zeit::jetzt(), $id = (int)$da['id']]);
            else {
                $vorher = Zeitplan::normal($art, $p['ab'] !== '' ? $p['ab'] : Zeit::heute());
                Speicher::tun('INSERT INTO zeitplaene(terminart, regel, ab, wochen, wer, zeit) VALUES(?, ?, ?, ?, ?, ?)', [$art, $regel, $p['ab'], $p['wochen'], mb_substr($wer, 0, 120), Zeit::jetzt()]);
                $id = (int)Speicher::pdo()->lastInsertId();
                if ($regel === 'normal') T2medSperre::uebernehmen($vorher, $id);
            }
            self::zeitraeume($id, $art, $p['zeiten']);
            Speicher::tun('UPDATE fenster_arten SET hoechstens = ? WHERE terminart = ?', [$grenze, $art]);
            return $id;
        });
        Terminzeiten::schreiben($k);
        return $id;
    }

    /** Zeiträume einer Zeile setzen: Vorhandene behalten der Reihe nach ihre Nummer, damit die gezählten Termine („höchstens“) dazu passen. */
    private static function zeitraeume(int $plan, string $art, array $zeiten): void {
        foreach (array_keys(Zeit::TAGE) as $i => $t) {
            $da = array_column(Zeitplan::vonPlan($plan, $art, $i + 1), 'id');
            foreach ($zeiten[$t] as $n => [$von, $bis]) {
                if (isset($da[$n])) { Speicher::tun('UPDATE fenster SET von = ?, bis = ? WHERE id = ?', [$von, $bis, $da[$n]]); continue; }
                Speicher::tun("INSERT INTO fenster(muster, ressource, wochentag, von, bis, plan) VALUES('normal', 0, ?, ?, ?, ?)", [$i + 1, $von, $bis, $plan]);
                Speicher::tun('INSERT INTO fenster_arten(fenster, terminart) VALUES(?, ?)', [(int)Speicher::pdo()->lastInsertId(), $art]);
            }
            self::fensterWeg(array_slice($da, count($zeiten[$t])));
        }
    }

    /** @param list<int> $ids */
    private static function fensterWeg(array $ids): void {
        foreach ($ids as $id) foreach (['DELETE FROM kontingent WHERE fenster = ?', 'DELETE FROM fenster_arten WHERE fenster = ?', 'DELETE FROM fenster WHERE id = ?'] as $sql) Speicher::tun($sql, [$id]);
    }

    private static function weg(int $id): void {
        self::fensterWeg(array_map('intval', array_column(Speicher::zeilen('SELECT id FROM fenster WHERE plan = ?', [$id]), 'id')));
        T2medSperre::loeschen($id);
        Speicher::tun('DELETE FROM zeitplaene WHERE id = ?', [$id]);
    }

    /** Zeile löschen; vergebene Termine bleiben. „Jede Woche“ bleibt immer. @return string Kennung der Terminart */
    public static function loeschen(\PraxisherzModul $k, int $id): string {
        $art = Speicher::schreiben(static function () use ($id): string {
            $p = Zeitplan::einer($id) ?? throw new \InvalidArgumentException('Diese Zeile ist schon gelöscht.');
            if ($p['regel'] === 'normal' && $p['ab'] <= Zeit::heute()) throw new \InvalidArgumentException('„Jede Woche“ lässt sich nicht löschen. Leere Felder heißen: keine Termine.');
            self::weg($id);
            return (string)$p['terminart'];
        });
        Terminzeiten::schreiben($k);
        return $art;
    }

    // ---- An einem Tag -------------------------------------------------------------------------------------------------

    /** „Andere Zeiten an diesem Tag“: je Terminart ein Text; steht dort, was ohnehin gälte, entsteht keine Ausnahme. @param array<string, mixed> $texte Kennung → Zeiten @return int geänderte Terminarten */
    public static function tagSetzen(\PraxisherzModul $k, string $tag, array $texte, string $wer): int {
        $paket = Oeffnung::paket($k);
        return Speicher::schreiben(static function () use ($k, $tag, $texte, $wer, $paket): int {
            $n = 0;
            foreach (Terminarten::liste() as $a) {
                $art = (string)$a['kennung'];
                if (!is_string($texte[$art] ?? null)) continue;
                try {
                    $neu = Zeit::zeitraeume($texte[$art]);
                    if ($neu === array_map(static fn(array $f): array => [$f['von'], $f['bis']], Zeitplan::fenster($art, $tag, $paket))) continue;
                    $da = Speicher::zahl("SELECT id FROM zeitplaene WHERE terminart = ? AND regel = 'tag' AND ab = ?", [$art, $tag]);
                    if ($da && $neu === self::sonst($art, $tag, $paket)) self::weg($da); else self::speichern($k, $art, 'tag', ['ab' => $tag, 'zeiten' => $texte[$art]], $wer);
                } catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException((count(Terminarten::liste()) > 1 ? $a['name'] . ': ' : '') . $e->getMessage()); }
                $n++;
            }
            return $n;
        });
    }

    /** Was gälte an diesem Tag ohne eigene Tageszeiten? @return list<array{0:int,1:int}> */
    public static function sonst(string $art, string $tag, array $paket): array {
        $p = Zeitplan::waehlen(array_values(array_filter(Zeitplan::plaene($art), static fn(array $x): bool => $x['regel'] !== 'tag')), $tag, $paket);
        return array_map(static fn(array $f): array => [$f['von'], $f['bis']], Zeitplan::vonPlan($p['plan'], $art, Zeit::wochentag($tag)));
    }

    /** „Wieder wie immer“: alle eigenen Zeiten dieses Tages löschen. @return int Zahl der Terminarten */
    public static function tagWieImmer(\PraxisherzModul $k, string $tag): int {
        if ($tag < Zeit::heute()) throw new \InvalidArgumentException('Dieser Tag ist schon vorbei.');
        return Speicher::schreiben(static function () use ($tag): int {
            $ids = array_column(Speicher::zeilen("SELECT id FROM zeitplaene WHERE regel = 'tag' AND ab = ?", [$tag]), 'id');
            foreach ($ids as $id) self::weg((int)$id);
            return count($ids);
        });
    }

    // ---- Vorschau -----------------------------------------------------------------------------------------------------

    /**
     * Was bedeuten diese Angaben? Schreibt nie. satz = [davor, fett, danach]; zeilen = was sonst zu wissen ist; naechstes = nächstes Eintreten; fehler = Angaben gehen so nicht.
     * @return array{satz:array{0:string,1:string,2:string}, zeilen:list<string>, naechstes:string, fehler:string}
     */
    public static function probe(string $kennung, string $regel, array $in, array $paket, int $zeile = 0): array {
        $o = ['satz' => ['', '', ''], 'zeilen' => [], 'naechstes' => '', 'fehler' => ''];
        try { $p = self::pruefen($kennung, $regel, $in, $zeile, $paket); } catch (\InvalidArgumentException $e) { return ['fehler' => $e->getMessage()] + $o; }
        $o['naechstes'] = self::naechstes($regel, $p['wochen'], $paket);
        $art = $p['art'];
        $keine = 'keine ' . Terminarten::mehrzahl((string)$art['name']);
        $n = Zeitplan::zahl($art, $p['zeiten']);
        if ($regel === 'tag') {
            $sonst = Zeitplan::zahl($art, [self::sonst($kennung, $p['ab'], $paket)]);
            $o['satz'] = !$n && !$sonst ? ['', '', ''] : ($n === 0 ? ['Leer: An diesem Tag gibt es ', $keine, '.'] : [$n === 1 ? 'Das ist ' : 'Das sind ', ($n === 1 ? '1 Termin' : $n . ' Termine') . ' an diesem Tag' . ($n === $sonst ? '' : ' statt ' . ($sonst ?: 'keinem')), $n === $sonst ? ', so viele wie sonst.' : '.']);
        } else {
            $sonst = Zeitplan::zahl($art, Zeitplan::woche($kennung, $p['ab'] !== '' ? Zeit::plus($p['ab'], -1) : Zeit::heute()));
            $wann = $regel === 'normal' ? ($p['ab'] === '' ? 'Es' : 'Ab ' . Zeit::tagMonat($p['ab'])) : Zeitplan::WIEDER[$regel];
            $o['satz'] = $n === 0 ? ['Alle Tage leer: ' . $wann . ' gibt es ', $keine, '.'] : [$n === 1 ? 'Das ist ' : 'Das sind ', ($n === 1 ? '1 Termin' : $n . ' Termine') . ' in der Woche' . ($n === $sonst || !$sonst ? '' : ' statt ' . $sonst), '.'];
            if ($n === 0 && $wann === 'Es') $o['satz'] = ['Alle Tage leer: Es gibt ', $keine, '.'];
        }
        if ($weg = self::ausserhalb($p, $paket)) $o['zeilen'][] = $weg;
        $sprech = Terminarten::ausserSprechzeit($paket, $p['zeiten'], $regel === 'tag' ? $p['ab'] : '');
        if ($sprech) $o['zeilen'][] = implode(' und ', array_filter([implode(', ', array_slice($sprech, 0, -1)), end($sprech)])) . (count($sprech) === 1 ? ' liegt' : ' liegen') . ' außerhalb der Sprechzeiten. Das ist erlaubt.';
        return $o;
    }

    /** „Nächstes Mal: Mo 22. bis Fr 26. Februar.“ für wiederkehrende Ausnahmen, sonst '' */
    public static function naechstes(string $regel, int $wochen, array $paket): string {
        if (!isset(Zeitplan::WIEDER[$regel])) return '';
        $s = Kalendertage::naechstes($regel, $wochen, $paket);
        if (!$s) return 'Zurzeit ist kein Praxisurlaub eingetragen. Es gilt ab dem nächsten.';
        return ($s['von'] <= Zeit::heute() ? 'Gilt gerade: ' : 'Nächstes Mal: ') . self::wann($regel, $s, $paket) . '.';
    }

    /** „Mo 22. bis Fr 26. Februar“; rund um den Urlaub nur die Praxistage, am Quartal alle Tage. @param array{von:string, bis:string} $s */
    public static function wann(string $regel, array $s, array $paket): string { return str_starts_with($regel, 'quartal') ? Kalendertage::spanne($s['von'], $s['bis']) : Kalendertage::praxisspanne($s, $paket); }

    /** „2 vergebene Termine liegen dann außerhalb und bleiben: Mi 13.01., 08:00 und 08:05.“ */
    private static function ausserhalb(array $p, array $paket): string {
        $neu = ['id' => $p['id'] ?: -1, 'terminart' => $p['art']['kennung'], 'regel' => $p['regel'], 'ab' => $p['ab'], 'wochen' => $p['wochen']];
        $plaene = [$neu, ...array_filter(Zeitplan::plaene((string)$p['art']['kennung']), static fn(array $x): bool => (int)$x['id'] !== $neu['id'])];
        usort($plaene, static fn(array $a, array $b): int => $b['ab'] <=> $a['ab']);
        $je = []; $gilt = []; $n = 0;
        foreach (Speicher::zeilen("SELECT tag, beginn FROM termine WHERE terminart = ? AND eingeschoben = 0 AND stand IN ('vorgemerkt', 'gebucht') AND ende > CAST(? AS INTEGER) ORDER BY beginn, id", [$p['art']['kennung'], Zeit::jetzt()]) as $t) {
            $tag = (string)$t['tag']; $m = Zeit::minuteVon((int)$t['beginn']);
            if (($gilt[$tag] ??= Zeitplan::waehlen($plaene, $tag, $paket)['plan']) !== $neu['id']) continue;
            if (array_filter($p['zeiten'][array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]], static fn(array $z): bool => $m >= $z[0] && $m < $z[1])) continue;
            $je[$tag][] = Zeit::uhr($m); $n++;
        }
        if (!$n) return '';
        $o = []; $gezeigt = 0;
        foreach ($je as $tag => $uhren) {
            if ($gezeigt >= 6) break;
            $uhren = array_slice($uhren, 0, 6 - $gezeigt); $gezeigt += count($uhren);
            $o[] = Zeit::kurz($tag) . ', ' . implode(' und ', array_filter([implode(', ', array_slice($uhren, 0, -1)), end($uhren)]));
        }
        return ($n === 1 ? '1 vergebener Termin liegt dann außerhalb und bleibt: ' : $n . ' vergebene Termine liegen dann außerhalb und bleiben: ') . implode('; ', $o) . ($n > $gezeigt ? ' und ' . ($n - $gezeigt) . ' weitere' : '') . (str_ends_with((string)end($o), '.') && $n === $gezeigt ? '' : '.');
    }

    // ---- Pflege -------------------------------------------------------------------------------------------------------

    /** Stündlich: vergangene Tage nach der Löschfrist, abgelöste Stände, sobald der nächste länger als die Löschfrist gilt, alte Bestätigungen. */
    public static function aufraeumen(\PraxisherzModul $k): void {
        $grenze = Zeit::plus(Zeit::heute(), -Pflege::tage());
        $alt = static fn(): array => Speicher::zeilen("SELECT id FROM zeitplaene p WHERE (regel = 'tag' AND ab < ?) OR (regel = 'normal' AND EXISTS (SELECT 1 FROM zeitplaene q WHERE q.terminart = p.terminart AND q.regel = 'normal' AND q.ab > p.ab AND q.ab < ?))", [$grenze, $grenze]);
        if ($alt()) Speicher::schreiben(static function () use ($alt): void { foreach ($alt() as $z) self::weg((int)$z['id']); });
        T2medSperre::aufraeumen();
    }
}
