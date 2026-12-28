<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Oberfläche der Ausdrucke aus T2med (Besuchsdruck): Karte am Hausbesuch und in der Patientenübersicht, „Noch keinem Patienten zugeordnet“ und die Ansicht zum Lesen.
 *
 * Ein Ausdruck zeigt nur den Stand seines Tages. Das Datum steht deshalb groß bei jedem; nie „aktueller Plan“, nie „Impfstatus“. In Adressen steht nur die Zufallskennung.
 */
final class BesuchsdruckSeite {
    public const ANSICHT = '/patienten/ausdruck/';
    public const LISTE = HausbesuchSeite::PFAD . '?ansicht=ausdrucke';
    private const SYMBOLE = ['plan' => 'tablette', 'impfung' => 'spritze', 'sonstiges' => 'dokument'];
    /** So viele wartende stehen am Besuch zur Auswahl. */
    private const AM_BESUCH = 10;

    /** @param bool $akte Recht „Akte“; ohne es gibt es weder Karte noch Bild. @param bool $suche Recht auf das Verzeichnis (Patientensuche) */
    public function __construct(private Besuchsdruck $d, private string $csrf, private bool $akte, private bool $suche) {}

    private function form(string $pfad, string $aktion, array $felder, string $inhalt, string $extra = ''): string {
        $o = '<form method="post" action="' . $pfad . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $k => $v) $o .= '<input type="hidden" name="' . $k . '" value="' . V::h((string)$v) . '">';
        return $o . $inhalt . '</form>';
    }

    private static function tag(int $zeit): string { return date('d.m.Y', $zeit); }
    private static function seiten(int $n): string { return $n === 1 ? '1 Seite' : $n . ' Seiten'; }
    private static function gedruckt(array $z): string {
        $t = date('Y-m-d', (int)$z['gedruckt']);
        return 'gedruckt ' . ($t === Zeiten::heute() ? 'heute' : ($t === Zeiten::plus(Zeiten::heute(), -1) ? 'gestern' : self::tag((int)$z['gedruckt']))) . ' ' . date('H:i', (int)$z['gedruckt']);
    }
    private static function bald(array $z): string { return (int)$z['zeit'] < time() - Besuchsdruck::BALD_TAGE * 86400 ? 'wird am ' . self::tag((int)$z['zeit'] + Besuchsdruck::WARTEN_TAGE * 86400) . ' gelöscht' : ''; }

    private static function artChips(string $an): string {
        $o = '<fieldset class="hb-feld bd-art"><legend class="hb-titel">Art</legend><div class="vg-chips">';
        foreach (Besuchsdruck::ARTEN as $k => $t) $o .= '<label class="vg-chip' . ($k === $an ? ' on' : '') . '"><input type="radio" name="art" value="' . $k . '"' . ($k === $an ? ' checked' : '') . '><span>' . $t . '</span></label>';
        return $o . '</div></fieldset>';
    }

    private function bilder(array $z, string $von = ''): string {
        $n = $this->d->ansehbar($z);
        if ($n === 0) return '<p class="leerstand">' . V::icon('warnung') . ($z['grund'] === 'unlesbar' ? 'Der Ausdruck ließ sich nicht lesen.' : 'Der Ausdruck fehlt.') . ' Bitte neu drucken.</p>';
        $o = '';
        for ($i = 1; $i <= $n; $i++) $o .= '<a class="bd-blatt" href="' . self::ANSICHT . $z['kennung'] . $von . '" title="Groß ansehen"><img src="' . self::ANSICHT . $z['kennung'] . '/' . $i . '" alt="Seite ' . $i . ' von ' . (int)$z['seiten'] . '" loading="lazy"></a>';
        return $o;
    }

    // ---- Oben auf „Hausbesuche“ -----------------------------------------------------------------------------------------------

    public function kasten(int $verworfen = 0): string {
        $n = count($this->d->wartend());
        $o = $verworfen > 0 ? '<p class="uw-dabei uw-warnung">' . ($verworfen === 1 ? '1 Ausdruck ließ' : $verworfen . ' Ausdrucke ließen') . ' sich nicht übernehmen. Bitte neu drucken.</p>' : '';
        if ($n === 0) return $o;
        if (!$this->akte) return $o . '<p class="uw-dabei">' . V::icon('drucken') . ($n === 1 ? '1 Ausdruck wartet' : $n . ' Ausdrucke warten') . ' auf die Zuordnung. Das geht nur mit dem Recht „Akte“.</p>';
        return $o . '<section class="card bd-kasten"><h2>Noch keinem Patienten zugeordnet <span class="badge">' . $n . '</span></h2><a class="button primary mit-icon" href="' . V::h(self::LISTE) . '">' . V::icon('drucken') . 'Zuordnen</a></section>';
    }

    // ---- Seite „Noch keinem Patienten zugeordnet“ -----------------------------------------------------------------------------

    public function seite(string $kennung): string {
        $l = $this->d->wartend();
        $z = $l[0] ?? null;
        foreach ($l as $x) if ($x['kennung'] === $kennung) $z = $x;
        $gewaehlt = $z !== null && $z['kennung'] === $kennung;
        $o = '<div class="hb-raster' . ($gewaehlt ? '' : ' hb-auto') . '"><aside class="vg-spalte hb-spalte"><div class="vg-kopf"><h2>Ohne Patienten</h2></div>';
        if (!$l) return $o . '<p class="leerstand">' . V::icon('haken') . 'Alles zugeordnet.</p><p><a href="' . HausbesuchSeite::PFAD . '">Zu den Hausbesuchen</a></p></aside><div class="hb-rechts"><section class="card"><p class="leerstand">' . V::icon('drucken') . 'Hier erscheint, was Praxisherz keinem Patienten sicher zuordnen konnte.</p></section></div></div>';
        $o .= '<ul class="hb-liste">';
        foreach ($l as $x) $o .= '<li class="vg-zeile ' . (in_array($x['grund'], Besuchsdruck::FEST, true) ? 'rot' : 'gelb') . ($x['kennung'] === $z['kennung'] ? ' aktiv' : '') . '"><a class="vg-zeile-kopf" href="' . V::h(self::LISTE . '&d=' . $x['kennung']) . '"><span><strong>' . (Besuchsdruck::GRUENDE[$x['grund']] ?? 'Kein Patient erkannt') . '</strong><small>'
            . V::h(implode(' · ', array_filter([$x['art'] !== 'sonstiges' ? Besuchsdruck::ARTEN[$x['art']] : '', self::gedruckt($x)]))) . '</small>' . (($b = self::bald($x)) !== '' ? '<small class="bd-alt">' . $b . '</small>' : '') . '</span></a></li>';
        return $o . '</ul></aside><div class="hb-rechts"><a class="hb-zurueck" href="' . V::h(self::LISTE) . '">' . V::icon('zurueck') . 'Zur Liste</a>' . $this->wohin($z) . '<section class="card bd-vorschau">' . $this->bilder($z) . '</section></div></div>';
    }

    private function wohin(array $z): string {
        $weg = $this->form(HausbesuchSeite::PFAD, 'ausdruck-loeschen', ['ausdruck' => $z['kennung'], 'wo' => 'liste'], '<button class="ib rot" title="Ausdruck löschen" aria-label="Ausdruck löschen" data-loeschen="Ausdruck löschen?">' . V::icon('loeschen') . '</button>', ' class="bd-weg"');
        $kopf = '<section class="card bd-wohin"><div class="bd-kopf"><h2>';
        if (in_array($z['grund'], Besuchsdruck::FEST, true) || $this->d->ansehbar($z) < 1) return $kopf . Besuchsdruck::GRUENDE[$z['grund'] ?: 'unlesbar'] . '</h2>' . $weg . '</div><p>' . (['zu_lang' => 'Mehr als 10 Seiten. Bitte einzeln drucken und diesen Ausdruck löschen.', 'zu_gross' => 'Der Ausdruck ist zu groß. Bitte nur den Medikationsplan oder die Impfliste drucken und diesen löschen.'][$z['grund']] ?? 'Bitte neu drucken und diesen Ausdruck löschen.') . '</p></section>';
        $viele = $z['grund'] === 'mehrere';
        $frage = $viele ? ' data-frage="Wirklich nur ein Patient?"' : '';
        $o = $kopf . 'Zu wem gehört das?</h2>' . $weg . '</div>' . ($viele ? '<p class="uw-hinweis">In diesem Ausdruck stehen mehrere Patienten. Bitte jeden einzeln drucken und diesen löschen.</p>' : '');
        $innen = '';
        $v = (int)$z['vorschlag'] > 0 ? Verzeichnis::eintrag((int)$z['vorschlag']) : null;
        if ($v && $v['art'] === 'patient') $innen .= '<p class="bd-vermutlich"><span>Vermutlich: <strong>' . V::h(Verzeichnis::name($v)) . '</strong>' . ($v['geburt'] !== '' ? ', geb. ' . Zeiten::lang($v['geburt']) : '') . '</span><button class="primary mit-icon" name="vorschlag" value="' . (int)$v['rid'] . '"' . $frage . '>' . V::icon('haken') . 'Ja, zuordnen</button></p>';
        $innen .= self::artChips($z['art']);
        $innen .= $this->suche ? '<div class="hb-feld"><label class="hb-titel" for="bd-suche">' . ($v ? 'Oder anderer Patient' : 'Patient') . '</label><input type="search" id="bd-suche" data-bd-suche placeholder="Patient suchen" title="Name, Geburtsdatum oder Patientennummer"><input type="hidden" name="rid" value="">'
                . '<p class="bd-gewaehlt" data-bd-gewaehlt hidden><span role="status"></span><button class="primary mit-icon"' . $frage . '>' . V::icon('haken') . 'Zuordnen</button></p></div>'
            : '<p class="muted">Suchen kann nur, wer das Verzeichnis öffnen darf. Am Hausbesuch geht es ohne Suche.</p>';
        return $o . $this->form(HausbesuchSeite::PFAD, 'ausdruck-zuordnen', ['ausdruck' => $z['kennung'], 'wo' => 'liste'], $innen, ' class="hb-form" data-bd-form data-nicht-merken') . '</section>';
    }

    // ---- Karte am Besuch und in der Übersicht ---------------------------------------------------------------------------------

    /**
     * @param array $e Patient aus dem Verzeichnis
     * @param ?array{id:int, offen:bool, handy?:array{falsch:list<string>, alt:list<string>}} $besuch null = Patientenübersicht; handy = Unterwegs::druckHinweis
     * @param bool $t2med steht auf der Seite auch die Karte aus der eAkte? Am Besuch darunter, in der Übersicht darüber
     */
    public function karte(array $e, ?array $besuch, bool $t2med): string {
        if (!$this->akte) return '';
        $rid = (int)$e['rid'];
        $da = $this->d->gueltig($rid);
        ['falsch' => $falsch, 'alt' => $alt] = $besuch['handy'] ?? ['falsch' => [], 'alt' => []];
        $wartet = $besuch ? array_values(array_filter($this->d->wartend(), static fn(array $z): bool => !in_array($z['grund'], Besuchsdruck::FEST, true))) : [];
        if (!$da && !$wartet && !$falsch && !$alt && !($besuch && $besuch['offen'] && Besuchsdruck::drucker())) return '';
        $pfad = $besuch ? HausbesuchSeite::PFAD : PatientenSeite::PFAD;
        $wo = $besuch ? ['wo' => 'besuch', 'id' => $besuch['id']] : ['wo' => 'uebersicht', 'rid' => $rid];
        $von = $besuch ? '?von=' . $besuch['id'] : '';
        $o = '<section class="card bd-karte" id="ausdrucke"><h2>Ausdrucke aus T2med</h2>';
        if ($falsch) $o .= '<p class="uw-dabei uw-warnung">Auf dem Handy von ' . V::h(implode(' und ', $falsch)) . ' ist noch ein Ausdruck, der hier entfernt wurde. Bitte dort „Abgleichen“.</p>';
        if ($alt) $o .= '<p class="uw-hinweis">Auf dem Handy von ' . V::h(implode(' und ', $alt)) . ' ist noch der alte Stand. Bitte dort neu holen.</p>';
        if (!$da) $o .= '<p class="muted">Kein Ausdruck.' . (Besuchsdruck::drucker() ? ' In T2med auf den Drucker „Hausbesuch“ drucken.' : '') . '</p>';
        else {
            if ($t2med) $o .= '<p class="muted small">Hier steht, was zuletzt gedruckt wurde. Was T2med heute liefert, steht ' . ($besuch ? 'weiter unten' : 'darüber') . '.</p>';
            $o .= '<ul class="bd-liste">';
            foreach ($da as [$z, $vorig]) $o .= '<li>' . $this->zeile($z, $vorig, $von, $pfad, $wo) . '</li>';
            $o .= '</ul><p class="muted small">Seitdem kann sich in T2med etwas geändert haben.' . (in_array('impfung', array_map(static fn(array $x): string => $x[0]['art'], $da), true) ? ' Die Impfliste sagt nicht, welcher Impfschutz besteht.' : '') . '</p>';
        }
        return $o . ($wartet ? $this->wartetHier($wartet, $e, $pfad, $wo, $von) : '') . '</section>';
    }

    private function zeile(array $z, ?array $vorig, string $von, string $pfad, array $wo): string {
        $art = (string)$z['art'];
        $alt = Besuchsdruck::alt($z);
        $fehlt = $this->d->ansehbar($z) < 1;
        $innen = V::icon(self::SYMBOLE[$art]) . '<span><strong>' . Besuchsdruck::ARTEN[$art] . '</strong><b>Ausdruck vom ' . self::tag((int)$z['gedruckt']) . '</b><small>' . ($fehlt ? 'Der Ausdruck fehlt, bitte neu drucken.' : self::seiten((int)$z['seiten'])) . ($z['laut'] !== '' ? ' · Im Ausdruck steht: ' . Zeiten::lang($z['laut']) : '') . '</small>'
            . ($alt ? '<em>älter als 3 Monate, bitte neu drucken</em>' : '') . '</span>';
        $o = $fehlt ? '<div class="bd-zeile">' . $innen . '</div>' : '<a class="bd-zeile' . ($alt ? ' alt' : '') . '" href="' . self::ANSICHT . $z['kennung'] . $von . '">' . $innen . V::icon('weiter') . '</a>';
        $o .= '<div class="bd-unten">' . $this->form($pfad, 'ausdruck-loesen', $wo + ['ausdruck' => $z['kennung']], '<button class="link">Falscher Patient?</button>', ' class="bd-falsch"') . '<details class="bd-mehr"><summary>Mehr</summary><div>' . $this->form($pfad, 'ausdruck-art', $wo + ['ausdruck' => $z['kennung']], self::artChips($art) . '<button class="secondary">Art ändern</button>', ' class="hb-form"')
            . '<div class="bd-knoepfe"><span>Löschen</span>' . $this->form($pfad, 'ausdruck-loeschen', $wo + ['ausdruck' => $z['kennung']], '<button class="ib rot" title="Ausdruck löschen" aria-label="' . Besuchsdruck::ARTEN[$art] . ' löschen" data-loeschen="' . ($vorig ? 'Auch den vorigen löschen?' : 'Ausdruck löschen?') . '">' . V::icon('loeschen') . '</button>') . '</div>';
        if ($vorig) $o .= '<p class="small"><a href="' . self::ANSICHT . $vorig['kennung'] . $von . '">Voriger Ausdruck vom ' . self::tag((int)$vorig['gedruckt']) . '</a> <span class="muted">(noch bis ' . self::tag((int)$vorig['ersetzt'] + Besuchsdruck::VORIGER_TAGE * 86400) . ')</span></p>';
        return $o . '</div></details></div>';
    }

    /** Wartende Ausdrucke gleich am Besuch: ansehen und diesem Patienten zuordnen, ohne Suche. */
    private function wartetHier(array $l, array $e, string $pfad, array $wo, string $von): string {
        $n = count($l);
        usort($l, static fn(array $a, array $b): int => ((int)$b['vorschlag'] === (int)$e['rid']) <=> ((int)$a['vorschlag'] === (int)$e['rid']));
        $o = '<details class="bd-wartet"' . ((int)$l[0]['vorschlag'] === (int)$e['rid'] ? ' open' : '') . '><summary><strong>' . ($n === 1 ? '1 Ausdruck wartet' : $n . ' Ausdrucke warten') . '</strong> – gehört ' . ($n === 1 ? 'er' : 'einer') . ' hierher?</summary>';
        foreach (array_slice($l, 0, self::AM_BESUCH) as $z) $o .= '<div class="bd-hier"><div class="bd-klein">' . $this->bilder($z, $von) . '</div>' . $this->form($pfad, 'ausdruck-zuordnen', $wo + ['ausdruck' => $z['kennung']],
            '<p>' . V::h(ucfirst(self::gedruckt($z))) . ' · ' . self::seiten((int)$z['seiten']) . '<br><small class="muted">' . (Besuchsdruck::GRUENDE[$z['grund']] ?? '') . '</small></p>' . self::artChips($z['art']) . '<button class="primary" data-frage="' . ($z['grund'] === 'mehrere' ? 'Wirklich nur ein Patient?' : 'Wirklich zuordnen?') . '">' . V::h(trim($e['vorname'] . ' ' . $e['nachname'])) . ' zuordnen</button>', ' class="hb-form"') . '</div>';
        return $o . ($n > self::AM_BESUCH ? '<p><a href="' . V::h(self::LISTE) . '">Alle ansehen</a></p>' : '') . '</details>';
    }

    // ---- Lesen ----------------------------------------------------------------------------------------------------------------

    /**
     * Eigene schlichte Seite: Name, Geburtsdatum und Datum über den Seiten, damit nie ein fremder Plan unbemerkt bleibt. Vergrößern mit zwei Fingern oder „Größer“.
     * @param ?array{string, array} $loesen Pfad und Felder für „Falscher Patient?“; null = hier nicht möglich
     */
    public function ansicht(array $z, string $zurueck, ?array $loesen = null): string {
        $e = (int)$z['rid'] > 0 ? Verzeichnis::eintrag((int)$z['rid']) : null;
        $alt = Besuchsdruck::alt($z);
        $n = $this->d->ansehbar($z);
        $o = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Ausdruck</title><link rel="stylesheet" href="' . V::datei('core.css') . '"></head><body class="bd-seite" translate="no">'
            . '<input type="checkbox" id="bd-gross" class="nur-ansage"><header class="bd-oben"><a class="button secondary mit-icon" href="' . V::h($zurueck) . '">' . V::icon('zurueck') . 'Zurück</a><label for="bd-gross" class="button secondary"><span>Größer</span><span>Kleiner</span></label>'
            . ($e && $loesen ? $this->form($loesen[0], 'ausdruck-loesen', $loesen[1] + ['ausdruck' => $z['kennung']], '<button class="link">Falscher Patient?</button>', ' class="bd-falsch"') : '')
            . '<p><strong>' . ($e ? V::h(Verzeichnis::name($e)) . '</strong>' . ($e['geburt'] !== '' ? ', geb. ' . Zeiten::lang($e['geburt']) : '') : 'Noch nicht zugeordnet</strong>') . '<b>Ausdruck vom ' . self::tag((int)$z['gedruckt']) . '</b>' . Besuchsdruck::ARTEN[$z['art']] . ((int)$z['ersetzt'] > 0 ? ' · ersetzt' : '')
            . ($z['laut'] !== '' ? ' · Im Ausdruck steht: ' . Zeiten::lang($z['laut']) : '') . '</p></header>' . ($alt ? '<p class="bd-warnung">Älter als 3 Monate. Bitte neu drucken.</p>' : '');
        if (in_array($z['grund'], Besuchsdruck::FEST, true) || $n < (int)$z['seiten']) $o .= '<p class="bd-warnung">Der Ausdruck ist unvollständig. Bitte neu drucken.</p>';
        $o .= '<main class="bd-blaetter">';
        for ($i = 1; $i <= $n; $i++) $o .= '<figure' . ($this->quer($z, $i) ? ' class="quer"' : '') . '><img src="' . self::ANSICHT . $z['kennung'] . '/' . $i . '" alt="Seite ' . $i . '"><figcaption>Seite ' . $i . ' von ' . (int)$z['seiten'] . '</figcaption></figure>';
        return $o . '</main></body></html>';
    }

    /** Querformat (so ist der bundeseinheitliche Medikationsplan)? Braucht am Handy mehr Vergrößerung. */
    private function quer(array $z, int $seite): bool { $m = @getimagesizefromstring((string)$this->d->bild($z['kennung'], $seite)); return $m && $m[0] > $m[1]; }

    // ---- Einstellungen --------------------------------------------------------------------------------------------------------

    /** Nur für Admins: Frist und Mitnehmen aufs Handy. */
    public static function einstellung(array $einst, bool $handy, string $csrf, array $eingabe = []): string {
        return '<section class="card hb-neu" id="ausdrucke"><div class="kartenkopf"><h2>Ausdrucke aus T2med</h2>' . V::hilfe('Medikationsplan und Impfliste, in T2med auf den Drucker „Hausbesuch“ gedruckt. Der letzte Ausdruck bleibt für den nächsten Hausbesuch da; unter „Sonstiges“ bleiben auch frühere. Ein ersetzter und einer ohne Patienten bleiben 14 Tage.') . '</div>'
            . '<form method="post" action="' . HausbesuchSeite::PFAD . '">' . V::csrf($csrf) . '<input type="hidden" name="aktion" value="ausdruck-einst"><label>Löschen nach so vielen Monaten ohne Hausbesuch<input type="number" name="monate" min="1" max="60" required value="' . V::h((string)($eingabe['monate'] ?? $einst['ausdruck'])) . '"></label>'
            . V::checkbox('handy', '1', 'Ausdrucke mit „Unterwegs“ aufs Handy mitnehmen', $handy) . '<button class="primary" type="submit">Speichern</button></form></section>';
    }
}
