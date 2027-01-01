<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $f = tk_modul()->fristen();
        $sql = static fn(string $s): \Closure => static fn() => Speicher::pdo()->query($s, \PDO::FETCH_NUM);
        return ['fristen' => [
            $f->auskunft('notizen', null, $sql('SELECT erledigt, 200 + LENGTH(text) FROM notizen WHERE erledigt > 0')),
            $f->auskunft('bestellungen', null, $sql('SELECT MIN(bestellt), 200 * COUNT(*), COUNT(*) FROM bestellungen WHERE bestellt > 0 GROUP BY bestellt / 86400')),
            $f->auskunft('auftraege', null, $sql("SELECT erledigt, 250 + LENGTH(text) FROM auftraege WHERE erledigt > 0")),
            $f->auskunft('nachrichten', null, $sql("SELECT a.zeit, 250 + LENGTH(a.text) + 60 * (SELECT COUNT(*) FROM auftrag_leser l WHERE l.auftrag = a.id) FROM auftraege a WHERE a.art = 'nachricht' AND a.erledigt = 0")),
            $f->auskunft('erledigt', null, $sql('SELECT MIN(zeit), 150 * COUNT(*) + SUM(LENGTH(notiz)), COUNT(*) FROM erledigt GROUP BY zeit / 86400')),
            $f->auskunft('wahl', null, $sql("SELECT CAST(strftime('%s', datum) AS INTEGER), 100 * COUNT(*), COUNT(*) FROM wahl WHERE datum <= date('now') GROUP BY datum")),
            $f->auskunft('uebernahme', null, $sql("SELECT CAST(strftime('%s', datum) AS INTEGER), 150 * COUNT(*), COUNT(*) FROM uebernahme GROUP BY datum")),
            ['was' => 'Abgeschlossene Durchgänge von Abläufen „bei Bedarf“, auch mit Patientennummer', 'nach' => Ablaeufe::LOESCH_TAGE . ' Tagen (Vorgabe, je Ablauf einstellbar)', 'link' => '/tasks/ablaeufe'],
            ['was' => 'Gerätebuch mit Wartungen und Dokumenten', 'nach' => '', 'link' => '']], 'ki' => [],
            'mails' => [['was' => 'Messwert außerhalb des Sollbereichs', 'an' => Aufgaben::meldeAdressen(), 'noetig' => true, 'link' => '/tasks/listen#benachrichtigung']]];
    }
}
