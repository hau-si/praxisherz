<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Summen aus der Datensicherung lesen und prüfen: derselbe Text, ob ihn der Agent schickt oder jemand die Summen-Datei einliest. Alles oder nichts; Meldungen nennen nie einen Wert daraus. */
final class Lieferung {
    /** @return array{format:int, art:string, stufe:string, stand:string, zuordnung:string, vorgaben:string, quartale:list<array<string,mixed>>} @throws \InvalidArgumentException */
    public static function lesen(string $json): array {
        if (strlen($json) > Huelle::MAX_KLAR) throw new \InvalidArgumentException('Die Datei ist zu groß.');
        if (str_starts_with($json, "\xEF\xBB\xBF")) $json = substr($json, 3);
        try { $o = json_decode($json, false, 16, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \InvalidArgumentException('Das ist keine Summen-Datei von Praxisherz.'); }
        if ($o instanceof \stdClass && ($o->art ?? null) === 'praxisherz-sicherung-zuordnung') throw new \InvalidArgumentException('Das ist die Zuordnungsdatei. Ein Admin lädt sie unter Einrichtung → T2med → Zahlen aus T2med hoch.');
        if (!$o instanceof \stdClass || ($o->art ?? null) !== 'praxisherz-auswertung-summen') throw new \InvalidArgumentException('Das ist keine Summen-Datei von Praxisherz.');
        Schema::pruefen(dirname(__DIR__) . '/lib/summen.schema.json', $o);
        $d = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        self::regeln($d);
        return $d;
    }

    /** Was ein Schema nicht ausdrücken kann */
    private static function regeln(array $d): void {
        $stand = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', $d['stand']);
        if ($stand === false || $stand->format('Y-m-d\TH:i:s\Z') !== $d['stand']) self::nein('Stand');
        $tag = Quartal::tagVon($stand->getTimestamp());
        self::einmal(array_column($d['quartale'], 'q'), 'Quartal');
        foreach ($d['quartale'] as $q) {
            if (Quartal::beginn($q['q']) > $tag) self::nein('Quartal nach dem Stand');
            self::einmal(array_map(static fn(array $z): string => $z['b'] . "\t" . $z['v'] . "\t" . $z['z'] . "\t" . $z['a'], $q['zeilen']), 'Zeile');
            foreach ($q['zeilen'] as $z) {
                if (($z['v'] !== '') !== ($z['b'] === 'hzv') || ($z['a'] !== '' && $z['b'] !== 'goae') || ($z['p'] > 0 && $z['b'] !== 'ebm')) self::nein('Zeile');
                if ($z['o'] > $z['n'] || ($z['o'] === $z['n'] && $z['s'] !== 0) || array_sum($z['arzt']) !== $z['n']) self::nein('Anzahl');
            }
            self::einmal(array_map(static fn(array $f): string => $f['b'] . "\t" . $f['v'], $q['faelle']), 'Fälle');
            foreach ($q['faelle'] as $f) {
                if (($f['v'] !== '') !== ($f['b'] === 'hzv') || Gruppen::ohneFassung($f['v']) !== $f['v'] || (isset($f['hzv']) && $f['b'] !== 'ebm')) self::nein('Fälle');
                if ($f['raus'] > $f['faelle'] || $f['patienten'] > $f['faelle'] || ($f['hzv'] ?? 0) > $f['faelle'] || (isset($f['schein']) && array_sum($f['schein']) !== $f['faelle'])) self::nein('Fälle');
            }
            foreach (['hzv' => 'HZV', 'gruppen' => 'Gruppen'] as $k => $name) {
                self::einmal(array_map(static fn(array $x): string => ($x['id'] ?? '') . "\t" . $x['v'], $q[$k] ?? []), $name);
                foreach ($q[$k] ?? [] as $x) if (Gruppen::ohneFassung($x['v']) !== $x['v'] || ($k === 'hzv' && $x['v'] === '')) self::nein($name);
            }
            foreach ($q['hzv'] ?? [] as $x) if ($x['neu'] > $x['aktiv']) self::nein('HZV');
            self::einmal(array_column($q['zeit'] ?? [], 'arzt'), 'Zeit');
            self::einmal(array_column($q['dmp'] ?? [], 'p'), 'Programm');
            foreach ($q['dmp'] ?? [] as $x) self::programm($x);
        }
    }
    private static function programm(array $x): void {
        if (array_sum($x['abstand']) !== $x['folge'] || $x['beide_davor'] > $x['abstand']['1']) self::nein('Programm');
        if (isset($x['abstand_versandt']) && (array_sum($x['abstand_versandt']) !== $x['folge'] || $x['abstand_versandt']['1'] > $x['abstand']['1'] || $x['abstand_versandt']['keine'] !== $x['abstand']['keine'])) self::nein('Programm');
        $versand = count(array_intersect_key($x, ['nicht_versandt' => 1, 'nicht_versandt_erst' => 1, 'versand_unklar' => 1]));
        if ($versand === 0 && !isset($x['fristen'])) return;
        if ($versand !== 3 || $x['nicht_versandt_erst'] > min($x['nicht_versandt'], $x['erst']) || $x['nicht_versandt'] - $x['nicht_versandt_erst'] > $x['folge']) self::nein('Programm');
        self::einmal(array_column($x['fristen'] ?? [], 'id'), 'Frist');
        foreach ([[], ...$x['fristen'] ?? []] as $f) {
            $f += ['erst' => 0, 'folge' => 0];
            if ($f['erst'] > $x['erst'] || $f['folge'] > $x['folge'] || $f['erst'] + $f['folge'] + $x['nicht_versandt'] + $x['versand_unklar'] > $x['erst'] + $x['folge']) self::nein('Programm');
        }
    }
    private static function einmal(array $l, string $was): void { if (count(array_unique($l, SORT_STRING)) !== count($l)) self::nein($was . ' doppelt'); }
    private static function nein(string $was): never { throw new \InvalidArgumentException('Die Summen passen nicht zusammen (' . $was . ').'); }
}
