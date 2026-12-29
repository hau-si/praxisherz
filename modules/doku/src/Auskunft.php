<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** Auskunft für „Einrichtung → Übersichten“ der Basis: Löschfristen und KI-Aufgaben aus den echten Einstellungen. Nie Patientendaten oder Inhalte. */
final class Auskunft {
    /** @return array{fristen:list<array>,ki:list<array>,mails:list<array>} */
    public static function sammeln(): array {
        $t = static fn(int $n): string => $n === 1 ? '1 Tag' : $n . ' Tagen';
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
        return ['fristen' => [
            ['was' => 'Tonaufnahmen (sofort nach der Umwandlung in Text, spätestens nach)', 'nach' => Aufnahmen::TON_STUNDEN . ' Stunden', 'link' => ''],
            ['was' => 'Übertragene Gespräche und Entwürfe', 'nach' => $t(Sitzungen::TAGE_UEBERTRAGEN), 'link' => ''],
            ['was' => 'Nicht übertragene Gespräche und Entwürfe (nach der letzten Änderung)', 'nach' => $t(Sitzungen::TAGE_OFFEN), 'link' => ''],
            ['was' => 'Erledigte Aufgaben am Empfang (offene bleiben, bis jemand sie abhakt)', 'nach' => $t(Aufgaben::TAGE_ERLEDIGT), 'link' => ''],
            ['was' => 'Aufrufe aus T2med ohne Aufnahme', 'nach' => $t(Sitzungen::TAGE_LEER), 'link' => '']], 'ki' => $ki, 'mails' => []];
    }
}
