<?php
declare(strict_types=1);
/**
 * Die sechs Fälle je Löschstelle (AGENTS.md: im Zweifel nichts löschen), für modules/<id>/tests/fristen.php:
 *   fristen_faelle($k->fristen(), 'kalender', 'termine', $jetzt, ['neu' => fn(int $zeit) => …, 'zahl' => fn(): int => …, 'leeren' => fn() => …, 'loeschen' => fn() => …, 'alt' => fn(?int $wert) => …]);
 * neu legt einen Eintrag an, der seit $zeit zur Frist zählt; alt speichert den früheren Wert des Moduls (null = wieder entfernen) und fehlt, wenn es keinen gab.
 * $knapp = Spielraum in Sekunden um die Grenze (Spalten mit Tagen brauchen zwei Tage).
 */
require_once __DIR__ . '/fristen_attrappe.php';

function fristen_faelle(PraxisherzFristen $f, string $modul, string $name, int $jetzt, array $tun, int $knapp = 172800, int $frueher = 0): void {
    $r = $f->regel($name); $kennung = $modul . '.' . $name; $v = (int)$r['vorgabe'];
    $fall = static function (string $was, array|string|null $datei, bool $ruht, array $eintraege, int $bleiben) use ($tun, $kennung): void {
        ($tun['leeren'])();
        foreach ($eintraege as $zeit) ($tun['neu'])($zeit);
        if (($tun['zahl'])() !== count($eintraege)) throw new LogicException("$kennung, $was: Vorbereitung ergibt " . ($tun['zahl'])());
        fristen_attrappe($datei, $ruht);
        ($tun['loeschen'])();
        if (($n = ($tun['zahl'])()) !== $bleiben) throw new LogicException("$kennung, $was: $n statt $bleiben übrig");
    };
    /** Ein Eintrag kurz vor und einer kurz hinter der Grenze von $n Einheiten */
    $um = static function (int $n) use ($r, $jetzt, $knapp): array {
        $g = PraxisherzFristen::zurueck($n, $r['einheit'], $jetzt);
        return [$g - $knapp, min($jetzt, $g + $knapp)];
    };
    $uralt = $jetzt - 9000 * 86400;
    $v ? $fall('kein Wert der Basis', [], false, $um($v), 1) : $fall('ab Werk unbegrenzt', [], false, [$uralt, $jetzt], 2);
    $kurz = (int)$r['min']; $lang = max($v, $kurz) * 3;
    $fall('kürzer', [$kennung => $kurz], false, $um($kurz), 1);
    $fall('länger', [$kennung => $lang], false, $um($lang), 1);
    if ($v) $fall('länger lässt stehen, was nach der Vorgabe wegfiele', [$kennung => $lang], false, $um($v), 2);
    $fall('unter dem kleinsten Wert', [$kennung => 1], false, $um($kurz), 1);
    foreach (['unbegrenzt' => [[$kennung => 0], false], 'Datei fehlt' => [null, false], 'Datei kaputt' => ['{"fristen":', false], 'Eintrag kaputt' => [[$kennung => ['wert' => '7', 'ab' => 0, 'vorher' => null]], false], 'ruht' => [[], true],
        'ruht mit Wert' => [[$kennung => $kurz], true], 'Kürzen gilt erst später' => [[$kennung => ['wert' => $kurz, 'ab' => max($jetzt, time()) + 86400, 'vorher' => 0]], false]] as $was => [$datei, $ruht]) $fall($was, $datei, $ruht, [$uralt, $jetzt], 2);
    if (isset($tun['alt'])) {
        ($tun['alt'])($frueher);
        $fall('alter Modulwert gilt weiter', [], false, $um($frueher), 1);
        $fall('Wert der Basis geht vor', [$kennung => 3 * $lang], false, $um(3 * $lang), 1);
        ($tun['alt'])(null);
    }
    ($tun['leeren'])(); fristen_attrappe();
}
