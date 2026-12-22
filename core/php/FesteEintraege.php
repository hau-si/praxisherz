<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Feste Einträge des Verzeichnisses (Praxis → Verzeichnis: Praxen, Lieferanten, Apotheken …) an anderen Stellen wählen, statt sie doppelt zu pflegen:
 * Vertretungspraxen (Öffnungszeiten) in der Basis, Lieferanten im Modul Aufgaben. Gemerkt wird der Schlüssel „<id des Eintrags>|<Bereich>“
 * (nicht die Nummer des Bereichs, die wechselt beim Speichern); Name, Telefon, Fax und E-Mail kommen danach immer aus dem Verzeichnis.
 * Aufgaben bekommt nur diese festen Einträge als Datei, nie Zugang zum Verzeichnis mit den Patienten.
 */
final class FesteEintraege {
    public const MAX = 1000;

    public function __construct(private Database $db) {}

    /** @return array<string,array{name:string,telefon:string,fax:string,email:string,gruppe:string}> nach Schlüssel */
    public static function alle(): array {
        $out = [];
        foreach (Verzeichnis::festWege('', self::MAX) as $w) {
            $out[$w['eid'] . '|' . $w['bereich']] = ['name' => mb_substr($w['name'] . ($w['bereich'] !== '' ? ' · ' . $w['bereich'] : ''), 0, 100),
                'telefon' => (string)$w['telefon'], 'fax' => (string)$w['fax'], 'email' => (string)$w['email'], 'gruppe' => (string)$w['gruppe']];
        }
        return $out;
    }

    /**
     * Bei jeder Anfrage an ein Modul und beim Öffnen der Öffnungszeiten: Hat sich das Verzeichnis geändert, Vertretungspraxen nachziehen und die
     * Liste für Aufgaben neu schreiben. Sonst nur ein Blick auf Zeit und Größe der Datei. true = Vertretungspraxen geändert (neu verteilen).
     */
    public function nachziehen(Zeiten $z): bool {
        $datei = Verzeichnis::$ordner . '/patienten.sqlite';
        clearstatcache(true, $datei);
        $stand = @is_file($datei) ? @filemtime($datei) . ':' . @filesize($datei) : '';
        $ordner = Bereiche::ordner('tasks');
        $fehlt = @is_dir($ordner) && !@is_file($ordner . '/verzeichnis.json');
        if ($stand === '' || (!$fehlt && $this->db->setting('feste.stand') === $stand)) return false;
        try { $alle = self::alle(); } catch (\Throwable) { return false; }   // Datei gerade gesperrt: beim nächsten Aufruf
        self::melden($ordner, $alle);
        $neu = $z->praxenNachziehen($alle);
        $this->db->store('feste.stand', $stand);
        return $neu;
    }

    private static function melden(string $ordner, array $alle): void {
        if (!@is_dir($ordner) || is_link($ordner)) return;
        $json = (string)json_encode(['format' => 1, 'eintraege' => (object)$alle], JSON_UNESCAPED_UNICODE);
        $datei = $ordner . '/verzeichnis.json';
        if ((string)@file_get_contents($datei) === $json) return;
        if (@file_put_contents($datei . '.neu', $json) === false) return;
        @chmod($datei . '.neu', 0644);   // nur feste Einträge (Einrichtungen), keine Patienten
        @rename($datei . '.neu', $datei);
    }
}
