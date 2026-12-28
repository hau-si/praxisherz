<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Hinweise der Startseite, nur aus den Zahlen: starke Änderung, verschwunden, neu, Verhältnis zweier verwandter Ziffern (nur als Frage). Keine Aussage über Medizin oder Abrechnungsregeln,
 * keine Euro-Beträge, kein Grund: Den zeigt die Zahl nicht.
 */
final class Regeln {
    private const PAUSCHALEN_MEHR = 0.02, PAUSCHALEN_WENIGER = 0.05;

    /** @return list<array{kennung:string, gut:bool, marke:string, titel:string, zeile:string, kopf:string, saetze:list<string>, zeilen:list<array<string,mixed>>, gewicht:array{0:int,1:int}}> wichtigste zuerst */
    public static function fuer(Vergleich $w): array {
        $aus = []; $g = $w->gruppen;
        $dazu = static function (string $art, bool $gut, string $marke, string $titel, string $zeile, string $kopf, array $saetze, array $zeilen, array $gewicht) use (&$aus, $w): void {
            $vor = implode(',', array_map(static fn(array $z): string => implode('|', [$z['b'], $z['v'], $z['z'], $z['a'], $z['jetzt'], (string)$z['vor']]), $zeilen)) ?: $kopf . $zeile;
            $aus[] = ['kennung' => substr(hash('sha256', $art . "\n" . $w->quartal . "\n" . implode(',', $w->vorquartale()) . "\n" . $vor), 0, 24), 'gut' => $gut, 'marke' => $marke, 'titel' => $titel, 'zeile' => $zeile, 'kopf' => $kopf, 'saetze' => array_values(array_filter($saetze)), 'zeilen' => $zeilen, 'gewicht' => $gewicht];
        };
        $wann = static fn(array $z): string => Quartal::name((string)$w->bereiche[$z['b']]['vor']['quartal']);
        $wo = static fn(array $z): string => $z['b'] === 'hzv' ? 'HZV ' . $g->vertrag($z['v']) : ($z['b'] === 'goae' ? 'Privat, ' . $z['a'] : 'EBM');
        $statt = static fn(array $z): string => $z['laufend'] ? Zahl::tausend($z['jetzt']) . ' bisher, ' . Zahl::tausend((int)$z['vor']) . ' im ganzen ' . $wann($z) : Zahl::tausend($z['jetzt']) . ' statt ' . Zahl::tausend((int)$z['vor']);

        // Versichertenpauschalen zusammen: Sie wandern von selbst zwischen den Altersgruppen, einzeln sagen sie nichts
        $p = array_values(array_filter($w->zeilen, static fn(array $z): bool => $z['b'] === 'ebm' && $z['bezug']));
        $x = $w->bezug["ebm\t"] ?? null;
        if ($x !== null && ($x['vor'] ?? 0) > 0 && !$w->bereiche['ebm']['laufend'] && abs($x['jetzt'] - $x['vor']) >= Vergleich::DIFFERENZ) {
            $r = $x['jetzt'] / $x['vor'] - 1;
            if ($r >= self::PAUSCHALEN_MEHR || $r <= -self::PAUSCHALEN_WENIGER) $dazu('pauschalen', $r > 0, $r > 0 ? 'mehr' : 'prüfen', ($r > 0 ? 'Mehr' : 'Weniger') . ' Versichertenpauschalen', Zahl::tausend($x['jetzt']) . ' statt ' . Zahl::tausend($x['vor']), 'Versichertenpauschalen (' . $p[0]['z'] . (count($p) > 1 ? '–' . end($p)['z'] : '') . ')',
                ['Im ' . Quartal::name($w->quartal) . ' stehen ' . Zahl::tausend($x['jetzt']) . ' Versichertenpauschalen in der Statistik, im ' . $wann($p[0]) . ' waren es ' . Zahl::tausend($x['vor']) . '.', 'Alle Altersgruppen zusammen.'], $p, [PHP_INT_MAX, 0]);
        }

        // Ganzer Vertrag bzw. ganze Abrechnungsart verschwunden oder neu: ein Hinweis statt vieler
        $ganz = [];
        foreach (['hzv' => 'v', 'goae' => 'a'] as $b => $feld) {
            if (($w->bereiche[$b]['vor'] ?? null) === null) continue;
            $je = [];
            foreach ($w->zeilen as $z) if ($z['b'] === $b) $je[$z[$feld]][] = $z;
            foreach ($je as $name => $zeilen) {
                [$n, $v] = [array_sum(array_column($zeilen, 'jetzt')), array_sum(array_column($zeilen, 'vor'))];
                if (($n > 0 && $v > 0) || max($n, $v) < Einst::mindest() || ($n === 0 && $zeilen[0]['laufend'])) continue;
                $ganz["$b\t$name"] = true;
                $name = (string)$name; $anzeige = $b === 'hzv' ? $g->vertrag($name) : $name; $was = $b === 'hzv' ? 'Vertrag' : 'Abrechnungsart';
                $verwandt = $b === 'hzv' ? array_values(array_filter(array_map('strval', array_keys($je)), static fn(string $o): bool => $o !== $name && Gruppen::stamm($o) === Gruppen::stamm($name))) : [];
                $dazu('ganz', false, $n > 0 ? 'neu' : 'prüfen', ($b === 'hzv' ? 'HZV ' : 'Privat: ') . $anzeige . ($n > 0 ? ' ist neu' : ' kommt nicht mehr vor'), $n > 0 ? Zahl::tausend($n) . ' Einträge' : 'im ' . $wann($zeilen[0]) . ' ' . Zahl::tausend($v) . ' Einträge', ($b === 'hzv' ? 'HZV ' : 'Privat: ') . $anzeige,
                    [$n > 0 ? $was . ' „' . $name . '“ steht zum ersten Mal in dieser Gegenüberstellung: ' . Zahl::tausend($n) . ' Einträge. Im ' . $wann($zeilen[0]) . ' gab es keine.' : $was . ' „' . $name . '“ stand im ' . $wann($zeilen[0]) . ' mit ' . Zahl::tausend($v) . ' Einträgen in der Statistik, jetzt mit keinem.',
                        $verwandt ? 'Es gibt auch „' . $verwandt[0] . '“. Vielleicht hat nur die Fassung des Vertrags gewechselt.' : ''], [], [0, max($n, $v)]);
            }
        }

        $gezeigt = [];
        foreach ($w->zeilen as $z) {
            if ($z['stark'] === '' || $g->still($z['gruppe']) || isset($ganz[$z['b'] . "\t" . ($z['b'] === 'hzv' ? $z['v'] : $z['a'])])) continue;
            // Dieselbe HZV-Ziffer nur anders geschrieben (1410 und 01410): ein Hinweis, der es sagt
            $anders = null;
            if ($z['b'] === 'hzv' && in_array($z['stark'], ['neu', 'weg'], true)) foreach ($w->zeilen as $o) if ($o['b'] === 'hzv' && $o['v'] === $z['v'] && $o['z'] !== $z['z'] && Gruppen::schluessel('hzv', $o['z']) === Gruppen::schluessel('hzv', $z['z'])) $anders = $o;
            if ($anders !== null && $z['stark'] === 'neu') continue;
            $gezeigt[$z['b'] . "\t" . $z['v'] . "\t" . $z['z']] = true;
            $name = $g->name($z['b'], $z['v'], $z['z'], $z['text']); $kontakte = $z['b'] === 'hzv' && $z['bezug'];
            if ($kontakte) $name = 'Arztkontakte';
            $titel = match ($z['stark']) { 'mehr' => 'Mehr: ', 'weniger' => 'Weniger: ', 'neu' => 'Neu: ', default => 'Nicht mehr dabei: ' } . $name;
            $satz = $z['laufend'] ? 'Bis zum ' . Quartal::tag((string)$w->bereiche[$z['b']]['jetzt']['stand']) . ' steht die Ziffer ' . Zahl::mal($z['jetzt']) . ' in der Statistik, im ganzen ' . $wann($z) . ' ' . Zahl::mal((int)$z['vor']) . '.'
                : 'Im ' . Quartal::name($w->quartal) . ' steht die Ziffer ' . Zahl::mal($z['jetzt']) . ' in der Statistik, im ' . $wann($z) . ' ' . Zahl::mal((int)$z['vor']) . '.';
            $x = $kontakte || $z['laufend'] ? null : $w->bezugFuer($z);
            $je = $x === null ? '' : ($z['b'] === 'ebm' ? 'Versichertenpauschalen' : 'Arztkontakte' . $g->kontakte($z['v']) . ' in diesem Vertrag') . ': ' . Zahl::tausend($x['jetzt']) . ' statt ' . Zahl::tausend((int)$x['vor']) . '. Je 100 ' . ($z['b'] === 'ebm' ? 'Pauschalen' : 'Kontakte') . ' sind das ' . self::je($z['jetzt'], $x['jetzt']) . ' statt ' . self::je((int)$z['vor'], (int)$x['vor']) . '.';
            if ($x === null && !$z['laufend'] && !$kontakte && in_array($z['stark'], ['mehr', 'weniger'], true)) $je = $z['b'] === 'goae' ? 'Wie viele Privatpatienten da waren, steht nicht in der Datei.' : 'Eine Zahl der Fälle zum Einordnen fehlt.';
            $dazu($z['stark'], $z['stark'] === 'mehr', match ($z['stark']) { 'mehr' => 'mehr', 'neu' => 'neu', default => 'prüfen' }, $titel, $z['z'] . ' · ' . $wo($z) . ' · ' . $statt($z), $name . ' (' . $z['z'] . ')', [$satz, $je,
                $kontakte ? 'Die ' . $z['z'] . ' wird bei jedem Arztkontakt angesetzt. Sie sagt nicht, wie viele Patienten da waren.' : '', $anders !== null ? 'Unter „' . $anders['z'] . '“ steht sie jetzt ' . Zahl::mal($anders['jetzt']) . '. Das ist dieselbe Nummer in anderer Schreibweise.' : ''],
                $anders !== null ? [$z, $anders] : [$z], [abs($z['summe'] - (int)$z['summe_vor']), abs($z['jetzt'] - (int)$z['vor'])]);
        }

        // Verhältnis verwandter Ziffern: nur eine Frage, und nur, wenn keine der beiden schon oben steht
        foreach ($w->zeilen as $a) {
            if ($a['laufend'] || (int)$a['vor'] < Einst::mindest() || $a['jetzt'] < Einst::mindest()) continue;
            foreach ($g->verwandt($a['b'], $a['v']) as [$eins, $zwei]) {
                if (Gruppen::schluessel($a['b'], $a['z']) !== Gruppen::schluessel($a['b'], $eins)) continue;
                foreach ($w->zeilen as $b) {
                    if ($b['b'] !== $a['b'] || $b['v'] !== $a['v'] || Gruppen::schluessel($b['b'], $b['z']) !== Gruppen::schluessel($b['b'], $zwei)) continue;
                    if (isset($gezeigt[$a['b'] . "\t" . $a['v'] . "\t" . $a['z']]) || isset($gezeigt[$b['b'] . "\t" . $b['v'] . "\t" . $b['z']])) continue;
                    if ($b['jetzt'] === 0 || (int)$b['vor'] === 0 || max($b['jetzt'], $b['vor']) < Einst::mindest()) continue;
                    $r = ($b['jetzt'] / $a['jetzt']) / ($b['vor'] / $a['vor']) - 1;
                    if (abs($r) < Einst::schwelle() / 100 || abs($b['jetzt'] - $b['vor'] * $a['jetzt'] / $a['vor']) < Vergleich::DIFFERENZ) continue;
                    $dazu('paar', false, 'Frage', $a['z'] . ' und ' . $b['z'] . ': Passt das Verhältnis?', $wo($a) . ' · ' . self::je($b['jetzt'], $a['jetzt']) . ' statt ' . self::je((int)$b['vor'], (int)$a['vor']) . ' je 100', $a['z'] . ' und ' . $b['z'],
                        ['Zu ' . Zahl::mal($a['jetzt']) . ' ' . $a['z'] . ' (' . $g->name($a['b'], $a['v'], $a['z'], $a['text']) . ') kommt ' . Zahl::mal($b['jetzt']) . ' ' . $b['z'] . ' (' . $g->name($b['b'], $b['v'], $b['z'], $b['text']) . '). Im ' . $wann($a) . ' waren es ' . Zahl::mal((int)$b['vor']) . ' bei ' . Zahl::mal((int)$a['vor']) . '.',
                            'Ob das so stimmt, können nur Sie beurteilen.'], [$a, $b], [0, abs($b['jetzt'] - (int)$b['vor'])]);
                }
            }
        }
        usort($aus, static fn(array $a, array $b): int => $b['gewicht'] <=> $a['gewicht']);
        return $aus;
    }
    /** Je 100 mit einer Nachkommastelle: „33,6“ */
    private static function je(int $n, int $von): string { return number_format($n / $von * 100, 1, ',', '.'); }

    // ---- „Geprüft, ist in Ordnung“: gilt für genau diese Zahlen; ändern sie sich, steht der Hinweis wieder da
    /** @return array<string, array{wer:string, zeit:int}> */
    public static function geprueft(): array {
        $aus = [];
        foreach (Speicher::zeilen('SELECT kennung, wer, zeit FROM geprueft') as $z) $aus[$z['kennung']] = ['wer' => $z['wer'], 'zeit' => (int)$z['zeit']];
        return $aus;
    }
    public static function abhaken(Vergleich $w, string $kennung, string $wer): void {
        if (!in_array($kennung, array_column(self::fuer($w), 'kennung'), true)) throw new \InvalidArgumentException('Diese Zahl hat sich inzwischen geändert. Bitte noch einmal ansehen.');
        Speicher::tun('INSERT INTO geprueft(kennung, quartal, wer, zeit) VALUES(?,?,?,?) ON CONFLICT(kennung) DO NOTHING', [$kennung, $w->quartal, mb_substr($wer, 0, 100), Quartal::jetzt()]);
    }
    public static function aufheben(string $kennung): void { Speicher::tun('DELETE FROM geprueft WHERE kennung = ?', [$kennung]); }
}
