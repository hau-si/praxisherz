<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Lehrpraxis: Blockpraktikum, Famulatur und Praktisches Jahr. Bewusst getrennt von den Personalakten (eigene Tabellen `lehr_*`): Praktikantinnen
 * und Praktikanten stehen nie in Team, Dienstplan, Urlaubsplan oder Stempeluhr und stempeln nicht. Zeiträume je Person (auch mehrere, z. B. 2 × 1
 * Woche), Höchstzahl gleichzeitig (Einstellung `lehr_max`, Vorgabe 1), gesperrte Zeiträume, Dokumente (PDF) und ein Archiv.
 */
final class Lehrpraxis {
    public const ARTEN = ['block' => 'Blockpraktikum', 'famulatur' => 'Famulatur', 'pj' => 'Praktisches Jahr (PJ)'];
    public const KURZ = ['block' => 'Block', 'famulatur' => 'Famulatur', 'pj' => 'PJ'];
    /** Übliche Dauer in Wochen (Vorbelegung beim Eintragen und Länge der Wahl im Fragebogen). */
    public const WOCHEN = ['block' => 1, 'famulatur' => 4, 'pj' => 13];
    public const STATUS = ['anfrage' => 'Anfrage', 'geplant' => 'geplant', 'geleistet' => 'geleistet', 'abgesagt' => 'abgesagt'];
    public const KATEGORIEN = ['datenschutz' => 'Datenschutz und Schweigepflicht', 'bewertung' => 'Bewertungsbogen', 'rechnung' => 'Rechnung', 'bescheinigung' => 'Bescheinigung', 'sonstiges' => 'Sonstiges'];
    public const VORGABEN = ['lehr_max' => '1', 'lehr_voraus' => '12'];
    public const MAX_ZEITRAEUME = 12;
    public const MAX_DOKUMENTE = 30;
    public const MAX_TAGE = 200;   // längster einzelner Zeitraum

    public static ?string $heute = null;   // nur Tests

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function heute(): string { return self::$heute ?? Zeiten::heute(); }
    public static function ordner(): string { return Speicher::$data . '/lehrpraxis'; }

    public static function max(): int { return max(1, min(5, (int)Speicher::einstellung('lehr_max', self::VORGABEN['lehr_max']))); }
    /** So viele Monate im Voraus sind Zeiträume buchbar (Fragebogen und Eintragen). */
    public static function voraus(): int { return max(1, min(36, (int)Speicher::einstellung('lehr_voraus', self::VORGABEN['lehr_voraus']))); }

    public static function einstellungenSpeichern(array $e): void {
        $max = (int)($e['lehr_max'] ?? 0);
        $voraus = (int)($e['lehr_voraus'] ?? 0);
        if ($max < 1 || $max > 5) throw new InvalidArgumentException('Gleichzeitig: bitte 1 bis 5.');
        if ($voraus < 1 || $voraus > 36) throw new InvalidArgumentException('Buchbar im Voraus: bitte 1 bis 36 Monate.');
        Speicher::einstellen('lehr_max', (string)$max);
        Speicher::einstellen('lehr_voraus', (string)$voraus);
    }

    private static function datum(mixed $w, string $was): string {
        $w = is_string($w) ? trim($w) : '';
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $w, $m)) $w = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $w, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new InvalidArgumentException($was . ': bitte ein Datum angeben.');
        return $w;
    }
    public static function plus(string $tag, int $tage): string { return date('Y-m-d', (int)strtotime($tag . ' 12:00:00 ' . ($tage >= 0 ? '+' : '') . $tage . ' days')); }

    // ---- Personen ---------------------------------------------------------------------------------------------------------------------

    /** @param array<string,mixed> $e vorname, nachname, art, uni, telefon, email, notiz */
    public const ADRESSE_MAX = 200;

    public static function personSpeichern(int $id, array $e, array $wer): int {
        $vor = Personal::zeile($e['vorname'] ?? '', 'Vorname', 60);
        $nach = Personal::zeile($e['nachname'] ?? '', 'Nachname', 60);
        $art = is_string($e['art'] ?? null) && isset(self::ARTEN[$e['art']]) ? $e['art'] : throw new InvalidArgumentException('Bitte die Art wählen (Blockpraktikum, Famulatur oder PJ).');
        $frei = static function (mixed $w, int $max): string { $w = is_string($w) ? trim(preg_replace('/\s+/u', ' ', $w)) : ''; return mb_substr($w, 0, $max); };
        $uni = $frei($e['uni'] ?? '', 120);
        $tel = $frei($e['telefon'] ?? '', 40);
        if ($tel !== '' && !preg_match('/^\+?[0-9 ()\/-]{4,40}$/D', $tel)) throw new InvalidArgumentException('Telefonnummer: nur Ziffern, Leerzeichen, + ( ) / -.');
        $mail = $frei($e['email'] ?? '', 120);
        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) === false) throw new InvalidArgumentException('Die E-Mail-Adresse ist nicht gültig.');
        $notiz = mb_substr(is_string($e['notiz'] ?? null) ? trim($e['notiz']) : '', 0, 1000);
        $adresse = mb_substr(is_string($e['adresse'] ?? null) ? trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', str_replace("\r", '', $e['adresse']))) : '', 0, self::ADRESSE_MAX);
        if ($id > 0) {
            if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            self::pdo()->prepare('UPDATE lehr_personen SET vorname = ?, nachname = ?, art = ?, uni = ?, telefon = ?, email = ?, notiz = ?, adresse = ? WHERE id = ?')->execute([$vor, $nach, $art, $uni, $tel, $mail, $notiz, $adresse, $id]);
            return $id;
        }
        self::pdo()->prepare('INSERT INTO lehr_personen (vorname, nachname, art, uni, telefon, email, notiz, adresse, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$vor, $nach, $art, $uni, $tel, $mail, $notiz, $adresse, (string)$wer['login'], (string)$wer['name'], time()]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function person(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM lehr_personen WHERE id = ?');
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) return null;
        $p['id'] = (int)$p['id'];
        $p['archiv'] = (int)$p['archiv'];
        $p['zeiten'] = self::zeiten($p['id']);
        return $p;
    }

    /** @return list<array> Zeiträume einer Person, nach Beginn */
    public static function zeiten(int $person): array {
        $st = self::pdo()->prepare('SELECT id, person, von, bis, status FROM lehr_zeiten WHERE person = ? ORDER BY von, id');
        $st->execute([$person]);
        return array_map(static fn($z) => ['id' => (int)$z['id'], 'person' => (int)$z['person'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'status' => (string)$z['status']], $st->fetchAll());
    }

    /**
     * Aktuelle Liste (Anfragen zuerst, dann nach dem nächsten Zeitraum) oder Archiv (neueste zuerst; `q` sucht in Name und Uni).
     * @return list<array>
     */
    public static function liste(bool $archiv = false, string $q = ''): array {
        self::archivLauf();
        $o = [];
        foreach (self::pdo()->query('SELECT id FROM lehr_personen WHERE archiv = ' . ($archiv ? 1 : 0))->fetchAll() as $z) {
            $p = self::person((int)$z['id']);
            if ($q !== '' && mb_stripos($p['vorname'] . ' ' . $p['nachname'] . ' ' . $p['uni'], $q) === false) continue;
            $gueltig = array_values(array_filter($p['zeiten'], static fn($t) => $t['status'] !== 'abgesagt'));
            $p['anfrage'] = (bool)array_filter($gueltig, static fn($t) => $t['status'] === 'anfrage');
            $p['erster'] = $gueltig ? min(array_column($gueltig, 'von')) : '';
            $p['letzter'] = $gueltig ? max(array_column($gueltig, 'bis')) : '';
            $offen = array_values(array_filter($gueltig, static fn($t) => $t['bis'] >= self::heute()));
            $p['naechster'] = $offen ? $offen[0]['von'] : '';
            $o[] = $p;
        }
        usort($o, $archiv ? static fn($a, $b) => [$b['letzter'], $b['id']] <=> [$a['letzter'], $a['id']]
            : static fn($a, $b) => [!$a['anfrage'], $a['naechster'] === '' ? '9' : $a['naechster'], $a['nachname']] <=> [!$b['anfrage'], $b['naechster'] === '' ? '9' : $b['naechster'], $b['nachname']]);
        return $o;
    }

    /** Vergangene Zeiträume gelten als geleistet; wer nur noch vergangene oder abgesagte Zeiträume hat, wandert ins Archiv. */
    public static function archivLauf(): void {
        $heute = self::heute();
        self::pdo()->prepare("UPDATE lehr_zeiten SET status = 'geleistet' WHERE status = 'geplant' AND bis < ?")->execute([$heute]);
        self::pdo()->prepare("UPDATE lehr_personen SET archiv = 1 WHERE archiv = 0 AND EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = lehr_personen.id AND z.status = 'geleistet')
            AND NOT EXISTS (SELECT 1 FROM lehr_zeiten z WHERE z.person = lehr_personen.id AND z.status IN ('anfrage', 'geplant') AND z.bis >= ?)")->execute([$heute]);
    }

    public static function archivieren(int $id, bool $archiv): void {
        if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE lehr_personen SET archiv = ? WHERE id = ?')->execute([$archiv ? 1 : 0, $id]);
    }

    /** Löscht Person, Zeiträume und Dokumente (Dateien nur, wenn sonst niemand sie nutzt). */
    public static function personLoeschen(int $id): void {
        if (!self::person($id)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        foreach (self::dokumente($id) as $d) self::dokumentLoeschen($d['id']);
        self::pdo()->prepare('DELETE FROM lehr_zeiten WHERE person = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM lehr_personen WHERE id = ?')->execute([$id]);
    }

    // ---- Zeiträume, Sperren, Belegung ---------------------------------------------------------------------------------------------------

    /** @return array<string,string> Tage, an denen die Praxis wegen Urlaub oder Schließung zu ist (Datum → Name); Feiertage zählen nicht. */
    public static function praxisurlaub(): array { return Urlaub::praxistage()['zu'] ?? []; }

    /** @return list<array{id:int,von:string,bis:string,grund:string}> */
    public static function sperren(): array {
        return array_map(static fn($z) => ['id' => (int)$z['id'], 'von' => (string)$z['von'], 'bis' => (string)$z['bis'], 'grund' => (string)$z['grund']],
            self::pdo()->query('SELECT id, von, bis, grund FROM lehr_sperren ORDER BY von, id')->fetchAll());
    }

    public static function sperreSpeichern(mixed $von, mixed $bis, mixed $grund): int {
        $von = self::datum($von, 'Von');
        $bis = self::datum($bis === '' || $bis === null ? $von : $bis, 'Bis');
        if ($bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        if ((strtotime($bis) - strtotime($von)) / 86400 > 366) throw new InvalidArgumentException('Höchstens ein Jahr je Sperre.');
        $grund = mb_substr(is_string($grund) ? trim(preg_replace('/\s+/u', ' ', $grund)) : '', 0, 80);
        self::pdo()->prepare('INSERT INTO lehr_sperren (von, bis, grund) VALUES (?, ?, ?)')->execute([$von, $bis, $grund]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function sperreLoeschen(int $id): void { self::pdo()->prepare('DELETE FROM lehr_sperren WHERE id = ?')->execute([$id]); }

    /**
     * Belegung je Werktag im Zeitraum: Datum → ['zu' => Name des Praxisurlaubs|null, 'sperre' => Grund|null, 'fest' => [Personen-ID …], 'anfrage' => [Personen-ID …]].
     * @return array<string,array{zu:?string,sperre:?string,fest:list<int>,anfrage:list<int>}>
     */
    /**
     * Bestätigte Zeiträume (geplant, geleistet) zwischen $von und $bis für die zuschaltbaren Zeilen im Urlaubsplan.
     * @return list<array{id: int, name: string, art: string, zeiten: list<array{string,string}>}>
     */
    public static function imPlan(string $von, string $bis): array {
        $st = self::pdo()->prepare("SELECT p.id, p.vorname, p.nachname, p.art, z.von, z.bis FROM lehr_zeiten z JOIN lehr_personen p ON p.id = z.person
            WHERE z.status IN ('geplant', 'geleistet') AND z.bis >= ? AND z.von <= ? ORDER BY z.von, p.nachname, p.id");
        $st->execute([$von, $bis]);
        $o = [];
        foreach ($st->fetchAll() as $r) {
            $id = (int)$r['id'];
            $o[$id] ??= ['id' => $id, 'name' => trim($r['vorname'] . ' ' . $r['nachname']), 'art' => (string)$r['art'], 'zeiten' => []];
            $o[$id]['zeiten'][] = [(string)$r['von'], (string)$r['bis']];
        }
        return array_values($o);
    }

    public static function belegung(string $von, string $bis, int $ohneZeitraum = 0): array {
        $zu = self::praxisurlaub();
        $sperren = self::sperren();
        $st = self::pdo()->prepare("SELECT id, person, von, bis, status FROM lehr_zeiten WHERE status <> 'abgesagt' AND bis >= ? AND von <= ? AND id <> ?");
        $st->execute([$von, $bis, $ohneZeitraum]);
        $zeiten = $st->fetchAll();
        $o = [];
        for ($t = $von, $n = 0; $t <= $bis && $n < 800; $t = self::plus($t, 1), $n++) {
            if ((int)date('N', (int)strtotime($t . ' 12:00:00')) > 5) continue;
            $e = ['zu' => $zu[$t] ?? null, 'sperre' => null, 'fest' => [], 'anfrage' => []];
            foreach ($sperren as $s) if ($s['von'] <= $t && $t <= $s['bis']) $e['sperre'] = $s['grund'] !== '' ? $s['grund'] : 'gesperrt';
            foreach ($zeiten as $z) if ($z['von'] <= $t && $t <= $z['bis']) $e[$z['status'] === 'anfrage' ? 'anfrage' : 'fest'][] = (int)$z['person'];
            $o[$t] = $e;
        }
        return $o;
    }

    /**
     * Was gegen einen Zeitraum spricht. `sperrt` = nicht eintragbar (Höchstzahl erreicht, gesperrt, ganz im Praxisurlaub), `hinweise` = nur zur Kenntnis.
     * @return array{sperrt:list<string>,hinweise:list<string>}
     */
    public static function pruefen(string $von, string $bis, int $ohneZeitraum = 0): array {
        $b = self::belegung($von, $bis, $ohneZeitraum);
        $sperrt = $hinweise = [];
        if (!$b) return ['sperrt' => ['Im Zeitraum liegt kein Werktag.'], 'hinweise' => []];
        $max = self::max();
        $voll = array_keys(array_filter($b, static fn($e) => count($e['fest']) >= $max));
        if ($voll) $sperrt[] = 'Schon belegt ab ' . Personal::d($voll[0]) . ' (höchstens ' . $max . ' gleichzeitig).';
        $ges = array_keys(array_filter($b, static fn($e) => $e['sperre'] !== null));
        if ($ges) $sperrt[] = 'Gesperrter Zeitraum ab ' . Personal::d($ges[0]) . ' (' . $b[$ges[0]]['sperre'] . ').';
        $zu = array_filter($b, static fn($e) => $e['zu'] !== null);
        if (count($zu) === count($b)) $sperrt[] = 'Die Praxis ist im ganzen Zeitraum geschlossen.';
        elseif ($zu) $hinweise[] = count($zu) . (count($zu) === 1 ? ' Tag' : ' Tage') . ' davon ist die Praxis geschlossen (ab ' . Personal::d((string)array_key_first($zu)) . ').';
        if (!$voll && array_filter($b, static fn($e) => count($e['fest']) + count($e['anfrage']) >= $max && $e['anfrage'])) $hinweise[] = 'Für diese Zeit liegt schon eine Anfrage vor.';
        return ['sperrt' => $sperrt, 'hinweise' => $hinweise];
    }

    /** Zeitraum eintragen oder ändern ($id > 0). Status anfrage|geplant|geleistet|abgesagt; „abgesagt“ wird nicht geprüft. Liefert die ID. */
    public static function zeitraumSpeichern(int $id, int $person, mixed $von, mixed $bis, string $status = 'geplant'): int {
        if (!self::person($person)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!isset(self::STATUS[$status])) throw new InvalidArgumentException('Unbekannter Stand.');
        $von = self::datum($von, 'Von');
        $bis = self::datum($bis, 'Bis');
        if ($bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        if ((strtotime($bis) - strtotime($von)) / 86400 > self::MAX_TAGE) throw new InvalidArgumentException('Ein Zeitraum darf höchstens ' . self::MAX_TAGE . ' Tage lang sein. Längere Zeiten bitte teilen.');
        if ($status !== 'abgesagt') {
            foreach (self::zeiten($person) as $z) {
                if ($z['id'] !== $id && $z['status'] !== 'abgesagt' && $z['von'] <= $bis && $von <= $z['bis']) throw new InvalidArgumentException('Für diese Person ist die Zeit schon eingetragen.');
            }
            $p = self::pruefen($von, $bis, $id);
            if ($p['sperrt']) throw new InvalidArgumentException($p['sperrt'][0]);
        }
        if ($id > 0) {
            $st = self::pdo()->prepare('UPDATE lehr_zeiten SET von = ?, bis = ?, status = ? WHERE id = ? AND person = ?');
            $st->execute([$von, $bis, $status, $id, $person]);
            if ($st->rowCount() === 0) throw new InvalidArgumentException('Diesen Zeitraum gibt es nicht mehr.');
        } else {
            if (count(self::zeiten($person)) >= self::MAX_ZEITRAEUME) throw new InvalidArgumentException('Höchstens ' . self::MAX_ZEITRAEUME . ' Zeiträume je Person.');
            self::pdo()->prepare('INSERT INTO lehr_zeiten (person, von, bis, status) VALUES (?, ?, ?, ?)')->execute([$person, $von, $bis, $status]);
            $id = (int)self::pdo()->lastInsertId();
        }
        if ($status === 'anfrage' || $status === 'geplant') self::pdo()->prepare('UPDATE lehr_personen SET archiv = 0 WHERE id = ?')->execute([$person]);
        return $id;
    }

    public static function zeitraumLoeschen(int $id): void { self::pdo()->prepare('DELETE FROM lehr_zeiten WHERE id = ?')->execute([$id]); }

    /**
     * Freie Wochen (Montag bis Freitag) ab dem nächsten Montag bis `voraus()` Monate: nicht voll (Anfragen zählen mit), nicht gesperrt, kein
     * Praxisurlaub in der Woche. Für die Wahl im Fragebogen – enthält nie Namen. @return list<string> Montage
     */
    public static function freieWochen(): array {
        $heute = self::heute();
        $mo = self::plus($heute, 8 - (int)date('N', (int)strtotime($heute . ' 12:00:00')));
        $ende = date('Y-m-d', (int)strtotime($heute . ' 12:00:00 +' . self::voraus() . ' months'));
        $b = self::belegung($mo, $ende);
        $max = self::max();
        $o = [];
        for (; self::plus($mo, 4) <= $ende; $mo = self::plus($mo, 7)) {
            $frei = true;
            for ($i = 0; $i < 5 && $frei; $i++) {
                $e = $b[self::plus($mo, $i)] ?? null;
                $frei = $e !== null && $e['zu'] === null && $e['sperre'] === null && count($e['fest']) + count($e['anfrage']) < $max;
            }
            if ($frei) $o[] = $mo;
        }
        return $o;
    }

    /** „01.–05.03.2027 und 17.–21.05.2027“ aus den geleisteten (sonst allen nicht abgesagten) Zeiträumen */
    public static function zeitraumText(array $zeiten): string {
        $z = array_filter($zeiten, static fn($t) => $t['status'] === 'geleistet') ?: array_filter($zeiten, static fn($t) => $t['status'] !== 'abgesagt');
        return implode(' und ', array_map(static fn($t) => Urlaub::spanne($t['von'], $t['bis']), array_values($z)));
    }

    // ---- Anmeldung über den Fragebogen (Austauschordner fragebogen_personal) ---------------------------------------------------------------

    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_personal';

    /** Ist das Modul Fragebogen installiert (gemeinsamer Austauschordner vorhanden)? */
    public static function fragebogenDa(): bool { return @is_dir(self::$austausch); }

    /** Freie Wochen für den Fragebogen bereitstellen (`freie-wochen.json`: nur Montage, nie Namen). Schreibt nur bei Änderung. */
    public static function wochenMelden(): void {
        Kalender::melden();   // Ebene „Lehrpraxis“ im Praxiskalender der Basis
        if (!self::fragebogenDa()) return;
        $wochen = self::freieWochen();
        $datei = self::$austausch . '/freie-wochen.json';
        $alt = json_decode((string)@file_get_contents($datei), true);
        if (is_array($alt) && ($alt['wochen'] ?? null) === $wochen && ($alt['tag'] ?? '') === self::heute()) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1, 'tag' => self::heute(), 'zeit' => time(), 'wochen' => $wochen])) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /**
     * Ausgefüllte Anmeldungen aus dem Fragebogen übernehmen: je Datei eine Person mit den gewünschten Wochen als Anfrage (aufeinanderfolgende
     * Wochen werden ein Zeitraum). Nicht mehr freie Wochen stehen in der Notiz. Jede Datei wird gelöscht. @return int übernommene Anmeldungen
     */
    public static function anmeldungenUebernehmen(): int {
        $n = 0;
        foreach (glob(self::$austausch . '/anmeldung/*.json') ?: [] as $datei) {
            if (!preg_match('#/[0-9a-f]{16}\.json$#D', $datei) || filesize($datei) > 20000) { @unlink($datei); continue; }
            $d = json_decode((string)@file_get_contents($datei), true);
            @unlink($datei);
            if (!is_array($d) || ($d['format'] ?? 0) !== 1 || !is_string($d['name'] ?? null) || trim($d['name']) === '') continue;
            $name = preg_split('/\s+/u', trim($d['name'])) ?: [];
            $nach = (string)array_pop($name);
            $text = static fn(string $f, int $max): string => is_string($d[$f] ?? null) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $d[$f])), 0, $max) : '';
            $tel = $text('telefon', 40);
            $mail = $text('email', 120);
            $notiz = array_filter([$text('semester', 40) !== '' ? 'Semester: ' . $text('semester', 40) : '', $text('notiz', 600)]);
            $wer = ['login' => 'fragebogen', 'name' => 'Anmeldung über den Fragebogen'];
            try {
                $id = self::personSpeichern(0, ['vorname' => $name ? implode(' ', $name) : '–', 'nachname' => $nach, 'art' => isset(self::ARTEN[$d['art'] ?? '']) ? $d['art'] : 'block', 'uni' => $text('uni', 120),
                    'telefon' => preg_match('/^\+?[0-9 ()\/-]{4,40}$/D', $tel) ? $tel : '', 'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) !== false ? $mail : '',
                    'adresse' => is_string($d['adresse'] ?? null) ? $d['adresse'] : ''], $wer);
            } catch (InvalidArgumentException) { continue; }
            // Wochen (Montage) zu Zeiträumen Montag–Freitag zusammenfassen
            $wochen = array_values(array_unique(array_filter(is_array($d['wochen'] ?? null) ? $d['wochen'] : [], static fn($w) => is_string($w) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $w))));
            sort($wochen);
            $bloecke = [];
            foreach (array_slice($wochen, 0, 30) as $w) {
                $i = count($bloecke) - 1;
                if ($i >= 0 && self::plus($bloecke[$i][1], 3) === $w) $bloecke[$i][1] = self::plus($w, 4); else $bloecke[] = [$w, self::plus($w, 4)];
            }
            foreach ($bloecke as [$von, $bis]) {
                try { self::zeitraumSpeichern(0, $id, $von, $bis, 'anfrage'); }
                catch (InvalidArgumentException $e) { $notiz[] = 'Wunsch ' . Urlaub::spanne($von, $bis) . ' nicht eingetragen: ' . $e->getMessage(); }
            }
            if ($notiz) self::pdo()->prepare('UPDATE lehr_personen SET notiz = ? WHERE id = ?')->execute([mb_substr(implode("\n", $notiz), 0, 1000), $id]);
            $n++;
        }
        if ($n > 0) self::wochenMelden();
        return $n;
    }

    /** @return int offene Anfragen (Personen mit einem Zeitraum im Stand „Anfrage“) */
    public static function anfragen(): int {
        return (int)self::pdo()->query("SELECT COUNT(DISTINCT z.person) FROM lehr_zeiten z JOIN lehr_personen p ON p.id = z.person WHERE z.status = 'anfrage' AND p.archiv = 0")->fetchColumn();
    }

    // ---- Antwortschreiben bei Zusage ----------------------------------------------------------------------------------------------------

    public const ZUSAGE_MAX = 6000;
    public const ZUSAGE_BETREFF = 'Zusage: {art} in der {praxis}';
    public const ZUSAGE_TEXT = "Guten Tag {vorname} {nachname},\n\nwir freuen uns, Ihnen folgenden Zeitraum für Ihr {art} zusagen zu können:\n\n{zeitraum}\n\n"
        . "Wichtiges für den ersten Tag:\n- Beginn: 7:45 Uhr, bitte melden Sie sich an der Anmeldung.\n- Bitte mitbringen: Stethoskop, Namensschild, Nachweis über den Masernschutz.\n"
        . "- Kleidung: weiße Oberteile stellen wir, bitte bequeme helle Schuhe.\n- Am ersten Tag unterschreiben Sie bei uns die Erklärung zu Datenschutz und Schweigepflicht.\n\n"
        . "Wenn Sie verhindert sind, geben Sie uns bitte früh Bescheid.\n\nMit freundlichen Grüßen\n{praxis}";

    /** @return array{betreff:string,text:string} Vorlage der Praxis (Platzhalter {vorname} {nachname} {art} {zeitraum} {praxis}) */
    public static function zusageVorlage(): array {
        return ['betreff' => Speicher::einstellung('lehr_zusage_betreff', self::ZUSAGE_BETREFF), 'text' => Speicher::einstellung('lehr_zusage_text', self::ZUSAGE_TEXT)];
    }

    public static function zusageVorlageSpeichern(mixed $betreff, mixed $text): void {
        $betreff = is_string($betreff) ? trim(preg_replace('/\s+/u', ' ', $betreff)) : '';
        $text = is_string($text) ? trim(str_replace("\r", '', $text)) : '';
        if ($betreff === '' || mb_strlen($betreff) > 120) throw new InvalidArgumentException('Betreff: bitte 1 bis 120 Zeichen.');
        if ($text === '' || mb_strlen($text) > self::ZUSAGE_MAX) throw new InvalidArgumentException('Text: bitte 1 bis ' . self::ZUSAGE_MAX . ' Zeichen.');
        Speicher::einstellen('lehr_zusage_betreff', $betreff);
        Speicher::einstellen('lehr_zusage_text', $text);
    }

    /** Vorlage für diese Person ausgefüllt (kommende, nicht abgesagte Zeiträume je Zeile). @return array{betreff:string,text:string} */
    public static function zusage(array $person, string $praxis): array {
        $z = array_filter($person['zeiten'], static fn($t) => $t['status'] !== 'abgesagt' && $t['bis'] >= self::heute());
        $ein = ['{vorname}' => (string)$person['vorname'], '{nachname}' => (string)$person['nachname'], '{art}' => self::ARTEN[$person['art']] ?? '', '{praxis}' => $praxis !== '' ? $praxis : 'Praxis',
            '{zeitraum}' => implode("\n", array_map(static fn($t) => Urlaub::spanne($t['von'], $t['bis']), array_values($z)))];
        $v = self::zusageVorlage();
        return ['betreff' => mb_substr(strtr($v['betreff'], $ein), 0, 150), 'text' => strtr($v['text'], $ein)];
    }

    /** Merkt, dass die Zusage verschickt wurde (Zeit und wer). */
    public static function zusageGemerkt(int $person, array $wer): void {
        self::pdo()->prepare('UPDATE lehr_personen SET zusage = ?, zusage_name = ? WHERE id = ?')->execute([time(), (string)$wer['name'], $person]);
    }

    // ---- Dokumente (PDF: Datenschutzerklärung, Bewertungsbogen, Rechnung …) -----------------------------------------------------------------

    /** @return list<array{id:int,kategorie:string,titel:string,groesse:int,name:string,zeit:int}> */
    public static function dokumente(int $person): array {
        $st = self::pdo()->prepare('SELECT id, kategorie, titel, groesse, name, zeit FROM lehr_dokumente WHERE person = ? ORDER BY zeit DESC, id DESC');
        $st->execute([$person]);
        return array_map(static fn($d) => ['id' => (int)$d['id'], 'kategorie' => (string)$d['kategorie'], 'titel' => (string)$d['titel'], 'groesse' => (int)$d['groesse'], 'name' => (string)$d['name'], 'zeit' => (int)$d['zeit']], $st->fetchAll());
    }

    public static function dokumentSpeichern(int $person, string $kategorie, mixed $titel, string $inhalt, array $wer): int {
        if (!self::person($person)) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!isset(self::KATEGORIEN[$kategorie])) throw new InvalidArgumentException('Bitte die Art des Dokuments wählen.');
        $titel = Personal::zeile(preg_replace('/\.pdf$/i', '', is_string($titel) ? basename(str_replace('\\', '/', $titel)) : ''), 'Titel des Dokuments', 100);
        if ($inhalt === '') throw new InvalidArgumentException('Die Datei ist leer.');
        if (strlen($inhalt) > Dokumente::MAX) throw new InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB).');
        if (!str_starts_with($inhalt, '%PDF-')) throw new InvalidArgumentException('Nur PDF-Dateien. Andere Dokumente bitte zuerst als PDF speichern.');
        if (count(self::dokumente($person)) >= self::MAX_DOKUMENTE) throw new InvalidArgumentException('Höchstens ' . self::MAX_DOKUMENTE . ' Dokumente je Person.');
        $dir = self::ordner();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Ablage nicht anlegbar.');
        $datei = hash('sha256', $inhalt) . '.pdf';
        if (file_put_contents($dir . '/' . $datei, $inhalt, LOCK_EX) !== strlen($inhalt)) throw new \RuntimeException('Datei nicht speicherbar.');
        @chmod($dir . '/' . $datei, 0600);
        self::pdo()->prepare('INSERT INTO lehr_dokumente (person, kategorie, titel, datei, groesse, login, name, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$person, $kategorie, $titel, $datei, strlen($inhalt), (string)$wer['login'], (string)$wer['name'], time()]);
        return (int)self::pdo()->lastInsertId();
    }

    /** @return array{titel:string,pfad:string,person:int}|null */
    public static function dokument(int $id): ?array {
        $st = self::pdo()->prepare('SELECT titel, datei, person FROM lehr_dokumente WHERE id = ?');
        $st->execute([$id]);
        $d = $st->fetch();
        if (!$d || !preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$d['datei']) || !is_file(self::ordner() . '/' . $d['datei'])) return null;
        return ['titel' => (string)$d['titel'], 'pfad' => self::ordner() . '/' . $d['datei'], 'person' => (int)$d['person']];
    }

    public static function dokumentLoeschen(int $id): void {
        $st = self::pdo()->prepare('SELECT datei FROM lehr_dokumente WHERE id = ?');
        $st->execute([$id]);
        $datei = $st->fetchColumn();
        if ($datei === false) throw new InvalidArgumentException('Dieses Dokument gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM lehr_dokumente WHERE id = ?')->execute([$id]);
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM lehr_dokumente WHERE datei = ?');
        $st->execute([$datei]);
        if ((int)$st->fetchColumn() === 0 && preg_match('/^[0-9a-f]{64}\.pdf$/D', (string)$datei)) @unlink(self::ordner() . '/' . $datei);
    }
}
