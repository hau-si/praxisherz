<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Fachbausteine: ein Baustein mit mehreren Angaben auf einer Karte (Rauchen, Größe und Gewicht), einer Zeichnung (Zeichenbild) oder Dokumenten (Anlagen). Die Antwort ist ein Feld mit benannten
 * Teilen statt eines einzelnen Werts; gerechnet (Packungsjahre, BMI) wird nur hier auf dem Praxisserver, der Patient sieht davon nichts.
 * formular.js kennt dieselben Arten (FACH). Ein weiterer Typ: Eintrag in TYPEN und AB, dazu je ein Zweig in felder(), antwort() und text().
 */
final class Fachbaustein {
    public const TYPEN = ['rauchen' => 'Rauchen', 'koerper' => 'Größe und Gewicht', 'zeichnung' => 'Auf Bild zeichnen', 'dokumente' => 'Dokumente hochladen'];
    /** Erste Fassung des Briefkastens, die den Typ anzeigen kann. */
    public const AB = ['rauchen' => '0.1.0-beta.18', 'koerper' => '0.1.0-beta.18', 'zeichnung' => '0.1.0-beta.18', 'dokumente' => '0.1.2-beta.2'];
    /** Erste Fassung, die eine zweite Bedingung kennt (Wege: „Patient fragen“). */
    public const AB_UND = '0.1.0-beta.18';
    /** Erste Fassung, die beim Antippen eines Warnzeichens sofort „112“ bzw. „heute anrufen“ zeigt (Warnzeichen::STOPP). Ohne diesen Hinweis geht ein solcher Bogen nicht hinaus. */
    public const AB_STOPP = '0.1.0-beta.29';
    public const RAUCHEN = ['nie' => 'Nein, nie', 'frueher' => 'Früher', 'ja' => 'Ja'];
    /** Grenzen der Zahlen [kleinste, größte] – gleich wie in formular.js (Test). */
    public const GRENZEN = ['zig' => [0, 200], 'jahre' => [0, 100], 'seit' => [0, 100], 'groesse' => [50, 250], 'gewicht' => [2, 350]];
    /** Bezeichnung in der Akte, wenn am Baustein kein Kurztext steht ('' = die Angaben erklären sich selbst). */
    private const KURZ = ['rauchen' => 'Raucher', 'koerper' => '', 'zeichnung' => 'Schmerzbild', 'dokumente' => 'Dokumente vom Patienten'];

    public static function ist(string $typ): bool { return isset(self::TYPEN[$typ]); }

    // ---- Vorlage --------------------------------------------------------------------------------------------------------------

    /** Eigene Felder des Typs prüfen (Boegen::pruefen); Rauchen und Größe/Gewicht haben keine. $n = schon geprüfte gemeinsame Felder. */
    public static function felder(array $b, array $n, string $nr): array {
        if ($n['typ'] === 'zeichnung') return Zeichenbild::felder($b, $n, $nr);
        if ($n['typ'] === 'dokumente') {
            $namen = [];
            foreach (is_array($b['namen'] ?? null) ? $b['namen'] : [] as $x) if (($t = trim(Boegen::text($x, Anlagen::NAME_MAX))) !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $namen), true)) $namen[] = $t;
            if (!$namen || count($namen) > 8) throw new \InvalidArgumentException($nr . ': Bitte eintragen, welche Dokumente gemeint sind (1 bis 8, z. B. Impfpass).');
            $n['namen'] = $namen;
        }
        return $n;
    }

    /** Baustein für den Briefkasten: Die Zeichnung bringt ihre Vorlage als Linien mit (Briefkasten und Browser kennen keine Bilder). */
    public static function fuerBriefkasten(array $b): array {
        if ($b['typ'] !== 'zeichnung') return $b;
        $b['vorlage'] = Zeichenbild::vorlage($b);
        unset($b['bild'], $b['eigen']);
        return $b;
    }

    /** Übersetzbare kurze Bezeichnungen (in der Sprachfassung unter „optionen“): Antworten einer Auswahl bzw. Farben der Zeichnung oder Namen der Dokumente. @return list<string> */
    public static function bezeichnungen(array $b): array {
        return match ($b['typ']) { 'zeichnung' => $b['farben'], 'dokumente' => $b['namen'], default => array_map(static fn($o) => (string)$o['text'], $b['optionen'] ?? []) };
    }

    /** Baustein für diesen Patienten: unter 18 Jahren keine Einstufung des BMI (die Grenzen gelten nur für Erwachsene). */
    public static function fuerPatient(array $b, ?int $alter): array {
        if ($b['typ'] === 'koerper' && $alter !== null && $alter < 18) $b['ohne_stufe'] = true;
        return $b;
    }

    /** Geprüfter Wert einer Bedingung auf diesen Baustein; null = passt nicht. */
    public static function bedingung(array $ziel, mixed $wert): ?string {
        return $ziel['typ'] === 'rauchen' && is_string($wert) && isset(self::RAUCHEN[$wert]) ? $wert : null;
    }

    // ---- Antworten ------------------------------------------------------------------------------------------------------------

    /** Zahl mit höchstens einer Nachkommastelle innerhalb der Grenzen; false = ungültig, null = nicht angegeben. */
    private static function zahl(array $w, string $feld): int|float|null|false {
        $z = $w[$feld] ?? null;
        if ($z === null || $z === '') return null;
        if (is_string($z)) $z = preg_match('/^\d{1,3}([.,]\d)?$/D', $z) ? (float)str_replace(',', '.', $z) : false;
        if (!is_int($z) && !is_float($z)) return false;
        [$min, $max] = self::GRENZEN[$feld];
        if (!is_finite((float)$z) || $z < $min || $z > $max) return false;
        $z = round((float)$z, 1);
        return $z == (int)$z ? (int)$z : $z;
    }

    /** Antwort prüfen und vereinheitlichen: Feld mit den Teilen, [] = nichts angegeben, null = ungültig. */
    public static function antwort(array $b, mixed $w): ?array {
        if (!is_array($w)) return null;
        if ($b['typ'] === 'zeichnung') return Zeichenbild::antwort($b, $w);
        if ($b['typ'] === 'dokumente') return Anlagen::antwort($b, $w);
        $aus = [];
        $teile = [];
        if ($b['typ'] === 'rauchen') {
            $status = $w['status'] ?? null;
            if (!is_string($status) || !isset(self::RAUCHEN[$status])) return null;
            $aus['status'] = $status;
            $teile = ['nie' => [], 'ja' => ['zig', 'jahre'], 'frueher' => ['zig', 'jahre', 'seit']][$status];
        } elseif ($b['typ'] === 'koerper') {
            $teile = ['groesse', 'gewicht'];
        }
        foreach ($teile as $f) {
            $z = self::zahl($w, $f);
            if ($z === false) return null;
            if ($z !== null) $aus[$f] = $z;
        }
        return $aus;
    }

    /** Pflicht erfüllt? Rauchen: der Status genügt; Größe und Gewicht: beide Angaben; Zeichnung: mindestens ein Strich; Dokumente: mindestens eines (auch ein unlesbares, sonst ginge der Bogen verloren). */
    public static function vollstaendig(array $b, array $w): bool {
        return match ($b['typ']) { 'rauchen' => isset($w['status']), 'zeichnung' => !empty($w['striche']), 'dokumente' => !empty($w['dok']) || !empty($w['unlesbar']), default => isset($w['groesse'], $w['gewicht']) };
    }

    /** Nicht übernommene Eingabe als Text für „Bitte prüfen“ (nur bekannte Teile, gekürzt). */
    public static function roh(mixed $w): string {
        $o = [];
        foreach (['status', 'zig', 'jahre', 'seit', 'groesse', 'gewicht'] as $f) {
            $z = is_array($w) ? ($w[$f] ?? null) : null;
            if ((is_string($z) && mb_check_encoding($z, 'UTF-8')) || is_int($z) || is_float($z)) $o[] = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)$z)), 0, 20);
        }
        return implode(' / ', array_filter($o, static fn($x) => $x !== '')) ?: '(nicht lesbar)';
    }

    // ---- Rechnen und Anzeigen --------------------------------------------------------------------------------------------------

    /** Packungsjahre = Zigaretten je Tag ÷ 20 × Jahre, eine Nachkommastelle; null ohne beide Angaben. */
    public static function packungsjahre(array $w): ?float {
        return isset($w['zig'], $w['jahre']) ? round($w['zig'] / 20 * $w['jahre'], 1) : null;
    }

    public static function bmi(array $w): ?float {
        return isset($w['groesse'], $w['gewicht']) ? round($w['gewicht'] / (($w['groesse'] / 100) ** 2), 1) : null;
    }

    /** Einstufung des BMI bei Erwachsenen ('' = keine nötig). */
    public static function bmiStufe(float $bmi): string {
        return match (true) { $bmi < 18.5 => 'Untergewicht', $bmi >= 30 => 'Adipositas', $bmi >= 25 => 'Übergewicht', default => '' };
    }

    private static function z(int|float $z): string { return str_replace('.', ',', (string)($z == (int)$z ? (int)$z : $z)); }

    /** Antwort als Text (Ansicht, PDF und Akte). */
    public static function text(array $b, mixed $w): string {
        if (!is_array($w) || !$w) return '–';
        if ($b['typ'] === 'zeichnung') return Zeichenbild::text($b, $w);
        if ($b['typ'] === 'dokumente') return Anlagen::text($b, $w);
        if ($b['typ'] === 'koerper') {
            $o = [];
            if (isset($w['groesse'])) $o[] = self::z($w['groesse']) . ' cm';
            if (isset($w['gewicht'])) $o[] = self::z($w['gewicht']) . ' kg';
            if (($bmi = self::bmi($w)) !== null) {
                $stufe = empty($b['ohne_stufe']) ? self::bmiStufe($bmi) : '';
                $o[] = 'BMI ' . self::z($bmi) . ($stufe !== '' ? ' (' . $stufe . ')' : '');
            }
            return implode(', ', $o);
        }
        if ($b['typ'] === 'rauchen') {
            $status = (string)($w['status'] ?? '');
            $jahre = static fn(int|float $z, string $mehrere): string => $z == 1 ? '1 Jahr' : self::z($z) . ' ' . $mehrere;
            $zig = isset($w['zig']) ? self::z($w['zig']) . ($w['zig'] == 1 ? ' Zigarette/Tag' : ' Zigaretten/Tag') : '';
            $dauer = isset($w['jahre']) ? ($status === 'ja' ? 'seit ' . $jahre($w['jahre'], 'Jahren') : $jahre($w['jahre'], 'Jahre') . ' lang') : '';
            $o = [['nie' => 'nein, nie', 'frueher' => 'früher', 'ja' => 'ja'][$status] ?? '–', trim($zig . ' ' . $dauer)];
            if (($py = self::packungsjahre($w)) !== null) $o[] = self::z($py) . ($py == 1 ? ' Packungsjahr' : ' Packungsjahre');
            if (isset($w['seit'])) $o[] = 'aufgehört vor ' . ($w['seit'] < 1 ? 'weniger als 1 Jahr' : $jahre($w['seit'], 'Jahren'));
            return implode(', ', array_filter($o, static fn($x) => $x !== ''));
        }
        return '–';
    }

    /** Zeile für die Akte mit Kurztext davor („Raucher: ja, …“); ohne Kurztext die Bezeichnung der Art. */
    public static function zeile(array $b, mixed $w): string {
        $kurz = ($b['kurz'] ?? '') !== '' ? $b['kurz'] : (self::KURZ[$b['typ']] ?? $b['frage']);
        return ($kurz !== '' ? $kurz . ': ' : '') . ($b['typ'] === 'zeichnung' ? Zeichenbild::text($b, $w, true) : self::text($b, $w));
    }

    /** Größe (cm) und Gewicht (kg) aus der Antwort (Boegen::messwerte). @return array{groesse?:float,gewicht?:float} */
    public static function messwerte(array $b, mixed $w): array {
        return $b['typ'] === 'koerper' && is_array($w) ? array_map('floatval', array_intersect_key($w, ['groesse' => 1, 'gewicht' => 1])) : [];
    }

    /** Weitere Angaben für die Mappe der Scores (Schlüssel aus Scores::ANGABEN): raucht zurzeit ja/nein. @return array<string,float> */
    public static function angaben(array $bogen, array $antworten): array {
        foreach ($bogen['bausteine'] ?? [] as $b) {
            $status = ($b['typ'] ?? '') === 'rauchen' ? ($antworten[$b['id']]['status'] ?? null) : null;
            if ($status !== null) return ['raucher' => $status === 'ja' ? 1.0 : 0.0];
        }
        return [];
    }

    // ---- Fassung des Briefkastens ----------------------------------------------------------------------------------------------

    public const ZU_ALT = 'Bitte zuerst den Briefkasten aktualisieren';

    /**
     * Meldung, wenn der Briefkasten auf dem Webspace einen Baustein dieses Bogens noch nicht anzeigen kann, sonst ''. Die Fassung kommt mit
     * jedem Abgleich (Postfach); ohne verbundenen Briefkasten gibt es nichts zu prüfen – dann entscheidet der erste Abgleich.
     */
    public static function sperre(array $bogen): string {
        if (!Postfach::eingerichtet()) return '';
        $noetig = '';
        foreach ($bogen['bausteine'] ?? [] as $b) {
            $ab = self::AB[$b['typ'] ?? ''] ?? (Warnzeichen::stopp($b) !== null ? self::AB_STOPP : (isset($b['und']) ? self::AB_UND : ''));
            if ($ab !== '' && ($noetig === '' || version_compare($ab, $noetig, '>'))) $noetig = $ab;
        }
        $da = Postfach::fassung();
        if ($noetig === '' || ($da !== '' && version_compare($da, $noetig, '>='))) return '';
        return self::ZU_ALT . ': Dieser Fragebogen braucht dort mindestens Fassung ' . $noetig . ($da !== '' ? ', auf dem Webspace läuft ' . $da : ' (die Fassung ist noch nicht bekannt)') . '. Danach eine Minute warten und erneut schicken (Einstellungen → Briefkasten).';
    }
}
