<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Kurzer Auftrag oder Nachricht im Team (24.12.2026): was, für wen, bis wann – jede Person mit Zugang darf schreiben. Drei Ziele:
 * eine Person (sie hakt ab), „egal wer“ (die erste Person hakt für alle ab) und „alle“ = Nachricht, die jede Person als gelesen bestätigt.
 * Fehlt die gemeinte Person heute, erscheint ihr Auftrag bei den anderen, sobald er drängt; sonst ginge er unter.
 * Die Startseite der Basis zeigt den Wortlaut und ist am Empfang einsehbar: keine Patientennamen (Hinweis an der Eingabe).
 */
final class Auftraege {
    public const TEXT_MAX = 200;
    /** Höchstens so viele offene je Absender. */
    public const MAX_OFFEN = 30;
    /** Erledigtes bleibt so viele Tage bei der Person stehen, die es verschickt hat. */
    public const ZEIGEN_TAGE = 7;
    private const TAGE = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    private static function plus(string $tag, int $n): string { return (new \DateTimeImmutable($tag))->modify('+' . $n . ' days')->format('Y-m-d'); }

    /** Nächster Praxistag nach heute („morgen“, vor dem Wochenende Montag). */
    public static function morgen(?string $heute = null): string { return Praxistage::naechster(self::plus($heute ?? date('Y-m-d'), 1)); }

    /** „heute“, „morgen“, „Mo, 28.12.“ */
    public static function tagText(string $tag, ?string $heute = null): string {
        $heute ??= date('Y-m-d');
        if ($tag === $heute) return 'heute';
        if ($tag === self::plus($heute, 1)) return 'morgen';
        $t = (int)strtotime($tag);
        return self::TAGE[(int)date('N', $t)] . ', ' . date(substr($tag, 0, 4) === substr($heute, 0, 4) ? 'd.m.' : 'd.m.Y', $t);
    }

    /**
     * @param array{text?:mixed,an?:mixed,bis?:mixed} $in an = alle | team | p:<Anmeldename>; bis = JJJJ-MM-TT oder leer
     * @param list<array{login:string,name:string}> $personen Personenliste der Basis
     */
    public static function anlegen(array $in, array $wer, array $personen, ?int $zeit = null): int {
        $zeit ??= time();
        $heute = date('Y-m-d', $zeit);
        $namen = array_column($personen, 'name', 'login');
        $text = Aufgaben::zeile($in['text'] ?? '', 'Was ist zu tun?', self::TEXT_MAX);
        $an = is_string($in['an'] ?? null) ? $in['an'] : '';
        $login = str_starts_with($an, 'p:') ? substr($an, 2) : '';
        if ($login === '' && !in_array($an, ['alle', 'team'], true)) throw new InvalidArgumentException('Bitte wählen, für wen das ist.');
        if ($login !== '' && !isset($namen[$login])) throw new InvalidArgumentException('Diese Person gibt es nicht mehr. Bitte neu wählen.');
        $bis = is_string($in['bis'] ?? null) ? trim($in['bis']) : '';
        if ($bis !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $bis);
            if (!$d || $d->format('Y-m-d') !== $bis) throw new InvalidArgumentException('Bitte ein gültiges Datum eintragen.');
            if ($bis < $heute) throw new InvalidArgumentException('Das Datum liegt in der Vergangenheit.');
            if ($bis > self::plus($heute, 366)) throw new InvalidArgumentException('Das Datum liegt mehr als ein Jahr voraus.');
        }
        $leser = $an === 'alle' ? array_diff_key($namen, [$wer['login'] => 1]) : [];
        if ($an === 'alle' && !$leser) throw new InvalidArgumentException('Außer Ihnen hat noch niemand Zugang zu den Aufgaben.');
        $p = Speicher::pdo();
        self::aufraeumen($zeit);
        $st = $p->prepare('SELECT COUNT(*) FROM auftraege WHERE von = ? AND erledigt = 0');
        $st->execute([$wer['login']]);
        if ((int)$st->fetchColumn() >= self::MAX_OFFEN) throw new InvalidArgumentException('Von Ihnen sind schon ' . self::MAX_OFFEN . ' Aufträge offen. Bitte zuerst Altes abhaken oder zurückziehen.');
        $p->beginTransaction();
        try {
            $p->prepare('INSERT INTO auftraege (art, text, an, an_name, bis, von, von_name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$an === 'alle' ? 'nachricht' : 'auftrag', $text, $login, $login !== '' ? $namen[$login] : '', $bis, $wer['login'], $wer['name'], $zeit]);
            $id = (int)$p->lastInsertId();
            $st = $p->prepare('INSERT INTO auftrag_leser (auftrag, login, name) VALUES (?, ?, ?)');
            foreach ($leser as $l => $n) $st->execute([$id, (string)$l, $n]);
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
        return $id;
    }

    /** Löschfristen „auftraege“ (Erledigtes, auch Nachrichten, die alle gelesen haben) und „nachrichten“ (spätestens, ab dem Schreiben). Offene Aufträge bleiben. */
    public static function aufraeumen(?int $zeit = null): void {
        $p = Speicher::pdo();
        $f = tk_modul()->fristen();
        $auftraege = $f->grenze('auftraege', null, $zeit);
        $nachrichten = $f->grenze('nachrichten', null, $zeit);
        if ($auftraege !== null) $p->prepare("DELETE FROM auftraege WHERE erledigt > 0 AND erledigt < ?")->execute([$auftraege]);
        if ($nachrichten !== null) $p->prepare("DELETE FROM auftraege WHERE art = 'nachricht' AND zeit < ?")->execute([$nachrichten]);
    }

    public static function eins(int $id): ?array {
        $st = Speicher::pdo()->prepare('SELECT * FROM auftraege WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Fälligkeit im Vergleich zu heute; ein Schließtag rückt auf den nächsten Praxistag. @return array{stufe:string,text:string} */
    private static function frist(string $bis, string $heute): array {
        if ($bis === '') return ['stufe' => 'warn', 'text' => ''];
        $f = Praxistage::naechster($bis);
        if ($f < $heute) return ['stufe' => 'err', 'text' => 'überfällig seit ' . self::tagText($f, $heute)];
        return ['stufe' => $f <= self::morgen($heute) ? 'warn' : '', 'text' => 'bis ' . self::tagText($f, $heute)];
    }

    /**
     * Was diese Person zu tun oder zu lesen hat, Drängendes zuerst.
     * @param list<array{login:string,name:string,fehlt?:bool}> $personen
     * @return list<array{id:int,art:string,text:string,klein:string,stufe:string}>
     */
    public static function fuer(string $login, array $personen, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $p = Speicher::pdo();
        $da = [];
        foreach ($personen as $x) $da[$x['login']] = empty($x['fehlt']);
        $gelesen = $p->prepare('SELECT auftrag FROM auftrag_leser WHERE login = ? AND gelesen = 0');
        $gelesen->execute([$login]);
        $offen = array_fill_keys(array_map('intval', $gelesen->fetchAll(\PDO::FETCH_COLUMN)), true);
        $out = [];
        foreach ($p->query('SELECT * FROM auftraege WHERE erledigt = 0 ORDER BY zeit, id')->fetchAll() as $a) {
            $f = self::frist((string)$a['bis'], $heute);
            $fuer = '';
            if ($a['art'] === 'nachricht') {
                if (!isset($offen[(int)$a['id']])) continue;
            } elseif ($a['an'] === '') {
                if ($a['von'] === $login) continue;                 // steht bei der Person selbst unter „Von Ihnen“
                $fuer = 'für alle: Eine Person erledigt es';
            } elseif ($a['an'] !== $login) {
                $weg = !array_key_exists((string)$a['an'], $da);
                if (!$weg && ($da[$a['an']] || $f['stufe'] === '')) continue;
                $fuer = 'für ' . $a['an_name'] . ($weg ? ' (kein Zugang mehr)' : ' (fehlt heute)');
            }
            $von = $a['von'] === $login ? ($fuer === '' ? 'von Ihnen selbst' : 'von Ihnen') : 'von ' . $a['von_name'];
            $out[] = ['id' => (int)$a['id'], 'art' => (string)$a['art'], 'text' => (string)$a['text'], 'klein' => implode(' · ', array_filter([$f['text'], $fuer, $von], static fn($t) => $t !== '')), 'stufe' => $f['stufe']];
        }
        $rang = ['err' => 0, 'warn' => 1, '' => 2];
        usort($out, static fn($x, $y) => $rang[$x['stufe']] <=> $rang[$y['stufe']]);
        return $out;
    }

    /**
     * Was diese Person verschickt hat: offen, und Erledigtes der letzten Tage. Bei Nachrichten steht, wer noch nicht gelesen hat.
     * @return list<array{id:int,art:string,text:string,klein:string,offen:bool}>
     */
    public static function von(string $login, array $personen, ?int $zeit = null): array {
        $zeit ??= time();
        $heute = date('Y-m-d', $zeit);
        $fehlt = $da = [];
        foreach ($personen as $x) { $da[$x['login']] = true; if (!empty($x['fehlt'])) $fehlt[$x['login']] = true; }
        $p = Speicher::pdo();
        $st = $p->prepare('SELECT * FROM auftraege WHERE von = ? AND an <> ? AND (erledigt = 0 OR erledigt >= ?) ORDER BY erledigt > 0, zeit DESC, id DESC LIMIT 60');
        $st->execute([$login, $login, $zeit - self::ZEIGEN_TAGE * 86400]);
        $leser = $p->prepare('SELECT * FROM auftrag_leser WHERE auftrag = ? ORDER BY name');
        $out = [];
        foreach ($st->fetchAll() as $a) {
            $teile = [$a['art'] === 'nachricht' ? 'an alle' : 'für ' . ($a['an'] === '' ? 'alle (eine Person erledigt es)' : $a['an_name'] . (isset($fehlt[$a['an']]) && !$a['erledigt'] ? ' (fehlt heute)' : ''))];
            if (!$a['erledigt'] && $a['bis'] !== '') $teile[] = self::frist((string)$a['bis'], $heute)['text'];
            if ($a['art'] === 'nachricht') {
                $leser->execute([(int)$a['id']]);
                $namen = [];
                foreach ($leser->fetchAll() as $l) if (!$l['gelesen'] && isset($da[$l['login']])) $namen[] = $l['name'] . (isset($fehlt[$l['login']]) ? ' (fehlt heute)' : '');
                $teile[] = $namen ? 'noch nicht gelesen von: ' . implode(', ', $namen) : 'von allen gelesen';
                $offen = $namen !== [];
            } else {
                $offen = !$a['erledigt'];
                $teile[] = $offen ? 'offen' : 'erledigt von ' . ($a['erledigt_von'] === $login ? 'Ihnen' : $a['erledigt_name']) . ', ' . self::tagText(date('Y-m-d', (int)$a['erledigt']), $heute) . ' ' . date('H:i', (int)$a['erledigt']);
            }
            $out[] = ['id' => (int)$a['id'], 'art' => (string)$a['art'], 'text' => (string)$a['text'], 'klein' => implode(' · ', $teile), 'offen' => $offen];
        }
        return $out;
    }

    /** Abhaken bzw. „Gelesen“: nur, was bei dieser Person gerade steht (die Absenderin auch das Eigene). @return string Satz für die Meldung */
    public static function erledigen(int $id, array $wer, array $personen, ?int $zeit = null): string {
        $zeit ??= time();
        $a = self::eins($id);
        if (!$a) throw new InvalidArgumentException('Das gibt es nicht mehr. Es wurde zurückgezogen.');
        $p = Speicher::pdo();
        if ($a['art'] === 'nachricht') {
            $st = $p->prepare('UPDATE auftrag_leser SET gelesen = ? WHERE auftrag = ? AND login = ? AND gelesen = 0');
            $st->execute([$zeit, $id, $wer['login']]);
            if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diese Nachricht haben Sie schon gelesen.');
            // Haben alle gelesen, ist die Nachricht erledigt (wer keinen Zugang mehr hat, zählt nicht).
            $st = $p->prepare('SELECT login FROM auftrag_leser WHERE auftrag = ? AND gelesen = 0');
            $st->execute([$id]);
            if (!array_intersect($st->fetchAll(\PDO::FETCH_COLUMN), array_column($personen, 'login'))) $p->prepare('UPDATE auftraege SET erledigt = ? WHERE id = ? AND erledigt = 0')->execute([$zeit, $id]);
            return 'Als gelesen vermerkt.';
        }
        if ($a['erledigt']) throw new InvalidArgumentException('Schon erledigt von ' . $a['erledigt_name'] . '.');
        if ($a['von'] !== $wer['login'] && $a['an'] !== $wer['login'] && !in_array($id, array_column(self::fuer($wer['login'], $personen, date('Y-m-d', $zeit)), 'id'), true)) throw new InvalidArgumentException('Dieser Auftrag ist für ' . $a['an_name'] . '.');
        $st = $p->prepare('UPDATE auftraege SET erledigt = ?, erledigt_von = ?, erledigt_name = ? WHERE id = ? AND erledigt = 0');
        $st->execute([$zeit, $wer['login'], $wer['name'], $id]);
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Das hat gerade schon jemand erledigt.');
        return 'Auftrag erledigt.';
    }

    /** Wann diese Person selbst abgehakt bzw. gelesen hat (0 = nicht). */
    public static function meineZeit(int $id, string $login): int {
        $a = self::eins($id);
        if (!$a) return 0;
        if ($a['art'] !== 'nachricht') return $a['erledigt_von'] === $login ? (int)$a['erledigt'] : 0;
        $st = Speicher::pdo()->prepare('SELECT gelesen FROM auftrag_leser WHERE auftrag = ? AND login = ?');
        $st->execute([$id, $login]);
        return (int)$st->fetchColumn();
    }

    /** „Rückgängig“: nur das eigene Abhaken, höchstens $frist Sekunden lang. */
    public static function zurueck(int $id, array $wer, int $frist, ?int $zeit = null): void {
        $wann = self::meineZeit($id, $wer['login']);
        if ($wann === 0 || ($zeit ?? time()) - $wann > $frist) throw new InvalidArgumentException('Das lässt sich nicht mehr zurücknehmen.');
        $p = Speicher::pdo();
        $p->prepare('UPDATE auftrag_leser SET gelesen = 0 WHERE auftrag = ? AND login = ?')->execute([$id, $wer['login']]);
        $p->prepare("UPDATE auftraege SET erledigt = 0, erledigt_von = '', erledigt_name = '' WHERE id = ?")->execute([$id]);
    }

    /** Zurückziehen (löschen) darf nur, wer es geschrieben hat, sonst die Praxisleitung ($leitung). */
    public static function loeschen(int $id, array $wer, bool $leitung = false): void {
        $a = self::eins($id);
        if (!$a) throw new InvalidArgumentException('Das ist schon zurückgezogen.');
        if (!$leitung && $a['von'] !== $wer['login']) throw new InvalidArgumentException('Zurückziehen kann nur ' . $a['von_name'] . '.');
        Speicher::pdo()->prepare('DELETE FROM auftraege WHERE id = ?')->execute([$id]);
    }

    public static function marke(string $csrf): string { return hash_hmac('sha256', 'praxisherz-tasks-auftrag', $csrf); }

    /** Auswahl „Bis wann?“: Wert → Text. @return array<string,string> */
    public static function fristen(?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $m = self::morgen($heute);
        return ['' => 'ohne Datum', $heute => 'heute', $m => self::tagText($m, $heute)];
    }

    /** Feld „auftraege“ der Hinweis-Antwort für die Startseite der Basis (docs/MODUL-SCHNITTSTELLE.md). */
    public static function melden(array $wer, array $personen, string $basis, string $csrf, int $sekunden): array {
        $liste = [];
        foreach ($personen as $p) $liste[] = ['wert' => 'p:' . $p['login'], 'name' => $p['login'] === $wer['login'] ? 'mich selbst' : $p['name'] . (!empty($p['fehlt']) ? ' (fehlt heute)' : '')];
        usort($liste, static fn($x, $y) => strcoll($x['name'], $y['name']));
        $fristen = [];
        foreach (self::fristen() as $w => $t) $fristen[] = ['wert' => (string)$w, 'name' => $t];
        return ['ziel' => $basis . '/auftrag', 'marke' => self::marke($csrf), 'link' => $basis . '/#auftraege', 'sekunden' => $sekunden, 'personen' => $liste, 'fristen' => $fristen,
            'fuer' => Praxistage::zu() ? [] : self::fuer($wer['login'], $personen), 'von' => self::von($wer['login'], $personen)];
    }
}
