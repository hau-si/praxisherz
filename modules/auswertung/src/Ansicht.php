<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Gemeinsames aller Seiten: Kopf, Quartalswahl, feste Sätze. */
class Ansicht {
    /** @var array{ansehen:bool, einlesen:bool, patienten:bool, betraege:bool, aerzte:bool, admin:bool} betraege: Eurobeträge der Praxis (Zahl::$geld), aerzte: Zahlen je Arzt */
    public static array $r = ['ansehen' => false, 'einlesen' => false, 'patienten' => false, 'betraege' => false, 'aerzte' => false, 'admin' => false];
    /** Es gibt Hinweise je Patient, und das Recht ist da: Dann ist „Patienten“ die Startseite, sonst die Übersicht. */
    public static bool $patienten = false;
    /** Übersicht als Tabelle (im Browser gemerkt) */
    public static bool $tabelle = false;
    public static string $csrf = '';
    private const SEITEN = ['/patienten' => ['Patienten', 'team', 'patienten'], '/' => ['Übersicht', 'statistik', 'ansehen'], '/ziffern' => ['Ziffern', 'liste', 'ansehen'], '/zuschlaege' => ['Zuschläge', 'euro', 'ansehen'], '/einlesen' => ['Einlesen', 'import', 'einlesen'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'admin']];
    private const TITEL = ['/zuschlaege' => 'Zuschläge und Pauschalen', '/einlesen' => 'Statistik einlesen', '/sicherung' => 'Zahlen aus T2med'];
    /** Fester Wortlaut; steht am Fuß jeder Seite, auf Ausdrucken und in Dateien, nie im Agent */
    public const HAFTUNG = 'Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.';
    public const GELD = 'Summen, wie sie in der Statistik von T2med stehen. Ohne Abzüge und Zuschläge der KV (Quotierung, Vorhaltepauschale) und ohne HZV-Grundpauschalen; nicht der Auszahlungsbetrag. Was voraussichtlich dazukommt, steht unter „Zuschläge“.';
    protected static function kontakteHilfe(Gruppen $g): string {
        return 'Die Ziffer für den Arztkontakt' . $g->kontakte() . ' wird jedes Mal angesetzt, abgerechnet wird sie in der Regel nur einmal im Quartal. Ihre Anzahl sagt also nicht, wie viele HZV-Patienten da waren; diese Zahl steht nicht in der Datei. Änderungen bei der HZV ordnet Praxisherz deshalb nur gegen die Arztkontakte desselben Vertrags ein.';
    }

    public static function h(string $s): string { return aw_h($s); }
    public static function a(string $ziel): string { return aw_h(aw_basis() . $ziel); }
    public static function ico(string $n): string { return \PraxisherzModul::symbol($n); }
    public static function datei(string $f): string { return self::a('/assets/' . $f) . '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f); }
    public static function kopf(): string { return '<link rel="stylesheet" href="' . self::datei('auswertung.css') . '"><script src="' . self::datei('auswertung.js') . '" defer></script>'; }

    public static function fuss(): string { return '<p class="muted aw-gewaehr">' . self::HAFTUNG . '</p>'; }

    /** Knöpfe der Leiste, höchstens fünf; „Einlesen“ steht auf der Übersicht, in der Leiste nur ohne sie. @return array<string, array{0:string, 1:string, 2:string}> */
    private static function leiste(): array { return self::$r['ansehen'] ? array_diff_key(self::SEITEN, ['/einlesen' => 1]) : self::SEITEN; }
    public static function titel(string $route): string { return self::TITEL[$route] ?? self::SEITEN[$route][0]; }
    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Auswertung</p><h1>' . self::titel($route) . '</h1></div><nav class="start-tools" aria-label="Auswertung">';
        $hier = in_array($route, ['/einlesen', '/sicherung'], true) ? (self::$r['ansehen'] ? '/' : '/einlesen') : $route;
        foreach (self::leiste() as $p => [$t, $s, $recht]) if (self::$r[$recht]) $o .= '<a class="button ' . ($p === $hier ? 'primary' : 'secondary') . ' mit-icon" href="' . self::a($p === '/' && self::$patienten ? '/uebersicht' : ($p === '/patienten' && self::$patienten ? '/' : $p)) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::ico($s) . $t . '</a>';
        return $o . '</nav></header>';
    }
    /** Zwei Wege zu den Zahlen: Reiter auf „Einlesen“ und „Zahlen aus T2med“ */
    protected static function wege(string $route): string {
        $o = '<nav class="unter-reiter" aria-label="Woher die Zahlen kommen">';
        foreach (['/einlesen' => ['Dateien', 'einlesen'], '/sicherung' => ['Zahlen aus T2med', '']] as $p => [$t, $recht]) if ($recht === '' || self::$r[$recht]) $o .= '<a href="' . self::a($p) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        return $o . '</nav>';
    }
    /**
     * Woher die Zahlen eines Quartals stammen und ob sie geprüft sind; dazu, wo ein Betrag fehlt. @param array<string,array<string,mixed>> $e Bereich → Einlesung (Einlesen::aktiv)
     * @return array{0:string, 1:string} Satz für die Zeile mit dem Stand, Warnung darunter
     */
    protected static function herkunft(array $e): array {
        $s = array_filter($e, static fn(array $z): bool => $z['quelle'] === 'sicherung'); $d = array_diff_key($e, $s); $namen = static fn(array $x): string => implode(', ', array_intersect_key(Statistik::BEREICHE, $x)); $t = [];
        if ($d) $t[] = ($s ? $namen($d) . ': eingelesen am ' : 'Eingelesen am ') . Quartal::tag(Quartal::tagVon(max(array_map(static fn(array $z): int => (int)$z['zeit'], $d))));
        if (!$s) return [implode(' · ', $t), ''];
        [$klasse, $marke] = match (Abgleich::zusammenStand(array_map('strval', array_keys($s)))) { 'gleich' => ['ok', 'geprüft'], 'anders' => ['err', 'weicht von der Datei ab'], default => ['warn', 'noch nicht geprüft'] };
        $t[] = ($d ? $namen($s) . ': aus' : 'Aus') . ' der Sicherung vom ' . Quartal::tag(min(array_column($s, 'stand'))) . ' <a class="tag ' . $klasse . '" href="' . self::a('/sicherung#vergleich') . '">' . $marke . '</a>';
        $offen = array_filter(array_map(static fn(array $z): int => (int)$z['offen'], $s)); $warn = '';
        if ($offen) {
            $z = Speicher::zeilen('SELECT ziffer, SUM(offen) AS n FROM zeilen WHERE offen > 0 AND einlesung IN (' . implode(',', array_map(static fn(array $x): int => (int)$x['id'], array_intersect_key($s, $offen))) . ') GROUP BY ziffer ORDER BY n DESC, ziffer');
            $warn = '<p class="aw-laufend" role="note">' . self::ico('warnung') . '<span><strong>Beträge unvollständig.</strong> Bei ' . Zahl::tausend(array_sum($offen)) . ' Leistungen kennt Praxisherz den Betrag nicht (' . self::h(implode(', ', array_map(static fn(array $x): string => $x['ziffer'], array_slice($z, 0, 8))) . (count($z) > 8 ? ' und weitere' : '')) . '). Die Summen sind deshalb zu niedrig, die Anzahl stimmt.</span></p>';
        }
        return [implode(' · ', $t), $warn];
    }

    /** @param array<string,string|int> $felder */
    public static function form(string $aktion, array $felder, string $inhalt, string $klasse = '', string $attr = ''): string {
        $o = '<form method="post" action="' . self::a('/aktion') . '"' . ($klasse !== '' ? ' class="' . $klasse . '"' : '') . $attr . '><input type="hidden" name="praxisherz-csrf" value="' . self::h(self::$csrf) . '"><input type="hidden" name="aktion" value="' . $aktion . '">';
        foreach ($felder as $n => $w) $o .= '<input type="hidden" name="' . $n . '" value="' . self::h((string)$w) . '">';
        return $o . $inhalt . '</form>';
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
        $vq = $w->vorquartale();
        if (count($vq) === 1) $o .= 'verglichen mit ' . Quartal::name($vq[0]) . ($vq[0] === Quartal::minus($q, 1) ? ', weil das Vorjahr fehlt. Manches schwankt mit der Jahreszeit.' : '');
        elseif ($vq) $o .= 'verglichen: ' . implode(', ', array_filter(array_map(static fn(string $b, array $x): string => $x['vor'] === null ? '' : Statistik::BEREICHE[$b] . ' mit ' . Quartal::kurz($x['vor']['quartal']), array_keys($w->bereiche), $w->bereiche)));
        [$stand, $warn] = self::herkunft(array_map(static fn(array $x): array => $x['jetzt'], $w->bereiche));
        return $o . '</p><p class="muted aw-stand">' . $stand . '</p>' . $rechts . '</div>' . self::verborgen($route) . $warn . self::laufend($w);
    }
    /** Beträge sind nur ausgeblendet: der Weg zurück (auf der Übersicht steht dafür der Schalter) */
    protected static function verborgen(string $route): string {
        return $route === '/' || Zahl::$geld || !self::$r['betraege'] ? '' : '<p class="muted aw-aus">Beträge sind ausgeblendet. <a href="' . self::a('/uebersicht?betraege=an') . '">Einblenden</a></p>';
    }
    /** Deutlicher Satz, wenn das Quartal beim Ausgeben noch lief */
    private static function laufend(Vergleich $w): string {
        $l = array_filter($w->bereiche, static fn(array $x): bool => $x['laufend']);
        if (!$l) return '';
        $nur = count($l) < count($w->bereiche) ? ' (' . implode(', ', array_map(static fn(string $b): string => Statistik::BEREICHE[$b], array_keys($l))) . ')' : '';
        $stand = min(array_map(static fn(array $x): string => (string)$x['jetzt']['stand'], $l)); $zu = Quartal::laufend() !== $w->quartal;
        return '<p class="aw-laufend" role="note">' . self::ico('uhr') . '<span><strong>' . Quartal::name($w->quartal) . $nur . ($zu ? ' ist nicht vollständig, Stand ' : ' läuft noch, Stand ') . Quartal::tag($stand, false) . '</strong> '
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
