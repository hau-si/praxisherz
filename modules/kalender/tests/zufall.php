<?php
declare(strict_types=1);
// Zufällige Einstellungen gegen eine einfache Nachrechnung, die nichts aus Kalendertage, Zeitplan und Frei benutzt: 1. Welche Zeile gilt an welchem Tag (Quartal, Jahreswechsel, Urlaube nah beieinander, Feiertage; der
// Kalender sieht beendete Urlaube nicht mehr und muss sie sich merken)? 2. Welche Zeit ist frei und warum nicht? 3. Was geht online? Dasselbe noch einmal mit einem Arbeitsplatz und zufälligem Dienstplan. Gleiche Zahlen bei jedem Lauf; mit „php zufall.php <Anfang> <Runden>“ andere und mehr. Nur erfundene Daten.
require __DIR__ . '/hilfe.php';
require __DIR__ . '/bote.php';
use PraxisherzKalender\{Abgeben, Absagelink, Belegt, Besetzung, Dienstplan, Frei, Kalendertage, Obergrenze, Oeffnung, Online, Ressourcen, Speicher, T2medSperre, Terminarten, Termine, Zeit, Zeitplaene, Zeitplan, Zeitsperre};

$anfang = (int)($argv[1] ?? 1); $runden = (int)($argv[2] ?? 3);
const TAGE = ['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'];
$plus = static fn(string $t, int $n): string => date('Y-m-d', strtotime("$t 12:00 UTC") + $n * 86400);
$wt = static fn(string $t): int => (int)date('N', strtotime("$t 12:00 UTC"));
date_default_timezone_set('UTC');
$z = static fn(int $a, int $b): int => mt_rand($a, $b);
$eins = static fn(array $l): mixed => $l[mt_rand(0, count($l) - 1)];

// ==== 1. Welche Zeile gilt? ================================================================================================
/** Nachrechnung: alle Urlaube bekannt, Tag für Tag gezählt. $dauer je Regel: 1 bis 4 = Wochen, negativ = Praxistage. Es zählen nur Tage und Wochen, an denen offen ist; Urlaub ab sieben Tagen am Stück. */
$soll = static function (string $tag, array $dauer, array $urlaube, array $feiertage, array $tage, array $staende) use ($plus, $wt): array {
    if (in_array($tag, $tage, true)) return ['tag', $tag];
    $merk = [];
    $zu = static function (string $t) use (&$merk, $wt, $feiertage, $urlaube): bool {
        if (isset($merk[$t])) return $merk[$t];
        $o = $wt($t) > 5 || in_array($t, $feiertage, true);
        foreach ($urlaube as $u) if ($t >= $u[0] && $t <= $u[1]) $o = true;
        return $merk[$t] = $o;
    };
    /** Die Tage der Spanne ab $t in Richtung $r; $rand = letzter erlaubter Tag. Wochen ohne offenen Tag liegen darin, zählen aber nicht. */
    $spanne = static function (string $t, int $r, int $dauer, string $rand = '') use ($zu, $plus): array {
        $liste = []; $gut = 0;
        for ($i = 0; $i < 92 && $dauer; $i++, $t = $plus($t, $r)) {
            if ($rand !== '' && ($r > 0 ? $t > $rand : $t < $rand)) break;
            $liste[] = $t;
            if ($dauer < 0) { if (!$zu($t)) { $gut = count($liste); $dauer++; } }
            elseif (count($liste) % 7 === 0 && array_filter(array_slice($liste, -7), static fn(string $x): bool => !$zu($x))) { $gut = count($liste); $dauer--; }
        }
        return array_slice($liste, 0, $gut);
    };
    foreach (['nach_urlaub' => 1, 'vor_urlaub' => -1] as $regel => $r) if (isset($dauer[$regel])) foreach ($urlaube as $u) {
        for ($a = $u[0]; $zu($plus($a, -1)); ) $a = $plus($a, -1);
        for ($b = $u[1]; $zu($plus($b, 1)); ) $b = $plus($b, 1);
        if ($b >= $plus($a, 6) && in_array($tag, $spanne($plus($r > 0 ? $b : $a, $r), $r, $dauer[$regel]), true)) return [$regel];
    }
    $m = intdiv((int)substr($tag, 5, 2) - 1, 3) * 3 + 1;
    $erster = substr($tag, 0, 5) . sprintf('%02d-01', $m); $letzter = $plus(sprintf('%04d-%02d-01', (int)substr($tag, 0, 4) + ($m === 10 ? 1 : 0), $m === 10 ? 1 : $m + 3), -1);
    foreach (['quartal_anfang' => [$erster, $letzter, 1, 1], 'quartal_ende' => [$letzter, $erster, -1, 7]] as $regel => [$t, $rand, $r, $wochentag]) if (isset($dauer[$regel])) {
        while ($dauer[$regel] > 0 ? $wt($t) !== $wochentag : $zu($t) && $t !== $rand) $t = $plus($t, $r);                    // Wochen ab dem ersten Montag bzw. letzten Sonntag, Praxistage ab dem ersten
        $l = $spanne($t, $r, $dauer[$regel], $rand);
        if ($l && (in_array($tag, $l, true) || ($dauer[$regel] > 0 && ($r > 0 ? $tag < $t : $tag > $t)))) return [$regel];     // die angebrochene Woche am Rand gehört dazu
    }
    $ab = ''; foreach ($staende as $s) if ($s <= $tag && $s > $ab) $ab = $s;
    return ['normal', $ab];
};
for ($n = $anfang; $n < $anfang + $runden; $n++) {
    mt_srand($n);
    $dir = einrichten(); Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal";
    $heute = $plus('2026-10-01', $z(0, 700)); $beginn = $heute;
    $urlaube = $feiertage = [];
    for ($t = $plus($heute, $z(-5, 30)); count($urlaube) < 9; $t = $plus($ende, $eins([1, 1, 2, 4, 8, 15, 25, 50]))) $urlaube[] = [$t, $ende = $plus($t, $eins([0, 3, 4, 4, 8, 12, 15, 20]))];
    for ($i = 0; $i < 25; $i++) $feiertage[] = $plus($heute, $z(-3, 400));
    $basis = static function (string $heute) use ($dir, $urlaube, $feiertage): PraxisherzModul {
        $e = [];
        foreach ($urlaube as $i => [$von, $bis]) if ($bis >= $heute) $e[] = ['id' => "u$i", 'art' => 'urlaub', 'von' => $von, 'bis' => $bis, 'titel' => 'Praxisurlaub'];         // Beendetes lässt die Basis weg
        verbinden($dir, $e, array_map(static fn(string $t): array => ['datum' => $t, 'name' => 'Feiertag'], $feiertage));
        return modul($dir);
    };
    Zeit::$jetzt = uhr($heute, '07:00'); $k = $basis($heute);
    $wochen = [];
    foreach (['nach_urlaub', 'vor_urlaub', 'quartal_anfang', 'quartal_ende'] as $r) if ($z(0, 3)) Zeitplaene::speichern($k, 'akut', $r, ['zahl' => (string)abs($wochen[$r] = $z(0, 1) ? $z(1, 4) : -$z(1, 20)), 'einheit' => $wochen[$r] < 0 ? 'tage' : 'wochen', 'zeit' => ['mo' => '8-9']], 'x');
    Terminarten::zeitenSpeichern($k, 'akut', ['mo' => '10-11']);
    $staende = [''];
    for ($i = 0; $i < 2; $i++) Zeitplaene::speichern($k, 'akut', 'normal', ['ab' => $staende[] = $plus($heute, 20 + $i * 60 + $z(0, 40)), 'zeit' => ['mo' => '9-10']], 'x');
    $tage = [];
    for ($i = 0; $i < 6; $i++) if (Oeffnung::tag(Oeffnung::paket($k), $t = $plus($heute, $z(0, 200)))['zu'] === '' && !in_array($t, $tage, true)) Zeitplaene::speichern($k, 'akut', 'tag', ['ab' => $tage[] = $t, 'zeiten' => '8-9'], 'x');
    // Ein halbes Jahr, in Sprüngen von bis zu fünf Tagen; geprüft wird jedes Mal der ganze Monat voraus
    for (; $heute < $plus($beginn, 190); $heute = $plus($heute, $z(1, 5))) {
        Zeit::$jetzt = uhr($heute, '07:00'); $k = $basis($heute); $paket = Oeffnung::paket($k);
        if (!$z(0, 1)) Zeit::$jetzt = uhr($heute, '23:50');
        Kalendertage::merken($paket);
        // Bekannt sein kann nur, was seit dem ersten Tag im Paket stand
        $bekannt = array_values(array_filter($urlaube, static fn(array $u): bool => $u[1] >= $beginn));
        for ($i = 0; $i < 35; $i++) {
            $f = Zeitplan::fuer('akut', $t = $plus($heute, $i), $paket); $s = $soll($t, $wochen, $bekannt, $feiertage, $tage, $staende);
            check($f['regel'] === $s[0] && (!isset($s[1]) || $f['ab'] === $s[1]), "Anfang $n, am $heute für $t: gilt {$f['regel']} {$f['ab']}, nachgerechnet " . implode(' ', $s) . ' ' . json_encode([$wochen, $urlaube]));
        }
    }
}

// ==== 2. und 3. Freie Zeiten und Angebot ===================================================================================
/** Zufällige Zeiträume eines Tages, die sich nicht überschneiden: [[von, bis], …] in Minuten */
$raeume = static function (int $dauer) use ($z): array {
    $o = [];
    for ($i = $z(0, 2), $m = 420 + 5 * $z(0, 24); $i > 0; $i--, $m = $bis + 5 * $z(1, 40)) $o[] = [$m, $bis = $m + max($dauer, 5 * $z(3, 24))];
    return $o;
};
$text = static fn(array $r): string => implode(', ', array_map(static fn(array $x): string => Zeit::uhr($x[0]) . '-' . Zeit::uhr($x[1]), $r));
foreach ([false, true] as $mitPlan) for ($n = $anfang; $n < $anfang + $runden; $n++) {
    mt_srand(($mitPlan ? 5000 : 1000) + $n);
    $dir = einrichten(); mkdir("$dir/homepage", 0770); mkdir("$dir/personal"); Speicher::zuruecksetzen(); Speicher::$data = "$dir/daten"; Besetzung::$ordner = "$dir/personal"; Online::$austausch = "$dir/homepage";
    $wp = ['folge' => 0, 'angebot' => [], 'buchungen' => [], 'zeit' => 0];
    $heute = $plus('2027-01-04', $z(0, 300)); Zeit::$jetzt = uhr($heute, '06:00');
    $urlaub = [$u = $plus($heute, $z(1, 9)), $plus($u, 4)]; $feiertag = $plus($heute, $z(1, 12)); $halb = $plus($heute, $z(1, 12));
    verbinden($dir, [['id' => 'u1', 'art' => 'urlaub', 'von' => $urlaub[0], 'bis' => $urlaub[1], 'titel' => 'Urlaub'], ['id' => 'h1', 'art' => 'fortbildung', 'von' => $halb, 'bis' => $halb, 'stunden' => ['09:00-10:00'], 'titel' => 'Fortbildung']], [['datum' => $feiertag, 'name' => 'Feiertag']],
        ['texte' => ['rueck' => 10, 'praxis' => ['name' => 'Praxis Dr. Beispiel', 'telefon' => '030 23125100']]]);
    $k = modul($dir); $paket = Oeffnung::paket($k); Absagelink::setzen(true); Kalendertage::merken($paket);
    Ressourcen::speichern(1, ['name' => 'Dr. Beispiel', 'spuren' => '1', 'login' => 'beispiel'], ['beispiel', 'carla']);
    $leute = [1, Ressourcen::speichern(0, ['name' => 'MFA', 'art' => 'person', 'spuren' => '1', 'login' => 'carla'], ['beispiel', 'carla'])];
    // Mit Dienstplan: ein Arbeitsplatz mit ein bis drei Plätzen; je Woche ein Plan oder keiner, je Tag Dienste mit Lücken. null = keine Angabe
    $labor = $mitPlan ? Ressourcen::arbeitsplatz(3, 'Labor') : 0; $stuehle = $mitPlan ? $z(1, 3) : 0; $plan = [];
    if ($mitPlan) Ressourcen::speichern($labor, ['spuren' => (string)$stuehle]);
    $dienste = static function (int $chance) use ($z): array { $o = []; for ($m = 420 + $z(0, 60), $i = $z(0, $chance); $i > 0; $i--, $m = $bis + $z(0, 1) * $z(3, 40)) $o[] = [$m, $bis = $m + $z(20, 260), $z(1, 3)]; return $o; };
    $planSchreiben = static function () use (&$plan, $dir, $plus, $wt): void {
        $h = Zeit::heute(); $wochen = $muster = $tage = [];
        foreach ($plan as $t => $l) if ($l !== null && $t >= $plus($h, 1 - $wt($h))) { $wochen[$plus($t, 1 - $wt($t))] = 'plan'; if ($t >= $h && $l) { $tage[$t] = count($muster); $muster[] = (object)[3 => $l]; } }
        file_put_contents("$dir/personal/dienste.json", json_encode(['format' => 1, 'von' => $h, 'bis' => $plus($h, 400), 'standard' => false, 'wochen' => (object)$wochen, 'muster' => $muster, 'tage' => (object)$tage]));
    };
    if ($mitPlan) { for ($t = $plus($heute, 1 - $wt($heute)), $i = 0; $i < 9; $i++) for ($ja = $z(0, 5) > 0, $j = 0; $j < 7; $j++, $t = $plus($t, 1)) $plan[$t] = $ja ? $dienste(3) : null; $planSchreiben(); }
    /** Eingeteilte in den fünf Minuten ab $m, minutenweise nachgesehen */
    $eingeteilt = static function (string $tag, int $m) use (&$plan): int {
        if (($plan[$tag] ?? null) === null) return 99;
        $je = []; for ($i = $m; $i < $m + 5; $i++) { $x = 0; foreach ($plan[$tag] as [$von, $bis, $zahl]) if ($i >= $von && $i < $bis) $x = $zahl; $je[] = $x; }
        return min($je);
    };
    $arten = [];
    foreach (['akut', Terminarten::speichern($k, '', ['name' => 'Blutabnahme', 'dauer' => 10])] as $i => $art) {
        $a = ['dauer' => 5 * $z(1, 4), 'puffer_vor' => 5 * $z(0, 1) * $z(0, 1), 'puffer_nach' => 5 * $z(0, 1) * $z(0, 1), 'luft' => $eins([0, 0, 3, 4, 5]), 'wer' => $eins([[1], $leute, $leute]), 'bleibt' => $eins([100, 50, 0]), 'tag' => $eins([null, 2, 4]), 'woche' => $eins([null, 4, 9]), 'je' => $eins([null, null, 2, 5]), 'gibt' => null];
        Terminarten::speichern($k, $art, ['dauer' => (string)$a['dauer'], 'puffer_vor' => (string)$a['puffer_vor'], 'puffer_nach' => (string)$a['puffer_nach']]);
        if (!$z(0, 2)) Terminarten::speichern($k, $art, ['takt' => (string)$eins([5, 10, 30])]);          // auch öfter, als ein Termin dauert
        $a['takt'] = (int)Terminarten::eine($art)['takt']; $a['schritt'] = (int)ceil(($a['puffer_vor'] + $a['dauer'] + $a['puffer_nach']) / $a['takt']) * $a['takt'];
        Speicher::tun('UPDATE terminarten SET luft = CAST(? AS INTEGER) WHERE kennung = ?', [$a['luft'], $art]);
        $a['platz'] = $mitPlan && $z(0, 4) > 0; if ($a['platz'] && $z(0, 1)) $a['wer'] = [];
        Ressourcen::bedarfSpeichern($k, $art, $a['wer'], [], false, $a['platz'] ? $labor : 0); Besetzung::speichern($art, (string)$a['bleibt']); Obergrenze::speichern($art, ['max_tag' => (string)$a['tag'], 'max_woche' => (string)$a['woche']]);
        foreach (['normal', 'nach_urlaub', 'quartal_ende'] as $regel) {
            $w = []; foreach (TAGE as $t) $w[$t] = $t === 'so' ? [] : $raeume($a['dauer']);
            if ($regel !== 'normal' && !$z(0, 2)) continue;
            $a['zeiten'][$regel] = $w;
            Zeitplaene::speichern($k, $art, $regel, ['zahl' => '1', 'zeit' => array_map($text, $w)], 'x', 0, $a['je']);
        }
        $arten[$art] = $a;
    }
    // Freie Zeiten abgeben, wenn beide dieselbe Person brauchen
    if (array_intersect(...array_column($arten, 'wer')) || array_column($arten, 'wer') === [[], []]) foreach ([array_keys($arten), array_reverse(array_keys($arten))] as [$von, $an]) if ($z(0, 1)) Abgeben::speichern($von, ['reserve_tage' => (string)($arten[$von]['gibt'] = $eins([0, 1, 3, 10])), 'an' => [$an]]);
    $standSchon = []; $sperren = []; $zuTage = []; $knapp = []; $personal = []; $anteil = $eins([33, 50, 67]); $vorlauf = $eins([15, 60]);
    /** Luft ist jede (luft + 1)-te überschneidungsfreie Zeit des Zeitraums und alles, was in sie hineinreicht */
    $luftBei = static function (array $a, int $von, int $bis, int $m): bool {
        if ($a['luft']) for ($x = $von + $a['luft'] * $a['schritt']; $x + $a['dauer'] <= $bis; $x += ($a['luft'] + 1) * $a['schritt']) if ($m < $x + $a['dauer'] && $m + $a['dauer'] > $x) return true;
        return false;
    };
    /** Nachrechnung: [Beginn (Minuten) => [Grund, geht verteilt online]] */
    $rechne = static function (string $art, string $tag) use (&$arten, &$sperren, &$zuTage, &$knapp, &$personal, &$anteil, $leute, $labor, $stuehle, $eingeteilt, $urlaub, $feiertag, $halb, $feiertage, $soll, $wt, $plus, $luftBei): array {
        $a = $arten[$art];
        $gueltig = static function (array $a) use ($tag, $soll, $urlaub, $feiertag, $wt): array {
            $regel = $soll($tag, array_fill_keys(array_diff(array_keys($a['zeiten']), ['normal', 'tag']), 1), [$urlaub], [$feiertag], array_keys($a['zeiten']['tag'] ?? []), [''])[0];
            return $regel === 'tag' ? [$regel, $r = $a['zeiten']['tag'][$tag], (bool)$r] : [$regel, $a['zeiten'][$regel][TAGE[$wt($tag) - 1]], (bool)array_filter($a['zeiten'][$regel])];
        };
        [$regel, $zeiten, $ueberhaupt] = $gueltig($a);
        $stuecke = array_map(static fn(array $x): array => [$x[0], $x[1], $a['wer'], '', []], $zeiten);
        // Abgegebene Zeiten der anderen Terminart ab dem x-ten Praxistag vorher, ohne die eigenen; nicht, wenn hier ausdrücklich „keine Termine“ steht
        foreach ($arten as $von => $g) if ($von !== $art && $g['gibt'] !== null && (($wer = array_values(array_intersect($a['wer'], $g['wer']))) || (!$a['wer'] && !$g['wer'])) && ($ueberhaupt || $regel === 'normal')) {
            for ($ab = $tag, $x = $g['gibt']; $x > 0; ) { $ab = $plus($ab, -1); if ($wt($ab) < 6 && $ab !== $feiertag && ($ab < $urlaub[0] || $ab > $urlaub[1])) $x--; }
            if ($ab > Zeit::heute()) continue;
            [$rg, $zg] = $gueltig($g); $bg = isset($knapp[$tag]) && $rg !== 'tag' ? $g['bleibt'] : 100;
            foreach ($zg as [$x, $y]) {
                $halten = [];
                for ($m = $x; $m + $g['dauer'] <= $y; $m += $g['takt']) { $j = intdiv($m - $x, $g['schritt']); if ($bg === 0 || ($bg === 50 && $j % 2)) $halten[] = [$m, $m + $g['dauer'], 'knapp']; elseif ($luftBei($g, $x, $y, $m)) $halten[] = [$m, $m + $g['dauer'], 'luft']; }
                // Übrig bleibt, was keine eigene Zeit ist: minutenweise nachgesehen
                for ($m = $x, $beginn = null; $m <= $y; $m++) { $frei = $m < $y && !array_filter($zeiten, static fn(array $e): bool => $m >= $e[0] && $m < $e[1]); if ($frei && $beginn === null) $beginn = $m; if (!$frei && $beginn !== null) { $stuecke[] = [$beginn, $m, $wer, $von, $halten]; $beginn = null; } }
            }
        }
        $zaehlt = static fn(array $x): bool => $x['terminart'] === $art && !in_array($x['stand'], ['abgesagt', 'verlegt'], true);
        $mo = $plus($tag, 1 - $wt($tag)); $so = $plus($mo, 6);
        $alle = array_filter(Speicher::zeilen('SELECT * FROM termine'), $zaehlt); $draussen = Speicher::zeilen("SELECT * FROM online WHERE stand IN ('angeboten', 'wird_geholt')");
        $je = static fn(callable $w): int => count(array_filter($alle, $w)) + ($art === 'akut' ? count(array_filter($draussen, $w)) : 0);
        $voll = ($a['tag'] !== null && $je(static fn(array $x): bool => $x['tag'] === $tag) >= $a['tag']) || ($a['woche'] !== null && $je(static fn(array $x): bool => $x['tag'] >= $mo && $x['tag'] <= $so) >= $a['woche']);
        // Wer ist wann belegt? Aus den Terminen selbst, samt Zeit davor und danach
        $belegt = $stuhl = [];
        foreach (Speicher::zeilen('SELECT ressource, spur, zelle, termin FROM zellen') as $c) if ((int)$c['ressource'] === $labor) $stuhl[(int)$c['zelle']][(int)$c['spur']] = $c['termin'] !== null; else $belegt[$c['ressource']][(int)$c['zelle']] = $c['termin'] !== null;
        $o = [];
        foreach ($stuecke as [$von, $bis, $wer, $quelle, $halten]) {
            $drin = static fn(array $x): bool => (int)$x['beginn'] >= Zeit::punkt($tag, $von) && (int)$x['beginn'] < Zeit::punkt($tag, $bis) && !($x['eingeschoben'] ?? 0);
            $raumVoll = $quelle === '' && $a['je'] !== null && $je($drin) >= $a['je'];
            $nr = 0;
            for ($m = $von; $m + $a['dauer'] <= $bis; $m += $a['takt']) {
                $ende = $m + $a['dauer']; $punkt = (int)Zeit::punkt($tag, $m);
                // Gestrichen bei „jede zweite“: 2., 4., 6. …
                $luft = $luftBei($a, $von, $bis, $m); $gestrichen = false; $bleibt = isset($knapp[$tag]) && $regel !== 'tag' ? $a['bleibt'] : 100;
                for ($j = 0, $x = $von; $x < $bis; $j++, $x += $a['schritt']) {
                    if ($bleibt === 0 || ($bleibt === 50 && $j % 2 && $m >= $x && $m < $x + $a['schritt'])) $gestrichen = true;
                }
                $da = array_filter($wer, static fn(int $p): bool => match ($personal[$p][$tag] ?? '') { 'ganz' => false, 'vm' => $m >= 720, 'nm' => $ende <= 720, default => true });
                $trifft = static fn(int $p): bool => (bool)array_filter($sperren, static fn(array $s): bool => $s['tag'] === $tag && in_array($s['person'], [0, $p], true) && $m < $s['bis'] && $ende > $s['von']);
                $offen = array_filter($da, static fn(int $p): bool => !$trifft($p)); $gesperrt = $a['wer'] ? !$offen : $trifft(0); $wahl = $offen ?: $da;
                $frei = static function (int $p, bool $mitOnline) use ($belegt, $punkt, $a): bool { for ($c = $punkt - 60 * $a['puffer_vor']; $c < $punkt + 60 * ($a['dauer'] + $a['puffer_nach']); $c += 300) if (isset($belegt[$p][$c / 300]) && ($mitOnline || $belegt[$p][$c / 300])) return false; return true; };
                // Am Arbeitsplatz: ein Stuhl ist die ganze Zeit frei, und es sind mehr Personen eingeteilt, als dort schon Termine laufen; für die Zeit davor und danach genügt, dass dort sonst nichts ist
                $dort = static function (bool $mitOnline) use ($stuhl, $stuehle, $eingeteilt, $tag, $m, $punkt, $a): bool {
                    if (!$a['platz']) return true;
                    $stuehleFrei = range(0, $stuehle - 1);
                    for ($x = -$a['puffer_vor']; $x < $a['dauer'] + $a['puffer_nach']; $x += 5) {
                        $weg = array_filter($stuhl[($punkt + 60 * $x) / 300] ?? [], static fn(bool $termin): bool => $termin || $mitOnline); $stuehleFrei = array_diff($stuehleFrei, array_keys($weg));
                        $kann = $eingeteilt($tag, $m + $x); if (count($weg) >= ($x >= 0 && $x < $a['dauer'] ? $kann : max(1, $kann))) return false;
                    }
                    return (bool)$stuehleFrei;
                };
                $person = static fn(bool $mitOnline): bool => !$a['wer'] || array_filter($wahl, static fn(int $p): bool => $frei($p, $mitOnline));
                $geht = $person(true) && $dort(true); $online = !$geht && $person(false) && $dort(false);
                $leer = $a['platz'] && min(array_map(static fn(int $x): int => $eingeteilt($tag, $x), range($m, $ende - 5, 5))) === 0;
                $grund = match (true) {
                    $tag >= $urlaub[0] && $tag <= $urlaub[1] => 'zu', $tag === $feiertag => 'zu', $tag === $halb && $m < 600 && $ende > 540 => 'zu', $a['wer'] && !$da => 'weg', $leer => 'platz', !$geht && !$online => 'belegt', $punkt + 60 * $a['dauer'] <= Zeit::jetzt() => 'vorbei',
                    isset($zuTage[$tag]) => 'tag', $gesperrt => 'gesperrt', (bool)$online => 'online', $gestrichen => 'knapp', $raumVoll || $voll => 'voll', $luft => 'luft', default => 'frei' };
                // Was die andere Terminart selbst frei hält, bleibt es auch hier
                foreach ($halten as [$x, $y, $was]) if ($m < $y && $ende > $x && ($grund === 'frei' || $grund === 'luft' || $grund === 'voll')) $grund = $was === 'knapp' ? 'knapp' : ($grund === 'frei' ? 'luft' : $grund);
                // Verteilung: nur überschneidungsfreie Zeiten, die weder Luft noch gestrichen sind, werden gezählt; die erste bleibt beim Team
                $verteilt = false;
                if (($m - $von) % $a['schritt'] === 0 && !$luft && !$gestrichen) { $verteilt = match ($anteil) { 33 => $nr % 3 === 2, 50 => $nr % 2 === 1, 67 => $nr % 3 > 0 }; $nr++; }
                $o[$m] = ['grund' => $grund, 'verteilt' => $verteilt, 'raum' => $von, 'ende' => $ende, 'quelle' => $quelle ?: $art];
            }
        }
        ksort($o);
        return $o;
    };
    $kurz = static fn(string $g): string => match (true) { in_array($g, ['Urlaub', 'Feiertag', 'Fortbildung'], true) => 'zu', str_ends_with($g, 'nicht da') => 'weg', $g === 'Labor nicht besetzt' => 'platz', $g === 'Tag gesperrt' || $g === \PraxisherzKalender\Tagessperre::GRUND => 'tag', str_starts_with($g, 'gesperrt') => 'gesperrt', $g === '' => 'frei',
        $g === Frei::ONLINE => 'online', $g === Frei::KNAPP => 'knapp', $g === Frei::VOLL => 'voll', $g === Frei::LUFT => 'luft', default => $g };
    $vergleich = static function (string $wo) use (&$arten, $rechne, $kurz, &$paket, $plus, $n): void {
        foreach (array_keys($arten) as $art) for ($i = 0, $h = Zeit::heute(); $i < 16; $i++) {
            $tag = $plus($h, $i); $ist = [];
            foreach (Frei::tag($art, $tag, $paket)['plaetze'] as $p) $ist[Zeit::minuteVon($p['beginn'])] = $kurz($p['grund']);
            $soll = array_map(static fn(array $x): string => $x['grund'], $rechne($art, $tag));
            check($ist === $soll, "Anfang $n, $wo, $art am $tag: " . json_encode(['Unterschied' => array_diff_assoc($ist, $soll) + array_diff_assoc($soll, $ist), 'gerechnet' => $ist, 'nachgerechnet' => $soll, 'art' => $arten[$art]], JSON_UNESCAPED_UNICODE));
        }
    };
    // Was steht auf der Homepage? Nichts Falsches, nie zu viel; ohne Grenzen genau das Verteilte
    $aussen = static function (string $wo) use (&$arten, $rechne, &$anteil, &$vorlauf, &$paket, $plus, $wt, $n, &$standSchon): void {
        $a = $arten['akut']; $je = [];
        // Neu geht nur Bestätigtes hinaus; was schon draußen steht, bleibt auch, wenn die Bestätigung mit der gewöhnlichen Woche wegfiel
        $gilt = static fn(string $tag, int $x, string $quelle): bool => isset($standSchon[$tag][$x]) || T2medSperre::gilt($quelle, $tag, $x, $x + $a['dauer'], $paket);
        foreach (soll()['angebot'] ?? [] as $x) $je[Zeit::tagVon($x['beginn'])][] = Zeit::minuteVon($x['beginn']);
        $gebucht = static fn(string $von, string $bis): int => Speicher::zahl("SELECT COUNT(*) FROM termine WHERE terminart = 'akut' AND quelle = 'homepage' AND stand NOT IN ('abgesagt', 'verlegt') AND tag BETWEEN ? AND ?", [$von, $bis]);
        $woche = [];
        for ($i = 0, $h = Zeit::heute(); $i <= 14; $i++) {
            $tag = $plus($h, $i); $da = $je[$tag] ?? []; $r = $rechne('akut', $tag); $m = "Anfang $n, $wo, online am $tag: " . json_encode([$da, $r, $a]);
            foreach ($da as $x) check(isset($r[$x]) && $r[$x]['verteilt'] && in_array($r[$x]['grund'], ['online', 'frei', 'voll'], true) && $gilt($tag, $x, $r[$x]['quelle']) && Zeit::punkt($tag, $x) - 60 * $vorlauf > Zeit::jetzt(), Zeit::uhr($x) . " $m");
            for ($x = 1; $x < count($da); $x++) check($da[$x] - $da[$x - 1] >= $a['schritt'], "überschneidet sich: $m");
            $woche[$plus($tag, 1 - $wt($tag))][] = [$tag, count($da)];
            if ($a['tag'] !== null) check(count($da) + $gebucht($tag, $tag) <= max(intdiv($a['tag'] * $anteil, 100), $gebucht($tag, $tag)), "mehr als der Anteil der Höchstzahl: $m");
            if ($a['je'] !== null) foreach (array_unique(array_column(array_filter($r, static fn(array $x): bool => $x['quelle'] === 'akut'), 'raum')) as $raum) check(count(array_filter($da, static fn(int $x): bool => $r[$x]['raum'] === $raum)) <= intdiv($a['je'] * $anteil, 100), "mehr als der Anteil je Zeitraum: $m");
            if ($a['tag'] === null && $a['woche'] === null && $a['je'] === null && $i > 0) {
                $sollen = array_keys(array_filter($r, static fn(array $x, int $x0): bool => $x['verteilt'] && in_array($x['grund'], ['online', 'frei'], true) && $gilt($tag, $x0, $x['quelle']) && Zeit::punkt($tag, $x0) - 60 * $vorlauf > Zeit::jetzt(), ARRAY_FILTER_USE_BOTH));
                check($da === $sollen, 'es fehlt ' . json_encode(array_values(array_diff($sollen, $da))) . " $m");
            }
        }
        if ($a['woche'] !== null) foreach ($woche as $mo => $l) check(array_sum(array_column($l, 1)) + $gebucht($mo, $plus($mo, 6)) <= max(intdiv($a['woche'] * $anteil, 100), $gebucht($mo, $plus($mo, 6))), "Anfang $n, $wo: mehr als der Anteil der Woche ab $mo " . json_encode($l));
        $standSchon = array_map(array_flip(...), $je);
    };
    T2medSperre::bestaetigen('akut', 'x', $paket); Zeit::$jetzt = uhr($heute, '06:00');
    $vergleich('Beginn');
    $an = Zeitplan::hatZeiten('akut');
    if ($an) Online::speichern($k, 'akut', ['online' => '1', 'vorlauf_tage' => '14', 'vorlauf_min' => (string)$vorlauf, 'homepage_anteil' => (string)$anteil, 'freigabe' => 'sofort', 'gesperrt' => '1', 'woerter' => '1'], 'x');
    $wer = 0;
    // Je Schritt vier Änderungen, meist an wenigen Tagen mit Zeiten: Dort treffen sich Höchstzahl, Pausen, Sperren, Unterbesetzung und Fehlende
    for ($i = 0; $i < 10; $i++) {
      for ($schritt = 0, $namen = []; $schritt < 4; $schritt++) {
        $tag = $plus(Zeit::heute(), $z(0, 12)); $art = $z(0, 2) ? 'akut' : $eins(array_keys($arten));
        if ($z(0, 3)) $tag = Frei::naechste('akut', $paket, 40, '')[$z(0, 39)]['tag'] ?? $tag;
        $vorher = Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand IN ('gebucht', 'vorgemerkt')"); $erwartet = 0;
        $was = $eins(['vergeben', 'vergeben', 'vergeben', 'absagen', 'sperren', 'freigeben', 'tag', 'knapp', 'personal', 'eigene', 'woche', 'bestaetigen', 'online', 'online', 'morgen', 'grenze', 'grenze', 'luft', ...($mitPlan ? ['dienst', 'dienst', 'dienst', 'dienst', 'platz'] : [])]);
        switch ($was) {
            case 'vergeben': foreach (range(1, 4) as $_) if ($p = Frei::tag($art, $tag, $paket)['plaetze']) try { Termine::vergeben($k, ['patient' => ['nachname' => 'Beispiel' . ++$wer], 'terminart' => $art, 'tag' => $tag, 'uhr' => $eins($p)['uhr'], 'schon' => 1, 'mehr' => $z(0, 1)], 'x'); $erwartet++; } catch (Belegt) {} break;
            case 'absagen': if ($l = Speicher::zeilen("SELECT id FROM termine WHERE stand = 'gebucht' AND beginn > ?", [Zeit::jetzt()])) { Termine::absagen($k, (int)$eins($l)['id'], 'x'); $erwartet = -1; } break;
            case 'sperren': $von = 420 + 15 * $z(0, 20); $s = ['tag' => $tag, 'von' => $von, 'bis' => $von + 15 * $z(1, 8), 'person' => $eins([0, ...$leute])];
                try { $id = Zeitsperre::setzen(['tag' => $tag, 'von' => Zeit::uhr($s['von']), 'bis' => Zeit::uhr($s['bis']), 'fuer' => (string)$s['person']], 'x', $paket); if ($id['neu']) $sperren[$id['id']] = $s; } catch (InvalidArgumentException) {} break;
            case 'freigeben': if ($sperren) { Zeitsperre::freigeben($id = array_key_first($sperren)); unset($sperren[$id]); } break;
            case 'tag': \PraxisherzKalender\Tagessperre::setzen($tag, $w = !isset($zuTage[$tag]), 'x'); if ($w) $zuTage[$tag] = true; else unset($zuTage[$tag]); break;
            case 'knapp': Besetzung::setzen($tag, isset($knapp[$tag]) ? 'normal' : 'knapp', 'x'); if (isset($knapp[$tag])) unset($knapp[$tag]); else $knapp[$tag] = true; break;
            case 'personal': $p = $eins($leute); $personal[$p][$tag] = $eins(['ganz', 'vm', 'nm']);
                file_put_contents("$dir/personal/besetzung.json", json_encode(['format' => 1, 'von' => Zeit::heute(), 'bis' => $plus(Zeit::heute(), 60), 'mindest' => true, 'knapp' => [], 'weg' => ['beispiel' => (object)($personal[1] ?? []), 'carla' => (object)($personal[$leute[1]] ?? [])]])); break;
            case 'eigene': if (Oeffnung::tag($paket, $tag)['zu'] === '') { $arten[$art]['zeiten']['tag'][$tag] = $r = $z(0, 2) ? $raeume($arten[$art]['dauer']) : []; Zeitplaene::speichern($k, $art, 'tag', ['ab' => $tag, 'zeiten' => $text($r)], 'x', 0, $arten[$art]['je']); } break;
            case 'woche': $w = $arten[$art]['zeiten']['normal']; $w[$eins(array_slice(TAGE, 0, 5))] = $raeume($arten[$art]['dauer']); $arten[$art]['zeiten']['normal'] = $w; Zeitplaene::speichern($k, $art, 'normal', ['zeit' => array_map($text, $w)], 'x', 0, $arten[$art]['je']); break;
            case 'grenze': $arten[$art]['tag'] = $eins([null, 2, 4, 7]); $arten[$art]['woche'] = $eins([null, 3, 6, 9, 14]); Obergrenze::speichern($art, ['max_tag' => (string)$arten[$art]['tag'], 'max_woche' => (string)$arten[$art]['woche']]); break;
            case 'luft': Speicher::tun('UPDATE terminarten SET luft = CAST(? AS INTEGER) WHERE kennung = ?', [$arten[$art]['luft'] = $eins([0, 3, 4]), $art]); break;
            case 'bestaetigen': T2medSperre::bestaetigen('', 'x', $paket); check(T2medSperre::offen($paket) === [], "Anfang $n: nach dem Klick noch offen " . T2medSperre::hinweis($paket)); break;
            case 'online': $l = array_values($wp['angebot'] ?? []); if ($l) { $x = $eins($l); if ($x['beginn'] - 60 * $vorlauf > Zeit::jetzt()) { bucht(Zeit::uhrVon($x['beginn']), [], Zeit::tagVon($x['beginn'])); Online::schritt($k); $erwartet = 1; } } break;
            case 'morgen': Zeit::$jetzt = uhr($plus(Zeit::heute(), 1), $eins(['00:01', '08:07', '11:58'])); if ($mitPlan) $planSchreiben(); break;
            case 'dienst': if (($plan[$tag] ?? null) !== null) { $plan[$tag] = $dienste(4); $planSchreiben(); } break;
            case 'platz': if ($arten[$b = (string)array_key_last($arten)]['wer'] && $arten[$b]['gibt'] === null && $arten['akut']['gibt'] === null) { $arten[$b]['platz'] = !$arten[$b]['platz']; Ressourcen::bedarfSpeichern($k, $b, $arten[$b]['wer'], [], false, $arten[$b]['platz'] ? $labor : 0); } break;
        }
        check(Speicher::zahl("SELECT COUNT(*) FROM termine WHERE stand IN ('gebucht', 'vorgemerkt')") === $vorher + $erwartet, "Anfang $n, Schritt $i $was: vergebene Termine bleiben"); $namen[] = $was;
        if ($an && $was === 'morgen') melden();
      }
        $was = implode(' ', $namen); $vergleich("Schritt $i $was, sofort");
        if ($an) { Online::schritt($k); for ($j = 0; $j < 3; $j++) { Zeit::$jetzt += 601; bote(); Online::schritt($k); } bote(); }
        $vergleich("Schritt $i $was"); if ($an) $aussen("Schritt $i $was");
        // Wer am Arbeitsplatz zu viel ist: Ohne sie passt es überall, mit jedem einzelnen von ihnen nicht
        $dort = array_keys(array_filter($arten, static fn(array $a): bool => $a['platz']));
        if ($dort) for ($j = 0; $j < 16; $j++) if (($plan[$tag = $plus(Zeit::heute(), $j)] ?? null) !== null) {
            $viel = Dienstplan::ueber(3, $stuehle, $dort, $tag); $je = []; $passt = static fn(int $c, int $x): bool => $x <= min($stuehle, $eingeteilt($tag, $c));
            $l = array_filter(Speicher::zeilen("SELECT * FROM termine WHERE tag = ? AND stand IN ('gebucht', 'vorgemerkt')", [$tag]), static fn(array $t): bool => in_array($t['terminart'], $dort, true));
            $minuten = static fn(array $t): array => range($b = Zeit::minuteVon((int)$t['beginn']), $b + ((int)$t['ende'] - (int)$t['beginn']) / 60 - 5, 5);
            foreach ($l as $t) if (!isset($viel[$t['id']]) && !$t['eingeschoben']) foreach ($minuten($t) as $c) $je[$c] = ($je[$c] ?? 0) + 1;
            foreach ($je as $c => $x) check($passt($c, $x), "Anfang $n, Schritt $i $was: am $tag um $c zu viele, nicht gemeldet");
            foreach ($l as $t) if (isset($viel[$t['id']]) && !$t['eingeschoben']) check((bool)array_filter($minuten($t), static fn(int $c): bool => !$passt($c, ($je[$c] ?? 0) + 1)), "Anfang $n, Schritt $i $was: Termin {$t['id']} am $tag passt doch");
        }
    }
}
echo "Kalender: Zufall in Ordnung ($runden Runden).\n";
