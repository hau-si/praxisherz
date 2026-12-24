<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Telefon ausgefallen (Wunsch des Nutzers 24.12.2026): Anlage läuft nicht, Leitung beim Anbieter abgemeldet oder ein Programmteil steht. Dann steht auf der Startseite
 * unter „Jetzt wichtig“ für alle mit Zugang zum Telefon ein roter Punkt mit einem Satz, was zu tun ist; der Admin bekommt den direkten Link.
 *
 * Kein Fehlalarm: Gemeldet wird erst nach AB Sekunden Dauer (Neustart und Update sind vorher vorbei), nie ohne eingerichtete Leitung und nie nach einem einzelnen
 * Fehlgriff. Gemerkt wird der Beginn je Störung in stoerung.json; liegt die letzte Prüfung lange zurück (Server war aus), zählt die Dauer neu.
 */
final class Stoerung {
    public const AB = 120;
    /** Ohne Prüfung in dieser Zeit ist unbekannt, was dazwischen war: die Dauer beginnt neu. */
    private const LUECKE = 300;

    private static function datei(): string { return Anlage::$data . '/stoerung.json'; }

    /** Was gerade fehlt: Art → Kennung der Leitung bzw. ''. Leer ohne eingerichtete Leitung. @return array<string, true> */
    private static function jetzt(array $cfg, array $status): array {
        $leitungen = array_filter((array)($cfg['leitungen'] ?? []), static fn($l) => is_array($l));
        if (!$leitungen) return [];
        if (($status['laeuft'] ?? false) !== true) return ['anlage' => true];
        $o = [];
        // Leitungen über „andere“ Anbieter melden sich nicht unbedingt an (wie in Ansicht::stoerungen)
        foreach ($leitungen as $l) if (($l['anbieter'] ?? '') !== 'andere' && ($status['leitungen'][$l['id']] ?? '') !== 'Registered') $o['leitung:' . $l['id']] = true;
        return $o;
    }

    /** Prüfen und den Beginn merken (Minutendienst und /hinweise). @return array<string, int> Störung → Beginn, nur die mit mindestens AB Sekunden Dauer */
    public static function pruefen(array $cfg, array $status, ?int $jetzt = null): array {
        $jetzt ??= time();
        $ist = self::jetzt($cfg, $status);
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $seit = is_array($d['seit'] ?? null) && $jetzt - (int)($d['zeit'] ?? 0) <= self::LUECKE ? array_filter($d['seit'], 'is_int') : [];
        $neu = [];
        foreach ($ist as $art => $_) $neu[$art] = min($jetzt, $seit[$art] ?? $jetzt);
        if ($neu || is_file(self::datei())) {
            try {
                if ($neu) { if ($neu !== $seit || $jetzt - (int)($d['zeit'] ?? 0) >= 30) Anlage::atomar(self::datei(), (string)json_encode(['zeit' => $jetzt, 'seit' => $neu]), 0600); }
                else @unlink(self::datei());
            } catch (\Throwable) { /* nächste Prüfung */ }
        }
        return array_filter($neu, static fn($t) => $jetzt - $t >= self::AB);
    }

    /** Zeilen für die Startseite. $admin: mit Link zum Beheben, sonst „Bitte den Admin rufen.“ */
    public static function hinweise(array $cfg, array $status, bool $admin, string $base, ?int $jetzt = null): array {
        $o = [];
        $alle = self::pruefen($cfg, $status, $jetzt);
        $titel = array_column((array)($cfg['leitungen'] ?? []), 'name', 'id');
        $ein = array_filter([(string)($cfg['telefon']['leitung_ein'] ?? ''), (string)($cfg['telefon']['leitung_aus'] ?? '')]);
        $nurFax = static fn(string $id): bool => $ein !== [] && !in_array($id, $ein, true);
        // Anrufe kommen nicht an: vor allen übrigen roten Zeilen der Startseite („vorrang“), sonst stünde es je nach Reihenfolge der Module ganz unten.
        $zeile = static fn(string $was, int $seit, string $text, string $ziel, bool $vorrang = true): array => ($vorrang ? ['vorrang' => true] : []) + ['titel' => $was, 'text' => ($admin ? $text : 'Bitte den Admin rufen.') . ' Gestört ' . Vorgaenge::seitText($seit) . '.', 'marke' => 'gestört', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . ($admin ? $ziel : '/')];
        if (isset($alle['anlage'])) $o[] = $zeile('Telefon ausgefallen: Die Praxis ist nicht erreichbar', $alle['anlage'], 'Die Telefonanlage läuft nicht. Bitte ansehen und neu starten.', '/anlage');
        foreach ($alle as $art => $seit) {
            if (!str_starts_with($art, 'leitung:') || count($o) >= 3) continue;
            $id = substr($art, 8);
            $name = trim((string)($titel[$id] ?? ''));
            $o[] = $zeile($nurFax($id) ? 'Leitung' . ($name !== '' ? ' „' . $name . '“' : '') . ' ist nicht angemeldet' : 'Telefonleitung' . ($name !== '' && count($titel) > 1 ? ' „' . $name . '“' : '') . ' ausgefallen: Anrufe kommen nicht an', $seit,
                'Beim Anbieter nicht angemeldet. Bitte Internet und Zugangsdaten prüfen.', '/einstellungen?b=leitungen&leitung=' . rawurlencode($id), !$nurFax($id));
        }
        // Programmteil steht: Aufnahmen werden nicht mehr in Text umgewandelt (Anrufe kommen weiter an)
        if (($steht = Vorgaenge::umwandlungSteht()) > 0) $o[] = ['titel' => 'Umwandlung der Aufnahmen steht ' . Vorgaenge::seitText($steht), 'text' => 'Anrufe kommen weiter an. Bitte Aufnahmen anhören.' . ($admin ? '' : ' Bitte den Admin rufen.'), 'marke' => 'gestört', 'stufe' => 'err', 'zahl' => 0, 'link' => $base . ($admin ? '/einstellungen?b=aufnahme' : '/')];
        return $o;
    }
}
