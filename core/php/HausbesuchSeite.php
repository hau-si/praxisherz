<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Praxis → Hausbesuche“ (Wahl des Nutzers 24.12.2026: Entwurf A = Liste links, Besuch rechts; dazu aus B die Gruppen nach Heim und Ort). Nur Ausgabe; Regeln
 * und Speichern in Hausbesuche, Routen und Aktionen in Web::hausbesuche(). Am Handy steht zuerst nur die Liste, jede Zeile mit großen Knöpfen; ein Tipp öffnet den Besuch.
 * Die Adresse für die Karte steht nur im Knopf und geht erst nach einem Tipp hinaus (core.js), nie ein Name.
 */
final class HausbesuchSeite {
    public const PFAD = '/verwaltung/hausbesuche';

    private ?string $vorwahl = null;
    /** Karte „Medikamente und Impfungen“: fn(array $eintrag, string $marke): string (Web::akteKarte) */
    public ?\Closure $akte = null;

    /** Karte „Ausdrucke aus T2med“: fn(array $eintrag, array $besuch, bool $t2med): string (Web::ausdruckKarte), und der Kasten „Noch keinem Patienten zugeordnet“ */
    public ?\Closure $drucke = null;
    public string $kasten = '';

    /** „Besucht von“: Auswahl (Besuchsdaten::besucher) und Vorauswahl der angemeldeten Person. @var array{array<string,string>, string} */
    public array $besucher = [[], ''];

    /** Karte und Liste „Ziffern“ (nur eingeschaltet), sonst null: Dann steht nirgends etwas davon. */
    public ?ZiffernSeite $ziffern = null;

    /** $telefon = darf am Telefon des Arbeitsplatzes wählen, $verzeichnis = Recht auf das Verzeichnis (Anschrift ergänzen), $recall = Recall mit Recht darauf, $module = Module, die diese Person öffnen darf (null = alle), $listen = PatientenKarte::listeStand (Liste „Für den nächsten Kontakt“, null ohne Recht). */
    public function __construct(private Hausbesuche $h, private string $csrf, private bool $telefon = false, private bool $verzeichnis = false, private ?Recall $recall = null, private ?array $module = null, private ?\Closure $listen = null, private bool $admin = false, private bool $entfernung = false) {}

    /** „Unterwegs“ am Handy: Berichte und Handys; von Web gesetzt. */
    public ?UnterwegsSeite $unterwegs = null;

    /** Karte „Dokumentation“ am Besuch; von Web gesetzt. */
    public ?BesuchsdokuSeite $doku = null;

    public static function werkzeuge(string $ansicht, ?int $ziffern = null, bool $handy = false): string {
        return V::reiter(self::PFAD, 'Besuche', 'hausbesuch', in_array($ansicht, ['', 'erledigt'], true)) . ($ziffern === null ? '' : V::reiter(self::PFAD . '?ansicht=ziffern', 'Ziffern', 'liste', $ansicht === 'ziffern', $ziffern)) . '<a class="button secondary mit-icon" href="' . self::PFAD . '/druck" target="_blank" rel="noopener">' . V::icon('drucken') . 'Drucken</a>'
            . ($handy ? V::reiter(self::PFAD . '?ansicht=handy', 'Handy', 'qr', $ansicht === 'handy') : '')
            . V::reiter(self::PFAD . '?ansicht=einstellungen', 'Einstellungen', 'einstellungen', $ansicht === 'einstellungen')
            . self::plus(' hb-plus-oben');
    }

    /** „+“ oben in der Kopfzeile; am Handy stattdessen im Kopf der Liste, weil die Kopfzeile dort zum Wischen ist. */
    private static function plus(string $klasse): string { return '<a class="ib haupt' . $klasse . '" href="' . self::PFAD . '?neu=1" title="Hausbesuch vormerken" aria-label="Hausbesuch vormerken">' . V::icon('plus') . '</a>'; }

    private static function adresse(array $q): string { return V::h(self::PFAD . '?' . http_build_query($q)); }

    private function form(string $aktion, array $felder, string $inhalt, string $extra = ''): string {
        $o = '<form method="post" action="' . self::PFAD . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">';
        foreach ($felder as $k => $v) $o .= '<input type="hidden" name="' . $k . '" value="' . V::h((string)$v) . '">';
        return $o . $inhalt . '</form>';
    }

    private static function mal(int $n, string $eins, string $viele): string { return $n . ' ' . ($n === 1 ? $eins : $viele); }

    // ---- Liste und Besuch -----------------------------------------------------------------------------------------------------

    /** @param array $rueck [id, fassung, sekunden, art, text] des letzten Schritts oder [] */
    public function start(int $id, string $ansicht = '', array $rueck = [], array $eingabe = []): string {
        $liste = $this->h->uebersicht();
        $erledigt = $ansicht === 'erledigt';
        $auto = $id === 0;
        if ($auto && !$erledigt) foreach ($liste as $orte) foreach ($orte as $g) foreach ($g['besuche'] as $b) { $id = $b['id']; break 3; }
        $besuch = $id > 0 ? $this->h->besuch($id) : null;
        $o = $this->rueck($rueck) . ($erledigt ? '' : $this->kasten . $this->unterwegs?->offene($besuch ? $id : 0) . $this->doku?->liegen($besuch ? $id : 0)) . ($besuch ? '<div class="pk-platz' . ($auto ? ' hb-auto-karte' : '') . '">' . $this->patient($besuch) . '</div>' : '') . ($erledigt ? '' : $this->danach());
        return $o . '<div class="hb-raster' . ($auto || !$besuch ? ' hb-auto' : '') . '">' . $this->spalte($liste, $erledigt, $auto ? 0 : $id, $id) . '<div class="hb-rechts">'
            . ($besuch ? $this->besuch($besuch, $eingabe) : '<section class="card"><p class="leerstand">' . V::icon('hausbesuch') . ($erledigt ? 'Bitte links einen Besuch wählen.' : 'Kein Hausbesuch offen.') . '</p></section>') . '</div></div>';
    }

    /** Leiste nach einem Schritt: Satz und „Rückgängig“; nach „erledigt“ dazu das Feld für die Anmeldung. */
    private function rueck(array $r): string {
        if (!$r) return '';
        $knopf = $r['sekunden'] > 0 ? $this->form('zurueck', ['id' => $r['id'], 'fassung' => $r['fassung']], '<button class="secondary mit-icon">' . V::icon('rueckgaengig') . 'Rückgängig</button>', ' data-nicht-merken data-rueck="' . $r['sekunden'] . '"') : '';
        $feld = '';
        if ($r['art'] === 'erledigt') $feld = ($this->ziffern?->leiste((int)$r['id']) ?? '') . $this->form('danach', ['id' => $r['id']], '<label for="hb-dann">Aufgabe für die Anmeldung</label>' . $this->danachChips('hb-dann')
            . '<span class="hb-eingabe"><input id="hb-dann" name="danach" maxlength="' . Hausbesuche::DANACH_MAX . '" value="' . V::h($r['danach']) . '" placeholder="z. B. Rezept, Überweisung, Labor"><button class="secondary">Speichern</button></span>', ' class="hb-dann" data-nicht-merken');
        return '<div class="rueck hb-rueck"><span role="status">' . V::h($r['text']) . '</span>' . $knopf . $feld . '</div>';
    }

    private function danachChips(string $feld): string {
        $o = '';
        foreach ($this->h->einstellungen()['danach'] as $t) $o .= '<button type="button" class="vg-chip" data-hb-dazu="' . $feld . '">' . V::h($t) . '</button>';
        return $o === '' ? '' : '<span class="vg-chips" role="group" aria-label="Häufiges">' . $o . '</span>';
    }

    /** Aufgaben für die Anmeldung aus erledigten Besuchen; stehen da, bis jemand sie abhakt. */
    private function danach(): string {
        $l = $this->h->danach();
        $handy = $this->unterwegs?->wuensche() ?? [];
        if (!$l && !$handy) return '';
        $o = '<section class="card hb-danach" id="danach"><h2>Für die Anmeldung <span class="badge">' . (count($l) + count($handy)) . '</span></h2><ul>' . implode('', $handy);
        foreach ($l as $b) $o .= '<li><span><strong>' . V::h($b['danach']) . '</strong><small><a href="' . self::adresse(['id' => $b['id'], 'ansicht' => 'erledigt']) . '">' . V::h($b['name']) . '</a> · Besuch ' . V::h(self::wann(Hausbesuche::besuchtAm($b))) . ($b['erledigt_wer'] !== '' ? ' · ' . V::h($b['erledigt_wer']) : '') . '</small></span>'
            . $this->form('danach-erledigt', ['id' => $b['id']], '<button class="secondary mit-icon">' . V::icon('haken') . 'Erledigt</button>') . '</li>';
        return $o . '</ul></section>';
    }

    private static function wann(int $zeit): string {
        $tag = date('Y-m-d', $zeit);
        return ($tag === Zeiten::heute() ? 'heute' : ($tag === Zeiten::plus(Zeiten::heute(), -1) ? 'gestern' : Zeiten::kurz($tag))) . ' ' . date('H:i', $zeit);
    }

    private function spalte(array $liste, bool $erledigt, int $gewaehlt, int $aktiv): string {
        $z = $this->h->zahlen();
        $o = '<aside class="vg-spalte hb-spalte"><div class="vg-kopf"><h2>Besuche</h2>' . self::plus(' hb-plus') . '</div><div class="vg-chips"><a class="vg-chip' . ($erledigt ? '' : ' on') . '" href="' . self::PFAD . '">Offen ' . $z['offen'] . '</a>'
            . '<a class="vg-chip' . ($erledigt ? ' on' : '') . '" href="' . self::adresse(['ansicht' => 'erledigt']) . '">Erledigt ' . $z['erledigt'] . '</a></div>';
        if ($erledigt) {
            $l = $this->h->erledigte();
            if (!$l) return $o . '<p class="leerstand">' . V::icon('haken') . 'Noch nichts erledigt.</p></aside>';
            $o .= '<ul class="hb-liste">';
            foreach ($l as $b) $o .= '<li class="vg-zeile gruen' . ($b['id'] === $aktiv ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . self::adresse(['ansicht' => 'erledigt', 'id' => $b['id']]) . '"><span><strong>' . V::h($b['name']) . '</strong><small>' . V::h(implode(' · ', array_filter([self::wann(Hausbesuche::besuchtAm($b)), self::erste($b['grund'])], 'strlen'))) . '</small></span></a></li>';
            return $o . '</ul>' . ($z['erledigt'] > count($l) ? '<p class="muted">Die letzten ' . count($l) . '.</p>' : '') . '</aside>';
        }
        $leer = true;
        foreach (Hausbesuche::ABSCHNITTE as $k => $titel) {
            if (!$liste[$k]) { if ($k === 'heute') $o .= '<section class="hb-abschnitt"><h3>Heute</h3><p class="muted">Kein Besuch.</p></section>'; continue; }
            $leer = false;
            $n = array_sum(array_map(static fn(array $g): int => count($g['besuche']), $liste[$k]));
            $innen = '<ol class="hb-orte" data-hb-orte="' . $k . '">';
            foreach ($liste[$k] as $i => $g) $innen .= $this->ort($k, $g, $i, count($liste[$k]), $aktiv);
            $innen .= '</ol>';
            $kopf = $titel . ' <span class="muted">' . self::mal($n, 'Besuch', 'Besuche') . '</span>';
            $zu = $k === 'spaeter' && !in_array($gewaehlt, array_merge(...array_map(static fn(array $g): array => array_column($g['besuche'], 'id'), $liste[$k])), true);
            $o .= $k === 'spaeter' ? '<details class="hb-abschnitt"' . ($zu ? '' : ' open') . '><summary><h3>' . $kopf . '</h3></summary>' . $innen . '</details>' : '<section class="hb-abschnitt"><h3>' . $kopf . '</h3>' . $innen . '</section>';
        }
        return $o . ($leer ? '<p class="leerstand">' . V::icon('hausbesuch') . 'Nichts vorgemerkt. Der grüne Knopf oben legt einen Besuch an.</p>' : '')
            . '<p class="muted hb-am-handy"><a href="' . HandySeite::PFAD . '">Am Handy nutzen</a></p></aside>';
    }

    private static function erste(string $t): string { return (string)strtok($t, "\n"); }

    private function ort(string $abschnitt, array $g, int $i, int $n, int $aktiv): string {
        $fahrt = in_array($abschnitt, ['heute', 'woche'], true);
        $anzahl = count($g['besuche']);
        $o = '<li class="hb-ort" data-ort="' . V::h($g['ort']) . '"><div class="hb-ortkopf"><span class="hb-ortname"><strong>' . ($fahrt ? '<span class="hb-nr">' . ($i + 1) . '.</span> ' : '') . V::h($g['name']) . '</strong>'
            . ($g['heim'] ? '<small>' . V::h(implode(' · ', array_filter([str_replace("\n", ', ', $g['anschrift']) ?: 'Anschrift fehlt', $anzahl > 1 ? $anzahl . ' Besuche' : ''], 'strlen'))) . '</small>' : '') . '</span><span class="hb-ortknoepfe">';
        if ($fahrt && $n > 1) foreach ([['hoch', 'Früher anfahren', $i === 0], ['runter', 'Später anfahren', $i === $n - 1]] as [$was, $titel, $aus])
            $o .= $this->form('ort', ['abschnitt' => $abschnitt, 'ort' => $g['ort'], 'wohin' => $was], '<button class="ib" title="' . $titel . '" aria-label="' . V::h($g['name']) . ': ' . $titel . '"' . ($aus ? ' disabled' : '') . '>' . V::icon($was) . '</button>', ' class="hb-schieben"');
        if ($g['heim'] && $g['rufe']) $o .= $this->ruf($g['rufe'][0]['nummer'], 'Heim anrufen', 'ib', V::h($g['name']) . ' anrufen', true);
        if ($g['karte'] !== '') $o .= $this->karte($g['karte'], 'ib', true);
        $o .= '</span></div>';
        if ($abschnitt === 'routine' && $anzahl > 1) $o .= $this->form('tag-alle', ['ids' => implode(',', array_column($g['besuche'], 'id')), 'wert' => 'heute'], '<button class="vg-chip">Alle ' . $anzahl . ' heute</button>', ' class="vg-chips"');
        $o .= '<ul class="hb-liste">';
        foreach ($g['besuche'] as $b) $o .= $this->zeile($abschnitt, $b, $aktiv);
        return $o . '</ul>' . ($fahrt && $g['heim'] ? $this->mitnehmen($g) : '') . '</li>';
    }

    private function zeile(string $abschnitt, array $b, int $aktiv): string {
        $heute = Zeiten::heute();
        $dringend = (int)$b['dringend'] > 0;
        $wo = $b['wohnt'] ? implode(', ', array_filter([$b['wohnt']['bereich'], $b['platz']['stock'], $b['wohnt']['zimmer'] !== '' ? 'Zi. ' . preg_replace('/^zi(mmer|\.)?\s*/iu', '', $b['wohnt']['zimmer']) : ''], 'strlen')) : implode(', ', array_filter([(string)strtok($b['karte'], ','), $b['platz']['text'], $b['platz']['klingel'] !== '' ? 'Klingel ' . $b['platz']['klingel'] : ''], 'strlen'));          // eigene Zeile: Das braucht man vor der Tür
        $wann = match (true) {
            $abschnitt === 'heute' && $b['tag'] < $heute => 'offen seit ' . Zeiten::kurz($b['tag']),
            $abschnitt === 'heute' => '',
            $b['tag'] !== '' => ucfirst(Hausbesuche::tagText($b['tag'])),
            $b['faellig'] !== '' => 'alle ' . self::mal((int)$b['routine'], 'Woche', 'Wochen') . ($b['zuletzt'] > 0 ? ' · zuletzt ' . Zeiten::kurz(date('Y-m-d', $b['zuletzt'])) : '') . ($abschnitt === 'spaeter' ? ' · fällig ' . Zeiten::kurz($b['faellig']) : ''),
            default => '',
        };
        $o = '<li class="vg-zeile ' . ($dringend ? 'rot' : (['heute' => 'blau', 'routine' => 'gelb', 'ohne' => 'gelb'][$abschnitt] ?? 'grau')) . ($b['id'] === $aktiv ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . self::adresse(['id' => $b['id']]) . '"><span><strong>' . V::h($b['name']) . '</strong>' . ($wo !== '' ? '<small class="hb-wo">' . V::h($wo) . '</small>' : '')
            . '<small>' . V::h(implode(' · ', array_filter([$wann, self::erste($b['grund'])], 'strlen'))) . '</small></span>' . ($dringend ? '<span class="tag err">dringend</span>' : ($abschnitt === 'routine' ? '<span class="tag warn">fällig</span>' : '')) . '</a>';
        if (in_array($abschnitt, ['ohne', 'routine'], true)) $o .= '<div class="vg-chips hb-tage">' . $this->tagChips($b, true) . '<a class="vg-chip" href="' . self::adresse(['id' => $b['id']]) . '#hb-wann">Anderer Tag</a></div>';
        else $o .= '<div class="hb-schnell">' . ($b['rufe'] ? $this->ruf($b['rufe'][0]['nummer'], 'Anrufen', 'secondary', $b['rufe'][0]['art'] . ' anrufen') : '') . (!$b['wohnt'] && $b['karte'] !== '' ? $this->karte($b['karte'], 'secondary') : '')
            . $this->form('erledigt', ['id' => $b['id']], '<button class="primary mit-icon">' . V::icon('haken') . 'Erledigt</button>') . '</div>';
        return $o . '</li>';
    }

    /** „Heute“ und „Morgen“ (nächster Praxistag). In der Liste als kleines Formular, am Besuch als Knöpfe seines Formulars. */
    private function tagChips(array $b, bool $eigen): string {
        $heute = Zeiten::heute();
        $m = $this->h->tag('morgen');
        $o = '';
        foreach ([['heute', 'Heute', $heute], ['morgen', ucfirst(Hausbesuche::tagText($m)), $m]] as [$w, $text, $tag]) {
            $an = $b['tag'] !== '' && ($b['tag'] === $tag || ($w === 'heute' && $b['tag'] < $heute));
            $o .= $eigen ? $this->form('tag', ['id' => $b['id'], 'wert' => $w], '<button class="vg-chip">' . $text . '</button>') : '<button type="submit" name="aktion" value="tag:' . $w . '" class="vg-chip' . ($an ? ' on' : '') . '" aria-pressed="' . ($an ? 'true' : 'false') . '">' . $text . '</button>';
        }
        return $o;
    }

    /** tel:-Link; am PC mit eigenem Telefon wählt core.js stattdessen dort ($telefon). */
    private function ruf(string $nummer, string $text, string $klasse, string $titel = '', bool $nurSymbol = false): string {
        // Am Handy braucht auch die Nummer aus dem Ort ihre Vorwahl (Praxis → Verzeichnis → Einstellungen)
        $this->vorwahl ??= Verzeichnis::einstellungen()['ortsvorwahl'];
        $ganz = Verzeichnis::schluessel($nummer, $this->vorwahl);
        $nr = $ganz !== null ? Verzeichnis::anzeige($ganz) : (string)preg_replace('/(?!^\+)\D/', '', trim(str_replace('(0)', '', $nummer)));
        return '<a class="' . ($nurSymbol ? $klasse : 'button ' . $klasse . ' mit-icon') . '" href="tel:' . V::h($nr) . '"' . ($this->telefon ? ' data-hb-ruf' : '') . ' title="' . V::h(($titel !== '' ? $titel : $text) . ': ' . $nummer) . '"' . ($nurSymbol ? ' aria-label="' . V::h($titel !== '' ? $titel : $text) . '"' : '') . '>' . V::icon('anruf') . ($nurSymbol ? '' : V::h($text)) . '</a>';
    }

    private function karte(string $adresse, string $klasse, bool $nurSymbol = false): string {
        return '<button type="button" class="' . $klasse . ($nurSymbol ? '' : ' mit-icon') . '" data-hb-karte="' . V::h($adresse) . '" title="Karte öffnen: ' . V::h($adresse) . '"' . ($nurSymbol ? ' aria-label="Karte öffnen"' : '') . '>' . V::icon('ort') . ($nurSymbol ? '' : 'Karte öffnen') . '</button>';
    }

    /** Heim in einem Zug: Bewohner, deren Recall fällig ist und die noch keinen Besuch haben. */
    private function mitnehmen(array $g): string {
        if (!$this->recall) return '';
        $da = [];
        foreach ($this->h->daten()->ordnen((int)$g['heim']['rid'], Verzeichnis::bewohner((int)$g['heim']['rid'])) as $w) $da[(int)$w['rid']] = $w;
        $faellig = $this->recall->faelligVon(array_keys($da));
        $tag = $g['besuche'][0]['tag'];
        $z = [];
        foreach ($da as $rid => $w) if (isset($faellig[$rid]) && !$this->h->offenFuer($rid)) $z[] = '<li><span><strong>' . V::h(Verzeichnis::name($w)) . '</strong><small>' . V::h(implode(', ', $faellig[$rid]) . ($w['stock'] !== '' ? ' · ' . $w['stock'] : '') . ($w['zimmer'] !== '' ? ' · Zi. ' . preg_replace('/^zi(mmer|\.)?\s*/iu', '', $w['zimmer']) : '')) . '</small></span>'
            . $this->form('dazunehmen', ['rid' => $rid, 'wert' => $tag <= Zeiten::heute() ? 'heute' : $tag], '<button class="secondary" aria-label="' . V::h(Verzeichnis::name($w)) . ' dazunehmen">Dazunehmen</button>') . '</li>';
        if (!$z) return '';
        $rest = array_splice($z, 4);
        return '<div class="hb-auch"><span class="hb-auchtitel">' . V::icon('glocke') . 'Hier auch fällig</span><ul>' . implode('', $z) . '</ul>' . ($rest ? '<details><summary>' . count($rest) . ' weitere</summary><ul>' . implode('', $rest) . '</ul></details>' : '') . '</div>';
    }

    // ---- Besuch rechts --------------------------------------------------------------------------------------------------------

    /** Kopf der Seite: der Patient des Besuchs. */
    private function patient(array $b): string {
        $e = $b['e'];
        $geb = (string)$e['geburt'];
        return Symbole::patientKarte(['vorname' => (string)$e['vorname'], 'nachname' => (string)$e['nachname'], 'nummer' => (string)$e['nummer'], 'geburtsdatum' => $geb, 'modul' => 'core', 'csrf' => Web::moduleCsrf($this->csrf, 'core'), 'quelle' => 'telefonbuch',
            'sicher' => (string)$e['nummer'] !== '' || !Verzeichnis::mehrdeutig(['nummer' => '', 'vorname' => $e['vorname'], 'nachname' => $e['nachname'], 'geburtsdatum' => $geb]), 'ohne' => ['anrufen', 'besuch', 'liste'],
            'info' => implode(' · ', array_filter([$geb !== '' ? 'geb. ' . Zeiten::lang($geb) : '', $e['nummer'] !== '' ? 'Nr. ' . $e['nummer'] : '']))]);
    }

    private function besuch(array $b, array $eingabe): string {
        $e = $b['e'];
        $marke = Web::moduleCsrf($this->csrf, 'core');
        $zurueck = '<a class="hb-zurueck" href="' . self::PFAD . ($b['stand'] === 'offen' ? '' : '?ansicht=erledigt') . '">' . V::icon('zurueck') . 'Zur Liste</a>' . $this->unterwegs?->dabei((int)$b['id']) . $this->unterwegs?->amBesuch((int)$b['id']);
        $stand = $this->listen ? ($this->listen)((int)$b['rid']) : null;
        $liste = $stand === null ? '' : '<section class="card hb-naechster"><h2>Für den nächsten Kontakt</h2>' . PatientenSeite::listeFeld((int)$b['rid'], $marke, $stand, true) . '</section>';
        $akte = $this->akte ? ($this->akte)($b['e'], $marke) : '';          // „Medikamente und Impfungen“ aus T2med (AkteLesen), nur am offenen Besuch
        $offen = $b['stand'] === 'offen';
        $druck = $this->drucke ? ($this->drucke)($b['e'], ['id' => (int)$b['id'], 'offen' => $offen], $offen && $akte !== '') : '';
        $zf = $this->ziffern?->zeigt($b) ? $this->ziffern->karte((int)$b['id']) : '';
        $doku = $this->doku?->karte((int)$b['id']) ?? '';
        if (!$offen) return $zurueck . $this->fertig($b) . $doku . $zf . $druck . (($stand['offen'] ?? 0) > 0 ? $liste : '');
        $dringend = (int)$b['dringend'] > 0;
        $von = $b['von'] !== '' ? $b['von'] : $this->besucher[1];
        $da = $stand !== null || $zf !== '' || $akte !== '' || $druck !== '' || $doku !== '';          // immer an derselben Stelle, auch die leere Liste: Beim Patienten fällt noch etwas ein, ohne danach zu suchen
        // Der erste Absendeknopf gilt für Enter: speichern, nie abhaken. Mit Liste oder Ziffern stehen Anschrift und Knöpfe als eigene Karte darüber, der Rest des Besuchs darunter.
        $enter = '<button type="submit" form="hb-form" name="aktion" value="speichern" class="nur-ansage" tabindex="-1" aria-hidden="true">Speichern</button>';
        $o = '<form method="post" action="' . self::PFAD . '" id="hb-form" class="hb-form">' . V::csrf($this->csrf) . '<input type="hidden" name="id" value="' . $b['id'] . '">';
        foreach (['grund' => $b['grund'], 'danach' => $b['danach'], 'routine' => (string)$b['routine'], 'dringend' => $dringend ? '1' : '', 'mitnehmen' => (string)json_encode($b['mitnehmen'], JSON_UNESCAPED_UNICODE), 'bestellt' => Hausbesuche::eingabeZeit(Hausbesuche::bestelltAm($b)), 'von' => $von] as $k => $w) if ($k !== 'von' || $zf === '') $o .= '<input type="hidden" name="vorher[' . $k . ']" value="' . V::h($w) . '">';
        $wert = static fn(string $k, string $sonst): string => is_string($eingabe[$k] ?? null) ? $eingabe[$k] : $sonst;
        $rufe = $b['rufe'];
        $tun = '<div class="hb-knoepfe" data-meldung-hier><button type="submit" form="hb-form" name="aktion" value="erledigt" class="primary mit-icon">' . V::icon('haken') . 'Besuch erledigt</button>'
            . ($rufe ? $this->ruf($rufe[0]['nummer'], ['Station' => 'Station anrufen', 'Heim' => 'Heim anrufen'][$rufe[0]['art']] ?? 'Anrufen', 'secondary', $rufe[0]['art']) : '')
            . ($b['karte'] !== '' ? $this->karte($b['karte'], 'secondary') : '');
        if (count($rufe) > 1) {
            $tun .= '<details class="hb-mehr"><summary>Weitere Nummern</summary><div>';
            foreach (array_slice($rufe, 1) as $r) $tun .= $this->ruf($r['nummer'], $r['art'] . ': ' . $r['nummer'], 'secondary', $r['art'] . ' anrufen');
            $tun .= '</div></details>';
        }
        $tun .= '</div>';
        $anfang = $zurueck . '<section class="card hb-besuch">' . $enter . $this->wohin($b) . ($da ? $tun . '</section>' . $druck . $doku . $zf . $liste . $akte . '<section class="card hb-besuch">' : '');
        $o .= ($da ? '' : $tun) . '<div class="hb-feld" id="hb-wann"><span class="hb-titel">Wann</span><div class="vg-chips hb-wann">' . $this->tagChips($b, false)
            . ($b['tag'] !== '' ? '<button type="submit" name="aktion" value="tag:ohne" class="vg-chip">Ohne Tag</button>' : '')
            . '<label class="hb-datum"><span class="nur-ansage">Anderer Tag</span><input type="date" name="datum" min="' . Zeiten::heute() . '" value="' . V::h($wert('datum', $b['tag'] >= Zeiten::heute() ? $b['tag'] : '')) . '"><button type="submit" name="aktion" value="tag:datum" class="vg-chip">Tag übernehmen</button></label>'
            . '<label class="vg-chip hb-dringend' . ($dringend ? ' on' : '') . '"><input type="hidden" name="dringend_da" value="1"><input type="checkbox" name="dringend" value="1"' . ($dringend ? ' checked' : '') . '><span>Dringend</span></label></div>' . self::zeitFeld('bestellt', 'Bestellt', Hausbesuche::bestelltAm($b))
            . ($b['tag'] === '' ? '<small class="muted">' . ($b['faellig'] !== '' ? 'Routine, fällig ab ' . Zeiten::lang($b['faellig']) : 'Noch kein Tag gewählt.') . '</small>' : (!in_array($b['tag'], [Zeiten::heute()], true) ? '<small class="muted">Vorgemerkt für ' . V::h(($b['tag'] < Zeiten::heute() ? 'den ' . Zeiten::lang($b['tag']) . ' (noch offen)' : Hausbesuche::tagText($b['tag']))) . '</small>' : '')) . '</div>';
        $o .= '<div class="hb-feld"><label class="hb-titel" for="hb-grund">Grund</label><textarea id="hb-grund" name="grund" rows="3" maxlength="' . Hausbesuche::GRUND_MAX . '">' . V::h($wert('grund', $b['grund'])) . '</textarea>' . $this->quellen($b) . '</div>';
        if ($b['tag'] !== '' && $zf === '') $o .= $this->von($von);          // sonst steht es in der Karte „Ziffern“
        $auswahl = $this->h->einstellungen()['mitnehmen'];
        $frei = array_diff($b['mitnehmen'], $auswahl);
        $o .= '<fieldset class="hb-feld"><legend class="hb-titel">Mitnehmen</legend><input type="hidden" name="mitnehmen_da" value="1"><div class="vg-chips">';
        foreach ($auswahl as $t) { $an = in_array($t, $b['mitnehmen'], true); $o .= '<label class="vg-chip' . ($an ? ' on' : '') . '"><input type="checkbox" name="mitnehmen[]" value="' . V::h($t) . '"' . ($an ? ' checked' : '') . '><span>' . V::h($t) . '</span></label>'; }
        $o .= '</div><input name="mitnehmen_frei" maxlength="200" value="' . V::h($wert('mitnehmen_frei', implode(', ', $frei))) . '" placeholder="Sonst noch" aria-label="Sonst noch mitnehmen"></fieldset>'
            . '<div class="hb-feld"><label class="hb-titel" for="hb-danach">Danach: Aufgabe für die Anmeldung</label>' . $this->danachChips('hb-danach') . '<input id="hb-danach" name="danach" maxlength="' . Hausbesuche::DANACH_MAX . '" value="' . V::h($wert('danach', $b['danach'])) . '" placeholder="z. B. Rezept, Überweisung, Labor"></div>';
        $w = (int)$b['routine'];
        $eigen = $w > 0 && !in_array($w, Hausbesuche::ROUTINE, true);
        $o .= '<fieldset class="hb-feld"><legend class="hb-titel">Routine</legend><div class="vg-chips">';
        foreach ([0 => 'Einmalig'] + array_combine(Hausbesuche::ROUTINE, array_map(static fn(int $n): string => "alle $n Wochen", Hausbesuche::ROUTINE)) as $n => $text) $o .= '<label class="vg-chip' . ($n === $w ? ' on' : '') . '"><input type="radio" name="routine" value="' . $n . '"' . ($n === $w ? ' checked' : '') . '><span>' . $text . '</span></label>';
        $o .= '<label class="vg-chip hb-frei' . ($eigen ? ' on' : '') . '"><input type="radio" name="routine" value="frei"' . ($eigen ? ' checked' : '') . '><span>alle</span><input type="number" name="routine_frei" min="1" max="' . Hausbesuche::ROUTINE_MAX . '" value="' . ($eigen ? $w : '') . '" aria-label="Wochen" inputmode="numeric"><span>Wochen</span></label></div>'
            . ($w > 0 ? '<small class="muted">Nach „Besuch erledigt“ steht der nächste von selbst an.</small>' : '') . '</fieldset>';
        return $anfang . $o . '<p class="hb-fuss"><button type="submit" name="aktion" value="speichern" class="secondary">Speichern</button><span class="hb-stand muted" role="status" data-hb-stand></span>'
            . '<button type="submit" form="hb-weg" class="ib rot" data-loeschen="Besuch entfällt?" title="Besuch entfällt" aria-label="Besuch entfällt">' . V::icon('loeschen') . '</button></p></form>'
            . $this->form('weg', ['id' => $b['id']], '', ' id="hb-weg" hidden') . '</section>' . ($da ? '' : $akte);
    }

    /** Wohin: Heim mit Wohnbereich und Zimmer bzw. eigene Anschrift; fehlt sie, gleich hier eintragen. */
    private function wohin(array $b): string {
        $w = $b['wohnt'];
        $o = '<div class="hb-wohin">' . V::icon($w ? 'pflegeheim' : 'ort') . '<div>';
        if ($w) $o .= '<strong>' . V::h(implode(' · ', array_filter([$w['heim'], $w['bereich'], $b['platz']['stock'], $w['zimmer'] !== '' ? 'Zimmer ' . preg_replace('/^zi(mmer|\.)?\s*/iu', '', $w['zimmer']) : ''], 'strlen'))) . '</strong>'
            . '<span>' . ($b['anschrift'] !== '' ? V::h(str_replace("\n", ', ', $b['anschrift'])) : 'Zum Heim ist keine Anschrift eingetragen.') . '</span>' . ($b['aus_fax'] ? '<small class="muted">Das Heim stammt aus dem Vorgang, im Verzeichnis steht noch keines.</small>' : '');
        elseif ($b['anschrift'] !== '') $o .= '<strong>' . V::h(str_replace("\n", ', ', $b['anschrift'])) . '</strong>' . ($b['karte'] === '' ? '<small class="muted">Für die Karte fehlen Straße, Postleitzahl oder Ort.</small>' : '');
        elseif ($this->verzeichnis) $o .= $this->form('anschrift', ['id' => $b['id']], '<label for="hb-anschrift">Anschrift fehlt</label><span class="hb-eingabe"><input id="hb-anschrift" name="anschrift" maxlength="' . Verzeichnis::ANSCHRIFT_MAX . '" required placeholder="Beispielweg 4, 12345 Beispielstadt"><button class="secondary">Eintragen</button></span>', ' class="hb-anschrift"');
        else $o .= '<strong>Anschrift fehlt</strong><small class="muted">Sie lässt sich im Verzeichnis eintragen.</small>';
        if ($w && $b['anschrift'] === '' && $this->verzeichnis) $o .= '<a class="ziel" href="' . V::h(PatientenSeite::PFAD . '?art=fest&id=' . $w['rid']) . '">Anschrift des Heims eintragen</a>';
        if (!$w && $b['platz']['text'] !== '') $o .= '<strong class="hb-platz">' . V::h($b['platz']['text']) . '</strong>';
        if ($k = array_filter([$b['platz']['klingel'] !== '' ? 'Klingel ' . $b['platz']['klingel'] : '', $b['platz']['weg']], 'strlen')) $o .= '<span>' . V::h(implode(' · ', $k)) . '</span>';
        // Rechte auf die Hausbesuche hat, wer diese Seite sieht; auf dem Ausdruck und in der Liste steht das nie
        if ($this->h->daten()->patient((int)$b['rid'])['palliativ'] !== '') $o .= '<span><span class="tag warn">palliativ</span></span>';
        // Luftlinie und Wegegeldzone; ausgeschaltet nur gemerkte Werte bzw. für Admins der Weg zur Einstellung
        $ent = EntfernungSeite::zeile($this->h->entfernung()->fuer($b['anschrift']), (string)$b['e']['versicherung'], $this->admin);
        return $o . $ent . $this->platz($b) . '</div></div>' . (str_contains($ent, 'ent-form') ? EntfernungSeite::formular($this->csrf, 'b' . $b['id']) : '');
    }

    /** Stockwerk, Tür, Klingel und Weg gleich vor Ort ergänzen; im Heim nur das Stockwerk. */
    private function platz(array $b): string {
        if (!$this->verzeichnis || $b['aus_fax'] || $b['anschrift'] === '') return '';
        $a = $this->h->daten()->patient((int)$b['rid']);
        $w = $b['wohnt'];
        $wert = $w ? ['h_stock' => $a['h_rid'] === (int)$w['rid'] ? $a['h_stock'] : ''] : array_intersect_key($a, ['stock' => 1, 'tuer' => 1, 'klingel' => 1, 'weg' => 1]);
        $feld = ['h_stock' => ['Stockwerk', Besuchsdaten::KURZ_MAX, $b['platz']['stock'] !== '' ? $b['platz']['stock'] . ' (Wohnbereich)' : 'z. B. 2'], 'stock' => ['Stockwerk', Besuchsdaten::KURZ_MAX, 'z. B. 2'], 'tuer' => ['Tür', Besuchsdaten::KURZ_MAX, 'z. B. links'],
            'klingel' => ['Klingel', Besuchsdaten::KLINGEL_MAX, 'falls anderer Name'], 'weg' => ['Hinweis zum Weg', Besuchsdaten::WEG_MAX, 'z. B. Eingang im Hof']];
        $innen = '';
        foreach ($wert as $k => $v) $innen .= '<input type="hidden" name="ang_vorher[' . $k . ']" value="' . V::h($v) . '"><label>' . $feld[$k][0] . '<input type="text" name="ang[' . $k . ']" maxlength="' . $feld[$k][1] . '" value="' . V::h($v) . '" autocomplete="off"'
            . (str_ends_with($k, 'stock') ? ' list="vz-stockwerke"' : '') . ' placeholder="' . V::h($feld[$k][2]) . '"></label>';
        return '<details class="hb-platzform"><summary>' . ($w ? 'Stockwerk' : 'Stockwerk und Tür') . ($b['platz']['text'] !== '' ? ' ändern' : ' eintragen') . '</summary>'
            . $this->form('platz', ['id' => $b['id']], '<div class="zf-ort">' . $innen . '</div><button class="secondary">Speichern</button>' . BesuchsdatenSeite::stockListe()) . '</details>';
    }

    /** „Besucht von“ als Chips; die eigene Rolle bzw. die letzte Wahl von heute ist vorgewählt. */
    private function von(string $an): string {
        $o = '<fieldset class="hb-feld"><legend class="hb-titel">Besucht von</legend><div class="vg-chips zf-wer">';
        foreach ($this->besucher[0] as $k => $text) $o .= '<label class="vg-chip' . ($k === $an ? ' on' : '') . '"><input type="radio" name="von" value="' . $k . '"' . ($k === $an ? ' checked' : '') . '><span>' . V::h($text) . '</span></label>';
        return $o . '</div></fieldset>';
    }

    private static function zeitFeld(string $name, string $label, int $z): string {
        return '<label class="hb-zeit">' . $label . '<input type="datetime-local" name="' . $name . '" max="' . date('Y-m-d') . 'T23:59" value="' . Hausbesuche::eingabeZeit($z) . '"></label>';
    }

    private function quellen(array $b): string {
        $l = array_map(fn(array $q): string => $this->module === null || in_array($q['modul'], $this->module, true) ? '<a class="ziel" href="' . V::h($q['link']) . '">' . V::h($q['text']) . '</a>' : V::h($q['text']), $b['quellen']);
        return ($l ? '<small class="muted">Woher: ' . implode(' · ', $l) . '</small>' : '') . ($b['zuletzt'] > 0 ? '<small class="muted">Letzter Hausbesuch am ' . date('d.m.Y', $b['zuletzt']) . '</small>' : '');
    }

    /** Erledigter Besuch: was war, was die Anmeldung noch tun soll, „Wieder öffnen“. */
    private function fertig(array $b): string {
        $um = Hausbesuche::besuchtAm($b);
        $bestellt = Hausbesuche::bestelltAm($b);
        $wer = $this->besucher[0][$b['von']] ?? Besuchsdaten::ROLLEN[explode(':', $b['von'])[0]] ?? '';
        $o = '<section class="card hb-besuch">' . $this->wohin($b) . '<div class="hb-feld"><p class="hb-text"><span class="tag ok">erledigt</span> ' . V::h('Besucht ' . self::wann($um) . ($wer !== '' ? ' von ' . $wer : ($b['erledigt_wer'] !== '' ? ' · ' . $b['erledigt_wer'] : ''))) . '</p>'
            . ($bestellt > 0 ? '<p class="hb-text"><span class="tag err">dringend</span> bestellt ' . V::h(self::wann($bestellt)) . '</p>' : '')
            . '<details class="hb-platzform"><summary>' . ($this->ziffern ? 'Uhrzeit ändern' : ($b['von'] === '' ? 'Eintragen, wer besucht hat' : 'Person oder Uhrzeit ändern')) . '</summary>'
            . $this->form('besucht', ['id' => $b['id']], ($this->ziffern ? '' : $this->von($b['von'])) . '<div class="hb-zeiten">' . ($bestellt > 0 ? self::zeitFeld('bestellt', 'Bestellt', $bestellt) : '') . self::zeitFeld('besucht', 'Besucht', $um) . '</div><button class="secondary">Speichern</button>', ' class="hb-form"') . '</details></div>';
        if ($b['grund'] !== '') $o .= '<div class="hb-feld"><span class="hb-titel">Grund</span><p class="hb-text">' . nl2br(V::h($b['grund'])) . '</p>' . $this->quellen($b) . '</div>';
        $o .= '<div class="hb-feld">' . ($b['danach_stand'] === 'erledigt' ? '<span class="hb-titel">Aufgabe für die Anmeldung</span><p class="hb-text">' . V::h($b['danach']) . ' <span class="tag ok">erledigt</span> <small class="muted">' . V::h(self::wann((int)$b['danach_zeit']) . ($b['danach_wer'] !== '' ? ' · ' . $b['danach_wer'] : '')) . '</small></p>'
            : $this->form('danach', ['id' => $b['id']], '<label class="hb-titel" for="hb-danach">Aufgabe für die Anmeldung</label>' . $this->danachChips('hb-danach') . '<span class="hb-eingabe"><input id="hb-danach" name="danach" maxlength="' . Hausbesuche::DANACH_MAX . '" value="' . V::h($b['danach']) . '"><button class="secondary">Speichern</button></span>')) . '</div>';
        return $o . $this->form('oeffnen', ['id' => $b['id']], '<button class="secondary mit-icon">' . V::icon('rueckgaengig') . 'Wieder öffnen</button>') . '</section>';
    }

    // ---- Vormerken, Einstellungen, Druck --------------------------------------------------------------------------------------

    /** Patient suchen, danach Tag und Grund; steht schon ein Besuch an, führt die Wahl gleich dorthin (Web). */
    public function neu(int $rid, string $q, array $eingabe = []): string {
        $e = $rid > 0 ? Verzeichnis::eintrag($rid) : null;
        if (!$e || $e['art'] !== 'patient') {
            $o = '<section class="card hb-neu"><h2>Hausbesuch vormerken</h2><form method="get" action="' . self::PFAD . '" data-rc-suche="' . V::h(Web::moduleCsrf($this->csrf, 'core')) . '" data-rc-ziel="' . self::PFAD . '"><input type="hidden" name="neu" value="1">'
                . '<label>Patient <input type="search" name="q" value="' . V::h($q) . '" autofocus placeholder="Patient suchen" title="Name, Geburtsdatum oder Patientennummer"></label><button class="primary" type="submit">Suchen</button></form>';
            if ($q !== '') {
                $l = Verzeichnis::liste('patient', $q, '', 20);
                $o .= $l ? '<ul class="hb-treffer">' : '<p class="leerstand">' . V::icon('suche') . 'Niemand gefunden.</p>';
                foreach ($l as $x) $o .= '<li><a href="' . self::adresse(['neu' => 1, 'rid' => $x['rid']]) . '">' . V::h(Verzeichnis::name($x)) . '</a> <span class="muted">' . ($x['geburt'] !== '' ? 'geb. ' . Zeiten::lang($x['geburt']) : '') . '</span></li>';
                if ($l) $o .= '</ul>';
            }
            return $o . '</section>';
        }
        $w = static fn(string $k): string => is_string($eingabe[$k] ?? null) ? $eingabe[$k] : '';
        $m = $this->h->tag('morgen');
        $tag = $w('wert') !== '' ? $w('wert') : 'heute';
        $wo = Verzeichnis::heimVon($e);
        $o = '<section class="card hb-neu"><h2>' . V::h(Verzeichnis::name($e)) . '</h2><p class="muted">' . V::h(implode(' · ', array_filter([$e['geburt'] !== '' ? 'geb. ' . Zeiten::lang($e['geburt']) : '', $wo ? $wo['text'] : str_replace("\n", ', ', (string)$e['anschrift'])], 'strlen'))) . '</p>';
        $innen = '<fieldset class="hb-feld"><legend class="hb-titel">Wann</legend><div class="vg-chips">';
        foreach (['heute' => 'Heute', 'morgen' => ucfirst(Hausbesuche::tagText($m)), 'ohne' => 'Noch ohne Tag', 'datum' => 'Am'] as $k => $text) $innen .= '<label class="vg-chip' . ($k === $tag ? ' on' : '') . ($k === 'datum' ? ' hb-frei' : '') . '"><input type="radio" name="wert" value="' . $k . '"' . ($k === $tag ? ' checked' : '') . '><span>' . $text . '</span>'
            . ($k === 'datum' ? '<input type="date" name="datum" min="' . Zeiten::heute() . '" value="' . V::h($w('datum')) . '" aria-label="Anderer Tag">' : '') . '</label>';
        $innen .= '<label class="vg-chip hb-dringend' . ($w('dringend') !== '' ? ' on' : '') . '"><input type="checkbox" name="dringend" value="1"' . ($w('dringend') !== '' ? ' checked' : '') . '><span>Dringend</span></label></div></fieldset>'
            . '<div class="hb-feld"><label class="hb-titel" for="hb-grund">Grund</label><textarea id="hb-grund" name="grund" rows="3" maxlength="' . Hausbesuche::GRUND_MAX . '" autofocus>' . V::h($w('grund')) . '</textarea></div>'
            . '<p class="hb-fuss"><button class="primary mit-icon" type="submit">' . V::icon('haken') . 'Vormerken</button><a class="button secondary" href="' . self::PFAD . '">Abbrechen</a></p>';
        return $o . $this->form('neu', ['rid' => $rid], $innen, ' class="hb-form"') . '</section>';
    }

    public function einstellungen(array $eingabe = []): string {
        $e = $this->h->einstellungen();
        $w = static fn(string $k, string $sonst): string => is_string($eingabe[$k] ?? null) ? $eingabe[$k] : $sonst;
        return '<section class="card hb-neu"><h2>Hausbesuche einstellen</h2>' . $this->form('einstellungen', [], '<div class="form-zwei"><label id="mitnehmen">Zum Mitnehmen, je Zeile eins<textarea name="mitnehmen" rows="8">' . V::h($w('mitnehmen', implode("\n", $e['mitnehmen']))) . '</textarea></label>'
            . '<label id="danach">Häufige Aufgaben danach, je Zeile eine<textarea name="danach" rows="8">' . V::h($w('danach', implode("\n", $e['danach']))) . '</textarea></label></div>'
            . '<label id="loeschen">Erledigte Besuche löschen nach (Tage)<input type="number" name="behalten" min="7" max="3650" required value="' . V::h($w('behalten', (string)$e['behalten'])) . '"></label>'
            . '<p class="muted">Eine Aufgabe, die die Anmeldung noch nicht abgehakt hat, hält ihren Besuch.</p><button class="primary" type="submit">Speichern</button>') . '</section>' . EntfernungSeite::karte($this->h->entfernung(), $this->entfernung, $this->admin, $this->csrf, ($eingabe['aktion'] ?? '') === 'entfernung' ? $eingabe : []);
    }

    /** Seite für die Tasche: heutige Besuche ($ansicht woche = auch die dieser Woche) nach Ort, mit Platz für Notizen. */
    public function druck(string $ansicht, string $praxis): string {
        $liste = $this->h->uebersicht();
        $abschnitte = $ansicht === 'woche' ? ['heute', 'woche'] : ['heute'];
        $innen = '';
        foreach ($abschnitte as $a) {
            if ($liste[$a] && count($abschnitte) > 1) $innen .= '<h2>' . Hausbesuche::ABSCHNITTE[$a] . '</h2>';
            foreach ($liste[$a] as $i => $g) {
                $innen .= '<section><h3>' . ($i + 1) . '. ' . V::h($g['name']) . '</h3>' . ($g['heim'] ? '<p>' . V::h(implode(' · ', array_filter([str_replace("\n", ', ', $g['anschrift']), $g['rufe'] ? 'Tel. ' . $g['rufe'][0]['nummer'] : ''], 'strlen'))) . '</p>' : '');
                foreach ($g['besuche'] as $b) {
                    $wo = $b['wohnt'] ? implode(', ', array_filter([$b['wohnt']['bereich'], $b['platz']['stock'], $b['wohnt']['zimmer'] !== '' ? 'Zimmer ' . preg_replace('/^zi(mmer|\.)?\s*/iu', '', $b['wohnt']['zimmer']) : ''], 'strlen')) : implode(' · ', array_filter([str_replace("\n", ', ', $b['anschrift']), $b['platz']['text'], $b['platz']['klingel'] !== '' ? 'Klingel ' . $b['platz']['klingel'] : '', $b['platz']['weg']], 'strlen'));
                    $offen = array_filter($this->listen ? (($this->listen)((int)$b['rid'])['punkte'] ?? []) : [], static fn(array $p): bool => !$p['zu']);
                    $innen .= '<article><div><strong>' . V::h($b['name']) . '</strong>' . ($b['e']['geburt'] !== '' ? ', geb. ' . Zeiten::lang($b['e']['geburt']) : '') . ((int)$b['dringend'] > 0 ? ' <b class="dringend">dringend</b>' : '') . ($a === 'woche' ? ' · ' . V::h(Hausbesuche::tagText($b['tag'])) : '')
                        . ($wo !== '' ? '<br>' . V::h($wo) : '') . ($b['rufe'] ? '<br>Tel. ' . V::h(implode(', ', array_map(static fn(array $r): string => $r['nummer'] . ' (' . $r['art'] . ')', array_slice($b['rufe'], 0, 2)))) : '')
                        . ($b['grund'] !== '' ? '<p>' . nl2br(V::h($b['grund'])) . '</p>' : '') . ($b['mitnehmen'] ? '<p>Mitnehmen: ' . V::h(implode(', ', $b['mitnehmen'])) . '</p>' : '') . ($b['danach'] !== '' ? '<p>Danach: ' . V::h($b['danach']) . '</p>' : '')
                        . PatientenSeite::listeKaestchen($offen) . '</div><div class="notiz"><small>Notizen</small></div></article>';
                }
                $innen .= '</section>';
            }
        }
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Hausbesuche – ' . V::h($praxis !== '' ? $praxis : 'Praxisherz') . '</title><link rel="stylesheet" href="' . V::datei('hausbesuche-druck.css') . '"><script src="' . V::datei('core.js') . '" defer></script></head><body>'
            . '<p class="leiste"><button type="button" data-print>Drucken</button> <a href="' . self::PFAD . '/druck' . ($ansicht === 'woche' ? '">Nur heute' : '?ansicht=woche">Mit dieser Woche') . '</a> <a href="' . self::PFAD . '">Zurück</a></p>'
            . '<h1>Hausbesuche ' . Zeiten::lang(Zeiten::heute()) . '</h1>' . ($innen !== '' ? $innen : '<p>Kein Besuch.</p>') . '</body></html>';
    }
}
