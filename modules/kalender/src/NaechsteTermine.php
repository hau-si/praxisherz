<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Tag des nächsten Termins je Patientennummer für das Modul Auswertung (termine.json im Austauschordner auswertung_kalender, docs/MODUL-SCHNITTSTELLE.md). Nur Nummer und Tag, keine Uhrzeit, Art oder Namen.
 * Geschrieben wird nur, solange dort „gewuenscht“ liegt (in der Auswertung ist „Nächste Termine“ eingeschaltet, ab Werk aus). Ohne das Modul Auswertung gibt es den Ordner nicht.
 */
final class NaechsteTermine {
    /** Nur Tests */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_kalender';
    /** Auch ohne Änderung einmal am Tag schreiben: Die Auswertung sieht daran, dass der Stand noch gilt. */
    private const FRISCH = 86400 - 1800;

    /** @return array<string,string> Patientennummer → Tag, ab heute */
    public static function daten(\PraxisherzModul $k): array {
        $aus = [];
        foreach (Speicher::zeilen("SELECT p.daten, MIN(t.tag) AS tag FROM termine t JOIN personen p ON p.id = t.person WHERE t.stand IN ('vorgemerkt', 'gebucht') AND t.tag >= ? AND p.nummer_hash IS NOT NULL GROUP BY p.id", [Zeit::heute()]) as $z) {
            try { $d = json_decode($k->entschluesseln((string)$z['daten'], 'termin'), true); } catch (\RuntimeException) { continue; }
            $n = ltrim((string)($d['nummer'] ?? ''), '0');
            if (preg_match('/^[1-9][0-9]{0,11}$/D', $n) && (!isset($aus[$n]) || $z['tag'] < $aus[$n])) $aus[$n] = (string)$z['tag'];
        }
        ksort($aus, SORT_STRING);
        return $aus;
    }

    /** Stündlich aus der Pflege; geschrieben wird nur bei einer Änderung oder nach einem Tag. Wirft nie. */
    public static function schreiben(\PraxisherzModul $k, ?int $jetzt = null): bool {
        try {
            $o = self::$austausch; if (!@is_dir($o) || is_link($o)) return false;
            if (!is_file("$o/gewuenscht")) { if (is_file("$o/termine.json")) @unlink("$o/termine.json"); return false; }
            $jetzt ??= time(); $neu = self::daten($k); $alt = json_decode((string)@file_get_contents("$o/termine.json"), true);
            if (is_array($alt) && ($alt['format'] ?? 0) === 1 && (array)($alt['termine'] ?? null) == $neu && $jetzt - (int)($alt['zeit'] ?? 0) < self::FRISCH) return false;
            $t = (string)json_encode(['format' => 1, 'zeit' => $jetzt, 'termine' => (object)$neu], JSON_THROW_ON_ERROR); $tmp = "$o/.termine." . bin2hex(random_bytes(4)) . '.neu';
            if (@file_put_contents($tmp, $t) !== strlen($t) || !@chmod($tmp, 0660) || !@rename($tmp, "$o/termine.json")) { @unlink($tmp); return false; }
            return true;
        } catch (\Throwable) { return false; }
    }
}
