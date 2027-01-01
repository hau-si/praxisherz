<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Oberfläche „Praxis → Öffnungszeiten“ (Entwurf B mit dem Feiertagsteil aus A, Wahl des Nutzers am 28.11.2026):
 * links Monatskalender und „Als Nächstes“, rechts Bearbeiten der gewählten Schließung mit Vertretung je Zeitraum,
 * „Wo erscheint es?“ und „So hört es der Anrufer“. Regelmäßige Zeiten, Feiertage und Vertretungspraxen über Knöpfe oben.
 * Nur Ausgabe; Prüfen und Speichern in Zeiten, Routen in Web::zeiten().
 */
final class ZeitenSeite {
    private const PFAD = '/verwaltung/zeiten';
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const MONATE_KURZ = [1 => 'Jan.', 'Feb.', 'März', 'April', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sept.', 'Okt.', 'Nov.', 'Dez.'];

    /** @param array<string,string> $nutzer Modul-ID → Name der Module, die die Zeiten bekommen */
    /** @param ?bool $verteilt true = Module haben den aktuellen Stand, false = Verteilung läuft, null = unbekannt (kein Dienst) */
    public function __construct(private Zeiten $z, private string $csrf, private array $nutzer = [], private ?bool $verteilt = null, private bool $google = false, private ?array $googleStand = null) {}

    /** Praxisaushang (Vorlage, automatischer Druck) und die Drucker der Praxis (Einrichtung → Drucker), von Web::zeitenSeite gesetzt. */
    public ?Aushang $aushang = null;
    /** Letzter gescheiterter Versuch des Verteilens (Meldung des Dienstes), von Web::zeitenSeite gesetzt, solange die Module den Stand nicht haben. */
    public ?array $verteilFehler = null;
    /** Kommt eine Schließung bei Telefon, Homepage und Google an? Von Web::zeitenSeite gesetzt. */
    public ?Schliessungsstand $stand = null;
    /** @var list<string> */
    public array $drucker = [];
    /** Ebenen aus dem Modul Personal (Kalenderebenen::lesen), null = Modul fehlt oder hat nichts gemeldet; von Web::zeitenSeite gesetzt. */
    public ?array $ebenen = null;
    /** @var array<string,int> Anmeldename → Farbe der Person (1–20) für die Striche der Ebene „Team“ */
    public array $farben = [];
    /** Terminzeiten aus dem Modul Kalender (Terminzeiten::lesen), null = keine Karte; von Web::zeitenSeite gesetzt. */
    public ?array $terminzeiten = null;
    /** So viele Striche je Tag höchstens (weitere als dunkler Strich). */
    private const STRICHE = 4;
    /** Aussehen eines Balkens: Urlaub kräftig, abwesend blass, beantragt gestrichelt bzw. nur umrandet. */
    private const BALKEN = ['urlaub' => 'ur', 'abwesend' => 'ab', 'offen' => 'fr'];

    /** Zu wenig Personal an diesem Tag: Zeiten unter der Mindestbesetzung aus dem veröffentlichten Dienstplan, sonst aus den genehmigten Abwesenheiten; '' = genug oder unbekannt. */
    private function wenig(string $d): string {
        if ($this->dienstplan === null) { $this->dienstplan = []; foreach ($this->ebenen['dienste'] ?? [] as $z) $this->dienstplan[$z['tag']][] = $z; }
        if (!isset($this->dienstplan[$d])) return isset($this->ebenen['knapp'][$d]) && $this->z->offenAm($d) ? $this->ebenen['knapp'][$d] : '';
        $min = static fn(string $x): int => (int)substr($x, 0, 2) * 60 + (int)substr($x, 3, 2);
        $offen = array_map(static fn(string $x): array => [$min($x), $min(substr($x, 6))], $this->z->offenAm($d));
        return implode(', ', Kalenderebenen::knapp($this->dienstplan[$d], $offen, $this->ebenen['mindest'] ?? []));
    }
    /** @var ?array<string,list<array>> Tag → veröffentlichte Dienste */
    private ?array $dienstplan = null;

    /** Wer an diesem Tag Bereitschaftsdienst hat: „Praxis Beispiel 9–21 Uhr“, mehrere mit Komma; '' = nichts eingetragen. */
    private function dienstAm(string $d): string {
        $this->praxisnamen ??= array_column($this->z->praxen(), 'name', 'id');
        $kurz = static fn(string $x): string => (int)substr($x, 0, 2) . (substr($x, 3) !== '00' ? substr($x, 2) : '');
        return implode(', ', array_map(fn(array $x): string => ($this->praxisnamen[$x['praxis']] ?? 'eingetragen') . ' ' . $kurz($x['von']) . '–' . $kurz($x['bis'] === '00:00' ? '24:00' : $x['bis']) . ' Uhr', $this->z->diensteAm($d)));
    }
    /** @var ?array<string,string> */
    private ?array $praxisnamen = null;

    /** Striche unter der Tageszahl: je abwesender Person einer in ihrer Farbe (beantragt = gestrichelt), Lehrpraxis als Punkt. */
    private function striche(array $tag): string {
        $o = ''; $n = 0;
        $team = [];
        foreach ($tag['team'] as $z) $team[$z['name']] = $z;
        foreach ($tag['offen'] as $z) $team[$z['name']] ??= ['art' => 'offen'] + $z;
        foreach ($team as $z) {
            if (++$n > self::STRICHE) { $o .= '<i class="mehr"></i>'; break; }
            $f = $this->farben[$z['login']] ?? 0;
            $o .= '<i class="' . self::BALKEN[$z['art']] . ($f > 0 ? ' pf-' . $f : '') . ($z['halb'] !== '' ? ' halb' : '') . '"></i>';
        }
        return ($o !== '' ? '<span class="zt-str zt-e-team">' . $o . '</span>' : '') . ($tag['lehr'] ? '<span class="zt-e-lehr"></span>' : '');
    }

    private function form(string $aktion, string $inhalt, string $klasse = ''): string {
        return '<form method="post" action="' . self::PFAD . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '>' . V::csrf($this->csrf)
            . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">' . $inhalt . '</form>';
    }

    private static function knopf(string $href, string $text, bool $an = false): string {
        return '<a class="button' . ($an ? '' : ' secondary') . '" href="' . V::h($href) . '">' . V::h($text) . '</a>';
    }

    /** Unterreiter von „Einstellungen“ (Entwurf A vom 02.12.2026): selten Gebrauchtes. */
    public const EINSTELLUNGEN = ['feiertage' => 'Feiertage', 'dienst' => 'Bereitschaftsdienst', 'praxen' => 'Vertretungspraxen', 'aushang' => 'Aushang'];
    private const SYMBOLE = ['feiertage' => 'kalender', 'dienst' => 'arzt', 'praxen' => 'arztpraxis', 'aushang' => 'drucken'];

    /**
     * Knöpfe oben rechts (19.12.2026, höchstens fünf): Kalender | Zeiten | Einstellungen und das runde „+“. Urlaube und Vertretung gehören zum Kalender
     * (Karten „Nächste Schließungen“), der Aushang zu den Einstellungen. Das „+“ fragt zuerst: Praxis geschlossen oder Wir vertreten.
     */
    public static function werkzeuge(string $ansicht): string {
        return V::reiter(self::PFAD, 'Kalender', 'st:kalender', in_array($ansicht, ['', 'urlaube', 'vertretung'], true))
            . V::reiter(self::PFAD . '?ansicht=woche', 'Zeiten', 'st:zeit', $ansicht === 'woche')
            . V::reiter(self::PFAD . '?ansicht=feiertage', 'Einstellungen', 'st:zahnrad', isset(self::EINSTELLUNGEN[$ansicht]))
            . '<details class="plus-menue"><summary class="ib haupt" title="Neuer Eintrag" aria-label="Neuer Eintrag">' . V::icon('st:plus') . '</summary><div class="plus-menue-liste">'
            . '<a href="' . self::PFAD . '?neu=1">Praxis geschlossen <small>Urlaub, Fortbildung, Schließung</small></a>'
            . '<a href="' . self::PFAD . '?wir=1">Wir vertreten <small>eine andere Praxis</small></a></div></details>';
    }

    /** Stand der Verteilung (über dem Inhalt). */
    private function kopf(string $ansicht): string {
        $k = '';   // Reiter stehen seit Basis beta.63 oben rechts im Seitenkopf (werkzeuge()); Unterreiter der Einstellungen als Chips
        if (isset(self::EINSTELLUNGEN[$ansicht])) {
            $k = '<nav class="unter-reiter" aria-label="Einstellungen der Öffnungszeiten">';
            foreach (self::EINSTELLUNGEN as $a => $t) $k .= '<a href="' . self::PFAD . '?ansicht=' . $a . '"' . ($a === $ansicht ? ' aria-current="page"' : '') . '>' . V::icon(self::SYMBOLE[$a]) . V::h($t) . '</a>';
            $k .= '</nav>';
        }
        $stand = '';
        if ($this->nutzer) {
            $stand = '<p class="muted small">Die Angaben gehen automatisch an: ' . V::h(implode(', ', $this->nutzer)) . '. '
                . ($this->verteilt === true ? '<span class="tag ok">✓ verteilt</span>' : ($this->verteilt === false ? ($this->verteilFehler !== null
                    ? '<span class="tag err">nicht verteilt</span> ' . V::h((string)($this->verteilFehler['meldung'] ?? ''))
                    : '<span class="tag warn">wird verteilt …</span>') : '')) . '</p>';
        } else {
            $stand = '<p class="muted small">Noch nutzt kein installiertes Modul die Öffnungszeiten (z. B. Homepage oder Telefon).</p>';
        }
        if ($this->google) {
            $l = $this->googleStand;
            $stand .= '<p class="muted small">Google-Unternehmensprofil: ' . ($l ? ($l['ok'] ? '<span class="tag ok">✓</span> ' : '<span class="tag err">Fehler</span> ') . V::h((string)$l['meldung']) . ' (' . V::h(V::date((int)$l['zeit'])) . ')' : 'noch nicht übertragen') . '</p>';
        }
        return $k . $stand;
    }

    // ---- Kalender ---------------------------------------------------------------------------------------------------

    /** Klasse für die Zahl der Praxen, die wir an einem Tag vertreten: '' (eine), v2 (zwei), v3 (drei und mehr). */
    public static function vStufe(int $zahl): string {
        return $zahl >= 3 ? 'v3' : ($zahl === 2 ? 'v2' : '');
    }

    /** @return array<string,list<string>> Datum → Klassen (u = geschlossen, f = Feiertag, s = Sonderöffnung, v = wir vertreten) */
    private function tage(int $jahr): array {
        $out = [];
        foreach ($this->z->feiertagsliste($jahr) as $t) if ($t['aktiv']) $out[$t['datum']] = ['f'];
        foreach ($this->z->ereignisse() as $e) {
            for ($d = $e['von']; $d <= $e['bis']; $d = Zeiten::plus($d, 1)) {
                if ($e['art'] === 'sonder') { if (!isset($out[$d])) $out[$d] = ['s']; }
                else $out[$d] = ['u'];
            }
        }
        // Wir vertreten: je mehr Praxen an einem Tag, desto dunkler (v = eine, v2 = zwei, v3 = drei und mehr; Wunsch des Nutzers 21.12.2026)
        $praxen = [];
        foreach ($this->z->vertretungen() as $v) foreach ($v['zeitraeume'] as $z) {
            for ($d = $z['von']; $d <= $z['bis']; $d = Zeiten::plus($d, 1)) $praxen[$d][(string)$v['praxis']] = true;
        }
        foreach ($praxen as $d => $p) {
            $out[$d][] = 'v';
            if (($stufe = self::vStufe(count($p))) !== '') $out[$d][] = $stufe;
        }
        return $out;
    }

    /**
     * Jahresplaner (Entwurf C, Wahl des Nutzers 17.12.2026): zwölf Monate ab $ab. Tag anklicken = Eintrag öffnen bzw. diesen Tag eintragen;
     * Tage mit der Maus überstreichen = Zeitraum wählen (core.js, data-zt-jahr), dann rechts „Praxis geschlossen“ oder „Wir vertreten“.
     * Rot = Praxis geschlossen (unser Urlaub), gelb = Feiertag, blau umrandet = wir vertreten, hellblau = Sonderöffnung.
     */
    private function jahr(string $ab, ?string $von, ?string $bis): string {
        [$j, $m] = array_map('intval', explode('-', $ab));
        $start = new \DateTimeImmutable(sprintf('%04d-%02d-01', $j, $m));
        $heute = Zeiten::heute();
        $tage = [];
        foreach ([$j, $j + 1] as $jj) $tage += $this->tage($jj);
        $vor = $start->modify('-6 month')->format('Y-m'); $nach = $start->modify('+6 month')->format('Y-m');
        $bisMonat = $start->modify('+11 month');
        $eb = $this->ebenen !== null ? Kalenderebenen::tage($this->ebenen, $start->format('Y-m-d'), $bisMonat->format('Y-m-t')) : [];
        $mitDienst = $this->z->dienste() !== [];
        $chips = $this->ebenenChips(false, $mitDienst);
        $o = '<section class="card">' . $this->zeitkopf('jahr', self::MONATE_KURZ[$m] . ' ' . $j . ' – ' . self::MONATE_KURZ[(int)$bisMonat->format('n')] . ' ' . $bisMonat->format('Y'),
                $heute >= $ab . '-01' && $heute <= $bisMonat->format('Y-m-t') ? $heute : $ab . '-01', '?ab=' . $vor, '?ab=' . $nach, $ab !== substr($heute, 0, 7) ? '?' : '', ['Sechs Monate zurück', 'Sechs Monate weiter'])
            . $chips . '<div class="zt-jahr" data-zt-jahr="' . self::PFAD . '?ab=' . $ab . '">';
        for ($i = 0; $i < 12; $i++) {
            $mon = $start->modify('+' . $i . ' month');
            $o .= '<div class="zt-mon"><h3>' . self::MONATE[(int)$mon->format('n')] . ((int)$mon->format('Y') !== $j ? ' ' . $mon->format('Y') : '') . '</h3><div class="zt-kal">';
            foreach (['M', 'D', 'M', 'D', 'F', 'S', 'S'] as $t) $o .= '<span class="h">' . $t . '</span>';
            $o .= str_repeat('<span class="leer"></span>', (int)$mon->format('N') - 1);
            for ($t = 1; $t <= (int)$mon->format('t'); $t++) {
                $d = $mon->format('Y-m-') . sprintf('%02d', $t);
                $k = array_merge(['t'], $tage[$d] ?? []);
                $we = (int)(new \DateTimeImmutable($d))->format('N') >= 6;
                if ($we) { $k[] = 'we'; unset($eb[$d]); }   // am Wochenende keine Striche (Urlaube laufen meist über das Wochenende)
                if ($d === $heute) $k[] = 'heute';
                if ($von !== null && $d >= $von && $d <= $bis) $k[] = 'sel';
                // Bereitschaftsdienst nur an freien Tagen: Ein Dienst „jeden Mittwoch“ stünde sonst als Marke an lauter Praxistagen
                $dienst = $mitDienst && ($we || array_intersect(['f', 'u'], $k)) ? $this->dienstAm($d) : '';
                $wenig = $this->ebenen !== null && $d >= $heute ? $this->wenig($d) : '';
                $worte = array_filter([isset($eb[$d]) ? Kalenderebenen::wortlaut($eb[$d]) : '', $wenig !== '' ? 'zu wenig Personal: ' . $wenig : '', $dienst !== '' ? 'Bereitschaftsdienst: ' . $dienst : ''], 'strlen');
                $o .= '<a class="' . implode(' ', array_unique($k)) . '" data-d="' . $d . '" href="' . self::PFAD . '?ab=' . $ab . '&amp;tag=' . $d . '" title="' . V::h(implode(' – ', [Zeiten::lang($d), ...$worte])) . '">' . $t
                    . (isset($eb[$d]) ? $this->striche($eb[$d]) : '') . ($wenig !== '' ? '<span class="zt-e-knapp zt-e-team"></span>' : '') . ($dienst !== '' ? '<span class="zt-e-bereit"></span>' : '') . '</a>';
            }
            $o .= '</div></div>';
        }
        return $o . '</div><p class="zt-leg"><span><i class="u"></i>Praxis geschlossen</span><span><i class="v"></i>Wir vertreten (dunkler = mehrere Praxen)</span><span><i class="f"></i>Feiertag</span><span><i class="s"></i>Sonderöffnung</span>'
            . ($this->ebenen !== null ? '<span class="zt-e-team"><i class="str"></i>Im Team abwesend (Farbe der Person)</span><span class="zt-e-team"><i class="str fr"></i>beantragt</span><span class="zt-e-team"><i class="kn"></i>zu wenig Personal</span><span class="zt-e-lehr"><i class="lp"></i>Lehrpraxis</span>' : '') . ($mitDienst ? '<span class="zt-e-bereit"><i class="be"></i>Bereitschaftsdienst</span>' : '') . '</p>'
            . '<p class="muted small">Einen Tag antippen oder oben „+“ wählen; mit der Maus auch über mehrere Tage ziehen.</p></section>';
    }

    /** Rückweg der Formulare in die gerade gezeigte Ansicht (Jahr, Monat oder Woche), von kalenderSeite gesetzt. */
    private string $zurueck = self::PFAD;
    private const WT = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    private function ebenenChips(bool $dienste = false, bool $bereit = false): string {
        $da = array_filter(['team' => $this->ebenen !== null ? 'Team' : '', 'lehr' => $this->ebenen !== null ? 'Lehrpraxis' : '', 'dienst' => $dienste ? 'Dienste' : '', 'bereit' => $bereit ? 'Bereitschaftsdienst' : '']);
        $o = '';
        foreach ($da as $k => $t) $o .= '<button type="button" class="vg-chip on" data-ebene="' . $k . '" aria-pressed="true">' . $t . '</button>';
        return $o === '' ? '' : '<p class="vg-chips zt-ebenen" data-zt-ebenen><span class="zt-ebenen-titel">Einblenden:</span>' . $o . '</p>';
    }

    /** Umschalter Woche | Monat | Jahr (Reihenfolge und Form in allen Modulen gleich, .zeitwahl); $tag = ein Tag, der in der neuen Ansicht zu sehen sein soll. */
    private function zeitwahl(string $an, string $tag): string {
        $ziel = ['jahr' => self::PFAD . '?ab=' . substr($tag, 0, 7), 'monat' => self::PFAD . '?zeit=monat&amp;ab=' . substr($tag, 0, 7), 'woche' => self::PFAD . '?zeit=woche&amp;woche=' . $tag];
        $o = '<p class="zeitwahl" role="group" aria-label="Zeitraum">';
        foreach (['woche' => 'Woche', 'monat' => 'Monat', 'jahr' => 'Jahr'] as $k => $t) $o .= '<a href="' . $ziel[$k] . '"' . ($k === $an ? ' aria-current="true"' : '') . '>' . $t . '</a>';
        return $o . '</p>';
    }

    /** Kopf einer Zeitansicht, in allen Modulen gleich (.zeitkopf): Titel links, rechts Umschalter und zwei runde Pfeile, „Heute“ nur, wenn heute nicht zu sehen ist. $vor, $nach, $jetzt = Abfrageteil. */
    private function zeitkopf(string $an, string $titel, string $tag, string $vor, string $nach, string $jetzt, array $worte): string {
        $pfeil = static fn(string $q, string $wort, string $symbol): string => '<a class="ib" href="' . self::PFAD . $q . '" title="' . $wort . '" aria-label="' . $wort . '">' . V::icon($symbol) . '</a>';
        return '<div class="zeitkopf"><h2>' . V::h($titel) . '</h2><span class="zeitkopf-knoepfe">' . $this->zeitwahl($an, $tag) . $pfeil($vor, $worte[0], 'zurueck')
            . ($jetzt !== '' ? '<a class="button secondary" href="' . self::PFAD . ($jetzt === '?' ? '' : $jetzt) . '">Heute</a>' : '') . $pfeil($nach, $worte[1], 'weiter') . '</span></div>';
    }

    /** Was an einem Tag in der Praxis gilt: Schließungen, Feiertag, Sonderöffnung, wir vertreten. */
    private function tagLage(string $d): array {
        $o = ['zu' => [], 'f' => '', 's' => [], 'v' => array_column($this->z->vertretenAm($d), 'name')];
        foreach ($this->z->ereignisse() as $e) {
            if ($d < $e['von'] || $d > $e['bis']) continue;
            if ($e['art'] === 'sonder') $o['s'][] = Zeiten::titel($e) . ($e['zeiten'] !== '' ? ' ' . $e['zeiten'] : '');
            else $o['zu'][] = Zeiten::titel($e) . ($e['stunden'] !== '' ? ' (' . Zeiten::stundenText($e['stunden']) . ')' : '');
        }
        foreach ($this->z->feiertagsliste((int)substr($d, 0, 4)) as $t) if ($t['aktiv'] && $t['datum'] === $d) $o['f'] = (string)$t['name'];
        return $o;
    }

    /**
     * Monat als Zeitstrahl (Entwurf B, Wahl des Nutzers 19.12.2026): je Ebene und je Person eine Zeile, je Tag eine Spalte.
     * Die Tageszahlen oben sind anklickbar und überstreichbar wie im Jahreskalender.
     */
    private function monat(string $ab, ?string $von, ?string $bis): string {
        $start = new \DateTimeImmutable($ab . '-01');
        $n = (int)$start->format('t');
        $heute = Zeiten::heute();
        $hier = self::PFAD . '?zeit=monat&amp;ab=' . $ab;
        $mitDienst = $this->z->dienste() !== [];
        $tage = []; $lage = [];
        for ($t = 1; $t <= $n; $t++) { $d = $ab . '-' . sprintf('%02d', $t); $tage[] = $d; $lage[$d] = $this->tagLage($d); }
        $we = static fn(string $d): bool => (int)(new \DateTimeImmutable($d))->format('N') >= 6;
        $eb = $this->ebenen !== null ? Kalenderebenen::tage($this->ebenen, $tage[0], $tage[$n - 1]) : [];
        $zeile = function (string $name, callable $zelle, string $klasse = '') use ($tage, $we): string {
            $o = '<span class="n' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . V::h($name) . '</span>';
            foreach ($tage as $d) $o .= '<span class="d' . ($we($d) ? ' we' : '') . ($klasse !== '' ? ' ' . $klasse : '') . '">' . $zelle($d) . '</span>';
            return $o;
        };
        $balken = static fn(string $kl, string $titel): string => '<i class="' . $kl . '" title="' . V::h($titel) . '"></i>';
        $o = '<section class="card">' . $this->zeitkopf('monat', self::MONATE[(int)$start->format('n')] . ' ' . $start->format('Y'), substr($heute, 0, 7) === $ab ? $heute : $tage[0],
                '?zeit=monat&amp;ab=' . $start->modify('-1 month')->format('Y-m'), '?zeit=monat&amp;ab=' . $start->modify('+1 month')->format('Y-m'), $ab !== substr($heute, 0, 7) ? '?zeit=monat' : '', ['Einen Monat zurück', 'Einen Monat weiter']) . $this->ebenenChips(false, $mitDienst)
            . '<div class="zt-rollen"><div class="zt-zs tage-' . $n . '" data-zt-jahr="' . $hier . '"><span class="n"></span>';
        foreach ($tage as $d) {
            $k = ['t', 'd', 'hd'];
            if ($we($d)) $k[] = 'we';
            if ($d === $heute) $k[] = 'heute';
            if ($von !== null && $d >= $von && $d <= $bis) $k[] = 'sel';
            $o .= '<a class="' . implode(' ', $k) . '" data-d="' . $d . '" href="' . $hier . '&amp;tag=' . $d . '" title="' . self::WT[(int)(new \DateTimeImmutable($d))->format('N') - 1] . ', ' . Zeiten::lang($d) . '">'
                . '<small>' . substr(self::WT[(int)(new \DateTimeImmutable($d))->format('N') - 1], 0, 1) . '</small>' . (int)substr($d, 8, 2) . '</a>';
        }
        $o .= '<span class="g">Praxis</span>'
            . $zeile('Geschlossen', fn($d) => $lage[$d]['zu'] ? $balken('zu', implode(', ', $lage[$d]['zu'])) : ($lage[$d]['f'] !== '' ? $balken('f', $lage[$d]['f']) : ''))
            . $zeile('Wir vertreten', fn($d) => $lage[$d]['v'] ? $balken(trim('vt ' . self::vStufe(count($lage[$d]['v']))), implode(', ', $lage[$d]['v'])) : '');
        if (array_filter($lage, fn($l) => $l['s'] !== [])) $o .= $zeile('Sonderöffnung', fn($d) => $lage[$d]['s'] ? $balken('so', implode(', ', $lage[$d]['s'])) : '');
        if ($mitDienst) $o .= $zeile('Bereitschaftsdienst', fn($d) => ($x = $this->dienstAm($d)) !== '' ? $balken('be', $x) : '', 'zt-e-bereit');
        if ($this->ebenen !== null) {
            $personen = [];
            foreach ($this->ebenen['personen'] as $p) $personen[$p['name']] = $p['login'];
            foreach ($eb as $tag) foreach ([...$tag['team'], ...$tag['offen']] as $z) $personen[$z['name']] ??= $z['login'];
            $o .= '<span class="g zt-e-team">Team</span>';
            $wenig = array_filter(array_combine($tage, array_map(fn(string $d): string => $d >= $heute ? $this->wenig($d) : '', $tage)), 'strlen');
            if ($wenig) $o .= $zeile('Zu wenig Personal', fn($d) => isset($wenig[$d]) ? $balken('kn', $wenig[$d]) : '', 'zt-e-team');
            if (!$personen) $o .= '<span class="leer zt-e-team">In diesem Monat ist niemand als abwesend eingetragen.</span>';
            foreach ($personen as $name => $login) {
                $f = $this->farben[$login] ?? 0;
                $o .= $zeile((string)$name, function (string $d) use ($eb, $name, $f, $we, $balken): string {
                    if ($we($d)) return '';
                    foreach ([...($eb[$d]['team'] ?? []), ...array_map(static fn(array $z): array => ['art' => 'offen'] + $z, $eb[$d]['offen'] ?? [])] as $z) {
                        if ($z['name'] === $name) return $balken(self::BALKEN[$z['art']] . ($f > 0 ? ' pf-' . $f : '') . ($z['halb'] !== '' ? ' halb' : ''),
                            ['urlaub' => 'Urlaub', 'abwesend' => 'abwesend', 'offen' => 'beantragt'][$z['art']] . ($z['halb'] !== '' ? ($z['halb'] === 'vm' ? ', vormittags' : ', nachmittags') : ''));
                    }
                    return '';
                }, 'zt-e-team');
            }
            $lehr = [];
            foreach ($eb as $tag) foreach ($tag['lehr'] as $z) $lehr[$z['name']] = $z['art'];
            if ($lehr) $o .= '<span class="g zt-e-lehr">Lehrpraxis</span>';
            foreach ($lehr as $name => $art) {
                $o .= $zeile($name . ' (' . $art . ')', function (string $d) use ($eb, $name, $we, $balken): string {
                    if ($we($d)) return '';
                    foreach ($eb[$d]['lehr'] ?? [] as $z) if ($z['name'] === $name) return $balken('lp', $z['art']);
                    return '';
                }, 'zt-e-lehr');
            }
        }
        return $o . '</div></div><p class="zt-leg"><span><i class="u"></i>Praxis geschlossen</span><span><i class="f"></i>Feiertag</span><span><i class="v"></i>Wir vertreten (dunkler = mehrere Praxen)</span>'
            . ($this->ebenen !== null ? '<span class="zt-e-team"><i class="str"></i>Urlaub (Farbe der Person), blass = abwesend, nur umrandet = beantragt</span><span class="zt-e-lehr"><i class="lp"></i>Lehrpraxis</span>' : '') . '</p>'
            . '<p class="muted small">Eine Tageszahl antippen oder oben „+“ wählen; mit der Maus auch über mehrere Tage ziehen.</p></section>';
    }

    /**
     * Woche als Zeitraster (Entwurf A, Wahl des Nutzers 19.12.2026): Spalte je Tag, Zeile je halbe Stunde, Sprechzeiten weiß.
     * In dieses Raster kommen später die Patiententermine (docs/PLAN-KALENDER.md, Stufe 4).
     */
    private function wocheRaster(string $montag, ?string $von, ?string $bis): string {
        $heute = Zeiten::heute();
        $hier = self::PFAD . '?zeit=woche&amp;woche=' . $montag;
        $tage = []; $offen = []; $min = 7 * 60; $max = 19 * 60;
        for ($i = 0; $i < 7; $i++) {
            $d = Zeiten::plus($montag, $i);
            $f = [];
            foreach ($this->z->offenAm($d) as $x) { $a = (int)substr($x, 0, 2) * 60 + (int)substr($x, 3, 2); $b = (int)substr($x, 6, 2) * 60 + (int)substr($x, 9, 2); $f[] = [$a, $b]; $min = min($min, intdiv($a, 60) * 60); $max = max($max, (int)ceil($b / 60) * 60); }
            if ($i >= 5 && !$f && !$this->z->sprechAm($d)) continue;   // Wochenende nur, wenn die Praxis dort Sprechzeiten hat
            $tage[] = $d; $offen[$d] = $f;
        }
        $eb = $this->ebenen !== null ? Kalenderebenen::tage($this->ebenen, $montag, Zeiten::plus($montag, 6)) : [];
        $ende = Zeiten::plus($montag, 6);
        // Veröffentlichte Dienste aus dem Dienstplan (Modul Personal): je Tag die Personen in fester Reihenfolge, jede als Balken in ihrer Farbe
        $di = []; $leute = [];
        foreach ($this->ebenen['dienste'] ?? [] as $z) {
            if (!in_array($z['tag'], $tage, true)) continue;
            $di[$z['tag']][$z['name']][] = $z;
            $leute[$z['name']] = $z['login'];
            $min = min($min, intdiv($z['von'], 60) * 60); $max = max($max, (int)ceil($z['bis'] / 60) * 60);
        }
        // Schmale Balken: Anfangsbuchstaben, der ganze Name steht im title und in der Legende
        $kurz = static function (string $name): string {
            $w = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: [], static fn(string $x): bool => !str_ends_with($x, '.')));
            return !$w ? mb_substr($name, 0, 2) : mb_strtoupper(mb_substr($w[0], 0, 1) . (count($w) > 1 ? mb_substr($w[count($w) - 1], 0, 1) : ''));
        };
        $o = '<section class="card">' . $this->zeitkopf('woche', Zeiten::spanne($montag, $tage[count($tage) - 1]) . substr($ende, 0, 4), $heute >= $montag && $heute <= $ende ? $heute : $montag,
                '?zeit=woche&amp;woche=' . Zeiten::plus($montag, -7), '?zeit=woche&amp;woche=' . Zeiten::plus($montag, 7), $heute >= $montag && $heute <= $ende ? '' : '?zeit=woche', ['Eine Woche zurück', 'Eine Woche weiter']) . $this->ebenenChips($di !== [])
            . '<div class="zt-rollen"><div class="zt-wo spalten-' . count($tage) . '" data-zt-jahr="' . $hier . '"><span class="h"></span>';
        foreach ($tage as $d) {
            $l = $this->tagLage($d);
            $k = ['t', 'h'];
            if ($d === $heute) $k[] = 'heute';
            if ($von !== null && $d >= $von && $d <= $bis) $k[] = 'sel';
            $zeilen = '';
            if ($l['f'] !== '') $zeilen .= '<small class="f">' . V::h($l['f']) . '</small>';
            foreach ($l['zu'] as $x) $zeilen .= '<small class="zu">' . V::h($x) . '</small>';
            foreach ($l['s'] as $x) $zeilen .= '<small class="so">' . V::h($x) . '</small>';
            if ($l['v']) $zeilen .= '<small class="' . trim('vt ' . self::vStufe(count($l['v']))) . '">Wir vertreten: ' . V::h(implode(', ', $l['v'])) . '</small>';
            if (isset($eb[$d]) && ($eb[$d]['team'] || $eb[$d]['offen'])) $zeilen .= '<small class="zt-e-team">' . V::h(Kalenderebenen::wortlaut(['lehr' => []] + $eb[$d])) . '</small>';
            if (isset($di[$d])) foreach (Kalenderebenen::knapp(array_merge(...array_values($di[$d])), $offen[$d], $this->ebenen['mindest'] ?? []) as $x) $zeilen .= '<small class="knapp zt-e-dienst">' . V::h($x) . '</small>';
            if (isset($eb[$d]) && $eb[$d]['lehr']) $zeilen .= '<small class="zt-e-lehr">' . V::h(Kalenderebenen::wortlaut(['lehr' => $eb[$d]['lehr']])) . '</small>';
            $o .= '<a class="' . implode(' ', $k) . '" data-d="' . $d . '" href="' . $hier . '&amp;tag=' . $d . '"><b>' . self::WT[(int)(new \DateTimeImmutable($d))->format('N') - 1] . ' ' . V::h(Zeiten::kurz($d)) . '</b>' . $zeilen . '</a>';
        }
        for ($m = $min; $m < $max; $m += 30) {
            $o .= '<span class="z">' . ($m % 60 === 0 ? intdiv($m, 60) . ':00' : '') . '</span>';
            foreach ($tage as $d) {
                $auf = false;
                foreach ($offen[$d] as [$a, $b]) if ($m + 15 >= $a && $m + 15 < $b) $auf = true;
                $balken = '';
                foreach ($di[$d] ?? [] as $name => $bloecke) {
                    $hier = null;
                    foreach ($bloecke as $z) if ($z['von'] < $m + 30 && $z['bis'] > $m && $z['von'] <= $m + 15 && $m + 15 < $z['bis']) $hier = $z;
                    if ($hier === null) { $balken .= '<i></i>'; continue; }
                    $erst = $hier['von'] > $m - 15;
                    $f = $this->farben[$hier['login']] ?? 0;
                    $balken .= '<i class="an' . ($f > 0 ? ' pf-' . $f : '') . ($erst ? ' erst' : '') . ($hier['bis'] <= $m + 45 ? ' letzt' : '') . '" title="' . V::h($name . ' ' . Kalenderebenen::uhr($hier['von']) . '–' . Kalenderebenen::uhr($hier['bis']) . ($hier['platz'] !== '' ? ' · ' . $hier['platz'] : '')) . '">'
                        . ($erst ? V::h($kurz((string)$name)) : '') . '</i>';
                }
                $o .= '<span class="c' . ($auf ? ' o' : '') . ($m % 60 === 0 ? '' : ' hb') . '">' . ($balken !== '' ? '<span class="zt-db zt-e-dienst">' . $balken . '</span>' : '') . '</span>';
            }
        }
        $leg = '';
        foreach ($leute as $name => $login) $leg .= '<span class="zt-e-dienst"><i class="person' . (($this->farben[$login] ?? 0) > 0 ? ' pf-' . $this->farben[$login] : '') . '"></i>' . V::h((string)$name) . '</span>';
        return $o . '</div></div><p class="zt-leg"><span><i class="offen"></i>Sprechzeit</span><span><i class="zuzeit"></i>geschlossen</span>' . $leg . '</p>'
            . ($di !== [] ? '<p class="muted small zt-e-dienst">Balken = veröffentlichte Dienste aus dem Dienstplan; mit der Maus darüber stehen Zeit und Arbeitsplatz.</p>' : '')
            . '<p class="muted small">Tage oben anklicken oder mit der Maus überstreichen zum Eintragen. Patiententermine erscheinen in diesem Raster, sobald T2med die Schnittstelle dafür freigibt.</p></section>';
    }

    /** Rechte Spalte nach einer Auswahl: „Praxis geschlossen“ oder „Wir vertreten“ für den gewählten Zeitraum. */
    private function auswahl(string $von, string $bis, string $ab, bool $wir = false): string {
        $praxistage = 0;
        for ($d = $von; $d <= $bis; $d = Zeiten::plus($d, 1)) if ($this->z->offenAm($d)) $praxistage++;
        $belegt = [];
        foreach ($this->z->ereignisse() as $e) if ($e['art'] !== 'sonder' && $e['von'] <= $bis && $e['bis'] >= $von) $belegt[] = Zeiten::titel($e) . ' ' . Zeiten::spanne($e['von'], $e['bis']);
        $datum = static fn(string $was, string $wert): string => '<label>' . $was . '<input type="date" name="' . strtolower($was) . '" value="' . $wert . '" required></label>';
        $zu = '<label>Art<select name="art">' . implode('', array_map(fn($k) => '<option value="' . $k . '">' . V::h(Zeiten::ARTEN[$k]) . '</option>', Zeiten::SCHLIESSUNGEN)) . '</select></label>'
            . '<div class="zt-reihe zt-zwei">' . $datum('Von', $von) . $datum('Bis', $bis) . '</div>'
            . V::input('titel', 'Bezeichnung (z. B. Winterurlaub)', 'text', '', 'maxlength="80"')
            . V::checkbox('homepage', '1', 'Homepage', true) . V::checkbox('telefon', '1', 'Telefonansage', true) . ($this->google ? V::checkbox('google', '1', 'Google-Unternehmensprofil', true) : '');
        $chips = '';
        foreach ($this->z->praxen() as $p) {
            $chips .= '<label class="zt-chip"><input type="checkbox" name="praxen[]" value="' . V::h($p['id']) . '"><span>' . V::h($p['name']) . ($p['hzv'] ? ' <em>HZV</em>' : '') . '</span></label>';
        }
        $vt = '<div class="zt-reihe zt-zwei">' . $datum('Von', $von) . $datum('Bis', $bis) . '</div><p class="zt-label">Für</p><div class="zt-wahlchips">' . $chips
            . '<input type="text" name="neue_praxis" maxlength="100" placeholder="+ Andere Praxis (Name)" aria-label="Andere Praxis (Name)"></div>'
            . V::input('notiz', 'Notiz (z. B. Schlüssel, Sprechzeiten)', 'text', '', 'maxlength="200"');
        $team = '';
        if ($this->ebenen !== null) {
            $alle = ['team' => [], 'offen' => [], 'lehr' => []];
            foreach (Kalenderebenen::tage($this->ebenen, $von, $bis) as $tag) foreach (['team', 'offen', 'lehr'] as $e) foreach ($tag[$e] as $z) $alle[$e][$z['name'] . '|' . $z['von']] = ['halb' => ''] + $z;
            $w = Kalenderebenen::wortlaut($alle);
            if ($w !== '') $team = '<p class="zt-wahl-team small">In dieser Zeit – ' . V::h($w) . '</p>';
        }
        $dienst = $wir ? '' : $this->bereitschaft(['art' => 'geschlossen', 'von' => $von, 'bis' => $bis]);
        if ($dienst !== '') $dienst = '<div class="zt-teil-zu">' . $dienst . '</div>';
        return '<section class="card zt-wahl"><p class="zt-wahl-kopf">' . V::h(Zeiten::spanne($von, $bis) . substr($bis, 0, 4))
            . ' · ' . $praxistage . ' ' . ($praxistage === 1 ? 'Praxistag' : 'Praxistage') . '</p>' . $team . $dienst
            . '<div class="zt-umschalter" role="radiogroup" aria-label="Was eintragen?"><input type="radio" name="zt-art" id="zt-art-zu"' . ($wir ? '' : ' checked') . '><label for="zt-art-zu">Praxis geschlossen</label>'
            . '<input type="radio" name="zt-art" id="zt-art-vt"' . ($wir ? ' checked' : '') . '><label for="zt-art-vt">Wir vertreten</label></div>'
            . '<div class="zt-teil-zu">' . ($belegt ? '<p class="notice small">Schon eingetragen: ' . V::h(implode(', ', $belegt)) . '</p>' : '')
            . $this->form('schliessen', $zu . '<p><button>Eintragen</button> <a class="button secondary" href="' . $this->zurueck . '">Abbrechen</a></p>')
            . '<p class="muted small">Vertretung, Hinweis und Aushang danach im Eintrag – oder gleich <a href="' . self::PFAD . '?neu=1&amp;von=' . $von . '&amp;bis=' . $bis . '">mit allen Angaben</a>.</p></div>'
            . '<div class="zt-teil-vt">' . $this->form('vertreten', $vt . '<p><button>Eintragen</button> <a class="button secondary" href="' . $this->zurueck . '">Abbrechen</a></p>') . '</div></section>';
    }

    /** Bereitschaftsdienst an Wochenenden und Feiertagen einer Schließung; zählt nicht als Praxistag. Leer ohne eingetragenen Dienst. */
    private function bereitschaft(array $e): string {
        $o = implode('', array_map(fn($b) => '<li>' . V::h(Zeiten::dienstZeile($b, false)) . '</li>', $this->z->bereitschaft($e)));
        if ($n = $this->z->dienstDoppelt($e)) $o .= '<li>Ihr Eintrag bei der Vertretung kann entfallen: ' . V::h(implode(', ', $n)) . ' hat dort ohnehin Bereitschaftsdienst.</li>';
        return $o === '' ? '' : '<div class="zt-bereit small"><strong>Bereitschaftsdienst</strong><ul>' . $o . '</ul></div>';
    }

    /** Rechte Spalte für einen Tag, an dem wir vertreten: je Praxis alle Zeiträume (einzeln entfernen), Notiz. */
    private function vertretenKarte(string $tag, string $ab): string {
        $o = '<section class="card"><div class="zt-titel"><h2>Wir vertreten am ' . V::h(Zeiten::lang($tag)) . '</h2></div>';
        foreach ($this->z->vertretungen() as $v) {
            $da = false;
            foreach ($v['zeitraeume'] as $z) $da = $da || ($tag >= $z['von'] && $tag <= $z['bis']);
            if (!$da || ($p = $this->z->praxis($v['praxis'])) === null) continue;
            $o .= '<h3>' . V::h($p['name']) . ($p['hzv'] ? ' <span class="tag zt-hzv">HZV</span>' : '') . '</h3><ul class="zt-liste">';
            foreach ($v['zeitraeume'] as $z) {
                $o .= '<li class="zt-zr"><span>' . V::h(Zeiten::spanne($z['von'], $z['bis'])) . ($z['bis'] < Zeiten::heute() ? ' <span class="muted">(vorbei)</span>' : '') . '</span>'
                    . $this->form('vertreten-weg', '<input type="hidden" name="id" value="' . V::h($v['id']) . '"><input type="hidden" name="von" value="' . $z['von'] . '"><input type="hidden" name="bis" value="' . $z['bis'] . '">'
                        . '<button class="ib rot" data-loeschen="Zeitraum entfernen?" title="Zeitraum entfernen" aria-label="Zeitraum ' . V::h(Zeiten::spanne($z['von'], $z['bis'])) . ' entfernen">' . V::icon('loeschen') . '</button>', 'inline') . '</li>';
            }
            $o .= '</ul>' . $this->form('vertreten-notiz', '<input type="hidden" name="id" value="' . V::h($v['id']) . '">'
                . V::input('notiz', 'Notiz', 'text', $v['notiz'], 'maxlength="200"') . '<p><button class="secondary small">Notiz speichern</button></p>');
        }
        return $o . '<p><a class="button secondary" href="' . $this->zurueck . '&amp;von=' . $tag . '&amp;bis=' . $tag . '">Für diesen Tag etwas eintragen</a></p></section>';
    }

    /** Startseite und „Als Nächstes“: „Vertretung für 2 Praxen: noch 9 Tage – Dr. Beispiel (4), Praxis Muster (5)“. */
    public static function vertretenText(array $lage): ?array {
        $b = $lage['block'];
        if ($b === null) return null;
        $je = [];
        foreach ($b['je'] as $name => $n) $je[] = $name . ' (' . $n . ')';
        $text = 'Vertretung für ' . count($b['je']) . ' ' . (count($b['je']) === 1 ? 'Praxis' : 'Praxen') . ': ' . ($b['von'] <= Zeiten::heute() ? 'noch ' : '')
            . $b['tage'] . ' ' . ($b['tage'] === 1 ? 'Tag' : 'Tage') . ' – ' . implode(', ', $je);
        $wann = $b['von'] <= Zeiten::heute() ? 'bis ' . Zeiten::kurz($b['bis']) : 'ab ' . Zeiten::kurz($b['von']);
        return ['text' => $text, 'wann' => $wann, 'von' => $b['von']];
    }

    private static function artTag(string $art): string {
        return match ($art) {
            'feiertag' => '<span class="tag warn">Feiertag</span>', 'sonder' => '<span class="tag zt-sonder">Sonderöffnung</span>',
            default => '<span class="tag zt-zu">' . V::h(Zeiten::ARTEN[$art] ?? $art) . '</span>',
        };
    }

    /** Telefonansage, Homepage und Google: steht der Eintrag dort schon? Mit „Anhören“ für die fertige Ansage und dem Weg zum Beheben, wenn etwas fehlt. */
    private function ankunft(array $e): string {
        $o = '';
        foreach ($this->stand?->fuer($e['id']) ?? [] as $z) {
            if ($z['stand'] === 'aus' && $z['text'] === 'nicht gewählt') continue;      // so eingetragen, dazu gibt es nichts zu melden
            $marke = match ($z['stand']) { 'fertig' => 'tag ok', 'fehlt' => 'tag err', 'laeuft' => 'tag warn', default => 'muted small' };
            $o .= '<li><span>' . V::h($z['name']) . '</span><span class="zt-ankunft-stand">'
                . ($z['hoeren'] !== '' ? '<button type="button" class="link zt-hoeren" data-hoeren="' . V::h($z['hoeren']) . '">' . V::icon('abspielen') . '<span>Anhören</span></button>' : '')
                . '<span class="' . $marke . '">' . V::h($z['text']) . '</span>' . ($z['link'] !== '' ? '<a class="small" href="' . V::h($z['link']) . '">Beheben</a>' : '') . '</span></li>';
        }
        return $o === '' ? '' : '<ul class="zt-praxen zt-ankunft" aria-label="Telefonansage, Homepage und Google">' . $o . '</ul>';
    }

    /**
     * Linke Spalte des Kalenders (Wahl des Nutzers 19.12.2026): die nächsten Schließungen als Karten mit Abdeckung – grün = Vertretung zugesagt,
     * gelb = angefragt, rot = offen –, je Praxis der Stand und der Weg zum Anfragen; darunter „Wir vertreten“.
     */
    private function naechste(?string $gewaehlt = null): string {
        $heute = Zeiten::heute();
        $liste = array_values(array_filter($this->z->ereignisse(), fn($e) => $e['bis'] >= $heute && in_array($e['art'], Zeiten::SCHLIESSUNGEN, true)));
        $o = '<section class="card zt-naechste"><div class="kartenkopf"><h2>Nächste Schließungen</h2><a class="small" href="' . self::PFAD . '?ansicht=urlaube" title="Alle Schließungen als Liste">Alle</a></div>';
        if (!$liste) $o .= '<p class="muted leerstand"><span>Keine Schließung eingetragen.</span> <a class="ziel" href="' . self::PFAD . '?neu=1">Schließung eintragen</a> <span>oder im Kalender über die Tage ziehen.</span></p>';
        if ($this->z->feiertage()['land'] === '') $o .= '<p class="small"><a class="ziel" href="' . self::PFAD . '?ansicht=feiertage">Bundesland für Feiertage wählen</a></p>';
        $ohnePraxis = !$this->z->praxen(); $gezeigt = false;         // ohne Vertretungspraxis führt nur die erste offene Karte zum Anlegen
        foreach (array_slice($liste, 0, 6) as $e) {
            $tage = $this->z->praxistageIn($e);
            $anfragen = Zeiten::anfragen($e);
            $gefragt = (bool)array_filter($anfragen, fn($a) => $a['stand'] === 'offen');
            $ok = 0; $offen = [];
            foreach ($tage as $d) {
                $da = false;
                foreach ($e['vertretung'] as $v) if ($d >= $v['von'] && $d <= $v['bis'] && $v['praxen']) { $da = true; break; }
                if ($da) $ok++; else $offen[] = $d;
            }
            $n = count($tage); $fehlt = count($offen);
            $teil = static fn(int $zahl): int => $n > 0 ? (int)round($zahl * 20 / $n) : 0;   // Breite in Zwanzigsteln (Klassen w0 … w20, kein style-Attribut)
            $balken = $n === 0 ? '' : '<div class="zt-deckung" role="img" aria-label="' . $ok . ' von ' . $n . ' Praxistagen vertreten">'
                . ($ok ? '<i class="ok w' . max(1, $teil($ok)) . '"></i>' : '') . ($fehlt ? '<i class="' . ($gefragt ? 'frage' : 'offen') . ' w' . max(1, 20 - ($ok ? max(1, $teil($ok)) : 0)) . '"></i>' : '') . '</div>';
            $stand = $n === 0 ? 'Kein Praxistag betroffen.' : ($fehlt === 0 ? ($n === 1 ? 'Der Praxistag ist vertreten.' : 'Alle ' . $n . ' Praxistage vertreten.')
                : $ok . ' von ' . $n . ' ' . ($n === 1 ? 'Praxistag' : 'Praxistagen') . ' vertreten · <strong class="zt-fehlt">' . ($ok === 0 && !$gefragt ? 'noch nicht angefragt' : V::h(Zeiten::spanne($offen[0], $offen[0])) . ($fehlt > 1 ? ' und ' . ($fehlt - 1) . ' weitere' : '') . ' offen') . '</strong>');
            $zeilen = '';
            $namen = [];
            foreach ($e['vertretung'] as $v) foreach ($v['praxen'] as $pid) $namen[$pid][] = Zeiten::spanne($v['von'], $v['bis']);
            foreach ($namen as $pid => $zr) if (($p = $this->z->praxis((string)$pid)) !== null) {
                $zeilen .= '<li><span>' . V::h($p['name']) . ($p['hzv'] ? ' <span class="tag zt-hzv">HZV</span>' : '') . '</span><span class="tag ok">' . V::h(implode(', ', array_unique($zr))) . '</span></li>';
            }
            foreach ($anfragen as $a) if (!isset($namen[$a['praxis']]) && ($p = $this->z->praxis($a['praxis'])) !== null) {
                $zeilen .= '<li><span>' . V::h($p['name']) . ($p['hzv'] ? ' <span class="tag zt-hzv">HZV</span>' : '') . '</span>'
                    . ($a['stand'] === 'offen' ? '<span class="tag warn">angefragt</span>' : ($a['stand'] === 'nein' ? '<span class="muted small">nicht möglich</span>' : '<span class="tag ok">' . V::h(Zeiten::ANFRAGE_STAND[$a['stand']]) . '</span>')) . '</li>';
            }
            $id = rawurlencode($e['id']);
            $knoepfe = ($fehlt > 0 && !$ohnePraxis ? '<a class="button secondary small" href="' . self::PFAD . '?ansicht=vertretung#u-' . V::h($e['id']) . '">' . ($gefragt || $ok ? 'Offene Tage anfragen' : 'Vertretung anfragen') . '</a> ' : '')
                . ($fehlt > 0 && $ohnePraxis && !$gezeigt ? '<a class="button secondary small" href="' . self::PFAD . '?ansicht=praxen">Vertretungspraxis anlegen</a> ' : '')
                . ($anfragen || $namen ? '<a class="button secondary small" href="' . self::PFAD . '?ansicht=vertretung#u-' . V::h($e['id']) . '">Antwort eintragen</a> ' : '')
                . '<a class="button secondary small" href="' . self::PFAD . '?e=' . $id . '">Ändern</a>';
            $gezeigt = $gezeigt || $fehlt > 0;
            $o .= '<article class="zt-urlaub' . ($gewaehlt === $e['id'] ? ' aktiv' : '') . '" id="k-' . V::h($e['id']) . '"><h3><a href="' . self::PFAD . '?e=' . $id . '">' . V::h(Zeiten::titel($e)) . '</a>'
                . '<small>' . V::h(Zeiten::spanne($e['von'], $e['bis'])) . ($n ? ' · ' . $n . ' ' . ($n === 1 ? 'Praxistag' : 'Praxistage') : '') . '</small></h3>'
                . ($e['stunden'] !== '' ? '<p class="muted small">' . V::h(Zeiten::stundenText($e['stunden'])) . '</p>' : $balken . '<p class="small zt-stand">' . $stand . '</p>')
                . ($zeilen !== '' ? '<ul class="zt-praxen">' . $zeilen . '</ul>' : '') . $this->bereitschaft($e) . $this->ankunft($e) . '<p class="zt-urlaub-knoepfe">' . $knoepfe . '</p></article>';
        }
        if (count($liste) > 6) $o .= '<p class="muted small">' . (count($liste) - 6) . ' weitere unter „Alle“.</p>';
        $o .= '</section>';
        $wir = '';
        foreach ($this->z->vertretungen() as $v) {
            $p = $this->z->praxis($v['praxis']);
            foreach ($v['zeitraeume'] as $z) if ($z['bis'] >= $heute) {
                $wir .= '<li><a href="' . self::PFAD . '?tag=' . $z['von'] . '&amp;ab=' . substr($z['von'], 0, 7) . '">' . V::h($p['name'] ?? 'Praxis') . '</a><span class="muted">' . V::h(Zeiten::spanne($z['von'], $z['bis'])) . '</span></li>';
            }
        }
        return $o . '<section class="card"><div class="kartenkopf"><h2>Wir vertreten</h2><a class="ib haupt" href="' . self::PFAD . '?wir=1" title="Wir vertreten eine andere Praxis" aria-label="Wir vertreten eine andere Praxis">' . V::icon('st:plus') . '</a></div>'
            . ($wir !== '' ? '<ul class="zt-liste zt-wir">' . $wir . '</ul>' : '<p class="muted leerstand">Derzeit vertreten wir keine andere Praxis.</p>') . '</section>';
    }

    // ---- Bearbeiten -------------------------------------------------------------------------------------------------

    private function praxisAuswahl(string $name, string $wert): string {
        $o = '<select name="' . $name . '"><option value="">– keine –</option>';
        foreach ($this->z->praxen() as $p) $o .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $wert ? ' selected' : '') . '>' . V::h($p['name']) . '</option>';
        return $o . '</select>';
    }

    /** Formular für eine Schließung/Sonderöffnung. $e = gespeicherter Eintrag oder Vorgabe für einen neuen. */
    private function bearbeiten(array $e, bool $neu): string {
        $praxen = [];
        foreach ($this->z->praxen() as $p) $praxen[$p['id']] = $p;
        $art = '<label>Art<select name="art">';
        foreach (Zeiten::ARTEN as $k => $v) $art .= '<option value="' . $k . '"' . ($e['art'] === $k ? ' selected' : '') . '>' . V::h($v) . '</option>';
        $art .= '</select></label>';
        $zeilen = [];
        foreach ($e['vertretung'] as $v) foreach ($v['praxen'] as $pid) $zeilen[] = [$v['von'], $v['bis'], $pid];
        $zeilen[] = ['', '', ''];
        if (count($zeilen) === 1) $zeilen[] = ['', '', ''];   // neu: zwei leere Zeilen, sonst eine
        $vt = '<div class="zt-vt" data-zt-vt>';
        foreach ($zeilen as $i => [$a, $b, $pid]) {
            $vt .= '<div class="zt-vzeile"><label class="zt-vp">Vertretungspraxis ' . ($i + 1) . $this->praxisAuswahl('v_praxis[]', $pid) . '</label>'
                . '<label>von<input type="date" name="v_von[]" value="' . V::h($a) . '"></label><label>bis<input type="date" name="v_bis[]" value="' . V::h($b) . '"></label></div>';
        }
        $vt .= '</div><p><button type="button" class="button secondary small mit-icon" data-zt-plus>' . V::icon('st:plus') . 'Weitere Vertretungspraxis</button></p>'
            . '<p class="muted small">'
            . (count($praxen) ? '' : '<strong>Noch keine Vertretungspraxis angelegt.</strong> ') . '<a href="' . self::PFAD . '?ansicht=praxen">Liste der Vertretungspraxen</a></p>';
        $hp = isset($this->nutzer['homepage']); $tel = isset($this->nutzer['telefon']);
        $wo = '<h3>Wo erscheint es?</h3>'
            . V::checkbox('homepage', '1', 'Homepage (Mitteilung; Ort, Farbe und Symbol stellt man im Modul Homepage ein)' . ($hp ? '' : ' – dafür braucht es das Modul Homepage (Einrichtung → Module)'), $e['homepage'])
            . V::checkbox('google', '1', 'Google-Unternehmensprofil (Schließ- bzw. Sondertage)' . ($this->google ? '' : ' – nicht verbunden (Einrichtung → Verbindungen → Google)'), (bool)($e['google'] ?? false))
            . V::checkbox('telefon', '1', 'Telefonansage statt Begrüßung' . ($e['art'] === 'sonder' ? '' : ', Anrufer werden nicht durchgestellt') . ($tel ? '' : ' – dafür braucht es das Modul Telefon (Einrichtung → Module)'), $e['telefon']);
        $titel = $neu ? 'Neue Schließung' : Zeiten::titel($e);
        $o = '<section class="card"><div class="zt-titel"><h2>' . V::h($titel) . '</h2>' . ($neu ? '' : self::artTag($e['art'])) . '</div>'
            . $this->form('ereignis', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($e['id']) . '">')
                . '<div class="zt-reihe">' . $art . V::input('von', 'Von', 'date', $e['von'], 'required') . V::input('bis', 'Bis', 'date', $e['bis']) . '</div>'
                . V::input('titel', 'Bezeichnung (z. B. Weihnachtsurlaub)', 'text', $e['titel'], 'maxlength="80"')
                . V::input('zeiten', 'Geöffnet (nur bei Sonderöffnung, z. B. 08:00-12:00)', 'text', $e['zeiten'], 'maxlength="60"')
                . V::input('stunden', 'Nur stundenweise geschlossen (z. B. 14-18; leer = ganztags; gilt an jedem Tag des Zeitraums)', 'text', (string)($e['stunden'] ?? ''), 'maxlength="60" data-zeiten')
                . '<h3>Vertretung' . V::hilfe('Tragen Sie die Praxen ein, die Sie in dieser Zeit vertreten. Sie erscheinen auf der Homepage, in der Telefonansage und auf dem Aushang. Für Wochenenden und Feiertage kommt der Bereitschaftsdienst von selbst dazu, wenn er unter „Einstellungen“ eingetragen ist. Von und Bis sind mit dem ganzen Zeitraum vorbelegt; vertritt eine Praxis nur an einzelnen Tagen, ändern Sie die Daten in ihrer Zeile.') . '</h3>' . $vt
                . V::input('hinweis', 'Zusätzlicher Hinweis für Homepage und Ansage (freiwillig)', 'text', $e['hinweis'], 'maxlength="200"')
                . $wo
                . '<h3>Urlaub der Mitarbeiter' . V::hilfe('Mit dem Haken trägt das Modul Personal diesen Zeitraum bei allen Mitarbeitern als genehmigten Urlaub ein und zieht die Tage vom Urlaubskonto ab. Gezählt werden nur die Arbeitstage laut Vertrag, bei Teilzeit also nur die Tage, an denen die Person arbeitet. Wer in dieser Zeit schon etwas eingetragen hat (zum Beispiel krank oder Fortbildung), behält das. Ändern oder löschen Sie den Eintrag, zieht Personal nach; vergangene Tage bleiben stehen. Für einzelne Personen streichen Sie den Urlaub unter Personal → Urlaub.') . '</h3>'
                . V::checkbox('personal', '1', 'Bei allen Mitarbeitern in diesem Zeitraum Urlaub eintragen (nur Art „Urlaub“, ganztags; bei Teilzeit nur an den Arbeitstagen)' . (isset($this->nutzer['personal']) ? '' : ' – dafür braucht es das Modul Personal (Einrichtung → Module)'), (bool)($e['personal'] ?? false))
                . $this->aushangFeld($e, $neu) . '<p><button>Speichern</button></p>')
            . ($neu ? '' : $this->druckFormular($e, 'eintrag'));
        // Vorschau: aktualisiert sich beim Tippen (core.js fragt mit aktion=vorschau, nichts wird gespeichert).
        $ve = $e + ['von' => '', 'bis' => ''];
        if ($ve['bis'] === '') $ve['bis'] = $ve['von'];
        $ansage = $ve['von'] !== '' ? '„' . $this->z->ansage($ve, $praxen) . '“' : 'Erscheint, sobald „Von“ eingetragen ist.';
        $hpTitel = Zeiten::titel($ve) . ':'; $hpSatz = $ve['von'] !== '' ? Zeiten::satz($ve) : '';
        $o .= '<div data-zt-vorschau><h3>So hört es der Anrufer</h3><blockquote class="zt-ansage" data-zt-ansage>' . V::h($ansage) . '</blockquote>'
            . '<h3>So steht es auf der Homepage</h3><p><strong data-zt-hptitel>' . V::h($hpTitel) . '</strong> <span data-zt-hpsatz>' . V::h($hpSatz) . '</span></p></div>';
        if (!$neu) {
            $o .= $this->form('ereignis-loeschen', '<input type="hidden" name="id" value="' . V::h($e['id']) . '"><button class="danger" data-loeschen="Eintrag löschen?">Eintrag löschen</button>', 'inline');
        }
        return $o . '</section>';
    }

    /** Lässt sich der Aushang dieses Eintrags am Server drucken (Drucker gewählt und noch eingerichtet, Eintrag nicht vorbei)? */
    private function druckbar(array $e): bool {
        return in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) && $e['bis'] >= Zeiten::heute() && in_array($this->aushang?->einstellungen()['drucker'] ?? '', $this->drucker, true);
    }

    /**
     * „Drucken (n Stück)“ und „Aushang (PDF)“ mit Stand. Der Druckknopf gehört zu druckFormular() (im Eintrag stünde er sonst als Formular im Formular).
     * Schon gedruckt ⇒ Rückfrage.
     */
    private function druckKnoepfe(array $e): string {
        $s = $this->aushang->einstellungen();
        $da = $this->aushang->stempel($e);
        $o = '<p class="zt-senden">';
        if ($this->druckbar($e)) $o .= '<button form="aushang-druck" class="secondary mit-icon" data-druck-gespeichert' . ($da !== '' ? ' data-frage="Schon gedruckt. Noch einmal?"' : '') . ' title="' . V::h('Drucker „' . $s['drucker'] . '“') . '">'
            . V::icon('/verwaltung/drucker') . 'Drucken (' . $s['anzahl'] . ' Stück)</button>';
        $o .= '<a class="button secondary mit-icon" href="' . self::PFAD . '/aushang.pdf?e=' . rawurlencode($e['id']) . '" target="_blank" rel="noopener">' . V::icon('dokument') . 'Aushang (PDF)</a></p>';
        $tag = $s['tage'] > 0 && $da === '' && $e['von'] > Zeiten::heute() ? $this->aushang->drucktag($e, $s['tage']) : null;
        $stand = match (true) {
            $da !== '' => 'Gedruckt' . ((int)$da > 0 ? ' am ' . V::date((int)$da) . ' Uhr' : '') . '.',
            $tag !== null => 'Wird am ' . Zeiten::lang(max($tag, Zeiten::heute())) . ' automatisch gedruckt (' . $s['anzahl'] . ' Stück, Drucker „' . $s['drucker'] . '“).',
            default => '' };
        if ($da === '' && isset($s['gedruckt'][$e['id']])) $stand = trim('Seit dem letzten Druck geändert. ' . $stand);
        return $o . ($stand !== '' ? '<p class="muted small">' . V::h($stand) . '</p>' : '');
    }

    private function druckFormular(array $e, string $zurueck): string {
        if (!$this->druckbar($e)) return '';
        return '<form method="post" action="' . self::PFAD . '" id="aushang-druck">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="aushang-drucken"><input type="hidden" name="id" value="' . V::h($e['id']) . '">'
            . '<input type="hidden" name="zurueck" value="' . $zurueck . '"><input type="hidden" name="gesehen" value="' . V::h($this->aushang->stempel($e)) . '"></form>';
    }

    /** Am Eintrag: Knöpfe „Drucken“ und „Aushang (PDF)“, wann automatisch gedruckt wird, und der eigene Text für diesen Eintrag (leer = Vorlage). */
    private function aushangFeld(array $e, bool $neu): string {
        if ($this->aushang === null || $e['art'] === 'sonder') return '';
        $o = '<h3>Aushang</h3>';
        if (!$neu) {
            $o .= $this->druckKnoepfe($e);
            if (!in_array($this->aushang->einstellungen()['drucker'], $this->drucker, true)) $o .= '<p class="muted small"><a href="' . self::PFAD . '?ansicht=aushang#drucken">Drucker für den Aushang wählen</a>, dann lässt er sich hier mit einem Klick drucken.</p>';
        }
        return $o . '<details class="how"' . (trim((string)($e['aushang'] ?? '')) !== '' ? ' open' : '') . '><summary>Eigener Text für diesen Aushang (leer = Vorlage unter „Aushang“)</summary>'
            . '<textarea name="aushang" rows="8" maxlength="3000" data-platzhalter-ziel>' . V::h((string)($e['aushang'] ?? '')) . '</textarea>'
            . '<p class="muted small">Platzhalter wie in der Vorlage, z. B. {{zeitraum}} oder {{vertretung}}.</p></details>';
    }

    /** Reiter „Aushang“: Vorlage mit Platzhaltern, Schriftgröße, Anzahl, Drucker, automatischer Druck, Vorschau. */
    public function aushangSeite(?string $fehler, ?array $eingabe): string {
        if ($this->aushang === null) return '';
        $s = $eingabe ?? $this->aushang->einstellungen();
        $chips = '';
        foreach (Aushang::PLATZHALTER as $p => $was) $chips .= '<button type="button" class="vg-chip" data-einfuegen="{{' . $p . '}}" title="' . V::h($was) . '">{{' . $p . '}}</button>';
        $tage = '<option value="0">nur von Hand</option>';
        for ($i = 1; $i <= Aushang::MAX_TAGE; $i++) $tage .= '<option value="' . $i . '"' . ((int)$s['tage'] === $i ? ' selected' : '') . '>' . $i . ' Praxisöffnungstag' . ($i > 1 ? 'e' : '') . ' vorher</option>';
        $dr = '<option value="">– Drucker wählen –</option>';
        foreach ($this->drucker as $d) $dr .= '<option value="' . V::h($d) . '"' . ($s['drucker'] === $d ? ' selected' : '') . '>' . V::h($d) . '</option>';
        $naechste = null;
        foreach ($this->z->ereignisse() as $e) if (in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) && $e['bis'] >= Zeiten::heute()) { $naechste = $e; break; }
        return $this->kopf('aushang') . V::error($fehler) . '<div class="zt-grid zt-vorlage"><section class="card"><h2>' . V::heading('Vorlage für den Praxisaushang') . V::hilfe('Gilt für Urlaub, Fortbildung und Schließungen. Kopf mit Praxisname und der Notfallkasten (112, 116 117) stehen immer dabei. '
            . 'Zeile mit „# “ = große Überschrift, „## “ = Zwischenüberschrift, **so** = fett; {{vertretung}} allein in einer Zeile ergibt Kästen je Vertretungspraxis. '
            . 'Zeilen, deren Platzhalter leer bleiben, fallen weg.') . '</h2>'
            . $this->form('aushang', '<div class="vg-chips">' . $chips . '</div><textarea name="vorlage" rows="14" maxlength="3000" data-platzhalter-ziel>' . V::h($s['vorlage']) . '</textarea>'
                . V::checkbox('gross', '1', 'Große Schrift (gut lesbar aus der Ferne)', (bool)$s['gross'])
                . '<h3 id="drucken">Drucken' . V::hilfe('Anzahl und Drucker gelten für jeden Ausdruck des Aushangs, automatisch und von Hand. Automatisch: Gezählt werden nur Tage mit Sprechzeiten (ohne Feiertage und Schließungen). Gedruckt wird morgens am Drucktag; ein später eingetragener Urlaub am nächsten Morgen. Was Sie schon von Hand gedruckt haben, kommt nicht noch einmal; ändert sich danach etwas am Eintrag, wird erneut gedruckt.') . '</h3><div class="zt-reihe zt-weit">'
                . V::input('anzahl', 'Anzahl der Ausdrucke', 'number', (string)$s['anzahl'], 'min="1" max="' . Aushang::MAX_ANZAHL . '" step="1" inputmode="numeric" required')
                . '<label>Drucker<select name="drucker">' . $dr . '</select></label><label>Automatisch<select name="tage">' . $tage . '</select></label></div>'
                . ($this->drucker ? '' : '<p class="muted small"><strong>Noch kein Drucker eingerichtet</strong> (Einrichtung → Drucker → Drucker hinzufügen).</p>')
                . '<p><button>Speichern</button></p>')
            . (($l = $this->aushang->letzte()) ? '<p class="muted small">Zuletzt automatisch: ' . ($l['ok'] ? '<span class="tag ok">✓</span> ' : '<span class="tag err">Fehler</span> ') . V::h($l['meldung']) . ' (' . V::h(V::date($l['zeit'])) . ')</p>' : '')
            . '</section><section class="card"><h2>Vorschau</h2>'
            . ($naechste ? '<p>Mit dem nächsten Eintrag: <strong>' . V::h(Zeiten::titel($naechste)) . '</strong> (' . V::h(Zeiten::spanne($naechste['von'], $naechste['bis'])) . ')</p>'
                . $this->druckKnoepfe($naechste) . $this->druckFormular($naechste, 'aushang')
                : '<p class="muted leerstand">Noch kein Urlaub und keine Schließung eingetragen. Die Vorschau zeigt ein erfundenes Beispiel.</p>')
            . '<p><a class="button secondary" href="' . self::PFAD . '/aushang.pdf?e=beispiel" target="_blank" rel="noopener">Beispiel ansehen</a></p>'
            . '<p class="muted small">Gespeicherte Vorlage; vorher speichern, um Änderungen zu sehen.</p></section></div>';
    }

    public function kalenderSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $heute = Zeiten::heute();
        $dat = static fn(string $k): string => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($q[$k] ?? '')) && checkdate((int)substr((string)$q[$k], 5, 2), (int)substr((string)$q[$k], 8, 2), (int)substr((string)$q[$k], 0, 4)) ? (string)$q[$k] : '';
        $tag = $dat('tag'); $von = $dat('von'); $bis = $dat('bis');
        if ($von !== '' && $bis === '') $bis = $von;
        if ($von !== '' && $bis < $von) [$von, $bis] = [$bis, $von];
        $gewaehlt = null; $rechts = null;
        if (($q['e'] ?? '') !== '') $gewaehlt = $this->z->ereignis((string)$q['e']);
        elseif ($tag !== '') {
            foreach ($this->z->ereignisse() as $e) if ($tag >= $e['von'] && $tag <= $e['bis']) { $gewaehlt = $e; break; }
            if (!$gewaehlt && $this->z->vertretenAm($tag)) $rechts = 'vertreten';
            elseif (!$gewaehlt) { $von = $bis = $tag; }
        }
        $neu = ($q['neu'] ?? '') === '1' || ($eingabe !== null && ($eingabe['id'] ?? '') === '');
        $wir = ($q['wir'] ?? '') === '1' && !$gewaehlt && !$neu;   // „+“ → „Wir vertreten“: Auswahlkarte für heute, Zeitraum dort ändern oder im Kalender ziehen
        if ($wir && $von === '') $von = $bis = $heute;
        $start = $gewaehlt['von'] ?? ($von !== '' ? $von : ($tag !== '' ? $tag : $heute));
        $ab = preg_match('/^\d{4}-\d{2}$/D', (string)($q['ab'] ?? '')) ? (string)$q['ab'] : (preg_match('/^\d{4}-\d{2}$/D', (string)($q['monat'] ?? '')) ? (string)$q['monat'] : substr(min($start, $heute) < $heute ? $start : $heute, 0, 7));
        if ($ab > substr($start, 0, 7) || substr($start, 0, 7) > (new \DateTimeImmutable($ab . '-01'))->modify('+11 month')->format('Y-m')) $ab = substr($start, 0, 7);
        // Ansicht: Jahr (Vorgabe), Monat (Zeitstrahl) oder Woche (Zeitraster); eine Auswahl oder ein Eintrag bestimmt, welcher Monat bzw. welche Woche zu sehen ist.
        $zeit = in_array($q['zeit'] ?? '', ['monat', 'woche'], true) ? (string)$q['zeit'] : 'jahr';
        $fest = $gewaehlt !== null || $von !== '' || $tag !== '';
        $monat = !$fest && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string)($q['ab'] ?? '')) ? (string)$q['ab'] : substr($fest ? $start : $heute, 0, 7);
        if ($fest && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string)($q['ab'] ?? '')) && (string)$q['ab'] >= substr($start, 0, 7) && (string)$q['ab'] <= substr($gewaehlt['bis'] ?? ($bis !== '' ? $bis : $start), 0, 7)) $monat = (string)$q['ab'];
        $wtag = $dat('woche') !== '' && (!$fest || ($dat('woche') <= ($gewaehlt['bis'] ?? ($bis !== '' ? $bis : $start)) && Zeiten::plus($dat('woche'), 6) >= $start)) ? $dat('woche') : ($fest ? $start : $heute);
        $montag = Zeiten::plus($wtag, 1 - (int)(new \DateTimeImmutable($wtag))->format('N'));
        $this->zurueck = $zeit === 'monat' ? self::PFAD . '?zeit=monat&amp;ab=' . $monat : ($zeit === 'woche' ? self::PFAD . '?zeit=woche&amp;woche=' . $montag : self::PFAD . '?ab=' . $ab);
        // Art und Stunden vorbelegt, z. B. aus dem Modul Kalender („Arzt fällt aus“ → „Praxis geschlossen eintragen“); gespeichert wird erst mit „Speichern“
        $art = is_string($q['art'] ?? null) && isset(Zeiten::ARTEN[$q['art']]) ? $q['art'] : 'urlaub';
        $stunden = is_string($q['stunden'] ?? null) && preg_match('/^[0-9:, –-]{1,60}$/uD', $q['stunden']) ? $q['stunden'] : '';
        $leer = ['id' => '', 'art' => $art, 'titel' => '', 'von' => $von !== '' ? $von : $heute, 'bis' => $bis, 'zeiten' => '', 'stunden' => $stunden, 'aushang' => '', 'hinweis' => '',
            'homepage' => true, 'telefon' => true, 'google' => $this->google, 'personal' => false, 'vertretung' => []];
        if ($eingabe !== null || $neu) $teil = $this->bearbeiten($eingabe ?? $leer, $neu);
        elseif ($gewaehlt) $teil = $this->bearbeiten($gewaehlt, false);
        elseif ($rechts === 'vertreten') $teil = $this->vertretenKarte($tag, $ab);
        elseif ($von !== '') $teil = $this->auswahl($von, $bis, $ab, $wir);
        else $teil = '';
        $markVon = $gewaehlt['von'] ?? ($von !== '' ? $von : null);
        $markBis = $gewaehlt['bis'] ?? ($von !== '' ? $bis : null);
        return $this->kopf('') . V::error($fehler) . '<div class="zt-grid zt-kal' . ($zeit !== 'jahr' ? ' zt-weit' : '') . ($teil !== '' ? ' zt-auf' : '') . '"><div>' . $teil . $this->naechste($gewaehlt['id'] ?? null) . '</div><div>'
            . ($zeit === 'monat' ? $this->monat($monat, $markVon, $markBis) : ($zeit === 'woche' ? $this->wocheRaster($montag, $markVon, $markBis) : $this->jahr($ab, $markVon, $markBis))) . '</div></div>';
    }

    // ---- Vertretung anfragen (Matrix Urlaube × Praxen, Entwurf C vom 17.12.2026) -------------------------------------------

    /** Aufträge an den Fragebogen (Kennung → Stand), für die Zellen der Matrix. */
    private array $auftraege = [];

    /** Zelle der Matrix: Stand der Anfrage dieser Praxis für diesen Urlaub, sonst Haken „anfragen“. */
    private function zelle(array $e, array $p, bool $erreichbar): string {
        $a = null;
        foreach (Zeiten::anfragen($e) as $x) if ($x['praxis'] === $p['id']) $a = $x;
        $wert = V::h($e['id'] . '|' . $p['id']);
        $antwort = '<a class="small" href="' . self::PFAD . '?ansicht=vertretung&amp;a=' . rawurlencode($e['id']) . '&amp;p=' . rawurlencode($p['id']) . '#antwort">';
        $haken = static fn(string $text): string => '<label class="zt-frage"><input type="checkbox" name="w[]" value="' . $wert . '" data-zt-weg="' . ($p['email'] !== '' ? 'mail' : 'fax') . '" data-zt-praxis="' . V::h($p['id']) . '"> ' . $text . '</label>';
        $zr = [];
        foreach ($e['vertretung'] as $v) if (in_array($p['id'], $v['praxen'], true)) $zr[] = Zeiten::spanne($v['von'], $v['bis']);
        if ($a === null) {
            if ($zr) return '<span class="tag ok">' . V::h(implode(', ', $zr)) . '</span> ' . $antwort . 'ändern</a>';
            if (!$erreichbar) return '<span class="muted small" title="' . ($p['email'] !== '' ? 'Der E-Mail-Versand ist noch nicht eingerichtet (Einrichtung → Verbindungen → E-Mail).' : 'Für diese Praxis ist weder E-Mail noch Fax eingetragen.') . '">'
                . ($p['email'] !== '' ? 'E-Mail-Versand fehlt' : 'ohne E-Mail/Fax') . '</span> ' . $antwort . 'Antwort eintragen</a>';
            return $haken('anfragen') . ' ' . $antwort . 'Antwort eintragen</a>';
        }
        $neu = ($a['neu'] ?? false) === true ? ' <span class="tag zt-vt">neu</span>' : '';
        if ($a['stand'] === 'offen') {
            $tage = (int)floor((time() - (int)$a['gefragt']) / 86400);
            $job = $this->auftraege[(string)($a['kennung'] ?? '')] ?? null;
            $versand = $job === null ? '' : '<div class="muted small">' . V::h(match ($job['stand']) {
                'wartet' => 'E-Mail wird verschickt …', 'verschickt' => $job['online'] ? 'E-Mail mit Antwortseite verschickt' : 'E-Mail verschickt (Antwort per E-Mail)',
                'fehler' => 'E-Mail nicht verschickt: ' . $job['meldung'], default => '' }) . '</div>';
            return '<span class="tag ' . (($job['stand'] ?? '') === 'fehler' ? 'err' : 'warn') . '">offen' . ($tage > 0 ? ' seit ' . $tage . ($tage === 1 ? ' Tag' : ' Tagen') : '') . '</span> ' . $antwort . 'Antwort eintragen</a>' . $versand
                . ($erreichbar ? '<div>' . $haken('erneut') . '</div>' : '');
        }
        if ($a['stand'] === 'nein') return '<span class="tag err">nein</span>' . $neu . ' ' . $antwort . 'ändern</a>' . ($a['notiz'] !== '' ? '<div class="muted small">' . V::h($a['notiz']) . '</div>' : '');
        return '<span class="tag ok">' . V::h($zr ? implode(', ', $zr) : 'zugesagt') . '</span>' . $neu . ' ' . $antwort . 'ändern</a>' . ($a['notiz'] !== '' ? '<div class="muted small">' . V::h($a['notiz']) . '</div>' : '');
    }

    /** Antwort einer Praxis von Hand eintragen (E-Mail-Antwort, Fax-Bogen, Anruf): ganz, einzelne Praxistage oder nicht möglich. */
    private function antwortKarte(array $e, array $p): string {
        $a = null;
        foreach (Zeiten::anfragen($e) as $x) if ($x['praxis'] === $p['id']) $a = $x;
        $stand = $a['stand'] ?? 'offen';
        $tage = '';
        foreach ($this->z->praxistageIn($e) as $d) {
            $an = $stand === 'ganz' || in_array($d, $a['tage'] ?? [], true);
            $tage .= '<label class="zt-chip"><input type="checkbox" name="tage[]" value="' . $d . '"' . ($an ? ' checked' : '') . '><span>' . V::h(Vertretungsanfrage::tag($d, false)) . '</span></label>';
        }
        $wahl = '';
        foreach (['ganz' => 'Ganz', 'teil' => 'Teilweise', 'nein' => 'Nicht möglich'] as $k => $t) {
            $wahl .= '<input type="radio" name="stand" id="zt-st-' . $k . '" value="' . $k . '"' . ($stand === $k || ($stand === 'offen' && $k === 'ganz') ? ' checked' : '') . '><label for="zt-st-' . $k . '">' . $t . '</label>';
        }
        return '<section class="card zt-antwort" id="antwort"><h2>Antwort von ' . V::h($p['name']) . '</h2><p class="muted">' . V::h(Zeiten::titel($e) . ' · ' . Vertretungsanfrage::zeitraum($e)) . '</p>'
            . $this->form('vertretung-antwort', '<input type="hidden" name="a" value="' . V::h($e['id']) . '"><input type="hidden" name="p" value="' . V::h($p['id']) . '">'
                . '<div class="zt-umschalter zt-drei" role="radiogroup" aria-label="Antwort">' . $wahl . '</div>'
                . '<div class="zt-nur-teil"><p class="zt-label">An diesen Tagen</p><div class="zt-wahlchips">' . $tage . '</div></div>'
                . V::input('notiz', 'Notiz (z. B. „Sprechstunde nur vormittags“)', 'text', (string)($a['notiz'] ?? ''), 'maxlength="300"')
                . '<p><button>Eintragen</button> <a class="button secondary" href="' . self::PFAD . '?ansicht=vertretung">Abbrechen</a></p>')
            . '<p class="muted small">Die Vertretung dieser Praxis im Urlaub wird damit ersetzt; Homepage, Ansage und Aushang nennen sie dann.</p></section>';
    }

    /**
     * Reiter „Vertretung“: Zeilen = unsere kommenden Urlaube (mit Notiz für die Vertretung), Spalten = Vertretungspraxen. Zellen ankreuzen,
     * unten „Anfragen senden“: Praxen mit E-Mail bekommen eine E-Mail im gewählten Ton, Praxen nur mit Fax einen Bogen zum Ankreuzen.
     */
    public function vertretungSeite(array $q, ?string $fehler, Vertretungsanfrage $va, bool $mailBereit, bool $faxModul, string $ich): string {
        $urlaube = $va->urlaube();
        $this->auftraege = $va->auftraege();
        // Spalten: Praxen mit E-Mail oder Fax und solche, die in einem kommenden Urlaub schon vorkommen; die übrigen nur als Hinweis.
        $kommt = [];
        foreach ($urlaube as $e) {
            foreach ($e['vertretung'] as $v) foreach ($v['praxen'] as $pid) $kommt[$pid] = true;
            foreach (Zeiten::anfragen($e) as $a) $kommt[$a['praxis']] = true;
        }
        $alle = $this->z->praxen();
        $praxen = array_values(array_filter($alle, fn($p) => $p['email'] !== '' || $p['fax'] !== '' || isset($kommt[$p['id']])));
        $ohne = count($alle) - count($praxen);
        $ein = $va->einstellungen();
        $o = $this->kopf('vertretung') . V::error($fehler);
        // Nach dem Senden: Fax-Bögen bereit (PDF ansehen, in den Fax-Ausgang von Dokumente legen)
        $faxe = array_filter(explode(',', (string)($q['fax'] ?? '')), fn($x) => $x !== '' && $this->z->praxis($x) !== null);
        if ($faxe) {
            $o .= '<section class="card"><h2>Fax-Bögen bereit</h2><ul class="zt-liste">';
            foreach ($faxe as $pid) {
                $p = $this->z->praxis($pid);
                $pdf = self::PFAD . '/vertretung.pdf?p=' . rawurlencode($pid);
                $o .= '<li class="zt-zr"><span><strong>' . V::h($p['name']) . '</strong> <span class="muted">Fax ' . V::h($p['fax']) . '</span></span><span>'
                    . '<a class="button secondary small" href="' . V::h($pdf) . '" target="_blank" rel="noopener">Bogen ansehen</a> '
                    . ($faxModul ? '<button type="button" class="small" data-zt-fax="' . V::h($pdf) . '" data-nummer="' . V::h($p['fax']) . '" data-name="' . V::h($p['name']) . '" data-csrf="' . V::h($this->csrf) . '">In den Fax-Ausgang</button>' : '')
                    . '</span></li>';
            }
            $o .= '</ul>' . ($faxModul ? '' : '<p class="muted small">Zum Faxen aus Praxisherz braucht es das Modul Dokumente (Einrichtung → Module); sonst den Bogen drucken und faxen.</p>') . '</section>';
        }
        if (($q['a'] ?? '') !== '' && ($e = $this->z->ereignis((string)$q['a'])) !== null && ($p = $this->z->praxis((string)($q['p'] ?? ''))) !== null) $o .= $this->antwortKarte($e, $p);
        $o .= '<section class="card"><h2>Vertretung für unsere Urlaube anfragen</h2>';
        if (!$urlaube) return $o . '<p class="muted leerstand">Keine kommenden Urlaube. Im <a href="' . self::PFAD . '">Kalender</a> Tage überstreichen und „Praxis geschlossen“ wählen.</p></section>';
        if (!$praxen) return $o . '<p class="muted leerstand">Noch keine Vertretungspraxis mit E-Mail oder Fax. Unter <a href="' . self::PFAD . '?ansicht=praxen">Einstellungen → Vertretungspraxen</a> anlegen (mit E-Mail oder Fax).</p></section>';
        $kopf = '<tr><th>Urlaub</th>';
        foreach ($praxen as $p) {
            $kopf .= '<th>' . V::h($p['name']) . ($p['hzv'] ? ' <span class="tag zt-hzv">HZV</span>' : '') . '<div class="zt-wege">'
                . ($p['email'] !== '' ? '<span title="E-Mail">' . V::icon('mail') . '</span>' : '') . ($p['fax'] !== '' ? '<span title="Fax">' . V::icon('fax') . '</span>' : '') . '</div></th>';
        }
        $kopf .= '<th>Abgedeckt</th></tr>';
        $zeilen = '';
        foreach ($urlaube as $e) {
            $ab = $this->z->abgedeckt($e);
            $zeilen .= '<tr id="u-' . V::h($e['id']) . '"><td><a href="' . self::PFAD . '?e=' . rawurlencode($e['id']) . '"><strong>' . V::h(Zeiten::titel($e)) . '</strong></a> ' . V::h(Zeiten::spanne($e['von'], $e['bis']))
                . '<input type="text" name="notiz[' . V::h($e['id']) . ']" value="' . V::h((string)($e['vnotiz'] ?? '')) . '" maxlength="200" placeholder="Notiz für die Vertretung …" aria-label="Notiz für die Vertretung">' . $this->bereitschaft($e) . '</td>';
            foreach ($praxen as $p) $zeilen .= '<td data-t="' . V::h($p['name']) . '">' . $this->zelle($e, $p, ($p['email'] !== '' && $mailBereit) || $p['fax'] !== '') . '</td>';
            $zeilen .= '<td data-t="Abgedeckt"><strong class="' . ($ab['von'] > 0 && $ab['tage'] >= $ab['von'] ? 'zt-voll' : '') . '">' . $ab['tage'] . '/' . $ab['von'] . '</strong></td></tr>';
        }
        $o .= $this->form('vertretung-senden', '<div class="tabelle-scroll"><table class="zt-tab zt-matrix">' . $kopf . $zeilen . '</table></div>'
            . '<div class="zt-reihe"><label>Absender (Ihr Name)<input type="text" name="absender" maxlength="80" required value="' . V::h($ein['absender'] !== '' ? $ein['absender'] : $ich) . '"></label>'
            . '<label>Antwort per Fax an (unsere Nummer)<input type="tel" name="fax" maxlength="40" value="' . V::h($ein['fax']) . '" placeholder="030 1234567"></label>'
            . '<label>Antwort erbeten in<select name="tage">' . implode('', array_map(fn($t) => '<option value="' . $t . '"' . ($ein['tage'] === $t ? ' selected' : '') . '>' . $t . ' Tagen</option>', [7, 14, 21, 28])) . '</select></label></div>'
            . '<p class="zt-senden"><button class="mit-icon" data-zt-senden>' . V::icon('senden') . '<span>Gewählte anfragen</span></button> '
            . V::hilfe('Jede Praxis bekommt eine Anfrage mit allen ihren Urlauben – per E-Mail, wenn eingetragen, sonst einen Fax-Bogen zum Ankreuzen. Kein Stempel nötig, nur der Name.') . '</p>'
            . ($mailBereit ? '' : '<p class="muted small">Der E-Mail-Versand ist noch nicht eingerichtet: Einrichtung → Verbindungen → E-Mail.</p>')
            . '<p class="muted small">Nur die Notizen speichern: ohne Haken auf „Gewählte anfragen“ klicken.'
            . ($ohne ? ' ' . $ohne . ($ohne === 1 ? ' Vertretungspraxis ohne E-Mail und Fax ist' : ' Vertretungspraxen ohne E-Mail und Fax sind') . ' ausgeblendet (<a href="' . self::PFAD . '?ansicht=praxen">Vertretungspraxen</a>).' : '') . '</p>');
        $o .= '</section>';
        $this->z->antwortenGesehen();   // Marke „neu“ einmal gezeigt
        // Anschreiben je Praxis ansehen (Ton steht bei der Praxis)
        $o .= '<details class="fold"><summary><h2>So klingt die Anfrage</h2></summary>';
        foreach ($praxen as $p) {
            $b = $va->brief($p, $urlaube, $p['email'] !== '' ? 'mail' : 'fax', $ein['absender'] !== '' ? $ein['absender'] : $ich, Zeiten::plus(Zeiten::heute(), $ein['tage']), '(Ihre Praxis)', $ein['fax']);
            $o .= '<h3>' . V::h($p['name']) . ' <span class="muted small">' . V::h(Zeiten::STILE[$p['stil']] ?? '') . '</span></h3><pre class="zt-brief">' . V::h($b['betreff'] . "\n\n" . $b['text']) . '</pre>';
        }
        return $o . '<p class="muted small">Den Ton ändern Sie bei der jeweiligen Praxis (Praxis → Öffnungszeiten → Vertretungspraxen). Die Liste zeigt alle kommenden Urlaube; gesendet werden nur die angekreuzten.</p></details>';
    }

    // ---- Urlaube (Liste aller Schließungen) ---------------------------------------------------------------------------

    /** Reiter „Urlaube“: alle Urlaube, Fortbildungen, Schließungen und Sonderöffnungen als Liste, kommende zuerst; vergangene (60 Tage) zum Aufklappen. */
    public function urlaubeSeite(bool $nurLesen = false): string {
        $heute = Zeiten::heute();
        $kommend = $vorbei = [];
        foreach ($this->z->ereignisse() as $e) {
            if ($e['bis'] >= $heute) $kommend[] = $e; else $vorbei[] = $e;
        }
        $zeile = function (array $e) use ($heute, $nurLesen): string {
            $praxen = [];
            foreach ($e['vertretung'] ?? [] as $v) foreach ($v['praxen'] as $pid) if (($p = $this->z->praxis($pid)) !== null) $praxen[] = $p['name'];
            $tage = (int)((new \DateTimeImmutable($e['bis']))->diff(new \DateTimeImmutable($e['von']))->days) + 1;
            $jetzt = $e['von'] <= $heute && $e['bis'] >= $heute;
            return '<tr><td>' . self::artTag($e['art']) . ($jetzt ? ' <span class="tag ok">läuft</span>' : '') . '</td>'
                . '<td>' . ($nurLesen ? '' : '<a href="' . self::PFAD . '?e=' . V::h(rawurlencode($e['id'])) . '">') . V::h($e['titel'] !== '' ? $e['titel'] : (Zeiten::ARTEN[$e['art']] ?? $e['art'])) . ($nurLesen ? '' : '</a>') . '</td>'
                . '<td>' . V::h(Zeiten::spanne($e['von'], $e['bis'])) . ($e['stunden'] !== '' ? '<div class="muted small">' . V::h(Zeiten::stundenText($e['stunden'])) . '</div>' : '') . '</td>'
                . '<td>' . $tage . ' ' . ($tage === 1 ? 'Tag' : 'Tage') . '</td>'
                . '<td>' . ($praxen ? V::h(implode(', ', array_unique($praxen))) : '<span class="muted">–</span>') . $this->bereitschaft($e) . '</td></tr>';
        };
        $tabelle = static fn(array $liste): string => '<div class="tabelle-scroll"><table><tr><th>Art</th><th>Bezeichnung</th><th>Zeitraum</th><th>Dauer</th><th>Vertretung</th></tr>'
            . implode('', array_map($zeile, $liste)) . '</table></div>';
        $o = ($nurLesen ? '' : $this->kopf('urlaube')) . '<section class="card"><h2>Urlaube und Schließungen</h2>';
        $o .= $kommend ? $tabelle($kommend) : '<p class="muted leerstand">Nichts geplant.' . ($nurLesen ? '' : ' <a class="ziel" href="' . self::PFAD . '?neu=1">Schließung eintragen</a>') . '</p>';
        $o .= '<p class="muted small">' . ($nurLesen ? 'Eintragen und ändern dürfen Mitarbeiter mit dem Recht „Öffnungszeiten“ (Einrichtung → Benutzer und Gruppen).'
            : 'Eintrag anklicken zum Ändern oder Löschen. Feiertage stehen unter „Einstellungen“.') . '</p></section>';
        if ($vorbei) $o .= '<details class="fold card"><summary>Vergangen (' . count($vorbei) . ')</summary>' . $tabelle(array_reverse($vorbei)) . '</details>';
        return $o;
    }

    // ---- Regelmäßige Zeiten -----------------------------------------------------------------------------------------

    /**
     * Regelmäßige Zeiten (Entwurf A, Wahl des Nutzers): freie Eingabe wie „8-12, 13-16 uhr“, beim Verlassen des Feldes einheitlich
     * umgeschrieben (core.js, data-zeiten); je Tag „Kopieren“ auf andere Tage, wahlweise mit Telefonzeiten. Ohne JavaScript prüft der Server.
     */
    public function wocheSeite(?string $fehler, ?array $eingabe): string {
        $w = $eingabe ?? $this->z->woche();
        $kurz = ['mo' => 'Mo', 'di' => 'Di', 'mi' => 'Mi', 'do' => 'Do', 'fr' => 'Fr', 'sa' => 'Sa', 'so' => 'So'];
        $feld = fn(string $art, string $k, string $name, string $leer) => '<input name="' . $art . '[' . $k . ']" value="' . V::h($w[$art][$k] ?? '') . '" placeholder="' . $leer
            . '" aria-label="' . V::h(($art === 'sprech' ? 'Sprechzeiten ' : 'Telefonzeiten ') . $name) . '" data-zeiten data-tag="' . $k . '" data-art="' . $art . '"><span class="zt-hinweis" aria-live="polite"></span>';
        $t = '<table class="zt-tab zt-woche"><tr><th>Tag</th><th>Sprechzeiten</th><th>Telefonzeiten</th><th><span class="sr-only">Kopieren</span></th></tr>';
        foreach (Zeiten::TAGE as $k => $name) {
            $ziele = '';
            foreach ($kurz as $z => $kz) if ($z !== $k) $ziele .= '<label class="zt-chip"><input type="checkbox" value="' . $z . '" data-kopie-ziel> ' . $kz . '</label>';
            $t .= '<tr><th scope="row">' . V::h($name) . '</th><td data-t="Sprechzeiten">' . $feld('sprech', $k, $name, 'geschlossen') . '</td><td data-t="Telefonzeiten">' . $feld('telefon', $k, $name, 'wie Sprechzeiten') . '</td>'
                . '<td><details class="zt-kopie" data-kopie="' . $k . '"><summary title="Zeiten auf andere Tage kopieren">' . V::icon('kopieren') . '<span>Kopieren</span></summary><div class="zt-kopie-fenster"><strong>' . V::h($name) . ' übertragen auf</strong>'
                . '<div class="zt-chips">' . $ziele . '</div><label class="check"><input type="checkbox" data-kopie-telefon checked> mit Telefonzeiten</label>'
                . '<p class="zt-kopie-knoepfe"><button type="button" data-kopie-los>Übertragen</button> <button type="button" class="secondary" data-kopie-zu>Abbrechen</button></p></div></details></td></tr>';
        }
        $t .= '</table>';
        return $this->kopf('woche') . V::error($fehler) . '<section class="card"><h2>Regelmäßige Zeiten</h2><p class="muted hilfe-zeile">Einfach tippen, z. B. <strong>8-12, 13-16 Uhr</strong>'
            . V::hilfe('Praxisherz schreibt die Zeit beim Verlassen des Feldes einheitlich um. Mit „Kopieren“ übernehmen Sie die Zeiten eines Tages auf andere Tage; gespeichert wird erst mit „Speichern“. '
            . 'Sprechzeiten leer = geschlossen. Telefonzeiten leer = wie Sprechzeiten; außerhalb der Telefonzeiten nimmt das Sprachmenü nur Anliegen auf.') . '</p>'
            . $this->form('woche', $t . '<p><button>Speichern</button></p>') . '</section>' . $this->terminzeitenKarte();
    }

    /** Terminzeiten des Kalenders: nur anzeigen, ein Klick öffnet dort genau diese Terminart. */
    private function terminzeitenKarte(): string {
        if ($this->terminzeiten === null) return '';
        $o = '';
        foreach ($this->terminzeiten as $a) $o .= '<li><a href="/kalender/einstellungen?art=' . rawurlencode($a['kennung']) . '#zeiten"><span class="zt-term-ico' . ($a['farbe'] ? ' pf-' . $a['farbe'] : '') . '">' . V::icon($a['symbol']) . '</span>'
            . '<span class="t"><strong>' . V::h($a['name']) . '</strong><small>' . V::h(Terminzeiten::text($a['tage']) ?: 'noch keine Zeiten') . '</small></span><span class="d">' . $a['dauer'] . ' Min.</span></a></li>';
        return '<section class="card" id="terminzeiten"><div class="kartenkopf"><h2>Terminzeiten</h2><a class="button secondary mit-icon" href="/kalender/einstellungen#zeiten">' . V::icon('bearbeiten') . 'Zeiten und Dauer ändern</a></div>'
            . ($o !== '' ? '<ul class="zt-termine">' . $o . '</ul>' : '<p class="leerstand">Noch keine Terminart.</p>') . '<p class="muted">Gespeichert nur im Kalender.</p></section>';
    }

    // ---- Feiertage (Teil aus Entwurf A) -----------------------------------------------------------------------------

    public function feiertageSeite(array $q, ?string $fehler): string {
        $f = $this->z->feiertage();
        $jahrJetzt = (int)substr(Zeiten::heute(), 0, 4);
        $jahr = (int)($q['jahr'] ?? $jahrJetzt);
        if ($jahr < $jahrJetzt || $jahr > $jahrJetzt + Zeiten::JAHRE - 1) $jahr = $jahrJetzt;
        $land = '<label>Bundesland<select name="land"><option value="">– bitte wählen –</option>';
        foreach (Feiertage::LAENDER as $k => $v) $land .= '<option value="' . $k . '"' . ($f['land'] === $k ? ' selected' : '') . '>' . V::h($v) . '</option>';
        $land .= '</select></label>';
        $jahre = '<p class="zt-jahre"><span class="zeitwahl" role="group" aria-label="Jahr">';
        for ($j = $jahrJetzt; $j < $jahrJetzt + Zeiten::JAHRE; $j++) $jahre .= '<a href="' . self::PFAD . '?ansicht=feiertage&amp;jahr=' . $j . '"' . ($j === $jahr ? ' aria-current="true"' : '') . '>' . $j . '</a>';
        $jahre .= '</span></p>';
        $liste = '';
        if ($f['land'] !== '') {
            $liste = '<ul class="zt-feiertage">';
            foreach ($this->z->feiertagsliste($jahr) as $t) {
                $liste .= '<li class="' . ($t['aktiv'] ? '' : 'aus') . '"><input type="hidden" name="gezeigt[]" value="' . V::h($t['id']) . '"><label class="check"><input type="checkbox" name="haken[]" value="' . V::h($t['id']) . '"'
                    . ($t['aktiv'] ? ' checked' : '') . '> <span class="d">' . Zeiten::lang($t['datum']) . '</span> <span class="n">' . V::h($t['name']) . '</span>'
                    . ($t['hinweis'] !== '' ? ' <small class="muted">(' . V::h($t['hinweis']) . ')</small>' : '') . '</label></li>';
            }
            $liste .= '</ul>';
        }
        $optionen = V::checkbox('f_telefon', '1', 'An Feiertagen Ansage am Telefon (statt Begrüßung, mit Bereitschaftsdienst 116 117)', $f['telefon'])
            . V::checkbox('f_homepage', '1', 'Feiertage auf der Homepage ankündigen', $f['homepage'])
            . V::checkbox('f_google', '1', 'Feiertage im Google-Unternehmensprofil als geschlossen eintragen', $f['google']);
        return $this->kopf('feiertage') . V::error($fehler) . '<section class="card"><h2>' . V::heading('Feiertage') . V::hilfe('Haken = Praxis an diesem Tag geschlossen. Die Wahl gilt für jedes Jahr (z. B. Rosenmontag immer zu). Gesetzliche Feiertage sind vorgewählt; regionale Feiertage, Brückentage, Heiligabend und Silvester bitte selbst anhaken. '
            . 'Liegt ein Feiertag in einem Urlaub, gilt die Ansage des Urlaubs.') . '</h2><p class="muted">Haken = Praxis an diesem Tag geschlossen.</p>' . $jahre
            . $this->form('feiertage', '<input type="hidden" name="jahr" value="' . $jahr . '">' . $land . ($f['land'] === '' ? '<p class="muted">Nach dem Speichern erscheinen die Feiertage des Landes.</p>' : '')
                . $liste . $optionen . '<p><button>Speichern</button></p>') . '</section>';
    }

    // ---- Ärztlicher Bereitschaftsdienst (für die Öffnungszeiten-Karte der Homepage) ------------------------------------

    public function dienstSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $bearb = ($q['d'] ?? '') !== '' ? $this->z->dienst((string)$q['d']) : null;
        $d = $eingabe ?? $bearb ?? ['id' => '', 'wann' => 'mi', 'datum' => '', 'jaehrlich' => false, 'von' => '13:00', 'bis' => '19:00', 'praxis' => ''];
        $neu = ($d['id'] ?? '') === '';
        $praxen = [];
        foreach ($this->z->praxen() as $p) $praxen[$p['id']] = $p;
        $o = $this->kopf('dienst') . V::error($fehler) . '<div class="zt-grid zt-breit"><div><section class="card"><div class="kartenkopf"><h2>Ärztlicher Bereitschaftsdienst</h2>' . V::hilfe('Erscheint auf der Homepage außerhalb der Sprechzeiten (Öffnungszeiten-Karte). Jede Woche gleich; an Feiertagen oder einzelnen Tagen abweichend. '
            . 'Ein Eintrag mit Datum ersetzt an diesem Tag alle anderen. In Bayern haben die Bereitschaftspraxen am 24.12. und 31.12. meist Feiertagszeiten (116117.de). Tragen Sie beide Tage mit Datum ein und setzen Sie den Haken „Jedes Jahr wiederholen“. Bei Urlaub und Schließungen steht der Dienst für Wochenenden und Feiertage von selbst auf Homepage und Aushang und in der Telefonansage.') . '<a class="ib haupt" href="' . self::PFAD . '?ansicht=dienst" title="Eintrag hinzufügen" aria-label="Eintrag hinzufügen">' . V::icon('plus') . '</a></div>';
        $liste = $this->z->dienste();
        if (!$liste) $o .= '<p class="muted leerstand">Noch kein Bereitschaftsdienst eingetragen. Außerhalb der Sprechzeiten steht dann nur der Hinweis unten.</p>';
        else {
            $o .= '<table class="zt-tab zt-dienste"><tr><th>Wann</th><th>Zeit</th><th>Praxis</th><th></th></tr>';
            foreach ($liste as $x) {
                $p = $praxen[$x['praxis']] ?? null;
                $o .= '<tr><td>' . V::h(Zeiten::wannText($x['wann'], $x['datum'], $x['jaehrlich'])) . '</td><td>' . V::h($x['von'] . '–' . $x['bis']) . ($x['bis'] <= $x['von'] ? ' <span class="muted">(bis Folgetag)</span>' : '')
                    . '</td><td>' . ($p ? V::h($p['name']) . ($p['telefon'] !== '' ? '<br><span class="muted">' . V::h($p['telefon']) . '</span>' : '') : '<span class="muted">Praxis fehlt</span>') . '</td>'
                    . '<td><a class="ib" href="' . self::PFAD . '?ansicht=dienst&amp;d=' . rawurlencode($x['id']) . '" title="Bearbeiten" aria-label="Eintrag bearbeiten">' . V::icon('bearbeiten') . '</a></td></tr>';
            }
            $o .= '</table>';
        }
        $o .= $this->form('notdienst', V::input('notdienst', 'Hinweis unter der Karte (immer sichtbar; leer = keiner)', 'text', $this->z->notdienst(), 'maxlength="160"') . '<p><button class="secondary">Hinweis speichern</button></p>')
            . '</section></div><div><section class="card"><div class="kartenkopf"><h2>' . ($neu ? 'Neuer Eintrag' : 'Eintrag ändern') . '</h2>' . V::hilfe('Liegt „Bis“ vor „Von“, dauert der Dienst über Nacht bis zum nächsten Tag.') . '</div>';
        $wann = '<label>Wann<select name="wann">';
        foreach ([...array_keys(Zeiten::TAGE), 'feiertag', 'datum'] as $w) $wann .= '<option value="' . $w . '"' . ($d['wann'] === $w ? ' selected' : '') . '>' . V::h(Zeiten::wannText($w)) . '</option>';
        $wann .= '</select></label>';
        $auswahl = '<label>Praxis<select name="praxis" required><option value="">Bitte wählen</option>';
        foreach ($praxen as $p) $auswahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $d['praxis'] ? ' selected' : '') . '>' . V::h($p['name'] . ($p['telefon'] !== '' ? ' · ' . $p['telefon'] : '')) . '</option>';
        $auswahl .= '</select></label>';
        $o .= $this->form('dienst', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($d['id']) . '">') . $wann
            . '<div class="zt-nur-datum">' . V::input('datum', 'Datum', 'date', $d['datum']) . V::checkbox('jaehrlich', '1', 'Jedes Jahr wiederholen', !empty($d['jaehrlich'])) . '</div>'
            . '<div class="zt-reihe zt-zwei">' . V::input('von', 'Von', 'time', $d['von'], 'required') . V::input('bis', 'Bis', 'time', $d['bis'], 'required') . '</div>'
            . ($praxen ? $auswahl : '<p class="muted"><strong>Noch keine Vertretungspraxis angelegt.</strong></p>')
            . '<p class="muted small">Praxen pflegt man unter <a href="' . self::PFAD . '?ansicht=praxen">Vertretungspraxen</a>.</p><p><button>Speichern</button></p>');
        if (!$neu) $o .= $this->form('dienst-loeschen', '<input type="hidden" name="id" value="' . V::h($d['id']) . '"><button class="danger" data-loeschen="Eintrag löschen?">Eintrag löschen</button>', 'inline');
        return $o . '</section></div></div>';
    }

    // ---- Vertretungspraxen ------------------------------------------------------------------------------------------

    public function praxenSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $bearb = ($q['p'] ?? '') !== '' ? $this->z->praxis((string)$q['p']) : null;
        $p = $eingabe ?? $bearb ?? ['id' => '', 'name' => '', 'strasse' => '', 'ort' => '', 'telefon' => '', 'zusatz' => '', 'email' => '', 'fax' => '', 'hzv' => false, 'stil' => 'kollegial', 'anrede' => '', 'vz' => ''];
        $feste = FesteEintraege::alle();
        $vz = isset($feste[$p['vz'] ?? '']) ? (string)$p['vz'] : '';
        $neu = ($p['id'] ?? '') === '';
        $o = $this->kopf('praxen') . V::error($fehler) . '<div class="zt-grid zt-vorlage"><div><section class="card"><div class="kartenkopf"><h2>Vertretungspraxen</h2>' . '<a class="ib haupt" href="' . self::PFAD . '?ansicht=praxen" title="Praxis hinzufügen" aria-label="Praxis hinzufügen">' . V::icon('plus') . '</a></div>';
        $alle = $this->z->praxen();
        if (!$alle) $o .= '<p class="muted leerstand">Noch keine Praxis angelegt.</p>';
        else {
            $o .= '<ul class="zt-liste">';
            foreach ($alle as $x) $o .= '<li><a href="' . self::PFAD . '?ansicht=praxen&amp;p=' . rawurlencode($x['id']) . '">' . V::h($x['name']) . '</a> <span class="muted">' . V::h(implode(', ', array_filter([$x['ort'], $x['telefon'], $x['email'] !== '' ? 'E-Mail' : '', $x['fax'] !== '' ? 'Fax' : '']))) . ($x['hzv'] ? ' <span class="tag zt-hzv">HZV</span>' : '') . '</span></li>';
            $o .= '</ul>';
        }
        $o .= '</section></div><div><section class="card"><h2>' . ($neu ? 'Praxis anlegen' : V::h($p['name'])) . '</h2>'
            . $this->form('praxis', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($p['id']) . '">')
                . self::festWahl($feste, $vz)
                . V::input('name', 'Name', 'text', $p['name'], 'maxlength="100" required placeholder="Praxis Dr. med. Erika Beispiel"')
                . V::input('strasse', 'Straße und Hausnummer', 'text', $p['strasse'], 'maxlength="80"') . V::input('ort', 'PLZ und Ort', 'text', $p['ort'], 'maxlength="80"')
                . V::input('telefon', 'Telefon (wird angesagt)', 'tel', $p['telefon'], 'maxlength="40"')
                . V::input('zusatz', 'Zusatz für die Homepage (z. B. Sprechzeiten)', 'text', $p['zusatz'], 'maxlength="120"')
                . '<p class="muted">Für Vertretungsanfragen (nicht auf der Homepage):</p>'
                . V::input('email', 'E-Mail', 'email', (string)($p['email'] ?? ''), 'maxlength="120" placeholder="praxis@example.org"')
                . V::input('fax', 'Fax', 'tel', (string)($p['fax'] ?? ''), 'maxlength="40" placeholder="030 1234570"')
                . '<label class="check"><input type="checkbox" name="hzv" value="1"' . (!empty($p['hzv']) ? ' checked' : '') . '> HZV-Vertretung: unsere HZV-Patienten gehen in der Vertretung hierhin</label>'
                . '<label>Ton der Anfrage<select name="stil">' . implode('', array_map(fn($k, $t) => '<option value="' . $k . '"' . (($p['stil'] ?? 'kollegial') === $k ? ' selected' : '') . '>' . V::h($t) . '</option>', array_keys(Zeiten::STILE), Zeiten::STILE)) . '</select></label>'
                . V::input('anrede', 'Anrede (nur beim persönlichen Ton)', 'text', (string)($p['anrede'] ?? ''), 'maxlength="80" placeholder="Liebe Erika"')
                . '<p><button>Speichern</button></p>');
        if (!$neu) $o .= $this->form('praxis-loeschen', '<input type="hidden" name="id" value="' . V::h($p['id']) . '"><button class="danger" data-loeschen="Praxis löschen?">Praxis löschen</button>', 'inline');
        return $o . '</section></div></div>';
    }

    /** Auswahl eines festen Eintrags aus dem Verzeichnis (core.js füllt und sperrt damit Name, Telefon, Fax und E-Mail; der Server übernimmt sie ohnehin von dort). */
    private static function festWahl(array $feste, string $vz): string {
        if (!$feste) return '<p class="muted small">Tipp: Praxen aus dem <a href="/verwaltung/patienten?art=fest">Verzeichnis</a> lassen sich hier auswählen, statt sie doppelt zu pflegen.</p>';
        $o = '<label>Aus dem Verzeichnis<select name="vz" data-fest-wahl="name telefon fax email"><option value="">von Hand eintragen</option>';
        foreach ($feste as $k => $f) $o .= '<option value="' . V::h((string)$k) . '"' . ($k === $vz ? ' selected' : '') . ' data-fest="' . V::h((string)json_encode($f, JSON_UNESCAPED_UNICODE)) . '">'
            . V::h($f['name'] . ($f['gruppe'] !== '' ? ' (' . $f['gruppe'] . ')' : '')) . '</option>';
        return $o . '</select></label><p class="muted small" data-fest-hinweis' . ($vz === '' ? ' hidden' : '') . '>Name, Telefon, Fax und E-Mail kommen aus dem Verzeichnis und werden dort geändert (<a href="/verwaltung/patienten?art=fest">Praxis → Verzeichnis</a>).</p>';
    }
}
