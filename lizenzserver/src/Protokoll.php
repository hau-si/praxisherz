<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Protokoll des Lizenzservers (Verwaltung → Protokoll): wer wann was geändert hat und welche Meldungen der Zahlungsdienst geschickt hat.
 * Nie Schlüssel, Passwörter oder Zahlungsdaten hineinschreiben. Es bleiben die neuesten 2000 Einträge.
 */
final class Protokoll {
    private \PDO $db;

    public function __construct(string $datei) {
        $this->db = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=5000;');
        $this->db->exec('CREATE TABLE IF NOT EXISTS protokoll (id INTEGER PRIMARY KEY, zeit INTEGER NOT NULL, wer TEXT NOT NULL, text TEXT NOT NULL)');
    }

    /** $wer: verwaltung | stripe | praxis | system. */
    public function schreiben(string $wer, string $text): void {
        $this->db->prepare('INSERT INTO protokoll (zeit, wer, text) VALUES (?,?,?)')->execute([time(), $wer, mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $text) ?? '', 0, 500)]);
        if (random_int(1, 50) === 1) $this->db->exec('DELETE FROM protokoll WHERE id <= (SELECT id FROM protokoll ORDER BY id DESC LIMIT 1 OFFSET 2000)');
    }

    public function liste(int $anzahl = 200, string $wer = ''): array {
        $q = $this->db->prepare('SELECT * FROM protokoll' . ($wer !== '' ? ' WHERE wer=?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(2000, $anzahl)));
        $q->execute($wer !== '' ? [$wer] : []);
        return $q->fetchAll();
    }
}
