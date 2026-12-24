<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Sind wir an einem Tag unterbesetzt, und was heißt das für eine Terminart? Von Hand am Tag eingestellt (tage.besetzung) geht vor, sonst gilt, was das Modul Personal meldet.
 * Unterbesetzung ist nur ein Abzug: alle Zeiten bleiben, nur jede zweite oder keine (terminarten.knapp_art, knapp_wert). Vergebene Termine bleiben immer.
 */
final class Besetzung {
    /** Bleiben so viele von hundert Zeiten: Wert → Wortlaut in den Einstellungen */
    public const WAHL = [100 => 'alle Zeiten bleiben', 50 => 'nur jede zweite Zeit', 0 => 'keine'];
    /** Austauschordner mit dem Modul Personal (besetzung.json) */
    public static string $ordner = '/var/spool/praxisherz/austausch/kalender_personal';

    /**
     * Meldung des Moduls Personal; null = nichts gemeldet. Noch nicht angeschlossen: Der Austauschordner kommt mit [[exchange]] module = "personal" in module.toml.
     * @return array{mindest:bool, knapp:list<string>, weg:array<string, array<string,string>>}|null
     */
    public static function lesen(): ?array { return null; }

    /** Fehlt diese Person an dem Tag? $login = Anmeldename. @return string '' | ganz | vm | nm */
    public static function weg(string $login, string $tag): string { return $login !== '' ? self::lesen()['weg'][$login][$tag] ?? '' : ''; }

    /** @return array{knapp:bool, quelle:string, wer:string} quelle = '' (nichts eingestellt) | hand | personal */
    public static function knapp(string $tag): array {
        $z = Speicher::zeile("SELECT besetzung, besetzung_wer FROM tage WHERE tag = ? AND besetzung <> ''", [$tag]);
        if ($z) return ['knapp' => $z['besetzung'] === 'knapp', 'quelle' => 'hand', 'wer' => (string)$z['besetzung_wer']];
        return in_array($tag, self::lesen()['knapp'] ?? [], true) ? ['knapp' => true, 'quelle' => 'personal', 'wer' => ''] : ['knapp' => false, 'quelle' => '', 'wer' => ''];
    }

    /** Von Hand: knapp, normal (trotz Meldung alle Zeiten) oder '' = wieder von selbst */
    public static function setzen(string $tag, string $wie, string $wer): void {
        if (!in_array($wie, ['', 'knapp', 'normal'], true)) throw new \InvalidArgumentException('Unbekannte Angabe.');
        if ($tag < Zeit::heute()) throw new \InvalidArgumentException('Dieser Tag ist schon vorbei.');
        Speicher::tun('INSERT INTO tage(tag, besetzung, besetzung_wer) VALUES(?, ?, ?) ON CONFLICT(tag) DO UPDATE SET besetzung = excluded.besetzung, besetzung_wer = excluded.besetzung_wer', [$tag, $wie, $wie === '' ? '' : mb_substr($wer, 0, 120)]);
    }

    /** Was bleibt dieser Terminart, wenn wir unterbesetzt sind? 100 | 50 | 0 */
    public static function wert(array $art): int { return ($art['knapp_art'] ?? '') === 'anteil' && in_array((int)$art['knapp_wert'], [50, 0], true) ? (int)$art['knapp_wert'] : 100; }

    public static function speichern(string $art, mixed $wert): void {
        if (!is_scalar($wert) || !ctype_digit((string)$wert) || !isset(self::WAHL[(int)$wert])) throw new \InvalidArgumentException('Bitte wählen, welche Zeiten bleiben.');
        if (!Speicher::tun('UPDATE terminarten SET knapp_art = ?, knapp_wert = CAST(? AS INTEGER) WHERE kennung = ?', [(int)$wert === 100 ? '' : 'anteil', (int)$wert, $art])) throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
    }

    /** Was bleibt an diesem Tag? 100 = alles. An einem Tag mit eigenen Zeiten immer alles: Von Hand gewinnt. $regel = Zeitplan::fuer()['regel'] */
    public static function bleibt(array $art, string $tag, string $regel): int { return ($w = self::wert($art)) === 100 || $regel === 'tag' || !self::knapp($tag)['knapp'] ? 100 : $w; }

    /** Fällt diese Zeit weg? Bei „jede zweite“ bleiben die erste, dritte, fünfte … des Zeitraums, jeden Tag dieselben. $bleibt = bleibt(), $von = Beginn des Zeitraums, $m = Beginn der Zeit */
    public static function gestrichen(array $art, int $bleibt, int $von, int $m): bool { return $bleibt === 0 || ($bleibt === 50 && intdiv($m - $von, Frei::schritt($art)) % 2 === 1); }

    /** Hat irgendeine Terminart dafür etwas eingestellt? Sonst gibt es am Tag keinen Knopf. */
    public static function wirkt(): bool { return (bool)array_filter(Terminarten::liste(), static fn(array $a): bool => self::wert($a) < 100); }

    /** Für den Prüfwert der Tagesliste */
    public static function stand(): string { return implode(',', array_map(static fn(array $z): string => $z['tag'] . $z['besetzung'], Speicher::zeilen("SELECT tag, besetzung FROM tage WHERE besetzung <> '' AND tag >= ? ORDER BY tag", [Zeit::heute()]))); }
}
