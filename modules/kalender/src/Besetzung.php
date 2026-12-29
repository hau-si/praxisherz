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

    private const GROESSE = 1 << 18;
    /** Älter wird die Meldung nicht beachtet: Personal schreibt sie jeden Tag neu. */
    private const ALTER = 7;
    /** @var array{0:string, 1:array{von:string, bis:string, mindest:bool, knapp:array<string,true>, weg:array<string, array<string,string>>}|null} Inhalt der Datei, geprüft */
    private static array $gelesen = ['', null];

    /**
     * Meldung des Moduls Personal (besetzung.json, docs/MODUL-SCHNITTSTELLE.md), jede Angabe geprüft; null = nichts gemeldet. Das ist ein gewöhnlicher Zustand und kein Fehler:
     * Dann fehlt niemand. Der Kalender liest nur; gelesen wird jedes Mal, geprüft nur Neues.
     * @return array{von:string, bis:string, mindest:bool, knapp:array<string,true>, weg:array<string, array<string,string>>}|null
     */
    public static function lesen(): ?array {
        $f = self::$ordner . '/besetzung.json';
        clearstatcache(true, $f);
        $roh = @is_link(self::$ordner) || @is_link($f) || !@is_file($f) ? '' : (string)@file_get_contents($f, false, null, 0, self::GROESSE + 1);
        if ($roh === '' || strlen($roh) > self::GROESSE) return null;
        if (self::$gelesen[0] !== $roh) self::$gelesen = [$roh, self::pruefen(json_decode($roh, true))];      // Änderungszeit und Nummer der Datei genügten nicht: Beides kann bei einer neuen gleich sein
        $d = self::$gelesen[1];
        return $d && Zeit::abstand($d['von'], Zeit::heute()) <= self::ALTER ? $d : null;
    }

    /** @return array{von:string, bis:string, mindest:bool, knapp:array<string,true>, weg:array<string, array<string,string>>}|null */
    private static function pruefen(mixed $d): ?array {
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || ($von = Zeit::tag($d['von'] ?? null)) === null || ($bis = Zeit::tag($d['bis'] ?? null)) === null) return null;
        $darin = static fn(mixed $t): bool => is_string($t) && Zeit::tag($t) === $t && $t >= $von && $t <= $bis;
        $o = ['von' => $von, 'bis' => $bis, 'mindest' => ($d['mindest'] ?? null) === true, 'knapp' => [], 'weg' => []];
        foreach (is_array($d['knapp'] ?? null) ? $d['knapp'] : [] as $t) if ($darin($t)) $o['knapp'][$t] = true;
        foreach (is_array($d['weg'] ?? null) ? $d['weg'] : [] as $login => $tage) foreach (is_array($tage) ? $tage : [] as $t => $was) if ($darin($t) && in_array($was, ['ganz', 'vm', 'nm'], true)) $o['weg'][(string)$login][$t] = $was;
        return $o;
    }

    /** Erkennt das Modul Personal, wann wir unterbesetzt sind? '' = meldet nichts | ohne (dort ist keine Mindestbesetzung eingetragen) | an */
    public static function personal(): string { return ($d = self::lesen()) === null ? '' : ($d['mindest'] ? 'an' : 'ohne'); }

    /** Fehlt diese Person an dem Tag? $login = Anmeldename. @return string '' | ganz | vm | nm */
    public static function weg(string $login, string $tag): string { return $login !== '' ? self::lesen()['weg'][$login][$tag] ?? '' : ''; }

    /** @return array{knapp:bool, quelle:string, wer:string} quelle = '' (nichts eingestellt) | hand | personal */
    public static function knapp(string $tag): array {
        $z = Speicher::zeile("SELECT besetzung, besetzung_wer FROM tage WHERE tag = ? AND besetzung <> ''", [$tag]);
        if ($z) return ['knapp' => $z['besetzung'] === 'knapp', 'quelle' => 'hand', 'wer' => (string)$z['besetzung_wer']];
        return isset(self::lesen()['knapp'][$tag]) ? ['knapp' => true, 'quelle' => 'personal', 'wer' => ''] : ['knapp' => false, 'quelle' => '', 'wer' => ''];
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

    /** Für den Prüfwert der Tagesliste: von Hand Eingestelltes und die Meldung des Moduls Personal */
    public static function stand(): string {
        $d = self::lesen();
        return implode(',', array_map(static fn(array $z): string => $z['tag'] . $z['besetzung'], Speicher::zeilen("SELECT tag, besetzung FROM tage WHERE besetzung <> '' AND tag >= ? ORDER BY tag", [Zeit::heute()]))) . ($d ? '.' . substr(md5((string)json_encode([$d['knapp'], $d['weg']])), 0, 8) : '') . (($p = Dienstplan::stand()) !== '' ? '.' . $p : '') . (($p = Mitanzeige::stand()) !== '' ? '.' . $p : '');
    }
}
