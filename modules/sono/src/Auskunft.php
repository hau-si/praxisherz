<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $f = sono_modul()->fristen();
        $bild = "b.abgelegt > 1 AND b.nas <> '' AND b.ausgelagert = 0 AND s.quelle <> 'import' AND b.geholt";
        return ['fristen' => [
            $f->auskunft('bilder', self::bisher(), static fn(): \Generator => self::bilder('s.erstellt', "$bild = 0")),
            $f->auskunft('geholt', null, static fn(): \Generator => self::bilder('b.geholt', "$bild > 0")),
            $f->auskunft('fehler', null, static fn(): array => array_map(static fn(string $d): array => [(int)@filemtime($d), (int)@filesize($d)], glob(Speicher::$data . '/fehler/*') ?: [])),
            $f->auskunft('kennungen'),
            $f->auskunft('abgebrochen'),
            ['was' => 'Untersuchungen und Befunde', 'nach' => '', 'link' => '']], 'ki' => [], 'mails' => []];
    }

    /** Monate aus den früheren Einstellungen des Moduls (0 = unbegrenzt), wie behalten() in lib/sonodienst.py; null = nie gespeichert */
    public static function bisher(): ?int {
        $w = trim(Speicher::wert('behalten_monate'));
        return preg_match('/^[0-9]{1,6}$/D', $w) ? min(240, (int)$w) : null;
    }

    /** Große Dateien, die ausgelagert werden können (bei Clips der Film) */
    private static function bilder(string $zeit, string $wo): \Generator {
        foreach (Speicher::pdo()->query("SELECT $zeit, b.studie, CASE WHEN b.art = 'clip' AND b.film <> '' THEN b.film ELSE b.datei END FROM bilder b JOIN studien s ON s.id = b.studie WHERE $wo", \PDO::FETCH_NUM) as [$z, $studie, $datei])
            yield [(int)$z, (int)@filesize(Speicher::$data . '/studien/' . (int)$studie . '/' . basename((string)$datei))];
    }
}
