<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Von der Untersuchung mit einem Klick weiter: „Kontrolltermin geben“ im Kalender und „An die Kasse“ für Selbstzahler. Beides sind gewöhnliche Links in demselben Tab: Der Patient
 * der geöffneten Untersuchung gilt dort schon (data-ph-oeffnet), in der Adresse steht nichts über ihn – nur Wunschzeit und Kennung der Kontrolle bzw. die Leistungen der Kasse.
 * Die Leistungsliste legt die Kasse in den gemeinsamen Ordner (leistungen.json: Bezeichnung, Ziffer, Kennung; docs/MODUL-SCHNITTSTELLE.md).
 */
final class Weiter {
    public static string $austausch = '/var/spool/praxisherz/austausch/kasse_sono';
    /** So viele Leistungen der Kasse je Untersuchungsart */
    public const MAX = 10;
    /** Weiter im Voraus vergibt der Kalender keine Termine: Dann erinnert der Recall. */
    private const TAGE = 380;

    /** Adresse eines Moduls, '' = nicht da oder für diese Person nicht freigegeben. */
    private static function pfad(\PraxisherzModul $k, string $modul): string {
        foreach ((array)($k->menue()['ids'] ?? []) as $href => $id) if ($id === $modul) return rtrim((string)$href, '/');
        return '';
    }

    /** Nur mit Name und Geburtsdatum wird der Patient der Untersuchung zum Patienten des Tabs; sonst träfe es dort jemand anderen. */
    private static function patient(array $s): bool { return $s['nachname'] !== '' && $s['geburtsdatum'] !== '' && $s['quelle'] !== 'import'; }

    /** Knopf an der abgeschlossenen Untersuchung mit vereinbarter Kontrolle. '' = kein Kalender, keine Kontrolle, zu weit weg. */
    public static function termin(\PraxisherzModul $k, array $s): string {
        $r = self::patient($s) ? Recall::vereinbart($s) : null;
        $p = $r ? self::pfad($k, 'kalender') : '';
        if ($p === '' || $r['termin'] > date('Y-m-d', time() + self::TAGE * 86400)) return '';
        $adresse = $p . '/vergeben?' . http_build_query(['recall' => 'sono:' . $r['kennung'], 'fuer' => 'sono-' . $s['art']] + ($r['termin'] > date('Y-m-d') ? ['wunsch' => $r['termin']] : []));
        return '<a class="button secondary mit-icon" href="' . sono_h($adresse) . '" title="Termin um den ' . Studien::datumText($r['termin']) . ' im Kalender vergeben. Danach ist die Erinnerung erledigt.">' . Ansicht::ico('kalender') . 'Kontrolltermin geben</a>';
    }

    // ---- Kasse ----------------------------------------------------------------------------------------------------

    /** Leistungsliste der Kasse; leer, wenn die Kasse fehlt. @return array<string, string> Kennung => Bezeichnung mit Ziffer */
    public static function liste(): array {
        $datei = self::$austausch . '/leistungen.json';
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 2000000) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        $o = [];
        foreach (is_array($d) && ($d['format'] ?? null) === 1 && is_array($d['leistungen'] ?? null) ? $d['leistungen'] : [] as $l) {
            if (!is_string($l['id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $l['id']) || !is_string($l['name'] ?? null) || trim($l['name']) === '') continue;
            $o[$l['id']] = mb_substr(trim($l['name']), 0, 160) . (is_string($l['code'] ?? null) && $l['code'] !== '' ? ' (GOÄ ' . mb_substr($l['code'], 0, 20) . ')' : '');
        }
        return $o;
    }

    /** Auswahl aus dem Formular bzw. aus der Vorlage. @return list<string> */
    public static function pruefen(mixed $l): array {
        return array_slice(array_values(array_unique(array_filter(is_array($l) ? $l : [], static fn($x): bool => is_string($x) && preg_match('/^[a-f0-9]{32}$/D', $x) === 1))), 0, self::MAX);
    }

    /** „An die Kasse“: die hinterlegten Leistungen dieser Untersuchungsart sind dort schon angehakt. '' = keine hinterlegt oder keine Kasse. */
    public static function kasse(\PraxisherzModul $k, array $s): string {
        $ids = self::patient($s) ? Bausteine::vorlage($s['art'])['selbst'] : [];
        $p = $ids ? self::pfad($k, 'kasse') : '';
        $da = $p !== '' ? array_intersect_key(self::liste(), array_flip($ids)) : [];
        if (!$da) return '';
        return '<a class="button secondary mit-icon" href="' . sono_h($p . '/?leistung=' . implode(',', array_keys($da))) . '" title="' . sono_h('Selbstzahler: ' . implode(', ', $da) . ' in der Kasse schon angehakt') . '">' . Ansicht::ico('karte') . 'An die Kasse</a>';
    }

    /** Beide Knöpfe an der abgeschlossenen Untersuchung. */
    public static function knoepfe(\PraxisherzModul $k, array $s): string { $o = self::termin($k, $s) . self::kasse($k, $s); return $o === '' ? '' : '<div class="so-weiter">' . $o . '</div>'; }

    /** Auswahl auf der Seite „Bausteine“. */
    public static function auswahl(array $gewaehlt): string {
        $liste = self::liste();
        if (!$liste) return '';
        $o = '<fieldset class="so-wahl so-selbst"><legend>Leistungen der Kasse für Selbstzahler</legend><input type="hidden" name="selbst_da" value="1"><div class="so-haken">';
        // Gewähltes zuerst: Eine lange Liste muss niemand danach durchsehen
        foreach (array_intersect_key($liste, array_flip($gewaehlt)) + $liste as $id => $name) $o .= '<label class="check"><input type="checkbox" name="selbst[]" value="' . $id . '"' . (in_array($id, $gewaehlt, true) ? ' checked' : '') . '> ' . sono_h($name) . '</label>';
        return $o . '</div><p class="hinweis">Am Befund steht dann „An die Kasse“. Mit einem Klick ist dort alles Angehakte schon gewählt. Preise und neue Leistungen: Kasse → „Leistungen verwalten“.</p></fieldset>';
    }
}
