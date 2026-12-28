<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Patientenbefragung im QM: liest die Zahlen der anonymen Praxisbewertung aus dem Modul Fragebogen (Austauschordner, nur Summen,
 * nie einzelne Bewertungen oder Anmerkungen) und führt dazu Ziele je Frage und beschlossene Maßnahmen. Fragen, Schlüssel und
 * Aushang bleiben im Fragebogen; hier wird nichts an den Bewertungen geändert.
 */
final class Befragung {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_qm';
    public const ZEITEN = ['30' => '30 Tage', '90' => '90 Tage', '365' => '12 Monate', 'alle' => 'Alles'];
    /** Unter so vielen Antworten wird keine Ampel gezeigt und kein Hinweis gemeldet (einzelne Stimmen sollen nichts auslösen). */
    public const MINDEST = 5;
    /** Bis zu so vielen Zehnteln unter dem Ziel gilt „knapp“. */
    public const KNAPP = 2;
    /** Zeitraum, auf den sich der Hinweis in der Morgenübersicht bezieht. */
    public const HINWEIS_ZEIT = '90';
    public const AMPEL = ['erreicht' => 'Ziel erreicht', 'knapp' => 'knapp darunter', 'unter' => 'unter Ziel'];
    private const MAX_DATEI = 200000;

    // ---- Zahlen aus dem Fragebogen ------------------------------------------------------------------------------------------

    private static function schnitt(mixed $x): ?float { return (is_int($x) || is_float($x)) && $x >= 1 && $x <= 4 ? (float)$x : null; }
    private static function zahl(mixed $x): int { return is_int($x) && $x >= 0 ? min($x, 10000000) : 0; }

    /**
     * Geprüfte Zahlen oder null, wenn der Fragebogen (noch) nichts gemeldet hat.
     * @return ?array{an:bool, stand:string, fragen:list<array{id:string,text:string}>, zeit:array<string,array>, quartale:list<array>}
     */
    public static function lesen(): ?array {
        $datei = self::$austausch . '/befragung.json';
        if (!is_file($datei) || filesize($datei) > self::MAX_DATEI) return null;
        $d = json_decode((string)@file_get_contents($datei), true);
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || !is_array($d['fragen'] ?? null) || !is_array($d['zeit'] ?? null)) return null;
        $fragen = [];
        foreach (array_slice($d['fragen'], 0, 12) as $f) {
            if (!is_array($f) || !is_string($f['id'] ?? null) || !preg_match('/^[a-z0-9]{2,12}$/D', $f['id']) || !is_string($f['text'] ?? null)) continue;
            $text = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $f['text'])), 0, 200);
            if ($text !== '') $fragen[$f['id']] = ['id' => $f['id'], 'text' => $text];
        }
        $je = static function (mixed $roh) use ($fragen): array {
            $o = [];
            foreach ($fragen as $id => $f) {
                $x = is_array($roh) && is_array($roh[$id] ?? null) ? $roh[$id] : [];
                $v = is_array($x['verteilung'] ?? null) ? array_values($x['verteilung']) : [];
                $o[$id] = ['n' => self::zahl($x['n'] ?? 0), 'schnitt' => self::schnitt($x['schnitt'] ?? null), 'verteilung' => array_map(static fn($i) => self::zahl($v[$i] ?? 0), [0, 1, 2, 3])];
            }
            return $o;
        };
        $zeit = [];
        foreach (array_keys(self::ZEITEN) as $z) {
            $x = is_array($d['zeit'][$z] ?? null) ? $d['zeit'][$z] : [];
            $q = is_array($x['quellen'] ?? null) ? $x['quellen'] : [];
            $zeit[(string)$z] = ['anzahl' => self::zahl($x['anzahl'] ?? 0), 'schnitt' => self::schnitt($x['schnitt'] ?? null), 'vor' => self::schnitt($x['vor'] ?? null), 'texte' => self::zahl($x['texte'] ?? 0),
                'quellen' => ['tablet' => self::zahl($q['tablet'] ?? 0), 'aushang' => self::zahl($q['aushang'] ?? 0), 'homepage' => self::zahl($q['homepage'] ?? 0), 'link' => self::zahl($q['link'] ?? 0)],
                'fragen' => $je($x['fragen'] ?? null)];
        }
        $quartale = [];
        foreach (array_slice(is_array($d['quartale'] ?? null) ? array_values($d['quartale']) : [], -8) as $x) {
            if (!is_array($x) || !is_string($x['q'] ?? null) || !preg_match('/^(20[0-9]{2})-([1-4])$/D', $x['q'], $m)) continue;
            $quartale[] = ['q' => $x['q'], 'text' => 'Q' . $m[2] . ' ' . $m[1], 'anzahl' => self::zahl($x['anzahl'] ?? 0), 'schnitt' => self::schnitt($x['schnitt'] ?? null), 'fragen' => $je($x['fragen'] ?? null)];
        }
        $stand = is_string($d['stand'] ?? null) && preg_match('/^20[0-9]{2}-[01][0-9]-[0-3][0-9]$/D', $d['stand']) ? $d['stand'] : '';
        return ['an' => ($d['an'] ?? false) === true, 'stand' => $stand, 'fragen' => array_values($fragen), 'zeit' => $zeit, 'quartale' => $quartale];
    }

    // ---- Ziele --------------------------------------------------------------------------------------------------------------

    /** Ziel je Frage in Zehnteln (10–40). @return array<string,int> */
    public static function ziele(): array {
        $o = [];
        foreach (Speicher::pdo()->query('SELECT frage, zehntel FROM befragung_ziele') as $z) $o[(string)$z['frage']] = (int)$z['zehntel'];
        return $o;
    }

    /** „3,5“ oder „3.5“ → 35; '' → null (kein Ziel). */
    public static function zielLesen(string $s): ?int {
        $s = str_replace(',', '.', trim($s));
        if ($s === '') return null;
        if (!preg_match('/^[1-4](\.[0-9])?$/D', $s) || (float)$s > 4) throw new \InvalidArgumentException('Ziel bitte als Zahl von 1,0 bis 4,0 mit höchstens einer Nachkommastelle eingeben.');
        return (int)round((float)$s * 10);
    }

    /** @param array<string,mixed> $eingabe Ziel je Frage-ID als Text; leere Felder löschen das Ziel. Nur IDs im Format der Fragen. */
    public static function zieleSpeichern(array $eingabe): void {
        $neu = [];
        foreach ($eingabe as $id => $w) {
            if (!is_string($id) && !is_int($id) || !preg_match('/^[a-z0-9]{2,12}$/D', (string)$id) || !is_string($w)) continue;
            $neu[(string)$id] = self::zielLesen($w);
        }
        if (count($neu) > 12) throw new \InvalidArgumentException('Zu viele Ziele.');
        $pdo = Speicher::pdo();
        $pdo->beginTransaction();
        foreach ($neu as $id => $z) {
            if ($z === null) $pdo->prepare('DELETE FROM befragung_ziele WHERE frage = ?')->execute([$id]);
            else $pdo->prepare('INSERT INTO befragung_ziele (frage, zehntel) VALUES (?, ?) ON CONFLICT(frage) DO UPDATE SET zehntel = excluded.zehntel')->execute([$id, $z]);
        }
        $pdo->commit();
    }

    /** '' = keine Aussage (kein Ziel, kein Wert oder zu wenige Antworten), sonst erreicht | knapp | unter. */
    public static function ampel(?float $schnitt, ?int $ziel, int $n): string {
        if ($schnitt === null || $ziel === null || $n < self::MINDEST) return '';
        $ist = (int)round($schnitt * 10);
        return $ist >= $ziel ? 'erreicht' : ($ist >= $ziel - self::KNAPP ? 'knapp' : 'unter');
    }

    /** Fragen, die im Hinweis-Zeitraum unter dem Ziel liegen. @return list<array{id:string,text:string,schnitt:float,ziel:int}> */
    public static function unterZiel(?array $daten = null): array {
        $daten ??= self::lesen();
        if (!$daten) return [];
        $ziele = self::ziele();
        $o = [];
        foreach ($daten['fragen'] as $f) {
            $x = $daten['zeit'][self::HINWEIS_ZEIT]['fragen'][$f['id']];
            if (self::ampel($x['schnitt'], $ziele[$f['id']] ?? null, $x['n']) === 'unter') $o[] = $f + ['schnitt' => (float)$x['schnitt'], 'ziel' => $ziele[$f['id']]];
        }
        return $o;
    }

    // ---- Maßnahmen ----------------------------------------------------------------------------------------------------------
    // Eine Tabelle für zwei Seiten: $eintrag = 0 sind die Maßnahmen der Patientenbefragung, sonst die eines Eintrags im Fehlerbuch (Fehlerbuch.php).
    // Jede Funktion bleibt auf ihrer Seite: Eine fremde Nummer gilt als „nicht gefunden“ (die Seiten haben eigene Rechte).

    public static function zeile(mixed $s, int $max, string $was, bool $pflicht = false): string {
        $s = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($s) ? $s : ''));
        if ($pflicht && $s === '') throw new \InvalidArgumentException($was . ' fehlt.');
        if (mb_strlen($s) > $max) throw new \InvalidArgumentException($was . ': höchstens ' . $max . ' Zeichen.');
        return $s;
    }

    public static function datum(mixed $s, string $was, bool $pflicht = false): string {
        $s = is_string($s) ? trim($s) : '';
        if ($s === '' && !$pflicht) return '';
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if (!$t || $t->format('Y-m-d') !== $s || $s < '2000-01-01' || $s > '2099-12-31') throw new \InvalidArgumentException($was . ': bitte ein Datum wählen.');
        return $s;
    }

    /** Offene zuerst (nach Prüfdatum), dann erledigte (Neueste zuerst). @return list<array> */
    public static function massnahmen(int $eintrag = 0): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM massnahmen WHERE eintrag = ? ORDER BY status = 'erledigt', CASE WHEN status = 'erledigt' THEN '' ELSE pruefung = '' END, CASE WHEN status = 'erledigt' THEN '' ELSE pruefung END, beschlossen DESC, id DESC");
        $s->execute([$eintrag]);
        return $s->fetchAll();
    }

    public static function massnahme(int $id, int $eintrag = 0): ?array {
        $s = Speicher::pdo()->prepare('SELECT * FROM massnahmen WHERE id = ? AND eintrag = ?');
        $s->execute([$id, $eintrag]);
        return $s->fetch() ?: null;
    }

    /** Anlegen ($id = 0) oder ändern. @param array{login:string,name:string} $wer */
    public static function massnahmeSpeichern(int $id, array $p, array $wer, ?string $heute = null, int $eintrag = 0): int {
        $heute ??= date('Y-m-d');
        $titel = self::zeile($p['titel'] ?? '', 200, 'Maßnahme', true);
        $frage = is_string($p['frage'] ?? null) && preg_match('/^[a-z0-9]{2,12}$/D', $p['frage']) ? $p['frage'] : '';
        $beschlossen = self::datum($p['beschlossen'] ?? '', 'Beschlossen am', true);
        $zust = self::zeile($p['zustaendig'] ?? '', 80, 'Zuständig');
        $pruefung = self::datum($p['pruefung'] ?? '', 'Prüfung am');
        if ($pruefung !== '' && $pruefung < $beschlossen) throw new \InvalidArgumentException('Die Prüfung liegt vor dem Beschluss.');
        $ergebnis = self::zeile($p['ergebnis'] ?? '', 500, 'Ergebnis');
        $status = ($p['status'] ?? '') === 'erledigt' ? 'erledigt' : 'offen';
        $pdo = Speicher::pdo();
        if ($id === 0) {
            $pdo->prepare('INSERT INTO massnahmen (titel, frage, beschlossen, zustaendig, pruefung, status, ergebnis, erledigt_am, von, angelegt, eintrag) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$titel, $frage, $beschlossen, $zust, $pruefung, $status, $ergebnis, $status === 'erledigt' ? $heute : '', $eintrag ? '' : $wer['name'], $eintrag ? (int)strtotime($beschlossen) : time(), $eintrag]);   // im Fehlerbuch nur der Tag, nie Person und Uhrzeit
            return (int)$pdo->lastInsertId();
        }
        $alt = self::massnahme($id, $eintrag) ?? throw new \InvalidArgumentException('Maßnahme nicht gefunden.');
        $pdo->prepare('UPDATE massnahmen SET titel = ?, frage = ?, beschlossen = ?, zustaendig = ?, pruefung = ?, status = ?, ergebnis = ?, erledigt_am = ? WHERE id = ?')
            ->execute([$titel, $frage, $beschlossen, $zust, $pruefung, $status, $ergebnis, $status === 'erledigt' ? ($alt['erledigt_am'] !== '' ? $alt['erledigt_am'] : $heute) : '', $id]);
        return $id;
    }

    public static function massnahmeStatus(int $id, bool $erledigt, ?string $heute = null, int $eintrag = 0): void {
        if (!self::massnahme($id, $eintrag)) throw new \InvalidArgumentException('Maßnahme nicht gefunden.');
        Speicher::pdo()->prepare('UPDATE massnahmen SET status = ?, erledigt_am = ? WHERE id = ?')->execute([$erledigt ? 'erledigt' : 'offen', $erledigt ? ($heute ?? date('Y-m-d')) : '', $id]);
    }

    public static function massnahmeLoeschen(int $id, int $eintrag = 0): void { Speicher::pdo()->prepare('DELETE FROM massnahmen WHERE id = ? AND eintrag = ?')->execute([$id, $eintrag]); }

    /** Offene Maßnahmen der Befragung, deren Prüfung heute oder früher ansteht. */
    public static function zuPruefen(?string $heute = null): int {
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM massnahmen WHERE eintrag = 0 AND status = 'offen' AND pruefung <> '' AND pruefung <= ?");
        $s->execute([$heute ?? date('Y-m-d')]);
        return (int)$s->fetchColumn();
    }

    // ---- Hinweise (die Morgenübersicht) ----------------------------------------------------------------------------------------

    /** Nur für das Recht „befragung“; nur Zahlen. @return list<array> */
    public static function hinweise(string $base, ?string $heute = null): array {
        $o = [];
        $n = count(self::unterZiel());
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 Frage unter dem Ziel' : $n . ' Fragen unter dem Ziel', 'text' => 'Patientenbefragung, letzte ' . self::ZEITEN[self::HINWEIS_ZEIT],
            'marke' => 'Ziel', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/befragung?zeit=' . self::HINWEIS_ZEIT];
        $n = self::zuPruefen($heute);
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 Maßnahme zu prüfen' : $n . ' Maßnahmen zu prüfen', 'text' => 'Patientenbefragung: Wirkung prüfen', 'marke' => 'prüfen', 'stufe' => 'warn', 'zahl' => $n,
            'link' => $base . '/befragung#massnahmen'];
        return $o;
    }

    public static function komma(?float $x): string { return $x === null ? '–' : number_format($x, 1, ',', ''); }
}
