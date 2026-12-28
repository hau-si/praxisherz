<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Erst- und Zweitbesuch im Quartal und Versicherungsart, wie sie der Patient auf der Homepage angibt. Erstbesuch = der erste im Quartal des gewünschten Termins, Zweitbesuch = jeder weitere im selben
 * Quartal; ein Termin im nächsten Quartal ist wieder ein Erstbesuch. Je Terminart: besuch ('' = beide, erst, zweit), zweit_ab (0 = sofort, 1 bis 90 = frühestens in so vielen Tagen, -1 = erst ab dem
 * nächsten Quartal) und zweit_wen ('' = alle, gesetzlich, privat). Für welche Versicherung eine Terminart ist, steht nur in Regeln::fuer. Dringende Terminarten sind immer ausgenommen.
 * Nach außen zählt allein, was der Patient angibt: Es wird nie mit Kalender oder Verzeichnis verglichen, sonst ließe sich ausprobieren, wer hier Patient ist. Dieselbe Rechnung steht im Browser
 * (passtBesuch in anfrage.js); hier wird die gebuchte Zeit noch einmal gegen die mitgeschickte Angabe geprüft.
 */
final class Besuch {
    public const WAHL = ['' => 'Erst- und Zweitbesuch', 'erst' => 'nur Erstbesuch', 'zweit' => 'nur Zweitbesuch'];
    public const WEN = ['' => 'alle', 'gesetzlich' => 'nur gesetzlich Versicherte', 'privat' => 'nur privat Versicherte und Selbstzahler'];
    public const NAECHSTES = -1;
    public const TAGE_MAX = 90;
    private const LAUT = ['gesetzlich' => 'gesetzlich', 'privat' => 'privat oder Selbstzahler'];

    private static function frei(array $a): bool { return (int)($a['dringend'] ?? 0) === 1 || (string)$a['kennung'] === Online::art(); }

    /** Für wen von beiden ist diese Terminart? [] = für alle; HZV zählt als gesetzlich, denn viele wissen nicht, ob sie eingeschrieben sind. @return list<string> */
    public static function versicherungen(array $a): array {
        if (self::frei($a)) return [];
        $v = Regeln::fuer($a)['versicherung'];
        $o = array_values(array_filter(['gesetzlich', 'privat'], static fn(string $x): bool => array_intersect($x === 'privat' ? ['privat'] : ['gesetzlich', 'hzv'], $v) !== []));
        return count($o) === 1 ? $o : [];
    }

    /** Macht sie zwischen Erst- und Zweitbesuch einen Unterschied? */
    public static function unterscheidet(array $a): bool { return !self::frei($a) && ((string)$a['besuch'] !== '' || (int)$a['zweit_ab'] !== 0); }

    /** Erster Tag, an dem ein Zweitbesuch möglich ist, '' = sofort. $vers = gesetzlich | privat | '' (nicht bekannt: dann gilt der Abstand nur, wenn er für alle gilt); $heute = Tag der Buchung */
    public static function fruehestens(array $a, string $vers, string $heute): string {
        if (self::frei($a) || !($n = (int)$a['zweit_ab']) || ((string)$a['zweit_wen'] !== '' && $a['zweit_wen'] !== $vers)) return '';
        $naechstes = Zeit::plus(Regeln::quartal($heute)[1], 1);
        return $n === self::NAECHSTES ? $naechstes : min(Zeit::plus($heute, $n), $naechstes);
    }

    /** Passt dieser Tag zu den Angaben? '' = ja, sonst versicherung | besuch | abstand. $war = „in diesem Quartal schon bei uns“, null = nicht gefragt */
    public static function hindernis(array $a, string $tag, ?bool $war, string $vers, string $heute): string {
        if (self::frei($a)) return '';
        if ($vers !== '' && ($v = self::versicherungen($a)) && !in_array($vers, $v, true)) return 'versicherung';
        if ($war === null) return '';
        $zweit = self::istZweiter($tag, $war, $heute);
        if ((string)$a['besuch'] !== '' && ($a['besuch'] === 'zweit') !== $zweit) return 'besuch';
        return $zweit && ($ab = self::fruehestens($a, $vers, $heute)) !== '' && $tag < $ab ? 'abstand' : '';
    }

    public static function istZweiter(string $tag, bool $war, string $heute): bool { return $war && Regeln::quartal($tag)[0] === Regeln::quartal($heute)[0]; }

    /** Felder dieser Terminart in soll.json; nur, was eine Rolle spielt. @return array<string,mixed> */
    public static function fuerHomepage(array $a): array {
        $abstand = !self::frei($a) && (int)$a['zweit_ab'] !== 0;
        return array_filter(['neu' => (int)$a['neu'] === 1, 'bogen' => (int)$a['neu'] === 1 && $a['bogen'] !== null && (int)$a['bogen_auto'] === 1, 'besuch' => self::frei($a) ? '' : (string)$a['besuch'], 'zweit_ab' => $abstand ? (int)$a['zweit_ab'] : 0, 'zweit_wen' => $abstand ? (string)$a['zweit_wen'] : '', 'versicherung' => self::versicherungen($a)[0] ?? '']);
    }

    // ---- Angaben des Patienten ------------------------------------------------------------------------------------------

    /** Aus der Buchung auf der Homepage: nur bekannte Werte. am = Tag der Buchung, danach richten sich Quartal und Abstand. @return array{}|array{besuch:string, versicherung:string, am:string} */
    public static function angabe(array $d, string $heute): array {
        $b = in_array($d['besuch'] ?? null, ['ja', 'nein'], true) ? $d['besuch'] : ''; $v = is_string($d['versicherung'] ?? null) && isset(self::LAUT[$d['versicherung']]) ? $d['versicherung'] : '';
        return $b . $v === '' ? [] : ['besuch' => $b, 'versicherung' => $v, 'am' => $heute];
    }

    private static function war(array $laut): ?bool { return match ($laut['besuch'] ?? '') { 'ja' => true, 'nein' => false, default => null }; }

    /** Für das Team am Termin, je Angabe ein Text. @param array<string,mixed> $t Termine::eins() @return list<string> */
    public static function laut(array $t): array {
        $l = $t['laut']; $o = [];
        if (($war = self::war($l)) !== null) $o[] = (self::istZweiter($t['tag'], $war, (string)$l['am']) ? 'Zweitbesuch' : 'Erstbesuch') . ', laut Patient';
        if (isset(self::LAUT[$l['versicherung'] ?? ''])) $o[] = self::LAUT[$l['versicherung']] . ', laut Patient';
        return $o;
    }

    // ---- Für das Team ---------------------------------------------------------------------------------------------------

    /** Besuche in diesem Quartal, soweit der Kalender sie kennt: Termine, zu denen der Patient da war, auch schon gelöschte (Regeln::merken). $ohne = zählt nicht mit */
    public static function schon(\PraxisherzModul $k, array $patient, string $tag, int $ohne = 0): int {
        $p = Termine::personenVon($k, $patient);
        if (!$p) return 0;
        [$von, $bis] = Regeln::quartal($tag); $j = json_encode($p);
        return Speicher::zahl("SELECT COUNT(DISTINCT tag) FROM (SELECT tag FROM termine WHERE person IN (SELECT value FROM json_each(?1)) AND tag BETWEEN ?2 AND ?3 AND stand IN ('da', 'fertig') AND id <> CAST(?4 AS INTEGER)
            UNION SELECT tag FROM zaehler WHERE person IN (SELECT value FROM json_each(?1)) AND tag BETWEEN ?2 AND ?3 AND was = 'termin')", [$j, $von, $bis, $ohne]);
    }

    /** gesetzlich | privat | '' aus der Angabe im Verzeichnis (dort auch HZV) */
    public static function gruppe(string $v): string { return match ($v) { 'privat' => 'privat', 'gesetzlich', 'hzv' => 'gesetzlich', default => '' }; }

    /**
     * Zum gewählten Patienten unter „Termin vergeben“: wie oft er in diesem Quartal schon da war und ab wann ein Zweitbesuch vorgesehen ist. Nur ein Vorschlag, gesperrt wird nichts.
     * @return array{schon:int, satz:string, ab:string, wunsch:string, versicherung:string}|null null = keine Terminart macht einen Unterschied
     */
    public static function auskunft(\PraxisherzModul $k, array $patient, string $art): ?array {
        $arten = Terminarten::liste();
        if (!self::filter($arten)) return null;
        $heute = Zeit::heute(); $a = Terminarten::eine($art); $v = (string)(Kontakt::eintrag($patient)['versicherung'] ?? '');
        $n = array_filter($arten, self::unterscheidet(...)) ? self::schon($k, $patient, $heute) : 0;
        $ab = $n && $a ? self::fruehestens($a, self::gruppe($v), $heute) : '';
        return ['schon' => $n, 'satz' => $n ? 'Schon ' . ($n === 1 ? '1 Besuch' : $n . ' Besuche') . ' in diesem Quartal.' : '', 'ab' => $ab === '' ? '' : Zeit::kurz($ab), 'wunsch' => $ab === '' ? '' : 'ab ' . date('d.m.Y', (int)Zeit::punkt($ab, 720)), 'versicherung' => isset(Regeln::VERSICHERUNG[$v]) ? $v : ''];
    }

    /** Lohnt die Auswahl „Erstbesuch, Zweitbesuch, Versicherung“ über den Terminarten? @return array{besuch?:true, versicherung?:true} */
    public static function filter(array $arten): array {
        $offen = array_filter($arten, static fn(array $a): bool => !self::frei($a));
        return array_filter(['besuch' => (bool)array_filter($offen, self::unterscheidet(...)), 'versicherung' => (bool)array_filter($offen, static fn(array $a): bool => Regeln::fuer($a)['versicherung'] !== [] || (string)$a['zweit_wen'] !== '')]);
    }

    /**
     * Hinweise für das Team zu einem Termin oder einer Wahl, ganze Sätze. $laut = Angaben des Patienten (angabe()), $am = Tag der Vereinbarung.
     * @return list<string>
     */
    public static function hinweise(\PraxisherzModul $k, array $a, array $patient, string $tag, int $ohne, array $laut, string $am): array {
        if (self::frei($a)) return [];
        $o = []; $v = (string)($laut['versicherung'] ?? '');
        $im = Kontakt::eintrag($patient);
        if ($v !== '' && self::hindernis($a, $tag, null, $v, $am) === 'versicherung') $o[] = 'Laut Patient ' . self::LAUT[$v] . ', diese Terminart ist für ' . implode(' und ', array_map(static fn(string $x): string => Regeln::VERSICHERUNG[$x], Regeln::fuer($a)['versicherung'])) . '.';
        elseif ($v === 'gesetzlich' && $im === null && Regeln::fuer($a)['versicherung'] === ['hzv']) $o[] = 'Diese Terminart ist für HZV. Laut Patient gesetzlich versichert, bitte klären.';
        if (!self::unterscheidet($a)) return $o;
        $n = self::schon($k, $patient, $tag, $ohne);
        $war = $n > 0 ? true : self::war($laut);
        if ($war === null) return $o;
        // Zählt der Kalender einen Besuch, gilt der des Quartals, in dem der Termin liegt
        $zweit = $n > 0 || self::istZweiter($tag, $war, (string)($laut['am'] ?? $am));
        $woher = $n > 0 ? 'Schon ' . ($n === 1 ? '1 Besuch' : $n . ' Besuche') . ' in diesem Quartal' : ($zweit ? 'Zweitbesuch laut Patient' : 'Erstbesuch laut Patient');
        if ((string)$a['besuch'] !== '' && ($a['besuch'] === 'zweit') !== $zweit && ($n > 0 || $laut)) $o[] = $woher . ', diese Terminart ist für den ' . ($a['besuch'] === 'erst' ? 'ersten Besuch' : 'zweiten Besuch') . ' gedacht.';
        elseif ($zweit && ($ab = self::fruehestens($a, $v ?: self::gruppe((string)($im['versicherung'] ?? '')), (string)($laut['am'] ?? $am))) !== '' && $tag < $ab) $o[] = $woher . ', vorgesehen ist der nächste erst ab ' . Zeit::kurz($ab) . '.';
        return $o;
    }

    // ---- Einstellen -----------------------------------------------------------------------------------------------------

    /** Felder besuch, zweit (sofort | tage | quartal), zweit_tage, zweit_wen aus „Für welche Patienten“; fehlt besuch, bleibt alles. @return array<string, int|string> Spalten */
    public static function lesen(array $in): array {
        if (!array_key_exists('besuch', $in)) return [];
        $b = is_string($in['besuch']) && isset(self::WAHL[$in['besuch']]) ? $in['besuch'] : throw new \InvalidArgumentException('Bitte wählen: Erstbesuch, Zweitbesuch oder beide.');
        $wen = is_string($in['zweit_wen'] ?? '') && isset(self::WEN[$in['zweit_wen'] ?? '']) ? $in['zweit_wen'] ?? '' : throw new \InvalidArgumentException('Bitte wählen, für wen der spätere Beginn gilt.');
        $t = is_scalar($in['zweit_tage'] ?? null) ? trim((string)$in['zweit_tage']) : '';
        $ab = match ($in['zweit'] ?? '') { '' => 0, 'quartal' => self::NAECHSTES, 'tage' => ctype_digit($t) && strlen($t) < 4 ? (int)$t : -2, default => -2 };
        if ($ab < -1 || $ab > self::TAGE_MAX) throw new \InvalidArgumentException('Zweitbesuch: bitte 0 bis ' . self::TAGE_MAX . ' Tage eintragen.');
        // Ein Erstbesuch hat keinen Abstand
        return ['besuch' => $b, 'zweit_ab' => $b === 'erst' ? 0 : $ab, 'zweit_wen' => $b === 'erst' || !$ab ? '' : $wen];
    }

    /** Kurz für die Liste der Einstellungen, '' = keine Unterscheidung */
    public static function wert(array $a): string {
        if (!self::unterscheidet($a)) return '';
        $n = (int)$a['zweit_ab'];
        return implode(', ', array_filter([(string)$a['besuch'] !== '' ? self::WAHL[$a['besuch']] : '', $n === self::NAECHSTES ? 'Zweitbesuch erst nächstes Quartal' : ($n ? 'Zweitbesuch ab ' . $n . ($n === 1 ? ' Tag' : ' Tagen') : '')]));
    }
}
