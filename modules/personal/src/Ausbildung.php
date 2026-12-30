<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Ausbildungsweg: ein Plan für alle Auszubildenden (Bereiche mit Zeitraum in Halbjahren, darin Kompetenzen) und je Person die abgezeichneten Stufen.
 * Jede Abzeichnung ist eine eigene Zeile mit Name und Zeit; der Stand ist die jüngste. GRUND ist nur ein Vorschlag: Abzeichnen geht erst, wenn die Praxis den Plan übernommen hat.
 */
final class Ausbildung {
    public const STUFEN = [0 => 'noch nicht begonnen', 1 => 'gezeigt', 2 => 'mit Hilfe', 3 => 'unter Aufsicht', 4 => 'selbstständig'];
    public const HALBJAHRE = 6;
    public const MAX_BEREICHE = 20;
    public const MAX_JE = 30;
    /** Eigener Vorschlag für eine Hausarztpraxis, kein Auszug aus der Ausbildungsordnung: [Bereich, von Halbjahr, bis Halbjahr, Kompetenzen]. */
    public const GRUND = [
        ['Praxis, Schweigepflicht und Datenschutz', 1, 1, ['Aufbau der Praxis und Zuständigkeiten erklären', 'Schweigepflicht am Empfang und am Telefon einhalten', 'Daten am Bildschirm und auf Papier schützen', 'Verhalten bei Notfall, Brand und Unfall']],
        ['Hygiene und Arbeitsschutz', 1, 3, ['Hände desinfizieren und Schutzkleidung tragen', 'Flächen und Räume nach Plan reinigen', 'Instrumente aufbereiten', 'Abfälle trennen, Spitzes sicher entsorgen', 'Nadelstich melden']],
        ['Empfang und Telefon', 1, 3, ['Patienten empfangen und anmelden', 'Karte einlesen und Stammdaten prüfen', 'Anrufe annehmen und weitergeben', 'Dringendes erkennen und sofort melden', 'Termine vergeben', 'Mit schwierigen Situationen umgehen']],
        ['Verwaltung und Schriftverkehr', 2, 4, ['Post und Befunde zuordnen', 'Rezepte und Überweisungen vorbereiten', 'Bescheinigungen vorbereiten', 'Verbrauchsmaterial bestellen und Bestand prüfen']],
        ['Labor und Blutentnahme', 2, 4, ['Venöse Blutentnahme', 'Kapillare Blutentnahme', 'Proben beschriften und versenden', 'Blutzucker messen, Qualitätskontrolle', 'Urin mit Streifen untersuchen', 'Laborwerte zuordnen, Auffälliges melden']],
        ['Assistenz bei Untersuchung und Behandlung', 2, 5, ['Blutdruck, Puls, Temperatur und Gewicht messen', 'Untersuchungsraum vorbereiten', 'Bei Untersuchungen assistieren', 'Injektionen vorbereiten', 'Impfungen vorbereiten und dokumentieren', 'Verbände anlegen und wechseln']],
        ['EKG und Lungenfunktion', 3, 5, ['Ruhe-EKG schreiben', 'Langzeit-EKG und Langzeit-Blutdruck anlegen', 'Lungenfunktion messen', 'Geräte pflegen und Störungen melden']],
        ['Abrechnung', 3, 6, ['Hausärztliche Ziffern eintragen', 'Vorsorge und Impfungen abrechnen', 'Hausarztverträge und Chronikerprogramme abrechnen', 'Privatrechnung vorbereiten', 'Quartalsabrechnung prüfen']],
        ['Vorsorge, Chroniker und Beratung', 4, 6, ['An Vorsorge und Impfungen erinnern', 'Wiedervorstellungen planen', 'Blutzuckermessung zu Hause erklären', 'Hausbesuch vorbereiten und begleiten']],
        ['Prüfungsvorbereitung', 5, 6, ['Praxisablauf eines Falls von Anfang bis Ende', 'Notfallübung', 'Offene Themen aus der Berufsschule']],
    ];

    private static function pdo(): \PDO { return Speicher::pdo(); }

    // ---- Plan der Praxis -----------------------------------------------------------------------------------------------------

    /** @return list<array{id:int,name:string,von:int,bis:int,k:list<array{id:int,name:string}>}> */
    public static function plan(): array {
        $r = [];
        foreach (self::pdo()->query('SELECT id, name, von, bis FROM ausbildung_bereiche ORDER BY von, bis, id')->fetchAll() as $b) $r[(int)$b['id']] = ['id' => (int)$b['id'], 'name' => (string)$b['name'], 'von' => (int)$b['von'], 'bis' => (int)$b['bis'], 'k' => []];
        foreach (self::pdo()->query('SELECT id, bereich, name FROM ausbildung_kompetenzen ORDER BY id')->fetchAll() as $k) if (isset($r[(int)$k['bereich']])) $r[(int)$k['bereich']]['k'][] = ['id' => (int)$k['id'], 'name' => (string)$k['name']];
        return array_values($r);
    }

    public static function uebernommen(): bool { return Speicher::einstellung('ausbildung_plan') === '1'; }
    public static function uebernehmen(): void { Speicher::einstellen('ausbildung_plan', '1'); }

    /** Prüfsumme eines Bereichs, wie ihn das Formular zeigt (Eintrag aus {@see plan}); es schickt sie als „vorher“ mit. */
    public static function vorher(array $b): string { return substr(hash('sha256', (string)json_encode([$b['name'], $b['von'], $b['bis'], $b['k']])), 0, 32); }

    /** Bereich mit allen Kompetenzen speichern: k = [Nummer => Text] (leer = entfernen), neu = eine Kompetenz je Zeile. @return int Nummer des Bereichs */
    public static function bereichSpeichern(int $id, array $d): int {
        $name = Personal::zeile($d['name'] ?? '', 'Bereich', 80);
        $hj = static fn(mixed $w): int => is_string($w) && preg_match('/^[1-6]$/D', $w) ? (int)$w : throw new InvalidArgumentException('Bitte das Halbjahr wählen.');
        [$von, $bis] = [$hj($d['von'] ?? ''), $hj($d['bis'] ?? '')];
        if ($bis < $von) throw new InvalidArgumentException('Das Ende liegt vor dem Beginn.');
        $neu = [];
        foreach (explode("\n", Personal::text($d['neu'] ?? '', 'Weitere Kompetenzen', 4000)) as $z) if (trim($z) !== '') $neu[] = Personal::zeile($z, 'Kompetenz', 120);
        return Speicher::gesperrt(static function () use ($id, $name, $von, $bis, $neu, $d): int {
            $p = self::pdo();
            if ($id > 0) {
                $alt = array_values(array_filter(self::plan(), static fn(array $b): bool => $b['id'] === $id))[0] ?? throw new InvalidArgumentException('Diesen Bereich gibt es nicht mehr.');
                if (!is_string($d['vorher'] ?? null) || !hash_equals(self::vorher($alt), $d['vorher'])) throw new InvalidArgumentException('Nicht gespeichert: Der Bereich wurde inzwischen geändert. Ihre Eingaben stehen noch hier. Bitte kopieren, was Sie brauchen, die Seite neu öffnen und dort ergänzen.');
                $st = $p->prepare('UPDATE ausbildung_bereiche SET name = ?, von = ?, bis = ? WHERE id = ?');
                $st->execute([$name, $von, $bis, $id]);
            } else {
                if ((int)$p->query('SELECT COUNT(*) FROM ausbildung_bereiche')->fetchColumn() >= self::MAX_BEREICHE) throw new InvalidArgumentException('Höchstens ' . self::MAX_BEREICHE . ' Bereiche.');
                $p->prepare('INSERT INTO ausbildung_bereiche (name, von, bis) VALUES (?, ?, ?)')->execute([$name, $von, $bis]);
                $id = (int)$p->lastInsertId();
            }
            $da = $p->query('SELECT id, name FROM ausbildung_kompetenzen WHERE bereich = ' . $id)->fetchAll(\PDO::FETCH_KEY_PAIR);
            foreach (is_array($d['k'] ?? null) ? $d['k'] : [] as $nr => $text) {
                if (!isset($da[$nr])) continue;
                $text = Personal::zeile($text, 'Kompetenz', 120, true);
                if ($text === '') { self::kompetenzWeg((int)$nr, (string)$da[$nr]); unset($da[$nr]); }
                elseif ($text !== $da[$nr]) $p->prepare('UPDATE ausbildung_kompetenzen SET name = ? WHERE id = ?')->execute([$text, (int)$nr]);
            }
            if (count($da) + count($neu) > self::MAX_JE) throw new InvalidArgumentException('Höchstens ' . self::MAX_JE . ' Kompetenzen je Bereich.');
            $st = $p->prepare('INSERT INTO ausbildung_kompetenzen (bereich, name) VALUES (?, ?)');
            foreach ($neu as $n) $st->execute([$id, $n]);
            return $id;
        });
    }

    /** Was bei irgendjemandem schon abgezeichnet ist, bleibt im Plan, auch nach dem Ende der Ausbildung: Mit der Kompetenz ginge der Nachweis verloren. */
    private static function kompetenzWeg(int $id, string $name): void {
        $st = self::pdo()->prepare('SELECT 1 FROM ausbildung_stufen WHERE kompetenz = ? LIMIT 1');
        $st->execute([$id]);
        if ($st->fetchColumn()) throw new InvalidArgumentException('„' . $name . '“ ist schon abgezeichnet und bleibt im Plan.');
        self::pdo()->prepare('DELETE FROM ausbildung_kompetenzen WHERE id = ?')->execute([$id]);
    }

    public static function bereichLoeschen(int $id): void {
        Speicher::gesperrt(static function () use ($id): void {
            foreach (self::pdo()->query('SELECT id, name FROM ausbildung_kompetenzen WHERE bereich = ' . $id)->fetchAll() as $k) self::kompetenzWeg((int)$k['id'], (string)$k['name']);
            self::pdo()->prepare('DELETE FROM ausbildung_bereiche WHERE id = ?')->execute([$id]);
        });
    }

    // ---- Personen und Stand --------------------------------------------------------------------------------------------------

    /** @return list<array> aktive Auszubildende */
    public static function azubis(): array { return array_values(array_filter(Personal::liste(true, Zeiten::heute()), static fn(array $m): bool => $m['art'] === 'azubi')); }

    public static function beginn(array $m): string { return (string)($m['ausbildung_ab'] ?? '') !== '' ? (string)$m['ausbildung_ab'] : (string)$m['eintritt']; }

    /** Abweichender Beginn der Ausbildung (Wechsel aus einer anderen Praxis); leer = Eintritt. */
    public static function beginnSetzen(int $ma, mixed $tag): void {
        $tag = Personal::datum($tag, 'Beginn der Ausbildung');
        self::azubi($ma);
        self::pdo()->prepare('UPDATE mitarbeiter SET ausbildung_ab = ? WHERE id = ?')->execute([$tag, $ma]);
    }

    private static function azubi(int $ma): array {
        $m = Personal::mitarbeiter($ma, Zeiten::heute());
        return $m && $m['art'] === 'azubi' && $m['aktiv'] ? $m : throw new InvalidArgumentException('Diese Person ist nicht in Ausbildung.');
    }

    /** Volle Monate seit dem Beginn; -1 = noch nicht begonnen oder ohne Datum. */
    private static function monate(array $m): int {
        $ab = self::beginn($m);
        $heute = Zeiten::heute();
        if ($ab === '' || $ab > $heute) return -1;
        return ((int)substr($heute, 0, 4) - (int)substr($ab, 0, 4)) * 12 + (int)substr($heute, 5, 2) - (int)substr($ab, 5, 2) - (substr($heute, 8, 2) < substr($ab, 8, 2) ? 1 : 0);
    }

    /** Laufendes Halbjahr 1–6; 0 = vor dem Beginn. Nach drei Jahren bleibt es das letzte. */
    public static function halbjahr(array $m): int { $n = self::monate($m); return $n < 0 ? 0 : min(self::HALBJAHRE, intdiv($n, 6) + 1); }

    /**
     * Stand einer Person nach dem Plan. stand je Bereich: fertig | spaeter | plan | hinter. „hinter“: Der Zeitraum ist vorbei und es fehlt etwas,
     * oder es sind weniger Stufen geschafft als drei Viertel dessen, was nach der verstrichenen Zeit zu erwarten wäre.
     * @return array{halbjahr:int,erreicht:int,zahl:int,bereiche:list<array>}
     */
    public static function stand(array $m): array {
        $st = self::pdo()->prepare('SELECT kompetenz, stufe, zeit, name FROM ausbildung_stufen WHERE mitarbeiter = ? ORDER BY id');
        $st->execute([(int)$m['id']]);
        $s = [];
        foreach ($st->fetchAll() as $z) $s[(int)$z['kompetenz']] = ['stufe' => (int)$z['stufe'], 'zeit' => (int)$z['zeit'], 'wer' => (string)$z['name']];
        $monate = self::monate($m);
        $hj = self::halbjahr($m);
        $o = ['halbjahr' => $hj, 'erreicht' => 0, 'zahl' => 0, 'bereiche' => []];
        foreach (self::plan() as $b) {
            foreach ($b['k'] as &$k) $k += $s[$k['id']] ?? ['stufe' => 0, 'zeit' => 0, 'wer' => ''];
            unset($k);
            $zahl = count($b['k']);
            $fertig = count(array_filter($b['k'], static fn(array $k): bool => $k['stufe'] === 4));
            $summe = array_sum(array_column($b['k'], 'stufe'));
            $dauer = ($b['bis'] - $b['von'] + 1) * 6;
            $um = max(0, min($dauer, $monate - ($b['von'] - 1) * 6));
            $b['stand'] = $zahl > 0 && $fertig === $zahl ? 'fertig' : ($hj < $b['von'] && $summe === 0 ? 'spaeter'
                : ($zahl > 0 && ($monate >= $b['bis'] * 6 || $summe < floor(0.75 * 4 * $zahl * $um / $dauer)) ? 'hinter' : 'plan'));
            $o['bereiche'][] = $b + ['erreicht' => $fertig, 'zahl' => $zahl];
            $o['erreicht'] += $fertig;
            $o['zahl'] += $zahl;
        }
        return $o;
    }

    /** Der Bereich, der als Nächstes dran ist: zuerst was hinter dem Plan liegt, dann was gerade läuft, dann das Spätere. */
    public static function naechster(array $stand): ?array {
        foreach (['hinter', 'plan', 'spaeter'] as $art) foreach ($stand['bereiche'] as $b) if ($b['stand'] === $art && $b['zahl'] > 0) return $b;
        return null;
    }

    // ---- Abzeichnen ----------------------------------------------------------------------------------------------------------

    /** Eine Stufe weiter. $war = die Stufe, die beim Klick zu sehen war: Ein Doppelklick oder ein zweites Gerät zeichnet nicht noch eine ab (dann false). */
    public static function abzeichnen(int $ma, int $kompetenz, int $war, array $wer): bool {
        if (!self::uebernommen()) throw new InvalidArgumentException('Bitte zuerst den Plan prüfen und übernehmen.');
        return self::schritt($ma, $kompetenz, $war, $wer, static function (int $ist, string $name) use ($ma, $kompetenz, $wer): void {
            if ($ist >= 4) throw new InvalidArgumentException('„' . $name . '“ ist schon abgeschlossen.');
            self::pdo()->prepare('INSERT INTO ausbildung_stufen (mitarbeiter, kompetenz, stufe, zeit, login, name) VALUES (?, ?, ?, ?, ?, ?)')->execute([$ma, $kompetenz, $ist + 1, Zeiten::jetzt(), (string)$wer['login'], (string)$wer['name']]);
            Personal::merken($ma, $wer, 'Ausbildung: „' . $name . '“ Stufe ' . ($ist + 1) . ' abgezeichnet');
        });
    }

    /** Die letzte Abzeichnung zurücknehmen; der Verlauf der Akte behält beides. */
    public static function zuruecknehmen(int $ma, int $kompetenz, int $war, array $wer): bool {
        return self::schritt($ma, $kompetenz, $war, $wer, static function (int $ist, string $name) use ($ma, $kompetenz, $wer): void {
            if ($ist < 1) throw new InvalidArgumentException('Hier ist nichts abgezeichnet.');
            self::pdo()->prepare('DELETE FROM ausbildung_stufen WHERE id = (SELECT MAX(id) FROM ausbildung_stufen WHERE mitarbeiter = ? AND kompetenz = ?)')->execute([$ma, $kompetenz]);
            Personal::merken($ma, $wer, 'Ausbildung: „' . $name . '“ Stufe ' . $ist . ' zurückgenommen');
        });
    }

    private static function schritt(int $ma, int $kompetenz, int $war, array $wer, callable $f): bool {
        return Speicher::gesperrt(static function () use ($ma, $kompetenz, $war, $wer, $f): bool {
            $m = self::azubi($ma);
            if ((string)$m['login'] !== '' && $m['login'] === $wer['login']) throw new InvalidArgumentException('Die eigene Ausbildung zeichnet jemand anderes ab.');
            $st = self::pdo()->prepare('SELECT name FROM ausbildung_kompetenzen WHERE id = ?');
            $st->execute([$kompetenz]);
            $name = $st->fetchColumn();
            if ($name === false) throw new InvalidArgumentException('Diese Kompetenz gibt es nicht mehr.');
            $st = self::pdo()->prepare('SELECT stufe FROM ausbildung_stufen WHERE mitarbeiter = ? AND kompetenz = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$ma, $kompetenz]);
            $ist = (int)$st->fetchColumn();
            if ($ist !== $war) return false;
            $f($ist, (string)$name);
            return true;
        });
    }
}
