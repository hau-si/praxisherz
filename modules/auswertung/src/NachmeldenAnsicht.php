<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Reiter „Nachmelden“: Aufgaben aus der Richtigstellungsmitteilung und den HZV-Nachweisen, je Patient und Quartal eine Zeile. Nur mit dem Recht „patienten“. Namen stehen nur in der Seite; in der Adresse steht höchstens ein Prüfwert. */
final class NachmeldenAnsicht extends PatientenAnsicht {
    private const BEREICHE = ['offen' => 'Offen', 'fertig' => 'Erledigt'];
    private const TITEL = ['hzv' => 'In der HZV nachmelden', 'chroniker' => 'Chronikerpauschale gestrichen', 'abgelehnt' => 'Abgelehnt, bitte prüfen', 'einschreibung' => 'Einschreibung prüfen'];
    public const NAECHSTER = ' Hier ist der nächste Patient.';
    /** Abschnitte der Liste */
    private const TEILE = ['In der HZV nachmelden', 'Abgelehnt, bitte prüfen', 'Kleine Beträge, unter einem Euro'];
    private const MARKE = ['chroniker' => 'Chroniker', 'abgelehnt' => 'HZV-Nachweis', 'einschreibung' => 'Einschreibung'];
    /** Bis zu diesem Betrag (Cent) steht ein Patient unten bei den kleinen Beträgen */
    private const KLEIN = 100;

    /** @return array<string, array{q:string, kennung:string, nr:string, teile:list<array<string,mixed>>, ganz:bool, klein:bool, betrag:int, teil:int}> je Patient und Quartal, das Wichtigste zuerst */
    private static function gruppen(\PraxisherzModul $k, string $b): array {
        $l = [];
        foreach (Nachmelden::liste($k) as $a) if (($a['stand'] === 'offen') === ($b === 'offen')) {
            $x = &$l[$a['quartal'] . '.' . $a['kennung']]; $x ??= ['q' => $a['quartal'], 'kennung' => $a['kennung'], 'nr' => $a['nr'], 'teile' => [], 'ganz' => false, 'klein' => true, 'betrag' => 0];
            $x['teile'][] = $a; $x['ganz'] = $x['ganz'] || $a['ganz']; $x['betrag'] += $a['betrag']; $x['klein'] = $x['klein'] && !$a['ganz'] && $a['betrag'] < self::KLEIN && !in_array(null, array_column($a['gop'], 1), true); unset($x);
        }
        foreach ($l as &$x) $x['teil'] = $x['klein'] ? 2 : (in_array('hzv', array_column($x['teile'], 'art'), true) ? 0 : 1); unset($x);
        uasort($l, static fn(array $x, array $y): int => [$x['teil'], $y['ganz'], $y['betrag'], $y['q'], $x['nr']] <=> [$y['teil'], $x['ganz'], $x['betrag'], $x['q'], $y['nr']]);
        return $l;
    }
    private static function weg(string $b, string $p = ''): string { return '/patienten/nachmelden?' . http_build_query(['b' => $b] + ($p !== '' ? ['p' => $p] : [])) . ($p !== '' ? '#aw-patient' : ''); }

    public static function nachmelden(\PraxisherzModul $k, array $in): string {
        $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'offen'; $je = ['offen' => self::gruppen($k, 'offen'), 'fertig' => self::gruppen($k, 'fertig')]; $alle = $je[$b]; $p = isset($alle[$in['p'] ?? '']) ? (string)$in['p'] : ''; $aktiv = $p !== '' ? $p : (string)(array_key_first($alle) ?? '');
        $o = self::kopfzeile('/patienten') . self::unter('/patienten/nachmelden');
        if (!$je['offen'] && !$je['fertig']) return $o . self::fehlende() . '<section class="card">' . \PraxisherzModul::leer('liste', 'Nichts nachzumelden. Aufgaben entstehen hier aus ' . (isset(Regelwerk::bescheid()['richtig']) ? 'der Richtigstellungsmitteilung der KV, die dem Honorarbescheid beiliegt, und aus ' : '') . 'abgelehnten Leistungen in den HZV-Nachweisen.', self::$r['betraege'] && self::$r['einlesen'] ? '<a class="button secondary" href="' . self::a('/bescheide') . '">Bescheide einlesen</a>' : '') . '</section>';
        $namen = Personen::namen(array_values(array_unique(array_column($alle, 'nr')))); $o .= self::fehlende() . '<div class="aw-pat' . ($p !== '' ? ' mit-wahl' : '') . '"><aside class="vg-spalte"><div class="vg-kopf"><h2>Nachmelden und prüfen</h2></div><div class="vg-reiter">';
        foreach (self::BEREICHE as $id => $t) $o .= '<a class="vg-tab" href="' . self::a(self::weg($id)) . '"' . ($id === $b ? ' aria-current="page"' : '') . '>' . $t . '<span class="n">' . Zahl::tausend(count($je[$id])) . '</span></a>';
        $o .= '</div><div class="vg-liste" data-tasten-liste>' . ($alle ? '' : '<p class="vg-leer">' . ($b === 'offen' ? 'Alles erledigt.' : 'Noch nichts erledigt.') . '</p>'); $teil = -1; $mehrere = count(array_unique(array_column($alle, 'teil'))) > 1;
        foreach ($alle as $id => $x) {
            if ($x['teil'] !== $teil) { $teil = $x['teil']; if ($mehrere || $teil === 2) $o .= '<p class="vg-leer">' . self::TEILE[$teil] . '</p>'; }
            $z = $marken = []; foreach ($x['teile'] as $a) { array_push($z, ...self::kurz($a)); if (isset(self::MARKE[$a['art']])) $marken[self::MARKE[$a['art']]] = true; }
            $p0 = $namen[$x['nr']] ?? null; $name = Personen::name($p0, $x['kennung']);
            $o .= '<div class="vg-zeile ' . ($x['ganz'] ? 'rot' : ($x['klein'] ? 'grau' : 'gelb')) . ((string)$id === $aktiv ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . self::a(self::weg($b, (string)$id)) . '"' . ((string)$id === $aktiv ? ' aria-current="true"' : '') . '><span><strong>' . self::h($name) . '</strong><small>'
                . self::h(implode(' · ', array_filter([Quartal::kurz($x['q']), $x['ganz'] ? 'ganzer Fall' : '', implode(', ', array_slice(array_unique($z), 0, 3)) . (count(array_unique($z)) > 3 ? ' …' : '')]))) . '</small></span>' . implode('', array_map(static fn(string $t): string => '<span class="tag">' . $t . '</span>', array_keys($marken))) . '</a>' . self::akte($p0, (string)$x['nr'], $name) . '</div>';
        }
        $o .= '</div></aside><div class="aw-patient" id="aw-patient">';
        return $o . ($aktiv === '' ? '<section class="card">' . \PraxisherzModul::leer('haken', 'Alles erledigt.') . '</section>' : self::karte($k, $alle, $aktiv, $b, $namen)) . '</div></div>';
    }
    /** Wer nicht im Verzeichnis steht: Zahl und Seite im PDF, nie ein Name */
    private static function fehlende(): string {
        $l = []; foreach (Speicher::zeilen("SELECT * FROM bescheide WHERE art IN ('richtig', 'hzv') ORDER BY quartal DESC, art DESC, vertrag, stelle") as $z) if (($t = self::nichtGefunden(json_decode($z['daten'], true)['zuordnung'] ?? null)) !== '') $l[] = '<strong>' . self::h(BescheidAnsicht::titelVon($z)) . ', ' . Quartal::name((string)$z['quartal']) . ':</strong> ' . $t;
        return $l ? '<p class="aw-laufend" role="note">' . self::ico('warnung') . '<span>' . implode('<br>', $l) . '</span></p>' : '';
    }
    /** @param ?array<string,mixed> $z zuordnung aus Bescheid */
    public static function nichtGefunden(?array $z): string {
        if (isset($z['fehler'])) return 'Das Patientenverzeichnis ließ sich nicht lesen. An den Aufgaben hat sich nichts geändert. Bitte das PDF später noch einmal einlesen.';
        if ($z === null || ($z['nicht'] === 0 && $z['da'])) return ''; $n = $z['nicht'];
        if (!$z['da']) return $n === 0 ? '' : 'Es gibt kein Patientenverzeichnis, deshalb entstehen keine Aufgaben. Bitte unter Praxis → Patienten einlesen und das PDF danach noch einmal nehmen.';
        return ($n === 1 ? 'Ein Patient ist' : Zahl::tausend($n) . ' Patienten sind') . ' nicht eindeutig im Verzeichnis zu finden. Bitte im PDF ansehen: Seite ' . implode(', ', $z['seiten']) . '.';
    }

    private static function karte(\PraxisherzModul $k, array $alle, string $id, string $b, array $namen): string {
        $x = $alle[$id]; $q = $x['q']; $p = $namen[$x['nr']] ?? null; $kennung = Patienten::da() ? Patienten::zurNummer($k, $x['nr']) : null; $d = $kennung === null ? null : Patienten::eins($k, $kennung); $t = Nachmelden::vertrag($d, $q); $schluessel = array_map('strval', array_keys($alle)); $i = (int)array_search($id, $schluessel, true);
        $pfeil = static fn(int $j, string $s, string $t): string => isset($schluessel[$j]) ? '<a class="ib" href="' . self::a(self::weg($b, $schluessel[$j])) . '" title="' . $t . '" aria-label="' . $t . '">' . self::ico($s) . '</a>' : '<span class="ib aus" aria-hidden="true">' . self::ico($s) . '</span>';
        $nav = '<span class="muted aw-von">' . ($i + 1) . ' von ' . Zahl::tausend(count($schluessel)) . '</span>' . $pfeil($i - 1, 'zurueck', 'Voriger Patient') . $pfeil($i + 1, 'weiter', 'Nächster Patient');
        $kasse = implode(', ', array_unique(array_filter(array_column($x['teile'], 'kasse')))); $v = $t[0]; foreach ($x['teile'] as $a) if ($v === '' && isset(self::MARKE[$a['art']]) && $a['art'] !== 'chroniker') $v = self::vertragAus($a); $wo = $v !== '' ? 'HZV ' . (new Gruppen())->vertrag($v) : $kasse;
        $info = implode(' · ', array_filter([$p !== null && $p['geburt'] !== '' ? 'geb. ' . Quartal::tag($p['geburt']) : '', 'Nr. ' . $x['nr'], $wo]));
        $o = \PraxisherzModul::patientKarte(['quelle' => $p !== null ? 'telefonbuch' : '', 'nachname' => $p['nachname'] ?? '', 'vorname' => $p['vorname'] ?? '', 'name' => Personen::name($p, $x['kennung']), 'geburtsdatum' => $p['geburt'] ?? '', 'nummer' => $p !== null ? $x['nr'] : '', 'info' => $info, 'modul' => 'auswertung', 'csrf' => self::$csrf, 'vorgang' => $x['kennung']], $nav);
        foreach ($x['teile'] as $a) $o .= '<section class="card" id="nm-' . $a['art'] . '-' . self::h(strtr($a['quelle'], '.', '-')) . '"><h2>' . self::TITEL[$a['art']] . '</h2><p><strong>' . Quartal::name($q) . '</strong>' . (($w = BescheidTeile::zurQuelle((string)$a['quelle'], self::$r['aerzte'])) === '' ? '' : ' <span class="muted">' . (str_starts_with((string)$a['quelle'], 'kv.') ? 'Mitteilung, ' : (str_ends_with($w, '. Nachweis') ? '' : 'Nachweis, ')) . self::h($w) . '</span>') . ($a['ganz'] ? ' <span class="tag err">ganzer Fall gestrichen</span>' : '') . ($a['stand'] === 'offen' && $a['grund'] === 'mehr' ? ' <span class="tag warn">war erledigt, jetzt kamen Leistungen dazu</span>' : '') . '</p>'
            . ($a['stand'] === 'offen' ? '' : '<p class="notice">' . self::stand($a) . '</p>') . match ($a['art']) { 'hzv' => self::hzv($a, $d, $t), 'chroniker' => '<p>' . self::h(self::chroniker($q)) . '</p>' . self::ziffern($a) . '<p class="muted">' . self::FEST . '</p>', default => self::abgelehnt($a, $d) } . self::knoepfe($a, ['b' => $b, 'p' => $id]) . '</section>';
        return $o . ($kennung !== null ? '<p><a href="' . self::a('/patienten?p=' . $kennung . '#aw-patient') . '">Alle Hinweise zu diesem Patienten</a></p>' : '');
    }
    private static function vertragAus(array $a): string { return explode('.', (string)$a['quelle'])[0]; }
    /** Leistung und Grund aus „p3|zu_wenig“, in Worten des Pakets. @return array{0:string, 1:string, 2:string, 3:string} Leistung, Grund ('' = unbekannt), Kennung der Leistung, Kennung des Grunds */
    private static function punkt(array $a, string $s): array {
        [$l, $g] = explode('|', $s . '|'); $x = Regelwerk::nachweise()[self::vertragAus($a)] ?? ['zeilen' => [], 'gruende' => []]; $z = array_column($x['zeilen'], null, 'id')[$l] ?? [];
        return [$l === '' ? 'Leistung' : (Nachmelden::istChroniker(self::vertragAus($a), $z) ? 'Chronikerpauschale' : BescheidWerte::name($l, $x)), array_column($x['gruende'], 'name', 'id')[$g] ?? '', $l, $g];
    }
    /** Was in der Liste unter dem Namen steht: Ziffern oder Leistungen. @return list<string> */
    private static function kurz(array $a): array { $l = array_map('strval', array_keys($a['gop'])); return in_array($a['art'], ['abgelehnt', 'einschreibung'], true) ? array_map(static fn(string $s): string => self::punkt($a, $s)[0], $l) : $l; }
    /** Ein Satz je abgelehnter Leistung. Fester Wortlaut; nennt nie eine Diagnose und fordert nie auf, etwas nicht Gemachtes einzutragen. */
    private static function ablehnung(array $a, string $s): string {
        [$name, $grund, , $g] = self::punkt($a, $s); $t = $name . ' ' . Quartal::kurz($a['quartal']) . ' abgelehnt'; $chr = $name === 'Chronikerpauschale';
        return match (true) {
            $a['art'] === 'einschreibung' => $name . ' ' . Quartal::kurz($a['quartal']) . ' nicht bezahlt: laut Nachweis ' . ($grund !== '' ? $grund : 'nicht eingeschrieben') . '.',
            $g === 'definition' && $chr => "$t: Mit den übermittelten Diagnosen nicht anerkannt. Besteht eine chronische Krankheit, die noch nicht als gesicherte Dauerdiagnose in der Akte steht?",
            $g === 'zu_wenig' => "$t: zu wenige Kontakte im Quartal. Gab es einen Kontakt, der nicht eingetragen ist?",
            $g === 'doppelt' => "$t: $grund. Stimmt der Tag der Leistung?",
            $grund !== '' => "$t: $grund.",
            default => "$t. Den Grund kennt Praxisherz nicht, er steht im Nachweis.",
        };
    }
    private static function abgelehnt(array $a, ?array $d): string {
        $v = self::vertragAus($a); $q = $a['quartal']; $aus = explode('.', $a['quelle'])[1] ?? ''; $o = ''; $fest = false;
        foreach ($a['gop'] as $s => [$n]) {
            [, , $l, $g] = self::punkt($a, (string)$s); $o .= '<p>' . ($n > 1 ? '<strong>' . $n . ' ×</strong> ' : '') . self::h(self::ablehnung($a, (string)$s)) . '</p>'; if ($a['art'] === 'einschreibung' || !in_array($g, ['definition', 'zu_wenig'], true)) continue;
            $x = Nachmelden::verlangt($v, $l, $q, $d); $fest = true; if ($g === 'zu_wenig' && $x['regel'] !== '') $o .= '<p class="muted">' . self::h($x['regel']) . '</p>';
            $jetzt = $g === 'zu_wenig' ? ($x['tage'] === null ? '' : 'In T2med ' . ($x['tage'] === 0 ? 'steht für das ' . Quartal::name($q) . ' kein Kontakt in der HZV.' : ($x['tage'] === 1 ? 'steht für das ' . Quartal::name($q) . ' an einem Tag ein Kontakt' : 'stehen für das ' . Quartal::name($q) . ' an ' . $x['tage'] . ' Tagen Kontakte') . ' in der HZV.' . ($x['genug'] ? ($x['tage'] === 1 && $x['ersatz'] ? ' Mit den Hausbesuchen der VERAH wären das genug.' : ' Das wären genug.') : '')))
                : ($x['diagnose'] ? 'In T2med steht eine gesicherte Diagnose, die zur Chronikerpauschale passen kann. Ob sie genügt, entscheidet der Vertrag.' : '');
            if ($jetzt !== '') $o .= '<p class="aw-laufend" role="note">' . self::ico('info') . '<span>' . $jetzt . '</span></p>';
        }
        if ($a['art'] === 'einschreibung') {
            [$dort, $wie] = Nachmelden::vertrag($d, $q); $name = $dort === '' ? '' : (new Gruppen())->vertrag($dort);
            $o .= '<p>War der Patient im ' . Quartal::name($q) . ' eingeschrieben? Bitte die Teilnahme klären. Ohne Teilnahme zahlt die HZV nicht.</p>' . ($wie === '' ? '' : '<p class="muted">' . match ($wie) { 'fall', 'aktiv', 'vermutlich' => 'In T2med steht der Vertrag ' . self::h($name) . '.', 'spaeter' => 'In T2med beginnt die Teilnahme erst später.', 'vertretung' => 'In T2med steht nur eine Vertretung.', default => 'In T2med steht keine Teilnahme.' } . '</p>');
        }
        return $o . ($fest ? '<p class="muted">' . self::FEST . '</p>' : '') . '<p class="muted">Quelle: HZV-Nachweis ' . self::h((new Gruppen())->vertrag($v)) . ($aus === '' ? '' : ', ' . Quartal::name($aus)) . '</p>' . ($a['stand'] === 'offen' && $a['art'] === 'abgelehnt' ? self::frist($v, $q) : '');
    }
    /** Fester Wortlaut; nennt nie eine Diagnose */
    private static function chroniker(string $q): string { return 'Chronikerpauschale im ' . Quartal::name($q) . ' gestrichen. Bitte prüfen: Dauerdiagnose, Kontakte in den Vorquartalen, chronisch krank eingetragen?'; }
    private static function stand(array $a): string { return ($a['stand'] === 'erledigt' ? 'Erledigt' : 'Nicht nötig: ' . (Nachmelden::GRUENDE[$a['art']][$a['grund']] ?? 'anderer Grund')) . ', ' . self::h($a['wer']) . ', ' . \PraxisherzModul::wann((int)$a['zeit'], true, Quartal::jetzt()); }

    /** Gestrichene Ziffern mit Anzahl; Beträge nur mit dem Recht darauf */
    private static function ziffern(array $a): string {
        if (!$a['gop']) return ''; $o = '<h3>Gestrichen</h3><ul class="aw-gruende">';
        foreach ($a['gop'] as $z => [$n, $c]) $o .= '<li><b>' . $n . ' × ' . self::h((string)$z) . '</b>' . ($c === null || !Zahl::$geld ? '' : ' <span class="muted">' . Zahl::euro(BescheidWerte::nano($c)) . '</span>') . '</li>';
        return $o . '</ul>' . (count($a['gop']) > 1 && Zahl::$geld ? '<p class="muted">Zusammen ' . Zahl::euro(BescheidWerte::nano($a['betrag'])) . '.</p>' : '');
    }
    /** @param array{0:string, 1:string, 2:string} $t Nachmelden::vertrag() */
    private static function hzv(array $a, ?array $d, array $t): string {
        $q = $a['quartal']; $z = array_map('strval', array_keys($a['gop'])); [$vertrag, $wie, $ab] = $t; $name = $vertrag !== '' ? (new Gruppen())->vertrag($vertrag) : ''; $o = '';
        if ($a['vq']) $o .= '<p class="aw-hin">Bei diesem Fall steht in der Mitteilung ein Vorquartal. Bitte dort nachsehen, um welches Quartal es geht.</p>';
        [$spaeter, $seit] = explode('.', $ab . '.');
        $o .= '<p>' . ($name !== '' ? 'HZV-Vertrag ' . ($wie === 'vermutlich' ? 'vermutlich' : 'laut T2med') . ': <strong>' . self::h($name) . '</strong>' . ($wie === 'vermutlich' ? '. Für dieses Quartal ist die Teilnahme in T2med nicht bestätigt.' : '') : ($a['kasse'] !== '' ? 'Kasse laut Mitteilung: <strong>' . self::h($a['kasse']) . '</strong>. ' : '')
            . match ($wie) { 'nein' => 'In T2med steht keine HZV-Teilnahme. Bitte zuerst klären, ob der Patient eingeschrieben war.', 'spaeter' => 'In T2med beginnt die HZV-Teilnahme erst im ' . Quartal::name($seit) . ' (' . self::h((new Gruppen())->vertrag($spaeter)) . '). Bitte zuerst klären, ob der Patient schon eingeschrieben war.', 'vertretung' => 'In T2med steht nur eine Vertretung in der HZV. Bitte zuerst klären, ob der Patient bei Ihnen eingeschrieben war.', default => 'Den HZV-Vertrag bitte in T2med nachsehen.' }) . '</p>';
        $dort = Nachmelden::inHzv($d, $q, $vertrag, $z); $fertig = $dort !== null && $z && !$dort['offen']; $liste = static fn(array $l): string => self::h(implode(', ', $l));
        if ($dort !== null) $o .= '<p class="aw-laufend" role="note">' . self::ico('info') . '<span>' . match (true) {
            !$z => '<strong>In T2med gibt es für dieses Quartal einen HZV-Fall.</strong> Bitte vergleichen, ob alles darin steht.',
            !$fertig => '<strong>In T2med gibt es einen HZV-Fall, darin noch nicht zu sehen: ' . $liste($dort['offen']) . '.</strong>' . ($dort['da'] ? ' Schon dort: ' . $liste($dort['da']) . '.' : '') . ($dort['pauschal'] ? ' Mit den Pauschalen abgegolten: ' . $liste($dort['pauschal']) . '.' : ''),
            $dort['da'] !== [] => '<strong>In der HZV jetzt vorhanden: ' . $liste($dort['da']) . '.</strong>' . ($dort['pauschal'] ? ' Mit den Pauschalen abgegolten: ' . $liste($dort['pauschal']) . '.' : '') . ' Stimmt das, haken Sie die Aufgabe bitte ab.',
            default => '<strong>Vermutlich ist nichts zu tun.</strong> In T2med gibt es einen HZV-Fall, und ' . $liste($dort['pauschal']) . (count($dort['pauschal']) === 1 ? ' ist' : ' sind') . ' dort mit den Pauschalen abgegolten. Stimmt das, haken Sie die Aufgabe bitte ab.' } . '</span></p>';
        $o .= self::ziffern($a);
        if (!$z) {
            $kv = []; foreach ($d['faelle'] ?? [] as $f) if ($f['b'] === 'ebm' && $f['q'] === $q) foreach ($f['l'] as [, , $l]) foreach ($l as $y) $kv[(string)$y] = true; ksort($kv, SORT_STRING); $z = array_map('strval', array_keys($kv));
            $o .= '<p>Welche Ziffern gestrichen wurden, nennt die Mitteilung bei einem ganzen Fall nicht.' . ($z ? ' In T2med stehen in diesem Quartal über die KV: <strong>' . self::h(implode(', ', $z)) . '</strong>.' : '') . '</p>';
        }
        if ($z && $vertrag !== '') {
            $x = Nachmelden::kranz($vertrag, $q, $z); $t = [];
            if ($x['text'] !== '') $t[] = '<strong>In der HZV:</strong> ' . self::h($x['text']) . '.';
            if ($x['kv']) $t[] = 'Laut Ziffernkranz auch bei Eingeschriebenen über die KV: ' . self::h(implode(', ', $x['kv'])) . '. Hier lohnt die Rückfrage bei der KV.';
            if ($x['fremd']) $t[] = 'Nicht im Ziffernkranz: ' . self::h(implode(', ', $x['fremd'])) . '. Bitte im Vertrag nachsehen.';
            if ($t) $o .= '<p>' . implode(' ', $t) . ($x['stand'] === '' ? '' : ' <span class="muted">Stand ' . Quartal::name($x['stand']) . '; für das ' . Quartal::name($q) . ' liegt kein Ziffernkranz vor.</span>') . '</p>';
        }
        if ($vertrag !== '' && ($n = Nachmelden::nachweis($vertrag, $q)) !== '') $o .= '<p class="muted">Im HZV-Nachweis für das ' . Quartal::name($n) . ' stehen Leistungen aus dem ' . Quartal::name($q) . '. Ob dieser Patient dabei ist, speichert Praxisherz nicht.</p>';
        if ($a['stand'] !== 'offen' || $fertig) return $o;
        return $o . '<h3>So geht es</h3><ol>' . ($dort === null ? '<li>In T2med einen HZV-Fall für das ' . Quartal::name($q) . ' anlegen, falls es noch keinen gibt.</li>' : '') . '<li>Die Leistungen in den HZV-Fall übertragen. ' . self::FEST . '</li><li>Mit der nächsten HZV-Abrechnung nachmelden.</li></ol>' . self::frist($vertrag, $q);
    }
    /** Bis wann der Vertrag Nachgereichtes annimmt */
    private static function frist(string $vertrag, string $q): string {
        $f = Nachmelden::frist($vertrag, $q); if ($f === null) return '<p class="muted">Frist bitte im Vertrag nachsehen.</p>';
        return '<p' . ($f['vorbei'] ? ' class="aw-hin"' : '') . '><strong>Frist zum Nachreichen:</strong> ' . $f['quartale'] . ' Quartale nach dem Leistungsquartal, also spätestens mit der HZV-Abrechnung für das ' . Quartal::name($f['bis']) . '.' . ($f['vorbei'] ? ' Sie ist vermutlich vorbei.' : '') . ' ' . \PraxisherzModul::hilfe('Quelle: ' . $f['quelle'] . ".\n\nEs gilt, was im Vertrag steht.") . '</p>';
    }

    /** Ein Klick erledigt; „nicht nötig“ mit einem Grund aus der Liste. $felder: wohin danach */
    private static function knoepfe(array $a, array $felder): string {
        $f = ['nq' => $a['quartal'], 'nk' => $a['kennung'], 'art' => $a['art'], 'nu' => $a['quelle']] + $felder;
        if ($a['stand'] !== 'offen') return '<div class="aw-tun">' . self::form('nachmelden-wieder', $f, '<button class="secondary mit-icon">' . self::ico('zurueck') . '<span>Wieder öffnen</span></button>') . '</div>';
        return '<div class="aw-tun">' . self::form('nachmelden-fertig', $f, '<button class="primary mit-icon">' . self::ico('haken') . '<span>Erledigt</span></button>') . '<details class="aw-wahl aw-weshalb"><summary class="button secondary">Nicht nötig …</summary><div>' . self::gruende($a['art'], $f) . '</div></details></div>';
    }
    private static function gruende(string $art, array $f): string { return implode('', array_map(static fn(string $id, string $t): string => self::form('nachmelden-nicht', ['grund' => $id] + $f, '<button class="secondary">' . $t . '</button>'), array_keys(Nachmelden::GRUENDE[$art]), Nachmelden::GRUENDE[$art])); }

    /** Offene Aufgaben auf der Seite des Patienten, wie die übrigen Fragen dort abhakbar. $dazu: Angaben für den Weg zurück. */
    public static function punkte(\PraxisherzModul $k, string $nr, array $dazu): string {
        $o = '';
        foreach (Nachmelden::zu($k, ltrim($nr, '0')) as $a) if ($a['stand'] === 'offen') {
            $neu = in_array($a['art'], ['abgelehnt', 'einschreibung'], true); $z = array_map('strval', array_keys($a['gop'])); $f = ['nq' => $a['quartal'], 'nk' => $a['kennung'], 'art' => $a['art'], 'nu' => $a['quelle'], 'von' => 'patient'] + $dazu; $chr = $a['art'] === 'chroniker'; $was = self::h(implode(', ', array_unique(self::kurz($a)))) . ' ' . Quartal::kurz($a['quartal']); $knopf = static fn(string $t, string $s): string => '<button class="ib" title="' . $t . '" aria-label="' . $t . '">' . self::ico($s) . '</button>';
            $o .= '<div class="aw-punkt"><details class="aw-hz"' . ($chr || $neu ? ' open' : '') . '><summary><span class="tag err">' . match ($a['art']) { 'chroniker' => 'Gestrichen', 'abgelehnt' => 'Abgelehnt', default => 'HZV' } . '</span>' . ($neu ? '' : self::marken($z)) . '<span class="aw-ftext">' . ($neu ? $was . ($a['art'] === 'abgelehnt' ? ' abgelehnt' : ': Einschreibung prüfen') : ($chr ? 'Chronikerpauschale im ' . Quartal::name($a['quartal']) . ' gestrichen' : ($a['ganz'] ? 'Ganzer KV-Fall' : 'Bei der KV') . ' im ' . Quartal::name($a['quartal']) . ' gestrichen: in der HZV nachmelden?')) . '</span></summary><div class="aw-mehr"><p>'
                . ($neu ? implode('<br>', array_map(static fn(string $s): string => self::h(self::ablehnung($a, $s)), $z)) : ($chr ? self::h(self::chroniker($a['quartal'])) : 'Laut KV ist der Patient in der HZV eingeschrieben.')) . ' <a href="' . self::a(self::weg('offen', $a['quartal'] . '.' . $a['kennung'])) . '">Aufgabe öffnen</a></p><p class="muted">Quelle: ' . ($neu ? 'HZV-Nachweis ' . self::h((new Gruppen())->vertrag(self::vertragAus($a))) : 'Richtigstellungsmitteilung der KV') . '</p></div></details><div class="aw-tun">' . self::form('nachmelden-fertig', $f, $knopf('Erledigt', 'haken'), 'inline')
                . '<details class="aw-wahl aw-weshalb"><summary class="ib" title="Nicht nötig" aria-label="Nicht nötig">' . self::ico('schliessen') . '</summary><div>' . self::gruende($a['art'], $f) . '</div></details></div></div>';
        }
        return $o;
    }

    // ---- Wege nach einer Aktion
    /** Der Patient nach diesem in der offenen Liste, bevor sie sich ändert */
    public static function folgender(\PraxisherzModul $k, array $in): string {
        $l = array_map('strval', array_keys(self::gruppen($k, 'offen'))); $i = array_search((string)($in['p'] ?? ''), $l, true);
        return $i === false ? '' : ($l[$i + 1] ?? $l[$i - 1] ?? '');
    }
    /** Seite nach der Aktion: derselbe Patient, solange dort etwas offen ist, sonst der nächste */
    public static function ziel(\PraxisherzModul $k, array $in, string $folgender = ''): string {
        if (($in['von'] ?? '') === 'patient') return PatientenAnsicht::zurueck($in);
        $b = isset(self::BEREICHE[$in['b'] ?? '']) ? $in['b'] : 'offen'; $l = self::gruppen($k, $b); $p = (string)($in['p'] ?? '');
        return self::weg($b, isset($l[$p]) ? $p : ($folgender !== '' && isset($l[$folgender]) ? $folgender : (string)(array_key_first($l) ?? '')));
    }
}
