<?php
declare(strict_types=1);
namespace KienzleKasse;

/** Gemeinsamer Seitenkopf aller Kasse-Seiten: Knöpfe mit denselben Symbolen wie im Modul Signatur. */
final class Kopf {
    /** Gemeinsame Symbole der Basis (KienzleModul::symbol, core_api 3): eigener Name → Name in der gemeinsamen Tabelle. */
    public static function symbol(string $name, string $klasse = 'ico'): string {
        if (!class_exists('KienzleModul', false)) Suite::modul();
        return \KienzleModul::symbol(['vorgaenge' => 'liste', 'igel' => 'etikett'][$name] ?? $name, $klasse);
    }
    /** @param string $aktiv start|vorgaenge|igel|einstellungen; $extra: Zeug vor den Knöpfen (z. B. Tageswerte) */
    public static function knoepfe(string $aktiv, string $base, bool $igel, bool $einstellungen, string $extra = ''): string {
        $ziele = ['start' => ['', 'Start'], 'vorgaenge' => ['vorgaenge', 'Vorgänge']];
        if ($igel) $ziele['igel'] = ['igel', 'IGeL'];
        if ($einstellungen) $ziele['einstellungen'] = ['einstellungen', 'Einstellungen'];
        $o = '<span class="start-tools">' . $extra;
        foreach ($ziele as $id => [$pfad, $text]) {
            $aktuell = $id === $aktiv;
            $o .= '<a class="button ' . ($aktuell ? 'primary' : 'secondary') . ' mit-icon" href="' . $base . $pfad . '"' . ($aktuell ? ' aria-current="page"' : '') . '>' . self::symbol($id) . $text
                . ($id === 'einstellungen' ? '<span id="setup-count" class="zaehler" hidden></span>' : '') . '</a>';
        }
        return $o . '</span>';
    }
}
