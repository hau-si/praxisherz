<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Patientennummer aus dem Telefonbuch des Moduls Telefon (Wunsch des Nutzers 16.12.2026): Für den GDT-Weg braucht T2med die
 * Patientennummer. Telefon legt im Austauschordner `dokumente_telefon` die Datei `telefonbuch/index.sqlite` ab (nur Prüfwerte von
 * Nachname + Geburtsdatum und Vorname, dazu die Nummer; siehe PraxisherzTelefon\Buchindex). Übernommen wird eine Nummer nur, wenn
 * Nachname, Vorname und Geburtsdatum zusammen genau eine Patientennummer ergeben – nie geraten.
 * `norm`, `schluessel` und `vor` müssen gleich `PraxisherzTelefon\Buchindex` bleiben (Test).
 */
final class Telefonbuch {
    public const SALZ = 'praxisherz-telefonbuch-v1';

    /** Datei im Austauschordner (Tests setzen Faxen::$austausch). */
    public static function datei(): string { return Faxen::$austausch . '/telefonbuch/index.sqlite'; }

    public static function norm(string $s): string {
        $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'ú' => 'u', 'ù' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ø' => 'oe', 'å' => 'a', 'š' => 's', 'č' => 'c', 'ž' => 'z', 'ł' => 'l']);
        return (string)preg_replace('/[^a-z]/', '', $s);
    }

    public static function schluessel(string $nachname, string $geburt): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt)) return [];
        $teile = preg_split('/[\s]+/u', trim($nachname)) ?: [];
        $namen = array_unique(array_filter([self::norm($nachname), self::norm((string)end($teile))], fn($n) => $n !== ''));
        return array_values(array_map(fn($n) => hash('sha256', self::SALZ . "|n|$n|$geburt"), $namen));
    }

    public static function vor(string $vorname): string {
        $erstes = self::norm((string)(preg_split('/[\s-]+/u', trim($vorname))[0] ?? ''));
        return $erstes === '' ? '' : hash('sha256', self::SALZ . "|v|$erstes");
    }

    public static function bereit(): bool { return @is_file(self::datei()); }

    /** Patientennummer bei genau einem passenden Patienten, sonst ''. */
    public static function nummer(string $nachname, string $vorname, string $geburt): string {
        $k = self::schluessel($nachname, $geburt);
        $v = self::vor($vorname);
        if (!$k || $v === '' || !self::bereit()) return '';
        try {
            $db = new \PDO('sqlite:' . self::datei(), null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]);
            $s = $db->prepare('SELECT DISTINCT n FROM p WHERE v = ? AND k IN (' . implode(',', array_fill(0, count($k), '?')) . ') LIMIT 2');
            $s->execute([$v, ...$k]);
            $n = $s->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return '';   // Datei gerade im Austausch oder beschädigt: dann eben ohne Nummer
        }
        return count($n) === 1 && preg_match('/^[1-9][0-9]{0,11}$/D', (string)$n[0]) ? (string)$n[0] : '';
    }

    /**
     * Für ein Dokument mit Patient von der KI bzw. von Hand ohne Nummer: Nummer aus dem Telefonbuch eintragen, wenn eindeutig.
     * Liefert true, wenn eine Nummer übernommen wurde.
     */
    public static function ergaenzen(int $id): bool {
        $d = Dokumente::eins($id);
        if (!$d || $d['p_nummer'] !== '' || !in_array($d['p_stand'], ['ki', 'hand'], true)) return false;
        $n = self::nummer((string)$d['p_nachname'], (string)$d['p_vorname'], (string)$d['p_geb']);
        if ($n === '') return false;
        Dokumente::setzen($id, ['p_nummer' => $n]);
        Dokumente::vermerken($id, '', 'Patientennummer ' . $n . ' aus dem Telefonbuch (Name und Geburtsdatum eindeutig)');
        return true;
    }
}
