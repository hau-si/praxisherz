<?php
declare(strict_types=1);
namespace KienzleHomepage;

/**
 * ML-KEM-768 (FIPS 203) über das Hilfsprogramm lib/mlkem.py (Python-Paket „cryptography“). PHP selbst kann das nicht.
 * Ohne die Bibliothek bleibt die Online-Anfrage beim bisherigen Verfahren (P-256). Gleich wie im Modul Fragebogen (Test hält beide gleich).
 */
final class Mlkem {
    private static ?bool $da = null;
    /** Nur Tests: anderer Aufruf (z. B. um fehlende Unterstützung nachzustellen). */
    public static ?string $python = null;

    /** @return array{0:int, 1:string, 2:string} Ausgang, Standardausgabe, Fehlerausgabe */
    private static function lauf(string $befehl, string $ein = ''): array {
        if (!function_exists('proc_open')) return [127, '', 'proc_open ist abgeschaltet'];
        $p = @proc_open([self::$python ?? '/usr/bin/python3', '-I', __DIR__ . '/../lib/mlkem.py', $befehl], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        if (!is_resource($p)) return [127, '', 'Python ließ sich nicht starten (' . (error_get_last()['message'] ?? 'unbekannt') . ')'];
        fwrite($rohre[0], $ein);
        fclose($rohre[0]);
        $aus = (string)stream_get_contents($rohre[1]);
        $err = (string)stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        return [proc_close($p), $aus, $err];
    }

    /** Kann dieser Server ML-KEM-768? Ergebnis eine Stunde gemerkt (ein Python-Start kostet Zeit); nach einem Modul-Update sofort neu geprüft. */
    public static function verfuegbar(): bool {
        $test = self::$python !== null;               // Tests: immer frisch prüfen
        if (!$test && self::$da !== null) return self::$da;
        $stand = (string)@filemtime(__DIR__ . '/../lib/mlkem.py');
        $m = explode(':', Speicher::wert('mlkem_pruefung'));
        if (!$test && count($m) === 3 && $m[2] === $stand && abs(time() - (int)$m[0]) < 3600) return self::$da = $m[1] === '1';
        [$rc, , $err] = self::lauf('pruefen');
        $ok = $rc === 0;
        if ($test) { Speicher::setzen('mlkem_fehler', $ok ? '' : mb_substr(trim((string)strrchr("\n" . trim($err), "\n")) ?: 'Ausgang ' . $rc, 0, 200)); return $ok; }
        self::$da = $ok;
        // Grund eines Fehlschlags für den Hinweis merken: letzte Zeile der Fehlerausgabe (nur die Selbstprobe, keine Schlüssel).
        $zeilen = array_values(array_filter(array_map('trim', explode("\n", $err))));
        Speicher::setzen('mlkem_fehler', self::$da ? '' : mb_substr((string)(end($zeilen) ?: 'Ausgang ' . $rc), 0, 200));
        Speicher::setzen('mlkem_pruefung', (self::$da ? time() : time() - 3300) . ':' . (self::$da ? '1' : '0') . ':' . $stand);   // ohne Erfolg nach 5 Minuten erneut
        return self::$da;
    }

    /** Meldung der letzten fehlgeschlagenen Prüfung ('' = keine). */
    public static function fehler(): string { return Speicher::wert('mlkem_fehler'); }

    /** @return array{seed:string, ek:string}|null Roh (64 bzw. 1184 Byte) */
    public static function erzeugen(): ?array {
        [$rc, $aus] = self::lauf('erzeugen');
        $d = $rc === 0 ? json_decode($aus, true) : null;
        $seed = is_array($d) ? base64_decode((string)($d['seed'] ?? ''), true) : false;
        $ek = is_array($d) ? base64_decode((string)($d['ek'] ?? ''), true) : false;
        return $seed !== false && $ek !== false && strlen($seed) === 64 && strlen($ek) === 1184 ? ['seed' => $seed, 'ek' => $ek] : null;
    }

    /** Gemeinsames Geheimnis (32 Byte) aus dem Chiffrat (1088 Byte); wirft bei Fehlern. */
    public static function entkapseln(string $seed, string $ct): string {
        [$rc, $aus] = self::lauf('entkapseln', (string)json_encode(['seed' => base64_encode($seed), 'ct' => base64_encode($ct)]));
        $d = $rc === 0 ? json_decode($aus, true) : null;
        $g = is_array($d) ? base64_decode((string)($d['geheim'] ?? ''), true) : false;
        if ($g === false || strlen($g) !== 32) throw new \RuntimeException('ML-KEM nicht verfügbar');
        return $g;
    }
}
