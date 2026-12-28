<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wie viele Personen sind wann an einem Arbeitsplatz (Bereich der Basis, z. B. „Labor“) eingeteilt? Einzige Stelle, die dienste.json des Moduls Personal liest (docs/MODUL-SCHNITTSTELLE.md).
 * Die Datei nennt nur Zahlen, nie Personen. Was sie nicht nennt, sperrt nichts: Ohne Datei, außerhalb ihres Zeitraums und in Wochen ohne Dienstplan gelten allein die Terminzeiten (null = keine Grenze).
 * In einer genannten Woche heißt eine Lücke dagegen: Dort ist niemand eingeteilt (0).
 */
final class Dienstplan {
    private const GROESSE = 1 << 20;
    /** Älter wird die Meldung nicht beachtet: Personal schreibt sie jeden Tag neu. */
    private const ALTER = 7;
    /** Kästchen eines Tages zu fünf Minuten */
    private const JE_TAG = 288;
    /** @var array{0:string, 1:array{von:string, bis:string, standard:bool, wochen:array<string,true>, muster:list<array<int, list<array{0:int,1:int,2:int}>>>, tage:array<string,int>}|null} Inhalt der Datei, geprüft */
    private static array $gelesen = ['', null];
    /** @var array<string, list<int>> „Muster.Bereich“ → Eingeteilte je Kästchen */
    private static array $je = [];

    /**
     * Der gemeldete Stand oder null = nichts gemeldet. Stimmt eine einzige Angabe nicht, gilt die ganze Datei nicht: Ein halb gelesener Dienstplan sperrte Zeiten, in denen jemand da ist.
     * @return array{von:string, bis:string, standard:bool, wochen:array<string,true>, muster:list<array<int, list<array{0:int,1:int,2:int}>>>, tage:array<string,int>}|null
     */
    public static function lesen(): ?array {
        $f = Besetzung::$ordner . '/dienste.json';
        clearstatcache(true, $f);
        $roh = @is_link(Besetzung::$ordner) || @is_link($f) || !@is_file($f) ? '' : (string)@file_get_contents($f, false, null, 0, self::GROESSE + 1);
        if ($roh === '' || strlen($roh) > self::GROESSE) return null;
        if (self::$gelesen[0] !== $roh) { self::$gelesen = [$roh, self::pruefen(json_decode($roh, true))]; self::$je = []; }
        $d = self::$gelesen[1];
        return $d && Zeit::abstand($d['von'], Zeit::heute()) <= self::ALTER ? $d : null;
    }

    private static function pruefen(mixed $d): ?array {
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || !is_bool($d['standard'] ?? null)) return null;
        foreach (['wochen', 'muster', 'tage'] as $n) if (!is_array($d[$n] ?? null)) return null;
        $tag = static fn(mixed $t): bool => is_string($t) && Zeit::tag($t) === $t;
        [$von, $bis] = [$d['von'] ?? null, $d['bis'] ?? null];
        if (!$tag($von) || !$tag($bis) || $von > $bis || !array_is_list($d['muster'])) return null;
        $o = ['von' => $von, 'bis' => $bis, 'standard' => $d['standard'], 'wochen' => [], 'muster' => [], 'tage' => []];
        foreach ($d['wochen'] as $mo => $was) {
            if (!$tag($mo) || Zeit::wochentag($mo) !== 1 || !in_array($was, ['plan', 'standard'], true)) return null;
            $o['wochen'][$mo] = true;
        }
        foreach ($d['muster'] as $m) {
            if (!is_array($m)) return null;
            $je = [];
            foreach ($m as $bereich => $zeiten) {
                if (!is_int($bereich) || $bereich < 1 || !is_array($zeiten) || !array_is_list($zeiten)) return null;
                $ende = 0;
                foreach ($zeiten as $z) {
                    if (!is_array($z) || !array_is_list($z) || count($z) !== 3 || count(array_filter($z, 'is_int')) !== 3) return null;
                    if ($z[0] < $ende || $z[1] <= $z[0] || $z[1] > 1440 || $z[2] < 1 || $z[2] > 99) return null;
                    $ende = $z[1];
                }
                $je[$bereich] = $zeiten;
            }
            $o['muster'][] = $je;
        }
        foreach ($d['tage'] as $t => $nr) {
            if (!$tag($t) || $t < $von || $t > $bis || !is_int($nr) || !isset($o['muster'][$nr])) return null;
            $o['tage'][$t] = $nr;
        }
        return $o;
    }

    /** Eingeteilte je Kästchen eines Tages (288 Werte), null = keine Grenze. Ein Kästchen zählt nur, wenn die ganzen fünf Minuten besetzt sind. @return list<int>|null */
    public static function amTag(int $bereich, string $tag): ?array {
        if (($d = self::lesen()) === null || $tag < $d['von'] || $tag > $d['bis'] || !isset($d['wochen'][Zeit::montag($tag)]) || self::geloescht($bereich)) return null;
        $nr = $d['tage'][$tag] ?? -1;
        if (isset(self::$je["$nr.$bereich"])) return self::$je["$nr.$bereich"];
        $minuten = array_fill(0, 1440, 0);
        foreach ($d['muster'][$nr][$bereich] ?? [] as [$von, $bis, $zahl]) for ($m = $von; $m < $bis; $m++) $minuten[$m] = $zahl;
        return self::$je["$nr.$bereich"] = array_map('min', array_chunk($minuten, intdiv(1440, self::JE_TAG)));
    }

    /** Eingeteilte im Kästchen mit dieser Minute, null = keine Grenze */
    public static function zahl(int $bereich, string $tag, int $minute): ?int { return $minute < 0 || $minute >= 1440 ? null : (self::amTag($bereich, $tag)[intdiv($minute, 5)] ?? null); }

    /** Meldet das Modul Personal einen Dienstplan? '' = nein | ohne (es gibt dort keinen Standard für Wochen ohne veröffentlichten Plan) | an */
    public static function zustand(): string { return ($d = self::lesen()) === null ? '' : ($d['standard'] ? 'an' : 'ohne'); }

    /** Für den Prüfwert der Tagesliste; '' = nichts gemeldet */
    public static function stand(): string { return self::lesen() ? substr(md5(self::$gelesen[0]), 0, 8) : ''; }

    /**
     * Welche Termine an einem Arbeitsplatz sind an diesem Tag zu viel? Gezählt wird in der Reihenfolge, in der sie vereinbart wurden: Es trifft die zuletzt vergebenen und nur so viele, wie wirklich fehlen. Wer schon da ist,
     * zählt zuerst. Eingeschobene zählen nicht mit und stehen nur da, wenn niemand eingeteilt ist. $arten = Terminarten, die ihn brauchen, $plaetze = Plätze dort
     * @param list<string> $arten @return array<int,int> Termin → 1 = zu wenige eingeteilt, 2 = zeitweise niemand
     */
    public static function ueber(int $bereich, int $plaetze, array $arten, string $tag): array {
        if (!$arten || ($zahl = self::amTag($bereich, $tag)) === null) return [];
        $o = $n = [];
        foreach (Speicher::zeilen("SELECT id, beginn, ende, eingeschoben, stand FROM termine WHERE tag = ? AND stand IN ('halten', 'vorgemerkt', 'gebucht', 'da') AND terminart IN (" . implode(', ', array_fill(0, count($arten), '?')) . ") ORDER BY stand <> 'da', vereinbart, id", [$tag, ...$arten]) as $t) {
            $je = [];
            for ($z = (int)$t['beginn']; $z < (int)$t['ende']; $z += Frei::KASTEN) if (Zeit::tagVon($z) === $tag) $je[$z] = $zahl[intdiv(Zeit::minuteVon($z), 5)];
            if (in_array(0, $je, true)) $o[(int)$t['id']] = 2;
            elseif ((int)$t['eingeschoben']) continue;
            elseif (array_filter($je, static fn(int $kann, int $z): bool => ($n[$z] ?? 0) >= min($plaetze, $kann), ARRAY_FILTER_USE_BOTH)) $o[(int)$t['id']] = 1;
            else foreach ($je as $z => $_) $n[$z] = ($n[$z] ?? 0) + 1;
        }
        return $o;
    }

    // ---- Bereiche der Basis ---------------------------------------------------------------------------------------------

    /** Die zuletzt gesehenen Bereiche: Dienste im Hintergrund haben keine Anfrage. null = noch nie welche gesehen. @return array<int, string>|null Nummer → Name */
    public static function bereiche(): ?array {
        $d = json_decode(Speicher::wert('bereiche'), true);
        return is_array($d) ? $d : null;
    }

    /** Gibt es diesen Bereich in der Basis nicht mehr? Dann kann niemand mehr dort eingeteilt sein, und seine Termine gingen nie wieder: Es gelten die Terminzeiten, und die Einstellungen sagen es. */
    public static function geloescht(int $bereich): bool { return ($b = self::bereiche()) !== null && !isset($b[$bereich]); }

    /** Bei jeder Seite: Bereiche merken und Umbenanntes nachziehen. Ohne Angabe der Basis (null) bleibt alles, wie es ist. */
    public static function bereicheMerken(\PraxisherzModul $k): void {
        if (($d = $k->bereiche()) === null) return;
        $neu = array_column($d['liste'], 'name', 'id');
        if ($neu === self::bereiche()) return;
        Speicher::schreiben(static function () use ($neu): void {
            Speicher::setzen('bereiche', (string)json_encode((object)$neu, JSON_UNESCAPED_UNICODE));
            foreach ($neu as $id => $name) Speicher::tun('UPDATE ressourcen SET name = ? WHERE bereich = CAST(? AS INTEGER) AND name <> ?', [$name, $id, $name]);
        });
    }

    /** Arbeitsplätze, die eine Terminart braucht und deren Bereich gelöscht ist: für Einstellungen und Hinweise. @return list<string> fertige Sätze */
    public static function fehlend(): array {
        $o = [];
        foreach (Speicher::zeilen('SELECT r.bereich, r.name, t.name AS art FROM ressourcen r JOIN bedarf b ON b.ressource = r.id JOIN terminarten t ON t.kennung = b.terminart WHERE r.bereich > 0 ORDER BY t.rowid') as $z)
            if (self::geloescht((int)$z['bereich'])) $o[] = 'Der Bereich „' . $z['name'] . '“ ist gelöscht. ' . Terminarten::mehrzahl((string)$z['art']) . ' gehen deshalb ohne Dienstplan.';
        return $o;
    }
}
