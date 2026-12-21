<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/**
 * Seite „Dienstplan“ (Wahl des Nutzers 02.12.2026: Wochenplan nach Personen, dazu die Ansicht nach Arbeitsplätzen):
 * Woche nach Personen, Woche nach Arbeitsplätzen, Tausch. Schreiben, Veröffentlichen und Bestätigen nur mit dem Recht „dienstplan“.
 * Seit 05.12.2026 (Wahl des Nutzers: Entwurf B mit der Tagesansicht aus C): jeder Dienst als Balken auf einer Zeitleiste, Pausen mit Uhrzeit
 * in eigener Farbe, Arbeitsplatz je Block zwischen den Pausen; ein Klick auf den Wochentag zeigt den Tag stundengenau (?zeit=<Datum>).
 * Die Balken sind SVG mit Prozentangaben, weil die Seite keine style-Attribute erlaubt.
 */
final class DienstAnsicht {
    /** Ansicht → Text */
    public const ANSICHTEN = ['plan' => 'Nach Personen', 'plaetze' => 'Nach Arbeitsplätzen', 'tausch' => 'Tausch'];

    private static function h(string $t): string { return pe_h($t); }
    private static function u(array $q): string { return Ansicht::u('/dienstplan', $q); }
    private static function darf(): bool { return Ansicht::$r['dienstplan']; }
    private static function tagText(string $d): string { return Zeiten::wochentag($d) . ' ' . substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.'; }

    private static function platzName(int $id): string { return $id > 0 ? (Dienst::plaetze()[$id] ?? 'Arbeitsplatz entfernt') : ''; }

    /** Arbeitsplätze eines Dienstes in der Reihenfolge der Blöcke: „Empfang → Labor“. */
    public static function platzText(array $d): string {
        return implode(' → ', array_filter(array_map(fn($id) => $id > 0 ? self::platzName($id) : (count(Dienst::platzFolge($d)) > 1 ? 'ohne Platz' : ''), Dienst::platzFolge($d)), fn($t) => $t !== ''));
    }

    /** Geschätzte Breite eines Balkens in Pixeln: schmale Spalte bei 1280 px Fensterbreite; mit geöffneter Tageskarte noch schmaler. */
    private static int $balkenBreite = 104;

    /** Passt der Name in dieses Stück des Balkens (gut 6 px je Zeichen)? Sonst steht er in der Zeile darunter. */
    private static function passt(string $name, int $minuten, array $r): bool { return mb_strlen($name) * 6.2 + 8 <= $minuten * self::$balkenBreite / max(1, $r[1] - $r[0]); }

    /** Zeile unter dem Balken in der Wochentabelle: Uhrzeit, dazu die Arbeitsplätze, wenn ihre Namen nicht in den Balken passen. Die Pause steht im Hinweis am Feld. */
    private static function kurzText(array $d, array $r): string {
        foreach (Dienst::bloecke($d) as $b) if ($b['platz'] > 0 && !self::passt(self::platzName($b['platz']), $b['bis'] - $b['von'], $r)) return Dienst::spanne($d) . ' ' . self::platzText($d);
        return Dienst::spanne($d);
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

    /**
     * Die Dienste eines Tages als Balken: je Block die Farbe seines Arbeitsplatzes, Pausen mit Uhrzeit in eigener Farbe.
     * $gross = Tagesansicht (höher, mit Stundenstrichen und dem Wort „Pause“).
     */
    private static function balken(array $liste, array $r, bool $gross = false): string {
        static $schichten = null;
        $schichten ??= Dienst::schichtNamen();
        $text = [];
        $in = '';
        for ($t = $r[0] + 60; $gross && $t < $r[1]; $t += 60) $in .= '<rect class="st" x="' . self::pz($t - $r[0], $r) . '" y="0" width="1" height="100%" />';
        foreach ($liste as $d) {
            $text[] = self::zeitText($d) . (self::platzText($d) !== '' ? ', ' . self::platzText($d) : '');
            foreach (Dienst::bloecke($d) as $i => $b) {
                $name = $b['platz'] > 0 ? self::platzName($b['platz']) : ($i === 0 ? ($schichten[(int)$d['schicht']] ?? '') : '');
                $in .= self::stueck(Dienst::farbKlasse($b['platz']), $b['von'], $b['bis'], $r, $gross || self::passt($name, $b['bis'] - $b['von'], $r) ? $name : '');
            }
            foreach (Dienst::pausen($d) as $p) $in .= self::stueck('pause', $p[0], $p[1], $r, $gross ? 'Pause' : '');
        }
        return '<svg class="pe-bk' . ($gross ? ' gross' : '') . '" role="img" aria-label="' . self::h(implode('; ', $text)) . '"><rect class="hg" x="0" y="0" width="100%" height="100%" />' . $in . '</svg>';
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
        $o .= '</nav><span class="pe-fuell"></span><a class="button secondary" href="' . self::h($zu) . '">Abbrechen</a></div>'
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
            $o .= '<tr' . ($eigen ? ' class="ich"' : '') . '><th class="n" scope="row">' . $name . '</th><td>' . self::balken($liste, $r, true) . '<span class="pe-bk-t">' . $zeile . '</span></td></tr>';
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

    /** Ein Dienst als farbiges Kästchen; $link: Ziel zum Bearbeiten (nur Praxisleitung). */
    private static function kasten(array $d, string $link = '', string $name = ''): string {
        $in = '<b>' . ($name !== '' ? self::h($name) . ' ' : '') . Dienst::spanne($d) . '</b>' . self::h($name !== '' ? (string)$d['notiz'] : trim(self::platzText($d) . ((string)$d['notiz'] !== '' ? ' · ' . $d['notiz'] : '')));
        $kl = 'pe-dienst ' . Dienst::farbKlasse((int)$d['platz']);
        return $link !== '' ? '<a class="' . $kl . '" href="' . self::h($link) . '" title="Dienst ändern">' . $in . '</a>' : '<span class="' . $kl . '">' . $in . '</span>';
    }

    /** Tage der Woche: Montag bis Freitag; Samstag und Sonntag nur, wenn dort jemand arbeitet oder ein Dienst steht. */
    private static function tage(string $montag, array $team, array $dienste): array {
        $bis = 5;
        for ($i = 5; $i < 7; $i++) {
            $d = Zeiten::plus($montag, $i);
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
        $o = '<div class="pe">' . Ansicht::kopfzeile('/dienstplan') . $meldung;
        if (!$ich && !$leitung) {
            pe_modul();
            return $o . '<section class="card">' . \PraxisherzModul::leer('person', 'Mit Ihrem Konto ist noch keine Personalakte verknüpft. Die Praxisleitung trägt das in der Akte unter „Konto in Praxisherz“ ein.') . '</section></div>';
        }
        $montag = Dienst::woche($get['woche'] ?? null);
        $ansicht = isset(self::ANSICHTEN[$get['ansicht'] ?? '']) ? (string)$get['ansicht'] : 'plan';
        if ($ich) {
            foreach (Dienst::tauschUngesehen((int)$ich['id'], true) as $t) {
                $o .= '<p class="' . ($t['status'] === 'bestaetigt' ? 'notice' : 'error') . '" role="status">' . self::h('Tausch ' . self::tagText((string)$t['datum']) . ' ' . Dienst::uhrText((int)$t['d_von']) . '–' . Dienst::uhrText((int)$t['d_bis'])
                    . ' (' . $t['von_name'] . ' → ' . $t['an_name'] . ') wurde ' . Dienst::TAUSCH[$t['status']] . ($t['e_name'] !== '' ? ' von ' . $t['e_name'] : '') . '.') . '</p>';
            }
        }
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
        if ($ansicht === 'tausch') return $o . self::tausch($ich) . '</div>';
        if ($ansicht === 'plaetze' && !Dienst::plaetze()) $ansicht = 'plan';
        return $o . self::woche($ich, $montag, $ansicht, $get) . '</div>';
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
        $o = '<section class="card"><div class="pe-plan-kopf"><a class="ib" href="' . self::h(self::u($q + ['woche' => Zeiten::plus($montag, -7)])) . '" title="Woche davor" aria-label="Woche davor">' . Ansicht::ico('zurueck') . '</a>'
            . '<h2>' . self::h(Dienst::wocheText($montag)) . '</h2>'
            . '<a class="ib" href="' . self::h(self::u($q + ['woche' => Zeiten::plus($montag, 7)])) . '" title="Woche danach" aria-label="Woche danach">' . Ansicht::ico('weiter') . '</a>'
            . ($montag !== Zeiten::montag($heute) ? '<a class="button secondary" href="' . self::h(self::u($q)) . '">Heute</a>' : '')
            . ($leitung ? Ansicht::tag($ver ? 'veröffentlicht' : 'Entwurf', $ver ? 'ok' : 'warn') : '') . '<span class="pe-fuell"></span>';
        $team = $gruppe === '' ? $alle : array_values(array_filter($alle, fn($m) => $m['art'] === $gruppe));
        $pruef = $leitung ? Dienst::pruefung($montag, $team) : [];
        $offen = array_sum(array_map('count', $pruef));
        $dienste = Dienst::wochenDienste($montag);
        if ($leitung && !$ver) {
            // Vor dem Veröffentlichen: offene Prüfhinweise und Dienste an Tagen, an denen die Praxis geschlossen ist
            $zuDienste = [];
            foreach ($dienste as $t) foreach ($t as $d => $l) if (Dienst::geschlossen((string)$d) !== '') $zuDienste[(string)$d] = true;
            ksort($zuDienste);
            $frage = trim(($zuDienste ? 'An ' . Urlaub::tageKurz(array_keys($zuDienste)) . ' ist die Praxis geschlossen, es stehen aber Dienste im Plan. ' : '')
                . ($offen > 0 ? ($offen === 1 ? 'Ein Hinweis zu Ruhezeit oder Höchstarbeitszeit ist offen.' : $offen . ' Hinweise zu Ruhezeit oder Höchstarbeitszeit sind offen.') : ''));
            $o .= Ansicht::form('dienst-veroeffentlichen', ['woche' => $montag], 'inline', $hier) . '<button class="button primary mit-icon" type="submit"' . ($frage !== '' ? ' data-frage="' . self::h($frage) . ' Trotzdem veröffentlichen?"' : '') . '>' . Ansicht::ico('ok') . 'Veröffentlichen</button></form>';
        }
        $o .= '</div>';
        if (!$leitung && !$ver) return $o . '<p class="muted leerstand">Der Dienstplan für diese Woche ist noch nicht veröffentlicht.</p></section>';
        if ($ich) Dienst::ungesehen((int)$ich['id'], $montag);
        if (!$alle) return $o . '<p class="muted leerstand">Noch keine Personalakten.</p></section>';
        if (count($gruppen) > 1) {
            $o .= '<p class="vg-chips pe-dp-filter" aria-label="Nach Art der Beschäftigten filtern"><a class="vg-chip' . ($gruppe === '' ? ' on' : '') . '" href="' . self::h(self::u($ohneFilter + ['woche' => $montag])) . '">Alle</a>';
            foreach ($gruppen as $g => $n) $o .= '<a class="vg-chip' . ($gruppe === $g ? ' on' : '') . '"' . ($gruppe === $g ? ' aria-current="true"' : '') . ' href="' . self::h(self::u($ohneFilter + ['woche' => $montag, 'gruppe' => $g])) . '">' . self::h(Personal::ARTEN[$g]) . ' ' . $n . '</a>';
            $o .= '</p>';
        }
        if ($leitung) $o .= self::fuellen($montag, (bool)$ver, (bool)$dienste, $hier);
        $tage = self::tage($montag, $team, $dienste);
        $bel = Urlaub::belegung($montag, Zeiten::plus($montag, 6));
        // Bearbeiten: ein Tag einer Person (nur Praxisleitung)
        $karte = '';
        if ($leitung && isset($get['ma'], $get['tag']) && is_string($get['ma']) && ctype_digit($get['ma']) && is_string($get['tag']) && in_array($get['tag'], $tage, true)
            && ($m = Personal::mitarbeiter((int)$get['ma'], $heute))) $karte = self::bearbeiten($m, $get['tag'], $hier, $dienste[(int)$m['id']][$get['tag']] ?? [], $bel[(int)$m['id']][$get['tag']] ?? null, array_values(array_filter($pruef[(int)$m['id']] ?? [], fn($w) => $w['tag'] === $get['tag'] || $w['tag'] === '')));
        $r = self::rahmen($dienste);
        self::$balkenBreite = $karte !== '' ? 84 : 104;
        $tabelle = $ansicht === 'plaetze' ? self::nachPlaetzen($team, $tage, $dienste, $bel, $ich) : self::nachPersonen($team, $tage, $dienste, $bel, $ich, $montag, $q, $pruef, $r, $karte !== '' ? (int)$m['id'] . '|' . $get['tag'] : '');
        $o .= $karte !== '' ? '<div class="pe-dp-zwei"><div>' . $tabelle . '</div>' . $karte . '</div>' : $tabelle;
        if (is_string($get['zeit'] ?? null) && in_array($get['zeit'], $tage, true)) $o .= self::tagesansicht($team, $get['zeit'], $tage, $dienste, $bel, $ich, $r, $q, $montag);
        elseif ($ansicht !== 'plaetze') $o .= '<p class="muted pe-dz-tipp">Ein Klick auf den Wochentag zeigt den Tag stundengenau mit allen Personen untereinander.</p>';
        if ($offen > 0) {
            $o .= '<div class="pe-dp-pruef" id="dp-pruef"><h3>Arbeitszeit prüfen (' . $offen . ') ' . Ansicht::hilfe('Der Plan warnt, er sperrt nicht: weniger als 11 Stunden Ruhe zwischen zwei Arbeitstagen, mehr als 10 Stunden Arbeitszeit am Tag (ohne Pausen) oder mehr als 48 Stunden in der Woche. Unter 18 Jahren gelten 12 Stunden Ruhe, 8 Stunden am Tag und 40 Stunden in der Woche. Ausnahmen entscheiden Sie selbst.') . '</h3><ul>';
            foreach ($team as $m) foreach ($pruef[(int)$m['id']] ?? [] as $w) $o .= '<li><strong>' . self::h($m['name']) . '</strong> · ' . self::h(($w['tag'] !== '' ? self::tagText($w['tag']) . ' ' : '') . $w['text']) . '</li>';
            $o .= '</ul></div>';
        }
        $o .= '</section>';
        // „Meine Dienste“ steht am Handy vor der Tabelle des Teams (CSS), am PC darunter
        return $ich && $ver ? '<div class="pe-dp-seite">' . $o . self::meine($ich, $montag, $dienste[(int)$ich['id']] ?? [], $hier) . '</div>' : $o;
    }

    /**
     * „Woche füllen“: alles, was die ganze Woche auf einmal ändert (Vorwoche, Musterwoche, als Muster speichern, zurück in den Entwurf).
     * Aufgeklappt, solange die Woche leer ist; in einer veröffentlichten Woche mit Rückfrage, weil das Team sie schon sieht.
     */
    private static function fuellen(string $montag, bool $ver, bool $voll, string $hier): string {
        $kuenftig = Zeiten::plus($montag, 6) >= Zeiten::heute();
        if (!$kuenftig && !$voll && !$ver) return '';
        $frage = $ver ? ' data-frage="Das Team sieht diese Woche schon. Dienste ergänzen?"' : '';
        $o = '<details class="how pe-dp-fuellen"' . (!$voll && $kuenftig ? ' open' : '') . '><summary>' . (!$voll && $kuenftig ? 'Diese Woche ist noch leer. Womit füllen?' : 'Woche füllen und speichern') . '</summary><div class="pe-dp-fuellwege">';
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
        $o .= '</div>' . ($kuenftig ? '<p class="muted">Gefüllt werden nur freie Tage. Feiertage, Schließtage und Abwesenheiten bleiben frei.</p>' : '');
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
        return $o . '</details>';
    }

    /** Feiertag oder Schließung als Streifen unter dem Wochentag. */
    private static function zuStreifen(string $d): string {
        $zu = Dienst::geschlossen($d);
        return $zu === '' ? '' : '<span class="pe-dp-zu">' . self::h($zu) . '</span>';
    }

    /** Was in einem Feld ohne Dienst steht: Feiertag, Abwesenheit, Schließtag oder frei. @return array{0:string,1:string} Klasse, Text */
    private static function leer(array $m, string $d, ?array $a, bool $eigen): array {
        $pt = Urlaub::praxistage();
        if (isset($pt['feiertag'][$d])) return ['ft', $pt['feiertag'][$d] !== '' ? $pt['feiertag'][$d] : 'Feiertag'];
        if ($a) { [$kl, $text] = UrlaubAnsicht::sicht($a, $eigen); return [$kl, $text]; }
        if (isset($pt['zu'][$d])) return ['zu', 'Praxis geschlossen'];
        if (isset($pt['vertreten'][$d]) && Urlaub::arbeitstag($m, $d)) return ['vt', 'V'];
        return Urlaub::arbeitstag($m, $d) ? ['', ''] : ['we', 'frei'];
    }

    private static function nachPersonen(array $team, array $tage, array $dienste, array $bel, ?array $ich, string $montag, array $q, array $pruef, array $r, string $gewaehlt = ''): string {
        $leitung = self::darf();
        $heute = Zeiten::heute();
        $plaetze = Dienst::plaetze();
        $o = '<div class="pe-breit"><table class="pe-dp"><thead><tr><th class="n" scope="col">Name</th>';
        $mitte = ($r[1] - $r[0]) % 120 === 0 ? '<span>' . intdiv($r[0] + $r[1], 120) . '</span>' : '';
        $skala = '<span class="pe-bk-skala" aria-hidden="true"><span>' . intdiv($r[0], 60) . '</span>' . $mitte . '<span>' . intdiv($r[1], 60) . '</span></span>';
        foreach ($tage as $d) $o .= '<th scope="col"' . ($d === $heute ? ' class="heute"' : '') . '><a href="' . self::h(self::u($q + ['woche' => $montag, 'zeit' => $d])) . '#dp-zeit" title="Tagesansicht">' . self::tagText($d) . '</a>' . self::zuStreifen($d) . $skala . '</th>';
        $o .= '<th scope="col" class="std">Stunden ' . Ansicht::hilfe('Geplante Stunden (ohne Pausen) gegen das Wochensoll aus dem Vertrag. Feiertage, Urlaub, Krankheit, Fortbildung und Berufsschule zählen mit dem Soll des Tages. Das Soll ändert sich durch den Plan oder einen Tausch nicht.') . '</th></tr></thead><tbody>';
        $besetzt = [];
        $tauscht = array_column(Dienst::tauschListe(), 'status', 'dienst');
        foreach ($team as $m) {
            $id = (int)$m['id'];
            $eigen = $ich && $id === (int)$ich['id'];
            $o .= '<tr' . ($eigen ? ' class="ich"' : '') . '><th class="n" scope="row">' . self::h($m['name']) . '</th>';
            foreach ($tage as $d) {
                $liste = $dienste[$id][$d] ?? [];
                $a = $bel[$id][$d] ?? null;
                $link = $leitung ? self::u($q + ['woche' => $montag, 'ma' => $id, 'tag' => $d]) . '#dp-tag' : '';
                $zelle = '';
                if ($liste) {
                    $in = self::balken($liste, $r);
                    $genau = implode('; ', array_map(static fn(array $x): string => self::zeitText($x) . (self::platzText($x) !== '' ? ', ' . self::platzText($x) : ''), $liste));
                    foreach ($liste as $x) {
                        if (isset($tauscht[(int)$x['id']])) $in .= '<span class="pe-bk-t pe-tauschmarke">Tausch ' . ($tauscht[(int)$x['id']] === 'offen' ? 'angeboten' : 'wartet') . '</span>';
                        $in .= '<span class="pe-bk-t">' . self::h(self::kurzText($x, $r) . ((string)$x['notiz'] !== '' ? ' · ' . $x['notiz'] : '')) . '</span>';
                        foreach (Dienst::bloecke($x) as $b) $besetzt[$d][$b['platz']] = true;
                    }
                    $zelle .= $link !== '' ? '<a class="pe-bk-l" href="' . self::h($link) . '" title="' . self::h('Dienst ändern: ' . $genau) . '">' . $in . '</a>'
                        : '<span class="pe-bk-l" title="' . self::h($genau) . '">' . $in . '</span>';
                }
                [$kl, $text] = self::leer($m, $d, $a && ($a['halb'] === '' || !$liste) ? $a : null, (bool)$eigen);
                if (!$liste) $zelle .= $text !== '' ? '<span class="pe-frei ' . $kl . '"' . ($kl === 'vt' ? ' title="' . self::h('Wir vertreten: ' . (Urlaub::praxistage()['vertreten'][$d] ?? '')) . '"' : '') . '>' . self::h($text) . '</span>' : '';
                elseif ($a && $a['halb'] !== '') $zelle .= '<span class="pe-frei">' . self::h(UrlaubAnsicht::sicht($a, (bool)$eigen)[1]) . '</span>';
                if ($leitung && !$liste && $kl !== 'ft' && !($a && $a['halb'] === '' && $a['status'] === 'genehmigt')) $zelle .= '<a class="pe-dp-plus" href="' . self::h($link) . '" title="Dienst eintragen" aria-label="Dienst eintragen für ' . self::h($m['name'] . ', ' . self::tagText($d)) . '">+</a>';
                foreach ($pruef[$id] ?? [] as $w) if ($w['tag'] === $d) $zelle .= '<span class="pe-dp-warn" title="' . self::h($w['text']) . '">' . self::h($w['kurz']) . '</span>';
                $klasse = trim(($d === $heute ? 'heute' : '') . ($gewaehlt === $id . '|' . $d ? ' pe-bearb' : ''));
                $o .= '<td' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '>' . $zelle . '</td>';
            }
            $s = Dienst::stunden($m, $montag, $dienste[$id] ?? [], $bel);
            $ist = $s['plan'] + $s['frei'];
            $o .= '<td class="std' . ($s['soll'] > 0 && $ist !== $s['soll'] ? ($ist < $s['soll'] ? ' pe-minus' : ' pe-mehr') : '') . '" title="' . self::h($s['frei'] > 0 ? Zeiten::hm($s['plan']) . ' geplant, ' . Zeiten::hm($s['frei']) . ' frei oder abwesend' : 'geplant') . '">'
                . Zeiten::hm($ist) . ($s['soll'] > 0 ? ' / ' . Zeiten::hm($s['soll']) : '');
            foreach ($pruef[$id] ?? [] as $w) if ($w['tag'] === '') $o .= '<span class="pe-dp-warn" title="' . self::h($w['text']) . '">' . self::h($w['kurz']) . '</span>';
            $o .= '</td></tr>';
        }
        $o .= '<tr class="da"><th class="n" scope="row">im Dienst</th>';
        foreach ($tage as $d) {
            $n = count(array_filter($team, fn($m) => isset($dienste[(int)$m['id']][$d])));
            $fehlt = $n > 0 && Dienst::geschlossen($d) === '' && count($besetzt[$d] ?? []) > (isset($besetzt[$d][0]) ? 1 : 0) ? array_values(array_diff_key($plaetze, $besetzt[$d])) : [];
            $o .= '<td' . ($fehlt ? ' class="knapp"' : '') . '>' . ($n > 0 ? $n : '') . ($fehlt ? ' · ohne: ' . self::h(implode(', ', $fehlt)) : '') . '</td>';
        }
        return $o . '<td></td></tr></tbody></table></div>' . self::legende();
    }

    private static function legende(): string {
        $o = '';
        foreach (Dienst::plaetze() as $id => $name) $o .= '<span><i class="' . Dienst::farbKlasse($id) . '"></i>' . self::h($name) . '</span>';
        return '<p class="pe-legende pe-dp-legende">' . $o . ($o !== '' ? '<span><i class="f0"></i>ohne Arbeitsplatz</span>' : '<span><i class="f0"></i>Dienst</span>') . '<span><i class="pause"></i>Pause</span></p>';
    }

    private static function nachPlaetzen(array $team, array $tage, array $dienste, array $bel, ?array $ich): string {
        $heute = Zeiten::heute();
        $zeilen = Dienst::plaetze() + [0 => 'Ohne Arbeitsplatz'];
        $je = [];
        foreach ($team as $m) foreach ($dienste[(int)$m['id']] ?? [] as $d => $liste) foreach ($liste as $x) {
            // Mit eigenem Arbeitsplatz je Block steht jeder Block bei seinem Platz, sonst der ganze Dienst in einer Zeile.
            $teile = (string)$x['plaetze'] === '' ? [$x] : array_map(fn($b) => ['von' => $b['von'], 'bis' => $b['bis'], 'pause' => 0, 'pausen' => '', 'plaetze' => '', 'platz' => $b['platz']] + $x, Dienst::bloecke($x));
            foreach ($teile as $t) $je[isset($zeilen[(int)$t['platz']]) ? (int)$t['platz'] : 0][$d][] = [$t, $m];
        }
        $o = '<div class="pe-breit"><table class="pe-dp"><thead><tr><th class="n" scope="col">Arbeitsplatz</th>';
        foreach ($tage as $d) $o .= '<th scope="col"' . ($d === $heute ? ' class="heute"' : '') . '>' . self::tagText($d) . self::zuStreifen($d) . '</th>';
        $o .= '</tr></thead><tbody>';
        $pt = Urlaub::praxistage();
        foreach ($zeilen as $pid => $name) {
            if ($pid === 0 && !isset($je[0])) continue;
            $o .= '<tr><th class="n" scope="row">' . ($pid > 0 ? '<span class="pe-dienst ' . Dienst::farbKlasse($pid) . '"><b>' . self::h($name) . '</b></span>' : self::h($name)) . '</th>';
            foreach ($tage as $d) {
                $zelle = '';
                foreach ($je[$pid][$d] ?? [] as [$x, $m]) $zelle .= self::kasten($x, '', (string)$m['name']);
                $tagHatDienste = (bool)array_filter($team, fn($m) => isset($dienste[(int)$m['id']][$d]));
                if ($zelle === '' && $pid > 0) $zelle = isset($pt['feiertag'][$d]) ? '<span class="pe-frei ft">Feiertag</span>' : ($tagHatDienste && Dienst::geschlossen($d) === '' ? '<span class="pe-minus">nicht besetzt</span>' : '');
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

    /** Karte zum Eintragen: Dienste einer Person an einem Tag. */
    private static function bearbeiten(array $m, string $tag, string $hier, array $liste, ?array $abw, array $warn = []): string {
        $schichten = Dienst::schichten((int)$m['id']);
        $plaetze = Dienst::plaetze();
        // Auswahl: zuerst die Schichten dieser Person, darunter die für alle.
        $auswahl = static function (?array $d) use ($schichten, $m): string {
            $eigene = $alle = '';
            foreach ($schichten as $s) {
                $z = '<option value="' . (int)$s['id'] . '"' . self::schichtDaten($s) . '>' . self::h($s['name'] . ' (' . Dienst::spanne($s) . (Dienst::pausenText($s) !== '' ? ', Pause ' . Dienst::pausenText($s) : '') . ')') . '</option>';
                if ((int)$s['mitarbeiter'] > 0) $eigene .= $z; else $alle .= $z;
            }
            return '<label>Schicht<select name="schicht" data-pe-schicht><option value="" selected>' . ($d ? 'eigene Uhrzeit' : 'Schicht wählen …') . '</option>'
                . ($eigene !== '' ? '<optgroup label="' . self::h('Schichten von ' . $m['name']) . '">' . $eigene . '</optgroup>' . ($alle !== '' ? '<optgroup label="Für alle">' . $alle . '</optgroup>' : '') : $alle) . '</select></label>';
        };
        $felder = static function (?array $d) use ($schichten, $auswahl): string {
            return self::zeitFelder($d, false, $schichten ? $auswahl($d) : '', Ansicht::feld('Notiz', 'notiz', $d ? (string)$d['notiz'] : '', 'text', ' maxlength="80"'));
        };
        $o = '<div class="pe-dp-tag" id="dp-tag"><div class="pe-dp-tagkopf"><h3>' . self::h($m['name'] . ' · ' . self::tagText($tag)) . '</h3><a class="ib" href="' . self::h($hier) . '" title="Schließen" aria-label="Schließen">' . Ansicht::ico('schliessen') . '</a></div>';
        if (($zu = Dienst::geschlossen($tag)) !== '') $o .= '<p class="pe-dp-zu">' . self::h($zu) . '</p>';
        foreach ($warn as $w) $o .= '<p class="pe-dp-warn">' . self::h($w['text']) . '</p>';
        if ($abw) $o .= '<p class="muted">An diesem Tag eingetragen: ' . self::h(UrlaubAnsicht::sicht($abw, false)[1]) . '.</p>';
        foreach ($liste as $d) {
            $t = Dienst::tauschZu((int)$d['id']);
            $o .= Ansicht::form('dienst-speichern', ['ma' => $m['id'], 'id' => $d['id']], 'pe-form pe-dp-form', $hier) . $felder($d)
                . ($t ? '<p class="muted">Zum Tausch angeboten; eine Änderung beendet das Angebot.</p>' : '')
                . '<div class="pe-zeile"><button class="primary" type="submit">Speichern</button></form>'
                . Ansicht::form('dienst-loeschen', ['id' => $d['id']], 'inline', $hier) . Ansicht::muell('Dienst löschen', 'Dienst löschen?') . '</form></div>';
        }
        $ganz = $abw && $abw['halb'] === '' && $abw['status'] === 'genehmigt';
        if (count($liste) < Dienst::MAX_JE_TAG && !$ganz) {
            if ($liste) $o .= '<details class="how pe-dp-weiterer"><summary>Weiterer Dienst an diesem Tag</summary>';
            if ($schichten) {
                // Ein Klick trägt die Schicht mit ihren Pausen und Arbeitsplätzen ein
                $o .= Ansicht::form('dienst-speichern', ['ma' => $m['id'], 'id' => 0, 'datum' => $tag], 'vg-chips pe-dp-chips', $hier) . '<span class="muted">Schicht eintragen:</span>';
                foreach ($schichten as $s) $o .= '<button class="vg-chip" type="submit" name="schicht" value="' . (int)$s['id'] . '" title="Sofort eintragen">' . self::h($s['name'] . ' ' . Dienst::spanne($s)) . '</button>';
                $o .= '</form>';
            }
            $o .= Ansicht::form('dienst-speichern', ['ma' => $m['id'], 'id' => 0, 'datum' => $tag], 'pe-form pe-dp-form', $hier) . $felder(null)
                . '<div class="pe-zeile"><button class="button primary mit-icon" type="submit">' . Ansicht::ico('plus') . 'Eintragen</button><a class="button secondary" href="' . self::h($hier) . '">Abbrechen</a></div></form>';
            if ($liste) $o .= '</details>';
        }
        if (!$ganz && Ansicht::$r['urlaub']) {
            // Jemand meldet sich krank: gleich hier, mit fester Person und festem Tag
            $o .= '<details class="how pe-dp-abwesend"><summary>Abwesend eintragen</summary>' . Ansicht::form('urlaub-antrag', ['ma' => $m['id'], 'von' => $tag], 'pe-form', $hier)
                . Ansicht::feld('Bis einschließlich', 'bis', $tag, 'date', ' min="' . $tag . '" required') . '<div class="vg-chips pe-dp-chips" role="radiogroup" aria-label="Grund">';
            // Auswahl plus eigener Knopf: Enter im Datum trägt ohne gewählten Grund nichts ein
            foreach (['krank' => 'Krank', 'urlaub' => 'Urlaub', 'fortbildung' => 'Fortbildung', 'ausgleich' => 'FZA'] as $art => $text) {
                $o .= '<label class="vg-chip"><input type="radio" name="art" value="' . $art . '" required>' . $text . '</label>';
            }
            $o .= '</div><button class="secondary" type="submit"' . ($liste ? ' data-frage="' . (count($liste) === 1 ? 'Der Dienst fällt' : 'Die Dienste fallen') . ' damit weg. Eintragen?"' : '') . '>Eintragen</button></form></details>';
        }
        if (!$schichten) $o .= '<p class="muted">Tipp: Legen Sie <a href="' . self::h(Ansicht::u('/einstellungen')) . '#dienstplan">Schichten</a> an (z. B. „Früh 7:30–13:00“); dann genügt hier ein Klick.</p>';
        return $o . '</div>';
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

    public static function einstellungen(): string {
        $ziel = Ansicht::u('/einstellungen') . '#dienstplan';
        $plaetze = Dienst::plaetze();
        $o = '<details class="fold" id="dienstplan"><summary>Dienstplan</summary>'
            . '<p class="muted">Arbeitsplätze im Dienstplan sind die Bereiche der Praxis (Einrichtung → Arbeitsplätze → Bereiche): ' . ($plaetze ? self::h(implode(', ', $plaetze)) . '. Der im Dienstplan eingetragene Platz gilt im Modul Aufgaben als Arbeitsplatz des Tages.'
                : '<strong>noch keine angelegt</strong>. Der Dienstplan geht auch ohne; mit Arbeitsplätzen zeigt er, welcher Platz unbesetzt ist.') . '</p>'
            . '<p class="muted">Das Soll kommt aus dem Vertragsstand jeder Person (Wochenstunden und Stunden je Wochentag), nicht aus dem Plan.</p><h3>Schichten</h3>';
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
        $o .= '<details class="pe-schicht neu"' . ($nach ? '' : ' open') . '><summary><strong>Neue Schicht anlegen</strong></summary>' . Ansicht::form('schicht-speichern', ['id' => 0], 'pe-form pe-dp-form', $ziel) . $zeile(null) . '<button class="button primary mit-icon" type="submit">' . Ansicht::ico('plus') . 'Schicht anlegen</button></form></details>'
            . '<h3>Musterwochen</h3><p class="muted">Eine Musterwoche speichern Sie im Dienstplan unter der Woche („Diese Woche als Musterwoche speichern“); dort wenden Sie sie auch an. Ein Muster kann mehrere Wochen haben und wiederholt sich dann nach dieser Zahl von Wochen.</p>';
        $muster = Dienst::vorlagen();
        if (!$muster) $o .= '<p class="muted leerstand">Noch keine Musterwoche.</p>';
        else {
            $o .= '<ul class="pe-liste">';
            foreach ($muster as $v) $o .= '<li><div><strong>' . self::h($v['name']) . '</strong> <span class="muted">' . (int)$v['dienste'] . ((int)$v['dienste'] === 1 ? ' Dienst' : ' Dienste')
                . ((int)$v['wochen'] > 1 ? ' · wiederholt sich nach ' . (int)$v['wochen'] . ' Wochen' : '') . '</span></div>'
                . ((int)$v['wochen'] > 1 ? Ansicht::form('dienst-vorlage-kuerzen', ['id' => $v['id']], 'inline', $ziel) . '<button class="secondary" type="submit" data-loeschen="' . self::h('Woche ' . (int)$v['wochen'] . ' aus diesem Muster entfernen?') . '">Letzte Woche entfernen</button></form>' : '')
                . Ansicht::form('dienst-vorlage-loeschen', ['id' => $v['id']], 'inline', $ziel) . Ansicht::muell('Musterwoche löschen', 'Musterwoche löschen?') . '</form></li>';
            $o .= '</ul>';
        }
        return $o . '</details>';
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
        if (self::darf() && ($h = Dienst::praxisurlaubHinweis())) {
            $out[] = ['titel' => 'Dienstplan durch Praxisurlaub geändert', 'text' => self::praxisurlaubText($h), 'marke' => 'geändert', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u(['woche' => Zeiten::montag($h['tag'])])];
        }
        if (!$ich) return $out;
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
