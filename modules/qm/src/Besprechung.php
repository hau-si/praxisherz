<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Teambesprechung (Entwurf A mit „Vorführen“ aus C, 24.12.2026): Termine einzeln oder nach Regel, Themenliste mit Vorschlägen aus Fehlerbuch, Patientenbefragung und
 * Handbuch, Ergebnisse und Aufgaben, Abschluss mit unveränderlichem Protokoll in der Lesemappe aller. Seite: BesprechungAnsicht.php.
 *
 * - Offene Themen gibt der Abschluss als neue Zeilen (Spalte aus) an den nächsten Termin weiter; die alten bleiben, damit „Rückgängig“ alles wiederfindet.
 * - Themen des Fehlerbuchs tragen nur dessen Nummer. Text ohne Namen kommt beim Anzeigen von dort und erst mit dem Abschluss ins Protokoll.
 * - Ergebnisfelder speichern sich beim Tippen von mehreren PCs aus: mischen() führt gleichzeitige Änderungen zusammen, nichts wird überschrieben.
 */
final class Besprechung {
    public const WIEDERHOLEN = ['einmal' => 'nur einmal', 'woche' => 'jede Woche', 'zweiwoche' => 'alle 2 Wochen', 'monat' => 'jeden Monat', 'quartal' => 'alle 3 Monate', 'halbjahr' => 'jedes halbe Jahr', 'jahr' => 'jedes Jahr'];
    /** Abstand in Monaten bei Terminen nach dem Wochentag im Monat („erster Montag“). */
    private const MONATE = ['monat' => 1, 'quartal' => 3, 'halbjahr' => 6, 'jahr' => 12];
    public const NR = ['1' => 'ersten', '2' => 'zweiten', '3' => 'dritten', '4' => 'vierten', 'L' => 'letzten'];
    public const TAGE = ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    public const QUELLEN = ['fehler' => ['aus dem Fehlerbuch', 'warn'], 'befragung' => ['aus der Befragung', 'warn'], 'dokument' => ['aus dem Handbuch', '']];
    public const MAX_THEMA = 600;
    public const MAX_ERGEBNIS = 4000;
    public const MAX_AUFGABE = 200;
    /** So lange (Sekunden) lässt sich der Abschluss zurücknehmen; danach nur noch Nachträge. */
    public const RUECK = 600;
    /** Eine Frage der Befragung, die besprochen oder heruntergenommen wurde, kommt frühestens nach so vielen Tagen wieder. */
    public const RUHE_TAGE = 90;
    private const MAX_DOKUMENTE = 5;
    private const LIEGEN_TAGE = 14;
    public static ?int $jetzt = null;
    /** Für Tests: Paket „zeiten“ statt der Verbindung der Basis. */
    public static ?array $zeiten = null;
    /** Austauschordner mit dem Modul Personal: abwesend.json, nur Anmeldenamen je Tag. */
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_qm';

    private static function tun(string $sql, array $werte = []): \PDOStatement {
        $s = Speicher::pdo()->prepare($sql);
        $s->execute($werte);
        return $s;
    }

    private static function transaktion(callable $f): mixed {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try { $e = $f(); $pdo->exec('COMMIT'); return $e; } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    }

    public static function jetzt(): int { return self::$jetzt ?? time(); }
    public static function heute(): string { return date('Y-m-d', self::jetzt()); }
    private static function plus(string $tag, int $n): string { return (new \DateTimeImmutable($tag))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d'); }
    private static function zeiten(): array { return self::$zeiten ?? qm_modul()->verbindung('zeiten') ?? []; }

    // ---- Termine ------------------------------------------------------------------------------------------------------------

    public static function eine(int $id): ?array { return self::tun('SELECT * FROM besprechungen WHERE id = ?', [$id])->fetch() ?: null; }

    private static function offen(int $id): array {
        $b = self::eine($id) ?? throw new \InvalidArgumentException('Die Besprechung ist nicht mehr da.');
        if ($b['stand'] === 'abgeschlossen') throw new \InvalidArgumentException('Die Besprechung ist abgeschlossen. Ergänzen geht nur noch als Nachtrag im Protokoll.');
        if ($b['stand'] !== 'offen') throw new \InvalidArgumentException('Der Termin ist abgesagt.');
        return $b;
    }

    /** @return list<array> offene Termine, früheste zuerst */
    public static function offene(): array { return self::tun("SELECT * FROM besprechungen WHERE stand = 'offen' ORDER BY tag, uhr, id")->fetchAll(); }

    /** Nächster offener Termin ab heute; mit $nach der darauf folgende. */
    public static function naechste(?array $nach = null): ?array {
        $ab = $nach ? $nach['tag'] . ' ' . $nach['uhr'] : '';
        foreach (self::offene() as $b) if ($b['tag'] >= self::heute() && $b['tag'] . ' ' . $b['uhr'] > $ab && $b['id'] !== ($nach['id'] ?? 0)) return $b;
        return null;
    }

    public static function serie(int $id): ?array { return self::tun('SELECT * FROM besprechung_serien WHERE id = ? AND aus = 0', [$id])->fetch() ?: null; }

    /** „jeden letzten Mittwoch“, „jeden Mittwoch“, „alle 2 Wochen am Mittwoch“, „alle 3 Monate am letzten Mittwoch“; '' bei einem einzelnen Termin. */
    public static function regel(int $serie): string {
        $s = $serie > 0 ? self::serie($serie) : null;
        if (!$s) return '';
        $tag = self::TAGE[(int)date('N', (int)strtotime($s['beginn']))];
        return match ($s['art']) {
            'woche' => 'jeden ' . $tag, 'zweiwoche' => 'alle 2 Wochen am ' . $tag, 'monat' => 'jeden ' . self::NR[$s['nr']] . ' ' . $tag,
            default => self::WIEDERHOLEN[$s['art']] . ' am ' . self::NR[$s['nr']] . ' ' . $tag,
        };
    }

    /** Tag der $n-ten Wiederholung nach der Regel (ohne Schließtage); vor dem Beginn ''. */
    private static function plan(array $s, int $n): string {
        $b = new \DateTimeImmutable($s['beginn']);
        if ($s['art'] === 'woche' || $s['art'] === 'zweiwoche') return $b->modify('+' . $n * ($s['art'] === 'woche' ? 7 : 14) . ' days')->format('Y-m-d');
        $monat = $b->modify('first day of this month')->modify('+' . $n * self::MONATE[$s['art']] . ' months');
        $tag = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][(int)$b->format('N') - 1];
        $p = $monat->modify(['1' => 'first', '2' => 'second', '3' => 'third', '4' => 'fourth', 'L' => 'last'][$s['nr']] . ' ' . $tag . ' of this month')->format('Y-m-d');
        return $p >= $s['beginn'] ? $p : '';
    }

    /** Der Tag selbst oder der nächste Praxistag danach (höchstens zwei Monate voraus). */
    public static function praxistag(string $tag, ?array $zeiten = null): string {
        $zeiten ??= self::zeiten();
        for ($i = 0, $t = $tag; $i < 62; $i++, $t = self::plus($t, 1)) if (Kuehl::praxistag($t, $zeiten)) return $t;
        return $tag;
    }

    private static function uhr(mixed $u): string {
        if (!is_string($u) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $u)) throw new \InvalidArgumentException('Bitte eine Uhrzeit eintragen.');
        return $u;
    }

    /** @return array{0:string,1:string} Anmeldename und Name; '' = niemand */
    private static function person(mixed $login, array $personen, array $alt = ['', '']): array {
        if (!is_string($login) || $login === '') return ['', ''];
        foreach ($personen as $p) if ($p['login'] === $login) return [$login, $p['name']];
        if ($login === $alt[0]) return $alt;   // Konto gibt es nicht mehr: Angabe bleibt
        throw new \InvalidArgumentException('Diese Person hat keinen Zugang zum QM.');
    }

    /**
     * Neuer Termin bzw. neue Regel ($serie > 0 ersetzt die alte: künftige Termine ohne Einträge entstehen neu, ihre Themen wandern mit).
     * @return array{id:int, verschoben:string} erster Termin und, wenn dort geschlossen ist, der gewünschte Tag
     */
    public static function anlegen(array $p, array $personen, int $serie = 0): array {
        $tag = Befragung::datum($p['tag'] ?? '', 'Erster Termin', true);
        $uhr = self::uhr($p['uhr'] ?? '');
        $art = is_string($p['art'] ?? null) && isset(self::WIEDERHOLEN[$p['art']]) ? $p['art'] : throw new \InvalidArgumentException('Bitte wählen, wie oft.');
        $nr = isset(self::MONATE[$art]) ? (string)($p['nr'] ?? '') : '';
        if ($nr !== '' && !isset(self::NR[$nr]) || $nr === '' && isset(self::MONATE[$art])) throw new \InvalidArgumentException('Bitte wählen, an welchem Wochentag im Monat.');
        if ($tag < self::plus(self::heute(), $serie > 0 ? -400 : -self::LIEGEN_TAGE) || $tag > self::plus(self::heute(), 800)) throw new \InvalidArgumentException('Der Tag liegt zu weit weg.');
        [$l, $ln] = self::person($p['leitung'] ?? '', $personen);
        [$pr, $pn] = self::person($p['protokoll'] ?? '', $personen);
        return self::transaktion(static function () use ($tag, $uhr, $art, $nr, $l, $ln, $pr, $pn, $serie): array {
            if ($serie > 0) {
                if (!self::serie($serie)) throw new \InvalidArgumentException('Diese Wiederholung gibt es nicht mehr.');
                self::serieLeeren($serie);
            }
            if ($art === 'einmal') {
                $ist = $tag >= self::heute() ? self::praxistag($tag) : $tag;
                self::tun('INSERT INTO besprechungen (plan, tag, uhr, leitung, leitung_name, protokoll, protokoll_name) VALUES (?, ?, ?, ?, ?, ?, ?)', [$tag, $ist, $uhr, $l, $ln, $pr, $pn]);
                $id = (int)Speicher::pdo()->lastInsertId();
                self::pflegen();
                return ['id' => $id, 'verschoben' => $ist !== $tag ? $tag : ''];
            }
            self::tun('INSERT INTO besprechung_serien (art, nr, beginn, uhr, leitung, leitung_name, protokoll, protokoll_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$art, $nr, $tag, $uhr, $l, $ln, $pr, $pn]);
            $neu = (int)Speicher::pdo()->lastInsertId();
            // Läuft gerade eine Besprechung der alten Regel, gehört sie ab jetzt zur neuen: sonst entstünde für heute eine zweite.
            if ($serie > 0) self::tun("UPDATE besprechungen SET serie = ? WHERE serie = ? AND stand = 'offen' AND tag >= ?", [$neu, $serie, self::heute()]);
            self::pflegen();
            $erster = self::tun("SELECT id, plan, tag FROM besprechungen WHERE serie = ? AND stand = 'offen' ORDER BY tag LIMIT 1", [$neu])->fetch() ?: ['id' => 0, 'plan' => '', 'tag' => ''];
            return ['id' => (int)$erster['id'], 'verschoben' => $erster['plan'] !== $erster['tag'] ? $erster['plan'] : ''];
        });
    }

    /** Nur dieser eine Termin: Tag, Uhrzeit, Leitung, Protokoll. */
    public static function aendern(int $id, array $p, array $personen): void {
        $b = self::offen($id);
        $uhr = self::uhr($p['uhr'] ?? '');
        $tag = Befragung::datum($p['tag'] ?? '', 'Tag', true);
        if ($tag !== $b['tag'] && ($tag < self::plus(self::heute(), -self::LIEGEN_TAGE) || $tag > self::plus(self::heute(), 800))) throw new \InvalidArgumentException('Der Tag liegt zu weit weg.');
        [$l, $ln] = self::person($p['leitung'] ?? '', $personen, [$b['leitung'], $b['leitung_name']]);
        [$pr, $pn] = self::person($p['protokoll'] ?? '', $personen, [$b['protokoll'], $b['protokoll_name']]);
        self::tun("UPDATE besprechungen SET tag = ?, uhr = ?, fest = CASE WHEN tag = ? THEN fest ELSE 1 END, leitung = ?, leitung_name = ?, protokoll = ?, protokoll_name = ? WHERE id = ? AND stand = 'offen'",
            [$tag, $uhr, $tag, $l, $ln, $pr, $pn, $id]);
        self::pflege(true);
    }

    /** Regel beenden: künftige Termine ohne Einträge fallen weg, ihre Themen warten auf den nächsten Termin. */
    public static function serieBeenden(int $serie): void {
        self::transaktion(static function () use ($serie): void { self::serieLeeren($serie); self::pflegen(); });
    }

    private static function serieLeeren(int $serie): void {
        self::tun('UPDATE besprechung_serien SET aus = 1 WHERE id = ?', [$serie]);
        foreach (self::tun("SELECT * FROM besprechungen WHERE serie = ? AND stand = 'offen' AND tag >= ?", [$serie, self::heute()])->fetchAll() as $b) {
            if (self::begonnen((int)$b['id'])) continue;
            self::tun('UPDATE besprechung_themen SET besprechung = 0 WHERE besprechung = ?', [$b['id']]);
            self::tun("UPDATE besprechungen SET stand = 'entfallen' WHERE id = ?", [$b['id']]);
        }
    }

    /** Hat jemand schon etwas eingetragen (Ergebnis, Aufgabe, Anwesenheit, vertagt)? */
    public static function begonnen(int $id): bool {
        return (bool)self::tun("SELECT 1 WHERE EXISTS (SELECT 1 FROM besprechung_themen WHERE besprechung = ? AND (ergebnis <> '' OR vertagt = 1)) OR EXISTS (SELECT 1 FROM besprechung_aufgaben WHERE besprechung = ?)
            OR EXISTS (SELECT 1 FROM besprechung_anwesend WHERE besprechung = ?)", [$id, $id, $id])->fetchColumn();
    }

    /** Dieser Termin fällt aus; seine Themen gehen an den nächsten. */
    public static function absagen(int $id): void {
        self::transaktion(static function () use ($id): void {
            $b = self::offen($id);
            if (self::begonnen($id)) throw new \InvalidArgumentException('Zu diesem Termin ist schon etwas eingetragen. Bitte abschließen.');
            self::tun("UPDATE besprechungen SET stand = 'entfallen' WHERE id = ?", [$id]);
            self::pflegen();
            self::weitergeben($b, self::rohe($id));
        });
    }

    public static function absageZurueck(int $id): void {
        self::transaktion(static function () use ($id): void {
            $b = self::eine($id);
            if (!$b || $b['stand'] !== 'entfallen' || $b['tag'] < self::heute() || ((int)$b['serie'] > 0 && !self::serie((int)$b['serie']))) throw new \InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
            self::zurueckholen($id);
            self::tun("UPDATE besprechungen SET stand = 'offen' WHERE id = ?", [$id]);
        });
    }

    /** Rohe Themenzeilen (ohne heruntergenommene). @return list<array> */
    private static function rohe(int $id): array { return self::tun('SELECT * FROM besprechung_themen WHERE besprechung = ? AND weg = 0 ORDER BY pos, id', [$id])->fetchAll(); }

    /** Themen als neue Zeilen an den nächsten Termin geben (ohne Termin: warten auf den nächsten). */
    private static function weitergeben(array $b, array $themen): int {
        $ziel = (int)(self::naechste($b['tag'] >= self::heute() ? $b : null)['id'] ?? 0);
        // Vertagtes steht vorn: Es wartet am längsten.
        $pos = (int)self::tun('SELECT COALESCE(MIN(pos), 0) FROM besprechung_themen WHERE besprechung = ?', [$ziel])->fetchColumn() - count($themen);
        foreach ($themen as $t) self::tun('INSERT INTO besprechung_themen (besprechung, pos, titel, unter, text, quelle, bezug, login, name, aus) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ziel, $pos++, $t['titel'], $t['unter'], $t['text'], $t['quelle'], $t['bezug'], $t['login'], $t['name'], $t['id']]);
        return $ziel;
    }

    private static function zurueckholen(int $id): void {
        $neu = self::tun('SELECT n.id FROM besprechung_themen n JOIN besprechung_themen a ON a.id = n.aus WHERE a.besprechung = ?', [$id])->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($neu as $n) {
            if (self::tun("SELECT 1 FROM besprechung_themen t WHERE t.id = ? AND (t.ergebnis <> '' OR EXISTS (SELECT 1 FROM besprechung_aufgaben a WHERE a.thema = t.id))", [$n])->fetchColumn()) throw new \InvalidArgumentException('Beim nächsten Termin steht zu diesen Themen schon etwas. Das lässt sich nicht mehr zurücknehmen.');
            self::tun('DELETE FROM besprechung_themen WHERE id = ?', [$n]);
        }
    }

    /** Einmal am Tag und bei geänderten Öffnungszeiten: Termine nach der Regel fortschreiben, Liegengebliebenes weitergeben. $sofort = nach einer Änderung. */
    public static function pflege(bool $sofort = false): void {
        $marke = self::heute() . '|' . (is_string(self::zeiten()['stand'] ?? null) ? self::zeiten()['stand'] : '');
        if (!$sofort && self::tun("SELECT wert FROM einstellungen WHERE schluessel = 'besprechung_pflege'")->fetchColumn() === $marke) return;
        self::transaktion(static function () use ($marke): void {
            self::pflegen();
            self::tun("INSERT INTO einstellungen (schluessel, wert) VALUES ('besprechung_pflege', ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert", [$marke]);
        });
    }

    private static function pflegen(): void {
        $heute = self::heute();
        $zeiten = self::zeiten();
        // Geänderte Schließtage: noch nicht begonnene Termine rücken nach (spätere zuerst). Treffen dabei zwei derselben Regel auf denselben Tag, bleibt der spätere und nimmt die Themen.
        foreach (self::tun("SELECT * FROM besprechungen WHERE stand = 'offen' AND fest = 0 AND tag >= ? ORDER BY plan DESC", [$heute])->fetchAll() as $b) {
            $t = self::praxistag($b['plan'], $zeiten);
            if ($t === $b['tag'] || $t < $heute || self::begonnen((int)$b['id'])) continue;
            $dort = (int)$b['serie'] > 0 ? self::tun("SELECT id FROM besprechungen WHERE serie = ? AND id <> ? AND tag = ? AND stand = 'offen'", [$b['serie'], $b['id'], $t])->fetchColumn() : false;
            if ($dort) {
                self::tun('UPDATE besprechung_themen SET besprechung = ? WHERE besprechung = ?', [$dort, $b['id']]);
                self::tun("UPDATE besprechungen SET stand = 'entfallen' WHERE id = ?", [$b['id']]);
            } else self::tun('UPDATE besprechungen SET tag = ? WHERE id = ?', [$t, $b['id']]);
        }
        foreach (self::tun('SELECT * FROM besprechung_serien WHERE aus = 0')->fetchAll() as $s) {
            // Immer zwei kommende Termine: „nächstes Mal“ steht damit fest und nimmt Themen an
            $letzter = (string)self::tun('SELECT COALESCE(MAX(plan), \'\') FROM besprechungen WHERE serie = ?', [$s['id']])->fetchColumn();
            $da = (int)self::tun("SELECT COUNT(*) FROM besprechungen WHERE serie = ? AND stand = 'offen' AND tag >= ?", [$s['id'], $heute])->fetchColumn();
            for ($n = 0; $da < 2 && $n < 1500; $n++) {
                $plan = self::plan($s, $n);
                if ($plan === '' || $plan <= $letzter || ($tag = self::praxistag($plan, $zeiten)) < $heute) continue;
                // Zwei Termine derselben Regel fallen nach einem Praxisurlaub auf denselben Tag: Nur einer findet statt.
                $doppelt = self::tun("SELECT 1 FROM besprechungen WHERE serie = ? AND tag = ? AND stand = 'offen'", [$s['id'], $tag])->fetchColumn() || ($m = self::plan($s, $n + 1)) !== '' && $m <= $tag;
                self::tun('INSERT INTO besprechungen (serie, plan, tag, uhr, leitung, leitung_name, protokoll, protokoll_name, stand) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$s['id'], $plan, $tag, $s['uhr'], $s['leitung'], $s['leitung_name'], $s['protokoll'], $s['protokoll_name'], $doppelt ? 'entfallen' : 'offen']);
                if (!$doppelt) $da++;
            }
        }
        // Nie begonnene Termine: Themen weitergeben, sobald der nächste da ist (spätestens nach zwei Wochen)
        $offen = self::offene();
        foreach ($offen as $i => $b) {
            if ($b['tag'] >= $heute || self::begonnen((int)$b['id'])) continue;
            $folgt = (int)$b['serie'] > 0 && (bool)array_filter(array_slice($offen, $i + 1), static fn(array $x): bool => $x['tag'] > $b['tag'] && $x['tag'] <= $heute);
            if (!$folgt && $b['tag'] > self::plus($heute, -self::LIEGEN_TAGE - 1)) continue;
            self::tun("UPDATE besprechungen SET stand = 'entfallen' WHERE id = ?", [$b['id']]);
            self::weitergeben($b, self::rohe((int)$b['id']));
        }
        $n = self::naechste();
        if ($n) self::tun('UPDATE besprechung_themen SET besprechung = ? WHERE besprechung = 0', [$n['id']]);
    }

    // ---- Anwesenheit --------------------------------------------------------------------------------------------------------

    /** Wer an diesem Tag laut Urlaubsplan fehlt (Anmeldenamen). Den Grund kennt das QM nicht. @return list<string> */
    public static function abwesend(string $tag): array {
        $f = self::$austausch . '/abwesend.json';
        if (is_link($f) || @filesize($f) > 500000) return [];
        $d = json_decode((string)@file_get_contents($f), true);
        if (!is_array($d) || ($d['format'] ?? 0) !== 1) return [];
        return array_values(array_filter((array)($d['tage'][$tag] ?? []), static fn($l): bool => is_string($l) && preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $l) === 1));
    }

    /** @return list<array{login:string,name:string,farbe:int,da:bool,abwesend:bool}> */
    public static function anwesende(array $b, array $personen): array {
        $fehlt = array_flip(self::abwesend($b['tag']));
        $wahl = self::tun('SELECT login, da FROM besprechung_anwesend WHERE besprechung = ?', [$b['id']])->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map(static fn(array $p): array => ['login' => $p['login'], 'name' => $p['name'], 'farbe' => (int)($p['farbe'] ?? 0),
            'da' => isset($wahl[$p['login']]) ? (int)$wahl[$p['login']] === 1 : !isset($fehlt[$p['login']]), 'abwesend' => isset($fehlt[$p['login']])], $personen);
    }

    public static function daSetzen(int $id, string $login, bool $da, array $personen): void {
        self::person($login, $personen);
        self::transaktion(static function () use ($id, $login, $da): void {
            self::offen($id);
            self::tun('INSERT INTO besprechung_anwesend (besprechung, login, da) VALUES (?, ?, ?) ON CONFLICT (besprechung, login) DO UPDATE SET da = excluded.da', [$id, $login, (int)$da]);
        });
    }

    // ---- Themen -------------------------------------------------------------------------------------------------------------

    /** Mehrzeiliger Text: einheitliche Zeilenenden, keine Steuerzeichen. */
    private static function mehrzeilig(mixed $s): string {
        $s = is_string($s) ? str_replace(["\r\n", "\r"], "\n", $s) : '';
        return mb_check_encoding($s, 'UTF-8') ? (string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', str_replace("\t", ' ', $s)) : throw new \InvalidArgumentException('Der Text ist nicht lesbar.');
    }

    /** Thema vorschlagen: ohne $id auf die nächste Liste; ohne Termin wartet es auf den nächsten. */
    public static function vorschlagen(string $text, array $wer, int $id = 0): int {
        $text = trim((string)preg_replace('/\n{3,}/', "\n\n", self::mehrzeilig($text)));
        if ($text === '') throw new \InvalidArgumentException('Bitte eintragen, worüber wir reden wollen.');
        if (mb_strlen($text) > self::MAX_THEMA) throw new \InvalidArgumentException('Das Thema hat höchstens ' . self::MAX_THEMA . ' Zeichen.');
        [$titel, $rest] = Fehlerbuch::teile($text);
        return self::transaktion(static function () use ($id, $titel, $rest, $wer): int {
            if ($id > 0) self::offen($id); else $id = (int)(self::naechste()['id'] ?? 0);   // unter der Sperre: Gerade schließt vielleicht jemand ab
            self::tun('INSERT INTO besprechung_themen (besprechung, pos, titel, text, login, name) VALUES (?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM besprechung_themen WHERE besprechung = ?), ?, ?, ?, ?)', [$id, $id, $titel, $rest, $wer['login'], mb_substr($wer['name'], 0, 100)]);
            return (int)Speicher::pdo()->lastInsertId();
        });
    }

    /** Vorschläge von selbst für den nächsten Termin (siehe Kopf). @return int weitere neue Dokumente, die nicht auf der Liste stehen */
    public static function vorschlaege(array $b): int {
        if ($b['stand'] !== 'offen' || (self::naechste()['id'] ?? 0) !== $b['id']) return 0;
        [$neu, $weg, $an, $mehr] = self::vergleichen($b);
        if (!$neu && !$weg && !$an) return $mehr;
        return self::transaktion(static function () use ($b): int {
            [$neu, $weg, $an, $mehr] = self::vergleichen($b);   // unter der Sperre noch einmal: Zwei PCs öffnen die Seite gleichzeitig
            foreach ($weg as $id) self::tun('DELETE FROM besprechung_themen WHERE id = ?', [$id]);
            foreach ($an as $id) self::tun('UPDATE besprechung_themen SET weg = 0 WHERE id = ?', [$id]);
            $pos = (int)self::tun('SELECT COALESCE(MAX(pos), 0) FROM besprechung_themen WHERE besprechung = ?', [$b['id']])->fetchColumn();
            foreach ($neu as [$quelle, $bezug, $titel, $unter]) self::tun('INSERT INTO besprechung_themen (besprechung, pos, titel, unter, quelle, bezug) VALUES (?, ?, ?, ?, ?, ?)', [$b['id'], ++$pos, $titel, $unter, $quelle, $bezug]);
            return $mehr;
        });
    }

    /** @return array{0:list<array{0:string,1:string,2:string,3:string}>, 1:list<int>, 2:list<int>, 3:int} neu, zu löschen, wieder zeigen, weitere Dokumente */
    private static function vergleichen(array $b): array {
        $neu = $weg = $an = $da = $ruht = $je = [];
        $offen = self::tun("SELECT t.id, t.quelle, t.bezug, t.weg, t.ergebnis, t.besprechung, (SELECT COUNT(*) FROM besprechung_aufgaben a WHERE a.thema = t.id) AS n
            FROM besprechung_themen t LEFT JOIN besprechungen b ON b.id = t.besprechung WHERE t.quelle <> '' AND (t.besprechung = 0 OR b.stand = 'offen')")->fetchAll();
        $team = array_column(Fehlerbuch::teamListe(), null, 'id');
        foreach ($offen as $t) {
            if ($t['quelle'] === 'fehler') {
                $steht = isset($team[(int)$t['bezug']]);
                if (!$steht && $t['ergebnis'] === '' && (int)$t['n'] === 0 && (int)$t['weg'] === 0) { $weg[] = (int)$t['id']; continue; }   // im Fehlerbuch abgehakt oder gelöscht
                if ($steht && (int)$t['weg'] === 1) $an[] = (int)$t['id'];
            }
            $da[$t['quelle'] . '|' . $t['bezug']] = true;
        }
        foreach ($team as $id => $_) if (!isset($da['fehler|' . $id])) $neu[] = ['fehler', (string)$id, '', ''];
        foreach (self::tun("SELECT DISTINCT t.bezug FROM besprechung_themen t JOIN besprechungen b ON b.id = t.besprechung WHERE t.quelle = 'befragung' AND (b.stand = 'abgeschlossen' OR (b.stand = 'entfallen' AND t.weg = 1)) AND b.tag > ? AND NOT EXISTS (SELECT 1 FROM besprechung_themen n WHERE n.aus = t.id)", [self::plus(self::heute(), -self::RUHE_TAGE)]) as $z) $ruht[$z['bezug']] = true;
        foreach (Befragung::unterZiel() as $f) if (!isset($da['befragung|' . $f['id']]) && !isset($ruht[$f['id']])) $neu[] = ['befragung', (string)$f['id'], $f['text'], 'Patientenbefragung · ' . Befragung::komma($f['schnitt']) . ' bei Ziel ' . Befragung::komma($f['ziel'] / 10)];
        // Seit der letzten Besprechung gültig gewordene Dokumente, je Fassung einmal
        $letzte = self::letzte();
        $seit = $letzte ? (int)$letzte['abgeschlossen_am'] : self::jetzt() - 31 * 86400;
        $dok = self::tun("SELECT v.id, v.nummer, d.titel FROM versionen v JOIN dokumente d ON d.gueltig = v.id WHERE d.archiviert = 0 AND v.vidiert_am > ? AND NOT EXISTS (SELECT 1 FROM besprechung_themen t WHERE t.quelle = 'dokument' AND t.bezug = CAST(v.id AS TEXT)) ORDER BY v.vidiert_am, v.id", [$seit])->fetchAll();
        $platz = max(0, self::MAX_DOKUMENTE - count(array_filter($offen, static fn(array $t): bool => $t['quelle'] === 'dokument' && $t['besprechung'] === $b['id'])));
        foreach (array_slice($dok, 0, $platz) as $d) $neu[] = ['dokument', (string)$d['id'], $d['titel'], ((int)$d['nummer'] === 1 ? 'Neu im Handbuch' : 'Neue Fassung im Handbuch · Version ' . (int)$d['nummer'])];
        return [$neu, $weg, $an, max(0, count($dok) - $platz)];
    }

    /** Themen zum Anzeigen mit Aufgaben; Texte des Fehlerbuchs frisch und ohne Namen. @return list<array> */
    public static function themen(int $id): array {
        $aufgaben = [];
        foreach (self::tun('SELECT * FROM besprechung_aufgaben WHERE besprechung = ? ORDER BY id', [$id]) as $a) $aufgaben[(int)$a['thema']][] = $a;
        $o = [];
        foreach (self::rohe($id) as $t) {
            $t['link'] = '';
            if ($t['quelle'] === 'fehler') {
                $e = Fehlerbuch::eintrag((int)$t['bezug']);
                [$t['titel'], $t['text']] = $e ? Fehlerbuch::teile($e['text']) : ['Eintrag im Fehlerbuch gelöscht', ''];
                $t['unter'] = $e ? Fehlerbuch::ARTEN[$e['art']][0] . ' · ' . Fehlerbuch::BEREICHE[$e['bereich']][0] . ' · ' . Ansicht::d($e['tag']) : '';
                if ($e) $t['link'] = '/fehler?e=' . $e['id'];
            } elseif ($t['quelle'] === 'dokument') {
                $d = self::tun('SELECT dokument FROM versionen WHERE id = ?', [(int)$t['bezug']])->fetchColumn();
                if ($d) $t['link'] = '/dokument/' . (int)$d;
            } elseif ($t['quelle'] === '') $t['unter'] = $t['name'] !== '' ? 'vorgeschlagen von ' . $t['name'] : '';
            $vom = (int)$t['aus'] > 0 ? self::tun('SELECT b.tag FROM besprechung_themen t JOIN besprechungen b ON b.id = t.besprechung WHERE t.id = ?', [$t['aus']])->fetchColumn() : false;
            if ($vom) $t['unter'] .= ($t['unter'] !== '' ? ' · ' : '') . 'vom ' . Ansicht::d((string)$vom) . ' mitgenommen';
            $t['aufgaben'] = $aufgaben[(int)$t['id']] ?? [];
            $o[] = $t;
        }
        return $o;
    }

    /** Thema eines offenen Termins (oder noch ohne Termin). */
    public static function thema(int $id): array {
        $t = self::tun('SELECT * FROM besprechung_themen WHERE id = ?', [$id])->fetch() ?: throw new \InvalidArgumentException('Das Thema ist nicht mehr da.');
        if ((int)$t['besprechung'] > 0) self::offen((int)$t['besprechung']);
        return $t;
    }

    /** Von der Liste nehmen bzw. wieder daraufsetzen („Rückgängig“). Ein Punkt des Fehlerbuchs steht auch dort nicht mehr auf der Liste. */
    public static function weg(int $id, bool $weg): void {
        self::transaktion(static function () use ($id, $weg): void {
            $t = self::thema($id);
            if ($weg && (trim($t['ergebnis']) !== '' || self::tun('SELECT 1 FROM besprechung_aufgaben WHERE thema = ?', [$id])->fetchColumn())) throw new \InvalidArgumentException('Zu diesem Thema steht schon etwas im Protokoll.');
            if ($t['quelle'] === 'fehler' && Fehlerbuch::eintrag((int)$t['bezug'])) Fehlerbuch::team((int)$t['bezug'], !$weg);
            self::tun('UPDATE besprechung_themen SET weg = ? WHERE id = ?', [(int)$weg, $id]);
        });
    }

    public static function vertagen(int $id, bool $ja): void { self::transaktion(static function () use ($id, $ja): void { self::thema($id); self::tun('UPDATE besprechung_themen SET vertagt = ? WHERE id = ?', [(int)$ja, $id]); }); }

    /** Hat gerade jemand das Thema heruntergenommen, während jemand anders etwas dazu eintrug, kommt es zurück: Eingetragenes verschwindet nie. */
    private static function wiederAuf(array $t): void {
        if ((int)$t['weg'] === 0) return;
        if ($t['quelle'] === 'fehler' && Fehlerbuch::eintrag((int)$t['bezug'])) Fehlerbuch::team((int)$t['bezug'], true);
        self::tun('UPDATE besprechung_themen SET weg = 0 WHERE id = ?', [$t['id']]);
    }

    /** Thema vor ein anderes stellen ($vor = 0: ans Ende). */
    public static function ordnen(int $id, int $vor): void {
        self::transaktion(static function () use ($id, $vor): void {
            $b = (int)self::thema($id)['besprechung'];
            $ids = array_values(array_diff(array_map(static fn(array $t): int => (int)$t['id'], self::rohe($b)), [$id]));
            $stelle = $vor > 0 ? array_search($vor, $ids, true) : false;
            array_splice($ids, $stelle === false ? count($ids) : $stelle, 0, [$id]);
            foreach ($ids as $i => $x) self::tun('UPDATE besprechung_themen SET pos = ? WHERE id = ?', [$i + 1, $x]);
        });
    }

    // ---- Ergebnis und Aufgaben: Speichern beim Tippen -----------------------------------------------------------------------

    /**
     * Drei Fassungen zusammenführen: $basis = was der Browser zuletzt gesehen hat, $da = was jetzt gespeichert ist, $mein = neue Eingabe. Änderungen an verschiedenen
     * Zeilen gelten beide; an derselben Stelle bleiben beide Fassungen untereinander stehen. Es geht nie etwas verloren.
     */
    public static function mischen(string $basis, string $da, string $mein, string $trenn = "\n"): string {
        if ($da === $basis || $da === $mein) return $mein;
        if ($mein === $basis) return $da;
        $b = explode($trenn, $basis); $d = explode($trenn, $da); $m = explode($trenn, $mein);
        $stelle = static function (array $b, array $x): array {
            for ($p = 0; $p < min(count($b), count($x)) && $b[$p] === $x[$p]; $p++);
            for ($s = 0; $s < min(count($b), count($x)) - $p && $b[count($b) - 1 - $s] === $x[count($x) - 1 - $s]; $s++);
            return [$p, count($b) - $s, array_slice($x, $p, count($x) - $s - $p)];
        };
        [$dv, $db, $dn] = $stelle($b, $d);
        [$mv, $mb, $mn] = $stelle($b, $m);
        if ($db <= $mv) $o = [...array_slice($b, 0, $dv), ...$dn, ...array_slice($b, $db, $mv - $db), ...$mn, ...array_slice($b, $mb)];
        elseif ($mb <= $dv) $o = [...array_slice($b, 0, $mv), ...$mn, ...array_slice($b, $mb, $dv - $mb), ...$dn, ...array_slice($b, $db)];
        else {
            $von = min($dv, $mv); $bis = max($db, $mb);
            $deren = [...array_slice($b, $von, $dv - $von), ...$dn, ...array_slice($b, $db, $bis - $db)];
            $meine = [...array_slice($b, $von, $mv - $von), ...$mn, ...array_slice($b, $mb, $bis - $mb)];
            $o = [...array_slice($b, 0, $von), ...$deren, ...array_filter($meine, static fn(string $z): bool => trim($z) !== '' && !in_array($z, $deren, true)), ...array_slice($b, $bis)];
        }
        return implode($trenn, $o);
    }

    /** Ging die Antwort auf ein Speichern verloren ($unklar = was der Browser dabei geschickt hatte) und steht genau das schon da, ist es die Basis – sonst stünde der Text doppelt da. */
    private static function basis(string $basis, string $da, array $unklar, callable $f): string {
        foreach ($unklar as $u) if ($f($u) === $da) return $da;
        return $basis;
    }

    /** @return array{wert:string} der jetzt gespeicherte Text (anders als $mein, wenn gleichzeitig jemand geschrieben hat) */
    public static function ergebnis(int $id, mixed $basis, mixed $mein, array $unklar = []): array {
        [$basis, $mein] = [self::mehrzeilig($basis), self::mehrzeilig($mein)];
        return self::transaktion(static function () use ($id, $basis, $mein, $unklar): array {
            $t = self::thema($id);
            $neu = self::mischen(self::basis($basis, $t['ergebnis'], $unklar, self::mehrzeilig(...)), $t['ergebnis'], $mein);
            if (mb_strlen($neu) > self::MAX_ERGEBNIS) throw new \InvalidArgumentException('Ein Ergebnis hat höchstens ' . self::MAX_ERGEBNIS . ' Zeichen.');
            if (trim($neu) !== '') self::wiederAuf($t);
            self::tun('UPDATE besprechung_themen SET ergebnis = ? WHERE id = ?', [$neu, $id]);
            return ['wert' => $neu];
        });
    }

    public static function aufgabe(int $id): array { return self::tun('SELECT * FROM besprechung_aufgaben WHERE id = ?', [$id])->fetch() ?: throw new \InvalidArgumentException('Die Aufgabe ist nicht mehr da.'); }

    public static function aufgabeNeu(int $thema): int {
        return self::transaktion(static function () use ($thema): int {
            $t = self::thema($thema);
            if ((int)$t['besprechung'] === 0) throw new \InvalidArgumentException('Bitte zuerst einen Termin anlegen.');
            self::wiederAuf($t);
            self::tun('INSERT INTO besprechung_aufgaben (besprechung, thema) VALUES (?, ?)', [$t['besprechung'], $thema]);
            return (int)Speicher::pdo()->lastInsertId();
        });
    }

    /** Text (nur in der eigenen Besprechung), Person oder Tag einer Aufgabe. @return array{wert:string} */
    public static function aufgabeFeld(int $id, string $feld, mixed $basis, mixed $mein, array $personen, array $unklar = []): array {
        return self::transaktion(static function () use ($id, $feld, $basis, $mein, $personen, $unklar): array {
            $a = self::aufgabe($id);
            if ((int)$a['erledigt'] > 0) throw new \InvalidArgumentException('Die Aufgabe ist schon erledigt.');
            if ($feld === 'text') {
                self::offen((int)$a['besprechung']);
                $eine = static fn(mixed $s): string => (string)preg_replace('/\s*\n\s*/', ' ', self::mehrzeilig($s));
                $neu = self::mischen(self::basis($eine($basis), $a['text'], $unklar, $eine), $a['text'], $eine($mein), ' / ');
                if (mb_strlen($neu) > self::MAX_AUFGABE) throw new \InvalidArgumentException('Eine Aufgabe hat höchstens ' . self::MAX_AUFGABE . ' Zeichen.');
                self::tun('UPDATE besprechung_aufgaben SET text = ? WHERE id = ?', [$neu, $id]);
                return ['wert' => $neu];
            }
            if ($feld !== 'login' && $feld !== 'bis') throw new \InvalidArgumentException('Unbekannte Angabe.');
            // Auswahlfelder lassen sich nicht zusammenführen: Wer später kommt, sieht erst, was gerade gewählt wurde.
            if ($mein === $a[$feld]) return ['wert' => $mein];
            if ($basis !== $a[$feld]) return ['wert' => $a[$feld], 'anders' => true];
            if ($feld === 'login') { [$l, $n] = self::person($mein, $personen, [$a['login'], $a['name']]); self::tun('UPDATE besprechung_aufgaben SET login = ?, name = ? WHERE id = ?', [$l, $n, $id]); return ['wert' => $l]; }
            $bis = Befragung::datum($mein, 'Bis wann?');
            self::tun('UPDATE besprechung_aufgaben SET bis = ? WHERE id = ?', [$bis, $id]);
            return ['wert' => $bis];
        });
    }

    public static function aufgabeLoeschen(int $id): void { self::transaktion(static function () use ($id): void { self::offen((int)self::aufgabe($id)['besprechung']); self::tun('DELETE FROM besprechung_aufgaben WHERE id = ?', [$id]); }); }

    public static function erledigt(int $id, bool $ja, array $wer): void {
        self::aufgabe($id);
        self::tun('UPDATE besprechung_aufgaben SET erledigt = ?, erledigt_name = ? WHERE id = ?', [$ja ? self::jetzt() : 0, $ja ? mb_substr($wer['name'], 0, 100) : '', $id]);
    }

    /** „Weiter offen“ in dieser Besprechung angesehen. */
    public static function weiterOffen(int $id, int $besprechung): void { self::aufgabe($id); self::offen($besprechung); self::tun('UPDATE besprechung_aufgaben SET weiter = ? WHERE id = ?', [$besprechung, $id]); }

    /** Aufgaben aus früheren Besprechungen: alle offenen und die seit der letzten Besprechung erledigten. @return list<array> */
    public static function vomLetztenMal(array $b): array {
        $seit = (int)(self::letzte($b)['abgeschlossen_am'] ?? 0);
        return self::tun("SELECT a.* FROM besprechung_aufgaben a JOIN besprechungen b ON b.id = a.besprechung WHERE a.besprechung <> ? AND a.text <> '' AND (b.stand = 'abgeschlossen' OR b.tag < ?) AND b.tag <= ? AND (a.erledigt = 0 OR a.erledigt > ?)
            ORDER BY a.erledigt > 0, a.bis = '', a.bis, a.id", [$b['id'], self::heute(), $b['tag'], $seit])->fetchAll();
    }

    /** Eigene offene Aufgaben aus abgeschlossenen (oder vergangenen) Besprechungen; ohne $login die aller Personen. @return list<array> */
    public static function meineAufgaben(string $login = ''): array {
        return self::tun("SELECT a.*, b.tag, b.stand AS bstand FROM besprechung_aufgaben a JOIN besprechungen b ON b.id = a.besprechung WHERE a.erledigt = 0 AND a.text <> '' AND a.login <> '' AND (b.stand = 'abgeschlossen' OR b.tag < ?)"
            . ($login !== '' ? ' AND a.login = ?' : '') . " ORDER BY a.bis = '', a.bis, a.id", $login !== '' ? [self::heute(), $login] : [self::heute()])->fetchAll();
    }

    // ---- Abschluss und Protokoll --------------------------------------------------------------------------------------------

    /** Letzte abgeschlossene Besprechung (mit $vor: vor dieser). */
    public static function letzte(?array $vor = null): ?array {
        return self::tun("SELECT * FROM besprechungen WHERE stand = 'abgeschlossen' AND id <> ? AND tag <= ? ORDER BY abgeschlossen_am DESC, id DESC LIMIT 1", [$vor['id'] ?? 0, $vor['tag'] ?? '9999-12-31'])->fetch() ?: null;
    }

    /** Protokoll festschreiben, allen vorlegen, offene Themen weitergeben, Punkte des Fehlerbuchs abhaken. */
    public static function abschliessen(int $id, array $personen, array $wer): void {
        self::transaktion(static function () use ($id, $personen, $wer): void {
            $b = self::offen($id);
            if ($b['tag'] > self::heute()) throw new \InvalidArgumentException('Die Besprechung ist erst am ' . Ansicht::d($b['tag']) . '.');
            self::tun("DELETE FROM besprechung_aufgaben WHERE besprechung = ? AND TRIM(text) = ''", [$id]);
            $themen = self::themen($id);
            $fertig = static fn(array $t): bool => (int)$t['vertagt'] === 0 && (trim($t['ergebnis']) !== '' || $t['aufgaben']);
            if (!array_filter($themen, static fn(array $t): bool => trim($t['ergebnis']) !== '' || (bool)$t['aufgaben'])) throw new \InvalidArgumentException('Noch steht kein Ergebnis da. Bitte bei mindestens einem Thema etwas eintragen.');
            $leute = self::anwesende($b, $personen);
            $namen = static fn(bool $da): array => array_values(array_map(static fn(array $p): string => $p['name'], array_filter($leute, static fn(array $p): bool => $p['da'] === $da)));
            $aufgabe = static fn(array $a): array => ['text' => trim($a['text']), 'name' => $a['name'], 'bis' => $a['bis']];
            $ziel = self::weitergeben($b, array_values(array_filter($themen, static fn(array $t): bool => !$fertig($t))));
            $inhalt = ['format' => 1, 'tag' => $b['tag'], 'uhr' => $b['uhr'], 'leitung' => $b['leitung_name'], 'protokoll' => $b['protokoll_name'], 'da' => $namen(true), 'nicht' => $namen(false),
                'vorher' => array_map(static fn(array $a): array => $aufgabe($a) + ['erledigt' => (int)$a['erledigt'] > 0], self::vomLetztenMal($b)),
                'themen' => array_map(static fn(array $t): array => ['titel' => $t['titel'], 'text' => $t['text'], 'unter' => $t['unter'], 'quelle' => $t['quelle'], 'ergebnis' => trim($t['ergebnis']), 'aufgaben' => array_map($aufgabe, $t['aufgaben']), 'offen' => !$fertig($t)], $themen),
                'naechster' => $ziel > 0 ? self::eine($ziel)['tag'] : '', 'von' => $wer['name']];
            foreach ($themen as $t) if ($t['quelle'] === 'fehler' && $fertig($t) && Fehlerbuch::eintrag((int)$t['bezug'])) Fehlerbuch::besprochen((int)$t['bezug'], true, $b['tag']);
            foreach ($personen as $p) self::tun('INSERT OR REPLACE INTO besprechung_lesen (besprechung, login, name, am, gelesen) VALUES (?, ?, ?, ?, ?)',
                [$id, $p['login'], $p['name'], self::jetzt(), $p['login'] === $wer['login'] ? self::jetzt() : 0]);   // wer abschließt, kennt das Protokoll
            self::tun("UPDATE besprechungen SET stand = 'abgeschlossen', abgeschlossen_am = ?, abgeschlossen_von = ?, inhalt = ?, suchtext = ? WHERE id = ?",
                [self::jetzt(), $wer['login'], (string)json_encode($inhalt, JSON_UNESCAPED_UNICODE), self::suchtext($inhalt), $id]);
        });
        self::pflege(true);
    }

    /** Ist der Abschluss noch zurückzunehmen? Sekunden, 0 = nein (Zeit um, oder ein Nachtrag steht schon da). */
    public static function rueckRest(array $b): int {
        if ($b['stand'] !== 'abgeschlossen' || self::nachtraege((int)$b['id'])) return 0;
        return max(0, (int)$b['abgeschlossen_am'] + self::RUECK - self::jetzt());
    }

    /** „Rückgängig“ gleich nach dem Abschluss: alles wieder wie vorher. */
    public static function oeffnen(int $id): void {
        self::transaktion(static function () use ($id): void {
            $b = self::eine($id);
            if (!$b || self::rueckRest($b) <= 0) throw new \InvalidArgumentException('Das Protokoll ist fertig und lässt sich nicht mehr öffnen. Ergänzungen bitte als Nachtrag.');
            foreach (self::rohe($id) as $t) {
                $e = $t['quelle'] === 'fehler' && (int)$t['vertagt'] === 0 ? Fehlerbuch::eintrag((int)$t['bezug']) : null;
                if ($e && (int)$e['team'] === 0 && $e['besprochen'] === $b['tag']) Fehlerbuch::besprochen((int)$e['id'], false);
            }
            self::zurueckholen($id);
            self::tun('DELETE FROM besprechung_lesen WHERE besprechung = ?', [$id]);
            self::tun("UPDATE besprechungen SET stand = 'offen', abgeschlossen_am = 0, abgeschlossen_von = '', inhalt = '', suchtext = '' WHERE id = ?", [$id]);
        });
    }

    /** Festgeschriebener Inhalt eines Protokolls. */
    public static function inhalt(array $b): array {
        $d = json_decode($b['inhalt'], true);
        return is_array($d) ? $d : [];
    }

    private static function suchtext(array $i): string {
        $o = [$i['leitung'], $i['protokoll'], ...$i['da']];
        foreach ($i['themen'] as $t) { array_push($o, $t['titel'], $t['text'], $t['ergebnis']); foreach ($t['aufgaben'] as $a) array_push($o, $a['text'], $a['name']); }
        return implode("\n", array_filter($o));
    }

    /** @return list<array> */
    public static function nachtraege(int $id): array { return self::tun('SELECT * FROM besprechung_nachtrag WHERE besprechung = ? ORDER BY id', [$id])->fetchAll(); }

    public static function nachtragen(int $id, mixed $text, array $wer): void {
        $text = trim(self::mehrzeilig($text));
        if ($text === '') throw new \InvalidArgumentException('Bitte den Nachtrag eintragen.');
        if (mb_strlen($text) > 2000) throw new \InvalidArgumentException('Ein Nachtrag hat höchstens 2000 Zeichen.');
        self::transaktion(static function () use ($id, $text, $wer): void {
            if ((self::eine($id)['stand'] ?? '') !== 'abgeschlossen') throw new \InvalidArgumentException('Nachträge gibt es erst nach dem Abschluss.');
            self::tun('INSERT INTO besprechung_nachtrag (besprechung, zeit, login, name, text) VALUES (?, ?, ?, ?, ?)', [$id, self::jetzt(), $wer['login'], mb_substr($wer['name'], 0, 100), $text]);
        });
    }

    /** Protokolle, neueste zuerst; mit $q alle Wörter in Text, Namen oder Nachträgen (Treffer mit Ausschnitt in „stelle“). @return list<array> */
    public static function protokolle(string $q = '', int $grenze = 0): array {
        $o = self::tun("SELECT b.id, b.tag, b.uhr, b.suchtext, (SELECT COUNT(*) FROM besprechung_lesen l WHERE l.besprechung = b.id) AS alle, (SELECT COUNT(*) FROM besprechung_lesen l WHERE l.besprechung = b.id AND l.gelesen > 0) AS gelesen
            FROM besprechungen b WHERE b.stand = 'abgeschlossen' ORDER BY b.tag DESC, b.uhr DESC, b.id DESC" . ($grenze > 0 ? ' LIMIT ' . $grenze : ''))->fetchAll();
        $woerter = array_filter(explode(' ', mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $q)))));
        if (!$woerter) return $o;
        $nach = [];
        foreach (self::tun('SELECT besprechung, text, name FROM besprechung_nachtrag') as $n) $nach[$n['besprechung']] = ($nach[$n['besprechung']] ?? '') . "\n" . $n['text'] . "\n" . $n['name'];
        $treffer = [];
        foreach ($o as $b) {
            $text = $b['suchtext'] . ($nach[$b['id']] ?? '') . "\n" . Ansicht::d($b['tag']);
            $klein = mb_strtolower($text);
            foreach ($woerter as $w) if (!str_contains($klein, $w)) continue 2;
            $b['stelle'] = '';
            foreach (explode("\n", $text) as $zeile) if (str_contains(mb_strtolower($zeile), reset($woerter))) { $b['stelle'] = mb_strimwidth($zeile, 0, 140, ' …'); break; }
            $treffer[] = $b;
        }
        return $treffer;
    }

    // ---- Kenntnisnahme ------------------------------------------------------------------------------------------------------

    /** Ungelesene Protokolle einer Person (Lesemappe). @return list<array> */
    public static function zuLesen(string $login): array {
        return self::tun("SELECT b.id, b.tag, l.am FROM besprechung_lesen l JOIN besprechungen b ON b.id = l.besprechung WHERE l.login = ? AND l.gelesen = 0 AND b.stand = 'abgeschlossen' ORDER BY b.tag, b.id", [$login])->fetchAll();
    }

    /** @return list<array> wer gelesen hat */
    public static function lesestand(int $id): array { return self::tun('SELECT * FROM besprechung_lesen WHERE besprechung = ? ORDER BY name', [$id])->fetchAll(); }

    public static function gelesen(int $id, array $wer): void {
        if (self::tun('UPDATE besprechung_lesen SET gelesen = ? WHERE besprechung = ? AND login = ? AND gelesen = 0', [self::jetzt(), $id, $wer['login']])->rowCount() === 0
            && !self::tun('SELECT 1 FROM besprechung_lesen WHERE besprechung = ? AND login = ?', [$id, $wer['login']])->fetchColumn()) throw new \InvalidArgumentException('Dieses Protokoll ist Ihnen nicht vorgelegt.');
    }

    /** Alle offenen Kenntnisnahmen (für Aufgaben und „Team heute“). @return list<array{besprechung:int,tag:string,login:string,name:string,am:int,alle:int}> */
    public static function ungelesen(): array {
        return self::tun("SELECT l.besprechung, b.tag, l.login, l.name, l.am, (SELECT COUNT(*) FROM besprechung_lesen x WHERE x.besprechung = l.besprechung) AS alle FROM besprechung_lesen l JOIN besprechungen b ON b.id = l.besprechung WHERE l.gelesen = 0 AND b.stand = 'abgeschlossen' ORDER BY b.tag, l.name")->fetchAll();
    }

    // ---- Hinweise (Startseite) ----------------------------------------------------------------------------------------------

    /** Darf diese Person die Besprechung leiten und abschließen? Mit dem Recht „vorlegen“ jede, sonst nur die, in der sie als Leitung oder Protokoll steht. */
    public static function leitet(array $b, string $login, bool $vorlegen): bool { return $vorlegen || ($login !== '' && ($login === $b['leitung'] || $login === $b['protokoll'])); }

    /** Termin heute, eigene Aufgaben, Protokolle; nur Zahlen, keine Themen. @return list<array> */
    public static function hinweise(string $login, bool $vorlegen, string $base): array {
        $o = [];
        $heute = self::heute();
        foreach (self::offene() as $b) {
            if ($b['tag'] === $heute && !$o) {
                self::vorschlaege($b);   // sonst zählte die Startseite weniger, als die Seite gleich zeigt
                $n = count(self::rohe((int)$b['id']));
                $o[] = ['titel' => 'Teambesprechung heute um ' . $b['uhr'] . ' Uhr', 'text' => $n === 1 ? '1 Thema' : $n . ' Themen', 'marke' => 'heute', 'stufe' => 'warn', 'zahl' => 0, 'link' => $base . '/besprechung?b=' . $b['id']];
            } elseif ($b['tag'] < $heute && self::begonnen((int)$b['id']) && self::leitet($b, $login, $vorlegen && $b['leitung'] === '' && $b['protokoll'] === '')) {
                $o[] = ['titel' => 'Teambesprechung vom ' . date('d.m.', (int)strtotime($b['tag'])) . ' abschließen', 'text' => 'Das Protokoll ist noch offen', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => $base . '/besprechung?b=' . $b['id']];
            }
        }
        $o = array_slice($o, 0, 2);
        $a = self::meineAufgaben($login);
        $spaet = count(array_filter($a, static fn(array $x): bool => $x['bis'] !== '' && $x['bis'] < $heute));
        if ($a) $o[] = ['titel' => count($a) === 1 ? '1 Aufgabe aus der Teambesprechung' : count($a) . ' Aufgaben aus der Teambesprechung', 'text' => 'Für Sie', 'marke' => $spaet > 0 ? $spaet . ' überfällig' : ($a[0]['bis'] !== '' ? 'bis ' . date('d.m.', (int)strtotime($a[0]['bis'])) : 'offen'),
            'stufe' => $spaet > 0 ? 'err' : 'warn', 'zahl' => count($a), 'link' => $base . '/besprechung#aufgaben'];
        $l = count(self::zuLesen($login));
        if ($l > 0) $o[] = ['titel' => $l === 1 ? '1 Protokoll der Teambesprechung zu lesen' : $l . ' Protokolle der Teambesprechung zu lesen', 'text' => 'Zur Kenntnisnahme vorgelegt', 'marke' => 'lesen', 'stufe' => 'warn', 'zahl' => $l, 'link' => $base . '/#mappe'];
        return $o;
    }
}
