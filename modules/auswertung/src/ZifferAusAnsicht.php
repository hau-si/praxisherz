<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Schalter und Liste zu „In unserer Praxis nicht benutzt“ (ZifferAus): am Vorschlag, an der Ziffer und in den Einstellungen. Überall dieselben zwei Aktionen, Recht „patienten“. */
final class ZifferAusAnsicht extends PatientenAnsicht {
    public const TITEL = 'In unserer Praxis nicht benutzt';
    /** Mehr Ziffern stehen im Menü einer Frage nicht zur Wahl; die übrigen lassen sich an der Ziffer selbst ausschalten */
    private const MENUE = 6;
    /** Was zur Ansicht gehört, aus der jemand schaltet; für den Weg zurück */
    private const WEG = ['q', 'b', 'p', 'art', 'wo', 'r', 'l', 'g', 'ot', 'sort', 'aus', 'v', 'z', 'a', 'arzt', 'nutzer', 'ansicht'];

    /** @param list<array{0:string, 1:string, 2:string}> $l */
    public static function text(array $l): string { return implode(',', array_map(static fn(array $x): string => implode('|', $x), $l)); }
    /** @param list<array{0:string, 1:string, 2:string}> $l „KV, HZV AOK“ */
    private static function orte(array $l): string { return implode(', ', array_unique(array_map(static fn(array $x): string => ZifferAus::ort($x[0], $x[1]), $l))); }
    /** @return list<array{0:string, 1:string, 2:string}> */
    private static function gleiche(string $b, string $v, string $z): array { static $m = []; return $m[Speicher::$data . "|$b|$v|$z"] ??= ZifferAus::gleiche($b, $v, $z); }

    /** Knöpfe im Menü einer Frage; '' = sie nennt keine Ziffer, die sich ausschalten ließe. @param array<string,mixed> $h @param array<string,mixed> $felder */
    public static function menue(array $h, array $felder): string {
        $alle = array_map('strval', $h['ziffern'] ?: Patientenhinweise::NACH[$h['kennung']] ?? []); if (!isset($h['platz']) || !$alle) return '';
        [$b, $v] = $h['platz']; $l = array_values(array_filter($alle, static fn(string $z): bool => preg_match('/^\d{5}[A-Z]$/D', $z) !== 1 || !in_array(substr($z, 0, 5), $alle, true))); $k = '';
        foreach (array_slice($l, 0, self::MENUE) as $z) {
            $dort = [[$b, $v, $z]]; $k .= '<button class="secondary aw-zaus" name="ziffern" value="' . self::h(self::text($dort)) . '">Ziffer ' . self::h($z) . ' bei uns nicht benutzt<small>' . self::h(self::orte($dort)) . '</small></button>';
            if ($auch = self::gleiche($b, $v, $z)) $k .= '<button class="secondary aw-zaus" name="ziffern" value="' . self::h(self::text($beide = [...$dort, ...$auch])) . '">Ziffer ' . self::h($z) . ' überall nicht benutzt<small>' . self::h(self::orte($beide)) . '</small></button>';
        }
        return self::form('ziffer-aus', ['von' => 'patient'] + array_diff_key($felder, ['regel' => 1]), $k, 'aw-zmenue');
    }

    /** Schalter in der Karte einer Ziffer */
    public static function schalter(string $b, string $v, string $z, array $weg): string {
        if (!self::$patienten) return '';
        $aus = ZifferAus::alle(); $ist = ZifferAus::ist($aus, $b, $v, $z); $genau = isset($aus[ZifferAus::schluessel($b, $v, $z)]);
        if (!$ist && !isset(ZifferAus::gefragt()[ZifferAus::schluessel($b, $v, $z)])) return '<p class="muted aw-zschalt">Zu dieser Ziffer macht Praxisherz keine Vorschläge.</p>';
        if ($ist && !$genau) return '<p class="aw-zschalt">Keine Vorschläge: ' . ($b === 'hzv' ? self::h($z) . ' gibt es nur zusammen mit der 01732, und die' : self::h(substr($z, 0, 5))) . ' ist bei Ihnen nicht benutzt.</p>';
        $felder = ['von' => 'ziffer'] + $weg; $dort = [[$b, $v, $z]]; $ort = self::orte($dort);
        $o = '<div class="aw-zschalt" data-meldung-hier><div>' . self::form($ist ? 'ziffer-an' : 'ziffer-aus', $felder + ['ziffern' => self::text($dort)], '<button class="schalter' . ($ist ? '' : ' an') . '" role="switch" aria-checked="' . ($ist ? 'false' : 'true') . '" aria-label="Vorschläge zu ' . self::h("$z, $ort") . '" title="' . ($ist ? 'Wieder vorschlagen' : 'Bei uns nicht benutzt') . '"></button>', 'aw-schalt', ' data-nicht-merken')
            . '<span><strong>Vorschläge zu dieser Ziffer</strong><small class="muted">' . self::h($ort) . ($ist ? ': ausgeschaltet, bei Ihnen nicht benutzt' : '') . '</small></span></div>';
        // „überall“ nur mit den Orten, an denen sich dadurch etwas ändert
        $auch = array_values(array_filter(self::gleiche($b, $v, $z), static fn(array $x): bool => isset($aus[ZifferAus::schluessel(...$x)]) === $ist));
        if ($auch) $o .= self::form($ist ? 'ziffer-an' : 'ziffer-aus', $felder + ['ziffern' => self::text([...$dort, ...$auch])], '<button class="secondary">' . ($ist ? 'Überall wieder einschalten' : 'Überall ausschalten') . '<small>' . self::h(self::orte([...$dort, ...$auch])) . '</small></button>', 'aw-zueberall');
        return $o . '</div>';
    }
    /** Die Liste zum Wiedereinschalten. @param string $von einst | regeln */
    public static function liste(string $von, string $q = ''): string {
        $l = ZifferAus::alle(); $o = '<p class="muted">Nach diesen Ziffern fragt Praxisherz nicht mehr. Was abgerechnet ist, wird weiter geprüft und gezählt.</p>' . self::waehlen($von, $q, $l);
        if (!$l) return $o . '<p class="leerstand">Noch nichts ausgeschaltet. Das geht hier und am Vorschlag selbst.</p>';
        $g = new Gruppen(); $oft = ZifferAus::abgerechnet(); $o .= count($l) > 5 ? '<p><input type="search" data-aw-aussuche placeholder="Ziffer oder Leistung suchen" aria-label="Ziffer oder Leistung suchen" autocomplete="off" hidden></p>' : ''; $o .= '<ul class="aw-erledigt aw-zliste">';
        uksort($l, static fn(string $a, string $b): int => [explode('|', $a)[0] === 'ebm' ? 0 : 1, $a] <=> [explode('|', $b)[0] === 'ebm' ? 0 : 1, $b]);
        foreach ($l as $k => $x) {
            [$b, $v] = explode('|', (string)$k); $name = self::leistung($g, $b, $v, $x['z']); $ort = ZifferAus::ort($b, $v);
            $o .= '<li data-meldung-hier data-suche="' . self::h(mb_strtolower($x['z'] . ' ' . $name . ' ' . $ort)) . '"><span><span class="aw-z">' . self::h($x['z']) . '</span> ' . self::h($name !== '' ? $name . ' · ' . $ort : $ort) . '<small>' . ($x['wer'] !== '' ? self::h($x['wer']) . ', ' . \PraxisherzModul::wann($x['zeit'], true, Quartal::jetzt()) : 'früher unter „Machen wir nicht“')
                . (isset($oft[$k]) ? ' · wurde im ' . Quartal::name($oft[$k][0]) . ' ' . Zahl::tausend($oft[$k][1]) . '-mal abgerechnet' : '') . '</small></span>'
                . self::form('ziffer-an', ['von' => $von, 'q' => $q, 'ziffern' => self::text([[$b, $v, $x['z']]])], '<button class="schalter" role="switch" aria-checked="false" title="Wieder vorschlagen" aria-label="Vorschläge zu ' . self::h($x['z'] . ', ' . $ort) . '"></button>', 'aw-schalt', ' data-nicht-merken') . '</li>';
        }
        return $o . '</ul><p class="muted" data-aw-auskeine hidden>Nichts gefunden.</p>';
    }
    /** Eine Ziffer ausschalten, ohne dass gerade jemand danach gefragt wird: alle, zu denen es Vorschläge gibt. @param array<string,mixed> $aus */
    private static function waehlen(string $von, string $q, array $aus): string {
        $g = new Gruppen(); $l = array_filter(ZifferAus::gefragt(), static fn(array $x): bool => !ZifferAus::ist($aus, ...$x)); if (!$l) return '';
        usort($l, static fn(array $a, array $b): int => [ltrim($a[2], '0'), $a[0], $a[1]] <=> [ltrim($b[2], '0'), $b[0], $b[1]]); $o = '<option value="">Bitte wählen</option>';
        foreach ($l as $x) $o .= '<option value="' . self::h(self::text([$x])) . '">' . self::h($x[2] . ' · ' . ZifferAus::ort($x[0], $x[1]) . (($n = self::leistung($g, ...$x)) !== '' ? ' · ' . $n : '')) . '</option>';
        return self::form('ziffer-aus', ['von' => $von, 'q' => $q], '<label>Ziffer ausschalten<select name="ziffern" required>' . $o . '</select></label><button class="secondary">Ausschalten</button>', 'aw-zwahl', ' data-meldung-hier data-nicht-merken');
    }
    private static function leistung(Gruppen $g, string $b, string $v, string $z): string {
        static $neu = []; $n = $g->name($b, $v, $z, ''); if (!in_array($n, [$z, 'Ziffer ' . $z], true)) return $n;
        return ($neu[Speicher::$data] ??= self::namenNeu())[ZifferAus::schluessel($b, '', $z)] ?? '';
    }
    /** Namen aus „noch nie abgerechnet“ für Ziffern, die nicht im Verzeichnis stehen. @return array<string,string> */
    private static function namenNeu(): array {
        $l = []; foreach (Patienten::paket()['neu'] ?? [] as $x) foreach ($x['ziffern'] as $z) $l[ZifferAus::schluessel(['ebm' => 'ebm', 'hzv' => 'hzv', 'privat' => 'goae'][$x['versorgung']], '', (string)$z)] ??= $x['name'];
        return $l;
    }
    public static function stand(): string { return ($n = count(ZifferAus::alle())) === 0 ? 'keine' : $n . ($n === 1 ? ' Ziffer' : ' Ziffern'); }

    // ---- Aktion und Meldung
    /** Seite, auf der geschaltet wurde. @param array<string,string> $in */
    public static function heim(array $in): string {
        $q = Quartal::gueltig($in['q'] ?? null) ? $in['q'] : ''; $f = array_filter(array_intersect_key($in, ['b' => 1, 'v' => 1, 'z' => 1, 'a' => 1, 'arzt' => 1, 'nutzer' => 1, 'ansicht' => 1]), static fn(string $x): bool => $x !== '' && strlen($x) <= 80);
        return match ($in['von'] ?? '') { 'patient' => self::zurueck($in), 'ziffer' => '/ziffern?' . http_build_query(array_filter(['q' => $q]) + $f) . '#verlauf', 'einst' => '/einstellungen#ziffern-aus', 'regeln' => '/patienten/uebersicht' . ($q !== '' ? '?q=' . $q : '') . '#ziffern-aus', default => '/patienten/uebersicht' . ($q !== '' ? '?q=' . $q : '') . '#nochnie' };
    }
    /** @param list<array{0:string, 1:string, 2:string}> $l */
    public static function meldung(array $l, bool $an): string {
        $z = array_values(array_unique(array_column($l, 2))); $n = count($z); if ($n === 0) return $an ? 'Ist schon wieder eingeschaltet.' : 'Ist schon ausgeschaltet.';
        $was = $n === 1 ? 'Ziffer ' . $z[0] : ($n <= 3 ? 'Ziffern ' . implode(', ', $z) : $n . ' Ziffern'); $wo = count($o = array_unique(array_map(static fn(array $x): string => ZifferAus::ort($x[0], $x[1]), $l))) <= 3 ? ' (' . implode(', ', $o) . ')' : '';
        return $was . $wo . ': ' . ($an ? 'Vorschläge wieder eingeschaltet.' : 'keine Vorschläge mehr.');
    }
    /** Für „Rückgängig“: was geschaltet wurde und wo; geht unterschrieben mit der Meldung in die Adresse. Nur Ziffern und die Kennung, die dort ohnehin steht. */
    public static function merkzettel(array $l, array $in, bool $an = false): string { return (string)json_encode(['z' => self::text($l)] + ($an ? ['an' => 1] : []) + ['w' => array_filter(['von' => $in['von'] ?? ''] + array_intersect_key($in, array_flip(self::WEG)), static fn(string $x): bool => $x !== '' && strlen($x) <= 80)]); }
    /** Formular neben der Seite; der Knopf in der Meldung gehört über form= dazu. @return array{0:string, 1:string} Knopf, Formular */
    public static function rueckgaengig(string $zettel): array {
        $x = json_decode($zettel, true); if (!is_array($x) || !is_string($x['z'] ?? null) || $x['z'] === '' || !is_array($x['w'] ?? null)) return ['', ''];
        return [' <button class="secondary small aw-rueck" form="aw-rueck">Rückgängig</button>', self::form(isset($x['an']) ? 'ziffer-aus' : 'ziffer-an', ['ziffern' => $x['z']] + array_filter($x['w'], 'is_string'), '', '', ' id="aw-rueck" data-nicht-merken')];
    }
}
