<?php
declare(strict_types=1);

namespace PraxisherzTelefon;

/**
 * Wer gerade an welchem Anliegen ist (Wünsche des Nutzers 24.12.2026): „Anna ruft an“ und „Anna hat es offen“ in der Liste, dazu Rückrufe aus einem Anliegen.
 *
 * - offen: meldet die Seite eines angeklickten Anliegens alle paar Sekunden selbst (app.js, /vorgaenge/live), solange der Tab zu sehen ist. Das von selbst
 *   geöffnete nächste Anliegen zählt nie. Bleibt die Meldung aus (Tab zu, PC aus), ist sie nach OFFEN_FRIST Sekunden weg.
 * - ruft an: ab dem Klick auf „Zurückrufen“, bis die Anlage das Ende meldet (lib/telefon-ereignisse, Klasse Rueckrufe); ohne Meldung höchstens RUFT_FRIST.
 *
 * Ohne Patientendaten und ohne Nummern: gerade.json (Kennung → Person, Name, Zeit; im Arbeitsspeicher) und im Datenordner anrufversuche/<ruf>.json (Anliegen, Person;
 * legt PHP an) mit <ruf>.stand.json (Stand des Anrufs; legt der Dienst an).
 */
final class Gerade {
    public const OFFEN_FRIST = 40;
    /** Kein Lebenszeichen der Anlage zu diesem Anruf (Dienst steht): so lange gilt „ruft an“ höchstens. */
    public const RUFT_FRIST = 180;
    /** Längstes Gespräch, für das „ruft an“ noch steht. */
    public const GESPRAECH_MAX = 5400;
    private const RUF = '/^[0-9a-f]{16}$/D';

    private static function datei(): string { return Anlage::fluechtig() . '/gerade.json'; }
    private static function ordner(): string { return Anlage::$data . '/anrufversuche'; }

    /** @return array<string, array<string, array{n:string, t:int}>> Anliegen → Person → Name und Zeit */
    private static function laden(int $jetzt): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $id => $leute) foreach (is_array($leute) ? $leute : [] as $login => $x) {
            if (is_int($x['t'] ?? null) && $x['t'] <= $jetzt + 5 && $jetzt - $x['t'] <= self::OFFEN_FRIST) $out[(string)$id][(string)$login] = ['n' => (string)($x['n'] ?? ''), 't' => $x['t']];
        }
        return $out;
    }

    /** Diese Person hat das Anliegen offen ('' = keines mehr). Je Person gilt nur das zuletzt gemeldete. Stört nie. */
    public static function offen(\PraxisherzModul $k, string $id, ?int $jetzt = null): void {
        $jetzt ??= time();
        $ich = $k->benutzer();
        if ($ich === '' || ($id !== '' && Vorgaenge::ort($id) !== 'offen')) return;
        try {
            Anlage::gesperrt('gerade', static function () use ($k, $id, $ich, $jetzt): void {
                $d = self::laden($jetzt);
                foreach ($d as $x => $leute) { unset($d[$x][$ich]); if (!$d[$x]) unset($d[$x]); }
                if ($id !== '') $d[$id][$ich] = ['n' => $k->name() ?: $ich, 't' => $jetzt];
                Anlage::atomar(self::datei(), (string)json_encode($d ?: new \stdClass(), JSON_UNESCAPED_UNICODE), 0600);
            });
        } catch (\Throwable) { /* nur eine Anzeige */ }
    }

    // ---- Rückruf aus einem Anliegen ---------------------------------------------------------------------------------------------------
    /** Rückruf vormerken, bevor gewählt wird; liefert die Kennung für die Anlage (ChannelId „phruf-<ruf>“). */
    public static function anrufVormerken(\PraxisherzModul $k, string $id): string {
        $ruf = bin2hex(random_bytes(8));
        if (!is_dir(self::ordner()) && !@mkdir(self::ordner(), 0700) && !is_dir(self::ordner())) return '';
        Anlage::atomar(self::ordner() . '/' . $ruf . '.json', (string)json_encode(['id' => $id, 'von' => $k->benutzer(), 'name' => $k->name() ?: $k->benutzer(), 'zeit' => time()], JSON_UNESCAPED_UNICODE), 0600);
        return $ruf;
    }

    public static function anrufVerwerfen(string $ruf): void {
        if (preg_match(self::RUF, $ruf)) foreach (['.json', '.stand.json'] as $e) @unlink(self::ordner() . '/' . $ruf . $e);
    }

    /** Offene Rückrufe: ruf → id, von, name, zeit, stand ('' = noch nichts gemeldet | klingelt | spricht | vergeblich | kurz | erreicht | nicht). */
    private static function rufe(): array {
        $out = [];
        foreach (@scandir(self::ordner()) ?: [] as $f) {
            if (!preg_match('/^([0-9a-f]{16})\.json$/D', $f, $m)) continue;
            $d = json_decode((string)@file_get_contents(self::ordner() . '/' . $f), true);
            if (!is_array($d) || !is_string($d['id'] ?? null)) { self::anrufVerwerfen($m[1]); continue; }
            $s = json_decode((string)@file_get_contents(self::ordner() . '/' . $m[1] . '.stand.json'), true);
            $out[$m[1]] = ['id' => $d['id'], 'von' => (string)($d['von'] ?? ''), 'name' => (string)($d['name'] ?? ''), 'zeit' => (int)($d['zeit'] ?? 0),
                'stand' => in_array($s['stand'] ?? '', ['klingelt', 'spricht', 'vergeblich', 'kurz', 'erreicht', 'nicht'], true) ? (string)$s['stand'] : '', 'seit' => (int)($s['zeit'] ?? 0)];
        }
        return $out;
    }

    private static function laeuft(array $r, int $jetzt): bool {
        return $jetzt - $r['zeit'] < match ($r['stand']) { '', 'klingelt' => self::RUFT_FRIST, 'spricht' => self::GESPRAECH_MAX, default => 0 };
    }

    /** Beendete Rückrufe an ihrem Anliegen vermerken (Seite, Live-Abfrage und Minutendienst; jeder Rückruf zählt einmal). */
    public static function abgleichen(?int $jetzt = null): void {
        $jetzt ??= time();
        if (!is_dir(self::ordner())) return;
        foreach (self::rufe() as $ruf => $r) {
            if (self::laeuft($r, $jetzt)) continue;
            try {
                Anlage::gesperrt('vorgaenge', static function () use ($ruf, $r): void {
                    if (!is_file(self::ordner() . '/' . $ruf . '.json')) return;       // ein anderer Aufruf war schneller
                    Vorgaenge::anrufEnde($r['id'], $r);
                    self::anrufVerwerfen($ruf);
                });
            } catch (\Throwable $e) { error_log('telefon: Rückruf vermerken: ' . get_class($e)); self::anrufVerwerfen($ruf); }
        }
        foreach (glob(self::ordner() . '/*.stand.json') ?: [] as $f) if (!is_file(substr($f, 0, -11) . '.json') && $jetzt - (int)@filemtime($f) > 3600) @unlink($f);
    }

    /** Läuft gerade ein Rückruf dieser Person aus diesem Anliegen? */
    public static function ruftAn(string $id, string $login = '', ?int $jetzt = null): bool {
        $jetzt ??= time();
        foreach (self::rufe() as $r) if ($r['id'] === $id && ($login === '' || $r['von'] === $login) && self::laeuft($r, $jetzt)) return true;
        return false;
    }

    /**
     * Anzeige je Anliegen für die anderen: „Anna ruft an“ geht vor „Anna hat es offen“; die eigene Person steht nie da.
     * @return array<string, array{text:string, ruft:bool}>
     */
    public static function anzeige(string $ich, ?int $jetzt = null): array {
        $jetzt ??= time();
        $out = [];
        foreach (self::laden($jetzt) as $id => $leute) {
            unset($leute[$ich]);
            if (!$leute) continue;
            uasort($leute, fn($a, $b) => $b['t'] <=> $a['t']);
            $out[$id] = ['text' => self::rufname((string)reset($leute)['n']) . ' hat es offen', 'ruft' => false];
        }
        foreach (is_dir(self::ordner()) ? self::rufe() : [] as $r) if ($r['von'] !== $ich && self::laeuft($r, $jetzt)) $out[$r['id']] = ['text' => self::rufname($r['name']) . ' ruft an', 'ruft' => true];
        return $out;
    }

    /** „Anna Beispiel“ → „Anna“, „Dr. med. Erika Beispiel“ → „Dr. Beispiel“ (die Zeile der Liste ist schmal). */
    public static function rufname(string $name): string {
        $kurz = Ansicht::kurzname($name);
        return preg_match('/^(Prof\.|PD|Priv\.-Doz\.|Dr\.)/u', $kurz) ? $kurz : (preg_split('/\s+/u', trim($name))[0] ?? $name);
    }
}
