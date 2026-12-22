<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Untersuchungen: Auftrag (steht auf der Warteliste des Geräts), empfangene Bilder, Befund, Übertragung.
 * Der Befund liegt verschlüsselt (Zweck „befund“) an der Untersuchung; Bilder als Dateien unter <daten>/studien/<id>/.
 */
final class Studien {
    public const WURZEL = '1.2.826.0.1.3680043.8.498.';   // wie lib/sonodienst.py
    public const OFFEN = ['warteliste', 'bilder', 'befund'];
    public const STATUS = ['warteliste' => 'Am Gerät', 'bilder' => 'Bilder da', 'befund' => 'Befund begonnen', 'uebertragen' => 'Übertragen', 'abgebrochen' => 'Abgebrochen'];
    public const MAX_PDF_BILDER = 12;

    private static function sauber(mixed $w, int $laenge): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', is_scalar($w) ? (string)$w : '')), 0, $laenge); }

    public static function uid(string $text): string {
        $hex = substr(hash('sha256', $text), 0, 30);
        $zahl = '0';
        foreach (str_split($hex) as $h) {   // Hex → Dezimal ohne Zusatzpakete
            $uebertrag = hexdec($h);
            $neu = '';
            for ($i = strlen($zahl) - 1; $i >= 0; $i--) {
                $p = (int)$zahl[$i] * 16 + $uebertrag;
                $neu = ($p % 10) . $neu;
                $uebertrag = intdiv($p, 10);
            }
            $zahl = ltrim(($uebertrag > 0 ? (string)$uebertrag : '') . $neu, '0') ?: '0';
        }
        return substr(self::WURZEL . $zahl, 0, 64);
    }

    /** Geburtsdatum aus „TT.MM.JJJJ“ oder „JJJJ-MM-TT“ → „JJJJ-MM-TT“ ('' = unbekannt, null = ungültig). */
    public static function datum(string $t): ?string {
        $t = trim($t);
        if ($t === '') return '';
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $t, $m)) $t = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $t, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        return $t > date('Y-m-d') || $t < '1900-01-01' ? null : $t;
    }

    public static function datumText(string $iso): string { return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $iso, $m) ? "$m[3].$m[2].$m[1]" : ''; }

    /**
     * Neue Untersuchung; sie erscheint sofort auf der Warteliste des Geräts (0 = aller Geräte).
     * $patient: name bzw. vorname/nachname, geburtsdatum, geschlecht, nummer (Patientennummer aus T2med), pid.
     */
    public static function anlegen(array $patient, string $art, int $geraet, string $quelle, string $wer, string $kontext = '', ?int $jetzt = null): int {
        $jetzt ??= time();
        if (!isset(Bausteine::ARTEN[$art])) throw new \InvalidArgumentException('Bitte eine Untersuchung wählen.');
        $vor = self::sauber($patient['vorname'] ?? '', 80);
        $nach = self::sauber($patient['nachname'] ?? '', 80);
        $name = self::sauber($patient['name'] ?? '', 160);
        if ($name === '') $name = trim($vor . ' ' . $nach);
        if ($name === '') throw new \InvalidArgumentException('Bitte den Namen des Patienten eintragen.');
        if ($nach === '') {   // von Hand: „Vorname Nachname“ oder „Nachname, Vorname“
            if (str_contains($name, ',')) { [$nach, $vor] = array_map('trim', explode(',', $name, 2)); $name = trim($vor . ' ' . $nach); }
            else { $teile = explode(' ', $name); $nach = (string)array_pop($teile); $vor = implode(' ', $teile); }
        }
        $geb = self::datum((string)($patient['geburtsdatum'] ?? ''));
        if ($geb === null) throw new \InvalidArgumentException('Das Geburtsdatum ist nicht lesbar (TT.MM.JJJJ).');
        $nummer = self::sauber($patient['nummer'] ?? '', 32);
        if (preg_match('/^0+[0-9]+$/D', $nummer)) $nummer = self::nummerGleich($nummer);   // „00123“ = „123“, wie T2med und die Übernahme
        if ($nummer !== '' && !preg_match('/^[A-Za-z0-9]{1,32}$/D', $nummer)) throw new \InvalidArgumentException('Die Patientennummer darf nur Ziffern und Buchstaben enthalten.');
        if ($geraet !== 0 && !Geraete::eins($geraet)) $geraet = 0;
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        $lauf = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM studien')->fetchColumn();
        $pdo->prepare('INSERT INTO studien (nr, uid, art, geraet, quelle, pid, nummer, name, vorname, nachname, geburtsdatum, geschlecht, kontext, status, erstellt, erstellt_von) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([sprintf('PH%08d', $lauf), self::uid('studie:' . $lauf . ':' . $jetzt . ':' . bin2hex(random_bytes(8))), $art, $geraet, in_array($quelle, ['t2med', 'hand', 'telefonbuch'], true) ? $quelle : 'hand',
                self::sauber($patient['pid'] ?? '', 64), $nummer, $name, $vor, $nach, $geb, in_array($patient['geschlecht'] ?? '', ['m', 'w', 'd'], true) ? $patient['geschlecht'] : '',
                $kontext, 'warteliste', $jetzt, mb_substr($wer, 0, 80)]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    }

    public static function eins(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM studien WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** Liste für die linke Spalte: bereich offen | fertig | alle; mit Zahl der Bilder. Neueste zuerst. */
    /** Datum einer Untersuchung für Listen: Eingang der Bilder, sonst Anlage (übernommene: Tag der Untersuchung). */
    public const DATUM_SQL = 'CASE WHEN s.bilder_zeit > s.erstellt THEN s.bilder_zeit ELSE s.erstellt END';
    /** Linke Liste: ohne Suche nur die letzten LISTE_TAGE (offene immer), mit Suche alle Untersuchungen. */
    public const LISTE_TAGE = 14;
    /** Größte Zahl an Untersuchungen, die eine Suche nach Namen oder Nummer durchgeht. */
    public const SUCHE_MAX = 50000;
    public const VORGAENGE_JE_SEITE = 100;
    public const ZEITEN = ['alle' => 'Alle', 'jahr' => 'Jahr', 'monat' => 'Monat', 'woche' => 'Woche', 'tag' => 'Tag'];
    public const STAENDE = ['alle' => 'Alle', 'offen' => 'Offen', 'fertig' => 'Fertig', 'import' => 'Importiert'];

    /**
     * $suche: Name oder Patientennummer (Teil, Groß-/Kleinschreibung egal; Nummer auch ohne führende Nullen).
     * $tage > 0: abgeschlossene Untersuchungen nur aus den letzten Tagen (offene immer).
     */
    public static function liste(string $bereich = 'offen', int $grenze = 200, ?int $jetzt = null, string $suche = '', int $tage = 0): array {
        $jetzt ??= time();
        $wo = match ($bereich) {
            'fertig' => "s.status = 'uebertragen'",
            'alle' => "s.status != 'abgebrochen'",
            default => "s.status IN ('warteliste', 'bilder', 'befund')",
        };
        $werte = [];
        if ($tage > 0 && $suche === '') {
            $wo .= " AND (s.status IN ('warteliste', 'bilder', 'befund') OR " . self::DATUM_SQL . ' >= CAST(? AS INTEGER))';
            $werte[] = $jetzt - $tage * 86400;
        }
        $grenze = max(1, min(1000, $grenze));
        $s = Speicher::pdo()->prepare("SELECT s.*, (SELECT COUNT(*) FROM bilder b WHERE b.studie = s.id) AS bilder FROM studien s WHERE $wo ORDER BY " . self::DATUM_SQL . ' DESC LIMIT ' . ($suche === '' ? $grenze : self::SUCHE_MAX));
        $s->execute($werte);
        if ($suche === '') return $s->fetchAll();
        $out = [];
        while (($z = $s->fetch()) !== false && count($out) < $grenze) if (self::passtSuche($z, $suche)) $out[] = $z;
        return $out;
    }

    /** Passt eine Untersuchung zum Suchtext? Jedes Wort muss im Namen, in der Patientennummer oder im Geburtsdatum vorkommen. */
    public static function passtSuche(array $z, string $suche): bool {
        $heu = mb_strtolower($z['name'] . ' ' . $z['vorname'] . ' ' . $z['nachname'] . ' ' . $z['nummer'] . ' ' . ltrim((string)$z['nummer'], '0') . ' ' . $z['geburtsdatum']
            . (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$z['geburtsdatum'], $g) ? ' ' . $g[3] . '.' . $g[2] . '.' . $g[1] : ''));
        foreach (preg_split('/[\s,]+/u', mb_strtolower(trim($suche)), -1, PREG_SPLIT_NO_EMPTY) as $wort) {
            if (!str_contains($heu, ctype_digit($wort) ? ltrim($wort, '0') ?: '0' : $wort)) return false;
        }
        return true;
    }

    /** Zeitraum [von, bis) zu einer Wahl in ZEITEN um den Tag $tag (J-M-T); null = alle. */
    public static function zeitraum(string $zeit, string $tag): ?array {
        if (!isset(self::ZEITEN[$zeit]) || $zeit === 'alle') return null;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $tag) ?: new \DateTimeImmutable('today');
        $von = match ($zeit) {
            'jahr' => $d->setDate((int)$d->format('Y'), 1, 1),
            'monat' => $d->setDate((int)$d->format('Y'), (int)$d->format('n'), 1),
            'woche' => $d->modify('monday this week'),
            default => $d,
        };
        $bis = $von->modify(match ($zeit) { 'jahr' => '+1 year', 'monat' => '+1 month', 'woche' => '+7 days', default => '+1 day' });
        return [$von->getTimestamp(), $bis->getTimestamp(), $von];
    }

    /**
     * Alle Untersuchungen für die Seite „Vorgänge“, neueste zuerst. $f: zeit, tag, stand, art, q. Liefert zeilen (eine Seite) und gesamt.
     */
    public static function vorgaenge(array $f, int $seite = 1): array {
        $wo = ["s.status != 'abgebrochen'"];
        $werte = [];
        $r = self::zeitraum((string)($f['zeit'] ?? 'alle'), (string)($f['tag'] ?? ''));
        if ($r !== null) { $wo[] = self::DATUM_SQL . ' >= CAST(? AS INTEGER) AND ' . self::DATUM_SQL . ' < CAST(? AS INTEGER)'; $werte[] = $r[0]; $werte[] = $r[1]; }
        $wo[] = match ((string)($f['stand'] ?? 'alle')) {
            'offen' => "s.status IN ('warteliste', 'bilder', 'befund')",
            'fertig' => "s.status = 'uebertragen' AND s.quelle != 'import'",
            'import' => "s.quelle = 'import'",
            default => '1',
        };
        if (isset(Bausteine::ARTEN[(string)($f['art'] ?? '')]) || ($f['art'] ?? '') === 'frei') { $wo[] = 's.art = ?'; $werte[] = (string)$f['art']; }
        $sql = 'FROM studien s WHERE ' . implode(' AND ', $wo);
        $seite = max(1, $seite);
        $q = trim((string)($f['q'] ?? ''));
        $pdo = Speicher::pdo();
        if ($q === '') {
            $n = $pdo->prepare("SELECT COUNT(*) $sql");
            $n->execute($werte);
            $st = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM bilder b WHERE b.studie = s.id) AS bilder $sql ORDER BY " . self::DATUM_SQL . ' DESC, s.id DESC LIMIT ' . self::VORGAENGE_JE_SEITE . ' OFFSET ' . (($seite - 1) * self::VORGAENGE_JE_SEITE));
            $st->execute($werte);
            return ['zeilen' => $st->fetchAll(), 'gesamt' => (int)$n->fetchColumn()];
        }
        $st = $pdo->prepare("SELECT s.id, s.name, s.vorname, s.nachname, s.nummer, s.geburtsdatum $sql ORDER BY " . self::DATUM_SQL . ' DESC, s.id DESC LIMIT ' . self::SUCHE_MAX);
        $st->execute($werte);
        $ids = [];
        while (($z = $st->fetch()) !== false) if (self::passtSuche($z, $q)) $ids[] = (int)$z['id'];
        $teil = array_slice($ids, ($seite - 1) * self::VORGAENGE_JE_SEITE, self::VORGAENGE_JE_SEITE);
        if (!$teil) return ['zeilen' => [], 'gesamt' => count($ids)];
        $st = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM bilder b WHERE b.studie = s.id) AS bilder FROM studien s WHERE s.id IN (' . implode(',', $teil) . ') ORDER BY ' . self::DATUM_SQL . ' DESC, s.id DESC');
        return ['zeilen' => $st->fetchAll(), 'gesamt' => count($ids)];
    }

    public static function zaehler(): array {
        $z = ['offen' => 0, 'fertig' => 0, 'befunden' => 0];
        foreach (Speicher::pdo()->query('SELECT status, COUNT(*) AS n FROM studien GROUP BY status')->fetchAll() as $r) {
            if (in_array($r['status'], self::OFFEN, true)) $z['offen'] += (int)$r['n'];
            if ($r['status'] === 'uebertragen') $z['fertig'] += (int)$r['n'];
            if (in_array($r['status'], ['bilder', 'befund'], true)) $z['befunden'] += (int)$r['n'];
        }
        return $z;
    }

    public static function bilder(int $studie): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM bilder WHERE studie = ? ORDER BY nr, id');
        $s->execute([$studie]);
        return $s->fetchAll();
    }

    /** Zahl der Bilder einer Untersuchung (gleich count(bilder())) – für das Warten auf Bilder, ohne die ganze Seite zu bauen. */
    public static function bilderZahl(int $studie): int {
        $s = Speicher::pdo()->prepare('SELECT COUNT(*) FROM bilder WHERE studie = ?');
        $s->execute([$studie]);
        return (int)$s->fetchColumn();
    }

    public static function bild(int $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM bilder WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function ordner(int $studie): string { return Speicher::$data . '/studien/' . $studie; }

    /** Pfad einer Bilddatei: art voll | klein | film; null, wenn es sie nicht (mehr) gibt. */
    public static function datei(array $bild, string $art = 'voll'): ?string {
        $name = match ($art) { 'klein' => 'k' . $bild['datei'], 'film' => (string)$bild['film'], default => (string)$bild['datei'] };
        if (!preg_match('/^k?\d{1,6}(-\d{1,4})?\.(jpg|mp4)$/D', $name)) return null;
        $p = self::ordner((int)$bild['studie']) . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Bild fürs PDF wählen oder abwählen (höchstens MAX_PDF_BILDER; Filme zählen mit ihrem Standbild). */
    public static function bildWahl(int $bild, bool $an): array {
        $b = self::bild($bild);
        $s = $b ? self::eins((int)$b['studie']) : null;
        if (!$b || !$s) throw new \InvalidArgumentException('Bild nicht gefunden.');
        if ($s['status'] === 'uebertragen') throw new \InvalidArgumentException('Die Untersuchung ist schon übertragen.');
        $pdo = Speicher::pdo();
        if ($an) {
            $z = $pdo->prepare('SELECT COUNT(*) FROM bilder WHERE studie = ? AND pdf = 1 AND id != ?');
            $z->execute([$b['studie'], $bild]);
            if ((int)$z->fetchColumn() >= self::MAX_PDF_BILDER) throw new \InvalidArgumentException('Mehr als ' . self::MAX_PDF_BILDER . ' Bilder passen nicht ins PDF.');
        }
        $pdo->prepare('UPDATE bilder SET pdf = ? WHERE id = ?')->execute([$an ? 1 : 0, $bild]);
        return $s;
    }

    /**
     * Letzter gespeicherter Befund desselben Patienten mit derselben Untersuchungsart (neueste Voruntersuchung zuerst).
     * @return array{id:int,zeit:int,befund:array}|null
     */
    public static function vorbefund(\PraxisherzModul $k, array $s): ?array {
        if ($s['art'] === 'frei') return null;
        foreach (self::vorher($s, 30) as $v) {
            if ($v['art'] !== $s['art'] || $v['befund'] === '') continue;
            try {
                $b = json_decode($k->entschluesseln($v['befund'], 'befund'), true);
            } catch (\Throwable) {
                continue;
            }
            if (is_array($b) && ($b['art'] ?? '') === $s['art']) return ['id' => (int)$v['id'], 'zeit' => (int)($v['bilder_zeit'] ?: $v['erstellt']), 'befund' => $b];
        }
        return null;
    }

    /**
     * Befund einer Untersuchung: gespeicherter Stand; sonst bei offenen Untersuchungen der Vorbefund des Patienten zur selben Untersuchungsart
     * (Schlüssel `vor` = ['id', 'zeit'], ohne dessen Messwerte), sonst der Normalbefund. Messwerte vom Gerät werden ergänzt, solange dort nichts von Hand steht.
     */
    public static function befund(\PraxisherzModul $k, array $s): array {
        $b = null;
        if ($s['befund'] !== '') {
            try {
                $b = json_decode($k->entschluesseln($s['befund'], 'befund'), true);
            } catch (\Throwable) {
                $b = null;
            }
        }
        $vor = null;
        $altLeistung = null;
        if (!is_array($b) || ($b['art'] ?? '') !== $s['art']) {
            $b = Bausteine::normalbefund($s['art'], (string)$s['geschlecht']);
            $alt = in_array($s['status'], self::OFFEN, true) ? self::vorbefund($k, $s) : null;
            if ($alt) {
                $b = ['organe' => $alt['befund']['organe'] ?? [], 'werte' => [], 'beurteilung' => $alt['befund']['beurteilung'] ?? '', 'hand' => !empty($alt['befund']['hand']), 'schall' => 'gut'];
                $vor = ['id' => $alt['id'], 'zeit' => $alt['zeit']];
                $altLeistung = is_array($alt['befund']['leistung'] ?? null) ? $alt['befund']['leistung'] : null;
            }
        }
        $b = Bausteine::pruefen($s['art'], $b, (string)$s['geschlecht']);
        if ($vor) $b['vor'] = $vor;
        // Kasse/Privat und Seite wie beim letzten Mal vorbelegen (sichtbar markiert); Ziffern aus der heutigen Vorbelegung der Untersuchungsart.
        $la = (string)($altLeistung['art'] ?? '');
        if ($la !== '' && isset(Bausteine::LEISTUNG_ARTEN[$la])) {
            $seite = isset(Bausteine::SEITEN[$altLeistung['seite'] ?? '']) ? (string)$altLeistung['seite'] : 're';
            $text = Bausteine::leistungText(Bausteine::vorlage($s['art'], (string)$s['geschlecht']), $la, $seite);
            if ($text !== '') { $b['leistung'] = ['art' => $la, 'seite' => $seite, 'text' => $text]; $b['leistung_vor'] = true; }
        }
        $g = (int)$s['geraet'] ? Geraete::eins((int)$s['geraet']) : null;
        if ($g && $s['status'] !== 'uebertragen') {
            foreach (Messwerte::fuerStudie((int)$s['id'], $g['profil']) as $ziel => $w) {
                if (!isset($b['werte'][$ziel]) || !empty($b['werte'][$ziel]['g'])) $b['werte'][$ziel] = ['w' => $w, 'g' => true];
            }
        }
        return $b;
    }

    public static function befundSpeichern(\PraxisherzModul $k, int $id, array $eingabe, string $wer, ?int $jetzt = null): array {
        $s = self::eins($id);
        if (!$s) throw new \InvalidArgumentException('Untersuchung nicht gefunden.');
        if ($s['status'] === 'uebertragen') throw new \InvalidArgumentException('Die Untersuchung ist schon übertragen und lässt sich nicht mehr ändern.');
        if ($s['status'] === 'abgebrochen') throw new \InvalidArgumentException('Die Untersuchung ist abgebrochen.');
        $b = Bausteine::pruefen($s['art'], $eingabe, (string)$s['geschlecht']);
        $status = $s['status'] === 'bilder' || $s['status'] === 'warteliste' ? 'befund' : $s['status'];
        Speicher::pdo()->prepare('UPDATE studien SET befund = ?, befund_von = ?, befund_zeit = ?, status = ? WHERE id = ?')
            ->execute([$k->verschluesseln((string)json_encode($b + ['art' => $s['art']], JSON_UNESCAPED_UNICODE), 'befund'), mb_substr($wer, 0, 80), $jetzt ?? time(), $status, $id]);
        return $b;
    }

    /** Art der Untersuchung ändern (der Befund beginnt dann wieder mit dem Normalbefund der neuen Art). */
    public static function artSetzen(int $id, string $art): void {
        $s = self::eins($id);
        if (!$s || !isset(Bausteine::ARTEN[$art])) throw new \InvalidArgumentException('Untersuchung nicht gefunden.');
        if (!in_array($s['status'], self::OFFEN, true)) throw new \InvalidArgumentException('Die Untersuchung lässt sich nicht mehr ändern.');
        if ($s['art'] === $art) return;
        Speicher::pdo()->prepare("UPDATE studien SET art = ?, befund = '', status = CASE WHEN status = 'befund' THEN 'bilder' ELSE status END WHERE id = ?")->execute([$art, $id]);
    }

    public static function geraetSetzen(int $id, int $geraet): void {
        $s = self::eins($id);
        if (!$s || $s['status'] !== 'warteliste') throw new \InvalidArgumentException('Das Gerät lässt sich nur ändern, solange noch keine Bilder da sind.');
        Speicher::pdo()->prepare('UPDATE studien SET geraet = ? WHERE id = ?')->execute([$geraet && Geraete::eins($geraet) ? $geraet : 0, $id]);
    }

    /** Auftrag ohne Bilder von der Warteliste nehmen. */
    public static function abbrechen(int $id): void {
        $s = self::eins($id);
        if (!$s || $s['status'] !== 'warteliste') throw new \InvalidArgumentException('Abbrechen geht nur, solange noch keine Bilder da sind. Mit Bildern bitte löschen.');
        Speicher::pdo()->prepare("UPDATE studien SET status = 'abgebrochen', kontext = '' WHERE id = ?")->execute([$id]);
    }

    /** Untersuchung mit Bildern und Befund auf dem Server löschen (was im Netzwerkordner oder in T2med liegt, bleibt dort). */
    public static function loeschen(int $id): void {
        if (!self::eins($id)) return;
        $o = self::ordner($id);
        foreach (is_dir($o) ? (scandir($o) ?: []) : [] as $d) if ($d !== '.' && $d !== '..' && is_file($o . '/' . $d)) @unlink($o . '/' . $d);
        if (is_dir($o)) @rmdir($o);
        Speicher::pdo()->prepare('DELETE FROM studien WHERE id = ?')->execute([$id]);
    }

    /** Abgebrochene Aufträge nach einem Tag entfernen. */
    public static function aufraeumen(?int $jetzt = null): void {
        $s = Speicher::pdo()->prepare("SELECT id FROM studien WHERE status = 'abgebrochen' AND erstellt < ?");
        $s->execute([($jetzt ?? time()) - 86400]);
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) self::loeschen((int)$id);
    }

    /** Patientennummer zum Vergleichen: ohne führende Nullen (übernommene Ordner und T2med schreiben sie verschieden). */
    public static function nummerGleich(string $nummer): string {
        $n = ltrim(trim($nummer), '0');
        return $n === '' && trim($nummer) !== '' ? '0' : $n;
    }

    /**
     * Frühere Untersuchungen desselben Patienten, neueste zuerst: gleiche Patientennummer (führende Nullen zählen nicht);
     * fehlt die Nummer auf einer der beiden Seiten, gelten Name und Geburtsdatum. Zwei verschiedene Nummern sind nie derselbe Patient.
     */
    public static function vorher(array $s, int $grenze = 12): array {
        $pdo = Speicher::pdo();
        $nummer = self::nummerGleich((string)$s['nummer']);
        $mitName = $s['geburtsdatum'] !== '' && trim((string)$s['name']) !== '';
        if ($nummer === '' && !$mitName) return [];
        $wo = [];
        $werte = [];
        if ($nummer !== '') { $wo[] = "(s.nummer != '' AND ltrim(s.nummer, '0') = ?)"; $werte[] = $nummer === '0' ? '' : $nummer; }
        if ($mitName) {
            $wo[] = '(' . ($nummer !== '' ? "s.nummer = '' AND " : '') . "s.geburtsdatum = ? AND (lower(s.name) = lower(?) OR (s.nachname != '' AND lower(s.nachname) = lower(?) AND lower(s.vorname) = lower(?))))";
            array_push($werte, $s['geburtsdatum'], $s['name'], (string)($s['nachname'] ?? ''), (string)($s['vorname'] ?? ''));
        }
        $q = $pdo->prepare('SELECT s.*, (SELECT COUNT(*) FROM bilder b WHERE b.studie = s.id) AS bilder FROM studien s WHERE (' . implode(' OR ', $wo) . ") AND s.id != ? AND s.erstellt <= CAST(? AS INTEGER) AND s.status NOT IN ('abgebrochen', 'warteliste') ORDER BY s.erstellt DESC LIMIT " . max(1, $grenze));
        $q->execute([...$werte, $s['id'], $s['erstellt']]);
        return $q->fetchAll();
    }

    /** Gehören zwei Untersuchungen zum selben Patienten? (Schutz für Vergleich und Übernahme; gleiche Regel wie `vorher`.) */
    public static function gleicherPatient(array $a, array $b): bool {
        $na = self::nummerGleich((string)$a['nummer']);
        $nb = self::nummerGleich((string)$b['nummer']);
        if ($na !== '' && $nb !== '') return $na === $nb;
        if ($a['geburtsdatum'] === '' || $a['geburtsdatum'] !== $b['geburtsdatum']) return false;
        if (trim((string)$a['name']) !== '' && mb_strtolower($a['name']) === mb_strtolower($b['name'])) return true;
        return ($a['nachname'] ?? '') !== '' && mb_strtolower((string)$a['nachname']) === mb_strtolower((string)($b['nachname'] ?? '')) && mb_strtolower((string)($a['vorname'] ?? '')) === mb_strtolower((string)($b['vorname'] ?? ''));
    }

    /** Befund der Voruntersuchung als Ausgangspunkt übernehmen (gleiche Art, gleicher Patient); Messwerte bleiben die heutigen. */
    public static function uebernehmen(\PraxisherzModul $k, int $id, int $von, string $wer): array {
        $s = self::eins($id);
        $v = self::eins($von);
        if (!$s || !$v || !self::gleicherPatient($s, $v)) throw new \InvalidArgumentException('Voruntersuchung nicht gefunden.');
        if ($s['art'] !== $v['art']) throw new \InvalidArgumentException('Die Voruntersuchung war eine andere Untersuchungsart.');
        $alt = self::befund($k, $v);
        $neu = self::befund($k, $s);
        return self::befundSpeichern($k, $id, ['organe' => $alt['organe'], 'werte' => $neu['werte'], 'beurteilung' => $alt['beurteilung'], 'hand' => $alt['hand']], $wer);
    }

    /**
     * Neuer Befund zu übernommenen Bildern: legt eine neue Untersuchung der gewählten Art für denselben Patienten an und kopiert die
     * Bilder dorthin (die Übernahme selbst bleibt unverändert). Mit gültigem Kontext aus T2med lässt sich der Befund übertragen; ohne
     * bekommt die neue Untersuchung den Kontext beim nächsten Aufruf des Patienten aus T2med (kontextAnhaengen). Die kopierten Bilder
     * gelten als abgelegt (sie liegen schon im alten Bilderordner).
     */
    public static function ausUebernahme(int $von, string $art, string $wer, string $kontext = '', ?int $jetzt = null): int {
        $v = self::eins($von);
        if (!$v || $v['quelle'] !== 'import') throw new \InvalidArgumentException('Übernommene Untersuchung nicht gefunden.');
        if ($v['vorname'] === '' && $v['nachname'] === '' || $v['geburtsdatum'] === '')
            throw new \InvalidArgumentException('Name oder Geburtsdatum fehlen noch. Bitte den Patienten einmal aus T2med in Sono öffnen; dann werden sie ergänzt.');
        $bilder = array_values(array_filter(self::bilder($von), static fn(array $b): bool => self::datei($b) !== null));
        if (!$bilder) throw new \InvalidArgumentException('Zu dieser Übernahme gibt es keine lesbaren Bilder.');
        $patient = ['pid' => $v['pid'], 'nummer' => $v['nummer'], 'name' => $v['name'], 'vorname' => $v['vorname'], 'nachname' => $v['nachname'],
            'geburtsdatum' => $v['geburtsdatum'], 'geschlecht' => $v['geschlecht']];
        $id = self::anlegen($patient, $art, 0, $kontext !== '' ? 't2med' : 'hand', $wer, $kontext, $jetzt);
        $ziel = self::ordner($id);
        if (!is_dir($ziel) && !@mkdir($ziel, 0700, true)) throw new \RuntimeException('Ordner für die Bilder lässt sich nicht anlegen.');
        $pdo = Speicher::pdo();
        $neu = $pdo->prepare('INSERT INTO bilder (studie, nr, art, datei, film, sop, zeit, pdf, abgelegt, breite, hoehe) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, ?, ?)');
        foreach ($bilder as $b) {
            foreach (['voll', 'klein', 'film'] as $teil) {
                $quelle = $teil === 'film' && $b['film'] === '' ? null : self::datei($b, $teil);
                if ($quelle !== null) { copy($quelle, $ziel . '/' . basename($quelle)); @chmod($ziel . '/' . basename($quelle), 0600); }
            }
            $neu->execute([$id, (int)$b['nr'], (string)$b['art'], (string)$b['datei'], (string)$b['film'], '', (int)$b['zeit'], (int)$b['breite'], (int)$b['hoehe']]);
        }
        $pdo->prepare("UPDATE studien SET status = 'befund', bilder_zeit = ? WHERE id = ?")->execute([(int)$v['bilder_zeit'], $id]);
        return $id;
    }

    /** Neuer Start aus T2med: offene Untersuchungen dieses Patienten bekommen den frischen Kontext (für die Übertragung). */
    public static function kontextAnhaengen(array $patient, string $kontext, ?int $jetzt = null): int {
        $nummer = (string)($patient['nummer'] ?? '');
        $pid = (string)($patient['pid'] ?? '');
        if ($nummer === '' && $pid === '') return 0;
        $s = Speicher::pdo()->prepare("UPDATE studien SET kontext = ?, pid = CASE WHEN pid = '' THEN ? ELSE pid END WHERE status IN ('warteliste', 'bilder', 'befund') AND ((? != '' AND nummer = ?) OR (? != '' AND pid = ?))");
        $s->execute([$kontext, $pid, $nummer, $nummer, $pid, $pid]);
        return $s->rowCount();
    }

    /** Untersuchung ohne Auftrag (Bilder kamen direkt vom Gerät) einem Patienten aus T2med zuordnen. */
    public static function patientSetzen(int $id, array $patient, string $kontext): void {
        $s = self::eins($id);
        if (!$s || !in_array($s['status'], self::OFFEN, true)) throw new \InvalidArgumentException('Untersuchung nicht gefunden.');
        Speicher::pdo()->prepare('UPDATE studien SET pid = ?, nummer = ?, name = ?, vorname = ?, nachname = ?, geburtsdatum = ?, geschlecht = ?, kontext = ? WHERE id = ?')
            ->execute([(string)$patient['pid'], (string)$patient['nummer'], (string)$patient['name'], (string)$patient['vorname'], (string)$patient['nachname'], (string)$patient['geburtsdatum'], (string)$patient['geschlecht'], $kontext, $id]);
    }

    /** Hinweise für die Morgenübersicht der Startseite. */
    public static function hinweise(\PraxisherzModul $k): array {
        $aus = [];
        if ($k->recht('befund')) {
            $n = self::zaehler()['befunden'];
            if ($n > 0) $aus[] = ['titel' => $n === 1 ? '1 Sono-Befund offen' : $n . ' Sono-Befunde offen', 'text' => $n === 1 ? 'Eine Untersuchung wartet auf den Befund.' : $n . ' Untersuchungen warten auf den Befund.', 'marke' => '', 'stufe' => 'warn', 'zahl' => $n, 'link' => '/sono/'];
            $f = (int)Speicher::pdo()->query("SELECT COUNT(*) FROM studien WHERE fehler != '' AND status IN ('bilder', 'befund')")->fetchColumn();
            if ($f > 0) $aus[] = ['titel' => 'Sono: Übertragung fehlgeschlagen', 'text' => 'Eine Übertragung an T2med ist fehlgeschlagen.', 'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => $f, 'link' => '/sono/'];
        }
        if ($k->istAdmin()) {
            $d = Geraete::dienst();
            if (!empty($d['stau'])) $aus[] = ['titel' => 'Sono: Bilder warten', 'text' => 'Empfangene Bilder warten, der Server kann gerade nicht speichern (Festplatte voll?).', 'marke' => 'Speicher', 'stufe' => 'err', 'zahl' => 1, 'link' => '/sono/einstellungen#zustand'];
            if (Geraete::liste(true) && empty($d['laeuft'])) $aus[] = ['titel' => 'Sono: Empfang läuft nicht', 'text' => 'Der Empfang für die Sonogeräte läuft nicht.', 'marke' => 'Dienst', 'stufe' => 'err', 'zahl' => 1, 'link' => '/sono/einstellungen#zustand'];
        }
        return $aus;
    }
}
