<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen und KI-Aufgaben aus den echten Einstellungen. Nie Patientendaten oder Inhalte. */
final class Auskunft {
    /** @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $ki = [];
        $k = doku_modul();
        foreach (array_keys(Ki::AUFGABEN) as $art) {
            $z = Ki::zustand($k, $art);
            $a = $z['anbieter'];
            $x = $a ? Ki::ersatz($k, $art) : null;          // springt bei Ausfall ein; extern nur mit Zustimmung
            $ki[] = ['aufgabe' => $art === 'ton' ? 'Gespräche aufnehmen und in Text umwandeln' : 'Entwurf für die Akte aus dem Gespräch schreiben', 'link' => '/doku/einstellungen#ki',
                'anbieter' => ($a['name'] ?? '') . (is_array($x) ? ' (Ersatz: ' . $a['ersatz']['name'] . ')' : ''), 'modell' => $a ? (Ki::modell($a, Ki::laden()[$art], $art) ?: (string)$a[$art === 'ton' ? 'modell_ton' : 'modell']) : '',
                'extern' => $a ? $a['extern'] || ($x['extern'] ?? false) : null, 'an' => $z['an'], 'grund' => $z['grund']];
        }
        $z = Ki::zustand($k, 'text');
        $ki[] = ['aufgabe' => 'Aufgaben für den Empfang aus dem Gespräch vorschlagen', 'link' => '/doku/einstellungen#danach', 'an' => Aufgaben::kiAn() && $z['an'], 'grund' => Aufgaben::kiAn() ? $z['grund'] : 'Ausgeschaltet (Einstellungen → Danach zu tun).'] + end($ki);
        $f = $k->fristen();
        $gespraeche = static fn(string $zeit, string $wo): \Closure => static fn() => Speicher::pdo()->query("SELECT MIN($zeit), SUM(200 + LENGTH(gespraech) + LENGTH(entwurf) + LENGTH(patient) + LENGTH(diktate) + LENGTH(vorschlaege) + LENGTH(gdt_text)), COUNT(*)
            FROM sitzungen WHERE $wo GROUP BY $zeit / 86400", \PDO::FETCH_NUM);
        return ['fristen' => [
            ['was' => 'Tonaufnahmen (sofort nach der Umwandlung in Text, spätestens nach)', 'nach' => Aufnahmen::TON_STUNDEN . ' Stunden', 'link' => ''],
            $f->auskunft('uebertragen', null, $gespraeche('uebertragen', "stand = 'uebertragen'")),
            $f->auskunft('offen', null, $gespraeche('geaendert', "stand = 'offen' AND (gespraech != '' OR entwurf != '')")),
            $f->auskunft('aufgaben', null, static fn() => Speicher::pdo()->query("SELECT MIN(erledigt), SUM(200 + LENGTH(patient) + LENGTH(text)), COUNT(*) FROM aufgaben WHERE stand = 'erledigt' GROUP BY erledigt / 86400", \PDO::FETCH_NUM)),
            $f->auskunft('leer')], 'ki' => $ki, 'mails' => []];
    }
}
