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
        $l = Ziffernsuche::alleListen(); $aus = ['listen' => ['dmp-ohne-termin', 'chroniker-kontakt', 'nachmelden'], 'zahlen' => ['nachmelden' => Nachmelden::offen()]];
        if (isset($l['vorsorge'])) $aus['listen'][] = 'vorsorge';
        if (isset($l['hzv'])) $aus['listen'][] = 'hzv-ohne-kontakt';
        if (Patienten::stand() === null) return $aus;
        $q = self::quartalWahl($k, null); $da = static fn(array $x): int => count(array_filter($x, static fn(array $z): bool => !$z['raus']));
        // Hier das ganze Quartal: Wer dafür zuständig ist, arbeitet die Liste ab. Der Hinweis für alle anderen kommt erst gegen Ende (Dmp::zaehler)
        $aus['zahlen']['dmp-ohne-termin'] = $da(Dmp::rechnen($k)['offen']);
        $aus['zahlen']['chroniker-kontakt'] = $da(ChronikerListe::gruppen($k, $q)['kontakt']);
        if (isset($l['hzv'])) $aus['zahlen']['hzv-ohne-kontakt'] = count(Ziffernsuche::eingrenzen($k, Ziffernsuche::liste($k, $q, 'hzv'), false)[0]);
        if (isset($l['vorsorge'])) foreach (['vorsorge' => 'gu', 'vorsorge-haut' => 'haut'] as $n => $g) if (Abstand::da($g)) $aus['zahlen'][$n] = Abstand::offen($k, $g);
        return $aus;
    }

    /** Woran man sieht, dass die Zahlen nicht mehr stimmen können: neue Lieferung, Ein- oder Ausschalten, anderer Tag */
    private static function pruefwert(): string { return substr(hash('sha256', Quartal::heute() . '|' . json_encode(Patienten::stand()) . '|' . Nachmelden::offen()), 0, 16); }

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
        register_shutdown_function(static function () use ($k, $jetzt): void { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); self::melden($k, $jetzt); });
    }
}
