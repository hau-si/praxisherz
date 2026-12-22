<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Herde: Knoten, Zysten, Raumforderungen usw. mit Lage und drei Maßen, je Herd mit der letzten Untersuchung verknüpft.
 *
 * Im Befund (verschlüsselt an der Untersuchung) als Liste „herde“, je Herd:
 * ['id' => h1…, 'organ' => Kennung des Abschnitts, 'art' => ARTEN, 'lage' => Text, 'a'|'b'|'c' => Maße in mm als Text („18“, „7,5“),
 *  'aufbau'|'echo'|'form'|'rand'|'kalk'|'fnp' => Merkmale eines Schilddrüsenknotens ('' = nicht angegeben, nie vorbelegt),
 *  'hand' => ''|2–5 von Hand gewählte EU-TIRADS-Stufe, 'hand_von' => ['wer', 'zeit'],
 *  'best' => bestätigte ungewöhnliche Maße („180|12|14“),
 *  'vor' => Stand der letzten Untersuchung (vom Server, nie aus dem Browser) oder null, 'tirads' => Übernahme (Tirads::uebernahme) oder null].
 */
final class Herde {
    public const MAX = 12;
    public const FAKTOR = 0.52;
    /** Relevantes Wachstum: mindestens zwei Durchmesser um diesen Anteil und um diese mm, oder das Volumen um mehr als diesen Anteil. */
    public const WACHSTUM_ANTEIL = 0.20;
    public const WACHSTUM_MM = 2.0;
    public const WACHSTUM_VOLUMEN = 0.50;

    /** Art → Name, Mehrzahl, Muster der Bausteine, die dasselbe sagen (nicht doppelt führen; liefern die Diagnose). */
    public const ARTEN = [
        'knoten' => ['Knoten', '/^knoten\b/iu'], 'zyste' => ['Zyste', '/zyste/iu'], 'haemangiom' => ['Hämangiom', '/hämangiom/iu'], 'raumforderung' => ['Raumforderung', '/^raumforderung/iu'],
        'polyp' => ['Polyp', '/^polyp/iu'], 'myom' => ['Myom', '/^myom/iu'], 'lymphknoten' => ['Lymphknoten', '/lymphknoten/iu'], 'herd' => ['Herd', '/^herd\b/iu'],
    ];
    /** Welche Herde an welchem Abschnitt sinnvoll sind: nach dem Namen, damit es auch mit eigenen Abschnitten der Praxis passt. */
    private const ORGANE = [
        '/schilddrüsenlappen|\blappen\b|isthmus/iu' => ['knoten', 'zyste'],
        '/nebenschilddrüse/iu' => ['raumforderung', 'zyste'],
        '/leber/iu' => ['zyste', 'haemangiom', 'raumforderung'],
        '/niere/iu' => ['zyste', 'raumforderung'],
        '/milz/iu' => ['zyste', 'raumforderung'],
        '/pankreas/iu' => ['zyste', 'raumforderung'],
        '/gallenblase/iu' => ['polyp'],
        '/harnblase|prostata|pleura (rechts|links)|^lunge|thoraxwand/iu' => ['raumforderung'],
        '/uterus/iu' => ['myom', 'zyste'],
        '/lymphknoten/iu' => ['lymphknoten'],
        '/^sonstiges$/iu' => ['zyste', 'raumforderung'],
    ];
    private const LAGEN = ['/\blappen\b/iu' => ['oben', 'Mitte', 'unten'], '/niere/iu' => ['oberer Pol', 'Mitte', 'unterer Pol'], '/pankreas/iu' => ['Kopf', 'Korpus', 'Schwanz'], '/lymphknoten/iu' => ['rechts', 'links']];
    public const MERKMALE = [
        'aufbau' => ['solide' => 'solide', 'gemischt' => 'gemischt', 'schwamm' => 'schwammartig', 'zyste' => 'reine Zyste'],
        'echo' => ['reich' => 'echoreich', 'gleich' => 'echogleich', 'leicht' => 'leicht echoarm', 'stark' => 'stark echoarm'],
        'form' => ['oval' => 'oval', 'nicht' => 'nicht oval'],
        'rand' => ['glatt' => 'glatt', 'unregelm' => 'unregelmäßig'],
        'kalk' => ['nein' => 'kein Mikrokalk', 'ja' => 'Mikrokalk'],
        'fnp' => ['gutartig' => 'Punktion früher gutartig'],
    ];
    public const MERKMAL_NAMEN = ['aufbau' => 'Aufbau', 'echo' => 'Echogenität', 'form' => 'Form', 'rand' => 'Rand', 'kalk' => 'Mikrokalk'];
    public const LYMPH = ['unauff' => 'unauffällig', 'auff' => 'auffällig'];

    /** Mögliche Herde an einem Abschnitt. @return list<string> */
    public static function arten(string $art, string $organName): array {
        if ($art === 'frei') return ['herd', 'knoten', 'zyste', 'raumforderung'];
        if (in_array($art, ['carotis', 'echo', 'aorta'], true)) return [];
        foreach (self::ORGANE as $muster => $arten) if (preg_match($muster, $organName)) return $arten;
        return [];
    }

    public static function lagen(string $organName): array {
        foreach (self::LAGEN as $muster => $l) if (preg_match($muster, $organName)) return $l;
        return [];
    }

    /** Knoten oder Zyste der Schilddrüse: nur dafür gibt es Merkmale und EU-TIRADS. */
    public static function schilddruese(string $art, array $h, string $organName): bool {
        return $art === 'schilddruese' && in_array($h['art'], ['knoten', 'zyste'], true) && preg_match('/\blappen\b|isthmus/iu', $organName) === 1;
    }

    public static function mass(mixed $w): string {
        $w = str_replace([' ', '.', 'mm'], ['', ',', ''], is_scalar($w) ? (string)$w : '');
        return preg_match('/^\d{1,4}(,\d{1,2})?$/D', $w) && (float)str_replace(',', '.', $w) > 0 ? $w : '';
    }
    public static function zahl(string $m): float { return (float)str_replace(',', '.', $m); }

    /** @return list<float>|null die drei Maße, wenn alle da sind */
    public static function masse(?array $h): ?array {
        if (!$h) return null;
        $m = [];
        foreach (['a', 'b', 'c'] as $k) { if (($h[$k] ?? '') === '') return null; $m[] = self::zahl((string)$h[$k]); }
        return $m;
    }

    /** Volumen in ml: a × b × c × 0,52 (mm³ → ml). */
    public static function volumen(?array $h): ?float {
        $m = self::masse($h);
        return $m ? $m[0] * $m[1] * $m[2] * self::FAKTOR / 1000 : null;
    }
    public static function ml(float $v): string { return number_format($v, $v < 0.1 ? 2 : 1, ',', '') . ' ml'; }
    public static function masseText(array $h): string {
        $m = array_values(array_filter([$h['a'] ?? '', $h['b'] ?? '', $h['c'] ?? ''], static fn($x) => $x !== ''));
        return $m ? implode(' × ', $m) . ' mm' : '';
    }

    /**
     * Vergleich mit der letzten Untersuchung. Verglichen wird der Größe nach (größtes mit größtem Maß), damit eine andere Reihenfolge
     * beim Messen kein Wachstum vortäuscht. @return array{relevant:bool,text:string}|null null = nicht vergleichbar
     */
    public static function wachstum(array $h): ?array {
        $neu = self::masse($h);
        $alt = self::masse($h['vor'] ?? null);
        if (!$neu || !$alt) return null;
        rsort($neu); rsort($alt);
        $n = 0;
        foreach ($neu as $i => $w) if ($w - $alt[$i] >= self::WACHSTUM_MM - 1e-9 && $w >= $alt[$i] * (1 + self::WACHSTUM_ANTEIL) - 1e-9) $n++;
        $v = $neu[0] * $neu[1] * $neu[2] / ($alt[0] * $alt[1] * $alt[2]) - 1;
        $relevant = $n >= 2 || $v > self::WACHSTUM_VOLUMEN + 1e-9;
        $p = (int)round($v * 100);
        return ['relevant' => $relevant, 'text' => ($relevant ? 'relevantes Wachstum' : 'kein relevantes Wachstum') . ' (Volumen ' . ($p > 0 ? '+' : ($p < 0 ? '−' : '±')) . abs($p) . ' %)'];
    }

    /** Ungewöhnliche Maße: Text für die Rückfrage oder '' (auch wenn die Werte schon bestätigt sind). */
    public static function ungewoehnlich(string $art, array $h): string {
        $m = [];
        foreach (['a', 'b', 'c'] as $k) if ($h[$k] !== '') $m[] = self::zahl($h[$k]);
        if (!$m || ($h['best'] ?? '') === self::masseKennung($h)) return '';
        $grenze = $art === 'schilddruese' ? 80 : 250;
        if (max($m) > $grenze) return self::masseText($h) . ' ist ungewöhnlich groß. Fehlt ein Komma?';
        if (count($m) === 3 && max($m) < 3) return self::masseText($h) . ' ist ungewöhnlich klein. Sind das Zentimeter statt Millimeter?';
        if (count($m) >= 2 && max($m) >= 8 * min($m)) return self::masseText($h) . ': Die Maße passen schlecht zusammen. Vertippt?';
        $alt = self::masse($h['vor'] ?? null);
        if ($alt && (max($m) >= 5 * max($alt) || max($m) * 5 <= max($alt))) return self::masseText($h) . ' weicht stark vom letzten Wert ab (' . self::masseText($h['vor']) . '). Stimmt das?';
        return '';
    }
    public static function masseKennung(array $h): string { return ($h['a'] ?? '') . '|' . ($h['b'] ?? '') . '|' . ($h['c'] ?? ''); }

    private static function sauber(mixed $w, int $laenge): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_scalar($w) ? (string)$w : '')), 0, $laenge); }

    /**
     * Herde prüfen. $gespeichert = eigene Daten aus der Datenbank: nur dann gelten der Stand der letzten Untersuchung und die Übernahmen;
     * aus dem Browser kommt höchstens die Kennung des verknüpften Herds (`vor` = „h1“), den Stand dazu setzt Studien.
     */
    public static function pruefen(string $art, array $vorlage, mixed $roh, bool $gespeichert = false): array {
        $namen = array_column($vorlage['organe'], 'name', 'id');
        $aus = [];
        $ids = [];
        foreach (is_array($roh) ? $roh : [] as $h) {
            if (!is_array($h) || count($aus) >= self::MAX) continue;
            $organ = (string)(is_scalar($h['organ'] ?? null) ? $h['organ'] : '');
            $id = (string)(is_scalar($h['id'] ?? null) ? $h['id'] : '');
            if (!isset($namen[$organ]) || !preg_match('/^h\d{1,3}$/D', $id) || isset($ids[$id])) continue;
            $a = (string)(is_scalar($h['art'] ?? null) ? $h['art'] : '');
            if (!isset(self::ARTEN[$a]) || (!$gespeichert && !in_array($a, self::arten($art, $namen[$organ]), true))) continue;
            $ids[$id] = true;
            $n = ['id' => $id, 'organ' => $organ, 'art' => $a, 'lage' => self::sauber($h['lage'] ?? '', 60)];
            foreach (['a', 'b', 'c'] as $k) $n[$k] = self::mass($h[$k] ?? '');
            $sd = self::schilddruese($art, $n, $namen[$organ]);
            foreach (self::MERKMALE as $k => $w) $n[$k] = $sd && is_string($h[$k] ?? null) && isset($w[$h[$k]]) ? $h[$k] : '';
            $n['hand'] = $sd && in_array((string)(is_scalar($h['hand'] ?? null) ? $h['hand'] : ''), ['2', '3', '4', '5'], true) ? (string)$h['hand'] : '';
            $best = self::sauber($h['best'] ?? '', 40);
            $n['best'] = $best === self::masseKennung($n) ? $best : '';
            if ($gespeichert) {
                $n['vor'] = is_array($h['vor'] ?? null) ? $h['vor'] : null;
                $n['tirads'] = $sd && is_array($h['tirads'] ?? null) ? $h['tirads'] : null;
                $n['hand_von'] = $n['hand'] !== '' && is_array($h['hand_von'] ?? null) ? $h['hand_von'] : null;
            } else {
                $v = $h['vor'] ?? '';
                $v = is_array($v) ? ($v['id'] ?? '') : $v;
                $n['link'] = is_string($v) && preg_match('/^h\d{1,3}$/D', $v) ? $v : null;   // löst Studien::befundSpeichern auf
                $n['vor'] = $n['tirads'] = $n['hand_von'] = null;
            }
            $aus[] = $n;
        }
        return $aus;
    }

    /** Neuer, leerer Herd (Merkmale und Maße nie vorbelegt). */
    public static function neu(array $herde, string $organ, string $art, array $belegt = []): array {
        $n = 1;
        $da = array_merge(array_column($herde, 'id'), $belegt);
        while (in_array('h' . $n, $da, true)) $n++;
        return ['id' => 'h' . $n, 'organ' => $organ, 'art' => $art, 'lage' => '', 'a' => '', 'b' => '', 'c' => '', 'aufbau' => '', 'echo' => '', 'form' => '', 'rand' => '', 'kalk' => '', 'fnp' => '',
            'hand' => '', 'hand_von' => null, 'best' => '', 'vor' => null, 'tirads' => null];
    }

    /** Stand eines Herds für den späteren Vergleich. Wurde er damals nicht gemessen, gilt der noch ältere Stand mit dessen Datum. */
    public static function stand(array $h, int $zeit): ?array {
        if (self::masseText($h) === '' && is_array($h['vor'] ?? null)) return ['id' => $h['id']] + $h['vor'];
        $s = ['id' => $h['id'], 'zeit' => $zeit, 'stufe' => Tirads::stufe($h)];
        foreach (['art', 'lage', 'a', 'b', 'c', 'aufbau', 'echo', 'form', 'rand', 'kalk', 'fnp'] as $k) $s[$k] = $h[$k] ?? '';
        return $s;
    }

    /** Herde der letzten Untersuchung für heute: Ort und Art bleiben, Maße und Merkmale beginnen leer; der alte Stand steht als „zuletzt“. */
    public static function fuerHeute(array $herde, int $zeit): array {
        $aus = [];
        foreach ($herde as $h) {
            $n = self::neu([], $h['organ'], $h['art']);
            $aus[] = ['id' => $h['id'], 'lage' => $h['lage'], 'vor' => self::stand($h, $zeit)] + $n;
        }
        return $aus;
    }

    public static function name(array $h): string { return self::ARTEN[$h['art']][0] ?? 'Herd'; }

    /** Überschrift eines Herds; mit Nummer, wenn es an diesem Abschnitt mehrere derselben Art gibt. */
    public static function titel(array $h, array $herde): string {
        $gleich = array_values(array_filter($herde, static fn($x) => $x['organ'] === $h['organ'] && $x['art'] === $h['art']));
        if (count($gleich) < 2) return self::name($h);
        return self::name($h) . ' ' . (1 + (int)array_search($h['id'], array_column($gleich, 'id'), true));
    }

    /** Angegebene Merkmale als Wörter. @return list<string> */
    public static function merkmale(array $h): array {
        $aus = [];
        foreach (self::MERKMALE as $k => $w) if (($h[$k] ?? '') !== '' && isset($w[$h[$k]])) $aus[] = $w[$h[$k]] . ($k === 'rand' ? ' begrenzt' : '');
        return $aus;
    }

    /** Satz im Befundtext. */
    public static function text(array $h, array $herde): string {
        $t = self::titel($h, $herde) . ($h['lage'] !== '' ? ', ' . $h['lage'] : '');
        $m = self::masseText($h);
        $v = self::volumen($h);
        $teile = [$m === '' ? 'heute nicht gemessen' : $m . ($v !== null ? ' (' . self::ml($v) . ')' : '')];
        array_push($teile, ...self::merkmale($h));
        $stufe = Tirads::stufe($h);
        if ($stufe) $teile[] = 'EU-TIRADS ' . $stufe;
        $t .= ': ' . implode(', ', $teile);
        if (is_array($h['vor']) && self::masseText($h['vor']) !== '') {
            $w = self::wachstum($h);
            $av = self::volumen($h['vor']);
            $t .= '; zuletzt ' . date('d.m.Y', (int)$h['vor']['zeit']) . ': ' . self::masseText($h['vor']) . ($av !== null ? ' (' . self::ml($av) . ')' : '') . ($w ? ', ' . $w['text'] : '');
        }
        return $t;
    }

    /** Kurzfassung für die Beurteilung: beschreibt nur den Befund, nie das Vorgehen. */
    public static function kurz(array $h, array $herde): string {
        $m = self::masseText($h);
        $stufe = Tirads::stufe($h);
        $w = self::wachstum($h);
        return self::titel($h, $herde) . ($h['lage'] !== '' ? ' ' . $h['lage'] : '') . ($m !== '' ? ' ' . $m : ' (heute nicht gemessen)') . ($stufe ? ', EU-TIRADS ' . $stufe : '') . ($w ? ', ' . ($w['relevant'] ? 'relevantes Wachstum' : 'kein relevantes Wachstum') : '');
    }

    /** @return list<array> Herde eines Abschnitts */
    public static function amOrgan(array $befund, string $organ): array { return array_values(array_filter($befund['herde'] ?? [], static fn($h) => $h['organ'] === $organ)); }

    /**
     * Gewählte Bausteine ohne die, die schon als Herd dastehen: „Zyste“ neben einer vermessenen Zyste fällt weg, „Knoten echoarm“ erst, wenn
     * die Echogenität an allen Knoten dort angegeben ist – sonst ginge die Angabe verloren.
     */
    public static function ohneDoppelte(array $gewaehlt, array $herde): array {
        return array_values(array_filter($gewaehlt, static function ($t) use ($herde) {
            foreach (self::ARTEN as $art => [$name, $muster]) {
                $dort = array_filter($herde, static fn($h) => $h['art'] === $art);
                if (!$dort || !preg_match($muster, $t) || preg_match('/^kein/iu', $t)) continue;
                if (mb_strtolower(trim($t)) === mb_strtolower($name) || !array_filter($dort, static fn($h) => ($h['echo'] ?? '') === '')) return false;
            }
            return true;
        }));
    }

    /** Baustein des Abschnitts mit Diagnose, der zu einem Herd gehört (E04.1 zum Schilddrüsenknoten usw.). */
    public static function diagnose(array $organ, array $h): ?array {
        foreach ($organ['bausteine'] as $b) if (isset($b['d']) && $b['a'] && preg_match(self::ARTEN[$h['art']][1] ?? '/^$/', $b['t'])) return $b['d'];
        return null;
    }

    /** Kommt ein Herd dazu, gelten „kein Knoten“ und ein einzelnes „unauffällig“ nicht mehr. */
    public static function normalWeg(array $organ, array $gewaehlt, string $art): array {
        $normal = array_values(array_filter($organ['bausteine'], static fn($b) => $b['n']));
        return array_values(array_filter($gewaehlt, static function ($t) use ($normal, $art) {
            foreach ($normal as $b) if ($b['t'] === $t) return count($normal) > 1 && !preg_match('/\bkeine?\b.*(' . preg_quote(self::ARTEN[$art][0], '/') . '|raumforderung|herd)/iu', $t);
            return true;
        }));
    }
}
