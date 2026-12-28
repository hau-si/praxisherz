<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Diagnose-Paket: eine Textdatei mit dem technischen Zustand des Servers, die der Admin bei einer Störung weitergeben kann.
 * Enthält bewusst keine Patientendaten, keine Benutzernamen, keine Zugangsdaten und keine Netzadressen: nur Versionen,
 * Auslastung, offene Einrichtungspunkte und die letzten Zeilen des Update-Protokolls (Adressen und Namen darin unkenntlich).
 */
final class Diagnose {
    /** Vorbereitete Frage für „Mit Claude fragen“ (Wunsch des Nutzers 23.12.2026): läuft im Konto des Anwenders. Nur fester Text, nie Angaben dieses Servers. Gleich in lizenzserver/src/Download.php. */
    public const HILFE_FRAGE = 'Ich brauche Hilfe mit der Praxissoftware Praxisherz. Lies bitte zuerst im Repository https://github.com/hau-si/praxisherz die README, die Dateien unter docs und die README des Moduls, um das es geht, und bei Bedarf den Quelltext. Führe mich dann Schritt für Schritt in einfachem Deutsch mit den genauen Menünamen. Frag mich zuerst, was nicht klappt, und sag dazu, wenn du etwas nicht sicher weißt.';
    public static function hilfeLink(): string { return 'https://claude.ai/new?q=' . rawurlencode(self::HILFE_FRAGE); }

    /** Adressen, E-Mail-Adressen und Rechnernamen in freiem Text unkenntlich machen. */
    public static function sauber(string $text): string {
        $text = (string)preg_replace('/[\x00-\x08\x0b-\x1f\x7f]/', '', $text);
        $text = (string)preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[E-Mail]', $text);
        $text = (string)preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}(?:\/\d{1,2})?\b/', '[Adresse]', $text);
        $text = (string)preg_replace('/(?<![0-9A-Za-z:])(?:[0-9A-Fa-f]{0,4}:){3,7}[0-9A-Fa-f]{0,4}(?![0-9A-Za-z])/', '[Adresse]', $text);
        // Rechnernamen mit Punkt (auch interne wie praxis.internal); Dateinamen und Versionen bleiben lesbar.
        $text = (string)preg_replace('/\b(?:[A-Za-z0-9-]+\.)+(?:internal|local|lan|home|arpa|de|com|org|net|eu|at|ch|info|io|dev)\b/i', '[Name]', $text);
        return mb_substr($text, 0, 300);
    }

    /**
     * @param array<string,array> $module geprüfte Modulbeschreibungen (Modules::all)
     * @param list<array> $punkte Einrichtungspunkte (title, state, optional)
     * @param list<string> $ampeln „Schutz prüfen“: nur Ampel und Titel (Schutz::ampeln)
     */
    public static function text(string $version, array $module, array $system, array $punkte, ?array $update, ?array $sicherung, string $firewall, ?int $zeit = null, array $ampeln = []): string {
        $z = ['Praxisherz – Diagnose-Paket', 'Erstellt: ' . date('d.m.Y H:i', $zeit ?? time()),
            'Inhalt: Versionen, Auslastung, Einrichtungsstand, Update-Protokoll. Keine Patientendaten, keine Benutzernamen, keine Zugangsdaten, keine Netzadressen.', '',
            '== Versionen ==', 'Basis: ' . $version, 'PHP: ' . PHP_VERSION, 'System: ' . self::sauber(php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('m'))];
        foreach ($module as $id => $m) $z[] = 'Modul ' . $id . ': ' . self::sauber((string)($m['module']['version'] ?? '?')) . ' (core_api ' . self::sauber((string)($m['module']['core_api'] ?? '?')) . ')';
        if (!$module) $z[] = 'Keine Module installiert.';
        $z[] = '';
        $z[] = '== Server ==';
        $gb = static fn(?array $w): string => $w ? SystemStatus::bytes((float)$w['frei']) . ' frei von ' . SystemStatus::bytes((float)$w['gesamt']) : 'unbekannt';
        $z[] = 'Arbeitsspeicher: ' . $gb($system['ram'] ?? null);
        $z[] = 'Datenträger: ' . $gb($system['disk'] ?? null);
        $z[] = 'Prozessor: ' . (isset($system['cpu']) ? $system['cpu']['prozent'] . ' % Last, ' . $system['cpu']['kerne'] . ' Kerne' : 'unbekannt');
        $z[] = 'Temperatur: ' . (isset($system['temp']) ? round((float)$system['temp']) . ' °C' : 'kein Sensor');
        $z[] = 'Läuft seit: ' . (isset($system['laufzeit']) ? SystemStatus::dauer((int)$system['laufzeit']) : 'unbekannt');
        $z[] = 'Firewall: ' . self::sauber($firewall);
        $z[] = '';
        $z[] = '== Einrichtung ==';
        $offen = array_values(array_filter($punkte, fn($p) => ($p['state'] ?? '') !== 'done'));
        $z[] = count($punkte) - count($offen) . ' von ' . count($punkte) . ' Punkten erledigt.';
        foreach ($offen as $p) $z[] = '- ' . (($p['state'] ?? '') === 'error' ? 'FEHLER' : 'offen') . (!empty($p['optional']) ? ' (freiwillig)' : '') . ': ' . self::sauber((string)($p['title'] ?? ''));
        $z[] = '';
        if ($ampeln) array_push($z, '== Schutz prüfen ==', ...array_map(static fn(string $a): string => '- ' . self::sauber($a), $ampeln));
        if ($ampeln) $z[] = '';
        $z[] = '== Updates ==';
        if ($update) {
            $z[] = 'Kanal: ' . $update['channel'] . ', Zustand: ' . self::sauber((string)$update['state']) . ($update['step'] !== '' ? ', Schritt: ' . self::sauber((string)$update['step']) : '');
            if ($update['message'] !== '') $z[] = 'Meldung: ' . self::sauber((string)$update['message']);
            $z[] = 'Verfügbar: ' . (implode(', ', array_column($update['available'], 'version')) ?: 'nichts Neueres');
            $z[] = 'Letzte Zeilen des Update-Protokolls:';
            foreach ($update['log'] ?: ['(leer)'] as $l) $z[] = '  ' . self::sauber((string)$l);
        } else $z[] = 'Update-Dienst nicht verfügbar.';
        $z[] = '';
        $z[] = '== Sicherung ==';
        if ($sicherung) {
            $z[] = 'Eingerichtet: ' . ($sicherung['eingerichtet'] ? 'ja' : 'nein');
            $l = $sicherung['letzte_sicherung'];
            $z[] = 'Letzte Sicherung: ' . (is_array($l) && (int)($l['zeit'] ?? 0) > 0 ? date('d.m.Y H:i', (int)$l['zeit']) . (($l['ok'] ?? true) ? '' : ' (fehlgeschlagen)') : 'noch keine');
            foreach ($sicherung['warnungen'] as $w) $z[] = '- Warnung: ' . self::sauber((string)$w);
        } else $z[] = 'Sicherungsdienst nicht verfügbar.';
        return implode("\n", $z) . "\n";
    }
}
