<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Qualifikationen für Hausbesuche aus der Personalakte (nur lesen): Das Modul Personal schreibt qualifikationen.json in seinen Ordner der Verbindung „arbeitsplatz“, jede Angabe wird
 * hier geprüft, nichts davon wird gespeichert oder protokolliert. Solange es die Datei gibt, gelten nur die Akten; ohne das Modul gelten die Angaben am Benutzerkonto
 * (Besuchsdaten::person). Format in docs/MODUL-SCHNITTSTELLE.md („Qualifikationen für Hausbesuche“).
 */
final class Qualifikationen {
    /** Nur für Tests: anderer Ordner. */
    public static ?string $ordner = null;
    /** Ist das Modul Personal installiert? Setzt Web: Eine beim Entfernen liegen gebliebene Datei gilt nicht. */
    public static bool $modul = true;
    private const MAX_BYTES = 262144;
    private const MAX_ZEILEN = 1000;
    /** Das Modul prüft die Datei jeden Tag (wer ausgeschieden ist, fällt heraus). Kommt so lange nichts, gelten ihre Angaben nicht mehr. */
    public const FRIST_TAGE = 14;
    /** @var array{0:string,1:?array<string,array>}|null */
    private static ?array $zuletzt = null;

    public static function datei(): string {
        return (self::$ordner ?? (((string)getenv('PRAXISHERZ_ARBEITSPLATZ_SPOOL') ?: '/var/spool/praxisherz/arbeitsplatz') . '/personal')) . '/qualifikationen.json';
    }

    /** @return ?array{alt:bool, kaputt:bool, personen:array<string,array{art:string}>} null = kein Modul Personal: Es gelten die Benutzerkonten. „alt“ = zu lange nicht geprüft, „kaputt“ = nicht lesbar; beides ohne Personen. */
    public static function lesen(): ?array {
        $datei = self::datei();
        if (!self::$modul || !@is_file($datei)) return null;
        clearstatcache(true, $datei);
        if ((int)@filemtime($datei) < time() - self::FRIST_TAGE * 86400) return ['alt' => true, 'kaputt' => false, 'personen' => []];
        $roh = (int)@filesize($datei) <= self::MAX_BYTES ? (string)@file_get_contents($datei) : '';
        if (self::$zuletzt === null || self::$zuletzt[0] !== $roh) self::$zuletzt = [$roh, self::auswerten($roh)];          // eine Seite fragt für jede Person
        return ['alt' => false, 'kaputt' => self::$zuletzt[1] === null, 'personen' => self::$zuletzt[1] ?? []];
    }

    /** null = nicht lesbar */
    private static function auswerten(string $roh): ?array {
        $d = json_decode($roh, true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_array($d['personen'] ?? null)) return null;
        $o = [];
        foreach (array_slice($d['personen'], 0, self::MAX_ZEILEN) as $z) {
            if (!is_array($z) || !is_string($z['login'] ?? null) || preg_match('/^[a-z0-9._-]{1,64}$/D', $z['login']) !== 1 || isset($o[$z['login']])) continue;
            $art = in_array($z['art'] ?? null, ['mfa', 'arzt', 'sonst'], true) ? $z['art'] : '';
            $passt = ['arzt' => ['geri', 'palli_zusatz', 'kurs40', 'palli_kvb'], 'mfa' => ['naepa', 'verah', 'tele'], 'sonst' => ['naepa', 'verah', 'tele']][$art] ?? [];
            $w = ['art' => $art];
            foreach (Besuchsdaten::PERSON as $k => $leer) if ($k !== 'rolle') $w[$k] = in_array($k, $passt, true) ? (is_bool($leer) ? ($z[$k] ?? null) === true : self::tag($z[$k] ?? null)) : $leer;
            if ($passt) $o[$z['login']] = $w;
        }
        return $o;
    }

    /** Datum oder leer; ein Datum in der Zukunft gilt noch nicht. */
    private static function tag(mixed $d): string {
        return is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/D', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4)) && $d <= Zeiten::heute() ? $d : '';
    }

    /** Angaben einer Person über die am Konto legen. $konto = Besuchsdaten::konto(); die Rolle bleibt am Konto, solange die Akte ihr nicht widerspricht. */
    public static function anwenden(array $konto, string $login): array {
        $alle = self::lesen();
        if ($alle === null) return $konto;
        $a = $alle['personen'][$login] ?? null;
        if ($a === null) return ['rolle' => $konto['rolle']] + Besuchsdaten::PERSON;
        $rolle = match (true) {
            $a['art'] === 'arzt' => 'arzt',
            isset($a[$konto['rolle']]) && is_string($a[$konto['rolle']]) && $a[$konto['rolle']] !== '' => $konto['rolle'],          // NäPa und VERAH zugleich: Wahl am Konto
            $a['naepa'] !== '' => 'naepa', $a['verah'] !== '' => 'verah',
            default => $konto['rolle'] === 'arzt' ? 'mfa' : $konto['rolle'],
        };
        unset($a['art']);
        return ['rolle' => $rolle] + $a + Besuchsdaten::PERSON;
    }
}
