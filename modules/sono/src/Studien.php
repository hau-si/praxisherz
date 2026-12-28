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
    public const ZEITEN = ['tag' => 'Tag', 'woche' => 'Woche', 'monat' => 'Monat', 'jahr' => 'Jahr', 'alle' => 'Alle'];
    public const STAENDE = ['alle' => 'Alle', 'offen' => 'Offen', 'fertig' => 'Erledigt', 'import' => 'Importiert'];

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
        // Erledigte zählen wie die Liste: nur die letzten LISTE_TAGE
        $f = Speicher::pdo()->prepare("SELECT COUNT(*) FROM studien s WHERE s.status = 'uebertragen' AND " . self::DATUM_SQL . ' >= CAST(? AS INTEGER)');
        $f->execute([time() - self::LISTE_TAGE * 86400]);
        $z['fertig'] = (int)$f->fetchColumn();
        foreach (Speicher::pdo()->query('SELECT status, COUNT(*) AS n FROM studien GROUP BY status')->fetchAll() as $r) {
            if (in_array($r['status'], self::OFFEN, true)) $z['offen'] += (int)$r['n'];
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
            // Abschnitte, die es beim Vorbefund noch nicht gab (z. B. Darm), beginnen wie sonst mit dem Normalbefund
            if (is_array($b) && ($b['art'] ?? '') === $s['art'] && is_array($b['organe'] ?? null)) $b['organe'] += Bausteine::normalbefund($s['art'], (string)$s['geschlecht'])['organe'];
            if (is_array($b) && ($b['art'] ?? '') === $s['art']) return ['id' => (int)$v['id'], 'zeit' => (int)($v['bilder_zeit'] ?: $v['erstellt']), 'befund' => Bausteine::pruefen($s['art'], $b, (string)$s['geschlecht'], true)];
        }
        return null;
    }

    /** Gespeicherter Befund zur heutigen Untersuchungsart (nach einem Wechsel der Art liegt der frühere unter „andere“) oder null. */
    private static function gespeichert(\PraxisherzModul $k, array $s): ?array {
        if ($s['befund'] === '') return null;
        try {
            $b = json_decode($k->entschluesseln($s['befund'], 'befund'), true);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($b)) return null;
        if (($b['art'] ?? '') === $s['art']) return $b;
        $a = $b['andere'][$s['art']] ?? null;
        return is_array($a) && ($a['art'] ?? '') === $s['art'] ? $a : null;
    }

    /** Eigene Angaben des Programms, die nie aus dem Browser kommen: gesetztes Procedere, noch zu prüfender alter Vorschlag, zuletzt entfernte Herde,
     *  von Hand eingetragener Text, der einem Vorschlag gleicht (proc_eigen), zuletzt gezeigter Vorschlag der Beurteilung (beu_teil), Seite des letzten Speicherns (fenster). */
    private static function intern(array $roh): array {
        $text = static fn(string $n): string => is_string($roh[$n] ?? null) ? $roh[$n] : '';
        return ['proc_eigen' => $text('proc_eigen'), 'beu_teil' => $text('beu_teil'), 'fenster' => $text('fenster'), 'proc_auto' => is_string($roh['proc_auto'] ?? null) ? $roh['proc_auto'] : '', 'proc_pruefen' => is_string($roh['proc_pruefen'] ?? null) ? $roh['proc_pruefen'] : '',
            'weg' => is_array($roh['weg']['herde'] ?? null) ? ['herde' => $roh['weg']['herde'], 'proc_auto' => (string)($roh['weg']['proc_auto'] ?? '')] : null];
    }

    /** Versicherung im Verzeichnis der Basis => [Art der Leistung, Name]. HZV zählt zur Kasse: dieselben Ziffern (Angabe des Nutzers 23.12.2026). */
    public const VERSICHERUNG = ['privat' => ['privat', 'Privat'], 'gesetzlich' => ['kasse', 'Kasse'], 'hzv' => ['kasse', 'Kasse (HZV)']];

    /** Versicherung laut Verzeichnis: nur mit Patientennummer und passendem Geburtsdatum, sonst '' (auch ohne Verzeichnis oder ohne Angabe). */
    public static function versichert(array $s): string {
        if (self::nummerGleich((string)$s['nummer']) === '' || (string)$s['geburtsdatum'] === '') return '';
        $v = \PraxisherzPatienten::verzeichnis();
        try { $e = $v && method_exists($v, 'sicher') ? $v::sicher($s) : null; } catch (\PDOException) { return ''; }
        if (!$e || (string)$e['nummer'] === '' || (string)$e['geburt'] === '') return '';
        $w = (string)($e['versicherung'] ?? '');
        return isset(self::VERSICHERUNG[$w]) ? $w : '';
    }

    /**
     * Befund einer Untersuchung: gespeicherter Stand; sonst bei offenen Untersuchungen der Vorbefund des Patienten zur selben Untersuchungsart
     * (Schlüssel `vor` = ['id', 'zeit'], ohne dessen Messwerte), sonst der Normalbefund. Messwerte vom Gerät werden ergänzt, solange dort nichts von Hand steht.
     * Aus dem Vorbefund kommen nie von selbst: Procedere, eine von Hand geschriebene Beurteilung, Maße und Merkmale von Herden – die zeigt die Seite als „zuletzt“.
     */
    public static function befund(\PraxisherzModul $k, array $s): array {
        $offen = in_array($s['status'], self::OFFEN, true);
        $b = self::gespeichert($k, $s);
        $neu = $offen && $b === null;
        $intern = self::intern($b ?? []);
        $vor = null;
        $altLeistung = null;
        if ($b === null) {
            $b = Bausteine::normalbefund($s['art'], (string)$s['geschlecht']);
            $alt = $offen ? self::vorbefund($k, $s) : null;
            if ($alt) {
                $b = ['organe' => $alt['befund']['organe'] ?? [], 'werte' => [], 'schall' => 'gut', 'herde' => Herde::fuerHeute($alt['befund']['herde'], $alt['zeit'])];
                $vor = ['id' => $alt['id'], 'zeit' => $alt['zeit']];
                $altLeistung = is_array($alt['befund']['leistung'] ?? null) ? $alt['befund']['leistung'] : null;
            }
        }
        $b = Bausteine::pruefen($s['art'], $b, (string)$s['geschlecht'], true) + $intern;
        if ($offen) $b = self::abgleich($s, $b);
        if ($vor) $b['vor'] = $vor;
        // Kasse oder Privat vorbelegen, solange noch nichts gespeichert ist: zuerst laut Verzeichnis, sonst wie bei der letzten Untersuchung desselben
        // Patienten (beides sichtbar markiert); Ziffern aus der heutigen Vorbelegung der Untersuchungsart. Eine gespeicherte Wahl bleibt immer stehen.
        $b['leistung_verz'] = $offen ? self::versichert($s) : '';
        $verz = $neu && $b['leistung_verz'] !== '';
        $la = $verz ? self::VERSICHERUNG[$b['leistung_verz']][0] : (string)($altLeistung['art'] ?? '');
        if ($la !== '' && isset(Bausteine::LEISTUNG_ARTEN[$la])) {
            $seite = isset(Bausteine::SEITEN[$altLeistung['seite'] ?? '']) ? (string)$altLeistung['seite'] : 're';
            $vorlage = Bausteine::vorlage($s['art'], (string)$s['geschlecht']);
            $text = Bausteine::leistungText($vorlage, $la, $seite);
            if ($text !== '' || $verz) { $b['leistung'] = ['art' => $la, 'seite' => $seite, 'text' => $text]; $b['leistung_vor'] = !$verz; }
            // Ziffern mit Seite, ohne Klick vorbelegt: Die Seite steht erst fest, wenn jemand hingesehen hat
            if ($verz && str_contains((string)$vorlage['leistung'][$la], '{seite}')) $b['leistung_seite_pruefen'] = true;
        }
        $g = (int)$s['geraet'] ? Geraete::eins((int)$s['geraet']) : null;
        if ($g && $s['status'] !== 'uebertragen') {
            $vonHand = static fn($ziel): bool => !empty($b['werte'][$ziel]) && empty($b['werte'][$ziel]['g']);
            foreach (Messwerte::fuerStudie((int)$s['id'], $g['profil']) as $ziel => $w) if (!$vonHand($ziel)) $b['werte'][$ziel] = ['w' => $w, 'g' => true];
            // Einheit unklar: nicht übernehmen, sondern am Befund nachfragen, bis jemand den Wert bestätigt oder selbst eingetragen hat. So lange steht dort auch
            // kein anderer Wert des Geräts (frühere Messung, vor der Prüfung der Einheiten Gespeichertes); die frühere Messung steht zur Wahl.
            $b['werte_offen'] = array_filter(Messwerte::offeneEinheiten((int)$s['id'], $g['profil']), static fn($ziel) => !$vonHand($ziel), ARRAY_FILTER_USE_KEY);
            $b['werte'] = array_diff_key($b['werte'], $b['werte_offen']);
        }
        return $b;
    }

    /** Kennung des gespeicherten Befunds (ändert sich mit jedem Speichern): steht im Formular, damit zwei Fenster sich nicht still überschreiben. */
    public static function standKennung(array $s): string { return $s['befund'] === '' ? 'leer' : substr(hash('sha256', (string)$s['befund']), 0, 16); }

    /** Passt das abgeschickte Formular noch zum gespeicherten Befund? Ja, wenn der Stand stimmt oder dieselbe Seite zuletzt gespeichert hat. */
    public static function standPasst(\PraxisherzModul $k, array $s, array $f): bool {
        if (!is_string($f['stand'] ?? null) || hash_equals(self::standKennung($s), $f['stand'])) return true;
        $von = self::intern(self::gespeichert($k, $s) ?? [])['fenster'];
        return $von !== '' && is_string($f['fenster'] ?? null) && hash_equals($von, $f['fenster']);
    }
    public const ANDERES_FENSTER = 'Der Befund wurde in einem anderen Fenster geändert. Bitte die Seite neu laden; hier Geändertes ist noch nicht gespeichert.';

    /** Teile des Procedere: von Hand Geschriebenes und Übernommenes stehen durch „; “ getrennt. */
    public static function teile(string $t): array { return array_values(array_filter(array_map('trim', explode(';', $t)), static fn($x) => $x !== '')); }
    private static function ohneTeil(string $t, string $weg): string {
        if ($weg === '' || !in_array($weg, self::teile($t), true)) return $t;
        return implode('; ', array_diff(self::teile($t), [$weg]));
    }

    /** Text des dringlichsten gültig übernommenen Vorschlags ('' = keiner). */
    private static function dringlichster(array $herde): string {
        $t = '';
        $r = -1;
        foreach ($herde as $h) if (!empty($h['tirads']['gueltig']) && (int)$h['tirads']['rang'] > $r) { $r = (int)$h['tirads']['rang']; $t = (string)$h['tirads']['text']; }
        return $t;
    }

    /**
     * Übernahmen prüfen: Liefern die heutigen Angaben (oder geänderte Grenzwerte) eine andere Stufe oder einen anderen Vorschlag, gilt die
     * Übernahme nicht mehr – auch nicht, wenn die Angabe zurückgestellt wird – und das damals gesetzte Procedere verschwindet.
     * Von Hand Geschriebenes bleibt; steht der alte Vorschlag noch darin, fragt die Seite vor dem Übertragen nach.
     */
    private static function abgleich(array $s, array $b): array {
        $einst = null;
        $vorlage = Bausteine::vorlage($s['art'], (string)$s['geschlecht']);
        foreach ($b['herde'] as &$h) {
            if (empty($h['tirads']['gueltig'])) continue;
            $einst ??= Tirads::einstellung();
            $e = $einst['an'] ? Tirads::imBefund($vorlage, $b, $h, $einst) : null;
            if (!$e || !$e['vorschlag'] || $e['stufe'] !== (int)$h['tirads']['stufe'] || $e['vorschlag']['text'] !== $h['tirads']['text']) $h['tirads']['gueltig'] = false;
        }
        unset($h);
        $auto = self::dringlichster($b['herde']);
        $alt = $b['proc_auto'];
        if ($b['proc_eigen'] !== '' && !in_array($b['proc_eigen'], self::teile($b['procedere']), true)) $b['proc_eigen'] = '';
        if ($alt !== $auto) {
            // Stand derselbe Text schon von Hand da, bleibt er stehen (und wird vor dem Übertragen nachgefragt)
            $ohne = $alt === $b['proc_eigen'] ? $b['procedere'] : self::ohneTeil($b['procedere'], $alt);
            if ($ohne !== $b['procedere']) $b['procedere'] = $auto === '' || in_array($auto, self::teile($ohne), true) ? $ohne : ($ohne === '' ? $auto : $ohne . '; ' . $auto);
            if ($alt !== '') $b['proc_pruefen'] = $alt;
            $b['proc_auto'] = $auto;
        }
        if (!str_contains($b['procedere'], $b['proc_pruefen'])) $b['proc_pruefen'] = '';   // steht nicht mehr da: nichts mehr zu prüfen
        return self::beurteilungNachfuehren($vorlage, $b);
    }

    /**
     * Vorschlag der Beurteilung neu bilden. Hat die Ärztin/der Arzt etwas ergänzt und steht der bisherige Vorschlag noch unverändert im Text,
     * wird genau dieser Teil gegen den neuen getauscht; der eigene Text bleibt. Wurde im Vorschlag selbst geändert, bleibt alles stehen (siehe veraltet()).
     */
    private static function beurteilungNachfuehren(array $vorlage, array $b): array {
        $neu = Bausteine::beurteilung($vorlage, $b);
        if (!$b['hand']) $b['beurteilung'] = $neu;
        elseif ($b['beu_teil'] !== '' && $neu !== '' && $neu !== $b['beu_teil'] && ($wo = mb_strpos($b['beurteilung'], $b['beu_teil'])) !== false) {
            $t = mb_substr($b['beurteilung'], 0, $wo) . $neu . mb_substr($b['beurteilung'], $wo + mb_strlen($b['beu_teil']));
            if (mb_strlen($t) <= 2000) $b['beurteilung'] = $t;
        }
        $b['beu_teil'] = $neu;
        return $b;
    }

    /**
     * Stufen und Maße in einer von Hand geschriebenen Beurteilung, die zu keinem heutigen Herd passen (z. B. noch die alte Stufe).
     * „zuletzt 12 × 9 × 10 mm“ ist erlaubt. @return list<string>
     */
    public static function veraltet(array $b): array {
        if (!$b['hand'] || (!$b['herde'] && empty($b['weg']))) return [];
        $aus = [];
        $masse = array_map(static fn($h) => array_map([Herde::class, 'zahl'], array_values(array_filter([$h['a'], $h['b'], $h['c']], static fn($x) => $x !== ''))), $b['herde']);
        $stufen = array_filter(array_map([Tirads::class, 'stufe'], $b['herde']));
        $frueher = '/(zuletzt|früher|zuvor|vorher|damals|vormals|bisher|voruntersuchung|vorbefund|im vergleich zu|\bvom \d)[^.;]{0,30}$/iu';
        foreach (preg_split('/(?<=[.!?;])\s+|\R/u', $b['beurteilung']) ?: [] as $satz) {
            preg_match_all('/TIRADS\D{0,8}([1-5])\b|(?<![\d,.])\d+(?:[.,]\d+)?(?:\s*(?:mm)?\s*[×xX*]\s*\d+(?:[.,]\d+)?){1,2}\s*mm/u', $satz, $treffer, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($treffer as $m) {
                if (preg_match($frueher, substr($satz, 0, $m[0][1]))) continue;
                if (isset($m[1]) && $m[1][1] >= 0) {
                    if (!in_array((int)$m[1][0], $stufen, true)) $aus[] = 'EU-TIRADS ' . $m[1][0];
                } elseif (preg_match('/knoten|zyste|herd|raumforderung|hämangiom|polyp|myom|TIRADS/iu', $satz)) {   // Maße eines Organs gehen hier nichts an
                    preg_match_all('/\d+(?:[.,]\d+)?/', $m[0][0], $z);
                    $z = array_map(static fn($x) => (float)str_replace(',', '.', $x), $z[0]);
                    foreach ($masse as $da) {
                        foreach ($z as $x) { $i = array_search($x, $da, false); if ($i === false) continue 2; unset($da[$i]); }
                        continue 2;   // passt zu diesem Herd
                    }
                    $aus[] = $m[0][0];
                }
            }
        }
        return array_values(array_unique($aus));
    }
    /** Hinweis an der Beurteilung oder ''. */
    public static function veraltetText(array $b): string {
        $v = self::veraltet($b);
        return $v ? 'In Ihrer Beurteilung steht noch „' . implode('“, „', $v) . '“. Das passt zu keinem Herd von heute.' : '';
    }

    /** Was vor dem Übertragen noch einmal gezeigt wird ('' = nichts): verfallene Übernahmen, ungewöhnliche oder nicht lesbare Maße, alter Vorschlag im Procedere, alte Angaben in der Beurteilung. */
    public static function frage(array $s, array $b): string {
        $t = [];
        foreach ($b['herde'] as $h) {
            $name = Herde::titel($h, $b['herde']);
            if (($u = Herde::ungewoehnlich($s['art'], $h)) !== '') $t[] = $name . ': ' . $u;
            if (($u = Herde::unlesbar($h)) !== '') $t[] = $name . ': ' . $u;
            // Mit einer von Hand gewählten Stufe ist die Frage nach der Stufe beantwortet
            if ($h['hand'] === '' && is_array($h['tirads']) && empty($h['tirads']['gueltig'])) $t[] = $name . ': geändert, Stufe und Vorschlag nicht neu übernommen.';
        }
        if ($b['proc_pruefen'] !== '' && str_contains($b['procedere'], $b['proc_pruefen'])) $t[] = 'Im Procedere steht noch der frühere Vorschlag.';
        if (($v = self::veraltetText($b)) !== '') $t[] = $v;
        return implode(' ', $t);
    }
    public static function frageKennung(string $frage): string { return $frage === '' ? '' : substr(hash('sha256', $frage), 0, 16); }

    /** Hinweis des letzten Speicherns für die Seite (z. B. „Übernehmen“ passte nicht mehr zu den Angaben). */
    public static string $hinweis = '';
    /** Bestätigung, bei der alles richtig gelaufen ist (nicht als Fehler zeigen). */
    public static string $info = '';

    /**
     * Befund speichern. $eingabe kommt aus dem Browser; der Stand der letzten Untersuchung und Übernahmen kommen immer vom Server.
     * $tun (je ein Klick): 'normal' => true, 'neu' => 'o1:knoten', 'weg' => 'h1', 'best' => 'h1', 'tirads' => 'h1:<Kennung>', 'vor_beu' => true, 'vor_proc' => true,
     * 'abstand' => 'm6' | 'w6' | 'keine' (Kontrolle im Procedere, Recall::klick).
     * Nur vom Programm selbst: 'staende' => [Kennung => Stand für den Vergleich], 'herde' => Herde einer anderen Voruntersuchung (uebernehmen), 'fenster'.
     */
    public static function befundSpeichern(\PraxisherzModul $k, int $id, array $eingabe, string $wer, ?int $jetzt = null, array $tun = []): array {
        $jetzt ??= time();
        self::$hinweis = self::$info = '';
        $s = self::eins($id);
        if (!$s) throw new \InvalidArgumentException('Untersuchung nicht gefunden.');
        if ($s['status'] === 'uebertragen') throw new \InvalidArgumentException('Die Untersuchung ist schon übertragen und lässt sich nicht mehr ändern.');
        if ($s['status'] === 'abgebrochen') throw new \InvalidArgumentException('Die Untersuchung ist abgebrochen.');
        $sex = (string)$s['geschlecht'];
        $vorlage = Bausteine::vorlage($s['art'], $sex);
        $roh = self::gespeichert($k, $s);
        $alt = Bausteine::pruefen($s['art'], $roh ?? [], $sex, true) + self::intern($roh ?? []);
        $zuletzt = null;
        $vorige = static function () use (&$zuletzt, $k, $s): ?array { return $zuletzt ??= self::vorbefund($k, $s); };
        if (!empty($tun['normal'])) {
            $n = Bausteine::normalbefund($s['art'], $sex);
            $eingabe = ['organe' => $n['organe'], 'herde' => [], 'lk' => '', 'dx_aus' => []] + $eingabe;
        }
        // Schon vorhandene Herde bleiben, auch wenn ihr Abschnitt inzwischen anders heißt: aus dem Befund, eben entfernte (Rückgängig), aus der Voruntersuchung
        $da = array_column($alt['herde'], null, 'id') + array_column($alt['weg']['herde'] ?? [], null, 'id') + ($tun['herde'] ?? []);
        if (array_diff(array_filter(array_column(is_array($eingabe['herde'] ?? null) ? $eingabe['herde'] : [], 'id'), 'is_string'), array_keys($da)) && ($v = $vorige())) $da += array_column($v['befund']['herde'], null, 'id');
        $b = Bausteine::pruefen($s['art'], $eingabe, $sex, false, $da);
        $b['beu_teil'] = is_string($eingabe['beu_teil'] ?? null) ? $eingabe['beu_teil'] : $alt['beu_teil'];
        $b['proc_eigen'] = $alt['proc_eigen'];
        $b['fenster'] = is_string($tun['fenster'] ?? null) && preg_match('/^[0-9a-f]{12}$/D', $tun['fenster']) ? $tun['fenster'] : '';
        // Stand der letzten Untersuchung, Übernahme und „von Hand gewählt“ vom Server dazusetzen
        $bekannt = array_column($alt['weg']['herde'] ?? [], null, 'id');
        $wieder = false;
        foreach ($b['herde'] as $h) if (isset($bekannt[$h['id']]) && !in_array($h['id'], array_column($alt['herde'], 'id'), true)) $wieder = true;
        $bekannt = array_column($alt['herde'], null, 'id') + $bekannt;
        foreach ($b['herde'] as &$h) {
            $a = $bekannt[$h['id']] ?? null;
            if ($a && ($a['organ'] !== $h['organ'] || $a['art'] !== $h['art'])) $a = null;
            $link = $h['link'] ?? null;
            unset($h['link']);
            if ($link !== null) {
                if (($a['vor']['id'] ?? '') === $link) $h['vor'] = $a['vor'];
                elseif ($v = $vorige()) foreach ($v['befund']['herde'] as $x) if ($x['id'] === $link && Herde::vergleichbar($x, $h)) $h['vor'] = Herde::stand($x, $v['zeit']);
            }
            if (isset($tun['staende'][$h['id']])) $h['vor'] = $tun['staende'][$h['id']];
            $h['tirads'] = $a['tirads'] ?? null;
            if ($h['hand'] !== '') $h['hand_von'] = $a && $a['hand'] === $h['hand'] && $a['hand_von'] ? $a['hand_von'] : ['wer' => mb_substr($wer, 0, 80), 'zeit' => $jetzt];
        }
        unset($h);
        $b['proc_auto'] = $wieder && $alt['proc_auto'] === '' ? ($alt['weg']['proc_auto'] ?? '') : $alt['proc_auto'];
        $b['proc_pruefen'] = $alt['proc_pruefen'];
        $b['weg'] = $alt['weg'];
        if (is_string($tun['weg'] ?? null)) $b['herde'] = array_values(array_filter($b['herde'], static fn($h) => $h['id'] !== $tun['weg']));
        if (array_diff(array_column($alt['herde'], 'id'), array_column($b['herde'], 'id'))) $b['weg'] = ['herde' => $alt['herde'], 'proc_auto' => $alt['proc_auto']];
        if (is_string($tun['neu'] ?? null)) {
            [$organ, $was] = array_pad(explode(':', $tun['neu'], 2), 2, '');
            foreach ($vorlage['organe'] as $o) {
                if ($o['id'] !== $organ || !in_array($was, Herde::arten($s['art'], $o['name']), true)) continue;
                if (count($b['herde']) >= Herde::MAX) throw new \InvalidArgumentException('Mehr als ' . Herde::MAX . ' Herde sind nicht vorgesehen.');
                $neu = Herde::neu($b['herde'], $organ, $was, array_merge(self::kennungen($k, $s), array_column($b['weg']['herde'] ?? [], 'id')));
                $neu['sd'] = Herde::schilddruese($s['art'], $neu, $o['name']);
                $b['herde'][] = $neu;
                $b['organe'][$organ]['c'] = Herde::normalWeg($o, $b['organe'][$organ]['c'], $was);
            }
        }
        foreach ($b['herde'] as &$h) if (($tun['best'] ?? '') === $h['id']) $h['best'] = Herde::masseKennung($h);
        unset($h);
        if (!empty($tun['vor_beu']) && ($v = $vorige())) { $b['beurteilung'] = $v['befund']['beurteilung']; $b['hand'] = true; $b['beu_teil'] = ''; }
        if (!empty($tun['vor_proc']) && ($v = $vorige())) {
            $p = $b['procedere'];
            foreach (self::teile((string)$v['befund']['procedere']) as $t) $p = Recall::ohneGleiche($p, $t, $s);
            $neu = self::procDazu($p, (string)$v['befund']['procedere']);
            if ($neu !== $p || $p === $b['procedere']) $b['procedere'] = $neu;   // zu lang: alles bleibt, wie es war
        }
        if (is_string($tun['abstand'] ?? null)) {
            $neu = Recall::klick($s, $b, $tun['abstand']);
            if ($neu === null) self::$hinweis = self::procVoll(); else $b = $neu;
        }
        $b = self::abgleich($s, $b);
        if (is_string($tun['tirads'] ?? null)) $b = self::tiradsUebernehmen($s, $vorlage, $b, $tun['tirads'], $wer, $jetzt);
        $b = self::beurteilungNachfuehren($vorlage, $b);
        if (!empty($tun['normal']) && $b['hand'] && !str_contains($b['beurteilung'], $b['beu_teil'])) self::$info = 'Alles auf normal gesetzt. Ihre eigene Beurteilung steht noch da; „Wieder vorschlagen lassen“ setzt den Normaltext ein.';
        // Befund einer anderen Untersuchungsart (nach einem Wechsel) aufheben: zurückgewechselt steht er wieder da
        $andere = [];
        if ($s['befund'] !== '') {
            try {
                $x = json_decode($k->entschluesseln($s['befund'], 'befund'), true);
                if (is_array($x)) {
                    $andere = is_array($x['andere'] ?? null) ? $x['andere'] : [];
                    if (($x['art'] ?? '') !== $s['art'] && isset(Bausteine::ARTEN[$x['art'] ?? ''])) { $y = $x; unset($y['andere']); $andere[$x['art']] = $y; }
                    unset($andere[$s['art']]);
                }
            } catch (\Throwable) { /* nicht lesbar: nichts aufzuheben */ }
        }
        $status = $s['status'] === 'bilder' || $s['status'] === 'warteliste' ? 'befund' : $s['status'];
        Speicher::pdo()->prepare('UPDATE studien SET befund = ?, befund_von = ?, befund_zeit = ?, status = ? WHERE id = ?')
            ->execute([$k->verschluesseln((string)json_encode($b + ['art' => $s['art']] + ($andere ? ['andere' => $andere] : []), JSON_UNESCAPED_UNICODE), 'befund'), mb_substr($wer, 0, 80), $jetzt, $status, $id]);
        return $b;
    }

    /** Kennungen aller Herde früherer Untersuchungen: Eine Kennung meint über alle Untersuchungen hinweg denselben Herd und wird nie neu vergeben. */
    private static function kennungen(\PraxisherzModul $k, array $s): array {
        $aus = [];
        foreach (self::vorher($s, 100) as $v) if ($v['art'] === $s['art']) array_push($aus, ...array_column(self::gespeichert($k, $v)['herde'] ?? [], 'id'));
        return $aus;
    }

    private static function procVoll(): string { return 'Das Procedere ist voll (höchstens ' . Bausteine::PROCEDERE_MAX . ' Zeichen). Bitte erst kürzen.'; }

    private static function procDazu(string $alt, string $neu): string {
        if ($neu === '' || in_array($neu, self::teile($alt), true)) return $alt;
        $t = $alt === '' ? $neu : rtrim($alt, " ;") . '; ' . $neu;
        if (mb_strlen($t) > Bausteine::PROCEDERE_MAX) { self::$hinweis = self::procVoll(); return $alt; }
        return $t;
    }

    /** „Übernehmen“ im Ergebniskasten: gilt nur für genau das gezeigte Ergebnis. Das Procedere bekommt den dringlichsten übernommenen Vorschlag. */
    private static function tiradsUebernehmen(array $s, array $vorlage, array $b, string $was, string $wer, int $jetzt): array {
        [$id, $kennung] = array_pad(explode(':', $was, 2), 2, '');
        $einst = Tirads::einstellung();
        if (!$einst['an']) { self::$hinweis = 'Der TIRADS-Rechner ist ausgeschaltet.'; return $b; }
        foreach ($b['herde'] as $i => $h) {
            if ($h['id'] !== $id) continue;
            $e = Tirads::imBefund($vorlage, $b, $h, $einst);
            if (!$e['vorschlag'] || !hash_equals($e['kennung'], $kennung)) { self::$hinweis = 'Die Angaben haben sich gerade geändert. Bitte das neue Ergebnis ansehen und dann übernehmen.'; return $b; }
            $neu = $b;
            $neu['herde'][$i]['tirads'] = Tirads::uebernahme($h, $b['lk'], $e, $wer, $jetzt, $einst);
            $auto = self::dringlichster($neu['herde']);
            // Steht derselbe Text schon da, ohne dass ihn eine Übernahme gesetzt hat, gehört er der Ärztin/dem Arzt und bleibt später stehen
            if (!in_array($auto, [$b['proc_auto'], $b['proc_pruefen']], true) && in_array($auto, self::teile($b['procedere']), true)) $neu['proc_eigen'] = $auto;
            $p = $b['procedere'];
            foreach ([$b['proc_auto'], $b['proc_pruefen']] as $weg) if ($weg !== $neu['proc_eigen']) $p = self::ohneTeil($p, $weg);
            if ($auto !== $neu['proc_eigen']) $p = Recall::ohneGleiche($p, $auto, $s);   // angeklickte Kontrolle mit anderem Abstand: der Vorschlag tritt an ihre Stelle
            $neu['procedere'] = self::procDazu($p, $auto);
            if (!in_array($auto, self::teile($neu['procedere']), true)) return $b;   // passt nicht mehr hinein (Hinweis steht)
            $neu['proc_auto'] = $auto;
            if ($b['proc_pruefen'] === $auto || !in_array($b['proc_pruefen'], self::teile($neu['procedere']), true)) $neu['proc_pruefen'] = '';
            return $neu;
        }
        return $b;
    }

    /** Nächste offene Untersuchung für „Akte und nächste“: in der Reihenfolge der Liste links, zuerst die unter dieser, dann von vorn; nur mit Bildern oder begonnenem Befund. 0 = keine. */
    public static function naechste(int $id): int {
        $vor = $nach = 0;
        $da = false;
        foreach (self::liste('offen') as $z) {
            if ((int)$z['id'] === $id) { $da = true; continue; }
            if ($z['status'] === 'warteliste') continue;
            if ($da) { $nach = (int)$z['id']; break; }
            $vor = $vor ?: (int)$z['id'];
        }
        return $nach ?: $vor;
    }

    /** Art der Untersuchung ändern (der Befund beginnt dann mit dem Normalbefund der neuen Art; beim Zurückwechseln steht der bisherige wieder da). */
    public static function artSetzen(int $id, string $art): void {
        $s = self::eins($id);
        if (!$s || !isset(Bausteine::ARTEN[$art])) throw new \InvalidArgumentException('Untersuchung nicht gefunden.');
        if (!in_array($s['status'], self::OFFEN, true)) throw new \InvalidArgumentException('Die Untersuchung lässt sich nicht mehr ändern.');
        if ($s['art'] === $art) return;
        Speicher::pdo()->prepare("UPDATE studien SET art = ?, status = CASE WHEN status = 'befund' THEN 'bilder' ELSE status END WHERE id = ?")->execute([$art, $id]);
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
        return array_values(array_filter($q->fetchAll(), static fn(array $x): bool => !self::anderePerson($s, $x)));
    }

    /** Gleiche Nummer, aber klar jemand anderes (Nummer neu vergeben, Verzeichnis der Basis)? method_exists: ältere Basis. */
    private static function anderePerson(array $a, array $b): bool {
        \PraxisherzPatienten::verzeichnis();
        if (!method_exists('Praxisherz\\Core\\Verzeichnis', 'anderePerson')) return false;
        $p = static fn(array $s): array => ['vorname' => (string)($s['vorname'] ?? ''), 'nachname' => (string)($s['nachname'] ?? '') !== '' ? (string)$s['nachname'] : (string)($s['name'] ?? ''), 'geburt' => (string)($s['geburtsdatum'] ?? '')];
        return \Praxisherz\Core\Verzeichnis::anderePerson($p($a), $p($b));
    }

    /** Gehören zwei Untersuchungen zum selben Patienten? (Schutz für Vergleich und Übernahme; gleiche Regel wie `vorher`.) */
    public static function gleicherPatient(array $a, array $b): bool {
        $na = self::nummerGleich((string)$a['nummer']);
        $nb = self::nummerGleich((string)$b['nummer']);
        if ($na !== '' && $nb !== '') return $na === $nb && !self::anderePerson($a, $b);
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
        // Übernommen werden nur die Abschnitte und (als „zuletzt“) die Herde; was heute schon dasteht – Messwerte, Indikation, eigene
        // Beurteilung, Procedere, Leistung, gemessene Herde –, bleibt. Eigener Text von damals steht auf der Seite als „zuletzt“.
        // Der Stand für den Vergleich kommt fest aus der gewählten Untersuchung, nicht aus der letzten.
        $gleich = static fn(array $x, array $h): bool => ($h['id'] === $x['id'] || ($h['vor']['id'] ?? '') === $x['id']) && Herde::vergleichbar($x, $h);
        $belegt = array_merge(array_column($neu['herde'], 'id'), array_filter(array_map(static fn($h) => $h['vor']['id'] ?? '', $neu['herde'])));
        $staende = $herde = [];
        foreach (Herde::fuerHeute($alt['herde'], (int)($v['bilder_zeit'] ?: $v['erstellt'])) as $h) {
            foreach ($neu['herde'] as $n) if ($gleich($h, $n)) { if (!$n['vor']) $staende[$n['id']] = $h['vor']; continue 2; }
            if (in_array($h['id'], $belegt, true)) $h['id'] = Herde::neu($neu['herde'], $h['organ'], $h['art'], array_merge($belegt, self::kennungen($k, $s)))['id'];   // dieselbe Kennung meint heute einen anderen Herd
            if ($h['vor']) $staende[$h['id']] = ['id' => $h['id']] + $h['vor'];
            $belegt[] = $h['id'];
            $neu['herde'][] = $herde[$h['id']] = $h;
        }
        $vorlage = array_column(Bausteine::vorlage($s['art'], (string)$s['geschlecht'])['organe'], null, 'id');
        foreach ($neu['herde'] as $h) if (isset($vorlage[$h['organ']], $alt['organe'][$h['organ']])) $alt['organe'][$h['organ']]['c'] = Herde::normalWeg($vorlage[$h['organ']], $alt['organe'][$h['organ']]['c'], $h['art']);
        $voll = count($neu['herde']) > Herde::MAX;
        $b = self::befundSpeichern($k, $id, ['organe' => $alt['organe']] + $neu, $wer, null, ['staende' => $staende, 'herde' => $herde + array_column($neu['herde'], null, 'id')]);
        if ($voll) self::$hinweis = 'Mehr als ' . Herde::MAX . ' Herde sind nicht vorgesehen; bitte prüfen, welche fehlen.';
        return $b;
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
