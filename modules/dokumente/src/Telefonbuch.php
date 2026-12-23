<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Patientennummer aus dem Patientenverzeichnis der Basis (Praxis → Verzeichnis; Wunsch des Nutzers 16.12.2026, seit Dokumente beta.31 zentral
 * statt über einen Index des Moduls Telefon): Für den GDT-Weg braucht T2med die Patientennummer. Übernommen wird eine Nummer nur, wenn
 * Nachname, Vorname und Geburtsdatum zusammen genau einen Patienten ergeben – nie geraten (PraxisherzPatienten::finden).
 */
final class Telefonbuch {
    /** Schreibweise für Vergleiche (Kleinbuchstaben, Umlaute ausgeschrieben, nur Buchstaben). */
    public static function norm(string $s): string {
        $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'ú' => 'u', 'ù' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ø' => 'oe', 'å' => 'a', 'š' => 's', 'č' => 'c', 'ž' => 'z', 'ł' => 'l']);
        return (string)preg_replace('/[^a-z]/', '', $s);
    }

    public static function bereit(): bool { return \PraxisherzPatienten::verzeichnis() !== null; }

    /** Patientennummer bei genau einem passenden Patienten (Vorname nötig), sonst ''. */
    public static function nummer(string $nachname, string $vorname, string $geburt): string {
        if (trim($vorname) === '' || trim($nachname) === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geburt)) return '';
        $p = \PraxisherzPatienten::finden('', $vorname, $nachname, $geburt);
        return $p && preg_match('/^[1-9][0-9]{0,11}$/D', (string)$p['nummer']) ? (string)$p['nummer'] : '';
    }

    /**
     * Für ein Dokument mit Patient von der KI bzw. von Hand ohne Nummer: Nummer aus dem Patientenverzeichnis eintragen, wenn eindeutig.
     * Liefert true, wenn eine Nummer übernommen wurde.
     */
    public static function ergaenzen(int $id): bool {
        $d = Dokumente::eins($id);
        if (!$d || $d['p_nummer'] !== '' || !in_array($d['p_stand'], ['ki', 'hand'], true)) return false;
        $n = self::nummer((string)$d['p_nachname'], (string)$d['p_vorname'], (string)$d['p_geb']);
        if ($n === '') return false;
        Dokumente::setzen($id, ['p_nummer' => $n]);
        Dokumente::vermerken($id, '', 'Patientennummer ' . $n . ' aus dem Patientenverzeichnis (Name und Geburtsdatum eindeutig)');
        return true;
    }
}
