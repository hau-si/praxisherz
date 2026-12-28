<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Dienstplan: Dienste je Person und Tag (Uhrzeit, Pause, Arbeitsplatz aus dem Modul Aufgaben), Schichten als Vorlagen für die Uhrzeit,
 * Musterwochen mit Namen, Entwurf und Veröffentlichen je Woche, Tausch mit Bestätigung der Praxisleitung.
 * Das Soll kommt immer aus dem Vertragsstand (Wochenstunden, feste Stunden je Wochentag); der Plan ändert es nicht – auch ein Tausch nicht.
 * Uhrzeiten sind Minuten seit Mitternacht.
 */
final class Dienst {
    public const TAUSCH = ['offen' => 'angeboten', 'angenommen' => 'wartet auf Bestätigung', 'bestaetigt' => 'bestätigt', 'abgelehnt' => 'abgelehnt', 'zurueck' => 'zurückgezogen'];
    public const MAX_SCHICHTEN = 80;
    /** Ein Muster wiederholt sich nach höchstens so vielen Wochen; auf einmal werden höchstens MAX_VORAUS Wochen eingetragen. */
    public const MAX_WOCHEN = 12;
    public const MAX_VORAUS = 26;
    public const MAX_JE_TAG = 3;
    public const MAX_VORLAGEN = 12;
    /** Austauschordner mit dem Modul Aufgaben (docs/MODUL-SCHNITTSTELLE.md): dienstplan.json von hier; plaetze.json kommt von dort und gilt nur, solange die Basis keine Bereiche führt. */
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_tasks';
    /** So viele Tage im Voraus bekommt Aufgaben den Plan. */
    public const VORAUS_TAGE = 21;
    private static ?array $plaetze = null;
    /** @var array<int,int> Arbeitsplatz → in Aufgaben gewählte Farbe (1–20, Farben der Basis) */
    private static array $platzFarben = [];

    private static function pdo(): \PDO { return Speicher::pdo(); }
    public static function vergessen(): void { self::$plaetze = null; self::$platzFarben = []; }

    // ---- Uhrzeiten -----------------------------------------------------------------------------------------------------------

    /** „7:30“, „07.30“, „730“, „8“ → Minuten; leer → null */
    public static function uhr(mixed $w, string $was): ?int {
        $t = is_string($w) ? trim($w) : '';
        if ($t === '') return null;
        if (preg_match('/^([01]?[0-9]|2[0-4])(?:[:.]([0-5][0-9]))?$/D', $t, $m) || preg_match('/^([01]?[0-9]|2[0-4])([0-5][0-9])$/D', $t, $m)) {
            $min = (int)$m[1] * 60 + (int)($m[2] ?? 0);
            if ($min <= 1440) return $min;
        }
        throw new InvalidArgumentException($was . ' bitte als Uhrzeit eintragen, zum Beispiel 7:30.');
    }

    public static function uhrText(int $min): string { return intdiv($min, 60) . ':' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT); }
    public static function spanne(array $d): string { return self::uhrText((int)$d['von']) . '–' . self::uhrText((int)$d['bis']); }
    public static function dauer(array $d): int { return max(0, (int)$d['bis'] - (int)$d['von'] - (int)$d['pause']); }

    public const MAX_PAUSEN = 2;

    /** „720-780,900-915“ → [[720, 780], [900, 915]] (Minuten seit Mitternacht, nach Beginn geordnet) */
    public static function pausen(array $d): array {
        $out = [];
        foreach (explode(',', (string)($d['pausen'] ?? '')) as $t) if (preg_match('/^(\d{1,4})-(\d{1,4})$/D', $t, $m) && (int)$m[1] < (int)$m[2]) $out[] = [(int)$m[1], (int)$m[2]];
        return $out;
    }

    /** Pausen als Text: „12:00–13:00“ bzw. „30 Min.“, wenn nur die Dauer eingetragen ist; leer ohne Pause. */
    public static function pausenText(array $d): string {
        $p = self::pausen($d);
        if ($p) return implode(', ', array_map(fn($x) => self::uhrText($x[0]) . '–' . self::uhrText($x[1]), $p));
        return (int)($d['pause'] ?? 0) > 0 ? (int)$d['pause'] . ' Min.' : '';
    }

    /**
     * Blöcke eines Dienstes: die Arbeitszeit zwischen den Pausen, jeder mit seinem Arbeitsplatz (0 = ohne).
     * @return list<array{von:int, bis:int, platz:int}>
     */
    public static function bloecke(array $d): array {
        $we = self::wechsel($d);
        $out = [];
        $ab = (int)$d['von'];
        foreach (self::pausen($d) as $p) {
            if ($p[0] > $ab) $out[] = ['von' => $ab, 'bis' => $p[0]];
            $ab = max($ab, $p[1]);
        }
        if ((int)$d['bis'] > $ab) $out[] = ['von' => $ab, 'bis' => (int)$d['bis']];
        if (!$we) {
            foreach ($out as $i => $b) $out[$i]['platz'] = (int)($d['platz'] ?? 0);
            return $out;
        }
        // Wechsel zu einer Uhrzeit: die Arbeitszeit zusätzlich dort teilen; je Stück gilt der letzte Wechsel davor, sonst der erste Arbeitsplatz.
        $fertig = [];
        foreach ($out as $b) {
            $schnitte = [$b['von']];
            foreach ($we as $w) if ($w[0] > $b['von'] && $w[0] < $b['bis']) $schnitte[] = $w[0];
            $schnitte[] = $b['bis'];
            for ($i = 0; $i < count($schnitte) - 1; $i++) {
                $platz = (int)($d['platz'] ?? 0);
                foreach ($we as $w) if ($w[0] <= $schnitte[$i]) $platz = $w[1];
                $l = count($fertig) - 1;
                if ($i > 0 && $fertig[$l]['platz'] === $platz) $fertig[$l]['bis'] = $schnitte[$i + 1];
                else $fertig[] = ['von' => $schnitte[$i], 'bis' => $schnitte[$i + 1], 'platz' => $platz];
            }
        }
        return $fertig;
    }

    public const MAX_WECHSEL = 4;

    /**
     * Wechsel des Arbeitsplatzes zu einer Uhrzeit, unabhängig von den Pausen: Spalte „plaetze“ in der Form „600:2,840:0“
     * (Minuten seit Mitternacht : Arbeitsplatz, 0 = ohne).
     * @return list<array{0:int,1:int}> nach Uhrzeit geordnet
     */
    public static function wechsel(array $d): array {
        $roh = (string)($d['plaetze'] ?? '');
        $out = [];
        foreach (explode(',', $roh) as $t) if (preg_match('/^(\d{1,4}):(\d{1,9})$/D', $t, $m)) $out[] = [(int)$m[1], (int)$m[2]];
        usort($out, fn($a, $b) => $a[0] <=> $b[0]);
        return $out;
    }

    /**
     * Wechsel für das Formular: jede Stelle, an der ein Block einen anderen Platz hat als der davor.
     * @return list<array{0:int,1:int}>
     */
    public static function wechselListe(array $d): array {
        $out = [];
        $bl = self::bloecke($d);
        foreach ($bl as $i => $b) if ($i > 0 && $b['platz'] !== $bl[$i - 1]['platz']) $out[] = [$b['von'], $b['platz']];
        return $out;
    }

    /** @return list<int> die Arbeitsplätze eines Dienstes in der Reihenfolge der Blöcke, ohne Wiederholung hintereinander */
    public static function platzFolge(array $d): array {
        $out = [];
        foreach (self::bloecke($d) as $b) if (!$out || end($out) !== $b['platz']) $out[] = $b['platz'];
        return $out;
    }

    /**
     * Beginn, Ende und Pausen aus dem Formular: Pausen mit Uhrzeit in den Feldern p1von/p1bis, p2von/p2bis; ohne Uhrzeit genügt die Dauer in „pause“.
     * @return array{von:int, bis:int, pause:int, pausen:string, eigen:bool} eigen = im Formular stand eine eigene Uhrzeit oder Pause
     */
    private static function zeiten(array $d, ?array $schicht): array {
        $von = self::uhr($d['von'] ?? '', 'Beginn') ?? ($schicht ? (int)$schicht['von'] : null);
        $bis = self::uhr($d['bis'] ?? '', 'Ende') ?? ($schicht ? (int)$schicht['bis'] : null);
        if ($von === null || $bis === null) throw new InvalidArgumentException('Bitte eine Schicht wählen oder Beginn und Ende eintragen.');
        if ($bis <= $von) throw new InvalidArgumentException('Das Ende muss nach dem Beginn liegen.');
        $liste = [];
        for ($i = 1; $i <= self::MAX_PAUSEN; $i++) {
            $a = self::uhr($d['p' . $i . 'von'] ?? '', 'Beginn der Pause');
            $b = self::uhr($d['p' . $i . 'bis'] ?? '', 'Ende der Pause');
            if ($a === null && $b === null) continue;
            if ($a === null || $b === null) throw new InvalidArgumentException('Bitte Beginn und Ende der Pause eintragen.');
            if ($b <= $a) throw new InvalidArgumentException('Das Ende der Pause muss nach ihrem Beginn liegen.');
            if ($a <= $von || $b >= $bis) throw new InvalidArgumentException('Die Pause muss innerhalb des Dienstes liegen.');
            $liste[] = [$a, $b];
        }
        usort($liste, fn($x, $y) => $x[0] <=> $y[0]);
        foreach ($liste as $i => $x) if ($i > 0 && $x[0] <= $liste[$i - 1][1]) throw new InvalidArgumentException('Zwischen zwei Pausen muss Arbeitszeit liegen.');
        $p = is_string($d['pause'] ?? null) ? trim($d['pause']) : '';
        $eigenZeit = self::uhr($d['von'] ?? '', 'Beginn') !== null || self::uhr($d['bis'] ?? '', 'Ende') !== null;
        if ($liste) return ['von' => $von, 'bis' => $bis, 'pause' => array_sum(array_map(fn($x) => $x[1] - $x[0], $liste)), 'pausen' => implode(',', array_map(fn($x) => $x[0] . '-' . $x[1], $liste)), 'eigen' => true];
        if ($p === '' && $schicht && !$eigenZeit) return ['von' => $von, 'bis' => $bis, 'pause' => (int)$schicht['pause'], 'pausen' => (string)$schicht['pausen'], 'eigen' => false];
        $pause = $p === '' ? 0 : (int)Personal::zahl($p, 'Pause in Minuten', 0, 240);
        if ($pause >= $bis - $von) throw new InvalidArgumentException('Die Pause ist länger als der Dienst.');
        return ['von' => $von, 'bis' => $bis, 'pause' => $pause, 'pausen' => '', 'eigen' => $eigenZeit || $p !== ''];
    }

    /**
     * Arbeitsplätze aus dem Formular: „platz“ ab Beginn, dazu bis zu MAX_WECHSEL Wechsel zu einer Uhrzeit (w1um/w1platz …; leer = ohne Arbeitsplatz).
     * @return array{platz:int, plaetze:string} plaetze nur, wenn der Platz wirklich wechselt
     */
    private static function platzWahl(array $d, array $z): array {
        $erster = self::platz($d['platz'] ?? '');
        // Wechsel zu einer Uhrzeit (Felder w1um/w1platz …): unabhängig von den Pausen
        $we = [];
        for ($i = 1; $i <= self::MAX_WECHSEL; $i++) {
            $um = self::uhr($d['w' . $i . 'um'] ?? '', 'Uhrzeit des Wechsels');
            if ($um === null) continue;
            if ($um <= $z['von'] || $um >= $z['bis']) throw new InvalidArgumentException('Der Wechsel des Arbeitsplatzes muss innerhalb des Dienstes liegen.');
            if (isset($we[$um])) throw new InvalidArgumentException('Zwei Wechsel des Arbeitsplatzes haben dieselbe Uhrzeit.');
            $we[$um] = self::platz($d['w' . $i . 'platz'] ?? '');
        }
        ksort($we);
        $teile = [];
        $vor = $erster;
        foreach ($we as $um => $platz) { if ($platz !== $vor) $teile[] = $um . ':' . $platz; $vor = $platz; }
        return ['platz' => $erster, 'plaetze' => implode(',', $teile)];
    }

    /** Gespeicherte Arbeitsplätze (Schicht, Vorwoche, Musterwoche) übernehmen; entfernte Plätze werden leer. */
    public static function platzUebernahme(array $q): array {
        $da = self::plaetze();
        $ok = static fn(int $id): int => isset($da[$id]) ? $id : 0;
        return ['platz' => $ok((int)($q['platz'] ?? 0)), 'plaetze' => implode(',', array_map(fn($w) => $w[0] . ':' . $ok($w[1]), self::wechsel($q)))];
    }

    // ---- Bereiche der Praxis (Arbeitsplätze im Dienstplan) -----------------------------------------------------------------------

    /**
     * Bereiche der Basis (Einrichtung → Arbeitsplätze, `$k->bereiche()`) merken: Hintergrunddienste haben keine Anfrage und nehmen den gemerkten Stand.
     * null = die Basis führt noch keine Liste (oder ist älter); dann gelten weiter die Arbeitsplätze aus dem Modul Aufgaben. Schreibt nur bei Änderung.
     * Gibt es Aufgaben und hat die Basis dessen Arbeitsplätze noch nicht übernommen, bleibt es bis dahin ebenfalls dabei (gleiche Kennungen).
     */
    public static function bereicheSetzen(?array $bereiche): void {
        $gilt = $bereiche !== null && ($bereiche['uebernommen'] || !@is_file(self::$austausch . '/plaetze.json'));
        $neu = $gilt ? (string)json_encode($bereiche['liste'], JSON_UNESCAPED_UNICODE) : '';
        if ($neu === Speicher::einstellung('bereiche', '')) return;
        Speicher::einstellen('bereiche', $neu);
        self::vergessen();
        self::melden();
    }

    /** @return array<int,string> Kennung → Name; leer, solange weder die Basis noch das Modul Aufgaben Bereiche gemeldet hat */
    public static function plaetze(): array {
        if (self::$plaetze !== null) return self::$plaetze;
        $out = [];
        self::$platzFarben = [];
        $basis = Speicher::einstellung('bereiche', '');
        if ($basis !== '') $d = ['plaetze' => json_decode($basis, true)];
        else $d = json_decode((string)@file_get_contents(self::$austausch . '/plaetze.json'), true);
        foreach (is_array($d) && is_array($d['plaetze'] ?? null) ? $d['plaetze'] : [] as $p) {
            if (is_array($p) && is_int($p['id'] ?? null) && $p['id'] > 0 && is_string($p['name'] ?? null) && $p['name'] !== '' && count($out) < 40) {
                $out[$p['id']] = mb_substr($p['name'], 0, 40);
                if (is_int($p['farbe'] ?? null) && $p['farbe'] >= 1 && $p['farbe'] <= 20) self::$platzFarben[$p['id']] = $p['farbe'];
            }
        }
        return self::$plaetze = $out;
    }

    private static function platz(mixed $w): int {
        $id = is_string($w) && ctype_digit($w) ? (int)$w : 0;
        if ($id > 0 && !isset(self::plaetze()[$id])) throw new InvalidArgumentException('Diesen Arbeitsplatz gibt es nicht mehr.');
        return $id;
    }

    /** Farbstufe 1–6 eines Arbeitsplatzes (gleichbleibend nach seiner Stelle in der Liste), 0 = ohne Platz. */
    public static function farbe(int $platz): int {
        $i = array_search($platz, array_keys(self::plaetze()), true);
        return $i === false ? 0 : $i % 6 + 1;
    }

    /** CSS-Klasse der Farbe eines Arbeitsplatzes: die bei den Bereichen gewählte Farbe („pf-7“, Farben der Basis), sonst die Stufe nach der Reihenfolge („f3“). */
    public static function farbKlasse(int $platz): string {
        self::plaetze();
        return isset(self::$platzFarben[$platz]) ? 'pf-' . self::$platzFarben[$platz] : 'f' . self::farbe($platz);
    }

    /**
     * Veröffentlichte Dienste mit Arbeitsplatz der nächsten Tage für das Modul Aufgaben: Tag → Anmeldename → [[von, bis, platz], …].
     * Schreibt nur bei geändertem Inhalt; ohne Austauschordner geschieht nichts.
     */
    public static function melden(): void {
        // Mitten in einer gesperrten Änderung: erst nach dem Speichern, sonst stünde Ungültiges im Austausch
        if (Speicher::nachher('dienstplan', self::melden(...))) return;
        // Zwei Anfragen zugleich: der Reihe nach, damit die letzte auch den neuesten Stand schreibt
        $sperre = @fopen(Speicher::$data . '/dienstplan.lock', 'c');
        if ($sperre) flock($sperre, LOCK_EX);
        try { self::austauschSchreiben(); } finally { if ($sperre) fclose($sperre); }
    }

    private static function austauschSchreiben(): void {
        Kalender::melden();   // veröffentlichte Dienste in der Wochenansicht des Praxiskalenders der Basis
        Besetzungsplan::melden();
        if (!@is_dir(self::$austausch)) return;
        $heute = Zeiten::heute();
        $st = self::pdo()->prepare('SELECT d.datum, d.von, d.bis, d.platz, d.pausen, d.plaetze, m.login FROM dienste d JOIN mitarbeiter m ON m.id = d.mitarbeiter
            WHERE d.datum >= ? AND d.datum <= ? AND (d.platz > 0 OR d.plaetze <> \'\') AND m.login <> \'\' ORDER BY d.datum, d.von');
        $st->execute([$heute, Zeiten::plus($heute, self::VORAUS_TAGE)]);
        $tage = [];
        foreach ($st->fetchAll() as $z) {
            if (!self::veroeffentlicht(Zeiten::montag((string)$z['datum']))) continue;
            // Ohne eigenen Platz je Block bleibt es bei einer Zeile für den ganzen Dienst (wie bisher); sonst je Block eine.
            if ((string)$z['plaetze'] === '') { $tage[$z['datum']][$z['login']][] = [(int)$z['von'], (int)$z['bis'], (int)$z['platz']]; continue; }
            foreach (self::bloecke($z) as $b) if ($b['platz'] > 0) $tage[$z['datum']][$z['login']][] = [$b['von'], $b['bis'], $b['platz']];
        }
        $neu = json_encode(['format' => 1, 'tage' => $tage], JSON_UNESCAPED_UNICODE);
        $datei = self::$austausch . '/dienstplan.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    // ---- Schichten -----------------------------------------------------------------------------------------------------------

    /**
     * Schichten zur Auswahl: ohne Angabe alle (für die Einstellungen: zuerst die für alle, dann je Person), mit Person nur ihre eigenen
     * (zuerst) und die für alle. mitarbeiter = 0 heißt „für alle“.
     * @return list<array>
     */
    public static function schichten(?int $ma = null): array {
        if ($ma === null) return self::pdo()->query('SELECT * FROM schichten WHERE aktiv = 1 ORDER BY mitarbeiter <> 0, mitarbeiter, von, bis, id')->fetchAll();
        $st = self::pdo()->prepare('SELECT * FROM schichten WHERE aktiv = 1 AND mitarbeiter IN (0, CAST(? AS INTEGER)) ORDER BY mitarbeiter = 0, von, bis, id');
        $st->execute([$ma]);
        return $st->fetchAll();
    }

    public static function schicht(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM schichten WHERE id = ? AND aktiv = 1');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return array<int,string> Namen aller Schichten, auch der gelöschten (für die Beschriftung eingetragener Dienste) */
    public static function schichtNamen(): array {
        $out = [];
        foreach (self::pdo()->query('SELECT id, name FROM schichten')->fetchAll() as $z) $out[(int)$z['id']] = (string)$z['name'];
        return $out;
    }

    /** Feld „mitarbeiter“: leer oder 0 = Schicht für alle, sonst die Personalakte, für die sie allein gilt. */
    public static function schichtSpeichern(int $id, array $d): int {
        $name = Personal::zeile($d['name'] ?? '', 'Name der Schicht', 30);
        $z = self::zeiten($d, null);
        $pw = self::platzWahl($d, $z);
        $ma = is_string($d['mitarbeiter'] ?? null) && ctype_digit($d['mitarbeiter']) ? (int)$d['mitarbeiter'] : 0;
        if ($ma > 0 && !Personal::mitarbeiter($ma)) throw new InvalidArgumentException('Diese Personalakte gibt es nicht.');
        // Gleiche Namen stören nur, wo beide in derselben Auswahl stünden: bei derselben Person oder wenn eine der beiden für alle gilt.
        $st = self::pdo()->prepare('SELECT id FROM schichten WHERE aktiv = 1 AND name = ? COLLATE NOCASE AND id <> ? AND (mitarbeiter = 0 OR CAST(? AS INTEGER) = 0 OR mitarbeiter = CAST(? AS INTEGER))');
        $st->execute([$name, $id, $ma, $ma]);
        if ($st->fetch()) throw new InvalidArgumentException('Eine Schicht mit diesem Namen gibt es schon.');
        if ($id > 0) {
            self::pdo()->prepare('UPDATE schichten SET name = ?, von = ?, bis = ?, pause = ?, pausen = ?, platz = ?, plaetze = ?, mitarbeiter = ? WHERE id = ? AND aktiv = 1')->execute([$name, $z['von'], $z['bis'], $z['pause'], $z['pausen'], $pw['platz'], $pw['plaetze'], $ma, $id]);
            return $id;
        }
        if (count(self::schichten()) >= self::MAX_SCHICHTEN) throw new InvalidArgumentException('Höchstens ' . self::MAX_SCHICHTEN . ' Schichten.');
        self::pdo()->prepare('INSERT INTO schichten (name, von, bis, pause, pausen, platz, plaetze, mitarbeiter) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$name, $z['von'], $z['bis'], $z['pause'], $z['pausen'], $pw['platz'], $pw['plaetze'], $ma]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Schicht, die ein Dienst bei dieser Person behalten darf: Eine nur für eine andere Person angelegte Schicht geht nicht mit (0); die Uhrzeit bleibt. */
    public static function schichtFuer(int $schicht, int $ma): int {
        $st = self::pdo()->prepare('SELECT mitarbeiter FROM schichten WHERE id = ?');
        $st->execute([$schicht]);
        $fuer = $st->fetchColumn();
        return $fuer !== false && in_array((int)$fuer, [0, $ma], true) ? $schicht : 0;
    }

    /** Eingetragene Dienste behalten ihre Uhrzeit; die Schicht steht nur nicht mehr zur Auswahl. */
    public static function schichtLoeschen(int $id): void { self::pdo()->prepare('UPDATE schichten SET aktiv = 0 WHERE id = ?')->execute([$id]); }

    // ---- Wochen: Entwurf und veröffentlicht ----------------------------------------------------------------------------------

    /** Montag der Woche aus ?woche= (jedes Datum der Woche), sonst die laufende Woche. */
    public static function woche(mixed $w): string {
        return Zeiten::montag(is_string($w) && preg_match('/^20[0-9]{2}-[01][0-9]-[0-3][0-9]$/D', $w) && strtotime($w . ' 12:00:00') !== false ? $w : Zeiten::heute());
    }

    public static function wocheText(string $montag): string {
        return 'Woche ' . (int)date('W', strtotime($montag . ' 12:00:00')) . ' · ' . Urlaub::spanne($montag, Zeiten::plus($montag, 6));
    }

    public static function veroeffentlicht(string $montag): ?array {
        $st = self::pdo()->prepare('SELECT * FROM dienst_wochen WHERE montag = ?');
        $st->execute([$montag]);
        return $st->fetch() ?: null;
    }

    /** Woche für alle sichtbar machen; wer darin Dienste hat, bekommt einen Hinweis. */
    public static function veroeffentlichen(string $montag, array $wer): void {
        if (self::veroeffentlicht($montag)) return;
        if (!self::wochenDienste($montag)) throw new InvalidArgumentException('In dieser Woche ist noch kein Dienst eingetragen.');
        $p = self::pdo();
        $p->prepare('INSERT INTO dienst_wochen (montag, zeit, login, name) VALUES (?, ?, ?, ?)')->execute([$montag, Zeiten::jetzt(), (string)$wer['login'], (string)$wer['name']]);
        $st = $p->prepare('SELECT DISTINCT mitarbeiter FROM dienste WHERE datum >= ? AND datum <= ?');
        $st->execute([$montag, Zeiten::plus($montag, 6)]);
        foreach ($st->fetchAll() as $z) self::neuMerken((int)$z['mitarbeiter'], $montag, 'neu');
        self::melden();
    }

    /** Zurück in den Entwurf (z. B. versehentlich veröffentlicht); offene Tauschwünsche der Woche enden. */
    public static function zurueckziehen(string $montag): void {
        $p = self::pdo();
        $p->prepare('DELETE FROM dienst_wochen WHERE montag = ?')->execute([$montag]);
        $p->prepare('DELETE FROM dienst_neu WHERE montag = ?')->execute([$montag]);
        $p->prepare('UPDATE tausch SET status = \'zurueck\' WHERE status IN (\'offen\', \'angenommen\') AND dienst IN (SELECT id FROM dienste WHERE datum >= ? AND datum <= ?)')->execute([$montag, Zeiten::plus($montag, 6)]);
        self::melden();
    }

    private static function neuMerken(int $ma, string $montag, string $art): void {
        self::pdo()->prepare('INSERT INTO dienst_neu (mitarbeiter, montag, art) VALUES (?, ?, ?) ON CONFLICT(mitarbeiter, montag) DO NOTHING')->execute([$ma, $montag, $art]);
    }

    /** Nach einer Änderung in einer veröffentlichten Woche ab heute: Hinweis für die betroffene Person. */
    public static function geaendert(int $ma, string $datum): void {
        $montag = Zeiten::montag($datum);
        if ($datum >= Zeiten::heute() && self::veroeffentlicht($montag)) self::neuMerken($ma, $montag, 'anders');
        self::melden();
    }

    /** @return list<array{montag:string, art:string}> noch nicht angesehene neue oder geänderte Wochen ab der laufenden */
    public static function ungesehen(int $ma, ?string $gesehen = null): array {
        $p = self::pdo();
        if ($gesehen !== null) $p->prepare('DELETE FROM dienst_neu WHERE mitarbeiter = ? AND montag = ?')->execute([$ma, $gesehen]);
        $st = $p->prepare('SELECT montag, art FROM dienst_neu WHERE mitarbeiter = ? AND montag >= ? ORDER BY montag');
        $st->execute([$ma, Zeiten::montag(Zeiten::heute())]);
        return $st->fetchAll();
    }

    // ---- Dienste -------------------------------------------------------------------------------------------------------------

    /** @return array<int,array<string,list<array>>> Mitarbeiter → Tag → Dienste nach Beginn */
    public static function wochenDienste(string $montag): array {
        $st = self::pdo()->prepare('SELECT * FROM dienste WHERE datum >= ? AND datum <= ? ORDER BY datum, von, id');
        $st->execute([$montag, Zeiten::plus($montag, 6)]);
        $out = [];
        foreach ($st->fetchAll() as $d) $out[(int)$d['mitarbeiter']][(string)$d['datum']][] = $d;
        return $out;
    }

    public static function dienst(int $id): ?array {
        $st = self::pdo()->prepare('SELECT * FROM dienste WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return list<array> Dienste einer Person an einem Tag */
    public static function amTag(int $ma, string $datum): array {
        $st = self::pdo()->prepare('SELECT * FROM dienste WHERE mitarbeiter = ? AND datum = ? ORDER BY von, id');
        $st->execute([$ma, $datum]);
        return $st->fetchAll();
    }

    /** Überschneidet sich die Zeit mit einem anderen Dienst der Person an diesem Tag? */
    public static function belegt(int $ma, string $datum, int $von, int $bis, int $ausser = 0): bool {
        foreach (self::amTag($ma, $datum) as $d) if ((int)$d['id'] !== $ausser && $von < (int)$d['bis'] && $bis > (int)$d['von']) return true;
        return false;
    }

    /** Ganztägig abwesend (genehmigt) an diesem Tag? */
    public static function abwesend(int $ma, string $datum): ?array {
        foreach (Urlaub::liste($ma, $datum, $datum, ['genehmigt']) as $a) if ($a['halb'] === '') return $a;
        return null;
    }

    /**
     * Abschnitte eines Dienstes nach Arbeitsplatz, Pausen zählen mit (wer Pause hat, gehört weiter zu seinem Platz).
     * @return list<array{von:int, bis:int, platz:int}>
     */
    public static function platzSpannen(array $d): array { return self::bloecke(['pausen' => '', 'pause' => 0] + $d); }

    /**
     * Arbeitsplatz eines Dienstes für einen Teil der Zeit ändern. @return array{platz:int, plaetze:string} neue Werte der Spalten
     */
    public static function platzErsetzen(array $d, int $ab, int $bis, int $platz): array {
        $neu = [];
        foreach (self::platzSpannen($d) as $s) {
            foreach ([[$s['von'], min($s['bis'], $ab), $s['platz']], [max($s['von'], $ab), min($s['bis'], $bis), $platz], [max($s['von'], $bis), $s['bis'], $s['platz']]] as [$a, $b, $p]) {
                if ($a >= $b) continue;
                if ($neu && end($neu)[1] === $p) continue;
                $neu[] = [$a, $p];
            }
        }
        $we = array_slice($neu, 1);
        if (count($we) > self::MAX_WECHSEL) throw new InvalidArgumentException('Der Arbeitsplatz wechselt in diesem Dienst schon zu oft.');
        return ['platz' => $neu[0][1] ?? 0, 'plaetze' => implode(',', array_map(static fn($w) => $w[0] . ':' . $w[1], $we))];
    }

    /** Schicht wählen: Uhrzeit und Pausen kommen von dort, der Arbeitsplatz auch, wenn die Schicht einen hat; sonst bleibt der bisherige. Die Notiz bleibt. */
    public static function schichtWaehlen(int $id, array $m, string $datum, int $schicht): int {
        $s = self::schicht($schicht);
        if (!$s) throw new InvalidArgumentException('Diese Schicht gibt es nicht mehr.');
        $alt = $id > 0 ? self::dienst($id) : null;
        $hat = (int)$s['platz'] > 0 || (string)$s['plaetze'] !== '';
        $platz = $alt && !$hat && isset(self::plaetze()[(int)$alt['platz']]) ? (string)$alt['platz'] : '';
        return self::speichern($id, $m, ['datum' => $datum, 'schicht' => (string)$schicht, 'platz' => $platz, 'notiz' => $alt ? (string)$alt['notiz'] : '']);
    }

    /** Ein Arbeitsplatz für den ganzen Dienst (Wechsel entfallen); 0 = ohne. */
    public static function platzWaehlen(int $id, mixed $platz): array {
        $d = self::dienst($id);
        if (!$d) throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
        self::pdo()->prepare('UPDATE dienste SET platz = ?, plaetze = \'\' WHERE id = ?')->execute([self::platz($platz), $id]);
        self::geaendert((int)$d['mitarbeiter'], (string)$d['datum']);
        return $d;
    }

    /** Dienst eintragen oder ändern (Praxisleitung). */
    public static function speichern(int $id, array $m, array $d): int {
        $alt = $id > 0 ? self::dienst($id) : null;
        if ($id > 0 && (!$alt || (int)$alt['mitarbeiter'] !== (int)$m['id'])) throw new InvalidArgumentException('Diesen Dienst gibt es nicht mehr.');
        $datum = $alt ? (string)$alt['datum'] : Personal::datum($d['datum'] ?? '', 'Tag', false);
        if (($m['eintritt'] !== '' && $datum < $m['eintritt']) || ($m['austritt'] !== '' && $datum > $m['austritt'])) throw new InvalidArgumentException('An diesem Tag ist ' . $m['name'] . ' nicht beschäftigt.');
        $sid = is_string($d['schicht'] ?? null) && ctype_digit($d['schicht']) ? (int)$d['schicht'] : 0;
        $schicht = $sid > 0 ? self::schicht($sid) : null;
        if ($sid > 0 && !$schicht) throw new InvalidArgumentException('Diese Schicht gibt es nicht mehr.');
        if ($schicht && (int)$schicht['mitarbeiter'] > 0 && (int)$schicht['mitarbeiter'] !== (int)$m['id']) throw new InvalidArgumentException('Diese Schicht ist für eine andere Person angelegt.');
        $z = self::zeiten($d, $schicht);
        // Schicht ohne eigene Angaben: Pausen und Arbeitsplätze der Schicht gelten; sonst das Formular.
        $ohnePlatz = !array_filter(['platz', 'w1um', 'w2um', 'w3um', 'w4um'], fn($f) => is_string($d[$f] ?? null) && trim($d[$f]) !== '');
        $pw = $schicht && !$z['eigen'] && $ohnePlatz ? self::platzUebernahme($schicht) : self::platzWahl($d, $z);
        $platz = $pw['platz'];
        $notiz = Personal::zeile($d['notiz'] ?? '', 'Notiz', 80, true);
        if (self::belegt((int)$m['id'], $datum, $z['von'], $z['bis'], $id)) throw new InvalidArgumentException('Zu dieser Zeit ist für ' . $m['name'] . ' schon ein Dienst eingetragen.');
        if (!$alt && count(self::amTag((int)$m['id'], $datum)) >= self::MAX_JE_TAG) throw new InvalidArgumentException('Höchstens ' . self::MAX_JE_TAG . ' Dienste je Tag.');
        if (!$alt && ($a = self::abwesend((int)$m['id'], $datum))) throw new InvalidArgumentException($m['name'] . ' ist an diesem Tag abwesend.');
        $p = self::pdo();
        if ($alt) {
            $p->prepare('UPDATE dienste SET von = ?, bis = ?, pause = ?, pausen = ?, platz = ?, plaetze = ?, schicht = ?, notiz = ? WHERE id = ?')->execute([$z['von'], $z['bis'], $z['pause'], $z['pausen'], $platz, $pw['plaetze'], $sid, $notiz, $id]);
            $p->prepare('UPDATE tausch SET status = \'zurueck\' WHERE dienst = ? AND status IN (\'offen\', \'angenommen\')')->execute([$id]);
        } else {
            $p->prepare('INSERT INTO dienste (mitarbeiter, datum, von, bis, pause, pausen, platz, plaetze, schicht, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([(int)$m['id'], $datum, $z['von'], $z['bis'], $z['pause'], $z['pausen'], $platz, $pw['plaetze'], $sid, $notiz]);
            $id = (int)$p->lastInsertId();
        }
        self::geaendert((int)$m['id'], $datum);
        return $id;
    }

    public static function loeschen(int $id): ?array {
        $d = self::dienst($id);
        if (!$d) return null;
        self::pdo()->prepare('DELETE FROM dienste WHERE id = ?')->execute([$id]);
        self::geaendert((int)$d['mitarbeiter'], (string)$d['datum']);
        return $d;
    }

    /** Nach einer genehmigten ganztägigen Abwesenheit: künftige Dienste in dieser Zeit fallen weg (die Praxisleitung sieht die Lücke im Plan). */
    public static function abwesenheit(int $ma, string $von, string $bis, int $eintrag = 0, bool $antrag = false): int {
        return Speicher::gesperrt(static fn(): int => self::freigeben($ma, $von, $bis, $eintrag, $antrag));
    }

    private static function freigeben(int $ma, string $von, string $bis, int $eintrag, bool $antrag): int {
        $weg = self::betroffen($ma, $von, $bis);
        foreach ($weg as $i => $z) {
            // „soll“: wie viele Personen mit diesem Dienst an seinem Arbeitsplatz waren – daran erkennt Luecken, ob die Lücke wieder besetzt ist
            $weg[$i]['soll'] = Luecken::sollMerken($z);
            // Ein Tauschangebot hängt am Dienst und geht mit ihm verloren: mitmerken
            if ($t = self::tauschZu((int)$z['id'])) $weg[$i]['tausch'] = $t;
            self::loeschen((int)$z['id']);
        }
        if ($weg && $eintrag > 0) {
            // Zum Zurückholen und für die Lücken gemerkt, solange einer der Dienste noch bevorsteht (Praxisurlaub wird oft Monate vorher eingetragen und wieder geändert)
            $heute = Zeiten::heute();
            $m = array_filter(self::gemerkt(), static fn($x) => max(['', ...array_column($x['dienste'], 'datum')]) >= $heute);
            $m[$eintrag] = ['zeit' => time(), 'antrag' => $antrag, 'dienste' => $weg];
            Speicher::einstellen('dienste_weg', (string)json_encode(array_slice($m, -400, null, true), JSON_UNESCAPED_UNICODE));
        }
        return count($weg);
    }

    /** Der nächste (oder gerade laufende) veröffentlichte Dienst einer Person innerhalb von vier Wochen; $jetzt = Minuten seit Mitternacht. */
    public static function naechster(int $ma, string $heute, int $jetzt): ?array {
        foreach (self::betroffen($ma, $heute, Zeiten::plus($heute, 28)) as $d) {
            if (($d['datum'] > $heute || (int)$d['bis'] > $jetzt) && self::veroeffentlicht(Zeiten::montag((string)$d['datum']))) return $d;
        }
        return null;
    }

    /** Künftige Dienste einer Person in einem Zeitraum: Diese fielen mit einer ganztägigen Abwesenheit weg. @return list<array> */
    public static function betroffen(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT * FROM dienste WHERE mitarbeiter = ? AND datum >= ? AND datum <= ? AND datum >= ? ORDER BY datum, von');
        $st->execute([$ma, $von, $bis, Zeiten::heute()]);
        return $st->fetchAll();
    }

    /** „Mi 23.12. Empfang → Labor, Do 24.12.“ – höchstens sechs, dann „und n weitere“. */
    public static function kurzListe(array $dienste): string {
        $plaetze = self::plaetze();
        $t = [];
        foreach (array_slice($dienste, 0, 6) as $d) {
            $p = implode(' → ', array_filter(array_map(static fn(int $id): string => $plaetze[$id] ?? '', self::platzFolge($d))));
            $t[] = Zeiten::wochentag((string)$d['datum']) . ' ' . substr((string)$d['datum'], 8, 2) . '.' . substr((string)$d['datum'], 5, 2) . '. ' . ($p !== '' ? $p : self::spanne($d));
        }
        return implode(', ', $t) . (count($dienste) > 6 ? ' und ' . (count($dienste) - 6) . ' weitere' : '');
    }

    /** @return array<int,array{zeit:int, antrag:bool, dienste:list<array>}> Abwesenheit → die mit ihr weggefallenen Dienste */
    public static function gemerkt(): array {
        $d = json_decode(Speicher::einstellung('dienste_weg', '[]'), true);
        return is_array($d) ? array_filter($d, static fn($x) => is_array($x) && is_array($x['dienste'] ?? null)) : [];
    }

    /** Akte gelöscht: auch die zum Zurückholen gemerkten Dienste dieser Person entfernen. */
    public static function personVergessen(int $ma): void {
        $m = self::gemerkt();
        $neu = array_filter($m, static fn($x) => (int)($x['dienste'][0]['mitarbeiter'] ?? 0) !== $ma);
        if (count($neu) !== count($m)) Speicher::einstellen('dienste_weg', (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
        Umplanen::personVergessen($ma);
    }

    public static function weggefallen(int $eintrag): ?array { return self::gemerkt()[$eintrag] ?? null; }

    /**
     * Die Abwesenheit gilt nicht mehr (gestrichen oder Entscheidung zurückgenommen): die weggefallenen künftigen Dienste wieder eintragen.
     * Ausgelassen wird, wo inzwischen ein anderer Dienst oder eine andere Abwesenheit steht. @return int wieder eingetragene Dienste
     */
    public static function zurueckholen(int $eintrag): int { return Speicher::gesperrt(static fn(): int => self::wiederEintragen($eintrag)); }

    private static function wiederEintragen(int $eintrag): int {
        $m = self::gemerkt();
        $n = 0;
        foreach ($m[$eintrag]['dienste'] ?? [] as $d) {
            $ma = (int)$d['mitarbeiter'];
            $tag = (string)$d['datum'];
            if ($tag < Zeiten::heute() || !Personal::mitarbeiter($ma, Zeiten::heute()) || self::abwesend($ma, $tag) || self::belegt($ma, $tag, (int)$d['von'], (int)$d['bis']) || count(self::amTag($ma, $tag)) >= self::MAX_JE_TAG) continue;
            // mit der alten Kennung (AUTOINCREMENT vergibt sie nie neu), damit ein Tauschangebot wieder passt
            self::pdo()->prepare('INSERT INTO dienste (id, mitarbeiter, datum, von, bis, pause, pausen, platz, plaetze, schicht, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([(int)$d['id'], $ma, $tag, (int)$d['von'], (int)$d['bis'], (int)$d['pause'], (string)$d['pausen'], (int)$d['platz'], (string)$d['plaetze'], (int)$d['schicht'], (string)$d['notiz']]);
            if (is_array($t = $d['tausch'] ?? null)) {
                self::pdo()->prepare('INSERT OR IGNORE INTO tausch (id, dienst, von, von_name, an, an_name, notiz, status, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([(int)$t['id'], (int)$d['id'], (int)$t['von'], (string)$t['von_name'], (int)$t['an'], (string)$t['an_name'], (string)$t['notiz'], (string)$t['status'], (int)$t['zeit']]);
            }
            self::geaendert($ma, $tag);
            $n++;
        }
        if (isset($m[$eintrag])) { unset($m[$eintrag]); Speicher::einstellen('dienste_weg', (string)json_encode($m, JSON_UNESCAPED_UNICODE)); }
        return $n;
    }

    /**
     * Praxisurlaub aus den Öffnungszeiten hat Dienste entfernt ($n > 0) oder zurückgebracht ($n < 0): für die Praxisleitung merken, bis sie es
     * gesehen hat; niemand hat dabei zugesehen. Mehrere Änderungen werden zusammengezählt, $tag = erster betroffener Tag.
     */
    public static function praxisurlaubMerken(int $n, string $tag): void {
        if ($n === 0) return;
        $alt = self::praxisurlaubHinweis();
        $n += $alt['n'] ?? 0;
        Speicher::einstellen('praxisurlaub_dienste', $n === 0 ? '' : (string)json_encode(['n' => $n, 'tag' => min($tag, $alt['tag'] ?? $tag)]));
    }

    /** @return array{n:int, tag:string}|null */
    public static function praxisurlaubHinweis(): ?array {
        $d = json_decode(Speicher::einstellung('praxisurlaub_dienste'), true);
        return is_array($d) && is_int($d['n'] ?? null) && $d['n'] !== 0 && is_string($d['tag'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d['tag']) ? $d : null;
    }

    // ---- Stunden der Woche ---------------------------------------------------------------------------------------------------

    /**
     * Geplante Stunden gegen das feste Wochensoll aus dem Vertrag. Feiertage und ganztägige Abwesenheiten (außer Ausgleich) zählen mit dem Soll des Tages als erfüllt,
     * am 24.12. und 31.12. der Teil, den der Vertragsstand frei gibt.
     * @param array<string,list<array>> $dienste Tag → Dienste dieser Person
     * @return array{plan:int, frei:int, soll:int}
     */
    public static function stunden(array $m, string $montag, array $dienste, array $belegung): array {
        $out = ['plan' => 0, 'frei' => 0, 'soll' => 0];
        for ($i = 0; $i < 7; $i++) {
            $d = Zeiten::plus($montag, $i);
            foreach ($dienste[$d] ?? [] as $x) $out['plan'] += self::dauer($x);
            $roh = Urlaub::tagSoll($m, $d);
            $out['soll'] += $roh;
            $a = $belegung[(int)$m['id']][$d] ?? null;
            $soll = Urlaub::soll($m, $d);   // 0 am Feiertag, die Hälfte an einem halben Tag
            $out['frei'] += $roh - $soll;
            if ($a && $a['status'] === 'genehmigt' && $a['art'] !== 'ausgleich') $out['frei'] += $a['halb'] !== '' ? intdiv($soll, 2) : $soll;
        }
        return $out;
    }

    // ---- Ruhezeit und Höchstarbeitszeit ------------------------------------------------------------------------------------------

    /** Grenzen in Minuten: Ruhe zwischen zwei Arbeitstagen, Arbeitszeit je Tag (ohne Pausen) und je Woche; unter 18 Jahren strenger. Der Plan warnt nur, er sperrt nicht. */
    public const GRENZEN = ['ruhe' => 660, 'tag' => 600, 'woche' => 2880];
    public const GRENZEN_JUGEND = ['ruhe' => 720, 'tag' => 480, 'woche' => 2400];

    /**
     * Prüft die geplanten Dienste einer Woche: Ruhezeit zum Vortag (auch zum Sonntag davor und zum Montag danach), Arbeitszeit je Tag und in der Woche.
     * @param list<array> $team Personalakten (id, geburt)
     * @param array<int,int|array|null> $wechsel So rechnen, als wäre es schon geändert: Dienst → Mitarbeiter (Tausch vor der Bestätigung) oder → geänderte Felder
     *        (mitarbeiter, datum, von, bis, pause …); null = der Dienst fällt weg; negative Kennung = ein neuer Dienst mit allen Feldern
     * @return array<int,list<array{tag:string, art:string, kurz:string, text:string, nr:string, wert:int}>> Mitarbeiter → Hinweise; tag '' = ganze Woche; nr = welche Prüfung,
     *         wert = je größer, desto schlimmer (Minuten; Ruhezeit negativ)
     */
    public static function pruefung(string $montag, array $team, array $wechsel = []): array {
        $sonntag = Zeiten::plus($montag, 6);
        $st = self::pdo()->prepare('SELECT * FROM dienste WHERE datum >= ? AND datum <= ? ORDER BY datum, von, id');
        $st->execute([Zeiten::plus($montag, -1), Zeiten::plus($montag, 7)]);
        $alle = [];
        foreach ($st->fetchAll() as $d) {
            if (array_key_exists((int)$d['id'], $wechsel)) {
                $w = $wechsel[(int)$d['id']];
                if ($w === null) continue;
                $d = (is_array($w) ? $w : ['mitarbeiter' => $w]) + $d;
            }
            $alle[(int)$d['mitarbeiter']][(string)$d['datum']][] = $d;
        }
        foreach ($wechsel as $nr => $w) if ($nr < 0 && is_array($w)) $alle[(int)$w['mitarbeiter']][(string)$w['datum']][] = $w;
        $out = [];
        foreach ($team as $m) {
            $id = (int)$m['id'];
            if (!isset($alle[$id])) continue;
            $woche = 0;
            for ($i = 0; $i <= 7; $i++) {
                $d = Zeiten::plus($montag, $i);
                $liste = $alle[$id][$d] ?? [];
                if (!$liste) continue;
                $g = Zeiten::jugend($m, $d) ? self::GRENZEN_JUGEND : self::GRENZEN;
                $std = intdiv($g['ruhe'], 60);
                if ($vortag = $alle[$id][Zeiten::plus($d, -1)] ?? []) {
                    $ruhe = 1440 - max(array_map(fn($x) => (int)$x['bis'], $vortag)) + min(array_map(fn($x) => (int)$x['von'], $liste));
                    if ($ruhe < $g['ruhe']) $out[$id][] = $i < 7
                        ? ['tag' => $d, 'art' => 'ruhe', 'kurz' => 'Ruhezeit ' . Zeiten::hm($ruhe), 'text' => 'Ruhezeit nach dem Dienst am Vortag nur ' . Zeiten::hm($ruhe) . ' Std. (mindestens ' . $std . ')', 'nr' => 'ruhe' . $i, 'wert' => -$ruhe]
                        : ['tag' => $sonntag, 'art' => 'ruhe', 'kurz' => 'Ruhezeit ' . Zeiten::hm($ruhe), 'text' => 'Ruhezeit bis zum Dienst am Montag danach nur ' . Zeiten::hm($ruhe) . ' Std. (mindestens ' . $std . ')', 'nr' => 'ruhe7', 'wert' => -$ruhe];
                }
                if ($i === 7) break;
                $tag = array_sum(array_map(fn($x) => self::dauer($x), $liste));
                $woche += $tag;
                if ($tag > $g['tag']) $out[$id][] = ['tag' => $d, 'art' => 'tag', 'kurz' => 'über ' . intdiv($g['tag'], 60) . ' Std.', 'text' => Zeiten::hm($tag) . ' Std. Arbeitszeit geplant (höchstens ' . intdiv($g['tag'], 60) . ')', 'nr' => 'tag' . $i, 'wert' => $tag];
            }
            $g = Zeiten::jugend($m, $montag) ? self::GRENZEN_JUGEND : self::GRENZEN;
            if ($woche > $g['woche']) $out[$id][] = ['tag' => '', 'art' => 'woche', 'kurz' => 'über ' . intdiv($g['woche'], 60) . ' Std.', 'text' => Zeiten::hm($woche) . ' Std. in der Woche geplant (höchstens ' . intdiv($g['woche'], 60) . ')', 'nr' => 'woche', 'wert' => $woche];
        }
        return $out;
    }

    /**
     * Was sich für die übernehmende Person durch einen Tausch verschlechtert: Hinweise, die erst mit dem übernommenen Dienst entstehen.
     * @param array $t Tauschwunsch aus tausch()/tauschListe() @param array $m Akte der übernehmenden Person
     * @return list<array{tag:string, art:string, kurz:string, text:string}>
     */
    public static function tauschWarnungen(array $t, array $m): array {
        return self::neueHinweise(Zeiten::montag((string)$t['datum']), $m, [(int)$t['dienst'] => (int)$m['id']]);
    }

    /**
     * Hinweise zu Ruhezeit und Höchstarbeitszeit einer Person, die erst durch eine Änderung entstehen oder schlimmer werden ($wechsel wie bei pruefung()); was besser wird, zählt nicht.
     * @return list<array{tag:string, art:string, kurz:string, text:string}>
     */
    public static function neueHinweise(string $montag, array $m, array $wechsel): array {
        $id = (int)$m['id'];
        $vorher = array_column(self::pruefung($montag, [$m])[$id] ?? [], 'wert', 'nr');
        return array_values(array_filter(self::pruefung($montag, [$m], $wechsel)[$id] ?? [], fn($w) => !isset($vorher[$w['nr']]) || $w['wert'] > $vorher[$w['nr']]));
    }

    /**
     * Minuten Pause, die der Arbeitszeit dieses Tages noch fehlen (Arbeitszeitgesetz bzw. Jugendarbeitsschutz, Zeiten::PFLICHT). Es zählen Pausen ab 15 Minuten
     * und die Zeit zwischen zwei Diensten; ein Stück ohne jede Pause darf nicht länger sein als die erste Schwelle. @param list<array> $dienste alle Dienste des Tages
     */
    public static function pauseFehlt(array $m, string $tag, array $dienste): int {
        usort($dienste, static fn($a, $b) => (int)$a['von'] <=> (int)$b['von']);
        $regeln = Zeiten::jugend($m, $tag) ? Zeiten::PFLICHT_JUGEND : Zeiten::PFLICHT;
        $arbeit = 0; $pause = 0; $ende = null; $stueck = 0; $lang = 0;
        foreach ($dienste as $d) {
            $arbeit += self::dauer($d);
            $luecke = $ende === null ? 0 : (int)$d['von'] - $ende;
            if ($luecke >= Zeiten::PAUSE_MIN) { $pause += $luecke; $stueck = 0; }
            $p = self::pausen($d);
            $eigene = $p ? array_sum(array_filter(array_map(static fn($x) => $x[1] - $x[0], $p), static fn($x) => $x >= Zeiten::PAUSE_MIN)) : ((int)$d['pause'] >= Zeiten::PAUSE_MIN ? (int)$d['pause'] : 0);
            $pause += $eigene;
            $stueck = $eigene > 0 ? 0 : $stueck + self::dauer($d);
            $lang = max($lang, $stueck);
            $ende = (int)$d['bis'];
        }
        $fehlt = 0;
        foreach ($regeln as [$ab, $min]) if ($arbeit > $ab) $fehlt = max($fehlt, $min - $pause);
        [$ab, $min] = $regeln[count($regeln) - 1];
        return $lang > $ab ? max($fehlt, $min) : max(0, $fehlt);
    }

    /**
     * Dienst mit der an diesem Tag nötigen Pause: Eine Pause ohne Uhrzeit wird länger; mit Uhrzeit verlängert sich die letzte nach hinten.
     * @param list<array> $andere die übrigen Dienste der Person an diesem Tag @return array|null null = passt nicht mehr in den Dienst
     */
    public static function mitPause(array $m, string $tag, array $d, array $andere): ?array {
        for ($i = 0; $i < 5; $i++) {
            $fehlt = self::pauseFehlt($m, $tag, [...$andere, $d]);
            if ($fehlt === 0) return $d;
            $p = self::pausen($d);
            if ($p) {
                $p[count($p) - 1][1] += $fehlt;
                if ($p[count($p) - 1][1] >= (int)$d['bis']) return null;
                $d['pausen'] = implode(',', array_map(static fn($x) => $x[0] . '-' . $x[1], $p));
                $d['pause'] = array_sum(array_map(static fn($x) => $x[1] - $x[0], $p));
            } else $d['pause'] = (int)$d['pause'] + $fehlt;
            if (self::dauer($d) < 60) return null;
        }
        return null;
    }

    // ---- Musterwoche und Kopieren --------------------------------------------------------------------------------------------

    /** @return list<array{id:int, name:string, dienste:int, wochen:int, beginn:string}> Muster nach Namen; wochen > 1 = Wechsel über mehrere Wochen */
    public static function vorlagen(): array {
        return self::pdo()->query('SELECT v.id, v.name, (SELECT COUNT(*) FROM dienst_vorlage z WHERE z.vorlage = v.id) AS dienste, v.wochen, v.beginn FROM dienst_vorlagen v ORDER BY v.name COLLATE NOCASE, v.id')->fetchAll();
    }

    public static function vorlage(int $id): ?array {
        foreach (self::vorlagen() as $v) if ((int)$v['id'] === $id) return $v;
        return null;
    }

    /**
     * Welche Woche des Wechsels in die Woche ab $montag fällt (1 … wochen). Gezählt wird ab dem Montag, an dem das Muster zuletzt mit
     * Woche 1 begann; wurde es noch nie angewendet, beginnt es mit Woche 1.
     */
    public static function vorlageWoche(array $v, string $montag): int {
        $n = max(1, (int)$v['wochen']);
        if ($n === 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v['beginn'])) return 1;
        $w = intdiv((int)round((strtotime($montag . ' 12:00:00 UTC') - strtotime($v['beginn'] . ' 12:00:00 UTC')) / 86400), 7);
        return (($w % $n) + $n) % $n + 1;
    }

    /** Standarddienstplan: Diese Musterwoche gilt in Wochen ohne veröffentlichten Plan (heute nur für den Kalender, Besetzungsplan). null = keine gewählt. */
    public static function standard(): ?array {
        $id = (int)Speicher::einstellung('dienst_standard');
        return $id > 0 ? self::vorlage($id) : null;
    }

    /** $id = 0: kein Standard. $woche = welche Woche des Musters gerade läuft; nötig bei mehreren, sonst stünde der Wechsel still (vorlageWoche ohne Beginn ist immer 1). */
    public static function standardSetzen(int $id, int $woche = 0): void {
        Speicher::gesperrt(static function () use ($id, $woche): void {
            if ($id > 0) {
                $v = self::vorlage($id);
                if (!$v) throw new InvalidArgumentException('Diese Musterwoche gibt es nicht mehr.');
                if ((int)$v['wochen'] > 1) {
                    if ($woche < 1 || $woche > (int)$v['wochen']) throw new InvalidArgumentException('Bitte wählen, welche Woche des Musters gerade läuft.');
                    self::pdo()->prepare('UPDATE dienst_vorlagen SET beginn = ? WHERE id = ?')->execute([Zeiten::plus(Zeiten::montag(Zeiten::heute()), -7 * ($woche - 1)), $id]);
                }
            }
            Speicher::einstellen('dienst_standard', $id > 0 ? (string)$id : '');
        });
        Besetzungsplan::melden();
    }

    /**
     * Die Dienste dieser Woche als Muster merken: $id > 0 ersetzt in diesem Muster die Woche $woche des Wechsels (wochen + 1 hängt eine
     * weitere Woche an), sonst entsteht ein neues Muster mit Namen (z. B. „Normal“ oder „Unterbesetzt“). Eine angehängte Woche darf leer sein.
     */
    public static function vorlageSpeichern(string $montag, int $id, mixed $name, int $woche = 1): int {
        $dienste = self::wochenDienste($montag);
        $p = self::pdo();
        $wochen = 1;
        if ($id > 0) {
            $v = self::vorlage($id);
            if (!$v) throw new InvalidArgumentException('Diese Musterwoche gibt es nicht mehr.');
            $wochen = (int)$v['wochen'];
            if ($woche < 1 || $woche > $wochen + 1) throw new InvalidArgumentException('Diese Woche gibt es in dem Muster nicht.');
            if ($woche > self::MAX_WOCHEN) throw new InvalidArgumentException('Ein Muster wiederholt sich nach höchstens ' . self::MAX_WOCHEN . ' Wochen.');
        } else {
            $woche = 1;
            $name = Personal::zeile($name, 'Name der Musterwoche', 30);
            $st = $p->prepare('SELECT id FROM dienst_vorlagen WHERE name = ? COLLATE NOCASE');
            $st->execute([$name]);
            if ($st->fetch()) throw new InvalidArgumentException('Eine Musterwoche mit diesem Namen gibt es schon. Zum Ersetzen bitte sie in der Liste wählen.');
            if (count(self::vorlagen()) >= self::MAX_VORLAGEN) throw new InvalidArgumentException('Höchstens ' . self::MAX_VORLAGEN . ' Musterwochen. Nicht mehr gebrauchte löschen Sie unter Einstellungen → Musterwochen.');
        }
        if (!$dienste && max($wochen, $woche) === 1) throw new InvalidArgumentException('In dieser Woche ist kein Dienst eingetragen; die Musterwoche wäre leer.');
        $p->beginTransaction();
        if ($id > 0) {
            $p->prepare('DELETE FROM dienst_vorlage WHERE vorlage = ? AND woche = ?')->execute([$id, $woche]);
            if ($woche > $wochen) $p->prepare('UPDATE dienst_vorlagen SET wochen = ? WHERE id = ?')->execute([$woche, $id]);
            // Der Standard bekommt seine zweite Woche und wurde noch nie angewendet: Gezählt wird so, wie die gespeicherte Woche liegt
            if ($woche > $wochen && (string)$v['beginn'] === '' && (int)Speicher::einstellung('dienst_standard') === $id) $p->prepare('UPDATE dienst_vorlagen SET beginn = ? WHERE id = ?')->execute([Zeiten::plus($montag, -7 * ($woche - 1)), $id]);
        } else { $p->prepare('INSERT INTO dienst_vorlagen (name) VALUES (?)')->execute([$name]); $id = (int)$p->lastInsertId(); }
        $st = $p->prepare('INSERT INTO dienst_vorlage (vorlage, mitarbeiter, wochentag, von, bis, pause, pausen, platz, plaetze, schicht, woche) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($dienste as $ma => $tage) foreach ($tage as $tag => $liste) foreach ($liste as $d) {
            $st->execute([$id, $ma, (int)date('N', strtotime($tag . ' 12:00:00')), (int)$d['von'], (int)$d['bis'], (int)$d['pause'], (string)$d['pausen'], (int)$d['platz'], (string)$d['plaetze'], (int)$d['schicht'], $woche]);
        }
        $p->commit();
        Besetzungsplan::melden();   // es kann der Standard sein
        return $id;
    }

    /** Die letzte Woche eines Wechsels entfernen (das Muster wiederholt sich dann eine Woche früher). */
    public static function vorlageKuerzen(int $id): void {
        $v = self::vorlage($id);
        if (!$v) throw new InvalidArgumentException('Diese Musterwoche gibt es nicht mehr.');
        if ((int)$v['wochen'] < 2) throw new InvalidArgumentException('Dieses Muster hat nur eine Woche.');
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('DELETE FROM dienst_vorlage WHERE vorlage = ? AND woche >= ?')->execute([$id, (int)$v['wochen']]);
        $p->prepare('UPDATE dienst_vorlagen SET wochen = ? WHERE id = ?')->execute([(int)$v['wochen'] - 1, $id]);
        $p->commit();
        Besetzungsplan::melden();
    }

    /** War sie der Standard, gibt es danach keinen mehr. */
    public static function vorlageLoeschen(int $id): void {
        self::pdo()->prepare('DELETE FROM dienst_vorlagen WHERE id = ?')->execute([$id]);
        if ((int)Speicher::einstellung('dienst_standard') === $id) Speicher::einstellen('dienst_standard', '');
        Besetzungsplan::melden();
    }

    /**
     * Zeilen (Mitarbeiter, Wochentag, Zeiten, Platz) in eine Woche eintragen – nur an Tagen ab heute, an denen die Person noch keinen Dienst hat,
     * beschäftigt und nicht ganztägig abwesend ist und die Praxis nicht geschlossen ist (Feiertag, Praxisurlaub, andere ganztägige Schließung;
     * diese Tage merkt $zuTage für die Meldung). Entfernte Arbeitsplätze werden leer übernommen.
     */
    private static function eintragen(string $montag, array $zeilen): int { return Speicher::gesperrt(static fn(): int => self::zeilenEintragen($montag, $zeilen)); }

    private static function zeilenEintragen(string $montag, array $zeilen): int {
        $heute = Zeiten::heute();
        $da = self::wochenDienste($montag);
        $p = self::pdo();
        $st = $p->prepare('INSERT INTO dienste (mitarbeiter, datum, von, bis, pause, pausen, platz, plaetze, schicht, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')');
        $n = 0;
        $leute = [];
        foreach ($zeilen as $z) {
            $ma = (int)$z['mitarbeiter'];
            $tag = Zeiten::plus($montag, (int)$z['wochentag'] - 1);
            if ($tag < $heute || isset($da[$ma][$tag])) continue;
            if (self::geschlossen($tag)) { self::$zuTage[$tag] = true; continue; }
            $leute[$ma] ??= Personal::mitarbeiter($ma, $heute);
            $m = $leute[$ma];
            if (!$m || !$m['aktiv'] || ($m['eintritt'] !== '' && $tag < $m['eintritt']) || ($m['austritt'] !== '' && $tag > $m['austritt']) || self::abwesend($ma, $tag)) continue;
            $pw = self::platzUebernahme($z);
            $st->execute([$ma, $tag, (int)$z['von'], (int)$z['bis'], (int)$z['pause'], (string)($z['pausen'] ?? ''), $pw['platz'], $pw['plaetze'], (int)$z['schicht']]);
            if (self::veroeffentlicht($montag)) self::neuMerken($ma, $montag, 'anders');
            $n++;
        }
        self::melden();
        return $n;
    }

    /**
     * Muster eintragen: $anzahl Wochen ab $montag; $start = Woche des Wechsels, die auf $montag fällt (0 = die, die nach dem bisherigen
     * Lauf an der Reihe ist). Danach geht es der Reihe nach weiter und beginnt nach der letzten Woche wieder mit Woche 1.
     */
    public static function vorlageAnwenden(string $montag, int $id, int $start = 0, int $anzahl = 1): int {
        $v = self::vorlage($id);
        if (!$v) throw new InvalidArgumentException('Diese Musterwoche gibt es nicht mehr.');
        $wochen = max(1, (int)$v['wochen']);
        if ($start < 0 || $start > $wochen) throw new InvalidArgumentException('Diese Woche gibt es in dem Muster nicht.');
        if ($anzahl < 1 || $anzahl > self::MAX_VORAUS) throw new InvalidArgumentException('Bitte 1 bis ' . self::MAX_VORAUS . ' Wochen wählen.');
        if ($start === 0) $start = self::vorlageWoche($v, $montag);
        $st = self::pdo()->prepare('SELECT * FROM dienst_vorlage WHERE vorlage = ? ORDER BY mitarbeiter, wochentag, von');
        $st->execute([$id]);
        $nach = [];
        foreach ($st->fetchAll() as $z) $nach[(int)$z['woche']][] = $z;
        // Ein Schritt: So geht auch bei vielen Wochen nur eine Meldung an die anderen Module
        return Speicher::gesperrt(static function () use ($montag, $id, $start, $anzahl, $wochen, $nach): int {
            if ($wochen > 1) self::pdo()->prepare('UPDATE dienst_vorlagen SET beginn = ? WHERE id = ?')->execute([Zeiten::plus($montag, -7 * ($start - 1)), $id]);
            $n = 0;
            for ($i = 0; $i < $anzahl; $i++) $n += self::eintragen(Zeiten::plus($montag, 7 * $i), $nach[($start - 1 + $i) % $wochen + 1] ?? []);
            return $n;
        });
    }

    public static function vorwocheKopieren(string $montag): int {
        $zeilen = [];
        foreach (self::wochenDienste(Zeiten::plus($montag, -7)) as $ma => $tage) foreach ($tage as $tag => $liste) foreach ($liste as $d) {
            $zeilen[] = ['mitarbeiter' => $ma, 'wochentag' => (int)date('N', strtotime($tag . ' 12:00:00'))] + $d;
        }
        return self::eintragen($montag, $zeilen);
    }

    /** @var array<string,true> beim letzten Übernehmen ausgelassene Tage, weil die Praxis geschlossen ist */
    private static array $zuTage = [];

    /** Praxis an diesem Tag ganz geschlossen? '' = nein (auch bei einer Sonderöffnung am Feiertag), sonst der Name des Feiertags bzw. „Praxis geschlossen“. */
    public static function geschlossen(string $tag): string {
        $pt = Urlaub::praxistage();
        if (isset($pt['zu'][$tag])) return isset($pt['feiertag'][$tag]) && $pt['feiertag'][$tag] !== '' ? $pt['feiertag'][$tag] : 'Praxis geschlossen';
        return isset($pt['feiertag'][$tag]) && !isset($pt['sonder'][$tag]) ? ($pt['feiertag'][$tag] !== '' ? $pt['feiertag'][$tag] : 'Feiertag') : '';
    }

    /**
     * Was an diesem Tag anders ist als sonst: Schließung, Sonderöffnung oder geschlossene Stunden. Nur Anzeige – Dienste ändert Praxisherz deshalb nie.
     * @return array{0:string,1:string} Art (zu | sonder | teil | '') und Text
     */
    public static function besonders(string $tag): array {
        if (($zu = self::geschlossen($tag)) !== '') return ['zu', $zu];
        $pt = Urlaub::praxistage();
        $uhr = static fn(string $t): string => $t === '' ? '' : ' ' . $t . ' Uhr';
        if (isset($pt['sonder'][$tag])) return ['sonder', 'Sonderöffnung' . $uhr($pt['sonder'][$tag]) . (isset($pt['teil'][$tag]) ? ', zu' . $uhr($pt['teil'][$tag]) : '')];
        return isset($pt['teil'][$tag]) ? ['teil', 'Praxis zu' . $uhr($pt['teil'][$tag])] : ['', ''];
    }

    /** Meldung nach „Vorwoche kopieren“ bzw. „Musterwoche anwenden“: wie viele Dienste und welche Tage wegen Schließung frei blieben. */
    public static function uebernommenText(int $n): string {
        $zu = array_keys(self::$zuTage);
        self::$zuTage = [];
        sort($zu);
        $frei = $zu ? ' Ausgelassen, weil die Praxis geschlossen ist: ' . rtrim(Urlaub::tageKurz($zu), '.') . '.' : '';
        if ($n === 0) return $zu ? 'Nichts übernommen.' . $frei : 'Nichts übernommen: Es gibt keine passenden Dienste, oder die Tage sind schon belegt, vergangen oder mit Abwesenheit.';
        return ($n === 1 ? '1 Dienst übernommen.' : $n . ' Dienste übernommen.') . $frei;
    }

    // ---- Tausch --------------------------------------------------------------------------------------------------------------

    public static function tausch(int $id): ?array {
        $st = self::pdo()->prepare('SELECT t.*, d.datum, d.von AS d_von, d.bis AS d_bis, d.pause, d.platz, d.mitarbeiter FROM tausch t JOIN dienste d ON d.id = t.dienst WHERE t.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @param list<string> $status @return list<array> Tauschwünsche zu Diensten ab heute, nächster zuerst */
    public static function tauschListe(array $status = ['offen', 'angenommen']): array {
        $st = self::pdo()->prepare('SELECT t.*, d.datum, d.von AS d_von, d.bis AS d_bis, d.pause, d.platz, d.mitarbeiter FROM tausch t JOIN dienste d ON d.id = t.dienst
            WHERE d.datum >= ? AND t.status IN (' . implode(',', array_fill(0, count($status), '?')) . ') ORDER BY d.datum, d.von, t.id');
        $st->execute([Zeiten::heute(), ...$status]);
        return $st->fetchAll();
    }

    /** Offener Tauschwunsch zu einem Dienst (offen oder angenommen). */
    public static function tauschZu(int $dienst): ?array {
        $st = self::pdo()->prepare('SELECT * FROM tausch WHERE dienst = ? AND status IN (\'offen\', \'angenommen\')');
        $st->execute([$dienst]);
        return $st->fetch() ?: null;
    }

    /** Eigenen Dienst zum Tausch anbieten (nur veröffentlichte Woche, nur künftige Dienste). */
    public static function anbieten(int $dienst, array $ich, mixed $notiz): int {
        $d = self::dienst($dienst);
        if (!$d || (int)$d['mitarbeiter'] !== (int)$ich['id']) throw new InvalidArgumentException('Das ist nicht Ihr Dienst.');
        if ($d['datum'] <= Zeiten::heute()) throw new InvalidArgumentException('Nur künftige Dienste lassen sich abgeben.');
        if (!self::veroeffentlicht(Zeiten::montag((string)$d['datum']))) throw new InvalidArgumentException('Der Plan dieser Woche ist noch nicht veröffentlicht.');
        if (self::tauschZu($dienst)) throw new InvalidArgumentException('Dieser Dienst ist schon angeboten.');
        // Prüfung und Eintrag in einem Schritt: ein Doppelklick legt kein zweites Angebot an.
        $st = self::pdo()->prepare('INSERT INTO tausch (dienst, von, von_name, notiz, zeit) SELECT ?, ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM tausch WHERE dienst = ? AND status IN (\'offen\', \'angenommen\'))');
        $st->execute([$dienst, (int)$ich['id'], (string)$ich['name'], Personal::zeile($notiz, 'Notiz', 200, true), Zeiten::jetzt(), $dienst]);
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Dieser Dienst ist schon angeboten.');
        return (int)self::pdo()->lastInsertId();
    }

    /** Kann diese Person den Dienst übernehmen? Leerer Text = ja, sonst der Grund. */
    public static function hindernis(array $t, array $m): string {
        if ((int)$t['mitarbeiter'] === (int)$m['id']) return 'Das ist Ihr eigener Dienst.';
        if (($m['eintritt'] !== '' && $t['datum'] < $m['eintritt']) || ($m['austritt'] !== '' && $t['datum'] > $m['austritt'])) return 'An diesem Tag nicht beschäftigt.';
        if (self::abwesend((int)$m['id'], (string)$t['datum'])) return 'An diesem Tag abwesend.';
        if (self::belegt((int)$m['id'], (string)$t['datum'], (int)$t['d_von'], (int)$t['d_bis'])) return 'Zu dieser Zeit ist schon ein eigener Dienst eingetragen.';
        return '';
    }

    /** „Ich übernehme“: danach bestätigt die Praxisleitung. */
    public static function uebernehmen(int $id, array $ich): void {
        $t = self::tausch($id);
        if (!$t || $t['status'] !== 'offen' || $t['datum'] <= Zeiten::heute()) throw new InvalidArgumentException('Dieses Angebot gibt es nicht mehr.');
        if (($h = self::hindernis($t, $ich)) !== '') throw new InvalidArgumentException($h);
        $st = self::pdo()->prepare('UPDATE tausch SET status = \'angenommen\', an = ?, an_name = ? WHERE id = ? AND status = \'offen\'');
        $st->execute([(int)$ich['id'], (string)$ich['name'], $id]);
        // Zwei Personen klicken gleichzeitig: nur die erste übernimmt, die zweite bekommt keine Erfolgsmeldung.
        if ($st->rowCount() !== 1) throw new InvalidArgumentException('Diesen Dienst hat gerade schon jemand anderes übernommen.');
    }

    /** Angebot zurückziehen (Anbietende) oder die eigene Zusage zurücknehmen (Übernehmende; das Angebot ist dann wieder offen). */
    public static function tauschZurueck(int $id, array $ich): void {
        $t = self::tausch($id);
        if (!$t || !in_array($t['status'], ['offen', 'angenommen'], true)) throw new InvalidArgumentException('Dieses Angebot gibt es nicht mehr.');
        if ((int)$t['von'] === (int)$ich['id']) self::pdo()->prepare('UPDATE tausch SET status = \'zurueck\' WHERE id = ?')->execute([$id]);
        elseif ($t['status'] === 'angenommen' && (int)$t['an'] === (int)$ich['id']) self::pdo()->prepare('UPDATE tausch SET status = \'offen\', an = 0, an_name = \'\' WHERE id = ?')->execute([$id]);
        else throw new InvalidArgumentException('Das ist nicht Ihr Angebot.');
    }

    /** Praxisleitung bestätigt (der Dienst wechselt die Person; das Wochensoll beider bleibt) oder lehnt ab. */
    public static function tauschEntscheiden(int $id, bool $ja, array $wer): array { return Speicher::gesperrt(static fn(): array => self::tauschBuchen($id, $ja, $wer)); }

    private static function tauschBuchen(int $id, bool $ja, array $wer): array {
        $t = self::tausch($id);
        if (!$t || $t['status'] !== 'angenommen') throw new InvalidArgumentException('Dieser Tausch wartet nicht auf eine Bestätigung.');
        $p = self::pdo();
        if ($ja) {
            $neu = Personal::mitarbeiter((int)$t['an'], Zeiten::heute());
            if (!$neu) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
            if (($h = self::hindernis($t, $neu)) !== '') throw new InvalidArgumentException($neu['name'] . ': ' . $h);
        }
        $st = $p->prepare('UPDATE tausch SET status = ?, e_name = ?, e_zeit = ?, gesehen = 0 WHERE id = ?');
        $st->execute([$ja ? 'bestaetigt' : 'abgelehnt', (string)$wer['name'], Zeiten::jetzt(), $id]);
        if ($ja) $p->prepare('UPDATE dienste SET mitarbeiter = ?, schicht = ? WHERE id = ?')->execute([(int)$t['an'], self::schichtFuer((int)(self::dienst((int)$t['dienst'])['schicht'] ?? 0), (int)$t['an']), (int)$t['dienst']]);
        if ($ja) self::melden();
        return $t;
    }

    /** @return list<array> Entscheidungen, die diese Person (als Anbietende oder Übernehmende) noch nicht gesehen hat */
    public static function tauschUngesehen(int $ma, bool $merken = false): array {
        $st = self::pdo()->prepare('SELECT t.*, d.datum, d.von AS d_von, d.bis AS d_bis FROM tausch t JOIN dienste d ON d.id = t.dienst WHERE t.gesehen = 0 AND t.status IN (\'bestaetigt\', \'abgelehnt\') AND (t.von = ? OR t.an = ?) ORDER BY t.id');
        $st->execute([$ma, $ma]);
        $l = $st->fetchAll();
        // Jede der beiden Personen sieht die Meldung einmal: gesehen zählt 0 → 1 (eine hat gesehen) → 2; welche zuerst, steht in gesehen_von.
        $out = [];
        foreach ($l as $t) {
            if ((int)$t['gesehen_von'] === $ma) continue;
            $out[] = $t;
            if ($merken) self::pdo()->prepare('UPDATE tausch SET gesehen = CASE WHEN gesehen_von = 0 THEN 0 ELSE 1 END, gesehen_von = CASE WHEN gesehen_von = 0 THEN ? ELSE gesehen_von END WHERE id = ?')->execute([$ma, (int)$t['id']]);
        }
        return $out;
    }
}
