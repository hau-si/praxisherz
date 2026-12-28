<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Karte „Ärzte und Qualifikationen“ der Einstellungen (nur Admin): je Arzt und für die Praxis Haken mit Zeitraum, dazu Vorschläge aus den Abrechnungsnachweisen. */
final class QualifikationAnsicht extends Ansicht {
    public const ORT = '/einstellungen#qualifikationen';
    public static function stand(): string {
        $s = Qualifikationen::stand(); $n = count($s['praxis']) + array_sum(array_map(static fn(array $a): int => count($a['q']), $s['aerzte']));
        return ($n === 0 ? 'noch nichts eingetragen' : $n . ($n === 1 ? ' Eintrag' : ' Einträge')) . ($s['fertig'] ? ', vollständig' : '');
    }
    public static function link(string $text = 'Ärzte und Qualifikationen'): string { return '<a href="' . self::a(self::ORT) . '">' . self::h($text) . '</a>'; }

    /** Stand einer Angabe, die von hier kommt, für ihre alte Stelle. @param array<string,mixed> $a alle Angaben @param array<string,string> $wer Verträge, die danach fragen */
    public static function verweis(string $n, string $name, array $a, array $wer): string {
        $w = static fn(mixed $x): string => match (true) { $x === null => 'noch offen', is_bool($x) => $x ? 'ja' : 'nein', is_float($x) => number_format($x, 2, ',', '.') . ' €', default => (string)$x };
        $je = []; foreach ($wer as $v => $kurz) $je[$w($a["$n.$v"] ?? $a[$n] ?? null)][] = $kurz;
        $t = count($je) < 2 ? $w($wer ? $a[$n . '.' . array_key_first($wer)] ?? $a[$n] ?? null : $a[$n] ?? null) : implode(', ', array_map(static fn(string $x, array $l): string => $x . ' (' . implode(', ', $l) . ')', array_map('strval', array_keys($je)), $je));
        return '<div class="aw-feld aw-verweis" id="f-' . self::h($n) . '"><b>' . self::h($name) . ': ' . self::h($t) . '</b><small class="muted">Steht unter ' . self::link() . '.</small></div>';
    }

    public static function karte(\PraxisherzModul $k, array $in): string {
        $liste = Qualifikationen::liste(); if (!$liste) return '<p class="muted">Zuerst oben Fachrichtung und Verträge wählen.</p>';
        $s = Qualifikationen::stand(); $auf = is_string($in['qo'] ?? null) ? $in['qo'] : ''; $arzt = array_filter($liste, static fn(array $x): bool => $x['ebene'] !== 'praxis'); $praxis = array_diff_key($liste, $arzt); $hzv = array_filter(array_column($liste, 'hzv')) !== [];
        $o = '<p class="hilfe-zeile muted"><span>Haken setzen, wie es ' . ($hzv ? 'KV bzw. HÄVG' : 'die KV') . ' bestätigt ' . ($hzv ? 'haben' : 'hat') . '. Ohne Datum gilt der Haken für alle Quartale.</span>'
            . \PraxisherzModul::hilfe('Zuschläge und Hinweise je Patient richten sich nach dieser Liste.' . ($hzv ? "\n\nKV und HZV sind zwei verschiedene Dinge: Was die KV genehmigt hat, müssen Sie dem Hausärzteverband (HÄVG) trotzdem melden, und umgekehrt. Deshalb gibt es zwei Haken." : '') . "\n\nHat es ein Arzt der Praxis, zählt es für die Praxis." . ($hzv ? ' Bei der HZV zählt es nur, wenn dieser Arzt an dem Vertrag teilnimmt oder der Vertrag auch Praxispartner gelten lässt. Verlangt ein Vertrag es je Arzt, steht das dabei.' : '') . "\n\nLäuft etwas ab, zählt es danach nicht mehr. Ein Zuschlag für das ganze Quartal zählt schon in dem Quartal nicht mehr, in dem es endet.") . '</p>';
        $o .= self::nachweis($s, $in); self::$imDmp = self::zaehlen($k);
        foreach ($s['aerzte'] as $a => $x) $o .= self::block((string)$a, $x['name'], $x['q'], $arzt, $auf === (string)$a || count($s['aerzte']) === 1, $s);
        $o .= self::neu($k, $s, $auf === 'neu') . self::block(Qualifikationen::PRAXIS, '', $s['praxis'], $praxis, $auf === Qualifikationen::PRAXIS, $s);
        $frueher = array_intersect_key(Angaben::felder(Angaben::vertraege()), $s['frueher']); $f = '';
        foreach ($s['klaeren'] as $id) if (isset($liste[$id])) $f .= '<p class="aw-hin">' . self::h($liste[$id]['name']) . ': Früher stand an einer Stelle ja und an einer anderen nein. Bitte noch einmal beantworten, hier mit dem Haken oder unter <a href="' . self::a('/zuschlaege?ansicht=fragen') . '">Offene Fragen</a>.</p>';
        foreach ($frueher as $n => $x) $f .= '<p class="aw-hin">Früher eingetragen: ' . self::h($x[2]) . ': ' . self::h(str_replace('.', ',', (string)$s['frueher'][$n])) . '. Das gilt, bis die Haken dazu gesetzt sind.</p>';
        return $o . $f . '<div class="aw-qfertig">' . ($s['fertig'] ? '<p><strong>Die Liste ist vollständig.</strong> Was keinen Haken hat, hat die Praxis nicht.</p>' . self::form('qualifikationen-fertig', ['fertig' => '0'], '<button class="secondary">Wieder offen lassen</button>')
            : '<p class="muted">Ohne Haken heißt bis jetzt: noch nicht beantwortet. Haben Sie alles eingetragen, schließen Sie die Liste ab. Dann fragt Praxisherz nicht mehr nach dem Rest.</p>' . self::form('qualifikationen-fertig', ['fertig' => '1'], '<button class="secondary" data-frage="Alles ohne Haken fehlt?">Liste ist vollständig</button>')) . '</div>';
    }

    /** @var array<string,int> Genehmigung → Patienten im Programm; nur mit Hinweisen je Patient */
    private static array $imDmp = [];
    private static function zaehlen(\PraxisherzModul $k): array {
        if (!self::$r['dmp'] || Patienten::stand() === null) return []; $aus = []; $ab = Quartal::minus(Quartal::laufend(), 4); $teil = Qualifikationen::programme();
        foreach (DmpDaten::je($k) as $x) { $da = []; foreach ($x['programme'] as $p) if (!$p['raus'] && $p['letzte'] >= $ab && isset($teil[$p['p']])) $da[$teil[$p['p']]['id']] = true; foreach ($da as $id => $_) $aus[$id] = ($aus[$id] ?? 0) + 1; }
        return $aus;
    }
    /** „Nimmt an diesen DMP teil“: Genehmigungen der KV je Programm */
    private static function dmp(string $wer, array $liste, array $q, array $s): string {
        if (!$liste) return ''; $o = ''; $heute = Quartal::heute(); $bald = DmpStand::plus($heute, 60);
        foreach ($liste as $id => $x) {
            $id = (string)$id; $e = $q[$id]['kv'] ?? null; $n = "q[$id]"; $name = self::h($x['name']); $tag = static fn(string $f, string $was): string => '<input type="date" name="' . $n . '[' . $f . ']" value="' . self::h($e[$f] ?? '') . '" aria-label="' . $name . ', ' . $was . '">'; $bis = $e['bis'] ?? ''; $nein = $s['fertig'] || in_array('kv:' . $id, $s['nein'], true); $anders = false; foreach ($s['aerzte'] as $a => $y) $anders = $anders || (string)$a !== $wer && isset($y['q'][$id]['kv']);
            $klein = array_filter([count($x['programme']) > 1 ? 'eine Genehmigung für beide' : '', ($z = self::$imDmp[$id] ?? 0) > 0 ? ($z === 1 ? 'ein Patient' : Zahl::tausend($z) . ' Patienten') . ' im Programm' : '', $e === null && !$nein && !$anders ? 'noch nicht beantwortet' : '']);
            $warn = $bis === '' ? '' : ($bis < $heute ? 'Seit dem ' . Quartal::tag($bis) . ' abgelaufen.' : ($bis <= $bald ? 'Endet am ' . Quartal::tag($bis) . '. Schon verlängert?' : ''));
            $o .= '<tr id="q-' . self::h($wer) . '-' . self::h($id) . '"><td><b>' . $name . '</b>' . ($klein ? '<small class="muted">' . implode(' · ', $klein) . '</small>' : '') . ($warn !== '' ? '<span class="dm-mild">' . self::ico('warnung') . $warn . '</span>' : '') . ($x['kinder'] ? '<label class="check dm-kind aw-mehr"><input type="checkbox" name="' . $n . '[kinder]" value="1"' . (($e['kinder'] ?? false) === true ? ' checked' : '') . '> auch Kinder und Jugendliche</label>' : '') . '</td>'
                . '<td class="aw-qk"><label class="aw-qh"><input type="checkbox" name="' . $n . '[kv]" value="1"' . ($e !== null ? ' checked' : '') . ' aria-label="' . $name . ', nimmt teil"><span>nimmt teil</span></label></td><td class="aw-qd"><span>seit</span>' . $tag('ab', 'seit') . '</td><td class="aw-qd"><span>bis</span>' . $tag('bis', 'bis') . '</td></tr>';
        }
        return '<section class="dm-arzt"><div class="kartenkopf"><h3>Nimmt an diesen DMP teil</h3>' . \PraxisherzModul::hilfe("Die KV genehmigt die Teilnahme je Arzt und je Betriebsstätte, sie gilt ab dem Zugang des Bescheids. Dazu kann eine Pflicht zur Fortbildung gehören.\n\nTragen Sie „bis“ ein, wenn die Genehmigung befristet ist. Praxisherz erinnert 60 Tage vorher.\n\nOhne Datum gilt der Haken schon länger und weiter.") . '</div><p class="muted">Haken setzen, wie es die KV genehmigt hat. Nur für diese Programme schlägt Praxisherz Patienten zum Ansprechen vor.</p><table class="aw-qt"><thead><tr><th>Programm</th><th>nimmt teil</th><th>seit</th><th>bis</th></tr></thead><tbody>' . $o . '</tbody></table></section>';
    }
    /** @param array<string,array> $q Einträge @param array<string,array> $liste @param array<string,mixed> $s ganzer Stand */
    private static function block(string $wer, string $name, array $q, array $liste, bool $auf, array $s): string {
        $praxis = $wer === Qualifikationen::PRAXIS; $n = count(array_intersect_key($q, $liste)); $titel = Qualifikationen::name($wer, ['aerzte' => [$wer => ['name' => $name]]]); if (!$liste) return '';
        $f = $praxis ? '' : '<label>Name des Arztes<input name="name" maxlength="60" list="aw-qaerzte" autocomplete="off" value="' . self::h($name) . '"></label>'; $hzv = array_filter(array_column($liste, 'hzv')) !== []; $kv = array_filter(array_column($liste, 'kv')) !== [];
        $tafel = static function (array $l) use ($wer, $q, $kv, $hzv): string { $z = ''; foreach ($l as $id => $x) $z .= self::eintrag($wer, (string)$id, $x, $q[$id] ?? [], $kv, $hzv); return '<table class="aw-qt"><thead><tr><th>Bezeichnung</th>' . ($kv ? '<th>KV</th>' : '') . ($hzv ? '<th>HZV</th>' : '') . '<th>gültig ab</th><th>gültig bis</th></tr></thead><tbody>' . $z . '</tbody></table>'; };
        // Wer an keinem Vertrag teilnimmt, braucht nur die Zeilen der KV; der Rest bleibt erreichbar, weil manche Verträge auch den Praxispartner gelten lassen
        $v = Qualifikationen::vertraege(); $nie = !$praxis && $name !== '' && $v && !array_filter($v, static fn(string $w): bool => Qualifikationen::teilnahme($s, $wer, $w) !== false); $nur = $nie ? array_filter($liste, static fn(array $x): bool => $x['kv'] === null) : [];
        if (!$praxis && $name !== '' && $hzv) $f .= self::teilnahme($wer, $s, $nie);
        $dmp = $praxis ? [] : array_filter($liste, static fn(array $x): bool => $x['programme'] !== []); $liste = array_diff_key($liste, $dmp); if ($dmp) $f .= self::dmp($wer, $dmp, $q, $s) . ($liste ? '<h3 class="dm-weitere">Weitere Qualifikationen</h3>' : '');
        if ($liste) $f .= $tafel(array_diff_key($liste, $nur)); if ($nur) $f .= '<details class="aw-mehr"><summary>Nur für die HZV <span class="muted">' . count($nur) . '</span></summary>' . $tafel($nur) . '</details>';
        return '<details class="aw-gruppe aw-qarzt" id="q-' . self::h($wer) . '"' . ($auf ? ' open' : '') . '><summary>' . self::h($titel) . ' <span class="muted">' . $n . '</span></summary>' . self::form('qualifikationen', ['arzt' => $wer, 'mit_liste' => '1'], $f . ($praxis ? self::personal() : '') . '<p><button class="primary">Speichern</button></p>')
            . ($praxis ? '' : self::form('qualifikation-weg', ['arzt' => $wer], '<button class="ib rot" title="Arzt entfernen" aria-label="Arzt entfernen: ' . self::h($titel) . '" data-loeschen="Arzt entfernen?">' . self::ico('loeschen') . '</button>', 'inline aw-gw')) . '</details>';
    }
    /** Nimmt der Arzt an der HZV teil, an welchen Verträgen und seit wann? */
    private static function teilnahme(string $wer, array $s, bool $nie): string {
        $a = $s['aerzte'][$wer]; $je = []; foreach (Regelwerk::qualifikationen(max(Quartal::laufend(), Regelwerk::ab('hzv')[0] ?? ''))['hzv'] as $v => $d) $je[(string)$v] = [$d['kurz'], Qualifikationen::teilnahme($s, $wer, (string)$v), Qualifikationen::teilnahmeBis($s, $wer, (string)$v)]; if (!$je) return '';
        $st = array_column($je, 1); $offen = in_array(null, $st, true); $ab = array_filter($st, 'is_string'); $alle = count($ab) === count($je) && count(array_unique($ab)) === 1 && count(array_unique(array_column($je, 2))) === 1; $art = match (true) { $nie => 'nein', $alle => 'alle', $ab !== [] => 'teil', default => '' };
        $i = 'q-hzv-' . self::h($wer); $tag = static fn(string $n, string $w, string $t): string => '<input type="date" name="' . $n . '" value="' . self::h($w) . '" aria-label="' . self::h($t) . '">';
        $w = static fn(string $n, string $t): string => '<label class="check"><input type="radio" name="hzv" value="' . $n . '"' . ($art === $n ? ' checked' : '') . '> ' . $t . '</label>'; $l = '';
        foreach ($je as $v => [$kurz, $x, $bis]) $l .= '<div class="aw-qv"><label class="check"><input type="checkbox" name="teil[' . self::h($v) . '][an]" value="1"' . (is_string($x) ? ' checked' : '') . '> ' . self::h($kurz) . ($x === null && $ab ? ' (noch offen)' : '') . '</label><label>seit' . $tag("teil[$v][seit]", is_string($x) ? $x : '', $kurz . ', nimmt teil seit') . '</label><label>bis' . $tag("teil[$v][ende]", $bis, $kurz . ', nimmt teil bis') . '</label></div>';
        $satz = match (true) { ($a['pruefen'] ?? false) === true => 'Bitte prüfen: Bisher galten für diesen Arzt alle Verträge der Praxis.', $offen => 'Bitte einmal beantworten. Bis dahin zählen die Haken dieses Arztes für die HZV nicht.', $nie => 'Haken bei der HZV zählen bei diesem Arzt nur, wo der Vertrag auch Praxispartner gelten lässt.', default => '' };
        $ende = static fn(string $t): string => $t === '' ? '' : ' bis ' . Quartal::tag($t);
        $kopf = match ($art) { 'alle' => 'an allen Verträgen der Praxis' . $ende(reset($je)[2]), 'nein' => 'nein', 'teil' => implode(', ', array_map(static fn(array $x): string => $x[0] . $ende($x[2]), array_filter($je, static fn(array $x): bool => is_string($x[1])))), default => 'noch offen' };
        return '<details class="aw-mehr aw-qhzv" id="' . $i . '"' . ($offen || isset($a['pruefen']) ? ' open' : '') . '><summary>Nimmt an der HZV teil: ' . self::h($kopf) . '</summary>' . ($satz === '' ? '' : '<p class="' . ($nie ? 'muted' : 'aw-hin') . '">' . $satz . '</p>') . '<div class="aw-haken" role="radiogroup" aria-label="Nimmt an der HZV teil">' . $w('alle', 'ja, an allen Verträgen der Praxis') . (count($je) > 1 ? $w('teil', 'ja, nur an diesen') : '') . $w('nein', 'nein') . '</div>'
            . '<div class="aw-qalle aw-qv"><label>seit' . $tag('seit', $alle ? (string)reset($ab) : '', 'Nimmt teil seit') . '</label><label>bis' . $tag('ende', $alle ? reset($je)[2] : '', 'Nimmt teil bis') . '</label></div><div class="aw-qteil">' . $l . '</div><p class="muted">Ohne Datum gilt es schon länger und weiter. Ist jemand ausgeschieden, tragen Sie „bis“ ein; frühere Quartale bleiben unverändert.</p></details>';
    }
    /** @param array<string,mixed> $e */
    private static function eintrag(string $wer, string $id, array $x, array $e, bool $kv, bool $hzv): string {
        $n = "q[$id]"; $i = "q-$wer-$id"; $name = self::h($x['name']); $k = $e['kv'] ?? null; $h = $e['hzv'] ?? null; $z = $k ?? $h ?? ['ab' => '', 'bis' => '']; $anders = $k !== null && $h !== null && [$k['ab'], $k['bis']] !== [$h['ab'], $h['bis']];
        $tag = static fn(string $f, string $w, string $was): string => '<input type="date" name="' . $n . '[' . $f . ']" value="' . self::h($w) . '" aria-label="' . $name . ', ' . $was . '">';
        $haken = static fn(string $f, bool $an, string $t): string => '<label class="aw-qh"><input type="checkbox" name="' . $n . '[' . $f . ']" value="1"' . ($an ? ' checked' : '') . ' aria-label="' . $name . ', ' . $t . '"><span>' . $t . '</span></label>';
        // Wofür es zählt
        $fuer = []; if ($x['kv'] !== null) $fuer[] = 'KV: ' . implode(', ', $x['kv']['ziffern']); if ($x['hzv']) $fuer[] = 'HZV: ' . implode(', ', array_column($x['hzv'], 'kurz'));
        $satz = $x['hinweis'] === '' ? [] : [$x['hinweis']]; if ($l = array_column(array_filter($x['hzv'], static fn(array $m): bool => $m['ab'] === 'folge'), 'kurz')) $satz[] = 'Bei ' . implode(', ', $l) . ' zählt es ab dem Quartal nach der Meldung.'; if ($l = array_column(array_filter($x['hzv'], static fn(array $m): bool => $m['partner'] && $m['angabe'] !== ''), 'kurz')) $satz[] = 'Bei ' . implode(', ', $l) . ' genügt es, wenn ein Praxispartner es hat.'; if ($l = array_column(array_filter($x['hzv'], static fn(array $m): bool => $m['je_arzt']), 'kurz')) $satz[] = 'Bei ' . implode(', ', $l) . ' gilt es je Arzt, also nur für dessen Eingeschriebene. Gerechnet werden alle.';
        $mehr = $x['kv'] !== null && ($x['kv']['quelle'] ?? null) !== null ? '<p class="muted">Genehmigung der KV laut ' . ZuschlagAnsicht::quelle($x['kv']['quelle']) . ', ' . self::h($x['kv']['stelle']) . '.</p>' : '';
        if ($x['kv'] !== null && $x['hzv']) $mehr .= '<fieldset><legend>Zeitraum</legend><label class="check"><input type="checkbox" name="' . $n . '[anders]" value="1"' . ($anders ? ' checked' : '') . '> Bei der HZV gilt ein anderes Datum als bei der KV</label><div class="aw-qzwei"><label>HZV gültig ab' . $tag('hab', $anders ? $h['ab'] : '', 'HZV gültig ab') . '</label><label>HZV gültig bis' . $tag('hbis', $anders ? $h['bis'] : '', 'HZV gültig bis') . '</label></div></fieldset>';
        $ohne = $offen = $abweichend = [];
        if ($h !== null) foreach ($x['hzv'] as $v => $m) { $da = Qualifikationen::bei($h, (string)$v); if ($da === false) $ohne[] = $m['kurz']; elseif ($da === null) $offen[] = $m['kurz']; elseif (isset($h['je'][$v])) $abweichend[] = $m['kurz'] . ' ' . self::zeitraum($h['je'][$v]); }
        if ($x['hzv']) {
            $mehr .= '<fieldset><legend>Je Vertrag</legend>';
            foreach ($x['hzv'] as $v => $m) {
                $da = $h === null ? true : Qualifikationen::bei($h, (string)$v); $y = $h['je'][$v] ?? ['ab' => '', 'bis' => '']; $o = ''; $f = $n . '[v][' . self::h((string)$v) . ']';
                $ist = match ($da) { false => 'nein', null => 'offen', default => isset($h['je'][$v]) ? 'datum' : '' };
                foreach (['' => 'gemeldet', 'datum' => 'gemeldet, anderes Datum', 'nein' => 'nicht gemeldet', 'offen' => 'noch offen'] as $w => $t) $o .= '<option value="' . $w . '"' . ($ist === $w ? ' selected' : '') . '>' . $t . '</option>';
                $mehr .= '<div class="aw-qv"><label>' . self::h($m['kurz']) . '<select name="' . $f . '[st]" aria-label="' . $name . ', ' . self::h($m['kurz']) . '">' . $o . '</select></label><label class="aw-qd">gültig ab' . $tag('v][' . self::h((string)$v) . '][ab', $y['ab'], self::h($m['kurz']) . ' gültig ab') . '</label><label class="aw-qd">gültig bis' . $tag('v][' . self::h((string)$v) . '][bis', $y['bis'], self::h($m['kurz']) . ' gültig bis') . '</label></div>';
            }
            $mehr .= '</fieldset>';
        }
        if ($x['geraet']) $mehr .= '<label>Gerät<select name="' . $n . '[geraet]"><option value="">eigenes Gerät</option><option value="gemeinschaft"' . (($e['geraet'] ?? '') === 'gemeinschaft' ? ' selected' : '') . '>Gerätegemeinschaft</option></select></label>';
        $nach = ($ohne ? '<small class="aw-qnach">' . self::h(self::nachmelden($ohne)) . '</small>' : '') . ($abweichend ? '<small>' . self::h('Anderes Datum: ' . implode(', ', $abweichend)) . '</small>' : '') . ($offen ? '<small>' . self::h('Noch offen bei ' . implode(', ', $offen) . '.') . '</small>' : '');
        return '<tr id="' . $i . '"><td><b>' . $name . '</b><small class="muted">' . self::h(implode(' · ', $fuer)) . '</small>' . ($satz ? '<small class="muted">' . self::h(implode(' ', $satz)) . '</small>' : '') . $nach . ($mehr !== '' ? '<details class="aw-mehr"' . ($anders ? ' open' : '') . '><summary>Mehr</summary>' . $mehr . '</details>' : '') . '</td>'
            . ($kv ? '<td class="aw-qk">' . ($x['kv'] !== null ? $haken('kv', $k !== null, 'KV') : '') . '</td>' : '') . ($hzv ? '<td class="aw-qk">' . ($x['hzv'] ? $haken('hzv', $h !== null, 'HZV') : '') . '</td>' : '')
            . '<td class="aw-qd"><span>ab</span>' . $tag('ab', $z['ab'], 'gültig ab') . '</td><td class="aw-qd"><span>bis</span>' . $tag('bis', $z['bis'], 'gültig bis') . '</td></tr>';
    }
    /** VERAH und PCM hängen an Wochenstunden und stehen deshalb bei den HZV-Pauschalen; hier nur der Stand */
    private static function personal(): string {
        $f = Angaben::felder(Angaben::vertraege()); $a = Angaben::dauerhaft(); $o = [];
        foreach (['verah_std' => 'VERAH', 'pcm_std' => 'PCM oder PA'] as $n => $t) if (isset($f[$n])) $o[] = $t . ': ' . (isset($a[$n]) ? ($f[$n][5][$a[$n]] ?? $a[$n]) . ($a[$n] === '0' ? '' : ' Wochenstunden') : 'noch offen');
        return $o ? '<p class="muted">' . self::h(implode('. ', $o)) . '. Ändern unter <a href="' . self::a('/einstellungen#hzvpauschalen') . '">HZV-Pauschalen</a>.</p>' : '';
    }
    private static function neu(\PraxisherzModul $k, array $s, bool $auf): string {
        $da = array_column($s['aerzte'], 'name'); $namen = array_map(static fn(array $z): string => Einst::name((string)$z['kuerzel']), Speicher::zeilen("SELECT DISTINCT kuerzel FROM anteile WHERE art = 'arzt' ORDER BY kuerzel LIMIT 50"));
        $l = array_values(array_diff(array_unique([...$namen, ...array_column($k->personen(), 'name')]), $da));
        return '<datalist id="aw-qaerzte">' . implode('', array_map(static fn(string $n): string => '<option value="' . self::h($n) . '">', $l)) . '</datalist><details class="aw-gruppe" id="q-neu"' . ($auf || !$s['aerzte'] ? ' open' : '') . '><summary>' . self::ico('plus') . 'Arzt hinzufügen</summary>'
            . self::form('qualifikationen', ['arzt' => ''], '<label>Name des Arztes<input name="name" maxlength="60" list="aw-qaerzte" autocomplete="off" required></label><p><button class="primary">Hinzufügen</button></p>') . '</details>';
    }
    private static function zeitraum(array $z): string { return ($z['ab'] === '' ? 'ohne Datum' : 'ab ' . Quartal::tag($z['ab'])) . ($z['bis'] === '' ? '' : ' bis ' . Quartal::tag($z['bis'])); }
    /** @param list<string> $kurz */
    private static function nachmelden(array $kurz): string { return 'Bei ' . implode(', ', $kurz) . ' nicht gemeldet. Vielleicht nachmelden?'; }

    // ---- Aus den Abrechnungsnachweisen
    private static function nachweis(array $s, array $in): string {
        $aerzte = array_map('strval', array_keys($s['aerzte'])); $wahl = static fn(string $f): string => is_string($in[$f] ?? null) && in_array($in[$f], $aerzte, true) ? $in[$f] : '';
        $arzt = $wahl('qa') ?: (count($aerzte) === 1 ? $aerzte[0] : BescheidTeile::einziger()); $n = Qualifikationen::nachweise($arzt); if (!$n['arzt'] && !$n['partner'] && !$n['praxis'] && !$n['mehrere']) return ''; $rest = array_values(array_diff($aerzte, [$arzt])); $partner = $wahl('qp') ?: ($arzt !== '' && count($rest) === 1 ? $rest[0] : ''); if ($partner === $arzt) $partner = '';
        $kopf = '<p class="muted">' . ($n['quartal'] === '' ? '' : self::h(implode(', ', $n['von'])) . ', Stand ' . Quartal::name($n['quartal']) . '. ') . 'Übernommen wird nur, was Sie anhaken, und nur für die HZV.</p>'; $chips = '';
        if (count($aerzte) > 1) {
            $reihe = static function (string $text, string $f, string $an, array $l, array $sonst) use ($s): string { $o = '<p class="aw-qwer"><span>' . $text . '</span>'; foreach ($l as $a) $o .= '<a class="vg-chip' . ($a === $an ? ' on' : '') . '"' . ($a === $an ? ' aria-current="true"' : '') . ' href="' . self::a('/einstellungen?' . http_build_query([$f => $a] + array_filter($sonst)) . '#qualifikationen') . '">' . self::h(Qualifikationen::name($a, $s)) . '</a>'; return $o . '</p>'; };
            $chips = $reihe($n['mehrere'] ? 'Für welchen Arzt?' : 'Wessen Nachweis ist es?', 'qa', $arzt, $aerzte, []) . ($arzt !== '' && $n['partner'] && $rest ? $reihe('Wer ist der Praxispartner?', 'qp', $partner, $rest, ['qa' => $arzt]) : '');
        }
        $l = Qualifikationen::vorschlaege($arzt, $partner); $f = ''; $an = 0;
        foreach ($l as $x) {
            $t = self::zeitraum(...); $an += $x['wahl'] ? 1 : 0; $je = $offen = [];
            foreach ($x['kurz'] as $v => $kurz) { if (isset($x['neu']['je'][$v])) $je[] = $kurz . ' ' . $t($x['neu']['je'][$v]); if (Qualifikationen::bei($x['neu'], (string)$v) === null) $offen[] = $kurz; }
            $war = $x['gegen'] ? ' · bisher anders eingetragen bei ' . implode(', ', $x['gegen']) : '';
            $f .= '<input type="hidden" name="p[' . self::h($x['id']) . ']" value="' . Qualifikationen::pruefwert($x) . '"><label class="check"><input type="checkbox" name="w[]" value="' . self::h($x['id']) . '"' . ($x['wahl'] ? ' checked' : '') . '><span><b>' . self::h($x['name']) . ', ' . $t($x['neu']) . '</b><small>' . self::h(Qualifikationen::name($x['wer'], $s) . ' · ' . ($x['alt'] === null ? 'noch kein Haken' : 'eingetragen ist: ' . $t($x['alt'])) . $war . ' · gemeldet bei ' . implode(', ', $x['bei'])) . '</small>' . ($je ? '<small>' . self::h('Anderes Datum: ' . implode(', ', $je)) . '</small>' : '') . ($offen ? '<small>' . self::h('Kein Nachweis eingelesen von ' . implode(', ', $offen) . '. Das bleibt offen.') . '</small>' : '')
                . ($x['ohne'] ? '<small class="aw-qnach">' . self::h(self::nachmelden($x['ohne'])) . '</small>' : '') . ($x['kv'] ? '<small>Bei der KV steht hier noch nichts. Den Haken für die KV setzen Sie selbst.</small>' : '') . '</span></label>';
        }
        if ($n['mehrere'] && $n['offen'] > 0) $chips .= '<p class="aw-hin">Bei Nachweisen von ' . ($n['offen'] === 1 ? 'einem Arzt' : $n['offen'] . ' Ärzten') . ' steht noch nicht fest, zu wem sie gehören. <a href="' . self::a('/bescheide#vergleich') . '">Unter Bescheide wählen</a></p>';
        $leer = match (true) { $n['mehrere'] && !$aerzte => '<p>Bitte zuerst unten die Ärzte hinzufügen, denen die Nachweise gehören.</p>', $n['mehrere'] && $arzt === '' => '<p>Bitte den Arzt wählen.</p>', $n['mehrere'] && !$n['arzt'] && !$l => '<p class="muted">Zu diesem Arzt gibt es keinen Nachweis.</p>', !$aerzte && ($n['arzt'] || $n['partner']) => '<p>Bitte zuerst unten den Arzt hinzufügen, dem der Nachweis gehört.</p>', $arzt === '' && $n['arzt'] => '<p>Bitte wählen, wessen Nachweis es ist.</p>', !$l => '<p class="muted">Alles stimmt mit den Nachweisen überein.</p>', default => '' };
        return '<details class="aw-gruppe" id="q-nachweis"' . ($l || $leer !== '' && !str_contains($leer, 'muted') ? ' open' : '') . '><summary>' . self::ico('dokument') . 'Aus den Abrechnungsnachweisen <span class="muted">' . (count($l) ?: '') . '</span></summary>' . $kopf . $chips . $leer
            . ($l ? self::form('qualifikationen-nachweis', ['arzt' => $arzt, 'partner' => $partner], '<fieldset class="aw-werte"><legend>' . $an . ' von ' . count($l) . ' angehakt</legend>' . $f . '</fieldset><p><button class="primary mit-icon">' . self::ico('haken') . '<span>Angehakte übernehmen</span></button></p>') : '') . '</details>';
    }
}
