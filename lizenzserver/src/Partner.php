<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Vertriebspartner (Verwaltung → Empfehlungen und Partner), z. B. Berater oder Praxisverbände. Jeder Partner hat einen eigenen Code und einen Link
 * zur Download-Seite (…/download?ref=<code>); gibt eine Praxis den Code beim Abschluss des Abos an, gehört sie zum Partner. Die Provision ist ein
 * Prozentsatz der bezahlten Nettobeträge dieser Praxen; ausgezahlt wird von Hand (Gutschrift), hier wird es je Monat abgehakt.
 * Getrennt davon: „Praxis wirbt Praxis“ mit den Codes der Praxen selbst (Abos.php).
 */
final class Partner {
    public const MUSTER = '/^[A-Z0-9]{4,16}$/D';
    private \PDO $db;

    public function __construct(string $datei) {
        $this->db = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=5000;');
        $this->db->exec('CREATE TABLE IF NOT EXISTS partner (id INTEGER PRIMARY KEY, name TEXT NOT NULL, code TEXT NOT NULL UNIQUE, prozent INTEGER NOT NULL, notiz TEXT NOT NULL DEFAULT \'\',
            aktiv INTEGER NOT NULL DEFAULT 1, erstellt INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS partner_auszahlung (partner INTEGER NOT NULL, monat TEXT NOT NULL, cent INTEGER NOT NULL, zeit INTEGER NOT NULL, PRIMARY KEY (partner, monat))');
    }

    public function liste(): array {
        return array_map(static fn(array $p): array => ['id' => (int)$p['id'], 'prozent' => (int)$p['prozent'], 'aktiv' => (int)$p['aktiv'], 'erstellt' => (int)$p['erstellt']] + $p,
            $this->db->query('SELECT * FROM partner ORDER BY aktiv DESC, name COLLATE NOCASE')->fetchAll());
    }

    public function eine(int $id): ?array {
        foreach ($this->liste() as $p) if ($p['id'] === $id) return $p;
        return null;
    }

    /** Partner zu einem Code (nur aktive). */
    public function zuCode(string $code): ?array {
        $q = $this->db->prepare('SELECT id FROM partner WHERE code=? AND aktiv=1');
        $q->execute([strtoupper(trim($code))]);
        $id = (int)($q->fetchColumn() ?: 0);
        return $id ? $this->eine($id) : null;
    }

    /** Neuer Partner. $code leer = selbst erzeugen. $belegt prüft, ob der Code schon als Empfehlungscode einer Praxis vergeben ist. */
    public function anlegen(string $name, string $code, int $prozent, string $notiz, callable $belegt): int {
        $name = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 120) throw new Fehler('Bitte einen Namen angeben (höchstens 120 Zeichen).');
        if ($prozent < 0 || $prozent > 50) throw new Fehler('Die Provision liegt zwischen 0 und 50 %.');
        $code = strtoupper(trim($code));
        if ($code === '') {
            for ($i = 0; $i < 8; $i++) $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            $code = 'P' . substr($code, 1);
        }
        if (!preg_match(self::MUSTER, $code)) throw new Fehler('Der Code besteht aus 4 bis 16 Großbuchstaben und Ziffern.');
        $q = $this->db->prepare('SELECT COUNT(*) FROM partner WHERE code=?');
        $q->execute([$code]);
        if ((int)$q->fetchColumn() > 0 || $belegt($code)) throw new Fehler('Diesen Code gibt es schon.');
        $this->db->prepare('INSERT INTO partner (name, code, prozent, notiz, erstellt) VALUES (?,?,?,?,?)')->execute([$name, $code, $prozent, mb_substr(trim($notiz), 0, 500), time()]);
        return (int)$this->db->lastInsertId();
    }

    public function aktiv(int $id, bool $aktiv): void { $this->db->prepare('UPDATE partner SET aktiv=? WHERE id=?')->execute([(int)$aktiv, $id]); }

    /**
     * Abrechnung je Monat aus den bezahlten Rechnungen ($zahlungen: Zeilen mit zeit, netto_cent), neueste zuerst:
     * [monat => 'JJJJ-MM', umsatz_cent, provision_cent, ausgezahlt (0 oder Zeitpunkt)].
     */
    public function abrechnung(int $id, array $zahlungen): array {
        $p = $this->eine($id) ?? throw new Fehler('Partner nicht gefunden.');
        $monate = [];
        foreach ($zahlungen as $z) {
            $m = (new \DateTimeImmutable('@' . (int)$z['zeit']))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m');
            $monate[$m] = ($monate[$m] ?? 0) + (int)$z['netto_cent'];
        }
        krsort($monate);
        $q = $this->db->prepare('SELECT monat, zeit FROM partner_auszahlung WHERE partner=?');
        $q->execute([$id]);
        $aus = array_column($q->fetchAll(), 'zeit', 'monat');
        $out = [];
        foreach ($monate as $m => $umsatz) $out[] = ['monat' => $m, 'umsatz_cent' => $umsatz, 'provision_cent' => intdiv($umsatz * $p['prozent'] + 50, 100), 'ausgezahlt' => (int)($aus[$m] ?? 0)];
        return $out;
    }

    /** Monat als ausgezahlt abhaken (nur vergangene Monate). */
    public function auszahlen(int $id, string $monat, int $cent): void {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $monat)) throw new Fehler('Monat ungültig.');
        if ($monat >= (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m')) throw new Fehler('Der laufende Monat ist noch nicht abgeschlossen.');
        $this->db->prepare('INSERT OR IGNORE INTO partner_auszahlung (partner, monat, cent, zeit) VALUES (?,?,?,?)')->execute([$id, $monat, $cent, time()]);
    }
}
