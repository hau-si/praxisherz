<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Preis des Abonnements (Entscheidung des Nutzers vom 29.11.2026, Beschreibung docs/ABO.md).
 *
 *  - 39,00 € im Monat je Praxis; darin ist die erste volle Arztstelle enthalten (Mindestpreis, auch bei nur einer halben Stelle).
 *  - Jede weitere Arztstelle 19,00 € im Monat, anteilig: Dreiviertel 14,25 €, halbe 9,50 €.
 *  - Ärztinnen und Ärzte in Weiterbildung kostenlos.
 *  - Jahresabo: 15 % Nachlass auf zwölf Monatspreise.
 *
 * Gerechnet wird in Viertelstellen und Cent, damit nichts gerundet werden muss und der Zahlungsdienst mit ganzen Stückzahlen arbeiten kann:
 * Posten „Grundpreis“ (Stückzahl 1) und Posten „weitere Viertelstelle“ (4,75 € im Monat, Stückzahl = Viertelstellen über die erste Stelle hinaus).
 */
final class Preis {
    public const GRUND_CENT = 3900;
    public const VIERTEL_CENT = 475;                 // 19,00 € je weiterer voller Stelle
    public const JAHR_NACHLASS_PROZENT = 15;
    public const TEST_TAGE = 30;                     // kostenlose Testzeit
    public const WERBUNG_MONATE = 3;                 // nach so vielen bezahlten Monaten der geworbenen Praxis gibt es den Gratismonat (für beide)
    /** Stellenanteil => Viertelstellen. */
    public const ANTEILE = ['voll' => 4, 'dreiviertel' => 3, 'halb' => 2, 'weiterbildung' => 0];
    public const NAMEN = ['voll' => 'Vollzeit', 'dreiviertel' => 'Dreiviertel', 'halb' => 'Halbtags', 'weiterbildung' => 'in Weiterbildung'];

    /** Angabe prüfen: je Anteil eine ganze Zahl von 0 bis 99, mindestens eine Ärztin oder ein Arzt außerhalb der Weiterbildung. */
    public static function pruefen(array $stellen): array {
        $out = [];
        foreach (self::ANTEILE as $art => $_) {
            $n = $stellen[$art] ?? 0;
            if (!is_int($n) && !(is_string($n) && preg_match('/^\d{1,2}$/D', $n))) throw new Fehler('Bitte je Stellenanteil eine Zahl von 0 bis 99 angeben.');
            $n = (int)$n;
            if ($n < 0 || $n > 99) throw new Fehler('Bitte je Stellenanteil eine Zahl von 0 bis 99 angeben.');
            $out[$art] = $n;
        }
        if (array_diff_key($stellen, self::ANTEILE)) throw new Fehler('Unbekannter Stellenanteil.');
        if ($out['voll'] + $out['dreiviertel'] + $out['halb'] < 1) throw new Fehler('Bitte mindestens eine Ärztin oder einen Arzt angeben (Weiterbildung allein genügt nicht).');
        return $out;
    }

    /** Summe der Arztstellen in Viertelstellen (3,25 Stellen = 13). */
    public static function viertel(array $stellen): int {
        $s = self::pruefen($stellen);
        $v = 0;
        foreach (self::ANTEILE as $art => $je) $v += $s[$art] * $je;
        return $v;
    }

    /** Viertelstellen über die im Grundpreis enthaltene erste Stelle hinaus (Stückzahl des zweiten Postens). */
    public static function weitere(array $stellen): int { return max(0, self::viertel($stellen) - 4); }

    /** Preis je Monat in Cent (netto) bei monatlicher Zahlung. */
    public static function monat(array $stellen): int { return self::GRUND_CENT + self::weitere($stellen) * self::VIERTEL_CENT; }

    /** Preis je Jahr in Cent (netto) im Jahresabo: zwölf Monate abzüglich Nachlass. Je Posten gerechnet, damit es zu den Einzelpreisen passt. */
    public static function jahr(array $stellen): int { return self::jahrStueck(self::GRUND_CENT) + self::weitere($stellen) * self::jahrStueck(self::VIERTEL_CENT); }

    /** Jahrespreis eines Postens in Cent (geht bei beiden Posten ohne Rest auf: 397,80 € und 48,45 €). */
    public static function jahrStueck(int $monatCent): int { return intdiv($monatCent * 12 * (100 - self::JAHR_NACHLASS_PROZENT), 100); }

    public static function euro(int $cent): string { return number_format($cent / 100, 2, ',', '.') . ' €'; }

    /** Stellen als Text, z. B. „3,25 Stellen (2 Vollzeit, 1 Dreiviertel, 1 Halbtags, 1 in Weiterbildung kostenlos)“. */
    public static function text(array $stellen): string {
        $s = self::pruefen($stellen);
        $teile = [];
        foreach (self::NAMEN as $art => $name) if ($s[$art] > 0) $teile[] = $s[$art] . ' ' . $name . ($art === 'weiterbildung' ? ' kostenlos' : '');
        $v = self::viertel($s);
        return rtrim(rtrim(number_format($v / 4, 2, ',', ''), '0'), ',') . ($v === 4 ? ' Stelle' : ' Stellen') . ' (' . implode(', ', $teile) . ')';
    }
}
