<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Zeiterfassung: Kommen, Gehen und Pausen stempeln, Tagesrechnung mit Pflichtpause, Warnungen nach dem Arbeitszeitgesetz,
 * Korrekturen nur mit Grund. Der Augenblick des Stempelns bleibt immer erhalten (kommt_roh/geht_roh), jede Änderung steht
 * mit Fassung vorher und nachher in zeit_aenderungen.
 *
 * Regeln (Wahl des Nutzers 02.12.2026): Pausen werden gestempelt; fehlt die Pflichtpause, wird sie ergänzt und markiert.
 * Umkleidezeit pauschal je Kommen und Gehen (Einstellung). Zeiten auf volle Minuten.
 */
final class Zeiten {
    /** Nur für Tests: fester Augenblick. */
    public static ?int $jetzt = null;
    public const VORGABEN = ['zeit_an' => '1', 'zeit_fragen_an' => '1', 'zeit_fragen_ab' => '1', 'zeit_um_kommt' => '0', 'zeit_um_geht' => '0', 'zeit_selbst' => '1', 'zeit_zweite' => '1', 'zeit_frei' => 'woche', 'zeit_modell' => '0',
        'zeit_karte_kommt' => '0', 'zeit_karte_weiter' => '1', 'zeit_pause_auto' => '1', 'zeit_aufbewahren' => '0'];
    /** Aufbewahrung der Arbeitszeiten: frühestens nach so vielen Jahren löschen (§ 16 Abs. 2 ArbZG und § 17 MiLoG verlangen mindestens zwei). */
    public const AUFBEWAHREN_MIN = 2;
    public const AUFBEWAHREN_MAX = 30;
    /** Mutterschutz: höchstens 8,5 Stunden am Tag, nicht zwischen 20 und 6 Uhr, nicht an Sonn- und Feiertagen (§§ 4–6 MuSchG; Ausnahmen kennt Praxisherz nicht). */
    public const SCHUTZ_TAG = 510;
    /** Bis wann eine eigene Korrektur ohne Freigabe gilt; alles Ältere (bis zum vorigen Monat) wird ein Antrag. */
    public const FREI = ['nie' => 'nie – jede Korrektur braucht die Freigabe', 'tag' => 'am selben Tag', 'woche' => 'in der laufenden Woche (ab Montag)', 'monat' => 'im laufenden Monat', 'immer' => 'immer (laufender und voriger Monat) – ohne Freigabe'];
    public const QUELLEN = ['klick' => 'Klick', 'anmeldung' => 'Nachfrage bei der Anmeldung', 'abmeldung' => 'Nachfrage bei der Abmeldung', 'chip' => 'Chip', 'karte' => 'Mitarbeiterkarte', 'nachtrag' => 'nachgetragen'];
    /** Ein Eintrag ohne „Gehen“ gilt so lange als laufend; danach heißt er „Abmeldung fehlt“. */
    public const OFFEN_MAX = 16 * 3600;
    /** Längste Anwesenheit, die sich eintragen lässt. */
    public const LAENGE_MAX = 16 * 3600;
    public const UMKLEIDE_MAX = 30;
    /** Ruhepausen zählen erst ab dieser Länge (§ 4 ArbZG). */
    public const PAUSE_MIN = 15;
    /** [Arbeitszeit über … Minuten, Pause mindestens … Minuten], höchste Schwelle zuerst: § 4 ArbZG und § 11 JArbSchG. */
    public const PFLICHT = [[540, 45], [360, 30]];
    public const PFLICHT_JUGEND = [[360, 60], [270, 30]];
    public const RUHEZEIT = 11 * 60;
    public const WOCHENTAGE = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    public const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    public static function jetzt(): int { return self::$jetzt ?? time(); }
    public static function heute(): string { return date('Y-m-d', self::jetzt()); }
    private static function minute(int $t): int { return $t - $t % 60; }

    public static function einstellung(string $name): string { return Speicher::einstellung($name, self::VORGABEN[$name]); }
    public static function an(): bool { return self::einstellung('zeit_an') === '1'; }

    public static function einstellungenSpeichern(array $d): void {
        foreach (['zeit_an', 'zeit_fragen_an', 'zeit_fragen_ab', 'zeit_selbst', 'zeit_karte_kommt', 'zeit_karte_weiter', 'zeit_pause_auto', 'zeit_zweite'] as $k) Speicher::einstellen($k, ($d[$k] ?? '') === '1' ? '1' : '0');
        Speicher::einstellen('zeit_frei', is_string($d['zeit_frei'] ?? null) && isset(self::FREI[$d['zeit_frei']]) ? $d['zeit_frei'] : self::VORGABEN['zeit_frei']);
        foreach (['zeit_um_kommt' => 'Umkleidezeit beim Kommen', 'zeit_um_geht' => 'Umkleidezeit beim Gehen'] as $k => $was) {
            Speicher::einstellen($k, (string)(int)Personal::zahl($d[$k] ?? '0', $was, 0, self::UMKLEIDE_MAX));
        }
    }

    /** Löschfrist der Arbeitszeiten: eigenes Formular unter Einstellungen → Aufbewahrung. */
    public static function aufbewahrenSpeichern(array $d): void {
        $jahre = is_string($d['zeit_aufbewahren'] ?? null) ? trim($d['zeit_aufbewahren']) : throw new InvalidArgumentException('Bitte die Löschfrist eintragen oder leer lassen (nie löschen).');
        if ($jahre !== '' && $jahre !== '0' && (!ctype_digit($jahre) || (int)$jahre < self::AUFBEWAHREN_MIN || (int)$jahre > self::AUFBEWAHREN_MAX)) {
            throw new InvalidArgumentException('Arbeitszeiten löschen nach: bitte ' . self::AUFBEWAHREN_MIN . ' bis ' . self::AUFBEWAHREN_MAX . ' Jahre eintragen oder leer lassen (nie löschen).');
        }
        Speicher::einstellen('zeit_aufbewahren', $jahre === '' ? '0' : (string)(int)$jahre);
    }

    /** Minuten als „7:45“. */
    public static function hm(int $min): string { return ($min < 0 ? '−' : '') . intdiv(abs($min), 60) . ':' . str_pad((string)(abs($min) % 60), 2, '0', STR_PAD_LEFT); }
    public static function uhr(int $t): string { return $t > 0 ? date('H:i', $t) : ''; }
    public static function wochentag(string $tag): string { return self::WOCHENTAGE[(int)date('N', strtotime($tag . ' 12:00:00')) - 1]; }
    public static function montag(string $tag): string { return date('Y-m-d', strtotime($tag . ' 12:00:00') - ((int)date('N', strtotime($tag . ' 12:00:00')) - 1) * 86400); }
    public static function plus(string $tag, int $tage): string { return date('Y-m-d', strtotime($tag . ' 12:00:00') + $tage * 86400); }
    public static function monat(mixed $w): string { return is_string($w) && preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $w) ? $w : substr(self::heute(), 0, 7); }
    public static function monatText(string $monat): string { return self::MONATE[(int)substr($monat, 5, 2)] . ' ' . substr($monat, 0, 4); }

    /** Unter 18 Jahren am Stichtag (Jugendarbeitsschutz). */
    public static function jugend(array $m, string $tag): bool {
        static $ab = [];   // Geburtstag → 18. Geburtstag (wird je Tag gefragt)
        $g = (string)($m['geburt'] ?? '');
        return $g !== '' && ($ab[$g] ??= date('Y-m-d', (int)strtotime($g . ' +18 years'))) > $tag;
    }

    // ---- Lesen -----------------------------------------------------------------------------------------------------------

    /** Einträge einer Person von Tag bis Tag, mit ihren Pausen. */
    public static function eintraege(int $ma, string $von, string $bis, bool $mitGeloeschten = false): array {
        $st = self::pdo()->prepare('SELECT * FROM zeiten WHERE mitarbeiter = ? AND tag >= ? AND tag <= ?' . ($mitGeloeschten ? '' : ' AND geloescht = 0') . ' ORDER BY kommt, id');
        $st->execute([$ma, $von, $bis]);
        $alle = $st->fetchAll();
        if (!$alle) return [];
        // Pausen in einer Abfrage für den ganzen Zeitraum, nicht je Eintrag.
        $st = self::pdo()->prepare('SELECT p.* FROM zeiten z JOIN pausen p ON p.zeit = z.id WHERE z.mitarbeiter = ? AND z.tag >= ? AND z.tag <= ? ORDER BY p.von, p.id');
        $st->execute([$ma, $von, $bis]);
        $pausen = [];
        foreach ($st->fetchAll() as $x) $pausen[(int)$x['zeit']][] = array_map('intval', $x);
        foreach ($alle as &$e) {
            $e = array_map(fn($w) => is_numeric($w) ? (int)$w : $w, $e);
            $e['pausen'] = $pausen[$e['id']] ?? [];
        }
        return $alle;
    }

    public static function eintrag(int $id): ?array {
        $st = self::pdo()->prepare('SELECT mitarbeiter, tag FROM zeiten WHERE id = ?');
        $st->execute([$id]);
        $z = $st->fetch();
        if (!$z) return null;
        foreach (self::eintraege((int)$z['mitarbeiter'], (string)$z['tag'], (string)$z['tag'], true) as $e) if ($e['id'] === $id) return $e;
        return null;
    }

    /** Der offene Eintrag einer Person (noch kein „Gehen“), auch ein vergessener. */
    private static function offen(int $ma): ?array {
        $st = self::pdo()->prepare('SELECT id FROM zeiten WHERE mitarbeiter = ? AND geht = 0 AND geloescht = 0 ORDER BY kommt DESC LIMIT 1');
        $st->execute([$ma]);
        $id = $st->fetchColumn();
        return $id === false ? null : self::eintrag((int)$id);
    }

    /**
     * Wo steht die Person gerade? stand: aus | an | pause; eintrag: der laufende Eintrag; seit: Beginn (Kommen bzw. Pause);
     * vergessen: Eintrag, bei dem die Abmeldung fehlt (älter als OFFEN_MAX).
     */
    public static function stand(int $ma, ?int $jetzt = null): array {
        $jetzt ??= self::jetzt();
        $e = self::offen($ma);
        if (!$e) return ['stand' => 'aus', 'eintrag' => null, 'seit' => 0, 'vergessen' => null];
        if ($e['kommt'] < $jetzt - self::OFFEN_MAX) return ['stand' => 'aus', 'eintrag' => null, 'seit' => 0, 'vergessen' => $e];
        foreach ($e['pausen'] as $p) if ($p['bis'] === 0) return ['stand' => 'pause', 'eintrag' => $e, 'seit' => $p['von'], 'vergessen' => null];
        return ['stand' => 'an', 'eintrag' => $e, 'seit' => $e['kommt'], 'vergessen' => null];
    }

    // ---- Stempeln --------------------------------------------------------------------------------------------------------

    /**
     * $art: kommt | geht | pause | weiter (Pause beenden) | wechsel (Chip: je nach Stand). Liefert den neuen Stand mit „text“.
     * Umkleidezeit: Kommen zählt um die eingestellten Minuten früher, Gehen später; der Augenblick des Stempelns bleibt in *_roh.
     */
    public static function stempeln(array $m, string $art, string $quelle = 'klick', ?int $jetzt = null): array {
        if (!self::an()) throw new InvalidArgumentException('Die Zeiterfassung ist ausgeschaltet.');
        if ((int)($m['zeit'] ?? 1) !== 1) throw new InvalidArgumentException('Für Sie ist keine Zeiterfassung eingerichtet.');
        if (!isset(self::QUELLEN[$quelle]) || $quelle === 'nachtrag') throw new InvalidArgumentException('Unbekannte Quelle.');
        $genau = $jetzt ?? self::jetzt();
        $jetzt = self::minute($genau);
        $ma = (int)$m['id'];
        $p = self::pdo();
        $p->beginTransaction();
        try {
            // Gleich als Erstes schreiben (ändert nichts): hält die Schreibsperre, bevor gelesen wird. Ein Doppelklick oder Karte und Knopf zugleich warten dann, statt abzubrechen.
            $p->exec('UPDATE einstellungen SET wert = wert WHERE 0');
            $s = self::stand($ma, $jetzt);
            if ($art === 'wechsel') $art = ['aus' => 'kommt', 'an' => 'geht', 'pause' => 'weiter'][$s['stand']];
            $e = $s['eintrag'];
            switch ($art) {
                case 'kommt':
                    if ($s['stand'] !== 'aus') throw new InvalidArgumentException('Sie sind schon eingestempelt.');
                    $um = (int)self::einstellung('zeit_um_kommt');
                    // Nicht vor das Ende der letzten Anwesenheit zurückrechnen.
                    $st = $p->prepare('SELECT id, kommt, geht, geht_roh FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND geht > 0 ORDER BY geht DESC LIMIT 1');
                    $st->execute([$ma]);
                    $vor = $st->fetch(\PDO::FETCH_ASSOC) ?: null;
                    $letztes = $vor ? (int)$vor['geht'] : 0;
                    // Schon zurück, bevor die Umkleidezeit des letzten Gehens um ist: Sie endet jetzt, sonst zählten die Minuten doppelt.
                    if ($vor && $letztes > $jetzt && (int)$vor['geht_roh'] > 0 && (int)$vor['geht_roh'] <= $jetzt) {
                        $letztes = max($jetzt, (int)$vor['kommt'] + 60);
                        $p->prepare('UPDATE zeiten SET geht = ?, um_geht = ? WHERE id = ?')->execute([$letztes, max(0, intdiv($letztes - (int)$vor['geht_roh'], 60)), (int)$vor['id']]);
                    }
                    $kommt = max($jetzt - $um * 60, $letztes);
                    if ($kommt > $jetzt) $kommt = $jetzt;
                    $p->prepare('INSERT INTO zeiten (mitarbeiter, tag, kommt, kommt_roh, um_kommt, quelle, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$ma, date('Y-m-d', $kommt), $kommt, $jetzt, intdiv($jetzt - $kommt, 60), $quelle, self::jetzt()]);
                    $e = ['id' => (int)$p->lastInsertId(), 'tag' => date('Y-m-d', $kommt)];
                    $text = 'Kommen um ' . self::uhr($jetzt) . ' Uhr gestempelt.';
                    break;
                case 'geht':
                    if ($s['stand'] === 'aus') throw new InvalidArgumentException('Sie sind nicht eingestempelt.');
                    $um = (int)self::einstellung('zeit_um_geht');
                    // Eine laufende Pause endet mit dem Gehen.
                    $p->prepare('UPDATE pausen SET bis = ? WHERE zeit = ? AND bis = 0')->execute([$jetzt, $e['id']]);
                    $p->prepare('DELETE FROM pausen WHERE zeit = ? AND bis <= von')->execute([$e['id']]);
                    $p->prepare('UPDATE zeiten SET geht = ?, geht_roh = ?, um_geht = ?, quelle_geht = ? WHERE id = ?')->execute([max($jetzt + $um * 60, $e['kommt'] + 60), $jetzt, $um, $quelle, $e['id']]);
                    $text = 'Gehen um ' . self::uhr($jetzt) . ' Uhr gestempelt.';
                    break;
                case 'pause':
                    if ($s['stand'] !== 'an') throw new InvalidArgumentException($s['stand'] === 'pause' ? 'Die Pause läuft schon.' : 'Sie sind nicht eingestempelt.');
                    $p->prepare('INSERT INTO pausen (zeit, von) VALUES (?, ?)')->execute([$e['id'], max($jetzt, $e['kommt'])]);
                    $text = 'Pause ab ' . self::uhr($jetzt) . ' Uhr.';
                    break;
                case 'weiter':
                    if ($s['stand'] !== 'pause') throw new InvalidArgumentException('Es läuft keine Pause.');
                    $p->prepare('UPDATE pausen SET bis = ? WHERE zeit = ? AND bis = 0')->execute([$jetzt, $e['id']]);
                    $p->prepare('DELETE FROM pausen WHERE zeit = ? AND bis <= von')->execute([$e['id']]);
                    $text = 'Pause beendet um ' . self::uhr($jetzt) . ' Uhr.';
                    break;
                default:
                    throw new InvalidArgumentException('Unbekannte Aktion.');
            }
            // Rohbuchung: der Augenblick des Stempelns, nie geändert, in der Prüfsummenkette.
            Kette::anhaengen('zeit_roh', ['mitarbeiter' => $ma, 'eintrag' => (int)$e['id'], 'art' => $art, 'zeit' => $genau, 'quelle' => $quelle, 'herkunft' => 'stempel', 'wann' => self::jetzt()]);
            $p->commit();
        } catch (\Throwable $x) {
            $p->rollBack();
            throw $x;
        }
        Abschluss::geaendert($ma, $e ? (string)$e['tag'] : date('Y-m-d', $jetzt));
        if ($art === 'geht' || $art === 'kommt') Ausgestempelt::melden();   // die Basis sperrt danach die Mitarbeiterkarte
        return self::stand($ma, $jetzt) + ['text' => $text, 'art' => $art];
    }

    // ---- Chip (Lesegerät am Terminal) ----------------------------------------------------------------------------------------

    private static function chipWert(mixed $nr): string {
        $nr = is_string($nr) ? preg_replace('/\s+/', '', $nr) ?? '' : '';
        if (!preg_match('/^[A-Za-z0-9:_-]{4,64}$/D', $nr)) throw new InvalidArgumentException('Chip-Nummer: 4 bis 64 Zeichen (Ziffern und Buchstaben).');
        return hash('sha256', 'praxisherz-personal-chip:' . strtoupper($nr));
    }

    /** Chip einer Akte zuordnen ('' = entfernen). Gespeichert wird nur der Prüfwert. */
    public static function chipSetzen(int $ma, mixed $nr, array $wer): void {
        if (!Personal::mitarbeiter($ma)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $wert = is_string($nr) && trim($nr) === '' ? '' : self::chipWert($nr);
        if ($wert !== '') {
            $st = self::pdo()->prepare('SELECT id FROM mitarbeiter WHERE chip = ? AND id <> ?');
            $st->execute([$wert, $ma]);
            if ($st->fetchColumn() !== false) throw new InvalidArgumentException('Dieser Chip gehört schon zu einer anderen Akte.');
        }
        self::pdo()->prepare('UPDATE mitarbeiter SET chip = ? WHERE id = ?')->execute([$wert, $ma]);
        Personal::merken($ma, $wer, $wert === '' ? 'Chip für die Zeiterfassung entfernt' : 'Chip für die Zeiterfassung zugeordnet');
    }

    /**
     * Schutzzeit (Schwangerschaft, Stillzeit) einer Akte: nur der Zeitraum, nie ein Grund. In ihr meldet tage() Verstöße gegen die Grenzen des
     * Mutterschutzgesetzes. Der Verlauf nennt nur, dass die Prüfung geändert wurde.
     */
    public static function schutzSetzen(int $ma, mixed $von, mixed $bis, array $wer): void {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $tag = static fn(mixed $w): string => is_string($w) && preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D', $w) && date('Y-m-d', (int)strtotime($w . ' 12:00:00')) === $w ? $w : '';
        [$v, $b] = [$tag($von), $tag($bis)];
        if ($v === '' && $b !== '') throw new InvalidArgumentException('Bitte den Beginn der Schutzzeit eintragen.');
        if ($b !== '' && $b < $v) throw new InvalidArgumentException('Das Ende der Schutzzeit liegt vor dem Beginn.');
        if ($v === (string)($m['schutz_von'] ?? '') && $b === (string)($m['schutz_bis'] ?? '')) return;
        self::pdo()->prepare('UPDATE mitarbeiter SET schutz_von = ?, schutz_bis = ? WHERE id = ?')->execute([$v, $b, $ma]);
        Personal::merken($ma, $wer, 'Zeiterfassung: besondere Prüfung der Arbeitszeit geändert');
    }

    /** Führt $f unter der Schreibsperre der Datenbank aus (eigene Transaktion, wenn noch keine läuft): Lesen und Schreiben gehören dann zusammen. */
    private static function gesperrt(callable $f): mixed {
        $p = self::pdo();
        if ($p->inTransaction()) return $f();
        $p->beginTransaction();
        try {
            $p->exec('UPDATE einstellungen SET wert = wert WHERE 0');
            $r = $f();
            $p->commit();
            return $r;
        } catch (\Throwable $x) {
            $p->rollBack();
            throw $x;
        }
    }

    /** Merkt die Marke unter dem Schlüssel in der Einstellung $name (höchstens $max Schlüssel). false = genau diese Marke war schon gemerkt. Von zwei Anfragen zugleich bekommt nur eine „true“. */
    private static function einmal(string $name, string $schluessel, string $marke, int $max): bool {
        return self::gesperrt(static function () use ($name, $schluessel, $marke, $max): bool {
            $alle = json_decode(Speicher::einstellung($name, '{}'), true);
            $alle = is_array($alle) ? $alle : [];
            if (($alle[$schluessel] ?? '') === $marke) return false;
            unset($alle[$schluessel]);
            $alle[$schluessel] = $marke;
            Speicher::einstellen($name, (string)json_encode(array_slice($alle, -$max, null, true)));
            return true;
        });
    }

    /** Sekunden, in denen ein erneutes Auflegen derselben Karte nicht noch einmal stempelt (Karte verrutscht, zweimal aufgelegt). */
    public const KARTE_SPERRE = 120;

    /**
     * Am Terminal: Die Basis meldet eine geprüfte Mitarbeiterkarte auf dem Leser dieses PCs ($karte = PraxisherzModul::karte()).
     * Jedes Auflegen stempelt genau einmal (Kommen, Gehen oder Pause beenden); die liegende Karte stempelt nicht erneut.
     * @return array{neu:bool,art?:string,text?:string,name?:string} neu = false: dieses Auflegen ist schon verarbeitet
     */
    public static function karte(array $karte, ?int $jetzt = null): array {
        $jetzt ??= self::jetzt();
        $marke = hash('sha256', $karte['platz'] . '|' . $karte['login'] . '|' . $karte['seit']);
        // Gemerkt, auch wenn das Stempeln scheitert: sonst käme die Meldung alle zwei Sekunden.
        if (!self::einmal('karte_auflage', substr(hash('sha256', (string)$karte['platz']), 0, 16), $marke, 50)) return ['neu' => false];
        $m = Personal::zumLogin((string)$karte['login'], date('Y-m-d', $jetzt));
        if (!$m || !$m['aktiv']) throw new InvalidArgumentException('Zu dieser Karte gibt es keine Personalakte mit diesem Benutzerkonto.');
        $st = self::pdo()->prepare('SELECT MAX(MAX(kommt_roh), MAX(geht_roh)) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0');
        $st->execute([(int)$m['id']]);
        $zuletzt = (int)$st->fetchColumn();
        if ($zuletzt > 0 && $jetzt - $zuletzt < self::KARTE_SPERRE && $jetzt >= $zuletzt) {
            return ['neu' => true, 'art' => 'schon', 'name' => $m['vorname'], 'text' => 'Schon um ' . self::uhr($zuletzt) . ' Uhr gestempelt – nichts geändert.'];
        }
        return ['neu' => true] + self::stempeln($m, 'wechsel', 'karte', $jetzt) + ['name' => $m['vorname']];
    }

    /** So lange nach dem Auflegen zählt noch der Augenblick des Auflegens (die erste Anfrage des Browsers kommt etwas später). */
    public const KARTE_NACHLAUF = 600;

    /**
     * Anmeldung mit der Mitarbeiterkarte am eigenen PC ($karte = PraxisherzModul::karte(), $login = angemeldete Person): Je Auflegen
     * höchstens einmal – eine laufende Pause endet (Einstellung zeit_karte_weiter), und die erste Anmeldung des Tages stempelt den
     * Arbeitsbeginn (Einstellung zeit_karte_kommt; nur wenn es an dem Tag noch keinen Eintrag gibt). Liegt die Karte einer anderen
     * Person auf dem Leser (Terminal), geschieht hier nichts. @return ?array Stand mit „text“, wenn gestempelt wurde
     */
    public static function karteAnmeldung(?array $karte, string $login, ?int $jetzt = null): ?array {
        if (!$karte || $login === '' || ($karte['login'] ?? '') !== $login || !self::an()) return null;
        $weiter = self::einstellung('zeit_karte_weiter') === '1';
        $kommt = self::einstellung('zeit_karte_kommt') === '1';
        if (!$weiter && !$kommt) return null;
        $jetzt ??= self::jetzt();
        $marke = hash('sha256', $karte['platz'] . '|' . $login . '|' . $karte['seit']);
        if (!self::einmal('karte_anmeldung', substr(hash('sha256', $login), 0, 16), $marke, 300)) return null;
        $m = Personal::zumLogin($login, date('Y-m-d', $jetzt));
        if (!$m || !$m['aktiv'] || (int)$m['zeit'] !== 1) return null;
        $seit = (int)$karte['seit'];
        $wann = $seit <= $jetzt && $jetzt - $seit <= self::KARTE_NACHLAUF ? $seit : $jetzt;
        $s = self::stand((int)$m['id'], $jetzt);
        try {
            if ($s['stand'] === 'pause') return $weiter ? self::stempeln($m, 'weiter', 'karte', max($wann, (int)$s['seit'])) : null;
            if ($s['stand'] !== 'aus' || !$kommt) return null;
            $st = self::pdo()->prepare('SELECT COUNT(*) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND tag = ?');
            $st->execute([(int)$m['id'], date('Y-m-d', $wann)]);
            return (int)$st->fetchColumn() === 0 ? self::stempeln($m, 'kommt', 'karte', $wann) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Am Sichtschutz eines PCs vorgemerkte Stempel ($wuensche = PraxisherzModul::kartenStempel(): „Ausstempeln“ und „Pause beginnen“
     * für die Person, deren Karte dort zuletzt lag). Gestempelt wird mit der Uhrzeit des Klicks; jede Kennung nur einmal. Was nicht
     * zum Stand passt (nicht eingestempelt, Pause läuft schon), verfällt. @return int Zahl der gestempelten Wünsche
     */
    public static function kartenStempel(array $wuensche, ?int $jetzt = null): int {
        if (!$wuensche) return 0;
        $jetzt ??= self::jetzt();
        // Erst alle neuen Kennungen in einem Zug als verarbeitet merken (zwei Anfragen zugleich stempeln sonst beide), dann stempeln.
        $neue = self::gesperrt(static function () use ($wuensche): array {
            $fertig = json_decode(Speicher::einstellung('karte_wuensche', '[]'), true);
            $fertig = is_array($fertig) ? array_values(array_filter($fertig, 'is_string')) : [];
            $neue = [];
            foreach ($wuensche as $w) {
                if (!is_array($w) || !is_string($w['id'] ?? null) || in_array($w['id'], $fertig, true)) continue;
                $fertig[] = $w['id'];
                $neue[] = $w;
            }
            if ($neue) Speicher::einstellen('karte_wuensche', (string)json_encode(array_slice($fertig, -300)));
            return $neue;
        });
        $n = 0;
        foreach ($neue as $w) {
            $zeit = (int)($w['zeit'] ?? 0);
            if (!self::an() || !in_array($w['art'] ?? '', ['geht', 'pause'], true) || $zeit <= 0 || $zeit > $jetzt + 120) continue;
            $m = Personal::zumLogin((string)($w['login'] ?? ''), date('Y-m-d', $zeit));
            if (!$m || !$m['aktiv'] || (int)$m['zeit'] !== 1) continue;
            try {
                self::stempeln($m, $w['art'], 'karte', $zeit);
                $n++;
            } catch (InvalidArgumentException) {
                // passt nicht zum Stand: verfällt
            }
        }
        return $n;
    }

    /** Am Terminal: Chip gelesen → je nach Stand Kommen, Gehen oder Pause beenden. */
    public static function chip(mixed $nr, ?int $jetzt = null): array {
        try {
            $wert = self::chipWert($nr);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Chip nicht erkannt.');
        }
        $st = self::pdo()->prepare('SELECT id FROM mitarbeiter WHERE chip = ?');
        $st->execute([$wert]);
        $id = $st->fetchColumn();
        $m = $id === false ? null : Personal::mitarbeiter((int)$id, date('Y-m-d', $jetzt ?? self::jetzt()));
        if (!$m || !$m['aktiv']) throw new InvalidArgumentException('Chip nicht erkannt.');
        return self::stempeln($m, 'wechsel', 'chip', $jetzt) + ['name' => $m['vorname']];
    }

    // ---- Rechnen ---------------------------------------------------------------------------------------------------------

    /**
     * Rechnet einen Tag aus seinen Einträgen (nach „kommt“ sortiert). Alles in Minuten.
     * anwesend: Kommen bis Gehen; pause: gestempelte Pausen; unterbrechung: Lücken zwischen zwei Anwesenheiten (z. B. Mittag); zaehlt: Ruhepausen ab 15 Minuten aus beidem;
     * ergaenzt: fehlende Pflichtpause, die abgezogen wird (nie unter die Schwelle, ab der sie nötig ist); netto: Arbeitszeit.
     */
    public static function rechnen(array $eintraege, bool $jugend, int $jetzt, ?array $rahmen = null, int $freigegeben = 0, int $abgelehnt = 0, bool $pauseAuto = true): array {
        $anwesend = $pause = $zaehlt = $unterbrechung = 0;
        $vorSek = $nachSek = 0;   // gearbeitete Sekunden vor Beginn bzw. nach Ende des Rahmens (ohne Pausen darin)
        $von = $bis = 0;
        $laeuft = $vergessen = $frei = $geaendert = $nachtrag = false;
        $letztes = 0;
        $stueck = $laengstes = 0;   // Arbeit am Stück seit der letzten Ruhepause (ab 15 Minuten), in Sekunden
        foreach ($eintraege as $e) {
            if ((int)($e['geloescht'] ?? 0) === 1) continue;
            if ($e['geht'] === 0) {
                if ($e['kommt'] < $jetzt - self::OFFEN_MAX) { $vergessen = true; $von = $von ?: $e['kommt']; continue; }
                $laeuft = true;
            }
            $ende = $e['geht'] ?: max($jetzt, $e['kommt']);
            if ($letztes > 0 && $e['kommt'] > $letztes) {
                $luecke = intdiv($e['kommt'] - $letztes, 60);
                // Die Lücke (z. B. Mittag zwischen zwei Anwesenheiten) ist keine Anwesenheit, zählt aber als Ruhepause.
                if ($luecke >= self::PAUSE_MIN) { $zaehlt += $luecke; $unterbrechung += $luecke; $laengstes = max($laengstes, $stueck); $stueck = 0; }
            }
            $marke = $e['kommt'];
            $anwesend += intdiv($ende - $e['kommt'], 60);
            [$rAb, $rBis] = self::grenzen($rahmen, (string)($e['tag'] ?? date('Y-m-d', $e['kommt'])));
            if ($rAb !== null) $vorSek += self::ueberlapp($e['kommt'], $ende, PHP_INT_MIN, $rAb);
            if ($rBis !== null) $nachSek += self::ueberlapp($e['kommt'], $ende, $rBis, PHP_INT_MAX);
            foreach ($e['pausen'] as $p) {
                $a = max($p['von'], $e['kommt']);
                $b = min($p['bis'] ?: $ende, $ende);
                if ($b <= $a) continue;
                if ($rAb !== null) $vorSek -= self::ueberlapp($a, $b, PHP_INT_MIN, $rAb);
                if ($rBis !== null) $nachSek -= self::ueberlapp($a, $b, $rBis, PHP_INT_MAX);
                $min = intdiv($b - $a, 60);
                $pause += $min;
                if ($min >= self::PAUSE_MIN) { $zaehlt += $min; $stueck += max(0, $a - $marke); $laengstes = max($laengstes, $stueck); $stueck = 0; $marke = $b; }
            }
            $stueck += max(0, $ende - $marke);
            $von = $von ?: $e['kommt'];
            $bis = max($bis, $ende);
            $letztes = $ende;
            $frei = $frei || $e['pause_frei'] === 1;
            $geaendert = $geaendert || $e['geaendert'] > 0;
            $nachtrag = $nachtrag || $e['quelle'] === 'nachtrag';
        }
        $laengstes = intdiv(max($laengstes, $stueck), 60);
        $brutto = max(0, $anwesend - $pause);
        $netto = $brutto;
        $ergaenzt = 0;
        $pflicht = 0;
        $fehlt = 0;
        foreach ($jugend ? self::PFLICHT_JUGEND : self::PFLICHT as [$schwelle, $min]) {
            if ($netto <= $schwelle) continue;
            $pflicht = max($pflicht, $min);
            if ($frei) continue;
            if (!$pauseAuto) { $fehlt = max($fehlt, $min - $zaehlt); continue; }   // Regel der Praxis: nichts abziehen, nur melden
            $luecke = max(0, $min - $zaehlt - $ergaenzt);
            $neu = max($schwelle, $netto - $luecke);
            $ergaenzt += $netto - $neu;
            $netto = $neu;
        }
        $fehlt = max(0, $fehlt);
        // Wertungsrahmen: Arbeit außerhalb zählt nur, soweit die Leitung sie als Überstunden freigegeben hat (Pflichtpause wird vorher auf die echte Arbeit gerechnet).
        $gearbeitet = $netto;
        $vor = min(intdiv(max(0, $vorSek), 60), $gearbeitet);
        $nach = min(intdiv(max(0, $nachSek), 60), $gearbeitet - $vor);
        $draussen = $vor + $nach;
        $frei_ = min(max(0, $freigegeben), $draussen);
        $nicht = min(max(0, $abgelehnt), $draussen - $frei_);   // ausdrücklich nicht gewertet (entschieden, mit Grund)
        $netto = $gearbeitet - $draussen + $frei_;
        $weg = [['Gestempelt ' . self::uhr($von) . ' – ' . ($laeuft || $vergessen ? ($vergessen ? 'fehlt' : 'läuft') : self::uhr($bis)), $anwesend, '']];
        if ($unterbrechung > 0) $weg[] = ['Unterbrechung (nicht anwesend, zählt als Pause)', 0, 'hin', $unterbrechung];
        if ($pause > 0) $weg[] = ['Pause gestempelt', -$pause, ''];
        if ($ergaenzt > 0) $weg[] = ['Pflichtpause abgezogen (nicht gestempelt)', -$ergaenzt, ''];
        if ($fehlt > 0) $weg[] = ['Pflichtpause fehlt (nicht abgezogen)', 0, 'hin', $fehlt];
        if ($vor > 0) $weg[] = ['Vor Beginn des Rahmens (ab ' . self::minText((int)$rahmen['ab']) . ' Uhr)', -$vor, ''];
        if ($nach > 0) $weg[] = ['Nach Ende des Rahmens (bis ' . self::minText((int)$rahmen['bis']) . ' Uhr)', -$nach, ''];
        if ($frei_ > 0) $weg[] = ['Als Überstunden freigegeben', $frei_, 'frei'];
        if ($nicht > 0) $weg[] = ['Außerhalb des Rahmens: nicht gewertet (entschieden)', 0, 'hin', $nicht];
        $weg[] = ['Gewertet', $netto, 'sum'];
        $warn = [];
        if ($vergessen) $warn[] = ['err', 'Abmeldung fehlt'];
        if ($ergaenzt > 0) $warn[] = ['warn', 'Pause ergänzt: ' . $ergaenzt . ' Min.'];
        if ($fehlt > 0) $warn[] = ['warn', 'Pause fehlt: ' . $fehlt . ' Min.'];
        // § 4 ArbZG: nicht länger als sechs Stunden am Stück ohne Ruhepause (unter 18: viereinhalb). Nur melden, wenn die Pause insgesamt reicht – sonst steht es schon oben.
        $amStueck = $jugend ? 270 : 360;
        if (!$frei && !$laeuft && $ergaenzt === 0 && $fehlt === 0 && $laengstes > $amStueck) $warn[] = ['warn', 'Pause zu spät: ' . self::hm($laengstes) . ' Std. am Stück'];
        if ($frei && $pflicht > $zaehlt) $warn[] = ['warn', 'ohne Pflichtpause'];
        // Höchstarbeitszeit: gemessen an der gearbeiteten Zeit, nicht an der gewerteten (Zeit außerhalb des Zeitmodells ist trotzdem Arbeit).
        if ($gearbeitet > 600) $warn[] = ['err', 'über 10 Stunden'];
        elseif ($jugend && $gearbeitet > 480) $warn[] = ['err', 'über 8 Stunden (unter 18)'];
        elseif ($gearbeitet > 480) $warn[] = ['opt', 'über 8 Stunden'];
        if ($draussen > $frei_ + $nicht) $warn[] = ['warn', self::hm($draussen - $frei_ - $nicht) . ' Std. außerhalb des Rahmens – noch nicht entschieden'];
        elseif ($nicht > 0) $warn[] = ['opt', self::hm($nicht) . ' Std. außerhalb des Rahmens nicht gewertet'];
        elseif ($frei_ > 0) $warn[] = ['opt', 'Überstunden freigegeben'];
        if ($nachtrag) $warn[] = ['opt', 'nachgetragen'];
        elseif ($geaendert) $warn[] = ['opt', 'geändert'];
        return ['von' => $von, 'bis' => $laeuft || $vergessen ? 0 : $bis, 'ende' => $bis, 'anwesend' => $anwesend, 'pause' => $pause, 'unterbrechung' => $unterbrechung, 'zaehlt' => $zaehlt, 'pflicht' => $pflicht, 'ergaenzt' => $ergaenzt,
            'netto' => $netto, 'gearbeitet' => $gearbeitet, 'vor' => $vor, 'nach' => $nach, 'draussen' => $draussen, 'frei' => $frei_, 'nicht' => $nicht, 'offen' => $draussen - $frei_ - $nicht, 'fehlt' => $fehlt, 'laengstes' => $laengstes,
            'rahmen' => $rahmen, 'weg' => $weg, 'laeuft' => $laeuft, 'vergessen' => $vergessen, 'warn' => $warn];
    }

    private static function ueberlapp(int $a, int $b, int $c, int $d): int { return max(0, min($b, $d) - max($a, $c)); }

    /** Zeitpunkte (Unix) der Grenzen des Rahmens an einem Tag; null = keine Grenze. */
    private static function grenzen(?array $rahmen, string $tag): array {
        if (!$rahmen) return [null, null];
        $f = static fn(int $min): ?int => $min < 0 ? null : (int)strtotime($tag . ' ' . self::minText($min) . ':00');
        return [$f((int)$rahmen['ab']), $f((int)$rahmen['bis'])];
    }

    /** Minuten seit Mitternacht als „07:00“. */
    public static function minText(int $min): string { return $min < 0 ? '' : sprintf('%02d:%02d', intdiv($min, 60), $min % 60); }

    /** „07:00“ → 420, leer → −1. */
    public static function minLesen(mixed $w, string $was): int {
        $w = is_string($w) ? trim($w) : '';
        if ($w === '') return -1;
        if (!preg_match('/^([01]?[0-9]|2[0-3])[:.]([0-5][0-9])$/D', $w, $x)) throw new InvalidArgumentException($was . ': bitte als Uhrzeit wie 07:00 angeben.');
        return (int)$x[1] * 60 + (int)$x[2];
    }

    // ---- Zeitmodelle (Wertungsrahmen) und freigegebene Überstunden ---------------------------------------------------------

    public const MODELLE_MAX = 30;

    /** @return list<array{id:int,name:string,ab:int,bis:int}> */
    public static function modelle(): array {
        return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'ab' => (int)$r['ab'], 'bis' => (int)$r['bis']],
            self::pdo()->query('SELECT id, name, ab, bis FROM zeitmodelle ORDER BY name COLLATE NOCASE, id')->fetchAll());
    }

    public static function modell(int $id): ?array {
        foreach (self::modelle() as $x) if ($x['id'] === $id) return $x;
        return null;
    }

    /** Text eines Rahmens: „ab 07:00 bis 19:00“. */
    public static function rahmenText(array $x): string {
        $t = trim(($x['ab'] >= 0 ? 'ab ' . self::minText($x['ab']) . ' ' : '') . ($x['bis'] >= 0 ? 'bis ' . self::minText($x['bis']) : ''));
        return $t === '' ? 'ohne Grenzen' : $t . ' Uhr';
    }

    public static function modellSpeichern(int $id, array $d): int {
        $name = trim(is_string($d['name'] ?? null) ? $d['name'] : '');
        if ($name === '' || mb_strlen($name) > 60) throw new InvalidArgumentException('Bitte einen Namen mit höchstens 60 Zeichen angeben.');
        $ab = self::minLesen($d['ab'] ?? '', 'Zählt frühestens ab');
        $bis = self::minLesen($d['bis'] ?? '', 'Zählt höchstens bis');
        if ($ab >= 0 && $bis >= 0 && $bis <= $ab) throw new InvalidArgumentException('„Höchstens bis“ muss nach „frühestens ab“ liegen.');
        if ($id > 0) {
            if (!self::modell($id)) throw new InvalidArgumentException('Dieses Zeitmodell gibt es nicht mehr.');
            self::pdo()->prepare('UPDATE zeitmodelle SET name = ?, ab = ?, bis = ?, zeit = ? WHERE id = ?')->execute([$name, $ab, $bis, time(), $id]);
            return $id;
        }
        if (count(self::modelle()) >= self::MODELLE_MAX) throw new InvalidArgumentException('Höchstens ' . self::MODELLE_MAX . ' Zeitmodelle.');
        self::pdo()->prepare('INSERT INTO zeitmodelle (name, ab, bis, zeit) VALUES (?, ?, ?, ?)')->execute([$name, $ab, $bis, time()]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Löscht ein Zeitmodell; Personen damit bekommen wieder die Vorgabe der Praxis. */
    public static function modellLoeschen(int $id): void {
        self::pdo()->prepare('UPDATE mitarbeiter SET zeitmodell = 0 WHERE zeitmodell = ?')->execute([$id]);
        self::pdo()->prepare('DELETE FROM zeitmodelle WHERE id = ?')->execute([$id]);
        if ((int)self::einstellung('zeit_modell') === $id) Speicher::einstellen('zeit_modell', '0');
    }

    /** Vorgabe der Praxis für alle ohne eigenes Zeitmodell (0 = ohne Rahmen). */
    public static function vorgabeSetzen(mixed $w): void {
        $id = is_numeric($w) ? (int)$w : 0;
        Speicher::einstellen('zeit_modell', (string)($id > 0 && self::modell($id) ? $id : 0));
    }

    /** Zeitmodell einer Person: 0 = Vorgabe der Praxis, −1 = ohne Rahmen, sonst Kennung. */
    public static function zuordnen(int $ma, mixed $w, array $wer): void {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $id = is_numeric($w) ? (int)$w : 0;
        if ($id > 0 && !self::modell($id)) throw new InvalidArgumentException('Dieses Zeitmodell gibt es nicht mehr.');
        if ($id < -1) $id = 0;
        if ((int)($m['zeitmodell'] ?? 0) === $id) return;
        self::pdo()->prepare('UPDATE mitarbeiter SET zeitmodell = ? WHERE id = ?')->execute([$id, $ma]);
        Personal::merken($ma, $wer, 'Zeitmodell: ' . ($id === 0 ? 'Vorgabe der Praxis' : ($id === -1 ? 'ohne Rahmen' : self::modell($id)['name'])));
    }

    /** Wirksamer Rahmen einer Person (null = alles zählt). */
    public static function rahmen(array $m): ?array {
        $id = (int)($m['zeitmodell'] ?? 0);
        if ($id === 0) $id = (int)self::einstellung('zeit_modell');
        $x = $id > 0 ? self::modell($id) : null;
        return $x && ($x['ab'] >= 0 || $x['bis'] >= 0) ? $x : null;
    }

    /** @return array<string,array> Tag → Freigabe (minuten, name, zeit) */
    public static function freigegeben(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_freigaben WHERE mitarbeiter = ? AND tag >= ? AND tag <= ?');
        $st->execute([$ma, $von, $bis]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(string)$r['tag']] = ['minuten' => (int)$r['minuten'], 'name' => (string)$r['name'], 'zeit' => (int)$r['zeit'], 'art' => (string)$r['art'] === 'nicht' ? 'nicht' : 'frei', 'grund' => (string)$r['grund']];
        return $out;
    }

    /**
     * Entscheidet über die Zeit außerhalb des Rahmens an einem Tag (nur Recht „zeiten“, nie die eigene): $werten = als Überstunden werten,
     * sonst ausdrücklich nicht werten – dann mit Grund, denn gearbeitete Zeit darf nicht stillschweigend entfallen.
     */
    public static function ausserhalbEntscheiden(int $ma, mixed $tag, array $wer, int $eigene, bool $werten, mixed $grund = ''): int {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if ($ma === $eigene) throw new InvalidArgumentException($werten ? 'Eigene Überstunden gibt eine andere Person frei.' : 'Über die eigene Zeit entscheidet eine andere Person.');
        if (!is_string($tag) || !preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D', $tag)) throw new InvalidArgumentException('Tag fehlt.');
        Abschluss::gesperrt($ma, $tag);
        $t = self::tage($m, $tag, $tag)[$tag] ?? null;
        if (!$t || $t['draussen'] <= 0) throw new InvalidArgumentException('An diesem Tag liegt keine Zeit außerhalb des Rahmens.');
        if ($t['laeuft']) throw new InvalidArgumentException('Der Tag läuft noch. Bitte nach dem Gehen entscheiden.');
        $grund = $werten ? '' : self::grund($grund);
        self::pdo()->prepare('INSERT INTO zeit_freigaben (mitarbeiter, tag, minuten, zeit, login, name, art, grund) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (mitarbeiter, tag) DO UPDATE SET minuten = excluded.minuten, zeit = excluded.zeit, login = excluded.login, name = excluded.name, art = excluded.art, grund = excluded.grund')
            ->execute([$ma, $tag, $t['draussen'], time(), (string)$wer['login'], (string)$wer['name'], $werten ? 'frei' : 'nicht', $grund]);
        Personal::merken($ma, $wer, ($werten ? 'Überstunden freigegeben: ' : 'Zeit außerhalb des Rahmens nicht gewertet: ') . Personal::d($tag) . ', ' . self::hm($t['draussen']) . ' Std.' . ($werten ? '' : ' (' . $grund . ')'));
        Abschluss::geaendert($ma, $tag);
        return $t['draussen'];
    }

    public static function ueberstundenFreigeben(int $ma, mixed $tag, array $wer, int $eigene): int { return self::ausserhalbEntscheiden($ma, $tag, $wer, $eigene, true); }

    public static function freigabeZurueck(int $ma, mixed $tag, array $wer): void {
        if (!is_string($tag)) return;
        Abschluss::gesperrt($ma, $tag);
        $st = self::pdo()->prepare('DELETE FROM zeit_freigaben WHERE mitarbeiter = ? AND tag = ?');
        $st->execute([$ma, $tag]);
        if ($st->rowCount() > 0) { Personal::merken($ma, $wer, 'Entscheidung über die Zeit außerhalb des Rahmens zurückgenommen: ' . Personal::d($tag)); Abschluss::geaendert($ma, $tag); }
    }

    /** Tage mit Zeit außerhalb des Rahmens, über die noch niemand entschieden hat (alle aktiven Teilnehmer, ab $von). */
    public static function ausserhalbOffen(string $von, ?int $jetzt = null): array {
        $jetzt ??= self::jetzt();
        $heute = date('Y-m-d', $jetzt);
        $out = [];
        foreach (Personal::liste(true, $heute) as $m) {
            if ((int)$m['zeit'] !== 1 || !self::rahmen($m)) continue;
            foreach (self::tage($m, $von, $heute, $jetzt) as $tag => $t) if ($t['offen'] > 0 && !$t['laeuft']) $out[] = ['m' => $m, 'tag' => $tag, 't' => $t];
        }
        usort($out, fn($a, $b) => strcmp($b['tag'], $a['tag']));
        return $out;
    }

    /**
     * Tage einer Person mit Einträgen im Zeitraum: Tag → Rechnung (dazu „eintraege“ und die Ruhezeit zum Vortag).
     * @return array<string,array>
     */
    public static function tage(array $m, string $von, string $bis, ?int $jetzt = null): array {
        $jetzt ??= self::jetzt();
        $je = [];
        foreach (self::eintraege((int)$m['id'], $von, $bis) as $e) $je[$e['tag']][] = $e;
        if (!$je) return [];
        ksort($je);
        // Letztes „Gehen“ vor dem ersten Tag einmal holen und danach mitführen (für die Ruhezeit), nicht je Tag über alle früheren Tage suchen.
        $st = self::pdo()->prepare('SELECT MAX(geht) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND tag < ? AND geht > 0');
        $st->execute([$m['id'], (string)array_key_first($je)]);
        $vorher = (int)$st->fetchColumn();
        $rahmen = self::rahmen($m);
        $frei = $rahmen ? self::freigegeben((int)$m['id'], $von, $bis) : [];
        $auto = self::einstellung('zeit_pause_auto') === '1';
        $sv = (string)($m['schutz_von'] ?? '');
        $sb = (string)($m['schutz_bis'] ?? '');
        $schutz = static fn(string $tag): bool => $sv !== '' && $tag >= $sv && ($sb === '' || $tag <= $sb);
        $out = [];
        foreach ($je as $tag => $liste) {
            $f = $frei[$tag] ?? null;
            $t = self::rechnen($liste, self::jugend($m, $tag), $jetzt, $rahmen, $f && $f['art'] === 'frei' ? $f['minuten'] : 0, $f && $f['art'] === 'nicht' ? $f['minuten'] : 0, $auto);
            if ($f) $t['freigabe'] = $f;
            // Sonn- und Feiertagsarbeit (§§ 9–11 ArbZG): nur kennzeichnen; ob ein Ersatzruhetag folgt, prüft die Liste „Auffälligkeiten“.
            $t['sonntag'] = (int)date('N', (int)strtotime($tag . ' 12:00:00')) === 7;
            $t['feiertag'] = Urlaub::feiertag($tag);
            if ($t['feiertag']) $t['warn'][] = ['opt', 'Feiertagsarbeit'];
            elseif ($t['sonntag']) $t['warn'][] = ['opt', 'Sonntagsarbeit'];
            if ($schutz($tag)) {
                $nachts = false;
                foreach ($liste as $e) {
                    $ende = $e['geht'] ?: ($e['kommt'] >= $jetzt - self::OFFEN_MAX ? max($jetzt, $e['kommt']) : $e['kommt']);
                    if ((int)date('G', $e['kommt']) < 6 || $ende > (int)strtotime($tag . ' 20:00:00')) $nachts = true;
                }
                if ($t['netto'] > self::SCHUTZ_TAG) $t['warn'][] = ['err', 'über 8:30 Std. (Mutterschutz)'];
                if ($nachts) $t['warn'][] = ['err', 'Arbeit zwischen 20 und 6 Uhr (Mutterschutz)'];
                if ($t['sonntag'] || $t['feiertag']) $t['warn'][] = ['err', 'Sonn- oder Feiertagsarbeit (Mutterschutz)'];
            }
            if ($vorher > 0 && $t['von'] > 0 && $t['von'] - $vorher < self::RUHEZEIT * 60) {
                $t['warn'][] = ['warn', 'Ruhezeit nur ' . self::hm(intdiv($t['von'] - $vorher, 60)) . ' Std.'];
            }
            foreach ($liste as $e) $vorher = max($vorher, $e['geht']);
            $out[$tag] = $t + ['tag' => $tag, 'eintraege' => $liste];
        }
        return $out;
    }

    /** Woche ab Montag: Ist in Minuten, Soll aus dem Vertragsstand, Tage Mo–So (auch leere). */
    public static function woche(array $m, string $montag, ?int $jetzt = null): array {
        $sonntag = self::plus($montag, 6);
        $tage = self::tage($m, $montag, $sonntag, $jetzt);
        $v = Personal::vertrag((int)$m['id'], $sonntag);
        $ist = array_sum(array_column($tage, 'netto'));
        $reihe = [];
        for ($i = 0; $i < 7; $i++) {
            $tag = self::plus($montag, $i);
            $reihe[$tag] = $tage[$tag] ?? null;
        }
        return ['montag' => $montag, 'ist' => $ist, 'soll' => $v ? (int)round((float)$v['stunden'] * 60) : 0, 'tage' => $reihe, 'ueber48' => array_sum(array_column($tage, 'gearbeitet')) > 48 * 60];
    }

    /** Auffälligkeiten einer Person im Zeitraum, die jemand ansehen sollte (rot oder gelb). */
    public static function auffaellig(array $tage): int {
        $n = 0;
        foreach ($tage as $t) foreach ($t['warn'] as [$stufe]) if ($stufe !== 'opt') { $n++; break; }
        return $n;
    }

    // ---- Korrigieren und nachtragen (immer mit Grund) -----------------------------------------------------------------------

    /** Eine Fassung als Text fürs Änderungsprotokoll: „07:55–16:30, Pause 12:00–12:30“. */
    public static function fassung(array $e): string {
        $o = self::uhr($e['kommt']) . '–' . ($e['geht'] > 0 ? self::uhr($e['geht']) : 'offen');
        foreach ($e['pausen'] as $p) $o .= ', Pause ' . self::uhr($p['von']) . '–' . ($p['bis'] > 0 ? self::uhr($p['bis']) : 'offen');
        return $o . ($e['pause_frei'] === 1 ? ', ohne Pflichtpause' : '');
    }

    private static function uhrzeit(mixed $w, string $tag, string $was, bool $leer = false): int {
        $w = is_string($w) ? trim($w) : '';
        if ($w === '' && $leer) return 0;
        if (!preg_match('/^([01]?[0-9]|2[0-3])[:.]([0-5][0-9])$/D', $w, $x)) throw new InvalidArgumentException($was . ': bitte als Uhrzeit, z. B. 07:45.');
        return (int)strtotime(sprintf('%s %02d:%02d:00', $tag, (int)$x[1], (int)$x[2]));
    }

    /** Darf die Person selbst diesen Tag ändern? Nur mit der Einstellung, nur den laufenden und den vorigen Monat. */
    public static function selbstErlaubt(string $tag): bool {
        return self::einstellung('zeit_selbst') === '1' && $tag >= date('Y-m-01', (int)strtotime(substr(self::heute(), 0, 7) . '-15 -1 month')) && $tag <= self::heute();
    }

    /**
     * Zweite Person für die eigene Zeit: Auch wer das Recht „zeiten“ hat, ändert die eigene Zeit dann nur wie alle anderen – sofort im Rahmen
     * von „ohne Freigabe“, sonst als Antrag, den eine andere Person freigibt. $ma = Akte, um die es geht; $eigene = Akte der handelnden Person.
     */
    public static function zweitePerson(int $ma, int $eigene): bool {
        return $eigene > 0 && $ma === $eigene && self::einstellung('zeit_zweite') === '1';
    }

    /** Gilt eine eigene Korrektur für diesen Tag sofort (Einstellung „ohne Freigabe“)? Sonst wird sie ein Antrag. */
    public static function ohneAntrag(string $tag): bool {
        if (!self::selbstErlaubt($tag)) return false;
        $heute = self::heute();
        return match (self::einstellung('zeit_frei')) { 'tag' => $tag === $heute, 'woche' => $tag >= self::montag($heute), 'monat' => substr($tag, 0, 7) === substr($heute, 0, 7), 'immer' => true, default => false };
    }

    /** Prüft Kommen, Gehen und Pausen eines Tages; liefert [kommt, geht, pausen[[von,bis]]]. */
    private static function pruefen(array $d, string $tag, bool $offenErlaubt): array {
        $kommt = self::uhrzeit($d['kommt'] ?? '', $tag, 'Kommen');
        $geht = self::uhrzeit($d['geht'] ?? '', $tag, 'Gehen', $offenErlaubt);
        // Über Mitternacht: dieselbe Uhrzeit am nächsten Kalendertag (nicht „plus 24 Stunden“ – in der Nacht der Zeitumstellung wäre das eine Stunde daneben).
        $morgen = self::plus($tag, 1);
        if ($geht > 0 && $geht <= $kommt) $geht = self::uhrzeit($d['geht'] ?? '', $morgen, 'Gehen');
        if ($geht > 0 && $geht - $kommt > self::LAENGE_MAX) throw new InvalidArgumentException('Zwischen Kommen und Gehen liegen mehr als 16 Stunden. Bitte die Uhrzeiten prüfen.');
        if ($kommt > self::jetzt() + 60 || $geht > self::jetzt() + self::UMKLEIDE_MAX * 60 + 60) throw new InvalidArgumentException('Die Zeit liegt in der Zukunft.');
        $pausen = [];
        $text = is_string($d['pausen'] ?? null) ? trim($d['pausen']) : '';
        if (mb_strlen($text) > 200) throw new InvalidArgumentException('Pausen: zu lang.');
        foreach (array_filter(array_map('trim', preg_split('/[,;\n]+/', $text) ?: []), fn($t) => $t !== '') as $teil) {
            if (!preg_match('/^(\d{1,2}[:.]\d{2})\s*(?:-|–|bis)\s*(\d{1,2}[:.]\d{2})$/uD', $teil, $x)) throw new InvalidArgumentException('Pausen: bitte so eintragen: 12:00-12:30 (mehrere mit Komma).');
            $a = self::uhrzeit($x[1], $tag, 'Pause');
            $b = self::uhrzeit($x[2], $tag, 'Pause');
            if ($a < $kommt) { $a = self::uhrzeit($x[1], $morgen, 'Pause'); $b = self::uhrzeit($x[2], $morgen, 'Pause'); }
            if ($b <= $a) $b = self::uhrzeit($x[2], self::plus(date('Y-m-d', $a), 1), 'Pause');
            if ($geht === 0) throw new InvalidArgumentException('Pausen lassen sich erst eintragen, wenn „Gehen“ feststeht.');
            if ($a < $kommt || $b > $geht) throw new InvalidArgumentException('Die Pause ' . $x[1] . '–' . $x[2] . ' liegt nicht zwischen Kommen und Gehen.');
            $pausen[] = [$a, $b];
        }
        usort($pausen, fn($x, $y) => $x[0] <=> $y[0]);
        for ($i = 1; $i < count($pausen); $i++) if ($pausen[$i][0] < $pausen[$i - 1][1]) throw new InvalidArgumentException('Die Pausen überschneiden sich.');
        return [$kommt, $geht, $pausen];
    }

    private static function grund(mixed $w): string {
        $g = Personal::zeile($w, 'Grund', 200, true);
        if (mb_strlen($g) < 3) throw new InvalidArgumentException('Bitte kurz den Grund angeben (wird im Protokoll gespeichert).');
        return $g;
    }

    private static function frei(int $ma, int $kommt, int $geht, int $ausser): void {
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND id <> ? AND kommt < CAST(? AS INTEGER) AND (CASE WHEN geht = 0 THEN kommt + 60 ELSE geht END) > CAST(? AS INTEGER)');   // PDO bindet als Text: ohne CAST vergleicht SQLite den Ausdruck falsch
        $st->execute([$ma, $ausser, $geht ?: $kommt + 60, $kommt]);
        if ((int)$st->fetchColumn() > 0) throw new InvalidArgumentException('In dieser Zeit gibt es schon einen anderen Eintrag.');
    }

    private static function protokoll(int $eintrag, int $ma, string $tag, array $wer, string $art, string $grund, string $vorher, string $nachher): void {
        Kette::anhaengen('zeit_aenderungen', ['eintrag' => $eintrag, 'mitarbeiter' => $ma, 'tag' => $tag, 'wann' => self::jetzt(), 'login' => $wer['login'], 'name' => $wer['name'], 'art' => $art, 'grund' => $grund, 'vorher' => $vorher, 'nachher' => $nachher]);
    }

    private static function pausenSchreiben(int $id, array $pausen): void {
        self::pdo()->prepare('DELETE FROM pausen WHERE zeit = ?')->execute([$id]);
        $st = self::pdo()->prepare('INSERT INTO pausen (zeit, von, bis) VALUES (?, ?, ?)');
        foreach ($pausen as [$a, $b]) $st->execute([$id, $a, $b]);
    }

    /**
     * Eintrag korrigieren. $leitung: Recht „zeiten“; sonst nur der eigene Eintrag ($eigene = Akte der Person) im erlaubten Zeitraum.
     * „Pflichtpause nicht ergänzen“ darf nur die Leitung setzen.
     */
    public static function aendern(int $id, array $d, array $wer, bool $leitung, int $eigene = 0): int {
        $e = self::eintrag($id);
        if (!$e || $e['geloescht'] === 1) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!$leitung && ($e['mitarbeiter'] !== $eigene || !self::selbstErlaubt($e['tag']))) throw new InvalidArgumentException('Diesen Eintrag dürfen Sie nicht ändern. Bitte an die Praxisleitung wenden.');
        Abschluss::gesperrt($e['mitarbeiter'], $e['tag']);
        $grund = self::grund($d['grund'] ?? '');
        $laeuft = $e['geht'] === 0 && $e['kommt'] >= self::jetzt() - self::OFFEN_MAX;
        [$kommt, $geht, $pausen] = self::pruefen($d, $e['tag'], $laeuft);
        self::frei($e['mitarbeiter'], $kommt, $geht, $id);
        $frei = $leitung ? (($d['pause_frei'] ?? '') === '1' ? 1 : 0) : $e['pause_frei'];
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('UPDATE zeiten SET kommt = ?, geht = ?, pause_frei = ?, geaendert = geaendert + 1 WHERE id = ?')->execute([$kommt, $geht, $frei, $id]);
        if ($geht > 0 || $pausen) self::pausenSchreiben($id, $pausen);
        self::protokoll($id, $e['mitarbeiter'], $e['tag'], $wer, 'aendern', $grund, self::fassung($e), self::fassung((array)self::eintrag($id)));
        $p->commit();
        Abschluss::geaendert($e['mitarbeiter'], $e['tag']);
        return $e['mitarbeiter'];
    }

    /** Vergessenen Tag nachtragen. */
    public static function nachtragen(int $ma, array $d, array $wer, bool $leitung, int $eigene = 0): int {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $tag = Personal::datum($d['tag'] ?? '', 'Tag', false);
        if ($tag > self::heute()) throw new InvalidArgumentException('Der Tag liegt in der Zukunft.');
        if (!$leitung && ($ma !== $eigene || !self::selbstErlaubt($tag))) throw new InvalidArgumentException('Für diesen Tag dürfen Sie nichts nachtragen. Bitte an die Praxisleitung wenden.');
        Abschluss::gesperrt($ma, $tag);
        $grund = self::grund($d['grund'] ?? '');
        [$kommt, $geht, $pausen] = self::pruefen($d, $tag, false);
        self::frei($ma, $kommt, $geht, 0);
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('INSERT INTO zeiten (mitarbeiter, tag, kommt, geht, quelle, quelle_geht, pause_frei, erstellt) VALUES (?, ?, ?, ?, \'nachtrag\', \'nachtrag\', ?, ?)')
            ->execute([$ma, $tag, $kommt, $geht, $leitung && ($d['pause_frei'] ?? '') === '1' ? 1 : 0, self::jetzt()]);
        $id = (int)$p->lastInsertId();
        self::pausenSchreiben($id, $pausen);
        self::protokoll($id, $ma, $tag, $wer, 'nachtrag', $grund, '', self::fassung((array)self::eintrag($id)));
        $p->commit();
        Abschluss::geaendert($ma, $tag);
        return $id;
    }

    /** Eintrag streichen: Er bleibt mit dem Grund im Protokoll, zählt aber nicht mehr. */
    public static function loeschen(int $id, mixed $grund, array $wer, bool $leitung, int $eigene = 0): int {
        $e = self::eintrag($id);
        if (!$e || $e['geloescht'] === 1) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
        if (!$leitung && ($e['mitarbeiter'] !== $eigene || !self::selbstErlaubt($e['tag']))) throw new InvalidArgumentException('Diesen Eintrag dürfen Sie nicht löschen. Bitte an die Praxisleitung wenden.');
        Abschluss::gesperrt($e['mitarbeiter'], $e['tag']);
        $grund = self::grund($grund);
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('UPDATE zeiten SET geloescht = 1 WHERE id = ?')->execute([$id]);
        self::protokoll($id, $e['mitarbeiter'], $e['tag'], $wer, 'loeschen', $grund, self::fassung($e), '');
        $p->commit();
        Abschluss::geaendert($e['mitarbeiter'], $e['tag']);
        return $e['mitarbeiter'];
    }

    // ---- Korrektur beantragen und freigeben -----------------------------------------------------------------------------------
    // Wer das Recht „zeiten“ nicht hat, ändert die eigene Zeit nicht selbst: Die Korrektur wird ein Antrag und gilt erst mit der Freigabe.

    public const GRUND_ANTRAG = 140;   // damit „freigegeben von …“ noch ins Protokoll passt

    /**
     * Korrektur der eigenen Zeit beantragen. $art: aendern | nachtragen | loeschen. Geprüft wird wie beim Speichern; geändert wird nichts.
     * $immer: Antrag für jeden Tag möglich (eigene Zeit von jemandem mit dem Recht „zeiten“, siehe zweitePerson).
     * @return int Nummer des Antrags
     */
    public static function beantragen(string $art, int $id, array $d, array $wer, int $eigene, bool $immer = false): int {
        $verboten = 'Für diesen Tag können Sie keine Korrektur beantragen. Bitte an die Praxisleitung wenden.';
        $m = $eigene > 0 ? Personal::mitarbeiter($eigene) : null;
        if (!$m) throw new InvalidArgumentException('Mit Ihrem Konto ist keine Personalakte verknüpft.');
        $grund = self::grund($d['grund'] ?? '');
        if (mb_strlen($grund) > self::GRUND_ANTRAG) throw new InvalidArgumentException('Grund: höchstens ' . self::GRUND_ANTRAG . ' Zeichen.');
        $daten = [];
        $vorher = $nachher = '';
        if ($art === 'nachtragen') {
            $tag = Personal::datum($d['tag'] ?? '', 'Tag', false);
            if ($tag > self::heute()) throw new InvalidArgumentException('Der Tag liegt in der Zukunft.');
            if (!$immer && !self::selbstErlaubt($tag)) throw new InvalidArgumentException($verboten);
            Abschluss::gesperrt($eigene, $tag);
            [$kommt, $geht, $pausen] = self::pruefen($d, $tag, false);
            self::frei($eigene, $kommt, $geht, 0);
            $id = 0;
        } else {
            $e = self::eintrag($id);
            if (!$e || $e['geloescht'] === 1) throw new InvalidArgumentException('Diesen Eintrag gibt es nicht mehr.');
            if ($e['mitarbeiter'] !== $eigene || (!$immer && !self::selbstErlaubt($e['tag']))) throw new InvalidArgumentException($verboten);
            Abschluss::gesperrt($eigene, $e['tag']);
            $st = self::pdo()->prepare('SELECT COUNT(*) FROM zeit_antraege WHERE eintrag = ? AND status = \'offen\'');
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) throw new InvalidArgumentException('Für diesen Eintrag wartet schon eine Korrektur auf die Freigabe. Sie können sie zurückziehen und neu stellen.');
            $tag = $e['tag'];
            $vorher = self::fassung($e);
            if ($art === 'aendern') {
                [$kommt, $geht, $pausen] = self::pruefen($d, $tag, $e['geht'] === 0 && $e['kommt'] >= self::jetzt() - self::OFFEN_MAX);
                self::frei($eigene, $kommt, $geht, $id);
            } elseif ($art !== 'loeschen') throw new InvalidArgumentException('Unbekannte Aktion.');
        }
        if ($art !== 'loeschen') {
            $daten = ['tag' => $tag, 'kommt' => trim((string)$d['kommt']), 'geht' => is_string($d['geht'] ?? null) ? trim($d['geht']) : '', 'pausen' => is_string($d['pausen'] ?? null) ? trim($d['pausen']) : ''];
            $nachher = self::fassung(['kommt' => $kommt, 'geht' => $geht, 'pausen' => array_map(fn($p) => ['von' => $p[0], 'bis' => $p[1]], $pausen), 'pause_frei' => $art === 'aendern' ? $e['pause_frei'] : 0]);
            if ($nachher === $vorher) throw new InvalidArgumentException('Die Zeiten sind unverändert.');
        }
        self::pdo()->prepare('INSERT INTO zeit_antraege (mitarbeiter, eintrag, art, tag, daten, vorher, nachher, grund, erstellt, login, name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$eigene, $id, $art, $tag, json_encode($daten, JSON_UNESCAPED_UNICODE), $vorher, $nachher, $grund, self::jetzt(), $wer['login'], $wer['name']]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function antrag(int $id): ?array {
        $st = self::pdo()->prepare('SELECT a.*, trim(m.vorname || \' \' || m.nachname) AS ma_name FROM zeit_antraege a JOIN mitarbeiter m ON m.id = a.mitarbeiter WHERE a.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Alle Korrekturen, die auf die Freigabe warten (älteste zuerst). */
    public static function antraegeOffen(): array {
        return self::pdo()->query('SELECT a.*, trim(m.vorname || \' \' || m.nachname) AS ma_name FROM zeit_antraege a JOIN mitarbeiter m ON m.id = a.mitarbeiter WHERE a.status = \'offen\' ORDER BY a.erstellt, a.id')->fetchAll();
    }

    /** Wartende und abgelehnte Korrekturen einer Person für Tage im Zeitraum. */
    public static function antraegeVon(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT a.*, trim(m.vorname || \' \' || m.nachname) AS ma_name FROM zeit_antraege a JOIN mitarbeiter m ON m.id = a.mitarbeiter WHERE a.mitarbeiter = ? AND a.tag >= ? AND a.tag <= ? AND a.status IN (\'offen\', \'abgelehnt\') ORDER BY a.tag, a.id');
        $st->execute([$ma, $von, $bis]);
        return $st->fetchAll();
    }

    /** Die Person zieht ihre wartende Korrektur zurück. */
    public static function antragZurueck(int $id, int $eigene): void {
        $a = self::antrag($id);
        if (!$a || (int)$a['mitarbeiter'] !== $eigene || $a['status'] !== 'offen') throw new InvalidArgumentException('Diese Korrektur wartet nicht mehr auf die Freigabe.');
        self::pdo()->prepare('DELETE FROM zeit_antraege WHERE id = ?')->execute([$id]);
    }

    /**
     * Freigeben (die Korrektur wird jetzt eingetragen, im Protokoll stehen Antragsteller, Grund und wer freigegeben hat) oder ablehnen.
     * Nur mit dem Recht „zeiten“ aufrufen. Eigene Anträge gibt niemand selbst frei.
     */
    public static function antragEntscheiden(int $id, bool $ja, array $wer, mixed $bemerkung = ''): void {
        $a = self::antrag($id);
        if (!$a || $a['status'] !== 'offen') throw new InvalidArgumentException('Diese Korrektur wartet nicht mehr auf die Freigabe.');
        if ((string)$a['login'] === (string)$wer['login']) throw new InvalidArgumentException('Die eigene Korrektur kann nur eine andere Person freigeben.');
        $bemerkung = Personal::zeile($bemerkung, 'Bemerkung', 200, true);
        if ($ja) {
            $d = (array)json_decode((string)$a['daten'], true) + ['grund' => $a['grund'] . ' · freigegeben von ' . mb_substr((string)$wer['name'], 0, 40)];
            $als = ['login' => (string)$a['login'], 'name' => (string)$a['name']];
            if ($a['art'] === 'nachtragen') self::nachtragen((int)$a['mitarbeiter'], $d, $als, true);
            else {
                $e = self::eintrag((int)$a['eintrag']);
                if (!$e || $e['geloescht'] === 1) throw new InvalidArgumentException('Den Eintrag gibt es nicht mehr. Bitte die Korrektur ablehnen.');
                if (self::fassung($e) !== (string)$a['vorher']) throw new InvalidArgumentException('Der Eintrag wurde inzwischen geändert. Bitte die Korrektur ablehnen; sie kann neu gestellt werden.');
                if ($a['art'] === 'loeschen') self::loeschen((int)$a['eintrag'], $d['grund'], $als, true);
                else self::aendern((int)$a['eintrag'], $d + ['pause_frei' => $e['pause_frei'] === 1 ? '1' : ''], $als, true);
            }
        }
        self::pdo()->prepare('UPDATE zeit_antraege SET status = ?, entschieden = ?, von_name = ?, bemerkung = ?, gesehen = ? WHERE id = ?')->execute([$ja ? 'genehmigt' : 'abgelehnt', self::jetzt(), (string)$wer['name'], $bemerkung, $ja ? 1 : 0, $id]);
    }

    /** Abgelehnte Korrekturen, die die Person noch nicht gesehen hat; mit $gesehen = true abhaken. */
    public static function antraegeAbgelehnt(int $ma, bool $gesehen = false): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_antraege WHERE mitarbeiter = ? AND status = \'abgelehnt\' AND gesehen = 0 ORDER BY tag');
        $st->execute([$ma]);
        $alle = $st->fetchAll();
        if ($gesehen && $alle) self::pdo()->prepare('UPDATE zeit_antraege SET gesehen = 1 WHERE mitarbeiter = ? AND status = \'abgelehnt\'')->execute([$ma]);
        return $alle;
    }

    /** Änderungsprotokoll einer Person im Zeitraum, neueste zuerst. */
    public static function aenderungen(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_aenderungen WHERE mitarbeiter = ? AND tag >= ? AND tag <= ? ORDER BY wann DESC, id DESC');
        $st->execute([$ma, $von, $bis]);
        return $st->fetchAll();
    }

    public static function teilnahme(int $ma, bool $an, array $wer): void {
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if (((int)$m['zeit'] === 1) === $an) return;
        self::pdo()->prepare('UPDATE mitarbeiter SET zeit = ? WHERE id = ?')->execute([$an ? 1 : 0, $ma]);
        Personal::merken($ma, $wer, $an ? 'Zeiterfassung eingeschaltet' : 'Zeiterfassung ausgeschaltet');
    }

    // ---- Auswertung fürs Lohnbüro --------------------------------------------------------------------------------------------

    public const ROH_ARTEN = ['kommt' => 'Kommen', 'geht' => 'Gehen', 'pause' => 'Pause beginnt', 'weiter' => 'Pause endet'];
    public const AENDERUNG_ARTEN = ['aendern' => 'geändert', 'nachtrag' => 'nachgetragen', 'loeschen' => 'gestrichen'];

    /** Rohbuchungen (Augenblick des Stempelns) im Zeitraum, älteste zuerst; $ma = 0: alle Personen. */
    public static function rohbuchungen(int $ma, string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_roh WHERE zeit >= ? AND zeit < ?' . ($ma > 0 ? ' AND mitarbeiter = ' . $ma : '') . ' ORDER BY zeit, id');
        $st->execute([(int)strtotime($von . ' 00:00:00'), (int)strtotime($bis . ' 00:00:00 +1 day')]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Rohbuchungen zu einem Eintrag. */
    public static function rohZuEintrag(int $eintrag): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_roh WHERE eintrag = ? ORDER BY zeit, id');
        $st->execute([$eintrag]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Änderungsprotokoll aller Personen im Zeitraum (nach dem Tag des Eintrags), neueste zuerst. */
    public static function aenderungenAlle(string $von, string $bis): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_aenderungen WHERE tag >= ? AND tag <= ? ORDER BY wann DESC, id DESC');
        $st->execute([$von, $bis]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Namen zu den Nummern der Akten, auch gelöschter (für Protokoll und Rohbuchungen). @return array<int,array{name:string,nummer:string,geloescht:bool}> */
    public static function personenNamen(): array {
        $o = [];
        foreach (self::pdo()->query('SELECT id, name, nummer FROM zeit_personen') as $z) $o[(int)$z['id']] = ['name' => (string)$z['name'], 'nummer' => (string)$z['nummer'], 'geloescht' => true];
        foreach (self::pdo()->query("SELECT id, TRIM(vorname || ' ' || nachname) AS name, personalnr AS nummer FROM mitarbeiter") as $z) $o[(int)$z['id']] = ['name' => (string)$z['name'], 'nummer' => (string)$z['nummer'], 'geloescht' => false];
        return $o;
    }

    private static function csvText(array $zeilen): string {
        $zelle = static function (string $t): string {
            if ($t !== '' && str_contains("=+-@\t\r", $t[0]) && !preg_match('/^-?[0-9]+(,[0-9]+)?$/D', $t)) $t = "'" . $t;   // keine Formeln aus Namen oder Gründen
            return '"' . str_replace('"', '""', $t) . '"';
        };
        return "\xEF\xBB\xBF" . implode("\r\n", array_map(static fn(array $z) => implode(';', array_map($zelle, array_map('strval', $z))), $zeilen)) . "\r\n";
    }

    /** Rohbuchungen eines Monats als CSV: jeder Stempel mit Sekunde, Quelle und Prüfwert. $nur: nur diese Akte. */
    public static function rohCsv(string $monat, ?int $nur = null): string {
        $namen = self::personenNamen();
        $zeilen = [['Nr.', 'Personalnummer', 'Name', 'Datum', 'Uhrzeit', 'Buchung', 'Quelle', 'Herkunft', 'Eintrag', 'Prüfwert']];
        foreach (self::rohbuchungen($nur ?? 0, $monat . '-01', date('Y-m-t', (int)strtotime($monat . '-01 12:00:00'))) as $z) {
            $n = $namen[(int)$z['mitarbeiter']] ?? ['name' => 'Akte ' . (int)$z['mitarbeiter'], 'nummer' => ''];
            $zeilen[] = [$z['id'], $n['nummer'], $n['name'], date('d.m.Y', (int)$z['zeit']), date('H:i:s', (int)$z['zeit']), self::ROH_ARTEN[$z['art']] ?? $z['art'], self::QUELLEN[$z['quelle']] ?? '',
                $z['herkunft'] === 'stempel' ? 'gestempelt' : 'übernommen (vor Einführung der Rohbuchungen)', $z['eintrag'], $z['kette']];
        }
        return self::csvText($zeilen);
    }

    /** Änderungsprotokoll eines Monats als CSV (alle Personen oder eine). */
    public static function protokollCsv(string $monat, ?int $nur = null): string {
        $namen = self::personenNamen();
        $zeilen = [['Nr.', 'Personalnummer', 'Name', 'Tag des Eintrags', 'Was', 'Vorher', 'Nachher', 'Grund', 'Geändert von', 'Geändert am', 'Eintrag', 'Prüfwert']];
        foreach (array_reverse(self::aenderungenAlle($monat . '-01', date('Y-m-t', (int)strtotime($monat . '-01 12:00:00')))) as $z) {
            if ($nur !== null && (int)$z['mitarbeiter'] !== $nur) continue;
            $n = $namen[(int)$z['mitarbeiter']] ?? ['name' => 'Akte ' . (int)$z['mitarbeiter'], 'nummer' => ''];
            $zeilen[] = [$z['id'], $n['nummer'], $n['name'], Personal::d((string)$z['tag']), self::AENDERUNG_ARTEN[$z['art']] ?? $z['art'], $z['vorher'], $z['nachher'], $z['grund'], $z['name'], date('d.m.Y H:i:s', (int)$z['wann']), $z['eintrag'], $z['kette']];
        }
        return self::csvText($zeilen);
    }

    /** Monat als CSV (Semikolon, mit BOM für Tabellenprogramme). $nur: nur diese Akte. */
    public static function csv(string $monat, ?int $nur = null): string {
        $von = $monat . '-01';
        $bis = date('Y-m-t', (int)strtotime($von . ' 12:00:00'));
        $zelle = static function (string $t): string {
            if ($t !== '' && str_contains("=+-@\t\r", $t[0]) && !preg_match('/^-?[0-9]+(,[0-9]+)?$/D', $t)) $t = "'" . $t;   // keine Formeln aus Namen oder Hinweisen
            return '"' . str_replace('"', '""', $t) . '"';
        };
        $zeilen = [['Personalnummer', 'Name', 'Datum', 'Wochentag', 'Kommen', 'Gehen', 'Pause gestempelt (Min.)', 'Pause ergänzt (Min.)', 'Außerhalb des Rahmens nicht gewertet (Min.)', 'Arbeitszeit (Std.:Min.)', 'Arbeitszeit (Stunden)', 'Hinweise']];
        foreach (Personal::liste(null, $bis) as $m) {
            if ($nur !== null && (int)$m['id'] !== $nur) continue;
            $summe = 0;
            $tage = self::tage($m, $von, $bis);
            foreach ($tage as $tag => $t) {
                $summe += $t['netto'];
                $zeilen[] = [$m['personalnr'], $m['name'], Personal::d($tag), self::wochentag($tag), self::uhr($t['von']), self::uhr($t['bis']), (string)$t['pause'], (string)$t['ergaenzt'], (string)$t['offen'], self::hm($t['netto']),
                    number_format($t['netto'] / 60, 2, ',', ''), implode(', ', array_column($t['warn'], 1))];
            }
            if ($tage) $zeilen[] = [$m['personalnr'], $m['name'], 'Summe ' . self::monatText($monat), '', '', '', '', '', '', self::hm($summe), number_format($summe / 60, 2, ',', ''), ''];
        }
        return "\xEF\xBB\xBF" . implode("\r\n", array_map(fn($z) => implode(';', array_map($zelle, $z)), $zeilen)) . "\r\n";
    }
}
