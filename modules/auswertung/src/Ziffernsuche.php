<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** „Ziffern suchen“ und „Listen“: Bei wem fehlt in diesem Quartal noch …? Nur aus dem letzten Stand gerechnet, gemerkt werden nur Name und Ziffern der Suche. */
final class Ziffernsuche extends PatientenAnsicht {
    private const ZEIGEN = 200;
    private const ARTEN = ['' => 'Alle', 'frueher' => 'Früher abgerechnet', 'moeglich' => 'Laut Regeln möglich'];
    /** Nur bei „Palliativ“ */
    private const PALLIATIV = ['gefuehrt' => 'Palliativ geführt', 'nochnicht' => 'Noch nicht palliativ'];
    /** Liste → [Titel, Regel, Satz]; ohne Regel: eigene Rechnung */
    public const LISTEN = ['chroniker' => ['Chroniker', 'chroniker-nicht-da', ''],
        'hzv' => ['HZV ohne Kontakt', 'hzv-nicht-da', 'Eingeschrieben, in diesem Quartal noch ohne Kontakt.'],
        'kandidat' => ['HZV möglich', 'hzv-kandidat', 'Regelmäßig hier, nicht eingeschrieben, und die Kasse hat einen Vertrag, an dem die Praxis teilnimmt.'],
        'vorsorge' => ['Vorsorge', '', ''],
        'palliativ' => ['Palliativ offen', '', ''],
        'ohne-termin' => ['DMP ohne Termin', '', ''],
        'dmp' => ['DMP-Dokumentation', '', 'Im DMP und seit mindestens zwei Quartalen keine Dokumentation abgerechnet. Der vereinbarte Abstand steht in der Akte.']];
    /** Die Listen dieser Praxis: ohne HZV-Vertrag nur die der KV; „Palliativ“ nur, wenn ein Vertrag dazu etwas regelt. @return array<string, array{0:string,1:string,2:string}> */
    public static function alleListen(): array {
        $l = self::LISTEN; $p = array_values(Regelwerk::texte('liste_palliativ')); if (!Regelwerk::mitHzv()) unset($l['hzv'], $l['kandidat']);
        if ($p) $l['palliativ'] = [$l['palliativ'][0], $p[0]['regel'], implode(' ', array_column($p, 'satz'))]; else unset($l['palliativ']);
        if (!Abstand::da('gu')) unset($l['vorsorge']);
        return $l;
    }
    public const DMP = ['dm1' => 'Diabetes Typ 1', 'dm2' => 'Diabetes Typ 2', 'khk' => 'KHK', 'asthma' => 'Asthma', 'copd' => 'COPD', 'herz' => 'Herzinsuffizienz', 'osteo' => 'Osteoporose', 'brust' => 'Brustkrebs'];

    /** Gruppen (@name) des Regelpakets auflösen. @param list<string> $l @return list<string> */
    public static function auf(?array $paket, array $l): array {
        $aus = []; $eigen = RegelEinst::alle()['gruppen'];
        foreach ($l as $z) if ($z !== '' && $z[0] === '@') array_push($aus, ...self::auf($paket, array_values((array)($paket['gruppen'][substr($z, 1)] ?? $eigen[substr($z, 1)] ?? [])))); else $aus[] = $z;
        return $aus;
    }

    /**
     * Patienten, bei denen in diesem Quartal keine der Ziffern steht. @param array{g:string, z:string, art:string, da:bool} $s
     * @return list<array{kennung:string, nr:string, zuletzt:string, oft:int, moeglich:bool}>
     */
    public static function finden(\PraxisherzModul $k, string $q, array $s): array {
        $paket = Patienten::paket(); $g = $paket['suche'][$s['g']] ?? null; $eigen = $g === null ? RegelEinst::ziffern($s['z'], 'Ziffern') : [];
        if ($g === null && !$eigen) return [];
        $ist = [];
        // HZV: Dieselbe Ziffer kann in jedem Vertrag etwas anderes sein, gesucht wird deshalb je Vertrag. Eigene Ziffern gelten in allen.
        if ($g !== null) $ist = Regelwerk::suche($paket, $s['g']); else foreach (['ebm', 'goae', 'hzv'] as $b) foreach ($eigen as $z) if ($b === 'hzv') $ist[$b]['*'][Patientenhinweise::norm($z, $b)] = true; else $ist[$b][Patientenhinweise::norm($z, $b)] = true;
        $steht = static function (string $z, string $b, string $v = '*') use ($ist, $g): bool { $l = $b === 'hzv' ? $ist['hzv'][$g === null ? '*' : Gruppen::stamm($v)] ?? [] : $ist[$b] ?? []; $n = Patientenhinweise::norm($z, $b); return isset($l[$n]) || (strlen($n) === 6 && $n[0] === '8' && isset($l[substr($n, 0, 5)])); };      // „89128“ meint jede Dosis
        $bereiche = $g['bereich'] ?? []; $treffer = Patienten::treffer($k, $q); $vorher = array_map(static fn(int $i): string => Quartal::minus($q, $i), range(1, 4)); $aus = []; $monat = substr(Quartal::beginn($q), 0, 7);
        foreach (Patienten::jeder($k) as $n => $p) {
            $jetzt = $da = false; $zuletzt = ''; $qs = [];
            foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) {
                if ($f['q'] === $q) $da = true;
                if (isset($f['raus'])) continue;
                foreach ($e[2] as $z) if ($steht((string)$z, $f['b'], (string)($f['v'] ?? ''))) { if ($f['q'] === $q) $jetzt = true; elseif ($f['q'] < $q) { $zuletzt = max($zuletzt, $e[0]); $qs[$f['q']] = true; } }
            }
            if ($jetzt || ($s['da'] && !$da)) continue;
            // „letzte“ reicht bis heute; beim Blick auf das vorige Quartal zählt nur, was davor lag
            foreach ($p['letzte'] as $z => $m) if ($steht((string)$z, 'ebm') || $steht((string)$z, 'hzv', Patienten::vertrag($p) ?: '*')) foreach ($m as $w) if ($w < $monat && $w > substr($zuletzt, 0, 7)) $zuletzt = $w;
            $moeglich = false;
            foreach ($treffer[$n]['alle'] ?? [] as $h) $moeglich = $moeglich || self::fragtNach($h, $bereiche, $steht);
            if ($s['art'] === 'frueher' ? $zuletzt === '' : ($s['art'] === 'moeglich' ? !$moeglich : $zuletzt === '' && !$moeglich)) continue;
            $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr'], 'zuletzt' => $zuletzt, 'oft' => count(array_intersect($vorher, array_keys($qs))), 'moeglich' => $moeglich];
        }
        usort($aus, static fn(array $a, array $b): int => [$b['oft'], $b['zuletzt'], $a['nr']] <=> [$a['oft'], $a['zuletzt'], $b['nr']]);
        return $aus;
    }
    /** Fragt dieser Hinweis nach einer der gesuchten Ziffern? Was schon dasteht und nur geprüft werden soll, macht nichts „möglich“; ohne genannte Ziffer (DMP, Chroniker, Palliativ) entscheidet der Bereich. @param list<string> $bereiche */
    private static function fragtNach(array $h, array $bereiche, \Closure $steht): bool {
        if (in_array($h['gruppe'], ['pruefen', 'gestrichen'], true)) return false;
        foreach ($h['ziffern'] as $z) foreach (Patientenhinweise::VERSORGUNG[$h['versorgung']] as $b) if ($steht((string)$z, $b)) return true;
        return (!$h['ziffern'] || in_array($h['art'], Patienten::IMMER, true)) && in_array($h['bereich'], $bereiche, true);
    }
    /** Palliativ geführt: eine Palliativziffer in diesem oder den drei Quartalen davor, oder Z51.5 gesichert. @return list<array{kennung:string, nr:string, zuletzt:string, jetzt:bool}> */
    public static function palliativ(\PraxisherzModul $k, string $q): array {
        $paket = Patienten::paket(); $s = $paket['suche']['palliativ'] ?? null; if ($s === null) return [];
        $ist = Regelwerk::suche($paket, 'palliativ');
        $ab = Quartal::minus($q, 3); $aus = [];
        foreach (Patienten::jeder($k) as $n => $p) {
            $zuletzt = ''; $da = in_array(['Z51.5', 'G'], $p['dauer'], true); $jetzt = false;
            foreach ($p['faelle'] as $f) if ($f['q'] <= $q && $f['q'] >= $ab && !isset($f['raus'])) {
                if ($f['q'] === $q && in_array(['Z51.5', 'G'], $f['d'], true)) $da = true;
                foreach ($f['l'] as $e) foreach ($e[2] as $z) if (isset(($f['b'] === 'hzv' ? $ist['hzv'][Gruppen::stamm((string)($f['v'] ?? ''))] ?? [] : $ist[$f['b']] ?? [])[Patientenhinweise::norm((string)$z, $f['b'])])) { $da = true; $zuletzt = max($zuletzt, $e[0]); $jetzt = $jetzt || $f['q'] === $q; }
            }
            if ($da) $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr'], 'zuletzt' => $zuletzt, 'jetzt' => $jetzt];
        }
        usort($aus, static fn(array $a, array $b): int => [$a['jetzt'], $b['zuletzt'], $a['nr']] <=> [$b['jetzt'], $a['zuletzt'], $b['nr']]);
        return $aus;
    }
    /**
     * Impfungen: Wer ist im passenden Alter, und hier steht (jemals bzw. in dieser Saison) keine Ziffer dafür? Gelesen wird aus Fällen und „letzte“; geimpft worden sein kann auch anderswo.
     * @return list<array{kennung:string, nr:string, zuletzt:string, da:bool}>
     */
    public static function impfung(\PraxisherzModul $k, string $q, string $i, bool $nurDa): array {
        $paket = Patienten::paket(); $x = $paket['impfungen'][$i] ?? null; if ($x === null) return [];
        $grund = static fn(string $z): string => substr(Patientenhinweise::norm($z, 'ebm'), 0, 5); $ist = []; foreach (self::auf($paket, $x['ziffern']) as $z) $ist[$grund($z)] = true;
        // Saison: 1. Juli bis 30. Juni
        $jahr = (int)substr($q, 0, 4) - ((int)$q[5] < 3 ? 1 : 0); $ab = $x['zeitraum'] === 'saison' ? $jahr . '-07' : ''; $vor = ($jahr - 1) . '-07'; $alter = Personen::alle(); $aus = [];
        foreach (Patienten::jeder($k) as $n => $p) {
            $a = Personen::alter($alter[$p['nr']]['geburt'] ?? ''); if (isset($x['alter_ab']) && ($a === null || $a < $x['alter_ab']) || isset($x['alter_bis']) && ($a === null || $a > $x['alter_bis'])) continue;
            $da = $jetzt = $frueher = false; $tag = '';
            foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) {
                $tag = max($tag, $e[0]); $da = $da || $f['q'] === $q;
                foreach ($e[2] as $z) if (isset($ist[$grund((string)$z)])) { if ($e[0] >= $ab) $jetzt = true; elseif ($e[0] >= $vor) $frueher = true; }
            }
            foreach ($p['letzte'] as $z => $m) if (isset($ist[$grund((string)$z)])) foreach ($m as $w) { if ($w >= $ab) $jetzt = true; elseif ($w >= $vor) $frueher = true; }
            if ($jetzt || ($nurDa && !$da) || (($x['vorher'] ?? false) && !$frueher)) continue;
            $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr'], 'zuletzt' => $tag, 'da' => $da];
        }
        usort($aus, static fn(array $a, array $b): int => [$b['zuletzt'], $a['nr']] <=> [$a['zuletzt'], $b['nr']]);
        return $aus;
    }
    /** Kopf der Suche: Karte mit den Leistungen und dem Feld für eigene Ziffern. Suche aus der Adresse; g, i, v, n und z schließen sich aus */
    private static function lesen(array $in): array {
        $t = static fn(string $n): string => is_string($in[$n] ?? null) ? trim($in[$n]) : ''; $z = mb_substr($t('z'), 0, 200); $g = $z === '' ? $t('g') : '';
        $paket = Patienten::paket(); $eins = static fn(string $n, string $wo): string => $z === '' && isset($paket[$wo][$t($n)]) ? $t($n) : '';
        return ['g' => isset($paket['suche'][$g]) ? $g : '', 'i' => $eins('i', 'impfungen'), 'v' => $z === '' && preg_match('/^\d{1,2}$/D', $t('v')) ? $t('v') : '', 'n' => $z === '' && isset(array_column($paket['neu'] ?? [], null, 'kennung')[$t('n')]) ? $t('n') : '', 'z' => $z, 'art' => isset((self::ARTEN + ($g === 'palliativ' ? array_slice(self::PALLIATIV, 0, isset(self::alleListen()['palliativ']) ? 2 : 1) : []))[$t('art')]) ? $t('art') : '', 'da' => $t('da') === '1'];
    }

    public static function suche(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $s = self::lesen($in); $paket = Patienten::paket(); $fehler = ''; $l = [];
        if ($s['v'] . $s['n'] . $s['i'] === '' && !isset(self::PALLIATIV[$s['art']])) try { $l = self::finden($k, $q, $s); } catch (\InvalidArgumentException $e) { $fehler = $e->getMessage(); }
        $ot = self::ohneTermin($in); $weg = 0; [$l, $weg] = self::eingrenzen($k, $l, $ot);
        $u = static fn(array $x): string => self::a('/patienten/suche?' . http_build_query(['q' => $q] + array_filter(array_map(static fn(mixed $w): string => $w === true ? '1' : (string)$w, array_intersect_key($x + ['ot' => $ot, 'aus' => Auslassen::$auch], ['g' => 1, 'i' => 1, 'v' => 1, 'n' => 1, 'z' => 1, 'art' => 1, 'da' => 1, 'ot' => 1, 'aus' => 1])))));
        $o = self::kopfzeile('/patienten') . self::unter('/patienten/suche') . self::lagezeile($q, '/patienten/suche') . '<section class="card"><h2>Bei wem steht in diesem Quartal noch nichts?</h2>';
        if ($m = RegelEinst::suchen()) {
            $o .= '<p class="aw-gemerkt"><span class="muted">Gemerkt:</span>';
            foreach ($m as $x) $o .= '<span class="aw-merk"><a class="vg-chip' . (array_intersect_key($x, $s) == $s ? ' on' : '') . '" href="' . $u($x) . '">' . self::h($x['name']) . '</a>' . self::form('suche-weg', ['q' => $q, 'id' => $x['id']], '<button class="ib klein rot" title="Suche löschen" aria-label="Suche löschen: ' . self::h($x['name']) . '" data-loeschen="Löschen?">' . self::ico('loeschen') . '</button>', 'inline') . '</span>';
            $o .= '</p>';
        }
        $o .= '<nav class="vg-chips aw-sgruppen" aria-label="Leistung">';
        foreach ($paket['suche'] ?? [] as $id => $g) $o .= '<a class="vg-chip' . ($id === $s['g'] ? ' on' : '') . '" href="' . $u(['g' => $id, 'art' => isset(self::ARTEN[$s['art']]) ? $s['art'] : '', 'da' => $s['da']]) . '">' . self::h($g['name']) . '</a>';
        if ($paket['impfungen'] ?? []) {
            $o .= '</nav><nav class="vg-chips aw-sgruppen" id="impfungen" aria-label="Impfung"><span class="muted">Impfungen:</span>';
            foreach ($paket['impfungen'] as $id => $x) $o .= '<a class="vg-chip' . ($id === $s['i'] ? ' on' : '') . '" href="' . $u(['i' => $id, 'da' => $s['da']]) . '">' . self::h($x['name']) . '</a>';
        }
        $o .= '</nav><form method="get" action="' . self::a('/patienten/suche') . '" class="aw-sform"><input type="hidden" name="q" value="' . $q . '"><label>Eigene Ziffern<input name="z" value="' . self::h($s['z']) . '" maxlength="200" placeholder="03360, 03362" autocomplete="off"></label><button class="primary mit-icon">' . self::ico('suche') . 'Suchen</button></form>' . ($fehler !== '' ? '<p class="error" role="alert">' . self::h($fehler) . '</p>' : '') . '</section>';
        if ($s['v'] !== '') return $o . self::vorhalte($k, $q, $s, $ot, $u);
        if ($s['n'] !== '') return $o . self::neueZiffer($k, $q, array_column($paket['neu'], null, 'kennung')[$s['n']], $s, $ot, $u);
        if ($s['i'] !== '') return $o . self::impfliste($k, $q, $s, $paket['impfungen'][$s['i']], $ot, $u);
        if (($s['g'] === '' && $s['z'] === '') || $fehler !== '') return $o;
        $name = $s['g'] !== '' ? $paket['suche'][$s['g']]['name'] : $s['z'];
        $o .= '<section class="card"><div class="kartenkopf"><h2>' . self::h($name) . '</h2>' . \PraxisherzModul::hilfe("„Früher abgerechnet“: Die Ziffer stand schon einmal da, in diesem Quartal noch nicht.\n\n„Laut Regeln möglich“: Eine Regel stellt zu diesem Patienten gerade eine Frage dazu.\n\nKeins von beidem heißt, dass die Leistung nötig oder erbracht ist.") . '</div><nav class="vg-chips" aria-label="Auswahl">';
        foreach (self::ARTEN + ($s['g'] === 'palliativ' ? array_slice(self::PALLIATIV, 0, isset(self::alleListen()['palliativ']) ? 2 : 1) : []) as $id => $t) $o .= '<a class="vg-chip' . ($id === $s['art'] ? ' on' : '') . '" href="' . $u(['art' => $id] + $s) . '">' . $t . '</a>';
        if ($s['art'] === 'gefuehrt') { [$l, $weg] = self::eingrenzen($k, self::palliativ($k, $q), $ot); return $o . self::ohneTerminChip($ot, $u, $s) . '</nav><p class="muted">Z51.5 gesichert oder eine Palliativziffer in den letzten vier Quartalen.</p>' . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s)) . self::tabelle($l, $q, ['Zuletzt', 'Dieses Quartal'], static fn(array $x): array => [$x['zuletzt'] === '' ? '–' : self::monat($x['zuletzt']), $x['jetzt'] ? '<span class="tag ok">steht da</span>' : '<span class="tag">noch nicht</span>'], 'Niemand ist als palliativ geführt.', []) . '</section>'; }
        if ($s['art'] === 'nochnicht') { [$l, $weg] = self::eingrenzen($k, self::liste($k, $q, 'palliativ'), $ot); return $o . self::ohneTerminChip($ot, $u, $s) . '</nav><p class="muted">' . (self::alleListen()['palliativ'][2] ?? '') . '</p>' . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s)) . self::tabelle($l, $q, ['Zuletzt hier', 'Dauerdiagnose'], static fn(array $x): array => [$x['zuletzt'] === '' ? '–' : Quartal::tag($x['zuletzt']), self::h($x['text'])], 'Zurzeit passt niemand dazu.', ['l' => 'palliativ']) . '</section>'; }
        $o .= '<a class="vg-chip' . ($s['da'] ? ' on' : '') . '" href="' . $u(['da' => !$s['da']] + $s) . '">Nur wer schon da war</a>' . self::ohneTerminChip($ot, $u, $s) . '</nav>' . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s));
        $o .= self::tabelle($l, $q, ['Zuletzt', 'In vier Quartalen', ''], static fn(array $x): array => [$x['zuletzt'] === '' ? '–' : self::monat($x['zuletzt']), $x['oft'] > 0 ? $x['oft'] . '×' : '–', $x['moeglich'] ? '<span class="tag opt">möglich</span>' : ''], 'Hier ist nichts offen.', [], $s['g'] === 'palliativ' ? '' : self::uebergabe($k, $l, self::felder($q, $s, $ot)));
        return $o . self::form('suche-merken', ['q' => $q, 'g' => $s['g'], 'z' => $s['z'], 'art' => $s['art'], 'da' => $s['da'] ? '1' : ''], '<label>Suche merken als<input name="name" maxlength="40" required placeholder="' . self::h(mb_substr($name, 0, 30)) . '"></label><button class="secondary">Merken</button>', 'aw-sform') . '</section>';
    }
    /** Aus der Liste der Voraussetzungen (Zuschläge): genau deren Ziffern */
    private static function vorhalte(\PraxisherzModul $k, string $q, array $s, bool $ot, callable $u): string {
        $nr = (int)$s['v']; $v = Voraussetzungen::fuer($q); $x = $v?->liste[$nr] ?? null;
        if ($x === null) return '<section class="card">' . \PraxisherzModul::leer('info', 'Diese Voraussetzung gibt es in diesem Quartal nicht.') . '</section>';
        $m = $k->menue(); $besuch = $nr === 1 && ($m['admin'] || in_array('hausbesuche', $m['basis'], true)); [$l, $weg] = self::eingrenzen($k, $v->finden($k, $nr), $ot);
        return '<section class="card"><div class="kartenkopf"><h2>' . self::h($x['kurz']) . '</h2>' . \PraxisherzModul::hilfe("Kassenpatienten ohne HZV, bei denen in diesem Quartal keine dieser Ziffern steht:\n" . str_replace('*', '…', implode(', ', $x['ziffern'])) . "\n\nOben steht, wer in diesem Quartal schon hier war. Danach kommt, wer die Leistung in den letzten vier Quartalen am öftesten hatte.") . '</div><p>Voraussetzung ' . $nr . ' der Vorhaltepauschale. ' . ($nr === 1 ? 'Früher gab es einen Besuch: Steht wieder einer an? Nur bei medizinischem Anlass.' : 'Früher erbracht oder laut Regeln möglich. ' . self::FEST) . ' <a href="' . self::a('/zuschlaege?q=' . $q) . '">Zurück zu den Zuschlägen</a></p>'
            . ($besuch ? '<p><a class="button secondary mit-icon" href="/verwaltung/hausbesuche?neu=1">' . self::ico('haus') . 'Hausbesuch vormerken</a></p>' : '')
            . self::ohneTerminZeile($ot, $u, $s) . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s))
            . self::tabelle($l, $q, ['Jetzt', 'Zuletzt', 'In vier Quartalen', ''], static fn(array $x): array => [$x['da'] ? 'war da' : '–', $x['zuletzt'] === '' ? '–' : self::monat($x['zuletzt']), $x['oft'] > 0 ? $x['oft'] . '×' : '–', $x['moeglich'] ? '<span class="tag opt">möglich</span>' : ''], 'Zu diesen Ziffern ist niemand offen.', [], self::uebergabe($k, $l, self::felder($q, $s, $ot))) . '</section>';
    }
    private static function neueZiffer(\PraxisherzModul $k, string $q, array $x, array $s, bool $ot, callable $u): string {
        $l = []; foreach (Patienten::neu($k, $q, $x['kennung'], true) as $n => $nr) $l[] = ['kennung' => (string)$n, 'nr' => $nr];
        [$l, $weg] = self::eingrenzen($k, $l, $ot);
        return '<section class="card"><h2>' . self::h($x['name']) . '</h2><p>' . self::h($x['was']) . ' Hier stehen Patienten, bei denen Alter, Diagnose oder frühere Leistungen dazu passen. ' . self::FEST . ' <a href="' . self::a('/patienten/uebersicht?q=' . $q) . '#nochnie">Zurück</a></p>' . self::ohneTerminZeile($ot, $u, $s) . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s)) . self::tabelle($l, $q, [], static fn(array $x): array => [], 'Zurzeit passt niemand dazu.', []) . '</section>';
    }
    private static function impfliste(\PraxisherzModul $k, string $q, array $s, array $x, bool $ot, callable $u): string {
        $saison = isset($x['monate']) && !in_array((int)substr(Quartal::heute(), 5, 2), $x['monate'], true); [$l, $weg] = self::eingrenzen($k, self::impfung($k, $q, $s['i'], $s['da']), $ot);
        return '<section class="card"><div class="kartenkopf"><h2>' . self::h($x['name']) . '</h2>' . \PraxisherzModul::hilfe($x['satz'] . "\n\n" . ($x['hinweis'] ?? '') . "\n\nOb anderswo geimpft wurde, steht hier nicht. Bitte im Impfpass nachsehen.\n\nQuelle: " . $x['quelle']) . '</div><p>' . self::h($x['satz']) . ' Vielleicht wurde anderswo geimpft.' . ($saison ? ' Die Saison dafür läuft gerade nicht.' : '') . '</p><nav class="vg-chips" aria-label="Auswahl"><a class="vg-chip' . ($s['da'] ? ' on' : '') . '" href="' . $u(['da' => !$s['da']] + $s) . '">Nur wer schon da war</a>' . self::ohneTerminChip($ot, $u, $s) . '</nav>' . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch] + $s))
            . self::tabelle($l, $q, ['Zuletzt hier'], static fn(array $x): array => [$x['zuletzt'] === '' ? '–' : Quartal::tag($x['zuletzt'])], 'Hier ist niemand offen.', [], self::uebergabe($k, $l, self::felder($q, $s, $ot))) . '</section>';
    }
    private static function monat(string $t): string { return strlen($t) === 7 ? substr($t, 5) . '/' . substr($t, 0, 4) : Quartal::tag($t); }

    /** Suche als Felder für das Formular der Übergabe, damit es danach wieder hier steht */
    private static function felder(string $q, array $s, bool $ot): array { return array_filter(['q' => $q, 'da' => $s['da'] ? '1' : '', 'ot' => $ot ? '1' : '', 'aus' => Auslassen::$auch ? '1' : ''] + $s, static fn(mixed $x): bool => is_string($x) && $x !== ''); }
    /** Schalter „Ohne Termin“; erst, wenn Praxisherz die Termine aus T2med kennt */
    public static function ohneTerminChip(bool $ot, callable $u, array $s): string { return Termine::t2med() ? '<a class="vg-chip' . ($ot ? ' on' : '') . '" href="' . $u(['ot' => !$ot] + $s) . '">Ohne Termin</a>' : ''; }
    private static function ohneTerminZeile(bool $ot, callable $u, array $s): string { return ($c = self::ohneTerminChip($ot, $u, $s)) === '' ? '' : '<nav class="vg-chips" aria-label="Auswahl">' . $c . '</nav>'; }
    public static function ohneTermin(array $in): bool { return ($in['ot'] ?? '') === '1' && Termine::t2med(); }
    /** Ausgelassene weg, nächster Termin dazu. @return array{0:list<array<string,mixed>>, 1:int} */
    public static function eingrenzen(\PraxisherzModul $k, array $l, bool $ohneTermin): array {
        [$l, $weg] = Auslassen::liste($l); $l = Termine::dazu($k, $l);
        return [$ohneTermin ? array_values(array_filter($l, static fn(array $x): bool => $x['termin'] === '')) : $l, $weg];
    }
    /** Knöpfe unter der Liste: Angehakte in den Recall oder auf die Anrufliste. '' = kein Recht oder nichts da */
    public static function uebergabe(\PraxisherzModul $k, array $l, array $felder): string {
        if (!$l || !Uebergabe::darf($k)) return '';
        $wahl = '<option value="">Bitte wählen</option>'; foreach (Uebergabe::anlaesse($k) as $id => $name) $wahl .= '<option value="' . $id . '">' . self::h($name) . '</option>';
        return self::form('uebergeben', $felder, '<label>Anlass<select name="anlass" required>' . $wahl . '</select></label><button class="primary" name="ziel" value="recall">In den Recall</button><button class="secondary" name="ziel" value="anruf">Auf die Anrufliste</button>', 'aw-sform aw-uebergabe', ' id="aw-uebergabe"')
            . '<p class="muted">Gilt für die Angehakten. Bitte nur bei medizinischem Anlass, nie nur wegen einer Ziffer. Eine Nachricht geht nur an Patienten, die Erinnerungen zugestimmt haben; die anderen stehen dort unter „Ohne Ja“.</p>';
    }
    /** Zurück zur selben Suche oder Liste */
    public static function heim(array $in): string {
        $l = is_string($in['l'] ?? null) && isset(self::alleListen()[$in['l']]); $f = array_filter(array_intersect_key($in, $l ? ['q' => 1, 'l' => 1, 'g' => 1, 'sort' => 1, 'ot' => 1, 'aus' => 1] : ['q' => 1, 'g' => 1, 'i' => 1, 'v' => 1, 'z' => 1, 'art' => 1, 'da' => 1, 'ot' => 1, 'aus' => 1]), static fn(mixed $x): bool => is_string($x) && $x !== '' && strlen($x) <= 200);
        return ($l ? '/patienten/listen?' : '/patienten/suche?') . http_build_query($f);
    }

    /** @param list<array<string,mixed>> $l @param callable(array<string,mixed>):list<string> $spalten fertiges HTML */
    private static function tabelle(array $l, string $q, array $kopf, callable $spalten, string $leer, array $dazu, string $uebergabe = ''): string {
        if (!$l) return \PraxisherzModul::leer('haken', $leer);
        $tm = isset($l[0]['termin']); $haken = $uebergabe !== '';
        $namen = Personen::namen(array_column($v = array_slice($l, 0, self::ZEIGEN), 'nr'));
        $o = '<p class="muted aw-treffer">' . Zahl::tausend(count($l)) . (count($l) === 1 ? ' Patient' : ' Patienten') . (count($l) > self::ZEIGEN ? ', die ersten ' . self::ZEIGEN : '') . '</p><div class="aw-rolle"><table class="aw-tab aw-leute"><thead><tr>' . ($haken ? '<th class="aw-wahlfeld"><input type="checkbox" data-aw-alle aria-label="Alle anhaken"></th>' : '') . '<th>Patient</th><th>Alter</th>' . implode('', array_map(static fn(string $t): string => '<th>' . $t . '</th>', $kopf)) . ($tm ? '<th>Nächster Termin</th>' : '') . '</tr></thead><tbody data-tasten-liste>';
        foreach ($v as $x) {
            $p = $namen[$x['nr']] ?? null;
            $name = Personen::name($p, $x['kennung']); $weg = isset($x['weg']);
            $o .= '<tr>' . ($haken ? '<td class="aw-wahlfeld">' . ($weg ? '' : '<input type="checkbox" form="aw-uebergabe" name="p[]" value="' . $x['kennung'] . '" aria-label="' . self::h($name) . ' anhaken">') . '</td>' : '') . '<td><a href="' . self::a('/patienten?' . http_build_query(['q' => $q, 'b' => 'quartal', 'p' => $x['kennung']] + $dazu)) . '#aw-patient"><strong>' . self::h($name) . '</strong></a> <small class="muted">Nr. ' . self::h($x['nr']) . '</small>' . ($weg ? ' <span class="tag opt">nicht mehr bei uns</span>' : '') . '</td><td data-t="Alter">' . (Personen::alter($p['geburt'] ?? '') ?? '–') . '</td>' . implode('', array_map(static fn(string $t, string $n): string => '<td' . ($n !== '' ? ' data-t="' . $n . '"' : '') . '>' . $t . '</td>', $spalten($x), $kopf)) . ($tm ? '<td data-t="Nächster Termin">' . ($x['termin'] === '' ? '–' : Quartal::tag($x['termin'])) . '</td>' : '') . '</tr>';
        }
        return $o . '</tbody></table></div>' . ($tm ? '<p class="muted aw-stand">' . Termine::satz() . '</p>' : '') . $uebergabe;
    }

    /** @return list<array<string,mixed>> */
    public static function liste(\PraxisherzModul $k, string $q, string $liste): array {
        $aus = [];
        if ($liste === 'hzv') {      // nicht aus den Fragen: Bei Chronikern steht dort nur die Frage nach der Kontrolle
            foreach (Patienten::jeder($k) as $n => $p) {
                $v = array_values(array_filter($p['hzv'] ?? [], static fn(array $x): bool => $x[1] !== 'vertretung' && $x[2] <= $q)); $tag = ''; $da = false; if (!$v) continue;
                foreach ($p['faelle'] as $f) foreach ($f['l'] as $e) { $tag = max($tag, $e[0]); $da = $da || $f['q'] === $q; }
                if (!$da) $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr'], 'zuletzt' => $tag, 'text' => implode(', ', array_map(static fn(array $x): string => (new Gruppen())->vertrag($x[0]), $v))];
            }
        } elseif (($regel = self::alleListen()[$liste][1] ?? '') !== '') {
            foreach (Patienten::treffer($k, $q) as $n => $x) foreach ($x['alle'] as $h) if ($h['kennung'] === $regel) $aus[] = ['kennung' => (string)$n, 'nr' => $x['nr'], 'zuletzt' => $x['tag'], 'text' => $h['grund'] ?? ''];
        } else {
            $grenze = Quartal::minus($q, 2); $paket = Patienten::paket(); $ist = []; foreach (self::auf($paket, ['@dmp']) as $z) foreach (['ebm', 'hzv', 'goae'] as $b) $ist[$b][Patientenhinweise::norm($z, $b)] = true;
            foreach (Patienten::jeder($k) as $n => $p) {
                $tag = ''; $dok = '';
                foreach ($p['faelle'] as $f) if ($f['q'] <= $q) foreach ($f['l'] as $e) { $tag = max($tag, $e[0]); foreach ($e[2] as $z) if (isset($ist[$f['b']][Patientenhinweise::norm((string)$z, $f['b'])])) $dok = max($dok, $f['q']); }
                $alt = []; foreach ($p['dmp'] ?? [] as [$prog, $wann]) if (max($wann, $dok) <= $grenze) $alt[] = (self::DMP[$prog] ?? 'DMP') . ', zuletzt ' . Quartal::kurz($wann);
                if (!isset($p['dmp']) && $dok !== '' && $dok <= $grenze) $alt[] = 'zuletzt ' . Quartal::kurz($dok);
                if ($alt) $aus[] = ['kennung' => (string)$n, 'nr' => (string)$p['nr'], 'zuletzt' => $tag, 'text' => implode('; ', $alt)];
            }
        }
        usort($aus, static fn(array $a, array $b): int => [$b['zuletzt'], $a['nr']] <=> [$a['zuletzt'], $b['nr']]);
        return $aus;
    }
    private static function reiter(string $q, string $w): string {
        $o = '<nav class="vg-reiter" aria-label="Liste">';
        foreach (self::alleListen() as $id => [$t]) $o .= '<a class="vg-tab" href="' . self::a('/patienten/listen?' . http_build_query(['q' => $q, 'l' => $id])) . '"' . ($id === $w ? ' aria-current="page"' : '') . '>' . $t . ($id === 'ohne-termin' && ($n = DmpListe::zahl()) > 0 ? '<span class="n">' . Zahl::tausend($n) . '</span>' : '') . '</a>';
        return $o . '</nav>';
    }
    public static function listen(\PraxisherzModul $k, array $in): string {
        $q = self::quartalWahl($k, $in['q'] ?? null); $w = isset(self::alleListen()[$in['l'] ?? '']) ? $in['l'] : 'chroniker'; [$titel, $regel, $satz] = self::alleListen()[$w];
        $grund = $regel !== '' ? (Patienten::lage($q)[$regel] ?? 'gibt es für diese Fachrichtung nicht') : '';
        if ($w === 'chroniker') return self::kopfzeile('/patienten') . self::unter('/patienten/listen') . self::lagezeile($q, '/patienten/listen') . '<section class="card aw-chron">' . self::reiter($q, $w) . ChronikerListe::zeigen($k, $q, $in) . '</section>';
        if ($w === 'vorsorge') return self::kopfzeile('/patienten') . self::unter('/patienten/listen') . self::lagezeile($q, '/patienten/listen') . '<section class="card">' . self::reiter($q, $w) . VorsorgeListe::zeigen($k, $q, $in) . '</section>';
        if ($w === 'ohne-termin') return self::kopfzeile('/patienten') . self::unter('/patienten/listen') . self::lagezeile(Quartal::laufend(), '/patienten/listen') . '<section class="card aw-chron">' . self::reiter($q, $w) . DmpListe::zeigen($k) . '</section>';
        $o = self::kopfzeile('/patienten') . self::unter('/patienten/listen') . self::lagezeile($q, '/patienten/listen') . '<section class="card">' . self::reiter($q, $w) . '<h2>' . $titel . '</h2><p class="muted">' . $satz . '</p>';
        if ($grund !== '') return $o . \PraxisherzModul::leer('info', 'Nicht prüfbar: ' . self::h($grund) . '.') . '</section>';
        $ot = self::ohneTermin($in); [$l, $weg] = self::eingrenzen($k, self::liste($k, $q, $w), $ot); $feld = array_filter(['q' => $q, 'l' => $w, 'ot' => $ot ? '1' : '', 'aus' => Auslassen::$auch ? '1' : '']);
        $u = static fn(array $x): string => self::a('/patienten/listen?' . http_build_query(array_filter(array_map(static fn(mixed $y): string => $y === true ? '1' : (string)$y, $x + $feld))));
        return $o . self::ohneTerminZeile($ot, $u, []) . Auslassen::satz($weg, $u(['aus' => !Auslassen::$auch])) . self::tabelle($l, $q, ['Zuletzt hier', ['dmp' => 'Programm', 'hzv' => 'Vertrag', 'palliativ' => 'Dauerdiagnose'][$w] ?? ''], static fn(array $x): array => [$x['zuletzt'] === '' ? '–' : Quartal::tag($x['zuletzt']), self::h($x['text'])], 'Niemand auf dieser Liste.', $regel !== '' ? ['l' => $w] : [], $w === 'palliativ' ? '' : self::uebergabe($k, $l, $feld)) . '</section>';
    }
}
