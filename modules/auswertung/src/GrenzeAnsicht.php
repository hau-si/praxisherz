<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Seite „Ziffern“, Reiter „Grenzen“: zuerst alle auf einen Blick (alle(), auch auf der Übersicht), dahinter je Grenze eine eigene Ansicht mit Praxis, Ärzten (Recht „aerzte“) und acht Quartalen. Eine Grenze je Praxis wird bei den Ärzten nur zur Information aufgeteilt.
 * Ohne Mengengrenze (35100, 35110 bei der KV) steht dort der Vergleich mit der Fachgruppe, nie ein Ziel. Texte in eigenen Worten mit Fundstelle.
 */
final class GrenzeAnsicht extends Ansicht {
    /** Kennung → [Name, was dazugehört, wie gezählt wird, Fundstelle] */
    public const GRENZEN = [
        '03230' => ['Gespräche 03230', 'Mindestens 10 Minuten Gespräch mit Patient oder Bezugsperson, wenn Art und Schwere der Erkrankung es nötig machen. Auch per Video. Nicht im Notdienst und nicht neben 35100 oder 35110. Neben anderen Leistungen muss der Kontakt mindestens 10 Minuten länger dauern.',
            'Die Grenze gilt für die ganze Praxis: 64 Punkte je zählendem Fall, das sind 50 Gespräche je 100 Fälle. Nicht mit zählen unter anderem Notdienst, belegärztliche Fälle und HZV-Patienten. Was darüber liegt, bezahlt die KV nicht.', 'EBM 4/2026, Präambel 3.1 Nr. 9 bis 11 (Seite 176) und Ziffer 03230'],
        '35100' => ['Psychosomatik 35100', 'Mindestens 15 Minuten Klärung, ob Beschwerden psychosomatisch sind, mit schriftlichem Vermerk über die ursächlichen Zusammenhänge. Nur mit der Qualifikation psychosomatische Grundversorgung. Nicht neben 35110 oder 03230.',
            'Eine feste Höchstzahl gibt es bei der KV nicht. Verglichen wird mit der Fachgruppe.', 'EBM 4/2026, Abschnitt 35.1, Ziffer 35100 (Seite 908)'],
        '35110' => ['Psychosomatik 35110', 'Mindestens 15 Minuten Gespräch bei psychosomatischer Erkrankung, bis zu dreimal am Tag. Nur mit der Qualifikation psychosomatische Grundversorgung. Nicht neben 35100 oder 03230.',
            'Eine feste Höchstzahl gibt es bei der KV nicht. Verglichen wird mit der Fachgruppe.', 'EBM 4/2026, Abschnitt 35.1, Ziffer 35110 (Seite 909)'],
        'aok' => ['Psychosomatik HZV', '', '', ''],      // je nach Vertrag, siehe grenze()
        'video' => ['Video', 'Fälle, in denen der Patient im Quartal nur per Video da war. Sie tragen die Kennnummer 88220.',
            'Die Grenze gilt für die ganze Praxis: höchstens die Hälfte aller Behandlungsfälle nur per Video. Notdienst- und Akutfälle der Terminservicestelle zählen nicht mit; die Statistik kennt sie nicht.', 'EBM 4/2026, Allgemeine Bestimmung 4.3.1 Absatz 5 (Seite 29)'],
        'pruefzeit' => ['Prüfzeit', 'Jede Ziffer hat eine Prüfzeit. Praxisherz rechnet Anzahl mal Minuten; HZV-Leistungen zählen nicht mit.',
            'Gezählt wird je Arzt: mehr als 780 Stunden im Quartal oder an mindestens drei Tagen mehr als 12 Stunden. Bei Teilzeit gilt der Anteil. Darüber fragt die KV genauer nach; das heißt nicht, dass etwas falsch ist.', 'Richtlinie der KBV zur Abrechnungsprüfung nach § 106d SGB V, § 8'],
    ];
    private const VIDEO = 0.5;

    /** Alle Grenzen; die der HZV mit den Angaben ihres Vertrags, ohne solchen Vertrag fehlt sie. @return array<string, array{0:string,1:string,2:string,3:string}> */
    private static function grenzen(string $q): array {
        $aus = self::GRENZEN; $x = Regelwerk::grenze($q); if ($x === null) { unset($aus['aok']); return $aus; }
        $z = implode(' und ', $x['ziffern']);
        $aus['aok'] = ['Psychosomatik ' . self::h($x['kurz']), self::h($z . ' aus dem HZV-Vertrag ' . $x['name']) . '.' . self::h($x['satz'] === '' ? '' : ' ' . $x['satz']), 'Die Grenze gilt für die ganze Praxis (BSNR): ' . $z . ' zusammen höchstens so viele wie der Anteil der Patienten mit einer Grundpauschale im Quartal.', self::h($x['quelle'])];
        return $aus;
    }
    public static function seite(array $in): string {
        $bestand = array_filter(Einlesen::bestand(), static fn(array $b): bool => isset($b['ebm']) || isset($b['hzv'])); $q = self::quartal($bestand, $in['q'] ?? null);
        if ($q === null) return self::kopfzeile('/ziffern') . self::leer();
        $grenzen = self::grenzen($q); $g = is_string($in['g'] ?? null) && isset($grenzen[$in['g']]) ? $in['g'] : '';
        $o = self::kopfzeile('/ziffern') . '<div class="aw-zeit">' . self::chips($bestand, $q, '/ziffern', ['ansicht' => 'grenzen'] + ($g !== '' ? ['g' => $g] : [])) . '</div>' . self::verborgen('/ziffern') . VergleichAnsicht::reiter('grenzen', $q) . '<nav class="vg-chips aw-wer" aria-label="Grenze">';
        foreach (['' => ['Alle']] + $grenzen as $id => $x) $o .= '<a class="vg-chip' . ((string)$id === $g ? ' on' : '') . '" href="' . self::a('/ziffern?' . http_build_query(['q' => $q, 'ansicht' => 'grenzen'] + ($id !== '' ? ['g' => $id] : []))) . '"' . ((string)$id === $g ? ' aria-current="true"' : '') . '>' . $x[0] . '</a>';
        $k = Kennzahlen::quartal($q);
        if ($g === '') return $o . '</nav>' . self::ueberblick($k, $q);
        [$name, $dazu, $zaehlung, $quelle] = $grenzen[$g];
        $o .= '</nav><section class="card aw-einzelgrenze"><h2>' . $name . ', ' . Quartal::name($q) . '</h2>' . ($k['laufend'] ? '<p class="muted">Bisheriger Stand, das Quartal läuft noch.</p>' : '')
            . match ($g) { '35100', '35110' => self::fachgruppe($g, $q), 'pruefzeit' => self::pruefzeit($k), default => self::hoechstzahl($g, $k) };
        return $o . '</section>' . self::jeArzt($g, $q) . self::reihe($g, $q) . '<section class="card"><h2>Das gehört dazu</h2><p>' . $dazu . '</p><p>' . $zaehlung . '</p><p class="muted aw-satz">' . $quelle . '. In eigenen Worten, maßgeblich ist der Wortlaut.</p></section>';
    }

    /** Ist, Grenze und Fälle eines Quartals; null = lässt sich nicht rechnen @return array{ist:int, faelle:int, hoechstens:int, prozent:float}|null */
    private static function werte(string $g, array $k): ?array {
        if ($g === '03230') { $x = $k['grenzen']['gespraeche'] ?? null; return $x === null ? null : ['ist' => $x['ist'], 'faelle' => $x['faelle'], 'hoechstens' => $x['hoechstens'], 'prozent' => Kennzahlen::GESPRAECH * 100]; }
        if ($g === 'aok') { $x = $k['grenzen']['psycho_aok'] ?? null; return $x === null ? null : ['ist' => $x['ist'], 'faelle' => $x['patienten'], 'hoechstens' => $x['hoechstens'], 'prozent' => (float)$x['prozent']]; }
        $e = Einlesen::aktiv($k['q'], 'ebm'); $f = $k['w']['faelle'];
        return $e === null || !$f ? null : ['ist' => self::anzahl((int)$e['id'], '88220'), 'faelle' => $f, 'hoechstens' => (int)floor($f * self::VIDEO), 'prozent' => self::VIDEO * 100];
    }
    private static function anzahl(int $e, string $z): int { return Speicher::zahl('SELECT COALESCE(SUM(anzahl), 0) FROM zeilen WHERE einlesung = ? AND substr(ziffer, 1, 5) = ?', [$e, $z]); }

    private static function hoechstzahl(string $g, array $k): string {
        $x = self::werte($g, $k); $t = Zahl::tausend(...); $eins = VergleichAnsicht::eins(...);
        if ($x === null) return '<p class="muted">' . ($g === 'aok' ? 'Dafür braucht es die HZV-Statistik und die Zahl der Patienten dieses Vertrags mit Grundpauschale.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=zahlen&q=' . $k['q']) . '">Zahl eintragen</a>' : '') : 'Dafür braucht es die EBM-Statistik dieses Quartals.') . '</p>';
        $frei = $x['hoechstens'] - $x['ist']; $warn = $frei < $x['hoechstens'] * 0.1; $je = $g === 'aok' || $g === 'video' ? ' %' : ' je 100';
        $kachel = static fn(string $n, string $w, string $klasse = ''): string => '<div class="aw-wert' . $klasse . '"><span>' . $n . '</span><strong>' . $w . '</strong></div>';
        $o = '<div class="aw-werte4">' . $kachel('Ihre Quote', $eins($x['ist'] / max(1, $x['faelle']) * 100) . $je) . $kachel('Grenze', $eins($x['prozent']) . $je) . $kachel($frei < 0 ? 'Darüber' : ($k['laufend'] ? 'Noch frei' : 'Frei geblieben'), $t(abs($frei)), $frei < 0 ? ' warn' : '');
        if ($g === '03230' && Zahl::$geld && ($e = Einlesen::aktiv($k['q'], 'ebm')) !== null) {
            $s = Speicher::zahl("SELECT COALESCE(SUM(summe), 0) FROM zeilen WHERE einlesung = ? AND substr(ziffer, 1, 5) = '03230'", [$e['id']]);
            $o .= $kachel('Umsatz der Ziffer', Zahl::euro($s, false)) . ($frei < 0 && $x['ist'] > 0 ? $kachel('Davon über der Grenze', Zahl::euro((int)round($s / $x['ist'] * -$frei), false), ' warn') : '');
        }
        $o .= '</div><p>' . $t($x['ist']) . ($g === 'video' ? ' Fälle nur per Video' : ' Leistungen') . ' bei ' . $t($x['faelle']) . ($g === 'aok' ? ' Patienten mit Grundpauschale' : ($g === 'video' ? ' Fällen' : ' zählenden Fällen')) . ', höchstens ' . $t($x['hoechstens']) . '.</p>' . Balken::grenze($x['ist'] / max(1, $x['hoechstens']), $warn);
        // Hochrechnung nur, wenn genug vom Quartal vorbei ist
        if (($y = self::amEnde($g, $k, $x)) !== null) $o .= '<p class="aw-satz">Am Quartalsende etwa ' . $t($y[0]) . ' bei einer Grenze von etwa ' . $t($y[1]) . '. ' . ($y[1] >= $x['ist'] ? 'Bis dahin noch frei: etwa <strong>' . $t($y[1] - $x['ist']) . '</strong>.' : 'Darüber: etwa <strong>' . $t($x['ist'] - $y[1]) . '</strong>.') . '</p>';
        return $o;
    }

    /** Hochrechnung auf das Quartalsende, nur wenn genug vom Quartal vorbei ist @return array{0:int, 1:int}|null Anzahl und Grenze */
    private static function amEnde(string $g, array $k, ?array $x): ?array {
        if ($x === null || !$k['laufend'] || $g === 'aok' || !($k['w']['faelle'] > 0) || ($e = Einlesen::aktiv($k['q'], 'ebm')) === null) return null;
        ['mal' => $mal, 'faelle' => $f] = Warnung::amEnde($k['q'], $k, true, Warnung::anteil($k['q'], (string)$e['stand']));
        return $mal > 1 ? [(int)round($x['ist'] * $mal), (int)floor($x['faelle'] * $f / $k['w']['faelle'] * $x['prozent'] / 100)] : null;
    }

    // ---- Alle auf einen Blick
    /**
     * Zuerst die festen Grenzen, dann Ziffern ohne Höchstzahl: Psychosomatik immer, dazu alles, was Gelb oder Rot ist.
     * @return list<array{link:array, name:string, zahl:string, balken:string, marke:string, farbe:string, satz:string, ende:string, fach:bool}>
     */
    public static function alle(array $k): array {
        $q = $k['q']; $aus = []; $t = Zahl::tausend(...); $liste = VerlaufAnsicht::grenzenListe($k); $eins = VergleichAnsicht::eins(...);
        if (($v = self::werte('video', $k)) !== null && $v['ist'] > 0) {
            $frei = $v['hoechstens'] - $v['ist']; $warn = $frei < $v['hoechstens'] * 0.1;
            array_splice($liste, count(array_filter($liste, static fn(array $l): bool => $l['g'] !== 'pruefzeit')), 0, [['g' => 'video', 'name' => 'Nur per Video', 'zahl' => $t($v['ist']) . ' von ' . $t($v['hoechstens']), 'anteil' => $v['ist'] / max(1, $v['hoechstens']), 'marke' => $t(abs($frei)) . ($frei < 0 ? ' darüber' : ' frei'), 'warn' => $warn, 'satz' => self::GRENZEN['video'][2]]]);
        }
        foreach ($liste as $l) {
            $y = in_array($l['g'], ['03230', 'video'], true) ? self::amEnde($l['g'], $k, self::werte($l['g'], $k)) : null;
            $aus[] = ['link' => ['ansicht' => 'grenzen', 'g' => $l['g']], 'name' => $l['name'], 'zahl' => $l['zahl'], 'marke' => $l['marke'], 'farbe' => $l['warn'] ? 'warn' : 'ok', 'satz' => $l['satz'], 'ende' => $y === null ? '' : 'Am Quartalsende etwa ' . $t($y[0]) . ' von ' . $t($y[1]) . '.', 'fach' => false,
                'balken' => $l['anteil'] === null ? (self::$r['admin'] ? '<p class="muted"><a href="' . self::a('/einstellungen#f-aerzte') . '">Zahl der Ärzte eintragen</a>, dann steht hier die Grenze.</p>' : '') : Balken::grenze($l['anteil'], $l['warn'])];
        }
        // Fehlt nur eine Angabe, steht die Grenze trotzdem da
        if (!isset($k['grenzen']['psycho_aok']) && ($g = Regelwerk::grenze($q)) !== null && $g['prozent'] !== null && Einlesen::aktiv($q, 'hzv') !== null) $aus[] = ['link' => ['ansicht' => 'grenzen', 'g' => 'aok'], 'name' => 'Psychosomatik ' . self::h($g['kurz']), 'zahl' => 'höchstens ' . $g['prozent'] . "\u{A0}% der Patienten", 'marke' => '', 'farbe' => '', 'satz' => 'Zum Rechnen fehlt die Zahl der Patienten dieses Vertrags mit Grundpauschale.', 'ende' => '', 'fach' => false,
            'balken' => '<p class="muted">Zahl der Patienten fehlt.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=zahlen&q=' . $q) . '">Eintragen</a>' : '') . '</p>'];
        array_push($aus, ...self::hzv($k));
        $w = Warnung::stand($q); $zeilen = array_filter($w['zeilen'] ?? [], static fn(array $x): bool => $x['n'] > 0 && $x['z'] !== '03230' && ($x['stufe'] !== '' || in_array($x['z'], ['35100', '35110'], true)));
        $rang = static fn(array $x): array => [in_array($x['z'] ?? '', ['35100', '35110'], true) ? 0 : 1, $x['stufe'] === 'rot' ? 0 : 1, $x['z'] ?? $x['name']]; usort($zeilen, static fn(array $a, array $b): int => $rang($a) <=> $rang($b));
        $marke = static fn(array $x): array => match ($x['stufe']) { 'rot' => ['über der Schwelle', 'err'], 'gelb' => ['kurz davor', 'warn'], default => [VergleichAnsicht::abw($x['abw']), ''] };
        foreach ($zeilen as $x) {
            [$m, $f] = $x['klein'] || $x['abw'] === null ? ['', ''] : $marke($x);
            $aus[] = ['link' => isset(self::GRENZEN[$x['z']]) ? ['ansicht' => 'grenzen', 'g' => $x['z']] : ['ansicht' => 'vergleich', 'z' => $x['z']], 'name' => self::GRENZEN[$x['z']][0] ?? self::h($x['z'] . ' ' . $x['name']), 'zahl' => $eins($x['je100']) . ' je 100, ' . ($x['quelle'] === 'bund' ? 'Bund ' : 'Fachgruppe ') . $eins($x['fach']), 'marke' => $m, 'farbe' => $f, 'ende' => $x['ab'] !== null ? VergleichAnsicht::noch($x) : '', 'fach' => true,
                'satz' => 'Hier gibt es keine Höchstzahl. Verglichen wird mit der Fachgruppe. Der Strich in der Mitte ist ihr Durchschnitt.', 'balken' => $x['abw'] === null || $x['klein'] ? '' : Balken::mitte($x['abw'], $x['stufe'])];
        }
        foreach ($w['gruppen'] ?? [] as $x) if ($x['stufe'] !== '') { [$m, $f] = $marke($x); $aus[] = ['link' => ['ansicht' => 'vergleich'], 'name' => self::h($x['name']), 'zahl' => VergleichAnsicht::abw($x['abw']) . ' je Fall', 'marke' => $m, 'farbe' => $f, 'ende' => '', 'fach' => true, 'satz' => 'Leistungsgruppe im Vergleich mit der Fachgruppe.', 'balken' => Balken::mitte($x['abw'], $x['stufe'])]; }
        return $aus;
    }
    /** Höchstanteile und der Vergleich mit der Obergrenze je Eingeschriebenem. Sie gilt für den Durchschnitt aller Ärzte, deshalb nie „Grenze erreicht“ für die Praxis; Beträge nur mit dem Recht dazu. */
    private static function hzv(array $k): array {
        $q = $k['q']; $aus = []; $t = Zahl::tausend(...); $e = Einlesen::aktiv($q, 'hzv'); if ($e === null) return [];
        $z = null; $zeilen = null;
        foreach (Regelwerk::hzvGrenzen($q) as $v => $x) {
            foreach ($x['quoten'] as $y) {
                $zeilen ??= Speicher::zeilen('SELECT vertrag, ziffer, anzahl FROM zeilen WHERE einlesung = ?', [$e['id']]);
                $m = new Zaehler(array_map(static fn(array $l): array => ['ziffer' => (string)$l['ziffer'], 'anzahl' => (int)$l['anzahl'], 'summe' => 0], array_values(array_filter($zeilen, static fn(array $l): bool => Gruppen::stamm((string)$l['vertrag']) === $v))), true);
                $n = $m->n($y['ziffern']); if ($n === 0) continue;
                $h = intdiv($m->n($y['bezug']) * $y['prozent'], 100); $frei = $h - $n;
                $aus[] = ['link' => ['ansicht' => '', 'z' => ''], 'name' => self::h($x['kurz'] . ': ' . $y['name']), 'zahl' => $t($n) . ' von ' . $t($h), 'marke' => $t(abs($frei)) . ($frei < 0 ? ' darüber' : ' frei'), 'farbe' => $frei < $h * 0.1 ? 'warn' : 'ok', 'satz' => $y['satz'] . ' Quelle: ' . $y['quelle'] . '.', 'ende' => '', 'fach' => false, 'balken' => Balken::grenze($n / max(1, $h), $frei < $h * 0.1)];
            }
            if ($x['obergrenze'] === null || !Zahl::$geld) continue;
            $o = $x['obergrenze']; if (($g = Angaben::obergrenze($v, $q)) !== null) $o = ['von' => $g['wert'], 'bis' => $g['wert'], 'quelle' => 'Ihr Abrechnungsnachweis zum ' . Quartal::name($g['quartal'])] + $o; $z ??= new Zuschlaege($q); $y = $z->jeEingeschriebenem($v, $o['ohne'] ?? []); if ($y === null) continue;
            $grenze = $o['von'] === $o['bis'] ? Zahl::euro((int)round($o['bis'] * Zahl::EURO)) : Zahl::euro((int)round($o['von'] * Zahl::EURO)) . ' bis ' . Zahl::euro((int)round($o['bis'] * Zahl::EURO)); $ueber = $y['je'] !== null && $y['je'] > $o['von'] * Zahl::EURO;
            $aus[] = ['link' => [], 'name' => self::h($x['kurz']) . ': je Eingeschriebenem', 'zahl' => $y['je'] === null ? 'Grenze ' . $grenze : ($y['unvollstaendig'] ? 'mindestens ' : '') . Zahl::euro($y['je']) . ' von ' . $grenze, 'marke' => $y['je'] === null ? '' : ($ueber ? 'über dem Grenzwert' : ($y['unvollstaendig'] || $k['laufend'] ? 'bisher darunter' : 'darunter')), 'farbe' => $ueber ? 'warn' : 'ok', 'fach' => false, 'schnitt' => true,
                'satz' => $o['folge'] . ' Gerechnet: Umsatz aus diesem Vertrag mit Zuschlägen, geteilt durch alle Eingeschriebenen, auch die ohne Besuch. Quelle: ' . $o['quelle'] . '.', 'ende' => $y['je'] !== null ? $t($y['eingeschrieben']) . ' Eingeschriebene, vor einer Kürzung zusammen ' . Zahl::euro($y['summe'], false) . ' von ' . Zahl::euro((int)round($y['eingeschrieben'] * $o['bis'] * Zahl::EURO), false) . '.' . self::gekuerzt($v, $q) : self::gekuerzt($v, $q),
                'balken' => $y['je'] !== null ? Balken::grenze($y['je'] / ($o['bis'] * Zahl::EURO), $ueber) : '<p class="muted">Zahl der Eingeschriebenen fehlt.' . (self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=zahlen&q=' . $q) . '">Eintragen</a>' : '') . '</p>'];
        }
        usort($aus, static fn(array $a, array $b): int => isset($a['schnitt']) <=> isset($b['schnitt'])); return $aus;
    }
    /** Was der Abrechnungsnachweis zur Kürzung sagt, sonst woher die Schätzung kommt */
    private static function gekuerzt(string $v, string $q): string {
        $k = Angaben::kuerzung($v, $q); $p = $k === null || $k['prozent'] === null ? '' : str_replace('.', ',', (string)round($k['prozent'], 1)) . "\u{A0}%"; $ein = self::$r['admin'] ? ' <a href="' . self::a('/zuschlaege?ansicht=zahlen&q=' . $q) . '">Aus dem Nachweis eintragen</a>' : '';
        return ' ' . match (true) {
            $k === null => 'Ob und wie viel gekürzt wird, steht im Abrechnungsnachweis.' . $ein,
            $k['betrag'] === null => ($k['prozent'] > 0 ? 'Im ' . Quartal::name($k['quartal']) . ' wurden ' . $p . ' gekürzt. Damit ist hier geschätzt.' : 'Im ' . Quartal::name($k['quartal']) . ' wurde nichts gekürzt.') . $ein,
            $k['betrag'] <= 0 => 'Laut Nachweis nicht gekürzt.',
            default => 'Laut Nachweis gekürzt um ' . Zahl::euro((int)round($k['betrag'] * Zahl::EURO)) . ($p !== '' ? ' (' . $p . ')' : '') . '.',
        };
    }
    /** @param list<array> $liste aus alle() */
    public static function zeilen(array $liste, string $q): string {
        $o = '';
        foreach ($liste as $l) $o .= '<div class="aw-grenze"><p><a href="' . self::a((isset($l['schnitt']) ? '/zuschlaege?' : '/ziffern?') . http_build_query(['q' => $q] + array_filter($l['link']))) . '"><strong>' . $l['name'] . '</strong></a> <span class="muted">' . $l['zahl'] . '</span> ' . \PraxisherzModul::hilfe($l['satz']) . ($l['marke'] !== '' ? '<span class="tag ' . $l['farbe'] . '">' . $l['marke'] . '</span>' : '') . '</p>' . $l['balken'] . ($l['ende'] !== '' ? '<p class="muted aw-satz">' . $l['ende'] . '</p>' : '') . '</div>';
        return $o;
    }
    private static function ueberblick(array $k, string $q): string {
        $alle = self::alle($k); if (!$alle) return '<section class="card"><h2>Alle Grenzen, ' . Quartal::name($q) . '</h2><p class="muted">Dafür braucht es die EBM-Statistik dieses Quartals.</p></section>';
        $fest = array_filter($alle, static fn(array $l): bool => !$l['fach'] && !isset($l['schnitt'])); $schnitt = array_filter($alle, static fn(array $l): bool => isset($l['schnitt'])); $fach = array_filter($alle, static fn(array $l): bool => $l['fach']);
        $karte = static fn(string $titel, array $l, string $satz): string => $l ? '<section class="card aw-grenzen"><h2>' . $titel . '</h2>' . $satz . '<div class="aw-grenzliste">' . self::zeilen($l, $q) . '</div></section>' : '';
        return $karte('Feste Grenzen, ' . Quartal::name($q), $fest, $k['laufend'] ? '<p class="muted">Bisheriger Stand, das Quartal läuft noch.</p>' : '')
            . $karte('HZV: Obergrenze je Eingeschriebenem', $schnitt, '<p class="muted">Sie gilt für den Durchschnitt aller Ärzte im Vertrag, nicht für Ihre Praxis allein. Ihr Wert steht zum Vergleich daneben.</p>')
            . $karte('Ohne Höchstzahl: Vergleich mit der Fachgruppe', $fach, '<p class="muted">Psychosomatik und alles, was einer Prüfschwelle nahe kommt.</p>') . (VerlaufAnsicht::aerzte($q) ? self::zeitJeArzt($q) : '');
    }

    /** Ohne Mengengrenze: Praxis neben Fachgruppe, mit Warnstufe */
    private static function fachgruppe(string $g, string $q): string {
        $w = Warnung::stand($q); $x = self::ausStand($w, $g);
        if ($x === null) return '<p class="muted">In diesem Quartal steht die Ziffer nicht in der EBM-Statistik.</p>';
        $eins = VergleichAnsicht::eins(...); $kachel = static fn(string $n, string $v, string $k = ''): string => '<div class="aw-wert' . $k . '"><span>' . $n . '</span><strong>' . $v . '</strong></div>';
        $o = '<div class="aw-werte4">' . $kachel('Anzahl', Zahl::tausend($x['n'])) . $kachel('Je 100 Fälle', $eins($x['je100'])) . $kachel($x['quelle'] === 'bund' ? 'Bund' : 'Fachgruppe', $eins($x['fach'])) . $kachel('Abweichung', $x['klein'] ? 'zu wenige' : VergleichAnsicht::abw($x['abw']), $x['stufe'] === '' ? '' : ' ' . ($x['stufe'] === 'rot' ? 'rot' : 'warn')) . '</div>' . ($x['abw'] === null || $x['klein'] ? '' : Balken::mitte($x['abw'], $x['stufe']));
        $o .= '<p>' . match ($x['stufe']) { 'rot' => 'Über der Schwelle, ab der eine Praxis auf die Auswahlliste der Wirtschaftlichkeitsprüfung kommen kann.', 'gelb' => 'Kurz vor dieser Schwelle.', default => 'Erreicht keine der bekannten Schwellen.' } . ($x['ab'] !== null ? ' ' . VergleichAnsicht::noch($x) . '.' : '') . '</p>';
        return $o . '<p class="muted aw-satz">' . VergleichAnsicht::woher($w) . '</p><p><a href="' . self::a('/ziffern?' . http_build_query(['q' => $q, 'ansicht' => 'vergleich'])) . '">Alle Ziffern im Vergleich</a></p>';
    }
    private static function ausStand(?array $w, string $z): ?array { foreach ($w['zeilen'] ?? [] as $x) if ($x['z'] === $z) return $x; return null; }

    private static function pruefzeit(array $k): string {
        $x = $k['grenzen']['pruefzeit'] ?? null; $p = Pruefzeit::paket(); $t = static fn(float $n): string => Zahl::tausend((int)round($n));
        if ($x === null) return '<p class="muted">Dafür braucht es die EBM-Statistik dieses Quartals.</p>';
        $o = '<div class="aw-werte4"><div class="aw-wert"><span>Ganze Praxis</span><strong>' . $t($x['ist']) . ' Std.</strong></div>' . ($x['hoechstens'] === null ? '' : '<div class="aw-wert"><span>' . str_replace('.', ',', (string)$x['aerzte']) . ' Arztstellen</span><strong>' . $t($x['hoechstens']) . ' Std.</strong></div>') . '</div>';
        if ($x['hoechstens'] === null) return $o . (self::$r['admin'] ? '<p class="muted"><a href="' . self::a('/einstellungen#f-aerzte') . '">Zahl der Ärzte eintragen</a>, dann steht hier die Grenze.</p>' : '');
        return $o . Balken::grenze($x['ist'] / max(1, $x['hoechstens']), $x['ist'] > $x['hoechstens']) . '<p class="muted aw-satz">' . $p['stunden_quartal'] . ' Stunden je volle Arztstelle.</p>';
    }

    // ---- Je Arzt
    private static function jeArzt(string $g, string $q): string {
        if (!self::$r['aerzte']) return '';
        if ($g === 'pruefzeit') return self::zeitJeArzt($q);
        $e = Einlesen::aktiv($q, $g === 'aok' ? 'hzv' : 'ebm'); if ($e === null) return '';
        $ziffern = match ($g) { 'aok' => Regelwerk::grenze($q)['ziffern'], 'video' => ['88220'], default => [$g] }; $n = $faelle = [];
        $je = []; foreach (Speicher::zeilen("SELECT kuerzel, vertrag, ziffer, anzahl FROM anteile WHERE einlesung = ? AND art = 'arzt'", [$e['id']]) as $z) if ($g !== 'aok' || Gruppen::stamm((string)$z['vertrag']) === Regelwerk::grenze($q)['vertrag']) $je[(string)$z['kuerzel']][] = ['ziffer' => (string)$z['ziffer'], 'anzahl' => (int)$z['anzahl'], 'summe' => 0];
        if (count($je) < 2) return '';
        foreach ($je as $wer => $z) { $z = new Zaehler($z, $g === 'aok'); $n[$wer] = $z->n($ziffern); $faelle[$wer] = $g === 'aok' ? 0 : Kennzahlen::mitPauschale($z); }
        if (array_sum($n) === 0) return '';
        arsort($n); $max = max($n); $zeit = in_array($g, ['35100', '35110'], true) && Pruefzeit::jeArzt(); $mitFall = $g !== 'aok';
        $o = '<section class="card"><h2>Je Arzt</h2><table class="aw-aerzte aw-reihe"><thead><tr><th>Arzt</th><th class="z">Anzahl</th>' . ($mitFall ? '<th class="z">je 100 Fälle</th>' : '') . '<th class="z">Anteil</th>' . ($zeit ? '<th class="z">Prüfzeit</th>' : '') . '<th class="aw-b"></th></tr></thead><tbody>';
        foreach ($n as $wer => $x) $o .= '<tr><td>' . self::h(Einst::name((string)$wer)) . '</td><td class="z"><strong>' . Zahl::tausend($x) . '</strong></td>' . ($mitFall ? '<td class="z">' . ($faelle[$wer] < Warnung::KLEIN ? '–' : VergleichAnsicht::eins($x / $faelle[$wer] * 100)) . '</td>' : '') . '<td class="z">' . (int)round($x / array_sum($n) * 100) . "\u{A0}%</td>"
            . ($zeit ? '<td class="z">' . VergleichAnsicht::eins(Pruefzeit::minuten([['ziffer' => $g, 'anzahl' => $x]], $q)[1] / 60 / Pruefzeit::paket()['stunden_quartal'] * 100) . "\u{A0}%</td>" : '') . '<td class="aw-b">' . Balken::einer($x, $max, true) . '</td></tr>';
        return $o . '</tbody></table><p class="muted aw-satz">Nur zur Information: ' . (in_array($g, ['35100', '35110'], true) ? 'Verglichen wird die ganze Praxis.' : 'Die Grenze gilt für die ganze Praxis.') . ($mitFall ? ' Je 100 Fälle mit Versicherten- oder Versorgungspauschale, die der Arzt eingetragen hat.' : '') . ($zeit ? ' Prüfzeit: Anteil an ' . Pruefzeit::paket()['stunden_quartal'] . ' Stunden im Quartal.' : '') . '</p></section>';
    }
    private static function zeitJeArzt(string $q): string {
        $a = VerlaufAnsicht::aerzte($q); $p = Pruefzeit::paket();
        if (!$a) return self::$r['admin'] && !Pruefzeit::jeArzt() ? '<section class="card"><h2>Je Arzt</h2><p class="muted">Ausgeschaltet. <a href="' . self::a('/einstellungen#uebersicht') . '">In den Einstellungen einschalten</a></p></section>' : '';
        $o = '<section class="card"><h2>Je Arzt</h2><table class="aw-aerzte aw-reihe"><thead><tr><th>Arzt</th><th class="z">Stunden</th><th class="z">von ' . $p['stunden_quartal'] . '</th><th class="z">Tage über ' . $p['stunden_tag'] . ' Std.</th><th class="aw-b"></th></tr></thead><tbody>'; $tage = false;
        foreach ($a as $name => $y) { $warn = $y['std'] > $p['stunden_quartal'] || ($y['tage'] ?? 0) >= $p['tage']; $tage = $tage || $y['tage'] !== null; $o .= '<tr><td>' . self::h((string)$name) . ($warn ? ' <span class="tag warn">auffällig</span>' : '') . '</td><td class="z"><strong>' . Zahl::tausend((int)round($y['std'])) . '</strong></td><td class="z">' . (int)round($y['std'] / $p['stunden_quartal'] * 100) . "\u{A0}%</td><td class=\"z\">" . ($y['tage'] ?? '–') . '</td><td class="aw-b">' . Balken::grenze($y['std'] / $p['stunden_quartal'], $warn) . '</td></tr>'; }
        return $o . '</tbody></table><p class="muted aw-satz">Gerechnet für eine volle Stelle.' . ($tage ? '' : ' Die Tage kommen mit der nächsten T2med-Sicherung.') . ' Welche Tage es waren, steht nicht in den Zahlen.</p></section>';
    }

    // ---- Acht Quartale
    private static function reihe(string $g, string $q): string {
        $o = ''; $fach = in_array($g, ['35100', '35110'], true);
        for ($i = 0; $i < 8; $i++) {
            $x = Quartal::minus($q, $i); $k = Kennzahlen::quartal($x); $t = Zahl::tausend(...); $eins = VergleichAnsicht::eins(...); $an = '<tr' . ($i === 0 ? ' class="an"' : '') . '><td>' . Quartal::kurz($x) . ($k['laufend'] ? ' <small class="muted">läuft noch</small>' : '') . '</td>';
            if ($fach) { $z = self::ausStand(Warnung::stand($x), $g); if ($z !== null) $o .= $an . '<td class="z"><strong>' . $t($z['n']) . '</strong></td><td class="z">' . $eins($z['je100']) . '</td><td class="z muted">' . $eins($z['fach']) . ($z['quelle'] === 'bund' ? ' <span class="aw-bund">Bund</span>' : '') . '</td><td class="aw-b">' . ($z['abw'] === null || $z['klein'] ? '' : Balken::mitte($z['abw'], $z['stufe'])) . '</td></tr>'; }
            elseif ($g === 'pruefzeit') { $z = $k['grenzen']['pruefzeit'] ?? null; if ($z !== null) $o .= $an . '<td class="z"><strong>' . $t((int)round($z['ist'])) . '</strong></td><td class="z">' . ($z['hoechstens'] === null ? '–' : $t((int)round($z['hoechstens']))) . '</td><td class="z">' . ($z['hoechstens'] === null ? '–' : (int)round($z['ist'] / max(1, $z['hoechstens']) * 100) . "\u{A0}%") . '</td><td class="aw-b">' . ($z['hoechstens'] === null ? '' : Balken::grenze($z['ist'] / max(1, $z['hoechstens']), $z['ist'] > $z['hoechstens'])) . '</td></tr>'; }
            elseif (($z = self::werte($g, $k)) !== null) $o .= $an . '<td class="z"><strong>' . $t($z['ist']) . '</strong></td><td class="z">' . $t($z['hoechstens']) . '</td><td class="z">' . $eins($z['ist'] / max(1, $z['faelle']) * 100) . '</td><td class="aw-b">' . Balken::grenze($z['ist'] / max(1, $z['hoechstens']), $z['ist'] > $z['hoechstens'] * 0.9) . '</td></tr>';
        }
        if ($o === '') return '';
        $kopf = $fach ? ['Anzahl', 'je 100 Fälle', 'Fachgruppe'] : ($g === 'pruefzeit' ? ['Stunden', 'Grenze', 'Anteil'] : ['Anzahl', 'Höchstens', 'je 100']);
        return '<section class="card"><h2>Verlauf</h2><div class="aw-rolle"><table class="aw-aerzte aw-reihe"><thead><tr><th>Quartal</th>' . implode('', array_map(static fn(string $s): string => '<th class="z">' . $s . '</th>', $kopf)) . '<th class="aw-b"></th></tr></thead><tbody>' . $o . '</tbody></table></div></section>';
    }
}
