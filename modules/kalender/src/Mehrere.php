<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Mehrere Termine in einem Zug (nur Team): „Wiederholen“, „Zweiter Termin danach“ und „Termin davor“ (zum Beispiel Blutabnahme vor dem Arzttermin; verbund.haupt = der spätere, mit ihm entfällt
 * auch der davor). Zusammen gehören sie über termine.verbund und verbund_nr; verbund_schritte merkt sich den
 * gewünschten Abstand zum Termin davor, verbund.sms und verbund.absage die eine SMS für alle. Vorgeschlagen und vergeben werden nur wirklich freie Zeiten. Was davon auf den Seiten
 * steht, sagt MehrereAnsicht.
 */
final class Mehrere {
    public const MAX = 20;
    /** So viele Tage, Wochen oder Monate liegen höchstens zwischen zwei Terminen beim Wiederholen */
    public const ABSTAND = 12;
    /** Höchstens so viele Tage „frühestens später“ */
    public const DANACH = 90;
    public const EINHEITEN = ['werktage' => ['Werktag', 'Werktage'], 'tage' => ['Tag', 'Tage']];
    private const VORAUS = 366;
    /** So viele weitere Tage nach dem Wunschtag wird gesucht: beim Wiederholen eine Woche, beim zweiten Termin vier */
    private const SUCHE = ['reihe' => 6, 'folge' => 27];
    private const LEBT = "('halten', 'vorgemerkt', 'gebucht', 'da', 'fertig', 'nicht_erschienen')";
    private const OFFEN = "('vorgemerkt', 'gebucht')";

    // ---- Einstellung „Zweiter Termin danach“ --------------------------------------------------------------------------

    /** @return array{folge:string, name:string, mindestens:int, einheit:string}|null */
    public static function folge(string $art): ?array {
        $z = Speicher::zeile('SELECT f.folge, f.mindestens, f.einheit, a.name FROM folgearten f JOIN terminarten a ON a.kennung = f.folge WHERE f.terminart = ? AND a.aktiv = 1', [$art]);
        return $z ? ['folge' => (string)$z['folge'], 'name' => (string)$z['name'], 'mindestens' => (int)$z['mindestens'], 'einheit' => (string)$z['einheit']] : null;
    }

    /** $in: folge ('' = keiner), mindestens, einheit */
    public static function folgeSpeichern(string $art, array $in): void {
        if (!Terminarten::eine($art)) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        $folge = self::text($in, 'folge'); $n = 0; $einheit = '';
        if ($folge !== '') {
            if ($folge === $art) throw new \InvalidArgumentException('Bitte eine andere Terminart wählen. Für mehrere gleiche Termine gibt es „Wiederholen“.');
            if (!(int)(Terminarten::eine($folge)['aktiv'] ?? 0)) throw new \InvalidArgumentException('Bitte eine Terminart wählen.');
            [$n, $einheit] = self::abstandLesen($in);
        }
        Speicher::schreiben(static function () use ($art, $folge, $n, $einheit): void {
            Speicher::tun('DELETE FROM folgearten WHERE terminart = ?', [$art]);
            if ($folge !== '') Speicher::tun('INSERT INTO folgearten(terminart, folge, mindestens, einheit) VALUES(?, ?, ?, ?)', [$art, $folge, $n, $einheit]);
        });
    }

    /** @return array{0:int, 1:string} */
    private static function abstandLesen(array $in): array {
        $einheit = self::text($in, 'einheit');
        if (!isset(self::EINHEITEN[$einheit])) throw new \InvalidArgumentException('Bitte Tage oder Werktage wählen.');
        return [self::zahl($in, 'mindestens', 1, self::DANACH, 'Frühestens später'), $einheit];
    }

    /** „3 Werktage“ */
    public static function abstandText(int $n, string $einheit): string { return $n . ' ' . self::EINHEITEN[$einheit][$n === 1 ? 0 : 1]; }

    /** Werktag = ein Tag, an dem die Praxis laut Öffnungszeiten offen ist; ohne Öffnungszeiten Montag bis Freitag. */
    public static function werktag(array $paket, string $tag): bool {
        $l = Oeffnung::tag($paket, $tag);
        return $l['zu'] === '' && ($l['nur'] !== null ? $l['nur'] !== [] : ($l['sprech'] === null ? Zeit::wochentag($tag) < 6 : $l['sprech'] !== []));
    }

    /** Frühester Tag, $n Tage oder Werktage nach $tag */
    public static function fruehestens(array $paket, string $tag, int $n, string $einheit): string {
        if ($einheit !== 'werktage') return Zeit::plus($tag, $n);
        for ($i = 0; $n > 0 && $i < self::VORAUS; $i++) if (self::werktag($paket, $tag = Zeit::plus($tag, 1))) $n--;
        return $tag;
    }

    /** Abstand zweier Tage in Tagen oder Werktagen, der erste zählt nicht mit; negativ, wenn $b davor liegt */
    private static function abstand(array $paket, string $a, string $b, string $einheit): int {
        if ($einheit !== 'werktage' || $b < $a) return Zeit::abstand($a, $b);
        for ($n = 0, $i = 0; $a < $b && $i < 2 * self::VORAUS; $i++) if (self::werktag($paket, $a = Zeit::plus($a, 1))) $n++;
        return $n;
    }

    // ---- Vorschlag --------------------------------------------------------------------------------------------------

    private static function text(array $in, string $f): string { return is_string($in[$f] ?? null) ? trim($in[$f]) : ''; }

    private static function zahl(array $in, string $f, int $min, int $max, string $name): int {
        $t = is_scalar($in[$f] ?? null) ? trim((string)$in[$f]) : '';
        if (!ctype_digit($t) || strlen($t) > 4 || (int)$t < $min || (int)$t > $max) throw new \InvalidArgumentException($name . ': bitte ' . $min . ' bis ' . $max . ' eintragen.');
        return (int)$t;
    }

    private static function kennung(mixed $t): string { return is_string($t) && preg_match('/^[a-z0-9]{1,30}$/D', $t) ? $t : ''; }

    private static function art(string $kennung): array {
        $a = Terminarten::eine($kennung);
        return $a && (int)$a['aktiv'] ? $a : throw new \InvalidArgumentException('Bitte eine Terminart wählen.');
    }

    /**
     * Vorschlag (POST /kalender/mehrere), schreibt nie und weiß nichts über den Patienten. $in: art, beginn (oben gewählte Zeit), bei und weg:
     * reihe (abstand, einheit tage|wochen|monate, anzahl) | folge (folge, mindestens, einheit tage|werktage) | davor (davor, von, bis in Tagen; die gewählte Zeit ist der spätere Termin) | liste (mehr[], mehr_art[], mehr_tag[], mehr_weg: noch einmal prüfen) |
     * um (dasselbe und zeile: freie Zeiten rund um diesen Tag, liefert Tage statt Zeilen).
     * @param array<string,mixed> $in @return list<array<string,mixed>> Zeilen mit beginn (0 = nichts frei), tag, wann, uhr, art, name, anruf, grund, fehlt
     */
    public static function vorschlag(\PraxisherzModul $k, array $in): array {
        if (($weg = self::text($in, 'weg')) === '') return [];
        $paket = Oeffnung::paket($k);
        $bei = is_scalar($in['bei'] ?? null) && ctype_digit((string)$in['bei']) ? (int)$in['bei'] : 0;
        $kennung = self::kennung($in['art'] ?? null);
        if ($weg === 'liste' || $weg === 'um') {
            $liste = self::liste($in);
            if ($d = self::davorListe($in, $liste)) return $weg === 'um' ? self::umDavor($liste, $d, $paket, $kennung, $bei) : self::pruefenDavor($liste, $d, $paket, $kennung, $bei);
            return $weg === 'um' ? self::um($liste, self::zahl($in, 'zeile', 1, self::MAX, 'Zeile'), $paket, $kennung, $bei) : self::pruefen($liste, $paket, $kennung, $bei);
        }
        $a = self::art($kennung);
        $beginn = ctype_digit(self::text($in, 'beginn')) && strlen(self::text($in, 'beginn')) < 12 ? (int)self::text($in, 'beginn') : 0;
        if (!$beginn || !($p = self::platz($kennung, Zeit::tagVon($beginn), $beginn, [], $paket, $bei))) throw new \InvalidArgumentException('Bitte zuerst oben eine freie Zeit wählen.');
        $tag = Zeit::tagVon($beginn);
        $o = [self::zeile($a, $p, $tag)];
        $eigene = [self::eigen($a, $p, $tag)];
        $minute = Zeit::minuteVon($beginn);
        if ($weg === 'davor') {
            $v = self::art(self::kennung($in['davor'] ?? null));
            if (!Zeitplan::hatZeiten((string)$v['kennung'])) throw new \InvalidArgumentException('„' . $v['name'] . '“ hat noch keine Terminzeiten.');
            [$von, $bis] = self::spanne($in);
            [$p, $wo, $grund] = self::suchenDavor((string)$v['kennung'], $tag, $von, $bis, $eigene, $paket);
            return [self::zeile($v, $p, $wo, $grund), $o[0]];
        }
        if ($weg === 'folge') {
            $f = self::art(self::kennung($in['folge'] ?? null));
            if (!Zeitplan::hatZeiten((string)$f['kennung'])) throw new \InvalidArgumentException('„' . $f['name'] . '“ hat noch keine Terminzeiten.');
            [$n, $einheit] = self::abstandLesen($in);
            $ab = self::fruehestens($paket, $tag, $n, $einheit);
            [$p, $wo] = self::suchen((string)$f['kennung'], $ab, $minute, $ab, 'folge', $eigene, $paket, $f['kennung'] === $kennung ? $bei : 0);
            return [$o[0], self::zeile($f, $p, $p ? $wo : $ab, $p ? '' : 'nichts frei bis ' . Zeit::kurz($wo))];
        }
        if ($weg !== 'reihe') throw new \InvalidArgumentException('Bitte „Wiederholen“, „Zweiter Termin danach“ oder „Termin davor“ wählen.');
        if (!in_array($einheit = self::text($in, 'einheit'), ['tage', 'wochen', 'monate'], true)) throw new \InvalidArgumentException('Bitte Tage, Wochen oder Monate wählen.');
        $abstand = self::zahl($in, 'abstand', 1, self::ABSTAND, 'Abstand');
        $am = static fn(int $i): string => $einheit === 'monate' ? Wunsch::monate($tag, $i * $abstand) : Zeit::plus($tag, $i * $abstand * ($einheit === 'wochen' ? 7 : 1));
        $anzahl = self::zahl($in, 'anzahl', 2, self::MAX, 'Zahl der Termine');
        if ($am($anzahl - 1) > Zeit::plus($einheit === 'monate' ? $tag : Zeit::heute(), self::VORAUS)) throw new \InvalidArgumentException('Das reicht mehr als ein Jahr voraus. Bitte weniger Termine oder einen kürzeren Abstand.');
        $letzter = $tag;
        for ($i = 1; $i < $anzahl; $i++) {                                                          // immer vom ersten Termin aus gezählt, nicht vom verschobenen vorigen
            $soll = $am($i);
            [$p, $wo, $grund] = self::suchen($kennung, $soll, $minute, Zeit::plus($letzter, 1), 'reihe', $eigene, $paket, $bei);
            $o[] = self::zeile($a, $p, $p ? $wo : $soll, $p ? $grund : 'nichts frei bis ' . Zeit::kurz($wo));
            if ($p) { $eigene[] = self::eigen($a, $p, $wo); $letzter = $wo; }
        }
        return $o;
    }

    // ---- Termin davor -----------------------------------------------------------------------------------------------

    /** „5 bis 9 Tage“ davor. @return array{0:int, 1:int} */
    private static function spanne(array $in): array {
        $von = self::zahl($in, 'von', 1, self::DANACH, 'Tage davor'); $bis = self::zahl($in, 'bis', 1, self::DANACH, 'Tage davor');
        if ($bis < $von) throw new \InvalidArgumentException('Tage davor: Die zweite Zahl muss mindestens so groß sein wie die erste.');
        return [$von, $bis];
    }

    /** „5 bis 9 Tage“, „7 Tage“ */
    public static function spanneText(int $von, int $bis): string { return $von === $bis ? self::abstandText($von, 'tage') : $von . ' bis ' . $bis . ' Tage'; }

    /** „nur 3 Tage vorher, gewünscht 5 bis 9 Tage“, '' = passt */
    private static function abstandGrund(int $n, int $von, int $bis): string { return $n >= $von && $n <= $bis ? '' : ($n < 1 ? 'nicht davor' : ($n < $von ? 'nur ' : '') . self::abstandText($n, 'tage') . ' vorher') . ', gewünscht ' . self::spanneText($von, $bis); }

    private static function quartal(string $tag): string { return substr($tag, 0, 5) . sprintf('%02d', intdiv((int)substr($tag, 5, 2) - 1, 3) * 3 + 1) . '-01'; }

    /** Tage vor diesem Termin, an denen gesucht wird: Werktage ab heute im selben Quartal, die Mitte des Abstands zuerst. @return list<string> */
    private static function tageDavor(string $tag, int $von, int $bis, array $paket): array {
        $o = []; $ab = max(Zeit::heute(), self::quartal($tag));
        for ($i = $von; $i <= $bis; $i++) if (($t = Zeit::plus($tag, -$i)) >= $ab && self::werktag($paket, $t)) $o[$t] = abs(2 * $i - $von - $bis);
        asort($o);
        return array_keys($o);
    }

    /**
     * Freie Zeit $von bis $bis Tage vor diesem Termin, am gefundenen Tag die früheste. Ist dort nichts frei, 3 bis 14 Tage davor, möglichst nah am Gewünschten; dann sagt der Grund, wie viele Tage es sind.
     * @return array{0:?array<string,mixed>, 1:string, 2:string} wie suchen()
     */
    private static function suchenDavor(string $kennung, string $tag, int $von, int $bis, array $eigene, array $paket, int $ohne = 0): array {
        $weiter = self::tageDavor($tag, min($von, Einladung::NOTFALLS[0]), max($bis, Einladung::NOTFALLS[1]), $paket);
        $weit = static fn(string $t): int => max($von - ($n = Zeit::abstand($t, $tag)), $n - $bis, 0);
        usort($weiter, static fn(string $a, string $b): int => $weit($a) <=> $weit($b));
        foreach (array_unique([...self::tageDavor($tag, $von, $bis, $paket), ...$weiter]) as $t)
            foreach (self::tag($kennung, $t, $eigene, $paket, 0, $ohne)['plaetze'] as $p) if ($p['frei']) return [$p, $t, self::abstandGrund(Zeit::abstand($t, $tag), $von, $bis)];
        return [null, Zeit::plus($tag, -$bis), 'davor nichts frei. Bitte weglassen und später vergeben'];
    }

    /** Freie Zeit vor einem Termin, der schon steht. @return array{beginn:int, tag:string}|null */
    public static function vorschlagDavor(\PraxisherzModul $k, string $art, string $tag, int $von, int $bis, int $ohne = 0): ?array {
        [$p, $t] = self::suchenDavor($art, $tag, $von, $bis, [], Oeffnung::paket($k), $ohne);
        return $p ? ['beginn' => (int)$p['beginn'], 'tag' => $t] : null;
    }

    /** Ist die Liste „Termin davor“ und der gewählte? @return array{0:string, 1:int, 2:int}|null Terminart davor, Tage von, bis */
    private static function davorListe(array $in, array $liste): ?array {
        $w = explode(':', self::weg($in['mehr_weg'] ?? null));
        return $w[0] === 'davor' && count($liste) === 2 && $liste[0]['art'] === $w[1] && $liste[1]['beginn'] ? [$w[1], (int)$w[2], (int)$w[3]] : null;
    }

    private static function pruefenDavor(array $liste, array $d, array $paket, string $kennung, int $bei): array {
        $a = self::art($liste[1]['art']); $v = self::art($d[0]); $tag = $liste[1]['tag'];
        $p = self::platz((string)$a['kennung'], $tag, $liste[1]['beginn'], [], $paket, $a['kennung'] === $kennung ? $bei : 0);
        if (!$p) throw new \InvalidArgumentException(Zeit::kurz($tag) . ', ' . Zeit::uhrVon($liste[1]['beginn']) . ' ist nicht mehr frei. Bitte oben eine andere Zeit wählen.');
        $eigene = [self::eigen($a, $p, $tag)];
        $q = $liste[0]['beginn'] ? self::platz($d[0], $liste[0]['tag'], $liste[0]['beginn'], $eigene, $paket, 0) : null;
        [$q, $wo, $grund] = $q ? [$q, $liste[0]['tag'], self::abstandGrund(Zeit::abstand($liste[0]['tag'], $tag), $d[1], $d[2])] : self::suchenDavor($d[0], $tag, $d[1], $d[2], $eigene, $paket);
        return [self::zeile($v, $q, $wo, $grund), self::zeile($a, $p, $tag)];
    }

    /** „andere Zeit“ für den Termin davor: alle Tage im Abstand, sonst 3 bis 14 Tage davor. @return list<array{wann:string, zeiten:list<array{beginn:int, uhr:string}>}> */
    private static function umDavor(array $liste, array $d, array $paket, string $kennung, int $bei): array {
        $a = self::art($liste[1]['art']); $tag = $liste[1]['tag'];
        $p = self::platz((string)$a['kennung'], $tag, $liste[1]['beginn'], [], $paket, $a['kennung'] === $kennung ? $bei : 0);
        $eigene = $p ? [self::eigen($a, $p, $tag)] : [];
        foreach ([[$d[1], $d[2]], Einladung::NOTFALLS] as [$von, $bis]) {
            $tage = self::tageDavor($tag, $von, $bis, $paket); sort($tage); $o = [];
            foreach ($tage as $t) if ($frei = array_filter(self::tag($d[0], $t, $eigene, $paket, 0)['plaetze'], static fn(array $x): bool => $x['frei'] && $x['beginn'] !== $liste[0]['beginn'])) $o[] = ['wann' => Zeit::kurz($t), 'zeiten' => array_values(array_map(static fn(array $x): array => ['beginn' => $x['beginn'], 'uhr' => $x['uhr']], $frei))];
            if ($o) return $o;
        }
        return [];
    }

    /** Der Termin davor, der mit diesem entfällt; null = diesem geht keiner voraus. @return array{id:int, tag:string, beginn:int, stand:string, name:string, von:int, bis:int}|null */
    public static function davor(int $id): ?array {
        $z = Speicher::zeile('SELECT v.id, v.tag, v.beginn, v.stand, a.name, COALESCE(s.mindestens, 1) AS von, COALESCE(s.hoechstens, 90) AS bis FROM termine t JOIN verbund b ON b.id = t.verbund AND b.haupt = t.verbund_nr AND b.haupt > 1 JOIN termine v ON v.verbund = t.verbund AND v.verbund_nr = t.verbund_nr - 1
            JOIN terminarten a ON a.kennung = v.terminart LEFT JOIN verbund_schritte s ON s.verbund = t.verbund AND s.nr = t.verbund_nr WHERE t.id = CAST(? AS INTEGER)', [$id]);
        return $z ? ['id' => (int)$z['id'], 'tag' => (string)$z['tag'], 'beginn' => (int)$z['beginn'], 'stand' => (string)$z['stand'], 'name' => (string)$z['name'], 'von' => (int)$z['von'], 'bis' => (int)$z['bis']] : null;
    }

    /** Der Termin danach, um den es eigentlich geht, ist abgesagt? */
    public static function ohneHaupt(int $id): bool { return Speicher::zahl("SELECT COUNT(*) FROM termine v JOIN verbund b ON b.id = v.verbund AND b.haupt = v.verbund_nr + 1 JOIN termine t ON t.verbund = v.verbund AND t.verbund_nr = b.haupt WHERE v.id = CAST(? AS INTEGER) AND t.stand = 'abgesagt'", [$id]) > 0; }

    /** Termine, die mit diesem entfallen, wenn der Patient ihn selbst absagt (vor der Absage fragen). @return list<int> */
    public static function mitDavor(int $id): array { $d = self::davor($id); return $d && in_array($d['stand'], ['vorgemerkt', 'gebucht'], true) ? [$d['id']] : []; }

    /** Zwei Termine gehören zusammen, der erste kommt vor dem zweiten. Steht der zweite schon in einer Reihe, bleibt alles. */
    public static function verbinden(int $davor, int $haupt, int $von, int $bis, string $wer): bool {
        return Speicher::schreiben(static function () use ($davor, $haupt, $von, $bis, $wer): bool {
            $z = array_column(Speicher::zeilen('SELECT t.id, t.person, t.tag, t.verbund, b.haupt, t.verbund_nr FROM termine t LEFT JOIN verbund b ON b.id = t.verbund WHERE t.id IN (CAST(? AS INTEGER), CAST(? AS INTEGER)) AND t.stand IN ' . self::OFFEN, [$davor, $haupt]), null, 'id');
            [$v, $h] = [$z[$davor] ?? null, $z[$haupt] ?? null];
            if (!$v || !$h || $v['person'] !== $h['person'] || $v['tag'] >= $h['tag'] || $v['verbund'] !== null) return false;
            // War der frühere Termin davor abgesagt, tritt dieser an seine Stelle
            if ($h['verbund'] !== null && !((int)$h['haupt'] > 1 && $h['haupt'] === $h['verbund_nr'] && (self::davor($haupt)['stand'] ?? 'abgesagt') === 'abgesagt')) return false;
            if ($h['verbund'] !== null) Speicher::tun('UPDATE termine SET verbund = NULL, verbund_nr = NULL WHERE verbund = ?', [$h['verbund']]);
            self::paarAnlegen($davor, $haupt, $von, $bis, $wer);
            return true;
        });
    }

    /** Der Termin gehört jetzt jemand anderem: Mit dem davor oder danach hat er nichts mehr zu tun, sonst entfiele mit ihm der Termin eines anderen. */
    public static function trennen(int $id): void {
        Speicher::tun('UPDATE termine SET verbund = NULL, verbund_nr = NULL WHERE verbund = (SELECT b.id FROM termine t JOIN verbund b ON b.id = t.verbund AND b.haupt > 0 WHERE t.id = CAST(? AS INTEGER))', [$id]);
    }

    private static function paarAnlegen(int $davor, int $haupt, int $von, int $bis, string $wer): void {
        Speicher::tun("INSERT INTO verbund(wer, art, haupt) VALUES(?, 'folge', 2)", [mb_substr($wer, 0, 120)]);
        $v = (int)Speicher::pdo()->lastInsertId();
        foreach ([$davor, $haupt] as $i => $id) Speicher::tun('UPDATE termine SET verbund = ?, verbund_nr = ? WHERE id = ?', [$v, $i + 1, $id]);
        Speicher::tun("INSERT INTO verbund_schritte(verbund, nr, mindestens, hoechstens, einheit) VALUES(?, 2, ?, ?, 'tage')", [$v, $von, $bis]);
    }

    /** @return array<string,mixed> */
    private static function zeile(array $a, ?array $p, string $tag, string $grund = ''): array {
        return ['beginn' => $p['beginn'] ?? 0, 'tag' => $tag, 'wann' => Zeit::kurz($tag), 'uhr' => $p['uhr'] ?? '', 'art' => (string)$a['kennung'], 'name' => (string)$a['name'], 'anruf' => Anruf::istAnruf($a), 'grund' => $grund, 'fehlt' => $p === null];
    }

    /** Zeile, wie sie gegen Überschneidungen und Höchstzahlen zählt */
    private static function eigen(array $a, array $p, string $tag): array {
        return ['art' => (string)$a['kennung'], 'tag' => $tag, 'fenster' => $p['fenster'], 'von' => $p['beginn'] - (int)$a['puffer_vor'] * 60, 'bis' => $p['ende'] + (int)$a['puffer_nach'] * 60];
    }

    /** Alle Zeiten eines Tages, „frei“ auch mit Rücksicht auf die eigenen Zeilen. @param list<array<string,mixed>> $eigene */
    private static function tag(string $kennung, string $tag, array $eigene, array $paket, int $person, int $ohne = 0): array { return self::mitEigenen($kennung, $tag, $eigene, Frei::tag($kennung, $tag, $paket, $ohne, $person), $ohne); }

    /** $f = Frei::tag() dieses Tages. Eigene Zeilen mit „ressourcen“ stehen nur im Weg, wenn beide etwas davon brauchen. */
    private static function mitEigenen(string $kennung, string $tag, array $eigene, array $f, int $ohne = 0): array {
        if (!$eigene || !$f['plaetze']) return $f;
        $a = (array)Terminarten::eine($kennung);
        $gleich = array_filter($eigene, static fn(array $e): bool => $e['art'] === $kennung);
        $am = array_filter($gleich, static fn(array $e): bool => $e['tag'] === $tag);
        $rest = Obergrenze::rest($kennung, $tag, $ohne);
        $braucht = array_filter($eigene, static fn(array $e): bool => isset($e['ressourcen'])) ? self::ressourcen($kennung) : [];
        $im = array_filter($eigene, static fn(array $e): bool => !isset($e['ressourcen']) || array_intersect($e['ressourcen'], $braucht));
        // „bisher“ = Tag des Termins, der dorthin zieht: Bleibt er im selben Zeitraum, zählt er in der Höchstzahl schon mit
        $dazu = static fn(callable $zeit): int => count(array_filter($gleich, static fn(array $e): bool => $zeit($e['tag']) === $zeit($tag) && (!isset($e['bisher']) || $zeit($e['bisher']) !== $zeit($tag))));
        $voll = ($rest['tag'] !== null && $dazu(static fn(string $t): string => $t) >= $rest['tag']) || ($rest['woche'] !== null && $dazu(Zeit::montag(...)) >= $rest['woche']);
        $fenster = array_column($f['fenster'], 'rest', 'id');
        foreach ($f['plaetze'] as $i => $p) {
            if (!$p['frei']) continue;
            $x = self::eigen($a, $p, $tag);
            $r = $fenster[$p['fenster']] ?? null;
            if (array_filter($im, static fn(array $e): bool => $e['von'] < $x['bis'] && $e['bis'] > $x['von'])) $f['plaetze'][$i] = ['frei' => false, 'grund' => 'liste'] + $p;
            elseif ($voll || ($r !== null && count(array_filter($am, static fn(array $e): bool => $e['fenster'] === $p['fenster'])) >= $r)) $f['plaetze'][$i] = ['frei' => false, 'grund' => Frei::VOLL] + $p;
        }
        return $f;
    }

    /** Personen, Arbeitsplätze und Geräte, die für diese Terminart zur Wahl stehen @return list<int> */
    private static function ressourcen(string $kennung): array { return array_merge(...array_map(static fn(array $g): array => array_column($g, 0), array_values(Frei::bedarf($kennung)))); }

    /**
     * Nächste freie Zeit für einen Termin, der woanders hin soll (Klaerung): ab $unter höchstens $tage Tage weit, am ersten passenden Tag möglichst nah an $minute. $tag = Tag des bisherigen Termins $ohne; $eigene = schon
     * vorgeschlagene Zeiten, $merk = was dafür schon nachgesehen ist; $passt($zeit, $tag) = darf es diese Zeit sein? @param list<array<string,mixed>> $eigene @return array{tag:string, platz:array<string,mixed>, eigen:array<string,mixed>}|null
     */
    public static function naechsteFuer(string $art, string $tag, int $minute, string $unter, array $eigene, array $paket, int $person, int $ohne, int $dauer, int $tage, int $ab, callable $passt, array &$merk): ?array {
        $a = (array)Terminarten::eine($art);
        $woche = ($a['max_woche'] ?? null) !== null ? Zeit::montag($tag) : '';
        for ($t = $unter, $i = 0; $i < $tage; $i++, $t = Zeit::plus($t, 1)) {
            // Der eigene Termin zählt nur am selben Tag und bei einer Höchstzahl je Woche mit; sonst gilt für alle dieselbe Rechnung
            $o = $t === $tag || Zeit::montag($t) === $woche ? $ohne : 0;
            $f = $merk[$art . '|' . $t . '|' . $person . '|' . $dauer . '|' . $o] ??= Frei::tag($art, $t, $paket, $o, $person, false, $dauer);
            $frei = array_filter(self::mitEigenen($art, $t, $eigene, $f, $o)['plaetze'], static fn(array $p): bool => $p['frei'] && $p['beginn'] >= $ab);
            usort($frei, static fn(array $x, array $y): int => [abs(Zeit::minuteVon($x['beginn']) - $minute), $x['beginn']] <=> [abs(Zeit::minuteVon($y['beginn']) - $minute), $y['beginn']]);
            foreach ($frei as $p) if ($passt($p, $t)) return ['tag' => $t, 'platz' => $p, 'eigen' => self::eigen($a, $p, $t) + ['ressourcen' => self::ressourcen($art), 'bisher' => $tag]];
        }
        return null;
    }

    /** Genau diese Zeit, wenn sie frei ist */
    private static function platz(string $kennung, string $tag, int $beginn, array $eigene, array $paket, int $person): ?array {
        foreach (self::tag($kennung, $tag, $eigene, $paket, $person)['plaetze'] as $p) if ($p['beginn'] === $beginn) return $p['frei'] ? $p : null;
        return null;
    }

    /**
     * Dieselbe Uhrzeit am Wunschtag, sonst die nächstgelegene an diesem Tag, sonst der nächste Tag mit einer freien Zeit. $unter = nicht vor diesem Tag.
     * @return array{0:?array<string,mixed>, 1:string, 2:string} Zeit, ihr Tag (ohne Zeit: der letzte gesuchte), warum es nicht der Wunsch wurde
     */
    private static function suchen(string $kennung, string $soll, int $minute, string $unter, string $was, array $eigene, array $paket, int $person, int $ohne = 0): array {
        $ab = max($soll, $unter);
        $ende = min(Zeit::plus($ab, self::SUCHE[$was]), Zeit::plus(Zeit::heute(), 2 * self::VORAUS));
        $grund = $soll < $unter ? Zeit::kurz($soll) . ' steht schon in der Liste' : '';
        for ($tag = $ab; $tag <= $ende; $tag = Zeit::plus($tag, 1)) {
            $f = self::tag($kennung, $tag, $eigene, $paket, $person, $ohne);
            $beste = $genau = null;
            foreach ($f['plaetze'] as $p) {
                $weit = abs(Zeit::minuteVon($p['beginn']) - $minute);
                if ($weit === 0) $genau = $p;
                if ($p['frei'] && ($beste === null || $weit < $beste[0])) $beste = [$weit, $p];
            }
            if ($beste) return [$beste[1], $tag, $grund ?: ($beste[0] ? Zeit::uhr($minute) . ' ' . self::warum($genau) : '')];
            if ($grund === '') $grund = match (true) { $f['zu'] !== '' => Zeit::kurz($tag) . ' ist geschlossen', Tagessperre::gilt($tag) => Zeit::kurz($tag) . ' ist gesperrt', !$f['fenster'] => 'am ' . Zeit::kurz($tag) . ' sind keine Termine', default => 'am ' . Zeit::kurz($tag) . ' ist nichts frei' };
        }
        return [null, $ende, $grund];
    }

    /** Warum ist diese Uhrzeit nicht zu haben? Steht hinter „10:20“ */
    private static function warum(?array $p): string {
        if ($p && $p['sperre']) return 'ist gesperrt';
        return match ($p['grund'] ?? '') { '' => 'gehört nicht zu den Terminzeiten', 'belegt' => 'ist vergeben', 'liste' => 'steht schon in der Liste', Frei::ONLINE => 'ist online angeboten', Frei::LUFT => 'soll als Luft frei bleiben', Frei::VOLL => 'geht nicht, die Höchstzahl ist erreicht', Frei::KNAPP => 'geht nicht, wir sind unterbesetzt', default => 'geht nicht (' . $p['grund'] . ')' };
    }

    /** Zeilen aus dem Formular, frühester zuerst; Zeilen ohne Zeit stehen an ihrem Wunschtag. @return list<array{beginn:int, art:string, tag:string}> */
    private static function liste(array $in): array {
        $o = [];
        $arten = is_array($in['mehr_art'] ?? null) ? array_values($in['mehr_art']) : []; $tage = is_array($in['mehr_tag'] ?? null) ? array_values($in['mehr_tag']) : [];
        foreach (is_array($in['mehr'] ?? null) ? array_values($in['mehr']) : [] as $i => $b) {
            $b = is_scalar($b) && ctype_digit((string)$b) && strlen((string)$b) < 12 ? (int)$b : 0;
            $o[] = ['beginn' => $b, 'art' => self::kennung($arten[$i] ?? null), 'tag' => $b ? Zeit::tagVon($b) : Zeit::tag($tage[$i] ?? null) ?? Zeit::heute()];
        }
        if (count($o) > self::MAX) throw new \InvalidArgumentException('Höchstens ' . self::MAX . ' Termine auf einmal.');
        usort($o, static fn(array $a, array $b): int => ($a['beginn'] ?: (int)Zeit::punkt($a['tag'], 1435)) <=> ($b['beginn'] ?: (int)Zeit::punkt($b['tag'], 1435)));
        return $o;
    }

    /** Jede Zeile noch einmal prüfen; was inzwischen weg ist, bekommt die nächstgelegene Zeit. */
    private static function pruefen(array $liste, array $paket, string $kennung, int $bei): array {
        $o = $gut = [];
        foreach ($liste as $i => $z) {
            $a = self::art($z['art']);
            $person = $z['art'] === $kennung ? $bei : 0;
            $tag = $z['tag'];
            if (!$z['beginn']) { $o[] = self::zeile($a, null, $tag, 'nichts frei'); continue; }
            $grund = '';
            $p = self::platz($z['art'], $tag, $z['beginn'], $gut, $paket, $person);
            if (!$p) {
                $andere = $gut;                                                                      // die Zeilen danach behalten ihre Zeit
                foreach (array_slice($liste, $i + 1) as $n) if ($n['beginn']) { $x = self::art($n['art']); $andere[] = self::eigen($x, ['beginn' => $n['beginn'], 'ende' => $n['beginn'] + (Frei::$laenger[$n['art']] ?? (int)$x['dauer']) * 60, 'fenster' => 0], $n['tag']); }
                [$p, $wo, $grund] = self::suchen($z['art'], $tag, Zeit::minuteVon($z['beginn']), max($tag, Zeit::heute()), 'reihe', $andere, $paket, $person);
                if ($p) $tag = $wo; else $grund = 'nichts frei bis ' . Zeit::kurz($wo);
            }
            if ($p) $gut[] = self::eigen($a, $p, $tag);
            $o[] = self::zeile($a, $p, $tag, $grund);
        }
        usort($o, static fn(array $a, array $b): int => $a['fehlt'] || $b['fehlt'] ? $a['tag'] <=> $b['tag'] : $a['beginn'] <=> $b['beginn']);
        return $o;
    }

    /** „andere Zeit“: freie Zeiten dieses Tages und der drei Tage davor und danach, immer nach dem ersten Termin. @return list<array{wann:string, zeiten:list<array{beginn:int, uhr:string}>}> */
    private static function um(array $liste, int $zeile, array $paket, string $kennung, int $bei): array {
        $z = $liste[$zeile] ?? throw new \InvalidArgumentException('Diese Zeile gibt es nicht mehr.');
        $eigene = [];
        foreach ($liste as $i => $x) if ($i !== $zeile && $x['beginn']) { $a = self::art($x['art']); if ($p = self::platz($x['art'], $x['tag'], $x['beginn'], [], $paket, 0)) $eigene[] = self::eigen($a, $p, $x['tag']); }
        self::art($z['art']);
        $o = [];
        for ($i = -3; $i <= 3; $i++) {
            if (($tag = Zeit::plus($z['tag'], $i)) < Zeit::heute()) continue;
            $frei = array_filter(self::tag($z['art'], $tag, $eigene, $paket, $z['art'] === $kennung ? $bei : 0)['plaetze'], static fn(array $p): bool => $p['frei'] && $p['beginn'] > $liste[0]['beginn'] && $p['beginn'] !== $z['beginn']);
            if ($frei) $o[] = ['wann' => Zeit::kurz($tag), 'zeiten' => array_values(array_map(static fn(array $p): array => ['beginn' => $p['beginn'], 'uhr' => $p['uhr']], $frei))];
        }
        return $o;
    }

    /** Was die Seite sonst noch zu einem Vorschlag braucht: Wortlaut der SMS ohne und mit Zettel. @return array<string,mixed> */
    public static function dazu(\PraxisherzModul $k, array $zeilen): array {
        $z = array_values(array_filter($zeilen, static fn(array $x): bool => !empty($x['beginn'])));
        return count($z) < 2 ? [] : ['sms' => ['ohne' => self::smsText($k, $z, false), 'mit' => self::smsText($k, $z, true)]];
    }

    // ---- Vergeben ---------------------------------------------------------------------------------------------------

    /** „reihe:wochen:1:6“, „folge:<Terminart>:werktage:3“ oder „davor:<Terminart>:5:9“: womit die Liste entstand; steht im Formular und nach einem Fehler in der Adresse. */
    public static function weg(mixed $t): string { return is_string($t) && preg_match('/^(reihe:(tage|wochen|monate):\d{1,2}:\d{1,2}|folge:[a-z0-9]{1,30}:(tage|werktage):\d{1,2}|davor:[a-z0-9]{1,30}:\d{1,2}:\d{1,2})$/D', $t) ? $t : ''; }

    /** Nach einem Fehler: Die Liste steht wieder da. Nur Zeiten und Terminarten, nie etwas zum Patienten. */
    public static function adresse(array $in): string {
        if (!is_array($in['mehr'] ?? null)) return '';
        try { $z = array_filter(self::liste($in), static fn(array $x): bool => $x['beginn'] > 0 && $x['art'] !== ''); } catch (\InvalidArgumentException) { return ''; }
        return count($z) < 2 ? '' : '&mehr=' . implode(',', array_column($z, 'beginn')) . '&mehr_art=' . implode(',', array_column($z, 'art')) . (($w = self::weg($in['mehr_weg'] ?? null)) !== '' ? '&mehr_weg=' . $w : '');
    }

    /** Aktion „vergeben“ mit einer Liste im Feld mehr[] = Beginn je Termin (mehr_art[] = Terminart): alle oder keiner. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun() */
    public static function vergeben(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $liste = self::liste($in);
        $art = self::text($in, 'terminart');
        foreach ($liste as $i => $z) if ($z['art'] === '') $liste[$i]['art'] = $art;
        if (!$liste || in_array(0, array_column($liste, 'beginn'), true)) throw new \InvalidArgumentException('Ein Termin hat noch keine Zeit. Es wurde nichts vergeben. Bitte eine andere Zeit wählen oder ihn weglassen.');
        $felder = array_diff_key($in, array_flip(['mehr', 'mehr_art', 'mehr_tag', 'mehr_weg', 'einschieben', 'tag', 'uhr']));
        if (count($liste) === 1) return Aktionen::tun($k, ['beginn' => (string)$liste[0]['beginn'], 'terminart' => $liste[0]['art']] + $felder, $login, $wer);
        $kennung = is_string($in['kennung'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $in['kennung']) ? $in['kennung'] : bin2hex(random_bytes(16));
        $weg = explode(':', self::weg($in['mehr_weg'] ?? null));
        // Der Termin, um den es geht: der erste, bei „Termin davor“ der zweite. An ihm hängen AU, Rezept, Anliegen und Erinnerung
        $davor = self::davorListe($in, $liste);
        $h = $davor ? 1 : 0;
        if (!$davor) array_splice($weg, 0, 1, $weg[0] === 'davor' ? [''] : [$weg[0]]);
        // Aus dem Telefon über „Andere Zeit“: Der Patient steht fest und kommt nie aus dem Formular; fehlen die Angaben, meldet das der erste Termin
        if (self::text($felder, 'vorgang') !== '') $felder['patient'] = Anliegen::gemerkt($k, $felder['vorgang'], $login)['patient'] ?? [];
        [$ids, $neu, $hinweise] = Speicher::schreiben(static function () use ($k, $liste, $felder, $art, $kennung, $weg, $davor, $h, $login, $wer): array {
            $ids = $neu = $hinweise = [];
            foreach ($liste as $i => $z) {
                $f = ['terminart' => $z['art'], 'beginn' => (string)$z['beginn'], 'kennung' => $i !== $h ? substr(hash('sha256', $kennung . '|' . $i), 0, 32) : $kennung] + ($i ? ['schon' => '1'] : []) + $felder;
                if ($i !== $h) unset($f['au'], $f['au_vor'], $f['au_tage'], $f['rezept'], $f['vorgang']);   // AU und Rezept gibt es einmal
                if ($z['art'] !== $art) unset($f['anliegen'], $f['beratung'], $f['bei']);            // gehören zur gewählten Terminart
                try { $e = $i === $h && self::text($f, 'vorgang') !== '' ? Anliegen::ausFormular($k, $f, $login, $wer) : Termine::vergeben($k, $f, $wer); }
                catch (Belegt $b) { throw new Belegt(Zeit::kurz($z['tag']) . ', ' . Zeit::uhrVon($z['beginn']) . ($b->mehr || !str_ends_with($b->getMessage(), '(belegt).') ? ' ist nicht mehr frei.' : ' ist gerade vergeben worden.') . ' Es wurde noch nichts eingetragen.', false); }
                $ids[] = $e['id']; $neu[] = $e['neu'];
                array_push($hinweise, ...$e['hinweise']);
            }
            if (!in_array(true, $neu, true)) return [$ids, false, []];                               // derselbe Klick zweimal
            if (in_array(false, $neu, true)) throw new \InvalidArgumentException('Ein Teil dieser Termine steht schon in der Liste. Es wurde nichts vergeben. Bitte die Seite neu laden.');
            if ($davor) { self::paarAnlegen($ids[0], $ids[1], $davor[1], $davor[2], $wer); return [$ids, true, array_values(array_unique($hinweise))]; }
            $folge = $weg[0] === 'folge' && count($liste) === 2 && $liste[1]['art'] === $weg[1];
            Speicher::tun('INSERT INTO verbund(wer, art) VALUES(?, ?)', [mb_substr($wer, 0, 120), $folge ? 'folge' : 'reihe']);
            $v = (int)Speicher::pdo()->lastInsertId();
            // Ersetzt einer davon einen ausgefallenen aus einer anderen Reihe: Dort bleibt dessen Platz, dieser gehört zu den neuen
            foreach (Speicher::zeilen('SELECT neu, termin FROM ausfall_termine WHERE neu IN (SELECT value FROM json_each(?))', [json_encode($ids)]) as $x) self::umziehen((int)$x['neu'], (int)$x['termin']);
            foreach ($ids as $i => $id) Speicher::tun('UPDATE termine SET verbund = ?, verbund_nr = ? WHERE id = ?', [$v, $i + 1, $id]);
            if ($folge) Speicher::tun('INSERT INTO verbund_schritte(verbund, nr, mindestens, einheit) VALUES(?, 2, ?, ?)', [$v, (int)$weg[3], $weg[2]]);
            return [$ids, true, array_values(array_unique($hinweise))];
        });
        $ziel = '/?tag=' . $liste[$h]['tag'] . '&id=' . $ids[$h];
        if (!$neu) return ['Diese Termine stehen schon in der Liste.', $ziel];
        $nummer = Aktionen::nummer($k, $in, $ids[0], $wer);
        [$gedruckt, $zettel] = empty($in['zettel']) ? [false, ''] : Bon::druckenMehrere($k, $ids, $wer);
        [$n, $dazu] = self::sms($k, $in, $ids, 'neu', $wer, $gedruckt);                              // nach dem Zettel: Die SMS nennt ihn nur, wenn es ihn gibt
        Rueckgaengig::merken($login, 'mehrere', $ids, $n);
        return [implode(' ', array_filter(['Termine vergeben.', $nummer, $dazu, $zettel, Aktionen::danach('nachVergeben', $k, $in, $ids[$h], $wer), ...$hinweise])), $ziel];
    }

    /** Eine SMS für alle, sie hängt am ersten Termin. @param list<int> $ids @return array{0:list<int>, 1:string} Nummer der Nachricht, Zusatz zur Meldung */
    private static function sms(\PraxisherzModul $k, array $in, array $ids, string $art, string $wer, bool $zettel = false): array {
        if (empty($in['sms'])) return [[], ''];
        $termine = array_map(static fn(int $id): array => (array)Termine::eins($k, $id), $ids);
        try { $n = Nachricht::senden($k, $ids[0], $art, $wer, $in['fremd'] ?? '', false, false, $in['anders'] ?? '', $art === 'absage' ? self::absageText($k, $termine, true) : self::smsText($k, $termine, $zettel, $art === 'verlegt')); }
        catch (\InvalidArgumentException $e) { return [[], 'Keine SMS: ' . $e->getMessage()]; }
        Speicher::tun('UPDATE verbund SET ' . ($art === 'absage' ? 'absage' : 'sms') . ' = ? WHERE id = (SELECT verbund FROM termine WHERE id = ?)', [$n, $ids[0]]);
        return [[$n], ''];
    }

    // ---- Wortlaut ---------------------------------------------------------------------------------------------------

    /** „12. September um 10:20 Uhr“, beim Telefontermin „ab“; das Jahr nur, wenn es fern ist */
    private static function wann(array $t): string { $tag = Zeit::tagVon($t['beginn']); return Zeit::tagMonat($tag, Zeit::abstand(Zeit::heute(), $tag) > 330) . (Anruf::istAnruf($t) ? ' ab ' : ' um ') . Zeit::uhrVon($t['beginn']) . ' Uhr'; }

    /** Ohne Name, Terminart und Link: Zum Absagen ruft der Patient an. @param list<array<string,mixed>> $z mit beginn und anruf, frühester zuerst */
    public static function smsText(\PraxisherzModul $k, array $z, bool $zettel, bool $verlegt = false): string {
        $gruss = ' ' . Nachricht::gruss($k);
        if (count($z) > 2) {
            $tag = Zeit::tagVon($z[0]['beginn']);
            $s = 'Ihre ' . count($z) . ($verlegt ? ' Termine sind verlegt. Der erste ist jetzt am ' : ' Termine stehen fest. Der erste ist am ') . Zeit::satz($tag, Zeit::uhrVon($z[0]['beginn']), Anruf::istAnruf($z[0])) . '.';
            return Nachricht::kuerzen(array_merge($zettel ? ['Guten Tag, ' . $s . ' Alle Termine stehen auf Ihrem Zettel.' . $gruss, $s . ' Alle Termine stehen auf Ihrem Zettel.' . $gruss] : [], ['Guten Tag, ' . $s . $gruss, $s . $gruss]));
        }
        [$a, $b] = [self::wann($z[0]), self::wann($z[1])];
        $s = match ([Anruf::istAnruf($z[0]), Anruf::istAnruf($z[1])]) {
            [false, false] => 'Ihre Termine sind am ' . $a . ' und am ' . $b . '.',
            [true, true] => 'Wir rufen Sie am ' . $a . ' und am ' . $b . ' an.',
            [false, true] => 'Ihr Termin ist am ' . $a . '. Wir rufen Sie am ' . $b . ' an.',
            default => 'Wir rufen Sie am ' . $a . ' an. Ihr Termin ist am ' . $b . '.',
        };
        if ($verlegt) $s = (string)preg_replace('/^(Ihre Termine sind|Ihr Termin ist|Wir rufen Sie) /', '$1 jetzt ', $s);
        return Nachricht::kuerzen([self::anrede($s) . $gruss, $s . $gruss]);
    }

    /** „Guten Tag, Ihre …“, „Guten Tag, wir …“ */
    private static function anrede(string $s): string { return 'Guten Tag, ' . (str_starts_with($s, 'Wir') ? lcfirst($s) : $s); }

    /** Eine SMS für alle, die entfallen. $wunsch = der Patient hat selbst abgesagt: nur bestätigen */
    public static function absageText(\PraxisherzModul $k, array $z, bool $wunsch = false): string {
        $gruss = ($wunsch ? ' ' : ' Bitte rufen Sie uns an. ') . Nachricht::gruss($k); $ist = $wunsch ? ' sind abgesagt.' : ' entfallen leider.';
        $tag = Zeit::tagVon($z[0]['beginn']);
        $s = count($z) > 2 ? 'Ihre ' . count($z) . ' Termine ab ' . (string)preg_replace('/ (um|ab) \d\d:\d\d Uhr$/D', '', Zeit::satz($tag, Zeit::uhrVon($z[0]['beginn']))) . $ist : 'Ihre Termine am ' . self::wann($z[0]) . ' und am ' . self::wann($z[1]) . $ist;
        return Nachricht::kuerzen(['Guten Tag, ' . $s . $gruss, $s . $gruss]);
    }

    /** Steht dieser Termin in der SMS zu einem anderen? @param array<string,mixed> $t Termine::eins() @return array{tag:string, stand:string}|null */
    public static function smsTermin(array $t): ?array {
        if (!$t['verbund'] || ($t['stand'] !== 'abgesagt' && $t['ersetzt'] !== null)) return null;   // verlegt: Die gemeinsame SMS nennt noch die alte Zeit
        $z = Speicher::zeile('SELECT n.stand, n.termin, o.tag FROM verbund v JOIN nachrichten n ON n.id = v.' . ($t['stand'] === 'abgesagt' ? 'absage' : 'sms') . ' JOIN termine o ON o.id = n.termin WHERE v.id = ?', [$t['verbund']]);
        return $z && (int)$z['termin'] !== $t['id'] && $z['stand'] !== 'zurueck' ? ['tag' => (string)$z['tag'], 'stand' => (string)$z['stand']] : null;
    }

    // ---- Zusammengehörige Termine -----------------------------------------------------------------------------------

    /** Termine, die zusammengehören und gelten, frühester zuerst. @return list<array{id:int, tag:string, beginn:int, stand:string}> */
    public static function alle(int $verbund): array {
        return $verbund ? array_map(static fn(array $z): array => ['id' => (int)$z['id'], 'tag' => (string)$z['tag'], 'beginn' => (int)$z['beginn'], 'stand' => (string)$z['stand']],
            Speicher::zeilen('SELECT id, tag, beginn, stand FROM termine WHERE verbund = ? AND stand IN ' . self::LEBT . ' ORDER BY beginn, id', [$verbund])) : [];
    }

    /** Dieser und alle späteren, die noch offen sind; bei dem, auf den es ankommt, auch der davor. @return list<int> */
    public static function abHier(int $id): array {
        return array_map('intval', array_column(Speicher::zeilen('SELECT s.id FROM termine t JOIN termine s ON s.verbund = t.verbund AND (s.beginn > t.beginn OR (s.beginn = t.beginn AND s.id >= t.id) OR t.verbund_nr = (SELECT haupt FROM verbund WHERE id = t.verbund)) WHERE t.id = CAST(? AS INTEGER) AND t.stand IN ' . self::OFFEN . ' AND s.stand IN ' . self::OFFEN . ' ORDER BY s.beginn, s.id', [$id]), 'id'));
    }

    /** Aktion „absagen“ mit dem Feld ab_hier: dieser und alle späteren, die dazugehören. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun() */
    public static function absagen(\PraxisherzModul $k, int $id, array $in, string $login, string $wer): array {
        $ids = Speicher::schreiben(static function () use ($k, $id, $in, $wer): array {
            $ids = self::abHier($id);
            if (count($ids) < 2) return [];
            foreach ($ids as $t) Termine::absagen($k, $t, $wer, $t === $id && is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, Aktionen::vonPraxis($in) ? 'abgesagt' : Termine::WUNSCH);
            return $ids;
        });
        if (!$ids) return Aktionen::tun($k, ['ab_hier' => '0'] + $in, $login, $wer);                  // die anderen gibt es nicht mehr
        if (Aktionen::vonPraxis($in)) {
            [$n, $dazu] = Absage::praxis($k, $ids, $wer, $in['weg'] ?? '');
            if ($n) Speicher::tun('UPDATE verbund SET absage = ? WHERE id = (SELECT verbund FROM termine WHERE id = ?)', [$n[0], $ids[0]]);
        } else [$n, $dazu] = self::sms($k, $in, $ids, 'absage', $wer);
        Rueckgaengig::merkenEigen($login, 'mehrere-absagen', implode(',', $ids) . '|' . implode(',', $n));
        $z = (array)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$id]);
        return [implode(' ', array_filter(['Termine abgesagt.', count($ids) . ' Termine ab ' . Zeit::kurz((string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$ids[0]])['tag'] ?? $z['tag'])) . ' entfallen' . ($n && $dazu === '' ? ', eine SMS geht hinaus.' : '.'), $dazu, Aktionen::danach('nachAbsagen', $k, $in, $id, $wer)])), '/?tag=' . $z['tag'] . '&id=' . $id];
    }

    /**
     * Aktion „verlegen“ mit dem Feld ab_hier: Der gewählte Termin kommt genau auf die neue Zeit, alle späteren rücken um dieselben Tage und Minuten mit; ist dort nichts frei, auf die nächstgelegene Zeit.
     * Alle oder keiner. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun()
     */
    public static function verlegen(\PraxisherzModul $k, int $id, array $in, string $login, string $wer): array {
        $e = Speicher::schreiben(static function () use ($k, $id, $in, $wer): ?array {
            $ids = self::abHier($id);
            if (count($ids) < 2) return null;
            $zeilen = array_column(Speicher::zeilen('SELECT id, terminart, tag, beginn FROM termine WHERE id IN (SELECT value FROM json_each(?))', [json_encode($ids)]), null, 'id');
            [$hin, $um] = Termine::zeitpunkt($in);
            $alt = $zeilen[$id]; $paket = Oeffnung::paket($k);
            $tage = Zeit::abstand((string)$alt['tag'], $hin); $minuten = $um - Zeit::minuteVon((int)$alt['beginn']);
            $folge = $hinweise = $anders = $wo = [];
            if (($d = self::davor($id)) && in_array($d['id'], $ids, true)) {                         // „Termin davor“: Der bleibt, wenn der Abstand noch passt
                $x = Termine::verlegen($k, $id, ['reihe' => 1] + $in, $wer); $folge[] = $wo[$id] = $x['id']; $hinweise = $x['hinweise']; $wo[$d['id']] = $d['id'];
                $n = Zeit::abstand($d['tag'], $hin);
                if ($n < $d['von'] || $n > $d['bis']) {
                    [$p, $am, $grund] = self::suchenDavor((string)$zeilen[$d['id']]['terminart'], $hin, $d['von'], $d['bis'], [], $paket, $d['id']);
                    if (!$p) throw new \InvalidArgumentException('Für „' . $d['name'] . '“ ist vor ' . Zeit::kurz($hin) . ' nichts frei. Es wurde nichts verlegt. Bitte eine andere Zeit wählen oder „nur dieser“.');
                    if ($p['beginn'] !== $d['beginn']) { $x = Termine::verlegen($k, $d['id'], ['reihe' => 1, 'beginn' => $p['beginn']], $wer); $folge[] = $wo[$d['id']] = $x['id']; array_push($hinweise, ...$x['hinweise']); }
                    if ($grund !== '') $anders[$p['beginn']] = Zeit::kurz($am) . ', ' . $p['uhr'] . ' (' . $grund . ')';
                }
            } else
            // Nach hinten der letzte zuerst, sonst stünde jedem der nächste im Weg
            foreach ($tage > 0 ? array_reverse($ids) : $ids as $t) {
                if ($t === $id) { $x = Termine::verlegen($k, $id, ['reihe' => 1] + $in, $wer); $folge[] = $wo[$id] = $x['id']; array_push($hinweise, ...$x['hinweise']); continue; }
                $z = $zeilen[$t]; $art = (string)$z['terminart'];
                $soll = Zeit::plus((string)$z['tag'], $tage);
                $minute = max(0, min(1435, Zeit::minuteVon((int)$z['beginn']) + ($art === $alt['terminart'] ? $minuten : 0)));
                $leute = Ressourcen::bedarf($art)['personen'];
                $bei = count($leute) > 1 && in_array($b = Ressourcen::jeTermin((string)$z['tag'])[$t]['id'] ?? 0, $leute, true) ? $b : 0;      // zuerst bei derselben Person
                $vorher = Frei::$laenger;
                try {
                    Frei::$laenger = [$art => Terminarten::dauer((array)Terminarten::eine($art), Termine::anliegenVon($t))];      // sein Anlass braucht vielleicht länger als die Terminart
                    [$p, $am, $grund] = self::suchen($art, $soll, $minute, max($hin, Zeit::heute()), 'reihe', [], $paket, $bei, $t);
                    if (!$p && $bei) [$p, $am, $grund] = self::suchen($art, $soll, $minute, max($hin, Zeit::heute()), 'reihe', [], $paket, 0, $t);
                } finally { Frei::$laenger = $vorher; }
                if (!$p) throw new \InvalidArgumentException('Für den Termin vom ' . Zeit::kurz((string)$z['tag']) . ' ist ab ' . Zeit::kurz($soll) . ' eine Woche lang nichts frei. Es wurde nichts verlegt.');
                if ($p['beginn'] === (int)$z['beginn']) { $wo[$t] = $t; continue; }
                $x = Termine::verlegen($k, $t, ['reihe' => 1, 'beginn' => $p['beginn'], 'bei' => $bei && in_array($bei, array_column($p['ressourcen'], 0), true) ? (string)$bei : ''], $wer);
                $folge[] = $wo[$t] = $x['id'];
                array_push($hinweise, ...$x['hinweise']);
                if ($grund !== '') $anders[$p['beginn']] = Zeit::kurz($am) . ', ' . $p['uhr'] . ' (' . $grund . ')';
            }
            foreach ($wo as $n) array_push($hinweise, ...self::hinweise($n));
            ksort($anders);
            return ['ids' => array_values(array_map(static fn(int $t): int => $wo[$t], $ids)), 'folge' => array_reverse($folge), 'hinweise' => array_values(array_unique($hinweise)), 'anders' => $anders];
        });
        if (!$e) return Aktionen::tun($k, ['ab_hier' => '0'] + $in, $login, $wer);                   // die anderen gibt es nicht mehr
        [$gedruckt, $zettel] = empty($in['zettel']) ? [false, ''] : Bon::druckenMehrere($k, $e['ids'], $wer);
        [$n, $dazu] = self::sms($k, $in, $e['ids'], 'verlegt', $wer, $gedruckt);
        Rueckgaengig::merkenEigen($login, 'mehrere-verlegen', implode(',', $e['folge']) . '|' . implode(',', $n));
        $z = (array)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$e['ids'][0]]);
        return [implode(' ', array_filter(['Termine verlegt.', count($e['ids']) . ' Termine ab ' . Zeit::kurz((string)$z['tag']), $e['anders'] ? 'Nicht genau wie gewünscht: ' . implode(', ', $e['anders']) . '.' : '', $dazu, $zettel, ...$e['hinweise']])), '/?tag=' . $z['tag'] . '&id=' . $e['ids'][0]];
    }

    /** Verlegt oder verschoben: Die Zugehörigkeit zieht auf den neuen Termin um (in der Schreibsperre), beim Zurücknehmen auf den alten. Passt der Abstand wieder, ist der Fall unter „Bitte klären“ erledigt. */
    public static function umziehen(int $von, int $nach): void {
        $t = Speicher::zeile('SELECT verbund, verbund_nr FROM termine WHERE id = ? AND verbund IS NOT NULL', [$von]);
        if (!$t) return;
        Speicher::tun('UPDATE termine SET verbund = NULL, verbund_nr = NULL WHERE id = ?', [$von]);
        Speicher::tun('UPDATE termine SET verbund = ?, verbund_nr = ? WHERE id = ?', [$t['verbund'], $t['verbund_nr'], $nach]);
        // Passt der Abstand jetzt, ist der Fall erledigt; wird das Verlegen zurückgenommen, steht er wieder da
        Speicher::tun("UPDATE klaeren SET termin = ? WHERE termin = ? AND grund = 'abstand'", [$nach, $von]);
        foreach (Speicher::zeilen("SELECT k.id, k.termin, k.erledigt FROM klaeren k JOIN termine t ON t.id = k.termin WHERE t.verbund = ? AND k.grund = 'abstand' AND (k.erledigt = 0 OR k.wer = 'verlegt')", [$t['verbund']]) as $z) {
            $gut = !self::hinweise((int)$z['termin']);
            if ($gut === !(int)$z['erledigt']) Speicher::tun('UPDATE klaeren SET erledigt = ?, wer = ? WHERE id = ?', $gut ? [Zeit::jetzt(), 'verlegt', $z['id']] : [0, '', $z['id']]);
        }
    }

    /** Nach dem Verlegen: Passt der Abstand zu den anderen noch? @return list<string> Hinweise für die Meldung, ohne Patient */
    public static function hinweise(int $id): array {
        return array_values(array_filter(array_map(self::urteil(...), self::schritte($id)), static fn(string $x): bool => $x !== ''));
    }

    /** Hielte dieser Termin zu dieser Zeit den Abstand zu denen, die dazugehören? */
    public static function passt(int $id, string $tag, int $beginn): bool {
        foreach (self::schritte($id) as $s) if (self::urteil(($s['a'] === $id ? ['von' => $tag, 'erst' => $beginn] : ['bis' => $tag, 'dann' => $beginn]) + $s) !== '') return false;
        return true;
    }

    /** Abstände zum Termin davor und danach. @return list<array<string,mixed>> */
    private static function schritte(int $id): array {
        $t = Speicher::zeile('SELECT verbund, verbund_nr FROM termine WHERE id = ? AND verbund IS NOT NULL', [$id]);
        // „verlegt“ mit Zugehörigkeit gibt es nur, während ein Verlegen zurückgenommen wird
        return $t ? Speicher::zeilen('SELECT CAST(a.id AS INTEGER) AS a, s.mindestens, s.hoechstens, s.einheit, a.tag AS von, b.tag AS bis, a.beginn AS erst, b.beginn AS dann, x.name AS davor, y.name AS danach FROM verbund_schritte s JOIN termine a ON a.verbund = s.verbund AND a.verbund_nr = s.nr - 1 JOIN termine b ON b.verbund = s.verbund AND b.verbund_nr = s.nr
            JOIN terminarten x ON x.kennung = a.terminart JOIN terminarten y ON y.kennung = b.terminart WHERE s.verbund = ? AND s.nr IN (CAST(? AS INTEGER), CAST(? AS INTEGER) + 1) AND a.stand <> \'abgesagt\' AND b.stand IN (\'halten\', \'vorgemerkt\', \'gebucht\', \'verlegt\')', [$t['verbund'], $t['verbund_nr'], $t['verbund_nr']]) : [];
    }

    /** Hinweis zu einem Abstand, '' = er passt */
    private static function urteil(array $s): string {
        if ((int)$s['dann'] <= (int)$s['erst']) return '„' . $s['danach'] . '“ liegt jetzt vor „' . $s['davor'] . '“.';
        $n = self::abstand(Oeffnung::paket(\kal_modul()), (string)$s['von'], (string)$s['bis'], (string)$s['einheit']);
        if ($n < (int)$s['mindestens']) return 'Bis „' . $s['danach'] . '“ ' . ($n === 1 ? 'ist' : 'sind') . ' es nur noch ' . self::abstandText($n, (string)$s['einheit']) . ' (gewünscht ' . $s['mindestens'] . ($s['hoechstens'] !== null ? ' bis ' . $s['hoechstens'] : '') . ').';
        return $s['hoechstens'] !== null && $n > (int)$s['hoechstens'] ? 'Bis „' . $s['danach'] . '“ sind es jetzt ' . self::abstandText($n, (string)$s['einheit']) . ' (gewünscht ' . $s['mindestens'] . ' bis ' . $s['hoechstens'] . ').' : '';
    }

    // ---- Rückgängig -------------------------------------------------------------------------------------------------

    /** „Rückgängig“ nach dem Vergeben mehrerer: alle oder keiner. @param list<int> $termine @param list<int> $nachrichten @return string Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, array $termine, array $nachrichten, string $wer): string {
        $zettel = array_filter($termine, Bon::gedruckt(...)) ? ' Bitte den Zettel wegwerfen.' : '';
        self::zurueck($k, $termine, $nachrichten, static fn(int $t) => Termine::absagen($k, $t, $wer, null, 'zurückgenommen'));
        return 'Zurückgenommen. Die ' . count($termine) . ' Zeiten sind wieder frei.' . $zettel;
    }

    /** „Rückgängig“ nach „ab hier alle absagen“. $daten = Nummern der Termine und der SMS */
    public static function absagenZurueck(\PraxisherzModul $k, string $daten, string $wer): string {
        [$ids, $n] = array_map(static fn(string $l): array => array_map('intval', array_filter(explode(',', $l), 'ctype_digit')), explode('|', $daten . '|'));
        self::zurueck($k, $ids, $n, static fn(int $t) => Termine::zurueckholen($k, $t, $wer, false, false));
        return count($ids) . ' Termine wieder eingetragen.';
    }

    /** „Rückgängig“ nach „ab hier alle verlegen“. $daten = Nummern der neuen Termine, der zuletzt verlegte zuerst, und der SMS */
    public static function verlegenZurueck(\PraxisherzModul $k, string $daten, string $wer): string {
        [$ids, $n] = array_map(static fn(string $l): array => array_map('intval', array_filter(explode(',', $l), 'ctype_digit')), explode('|', $daten . '|'));
        self::zurueck($k, $ids, $n, static fn(int $t) => Termine::verlegenZurueck($k, $t, $wer));
        return 'Zurückgenommen. Alle Termine stehen wieder wie vorher.';
    }

    /** In einer Schreibsperre: zuerst die Termine, zuletzt die eine SMS. Scheitert etwas, bleibt alles. */
    private static function zurueck(\PraxisherzModul $k, array $termine, array $nachrichten, callable $tun): void {
        if (!$termine) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        try {
            Speicher::schreiben(static function () use ($k, $termine, $nachrichten, $tun): void {
                foreach ($termine as $t) $tun($t);
                foreach ($nachrichten as $n) if (!Nachricht::zurueck($k, $n)) throw new \InvalidArgumentException('Die SMS ist schon verschickt.');
            });
        } catch (\InvalidArgumentException | Belegt $e) { throw new \InvalidArgumentException($e->getMessage() . ' Es bleibt alles, wie es ist.'); }
    }
}
