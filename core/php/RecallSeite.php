<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Seite „Praxis → Recall“ (Wahl des Nutzers 23.12.2026: Entwurf B = eine Karte je Anlass). Nur Ausgabe; Regeln und Speichern in Recall, Routen und
 * Aktionen in Web::recall(). Reiter: Recall | Liste einlesen | Verlauf | Einstellungen; „+“ = Patient vormerken.
 */
final class RecallSeite {
    public const PFAD = '/verwaltung/recall';

    /** $telefon = darf wählen, $verzeichnis = Recht auf das Verzeichnis, $fragebogen = Modul installiert, $pruefgeraet = Tablet oder Pad für „Daten prüfen“ ist da, $auswertung = Modul Auswertung installiert. */
    public function __construct(private Recall $r, private string $csrf, private bool $telefon = false, private bool $verzeichnis = false,
        private bool $admin = false, private bool $fragebogen = false, private bool $pruefgeraet = false, private bool $auswertung = false) {}

    public static function werkzeuge(string $ansicht): string {
        return V::reiter(self::PFAD, 'Recall', 'glocke', $ansicht === '') . V::reiter(self::PFAD . '?ansicht=einlesen', 'Liste einlesen', 'import', $ansicht === 'einlesen')
            . V::reiter(self::PFAD . '?ansicht=verlauf', 'Verlauf', 'verlauf', $ansicht === 'verlauf') . V::reiter(self::PFAD . '?ansicht=einstellungen', 'Einstellungen', 'einstellungen', $ansicht === 'einstellungen')
            . '<a class="ib haupt" href="' . self::PFAD . '?neu=1" title="Patient vormerken" aria-label="Patient vormerken">' . V::icon('plus') . '</a>';
    }

    private static function zahl(int $n): string { return number_format($n, 0, ',', '.'); }
    private static function tag(int $zeit): string { return date('d.m.Y', $zeit); }
    private static function adresse(array $q): string { return V::h(self::PFAD . '?' . http_build_query($q)); }

    private function form(string $aktion, array $felder, string $inhalt, string $extra = ''): string {
        $o = '<form method="post" action="' . self::PFAD . '"' . $extra . '>' . V::csrf($this->csrf) . '<input type="hidden" name="aktion" value="' . V::h($aktion) . '">';
        foreach ($felder as $k => $v) $o .= '<input type="hidden" name="' . $k . '" value="' . V::h((string)$v) . '">';
        return $o . $inhalt . '</form>';
    }

    // ---- Startseite ----------------------------------------------------------------------------------------------------------

    public function start(): string {
        $zahlen = $this->r->zahlen();
        $o = $this->tagesliste() . $this->warteliste() . $this->ungeklaert() . $this->auswahl() . '<div class="rc-raster">';
        foreach ($this->r->anlaesse() as $id => $a) $o .= $this->karte($a, $zahlen[$id]);
        $o .= '<section class="card rc-einlesen" aria-label="Liste aus T2med einlesen">' . $this->ablage() . '</section></div>';
        $rufen = $this->r->liste(0, 'anrufen', 7);
        if ($rufen) {
            $n = array_sum(array_column($zahlen, 'anrufen'));
            $o .= '<section class="card rc-rufen"><div class="kartenkopf"><h2>Bitte anrufen <span class="badge leise">' . self::zahl($n) . '</span></h2><div class="vz-reihe">';
            foreach (array_slice($rufen, 0, 6) as $x) $o .= '<a class="button secondary mit-icon" href="' . self::adresse(['anlass' => $x['anlass'], 'gruppe' => 'anrufen']) . '#p-' . (int)$x['id'] . '" title="' . V::h(self::anlassname($x)) . '">' . V::icon('anruf') . V::h(Verzeichnis::name($x)) . '</a>';
            $o .= ($n > 6 ? '<a class="button secondary" href="' . self::adresse(['gruppe' => 'anrufen']) . '">Alle ' . self::zahl($n) . '</a>' : '') . '</div></div></section>';
        }
        return $o . $this->vorschlaege();
    }

    /** Was heute von selbst hinausgeht: mit Namen, einzeln abwählbar; bis zur Uhrzeit geht nichts davon hinaus. */
    private function tagesliste(): string {
        $l = $this->r->heuteVonSelbst();
        if (!$l) return '';
        $n = count(array_unique(array_column($l, 'rid')));
        $ab = max(array_column($l, 'frei'));
        $o = '<section class="card rc-tag" aria-label="Geht heute von selbst hinaus"><div class="kartenkopf"><h2>' . V::icon('uhr') . ($n === 1 ? '1 Erinnerung geht' : self::zahl($n) . ' Erinnerungen gehen') . ($this->r->angehalten() !== '' ? ' nach dem Anhalten' : ' ab ' . date(date('Y-m-d', (int)$ab) === date('Y-m-d') ? 'H:i' : 'd.m., H:i', (int)$ab) . ' Uhr') . ' von selbst hinaus</h2>'
            . $this->form('heute-nicht', [], '<button class="secondary" type="submit" title="Alle kommen am nächsten Praxistag wieder auf die Liste">Heute nicht</button>') . '</div><ul class="rc-abwahl">';
        foreach (array_slice($l, 0, 30) as $x) $o .= '<li><span>' . V::h(Verzeichnis::name($x)) . '<small>' . V::h(self::anlassname($x)) . '</small></span>' . $this->form('schritt', ['id' => (int)$x['id'], 'was' => 'zurueck', 'heim' => 1], '<button class="ib" type="submit" title="Nicht schicken" aria-label="' . V::h(Verzeichnis::name($x)) . ' nicht schicken">' . V::icon('schliessen') . '</button>') . '</li>';
        return $o . '</ul>' . (count($l) > 30 ? '<p class="muted"><a href="' . self::adresse(['gruppe' => 'warte']) . '">Alle ' . self::zahl(count($l)) . ' ansehen</a></p>' : '') . '</section>';
    }

    /** Karte „Vorschläge“: wer nach Alter und Geschlecht passt und noch nie vorgemerkt war. */
    private function vorschlaege(): string {
        $o = '';
        foreach ($this->r->anlaesse() as $id => $a) if (($n = $this->r->vorschlagZahl($a)) > 0) $o .= '<a class="button secondary mit-icon" href="' . self::adresse(['vorschlag' => $id]) . '">' . V::icon($a['symbol']) . V::h($a['name'] . ': ' . self::zahl($n)) . '</a>';
        return $o === '' ? '' : '<section class="card rc-rufen" id="vorschlaege"><div class="kartenkopf"><h2>Vorschläge nach Alter</h2>' . V::hilfe('Patienten, die nach Alter und Geschlecht zu einem Anlass passen und dort noch nie standen. Was in der Akte steht, weiß Praxisherz nicht: Bitte dort nachsehen, ob die Untersuchung schon war. Vorgemerkt wird nur, wen Sie anhaken. Ab welchem Alter vorgeschlagen wird, steht am Anlass.') . '<div class="vz-reihe">' . $o . '</div></div></section>';
    }

    public function vorschlag(int $id): string {
        $a = $this->r->anlaesse()[$id];
        $n = $this->r->vorschlagZahl($a);
        $l = $this->r->vorschlagListe($a);
        $o = '<section class="card rc-vorschlag"><div class="kartenkopf rc-kopf"><h2>' . V::icon($a['symbol']) . V::h($a['name']) . ' vorschlagen</h2></div><p class="muted">' . (['' => 'Alle', 'male' => 'Männer', 'female' => 'Frauen'][$a['geschlecht']]) . ' ab ' . (int)$a['ab_alter'] . ' Jahren, die noch nie dafür vorgemerkt waren. Ob die Untersuchung schon war, steht nur in der Akte: bitte vorher nachsehen.</p>';
        if (!$l) return $o . '<p class="leerstand">' . V::icon('haken') . 'Hier ist gerade niemand.</p></section>';
        $z = '<ul class="rc-liste rc-haken">';
        foreach ($l as $x) $z .= '<li><label class="check"><input type="checkbox" name="rids[]" value="' . (int)$x['rid'] . '"><span><strong>' . V::h(Verzeichnis::name($x)) . '</strong><span class="muted">' . V::h(implode(' · ', array_filter(['geb. ' . Zeiten::lang($x['geburt']), $x['nummer'] !== '' ? 'Nr. ' . $x['nummer'] : '']))) . '</span></span></label>'
            . ($x['einw_erinnerung'] === 'ja' ? '<span></span>' : '<span class="tag warn">Noch nicht gefragt</span>') . '<div class="rc-schritte">' . ($this->verzeichnis ? '<a class="ib" href="' . V::h(PatientenSeite::uebersichtAdresse((int)$x['rid'])) . '" title="Übersicht des Patienten" aria-label="Übersicht von ' . V::h(Verzeichnis::name($x)) . '">' . V::icon('person') . '</a>' : '') . '</div></li>';
        return $o . '<form method="post" action="' . self::PFAD . '">' . V::csrf($this->csrf) . '<input type="hidden" name="anlass" value="' . $id . '">' . $z . '</ul>' . ($n > count($l) ? '<p class="muted">Die ersten ' . count($l) . ' von ' . self::zahl($n) . '. Danach kommen die nächsten.</p>' : '')
            . '<label class="rc-wann">' . V::h(Recall::datumTitel($a)) . ' <input name="faellig" inputmode="numeric" placeholder="TT.MM.JJJJ" maxlength="10" required value="' . V::h(Zeiten::lang(Recall::termin($a, Zeiten::heute()))) . '"></label><div class="vz-reihe"><button class="primary" type="submit" name="aktion" value="vorschlag">Angehakte vormerken</button>'
            . '<button class="secondary" type="submit" name="aktion" value="vorschlag-weg" title="Für diesen Anlass nicht mehr zeigen, zum Beispiel weil die Untersuchung schon war">Nicht mehr vorschlagen</button><a class="button secondary" href="' . self::PFAD . '">Abbrechen</a></div></form></section>';
    }

    /** Name eines Anlasses für die schmale Karte: lange Zusammensetzungen dürfen vor ihrem Grundwort umbrechen (weicher Trennstrich). */
    private static function trennbar(string $name): string {
        return (string)preg_replace('/(?<=\p{L}{4})(?=(?:untersuchung|screening|impfung|vorsorge|kontrolle)\b)/u', '&shy;', V::h($name));
    }

    private function karte(array $a, array $z): string {
        $id = (int)$a['id'];
        $summe = max(1, $z['faellig'] + $z['anrufen'] + $z['warte'] + $z['geschickt'] + $z['erledigt'] + $z['ohne']);
        $wert = static fn(string $gruppe, int $n, string $text, string $klasse = ''): string => '<a class="rc-zahl' . $klasse . '" href="' . self::adresse(['anlass' => $id, 'gruppe' => $gruppe]) . '"><b>' . self::zahl($n) . '</b><span>' . $text . '</span></a>';
        $knopf = $z['faellig'] > 0 ? $this->form('schicken', ['anlass' => $id], '<button class="primary mit-icon" type="submit" data-wartet>' . V::icon('senden') . self::zahl($z['faellig']) . ' schicken</button>')
            : '<span class="tag ' . ($z['warte'] > 0 ? 'opt">' . self::zahl($z['warte']) . ' in der Warteliste' : 'ok">nichts fällig') . '</span>';
        return '<section class="card rc-karte"><div class="kartenkopf"><h2>' . V::icon($a['symbol']) . '<span>' . self::trennbar($a['name']) . '</span></h2>'
            . '<a class="ib klein" href="' . self::adresse(['bearbeiten' => $id]) . '" title="Anlass bearbeiten" aria-label="' . V::h($a['name']) . ' bearbeiten">' . V::icon('bearbeiten') . '</a></div><p class="muted">' . V::h(Recall::wann($a)) . ($z['spaeter'] > 0 ? ' · ' . self::zahl($z['spaeter']) . ' später' : '') . ((int)$a['auto'] ? ' · <span class="tag opt">von selbst</span>' : '') . '</p>'
            . '<div class="rc-zahlen">' . $wert('faellig', $z['faellig'], 'fällig', ' haupt') . $wert('geschickt', $z['geschickt'], 'geschickt') . $wert('erledigt', $z['erledigt'], 'erledigt') . $wert('ohne', $z['ohne'], 'ohne Ja') . '</div>'
            . '<svg class="rc-balken" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="r0" width="100" height="4"/><rect class="r2" width="' . round(100 * ($z['erledigt'] + $z['geschickt']) / $summe, 1) . '" height="4"/><rect class="r1" width="' . round(100 * $z['erledigt'] / $summe, 1) . '" height="4"/></svg>'
            . '<div class="rc-knoepfe">' . $knopf . '<a class="button secondary mit-icon" href="' . self::adresse(['anlass' => $id]) . '">' . V::icon('liste') . 'Liste</a>'
            . '<a class="ib" href="' . self::adresse(['ansicht' => 'einlesen', 'anlass' => $id]) . '" title="Liste aus T2med einlesen" aria-label="Liste aus T2med für ' . V::h($a['name']) . ' einlesen">' . V::icon('import') . '</a></div></section>';
    }

    /** Weg zum Briefkasten, ohne den nichts hinausgeht ('' = daran liegt es nicht). */
    private function briefkastenWeg(): string {
        if (Recall::briefkasten()['url'] !== '' || $this->r->angehalten() !== '') return '';
        return ' ' . ($this->admin && $this->fragebogen ? '<a class="ziel" href="/fragebogen/einstellungen#briefkasten">Briefkasten einrichten</a>' : V::ziel('modul', 'fragebogen', null, $this->admin));
    }

    /** Zu einem Patienten im Verzeichnis, nur mit dem Recht darauf; $anker = #… der Stelle dort. */
    private function eintragen(int $rid, string $anker, string $text): string {
        return $this->verzeichnis ? ' <a class="ziel" href="' . V::h(PatientenSeite::PFAD . '?id=' . $rid . $anker) . '">' . $text . '</a>' : '';
    }

    /** Kontrollen aus Sono und aus Arztbriefen, deren Patient nicht sicher im Verzeichnis steht: nur mit Patientennummer, den Namen kennt die Basis nicht. */
    private function ungeklaert(): string {
        $o = '';
        foreach ([['sono', 1, 'aus Sono'], ['brief', 1, 'aus Dokumente'], ['sono', 0, 'aus Sono'], ['brief', 0, 'aus Dokumente']] as [$woher, $verfallen, $aus]) {
            $l = array_values(array_filter($this->r->sonoOffen($woher), static fn($x) => (int)$x['verfallen'] === $verfallen));
            if (!$l) continue;
            $n = count($l);
            $wer = array_filter(array_map(static fn($x) => $x['nummer'] === '' ? '' : 'Nr. ' . $x['nummer'] . (($z = Recall::zusatz($x['zusatz'])) !== '' ? ' (' . $z . ', ' : ' (') . Zeiten::lang($x['termin']) . ')', array_slice($l, 0, 20)));
            $o .= '<section class="card rc-warte' . ($verfallen ? ' halt' : '') . '" aria-label="Kontrollen ' . $aus . '"><div class="rc-warte-text">' . V::icon('info') . '<p><strong>' . ($n === 1 ? '1 Kontrolle' : self::zahl($n) . ' Kontrollen') . ' ' . $aus . ' ' . ($verfallen ? 'nicht vorgemerkt' : ($n === 1 ? 'wartet' : 'warten')) . '</strong><span class="muted">'
                . ($verfallen ? 'Der Patient steht nicht im Verzeichnis oder dort mit einem anderen Geburtsdatum. Bitte hier von Hand vormerken.' : 'Der Patient steht noch nicht mit Patientennummer und Geburtsdatum im Verzeichnis. Sobald er dort steht, wird die Kontrolle von selbst vorgemerkt.')
                . '</span>' . ($wer ? '<span class="muted">' . V::h(implode(' · ', $wer)) . ($n > 20 ? ' …' : '') . '</span>' : '') . '</p></div>'
                . ($verfallen ? '<div class="vz-reihe">' . $this->form('sono-gesehen', ['woher' => $woher], '<button class="secondary mit-icon" type="submit">' . V::icon('haken') . 'Gesehen</button>') . '</div>' : '') . '</section>';
        }
        return $o;
    }

    /** Was aus den Listen der Auswertung kam, drei Tage lang: wie viele vorgemerkt sind und warum andere nicht. */
    private function auswahl(): string {
        $o = ''; $anlaesse = $this->r->anlaesse();
        foreach ($this->r->auswahlStand() as $a) {
            if ($a['zeit'] < time() - 3 * 86400 || !isset($anlaesse[$a['anlass']])) continue;
            if ($a['ziel'] === 'weg') {
                $z = (int)($a['zahlen']['zurueck'] ?? 0); $b = (int)($a['zahlen']['bleibt'] ?? 0);
                $o .= '<li>' . V::icon('glocke') . '<div><strong>' . self::zahl($z) . ' ' . V::h($anlaesse[$a['anlass']]['name']) . ' zurückgenommen</strong><span class="muted">' . V::h(date('d.m. H:i', $a['zeit']) . ', ' . $a['wer'] . ($b > 0 ? '. ' . ($b === 1 ? '1 Nachricht war' : self::zahl($b) . ' Nachrichten waren') . ' schon verschickt' : '') . (($c = (int)($a['zahlen']['hand'] ?? 0)) > 0 ? '. ' . self::zahl($c) . ' von Hand eingetragen, ' . ($c === 1 ? 'bleibt' : 'bleiben') : '')) . '</span></div></li>';
                continue;
            }
            $n = (int)($a['zahlen']['neu'] ?? 0); $ang = (int)($a['zahlen']['angepasst'] ?? 0); $rest = [];
            foreach (Recall::AUSWAHL_GRUND as $k => $t) if (($a['zahlen'][$k] ?? 0) > 0) $rest[] = self::zahl((int)$a['zahlen'][$k]) . ' ' . $t;
            $ruf = $a['ziel'] === 'beide' ? (int)($a['zahlen']['anruf'] ?? 0) : 0;
            $o .= '<li>' . V::icon($a['ziel'] === 'anruf' ? 'anruf' : 'glocke') . '<div><strong>' . self::zahl($n - $ruf) . ' ' . V::h($anlaesse[$a['anlass']]['name']) . ($a['ziel'] === 'anruf' ? ' zum Anrufen' : ' im Recall') . ($ruf > 0 ? ', ' . self::zahl($ruf) . ' zum Anrufen' : '') . '</strong>' . ($n > $ruf && $a['ziel'] !== 'anruf' && (int)$anlaesse[$a['anlass']]['auto'] ? ' <span class="tag opt">von selbst</span>' : '') . '<span class="muted">' . V::h(date('d.m. H:i', $a['zeit']) . ', ' . $a['wer']
                . ($ang > 0 ? '. ' . ($ang === 1 ? '1 Abstand' : self::zahl($ang) . ' Abstände') . ' angepasst' : '') . ($rest ? '. Nicht dabei: ' . implode(', ', $rest) : '')) . '</span></div><a class="button secondary" href="' . self::adresse(['anlass' => $a['anlass']] + ($a['ziel'] === 'anruf' ? ['gruppe' => 'anrufen'] : [])) . '">Ansehen</a></li>';
        }
        return $o === '' ? '' : '<section class="card" id="auswahl"><h2>Aus der Auswertung</h2><ul class="rc-auswahl">' . $o . '</ul></section>';
    }

    /** Zustand der Warteliste: wie viele, bis wann, was sie aufhält; mit „Anhalten“ und „Zurücknehmen“. */
    private function warteliste(): string {
        $n = $this->r->wartend();
        $halt = $this->r->angehalten();
        $grund = $this->r->hindernis();
        if ($n === 0 && $halt === '') return Recall::briefkasten()['url'] === '' ? '<p class="notice warn" role="status">' . V::h($grund) . $this->briefkastenWeg() . '</p>' : '';
        $fertig = $halt === '' ? $this->r->fertig() : 0;
        $wann = $fertig === 0 ? '' : (date('Y-m-d', $fertig) === date('Y-m-d') ? 'fertig gegen ' . date('H:i', $fertig) : 'fertig am ' . Vertretungsanfrage::tag(date('Y-m-d', $fertig), false));
        $o = '<section class="card rc-warte' . ($halt !== '' ? ' halt' : '') . '" aria-label="Warteliste"><div class="rc-warte-text">' . V::icon($halt !== '' ? 'pause' : 'uhr') . '<p><strong>' . ($n === 1 ? '1 Nachricht wartet' : self::zahl($n) . ' Nachrichten warten')
            . ($wann !== '' ? ', ' . $wann : '') . '</strong>' . ($grund !== '' ? '<span class="muted">' . V::h($grund) . $this->briefkastenWeg() . '</span>' : '') . '</p></div><div class="vz-reihe">';
        $o .= $halt !== '' ? self::weiterKnopf($this->r->zurueckgeholt(), $this->admin, $this->csrf) : $this->form('anhalten', [], '<button class="secondary mit-icon" type="submit">' . V::icon('anhalten') . 'Anhalten</button>');
        if ($n > 0) $o .= '<a class="button secondary mit-icon" href="' . self::adresse(['gruppe' => 'warte']) . '">' . V::icon('liste') . 'Ansehen</a>' . $this->form('zurueck-alle', [], '<button class="secondary" type="submit" data-frage="Alle zurücknehmen?" title="Alle wartenden Nachrichten wieder auf „fällig“ setzen">Zurücknehmen</button>');
        return $o . '</div></section>';
    }

    /** Nach dem Zurückholen einer Sicherung bestätigt ein Admin, sonst jeder mit dem Recht. */
    private static function weiterKnopf(bool $zurueck, bool $admin, string $csrf): string {
        if ($zurueck && !$admin) return '<span class="muted">Das bestätigt ein Admin.</span>';
        return '<form class="inline" method="post" action="' . self::PFAD . '">' . V::csrf($csrf) . '<input type="hidden" name="aktion" value="weiter"><button class="primary mit-icon" type="submit">' . V::icon('abspielen') . ($zurueck ? 'Geprüft, weiter verschicken' : 'Weiter verschicken') . '</button></form>';
    }

    /** Startseite: Der Recall steht, weil die Daten aus einer Sicherung kommen. '' = nichts zu bestätigen. */
    public static function startHinweis(Recall $r, bool $admin, string $csrf): string {
        if (!$r->zurueckgeholt() || !$r->selbstOffen()) return '';
        return '<section class="card nf-hinweis" id="recall-halt">' . V::icon('pause') . '<div><h2>Recall angehalten</h2><p>' . V::h(substr(Recall::ZURUECKGEHOLT, strlen('Angehalten: '))) . '</p></div>'
            . '<p class="row-buttons"><a class="button secondary" href="' . self::PFAD . '">Ansehen</a></p>' . self::weiterKnopf(true, $admin, $csrf) . '</section>';
    }

    private function ablage(int $anlass = 0): string {
        return '<div class="vz-ablage" data-vz-ablage data-ziel="' . self::PFAD . '/einlesen" data-weiter="' . self::adresse(['ansicht' => 'einlesen'] + ($anlass > 0 ? ['anlass' => $anlass] : [])) . '" data-csrf="' . V::h($this->csrf) . '" '
            . 'data-max="' . Verzeichnis::IMPORT_MAX . '" data-teil="' . Verzeichnis::TEIL_MAX . '"><p><strong>Liste aus T2med hierher ziehen</strong></p><p class="muted">CSV aus einer Patientensuche, dann Anlass wählen</p>'
            . '<p><button type="button" class="secondary" data-vz-wahl>Datei auswählen</button><input type="file" data-vz-datei accept=".csv,.txt,text/csv,text/plain" hidden></p></div>'
            . '<div data-vz-lauf hidden><progress class="progress" data-vz-balken max="100" value="0"></progress><p data-vz-status role="status" aria-live="polite"></p></div><p class="error" data-vz-fehler role="alert" hidden></p>';
    }

    // ---- Liste ---------------------------------------------------------------------------------------------------------------

    public function liste(int $anlass, string $gruppe): string {
        $anlaesse = $this->r->anlaesse();
        $zahlen = $this->r->zahlen();
        $z = array_fill_keys(array_keys(Recall::GRUPPEN), 0);
        foreach ($zahlen as $id => $je) if ($anlass === 0 || $id === $anlass) foreach ($z as $k => $n) $z[$k] = $n + $je[$k];
        if (!isset(Recall::GRUPPEN[$gruppe])) { $gruppe = 'faellig'; foreach ($z as $k => $n) if ($n > 0) { $gruppe = $k; break; } }
        $wahl = $anlass > 0 ? ['anlass' => $anlass] : [];
        $o = '<section class="card"><div class="kartenkopf rc-kopf"><h2>' . ($anlass > 0 ? V::icon($anlaesse[$anlass]['symbol']) . V::h($anlaesse[$anlass]['name']) : 'Alle Anlässe') . '</h2>'
            . ($gruppe === 'faellig' && $anlass > 0 && $z['faellig'] > 0 ? $this->form('schicken', $wahl, '<button class="primary mit-icon" type="submit" data-wartet>' . V::icon('senden') . self::zahl($z['faellig']) . ' schicken</button>') : '') . '</div>'
            . '<div class="vg-chips" role="group" aria-label="Anzeigen">';
        foreach (Recall::GRUPPEN as $k => $titel) if ($z[$k] > 0 || $k === $gruppe) $o .= '<a class="vg-chip' . ($k === $gruppe ? ' on' : '') . '" href="' . self::adresse($wahl + ['gruppe' => $k]) . '">' . $titel . ' ' . self::zahl($z[$k]) . '</a>';
        $o .= '</div>';
        if ($anlass > 0 && $anlaesse[$anlass]['fuer'] !== '') $o .= '<p class="muted rc-woher">' . ($this->auswertung ? 'Den Abstand je Patient liefert das Modul Auswertung: bei Eingeschriebenen nach ihrem HZV-Vertrag, sonst nach der KV. Wo nichts steht, gilt „' . V::h(Recall::rhythmus($anlaesse[$anlass])) . '“.'
            : 'Es gilt „' . V::h(Recall::rhythmus($anlaesse[$anlass])) . '“. Einen anderen Abstand wählen Sie beim Patienten unter „Datum und Abstand“.') . '</p>';
        if ($gruppe === 'ohne') $o .= '<p class="muted">Diese Patienten wurden noch nicht gefragt, ob sie Erinnerungen möchten. Beim nächsten Besuch fragen: in der Patientenkarte „Daten prüfen“ (mit Tablet oder Unterschriftenpad) oder mündlich über die Einwilligungen. Mit dem Ja rücken sie von selbst nach.'
            . ($this->admin && $this->fragebogen && !$this->pruefgeraet ? ' <a class="ziel" href="/fragebogen/einstellungen#tablets">Tablet einrichten</a>' : '') . '</p>';
        if ($gruppe === 'nein') $o .= '<p class="muted">Diese Patienten möchten keine Erinnerungen und bekommen keine.</p>';
        $liste = $this->r->liste($anlass, $gruppe);
        if (!$liste) return $o . '<p class="leerstand">' . V::icon('haken') . 'Hier ist gerade niemand.</p></section>';
        $o .= '<ul class="rc-liste">';
        foreach ($liste as $x) $o .= $this->zeile($x, $gruppe, $anlass);
        return $o . '</ul>' . ($z[$gruppe] > count($liste) ? '<p class="muted">Die ersten ' . count($liste) . ' von ' . self::zahl($z[$gruppe]) . '.</p>' : '') . '</section>';
    }

    private const WEG = ['mail' => ['mail', 'E-Mail'], 'sms' => ['sms', 'SMS'], 'tel' => ['telefon', 'Anruf'], 'anrufen' => ['telefon', 'Anrufen']];

    private static function anlassname(array $x): string { $z = Recall::zusatz($x['zusatz']); return $x['anlassname'] . ($z !== '' ? ' ' . $z : ''); }

    private function zeile(array $x, string $gruppe, int $anlass): string {
        $id = (int)$x['id'];
        $weg = in_array($gruppe, ['geschickt', 'erledigt', 'warte'], true) && $x['weg'] !== '' ? $x['weg'] : $x['lage'];
        [$ico, $wegText] = self::WEG[$weg] ?? ['', ''];
        $wann = match ($gruppe) {
            'geschickt' => ($x['weg'] === 'tel' ? 'angerufen am ' : 'geschickt am ') . self::tag((int)$x['gesendet']), 'erledigt' => 'erledigt am ' . self::tag((int)$x['erledigt']) . ((int)$x['gesendet'] > 0 ? ', erinnert am ' . self::tag((int)$x['gesendet']) : ''),
            'warte' => $x['stand'] === 'unterwegs' ? 'wird gerade verschickt' : ((int)$x['frei'] > time() ? 'geht ab ' . date('d.m., H:i', (int)$x['frei']) . ' Uhr von selbst hinaus' : 'wartet'),
            default => (int)$x['vorlauf'] > 0 ? 'Termin ' . Zeiten::lang($x['faellig']) . ($x['dran'] ? '' : ', Erinnerung ab ' . Zeiten::lang(Recall::ab($x['faellig'], (int)$x['vorlauf']))) : ($x['faellig'] <= Zeiten::heute() ? 'fällig seit ' : 'fällig ab ') . Zeiten::lang($x['faellig']),
        };
        $neben = array_filter([$x['geburt'] !== '' ? 'geb. ' . Zeiten::lang($x['geburt']) : '', $x['nummer'] !== '' ? 'Nr. ' . $x['nummer'] : '', $anlass === 0 ? self::anlassname($x) : Recall::zusatz($x['zusatz']), $wann, Recall::abstandText((string)$x['abstand'], (string)$x['abstand_von']), $x['abstand'] !== '' && $x['letzte'] !== '' ? ($x['letzte'] > Zeiten::heute() ? 'davor Termin am ' . Zeiten::lang($x['letzte']) : 'zuletzt ' . substr($x['letzte'], 5, 2) . '/' . substr($x['letzte'], 0, 4)) : '', $gruppe === 'faellig' && (int)$x['versuch'] > 0 ? 'schon erinnert am ' . self::tag((int)$x['gesendet']) : '', $gruppe === 'faellig' && (int)$x['hand'] ? 'geht nicht von selbst' : '']);
        // Termin im Kalender: warum abgehakt, bzw. dass er schon einen hat
        if ($gruppe === 'erledigt') {
            if ((int)$x['termin_ab']) $neben[] = ($x['wer'] === Recall::KALENDER ? 'von selbst abgehakt' : 'abgehakt') . ', weil er über die Warteliste einen Termin am ' . Zeiten::lang($x['termin_tag']) . ' hat';
            elseif ($x['wer'] === Recall::KALENDER) $neben[] = 'von selbst abgehakt, weil dazu ein Termin vergeben ist';
        }
        $name = V::h(Verzeichnis::name($x));
        if ($this->verzeichnis) $name = '<a href="' . V::h(PatientenSeite::uebersichtAdresse((int)$x['rid'])) . '">' . $name . '</a>';
        $felder = ['id' => $id, 'gruppe' => $gruppe] + ($anlass > 0 ? ['anlass' => $anlass] : []);
        $ib = fn(string $was, string $symbol, string $titel, string $klasse = '', string $extra = ''): string => $this->form('schritt', $felder + ['was' => $was], '<button class="ib' . $klasse . '" type="submit" title="' . $titel . '" aria-label="' . $titel . '"' . $extra . '>' . V::icon($symbol) . '</button>');
        $k = '';
        $mehr = $gruppe === 'ohne' && $this->verzeichnis ? '<span class="rc-mehr">' . $this->eintragen((int)$x['rid'], '#einwilligungen', 'Zustimmung eintragen') . '</span>' : '';
        if ($x['termin_tag'] !== '' && in_array($x['stand'], ['offen', 'gesendet', 'warte'], true)) $mehr .= '<div class="rc-mehr">' . ($x['termin_tag'] < Zeiten::heute() ? 'Hatte' : 'Hat') . ' Termin am ' . Zeiten::lang($x['termin_tag']) . '. '
            . $this->form('schritt', $felder + ['was' => 'termin'], '<button class="secondary small" type="submit" title="Der Termin ist für diesen Anlass: Erinnerung erledigt. Wird er abgesagt, ist sie wieder offen.">Abhaken</button>') . '</div>';
        if ($gruppe === 'faellig') $k .= $this->form('schicken', $felder, '<button class="ib haupt" type="submit" title="Diesen schicken" aria-label="Diesen schicken">' . V::icon('senden') . '</button>');
        if ($gruppe === 'anrufen') {
            $e = Verzeichnis::eintrag((int)$x['rid']);
            $nr = $e['telefone'][0] ?? '';
            // Wählt sofort (core.js Praxisherz.anrufen); die Rückmeldung steht im eigenen Rahmen dieser Zeile, „Angerufen“ bleibt ein eigener Klick.
            if ($nr !== '' && $this->telefon) $k .= '<section class="rc-ruf"><button class="ib haupt" type="button" data-rc-anrufen="' . V::h((string)$nr) . '" title="Anrufen" aria-label="Anrufen">' . V::icon('anruf') . '</button></section>';
            elseif ($nr !== '') $neben[] = 'Tel. ' . $nr;
            else $mehr .= '<span class="rc-mehr muted">Keine Telefonnummer.' . $this->eintragen((int)$x['rid'], '#vz-handy', 'Eintragen') . '</span>';
            // Nummer oder Adresse gehört einem Heim: dort steht der Hinweis mit „Entfernen“
            if ($e && $x['fehler'] !== '' && $this->verzeichnis && Verzeichnis::fremdeKontakte($e)) $mehr .= '<span class="rc-mehr">' . $this->eintragen((int)$x['rid'], '#fremd', 'Im Verzeichnis ändern') . '</span>';
            // Kam die E-Mail zurück oder blieb sie ohne Antwort: der andere Weg mit einem Klick
            if ($x['fehler'] !== '' && $x['weg_sonst'] === 'sms' && $x['weg'] !== 'sms') $k .= $ib('sms', 'sms', 'Stattdessen SMS schicken');
            elseif ($x['fehler'] !== '' && $x['weg_sonst'] !== 'anrufen') $k .= $ib('nochmal', 'zurueck', 'Noch einmal schicken');
            if ($x['fehler'] === Recall::MAIL_ZURUECK && $x['weg_sonst'] !== 'mail') $mehr .= '<span class="rc-mehr">' . $this->eintragen((int)$x['rid'], '', 'E-Mail-Adresse prüfen') . '</span>';
            $k .= $ib('angerufen', 'haken', 'Angerufen');
        }
        if ($gruppe === 'warte' && $x['stand'] === 'warte') $k .= $ib('zurueck', 'zurueck', 'Aus der Warteliste nehmen');
        $wahl = '';
        if (in_array($x['anlassart'], ['jahre', 'abstand'], true) && $x['quelle'] === '') {          // eigener Abstand von Hand
            $da = (string)$x['abstand'];
            foreach (array_unique(['', ...Recall::ABSTAND_WAHL, $da]) as $w) $wahl .= '<option value="' . V::h($w) . '"' . ($w === $da ? ' selected' : '') . '>' . V::h($w === '' ? 'wie der Anlass' : Recall::abstandText($w, $w === $da ? (string)$x['abstand_von'] : '')) . '</option>';
            $wahl = '<label>Abstand <select name="abstand">' . $wahl . '</select></label>';
        }
        $titel = $wahl === '' ? 'Anderes Datum' : 'Datum und Abstand';
        if (in_array($gruppe, ['faellig', 'anrufen', 'spaeter', 'ohne', 'nein'], true)) $k .= '<details class="rc-spaeter"><summary class="ib" title="' . $titel . '" aria-label="' . $titel . '">' . V::icon('kalender') . '</summary>'
            . $this->form('schritt', $felder + ['was' => 'spaeter'], '<label>' . ((int)$x['vorlauf'] > 0 ? 'Termin' : 'Fällig ab') . ' <input name="datum" inputmode="numeric" placeholder="TT.MM.JJJJ" value="' . V::h(Zeiten::lang($x['faellig'])) . '" maxlength="10" required></label>' . $wahl . '<button class="secondary" type="submit">Speichern</button>') . '</details>';
        if (in_array($gruppe, ['faellig', 'anrufen', 'spaeter', 'ohne', 'nein', 'geschickt'], true)) $k .= $gruppe === 'anrufen' ? $ib('erledigt', 'ok', 'Schon erledigt') : $ib('erledigt', 'haken', $gruppe === 'geschickt' ? 'Erledigt (Patient war da)' : 'Schon erledigt');
        if ($gruppe === 'erledigt') $k .= $ib('offen', 'zurueck', $x['wer'] === Recall::KALENDER ? 'Rückgängig: doch nicht erledigt' : 'Doch nicht erledigt');
        if ($x['stand'] !== 'unterwegs' && $gruppe !== 'warte') $k .= $ib('entfernen', 'loeschen', 'Entfernen', ' rot', ' data-loeschen="Entfernen?"');
        return '<li id="p-' . $id . '"><div><strong>' . $name . '</strong><span class="muted">' . V::h(implode(' · ', $neben)) . '</span>' . ($x['fehler'] !== '' && $x['stand'] === 'offen' ? '<span class="rc-fehler">' . (in_array($x['fehler'], Recall::HINWEISE, true) ? '' : 'Nicht verschickt: ') . V::h($x['fehler']) . '</span>' : '') . $mehr . '</div>'
            . ($ico !== '' && !in_array($gruppe, ['anrufen'], true) ? '<span class="rc-weg">' . V::icon($ico) . $wegText . '</span>' : '<span></span>') . '<div class="rc-schritte">' . $k . '</div></li>';
    }

    // ---- Vormerken und Einlesen ----------------------------------------------------------------------------------------------

    private function anlassWahl(int $gewaehlt, bool $mitDatum = true): string {
        $o = '<label>Anlass <select name="anlass" required data-rc-anlass><option value="">Bitte wählen</option>';
        foreach ($this->r->anlaesse() as $id => $a) $o .= '<option value="' . $id . '" data-faellig="' . V::h(Zeiten::lang(Recall::termin($a, Zeiten::heute()))) . '" data-titel="' . V::h(Recall::datumTitel($a)) . '"' . ($id === $gewaehlt ? ' selected' : '') . '>' . V::h($a['name'] . ' (' . Recall::wann($a) . ')') . '</option>';
        $a = $this->r->anlaesse()[$gewaehlt] ?? null;
        return $o . '</select></label>' . ($mitDatum ? '<label><span data-rc-titel>' . V::h(Recall::datumTitel($a)) . '</span> <input name="faellig" inputmode="numeric" placeholder="TT.MM.JJJJ" maxlength="10" required value="' . V::h(Zeiten::lang($a ? Recall::termin($a, Zeiten::heute()) : Zeiten::heute())) . '" data-rc-faellig></label>' : '');
    }

    /** Einen Patienten vormerken: aus der Patientenkarte (rid) oder über die Suche im Verzeichnis. */
    public function neu(int $rid, int $anlass, string $suche): string {
        $e = $rid > 0 ? Verzeichnis::eintrag($rid) : null;
        if ($e && $e['art'] !== 'patient') $e = null;
        $o = '<section class="card rc-neu"><h2>Patient vormerken</h2>';
        if (!$e) {
            // Mit dem Recht auf das Verzeichnis sucht das Feld beim Tippen (core.js Praxisherz.telefonbuchSuche); sonst und ohne Skript wie bisher mit „Suchen“.
            $o .= '<form method="get" action="' . self::PFAD . '"' . ($this->verzeichnis ? ' data-rc-suche="' . V::h(Web::moduleCsrf($this->csrf, 'core')) . '"' : '') . '><input type="hidden" name="neu" value="1">' . ($anlass > 0 ? '<input type="hidden" name="anlass" value="' . $anlass . '">' : '')
                . '<label>Patient <input type="search" name="q" value="' . V::h($suche) . '" maxlength="100" placeholder="Patient suchen" title="Name, Geburtsdatum oder Patientennummer" autofocus></label><button class="secondary mit-icon" type="submit">' . V::icon('suche') . 'Suchen</button></form>';
            if (trim($suche) === '') return $o . '</section>';
            $treffer = array_slice(Verzeichnis::liste('patient', $suche, '', 20), 0, 20);
            if (!$treffer) return $o . '<p class="leerstand">' . V::icon('suche') . 'Niemand gefunden.</p></section>';
            $o .= '<ul class="rc-liste">';
            foreach ($treffer as $t) $o .= '<li><div><strong><a href="' . self::adresse(['neu' => 1, 'rid' => $t['rid']] + ($anlass > 0 ? ['anlass' => $anlass] : [])) . '">' . V::h(Verzeichnis::name($t)) . '</a></strong><span class="muted">'
                . V::h(implode(' · ', array_filter([$t['geburt'] !== '' ? 'geb. ' . Zeiten::lang($t['geburt']) : '', $t['nummer'] !== '' ? 'Nr. ' . $t['nummer'] : '']))) . '</span></div></li>';
            return $o . '</ul></section>';
        }
        $ein = (string)$e['einw_erinnerung'];
        [$stufe, $text] = match ($ein) { 'ja' => ['ok', 'Möchte Erinnerungen'], 'nein' => ['err', 'Möchte keine Erinnerungen – es geht nichts hinaus'], default => ['warn', 'Noch nicht gefragt – ohne Ja geht nichts hinaus'] };
        $name = V::h(Verzeichnis::name($e));
        if ($this->verzeichnis) $name = '<a href="' . V::h(PatientenSeite::uebersichtAdresse($rid)) . '">' . $name . '</a>';
        return $o . '<p><strong>' . $name . '</strong>' . ($e['geburt'] !== '' ? ' · geb. ' . V::h(Zeiten::lang($e['geburt'])) : '') . '<br><span class="tag ' . $stufe . '">' . $text . '</span>' . ($ein === 'ja' ? '' : $this->eintragen($rid, '#einwilligungen', $ein === 'nein' ? 'Ändern' : 'Zustimmung eintragen')) . '</p>'
            . $this->form('vormerken', ['rid' => $rid], $this->passend($rid) . $this->anlassWahl($anlass) . self::monate() . '<div class="vz-reihe"><button class="primary" type="submit">Vormerken</button><a class="button secondary" href="' . self::PFAD . '">Abbrechen</a></div>') . '</section>';
    }

    /** „Passt zum Alter“: Anlässe zum Antippen, nichts ist vorgewählt. */
    private function passend(int $rid): string {
        $o = '';
        foreach ($this->r->passtZu($rid) as $id) $o .= '<button type="button" class="vg-chip" data-rc-nimm="' . $id . '">' . V::h($this->r->anlaesse()[$id]['name']) . '</button>';
        return $o === '' ? '' : '<div class="vg-chips rc-chips" role="group" aria-label="Passt zum Alter"><span class="muted">Passt zum Alter:</span>' . $o . '</div>';
    }

    /** Abstände zum Antippen; sie füllen nur das Datum darüber. */
    private static function monate(): string {
        $o = '';
        foreach ([3, 6, 12, 24, 36] as $m) $o .= '<button type="button" class="vg-chip" data-rc-datum="' . V::h(Zeiten::lang(Recall::termin(['art' => 'abstand', 'abstand' => $m], Zeiten::heute(), true))) . '">' . $m . ' Monate</button>';
        return '<div class="vg-chips rc-chips" role="group" aria-label="In"><span class="muted">In</span>' . $o . '</div>';
    }

    public function einlesen(int $anlass, ?array $v): string {
        if ($v === null) return '<section class="card rc-neu"><h2>Liste aus T2med einlesen</h2><p class="muted">In T2med die Patienten suchen, die erinnert werden sollen, und die Suche als CSV ausgeben. Es genügt die Spalte „Patientennummer“, besser mit Geburtsdatum.</p>' . $this->ablage($anlass) . '</section>';
        $zeile = static fn(string $marke, string $k, string $text, string $rechts): string => $v[$k] === 0 ? '' : '<tr><td><span class="tag ' . $marke . '">' . self::zahl($v[$k]) . '</span></td><td>' . $text . '</td><td>' . $rechts . '</td></tr>';
        $neu = $v['mail'] + $v['sms'] + $v['anrufen'] + $v['ohne'] + $v['nein'];
        $o = '<section class="card rc-neu"><h2>Liste aus T2med <span class="tag warn">Prüfen</span></h2><p class="muted">' . self::zahl($v['zeilen']) . ' Patienten in der Datei. Noch ist niemand vorgemerkt, und verschickt wird erst nach Ihrem Klick auf „schicken“.</p>'
            . '<table class="vz-tab"><tbody>' . $zeile('ok', 'mail', 'per E-Mail', 'werden vorgemerkt') . $zeile('ok', 'sms', 'per SMS', 'werden vorgemerkt') . $zeile('opt', 'anrufen', 'ohne E-Mail und Handynummer', 'kommen auf „Bitte anrufen“')
            . $zeile('warn', 'ohne', 'noch nicht gefragt', 'bekommen nichts, bis sie zustimmen') . $zeile('err', 'nein', 'möchten keine Erinnerungen', 'bekommen nichts') . $zeile('', 'schon', 'schon vorgemerkt', 'bleiben, wie sie sind')
            . $zeile('', 'kuerzlich', 'in den letzten ' . Recall::KUERZLICH . ' Tagen erinnert', 'werden ausgelassen') . $zeile('err', 'andere', 'hier mit anderem Geburtsdatum', 'werden ausgelassen, bitte prüfen')
            . $zeile('err', 'fehlen', 'nicht im Verzeichnis', 'werden ausgelassen – zuerst einlesen: Praxis → Verzeichnis → Liste einlesen') . $zeile('', 'verstorben', 'verstorben, nicht mehr bei uns oder zur Vertretung hier', 'werden ausgelassen') . $zeile('', 'ohne_nummer', 'ohne Patientennummer', 'werden ausgelassen') . '</tbody></table>';
        $abbrechen = '<button class="secondary" type="submit" name="aktion" value="import-abbrechen" formnovalidate>Abbrechen</button>';
        // Anlass zuerst: „schon vorgemerkt“ und „kürzlich erinnert“ hängen davon ab; beim Wechsel rechnet die Seite neu (recall-Block in core.js).
        return $o . '<form method="post" action="' . self::PFAD . '" data-rc-einlesen="' . self::PFAD . '?ansicht=einlesen">' . V::csrf($this->csrf) . $this->anlassWahl($anlass) . '<div class="vz-reihe">'
            . ($neu > 0 ? '<button class="primary" type="submit" name="aktion" value="import" data-wartet>' . ($neu === 1 ? '1 Patienten' : self::zahl($neu) . ' Patienten') . ' vormerken</button>' : '<p>Niemand kommt neu dazu.</p>') . $abbrechen . '</div></form></section>';
    }

    // ---- Anlass, Verlauf, Einstellungen --------------------------------------------------------------------------------------

    public function anlass(int $id, array $in = []): string {
        if (isset($in['auto_da'])) $in += ['auto' => 0];          // nach einer Fehlermeldung: ein weggenommener Haken bleibt weg
        $a = $in + ($this->r->anlaesse()[$id] ?? ['name' => '', 'symbol' => 'glocke', 'art' => 'abstand', 'monat' => 10, 'abstand' => 12, 'vorlauf' => 0, 'text' => '', 'quelle' => '', 'auto' => 0, 'nachfassen' => Recall::NACHFASSEN, 'ab_alter' => 0, 'geschlecht' => '', 'terminart' => '', 'fuer' => '']);
        $o = '<label>Name <input name="name" maxlength="40" required value="' . V::h((string)$a['name']) . '" placeholder="z. B. Grippeimpfung"></label>'
            . '<label>So steht es in der Nachricht <input name="text" maxlength="' . Recall::TEXT_MAX . '" value="' . V::h((string)$a['text']) . '" placeholder="leer = ohne Anlass"></label><p class="muted">'
            . ($a['quelle'] === 'sono' ? 'Das Organ steht nur dabei („Ultraschallkontrolle Schilddrüse“), wenn die Praxis es unter Praxis → Texte und Signatur eingeschaltet hat.' : 'E-Mails und SMS können andere mitlesen. Leer lassen, wenn der Patient nur allgemein erinnert werden soll.') . '</p>'
            . '<label>Wie oft? <select name="art" data-rc-art>';
        foreach (Recall::ARTEN as $k => $t) $o .= '<option value="' . $k . '"' . ($a['art'] === $k ? ' selected' : '') . '>' . $t . '</option>';
        $o .= '</select></label><label data-rc-nur="monat">Monat <select name="monat">';
        foreach (Recall::MONATE as $k => $t) $o .= '<option value="' . $k . '"' . ((int)$a['monat'] === $k ? ' selected' : '') . '>' . $t . '</option>';
        $o .= '</select></label><label data-rc-nur="abstand">Abstand in Monaten <input name="abstand" type="number" min="1" max="240" value="' . max(1, (int)$a['abstand']) . '"></label><label data-rc-nur="jahre">Jedes wievielte Kalenderjahr? <input name="jahre" type="number" min="1" max="' . Recall::JAHRE_MAX . '" value="' . V::h((string)($in['jahre'] ?? ($a['art'] === 'jahre' ? max(1, (int)$a['abstand']) : 1))) . '" title="1 = jedes Jahr, 3 = jedes dritte. Fällig am 1. Januar"></label><label>Vorlauf in Wochen <input name="vorlauf" type="number" min="0" max="' . Recall::VORLAUF_MAX . '" value="' . V::h((string)$a['vorlauf']) . '" title="So viele Wochen vor dem Termin ist die Erinnerung fällig"></label>' . $this->anlassMehr($a) . '<fieldset class="vz-symwahl"><legend>Symbol</legend>';
        foreach (Recall::SYMBOLE as $s) $o .= '<label title="' . $s . '"><input type="radio" name="symbol" value="' . $s . '"' . ($a['symbol'] === $s ? ' checked' : '') . '><span>' . V::icon($s) . '</span></label>';
        $o = '<section class="card rc-neu"><h2>' . ($id > 0 ? 'Anlass bearbeiten' : 'Neuer Anlass') . '</h2>' . $this->form('anlass', ['id' => $id], $o . '</fieldset><div class="vz-reihe"><button class="primary" type="submit">Speichern</button><a class="button secondary" href="' . self::PFAD . '">Abbrechen</a></div>');
        if ($id > 0) $o .= $this->form('anlass-loeschen', ['id' => $id], '<button class="danger" type="submit" data-loeschen="Mit allen Einträgen löschen?">Anlass löschen</button>', ' class="rc-weg-form"');
        return $o . '</section>';
    }

    /** Von selbst verschicken, zweite Erinnerung, Termin im Kalender, Vorschläge nach Alter. */
    private function anlassMehr(array $a): string {
        $h = static fn(string $feld, string $hilfe): string => '<div class="hilfe-zeile">' . $feld . V::hilfe($hilfe) . '</div>';
        $o = $this->admin ? '<input type="hidden" name="auto_da" value="1">' . $h('<label class="check"><input type="checkbox" name="auto" value="1"' . (!empty($a['auto']) ? ' checked' : '') . '> Von selbst verschicken</label>',
            'Jeden Morgen an Praxistagen kommen die Fälligen dieses Anlasses auf eine Tagesliste oben auf der Recall-Seite. Erst Stunden später gehen sie hinaus. Bis dahin können Sie einzelne abwählen oder alle anhalten. Es bekommt nur jemand etwas, der Erinnerungen zugestimmt hat. Ohne den Haken verschicken Sie wie bisher mit einem Klick.')
            : ((int)$a['auto'] ? '<p class="muted">Geht von selbst hinaus. Ändern kann das nur ein Admin.</p>' : '');
        $o .= $h('<label>Noch einmal erinnern nach (Wochen, 0 = nie) <input name="nachfassen" type="number" min="0" max="' . Recall::VORLAUF_MAX . '" value="' . (int)$a['nachfassen'] . '"></label>',
            'Hat sich nach dieser Zeit niemand „Erledigt“ notiert, ist die Erinnerung noch einmal fällig, genau einmal. Bleibt auch die zweite ohne Antwort, steht der Patient unter „Bitte anrufen“.');
        $arten = Recall::terminarten();
        $da = (string)$a['terminart'];
        if ($arten || $da !== '') {
            $w = '<option value="">keine</option>';
            foreach ($arten + ($da !== '' ? [$da => 'Terminart gibt es nicht mehr'] : []) as $k => $t) $w .= '<option value="' . V::h((string)$k) . '"' . ((string)$k === $da ? ' selected' : '') . '>' . V::h($t) . '</option>';
            $o .= $h('<label>Terminart im Kalender <select name="terminart">' . $w . '</select></label>', 'Damit steht die Erinnerung beim Vergeben eines Termins als Knopf da, und ein vergebener Termin erledigt sie, auch einer über die Warteliste des Kalenders. Ohne Terminart steht dann nur „Hat Termin am …“ in der Liste. Ist die Terminart im Kalender mit Terminlink buchbar, bekommt jeder Patient in der Nachricht seinen eigenen Link ({{termin}}). Sonst steht dort der allgemeine Link aus den Einstellungen.');
        }
        if ($this->auswertung) {
            $w = '<option value="">nein</option>';
            foreach (Recall::FUER as $k => $x) $w .= '<option value="' . $k . '"' . ($a['fuer'] === $k ? ' selected' : '') . '>' . $x['name'] . '</option>';
            $o .= $h('<label>Abstand je Patient aus der Auswertung <select name="fuer">' . $w . '</select></label>', 'Das Modul Auswertung schickt zu jedem Patienten mit, wie oft die Untersuchung zusteht (HZV-Vertrag oder KV) und wann die letzte war. Bei Patienten ohne diese Angabe gilt der Abstand des Anlasses.');
        }
        $w = '';
        foreach (Recall::GESCHLECHT as $k => $t) $w .= '<option value="' . $k . '"' . ((string)$a['geschlecht'] === $k ? ' selected' : '') . '>' . $t . '</option>';
        return $o . $h('<label>Vorschlagen ab (Jahre, 0 = nie) <input name="ab_alter" type="number" min="0" max="120" value="' . (int)$a['ab_alter'] . '"></label>', 'Wer so alt ist und für diesen Anlass noch nie vorgemerkt war, steht unten auf der Recall-Seite zum Durchsehen. Von selbst vorgemerkt wird niemand.')
            . '<label>Vorschlagen für <select name="geschlecht">' . $w . '</select></label>';
    }

    public function verlauf(): string {
        $o = '<section class="card"><h2>Zuletzt geschickt</h2>';
        $l = $this->r->liste(0, 'geschickt', 200);
        if (!$l) return $o . '<p class="leerstand">' . V::icon('verlauf') . 'Noch nichts verschickt.</p></section>';
        $o .= '<ul class="rc-liste">';
        foreach ($l as $x) $o .= $this->zeile($x, 'geschickt', 0);
        return $o . '</ul></section>';
    }

    /** Hinweis, wenn die SMS mit dem längsten Anlass zu lang wird (dann lässt der Versand ihn weg). */
    private function smsLaenge(array $e): string {
        $n = $this->r->smsLaenge($e);
        $bogen = (string)$e['sms'] === Recall::VORGABE['sms'] && $this->r->smsMitBogen($e) ? '<p class="muted">Ist ein Fragebogen dabei, geht dieser kürzere Text hinaus: „' . V::h(str_replace("\n", ' ', $this->r->text(Recall::SMS_BOGEN, '…', ['termin' => '…', 'fragebogen' => '…'] + $e))) . '“</p>' : (str_contains((string)$e['sms'], 'fragebogen') && !$this->r->smsMitBogen($e) ? '<p class="muted">Mit dem Link zum Fragebogen wird diese SMS zu lang. Sie geht dann nur mit dem Terminlink hinaus, der Fragebogen folgt nach der Buchung. In E-Mails steht er immer.</p>' : '');
        return $bogen . ($n <= Recall::SMS_MAX ? '' : '<p class="notice warn">Mit Link und Anlass wird die SMS bis zu ' . $n . ' Zeichen lang, erlaubt sind ' . Recall::SMS_MAX . '. Zu lange SMS gehen ohne den Anlass hinaus. Bitte den Text etwas kürzen.</p>');
    }

    public function einstellungen(array $in = []): string {
        $e = array_intersect_key($in, Recall::VORGABE) + $this->r->einstellungen();
        $zahl = static fn(string $k, string $t, int $min, int $max): string => '<label>' . $t . ' <input name="' . $k . '" type="number" min="' . $min . '" max="' . $max . '" required value="' . V::h((string)$e[$k]) . '"></label>';
        $o = '<section class="card" id="grenzen"><div class="kartenkopf"><h2>Wie schnell verschickt wird</h2>' . V::hilfe('Erinnerungen gehen einzeln und mit Abstand hinaus, damit der E-Mail-Anbieter das Konto nicht sperrt. Rechnungen, Dokumente und Fragebögen gehen immer sofort und zählen bei der Grenze für den Tag mit. Ein normales Gmail-Konto erlaubt etwa 500 E-Mails am Tag, ein Firmenkonto von Google etwa 2.000; beim eigenen Anbieter bitte nachsehen.') . '</div>'
            . '<div class="form-zwei"><div>' . $zahl('je_stunde', 'Höchstens in der Stunde', 1, Recall::JE_STUNDE_MAX) . $zahl('je_tag', 'Höchstens am Tag, mit allen anderen E-Mails', 1, Recall::JE_TAG_MAX) . '</div>'
            . '<div>' . $zahl('von', 'Von (Uhr)', 0, 22) . $zahl('bis', 'Bis (Uhr)', 1, 23) . '<p class="muted">Nur an Tagen, an denen die Praxis geöffnet hat.</p></div></div><div class="hilfe-zeile" id="selbst">' . $zahl('stunden', 'Bedenkzeit bei „von selbst“ (Stunden)', 1, 8) . V::hilfe('Gilt nur für Anlässe, an denen „Von selbst verschicken“ eingeschaltet ist. So lange steht die Tagesliste am Morgen oben auf der Recall-Seite, bevor die erste Nachricht hinausgeht.') . '</div></section>';
        $o .= '<section class="card" id="texte"><div class="kartenkopf"><h2>Text der Nachricht</h2>' . V::hilfe('Der Text gilt für alle Anlässe. {{anlass}} ist, worum es geht, z. B. „Ultraschallkontrolle“: Es steht am Anlass unter „So steht es in der Nachricht“; ist dort nichts eingetragen, entfällt die Zeile. Das Organ kommt nur dazu, wenn es unter Praxis → Texte und Signatur eingeschaltet ist. Kam Nummer oder Adresse nur aus einem Anliegen oder Fragebogen, entfällt die Zeile, bis sie jemand im Verzeichnis bestätigt. Der Name des Patienten steht nie im Text, und der Betreff nennt nichts: E-Mails und SMS können andere mitlesen. {{abbestellen}} ist der Link, mit dem sich der Patient mit einem Klick abmeldet. {{termin}} ist der Link zur Terminbuchung: der eigene des Patienten, wenn am Anlass eine Terminart mit Terminlink steht, sonst der allgemeine darunter. {{fragebogen}} ist der Link zu einem Fragebogen, den der Patient vor dem Termin ausfüllt; er kommt zurzeit nur bei Einladungen aus dem Modul Auswertung vor. Wird die SMS damit zu lang, entfällt er dort, und der Fragebogen geht nach der Buchung hinaus. Eine Zeile, zu der eine Angabe fehlt, entfällt; deshalb stehen {{abbestellen}} und {{fragebogen}} immer in einer eigenen Zeile.') . '</div>'
            . '<label>Allgemeiner Link zur Terminbuchung (freiwillig) <input name="termin" type="url" maxlength="300" placeholder="https://" value="' . V::h($e['termin']) . '"></label>'
            . '<div class="form-zwei"><div><label>Betreff der E-Mail <input name="betreff" maxlength="150" required value="' . V::h($e['betreff']) . '"></label><label>E-Mail <textarea name="mail" rows="13" maxlength="4000" required>' . V::h($e['mail']) . '</textarea></label></div>'
            . '<div><label>SMS <textarea name="sms" rows="6" maxlength="1000" required>' . V::h($e['sms']) . '</textarea></label><p class="muted">Platzhalter: ' . V::h(implode(' ', array_map(static fn($p) => '{{' . $p . '}}', Recall::PLATZHALTER))) . '</p>' . $this->smsLaenge($e)
            . '<details class="how"><summary>So sieht die E-Mail aus</summary><pre class="rc-probe">' . V::h($this->r->text($e['mail'], 'https://fragebogen.example.org/a/…', $e, $this->r->beispiel())) . '</pre></details></div></div></section>';
        $o = $this->form('einstellungen', [], $o . '<div class="vz-reihe rc-speichern"><button class="primary" type="submit">Speichern</button></div>');
        $o .= '<section class="card" id="anlaesse"><div class="kartenkopf"><h2>Anlässe</h2><a class="ib haupt" href="' . self::PFAD . '?bearbeiten=neu" title="Neuer Anlass" aria-label="Neuer Anlass">' . V::icon('plus') . '</a></div><ul class="rc-liste">';
        foreach ($this->r->anlaesse() as $id => $a) $o .= '<li><div><strong>' . V::icon($a['symbol']) . ' ' . V::h($a['name']) . '</strong><span class="muted">' . V::h(Recall::wann($a) . ($a['text'] !== '' ? ' · in der Nachricht: ' . $a['text'] : ' · ohne Anlass in der Nachricht') . ((int)$a['auto'] ? ' · von selbst' : '')) . '</span></div><span></span><div class="rc-schritte"><a class="ib" href="' . self::adresse(['bearbeiten' => $id]) . '" title="Bearbeiten" aria-label="' . V::h($a['name']) . ' bearbeiten">' . V::icon('bearbeiten') . '</a></div></li>';
        $o .= '</ul>';
        if ($this->auswertung) foreach ($this->r->anlassVorschlaege() as $fuer => $name) $o .= $this->form('anlass-vorschlag', ['fuer' => $fuer], '<button class="secondary mit-icon" type="submit">' . V::icon('plus') . V::h($name) . ' anlegen</button>');
        return $o . '</section>';
    }
}
