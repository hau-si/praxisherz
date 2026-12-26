<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Die Tabelle der Übersicht als Excel und PDF: dieselben Zeilen, dieselben Rechte. Ohne „betraege“ steht kein Betrag darin, ohne „aerzte“ kein Arzt. */
final class Export {
    /** @return array{0:string, 1:string, 2:string} Inhalt, Art, Dateiname */
    public static function datei(string $art, string $q, string $praxis): array {
        $reihe = Kennzahlen::reihe($q); $zeilen = VerlaufAnsicht::zeilen($reihe, $q); $kopf = 'Auswertung, ' . Quartal::name($q);
        $saetze = ['Stand ' . Quartal::tag(Quartal::heute()) . '. „–“ heißt: Die Zahl fehlt.' . ($reihe[$q]['laufend'] ? ' ' . Quartal::name($q) . ' läuft noch.' : ''), ...(Zahl::$geld ? ['Beträge mit den Zuschlägen von KV und HÄVG, nach den Regeln von Praxisherz, vor Abzug der Verwaltungskosten. ' . DazuAnsicht::SCHAETZUNG, ...DazuAnsicht::saetze('umsatz', $reihe, $q, $reihe[Quartal::minus($q, 4)] ?? null), ...ErfahrungAnsicht::saetze($reihe), ...self::nichtDrin($reihe[$q])] : []), 'Gespräche 03230: etwa, weil nicht jeder Fall zählt. Prüfzeit: Näherung nach ' . Pruefzeit::paket()['name'] . ', nur KV.',
            ...array_map(static fn(array $l): string => $l['name'] . ': ' . $l['zahl'] . ($l['marke'] !== '' ? ', ' . $l['marke'] : '') . '.', VerlaufAnsicht::grenzenListe($reihe[$q])),
            ...array_map(static fn(array $m): string => 'Neu ab ' . Quartal::kurz($m['q']) . ': ' . $m['text'], Marken::alle()), Ansicht::HAFTUNG];
        return [$art === 'xlsx' ? self::excel($reihe, $zeilen, $kopf, $saetze) : self::pdf($reihe, $zeilen, $kopf, $saetze, $praxis), $art === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf', 'Auswertung-' . $q . '.' . $art];
    }
    /** @return list<string> */
    private static function nichtDrin(array $x): array {
        $je = []; foreach ($x['dazu'] as $d) { foreach ($d['fehlt'] as $f) $je[''][] = $f['was']; foreach ($d['fragen'] as $f) $je[$f['wo']][] = $f['was']; }
        $l = $je[''] ?? []; unset($je['']); foreach ($je as $wo => $w) $l[] = 'offene Fragen ' . $wo . ' (' . implode(', ', array_unique($w)) . ')';
        return $l ? ['Noch nicht drin, weil eine Angabe fehlt: ' . implode(', ', array_unique($l)) . '.'] : [];
    }
    private static function excel(array $reihe, array $zeilen, string $kopf, array $saetze): string {
        $f = static fn(string $w, int $s): array => [$w, $s]; $aus = [[$f($kopf, Xlsx::FETT)], [], [$f('', Xlsx::KOPF), ...array_map(static fn(string $q): array => [Quartal::kurz($q), Xlsx::KOPF], array_map('strval', array_keys($reihe))), $f('zum Vorjahr', Xlsx::KOPF), $f('Dazu', Xlsx::KOPF)]]; $g = '';
        foreach ($zeilen as $z) {
            if ($z['gruppe'] !== $g) $aus[] = [$f($g = $z['gruppe'], Xlsx::FETT)];
            $e = Kennzahlen::REIHEN[$z['k']][2] ?? 'std'; $geld = Kennzahlen::REIHEN[$z['k']][3] ?? false;      // Beträge ganz, nicht in Tausend: Excel rechnet weiter
            $aus[] = [$f($geld ? (string)preg_replace('/, (Tsd\. )?€$/u', '', $z['name']) : $z['name'], Xlsx::TEXT), ...array_map(static fn(int|float|null $w): array => $w === null ? ['–', Xlsx::TEXT] : ($geld ? [round($w / Zahl::EURO, 2), Xlsx::EURO] : ($e === 'zahl' ? [(int)$w, Xlsx::GANZ] : [round((float)$w, 1), Xlsx::EINS])), $z['werte']), $f($z['vorjahr'], Xlsx::TEXT), $f($z['dazu'], Xlsx::TEXT)];
        }
        return Xlsx::bauen('Übersicht', [...$aus, [], ...array_map(static fn(string $s): array => [[$s, Xlsx::TEXT]], $saetze)], [34, ...array_fill(0, count($reihe), 13), 14, 34]);
    }
    private static function pdf(array $reihe, array $zeilen, string $kopf, array $saetze, string $praxis): string {
        $p = new Pdf(); $grau = [0.36, 0.43, 0.41]; $linie = [0.86, 0.9, 0.89]; $qs = array_map('strval', array_keys($reihe)); $l = 40.0; $r = Pdf::BREITE - 40; $sp = 52.0; $x0 = 214.0;
        $rechts = static function (float $x, float $y, string $t, float $s, bool $fett = false, array $farbe = [0.11, 0.17, 0.18]) use ($p): void { $p->text($x - Pdf::breite($t, $s, $fett), $y, $t, $s, $fett, $farbe); };
        $seite = static function () use ($p, $kopf, $praxis, $grau, $linie, $qs, $l, $r, $sp, $x0, $rechts): float {
            $p->text($l, 545, $kopf, 15, true); if ($praxis !== '') $rechts($r, 547, mb_strimwidth($praxis, 0, 70, '…'), 9, false, $grau);
            foreach ($qs as $i => $q) $rechts($x0 + $sp * ($i + 1), 518, Quartal::knapp($q), 9, true, $grau); $rechts($r, 518, 'zum Vorjahr', 9, true, $grau); $p->linie($l, 512, $r, 512, 0.8, $linie);
            return 497;
        };
        $y = $seite(); $g = '';
        foreach ($zeilen as $z) {
            if ($y < 60) { $p->neueSeite(); $y = $seite(); }
            if ($z['gruppe'] !== $g) { $g = $z['gruppe']; $p->text($l, $y - 2, mb_strtoupper($g), 8, true, $grau); $y -= 16; }
            $p->text($l, $y, $z['name'], 9, $z['k'] === 'umsatz'); foreach ($z['texte'] as $i => $t) $rechts($x0 + $sp * ($i + 1), $y, $t, 9, $i === count($qs) - 1);
            $rechts($r, $y, $z['vorjahr'] !== '' ? $z['vorjahr'] : $z['dazu'], 8); $p->linie($l, $y - 5, $r, $y - 5, 0.4, $linie); $y -= 16;
        }
        $um = []; foreach ($saetze as $s) { $z = ''; foreach (explode(' ', $s) as $x) if ($z !== '' && Pdf::breite("$z $x", 8) > $r - $l) { $um[] = $z; $z = $x; } else $z = ltrim("$z $x"); $um[] = $z; }
        foreach ($um as $s) { if ($y < 40) { $p->neueSeite(); $y = $seite(); } $p->text($l, $y - 4, $s, 8, false, $grau); $y -= 12; }
        return $p->ausgabe($kopf);
    }
}
