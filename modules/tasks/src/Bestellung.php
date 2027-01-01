<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Bestellliste der Praxis (Wahl des Nutzers 01.12.2026: Kacheln zum Melden, Bestellliste je Lieferant als Blatt).
 * Alle mit Zugang melden, was leer wird (Standardmenge, nochmal = mehr, eigene Menge möglich); wer das Recht „bestellen“ hat, pflegt
 * Lieferanten und Artikel, erstellt die Bestellliste je Lieferant und hakt sie als bestellt ab. Keine Patientendaten.
 */
final class Bestellung {
    public const MAX_MENGE = 9999;
    public const MAX_ARTIKEL = 1000;
    /** Bestelltes bleibt so lange im Reiter „Bestellt“ und wird danach gelöscht. */
    /** Wurde ein Artikel in so vielen Tagen bestellt, fragt das Melden nach (vermutlich noch unterwegs; Schutz gegen Doppelbestellung). */
    public const UNTERWEGS_TAGE = 14;
    public const LISTE_MAX = 300;

    // ---- Lieferanten -----------------------------------------------------------------------------------------------

    /** @return list<array> aktive Lieferanten, nach Name */
    public static function lieferanten(): array {
        return Speicher::pdo()->query('SELECT * FROM lieferanten WHERE aktiv = 1 ORDER BY name COLLATE NOCASE, id')->fetchAll();
    }

    public static function lieferant(int $id): ?array {
        $st = Speicher::pdo()->prepare('SELECT * FROM lieferanten WHERE id = ? AND aktiv = 1');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Nur für Tests: Datei mit den festen Einträgen (sonst <Ordner der Verbindung „arbeitsplatz“>/verzeichnis.json, geschrieben von der Basis). */
    public static string $verzeichnis = '/var/spool/praxisherz/arbeitsplatz/tasks/verzeichnis.json';

    /** Feste Einträge aus Praxis → Verzeichnis der Basis (keine Patienten). @return array<string,array{name:string,telefon:string,email:string,gruppe:string}> */
    public static function feste(): array {
        $datei = (string)getenv('PRAXISHERZ_TASKS_VERZEICHNIS') ?: self::$verzeichnis;
        if (!@is_file($datei) || is_link($datei) || (int)@filesize($datei) > 1048576) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        $out = [];
        foreach (is_array($d) && ($d['format'] ?? 0) === 1 ? array_slice((array)($d['eintraege'] ?? []), 0, 1000) : [] as $k => $e) {
            if (!is_array($e) || strlen((string)$k) > 200) continue;
            $t = static fn(string $f, int $n): string => is_string($e[$f] ?? null) ? mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $e[$f])), 0, $n) : '';
            if ($t('name', 100) !== '') $out[(string)$k] = ['name' => $t('name', 100), 'telefon' => $t('telefon', 40), 'email' => filter_var($t('email', 120), FILTER_VALIDATE_EMAIL) ? $t('email', 120) : '', 'gruppe' => $t('gruppe', 60)];
        }
        return $out;
    }

    /** Lieferanten aus dem Verzeichnis nachziehen (beim Öffnen der Bestellung); gelöschte Einträge lösen nur die Verbindung. */
    public static function festeNachziehen(): void {
        $verbunden = array_filter(self::lieferanten(), static fn($l) => $l['vz'] !== '');
        if (!$verbunden || !($feste = self::feste())) return;
        $st = Speicher::pdo()->prepare('UPDATE lieferanten SET name = ?, telefon = ?, email = ?, vz = ? WHERE id = ?');
        foreach ($verbunden as $l) {
            $f = $feste[$l['vz']] ?? null;
            $neu = $f ? [$f['name'], $f['telefon'], $f['email'], $l['vz']] : [$l['name'], $l['telefon'], $l['email'], ''];
            if ($neu !== [$l['name'], $l['telefon'], $l['email'], $l['vz']]) $st->execute([...$neu, (int)$l['id']]);
        }
    }

    public static function lieferantSpeichern(int $id, array $in): int {
        // Aus dem Verzeichnis gewählt: Name, Telefon und E-Mail kommen von dort, nicht aus dem Formular.
        $vz = is_string($in['vz'] ?? null) ? $in['vz'] : '';
        if ($vz !== '') {
            $f = self::feste()[$vz] ?? null;
            if (!$f) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr im Verzeichnis. Bitte neu wählen.');
            $in = ['name' => $f['name'], 'telefon' => $f['telefon'], 'email' => $f['email']] + $in;
        }
        $name = Aufgaben::zeile($in['name'] ?? '', 'Name des Lieferanten', 100);
        $email = Aufgaben::zeile($in['email'] ?? '', 'E-Mail', 120, false);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Die E-Mail-Adresse des Lieferanten ist ungültig.');
        $w = [$name, Aufgaben::zeile($in['kundennr'] ?? '', 'Kundennummer', 60, false), $email, Aufgaben::zeile($in['telefon'] ?? '', 'Telefon', 40, false), Aufgaben::zeile($in['notiz'] ?? '', 'Notiz', 300, false), $vz];
        $p = Speicher::pdo();
        foreach (self::lieferanten() as $l) if ((int)$l['id'] !== $id && mb_strtolower($l['name']) === mb_strtolower($name)) throw new InvalidArgumentException('Diesen Lieferanten gibt es schon.');
        if ($id > 0) {
            if (!self::lieferant($id)) throw new InvalidArgumentException('Diesen Lieferanten gibt es nicht.');
            $p->prepare('UPDATE lieferanten SET name = ?, kundennr = ?, email = ?, telefon = ?, notiz = ?, vz = ? WHERE id = ?')->execute([...$w, $id]);
            return $id;
        }
        $p->prepare('INSERT INTO lieferanten (name, kundennr, email, telefon, notiz, vz) VALUES (?, ?, ?, ?, ?, ?)')->execute($w);
        return (int)$p->lastInsertId();
    }

    /** Nur ohne Artikel; die Artikel vorher löschen oder einem anderen Lieferanten zuordnen. */
    public static function lieferantLoeschen(int $id): void {
        $st = Speicher::pdo()->prepare('SELECT COUNT(*) FROM artikel WHERE lieferant = ? AND aktiv = 1');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) throw new InvalidArgumentException('Bei diesem Lieferanten stehen noch Artikel. Bitte diese zuerst löschen oder einem anderen Lieferanten zuordnen.');
        Speicher::pdo()->prepare('UPDATE lieferanten SET aktiv = 0 WHERE id = ?')->execute([$id]);
    }

    // ---- Gruppen der Artikel (Medikamente, Medizinbedarf, Büro …; frei änderbar) -----------------------------------------

    public const MAX_GRUPPEN = 20;

    /** @return list<array> aktive Gruppen in ihrer Reihenfolge */
    public static function gruppen(): array {
        return Speicher::pdo()->query('SELECT * FROM artikelgruppen WHERE aktiv = 1 ORDER BY pos, id')->fetchAll();
    }

    public static function gruppeSpeichern(int $id, mixed $name): int {
        $name = Aufgaben::zeile($name, 'Name der Gruppe', 40);
        $alle = self::gruppen();
        foreach ($alle as $g) if ((int)$g['id'] !== $id && mb_strtolower($g['name']) === mb_strtolower($name)) throw new InvalidArgumentException('Diese Gruppe gibt es schon.');
        $p = Speicher::pdo();
        if ($id > 0) {
            if (!in_array($id, array_map('intval', array_column($alle, 'id')), true)) throw new InvalidArgumentException('Diese Gruppe gibt es nicht.');
            $p->prepare('UPDATE artikelgruppen SET name = ? WHERE id = ?')->execute([$name, $id]);
            return $id;
        }
        if (count($alle) >= self::MAX_GRUPPEN) throw new InvalidArgumentException('Höchstens ' . self::MAX_GRUPPEN . ' Gruppen.');
        $p->prepare('INSERT INTO artikelgruppen (name, pos) VALUES (?, ?)')->execute([$name, (int)$p->query('SELECT COALESCE(MAX(pos), -1) + 1 FROM artikelgruppen')->fetchColumn()]);
        return (int)$p->lastInsertId();
    }

    /** Gruppe löschen; ihre Artikel bleiben und stehen danach unter „Ohne Gruppe“. */
    public static function gruppeLoeschen(int $id): void {
        $p = Speicher::pdo();
        $p->prepare('UPDATE artikel SET gruppe = 0 WHERE gruppe = ?')->execute([$id]);
        $p->prepare('UPDATE artikelgruppen SET aktiv = 0 WHERE id = ?')->execute([$id]);
    }

    /**
     * Artikel nach Gruppe geordnet (Reihenfolge der Gruppen, „Ohne Gruppe“ zuletzt). @param list<array> $artikel
     * @return list<array{id:int,name:string,artikel:list<array>}> nur Gruppen mit Artikeln
     */
    public static function nachGruppen(array $artikel): array {
        $out = [];
        foreach ([...self::gruppen(), ['id' => 0, 'name' => 'Ohne Gruppe']] as $g) {
            $teil = array_values(array_filter($artikel, fn($a) => (int)$a['gruppe'] === (int)$g['id']));
            if ($teil) $out[] = ['id' => (int)$g['id'], 'name' => (string)$g['name'], 'artikel' => $teil];
        }
        return $out;
    }

    // ---- Artikel ---------------------------------------------------------------------------------------------------

    /** Standardmengen aus „1, 2, 5“: ganze Zahlen 1–9999, ohne Doppelte, aufsteigend, höchstens 5. @return list<int> */
    public static function mengen(mixed $text): array {
        $t = is_string($text) ? trim($text) : '';
        if ($t === '') return [1];
        $out = [];
        foreach (preg_split('/[\s,;]+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $teil) {
            if (!preg_match('/^[0-9]{1,4}$/D', $teil) || (int)$teil < 1) throw new InvalidArgumentException('Standardmengen bitte als ganze Zahlen angeben, z. B. „1, 2, 5“.');
            $out[(int)$teil] = (int)$teil;
        }
        if (count($out) > 5) throw new InvalidArgumentException('Höchstens 5 Standardmengen je Artikel.');
        sort($out);
        return array_values($out);
    }

    /** @return list<array> aktive Artikel mit Lieferant, offener Meldung (menge, name, zeit) und Standardmengen als Liste; nach Lieferant und Name */
    public static function artikel(int $lieferant = 0): array {
        $sql = 'SELECT a.*, l.name AS lieferant_name, COALESCE(g.name, \'\') AS gruppe_name, b.id AS offen_id, b.menge AS offen_menge, b.name AS offen_name, b.zeit AS offen_zeit
            FROM artikel a JOIN lieferanten l ON l.id = a.lieferant LEFT JOIN artikelgruppen g ON g.id = a.gruppe AND g.aktiv = 1 LEFT JOIN bestellungen b ON b.artikel = a.id AND b.bestellt = 0
            WHERE a.aktiv = 1' . ($lieferant > 0 ? ' AND a.lieferant = ' . $lieferant : '') . ' ORDER BY l.name COLLATE NOCASE, a.name COLLATE NOCASE, a.id';
        $out = Speicher::pdo()->query($sql)->fetchAll();
        foreach ($out as &$a) {
            $a['mengen_liste'] = self::mengen($a['mengen']);
            if ($a['gruppe_name'] === '') $a['gruppe'] = 0;   // gelöschte Gruppe
        }
        return $out;
    }

    public static function einArtikel(int $id): ?array {
        foreach (self::artikel() as $a) if ((int)$a['id'] === $id) return $a;
        return null;
    }

    /** Bestellartikel mit diesem Strichcode der Packung („pzn:…“, „gtin:…“, „code:…“). */
    public static function zumCode(string $schluessel): ?array {
        if ($schluessel === '') return null;
        foreach (self::artikel() as $a) if ((string)$a['code'] === $schluessel) return $a;
        return null;
    }

    /**
     * Gescannter Code → Bestellartikel: eigenes QR-Etikett (Adresse mit artikel=<id>) oder der hinterlegte Strichcode der Packung.
     * @throws InvalidArgumentException mit verständlichem Text, wenn nichts passt
     */
    public static function zumScan(mixed $roh): array {
        $s = Scan::lesen($roh);
        if (!$s) throw new InvalidArgumentException('Der Code war nicht lesbar. Bitte noch einmal scannen.');
        $a = $s['artikel'] > 0 ? self::einArtikel($s['artikel']) : self::zumCode($s['schluessel']);
        if (!$a) throw new InvalidArgumentException($s['artikel'] > 0 ? 'Den Artikel zu diesem Etikett gibt es nicht mehr.' : 'Zu diesem Code (' . Scan::inWorten($s['schluessel']) . ') gibt es keinen Bestellartikel. Der Strichcode lässt sich beim Artikel hinterlegen.');
        return $a;
    }

    /** Lesbarer Strichcode, zu dem es noch keinen Artikel gibt (kein eigenes Etikett)? Dann lässt er sich einem Artikel zuordnen; sonst ''. */
    public static function unbekannterCode(mixed $roh): string {
        $s = Scan::lesen($roh);
        return $s && $s['artikel'] === 0 && !self::zumCode($s['schluessel']) ? $s['schluessel'] : '';
    }

    /** Gescannten, noch unbekannten Strichcode beim Artikel hinterlegen (Recht „bestellen“); ein schon hinterlegter Code wird nie ersetzt. */
    public static function codeMerken(int $id, mixed $roh): void {
        $code = self::unbekannterCode($roh);
        if ($code === '') throw new InvalidArgumentException('Dieser Strichcode lässt sich nicht merken. Bitte noch einmal scannen.');
        $a = self::einArtikel($id) ?? throw new InvalidArgumentException('Bitte einen Artikel wählen.');
        if ((string)$a['code'] !== '') throw new InvalidArgumentException('Bei „' . $a['name'] . '“ ist schon ein anderer Strichcode hinterlegt. Ändern lässt er sich beim Artikel unter „Artikel und Lieferanten“.');
        self::codeErgaenzen($id, $code);
    }

    /** Packungscode beim Bestellartikel hinterlegen, wenn er noch keinen hat und kein anderer Artikel denselben Code trägt (aus dem Vorrat). */
    public static function codeErgaenzen(int $id, string $code): void {
        if ($code === '' || str_starts_with($code, 'artikel:')) return;
        $a = self::einArtikel($id);
        if (!$a || (string)$a['code'] !== '' || self::zumCode($code)) return;
        Speicher::pdo()->prepare('UPDATE artikel SET code = ? WHERE id = ? AND code = \'\'')->execute([$code, $id]);
    }

    public static function artikelSpeichern(int $id, array $in): int {
        $name = Aufgaben::zeile($in['name'] ?? '', 'Name des Artikels', 100);
        $lief = (int)($in['lieferant'] ?? 0);
        if (!self::lieferant($lief)) throw new InvalidArgumentException('Bitte einen Lieferanten wählen.');
        $einheit = Aufgaben::zeile($in['einheit'] ?? '', 'Einheit', 30, false);
        $gruppe = (int)($in['gruppe'] ?? 0);
        if ($gruppe !== 0 && !in_array($gruppe, array_map('intval', array_column(self::gruppen(), 'id')), true)) throw new InvalidArgumentException('Diese Gruppe gibt es nicht.');
        $ssb = in_array($in['ssb'] ?? '', ['1', 1, true, 'on'], true) ? 1 : 0;
        $code = Scan::schluessel($in['code'] ?? '');
        if ($code === null) throw new InvalidArgumentException('Strichcode der Packung: nicht lesbar. Bitte noch einmal scannen oder das Feld leeren.');
        if ($code !== '' && ($anderer = self::zumCode($code)) && (int)$anderer['id'] !== $id) throw new InvalidArgumentException('Diesen Strichcode hat schon der Artikel „' . $anderer['name'] . '“.');
        $w = [$name, $lief, Aufgaben::zeile($in['artnr'] ?? '', 'Artikelnummer', 60, false), $einheit !== '' ? $einheit : 'Stück',
            Aufgaben::zeile($in['mehrzahl'] ?? '', 'Mehrzahl der Einheit', 30, false), implode(', ', self::mengen($in['mengen'] ?? '')), Aufgaben::zeile($in['notiz'] ?? '', 'Notiz', 300, false), $gruppe, $ssb, $code];
        $p = Speicher::pdo();
        if ($id > 0) {
            if (!self::einArtikel($id)) throw new InvalidArgumentException('Diesen Artikel gibt es nicht.');
            $p->prepare('UPDATE artikel SET name = ?, lieferant = ?, artnr = ?, einheit = ?, mehrzahl = ?, mengen = ?, notiz = ?, gruppe = ?, ssb = ?, code = ? WHERE id = ?')->execute([...$w, $id]);
            return $id;
        }
        if ((int)$p->query('SELECT COUNT(*) FROM artikel WHERE aktiv = 1')->fetchColumn() >= self::MAX_ARTIKEL) throw new InvalidArgumentException('Es sind schon ' . self::MAX_ARTIKEL . ' Artikel angelegt.');
        $p->prepare('INSERT INTO artikel (name, lieferant, artnr, einheit, mehrzahl, mengen, notiz, gruppe, ssb, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute($w);
        return (int)$p->lastInsertId();
    }

    /** Gemerkte Wahl „Etikett 2× drucken“ beim Anlegen eines Artikels, je Person (Einstellung `etikett_doppelt:<login>`). */
    public static function etikettDoppelt(string $login): bool {
        return $login !== '' && Aufgaben::einstellung('etikett_doppelt:' . $login) === '1';
    }

    public static function etikettDoppeltMerken(string $login, bool $an): void {
        if ($login === '' || strlen($login) > 64) return;
        Speicher::pdo()->prepare('INSERT INTO einstellungen (name, wert) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert')->execute(['etikett_doppelt:' . $login, $an ? '1' : '0']);
    }

    /** Artikel aus der Liste nehmen; eine offene Meldung dazu fällt weg, Bestelltes bleibt im Verlauf. */
    public static function artikelLoeschen(int $id): void {
        $p = Speicher::pdo();
        $p->prepare('DELETE FROM bestellungen WHERE artikel = ? AND bestellt = 0')->execute([$id]);
        $p->prepare('UPDATE artikel SET aktiv = 0 WHERE id = ?')->execute([$id]);
        $p->prepare('UPDATE vorrat SET artikel = 0 WHERE artikel = ?')->execute([$id]);
    }

    /** „2 Kartons“, „1 Karton“, „5 Stück“. */
    public static function mengeText(int $menge, array $a): string {
        $einheit = (string)($a['einheit'] ?? 'Stück');
        return $menge . ' ' . ($menge !== 1 && (string)($a['mehrzahl'] ?? '') !== '' ? (string)$a['mehrzahl'] : $einheit);
    }

    // ---- Melden ----------------------------------------------------------------------------------------------------

    /** Letzte Bestellung des Artikels in den letzten $tage Tagen (bestellt, bestellt_name, menge) oder null. */
    public static function zuletztBestellt(int $artikel, int $tage = self::UNTERWEGS_TAGE, ?int $zeit = null): ?array {
        $st = Speicher::pdo()->prepare('SELECT * FROM bestellungen WHERE artikel = ? AND bestellt >= ? ORDER BY bestellt DESC LIMIT 1');
        $st->execute([$artikel, ($zeit ?? time()) - $tage * 86400]);
        return $st->fetch() ?: null;
    }

    /**
     * Meldet einen Artikel. $art: „melden“ = Standardmenge, nur wenn er noch nicht auf der Liste steht (Kachel, QR-Etikett) und – ohne
     * $trotzdem – nicht in den letzten UNTERWEGS_TAGE Tagen bestellt wurde; „plus“ = Standardmenge (die kleinste) dazu, „minus“ = abziehen (bei 0 fällt die Meldung weg),
     * „setzen“ = genau $menge (0 = Meldung entfernen). Liefert die neue Menge.
     */
    public static function melden(int $artikel, string $art, mixed $menge, array $wer, ?int $zeit = null, bool $trotzdem = false, bool $nochmal = false): int {
        $a = self::einArtikel($artikel);
        if (!$a) throw new InvalidArgumentException('Diesen Artikel gibt es nicht mehr.');
        $schritt = $a['mengen_liste'][0] ?? 1;
        $jetzt = (int)($a['offen_menge'] ?? 0);
        if ($art === 'melden') {
            if ($a['offen_id'] !== null) throw new InvalidArgumentException('„' . $a['name'] . '“ steht schon auf der Bestellliste (' . self::mengeText($jetzt, $a) . ', gemeldet von ' . $a['offen_name'] . '). Für mehr bitte „+“ antippen.');
            $b = $trotzdem ? null : self::zuletztBestellt($artikel, self::UNTERWEGS_TAGE, $zeit);
            if ($b) throw new InvalidArgumentException('„' . $a['name'] . '“ wurde am ' . date('d.m.Y', (int)$b['bestellt']) . ' bestellt und ist vermutlich unterwegs. Bitte bestätigen, wenn trotzdem nachbestellt werden soll.');
        }
        $neu = match ($art) {
            'melden' => $schritt,
            'plus' => $jetzt + $schritt,
            'minus' => max(0, $jetzt - $schritt),
            'setzen' => is_string($menge) && preg_match('/^\s*[0-9]{1,4}\s*$/D', $menge) ? (int)$menge : throw new InvalidArgumentException('Bitte eine ganze Zahl als Menge angeben.'),
            default => throw new InvalidArgumentException('Unbekannte Aktion.'),
        };
        $neu = min(self::MAX_MENGE, $neu);
        $p = Speicher::pdo();
        if ($neu === 0) $p->prepare('DELETE FROM bestellungen WHERE artikel = ? AND bestellt = 0')->execute([$artikel]);
        elseif ($a['offen_id'] !== null) $p->prepare('UPDATE bestellungen SET menge = ?, login = ?, name = ?, zeit = ? WHERE id = ?')->execute([$neu, $wer['login'], $wer['name'], $zeit ?? time(), (int)$a['offen_id']]);
        else {
            // Zwei Personen melden denselben Artikel im selben Augenblick: Die Datenbank lässt je Artikel nur eine offene Zeile zu
            // (Index bestellungen_offen). Die zweite Meldung bekommt dieselbe Auskunft wie sonst, keinen Absturz.
            $st = $p->prepare('INSERT OR IGNORE INTO bestellungen (artikel, menge, login, name, zeit) VALUES (?, ?, ?, ?, ?)');
            $st->execute([$artikel, $neu, $wer['login'], $wer['name'], $zeit ?? time()]);
            if ($st->rowCount() !== 1) {
                $b = self::einArtikel($artikel);
                if (!$b || $b['offen_id'] === null) throw new InvalidArgumentException('Das Melden hat nicht geklappt. Bitte noch einmal versuchen.');
                if ($art !== 'melden' && !$nochmal) return self::melden($artikel, $art, $menge, $wer, $zeit, $trotzdem, true);
                throw new InvalidArgumentException('„' . $b['name'] . '“ steht schon auf der Bestellliste (' . self::mengeText((int)$b['offen_menge'], $b) . ', gemeldet von ' . $b['offen_name'] . '). Für mehr bitte „+“ antippen.');
            }
        }
        return $neu;
    }

    /**
     * Ein Scan aus der Warteliste von „Leer melden“ (Handscanner, mehrere Scans hintereinander). Meldet nie doppelt:
     * Steht der Artikel schon auf der Liste („doppelt“) oder wurde er kürzlich bestellt („unterwegs“), kommt eine Frage zurück,
     * die erst {@see nachbestellen} beantwortet. Ein Code ohne Artikel hat den Stand „unbekannt“ (zuordnen: {@see codeMerken}), nicht Lesbares „fehler“; nie eine Ausnahme.
     * @return array{stand:string,text:string,artikel?:int,name?:string,frage?:string,knopf?:string}
     */
    public static function scanMelden(mixed $roh, array $wer, ?int $zeit = null): array {
        try {
            $a = self::zumScan($roh);
        } catch (InvalidArgumentException $e) {
            if (($code = self::unbekannterCode($roh)) !== '') return ['stand' => 'unbekannt', 'text' => 'Zu diesem Code (' . Scan::inWorten($code) . ') gibt es noch keinen Artikel.'];
            return ['stand' => 'fehler', 'text' => $e->getMessage()];
        }
        $grund = ['artikel' => (int)$a['id'], 'name' => (string)$a['name']];
        $schritt = self::mengeText($a['mengen_liste'][0] ?? 1, $a);
        if ($a['offen_id'] !== null) {
            return $grund + ['stand' => 'doppelt', 'text' => 'Steht schon auf der Bestellliste: ' . self::mengeText((int)$a['offen_menge'], $a) . ' (gemeldet von ' . $a['offen_name'] . ').',
                'frage' => 'Mehr bestellen?', 'knopf' => '+ ' . $schritt];
        }
        $b = self::zuletztBestellt((int)$a['id'], self::UNTERWEGS_TAGE, $zeit);
        if ($b) {
            return $grund + ['stand' => 'unterwegs', 'text' => 'Am ' . date('d.m.Y', (int)$b['bestellt']) . ' bestellt (' . self::mengeText((int)$b['menge'], $a) . '), vermutlich unterwegs.',
                'frage' => 'Trotzdem nachbestellen?', 'knopf' => $schritt . ' bestellen'];
        }
        $menge = self::melden((int)$a['id'], 'melden', null, $wer, $zeit);
        return $grund + ['stand' => 'gemeldet', 'text' => 'Auf die Bestellliste: ' . self::mengeText($menge, $a) . '.'];
    }

    /** Antwort „Ja“ auf die Frage eines Scans: Standardmenge dazu (steht er auf der Liste) bzw. trotz kürzlicher Bestellung melden. */
    public static function nachbestellen(int $artikel, array $wer, ?int $zeit = null): array {
        $a = self::einArtikel($artikel);
        if (!$a) throw new InvalidArgumentException('Diesen Artikel gibt es nicht mehr.');
        $menge = self::melden($artikel, $a['offen_id'] !== null ? 'plus' : 'melden', null, $wer, $zeit, true);
        return ['stand' => 'gemeldet', 'artikel' => $artikel, 'name' => (string)$a['name'], 'text' => 'Jetzt auf der Bestellliste: ' . self::mengeText($menge, $a) . '.'];
    }

    /** @return array<int,list<array>> offene Meldungen je Lieferant (Artikel mit offen_menge) */
    public static function offen(): array {
        $out = [];
        foreach (self::artikel() as $a) if ($a['offen_id'] !== null) $out[(int)$a['lieferant']][] = $a;
        return $out;
    }

    public static function anzahlOffen(): int {
        return (int)Speicher::pdo()->query('SELECT COUNT(*) FROM bestellungen b JOIN artikel a ON a.id = b.artikel AND a.aktiv = 1 WHERE b.bestellt = 0')->fetchColumn();
    }

    // ---- Bestellen -------------------------------------------------------------------------------------------------

    public static function aufraeumen(?int $jetzt = null): void {
        $grenze = tk_modul()->fristen()->grenze('bestellungen', null, $jetzt);
        if ($grenze !== null) Speicher::pdo()->prepare('DELETE FROM bestellungen WHERE bestellt > 0 AND bestellt < ?')->execute([$grenze]);
    }

    /** Alle offenen Meldungen eines Lieferanten als bestellt abhaken. Liefert die Zahl der Zeilen. */
    public static function bestellt(int $lieferant, array $wer, ?int $zeit = null): int {
        if (!self::lieferant($lieferant)) throw new InvalidArgumentException('Diesen Lieferanten gibt es nicht.');
        $p = Speicher::pdo();
        $zeit ??= time();
        self::aufraeumen($zeit);
        $st = $p->prepare('UPDATE bestellungen SET bestellt = ?, bestellt_name = ? WHERE bestellt = 0 AND artikel IN (SELECT id FROM artikel WHERE lieferant = ? AND aktiv = 1)');
        $st->execute([$zeit, $wer['name'], $lieferant]);
        if ($st->rowCount() === 0) throw new InvalidArgumentException('Für diesen Lieferanten ist nichts zu bestellen.');
        return $st->rowCount();
    }

    /** Eine bestellte Zeile wieder auf die Liste nehmen (z. B. versehentlich abgehakt); gibt es schon eine neue Meldung, wird die Menge addiert. */
    public static function zuruecknehmen(int $id): void {
        $p = Speicher::pdo();
        $st = $p->prepare('SELECT * FROM bestellungen WHERE id = ? AND bestellt > 0');
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) throw new InvalidArgumentException('Diese Bestellung gibt es nicht mehr.');
        $p->beginTransaction();
        $st = $p->prepare('SELECT id FROM bestellungen WHERE artikel = ? AND bestellt = 0');
        $st->execute([(int)$b['artikel']]);
        $offen = $st->fetchColumn();
        if ($offen !== false) {
            $p->prepare('UPDATE bestellungen SET menge = MIN(?, menge + ?) WHERE id = ?')->execute([self::MAX_MENGE, (int)$b['menge'], (int)$offen]);
            $p->prepare('DELETE FROM bestellungen WHERE id = ?')->execute([$id]);
        } else {
            $p->prepare('UPDATE bestellungen SET bestellt = 0, bestellt_name = \'\' WHERE id = ?')->execute([$id]);
        }
        $p->commit();
    }

    /** @return list<array> zuletzt Bestelltes, neueste zuerst, höchstens LISTE_MAX Zeilen */
    public static function bestelltListe(): array {
        return Speicher::pdo()->query('SELECT b.*, a.name AS artikel_name, a.artnr, a.einheit, a.mehrzahl, a.ssb, l.name AS lieferant_name FROM bestellungen b JOIN artikel a ON a.id = b.artikel
            JOIN lieferanten l ON l.id = a.lieferant WHERE b.bestellt > 0 ORDER BY b.bestellt DESC, l.name, a.name LIMIT ' . self::LISTE_MAX)->fetchAll();
    }

    /** Bestellung als Text (zum Kopieren oder für die E-Mail). @param list<array> $zeilen */
    public static function text(array $lieferant, array $zeilen, string $praxis, ?int $zeit = null): string {
        $t = 'Bestellung' . ($praxis !== '' ? ' – ' . $praxis : '') . "\n" . ($lieferant['kundennr'] !== '' ? 'Kundennummer: ' . $lieferant['kundennr'] . "\n" : '') . 'Datum: ' . date('d.m.Y', $zeit ?? time()) . "\n\n";
        foreach ($zeilen as $a) $t .= '- ' . self::mengeText((int)$a['offen_menge'], $a) . '  ' . $a['name'] . ($a['artnr'] !== '' ? ' (Art.-Nr. ' . $a['artnr'] . ')' : '') . ((int)($a['ssb'] ?? 0) === 1 ? ' [SSB]' : '') . "\n";
        return $t;
    }
}
