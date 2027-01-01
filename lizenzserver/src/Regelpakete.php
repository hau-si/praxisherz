<?php
declare(strict_types=1);
namespace Praxisherz\Lizenzserver;

/**
 * Regelpakete für das Modul Auswertung (docs/REGELPAKETE.md, Format 2): Der Herausgeber lädt sie in der Verwaltung hoch, freigeschaltete Praxen holen sie als ein Bündel.
 *
 * Je Reihe und Quartal gibt es nur die neueste Fassung. Jede Datei wird unverändert verteilt und trägt eine eigene Unterschrift über ihren rohen Inhalt; genau die prüft das Modul noch einmal selbst.
 * Hier wird nur der Kopf geprüft und dass es reine Daten sind. Die Regeln selbst prüft das Modul in jeder Praxis; besteht eine Datei dort nicht, gilt das mitgelieferte Paket weiter.
 *
 * Dazu Zusatzinhalte für das Modul Fragebogen (Scores und Musterbögen): Sie liegen in derselben Tabelle unter fragebogen/…, kommen nur mit der Sammeldatei (scripts/zusatz-buendeln) und stehen im Bündel im Feld „zusatz“.
 * Sie haben keine eigene Fassung; gezählt wird hier, je geändertem Inhalt eins weiter.
 */
final class Regelpakete {
    public const FORMAT = 'praxisherz-regelpakete-1';
    public const FORMAT_STAND = 'praxisherz-regelpakete-stand-1';
    public const ZWECK = 'regelpakete';
    public const MAX = 524288;              // je Datei
    public const MAX_ALLE = 8388608;        // was eine Praxis auf einmal bekommt: gemeinsame Dateien und ein Bundesland
    public const MAX_ZAHL = 200;            // ebenso; gleich mit MAX_ALLE und MAX_ANZAHL in regelpakete.py
    public const MAX_VORRAT = 67108864;     // alle verteilten zusammen
    public const SAMMLUNG = 'praxisherz-zusatz-sammlung-1';
    public const SAMMLUNG_MAX = 8388608;
    /** Je Ort (fragebogen/<art>/<name>, basis/ziffern/<gültig ab>): Format und alle erlaubten Namen auf oberster Ebene, gleich mit regelpakete.py (Test) */
    public const ZUSATZ = ['fragebogen/scores' => ['praxisherz-score', ['format', 'version', 'hinweis', 'scores']], 'fragebogen/muster' => ['praxisherz-fragebogen', ['format', 'version', 'titel', 'kurz', 'daten']],
        'basis/ziffern' => ['praxisherz-ziffern', ['format', 'version', 'gueltig_ab', 'geprueft', 'stand', 'quellen', 'nie', 'zonen', 'regeln']]];
    /** Diese Namen gibt es nur in anderen unterschriebenen Antworten des Lizenzservers. Eine Datei damit wird nie unterschrieben. */
    private const FREMD = ['zweck', 'inhalt', 'daten', 'signatur', 'server', 'nonce', 'nummer', 'status', 'pruef'];
    private \PDO $db;

    public function __construct(string $datei, private string $signierschluessel) {
        $this->db = Lizenzen::verbindung($datei);
        // Nicht mehr verteilte bleiben ohne Inhalt stehen: Ihre Fassung wird nie wieder mit anderem Inhalt vergeben
        $this->db->exec('CREATE TABLE IF NOT EXISTS regelpakete (pfad TEXT PRIMARY KEY, fassung INTEGER NOT NULL, modul_ab TEXT NOT NULL, name TEXT NOT NULL, pruef TEXT NOT NULL, groesse INTEGER NOT NULL,
            signatur TEXT NOT NULL, hochgeladen INTEGER NOT NULL, verteilt INTEGER NOT NULL DEFAULT 1, inhalt BLOB NOT NULL)');
        $this->db->exec('CREATE TABLE IF NOT EXISTS regelpakete_nummer (eins INTEGER PRIMARY KEY CHECK (eins=1), nr INTEGER NOT NULL)');
    }

    /** Eine Datei prüfen. Der Ort wird aus dem Kopf gebildet, nie aus dem Dateinamen. @return array{pfad:string,fassung:int,modul_ab:string,name:string} @throws Fehler */
    public static function pruefen(string $roh): array {
        $d = self::daten($roh);
        if (in_array($d['format'] ?? null, array_column(self::ZUSATZ, 0), true)) throw new Fehler('Scores und Musterbögen gehen nur mit der Sammeldatei (scripts/zusatz-buendeln).');
        if (($d['format'] ?? null) !== 2) throw new Fehler('Das ist kein Regelpaket (Format 2).');
        foreach (array_keys($d) as $k) if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $k) || in_array($k, self::FREMD, true)) throw new Fehler('Das ist kein Regelpaket: Ein Abschnitt hat einen unbekannten Namen.');
        $text = static fn(string $k, string $muster): bool => is_string($d[$k] ?? null) && preg_match($muster, $d[$k]) === 1;
        $art = $d['art'] ?? '';
        if (!in_array($art, ['bund', 'kv', 'hzv', 'kranz'], true)) throw new Fehler('„art“ stimmt nicht.');
        $teile = [$art];
        if ($art === 'bund' ? isset($d['land']) : !$text('land', '/^[A-Z]{2}(-[A-Z]{2})?$/D')) throw new Fehler('„land“ stimmt nicht.');
        if ($art !== 'bund') $teile[] = $d['land'];
        $vertrag = in_array($art, ['hzv', 'kranz'], true);
        if ($vertrag ? !$text('vertrag', '/^[A-Z0-9][A-Z0-9_]{2,40}$/D') : isset($d['vertrag'])) throw new Fehler('„vertrag“ stimmt nicht.');
        if ($vertrag) $teile[] = $d['vertrag'];
        $fach = $d['fach'] ?? null;
        if ($art === 'kranz' ? $fach !== null : !is_array($fach) || !array_is_list($fach) || $fach === [] || array_filter($fach, static fn(mixed $x): bool => !is_string($x) || preg_match('/^[a-z]{3,30}$/D', $x) !== 1)) throw new Fehler('„fach“ stimmt nicht.');
        if ($art !== 'kranz') $teile[] = $fach[0];
        if (!$text('von', '/^20\d\d-[1-4]$/D') || !$text('geprueft_bis', '/^20\d\d-[1-4]$/D') || $d['von'] > $d['geprueft_bis']) throw new Fehler('„von“ oder „geprueft_bis“ ist kein Quartal.');
        if (!is_int($d['fassung'] ?? null) || $d['fassung'] < 1 || $d['fassung'] > 1000000) throw new Fehler('„fassung“ fehlt.');
        if (!$text('modul_ab', '/^\d{1,4}\.\d{1,4}\.\d{1,4}(-beta\.\d{1,5})?$/D')) throw new Fehler('„modul_ab“ fehlt oder ist keine Version.');
        if (!$text('name', '/^[^\p{C}]{1,200}$/uD') || trim($d['name']) === '') throw new Fehler('„name“ fehlt.');
        return ['pfad' => implode('/', [...$teile, $d['von']]), 'fassung' => $d['fassung'], 'modul_ab' => $d['modul_ab'], 'name' => trim($d['name'])];
    }

    /** @return array<mixed> Größe, JSON und nur Text und Zahlen, auch in den Namen @throws Fehler */
    private static function daten(string $roh): array {
        if ($roh === '') throw new Fehler('Die Datei ist leer.');
        if (strlen($roh) > self::MAX) throw new Fehler('Die Datei ist zu groß. Erlaubt sind 512 KB.');
        try {
            $d = json_decode($roh, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new Fehler('Der Inhalt ist kein gültiges JSON.');
        }
        $nur = static function (mixed $w) use (&$nur): void {
            if (is_array($w)) foreach ($w as $k => $x) { $nur($k); $nur($x); }
            elseif (is_string($w) && preg_match('/<\?|<\/?script|[\x00-\x08\x0b\x0c\x0e-\x1f]/i', $w)) throw new Fehler('Die Datei darf nur Text und Zahlen enthalten, keinen Programmcode.');
        };
        $nur($d);
        return is_array($d) ? $d : [];
    }

    /** Ein Score, Musterbogen oder Ziffern für Hausbesuche für diesen Ort. Den Inhalt prüft, wer ihn in der Praxis liest, noch einmal. @return array{pfad:string,fassung:int,modul_ab:string,name:string} @throws Fehler */
    public static function pruefenZusatz(string $ort, string $roh): array {
        if (preg_match('#^(fragebogen/(?:scores|muster)|basis/ziffern)/([a-z0-9-]{1,60})$#D', $ort, $m) !== 1) throw new Fehler('Diesen Ort gibt es nicht.');
        [$format, $namen] = self::ZUSATZ[$m[1]];
        $d = self::daten($roh);
        if (($d['format'] ?? null) !== $format || !is_int($d['version'] ?? null) || array_diff(array_map(strval(...), array_keys($d)), $namen)) throw new Fehler('Das ist keine Datei im Format ' . $format . '.');
        $s = $d['scores'] ?? null;
        $ziffern = $m[1] === 'basis/ziffern';
        $gut = $ziffern ? ($d['gueltig_ab'] ?? null) === $m[2] && is_array($d['quellen'] ?? null) && is_array($d['regeln'] ?? null) && array_is_list($d['regeln']) && $d['regeln'] !== []
                && !array_filter(['nie', 'zonen'], static fn(string $k): bool => isset($d[$k]) && (!is_array($d[$k]) || $d[$k] !== [] && array_is_list($d[$k])))
            : ($m[1] === 'fragebogen/muster' ? is_array($d['daten'] ?? null) && ($d['daten'] === [] || !array_is_list($d['daten']))
            : is_array($s) && array_is_list($s) && $s !== [] && !array_filter($s, static fn(mixed $x): bool => !is_array($x) || !is_string($x['titel'] ?? null)));
        $name = $ziffern ? 'Hausbesuche, Ziffern der KV und der Hausarztverträge ab ' . $m[2] : ($m[1] === 'fragebogen/muster' ? $d['titel'] ?? '' : $s[0]['titel'] ?? '');
        if (!$gut || !is_string($name) || preg_match('/^[^\p{C}]{1,200}$/uD', $name) !== 1 || trim($name) === '') throw new Fehler('Der Aufbau stimmt nicht.');
        return ['pfad' => $ort, 'fassung' => 0, 'modul_ab' => '0.0.0', 'name' => trim($name)];
    }

    /** Sammeldatei auspacken: {format, dateien: [{ort, inhalt}]}, Ort „pakete/<pfad>“, „fragebogen/…“ oder „basis/…“, ohne .json. null = keine Sammeldatei. @return list<array>|null @throws Fehler */
    private static function auspacken(string $roh): ?array {
        if (!str_contains($roh, '"' . self::SAMMLUNG . '"')) return null;
        if (strlen($roh) > self::SAMMLUNG_MAX) throw new Fehler('Die Sammeldatei ist zu groß. Erlaubt sind 8 MB.');
        $d = json_decode($roh, true, 8);
        if (!is_array($d) || ($d['format'] ?? null) !== self::SAMMLUNG) return null;
        if (array_diff(array_keys($d), ['format', 'dateien']) || !is_array($d['dateien'] ?? null) || !array_is_list($d['dateien']) || $d['dateien'] === []) throw new Fehler('Der Aufbau der Sammeldatei stimmt nicht.');
        $aus = [];
        foreach ($d['dateien'] as $x) {
            if (!is_array($x) || !is_string($x['ort'] ?? null) || !is_string($x['inhalt'] ?? null)) throw new Fehler('Der Aufbau der Sammeldatei stimmt nicht.');
            try {
                if (str_starts_with($x['ort'], 'pakete/')) {
                    $k = self::pruefen($x['inhalt']);
                    if ('pakete/' . $k['pfad'] !== $x['ort']) throw new Fehler('Der Ort passt nicht zum Inhalt.');
                } else $k = self::pruefenZusatz($x['ort'], $x['inhalt']);
            } catch (Fehler $e) {
                throw new Fehler(mb_substr(mb_scrub($x['ort']), 0, 120) . ': ' . $e->getMessage());
            }
            $aus[] = $k + ['roh' => $x['inhalt']];
        }
        return $aus;
    }

    /**
     * Dateien ablegen, alle oder keine. Aus einer Sammeldatei bleibt liegen, was schon genau so verteilt wird; liefert dann nur das Neue. @param array<string,string> $dateien Dateiname (nur für Meldungen) → Inhalt
     * @return list<array{pfad:string,fassung:int}> @throws Fehler
     */
    public function hochladen(array $dateien): array {
        if (!$dateien) throw new Fehler('Bitte mindestens eine Datei auswählen.');
        $neu = [];
        $sammlung = false;
        foreach ($dateien as $datei => $roh) {
            try {
                $alle = self::auspacken($roh);
                $sammlung = $sammlung || $alle !== null;
                if ($sammlung && count($dateien) > 1) throw new Fehler('Eine Sammeldatei bitte allein hochladen.');
                foreach ($alle ?? [self::pruefen($roh) + ['roh' => $roh]] as $k) {
                    if (isset($neu[$k['pfad']])) throw new Fehler('Diese Reihe und dieses Quartal kommen zweimal vor (' . $k['pfad'] . ').');
                    $neu[$k['pfad']] = $k;
                }
            } catch (Fehler $e) {
                throw new Fehler('„' . mb_substr((string)$datei, 0, 80) . '“: ' . $e->getMessage() . ' Nichts wurde übernommen.');
            }
        }
        $this->db->beginTransaction();
        try {
            $this->weiter();        // schreibt zuerst, damit nichts dazwischenkommt
            foreach ($neu as $pfad => $k) {
                $q = $this->db->prepare('SELECT fassung, pruef, verteilt FROM regelpakete WHERE pfad=?');
                $q->execute([$pfad]);
                $da = $q->fetchAll()[0] ?? null;
                $pruef = hash('sha256', $k['roh']);
                if ($sammlung && $da && $da['verteilt'] && $da['pruef'] === $pruef) {
                    unset($neu[$pfad]);
                    continue;
                }
                if (self::istZusatz($pfad)) $neu[$pfad]['fassung'] = $k['fassung'] = $da ? (int)$da['fassung'] + ($da['pruef'] === $pruef ? 0 : 1) : 1;
                $wieder = $da && !$da['verteilt'] && (int)$da['fassung'] === $k['fassung'] && $da['pruef'] === $pruef;
                if ($da && !$wieder && $k['fassung'] <= (int)$da['fassung']) throw new Fehler($pfad . ': Fassung ' . (int)$da['fassung'] . ' war schon da. Eine Änderung braucht eine höhere Fassung. Nichts wurde übernommen.');
                $s = $this->db->prepare('INSERT OR REPLACE INTO regelpakete (pfad, fassung, modul_ab, name, pruef, groesse, signatur, hochgeladen, verteilt, inhalt) VALUES (?,?,?,?,?,?,?,?,1,?)');
                foreach ([$pfad, $k['fassung'], $k['modul_ab'], $k['name'], $pruef, strlen($k['roh']), base64_encode(sodium_crypto_sign_detached($k['roh'], $this->signierschluessel)), time()] as $i => $w) $s->bindValue($i + 1, $w);
                $s->bindValue(9, $k['roh'], \PDO::PARAM_LOB);
                $s->execute();
            }
            if (!$neu) {        // nichts geändert, also auch keine neue Nummer
                $this->db->rollBack();
                return [];
            }
            [$gemeinsam, $laender] = $this->jeLand();
            foreach ($laender ?: ['' => [0, 0, '']] as $land => $x) if ($gemeinsam[0] + $x[0] > self::MAX_ZAHL || $gemeinsam[1] + $x[1] > self::MAX_ALLE) throw new Fehler(($land === '' ? 'Zusammen' : 'Für ' . $land) . ' sind es zu viele Dateien (höchstens ' . self::MAX_ZAHL . ' Dateien und 8 MB je Bundesland, mit den gemeinsamen). Bitte zuerst alte nicht mehr verteilen. Nichts wurde übernommen.');
            if ($gemeinsam[1] + array_sum(array_column($laender, 1)) > self::MAX_VORRAT) throw new Fehler('Alle Dateien zusammen sind größer als 64 MB. Bitte zuerst alte nicht mehr verteilen. Nichts wurde übernommen.');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return array_map(static fn(array $k): array => ['pfad' => $k['pfad'], 'fassung' => $k['fassung']], array_values($neu));
    }

    /** Nicht mehr verteilen. In den Praxen wird nichts entfernt. */
    public function entfernen(string $pfad): void {
        $this->db->beginTransaction();
        try {
            $this->weiter();
            $q = $this->db->prepare("UPDATE regelpakete SET verteilt=0, groesse=0, inhalt='' WHERE pfad=? AND verteilt=1");
            $q->execute([$pfad]);
            if ($q->rowCount() !== 1) throw new Fehler('Diese Datei wird nicht verteilt.');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private static function istZusatz(string $pfad): bool { return str_starts_with($pfad, 'fragebogen/') || str_starts_with($pfad, 'basis/'); }

    /** Alle verteilten, ohne Inhalt */
    public function liste(): array { return $this->db->query('SELECT pfad, fassung, modul_ab, name, pruef, groesse, hochgeladen FROM regelpakete WHERE verteilt=1 ORDER BY pfad')->fetchAll(); }

    /** Was es gibt, unterschrieben und ohne Inhalt. Nummer 0 = keine. */
    public function stand(string $server): array {
        [$nr, $n] = $this->nummer();
        return $this->unterschrieben(['format' => self::FORMAT_STAND, 'zweck' => self::ZWECK, 'server' => $server, 'zeit' => time(), 'nummer' => $nr, 'anzahl' => $n]);
    }

    /** Bundesland aus dem Ort; NW-NO gehört zu NW, '' = für alle */
    private static function land(string $pfad): string { return preg_match('~^(?:kv|hzv|kranz)/([A-Z]{2})[-/]~', $pfad, $m) === 1 ? $m[1] : ''; }

    /** Zahl, Größe und kleinste nötige Version der Auswertung: gemeinsame Dateien und je Bundesland, die Länder in der Reihenfolge ihrer Version. @return array{0:array{0:int,1:int,2:string}, 1:array<string,array{0:int,1:int,2:string}>} */
    private function jeLand(): array {
        $aus = ['' => [0, 0, '']];
        foreach ($this->db->query('SELECT pfad, groesse, modul_ab FROM regelpakete WHERE verteilt=1 ORDER BY pfad')->fetchAll() as $p) {
            [$n, $g, $ab] = $aus[$l = self::land($p['pfad'])] ?? [0, 0, ''];
            $aus[$l] = [$n + 1, $g + (int)$p['groesse'], $ab === '' || version_compare($p['modul_ab'], $ab, '<') ? $p['modul_ab'] : $ab];
        }
        $gemeinsam = $aus[''];
        unset($aus['']);
        uasort($aus, static fn(array $a, array $b): int => version_compare($a[2], $b[2]));
        return [$gemeinsam, $aus];
    }

    /**
     * Die Dateien für ein Bundesland und die gemeinsamen als unterschriebenes Bündel. Ohne Land (ältere Basis, kein Bundesland eingetragen) alle, solange sie in ein Bündel passen;
     * sonst bleiben ganze Länder draußen, zuerst die mit den höchsten Ansprüchen an die Auswertung: Die könnte eine ältere Praxis ohnehin nicht lesen.
     * @return array{nummer:int, antwort:array}|null
     */
    public function paket(string $land = ''): ?array {
        $this->db->beginTransaction();      // Nummer und Dateien aus demselben Augenblick
        try {
            [$nr] = $this->nummer();
            [[$n, $g], $laender] = $this->jeLand();
            $mit = ['' => true];
            foreach ($laender as $l => $x) if ($land !== '' ? $l === $land : $n + $x[0] <= self::MAX_ZAHL && $g + $x[1] <= self::MAX_ALLE) { $mit[$l] = true; $n += $x[0]; $g += $x[1]; }
            $pakete = [];
            $q = $this->db->prepare('SELECT pfad, fassung, modul_ab, pruef, signatur, inhalt FROM regelpakete WHERE pfad=?');
            foreach ($this->db->query('SELECT pfad FROM regelpakete WHERE verteilt=1 ORDER BY pfad')->fetchAll(\PDO::FETCH_COLUMN) as $pfad) if (isset($mit[self::land($pfad)])) { $q->execute([$pfad]); $pakete[] = $q->fetchAll()[0]; }
        } finally {
            $this->db->rollBack();
        }
        if ($nr === 0) return null;
        $je = ['pakete' => [], 'zusatz' => []];
        foreach ($pakete as $p) $je[self::istZusatz($p['pfad']) ? 'zusatz' : 'pakete'][] = ['pfad' => $p['pfad'], 'fassung' => (int)$p['fassung'], 'modul_ab' => $p['modul_ab'], 'pruef' => $p['pruef'], 'signatur' => $p['signatur'], 'inhalt' => base64_encode((string)$p['inhalt'])];
        return ['nummer' => $nr, 'antwort' => $this->unterschrieben(['format' => self::FORMAT, 'zweck' => self::ZWECK, 'nummer' => $nr] + $je)];
    }

    /** @return array{0:int,1:int} Nummer (0 = es gibt keine) und Zahl der Dateien */
    private function nummer(): array {
        $n = (int)$this->db->query('SELECT COUNT(*) FROM regelpakete WHERE verteilt=1')->fetchColumn();
        return [$n === 0 ? 0 : (int)$this->db->query('SELECT COALESCE(MAX(nr),0) FROM regelpakete_nummer')->fetchColumn(), $n];
    }

    /** Die Nummer steigt bei jeder Änderung und geht nie zurück. */
    private function weiter(): void { $this->db->exec('INSERT INTO regelpakete_nummer (eins, nr) VALUES (1, 1) ON CONFLICT (eins) DO UPDATE SET nr=nr+1'); }

    private function unterschrieben(array $d): array {
        $daten = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return ['daten' => base64_encode($daten), 'signatur' => base64_encode(sodium_crypto_sign_detached($daten, $this->signierschluessel))];
    }
}
