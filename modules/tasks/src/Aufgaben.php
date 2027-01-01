<?php
declare(strict_types=1);
namespace PraxisherzTasks;

use InvalidArgumentException;

/**
 * Fachlogik: Arbeitsplätze, Funktionen, Aufgaben mit Intervallen, Abhaken je Zeitraum, Wochenplan und Tageswahl des Arbeitsplatzes.
 * Aufgaben enthalten keine Patientendaten; gespeichert wird nur, wer wann abgehakt hat.
 */
final class Aufgaben {
    /** Alte Haken, Messwerte und Tageswahlen nach den Löschfristen entfernen (fristen.json; Gerätebuch und Wartungen bleiben). */
    public static function aufraeumen(?int $jetzt = null): void {
        $f = tk_modul()->fristen();
        $erledigt = $f->grenze('erledigt', null, $jetzt);
        $wahl = $f->tag('wahl', null, $jetzt);
        if ($erledigt !== null) self::pdo()->prepare('DELETE FROM erledigt WHERE zeit < ?')->execute([$erledigt]);
        if ($wahl !== null) self::pdo()->prepare('DELETE FROM wahl WHERE datum < ?')->execute([$wahl]);
    }

    /** Einmal am Tag alles nach seiner Frist löschen; die Startseite fragt die Hinweise laufend ab, ein eigener Dienst ist nicht nötig. */
    public static function taeglich(): void {
        $f = \PraxisherzModul::fluechtig(Speicher::$data) . '/aufgeraeumt';
        if (is_file($f) && date('Y-m-d', (int)filemtime($f)) === date('Y-m-d')) return;
        @touch($f);
        foreach ([self::aufraeumen(...), Notizen::aufraeumen(...), Bestellung::aufraeumen(...), Auftraege::aufraeumen(...), Uebernahme::aufraeumen(...)] as $tun) {
            try { $tun(); } catch (\Throwable $e) { error_log('tasks: Löschfristen: ' . get_class($e)); }
        }
    }

    public const INTERVALLE = ['tag' => 'täglich', 'woche' => 'wöchentlich', 'monat' => 'monatlich', 'quartal' => 'quartalsweise', 'halbjahr' => 'halbjährlich', 'jahr' => 'jährlich', 'tage' => 'alle … Tage', 'einmal' => 'einmalig'];
    /** Erledigte einmalige Aufgaben verschwinden nach so vielen Tagen aus den Listen (der Verlauf bleibt). */
    public const EINMAL_TAGE = 7;
    /** Längster Vorlauf (Tage vor der Fälligkeit) je Intervall: kürzer als der kleinste Abstand zweier Fälligkeiten, damit nie zwei Zeiträume zugleich anstehen. */
    public const VORLAUF_MAX = ['woche' => 6, 'monat' => 27, 'quartal' => 88, 'halbjahr' => 180, 'jahr' => 364, 'einmal' => 365];
    /** Monate je Zeitraum, in denen der Fälligkeitsmonat gewählt werden kann */
    public const MONATE_IM = ['quartal' => 3, 'halbjahr' => 6, 'jahr' => 12];
    public const MONATSNAMEN = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    public const TAGE = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    private static function pdo(): \PDO { return Speicher::pdo(); }
    /** @return list<array> */
    private static function alle(string $sql, array $p = []): array { $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
    private static function eins(string $sql, array $p = []): ?array { $st = self::pdo()->prepare($sql); $st->execute($p); return $st->fetch() ?: null; }

    /** Verknüpftes QM-Dokument: eingefügter Link (…/qm/dokument/12) oder nur die Nummer; leer = keines. */
    public static function qmDokument(mixed $wert): int {
        $roh = is_scalar($wert) ? trim((string)$wert) : '-';
        if ($roh === '') return 0;
        if (preg_match('~^(?:(?:https?://[^/?#\s]+)?/?qm/dokument/)?([0-9]{1,9})(?:[/?#]\S*)?$~D', $roh, $m)) return (int)$m[1];
        throw new InvalidArgumentException('„Anleitung aus dem QM“: Bitte öffnen Sie das Dokument im QM und fügen Sie den Link aus der Adresszeile ein.');
    }

    /** Einzeiliger Text aus einem Formular: ohne Steuerzeichen, gekürzt geprüft. */
    public static function zeile(mixed $wert, string $feld, int $max, bool $pflicht = true): string {
        $t = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($wert) ? $wert : ''));
        if ($pflicht && $t === '') throw new InvalidArgumentException($feld . ' fehlt.');
        if (mb_strlen($t) > $max) throw new InvalidArgumentException($feld . ' ist zu lang (höchstens ' . $max . ' Zeichen).');
        return $t;
    }

    /** Datum JJJJ-MM-TT oder leer; sonst Fehler. */
    public static function datum(mixed $wert, string $feld, bool $pflicht = false): string {
        $t = is_string($wert) ? trim($wert) : '';
        if ($t === '' && !$pflicht) return '';
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $t);
        if (!$d || $d->format('Y-m-d') !== $t || $t < '2000-01-01' || $t > '2100-12-31') throw new InvalidArgumentException($feld . ': bitte ein gültiges Datum wählen.');
        return $t;
    }

    /** Zahl aus einem Formular („9,2“ oder „9.2“); leer = null. */
    public static function zahl(mixed $wert, string $feld): ?float {
        $t = is_string($wert) || is_int($wert) || is_float($wert) ? trim(str_replace(',', '.', (string)$wert)) : '';
        if ($t === '') return null;
        if (!preg_match('/^-?[0-9]{1,7}(\.[0-9]{1,3})?$/D', $t)) throw new InvalidArgumentException($feld . ': bitte eine Zahl eingeben, z. B. 5,4.');
        return (float)$t;
    }

    /** Zahl für die Anzeige: Komma, höchstens drei Nachkommastellen, ohne überflüssige Nullen. */
    public static function zahlText(float $z): string {
        $t = rtrim(rtrim(number_format($z, 3, ',', ''), '0'), ',');
        return $t === '-0' ? '0' : $t;
    }

    /** Sollbereich einer Messwert-Aufgabe als Text („2 bis 8 °C“) oder leer. */
    public static function sollText(array $a): string {
        $e = (string)($a['einheit'] ?? '') !== '' ? ' ' . $a['einheit'] : '';
        $min = $a['soll_min'] ?? null; $max = $a['soll_max'] ?? null;
        if ($min !== null && $max !== null) return self::zahlText((float)$min) . ' bis ' . self::zahlText((float)$max) . $e;
        if ($min !== null) return 'mindestens ' . self::zahlText((float)$min) . $e;
        return $max !== null ? 'höchstens ' . self::zahlText((float)$max) . $e : '';
    }

    /** Kürzel aus dem Namen: Anfangsbuchstaben ohne Titel („Dr. med. Erika Beispiel“ → „EB“). */
    public static function kuerzel(string $name): string {
        $k = '';
        foreach (preg_split('/[\s,]+/u', $name) ?: [] as $w) {
            if ($w === '' || preg_match('/^(dr|med|prof|dipl|univ|habil|pd|mba|mfa)\.?$/iu', $w) || str_ends_with($w, '.')) continue;
            $k .= mb_strtoupper(mb_substr($w, 0, 1));
        }
        return mb_substr($k !== '' ? $k : mb_strtoupper(mb_substr(trim($name), 0, 2)), 0, 4);
    }

    // ---- Arbeitsplätze und Funktionen -------------------------------------------------------------------------------

    /** @return list<array{id:int,name:string}> */
    public static function plaetze(): array { return self::alle('SELECT id, name, farbe FROM plaetze WHERE aktiv = 1 ORDER BY pos, id'); }

    /** Farben für Arbeitsplätze: die Farbstufen 1–20 der Basis (Klassen pf-1 … pf-20); 0 = keine gewählt. */
    public const FARBEN = [0 => 'ohne Farbe', 1 => 'Grün', 2 => 'Blau', 3 => 'Violett', 4 => 'Pink', 5 => 'Rot', 6 => 'Orange', 7 => 'Ocker', 8 => 'Oliv', 9 => 'Türkis', 10 => 'Grau',
        11 => 'Dunkelblau', 12 => 'Indigo', 13 => 'Lila', 14 => 'Weinrot', 15 => 'Braun', 16 => 'Dunkelgrün', 17 => 'Petrol', 18 => 'Himmelblau', 19 => 'Anthrazit', 20 => 'Magenta'];

    /** @return list<array{id:int,name:string,gruppe:string,personen:list<string>}> */
    public static function funktionen(): array {
        $out = self::alle('SELECT id, name, gruppe FROM funktionen WHERE aktiv = 1 ORDER BY pos, id');
        foreach ($out as &$f) $f['personen'] = array_column(self::alle('SELECT login FROM funktion_personen WHERE funktion = ? ORDER BY login', [$f['id']]), 'login');
        return $out;
    }

    public static function platzSpeichern(int $id, string $name, ?int $farbe = null): int {
        $name = self::zeile($name, 'Name des Arbeitsplatzes', 40);
        if ($farbe !== null && !isset(self::FARBEN[$farbe])) throw new InvalidArgumentException('Diese Farbe gibt es nicht.');
        if (self::eins('SELECT id FROM plaetze WHERE aktiv = 1 AND name = ? COLLATE NOCASE AND id <> ?', [$name, $id])) throw new InvalidArgumentException('Diesen Arbeitsplatz gibt es schon.');
        if ($id > 0) {
            self::pdo()->prepare('UPDATE plaetze SET name = ? WHERE id = ? AND aktiv = 1')->execute([$name, $id]);
            if ($farbe !== null) self::pdo()->prepare('UPDATE plaetze SET farbe = ? WHERE id = ? AND aktiv = 1')->execute([$farbe, $id]);
            return $id;
        }
        if (count(self::plaetze()) >= 20) throw new InvalidArgumentException('Höchstens 20 Arbeitsplätze.');
        self::pdo()->prepare('INSERT INTO plaetze (name, pos, farbe) VALUES (?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM plaetze), ?)')->execute([$name, $farbe ?? 0]);
        return (int)self::pdo()->lastInsertId();
    }

    /**
     * Bereiche der Basis übernehmen (Einrichtung → Arbeitsplätze, core_api 14; Wahl des Nutzers 21.12.2026): die Liste der Basis gilt, Kennungen
     * bleiben (die Basis hat die bisherigen Arbeitsplätze mit ihrer Kennung übernommen). Was dort fehlt, ist hier nicht mehr aktiv (wie Löschen,
     * Wochenplan und künftige Wahl dazu gehen). Schreibt nur bei geänderter Liste. @param list<array{id:int,name:string,farbe:int}> $liste
     */
    public static function bereicheUebernehmen(array $liste): void {
        $pruef = hash('sha256', (string)json_encode($liste));
        if (self::einstellung('bereiche_pruef') === $pruef) return;
        $p = self::pdo();
        $p->beginTransaction();
        try {
            $ids = [];
            foreach (array_values($liste) as $i => $b) {
                $id = (int)$b['id'];
                if ($id < 1 || $id > 999999999) continue;
                $ids[] = $id;
                $p->prepare('INSERT INTO plaetze (id, name, pos, farbe, aktiv) VALUES (?, ?, ?, ?, 1) ON CONFLICT(id) DO UPDATE SET name = excluded.name, pos = excluded.pos, farbe = excluded.farbe, aktiv = 1')
                    ->execute([$id, mb_substr((string)$b['name'], 0, 40), $i + 1, isset(self::FARBEN[(int)$b['farbe']]) ? (int)$b['farbe'] : 0]);
            }
            foreach (self::alle('SELECT id FROM plaetze WHERE aktiv = 1') as $z) {
                if (in_array((int)$z['id'], $ids, true)) continue;
                $p->prepare('UPDATE plaetze SET aktiv = 0 WHERE id = ?')->execute([(int)$z['id']]);
                $p->prepare('DELETE FROM plan WHERE platz = ?')->execute([(int)$z['id']]);
                $p->prepare('DELETE FROM wahl WHERE platz = ? AND datum >= ?')->execute([(int)$z['id'], date('Y-m-d')]);
            }
            $p->prepare('INSERT INTO einstellungen (name, wert) VALUES (\'bereiche_pruef\', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert')->execute([$pruef]);
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
    }

    /**
     * Für die Basis (Verbindung „arbeitsplatz“, <ordner>/bereiche.json): Arbeitsplätze mit Kennung und Farbe (übernimmt sie einmal), Bereich je PC
     * und die Zahl der aktiven Aufgaben je Bereich (damit dort keiner mit Aufgaben gelöscht wird). Schreibt nur bei geändertem Inhalt.
     */
    public static function bereicheMelden(string $ordner): void {
        if ($ordner === '' || !@is_dir($ordner) || is_link($ordner)) return;
        $aufgaben = [];
        foreach (self::alle("SELECT ziel, COUNT(*) AS n FROM aufgaben WHERE aktiv = 1 AND art = 'platz' GROUP BY ziel") as $z) $aufgaben[(string)(int)$z['ziel']] = (int)$z['n'];
        $pcs = [];
        foreach (self::alle('SELECT pc, platz FROM pc_bereich') as $z) $pcs[(string)$z['pc']] = (int)$z['platz'];
        $neu = (string)json_encode(['format' => 1, 'plaetze' => array_map(fn($x) => ['id' => (int)$x['id'], 'name' => (string)$x['name'], 'farbe' => (int)($x['farbe'] ?? 0)], self::plaetze()),
            'pcs' => (object)$pcs, 'aufgaben' => (object)$aufgaben], JSON_UNESCAPED_UNICODE);
        $datei = $ordner . '/bereiche.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        if (@file_put_contents($datei . '.neu', $neu) === false) return;
        @chmod($datei . '.neu', 0640);
        @rename($datei . '.neu', $datei);
    }

    /**
     * Zuständigkeiten der Basis übernehmen (Einrichtung → Benutzer und Gruppen → Zuständigkeiten; Entscheidung des Nutzers 26.12.2026): ihre Liste gilt, die
     * Kennungen bleiben – Aufgaben, Abläufe und Muster behalten ihre Zuordnung. Was dort fehlt, ist hier nicht mehr aktiv,
     * außer es hängen noch Aufgaben oder Abläufe daran (z. B. dort gelöscht, während dieses Modul entfernt war): Die sähe sonst niemand mehr. Schreibt nur bei geänderter Liste.
     * @param list<array{id:int,name:string,gruppe:string,personen:list<string>}> $liste
     */
    public static function funktionenUebernehmen(array $liste): void {
        $liste = array_map(static fn(array $z): array => ['id' => (int)$z['id'], 'name' => mb_substr((string)$z['name'], 0, 40), 'gruppe' => mb_substr((string)$z['gruppe'], 0, 60), 'personen' => array_values($z['personen'])], array_values($liste));
        $pruef = hash('sha256', (string)json_encode($liste));
        if (self::einstellung('funktionen_pruef') === $pruef) return;
        $p = self::pdo();
        $p->beginTransaction();
        try {
            $ids = [];
            $st = $p->prepare('INSERT OR IGNORE INTO funktion_personen (funktion, login) VALUES (?, ?)');
            foreach ($liste as $i => $z) {
                if ($z['id'] < 1 || $z['id'] > 999999999) continue;
                $ids[] = $z['id'];
                $p->prepare('INSERT INTO funktionen (id, name, gruppe, pos, aktiv) VALUES (?, ?, ?, ?, 1) ON CONFLICT(id) DO UPDATE SET name = excluded.name, gruppe = excluded.gruppe, pos = excluded.pos, aktiv = 1')
                    ->execute([$z['id'], $z['name'], $z['gruppe'], $i + 1]);
                $p->prepare('DELETE FROM funktion_personen WHERE funktion = ?')->execute([$z['id']]);
                foreach ($z['personen'] as $l) $st->execute([$z['id'], $l]);
            }
            foreach (self::alle('SELECT id FROM funktionen WHERE aktiv = 1') as $z) {
                if (in_array((int)$z['id'], $ids, true) || self::eins("SELECT id FROM aufgaben WHERE aktiv = 1 AND art = 'funktion' AND ziel = ?", [(int)$z['id']])
                    || self::eins("SELECT id FROM ablaeufe WHERE art = 'funktion' AND ziel = ?", [(int)$z['id']])) continue;
                $p->prepare('UPDATE funktionen SET aktiv = 0 WHERE id = ?')->execute([(int)$z['id']]);
                $p->prepare('DELETE FROM funktion_personen WHERE funktion = ?')->execute([(int)$z['id']]);
            }
            $p->prepare('INSERT INTO einstellungen (name, wert) VALUES (\'funktionen_pruef\', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert')->execute([$pruef]);
            $p->commit();
        } catch (\Throwable $e) {
            $p->rollBack();
            throw $e;
        }
    }

    /**
     * Für die Basis (<ordner>/funktionen.json, Verbindung „arbeitsplatz“): Funktionen mit Kennung, Gruppe und Anmeldenamen (übernimmt sie einmal) und die Zahl der
     * Aufgaben und Abläufe je Funktion (damit dort keine mit Aufgaben gelöscht wird). Schreibt nur bei geändertem Inhalt.
     */
    public static function funktionenMelden(string $ordner): void {
        if ($ordner === '' || !@is_dir($ordner) || is_link($ordner)) return;
        $zahl = [];
        foreach (['aufgaben', 'ablaeufe'] as $t) foreach (self::alle("SELECT ziel, COUNT(*) AS n FROM $t WHERE art = 'funktion'" . ($t === 'aufgaben' ? ' AND aktiv = 1' : '') . ' GROUP BY ziel') as $z) $zahl[(string)(int)$z['ziel']] = ($zahl[(string)(int)$z['ziel']] ?? 0) + (int)$z['n'];
        ksort($zahl);
        $neu = (string)json_encode(['format' => 1, 'funktionen' => array_map(fn($f) => ['id' => (int)$f['id'], 'name' => (string)$f['name'], 'gruppe' => (string)$f['gruppe'], 'personen' => $f['personen']], self::funktionen()),
            'aufgaben' => (object)$zahl], JSON_UNESCAPED_UNICODE);
        $datei = $ordner . '/funktionen.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        if (@file_put_contents($datei . '.neu', $neu) === false) return;
        @chmod($datei . '.neu', 0640);
        @rename($datei . '.neu', $datei);
    }

    /** Arbeitsplatz entfernen; nur ohne aktive Aufgaben (sonst gingen Listen still verloren). */
    public static function platzLoeschen(int $id): void {
        if (self::eins('SELECT id FROM aufgaben WHERE aktiv = 1 AND art = \'platz\' AND ziel = ?', [$id])) throw new InvalidArgumentException('Zu diesem Arbeitsplatz gibt es noch Aufgaben. Bitte zuerst die Aufgaben löschen oder umhängen.');
        $p = self::pdo();
        $p->prepare('UPDATE plaetze SET aktiv = 0 WHERE id = ?')->execute([$id]);
        $p->prepare('DELETE FROM plan WHERE platz = ?')->execute([$id]);
        $p->prepare('DELETE FROM wahl WHERE platz = ? AND datum >= ?')->execute([$id, date('Y-m-d')]);
    }

    /** @param list<string> $logins @param list<string> $erlaubt Anmeldenamen mit Zugang zum Modul */
    public static function funktionSpeichern(int $id, string $name, string $gruppe, array $logins, array $erlaubt): int {
        $name = self::zeile($name, 'Name der Funktion', 40);
        $gruppe = self::zeile($gruppe, 'Gruppe', 60, false);
        if (self::eins('SELECT id FROM funktionen WHERE aktiv = 1 AND name = ? COLLATE NOCASE AND id <> ?', [$name, $id])) throw new InvalidArgumentException('Diese Funktion gibt es schon.');
        $p = self::pdo();
        $p->beginTransaction();
        if ($id > 0) $p->prepare('UPDATE funktionen SET name = ?, gruppe = ? WHERE id = ? AND aktiv = 1')->execute([$name, $gruppe, $id]);
        else {
            if (count(self::funktionen()) >= 30) { $p->rollBack(); throw new InvalidArgumentException('Höchstens 30 Funktionen.'); }
            $p->prepare('INSERT INTO funktionen (name, gruppe, pos) VALUES (?, ?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM funktionen))')->execute([$name, $gruppe]);
            $id = (int)$p->lastInsertId();
        }
        $p->prepare('DELETE FROM funktion_personen WHERE funktion = ?')->execute([$id]);
        $st = $p->prepare('INSERT OR IGNORE INTO funktion_personen (funktion, login) VALUES (?, ?)');
        foreach (array_intersect($erlaubt, array_filter($logins, 'is_string')) as $l) $st->execute([$id, $l]);
        $p->commit();
        return $id;
    }

    public static function funktionLoeschen(int $id): void {
        if (self::eins('SELECT id FROM aufgaben WHERE aktiv = 1 AND art = \'funktion\' AND ziel = ?', [$id])) throw new InvalidArgumentException('Zu dieser Funktion gibt es noch Aufgaben. Bitte zuerst die Aufgaben löschen oder umhängen.');
        self::pdo()->prepare('UPDATE funktionen SET aktiv = 0 WHERE id = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM funktion_personen WHERE funktion = ?')->execute([$id]);
    }

    /** Funktionen einer Person (einzeln eingetragen oder über eine Gruppe der Basis). @param list<string> $gruppen @return list<int> */
    public static function funktionenVon(string $login, array $gruppen): array {
        $ids = [];
        foreach (self::funktionen() as $f) {
            if (in_array($login, $f['personen'], true) || ($f['gruppe'] !== '' && in_array($f['gruppe'], $gruppen, true))) $ids[] = (int)$f['id'];
        }
        return $ids;
    }

    // ---- Arbeitsplatz heute: eigene Wahl vor Wochenplan -------------------------------------------------------------

    /**
     * Arbeitsplatz „jetzt“ (im aktuellen Zeitfenster, Einteilung::aktuell; ohne Zeitfenster für den ganzen Tag).
     * @return array{platz:int,quelle:string} platz 0 = keiner; quelle: wahl | dienst (Dienstplan des Moduls Personal) | plan | ''
     */
    public static function platzVon(string $login, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        return Einteilung::platzIm($login, $tag, Einteilung::aktuell($tag));
    }

    /**
     * Was eine Person an $tag sieht: Arbeitsplatz je Zeitfenster und Funktionen (Filter für anstehend()).
     * @param list<string> $gruppen @return array{platz:int,plaetze:array<int,int>,funktionen:list<int>,uebernommen:list<int>}
     */
    public static function filterFuer(string $login, array $gruppen, ?string $tag = null): array {
        return ['platz' => self::platzVon($login, $tag)['platz'], 'plaetze' => array_map(fn($x) => $x['platz'], Einteilung::plaetzeVon($login, $tag)), 'funktionen' => self::funktionenVon($login, $gruppen),
            'uebernommen' => Uebernahme::von($login, $tag ?? date('Y-m-d'))];
    }

    /**
     * Eigene Wahl für einen Tag. $fenster 0 = ganzer Tag (ersetzt auch Wahlen einzelner Zeitfenster), sonst nur dieses Zeitfenster.
     * platz 0 nimmt die Wahl zurück (dann gilt wieder Dienstplan bzw. Wochenplan).
     */
    public static function platzWaehlen(string $login, int $platz, ?string $tag = null, int $fenster = 0): void {
        $tag ??= date('Y-m-d');
        if ($fenster !== 0 && !isset(Einteilung::fensterNachId()[$fenster])) throw new InvalidArgumentException('Dieses Zeitfenster gibt es nicht mehr.');
        if ($fenster === 0) self::pdo()->prepare('DELETE FROM wahl WHERE login = ? AND datum = ?')->execute([$login, $tag]);
        else self::pdo()->prepare('DELETE FROM wahl WHERE login = ? AND datum = ? AND fenster = ?')->execute([$login, $tag, $fenster]);
        if ($platz === 0) return;
        if (!in_array($platz, array_map('intval', array_column(self::plaetze(), 'id')), true)) throw new InvalidArgumentException('Diesen Arbeitsplatz gibt es nicht.');
        self::pdo()->prepare('INSERT INTO wahl (login, datum, fenster, platz) VALUES (?, ?, ?, ?)')->execute([$login, $tag, $fenster, $platz]);
    }

    /** @return array<string,array<int,array<int,int>>> Anmeldename → Wochentag → Zeitfenster (0 = ganzer Tag) → Arbeitsplatz */
    public static function plan(): array {
        $out = [];
        foreach (self::alle('SELECT pl.login, pl.wochentag, pl.fenster, pl.platz FROM plan pl JOIN plaetze p ON p.id = pl.platz AND p.aktiv = 1') as $z) $out[$z['login']][(int)$z['wochentag']][(int)$z['fenster']] = (int)$z['platz'];
        return $out;
    }

    /**
     * Wochenplan ganz ersetzen. Je Person und Tag: [Zeitfenster => Arbeitsplatz] (0 = ganzer Tag); ein einzelner Wert gilt für den ganzen Tag.
     * Ein Zeitfenster mit demselben Platz wie der ganze Tag wird nicht gespeichert.
     * @param array<string,array<int|string,mixed>> $plan @param list<string> $erlaubt
     */
    public static function planSpeichern(array $plan, array $erlaubt): void {
        $plaetze = array_map('intval', array_column(self::plaetze(), 'id'));
        $fenster = Einteilung::fensterNachId();
        $p = self::pdo();
        $p->beginTransaction();
        $p->exec('DELETE FROM plan');
        $st = $p->prepare('INSERT INTO plan (login, wochentag, fenster, platz) VALUES (?, ?, ?, ?)');
        foreach ($plan as $login => $tage) {
            if (!in_array((string)$login, $erlaubt, true) || !is_array($tage)) continue;
            foreach ($tage as $tag => $wert) {
                if (!isset(self::TAGE[(int)$tag])) continue;
                $je = is_array($wert) ? $wert : [0 => $wert];
                $ganz = (int)($je[0] ?? 0);
                foreach ($je as $f => $platz) {
                    $f = (int)$f;
                    if ($f !== 0 && (!isset($fenster[$f]) || !str_contains($fenster[$f]['tage'], (string)(int)$tag) || (int)$platz === $ganz)) continue;
                    if (in_array((int)$platz, $plaetze, true)) $st->execute([(string)$login, (int)$tag, $f, (int)$platz]);
                }
            }
        }
        $p->commit();
    }

    /**
     * Wer ist heute an welchem Arbeitsplatz? Wer nur in einem Teil der Zeitfenster dort ist, steht mit diesen Zeitfenstern da.
     * @param list<array{login:string,name:string}> $personen @return array<int,list<string>> Platz → Namen
     */
    public static function besetzung(array $personen, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        $fl = Einteilung::fensterNachId();
        $out = [];
        foreach ($personen as $p) {
            $je = Einteilung::plaetzeVon($p['login'], $tag);
            $fenster = array_diff_key($je, [0 => true]);
            if (!$fenster) {
                if ($je[0]['platz'] > 0) $out[$je[0]['platz']][] = $p['name'];
                continue;
            }
            $nachPlatz = [];
            foreach ($fenster as $f => $x) if ($x['platz'] > 0) $nachPlatz[$x['platz']][] = $fl[$f]['name'];
            foreach ($nachPlatz as $pl => $namen) $out[$pl][] = count($namen) === count($fenster) ? $p['name'] : $p['name'] . ' (' . implode(', ', $namen) . ')';
        }
        return $out;
    }

    // ---- Aufgaben ---------------------------------------------------------------------------------------------------

    public static function aufgabe(int $id): ?array { return self::eins('SELECT * FROM aufgaben WHERE id = ? AND aktiv = 1', [$id]); }

    /** @return list<array> alle aktiven Aufgaben in der Reihenfolge der Listen */
    public static function liste(): array { return self::alle('SELECT * FROM aufgaben WHERE aktiv = 1 ORDER BY art, ziel, pos, id'); }

    /** Aufgabe anlegen ($id 0) oder ändern. $ziel aus dem Formular: „alle“, „platz:<id>“ oder „funktion:<id>“. */
    public static function speichern(int $id, array $d, ?int $zeit = null): int {
        $titel = self::zeile($d['titel'] ?? '', 'Titel', 120);
        $hinweis = self::zeile($d['hinweis'] ?? '', 'Hinweis', 200, false);
        $ziel = (string)($d['ziel'] ?? '');
        if ($ziel === 'alle') [$art, $zid] = ['alle', 0];
        elseif (preg_match('/^(platz|funktion):([0-9]{1,9})$/D', $ziel, $m)) {
            [$art, $zid] = [$m[1], (int)$m[2]];
            $gibt = $art === 'platz' ? self::plaetze() : self::funktionen();
            if (!in_array($zid, array_map('intval', array_column($gibt, 'id')), true)) throw new InvalidArgumentException('„Gilt für“: bitte einen Arbeitsplatz oder eine Funktion wählen.');
        } else throw new InvalidArgumentException('„Gilt für“: bitte einen Arbeitsplatz oder eine Funktion wählen.');
        $intervall = (string)($d['intervall'] ?? '');
        if (!isset(self::INTERVALLE[$intervall])) throw new InvalidArgumentException('Bitte ein Intervall wählen.');
        $n = 0;
        $start = '';
        if ($intervall === 'tage') {
            $n = (int)($d['n'] ?? 0);
            if ($n < 2 || $n > 730) throw new InvalidArgumentException('„Alle … Tage“: bitte eine Zahl von 2 bis 730.');
            $start = self::datum($d['start'] ?? '', 'Beginn') ?: date('Y-m-d', $zeit ?? time());
        }
        if ($intervall === 'einmal') {
            $start = self::datum($d['faellig'] ?? '', 'Fällig am') ?: date('Y-m-d', $zeit ?? time());
            if ($id === 0 && $start < date('Y-m-d', $zeit ?? time())) throw new InvalidArgumentException('„Fällig am“ liegt in der Vergangenheit.');
        }
        $tage = '';
        foreach (array_keys(self::TAGE) as $t) if (in_array((string)$t, array_map('strval', is_array($d['wochentage'] ?? null) ? $d['wochentage'] : []), true)) $tage .= $t;
        if ($intervall === 'tag' && $tage === '') throw new InvalidArgumentException('Tägliche Aufgabe: bitte mindestens einen Wochentag wählen.');
        if ($intervall !== 'tag') $tage = '12345';
        // Fälligkeit im Zeitraum (f_monat/f_tag, 0 = letzter Monat bzw. letzter Tag) und Vorlauf (Tage vorher sichtbar, 0 = ab Beginn des Zeitraums)
        [$fMonat, $fTag] = [0, 0];
        if ($intervall === 'woche') $fTag = max(0, min(7, (int)($d['f_wochentag'] ?? 0)));
        if (in_array($intervall, ['monat', 'quartal', 'halbjahr', 'jahr'], true)) $fTag = max(0, min(31, (int)($d['f_tag'] ?? 0)));
        if (isset(self::MONATE_IM[$intervall])) $fMonat = max(0, min(self::MONATE_IM[$intervall], (int)($d['f_monat_' . $intervall] ?? $d['f_monat'] ?? 0)));
        $vorlauf = 0;
        if ($intervall !== 'tag') {
            $roh = trim((string)($d['vorlauf'] ?? ''));
            if ($roh !== '' && !preg_match('/^[0-9]{1,4}$/D', $roh)) throw new InvalidArgumentException('„Anzeigen ab“: bitte eine Zahl von Tagen.');
            $vorlauf = (int)$roh;
            $max = $intervall === 'tage' ? $n - 1 : self::VORLAUF_MAX[$intervall];
            if ($vorlauf > $max) throw new InvalidArgumentException('„Anzeigen ab“: bei „' . self::INTERVALLE[$intervall] . '“ höchstens ' . $max . ' Tage vor der Fälligkeit.');
        }
        $qm = self::qmDokument($d['qm_dok'] ?? '');
        // Pflicht (zählt für „offen“ und „versäumt“) oder optional; ohne Angabe Pflicht.
        $pflicht = ($d['pflicht'] ?? '1') === '0' ? 0 : 1;
        // Messwert-Aufgabe: beim Abhaken wird eine Zahl eingetragen; liegt sie außerhalb des Sollbereichs, ist eine Notiz Pflicht.
        $mess = !empty($d['mess']) ? 1 : 0;
        $einheit = $mess ? self::zeile($d['einheit'] ?? '', 'Einheit', 12, false) : '';
        $min = $mess ? self::zahl($d['soll_min'] ?? '', 'Sollbereich von') : null;
        $max = $mess ? self::zahl($d['soll_max'] ?? '', 'Sollbereich bis') : null;
        if ($min !== null && $max !== null && $min > $max) throw new InvalidArgumentException('Sollbereich: „von“ ist größer als „bis“.');
        $p = self::pdo();
        if ($id > 0) {
            $alt = self::aufgabe($id) ?? throw new InvalidArgumentException('Diese Aufgabe gibt es nicht mehr.');
            $p->prepare('UPDATE aufgaben SET titel = ?, hinweis = ?, art = ?, ziel = ?, intervall = ?, n = ?, start = ?, wochentage = ?, qm_dok = ?, mess = ?, einheit = ?, soll_min = ?, soll_max = ?, f_monat = ?, f_tag = ?, vorlauf = ?, pflicht = ? WHERE id = ?')
                ->execute([$titel, $hinweis, $art, $zid, $intervall, $n, $start, $tage, $qm, $mess, $einheit, $min, $max, $fMonat, $fTag, $vorlauf, $pflicht, $id]);
            Einteilung::nachAufgabe($id, $alt['art'] === 'platz' ? (int)$alt['ziel'] : -1);
            return $id;
        }
        if ((int)$p->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1')->fetchColumn() >= 500) throw new InvalidArgumentException('Höchstens 500 Aufgaben.');
        $p->prepare('INSERT INTO aufgaben (titel, hinweis, art, ziel, intervall, n, start, wochentage, qm_dok, mess, einheit, soll_min, soll_max, f_monat, f_tag, vorlauf, pflicht, pos, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(pos), 0) + 1 FROM aufgaben), ?)')
            ->execute([$titel, $hinweis, $art, $zid, $intervall, $n, $start, $tage, $qm, $mess, $einheit, $min, $max, $fMonat, $fTag, $vorlauf, $pflicht, $zeit ?? time()]);
        return (int)$p->lastInsertId();
    }

    /** Erledigte einmalige Aufgaben nach EINMAL_TAGE aus den Listen nehmen (der Verlauf bleibt). */
    public static function einmaligeAufraeumen(?int $zeit = null): void {
        // Läuft bei jeder Liste (auch bei der Abfrage der Hinweise jede Minute): über die Aufgaben suchen, nicht über alles je Erledigte, und nur schreiben, wenn etwas zu tun ist.
        $st = self::pdo()->prepare("SELECT a.id FROM aufgaben a CROSS JOIN erledigt e ON e.aufgabe = a.id AND e.periode = 'einmal' WHERE a.aktiv = 1 AND a.intervall = 'einmal' AND e.zeit < CAST(? AS INTEGER)");
        $st->execute([($zeit ?? time()) - self::EINMAL_TAGE * 86400]);
        $weg = $st->fetchAll(\PDO::FETCH_COLUMN);
        if ($weg) self::pdo()->exec("UPDATE aufgaben SET aktiv = 0 WHERE aktiv = 1 AND intervall = 'einmal' AND id IN (" . implode(',', array_map('intval', $weg)) . ')');
    }

    /** @return array<int,int> Zeitpunkt des Abhakens je erledigter einmaliger Aufgabe (für die Listen) */
    public static function einmaligeErledigt(): array {
        return array_map('intval', array_column(self::alle("SELECT aufgabe, zeit FROM erledigt WHERE periode = 'einmal'"), 'zeit', 'aufgabe'));
    }

    /** Pflicht oder optional umschalten (Wochenraster). */
    public static function pflichtUmschalten(int $id): bool {
        $a = self::aufgabe($id) ?? throw new InvalidArgumentException('Diese Aufgabe gibt es nicht mehr.');
        $neu = (int)$a['pflicht'] === 1 ? 0 : 1;
        self::pdo()->prepare('UPDATE aufgaben SET pflicht = ? WHERE id = ?')->execute([$neu, $id]);
        return $neu === 1;
    }

    /** Aufgabe aus den Listen nehmen; der Verlauf bleibt erhalten. */
    public static function loeschen(int $id): void { self::pdo()->prepare('UPDATE aufgaben SET aktiv = 0 WHERE id = ?')->execute([$id]); self::pdo()->prepare('DELETE FROM einteilung WHERE aufgabe = ?')->execute([$id]); }

    /**
     * Zeitraum, in dem die Aufgabe am Tag $tag einmal zu erledigen ist: schluessel (eindeutig je Zeitraum), von, bis – oder null,
     * wenn an diesem Tag nichts ansteht (täglich nur an den gewählten Wochentagen, „alle n Tage“ erst ab Beginn).
     * @return array{schluessel:string,von:string,bis:string}|null
     */
    public static function zeitraum(array $a, ?string $tag = null): ?array {
        $d = new \DateTimeImmutable($tag ?? date('Y-m-d'));
        $j = (int)$d->format('Y');
        $m = (int)$d->format('n');
        $f = static fn(\DateTimeImmutable $x): string => $x->format('Y-m-d');
        switch ($a['intervall']) {
            case 'tag':
                return str_contains((string)$a['wochentage'], $d->format('N')) ? ['schluessel' => $f($d), 'von' => $f($d), 'bis' => $f($d)] : null;
            case 'woche':
                $mo = $d->modify('monday this week');
                return ['schluessel' => $d->format('o-\WW'), 'von' => $f($mo), 'bis' => $f($mo->modify('+6 days'))];
            case 'monat':
                return ['schluessel' => $d->format('Y-m'), 'von' => $d->format('Y-m-01'), 'bis' => $d->format('Y-m-t')];
            case 'quartal':
            case 'halbjahr':
                $laenge = $a['intervall'] === 'quartal' ? 3 : 6;
                $nr = intdiv($m - 1, $laenge);
                $von = new \DateTimeImmutable(sprintf('%04d-%02d-01', $j, $nr * $laenge + 1));
                return ['schluessel' => $j . ($laenge === 3 ? '-Q' : '-H') . ($nr + 1), 'von' => $f($von), 'bis' => $von->modify('+' . $laenge . ' months -1 day')->format('Y-m-d')];
            case 'jahr':
                return ['schluessel' => (string)$j, 'von' => "$j-01-01", 'bis' => "$j-12-31"];
            case 'tage':
                $n = max(2, (int)$a['n']);
                $start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$a['start']);
                if (!$start || $d < $start) return null;
                $nr = intdiv((int)$start->diff($d)->days, $n);
                $von = $start->modify('+' . ($nr * $n) . ' days');
                // Schlüssel = erster Tag des Durchgangs (nicht die laufende Nummer): Wird der Beginn oder der Abstand geändert,
                // gelten Haken früherer Durchgänge nicht für die neuen; sie bleiben im Verlauf.
                return ['schluessel' => 'T' . $f($von), 'von' => $f($von), 'bis' => $f($von->modify('+' . ($n - 1) . ' days'))];
            case 'einmal':
                // Ein einziger Zeitraum vom Anlegen bis zum Fälligkeitstag; danach bleibt die Aufgabe als überfällig stehen, bis jemand abhakt.
                $von = date('Y-m-d', (int)$a['erstellt']);
                return $f($d) >= $von ? ['schluessel' => 'einmal', 'von' => $von, 'bis' => max($von, (string)$a['start'])] : null;
        }
        return null;
    }

    /** Fälligkeitstag der Aufgabe im (natürlichen) Zeitraum $z; ohne Wahl wie bisher der letzte Tag. */
    public static function faelligIn(array $a, array $z): string {
        $von = new \DateTimeImmutable($z['von']);
        $fm = (int)($a['f_monat'] ?? 0);
        $ft = (int)($a['f_tag'] ?? 0);
        switch ($a['intervall']) {
            case 'woche':
                return $ft >= 1 && $ft <= 7 ? $von->modify('+' . ($ft - 1) . ' days')->format('Y-m-d') : $z['bis'];
            case 'monat':
            case 'quartal':
            case 'halbjahr':
            case 'jahr':
                $len = self::MONATE_IM[$a['intervall']] ?? 1;
                $monat = $von->modify('+' . (($fm >= 1 && $fm <= $len ? $fm : $len) - 1) . ' months');
                $letzter = (int)$monat->format('t');
                return $monat->format('Y-m-') . sprintf('%02d', $ft >= 1 ? min($ft, $letzter) : $letzter);
        }
        return $z['bis'];
    }

    /**
     * Der Durchgang der Aufgabe, der am Tag $tag ansteht: schluessel (wie zeitraum), von = sichtbar ab, bis = fällig am,
     * ende = letzter Tag, bevor der nächste Durchgang erscheint (bis dahin bleibt ein offener Durchgang als überfällig stehen) – oder null.
     * Mit Vorlauf erscheint ein Durchgang erst so viele Tage vor der Fälligkeit, auch schon im vorigen Zeitraum (z. B. Ende Dezember für den 1. Januar).
     * An einem Schließtag Fälliges steht mit bis = nächster Praxistag da; plan = Fälligkeit ohne Schließtage.
     * @return array{schluessel:string,von:string,bis:string,ende:string,plan?:string}|null
     */
    public static function durchgang(array $a, ?string $tag = null): ?array {
        $tag ??= date('Y-m-d');
        $z = self::rechnen($a, $tag);
        if (!Praxistage::bekannt()) return $z;
        // Praxis zu: Tägliches entfällt. Alles andere, das an einem Schließtag fällig wäre, ist am nächsten Praxistag fällig (Wunsch des Nutzers 23.12.2026).
        if ($a['intervall'] === 'tag') return Praxistage::zu($tag) ? null : $z;
        if ($z) {
            $z['plan'] = $z['bis'];
            $z['bis'] = Praxistage::naechster($z['bis']);
            $z['ende'] = max($z['ende'], $z['bis']);
        }
        // Am ersten Praxistag nach einer Schließung: Ein Durchgang, der während der Schließung fällig wurde und dessen Nachfolger schon begonnen hat, ist heute
        // noch dran – außer der neue ist selbst heute fällig (dann genügt einmal) oder er war schon vorher erledigt. Heute abgehakt bleibt er bis morgen stehen.
        $davor = $z && $z['bis'] === $tag ? [] : Praxistage::davor($tag);
        foreach ($davor as $d) {
            $k = self::rechnen($a, $d);
            if (!$k || ($z && $k['schluessel'] === $z['schluessel']) || $k['bis'] < end($davor) || $k['bis'] >= $tag) continue;
            $e = self::eins('SELECT zeit FROM erledigt WHERE aufgabe = ? AND periode = ?', [(int)($a['id'] ?? 0), $k['schluessel']]);
            return $e && date('Y-m-d', (int)$e['zeit']) !== $tag ? $z : ['bis' => $tag, 'ende' => $tag, 'nachgeholt' => true] + $k;
        }
        return $z;
    }

    /** Der Durchgang ohne Rücksicht auf Schließtage der Praxis (Beschreibung bei durchgang). */
    private static function rechnen(array $a, string $tag): ?array {
        $v = (int)($a['vorlauf'] ?? 0);
        $tagDavor = static fn(string $d, int $n): string => (new \DateTimeImmutable($d))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
        if ($a['intervall'] === 'tag') {
            $z = self::zeitraum($a, $tag);
            return $z ? $z + ['ende' => $z['bis']] : null;
        }
        if ($a['intervall'] === 'einmal') {
            $angelegt = date('Y-m-d', (int)$a['erstellt']);
            $faellig = max($angelegt, (string)$a['start']);
            $von = $v > 0 ? max($angelegt, $tagDavor($faellig, -$v)) : $angelegt;
            return $tag >= $von ? ['schluessel' => 'einmal', 'von' => $von, 'bis' => $faellig, 'ende' => '9999-12-31'] : null;
        }
        $kandidat = static function (string $d) use ($a, $v, $tagDavor): ?array {
            $z = self::zeitraum($a, $d);
            if (!$z) return null;
            $f = self::faelligIn($a, $z);
            return ['schluessel' => $z['schluessel'], 'von' => $v > 0 ? $tagDavor($f, -$v) : $z['von'], 'bis' => $f, 'naechster' => $tagDavor($z['bis'], 1)];
        };
        $jetzt = $kandidat($tag);
        if (!$jetzt) {
            // „alle n Tage“ vor dem Beginn: höchstens der erste Durchgang mit Vorlauf
            $erster = $a['intervall'] === 'tage' && (string)$a['start'] !== '' ? $kandidat((string)$a['start']) : null;
            if (!$erster || $erster['von'] > $tag) return null;
            $jetzt = $erster;
        }
        $z = self::zeitraum($a, $tag);
        $davor = $z && $z['von'] > '0001-01-01' ? $kandidat($tagDavor($z['von'], -1)) : null;
        $danach = $kandidat($jetzt['naechster']);
        $wahl = null;
        foreach ([$danach, $jetzt, $davor] as $k) if ($k && $k['von'] <= $tag) { $wahl = $k; break; }
        // Durchgänge, die schon vor dem Anlegen der Aufgabe fällig waren, gibt es nicht
        if (!$wahl || $wahl['bis'] < date('Y-m-d', (int)($a['erstellt'] ?? 0))) return null;
        $folgend = $kandidat($wahl['naechster']);
        return ['schluessel' => $wahl['schluessel'], 'von' => $wahl['von'], 'bis' => $wahl['bis'], 'ende' => $folgend ? $tagDavor($folgend['von'], -1) : $wahl['bis']];
    }

    /** Der Durchgang nach $schluessel (ab Tag $tag gesucht, ohne Schließtage gerechnet). */
    private static function nachfolger(array $a, string $schluessel, string $tag): ?array {
        $z = self::rechnen($a, $tag);
        if ($z && $z['schluessel'] === $schluessel) $z = self::rechnen($a, (new \DateTimeImmutable($z['ende']))->modify('+1 day')->format('Y-m-d'));
        return $z;
    }

    /** Fälligkeit und Vorlauf in Worten (Listen), leer ohne eigene Wahl. */
    public static function faelligText(array $a): string {
        $fm = (int)($a['f_monat'] ?? 0);
        $ft = (int)($a['f_tag'] ?? 0);
        $teile = [];
        $tagText = $ft >= 1 ? $ft . '.' : 'letzter Tag';
        switch ($a['intervall']) {
            case 'woche': if ($ft >= 1) $teile[] = 'fällig ' . ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'][$ft]; break;
            case 'monat': if ($ft >= 1) $teile[] = 'fällig am ' . $ft . '.'; break;
            case 'quartal':
            case 'halbjahr':
                if ($fm >= 1 || $ft >= 1) $teile[] = 'fällig ' . $tagText . ' im ' . ($fm >= 1 ? $fm . '. Monat' : 'letzten Monat') . ' des ' . ($a['intervall'] === 'quartal' ? 'Quartals' : 'Halbjahres');
                break;
            case 'jahr': if ($fm >= 1 || $ft >= 1) $teile[] = 'fällig ' . ($ft >= 1 ? 'am ' . $ft . '. ' : 'Ende ') . self::MONATSNAMEN[$fm >= 1 ? $fm : 12]; break;
        }
        $v = (int)($a['vorlauf'] ?? 0);
        if ($v > 0 && $a['intervall'] !== 'tag') $teile[] = 'sichtbar ' . ($v % 7 === 0 ? ($v === 7 ? '1 Woche' : intdiv($v, 7) . ' Wochen') : $v . ($v === 1 ? ' Tag' : ' Tage')) . ' vorher';
        return implode(', ', $teile);
    }

    public static function intervallText(array $a): string {
        if ($a['intervall'] === 'tage') return 'alle ' . (int)$a['n'] . ' Tage';
        if ($a['intervall'] === 'einmal') return 'einmalig';
        if ($a['intervall'] === 'tag' && $a['wochentage'] !== '12345' && $a['wochentage'] !== '1234567') {
            return implode(', ', array_map(fn($t) => self::TAGE[(int)$t], str_split((string)$a['wochentage'])));
        }
        return self::INTERVALLE[$a['intervall']] ?? '';
    }

    /**
     * Aufgaben, die am Tag $tag anstehen, mit Zeitraum und Abhak-Stand. $filter: null = alle (Team-Tafel), sonst
     * ['platz' => int, 'funktionen' => list<int>] = was eine Person sieht (ihr Arbeitsplatz heute, ihre Funktionen, „alle“).
     * Einmalige Aufgaben stehen bis zum Abhaken da (nach dem Fälligkeitstag mit ueberfaellig = true) und am Tag des Abhakens noch mit Haken.
     * @return list<array> Aufgabe + zeitraum, erledigt (Eintrag oder null), gruppe (heute|woche|spaeter), rest (Tage bis Ende), ueberfaellig
     */
    public static function anstehend(?array $filter = null, ?string $tag = null): array {
        $tag ??= date('Y-m-d');
        self::einmaligeAufraeumen((int)strtotime($tag . ' 00:00:00'));
        if (Praxistage::zu($tag)) return [];                // Praxis zu: keine Aufgaben
        // Im Wochenraster auf Schließtage gleich davor Eingeteiltes (außer Täglichem) steht am ersten Praxistag danach da
        $davor = array_unique(array_map(static fn(string $d): int => (int)date('N', (int)strtotime($d)), Praxistage::davor($tag)));
        $wt = (int)date('N', (int)strtotime($tag));
        $zeilen = Einteilung::zeilen();
        $heuteFenster = array_column(Einteilung::fensterAm($wt), null, 'id');
        // Arbeitsplatz der Person je Zeitfenster (0 = ganzer Tag); ältere Aufrufer geben nur „platz“.
        $je = $filter === null ? [] : ($filter['plaetze'] ?? [0 => (int)($filter['platz'] ?? 0)]);
        $out = [];
        $st = self::pdo()->prepare('SELECT login, name, kuerzel, zeit, wert, abweichung, notiz FROM erledigt WHERE aufgabe = ? AND periode = ?');
        foreach (self::liste() as $a) {
            // Für heute von einer abwesenden Person übernommen (Uebernahme): steht unabhängig von Arbeitsplatz und Funktion da.
            $uebernommen = $filter !== null && in_array((int)$a['id'], $filter['uebernommen'] ?? [], true);
            if ($filter !== null && !$uebernommen && !($a['art'] === 'alle' || $a['art'] === 'platz' || ($a['art'] === 'funktion' && in_array((int)$a['ziel'], $filter['funktionen'], true)))) continue;
            // Wochenraster: eingeteilt nur an den Tagen der Zeilen; Zeitfenster, die es heute nicht gibt, gelten als ganztags.
            $reihe = $zeilen[(int)$a['id']] ?? null;
            $zeile = $reihe[$wt] ?? null;
            $fenster = $zeile ? (isset($heuteFenster[$zeile['fenster']]) ? $zeile['fenster'] : 0) : null;
            if ($filter !== null && !$uebernommen && $a['art'] === 'platz') {
                $pl = (int)$a['ziel'];
                $da = $fenster ? ($je[$fenster] ?? $je[0] ?? 0) === $pl : in_array($pl, $je, true);
                if (!$da || $pl === 0) continue;
            }
            $z = self::durchgang($a, $tag);
            if (!$z) continue;
            $st->execute([$a['id'], $z['schluessel']]);
            $a['uebernommen'] = $uebernommen;
            $a['zeitraum'] = $z;
            $a['erledigt'] = $st->fetch() ?: null;
            if ($a['intervall'] === 'einmal' && $a['erledigt'] && date('Y-m-d', (int)$a['erledigt']['zeit']) < $tag) continue;
            $a['ueberfaellig'] = !$a['erledigt'] && $z['bis'] < $tag;
            $verlegt = !empty($z['nachgeholt']) || ($a['intervall'] !== 'tag' && $reihe !== null && array_intersect($davor, array_keys($reihe)) && (!$a['erledigt'] || date('Y-m-d', (int)$a['erledigt']['zeit']) === $tag));
            if ($reihe !== null && $zeile === null && !$a['ueberfaellig'] && !$verlegt) continue;
            $a['fenster'] = $fenster;
            $a['epos'] = $zeile ? $zeile['pos'] : PHP_INT_MAX;
            $a['pflicht'] = (int)$a['pflicht'];
            // Gruppe nach der Fälligkeit: heute (oder überfällig), diese Woche, später; tägliche immer heute. „Einmal in der Woche“ bleibt „diese Woche“,
            // auch wenn wegen des Wochenendes noch der Montag gilt.
            $a['gruppe'] = $a['intervall'] === 'tag' || $z['bis'] <= $tag ? 'heute' : (($z['plan'] ?? $z['bis']) <= (new \DateTimeImmutable($tag))->modify('sunday this week')->format('Y-m-d') ? 'woche' : 'spaeter');
            $a['rest'] = $z['bis'] < $tag ? 0 : (int)(new \DateTimeImmutable($tag))->diff(new \DateTimeImmutable($z['bis']))->days;
            $out[] = $a;
        }
        return $out;
    }

    /** Abhaken für den laufenden Zeitraum (einmal je Zeitraum; wer zuerst abhakt, steht drin). */
    /**
     * $wert: Messwert aus dem Formular (Pflicht bei Messwert-Aufgaben), $notiz: freiwillig – außer der Wert liegt außerhalb des Sollbereichs.
     * @return array{neu:bool,abweichung:bool,aufgabe:array,wert:?float,notiz:string} neu = dieser Aufruf hat abgehakt (nicht schon jemand vorher)
     */
    public static function abhaken(int $id, array $wer, ?int $zeit = null, mixed $wert = null, mixed $notiz = ''): array {
        $zeit ??= time();
        if (Praxistage::zu(date('Y-m-d', $zeit))) throw new InvalidArgumentException('Die Praxis ist heute zu, es gibt keine Aufgaben.');
        $a = self::aufgabe($id);
        $z = $a ? self::durchgang($a, date('Y-m-d', $zeit)) : null;
        if (!$z) throw new InvalidArgumentException('Diese Aufgabe steht heute nicht an.');
        $notiz = self::zeile($notiz, 'Notiz', 300, false);
        $zahl = null;
        $ab = false;
        if ((int)$a['mess'] === 1) {
            $zahl = self::zahl($wert, 'Messwert');
            if ($zahl === null) throw new InvalidArgumentException('Bitte den Messwert eintragen.');
            $ab = ($a['soll_min'] !== null && $zahl < (float)$a['soll_min']) || ($a['soll_max'] !== null && $zahl > (float)$a['soll_max']);
            if ($ab && $notiz === '') throw new InvalidArgumentException('Der Wert liegt außerhalb des Sollbereichs (' . self::sollText($a) . '). Bitte in der Notiz festhalten, was unternommen wurde.');
        }
        $st = self::pdo()->prepare('INSERT OR IGNORE INTO erledigt (aufgabe, periode, login, name, kuerzel, zeit, wert, abweichung, notiz) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([$id, $z['schluessel'], $wer['login'], $wer['name'], self::kuerzel($wer['name']), $zeit, $zahl, $ab ? 1 : 0, $notiz]);
        return ['neu' => $st->rowCount() === 1, 'abweichung' => $ab, 'aufgabe' => $a, 'wert' => $zahl, 'notiz' => $notiz];
    }

    /** Notiz am Haken des laufenden Zeitraums nachtragen oder ändern: nur am eigenen, mit $alle (Recht „listen“) auch an fremden. */
    public static function notizSetzen(int $id, array $wer, bool $alle, mixed $notiz, ?int $zeit = null): void {
        $a = self::aufgabe($id);
        $z = $a ? self::durchgang($a, date('Y-m-d', $zeit ?? time())) : null;
        $e = $z ? self::eins('SELECT login, abweichung FROM erledigt WHERE aufgabe = ? AND periode = ?', [$id, $z['schluessel']]) : null;
        if (!$e) throw new InvalidArgumentException('Diese Aufgabe ist noch nicht abgehakt.');
        if (!$alle && $e['login'] !== $wer['login']) throw new InvalidArgumentException('Die Notiz kann nur ändern, wer abgehakt hat, oder die Praxisleitung.');
        $notiz = self::zeile($notiz, 'Notiz', 300, false);
        if ((int)$e['abweichung'] === 1 && $notiz === '') throw new InvalidArgumentException('Bei einem Wert außerhalb des Sollbereichs muss die Notiz bleiben.');
        self::pdo()->prepare('UPDATE erledigt SET notiz = ? WHERE aufgabe = ? AND periode = ?')->execute([$notiz, $id, $z['schluessel']]);
    }

    // ---- Einstellungen des Moduls -----------------------------------------------------------------------------------

    public static function einstellung(string $name, string $vorgabe = ''): string {
        $z = self::eins('SELECT wert FROM einstellungen WHERE name = ?', [$name]);
        return $z ? (string)$z['wert'] : $vorgabe;
    }

    /** E-Mail-Adressen (höchstens fünf, mit Komma getrennt), die bei einem Messwert außerhalb des Sollbereichs benachrichtigt werden. @return list<string> */
    public static function meldeAdressen(): array { return array_values(array_filter(explode(',', self::einstellung('abweichung_mail')))); }

    public static function meldeAdressenSpeichern(mixed $text): void {
        $liste = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', is_string($text) ? $text : '') ?: []))));
        if (count($liste) > 5) throw new InvalidArgumentException('Höchstens fünf E-Mail-Adressen.');
        foreach ($liste as $m) if (!filter_var($m, FILTER_VALIDATE_EMAIL) || strlen($m) > 120) throw new InvalidArgumentException('Keine gültige E-Mail-Adresse: ' . mb_substr($m, 0, 60));
        self::pdo()->prepare('INSERT INTO einstellungen (name, wert) VALUES (\'abweichung_mail\', ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert')->execute([implode(',', $liste)]);
    }

    /** Betreff und Text der E-Mail bei einer Abweichung. Keine Patientendaten; die Notiz schreibt die Mitarbeiterin selbst. @return array{0:string,1:string} */
    public static function abweichungMail(array $ergebnis, string $ziel, array $wer, string $praxis, ?int $zeit = null): array {
        $a = $ergebnis['aufgabe'];
        $e = (string)$a['einheit'] !== '' ? ' ' . $a['einheit'] : '';
        return ['Messwert außerhalb des Sollbereichs: ' . mb_substr((string)$a['titel'], 0, 80),
            ($praxis !== '' ? $praxis . "\n\n" : '') . 'Aufgabe: ' . $a['titel'] . ' (' . $ziel . ")\nMesswert: " . self::zahlText((float)$ergebnis['wert']) . $e . "\nSollbereich: " . self::sollText($a)
            . "\nNotiz: " . $ergebnis['notiz'] . "\nEingetragen von " . $wer['name'] . ' am ' . date('d.m.Y \u\m H:i', $zeit ?? time()) . " Uhr.\n\nDiese Nachricht kommt aus Praxisherz (Aufgaben → Einstellungen → Benachrichtigung)."];
    }

    /** @return list<array> Messwerte mit Abweichung seit Tagesbeginn (für Überblick und „Team heute“) */
    public static function abweichungenHeute(?int $zeit = null): array {
        return self::alle('SELECT e.zeit, e.name, e.wert, e.notiz, a.titel, a.einheit, a.soll_min, a.soll_max, a.art, a.ziel FROM erledigt e JOIN aufgaben a ON a.id = e.aufgabe
            WHERE e.abweichung = 1 AND e.zeit >= ? ORDER BY e.zeit DESC', [(int)strtotime(date('Y-m-d', $zeit ?? time()) . ' 00:00:00')]);
    }

    /** Letzte Messwerte je Messwert-Aufgabe (neueste zuletzt), für den Verlauf. @return list<array{aufgabe:array,werte:list<array>}> */
    public static function messreihen(int $anzahl = 7): array {
        $out = [];
        foreach (array_filter(self::liste(), fn($a) => (int)$a['mess'] === 1) as $a) {
            $w = self::alle('SELECT wert, abweichung, zeit FROM erledigt WHERE aufgabe = ? AND wert IS NOT NULL ORDER BY zeit DESC LIMIT ' . max(1, min(30, $anzahl)), [$a['id']]);
            $out[] = ['aufgabe' => $a, 'werte' => array_reverse($w)];
        }
        return $out;
    }

    /** Haken im laufenden Zeitraum zurücknehmen: nur den eigenen, mit $alle (Recht „listen“) auch fremde. */
    public static function zuruecknehmen(int $id, array $wer, bool $alle, ?int $zeit = null): void {
        $a = self::aufgabe($id);
        $z = $a ? self::durchgang($a, date('Y-m-d', $zeit ?? time())) : null;
        if (!$z) throw new InvalidArgumentException('Diese Aufgabe steht heute nicht an.');
        $e = self::eins('SELECT login FROM erledigt WHERE aufgabe = ? AND periode = ?', [$id, $z['schluessel']]);
        if ($e && !$alle && $e['login'] !== $wer['login']) throw new InvalidArgumentException('Diesen Haken hat jemand anderes gesetzt; zurücknehmen kann ihn nur diese Person oder die Praxisleitung.');
        self::pdo()->prepare('DELETE FROM erledigt WHERE aufgabe = ? AND periode = ?')->execute([$id, $z['schluessel']]);
    }

    /** @return array{offen:int,gesamt:int} Zählung für „Heute“ und „Diese Woche“ einer Person */
    public static function stand(array $anstehend): array {
        // optionale Aufgaben zählen nicht mit
        $nah = array_filter($anstehend, fn($a) => (int)($a['pflicht'] ?? 1) === 1 && ($a['gruppe'] !== 'spaeter' || $a['rest'] <= 7));
        return ['offen' => count(array_filter($nah, fn($a) => !$a['erledigt'])), 'gesamt' => count($nah)];
    }

    /**
     * Versäumtes der letzten $tage Tage: Zeiträume, die abgelaufen sind (Ende vor heute), ohne dass jemand abgehakt hat. Gezählt wird
     * nur, was nach dem Anlegen der Aufgabe begann. Dazu je „Gilt für“ die Quote (fällig, erledigt) im selben Fenster.
     * @return array{liste:list<array>,quoten:array<string,array{art:string,ziel:int,faellig:int,erledigt:int}>}
     */
    public static function versaeumt(int $tage = 7, ?string $heute = null): array {
        $heute ??= date('Y-m-d');
        $tage = max(1, min(366, $tage));
        $st = self::pdo()->prepare('SELECT 1 FROM erledigt WHERE aufgabe = ? AND periode = ?');
        $liste = [];
        $quoten = [];
        foreach (self::liste() as $a) {
            if ((int)$a['pflicht'] === 0) continue;   // optionale Aufgaben gelten nie als versäumt
            $ab = date('Y-m-d', (int)$a['erstellt']);
            $gesehen = [];
            for ($i = $tage; $i >= 1; $i--) {
                $z = self::durchgang($a, date('Y-m-d', (int)strtotime($heute . ' -' . $i . ' days')));
                // versäumt erst, wenn der nächste Durchgang erschienen ist (einmalige: nach dem Fälligkeitstag)
                if (!$z || isset($gesehen[$z['schluessel']]) || ($a['intervall'] === 'einmal' ? $z['bis'] : $z['ende']) >= $heute || $z['von'] < $ab) continue;
                if ($a['intervall'] === 'einmal' && $z['bis'] < date('Y-m-d', (int)strtotime($heute . ' -' . $tage . ' days'))) continue;
                $gesehen[$z['schluessel']] = true;
                $st->execute([$a['id'], $z['schluessel']]);
                $fertig = (bool)$st->fetchColumn();
                // Lange Schließung: Mehrere Durchgänge waren am selben Praxistag fällig, einer genügte (der neueste)
                if (!$fertig && Praxistage::bekannt() && $a['intervall'] !== 'einmal' && $a['intervall'] !== 'tag'
                    && ($f = self::nachfolger($a, $z['schluessel'], date('Y-m-d', (int)strtotime($heute . ' -' . $i . ' days')))) && Praxistage::naechster($f['bis']) === $z['bis']) continue;
                $k = $a['art'] . ':' . (int)$a['ziel'];
                $quoten[$k] ??= ['art' => (string)$a['art'], 'ziel' => (int)$a['ziel'], 'faellig' => 0, 'erledigt' => 0];
                $quoten[$k]['faellig']++;
                if ($fertig) $quoten[$k]['erledigt']++;
                else $liste[] = $a + ['zeitraum' => $z];
            }
        }
        usort($liste, fn($x, $y) => [$y['zeitraum']['bis'], $x['titel']] <=> [$x['zeitraum']['bis'], $y['titel']]);
        return ['liste' => $liste, 'quoten' => $quoten];
    }

    /** @return list<array> letzte Abhak-Einträge (auch gelöschter Aufgaben) */
    public static function verlauf(int $tage = 30, int $max = 500): array {
        return self::alle('SELECT e.zeit, e.name, e.kuerzel, e.periode, e.wert, e.abweichung, e.notiz, a.titel, a.art, a.ziel, a.intervall, a.n, a.wochentage, a.aktiv, a.einheit FROM erledigt e JOIN aufgaben a ON a.id = e.aufgabe
            WHERE e.zeit >= ? ORDER BY e.zeit DESC LIMIT ' . max(1, min(2000, $max)), [time() - max(1, min(1100, $tage)) * 86400]);
    }

    /** Einrichtungs-Überblick der Basis (alles optional). */
    public static function ueberblick(): array {
        $n = (int)self::pdo()->query('SELECT COUNT(*) FROM aufgaben WHERE aktiv = 1')->fetchColumn();
        $g = (int)self::pdo()->query('SELECT COUNT(*) FROM geraete WHERE aktiv = 1')->fetchColumn();
        $ue = count(array_filter(Geraete::liste(), fn($x) => $x['stufe'] === 'err'));
        return [
            ['title' => 'Erste Aufgabenliste angelegt', 'optional' => true, 'state' => $n > 0 ? 'done' : 'open',
             'hint' => $n > 0 ? $n . ' Aufgaben in den Listen.' : 'Unter „Einstellungen“ Aufgaben für Arbeitsplätze und Funktionen anlegen.', 'link' => '/tasks/listen'],
            ['title' => 'Geräte im Gerätebuch', 'optional' => true, 'state' => $g > 0 ? 'done' : 'open',
             'hint' => $g > 0 ? $g . ' Geräte eingetragen.' : 'Geräte mit Wartungsintervall und Ansprechpartner eintragen.', 'link' => '/tasks/geraete'],
            ['title' => 'Wartungen', 'optional' => true, 'state' => $ue > 0 ? 'open' : 'done',
             'hint' => $ue > 0 ? $ue . ' Geräte mit überfälliger Wartung.' : 'Keine Wartung überfällig.', 'link' => '/tasks/geraete'],
        ];
    }
}
