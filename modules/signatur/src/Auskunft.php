<?php
declare(strict_types=1);
namespace PraxisherzSignatur;

/**
 * Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen, KI-Aufgaben und automatische E-Mails dieses Moduls aus den echten Einstellungen
 * (Format: docs/MODULE-TOML.md, Schlüssel „auskunft“ im Einrichtungs-Überblick). Nie Patientendaten, Schlüssel oder Inhalte.
 */
final class Auskunft {
    /** nach = '' heißt „nie gelöscht“, link = '' heißt „fest“. @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $f = sg_modul()->fristen();
        $zu = '("uebertragen","abgebrochen")';
        $imPdf = Seite::stiftImPdf() && Seite::stiftKennung() !== '';
        return ['fristen' => [
            $f->auskunft('vorgaenge', null, static fn(): \Generator => self::vorgaenge($zu)),
            ['link' => '/signatur/einstellungen#stiftdaten'] + $f->auskunft('stiftdaten', null, static fn(): \Generator => self::stift($zu),
                $imPdf ? 'Stiftdaten der Unterschrift (verschlüsselt, auch im PDF)' : null, $imPdf ? 'mit dem Vorgang' : null),
            $f->auskunft('einwilligungen', null, static fn(): array => Seite::pdo()->query('SELECT bis, 220 + LENGTH(titel) FROM einwilligungen WHERE bis < ' . time())->fetchAll(\PDO::FETCH_NUM)),
            ['was' => 'Offene Vorgänge und Vorlagen', 'nach' => '', 'link' => '']],
            'ki' => [['aufgabe' => 'Vorlagen entwerfen', 'anbieter' => 'wird jedes Mal gewählt', 'modell' => '', 'extern' => null, 'an' => true, 'grund' => 'Ohne Patientendaten; externe Anbieter nur nach Bestätigung.', 'link' => '']], 'mails' => []];
    }

    private static function groesse(string ...$dateien): int { return array_sum(array_map(static fn(string $d): int => (int)@filesize($d), $dateien)); }

    /** Abgeschlossene Vorgänge mit Bild und PDF, ohne die Stiftdaten */
    private static function vorgaenge(string $zu): \Generator {
        $o = Seite::unterschriftenOrdner();
        foreach (Seite::pdo()->query("SELECT id, erstellt, 600 + LENGTH(text) + LENGTH(bloecke) FROM vorgaenge WHERE status IN $zu", \PDO::FETCH_NUM) as [$id, $zeit, $bytes])
            yield [(int)$zeit, (int)$bytes + self::groesse("$o/$id.png", "$o/$id-2.png", "$o/$id.pdf", "$o/$id.nachweis")];
    }

    private static function stift(string $zu): \Generator {
        $da = [];
        foreach (glob(Seite::unterschriftenOrdner() . '/*.sdb') ?: [] as $d) { $id = (int)basename($d); $da[$id] = ($da[$id] ?? 0) + (int)@filesize($d); }
        if ($da) foreach (Seite::pdo()->query("SELECT id, erstellt FROM vorgaenge WHERE status IN $zu", \PDO::FETCH_NUM) as [$id, $zeit]) if (isset($da[(int)$id])) yield [(int)$zeit, $da[(int)$id]];
    }
}
