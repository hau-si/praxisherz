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
    public const TAGE_MAX = 20;

    /**
     * Angaben eines Formulars prüfen. $in: zeit[mo … so] (beim Tag ein Feld zeiten), zahl und einheit (wochen oder tage = Praxistage), ab; haben die Personen eigene Zeiten, zeit[<Nummer>][mo … so] und zeiten[<Nummer>]. $zeile = vorhandene Zeile, 0 = neue (oder „Jede Woche“, wenn ab fehlt).
     * @return array{art:array<string,mixed>, id:int, regel:string, ab:string, wochen:int, tage:int, je:array<int, array<string, list<array{0:int,1:int}>>>, zeiten:array<string, list<array{0:int,1:int}>>}
     */
    private static function pruefen(string $kennung, string $regel, array $in, int $zeile, array $paket): array {
        $art = Terminarten::eine($kennung) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        if (!in_array($regel, Zeitplan::RANG, true)) throw new \InvalidArgumentException('Bitte wählen, wann die anderen Zeiten gelten.');
        $heute = Zeit::heute();
        $da = $zeile ? Zeitplan::einer($zeile) : null;
        if ($zeile && (!$da || $da['terminart'] !== $kennung || $da['regel'] !== $regel)) throw new \InvalidArgumentException('Diese Zeile gibt es nicht mehr. Bitte die Seite neu laden.');
        $ab = ''; $wochen = $tage = 0;
        if ($regel === 'tag' || ($regel === 'normal' && (array_key_exists('ab', $in) || ($da && $da['ab'] > $heute)))) {
            $ab = Zeit::tag($in['ab'] ?? $da['ab'] ?? null) ?? throw new \InvalidArgumentException($regel === 'tag' ? 'Bitte den Tag angeben.' : 'Bitte das Datum angeben.');
            if ($regel === 'tag' ? $ab < $heute : $ab <= $heute) throw new \InvalidArgumentException($regel === 'tag' ? 'Dieser Tag ist schon vorbei.' : 'Bitte ein Datum ab morgen wählen. Was heute schon gelten soll, ändern Sie bei „Jede Woche“.');
            if ($ab > Zeit::plus($heute, self::VORAUS)) throw new \InvalidArgumentException('Andere Zeiten gehen höchstens ein Jahr voraus.');
        } elseif ($regel !== 'normal') {
            $jeTag = ($in['einheit'] ?? ($da && !isset($in['zahl']) && $da['tage'] ? 'tage' : 'wochen')) === 'tage';
            $z = $in['zahl'] ?? ($da ? ($jeTag ? $da['tage'] : $da['wochen']) : 1);
            $zahl = is_scalar($z) && preg_match('/^\d{1,3}$/D', (string)$z) ? (int)$z : 0;
            if ($zahl < 1 || $zahl > ($jeTag ? self::TAGE_MAX : self::WOCHEN_MAX)) throw new \InvalidArgumentException($jeTag ? 'Bitte 1 bis ' . self::TAGE_MAX . ' Praxistage wählen.' : 'Bitte 1 bis ' . self::WOCHEN_MAX . ' Wochen wählen.');
            [$wochen, $tage] = $jeTag ? [1, $zahl] : [$zahl, 0];
        }
        $leute = Zeitplan::jePerson($kennung) ? array_intersect_key(Ressourcen::personen(), array_flip(Ressourcen::bedarf($kennung)['personen'])) : [0 => ''];
        if ($regel === 'tag' && ($lage = Oeffnung::tag($paket, $ab))['zu'] !== '') throw new \InvalidArgumentException('An diesem Tag ist die Praxis geschlossen (' . $lage['zu'] . '). ' . (Oeffnung::feiertag($paket, $ab) !== null ? 'Am Feiertag geht nur Einschieben.' : 'Bitte zuerst unter Praxis → Öffnungszeiten öffnen.'));
        $feld = static fn(string $f, int $person): mixed => $person ? (is_array($in[$f] ?? null) ? $in[$f][$person] ?? null : null) : $in[$f] ?? null;
        $je = [];
        foreach ($leute as $person => $wer) {
            $zeiten = array_fill_keys(array_keys(Zeit::TAGE), []);
            $davor = $wer === '' ? '' : $wer . ', ';
            if ($regel === 'tag') {
                $text = $feld('zeiten', $person);
                try { $zeiten[array_keys(Zeit::TAGE)[Zeit::wochentag($ab) - 1]] = Zeit::zeitraeume(is_string($text) ? $text : ''); } catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException(($wer === '' ? '' : $wer . ': ') . $e->getMessage()); }
            } else foreach (Zeit::TAGE as $t => $name) {
                $text = $feld('zeit', $person)[$t] ?? null;
                try { $zeiten[$t] = Zeit::zeitraeume(is_string($text) ? $text : ''); } catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException($davor . $name . ': ' . $e->getMessage()); }
            }
            foreach ($zeiten as $t => $z) foreach ($z as [$von, $bis]) if ($bis - $von < (int)$art['dauer']) throw new \InvalidArgumentException(($regel === 'tag' ? ($wer === '' ? '' : $wer . ': ') : $davor . Zeit::TAGE[$t] . ': ') . 'Der Zeitraum ist kürzer als ein Termin (' . $art['dauer'] . ' Minuten).');
            $je[$person] = $zeiten;
        }
        $id = $zeile ?: ($regel === 'normal' && $ab === '' ? Zeitplan::normal($kennung, $heute) : (int)(Speicher::zeile('SELECT id FROM zeitplaene WHERE terminart = ? AND regel = ? AND ab = ?', [$kennung, $regel, $ab])['id'] ?? 0));
        return ['art' => $art, 'id' => $id, 'regel' => $regel, 'ab' => $ab, 'wochen' => $wochen, 'tage' => $tage, 'je' => $je, 'zeiten' => Zeitplan::vereint($je)];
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
            if ($da) Speicher::tun('UPDATE zeitplaene SET ab = ?, wochen = ?, tage = CAST(? AS INTEGER), wer = ?, zeit = ? WHERE id = ?', [$stand ? $da['ab'] : $p['ab'], $p['wochen'], $p['tage'], mb_substr($wer, 0, 120), Zeit::jetzt(), $id = (int)$da['id']]);
            else {
                $vorher = Zeitplan::normal($art, $p['ab'] !== '' ? $p['ab'] : Zeit::heute());
                Speicher::tun('INSERT INTO zeitplaene(terminart, regel, ab, wochen, tage, wer, zeit, je_person) VALUES(?, ?, ?, ?, CAST(? AS INTEGER), ?, ?, CAST(? AS INTEGER))', [$art, $regel, $p['ab'], $p['wochen'], $p['tage'], mb_substr($wer, 0, 120), Zeit::jetzt(), (int)!isset($p['je'][0])]);
                $id = (int)Speicher::pdo()->lastInsertId();
                if ($regel === 'normal') T2medSperre::uebernehmen($vorher, $id);
            }
            foreach ($p['je'] as $person => $zeiten) self::zeitraeume($id, $art, $zeiten, $person);
            Speicher::tun('UPDATE fenster_arten SET hoechstens = ? WHERE terminart = ?', [$grenze, $art]);
            return $id;
        });
        Terminzeiten::schreiben($k);
        return $id;
    }

    /** Zeiträume einer Zeile setzen: Vorhandene behalten der Reihe nach ihre Nummer, damit die gezählten Termine („höchstens“) dazu passen. */
    private static function zeitraeume(int $plan, string $art, array $zeiten, int $person = 0): void {
        foreach (array_keys(Zeit::TAGE) as $i => $t) {
            $da = array_column(array_filter(Zeitplan::vonPlan($plan, $art, $i + 1), static fn(array $f): bool => $f['ressource'] === $person), 'id');
            foreach ($zeiten[$t] as $n => [$von, $bis]) {
                if (isset($da[$n])) { Speicher::tun('UPDATE fenster SET von = ?, bis = ? WHERE id = ?', [$von, $bis, $da[$n]]); continue; }
                Speicher::tun("INSERT INTO fenster(muster, ressource, wochentag, von, bis, plan) VALUES('normal', CAST(? AS INTEGER), ?, ?, ?, ?)", [$person, $i + 1, $von, $bis, $plan]);
                Speicher::tun('INSERT INTO fenster_arten(fenster, terminart) VALUES(?, ?)', [(int)Speicher::pdo()->lastInsertId(), $art]);
            }
            self::fensterWeg(array_slice($da, count($zeiten[$t])));
        }
    }

    /**
     * „Jede Person hat eigene Zeiten“ für alle Zeilen einer Terminart ein- oder ausschalten (in der Schreibsperre, nachdem sich ihre Personen geändert haben). Beim Einschalten bekommt jede
     * die bisherigen, beim Ausschalten gelten alle zusammen für jede. Mit nur einer Person gibt es das nicht.
     */
    public static function jePerson(string $art, bool $an): void {
        $leute = Ressourcen::bedarf($art, true)['personen'];
        $an = $an && count($leute) > 1;
        $grenze = Terminarten::hoechstens($art);
        foreach (Speicher::zeilen('SELECT id, je_person FROM zeitplaene WHERE terminart = ?', [$art]) as $p) {
            $id = (int)$p['id']; $war = (int)$p['je_person'] === 1;
            // Zeiten von Personen, die nicht mehr eingeteilt sind, fallen weg
            if ($war) self::fensterWeg(array_map('intval', array_column(array_filter(Speicher::zeilen('SELECT id, ressource FROM fenster WHERE plan = ?', [$id]), static fn(array $f): bool => !in_array((int)$f['ressource'], $leute, true)), 'id')));
            if ($war === $an) continue;
            $je = [];
            foreach (Speicher::zeilen('SELECT wochentag, von, bis FROM fenster WHERE plan = ? ORDER BY wochentag, von', [$id]) as $f) $je[array_keys(Zeit::TAGE)[(int)$f['wochentag'] - 1]][] = [(int)$f['von'], (int)$f['bis']];
            $zeiten = array_map(Zeitplan::verschmolzen(...), $je) + array_fill_keys(array_keys(Zeit::TAGE), []);
            Speicher::tun('UPDATE zeitplaene SET je_person = CAST(? AS INTEGER), zeit = ? WHERE id = ?', [(int)$an, Zeit::jetzt(), $id]);
            if ($an) Speicher::tun('UPDATE fenster SET ressource = CAST(? AS INTEGER) WHERE plan = ?', [$leute[0], $id]);
            else self::fensterWeg(array_map('intval', array_column(Speicher::zeilen('SELECT id FROM fenster WHERE plan = ?', [$id]), 'id')));
            foreach ($an ? $leute : [0] as $person) self::zeitraeume($id, $art, $zeiten, $person);
        }
        Speicher::tun('UPDATE fenster_arten SET hoechstens = ? WHERE terminart = ?', [$grenze, $art]);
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

    /** „Andere Zeiten an diesem Tag“: je Terminart ein Text (oder Person → Text); steht dort, was ohnehin gälte, entsteht keine Ausnahme. @param array<string, mixed> $texte Kennung → Zeiten @return int geänderte Terminarten */
    public static function tagSetzen(\PraxisherzModul $k, string $tag, array $texte, string $wer): int {
        $paket = Oeffnung::paket($k);
        return Speicher::schreiben(static function () use ($k, $tag, $texte, $wer, $paket): int {
            $n = 0;
            foreach (Terminarten::liste() as $a) {
                $art = (string)$a['kennung'];
                if (!isset($texte[$art]) || is_array($texte[$art]) !== Zeitplan::jePerson($art)) continue;
                try {
                    $neu = array_map(static fn(mixed $x): array => Zeit::zeitraeume(is_string($x) ? $x : ''), (array)$texte[$art]);
                    ksort($neu);
                    if ($neu == self::amTag($art, $tag, $paket)) continue;
                    $da = Speicher::zahl("SELECT id FROM zeitplaene WHERE terminart = ? AND regel = 'tag' AND ab = ?", [$art, $tag]);
                    if ($da && $neu == self::amTag($art, $tag, $paket, true)) self::weg($da); else self::speichern($k, $art, 'tag', ['ab' => $tag, 'zeiten' => $texte[$art]], $wer);
                } catch (\InvalidArgumentException $e) { throw new \InvalidArgumentException((count(Terminarten::liste()) > 1 ? $a['name'] . ': ' : '') . $e->getMessage()); }
                $n++;
            }
            return $n;
        });
    }

    /** Zeiten an diesem Tag je Person (0 = alle dieselben); $sonst = ohne eigene Tageszeiten. @return array<int, list<array{0:int,1:int}>> */
    public static function amTag(string $art, string $tag, array $paket, bool $sonst = false): array {
        $p = $sonst ? Zeitplan::waehlen(array_values(array_filter(Zeitplan::plaene($art), static fn(array $x): bool => $x['regel'] !== 'tag')), $tag, $paket) : Zeitplan::fuer($art, $tag, $paket);
        $o = array_map(static fn(array $w): array => $w[array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]], Zeitplan::je($p['plan']));
        ksort($o);
        return $o;
    }

    /** Was gälte an diesem Tag ohne eigene Tageszeiten? @return list<array{0:int,1:int}> */
    public static function sonst(string $art, string $tag, array $paket): array { return Zeitplan::verschmolzen(array_merge(...array_values(self::amTag($art, $tag, $paket, true)))); }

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
        $o['naechstes'] = self::naechstes($regel, $p['wochen'], $paket, $p['tage']);
        $art = $p['art'];
        $keine = 'keine ' . Terminarten::mehrzahl((string)$art['name']);
        $n = array_sum(Zeitplan::moeglich($art, $p['je']));
        if ($regel === 'tag') {
            $t = array_keys(Zeit::TAGE)[Zeit::wochentag($p['ab']) - 1];
            $sonst = array_sum(Zeitplan::moeglich($art, array_map(static fn(array $z): array => [$t => $z], self::amTag($kennung, $p['ab'], $paket, true))));
            $o['satz'] = !$n && !$sonst ? ['', '', ''] : ($n === 0 ? ['Leer: An diesem Tag gibt es ', $keine, '.'] : [$n === 1 ? 'Das ist ' : 'Das sind ', ($n === 1 ? '1 Termin' : $n . ' Termine') . ' an diesem Tag' . ($n === $sonst ? '' : ' statt ' . ($sonst ?: 'keinem')), $n === $sonst ? ', so viele wie sonst.' : '.']);
        } else {
            $sonst = array_sum(Zeitplan::moeglich($art, Zeitplan::je(Zeitplan::normal($kennung, $p['ab'] !== '' ? Zeit::plus($p['ab'], -1) : Zeit::heute()))));
            $wann = $regel === 'normal' ? ($p['ab'] === '' ? 'Es' : 'Ab ' . Zeit::tagMonat($p['ab'])) : Zeitplan::WIEDER[$regel];
            $o['satz'] = $n === 0 ? ['Alle Tage leer: ' . $wann . ' gibt es ', $keine, '.'] : [$n === 1 ? 'Das ist ' : 'Das sind ', ($n === 1 ? '1 Termin' : $n . ' Termine') . ' in der Woche' . ($n === $sonst || !$sonst ? '' : ' statt ' . $sonst), '.'];
            // Ein paar Tage sind keine Woche: Wie viele Termine es werden, hängt an den Wochentagen
            if ($n && $p['tage']) $o['satz'] = ['Gilt an ', self::anTagen($p['tage']), '.'];
            if ($n === 0 && $wann === 'Es') $o['satz'] = ['Alle Tage leer: Es gibt ', $keine, '.'];
        }
        if ($n && isset($p['je'][0]) && ($zugleich = Ressourcen::gleichzeitig($kennung)) > 1) $o['zeilen'][] = 'Je Uhrzeit sind ' . $zugleich . ' Patienten möglich.';
        if ($weg = self::ausserhalb($p, $paket)) $o['zeilen'][] = $weg;
        $sprech = Terminarten::ausserSprechzeit($paket, $p['zeiten'], $regel === 'tag' ? $p['ab'] : '');
        if ($sprech) $o['zeilen'][] = implode(' und ', array_filter([implode(', ', array_slice($sprech, 0, -1)), end($sprech)])) . (count($sprech) === 1 ? ' liegt' : ' liegen') . ' außerhalb der Sprechzeiten. Das ist erlaubt.';
        return $o;
    }

    /** „Nächstes Mal: Mo 22. bis Fr 26. Februar.“ für wiederkehrende Ausnahmen, sonst '' */
    public static function naechstes(string $regel, int $wochen, array $paket, int $tage = 0): string {
        if (!isset(Zeitplan::WIEDER[$regel])) return '';
        $s = Kalendertage::naechstes($regel, $wochen, $paket, $tage);
        if (!$s) return str_starts_with($regel, 'quartal') ? '' : 'Zurzeit ist kein Praxisurlaub eingetragen. Es gilt ab dem nächsten.';
        return ($s['von'] <= Zeit::heute() ? 'Gilt gerade: ' : 'Nächstes Mal: ') . self::wann($s, $paket) . '.';
    }

    private static function anTagen(int $n): string { return $n === 1 ? 'einem Praxistag' : $n . ' Praxistagen'; }

    /** „Mo 22. bis Fr 26. Februar“, vom ersten bis zum letzten Praxistag. @param array{von:string, bis:string} $s */
    public static function wann(array $s, array $paket): string { return Kalendertage::praxisspanne($s, $paket); }

    /** Diese Angaben: welche vergebenen Termine liegen dann außerhalb? */
    private static function ausserhalb(array $p, array $paket): string {
        // „Jede Woche“ kommt ohne Datum: Der Stand, der heute gilt, kann aber selbst eines haben
        $neu = ['id' => $p['id'] ?: -1, 'terminart' => $p['art']['kennung'], 'regel' => $p['regel'], 'ab' => $p['ab'] !== '' || !$p['id'] ? $p['ab'] : (string)(Zeitplan::einer($p['id'])['ab'] ?? ''), 'wochen' => $p['wochen'], 'tage' => $p['tage']];
        $plaene = [$neu, ...array_filter(Zeitplan::plaene((string)$p['art']['kennung']), static fn(array $x): bool => (int)$x['id'] !== $neu['id'])];
        return self::liegenAusserhalb((string)$p['art']['kennung'], $plaene, $paket, static fn(string $tag, int $plan): ?array => $plan === $neu['id'] ? $p['zeiten'] : null);
    }

    /** „Wie immer“ statt dieser Zeile: Was heißt das für vergebene Termine? Schreibt nie; '' = nichts */
    public static function probeLoeschen(int $zeile, array $paket): string {
        if (!($da = Zeitplan::einer($zeile))) return '';
        $art = (string)$da['terminart'];
        $alle = Zeitplan::plaene($art); $schon = [];
        return self::liegenAusserhalb($art, array_values(array_filter($alle, static fn(array $x): bool => (int)$x['id'] !== $zeile)), $paket,
            static function (string $tag, int $plan) use ($alle, $zeile, $paket, &$schon): ?array { return Zeitplan::waehlen($alle, $tag, $paket)['plan'] === $zeile ? $schon[$plan] ??= Zeitplan::zeiten($plan) : null; });
    }

    /**
     * „2 vergebene Termine liegen dann außerhalb und bleiben: Mi 13.01., 08:00 und 08:05.“ $zeiten(Tag, geltende Zeile) = Zeiten je Wochentag, null = an diesem Tag ändert sich nichts.
     * @param list<array<string,mixed>> $plaene @param callable(string, int): ?array<string, list<array{0:int,1:int}>> $zeiten
     */
    private static function liegenAusserhalb(string $art, array $plaene, array $paket, callable $zeiten): string {
        usort($plaene, static fn(array $a, array $b): int => $b['ab'] <=> $a['ab']);
        $je = []; $gilt = []; $n = 0;
        foreach (Speicher::zeilen("SELECT tag, beginn FROM termine WHERE terminart = ? AND eingeschoben = 0 AND reserve = 0 AND stand IN ('vorgemerkt', 'gebucht') AND ende > CAST(? AS INTEGER) ORDER BY beginn, id", [$art, Zeit::jetzt()]) as $t) {
            $tag = (string)$t['tag']; $m = Zeit::minuteVon((int)$t['beginn']);
            $gilt[$tag] ??= [$zeiten($tag, Zeitplan::waehlen($plaene, $tag, $paket)['plan'])];
            if (($z = $gilt[$tag][0]) === null || array_filter($z[array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]], static fn(array $x): bool => $m >= $x[0] && $m < $x[1])) continue;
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
        $grenze = Pflege::grenztag() ?? '';                                                          // ohne Löschfrist vor jedem Tag: nichts zu löschen
        $alt = static fn(): array => Speicher::zeilen("SELECT id FROM zeitplaene p WHERE (regel = 'tag' AND ab < ?) OR (regel = 'normal' AND EXISTS (SELECT 1 FROM zeitplaene q WHERE q.terminart = p.terminart AND q.regel = 'normal' AND q.ab > p.ab AND q.ab < ?))", [$grenze, $grenze]);
        if ($alt()) Speicher::schreiben(static function () use ($alt): void { foreach ($alt() as $z) self::weg((int)$z['id']); });
        T2medSperre::aufraeumen();
    }
}
