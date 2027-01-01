<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Gemeinsames aller Seiten: Kopf, Quartalswahl, feste Sätze. */
class Ansicht {
    /** @var array{ansehen:bool, einlesen:bool, patienten:bool, dmp:bool, betraege:bool, aerzte:bool, admin:bool} betraege: Eurobeträge der Praxis (Zahl::$geld), aerzte: Zahlen je Arzt */
    public static array $r = ['ansehen' => false, 'einlesen' => false, 'patienten' => false, 'dmp' => false, 'betraege' => false, 'aerzte' => false, 'admin' => false];
    /** Es gibt Hinweise je Patient, und das Recht ist da: Dann ist „Patienten“ die Startseite, sonst die Übersicht. */
    public static bool $patienten = false;
    /** Übersicht als Tabelle (im Browser gemerkt) */
    public static bool $tabelle = false;
    protected const AKTE = '<th class="aw-akte"><span class="sr-only">Akte</span></th>';
    public static string $csrf = '';
    private const SEITEN = ['/patienten' => ['Patienten', 'team', 'patienten'], '/dmp' => ['DMP', 'puls', 'dmp'], '/' => ['Übersicht', 'statistik', 'ansehen'], '/einlesen' => ['Einlesen', 'import', 'einlesen'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'admin']];
    private const TITEL = ['/ziffern' => 'Ziffern', '/zuschlaege' => 'Zuschläge und Pauschalen', '/einlesen' => 'Statistik einlesen', '/sicherung' => 'Zahlen aus T2med', '/bescheide' => 'Bescheide'];
    /** Fester Wortlaut; steht am Fuß jeder Seite, auf Ausdrucken und in Dateien, nie im Agent */
    public const HAFTUNG = 'Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.';
    public const GELD = 'Summen, wie sie in der Statistik von T2med stehen. Wo dort ein Betrag fehlt oder eine geprüfte Regel etwas anderes sagt, gilt der Betrag von Praxisherz. Ohne Abzüge und Zuschläge der KV (Quotierung, Vorhaltepauschale) und ohne HZV-Grundpauschalen; nicht der Auszahlungsbetrag. Mit den Zuschlägen rechnet die Übersicht, einzeln stehen sie unter „Zuschläge“.';
    protected static function kontakteHilfe(Gruppen $g): string {
        return 'Die Ziffer für den Arztkontakt' . $g->kontakte() . ' wird jedes Mal angesetzt, abgerechnet wird sie in der Regel nur einmal im Quartal. Ihre Anzahl sagt also nicht, wie viele HZV-Patienten da waren; diese Zahl steht nicht in der Datei. Änderungen bei der HZV ordnet Praxisherz deshalb nur gegen die Arztkontakte desselben Vertrags ein.';
    }

    public static function h(string $s): string { return aw_h($s); }
    public static function a(string $ziel): string { return aw_h(aw_basis() . $ziel); }
    public static function ico(string $n): string { return \PraxisherzModul::symbol($n); }
    public static function datei(string $f): string { return self::a('/assets/' . $f) . '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f); }
    public static function kopf(): string { return '<link rel="stylesheet" href="' . self::datei('auswertung.css') . '"><script src="' . self::datei('auswertung.js') . '" defer></script>'; }

    public static function fuss(): string { return '<p class="muted aw-gewaehr">' . self::HAFTUNG . '</p>'; }

    /** Die fünf Reiter der Übersicht, auf allen Seiten mit Zahlen der Praxis gleich: Adresse → Name. Was in einen Reiter gehört, steht als zweite Zeile darunter (teile). */
    private const BEREICHE = ['/uebersicht' => 'Überblick', '/uebersicht?ansicht=umsatz' => 'Umsatz', '/zuschlaege' => 'Zuschläge', '/ziffern' => 'Ziffern', '/uebersicht?ansicht=grenzen' => 'Grenzen'];
    public static function hauptreiter(string $aktiv, string $q, string $attr = ''): string {
        $o = '<nav class="unter-reiter" aria-label="Übersicht"' . $attr . '>';
        foreach (self::BEREICHE as $p => $t) $o .= '<a href="' . self::a($p . (str_contains($p, '?') ? '&' : '?') . 'q=' . $q) . '"' . ($t === $aktiv ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        return $o . '</nav>';
    }
    /** Zweite Zeile unter den Reitern: was zum selben Thema gehört. @param list<array{0:string,1:string,2:bool}> $l Adresse, Name (fertiges HTML), gewählt */
    public static function teilzeile(array $l, string $name): string { return '<nav class="vg-reiter aw-teile-zeile" aria-label="' . $name . '">' . implode('', array_map(static fn(array $x): string => '<a class="vg-tab" href="' . self::a($x[0]) . '"' . ($x[2] ? ' aria-current="page"' : '') . '>' . $x[1] . '</a>', $l)) . '</nav>'; }

    /** Knöpfe der Leiste, höchstens fünf; „Einlesen“, „Zuschläge“ und „Ziffern“ stehen auf der Übersicht, „Einlesen“ in der Leiste nur ohne sie. @return array<string, array{0:string, 1:string, 2:string}> */
    private static function leiste(): array { return self::$r['ansehen'] ? array_diff_key(self::SEITEN, ['/einlesen' => 1]) : self::SEITEN; }
    public static function titel(string $route): string { return self::TITEL[$route] ?? self::SEITEN[$route][0]; }
    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Auswertung</p><h1>' . self::titel(isset(self::BEREICHE[$route]) ? '/' : $route) . '</h1>' . '</div><nav class="start-tools" aria-label="Auswertung">';
        $hier = in_array($route, ['/ziffern', '/zuschlaege'], true) ? '/' : (in_array($route, ['/einlesen', '/sicherung', '/bescheide'], true) ? (self::$r['ansehen'] ? '/' : '/einlesen') : $route);
        foreach (self::leiste() as $p => [$t, $s, $recht]) if (self::$r[$recht]) $o .= '<a class="button ' . ($p === $hier ? 'primary' : 'secondary') . ' mit-icon" href="' . self::a($p === '/' && self::$patienten ? '/uebersicht' : ($p === '/patienten' && self::$patienten ? '/' : $p)) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::ico($s) . $t . ($p === '/dmp' && ($n = self::dmpZahl()) > 0 ? '<span class="zaehler">' . Zahl::tausend($n) . '</span>' : '') . '</a>';
        return $o . '</nav></header>' . self::zusatz($route);
    }
    /** Regeln, die nur als Zusatzinhalt kommen, sind noch nicht geladen: ein Satz mit dem Weg dorthin. Fehlen nur HZV-Verträge, steht er auf der Übersicht und in den Einstellungen, sonst nur, wenn die Praxis über einen abrechnet. */
    public static function zusatz(string $route): string {
        if ($route === '/' && Einst::kvOffen()) return '<p class="aw-laufend aw-zusatz" role="note">' . self::ico('info') . '<span><strong>Für ' . self::h(Einst::landName()) . ' ist noch keine KV gewählt.</strong> ' . (self::$r['admin'] ? '<a href="' . self::a('/einstellungen') . '#paket">KV wählen</a>' : 'Wählen kann sie ein Admin unter Einstellungen → „Regelpakete“.') . '</span></p>';
        $f = Pakete::fehlt((string)Einst::land(), (string)Einst::fach());
        if (!$f || $f === ['hzv'] && !in_array($route, ['/', '/einstellungen'], true) && !Einst::vorkommen()) return '';
        $was = match (true) { count($f) === 2 => 'die Regeln der KV und der HZV-Verträge', $f === ['kv'] => 'die Regeln der KV', default => 'die Regeln der HZV-Verträge' };
        return '<p class="aw-laufend aw-zusatz" role="note">' . self::ico('info') . '<span><strong>Hier fehlen noch ' . $was . ' für ' . self::h(Einst::landName()) . '.</strong> Sie gehören zu den Zusatzinhalten. ' . (self::$r['admin'] ? '<a href="' . Pakete::HOLEN . '">Zusatzinhalte laden</a>' : 'Laden kann sie ein Admin unter Einrichtung → Verbindungen → „Freischaltung und Forum“.') . '</span></p>';
    }
    /** Zahl am Knopf „DMP“, im Menü und auf „Mein Überblick“ */
    public static function dmpZahl(): int { return array_sum(self::dmpTeile()); }
    /** @return array{letzte:int, nachreichen:int, fehler:int, bald:int} */
    public static function dmpTeile(): array { return Merken::je('dmpzahl', static fn(): array => DmpDaten::zaehlerTeile(aw_modul())); }
    /** Zwei Wege zu den Zahlen: Reiter auf „Einlesen“ und „Zahlen aus T2med“ */
    protected static function wege(string $route): string {
        $o = '<nav class="unter-reiter" aria-label="Woher die Zahlen kommen">';
        foreach (['/einlesen' => ['Dateien', 'einlesen'], '/sicherung' => ['Zahlen aus T2med', ''], '/bescheide' => ['Bescheide', 'betraege']] as $p => [$t, $recht]) if ($recht === '' || self::$r[$recht]) $o .= '<a href="' . self::a($p) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        return $o . '</nav>';
    }
    /**
     * Woher die Zahlen eines Quartals stammen und ob sie geprüft sind; dazu, wo ein Betrag fehlt. @param array<string,array<string,mixed>> $e Bereich → Einlesung (Einlesen::aktiv)
     * @return array{0:string, 1:string} Satz für die Zeile mit dem Stand, Warnung darunter
     */
    protected static function herkunft(array $e): array { return [self::standSatz($e), Preishinweis::karte($e)]; }
    /** Nur der Satz mit dem Stand, ohne die Preise zu rechnen */
    protected static function standSatz(array $e): string {
        $s = array_filter($e, static fn(array $z): bool => $z['quelle'] === 'sicherung'); $d = array_diff_key($e, $s); $namen = static fn(array $x): string => implode(', ', array_intersect_key(Statistik::BEREICHE, $x)); $t = [];
        if ($d) $t[] = ($s ? $namen($d) . ': eingelesen am ' : 'Eingelesen am ') . Quartal::tag(Quartal::tagVon(max(array_map(static fn(array $z): int => (int)$z['zeit'], $d))));
        if (!$s) return implode(' · ', $t);
        [$klasse, $marke] = match (Abgleich::zusammenStand(array_map('strval', array_keys($s)))) { 'gleich' => ['ok', 'geprüft'], 'anders' => ['err', 'weicht von der Datei ab'], default => ['warn', 'noch nicht geprüft'] };
        $t[] = ($d ? $namen($s) . ': aus' : 'Aus') . ' der Sicherung vom ' . Quartal::tag(min(array_column($s, 'stand'))) . ' <a class="tag ' . $klasse . '" href="' . self::a('/sicherung#vergleich') . '">' . $marke . '</a>';
        return implode(' · ', $t);
    }

    /** @param array<string,string|int> $felder */
    public static function form(string $aktion, array $felder, string $inhalt, string $klasse = '', string $attr = ''): string {
        $o = '<form method="post" action="' . self::a('/aktion') . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $attr . '><input type="hidden" name="praxisherz-csrf" value="' . self::h(self::$csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h((string)$w) . '">';
        return $o . $inhalt . '</form>';
    }

    /**
     * „Akte in T2med öffnen“ in jeder Zeile mit einem Patienten, immer ganz rechts (Klick und Rückmeldung: core.js). $p = Eintrag im Patientenverzeichnis; steht er dort nicht, ist der Knopf gesperrt und sagt es.
     * @param ?array<string,mixed> $p
     */
    protected static function akte(?array $p, string $nr, string $name): string {
        $gesperrt = $p === null || $nr === '' ? 'Steht nicht im Patientenverzeichnis, deshalb lässt sich die Akte von hier nicht öffnen.' : '';
        return '<span class="zf-akte akte-zeile"' . ($gesperrt !== '' ? ' data-gesperrt="' . $gesperrt . '"' : ' data-pk-modul="auswertung" data-pk-csrf="' . self::h(self::$csrf) . '" data-pk-nummer="' . self::h($nr) . '"') . '><button type="button" class="ib pk-akte"' . ($gesperrt !== '' ? ' aria-disabled="true" title="' . $gesperrt . '" aria-label="Akte von ' . self::h($name) . ': ' . $gesperrt . '"' : ' title="Akte in T2med öffnen" aria-label="Akte von ' . self::h($name) . ' öffnen"') . '>' . self::ico('oeffnen') . '</button></span>';
    }

    /** Noch nichts eingelesen */
    public static function leer(): string {
        return '<section class="card">' . \PraxisherzModul::leer('statistik', 'Noch keine Statistik eingelesen. Praxisherz vergleicht die Quartale, sobald Sie die Dateien aus T2med einlesen.',
            self::$r['einlesen'] ? '<a class="button primary mit-icon" href="' . self::a('/einlesen') . '">' . self::ico('import') . 'Statistik einlesen</a> <a class="button secondary" href="' . self::a('/sicherung') . '">Ohne Dateien: Zahlen aus T2med</a>' : '') . '</section>';
    }

    /** Welches Quartal zeigen? Gewünschtes, sonst das neueste ganze, sonst das neueste. @param array<string,array<string,array<string,mixed>>> $bestand */
    public static function quartal(array $bestand, mixed $wunsch): ?string {
        if (is_string($wunsch) && isset($bestand[$wunsch])) return $wunsch;
        foreach ($bestand as $q => $b) if (!in_array(0, array_map('intval', array_column($b, 'voll')), true)) return (string)$q;
        return array_key_first($bestand);
    }

    /** Quartale als Chips */
    protected static function chips(array $bestand, string $q, string $route, array $dazu = []): string {
        $alle = array_map('strval', array_keys($bestand)); $vorn = array_slice($alle, 0, 5);
        if (!in_array($q, $vorn, true)) $vorn[] = $q;
        $chip = static fn(string $x): string => '<a class="vg-chip' . ($x === $q ? ' on' : '') . '" href="' . self::a($route . '?' . http_build_query(['q' => $x] + $dazu)) . '"' . ($x === $q ? ' aria-current="true"' : ' aria-label="' . Quartal::name($x) . '"') . '>' . ($x === $q ? Quartal::name($x) : Quartal::kurz($x)) . '</a>';
        $o = '<nav class="vg-chips" aria-label="Quartal">' . implode('', array_map($chip, $vorn));
        $rest = array_values(array_diff($alle, $vorn));
        if ($rest) $o .= '<details class="aw-aelter"><summary class="vg-chip">Ältere</summary><div class="vg-chips">' . implode('', array_map($chip, $rest)) . '</div></details>';
        return $o . '</nav>';
    }
    /** Chips, daneben Vergleich und Stand. */
    public static function zeile(array $bestand, Vergleich $w, string $route, array $dazu = [], string $rechts = ''): string {
        $q = $w->quartal; $o = '<div class="aw-zeit">' . self::chips($bestand, $q, $route, $dazu) . '<p class="muted">';
        $o .= self::verglichen($q, $w->bereiche);
        [$stand, $warn] = self::herkunft(array_map(static fn(array $x): array => $x['jetzt'], $w->bereiche));
        return $o . '</p><p class="muted aw-stand">' . $stand . '</p>' . $rechts . '</div>' . self::verborgen($route) . $warn . self::laufend($w->bereiche, $q);
    }
    /** „verglichen mit 3. Quartal 2025“; '' = kein früheres Quartal da. @param array<string,array{jetzt:array<string,mixed>, vor:?array<string,mixed>, laufend:bool}> $bereiche wie Vergleich::$bereiche */
    protected static function verglichen(string $q, array $bereiche): string {
        $vq = array_values(array_unique(array_filter(array_map(static fn(array $x): string => (string)($x['vor']['quartal'] ?? ''), $bereiche))));
        if (count($vq) === 1) return 'verglichen mit ' . Quartal::name($vq[0]) . ($vq[0] === Quartal::minus($q, 1) ? ', weil das Vorjahr fehlt. Manches schwankt mit der Jahreszeit.' : '');
        return !$vq ? '' : 'verglichen: ' . implode(', ', array_filter(array_map(static fn(string $b, array $x): string => $x['vor'] === null ? '' : Statistik::BEREICHE[$b] . ' mit ' . Quartal::kurz($x['vor']['quartal']), array_keys($bereiche), $bereiche)));
    }
    /** Beträge sind nur ausgeblendet: der Weg zurück (auf der Übersicht steht dafür der Schalter) */
    protected static function verborgen(string $route): string {
        return $route === '/' || Zahl::$geld || !self::$r['betraege'] ? '' : '<p class="muted aw-aus">Beträge sind ausgeblendet. <a href="' . self::a('/uebersicht?betraege=an') . '">Einblenden</a></p>';
    }
    /** Deutlicher Satz, wenn das Quartal beim Ausgeben noch lief */
    protected static function laufend(array $bereiche, string $q): string {
        $l = array_filter($bereiche, static fn(array $x): bool => $x['laufend']);
        if (!$l) return '';
        $nur = count($l) < count($bereiche) ? ' (' . implode(', ', array_map(static fn(string $b): string => Statistik::BEREICHE[$b], array_keys($l))) . ')' : '';
        $stand = min(array_map(static fn(array $x): string => (string)$x['jetzt']['stand'], $l)); $zu = Quartal::laufend() !== $q;
        return '<p class="aw-laufend" role="note">' . self::ico('uhr') . '<span><strong>' . Quartal::name($q) . $nur . ($zu ? ' ist nicht vollständig, Stand ' : ' läuft noch, Stand ') . Quartal::tag($stand, false) . '</strong> '
            . ($zu ? (array_filter($l, static fn(array $x): bool => $x['jetzt']['quelle'] !== 'sicherung') ? 'Bitte die Statistik für das ganze Quartal noch einmal einlesen.' : 'Mit der nächsten Sicherung kommt das ganze Quartal.') : 'Daneben stehen ganze Quartale. „Weniger“ zeigt Praxisherz deshalb nicht.') . '</span></p>';
    }

    public static function marke(string $stark): string {
        return match ($stark) { 'mehr' => '<span class="tag ok">deutlich mehr</span>', 'weniger' => '<span class="tag warn">deutlich weniger</span>', 'neu' => '<span class="tag opt">neu</span>', 'weg' => '<span class="tag warn">nicht mehr dabei</span>', default => '' };
    }
    public static function legende(string $q, ?string $vor): string {
        return '<p class="aw-legende"><span class="aw-l-j">' . Quartal::name($q) . '</span>' . ($vor !== null ? '<span class="aw-l-v">' . Quartal::name($vor) . '</span>' : '') . '</p>';
    }
    public static function ort(array $z, Gruppen $g): string { return $z['b'] === 'hzv' ? 'HZV ' . $g->vertrag($z['v']) : ($z['b'] === 'goae' ? 'Privat, ' . $z['a'] : 'EBM'); }
    /** Adresse der Verlaufskarte einer Ziffer */
    public static function ziffer(array $z, string $q, array $dazu = []): string { return '/ziffern?' . http_build_query(['q' => $q, 'b' => $z['b'], 'v' => $z['v'], 'z' => $z['z'], 'a' => $z['a']] + $dazu); }
}
