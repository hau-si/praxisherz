<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Einrichtung → Übersichten“: Was wird wann gelöscht, welche KI macht was, wer bekommt welche E-Mail.
 * Die Zeilen der Module kommen aus der freiwilligen „auskunft“ ihres Einrichtungs-Überblicks (docs/MODULE-TOML.md), die der Basis aus deren
 * eigenen Einstellungen. Löschfristen mit Kennung werden hier geändert (Fristen), alles andere dort, wo der Knopf hinführt.
 */
final class UebersichtSeite {
    public const ANSICHTEN = ['fristen' => ['Löschfristen', 'uhr'], 'ki' => ['KI', 'ki'], 'mails' => ['E-Mails', 'mail']];
    /** So alt darf die Auskunft sein, bevor die Seite selbst neu fragt (Sekunden). */
    public const FRISCH = 120;

    /** Nach dem Absenden: gewählte Werte und gezeigter Stand, damit nach einer Fehlermeldung nichts verloren geht. */
    public array $wahl = [];
    public array $marken = [];
    public string $fehler = '';
    public bool $veraltet = false;

    /**
     * @param list<array> $module aus Overview::auskunft() @param list<array> $basis aus Fristen::zeilen()
     * @param array{frei:float,gesamt:float}|null $platte freier Platz auf dem Server, null = unbekannt
     */
    public function __construct(private array $module, private ?Connections $con, private ?array $sicherung, private string $csrf, private bool $mailBereit, private ?Fristen $fristen = null, private array $basis = [], private ?array $platte = null) {}

    /** Löschfristen der Basis. Kennung ohne Einheit = hier nicht einstellbar; Verarbeitungen::fristen sucht danach und braucht diese Reihenfolge. */
    public function basisFristen(): array {
        $z = [];
        if ($this->sicherung !== null) {
            $a = (array)($this->sicherung['aufbewahren'] ?? []);
            $teile = [];
            foreach (['daily' => ['Tag', 'Tage'], 'weekly' => ['Woche', 'Wochen'], 'monthly' => ['Monat', 'Monate'], 'yearly' => ['Jahr', 'Jahre']] as $k => [$eins, $viele])
                if ((int)($a[$k] ?? 0) > 0) $teile[] = (int)$a[$k] . ' ' . ((int)$a[$k] === 1 ? $eins : $viele);
            $z[] = ['kennung' => 'basis.sicherung', 'was' => 'Datensicherungen (Stände je Tag, Woche, Monat, Jahr)', 'nach' => implode(', ', $teile), 'link' => '/verwaltung/sicherung#aufbewahrung'];
        }
        $z[] = ['kennung' => 'basis.verzeichnis', 'was' => 'Patientenverzeichnis und feste Nummern', 'nach' => '', 'link' => '', 'grund' => 'wird von Hand gepflegt'];
        $z[] = ['kennung' => 'basis.aenderungen', 'was' => 'Änderungsprotokoll (Anmeldungen, Rechte)', 'nach' => 'älteste ab 1 MB', 'link' => '', 'grund' => 'Nachweis, wer etwas geändert hat'];
        array_push($z, ...$this->basis);
        $z[] = ['was' => 'Aufträge an die PCs („Akte öffnen“, Ergebnisse für T2med)', 'nach' => 'Übernahme durch den PC, sonst 1 Tag', 'link' => '', 'grund' => 'werden danach nicht mehr gebraucht'];
        $z[] = ['was' => 'Systemprotokoll des Servers', 'nach' => '7 Tage, höchstens 50 MB', 'link' => '', 'grund' => 'nur zur Fehlersuche'];
        $z[] = ['was' => 'Kopie der Moduldaten vor einem Update', 'nach' => $this->sicherung !== null ? '3 Tage und eine gelungene Sicherung danach' : 'bis zum nächsten Update', 'link' => '', 'grund' => 'nur für den Weg zurück nach einem Update'];
        return $z;
    }

    /** Alle Zeilen mit Kennung und Einheit, für Fristen::speichern. @return list<array> */
    public function einstellbare(): array { return array_values(array_filter(array_column($this->zeilen('fristen'), 1), static fn(array $z): bool => isset($z['einheit']))); }

    /** Automatische E-Mails der Basis. */
    private function basisMails(): array {
        $g = (array)($this->con?->status()['grenzen'] ?? []) + ['sms' => 0, 'ki' => 0, 'briefe' => 0, 'mail' => '', 'guthaben_sms' => 0, 'guthaben_briefe' => 0];
        $grenze = array_values(array_filter([(string)$g['mail']]));
        $sich = $this->sicherung !== null ? (array)($this->sicherung['mail_an'] ?? []) : [];
        $begrenzt = (int)$g['sms'] > 0 || (int)$g['ki'] > 0 || (int)$g['briefe'] > 0;
        $guthaben = (int)$g['guthaben_sms'] > 0 || (int)$g['guthaben_briefe'] > 0;
        $z = [];
        if ($this->sicherung !== null) $z[] = ['was' => 'Fehler bei der Datensicherung', 'an' => $sich, 'noetig' => true, 'hinweis' => '', 'link' => '/verwaltung/sicherung#benachrichtigung'];
        $z[] = ['was' => 'Speicherplatz wird knapp', 'an' => $sich ?: $grenze, 'noetig' => true, 'hinweis' => $sich ? 'wie bei der Datensicherung' : '',
            'link' => $this->sicherung !== null ? '/verwaltung/sicherung#benachrichtigung' : '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Sicherheitsupdate wartet oder eingespielt, Neustart des Servers', 'an' => $sich ?: $grenze, 'noetig' => true, 'hinweis' => $sich ? 'wie bei der Datensicherung' : '',
            'link' => $this->sicherung !== null ? '/verwaltung/sicherung#benachrichtigung' : '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Monatsgrenze für SMS, Briefe oder KI', 'an' => $begrenzt ? $grenze : [], 'noetig' => $begrenzt, 'hinweis' => $begrenzt ? '' : 'keine Grenze eingestellt', 'link' => '/verwaltung/verbindungen?v=grenzen'];
        $z[] = ['was' => 'Guthaben beim Anbieter wird knapp', 'an' => $guthaben ? $grenze : [], 'noetig' => $guthaben, 'hinweis' => $guthaben ? '' : 'keine Schwelle eingestellt', 'link' => '/verwaltung/verbindungen?v=grenzen#guthaben'];
        return $z;
    }

    /** @return list<array{0:string,1:array}> [Modulname, Zeile] */
    private function zeilen(string $art): array {
        $aus = [];
        foreach (match ($art) { 'fristen' => $this->basisFristen(), 'mails' => $this->basisMails(), default => [] } as $z) $aus[] = ['Praxisherz', $z];
        foreach ($this->module as $m) foreach ((array)($m['auskunft'][$art] ?? []) as $z) $aus[] = [$m['name'], $z];
        return $aus;
    }

    /** E-Mails ohne Empfänger, obwohl sie gebraucht werden (Zähler am Reiter). */
    public function ohneEmpfaenger(): int { return count(array_filter($this->zeilen('mails'), static fn($z) => $z[1]['noetig'] && !$z[1]['an'])); }

    /** $offen = noch nicht geprüfte Verarbeitungstätigkeiten (Zähler am vierten Reiter, eine eigene Seite: VerarbeitungenSeite). */
    public function werkzeuge(string $ansicht, int $offen = 0): string {
        $o = '';
        foreach (self::ANSICHTEN as $id => [$name, $icon])
            $o .= V::reiter('/verwaltung/uebersichten' . ($id === 'fristen' ? '' : '?ansicht=' . $id), $name, $icon, $id === $ansicht, $id === 'mails' ? $this->ohneEmpfaenger() : 0);
        $o .= V::reiter(VerarbeitungenSeite::PFAD, 'Verarbeitungen', 'liste', !isset(self::ANSICHTEN[$ansicht]), $offen, true);   // freiwillig, deshalb grau
        return $o . (isset(self::ANSICHTEN[$ansicht]) ? V::drehpfeil('/verwaltung/uebersichten?ansicht=' . $ansicht, 'neu', 'Neu prüfen', V::csrf($this->csrf)) : '');
    }

    public function body(string $ansicht, bool $fragt): string {
        $alt = [];
        $stand = 0;
        foreach ($this->module as $m) {
            if ($m['auskunft'] === null) $alt[] = $m['name'];
            elseif ($stand === 0 || $m['zeit'] < $stand) $stand = $m['zeit'];
        }
        return match ($ansicht) { 'ki' => $this->ki(), 'mails' => $this->mails(), default => $this->fristen($fragt) }
            . ($alt ? '<p class="hint">' . ($fragt ? 'Wird gerade geprüft: ' : 'Ohne Angaben: ') . V::h(implode(', ', $alt)) . ($fragt ? ' …' : '. Bitte das Modul aktualisieren oder mit dem Drehpfeil neu prüfen.') . '</p>' : '')
            . ($stand > 0 ? '<p class="muted small">Angaben der Module vom ' . V::date($stand) . '</p>' : '');
    }

    private function knopf(string $link, string $text = 'Ändern'): string {
        return '<a class="button secondary mit-icon" href="' . V::h($link) . '">' . V::icon('bearbeiten') . V::h($text) . '</a>';
    }

    /** Karte mit Tabelle; am Handy stehen die Zellen untereinander (Überschrift aus data-t). $spalten = Überschriften, letzte Spalte ohne. */
    private function karte(string $titel, string $icon, string $hilfe, array $spalten, array $zeilen): string {
        $o = '<section class="card"><div class="kartenkopf"><h2 class="ueb-kopf">' . V::icon($icon) . V::h($titel) . '</h2>' . V::hilfe($hilfe) . '</div>';
        if (!$zeilen) return $o . '<p class="leerstand">Noch keine Angaben.</p></section>';
        $o .= '<table class="ueb-tab"><thead><tr>';
        foreach ($spalten as $s) $o .= '<th>' . ($s === '' ? '<span class="sr-only">Ändern</span>' : V::h($s)) . '</th>';
        $o .= '</tr></thead><tbody>';
        foreach ($zeilen as $z) {
            $o .= '<tr>';
            foreach ($z as $i => $zelle) $o .= '<td' . ($spalten[$i] !== '' ? ' data-t="' . V::h($spalten[$i]) . '"' : ' class="ende"') . '>' . $zelle . '</td>';
            $o .= '</tr>';
        }
        return $o . '</tbody></table></section>';
    }

    // ---- Löschfristen ---------------------------------------------------------------------------------------------------

    private const TAGE = ['tage' => 1, 'monate' => 30.5, 'jahre' => 366, 'quartale' => 91.5];
    private const KAUM = 1048576;
    private const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    private function fristen(bool $fragt = false): string {
        $o = $this->fehler !== '' ? '<p class="error" role="alert">' . V::h($this->fehler) . ($this->veraltet ? ' <a href="/verwaltung/uebersichten">Seite neu laden</a>' : '') . '</p>' : '';
        $werte = $this->fristen?->werte();
        if ($werte === null) $o .= V::error('Die gespeicherten Löschfristen sind nicht lesbar. Solange wird nichts von selbst gelöscht. Bitte die Datensicherung der Basis zurückspielen (Einrichtung → Sicherung).');
        elseif ($this->fristen->ruht()) $o .= '<section class="card fr-ruht"><h2>Gerade wird nichts von selbst gelöscht</h2><p>Eine Datensicherung wurde zurückgespielt. Die Fristen unten sind die von damals. Bitte ansehen, bei Bedarf ändern und speichern, dann bestätigen.</p>'
            . '<form method="post" action="/verwaltung/uebersichten">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="fristen-gelten"><button class="secondary">Fristen gelten wieder</button></form></section>';
        elseif ($this->fristen->ausstehend($this->con)) {
            $f = $this->con?->status()['fristen_fehler'] ?? null;
            $o .= '<p class="hint">Gespeichert, aber noch nicht bei allen Modulen angekommen. Praxisherz versucht es von selbst wieder; bis dahin gelten dort die bisherigen Fristen.'
                . (is_string($f['meldung'] ?? null) ? ' Zuletzt: ' . V::h($f['meldung']) : '') . '</p>';
        }
        $karten = $namen = [];
        foreach ($this->zeilen('fristen') as [$modul, $z]) { $karten[$modul][] = $z; if (isset($z['kennung'])) $namen[$z['kennung']] = $z['was']; }
        $ziele = [];
        $innen = '';
        foreach ($karten as $modul => $zeilen) {
            $offen = $fest = '';
            $n = 0;
            foreach ($zeilen as $z) {
                if (isset($z['einheit']) && $z['fest'] === '' && $z['wie'] === '' && $werte !== null) { [$h, $ziel] = $this->auswahl($z, $werte); $offen .= $h; $ziele[] = [$z, $ziel]; }
                elseif (!isset($z['einheit']) && $z['link'] !== '') $offen .= self::reihe(V::h($z['was']), '', $this->knopf($z['link']), self::nach($modul, $z));
                else {
                    $n++;
                    if (isset($z['einheit'])) $ziele[] = [$z, $z['wert'] ?? 0];
                    $grund = ($z['wie'] ?? '') !== '' ? 'wie „' . ($namen[$z['wie']] ?? 'eine andere Frist') . '“' : (string)(($z['fest'] ?? '') ?: ($z['grund'] ?? ''));
                    $fest .= self::reihe(V::h($z['was']), $grund !== '' ? '<small class="fr-info">' . V::h($grund) . '</small>' : '', '', self::nach($modul, $z));
                }
            }
            $innen .= '<section class="card fr-karte"><h2>' . V::h($modul) . '</h2>' . ($offen !== '' ? '<div class="fr-liste">' . $offen . '</div>' : '')
                . ($fest !== '' ? '<details class="fold"><summary><h3>Feste Fristen (' . $n . ')</h3></summary><div class="fr-liste">' . $fest . '</div></details>' : '') . '</section>';
        }
        return $o . $this->summe($ziele)
            . '<p class="fr-suche" hidden><label class="sr-only" for="fr-suche">Frist suchen</label><input type="search" id="fr-suche" maxlength="60" placeholder="Frist suchen" autocomplete="off"></p><p class="leerstand fr-leer" role="status" hidden>Nichts gefunden.</p>'
            . '<form method="post" action="/verwaltung/uebersichten" id="fr-zurueck">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="fristen-zurueck"></form>'
            . '<form method="post" action="/verwaltung/uebersichten" id="fr-form" autocomplete="off"' . ($fragt ? ' data-nachladen' : '') . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="fristen">' . $innen
            . '<p class="muted small">Die Akte in T2med ist von keiner Frist betroffen. Was hier gelöscht wird, bleibt in älteren Datensicherungen, bis auch diese ablaufen.</p>'
            . ($werte !== null ? '<div class="fr-speichern"><span class="muted" data-fr="zahl" role="status"></span><button class="primary">Speichern</button></div>' : '') . '</form>';
    }

    /** Module schreiben „14 Tagen“ (gedacht für „nach …“), die Basis „14 Tage“. */
    private static function nach(string $modul, array $z): string {
        return V::h($z['nach'] === '' ? 'nie gelöscht' : ($modul !== 'Praxisherz' && preg_match('/^(\d|dem |der |einem |einer )/', $z['nach']) ? 'nach ' : '') . $z['nach']);
    }

    private static function reihe(string $was, string $info, string $wahl, string $wert = ''): string {
        return '<div class="fr-zeile"><div class="fr-was">' . $was . $info . '</div><div class="fr-wahl">' . ($wert !== '' ? '<span class="fr-wert">' . $wert . '</span>' : '') . $wahl . '</div></div>';
    }

    /** Eine einstellbare Frist. @return array{0:string,1:int} HTML und gezeigter Wert */
    private function auswahl(array $z, array $werte): array {
        $k = $z['kennung'];
        $l = Fristen::lage($z, $werte);
        $stufen = $this->fristen->stufen($z, $l['ziel']);
        $ziel = $l['ziel'];
        // Nach einer Fehlermeldung bleibt die Auswahl stehen, außer wo inzwischen jemand anderes gespeichert hat.
        if (is_string($this->wahl[$k] ?? null) && ($this->marken[$k] ?? null) === $l['marke'] && in_array((int)$this->wahl[$k], $stufen, true)) $ziel = (int)$this->wahl[$k];
        $dauer = static fn(int $n): string => \PraxisherzFristen::dauer($n ?: null, $z['einheit']);
        $w = $z['zahlen'];
        $id = 'fr-' . str_replace('.', '-', $k);
        $s = '<select name="frist[' . V::h($k) . ']" id="' . V::h($id) . '" data-tage="' . self::TAGE[$z['einheit']] . '" data-war="' . $l['ziel'] . '" data-vorgabe="' . $z['vorgabe'] . '"' . ($z['sicherung'] ? ' data-sicherung' : '')
            . (($w['bytes'] ?? null) !== null ? ' data-bytes="' . $w['bytes'] . '"' : '') . (($w['je_tag'] ?? null) !== null ? ' data-je-tag="' . $w['je_tag'] . '"' : '') . '>';
        foreach ($stufen as $n) $s .= '<option value="' . $n . '"' . ($n === $ziel ? ' selected' : '') . '>' . $dauer($n) . '</option>';
        $s .= '</select><input type="hidden" data-stand name="vorher[' . V::h($k) . ']" value="' . V::h($l['marke']) . '">';
        $info = '<small class="fr-info">Vorgabe ' . $dauer($z['vorgabe']) . ' · <span data-fr="platz">' . V::h(self::platz($z, $ziel)) . '</span></small>'
            . ($l['ab'] > 0 ? '<small class="fr-info fr-bald">Ab ' . Fristen::wann($l['ab']) . ': ' . $dauer($l['ziel']) . ', bis dahin ' . $dauer($l['gilt'])
                . ' <button class="link" form="fr-zurueck" name="kennung" value="' . V::h($k) . '">Zurücknehmen</button></small>' : '')
            . ($z['vorgabe'] > 0 && $z['unbegrenzt'] ? '<small class="fr-info fr-nie"' . ($ziel === 0 ? '' : ' hidden') . '>Wird nicht mehr von selbst gelöscht. Patientendaten dürfen nur so lange bleiben, wie die Praxis sie braucht.</small>' : '');
        return ['<div class="fr-zeile"><div class="fr-was"><label for="' . V::h($id) . '">' . V::h($z['was']) . '</label>' . ($z['hinweis'] !== '' ? ' ' . V::hilfe($z['hinweis']) : '') . $info . '</div><div class="fr-wahl">' . $s . '</div></div>', $ziel];
    }

    /** Platzbedarf einer Frist in Worten; rechnet gleich wie core.js („Löschfristen“). 0 = unbegrenzt. */
    private static function platz(array $z, int $ziel): string {
        $w = $z['zahlen'];
        if ($w === null || $w['bytes'] === null) return 'Platz noch nicht bekannt';
        $jetzt = $w['bytes'] < self::KAUM ? 'kaum Platz' : 'etwa ' . SystemStatus::bytes((float)$w['bytes']);
        if ($w['je_tag'] === null) return $w['bytes'] < self::KAUM ? $jetzt : 'belegt ' . $jetzt . ' · bei dieser Wahl noch nicht schätzbar';
        $dann = $w['je_tag'] * ($ziel === 0 ? 365 : $ziel * self::TAGE[$z['einheit']]);
        return 'belegt ' . $jetzt . ' · ' . ($ziel === 0 ? 'je Jahr ' . ($dann < self::KAUM ? 'kaum mehr' : 'etwa ' . SystemStatus::bytes($dann) . ' mehr')
            : 'bei dieser Wahl ' . ($dann < self::KAUM ? 'kaum Platz' : 'etwa ' . SystemStatus::bytes($dann)));
    }

    /**
     * Summe über alle Fristen und ob der Platz reicht; rechnet gleich wie core.js. Gekürztes macht den Platz erst später frei und zählt deshalb nicht als Gewinn.
     * @param list<array{0:array,1:int}> $ziele Zeile und Wert
     */
    private function summe(array $ziele): string {
        $lokal = $this->sicherung['ziel_lokal'] ?? null;
        $mal = $lokal === true ? 2 : 1;
        $heute = $dann = $jahr = 0.0;
        $fest = $wachsen = [];
        $unklar = 0;
        foreach ($ziele as [$z, $n]) {
            $w = $z['zahlen'];
            if ($w === null || $w['bytes'] === null) { $unklar++; continue; }
            $heute += $w['bytes'];
            $g = $w['je_tag'];
            if ($g === null && $w['bytes'] >= self::KAUM) $unklar++;
            $voll = $g === null || $n === 0 ? (float)$w['bytes'] : $g * $n * self::TAGE[$z['einheit']];
            $dann += $voll;
            if ($n === 0) $jahr += ($g ?? 0) * 365;
            $wachsen[] = [($g ?? 0) * ($z['sicherung'] ? $mal : 1), $n === 0 ? null : max(0.0, $voll - $w['bytes']) * ($z['sicherung'] ? $mal : 1)];
            // Feste Fristen haben kein Auswahlfeld: ihre Zahlen stehen für core.js an der Karte.
            if ($z['fest'] !== '' || $z['wie'] !== '') $fest[] = [$w['bytes'], $g, $n === 0 ? 0 : $n * self::TAGE[$z['einheit']], $z['sicherung'] ? 1 : 0];
        }
        if (!$ziele) return '';
        $p = $this->platte;
        $grenze = $p === null ? 0.0 : max(10 * 1073741824, min($p['gesamt'] / 10, 100 * 1073741824));
        [$art, $text] = self::reicht($wachsen, $p === null ? null : (float)$p['frei'], $grenze, time());
        $gb = static fn(float $b): string => $b < self::KAUM ? 'kaum Platz' : SystemStatus::bytes($b);
        $nichts = $unklar === count($ziele);
        return '<section class="card fr-summe" data-fest="' . V::h((string)json_encode($fest)) . '" data-mal="' . $mal . '" data-jetzt="' . time() . '"' . ($p === null ? '' : ' data-frei="' . (int)$p['frei'] . '" data-grenze="' . (int)$grenze . '"') . '>'
            . '<h2 class="ueb-kopf">' . V::icon('uhr') . 'Was wird wann gelöscht?' . V::hilfe('Praxisherz löscht nach diesen Fristen von selbst. Längere gelten gleich, kürzere erst nach 24 Stunden; so lange lässt sich das Kürzen zurücknehmen. Den Platz schätzt Praxisherz aus den letzten 30 Tagen.') . '</h2>'
            . ($nichts ? '<p class="muted">Wie viel Platz die Daten brauchen, zählen die Module gerade. Das kann beim ersten Mal einige Minuten dauern.</p>'
                : '<dl class="fr-zahlen"><div><dt>Heute belegt</dt><dd>' . $gb($heute) . '</dd></div><div><dt>Mit dieser Auswahl</dt><dd data-fr="dann">' . ($dann < self::KAUM ? 'kaum Platz' : 'etwa ' . $gb($dann)) . '</dd></div>'
                    . '<div data-fr="jahr-zeile"' . ($jahr < self::KAUM ? ' hidden' : '') . '><dt>Dazu jedes Jahr</dt><dd data-fr="jahr">etwa ' . $gb($jahr) . '</dd></div>' . ($p !== null ? '<div><dt>Frei auf dem Server</dt><dd>' . SystemStatus::bytes((float)$p['frei']) . '</dd></div>' : '') . '</dl>'
                    . '<p class="fr-reicht ' . $art . '" data-fr="reicht" role="status">' . V::h($text) . '</p>'
                    . ($unklar ? '<p class="muted small">' . ($unklar === 1 ? 'Eine Frist lässt' : $unklar . ' Fristen lassen') . ' sich noch nicht schätzen und ' . ($unklar === 1 ? 'fehlt' : 'fehlen') . ' in dieser Rechnung.</p>' : ''))
            . (!empty($this->sicherung['eingerichtet']) && !$nichts ? '<p class="muted small">' . ($mal === 2 ? 'Die Datensicherung liegt auf diesem Server; ihr Platz ist eingerechnet.' : 'Datensicherungen sind nicht eingerechnet.' . ($lokal === null ? ' Liegen sie auf diesem Server, kommt dort etwa noch einmal so viel dazu.' : '')) . '</p>' : '')
            . '</section>';
    }

    /** @param list<array{0:float,1:?float}> $wachsen je Frist: Zuwachs am Tag und höchstens insgesamt (null = ohne Ende) @return array{0:string,1:string} Klasse und Satz */
    private static function reicht(array $wachsen, ?float $frei, float $grenze, int $jetzt): array {
        if ($frei === null) return ['', 'Wie viel Platz auf dem Server frei ist, ist nicht bekannt.'];
        if ($frei < $grenze) return ['warn', 'Der Platz auf dem Server ist schon knapp.'];
        for ($m = 1; $m <= 120; $m++) {
            $mehr = 0.0;
            foreach ($wachsen as [$g, $max]) $mehr += $max === null ? $g * 30.4 * $m : min($g * 30.4 * $m, $max);
            if ($frei - $mehr < $grenze) { $d = $jetzt + (int)($m * 30.4 * 86400); return ['warn', 'Mit dieser Auswahl wird der Platz auf dem Server etwa im ' . self::MONATE[(int)date('n', $d) - 1] . ' ' . date('Y', $d) . ' knapp.']; }
        }
        return ['', 'Der Platz reicht dafür voraussichtlich mehr als zehn Jahre.'];
    }

    /** Rückfrage vor dem Kürzen; gespeichert ist noch nichts. @param array $erg aus Fristen::speichern */
    public function rueckfrage(array $erg, array $neu, array $marken): string {
        $z = '';
        foreach ($erg['fragen'] as ['zeile' => $f, 'wert' => $w]) {
            $n = $f['zahlen']['weg'][$w] ?? null;
            $alt = match ($f['einheit']) { 'quartale' => 'älter als die letzten ', default => 'älter als ' } . \PraxisherzFristen::dauer($w, $f['einheit']);
            $z .= '<li><strong>' . V::h($f['was']) . '</strong><br>' . ($n === null ? 'Alles, was ' . $alt . ' ist. Wie viel das ist, ist noch nicht bekannt.'
                : ($n === 0 ? 'Zurzeit ist nichts ' . $alt . '.' : 'Etwa ' . number_format($n, 0, ',', '.') . ($n === 1 ? ' Eintrag, der ' : ' Einträge, die ') . $alt . ($n === 1 ? ' ist.' : ' sind.'))) . '</li>';
        }
        $felder = '';
        foreach ([...$erg['laenger'], ...$erg['kuerzer']] as $k) $felder .= '<input type="hidden" name="frist[' . V::h($k) . ']" value="' . V::h($neu[$k]) . '"><input type="hidden" name="vorher[' . V::h($k) . ']" value="' . V::h($marken[$k] ?? '') . '">';
        return '<section class="card fr-frage"><h2>Wirklich kürzen?</h2><p>Ab ' . Fristen::wann($erg['ab']) . ', löscht Praxisherz endgültig:</p><ul>' . $z . '</ul>'
            . '<p class="muted">Bis dahin lässt es sich zurücknehmen. In älteren Datensicherungen bleiben die Daten, bis auch diese ablaufen.' . ($erg['laenger'] ? ' Die längeren Fristen werden mit gespeichert und gelten gleich.' : '') . '</p>'
            . '<form method="post" action="/verwaltung/uebersichten" class="fr-knoepfe">' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="fristen"><input type="hidden" name="bestaetigt" value="1">' . $felder
            . '<a class="button secondary" href="/verwaltung/uebersichten">Abbrechen</a><button class="danger">Kürzen</button></form></section>';
    }

    private function ki(): string {
        $r = [];
        foreach ($this->zeilen('ki') as [$modul, $z]) {
            $wer = $z['anbieter'] === '' ? 'aus' : V::h($z['anbieter']) . ($z['modell'] !== '' ? ' <small class="muted">' . V::h($z['modell']) . '</small>' : '');
            if ($z['grund'] !== '') $wer .= '<small class="ueb-grund">' . V::h($z['grund']) . '</small>';
            $raus = $z['anbieter'] === '' ? '–' : match (true) {
                $z['extern'] === null => 'je nach Wahl',
                !$z['extern'] => '<span class="tag ok">nein</span>',
                $z['an'] => '<span class="tag warn">ja, zugestimmt</span>',
                default => '<span class="tag opt">ja, aber noch nicht aktiv</span>',
            };
            $r[] = [V::h($modul . ': ' . $z['aufgabe']), $wer, $raus, $z['link'] !== '' ? $this->knopf($z['link'], $z['anbieter'] === '' ? 'Einschalten' : 'Ändern') : ''];
        }
        $n = count((array)($this->con?->status()['ki']['anbieter'] ?? []));
        return $this->karte('Welche KI macht was?', 'ki', '„nein“ heißt: Der KI-Dienst läuft auf einem Rechner der Praxis. „ja“ heißt: Der Text geht an einen Anbieter außerhalb; das geht nur nach Zustimmung.',
            ['Aufgabe', 'Anbieter', 'Daten verlassen die Praxis?', ''], $r)
            . '<p><a class="button secondary mit-icon" href="/verwaltung/verbindungen?v=ki">' . V::icon('einstellungen') . 'KI-Anbieter (' . $n . ')</a></p>';
    }

    private function mails(): string {
        $r = [];
        foreach ($this->zeilen('mails') as [$modul, $z]) {
            $an = $z['an'] ? V::h(implode(', ', $z['an'])) : ($z['noetig'] ? '<span class="tag err">niemand</span>' : ($z['hinweis'] !== '' ? '' : 'niemand'));
            if ($z['hinweis'] !== '') $an .= ($an !== '' ? '<small class="ueb-grund">' : '<span class="muted">') . V::h($z['hinweis']) . ($an !== '' ? '</small>' : '</span>');
            $r[] = [V::h($modul), V::h($z['was']), $an, $z['link'] !== '' ? $this->knopf($z['link'], $z['an'] || !$z['noetig'] ? 'Ändern' : 'Eintragen') : ''];
        }
        return ($this->mailBereit ? '' : '<p class="error">Es ist kein E-Mail-Versand eingerichtet. Bis dahin kommt keine dieser Nachrichten an. <a href="/verwaltung/verbindungen?v=mail">E-Mail einrichten</a></p>')
            . $this->karte('Wer bekommt welche E-Mail?', 'mail', 'Nur Nachrichten, die Praxisherz von selbst verschickt. E-Mails an Patienten stehen hier nicht.', ['Modul', 'Nachricht', 'Empfänger', ''], $r);
    }
}
