<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Seite „Dienstplan“ (Wahl des Nutzers 02.12.2026: Wochenplan nach Personen, dazu die Ansicht nach Arbeitsplätzen):
 * Woche nach Personen, Woche nach Arbeitsplätzen, Tausch. Schreiben, Veröffentlichen und Bestätigen nur mit dem Recht „dienstplan“.
 * Seit 05.12.2026 (Wahl des Nutzers: Entwurf B mit der Tagesansicht aus C): jeder Dienst als Balken auf einer Zeitleiste, Pausen mit Uhrzeit
 * in eigener Farbe, Arbeitsplatz je Block zwischen den Pausen; ein Klick auf den Wochentag zeigt den Tag stundengenau (?zeit=<Datum>).
 * Die Balken sind SVG mit Prozentangaben, weil die Seite keine style-Attribute erlaubt.
 * Seit 22.12.2026 (Wunsch des Nutzers: „nur schicht und arbeitsplatz zeigen“) stehen in der Woche nur Schicht und Arbeitsplatz; die Balken gibt es noch in der
 * Tagesansicht, die genauen Zeiten im title und in der Tageskarte.
 * Seit 21.12.2026 (Wahl des Nutzers: Entwurf A mit Ziehen aus B und Vorschlägen aus C): links die Woche, rechts neben dem Plan die Karte zu dem, was gewählt ist –
 * Tag einer Person (?ma=&tag=), Lücke (?luecke=), Ausfall (?ausfall=) oder Umlegen (?zug=&zma=&ztag=). Alles sind Links und Formulare; dienstplan.js lädt nur den
 * Bereich [data-dp] neu, damit die Seite nicht springt, und zieht Dienste über Praxisherz.ziehen.
 */
final class DienstAnsicht {
    /** Ansicht → Text */
    public const ANSICHTEN = ['plan' => 'Nach Personen', 'plaetze' => 'Nach Arbeitsplätzen', 'tausch' => 'Tausch'];

    private static function h(string $t): string { return pe_h($t); }
    private static function u(array $q): string { return Ansicht::u('/dienstplan', $q); }
    private static function darf(): bool { return Ansicht::$r['dienstplan']; }
    private static function tagText(string $d): string { return Zeiten::wochentag($d) . ' ' . substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.'; }

    /** „Dana Beispiel, Do 24.12.: “ – Anfang der Meldungen nach einer Änderung */
    public static function wer(array $m, string $tag): string { return $m['name'] . ', ' . (preg_match('/^\d{4}-\d\d-\d\d$/D', $tag) ? self::tagText($tag) : '') . ': '; }

    /** „Verschoben: Dana Beispiel Do 24.12. → Ben Beispiel Fr 25.12.“ */
    public static function zugText(array $plan, bool $tausch): string {
        return ($tausch ? 'Getauscht: ' : 'Verschoben: ') . $plan['von']['name'] . ' ' . self::tagText((string)$plan['dienst']['datum']) . ($tausch ? ' ↔ ' : ' → ') . ($plan['von']['id'] === $plan['an']['id'] ? '' : $plan['an']['name'] . ' ') . self::tagText($plan['tag']);
    }

    private static function platzName(int $id): string { return $id > 0 ? (Dienst::plaetze()[$id] ?? 'Arbeitsplatz entfernt') : ''; }

    /** Arbeitsplätze eines Dienstes in der Reihenfolge der Blöcke: „Empfang → Labor“. */
    public static function platzText(array $d): string {
        return implode(' → ', array_filter(array_map(fn($id) => $id > 0 ? self::platzName($id) : (count(Dienst::platzFolge($d)) > 1 ? 'ohne Platz' : ''), Dienst::platzFolge($d)), fn($t) => $t !== ''));
    }

    /** Uhrzeit und Pause eines Dienstes. */
    private static function zeitText(array $d): string {
        $p = Dienst::pausenText($d);
        return Dienst::spanne($d) . ($p !== '' ? ' · Pause ' . $p : '');
    }

    // ---- Balken -----------------------------------------------------------------------------------------------------------------

    /** Zeitrahmen der Balken: 7 bis 19 Uhr, auf volle Stunden um alle Dienste der Woche erweitert. @return array{0:int,1:int} */
    private static function rahmen(array $dienste): array {
        $ab = 420; $bis = 1140;
        foreach ($dienste as $tage) foreach ($tage as $liste) foreach ($liste as $x) { $ab = min($ab, intdiv((int)$x['von'], 60) * 60); $bis = max($bis, (int)ceil((int)$x['bis'] / 60) * 60); }
        return [$ab, $bis];
    }

    /** Anteil am Zeitrahmen als Prozentangabe für SVG. */
    private static function pz(int $minuten, array $r): string { return rtrim(rtrim(number_format($minuten * 100 / ($r[1] - $r[0]), 2, '.', ''), '0'), '.') . '%'; }

    /** Ein Stück des Balkens mit Beschriftung, die am Rand des Stücks abgeschnitten wird. */
    private static function stueck(string $kl, int $von, int $bis, array $r, string $text = ''): string {
        $x = self::pz($von - $r[0], $r); $w = self::pz($bis - $von, $r);
        return '<rect class="' . $kl . '" x="' . $x . '" y="0" width="' . $w . '" height="100%" />'
            . ($text !== '' ? '<svg class="' . $kl . '" x="' . $x . '" y="0" width="' . $w . '" height="100%"><text x="5" y="50%">' . self::h($text) . '</text></svg>' : '');
    }

    /** Tagesansicht: die Dienste eines Tages als Balken mit Stundenstrichen, je Block die Farbe seines Arbeitsplatzes, Pausen mit Uhrzeit in eigener Farbe. */
    private static function balken(array $liste, array $r): string {
        static $schichten = null;
        $schichten ??= Dienst::schichtNamen();
        $text = [];
        $in = '';
        for ($t = $r[0] + 60; $t < $r[1]; $t += 60) $in .= '<rect class="st" x="' . self::pz($t - $r[0], $r) . '" y="0" width="1" height="100%" />';
        foreach ($liste as $d) {
            $text[] = self::zeitText($d) . (self::platzText($d) !== '' ? ', ' . self::platzText($d) : '');
            foreach (Dienst::bloecke($d) as $i => $b) {
                $name = $b['platz'] > 0 ? self::platzName($b['platz']) : ($i === 0 ? ($schichten[(int)$d['schicht']] ?? '') : '');
                $in .= self::stueck(Dienst::farbKlasse($b['platz']), $b['von'], $b['bis'], $r, $name);
            }
            foreach (Dienst::pausen($d) as $p) $in .= self::stueck('pause', $p[0], $p[1], $r, 'Pause');
        }
        return '<svg class="pe-bk gross" role="img" aria-label="' . self::h(implode('; ', $text)) . '"><rect class="hg" x="0" y="0" width="100%" height="100%" />' . $in . '</svg>';
    }

    /** Stundenachse der Tagesansicht. */
    private static function achse(array $r): string {
        $o = '<svg class="pe-bk achse" aria-hidden="true">';
        $schritt = $r[1] - $r[0] > 840 ? 120 : 60;
        for ($t = $r[0]; $t <= $r[1]; $t += $schritt) $o .= '<text class="' . ($t === $r[0] ? 'l' : ($t + $schritt > $r[1] && $t === $r[1] ? 'r' : 'm')) . '" x="' . self::pz($t - $r[0], $r) . '" y="50%">' . intdiv($t, 60) . '</text>';
        return $o . '</svg>';
    }

    /**
     * Wie viele Personen gleichzeitig arbeiten (Pausen zählen nicht): Abschnitte zwischen dem ersten Beginn und dem letzten Ende.
     * @return list<array{von:int, bis:int, n:int}>
     */
    public static function anwesend(array $dienste): array {
        $bl = [];
        foreach ($dienste as $liste) foreach ($liste as $d) foreach (Dienst::bloecke($d) as $b) $bl[] = $b;
        if (!$bl) return [];
        $grenzen = array_values(array_unique(array_merge(array_column($bl, 'von'), array_column($bl, 'bis'))));
        sort($grenzen);
        $out = [];
        for ($i = 0; $i < count($grenzen) - 1; $i++) {
            $n = count(array_filter($bl, fn($b) => $b['von'] <= $grenzen[$i] && $b['bis'] >= $grenzen[$i + 1]));
            if ($out && end($out)['n'] === $n) $out[count($out) - 1]['bis'] = $grenzen[$i + 1];
            else $out[] = ['von' => $grenzen[$i], 'bis' => $grenzen[$i + 1], 'n' => $n];
        }
        return $out;
    }

    /** Tagesansicht: alle Personen untereinander auf einer langen Zeitleiste, darunter die Zahl der Anwesenden (eine oder keine = rot). */
    private static function tagesansicht(array $team, string $tag, array $tage, array $dienste, array $bel, ?array $ich, array $r, array $q, string $montag): string {
        $leitung = self::darf();
        $zu = self::u($q + ['woche' => $montag === Zeiten::montag(Zeiten::heute()) ? '' : $montag]);
        $o = '<div class="pe-dz" id="dp-zeit"><div class="pe-dz-kopf"><h3>Tagesansicht</h3><nav class="pe-dz-tage" aria-label="Tag">';
        foreach ($tage as $d) $o .= '<a href="' . self::h(self::u($q + ['woche' => $montag, 'zeit' => $d])) . '#dp-zeit"' . ($d === $tag ? ' class="on" aria-current="true"' : '') . '>' . self::tagText($d) . '</a>';
        $o .= '</nav><span class="pe-fuell"></span><a class="ib" href="' . self::h($zu) . '" title="Tagesansicht schließen" aria-label="Tagesansicht schließen">' . Ansicht::ico('schliessen') . '</a></div>' . self::zuStreifen($tag)
            . '<div class="pe-breit"><table class="pe-dz-t"><thead><tr><th class="n" scope="col">Name</th><th scope="col"><span class="sr-only">Uhrzeit</span>' . self::achse($r) . '</th></tr></thead><tbody>';
        $amTag = [];
        foreach ($team as $m) {
            $id = (int)$m['id'];
            $eigen = $ich && $id === (int)$ich['id'];
            $liste = $dienste[$id][$tag] ?? [];
            $a = $bel[$id][$tag] ?? null;
            [$kl, $text] = self::leer($m, $tag, $a && ($a['halb'] === '' || !$liste) ? $a : null, (bool)$eigen);
            if (!$liste && $kl === 'we') continue;
            if ($liste) $amTag[$id] = $liste;
            $zeile = '';
            foreach ($liste as $x) $zeile .= ($zeile !== '' ? ' · ' : '') . self::h(self::zeitText($x) . (self::platzText($x) !== '' ? ' · ' . self::platzText($x) : '') . ((string)$x['notiz'] !== '' ? ' · ' . $x['notiz'] : ''));
            if (!$liste) $zeile = $text !== '' ? self::h($text) : 'kein Dienst eingetragen';
            elseif ($a && $a['halb'] !== '') $zeile .= ' · ' . self::h(UrlaubAnsicht::sicht($a, (bool)$eigen)[1]);
            $name = self::h($m['name']);
            if ($leitung) $name = '<a href="' . self::h(self::u($q + ['woche' => $montag, 'ma' => $id, 'tag' => $tag])) . '#dp-tag" title="Dienst ändern">' . $name . '</a>';
            $o .= '<tr' . ($eigen ? ' class="ich"' : '') . '><th class="n" scope="row">' . $name . '</th><td>' . self::balken($liste, $r) . '<span class="pe-bk-t">' . $zeile . '</span></td></tr>';
        }
        $an = self::anwesend($amTag);
        if ($an) {
            $in = '';
            foreach ($an as $x) {
                $in .= '<rect class="' . ($x['n'] > 1 ? 'nm' : 'n1') . '" x="' . self::pz($x['von'] - $r[0], $r) . '" y="0" width="' . self::pz($x['bis'] - $x['von'], $r) . '" height="100%" />'
                    . '<text class="' . ($x['n'] > 1 ? 'nm' : 'n1') . '" x="' . self::pz(intdiv($x['von'] + $x['bis'], 2) - $r[0], $r) . '" y="50%">' . $x['n'] . '</text>';
            }
            $knapp = array_filter($an, fn($x) => $x['n'] < 2);
            $o .= '<tr class="da"><th class="n" scope="row">Anwesend ' . Ansicht::hilfe('Wie viele Personen gleichzeitig arbeiten; Pausen mit Uhrzeit zählen nicht mit. Rot: nur eine Person oder niemand.') . '</th><td>'
                . '<svg class="pe-bk zahl" role="img" aria-label="' . self::h(implode(', ', array_map(fn($x) => Dienst::uhrText($x['von']) . '–' . Dienst::uhrText($x['bis']) . ': ' . $x['n'], $an))) . '"><rect class="hg" x="0" y="0" width="100%" height="100%" />' . $in . '</svg>'
                . ($knapp ? '<span class="pe-bk-t knapp">' . self::h('Nur eine Person oder niemand: ' . implode(', ', array_map(fn($x) => Dienst::uhrText($x['von']) . '–' . Dienst::uhrText($x['bis']), $knapp))) . '</span>' : '') . '</td></tr>';
        }
        elseif (!$amTag) $o .= '<tr class="da"><th class="n" scope="row"></th><td>An diesem Tag ist kein Dienst eingetragen.</td></tr>';
        return $o . '</tbody></table></div></div>';
    }

    /** Name der Schicht, wenn die Zeiten des Dienstes stimmen: zuerst die gewählte, sonst eine mit genau diesen Zeiten; '' = Dienst ohne feste Schicht. */
    private static function schichtName(array $d): string {
        $name = '';
        foreach (Dienst::schichten((int)$d['mitarbeiter']) as $x) {
            if ((int)$x['von'] !== (int)$d['von'] || (int)$x['bis'] !== (int)$d['bis']) continue;
            if ((int)$x['id'] === (int)$d['schicht']) return (string)$x['name'];
            if ($name === '') $name = (string)$x['name'];
        }
        return $name;
    }

    /** Ein Dienst in der Zeile seines Arbeitsplatzes: Person und Schicht, ohne feste Schicht die Uhrzeit; $link: Ziel zum Bearbeiten (nur Praxisleitung). */
    private static function kasten(array $d, string $link, string $name): string {
        $schicht = empty($d['teil']) ? self::schichtName($d) : '';   // ein Teil eines Dienstes ist keine Schicht, auch wenn die Zeiten zufällig passen
        $genau = $name . ', ' . self::zeitText($d);
        $in = '<b>' . self::h($name) . '</b><span' . ($schicht !== '' ? '' : ' class="z"') . '>' . self::h($schicht !== '' ? $schicht : Dienst::spanne($d)) . '</span>' . ((string)$d['notiz'] !== '' ? '<em>' . self::h((string)$d['notiz']) . '</em>' : '');
        $kl = 'pe-dienst pe-d ' . Dienst::farbKlasse((int)$d['platz']);
        return $link !== '' ? '<a class="' . $kl . '" href="' . self::h($link) . '" title="' . self::h('Dienst ändern: ' . $genau) . '">' . $in . '</a>' : '<span class="' . $kl . '" title="' . self::h($genau) . '">' . $in . '</span>';
    }

    /** Tage der Woche: Montag bis Freitag; Samstag und Sonntag nur, wenn dort jemand arbeitet, ein Dienst steht oder die Praxis eine Sonderöffnung hat. */
    private static function tage(string $montag, array $team, array $dienste): array {
        $bis = 5;
        for ($i = 5; $i < 7; $i++) {
            $d = Zeiten::plus($montag, $i);
            if (Dienst::besonders($d)[0] === 'sonder') $bis = $i + 1;
            foreach ($team as $m) if (isset($dienste[(int)$m['id']][$d]) || (Urlaub::stand((int)$m['id'], $d) && Urlaub::tagSoll($m, $d) > 0)) { $bis = $i + 1; break; }
        }
        $out = [];
        for ($i = 0; $i < $bis; $i++) $out[] = Zeiten::plus($montag, $i);
        return $out;
    }

    public static function seite(string $meldung, array $get): string {
        $heute = Zeiten::heute();
        $ich = Personal::zumLogin(Ansicht::$login, $heute);
        $leitung = self::darf();
        $o = '<div class="pe">' . Ansicht::kopfzeile('/dienstplan', ($get['ansicht'] ?? '') === 'tausch' && ($ich || $leitung) ? 'Tausch' : '') . '<div data-dp="' . Zeiten::heute() . '">' . self::rueckMeldung($get, $meldung);
        if (!$ich && !$leitung) {
            pe_modul();
            return $o . '<section class="card">' . \PraxisherzModul::leer('person', 'Mit Ihrem Konto ist noch keine Personalakte verknüpft. Die Praxisleitung trägt das in der Akte unter „Konto in Praxisherz“ ein.') . '</section></div></div>';
        }
        $montag = Dienst::woche($get['woche'] ?? null);
        $ansicht = isset(self::ANSICHTEN[$get['ansicht'] ?? '']) ? (string)$get['ansicht'] : 'plan';
        if ($ich) {
            foreach (Dienst::tauschUngesehen((int)$ich['id'], true) as $t) {
                $o .= '<p class="' . ($t['status'] === 'bestaetigt' ? 'notice' : 'error') . '" role="status">' . self::h('Tausch ' . self::tagText((string)$t['datum']) . ' ' . Dienst::uhrText((int)$t['d_von']) . '–' . Dienst::uhrText((int)$t['d_bis'])
                    . ' (' . $t['von_name'] . ' → ' . $t['an_name'] . ') wurde ' . Dienst::TAUSCH[$t['status']] . ($t['e_name'] !== '' ? ' von ' . $t['e_name'] : '') . '.') . '</p>';
            }
        }
        if ($ich) $o .= self::einspringenKarten((int)$ich['id'], self::u([]));
        $o .= self::praxisurlaubMeldung(self::u(['ansicht' => $ansicht === 'plan' ? '' : $ansicht, 'woche' => $montag]));
        $offen = count(Dienst::tauschListe($leitung ? ['offen', 'angenommen'] : ['offen']));
        $wartet = $leitung ? count(Dienst::tauschListe(['angenommen'])) : 0;   // rot nur, was die Leitung bestätigen muss
        $o .= '<nav class="unter-reiter" aria-label="Ansichten">';
        foreach (self::ANSICHTEN as $k => $text) {
            if ($k === 'plaetze' && !Dienst::plaetze()) continue;
            $o .= '<a href="' . self::h(self::u(['ansicht' => $k === 'plan' ? '' : $k, 'woche' => $k === 'tausch' || $montag === Zeiten::montag($heute) ? '' : $montag])) . '"' . ($k === $ansicht ? ' class="on" aria-current="page"' : '') . '>' . $text
                . ($k === 'tausch' && $offen > 0 ? ' <span class="zaehler' . ($wartet > 0 ? '' : ' leise') . '" title="' . ($wartet > 0 ? $wartet . ' warten auf Ihre Bestätigung' : 'angeboten') . '">' . ($wartet > 0 ? $wartet : $offen) . '</span>' : '') . '</a>';
        }
        $o .= '</nav>';
        if ($ansicht === 'tausch') return $o . self::tausch($ich) . '</div></div>';
        if ($ansicht === 'plaetze' && !Dienst::plaetze()) $ansicht = 'plan';
        return $o . self::woche($ich, $montag, $ansicht, $get) . '</div></div>';
    }

    /** Meldung nach einer Änderung mit „Rückgängig“ (dienstplan.js zeigt sie unten am Rand); sonst die gewöhnliche Meldung. */
    private static function rueckMeldung(array $get, string $meldung): string {
        $k = is_string($get['rueck'] ?? null) && preg_match('/^[0-9a-f]{16}$/D', $get['rueck']) ? $get['rueck'] : '';
        $s = $k !== '' && self::darf() ? Umplanen::schritt($k, Ansicht::$login) : null;
        // Ohne „Rückgängig“ zeigt dienstplan.js den Satz ebenso unten am Rand; ohne Skript steht er hier oben
        if (!$s) return str_replace('<p class="notice"', '<p data-dp-info class="notice"', $meldung);
        $q = array_filter(array_intersect_key($get, array_flip(['ansicht', 'gruppe', 'woche', 'ma', 'tag', 'luecke', 'ausfall', 'zs'])), 'is_string');
        return '<div class="notice pe-dp-rueck" role="status" data-dp-rueck><span>' . self::h((string)$s['text']) . '</span>' . Ansicht::form('dienst-rueck', ['rueck' => $k], 'inline', self::u($q))
            . '<button class="button secondary mit-icon" type="submit">' . Ansicht::ico('rueckgaengig') . 'Rückgängig</button></form></div>';
    }

    // ---- Woche -----------------------------------------------------------------------------------------------------------------

    private static function woche(?array $ich, string $montag, string $ansicht, array $get): string {
        $heute = Zeiten::heute();
        $leitung = self::darf();
        $q = ['ansicht' => $ansicht === 'plan' ? '' : $ansicht];
        // Filter nach Art der Akte (MFA, Ärztin/Arzt …): nur Arten, die im Team vorkommen
        $alle = Personal::liste(true, $heute);
        $gruppen = [];
        foreach (Personal::ARTEN as $art => $x) if (($n = count(array_filter($alle, fn($m) => $m['art'] === $art))) > 0) $gruppen[$art] = $n;
        $gruppe = is_string($get['gruppe'] ?? null) && isset($gruppen[$get['gruppe']]) ? $get['gruppe'] : '';
        $ohneFilter = $q;
        if ($gruppe !== '') $q['gruppe'] = $gruppe;
        $ver = Dienst::veroeffentlicht($montag);
        $hier = self::u($q + ['woche' => $montag]);
        $team = $gruppe === '' ? $alle : array_values(array_filter($alle, fn($m) => $m['art'] === $gruppe));
        $pruef = $leitung ? Dienst::pruefung($montag, $team) : [];
        $offen = array_sum(array_map('count', $pruef));
        $dienste = Dienst::wochenDienste($montag);
        $kuenftig = Zeiten::plus($montag, 6) >= $heute;
        $leer = $leitung && !$dienste && $kuenftig && $alle;
        $o = '<section class="card"><div class="pe-plan-kopf pe-dp-kopf"><h2>' . self::h(Dienst::wocheText($montag)) . '</h2>'
            . ($leitung ? Ansicht::tag($ver ? 'veröffentlicht' : 'Entwurf', $ver ? 'ok' : 'warn') : '') . '<span class="pe-fuell"></span>'
            . '<a class="ib" href="' . self::h(self::u($q + ['woche' => Zeiten::plus($montag, -7)])) . '" title="Woche davor" aria-label="Woche davor">' . Ansicht::ico('zurueck') . '</a>'
            . ($montag !== Zeiten::montag($heute) ? '<a class="button secondary" href="' . self::h(self::u($q)) . '">Heute</a>' : '')
            . '<a class="ib" href="' . self::h(self::u($q + ['woche' => Zeiten::plus($montag, 7)])) . '" title="Woche danach" aria-label="Woche danach">' . Ansicht::ico('weiter') . '</a>';
        if ($leitung && !$leer && ($dienste || $kuenftig)) $o .= self::fuellen($montag, (bool)$ver, (bool)$dienste, $hier);
        if ($leitung && !$ver && $dienste) {
            // Vor dem Veröffentlichen: offene Prüfhinweise und Dienste an Tagen, an denen die Praxis geschlossen ist
            $zuDienste = [];
            foreach ($dienste as $t) foreach ($t as $d => $l) if (Dienst::geschlossen((string)$d) !== '') $zuDienste[(string)$d] = true;
            ksort($zuDienste);
            $luecken = Luecken::woche($montag);
            $wo = array_map(static fn($l) => Zeiten::wochentag($l['tag']) . ' ' . $l['name'], array_slice($luecken, 0, 4));
            $frage = trim(($luecken ? (count($luecken) === 1 ? 'Eine Lücke ist' : count($luecken) . ' Lücken sind') . ' noch offen (' . implode(', ', $wo) . (count($luecken) > 4 ? ' und ' . (count($luecken) - 4) . ' weitere' : '') . '). ' : '')
                . ($zuDienste ? 'An ' . Urlaub::tageKurz(array_keys($zuDienste)) . ' ist die Praxis geschlossen, es stehen aber Dienste im Plan. ' : '')
                . ($offen > 0 ? ($offen === 1 ? 'Ein Hinweis zu Ruhezeit oder Höchstarbeitszeit ist offen.' : $offen . ' Hinweise zu Ruhezeit oder Höchstarbeitszeit sind offen.') : ''));
            $o .= Ansicht::form('dienst-veroeffentlichen', ['woche' => $montag], 'inline', $hier) . '<button class="button primary mit-icon" type="submit"' . ($frage !== '' ? ' data-frage="' . self::h($frage) . ' Trotzdem veröffentlichen?"' : '') . '>' . Ansicht::ico('ok') . 'Veröffentlichen</button></form>';
        }
        $o .= '</div>';
        if (!$leitung && !$ver) return $o . '<p class="muted leerstand">Der Dienstplan für diese Woche ist noch nicht veröffentlicht.</p></section>';
        if ($ich) Dienst::ungesehen((int)$ich['id'], $montag);
        if (!$alle) return $o . Ansicht::ohneAkten() . '</section>';
        if (count($gruppen) > 1) {
            $o .= '<p class="vg-chips pe-dp-filter" aria-label="Nach Art der Beschäftigten filtern"><a class="vg-chip' . ($gruppe === '' ? ' on' : '') . '" href="' . self::h(self::u($ohneFilter + ['woche' => $montag])) . '">Alle</a>';
            foreach ($gruppen as $g => $n) $o .= '<a class="vg-chip' . ($gruppe === $g ? ' on' : '') . '"' . ($gruppe === $g ? ' aria-current="true"' : '') . ' href="' . self::h(self::u($ohneFilter + ['woche' => $montag, 'gruppe' => $g])) . '">' . ($g === 'azubi' ? 'Azubi' : self::h(Personal::ARTEN[$g])) . ' ' . $n . '</a>';
            $o .= '</p>';
        }
        if ($leer) $o .= self::fuellen($montag, (bool)$ver, false, $hier);
        $luecken ??= $leitung ? Luecken::woche($montag) : [];
        $wahl = $leitung ? self::gewaehlt($get, $montag) : ['art' => ''];
        if ($leitung) $o .= self::lueckenZeile($luecken, $montag, $q, $wahl);
        $tage = self::tage($montag, $team, $dienste);
        $bel = Urlaub::belegung($montag, Zeiten::plus($montag, 6));
        // Rechts neben dem Plan (am Handy als Blatt von unten): die Karte zur Auswahl, sonst Hinweise zur Woche
        $karte = !$leitung ? '' : match ($wahl['art']) {
            'zug' => self::zugKarte($wahl, $hier),
            'luecke' => self::lueckeKarte($wahl['luecke'], $wahl['schicht'], $hier, $q + ['woche' => $montag]),
            'ausfall' => self::ausfallKarte($wahl['ausfall'], $hier, $q + ['woche' => $montag]),
            'tag' => self::bearbeiten($wahl['m'], $wahl['tag'], $hier, $q + ['woche' => $montag], $tage, $alle, $dienste[(int)$wahl['m']['id']][$wahl['tag']] ?? [], $bel[(int)$wahl['m']['id']][$wahl['tag']] ?? null,
                array_values(array_filter($pruef[(int)$wahl['m']['id']] ?? Dienst::pruefung($montag, [$wahl['m']])[(int)$wahl['m']['id']] ?? [], fn($w) => $w['tag'] === $wahl['tag'] || $w['tag'] === ''))),
            default => self::ruheKarte($offen, $team, $pruef),
        };
        $r = self::rahmen($dienste);
        $markiert = match ($wahl['art']) { 'tag' => [(int)$wahl['m']['id'] . '|' . $wahl['tag'] => true], 'zug' => [(int)$wahl['plan']['von']['id'] . '|' . $wahl['plan']['dienst']['datum'] => true, (int)$wahl['plan']['an']['id'] . '|' . $wahl['plan']['tag'] => true], default => [] };
        $tabelle = $ansicht === 'plaetze' ? self::nachPlaetzen($team, $tage, $dienste, $bel, $ich, $montag, $q, $luecken) : self::nachPersonen($team, $tage, $dienste, $bel, $ich, $montag, $q, $pruef, $markiert);
        $o .= $karte !== '' ? '<div class="pe-dp-zwei"><div class="pe-dp-links">' . $tabelle . '</div>' . $karte . '</div>' : $tabelle;
        if (is_string($get['zeit'] ?? null) && in_array($get['zeit'], $tage, true)) $o .= self::tagesansicht($team, $get['zeit'], $tage, $dienste, $bel, $ich, $r, $q, $montag);
        $o .= '</section>';
        // „Meine Dienste“ steht am Handy vor der Tabelle des Teams (CSS), am PC darunter
        return $ich && $ver ? '<div class="pe-dp-seite">' . $o . self::meine($ich, $montag, $dienste[(int)$ich['id']] ?? [], $hier) . '</div>' : $o;
    }

    /** Was ist gewählt (aus der Adresse)? Ungültiges zählt als „nichts“. */
    private static function gewaehlt(array $get, string $montag): array {
        $t = static fn(string $f): string => is_string($get[$f] ?? null) ? $get[$f] : '';
        $z = static fn(string $f): int => ctype_digit($t($f)) && strlen($t($f)) < 10 ? (int)$t($f) : 0;
        if ($z('zug') > 0) {
            try { return ['art' => 'zug', 'plan' => Umplanen::plan($z('zug'), $z('zma'), $t('ztag'))]; } catch (\InvalidArgumentException) { /* inzwischen erledigt oder gesperrt */ }
        }
        if ($t('luecke') !== '' && ($l = Luecken::eine($t('luecke')))) return ['art' => 'luecke', 'luecke' => $l, 'schicht' => $z('zs')];
        if ($z('ausfall') > 0 && Dienst::weggefallen($z('ausfall'))) return ['art' => 'ausfall', 'ausfall' => $z('ausfall')];
        $tag = $t('tag');
        if ($z('ma') > 0 && preg_match('/^20\d\d-[01]\d-[0-3]\d$/D', $tag) && Zeiten::plus($tag, 0) === $tag && Zeiten::montag($tag) === $montag && ($m = Personal::mitarbeiter($z('ma'), Zeiten::heute()))) return ['art' => 'tag', 'm' => $m, 'tag' => $tag];
        return ['art' => ''];
    }

    // ---- Lücken ----------------------------------------------------------------------------------------------------------------------

    /** Zeile über dem Plan: jede offene Lücke der Woche zum Anklicken, dazu Ausfälle in anderen Wochen. */
    private static function lueckenZeile(array $luecken, string $montag, array $q, array $wahl): string {
        $andere = Luecken::andereWochen($montag);
        if (!$luecken && !$andere) return '';
        $chip = static function (array $l) use ($montag, $q, $wahl): string {
            $an = $wahl['art'] === 'luecke' && $wahl['luecke']['key'] === $l['key'];
            return '<a class="vg-chip' . ($an ? ' on' : '') . '"' . ($an ? ' aria-current="true"' : '') . ' href="' . self::h(self::u($q + ['woche' => $montag, 'luecke' => $l['key']])) . '#dp-tag" title="' . self::h($l['art'] === 'ausfall' ? 'Dienst von ' . $l['person'] . ' ist frei geworden' : ($l['art'] === 'platz' ? 'An diesem Tag ist hier niemand eingeteilt' : 'Weniger Personen im Dienst als mindestens nötig')) . '">'
                . self::h(Zeiten::wochentag($l['tag']) . ' ' . $l['name'] . ($l['art'] === 'ausfall' ? ' ' . Dienst::uhrText((int)$l['muster']['von']) : '')) . '</a>';
        };
        $n = count($luecken);
        $o = '<div class="pe-dp-luecken" role="group" aria-label="Lücken"><strong>' . ($n > 0 ? ($n === 1 ? '1 Lücke:' : $n . ' Lücken:') : 'Lücken:') . '</strong>';
        foreach (array_slice($luecken, 0, 12) as $l) $o .= $chip($l);
        if ($n > 12) {
            $o .= '<details class="pe-dp-mehrl"><summary class="vg-chip">' . ($n - 12) . ' weitere</summary>';
            foreach (array_slice($luecken, 12) as $l) $o .= $chip($l);
            $o .= '</details>';
        }
        foreach ($andere as $mo => $zahl) $o .= '<a class="vg-chip andere" href="' . self::h(self::u($q + ['woche' => $mo])) . '" title="Nach einem Ausfall noch nicht besetzt">' . $zahl . ($n > 0 ? ' weitere' : '') . ' in der Woche ab ' . substr($mo, 8, 2) . '.' . substr($mo, 5, 2) . '.</a>';
        return $o . '</div>';
    }

    /** Kopf der Karte rechts; $zu = Ziel des Kreuzes. */
    private static function kartenKopf(string $titel, string $zu, bool $wahl = true): string {
        return '<aside class="pe-dp-tag' . ($wahl ? ' wahl' : '') . '" id="dp-tag" aria-label="' . self::h($titel) . '"><div class="pe-dp-tagkopf"><h3 tabindex="-1">' . self::h($titel) . '</h3>'
            . ($wahl ? '<a class="ib" href="' . self::h($zu) . '" title="Schließen" aria-label="Schließen" data-dp-zu>' . Ansicht::ico('schliessen') . '</a>' : '') . '</div>';
    }

    /** Nichts gewählt: wie es geht, und was an der Arbeitszeit dieser Woche zu prüfen ist. */
    private static function ruheKarte(int $offen, array $team, array $pruef): string {
        $o = self::kartenKopf('So geht es', '', false) . '<ul class="pe-dp-tipps"><li>Tag antippen: ' . (Ansicht::$r['urlaub'] ? 'Schicht, Arbeitsplatz oder „Krank“' : 'Schicht oder Arbeitsplatz') . ' wählen.</li><li>Dienst auf einen anderen Tag oder eine andere Person ziehen – am Handy gedrückt halten, an der Tastatur Alt + Pfeil, dann Enter.</li>'
            . '<li>Wochentag antippen: der Tag stundengenau.</li></ul>';
        if ($offen > 0) {
            $o .= '<div class="pe-dp-pruef" id="dp-pruef"><h4>Arbeitszeit prüfen (' . $offen . ') ' . Ansicht::hilfe('Der Plan warnt, er sperrt nicht: weniger als 11 Stunden Ruhe zwischen zwei Arbeitstagen, mehr als 10 Stunden Arbeitszeit am Tag (ohne Pausen) oder mehr als 48 Stunden in der Woche. Unter 18 Jahren gelten 12 Stunden Ruhe, 8 Stunden am Tag und 40 Stunden in der Woche. Ausnahmen entscheiden Sie selbst.') . '</h4><ul>';
            foreach ($team as $m) foreach ($pruef[(int)$m['id']] ?? [] as $w) $o .= '<li><strong>' . self::h($m['name']) . '</strong> · ' . self::h(($w['tag'] !== '' ? self::tagText($w['tag']) . ' ' : '') . $w['text']) . '</li>';
            $o .= '</ul></div>';
        }
        return $o . '</aside>';
    }

    /** Vorschläge zu einer Lücke als Knöpfe: ein Tipp teilt ein. $max = so viele sofort sichtbar. */
    private static function vorschlaege(array $l, int $schicht, string $ziel, int $max): string {
        $v = Luecken::vorschlaege($l);
        $gefragt = Einspringen::zurLuecke($l['key']);
        $knopf = static function (array $x) use ($l, $schicht, $ziel, $gefragt): string {
            return self::fragenKnopf($x, $l, $schicht, $ziel, $gefragt[$x['ma']] ?? null, Ansicht::form('dienst-einspringen', ['luecke' => $l['key'], 'schicht' => $schicht, 'weg' => $x['weg'], 'ma' => $x['ma'], 'dienst' => $x['dienst']], 'pe-dp-vor', $ziel)
                . '<button type="submit"><i class="' . ($x['weg'] !== 'neu' || !$x['gut'] ? 'na' : 'ja') . '" aria-hidden="true"></i><strong>' . self::h($x['name']) . '</strong><span>' . self::h($x['grund']) . '</span></button></form>');
        };
        $o = '';
        if ($v['frei']) {
            foreach (array_slice($v['frei'], 0, $max) as $x) $o .= $knopf($x);
            if (count($v['frei']) > $max) {
                $o .= '<details class="how"><summary>' . (count($v['frei']) - $max) . ' weitere</summary>';
                foreach (array_slice($v['frei'], $max) as $x) $o .= $knopf($x);
                $o .= '</details>';
            }
        }
        else $o .= '<p class="pe-dp-niemand">Niemand ist frei.' . ($v['andere'] ? ' Das ginge:' : ' Auch verlängern oder umsetzen passt bei niemandem.') . '</p>';
        if ($v['andere']) {
            $in = '';
            foreach (array_slice($v['andere'], 0, 6) as $x) $in .= $knopf($x);
            $o .= $v['frei'] ? '<details class="how"><summary>Dienst verlängern oder umsetzen</summary>' . $in . '</details>' : $in;
        }
        if ($v['nicht']) {
            $o .= '<details class="how"><summary>Wer nicht kann</summary><ul class="pe-dp-nicht">';
            foreach ($v['nicht'] as $x) $o .= '<li>' . self::h($x['name']) . ' <span class="muted">' . self::h($x['grund']) . '</span></li>';
            $o .= '</ul></details>';
        }
        return $o;
    }

    /** Neben dem Vorschlag „Fragen“ (nur eingeschaltet), nach dem Fragen darunter der Stand mit „Zurückziehen“. */
    private static function fragenKnopf(array $x, array $l, int $schicht, string $ziel, ?array $a, string $vorschlag): string {
        $zeile = $a ? '<p class="pe-dp-gefragt ' . self::h($a['stand']) . '">' . Ansicht::ico($a['stand'] === 'ja' ? 'ok' : ($a['per'] === 'sms' ? 'sms' : 'mail')) . '<span>' . self::h(Einspringen::standText($a)) . '</span></p>' : '';
        if ($a && $a['stand'] !== 'fehler') {   // nicht verschickt: gleich noch einmal fragbar
            return $vorschlag . $zeile . (in_array($a['stand'], Einspringen::OFFEN, true) && $a['stand'] !== 'nein' ? Ansicht::form('einspringen-zurueck', ['frage' => $a['id']], 'inline', $ziel) . '<button class="link" type="submit" title="' . self::h($a['name']) . ' bekommt die Nachricht, dass es sich erledigt hat">Anfrage zurückziehen</button></form>' : '');
        }
        if (Einspringen::art() === '' || $x['weg'] === 'platz') return $vorschlag . $zeile;   // umsetzen: Die Person ist ohnehin da
        $m = Personal::mitarbeiter((int)$x['ma'], Zeiten::heute());
        $weg = $m ? Einspringen::weg($m, pe_modul()->nachrichtenBereit()) : null;
        $titel = $weg ? $x['name'] . ' per ' . ($weg[0] === 'sms' ? 'SMS' : 'E-Mail') . ' fragen' : 'Handynummer oder E-Mail-Adresse fehlt (Mein Konto)';
        return '<div class="pe-dp-mitfrage">' . $vorschlag . Ansicht::form('einspringen-fragen', ['luecke' => $l['key'], 'schicht' => $schicht, 'weg' => $x['weg'], 'ma' => $x['ma'], 'dienst' => $x['dienst']], 'inline', $ziel)
            . '<button class="secondary" type="submit" title="' . self::h($titel) . '" aria-label="' . self::h($titel) . '"' . ($weg ? ' data-frage="Per ' . ($weg[0] === 'sms' ? 'SMS' : 'E-Mail') . ' fragen?"' : ' disabled') . '>Fragen</button></form></div>' . $zeile;
    }

    /** Für die gefragte Person: „Können Sie einspringen?“ mit Ja und Nein (Meine Zeit und Dienstplan). */
    public static function einspringenKarten(int $ma, string $hier): string {
        $o = '';
        foreach (Einspringen::fuer($ma) as $a) {
            $form = static fn(int $ja, string $klasse, string $text): string => Ansicht::form('einspringen-antwort', ['frage' => $a['id'], 'ja' => $ja], 'inline', $hier) . '<button class="' . $klasse . '" type="submit">' . $text . '</button></form>';
            $o .= '<section class="card pe-einspringen"><h2>Können Sie einspringen?</h2><p><strong>' . self::h(Einspringen::wann($a)) . '</strong></p>' . match ($a['stand']) {
                'ja' => '<p>Sie haben zugesagt. Fest ist es, sobald Sie im Dienstplan stehen.</p>' . $form(0, 'link', 'Doch nicht'),
                'nein' => '<p>Sie haben abgesagt.</p>' . $form(1, 'link', 'Ich kann doch'),
                default => '<p class="muted">Das ist freiwillig.</p><div class="pe-zeile">' . $form(1, 'primary', 'Ja, ich kann') . $form(0, 'secondary', 'Leider nicht') . '</div>',
            } . '</section>';
        }
        return $o;
    }

    /** Eine Lücke: Zeit, Vorschläge, „So lassen“. */
    private static function lueckeKarte(array $l, int $schicht, string $hier, array $q): string {
        $m = Luecken::mitZeit($l, $schicht);
        $selbst = self::u($q + ['luecke' => $l['key'], 'zs' => $schicht]);
        $o = self::kartenKopf(self::tagText($l['tag']) . ' · ' . $l['name'] . ($l['art'] === 'mindest' ? '' : ' fehlt'), $hier)
            . '<p class="pe-dp-wann">' . self::h(self::zeitText($m['muster'])) . ($l['art'] === 'ausfall' ? ' <span class="muted">Dienst von ' . self::h($l['person']) . '</span>' : '') . '</p>';
        if ($l['art'] !== 'ausfall' && ($sch = Dienst::schichten(0))) {
            $o .= '<p class="vg-chips pe-dp-lz" aria-label="Zeit wählen">';
            $passt = false;
            foreach ($sch as $s) {
                $an = !$passt && ((int)$s['id'] === (int)$m['muster']['schicht'] || ((int)$s['von'] === (int)$m['muster']['von'] && (int)$s['bis'] === (int)$m['muster']['bis']));
                $passt = $passt || $an;
                $o .= '<a class="vg-chip' . ($an ? ' on' : '') . '"' . ($an ? ' aria-current="true"' : '') . ' href="' . self::h(self::u($q + ['luecke' => $l['key'], 'zs' => (int)$s['id']])) . '#dp-tag">' . self::h((string)$s['name']) . '</a>';
            }
            $o .= '</p>';
        }
        $o .= '<h4>Wer könnte?</h4>' . self::vorschlaege($l, $schicht, $selbst, 6) . '<p class="muted pe-dp-geprueft">Antippen teilt ein' . (Einspringen::art() !== '' ? ', „Fragen“ schickt erst eine Nachricht' : '') . '. Abwesenheit, Stunden und Ruhezeit sind geprüft.</p><div class="pe-zeile">'
            . Ansicht::form('dienst-lassen', ['luecke' => $l['key']], 'inline', $hier) . '<button class="secondary" type="submit" title="An diesem Tag nicht nötig: nicht mehr melden">So lassen</button></form>';
        if ($l['art'] === 'ausfall') $o .= '<a class="button secondary" href="' . self::h(self::u($q + ['ausfall' => $l['eintrag']])) . '#dp-tag">Ganzer Ausfall</a>';
        elseif ($l['art'] === 'platz') $o .= '<a class="pe-dp-nie" href="' . self::h(Ansicht::u('/einstellungen')) . '#dienst-luecken">Nie melden …</a>';
        return $o . '</div></aside>';
    }

    /** Ausfall einer Person: alle frei gewordenen Dienste untereinander, je Dienst die besten Vorschläge. Den Grund der Abwesenheit nennt die Karte nie. */
    private static function ausfallKarte(int $eintrag, string $hier, array $q): string {
        $a = Urlaub::eintrag($eintrag);
        $liste = Luecken::ausfall($eintrag);
        $selbst = self::u($q + ['ausfall' => $eintrag]);
        $m = $a ? Personal::mitarbeiter((int)$a['mitarbeiter'], Zeiten::heute()) : null;
        $offen = count(array_filter($liste, static fn($l) => $l['offen']));
        $o = self::kartenKopf(($m['name'] ?? 'Ausfall') . ' fehlt', $hier) . '<p class="muted">' . ($a ? 'bis ' . self::h(self::tagText((string)$a['bis'])) . ' · ' : '')
            . ($offen === 0 ? 'Alle Dienste sind geregelt.' : ($offen === 1 ? '1 Dienst ist offen' : $offen . ' Dienste sind offen') . '. Antippen teilt ein.') . '</p>';
        foreach ($liste as $l) {
            $titel = '<strong>' . self::h(self::tagText($l['tag'])) . '</strong> ' . self::h($l['name']) . ' <span class="muted">' . self::h(Dienst::spanne($l['muster'])) . '</span>';
            if (!$l['offen']) { $o .= '<div class="pe-dp-lz-zeile fertig"><p>' . Ansicht::ico('ok') . $titel . ' · ' . ($l['gelassen'] ? 'bleibt so' : 'besetzt') . '</p></div>'; continue; }
            $o .= '<div class="pe-dp-lz-zeile"><p>' . $titel . '</p>' . self::vorschlaege($l, 0, $selbst, 3) . Ansicht::form('dienst-lassen', ['luecke' => $l['key']], 'inline', $selbst)
                . '<button class="link" type="submit" title="An diesem Tag nicht nötig: nicht mehr melden">So lassen</button></form></div>';
        }
        return $o . '</aside>';
    }

    /** Umlegen: Das Ziel ist belegt oder es gibt etwas zu bedenken – erst zeigen, dann übernehmen. */
    private static function zugKarte(array $wahl, string $hier): string {
        $e = $wahl['plan'];
        $o = self::kartenKopf('Dienst umlegen', $hier) . '<p><strong>' . self::h($e['von']['name'] . ', ' . self::tagText((string)$e['dienst']['datum'])) . '</strong> ' . self::h(self::zeitText($e['dienst']) . ' ' . self::platzText($e['dienst']))
            . '<br>→ <strong>' . self::h($e['an']['name'] . ', ' . self::tagText($e['tag'])) . '</strong></p>';
        if ($e['belegt']) $o .= '<p>Dort steht schon: ' . self::h(implode('; ', array_map(static fn($d) => trim(self::zeitText($d) . ' ' . self::platzText($d)), $e['belegt']))) . '</p>';
        $texte = ['' => 'Verschieben', 'tauschen' => 'Tauschen', 'dazu' => 'Dazulegen'];
        foreach (['', 'tauschen', 'dazu'] as $weg) {
            if (!isset($e['wege'][$weg])) continue;
            $w = $e['wege'][$weg];
            $o .= '<div class="pe-dp-weg-wahl">';
            if ($w['nein'] !== '') { $o .= '<p class="muted">' . $texte[$weg] . ' geht nicht: ' . self::h($w['nein']) . '.</p></div>'; continue; }
            foreach ($w['warn'] as $t) $o .= '<p class="pe-dp-warn">' . self::h($t) . '</p>';
            $o .= Ansicht::form('dienst-bewegen', ['id' => $e['dienst']['id'], 'zma' => $e['an']['id'], 'ztag' => $e['tag'], 'weise' => $weg, 'gesehen' => Umplanen::marke($w['warn'])], 'inline', $hier)
                . '<button class="' . ($weg === 'dazu' && $e['wege']['tauschen']['nein'] === '' ? 'secondary' : 'primary') . '" type="submit">' . ($w['warn'] ? 'Trotzdem ' . mb_strtolower($texte[$weg]) : $texte[$weg]) . '</button></form></div>';
        }
        return $o . '<p><a class="button secondary" href="' . self::h($hier) . '" data-dp-zu>Abbrechen</a></p></aside>';
    }

    /**
     * „Woche füllen“: alles, was die ganze Woche auf einmal ändert (Vorwoche, Musterwoche, als Muster speichern, zurück in den Entwurf).
     * Aufklappfeld im Kopf; solange die Woche leer ist, als Frage in der Mitte. In einer veröffentlichten Woche mit Rückfrage, weil das Team sie schon sieht.
     */
    private static function fuellen(string $montag, bool $ver, bool $voll, string $hier): string {
        $kuenftig = Zeiten::plus($montag, 6) >= Zeiten::heute();
        if (!$kuenftig && !$voll && !$ver) return '';
        $frage = $ver ? ' data-frage="Das Team sieht diese Woche schon. Dienste ergänzen?"' : '';
        $mitte = !$voll && $kuenftig;
        $o = $mitte ? '<div class="pe-dp-leer"><h3>Diese Woche ist noch leer. Womit füllen?</h3><div class="pe-dp-fuellwege">'
            : '<details class="pe-dp-fuellen" data-dp-fuellen><summary class="button secondary mit-icon">' . Ansicht::ico('kalender') . 'Woche füllen</summary><div class="pe-dp-fuellfeld"><div class="pe-dp-fuellwege">';
        if ($kuenftig) {
            $o .= Ansicht::form('dienst-kopieren', ['woche' => $montag], 'pe-dp-weg', $hier) . '<button class="button secondary mit-icon" type="submit"' . $frage . ' title="Dienste der Vorwoche in freie Tage dieser Woche übernehmen">' . Ansicht::ico('kopieren') . 'Vorwoche kopieren</button></form>';
            if ($muster = Dienst::vorlagen()) {
                $o .= Ansicht::form('dienst-vorlage', ['woche' => $montag], 'pe-dp-weg pe-dp-muster', $hier) . '<select name="vorlage" aria-label="Musterwoche">';
                $lang = max(array_map(fn($v) => (int)$v['wochen'], $muster));
                foreach ($muster as $v) $o .= '<option value="' . (int)$v['id'] . '">' . self::h($v['name'] . ((int)$v['wochen'] > 1 ? ' (' . (int)$v['wochen'] . ' Wochen, jetzt Woche ' . Dienst::vorlageWoche($v, $montag) . ')' : '')) . '</option>';
                $o .= '</select>';
                if ($lang > 1) {
                    $o .= '<select name="start" aria-label="Beginnen mit" title="Welche Woche des Wechsels in diese Woche fällt"><option value="0">der Reihe nach</option>';
                    for ($i = 1; $i <= $lang; $i++) $o .= '<option value="' . $i . '">mit Woche ' . $i . '</option>';
                    $o .= '</select>';
                }
                $o .= '<label class="pe-dp-anzahl">für <input type="number" name="anzahl" value="1" min="1" max="' . Dienst::MAX_VORAUS . '" aria-label="Anzahl der Wochen"> Woche(n)</label>'
                    . '<button class="button secondary mit-icon" type="submit"' . $frage . ' title="Das gewählte Muster in freie Tage übernehmen – ab dieser Woche, für die angegebene Zahl von Wochen">' . Ansicht::ico('kalender') . 'Musterwoche anwenden</button></form>';
            }
        }
        if ($ver) $o .= Ansicht::form('dienst-entwurf', ['woche' => $montag], 'pe-dp-weg', $hier) . '<button class="secondary" type="submit" data-frage="Woche zurück in den Entwurf? Das Team sieht sie dann nicht mehr.">Zurück in den Entwurf</button></form>';
        $o .= '</div>' . ($kuenftig ? '<p class="muted">Gefüllt werden nur freie Tage. Feiertage, Schließtage und Abwesenheiten bleiben frei.' . ($mitte ? ' Oder unten einzelne Tage antippen.' : '') . '</p>' : '');
        if ($voll) {
            $o .= '<details class="how pe-dp-speichern"><summary>Diese Woche als Musterwoche speichern</summary>' . Ansicht::form('dienst-vorlage-speichern', ['woche' => $montag], 'pe-form', $hier)
                . '<p class="muted">Mehrere Musterwochen sind möglich, zum Beispiel „Normal“ und „Unterbesetzt“ (eine Person weniger). Beim Anwenden wählen Sie, welche gilt.</p>'
                . '<p class="muted">Wechselt der Plan über mehrere Wochen (z. B. Früh-/Spätwoche oder ein Wechsel über vier Wochen), speichern Sie die erste Woche als neue Musterwoche und hängen die folgenden Wochen mit „… als Woche 2 anhängen“ an. So viele Wochen das Muster hat, nach so vielen wiederholt es sich.</p><div class="pe-felder pe-dp-felder">';
            $wahl = ['0' => 'Neue Musterwoche'];
            foreach (Dienst::vorlagen() as $v) {
                $n = (int)$v['wochen'];
                for ($i = 1; $i <= $n; $i++) $wahl[$v['id'] . ':' . $i] = 'ersetzen: ' . $v['name'] . ($n > 1 ? ' – Woche ' . $i : '');
                if ($n < Dienst::MAX_WOCHEN) $wahl[$v['id'] . ':' . ($n + 1)] = $v['name'] . ' – als Woche ' . ($n + 1) . ' anhängen';
            }
            $o .= (count($wahl) > 1 ? Ansicht::wahl('Speichern als', 'vorlage', $wahl, '0') : '') . Ansicht::feld('Name (für eine neue)', 'name', '', 'text', ' maxlength="30" placeholder="Normal"')
                . '</div><button class="secondary" type="submit">Als Musterwoche speichern</button></form></details>';
        }
        return $o . ($mitte ? '</div>' : '</div></details>');
    }

    /** Feiertag, Schließung (auch stundenweise) oder Sonderöffnung als Streifen unter dem Wochentag. */
    private static function zuStreifen(string $d): string {
        [$art, $text] = Dienst::besonders($d);
        return $text === '' ? '' : '<span class="pe-dp-zu' . ($art === 'zu' ? '' : ' ' . $art) . '">' . self::h($text) . '</span>';
    }

    /** Was in einem Feld ohne Dienst steht: Feiertag, Abwesenheit, Schließtag oder frei. @return array{0:string,1:string} Klasse, Text */
    private static function leer(array $m, string $d, ?array $a, bool $eigen): array {
        $pt = Urlaub::praxistage();
        if (isset($pt['feiertag'][$d]) && Dienst::geschlossen($d) !== '') return ['ft', $pt['feiertag'][$d] !== '' ? $pt['feiertag'][$d] : 'Feiertag'];
        if ($a) { [$kl, $text] = UrlaubAnsicht::sicht($a, $eigen); return [$kl, $text]; }
        if (isset($pt['zu'][$d])) return ['zu', 'Praxis geschlossen'];
        if (isset($pt['vertreten'][$d]) && Urlaub::arbeitstag($m, $d)) return ['vt', 'V'];
        return Urlaub::arbeitstag($m, $d) ? ['', ''] : ['we', 'frei'];
    }

    /** Ein Dienst im Wochenplan: Schicht (ohne feste Schicht die Uhrzeit) und Arbeitsplatz; genaue Zeiten im title, in der Tageskarte und in der Tagesansicht. */
    private static function karte(array $d, string $link, string $name, string $tausch): string {
        $schicht = self::schichtName($d);
        $genau = self::zeitText($d) . (self::platzText($d) !== '' ? ', ' . self::platzText($d) : '');
        $in = '<b' . ($schicht !== '' ? '' : ' class="z"') . '>' . self::h($schicht !== '' ? $schicht : Dienst::spanne($d)) . '</b>'
            . (self::platzText($d) !== '' ? '<span>' . self::h(self::platzText($d)) . '</span>' : '') . ((string)$d['notiz'] !== '' ? '<em>' . self::h((string)$d['notiz']) . '</em>' : '')
            . ($tausch !== '' ? '<em class="pe-tauschmarke">Tausch ' . ($tausch === 'offen' ? 'angeboten' : 'wartet') . '</em>' : '');
        $kl = 'pe-dienst pe-d ' . Dienst::farbKlasse((int)$d['platz']);
        return $link !== '' ? '<a class="' . $kl . '" href="' . self::h($link) . '" title="' . self::h('Dienst ändern: ' . $genau) . '" data-dienst="' . (int)$d['id'] . '" data-name="' . self::h($name . ', ' . $genau) . '">' . $in . '</a>'
            : '<span class="' . $kl . '" title="' . self::h($genau) . '">' . $in . '</span>';
    }

    /** @param array<string,true> $markiert „Person|Tag“ der gewählten Felder */
    private static function nachPersonen(array $team, array $tage, array $dienste, array $bel, ?array $ich, string $montag, array $q, array $pruef, array $markiert = []): string {
        $leitung = self::darf();
        $heute = Zeiten::heute();
        $o = '<div class="pe-breit"' . ($leitung ? ' data-dp-raster' : '') . '><table class="pe-dp tage-' . count($tage) . '"><thead><tr><th class="n" scope="col">Name ' . Ansicht::hilfe('Darunter die geplanten Stunden (ohne Pausen) gegen das Wochensoll aus dem Vertrag. Feiertage, Urlaub, Krankheit, Fortbildung und Berufsschule zählen mit dem Soll des Tages. Das Soll ändert sich durch den Plan oder einen Tausch nicht.') . '</th>';
        foreach ($tage as $d) $o .= '<th scope="col"' . ($d === $heute ? ' class="heute"' : '') . '><a href="' . self::h(self::u($q + ['woche' => $montag, 'zeit' => $d])) . '#dp-zeit" title="Tagesansicht">' . self::tagText($d) . '</a>' . self::zuStreifen($d) . '</th>';
        $o .= '</tr></thead><tbody>';
        $tauscht = array_column(Dienst::tauschListe(), 'status', 'dienst');
        foreach ($team as $m) {
            $id = (int)$m['id'];
            $eigen = $ich && $id === (int)$ich['id'];
            $s = Dienst::stunden($m, $montag, $dienste[$id] ?? [], $bel);
            $ist = $s['plan'] + $s['frei'];
            $o .= '<tr' . ($eigen ? ' class="ich"' : '') . '><th class="n" scope="row">' . self::h($m['name']) . '<small class="std' . ($s['soll'] > 0 && $ist !== $s['soll'] ? ($ist < $s['soll'] ? ' pe-minus' : ' pe-mehr') : '') . '" title="' . self::h($s['frei'] > 0 ? Zeiten::hm($s['plan']) . ' geplant, ' . Zeiten::hm($s['frei']) . ' frei oder abwesend' : 'geplant') . '">'
                . Zeiten::hm($ist) . ($s['soll'] > 0 ? ' / ' . Zeiten::hm($s['soll']) : '') . '</small>';
            foreach ($pruef[$id] ?? [] as $w) if ($w['tag'] === '') $o .= '<span class="pe-dp-warn" title="' . self::h($w['text']) . '">' . self::h($w['kurz']) . '</span>';
            $o .= '</th>';
            foreach ($tage as $d) {
                $liste = $dienste[$id][$d] ?? [];
                $a = $bel[$id][$d] ?? null;
                $link = $leitung ? self::u($q + ['woche' => $montag, 'ma' => $id, 'tag' => $d]) . '#dp-tag' : '';
                $zelle = '';
                foreach ($liste as $x) $zelle .= self::karte($x, $link, $m['name'] . ' ' . self::tagText($d), (string)($tauscht[(int)$x['id']] ?? ''));
                [$kl, $text] = self::leer($m, $d, $a && ($a['halb'] === '' || !$liste) ? $a : null, (bool)$eigen);
                if (!$liste) $zelle .= $text !== '' ? '<span class="pe-frei ' . $kl . '"' . ($kl === 'vt' ? ' title="' . self::h('Wir vertreten: ' . (Urlaub::praxistage()['vertreten'][$d] ?? '')) . '"' : '') . '>' . self::h($text) . '</span>' : '';
                elseif ($a && $a['halb'] !== '') $zelle .= '<span class="pe-frei">' . self::h(UrlaubAnsicht::sicht($a, (bool)$eigen)[1]) . '</span>';
                $sperre = $leitung ? Umplanen::sperre($m, $d) : '';
                if ($leitung && !$liste) {
                    $ganz = $a && $a['halb'] === '' && $a['status'] === 'genehmigt';
                    // Leeres Feld: ganz anklickbar; an abwesenden Tagen ohne „+“, die Karte zeigt dann, was eingetragen ist
                    if ($kl !== 'ft') $zelle .= $ganz ? '<a class="pe-dp-auf" href="' . self::h($link) . '" aria-label="' . self::h($m['name'] . ', ' . self::tagText($d) . ' ansehen') . '"></a>'
                        : '<a class="pe-dp-plus" href="' . self::h($link) . '" title="Dienst eintragen" aria-label="Dienst eintragen für ' . self::h($m['name'] . ', ' . self::tagText($d)) . '">+</a>';
                }
                foreach ($pruef[$id] ?? [] as $w) if ($w['tag'] === $d) $zelle .= '<span class="pe-dp-warn" title="' . self::h($w['text']) . '">' . self::h($w['kurz']) . '</span>';
                $klasse = trim(($d === $heute ? 'heute' : '') . (isset($markiert[$id . '|' . $d]) ? ' pe-bearb' : ''));
                $o .= '<td' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . ($leitung ? ' data-ma="' . $id . '" data-tag="' . $d . '"' . ($sperre !== '' ? ' data-nein="' . self::h($sperre) . '"' : '') : '') . '>' . $zelle . '</td>';
            }
            $o .= '</tr>';
        }
        $o .= '<tr class="da"><th class="n" scope="row">im Dienst</th>';
        foreach ($tage as $d) {
            $n = count(array_filter($team, fn($m) => isset($dienste[(int)$m['id']][$d])));
            $o .= '<td>' . ($n > 0 ? $n : '') . '</td>';
        }
        // Von dienstplan.js nach dem Ziehen ausgefüllt und abgeschickt; dasselbe geht in der Karte unter „Verschieben oder tauschen“
        $zug = $leitung ? '<div hidden data-dp-zug>' . Ansicht::form('dienst-bewegen', ['id' => '', 'zma' => '', 'ztag' => ''], '', self::u($q + ['woche' => $montag])) . '</form></div>' : '';
        return $o . '</tr></tbody></table></div>' . $zug;
    }

    private static function nachPlaetzen(array $team, array $tage, array $dienste, array $bel, ?array $ich, string $montag, array $q, array $luecken): string {
        $heute = Zeiten::heute();
        $leitung = self::darf();
        $fehlt = [];
        foreach ($luecken as $l) foreach (Dienst::platzFolge($l['muster'] ?? ['von' => 0, 'bis' => 1, 'platz' => $l['platz']]) as $p) $fehlt[$p][$l['tag']] = $l['key'];
        $zeilen = Dienst::plaetze() + [0 => 'Ohne Arbeitsplatz'];
        $je = [];
        foreach ($team as $m) foreach ($dienste[(int)$m['id']] ?? [] as $d => $liste) foreach ($liste as $x) {
            // Mit eigenem Arbeitsplatz je Block steht jeder Block bei seinem Platz, sonst der ganze Dienst in einer Zeile.
            $teile = (string)$x['plaetze'] === '' ? [$x] : array_map(fn($b) => ['von' => $b['von'], 'bis' => $b['bis'], 'pause' => 0, 'pausen' => '', 'plaetze' => '', 'platz' => $b['platz'], 'teil' => true] + $x, Dienst::bloecke($x));
            foreach ($teile as $t) $je[isset($zeilen[(int)$t['platz']]) ? (int)$t['platz'] : 0][$d][] = [$t, $m];
        }
        $o = '<div class="pe-breit"><table class="pe-dp tage-' . count($tage) . '"><thead><tr><th class="n" scope="col">Arbeitsplatz</th>';
        foreach ($tage as $d) $o .= '<th scope="col"' . ($d === $heute ? ' class="heute"' : '') . '>' . self::tagText($d) . self::zuStreifen($d) . '</th>';
        $o .= '</tr></thead><tbody>';
        $pt = Urlaub::praxistage();
        foreach ($zeilen as $pid => $name) {
            if ($pid === 0 && !isset($je[0])) continue;
            $o .= '<tr><th class="n" scope="row">' . ($pid > 0 ? '<span class="pe-dienst ' . Dienst::farbKlasse($pid) . '"><b>' . self::h($name) . '</b></span>' : self::h($name)) . '</th>';
            foreach ($tage as $d) {
                $zelle = '';
                foreach ($je[$pid][$d] ?? [] as [$x, $m]) $zelle .= self::kasten($x, $leitung ? self::u($q + ['woche' => $montag, 'ma' => (int)$m['id'], 'tag' => $d]) . '#dp-tag' : '', (string)$m['name']);
                $tagHatDienste = (bool)array_filter($team, fn($m) => isset($dienste[(int)$m['id']][$d]));
                if ($zelle === '' && $pid > 0) $zelle = isset($pt['feiertag'][$d]) && Dienst::geschlossen($d) !== '' ? '<span class="pe-frei ft">Feiertag</span>' : ($leitung && isset($fehlt[$pid][$d]) ? '' : ($tagHatDienste && Dienst::geschlossen($d) === '' ? '<span class="pe-minus">nicht besetzt</span>' : ''));
                if ($leitung && $pid > 0 && isset($fehlt[$pid][$d])) $zelle .= '<a class="pe-dp-fehlt" href="' . self::h(self::u($q + ['woche' => $montag, 'luecke' => $fehlt[$pid][$d]])) . '#dp-tag">fehlt</a>';
                $o .= '<td' . ($d === $heute ? ' class="heute"' : '') . '>' . $zelle . '</td>';
            }
            $o .= '</tr>';
        }
        $o .= '<tr class="da"><th class="n" scope="row">Nicht eingeteilt</th>';
        foreach ($tage as $d) {
            $l = [];
            foreach ($team as $m) {
                $id = (int)$m['id'];
                if (isset($dienste[$id][$d]) || isset($pt['feiertag'][$d])) continue;
                [$kl, $text] = self::leer($m, $d, $bel[$id][$d] ?? null, $ich && $id === (int)$ich['id']);
                if ($kl === 'we') continue;
                $l[] = self::h($m['name']) . ($text !== '' ? ' <span class="muted">(' . self::h($text) . ')</span>' : '');
            }
            $o .= '<td>' . implode('<br>', $l) . '</td>';
        }
        return $o . '</tr></tbody></table></div>';
    }

    /**
     * Felder für Uhrzeit, Pausen und Arbeitsplätze – gleich für Dienste und Schichten.
     * Arbeitsplatz je Block: vor der Pause, nach der Pause (leer = wie davor), nach der zweiten Pause.
     */
    private static function zeitFelder(?array $d, bool $pflicht, string $davor = '', string $danach = ''): string {
        $plaetze = Dienst::plaetze();
        $p = $d ? Dienst::pausen($d) : [];
        $bl = $d ? Dienst::bloecke($d) : [];
        $uhr = static fn(?int $m): string => $m === null ? '' : Dienst::uhrText($m);
        $pw = ['' => 'ohne Arbeitsplatz'] + $plaetze;
        if ($d && (int)($d['platz'] ?? 0) > 0 && !isset($plaetze[(int)$d['platz']])) $pw[''] = 'ohne Arbeitsplatz (bisheriger entfernt)';
        // Wechsel des Arbeitsplatzes zu einer Uhrzeit (unabhängig von den Pausen); früher „nach der Pause“, jetzt als Wechsel am Ende der Pause
        $we = $d ? Dienst::wechselListe($d) : [];
        $wechsel = '';
        for ($i = 1; $plaetze && $i <= Dienst::MAX_WECHSEL; $i++) {
            $w = $we[$i - 1] ?? null;
            $wechsel .= Ansicht::feld($i . '. Wechsel um', 'w' . $i . 'um', $w ? Dienst::uhrText($w[0]) : '', 'text', ' maxlength="5" inputmode="numeric" placeholder="' . (8 + 2 * $i) . ':00"')
                . Ansicht::wahl('dann Arbeitsplatz', 'w' . $i . 'platz', ['' => 'ohne Arbeitsplatz'] + $plaetze, $w && isset($plaetze[$w[1]]) ? (string)$w[1] : '');
        }
        $zeit = ' maxlength="5" inputmode="numeric"';
        $ohneUhr = $d && !$p && (int)$d['pause'] > 0 ? (string)(int)$d['pause'] : '';
        return '<div class="pe-felder pe-dp-felder">' . $davor
            . Ansicht::feld('Beginn', 'von', $d ? $uhr((int)$d['von']) : '', 'text', $zeit . ' placeholder="7:30"' . ($pflicht ? ' required' : ''))
            . Ansicht::feld('Ende', 'bis', $d ? $uhr((int)$d['bis']) : '', 'text', $zeit . ' placeholder="16:30"' . ($pflicht ? ' required' : ''))
            . Ansicht::feld('Pause von', 'p1von', $uhr($p[0][0] ?? null), 'text', $zeit . ' placeholder="12:00"') . Ansicht::feld('Pause bis', 'p1bis', $uhr($p[0][1] ?? null), 'text', $zeit . ' placeholder="13:00"')
            . ($plaetze ? Ansicht::wahl($we ? 'Arbeitsplatz ab Beginn' : 'Arbeitsplatz', 'platz', $pw, $d && isset($plaetze[(int)($d['platz'] ?? 0)]) ? (string)$d['platz'] : '') : '')
            . $danach . '</div>'
            . ($plaetze ? '<details class="how pe-dp-wechsel"' . ($we ? ' open' : '') . '><summary>Arbeitsplatz wechselt im Laufe des Dienstes</summary><div class="pe-felder pe-dp-felder">' . $wechsel
                . '</div><p class="muted">Tragen Sie die Uhrzeit ein, ab der der andere Arbeitsplatz gilt – zum Beispiel 10:00 Labor. Das geht unabhängig von den Pausen; leere Zeilen zählen nicht.</p></details>' : '')
            . '<details class="how pe-dp-mehr"' . (isset($p[1]) || $ohneUhr !== '' ? ' open' : '') . '><summary>Zweite Pause oder Pause ohne Uhrzeit</summary><div class="pe-felder pe-dp-felder">'
            . Ansicht::feld('2. Pause von', 'p2von', $uhr($p[1][0] ?? null), 'text', $zeit . ' placeholder="15:00"') . Ansicht::feld('2. Pause bis', 'p2bis', $uhr($p[1][1] ?? null), 'text', $zeit . ' placeholder="15:15"')
            . Ansicht::feld('Pause ohne Uhrzeit (Min.)', 'pause', $ohneUhr, 'number', ' min="0" max="240"')
            . '</div><p class="muted">Eine Pause mit Uhrzeit erscheint im Balken in eigener Farbe. Ohne Uhrzeit wird nur die Dauer abgezogen.</p></details>';
    }

    /**
     * Werte einer Schicht als data-Angaben an ihrer Auswahlzeile: personal.js trägt sie beim Wählen in die Felder ein
     * (Uhrzeit, Pausen, Arbeitsplätze), damit man sie sofort sieht und sie beim Speichern sicher gelten.
     */
    private static function schichtDaten(array $s): string {
        $plaetze = Dienst::plaetze();
        $p = Dienst::pausen($s);
        $we = Dienst::wechselListe($s);
        $werte = ['von' => Dienst::uhrText((int)$s['von']), 'bis' => Dienst::uhrText((int)$s['bis']),
            'p1von' => isset($p[0]) ? Dienst::uhrText($p[0][0]) : '', 'p1bis' => isset($p[0]) ? Dienst::uhrText($p[0][1]) : '',
            'p2von' => isset($p[1]) ? Dienst::uhrText($p[1][0]) : '', 'p2bis' => isset($p[1]) ? Dienst::uhrText($p[1][1]) : '',
            'pause' => !$p && (int)$s['pause'] > 0 ? (string)(int)$s['pause'] : '',
            'platz' => isset($plaetze[(int)($s['platz'] ?? 0)]) ? (string)(int)$s['platz'] : ''];
        for ($i = 1; $i <= Dienst::MAX_WECHSEL; $i++) {
            $w = $we[$i - 1] ?? null;
            $werte['w' . $i . 'um'] = $w ? Dienst::uhrText($w[0]) : '';
            $werte['w' . $i . 'platz'] = $w && isset($plaetze[$w[1]]) ? (string)$w[1] : '';
        }
        return ' data-schicht="' . self::h((string)json_encode($werte, JSON_UNESCAPED_UNICODE)) . '"';
    }

    /** Schichten als Chips: ein Klick trägt ein bzw. stellt den Dienst um. */
    private static function schichtChips(array $schichten, array $m, string $tag, ?array $d, string $ziel, string $frage = ''): string {
        if (!$schichten && !$d) return '';
        $o = '<h4>Schicht</h4>' . Ansicht::form('dienst-schicht', ['ma' => $m['id'], 'id' => $d ? $d['id'] : 0, 'datum' => $tag], 'pe-dp-chips', $ziel);
        $an = false;
        foreach ($schichten as $s) {
            $ist = $d && !$an && (int)$s['von'] === (int)$d['von'] && (int)$s['bis'] === (int)$d['bis'] && ((int)$d['schicht'] === (int)$s['id'] || (int)$d['schicht'] === 0);
            $an = $an || $ist;
            $o .= '<button class="vg-chip' . ($ist ? ' on' : '') . '" type="submit" name="schicht" value="' . (int)$s['id'] . '"' . ($ist ? ' aria-pressed="true"' : '') . ($frage !== '' ? ' data-frage="' . self::h($frage) . '"' : '') . ' title="' . self::h((Dienst::pausenText($s) !== '' ? 'Pause ' . Dienst::pausenText($s) : 'ohne Pause') . (self::platzText($s) !== '' ? ', ' . self::platzText($s) : '')) . '">'
                . self::h($s['name'] . ' ' . Dienst::spanne($s)) . '</button>';
        }
        $o .= '</form>';
        if ($d) $o .= Ansicht::form('dienst-loeschen', ['id' => $d['id']], 'pe-dp-chips frei', $ziel) . '<button class="vg-chip" type="submit" title="Der Dienst fällt weg (mit Rückgängig)">Frei</button></form>';
        return $o;
    }

    /** „Abwesend“: Jemand meldet sich krank – Person und erster Tag stehen fest, nur „bis wann“ fehlt. $n = Dienste an diesem Tag. */
    private static function abwesendWahl(array $m, string $tag, int $n, string $selbst): string {
        $o = '<h4>Abwesend</h4>';
        if (!Ansicht::$r['urlaub']) return $o . '<p class="muted">Abwesenheiten trägt ein, wer das Recht für den Urlaub hat.</p>';
        $o .= '<div class="pe-dp-chips pe-dp-abw">';
        foreach (['krank' => 'Krank', 'urlaub' => 'Urlaub', 'fortbildung' => 'Fortbildung', 'ausgleich' => 'FZA'] as $art => $text) {
            $o .= '<details name="pe-abw"><summary class="vg-chip">' . $text . '</summary>' . Ansicht::form('urlaub-antrag', ['ma' => $m['id'], 'von' => $tag, 'art' => $art], 'pe-form', $selbst)
                . Ansicht::feld('Bis einschließlich', 'bis', $tag, 'date', ' min="' . $tag . '" required') . '<button class="primary" type="submit">' . $text . ' eintragen</button>'
                . ($n > 0 ? '<p class="muted">' . ($n === 1 ? 'Der Dienst wird' : 'Die Dienste werden') . ' frei. Danach sehen Sie, wer einspringen kann.</p>' : '') . '</form></details>';
        }
        return $o . '</div>';
    }

    /** Karte neben dem Plan: ein Tag einer Person – Schicht, Arbeitsplatz und Abwesenheit mit einem Klick, alles Weitere zugeklappt. */
    private static function bearbeiten(array $m, string $tag, string $hier, array $q, array $tage, array $team, array $liste, ?array $abw, array $warn = []): string {
        $schichten = Dienst::schichten((int)$m['id']);
        $plaetze = Dienst::plaetze();
        $selbst = self::u($q + ['ma' => (int)$m['id'], 'tag' => $tag]) . '#dp-tag';
        $o = self::kartenKopf($m['name'] . ' · ' . self::tagText($tag), $hier);
        $zu = Dienst::geschlossen($tag);
        $o .= self::zuStreifen($tag);
        foreach ($warn as $w) $o .= '<p class="pe-dp-warn">' . self::h($w['text']) . '</p>';
        $ganz = $abw && $abw['halb'] === '' && $abw['status'] === 'genehmigt';
        if ($abw) $o .= '<p class="muted">An diesem Tag eingetragen: ' . self::h(UrlaubAnsicht::sicht($abw, false)[1]) . '.</p>';
        if ($ganz && ($frei = Dienst::weggefallen((int)$abw['id'])) && array_filter($frei['dienste'], static fn($d) => (string)$d['datum'] >= Zeiten::heute())) {
            $o .= '<p><a class="button secondary mit-icon" href="' . self::h(self::u($q + ['ausfall' => (int)$abw['id']])) . '#dp-tag">' . Ansicht::ico('team') . 'Wer springt ein?</a></p>';
        }
        $frage = $zu !== '' ? $zu . '. Trotzdem eintragen?' : '';
        $weg = $ganz ? '' : self::abwesendWahl($m, $tag, count($liste), $selbst);
        foreach ($liste as $d) {
            $t = Dienst::tauschZu((int)$d['id']);
            $o .= '<div class="pe-dp-dienst"><p class="pe-dp-wann">' . self::h(self::zeitText($d)) . (self::platzText($d) !== '' ? ' <span class="muted">' . self::h(self::platzText($d)) . '</span>' : '') . '</p>'
                . ($t ? '<p class="muted">Zum Tausch angeboten; eine Änderung beendet das Angebot.</p>' : '') . self::schichtChips($schichten, $m, $tag, $d, $selbst);
            if ($plaetze) {
                $o .= '<h4>Arbeitsplatz</h4>' . Ansicht::form('dienst-platz', ['id' => $d['id']], 'pe-dp-chips', $selbst);
                $folge = Dienst::platzFolge($d);
                foreach ($plaetze as $pid => $name) $o .= '<button class="vg-chip' . (in_array($pid, $folge, true) ? ' on' : '') . '" type="submit" name="platz" value="' . $pid . '"' . (in_array($pid, $folge, true) ? ' aria-pressed="true"' : '') . (count($folge) > 1 ? ' title="Gilt dann für den ganzen Dienst"' : '') . '>' . self::h($name) . '</button>';
                $o .= '</form>';
            }
            // Häufiges zuerst: Bei einem Dienst steht „Abwesend“ gleich unter dem Arbeitsplatz, das Zugeklappte danach
            if (count($liste) === 1) $o .= $weg;
            $sid = in_array((int)$d['schicht'], array_map('intval', array_column($schichten, 'id')), true) ? (int)$d['schicht'] : 0;
            $o .= '<details class="how"><summary>Andere Uhrzeit, Pause, Wechsel, Notiz</summary>' . Ansicht::form('dienst-speichern', ['ma' => $m['id'], 'id' => $d['id'], 'schicht' => $sid], 'pe-form pe-dp-form', $selbst)
                . self::zeitFelder($d, false, '', Ansicht::feld('Notiz', 'notiz', (string)$d['notiz'], 'text', ' maxlength="80"')) . '<div class="pe-zeile"><button class="primary" type="submit">Speichern</button></div></form></details>';
            if ($tag >= Zeiten::heute()) {
                // Dasselbe wie Ziehen, für alle, die nicht ziehen können oder wollen
                $leute = [];
                foreach ($team as $x) $leute[(string)$x['id']] = $x['name'];
                $wtage = [];
                foreach ($tage as $x) if ($x >= Zeiten::heute() && Dienst::geschlossen($x) === '') $wtage[$x] = self::tagText($x);
                $o .= '<details class="how"><summary>Verschieben oder tauschen</summary>' . Ansicht::form('dienst-bewegen', ['id' => $d['id']], 'pe-form pe-dp-form', $selbst) . '<div class="pe-felder pe-dp-felder">'
                    . Ansicht::wahl('Zu', 'zma', $leute, (string)$m['id']) . Ansicht::wahl('Tag', 'ztag', $wtage, $tag) . '</div><button class="secondary" type="submit">Verschieben</button></form></details>';
            }
            $o .= '</div>';
        }
        if (count($liste) > 1) $o .= $weg;
        if (count($liste) < Dienst::MAX_JE_TAG && !$ganz) {
            $neu = self::schichtChips($schichten, $m, $tag, null, $selbst, $frage) . ($liste ? '' : $weg)
                . '<details class="how"' . (!$schichten && !$liste ? ' open' : '') . '><summary>' . ($liste ? 'Mit eigener Uhrzeit' : 'Andere Uhrzeit, Pause, Wechsel, Notiz') . '</summary>' . Ansicht::form('dienst-speichern', ['ma' => $m['id'], 'id' => 0, 'datum' => $tag], 'pe-form pe-dp-form', $selbst)
                . self::zeitFelder(null, false, $schichten ? self::schichtWahl($schichten, $m) : '', Ansicht::feld('Notiz', 'notiz', '', 'text', ' maxlength="80"'))
                . '<div class="pe-zeile"><button class="button primary mit-icon" type="submit"' . ($frage !== '' ? ' data-frage="' . self::h($frage) . '"' : '') . '>' . Ansicht::ico('plus') . 'Eintragen</button></div></form></details>';
            $o .= $liste ? '<details class="how pe-dp-weiterer"><summary>Zweiter Dienst an diesem Tag</summary>' . $neu . '</details>' : $neu;
        }
        if (!$schichten) $o .= '<p class="muted">Tipp: Legen Sie <a href="' . self::h(Ansicht::u('/einstellungen')) . '#dienstplan">Schichten</a> an (z. B. „Früh 7:30–13:00“); dann genügt hier ein Klick.</p>';
        return $o . '</aside>';
    }

    /** Auswahlfeld der Schichten im Formular mit eigener Uhrzeit: zuerst die dieser Person, darunter die für alle; personal.js füllt damit die Felder. */
    private static function schichtWahl(array $schichten, array $m): string {
        $eigene = $alle = '';
        foreach ($schichten as $s) {
            $z = '<option value="' . (int)$s['id'] . '"' . self::schichtDaten($s) . '>' . self::h($s['name'] . ' (' . Dienst::spanne($s) . (Dienst::pausenText($s) !== '' ? ', Pause ' . Dienst::pausenText($s) : '') . ')') . '</option>';
            if ((int)$s['mitarbeiter'] > 0) $eigene .= $z; else $alle .= $z;
        }
        return '<label>Schicht<select name="schicht" data-pe-schicht><option value="" selected>Schicht als Vorlage …</option>'
            . ($eigene !== '' ? '<optgroup label="' . self::h('Schichten von ' . $m['name']) . '">' . $eigene . '</optgroup>' . ($alle !== '' ? '<optgroup label="Für alle">' . $alle . '</optgroup>' : '') : $alle) . '</select></label>';
    }

    /** Eigene Dienste der Woche mit „Zum Tausch anbieten“. */
    private static function meine(array $ich, string $montag, array $dienste, string $hier): string {
        if (!$dienste) return '';
        $heute = Zeiten::heute();
        $o = '<section class="card"><h2>Meine Dienste in dieser Woche</h2><ul class="pe-liste">';
        foreach ($dienste as $tag => $liste) foreach ($liste as $d) {
            $t = Dienst::tauschZu((int)$d['id']);
            $o .= '<li><div><strong>' . self::h(self::tagText($tag) . ' · ' . self::zeitText($d)) . '</strong> ' . self::h(self::platzText($d)) . ((string)$d['notiz'] !== '' ? ' <span class="muted">' . self::h((string)$d['notiz']) . '</span>' : '')
                . ($t ? ' ' . Ansicht::tag('Tausch: ' . Dienst::TAUSCH[$t['status']] . ($t['an_name'] !== '' ? ' (' . $t['an_name'] . ')' : ''), 'warn') : '') . '</div>';
            if ($t) $o .= Ansicht::form('tausch-zurueck', ['id' => $t['id']], 'inline', $hier) . '<button class="secondary" type="submit">Angebot zurückziehen</button></form>';
            elseif ($tag > $heute) $o .= Ansicht::form('tausch-anbieten', ['dienst' => $d['id']], 'pe-antrag-form', $hier) . '<input type="text" name="notiz" maxlength="200" placeholder="Notiz für das Team (freiwillig)" aria-label="Notiz für das Team">'
                . '<button class="secondary" type="submit" title="Kolleginnen und Kollegen können den Dienst übernehmen; die Praxisleitung bestätigt.">Zum Tausch anbieten</button></form>';
            $o .= '</li>';
        }
        return $o . '</ul></section>';
    }

    // ---- Tausch ------------------------------------------------------------------------------------------------------------------

    private static function tausch(?array $ich): string {
        $leitung = self::darf();
        $hier = self::u(['ansicht' => 'tausch']);
        $liste = Dienst::tauschListe();
        $o = '<section class="card"><h2>Dienste zum Tausch ' . Ansicht::hilfe('Wer einen Dienst nicht übernehmen kann, bietet ihn im Dienstplan unter „Meine Dienste“ an. Übernimmt ihn jemand, bestätigt die Praxisleitung; erst dann wechselt der Dienst. Das Wochensoll aus dem Vertrag bleibt bei beiden gleich – die Stunden gleichen sich über das Stundenkonto aus.') . '</h2>';
        if (!$liste) return $o . '<p class="muted leerstand">Zurzeit ist kein Dienst zum Tausch angeboten.</p></section>';
        foreach ($liste as $t) {
            $eigen = $ich && (int)$t['von'] === (int)$ich['id'];
            $nimmt = $ich && (int)$t['an'] === (int)$ich['id'];
            $d = ['von' => $t['d_von'], 'bis' => $t['d_bis'], 'pause' => $t['pause']];
            $o .= '<div class="pe-antrag' . ($t['status'] === 'angenommen' ? ' wartet' : '') . '"><p><strong>' . self::h(self::tagText((string)$t['datum']) . ' · ' . Dienst::spanne($d)) . '</strong> ' . self::h(self::platzName((int)$t['platz']))
                . ' ' . Ansicht::tag(Dienst::TAUSCH[$t['status']], $t['status'] === 'angenommen' ? 'warn' : 'opt') . '</p>'
                . '<p class="muted">' . self::h('Dienst von ' . $t['von_name'] . ($t['an_name'] !== '' ? ' · übernimmt: ' . $t['an_name'] : ' · wartet, bis jemand übernimmt') . ((string)$t['notiz'] !== '' ? ' · „' . $t['notiz'] . '“' : '')) . '</p><div class="pe-zeile">';
            if ($t['status'] === 'angenommen' && $leitung) {
                // Ruhezeit und Höchstarbeitszeit der übernehmenden Person, so als wäre der Tausch schon bestätigt: Warnung und Rückfrage, keine Sperre
                $nimmtAkte = Personal::mitarbeiter((int)$t['an'], Zeiten::heute());
                $warn = $nimmtAkte ? Dienst::tauschWarnungen($t, $nimmtAkte) : [];
                $zeilen = '';
                foreach ($warn as $w) $zeilen .= '<p class="pe-dp-warn">' . self::h($t['an_name'] . ': ' . ($w['tag'] !== '' ? self::tagText($w['tag']) . ' ' : '') . $w['text']) . '</p>';
                if ($zeilen !== '') $o = substr($o, 0, -strlen('<div class="pe-zeile">')) . $zeilen . '<div class="pe-zeile">';
                $o .= Ansicht::form('tausch-entscheiden', ['id' => $t['id'], 'ja' => 1], 'inline', $hier) . '<button class="button primary mit-icon" type="submit"'
                    . ($warn ? ' data-frage="' . self::h('Mit diesem Tausch hält ' . $t['an_name'] . ' Ruhezeit oder Höchstarbeitszeit nicht ein. Trotzdem bestätigen?') . '"' : '') . '>' . Ansicht::ico('ok') . 'Bestätigen</button></form>'
                    . Ansicht::form('tausch-entscheiden', ['id' => $t['id'], 'ja' => 0], 'inline', $hier) . '<button class="secondary" type="submit">Ablehnen</button></form>';
            }
            elseif ($t['status'] === 'offen' && $leitung) {
                $o .= '<a class="button secondary" href="' . self::h(self::u(['woche' => Zeiten::montag((string)$t['datum']), 'ma' => (int)$t['mitarbeiter'], 'tag' => (string)$t['datum']]) . '#dp-tag') . '">Im Dienstplan zeigen</a>';
            }
            if ($eigen) $o .= Ansicht::form('tausch-zurueck', ['id' => $t['id']], 'inline', $hier) . '<button class="secondary" type="submit">Angebot zurückziehen</button></form>';
            elseif ($nimmt) $o .= Ansicht::form('tausch-zurueck', ['id' => $t['id']], 'inline', $hier) . '<button class="secondary" type="submit">Zusage zurücknehmen</button></form>';
            elseif ($ich && $t['status'] === 'offen') {
                $grund = Dienst::hindernis($t, $ich);
                $o .= $grund === '' ? Ansicht::form('tausch-uebernehmen', ['id' => $t['id']], 'inline', $hier) . '<button class="primary" type="submit">Ich übernehme</button></form>' : '<span class="muted">' . self::h($grund) . '</span>';
            }
            $o .= '</div></div>';
        }
        return $o . '</section>';
    }

    // ---- Einstellungen und Hinweise ------------------------------------------------------------------------------------------------

    /** Teile des Themas „Dienstplan“: Schichten, Lücken und Musterwochen (Recht „dienstplan“), dazwischen die Mindestbesetzung (Recht „urlaub“). */
    public static function einstellungen(string $mindest = ''): string {
        if (!self::darf()) return $mindest;
        $ziel = Ansicht::u('/einstellungen') . '#dienst-luecken';
        $plaetze = Dienst::plaetze();
        $luecken = '<details class="fold" id="dienst-luecken"><summary><strong>Arbeitsplätze und Lücken</strong></summary>'
            . '<p class="muted">Arbeitsplätze im Dienstplan sind die Bereiche der Praxis (Einrichtung → Arbeitsplätze → Bereiche): ' . ($plaetze ? self::h(implode(', ', $plaetze)) . '. Der im Dienstplan eingetragene Platz gilt im Modul Aufgaben als Arbeitsplatz des Tages.'
                : '<strong>noch keine angelegt</strong>. Der Dienstplan geht auch ohne; mit Arbeitsplätzen zeigt er, welcher Platz unbesetzt ist.') . '</p>';
        if ($plaetze) {
            $ohne = Luecken::ohneMeldung();
            $luecken .= Ansicht::form('dienst-luecken', [], 'pe-form', $ziel) . '<p class="muted">Ist an einem geplanten Tag niemand an diesem Arbeitsplatz, steht er über dem Plan als Lücke. Plätze, die nicht jeden Tag gebraucht werden, hier abwählen.</p><div class="pe-dp-chips">';
            foreach ($plaetze as $pid => $name) $luecken .= '<label class="pe-dp-haken"><input type="checkbox" name="platz[]" value="' . $pid . '"' . (in_array($pid, $ohne, true) ? '' : ' checked') . '> ' . self::h($name) . '</label>';
            $luecken .= '</div><button class="secondary" type="submit">Speichern</button></form>';
        }
        $luecken .= '</details>';
        $luecken .= '<details class="fold" id="einspringen"><summary><strong>Zum Einspringen fragen</strong></summary>' . Ansicht::form('einspringen-einst', [], 'pe-form', Ansicht::u('/einstellungen') . '#einspringen')
            . '<p class="muted">Eingeschaltet steht im Dienstplan neben jedem Vorschlag „Fragen“. Die Nachricht nennt nur Tag, Uhrzeit und Arbeitsplatz, nie wer fehlt. Sie geht an die Handynummer oder E-Mail-Adresse der Person, verschickt wird erst auf Knopfdruck. '
            . 'Eine Zusage trägt nichts von selbst ein: Das tun Sie mit einem Tipp auf den Namen. Mit dem Modul Fragebogen und eingerichtetem Briefkasten antwortet die Person über einen Link, sonst in Praxisherz.</p>'
            . Ansicht::wahl('Kolleginnen und Kollegen fragen', 'art', Einspringen::ARTEN, Einspringen::art()) . '<button class="secondary" type="submit">Speichern</button></form></details>';
        $ziel = Ansicht::u('/einstellungen') . '#dienstplan';
        $o = '<details class="fold" id="dienstplan" data-symbol="kalender"><summary><strong>Schichten im Dienstplan</strong></summary>'
            . '<p class="muted">Das Soll kommt aus dem Vertragsstand jeder Person (Wochenstunden und Stunden je Wochentag), nicht aus dem Plan.</p>';
        $leute = ['0' => 'alle'];
        foreach (Personal::liste(true) as $m) $leute[(string)$m['id']] = $m['name'];
        $o .= '<p class="muted">Eine Schicht gilt für alle oder nur für eine Person (z. B. eigene Arbeitszeiten in Teilzeit). Beim Eintragen im Dienstplan stehen zuerst die Schichten der Person, darunter die für alle.</p>';
        $o .= '<p class="muted">Eine Schicht kann Pausen mit Uhrzeit haben, und der Arbeitsplatz kann zu jeder Uhrzeit wechseln – zum Beispiel bis 10:00 Empfang, danach Labor.</p>';
        $zeile = static fn(?array $s): string => self::zeitFelder($s, true, Ansicht::feld('Name', 'name', $s ? (string)$s['name'] : '', 'text', ' maxlength="30" required placeholder="Früh"'),
            Ansicht::wahl('Gilt für', 'mitarbeiter', $leute + ($s && !isset($leute[(string)$s['mitarbeiter']]) ? [(string)$s['mitarbeiter'] => 'ausgeschiedene Person'] : []), $s ? (string)(int)$s['mitarbeiter'] : '0'));
        // Übersicht: zuerst die Schichten für alle, darunter je Person; jede Schicht als Zeile zum Aufklappen
        $nach = [];
        foreach (Dienst::schichten() as $s) $nach[(int)$s['mitarbeiter']][] = $s;
        $folge = isset($nach[0]) ? [0] : [];
        foreach (array_keys($leute) as $lid) if ((int)$lid > 0 && isset($nach[(int)$lid])) $folge[] = (int)$lid;
        foreach (array_keys($nach) as $lid) if (!in_array($lid, $folge, true)) $folge[] = $lid;
        foreach ($folge as $lid) {
            $o .= '<h4 class="pe-schicht-gruppe">' . self::h($lid === 0 ? 'Für alle' : ($leute[(string)$lid] ?? 'Ausgeschiedene Person')) . ' <span class="zaehler leise">' . count($nach[$lid]) . '</span></h4>';
            foreach ($nach[$lid] as $s) {
                $o .= '<details class="pe-schicht"><summary><strong>' . self::h((string)$s['name']) . '</strong><span>' . self::h(Dienst::spanne($s)) . '</span>'
                    . '<span class="muted">' . self::h((Dienst::pausenText($s) !== '' ? 'Pause ' . Dienst::pausenText($s) : 'ohne Pause') . (self::platzText($s) !== '' ? ' · ' . self::platzText($s) : '')) . '</span></summary>'
                    . Ansicht::form('schicht-speichern', ['id' => $s['id']], 'pe-form pe-dp-form', $ziel) . $zeile($s) . '<div class="pe-zeile"><button class="secondary" type="submit">Speichern</button></form>'
                    . Ansicht::form('schicht-loeschen', ['id' => $s['id']], 'inline', $ziel) . Ansicht::muell('Schicht löschen', 'Schicht löschen? Eingetragene Dienste bleiben.') . '</form></div></details>';
            }
        }
        $o .= '<details class="pe-schicht neu"' . ($nach ? '' : ' open') . '><summary><strong>Neue Schicht anlegen</strong></summary>' . Ansicht::form('schicht-speichern', ['id' => 0], 'pe-form pe-dp-form', $ziel) . $zeile(null) . '<button class="button primary mit-icon" type="submit">' . Ansicht::ico('plus') . 'Schicht anlegen</button></form></details></details>';
        $ziel = Ansicht::u('/einstellungen') . '#musterwochen';
        $o .= $luecken . $mindest . '<details class="fold" id="musterwochen"><summary><strong>Musterwochen</strong></summary><p class="muted">Eine Musterwoche speichern Sie im Dienstplan unter der Woche („Diese Woche als Musterwoche speichern“); dort wenden Sie sie auch an. Ein Muster kann mehrere Wochen haben und wiederholt sich dann nach dieser Zahl von Wochen.</p>';
        $muster = Dienst::vorlagen();
        $standard = (int)(Dienst::standard()['id'] ?? 0);
        if ($muster) $o .= '<div class="hilfe-zeile"><p class="muted">Der Standard gilt in Wochen ohne veröffentlichten Dienstplan' . (Besetzungsplan::da() ? ', zum Beispiel für die Termine im Kalender' : '')
            . '. Genehmigter Urlaub und Feiertage sind abgezogen.' . ($standard ? '' : ' <strong>Noch kein Standard gewählt.</strong>') . '</p>' . Ansicht::hilfe('Pausen zählen im Kalender nur mit Uhrzeit. Dienste ohne Arbeitsplatz zählen dort nicht.') . '</div>';
        if (!$muster) $o .= '<p class="muted leerstand">Speichern Sie zuerst eine Musterwoche. Danach können Sie sie hier als Standard wählen.</p>';
        else {
            $o .= '<ul class="pe-liste">';
            foreach ($muster as $v) $o .= '<li><div><strong>' . self::h($v['name']) . '</strong> <span class="muted">' . (int)$v['dienste'] . ((int)$v['dienste'] === 1 ? ' Dienst' : ' Dienste')
                . ((int)$v['wochen'] > 1 ? ' · wiederholt sich nach ' . (int)$v['wochen'] . ' Wochen' : '') . '</span>'
                . ((int)$v['id'] === $standard ? ' ' . Ansicht::tag('Standard', 'ok') . ((int)$v['wochen'] > 1 ? ' <span class="muted">Diese Woche ist Woche ' . Dienst::vorlageWoche($v, Zeiten::montag(Zeiten::heute())) . '.</span>' : '') : '') . '</div>'
                . '<div class="pe-muster-tun">' . self::standardWahl($v, (int)$v['id'] === $standard, $ziel)
                . ((int)$v['wochen'] > 1 ? Ansicht::form('dienst-vorlage-kuerzen', ['id' => $v['id']], 'inline', $ziel) . '<button class="secondary" type="submit" data-loeschen="' . self::h('Woche ' . (int)$v['wochen'] . ' aus diesem Muster entfernen?') . '">Letzte Woche entfernen</button></form>' : '')
                . Ansicht::form('dienst-vorlage-loeschen', ['id' => $v['id']], 'inline', $ziel) . Ansicht::muell('Musterwoche löschen', 'Musterwoche löschen?') . '</form></div></li>';
            $o .= '</ul>';
        }
        return $o . '</details>';
    }

    /** Knöpfe einer Musterwoche: als Standard wählen (bei mehreren Wochen mit der Frage, welche gerade läuft) oder den Standard aufheben. */
    private static function standardWahl(array $v, bool $ist, string $ziel): string {
        $n = (int)$v['wochen'];
        $o = '';
        if ($n > 1) {
            $wochen = [];
            for ($i = 1; $i <= $n; $i++) $wochen[$i] = 'Woche ' . $i;
            $o .= '<details class="pe-standard"><summary class="' . ($ist ? 'ib" title="Laufende Woche ändern" aria-label="Laufende Woche ändern">' . Ansicht::ico('bearbeiten') : 'button secondary small">Als Standard') . '</summary>'
                . Ansicht::form('dienst-standard', ['vorlage' => $v['id']], 'pe-zeile', $ziel) . Ansicht::wahl('Diese Woche ist ', 'woche', $wochen, (string)Dienst::vorlageWoche($v, Zeiten::montag(Zeiten::heute())))
                . '<button class="secondary small" type="submit">' . ($ist ? 'Speichern' : 'Als Standard') . '</button></form></details>';
        } elseif (!$ist) $o .= Ansicht::form('dienst-standard', ['vorlage' => $v['id']], 'inline', $ziel) . '<button class="secondary small" type="submit">Als Standard</button></form>';
        return $o . ($ist ? Ansicht::form('dienst-standard', ['vorlage' => 0], 'inline', $ziel) . '<button class="secondary small" type="submit" data-frage="Kein Standard mehr?">Kein Standard</button></form>' : '');
    }

    private static function praxisurlaubText(array $h): string {
        $n = abs($h['n']);
        return $h['n'] > 0 ? ($n === 1 ? 'Ein geplanter Dienst ist' : $n . ' geplante Dienste sind') . ' weggefallen, weil in den Öffnungszeiten ein Praxisurlaub eingetragen wurde.'
            : ($n === 1 ? 'Ein Dienst steht' : $n . ' Dienste stehen') . ' wieder im Plan, weil ein Praxisurlaub in den Öffnungszeiten geändert wurde.';
    }

    /** Für die Praxisleitung, bis sie es gesehen hat: Praxisurlaub aus den Öffnungszeiten hat Dienste entfernt oder zurückgebracht. */
    private static function praxisurlaubMeldung(string $hier): string {
        if (!self::darf() || !($h = Dienst::praxisurlaubHinweis())) return '';
        return '<div class="notice pe-wegmeldung" role="status"><p>' . self::h(self::praxisurlaubText($h)) . '</p><div class="pe-zeile"><a class="button secondary mit-icon" href="' . self::h(self::u(['woche' => Zeiten::montag($h['tag'])])) . '">' . Ansicht::ico('kalender')
            . 'Woche ab ' . self::h(self::tagText(Zeiten::montag($h['tag']))) . ' ansehen</a>' . Ansicht::form('praxisurlaub-gesehen', [], 'inline', $hier) . '<button class="button secondary" type="submit">Verstanden</button></form></div></div>';
    }

    /** @return list<array> Hinweise für „Mein Überblick“ */
    public static function hinweise(?array $ich): array {
        $out = [];
        if (self::darf() && ($n = count(Dienst::tauschListe(['angenommen']))) > 0) {
            $out[] = ['titel' => $n === 1 ? '1 Tausch wartet auf Bestätigung' : $n . ' Tausche warten auf Bestätigung', 'text' => 'Bitte bestätigen oder ablehnen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'link' => self::u(['ansicht' => 'tausch'])];
        }
        if (self::darf() && ($l = Luecken::andereWochen())) {
            $n = array_sum($l);
            $out[] = ['titel' => $n === 1 ? '1 Dienst nach einem Ausfall offen' : $n . ' Dienste nach einem Ausfall offen', 'text' => 'Wer springt ein? ' . Dienst::wocheText((string)array_key_first($l)), 'marke' => 'Lücke', 'stufe' => 'warn', 'zahl' => $n, 'link' => self::u(['woche' => array_key_first($l)])];
        }
        if (self::darf()) foreach (Einspringen::liste() as $a) {
            if (!in_array($a['stand'], ['ja', 'fehler'], true) || !Luecken::eine($a['luecke'])) continue;
            $ja = $a['stand'] === 'ja';
            $out[] = ['titel' => $ja ? $a['name'] . ' springt ein' : 'Anfrage zum Einspringen nicht verschickt', 'text' => Einspringen::wann($a) . ($ja ? ' – bitte eintragen.' : ''), 'marke' => $ja ? 'zugesagt' : 'Fehler', 'stufe' => $ja ? 'warn' : 'err', 'zahl' => 1,
                'link' => self::u(['woche' => Zeiten::montag($a['tag']), 'luecke' => $a['luecke']])];
        }
        if (self::darf() && ($h = Dienst::praxisurlaubHinweis())) {
            $out[] = ['titel' => 'Dienstplan durch Praxisurlaub geändert', 'text' => self::praxisurlaubText($h), 'marke' => 'geändert', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u(['woche' => Zeiten::montag($h['tag'])])];
        }
        if (!$ich) return $out;
        foreach (Einspringen::fuer((int)$ich['id']) as $a) if (!in_array($a['stand'], ['ja', 'nein'], true)) $out[] = ['titel' => 'Können Sie einspringen?', 'text' => Einspringen::wann($a), 'marke' => 'Frage', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u([])];
        foreach (Dienst::ungesehen((int)$ich['id']) as $w) {
            $out[] = ['titel' => $w['art'] === 'neu' ? 'Neuer Dienstplan' : 'Dienstplan geändert', 'text' => Dienst::wocheText((string)$w['montag']), 'marke' => $w['art'] === 'neu' ? 'neu' : 'geändert', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u(['woche' => $w['montag']])];
        }
        foreach (Dienst::tauschUngesehen((int)$ich['id']) as $t) {
            $out[] = ['titel' => 'Tausch ' . Dienst::TAUSCH[$t['status']], 'text' => self::tagText((string)$t['datum']) . ' ' . Dienst::uhrText((int)$t['d_von']) . '–' . Dienst::uhrText((int)$t['d_bis']), 'marke' => Dienst::TAUSCH[$t['status']],
                'stufe' => $t['status'] === 'bestaetigt' ? 'ok' : 'err', 'zahl' => 1, 'link' => self::u([])];
        }
        $fremd = count(array_filter(Dienst::tauschListe(['offen']), fn($t) => (int)$t['von'] !== (int)$ich['id'] && Dienst::hindernis($t, $ich) === ''));
        if ($fremd > 0) $out[] = ['titel' => $fremd === 1 ? '1 Dienst zum Tausch angeboten' : $fremd . ' Dienste zum Tausch angeboten', 'text' => 'Können Sie übernehmen?', 'marke' => 'Tausch', 'stufe' => 'warn', 'zahl' => $fremd, 'link' => self::u(['ansicht' => 'tausch'])];
        return $out;
    }
}
