<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Team-Ecke neben dem Schwarzen Brett: Danke-Karten, Frage der Woche, Schätz- und Quizfragen, Team-Ziel, Held des Alltags, Steckbriefe. Alles freiwillig.
 * Mitmachen dürfen alle mit Zugang zum QM. Fragen stellen, auflösen, Ziel setzen und ziehen: das „Spaßamt“ (eine Person auf Zeit) oder wer Dokumente vorlegen darf.
 * Bewusst ohne Rangliste und ohne Zählung je Person. Schätzungen bleiben bis zur Auflösung verdeckt, auch für das Spaßamt.
 */
final class Teamecke {
    use Helfer;

    private const FORMULAR = ['als', 'freue', 'weiss'];
    public const GRUPPEN = ['g:alle' => 'das ganze Team', 'g:mfa' => 'die MFA', 'g:leitung' => 'die Praxisleitung'];
    public const ARTEN = ['schaetz' => 'Schätzfrage', 'quiz' => 'Quizfrage'];
    public const VORRAT = ['woche' => 'Frage der Woche', 'wissen' => 'Schätzfrage mit Lösung', 'praxis' => 'Schätzfrage aus der Praxis'];
    /** So viele Jahre nach dem Eintragen werden Karten, Fragen mit Antworten, Ziele, Ziehungen und Steckbriefe gelöscht. Der Fragenvorrat bleibt. */
    public const JAHRE = 1;
    /** So viele verschiedene Personen müssen eine Karte bekommen haben, bevor gezogen wird; in kleinen Teams weniger ({@see mindestens}). */
    public const LOSTOPF = 5;
    public const MAX_VORRAT = 500;

    public static function an(): bool { return Kuehl::einst('team_an', '1') === '1'; }

    /** Eigene Fragen für den Anfang: [Art, Frage, Lösung, woher die Lösung kommt, passender Monat]. */
    public const GRUND = [
        ['woche', 'Was war diese Woche richtig zum Lachen?', '', '', 0], ['woche', 'Was kommt auf den Tisch, wenn es schnell gehen muss?', '', '', 0],
        ['woche', 'Welcher Weckton ist gerade noch erträglich?', '', '', 0], ['woche', 'Welcher Film geht auswendig?', '', '', 0],
        ['woche', 'Was steht zu Hause immer im Kühlschrank?', '', '', 0], ['woche', 'Heimlich aufgeblieben als Kind: wofür?', '', '', 0],
        ['woche', 'Welche Kleinigkeit macht den Arbeitstag besser?', '', '', 0], ['woche', 'Früh auf oder lange wach?', '', '', 0],
        ['woche', 'Welches Hobby wäre einen Versuch wert?', '', '', 0], ['woche', 'Welcher Ort in der Nähe wird völlig unterschätzt?', '', '', 0],
        ['woche', 'Welcher Familienspruch fällt am häufigsten?', '', '', 0], ['woche', 'Berge, Meer oder Balkon?', '', '', 6],
        ['woche', 'Welche Eissorte geht immer?', '', '', 7], ['woche', 'Was gehört zu einem guten Herbsttag?', '', '', 10],
        ['woche', 'Welches Plätzchen darf auf keinem Teller fehlen?', '', '', 12], ['woche', 'Welcher gute Vorsatz hat wirklich einmal gehalten?', '', '', 1],
        ['wissen', 'Wie viele Knochen hat ein erwachsener Mensch?', '206', '', 0], ['wissen', 'Wie viele Tasten hat ein Klavier?', '88', '', 0],
        ['wissen', 'Wie hoch ist der Kölner Dom in Metern?', '157', '', 0], ['wissen', 'Wie viele Meter hat ein Marathon?', '42.195', '', 0],
        ['wissen', 'Wie viele chemische Elemente kennt das Periodensystem?', '118', '', 0], ['wissen', 'Wie hoch ist der Brocken in Metern?', '1.141', '', 0],
        ['wissen', 'Wie viele Stimmen hat der Bundesrat insgesamt?', '69', '', 0], ['wissen', 'Wie oft schlägt ein Herz am Tag, bei 70 Schlägen in der Minute?', '100.800', '', 0],
        ['praxis', 'Wie viele Anrufe kamen letzte Woche bei uns an?', '', 'Auswertung im Modul Telefon', 0], ['praxis', 'Wie viele Seiten haben wir letzten Monat gedruckt?', '', 'Zähler am Drucker', 0],
        ['praxis', 'Wie viele Blutabnahmen hatten wir letzte Woche?', '', 'Terminkalender', 0], ['praxis', 'Wie viele Grippeimpfungen haben wir in dieser Saison geschafft?', '', 'Abrechnung', 11],
        ['praxis', 'Wie viele Schritte sind es vom Empfang bis zum Labor?', '', 'selbst zählen', 0], ['praxis', 'Wie viele Kilo Kaffee trinken wir im Monat?', '', 'Einkauf', 0],
    ];

    // ---- Spaßamt ------------------------------------------------------------------------------------------------------------

    /** @return array{login:string,name:string,bis:string} leer, wenn niemand oder die Zeit vorbei ist */
    public static function amt(?string $heute = null): array {
        $a = json_decode(Kuehl::einst('team_amt'), true);
        return is_array($a) && ($a['bis'] ?? '') >= ($heute ?? date('Y-m-d')) ? $a : ['login' => '', 'name' => '', 'bis' => ''];
    }

    public static function leitet(string $login, bool $vorlegen, ?string $heute = null): bool { return $vorlegen || ($login !== '' && self::amt($heute)['login'] === $login); }

    private static function person(array $personen, mixed $login): array {
        foreach ($personen as $p) if (is_string($login) && $p['login'] === $login) return ['login' => $p['login'], 'name' => mb_substr($p['name'], 0, 100)];
        throw new \InvalidArgumentException('Bitte eine Person wählen.');
    }

    public static function amtSetzen(array $p, array $personen, ?string $heute = null): void {
        if (($p['login'] ?? '') === '') { Kuehl::einstSetzen('team_amt', ''); return; }
        $bis = Befragung::datum($p['bis'] ?? '', 'Bis', true);
        if ($bis < ($heute ?? date('Y-m-d'))) throw new \InvalidArgumentException('„Bis“ liegt in der Vergangenheit.');
        Kuehl::einstSetzen('team_amt', (string)json_encode(self::person($personen, $p['login']) + ['bis' => $bis], JSON_UNESCAPED_UNICODE));
    }

    // ---- Danke-Karten -------------------------------------------------------------------------------------------------------

    /** @return list<array> neueste zuerst */
    public static function danke(int $zahl = 100): array { return self::tun('SELECT * FROM team_danke ORDER BY id DESC LIMIT ' . $zahl)->fetchAll(); }

    public static function danken(array $p, array $personen, array $wer): int {
        $an = $p['an'] ?? '';
        $ziel = is_string($an) && isset(self::GRUPPEN[$an]) ? ['login' => '', 'name' => self::GRUPPEN[$an]] : self::person($personen, $an);
        if ($ziel['login'] === $wer['login']) throw new \InvalidArgumentException('Sich selbst danken geht hier nicht. Verdient hätten Sie es bestimmt.');
        $text = Befragung::zeile($p['text'] ?? '', 200, 'Wofür?', true);
        return self::transaktion(static function () use ($ziel, $text, $wer): int {
            if ($da = self::gerade('team_danke', ['login' => $wer['login'], 'an_name' => $ziel['name'], 'text' => $text])) return $da;
            self::tun('INSERT INTO team_danke (login, name, an_login, an_name, text, angelegt) VALUES (?, ?, ?, ?, ?, ?)', [$wer['login'], mb_substr($wer['name'], 0, 100), $ziel['login'], $ziel['name'], $text, time()]);
            return self::neueId();
        });
    }

    /** Weg nehmen darf die Karte, wer sie geschrieben oder bekommen hat, und wer vorlegen darf. */
    public static function dankeDarfWeg(array $d, string $login, bool $vorlegen): bool { return $vorlegen || $d['login'] === $login || $d['an_login'] === $login; }

    public static function dankeWeg(int $id, string $login, bool $vorlegen): void {
        $d = self::tun('SELECT * FROM team_danke WHERE id = ?', [$id])->fetch();
        if (!$d) return;
        if (!self::dankeDarfWeg($d, $login, $vorlegen)) throw new \InvalidArgumentException('Löschen können die Karte nur, wer sie geschrieben oder bekommen hat.');
        self::tun('DELETE FROM team_danke WHERE id = ?', [$id]);
    }

    private static function neue(string $login): int { return (int)self::tun('SELECT COUNT(*) FROM team_danke WHERE an_login = ? AND gefreut = 0', [$login])->fetchColumn(); }
    /** „Freut mich“ der beschenkten Person: Der Hinweis auf der Startseite verschwindet, und wer die Karte geschrieben hat, sieht es. */
    public static function freut(int $id, string $login): void { self::tun('UPDATE team_danke SET gefreut = 1 WHERE id = ? AND an_login = ? AND gefreut = 0', [$id, $login]); }

    // ---- Held des Alltags: Jede Karte an eine Person ist ein Los -------------------------------------------------------------------

    public static function mindestens(int $personen): int { return min(self::LOSTOPF, max(3, $personen - 1)); }

    /** @return array{karten:int,personen:int} Karten an einzelne Personen in diesem Monat (J-M) */
    public static function lostopf(string $monat): array {
        $l = self::lose($monat);
        return ['karten' => count($l), 'personen' => count(array_unique(array_column($l, 'an_login')))];
    }
    private static function lose(string $monat): array {
        $ab = (int)strtotime($monat . '-01');
        return self::tun("SELECT an_login, an_name FROM team_danke WHERE an_login <> '' AND angelegt >= ? AND angelegt < ?", [$ab, (int)strtotime('+1 month', $ab)])->fetchAll();
    }

    /** Der vorige Monat, solange er noch gezogen werden kann, sonst der laufende. '' = für beide schon gezogen. */
    public static function ziehMonat(int $personen, ?string $heute = null): string {
        $dieser = substr($heute ?? date('Y-m-d'), 0, 7);
        $voriger = date('Y-m', (int)strtotime($dieser . '-01 -1 month'));
        $da = array_column(self::helden(), 'monat');
        if (!in_array($voriger, $da, true) && self::lostopf($voriger)['personen'] >= self::mindestens($personen)) return $voriger;
        return in_array($dieser, $da, true) ? '' : $dieser;
    }

    /** @return list<array> */
    public static function helden(): array { return self::tun('SELECT * FROM team_held ORDER BY monat DESC LIMIT 12')->fetchAll(); }

    /** Einmal je Monat; eine zweite Ziehung gibt es nicht. */
    public static function ziehen(int $personen, ?string $heute = null): string {
        return self::transaktion(static function () use ($personen, $heute): string {
            $monat = self::ziehMonat($personen, $heute);
            if ($monat === '') throw new \InvalidArgumentException('Für diesen Monat ist schon gezogen.');
            $lose = self::lose($monat);
            if (count(array_unique(array_column($lose, 'an_login'))) < self::mindestens($personen)) throw new \InvalidArgumentException('Gezogen wird erst, wenn ' . self::mindestens($personen) . ' verschiedene Personen eine Karte haben.');
            $l = $lose[random_int(0, count($lose) - 1)];
            self::tun('INSERT INTO team_held (monat, name, am) VALUES (?, ?, ?)', [$monat, $l['an_name'], time()]);
            return $l['an_name'];
        });
    }

    // ---- Frage der Woche, Schätz- und Quizfragen ------------------------------------------------------------------------------------

    /** @return ?array die neueste Frage mit antworten; art = woche | raten (Schätz- oder Quizfrage) */
    public static function aktuelle(string $art): ?array {
        $f = self::tun('SELECT * FROM team_fragen WHERE art ' . ($art === 'woche' ? "= 'woche'" : "<> 'woche'") . ' ORDER BY id DESC LIMIT 1')->fetch();
        return $f ? self::mitAntworten($f) : null;
    }
    private static function mitAntworten(array $f): array { $f['antworten'] = self::tun('SELECT * FROM team_antworten WHERE frage = ? ORDER BY am, name', [$f['id']])->fetchAll(); return $f; }
    /** @return list<array> frühere Fragen mit Antworten */
    public static function fruehere(int $zahl = 12): array {
        return array_map(self::mitAntworten(...), self::tun("SELECT * FROM team_fragen WHERE stand = 'fertig' AND id NOT IN (SELECT MAX(id) FROM team_fragen GROUP BY art = 'woche') ORDER BY id DESC LIMIT " . $zahl)->fetchAll());
    }
    public static function art(int $id): string { return self::frage($id)['art']; }
    private static function frage(int $id): array { return self::tun('SELECT * FROM team_fragen WHERE id = ?', [$id])->fetch() ?: throw new \InvalidArgumentException('Die Frage ist nicht mehr da.'); }

    private static function ausVorrat(mixed $id, array $arten): ?array {
        $v = is_string($id) && ctype_digit($id) && strlen($id) < 10 ? self::tun('SELECT * FROM team_vorrat WHERE id = ?', [(int)$id])->fetch() : null;
        return $v && in_array($v['art'], $arten, true) ? $v : null;
    }

    /** Neue Frage der Woche; die vorige ist damit beendet. Eigener Text geht vor der Wahl aus dem Vorrat. */
    public static function wocheNeu(array $p, array $wer): void {
        $text = Befragung::zeile($p['frage'] ?? '', 200, 'Frage');
        $v = $text === '' ? self::ausVorrat($p['vorrat'] ?? '', ['woche']) : null;
        if ($text === '' && !$v) throw new \InvalidArgumentException('Bitte eine Frage aus dem Vorrat wählen oder selbst schreiben.');
        self::transaktion(static function () use ($text, $v, $wer): void {
            $text = $v['frage'] ?? $text;
            if (self::gerade('team_fragen', ['art' => 'woche', 'frage' => $text])) return;
            self::tun("UPDATE team_fragen SET stand = 'fertig' WHERE art = 'woche'");
            self::tun("INSERT INTO team_fragen (art, frage, login, name, angelegt) VALUES ('woche', ?, ?, ?, ?)", [$text, $wer['login'], mb_substr($wer['name'], 0, 100), time()]);
            self::verwendet($v);
        });
    }

    /** Neue Schätz- oder Quizfrage. Kommt die Lösung aus dem Vorrat, bleibt sie für alle verdeckt, und auch wer sie stellt, darf mitraten. */
    public static function ratenNeu(array $p, array $wer, ?string $heute = null): void {
        $text = Befragung::zeile($p['frage'] ?? '', 200, 'Frage');
        $v = $text === '' ? self::ausVorrat($p['vorrat'] ?? '', ['wissen', 'praxis']) : null;
        if ($text === '' && !$v) throw new \InvalidArgumentException('Bitte eine Frage aus dem Vorrat wählen oder selbst schreiben.');
        $art = $v ? 'schaetz' : (isset(self::ARTEN[$p['art'] ?? '']) ? $p['art'] : 'schaetz');
        $gewinn = Befragung::zeile($p['gewinn'] ?? '', 100, 'Zu gewinnen');
        $bis = Befragung::datum($p['bis'] ?? '', 'Tipps bis', true);
        if ($bis < ($heute ?? date('Y-m-d'))) throw new \InvalidArgumentException('„Tipps bis“ liegt in der Vergangenheit.');
        self::transaktion(static function () use ($text, $v, $art, $gewinn, $bis, $wer): void {
            $text = $v['frage'] ?? $text;
            if (self::gerade('team_fragen', ['art' => $art, 'frage' => $text])) return;
            if (self::tun("SELECT 1 FROM team_fragen WHERE art <> 'woche' AND stand = 'offen'")->fetchColumn()) throw new \InvalidArgumentException('Bitte zuerst die laufende Frage auflösen.');
            self::tun('INSERT INTO team_fragen (art, frage, gewinn, bis, loesung, login, name, angelegt) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$art, $text, $gewinn, $bis, $v && $v['art'] === 'wissen' ? $v['loesung'] : '', $wer['login'], mb_substr($wer['name'], 0, 100), time()]);
            self::verwendet($v);
        });
    }

    private static function verwendet(?array $v): void { if ($v) self::tun('UPDATE team_vorrat SET verwendet = ? WHERE id = ?', [time(), $v['id']]); }

    /** Wer die Lösung selbst kennt, weil sie nicht aus dem Vorrat kommt, rät nicht mit. */
    public static function darfRaten(array $f, string $login): bool { return $f['art'] === 'woche' || $f['loesung'] !== '' || $f['login'] !== $login; }

    /** Antwort oder Tipp; ein zweiter ersetzt den ersten. */
    public static function antworten(int $id, mixed $text, array $wer, ?string $heute = null): void {
        self::transaktion(static function () use ($id, $text, $wer, $heute): void {
            $f = self::frage($id);
            if ($f['stand'] !== 'offen') throw new \InvalidArgumentException('Die Frage ist schon beendet.');
            if ($f['art'] !== 'woche' && $f['bis'] < ($heute ?? date('Y-m-d'))) throw new \InvalidArgumentException('Die Zeit für Tipps ist vorbei.');
            if (!self::darfRaten($f, $wer['login'])) throw new \InvalidArgumentException('Sie haben die Frage gestellt und kennen die Lösung. Diesmal raten die anderen.');
            $text = Befragung::zeile($text, $f['art'] === 'woche' ? 200 : 80, $f['art'] === 'woche' ? 'Ihre Antwort' : 'Ihr Tipp', true);
            if ($f['art'] === 'schaetz' && self::zahl($text) === null) throw new \InvalidArgumentException('Bitte eine Zahl schätzen.');
            self::tun('INSERT INTO team_antworten (frage, login, name, text, am) VALUES (?, ?, ?, ?, ?) ON CONFLICT (frage, login) DO UPDATE SET text = excluded.text, am = excluded.am', [$id, $wer['login'], mb_substr($wer['name'], 0, 100), $text, time()]);
        });
    }

    /** Eigene Antwort zurücknehmen; fremde nur mit dem Recht „vorlegen“ und nur, was offen dasteht. */
    public static function antwortWeg(int $id, mixed $login, string $ich, bool $vorlegen): void {
        $f = self::frage($id);
        if ($login !== $ich && (!$vorlegen || ($f['art'] !== 'woche' && $f['stand'] === 'offen'))) throw new \InvalidArgumentException('Löschen geht nur bei der eigenen Antwort.');
        if ($f['art'] !== 'woche' && $f['stand'] !== 'offen' && !$vorlegen) throw new \InvalidArgumentException('Die Frage ist schon aufgelöst.');
        self::tun('DELETE FROM team_antworten WHERE frage = ? AND login = ?', [$id, is_string($login) ? $login : '']);
    }

    /** Erste Zahl in deutscher Schreibweise: „1.234“, „12,5“, „rund 2 000“; null = keine. */
    public static function zahl(string $s): ?float {
        $s = (string)preg_replace('/(?<=\d)[\s\x{00A0}\x{202F}](?=\d{3}(?!\d))/u', '', $s);
        if (!preg_match('/-?(?:\d{1,3}(?:\.\d{3})+(?!\d)|\d+)(?:[.,]\d+)?/', $s, $m)) return null;
        $z = $m[0];
        $z = preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/D', $z) ? strtr($z, ['.' => '', ',' => '.']) : str_replace(',', '.', $z);
        return is_finite($f = (float)$z) ? $f : null;
    }

    private static function schlicht(string $s): string { return trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s))); }

    /** Auflösen: Schätzfrage – am nächsten dran gewinnt, Quizfrage – wer das Lösungswort nennt; bei mehreren entscheidet das Los. */
    public static function aufloesen(int $id, mixed $loesung): string {
        $loesung = Befragung::zeile($loesung, 100, 'Lösung');
        return self::transaktion(static function () use ($id, $loesung): string {
            $f = self::mitAntworten(self::frage($id));
            if ($f['art'] === 'woche') throw new \InvalidArgumentException('Die Frage der Woche hat keine Lösung.');
            if ($f['stand'] !== 'offen') return (string)$f['gewinner'];
            $l = $f['loesung'] !== '' ? $f['loesung'] : $loesung;
            if ($l === '') throw new \InvalidArgumentException('Bitte die Lösung eintragen.');
            $treffer = [];
            if ($f['art'] === 'schaetz') {
                if (($soll = self::zahl($l)) === null) throw new \InvalidArgumentException('Die Lösung einer Schätzfrage braucht eine Zahl.');
                $ab = array_map(static fn(array $a): float => abs((self::zahl($a['text']) ?? INF) - $soll), $f['antworten']);
                foreach ($ab as $i => $x) if ($x === min($ab)) $treffer[] = $f['antworten'][$i];
            } else {
                if (($soll = self::schlicht($l)) === '') throw new \InvalidArgumentException('Bitte die Lösung eintragen.');
                foreach ($f['antworten'] as $a) if (str_contains(' ' . self::schlicht($a['text']) . ' ', ' ' . $soll . ' ')) $treffer[] = $a;
            }
            $g = $treffer ? $treffer[random_int(0, count($treffer) - 1)]['name'] : '';
            self::tun("UPDATE team_fragen SET stand = 'fertig', loesung = ?, gewinner = ? WHERE id = ?", [$l, $g, $id]);
            return $g;
        });
    }

    // ---- Fragenvorrat -------------------------------------------------------------------------------------------------------

    /** Noch nicht Verwendetes zuerst, darin was zu diesem Monat passt; Saisonales zur falschen Zeit nach hinten. @return list<array> */
    public static function vorrat(?int $monat = null): array {
        return self::tun('SELECT * FROM team_vorrat ORDER BY verwendet, CASE WHEN monat = ? THEN 0 WHEN monat = 0 THEN 1 ELSE 2 END, id', [$monat ?? (int)date('n')])->fetchAll();
    }

    public static function vorratNeu(array $p): void {
        $art = isset(self::VORRAT[$p['art'] ?? '']) ? $p['art'] : throw new \InvalidArgumentException('Bitte die Art wählen.');
        $frage = Befragung::zeile($p['frage'] ?? '', 200, 'Frage', true);
        $loesung = $art === 'wissen' ? Befragung::zeile($p['loesung'] ?? '', 100, 'Lösung', true) : '';
        if ($art === 'wissen' && self::zahl($loesung) === null) throw new \InvalidArgumentException('Die Lösung einer Schätzfrage braucht eine Zahl.');
        $woher = $art === 'praxis' ? Befragung::zeile($p['loesung'] ?? '', 100, 'Woher') : '';
        $monat = is_string($p['monat'] ?? null) && ctype_digit($p['monat']) && (int)$p['monat'] <= 12 ? (int)$p['monat'] : 0;
        self::transaktion(static function () use ($art, $frage, $loesung, $woher, $monat): void {
            if (self::tun('SELECT 1 FROM team_vorrat WHERE frage = ? COLLATE NOCASE', [$frage])->fetchColumn()) throw new \InvalidArgumentException('Diese Frage steht schon im Vorrat.');
            if ((int)self::tun('SELECT COUNT(*) FROM team_vorrat')->fetchColumn() >= self::MAX_VORRAT) throw new \InvalidArgumentException('Der Vorrat ist voll. Bitte erst alte Fragen löschen.');
            self::tun('INSERT INTO team_vorrat (art, frage, loesung, woher, monat) VALUES (?, ?, ?, ?, ?)', [$art, $frage, $loesung, $woher, $monat]);
        });
    }
    public static function vorratWeg(int $id): void { self::tun('DELETE FROM team_vorrat WHERE id = ?', [$id]); }

    // ---- Team-Ziel ----------------------------------------------------------------------------------------------------------

    public static function ziel(): ?array { return self::tun('SELECT * FROM team_ziele ORDER BY id DESC LIMIT 1')->fetch() ?: null; }

    public static function zielNeu(array $p): void {
        $titel = Befragung::zeile($p['titel'] ?? '', 150, 'Ziel', true);
        $lohn = Befragung::zeile($p['belohnung'] ?? '', 100, 'Belohnung', true);
        self::transaktion(static function () use ($titel, $lohn, $p): void {
            if (!self::gerade('team_ziele', ['titel' => $titel])) self::tun('INSERT INTO team_ziele (titel, belohnung, art, angelegt) VALUES (?, ?, ?, ?)', [$titel, $lohn, ($p['art'] ?? '') === 'lesen' ? 'lesen' : 'hand', time()]);
        });
    }
    public static function zielGeschafft(int $id): void { self::tun("UPDATE team_ziele SET geschafft = ? WHERE id = ? AND geschafft = 0 AND art = 'hand'", [time(), $id]); }

    /** Lesebestätigungen am Brett in diesem Monat, nur als Summe fürs ganze Team. @return array{soll:int,ist:int} */
    public static function lesestand(array $personen, ?string $heute = null): array {
        $ab = (int)strtotime(substr($heute ?? date('Y-m-d'), 0, 7) . '-01');
        $s = ['soll' => 0, 'ist' => 0];
        foreach (self::tun("SELECT id, login, lesen_bis FROM brett WHERE stand = 'aktiv' AND lesen = 1 AND ausgehaengt >= ?", [$ab])->fetchAll() as $b) {
            $da = array_column(Brett::gelesenVon((int)$b['id']), 'am', 'login');
            foreach ($personen as $p) {
                if ($p['login'] === $b['login']) continue;
                $s['soll']++;
                if (isset($da[$p['login']]) && ($b['lesen_bis'] === '' || date('Y-m-d', (int)$da[$p['login']]) <= $b['lesen_bis'])) $s['ist']++;
            }
        }
        return $s;
    }

    // ---- Steckbriefe --------------------------------------------------------------------------------------------------------

    public const STECK = ['als' => 'Meine Aufgabe hier', 'freue' => 'Das mache ich besonders gern', 'weiss' => 'Was viele überrascht'];

    /** @return list<array> */
    public static function steckbriefe(): array { return self::tun('SELECT * FROM team_steck ORDER BY am DESC LIMIT 30')->fetchAll(); }

    /** Nur der eigene; einer je Person. */
    public static function steckSpeichern(array $p, array $wer): void {
        $w = [];
        foreach (self::STECK as $f => $t) $w[] = Befragung::zeile($p[$f] ?? '', 150, $t, $f === 'als');
        self::transaktion(static function () use ($w, $p, $wer): void {
            $da = self::tun('SELECT * FROM team_steck WHERE login = ?', [$wer['login']])->fetch();
            if ($da && self::schonSo($da, $w, $p['vorher'] ?? null)) return;
            self::tun('INSERT INTO team_steck (login, name, als, freue, weiss, am) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (login) DO UPDATE SET name = excluded.name, als = excluded.als, freue = excluded.freue, weiss = excluded.weiss, am = excluded.am', [$wer['login'], mb_substr($wer['name'], 0, 100), ...$w, time()]);
        });
    }
    public static function steckWeg(mixed $login, string $ich, bool $vorlegen): void {
        if ($login !== $ich && !$vorlegen) throw new \InvalidArgumentException('Löschen geht nur beim eigenen Steckbrief.');
        self::tun('DELETE FROM team_steck WHERE login = ?', [is_string($login) ? $login : '']);
    }

    // ---- Hinweise und Löschfrist -----------------------------------------------------------------------------------------------

    public static function marke(string $csrf): string { return hash_hmac('sha256', 'praxisherz-qm-teamecke', $csrf); }

    /**
     * Zum Mitmachen in der Spalte „Team“ der Startseite (Feld „teamecke“, docs/MODUL-SCHNITTSTELLE.md). Karten nur an die Person selbst;
     * Tipps und Lösung einer Schätz- oder Quizfrage stehen nie darin, auch keine Zahl dazu.
     */
    public static function start(string $login, array $personen, string $base, string $csrf, ?string $heute = null): ?array {
        if (!self::an() || $csrf === '') return null;
        $fragen = [];
        $w = self::aktuelle('woche');
        if ($w && $w['stand'] === 'offen') $fragen[] = ['id' => (int)$w['id'], 'art' => 'woche', 'titel' => 'Frage der Woche', 'frage' => $w['frage'], 'meine' => array_column($w['antworten'], 'text', 'login')[$login] ?? '', 'zahl' => count($w['antworten']), 'link' => $base . '/teamecke#woche'];
        $r = self::aktuelle('raten');
        if ($r && $r['stand'] === 'offen' && $r['bis'] >= ($heute ?? date('Y-m-d')) && self::darfRaten($r, $login) && !in_array($login, array_column($r['antworten'], 'login'), true)) {
            $fragen[] = ['id' => (int)$r['id'], 'art' => $r['art'], 'titel' => self::ARTEN[$r['art']] . ' bis ' . date('d.m.', (int)strtotime($r['bis'])), 'frage' => $r['frage'], 'meine' => '', 'zahl' => 0, 'link' => $base . '/teamecke#raten'];
        }
        $karten = self::tun('SELECT id, name, text FROM team_danke WHERE an_login = ? AND gefreut = 0 ORDER BY id DESC LIMIT 3', [$login])->fetchAll();
        $an = [];
        foreach ($personen as $p) if ($p['login'] !== $login) $an[] = ['wert' => $p['login'], 'name' => $p['name']];
        foreach (self::GRUPPEN as $s => $n) $an[] = ['wert' => (string)$s, 'name' => $n];
        return ['ziel' => $base . '/teamecke/start', 'marke' => self::marke($csrf), 'link' => $base . '/teamecke', 'fragen' => $fragen,
            'karten' => array_map(static fn(array $d): array => ['id' => (int)$d['id'], 'von' => $d['name'], 'text' => $d['text']], $karten), 'an' => $an];
    }

    /** Knöpfe der Startseite: antwort, freut, danke. Gibt die Meldung zurück. */
    public static function startTat(array $p, array $personen, array $wer): string {
        if (!self::an()) throw new \InvalidArgumentException('Die Team-Ecke ist ausgeschaltet.');
        $id = is_int($p['id'] ?? null) ? $p['id'] : 0;
        switch ($p['art'] ?? '') {
            case 'antwort': self::antworten($id, $p['text'] ?? '', $wer); return self::art($id) === 'woche' ? 'Antwort gespeichert.' : 'Tipp gespeichert.';
            case 'freut': self::freut($id, $wer['login']); return 'Das wird gern gelesen.';
            case 'danke': self::danken($p, $personen, $wer); return 'Danke-Karte verschickt.';
        }
        throw new \InvalidArgumentException('Ungültige Anfrage.');
    }

    /** @return list<array> nur Zahlen, nie Inhalte */
    public static function hinweise(string $login, bool $vorlegen, string $base, ?string $heute = null): array {
        if (!self::an()) return [];
        $o = [];
        if (($n = self::neue($login)) > 0) $o[] = ['titel' => $n === 1 ? 'Eine Danke-Karte für Sie' : $n . ' Danke-Karten für Sie', 'text' => 'Team-Ecke', 'marke' => 'neu', 'stufe' => 'ok', 'zahl' => $n, 'link' => $base . '/teamecke#danke', 'teamecke' => true];
        $f = self::leitet($login, false, $heute) || ($vorlegen && self::amt($heute)['login'] === '') ? self::aktuelle('raten') : null;
        if ($f && $f['stand'] === 'offen' && $f['bis'] < ($heute ?? date('Y-m-d'))) $o[] = ['titel' => self::ARTEN[$f['art']] . ' auflösen', 'text' => 'Team-Ecke', 'marke' => 'fällig', 'stufe' => 'warn', 'zahl' => 1, 'link' => $base . '/teamecke#raten'];
        return $o;
    }

    public static function aufraeumen(?int $jetzt = null): void {
        $g = (int)strtotime('-' . self::JAHRE . ' year', $jetzt ?? time());
        self::transaktion(static function () use ($g): void {
            self::tun('DELETE FROM team_antworten WHERE frage IN (SELECT id FROM team_fragen WHERE angelegt < ?)', [$g]);
            foreach (['team_fragen' => 'angelegt', 'team_danke' => 'angelegt', 'team_ziele' => 'angelegt', 'team_held' => 'am', 'team_steck' => 'am'] as $t => $s) self::tun("DELETE FROM $t WHERE $s < ?", [$g]);
        });
    }
}
