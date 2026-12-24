<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Fehler- und Beschwerdebuch: Beinahefehler, Fehler und Beschwerden der Praxis, damit das Team daraus lernt. Eintragen dürfen alle mit Zugang zum QM,
 * bearbeiten das Recht „fehlerbuch“; wer mit Namen eingetragen hat, darf den eigenen Text ändern, solange der Eintrag neu ist.
 * Ohne Namen heißt ohne: Gespeichert werden nur Art, Bereich, Text und Tag unter einer zufälligen Nummer – nie Anmeldename, Name oder Uhrzeit.
 * Texte der Einträge gehören nie in Protokolle, Hinweise oder Adressen. Maßnahmen liegen in der Tabelle der Patientenbefragung (Befragung.php).
 */
final class Fehlerbuch {
    /** Art → [Name, Symbol, Klasse der Marke]. */
    public const ARTEN = ['beinahe' => ['Beinahefehler', 'schutz', ''], 'fehler' => ['Fehler', 'warnung', 'warn'], 'beschwerde' => ['Beschwerde', 'sms', 'info']];
    /** Bereich → [Name, Symbol]. */
    public const BEREICHE = ['empfang' => ['Empfang', 'glocke'], 'telefon' => ['Telefon', 'telefon'], 'labor' => ['Labor', 'labor'], 'rezepte' => ['Rezepte', 'tablette'],
        'impfen' => ['Impfen', 'spritze'], 'befunde' => ['Befunde', 'dokument'], 'sonstiges' => ['Sonstiges', 'mehr']];
    public const WEGE = ['telefon' => 'Telefon', 'persoenlich' => 'persönlich', 'brief' => 'Brief', 'email' => 'E-Mail', 'internet' => 'Internet'];
    public const ANTWORT = ['nein' => 'noch nicht', 'ja' => 'ja'];
    /** Stand → [Reiter, Streifen in der Liste]. */
    public const STAENDE = ['neu' => ['Neu', 'gelb'], 'arbeit' => ['In Arbeit', 'blau'], 'erledigt' => ['Erledigt', 'grau']];
    public const MAX_TEXT = 1000;
    public const MAX_ERGEBNIS = 300;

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

    // ---- Lesen --------------------------------------------------------------------------------------------------------------

    public static function eintrag(int $id): ?array { return self::tun('SELECT * FROM fehlerbuch WHERE id = ?', [$id])->fetch() ?: null; }

    private static function muss(int $id): array { return self::eintrag($id) ?? throw new \InvalidArgumentException('Der Eintrag ist nicht mehr da.'); }

    /** @return list<array> Neueste zuerst */
    public static function liste(string $stand): array { return self::tun('SELECT * FROM fehlerbuch WHERE stand = ? ORDER BY tag DESC, id DESC', [$stand])->fetchAll(); }

    /** @return array{neu:int,arbeit:int,erledigt:int} */
    public static function zahlen(): array {
        $o = ['neu' => 0, 'arbeit' => 0, 'erledigt' => 0];
        foreach (self::tun('SELECT stand, COUNT(*) AS n FROM fehlerbuch GROUP BY stand') as $z) $o[$z['stand']] = (int)$z['n'];
        return $o;
    }

    /** Eigener Eintrag, dessen Text die Person noch ändern darf. Einträge ohne Namen haben keinen Anmeldenamen und gehören niemandem. */
    public static function eigener(array $e, string $login): bool { return $login !== '' && $e['login'] === $login && $e['stand'] === 'neu'; }

    /** Einträge mit überfälliger Maßnahme („Bis wann?“ liegt vor heute). @return array<int,int> Eintrag → Zahl */
    public static function ueberfaellig(?string $heute = null): array {
        $o = [];
        foreach (self::tun("SELECT eintrag, COUNT(*) AS n FROM massnahmen WHERE eintrag > 0 AND status = 'offen' AND pruefung <> '' AND pruefung < ? GROUP BY eintrag", [$heute ?? date('Y-m-d')]) as $z) $o[(int)$z['eintrag']] = (int)$z['n'];
        return $o;
    }

    /** Einträge der letzten zwölf Monate je Bereich, häufigste zuerst. @return array<string,int> */
    public static function haeufung(?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $o = [];
        foreach (self::tun('SELECT bereich, COUNT(*) AS n FROM fehlerbuch WHERE tag > ? AND tag <= ? GROUP BY bereich', [self::vor($heute, '365'), $heute]) as $z) if (isset(self::BEREICHE[$z['bereich']])) $o[$z['bereich']] = (int)$z['n'];
        $folge = array_flip(array_keys(self::BEREICHE));
        uksort($o, static fn(string $a, string $b): int => $o[$b] <=> $o[$a] ?: $folge[$a] <=> $folge[$b]);
        return $o;
    }

    /** Beginn eines Zeitraums (Schlüssel wie Befragung::ZEITEN): zwölf Monate zählen im Kalender, „alle“ = ''. */
    public static function vor(string $heute, string $zeit): string {
        $t = new \DateTimeImmutable($heute);
        return match ($zeit) { 'alle' => '', '365' => $t->modify('-1 year')->format('Y-m-d'), default => $t->modify('-' . (int)$zeit . ' days')->format('Y-m-d') };
    }

    /** Einträge für den Nachweis mit ihren Maßnahmen. @return list<array> */
    public static function nachweis(string $zeit, ?string $heute = null): array {
        $o = self::tun('SELECT * FROM fehlerbuch WHERE tag > ? ORDER BY tag DESC, id DESC', [self::vor($heute ?? date('Y-m-d'), $zeit)])->fetchAll();
        foreach ($o as &$e) $e['massnahmen'] = Befragung::massnahmen((int)$e['id']);
        return $o;
    }

    /** Überschrift (erste Zeile) und der Rest eines Textes. @return array{0:string,1:string} */
    public static function teile(string $text): array {
        [$erste, $rest] = explode("\n", $text, 2) + [1 => ''];
        return [trim($erste), trim($rest)];
    }

    // ---- Eintragen und ändern -----------------------------------------------------------------------------------------------

    /** @return array{art:string,bereich:string,tag:string,text:string,weg:string} */
    private static function lesen(array $p, string $heute): array {
        $wahl = static fn(string $k, array $werte): string => is_string($p[$k] ?? null) && isset($werte[$p[$k]]) ? $p[$k] : '';
        $art = $wahl('art', self::ARTEN) ?: throw new \InvalidArgumentException('Bitte wählen, was es war: Beinahefehler, Fehler oder Beschwerde.');
        $bereich = $wahl('bereich', self::BEREICHE) ?: throw new \InvalidArgumentException('Bitte wählen, wo es passiert ist.');
        $text = is_string($p['text'] ?? null) ? str_replace(["\r\n", "\r"], "\n", $p['text']) : '';
        $text = trim((string)preg_replace(['/[^\S\n]+/u', '/[\x00-\x09\x0B-\x1F\x7F]/u', '/ ?\n ?/', '/\n{3,}/'], [' ', '', "\n", "\n\n"], $text));
        if ($text === '') throw new \InvalidArgumentException('Bitte in ein, zwei Sätzen schreiben, was passiert ist.');
        if (mb_strlen($text) > self::MAX_TEXT) throw new \InvalidArgumentException('Was ist passiert: höchstens ' . self::MAX_TEXT . ' Zeichen.');
        $tag = Befragung::datum($p['tag'] ?? '', 'Tag', true);
        if ($tag > $heute) throw new \InvalidArgumentException('Der Tag liegt in der Zukunft.');
        return ['art' => $art, 'bereich' => $bereich, 'tag' => $tag, 'text' => $text, 'weg' => $art === 'beschwerde' ? $wahl('weg', self::WEGE) : ''];
    }

    /** Neuer Eintrag; mit „ohne“ wird von der Person nichts gespeichert. @param array{login:string,name:string} $wer */
    public static function eintragen(array $p, array $wer, ?string $heute = null): int {
        $e = self::lesen($p, $heute ?? date('Y-m-d'));
        $ohne = !empty($p['ohne']);
        // Zufällige Nummer: Eine laufende verriete, zwischen welchen anderen Einträgen dieser entstanden ist.
        do { $id = random_int(100000, 999999999); } while (self::eintrag($id));
        self::tun('INSERT INTO fehlerbuch (id, art, bereich, tag, text, weg, login, name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $e['art'], $e['bereich'], $e['tag'], $e['text'], $e['weg'], $ohne ? '' : $wer['login'], $ohne ? '' : mb_substr($wer['name'], 0, 100)]);
        self::protokollLeeren();
        return $id;
    }

    /** Das Schreibprotokoll von SQLite (-wal) hält die Reihenfolge fest, neben Lesebestätigungen mit Name und Uhrzeit: gleich leeren. Der Eintrag ist da schon gespeichert. */
    private static function protokollLeeren(): void {
        try { Speicher::pdo()->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); } catch (\PDOException) { /* gerade belegt: spätestens beim Schließen der Datenbank */ }
    }

    /** Art, Bereich, Tag und Text ändern: mit dem Recht immer, sonst nur den eigenen Eintrag, solange er neu ist. „ohne“ nimmt nur den eigenen Namen weg (Haken beim Eintragen vergessen). */
    public static function aendern(int $id, array $p, string $login, bool $recht, ?string $heute = null): void {
        $e = self::lesen($p, $heute ?? date('Y-m-d'));
        $sql = "UPDATE fehlerbuch SET art = ?, bereich = ?, tag = ?, text = ?, weg = ?, antwort = CASE WHEN ? = '1' THEN antwort ELSE '' END WHERE id = ?";
        $werte = [$e['art'], $e['bereich'], $e['tag'], $e['text'], $e['weg'], $e['art'] === 'beschwerde' ? '1' : '0', $id];
        self::muss($id);
        // Prüfung in derselben Anweisung: Hat inzwischen jemand eine Maßnahme festgelegt, ist der Eintrag nicht mehr neu.
        $n = $recht ? self::tun($sql, $werte)->rowCount() : self::tun($sql . " AND login <> '' AND login = ? AND stand = 'neu'", [...$werte, $login])->rowCount();
        if ($n === 0) throw new \InvalidArgumentException('Ändern geht nur beim eigenen Eintrag, solange er neu ist.');
        if (!empty($p['ohne'])) {
            self::tun("UPDATE fehlerbuch SET login = '', name = '' WHERE id = ? AND login <> '' AND login = ? AND stand = 'neu'", [$id, $login]);
            self::protokollLeeren();
        }
    }

    /** Beschwerde: Weg oder Antwort setzen; '' löscht die Angabe. */
    public static function beschwerde(int $id, string $feld, string $wert): void {
        $werte = ['weg' => self::WEGE, 'antwort' => self::ANTWORT][$feld] ?? throw new \InvalidArgumentException('Unbekannte Angabe.');
        if ($wert !== '' && !isset($werte[$wert])) throw new \InvalidArgumentException('Unbekannte Angabe.');
        if (self::muss($id)['art'] !== 'beschwerde') throw new \InvalidArgumentException('Das gibt es nur bei Beschwerden.');
        self::tun("UPDATE fehlerbuch SET $feld = ? WHERE id = ?", [$wert, $id]);
    }

    // ---- Maßnahmen, Teambesprechung, Erledigen --------------------------------------------------------------------------------

    private static function offen(int $id): array {
        $e = self::muss($id);
        if ($e['stand'] === 'erledigt') throw new \InvalidArgumentException('Der Eintrag ist erledigt. Bitte zuerst wieder öffnen.');
        return $e;
    }

    /** Maßnahme zum Eintrag festlegen ($mid = 0) oder ändern; der Eintrag ist danach „In Arbeit“. */
    public static function massnahme(int $id, int $mid, array $p, array $wer, ?string $heute = null): void {
        $heute ??= date('Y-m-d');
        self::transaktion(static function () use ($id, $mid, $p, $wer, $heute): void {
            self::offen($id);
            $alt = $mid > 0 ? (Befragung::massnahme($mid, $id) ?? throw new \InvalidArgumentException('Maßnahme nicht gefunden.')) : [];
            if (Befragung::zeile($p['titel'] ?? '', 200, 'Was ändern wir?') === '') throw new \InvalidArgumentException('Bitte eintragen, was wir ändern.');
            $bis = Befragung::datum($p['pruefung'] ?? '', 'Bis wann?', true);
            if ($bis < ($alt['beschlossen'] ?? $heute)) throw new \InvalidArgumentException('„Bis wann?“ liegt vor dem Beschluss.');
            Befragung::massnahmeSpeichern($mid, ['titel' => $p['titel'], 'zustaendig' => $p['zustaendig'] ?? '', 'pruefung' => $bis] + $alt + ['beschlossen' => $heute], $wer, $heute, $id);
            self::tun("UPDATE fehlerbuch SET stand = 'arbeit' WHERE id = ?", [$id]);
        });
    }

    public static function massnahmeStatus(int $id, int $mid, bool $erledigt, ?string $heute = null): void {
        self::offen($id);
        Befragung::massnahmeStatus($mid, $erledigt, $heute, $id);
    }

    /** Ohne Maßnahme ist der Eintrag wieder „Neu“. */
    public static function massnahmeLoeschen(int $id, int $mid): void {
        self::transaktion(static function () use ($id, $mid): void {
            self::offen($id);
            Befragung::massnahmeLoeschen($mid, $id);
            if (!Befragung::massnahmen($id)) self::tun("UPDATE fehlerbuch SET stand = 'neu' WHERE id = ?", [$id]);
        });
    }

    /** Auf die Liste für die nächste Teambesprechung setzen oder wieder herunternehmen. */
    public static function team(int $id, bool $an): void {
        self::muss($id);
        self::tun("UPDATE fehlerbuch SET team = ?, besprochen = CASE WHEN ? = '1' THEN '' ELSE besprochen END WHERE id = ?", [(int)$an, $an ? '1' : '0', $id]);
    }

    /** Abhaken = besprochen (heute); Haken weg = doch noch auf der Liste. */
    public static function besprochen(int $id, bool $ja, ?string $heute = null): void {
        self::muss($id);
        self::tun('UPDATE fehlerbuch SET team = ?, besprochen = ? WHERE id = ?', [(int)!$ja, $ja ? ($heute ?? date('Y-m-d')) : '', $id]);
    }

    /** Punkte für die nächste Teambesprechung. @return list<array> */
    public static function teamListe(): array { return self::tun('SELECT * FROM fehlerbuch WHERE team = 1 ORDER BY tag DESC, id DESC')->fetchAll(); }

    /** Heute abgehakte Punkte (bleiben den Tag über sichtbar, falls ein Haken falsch war). @return list<array> */
    public static function heuteBesprochen(?string $heute = null): array { return self::tun('SELECT * FROM fehlerbuch WHERE team = 0 AND besprochen = ? ORDER BY tag DESC, id DESC', [$heute ?? date('Y-m-d')])->fetchAll(); }

    /** Erledigen mit einem Satz; offene Maßnahmen des Eintrags gelten dann auch als erledigt. */
    public static function erledigen(int $id, mixed $satz, ?string $heute = null): void {
        $heute ??= date('Y-m-d');
        if (Befragung::zeile($satz, self::MAX_ERGEBNIS, 'Was hat sich geändert?') === '') throw new \InvalidArgumentException('Bitte in einem Satz eintragen, was sich geändert hat.');
        $satz = Befragung::zeile($satz, self::MAX_ERGEBNIS, 'Was hat sich geändert?');
        self::transaktion(static function () use ($id, $satz, $heute): void {
            self::offen($id);
            self::tun("UPDATE fehlerbuch SET stand = 'erledigt', ergebnis = ?, erledigt_am = ? WHERE id = ?", [$satz, $heute, $id]);
            self::tun("UPDATE massnahmen SET status = 'erledigt', erledigt_am = ? WHERE eintrag = ? AND status = 'offen'", [$heute, $id]);
        });
    }

    /** Wieder öffnen; der Satz bleibt als Vorschlag stehen. */
    public static function oeffnen(int $id): void {
        self::muss($id);
        self::tun("UPDATE fehlerbuch SET stand = ?, erledigt_am = '' WHERE id = ?", [Befragung::massnahmen($id) ? 'arbeit' : 'neu', $id]);
    }

    public static function loeschen(int $id): void {
        self::transaktion(static function () use ($id): void {
            self::muss($id);
            self::tun('DELETE FROM massnahmen WHERE eintrag = ?', [$id]);
            self::tun('DELETE FROM fehlerbuch WHERE id = ?', [$id]);
        });
    }

    // ---- Protokoll der Teambesprechung ----------------------------------------------------------------------------------------

    /** Inhalt des Gerüsts „Teambesprechung“ mit den offenen Punkten unter „Rückmeldungen, Beschwerden und Fehler“ – ohne Namen. */
    public static function insProtokoll(string $inhalt): string {
        $punkte = '';
        foreach (self::teamListe() as $e) $punkte .= '<li>' . qm_h(str_replace("\n", ' ', $e['text'])) . ' (' . self::ARTEN[$e['art']][0] . ', ' . self::BEREICHE[$e['bereich']][0] . ', ' . Ansicht::d($e['tag']) . ')</li>';
        return $punkte === '' ? $inhalt : str_replace('<li>' . Gerueste::PUNKT_FEHLER . '</li>', '<li>' . Gerueste::PUNKT_FEHLER . '<ul>' . $punkte . '</ul></li>', $inhalt);
    }

    // ---- Hinweise (Morgenübersicht) -----------------------------------------------------------------------------------------

    /** Zähler am Knopf: neue Einträge und überfällige Maßnahmen, gleich gezählt wie in der Seitenleiste (hinweise). */
    public static function zahl(): int { return self::zahlen()['neu'] + array_sum(self::ueberfaellig()); }

    /** Nur für das Recht „fehlerbuch“; nur Zahlen, nie Texte oder Bereiche. @return list<array> */
    public static function hinweise(string $base, ?string $heute = null): array {
        $o = [];
        $n = array_sum(self::ueberfaellig($heute));
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 Maßnahme überfällig' : $n . ' Maßnahmen überfällig', 'text' => 'Fehler und Beschwerden', 'marke' => 'überfällig', 'stufe' => 'err', 'zahl' => $n, 'link' => $base . '/fehler?stand=arbeit'];
        $n = self::zahlen()['neu'];
        if ($n > 0) $o[] = ['titel' => $n === 1 ? '1 neuer Eintrag' : $n . ' neue Einträge', 'text' => 'Fehler und Beschwerden', 'marke' => 'neu', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/fehler?stand=neu'];
        return $o;
    }
}
