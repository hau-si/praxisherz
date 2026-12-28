<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wie viel auf welcher Liste steht, für die Zuständigen (Einrichtung → Benutzer und Gruppen → Zuständigkeiten): eine Datei im Ordner der Verbindung „arbeitsplatz“
 * (docs/MODUL-SCHNITTSTELLE.md, „Zuständigkeiten“). Nur feste Kennungen und Zahlen, nie Namen, Nummern oder etwas über einen Patienten. Gezählt wird wie auf der Liste selbst.
 */
final class Listenzahlen extends PatientenAnsicht {
    public const DATEI = 'zustaendig-listen.json';
    private const ALT = 3600;

    /** @return array{listen:list<string>, zahlen:array<string,int>} listen = was es in dieser Praxis gibt */
    public static function daten(\PraxisherzModul $k): array {
        $l = Ziffernsuche::alleListen(); $aus = ['listen' => ['dmp-ohne-termin', 'dmp-versand', 'dmp-kandidaten', 'chroniker-kontakt', 'nachmelden'], 'zahlen' => ['nachmelden' => Nachmelden::offen()]];
        if (isset($l['vorsorge'])) $aus['listen'][] = 'vorsorge';
        if (isset($l['hzv'])) $aus['listen'][] = 'hzv-ohne-kontakt';
        if (Patienten::stand() === null) { $aus['zahlen'] += DatenstelleStand::da() ? DmpDaten::zahlen($k) : []; return $aus; }
        $q = self::quartalJetzt($k, null); $da = static fn(array $x): int => count(array_filter($x, static fn(array $z): bool => !$z['raus']));
        // Hier das ganze Quartal: Wer dafür zuständig ist, arbeitet die Liste ab. Der Hinweis für alle anderen kommt erst gegen Ende (DmpDaten::zaehler)
        $aus['zahlen'] += DmpDaten::zahlen($k);
        $aus['zahlen']['chroniker-kontakt'] = $da(ChronikerListe::gruppen($k, $q)['kontakt']);
        if (isset($l['hzv'])) $aus['zahlen']['hzv-ohne-kontakt'] = count(Ziffernsuche::eingrenzen($k, Ziffernsuche::liste($k, $q, 'hzv'), false)[0]);
        if (isset($l['vorsorge'])) foreach (['vorsorge' => 'gu', 'vorsorge-haut' => 'haut'] as $n => $g) if (Abstand::da($g)) $aus['zahlen'][$n] = Abstand::offen($k, $g);
        return $aus;
    }

    /** Woran man sieht, dass die Zahlen nicht mehr stimmen können: neue Lieferung, Ein- oder Ausschalten, anderer Tag */
    private static function pruefwert(): string { return substr(hash('sha256', Quartal::heute() . '|' . json_encode(Patienten::stand()) . '|' . Nachmelden::offen() . '|' . Auslassen::pruefwert()), 0, 16); }

    /** Scheitert still. $jetzt = nach einer Änderung oder aus dem Pflege-Dienst; sonst höchstens einmal je Stunde. */
    public static function melden(\PraxisherzModul $k, bool $jetzt = false): void {
        try {
            $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); if ($o === '' || !@is_dir($o) || is_link($o)) return;
            $f = "$o/" . self::DATEI; $alt = @is_file($f) && !is_link($f) ? json_decode((string)@file_get_contents($f), true) : null; $m = self::pruefwert(); $zeit = Quartal::jetzt();
            if (!$jetzt && is_array($alt) && ($alt['marke'] ?? '') === $m && $zeit - (int)($alt['zeit'] ?? 0) < self::ALT) return;
            Auslassen::$auch = false; $d = self::daten($k); $t = (string)json_encode(['format' => 1, 'zeit' => $zeit, 'marke' => $m, 'listen' => $d['listen'], 'zahlen' => (object)$d['zahlen']], JSON_THROW_ON_ERROR);
            $neu = "$o/." . self::DATEI . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, $f)) @unlink($neu);
        } catch (\Throwable) { /* nächstes Mal */ }
    }
    /** Erst antworten, dann zählen: Die Listen gehen über alle Patienten. */
    public static function nachDerAntwort(\PraxisherzModul $k, bool $jetzt): void {
        register_shutdown_function(static function () use ($k, $jetzt): void { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); if ($jetzt) self::sofort($k); else self::melden($k); });
    }
    /** Nach einer Aktion. Bei vielen Klicks hintereinander zählt immer nur einer, und danach noch einmal, wenn inzwischen etwas dazukam: Sonst belegt jeder Klick einen Prozess, den der nächste braucht. */
    public static function sofort(\PraxisherzModul $k): void {
        $f = \PraxisherzModul::fluechtig(Speicher::$data) . '/listenzahlen'; @touch("$f.neu");      // erst der Wunsch, dann die Sperre: So geht keiner verloren
        $h = @fopen("$f.sperre", 'c'); if ($h === false) { self::melden($k, true); return; }
        do {
            if (!flock($h, LOCK_EX | LOCK_NB)) break;
            @unlink("$f.neu"); Merken::verwerfen(); Patienten::zuruecksetzen(); self::melden($k, true); flock($h, LOCK_UN); clearstatcache(true, "$f.neu");
        } while (@is_file("$f.neu"));
        fclose($h);
    }
}
