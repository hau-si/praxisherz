<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Tarife des Abonnements (Verwaltung → Tarife). Ein Tarif ist eine feste Preisangabe: Grundpreis im Monat (mit der ersten Arztstelle),
 * Preis je weiterer voller Stelle, Nachlass im Jahresabo. Ein gespeicherter Tarif wird nie geändert: „Neue Fassung“ legt einen neuen an und
 * löst den alten ab. Bestehende Abos behalten ihre Fassung, bis sie bewusst umgestellt werden (beim Zahlungsdienst sind Preise ebenfalls fest).
 * Neue Abos bekommen den Standardtarif, einzelne Lizenzen bei Bedarf einen anderen (z. B. Sonderpreis).
 *
 * Außerdem ein kleiner Speicher für Werte der Verwaltung (Kennungen beim Zahlungsdienst, letzter Anmeldecode), Tabelle `werte`.
 */
final class Tarife {
    private \PDO $db;

    public function __construct(string $datei) {
        $this->db = new \PDO('sqlite:' . $datei, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=5000;');
        $this->db->exec('CREATE TABLE IF NOT EXISTS tarife (id INTEGER PRIMARY KEY, name TEXT NOT NULL, grund_cent INTEGER NOT NULL, viertel_cent INTEGER NOT NULL, nachlass INTEGER NOT NULL,
            standard INTEGER NOT NULL DEFAULT 0, abgeloest INTEGER NOT NULL DEFAULT 0, vorgaenger INTEGER NOT NULL DEFAULT 0, erstellt INTEGER NOT NULL, stripe TEXT NOT NULL DEFAULT \'{}\')');
        $this->db->exec('CREATE TABLE IF NOT EXISTS werte (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL)');
        if ((int)$this->db->query('SELECT COUNT(*) FROM tarife')->fetchColumn() === 0) {
            $this->db->prepare('INSERT INTO tarife (name, grund_cent, viertel_cent, nachlass, standard, erstellt) VALUES (?,?,?,?,1,?)')
                ->execute(['Standard', Preis::GRUND_CENT, Preis::VIERTEL_CENT, Preis::JAHR_NACHLASS_PROZENT, time()]);
        }
    }

    private static function zeile(array $t): array {
        foreach (['id', 'grund_cent', 'viertel_cent', 'nachlass', 'standard', 'abgeloest', 'vorgaenger', 'erstellt'] as $k) $t[$k] = (int)$t[$k];
        $t['stripe'] = json_decode((string)$t['stripe'], true) ?: [];
        return $t;
    }

    /** Alle Tarife, Standard zuerst, dann angebotene, dann abgelöste (neueste zuerst). */
    public function liste(): array {
        return array_map(self::zeile(...), $this->db->query('SELECT * FROM tarife ORDER BY standard DESC, abgeloest ASC, id DESC')->fetchAll());
    }

    public function eine(int $id): ?array {
        $q = $this->db->prepare('SELECT * FROM tarife WHERE id=?');
        $q->execute([$id]);
        $t = $q->fetch();
        return $t ? self::zeile($t) : null;
    }

    public function standard(): array { return self::zeile($this->db->query('SELECT * FROM tarife WHERE standard=1 ORDER BY id DESC LIMIT 1')->fetch()); }

    /** Tarif zu einer Nummer; unbekannt oder 0 = Standardtarif. */
    public function fuer(int $id): array { return ($id > 0 ? $this->eine($id) : null) ?? $this->standard(); }

    /** Euro-Angabe aus dem Formular („39“, „39,00“, „19.5“) in Cent. */
    public static function cent(string $eingabe): int {
        $e = str_replace([' ', '€'], '', trim($eingabe));
        if (!preg_match('/^(\d{1,5})(?:[.,](\d{1,2}))?$/D', $e, $m)) throw new Fehler('Bitte einen Betrag wie 39,00 angeben.');
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
    }

    /** Angaben prüfen; $stelleCent = Preis je weiterer voller Stelle (muss durch 4 teilbar sein, weil in Viertelstellen abgerechnet wird). */
    private static function pruefen(string $name, int $grundCent, int $stelleCent, int $nachlass): array {
        $name = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 60) throw new Fehler('Bitte einen Namen für den Tarif angeben (höchstens 60 Zeichen).');
        if ($grundCent < 0 || $grundCent > 1000000 || $stelleCent < 0 || $stelleCent > 1000000) throw new Fehler('Preise zwischen 0 und 10.000 € angeben.');
        if ($stelleCent % 4 !== 0) throw new Fehler('Der Preis je weiterer Stelle muss sich in Viertel teilen lassen (z. B. 19,00 € oder 19,04 €, nicht 19,01 €).');
        if ($nachlass < 0 || $nachlass > 50) throw new Fehler('Der Nachlass im Jahresabo liegt zwischen 0 und 50 %.');
        return [$name, $grundCent, intdiv($stelleCent, 4), $nachlass];
    }

    /** Neuen Tarif anlegen (nicht Standard). Liefert seine Nummer. */
    public function anlegen(string $name, int $grundCent, int $stelleCent, int $nachlass, int $vorgaenger = 0): int {
        [$name, $grund, $viertel, $nachlass] = self::pruefen($name, $grundCent, $stelleCent, $nachlass);
        $this->db->prepare('INSERT INTO tarife (name, grund_cent, viertel_cent, nachlass, vorgaenger, erstellt) VALUES (?,?,?,?,?,?)')->execute([$name, $grund, $viertel, $nachlass, $vorgaenger, time()]);
        return (int)$this->db->lastInsertId();
    }

    /** Neue Fassung eines Tarifs: neuer Eintrag, der alte gilt als abgelöst (bestehende Abos bleiben darauf). War der alte Standard, wird es der neue. */
    public function neueFassung(int $id, string $name, int $grundCent, int $stelleCent, int $nachlass): int {
        $alt = $this->eine($id) ?? throw new Fehler('Tarif nicht gefunden.');
        if ($alt['abgeloest']) throw new Fehler('Dieser Tarif ist schon abgelöst. Bitte die neueste Fassung bearbeiten.');
        $this->db->beginTransaction();
        try {
            $neu = $this->anlegen($name, $grundCent, $stelleCent, $nachlass, $id);
            $this->db->prepare('UPDATE tarife SET abgeloest=1, standard=0 WHERE id=?')->execute([$id]);
            if ($alt['standard']) $this->db->prepare('UPDATE tarife SET standard=1 WHERE id=?')->execute([$neu]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $neu;
    }

    public function standardSetzen(int $id): void {
        $t = $this->eine($id) ?? throw new Fehler('Tarif nicht gefunden.');
        if ($t['abgeloest']) throw new Fehler('Ein abgelöster Tarif kann nicht Standard werden.');
        $this->db->exec('UPDATE tarife SET standard=0');
        $this->db->prepare('UPDATE tarife SET standard=1 WHERE id=?')->execute([$id]);
    }

    /** Neueste Fassung, die aus einem Tarif hervorgegangen ist (der Tarif selbst, wenn er nicht abgelöst ist). */
    public function neueste(int $id): int {
        for ($i = 0; $i < 100; $i++) {
            $q = $this->db->prepare('SELECT id FROM tarife WHERE vorgaenger=? ORDER BY id DESC LIMIT 1');
            $q->execute([$id]);
            $n = (int)($q->fetchColumn() ?: 0);
            if ($n === 0) return $id;
            $id = $n;
        }
        return $id;
    }

    /** Text wie „39,00 € im Monat, je weitere Stelle 19,00 €, Jahresabo −15 %“. */
    public static function text(array $t): string {
        return Preis::euro($t['grund_cent']) . ' im Monat, je weitere Stelle ' . Preis::euro($t['viertel_cent'] * 4) . ($t['nachlass'] > 0 ? ', Jahresabo −' . $t['nachlass'] . ' %' : ', Jahresabo ohne Nachlass');
    }

    /** Kennungen der Preise beim Zahlungsdienst je Modus (test/live). */
    public function stripePreise(int $id, string $modus): array { return (array)(($this->eine($id)['stripe'] ?? [])[$modus] ?? []); }

    public function stripePreiseSetzen(int $id, string $modus, array $preise): void {
        $t = $this->eine($id) ?? throw new Fehler('Tarif nicht gefunden.');
        $t['stripe'][$modus] = $preise;
        $this->db->prepare('UPDATE tarife SET stripe=? WHERE id=?')->execute([json_encode($t['stripe']), $id]);
    }

    public function wert(string $schluessel): string {
        $q = $this->db->prepare('SELECT wert FROM werte WHERE schluessel=?');
        $q->execute([$schluessel]);
        return (string)($q->fetchColumn() ?: '');
    }

    public function wertSetzen(string $schluessel, string $wert): void {
        $this->db->prepare('INSERT INTO werte (schluessel, wert) VALUES (?,?) ON CONFLICT(schluessel) DO UPDATE SET wert=excluded.wert')->execute([$schluessel, $wert]);
    }
}
