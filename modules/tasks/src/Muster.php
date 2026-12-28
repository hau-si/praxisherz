<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Mustervorlagen: fertige Aufgabenlisten zum Übernehmen in einen Arbeitsplatz oder eine Funktion. Es sind Vorschläge zum Anpassen,
 * keine vollständigen Pflichtenlisten; jede Praxis prüft selbst, was für sie gilt.
 */
final class Muster {
    /** je Aufgabe: Titel, Intervall, Hinweis, [Einheit, Soll von, Soll bis] bei Messwert */
    public const VORLAGEN = [
        'empfang' => ['name' => 'Empfang: Tagesablauf', 'aufgaben' => [
            ['Anrufbeantworter abhören', 'tag', 'vor der Sprechstunde'],
            ['Posteingang und Faxeingang durchsehen', 'tag', ''],
            ['Wartezimmer aufräumen und lüften', 'tag', ''],
            ['Kasse zählen', 'tag', 'nach der Sprechstunde'],
            ['Formulare und Rezeptpapier nachfüllen', 'woche', ''],
            ['Bestellliste Büromaterial prüfen', 'monat', ''],
        ]],
        'labor' => ['name' => 'Labor', 'aufgaben' => [
            ['Kühlschrank Labor: Temperatur ablesen', 'tag', '', ['°C', '2', '8']],
            ['Laborproben für den Fahrdienst bereitstellen', 'tag', ''],
            ['Arbeitsflächen desinfizieren', 'tag', 'nach der Sprechstunde'],
            ['Verbrauchsmaterial auffüllen', 'woche', ''],
            ['Verfallsdaten Labormaterial prüfen', 'monat', ''],
        ]],
        'impfstoffe' => ['name' => 'Impfstoffe', 'aufgaben' => [
            ['Kühlschrank Impfstoffe: Temperatur ablesen', 'tag', '', ['°C', '2', '8']],
            ['Impfstoffbestand zählen', 'woche', ''],
            ['Verfallsdaten der Impfstoffe prüfen', 'monat', ''],
        ]],
        'hygiene' => ['name' => 'Hygiene', 'aufgaben' => [
            ['Flächen in den Behandlungsräumen desinfizieren', 'tag', 'nach der Sprechstunde'],
            ['Spender für Händedesinfektion und Seife auffüllen', 'woche', ''],
            ['Sterilgut: Verfallsdaten prüfen', 'monat', ''],
            ['Hygieneplan durchsehen und Team unterweisen', 'jahr', ''],
        ]],
        'notfall' => ['name' => 'Notfallausstattung', 'aufgaben' => [
            ['Defibrillator: Statusanzeige prüfen', 'woche', ''],
            ['Notfallkoffer: Vollständigkeit und Verfallsdaten', 'monat', ''],
            ['Sauerstoffflasche: Füllstand prüfen', 'monat', ''],
            ['Notfallübung im Team', 'jahr', ''],
        ]],
        'organisation' => ['name' => 'Praxisorganisation', 'aufgaben' => [
            ['Datensicherung prüfen (Einrichtung → Sicherung)', 'woche', ''],
            ['Teambesprechung mit Protokoll', 'monat', ''],
            ['Erste-Hilfe-Material prüfen', 'halbjahr', ''],
            ['Feuerlöscher: Prüfplakette ansehen', 'jahr', ''],
        ]],
    ];

    /**
     * Aufgaben einer Vorlage für $ziel („alle“, „platz:<id>“, „funktion:<id>“) anlegen. Was es dort mit gleichem Titel schon gibt, bleibt unberührt.
     * @return array{neu:int,vorhanden:int}
     */
    public static function uebernehmen(string $schluessel, string $ziel, ?int $zeit = null): array {
        $v = self::VORLAGEN[$schluessel] ?? throw new InvalidArgumentException('Diese Mustervorlage gibt es nicht.');
        $da = [];
        foreach (Aufgaben::liste() as $a) $da[($a['art'] === 'alle' ? 'alle' : $a['art'] . ':' . (int)$a['ziel']) . '|' . mb_strtolower((string)$a['titel'])] = true;
        $neu = 0;
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($v['aufgaben'] as $m) {
                if (isset($da[$ziel . '|' . mb_strtolower($m[0])])) continue;
                Aufgaben::speichern(0, ['titel' => $m[0], 'hinweis' => $m[2], 'ziel' => $ziel, 'intervall' => $m[1], 'wochentage' => ['1', '2', '3', '4', '5']]
                    + (isset($m[3]) ? ['mess' => '1', 'einheit' => $m[3][0], 'soll_min' => $m[3][1], 'soll_max' => $m[3][2]] : []), $zeit);
                $neu++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return ['neu' => $neu, 'vorhanden' => count($v['aufgaben']) - $neu];
    }
}
