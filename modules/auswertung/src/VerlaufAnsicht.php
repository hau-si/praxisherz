<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Reiter der Übersicht: „Überblick“ (vier Kennzahlen, Kurve), „Umsatz“ (Kacheln als Schalter, Diagramm über acht Quartale mit dem Jahr davor oder dieselben Zahlen als Tabelle) und „Grenzen“. Nur Summen, nie ein Patient. */
final class VerlaufAnsicht extends Ansicht {
    /** Farbe je Reihe fest, auch wenn andere fehlen */
    private const FARBE = ['kv' => 'aw-c-kv', 'hzv' => 'aw-c-hzv', 'privat' => 'aw-c-privat', 'bg' => 'aw-c-bg', 'kv_fall' => 'aw-c-kv', 'hzv_pat' => 'aw-c-hzv', 'je_kasse' => 'aw-c-alle', 'chronik_kv' => 'aw-c-kv', 'chronik_hzv' => 'aw-c-hzv', 'hzv_ein' => 'aw-c-hzv', 'hzv_anteil' => 'aw-c-hzv', 'psycho_aok' => 'aw-c-hzv', 'faelle' => 'aw-c-kv', 'gespraeche' => 'aw-c-kv', 'psycho_kv' => 'aw-c-kv', 'pruefzeit' => 'aw-c-kv'];
    /** Kachel → Titel des Diagramms und welche Reihen es zeigt */
    private const BILD = ['umsatz' => ['Umsatz', ['umsatz']], 'je_kasse' => ['Euro je Kassenpatient', ['hzv_pat', 'je_kasse', 'kv_fall']], 'hzv_pat' => ['HZV: Euro je Patient', ['hzv_pat', 'je_kasse', 'kv_fall']], 'kv_fall' => ['KV: Euro je Fall', ['kv_fall']], 'chronik_kv' => ['Anteil der Chroniker', ['chronik_kv', 'chronik_hzv']]];
    private const NAMEN = ['hzv_pat' => 'nur HZV', 'je_kasse' => 'KV und HZV', 'kv_fall' => 'nur KV', 'chronik_kv' => 'KV', 'chronik_hzv' => 'HZV'];
    /** Weitere Kennzahlen unter dem Diagramm, auf der Übersicht ohne eigene Kachel */
    private const WEITERE = ['je_kasse' => 'Je Kassenpatient', 'kasse' => 'Kassenpatienten', 'hzv_ein' => 'HZV eingeschrieben', 'hzv_anteil' => 'HZV-Anteil', 'chronik_kv' => 'Chroniker', 'gespraeche' => 'Gespräche', 'psycho_kv' => 'Psychosomatik'];
    private const WARUM = [
        'umsatz' => 'KV, HZV und Privat zusammen, vor Abzug der Verwaltungskosten. Praxisherz nimmt die Zahlen aus T2med und rechnet dazu, was KV und HÄVG selbst zusetzen, zum Beispiel Vorhaltepauschale und Grundpauschalen. Auch fehlende Beträge sind ergänzt. Dabei gelten die Regeln von Praxisherz vor denen von T2med. BG nur, wenn die Zahlen aus der T2med-Sicherung kommen.',
        'je_kasse' => 'KV und HZV zusammen, mit allen Zuschlägen, geteilt durch alle Kassenpatienten des Quartals. Wer in beidem vorkommt, zählt einmal. Die TI-Pauschale zählt nicht mit, sie hängt nicht am Patienten.',
        'hzv_pat' => 'HZV-Summe mit den Pauschalen der HÄVG, geteilt durch die HZV-Patienten mit einer Leistung im Quartal. Die Grundpauschale (0000) zählt je Patient und Quartal einmal, egal wie oft sie eingetragen ist und auch, wenn T2med dafür 0 € nennt. Genauer ist der Betrag je Patient aus Ihrem Abrechnungsnachweis; tragen Sie ihn ein, gilt er.',
        'kv_fall' => 'EBM-Summe mit den Zuschlägen der KV, geteilt durch die Behandlungsfälle der KV. Die TI-Pauschale zählt nicht mit. Kommen die Zahlen aus der T2med-Sicherung, zählen die KV-Fälle der HZV-Patienten nicht mit: Dort stehen fast nur Kennnummern ohne Betrag. Die 03100 bezahlt zwei Quartale auf einmal: Im ersten ist der Betrag je Fall höher, im zweiten niedriger.',
        'faelle' => 'Behandlungsfälle der KV. Aus einer Statistik-Datei gezählt fehlen Fälle ohne Pauschale. Ihre eigene Zahl geht vor. Die 03100 gilt für zwei Quartale: Wer im zweiten nicht kommt, fehlt dort als Fall, ist aber nicht weg. Wer kommt, zählt mit 03110 oder der Kennnummer 88230.',
        'kasse' => 'Patienten der KV und der HZV mit einer Leistung im Quartal, jeder einmal.', 'hzv_ein' => 'Alle, die im Quartal bei Ihnen eingeschrieben waren, auch ohne Besuch. Wer den Vertrag wechselt, zählt als weg und als neu.',
        'hzv_anteil' => 'HZV-Patienten mit einer Leistung im Quartal, geteilt durch alle Kassenpatienten.',
        'chronik_kv' => 'Patienten mit einer Chronikerziffer (KV: 03220 oder 03222, in der HZV die des Vertrags), geteilt durch alle, die in diesem Quartal da waren. Aus Dateien nur ungefähr. Seit dem 3. Quartal 2026 gibt es die Versorgungspauschale 03100: Wer sie nutzt, hat weniger 03220, und der Vergleich mit früher trügt.',
        'gespraeche' => 'Die KV bezahlt höchstens halb so viele Gespräche 03230 wie zählende Fälle. Notdienst, belegärztliche Fälle und reine Probenaufträge zählen nicht, reine HZV-Fälle auch nicht. Deshalb steht hier „etwa“.',
        'psycho_kv' => '35100 und 35110 in der KV. Eine Höchstzahl je Praxis gibt es dafür nicht.', 'psycho_aok' => 'Gespräche der Psychosomatik in diesem Vertrag, geteilt durch die Patienten mit einer Grundpauschale.',
        'pruefzeit' => 'Minuten aus dem EBM (Anhang 3) mal Anzahl. Eine Näherung, die eher zu hoch ist: Notdienst und dringende Besuche zählen bei der KV nicht mit, die Statistik kennt sie nicht. HZV-Leistungen sind nicht dabei.',
    ];

    /** @return list<string> */
    private static function kacheln(array $reihe): array {
        $hzv = Regelwerk::mitHzv() || array_filter($reihe, static fn(array $x): bool => $x['w'][Zahl::$geld ? 'hzv_pat' : 'hzv_anteil'] !== null);
        if (!Zahl::$geld) return $hzv ? ['faelle', 'kasse', 'hzv_anteil', 'chronik_kv'] : ['faelle', 'kasse', 'chronik_kv', 'gespraeche'];
        return $hzv ? ['umsatz', 'faelle', 'kv_fall', 'hzv_pat'] : ['umsatz', 'faelle', 'kv_fall', 'chronik_kv'];
    }

    /** Das Jahr davor mit demselben Inhalt wie das Quartal: Was dort nur mangels Angabe fehlt, ist auch hier nicht dabei. null = nicht vergleichbar */
    public static function davor(string $k, array $lang, string $q): int|float|null { $x = $lang[$q] ?? null; $v = $lang[Quartal::minus($q, 4)] ?? null; return $x === null || $v === null ? null : ($x['w'][$k] === null ? $v['w'][$k] : Kennzahlen::paar($k, $x, $v, true)['b'] ?? null); }

    /** Adresse eines Reiters der Übersicht */
    public static function reiter(string $q, string $ansicht, array $dazu = []): string { return self::a('/uebersicht?' . http_build_query(['q' => $q] + ($ansicht !== '' ? ['ansicht' => $ansicht] : []) + $dazu)); }

    /** Einzelheiten stehen beim Diagramm: Wer die Tabelle gewählt hat, wechselt mit dem Link zu den Kacheln. @return array<string,string> */
    public static function zumBild(): array { return self::$tabelle ? ['sicht' => 'kacheln'] : []; }

    /** Reiter „Überblick“: vier Kennzahlen, die Kurve der ersten, daneben „Abrechnung prüfen“. Alles Weitere zu einer Zahl steht einen Klick weiter unter „Umsatz“. */
    public static function ueberblick(\PraxisherzModul $m, string $q): string {
        $reihe = Kennzahlen::reihe($q); $kacheln = self::kacheln($reihe); $rechts = UebersichtAnsicht::pruefenKurz($m, $q);
        return self::kurz($reihe, $q, $kacheln) . '<div class="aw-ueb' . ($rechts === '' ? ' eins' : '') . '"><section class="card aw-bild knapp">' . self::bild($reihe, $reihe, $q, $kacheln[0], $kacheln, true) . '</section>' . $rechts . '</div>';
    }
    /** Vier Kennzahlen mit höchstens einer Zeile darunter */
    private static function kurz(array $reihe, string $q, array $kacheln): string {
        $x = $reihe[$q]; $vor = $reihe[Quartal::minus($q, 4)] ?? null; $f = Kennzahlen::fachgruppe(); $o = '<nav class="aw-kacheln aw-vier" aria-label="Kennzahlen">';
        foreach ($kacheln as $k) {
            $w = Kennzahlen::text($k, $x['w'][$k]); $r = Kennzahlen::aenderungText($k, Kennzahlen::aenderung($k, $x, $vor)); $unter = '';
            $name = $k === 'umsatz' ? 'Umsatz' . ($x['dazu'] ? ', geschätzt' : '') : (['faelle' => 'KV-Fälle', 'kv_fall' => 'Fallwert KV', 'hzv_pat' => 'HZV-Patienten', 'chronik_kv' => 'Chroniker KV', 'gespraeche' => 'Gespräche je 100 Fälle'][$k] ?? Kennzahlen::name($k));
            if ($k === 'hzv_pat') { $n = $x['zahl']['hzv']; $w = $n === null ? 'fehlt' : Zahl::tausend($n); $r = UebersichtAnsicht::zuVorjahr($n, $vor['zahl']['hzv'] ?? null, $x['laufend'] || ($vor['laufend'] ?? true)); }
            if ($k === 'kv_fall' && $f !== null && ($x['dazu']['kv']['gerechnet'] ?? false)) $unter = 'Fachgruppe ' . Kennzahlen::text($k, $f['wert']);
            $o .= '<a class="aw-kachel' . ($w === 'fehlt' ? ' leer' : '') . '" href="' . self::reiter($q, 'umsatz', ['k' => $k === 'hzv_pat' && $x['w']['hzv_anteil'] !== null ? 'hzv_anteil' : $k]) . '"><span>' . $name . ($unter !== '' ? ' <i>' . self::h($unter) . '</i>' : '') . '</span><strong>' . self::h($w) . '</strong><small>' . ($r !== '' ? '<em>' . self::h($r) . '</em> zum Vorjahr' : ($x['laufend'] ? 'läuft noch' : ($k !== 'hzv_pat' && Kennzahlen::anders($k, $x, $vor) ? 'Vorjahr anders gerechnet' : ''))) . '</small></a>';
        }
        return $o . '</nav>';
    }

    /** Reiter „Umsatz“: Kennzahl wählen, Verlauf, daneben EBM, HZV und GOÄ; oder alles als Tabelle. $links, $rechts = Karten darunter */
    public static function oben(string $q, array $in, string $links = '', string $rechts = ''): string {
        // Vier Quartale mehr: Die gestrichelte Linie zeigt je Quartal das Jahr davor
        $tabelle = self::$tabelle; $lang = Kennzahlen::reihe($q, $tabelle ? 8 : 12); $reihe = array_slice($lang, -8, null, true); $kacheln = self::kacheln($reihe);
        $k = is_string($in['k'] ?? null) && isset(Kennzahlen::REIHEN[$in['k']]) && (Zahl::$geld || !Kennzahlen::REIHEN[$in['k']][3]) ? $in['k'] : $kacheln[0];
        if (in_array($k, ['kv', 'hzv', 'privat', 'bg', 'umsatz_t2'], true)) $k = 'umsatz'; if ($k === 'chronik_hzv') $k = 'chronik_kv'; if ($k === 'psycho_aok' && Regelwerk::grenze($q) === null) $k = $kacheln[0];
        $o = '<div class="aw-ueber"><h2>Acht Quartale</h2><span class="zeitwahl" role="group" aria-label="Ansicht">';
        foreach (['kacheln' => 'Kacheln', 'tabelle' => 'Tabelle'] as $s => $t) $o .= '<a href="' . self::reiter($q, 'umsatz', ['sicht' => $s]) . '"' . (($s === 'tabelle') === $tabelle ? ' aria-current="true"' : '') . '>' . $t . '</a>';
        $o .= '</span></div>';
        $spalten = static fn(string $a, string $b): string => $a . $b === '' ? '' : ($a === '' || $b === '' ? '<div class="aw-ueb eins"><div>' . $a . $b . '</div></div>' : '<div class="aw-ueb oben"><div>' . $a . '</div><div>' . $b . '</div></div>');
        if ($tabelle) return $o . self::tabelle($reihe, $q) . $spalten($links, $rechts);
        return $o . self::schalter($reihe, $q, $kacheln, $k) . $spalten('<section class="card aw-bild">' . self::bild($reihe, $lang, $q, $k, $kacheln) . '</section>' . $links, UebersichtAnsicht::bereiche($lang, $q) . $rechts);
    }

    /** Reiter „Grenzen“: nur das gewählte Quartal */
    public static function grenzenSeite(string $q): string {
        $x = Kennzahlen::quartal($q, true); $kal = UebersichtAnsicht::kalender($q);
        $rechts = ($kal === '' ? self::spaeter('Die Prüfzeit je Tag kommt') : $kal) . self::vergleich($x);
        return '<div class="aw-ueb ' . ($rechts === '' ? 'eins' : 'oben halb') . '">' . self::grenzen($x, $q) . ($rechts === '' ? '' : '<div>' . $rechts . '</div>') . '</div>';
    }
    /** Für Admins: Was ohne „Hinweise je Patient“ fehlt */
    public static function spaeter(string $was): string { return self::$r['admin'] && !Patienten::da() ? '<p class="muted aw-spaeter">' . $was . ' mit dem Schalter „Hinweise je Patient“ (Einrichtung → T2med → Zahlen aus T2med).</p>' : ''; }

    // ---- Kacheln
    private static function schalter(array $reihe, string $q, array $kacheln, string $aktiv): string {
        $x = $reihe[$q]; $vor = $reihe[Quartal::minus($q, 4)] ?? null; $f = Kennzahlen::fachgruppe(); $o = '<nav class="aw-kacheln" aria-label="Kennzahl">';
        foreach ($kacheln as $k) {
            $name = ['umsatz' => 'Umsatz', 'chronik_kv' => 'Chroniker KV | HZV', 'gespraeche' => 'Gespräche je 100 Fälle', 'hzv_ein' => 'HZV-Patienten', 'psycho_kv' => 'Psychosomatik je 100 Fälle'][$k] ?? Kennzahlen::name($k); $dazu = Kennzahlen::aenderungText($k, Kennzahlen::aenderung($k, $x, $vor)); $w = Kennzahlen::text($k, $x['w'][$k]);
            $unter = $dazu !== '' ? 'zum Vorjahr' : ($x['laufend'] ? 'läuft noch' : (Kennzahlen::anders($k, $x, $vor) ? 'Vorjahr anders gerechnet' : ''));
            if ($k === 'faelle') {
                if (isset($f['faelle'])) $unter = 'Fachgruppe: ' . Zahl::tausend($f['faelle']) . ' je Arzt';
                if (($z = $x['zahl']['hzv']) !== null && Regelwerk::mitHzv()) { $name = 'KV-Fälle | HZV-Patienten'; $w = ($x['w'][$k] === null ? '–' : $w) . ' | ' . Zahl::tausend($z); $r = UebersichtAnsicht::zuVorjahr($z, $vor['zahl']['hzv'] ?? null, $x['laufend'] || ($vor['laufend'] ?? true)); $dazu = $dazu !== '' && $r !== '' ? $dazu . ' | ' . $r : ''; }
            }
            if ($k === 'kv_fall') { $name = 'Fallwert KV'; if ($f !== null && ($x['dazu']['kv']['gerechnet'] ?? false)) $unter = 'Fachgruppe: ' . Kennzahlen::text($k, $f['wert']); }
            if ($k === 'hzv_pat') { $name = 'Fallwert HZV'; if ($x['w']['hzv_anteil'] !== null) $unter = Kennzahlen::text('hzv_anteil', $x['w']['hzv_anteil']) . ' der Kassenpatienten'; }
            if ($k === 'chronik_kv') {
                [$a, $b] = [$x['w']['chronik_kv'], $x['w']['chronik_hzv']]; $rund = static fn(int|float|null $y): string => $y === null ? '–' : (string)(int)round($y);
                if ($a === null && $b === null) $w = 'fehlt'; elseif (!Regelwerk::mitHzv() && $b === null) { $name = 'Chroniker KV'; $w = $rund($a) . "\u{A0}%"; } else { $w = $rund($a) . ' | ' . $rund($b) . "\u{A0}%"; $dazu = ''; }
            }
            $o .= '<a class="aw-kachel' . ($k === $aktiv ? ' an' : '') . ($w === 'fehlt' ? ' leer' : '') . '" href="' . self::reiter($q, 'umsatz', ['k' => $k]) . '"' . ($k === $aktiv ? ' aria-current="true"' : '') . '><span>' . $name . '</span><strong>' . self::h($w) . '</strong>' . ($dazu !== '' ? '<em>' . self::h($dazu) . '</em>' : '') . (($t2 = DazuAnsicht::t2($k, $x)) !== '' ? '<small>' . self::h($t2) . '</small>' : '') . (($er = ErfahrungAnsicht::kurz($k, $x)) !== '' ? '<small>' . self::h($er) . '</small>' : '') . ($unter !== '' ? '<small>' . self::h($unter) . '</small>' : '') . '</a>';
        }
        return $o . '</nav>';
    }

    /** $knapp = nur Kurve und Werte, für den Überblick */
    private static function bild(array $reihe, array $lang, string $q, string $k, array $kacheln, bool $knapp = false): string {
        [$titel, $keys] = self::BILD[$k] ?? [Kennzahlen::name($k), [$k]]; $x = $reihe[$q]; $geld = Kennzahlen::REIHEN[$k][3]; $tsd = $k === 'umsatz';
        $keys = array_values(array_filter($keys, static fn(string $r): bool => array_filter($reihe, static fn(array $y): bool => $y['w'][$r] !== null) !== []));
        $o = '<div class="kartenkopf"><h2>' . $titel . ' <span class="muted">über acht Quartale' . ($geld ? ' · ' . ($x['art']['hzv_pat'] === 'haevg' && $k === 'hzv_pat' ? 'HZV laut Nachweis der HÄVG' : ($x['dazu'] ? 'mit Zuschlägen, geschätzt' : 'laut Statistik')) : '') . '</span></h2>' . (isset(self::WARUM[$k]) ? \PraxisherzModul::hilfe(self::WARUM[$k]) : '') . '</div>';
        if (!$keys) return $o . '<p class="muted">Dafür fehlen noch Zahlen.' . (in_array($k, ['hzv_ein', 'psycho_aok'], true) ? ' Sie kommen nur aus der T2med-Sicherung.' : '') . '</p>' . self::fehlt($k, $x, $q);
        $marken = $knapp ? [] : Marken::alle(); $f = $k === 'kv_fall' && ($x['dazu']['kv']['gerechnet'] ?? false) ? Kennzahlen::fachgruppe() : null; $teiler = $geld ? ($tsd ? Zahl::EURO * 1000 : Zahl::EURO) : 1;
        $spalten = array_values(array_map(static fn(array $y): array => ['q' => $y['q'], 'laufend' => $y['laufend']], $reihe));
        $linien = array_map(static fn(string $r): array => ['klasse' => self::FARBE[$r] ?? 'aw-c-alle', 'werte' => array_values(array_map(static fn(array $y): ?float => $y['w'][$r] === null ? null : $y['w'][$r] / $teiler, $reihe))], $keys);
        // Bei einer einzigen Linie dazu das Jahr davor, auf derselben Achse
        $davor = array_values(array_map(static fn(string $y): int|float|null => self::davor($keys[0], $lang, $y), array_map('strval', array_keys($reihe)))); $mitDavor = count($keys) === 1 && array_filter($davor, static fn(int|float|null $w): bool => $w !== null) !== [];
        if ($mitDavor) array_unshift($linien, ['klasse' => 'aw-c-davor', 'werte' => array_map(static fn(int|float|null $w): ?float => $w === null ? null : $w / $teiler, $davor), 'davor' => true]);
        $o .= '<div class="aw-bildreihe">' . Diagramm::zeichnen($spalten, $linien, false, $q, $marken, $f === null ? null : ['wert' => $f['wert'] / $teiler, 'text' => $f['name']], static fn(float $w): string => rtrim(rtrim(number_format($w, 1, ',', '.'), '0'), ',') . (Kennzahlen::REIHEN[$k][2] === 'prozent' ? "\u{A0}%" : ''), $titel . ' über acht Quartale, Werte in der Tabelle');
        // Legende und Ablesen in einem: beim Zeigen auf ein Quartal stehen hier dessen Werte
        $texte = static fn(callable $w): string => self::h((string)json_encode(array_values(array_map($w, $reihe)), JSON_UNESCAPED_UNICODE));
        $o .= '<div class="aw-werte" data-aw-werte="' . array_search($q, array_keys($reihe), true) . '"><p data-aw-w="' . $texte(static fn(array $y): string => Quartal::name($y['q']) . ($y['laufend'] ? ', läuft noch' : '')) . '">' . Quartal::name($q) . ($x['laufend'] ? ', läuft noch' : '') . '</p><ul>';
        $zeile = static fn(string $r, string $name, string $klasse): string => '<li class="' . $klasse . '"><strong data-aw-w="' . $texte(static fn(array $y): string => Kennzahlen::text($r, $y['w'][$r])) . '">' . self::h(Kennzahlen::text($r, $x['w'][$r])) . '</strong> <span>' . $name . '</span></li>';
        foreach ($keys as $r) $o .= $zeile($r, count($keys) > 1 ? (self::NAMEN[$r] ?? Kennzahlen::name($r)) : '', self::FARBE[$r] ?? 'aw-c-alle');
        if ($mitDavor) $o .= '<li class="aw-c-davor"><strong data-aw-w="' . self::h((string)json_encode(array_map(static fn(int|float|null $w): string => Kennzahlen::text($keys[0], $w), $davor), JSON_UNESCAPED_UNICODE)) . '">' . self::h(Kennzahlen::text($keys[0], end($davor))) . '</strong> <span>ein Jahr davor</span></li>';
        if ($f !== null) $o .= '<li class="aw-c-bezug"><strong>' . Kennzahlen::text('kv_fall', $f['wert']) . '</strong> <span>' . self::h($f['name']) . '</span></li>';
        $o .= '</ul></div></div>'; if ($knapp) return $o . (($s = DazuAnsicht::knapp($k, $reihe, $q)) === '' ? '' : '<p class="muted aw-satz">' . self::h($s) . ' <a href="' . self::reiter($q, 'umsatz', ['k' => $k] + self::zumBild()) . '">Einzelheiten</a></p>');
        if ($x['laufend']) $o .= '<p class="muted aw-satz">' . Quartal::name($q) . ' läuft noch. Die Zahlen wachsen bis zum Quartalsende.</p>';
        $o .= DazuAnsicht::hinweise($k, $reihe, $q, $lang[Quartal::minus($q, 4)] ?? null, true);
        $o .= (in_array($k, ['umsatz', 'hzv', 'hzv_pat', 'je_kasse'], true) && ($x['art'][$k] ?? '') !== 'haevg' ? KuerzungAnsicht::zeilen($q, $x['dazu']) : '') . ErfahrungAnsicht::zeilen($k, $x) . DazuAnsicht::karte($k, $x);
        if ($f !== null) $o .= '<p class="muted aw-satz">Vergleichswert: ' . ($f['url'] !== '' ? '<a href="' . self::h($f['url']) . '" target="_blank" rel="noopener noreferrer">' . self::h($f['quelle']) . '</a>. Er enthält die Zuschläge der KV, wie Ihre Zahl auch. Die TI-Pauschale und die HZV sind in beiden nicht dabei. Der Wert ist älter als Ihre Zahlen und von vor den Änderungen der Vergütung ab Oktober 2025.' : self::h($f['quelle']) . '.') . '</p>';
        $mehr = ''; foreach (array_diff_key(self::WEITERE, array_flip($kacheln)) as $id => $t) if ((Zahl::$geld || !Kennzahlen::REIHEN[$id][3]) && array_filter($reihe, static fn(array $y): bool => $y['w'][$id] !== null)) $mehr .= '<a class="vg-chip' . ($id === $k ? ' on' : '') . '" href="' . self::reiter($q, 'umsatz', ['k' => $id]) . '"' . ($id === $k ? ' aria-current="true"' : '') . '>' . $t . '</a>';
        return $o . self::fehlt($k, $x, $q) . ($mehr !== '' ? '<nav class="vg-chips aw-weitere" aria-label="Weitere Kennzahlen">' . $mehr . '</nav>' : '') . self::marken($reihe, $q, $k, $marken);
    }

    /** Was fehlt und wo man es einträgt; nie eine 0 */
    private static function fehlt(string $k, array $x, string $q): string {
        $f = array_filter(['je_kasse' => ['kasse' => 'Kassenpatienten'], 'hzv_pat' => ['hzv_pat' => 'HZV-Patienten oder Betrag je Patient'], 'hzv_anteil' => ['hzv_anteil' => 'Kassenpatienten und HZV-Patienten'], 'kasse' => ['kasse' => 'Kassenpatienten'], 'chronik_kv' => ['chronik_hzv' => 'HZV-Patienten'], 'kv_fall' => ['faelle' => 'Behandlungsfälle'], 'faelle' => ['faelle' => 'Behandlungsfälle']][$k] ?? [], static fn(string $n): bool => $x['w'][$n] === null, ARRAY_FILTER_USE_KEY);
        if (!$f || !$x['da'] || (!Regelwerk::mitHzv() && $k === 'chronik_kv')) return '';
        return '<p class="aw-hin">Für ' . Quartal::name($q) . ' fehlt: ' . implode(', ', $f) . '. Aus der T2med-Sicherung kommt das von selbst.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=zahlen&q=' . $q) . '">Von Hand eintragen</a>' : '') . '</p>';
    }

    // ---- Vorher und nachher
    private static function marken(array $reihe, string $q, string $k, array $marken): string {
        $o = ''; $darf = self::$r['einlesen'];
        $form = static fn(array $m, string $knopf): string => self::form('marke', ['id' => $m['id'], 'q' => $q, 'k' => $k], '<label>Was ist neu?<input name="text" maxlength="40" required value="' . self::h($m['text']) . '" placeholder="z. B. Vorsorge durch MFA"></label><label>Ab<select name="ab">' . implode('', array_map(static fn(string $w): string => '<option value="' . $w . '"' . ($w === $m['q'] ? ' selected' : '') . '>' . Quartal::name($w) . '</option>', Quartal::wahl())) . '</select></label><button class="primary">' . $knopf . '</button>', 'aw-markenform');
        foreach ($marken as $m) {
            $v = Marken::vergleich($reihe, $m['q'], $k); $t = 'Neu ab ' . Quartal::kurz($m['q']) . ': ' . $m['text'];
            $satz = $v === null ? ($m['q'] > $q ? 'Beginnt nach dem gewählten Quartal.' : 'Noch kein ganzes Quartal, das sich mit dem Vorjahr vergleichen lässt.')
                : implode(', ', array_map(Quartal::kurz(...), $v['quartale'])) . ': ' . (count($v['quartale']) > 1 ? 'im Schnitt ' : '') . Kennzahlen::text($k, $v['danach']) . ', im Jahr davor ' . Kennzahlen::text($k, $v['vorher']) . '. Ob es daran liegt, zeigt die Zahl nicht.';
            $o .= '<li><span><strong>' . self::h($t) . '</strong><small>' . self::h($satz) . '</small></span>' . ($darf ? '<details class="aw-markeauf"><summary class="ib" title="Ändern" aria-label="Marke ändern: ' . self::h($m['text']) . '">' . self::ico('bearbeiten') . '</summary>' . $form($m, 'Speichern') . '</details>' . self::form('marke-weg', ['id' => $m['id'], 'q' => $q, 'k' => $k], '<button class="ib rot" title="Marke löschen" aria-label="Marke löschen: ' . self::h($m['text']) . '" data-loeschen="Marke löschen?">' . self::ico('loeschen') . '</button>', 'inline') : '') . '</li>';
        }
        if ($o !== '') $o = '<ul class="aw-marken">' . $o . '</ul>';
        return $o . ($darf && count($marken) < Marken::MAX ? '<details class="aw-markeauf aw-neu"><summary class="mit-icon">' . self::ico('plus') . 'Vorher und nachher vergleichen</summary>' . $form(['id' => '', 'text' => '', 'q' => $q], 'Marke setzen') . '</details>' : '');
    }

    // ---- Grenzen
    /** @return list<array{g:string, name:string, zahl:string, anteil:?float, marke:string, warn:bool, satz:string}> */
    public static function grenzenListe(array $x): array {
        $g = $x['grenzen']; $aus = []; $t = Zahl::tausend(...);
        if (isset($g['gespraeche'])) {
            $y = $g['gespraeche'];
            $aus[] = ['g' => '03230', 'name' => 'Gespräche 03230', 'zahl' => $t($y['ist']) . ' von ' . $t($y['hoechstens']), 'anteil' => $y['ist'] / max(1, $y['hoechstens']), 'marke' => 'etwa ' . $t(abs($y['frei'])) . ($y['frei'] < 0 ? ' darüber' : ' frei'), 'warn' => $y['frei'] < $y['hoechstens'] * 0.1, 'satz' => self::WARUM['gespraeche']];
        }
        if (isset($g['psycho_aok'])) {
            $y = $g['psycho_aok'];
            $aus[] = ['g' => 'aok', 'name' => Kennzahlen::name('psycho_aok'), 'zahl' => $t($y['ist']) . ' von ' . $t($y['hoechstens']), 'anteil' => $y['ist'] / max(1, $y['hoechstens']), 'marke' => ($y['frei'] < 0 ? $t(-$y['frei']) . ' darüber' : 'noch ' . $t($y['frei']) . ' frei'), 'warn' => $y['frei'] < $y['hoechstens'] * 0.1, 'satz' => $y['name'] . ', ' . implode(' und ', $y['ziffern']) . ' zusammen: höchstens ' . $y['prozent'] . ' % der ' . $t($y['patienten']) . ' Patienten mit einer Grundpauschale.'];
        }
        if (isset($g['pruefzeit'])) {
            $y = $g['pruefzeit']; $ist = round($y['von']) < round($y['ist']) ? $t((int)round($y['von'])) . ' bis ' . $t((int)round($y['ist'])) : $t((int)round($y['ist']));
            $aus[] = ['g' => 'pruefzeit', 'name' => 'Prüfzeit KV', 'zahl' => $ist . ($y['hoechstens'] === null ? ' Std.' : ' von ' . $t((int)round($y['hoechstens'])) . ' Std.'), 'anteil' => $y['hoechstens'] === null ? null : $y['ist'] / $y['hoechstens'], 'marke' => $y['hoechstens'] === null ? '' : ($y['ist'] > $y['hoechstens'] ? 'auffällig' : 'im Rahmen'), 'warn' => $y['hoechstens'] !== null && $y['ist'] > $y['hoechstens'],
                'satz' => self::WARUM['pruefzeit'] . ' Ab ' . Pruefzeit::paket()['stunden_quartal'] . ' Stunden je Arzt im Quartal fragt die KV genauer nach. Das heißt nicht, dass etwas falsch ist.' . ($y['hoechstens'] === null ? '' : ' Gerechnet für ' . str_replace('.', ',', (string)$y['aerzte']) . ' Arztstellen.')];
        }
        return $aus;
    }
    /** Je Arzt nur mit eigenem Recht und nur, solange der Admin es eingeschaltet hat. @return array<string, array{std:float, tage:?int}> Name → Zahlen */
    public static function aerzte(string $q): array {
        if (!self::$r['aerzte'] || !Pruefzeit::jeArzt()) return [];
        $tage = Pruefzeit::tage($q); $aus = [];
        foreach (Pruefzeit::aerzte($q) as $wer => $m) $aus[Einst::name((string)$wer)] = ['std' => $m[1] / 60, 'tage' => $tage[$wer] ?? null];
        return $aus;
    }
    private static function grenzen(array $x, string $q): string {
        $o = '<section class="card aw-grenzen"><h2>Grenzen im Quartal</h2>'; $liste = GrenzeAnsicht::alle($x);
        if (!$liste) return $o . '<p class="muted">Dafür braucht es die EBM-Statistik dieses Quartals.</p></section>';
        $o .= $x['laufend'] ? '<p class="muted">Bisheriger Stand, das Quartal läuft noch.</p>' : '';
        $o .= GrenzeAnsicht::zeilen($liste, $q) . (array_filter($liste, static fn(array $l): bool => isset($l['schnitt'])) ? '<p class="muted aw-satz">Der Betrag je Eingeschriebenem gilt im Durchschnitt aller Ärzte eines Vertrags, nicht für Ihre Praxis allein.</p>' : '');
        if (($w = Warnung::stand(Warnung::neuestes() ?? $q)) !== null && $w['stufe'] === 'gelb' && $w['q'] !== $q) $o .= '<p class="aw-hin">' . self::h(Warnung::satz($w)) . ' <a href="' . self::a('/ziffern?' . http_build_query(['q' => $w['q'], 'ansicht' => 'vergleich'])) . '">Ansehen</a></p>';
        if ($a = self::aerzte($q)) {
            $p = Pruefzeit::paket(); $o .= '<h3>Prüfzeit je Arzt</h3><table class="aw-aerzte"><thead><tr><th>Arzt</th><th class="z">Stunden</th><th class="z">Tage über ' . $p['stunden_tag'] . ' Std.</th></tr></thead><tbody>';
            foreach ($a as $name => $y) $o .= '<tr><td>' . self::h((string)$name) . ($y['std'] > $p['stunden_quartal'] || ($y['tage'] ?? 0) >= $p['tage'] ? ' <span class="tag warn">auffällig</span>' : '') . '</td><td class="z">' . Zahl::tausend((int)round($y['std'])) . '</td><td class="z">' . ($y['tage'] ?? '–') . '</td></tr>';
            $o .= '</tbody></table><p class="muted aw-satz">Auffällig ab ' . $p['stunden_quartal'] . ' Stunden bei voller Stelle oder an ' . $p['tage'] . ' Tagen über ' . $p['stunden_tag'] . ' Stunden. Bei halber Stelle gilt die Hälfte.' . (array_filter($a, static fn(array $y): bool => $y['tage'] !== null) ? '' : ' Die Tage kommen mit der nächsten T2med-Sicherung.') . '</p>';
        }
        return $o . '</section>';
    }

    // ---- Fachgruppe
    private static function vergleich(array $x): string {
        $b = Regelwerk::vergleichBund('honorar'); $h = $b['haeufigkeit'] ?? null; $f = Zahl::$geld ? Kennzahlen::fachgruppe() : null;
        $e = Einlesen::aktiv($x['q'], 'ebm'); $n = $x['grenzen']['gespraeche']['faelle'] ?? 0;
        if ($h === null || $e === null || $n === 0) return '';
        $z = new Zaehler(array_map(static fn(array $l): array => ['ziffer' => (string)$l['ziffer'], 'anzahl' => (int)$l['anzahl'], 'summe' => 0], Speicher::zeilen('SELECT ziffer, anzahl FROM zeilen WHERE einlesung = ?', [$e['id']])));
        $o = '<details class="card aw-fach"><summary><h2>Vergleich mit anderen Hausarztpraxen</h2></summary><div class="aw-rolle"><table class="aw-aerzte"><thead><tr><th>Je 100 KV-Fälle</th><th class="z">Ihre Praxis, ' . Quartal::kurz($x['q']) . '</th><th class="z">Bund, ' . Quartal::kurz($h['quartal']) . '</th></tr></thead><tbody>';
        if ($f !== null && $x['w']['kv_fall'] !== null && ($x['dazu']['kv']['gerechnet'] ?? false)) $o .= '<tr><td>KV je Fall mit Zuschlägen <small class="muted">' . self::h($f['name']) . '</small></td><td class="z"><strong>' . Kennzahlen::text('kv_fall', $x['w']['kv_fall']) . '</strong></td><td class="z">' . Kennzahlen::text('kv_fall', $f['wert']) . '</td></tr>';
        foreach (['03230' => 'Hausärztliches Gespräch', '35100' => 'Psychosomatik, Klärung', '35110' => 'Psychosomatik, Gespräch', '03220' => 'Chronikerpauschale', '03360' => 'Geriatrisches Assessment', '03362' => 'Geriatrische Betreuung', '01732' => 'Gesundheitsuntersuchung'] as $c => $name) if (isset($h['je_100'][$c])) $o .= '<tr><td>' . $name . ' (' . $c . ')</td><td class="z"><strong>' . number_format($z->n([(string)$c]) / $n * 100, 1, ',', '.') . '</strong></td><td class="z">' . number_format($h['je_100'][$c], 1, ',', '.') . '</td></tr>';
        return $o . '</tbody></table></div><p class="muted aw-satz">Quelle: <a href="' . self::h($b['url']) . '" target="_blank" rel="noopener noreferrer">' . self::h($b['quelle']) . '</a>, je 100 Fälle selbst gerechnet. Neuere Zahlen gibt es nicht. Gezählt sind abgerechnete Leistungen der KV ohne HZV. Mehr oder weniger als andere heißt nicht richtig oder falsch.</p></details>';
    }

    // ---- Tabelle
    /** Zeilen für Tabelle, Excel und PDF. @return list<array{gruppe:string, name:string, k:string, werte:list<int|float|null>, texte:list<string>, vorjahr:string, dazu:string}> */
    public static function zeilen(array $reihe, string $q): array {
        $aus = []; $x = $reihe[$q]; $vor = $reihe[Quartal::minus($q, 4)] ?? null; $f = Zahl::$geld ? Kennzahlen::fachgruppe() : null; $g = $x['grenzen'];
        foreach (Kennzahlen::REIHEN as $k => [$gruppe, $name, $einheit, $geld]) {
            $werte = array_values(array_map(static fn(array $y): int|float|null => $y['w'][$k], $reihe));
            if (($geld && !Zahl::$geld) || (!array_filter($werte, static fn(int|float|null $w): bool => $w !== null) && ($k === 'bg' || !Regelwerk::mitHzv() && (str_contains($k, 'hzv') || $k === 'psycho_aok') || $k === 'psycho_aok'))) continue;
            $dazu = match (true) { $k === 'kv_fall' && $f !== null && ($x['dazu']['kv']['gerechnet'] ?? false) => $f['name'] . ': ' . Kennzahlen::text('kv_fall', $f['wert'], true), $k === 'hzv_ein' && $x['neu'] !== null => $x['neu'] . ' neu, ' . $x['weg'] . ' weg', $k === 'gespraeche' && isset($g['gespraeche']), $k === 'psycho_aok' && isset($g['psycho_aok']) => self::grenzenListe(['grenzen' => [$k => $g[$k]]] + $x)[0]['marke'], $k === 'pruefzeit' && isset($g['pruefzeit']['hoechstens']) => 'von ' . Zahl::tausend((int)round($g['pruefzeit']['hoechstens'])), default => '' };
            $aus[] = ['gruppe' => $gruppe, 'name' => $name . (['tsd' => ', Tsd. €', 'euro' => ', €', 'prozent' => ', %', 'std' => ', Std.'][$einheit] ?? ''), 'k' => $k, 'werte' => $werte, 'texte' => array_map(static fn(int|float|null $w): string => Kennzahlen::text($k, $w, true), $werte), 'vorjahr' => Kennzahlen::aenderungText($k, Kennzahlen::aenderung($k, $x, $vor)), 'dazu' => $dazu !== '' ? $dazu : (Kennzahlen::anders($k, $x, $vor) ? 'Vorjahr anders gerechnet' : '')];
        }
        $je = array_map(self::aerzte(...), array_map('strval', array_keys($reihe)));
        foreach (array_unique(array_merge(...array_map(static fn(array $a): array => array_map('strval', array_keys($a)), $je ?: [[]]))) as $name) {
            $werte = array_map(static fn(array $a): ?float => $a[$name]['std'] ?? null, $je);
            $aus[] = ['gruppe' => 'Grenzen', 'name' => 'Prüfzeit ' . $name . ', Std.', 'k' => '', 'werte' => $werte, 'texte' => array_map(static fn(?float $w): string => Kennzahlen::text('pruefzeit', $w, true), $werte), 'vorjahr' => '', 'dazu' => 'von ' . Pruefzeit::paket()['stunden_quartal'] . ' bei voller Stelle'];
        }
        return $aus;
    }
    private static function tabelle(array $reihe, string $q): string {
        $marken = array_filter(Marken::alle(), static fn(array $m): bool => isset($reihe[$m['q']])); $ab = array_column($marken, 'q'); $qs = array_map('strval', array_keys($reihe));
        $k = static fn(string $x, string $dazu = ''): string => ' class="' . trim('z' . ($x === $q ? ' an' : '') . (in_array($x, $ab, true) ? ' aw-ab' : '') . $dazu) . '"';
        $o = '<section class="card aw-acht"><p class="muted">Ein Klick auf eine Zeile zeigt das Diagramm.' . (Zahl::$geld ? ' Beträge mit Zuschlägen, vor Abzug der Verwaltungskosten. ' . DazuAnsicht::SCHAETZUNG : '') . '</p>';
        $o .= DazuAnsicht::hinweise('umsatz', $reihe, $q, $reihe[Quartal::minus($q, 4)] ?? null) . implode('', array_map(static fn(string $s): string => '<p class="muted aw-satz">' . self::h($s) . '</p>', ErfahrungAnsicht::saetze($reihe)));
        foreach ($marken as $m) $o .= '<p class="aw-abtext">Neu ab ' . Quartal::kurz($m['q']) . ': ' . self::h($m['text']) . '</p>';
        $o .= '<div class="aw-rolle"><table><thead><tr><th></th>'; foreach ($qs as $x) $o .= '<th' . $k($x) . '>' . Quartal::knapp($x) . ($reihe[$x]['laufend'] ? '<small>läuft</small>' : '') . '</th>';
        $o .= '<th class="aw-v8">Verlauf</th><th class="z">zum Vorjahr</th></tr></thead><tbody>'; $g = '';
        foreach (self::zeilen($reihe, $q) as $z) {
            if ($z['gruppe'] !== $g) { $g = $z['gruppe']; $o .= '<tr class="aw-gruppenzeile"><th scope="rowgroup">' . $g . '</th>' . implode('', array_map(static fn(string $x): string => '<td' . $k($x) . '></td>', $qs)) . '<td></td><td></td></tr>'; }
            $o .= '<tr' . ($z['k'] === 'umsatz' ? ' class="aw-stark"' : '') . '><th scope="row">' . ($z['k'] === '' ? self::h($z['name']) : '<a href="' . self::reiter($q, 'umsatz', ['k' => $z['k'], 'sicht' => 'kacheln']) . '">' . self::h($z['name']) . '</a>') . '</th>';
            foreach ($z['texte'] as $i => $t) $o .= '<td' . $k($qs[$i]) . '>' . $t . '</td>';
            $o .= '<td class="aw-v8">' . Diagramm::klein($z['werte']) . '</td><td class="z">' . self::h($z['vorjahr']) . ($z['dazu'] !== '' ? '<small>' . self::h($z['dazu']) . '</small>' : '') . '</td></tr>';
        }
        return $o . '</tbody></table></div><p class="muted aw-satz">„–“ heißt: Die Zahl fehlt. Kein Vergleich mit dem Vorjahr, wenn eines der Quartale nicht ganz da ist oder die Zahlen aus verschiedenen Quellen stammen.</p></section>';
    }
}
