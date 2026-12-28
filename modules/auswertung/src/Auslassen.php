<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Wer laut Patientenverzeichnis „nicht mehr bei uns“ ist (von Hand oder über einen Pin aus T2med, Praxis → Verzeichnis), fehlt bei allem, was noch zu tun wäre: mögliche Leistungen, Chroniker,
 * HZV-Kandidaten, Suche und Listen. Das entscheidet nur diese Klasse. Schon erbrachte Leistungen (vergessen, gestrichen, Diagnose fehlt) bleiben, ebenso alle Summen.
 * Ein Vertretungspatient ist etwas anderes: Er kommt, gehört aber zu einer anderen Praxis. Bei ihm entfällt nur, was seine eigene Praxis macht: DMP, Einladungen, das H zur Chronikerziffer, die Teilnahme an der HZV und Vorschläge zu Vorsorge und Impfung. Schon Erbrachtes bleibt.
 */
final class Auslassen {
    /** Umschalter „auch Ausgelassene“ auf dieser Seite */
    public static bool $auch = false;
    /** @var ?array<string,string> */
    private static ?array $weg = null;
    /** @var ?array<string,true> */
    private static ?array $vertretung = null;
    /** @var ?array<string,array{0:string,1:string}> */
    private static ?array $hzv = null;
    /** Fragen nach dem H, die sich nicht an der gefragten Ziffer erkennen lassen */
    private const FRAGE_H = ['ebm-chroniker-h-fehlt'];
    /** Frage, ob die Teilnahme an der HZV schon angeboten wurde: Einschreiben kann ihn nur sein eigener Hausarzt */
    private const FRAGE_HZV = 'hzv-kandidat';

    /** Vorschläge zu Vorsorge und Früherkennung: Was der Patient dazu schon hatte, weiß nur seine eigene Praxis */
    private const VORSORGE = '/^(?:ebm|hzv)-(?:aok-|ek-|ikk-)?(?:gu|haut|darm|mann|aorta|lunge|jugend|copd|diabetes-frueh|frueh-nachsorge)(?:-|$)/D';
    /** Impfungen anbieten. Eine hier begonnene Impfreihe zu Ende führen bleibt eine Frage. */
    private const IMPFUNG = '/^impf-(?:mit-[0-9]+-|hpv-17$|grippe-wieder$|covid-wieder$)/D';

    /** @return array<string,string> Patientennummer → hand | pin | beide */
    public static function alle(): array { return self::$weg ??= Personen::nichtMehrDa(); }
    public static function zuruecksetzen(): void { self::$weg = self::$vertretung = self::$hzv = null; self::$auch = false; }
    public static function ist(string $nr): bool { return isset(self::alle()[$nr]); }

    /** @return array<string,true> Patientennummern der Vertretungspatienten */
    public static function vertretungen(): array { return self::$vertretung ??= Personen::zurVertretung(); }
    public static function vertretung(string $nr): bool { return isset(self::vertretungen()[$nr]); }
    /** „HZV bei anderem Arzt“ eines Vertretungspatienten, von Hand angegeben: ['' | nein | Vertrag, Quartal der Angabe] @return array{0:string, 1:string} */
    public static function hzv(string $nr): array { self::$hzv ??= Personen::fremdHzv(); return self::$hzv[$nr] ?? ['', '']; }
    /** Warum dieser Patient weder eingeladen noch auf ein DMP angesprochen wird: '' = darf | weg | vertretung */
    public static function grund(string $nr): string { return self::ist($nr) ? 'weg' : (self::vertretung($nr) ? 'vertretung' : ''); }
    /** Marke hinter dem Namen in Listen, '' = keine */
    public static function marke(string $nr): string { return ['weg' => ' <span class="tag opt">nicht mehr bei uns</span>', 'vertretung' => ' <span class="tag warn">Vertretung</span>'][self::grund($nr)] ?? ''; }
    /** Ändert sich, sobald jemand markiert oder zurückgenommen wird (für gemerkte Zahlen) */
    public static function pruefwert(): string { $l = array_map(strval(...), array_keys(self::vertretungen())); sort($l); $w = self::alle(); ksort($w); return substr(hash('sha256', (string)json_encode(['vorsorge', $l, $w, Personen::fremdHzv()])), 0, 16); }

    /** Fragt $h nach etwas, das bei einem Vertretungspatienten Sache seiner eigenen Praxis ist: DMP, Einladung zur Kontrolle, Chronikerziffer mit H nach einem Arztwechsel, Teilnahme an der HZV, Vorsorge oder Impfung anbieten? */
    public static function sacheDerPraxis(array $h): bool {
        return ($h['art'] === 'moeglich' && (preg_match(self::VORSORGE, $h['kennung']) === 1 || preg_match(self::IMPFUNG, $h['kennung']) === 1))
            || in_array($h['kennung'], [Dmp::FRAGE, self::FRAGE_HZV], true) || in_array($h['kennung'], self::FRAGE_H, true) || ($h['art'] === 'chroniker' && str_starts_with($h['kennung'], 'chroniker-'))
            || (in_array($h['art'], ['moeglich', 'vergessen'], true) && array_filter($h['ziffern'], static fn(string $z): bool => preg_match('/^0322[01]H$/D', $z) === 1) !== []);
    }
    /** Fragt $h nach etwas, das noch nicht geschehen ist, und der Patient ist nicht mehr da? */
    public static function frage(string $nr, array $h): bool { return in_array($h['art'], Patienten::IMMER, true) && self::ist($nr); }
    /** Offene Fragen eines Patienten teilen. @param list<array<string,mixed>> $offen @return array{0:list<array<string,mixed>>, 1:list<array<string,mixed>>} zu zeigen, ausgelassen */
    public static function fragen(string $nr, array $offen): array {
        if (!self::ist($nr)) return [$offen, []];
        $raus = static fn(array $h): bool => self::frage($nr, $h);
        return [array_values(array_filter($offen, static fn(array $h): bool => !$raus($h))), array_values(array_filter($offen, $raus))];
    }
    /** Fertige Liste einer Seite: ohne Ausgelassene bzw. mit dem Umschalter alle; die Marke dazu gibt marke(). @param list<array<string,mixed>> $l jede Zeile mit „nr“ @return array{0:list<array<string,mixed>>, 1:int} Liste, Zahl der Ausgelassenen */
    public static function liste(array $l): array {
        $n = 0; $aus = [];
        foreach ($l as $x) if (!self::ist((string)$x['nr'])) $aus[] = $x; else { $n++; if (self::$auch) $aus[] = $x; }
        return [$aus, $n];
    }
    /** Satz unter der Zahl; $adresse = dieselbe Seite mit bzw. ohne Ausgelassene (fertig maskiert) */
    public static function satz(int $n, string $adresse): string {
        if ($n === 0) return '';
        $wer = $n === 1 ? 'Ein Patient, der nicht mehr bei Ihnen ist' : Zahl::tausend($n) . ' Patienten, die nicht mehr bei Ihnen sind';
        return '<p class="muted aw-weg">' . (self::$auch ? 'Dabei: ' . $wer . '. <a href="' . $adresse . '">Auslassen</a>' : $wer . ' (Kennzeichen im Verzeichnis oder Pin in T2med), ausgelassen. <a href="' . $adresse . '">Ansehen</a>') . '</p>';
    }
}
