<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wie oft einem Patienten eine Vorsorgeuntersuchung zusteht und wann die letzte war – für den Recall der Basis. Der Abstand steht im Regelpaket („abstaende“, docs/REGELPAKETE.md): bei
 * Eingeschriebenen der ihres HZV-Vertrags, sonst der der KV. Hinaus gehen nur Abstand, Datum und ob er aus der HZV kommt, nie der Vertrag. Es zählen Kalenderjahre: fällig am 1. Januar.
 */
final class Abstand {
    /** Wofür es Abstände gibt; dieselben Namen in Recall::FUER der Basis (Test) */
    public const FUER = ['gu', 'haut'];
    /** Zeitraum im Regelpaket → Schreibweise des Recalls */
    public const ZEITRAUM = ['kalenderjahr' => '1j', '2kalenderjahre' => '2j', '3kalenderjahre' => '3j', '24monate' => '24m', '36monate' => '36m', 'jemals' => 'einmal'];

    /** Vertrag, in dem jemand eingeschrieben ist; '' = in keinem, null = nicht bekannt oder woanders eingeschrieben */
    public static function vertrag(array $p): ?string {
        if (!is_array($p['hzv'] ?? null)) return null;
        foreach (['aktiv', 'bestaetigt'] as $stand) foreach ($p['hzv'] as $x) if ($x[1] === $stand) return (string)$x[0];
        return $p['hzv'] ? null : '';
    }
    /** Der Eintrag aus dem Regelpaket, der für diesen Patienten gilt; null = keiner (zu jung, Vertrag ohne Angabe, Einschreibung nicht bekannt). @return array<string,mixed>|null dazu von = hzv | kv */
    public static function gilt(array $paket, array $p, string $fuer, ?int $alter): ?array {
        $v = self::vertrag($p); if ($v === null || $alter === null) return null;
        $l = []; if ($v === '') $l = $paket['abstaende']['kv'] ?? []; else foreach ($paket['abstaende']['hzv'] ?? [] as $n => $x) if (Patientenhinweise::vertrag($v, (string)$n)) $l = $x;
        foreach ($l as $x) if ($x['fuer'] === $fuer && $alter >= $x['alter_ab'] && $alter <= ($x['alter_bis'] ?? 199)) return $x + ['von' => $v === '' ? 'kv' : 'hzv'];
        return null;
    }
    /** Letzte Untersuchung in dieser Praxis: Tag, aus älteren Jahren nur der Monat (JJJJ-MM); '' = keine bekannt */
    public static function letzte(array $paket, array $p, array $ziffern): string {
        static $gemerkt = []; $s = implode(',', $ziffern) . '|' . count($paket['gruppen']);
        $ist = $gemerkt[$s] ??= array_map(static fn(string $b): array => array_fill_keys(array_map(static fn(string $z): string => Patientenhinweise::norm($z, $b), Ziffernsuche::auf($paket, $ziffern)), true), ['ebm' => 'ebm', 'hzv' => 'hzv']); $aus = '';
        static $dabei = []; $da = &$dabei[$s]; $gilt = static fn(string $z, string $b): bool => isset($ist[$b][Patientenhinweise::norm($z, $b)]);      // je Ziffer nur einmal nachsehen
        foreach ($p['faelle'] ?? [] as $f) if (isset($ist[$b = $f['b']])) foreach ($f['l'] as $e) foreach ($e[2] as $z) if ($da[$b][$z] ??= $gilt((string)$z, $b)) $aus = max($aus, (string)$e[0]);
        foreach ((array)($p['letzte'] ?? []) as $z => $m) if ($da['letzte'][$z] ??= $gilt((string)$z, 'ebm') || $gilt((string)$z, 'hzv')) foreach ((array)$m as $x) $aus = max($aus, (string)$x);
        return $aus;
    }
    /** Ab wann die nächste zusteht; $heute, wenn keine letzte bekannt ist, '' = keine mehr. Rechnet wie Recall::naechster der Basis (Test). */
    public static function naechste(string $abstand, string $letzte, string $heute): string {
        if ($letzte === '') return $heute;
        if ($abstand === 'einmal') return '';
        if (str_ends_with($abstand, 'j')) return sprintf('%04d-01-01', (int)substr($letzte, 0, 4) + (int)$abstand);
        $m = (int)substr($letzte, 0, 4) * 12 + (int)substr($letzte, 5, 2) - 1 + (int)$abstand; $erster = sprintf('%04d-%02d-01', intdiv($m, 12), $m % 12 + 1);
        return substr($erster, 0, 8) . sprintf('%02d', min((int)(substr($letzte, 8, 2) ?: 1), (int)date('t', (int)strtotime($erster . ' 12:00:00'))));
    }
    /** Reichen die Zahlen aus T2med so weit zurück, dass „keine bekannt“ auch „keine gewesen“ heißt? Dieselbe Prüfung wie bei den Hinweisen (Patientenhinweise::fehlt). $stand = Lieferung */
    public static function reicht(array $paket, array $p, array $ziffern, string $zeitraum, string $heute, array $stand): bool {
        $jahr = (int)substr($heute, 0, 4); $m = $jahr * 12 + (int)substr($heute, 5, 2) - 1;
        $von = match ($zeitraum) { 'kalenderjahr' => "$jahr-01-01", '2kalenderjahre' => ($jahr - 1) . '-01-01', '3kalenderjahre' => ($jahr - 2) . '-01-01', default => sprintf('%04d-%02d-01', intdiv($m - ($n = ['24monate' => 24, '36monate' => 36][$zeitraum] ?? Patientenhinweise::JEMALS), 12), ($m - $n) % 12 + 1) };
        if (Quartal::gueltig($stand['ab'] ?? null) && Quartal::beginn($stand['ab']) <= $von) return true;
        if (!is_array($p['letzte'] ?? null) || ($stand['seit'] ?? '9999') > substr($von, 0, 7)) return false;
        foreach (Ziffernsuche::auf($paket, $ziffern) as $z) foreach (['ebm', 'hzv'] as $b) if (!Patientenhinweise::gedeckt($stand['letzte'] ?? [], (string)$z, $b)) return false;
        return true;
    }
    /** In Worten, gleich wie Recall::abstandText der Basis (Test) */
    public static function text(string $abstand): string { $n = (int)$abstand; return match (true) { $abstand === 'einmal' => 'einmal', str_ends_with($abstand, 'm') && $n % 12 !== 0 => "alle $n Monate", default => ($j = str_ends_with($abstand, 'm') ? intdiv($n, 12) : $n) === 1 ? 'jedes Jahr' : "alle $j Jahre" }; }

    /** Angaben zu einem Patienten für die Übergabe. @return array{0:string, 1:string, 2:string}|null Abstand, letzte, hzv | kv */
    public static function fuer(array $paket, array $p, string $fuer, ?int $alter): ?array {
        $x = self::gilt($paket, $p, $fuer, $alter);
        return $x === null ? null : [self::ZEITRAUM[$x['zeitraum']], self::laut($p, $fuer, $eigene = self::letzte($paket, $p, $x['ziffern'])) ?: $eigene, $x['von']];
    }
    /** Vermerk „in den Recall gegeben“ je Untersuchung. Der Name steht im Klartext in der Datenbank und sagt deshalb nichts Medizinisches. */
    private const MERKER = ['gu' => 'l-vor-1', 'haut' => 'l-vor-2'];
    /** Merken, wer schon in den Recall gegeben ist; gilt bis zur nächsten Untersuchung. @param array<array-key, string> $letzte Kennung → letzte Untersuchung */
    public static function gegeben(\PraxisherzModul $k, string $fuer, array $letzte, string $wer): void {
        Patienten::alleMerken($k, array_map(static fn(string $t): array => ['nach' => substr($t, 0, 7)], $letzte), self::MERKER[$fuer], '', 'immer', $wer);
    }
    /** Jetzt fällig und noch zu tun: ohne künftigen Termin und noch nicht in den Recall gegeben – dort steht derselbe Patient sonst noch einmal. */
    public static function offen(\PraxisherzModul $k, string $fuer, ?array $liste = null): int {
        $m = self::MERKER[$fuer]; $da = Patienten::gemerkt($k, [$m], ''); $heute = Quartal::heute();
        return count(array_filter($liste ?? self::eingeschriebene($k, $fuer)['liste'], static fn(array $x): bool => $x['naechste'] <= $heute && $x['termin'] === '' && ($da[$x['kennung']][$m]['nach'] ?? null) !== substr($x['abstand'][1], 0, 7)));
    }
    /** Zuletzt laut Patient in einer anderen Praxis (Bogenangaben); '' = nicht bekannt, oder die eigene Abrechnung ist aus demselben oder einem späteren Kalenderjahr und geht vor */
    private static function laut(array $p, string $fuer, string $eigene): string { $m = Bogenangaben::wann($p, ['gu' => 'checkup', 'haut' => 'haut'][$fuer]); return $m !== '' && substr($m, 0, 4) > substr($eigene, 0, 4) ? $m : ''; }
    /** Nennt ein Vertrag dieser Praxis dafür einen Abstand? */
    public static function da(string $fuer): bool { foreach (Patienten::paket()['abstaende']['hzv'] ?? [] as $l) foreach ($l as $x) if ($x['fuer'] === $fuer) return true; return false; }

    /** Benutzt die Praxis in diesem Vertrag keine der Ziffern, nach denen dafür gefragt wird? Dann stehen seine Patienten nicht in der Liste und werden nicht vorgemerkt. */
    private static function nieBenutzt(array $paket, string $v, string $fuer): bool {
        if (!ZifferAus::alle()) return false;
        $z = []; foreach ($paket['abstaende']['hzv'] ?? [] as $n => $l) if (Patientenhinweise::vertrag($v, (string)$n)) foreach ($l as $x) if ($x['fuer'] === $fuer) array_push($z, ...Ziffernsuche::auf($paket, $x['ziffern']));
        // Nach mancher Ziffer fragt in diesem Vertrag keine Regel, dann gibt es für sie auch keinen Schalter
        $gefragt = ZifferAus::gefragt(); $z = array_filter(array_unique(array_map('strval', $z)), static fn(string $x): bool => isset($gefragt[ZifferAus::schluessel('hzv', $v, $x)]));
        return ZifferAus::jede('hzv', $v, array_values($z));
    }

    /**
     * Alle Eingeschriebenen mit ihrem nächsten Termin, wer am längsten wartet zuerst; „bogen“ = letzte Untersuchung laut Patient, wenn mit ihr gerechnet ist, sonst ''. Verstorbene fehlen; wer „nicht mehr bei uns“ oder nur zur Vertretung hier ist, zählt nur in „weg“, wessen letzte Untersuchung sich nicht feststellen lässt (die Zahlen reichen nicht so weit zurück), nur in „unklar“. „ausgetreten“ = ohne Einschreibung, aber in den letzten
     * Quartalen noch über die HZV hier: Ein schon Vorgemerkter bekommt damit den Abstand der KV, neu vorgemerkt wird er nicht.
     * @return array{liste:list<array{kennung:string, nr:string, abstand:array{0:string,1:string,2:string}, naechste:string, termin:string, bogen:string}>, ausgetreten:array<array-key, array{0:string,1:string,2:string}>, weg:int, unklar:int}
     */
    public static function eingeschriebene(\PraxisherzModul $k, string $fuer): array {
        $paket = Patienten::paket(); $aus = ['liste' => [], 'ausgetreten' => [], 'weg' => 0, 'unklar' => 0]; if ($paket === null || !Patienten::da()) return $aus;
        $nie = [];      // Vertrag → alle Ziffern dieser Untersuchung sind dort ausgeschaltet (ZifferAus)
        $leute = Personen::alle(); $heute = Quartal::heute(); $stand = Patienten::stand() ?? []; $gedeckt = [];
        foreach (Patienten::jeder($k) as $n => $p) {
            $nr = (string)$p['nr']; $x = self::fuer($paket, $p, $fuer, Personen::alter($leute[$nr]['geburt'] ?? '')); if ($x === null) continue;
            if ($x[2] !== 'kv' && ($nie[$v = (string)self::vertrag($p)] ??= self::nieBenutzt($paket, $v, $fuer))) continue;
            if (Auslassen::grund($nr) !== '') { if ($x[2] !== 'kv') $aus['weg']++; continue; }
            if ($x[2] === 'kv') { if (array_filter($p['faelle'] ?? [], static fn(array $f): bool => $f['b'] === 'hzv')) $aus['ausgetreten'][$nr] = $x; continue; }
            if ($x[1] === '') {          // sonst stünde jemand als fällig da, der erst vor Kurzem untersucht wurde
                $g = self::gilt($paket, $p, $fuer, Personen::alter($leute[$nr]['geburt'] ?? '')); $s = $g['zeitraum'] . implode(',', $g['ziffern']) . (is_array($p['letzte'] ?? null) ? '+' : '');
                if (!($gedeckt[$s] ??= self::reicht($paket, $p, $g['ziffern'], $g['zeitraum'], $heute, $stand))) { $aus['unklar']++; continue; }
            }
            if (($naechste = self::naechste($x[0], $x[1], $heute)) !== '') $aus['liste'][] = ['kennung' => (string)$n, 'nr' => $nr, 'abstand' => $x, 'naechste' => $naechste, 'termin' => Termine::an() ? Termine::tag($p) : '', 'bogen' => isset($p['bogen']) && self::laut($p, $fuer, self::letzte($paket, $p, self::gilt($paket, $p, $fuer, Personen::alter($leute[$nr]['geburt'] ?? ''))['ziffern'])) !== '' ? $p['bogen'][['gu' => 'checkup', 'haut' => 'haut'][$fuer]] : ''];
        }
        usort($aus['liste'], static fn(array $a, array $b): int => [$a['naechste'], $a['abstand'][1] === '', $a['abstand'][1], $a['nr']] <=> [$b['naechste'], $b['abstand'][1] === '', $b['abstand'][1], $b['nr']]);
        return $aus;
    }
}
