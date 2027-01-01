<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen aus den echten Einstellungen (Format: docs/MODULE-TOML.md). */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $k = aw_modul(); $f = $k->fristen();
        return ['fristen' => [
            $f->auskunft('quartale', Einst::fristBisher(), self::quartale(...)),
            $f->auskunft('bogenangaben', null, static fn(): \Generator => Bogenangaben::posten($k)),
            ['was' => 'Geprüfte, aber nicht übernommene Dateien (nur Summen)', 'nach' => '1 Stunde', 'link' => ''],
            $f->auskunft('hinweise'),
            ['was' => 'Statistikdateien aus T2med', 'nach' => 'dem Lesen sofort', 'link' => '']], 'ki' => [], 'mails' => []];
    }

    /** Platzbedarf je Quartal. Die Frist läuft ab dem Beginn des Quartals. @return \Generator<array{0:int, 1:int, 2:int}> */
    private static function quartale(): \Generator {
        foreach (['SELECT e.quartal, 200 * COUNT(*) + 90 * COALESCE(SUM((SELECT COUNT(*) FROM zeilen z WHERE z.einlesung = e.id)), 0) + 60 * COALESCE(SUM((SELECT COUNT(*) FROM anteile a WHERE a.einlesung = e.id)), 0) AS b, COUNT(*) AS n FROM einlesungen e GROUP BY e.quartal',
            'SELECT quartal, SUM(LENGTH(CAST(daten AS BLOB))) AS b, COUNT(*) AS n FROM sicherung GROUP BY quartal', 'SELECT quartal, SUM(LENGTH(CAST(daten AS BLOB))) AS b, COUNT(*) AS n FROM pruefstatistik GROUP BY quartal',
            'SELECT quartal, SUM(LENGTH(CAST(daten AS BLOB))) AS b, COUNT(*) AS n FROM bescheide GROUP BY quartal', 'SELECT quartal, SUM(200 + LENGTH(CAST(inhalt AS BLOB))) AS b, COUNT(*) AS n FROM nachmelden GROUP BY quartal'] as $sql)
            foreach (Speicher::zeilen($sql) as $z) yield [(int)strtotime(Quartal::beginn((string)$z['quartal'])), (int)$z['b'], (int)$z['n']];
    }
}
