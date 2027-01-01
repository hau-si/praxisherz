<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Übersicht (?ansicht=): oben immer Quartale und bei Rot eine Warnzeile, dann die Reiter (Ansicht::bereich); darunter rechnet jede Ansicht nur, was sie zeigt. Zum „Überblick“ gehören auch „Praxis und Patienten“ und „Veränderungen“ (TEILE). Überblick, Umsatz und Grenzen stehen in VerlaufAnsicht, die Karten zu Patienten in UebersichtAnsicht. */
final class StartAnsicht extends Ansicht {
    public const REITER = ['' => 'Überblick', 'umsatz' => 'Umsatz', 'grenzen' => 'Grenzen', 'veraenderungen' => 'Veränderungen', 'praxis' => 'Praxis und Patienten'];
    /** Zweite Zeile unter „Überblick“ */
    private const TEILE = ['' => 'Auf einen Blick', 'veraenderungen' => 'Veränderungen', 'praxis' => 'Praxis und Patienten'];
    /** Sprungziele aus der Zeit vor den Reitern: Der Server sieht sie nicht, das Skript öffnet den passenden Reiter */
    private const ANKER = ['aw-einzel' => 'veraenderungen', 'pruefzeit-tage' => 'grenzen', 'alter' => 'praxis'];
    private const ZEIGEN = 8;

    /** Der Reiter aus der Adresse; ältere Adressen nur mit h (Hinweis) oder k (Kennzahl) führen zum richtigen */
    public static function ansicht(array $in): string {
        $a = $in['ansicht'] ?? null; if (is_string($a) && isset(self::REITER[$a])) return $a;
        return isset($in['h']) ? 'veraenderungen' : (isset($in['k']) ? 'umsatz' : '');
    }

    public static function seite(\PraxisherzModul $k, array $in): string {
        $bestand = Einlesen::bestand(); $q = self::quartal($bestand, $in['q'] ?? null); $ansicht = self::ansicht($in);
        $rueck = is_string($in['lauf'] ?? null) && self::$r['einlesen'] && Einlesen::lauf($in['lauf']) ? self::rueck($in['lauf'], $q) : '';
        if ($q === null) return self::kopfzeile('/') . self::leer();
        $e = self::bereiche($q); $kz = $ansicht === 'umsatz' && is_string($in['k'] ?? null) && isset(Kennzahlen::REIHEN[$in['k']]) ? ['k' => $in['k']] : []; $dazu = ($ansicht !== '' ? ['ansicht' => $ansicht] : []) + $kz;
        // Rot über dem Inhalt, auch wenn ein anderes Quartal gewählt ist; Gelb steht als Satz bei den Grenzen
        $warn = ($n = Warnung::neuestes()) === null ? null : Warnung::stand($n);
        $o = self::kopfzeile('/') . $rueck . '<div class="aw-zeit aw-oben">' . self::chips($bestand, $q, '/uebersicht', $dazu)  . self::werkzeug($q, $dazu) . '</div>'
            . '<div class="aw-reiter">' . self::hauptreiter(isset(self::TEILE[$ansicht]) ? 'Überblick' : self::REITER[$ansicht], $q, ' data-aw-anker="' . self::h((string)json_encode(self::ANKER)) . '"');
        $o .= '<p class="muted">' . implode(' · ', array_filter([self::kurzLaufend($e, $q), self::verglichen($q, $e), self::standSatz(array_map(static fn(array $x): array => $x['jetzt'], $e))])) . '</p></div>';
        if (isset(self::TEILE[$ansicht])) $o .= self::teilzeile(array_map(static fn(string $id, string $t): array => ['/uebersicht?' . http_build_query(['q' => $q] + ($id !== '' ? ['ansicht' => $id] : [])), $t, $id === $ansicht], array_keys(self::TEILE), self::TEILE), 'Überblick'); elseif ($ansicht === 'grenzen') $o .= VergleichAnsicht::grenzteile('alle', $q);
        $o .= VergleichAnsicht::warnzeile($warn);      // unter den Reitern, damit sie auf jeder Seite an derselben Stelle stehen
        return $o . match ($ansicht) {
            'umsatz' => self::umsatz($q, $e, $in),
            'grenzen' => VerlaufAnsicht::grenzenSeite($q),
            'veraenderungen' => self::laufend($e, $q) . self::veraenderungen($k, $q, $in),
            'praxis' => self::praxis($k, $q, $e),
            default => VerlaufAnsicht::ueberblick($k, $q) . self::fehltSatz($q, $e),
        };
    }

    /** Je Bereich die Einlesung und das ganze Quartal, mit dem verglichen wird, wie in Vergleich, aber ohne die Zeilen zu laden. @return array<string,array{jetzt:array<string,mixed>, vor:?array<string,mixed>, laufend:bool}> */
    private static function bereiche(string $q): array {
        $aus = [];
        foreach (array_keys(Statistik::BEREICHE) as $b) {
            if (($e = Einlesen::aktiv($q, $b)) === null) continue; $vor = null;
            foreach ([4, 1] as $n) if ($vor === null && ($v = Einlesen::aktiv(Quartal::minus($q, $n), $b)) !== null && (int)$v['voll'] === 1) $vor = $v;
            $aus[$b] = ['jetzt' => $e, 'vor' => $vor, 'laufend' => (int)$e['voll'] !== 1];
        }
        return $aus;
    }
    private static function kurzLaufend(array $e, string $q): string {
        $l = array_filter($e, static fn(array $x): bool => $x['laufend']); if (!$l) return '';
        return '<strong>' . (Quartal::laufend() === $q ? 'läuft noch' : 'nicht vollständig') . ', Stand ' . Quartal::tag(min(array_map(static fn(array $x): string => (string)$x['jetzt']['stand'], $l)), false) . '</strong>';
    }

    /** Höchstens ein Satz: das Wichtigste, was für den Umsatz noch fehlt */
    private static function fehltSatz(string $q, array $e): string {
        $satz = static fn(string $t, string $ziel, string $link): string => '<p class="aw-nochwas">' . self::ico('info') . '<span>' . $t . ($ziel === '' ? '.' : ': <a href="' . $ziel . '">' . $link . '</a>') . '</span></p>';
        if (Quartal::laufend() !== $q && array_filter($e, static fn(array $x): bool => $x['laufend'])) return $satz('Das Quartal ist nicht vollständig', self::$r['einlesen'] ? self::a('/einlesen?q=' . $q) : '', 'Einlesen');
        if (!array_filter(array_column($e, 'vor'))) return $satz('Noch kein Vergleich', self::$r['einlesen'] ? self::a('/einlesen?q=' . Quartal::minus($q, 4)) : '', 'Früheres Quartal einlesen');
        if (!Zahl::$geld) return '';
        $z = Zuschlaege::zu($q); $n = $z->grund() === '' ? $z->fehlen() : 0;
        if ($n > 0) return $satz(($n === 1 ? 'Eine Angabe fehlt' : $n . ' Angaben fehlen') . ', Schätzung zu niedrig', VerlaufAnsicht::reiter($q, 'umsatz', ['k' => 'umsatz'] + VerlaufAnsicht::zumBild()) . '#' . DazuAnsicht::OFFEN, self::$r['admin'] ? 'Eintragen' : 'Ansehen');
        return Preishinweis::offen(array_map(static fn(array $x): array => $x['jetzt'], $e)) ? $satz('Bei einigen Leistungen fehlt der Betrag, Umsatz zu niedrig', VerlaufAnsicht::reiter($q, 'praxis') . '#preise', 'Ansehen') : '';
    }

    private static function umsatz(string $q, array $e, array $in): string {
        $o = BescheidAnsicht::hinweis($q) . ErfahrungAnsicht::hinweis($q) . Preishinweis::karte(array_map(static fn(array $x): array => $x['jetzt'], $e), true);
        [$dazu, $vorhalte] = ZuschlagAnsicht::start($q); $summen = $posten = '';
        if (Zahl::$geld) { $w = new Vergleich($q, new Gruppen()); $summen = self::summen($w); $posten = $w->hatVergleich() ? '' : self::posten($w); }
        return $o . VerlaufAnsicht::oben($q, $in, $dazu . $posten, $summen . $vorhalte);
    }

    private static function praxis(\PraxisherzModul $k, string $q, array $e): string {
        $links = UebersichtAnsicht::pruefen($k, $q); $alter = UebersichtAnsicht::alter($q); $preise = Preishinweis::karte(array_map(static fn(array $x): array => $x['jetzt'], $e));
        $o = ($links . $alter === '' ? '' : '<div class="aw-ueb' . ($links === '' || $alter === '' ? ' eins' : ' oben') . '">' . $links . $alter . '</div>') . ($alter === '' ? VerlaufAnsicht::spaeter('Das Alter der Patienten und die Hinweise zur Abrechnung kommen') : '')
            . UebersichtAnsicht::regeln($k, $q) . ($preise === '' ? '' : '<section class="card aw-preise" id="preise"><h2>Ergänzte und fehlende Beträge</h2>' . $preise . '</section>');
        return $o !== '' ? $o : '<section class="card">' . \PraxisherzModul::leer('team', 'Hier stehen Alter der Patienten, offene Regeln und ergänzte Beträge. Für dieses Quartal gibt es dazu nichts.') . '</section>';
    }

    private static function veraenderungen(\PraxisherzModul $k, string $q, array $in): string {
        $w = new Vergleich($q, new Gruppen()); if (!$w->hatVergleich()) return self::ohneVergleich($w);
        $alle = Regeln::fuer($w); $geprueft = Regeln::geprueft();
        $offen = array_values(array_filter($alle, static fn(array $x): bool => !isset($geprueft[$x['kennung']])));
        $fertig = array_values(array_filter($alle, static fn(array $x): bool => isset($geprueft[$x['kennung']])));
        [$ansehen, $gut] = [array_values(array_filter($offen, static fn(array $x): bool => !$x['gut'])), array_values(array_filter($offen, static fn(array $x): bool => $x['gut']))];
        $wahl = $in['h'] ?? null; $x = null;
        foreach ($alle as $e) if ($e['kennung'] === $wahl) $x = $e;
        $x ??= $ansehen[0] ?? $gut[0] ?? null;
        $aktiv = $x['kennung'] ?? '';
        $o = '<div class="aw-zwei"><div class="aw-links"><h2>Das sollten Sie ansehen</h2>' . self::liste($ansehen, $q, $aktiv, $w->laufend() ? 'Solange das Quartal läuft, steht hier nur, was neu ist.' : 'Nichts Auffälliges.')
            . '<h2>Das läuft gut</h2>' . self::liste($gut, $q, $aktiv, 'Hier steht, was deutlich mehr geworden ist. Zurzeit nichts.');
        if ($fertig) $o .= '<details class="aw-fertig"' . (in_array($aktiv, array_column($fertig, 'kennung'), true) ? ' open' : '') . '><summary>Geprüft (' . count($fertig) . ')</summary>' . self::karten($fertig, $q, $aktiv, $geprueft) . '</details>';
        return $o . '</div><div class="aw-rechts">' . ($x !== null ? self::einzelheit($k, $w, $x, $geprueft[$x['kennung']] ?? null) : '') . '</div></div>';
    }

    /** Rechts in der Zeile: Einlesen, Beträge ausblenden, Excel, PDF. @param array<string,string> $dazu damit der Reiter bleibt */
    private static function werkzeug(string $q, array $dazu): string {
        $aus = !Zahl::$geld; $o = '<div class="aw-werkzeug">' . (self::$r['einlesen'] ? '<a class="button secondary mit-icon" href="' . self::a('/einlesen') . '">' . self::ico('import') . 'Einlesen</a>' : '');
        if (self::$r['betraege']) { $o .= '<form method="get" action="' . self::a('/uebersicht') . '" data-nicht-merken>'; foreach (['q' => $q] + $dazu as $n => $x) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h($x) . '">'; $o .= '<span id="aw-geld">Beträge ausblenden</span><button class="schalter' . ($aus ? ' an' : '') . '" name="betraege" value="' . ($aus ? 'an' : 'aus') . '" role="switch" aria-checked="' . ($aus ? 'true' : 'false') . '" aria-labelledby="aw-geld"></button></form>'; }
        foreach (['xlsx' => ['tabelle', 'Als Excel speichern'], 'pdf' => ['dokument', 'Als PDF speichern']] as $art => [$s, $t]) $o .= '<a class="ib" href="' . self::a('/uebersicht.' . $art . '?q=' . $q) . '" title="' . $t . '" aria-label="' . $t . '" download>' . self::ico($s) . '</a>';
        return $o . '</div>';
    }

    private static function rueck(string $lauf, ?string $q): string {
        return self::form('zurueck', ['lauf' => $lauf, 'q' => (string)$q], '<span role="status">Eingelesen.</span><button class="secondary mit-icon">' . self::ico('zurueck') . 'Rückgängig</button>', 'rueck', ' data-nicht-merken');
    }

    private static function liste(array $e, string $q, string $aktiv, string $leer): string {
        if (!$e) return '<p class="muted aw-nichts">' . $leer . '</p>';
        $rest = array_slice($e, self::ZEIGEN);
        return self::karten(array_slice($e, 0, self::ZEIGEN), $q, $aktiv) . ($rest ? '<details class="aw-fertig"' . (in_array($aktiv, array_column($rest, 'kennung'), true) ? ' open' : '') . '><summary>' . count($rest) . ' weitere</summary>' . self::karten($rest, $q, $aktiv) . '</details>' : '');
    }
    private static function karten(array $e, string $q, string $aktiv, array $geprueft = []): string {
        $o = '<ul class="aw-karten" data-tasten-liste>';
        foreach ($e as $x) {
            $g = $geprueft[$x['kennung']] ?? null;
            $o .= '<li><a class="aw-karte' . ($x['kennung'] === $aktiv ? ' an' : '') . '" href="' . VerlaufAnsicht::reiter($q, 'veraenderungen', ['h' => $x['kennung']]) . '#aw-einzel"' . ($x['kennung'] === $aktiv ? ' aria-current="true"' : '') . '><span><strong>' . self::h($x['titel']) . '</strong><small>' . self::h($x['zeile']) . '</small></span>'
                . ($g !== null ? '<span class="tag ok">geprüft</span>' : '<span class="tag ' . ($x['marke'] === 'mehr' ? 'ok' : ($x['marke'] === 'prüfen' ? 'warn' : 'opt')) . '">' . $x['marke'] . '</span>') . '</a></li>';
        }
        return $o . '</ul>';
    }

    private static function ohneVergleich(Vergleich $w): string {
        $q = $w->quartal;
        return '<section class="card"><h2>Noch kein Vergleich</h2><p>Bitte lesen Sie frühere Quartale ein, am besten ' . Quartal::name(Quartal::minus($q, 4)) . '. Dann steht hier, was sich geändert hat.</p>'
            . (self::$r['einlesen'] ? '<p><a class="button primary mit-icon" href="' . self::a('/einlesen?q=' . Quartal::minus($q, 4)) . '">' . self::ico('import') . 'Früheres Quartal einlesen</a></p>' : '') . '</section>';
    }

    private static function einzelheit(\PraxisherzModul $k, Vergleich $w, array $x, ?array $geprueft): string {
        $o = '<section class="card aw-einzel" id="aw-einzel"><h2>' . self::h($x['kopf']) . '</h2>';
        foreach ($x['saetze'] as $i => $s) $o .= '<p' . ($i > 0 ? ' class="aw-dazu"' : '') . '>' . self::h($s) . '</p>';
        if ($x['zeilen']) {
            $b = $w->bereiche[$x['zeilen'][0]['b']]; $vq = (string)$b['vor']['quartal']; $paar = count($x['zeilen']) === 2 && $x['marke'] === 'Frage';
            $bloecke = $paar ? array_map(static fn(array $z): array => [$z['z'], [$z]], $x['zeilen']) : [['', $x['zeilen']]];
            foreach ($bloecke as [$titel, $zeilen]) {
                $je = self::$r['aerzte'] ? $w->jeArzt($zeilen) : [];
                $alle = ['name' => $je ? 'Alle zusammen' : 'Praxis', 'jetzt' => array_sum(array_column($zeilen, 'jetzt')), 'vor' => array_sum(array_column($zeilen, 'vor'))];
                // Ein Arzt mit genau diesen Zahlen: eine Zeile genügt
                if (count($je) === 1 && $je[0]['jetzt'] === $alle['jetzt'] && $je[0]['vor'] === $alle['vor']) [$alle, $je] = [$je[0], []];
                $o .= self::tabelle($je ? [...$je, $alle] : [$alle], $titel, $w->quartal, $vq, $b['laufend']);
            }
            $o .= self::legende($w->quartal, $vq);
        }
        $o .= '<p class="muted aw-grund">Den Grund zeigt die Zahl nicht. In T2med sehen Sie in der Statistik per Doppelklick auf die Anzahl, bei welchen Patienten die Ziffer steht.</p>';
        if (count($x['zeilen']) === 1) $o .= '<p><a class="mit-icon" href="' . self::a(self::ziffer($x['zeilen'][0], $w->quartal)) . '">' . self::ico('verlauf') . 'Verlauf über die Quartale</a></p>';
        if ($geprueft !== null) {
            return $o . '<div class="aw-geprueft">' . self::ico('haken') . '<span>Geprüft, ist in Ordnung: ' . self::h($geprueft['wer']) . ', ' . Quartal::tag(Quartal::tagVon($geprueft['zeit'])) . '</span>'
                . self::form('geprueft-weg', ['kennung' => $x['kennung'], 'q' => $w->quartal], '<button class="link">Aufheben</button>', 'inline') . '</div></section>';
        }
        $o .= '<div class="aw-tun">';
        if (in_array('tasks', $k->menue()['ids'], true)) $o .= '<button type="button" class="primary mit-icon" data-aw-aufgabe aria-expanded="false" aria-controls="aw-aufgabe">' . self::ico('plus') . 'Aufgabe daraus machen</button>';
        if (!$x['gut']) $o .= self::form('geprueft', ['kennung' => $x['kennung'], 'q' => $w->quartal], '<button class="secondary mit-icon">' . self::ico('haken') . 'Geprüft, ist in Ordnung</button>', 'inline');
        $o .= '</div>';
        if (in_array('tasks', $k->menue()['ids'], true)) {
            $pfad = (string)array_search('tasks', $k->menue()['ids'], true);
            $text = mb_substr('Auswertung ' . Quartal::name($w->quartal) . ': ' . $x['titel'] . ' (' . $x['zeile'] . '). Bitte prüfen.', 0, 200);
            $o .= '<form class="aw-aufgabe" id="aw-aufgabe" data-tasks="' . self::h($pfad) . '" hidden><label>Aufgabe<textarea name="text" maxlength="200" rows="3" required>' . self::h($text) . '</textarea></label><div class="form-zwei"><label>Für<select name="an"></select></label><label>Bis<select name="bis"></select></label></div>'
                . '<p><button class="primary">Aufgabe anlegen</button> <button type="button" class="secondary" data-aw-zu>Abbrechen</button></p><p class="aw-stand-aufgabe" role="status"></p></form>';
        }
        return $o . '</section>';
    }

    private static function tabelle(array $zeilen, string $titel, string $q, string $vq, bool $laufend): string {
        $max = max(1, ...array_map(static fn(array $z): int => max($z['jetzt'], (int)$z['vor']), $zeilen));
        $o = '<table class="aw-aerzte"><thead><tr><th>' . ($titel !== '' ? self::h($titel) : (self::$r['aerzte'] ? 'Arzt' : '')) . '</th><th class="z">' . Quartal::kurz($q) . '</th><th class="z">' . Quartal::kurz($vq) . '</th><th class="aw-b"></th>' . ($laufend ? '' : '<th class="z">Änderung</th>') . '</tr></thead><tbody>';
        foreach ($zeilen as $z) $o .= '<tr><td>' . self::h($z['name']) . '</td><td class="z"><strong>' . Zahl::tausend($z['jetzt']) . '</strong></td><td class="z muted">' . Zahl::tausend((int)$z['vor']) . '</td><td class="aw-b">' . Balken::paar($z['jetzt'], (int)$z['vor'], $max) . '</td>'
            . ($laufend ? '' : '<td class="z">' . ((int)$z['vor'] === 0 ? '–' : Zahl::prozent($z['jetzt'] / $z['vor'] - 1)) . '</td>') . '</tr>';
        return $o . '</tbody></table>';
    }

    /** Größte Posten je Bereich, wenn es noch nichts zu vergleichen gibt */
    private static function posten(Vergleich $w): string {
        if (!Zahl::$geld) return '';
        $o = '<section class="card"><h2>Größte Posten</h2>';
        foreach ($w->bereiche as $b => $_) {
            $z = array_values(array_filter($w->zeilen, static fn(array $x): bool => $x['b'] === $b && $x['summe'] > 0));
            usort($z, static fn(array $x, array $y): int => $y['summe'] <=> $x['summe']);
            $z = array_slice($z, 0, 5);
            if (!$z) continue;
            $o .= '<h3>' . Statistik::BEREICHE[$b] . '</h3><table class="aw-aerzte aw-posten"><thead><tr><th>Ziffer</th><th class="z">Anzahl</th><th class="aw-b"></th><th class="z">Summe</th></tr></thead><tbody>';
            foreach ($z as $x) $o .= '<tr><td><a href="' . self::a(self::ziffer($x, $w->quartal)) . '">' . self::h($x['z']) . '</a> ' . self::h($w->gruppen->name($x['b'], $x['v'], $x['z'], $x['text'], 48)) . ($b === 'ebm' ? '' : ' <small class="muted">' . self::h($b === 'hzv' ? $w->gruppen->vertrag($x['v']) : $x['a']) . '</small>') . '</td><td class="z">' . Zahl::tausend($x['jetzt']) . '</td><td class="aw-b">' . Balken::paar(intdiv($x['summe'], Zahl::EURO), null, intdiv($z[0]['summe'], Zahl::EURO)) . '</td><td class="z">' . Zahl::euro($x['summe'], false) . '</td></tr>';
            $o .= '</tbody></table>';
        }
        return $o . '</section>';
    }

    /** Summen laut Statistik: EBM, HZV je Vertrag, Privat je Abrechnungsart, IGeL für sich */
    private static function summen(Vergleich $w): string {
        if (!Zahl::$geld) return '';
        $bloecke = [];
        foreach ($w->zeilen as $z) {
            [$b, $unter] = match ($z['b']) { 'ebm' => ['EBM', ''], 'hzv' => ['HZV', $w->gruppen->vertrag($z['v'])], default => preg_match('/^igel/i', $z['a']) ? ['IGeL', ''] : ['Privat', $z['a'] !== '' ? $z['a'] : 'ohne Abrechnungsart'] };
            foreach (["$b\t", "$b\t$unter"] as $s) {
                $a = $bloecke[$b][$s] ?? ['name' => explode("\t", $s)[1], 'anzahl' => 0, 'jetzt' => 0, 'vor' => $z['vor'] === null ? null : 0, 'laufend' => $z['laufend']];
                $a['anzahl'] += $z['jetzt']; $a['jetzt'] += $z['summe']; if ($a['vor'] !== null) $a['vor'] += (int)$z['summe_vor'];
                $bloecke[$b][$s] = $a;
                if ($unter === '') break;
            }
        }
        $vq = $w->vorquartale(); $mit = $vq !== [];
        $o = '<section class="card aw-summen"><div class="kartenkopf"><h2>Zahlen aus T2med ohne Zuschläge</h2>' . \PraxisherzModul::hilfe(self::GELD) . '</div>'; $unter = '';
        $kopf = '<table class="aw-aerzte"><thead><tr><th>Bereich</th><th class="z">' . Quartal::kurz($w->quartal) . '</th>' . ($mit ? '<th class="z">' . (count($vq) === 1 ? Quartal::kurz($vq[0]) : 'Vergleich') . '</th><th class="z">Änderung</th>' : '') . '</tr></thead><tbody>'; $o .= $kopf;
        foreach (array_intersect_key(['EBM' => 1, 'HZV' => 1, 'Privat' => 1, 'IGeL' => 1], $bloecke) as $b => $_) {
            uasort($bloecke[$b], static fn(array $x, array $y): int => [$x['name'] !== '', $y['jetzt']] <=> [$y['name'] !== '', $x['jetzt']]);
            if (count($bloecke[$b]) === 2 || $b === 'HZV' && !Regelwerk::mitHzv()) $bloecke[$b] = array_slice($bloecke[$b], 0, 1);
            foreach ($bloecke[$b] as $a) { $z = '<tr' . ($a['name'] === '' ? '' : ' class="aw-unter"') . '><td>' . self::h($a['name'] === '' ? $b : $a['name']) . '</td><td class="z">' . Zahl::euro($a['jetzt'], false) . '</td>'
                . ($mit ? '<td class="z muted">' . ($a['vor'] === null ? '–' : Zahl::euro($a['vor'], false)) . '</td><td class="z">' . ($a['laufend'] ? '' : ($a['vor'] === null || $a['vor'] <= 0 ? '–' : Zahl::prozent($a['jetzt'] / $a['vor'] - 1))) . '</td>' : '') . '</tr>'; if ($a['name'] === '') $o .= $z; if (count($bloecke[$b]) > 1) $unter .= $z; }
        }
        $o .= '</tbody></table>' . ($unter === '' ? '' : '<details class="aw-mehr"><summary>Je Vertrag und Abrechnungsart</summary>' . $kopf . $unter . '</tbody></table></details>');
        $fehlt = array_diff_key(Statistik::BEREICHE, $w->bereiche);
        if ($fehlt) $o .= '<p class="muted">Für ' . Quartal::name($w->quartal) . ' nicht eingelesen: ' . implode(', ', $fehlt) . '.</p>';
        // Die Ziffer für den Arztkontakt wird jedes Mal angesetzt: Steht daran ein Betrag, ist er so oft in der Summe
        $k = array_filter($w->zeilen, static fn(array $z): bool => $z['b'] === 'hzv' && $z['bezug']);
        if ($k) {
            $e = array_sum(array_column($k, 'summe')); $n = array_sum(array_column($k, 'jetzt'));
            $o .= '<p class="hilfe-zeile muted"><span>Arztkontakte (' . self::h(implode(', ', array_unique(array_column($k, 'z')))) . '): ' . Zahl::tausend($n) . ($e > 0 ? ', in der Summe der HZV mit ' . Zahl::euro($e) . ' enthalten. Abgerechnet wird die Ziffer in der Regel nur einmal im Quartal.' : '') . '</span>' . \PraxisherzModul::hilfe(self::kontakteHilfe($w->gruppen)) . '</p>';
        }
        return $o . '</section>';
    }
}
