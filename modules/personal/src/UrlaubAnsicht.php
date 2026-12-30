<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

/** Seite „Urlaub“: Urlaubsplan des Teams (Woche, Monat, Jahr), Mein Jahr, Stundenkonto, Anträge und Übersicht für die Praxisleitung. */
final class UrlaubAnsicht {
    /** Ansicht → [Text, nur mit dem Recht „urlaub“] */
    public const ANSICHTEN = ['plan' => ['Urlaubsplan', false], 'jahr' => ['Mein Jahr', false], 'konto' => ['Stundenkonto', false], 'antraege' => ['Anträge', true], 'sonst' => ['Weitere Anträge', false], 'team' => ['Übersicht', true]];
    /** Art → Klasse der Zelle im Plan */
    private const STRICHE = 5;   // höchstens so viele Striche je Tag im Jahr des Teams, der letzte steht dann für „und weitere“
    private const KLASSE = ['urlaub' => 'u', 'ausgleich' => 'g', 'sonder' => 's', 'fortbildung' => 'f', 'schule' => 'f', 'krank' => 'k', 'mutterschutz' => 'x', 'elternzeit' => 'x'];

    private static function h(string $t): string { return pe_h($t); }
    private static function u(array $q): string { return Ansicht::u('/urlaub', $q); }
    private static function darf(): bool { return Ansicht::$r['urlaub']; }

    /**
     * Praktikanten im Urlaubsplan zeigen? Nur mit dem Recht „Akten pflegen“ (wie Team → Lehrpraxis); `?prakt=1|0` schaltet,
     * das Cookie `pe_prakt` merkt die Wahl je Browser (Vorgabe aus).
     */
    public static function praktikanten(): bool {
        if (!Ansicht::$r['akte']) return false;
        $w = $_GET['prakt'] ?? null;
        if ($w === '1' || $w === '0') {
            if (!headers_sent()) setcookie('pe_prakt', $w, ['expires' => $w === '1' ? time() + 365 * 86400 : 1, 'path' => pe_basis() . '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
            return $w === '1';
        }
        return ($_COOKIE['pe_prakt'] ?? '') === '1';
    }
    private static function dm(string $d): string { return substr($d, 8, 2) . "." . substr($d, 5, 2) . "." . substr($d, 0, 4); }

    /** Was andere von einer Abwesenheit sehen: Urlaub ja, alles andere nur „abwesend“ (außer mit dem Recht „urlaub“ oder bei der eigenen). */
    public static function sicht(array $a, bool $eigen): array {
        // Krank im Urlaub: Wer „krank“ bei anderen nicht sehen darf, sieht weiter den Urlaub (sonst verriete der Wechsel die Krankheit).
        if ($a['art'] === 'krank' && isset($a['unter']) && !self::darf() && !$eigen) $a = $a['unter'];
        $offen = self::darf() || $eigen || $a['art'] === 'urlaub';
        $klasse = $a['status'] === 'beantragt' ? 'a' : ($offen ? self::KLASSE[$a['art']] : 'x');
        $text = ($offen ? Urlaub::ARTEN[$a['art']] : 'abwesend') . ($a['status'] === 'beantragt' ? ' (beantragt)' : '') . ($a['halb'] !== '' ? ', ' . ($a['halb'] === 'vm' ? 'vormittags' : 'nachmittags') : '');
        return [$klasse . ($a['halb'] !== '' ? ' halb' : ''), $text];
    }

    private static function status(array $a): string {
        return Ansicht::tag(Urlaub::STATUS[$a['status']], ['beantragt' => 'warn', 'genehmigt' => 'ok', 'abgelehnt' => 'err', 'zurueck' => 'opt'][$a['status']]);
    }

    private static function legende(bool $jahr, bool $mark = false, bool $sperre = false, string $markText = 'dieser Antrag'): string {
        $o = '<p class="pe-legende">' . ($mark ? '<span><i class="pe-dieser"></i>' . self::h($markText) . '</span>' : '') . '<span><i class="u"></i>Urlaub</span><span><i class="a"></i>beantragt</span>';
        if (self::darf() || $jahr) $o .= '<span><i class="k"></i>krank</span><span><i class="f"></i>Fortbildung, Berufsschule</span><span><i class="g"></i>Freizeitausgleich (FZA)</span><span><i class="s"></i>Sonderurlaub</span>';
        if (!self::darf() && !$jahr) $o .= '<span><i class="x"></i>abwesend</span>';
        return $o . '<span><i class="zu"></i>Praxis geschlossen</span><span><i class="ft"></i>Feiertag</span>' . ($jahr ? '<span><i class="eng"></i>es wird eng im Team</span>' : '') . ($sperre ? '<span><i class="sp"></i>Urlaubssperre</span>' : '') . '</p>';
    }

    public static function seite(string $meldung, array $get): string {
        $heute = Urlaub::heute();
        $ich = Personal::zumLogin(Ansicht::$login, $heute);
        $leitung = self::darf();
        if (!$ich && !$leitung) {
            pe_modul();
            return '<div class="pe">' . Ansicht::kopfzeile('/urlaub') . $meldung . '<section class="card">' . \PraxisherzModul::leer('person', 'Mit Ihrem Konto ist noch keine Personalakte verknüpft. Die Praxisleitung trägt das in der Akte unter „Konto in Praxisherz“ ein.') . '</section></div>';
        }
        // Wessen Jahr oder Konto? Mit dem Recht „urlaub“ auch das einer anderen Person (?ma=).
        $wen = $ich;
        if ($leitung && isset($get['ma']) && is_string($get['ma']) && ctype_digit($get['ma'])) $wen = Personal::mitarbeiter((int)$get['ma'], $heute) ?? $ich;
        $fremd = $wen && (!$ich || $wen['id'] !== $ich['id']);
        $ansicht = isset(self::ANSICHTEN[$get['ansicht'] ?? '']) ? (string)$get['ansicht'] : 'plan';
        $kontoDa = Konto::an() && ($leitung || ($ich && Konto::fuer($ich)));
        if ((self::ANSICHTEN[$ansicht][1] && !$leitung) || ($ansicht === 'konto' && !$kontoDa) || (in_array($ansicht, ['jahr', 'konto'], true) && !$wen)) $ansicht = 'plan';
        // Große Überschrift = geöffnete Ansicht
        $o = '<div class="pe">' . Ansicht::kopfzeile('/urlaub', $fremd && $ansicht === 'jahr' ? 'Urlaubsjahr' : self::ANSICHTEN[$ansicht][0]) . $meldung;
        // Entscheidungen über eigene Anträge einmal zeigen
        if ($ich) foreach (Urlaub::ungesehen($ich['id'], true) as $a) {
            if (($a['praxis'] ?? '') !== '') { $o .= '<p class="notice" role="status">' . self::h('Praxisurlaub ' . Urlaub::spanne((string)$a['von'], (string)$a['bis']) . ': Die Praxis ist geschlossen, der Urlaub wurde für Sie eingetragen.') . '</p>'; continue; }
            $o .= '<p class="' . ($a['status'] === 'genehmigt' ? 'notice' : 'error') . '" role="status">' . self::h(Urlaub::ARTEN[$a['art']] . ' ' . Urlaub::spanne((string)$a['von'], (string)$a['bis']) . ' wurde ' . Urlaub::STATUS[$a['status']]
                . ($a['e_name'] !== '' ? ' von ' . $a['e_name'] : '') . ($a['antwort'] !== '' ? ': ' . $a['antwort'] : '.')) . '</p>';
        }
        if ($ich && ($get['neu'] ?? '') !== '1') $o .= self::restKarte($ich, self::u(array_intersect_key($get, ['ansicht' => 1, 'jahr' => 1, 'monat' => 1])));
        $offen = $leitung ? count(Urlaub::offene()) : 0;
        $o .= '<nav class="unter-reiter" aria-label="Ansichten">';
        foreach (self::ANSICHTEN as $k => [$text, $nur]) {
            if (($nur && !$leitung) || ($k === 'konto' && !($ich && Konto::fuer($ich))) || ($k === 'jahr' && !$ich)) continue;
            $o .= '<a href="' . self::h(self::u(['ansicht' => $k === 'plan' ? '' : $k])) . '"' . ($k === $ansicht && !$fremd ? ' class="on" aria-current="page"' : '') . '>' . $text
                . ($k === 'antraege' && $offen > 0 ? ' <span class="zaehler">' . $offen . '</span>' : '') . ($k === 'sonst' && $leitung && ($n = Antraege::offene()) > 0 ? ' <span class="zaehler">' . $n . '</span>' : '') . '</a>';
        }
        $o .= '</nav>';
        if (($get['neu'] ?? '') === '1') return $o . self::formular($ich, $wen, $get, $leitung) . '</div>';
        $o .= match ($ansicht) {
            'jahr' => self::jahr($wen, $get, $fremd),
            'konto' => self::konto($wen, $fremd),
            'antraege' => self::antraege($ich, $get),
            'sonst' => AntragAnsicht::seite($ich, $get),
            'team' => self::team($get),
            default => self::plan($ich, $get),
        };
        return $o . '</div>';
    }

    // ---- Hinweis: Resturlaub verfällt -----------------------------------------------------------------------------------------

    /** Karte für die Person selbst: Hinweis mit Knopf „Zur Kenntnis genommen“ (leer, wenn es sie nicht betrifft oder schon bestätigt ist). */
    public static function restKarte(array $m, string $hier): string {
        $h = Urlaub::resthinweis($m);
        if (!$h) return '';
        return '<section class="card pe-rest" id="resturlaub" role="status"><h2>Resturlaub aus ' . $h['aus'] . ' verfällt am ' . Personal::d($h['verfall']) . '</h2><p>' . self::h($h['text']) . '</p>'
            . '<div class="pe-rest-knoepfe">' . Ansicht::form('urlaub-kenntnis', [], 'inline', $hier) . '<button class="primary mit-icon">' . Ansicht::ico('haken') . 'Zur Kenntnis genommen</button></form>'
            . '<a class="button secondary" href="' . self::h(self::u(['neu' => 1])) . '">Urlaub beantragen</a></div>'
            . '<p class="pe-hin">Mit dem Knopf bestätigen Sie nur, dass Sie den Hinweis gelesen haben. Die Bestätigung wird mit Datum in Ihrer Personalakte festgehalten.</p></section>';
    }

    /** Bestätigte Hinweise einer Person als Tabelle (Akte → Verlauf und „Jahr“); leer, wenn es keine gibt. */
    public static function kenntnisListe(int $ma): string {
        $l = Urlaub::kenntnisse($ma);
        if (!$l) return '';
        $o = '<h3>Hinweise zum Verfall von Resturlaub ' . Ansicht::hilfe('Nachweis, dass die Person auf den drohenden Verfall hingewiesen wurde. Die Einträge bleiben dauerhaft in der Akte und lassen sich nicht ändern.') . '</h3>'
            . '<div class="pe-breit"><table><tr><th>Jahr</th><th>Hinweis</th><th>Erhalten</th></tr>';
        foreach ($l as $z) {
            $o .= '<tr><td>' . (int)$z['jahr'] . '</td><td>' . self::h((string)$z['text']) . '</td><td>' . date('d.m.Y H:i', (int)$z['zeit']) . '<br><small>'
                . self::h($z['art'] === 'leitung' ? 'übergeben, vermerkt von ' . $z['name'] : 'am Bildschirm bestätigt von ' . $z['name']) . '</small></td></tr>';
        }
        return $o . '</table></div>';
    }

    /** Für die Praxisleitung: wer den Hinweis noch nicht bestätigt hat, mit Knopf „übergeben“ (z. B. für Personen ohne Konto). */
    private static function kenntnisOffenKarte(array $team, string $hier): string {
        $offen = Urlaub::kenntnisOffen($team);
        if (!$offen) return '';
        $o = '<section class="card" id="rest-offen"><h2>Resturlaub: Hinweis noch nicht bestätigt ' . Ansicht::hilfe('Diese Personen haben Urlaub aus dem Vorjahr, der am Verfallstag wegfällt. Sie sehen den Hinweis auf ihrer Startseite und unter Urlaub, bis sie ihn bestätigen. Haben Sie den Hinweis auf anderem Weg übergeben (z. B. auf Papier), vermerken Sie das hier.') . '</h2><div class="pe-breit"><table><tr><th>Name</th><th class="pe-zahl">Tage</th><th>Verfällt am</th><th><span class="pe-unsichtbar">Aktion</span></th></tr>';
        foreach ($offen as $x) {
            $o .= '<tr><td><a href="' . self::h(self::u(['ansicht' => 'jahr', 'ma' => $x['m']['id']])) . '">' . self::h((string)$x['m']['name']) . '</a></td><td class="pe-zahl">' . Personal::komma($x['h']['tage'], 1) . '</td><td>' . Personal::d($x['h']['verfall']) . '</td><td class="pe-rechts">'
                . Ansicht::form('urlaub-kenntnis', ['ma' => (int)$x['m']['id']], 'inline', $hier) . '<button class="secondary" data-frage="Hinweis als übergeben vermerken? Das lässt sich nicht zurücknehmen.">Übergeben</button></form></td></tr>';
        }
        return $o . '</table></div></section>';
    }

    // ---- Kacheln: Urlaubskonto --------------------------------------------------------------------------------------------------

    private static function kacheln(array $m, int $jahr): string {
        $k = Urlaub::konto($m, $jahr);
        $t = static fn(float $x): string => Personal::komma($x, 1);
        $rest = $k['uebertrag'] < 0 ? 'im Vorjahr mehr genommen, als zustand' : ($k['uebertrag'] > 0 ? ($k['verfallen'] > 0 ? $t($k['verfallen']) . ' verfallen am ' . Personal::d($k['verfall'])
            : ($k['bleibt'] > 0 ? $t($k['bleibt']) . ' nicht verfallen: Der Hinweis auf den Verfall wurde bis zum ' . Personal::d($k['verfall']) . ' nicht bestätigt'
            : ($k['verfaellt'] > 0 ? $t($k['verfaellt']) . ' verfallen am ' . Personal::d($k['verfall']) . ', wenn nicht genommen' . ($k['hinweis'] ? '' : ' und der Hinweis bestätigt ist') : 'aufgebraucht oder verplant'))) : '');
        return '<div class="pe-werte pe-urlaub-werte">' . Ansicht::wert('Anspruch ' . $jahr, $t($k['anspruch'] + $k['zusatz']), $k['zusatz'] != 0.0 ? 'mit Korrektur ' . ($k['zusatz'] > 0 ? '+' : '−') . $t(abs($k['zusatz'])) : ($k['ganz'] ? '' : 'anteilig für ' . $k['monate'] . ($k['monate'] === 1 ? ' Monat' : ' Monate') . ' · ') . $t($k['gesetzlich']) . ' gesetzlich, ' . $t($k['vertraglich']) . ' vertraglich')
            . Ansicht::wert('Rest aus ' . ($jahr - 1), $t($k['uebertrag']), $rest)
            . Ansicht::wert('Genommen oder genehmigt', $t($k['genommen'] + $k['geplant']), $t($k['genommen']) . ' genommen · ' . $t($k['geplant']) . ' geplant')
            . Ansicht::wert('Noch frei', $t($k['frei']), $k['beantragt'] > 0 ? $t($k['beantragt']) . ' beantragt (schon abgezogen)' : 'von ' . $t($k['gesamt']) . ' Tagen') . '</div>';
    }

    // ---- Monatsplan -------------------------------------------------------------------------------------------------------------

    /**
     * Karte mit dem Monatsplan des Teams. $q = Adresse, in der geblättert wird; $mark = ein Antrag, dessen Tage und Zeile hervorgehoben sind
     * (Anträge der Praxisleitung: „passt das noch?“).
     */
    private static function planKarte(?array $ich, string $monat, array $q = [], ?array $mark = null, string $zeit = 'monat', string $ab = '', string $tag = ''): string {
        $heute = Urlaub::heute();
        if ($zeit === 'woche') {
            $von = Zeiten::montag($ab !== '' ? $ab : $heute);
            $bis = Zeiten::plus($von, 6);
            $titel = 'Woche vom ' . self::dm($von) . ' bis ' . self::dm($bis);
            [$vor, $nach, $jetzt] = [['woche' => Zeiten::plus($von, -7)], ['woche' => Zeiten::plus($von, 7)], $von === Zeiten::montag($heute)];
            $worte = ['Woche davor', 'Woche danach'];
        } elseif ($zeit === 'jahr') {
            $j = (int)$ab;
            [$von, $bis, $titel] = [$j . '-01-01', $j . '-12-31', 'Jahr ' . $j];
            [$vor, $nach, $jetzt] = [['jahr' => $j - 1], ['jahr' => $j + 1], $j === (int)substr($heute, 0, 4)];
            $worte = ['Jahr davor', 'Jahr danach'];
        } else {
            $zeit = 'monat';
            $von = $monat . '-01';
            $bis = date('Y-m-t', strtotime($von . ' 12:00:00'));
            $titel = Zeiten::monatText($monat);
            [$vor, $nach, $jetzt] = [['monat' => date('Y-m', strtotime($von . ' 12:00:00 -1 month'))], ['monat' => date('Y-m', strtotime($von . ' 12:00:00 +1 month'))], $monat === substr($heute, 0, 7)];
            $worte = ['Monat davor', 'Monat danach'];
        }
        $team = Personal::liste(true, $heute);
        $bel = Urlaub::belegung($von, $bis);
        $pt = Urlaub::praxistage();
        $mind = Urlaub::mindest();
        $zq = $zeit === 'monat' ? [] : ['zeit' => $zeit];
        $anker = $mark ? '#pe-ueb' : '';
        $mitte = $heute >= $von && $heute <= $bis ? $heute : $von;   // beim Umschalten bleibt der Blick auf demselben Zeitraum
        $o = '<section class="card" id="pe-plan"><div class="pe-plan-kopf"><h2>Team: ' . self::h($titel) . '</h2><span class="pe-fuell"></span>';
        if (!$mark) {
            $o .= '<span class="zeitwahl" role="group" aria-label="Zeitraum">';
            foreach (['woche' => ['Woche', ['zeit' => 'woche', 'woche' => Zeiten::montag($mitte)]], 'monat' => ['Monat', ['monat' => substr($mitte, 0, 7)]], 'jahr' => ['Jahr', ['zeit' => 'jahr', 'jahr' => (int)substr($mitte, 0, 4)]]] as $k => [$wort, $ziel]) {
                $o .= '<a class="' . ($k === $zeit ? 'on' : '') . '"' . ($k === $zeit ? ' aria-current="true"' : '') . ' href="' . self::h(self::u($ziel)) . '">' . $wort . '</a>';
            }
            $o .= '</span>';
        }
        $o .= '<a class="ib" href="' . self::h(self::u($q + $zq + $vor) . $anker) . '" title="' . $worte[0] . '" aria-label="' . $worte[0] . '">' . Ansicht::ico('zurueck') . '</a>'
            . (!$mark && !$jetzt ? '<a class="button secondary" href="' . self::h(self::u($zq)) . '">Heute</a>' : '')
            . '<a class="ib" href="' . self::h(self::u($q + $zq + $nach) . $anker) . '" title="' . $worte[1] . '" aria-label="' . $worte[1] . '">' . Ansicht::ico('weiter') . '</a>'
            . ($mark ? '' : '<a class="ib haupt" href="' . self::h(self::u(['neu' => 1, 'monat' => substr($mitte, 0, 7)])) . '" title="' . ($ich ? 'Urlaub oder FZA beantragen' : 'Abwesenheit eintragen') . '" aria-label="' . ($ich ? 'Urlaub oder FZA beantragen' : 'Abwesenheit eintragen') . '">' . Ansicht::ico('plus') . '</a>') . '</div>';
        if (!$team) return $o . Ansicht::ohneAkten() . '</section>';
        if ($zeit === 'jahr') return $o . self::teamJahr($ich, $team, $bel, $pt, $mind, (int)$ab, $tag) . '</section>';
        $tage = [];
        for ($d = $von; $d <= $bis; $d = Zeiten::plus($d, 1)) $tage[] = $d;
        $o .= '<div class="pe-breit"><table class="pe-plan' . ($zeit === 'monat' ? '' : ' pe-plan-' . $zeit) . '"><thead><tr><th class="n" scope="col">Name</th>';
        foreach ($tage as $d) {
            $we = (int)date('N', strtotime($d . ' 12:00:00')) > 5;
            $o .= '<th scope="col" class="' . ($we ? 'we' : '') . ($d === $heute ? ' heute' : '') . (isset($pt['vertreten'][$d]) ? ' vt' : '') . '"' . (isset($pt['vertreten'][$d]) ? ' title="' . self::h('Wir vertreten: ' . $pt['vertreten'][$d]) . '"' : '') . '><span>' . Zeiten::wochentag($d) . '</span>' . ($zeit === 'woche' ? self::h(substr(self::dm($d), 0, 6)) : (int)substr($d, 8, 2)) . '</th>';
        }
        $o .= '</tr></thead><tbody>';
        foreach ($team as $m) {
            $eigen = $ich && $m['id'] === $ich['id'];
            $gemeint = $mark && (int)$mark['mitarbeiter'] === (int)$m['id'];
            $o .= '<tr' . ($eigen || $gemeint ? ' class="' . trim(($eigen ? 'ich' : '') . ($gemeint ? ' markzeile' : '')) . '"' : '') . '><th class="n" scope="row">' . (self::darf() ? '<a href="' . self::h(self::u(['ansicht' => 'jahr', 'ma' => $m['id']])) . '">' . self::h($m['name']) . '</a>' : self::h($m['name'])) . '</th>';
            foreach ($tage as $d) {
                $a = $bel[$m['id']][$d] ?? null;
                if (isset($pt['feiertag'][$d])) { $kl = 'ft'; $text = $pt['feiertag'][$d] !== '' ? $pt['feiertag'][$d] : 'Feiertag'; }
                elseif (!Urlaub::arbeitstag($m, $d)) { $kl = 'we'; $text = ''; }
                elseif ($a) [$kl, $text] = self::sicht($a, (bool)$eigen);
                elseif (isset($pt['zu'][$d])) { $kl = 'zu'; $text = 'Praxis geschlossen'; }
                elseif (isset($pt['vertreten'][$d])) { $kl = 'vt'; $text = 'Wir vertreten: ' . $pt['vertreten'][$d]; }
                else { $kl = ''; $text = ''; }
                if ($gemeint && $d >= $mark['von'] && $d <= $mark['bis']) { $kl = trim($kl . ' pe-dieser'); $text = trim($text . ' · dieser Antrag', ' ·'); }
                $tip = $text;
                $o .= '<td' . ($kl !== '' ? ' class="' . $kl . '"' : '') . ($tip !== '' ? ' title="' . self::h($tip) . '">' . ($zeit === 'woche' ? self::h($text) : '<span class="sr-only">' . self::h($tip) . '</span>') : '>') . '</td>';
            }
            $o .= '</tr>';
        }
        // Praktikanten der Lehrpraxis: nur auf Wunsch (Haken, je Browser gemerkt), zählen nie zur Besetzung, stempeln nicht.
        $prakt = self::praktikanten();
        if ($prakt) {
            foreach (Lehrpraxis::imPlan($von, $bis) as $p) {
                $o .= '<tr class="pe-prakt"><th class="n" scope="row">' . self::h($p['name']) . ' <small>(' . self::h(Lehrpraxis::KURZ[$p['art']] ?? 'Praktikum') . ')</small></th>';
                foreach ($tage as $d) {
                    $drin = false;
                    foreach ($p['zeiten'] as [$zv, $zb]) if ($zv <= $d && $d <= $zb) $drin = true;
                    $we = (int)date('N', strtotime($d . ' 12:00:00')) > 5 || isset($pt['feiertag'][$d]);
                    $kl = $we ? 'we' : ($drin ? 'pr' : (isset($pt['zu'][$d]) ? 'zu' : ''));
                    $text = $drin && !$we ? (Lehrpraxis::ARTEN[$p['art']] ?? 'Praktikum') : '';
                    $o .= '<td' . ($kl !== '' ? ' class="' . $kl . '"' : '') . ($text !== '' ? ' title="' . self::h($text) . '">' . ($zeit === 'woche' ? self::h($text) : '<span class="sr-only">' . self::h($text) . '</span>') : '>') . '</td>';
                }
                $o .= '</tr>';
            }
        }
        $o .= '<tr class="da"><th class="n" scope="row">anwesend</th>';
        foreach ($tage as $d) {
            $b = Urlaub::besetzung($team, $d, $bel);
            $zu = isset($pt['zu'][$d]) || isset($pt['feiertag'][$d]) || $b['soll'] === 0;
            $k = $zu ? [] : Urlaub::knapp($b, $mind);
            $o .= '<td class="' . ($zu ? 'we' : ($k ? 'knapp' : '')) . '"' . ($k ? ' title="' . self::h('Mindestbesetzung: ' . Urlaub::knappText($k)) . '"' : '') . '>' . ($zu ? '' : $b['da']) . '</td>';
        }
        $o .= '</tr>';
        $o .= '</tbody></table></div>';
        if (!$mark && Ansicht::$r['akte']) {
            $o .= '<p class="pe-praktwahl"><a href="' . self::h(self::u($q + $zq + ($zeit === 'woche' ? ['woche' => $von] : ['monat' => $monat]) + ['prakt' => $prakt ? 0 : 1])) . '">'
                . ($prakt ? 'Praktikanten ausblenden' : 'Praktikanten der Lehrpraxis zeigen') . '</a>' . ($prakt ? ' <span class="pe-legende"><span><i class="pr"></i>Praktikum (zählt nicht zur Besetzung)</span></span>' : '') . '</p>';
        }
        return $o . self::legende(false, (bool)$mark)
            . ($mind ? '<p class="muted pe-klein">Rote Zahl: Mindestbesetzung unterschritten (verlangt: ' . self::h(Urlaub::mindestText()) . '). Der Hinweis am Feld nennt, wo es fehlt.</p>' : '') . '</section>';
    }

    /**
     * Jahr des ganzen Teams als Kalender (wie „Mein Jahr“): je abwesender Person ein Strich in der Farbe der Art.
     * Ein Klick auf einen Tag (?tag=) zeigt darunter, wer fehlt.
     */
    /** „MFA mindestens 2, insgesamt mindestens 4“ – welche Grenzen ein Antrag unterschreitet. */
    private static function unterGruppen(array $unter): string {
        $g = [];
        foreach ($unter as $u) foreach ($u['knapp'] as $k) $g[$k['art']] = ($k['art'] === '' ? 'insgesamt' : Personal::ARTEN[$k['art']]) . ' mindestens ' . $k['mind'];
        return implode(', ', $g);
    }

    private static function teamJahr(?array $ich, array $team, array $bel, array $pt, array $mind, int $jahr, string $tag): string {
        $heute = Urlaub::heute();
        if (!preg_match('/^' . $jahr . '-[0-9]{2}-[0-9]{2}$/D', $tag)) $tag = '';
        $karte = '';
        $o = '<div class="pe-jahr pe-teamjahr">';
        for ($mo = 1; $mo <= 12; $mo++) {
            $erster = sprintf('%04d-%02d-01', $jahr, $mo);
            $o .= '<div class="pe-monat"><h3><a href="' . self::h(self::u(['monat' => substr($erster, 0, 7)])) . '" title="Diesen Monat groß zeigen">' . self::h(Zeiten::MONATE[$mo]) . '</a></h3><div class="pe-tage">'
                . str_repeat('<span></span>', (int)date('N', strtotime($erster . ' 12:00:00')) - 1);
            $ende = date('Y-m-t', strtotime($erster . ' 12:00:00'));
            for ($d = $erster; $d <= $ende; $d = Zeiten::plus($d, 1)) {
                $nr = (int)substr($d, 8, 2);
                $ft = isset($pt['feiertag'][$d]);
                $weg = [];
                $soll = 0;
                foreach ($team as $m) {
                    if ($ft || !Urlaub::arbeitstag($m, $d)) continue;
                    $soll++;
                    $a = $bel[$m['id']][$d] ?? null;
                    if ($a) $weg[] = [$m, $a, self::sicht($a, $ich && $m['id'] === $ich['id'])];
                }
                if ($ft) { $kl = 'ft'; $text = $pt['feiertag'][$d] !== '' ? $pt['feiertag'][$d] : 'Feiertag'; }
                elseif ($soll === 0) { $kl = 'we'; $text = ''; }
                elseif (isset($pt['zu'][$d])) { $kl = 'zu'; $text = 'Praxis geschlossen'; }
                else { $kl = ''; $text = ''; }
                $ganz = count(array_filter($weg, fn($w) => $w[1]['halb'] === ''));
                $k = $weg && $mind && !isset($pt['zu'][$d]) ? Urlaub::knapp(Urlaub::besetzung($team, $d, $bel), $mind) : [];
                if ($k) $kl .= ' eng';
                if ($d === $heute) $kl .= ' heute';
                if ($d === $tag) $kl .= ' gewaehlt';
                if (!$weg) { $o .= '<span' . (trim($kl) !== '' ? ' class="' . trim($kl) . '"' : '') . ($text !== '' ? ' title="' . self::h($text) . '"' : '') . '>' . $nr . '</span>'; }
                else {
                    $str = '';
                    foreach (array_slice($weg, 0, self::STRICHE) as $i => $w) $str .= '<i class="' . ($i === self::STRICHE - 1 && count($weg) > self::STRICHE ? 'mehr' : self::h(explode(' ', $w[2][0])[0])) . '"></i>';
                    $o .= '<a class="' . trim($kl) . '" href="' . self::h(self::u(['zeit' => 'jahr', 'jahr' => $jahr, 'tag' => $d]) . '#pe-tagkarte') . '" title="' . self::h(trim($text . ' · ' . count($weg) . ' abwesend' . ($k ? ' · Mindestbesetzung: ' . Urlaub::knappText($k) : ''), ' ·')) . '">' . $nr . '<span class="pe-str">' . $str . '</span></a>';
                }
                if ($d === $tag) {
                    $karte = '<div class="pe-tagkarte" id="pe-tagkarte"><strong>' . self::h(Zeiten::wochentag($d) . ' ' . self::dm($d)) . '</strong>' . ($text !== '' ? ' · ' . self::h($text) : '');
                    foreach ($weg as $w) $karte .= ' · ' . self::h($w[0]['name']) . ': ' . self::h($w[2][1]);
                    $karte .= ($weg ? '' : ' · niemand abwesend') . ($soll > 0 ? ' · anwesend ' . ($soll - $ganz) . ' von ' . $soll : '') . ($k ? ' · <strong class="pe-minus">Mindestbesetzung: ' . self::h(Urlaub::knappText($k)) . '</strong>' : '') . ' <a href="' . self::h(self::u(['monat' => substr($d, 0, 7)])) . '">Monat zeigen</a></div>';
                }
            }
            $o .= '</div></div>';
        }
        return $o . '</div>' . $karte . self::legende(false)
            . '<p class="muted pe-klein">Jeder Strich ist eine abwesende Person, die Farbe zeigt die Art' . ($mind ? '; roter Punkt: Mindestbesetzung unterschritten' : '') . '. Ein Klick auf den Tag zeigt, wer fehlt.</p>';
    }

    private static function plan(?array $ich, array $get): string {
        $zeit = in_array($get['zeit'] ?? '', ['woche', 'jahr'], true) ? $get['zeit'] : 'monat';
        $heute = Urlaub::heute();
        $ab = '';
        if ($zeit === 'woche') $ab = is_string($get['woche'] ?? null) && preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D', $get['woche']) && strtotime($get['woche'] . ' 12:00:00') !== false ? $get['woche'] : $heute;
        if ($zeit === 'jahr') $ab = (string)max(2020, min(2099, (int)($get['jahr'] ?? 0) ?: (int)substr($heute, 0, 4)));
        $monat = $zeit === 'woche' ? substr($ab, 0, 7) : ($zeit === 'jahr' ? ($ab === substr($heute, 0, 4) ? substr($heute, 0, 7) : $ab . '-01') : Zeiten::monat($get['monat'] ?? null));
        $o = ($ich ? self::kacheln($ich, (int)substr($monat, 0, 4)) : '') . self::planKarte($ich, $monat, [], null, $zeit, $ab, is_string($get['tag'] ?? null) ? $get['tag'] : '');
        $o .= '<div class="pe-zwei-gleich">';
        if (self::darf()) $o .= '<section class="card"><h2>Offene Anträge</h2>' . self::offeneKarten(self::u(['monat' => $monat])) . '</section>';
        if ($ich) $o .= '<section class="card"><h2>Meine Urlaube und Abwesenheiten</h2>' . self::eigeneListe($ich, self::u(['monat' => $monat])) . '</section>';
        return $o . '</div>';
    }

    /** Nach dem Genehmigen oder Eintragen: welche Dienste damit weggefallen sind, der Weg zu den Lücken und „Rückgängig“. */
    public static function wegMeldung(int $id, string $route): string {
        $a = Urlaub::eintrag($id);
        $weg = Dienst::weggefallen($id);
        if (!$a || $a['status'] !== 'genehmigt' || !$weg) return '';
        $m = Personal::mitarbeiter((int)$a['mitarbeiter']);
        $n = count($weg['dienste']);
        $montag = Zeiten::montag((string)$weg['dienste'][0]['datum']);
        return '<div class="notice pe-wegmeldung" role="status"' . ($route === '/dienstplan' ? ' data-dp-rueck' : '') . '><p><strong>' . (($weg['antrag'] ?? false) ? 'Genehmigt.' : 'Eingetragen.') . '</strong> ' . ($n === 1 ? 'Ein Dienst' : $n . ' Dienste') . ' von ' . self::h((string)($m['name'] ?? ''))
            . ($n === 1 ? ' ist' : ' sind') . ' damit weggefallen: ' . self::h(Dienst::kurzListe($weg['dienste'])) . '.</p><div class="pe-zeile">'
            . (Ansicht::$r['dienstplan'] && $route !== '/dienstplan' ? '<a class="button secondary mit-icon" href="' . self::h(Ansicht::u('/dienstplan', ['woche' => $montag, 'ausfall' => $id]) . '#dp-tag') . '">' . Ansicht::ico('kalender') . 'Lücken im Dienstplan füllen</a>' : '')
            . Ansicht::form('urlaub-ruecknahme', ['id' => $id], 'inline', Ansicht::u($route, $route === '/dienstplan' ? ['woche' => $montag] : [])) . '<button class="button secondary mit-icon" type="submit" title="' . (($weg['antrag'] ?? false) ? 'Der Antrag ist wieder offen, die Dienste stehen wieder im Plan' : 'Der Eintrag wird gestrichen, die Dienste stehen wieder im Plan') . '">'
            . Ansicht::ico('rueckgaengig') . 'Rückgängig</button></form></div></div>';
    }

    /** Karten der offenen Anträge mit Besetzung im Zeitraum und den Knöpfen Genehmigen und Ablehnen. */
    private static function offeneKarten(string $hier, int $gewaehlt = -1): string {
        $offen = Urlaub::offene();
        if (!$offen) return '<p class="muted leerstand">Kein Antrag offen.</p>';
        $team = Personal::liste(true, Urlaub::heute());
        $namen = array_column($team, 'name', 'id');
        $mind = Urlaub::mindest();
        $o = '';
        foreach ($offen as $a) {
            $m = Personal::mitarbeiter((int)$a['mitarbeiter'], Urlaub::heute());
            if (!$m) continue;
            $bel = Urlaub::belegung((string)$a['von'], (string)$a['bis']);
            $weg = [];
            $min = null;
            for ($d = (string)$a['von'], $i = 0; $d <= $a['bis'] && $i < 370; $d = Zeiten::plus($d, 1), $i++) {
                if (!Urlaub::arbeitstag($m, $d) || isset(Urlaub::praxistage()['zu'][$d])) continue;   // an Schließtagen fehlt niemand
                $b = Urlaub::besetzung($team, $d, $bel);
                foreach ($b['weg'] as $id) if ($id !== $m['id']) $weg[$id] = $namen[$id] ?? '';
                if ($min === null || $b['da'] < $min[0]) $min = [$b['da'], $b['soll']];
            }
            $tage = Urlaub::tageVon($m, $a);
            $dienste = $a['halb'] === '' ? Dienst::betroffen((int)$m['id'], (string)$a['von'], (string)$a['bis']) : [];
            $fehlt = Urlaub::fehlt($m, $a);
            $unter = Urlaub::unterbesetzt($m, (string)$a['von'], (string)$a['bis'], $team);
            $sperre = in_array($a['art'], ['urlaub', 'ausgleich'], true) ? Urlaub::sperreFuer($m, (string)$a['von'], (string)$a['bis']) : null;
            $knapp = $unter || $fehlt > 0 || $sperre;
            $frage = array_filter([$fehlt > 0 ? 'Es fehlen ' . Urlaub::tageText($fehlt) . '.' : '', $unter ? 'Mindestbesetzung unterschritten.' : '', $sperre ? 'Urlaubssperre.' : '']);
            $frageText = $knapp ? 'Trotzdem genehmigen?' : '';
            $o .= '<div class="pe-antrag' . ($knapp ? ' knapp' : '') . ((int)$a['id'] === $gewaehlt ? ' gewaehlt' : '') . '"><p><strong>' . self::h($m['name']) . '</strong> · ' . self::h(Urlaub::ARTEN[$a['art']]) . ' ' . self::h(Urlaub::spanne((string)$a['von'], (string)$a['bis']))
                . ($a['halb'] !== '' ? ' (' . self::h(Urlaub::HALB[$a['halb']]) . ')' : '') . ' · ' . self::h(Urlaub::tageText($tage)) . '</p>'
                . ($a['notiz'] !== '' ? '<p class="pe-klein">„' . self::h((string)$a['notiz']) . '“</p>' : '')
                . '<p class="muted pe-klein">' . ($min === null ? 'Die Praxis ist an diesen Tagen geschlossen' : ($weg ? 'gleichzeitig weg: ' . self::h(implode(', ', $weg)) : 'sonst niemand weg')) . ($min ? ' · anwesend mindestens ' . $min[0] . ' von ' . $min[1] : '')
                . ($a['art'] === 'urlaub' ? ' · danach frei: ' . self::h(Personal::komma(Urlaub::konto($m, (int)substr((string)$a['von'], 0, 4))['frei'], 1)) . ' Tage' : '') . '</p>'
                . ($dienste ? '<p class="pe-klein pe-dienstweg">' . Ansicht::ico('kalender') . ' <span><strong>Ist in dieser Zeit eingeteilt:</strong> ' . self::h(Dienst::kurzListe($dienste)) . '. Mit der Genehmigung ' . (count($dienste) === 1 ? 'fällt dieser Dienst' : 'fallen diese ' . count($dienste) . ' Dienste') . ' weg.</span></p>' : '')
                . ($fehlt > 0 ? '<p class="pe-klein pe-minus"><strong>Die Urlaubstage reichen nicht: Es fehlen ' . self::h(Urlaub::tageText($fehlt)) . '.</strong> Genehmigen bleibt möglich; das Minus geht ins nächste Jahr.</p>' : '')
                . ($unter ? '<p class="pe-klein pe-minus"><strong>Mindestbesetzung unterschritten</strong> (' . self::h(self::unterGruppen($unter)) . ') an ' . (count($unter) === 1 ? 'einem Tag' : count($unter) . ' Tagen') . ': ' . self::h(rtrim(Urlaub::tageKurz(array_column($unter, 'tag')), '.'))
                    . '. Genehmigen bleibt möglich.</p>' : '')
                . ($sperre ? '<p class="pe-klein pe-minus"><strong>Urlaubssperre</strong> ' . self::h(Urlaub::spanne((string)$sperre['von'], (string)$sperre['bis']) . ($sperre['grund'] !== '' ? ' (' . $sperre['grund'] . ')' : '')) . '. Der Antrag wurde vorher gestellt.</p>' : '')
                // Zwei Formulare: Enter im Grundfeld darf nie genehmigen
                . '<div class="pe-antrag-form"><a class="ib" href="' . self::h(self::u(['ansicht' => 'antraege', 'a' => (int)$a['id']]) . '#pe-ueb') . '" title="Im Plan zeigen" aria-label="Im Plan zeigen"' . ((int)$a['id'] === $gewaehlt ? ' aria-current="true"' : '') . '>' . Ansicht::ico('kalender') . '</a>'
                . Ansicht::form('urlaub-entscheiden', ['id' => (int)$a['id'], 'ja' => 1], 'inline', $hier) . '<button class="button ' . ((int)$a['id'] === $gewaehlt ? 'primary' : 'secondary') . ' mit-icon" type="submit"' . ($frageText !== '' ? ' data-frage="' . $frageText . '" title="' . self::h(implode(' ', $frage)) . '"' : '') . '>' . Ansicht::ico('haken') . 'Genehmigen</button></form>'
                . '<details class="pe-nein"><summary class="button secondary">Ablehnen</summary>' . Ansicht::form('urlaub-entscheiden', ['id' => (int)$a['id'], 'ja' => 0], 'pe-zeile', $hier) . '<input type="text" name="antwort" maxlength="200" placeholder="Grund für ' . self::h((string)($m['vorname'] ?? '') !== '' ? (string)$m['vorname'] : $m['name']) . ' (freiwillig)" aria-label="Antwort an ' . self::h($m['name']) . '">'
                . '<button class="secondary" type="submit">Ablehnen</button></form></details></div></div>';
        }
        return $o;
    }

    /** Einträge einer Person (ohne Jahr: ab Jahresbeginn bis ins übernächste Jahr); offene lassen sich zurückziehen, mit $streichen streicht die Praxisleitung. */
    private static function eigeneListe(array $m, string $hier, ?int $jahr = null, bool $streichen = false): string {
        $bis = $jahr ?? (int)substr(Urlaub::heute(), 0, 4) + 2;   // im Monatsplan auch schon Beantragtes der nächsten Jahre
        $jahr ??= (int)substr(Urlaub::heute(), 0, 4);
        $l = Urlaub::liste($m['id'], "$jahr-01-01", $bis . '-12-31', ['beantragt', 'genehmigt', 'abgelehnt']);
        if (!$l) return '<p class="muted leerstand">Noch nichts eingetragen.</p>';
        $o = '<div class="pe-breit"><table><tr><th>Zeitraum</th><th>Art</th><th class="pe-zahl">Tage</th><th>Stand</th><th></th></tr>';
        foreach ($l as $a) {
            $t = Urlaub::tageVon($m, $a);   // Urlaub ohne die Tage, an denen die Person krank eingetragen ist
            $o .= '<tr><td>' . self::h(Urlaub::spanne((string)$a['von'], (string)$a['bis'])) . ($a['halb'] !== '' ? ' <small class="muted">' . ($a['halb'] === 'vm' ? 'vormittags' : 'nachmittags') . '</small>' : '') . '</td><td>' . self::h(Urlaub::ARTEN[$a['art']]) . (($a['praxis'] ?? '') !== '' ? ' <small class="muted">Praxisurlaub</small>' : '')
                . '</td><td class="pe-zahl">' . self::h(Personal::komma($t, 1)) . '</td><td>' . self::status($a) . ($a['antwort'] !== '' ? ' <small class="muted">' . self::h((string)$a['antwort']) . '</small>' : '') . '</td><td class="pe-zahl">'
                . '<a class="ib" href="' . self::h(self::u(['ansicht' => 'jahr', 'ma' => (int)$m['id'], 'a' => (int)$a['id']]) . '#pe-ueb') . '" title="Im Jahr zeigen" aria-label="Im Jahr zeigen">' . Ansicht::ico('kalender') . '</a>';
            if ($streichen) $o .= Ansicht::form('urlaub-loeschen', ['id' => (int)$a['id']], 'inline', $hier) . Ansicht::muell('Streichen', 'Eintrag streichen?') . '</form>';
            elseif ($a['status'] === 'beantragt') $o .= Ansicht::form('urlaub-zurueck', ['id' => (int)$a['id']], 'inline', $hier) . Ansicht::muell('Antrag zurückziehen', 'Antrag zurückziehen?') . '</form>';
            $o .= '</td></tr>';
        }
        return $o . '</table></div>';
    }

    // ---- Antrag / Eintragen -----------------------------------------------------------------------------------------------------

    private static function formular(?array $ich, ?array $wen, array $get, bool $leitung): string {
        $heute = Urlaub::heute();
        $datum = static fn(mixed $w): string => is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w) ? $w : '';
        $von = $datum($get['von'] ?? '');
        $zurueck = self::u(array_filter(['ansicht' => in_array($get['ansicht'] ?? '', ['jahr', 'antraege'], true) ? $get['ansicht'] : '', 'monat' => is_string($get['monat'] ?? null) ? $get['monat'] : '']));
        $arten = $leitung ? Urlaub::ARTEN : array_intersect_key(Urlaub::ARTEN, array_flip(Urlaub::SELBST));
        $o = '<section class="card"><h2>' . ($leitung ? 'Abwesenheit eintragen oder beantragen' : 'Urlaub oder Freizeitausgleich beantragen') . '</h2>';
        if ($leitung) $o .= '<p class="muted">Was Sie hier eintragen, gilt sofort als genehmigt. Bei „Krank“ und „Mutterschutz / Beschäftigungsverbot“ wird kein Grund gespeichert; andere sehen im Plan nur „abwesend“.</p>';
        elseif ($ich) $o .= '<p class="muted">Frei in ' . substr($heute, 0, 4) . ': <strong>' . self::h(Personal::komma(Urlaub::konto($ich, (int)substr($heute, 0, 4))['frei'], 1)) . ' Tage</strong>. Die Praxisleitung entscheidet über den Antrag; Sie sehen das Ergebnis hier und auf der Startseite.</p>';
        $sp = array_values(array_filter(Urlaub::sperren(), static function (array $s) use ($leitung, $ich): bool { return $leitung || !$ich || $s['fuer'] === '' || $s['fuer'] === (string)$ich['art']; }));
        if ($sp) {
            $o .= '<p class="pe-klein" id="pe-sperren"><strong>Urlaubssperre:</strong> ' . implode('; ', array_map(static fn(array $s): string => self::h(Urlaub::spanne($s['von'], $s['bis']) . ($s['grund'] !== '' ? ' (' . $s['grund'] . ')' : '')
                . ($leitung && $s['fuer'] !== '' ? ' – nur ' . Personal::ARTEN[$s['fuer']] : '')), array_slice($sp, 0, 6))) . '. '
                . ($leitung ? 'Sie können trotzdem eintragen.' : 'In dieser Zeit lässt sich kein Urlaub und kein Freizeitausgleich beantragen.') . '</p>';
        }
        $o .= Ansicht::form('urlaub-antrag', [], 'pe-form', $zurueck) . '<div class="pe-felder">';
        if ($leitung) {
            $namen = [];
            foreach (Personal::liste(true, $heute) as $m) $namen[$m['id']] = $m['name'];
            $o .= Ansicht::wahl('Für', 'ma', ['' => 'Bitte wählen …'] + $namen, isset($get['ma']) ? (string)($wen['id'] ?? '') : '', ' required');
        }
        $o .= Ansicht::wahl('Art', 'art', $arten, isset($arten[$get['art'] ?? '']) ? (string)$get['art'] : 'urlaub', ' data-pe-art data-heute="' . $heute . '"') . Ansicht::feld('Erster Tag', 'von', $von, 'date', ' required data-pe-von' . ($leitung ? '' : ' min="' . $heute . '"'))
            . Ansicht::feld('Letzter Tag', 'bis', $datum($get['bis'] ?? '') ?: $von, 'date', ' data-pe-bis' . ($leitung ? '' : ' min="' . $heute . '"'))
            . Ansicht::wahl('Halber Tag ' . Ansicht::hilfe('Nur für einen einzelnen Tag: zählt als halber Urlaubstag.'), 'halb', Urlaub::HALB, '')
            . Ansicht::feld('Notiz (freiwillig)', 'notiz', '', 'text', ' maxlength="200" data-pe-ohne-krank')
            . ($leitung ? Ansicht::wahl('Bei „Krank“: Bescheinigung ' . Ansicht::hilfe('Vermerk, ob die Arbeitsunfähigkeitsbescheinigung vorliegt (elektronisch bei der Krankenkasse abgerufen oder auf Papier). Es wird nie eine Diagnose gespeichert. Fehlt der Vermerk ab dem vierten Kalendertag, erinnert Praxisherz unter Team → Zeiten.'), 'au', Urlaub::AU, '', ' data-pe-nur-krank') : '')
            . '</div>' . self::zeitraum($heute, $leitung, $leitung ? null : $ich)
            . '<p class="actions"><button class="primary">' . ($leitung ? 'Eintragen' : 'Antrag stellen') . '</button> <a class="button secondary" href="' . self::h($zurueck) . '">Abbrechen</a></p></form></section>';
        return $o;
    }

    /**
     * Kalender unter dem Antrag: Das Skript zeichnet die Monate, der erste Klick setzt den ersten, der zweite den letzten Tag, der Zeitraum
     * dazwischen ist markiert. Ohne Skript bleibt der Kasten verborgen, die beiden Datumsfelder genügen.
     */
    private static function zeitraum(string $heute, bool $leitung, ?array $m = null): string {
        $pt = Urlaub::praxistage();
        $ab = $leitung ? Zeiten::plus($heute, -400) : $heute;
        $nah = static fn(array $tage): array => array_filter($tage, static fn(string $d): bool => $d >= $ab && $d <= Zeiten::plus($heute, 800), ARRAY_FILTER_USE_KEY);
        $daten = ['feiertag' => $nah($pt['feiertag']), 'zu' => array_keys($nah($pt['zu'])), 'sperre' => $m ? array_keys(Urlaub::sperrtage($m, $ab, Zeiten::plus($heute, 800))) : []];
        return '<div class="pe-zr" data-pe-zeitraum data-heute="' . $heute . '"' . ($leitung ? '' : ' data-min="' . $heute . '"') . ' hidden>'
            . '<script type="application/json">' . json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script></div>';
    }

    // ---- Mein Jahr --------------------------------------------------------------------------------------------------------------

    private static function jahr(array $m, array $get, bool $fremd): string {
        $heute = Urlaub::heute();
        // ?a=<id>: ein Eintrag dieser Person (Link aus „Mein Überblick“ der Startseite) – seine Tage sind im Jahr hervorgehoben.
        $mark = isset($get['a']) && is_string($get['a']) && ctype_digit($get['a']) ? Urlaub::eintrag((int)$get['a']) : null;
        if ($mark && (int)$mark['mitarbeiter'] !== (int)$m['id']) $mark = null;
        $jahr = isset($get['jahr']) && is_string($get['jahr']) && preg_match('/^20[0-9]{2}$/D', $get['jahr']) ? (int)$get['jahr'] : (int)substr($mark ? (string)$mark['von'] : $heute, 0, 4);
        $q = ['ansicht' => 'jahr', 'ma' => $fremd ? $m['id'] : 0];
        $o = self::kacheln($m, $jahr);
        if ($mark) {
            $was = (($mark['praxis'] ?? '') !== '' ? 'Praxisurlaub' : Urlaub::ARTEN[$mark['art']] ?? 'Abwesenheit') . ' ' . Urlaub::spanne((string)$mark['von'], (string)$mark['bis']);
            $o .= '<div id="pe-ueb" class="pe-ueb"><div class="pe-plan-kopf"><h2>' . self::h($was) . ' ' . Ansicht::tag(Urlaub::STATUS[$mark['status']] ?? (string)$mark['status'], $mark['status'] === 'genehmigt' ? 'ok' : ($mark['status'] === 'beantragt' ? 'warn' : 'err')) . '</h2><span class="pe-fuell"></span>'
                . '<a class="button secondary mit-icon" href="' . self::h(self::u(['monat' => substr((string)$mark['von'], 0, 7)])) . '">' . Ansicht::ico('kalender') . 'Im Urlaubsplan des Teams</a>'
                . '<a class="button secondary" href="' . self::h(self::u(['ansicht' => 'jahr', 'ma' => $fremd ? $m['id'] : 0])) . '">Markierung aufheben</a></div>'
                . self::jahrKarte($m, $jahr, $q + ['a' => (int)$mark['id']], $fremd, $mark, 'dieser Eintrag') . '</div>';
        } else $o .= self::jahrKarte($m, $jahr, $q, $fremd);
        $hier = self::u($q + ['jahr' => $jahr]);
        if (($kl = self::kenntnisListe((int)$m['id'])) !== '') $o .= '<section class="card">' . $kl . '</section>';
        $o .= '<div class="pe-zwei-gleich"><section class="card"><h2>Einträge ' . $jahr . '</h2>' . self::eigeneListe($m, $hier, $jahr, self::darf()) . '</section>';
        if (self::darf()) {
            $k = Urlaub::konto($m, $jahr);
            $o .= '<section class="card"><h2>Urlaubskonto ' . $jahr . ' anpassen</h2>' . Ansicht::form('urlaub-jahr', ['ma' => $m['id'], 'jahr' => $jahr], 'pe-form', $hier) . '<div class="pe-felder">'
                . Ansicht::feld('Rest aus dem Vorjahr in Tagen ' . Ansicht::hilfe('Leer = automatisch aus dem Vorjahr übernehmen. Tragen Sie hier den Rest ein, wenn das Vorjahr noch nicht in Praxisherz geführt wurde. Mit Minus, wenn im Vorjahr mehr Urlaub genommen wurde, als zustand.'), 'uebertrag',
                    $k['uebertrag_fest'] ? Personal::komma($k['uebertrag'], 1) : '', 'text', ' maxlength="6" placeholder="' . self::h(Personal::komma($k['uebertrag'], 1)) . ' (automatisch)"')
                . Ansicht::feld('Korrektur in Tagen ' . Ansicht::hilfe('Zusätzliche Tage (z. B. Sonderurlaub) oder mit Minus ein Abzug. Gilt nur für dieses Jahr.'), 'zusatz', $k['zusatz'] != 0.0 ? Personal::komma($k['zusatz'], 1) : '', 'text', ' inputmode="decimal" maxlength="6"')
                . Ansicht::feld('Notiz', 'notiz', $k['notiz'], 'text', ' maxlength="200"') . '</div><p class="actions"><button class="primary">Speichern</button></p></form></section>';
        }
        return $o . '</div>';
    }

    /** Karte mit den zwölf Monaten einer Person; $mark = ein Antrag, dessen Tage hervorgehoben sind. */
    private static function jahrKarte(array $m, int $jahr, array $q, bool $fremd, ?array $mark = null, string $markText = 'dieser Antrag'): string {
        $heute = Urlaub::heute();
        $anker = $mark ? '#pe-ueb' : '';
        $team = Personal::liste(true, $heute);
        $bel = Urlaub::belegung("$jahr-01-01", "$jahr-12-31");
        $pt = Urlaub::praxistage();
        $mind = Urlaub::mindest();
        $gesperrt = Urlaub::sperrtage($m, "$jahr-01-01", "$jahr-12-31");
        $o = '<section class="card"><div class="pe-plan-kopf"><h2>' . ($fremd ? self::h($m['name']) . ' · ' : 'Mein Jahr ') . $jahr . '</h2><span class="pe-fuell"></span>'
            . self::jahrPfeile($q, $jahr, $anker)
            . ($mark ? '</div><div class="pe-jahr">' : '<a class="ib haupt" href="' . self::h(self::u(['neu' => 1, 'ansicht' => 'jahr', 'ma' => $fremd ? $m['id'] : 0])) . '" title="' . ($fremd ? 'Abwesenheit eintragen' : 'Urlaub beantragen') . '" aria-label="' . ($fremd ? 'Abwesenheit eintragen' : 'Urlaub beantragen') . '">' . Ansicht::ico('plus') . '</a></div><div class="pe-jahr">');
        for ($mo = 1; $mo <= 12; $mo++) {
            $erster = sprintf('%04d-%02d-01', $jahr, $mo);
            $o .= '<div class="pe-monat"><h3>' . self::h(explode(' ', Zeiten::monatText(substr($erster, 0, 7)))[0]) . '</h3><div class="pe-tage">' . str_repeat('<span></span>', (int)date('N', strtotime($erster . ' 12:00:00')) - 1);
            $ende = date('Y-m-t', strtotime($erster . ' 12:00:00'));
            for ($d = $erster; $d <= $ende; $d = Zeiten::plus($d, 1)) {
                $a = $bel[$m['id']][$d] ?? null;
                $arbeit = Urlaub::arbeitstag($m, $d);
                $text = '';
                if (isset($pt['feiertag'][$d])) { $kl = 'ft'; $text = $pt['feiertag'][$d] !== '' ? $pt['feiertag'][$d] : 'Feiertag'; }
                elseif ($a && $arbeit) [$kl, $text] = self::sicht($a, true);
                elseif (!$arbeit) $kl = 'we';
                elseif (isset($pt['zu'][$d])) { $kl = 'zu'; $text = 'Praxis geschlossen'; }
                else $kl = '';
                $frei = $arbeit && !$a && !isset($pt['feiertag'][$d]) && $d >= $heute;
                if ($frei && !isset($pt['zu'][$d])) {
                    // Wird es eng, wenn diese Person auch noch fehlt?
                    $b = Urlaub::besetzung($team, $d, $bel);
                    $andere = count(array_filter($b['weg'], fn($id) => $id !== $m['id']));
                    $k = Urlaub::knapp($b, $mind, $m);
                    if ($mind ? (bool)$k : $andere >= 2) { $kl .= ' eng'; $text = trim($text . ' ' . $andere . ' schon weg' . ($k ? ' · ohne diesen Tag: ' . Urlaub::knappText($k) : '')); }
                }
                if ($frei && isset($gesperrt[$d])) {
                    $kl .= ' sp';
                    $text = trim($text . ' Urlaubssperre' . ($gesperrt[$d] !== '' ? ': ' . $gesperrt[$d] : ''));
                    if (!$fremd) $frei = false;   // die Praxisleitung trägt für andere weiter ein
                }
                $tag = (int)substr($d, 8, 2);
                if ($mark && $d >= $mark['von'] && $d <= $mark['bis'] && $arbeit) { $kl .= ' pe-dieser'; $frei = false; }
                $attr = ' class="' . trim($kl . ($d === $heute ? ' heute' : '')) . '"' . ($text !== '' ? ' title="' . self::h($text) . '"' : '');
                $o .= $frei ? '<a' . $attr . ' href="' . self::h(self::u(['neu' => 1, 'ansicht' => 'jahr', 'von' => $d, 'ma' => $fremd ? $m['id'] : 0])) . '">' . $tag . '</a>' : '<span' . $attr . '>' . $tag . '</span>';
            }
            $o .= '</div></div>';
        }
        return $o . '</div>' . self::legende(true, (bool)$mark, (bool)$gesperrt, $markText) . ($mark ? '' : '<p class="muted pe-klein">Einen freien Tag antippen, um ab diesem Tag ' . ($fremd ? 'etwas einzutragen' : 'Urlaub oder Freizeitausgleich zu beantragen') . '. Den letzten Tag wählen Sie danach im Kalender des Antrags.</p>') . '</section>';
    }

    // ---- Stundenkonto -----------------------------------------------------------------------------------------------------------

    private static function konto(array $m, bool $fremd): string {
        $hier = self::u(['ansicht' => 'konto', 'ma' => $fremd ? $m['id'] : 0]);
        if (!Konto::fuer($m)) return '<section class="card"><p class="muted leerstand">' . self::h($m['name']) . ' nimmt nicht an der Zeiterfassung teil; ein Stundenkonto gibt es deshalb nicht.</p></section>';
        $v = Konto::verlauf($m);
        $o = '<div class="pe-werte pe-urlaub-werte">' . Ansicht::wert($fremd ? 'Stundenkonto ' . $m['name'] : 'Mein Stundenkonto', Konto::text($v['stand']) . ' Std.', 'Stand bis gestern · geführt seit ' . Personal::d(Konto::ab())) . '</div>'
            . '<section class="card"><h2>Monate</h2><div class="pe-breit"><table><tr><th>Monat</th><th class="pe-zahl">Soll</th><th class="pe-zahl">Gearbeitet</th><th class="pe-zahl">Saldo</th><th class="pe-zahl">Buchungen</th><th class="pe-zahl">Stand</th></tr>';
        foreach (array_reverse($v['monate']) as $x) {
            $o .= '<tr><td>' . self::h(Zeiten::monatText($x['monat'])) . '</td><td class="pe-zahl">' . Zeiten::hm($x['soll']) . '</td><td class="pe-zahl">' . Zeiten::hm($x['ist']) . '</td><td class="pe-zahl' . ($x['saldo'] < 0 ? ' pe-minus' : '') . '">'
                . Konto::text($x['saldo']) . '</td><td class="pe-zahl">' . ($x['buchungen'] !== 0 ? Konto::text($x['buchungen']) : '') . '</td><td class="pe-zahl' . ($x['stand'] < 0 ? ' pe-minus' : '') . '"><strong>' . Konto::text($x['stand']) . '</strong></td></tr>';
        }
        $o .= '</table></div><p class="muted pe-klein">Soll = Wochenstunden geteilt durch die Arbeitstage laut Vertrag. Feiertage, Urlaub, Krankheit, Fortbildung und Berufsschule senken das Soll; ein Freizeitausgleich (FZA) nicht. Der heutige Tag zählt ab morgen.</p></section>';
        $o .= '<section class="card"><h2>Buchungen</h2>';
        if ($v['buchungen']) {
            $o .= '<div class="pe-breit"><table><tr><th>Datum</th><th>Art</th><th class="pe-zahl">Stunden</th><th>Grund</th><th>von</th><th></th></tr>';
            foreach ($v['buchungen'] as $b) {
                $o .= '<tr><td>' . Personal::d((string)$b['datum']) . '</td><td>' . self::h(Konto::ARTEN[(string)($b['art'] ?? 'korrektur')][0] ?? 'Korrektur') . '</td><td class="pe-zahl">' . Konto::text((int)$b['minuten']) . '</td><td>' . self::h((string)$b['grund']) . '</td><td>' . self::h((string)$b['name']) . '</td><td class="pe-zahl">'
                    . (self::darf() ? Ansicht::form('konto-buchung-loeschen', ['id' => (int)$b['id']], 'inline', $hier) . Ansicht::muell('Buchung löschen', 'Buchung löschen?') . '</form>' : '') . '</td></tr>';
            }
            $o .= '</table></div>';
        } else $o .= '<p class="muted leerstand">Keine Buchungen. Startwert, Auszahlungen und Korrekturen trägt die Praxisleitung hier ein.</p>';
        if (self::darf()) {
            $o .= '<h3>Neue Buchung</h3>' . Ansicht::form('konto-buchen', ['ma' => $m['id']], 'pe-form', $hier) . '<div class="pe-felder">' . Ansicht::feld('Datum', 'datum', Urlaub::heute(), 'date', ' required')
                . Ansicht::wahl('Art ' . Ansicht::hilfe('Auszahlung und Verfall ziehen die Stunden immer ab, auch ohne Minuszeichen. Ausgezahlte Stunden stehen im Export fürs Lohnbüro. Startwert und Korrektur buchen mit dem eingegebenen Vorzeichen.'), 'art', array_map(fn($x) => $x[0], Konto::ARTEN), 'korrektur')
                . Ansicht::feld('Stunden (z. B. 12:30 oder −8)', 'stunden', '', 'text', ' required maxlength="8"') . Ansicht::feld('Grund (z. B. laut Absprache vom …)', 'grund', '', 'text', ' required maxlength="200"')
                . '</div><p class="actions"><button class="primary">Buchen</button></p></form>';
        }
        return $o . '</section>';
    }

    // ---- Praxisleitung: Anträge und Übersicht -----------------------------------------------------------------------------------

    /**
     * Anträge der Praxisleitung: Der gewählte Antrag (?a=, sonst der älteste offene) steht darunter im Monatsplan des Teams oder im Jahr der Person
     * (?sicht=jahr), seine Tage sind hervorgehoben.
     */
    private static function antraege(?array $ich, array $get): string {
        $hier = self::u(['ansicht' => 'antraege']);
        $offen = Urlaub::offene();
        $wahl = null;
        foreach ($offen as $a) if ($wahl === null || (string)$a['id'] === ($get['a'] ?? '')) $wahl = (string)$a['id'] === ($get['a'] ?? '') || $wahl === null ? $a : $wahl;
        $wer = $wahl ? Personal::mitarbeiter((int)$wahl['mitarbeiter'], Urlaub::heute()) : null;
        $ueb = '';
        if ($wahl && $wer) {
            $jahrSicht = ($get['sicht'] ?? '') === 'jahr';
            $q = ['ansicht' => 'antraege', 'a' => (int)$wahl['id']];
            $ueb = '<div id="pe-ueb" class="pe-ueb"><div class="pe-plan-kopf"><h2>Passt das? ' . self::h($wer['name']) . ' · ' . self::h(Urlaub::ARTEN[$wahl['art']] . ' ' . Urlaub::spanne((string)$wahl['von'], (string)$wahl['bis'])) . '</h2><span class="pe-fuell"></span>'
                . '<span class="zeitwahl" role="group" aria-label="Ansicht"><a href="' . self::h(self::u($q) . '#pe-ueb') . '"' . ($jahrSicht ? '' : ' aria-current="true"') . '>Monat (Team)</a>'
                . '<a href="' . self::h(self::u($q + ['sicht' => 'jahr']) . '#pe-ueb') . '"' . ($jahrSicht ? ' aria-current="true"' : '') . '>Jahr (' . self::h($wer['vorname'] ?? $wer['name']) . ')</a></span></div>';
            if ($jahrSicht) {
                $jahr = isset($get['jahr']) && is_string($get['jahr']) && preg_match('/^20[0-9]{2}$/D', $get['jahr']) ? (int)$get['jahr'] : (int)substr((string)$wahl['von'], 0, 4);
                $ueb .= self::jahrKarte($wer, $jahr, $q + ['sicht' => 'jahr'], true, $wahl);
            } else {
                $ueb .= self::planKarte($ich, isset($get['monat']) ? Zeiten::monat($get['monat']) : substr((string)$wahl['von'], 0, 7), $q, $wahl);
            }
            $ueb .= '</div>';
        }
        $o = '<div class="pe-zwei-gleich"><section class="card"><div class="pe-plan-kopf"><h2>Offene Anträge</h2><span class="pe-fuell"></span><a class="ib haupt" href="' . self::h(self::u(['neu' => 1, 'ansicht' => 'antraege'])) . '" title="Abwesenheit eintragen" aria-label="Abwesenheit eintragen">'
            . Ansicht::ico('plus') . '</a></div>' . self::offeneKarten($hier, $wahl ? (int)$wahl['id'] : 0) . '</section><section class="card"><h2>Zuletzt entschieden</h2>';
        $l = Speicher::pdo()->query('SELECT * FROM abwesenheiten WHERE status IN (\'genehmigt\', \'abgelehnt\') AND e_zeit > 0 ORDER BY e_zeit DESC, id DESC LIMIT 25')->fetchAll();
        if (!$l) return $o . '<p class="muted leerstand">Noch nichts entschieden.</p></section></div>' . $ueb;
        $o .= '<div class="pe-breit"><table><tr><th>Wer</th><th>Was</th><th>Stand</th><th></th></tr>';
        foreach ($l as $a) {
            $m = Personal::mitarbeiter((int)$a['mitarbeiter']);
            $o .= '<tr><td>' . self::h($m['name'] ?? '') . '</td><td>' . self::h(Urlaub::ARTEN[$a['art']] . ' ' . Urlaub::spanne((string)$a['von'], (string)$a['bis'])) . '</td><td>' . self::status($a) . ' <small class="muted">' . self::h((string)$a['e_name']) . ', ' . date('d.m.', (int)$a['e_zeit'])
                . '</small></td><td class="pe-zahl">' . Ansicht::form('urlaub-loeschen', ['id' => (int)$a['id']], 'inline', $hier) . Ansicht::muell('Streichen', 'Eintrag streichen?') . '</form></td></tr>';
        }
        return $o . '</table></div></section></div>' . $ueb;
    }

    /** Runde Pfeile zum Jahr davor und danach – überall gleich. */
    private static function jahrPfeile(array $q, int $jahr, string $anker = ''): string {
        $o = '';
        foreach ([[$jahr - 1, 'zurueck'], [$jahr + 1, 'weiter']] as [$j, $sym]) {
            $o .= '<a class="ib" href="' . self::h(self::u($q + ['jahr' => $j]) . $anker) . '" title="' . $j . '" aria-label="Jahr ' . $j . '">' . Ansicht::ico($sym) . '</a>';
        }
        return $o;
    }

    private static function team(array $get): string {
        $heute = Urlaub::heute();
        $jahr = isset($get['jahr']) && is_string($get['jahr']) && preg_match('/^20[0-9]{2}$/D', $get['jahr']) ? (int)$get['jahr'] : (int)substr($heute, 0, 4);
        $konto = Konto::an();
        $o = '<section class="card"><div class="pe-plan-kopf"><h2>Urlaubskonten ' . $jahr . '</h2><span class="pe-fuell"></span>' . self::jahrPfeile(['ansicht' => 'team'], $jahr) . '</div>';
        $team = Personal::liste(true, $heute);
        if (!$team) return $o . Ansicht::ohneAkten() . '</section>';
        $o = self::kenntnisOffenKarte($team, self::u(['ansicht' => 'team', 'jahr' => $jahr])) . $o;
        $t = static fn(float $x): string => Personal::komma($x, 1);
        $o .= '<div class="pe-breit"><table><tr><th>Name</th><th class="pe-zahl">Anspruch</th><th class="pe-zahl">Rest Vorjahr</th><th class="pe-zahl">genommen</th><th class="pe-zahl">geplant</th><th class="pe-zahl">beantragt</th><th class="pe-zahl">frei</th>'
            . ($konto ? '<th class="pe-zahl">Stundenkonto</th>' : '') . '</tr>';
        foreach ($team as $m) {
            $k = Urlaub::konto($m, $jahr);
            $o .= '<tr><td><a href="' . self::h(self::u(['ansicht' => 'jahr', 'ma' => $m['id'], 'jahr' => $jahr])) . '">' . self::h($m['name']) . '</a></td><td class="pe-zahl">' . $t($k['anspruch'] + $k['zusatz']) . '</td><td class="pe-zahl">' . $t($k['uebertrag'])
                . ($k['verfallen'] > 0 ? ' <small class="muted">(' . $t($k['verfallen']) . ' verfallen)</small>' : '') . ($k['bleibt'] > 0 ? ' <small class="muted">(' . $t($k['bleibt']) . ' ohne Hinweis nicht verfallen)</small>' : '') . '</td><td class="pe-zahl">' . $t($k['genommen']) . '</td><td class="pe-zahl">' . $t($k['geplant']) . '</td><td class="pe-zahl">' . $t($k['beantragt'])
                . '</td><td class="pe-zahl' . ($k['frei'] < 0 ? ' pe-minus' : '') . '"><strong>' . $t($k['frei']) . '</strong></td>';
            if ($konto) {
                $s = Konto::fuer($m) ? Konto::stand($m) : null;
                $o .= '<td class="pe-zahl' . ($s !== null && $s < 0 ? ' pe-minus' : '') . '">' . ($s === null ? '–' : '<a href="' . self::h(self::u(['ansicht' => 'konto', 'ma' => $m['id']])) . '">' . Konto::text($s) . '</a>') . '</td>';
            }
            $o .= '</tr>';
        }
        return $o . '</table></div><p class="muted pe-klein">Anspruch: je vollem Monat der Beschäftigung ein Zwölftel des Jahresurlaubs aus dem Vertragsstand (bei Teilzeit umgerechnet, mit Zusatzurlaub), gerundet wie unter Einstellungen → Urlaub gewählt. Abweichungen tragen Sie beim Namen als Korrektur ein.</p></section>';
    }

    // ---- Einstellungen und Hinweise ---------------------------------------------------------------------------------------------

    public static function einstellungen(): string {
        $v = Urlaub::einstellung('urlaub_verfall');
        $pt = Urlaub::praxistage();
        $kommend = count(array_filter(array_keys($pt['feiertag']), fn($d) => $d >= Urlaub::heute()));
        $jahr = (int)substr(Urlaub::heute(), 0, 4);
        $liste = '';
        foreach ([$jahr, $jahr + 1] as $j) {
            $f = Urlaub::feiertageImJahr($j);
            if (!$f) continue;
            $liste .= '<p><strong>' . $j . '</strong> (' . count($f) . ', davon ' . Urlaub::feiertageWerktags($j) . ' an Montag bis Freitag)</p><ul class="pe-ftliste">';
            foreach ($f as $d => $n) $liste .= '<li>' . pe_h(Zeiten::wochentag((string)$d)) . ' ' . pe_h(substr((string)$d, 8, 2) . '.' . substr((string)$d, 5, 2) . '.') . ' ' . pe_h($n !== '' ? $n : 'Feiertag') . '</li>';
            $liste .= '</ul>';
        }
        return '<details class="fold" id="urlaub" data-symbol="reise"><summary><strong>Urlaubsanspruch und Resturlaub</strong></summary>'
            . '<p class="muted">Feiertage und Schließtage kommen aus Praxis → Öffnungszeiten: ' . ($kommend > 0 ? $kommend . ' kommende Feiertage bekannt.' : '<strong>noch keine Feiertage bekannt</strong> – bitte das Bundesland wählen (Praxis → Öffnungszeiten → Feiertage), sonst zählen Feiertage als Urlaubstage.') . ' An diesen Tagen kostet Urlaub keinen Urlaubstag, und das Soll im Stundenkonto ist 0.</p>'
            . ($liste !== '' ? '<details class="how"><summary>Übernommene Feiertage ansehen</summary>' . $liste . '</details>' : '')
            . Ansicht::form('urlaub-einst', [], 'pe-form', Ansicht::u('/einstellungen') . '#urlaub') . '<div class="pe-felder">'
            . Ansicht::feld('Resturlaub verfällt am (Tag.Monat, leer = nie)', 'urlaub_verfall', $v !== '' ? substr($v, 3, 2) . '.' . substr($v, 0, 2) . '.' : '', 'text', ' maxlength="6" placeholder="31.03."')
            . Ansicht::feld('Erstes vollständig geführtes Jahr ' . Ansicht::hilfe('Aus diesem Jahr und allen späteren geht der Resturlaub automatisch ins nächste Jahr. Für das Jahr davor tragen Sie den Rest je Person von Hand ein (Übersicht → Name → Urlaubskonto anpassen).'), 'urlaub_start', (string)Urlaub::startjahr(), 'number', ' min="2000" max="2100" required')
            . Ansicht::wahl('Bruchteile von Urlaubstagen ' . Ansicht::hilfe('Entsteht beim Umrechnen auf Teilzeit oder bei einem angefangenen Jahr ein Bruchteil, wird ab einem halben Tag auf einen ganzen Tag aufgerundet (§ 5 Abs. 2 Bundesurlaubsgesetz). Kleinere Bruchteile bleiben nach dem Gesetz stehen; abgerundet wird nur, wenn Ihr Tarif- oder Arbeitsvertrag das vorsieht.'), 'urlaub_rundung', Urlaub::RUNDUNG, Urlaub::einstellung('urlaub_rundung'))
            . Ansicht::wahl('Heiligabend (24.12.) ' . Ansicht::hilfe('So viel Urlaub kostet ein freier 24. Dezember, und so viel Arbeitszeit ist für den Tag vorgesehen. Nach dem Manteltarifvertrag für Medizinische Fachangestellte ist ab 12 Uhr frei: ein halber Urlaubstag. In Tarifverträgen des öffentlichen Dienstes und für Ärztinnen und Ärzte an Krankenhäusern ist der ganze Tag frei, soweit der Betrieb es zulässt. Die Einstellung gilt für alle; ist der Tag unter Praxis → Öffnungszeiten als Feiertag gewählt, kostet er nie Urlaub.'), 'urlaub_2412', Urlaub::HALBTAGE, Urlaub::einstellung('urlaub_2412'))
            . Ansicht::wahl('Silvester (31.12.)', 'urlaub_3112', Urlaub::HALBTAGE, Urlaub::einstellung('urlaub_3112'))
            . Ansicht::feld('Zusatzurlaub ab Alter (Jahre) ' . Ansicht::hilfe('Ab dem Kalenderjahr, in dem jemand dieses Alter erreicht, kommen die Zusatztage zum Urlaub der 5-Tage-Woche dazu. Gilt für Vertragsstände mit dem Haken „umrechnen“; das Geburtsdatum muss in den Stammdaten stehen.'), 'urlaub_alter', Urlaub::einstellung('urlaub_alter'), 'number', ' min="18" max="70" required')
            . Ansicht::feld('Zusatztage ab diesem Alter (0 = keine)', 'urlaub_alter_tage', Urlaub::einstellung('urlaub_alter_tage'), 'number', ' min="0" max="10" required') . '</div>'
            . '<label class="check"><input type="checkbox" name="urlaub_verfall_hinweis" value="1"' . (Urlaub::einstellung('urlaub_verfall_hinweis') === '1' ? ' checked' : '') . '> Resturlaub verfällt nur, wenn der Hinweis auf den Verfall vorher bestätigt oder als übergeben vermerkt wurde '
                . Ansicht::hilfe('An: Wer bis zum Verfallstag nicht auf den drohenden Verfall hingewiesen wurde, behält den Rest aus dem Vorjahr; er geht ins nächste Jahr und steht dort wieder im Hinweis. '
                    . 'Den Hinweis bestätigt die Person selbst (Startseite und Urlaub), oder Sie vermerken unter Urlaub → Übersicht, dass Sie ihn übergeben haben. Aus: Der Rest verfällt am Verfallstag in jedem Fall. Nicht rechtlich geprüft.') . '</label>'
            . '<label class="check"><input type="checkbox" name="urlaub_mail" value="1"' . (Urlaub::einstellung('urlaub_mail') === '1' ? ' checked' : '') . '> Neue Anträge per E-Mail melden (an die Adressen unter „Erinnerungen“)</label>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form></details><details class="fold" id="urlaubssperren"><summary><strong>Urlaubssperren</strong></summary>' . self::sperrenTeil() . '</details>';
    }

    /** Einstellungen → Arbeitszeit: Stichtag des Stundenkontos. */
    public static function stundenkonto(): string {
        return '<details class="fold" id="stundenkonto"><summary><strong>Stundenkonto</strong> ' . Ansicht::tag(Konto::ab() !== '' ? 'ab ' . Personal::d(Konto::ab()) : 'aus', 'opt') . '</summary>'
            . Ansicht::form('konto-ab', [], 'pe-form', Ansicht::u('/einstellungen') . '#stundenkonto') . '<div class="pe-felder">'
            . Ansicht::feld('Stundenkonto führen ab (leer = kein Stundenkonto) ' . Ansicht::hilfe('Ab diesem Tag wird die gestempelte Zeit gegen das Soll aus dem Vertrag gerechnet. Wählen Sie einen Tag, ab dem alle zuverlässig stempeln, und tragen Sie vorhandene Plus- oder Minusstunden je Person als Buchung „Startwert“ ein.'),
                'konto_ab', Konto::ab(), 'date') . '</div>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
    }

    /** Einstellungen → Dienstplan: Mindestbesetzung (gilt auch für den Urlaubsplan). */
    public static function mindestbesetzung(): string {
        return '<details class="fold" id="mindestbesetzung"><summary><strong>Mindestbesetzung</strong></summary><p class="muted">Gewarnt wird im Urlaubsplan, am Urlaubsantrag und als Lücke im Dienstplan.'
            . (Besetzungsplan::da() ? ' Im Kalender gelten Tage mit weniger Personen als „unterbesetzt“; dort stellen Sie je Terminart ein, wie viele Zeiten dann bleiben. Offene Anträge zählen dafür noch nicht.' : '') . '</p>'
            . Ansicht::form('urlaub-mindest', [], 'pe-form', Ansicht::u('/einstellungen') . '#mindestbesetzung') . '<div class="pe-felder">'
            . Ansicht::feld('Mindestbesetzung insgesamt (Personen, 0 = nicht prüfen) ' . Ansicht::hilfe('Sind an einem Tag weniger Personen anwesend, steht die Zahl im Urlaubsplan rot. Am Antrag stehen die betroffenen Tage, und Genehmigen fragt nach; es bleibt möglich. Offene Anträge anderer zählen dabei schon als abwesend. Zusätzlich können Sie darunter je Berufsgruppe eine eigene Zahl verlangen, zum Beispiel mindestens 2 MFA; geprüft wird jede Zahl über 0.'), 'urlaub_mindest', Urlaub::einstellung('urlaub_mindest'), 'number', ' min="0" max="200" required')
            . implode('', array_map(static fn(string $art, string $name): string => Ansicht::feld('Mindestbesetzung ' . self::h($name) . ' (0 = nicht prüfen)', 'urlaub_mindest_' . $art, Urlaub::einstellung('urlaub_mindest_' . $art), 'number', ' min="0" max="200" required'), array_keys(Personal::ARTEN), Personal::ARTEN)) . '</div>'
            . '<p class="actions"><button class="primary">Speichern</button></p></form></details>';
    }

    /** Urlaubssperren in den Einstellungen: Liste der kommenden und Formular für eine neue. */
    private static function sperrenTeil(): string {
        $hier = Ansicht::u('/einstellungen') . '#urlaubssperren';
        $o = '<p>Zeiten ohne Urlaub für alle oder eine Berufsgruppe. ' . Ansicht::hilfe('In einer Urlaubssperre kann niemand Urlaub oder Freizeitausgleich beantragen, zum Beispiel zum Quartalsbeginn oder solange eine Kollegin fehlt. '
            . 'Sie selbst können in dieser Zeit weiter Abwesenheiten eintragen. Schon genehmigter Urlaub bleibt; ein offener Antrag ist in der Liste der Anträge markiert.') . '</p>';
        $l = Urlaub::sperren();
        if ($l) {
            $o .= '<div class="pe-breit"><table><tr><th>Zeitraum</th><th>Grund</th><th>Gilt für</th><th></th></tr>';
            foreach ($l as $s) {
                $o .= '<tr><td>' . self::h(Urlaub::spanne($s['von'], $s['bis'])) . '</td><td>' . self::h($s['grund']) . '</td><td>' . self::h($s['fuer'] === '' ? 'alle' : Personal::ARTEN[$s['fuer']] ?? $s['fuer']) . '</td><td class="pe-zahl">'
                    . Ansicht::form('sperre-loeschen', ['id' => $s['id']], 'inline', $hier) . Ansicht::muell('Urlaubssperre löschen', 'Urlaubssperre löschen?') . '</form></td></tr>';
            }
            $o .= '</table></div>';
        } else $o .= '<p class="muted leerstand">Keine Urlaubssperre eingetragen.</p>';
        return $o . Ansicht::form('sperre-neu', [], 'pe-form', $hier) . '<div class="pe-felder">' . Ansicht::feld('Erster Tag', 'von', '', 'date', ' required min="' . Urlaub::heute() . '"') . Ansicht::feld('Letzter Tag', 'bis', '', 'date', ' required min="' . Urlaub::heute() . '"')
            . Ansicht::feld('Grund (freiwillig, sehen alle)', 'grund', '', 'text', ' maxlength="80" placeholder="z. B. Quartalsbeginn"') . Ansicht::wahl('Gilt für', 'fuer', ['' => 'alle'] + Personal::ARTEN, '')
            . '</div><p class="actions"><button class="primary">Urlaubssperre eintragen</button></p></form>';
    }

    /** Hinweise für „Mein Überblick“: offene Anträge (Praxisleitung) und entschiedene eigene Anträge. */
    public static function hinweise(?array $ich): array {
        $out = [];
        if (self::darf() && ($n = count(Urlaub::offene())) > 0) {
            $out[] = ['titel' => $n === 1 ? '1 Urlaubsantrag offen' : $n . ' Urlaubsanträge offen', 'text' => 'Bitte genehmigen oder ablehnen.', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => $n, 'link' => self::u(['ansicht' => 'antraege'])];
        }
        if (self::darf() && ($n = count(Urlaub::kenntnisOffen(Personal::liste(true, Urlaub::heute())))) > 0) {
            $out[] = ['titel' => 'Resturlaub: ' . ($n === 1 ? '1 Hinweis' : $n . ' Hinweise') . ' nicht bestätigt', 'text' => 'Urlaub aus dem Vorjahr verfällt bald.', 'marke' => 'Urlaub', 'stufe' => 'ok', 'zahl' => $n, 'link' => self::u(['ansicht' => 'team']) . '#rest-offen'];
        }
        if ($ich && ($h = Urlaub::resthinweis($ich))) {
            $out[] = ['titel' => 'Resturlaub verfällt am ' . Personal::d($h['verfall']), 'text' => Urlaub::tageText($h['tage']) . ' aus ' . $h['aus'] . ' – bitte beantragen und bestätigen.', 'marke' => 'Urlaub', 'stufe' => 'warn', 'zahl' => 1, 'link' => self::u([]) . '#resturlaub'];
        }
        if ($ich) foreach (Urlaub::ungesehen($ich['id']) as $a) {
            $link = self::u(['ansicht' => 'jahr', 'a' => (int)$a['id']]) . '#pe-ueb';
            if (($a['praxis'] ?? '') !== '') { $out[] = ['titel' => 'Praxisurlaub eingetragen', 'text' => Urlaub::spanne((string)$a['von'], (string)$a['bis']), 'marke' => 'Urlaub', 'stufe' => 'ok', 'zahl' => 1, 'link' => $link]; continue; }
            $out[] = ['titel' => Urlaub::ARTEN[$a['art']] . ' ' . Urlaub::STATUS[$a['status']], 'text' => Urlaub::spanne((string)$a['von'], (string)$a['bis']), 'marke' => Urlaub::STATUS[$a['status']],
                'stufe' => $a['status'] === 'genehmigt' ? 'ok' : 'err', 'zahl' => 1, 'link' => $link];
        }
        return $out;
    }
}
