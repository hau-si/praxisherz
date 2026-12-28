<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Zuordnungsdatei für „Zahlen aus T2med“ (docs/LIZENZ.md): Der Herausgeber lädt sie in der Verwaltung hoch, Praxisserver mit Freischaltung oder gültiger Lizenz holen sie ab.
 * Der Inhalt liegt nur in der Datenbank unter daten/ (nie öffentlich erreichbar, nie im Repository) und steht in keiner Meldung und keinem Protokoll.
 *
 * Jede hochgeladene Datei bekommt eine Nummer, die nie wieder vergeben wird. Praxisserver und Agent merken daran, ob sie eine ältere bekommen.
 * Höchstens eine Datei gilt. Ausgeliefert wird sie unverändert, mit dem Schlüssel des Lizenzservers unterschrieben (über Zweck, Nummer, Fassung und Inhalt).
 */
final class Zuordnung {
    public const FORMAT = 'praxisherz-zuordnung-1';
    public const FORMAT_STAND = 'praxisherz-zuordnung-stand-1';
    public const ZWECK = 't2med-zahlen';
    public const MAX = 262144;                  // wie zuordnungMax im Agent
    public const NOTIZ_MAX = 120;
    private \PDO $db;

    public function __construct(string $datei, private string $signierschluessel) {
        $this->db = Lizenzen::verbindung($datei);
        $this->db->exec("CREATE TABLE IF NOT EXISTS zuordnungen (nummer INTEGER PRIMARY KEY AUTOINCREMENT, fassung TEXT NOT NULL, pruef TEXT NOT NULL UNIQUE, groesse INTEGER NOT NULL,
            notiz TEXT NOT NULL DEFAULT '', hochgeladen INTEGER NOT NULL, gilt INTEGER NOT NULL DEFAULT 0, gilt_seit INTEGER NOT NULL DEFAULT 0, inhalt BLOB NOT NULL)");
        $this->db->exec('CREATE UNIQUE INDEX IF NOT EXISTS zuordnungen_gilt ON zuordnungen (gilt) WHERE gilt=1');
    }

    /** Datei prüfen und ihre Fassung (JJJJ-MM-TT) liefern. Meldungen nennen nie etwas aus der Datei. @throws Fehler */
    public static function pruefen(string $roh): string {
        if ($roh === '') throw new Fehler('Die Datei ist leer.');
        if (strlen($roh) > self::MAX) throw new Fehler('Die Datei ist zu groß. Erlaubt sind 256 KB. Ist es wirklich die Zuordnungsdatei?');
        try {
            $d = json_decode($roh, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new Fehler('Das ist keine Zuordnungsdatei: Der Inhalt ist kein gültiges JSON.');
        }
        if (!$d instanceof \stdClass || ($d->art ?? null) !== 'praxisherz-sicherung-zuordnung') throw new Fehler('Das ist keine Zuordnungsdatei für „Zahlen aus T2med“.');
        if (($d->format ?? null) !== 1) throw new Fehler('Dieses Format der Zuordnungsdatei kennt der Lizenzserver noch nicht. Bitte zuerst den Lizenzserver aktualisieren.');
        try {
            Schema::pruefen(__DIR__ . '/zuordnung.schema.json', $d);
        } catch (\InvalidArgumentException $e) {
            throw new Fehler('Die Zuordnungsdatei ist unvollständig oder fehlerhaft. ' . $e->getMessage());
        }
        [$j, $m, $t] = array_map(intval(...), explode('-', (string)$d->fassung));
        if (!checkdate($m, $t, $j)) throw new Fehler('Die Fassung in der Datei ist kein gültiges Datum.');
        // Eine Fassung aus der Zukunft (Tippfehler im Jahr) ließe später keine richtige mehr zu, weil nur neuere angenommen werden.
        if ((string)$d->fassung > date('Y-m-d', time() + 86400)) throw new Fehler('Die Fassung in der Datei liegt in der Zukunft. Bitte das Datum in der Datei prüfen.');
        return (string)$d->fassung;
    }

    /** Angaben unter „sicherung“, die nur zu einem Server passen; jede Praxis trägt sie sonst selbst in Praxisherz ein. */
    private const JE_PRAXIS = ['ordner' => 'Ordner der Sicherungen', 'werkzeug' => 'Leseprogramm', 'zeiten' => 'Uhrzeiten'];

    /** Welche Angaben einer einzelnen Praxis stehen in der Datei? Nur die Wörter, nie der Inhalt. @return list<string> */
    public static function jePraxis(string $roh): array {
        self::pruefen($roh);
        return array_values(array_intersect_key(self::JE_PRAXIS, (array)json_decode($roh, false, 32)->sicherung));
    }

    /** Dieselbe Datei ohne diese Angaben, damit sie für alle passt */
    public static function ohneJePraxis(string $roh): string {
        if (!self::jePraxis($roh)) return $roh;
        $d = json_decode($roh, false, 32);
        foreach (array_keys(self::JE_PRAXIS) as $f) unset($d->sicherung->$f);
        return json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n";
    }

    /** Neue Datei ablegen; sie gilt sofort. @return array{nummer: int, fassung: string} @throws Fehler */
    public function hochladen(string $roh, string $notiz): array {
        $fassung = self::pruefen($roh);
        $notiz = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $notiz) ?? ''), 0, self::NOTIZ_MAX);
        $pruef = hash('sha256', $roh);
        return $this->umschalten(function () use ($roh, $fassung, $notiz, $pruef): array {
            $q = $this->db->prepare('SELECT nummer, gilt FROM zuordnungen WHERE pruef=?');
            $q->execute([$pruef]);
            if ($da = $q->fetch()) throw new Fehler('Diese Datei ist schon da (Nr. ' . $da['nummer'] . ').' . ($da['gilt'] ? ' Sie gilt bereits.' : ' Bitte dort auf „Wieder gelten lassen“ klicken.'));
            $neueste = (string)($this->db->query('SELECT MAX(fassung) AS f FROM zuordnungen')->fetch()['f'] ?? '');
            if ($fassung < $neueste) throw new Fehler('Die Datei ist älter als eine schon hochgeladene (Fassung ' . self::tag($neueste) . '). Nichts geändert.');
            $this->db->exec('UPDATE zuordnungen SET gilt=0 WHERE gilt=1');
            $s = $this->db->prepare('INSERT INTO zuordnungen (fassung, pruef, groesse, notiz, hochgeladen, gilt, gilt_seit, inhalt) VALUES (?,?,?,?,?,1,?,?)');
            foreach ([$fassung, $pruef, strlen($roh), $notiz, time(), time()] as $i => $w) $s->bindValue($i + 1, $w);
            $s->bindValue(7, $roh, \PDO::PARAM_LOB);
            $s->execute();
            return ['nummer' => (int)$this->db->lastInsertId(), 'fassung' => $fassung];
        });
    }

    /** Eine frühere Datei wieder gelten lassen. Praxisserver übernehmen sie nur auf ausdrücklichen Klick, weil ihre Nummer kleiner ist. */
    public function gelten(int $nummer): void {
        $this->umschalten(function () use ($nummer): array {
            $q = $this->db->prepare('SELECT gilt FROM zuordnungen WHERE nummer=?');
            $q->execute([$nummer]);
            $da = $q->fetch();
            if (!$da) throw new Fehler('Diese Zuordnungsdatei gibt es nicht.');
            if ($da['gilt']) throw new Fehler('Diese Zuordnungsdatei gilt bereits.');
            $this->db->exec('UPDATE zuordnungen SET gilt=0 WHERE gilt=1');
            $this->db->prepare('UPDATE zuordnungen SET gilt=1, gilt_seit=? WHERE nummer=?')->execute([time(), $nummer]);
            return [];
        });
    }

    /** Zurückziehen: Es gilt keine Datei mehr. Schon eingespielte bleiben auf den T2med-Servern. */
    public function zurueckziehen(): void {
        if ($this->db->exec('UPDATE zuordnungen SET gilt=0 WHERE gilt=1') !== 1) throw new Fehler('Es gilt gerade keine Zuordnungsdatei.');
    }

    /** Alle Dateien ohne Inhalt, neueste zuerst. */
    public function liste(): array {
        return $this->db->query('SELECT nummer, fassung, pruef, groesse, notiz, hochgeladen, gilt, gilt_seit FROM zuordnungen ORDER BY nummer DESC')->fetchAll();
    }

    /** Welche Datei gilt, unterschrieben und ohne Inhalt. Nummer 0 = keine. */
    public function stand(string $server): array {
        $z = $this->db->query('SELECT nummer, fassung, pruef, notiz FROM zuordnungen WHERE gilt=1')->fetch() ?: ['nummer' => 0, 'fassung' => '', 'pruef' => '', 'notiz' => ''];
        return $this->unterschrieben(['format' => self::FORMAT_STAND, 'zweck' => self::ZWECK, 'server' => $server, 'zeit' => time(),
            'nummer' => (int)$z['nummer'], 'fassung' => $z['fassung'], 'pruef' => $z['pruef'], 'notiz' => $z['notiz']]);
    }

    /** Die geltende Datei als unterschriebenes Paket. @return array{nummer: int, antwort: array}|null */
    public function paket(): ?array {
        $z = $this->db->query('SELECT nummer, fassung, pruef, inhalt FROM zuordnungen WHERE gilt=1')->fetch();
        if (!$z) return null;
        return ['nummer' => (int)$z['nummer'], 'antwort' => $this->unterschrieben(['format' => self::FORMAT, 'zweck' => self::ZWECK, 'nummer' => (int)$z['nummer'],
            'fassung' => $z['fassung'], 'pruef' => $z['pruef'], 'inhalt' => base64_encode((string)$z['inhalt'])])];
    }

    public static function tag(string $fassung): string { return implode('.', array_reverse(explode('-', $fassung))); }

    private function unterschrieben(array $d): array {
        $daten = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return ['daten' => base64_encode($daten), 'signatur' => base64_encode(sodium_crypto_sign_detached($daten, $this->signierschluessel))];
    }

    /** Alles oder nichts: Ein Abruf sieht immer genau eine geltende Datei, nie einen Zwischenstand. */
    private function umschalten(\Closure $tun): array {
        $this->db->beginTransaction();
        try {
            $this->db->exec('UPDATE zuordnungen SET gilt=0 WHERE 0');     // gleich zum Schreiben sperren (wartet), sonst scheitert es nach dem Lesen, wenn gerade eine Praxis abruft
            $out = $tun();
            $this->db->commit();
            return $out;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
