<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Meldet der Basis, wer heute oder gestern ausgestempelt hat (ausgestempelt.json im Ordner der Verbindung „arbeitsplatz“): Danach verlangt die
 * Mitarbeiterkarte wieder das Passwort. Nur Anmeldename, Augenblick des letzten Ausstempelns und ob die Person wieder eingestempelt ist – nie Name,
 * Arbeitszeit oder Nachträge. Geschrieben wird nur beim Stempeln von Kommen und Gehen. Format in docs/MODUL-SCHNITTSTELLE.md.
 */
final class Ausgestempelt {
    private static function datei(): string { return Kalender::$ordner . '/ausgestempelt.json'; }

    /** @return list<array{login:string,geht:int,da:bool}> */
    public static function daten(): array {
        $st = Speicher::pdo()->prepare("SELECT m.id, m.login, MAX(r.zeit) AS geht FROM mitarbeiter m JOIN zeit_roh r ON r.mitarbeiter = m.id
            WHERE m.login <> '' AND r.art = 'geht' AND r.herkunft = 'stempel' AND r.zeit >= CAST(? AS INTEGER) GROUP BY m.id ORDER BY m.login");
        $st->execute([(int)strtotime(date('Y-m-d 00:00:00', strtotime(date('Y-m-d 12:00:00', Zeiten::jetzt()) . ' -1 day')))]);
        $o = [];
        foreach ($st->fetchAll() as $z) $o[] = ['login' => (string)$z['login'], 'geht' => (int)$z['geht'], 'da' => Zeiten::stand((int)$z['id'])['stand'] !== 'aus'];
        return $o;
    }

    /** Nach dem Stempeln. Ohne den Ordner der Basis geschieht nichts. Wirft nie: Das Stempeln selbst ist schon gespeichert. */
    public static function melden(): void {
        if (!@is_dir(Kalender::$ordner)) return;
        $sperre = null;
        try {
            // Zwei Anfragen zugleich: der Reihe nach, damit die letzte auch den neuesten Stand schreibt
            $sperre = @fopen(Speicher::$data . '/ausgestempelt.lock', 'c');
            if ($sperre) flock($sperre, LOCK_EX);
            $personen = self::daten();
            $alt = json_decode((string)@file_get_contents(self::datei()), true);
            if (($alt['personen'] ?? []) === $personen) return;
            $tmp = self::datei() . '.neu';
            if (@file_put_contents($tmp, json_encode(['format' => 1, 'personen' => $personen], JSON_THROW_ON_ERROR)) === false) return;
            @chmod($tmp, 0660);
            @rename($tmp, self::datei());
        } catch (\Throwable $e) { error_log('personal: Ausstempeln nicht an die Basis gemeldet (' . $e::class . ')');
        } finally { if ($sperre) fclose($sperre); }
    }

    public static function entfernen(): void { @unlink(self::datei()); }
}
