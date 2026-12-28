<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Lieferung „hinweise“ des Agents (lib/hinweise.schema.json) lesen und prüfen, je Patient das Format von Patientenhinweise. Kommt in Teilen: jeden mit lesen(), dann alle mit zusammen();
 * übernommen wird nur das Ganze. Passt etwas bei einem einzelnen Patienten nicht, bleibt nur er weg; sind es zu viele, scheitert die Lieferung. Enthält Gesundheitsdaten zur Patientennummer, deshalb nennt keine Meldung einen Wert, und es gibt bewusst keinen Weg über eine Datei.
 */
final class HinweisLieferung {
    /** So viele Patienten dürfen wegbleiben: 20, bei großen Praxen 2 % */
    public static function zuViele(int $weg, int $alle): bool { return $weg > max(20, intdiv($alle, 50)); }

    /** Monate vor 2000 (alte Übernahmen, Tippfehler) helfen keiner Regel; an einem davon scheiterte sonst die ganze Lieferung. */
    public static function sauber(array $p): array {
        foreach ($p['letzte'] ?? [] as $z => $m) {
            if (!is_array($m)) continue;
            $m = array_values(array_filter($m, static fn(mixed $x): bool => !is_string($x) || !preg_match('/^[01][0-9]{3}-/', $x)));
            if ($m) $p['letzte'][$z] = $m; else unset($p['letzte'][$z]);
        }
        return $p;
    }

    /** @param list<string> $gesperrt Anfänge aus dem Regelpaket, die nie ankommen dürfen @param array<string,string> $weg ausgelassene Patienten: Nummer → Stelle, ohne Wert @return array<string,mixed> @throws \InvalidArgumentException */
    public static function lesen(string $json, array $gesperrt, array &$weg = []): array {
        if (strlen($json) > Huelle::MAX_KLAR) throw new \InvalidArgumentException('Die Lieferung ist zu groß.');
        try { $o = json_decode($json, false, 16, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \InvalidArgumentException('Das ist keine Lieferung für Hinweise.'); }
        if (!$o instanceof \stdClass || ($o->art ?? null) !== 'praxisherz-auswertung-hinweise') throw new \InvalidArgumentException('Das ist keine Lieferung für Hinweise.');
        $seit = is_string($o->seit ?? null) && preg_match('/^19[0-9]{2}-(0[1-9]|1[0-2])$/D', $o->seit) === 1 ? '2000-01' : null; if ($seit !== null) $o->seit = $seit;      // Praxen, deren Leistungen vor 2000 beginnen
        $datei = dirname(__DIR__) . '/lib/hinweise.schema.json'; $alle = $o->patienten ?? null;
        if (is_array($alle)) { if (count($alle) > 400) self::nein('Patienten'); $o->patienten = []; }
        Schema::pruefen($datei, $o); unset($o->zuschlag, $o->terminarten);
        $d = json_decode($json, true, 16, JSON_THROW_ON_ERROR); $d['seit'] = $seit ?? $d['seit']; $liste = $d['patienten'];
        self::einmal(array_map(static fn(mixed $p): string => is_array($p) && is_string($p['nr'] ?? null) ? $p['nr'] : '', $liste), 'Patient');
        [$heute, $jetzt, $sperre] = self::regeln($d, $gesperrt); $d['patienten'] = [];
        // Das Schema unterscheidet Liste und Objekt, deshalb das Original; nur „letzte“ ist gesäubert
        foreach ($liste as $i => $p) if (is_array($p) && ($alle[$i]->letzte ?? null) instanceof \stdClass) $alle[$i]->letzte = (object)self::sauber($p)['letzte'];
        $o->patienten = $alle; $einzeln = false;
        try { Schema::pruefen($datei, $o); } catch (\InvalidArgumentException) { $einzeln = true; }      // dann jeden für sich ansehen
        foreach ($liste as $i => $p) {
            $nr = is_array($p) && is_string($p['nr'] ?? null) && preg_match('/^[1-9][0-9]{0,11}$/D', $p['nr']) === 1 ? $p['nr'] : self::nein('Patientennummer');
            $p = self::sauber($p);
            try {
                if ($einzeln) { $o->patienten = [$alle[$i]]; Schema::pruefen($datei, $o); }
                self::patient($p, $d, $heute, $jetzt, $sperre); $d['patienten'][] = $p;
            } catch (\InvalidArgumentException $e) { if (preg_match('/gesperrte|unbekanntes Feld/', $e->getMessage())) throw $e; $weg[$nr] = $e->getMessage(); }
        }
        return $d;
    }

    /** Was ein Schema nicht ausdrücken kann: Kopf und Zuschläge. @return array{0:string, 1:string, 2:\Closure} */
    private static function regeln(array $d, array $gesperrt): array {
        $stand = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', $d['stand']);
        if ($stand === false || $stand->format('Y-m-d\TH:i:s\Z') !== $d['stand']) self::nein('Stand');
        $heute = Quartal::tagVon($stand->getTimestamp()); $jetzt = Quartal::vom($heute);
        if ($d['nr'] > $d['von'] || $d['ab'] > $jetzt || $d['seit'] > substr($heute, 0, 7) || ($d['nr'] > 1 && (isset($d['zuschlag']) || isset($d['terminarten'])))) self::nein('Kopf');
        $sperre = static function (string $c) use ($gesperrt): void { foreach ($gesperrt as $g) if (str_starts_with($c, $g)) self::nein('gesperrte Diagnose'); };
        self::einmal(array_map(static fn(array $z): string => $z['v'] . "\t" . $z['z'], $d['zuschlag'] ?? []), 'Zuschlag');
        foreach ($d['zuschlag'] ?? [] as $z) foreach ($z['d'] as [$c]) {
            $sperre($c); foreach ($gesperrt as $g) if (str_ends_with($c, '*') && str_starts_with($g, substr($c, 0, -1))) self::nein('gesperrte Diagnose');
        }
        return [$heute, $jetzt, $sperre];
    }

    /** Dasselbe für einen Patienten */
    private static function patient(array $p, array $d, string $heute, string $jetzt, \Closure $sperre): void {
        if (isset($p['naechster_termin']) && (!isset($d['termine']) || $p['naechster_termin'] <= $heute || !checkdate(...array_map('intval', [substr($p['naechster_termin'], 5, 2), substr($p['naechster_termin'], 8, 2), substr($p['naechster_termin'], 0, 4)])))) self::nein('Termin');
        foreach ($p['faelle'] as $f) {
            if ($f['q'] > $jetzt || ($f['v'] !== '') !== ($f['b'] === 'hzv') || (isset($f['schein']) && $f['b'] !== 'ebm')) self::nein('Fall');
            foreach ($f['l'] as [$tag]) if (!checkdate((int)substr($tag, 5, 2), (int)substr($tag, 8, 2), (int)substr($tag, 0, 4)) || $tag > $heute || Quartal::vom($tag) !== $f['q']) self::nein('Tag');
            foreach ($f['d'] as [$c, $s]) { $sperre($c); if ($s === 'G' && !$f['gesichert']) self::nein('gesichert'); }
        }
        foreach ($p['dauer'] as [$c]) $sperre($c);
        foreach ($p['letzte'] as $m) if ($m[0] > substr($heute, 0, 7) || (isset($m[1]) && $m[1] >= $m[0])) self::nein('letzte Monate');
        self::einmal(array_column($p['hzv'] ?? [], 0), 'Vertrag');
        foreach ($p['hzv'] ?? [] as [, $s, $q]) if ($q > $jetzt || ($s === 'bestaetigt' && $q === $jetzt)) self::nein('Teilnahme');
        self::einmal(array_map(static fn(array $x): string => implode("\t", $x), $p['vertretung'] ?? []), 'Vertretung');
        foreach ($p['vertretung'] ?? [] as [, $q]) if ($q > $jetzt) self::nein('Vertretung');
        self::einmal(array_column($p['dmp'] ?? [], 0), 'Programm');
        foreach ($p['dmp'] ?? [] as [, $q]) if ($q > $jetzt) self::nein('Programm');
        if (isset($p['dmp2']) && !isset($d['dmp2'])) self::nein('Dokumentation');
        $je = []; foreach ($p['dmp2'] ?? [] as $x) {
            $gut = static fn(string $n): bool => !isset($x[$n]) || $x[$n] === 'unklar' || ($x[$n] <= $heute && checkdate((int)substr($x[$n], 5, 2), (int)substr($x[$n], 8, 2), (int)substr($x[$n], 0, 4)));
            if ($x['q'] > $jetzt || ($je[$x['p']] = ($je[$x['p']] ?? 0) + 1) > 2 || !$gut('tag') || !$gut('stand_tag') || !$gut('fehler') || isset($x['quittung']) !== (($x['stand'] ?? '') === 'quittiert') || (isset($x['quittung']) && isset($x['fehler']))) self::nein('Dokumentation');
        }
    }

    /**
     * Alle Teile einer Lieferung, jeder schon mit lesen() geprüft. @param list<array<string,mixed>> $teile
     * @return array{stand:string, zuordnung:string, vorgaben:string, ab:string, seit:string, zuschlag:?list<array<string,mixed>>, patienten:array<string,array<string,mixed>>} patienten nach Nummer
     */
    public static function zusammen(array $teile): array {
        usort($teile, static fn(array $a, array $b): int => $a['nr'] <=> $b['nr']);
        if (!$teile || array_column($teile, 'nr') !== range(1, $teile[0]['von'])) self::nein('Teile');
        $kopf = static fn(array $t): array => array_diff_key($t, ['nr' => 1, 'zuschlag' => 1, 'terminarten' => 1, 'patienten' => 1]); $p = [];
        foreach ($teile as $t) {
            if ($kopf($t) !== $kopf($teile[0])) self::nein('Teile');
            foreach ($t['patienten'] as $x) { if (isset($p[$x['nr']])) self::nein('Patient doppelt'); $p[$x['nr']] = $x; }
        }
        return array_intersect_key($teile[0], ['stand' => 1, 'zuordnung' => 1, 'vorgaben' => 1, 'ab' => 1, 'seit' => 1]) + ['zuschlag' => $teile[0]['zuschlag'] ?? null, 'patienten' => $p];
    }

    private static function einmal(array $l, string $was): void { if (count(array_unique($l, SORT_STRING)) !== count($l)) self::nein($was . ' doppelt'); }
    private static function nein(string $was): never { throw new \InvalidArgumentException('Die Angaben passen nicht zusammen (' . $was . ').'); }
}
