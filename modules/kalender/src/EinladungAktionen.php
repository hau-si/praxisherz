<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/** Knöpfe zu einer Einladung (Einladung): Voruntersuchung davor vergeben, verlegen oder nicht nötig; Fragebogen da, Termin fehlt. Form und Regeln: Aktionen::EIGENE. */
final class EinladungAktionen {
    /** Aktion → nötiges Recht */
    public const RECHTE = ['davor-vergeben' => 'kalender', 'davor-verlegen' => 'kalender', 'davor-ohne' => 'kalender', 'einladung-termin' => 'kalender', 'einladung-erledigt' => 'kalender'];
    public const RUECK = [];

    /** @param array<string,mixed> $in @return array{0:string, 1:string} Meldung, Ziel innerhalb des Moduls */
    public static function tun(\PraxisherzModul $k, array $in, string $login, string $wer): array {
        $id = is_scalar($in['id'] ?? null) && ctype_digit((string)$in['id']) ? (int)$in['id'] : 0;
        $kennung = is_string($in['kennung'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $in['kennung']) ? $in['kennung'] : '';
        $heim = '/?tag=' . (Zeit::tag($in['von_tag'] ?? null) ?? Zeit::heute());
        switch ($in['aktion'] ?? '') {
            case 'davor-vergeben':                                                                   // die beste Zeit steht dann schon da, der Patient auch; vergeben wird erst dort
                $t = Termine::eins($k, $id);
                $d = $t ? Einladung::fehltDavor($t) : null;
                if (!$t || !$d) return ['Das ist schon erledigt.', $heim . '&id=' . $id];
                $z = Mehrere::vorschlagDavor($k, $d['art'], $t['tag'], $d['von'], $d['bis']);
                return ['', '/vergeben?art=' . $d['art'] . ($z ? '&beginn=' . $z['beginn'] : '') . '&vorgang=' . Einladung::merken($k, $t['patient'], $login)];
            case 'davor-verlegen':
                $d = Mehrere::davor($id); $t = Termine::eins($k, $id);
                if (!$d || !$t || !in_array($d['stand'], ['gebucht', 'vorgemerkt'], true)) return ['Das ist schon erledigt.', $heim . '&id=' . $id];
                $z = Mehrere::vorschlagDavor($k, (string)(Speicher::zeile('SELECT terminart FROM termine WHERE id = ?', [$d['id']])['terminart'] ?? ''), $t['tag'], $d['von'], $d['bis'], $d['id']);
                return ['', '/verlegen?id=' . $d['id'] . ($z ? '&beginn=' . $z['beginn'] : '')];
            case 'davor-ohne': Einladung::ohneDavor($id); return ['Gespeichert.', $heim . '&id=' . $id];
            case 'einladung-termin': return ['', Einladung::termin($k, $kennung, $login)];
            case 'einladung-erledigt': Einladung::wegraeumen($kennung); return ['Erledigt.', $heim];
        }
        throw new \InvalidArgumentException('Unbekannte Aktion.');
    }

    /** Wohin nach einem Fehler, '' = Tagesliste */
    public static function zurueck(array $in, \Throwable $e): string { return ''; }
    public static function rueckgaengig(\PraxisherzModul $k, string $aktion, string $daten, string $wer): string { throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.'); }

    /** Nach „Termin vergeben“: Arzttermin und Voruntersuchung gehören zusammen, egal welcher zuerst vergeben wurde. @return string Zusatz zur Meldung, '' = nichts */
    public static function nachVergeben(\PraxisherzModul $k, array $in, int $termin, string $wer): string {
        Einladung::zusammen($k, $termin, $wer);
        $t = Termine::eins($k, $termin);
        return trim(Einladung::spaeter($termin) . ($t && ($d = Einladung::fehltDavor($t)) ? ' Es fehlt noch: ' . $d['name'] . '.' : ''));
    }

    /** @return string Zusatz zur Meldung, '' = nichts */
    public static function nachAbsagen(\PraxisherzModul $k, array $in, int $termin, string $wer): string { return ''; }
}
