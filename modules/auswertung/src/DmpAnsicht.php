<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Seite „DMP“: wer in diesem Quartal dran ist, wen man einlädt oder anruft, was noch verschickt werden muss und wen man ansprechen könnte. Gerechnet wird in DmpDaten, DmpStand und DmpKandidaten, hier steht nur die Anzeige.
 * In der Adresse steht nie ein Name und nie ein Programm im Klartext: Programme heißen dort nach ihrem Platz im Regelpaket. Namen sucht der Server über POST.
 */
final class DmpAnsicht extends PatientenAnsicht {
    public const ZEIGEN = 100;
    /** Kachel → Titel, Satz, Farbe */
    private const KACHEL = ['letzte' => ['Letzte Gelegenheit', 'sonst endet die Einschreibung', 'rot'], 'ohne' => ['Noch einladen', 'oder anrufen', 'gelb'], 'ab' => ['Abschicken', 'nachreichen, noch nicht verschickt oder ohne Quittung', ''], 'neu' => ['Neu einschreiben', 'Einschreibung wohl beendet', ''], 'kandidaten' => ['Ansprechen', 'Diagnose passt zu einem Programm', '']];
    /** Stand in der Auswahl → Text; „dann“ = im nächsten Quartal dran */
    private const STAND = ['letzte' => 'Letzte Gelegenheit', 'ohne' => 'Ohne Termin', 'unbekannt' => 'Termin nicht bekannt', 'mit' => 'Mit Termin', 'beendet' => 'Einschreibung wohl beendet', 'dann' => 'Nächstes Quartal dran', 'ab' => 'Dokumentiert, noch nicht angekommen', 'gut' => 'In Ordnung', 'frei' => 'Programm nicht bekannt', 'fertig' => 'Für dieses Quartal erledigt', 'nein' => 'Will kein DMP', 'raus' => 'Nicht mehr im Programm', 'frueher' => 'Früher im Programm', 'alle' => 'Alle'];
    private const TERMIN = ['mit' => 'Mit Termin', 'ohne' => 'Ohne Termin', 'unbekannt' => 'Nicht bekannt', 'neu' => 'Noch nicht eingeladen', 'ein' => 'Schon eingeladen oder angerufen', 'blut' => 'Blutabnahme fehlt'];
    private const ZUSCHLAG = ['offen' => 'Noch zu schaffen', 'vorbei' => 'Frist vorbei'];
    /** Quartalsleiste: Klasse, Symbol, Text */
    private const LEISTE = ['da' => ['da', 'haken', 'Dokumentation da'], 'unterwegs' => ['weg', 'senden', 'verschickt, ohne Quittung'], 'offen' => ['weg', 'warnung', 'noch nicht verschickt'], 'fehlt' => ['fehlt', 'schliessen', 'fehlt'], 'pause' => ['frei', 'minus', 'war nicht dran'], 'unbekannt' => ['leer', '', 'nicht bekannt'], 'jetzt' => ['jetzt', 'uhr', 'jetzt']];
    private const VERSAND = ['verloren' => 'Nicht angekommen', 'fehler' => 'Fehler beim Versand', 'nein' => 'Fehler beim Versand', 'fertig' => 'Noch nicht verschickt', 'offen' => 'Noch nicht verschickt', 'angefangen' => 'Angefangen, nicht fertig', 'wartet' => 'Verschickt, ohne Quittung'];
    private const VERSENDEN = "Die Datenstelle sammelt die Dokumentationen für die Krankenkassen.\n\nNach dem Verschicken antwortet sie mit einer Quittung. Kommt keine, ist die Dokumentation vielleicht nicht angekommen: bitte in T2med nachsehen.\n\nNimmt die Datenstelle eine Dokumentation nicht an, kann sie in der Korrekturzeit noch berichtigt werden.";
    private const WOCHE = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    // ---- Adresse
    /** Platz eines Programms: 1 bis 8 wie im Regelpaket, 9 = ein anderes, 10 = nicht bekannt */
    public static function platz(string $p): string { $i = array_search($p, [...Pakete::PROGRAMME, DmpStand::ANDERE, Dmp::OHNE], true); return $i === false ? '' : (string)($i + 1); }
    public static function vonPlatz(string $n): string { return $n === DmpMerker::ALLE ? $n : (ctype_digit($n) && strlen($n) < 3 ? [...Pakete::PROGRAMME, DmpStand::ANDERE, Dmp::OHNE][(int)$n - 1] ?? '' : ''); }
    /** Die Auswahl aus Adresse oder Formular; was es nicht gibt, fällt weg. @return array<string,string> r, f, s, a, t, z, d, nein, weg */
    public static function wahl(array $in): array {
        $t = static fn(string $n): string => is_string($in[$n] ?? null) ? $in[$n] : ''; $aus = [];
        if (isset(self::KACHEL[$t('r')])) $aus['r'] = $t('r'); if (ctype_digit($t('f')) && self::vonPlatz($t('f')) !== '') $aus['f'] = $t('f'); if (isset(self::STAND[$t('s')])) $aus['s'] = $t('s');
        if ($t('a') !== '' && mb_strlen($t('a')) <= 40 && preg_match('/^[\p{L}\p{N} ._-]+$/Du', $t('a')) === 1) $aus['a'] = $t('a'); if (isset(self::TERMIN[$t('t')])) $aus['t'] = $t('t'); if (isset(self::ZUSCHLAG[$t('z')])) $aus['z'] = $t('z');
        foreach (['d', 'nein', 'weg'] as $n) if ($t($n) === '1') $aus[$n] = '1';
        return $aus;
    }
    /** Seite, auf der geklickt wurde. @param array<string,mixed> $in */
    public static function heim(array $in): string {
        if (($in['von'] ?? '') === 'patient' && self::$r['patienten'] && preg_match('/^[0-9a-f]{20}$/D', (string)($in['p'] ?? '')) === 1) return '/patienten?' . http_build_query(['q' => Quartal::laufend(), 'b' => 'quartal', 'p' => $in['p']]) . '#dmp';
        parse_str(is_string($in['w'] ?? null) ? substr($in['w'], 0, 300) : '', $w); $n = (int)(is_string($w['n'] ?? null) ? $w['n'] : 0);
        return self::adresse(self::wahl($w) + ($n > self::ZEIGEN && $n <= 20000 ? ['n' => (string)$n] : []));
    }
    /** @param array<string,string> $w */
    private static function adresse(array $w, string $wo = '/dmp'): string { return $wo . ($w ? '?' . http_build_query($w) : ''); }
    /** @param array<string,string> $w @return array<string,mixed> für DmpDaten::filtern */
    private static function fuerKern(array $w): array { return array_filter(['r' => $w['r'] ?? '', 'p' => self::vonPlatz($w['f'] ?? ''), 's' => $w['s'] ?? '', 'a' => $w['a'] ?? '', 't' => $w['t'] ?? '', 'z' => $w['z'] ?? '']) + array_map(static fn(string $x): bool => true, array_intersect_key($w, ['d' => 1, 'nein' => 1, 'weg' => 1])); }
    /** @param array<string,mixed> $d DmpDaten::alle @param array<string,string> $w @return list<array<string,mixed>> */
    private static function gefiltert(array $d, array $w): array {
        if (($w['s'] ?? '') !== 'dann') return DmpDaten::filtern($d['zeilen'], self::fuerKern($w));
        $l = array_values(array_filter(DmpDaten::filtern($d['zeilen'], self::fuerKern(['s' => 'alle'] + array_diff_key($w, ['t' => 1]))), static fn(array $z): bool => $z['naechstes'] !== null)); $t = $w['t'] ?? '';
        $frei = static fn(array $n): bool => $n['termin'] === '' && $n['weiter'] === null;
        return $t === '' ? $l : array_values(array_filter($l, static fn(array $z): bool => match ($t) { 'mit' => $z['naechstes']['termin'] !== '', 'ein' => $z['naechstes']['weiter'] !== null, 'neu' => $frei($z['naechstes']), 'blut' => false, default => $z['naechstes']['termin'] === '' }));
    }
    /** @param array<string,string> $w @return list<array<string,mixed>> */
    private static function kandidaten(array $d, array $w): array {
        $p = self::vonPlatz($w['f'] ?? '');
        return array_values(array_filter($d['kandidaten'], static fn(array $x): bool => ($x['versteckt'] === '' || ($x['versteckt'] === 'weg' ? isset($w['weg']) : isset($w['nein']))) && ($p === '' || in_array($p, array_merge([], ...array_column($x['fragen'], 'p')), true))));
    }

    // ---- Seite
    public static function seite(\PraxisherzModul $k, array $in): string {
        $w = self::wahl($in); $d = DmpDaten::alle($k); $r = $d['rahmen']; $kand = ($w['r'] ?? '') === 'kandidaten'; $ab = ($w['r'] ?? '') === 'ab'; $kann = self::kann($k); $n = max(self::ZEIGEN, min(20000, (int)(is_string($in['n'] ?? null) ? $in['n'] : 0)));
        $l = $kand ? self::kandidaten($d, $w) : self::gefiltert($d, $w); $rang = static fn(array $z): array => $z['nachreichen'] ? [-1, '', $z['nr']] : [array_search(self::VERSAND[$z['versand']['art']], array_values(array_unique(self::VERSAND)), true), $z['versand']['frist'], $z['nr']]; if ($ab) usort($l, static fn(array $a, array $b): int => $rang($a) <=> $rang($b));
        $o = self::kopfzeile('/dmp') . '<p class="dm-stand"><span>' . Quartal::name($r['q']) . ' · heute ' . self::tag($r['heute'], true) . '</span>' . ($r['stand'] !== '' ? '<span>Aus der T2med-Sicherung vom ' . Quartal::tag($r['stand']) . '</span>' : '') . '</p>' . self::kacheln($d, $w) . DatenstelleAnsicht::kasten($k, $w) . self::lage($k, $d) . self::ergebnis($k, $in);
        if (!$kand && !$ab) $o .= self::fristen($d, $kann, $w);
        if (!$kann && !$ab && $l && $r['stand'] !== '') $o .= '<p class="muted aw-kein-druck dm-heute">' . (Uebergabe::darf($k) ? 'Einladen geht erst, wenn Praxisherz aktualisiert ist.' : 'Einladen und auf die Anrufliste setzen kann, wer das Recht für den Recall hat.') . '</p>';
        $feld = self::adresse($w); $rest = http_build_query($w + ($n > self::ZEIGEN ? ['n' => (string)$n] : []));
        $o .= '<section class="card dm-liste" data-dm data-dm-w="' . self::h($rest) . '" data-dm-csrf="' . self::h(self::$csrf) . '" data-dm-basis="' . self::h(aw_basis()) . '">' . self::filter($d, $w, $l, $kand, $ab);
        $o .= '<div data-dm-zeilen>' . ($l ? self::liste($k, $d, $l, $w, $kann, $n) : self::leerSatz($d, $w)) . '</div>' . ($l && !$kand && !$ab ? self::zeichen(true) : '');
        if ($kann && $l && !$ab) $o .= self::leiste($kand, ($w['s'] ?? '') === 'dann', $rest);
        return $o . '</section>' . (Termine::t2med() ? '<p class="muted aw-stand">' . Termine::satz() . '</p>' : '');
    }
    /** Einladen und Anrufliste: braucht das Recht für den Recall und den Anlass in der Basis */
    public static function kann(\PraxisherzModul $k): bool { return Patienten::stand() !== null && Uebergabe::darf($k) && Uebergabe::zweck($k, 'dmp') !== null; }
    private static function tag(string $t, bool $jahr = false): string { return self::WOCHE[(int)(new \DateTimeImmutable($t))->format('w')] . ' ' . Quartal::tag($t, $jahr); }
    private static function zahl(int $n, string $eins, string $viele): string { return $n === 1 ? $eins : Zahl::tausend($n) . ' ' . $viele; }
    /** @param list<string> $l */
    private static function und(array $l): string { $z = array_pop($l); return $l ? implode(', ', $l) . ' und ' . $z : (string)$z; }

    private static function kacheln(array $d, array $w): string {
        $o = '<nav class="dm-k" aria-label="Was zu tun ist">';
        foreach (self::KACHEL as $r => [$t, $satz, $farbe]) {
            $an = ($w['r'] ?? '') === $r; $n = $d['kacheln'][$r]; if ($r === 'ab' && !in_array('versand', $d['rahmen']['kann'], true) && !DatenstelleStand::da()) $satz = 'braucht den neuen Praxisherz-Agent';
            $o .= '<a class="aw-kachel' . ($farbe !== '' && $n > 0 ? ' ' . $farbe : '') . ($an ? ' an' : '') . '" href="' . self::a(self::adresse(($an ? [] : ['r' => $r]) + array_intersect_key($w, ['f' => 1] + ($r === 'kandidaten' ? [] : ['a' => 1])))) . '"' . ($an ? ' aria-current="true" title="Noch einmal klicken: alle zeigen"' : '') . '><span>' . $t . '</span><strong>' . Zahl::tausend($n) . '</strong><small>' . $satz . '</small></a>';
        }
        return $o . '</nav>';
    }
    /** Was man vorher wissen muss: alte Sicherung, fehlende Termine, fehlende Genehmigung */
    private static function lage(\PraxisherzModul $k, array $d): string {
        $r = $d['rahmen']; $o = ''; $z = static fn(string $stark, string $text, string $knopf = '', string $symbol = 'warnung'): string => '<div class="aw-laufend aw-kein-druck" role="note">' . self::ico($symbol) . '<span><strong>' . $stark . '</strong> ' . $text . '</span>' . $knopf . '</div>'; $g = $d['genehmigung'];
        if ($r['stand'] === '') return $z('Aus T2med ist noch nichts da.', 'Hier steht nur, was die Liste der Datenstelle sagt. Termine, Versand und Einladen kommen mit der ersten Sicherung dazu.', '', 'info');
        if ($r['stand'] < Quartal::beginn($r['q'])) $o .= $z('Die Sicherung ist noch vom ' . Quartal::tag($r['stand']) . '.', 'Was seitdem dokumentiert wurde, fehlt hier noch. Bitte vor dem Einladen in der Akte nachsehen.');
        if ($r['termine'] !== '') $o .= $z('Termine sind nicht bekannt.', ['aus' => 'Praxisherz liest sie nicht mit. ', 'neu' => 'Sie kommen mit der nächsten Sicherung. ', 'alt' => 'Die Sicherung ist älter als ' . Dmp::TERMINE_ALT . ' Tage. '][$r['termine']] . ($r['termine'] === 'alt' ? 'Einladen geht erst wieder nach der nächsten Sicherung, anrufen schon jetzt.' : 'Bitte vor dem Einladen in T2med nachsehen, ob schon einer vergeben ist.'), $r['termine'] === 'aus' && self::$r['admin'] ? '<a class="button secondary" href="' . self::a('/einstellungen#termine') . '">Termine einschalten</a>' : '');
        if (!$r['dmp2']) $o .= $z('Zum Versand ist noch nichts bekannt.', 'Deshalb kann Praxisherz nicht sagen, ob eine Dokumentation dieses Quartals schon verschickt ist. Nötig sind am T2med-Server der neue Praxisherz-Agent und die Zustimmung zur neuen Zuordnung, in Praxisherz die Bestätigung unter Einrichtung → T2med → Zahlen aus T2med. Danach bitte „Alles jetzt lesen“.', '', 'info');
        // Mehrere warten, und seitdem kam gar keine Quittung mehr: nicht anmahnen, aber sagen, dass Praxisherz es nicht weiß
        $still = 0; if ($r['quittungen'] && $r['quittung_bis'] !== '') foreach ($d['zeilen'] as $x) foreach ($x['programme'] as $p) if (($p['doku']['still'] ?? false) === true) $still++;
        if ($still > 0) $o .= $z('Seit dem ' . Quartal::tag($r['quittung_bis']) . ' kam keine Quittung mehr.', 'Seitdem ' . ($still === 1 ? 'ging eine Dokumentation' : 'gingen ' . $still . ' Dokumentationen') . ' hinaus. Ob sie bei der Datenstelle ankamen, kann Praxisherz nicht sagen. Bitte in T2med oder auf der nächsten Liste der Datenstelle nachsehen.', '', 'info');
        if (!self::$r['admin']) return $o;      // die Genehmigung kann nur ein Admin eintragen
        $knopf = '<a class="button secondary" href="' . self::a('/einstellungen#qualifikationen') . '">Zur Genehmigung</a>';
        if ($g['offen']) $o .= $z('Für ' . self::h(self::und($g['offen'])) . ' gab es Dokumentationen.', 'Hat ein Arzt die Genehmigung? Erst dann schlägt Praxisherz Patienten zum Ansprechen vor.', $knopf, 'info');
        if ($g['nein']) $o .= $z(self::h(self::und($g['nein'])) . ':', 'Kein Arzt der Praxis ist dafür eingetragen.', $knopf, 'info');
        foreach ($g['endet'] as $x) $o .= $z('Die Genehmigung für ' . self::h($x['name']) . ' endet am ' . Quartal::tag($x['ende']) . '.', 'Schon verlängert?', $knopf);
        return $o;
    }
    private static function ergebnis(\PraxisherzModul $k, array $in): string {
        $e = Dmp::ergebnis($k); if ($e === null) return ''; $t = [];
        if ($e['vorgemerkt'] > 0) $t[] = Zahl::tausend($e['vorgemerkt']) . ' zum Einladen vorgemerkt'; if ($e['anruf'] > 0) $t[] = Zahl::tausend($e['anruf']) . ' auf der Anrufliste'; $rest = array_sum(array_diff_key($e['grund'], ['schon' => 1])); foreach ($e['grund'] as $g => $n) $t[] = Zahl::tausend($n) . ' ' . Uebergabe::GRUND[$g];
        if ($e['zurueck'] > 0) $t[] = Zahl::tausend($e['zurueck']) . ' zurückgenommen'; if ($e['bleibt'] > 0) $t[] = Zahl::tausend($e['bleibt']) . ' schon verschickt'; if ($e['hand'] > 0) $t[] = Zahl::tausend($e['hand']) . ' im Recall von Hand eingetragen und deshalb noch da';
        if ($e['warten'] > 0) $t[] = self::zahl($e['warten'], 'einer wird', 'werden') . ($e['alt'] ? ' noch nicht übernommen. Bitte unter Praxis → Recall nachsehen' : ' gerade übernommen. Bitte in etwa einer Minute neu laden');
        return $t ? '<p class="aw-kein-druck dm-heute"' . (($in['oben'] ?? '') === '1' ? ' data-stelle-neu' : '') . '><strong>Heute weitergegeben:</strong> ' . implode(', ', $t) . '.' . ($rest > 0 ? ' ' . self::zahl($rest, 'Einer kam nicht dazu und steht', 'kamen nicht dazu und stehen') . ' weiter in der Liste.' : '') . ' <a href="/verwaltung/recall">Zum Recall</a></p>' : '';
    }
    private static function fristen(array $d, bool $kann, array $w): string {
        $f = $d['fristen']; $heute = $d['rahmen']['heute']; $n = $f['normal']; $s = $f['frueh']; $zeile = static fn(string $wer, array $x, string $blut): string => '<span><b>' . $wer . ' bis ' . self::tag($x['ziel']) . '</b>' . $blut . '</span>';
        $hilfe = \PraxisherzModul::hilfe("Die Tage sind vom Quartalsende bzw. von der Frist für den Zuschlag aus zurückgerechnet, nur mit Praxistagen und " . (int)Einst::lesen('dmp.abstand', DmpZiel::ABSTAND) . " Praxistagen Reserve.\n\nDie Dokumentation muss spätestens am " . Quartal::tag($n['eingang']) . ' bei der Datenstelle sein.' . ($s !== null ? "\n\nEine frühere Frist mit Zuschlag gibt es nur bei " . self::und(array_map(DmpStand::name(...), $f['programme'])) . ': Eingang bis ' . Quartal::tag($s['frist']) . '.' : ''));
        if ($d['knapp']) $t = '<b>Für Einladungen ist es in diesem Quartal zu spät.</b><small>Bitte rufen Sie an, bei wem es die letzte Gelegenheit ist. Alle anderen sind im nächsten Quartal dran.</small>';
        else {
            $blut = ', Blutabnahme bis ' . self::tag($n['blut']); $wer = $s === null ? '' : self::und(array_map(DmpStand::name(...), $f['programme']));
            $t = '<strong class="dm-fk">Arzttermine' . $hilfe . '</strong>' . ($s === null ? $zeile('Alle Programme', $n, $blut) : ($heute <= $s['ziel'] ? $zeile($wer, $s, ', dann ist der Zuschlag noch zu schaffen') : ($heute <= $s['letzter'] ? '<span><b>' . $wer . ':</b> Frist ' . self::tag($s['frist']) . ', bitte ' . ($heute === $s['letzter'] ? 'heute noch' : 'bis ' . self::tag($s['letzter'])) . ' dokumentieren. Dann ist der Zuschlag noch zu schaffen.</span>' : '<span><b>' . $wer . ':</b> Der Zieltag für den Zuschlag ist vorbei. Die Dokumentation ist trotzdem nötig.</span>')) . $zeile('übrige', $n, $blut));
            $u = $d['offen'] > 0 ? [self::zahl($d['offen'], 'Ein Patient ist', 'Patienten sind') . ' noch einzuladen.'] : []; if ($d['nachsehen'] > 0) $u[] = 'Bei ' . ($d['offen'] > 0 ? ($d['nachsehen'] === 1 ? 'einem weiteren' : Zahl::tausend($d['nachsehen']) . ' weiteren') : self::zahl($d['nachsehen'], 'einem', 'Patienten')) . ' bitte erst nachsehen, dann einzeln einladen.'; $je = DmpEinladung::jeWoche();
            if ($d['noetig'] > $je) $u[] = 'Nötig wären ' . Zahl::tausend($d['noetig']) . ' je Woche, eingestellt ' . ($je === 1 ? 'ist höchstens einer.' : 'sind höchstens ' . $je . '.'); elseif ($d['noetig'] > 0 && $d['noetig'] < $d['offen']) $u[] = 'Mit ' . $d['noetig'] . ' je Woche werden Sie rechtzeitig fertig.';
            if ($d['woche'] > 0) $u[] = 'Diese Woche schon ' . ($d['woche'] === 1 ? 'einen' : Zahl::tausend($d['woche'])) . ' eingeladen.'; if ($d['unbekannt'] > 0) $u[] = $d['unbekannt'] === 1 ? 'Bei einem ist der Termin nicht bekannt.' : 'Bei ' . Zahl::tausend($d['unbekannt']) . ' ist der Termin nicht bekannt.';
            if ($u) $t .= '<small>' . implode(' ', $u) . '</small>';
        }
        $knopf = $d['gruppe'] === 0 ? '' : ($kann ? self::form('dmp-gruppe', ['w' => http_build_query($w), 'zahl' => $d['gruppe'], 'schon' => $d['woche']], '<button class="primary mit-icon" data-frage="' . self::zahl($d['gruppe'], 'Einen Patienten', 'Patienten') . ' einladen?" title="Die Dringenden zuerst, dann nach Frist. Jeder höchstens einmal im Quartal.">' . self::ico('senden') . 'Nächste Gruppe einladen (' . $d['gruppe'] . ')</button>', 'inline') : '');
        return '<div class="dm-frist aw-kein-druck">' . self::ico('kalender') . '<div class="dm-ft">' . $t . '</div>' . $knopf . '</div>';
    }

    // ---- Filter
    private static function filter(array $d, array $w, array $l, bool $kand, bool $ab): string {
        $wahl = static function (string $n, string $titel, string $leer, array $werte) use ($w): string { $o = '<label>' . $titel . '<select name="' . $n . '"><option value="">' . $leer . '</option>'; foreach ($werte as $id => $t) $o .= '<option value="' . self::h((string)$id) . '"' . ((string)$id === ($w[$n] ?? '') ? ' selected' : '') . '>' . self::h($t) . '</option>'; return $o . '</select></label>'; };
        $prog = []; foreach ($d['zeilen'] as $z) foreach ($z['programme'] as $p) $prog[$p['p']] = true; foreach ($d['kandidaten'] as $x) foreach ($x['fragen'] as $f) foreach ($f['p'] as $p) $prog[$p] = true;
        $plaetze = []; foreach (Pakete::PROGRAMME as $p) if (isset($prog[$p])) $plaetze[self::platz($p)] = DmpStand::name($p); $aerzte = []; foreach ($d['zeilen'] as $z) if ($z['arzt'] !== '') $aerzte[$z['arzt']] = Einst::name($z['arzt']); asort($aerzte);
        $o = '<form class="dm-filter aw-kein-druck" method="get" action="' . self::a('/dmp') . '" data-dm-filter data-nicht-merken>' . (isset($w['r']) ? '<input type="hidden" name="r" value="' . $w['r'] . '">' : '') . '<label>Patient<input type="search" placeholder="Name oder Nummer suchen" autocomplete="off" data-dm-suche></label>' . $wahl('f', 'Programm', 'Alle', $plaetze);
        if (!$kand && !$ab) $o .= $wahl('s', 'Stand', isset($w['r']) ? 'Alle' : 'Jetzt dran', self::STAND);
        if (!$kand) $o .= ($aerzte ? $wahl('a', 'Arzt', 'Alle Ärzte', $aerzte) : ''); if (!$kand && !$ab) $o .= $wahl('t', 'Termin', 'Mit und ohne', self::TERMIN) . ($d['fristen']['frueh'] !== null ? $wahl('z', 'Zuschlag', 'Egal', self::ZUSCHLAG) : '');
        $haken = static fn(string $n, string $t): string => '<label class="check"><input type="checkbox" name="' . $n . '" value="1"' . (isset($w[$n]) ? ' checked' : '') . '> ' . $t . '</label>';
        $weg = count(array_filter($kand ? $d['kandidaten'] : $d['zeilen'], static fn(array $z): bool => $kand ? $z['versteckt'] === 'weg' : $z['weg'] && !$z['vertretung']));
        $o .= '<div class="dm-klar"><b data-dm-satz>' . self::satz($d, $w, count($l), $aerzte) . '</b>' . ($ab ? \PraxisherzModul::hilfe(self::VERSENDEN) : '') . (array_diff_key($w, ['r' => 1]) ? '<a href="' . self::a(self::adresse(array_intersect_key($w, ['r' => 1]))) . '">Alle Filter weg</a>' : '') . (!$kand && !$ab ? $haken('d', 'Nur dringende') : '') . (!$ab ? $haken('nein', $kand ? 'Auch wer nicht möchte oder überlegt' : 'Auch wer kein DMP will') : '') . ($weg > 0 && !$ab ? $haken('weg', 'Auch nicht mehr bei uns (' . Zahl::tausend($weg) . ')') : '')
            . '<noscript><button class="secondary">Anzeigen</button></noscript><span class="muted">' . (!$l ? '' : (count($l) > self::ZEIGEN ? '<a href="' . self::a(self::adresse($w + ['n' => (string)count($l), 'druck' => '1'])) . '">Drucken</a>' : '<button type="button" class="dm-l" data-print>' . self::ico('drucken') . 'Drucken</button>'))
            . ($l ? '<a class="dm-l" href="' . self::a(self::adresse($w, '/dmp.csv')) . '" download data-frage="Tabelle mit Gesundheitsdaten?" title="Die Datei enthält Namen und Programme, also Gesundheitsdaten. Bitte nur auf Rechnern der Praxis speichern und danach löschen.">' . self::ico('export') . 'Als Tabelle</a>' : '') . '</span></div></form>';
        return $o;
    }
    /** Was gerade zu sehen ist, in einem Satz */
    private static function satz(array $d, array $w, int $n, array $aerzte): string {
        $f = []; if (isset($w['f'])) $f[] = DmpStand::name(self::vonPlatz($w['f'])); $alle = ($w['s'] ?? '') === 'alle'; if (isset($w['s']) && !$alle) $f[] = self::STAND[$w['s']]; if (isset($w['a'])) $f[] = $aerzte[$w['a']] ?? $w['a']; if (isset($w['t'])) $f[] = ['mit' => 'mit Termin', 'ohne' => 'ohne Termin', 'unbekannt' => 'Termin nicht bekannt', 'neu' => 'noch nicht eingeladen', 'ein' => 'schon eingeladen oder angerufen', 'blut' => 'Blutabnahme fehlt'][$w['t']]; if (isset($w['z'])) $f[] = $w['z'] === 'offen' ? 'Zuschlag noch zu schaffen' : 'Frist für den Zuschlag vorbei'; if (isset($w['d'])) $f[] = 'nur dringende';
        $dazu = $f ? ': ' . self::h(implode(', ', $f)) . '.' : '.'; $leute = self::zahl($n, 'Ein Patient', 'Patienten') . ($alle && !isset($w['r']) ? ' insgesamt' : '');
        return match ($w['r'] ?? '') { 'kandidaten' => $leute . ' zum Ansprechen' . $dazu, 'ab' => $leute . ', bei ' . ($n === 1 ? 'dem' : 'denen') . ' noch etwas abzuschicken oder nachzusehen ist' . $dazu, 'letzte' => $leute . ($n === 1 ? ' hat' : ' haben') . ' die letzte Gelegenheit' . $dazu, 'ohne' => $leute . ' noch einzuladen' . $dazu, 'neu' => $leute . ', Einschreibung wohl beendet' . $dazu,
            default => $f || $alle ? $leute . $dazu : $leute . ($n === 1 ? ' ist' : ' sind') . ' in diesem Quartal dran.' };
    }
    private static function leerSatz(array $d, array $w): string {
        if (($w['r'] ?? '') === 'ab' && !in_array('versand', $d['rahmen']['kann'], true) && !DatenstelleStand::da()) return \PraxisherzModul::leer('info', 'Dazu ist noch nichts bekannt. Der T2med-Server braucht den neuen Praxisherz-Agent.');
        if (array_diff_key($w, ['r' => 1])) return \PraxisherzModul::leer('filter', 'Mit diesen Filtern ist niemand dabei.', '<a class="button secondary" href="' . self::a(self::adresse(array_intersect_key($w, ['r' => 1]))) . '">Alle Filter weg</a>');
        if (($w['r'] ?? '') === 'kandidaten') return \PraxisherzModul::leer('person', $d['genehmigung']['offen'] || !array_filter(Qualifikationen::programme(), static fn(array $x): bool => $x['stand'] === 'ja') ? 'Praxisherz schlägt erst jemanden vor, wenn eingetragen ist, welcher Arzt an welchen Programmen teilnimmt.' : 'Zurzeit gibt es niemanden zum Ansprechen.', self::$r['admin'] ? '<a class="button secondary" href="' . self::a('/einstellungen#qualifikationen') . '">Ärzte und Qualifikationen</a>' : '');
        if (!$d['zeilen']) return \PraxisherzModul::leer('info', ($d['rahmen']['stand'] === '' ? 'Auf der Liste der Datenstelle' : 'In der Sicherung') . ' steht bisher niemand mit einer DMP-Dokumentation aus den letzten vier Quartalen.');
        return \PraxisherzModul::leer('haken', ($w['r'] ?? '') === 'ab' ? 'Alles ist verschickt.' : 'Zurzeit ist niemand offen.');
    }

    // ---- Liste
    /** Zeilen mit Überschriften. @param list<array<string,mixed>> $l */
    private static function liste(\PraxisherzModul $k, array $d, array $l, array $w, bool $kann, int $n, bool $suche = false): string {
        $kand = ($w['r'] ?? '') === 'kandidaten'; $ab = ($w['r'] ?? '') === 'ab'; $dann = ($w['s'] ?? '') === 'dann'; $r = $d['rahmen'];
        $gruppe = match (true) { $kand => static fn(array $x): string => $x['versteckt'] === 'nein' ? 'Will kein DMP' : ($x['stand'] === 'moechte' ? 'Möchte teilnehmen' : ($x['bald'] ? 'Kommt bald oder war gerade da' : DmpKandidaten::GRUPPEN[$x['gruppe']])), $ab => static fn(array $z): string => $z['nachreichen'] ? DatenstelleRechnen::GRUPPE : self::VERSAND[$z['versand']['art']], $dann => static fn(array $z): string => 'Im ' . Quartal::name($z['naechstes']['q']) . ' dran' . ($z['naechstes']['termin'] !== '' ? ', mit Termin' : ''), default => static fn(array $z): string => DmpDaten::ABSCHNITTE[$z['abschnitt']] };
        if ($dann) usort($l, static fn(array $a, array $b): int => [$a['naechstes']['termin'] !== '' ? 1 : 0, $a['nr']] <=> [$b['naechstes']['termin'] !== '' ? 1 : 0, $b['nr']]);
        $g = []; foreach ($l as $x) $g[$gruppe($x)][] = $x; $namen = Personen::namen(array_column(array_slice(array_merge([], ...array_values($g)), 0, $n), 'nr')); $o = ''; $da = 0; $kopf = $kand || $ab ? '' : self::quartale($r['q']); $feld = http_build_query($w + ($n > self::ZEIGEN ? ['n' => (string)$n] : [])); $bar = $kann && !$suche ? array_fill_keys(array_column(DmpDaten::einzuladen($d['zeilen'], $dann ? Quartal::minus($r['q'], -1) : $r['q']), 'kennung'), true) : [];
        if ($kann && $suche) $bar = array_fill_keys(array_column(DmpDaten::einzuladen($d['zeilen'], $r['q']), 'kennung'), true); if ($dann && $r['heute'] < $r['ziel']->tage(Quartal::minus($r['q'], -1), false)['ab']) $bar = [];
        foreach ($g as $t => $x) {
            if ($da >= $n) break; $o .= '<h3 class="dm-g">' . $t . ' <span class="n">' . Zahl::tausend(count($x)) . '</span>' . (isset(self::DAZU[$t]) ? '<small>' . self::DAZU[$t] . '</small>' : '') . '</h3>' . $kopf . '<div class="dm-gl" data-tasten-liste>';
            foreach ($x as $z) { if ($da++ >= $n) break; $p = $namen[$z['nr']] ?? null; $o .= $kand ? self::kandidat($k, $z, $p, $kann, $feld) : self::reihe($k, $d, $z, $p, $kann, isset($bar[$z['kennung']]), $ab, $dann, $feld); }
            $o .= '</div>';
        }
        return $o . (count($l) > $n && !$suche ? '<p class="dm-mehr aw-kein-druck"><a class="button secondary" href="' . self::a(self::adresse($w + ['n' => (string)min(count($l), $n + self::ZEIGEN)])) . '" data-dm-weiter>Weitere ' . min(self::ZEIGEN, count($l) - $n) . ' zeigen</a><span class="muted">Hier zu sehen: die ersten ' . Zahl::tausend($n) . ' von ' . Zahl::tausend(count($l)) . '. In „Drucken“ und „Als Tabelle“ sind alle.</span></p>' : '');
    }
    /** Neben der Überschrift */
    private const DAZU = [DmpDaten::ABSCHNITTE['da'] => 'kein Termin nötig', DmpDaten::ABSCHNITTE['einladen'] => 'ohne Termin'];
    /** Kopfzeile über den Zeilen: die fünf Quartale. Auf kleinen Bildschirmen steht das Quartal im Feld selbst. */
    private static function quartale(string $q): string { $o = '<div class="dm-kopf" aria-hidden="true"><span></span><span></span><div class="dm-zl"><span></span><span class="dm-fs">'; for ($i = 4; $i >= 0; $i--) $o .= '<span' . ($i === 0 ? ' class="an"' : '') . '>' . Quartal::knapp(Quartal::minus($q, $i)) . '</span>'; return $o . '</span><span>Abstand</span></div><span>Zuletzt da</span></div>'; }
    /** @param ?array<string,string> $p Eintrag im Verzeichnis */
    private static function wer(array $z, ?array $p, string $arzt = '', bool $weg = false, bool $kurz = false): string {      // $kurz: Nummer und Arzt nur beim Zeigen auf den Namen und im Druck
        $name = '<strong>' . self::h(Personen::name($p, $z['kennung'])) . '</strong>'; if (self::$r['patienten'] && !($z['fremd'] ?? false)) $name = '<a href="' . self::a('/patienten?' . http_build_query(['q' => Quartal::laufend(), 'b' => 'quartal', 'p' => $z['kennung']])) . '#dmp">' . $name . '</a>';
        $dazu = 'Nr. ' . $z['nr'] . ($arzt !== '' ? ' · ' . Einst::name($arzt) : '');
        return '<div class="dm-n' . ($kurz ? ' kurz" title="' . self::h($dazu) : '') . '">' . $name . (($p['geburt'] ?? '') !== '' ? '<small>geb. ' . Quartal::tag($p['geburt']) . '</small>' : '') . '<small class="dm-nr"' . (!$kurz && $arzt !== '' ? ' title="' . self::h(Einst::name($arzt)) . '"' : '') . '>' . self::h($dazu) . '</small>' . ($weg ? ltrim(Auslassen::marke((string)$z['nr'])) : '') . '</div>';
    }
    private static function knopf(string $text, string $symbol, string $attr, string $klasse = 'secondary mit-icon'): string { return '<button class="' . $klasse . '" ' . $attr . '>' . self::ico($symbol) . $text . '</button>'; }
    private static function auf(string $text, string $symbol, string $art, string $wer, string $klasse = 'dm-l'): string { return self::knopf($text, $symbol, 'type="button" data-dm-auf="' . $art . '" aria-expanded="false" aria-label="' . $text . ': ' . self::h($wer) . '"', $klasse); }

    /** Nur das Symbol, der Text steht in title und aria-label */
    private static function rund(string $text, string $symbol, string $wer, string $attr = '', string $titel = ''): string { return '<button class="ib" ' . $attr . ($attr === '' ? '' : ' ') . 'title="' . self::h($titel !== '' ? $titel : $text) . '" aria-label="' . self::h($text . ': ' . $wer) . '">' . self::ico($symbol) . '</button>'; }
    /** Alle Klicks einer Zeile gehören zu ihrem einen Formular: So bleibt die Seite leicht. Siehe vermerk() */
    private static function tun(string $kennung, string $was, string $p = ''): string { return 'form="dmv-' . $kennung . '" name="tun" value="' . $was . ':' . ($p === '' ? '' : self::platz($p)) . '"'; }

    private static function reihe(\PraxisherzModul $k, array $d, array $z, ?array $p, bool $kann, bool $einladen, bool $ab, bool $dann, string $feld): string {
        $name = Personen::name($p, $z['kennung']); $anruf = $kann && !$z['weg'] && $z['nein'] === null && $z['fertig'] === null && DmpDaten::anrufbar($z); $f = ['w' => $feld, 'p' => $z['kennung']]; $prog = ''; $hier = $z['abschnitt'] === 'da' && !$dann;
        foreach ($z['programme'] as $x) {
            if ($x['frueher'] && $z['gruppe'] !== 'frueher' && count($z['programme']) > 1) continue; if (!$ab) { $prog .= self::programmzeile($d, $z, $x, $dann); continue; }
            if (in_array($x['p'], $z['nachreichen'], true)) $prog .= '<div>' . self::nachreichen($x, $f) . '</div>'; if ($x['versand'] !== null) $prog .= '<div>' . self::abschicken($x) . '</div>';
        }
        $rufen = $f + ['ziel' => 'anruf'] + ($dann ? ['dann' => '1'] : []); $a = ''; $gross = static fn(string $t, string $s, string $attr = ''): string => self::knopf($t, $s, $attr, 'primary mit-icon'); $akte = self::akte($p, $z['nr'], $name);
        if ($ab) $a = self::zurAkte($p, $z['nr'], $name) . self::auf('Mehr', 'mehr', 'mehr', $name);
        elseif ($z['fertig'] !== null || $z['gruppe'] === 'nein') $a = self::form('dmp-vermerk', $f + ($z['fertig'] !== null ? ['was' => 'wieder'] : ['was' => 'ja', 'f' => self::platzNein($z)]), self::knopf($z['fertig'] !== null ? 'Wieder in die Liste' : 'Zurücknehmen', 'rueckgaengig', ''), 'inline') . $akte;
        else {
            // Erst, was jetzt zu tun ist, mit Text; der Rest rund
            $fertig = Patienten::da() && array_filter($z['programme'], DmpDaten::vermerkbar(...)) ? ($hier ? $gross('Erledigt', 'haken', self::tun($z['kennung'], 'fertig') . ' title="Für dieses Quartal erledigt" aria-label="Für dieses Quartal erledigt: ' . self::h($name) . '"') : self::rund('Für dieses Quartal erledigt', 'haken', $name, self::tun($z['kennung'], 'fertig'))) : '';
            if ($einladen && !$hier) $a .= self::auf('Einladen', 'senden', 'einladen', $name, 'primary mit-icon'); $ruf = !$dann && $anruf && (!$hier || $z['blutfehlt']) || $dann && $einladen ? self::form('dmp-einladen', $rufen, self::rund('Auf die Anrufliste', 'anruf', $name, '', 'Anrufen: auf die Liste „Bitte anrufen“ unter Praxis → Recall setzen'), 'inline') : '';
            $a .= $hier ? $fertig . str_replace(['class="ib pk-akte"', '</button>'], ['class="secondary mit-icon pk-akte"', 'Akte</button>'], $akte) . $ruf : $ruf . $fertig . $akte;
        }
        if (!$ab) $a .= self::rund('Mehr', 'mehr', $name, 'type="button" data-dm-auf="mehr" aria-expanded="false"');
        if (!$ab) $a = self::form('dmp-vermerk', $f, '', 'dm-v', ' id="dmv-' . $z['kennung'] . '" data-nicht-merken') . $a;
        $haken = $kann && !$ab && ($hier ? $anruf && $z['blutfehlt'] : $einladen || $anruf && !$dann);
        return '<div class="dm-r' . ($ab ? ' dm-ra' : '') . '" data-dm-p="' . $z['kennung'] . '"' . ($dann ? ' data-dm-dann' : '') . '>' . ($haken ? '<input type="checkbox" class="aw-kein-druck" form="dm-viele" name="p[]" value="' . $z['kennung'] . '" aria-label="' . self::h($name) . ' anhaken">' : '<span></span>') . self::wer($z, $p, $z['arzt'], $z['weg'], !$ab && $p !== null) . '<div class="dm-p">' . $prog . '</div><div class="dm-t">' . ($ab ? ($z['nachreichen'] ? '<b class="dm-rot">jetzt nachreichen</b>' : '') . ($z['versand'] !== null ? self::frist($z['versand'], $d['rahmen']['heute']) : '') : self::zuletzt($z, $d['rahmen'], $dann)) . '</div><div class="dm-a aw-kein-druck">' . $a . '</div></div>';
    }
    /** Ein Programm in einer Zeile: fünf Quartale, Abstand, „i“; darunter nur, was zu tun ist */
    private static function programmzeile(array $d, array $z, array $x, bool $dann): string {
        $n = self::h($x['name']); $o = '<div class="dm-z"><div class="dm-zl"><b>' . str_replace('Herzin', 'Herz&shy;in', $n) . '</b><span class="dm-fs" role="group" aria-label="' . $n . ', die letzten Quartale">'; $weg = $x['raus'] || $x['nein'] !== null;
        foreach ($x['leiste'] as $i => $y) {
            [$kl, $s, $t] = self::LEISTE[$y['art']]; $q = Quartal::name($y['q']) . ': '; $kurz = '<small>' . Quartal::knapp($y['q']) . '</small>'; $e = $i === 4 ? $x['erledigt'] : null; $klick = $i === 4 && Patienten::da() && in_array($y['art'], ['jetzt', 'pause'], true) && DmpDaten::vermerkbar($x);
            if ($e !== null) $t = 'von Hand als erledigt vermerkt (' . $e['wer'] . ', ' . Quartal::tag(Quartal::tagVon((int)$e['zeit']), false) . '), Dokumentation noch nicht da. Anklicken = wieder offen'; elseif ($klick) $t = 'offen. Anklicken = erledigt'; elseif ($y['art'] === 'jetzt') $t = 'noch keine Dokumentation';
            $o .= $e !== null || $klick ? '<button ' . self::tun($z['kennung'], $e !== null ? 'wieder' : 'fertig', $x['p']) . ' class="dm-f ' . ($e !== null ? 'vermerkt' : 'jetzt') . '" title="' . self::h($q . $t) . '" aria-label="' . self::h($x['name'] . ', ' . $q . $t) . '">' . ($e !== null ? self::ico('haken') : '') . $kurz . '<span class="sr-only"> ' . $n . '</span></button>'
                : '<span class="dm-f ' . $kl . '" role="img" title="' . self::h($q . $t) . '">' . ($y['art'] === 'jetzt' || $s === '' ? '' : self::ico($s)) . $kurz . '</span>';
        }
        $o .= '</span>' . ($weg || in_array($x['p'], [DmpStand::ANDERE, Dmp::OHNE], true) ? '<span></span>' : self::abstand($x, $z['kennung'])); $info = self::info($d, $z, $x, $dann); $id = 'dm-i-' . $z['kennung'] . '-' . self::platz($x['p']);
        $o .= $info ? '<span class="dm-i"><button type="button" class="dm-ib" aria-label="Einzelheiten: ' . $n . '" aria-describedby="' . $id . '">' . self::ico('info') . '</button><span class="dm-it" role="tooltip" id="' . $id . '">' . implode('', array_map(static fn(string $t): string => '<span>' . self::h($t) . '</span>', $info)) . '</span></span>' : '';
        return $o . '</div>' . (($m = self::hinweise($x, !self::fremdeListe($z))) ? '<div class="dm-mk">' . implode('', array_map(static fn(array $y): string => '<span class="tag ' . $y[1] . '">' . self::h($y[0]) . '</span>', $m)) . '</div>' : '') . '</div>';
    }
    /** „jedes Q | jedes 2.“; was gilt, ist gefüllt. Der Text bleibt derselbe, damit core.js nach dem Klick dieselbe Stelle findet */
    private static function abstand(array $x, string $kennung): string {
        $zwei = $x['abstand'] === 2; $grund = $x['hand'] ? 'von Hand gewählt' : ($x['laut'] ? 'wie in T2med' : 'in T2med steht kein Abstand'); $teil = static fn(bool $an, string $was, string $kurz, string $lang): string => '<button ' . self::tun($kennung, $was, $x['p']) . ($an ? ' class="an"' : '') . ' aria-pressed="' . ($an ? 'true' : 'false') . '" title="' . $lang . ($an ? ', ' . $grund : '') . '">' . $kurz . '<span class="sr-only">, ' . self::h($x['name']) . '</span></button>';
        return '<span class="dm-ab" role="group" aria-label="Abstand">' . $teil(!$zwei, 'eins', 'jedes Q', 'jedes Quartal') . $teil($zwei, 'zwei', 'jedes 2.', 'jedes 2. Quartal') . '</span>';
    }
    private const OHNE_LISTE = 'fehlt auf der Datenstellen-Liste';
    /** Laut T2med fehlt eine Dokumentation, die Datenstelle erwartet aber keine */
    private static function ohneListe(array $x): bool { return ($x['ds']['lage'] ?? '') === 'nicht' && DmpDaten::vermerkbar($x); }
    /** Gilt das für mehrere und für alle offenen Programme? Dann steht es einmal am Patienten */
    private static function fremdeListe(array $z): bool { $l = array_filter($z['programme'], DmpDaten::vermerkbar(...)); return count($l) > 1 && count(array_filter($l, self::ohneListe(...))) === count($l); }
    /** Nur Handlungsbedarf und Gefahr, so kurz wie möglich; „letzte Gelegenheit“ steht rechts am Patienten. @return list<array{0:string, 1:string}> Text, Stufe */
    private static function hinweise(array $x, bool $liste): array {
        if ($x['raus']) return [['nicht mehr im Programm', 'opt']]; if ($x['nein'] !== null) return [['möchte nicht', 'opt']]; $m = []; $nach = $x['ds']['nachreichen'] ?? null; $art = $x['versand']['art'] ?? $x['fehlt'];
        if ($x['art'] === 'beendet') $m[] = [$x['vielleicht'] ? 'vielleicht beendet' : 'wohl beendet', 'warn']; if ($nach !== null) $m[] = [$nach['kurz'], 'err']; if ($art !== '') $m[] = [DmpStand::FEHLT[$art][0], in_array($art, ['verloren', 'fehler', 'nein'], true) ? 'err' : 'warn'];
        if ($liste && self::ohneListe($x)) $m[] = [self::OHNE_LISTE, 'warn']; if (($x['ds']['lage'] ?? '') === 'unklar') $m[] = ['Versand nicht bekannt', 'warn']; if ($x['art'] === 'frei') $m[] = ['Programm nicht bekannt', 'opt'];
        return $m;
    }
    /** Von Hand anders gewählt als in T2med */
    private static function inT2med(array $x): string { return $x['laut'] === 0 ? '' : ' In T2med steht ' . ($x['laut'] === 2 ? 'jedes 2. Quartal' : 'jedes Quartal') . '. Bitte auch dort ändern.'; }
    /** Für das „i“: woher Praxisherz das weiß und was sonst dazugehört. @return list<string> */
    private static function info(array $d, array $z, array $x, bool $dann): array {
        $am = static fn(array $m): string => 'am ' . Quartal::tag(Quartal::tagVon((int)$m['zeit'])) . ' von ' . $m['wer'] . '.'; $l = [$x['letzte'] === '' ? '' : 'Zuletzt ' . Quartal::name($x['letzte']) . ($x['abstand'] === 2 ? ', jedes 2. Quartal ' . ($x['hand'] ? 'von Hand gewählt' : 'vereinbart') : '') . '.'];
        if ($x['raus']) return array_values(array_filter([...$l, $x['vermerk'] === null ? '' : 'Vermerkt ' . $am($x['vermerk'])])); if ($x['nein'] !== null) return array_values(array_filter([...$l, 'Vermerkt ' . $am($x['nein']) . (($x['nein']['wieder'] ?? '') !== '' ? ' Wieder fragen ab ' . Quartal::tag($x['nein']['wieder']) . '.' : '')]));
        if ($x['erledigt'] !== null) $l[] = 'Für dieses Quartal erledigt: vermerkt ' . $am($x['erledigt']) . ' Kommt eine Dokumentation, zählt die.';
        if ($x['hand']) $l[] = trim(self::inT2med($x));
        $l[] = match ($x['art']) { 'letzte' => !str_starts_with($x['text'], 'Letzte Gelegenheit') ? $x['text'] : (($x['ds']['droht'] ?? false) ? 'Laut Datenstelle droht die Ausschreibung. ' : '') . 'Fehlt auch jetzt eine Dokumentation, endet die Einschreibung.', 'dran' => str_starts_with($x['text'], 'Für das') ? $x['text'] : '', 'doku' => $x['versand'] === null && $x['doku'] !== null && $x['doku']['stand'] !== '' ? ucfirst($x['doku']['text']) . '.' : $x['text'], default => $x['versand'] !== null && $x['fehlt'] !== '' && $x['art'] === 'ordnung' ? '' : $x['text'] };
        if (($x['spaet'] ?? null) !== null) $l[] = self::spaet($x['spaet'], $d['rahmen']['q']); $l[] = $x['versand']['text'] ?? ''; $l[] = $x['dazu']; if ($x['ds'] !== null) { foreach ($x['ds']['nachreichen']['saetze'] ?? [] as $t) $l[] = $t; $l[] = self::lautListe($x['ds']); }
        if (in_array($x['art'], DmpStand::OFFEN, true) && $z['ziel']['zuschlag'] !== '' && in_array($x['p'], $d['fristen']['programme'], true) && !$dann) $l[] = $z['ziel']['zuschlag'] === 'offen' ? 'Zuschlag noch zu schaffen.' : 'Frist für den Zuschlag vorbei, Dokumentation trotzdem nötig.';
        return array_values(array_unique(array_filter($l)));
    }
    /** Wann war er zuletzt da, als farbige Marke; darunter nur, was zu tun ist */
    private static function zuletzt(array $z, array $r, bool $dann): string {
        $m = static fn(string $kl, string $s, string $t, string $titel = ''): string => '<span class="dm-war ' . $kl . '"' . ($titel !== '' ? ' title="' . self::h($titel) . '"' : '') . '>' . self::ico($s) . self::h($t) . ($titel !== '' ? '<span class="sr-only">, ' . self::h($titel) . '</span>' : '') . '</span>'; $klein = static fn(string $t): string => '<small>' . $t . '</small>'; $rot = static fn(string $t): string => '<small class="dm-rot">' . self::h($t) . '</small>';
        $q = $r['q']; $da = $z['zuletztda']; $t = $z['termin']; $kommt = $dann ? $z['naechstes']['termin'] : ($t['art'] === 'mit' ? $t['tag'] : ''); $am = $da === '' ? '' : ($r['arten'] ? 'zuletzt da am ' : 'letzter Kontakt am ') . Quartal::tag($da); $weiter = $dann ? $z['naechstes']['weiter'] : $z['weiter'];
        $o = match (true) { $z['da'] !== '' && !$dann => $m('gut', 'haken', 'da am ' . Quartal::tag($z['da'], false)), $kommt !== '' => $m('termin', 'kalender', 'kommt ' . self::tag($kommt), $am), $da === '' => $m('grau', 'hilfe', 'nicht bekannt', $z['zuletzt'] !== '' ? 'letzter Kontakt am ' . Quartal::tag($z['zuletzt']) . ', persönlich nicht bekannt' : ''), $da >= Quartal::beginn($q) => $m('gut', 'haken', 'da am ' . Quartal::tag($da, false)), $da >= Quartal::beginn(Quartal::minus($q, 1)) => $m('vor', 'uhr', 'letztes Quartal', $am), default => $m('lang', 'schliessen', 'länger nicht da', $am) };
        if ($z['da'] !== '' && !$dann && $kommt !== '') $o .= $klein('kommt ' . self::tag($kommt)); if ($dann) return $o . ($kommt === '' ? $klein('kein Termin') : '') . ($weiter !== null ? $klein(self::weiter($weiter)) : '');
        $letzte = array_filter($z['programme'], static fn(array $x): bool => $x['art'] === 'letzte' && DmpDaten::vermerkbar($x)); $viele = count(array_filter($z['programme'], static fn(array $x): bool => !$x['frueher'])) > count($letzte) ? self::und(array_column($letzte, 'name')) . ': ' : '';
        if ($letzte && !$z['weg']) $o .= $rot($viele . (array_filter($letzte, static fn(array $x): bool => $x['ds']['droht'] ?? false) ? 'letzte Gelegenheit, Ausschreibung droht' : 'letzte Gelegenheit, sonst endet die Einschreibung'));
        if (self::fremdeListe($z) && !$z['weg']) $o .= '<small class="dm-gelb">' . self::OHNE_LISTE . '</small>';
        if ($z['fertig'] !== null) $o .= $klein('Erledigt (' . self::h((string)$z['fertig']['wer']) . ', ' . Quartal::tag(Quartal::tagVon((int)$z['fertig']['zeit']), false) . ')');
        if ($t['art'] === 'mit' && !$t['bekannt'] && $z['da'] === '') $o .= $klein('Anlass nicht bekannt'); if ($t['art'] === 'war' && $z['da'] === '' && in_array($z['art'], DmpStand::OFFEN, true) && !$z['ankommen'] && $z['fertig'] === null) $o .= '<b>War am ' . self::tag($t['tag']) . ' da?</b>'; if ($t['spaeter'] !== '') $o .= $klein('nächster Termin am ' . Quartal::tag($t['spaeter']));
        if ($t['art'] === 'unbekannt' && $z['abschnitt'] === 'unbekannt') $o .= $klein($z['wartet'] ? 'Einladen geht nach der nächsten Sicherung.' : 'Bitte in T2med nachsehen.');
        if ($z['nicht']) $o .= $rot('Kam nicht in den Recall. Bitte selbst klären.'); elseif ($weiter !== null) $o .= $klein(self::weiter($weiter));
        foreach ($z['marken'] as [$text, $stufe]) $o .= $stufe === 'warn' ? $rot($text) : $klein($text);
        return $o;
    }
    /** Was laut Datenstelle fehlt, mit Knopf. @param array<string,mixed> $x Programm @param array<string,string> $f */
    private static function nachreichen(array $x, array $f): string {
        $n = $x['ds']['nachreichen']; return '<b>' . self::h($x['name']) . '</b> <span class="tag err">' . self::h($n['kurz']) . '</span>' . implode('', array_map(static fn(string $t): string => '<small>' . self::h($t) . '</small>', $n['saetze'])) . '<small>' . ($n['tag'] !== '' ? $n['von'] . ' vom ' . Quartal::tag($n['tag']) . ', ' : '') . self::h($x['ds']['text']) . '</small>'
            . self::form('dmp-vermerk', $f + ['was' => 'nachgereicht', 'f' => self::platz($x['p'])], '<button class="secondary small mit-icon aw-kein-druck">' . self::ico('haken') . 'Nachgereicht</button>', 'inline');
    }
    /** „Akte“ mit Text, danach beginnt die zweite Zeile der Knöpfe */
    private static function zurAkte(?array $p, string $nr, string $name): string { return str_replace(['class="ib pk-akte"', '</button>'], ['class="secondary mit-icon pk-akte"', 'Akte</button>'], self::akte($p, $nr, $name)) . '<i class="dm-br"></i>'; }
    private static function platzNein(array $z): string { return ($z['nein']['fuer'] ?? '') === DmpMerker::ALLE ? DmpMerker::ALLE : self::platz((string)($z['nein']['fuer'] ?? '')); }
    /** Unter „Abschicken“: für welches Quartal und was zu tun ist */
    private static function abschicken(array $x): string { return '<b>' . self::h($x['name']) . '</b> <span class="tag ' . (in_array($x['versand']['art'], ['fehler', 'nein'], true) ? 'err' : 'warn') . '">' . Quartal::name($x['versand']['q']) . '</span><small>' . self::h($x['versand']['text']) . '</small>'; }
    /** „Verschickt am 04.11. für das 3. Quartal …“ */
    private static function spaet(array $s, string $q): string { return 'Die vom ' . Quartal::name($s['q']) . ' ging erst am ' . Quartal::tag($s['tag']) . ' hinaus. Für das ' . Quartal::name($q) . ' fehlt noch eine.'; }
    /** Woher der Zustand kommt; '' = steht nicht darauf, das sagt schon ein eigener Satz */
    private static function lautListe(array $ds): string { return match ($ds['lage']) { 'nicht' => '', 'neuer' => 'Neuer als die Liste der Datenstelle' . ($ds['bis'] < $ds['tag'] ? ' (Posteingang bis ' . Quartal::tag($ds['bis']) . ')' : ' vom ' . Quartal::tag($ds['tag'])) . '.', default => 'Laut Datenstelle (Liste vom ' . Quartal::tag($ds['tag']) . '): ' . ($ds['zuletzt'] === '' ? 'noch keine Dokumentation.' : 'zuletzt ' . Quartal::name(Quartal::vom($ds['zuletzt'])) . ', ' . 'dokumentiert am ' . Quartal::tag($ds['zuletzt']) . ($ds['eingang'] ? ', eingegangen.' : '.')) }; }
    private static function frist(array $v, string $heute): string { return $v['phase'] === 'korrektur' ? '<b>Korrekturzeit</b><small>noch bis ' . self::tag($v['frist'], true) . '</small>' : '<b' . (DmpStand::plus($heute, 14) >= $v['frist'] ? ' class="dm-rot"' : '') . '>bis ' . self::tag($v['frist']) . '</b><small>muss es bei der Datenstelle sein</small>'; }
    private static function termin(array $z, bool $dann = false): string {
        $mild = static fn(string $t): string => '<span class="dm-mild">' . self::ico('warnung') . self::h($t) . '</span>'; $gut = static fn(string $t): string => '<span class="dm-gut">' . self::ico('haken') . self::h($t) . '</span>'; $t = $z['termin'];
        if ($dann) { $n = $z['naechstes']; return '<b>' . ($n['termin'] !== '' ? self::tag($n['termin']) : 'kein Termin') . '</b>' . ($n['weiter'] !== null ? '<small>' . self::weiter($n['weiter']) . '</small>' : ''); }
        $o = match ($t['art']) { 'mit' => '<b>' . self::tag($t['tag']) . '</b>' . ($t['bekannt'] ? '' : '<small>Anlass nicht bekannt</small>'), 'war' => '<b>War am ' . self::tag($t['tag']) . ' da?</b><small>Dokumentation fehlt noch.</small>', 'kein' => '<b>kein Termin</b>', default => '<b>Termin nicht bekannt</b>' };
        if (($z['ankommen'] || in_array($z['gruppe'], ['gut', 'ab', 'frei', 'nein', 'raus', 'frueher'], true)) && $t['art'] !== 'mit') $o = $z['zuletzt'] !== '' ? '' : '<b>–</b>';
        if ($t['spaeter'] !== '') $o .= '<small>nächster am ' . Quartal::tag($t['spaeter']) . '</small>'; if ($t['art'] !== 'mit' && $t['art'] !== 'war' && $z['zuletzt'] !== '') $o .= '<small>zuletzt da am ' . Quartal::tag($z['zuletzt']) . '</small>';
        if ($z['wartet']) $o .= '<small>Einladen geht nach der nächsten Sicherung.</small>';
        if ($z['fertig'] !== null) $o .= '<small>Erledigt (' . self::h((string)$z['fertig']['wer']) . ', ' . Quartal::tag(Quartal::tagVon((int)$z['fertig']['zeit']), false) . ')</small>';
        if ($z['nicht']) $o .= $mild('Kam nicht in den Recall. Bitte selbst klären.'); elseif ($z['weiter'] !== null) $o .= '<small>' . self::weiter($z['weiter']) . '</small>';
        foreach ($z['marken'] as [$text, $stufe]) $o .= $stufe === 'ok' ? $gut($text) : ($stufe === '' ? '<small>' . $text . '</small>' : $mild($text));
        return $o;
    }
    private static function weiter(array $m): string { return 'am ' . Quartal::tag(Quartal::tagVon((int)$m['zeit']), false) . ' ' . self::h((Dmp::ZIELE[$m['ziel'] ?? ''] ?? 'weitergegeben') . ' (' . $m['wer'] . ')'); }

    private static function kandidat(\PraxisherzModul $k, array $x, ?array $p, bool $kann, string $feld): string {
        $name = Personen::name($p, $x['kennung']); $f = ['w' => $feld, 'p' => $x['kennung']]; $t = $a = ''; $erst = $x['fragen'][0]['p'][0]; $zu = $x['versteckt'] === 'nein'; $will = $x['stand'] === 'moechte';
        foreach ($x['fragen'] as $y) {
            $t .= '<div><b>' . self::h($y['text']) . '</b>' . ($y['dazu'] !== '' ? '<small>' . self::h($y['dazu']) . '</small>' : '') . ($y['pruefen'] ? '<small>Bitte prüfen: ' . self::h(implode('. ', $y['pruefen'])) . '</small>' : '') . '</div>'; if ($zu || $will) continue; $viele = count($x['fragen']) + count($y['p']) > 2;
            foreach ($y['p'] as $z) $a .= self::form('dmp-vermerk', $f + ['was' => 'moechte', 'f' => self::platz($z)], self::knopf($viele ? 'Möchte: ' . DmpStand::name($z) : 'Möchte teilnehmen', 'haken', ''), 'inline');
        }
        if ($will) $t .= '<div><span class="dm-gut">' . self::ico('haken') . 'Möchte teilnehmen' . (($g = $x['gefragt']) !== null ? ': ' . self::h(DmpStand::name($g['p'])) : '') . '</span><small>Es fehlen Teilnahmeerklärung und Erstdokumentation.</small></div>'; elseif ($x['stand'] === 'abgelehnt') $t .= '<div><small>Vor einem Jahr abgelehnt.</small></div>'; elseif ($x['versteckt'] === 'ueberlegt') $t .= '<div><small>Überlegt noch, wieder ab ' . Quartal::tag($x['gefragt']['wieder']) . '.</small></div>';
        if ($will || $x['versteckt'] === 'ueberlegt') $a .= self::form('dmp-vermerk', $f + ['was' => 'gefragt-weg', 'f' => self::platz($x['gefragt']['p'])], self::knopf('Zurücknehmen', 'rueckgaengig', ''), 'inline'); if ($zu) $a .= self::form('dmp-vermerk', $f + ['was' => 'ja', 'f' => self::neinFuer($k, $x)], self::knopf('Zurücknehmen', 'rueckgaengig', ''), 'inline');
        $ruft = $kann && $x['versteckt'] === '' && $x['weiter'] === null; if ($x['weiter'] !== null) { $t .= '<div><small>' . ucfirst(self::weiter($x['weiter'])) . '</small></div>'; if ($kann) $a .= self::form('dmp-vermerk', $f + ['was' => 'weiter-weg'], self::knopf('Doch nicht anrufen', 'rueckgaengig', ''), 'inline'); }
        if ($ruft) $a .= self::form('dmp-einladen', $f + ['ziel' => 'anruf'], self::knopf('Anrufen', 'anruf', 'title="Auf die Liste „Bitte anrufen“ unter Praxis → Recall setzen" aria-label="Auf die Anrufliste: ' . self::h($name) . '"'), 'inline');
        $a .= self::zurAkte($p, $x['nr'], $name); if (!$zu) $a .= ($will || $x['versteckt'] === 'ueberlegt' ? '' : self::form('dmp-vermerk', $f + ['was' => 'ueberlegt', 'f' => self::platz($erst)], self::knopf('Überlegt noch', 'uhr', 'title="In drei Monaten wieder fragen"', 'dm-l'), 'inline')) . self::auf('Will kein DMP', 'schliessen', 'nein', $name);
        $termin = $x['termin'] !== '' ? '<b>' . self::tag($x['termin']) . '</b><small>nächster Termin</small>' : '<b>kein Termin</b>'; if ($x['tag'] !== '') $termin .= '<small>zuletzt da am ' . Quartal::tag($x['tag']) . '</small>';
        return '<div class="dm-r dm-kd" data-dm-p="' . $x['kennung'] . '">' . ($ruft ? '<input type="checkbox" class="aw-kein-druck" form="dm-viele" name="p[]" value="' . $x['kennung'] . '" aria-label="' . self::h($name) . ' anhaken">' : '<span></span>') . self::wer($x, $p, '', $x['versteckt'] === 'weg') . '<div class="dm-p">' . $t . '</div><div class="dm-t">' . $termin . '</div><div class="dm-a aw-kein-druck">' . $a . '</div></div>';
    }
    /** Für welches Programm der Vermerk gilt; „alle“ geht vor */
    private static function neinFuer(\PraxisherzModul $k, array $x): string { $m = DmpMerker::alle($k)[$x['nr']]['nein'] ?? []; if (isset($m[DmpMerker::ALLE])) return DmpMerker::ALLE; foreach ($x['fragen'] as $f) foreach ($f['p'] as $p) if (isset($m[$p])) return self::platz($p); return DmpMerker::ALLE; }

    /** Knöpfe für die Angehakten, unten im Bild */
    private static function leiste(bool $kand, bool $dann, string $feld): string {
        return '<div class="dm-viele aw-kein-druck" data-dm-viele data-meldung-hier><label class="check"><input type="checkbox" data-dm-alle> Alle anhaken</label>' . self::form('dmp-einladen', ['w' => $feld] + ($dann ? ['dann' => '1'] : []), ($kand ? '' : '<button class="primary" name="ziel" value="beide">Einladen</button>') . '<button class="secondary" name="ziel" value="anruf">' . ($kand ? 'Auf die Anrufliste' : 'Nur anrufen') . '</button>', 'inline', ' id="dm-viele" data-nicht-merken') . '<span class="muted" data-dm-zahl role="status"></span></div>';
    }

    // ---- Aufgeklappt
    /** Kasten unter einer Zeile; kommt einzeln nach, damit die Liste leicht bleibt. @param string $art einladen | nein | mehr */
    public static function kasten(\PraxisherzModul $k, array $in): string {
        $n = is_string($in['p'] ?? null) && preg_match('/^[0-9a-f]{20}$/D', $in['p']) === 1 ? $in['p'] : ''; $art = $in['art'] ?? ''; $d = DmpDaten::rahmen($k); $z = $n === '' ? null : DmpDaten::eine($k, $n); $kand = $n === '' ? null : (Patienten::dmpKandidaten($k)[$n] ?? null);
        if ($z === null && $kand === null || !in_array($art, ['einladen', 'nein', 'mehr'], true)) throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte die Seite neu laden.');
        $f = ['w' => is_string($in['w'] ?? null) ? substr($in['w'], 0, 300) : '', 'p' => $n] + (($in['von'] ?? '') === 'patient' ? ['von' => 'patient'] : []); $nr = (string)($z['nr'] ?? $kand['nr']); $p = Personen::namen([$nr])[$nr] ?? null;
        return match ($art) { 'nein' => self::kastenNein($k, $z, $p, $n, $f), 'einladen' => self::kastenEinladen($k, $d, $z ?? throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte die Seite neu laden.'), $f, ($in['dann'] ?? '') === '1'), default => self::kastenMehr($k, $d, $z ?? throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte die Seite neu laden.'), $f, $p) };
    }
    private const ZU = '<button type="button" class="secondary" data-dm-zu>Abbrechen</button>';
    private static function kastenEinladen(\PraxisherzModul $k, array $r, array $z, array $f, bool $dann): string {
        $q = $dann ? Quartal::minus($r['q'], -1) : $r['q']; $fuer = DmpDaten::zumTermin($z, $q); $prog = array_values(array_filter($z['programme'], static fn(array $p): bool => in_array($p['p'], $fuer, true))); $ziel = $dann ? $r['ziel']->patient($q, array_column($prog, 'p'), $r['heute']) : $z['ziel'];
        $e = DmpEinladung::fuer(array_column($prog, 'p')); $kal = DmpEinladung::schluessel() !== '' && $e['art'] !== ''; $boegen = array_intersect_key(DmpEinladung::boegen(), array_flip($e['boegen'])); $ohne = !$dann && $z['blut'];
        $l = '<p class="dm-fest">' . self::ico('haken') . '<span>Terminvorschlag<small>Arzttermin bis ' . self::tag($ziel['ziel']) . ($kal ? ', ' . self::h(DmpEinladung::arten()[$e['art']] ?? '') : '') . '</small></span></p>';
        if ($kal && $boegen) $l .= '<label class="check"><input type="checkbox" name="bogen" value="1" checked><span>Fragebogen<small>' . (count($boegen) === 1 ? 'der Bogen zu seinem Programm' : count($boegen) . ' Bögen zu seinen Programmen') . ', zum Ausfüllen vorab</small></span></label>';
        if ($kal && $e['vor'] !== null) $l .= '<label class="check"><input type="checkbox" name="blut" value="1"' . ($ohne ? '' : ' checked') . '><span>Blutabnahme ' . $e['vor']['von'] . ' bis ' . $e['vor']['bis'] . ' Tage vorher<small>abwählen, wenn schon erfolgt oder nicht nötig</small></span></label>';
        if ($kal && !$boegen && self::$r['admin']) $l .= '<p class="muted">Ohne Fragebogen: Dazu ist keiner gewählt. <a href="' . self::a('/einstellungen#dmp') . '">Einstellungen</a></p>';
        if (!$kal) $l .= '<p class="muted">Fragebogen und Blutabnahme kommen dazu, sobald eine Terminart gewählt ist' . (self::$r['admin'] ? ': <a href="' . self::a('/einstellungen#dmp') . '">Einstellungen</a>' : '') . '.</p>';
        $praxis = trim((string)($k->praxis()['name'] ?? '')); $sms = ($praxis !== '' ? $praxis : 'Ihre Praxis') . ': Es ist Zeit für Ihren Kontrolltermin.' . ($kal ? ' Termin wählen: termin.example.org/r/7Kd2' . ($boegen ? ' Bitte vorher ausfüllen: bogen.example.org/f/9Qx4' : '') : ' Bitte vereinbaren Sie einen Termin.') . ' Keine Erinnerungen mehr: termin.example.org/n/7Kd2';
        return self::huelle('', self::leisten($prog) . self::form('dmp-einladen', $f + ['ziel' => 'beide', 'einzeln' => '1', 'angebot' => ($kal && $boegen ? 'b' : '') . ($kal && $e['vor'] !== null ? 'v' : '')] + ($dann ? ['dann' => '1'] : []), '<div><h3>Einladen mit</h3>' . $l . '</div><div><h3>So etwa kommt es an (SMS)</h3><p class="dm-sms">' . self::h($sms) . '</p><small>Nennt weder DMP noch Krankheit. Den Text ändern Sie unter Praxis → Recall. Ohne Zustimmung zu Erinnerungen geht nichts hinaus, der Patient steht dann auf der Liste „Bitte anrufen“.</small></div>'
            . '<div class="dm-fuss"><button class="primary mit-icon">' . self::ico('senden') . 'Jetzt einladen</button>' . self::ZU . '</div>', 'dm-zwei', ' data-nicht-merken'));
    }
    private static function kastenNein(\PraxisherzModul $k, ?array $z, ?array $p, string $n, array $f): string {
        $l = []; $drin = false; foreach ($z['programme'] ?? [] as $x) if (!$x['raus'] && $x['nein'] === null && !$x['frueher']) { $l[self::platz($x['p'])] = $x['name']; $drin = $drin || $x['art'] !== 'beendet'; }
        if (!$l) foreach (DmpKandidaten::liste($k, DmpDaten::je($k, null, $n), $n)[0]['fragen'] ?? [] as $y) foreach ($y['p'] as $x) $l[self::platz($x)] = DmpStand::name($x);
        $name = trim(($p['vorname'] ?? '') . ' ' . ($p['nachname'] ?? '')); $o = '<div><h3>' . self::h($name !== '' ? $name : 'Der Patient') . ' will kein DMP</h3>'; $i = 0;
        foreach ($l as $w => $t) if ($t !== 'DMP') $o .= '<label class="check"><input type="radio" name="f" value="' . $w . '"' . ($i++ === 0 ? ' checked' : '') . '><span>Nur ' . self::h($t) . '</span></label>';
        $o .= '<label class="check"><input type="radio" name="f" value="*"' . ($i === 0 ? ' checked' : '') . '><span>Alle Programme</span></label><label class="check"><input type="checkbox" name="jahr" value="1"><span>In einem Jahr wieder fragen</span></label></div>';
        $o .= '<div>' . ($drin ? '<h3>Laut T2med noch eingeschrieben</h3><label class="check"><input type="radio" name="raus" value="" checked><span>Nur nicht mehr einladen</span></label><label class="check"><input type="radio" name="raus" value="1"><span>Teilnahme ist beendet<small>Bitte auch der Krankenkasse mitteilen lassen.</small></span></label>' : '<p class="muted">Praxisherz fragt dann nicht mehr, weder hier noch in der Patientenansicht.</p>') . '</div>';
        return self::huelle('grau', self::form('dmp-vermerk', $f + ['was' => 'nein'], $o . '<div class="dm-fuss"><button class="primary">Speichern</button>' . self::ZU . '<span class="muted">Lässt sich jederzeit zurücknehmen.</span></div>', 'dm-zwei', ' data-nicht-merken'));
    }
    private static function kastenMehr(\PraxisherzModul $k, array $r, array $z, array $f, ?array $p): string {
        // In der Liste steht das meiste schon in der Zeile; am Patienten und unter „Abschicken“ nicht
        parse_str($f['w'], $w); $voll = isset($f['von']) || ($w['r'] ?? '') === 'ab'; $name = Personen::name($p, $z['kennung']); $kann = self::kann($k);
        $v = static fn(string $was, string $p, string $text, string $symbol = ''): string => self::form('dmp-vermerk', $f + ['was' => $was] + ($p !== '' ? ['f' => self::platz($p)] : []), '<button class="secondary' . ($symbol !== '' ? ' mit-icon' : '') . '">' . ($symbol !== '' ? self::ico($symbol) : '') . $text . '</button>', 'inline'); $o = '<div class="dm-ganz">' . ($voll ? self::zeichen() : '');
        foreach ($z['programme'] as $x) {
            $b = ''; if ($x['raus']) $b .= $v('drin', $x['p'], 'Wieder im Programm'); else { if ($x['nein'] !== null && isset(DmpMerker::alle($k)[$z['nr']]['nein'][$x['p']])) $b .= $v('ja', $x['p'], '„Will nicht“ zurücknehmen'); if ($voll && $x['p'] !== DmpStand::ANDERE && $x['p'] !== Dmp::OHNE) $b .= $v($x['abstand'] === 2 ? 'eins' : 'zwei', $x['p'], $x['abstand'] === 2 ? 'Wieder jedes Quartal' : 'Jedes 2. Quartal vereinbart'); if ($x['ds'] !== null && $x['ds']['nachreichen'] !== null) $b .= $v('nachgereicht', $x['p'], 'Nachgereicht', 'haken'); elseif (($x['ds']['nachgereicht'] ?? null) !== null) $b .= $v('nachgereicht-doch', $x['p'], 'Doch nicht nachgereicht'); if ($x['letzte'] < $r['q']) $b .= $v('raus', $x['p'], 'Nicht mehr im Programm'); }
            if ($voll || $b !== '') $o .= '<div class="dm-pz">' . ($voll ? self::leisteZu($x) : '<b>' . self::h($x['name']) . '</b>') . '<div class="dm-pk">' . $b . '</div></div>';
        }
        $a = ''; if (!$voll || !Patienten::da()) { /* Vermerke für das Quartal brauchen die Lieferung */ } elseif ($z['fertig'] !== null) $a .= $v('wieder', '', 'Wieder in die Liste', 'rueckgaengig'); elseif (in_array($z['art'], ['letzte', 'dran', 'beendet'], true)) $a .= $v('fertig', '', 'Für dieses Quartal erledigt', 'haken');
        if ($z['blut']) $a .= $v('blut-doch', '', 'Blutabnahme doch nötig', 'tropfen'); elseif (in_array($z['art'], DmpStand::OFFEN, true) && DmpEinladung::blut(array_column(array_filter($z['programme'], static fn(array $x): bool => !$x['raus'] && $x['nein'] === null && !$x['frueher']), 'p'))) $a .= $v('blut', '', 'Keine Blutabnahme nötig', 'tropfen'); if ($z['weiter'] !== null || ($z['naechstes']['weiter'] ?? null) !== null) $a .= $v('weiter-weg', '', 'Einladung zurücknehmen', 'rueckgaengig');
        if (!$voll && $kann && $z['dokumentieren']) $a .= self::auf('Trotzdem einladen', 'senden', 'einladen', $name, 'secondary mit-icon') . (DmpDaten::anrufbar($z) ? self::form('dmp-einladen', $f + ['ziel' => 'anruf'], self::knopf('Anrufen', 'anruf', 'title="Auf die Liste „Bitte anrufen“ unter Praxis → Recall setzen"'), 'inline') : '');
        if (!isset($f['von']) && $z['gruppe'] !== 'nein' && array_filter($z['programme'], static fn(array $x): bool => $x['nein'] === null && !$x['raus'])) $a .= self::auf('Will kein DMP', 'schliessen', 'nein', $name, 'secondary mit-icon');
        $id = 'dm-af-' . $z['kennung']; $af = self::$r['patienten'] && !$z['fremd'] ? self::aufgabe($k, $id, $z['kennung']) : ''; if ($af !== '') $a .= '<button type="button" class="secondary mit-icon" data-aw-aufgabe="' . $id . '" aria-expanded="false" aria-controls="' . $id . '">' . self::ico('checkliste') . 'Aufgabe</button>';
        return self::huelle('grau', $o . '</div><div class="dm-fuss">' . $a . '<button type="button" class="dm-l" data-dm-zu>' . self::ico('hoch') . 'Einklappen</button></div>' . ($af !== '' ? '<div class="dm-ganz">' . $af . '</div>' : ''));
    }
    private static function huelle(string $klasse, string $inhalt): string { return '<div class="dm-auf' . ($klasse !== '' ? ' ' . $klasse : '') . '" data-dm-kasten>' . $inhalt . '</div>'; }
    private static function leisten(array $prog): string { return $prog ? '<div class="dm-ganz">' . implode('', array_map(self::leisteZu(...), $prog)) . '</div>' : ''; }
    /** Fünf Quartale eines Programms, daneben was das heißt */
    private static function leisteZu(array $x): string {
        $o = '<div class="dm-q" role="group" aria-label="' . self::h($x['name']) . ', die letzten Quartale">'; foreach ($x['leiste'] as $i => $y) { [$kl, $s, $t] = $i === 4 && ($x['erledigt'] ?? null) !== null ? ['vermerkt', 'haken', 'von Hand als erledigt vermerkt'] : self::LEISTE[$y['art']]; $o .= '<span title="' . Quartal::name($y['q']) . ': ' . $t . '"><i class="' . $kl . '">' . ($s === '' ? '' : self::ico($s)) . '</i>' . Quartal::knapp($y['q']) . '<span class="sr-only">: ' . $t . '</span></span>'; }
        $d = $x['doku']; $text = $x['raus'] ? 'Nicht mehr im Programm.' : $x['text']; $ds = $x['ds'] === null || $x['raus'] ? [] : array_filter([($x['spaet'] ?? null) !== null ? self::spaet($x['spaet'], $x['leiste'][4]['q']) : '', $x['dazu'], ...($x['ds']['nachreichen']['saetze'] ?? []), ($n = $x['ds']['nachgereicht'] ?? null) !== null ? 'Nachgereicht am ' . Quartal::tag(Quartal::tagVon((int)$n['zeit'])) . ' (' . $n['wer'] . ').' : '', self::lautListe($x['ds'])]); return $o . '<span class="dm-nt"><b>' . self::h($x['name']) . '</b>' . self::h($text . ($x['hand'] ? ($x['abstand'] === 2 ? ' Jedes 2. Quartal' : ' Jedes Quartal') . ' (von Hand).' . self::inT2med($x) : ($x['abstand'] === 2 ? ' Jedes 2. Quartal vereinbart.' : ''))) . ($d !== null && $d['stand'] !== '' ? '<small>' . Quartal::name($d['q']) . ': ' . self::h($d['text']) . '</small>' : '') . implode('', array_map(static fn(string $t): string => '<small>' . self::h($t) . '</small>', $ds)) . '</span></div>';
    }
    /** @param bool $liste unter der Liste: Dort lässt sich das laufende Quartal anklicken */
    private static function zeichen(bool $liste = false): string { $o = '<p class="dm-leg">'; foreach (self::LEISTE as $n => [$kl, $s, $t]) $o .= '<span><i class="' . $kl . '">' . ($liste && $n === 'jetzt' || $s === '' ? '' : self::ico($s)) . '</i>' . ($liste && $n === 'jetzt' ? 'offen: anklicken = erledigt' : $t) . '</span>'; return $o . '<span><i class="vermerkt">' . self::ico('haken') . '</i>von Hand erledigt, Dokumentation noch nicht da</span></p>'; }

    // ---- Suche
    /** Name oder Nummer; der Text steht im Körper, nie in der Adresse. Filter gelten dabei nicht. @return array{html:string, satz:string} */
    public static function suchenDmp(\PraxisherzModul $k, array $in): array {
        $t = trim(mb_substr((string)($in['text'] ?? ''), 0, 80)); parse_str(substr((string)($in['w'] ?? ''), 0, 300), $w); $w = self::wahl($w); $kand = ($w['r'] ?? '') === 'kandidaten'; if (mb_strlen($t) < 2) return ['html' => '', 'satz' => ''];
        $d = DmpDaten::alle($k); $nr = Personen::suchen($t); if (ctype_digit($t)) $nr[ltrim($t, '0')] = true; $l = array_values(array_filter($kand ? $d['kandidaten'] : $d['zeilen'], static fn(array $z): bool => isset($nr[$z['nr']])));
        $dort = $l ? 0 : count(array_filter($kand ? $d['zeilen'] : $d['kandidaten'], static fn(array $z): bool => isset($nr[$z['nr']]))); $eins = $dort === 1;
        $leer = static fn(): string => $dort > 0 ? \PraxisherzModul::leer('suche', $kand ? 'Nicht unter „Ansprechen“, aber schon im DMP.' : ($eins ? 'Noch nicht im DMP. Eine Diagnose passt aber dazu.' : 'Noch nicht im DMP. Bei ' . $dort . ' passt aber eine Diagnose dazu.'), '<a class="button secondary" href="' . self::a($kand ? '/dmp' : self::adresse(['r' => 'kandidaten'])) . '">' . ($kand ? 'Im DMP suchen' : 'Unter „Ansprechen“ suchen') . '</a>') : \PraxisherzModul::leer('suche', $kand ? 'Unter „Ansprechen“ nichts gefunden.' : 'Niemand mit diesem Namen oder dieser Nummer war hier im DMP.');
        return ['html' => $l ? self::liste($k, $d, $l, $kand ? ['r' => 'kandidaten'] : [], self::kann($k), 50, true) : $leer(), 'satz' => self::zahl(count($l), 'Ein Treffer', 'Treffer') . ', ohne die Filter.'];
    }

    // ---- Tabelle
    /** Alle Gefilterten für Excel. @return array{0:string, 1:string} Inhalt, Name */
    public static function csv(\PraxisherzModul $k, array $in): array {
        $w = self::wahl($in); $d = DmpDaten::alle($k); $kand = ($w['r'] ?? '') === 'kandidaten'; $l = $kand ? self::kandidaten($d, $w) : self::gefiltert($d, $w); $namen = Personen::namen(array_column($l, 'nr')); $kopf = ['Nachname', 'Vorname', 'Nummer', 'Geburtsdatum'];
        // Excel liest ein führendes = + - @ als Formel
        $feld = static fn(string $t): string => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $t) === 1 ? "'" . $t : $t) . '"'; $zeilen = [[...$kopf, ...($kand ? ['Frage', 'Stand', 'Nächster Termin', 'Zuletzt da'] : ['Programme', 'Letzte Dokumentation', 'Stand', 'Dringend', 'Termin', 'Arzt', 'Versand', 'Zuletzt da'])]];
        foreach ($l as $z) {
            $p = $namen[$z['nr']] ?? null; $a = [$p['nachname'] ?? '', $p['vorname'] ?? '', $z['nr'], ($p['geburt'] ?? '') !== '' ? Quartal::tag($p['geburt']) : ''];
            if ($kand) { $zeilen[] = [...$a, implode(' ', array_column($z['fragen'], 'text')), ['moechte' => 'möchte teilnehmen', 'abgelehnt' => 'vor einem Jahr abgelehnt', 'ueberlegt' => 'überlegt'][$z['stand']] ?? '', $z['termin'] !== '' ? Quartal::tag($z['termin']) : '', $z['tag'] !== '' ? Quartal::tag($z['tag']) : '']; continue; }
            $x = array_filter($z['programme'], static fn(array $y): bool => !$y['frueher'] || $z['gruppe'] === 'frueher');
            $zeilen[] = [...$a, implode(', ', array_column($x, 'name')), implode(', ', array_map(static fn(array $y): string => $y['name'] . ': ' . ($y['letzte'] === '' ? 'keine' : Quartal::name($y['letzte'])), $x)), DmpDaten::ABSCHNITTE[$z['abschnitt']] . ($z['art'] === 'letzte' && $z['fertig'] === null ? ', letzte Gelegenheit' : ''), $z['dringend'] ? 'ja' : '', $z['termin']['tag'] !== '' ? $z['termin']['text'] : ($z['termin']['art'] === 'unbekannt' ? 'nicht bekannt' : 'keiner'), $z['arzt'] === '' ? '' : Einst::name($z['arzt']), trim(implode(' ', array_map(static fn(array $y): string => in_array($y['p'], $z['nachreichen'], true) ? $y['name'] . ': ' . $y['ds']['nachreichen']['kurz'] . ', bitte nachreichen.' : '', $z['programme'])) . ' ' . ($z['versand']['text'] ?? '')), $z['zuletztda'] === '' ? '' : Quartal::tag($z['zuletztda'])];
        }
        if ($d['rahmen']['stand'] !== '' && $d['rahmen']['stand'] < Quartal::beginn($d['rahmen']['q'])) $zeilen[] = ['Die Sicherung ist noch vom ' . Quartal::tag($d['rahmen']['stand']) . '. Was seitdem dokumentiert wurde, fehlt hier noch.']; if ($d['rahmen']['termine'] !== '') $zeilen[] = ['Termine sind nicht bekannt. Bitte in T2med nachsehen.']; $zeilen[] = [self::HAFTUNG];
        return ["\u{FEFF}" . implode("\r\n", array_map(static fn(array $r): string => implode(';', array_map($feld, $r)), $zeilen)) . "\r\n", 'liste-' . $d['rahmen']['q'] . '.csv'];
    }

    // ---- Aktionen
    /** @param list<string> $leute @return array{0:string, 1:string} Meldung, Merkzettel für „Rückgängig“ */
    public static function einladen(\PraxisherzModul $k, array $leute, array $in, string $wer): array {
        $q = ($in['dann'] ?? '') === '1' ? Quartal::minus(Quartal::laufend(), -1) : ''; $einzeln = ($in['einzeln'] ?? '') === '1' && count($leute) === 1; $a = $einzeln ? (string)($in['angebot'] ?? '') : ''; $ziel = (string)($in['ziel'] ?? '');
        if (!self::kann($k)) throw new \InvalidArgumentException('Einladen und auf die Anrufliste setzen kann, wer das Recht für den Recall hat.');
        // Der Haken gilt für das Quartal: Die Blutabnahme soll danach auch in der Liste nicht fehlen
        if (str_contains($a, 'v') && $q === '') { $da = DmpDaten::eine($k, $leute[0])['blut'] ?? false; $soll = ($in['blut'] ?? '') !== '1'; if ($da !== $soll) { $blut = Dmp::vermerken($k, $leute[0], $soll ? 'blut' : 'blut-doch', '', $wer)['zurueck']['id'] ?? ''; Merken::verwerfen(); } }
        $u = ''; $t = DmpEinladung::schicken($k, $leute, $ziel, $wer, $q, false, str_contains($a, 'b') && ($in['bogen'] ?? '') !== '1', str_contains($a, 'v') && ($in['blut'] ?? '') !== '1', $u);
        return [$t, self::zettel($u, ($blut ?? '') !== '' ? ['id' => $blut, 'p' => $leute[0]] + $in : $in)];
    }
    /** Merkzettel für „Rückgängig“ nach dem Weitergeben: die Kennung der Übergabe */
    private static function zettel(string $u, array $in): string { return $u === '' ? '' : (string)json_encode(['dm' => 'weg', 'u' => $u] + array_filter(['w' => (string)($in['w'] ?? ''), 'von' => (string)($in['von'] ?? ''), 'p' => ($in['von'] ?? '') === 'patient' || ($in['id'] ?? '') !== '' ? (is_string($in['p'] ?? null) ? $in['p'] : '') : '', 'id' => (string)($in['id'] ?? '')])); }
    /** Rückgängig nach dem Weitergeben */
    public static function allesZurueck(\PraxisherzModul $k, string $u, string $wer, string $p = '', string $id = ''): string {
        if ($id !== '') try { Dmp::vermerken($k, $p, 'zurueck', '', $wer, $id); } catch (\InvalidArgumentException) { /* inzwischen anders vermerkt: das bleibt */ }
        $n = preg_match('/^[0-9a-f]{16}$/D', $u) === 1 ? DmpEinladung::allesZurueck($k, $u, $wer) : 0;
        return $n === 0 ? 'Hier gab es nichts mehr zurückzunehmen.' : ($n === 1 ? 'Zurückgenommen.' : $n . ' zurückgenommen.') . ' Was schon verschickt ist, bleibt.';
    }
    /** Die nächste Gruppe, nie mehr als am Knopf standen und nur, wenn seitdem niemand eingeladen hat: Ein zweiter Klick lädt sonst noch eine Gruppe ein. @return array{0:string, 1:string} Meldung, Merkzettel */
    public static function gruppe(\PraxisherzModul $k, array $in, string $wer): array { return DmpEinladung::allein(static fn(): array => self::naechste($k, $in, $wer)); }
    private static function naechste(\PraxisherzModul $k, array $in, string $wer): array { $zahl = (string)($in['zahl'] ?? '');
        if (!self::kann($k)) throw new \InvalidArgumentException('Einladen kann, wer das Recht für den Recall hat.'); $d = DmpDaten::alle($k); $n = min($d['gruppe'], ctype_digit($zahl) ? (int)substr($zahl, 0, 4) : 0); if ($n < 1) throw new \InvalidArgumentException('Zurzeit ist niemand einzuladen.');
        if ((string)($in['schon'] ?? '') !== (string)$d['woche']) throw new \InvalidArgumentException('Inzwischen wurde schon jemand eingeladen. Bitte die neue Zahl ansehen und noch einmal klicken.');
        $u = ''; $t = DmpEinladung::schicken($k, array_slice(array_column(DmpDaten::gruppe($d['zeilen'], $d['rahmen']['q']), 'kennung'), 0, $n), 'beide', $wer, uebergabe: $u); return [$t, self::zettel($u, $in)];
    }
    /** @return array{0:string, 1:string} Meldung, Merkzettel */
    public static function vermerk(\PraxisherzModul $k, string $kennung, array $in, string $wer): array {
        if (preg_match('/^([a-z-]{1,20}):(\d{0,2})$/D', (string)($in['tun'] ?? ''), $m) === 1) $in = ['was' => $m[1], 'f' => $m[2]] + $in;      // Knöpfe einer Zeile
        $was = (string)($in['was'] ?? ''); if ($was === 'nein') $was = 'nein' . (($in['raus'] ?? '') === '1' ? '-raus' : '') . (($in['jahr'] ?? '') === '1' ? '-jahr' : ''); $p = self::vonPlatz((string)($in['f'] ?? '')); if ($p === '' && ($in['f'] ?? '') !== '') throw new \InvalidArgumentException('Dieses Programm steht nicht mehr beim Patienten.');      // nie als „alle“ verstehen
        $e = Dmp::vermerken($k, $kennung, $was, $p, $wer, (string)($in['id'] ?? ''));
        return [$e['text'], $e['zurueck'] === null ? '' : (string)json_encode(['dm' => $e['zurueck']['was'], 'id' => $e['zurueck']['id'] ?? '', 'f' => $e['zurueck']['prog'] === DmpMerker::ALLE ? DmpMerker::ALLE : self::platz($e['zurueck']['prog']), 'p' => $kennung] + array_filter(['w' => (string)($in['w'] ?? ''), 'von' => (string)($in['von'] ?? '')]))];
    }
    /** Formular neben der Seite; der Knopf in der Meldung gehört über form= dazu. Nach „Erledigt“ ist die Zeile weg, deshalb steht der Name in der Meldung; in der Adresse steht er nie. @return array{0:string, 1:string, 2?:string} Knopf, Formular, Anfang der Meldung */
    public static function rueckgaengig(\PraxisherzModul $k, string $zettel): array {
        $x = json_decode($zettel, true); if (!is_array($x) || !is_string($x['dm'] ?? null)) return ['', '']; $n = is_string($x['p'] ?? null) && ($x['von'] ?? '') === '' ? $x['p'] : ''; $nr = $n === '' ? '' : (string)(Patienten::dmp($k)[$n]['nr'] ?? Patienten::einsDmp($k, $n)['nr'] ?? ''); $wer = $nr === '' ? null : (Personen::namen([$nr])[$nr] ?? null);
        if ($x['dm'] === 'liste') return [' <button class="secondary small aw-rueck" form="aw-rueck">Rückgängig</button>', self::form('dmp-liste-zurueck', array_filter(array_intersect_key($x, ['z' => 1, 'w' => 1]), 'is_string'), '', '', ' id="aw-rueck" data-nicht-merken')];
        return [' <button class="secondary small aw-rueck" form="aw-rueck">Rückgängig</button>', self::form($x['dm'] === 'weg' ? 'dmp-zurueck' : 'dmp-vermerk', ($x['dm'] === 'weg' ? [] : ['was' => $x['dm']]) + array_filter(array_intersect_key($x, ['f' => 1, 'p' => 1, 'w' => 1, 'von' => 1, 'id' => 1, 'u' => 1]), 'is_string'), '', '', ' id="aw-rueck" data-nicht-merken'), $wer === null ? '' : '<strong>' . self::h(Personen::name($wer, $n)) . ':</strong> '];
    }

    // ---- Am Patienten
    /** Karte in der Patientenansicht, '' = nichts zu sagen */
    public static function karte(\PraxisherzModul $k, string $n): string {
        $z = DmpDaten::eine($k, $n); $nr = (string)($z['nr'] ?? Patienten::dmpKandidaten($k)[$n]['nr'] ?? ''); $m = $nr === '' ? null : Dmp::merkmal($k, $nr); if ($m === null) return ''; $f = ['p' => $n, 'von' => 'patient']; $kann = self::kann($k); $l = $a = ''; $r = DmpDaten::rahmen($k);
        $alle = $z === null ? [] : array_values(array_filter($z['programme'], static fn(array $p): bool => !$p['frueher'])); $klasse = ['err' => 'err', 'warn' => 'warn', 'ok' => 'ok'][$m['stufe']] ?? 'opt';
        if ($m['art'] === 'programm') { foreach ($alle as $x) $l .= '<div class="dm-pz">' . self::leisteZu($x) . '</div>'; $l .= $z['termin']['art'] !== 'unbekannt' && in_array($z['art'], DmpStand::OFFEN, true) || $z['termin']['art'] === 'mit' ? '<div class="dm-t dm-kt">' . self::termin($z) . '</div>' : ''; }
        if ($m['art'] === 'kandidat') $l = '<p>' . self::h($m['text']) . '<small class="muted">' . self::h($m['dazu']) . '</small></p>'; if ($m['art'] === 'nein') $l = '<p>' . self::h($m['text']) . '</p>';
        if ($z !== null && $m['art'] === 'programm' && $kann && in_array($z['kennung'], array_column(DmpDaten::einzuladen([$z], $r['q']), 'kennung'), true)) $a .= self::auf('Einladen', 'senden', 'einladen', 'DMP', 'secondary mit-icon');
        if ($m['art'] === 'kandidat') { $x = DmpKandidaten::liste($k, $z === null ? [] : DmpDaten::je($k, $r, $n), $n)[0]; if ($x['stand'] !== 'moechte') foreach (array_unique(array_merge([], ...array_column($x['fragen'], 'p'))) as $p) $a .= self::form('dmp-vermerk', $f + ['was' => 'moechte', 'f' => self::platz($p)], self::knopf('Möchte: ' . DmpStand::name($p), 'haken', ''), 'inline'); $a .= self::auf('Will kein DMP', 'schliessen', 'nein', 'DMP', 'secondary mit-icon'); }
        if ($m['art'] === 'programm') $a .= self::auf('Will kein DMP', 'schliessen', 'nein', 'DMP') . self::auf('Mehr', 'mehr', 'mehr', 'DMP'); if ($m['art'] === 'nein') $a .= self::form('dmp-vermerk', $f + ['was' => 'ja', 'f' => $z !== null && $z['nein'] !== null ? self::platzNein($z) : DmpMerker::ALLE], self::knopf('Zurücknehmen', 'rueckgaengig', ''), 'inline');
        return '<section class="card dm-karte" id="dmp" data-dm data-dm-von="patient" data-dm-w="" data-dm-csrf="' . self::h(self::$csrf) . '" data-dm-basis="' . self::h(aw_basis()) . '"><div class="dm-m" data-dm-p="' . $n . '">' . self::ico('puls') . '<div class="dm-mt"><h2>' . self::h($m['titel']) . ' <span class="tag ' . $klasse . '">' . self::h($m['stand']) . '</span></h2>' . $l . '</div><div class="dm-a">' . $a . '</div></div></section>';
    }
    /** Für die Patientenübersicht der Basis (PraxisherzKarte::merkmal), null = nichts. @return ?array<string,mixed> */
    public static function merkmal(\PraxisherzModul $k, string $nummer): ?array {
        $m = Dmp::merkmal($k, $nummer); if ($m === null || !method_exists('PraxisherzKarte', 'merkmal')) return null; $ziel = self::$r['patienten'] && !$m['fremd'] ? '/patienten?p=' . $m['kennung'] . '#dmp' : '/dmp'; $b = [];
        if ($m['einladen'] && self::kann($k)) $b[] = ['text' => 'Einladen', 'symbol' => 'senden', 'aktion' => 'dmp-einladen', 'kennung' => $m['kennung'], 'frage' => 'Jetzt einladen?'];
        $b[] = ['text' => 'Ansehen', 'symbol' => 'puls', 'link' => aw_basis() . $ziel]; $b[] = $m['art'] === 'nein' ? ['text' => 'Zurücknehmen', 'symbol' => 'rueckgaengig', 'aktion' => 'dmp-ja', 'kennung' => $m['kennung']] : ['text' => 'Will kein DMP', 'symbol' => 'schliessen', 'aktion' => 'dmp-nein', 'kennung' => $m['kennung'], 'frage' => 'Nicht mehr fragen?'];
        $text = $m['text'] === $m['titel'] ? '' : (str_starts_with($m['text'], $m['titel'] . ' · ') ? mb_substr($m['text'], mb_strlen($m['titel']) + 1) : $m['text']);      // der Titel steht schon davor
        if (str_starts_with($text, '· ' . $m['stand'] . ', ')) $text = '· ' . mb_substr($text, mb_strlen($m['stand']) + 4);
        return \PraxisherzKarte::merkmal($m['titel'], ['symbol' => 'puls', 'stand' => $m['art'] === 'nein' ? '' : $m['stand'], 'stufe' => $m['stufe'], 'text' => mb_substr($text, 0, 160), 'dazu' => $m['dazu'] !== '' ? mb_substr($m['dazu'], 0, 240) : implode(' · ', array_filter([$m['quelle'], Patienten::stand() === null ? '' : 'Stand der Sicherung: ' . Quartal::tag(Quartal::tagVon((int)Patienten::stand()['zeit']))])), 'marken' => $m['marken'], 'knoepfe' => $b]);
    }
    /** Klick auf einen Knopf des Merkmals */
    public static function vonKarte(\PraxisherzModul $k, string $aktion, string $nummer, string $kennung, string $wer): string {
        if (Patienten::zurNummerDmp($k, $nummer) !== $kennung) throw new \InvalidArgumentException('Hier hat sich etwas geändert. Bitte neu laden.');
        if ($aktion === 'dmp-einladen') { if (!self::kann($k)) throw new \InvalidArgumentException('Dafür fehlt das Recht für den Recall.'); return DmpEinladung::schicken($k, [$kennung], 'beide', $wer); }
        return Dmp::vermerken($k, $kennung, $aktion === 'dmp-ja' ? 'ja' : 'nein', DmpMerker::ALLE, $wer)['text'];
    }
}
