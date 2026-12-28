<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Angaben zum Termin prüfen: Patient, Anlass, Beratung, Rezept, AU. Beim Team ist alles außer dem Nachnamen freiwillig.
 * AU: Beginn höchstens 3 Tage vor dem Termin, nie danach; 1 bis 14 Tage, der erste zählt mit. Dieselbe Prüfung gilt beim Verlegen (auNeu).
 */
final class Angaben {
    public const AU_ZURUECK = 3;
    public const AU_TAGE = 14;
    public const TEXT_MAX = 200;
    public const NOTIZ_MAX = 500;
    /** Online gebucht, aber ohne lesbaren Namen. */
    public const OHNE_NAMEN = 'ohne Namen';

    private static function text(mixed $t, int $max): string { return is_string($t) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $t)), 0, $max) : ''; }

    /** @return array{nummer:string, vorname:string, nachname:string, geburtsdatum:string} */
    public static function patient(array $p): array {
        $o = ['nummer' => ltrim(self::text($p['nummer'] ?? null, 20), '0'), 'vorname' => self::text($p['vorname'] ?? null, 80), 'nachname' => self::text($p['nachname'] ?? null, 80), 'geburtsdatum' => ''];
        if ($o['nummer'] !== '' && !preg_match('/^[1-9][0-9]{0,11}$/D', $o['nummer'])) throw new \InvalidArgumentException('Patientennummer: bitte nur Ziffern.');
        if ($o['nachname'] === '') throw new \InvalidArgumentException('Bitte den Patienten wählen oder den Namen eintragen.');
        $geb = self::text($p['geburtsdatum'] ?? null, 20);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $geb, $m)) $geb = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if ($geb !== '') {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $geb, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $geb < '1890-01-01' || $geb > Zeit::heute()) throw new \InvalidArgumentException('Geburtsdatum: bitte prüfen (TT.MM.JJJJ).');
            $o['geburtsdatum'] = $geb;
        }
        return $o;
    }

    /**
     * Angaben einer Online-Buchung. Das Formular prüft sie schon; hier kann trotzdem alles stehen. Was nicht stimmt, fällt weg und steht als „bitte erfragen“ am Termin.
     * @return array{0:array<string,string>, 1:array<string,mixed>, 2:list<int>} Patient, Angaben des Termins, Anlässe
     */
    public static function online(array $d, string $terminart, string $tag): array {
        $p = ['nummer' => '', 'vorname' => self::text($d['vorname'] ?? null, 80), 'nachname' => self::text($d['nachname'] ?? null, 80), 'geburtsdatum' => ''];
        if ($p['nachname'] === '') { $p['nachname'] = $p['vorname'] ?: self::OHNE_NAMEN; $p['vorname'] = ''; }
        try { $p['geburtsdatum'] = self::patient(['nachname' => 'x', 'geburtsdatum' => $d['geburtsdatum'] ?? null])['geburtsdatum']; } catch (\InvalidArgumentException) { /* fehlt dann */ }
        $anliegen = array_values(array_intersect(array_map('intval', array_column(Terminarten::anliegen($terminart), 'id')), array_filter(is_array($d['anlaesse'] ?? null) ? $d['anlaesse'] : [], 'is_int')));
        $daten = ['anlass' => self::text($d['text'] ?? null, self::TEXT_MAX), 'beratung' => ($d['beratung'] ?? null) === true, 'rezept' => ($d['rezept'] ?? null) === true, 'au' => null, 'notiz' => '', 'handy' => \PraxisherzModul::handy(self::text($d['handy'] ?? null, 30))];
        if (in_array($d['fuer'] ?? null, ['kind', 'andere'], true)) $daten['fuer'] = $d['fuer'];
        if (is_bool($d['erinnern'] ?? null)) $daten['erinnern'] = $d['erinnern'] ? 'ja' : 'nein';                       // „Möchten Sie per SMS an den Termin erinnert werden?“
        if (($d['au'] ?? null) !== null) try { $daten['au'] = self::au($d['au']['ab'] ?? null, $d['au']['tage'] ?? null, $tag); } catch (\Throwable) { $daten['au_fragen'] = true; }
        return [$p, $daten, array_slice($anliegen, 0, 8)];
    }

    /**
     * Anlass und Wünsche für den Termintag prüfen. $in: anliegen[] (Nummern), anlass (kurzer Text), beratung, rezept, au, au_ab oder au_vor (Tage vor dem Termin, 0–3), au_tage, notiz.
     * @return array{anliegen:list<int>, daten:array<string,mixed>}
     */
    public static function pruefen(array $in, string $terminart, string $tag): array {
        $erlaubt = array_map('intval', array_column(Terminarten::anliegen($terminart), 'id'));
        $wahl = array_values(array_unique(array_map('intval', array_filter(is_array($in['anliegen'] ?? null) ? $in['anliegen'] : [], 'is_scalar'))));
        if (array_diff($wahl, $erlaubt)) throw new \InvalidArgumentException('Diesen Anlass gibt es für diese Terminart nicht (mehr).');
        $au = null;
        // Knöpfe „ab dem Termin“, „1 Tag vorher“ …: Der Tag ergibt sich aus dem Termin
        $ab = is_scalar($in['au_vor'] ?? null) && preg_match('/^\d$/D', (string)$in['au_vor']) ? Zeit::plus($tag, -(int)$in['au_vor']) : ($in['au_ab'] ?? null);
        if (!empty($in['au'])) $au = self::au($ab, $in['au_tage'] ?? null, $tag);
        return ['anliegen' => array_slice($wahl, 0, 8), 'daten' => ['anlass' => self::text($in['anlass'] ?? null, self::TEXT_MAX), 'beratung' => !empty($in['beratung']), 'rezept' => !empty($in['rezept']),
            'au' => $au, 'notiz' => self::text($in['notiz'] ?? null, self::NOTIZ_MAX)]];
    }

    /** @return array{ab:string, tage:int} */
    public static function au(mixed $ab, mixed $tage, string $termin): array {
        $ab = is_string($ab) && preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', trim($ab), $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : $ab;
        $ab = Zeit::tag($ab);
        $tage = is_int($tage) || (is_string($tage) && ctype_digit(trim($tage))) ? (int)$tage : 0;
        if ($ab === null) throw new \InvalidArgumentException('AU: bitte den ersten Tag angeben.');
        $abstand = Zeit::abstand($ab, $termin);
        if ($abstand > self::AU_ZURUECK) throw new \InvalidArgumentException('AU: Beginn höchstens ' . self::AU_ZURUECK . ' Tage vor dem Termin (frühestens ' . Zeit::datum(Zeit::plus($termin, -self::AU_ZURUECK)) . ').');
        if ($abstand < 0) throw new \InvalidArgumentException('AU: Beginn spätestens am Tag des Termins.');
        if ($tage < 1 || $tage > self::AU_TAGE) throw new \InvalidArgumentException('AU: 1 bis ' . self::AU_TAGE . ' Tage.');
        return ['ab' => $ab, 'tage' => $tage];
    }

    /** AU-Wunsch nach einer Verlegung: passt er zum neuen Tag noch? Sonst fällt er weg, und das Team fragt nach (au_fragen). @return array Angaben des Termins */
    public static function auNeu(array $daten, string $tag): array {
        if (!is_array($daten['au'] ?? null)) return $daten;
        try { $daten['au'] = self::au($daten['au']['ab'] ?? null, $daten['au']['tage'] ?? null, $tag); }
        catch (\InvalidArgumentException) { $daten['au'] = null; $daten['au_fragen'] = true; }
        return $daten;
    }

    /** Letzter Tag der AU (Kalendertage, der erste zählt mit). */
    public static function auBis(array $au): string { return Zeit::plus((string)$au['ab'], (int)$au['tage'] - 1); }
    /** „AU ab 12.01. für 3 Tage (bis 14.01.)“ */
    public static function auText(array $au): string { return 'AU ab ' . Zeit::datum((string)$au['ab']) . ' für ' . ((int)$au['tage'] === 1 ? '1 Tag' : $au['tage'] . ' Tage (bis ' . Zeit::datum(self::auBis($au)) . ')'); }
}
