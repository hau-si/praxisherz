<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Baustein „Auf Bild zeichnen“: selbst gezeichnete Vorlagen (Kopf, Körper …) oder ein eigenes Bild, dazu die Striche des Patienten. Der Patient
 * bekommt die Vorlage als Linien mit dem Bogen (vorlage()); zurück kommen nur Zahlen, nie ein Bild: {striche: [[Farbe, x, y, x, y, …], …]} mit
 * x und y von 0 bis 1000 (Anteil der Breite bzw. Höhe). Anzeige als SVG (svg()) und im PDF (Pdf::zeichnung).
 * Die Pfade kennen nur M, L, C und Z mit absoluten Angaben, damit SVG und PDF dieselben Zeilen nutzen.
 */
final class Zeichenbild {
    public const BILDER_NAMEN = ['kopf' => 'Kopf', 'koerper' => 'Ganzer Körper', 'ruecken' => 'Rücken', 'haende' => 'Hände', 'fuesse' => 'Füße', 'knie' => 'Knie', 'bauch' => 'Bauch', 'eigen' => 'Eigenes Bild'];
    /** Feste Farben, auch bei Rot-Grün- und Blau-Gelb-Schwäche unterscheidbar (nachgerechnet) – gleich wie in formular.js (Test). */
    public const FARBEN = ['#d23b2a', '#1c5fa8', '#e0a100', '#111111'];
    /** Höchstzahlen: Striche, Punkte je Strich, Punkte insgesamt – gleich wie in formular.js (Test). */
    public const GRENZEN = ['striche' => 150, 'punkte' => 400, 'gesamt' => 3000];
    public const DECKUNG = 0.62;
    /** Strichbreite in Einheiten der Vorlage (360 breit). */
    public const BREITE = 13;
    /** Eigenes Bild: höchstens so viele Bytes nach dem Verkleinern, zusammen höchstens so viele Zeichen je Bogen (Grenzen des Briefkastens). */
    public const BILD_MAX = 60000;
    public const BILDER_ZUSAMMEN = 170000;
    public const HOCHLADEN_MAX = 4 * 1024 * 1024;
    /** Beschriftungen; für den Patienten übersetzt formular.js (z_<Schlüssel>). Rechts und links immer aus Sicht des Patienten. */
    public const WORTE = ['vorn' => 'vorn', 'hinten' => 'hinten', 'rs' => 'rechte Seite', 'ls' => 'linke Seite', 'r' => 'rechts', 'l' => 'links', 'hl' => 'linke Hand', 'hr' => 'rechte Hand',
        'hruecken' => 'Handrücken', 'hflaeche' => 'Handfläche', 'fl' => 'linker Fuß', 'fr' => 'rechter Fuß', 'foben' => 'von oben', 'fsohle' => 'Fußsohle', 'kl' => 'linkes Knie', 'kr' => 'rechtes Knie'];

    // ---- Vorlage im Bogen -----------------------------------------------------------------------------------------------------

    /** Felder des Bausteins prüfen (Boegen::pruefen): bild, farben (höchstens vier Bezeichnungen), eigen (JPEG als Data-URL). */
    public static function felder(array $b, array $n, string $nr): array {
        $bild = is_string($b['bild'] ?? null) ? $b['bild'] : 'kopf';
        if (!isset(self::BILDER_NAMEN[$bild])) throw new \InvalidArgumentException($nr . ': Dieses Bild gibt es nicht.');
        $n['bild'] = $bild;
        $n['farben'] = [];
        foreach (is_array($b['farben'] ?? null) ? $b['farben'] : [] as $f) {
            $t = Boegen::text($f, 40);
            if ($t !== '') $n['farben'][] = $t;
        }
        if (count($n['farben']) > count(self::FARBEN)) throw new \InvalidArgumentException($nr . ': Höchstens ' . count(self::FARBEN) . ' Farben.');
        if ($bild === 'eigen') {
            if (($b['eigen'] ?? '') === '') throw new \InvalidArgumentException($nr . ': Bitte ein Bild hochladen oder eine der Vorlagen wählen.');
            $m = self::masse($b['eigen']);
            if ($m === null || !self::vollstaendig($m[2])) throw new \InvalidArgumentException($nr . ': Das eigene Bild ist ungültig oder beschädigt. Bitte neu hochladen.');
            $n['eigen'] = $b['eigen'];
        }
        return $n;
    }

    /** Eigenes Bild (Data-URL) prüfen: JPEG in Farbe, klein genug, nicht zu schmal. @return ?array{0:int,1:int,2:string} Breite, Höhe, JPEG */
    private static function masse(mixed $url): ?array {
        $kopf = 'data:image/jpeg;base64,';
        if (!is_string($url) || !str_starts_with($url, $kopf) || strlen($url) > intdiv(self::BILD_MAX, 3) * 4 + 64) return null;
        $bin = base64_decode(substr($url, strlen($kopf)), true);
        $m = $bin === false || strlen($bin) > self::BILD_MAX ? false : @getimagesizefromstring($bin);
        if (!$m || $m[2] !== IMAGETYPE_JPEG || ($m['channels'] ?? 0) !== 3 || ($m['bits'] ?? 0) !== 8 || max($m[0], $m[1]) > 1200 || !self::verhaeltnis($m[0], $m[1])) return null;
        return [$m[0], $m[1], $bin];
    }

    /** Lässt sich das JPEG entpacken und ist es ganz da? GD nimmt abgeschnittene Bilder still an, deshalb zählt zusätzlich die Endmarke nach den Bilddaten. */
    private static function vollstaendig(string $jpeg): bool {
        return (int)strrpos($jpeg, "\xFF\xD9") > (int)strrpos($jpeg, "\xFF\xDA") && function_exists('imagecreatefromstring') && @imagecreatefromstring($jpeg) !== false;
    }

    private static function verhaeltnis(int $b, int $h): bool { return $b >= 50 && $h >= 50 && $h <= 2 * $b && $b <= 3 * $h; }

    /** Hochgeladenes PNG oder JPEG prüfen, auf weißem Grund verkleinern und neu schreiben (ohne Aufnahmeort und andere Zusatzangaben). @return string Data-URL */
    public static function verkleinern(string $roh): string {
        $m = $roh !== '' && strlen($roh) <= self::HOCHLADEN_MAX ? @getimagesizefromstring($roh) : false;
        if (!$m || !in_array($m[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) throw new \InvalidArgumentException('Bitte ein Bild als PNG oder JPEG hochladen (höchstens 4 MB).');
        if ($m[0] * $m[1] > 12000000 || max($m[0], $m[1]) > 6000) throw new \InvalidArgumentException('Das Bild hat zu viele Bildpunkte (höchstens 12 Megapixel).');
        if (!self::verhaeltnis($m[0], $m[1])) throw new \InvalidArgumentException('Das Bild ist zu schmal oder zu klein. Bitte ein Bild mit mindestens 50 Bildpunkten je Seite wählen, höchstens doppelt so hoch und dreimal so breit.');
        $bild = function_exists('imagecreatefromstring') ? @imagecreatefromstring($roh) : false;
        if ($bild === false) throw new \InvalidArgumentException('Das Bild ist beschädigt oder lässt sich nicht lesen.');
        foreach ([900, 700, 500] as $kante) {
            $f = min(1, $kante / max($m[0], $m[1]));
            [$b, $h] = [max(50, (int)round($m[0] * $f)), max(50, (int)round($m[1] * $f))];
            $neu = imagecreatetruecolor($b, $h);
            imagefill($neu, 0, 0, (int)imagecolorallocate($neu, 255, 255, 255));
            imagecopyresampled($neu, $bild, 0, 0, 0, 0, $b, $h, $m[0], $m[1]);
            foreach ([82, 68, 50] as $guete) {
                ob_start();
                imagejpeg($neu, null, $guete);
                $jpeg = (string)ob_get_clean();
                if (strlen($jpeg) <= self::BILD_MAX) return 'data:image/jpeg;base64,' . base64_encode($jpeg);
            }
        }
        throw new \InvalidArgumentException('Das Bild lässt sich nicht klein genug speichern. Bitte ein einfacheres Bild wählen.');
    }

    /** Zeichen aller eigenen Bilder eines Bogens (Grenze beim Speichern). */
    public static function laenge(array $bogen): int {
        $n = array_sum(array_map(static fn($b) => strlen((string)($b['eigen'] ?? '')), $bogen['bausteine'] ?? []));
        if ($n > self::BILDER_ZUSAMMEN) throw new \InvalidArgumentException('Zu viele eigene Bilder in einem Fragebogen (meist gehen zwei). Bitte eine der Vorlagen nehmen oder auf zwei Fragebögen verteilen.');
        return $n;
    }

    /** Vorlage zum Zeichnen: Maße, gefüllte Flächen (f), Linien (l), Beschriftungen (t, mit Schlüssel) bzw. eigenes Bild (bild). */
    public static function vorlage(array $b): array {
        if (($b['bild'] ?? '') !== 'eigen') return self::BILDER[$b['bild'] ?? 'kopf'] ?? self::BILDER['kopf'];
        $m = self::masse($b['eigen'] ?? null);
        return ['b' => 360, 'h' => $m ? (int)round(360 * $m[1] / $m[0]) : 360, 'f' => [], 'l' => [], 't' => []] + ($m ? ['bild' => $b['eigen']] : []);
    }

    /** Alle festen Vorlagen mit deutschen Beschriftungen für die Vorschau im Editor. */
    public static function fuerEditor(): array {
        return array_map(static function (array $v): array {
            $v['t'] = array_map(static fn($t) => [$t[0], $t[1], self::WORTE[$t[2]]], $v['t']);
            return $v;
        }, self::BILDER);
    }

    /**
     * Sprachfassungen beim Ändern eines Bogens: Übersetzte Farben und Antworten hängen an der Stelle in der Liste. Ist die Liste anders als vorher, wandert die
     * Übersetzung mit ihrer Bezeichnung mit; neue Bezeichnungen bleiben ohne Übersetzung (der Patient liest sie dann auf Deutsch).
     * Eine nur umformulierte Antwort (gleiche Stelle, gleiche Zahl von Antworten) behält ihre Übersetzung.
     * @param array $daten geprüfter neuer Bogen, @param array $alt bisheriger Bogen, @param array $roh übergebene Sprachfassungen (nur unveränderte werden angepasst)
     */
    public static function sprachenNachziehen(array $daten, array $alt, array $roh): array {
        $frueher = array_column($alt['bausteine'] ?? [], null, 'id');
        foreach ($daten['bausteine'] as $b) {
            $v = $frueher[$b['id']] ?? null;
            if ($v === null) continue;
            [$vorher, $jetzt] = [Fachbaustein::bezeichnungen($v), Fachbaustein::bezeichnungen($b)];
            if ($vorher === $jetzt) continue;
            $gleich = !array_intersect([$v['typ'], $b['typ']], ['zeichnung', 'dokumente']) && count($vorher) === count($jetzt);
            foreach (array_keys($daten['sprachen']) as $code) {
                $o = $roh[$code]['bausteine'][$b['id']]['optionen'] ?? null;
                if (!is_array($o) || $o !== ($alt['sprachen'][$code]['bausteine'][$b['id']]['optionen'] ?? null)) continue;
                $neu = array_map(static function ($t, $n) use ($vorher, $jetzt, $gleich, $o): string {
                    $i = array_search($t, $vorher, true);
                    if ($i === false && $gleich && !in_array($vorher[$n], $jetzt, true)) $i = $n;
                    return $i === false ? '' : (string)($o[$i] ?? '');
                }, $jetzt, array_keys($jetzt));
                unset($daten['sprachen'][$code]['bausteine'][$b['id']]['optionen']);
                if (array_filter($neu, static fn($t) => $t !== '')) $daten['sprachen'][$code]['bausteine'][$b['id']]['optionen'] = $neu;
            }
        }
        return $daten;
    }

    // ---- Antwort --------------------------------------------------------------------------------------------------------------

    /** Striche prüfen; null = ungültig, [] = nichts gezeichnet. */
    public static function antwort(array $b, mixed $w): ?array {
        $striche = is_array($w) ? ($w['striche'] ?? null) : null;
        if (!is_array($striche) || !array_is_list($striche) || count($striche) > self::GRENZEN['striche']) return null;
        $farben = max(1, count($b['farben'] ?? []));
        $punkte = 0;
        foreach ($striche as $s) {
            if (!is_array($s) || !array_is_list($s)) return null;
            $n = count($s);
            if ($n < 3 || $n % 2 === 0 || $n > 1 + 2 * self::GRENZEN['punkte']) return null;
            foreach ($s as $z) if (!is_int($z) || $z < 0 || $z > 1000) return null;
            if ($s[0] >= $farben) return null;
            $punkte += intdiv($n, 2);
        }
        if ($punkte > self::GRENZEN['gesamt']) return null;
        return $striche ? ['striche' => $striche] : [];
    }

    /** Verwendete Farben mit Bezeichnung in der Reihenfolge der Vorlage. @return array<int,string> Farbnummer → Bezeichnung */
    public static function benutzt(array $b, mixed $w): array {
        $da = array_unique(array_map(static fn($s) => (int)($s[0] ?? 0), (array)($w['striche'] ?? [])));
        return array_intersect_key($b['farben'] ?? [], array_flip($da));
    }

    /** Text für die Akte (Bild selbst steht im PDF) bzw. für die Ansicht ohne Bild. */
    public static function text(array $b, mixed $w, bool $akte = false): string {
        $namen = implode(', ', self::benutzt($b, $w));
        if ($akte) return 'siehe Dokument' . ($namen !== '' ? ' (' . $namen . ')' : '');
        return 'eingezeichnet' . ($namen !== '' ? ': ' . $namen : '');
    }

    /** Punkte eines Strichs in Einheiten der Vorlage. @return list<array{0:float,1:float}> mindestens zwei Punkte (ein Tupfer ist ein sehr kurzer Strich) */
    public static function punkte(array $strich, array $v): array {
        $p = array_map(static fn($x) => [round($x[0] * $v['b'] / 1000, 1), round($x[1] * $v['h'] / 1000, 1)], array_chunk(array_slice($strich, 1), 2));
        if (count($p) === 1) $p[] = [$p[0][0] + 0.1, $p[0][1]];
        return $p;
    }

    // ---- Anzeige in der Praxis ------------------------------------------------------------------------------------------------

    private static function el(string $name, array $attribute, string $inhalt = ''): string {
        $o = '<' . $name;
        foreach ($attribute as $a => $w) $o .= ' ' . $a . '="' . fb_h((string)$w) . '"';
        return $o . '>' . $inhalt . '</' . $name . '>';
    }

    public static function svg(array $b, mixed $w): string {
        $v = self::vorlage($b);
        $linie = ['stroke' => '#5c6e69', 'stroke-width' => 2, 'stroke-linejoin' => 'round', 'stroke-linecap' => 'round'];
        $o = isset($v['bild']) ? self::el('image', ['href' => $v['bild'], 'width' => $v['b'], 'height' => $v['h']]) : '';
        foreach ($v['f'] as $d) $o .= self::el('path', ['d' => $d, 'fill' => '#f7f3ee'] + $linie);
        foreach ($v['l'] as $d) $o .= self::el('path', ['d' => $d, 'fill' => 'none'] + $linie);
        foreach ($v['t'] as [$x, $y, $t]) $o .= self::el('text', ['x' => $x, 'y' => $y, 'text-anchor' => 'middle', 'fill' => '#5c6e69', 'font-size' => 13], fb_h(self::WORTE[$t]));
        foreach ((array)($w['striche'] ?? []) as $s) {
            $d = 'M' . implode('L', array_map(static fn($p) => $p[0] . ' ' . $p[1], self::punkte($s, $v)));
            $o .= self::el('path', ['d' => $d, 'fill' => 'none', 'stroke' => self::FARBEN[$s[0]] ?? self::FARBEN[0], 'stroke-width' => self::BREITE, 'stroke-opacity' => self::DECKUNG,
                'stroke-linejoin' => 'round', 'stroke-linecap' => 'round']);
        }
        return self::el('svg', ['class' => 'fb-zbild', 'viewBox' => '0 0 ' . $v['b'] . ' ' . $v['h'], 'role' => 'img', 'aria-label' => self::text($b, $w)], $o);
    }

    /** Legende: verwendete Farben mit ihrer Bezeichnung. */
    public static function legende(array $b, mixed $w): string {
        $o = '';
        foreach (self::benutzt($b, $w) as $i => $t) {
            $o .= '<li>' . self::el('svg', ['class' => 'fb-zfarbe', 'viewBox' => '0 0 14 14', 'aria-hidden' => 'true'], self::el('circle', ['cx' => 7, 'cy' => 7, 'r' => 6.5, 'fill' => self::FARBEN[$i]])) . fb_h($t) . '</li>';
        }
        return $o !== '' ? '<ul class="fb-zlegende">' . $o . '</ul>' : '';
    }

    /**
     * Frühere Zeichnungen desselben Patienten zur selben Frage, solange sie noch gespeichert sind (neueste zuerst). Gleicher Patient = gleiche
     * Kennung oder Nummer aus T2med, sonst gleicher Name mit gleichem Geburtsdatum; Bögen mit falschem Geburtsdatum zählen nicht.
     * @return list<array{zeit:int, baustein:array, antwort:array}>
     */
    public static function fruehere(\PraxisherzModul $k, array $e, array $b): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM einladungen WHERE status IN ('ausgefuellt', 'abgelegt') AND bogen_id = CAST(? AS INTEGER) AND id != ? AND ausgefuellt < CAST(? AS INTEGER) AND geb_ok != 0 AND vertretung = ''
            AND ((? != '' AND pid = ?) OR (? != '' AND nummer = ?) OR (? != '' AND geburtsdatum = ?)) ORDER BY ausgefuellt DESC LIMIT 40");
        $nr = (string)($e['nummer'] ?? '');
        $s->execute([(int)$e['bogen_id'], $e['id'], (int)$e['ausgefuellt'], $e['pid'], $e['pid'], $nr, $nr, $e['geburtsdatum'], $e['geburtsdatum']]);
        $name = static fn(string $n): string => mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $n)));
        $o = [];
        foreach ($s->fetchAll() as $z) {
            $gleich = $z['pid'] !== '' && $z['pid'] === $e['pid'] || $nr !== '' && (string)$z['nummer'] === $nr;
            $anders = $z['pid'] !== '' && $e['pid'] !== '' && $z['pid'] !== $e['pid'] || $nr !== '' && (string)$z['nummer'] !== '' && (string)$z['nummer'] !== $nr;
            if (!$gleich && ($anders || $name($z['name']) !== $name($e['name']))) continue;
            try { $antwort = Einladungen::antworten($k, $z)['antworten'][$b['id']] ?? null; } catch (\Throwable) { continue; }      // ein nicht lesbarer alter Bogen sperrt nicht den neuen
            $bogen = json_decode((string)$z['bogen'], true);
            foreach ($bogen['bausteine'] ?? [] as $x) {
                if ($x['id'] === $b['id'] && $x['typ'] === 'zeichnung' && !empty($antwort['striche'])) $o[] = ['zeit' => (int)$z['ausgefuellt'], 'baustein' => $x, 'antwort' => $antwort];
            }
            if (count($o) >= 12) break;
        }
        return $o;
    }

    /** Zeile der ausgefüllten Einladung: links das Bild, rechts Frage, Farben und frühere Zeichnungen zum Aufklappen. */
    public static function zeile(\PraxisherzModul $k, array $e, array $b, array $w): string {
        $o = '';
        foreach (self::fruehere($k, $e, $b) as $f) {
            $o .= '<details><summary>' . date('d.m.Y', $f['zeit']) . '</summary><div class="fb-zeichnung">' . self::svg($f['baustein'], $f['antwort']) . self::legende($f['baustein'], $f['antwort']) . '</div></details>';
        }
        return '<tr><td colspan="2"><b class="fb-zfrage">' . fb_h($b['frage']) . '</b><div class="fb-zeichnung">' . self::svg($b, $w) . '<div>' . self::legende($b, $w)
            . ($o !== '' ? '<div class="fb-zfrueher"><span class="muted">Frühere Zeichnungen</span>' . $o . '</div>' : '') . '</div></div></td></tr>';
    }

    // ---- Vorlagen (selbst gezeichnet) -----------------------------------------------------------------------------------------

    private const BILDER = [
        'kopf' => ['b' => 360, 'h' => 400,
            'f' => ['M45 82C36 78 33 88 36 98C39 108 44 112 48 109',
                'M135 82C144 78 147 88 144 98C141 108 136 112 132 109',
                'M45 95C38 45 60 18 90 18C120 18 142 45 135 95C132 125 115 150 90 150C65 150 48 125 45 95Z',
                'M225 82C216 78 213 88 216 98C219 108 224 112 228 109',
                'M315 82C324 78 327 88 324 98C321 108 316 112 312 109',
                'M225 95C218 45 240 18 270 18C300 18 322 45 315 95C312 125 295 150 270 150C245 150 228 125 225 95Z',
                'M52 350C54 336 42 328 38 310C30 260 55 218 98 218C132 218 148 244 146 270L158 296L146 301L148 313L144 317L145 329C144 337 131 338 119 336L117 376',
                'M308 350C306 336 318 328 322 310C330 260 305 218 262 218C228 218 212 244 214 270L202 296L214 301L212 313L216 317L215 329C216 337 229 338 241 336L243 376'],
            'l' => ['M72 145L72 167C58 171 46 173 38 181',
                'M108 145L108 167C122 171 134 173 142 181',
                'M64 84C70 79.3 76 79.3 82 84',
                'M98 84C104 79.3 110 79.3 116 84',
                'M90 88L85 110L94 110',
                'M76 128C85.3 133.3 94.7 133.3 104 128',
                'M252 145L252 167C238 171 226 173 218 181',
                'M288 145L288 167C302 171 314 173 322 181',
                'M235 118C258.3 128.7 281.7 128.7 305 118',
                'M52 350C49 366 42 372 34 380',
                'M84 288C94 282 104 290 100 301C96 312 90 315 86 309',
                'M128 278L138 278',
                'M308 350C311 366 318 372 326 380',
                'M276 288C266 282 256 290 260 301C264 312 270 315 274 309',
                'M232 278L222 278'],
            't' => [[90, 197, 'vorn'], [270, 197, 'hinten'], [90, 396, 'rs'], [270, 396, 'ls'], [24, 150, 'r'], [156, 150, 'l'], [204, 150, 'l'], [336, 150, 'r']]],
        'koerper' => ['b' => 360, 'h' => 400,
            'f' => ['M90 10C103 10 110 20 109 34C108 45 104 51 99 56L99 66C104 73 118 73 126 80C135 87 137 100 138 116C139 134 144 150 147 168C149 180 150 190 152 199C157 206 158 218 154 224C150 228 145 224 143 216C142 210 141 206 140 200C135 182 128 164 125 146C122 134 121 126 118 114C118 132 113 146 114 162C116 178 121 190 121 212C121 240 114 262 113 284C115 306 110 330 107 354C108 362 116 368 116 374C114 379 100 379 97 375C95 368 97 360 96 352C93 330 94 308 94 286C95 262 92 240 90 216C88 240 85 262 86 286C86 308 87 330 84 352C83 360 85 368 83 375C80 379 66 379 64 374C64 368 72 362 73 354C70 330 65 306 67 284C66 262 59 240 59 212C59 190 64 178 66 162C67 146 62 132 62 114C59 126 58 134 55 146C52 164 45 182 40 200C39 206 38 210 37 216C35 224 30 228 26 224C22 218 23 206 28 199C30 190 31 180 33 168C36 150 41 134 42 116C43 100 45 87 54 80C62 73 76 73 81 66L81 56C76 51 72 45 71 34C70 20 77 10 90 10Z',
                'M270 10C283 10 290 20 289 34C288 45 284 51 279 56L279 66C284 73 298 73 306 80C315 87 317 100 318 116C319 134 324 150 327 168C329 180 330 190 332 199C337 206 338 218 334 224C330 228 325 224 323 216C322 210 321 206 320 200C315 182 308 164 305 146C302 134 301 126 298 114C298 132 293 146 294 162C296 178 301 190 301 212C301 240 294 262 293 284C295 306 290 330 287 354C288 362 296 368 296 374C294 379 280 379 277 375C275 368 277 360 276 352C273 330 274 308 274 286C275 262 272 240 270 216C268 240 265 262 266 286C266 308 267 330 264 352C263 360 265 368 263 375C260 379 246 379 244 374C244 368 252 362 253 354C250 330 245 306 247 284C246 262 239 240 239 212C239 190 244 178 246 162C247 146 242 132 242 114C239 126 238 134 235 146C232 164 225 182 220 200C219 206 218 210 217 216C215 224 210 228 206 224C202 218 203 206 208 199C210 190 211 180 213 168C216 150 221 134 222 116C223 100 225 87 234 80C242 73 256 73 261 66L261 56C256 51 252 45 251 34C250 20 257 10 270 10Z'],
            'l' => ['M83 30L86 30M94 30L97 30M86 42C88.7 44 91.3 44 94 42',
                'M68 112C74.7 116 80.7 116 86 112M94 112C99.3 116 105.3 116 112 112',
                'M89 165L91 165',
                'M270 78L270 190',
                'M250 92C250 105.3 254 113.3 262 116M290 92C290 105.3 286 113.3 278 116',
                'M252 214C258.7 219.3 264.7 219.3 270 214C275.3 219.3 281.3 219.3 288 214'],
            't' => [[90, 396, 'vorn'], [270, 396, 'hinten'], [34, 62, 'r'], [146, 62, 'l'], [214, 62, 'l'], [326, 62, 'r']]],
        'ruecken' => ['b' => 360, 'h' => 400,
            'f' => ['M180 6L207 6C205 32 212 44 236 50C268 56 292 66 300 100C306 130 311 158 316 190L280 196C278 172 274 150 266 130C266 164 254 196 251 224C250 250 264 270 269 300C273 330 272 352 270 376L180 376L90 376C88 352 87 330 91 300C96 270 110 250 109 224C106 196 94 164 94 130C86 150 82 172 80 196L44 190C49 158 54 130 60 100C68 66 92 56 124 50C148 44 155 32 153 6L180 6Z'],
            'l' => ['M180 34L180 296',
                'M122 88C116 118 126 146 150 156C158 132 158 108 150 92',
                'M238 88C244 118 234 146 210 156C202 132 202 108 210 92',
                'M180 322L180 376',
                'M156 300L180 322L204 300',
                'M98 372C126 378.7 153.3 376.7 180 366C206.7 376.7 234 378.7 262 372'],
            't' => [[180, 396, 'hinten'], [24, 260, 'l'], [336, 260, 'r']]],
        'bauch' => ['b' => 360, 'h' => 400,
            'f' => ['M180 6L207 6C205 32 212 44 236 50C268 56 292 66 300 100C306 130 311 158 316 190L280 196C278 172 274 150 266 130C266 164 254 196 251 224C250 250 264 270 269 300C273 330 272 352 270 376L180 376L90 376C88 352 87 330 91 300C96 270 110 250 109 224C106 196 94 164 94 130C86 150 82 172 80 196L44 190C49 158 54 130 60 100C68 66 92 56 124 50C148 44 155 32 153 6L180 6Z'],
            'l' => ['M128 58C146.7 62 161.3 66.7 172 72M232 58C213.3 62 198.7 66.7 188 72',
                'M108 130C120 156 156 158 168 138M252 130C240 156 204 158 192 138',
                'M180 150L180 178',
                'M112 232C130 200 160 186 180 178C200 186 230 200 248 232',
                'M176 262C178.7 266.7 181.3 266.7 184 262',
                'M100 318C124 348 150 362 172 376M260 318C236 348 210 362 188 376'],
            't' => [[180, 396, 'vorn'], [24, 260, 'r'], [336, 260, 'l']]],
        'haende' => ['b' => 360, 'h' => 400,
            'f' => ['M66 178C66 162 54 148 52 128C50 112 43 98 41 84C40 74 51 71 54 81C57 92 60 101 64 108C62 92 59 72 59 54C59 43 72 43 73 54C74 72 76 88 78 101C78 82 78 62 79 42C80 31 94 31 94 42C94 64 93 84 94 102C97 86 99 70 102 54C104 43 117 45 116 56C114 76 111 96 110 114C112 122 116 122 121 116C128 107 135 99 142 92C150 86 158 94 152 103C145 116 135 134 127 147C120 158 116 166 116 178',
                'M294 178C294 162 306 148 308 128C310 112 317 98 319 84C320 74 309 71 306 81C303 92 300 101 296 108C298 92 301 72 301 54C301 43 288 43 287 54C286 72 284 88 282 101C282 82 282 62 281 42C280 31 266 31 266 42C266 64 267 84 266 102C263 86 261 70 258 54C256 43 243 45 244 56C246 76 249 96 250 114C248 122 244 122 239 116C232 107 225 99 218 92C210 86 202 94 208 103C215 116 225 134 233 147C240 158 244 166 244 178',
                'M114 378C114 362 126 348 128 328C130 312 137 298 139 284C140 274 129 271 126 281C123 292 120 301 116 308C118 292 121 272 121 254C121 243 108 243 107 254C106 272 104 288 102 301C102 282 102 262 101 242C100 231 86 231 86 242C86 264 87 284 86 302C83 286 81 270 78 254C76 243 63 245 64 256C66 276 69 296 70 314C68 322 64 322 59 316C52 307 45 299 38 292C30 286 22 294 28 303C35 316 45 334 53 347C60 358 64 366 64 378',
                'M246 378C246 362 234 348 232 328C230 312 223 298 221 284C220 274 231 271 234 281C237 292 240 301 244 308C242 292 239 272 239 254C239 243 252 243 253 254C254 272 256 288 258 301C258 282 258 262 259 242C260 231 274 231 274 242C274 264 273 284 274 302C277 286 279 270 282 254C284 243 297 245 296 256C294 276 291 296 290 314C292 322 296 322 301 316C308 307 315 299 322 292C330 286 338 294 332 303C325 316 315 334 307 347C300 358 296 366 296 378'],
            'l' => ['M43 82C46.3 77.3 49.3 77 52 81',
                'M62 54C64.7 50 67.3 50 70 54',
                'M82 42C84.7 38 87.3 38 90 42',
                'M105 56C108.3 52 111.3 52.3 114 57',
                'M143 98C145 94 147.7 93 151 95',
                'M317 82C313.7 77.3 310.7 77 308 81',
                'M298 54C295.3 50 292.7 50 290 54',
                'M278 42C275.3 38 272.7 38 270 42',
                'M255 56C251.7 52 248.7 52.3 246 57',
                'M217 98C215 94 212.3 93 209 95',
                'M118 328C102 318 86 320 74 312',
                'M120 342C102 340 84 334 72 322',
                'M70 324C82 336 88 352 86 374',
                'M242 328C258 318 274 320 286 312',
                'M240 342C258 340 276 334 288 322',
                'M290 324C278 336 272 352 274 374'],
            't' => [[90, 197, 'hl'], [270, 197, 'hr'], [90, 396, 'hl'], [270, 396, 'hr'], [180, 24, 'hruecken'], [180, 224, 'hflaeche']]],
        'fuesse' => ['b' => 360, 'h' => 400,
            'f' => ['M66 178C64 156 56 140 55 116C54 100 46 90 45 78C45 68 55 66 59 74C57 62 68 56 73 66C72 52 85 48 89 60C89 46 104 44 107 58C108 38 134 38 134 60C135 80 128 94 125 112C122 132 118 154 116 178',
                'M294 178C296 156 304 140 305 116C306 100 314 90 315 78C315 68 305 66 301 74C303 62 292 56 287 66C288 52 275 48 271 60C271 46 256 44 253 58C252 38 226 38 226 60C225 80 232 94 235 112C238 132 242 154 244 178',
                'M122 316C124 300 133 290 134 278C134 268 124 266 120 274C122 262 111 256 106 266C107 252 94 248 90 260C90 246 75 244 72 258C71 238 45 238 45 260C44 282 50 296 58 312C68 330 64 342 64 356C64 376 112 378 114 356C115 340 120 330 122 316Z',
                'M238 316C236 300 227 290 226 278C226 268 236 266 240 274C238 262 249 256 254 266C253 252 266 248 270 260C270 246 285 244 288 258C289 238 315 238 315 260C316 282 310 296 302 312C292 330 296 342 296 356C296 376 248 378 246 356C245 340 240 330 238 316Z'],
            'l' => ['M47 76C49.7 72.7 52.3 72.3 55 75',
                'M61 68C64.3 64.7 67.3 64.7 70 68',
                'M77 60C80.3 56.7 83.3 56.7 86 60',
                'M93 55C96.3 51.7 99.7 52 103 56',
                'M113 56C118.3 50.7 123.7 51 129 57',
                'M313 76C310.3 72.7 307.7 72.3 305 75',
                'M299 68C295.7 64.7 292.7 64.7 290 68',
                'M283 60C279.7 56.7 276.7 56.7 274 60',
                'M267 55C263.7 51.7 260.3 52 257 56',
                'M247 56C241.7 50.7 236.3 51 231 57',
                'M122 296C104 284 76 284 52 290',
                'M238 296C256 284 284 284 308 290'],
            't' => [[90, 197, 'fl'], [270, 197, 'fr'], [90, 396, 'fl'], [270, 396, 'fr'], [180, 24, 'foben'], [180, 224, 'fsohle']]],
        'knie' => ['b' => 360, 'h' => 400,
            'f' => ['M50 14C48 46 54 62 58 78C54 96 56 108 58 120C52 140 56 160 64 178L116 178C124 158 128 138 121 120C125 106 126 94 122 78C130 58 134 40 134 14Z',
                'M310 14C312 46 306 62 302 78C306 96 304 108 302 120C308 140 304 160 296 178L244 178C236 158 232 138 239 120C235 106 234 94 238 78C230 58 226 40 226 14Z',
                'M130 214C132 246 126 262 122 278C126 296 124 308 122 320C128 340 124 360 116 378L64 378C56 358 52 338 59 320C55 306 54 294 58 278C50 258 46 240 46 214Z',
                'M230 214C228 246 234 262 238 278C234 296 236 308 238 320C232 340 236 360 244 378L296 378C304 358 308 338 301 320C305 306 306 294 302 278C310 258 314 240 314 214Z'],
            'l' => ['M70 92C70 76 110 76 110 92C110 112 100 120 90 120C80 120 70 112 70 92Z',
                'M82 122L84 140M98 122L96 140',
                'M66 74C71.3 68.7 76.7 65.7 82 65M114 74C108.7 68.7 103.3 65.7 98 65',
                'M290 92C290 76 250 76 250 92C250 112 260 120 270 120C280 120 290 112 290 92Z',
                'M278 122L276 140M262 122L264 140',
                'M294 74C288.7 68.7 283.3 65.7 278 65M246 74C251.3 68.7 256.7 65.7 262 65',
                'M116 298C98.7 304.7 80.7 304.7 62 298',
                'M108 298C110 282 108 266 102 252M72 298C70 282 72 266 78 252',
                'M90 312L90 360',
                'M244 298C261.3 304.7 279.3 304.7 298 298',
                'M252 298C250 282 252 266 258 252M288 298C290 282 288 266 282 252',
                'M270 312L270 360'],
            't' => [[90, 197, 'kr'], [270, 197, 'kl'], [90, 396, 'kl'], [270, 396, 'kr'], [180, 24, 'vorn'], [180, 224, 'hinten']]],
    ];
}
