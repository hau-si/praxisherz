<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Mehrere Termine in einem Zug (nur Team): „Wiederholen“ und „Zweiter Termin danach“. Zusammen gehören sie über termine.verbund und verbund_nr; verbund_schritte merkt sich den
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
     * reihe (abstand, einheit tage|wochen|monate, anzahl) | folge (folge, mindestens, einheit tage|werktage) | liste (mehr[], mehr_art[], mehr_tag[]: noch einmal prüfen) |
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
            return $weg === 'um' ? self::um($liste, self::zahl($in, 'zeile', 1, self::MAX, 'Zeile'), $paket, $kennung, $bei) : self::pruefen($liste, $paket, $kennung, $bei);
        }
        $a = self::art($kennung);
        $beginn = ctype_digit(self::text($in, 'beginn')) && strlen(self::text($in, 'beginn')) < 12 ? (int)self::text($in, 'beginn') : 0;
        if (!$beginn || !($p = self::platz($kennung, Zeit::tagVon($beginn), $beginn, [], $paket, $bei))) throw new \InvalidArgumentException('Bitte zuerst oben eine freie Zeit wählen.');
        $tag = Zeit::tagVon($beginn);
        $o = [self::zeile($a, $p, $tag)];
        $eigene = [self::eigen($a, $p, $tag)];
        $minute = Zeit::minuteVon($beginn);
        if ($weg === 'folge') {
            $f = self::art(self::kennung($in['folge'] ?? null));
            if (!Zeitplan::hatZeiten((string)$f['kennung'])) throw new \InvalidArgumentException('„' . $f['name'] . '“ hat noch keine Terminzeiten.');
            [$n, $einheit] = self::abstandLesen($in);
            $ab = self::fruehestens($paket, $tag, $n, $einheit);
            [$p, $wo] = self::suchen((string)$f['kennung'], $ab, $minute, $ab, 'folge', $eigene, $paket, $f['kennung'] === $kennung ? $bei : 0);
            return [$o[0], self::zeile($f, $p, $p ? $wo : $ab, $p ? '' : 'nichts frei bis ' . Zeit::kurz($wo))];
        }
        if ($weg !== 'reihe') throw new \InvalidArgumentException('Bitte „Wiederholen“ oder „Zweiter Termin danach“ wählen.');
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

    /** @return array<string,mixed> */
    private static function zeile(array $a, ?array $p, string $tag, string $grund = ''): array {
        return ['beginn' => $p['beginn'] ?? 0, 'tag' => $tag, 'wann' => Zeit::kurz($tag), 'uhr' => $p['uhr'] ?? '', 'art' => (string)$a['kennung'], 'name' => (string)$a['name'], 'anruf' => Anruf::istAnruf($a), 'grund' => $grund, 'fehlt' => $p === null];
    }

    /** Zeile, wie sie gegen Überschneidungen und Höchstzahlen zählt */
    private static function eigen(array $a, array $p, string $tag): array {
        return ['art' => (string)$a['kennung'], 'tag' => $tag, 'fenster' => $p['fenster'], 'von' => $p['beginn'] - (int)$a['puffer_vor'] * 60, 'bis' => $p['ende'] + (int)$a['puffer_nach'] * 60];
    }

    /** Alle Zeiten eines Tages, „frei“ auch mit Rücksicht auf die eigenen Zeilen. @param list<array<string,mixed>> $eigene */
    private static function tag(string $kennung, string $tag, array $eigene, array $paket, int $person, int $ohne = 0): array {
        $f = Frei::tag($kennung, $tag, $paket, $ohne, $person);
        if (!$eigene || !$f['plaetze']) return $f;
        $a = (array)Terminarten::eine($kennung);
        $gleich = array_filter($eigene, static fn(array $e): bool => $e['art'] === $kennung);
        $am = array_filter($gleich, static fn(array $e): bool => $e['tag'] === $tag);
        $rest = Obergrenze::rest($kennung, $tag);
        $mo = Zeit::montag($tag);
        $voll = ($rest['tag'] !== null && count($am) >= $rest['tag']) || ($rest['woche'] !== null && count(array_filter($gleich, static fn(array $e): bool => Zeit::montag($e['tag']) === $mo)) >= $rest['woche']);
        $fenster = array_column($f['fenster'], 'rest', 'id');
        foreach ($f['plaetze'] as $i => $p) {
            if (!$p['frei']) continue;
            $x = self::eigen($a, $p, $tag);
            $r = $fenster[$p['fenster']] ?? null;
            if (array_filter($eigene, static fn(array $e): bool => $e['von'] < $x['bis'] && $e['bis'] > $x['von'])) $f['plaetze'][$i] = ['frei' => false, 'grund' => 'liste'] + $p;
            elseif ($voll || ($r !== null && count(array_filter($am, static fn(array $e): bool => $e['fenster'] === $p['fenster'])) >= $r)) $f['plaetze'][$i] = ['frei' => false, 'grund' => Frei::VOLL] + $p;
        }
        return $f;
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

    /** „reihe:wochen:1:6“ oder „folge:<Terminart>:werktage:3“: womit die Liste entstand; steht im Formular und nach einem Fehler in der Adresse. */
    public static function weg(mixed $t): string { return is_string($t) && preg_match('/^(reihe:(tage|wochen|monate):\d{1,2}:\d{1,2}|folge:[a-z0-9]{1,30}:(tage|werktage):\d{1,2})$/D', $t) ? $t : ''; }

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
        // Aus dem Telefon über „Andere Zeit“: Der Patient steht fest und kommt nie aus dem Formular; fehlen die Angaben, meldet das der erste Termin
        if (self::text($felder, 'vorgang') !== '') $felder['patient'] = Anliegen::gemerkt($k, $felder['vorgang'], $login)['patient'] ?? [];
        [$ids, $neu, $hinweise] = Speicher::schreiben(static function () use ($k, $liste, $felder, $art, $kennung, $weg, $login, $wer): array {
            $ids = $neu = $hinweise = [];
            foreach ($liste as $i => $z) {
                $f = ['terminart' => $z['art'], 'beginn' => (string)$z['beginn'], 'kennung' => $i ? substr(hash('sha256', $kennung . '|' . $i), 0, 32) : $kennung] + ($i ? ['schon' => '1'] : []) + $felder;
                if ($i) unset($f['au'], $f['au_vor'], $f['au_tage'], $f['rezept'], $f['vorgang']);   // AU und Rezept gibt es einmal
                if ($z['art'] !== $art) unset($f['anliegen'], $f['beratung'], $f['bei']);            // gehören zur gewählten Terminart
                try { $e = !$i && self::text($f, 'vorgang') !== '' ? Anliegen::ausFormular($k, $f, $login, $wer) : Termine::vergeben($k, $f, $wer); }
                catch (Belegt $b) { throw new Belegt(Zeit::kurz($z['tag']) . ', ' . Zeit::uhrVon($z['beginn']) . ($b->mehr || !str_ends_with($b->getMessage(), '(belegt).') ? ' ist nicht mehr frei.' : ' ist gerade vergeben worden.') . ' Es wurde noch nichts eingetragen.', false); }
                $ids[] = $e['id']; $neu[] = $e['neu'];
                array_push($hinweise, ...$e['hinweise']);
            }
            if (!in_array(true, $neu, true)) return [$ids, false, []];                               // derselbe Klick zweimal
            if (in_array(false, $neu, true)) throw new \InvalidArgumentException('Ein Teil dieser Termine steht schon in der Liste. Es wurde nichts vergeben. Bitte die Seite neu laden.');
            $folge = $weg[0] === 'folge' && count($liste) === 2 && $liste[1]['art'] === $weg[1];
            Speicher::tun('INSERT INTO verbund(wer, art) VALUES(?, ?)', [mb_substr($wer, 0, 120), $folge ? 'folge' : 'reihe']);
            $v = (int)Speicher::pdo()->lastInsertId();
            // Ersetzt einer davon einen ausgefallenen aus einer anderen Reihe: Dort bleibt dessen Platz, dieser gehört zu den neuen
            foreach (Speicher::zeilen('SELECT neu, termin FROM ausfall_termine WHERE neu IN (SELECT value FROM json_each(?))', [json_encode($ids)]) as $x) self::umziehen((int)$x['neu'], (int)$x['termin']);
            foreach ($ids as $i => $id) Speicher::tun('UPDATE termine SET verbund = ?, verbund_nr = ? WHERE id = ?', [$v, $i + 1, $id]);
            if ($folge) Speicher::tun('INSERT INTO verbund_schritte(verbund, nr, mindestens, einheit) VALUES(?, 2, ?, ?)', [$v, (int)$weg[3], $weg[2]]);
            return [$ids, true, array_values(array_unique($hinweise))];
        });
        $ziel = '/?tag=' . $liste[0]['tag'] . '&id=' . $ids[0];
        if (!$neu) return ['Diese Termine stehen schon in der Liste.', $ziel];
        $nummer = Aktionen::nummer($k, $in, $ids[0], $wer);
        [$gedruckt, $zettel] = empty($in['zettel']) ? [false, ''] : Bon::druckenMehrere($k, $ids, $wer);
        [$n, $dazu] = self::sms($k, $in, $ids, 'neu', $wer, $gedruckt);                              // nach dem Zettel: Die SMS nennt ihn nur, wenn es ihn gibt
        Rueckgaengig::merken($login, 'mehrere', $ids, $n);
        return [implode(' ', array_filter(['Termine vergeben.', $nummer, $dazu, $zettel, Aktionen::danach('nachVergeben', $k, $in, $ids[0], $wer), ...$hinweise])), $ziel];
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

    /** Dieser und alle späteren, die noch offen sind. @return list<int> */
    public static function abHier(int $id): array {
        return array_map('intval', array_column(Speicher::zeilen('SELECT s.id FROM termine t JOIN termine s ON s.verbund = t.verbund AND (s.beginn > t.beginn OR (s.beginn = t.beginn AND s.id >= t.id)) WHERE t.id = CAST(? AS INTEGER) AND t.stand IN ' . self::OFFEN . ' AND s.stand IN ' . self::OFFEN . ' ORDER BY s.beginn, s.id', [$id]), 'id'));
    }

    /** Aktion „absagen“ mit dem Feld ab_hier: dieser und alle späteren, die dazugehören. @param array<string,mixed> $in @return array{0:string, 1:string} wie Aktionen::tun() */
    public static function absagen(\PraxisherzModul $k, int $id, array $in, string $login, string $wer): array {
        $ids = Speicher::schreiben(static function () use ($k, $id, $in, $wer): array {
            $ids = self::abHier($id);
            if (count($ids) < 2) return [];
            foreach ($ids as $i => $t) Termine::absagen($k, $t, $wer, !$i && is_scalar($in['fassung'] ?? null) && $in['fassung'] !== '' ? (int)$in['fassung'] : null, Aktionen::vonPraxis($in) ? 'abgesagt' : Termine::WUNSCH);
            return $ids;
        });
        if (!$ids) return Aktionen::tun($k, ['ab_hier' => '0'] + $in, $login, $wer);                  // die anderen gibt es nicht mehr
        if (Aktionen::vonPraxis($in)) {
            [$n, $dazu] = Absage::praxis($k, $ids, $wer);
            if ($n) Speicher::tun('UPDATE verbund SET absage = ? WHERE id = (SELECT verbund FROM termine WHERE id = ?)', [$n[0], $ids[0]]);
        } else [$n, $dazu] = self::sms($k, $in, $ids, 'absage', $wer);
        Rueckgaengig::merkenEigen($login, 'mehrere-absagen', implode(',', $ids) . '|' . implode(',', $n));
        $z = (array)Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$id]);
        return [implode(' ', array_filter(['Termine abgesagt.', count($ids) . ' Termine ab ' . Zeit::kurz((string)$z['tag']) . ' entfallen' . ($n && $dazu === '' ? ', eine SMS geht hinaus.' : '.'), $dazu, Aktionen::danach('nachAbsagen', $k, $in, $id, $wer)])), '/?tag=' . $z['tag'] . '&id=' . $id];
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
        $t = Speicher::zeile('SELECT verbund, verbund_nr FROM termine WHERE id = ? AND verbund IS NOT NULL', [$id]);
        $o = [];                                                                                     // „verlegt“ mit Zugehörigkeit gibt es nur, während ein Verlegen zurückgenommen wird
        foreach ($t ? Speicher::zeilen('SELECT s.mindestens, s.einheit, a.tag AS von, b.tag AS bis, a.beginn AS erst, b.beginn AS dann, x.name AS davor, y.name AS danach FROM verbund_schritte s JOIN termine a ON a.verbund = s.verbund AND a.verbund_nr = s.nr - 1 JOIN termine b ON b.verbund = s.verbund AND b.verbund_nr = s.nr
            JOIN terminarten x ON x.kennung = a.terminart JOIN terminarten y ON y.kennung = b.terminart WHERE s.verbund = ? AND s.nr IN (CAST(? AS INTEGER), CAST(? AS INTEGER) + 1) AND a.stand <> \'abgesagt\' AND b.stand IN (\'halten\', \'vorgemerkt\', \'gebucht\', \'verlegt\')', [$t['verbund'], $t['verbund_nr'], $t['verbund_nr']]) : [] as $s) {
            if ((int)$s['dann'] <= (int)$s['erst']) { $o[] = '„' . $s['danach'] . '“ liegt jetzt vor „' . $s['davor'] . '“.'; continue; }
            $n = self::abstand(Oeffnung::paket(\kal_modul()), (string)$s['von'], (string)$s['bis'], (string)$s['einheit']);
            if ($n < (int)$s['mindestens']) $o[] = 'Bis „' . $s['danach'] . '“ ' . ($n === 1 ? 'ist' : 'sind') . ' es nur noch ' . self::abstandText($n, (string)$s['einheit']) . ' (gewünscht ' . $s['mindestens'] . ').';
        }
        return $o;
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
