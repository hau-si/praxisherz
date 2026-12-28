<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Empfang der Lieferung „hinweise“ in Teilen (docs/MODUL-SCHNITTSTELLE.md, „Hinweise je Patient: Empfang“). Jeder Teil wartet so, wie er kam, also mit dem Schlüssel des Moduls verschlüsselt, im Arbeitsspeicher
 * (/run/praxisherz/auswertung/lauf), höchstens eine Stunde. Übernommen wird nur das Ganze. Antworten und Protokoll nennen nie einen gelieferten Wert.
 */
final class HinweisEmpfang {
    private const FRIST = 3600;
    private const TEILE = 200;

    private static function ordner(): string { return \PraxisherzModul::fluechtig(Speicher::$data) . '/lauf'; }
    /** Zwischenpakete aller Läufe einer Lieferung weg; $was = teil (Hinweise) | rechnung */
    public static function verwerfen(int $aelter = -1, string $was = 'teil'): void {
        foreach (glob(self::ordner() . '/*.' . $was) ?: [] as $f) if ($aelter < 0 || (int)@filemtime($f) < time() - $aelter) @unlink($f);
    }
    public static function aufraeumen(): void { self::verwerfen(self::FRIST); self::verwerfen(self::FRIST, 'rechnung'); }

    /** Vorgaben für den Agent; $kann = was er über das Übliche hinaus versteht; '' = zu Fachrichtung und KV gibt es keine Regeln */
    public static function vorgaben(array $kann = []): string { $p = Patienten::paket(); return $p === null ? '' : Patientenhinweise::vorgaben($p, Quartal::laufend(), Termine::frage($kann), in_array('dmp2', $kann, true), in_array('vertretung', $kann, true)); }

    /** @param array<string,mixed> $frage {zuordnung, kennung, marke, vorgaben}; geprüft von Empfang */
    public static function bereit(string $platz, array $frage): ?string {
        $gleich = static fn(?array $x): bool => $x !== null && array_intersect_key($x, $frage) == $frage;
        $s = Patienten::stand(); $f = Einst::lesen('hinweise.fehler');
        if ($s !== null && $s['platz'] === $platz && $gleich($s)) return null;
        if (is_array($f) && $gleich($f) && ($f['platz'] ?? '') === $platz && Einst::lesen('hinweise.wenig') !== true) return null;
        $l = Einst::lesen('hinweise.lauf');
        if (is_array($l) && $gleich($l) && $l['platz'] === $platz && Quartal::jetzt() - (int)$l['zeit'] < self::FRIST) return $l['lauf'];
        self::verwerfen();
        Einst::setzen('hinweise.lauf', ['lauf' => $id = bin2hex(random_bytes(16)), 'platz' => $platz, 'zeit' => Quartal::jetzt()] + $frage);
        return $id;
    }

    /** @return array{int, int} Teil und Zahl der Teile */
    public static function nummern(array $in): array {
        [$nr, $von] = [$in['nr'] ?? 0, $in['von'] ?? 0];
        if (!is_int($nr) || !is_int($von) || $nr < 1 || $von < $nr || $von > self::TEILE) throw new \InvalidArgumentException('Ungültige Anfrage.');
        return [$nr, $von];
    }

    /** Ein Paket so ablegen, wie es kam. @return ?\Closure(int):string Dateiname je Teil, sobald alle da sind; sonst null */
    public static function ablegen(string $lauf, array $in, string $was = 'teil'): ?\Closure {
        [$nr, $von] = self::nummern($in);
        $o = self::ordner(); if (!is_dir($o) && !@mkdir($o, 0700, true) && !is_dir($o)) throw new \RuntimeException('Zwischenordner nicht anlegbar.');
        $name = static fn(int $n): string => $o . '/' . $lauf . '-' . $n . '.' . $was;
        $paket = json_encode($in['paket'] ?? null); $neu = $name($nr) . '.neu';
        if (@file_put_contents($neu, $paket) !== strlen((string)$paket) || !chmod($neu, 0600) || !rename($neu, $name($nr))) { @unlink($neu); throw new \RuntimeException('Zwischenordner voll.'); }
        for ($i = 1; $i <= $von; $i++) if (!is_file($name($i))) return null;
        return $name;
    }

    /** Ein Teil. @return array{ok:bool, fertig?:bool} */
    public static function teil(\PraxisherzModul $k, array $schluessel, string $platz, string $lauf, array $in): array {
        self::nummern($in);
        if ((Patienten::stand()['lauf'] ?? '') === $lauf) return ['ok' => true, 'fertig' => true];      // Die Antwort ging verloren, derselbe Teil kommt noch einmal
        $l = Einst::lesen('hinweise.lauf');
        if (!is_array($l) || !hash_equals((string)$l['lauf'], $lauf) || $l['platz'] !== $platz) return ['ok' => false];
        $name = self::ablegen($lauf, $in); $von = $in['von'] ?? 0;
        if ($name === null) return ['ok' => true, 'fertig' => false];
        $frage = array_intersect_key($l, ['zuordnung' => 1, 'kennung' => 1, 'marke' => 1, 'vorgaben' => 1, 'platz' => 1]);
        try {
            $gesperrt = Patienten::paket()['gesperrt'] ?? throw new \InvalidArgumentException('Paket');
            // Zweimal lesen statt alles merken: erst prüfen, dann einen Teil nach dem anderen speichern. Eine große Praxis passt sonst nicht in den Speicher.
            $kopf = $arten = null; $da = $weg = [];
            for ($i = 1; $i <= $von; $i++) {
                $t = HinweisLieferung::lesen(self::klar($schluessel, $name($i), $platz, $lauf, $i, $von), $gesperrt, $weg); $x = array_diff_key($t, ['nr' => 1, 'zuschlag' => 1, 'terminarten' => 1, 'patienten' => 1]); if (isset($t['terminarten'])) $arten = $t['terminarten'];
                if ($t['nr'] !== $i || $t['zuordnung'] !== $l['zuordnung'] || $t['vorgaben'] !== $l['vorgaben'] || $x !== ($kopf ??= $x) || $x['von'] !== $von) throw new \InvalidArgumentException('Lauf');
                foreach ($t['patienten'] as $p) { if (isset($da[$p['nr']])) throw new \InvalidArgumentException('Patient doppelt'); $da[$p['nr']] = true; }
                unset($t, $p);
            }
            if (HinweisLieferung::zuViele(count($weg), count($da) + count($weg))) { $wo = array_count_values($weg); arsort($wo); throw new \InvalidArgumentException(count($weg) . ' Patienten: ' . array_key_first($wo)); }
            $einzeln = (static function () use ($schluessel, $name, $platz, $lauf, $von, $da): \Generator {
                for ($i = 1; $i <= $von; $i++) foreach (json_decode(self::klar($schluessel, $name($i), $platz, $lauf, $i, $von), true, 16, JSON_THROW_ON_ERROR)['patienten'] as $p) if (isset($da[$p['nr']])) yield HinweisLieferung::sauber($p);
            })();
            $n = Patienten::uebernehmen($k, $kopf, count($da), $einzeln, ['platz' => $platz, 'lauf' => $lauf, 'kennung' => $l['kennung'], 'marke' => $l['marke'], 'ausgelassen' => count($weg)], Einst::lesen('hinweise.wenig') === true);
            if ($n >= 0 && isset($kopf['termine']) && Termine::an()) { Termine::artenMerken($arten ?? []); Termine::wunsch(true); }
        } catch (\InvalidArgumentException $e) { $n = -2; $frage['stelle'] = mb_substr($e->getMessage(), 0, 160); }
        self::verwerfen();
        if ($n < 0) { Empfang::fehler($n === -1 ? 'wenig' : 'format', $frage, 'hinweise'); return ['ok' => false]; }
        Speicher::schreiben(static function (): void { foreach (['lauf', 'fehler', 'wenig'] as $x) Einst::weg('hinweise.' . $x); });
        return ['ok' => true, 'fertig' => true];
    }

    public static function klar(array $schluessel, string $datei, string $platz, string $lauf, int $i, int $von, string $lieferung = 'hinweise'): string {
        return Huelle::oeffnen($schluessel, json_decode((string)file_get_contents($datei), true), $platz, $lauf, "$lieferung|$i|$von") ?? throw new \InvalidArgumentException('Paket');
    }

    /** Ausgeschaltet oder anderer Rechner: alles weg */
    public static function weg(): void {
        Patienten::loeschen(); Termine::weg();
        foreach (['lauf', 'fehler', 'wenig'] as $x) if (Einst::lesen('hinweise.' . $x) !== null) Einst::weg('hinweise.' . $x);
    }
}
