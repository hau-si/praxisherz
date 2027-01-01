<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $f = qm_modul()->fristen();
        $sql = static fn(string $s): \Closure => static fn() => Speicher::pdo()->query($s, \PDO::FETCH_NUM);
        $dateien = static fn(string $art, string $id): string => "(SELECT COALESCE(SUM(d.groesse), 0) FROM dateien d WHERE d.art = '$art' AND d.bezug = $id)";
        return ['fristen' => [['was' => 'QM-Dokumente mit allen Fassungen und Lesebestätigungen', 'nach' => '', 'link' => ''],
            $f->auskunft('kuehl_werte', Kuehl::fristBisher(), self::kuehlWerte(...)),
            ['was' => 'Kühlschrank: Tageswerte, Abweichungen und Antworten (Monatsnachweis)', 'nach' => '', 'link' => ''],
            ['was' => 'Protokolle der Teambesprechung mit Nachträgen, Aufgaben und Lesebestätigungen', 'nach' => '', 'link' => ''],
            ['was' => 'Fehler und Beschwerden mit Maßnahmen (löschen mit dem Recht dafür)', 'nach' => '', 'link' => ''],
            $f->auskunft('brett', null, $sql("SELECT CAST(strftime('%s', b.bis) AS INTEGER), 400 + LENGTH(b.text) + " . $dateien('brett', 'b.id') . " FROM brett b WHERE b.bis <> '' AND b.bis < date('now')")),
            $f->auskunft('teamecke', null, $sql('SELECT angelegt, 300 + LENGTH(frage) + (SELECT COALESCE(SUM(100 + LENGTH(a.text)), 0) FROM team_antworten a WHERE a.frage = f.id) FROM team_fragen f
                UNION ALL SELECT angelegt, 200 + LENGTH(text) FROM team_danke UNION ALL SELECT angelegt, 300 FROM team_ziele UNION ALL SELECT am, 100 FROM team_held UNION ALL SELECT am, 400 FROM team_steck')),
            $f->auskunft('diskussionen', null, $sql('SELECT x.fertig_am, 400 + LENGTH(x.text) + (SELECT COALESCE(SUM(150 + LENGTH(b.text)), 0) FROM diskussion_beitraege b WHERE b.diskussion = x.id) + ' . $dateien('diskussion', 'x.id') . " FROM diskussionen x WHERE x.stand = 'fertig'")),
            $f->auskunft('nachweise', null, $sql('SELECT MIN(am), 250 * COUNT(*), COUNT(*) FROM lektion_nachweise GROUP BY am / 86400')),
            ['was' => 'Gefährdungsbeurteilungen mit Maßnahmen (löschen mit dem Recht dafür)', 'nach' => '', 'link' => ''],
            $f->auskunft('import', null, static function (): \Generator {
                foreach (glob(Speicher::ordner('tmp') . '/{datei-,upload-,imp}*', GLOB_BRACE) ?: [] as $d) if (is_file($d)) yield [(int)filemtime($d), (int)filesize($d)];
            })], 'ki' => [], 'mails' => []];
    }

    /** Messwerte je Tag und Kühlschrank zusammengefasst, dazu die PDF-Belege ohne eigene Anzahl (sie gehen mit ihrem Monat). */
    private static function kuehlWerte(): \Generator {
        yield from Speicher::pdo()->query('SELECT MIN(zeit), 30 * COUNT(*), COUNT(*) FROM kuehl_werte GROUP BY kuehlschrank, zeit / 86400', \PDO::FETCH_NUM);
        foreach (Kuehl::zeilen("SELECT id, CAST(strftime('%s', monat || '-01') AS INTEGER) AS ab FROM kuehl_dateien WHERE art = 'pdf' AND monat <> ''", []) as $d) {
            if ($p = KuehlEingang::pfad((int)$d['id'])) yield [(int)$d['ab'], (int)@filesize($p), 0];
        }
    }
}
