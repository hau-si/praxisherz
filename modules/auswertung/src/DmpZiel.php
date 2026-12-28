<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Bis wann der Arzttermin liegen soll, von der Frist rückwärts gerechnet und nur auf Praxistage (Praxis → Öffnungszeiten, Verbindung „zeiten“; ohne sie Montag bis Freitag). Früh sind nur die Programme, für die das Regelpaket eine frühe Frist mit Zuschlag nennt;
 * bei allen anderen zählt das Quartalsende. Nach hinten verschoben wird nie, auch nicht wegen eines Wochenendes.
 */
final class DmpZiel {
    /** Sicherheitsabstand in Praxistagen, Vorgabe und Höchstwert */
    public const ABSTAND = 5;
    public const ABSTAND_MAX = 15;
    /** So viele Tage vor dem Quartal gehen die ersten Einladungen hinaus */
    public const VORHER = 14;
    /** Sind im Quartal weniger Praxistage übrig, wird niemand mehr eingeladen: Dringende auf die Anrufliste, die übrigen im nächsten Quartal */
    public const KNAPP = 10;
    /** Ohne Kalender höchstens so viele Einladungen je Woche */
    public const WOCHE = 20;
    private const TAGE = ['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'];
    /** @var array<string,bool> */
    private array $m = [];
    /** @var array<string,true> */
    private array $frei = [];

    /** @param ?array<string,mixed> $zeiten Paket „zeiten“ der Basis */
    public function __construct(private readonly ?array $zeiten, private readonly int $abstand = self::ABSTAND) {
        foreach ((array)($zeiten['feiertage']['tage'] ?? []) as $x) if (is_string($x['datum'] ?? null)) $this->frei[$x['datum']] = true;
    }
    public static function fuer(\PraxisherzModul $k): self { $z = $k->verbindung('zeiten'); return new self(is_array($z) && isset($z['woche']['sprech']) ? $z : null, max(0, min(self::ABSTAND_MAX, (int)Einst::lesen('dmp.abstand', self::ABSTAND)))); }

    public function praxistag(string $t): bool { return $this->m[$t] ??= $this->rechnen($t); }
    private function rechnen(string $t): bool {
        $w = (int)(new \DateTimeImmutable($t))->format('N'); if ($this->zeiten === null) return $w <= 5;
        $zu = isset($this->frei[$t]);
        foreach ((array)($this->zeiten['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || (string)($e['von'] ?? '') > $t || (string)($e['bis'] ?? '') < $t) continue;
            if (($e['art'] ?? '') === 'sonder') return true;
            if ((array)($e['stunden'] ?? []) === []) $zu = true;      // nur stundenweise geschlossen: bleibt ein Praxistag
        }
        return !$zu && (array)($this->zeiten['woche']['sprech'][self::TAGE[$w - 1]] ?? []) !== [];
    }
    /** Letzter Praxistag bis $t, danach $n Praxistage zurück */
    public function zurueck(string $t, int $n = 0): string {
        for ($i = 0; !$this->praxistag($t); $i++) { if ($i > 400) return $t; $t = DmpStand::plus($t, -1); }      // Praxis ganz ohne Sprechzeiten
        for ($i = 0; $n > 0 && $i < 400; $i++) { $t = DmpStand::plus($t, -1); if ($this->praxistag($t)) $n--; }
        return $t;
    }
    /** Erster Praxistag ab $t */
    public function ab(string $t): string { for ($i = 0; $i < 400 && !$this->praxistag($t); $i++) $t = DmpStand::plus($t, 1); return $t; }
    /** Praxistage von $a bis $b, beide mitgezählt */
    public function zwischen(string $a, string $b): int { $n = 0; for (; $a <= $b; $a = DmpStand::plus($a, 1)) if ($this->praxistag($a)) $n++; return $n; }
    /** Praxistage, die seit $t vergangen sind; der Tag selbst zählt nicht */
    public function seit(string $t, string $heute): int { return $this->zwischen(DmpStand::plus($t, 1), $heute); }

    /** Programme mit früher Frist und die Frist dazu. @return array{0:list<string>, 1:string} [[], ''] = keine */
    public static function frueh(string $q): array { foreach (Regelwerk::dmpFristen($q) as $f) if ($f['id'] === 'mehraufwand' && ($f['programme'] ?? [])) return [$f['programme'], Regelwerk::fristTag($f, $q)]; return [[], '']; }
    /**
     * @return array{frueh:bool, frist:string, letzter:string, ziel:string, blut:string, ab:string, erster:string, ende:string, eingang:string} frist = Tag, bis zu dem es für den Zuschlag ankommen muss ('' = keiner); letzter = letzter Praxistag bis dahin; ziel = spätester Arzttermin; blut = späteste Blutabnahme;
     *   ab = erste Einladungen; erster = erster möglicher Termin; ende = letzter Praxistag des Quartals; eingang = spätester Eingang bei der Datenstelle
     */
    public function tage(string $q, bool $frueh): array {
        $f = $frueh ? self::frueh($q)[1] : ''; $ende = Quartal::ende($q); $ziel = $this->zurueck($f !== '' ? $f : $ende, $this->abstand);
        return ['frueh' => $f !== '', 'frist' => $f, 'letzter' => $f !== '' ? $this->zurueck($f) : '', 'ziel' => $ziel, 'blut' => $this->zurueck(DmpStand::plus($ziel, -7)), 'ab' => DmpStand::plus(Quartal::beginn($q), -self::VORHER), 'erster' => $this->ab(Quartal::beginn($q)), 'ende' => $this->zurueck($ende), 'eingang' => DmpStand::plus($ende, DmpStand::FRIST)];
    }
    /** Der eine Termin für alle Programme eines Patienten: der frühere Tag. Ist der frühe vorbei, gilt bis zur Frist deren letzter Praxistag, danach der normale; zuschlag = '' (keiner) | offen (noch zu schaffen) | vorbei. @param list<string> $programme @return array<string,mixed> wie tage(), dazu zuschlag */
    public function patient(string $q, array $programme, string $heute): array {
        $da = array_intersect($programme, self::frueh($q)[0]) !== []; $x = $this->tage($q, $da); if (!$x['frueh']) return $x + ['zuschlag' => ''];
        if ($heute > $x['letzter']) return $this->tage($q, false) + ['zuschlag' => 'vorbei'];
        return ($heute <= $x['ziel'] ? [] : ['ziel' => $x['letzter']]) + $x + ['zuschlag' => 'offen'];
    }
    /** Ist es für Einladungen in diesem Quartal zu spät? Frühestens drei Wochen vor dem Ende, auch wenn die Praxis nur an wenigen Tagen offen hat */
    public function knapp(string $q, string $heute): bool { return DmpStand::plus($heute, 21) >= Quartal::ende($q) && $this->zwischen(max($heute, Quartal::beginn($q)), Quartal::ende($q)) < self::KNAPP; }
    /** Wochen bis zum Zieltag, mindestens eine */
    public static function wochen(string $heute, string $ziel): int { return $ziel <= $heute ? 1 : max(1, (int)ceil((new \DateTimeImmutable($heute))->diff(new \DateTimeImmutable($ziel))->days / 7)); }
    /** Wie viele jetzt einladen, damit bis zum Zieltag alle dran waren: die frühen und die übrigen je für sich über ihre Wochen verteilt. @param array<string,int> $offen Zieltag → Patienten */
    public static function gruppe(array $offen, string $heute, int $hoechstens = self::WOCHE): int { $n = 0; foreach ($offen as $ziel => $x) $n += (int)ceil($x / self::wochen($heute, (string)$ziel)); return min($n, array_sum($offen), max(1, $hoechstens)); }
}
