<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Bitte klären“ nach einer Online-Buchung: Dem Patienten sagt die Homepage nie, dass etwas auffiel (sonst ließe sich ausprobieren, wer hier Patient ist). Dafür steht
 * es hier, je Fall eine Zeile mit einem Knopf. „Erledigt“ merkt sich, wer und wann. In der Tabelle stehen nur Nummern, nie Angaben zum Patienten.
 */
final class Klaeren {
    /** Grund → [Text für die Liste, Text für Hinweise ohne Patient] */
    public const GRUENDE = [
        'unbekannt' => 'steht so nicht im Verzeichnis. Bitte Name und Geburtsdatum prüfen.',
        'doppelt' => 'hat schon einen Termin',
        'viele' => 'ist einer von mehreren Terminen mit derselben Handynummer. Bitte prüfen, ob das stimmt.',
        'angaben' => 'hat keinen Namen angegeben. Bitte anrufen.',
        'ohne_sms' => 'hat keine gültige Handynummer angegeben und deshalb keine Bestätigung.',
        'platz' => 'hat online gebucht, die Zeit war aber schon vergeben. Der Termin ist eingeschoben.',
        'spaet' => 'hat online gebucht, die Buchung kam erst nach der Uhrzeit an.',
        'unlesbar' => 'Die Angaben dazu sind nicht lesbar. Die Zeit ist gesperrt.',
        'fehlt' => 'Der Termin dazu fehlt hier. Der Patient hat vielleicht schon eine SMS. Die Zeit ist gesperrt.',
    ];
    private const OFFEN = "('halten', 'vorgemerkt', 'gebucht')";

    /** Satz für die Tagesliste, ohne Patient. $z = Zeile aus offen() */
    public static function text(array $z): string { return self::GRUENDE[$z['grund']] ?? 'Bitte prüfen.'; }

    public static function melden(string $grund, ?int $termin, string $platz = '', string $buchung = ''): void {
        Speicher::tun('INSERT INTO klaeren(termin, platz, buchung, grund, zeit) VALUES(?, ?, ?, ?, ?)', [$termin, $platz, $buchung, $grund, Zeit::jetzt()]);
    }

    /**
     * Offene Fälle, frühester zuerst. Ist der Termin abgesagt, verlegt oder vorbei, hat er sich erledigt. Ohne Angaben zum Patienten.
     * @return list<array{id:int, grund:string, termin:int, tag:string, uhr:string, platz:string}>
     */
    public static function offen(): array {
        return array_map(static function (array $z): array {
            $beginn = $z['termin'] !== null ? (int)$z['beginn'] : (int)$z['platz'];
            return ['id' => (int)$z['id'], 'grund' => (string)$z['grund'], 'termin' => (int)$z['termin'], 'tag' => Zeit::tagVon($beginn), 'uhr' => Zeit::uhrVon($beginn), 'platz' => (string)$z['platz']];
        }, Speicher::zeilen('SELECT k.*, t.beginn FROM klaeren k LEFT JOIN termine t ON t.id = k.termin WHERE k.erledigt = 0 AND (k.termin IS NULL OR t.stand IN ' . self::OFFEN . ') AND COALESCE(t.tag, ?) >= ? AND (k.termin IS NOT NULL OR CAST(k.platz AS INTEGER) > CAST(? AS INTEGER))
            ORDER BY COALESCE(t.beginn, CAST(k.platz AS INTEGER)), k.id', [Zeit::heute(), Zeit::heute(), (int)Zeit::punkt(Zeit::heute(), 0)]));
    }

    /** Nach dem Verlegen gilt der Fall für den neuen Termin. */
    public static function umziehen(int $von, int $nach): void { Speicher::tun('UPDATE klaeren SET termin = ? WHERE termin = ? AND erledigt = 0', [$nach, $von]); }

    public static function erledigt(int $id, string $wer): void { Speicher::tun('UPDATE klaeren SET erledigt = ?, wer = ? WHERE id = ? AND erledigt = 0', [Zeit::jetzt(), mb_substr($wer, 0, 120), $id]); }

    /** „Zeit freigeben“ nach einer unlesbaren oder fehlenden Buchung. */
    public static function freigeben(\PraxisherzModul $k, int $id, string $wer): void {
        $z = Speicher::zeile("SELECT * FROM klaeren WHERE id = ? AND erledigt = 0 AND grund IN ('unlesbar', 'fehlt')", [$id]);
        if (!$z) return;                                                                             // zwei klicken dasselbe
        self::erledigt($id, $wer);
        Online::freigeben($k, (string)$z['platz'], (string)$z['buchung']);
    }
}
