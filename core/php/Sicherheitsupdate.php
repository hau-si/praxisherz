<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Wartende Sicherheitsupdates von Praxisherz (Basis und Module). Gekennzeichnet wird im unterschriebenen Manifest; geprüft und eingespielt wird im
 * root-Dienst (core/lib/praxisherz/update.py, module.py). Hier wird nur dessen Stand gelesen. Texte immer neutral, nie mit Einzelheiten einer Lücke.
 */
final class Sicherheitsupdate {
    /** Spielt Praxisherz es selbst ein, meldet die Startseite es allen anderen erst, wenn es so lange wartet (gleich WARTEN_MELDEN in update.py). */
    public const WARTET_AB = 6 * 3600;
    private const GESCHEITERT = 'Von selbst ließ es sich nicht einspielen.';

    public function __construct(private readonly ?Updates $updates, private readonly ?ModuleAdmin $module = null) {}

    /** @return list<array{name:string,version:string,grund:string,wartet:bool,link:string}> */
    public function offen(): array {
        $out = [];
        $u = $this->updates?->status();
        if ($u && $u['sicherheit']) {
            $s = $u['sicherheit'];
            $out[] = self::eintrag('Praxisherz', $s['version'], $s['signed'], $s['hand'], $u['sicherheit_auto'], $s['zurueck'] ? 'Von dieser Version wurde zurückgewechselt. Praxisherz spielt sie nicht noch einmal von selbst ein.' : ($s['gescheitert'] ? self::GESCHEITERT : ''), $s['seit'], '/verwaltung/updates');
        }
        $m = $this->module?->status();
        foreach ($m['installed'] ?? [] as $x) if ($s = $x['update']['sicher'] ?? null)
            $out[] = self::eintrag('Modul ' . $x['name'], $s['version'], $s['signed'], $s['hand'], $u === null || $u['sicherheit_auto'],
                ($m['versuche'][$x['id'] . ' ' . $s['version']] ?? 0) >= 3 ? self::GESCHEITERT : '', $m['seit'][$x['id']] ?? 0, '/verwaltung/module');
        return $out;
    }

    private static function eintrag(string $name, string $version, bool $signiert, bool $hand, bool $auto, string $gescheitert, int $seit, string $link): array {
        $grund = !$signiert ? 'Praxisherz kann dieses Update nicht selbst prüfen. Bitte von Hand einspielen.' : ($hand ? 'Dabei ist ein Schritt von Hand nötig; er steht in den Versionshinweisen.'
            : (!$auto ? 'Das Einspielen von selbst ist ausgeschaltet.' : $gescheitert));
        return ['name' => $name, 'version' => $version, 'grund' => $grund !== '' ? $grund : 'Praxisherz spielt es von selbst ein, sobald gerade niemand telefoniert oder kassiert.',
            'wartet' => $grund !== '' || ($seit > 0 && time() - $seit >= self::WARTET_AB), 'link' => $link];
    }

    /** Rote Karte ganz oben auf der Startseite: Admins sehen jedes Sicherheitsupdate mit Knopf, alle anderen nur einen Satz und nur, wenn es auf jemanden wartet. */
    public function karte(bool $admin): string {
        try { $offen = $this->offen(); } catch (\Throwable) { return ''; }
        if (!$offen) return '';
        if (!$admin) return array_filter($offen, static fn(array $o): bool => $o['wartet'])
            ? '<section class="card su-karte" id="sicherheitsupdate"><p>' . V::icon('warnung') . 'Für Praxisherz wartet ein Sicherheitsupdate. Bitte Admin Bescheid geben.</p></section>' : '';
        $zeilen = '';
        foreach ($offen as $o) $zeilen .= '<div class="offen-zeile"><span class="todo-dot" aria-hidden="true"></span><span><strong>' . V::h($o['name'] . ' ' . $o['version']) . '</strong><small>' . V::h($o['grund'])
            . '</small></span><span class="offen-knoepfe"><a class="button ' . ($o['wartet'] ? 'primary' : 'secondary') . ' small" href="' . $o['link'] . '">' . ($o['wartet'] ? 'Jetzt einspielen' : 'Ansehen') . '</a></span></div>';
        return '<section class="card su-karte" id="sicherheitsupdate"><h2>' . V::icon('warnung') . (count($offen) === 1 ? 'Sicherheitsupdate' : count($offen) . ' Sicherheitsupdates') . '</h2>' . $zeilen . '</section>';
    }
}
