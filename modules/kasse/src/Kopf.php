<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/** Gemeinsamer Seitenkopf aller Kasse-Seiten: Knöpfe mit denselben Symbolen wie im Modul Signatur. */
final class Kopf {
    /** Gemeinsame Symbole der Basis (PraxisherzModul::symbol, core_api 3): eigener Name → Name in der gemeinsamen Tabelle. */
    public static function symbol(string $name, string $klasse = 'ico'): string {
        if (!class_exists('PraxisherzModul', false)) Suite::modul();
        return \PraxisherzModul::symbol(['vorgaenge' => 'liste', 'igel' => 'etikett'][$name] ?? $name, $klasse);
    }
    /** „?“-Knopf mit Erklärung zum Aufklappen (PraxisherzModul::hilfe): lange graue Erklärtexte gehören dahinter. */
    public static function hilfe(string $text): string {
        if (!class_exists('PraxisherzModul', false)) Suite::modul();
        return \PraxisherzModul::hilfe($text);
    }
    /** @param string $aktiv start|vorgaenge|igel|einstellungen; $extra: Zeug vor den Knöpfen (z. B. Tageswerte) */
    public static function knoepfe(string $aktiv, string $base, bool $igel, bool $einstellungen, string $extra = ''): string {
        $ziele = ['start' => ['', 'Start'], 'vorgaenge' => ['vorgaenge', 'Vorgänge']];
        if ($igel) $ziele['igel'] = ['igel', 'IGeL'];
        if ($einstellungen) $ziele['einstellungen'] = ['einstellungen', 'Einstellungen'];
        $o = '<nav class="start-tools" aria-label="Kasse">' . $extra;
        foreach ($ziele as $id => [$pfad, $text]) {
            $aktuell = $id === $aktiv;
            $o .= '<a class="button ' . ($aktuell ? 'primary' : 'secondary') . ' mit-icon" href="' . $base . $pfad . '"' . ($aktuell ? ' aria-current="page"' : '') . '>' . self::symbol($id) . $text
                . ($id === 'einstellungen' ? '<span id="setup-count" class="zaehler" hidden></span>' : '') . '</a>';
        }
        return $o . '</nav>';
    }
}
