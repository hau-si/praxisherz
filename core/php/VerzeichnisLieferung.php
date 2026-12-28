<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Lieferung „verzeichnis“ des Agents (core/t2med/verzeichnis.schema.json) lesen und prüfen: Stammdaten und HZV-Teilnahme aus der Datensicherung für das Patientenverzeichnis.
 * Kommt in Teilen: jeden mit lesen(), dann alle mit zusammen(); übernommen wird nur das Ganze. Meldungen nennen nie einen Wert. Hier wird nichts gespeichert.
 */
final class VerzeichnisLieferung {
    public const MAX = 8_000_000;

    /** @return array<string,mixed> @throws \InvalidArgumentException */
    public static function lesen(string $json): array {
        if (strlen($json) > self::MAX) throw new \InvalidArgumentException('Die Lieferung ist zu groß.');
        try { $o = json_decode($json, false, 16, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \InvalidArgumentException('Das ist keine Lieferung für das Patientenverzeichnis.'); }
        if (!$o instanceof \stdClass || ($o->art ?? null) !== 'praxisherz-verzeichnis') throw new \InvalidArgumentException('Das ist keine Lieferung für das Patientenverzeichnis.');
        Schema::pruefen(dirname(__DIR__) . '/t2med/verzeichnis.schema.json', $o);
        $d = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        self::regeln($d);
        return $d;
    }

    private static function regeln(array $d): void {
        $stand = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', $d['stand']);
        if ($stand === false || $stand->format('Y-m-d\TH:i:s\Z') !== $d['stand']) self::nein('Stand');
        if ($d['nr'] > $d['von'] || ($d['nr'] > 1 && (isset($d['pins']) || isset($d['kuerzel'])))) self::nein('Teile');
        if (isset($d['auswahl'])) {
            $a = $d['auswahl']; self::einmal($a['aerzte'], 'Arzt');
            if ($a['seit'] !== '' && !checkdate((int)substr($a['seit'], 5, 2), (int)substr($a['seit'], 8, 2), (int)substr($a['seit'], 0, 4))) self::nein('Auswahl');
            if ($a['weg'] + $a['trotzdem'] > $a['alle'] || $a['ohne'] > $a['weg']) self::nein('Auswahl');
        }
        self::einmal(array_column($d['kuerzel'] ?? [], 'a'), 'Arzt');
        self::einmal($d['pinwahl'] ?? [], 'Pin'); self::einmal(array_column($d['pins'] ?? [], 'k'), 'Pin');
        if (empty($d['pinwahl']) && array_filter($d['patienten'], static fn(array $p): bool => isset($p['pin']))) self::nein('Pin');
        $heute = $stand->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d'); $jetzt = substr($heute, 0, 4) . '-' . intdiv((int)substr($heute, 5, 2) + 2, 3);
        self::einmal($d['vertraege'], 'Vertrag'); self::einmal(array_column($d['patienten'], 'nr'), 'Patient');
        $tag = static function (?string $t, string $was): void { if ($t !== null && !checkdate((int)substr($t, 5, 2), (int)substr($t, 8, 2), (int)substr($t, 0, 4))) self::nein($was); };
        foreach ($d['patienten'] as $p) {
            $tag($p['geburt'] ?? null, 'Geburtsdatum'); $tag($p['gestorben'] ?? null, 'Sterbedatum');
            if (max($p['geburt'] ?? '', $p['gestorben'] ?? '') > $heute || (isset($p['gestorben']) && $p['gestorben'] < ($p['geburt'] ?? ''))) self::nein('Datum');
            self::einmal(array_column($p['hzv'] ?? [], 'v'), 'Vertrag');
            foreach ($p['hzv'] ?? [] as $h) {
                $tag($h['beginn'] ?? null, 'Vertrag'); $tag($h['ende'] ?? null, 'Vertrag');
                if ($h['quartal'] > $jetzt || (isset($h['ende']) && $h['ende'] < ($h['beginn'] ?? '')) || ($h['stand'] === 'bestaetigt' && $h['quartal'] === $jetzt) || (in_array($h['stand'], ['aktiv', 'vertretung'], true) && $h['quartal'] !== $jetzt)) self::nein('Teilnahme');
            }
        }
    }

    /**
     * Alle Teile einer Lieferung, jeder schon mit lesen() geprüft. @param list<array<string,mixed>> $teile
     * @return array{stand:string, zuordnung:string, vertraege:list<string>, patienten:array<string,array<string,mixed>>} patienten nach Nummer
     */
    public static function zusammen(array $teile): array {
        usort($teile, static fn(array $a, array $b): int => $a['nr'] <=> $b['nr']);
        if (!$teile || array_column($teile, 'nr') !== range(1, $teile[0]['von'])) self::nein('Teile');
        $kopf = static fn(array $t): array => array_diff_key($t, ['nr' => 1, 'pins' => 1, 'kuerzel' => 1, 'patienten' => 1]); $p = [];
        foreach ($teile as $t) {
            if ($kopf($t) !== $kopf($teile[0])) self::nein('Teile');
            foreach ($t['patienten'] as $x) { if (isset($p[$x['nr']])) self::nein('Patient doppelt'); $p[$x['nr']] = $x; }
        }
        if (isset($teile[0]['auswahl']) && count($p) !== $teile[0]['auswahl']['alle'] - $teile[0]['auswahl']['weg']) self::nein('Auswahl');
        return ['stand' => $teile[0]['stand'], 'zuordnung' => $teile[0]['zuordnung'], 'vertraege' => $teile[0]['vertraege'], 'patienten' => $p];
    }

    private static function einmal(array $l, string $was): void { if (count(array_unique($l, SORT_STRING)) !== count($l)) self::nein($was . ' doppelt'); }
    private static function nein(string $was): never { throw new \InvalidArgumentException('Die Angaben passen nicht zusammen (' . $was . ').'); }
}
