<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Wie lange wartet jemand auf der Warteliste? Niemand verschwindet unbemerkt: Ist die Wartezeit vorbei, bleibt der Eintrag stehen, bis das Team „wartet weiter“ oder „entfernen“ anklickt; angeboten wird
 * so lange nichts. Wer ein halbes Jahr wartet, für den fragt Praxisherz das Team einmal „Noch aktuell?“; gezählt ab dem Vormerken oder ab „Frühestens ab“ (Spalte von). Der Patient bekommt davon nichts. Gespeichert neben den Wunschzeiten (Spalte zeiten):
 * dauer = Tage, die er höchstens wartet, gefragt = Zeitpunkt der Antwort des Teams. Ältere Einträge haben beides nicht.
 */
final class WartelisteFrist {
    /** Tage, die jemand höchstens wartet; 0 = bis auf Weiteres */
    public const BIS = [28 => '4 Wochen', 56 => '8 Wochen', 92 => '3 Monate', 183 => '6 Monate', 365 => '1 Jahr', 0 => 'bis auf Weiteres'];
    public const VORGABE = 28;
    /** Letzter Tag eines Eintrags ohne Ende */
    public const OFFEN = '9999-12-31';
    /** Nach so vielen Tagen fragt Praxisherz einmal nach. */
    public const NACHFRAGE = 183;
    /** „Frühestens ab“ höchstens so viele Tage voraus */
    private const AB_MAX = 366;

    /** Vorwahl beim Vormerken: Auf eine Erstvorstellung wartet man bis auf Weiteres. */
    public static function vorwahl(array $art): int { return (int)($art['neu'] ?? 0) ? 0 : self::VORGABE; }

    /** Felder warte_bis (Tage) und warte_ab (Tag, leer = sofort). Gezählt wird ab dem ersten Tag, an dem er kommen kann. @return array{von:string, bis:string, dauer:int} */
    public static function lesen(array $in): array {
        $w = is_scalar($in['warte_bis'] ?? null) ? (string)$in['warte_bis'] : '';
        $dauer = ctype_digit($w) && isset(self::BIS[(int)$w]) ? (int)$w : self::VORGABE;
        $heute = Zeit::heute(); $ab = is_string($in['warte_ab'] ?? null) ? trim($in['warte_ab']) : '';
        if ($ab !== '' && (Zeit::tag($ab) === null || $ab > Zeit::plus($heute, self::AB_MAX))) throw new \InvalidArgumentException('„Frühestens ab“: Bitte einen Tag im nächsten Jahr wählen oder leer lassen.');
        $von = max($ab, $heute);
        return ['von' => $von, 'bis' => self::ende($von, $dauer), 'dauer' => $dauer];
    }

    private static function ende(string $von, int $dauer): string { return $dauer ? Zeit::plus($von, $dauer) : self::OFFEN; }

    /** Was ist mit dem Team zu klären? vorbei = Wartezeit zu Ende, aktuell = wartet seit einem halben Jahr, '' = nichts. @param array<string,mixed> $w Warteliste::eine() */
    public static function frage(array $w): string {
        if ($w['stand'] !== 'wartet') return '';
        return $w['bis'] < Zeit::heute() ? 'vorbei' : (!$w['gefragt'] && $w['von'] <= Zeit::plus(Zeit::heute(), -self::NACHFRAGE) ? 'aktuell' : '');
    }

    /** Hatte er seit dem Vormerken einen Termin dieser Terminart, zu dem niemand „Ist da“ oder „Nicht erschienen“ vermerkt hat? Dann bietet nichts von selbst etwas an, das Team sieht nach. @return string Tag oder '' */
    public static function hatte(array $w): string {
        return $w['stand'] !== 'wartet' ? '' : (string)(Speicher::zeile("SELECT MAX(tag) AS tag FROM termine WHERE person = ? AND terminart = ? AND stand IN ('vorgemerkt', 'gebucht') AND tag > ? AND tag < ?", [$w['person'], $w['terminart'], $w['von'], Zeit::heute()])['tag'] ?? '');
    }

    /** Bis wann gilt „wartet weiter“, wenn die Wartezeit vorbei ist? Noch einmal so lange wie beim Vormerken. */
    public static function weiterBis(array $w): string { return self::ende(Zeit::heute(), max(self::VORGABE, $w['dauer'])); }

    /** „Wartet weiter“: Danach fragt Praxisherz nicht noch einmal, bis eine neue Wartezeit vorbei ist. Zweimal geklickt ist einmal. */
    public static function weiter(\PraxisherzModul $k, int $id): void {
        Speicher::schreiben(static function () use ($k, $id): void {
            $w = Warteliste::eine($k, $id);
            if (!$w || !in_array($w['stand'], ['wartet', 'angeboten'], true)) throw new \InvalidArgumentException('Dieser Patient steht nicht mehr auf der Warteliste.');
            if (($f = self::frage($w)) === '') return;
            Speicher::tun('UPDATE warteliste SET bis = ?, zeiten = ? WHERE id = ?', [$f === 'vorbei' ? self::weiterBis($w) : $w['bis'], self::zeiten($w['tage'], $w['haelfte'], $w['dauer'], Zeit::jetzt()), $id]);
        });
        Warteliste::markeSetzen();
    }

    /** Spalte zeiten. @param list<int> $tage */
    public static function zeiten(array $tage, string $haelfte, int $dauer, int $gefragt = 0): string { return (string)json_encode(['tage' => $tage, 'haelfte' => $haelfte, 'dauer' => $dauer] + ($gefragt ? ['gefragt' => $gefragt] : [])); }

    /** Für wie viele Wartende ist etwas zu klären? */
    public static function offen(): int {
        return Speicher::zahl("SELECT COUNT(*) FROM warteliste WHERE stand = 'wartet' AND (bis < ? OR (von <= ? AND COALESCE(json_extract(zeiten, '$.gefragt'), 0) = 0))", [Zeit::heute(), Zeit::plus(Zeit::heute(), -self::NACHFRAGE)]);
    }

    /** Meldung für Seitenleiste und Startseite, ohne Patienten @return list<array<string,mixed>> */
    public static function hinweise(string $base): array {
        if (!Warteliste::an() || !($n = self::offen())) return [];
        return [['titel' => 'Warteliste: noch aktuell?', 'text' => ($n === 1 ? 'Ein Patient wartet' : $n . ' Patienten warten') . ' schon lange. Bitte ansehen: weiter warten oder entfernen.', 'marke' => 'Warteliste', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/warteliste']];
    }
}
