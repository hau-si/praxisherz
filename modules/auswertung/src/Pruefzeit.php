<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Prüfzeiten der KV (EBM Anhang 3): Minuten je Ziffer mal Anzahl. Eine Näherung: Notdienst, dringende Besuche und Zu- oder Abschläge auf Pauschalen kennt die Statistik nicht.
 * Je Arzt ist das Leistungskontrolle: ab Werk aus (Einstellung „pruefzeit_arzt“), dazu das Recht „aerzte“. HZV-Leistungen zählen nicht mit.
 */
final class Pruefzeit {
    public static function paket(): array { return Regelwerk::pruefzeiten() ?? ['name' => '', 'url' => '', 'stunden_quartal' => 780, 'stunden_tag' => 12, 'tage' => 3, 'ziffern' => []]; }
    public static function jeArzt(): bool { return Einst::lesen('pruefzeit_arzt', false) === true; }

    /** „03230V“ zählt wie „03230“ */
    private static function eintrag(string $ziffer, string $q): ?array {
        $z = self::paket()['ziffern']; $e = $z[$ziffer] ?? $z[(string)preg_replace('/[A-Za-z]{1,2}$/D', '', $ziffer)] ?? null;
        return $e === null || (isset($e['bis']) && $q > $e['bis']) ? null : $e;
    }
    /** Minuten einer Ziffer im Tagesprofil; 0 = zählt dort nicht */
    public static function amTag(string $ziffer, string $q): int { return self::eintrag($ziffer, $q)['tag'] ?? 0; }
    /** @param iterable<array{ziffer:string, anzahl:int|string}> $zeilen @return array{0:int, 1:int} Minuten von, bis (verschieden nur, wenn die Pauschale ohne Altersstufe dasteht) */
    public static function minuten(iterable $zeilen, string $q): array {
        $a = $b = 0;
        foreach ($zeilen as $z) if (($e = self::eintrag((string)$z['ziffer'], $q)) !== null) { $a += $e['min'] * (int)$z['anzahl']; $b += ($e['max'] ?? $e['min']) * (int)$z['anzahl']; }
        return [$a, $b];
    }
    /** Minuten je Arzt in einem Quartal. @return array<string, array{0:int, 1:int}> Kürzel → von, bis; die meisten zuerst */
    public static function aerzte(string $q): array {
        $e = Einlesen::aktiv($q, 'ebm'); $je = []; $aus = [];
        if ($e === null) return [];
        foreach (Speicher::zeilen("SELECT kuerzel, ziffer, anzahl FROM anteile WHERE einlesung = ? AND art = 'arzt'", [$e['id']]) as $z) $je[(string)$z['kuerzel']][] = $z;
        foreach ($je as $wer => $z) $aus[$wer] = self::minuten($z, $q);
        uasort($aus, static fn(array $x, array $y): int => $y[1] <=> $x[1]);
        return $aus;
    }
    /** Tage je Arzt über der Tagesgrenze, nur aus der Sicherung und nur, solange eingeschaltet. @return array<string,int> */
    public static function tage(string $q): array {
        if (!self::jeArzt()) return [];
        return array_column(Sicherung::quartal($q)['zeit'] ?? [], 'tage', 'arzt');
    }
    /** Vorgabe für den Agent: nur Ziffern, die ins Tagesprofil zählen. @return array{grenze:int, minuten:array<string,int>} */
    public static function vorgabe(): array {
        $p = self::paket();
        return ['grenze' => $p['stunden_tag'] * 60, 'minuten' => array_filter(array_map(static fn(array $e): int => $e['tag'] ?? 0, $p['ziffern']))];
    }
    /** Ein- und Ausschalten; aus: die Tage je Arzt sind sofort weg. */
    public static function schalten(bool $an): void {
        Speicher::schreiben(static function () use ($an): void {
            Einst::setzen('pruefzeit_arzt', $an);
            if (!$an) foreach (Sicherung::quartale() as $q => $d) if (isset($d['zeit'])) { unset($d['zeit']); Speicher::tun('UPDATE sicherung SET daten = ? WHERE quartal = ?', [(string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $q]); }
        });
    }
}
