<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Auswahl der Fragebögen beim Einladen (Entwurf C mit den Gruppen aus B, Wahl des Nutzers 11.12.2026): Kategorien je Bogen,
 * Favoriten und eigene Reihenfolge der Kacheln je Benutzer, gespeicherte Gruppen (für die ganze Praxis) und „Zuletzt geschickt“.
 */
final class Auswahl {
    public const KATEGORIE_MAX = 40;
    public const WEITERE = 'Weitere';
    /** Höchstens so viele Fragebögen in einer Einladung bzw. Gruppe. */
    public const BOEGEN_MAX = 6;
    public const GRUPPEN_MAX = 30;
    public const GRUPPE_NAME_MAX = 60;
    public const ZULETZT = 6;

    /** Kategorie der mitgelieferten Muster, solange im Bogen keine eingetragen ist. */
    public const MUSTER_KATEGORIE = ['aufnahme' => 'Aufnahme und Verwaltung', 'aufnahmelang' => 'Aufnahme und Verwaltung', 'vertretung' => 'Aufnahme und Verwaltung', 'lehrpraxis' => 'Aufnahme und Verwaltung',
        'datenschutz' => 'Aufnahme und Verwaltung', 'privat' => 'Aufnahme und Verwaltung', 'rgversand' => 'Aufnahme und Verwaltung', 'einwilligung' => 'Aufnahme und Verwaltung', 'checkup' => 'Vorsorge', 'blutabnahme' => 'Vorsorge',
        'cat' => 'Chronische Erkrankungen', 'act' => 'Chronische Erkrankungen', 'dmpasthma' => 'Chronische Erkrankungen', 'dmpcopd' => 'Chronische Erkrankungen',
        'dmpkhk' => 'Chronische Erkrankungen', 'dmpdm2' => 'Chronische Erkrankungen', 'dmposteo' => 'Chronische Erkrankungen', 'kopfschmerz' => 'Beschwerden', 'reise' => 'Reise',
        'kurzatem' => 'Beschwerden', 'kurzharn' => 'Beschwerden', 'kurzruecken' => 'Beschwerden', 'kurzmagen' => 'Beschwerden', 'kurzdruck' => 'Beschwerden', 'kurzandere' => 'Beschwerden'];

    /** Eingetragene Kategorie bereinigen (leer = keine). */
    public static function kategorieText(mixed $w): string {
        $t = is_string($w) ? trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $w))) : '';
        return mb_substr($t, 0, self::KATEGORIE_MAX);
    }

    /** Kategorie eines Bogens (Zeile aus Boegen::alle()): eingetragen, sonst die des Musters, sonst „Weitere“. */
    public static function kategorie(array $b): string {
        $k = self::kategorieText($b['daten']['kategorie'] ?? '');
        if ($k !== '') return $k;
        return self::MUSTER_KATEGORIE[(string)($b['muster'] ?? '')] ?? self::WEITERE;
    }

    /** Kategorien in der Reihenfolge des Alphabets, „Weitere“ zuletzt. @return list<string> */
    public static function kategorien(array $boegen): array {
        $k = array_values(array_unique(array_map([self::class, 'kategorie'], $boegen)));
        usort($k, static fn($a, $b) => [$a === self::WEITERE, mb_strtolower($a)] <=> [$b === self::WEITERE, mb_strtolower($b)]);
        return $k;
    }

    /** Alle bisher eingetragenen Kategorien (Vorschläge im Editor). @return list<string> */
    public static function vorschlaege(): array {
        return array_values(array_filter(self::kategorien(Boegen::alle()), static fn($k) => $k !== self::WEITERE));
    }

    // ---- Favoriten und Reihenfolge je Benutzer ---------------------------------------------------------------------------------

    /** @return array<int, array{pos:int, favorit:bool}> */
    private static function wahl(string $benutzer): array {
        $s = Speicher::pdo()->prepare('SELECT bogen_id, pos, favorit FROM bogen_wahl WHERE benutzer = ?');
        $s->execute([$benutzer]);
        $o = [];
        foreach ($s->fetchAll() as $z) $o[(int)$z['bogen_id']] = ['pos' => (int)$z['pos'], 'favorit' => (int)$z['favorit'] === 1];
        return $o;
    }

    /**
     * Fragebögen in der Reihenfolge dieses Benutzers (nie geordnete zuletzt, nach Titel), mit „favorit“ und „kategorie“.
     * @return list<array> Zeilen aus Boegen::alle() mit zusätzlichen Feldern
     */
    public static function sortiert(array $boegen, string $benutzer): array {
        $w = self::wahl($benutzer);
        foreach ($boegen as $i => $b) {
            $boegen[$i]['favorit'] = $w[$b['id']]['favorit'] ?? false;
            $boegen[$i]['kategorie'] = self::kategorie($b);
            $boegen[$i]['_rang'] = [isset($w[$b['id']]) ? 0 : 1, $w[$b['id']]['pos'] ?? 0, $i];
        }
        usort($boegen, static fn($a, $b) => $a['_rang'] <=> $b['_rang']);
        return array_map(static function ($b) { unset($b['_rang']); return $b; }, $boegen);
    }

    /** Stern an einem Bogen an- oder ausschalten. */
    public static function favorit(string $benutzer, int $id, bool $an): void {
        if ($benutzer === '' || !Boegen::eins($id)) throw new \InvalidArgumentException('Fragebogen nicht gefunden.');
        $pos = self::wahl($benutzer)[$id]['pos'] ?? self::naechstePos($benutzer);
        Speicher::pdo()->prepare('INSERT INTO bogen_wahl (benutzer, bogen_id, pos, favorit) VALUES (?, ?, ?, ?) ON CONFLICT(benutzer, bogen_id) DO UPDATE SET favorit = excluded.favorit')
            ->execute([$benutzer, $id, $pos, $an ? 1 : 0]);
    }

    private static function naechstePos(string $benutzer): int {
        $s = Speicher::pdo()->prepare('SELECT COALESCE(MAX(pos), -1) + 1 FROM bogen_wahl WHERE benutzer = ?');
        $s->execute([$benutzer]);
        return (int)$s->fetchColumn();
    }

    /**
     * Neue Reihenfolge der gerade sichtbaren Kacheln (Favoriten, eine Kategorie oder alle): Diese Bögen tauschen nur untereinander
     * die Plätze, alle anderen bleiben, wo sie sind. Unbekannte Kennungen fallen weg.
     */
    public static function ordnen(string $benutzer, array $ids): void {
        if ($benutzer === '') throw new \InvalidArgumentException('Unbekannter Benutzer.');
        $alle = array_column(self::sortiert(Boegen::alle(), $benutzer), 'id');
        $da = array_flip($alle);
        $neu = [];
        foreach ($ids as $id) if (is_int($id) && isset($da[$id]) && !in_array($id, $neu, true)) $neu[] = $id;
        if (!$neu) return;
        $plaetze = array_keys(array_filter($alle, static fn($id) => in_array($id, $neu, true)));
        foreach ($plaetze as $n => $platz) $alle[$platz] = $neu[$n];
        $fav = self::wahl($benutzer);
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        $s = $pdo->prepare('INSERT INTO bogen_wahl (benutzer, bogen_id, pos, favorit) VALUES (?, ?, ?, ?) ON CONFLICT(benutzer, bogen_id) DO UPDATE SET pos = excluded.pos');
        foreach ($alle as $pos => $id) $s->execute([$benutzer, $id, $pos, ($fav[$id]['favorit'] ?? false) ? 1 : 0]);
        $pdo->commit();
    }

    /** Zuletzt von dieser Person verschickte Bögen (neueste zuerst, ohne doppelte). @return list<int> */
    public static function zuletzt(string $wer): array {
        // Neueste zuerst (bei gleicher Sekunde die später angelegte); aufgeteilte Gruppen (Spalte gruppe) bleiben beisammen, in ihrer Reihenfolge.
        $s = Speicher::pdo()->prepare('SELECT bogen_id, teile, id, gruppe FROM einladungen WHERE erstellt_von = ? ORDER BY erstellt DESC, rowid DESC LIMIT 60');
        $s->execute([$wer]);
        $gruppen = [];
        foreach ($s->fetchAll() as $z) {
            $teile = json_decode((string)$z['teile'], true);
            $ids = is_array($teile) && $teile ? array_map('intval', array_column($teile, 'bogen_id')) : [(int)$z['bogen_id']];
            $schluessel = (string)($z['gruppe'] !== '' && $z['gruppe'] !== null ? $z['gruppe'] : $z['id']);
            $gruppen[$schluessel] = array_merge($ids, $gruppen[$schluessel] ?? []);   // absteigend gelesen: Vorgänger davor
        }
        $o = [];
        foreach ($gruppen as $ids) foreach ($ids as $id) {
            if (!in_array($id, $o, true)) $o[] = $id;
            if (count($o) >= self::ZULETZT) return $o;
        }
        return $o;
    }

    // ---- Gruppen ------------------------------------------------------------------------------------------------------------

    /**
     * Gewählte Bögen prüfen: nur eingeschaltete, jeder einmal, höchstens BOEGEN_MAX; Reihenfolge bleibt.
     * @return list<int>
     */
    public static function boegenPruefen(array $roh): array {
        $aktiv = array_column(Boegen::alle(true), null, 'id');
        $o = [];
        foreach ($roh as $id) {
            $id = is_int($id) ? $id : (is_string($id) && ctype_digit($id) ? (int)$id : 0);
            if ($id > 0 && isset($aktiv[$id]) && !in_array($id, $o, true)) $o[] = $id;
        }
        if (!$o) throw new \InvalidArgumentException('Bitte mindestens einen eingeschalteten Fragebogen wählen.');
        if (count($o) > self::BOEGEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::BOEGEN_MAX . ' Fragebögen auf einmal.');
        return $o;
    }

    /** Gespeicherte Gruppen nach Namen; Bögen, die es nicht mehr gibt oder die ausgeschaltet sind, fallen weg. @return list<array{id:int,name:string,boegen:list<int>}> */
    public static function gruppen(): array {
        $aktiv = array_column(Boegen::alle(true), null, 'id');
        $o = [];
        foreach (Speicher::pdo()->query('SELECT id, name, boegen FROM gruppen ORDER BY name COLLATE NOCASE') as $z) {
            $ids = array_values(array_filter(array_map('intval', (array)json_decode((string)$z['boegen'], true)), static fn($id) => isset($aktiv[$id])));
            $o[] = ['id' => (int)$z['id'], 'name' => (string)$z['name'], 'boegen' => $ids];
        }
        return $o;
    }

    /** Gruppe speichern; gibt es den Namen schon, wird sie ersetzt. @return int Kennung */
    public static function gruppeSpeichern(string $name, array $boegen, string $wer): int {
        $name = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name)), 0, self::GRUPPE_NAME_MAX + 1);
        if ($name === '') throw new \InvalidArgumentException('Bitte einen Namen für die Gruppe eintragen (z. B. Neupatient privat).');
        if (mb_strlen($name) > self::GRUPPE_NAME_MAX) throw new \InvalidArgumentException('Der Name der Gruppe ist zu lang (höchstens ' . self::GRUPPE_NAME_MAX . ' Zeichen).');
        $ids = self::boegenPruefen($boegen);
        if (count($ids) < 2) throw new \InvalidArgumentException('Eine Gruppe braucht mindestens zwei Fragebögen.');
        $pdo = Speicher::pdo();
        $s = $pdo->prepare('SELECT id FROM gruppen WHERE name = ? COLLATE NOCASE');
        $s->execute([$name]);
        $alt = $s->fetchColumn();
        if ($alt === false && (int)$pdo->query('SELECT COUNT(*) FROM gruppen')->fetchColumn() >= self::GRUPPEN_MAX) {
            throw new \InvalidArgumentException('Höchstens ' . self::GRUPPEN_MAX . ' Gruppen. Bitte zuerst eine nicht mehr gebrauchte löschen.');
        }
        if ($alt !== false) {
            $pdo->prepare('UPDATE gruppen SET name = ?, boegen = ?, geaendert = ?, geaendert_von = ? WHERE id = ?')->execute([$name, (string)json_encode($ids), time(), mb_substr($wer, 0, 80), (int)$alt]);
            return (int)$alt;
        }
        $pdo->prepare('INSERT INTO gruppen (name, boegen, geaendert, geaendert_von) VALUES (?, ?, ?, ?)')->execute([$name, (string)json_encode($ids), time(), mb_substr($wer, 0, 80)]);
        return (int)$pdo->lastInsertId();
    }

    public static function gruppeLoeschen(int $id): void {
        Speicher::pdo()->prepare('DELETE FROM gruppen WHERE id = ?')->execute([$id]);
    }

    /** Nach dem Löschen eines Bogens: Favoriten und Reihenfolge aufräumen (Gruppen lassen ihn beim Lesen weg). */
    public static function bogenWeg(int $id): void {
        Speicher::pdo()->prepare('DELETE FROM bogen_wahl WHERE bogen_id = ?')->execute([$id]);
    }
}
