<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * „Ist da“ bringt am selben PC das Fenster „Offene Ziffern“ (Modul Auswertung). Nur wenn die Basis das für diesen PC sagt (Kopfzeile Arbeitsplatz, „offene_ziffern“; ab Werk aus). Übergeben wird die
 * Patientennummer in einer Datei, die der Agent-Abruf dieses PCs nach Sekunden löscht (docs/MODUL-SCHNITTSTELLE.md, „Offene Ziffern“). Ob und was erscheint, entscheiden Basis und Auswertung.
 */
final class OffeneZiffern {
    /** Wirft nie: Der Klick „Ist da“ gilt immer. */
    public static function melden(\PraxisherzModul $k, int $termin, array $server): bool {
        try {
            $pc = json_decode(rawurldecode((string)($server['PRAXISHERZ_ARBEITSPLATZ'] ?? '')), true);
            if (!is_array($pc) || ($pc['offene_ziffern'] ?? false) !== true || !preg_match('/^[0-9a-f]{16}$/D', (string)($pc['id'] ?? ''))) return false;
            $o = (string)($k->verbindung('arbeitsplatz')['ordner'] ?? '');
            $t = $o !== '' && @is_dir($o) ? Termine::eins($k, $termin) : null;
            $nummer = ltrim((string)($t['patient']['nummer'] ?? ''), '0');
            if ($t === null || $t['stand'] !== 'da' || !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer)) return false;
            $kennung = bin2hex(random_bytes(8)); $tmp = "$o/.offen-$kennung.tmp";
            $inhalt = (string)json_encode(['format' => 1, 'art' => 'offen', 'platz' => $pc['id'], 'nummer' => $nummer, 'zeit' => time()]);
            if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return false; }
            @chmod($tmp, 0640);
            return @rename($tmp, "$o/offen-$kennung.json");
        } catch (\Throwable) { return false; }
    }
}
