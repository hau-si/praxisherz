<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Zahlen je Woche und Terminart. Gezählt wird, was in den Terminen steht; bevor alte Termine gelöscht werden, wandern sie als reine Summen in die Tabelle wochen. Nie Patienten, nie
 * einzelne Mitarbeitende, keine Ranglisten.
 */
final class Auswertung {
    public const WAS = ['termine' => 'Termine', 'homepage' => 'Homepage', 'telefon' => 'Telefonmenü', 'team' => 'Team', 'nicht_erschienen' => 'nicht erschienen', 'abgesagt' => 'abgesagt'];
    private const MONATE = 24;
    /** Montag der Woche eines Termins */
    private const MONTAG = "date(tag, '-' || ((CAST(strftime('%w', tag) AS INTEGER) + 6) % 7) || ' days')";

    private static function zaehlen(string $wo): string {
        $mitglied = "stand IN ('gebucht', 'da', 'fertig', 'nicht_erschienen')";
        $teile = ['termine' => $mitglied, 'nicht_erschienen' => "stand = 'nicht_erschienen'", 'abgesagt' => "stand = 'abgesagt'"];
        foreach (['homepage', 'telefon'] as $q) $teile[$q] = "$mitglied AND quelle = '$q'";
        $teile['team'] = "$mitglied AND COALESCE(quelle, 'team') NOT IN ('homepage', 'telefon')";
        return implode(' UNION ALL ', array_map(static fn(string $was, string $b): string => 'SELECT ' . self::MONTAG . " AS montag, terminart, '$was' AS was, COUNT(*) AS zahl FROM termine WHERE ($b) AND ($wo) GROUP BY 1, 2", array_keys($teile), $teile));
    }

    /** Vor dem Löschen alter Termine ihre Summen festhalten; läuft in derselben Transaktion (Pflege). $alt = Abfrage der Nummern */
    public static function merken(string $alt, array $grenze): void {
        $sql = self::zaehlen("id IN ($alt)");
        $werte = [];
        for ($i = substr_count($sql, 'UNION ALL') + 1; $i > 0; $i--) array_push($werte, ...$grenze);
        foreach (Speicher::zeilen($sql, $werte) as $z) Speicher::tun('INSERT INTO wochen(montag, terminart, was, zahl) VALUES(?, ?, ?, CAST(? AS INTEGER)) ON CONFLICT DO UPDATE SET zahl = zahl + excluded.zahl', [$z['montag'], $z['terminart'], $z['was'], $z['zahl']]);
        Speicher::tun('DELETE FROM wochen WHERE montag < ?', [date('Y-m-d', (int)strtotime(Zeit::heute() . ' -' . self::MONATE . ' months'))]);
    }

    /** Volle Wochen und die laufende bis gestern, neueste zuerst. @return array<string, array<string, int>> Montag → was → Zahl */
    public static function wochen(string $art = '', int $anzahl = 13): array {
        $ab = Zeit::plus(Zeit::montag(Zeit::heute()), -7 * ($anzahl - 1)); $o = [];
        for ($i = 0; $i < $anzahl; $i++) $o[Zeit::plus(Zeit::montag(Zeit::heute()), -7 * $i)] = array_fill_keys(array_keys(self::WAS), 0);
        $alle = array_merge(Speicher::zeilen('SELECT montag, terminart, was, zahl FROM wochen WHERE montag >= ?', [$ab]), Speicher::zeilen(self::zaehlen("tag < '" . Zeit::heute() . "' AND tag >= '$ab'")));
        foreach ($alle as $z) if (isset($o[$z['montag']][$z['was']]) && ($art === '' || $z['terminart'] === $art)) $o[$z['montag']][$z['was']] += (int)$z['zahl'];
        return $o;
    }
}
