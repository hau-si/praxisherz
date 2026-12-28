<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Ziffern zum Hausbesuch in der Oberfläche (Entwurf A vom 25.12.2026): die Karte am Besuch, die Liste „Ziffern der heutigen Tour“ für die Anmeldung und die Einstellung.
 * Nur Ausgabe; gerechnet wird in Ziffern, gespeichert in Hausbesuche::ziffernKlick(). Jeder Klick ist ein Absendeknopf mit einem Befehl, geht also auch ohne Skript; mit
 * core.js tauscht sich nur die Karte aus. Es bleibt ein Vorschlag: Der Arzt entscheidet, nichts geht an eine Abrechnung.
 */
final class ZiffernSeite {
    private const JA = ['1' => 'Ja', '0' => 'Nein'];
    /** Angaben am Besuch: Beschriftung, Auswahl (leer = Zahl in Minuten) und bei Zahlen die häufigen Werte. Reihenfolge = Reihenfolge der Karte. */
    private const ANGABEN = [
        'unverz' => ['Unverzüglich gefahren', self::JA], 'unterbrochen' => ['Sprechstunde unterbrochen', self::JA], 'kreis' => ['Im selben Haus', []], 'personal' => ['Haus mit Pflegepersonal', self::JA],
        'minuten' => ['Minuten beim Patienten', [], [15, 30, 45, 60, 75]], 'anlass' => ['Langes Gespräch', ['gespraech' => 'Ja']], 'visite' => ['Regelmäßige Visite zur vereinbarten Zeit', self::JA],
        'untersuchung' => ['Untersucht', ['6' => 'Ein Organsystem', '7' => 'Brust oder Bauch', '8' => 'Ganzer Körper']], 'bezugsperson' => ['Gespräch mit Bezugsperson', ['1' => 'Ja']], 'konsil' => ['Konsil mit anderem Arzt', ['1' => 'Ja']],
        'anforderung' => ['Mitbesuch eigens angefordert', self::JA], 'einweisung' => ['Krankenhauseinweisung ausgestellt', ['1' => 'Ja']], 'transport' => ['In die Klinik begleitet, Minuten', [], [10, 20, 30]], 'verweilen' => ['Gewartet ohne Leistung, Minuten', [], [30, 60]],
        'sapv_verordnung' => ['SAPV verordnet', ['erste' => 'Erste', 'folge' => 'Folge']], 'fallkonferenz' => ['Fallkonferenz mit dem Heim', ['1' => 'Ja']], 'dienst' => ['Im Bereitschaftsdienst', ['1' => 'Ja']],
        'telemedizin' => ['Telemedizin genutzt', self::JA], 'arztkontakt' => ['Arztkontakt in diesem Quartal', self::JA], 'genehm_38' => ['Genehmigung der KVB für 38200/38205', self::JA], 'koop_hzv' => ['Kooperation dem Vertrag gemeldet', self::JA],
        'kontakt' => ['Kontakt im Quartal', ['erster' => 'Erster', 'weiterer' => 'Weiterer', 'einziger' => 'Einziger']], 'chronisch' => ['Chronisch krank', self::JA], 'versorgung' => ['Versorgungspauschale statt 03000', self::JA],
    ];
    /** „Im selben Haus“ je nach Wohnform. */
    private const KREIS = ['erster' => 'Erster Patient dort', 'haushalt' => 'Weiterer im selben Haushalt', 'heim' => 'Weiterer im selben Heim', 'wg' => 'Weiterer in der Wohngruppe', 'betreut' => 'Andere Wohnung dort', 'fremd' => 'Anderer Haushalt'];
    private const KREIS_ORT = ['heim' => ['erster', 'heim'], 'betreut' => ['erster', 'haushalt', 'betreut'], 'wg' => ['erster', 'wg'], 'haushalt' => ['erster', 'haushalt', 'fremd']];
    private const STAND = ['strittig' => 'strittig', 'unklar' => 'unklar'];

    /** @param array $besucher [Auswahl, Vorwahl] aus Besuchsdaten @param ?array $module Module, die diese Person öffnen darf (null = alle) @param bool $verzeichnis Recht auf das Verzeichnis */
    public function __construct(private Hausbesuche $h, private string $csrf, private array $einst, private array $besucher = [[], ''], private ?array $module = null, private bool $verzeichnis = false) {}

    public function an(): bool { return $this->einst['an']; }

    /** Gibt es zu diesem Besuch die Karte? Vor dem Besuch erst am Tag selbst. @param array $b Zeile aus Hausbesuche::besuch() */
    public function zeigt(array $b): bool { return $this->einst['an'] && ($b['stand'] === 'erledigt' || ($b['stand'] === 'offen' && $b['tag'] !== '' && $b['tag'] <= Zeiten::heute())); }

    private function stand(int $id): array {
        try { return $this->h->ziffernFrisch($id, $this->besucher[1]); }
        catch (\Throwable $e) { error_log('Ziffern zum Hausbesuch nicht berechnet: ' . $e::class); return []; }
    }

    private static function formId(int $id): string { return 'zf-' . $id; }

    /** Verstecktes Formular; die Knöpfe gehören über form= dazu, damit die Karte auch neben anderen Formularen stehen kann. */
    private function form(int $id, string $wo): string {
        return '<form method="post" action="' . HausbesuchSeite::PFAD . '" id="' . self::formId($id) . '" data-zf-form data-nicht-merken hidden>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="ziffern"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="wo" value="' . $wo . '"></form>';
    }

    private static function knopf(int $id, string $befehl, string $inhalt, string $klasse, string $extra = ''): string {
        return '<button type="submit" form="' . self::formId($id) . '" name="befehl" value="' . V::h($befehl) . '" class="' . $klasse . '"' . $extra . '>' . $inhalt . '</button>';
    }

    private static function chip(int $id, string $befehl, string $text, bool $an): string { return self::knopf($id, $befehl, V::h($text), 'vg-chip' . ($an ? ' on' : ''), ' aria-pressed="' . ($an ? 'true' : 'false') . '"'); }

    // ---- Karte am Besuch ------------------------------------------------------------------------------------------------------

    /** Kurz für die Leiste nach „Besuch erledigt“. */
    public function leiste(int $id): string {
        if (!$this->einst['an'] || !($s = $this->stand($id))) return '';
        return '<p class="zf-leiste"><strong>Ziffern</strong> ' . V::h(self::kurz($s)) . ' <a class="ziel" href="' . HausbesuchSeite::PFAD . '?id=' . $id . '&amp;ansicht=erledigt#ziffern">Ansehen</a></p>';
    }

    /** Hängt der Weg an der Entfernung und fehlt sie? Dann fehlt auch die Ziffer für den Weg. */
    private static function ohneEntfernung(array $s): bool {
        return $s['lage']['km'] === null && $s['lage']['zone_kvb'] === null && array_filter($s['v']['zeilen'], static fn(array $z): bool => $z['ziffer'] === '' && str_starts_with($z['name'], 'Weg')) !== [];
    }

    private static function kurz(array $s): string {
        $v = $s['v']; $t = Ziffern::text($v);
        $offen = $v['fehlt'] ? 'Angabe fehlt' : ($v['wege'] ? 'Weg wählen' : (self::ohneEntfernung($s) ? 'Entfernung fehlt' : ''));
        return implode(' · ', array_filter([$t, $offen], 'strlen')) ?: 'keine vorgewählt';
    }

    public function karte(int $id): string {
        $s = $this->stand($id);
        if (!$s) return '<section class="card zf" id="ziffern" data-zf><h2>Ziffern</h2><p class="muted">Der Vorschlag lässt sich gerade nicht berechnen. Der Besuch selbst ist davon nicht betroffen.</p></section>';
        [$b, $v, $l] = [$s['b'], $s['v'], $s['lage']];
        $fertig = $b['stand'] === 'erledigt';
        $von = $b['von'] !== '' ? $b['von'] : ($fertig ? '' : $this->besucher[1]);
        $leute = '<div class="' . (count($this->besucher[0]) <= 4 ? 'zf-seg' : 'vg-chips') . ' zf-wer" role="group" aria-label="Besucht von">';
        foreach ($this->besucher[0] as $k => $text) $leute .= self::chip($id, 'von:' . $k, $text, (string)$k === $von);
        $leute .= '</div>';
        $besuch = array_values(array_unique(array_filter(array_column(array_filter($v['zeilen'], static fn(array $z): bool => $z['gruppe'] === 'besuch'), 'ziffer'), 'strlen')));
        $felder = $v['fehlt'] && array_intersect_key($v['fehlt'], ['system' => 1, 'von' => 1]) ? [] : $this->felder($l, $s['satz'], $besuch);
        $o = $this->fakten($id, $s, array_diff($felder, array_keys($v['fehlt']))) . $this->fehlt($id, $s);
        // Oben nur, was angehakt ist oder nur noch das Ja des Arztes braucht; Pauschalen und Strittiges zugeklappt darunter
        $vorn = $mehr = '';
        $besuchDa = (bool)array_filter($v['zeilen'], static fn(array $z): bool => $z['gruppe'] === 'besuch' && $z['an']);
        $n = 0;
        foreach ($v['zeilen'] as $z) {
            $oben = $z['an'] || $z['ziffer'] === '' || ($z['stand'] === 'belegt' && $z['art'] === '') || ($z['gruppe'] === 'besuch' && !$besuchDa) || isset($s['wahl']['an'][$z['ziffer']]);
            if ($oben) $vorn .= $this->reihe($id, $z, $s['lage']['tag']); else { $mehr .= $this->reihe($id, $z, $s['lage']['tag']); $n++; }
        }
        if ($vorn !== '') $o .= '<ul class="zf-l">' . $vorn . '</ul>';
        $o .= $this->wege($id, $s);
        if (!$besuchDa && $besuch && array_filter($v['zeilen'], static fn(array $z): bool => $z['an'])) $v['hinweise'][] = 'Es ist keine Besuchsziffer angehakt. Bitte prüfen, ob die übrigen Ziffern dann stimmen.';
        if ($v['hinweise']) $o .= '<ul class="zf-hinweise">' . implode('', array_map(static fn(string $t): string => '<li>' . V::h($t) . '</li>', $v['hinweise'])) . '</ul>';
        if (!isset($v['fehlt']['system']) && !isset($v['fehlt']['von'])) $o .= $this->fuss($id, $s, $fertig);
        if ($mehr !== '') $o .= '<details data-zf-klapp="mehr"><summary>Außerdem prüfen: ' . $n . '</summary><ul class="zf-l">' . $mehr . '</ul></details>';
        $o .= $this->warum($id, $s);
        return '<section class="card zf" id="ziffern" data-zf>' . $this->form($id, 'karte') . '<div class="zf-kopf"><h2>Ziffern</h2>' . $leute . '</div>' . $o . '</section>';
    }

    /** @return list<string> Angaben, die bei diesem Besuch etwas ändern, in der Reihenfolge der Karte */
    private function felder(array $l, array $satz, array $besuch): array {
        $da = Ziffern::relevant($l, $satz, $besuch);
        $o = array_values(array_filter(array_keys(self::ANGABEN), static fn(string $k): bool => in_array($k, $da, true) && ($k !== 'personal' || $l['ort'] === 'betreut') && ($k !== 'sapv_verordnung' || $l['palliativ'])));
        if ($l['anlass'] === 'gespraech' && !in_array('minuten', $o, true)) array_unshift($o, 'minuten');
        return $o;
    }

    /** Woraus der Vorschlag entsteht, als eine Zeile; der Stift klappt nur auf, was hier zählt. */
    private function fakten(int $id, array $s, array $felder): string {
        [$b, $l] = [$s['b'], $s['lage']];
        $bestellt = Hausbesuche::bestelltAm($b);
        $feiertag = str_contains($l['wann'], '(Feiertag)');
        $t = [];
        if ($bestellt > 0) $t[] = ['rot', 'Dringend, bestellt ' . (date('Y-m-d', $bestellt) === $l['tag'] ? '' : Zeiten::kurz(date('Y-m-d', $bestellt)) . ' ') . date('H:i', $bestellt)];
        $t[] = ['', ($b['stand'] === 'erledigt' ? 'Besucht ' : 'Jetzt ') . $l['uhr'] . ($feiertag ? ' · Feiertag' : (in_array(substr($l['wann'], 0, 7), ['Samstag', 'Sonntag'], true) ? ' · ' . substr($l['wann'], 0, 7) : ''))];
        if (($k = ['haushalt' => 'Weiterer Patient im selben Haushalt', 'heim' => 'Weiterer Patient im selben Heim', 'heim_ohne' => 'Weiterer Patient im selben Heim', 'station' => 'Erster dieses Vertrags auf der Station', 'wg' => 'Weiterer Patient in der Wohngruppe', 'betreut' => 'Weitere Wohnung im betreuten Wohnen',
            'fremd' => 'Weiterer Patient im selben Haus', 'gemischt' => 'Weiterer Patient dort', 'anderer' => 'Weiterer Patient dort'][$l['kreis'] ?? ''] ?? '') !== '') $t[] = ['', $k];
        if ($l['ort'] === 'heim') $t[] = ['', $l['koop'] ? 'Pflegeheim mit Vertrag' : 'Pflegeheim'];
        elseif ($l['ort'] !== 'wohnung') $t[] = ['', Besuchsdaten::WOHNFORM[$l['ort']] ?? ''];
        if ($l['palliativ']) $t[] = ['', 'Palliativ' . ($l['minuten'] !== null ? ', ' . $l['minuten'] . ' Minuten' : '')];
        if ($l['system'] !== '') $t[] = ['', self::system($l['system'])];
        $o = '<div class="zf-fakten">';
        foreach ($t as [$klasse, $text]) $o .= '<span class="zf-f' . ($klasse !== '' ? ' ' . $klasse : '') . '">' . V::h($text) . '</span>';
        if ($felder) {
            $o .= '<details data-zf-klapp="angaben"><summary class="ib klein" title="Angaben zum Besuch" aria-label="Angaben zum Besuch">' . V::icon('bearbeiten') . '</summary><div class="zf-angaben">';
            foreach ($felder as $k) $o .= $this->feld($id, $k, $s);
            $o .= '<p class="muted small">Noch einmal antippen nimmt eine Angabe zurück.</p></div></details>';
        }
        return $o . '</div>';
    }

    public static function system(string $s): string { return match (true) { $s === 'ebm' => 'EBM', $s === 'goae' => 'GOÄ', str_starts_with($s, 'hzv-') => 'HZV ' . (Besuchsdaten::HZV[substr($s, 4)] ?? ''), default => '' }; }

    /** Eine Angabe: Auswahl zum Antippen; Minuten auch frei. */
    private function feld(int $id, string $k, array $s): string {
        [$label, $wahl, $zahlen] = self::ANGABEN[$k] + [2 => []];
        $ist = $s['m']['angaben'][$k] ?? null;
        $jetzt = match (true) { $ist === null => '', is_bool($ist) => $ist ? '1' : '0', default => (string)$ist };
        if ($k === 'kreis') $wahl = array_intersect_key(self::KREIS, array_flip(self::KREIS_ORT[$s['lage']['ort']] ?? ['erster', 'haushalt', 'fremd']));
        $o = '<div class="zf-ang"><span>' . V::h($label) . '</span><div class="vg-chips" role="group" aria-label="' . V::h($label) . '">';
        foreach ($zahlen ? array_combine($zahlen, array_map('strval', $zahlen)) : $wahl as $w => $text) $o .= self::chip($id, "ang:$k:" . ((string)$w === $jetzt ? '' : $w), $text, (string)$w === $jetzt);
        if ($zahlen) $o .= '<form method="post" action="' . HausbesuchSeite::PFAD . '" class="zf-zahl" data-zf-form data-nicht-merken>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="ziffern"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="wo" value="karte"><input type="hidden" name="angabe" value="' . $k . '">'
            . '<input type="number" name="zahl" min="0" max="1440" inputmode="numeric" aria-label="' . V::h($label) . '" value="' . ($jetzt !== '' && !in_array((int)$jetzt, $zahlen, true) ? $jetzt : '') . '"><button class="vg-chip">Übernehmen</button></form>';
        return $o . '</div></div>';
    }

    /** Was für den Vorschlag fehlt, gleich zum Antippen; nichts wird geraten. */
    private function fehlt(int $id, array $s): string {
        $f = $s['v']['fehlt'];
        if (!$f) return '';
        $verz = PatientenSeite::PFAD . '?id=' . (int)$s['b']['rid'];
        $o = '';
        foreach ($f as $k => $text) {
            if ($k === 'von') $o .= '<p>Bitte oben wählen, wer besucht hat.</p>';
            elseif ($k === 'system') {
                if (!$this->verzeichnis) { $o .= '<p>' . V::h($text) . ': bitte im Verzeichnis eintragen lassen.</p>'; continue; }
                $hzv = (string)$s['b']['e']['versicherung'] === 'hzv';
                $o .= '<div class="zf-ang"><span>' . ($hzv ? 'Welcher HZV-Vertrag?' : 'Wie versichert?') . '</span><div class="vg-chips">' . ($hzv ? '' : self::chip($id, 'vers:gesetzlich', 'Gesetzlich', false) . self::chip($id, 'vers:privat', 'Privat', false));
                foreach (Besuchsdaten::HZV as $h => $name) if ($h !== '') $o .= self::chip($id, 'vers:hzv-' . $h, ($hzv ? '' : 'HZV ') . $name, false);
                $o .= '</div></div><p class="muted small">Gilt ab jetzt für diesen Patienten, änderbar im <a href="' . $verz . '">Verzeichnis</a>.</p>';
            } elseif (isset(self::ANGABEN[$k])) $o .= $this->feld($id, $k, $s);
            else $o .= '<p>' . V::h($text) . ($this->verzeichnis ? ' <a class="ziel" href="' . $verz . '">Im Verzeichnis eintragen</a>' : ' fehlt im Verzeichnis.') . '</p>';
        }
        return '<div class="zf-fehlt"><strong>Bitte noch angeben</strong>' . $o . '</div>';
    }

    private static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }
    private static function wert(array $z, string $tag): string { $c = $z['cent'] + Ziffern::ebmCent($z['punkte'], $tag); return $c > 0 ? self::euro($c) : ((string)preg_replace('/ \(.*/', '', $z['wert'])); }

    private function reihe(int $id, array $z, string $tag): string {
        $name = ($z['mal'] > 1 ? $z['mal'] . ' × ' : '') . $z['anzeige'] . ($z['mit'] ? ' + ' . implode(' + ', $z['mit']) : '');
        $grund = implode(' · ', array_filter([$z['grund'], $z['ueber'] === 'kvb' ? 'über die KVB' : '', preg_match('/\((.*)\)/', $z['wert'], $m) ? $m[1] : ''], 'strlen'));
        $marke = $z['ziffer'] !== '' && isset(self::STAND[$z['stand']]) ? '<span class="tag warn">' . self::STAND[$z['stand']] . '</span> ' : '';
        $text = '<span class="zf-t">' . V::h($z['name']) . '<small title="' . V::h('Quelle: ' . $z['quelle']) . '">' . V::h($grund) . '</small>' . ($z['frage'] !== '' ? '<small>' . $marke . V::h($z['frage']) . '</small>' : '') . ($z['gesperrt'] !== '' ? '<small class="zf-zu">' . V::h($z['gesperrt']) . '</small>' : '') . '</span><em>' . V::h(self::wert($z, $tag)) . '</em>';
        if ($z['ziffer'] === '') return '<li class="ohne"><div class="zf-z"><i></i><b></b>' . $text . '</div></li>';
        $o = '<li class="' . trim(($z['an'] ? 'an' : '') . ($z['gesperrt'] !== '' ? ' zu' : '')) . '">' . self::knopf($id, 'an:' . $z['ziffer'] . ':' . ($z['an'] ? 0 : 1), '<i>' . V::icon('haken') . '</i><b>' . V::h($name) . '</b>' . $text, 'zf-z', ' role="checkbox" aria-checked="' . ($z['an'] ? 'true' : 'false') . '" data-zf-an="' . V::h($z['ziffer']) . '"');
        $dazu = $z['knopf'] === 'geri' && ($this->module === null || in_array('fragebogen', $this->module, true)) ? $this->geri($id) : '';
        if (!$z['an'] && $z['gesperrt'] === '' && $z['stand'] === 'belegt' && array_intersect_key($z['je'], ['quartal' => 1, 'kalenderjahr' => 1, 'jahr4' => 1])) $dazu .= self::knopf($id, 'hand:' . $z['ziffer'], 'Schon abgerechnet', 'link');
        return $o . ($dazu !== '' ? '<div class="zf-dazu">' . $dazu . '</div>' : '') . '</li>';
    }

    /** Geri-Assessment im Fragebogen, gleich mit diesem Patienten (core.js merkt ihn erst beim Klick für den Tab). */
    private function geri(int $id): string {
        $e = $this->h->besuch($id)['e'];
        return '<a href="/fragebogen/scores?geri=1" data-zf-patient="' . V::h((string)json_encode(['quelle' => (string)$e['nummer'] !== '' ? 'telefonbuch' : 'hand', 'vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'geburtsdatum' => (string)$e['geburt'], 'nummer' => (string)$e['nummer'], 'geschlecht' => (string)$e['geschlecht']], JSON_UNESCAPED_UNICODE)) . '">Jetzt erheben</a>';
    }

    private function wege(int $id, array $s): string {
        $v = $s['v'];
        if (!$v['wege']) return $s['wahl']['weg'] !== '' && in_array($s['wahl']['weg'], array_column($v['zeilen'], 'wahlweg'), true) ? '<p class="zf-dazu">' . self::knopf($id, 'weg:', 'Anderen Weg wählen', 'link') . '</p>' : '';
        $o = '<div class="zf-weghlt"><strong>Bitte einen Weg wählen</strong> <span class="muted small">Im Quartal schließen sie sich aus.</span></div><div class="zf-wege">';
        foreach ($v['wege'] as $w) $o .= self::knopf($id, 'weg:' . $w['id'], '<b>' . V::h($w['titel']) . '</b><span>' . V::h(implode(' · ', array_map(static fn(array $z): string => ($z['mal'] > 1 ? $z['mal'] . ' × ' : '') . $z['anzeige'] . ($z['an'] ? '' : ' (falls zutreffend)'), $w['zeilen']))) . '</span><u>' . ($w['sicher'] < $w['punkte'] ? self::euro(Ziffern::ebmCent($w['sicher'], $s['lage']['tag'])) . ' bis ' : '') . self::euro(Ziffern::ebmCent($w['punkte'], $s['lage']['tag'])) . '</u><small>' . V::h($w['folge']) . '</small>', 'zf-weg');
        return $o . '</div>';
    }

    /** Knöpfe zum Kopieren: ein Schein = „Alle kopieren“ (bei einer Ziffer „Kopieren“), HZV und KVB getrennt. */
    private function kopieren(array $v, bool $klein = false): string {
        $o = ''; $u = Ziffern::uebertragen($v);
        foreach ($u['gruppen'] as $g) {
            $was = $g['titel'] !== '' ? $g['titel'] . ' kopieren' : (count($g['ziffern']) > 1 ? 'Alle kopieren' : 'Kopieren'); $t = implode(Hausbesuche::TRENNER[$this->einst['trenner']][0], $g['ziffern']);
            $o .= '<button type="button" class="secondary mit-icon' . ($klein ? ' small' : '') . '" data-copy="' . V::h($t) . '" title="' . V::h($t) . '">' . V::icon('kopieren') . '<span data-copy-text>' . $was . '</span></button>';
        }
        return $o;
    }

    private function fuss(int $id, array $s, bool $fertig): string {
        $v = $s['v']; $sum = $v['summe'];
        $cent = $sum['cent'] + Ziffern::ebmCent($sum['punkte'], $s['lage']['tag']);
        $summe = $cent > 0 ? self::euro($cent) : '';
        $dazu = Ziffern::uebertragen($v)['dazu'];
        return '<div class="zf-fuss"><div>' . ($summe !== '' ? '<strong>' . $summe . '</strong>' : '') . ($v['system'] === 'goae' ? '<small>Gerechnet mit dem ' . str_replace('.', ',', (string)$s['lage']['faktor']) . '-fachen Satz.' . ($dazu !== '' ? ' ' . $dazu . ' hat keine Ziffer, bitte dazu eintragen.' : '') . '</small>' : '')
            . ($sum['punkte'] > 0 ? '<small>EBM gerechnet mit ' . Ziffern::ebmWert($s['lage']['tag']) . ' je Punkt, ein Richtwert.</small>' : '')
            . '<small>Nur ein Vorschlag, der Arzt entscheidet. Regeln ab ' . Zeiten::lang($s['satz']['gueltig_ab']) . '.</small></div><div class="zf-knoepfe">' . $this->kopieren($v) . ($fertig ? $this->haken($id, $s) : '') . '</div></div>';
    }

    /** „In T2med eingetragen“ zum Abhaken. */
    private function haken(int $id, array $s): string {
        $an = $s['m']['ein_zeit'] > 0;
        return self::knopf($id, 'ein:' . ($an ? '0' : '1:' . Hausbesuche::ziffernMarke($s['v'])), '<i>' . V::icon('haken') . '</i><span>In T2med eingetragen' . ($an ? '<small>' . V::h(date('d.m. H:i', $s['m']['ein_zeit']) . ($s['m']['ein_wer'] !== '' ? ' · ' . $s['m']['ein_wer'] : '')) . '</small>' : '') . '</span>', 'zf-ein' . ($an ? ' an' : ''), ' role="checkbox" aria-checked="' . ($an ? 'true' : 'false') . '"')
            . ($an || $s['m']['ein_text'] === '' ? '' : '<small class="zf-anders">' . ($s['m']['ein_text'] !== Ziffern::text($s['v']) ? '<span class="tag warn">geändert</span> ' : '') . 'Schon eingetragen war: ' . V::h($s['m']['ein_text']) . '</small>');
    }

    private function warum(int $id, array $s): string {
        $o = '';
        foreach ($s['v']['warum'] as $w) $o .= '<li>' . ($w['ziffer'] !== '' ? '<b>' . V::h($w['ziffer']) . '</b> ' : '') . V::h($w['text']) . '</li>';
        $n = count($s['v']['warum']);
        $q = Ziffern::quartal($s['lage']['tag']);
        foreach ($s['merker'] as $m) if ($m['besuch'] === 0 && Ziffern::quartal($m['tag']) === $q) { $o .= '<li><b>' . V::h($m['ziffer']) . '</b> In diesem Quartal von Hand als abgerechnet vermerkt. ' . self::knopf($id, "handweg:{$m['system']}:{$m['ziffer']}:{$m['tag']}", 'Vermerk entfernen', 'link') . '</li>'; $n++; }
        return $o === '' ? '' : '<details data-zf-klapp="warum"><summary>Warum nicht? ' . $n . ' weitere</summary><ul class="zf-warum">' . $o . '</ul><p class="muted small">Praxisherz kennt nur die Ziffern aus Hausbesuchen und was hier von Hand vermerkt ist.</p></details>';
    }

    // ---- Tour für die Anmeldung -----------------------------------------------------------------------------------------------

    public function tour(): string {
        $l = $this->h->ziffernListe();
        $offen = $this->h->ziffernOffen();
        $o = '<section class="card zf-tour" id="tour" data-zf><h2>Ziffern der heutigen Tour' . ($offen > 0 ? ' <span class="badge" title="Noch nicht eingetragen">' . $offen . '</span>' : '') . '</h2><p class="muted">Kopieren, in T2med einfügen, abhaken. Nur ein Vorschlag, der Arzt entscheidet.</p>';
        if (!$l['heute'] && !$l['frueher']) return $o . '<p class="leerstand">' . V::icon('hausbesuch') . 'Heute ist noch kein Besuch erledigt.</p></section>';
        $o .= $l['heute'] ? '<ul>' . implode('', array_map($this->tourZeile(...), $l['heute'])) . '</ul>' : '<p>Heute ist noch kein Besuch erledigt.</p>';
        if ($l['frueher']) $o .= '<h3>Von früher noch offen</h3><ul>' . implode('', array_map(fn(array $s): string => $this->tourZeile($s, true), $l['frueher'])) . '</ul>';
        return $o . '</section>';
    }

    private function tourZeile(array $s, bool $tag = false): string {
        [$b, $v] = [$s['b'], $s['v']]; $id = (int)$b['id']; $t = Ziffern::text($v);
        $wer = $this->besucher[0][$b['von']] ?? Besuchsdaten::ROLLEN[explode(':', $b['von'])[0]] ?? '';
        $wann = ($tag ? Zeiten::kurz($s['lage']['tag']) . ' ' : '') . $s['lage']['uhr'];
        $offen = array_filter([$v['fehlt'] ? 'Angabe fehlt' : ($v['wege'] ? 'Weg wählen' : ''), self::ohneEntfernung($s) ? 'Entfernung fehlt' : ''], 'strlen');
        return '<li class="zf-akte' . ($s['m']['ein_zeit'] > 0 ? ' fertig' : '') . '" data-pk-modul="core" data-pk-csrf="' . V::h(Web::moduleCsrf($this->csrf, 'core')) . '" data-pk-nummer="' . V::h((string)$b['e']['nummer']) . '">' . $this->form($id, 'tour')
            . '<div class="zf-name"><a href="' . HausbesuchSeite::PFAD . '?id=' . $id . '&amp;ansicht=erledigt#ziffern"><strong>' . V::h($b['name']) . '</strong></a><small>' . V::h(implode(' · ', array_filter([$b['e']['geburt'] !== '' ? 'geb. ' . Zeiten::lang((string)$b['e']['geburt']) : '', $wann, $wer, self::system($v['system'])], 'strlen'))) . '</small></div>'
            . '<div class="zf-zif">' . ($t !== '' ? '<b>' . V::h($t) . '</b>' : '') . ($offen ? implode(' ', array_map(static fn(string $x): string => '<a class="tag warn" href="' . HausbesuchSeite::PFAD . '?id=' . $id . '&amp;ansicht=erledigt#ziffern">' . $x . '</a>', $offen)) : ($t === '' ? '<span class="muted">keine Ziffer gewählt</span>' : '')) . '</div>'
            . '<div class="zf-knoepfe">' . ((string)$b['e']['nummer'] !== '' ? '<button type="button" class="secondary small mit-icon pk-akte" title="Akte in T2med öffnen">' . V::icon('oeffnen') . 'Akte</button>' : '') . $this->kopieren($v, true) . $this->haken($id, $s) . '</div><span class="pk-info muted small" role="status"></span></li>';
    }

    // ---- Einstellung ----------------------------------------------------------------------------------------------------------

    /** Karte unter Praxis → Hausbesuche → Einstellungen; ändern nur Admins. */
    public static function einstellung(array $einst, bool $admin, string $csrf, array $besucher): string {
        $satz = Ziffern::satz(Zeiten::heute());
        $o = '<section class="card hb-neu" id="ziffern-einst"><h2>Ziffern vorschlagen</h2>';
        $text = '<p>Am Hausbesuch stehen dann passende Ziffern für EBM, HZV und GOÄ, jede mit einem Satz warum. <strong>Es ist nur ein Vorschlag: Der Arzt entscheidet, was abgerechnet wird.</strong> Praxisherz schickt nichts an eine Abrechnung und kennt nur die Ziffern aus Hausbesuchen.</p>';
        $stand = '<p><strong>Stand der Regeln: gültig ab ' . Zeiten::lang($satz['gueltig_ab']) . '.</strong> ' . V::h($satz['stand']) . '. Bitte vor dem ersten Gebrauch ärztlich gegenlesen.</p>';
        if (!$admin) $o .= '<p>' . ($einst['an'] ? '<span class="tag ok">ein</span>' : '<span class="tag">aus</span> Einschalten kann es ein Admin.') . '</p>' . $text . $stand;
        else {
            $o .= '<form method="post" action="' . HausbesuchSeite::PFAD . '">' . V::csrf($csrf) . '<input type="hidden" name="aktion" value="ziffern-einst">' . V::checkbox('an', '1', 'Ziffern beim Hausbesuch vorschlagen', $einst['an']) . $text . $stand
                . '<label>Zwischen den Ziffern beim Kopieren<select name="trenner">';
            foreach (Hausbesuche::TRENNER as $k => [, $name]) $o .= '<option value="' . $k . '"' . ($k === $einst['trenner'] ? ' selected' : '') . '>' . $name . '</option>';
            $o .= '</select></label>' . (!array_filter(array_keys($besucher), static fn(string $k): bool => str_starts_with($k, 'arzt:')) ? '<p><span class="tag warn">fehlt</span> Noch niemand ist als Arzt eingetragen: <a class="ziel" href="/verwaltung/benutzer">Benutzer und Gruppen</a> → Person → Bei Hausbesuchen. Danach ist „Besucht von“ vorgewählt.</p>' : '') . '<button class="primary">Speichern</button></form>';
        }
        $o .= '<details><summary>Quellen der Regeln</summary><ul class="zf-warum">';
        foreach ($satz['quellen'] as $q) $o .= '<li>' . V::h($q) . '</li>';
        return $o . '</ul></details></section>';
    }
}
