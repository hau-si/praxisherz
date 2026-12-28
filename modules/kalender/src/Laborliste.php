<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Laborvorbereitung für einen Tag: wer wann kommt, welche Werte die Praxis je Grund eingetragen hat, was zusätzlich gewünscht ist und ob es unterschrieben ist. Zum Abhaken und Drucken.
 * Auf dem Ausdruck fehlt der Grund, er könnte eine Diagnose verraten.
 */
final class Laborliste extends Ansicht {
    /** Tage mit Knopf */
    private const TAGE = 4;

    /** Nächste Praxistage ab $ab (einschließlich). @return list<string> */
    private static function tage(array $paket, string $ab, int $n): array {
        $o = [];
        for ($i = 0; $i <= 60 && count($o) < $n; $i++) if (Blutabnahme::praxistag($paket, $t = Zeit::plus($ab, $i))) $o[] = $t;
        return $o;
    }
    /** Vorgabe: der nächste Praxistag nach heute */
    public static function vorgabe(\PraxisherzModul $k): string { return self::tage(Oeffnung::paket($k), Zeit::plus(Zeit::heute(), 1), 1)[0] ?? Zeit::heute(); }

    /** @return list<array{t:array, l:array, grund:string, kasse:string, zusatz:list<array{name:string,labor:bool}>, frei:string}> */
    public static function zeilen(\PraxisherzModul $k, string $tag): array {
        $liste = Laborauftrag::liste(); $o = [];
        foreach (Termine::amTag($k, $tag) as $t) {
            $l = Laborauftrag::lage($k, $t);
            if (!$l || !$l['gilt']) continue;
            $w = $l['w'];
            $o[] = ['t' => $t, 'l' => $l, 'grund' => $w['anlass']['name'] ?? '', 'kasse' => $w ? ($liste['anlaesse'][$w['anlass']['id']]['kasse'] ?? '') : '', 'zusatz' => $w ? Laborauftrag::namen($w) : [], 'frei' => $w['frei'] ?? ''];
        }
        return $o;
    }

    public static function seite(\PraxisherzModul $k, string $tag): string {
        $knoepfe = '';
        $tage = self::tage(Oeffnung::paket($k), Zeit::heute(), self::TAGE);
        if (!in_array($tag, $tage, true)) { $tage[] = $tag; sort($tage); }
        foreach ($tage as $t) $knoepfe .= '<a class="button ' . ($t === $tag ? 'primary' : 'secondary') . ' small" href="' . self::a('/laborliste?tag=' . $t) . '"' . ($t === $tag ? ' aria-current="date"' : '') . '>' . self::h($t === Zeit::heute() ? 'Heute' : Zeit::kurz($t)) . '</a>';
        $o = '<section class="card kal-ll"><div class="zeitkopf"><h2>Laborvorbereitung für ' . self::h(Zeit::kurz($tag)) . '</h2><nav class="kal-ll-tage" aria-label="Tag">' . $knoepfe . '</nav>'
            . '<form method="get" action="' . self::a('/laborliste') . '" class="kal-datum"><input type="date" name="tag" value="' . $tag . '" aria-label="Tag wählen" title="Tag wählen" data-kal-datum></form>'
            . '<a class="ib" href="' . self::a('/laborliste/druck?tag=' . $tag) . '" target="_blank" rel="noopener" title="Laborliste drucken" aria-label="Laborliste drucken" data-tasten-druck>' . self::ico('drucken') . '</a>' . self::auge() . '</div>';
        $z = self::zeilen($k, $tag);
        if (!$z) return $o . \PraxisherzModul::leer('tropfen', Blutabnahme::fehlt() ? 'Es gibt noch keine Terminart zur Blutabnahme. Ein Admin legt sie unter Einstellungen an.' : 'An diesem Tag ist keine Blutabnahme geplant.') . '</section>';
        $o .= '<p class="kal-ll-zahl muted">' . self::n(count($z), 'Blutabnahme', 'Blutabnahmen') . ', davon ' . count(array_filter($z, static fn(array $x): bool => (bool)$x['zusatz'])) . ' mit Zusatzwerten</p><div class="kal-ll-tab" role="table" aria-label="Laborliste"><div class="kopf" role="row">'
            . implode('', array_map(static fn(string $s): string => '<span role="columnheader">' . $s . '</span>', ['<span class="sr-only">Erledigt</span>', 'Uhrzeit', 'Patient', 'Grund', 'Werte der Praxis', 'Zusätzlich gewünscht', 'Unterschrift', '<span class="sr-only">Schritte</span>'])) . '</div>';
        foreach ($z as $x) {
            [$t, $l] = [$x['t'], $x['l']];
            $an = (bool)($l['w']['gesehen'] ?? false);
            $zelle = static fn(string $klasse, string $name, string $html): string => '<div class="' . $klasse . '" role="cell" data-name="' . $name . '">' . $html . '</div>';
            $o .= '<div class="zeile' . ($an ? ' fertig' : '') . '" role="row" id="l' . $t['id'] . '">'
                . $zelle('haken', 'Erledigt', self::form('labor-abhaken', ['id' => $t['id'], 'an' => $an ? 0 : 1, 'seite' => 'laborliste'], '<button class="kal-ll-haken" role="checkbox" aria-checked="' . ($an ? 'true' : 'false') . '" title="' . ($an ? 'Wieder offen' : 'Vorbereitet') . '" aria-label="' . $t['uhr'] . ' Uhr vorbereitet">' . ($an ? self::ico('haken') : '') . '</button>'))
                . $zelle('uhr', 'Uhrzeit', $t['uhr'])
                . $zelle('wer', 'Patient', '<a href="' . self::a('/?tag=' . $t['tag'] . '&id=' . $t['id']) . '#t' . $t['id'] . '">' . self::name($t['name']) . '</a><small class="muted" data-kal-p>' . self::geb($t['patient']['geburtsdatum']) . '</small>')
                . $zelle('grund', 'Grund', $x['grund'] !== '' ? '<span data-kal-p>' . self::h($x['grund']) . '</span>' : '<span class="muted">offen</span>')
                . $zelle('kasse', 'Werte der Praxis', $x['kasse'] !== '' ? '<span data-kal-p>' . self::h($x['kasse']) . '</span>' : '<span class="muted">–</span>')
                . $zelle('zusatz', 'Zusätzlich', ($x['zusatz'] ? '<span data-kal-p>' . implode(' ', array_map(static fn(array $n): string => '<span class="tag ' . ($n['labor'] ? 'warn' : 'ok') . '">' . self::h($n['name']) . ($n['labor'] ? ' (Labor)' : '') . '</span>', $x['zusatz'])) . '</span>' : (($n = Laborauftrag::keine($l['w'])) !== '' ? '<span class="muted">' . $n . '</span>' : '')) . ($x['frei'] !== '' ? '<small data-kal-p>Wunsch: ' . self::h($x['frei']) . (Laborauftrag::ungeklaert($l['w']) !== '' ? ', <strong>noch klären</strong>' : '') . '</small>' : ''))
                . $zelle('unter', 'Unterschrift', $x['zusatz'] ? ($l['ohne'] ? '<span class="muted">nicht anfordern</span>' : ($l['vertrag'] ? '<span class="tag ok">unterschrieben</span>' : '<strong class="fehlt">fehlt</strong><small class="muted">noch nicht anfordern</small>')) : '<span class="muted">–</span>')
                . $zelle($l['heute'] ? 'tun lang' : 'tun', 'Schritte', LaborAnsicht::schritte($t, 'laborliste')) . '</div>';
        }
        return $o . '</div>' . (self::ohneKasse($z) ? '<p class="muted">„Werte der Praxis“ je Grund trägt die Praxis in der Kasse ein: ' . (($p = Laborauftrag::kassenpfad($k)) !== '' ? '<a href="' . self::h($p) . 'zusatzwerte?ansicht=anlaesse">IGeL → Zusatzwerte zur Blutabnahme → Wer sieht was</a>' : 'IGeL → Zusatzwerte zur Blutabnahme → Wer sieht was') . '.</p>' : '') . '</section>';
    }
    /** Noch zu keinem Grund etwas eingetragen */
    private static function ohneKasse(array $z): bool { return !array_filter($z, static fn(array $x): bool => $x['kasse'] !== '') && (bool)array_filter($z, static fn(array $x): bool => $x['grund'] !== ''); }

    /** Eigene Seite zum Drucken, wie die Tagesliste */
    public static function druck(\PraxisherzModul $k, string $tag): string {
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Laborliste ' . Zeit::kurz($tag) . '</title><link rel="stylesheet" href="' . self::datei('druck.css') . '"><script src="' . self::datei('kalender.js') . '" defer></script></head><body class="kal-druck kal-ll-druck">'
            . '<p class="nicht-drucken"><button type="button" data-drucken>Drucken</button> <a href="' . self::a('/laborliste?tag=' . $tag) . '">Zurück</a></p>'
            . '<p class="kopf"><span>' . self::h($k->praxis()['name']) . '</span><span>Stand ' . Zeit::kurz(Zeit::heute()) . ', ' . Zeit::uhrVon(Zeit::jetzt()) . ' Uhr</span></p><h1>Laborvorbereitung für ' . self::h(Zeit::lang($tag)) . '</h1>';
        $z = self::zeilen($k, $tag);
        if (!$z) return $o . '<p>An diesem Tag ist keine Blutabnahme geplant.</p></body></html>';
        $o .= '<table><thead><tr><th class="k"></th><th>Uhr</th><th>Patient</th><th>Werte der Praxis</th><th>Zusätzlich gewünscht</th><th>Unterschrift</th></tr></thead><tbody>';
        foreach ($z as $x) {
            $o .= '<tr><td class="k"><span class="kasten"></span></td><td><strong>' . $x['t']['uhr'] . '</strong></td><td><strong>' . self::h($x['t']['name']) . '</strong><br>' . self::geb($x['t']['patient']['geburtsdatum']) . '</td><td>' . self::h($x['kasse'])
                . '</td><td>' . implode('<br>', array_map(static fn(array $n): string => self::h($n['name']) . ($n['labor'] ? ' <strong>(Labor)</strong>' : ''), $x['zusatz'])) . (!$x['zusatz'] ? Laborauftrag::keine($x['l']['w']) : '') . ($x['frei'] !== '' ? ($x['zusatz'] ? '<br>' : '') . 'Wunsch: ' . self::h($x['frei']) . (Laborauftrag::ungeklaert($x['l']['w']) !== '' ? ', <strong>noch klären</strong>' : '') : '') . '</td><td>' . ($x['zusatz'] ? ($x['l']['ohne'] ? 'nicht anfordern' : ($x['l']['vertrag'] ? 'ja' : '<strong>fehlt</strong><br>noch nicht anfordern')) : '–') . '</td></tr>';
        }
        return $o . '</tbody></table></body></html>';
    }
}
