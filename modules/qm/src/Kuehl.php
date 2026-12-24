<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Kühlschranktemperaturen: Kühlschränke mit Sollbereich, Messwerte, Tageswerte, Abweichungen und Lücken mit der Frage „Was wurde unternommen?“,
 * Ampel, Hinweise und die Angaben für den Monatsnachweis. Die Werte kommen aus CSV-Dateien des Messgeräts (KuehlEingang, KuehlDatei).
 * Das ist ein Nachweis, keine Alarmanlage: gemeldet wird erst, wenn eine Datei da ist. Das Programm bewertet nie, ob Impfstoffe noch brauchbar sind.
 *
 * Werte in Hundertstel Grad, Zeiten als Unix-Zeit, Tage in der Zeit der Praxis.
 */
final class Kuehl {
    public const SYMBOLE = ['spritze' => 'Impfstoffe', 'labor' => 'Labor', 'tablette' => 'Medikamente', 'thermometer' => 'Anderes'];
    public const ERWARTET = ['tag' => 'täglich', 'woche' => 'wöchentlich', 'monat' => 'monatlich'];
    /** So alt darf der letzte Wert werden, bevor „keine neuen Werte“ gemeldet wird (Sekunden): eine Datei kommt oft erst Stunden nach dem letzten Wert. */
    private const FRIST = ['tag' => 129600, 'woche' => 734400, 'monat' => 2937600];
    public const LUECKE_AB = 7200;
    public const MAX_KUEHLSCHRAENKE = 12;
    public const VORGABE = ['min' => 200, 'max' => 800, 'toleranz' => 0];
    public const JAHRE = 5;
    public const TEXT_MAX = 500;
    /** Letzte Sekunde eines Ereignisses: Der Wert, der es beendet, gehört nicht mehr dazu (sonst zählte ein Ende um 00:00 Uhr zum nächsten Tag). */
    private const SCHLUSS = "(CASE WHEN ende = 0 THEN letzte WHEN art = 'luecke' OR ende > letzte THEN ende - 1 ELSE ende END)";
    /** Für Tests: „jetzt“ */
    public static ?int $jetzt = null;

    public static function jetzt(): int { return self::$jetzt ?? time(); }

    /** @return list<array<string,mixed>> */
    public static function zeilen(string $sql, array $p = []): array { $st = Speicher::pdo()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
    public static function eine(string $sql, array $p = []): ?array { return self::zeilen($sql, $p)[0] ?? null; }
    public static function tun(string $sql, array $p = []): int { $st = Speicher::pdo()->prepare($sql); $st->execute($p); return $st->rowCount(); }

    /** Schreibvorgang mit Sperre von Anfang an (zwei Aufrufe gleichzeitig lesen sonst denselben alten Stand). */
    public static function sperre(callable $f): mixed {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try { $r = $f(); $pdo->exec('COMMIT'); return $r; }
        catch (\Throwable $e) { try { $pdo->exec('ROLLBACK'); } catch (\Throwable) { /* schon beendet */ } throw $e; }
    }

    public static function einst(string $k, string $vorgabe = ''): string { return (string)(self::eine('SELECT wert FROM einstellungen WHERE schluessel = ?', [$k])['wert'] ?? $vorgabe); }
    public static function einstSetzen(string $k, string $w): void { self::tun('INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert', [$k, $w]); }

    // ---- Zahlen und Zeiten -------------------------------------------------------------------------------------------

    public static function grad(int $w): string { return str_replace(['.', '-'], [',', "\u{2212}"], number_format($w / 100, 1, '.', '')); }
    /** Ohne überflüssige Nachkommastelle: 2, 8, 7,5 */
    public static function rund(int $w): string { return $w % 100 === 0 ? str_replace('-', "\u{2212}", (string)intdiv($w, 100)) : self::grad($w); }
    public static function tagVon(int $t): string { return date('Y-m-d', $t); }
    public static function tagBeginn(string $tag): int { return (int)strtotime($tag . ' 00:00:00'); }
    public static function naechsterTag(string $tag, int $n = 1): string { return date('Y-m-d', (int)strtotime($tag . ' 12:00:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }

    public static function dauer(int $s): string {
        $m = max(1, (int)round($s / 60));
        if ($m < 60) return $m . ' Min.';
        if ($m < 2880) return intdiv($m, 60) . ' Std.' . ($m % 60 ? ' ' . $m % 60 . ' Min.' : '');
        $h = (int)round($m / 60);
        return intdiv($h, 24) . ' Tage' . ($h % 24 ? ' ' . $h % 24 . ' Std.' : '');
    }

    // ---- Kühlschränke ------------------------------------------------------------------------------------------------

    /** Kühlschränke mit dem heute geltenden Bereich (min, max, toleranz); mit $alle auch die nicht mehr benutzten. */
    public static function liste(bool $alle = false): array {
        $o = self::zeilen('SELECT * FROM kuehlschraenke' . ($alle ? '' : ' WHERE aus = 0') . ' ORDER BY aus > 0, pos, id');
        foreach ($o as &$k) $k = self::typen($k);
        return $o;
    }

    public static function kuehlschrank(int $id): ?array { $k = self::eine('SELECT * FROM kuehlschraenke WHERE id = ?', [$id]); return $k ? self::typen($k) : null; }

    private static function typen(array $k): array {
        foreach (['id', 'abstand', 'pos', 'angelegt', 'aus'] as $f) $k[$f] = (int)$k[$f];
        return $k + self::bereich($k['id'], self::tagVon(self::jetzt()));
    }

    /** @return list<array{ab:string,min:int,max:int,toleranz:int}> */
    public static function bereiche(int $id): array {
        return array_map(static fn(array $b): array => ['ab' => $b['ab'], 'min' => (int)$b['min'], 'max' => (int)$b['max'], 'toleranz' => (int)$b['toleranz']], self::zeilen('SELECT * FROM kuehl_bereiche WHERE kuehlschrank = ? ORDER BY ab', [$id]));
    }

    /** @return array{min:int,max:int,toleranz:int} */
    public static function bereich(int $id, string $tag, ?array $liste = null): array {
        $b = self::VORGABE;
        foreach ($liste ?? self::bereiche($id) as $i => $x) if ($i === 0 || $x['ab'] <= $tag) $b = ['min' => $x['min'], 'max' => $x['max'], 'toleranz' => $x['toleranz']];
        return $b;
    }

    private static function gradLesen(mixed $x, string $was): int {
        $x = str_replace(["\u{2212}", ',', ' ', '°C', '°'], ['-', '.', '', '', ''], is_scalar($x) ? (string)$x : '');
        if (!preg_match('/^-?\d{1,2}(\.\d{1,2})?$/D', $x)) throw new \InvalidArgumentException($was . ': bitte eine Zahl in Grad eintragen, z. B. 8 oder 7,5.');
        return (int)round((float)$x * 100);
    }

    /** Adressen aus dem Feld „Absender der E-Mails“ @return list<string> */
    public static function absenderLesen(string $x): array {
        $o = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower(trim($x)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $a) {
            if (!filter_var($a, FILTER_VALIDATE_EMAIL) || strlen($a) > 200) throw new \InvalidArgumentException('„' . mb_substr($a, 0, 80) . '“ ist keine vollständige E-Mail-Adresse.');
            $o[$a] = true;
        }
        if (count($o) > 5) throw new \InvalidArgumentException('Bitte höchstens fünf Absender je Kühlschrank eintragen.');
        return array_map('strval', array_keys($o));
    }

    /**
     * Anlegen (id 0) oder ändern. Ein geänderter Sollbereich gilt ab heute; mit $rueckwirkend (nur Admin) für alle noch vorhandenen Werte.
     */
    public static function speichern(int $id, array $in, bool $rueckwirkend = false): int {
        $name = trim(preg_replace('/\s+/u', ' ', is_string($in['name'] ?? null) ? $in['name'] : '') ?? '');
        if ($name === '' || mb_strlen($name) > 60) throw new \InvalidArgumentException('Bitte einen Namen mit höchstens 60 Zeichen eintragen.');
        $symbol = isset(self::SYMBOLE[$in['symbol'] ?? '']) ? $in['symbol'] : 'spritze';
        $erwartet = isset(self::ERWARTET[$in['erwartet'] ?? '']) ? $in['erwartet'] : 'tag';
        $absender = implode(', ', self::absenderLesen(is_string($in['absender'] ?? null) ? $in['absender'] : ''));
        $kennung = trim(preg_replace('/\s+/u', ' ', is_string($in['kennung'] ?? null) ? $in['kennung'] : '') ?? '');
        if ($kennung !== '' && (mb_strlen($kennung) < 3 || mb_strlen($kennung) > 60)) throw new \InvalidArgumentException('Die Kennung des Geräts braucht 3 bis 60 Zeichen.');
        $min = self::gradLesen($in['min'] ?? '2', 'Sollbereich');
        $max = self::gradLesen($in['max'] ?? '8', 'Sollbereich');
        if ($min >= $max) throw new \InvalidArgumentException('Beim Sollbereich muss der erste Wert kleiner sein als der zweite.');
        $tol = is_scalar($in['toleranz'] ?? null) ? trim((string)$in['toleranz']) : '0';
        if (!preg_match('/^\d{0,3}$/D', $tol) || (int)$tol > 120) throw new \InvalidArgumentException('Kurze Abweichungen: bitte 0 bis 120 Minuten eintragen.');
        $tol = (int)$tol;
        return self::sperre(static function () use ($id, $name, $symbol, $erwartet, $absender, $kennung, $min, $max, $tol, $rueckwirkend): int {
            $heute = self::tagVon(self::jetzt());
            foreach (self::liste(true) as $x) {
                if ($x['id'] !== $id && mb_strtolower($x['name']) === mb_strtolower($name)) throw new \InvalidArgumentException('Einen Kühlschrank mit diesem Namen gibt es schon.');
                if ($x['id'] !== $id && $kennung !== '' && mb_strtolower($x['kennung']) === mb_strtolower($kennung)) throw new \InvalidArgumentException('Diese Kennung steht schon bei „' . $x['name'] . '“.');
            }
            if ($id === 0) {
                if (count(self::liste()) >= self::MAX_KUEHLSCHRAENKE) throw new \InvalidArgumentException('Es sind höchstens ' . self::MAX_KUEHLSCHRAENKE . ' Kühlschränke möglich.');
                self::tun('INSERT INTO kuehlschraenke (name, symbol, erwartet, absender, kennung, pos, angelegt) VALUES (?, ?, ?, ?, ?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM kuehlschraenke), ?)', [$name, $symbol, $erwartet, $absender, $kennung, self::jetzt()]);
                $id = (int)Speicher::pdo()->lastInsertId();
                self::tun('INSERT INTO kuehl_bereiche (kuehlschrank, ab, min, max, toleranz) VALUES (?, ?, ?, ?, ?)', [$id, '0000-00-00', $min, $max, $tol]);
                return $id;
            }
            $alt = self::kuehlschrank($id) ?? throw new \InvalidArgumentException('Diesen Kühlschrank gibt es nicht mehr.');
            self::tun('UPDATE kuehlschraenke SET name = ?, symbol = ?, erwartet = ?, absender = ?, kennung = ? WHERE id = ?', [$name, $symbol, $erwartet, $absender, $kennung, $id]);
            if ($rueckwirkend) {
                self::tun('DELETE FROM kuehl_bereiche WHERE kuehlschrank = ?', [$id]);
                self::tun('INSERT INTO kuehl_bereiche (kuehlschrank, ab, min, max, toleranz) VALUES (?, ?, ?, ?, ?)', [$id, '0000-00-00', $min, $max, $tol]);
                self::alleRechnen($id);
            } elseif ([$alt['min'], $alt['max'], $alt['toleranz']] !== [$min, $max, $tol]) {
                // Noch keine Werte: Dann gilt der Bereich einfach von Anfang an.
                $leer = !self::eine('SELECT 1 FROM kuehl_tage WHERE kuehlschrank = ? LIMIT 1', [$id]);
                if ($leer) self::tun('DELETE FROM kuehl_bereiche WHERE kuehlschrank = ?', [$id]);
                self::tun('INSERT INTO kuehl_bereiche (kuehlschrank, ab, min, max, toleranz) VALUES (?, ?, ?, ?, ?) ON CONFLICT (kuehlschrank, ab) DO UPDATE SET min = excluded.min, max = excluded.max, toleranz = excluded.toleranz',
                    [$id, $leer ? '0000-00-00' : $heute, $min, $max, $tol]);
                if (!$leer) self::rechnen($id, self::tagBeginn($heute), self::jetzt());
            }
            return $id;
        });
    }

    /** Nicht mehr benutzen (Werte und Nachweise bleiben) bzw. wieder benutzen. */
    public static function stilllegen(int $id, bool $aus): void { self::tun('UPDATE kuehlschraenke SET aus = ? WHERE id = ?', [$aus ? self::jetzt() : 0, $id]); }

    /** Endgültig löschen: mit allen Werten, Antworten, Nachweisen und Belegen. */
    public static function loeschen(int $id): void {
        $belege = self::zeilen("SELECT id FROM kuehl_dateien WHERE kuehlschrank = ? AND art = 'pdf'", [$id]);
        self::sperre(static function () use ($id): void {
            self::tun('DELETE FROM kuehl_werte WHERE kuehlschrank = ?', [$id]);
            self::tun("DELETE FROM kuehl_dateien WHERE kuehlschrank = ? AND status IN ('ok', 'beleg', 'zurueck')", [$id]);
            self::tun('DELETE FROM kuehlschraenke WHERE id = ?', [$id]);   // Bereiche, Tage, Ereignisse, Antworten und Aufbau hängen daran
        });
        foreach ($belege as $b) KuehlEingang::dateiWeg((int)$b['id']);
    }

    // ---- Werte -------------------------------------------------------------------------------------------------------

    /** Ab hier gibt es noch einzelne Werte; älteres ist nach der Aufbewahrungsfrist gelöscht und wird auch nicht wieder angenommen. */
    public static function werteAb(): int { return (int)self::einst('kuehl_werte_ab', '0'); }

    /**
     * Neue Werte aufnehmen. Vorhandene bleiben immer, wie sie sind; dazu kommt nur, was fehlt.
     * @param list<int> $zeit @param list<int> $wert
     * @return array{neu:int,gesamt:int,erste:int,letzte:int}
     */
    public static function aufnehmen(int $id, array $zeit, array $wert, int $datei = 0): array {
        return self::sperre(static function () use ($id, $zeit, $wert, $datei): array {
            $ab = self::werteAb();
            $st = Speicher::pdo()->prepare('INSERT OR IGNORE INTO kuehl_werte (kuehlschrank, zeit, wert, datei) VALUES (?, ?, ?, ?)');
            $neu = $erste = $letzte = $ges = 0; $nVon = $nBis = 0; $abst = []; $vor = null;
            // Dieselbe Messung einmal als „12:50“ und einmal als „12:50:23“ (E-Mail und Portal schreiben verschieden) zählt nur einmal.
            $minute = [];
            if ($zeit) {
                $da = Speicher::pdo()->prepare('SELECT zeit, wert FROM kuehl_werte WHERE kuehlschrank = ? AND zeit BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER)');
                $da->execute([$id, min($zeit) - 60, max($zeit) + 60]);
                while ($x = $da->fetch(\PDO::FETCH_NUM)) $minute[intdiv((int)$x[0], 60)] = [(int)$x[0] % 60 === 0, (int)$x[1]];
            }
            foreach ($zeit as $i => $t) {
                if ($t < $ab) continue;
                $ges++;
                if ($erste === 0 || $t < $erste) $erste = $t;
                if ($t > $letzte) $letzte = $t;
                if ($vor !== null && $t > $vor && count($abst) < 2000) $abst[] = $t - $vor;
                $vor = $t;
                $m = $minute[intdiv($t, 60)] ?? null;
                if ($m && $m[0] !== ($t % 60 === 0) && abs($m[1] - $wert[$i]) <= 5) continue;
                $st->execute([$id, $t, $wert[$i], $datei]);
                if ($st->rowCount() !== 1) continue;
                $neu++;
                if ($nVon === 0 || $t < $nVon) $nVon = $t;
                if ($t > $nBis) $nBis = $t;
            }
            if (count($abst) >= 5) { sort($abst); self::tun('UPDATE kuehlschraenke SET abstand = ? WHERE id = ?', [$abst[intdiv(count($abst), 2)], $id]); }
            if ($neu > 0) self::rechnen($id, $nVon, $nBis);
            return ['neu' => $neu, 'gesamt' => $ges, 'erste' => $erste, 'letzte' => $letzte];
        });
    }

    /** Wie viele der schon vorhandenen Zeitpunkte einen deutlich anderen Wert haben: [gleiche Zeitpunkte, davon anders] – Schutz vor der Datei eines anderen Kühlschranks. */
    public static function vergleich(int $id, array $zeit, array $wert): array {
        if (!$zeit) return [0, 0];
        $da = [];
        $st = Speicher::pdo()->prepare('SELECT zeit, wert FROM kuehl_werte WHERE kuehlschrank = ? AND zeit BETWEEN CAST(? AS INTEGER) AND CAST(? AS INTEGER) ORDER BY zeit DESC LIMIT 20000');
        $st->execute([$id, min($zeit), max($zeit)]);
        foreach ($st as $x) $da[(int)$x['zeit']] = (int)$x['wert'];
        $gleich = $anders = 0;
        foreach ($zeit as $i => $t) if (isset($da[$t])) { $gleich++; if (abs($da[$t] - $wert[$i]) > 30) $anders++; }
        return [$gleich, $anders];
    }

    /** Werte eines Zeitraums @return array{0:list<int>,1:list<int>} */
    public static function werte(int $id, int $von, int $bis): array {
        $st = Speicher::pdo()->prepare('SELECT zeit, wert FROM kuehl_werte WHERE kuehlschrank = ? AND zeit >= CAST(? AS INTEGER) AND zeit < CAST(? AS INTEGER) ORDER BY zeit');
        $st->execute([$id, $von, $bis]);
        $z = $w = [];
        while ($x = $st->fetch(\PDO::FETCH_NUM)) { $z[] = (int)$x[0]; $w[] = (int)$x[1]; }
        return [$z, $w];
    }

    public static function letzter(int $id): ?array {
        $x = self::eine('SELECT zeit, wert FROM kuehl_werte WHERE kuehlschrank = ? ORDER BY zeit DESC LIMIT 1', [$id]);
        return $x ? ['zeit' => (int)$x['zeit'], 'wert' => (int)$x['wert']] : null;
    }

    private static function alleRechnen(int $id): void {
        $x = self::eine('SELECT MIN(zeit) AS a, MAX(zeit) AS b FROM kuehl_werte WHERE kuehlschrank = ?', [$id]);
        if ($x && $x['a'] !== null) self::rechnen($id, (int)$x['a'], (int)$x['b']);
    }

    /** Werte einer Datei wieder herausnehmen (falscher Kühlschrank) und neu rechnen. */
    public static function herausnehmen(int $datei, int $id): int {
        return self::sperre(static function () use ($datei, $id): int {
            $x = self::eine('SELECT MIN(zeit) AS a, MAX(zeit) AS b FROM kuehl_werte WHERE kuehlschrank = ? AND datei = CAST(? AS INTEGER)', [$id, $datei]);
            if (!$x || $x['a'] === null) return 0;
            $n = self::tun('DELETE FROM kuehl_werte WHERE kuehlschrank = ? AND datei = CAST(? AS INTEGER)', [$id, $datei]);
            self::rechnen($id, (int)$x['a'], (int)$x['b']);
            return $n;
        });
    }

    // ---- Tageswerte, Abweichungen und Lücken -------------------------------------------------------------------------

    /** Tageswerte und Ereignisse eines Zeitraums neu bestimmen; läuft innerhalb von sperre(). */
    private static function rechnen(int $id, int $von, int $bis): void {
        self::tageRechnen($id, self::tagVon($von), self::tagVon($bis));
        self::ereignisseRechnen($id, $von, $bis);
    }

    private static function tageRechnen(int $id, string $von, string $bis): void {
        self::tun('DELETE FROM kuehl_tage WHERE kuehlschrank = ? AND tag BETWEEN ? AND ?', [$id, $von, $bis]);
        $st = Speicher::pdo()->prepare('INSERT INTO kuehl_tage (kuehlschrank, tag, min, max, anzahl, erste, letzte)
            SELECT ?, ?, MIN(wert), MAX(wert), COUNT(*), MIN(zeit), MAX(zeit) FROM kuehl_werte WHERE kuehlschrank = ? AND zeit >= CAST(? AS INTEGER) AND zeit < CAST(? AS INTEGER) HAVING COUNT(*) > 0');
        $naechster = Speicher::pdo()->prepare('SELECT MIN(zeit) FROM kuehl_werte WHERE kuehlschrank = ? AND zeit >= CAST(? AS INTEGER)');
        for ($tag = $von; $tag <= $bis; ) {
            $a = self::tagBeginn($tag);
            $morgen = self::naechsterTag($tag);
            $st->execute([$id, $tag, $id, $a, self::tagBeginn($morgen)]);
            if ($st->rowCount() === 0) {
                // Leere Tage überspringen (sonst dauert eine Datei mit einem einzigen Wert von vor zehn Jahren lange)
                $naechster->execute([$id, $a]);
                $n = $naechster->fetchColumn();
                $naechster->closeCursor();
                if (!$n) return;
                $morgen = max($morgen, self::tagVon((int)$n));
            }
            $tag = $morgen;
        }
    }

    /**
     * Abweichung = zusammenhängende Zeit außerhalb des Sollbereichs, vom ersten Wert außerhalb bis zum ersten Wert wieder darin (oder bis zu einer Lücke).
     * Lücke = länger als das Dreifache des üblichen Abstands, mindestens zwei Stunden.
     * @return list<array{art:string,beginn:int,ende:int,letzte:int,min:int,max:int,kurz:int}>
     */
    public static function finden(array $zeit, array $wert, array $bereiche, int $abstand): array {
        $n = count($zeit);
        $d = [];
        for ($i = 1; $i < $n && count($d) < 20000; $i++) $d[] = $zeit[$i] - $zeit[$i - 1];
        if (count($d) >= 10) { sort($d); $abstand = $d[intdiv(count($d), 2)]; }
        $grenze = max(self::LUECKE_AB, 3 * $abstand);
        $o = []; $lauf = null; $b = null; $tagEnde = 0;
        $zu = static function (int $ende) use (&$lauf, &$o): void {
            $dauer = ($ende ?: $lauf['letzte']) - $lauf['beginn'];
            $lauf['ende'] = $ende;
            $lauf['kurz'] = $lauf['tol'] > 0 && $dauer <= $lauf['tol'] * 60 ? 1 : 0;
            unset($lauf['tol']);
            $o[] = $lauf;
            $lauf = null;
        };
        for ($i = 0; $i < $n; $i++) {
            $t = $zeit[$i]; $w = $wert[$i];
            if ($t >= $tagEnde || $b === null) { $tag = self::tagVon($t); $b = self::bereich(0, $tag, $bereiche); $tagEnde = self::tagBeginn(self::naechsterTag($tag)); }
            if ($i > 0 && $t - $zeit[$i - 1] > $grenze) {
                // Vor der Lücke noch zu warm: Die Abweichung endet mit ihrem letzten Wert, was danach war, ist unbekannt.
                if ($lauf) { $lauf['letzte'] = $zeit[$i - 1]; $zu($zeit[$i - 1]); }
                $o[] = ['art' => 'luecke', 'beginn' => $zeit[$i - 1], 'ende' => $t, 'letzte' => $t, 'min' => $wert[$i - 1], 'max' => $w, 'kurz' => 0];
            }
            $art = $w > $b['max'] ? 'warm' : ($w < $b['min'] ? 'kalt' : '');
            if ($lauf && $lauf['art'] !== $art) $zu($t);
            if ($art === '') continue;
            if (!$lauf) $lauf = ['art' => $art, 'beginn' => $t, 'ende' => 0, 'letzte' => $t, 'min' => $w, 'max' => $w, 'kurz' => 0, 'tol' => $b['toleranz']];
            $lauf['letzte'] = $t;
            if ($w < $lauf['min']) $lauf['min'] = $w;
            if ($w > $lauf['max']) $lauf['max'] = $w;
        }
        if ($lauf) $zu(0);
        return $o;
    }

    /**
     * Neue Funde mit den vorhandenen Ereignissen abgleichen. Beantwortete bleiben mit ihrer Antwort erhalten; wird eines durch später
     * gekommene Werte deutlich schlimmer, wird noch einmal gefragt (die frühere Antwort bleibt im Verlauf).
     */
    private static function ereignisseRechnen(int $id, int $von, int $bis): void {
        $ab = self::werteAb();
        // Bis zum Rand der betroffenen Ereignisse und je einen Wert darüber hinaus lesen
        for ($runde = 0; $runde < 2000; $runde++) {
            $v = self::eine('SELECT MAX(zeit) AS z FROM kuehl_werte WHERE kuehlschrank = ? AND zeit < CAST(? AS INTEGER)', [$id, $von])['z'] ?? null;
            $n = self::eine('SELECT MIN(zeit) AS z FROM kuehl_werte WHERE kuehlschrank = ? AND zeit > CAST(? AS INTEGER)', [$id, $bis])['z'] ?? null;
            $a = $v !== null ? (int)$v : $von;
            $b = $n !== null ? (int)$n : $bis;
            $e = self::eine('SELECT MIN(beginn) AS a, MAX(CASE WHEN ende = 0 THEN letzte ELSE ende END) AS b FROM kuehl_ereignisse WHERE kuehlschrank = ? AND beginn >= CAST(? AS INTEGER) AND beginn <= CAST(? AS INTEGER) AND (ende = 0 OR ende > CAST(? AS INTEGER) OR beginn >= CAST(? AS INTEGER))', [$id, $ab, $b, $a, $a]);
            $nv = $e && $e['a'] !== null ? min($a, (int)$e['a']) : $a;
            $nb = $e && $e['b'] !== null ? max($b, (int)$e['b']) : $b;
            if ($nv >= $a && $nb <= $b) { $von = $a; $bis = $b; break; }
            $von = $nv; $bis = $nb;
        }
        $k = self::eine('SELECT abstand FROM kuehlschraenke WHERE id = ?', [$id]);
        [$z, $w] = self::werte($id, $von, $bis + 1);
        $neu = self::finden($z, $w, self::bereiche($id), (int)($k['abstand'] ?? 0));
        // Am Rand angeschnitten ist nichts: links steht ein Wert im Bereich, eine Lücke oder der erste Wert überhaupt.
        $alt = self::zeilen('SELECT * FROM kuehl_ereignisse WHERE kuehlschrank = ? AND beginn >= CAST(? AS INTEGER) AND beginn <= CAST(? AS INTEGER) AND (ende = 0 OR ende > CAST(? AS INTEGER) OR beginn >= CAST(? AS INTEGER)) ORDER BY beginn, id', [$id, $ab, $bis, $von, $von]);
        $beantwortet = $offen = [];
        foreach ($alt as $a) { $a['antworten'] = self::zeilen('SELECT * FROM kuehl_antworten WHERE ereignis = ? ORDER BY id', [(int)$a['id']]); if ($a['antworten']) $beantwortet[] = $a; else $offen[] = $a; }
        $ueber = static function (array $a, array $n): int {
            if ($a['art'] !== $n['art']) return -1;
            return min((int)$a['ende'] ?: (int)$a['letzte'], $n['ende'] ?: $n['letzte']) - max((int)$a['beginn'], $n['beginn']);
        };
        $jetzt = self::jetzt();
        $setzen = static fn(int $eid, array $n, int $off, int $erneut) => self::tun('UPDATE kuehl_ereignisse SET beginn = ?, ende = ?, letzte = ?, min = ?, max = ?, kurz = ?, offen = ?, erneut = ?, aufgehoben = 0 WHERE id = ?',
            [$n['beginn'], $n['ende'], $n['letzte'], $n['min'], $n['max'], $n['kurz'], $off, $erneut, $eid]);
        $vergeben = [];
        $schlimmer = static function (array $n, array $antworten): bool {
            foreach ($antworten as $x) {
                // Gleiche Lage wie bei einer der Antworten (halbes Grad, eine Stunde Spielraum): nicht noch einmal fragen
                $weiter = max(0, (int)$x['beginn'] - $n['beginn']) + max(0, ($n['ende'] ?: $n['letzte']) - (int)$x['letzte']);
                $extrem = $n['art'] === 'luecke' ? 0 : ($n['art'] === 'warm' ? $n['max'] - (int)$x['max'] : (int)$x['min'] - $n['min']);
                if ($weiter <= 3600 && $extrem <= 50) return false;
            }
            return true;
        };
        foreach ($beantwortet as $a) {
            $best = -1; $bw = -1;
            foreach ($neu as $i => $n) { $u = $ueber($a, $n); if ($u >= 0 && $u > $bw) { $bw = $u; $best = $i; } }
            if ($best < 0) { if ((int)$a['aufgehoben'] === 0) self::tun('UPDATE kuehl_ereignisse SET aufgehoben = ?, offen = 0, erneut = 0 WHERE id = ?', [$jetzt, (int)$a['id']]); continue; }
            if (isset($vergeben[$best])) {
                // Zwei beantwortete sind zu einem geworden: alle Antworten bleiben beim ersten.
                self::tun('UPDATE kuehl_antworten SET ereignis = ? WHERE ereignis = ?', [$vergeben[$best], (int)$a['id']]);
                self::tun('DELETE FROM kuehl_ereignisse WHERE id = ?', [(int)$a['id']]);
            } else $vergeben[$best] = (int)$a['id'];
            $eid = $vergeben[$best];
            $n = $neu[$best];
            $erneut = $n['kurz'] === 0 && $schlimmer($n, self::zeilen('SELECT * FROM kuehl_antworten WHERE ereignis = ?', [$eid])) ? 1 : 0;
            $setzen($eid, $n, $erneut, $erneut);
        }
        foreach ($neu as $i => $n) {
            if (isset($vergeben[$i])) continue;
            // Ein Teil eines schon beantworteten Zeitraums (die Lücke wurde in der Mitte gefüllt): Die Antwort gilt auch dafür.
            $mutter = null;
            foreach ($beantwortet as $a) foreach ($a['antworten'] as $x) if ($a['art'] === $n['art'] && $n['beginn'] >= (int)$x['beginn'] - 60 && ($n['ende'] ?: $n['letzte']) <= (int)$x['letzte'] + 60) { $mutter = $a; break 2; }
            $treffer = null;
            foreach ($offen as $j => $a) if ($ueber($a, $n) >= 0) { $treffer = $j; break; }
            $eid = 0;
            if ($treffer !== null) { $eid = (int)$offen[$treffer]['id']; unset($offen[$treffer]); $setzen($eid, $n, $n['kurz'] || $mutter ? 0 : 1, 0); }
            else {
                self::tun('INSERT INTO kuehl_ereignisse (kuehlschrank, art, beginn, ende, letzte, min, max, kurz, offen, angelegt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $n['art'], $n['beginn'], $n['ende'], $n['letzte'], $n['min'], $n['max'], $n['kurz'], $n['kurz'] || $mutter ? 0 : 1, $jetzt]);
                $eid = (int)Speicher::pdo()->lastInsertId();
            }
            if ($mutter) foreach ($mutter['antworten'] as $x) {
                self::tun('INSERT INTO kuehl_antworten (ereignis, zeit, login, name, wahl, text, beginn, letzte, min, max) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$eid, $x['zeit'], $x['login'], $x['name'], $x['wahl'], $x['text'], $x['beginn'], $x['letzte'], $x['min'], $x['max']]);
            }
        }
        foreach ($offen as $a) self::tun('DELETE FROM kuehl_ereignisse WHERE id = ?', [(int)$a['id']]);
    }

    // ---- Ereignisse lesen und beantworten ----------------------------------------------------------------------------

    private static function ereignisTypen(array $e, bool $antworten): array {
        foreach (['id', 'kuehlschrank', 'beginn', 'ende', 'letzte', 'min', 'max', 'kurz', 'offen', 'erneut', 'aufgehoben'] as $f) $e[$f] = (int)$e[$f];
        $e['bis'] = $e['ende'] ?: $e['letzte'];
        $e['schluss'] = $e['ende'] && ($e['art'] === 'luecke' || $e['ende'] > $e['letzte']) ? $e['ende'] - 1 : $e['bis'];
        if ($antworten) $e['antworten'] = array_map(static function (array $a): array { $a['wahl'] = json_decode((string)$a['wahl'], true) ?: []; $a['zeit'] = (int)$a['zeit']; return $a; },
            self::zeilen('SELECT * FROM kuehl_antworten WHERE ereignis = ? ORDER BY id DESC', [$e['id']]));
        return $e;
    }

    /** Ereignisse, die einen Zeitraum berühren (ohne die kurzen unter der eingestellten Dauer, außer $kurze). */
    public static function ereignisse(int $id, int $von, int $bis, bool $kurze = false, bool $aufgehoben = false): array {
        $o = self::zeilen('SELECT * FROM kuehl_ereignisse WHERE kuehlschrank = ? AND beginn < CAST(? AS INTEGER) AND ' . self::SCHLUSS . ' >= CAST(? AS INTEGER)'
            . ($kurze ? '' : ' AND kurz = 0') . ($aufgehoben ? '' : ' AND aufgehoben = 0') . ' ORDER BY beginn, id', [$id, $bis, $von]);
        return array_map(static fn(array $e): array => self::ereignisTypen($e, true), $o);
    }

    public static function ereignis(int $eid): ?array { $e = self::eine('SELECT * FROM kuehl_ereignisse WHERE id = ?', [$eid]); return $e ? self::ereignisTypen($e, true) : null; }

    /** Offene Fragen, älteste zuerst; ohne Kühlschrank die aller benutzten */
    public static function offen(int $id = 0): array {
        $o = self::zeilen('SELECT e.* FROM kuehl_ereignisse e JOIN kuehlschraenke k ON k.id = e.kuehlschrank WHERE e.offen = 1' . ($id ? ' AND e.kuehlschrank = ' . $id : ' AND k.aus = 0') . ' ORDER BY e.beginn, e.id');
        return array_map(static fn(array $e): array => self::ereignisTypen($e, false), $o);
    }

    /** Antworten zur Auswahl: Text → Symbol. Für Impfstoffe und Medikamente mit dem Wort dazu, sonst „Inhalt“. */
    public static function auswahl(array $k, string $art): array {
        $was = ['spritze' => 'Impfstoffe', 'tablette' => 'Medikamente'][$k['symbol']] ?? 'Inhalt';
        if ($art === 'luecke') return ['Strom war ausgefallen' => 'warnung', 'Nur Empfang oder Gerät gestört' => 'geraet', $was . ' geprüft, in Ordnung' => 'ansehen', $was . ' entsorgt' => 'loeschen'];
        return ($art === 'kalt' ? ['Kühlschrank wärmer eingestellt' => 'thermometer'] : ['Tür stand offen, wieder geschlossen' => 'schloss'])
            + [$was . ' umgelagert' => 'vorrat', 'Hersteller oder Apotheke gefragt' => 'telefon', $was . ' entsorgt' => 'loeschen'];
    }

    /**
     * Eintragen, was unternommen wurde – auch für mehrere Abweichungen auf einmal oder als neue Fassung einer früheren Antwort.
     * @param list<int> $ids
     */
    public static function antworten(array $ids, array $wahl, string $text, array $wer): int {
        $text = trim(preg_replace('/\R/u', ' ', $text) ?? '');
        if (mb_strlen($text) > self::TEXT_MAX) throw new \InvalidArgumentException('Der Text ist zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen).');
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || count($ids) > 200) throw new \InvalidArgumentException('Bitte die Abweichung noch einmal öffnen.');
        return self::sperre(static function () use ($ids, $wahl, $text, $wer): int {
            $n = 0;
            foreach ($ids as $eid) {
                $e = self::ereignis($eid);
                if (!$e || $e['aufgehoben'] || $e['kurz']) continue;   // inzwischen durch nachgelieferte Werte erledigt
                $k = self::kuehlschrank($e['kuehlschrank']);
                // Beim Ändern darf der frühere Wortlaut stehen bleiben (z. B. nach einem Wechsel des Symbols).
                $erlaubt = array_merge(array_keys(self::auswahl($k, $e['art'])), ...array_map(static fn(array $a): array => $a['wahl'], $e['antworten']));
                $w = array_values(array_intersect($erlaubt, array_filter($wahl, 'is_string')));
                $w = array_values(array_unique($w));
                if (!$w && $text === '') throw new \InvalidArgumentException('Bitte auswählen, was unternommen wurde, oder einen eigenen Text eintragen.');
                $l = $e['antworten'][0] ?? null;
                if ($l && !$e['offen'] && $l['wahl'] === $w && $l['text'] === $text) { $n++; continue; }
                self::tun('INSERT INTO kuehl_antworten (ereignis, zeit, login, name, wahl, text, beginn, letzte, min, max) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$eid, self::jetzt(), $wer['login'], $wer['name'], json_encode($w, JSON_UNESCAPED_UNICODE), $text, $e['beginn'], $e['bis'], $e['min'], $e['max']]);
                self::tun('UPDATE kuehl_ereignisse SET offen = 0, erneut = 0 WHERE id = ?', [$eid]);
                $n++;
            }
            if ($n === 0) throw new \InvalidArgumentException('Diese Abweichung gibt es nicht mehr, inzwischen sind weitere Werte dazugekommen.');
            return $n;
        });
    }

    // ---- Ampel und Hinweise ------------------------------------------------------------------------------------------

    /**
     * Zustand eines Kühlschranks: rot = jetzt außerhalb oder Antwort fehlt, gelb = Werte fehlen, grün = in Ordnung, grau = noch keine Werte.
     * lage = warm|kalt, wenn der letzte Wert außerhalb liegt, sonst ''.
     * @return array{farbe:string,satz:string,wert:?int,zeit:int,offen:int,luecken:int,spaet:bool,lage:string,frisch:bool}
     */
    public static function stand(array $k): array {
        $jetzt = self::jetzt();
        $l = self::letzter($k['id']);
        $z = ['warm' => 0, 'kalt' => 0, 'luecke' => 0];
        foreach (self::zeilen('SELECT art, COUNT(*) AS n FROM kuehl_ereignisse WHERE kuehlschrank = ? AND offen = 1 GROUP BY art', [$k['id']]) as $x) $z[$x['art']] = (int)$x['n'];
        $ab = $z['warm'] + $z['kalt'];
        $s = ['farbe' => 'gruen', 'satz' => 'Kühlt richtig', 'wert' => $l['wert'] ?? null, 'zeit' => $l['zeit'] ?? 0, 'offen' => $ab, 'luecken' => $z['luecke'], 'spaet' => false, 'lage' => '', 'frisch' => true];
        if (!$l) {
            $s['spaet'] = $jetzt - $k['angelegt'] > self::FRIST[$k['erwartet']];
            return ['farbe' => $s['spaet'] ? 'gelb' : 'grau', 'satz' => 'Noch keine Werte', 'frisch' => false] + $s;
        }
        $s['spaet'] = $k['aus'] === 0 && $jetzt - $l['zeit'] > self::FRIST[$k['erwartet']];
        $s['frisch'] = $jetzt - $l['zeit'] <= 93600;
        $laeuft = self::eine('SELECT art, kurz FROM kuehl_ereignisse WHERE kuehlschrank = ? AND ende = 0 AND aufgehoben = 0 ORDER BY beginn DESC LIMIT 1', [$k['id']]);
        if ($laeuft && !(int)$laeuft['kurz']) $s['lage'] = $laeuft['art'];
        $fehlt = $ab === 1 ? '1 Antwort fehlt' : $ab . ' Antworten fehlen';
        $gut = $s['frisch'] ? 'Kühlt richtig' : 'Zuletzt im Sollbereich';
        if ($s['lage'] !== '') return ['farbe' => 'rot', 'satz' => ($s['frisch'] ? 'Zu ' : 'Zuletzt zu ') . $s['lage']] + $s;
        if ($ab > 0) return ['farbe' => 'rot', 'satz' => ($laeuft ? 'Gerade kurz zu ' . $laeuft['art'] : $gut) . ', ' . $fehlt] + $s;
        if ($s['spaet']) return ['farbe' => 'gelb', 'satz' => 'Keine neuen Werte seit ' . self::seit($l['zeit'])] + $s;
        if ($laeuft) return ['farbe' => 'gelb', 'satz' => 'Gerade kurz zu ' . $laeuft['art']] + $s;
        if ($z['luecke'] > 0) return ['farbe' => 'gelb', 'satz' => $gut . ', Werte fehlten'] + $s;
        return ['satz' => $gut] + $s;
    }

    private static function seit(int $t): string {
        $tag = self::tagVon($t); $heute = self::tagVon(self::jetzt());
        return $tag === $heute ? date('H:i', $t) . ' Uhr' : ($tag === self::naechsterTag($heute, -1) ? 'gestern ' . date('H:i', $t) . ' Uhr' : (['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int)date('w', $t)] . ', ' . date('d.m.', $t)));
    }

    /** Ist die Praxis an diesem Tag geöffnet? (Paket „zeiten“ der Basis; ohne Paket Montag bis Freitag) */
    public static function praxistag(string $tag, ?array $p = null): bool {
        $wt = (int)date('N', (int)strtotime($tag . ' 12:00:00'));
        $p ??= qm_modul()->verbindung('zeiten') ?? [];
        $zu = false;
        foreach (is_array($p['ereignisse'] ?? null) ? $p['ereignisse'] : [] as $e) {
            if (!is_array($e) || ($e['von'] ?? '') > $tag || ($e['bis'] ?? '') < $tag) continue;
            if (($e['art'] ?? '') === 'sonder') return true;
            if (empty($e['stunden'])) $zu = true;   // stundenweise geschlossen bleibt ein Praxistag
        }
        if ($zu) return false;
        $w = $p['woche']['sprech'] ?? null;
        if (is_array($w) && array_filter($w)) return !empty($w[['', 'mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'][$wt]]);
        return $wt <= 5;
    }

    /** Zahl am Knopf „Kühlschrank“ wie bei den Hinweisen: offene Fragen, ausgebliebene Werte (nur an Praxistagen) und Dateien, die jemand ansehen muss. */
    public static function zahl(): int {
        $spaet = self::praxistag(self::tagVon(self::jetzt())) ? count(array_filter(self::liste(), static fn(array $k): bool => (bool)self::stand($k)['spaet'])) : 0;
        return count(self::offen()) + $spaet + KuehlEingang::zuPruefen();
    }

    /** Zeilen für die Startseite von Praxisherz: offene Abweichung rot, fehlende Werte gelb; fehlende Dateien nur an Praxistagen. */
    public static function hinweise(string $base): array {
        $o = [];
        $heute = self::tagVon(self::jetzt());
        $zeile = static fn(string $titel, string $text, string $marke, string $stufe, int $zahl, string $link): array => ['titel' => mb_substr($titel, 0, 80), 'text' => mb_substr($text, 0, 160), 'marke' => $marke, 'stufe' => $stufe, 'zahl' => $zahl, 'link' => $base . $link];
        $offen = [];
        foreach (self::offen() as $e) $offen[$e['kuehlschrank']][$e['art'] === 'luecke' ? 'luecke' : 'ab'][] = $e;
        foreach (self::liste() as $k) {
            $s = self::stand($k);
            $link = '/kuehlschrank?k=' . $k['id'];
            $ab = $offen[$k['id']]['ab'] ?? []; $lu = $offen[$k['id']]['luecke'] ?? [];
            if ($s['lage'] !== '') $o[] = $zeile($k['name'], $s['satz'] . ': ' . self::grad((int)$s['wert']) . ' °C, ' . \PraxisherzModul::wann($s['zeit']) . ' Uhr', 'jetzt ansehen', 'err', max(1, count($ab)), $link);
            elseif ($ab) {
                $e = $ab[0];
                $o[] = $zeile($k['name'], (count($ab) === 1 ? 'Am ' . date('d.m.', $e['beginn']) . ' zu ' . $e['art'] . ': ' . ($e['art'] === 'kalt' ? self::grad($e['min']) : self::grad($e['max'])) . ' °C.' : count($ab) . ' Abweichungen ohne Antwort.')
                    . ($s['frisch'] ? ' Jetzt kühlt er richtig.' : ''), 'Antwort fehlt', 'err', count($ab), $link . '&tag=' . self::tagVon($e['beginn']));
            }
            if ($lu) $o[] = $zeile($k['name'], 'Vom ' . date('d.m. H:i', $lu[0]['beginn']) . ' bis ' . date('d.m. H:i', $lu[0]['ende']) . ' Uhr fehlen Messwerte.', 'Antwort fehlt', 'warn', count($lu), $link . '&tag=' . self::tagVon($lu[0]['beginn']));
            if ($s['spaet'] && self::praxistag($heute)) $o[] = $zeile($k['name'], $s['zeit'] ? 'Letzter Messwert ' . \PraxisherzModul::wann($s['zeit']) . ' Uhr. Bitte Messgerät und E-Mail prüfen oder die CSV-Datei hochladen.' : 'Noch keine Messwerte angekommen.', 'Werte fehlen', 'warn', 1, $link);
        }
        $pruefen = KuehlEingang::wartende();
        if ($pruefen) $o[] = $zeile('Kühlschrank: ' . (count($pruefen) === 1 ? 'Datei' : count($pruefen) . ' Dateien') . ' prüfen', (string)$pruefen[0]['meldung'], 'zu prüfen', 'warn', count($pruefen), '/kuehlschrank/datei?id=' . $pruefen[0]['id']);
        usort($o, static fn(array $a, array $b): int => ($b['stufe'] === 'err') <=> ($a['stufe'] === 'err'));
        return array_slice($o, 0, 4);
    }

    // ---- Kalender und Nachweis ---------------------------------------------------------------------------------------

    /** Tageswerte eines Zeitraums, Schlüssel = Tag */
    public static function tage(int $id, string $von, string $bis): array {
        $o = [];
        foreach (self::zeilen('SELECT * FROM kuehl_tage WHERE kuehlschrank = ? AND tag BETWEEN ? AND ? ORDER BY tag', [$id, $von, $bis]) as $t) {
            foreach (['min', 'max', 'anzahl', 'erste', 'letzte'] as $f) $t[$f] = (int)$t[$f];
            $o[$t['tag']] = $t;
        }
        return $o;
    }

    public static function monatGueltig(mixed $m): bool { return is_string($m) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D', $m) === 1; }
    public static function monatDazu(string $m, int $n): string { return date('Y-m', (int)strtotime($m . '-15 12:00:00 ' . ($n >= 0 ? '+' : '') . $n . ' months')); }
    public const MONATSNAMEN = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    public const WOCHENTAGE = ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
    public static function monatText(string $m): string { return self::MONATSNAMEN[(int)substr($m, 5, 2)] . ' ' . substr($m, 0, 4); }

    /** Erster und letzter Monat mit Werten @return ?array{0:string,1:string} */
    public static function monate(int $id): ?array {
        $x = self::eine('SELECT MIN(tag) AS a, MAX(tag) AS b FROM kuehl_tage WHERE kuehlschrank = ?', [$id]);
        return $x && $x['a'] !== null ? [substr($x['a'], 0, 7), substr($x['b'], 0, 7)] : null;
    }

    /**
     * Ist der Nachweis eines Monats vollständig? Nur ohne offene Frage und ohne unbeantwortete Lücke, mit Werten bis zum Monatsende.
     * @return array{art:string,text:string,stufe:string} art = vollstaendig|offen|laeuft|fehlt|ohne (ganzer Monat in einer beantworteten Lücke)|leer
     */
    public static function monatStand(array $k, string $monat): array {
        $a = self::tagBeginn($monat . '-01'); $b = self::tagBeginn(self::monatDazu($monat, 1) . '-01');
        $heute = self::jetzt();
        $x = self::eine('SELECT COUNT(*) AS n, MIN(erste) AS e, MAX(letzte) AS l FROM kuehl_tage WHERE kuehlschrank = ? AND tag BETWEEN ? AND ?', [$k['id'], $monat . '-01', $monat . '-31']);
        $offen = 0;
        foreach (self::zeilen('SELECT 1 FROM kuehl_ereignisse WHERE kuehlschrank = ? AND offen = 1 AND beginn < CAST(? AS INTEGER) AND ' . self::SCHLUSS . ' >= CAST(? AS INTEGER)', [$k['id'], $b, $a]) as $_) $offen++;
        if ($offen) return ['art' => 'offen', 'text' => $offen === 1 ? '1 Antwort fehlt' : $offen . ' Antworten fehlen', 'stufe' => 'err'];
        if (!(int)($x['n'] ?? 0)) {
            // Lag der ganze Monat in einer beantworteten Lücke, ist das der Nachweis.
            $l = self::eine("SELECT 1 FROM kuehl_ereignisse WHERE kuehlschrank = ? AND art = 'luecke' AND aufgehoben = 0 AND beginn < CAST(? AS INTEGER) AND ende >= CAST(? AS INTEGER)", [$k['id'], $a, $b]);
            return $l ? ['art' => 'ohne', 'text' => 'keine Messwerte', 'stufe' => 'warn'] : ['art' => 'leer', 'text' => 'keine Werte', 'stufe' => ''];
        }
        if ($heute < $b) return ['art' => 'laeuft', 'text' => 'läuft noch', 'stufe' => ''];
        $grenze = max(self::LUECKE_AB, 3 * $k['abstand']);
        if ($b - (int)$x['l'] > $grenze && !self::eine('SELECT 1 FROM kuehl_werte WHERE kuehlschrank = ? AND zeit >= CAST(? AS INTEGER) LIMIT 1', [$k['id'], $b]) && !self::eine('SELECT 1 FROM kuehl_tage WHERE kuehlschrank = ? AND tag > ? LIMIT 1', [$k['id'], $monat . '-31'])) {
            return ['art' => 'fehlt', 'text' => 'Werte bis ' . date('d.m.', (int)$x['l']), 'stufe' => 'warn'];
        }
        // Erster Monat: Davor wurde nicht gemessen, das steht dabei.
        $ab = (int)$x['e'] - $a > $grenze && !self::eine("SELECT 1 FROM kuehl_ereignisse WHERE kuehlschrank = ? AND art = 'luecke' AND aufgehoben = 0 AND ende = CAST(? AS INTEGER)", [$k['id'], (int)$x['e']]);
        return ['art' => 'vollstaendig', 'text' => 'vollständig' . ($ab ? ' ab ' . date('d.m.', (int)$x['e']) : ''), 'stufe' => 'ok'];
    }

    /**
     * Fehlt an einem Tag mit Werten Zeit am Rand, ohne dass daraus eine Lücke mit Frage wird (Messung begann später oder es kam noch keine weitere
     * Datei)? „Werte ab 14:00 Uhr“ bzw. „Werte bis 08:10 Uhr“, sonst ''. So ein Tag ist nie „in Ordnung“.
     */
    public static function teilweise(array $k, array $w, array $ereignisse): string {
        $a = self::tagBeginn($w['tag']); $b = self::tagBeginn(self::naechsterTag($w['tag']));
        $grenze = max(self::LUECKE_AB, 3 * $k['abstand']);
        $luecke = static fn(int $t): bool => (bool)array_filter($ereignisse, static fn(array $e): bool => $e['art'] === 'luecke' && $e['beginn'] <= $t && $e['bis'] >= $t);
        $o = [];
        if ($w['erste'] - $a > $grenze && !$luecke($w['erste'])) $o[] = 'ab ' . date('H:i', $w['erste']);
        if (min($b, self::jetzt()) - $w['letzte'] > $grenze && !$luecke($w['letzte'])) $o[] = 'bis ' . date('H:i', $w['letzte']);
        return $o ? 'Werte ' . implode(' und ', $o) . ' Uhr' : '';
    }

    /** Alles für Druckansicht und PDF eines Monats */
    public static function nachweis(array $k, string $monat): array {
        $a = self::tagBeginn($monat . '-01'); $b = self::tagBeginn(self::monatDazu($monat, 1) . '-01');
        $tage = self::tage($k['id'], $monat . '-01', $monat . '-31');
        $alle = self::ereignisse($k['id'], $a, $b, true, true);
        $bereiche = self::bereiche($k['id']);
        $bs = [];
        for ($t = $monat . '-01', $ende = date('Y-m-t', $a); $t <= $ende; $t = self::naechsterTag($t)) {
            $x = self::bereich(0, $t, $bereiche);
            if (!$bs || end($bs)['b'] !== $x) $bs[] = ['ab' => $t, 'b' => $x];
        }
        return ['kuehlschrank' => $k, 'monat' => $monat, 'von' => $a, 'bis' => $b, 'tage' => $tage, 'stand' => self::monatStand($k, $monat), 'bereiche' => $bs,
            'abweichungen' => array_values(array_filter($alle, static fn(array $e): bool => $e['art'] !== 'luecke' && !$e['kurz'] && !$e['aufgehoben'])),
            'kurze' => count(array_filter($alle, static fn(array $e): bool => $e['kurz'] === 1 && !$e['aufgehoben'])),
            'luecken' => array_values(array_filter($alle, static fn(array $e): bool => $e['art'] === 'luecke' && !$e['aufgehoben'])),
            'aufgehoben' => array_values(array_filter($alle, static fn(array $e): bool => $e['aufgehoben'] > 0)),
            'anzahl' => array_sum(array_column($tage, 'anzahl')), 'belege' => KuehlEingang::belege($k['id'], $monat), 'zeit' => self::jetzt()];
    }

    // ---- Aufbewahrung ------------------------------------------------------------------------------------------------

    public static function jahre(): int { return max(1, min(20, (int)self::einst('kuehl_jahre', (string)self::JAHRE))); }

    public static function jahreSetzen(mixed $j): void {
        if (!is_scalar($j) || !preg_match('/^\d{1,2}$/D', (string)$j) || (int)$j < 1 || (int)$j > 20) throw new \InvalidArgumentException('Bitte 1 bis 20 Jahre eintragen.');
        self::einstSetzen('kuehl_jahre', (string)(int)$j);
        self::einstSetzen('kuehl_aufgeraeumt', '');
    }

    /** Einmal am Tag: einzelne Werte und PDF-Belege nach der Frist löschen; Tageswerte, Abweichungen und Antworten bleiben. */
    public static function aufraeumen(): void {
        $heute = self::tagVon(self::jetzt());
        if (self::einst('kuehl_aufgeraeumt') === $heute) return;
        self::einstSetzen('kuehl_aufgeraeumt', $heute);
        $ab = self::tagBeginn(date('Y-m-01', (int)strtotime($heute . ' 12:00:00 -' . self::jahre() . ' years')));
        if ($ab <= self::werteAb()) return;
        self::sperre(static function () use ($ab): void {
            self::einstSetzen('kuehl_werte_ab', (string)$ab);
            foreach (self::liste(true) as $k) self::tun('DELETE FROM kuehl_werte WHERE kuehlschrank = ? AND zeit < CAST(? AS INTEGER)', [$k['id'], $ab]);
        });
        KuehlEingang::belegeAufraeumen(date('Y-m', $ab));
    }
}
