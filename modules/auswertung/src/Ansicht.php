<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Gemeinsames aller Seiten: Kopf, Quartalswahl, feste Sätze. */
class Ansicht {
    /** @var array{ansehen:bool, einlesen:bool, admin:bool} */
    public static array $r = ['ansehen' => false, 'einlesen' => false, 'admin' => false];
    public static string $csrf = '';
    private const SEITEN = ['/' => ['Start', 'start', 'ansehen'], '/ziffern' => ['Ziffern', 'liste', 'ansehen'], '/zuschlaege' => ['Zuschläge', 'euro', 'ansehen'], '/einlesen' => ['Einlesen', 'import', 'einlesen'], '/einstellungen' => ['Einstellungen', 'einstellungen', 'admin']];
    private const TITEL = ['/' => 'Überblick', '/zuschlaege' => 'Zuschläge und Pauschalen', '/einlesen' => 'Statistik einlesen'];
    public const GELD = 'Summen, wie sie in der Statistik von T2med stehen. Ohne Abzüge und Zuschläge der KV (Quotierung, Vorhaltepauschale) und ohne HZV-Grundpauschalen; nicht der Auszahlungsbetrag. Was voraussichtlich dazukommt, steht unter „Zuschläge“.';
    public const KONTAKTE = 'Die Ziffer 0000 wird bei jedem Arztkontakt angesetzt, abgerechnet wird sie in der Regel nur einmal im Quartal. Ihre Anzahl sagt also nicht, wie viele HZV-Patienten da waren; diese Zahl steht nicht in der Datei. Änderungen bei der HZV ordnet Praxisherz deshalb nur gegen die Arztkontakte (0000) desselben Vertrags ein.';

    public static function h(string $s): string { return aw_h($s); }
    public static function a(string $ziel): string { return aw_h(aw_basis() . $ziel); }
    public static function ico(string $n): string { return \PraxisherzModul::symbol($n); }
    public static function datei(string $f): string { return self::a('/assets/' . $f) . '?v=' . \PraxisherzDatei::pruefsumme(dirname(__DIR__) . '/public/assets/' . $f); }
    public static function kopf(): string { return '<link rel="stylesheet" href="' . self::datei('auswertung.css') . '"><script src="' . self::datei('auswertung.js') . '" defer></script>'; }

    public static function titel(string $route): string { return self::TITEL[$route] ?? self::SEITEN[$route][0]; }
    public static function kopfzeile(string $route): string {
        $o = '<header class="seitenkopf"><div><p class="eyebrow">Auswertung</p><h1>' . self::titel($route) . '</h1></div><nav class="start-tools" aria-label="Auswertung">';
        foreach (self::SEITEN as $p => [$t, $s, $recht]) if (self::$r[$recht]) $o .= '<a class="button ' . ($p === $route ? 'primary' : 'secondary') . ' mit-icon" href="' . self::a($p) . '"' . ($p === $route ? ' aria-current="page"' : '') . '>' . self::ico($s) . $t . '</a>';
        return $o . '</nav></header>';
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
            self::$r['einlesen'] ? '<a class="button primary mit-icon" href="' . self::a('/einlesen') . '">' . self::ico('import') . 'Statistik einlesen</a>' : '') . '</section>';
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
    public static function zeile(array $bestand, Vergleich $w, string $route, array $dazu = []): string {
        $q = $w->quartal; $o = '<div class="aw-zeit">' . self::chips($bestand, $q, $route, $dazu) . '<p class="muted">';
        $vq = $w->vorquartale();
        if (count($vq) === 1) $o .= 'verglichen mit ' . Quartal::name($vq[0]) . ($vq[0] === Quartal::minus($q, 1) ? ', weil das Vorjahr fehlt. Manches schwankt mit der Jahreszeit.' : '');
        elseif ($vq) $o .= 'verglichen: ' . implode(', ', array_filter(array_map(static fn(string $b, array $x): string => $x['vor'] === null ? '' : Statistik::BEREICHE[$b] . ' mit ' . Quartal::kurz($x['vor']['quartal']), array_keys($w->bereiche), $w->bereiche)));
        $zeit = max(array_map(static fn(array $x): int => (int)$x['jetzt']['zeit'], $w->bereiche));
        return $o . '</p><p class="muted aw-stand">Eingelesen am ' . Quartal::tag(Quartal::tagVon($zeit)) . '</p></div>' . self::laufend($w);
    }
    /** Deutlicher Satz, wenn das Quartal beim Ausgeben noch lief */
    private static function laufend(Vergleich $w): string {
        $l = array_filter($w->bereiche, static fn(array $x): bool => $x['laufend']);
        if (!$l) return '';
        $nur = count($l) < count($w->bereiche) ? ' (' . implode(', ', array_map(static fn(string $b): string => Statistik::BEREICHE[$b], array_keys($l))) . ')' : '';
        $stand = min(array_map(static fn(array $x): string => (string)$x['jetzt']['stand'], $l)); $zu = Quartal::laufend() !== $w->quartal;
        return '<p class="aw-laufend" role="note">' . self::ico('uhr') . '<span><strong>' . Quartal::name($w->quartal) . $nur . ($zu ? ' ist nicht vollständig, Stand ' : ' läuft noch, Stand ') . Quartal::tag($stand, false) . '</strong> '
            . ($zu ? 'Bitte die Statistik für das ganze Quartal noch einmal einlesen.' : 'Daneben stehen ganze Quartale. „Weniger“ zeigt Praxisherz deshalb nicht.') . '</span></p>';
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
