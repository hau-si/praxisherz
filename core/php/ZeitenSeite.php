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

    /** @param array<string,string> $nutzer Modul-ID → Name der Module, die die Zeiten bekommen */
    /** @param ?bool $verteilt true = Module haben den aktuellen Stand, false = Verteilung läuft, null = unbekannt (kein Dienst) */
    public function __construct(private Zeiten $z, private string $csrf, private array $nutzer = [], private ?bool $verteilt = null, private bool $google = false, private ?array $googleStand = null) {}

    /** Praxisaushang (Vorlage, automatischer Druck) und die Drucker der Praxis (Praxis → Drucker), von Web::zeitenSeite gesetzt. */
    public ?Aushang $aushang = null;
    /** Letzter gescheiterter Versuch des Verteilens (Meldung des Dienstes), von Web::zeitenSeite gesetzt, solange die Module den Stand nicht haben. */
    public ?array $verteilFehler = null;
    /** @var list<string> */
    public array $drucker = [];

    private function form(string $aktion, string $inhalt, string $klasse = ''): string {
        return '<form method="post" action="' . self::PFAD . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . '>' . V::csrf($this->csrf)
            . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">' . $inhalt . '</form>';
    }

    private static function knopf(string $href, string $text, bool $an = false): string {
        return '<a class="button' . ($an ? '' : ' secondary') . '" href="' . V::h($href) . '">' . V::h($text) . '</a>';
    }

    /** Unterreiter von „Einstellungen“ (Entwurf A vom 02.12.2026): selten Gebrauchtes. */
    public const EINSTELLUNGEN = ['feiertage' => 'Feiertage', 'dienst' => 'Bereitschaftsdienst', 'praxen' => 'Vertretungspraxen'];

    /** Reiter oben rechts im Seitenkopf (Entwurf A, 02.12.2026): Kalender | Urlaube | Regelmäßige Zeiten | Aushang | Einstellungen, dazu „Schließung“. */
    public static function werkzeuge(string $ansicht): string {
        return V::reiter(self::PFAD, 'Kalender', 'st:kalender', $ansicht === '') . V::reiter(self::PFAD . '?ansicht=urlaube', 'Urlaube', 'st:liste', $ansicht === 'urlaube')
            . V::reiter(self::PFAD . '?ansicht=woche', 'Regelmäßige Zeiten', 'st:zeit', $ansicht === 'woche')
            . V::reiter(self::PFAD . '?ansicht=aushang', 'Aushang', '/verwaltung/drucker', $ansicht === 'aushang')
            . V::reiter(self::PFAD . '?ansicht=feiertage', 'Einstellungen', 'st:zahnrad', isset(self::EINSTELLUNGEN[$ansicht]))
            . '<a class="button mit-icon" href="' . self::PFAD . '?neu=1">' . V::icon('st:plus') . 'Schließung</a>';
    }

    /** Stand der Verteilung (über dem Inhalt). */
    private function kopf(string $ansicht): string {
        $k = '';   // Reiter stehen seit Basis beta.63 oben rechts im Seitenkopf (werkzeuge()); Unterreiter der Einstellungen als Chips
        if (isset(self::EINSTELLUNGEN[$ansicht])) {
            $k = '<nav class="zt-unter" aria-label="Einstellungen der Öffnungszeiten">';
            foreach (self::EINSTELLUNGEN as $a => $t) $k .= '<a class="' . ($a === $ansicht ? 'on' : '') . '" href="' . self::PFAD . '?ansicht=' . $a . '"' . ($a === $ansicht ? ' aria-current="true"' : '') . '>' . V::h($t) . '</a>';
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

    /** @return array<string,string> Datum → Klasse (u = geschlossen, f = Feiertag, s = Sonderöffnung) */
    private function tage(int $jahr): array {
        $out = [];
        foreach ($this->z->feiertagsliste($jahr) as $t) if ($t['aktiv']) $out[$t['datum']] = 'f';
        foreach ($this->z->ereignisse() as $e) {
            for ($d = $e['von']; $d <= $e['bis']; $d = Zeiten::plus($d, 1)) if (!isset($out[$d]) || $e['art'] !== 'sonder') $out[$d] = $e['art'] === 'sonder' ? 's' : 'u';
        }
        return $out;
    }

    private function kalender(string $monat, ?array $gewaehlt): string {
        [$j, $m] = array_map('intval', explode('-', $monat));
        $erster = new \DateTimeImmutable(sprintf('%04d-%02d-01', $j, $m));
        $vor = $erster->modify('-1 month')->format('Y-m'); $nach = $erster->modify('+1 month')->format('Y-m');
        $tage = $this->tage($j);
        $heute = Zeiten::heute();
        $o = '<section class="card"><div class="zt-monat"><a class="button secondary small" href="' . self::PFAD . '?monat=' . $vor . '" aria-label="Voriger Monat">‹</a>'
            . '<h2>' . self::MONATE[$m] . ' ' . $j . '</h2><a class="button secondary small" href="' . self::PFAD . '?monat=' . $nach . '" aria-label="Nächster Monat">›</a></div><div class="zt-kal">';
        foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $t) $o .= '<span class="h">' . $t . '</span>';
        $o .= str_repeat('<span class="leer"></span>', (int)$erster->format('N') - 1);
        for ($t = 1; $t <= (int)$erster->format('t'); $t++) {
            $d = sprintf('%04d-%02d-%02d', $j, $m, $t);
            $k = ['t'];
            if (isset($tage[$d])) $k[] = $tage[$d];
            if ((int)(new \DateTimeImmutable($d))->format('N') >= 6) $k[] = 'we';
            if ($d === $heute) $k[] = 'heute';
            if ($gewaehlt && $d >= $gewaehlt['von'] && $d <= $gewaehlt['bis']) $k[] = 'sel';
            $o .= '<a class="' . implode(' ', $k) . '" href="' . self::PFAD . '?monat=' . $monat . '&amp;tag=' . $d . '" title="' . Zeiten::lang($d) . '">' . $t . '</a>';
        }
        $o .= '</div><p class="zt-leg"><span><i class="u"></i>geschlossen</span><span><i class="f"></i>Feiertag</span><span><i class="s"></i>Sonderöffnung</span></p>'
            . '<p class="muted small">Tag anklicken: vorhandenen Eintrag öffnen oder neue Schließung für diesen Tag.</p></section>';
        return $o;
    }

    private static function artTag(string $art): string {
        return match ($art) {
            'feiertag' => '<span class="tag warn">Feiertag</span>', 'sonder' => '<span class="tag zt-sonder">Sonderöffnung</span>',
            default => '<span class="tag zt-zu">' . V::h(Zeiten::ARTEN[$art] ?? $art) . '</span>',
        };
    }

    private function naechste(): string {
        $p = $this->z->paket();
        $o = '<section class="card"><h2>Als Nächstes</h2>';
        if (!$p['ereignisse']) return $o . '<p class="muted leerstand">Keine Schließungen eingetragen.' . ($this->z->feiertage()['land'] === '' ? ' Für Feiertage unter „Feiertage“ das Bundesland wählen.' : '') . '</p></section>';
        $o .= '<ul class="zt-liste">';
        foreach (array_slice($p['ereignisse'], 0, 8) as $e) {
            $href = $e['art'] === 'feiertag' ? self::PFAD . '?ansicht=feiertage' : self::PFAD . '?e=' . rawurlencode($e['id']);
            $o .= '<li>' . self::artTag($e['art']) . ' <a href="' . V::h($href) . '">' . V::h($e['titel']) . '</a> <span class="muted">' . V::h(Zeiten::spanne($e['von'], $e['bis'])) . '</span></li>';
        }
        return $o . '</ul></section>';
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
            . V::checkbox('homepage', '1', 'Homepage (Mitteilung; Ort, Farbe und Symbol stellt man im Modul Homepage ein)' . ($hp ? '' : ' – Modul nicht installiert'), $e['homepage'])
            . V::checkbox('google', '1', 'Google-Unternehmensprofil (Schließ- bzw. Sondertage)' . ($this->google ? '' : ' – nicht verbunden (Einrichtung → Verbindungen)'), (bool)($e['google'] ?? false))
            . V::checkbox('telefon', '1', 'Telefonansage statt Begrüßung' . ($e['art'] === 'sonder' ? '' : ', Anrufer werden nicht durchgestellt') . ($tel ? '' : ' – Modul nicht installiert'), $e['telefon']);
        $titel = $neu ? 'Neue Schließung' : Zeiten::titel($e);
        $o = '<section class="card"><div class="zt-titel"><h2>' . V::h($titel) . '</h2>' . ($neu ? '' : self::artTag($e['art'])) . '</div>'
            . $this->form('ereignis', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($e['id']) . '">')
                . '<div class="zt-reihe">' . $art . V::input('von', 'Von', 'date', $e['von'], 'required') . V::input('bis', 'Bis', 'date', $e['bis']) . '</div>'
                . V::input('titel', 'Bezeichnung (optional, z. B. Weihnachtsurlaub)', 'text', $e['titel'], 'maxlength="80"')
                . V::input('zeiten', 'Geöffnet (nur bei Sonderöffnung, z. B. 08:00-12:00)', 'text', $e['zeiten'], 'maxlength="60"')
                . V::input('stunden', 'Nur stundenweise geschlossen (z. B. 14-18; leer = ganztags; gilt an jedem Tag des Zeitraums)', 'text', (string)($e['stunden'] ?? ''), 'maxlength="60" data-zeiten')
                . '<h3>Vertretung' . V::hilfe('Tragen Sie die Praxen ein, die Sie in dieser Zeit vertreten. Sie erscheinen auf der Homepage, in der Telefonansage und auf dem Aushang. Von und Bis sind mit dem ganzen Zeitraum vorbelegt; vertritt eine Praxis nur an einzelnen Tagen, ändern Sie die Daten in ihrer Zeile.') . '</h3>' . $vt
                . V::input('hinweis', 'Zusätzlicher Hinweis für Homepage und Ansage (optional)', 'text', $e['hinweis'], 'maxlength="200"')
                . $wo
                . '<h3>Urlaub der Mitarbeiter' . V::hilfe('Mit dem Haken trägt das Modul Personal diesen Zeitraum bei allen Mitarbeitern als genehmigten Urlaub ein und zieht die Tage vom Urlaubskonto ab. Gezählt werden nur die Arbeitstage laut Vertrag, bei Teilzeit also nur die Tage, an denen die Person arbeitet. Wer in dieser Zeit schon etwas eingetragen hat (zum Beispiel krank oder Fortbildung), behält das. Ändern oder löschen Sie den Eintrag, zieht Personal nach; vergangene Tage bleiben stehen. Für einzelne Personen streichen Sie den Urlaub unter Personal → Urlaub.') . '</h3>'
                . V::checkbox('personal', '1', 'Bei allen Mitarbeitern in diesem Zeitraum Urlaub eintragen (nur Art „Urlaub“, ganztags; bei Teilzeit nur an den Arbeitstagen)' . (isset($this->nutzer['personal']) ? '' : ' – Modul Personal nicht installiert'), (bool)($e['personal'] ?? false))
                . $this->aushangFeld($e, $neu) . '<p><button>Speichern</button></p>');
        // Vorschau: aktualisiert sich beim Tippen (core.js fragt mit aktion=vorschau, nichts wird gespeichert).
        $ve = $e + ['von' => '', 'bis' => ''];
        if ($ve['bis'] === '') $ve['bis'] = $ve['von'];
        $ansage = $ve['von'] !== '' ? '„' . $this->z->ansage($ve, $praxen) . '“' : 'Erscheint, sobald „Von“ eingetragen ist.';
        $hpTitel = Zeiten::titel($ve) . ':'; $hpSatz = $ve['von'] !== '' ? Zeiten::satz($ve) : '';
        $o .= '<div data-zt-vorschau><h3>So hört es der Anrufer</h3><blockquote class="zt-ansage" data-zt-ansage>' . V::h($ansage) . '</blockquote>'
            . '<h3>So steht es auf der Homepage</h3><p><strong data-zt-hptitel>' . V::h($hpTitel) . '</strong> <span data-zt-hpsatz>' . V::h($hpSatz) . '</span></p></div>';
        if (!$neu) {
            $o .= $this->form('ereignis-loeschen', '<input type="hidden" name="id" value="' . V::h($e['id']) . '"><button class="danger">Eintrag löschen</button>', 'inline');
        }
        return $o . '</section>';
    }

    /** Am Eintrag: Knopf „Aushang (PDF)“, wann automatisch gedruckt wird, und der eigene Text für diesen Eintrag (leer = Vorlage). */
    private function aushangFeld(array $e, bool $neu): string {
        if ($this->aushang === null || $e['art'] === 'sonder') return '';
        $s = $this->aushang->einstellungen();
        $o = '<h3>Aushang</h3>';
        if (!$neu) {
            $o .= '<p><a class="button secondary mit-icon" href="' . self::PFAD . '/aushang.pdf?e=' . rawurlencode($e['id']) . '" target="_blank" rel="noopener">' . V::icon('/verwaltung/drucker') . 'Aushang (PDF)</a> ';
            if ($s['tage'] > 0) {
                $tag = $e['von'] > Zeiten::heute() ? $this->aushang->drucktag($e, $s['tage']) : null;
                $gedruckt = isset($s['gedruckt'][$e['id']]);
                $o .= '<span class="muted small">' . ($gedruckt ? 'Automatisch gedruckt.' : ($tag !== null ? 'Wird am ' . V::h(Zeiten::lang(max($tag, Zeiten::heute()))) . ' automatisch auf „' . V::h($s['drucker']) . '“ gedruckt.' : '')) . '</span>';
            }
            $o .= '</p>';
        }
        return $o . '<details class="how"' . (trim((string)($e['aushang'] ?? '')) !== '' ? ' open' : '') . '><summary>Eigener Text für diesen Aushang (leer = Vorlage unter „Aushang“)</summary>'
            . '<textarea name="aushang" rows="8" maxlength="3000" data-platzhalter-ziel>' . V::h((string)($e['aushang'] ?? '')) . '</textarea>'
            . '<p class="muted small">Platzhalter wie in der Vorlage, z. B. {{zeitraum}} oder {{vertretung}}.</p></details>';
    }

    /** Reiter „Aushang“: Vorlage mit Platzhaltern, Schriftgröße, automatischer Druck, Vorschau. */
    public function aushangSeite(?string $fehler, ?array $eingabe): string {
        if ($this->aushang === null) return '';
        $s = $eingabe ?? $this->aushang->einstellungen();
        $chips = '';
        foreach (Aushang::PLATZHALTER as $p => $was) $chips .= '<button type="button" class="vg-chip" data-einfuegen="{{' . $p . '}}" title="' . V::h($was) . '">{{' . $p . '}}</button> ';
        $tage = '<option value="0">aus</option>';
        for ($i = 1; $i <= Aushang::MAX_TAGE; $i++) $tage .= '<option value="' . $i . '"' . ((int)$s['tage'] === $i ? ' selected' : '') . '>' . $i . ' Praxisöffnungstag' . ($i > 1 ? 'e' : '') . ' vorher</option>';
        $dr = '<option value="">– Drucker wählen –</option>';
        foreach ($this->drucker as $d) $dr .= '<option value="' . V::h($d) . '"' . ($s['drucker'] === $d ? ' selected' : '') . '>' . V::h($d) . '</option>';
        $naechste = null;
        foreach ($this->z->ereignisse() as $e) if (in_array($e['art'], Zeiten::SCHLIESSUNGEN, true) && $e['bis'] >= Zeiten::heute()) { $naechste = $e; break; }
        return $this->kopf('aushang') . V::error($fehler) . '<div class="zt-grid"><section class="card"><h2>Vorlage für den Praxisaushang</h2>'
            . '<p class="muted">Gilt für Urlaub, Fortbildung und Schließungen. Kopf mit Praxisname und der Notfallkasten (112, 116 117) stehen immer dabei. '
            . 'Zeile mit „# “ = große Überschrift, „## “ = Zwischenüberschrift, **so** = fett; {{vertretung}} allein in einer Zeile ergibt Kästen je Vertretungspraxis. '
            . 'Zeilen, deren Platzhalter leer bleiben, fallen weg.</p>'
            . $this->form('aushang', '<p class="zt-chips">' . $chips . '</p><textarea name="vorlage" rows="14" maxlength="3000" data-platzhalter-ziel>' . V::h($s['vorlage']) . '</textarea>'
                . V::checkbox('gross', '1', 'Große Schrift (gut lesbar aus der Ferne)', (bool)$s['gross'])
                . '<h3>Automatisch drucken</h3><div class="zt-reihe"><label>Wann<select name="tage">' . $tage . '</select></label><label>Drucker<select name="drucker">' . $dr . '</select></label></div>'
                . '<p class="muted small">Gezählt werden nur Tage mit Sprechzeiten (ohne Feiertage und Schließungen). Gedruckt wird morgens am Drucktag; ein später eingetragener Urlaub am nächsten Morgen. '
                . 'Ändern sich Zeitraum oder Text, wird erneut gedruckt.' . ($this->drucker ? '' : ' <strong>Noch kein Drucker eingerichtet</strong> (Praxis → Drucker).') . '</p>'
                . '<p><button>Speichern</button></p>')
            . (($l = $this->aushang->letzte()) ? '<p class="muted small">Zuletzt automatisch: ' . ($l['ok'] ? '<span class="tag ok">✓</span> ' : '<span class="tag err">Fehler</span> ') . V::h($l['meldung']) . ' (' . V::h(V::date($l['zeit'])) . ')</p>' : '')
            . '</section><section class="card"><h2>Vorschau</h2>'
            . ($naechste ? '<p>Mit dem nächsten Eintrag: <strong>' . V::h(Zeiten::titel($naechste)) . '</strong> (' . V::h(Zeiten::spanne($naechste['von'], $naechste['bis'])) . ')</p>'
                . '<p><a class="button mit-icon" href="' . self::PFAD . '/aushang.pdf?e=' . rawurlencode($naechste['id']) . '" target="_blank" rel="noopener">' . V::icon('/verwaltung/drucker') . 'Aushang (PDF)</a></p>'
                : '<p class="muted leerstand">Noch kein Urlaub und keine Schließung eingetragen. Die Vorschau zeigt ein erfundenes Beispiel.</p>')
            . '<p><a class="button secondary" href="' . self::PFAD . '/aushang.pdf?e=beispiel" target="_blank" rel="noopener">Beispiel ansehen</a></p>'
            . '<p class="muted small">Gespeicherte Vorlage; vorher speichern, um Änderungen zu sehen.</p></section></div>';
    }

    public function kalenderSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $heute = Zeiten::heute();
        $gewaehlt = null; $neu = false;
        $tag = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($q['tag'] ?? '')) ? (string)$q['tag'] : '';
        if (($q['e'] ?? '') !== '') $gewaehlt = $this->z->ereignis((string)$q['e']);
        elseif ($tag !== '') foreach ($this->z->ereignisse() as $e) if ($tag >= $e['von'] && $tag <= $e['bis']) { $gewaehlt = $e; break; }
        if (!$gewaehlt && ($tag !== '' || ($q['neu'] ?? '') === '1')) $neu = true;
        if (!$gewaehlt && !$neu) foreach ($this->z->ereignisse() as $e) if ($e['bis'] >= $heute) { $gewaehlt = $e; break; }
        if (!$gewaehlt) $neu = true;
        $leer = ['id' => '', 'art' => 'urlaub', 'titel' => '', 'von' => $tag !== '' ? $tag : $heute, 'bis' => $tag !== '' ? $tag : '', 'zeiten' => '', 'stunden' => '', 'aushang' => '', 'hinweis' => '',
            'homepage' => true, 'telefon' => true, 'google' => $this->google, 'personal' => false, 'vertretung' => []];
        $e = $eingabe ?? ($neu ? $leer : $gewaehlt);
        $monat = preg_match('/^\d{4}-\d{2}$/D', (string)($q['monat'] ?? '')) ? (string)$q['monat'] : substr($tag !== '' ? $tag : ($gewaehlt['von'] ?? $heute), 0, 7);
        return $this->kopf('') . V::error($fehler) . '<div class="zt-grid"><div>' . $this->kalender($monat, $neu ? null : $gewaehlt) . $this->naechste() . '</div><div>'
            . $this->bearbeiten($e, $neu || ($eingabe !== null && ($eingabe['id'] ?? '') === '')) . '</div></div>';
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
                . '<td>' . ($praxen ? V::h(implode(', ', array_unique($praxen))) : '<span class="muted">–</span>') . '</td></tr>';
        };
        $tabelle = static fn(array $liste): string => '<div class="tabelle-scroll"><table><tr><th>Art</th><th>Bezeichnung</th><th>Zeitraum</th><th>Dauer</th><th>Vertretung</th></tr>'
            . implode('', array_map($zeile, $liste)) . '</table></div>';
        $o = ($nurLesen ? '' : $this->kopf('urlaube')) . '<section class="card"><h2>Urlaube und Schließungen</h2>';
        $o .= $kommend ? $tabelle($kommend) : '<p class="muted leerstand">Nichts geplant.' . ($nurLesen ? '' : ' Neue Einträge über „Schließung“ oben rechts oder einen Tag im Kalender.') . '</p>';
        $o .= '<p class="muted small">' . ($nurLesen ? 'Eintragen und ändern dürfen Mitarbeiter mit dem Recht „Öffnungszeiten“ (Praxis → Benutzer und Gruppen).'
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
            $t .= '<tr><th scope="row">' . V::h($name) . '</th><td>' . $feld('sprech', $k, $name, 'geschlossen') . '</td><td>' . $feld('telefon', $k, $name, 'wie Sprechzeiten') . '</td>'
                . '<td><details class="zt-kopie" data-kopie="' . $k . '"><summary>⧉ Kopieren</summary><div class="zt-kopie-fenster"><strong>' . V::h($name) . ' übertragen auf</strong>'
                . '<div class="zt-chips">' . $ziele . '</div><label class="check"><input type="checkbox" data-kopie-telefon checked> mit Telefonzeiten</label>'
                . '<p class="zt-kopie-knoepfe"><button type="button" data-kopie-los>Übertragen</button> <button type="button" class="secondary" data-kopie-zu>Abbrechen</button></p></div></details></td></tr>';
        }
        $t .= '</table>';
        return $this->kopf('woche') . V::error($fehler) . '<section class="card"><h2>Regelmäßige Zeiten</h2><p class="muted">Einfach tippen, z. B. <strong>8-12, 13-16 Uhr</strong> – '
            . 'Praxisherz schreibt es beim Verlassen des Feldes einheitlich um. Mit „Kopieren“ übernimmt man die Zeiten eines Tages auf andere Tage; gespeichert wird erst mit „Speichern“. '
            . 'Sprechzeiten leer = geschlossen. Telefonzeiten leer = wie Sprechzeiten; außerhalb der Telefonzeiten nimmt das Sprachmenü nur Anliegen auf.</p>'
            . $this->form('woche', $t . '<p><button>Speichern</button></p>') . '</section>';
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
        $jahre = '<p class="zt-jahre">';
        for ($j = $jahrJetzt; $j < $jahrJetzt + Zeiten::JAHRE; $j++) $jahre .= self::knopf(self::PFAD . '?ansicht=feiertage&jahr=' . $j, (string)$j, $j === $jahr) . ' ';
        $jahre .= '</p>';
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
        return $this->kopf('feiertage') . V::error($fehler) . '<section class="card"><h2>Feiertage</h2><p class="muted">Haken = Praxis an diesem Tag geschlossen. Die Wahl gilt für jedes Jahr '
            . '(z. B. Rosenmontag immer zu). Gesetzliche Feiertage sind vorgewählt; regionale Feiertage, Brückentage, Heiligabend und Silvester bitte selbst anhaken. '
            . 'Liegt ein Feiertag in einem Urlaub, gilt die Ansage des Urlaubs.</p>' . $jahre
            . $this->form('feiertage', '<input type="hidden" name="jahr" value="' . $jahr . '">' . $land . ($f['land'] === '' ? '<p class="muted">Nach dem Speichern erscheinen die Feiertage des Landes.</p>' : '')
                . $liste . $optionen . '<p><button>Speichern</button></p>') . '</section>';
    }

    // ---- Ärztlicher Bereitschaftsdienst (für die Öffnungszeiten-Karte der Homepage) ------------------------------------

    public function dienstSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $bearb = ($q['d'] ?? '') !== '' ? $this->z->dienst((string)$q['d']) : null;
        $d = $eingabe ?? $bearb ?? ['id' => '', 'wann' => 'mi', 'datum' => '', 'von' => '13:00', 'bis' => '19:00', 'praxis' => ''];
        $neu = ($d['id'] ?? '') === '';
        $praxen = [];
        foreach ($this->z->praxen() as $p) $praxen[$p['id']] = $p;
        $o = $this->kopf('dienst') . V::error($fehler) . '<div class="zt-grid zt-breit"><div><section class="card"><h2>Ärztlicher Bereitschaftsdienst</h2>'
            . '<p class="muted">Erscheint auf der Homepage außerhalb der Sprechzeiten (Öffnungszeiten-Karte). Jede Woche gleich; an Feiertagen oder einzelnen Tagen abweichend. '
            . 'Ein Eintrag mit Datum ersetzt an diesem Tag alle anderen.</p>';
        $liste = $this->z->dienste();
        if (!$liste) $o .= '<p class="muted leerstand">Noch kein Bereitschaftsdienst eingetragen. Außerhalb der Sprechzeiten steht dann nur der Hinweis unten.</p>';
        else {
            $o .= '<table class="zt-tab"><tr><th>Wann</th><th>Zeit</th><th>Praxis</th><th></th></tr>';
            foreach ($liste as $x) {
                $p = $praxen[$x['praxis']] ?? null;
                $o .= '<tr><td>' . V::h(Zeiten::wannText($x['wann'], $x['datum'])) . '</td><td>' . V::h($x['von'] . '–' . $x['bis']) . ($x['bis'] <= $x['von'] ? ' <span class="muted">(bis Folgetag)</span>' : '')
                    . '</td><td>' . ($p ? V::h($p['name']) . ($p['telefon'] !== '' ? '<br><span class="muted">' . V::h($p['telefon']) . '</span>' : '') : '<span class="muted">Praxis fehlt</span>') . '</td>'
                    . '<td><a class="button secondary small" href="' . self::PFAD . '?ansicht=dienst&amp;d=' . rawurlencode($x['id']) . '">Bearbeiten</a></td></tr>';
            }
            $o .= '</table>';
        }
        $o .= '<p><a class="button secondary" href="' . self::PFAD . '?ansicht=dienst">+ Eintrag</a></p>'
            . $this->form('notdienst', V::input('notdienst', 'Hinweis unter der Karte (immer sichtbar; leer = keiner)', 'text', $this->z->notdienst(), 'maxlength="160"') . '<p><button>Hinweis speichern</button></p>')
            . '</section></div><div><section class="card"><h2>' . ($neu ? 'Neuer Eintrag' : 'Eintrag ändern') . '</h2>';
        $wann = '<label>Wann<select name="wann">';
        foreach ([...array_keys(Zeiten::TAGE), 'feiertag', 'datum'] as $w) $wann .= '<option value="' . $w . '"' . ($d['wann'] === $w ? ' selected' : '') . '>' . V::h(Zeiten::wannText($w)) . '</option>';
        $wann .= '</select></label>';
        $auswahl = '<label>Praxis<select name="praxis" required><option value="">Bitte wählen</option>';
        foreach ($praxen as $p) $auswahl .= '<option value="' . V::h($p['id']) . '"' . ($p['id'] === $d['praxis'] ? ' selected' : '') . '>' . V::h($p['name'] . ($p['telefon'] !== '' ? ' · ' . $p['telefon'] : '')) . '</option>';
        $auswahl .= '</select></label>';
        $o .= $this->form('dienst', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($d['id']) . '">') . $wann
            . V::input('datum', 'Datum (nur bei „an einem Datum“)', 'date', $d['datum'])
            . '<div class="zt-reihe">' . V::input('von', 'Von', 'time', $d['von'], 'required') . V::input('bis', 'Bis (früher als „Von“ = über Nacht)', 'time', $d['bis'], 'required') . '</div>'
            . ($praxen ? $auswahl : '<p class="muted"><strong>Noch keine Vertretungspraxis angelegt.</strong></p>')
            . '<p class="muted small">Praxen pflegt man unter <a href="' . self::PFAD . '?ansicht=praxen">Vertretungspraxen</a>.</p><p><button>Speichern</button></p>');
        if (!$neu) $o .= $this->form('dienst-loeschen', '<input type="hidden" name="id" value="' . V::h($d['id']) . '"><button class="danger">Eintrag löschen</button>', 'inline');
        return $o . '</section></div></div>';
    }

    // ---- Vertretungspraxen ------------------------------------------------------------------------------------------

    public function praxenSeite(array $q, ?string $fehler, ?array $eingabe): string {
        $bearb = ($q['p'] ?? '') !== '' ? $this->z->praxis((string)$q['p']) : null;
        $p = $eingabe ?? $bearb ?? ['id' => '', 'name' => '', 'strasse' => '', 'ort' => '', 'telefon' => '', 'zusatz' => '', 'email' => '', 'fax' => ''];
        $neu = ($p['id'] ?? '') === '';
        $o = $this->kopf('praxen') . V::error($fehler) . '<div class="zt-grid"><div><section class="card"><h2>Vertretungspraxen</h2>';
        $alle = $this->z->praxen();
        if (!$alle) $o .= '<p class="muted leerstand">Noch keine Praxis angelegt.</p>';
        else {
            $o .= '<ul class="zt-liste">';
            foreach ($alle as $x) $o .= '<li><a href="' . self::PFAD . '?ansicht=praxen&amp;p=' . rawurlencode($x['id']) . '">' . V::h($x['name']) . '</a> <span class="muted">' . V::h(implode(', ', array_filter([$x['ort'], $x['telefon'], $x['email'] !== '' ? 'E-Mail' : '', $x['fax'] !== '' ? 'Fax' : '']))) . '</span></li>';
            $o .= '</ul>';
        }
        $o .= '<p><a class="button secondary" href="' . self::PFAD . '?ansicht=praxen">+ Praxis anlegen</a></p></section></div><div><section class="card"><h2>' . ($neu ? 'Praxis anlegen' : V::h($p['name'])) . '</h2>'
            . $this->form('praxis', ($neu ? '' : '<input type="hidden" name="id" value="' . V::h($p['id']) . '">')
                . V::input('name', 'Name', 'text', $p['name'], 'maxlength="100" required placeholder="Praxis Dr. med. Erika Beispiel"')
                . V::input('strasse', 'Straße und Hausnummer', 'text', $p['strasse'], 'maxlength="80"') . V::input('ort', 'PLZ und Ort', 'text', $p['ort'], 'maxlength="80"')
                . V::input('telefon', 'Telefon (wird angesagt)', 'tel', $p['telefon'], 'maxlength="40"')
                . V::input('zusatz', 'Zusatz für die Homepage (z. B. Sprechzeiten)', 'text', $p['zusatz'], 'maxlength="120"')
                . '<p class="muted">Für Vertretungsanfragen (nicht auf der Homepage):</p>'
                . V::input('email', 'E-Mail', 'email', (string)($p['email'] ?? ''), 'maxlength="120" placeholder="praxis@example.org"')
                . V::input('fax', 'Fax', 'tel', (string)($p['fax'] ?? ''), 'maxlength="40" placeholder="030 1234570"') . '<p><button>Speichern</button></p>');
        if (!$neu) $o .= $this->form('praxis-loeschen', '<input type="hidden" name="id" value="' . V::h($p['id']) . '"><button class="danger">Praxis löschen</button>', 'inline');
        return $o . '</section></div></div>';
    }
}
