<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Stundenkonto: gestempelte Zeit gegen das Soll aus dem Vertragsstand, ab einem Stichtag (Einstellung „konto_ab“).
 * Soll je Arbeitstag = Wochenstunden geteilt durch die Arbeitstage. Feiertage, Urlaub, Krankheit, Fortbildung und Berufsschule
 * senken das Soll des Tages (halber Urlaubstag: um die Hälfte); ein Freizeitausgleich (FZA) lässt es stehen – auch wenn die Person an dem Tag krank wird.
 * Wer an einem Krankheitstag teilweise gearbeitet hat, bekommt dafür keine Plusstunden: die gearbeitete Zeit zählt bis zum Soll des Tages. Der laufende Tag zählt noch nicht.
 * Startwerte, Auszahlungen und Korrekturen sind Buchungen mit Grund.
 */
final class Konto {
    private static function pdo(): \PDO { return Speicher::pdo(); }
    /** Art der Buchung → [Name, immer als Abzug buchen] */
    public const ARTEN = ['korrektur' => ['Korrektur', false], 'start' => ['Startwert', false], 'auszahlung' => ['Auszahlung (Überstunden bezahlt)', true], 'verfall' => ['Verfall (Stunden gestrichen)', true]];

    public static function ab(): string { return Speicher::einstellung('konto_ab', ''); }
    /** Eigenes Formular unter Einstellungen → Arbeitszeit; leer = kein Stundenkonto. */
    public static function abSpeichern(array $d): void {
        if (!is_string($d['konto_ab'] ?? null)) throw new InvalidArgumentException('Bitte den Tag eintragen oder leer lassen (kein Stundenkonto).');
        Speicher::einstellen('konto_ab', Personal::datum($d['konto_ab'], 'Stundenkonto führen ab'));
    }
    public static function an(): bool { return Zeiten::an() && self::ab() !== ''; }
    public static function fuer(array $m): bool { return self::an() && (int)$m['zeit'] === 1; }

    /** „+12:30“, „-3,5“, „8“ → Minuten */
    public static function minuten(mixed $w): int {
        $t = is_string($w) ? str_replace(['−', ' '], ['-', ''], trim($w)) : '';
        if (preg_match('/^([+-]?)([0-9]{1,3}):([0-5][0-9])$/D', $t, $m)) $min = (int)$m[2] * 60 + (int)$m[3];
        elseif (preg_match('/^([+-]?)([0-9]{1,3})(?:[.,]([0-9]{1,2}))?$/D', $t, $m)) $min = (int)round((float)($m[2] . '.' . ($m[3] ?? '0')) * 60);
        else throw new InvalidArgumentException('Stunden bitte als 12:30 oder 12,5 eintragen, mit Minus für einen Abzug.');
        if ($min === 0) throw new InvalidArgumentException('Bitte Stunden eintragen.');
        return $m[1] === '-' ? -$min : $min;
    }

    /** Vorzeichen immer zeigen: „+2:15“, „−0:30“, „0:00“ */
    public static function text(int $min): string { return ($min > 0 ? '+' : '') . Zeiten::hm($min); }

    /**
     * Ein Monat: Soll, Ist und Saldo in Minuten, nur Tage ab dem Stichtag und vor heute.
     * $vorrat (aus verlauf): schon geladene Tage und Abwesenheiten der Person, die diesen Monat enthalten.
     * @param array{tage:array<string,array<string,array>>, frei:list<array>}|null $vorrat Monat → Tag → Rechnung wie Zeiten::tage; Abwesenheiten wie Urlaub::liste
     * @return array{monat:string, soll:int, ist:int, saldo:int, tage:int}
     */
    public static function monat(array $m, string $monat, ?string $heute = null, ?array $vorrat = null): array {
        $heute ??= Zeiten::heute();
        $von = max($monat . '-01', self::ab(), (string)$m['eintritt']);
        $bis = min(date('Y-m-t', strtotime($monat . '-01 12:00:00')), Zeiten::plus($heute, -1), $m['austritt'] !== '' ? (string)$m['austritt'] : '9999-12-31');
        $out = ['monat' => $monat, 'soll' => 0, 'ist' => 0, 'saldo' => 0, 'tage' => 0];
        if (self::ab() === '' || $von > $bis) return $out;
        $tage = $vorrat ? $vorrat['tage'][$monat] ?? [] : Zeiten::tage($m, $von, $bis);
        $x = self::sollTage($m, $von, $bis, $tage, $vorrat['frei'] ?? null);
        $out['soll'] = $x['soll'];
        $out['tage'] = $x['tage'];
        foreach ($tage as $t) $out['ist'] += (int)$t['netto'];
        $out['saldo'] = $out['ist'] - $out['soll'];
        return $out;
    }

    /**
     * Soll im Zeitraum (höchstens ein Monat): Urlaub, Krankheit, Fortbildung, Berufsschule und Sonderurlaub senken das Soll des Tages, ein Freizeitausgleich nicht.
     * $tage = Zeiten::tage für denselben Zeitraum; $abwesend = genehmigte Abwesenheiten der Person, wenn sie schon geladen sind (dürfen über den Zeitraum hinausgehen).
     * @return array{soll:int, tage:int}
     */
    public static function sollTage(array $m, string $von, string $bis, array $tage, ?array $abwesend = null): array {
        $frei = $fza = $krank = [];
        foreach ($abwesend ?? Urlaub::liste((int)$m['id'], $von, $bis, ['genehmigt']) as $a) {
            for ($d = max((string)$a['von'], $von), $i = 0; $d <= min((string)$a['bis'], $bis) && $i < 400; $d = Zeiten::plus($d, 1), $i++) {
                $teil = $a['halb'] !== '' ? 0.5 : 1.0;
                if ($a['art'] === 'ausgleich') { $fza[$d] = $teil; continue; }
                if ($a['art'] === 'krank') $krank[$d] = true;
                $frei[$d] = max($frei[$d] ?? 0.0, $teil);   // krank über einem halben Urlaubstag: der ganze Tag
            }
        }
        // Krank während eines Freizeitausgleichs: Der Ausgleich bleibt verbraucht, das Soll dieses (halben) Tages bleibt stehen.
        foreach ($fza as $d => $teil) if (isset($krank[$d])) $frei[$d] = 1.0 - $teil;
        $out = ['soll' => 0, 'tage' => 0];
        for ($d = $von, $i = 0; $d <= $bis && $i < 40; $d = Zeiten::plus($d, 1), $i++) {
            $soll = Urlaub::soll($m, $d);
            if ($soll <= 0) continue;
            $rest = (int)round($soll * (1 - ($frei[$d] ?? 0.0)));
            // Krank an einem Tag, an dem auch gearbeitet wurde: Die gearbeitete Zeit füllt das Soll des Tages auf, sie ergibt keine Plusstunden.
            // Plus entsteht erst, wenn mehr als das volle Soll gearbeitet wurde.
            if (isset($krank[$d])) $rest = max($rest, min($soll, (int)($tage[$d]['netto'] ?? 0)));
            $out['soll'] += $rest;
            $out['tage']++;
        }
        return $out;
    }

    /** @return list<array> Buchungen einer Person, jüngste zuerst */
    public static function buchungen(int $ma): array {
        $st = self::pdo()->prepare('SELECT * FROM konto_buchungen WHERE mitarbeiter = ? ORDER BY datum DESC, id DESC');
        $st->execute([$ma]);
        return $st->fetchAll();
    }

    public static function buchen(int $ma, array $d, array $wer): void {
        if (!Personal::mitarbeiter($ma)) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        $art = is_string($d['art'] ?? null) && isset(self::ARTEN[$d['art']]) ? $d['art'] : 'korrektur';
        $min = self::minuten($d['stunden'] ?? '');
        if (self::ARTEN[$art][1]) $min = -abs($min);
        $grund = Personal::zeile($d['grund'] ?? '', 'Grund', 200);
        $datum = Personal::datum(($d['datum'] ?? '') !== '' ? $d['datum'] : Zeiten::heute(), 'Datum', false);
        self::pdo()->prepare('INSERT INTO konto_buchungen (mitarbeiter, datum, minuten, grund, login, name, zeit, art) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$ma, $datum, $min, $grund, (string)$wer['login'], (string)$wer['name'], time(), $art]);
        Personal::merken($ma, $wer, 'Stundenkonto: ' . explode(' (', self::ARTEN[$art][0])[0] . ' ' . self::text($min) . ' Std. (' . $grund . ')');
    }

    public static function buchungLoeschen(int $id, array $wer): int {
        $st = self::pdo()->prepare('SELECT * FROM konto_buchungen WHERE id = ?');
        $st->execute([$id]);
        $b = $st->fetch();
        if (!$b) throw new InvalidArgumentException('Diese Buchung gibt es nicht mehr.');
        self::pdo()->prepare('DELETE FROM konto_buchungen WHERE id = ?')->execute([$id]);
        Personal::merken((int)$b['mitarbeiter'], $wer, 'Stundenkonto: Buchung ' . self::text((int)$b['minuten']) . ' Std. gelöscht');
        return (int)$b['mitarbeiter'];
    }

    /**
     * Verlauf seit dem Stichtag: je Monat Soll, Ist, Saldo und laufender Stand (Buchungen im Monat ihres Datums eingerechnet).
     * @return array{stand:int, monate:list<array>, buchungen:list<array>}
     */
    public static function verlauf(array $m, ?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $buchungen = self::buchungen((int)$m['id']);
        $out = ['stand' => 0, 'monate' => [], 'buchungen' => $buchungen];
        $ab = self::ab();
        if ($ab === '') return $out;
        $je = [];
        $davor = 0;
        foreach ($buchungen as $b) {
            if (substr((string)$b['datum'], 0, 7) < substr($ab, 0, 7)) $davor += (int)$b['minuten']; else $je[substr((string)$b['datum'], 0, 7)] = ($je[substr((string)$b['datum'], 0, 7)] ?? 0) + (int)$b['minuten'];
        }
        $stand = $davor;
        // Tage und Abwesenheiten einmal für den ganzen Zeitraum laden und auf die Monate verteilen.
        $von = max($ab, (string)$m['eintritt']);
        $bis = min(Zeiten::plus($heute, -1), $m['austritt'] !== '' ? (string)$m['austritt'] : '9999-12-31');
        $vorrat = ['tage' => [], 'frei' => $von <= $bis ? Urlaub::liste((int)$m['id'], $von, $bis, ['genehmigt']) : []];
        if ($von <= $bis) foreach (Zeiten::tage($m, $von, $bis) as $tag => $t) $vorrat['tage'][substr($tag, 0, 7)][$tag] = $t;
        $ende = max(substr($heute, 0, 7), $je ? max(array_keys($je)) : '');
        for ($mo = substr($ab, 0, 7), $i = 0; $mo <= $ende && $i < 240; $mo = date('Y-m', strtotime($mo . '-15 12:00:00 +1 month')), $i++) {
            $x = self::monat($m, $mo, $heute, $vorrat);
            $x['buchungen'] = $je[$mo] ?? 0;
            $stand += $x['saldo'] + $x['buchungen'];
            $x['stand'] = $stand;
            $out['monate'][] = $x;
        }
        $out['stand'] = $stand;
        return $out;
    }

    public static function stand(array $m, ?string $heute = null): int { return self::verlauf($m, $heute)['stand']; }

    /** Im Monat ausgezahlte Stunden (Minuten, positiv) – für den Export fürs Lohnbüro. */
    public static function ausgezahlt(int $ma, string $monat): int {
        $st = self::pdo()->prepare('SELECT COALESCE(SUM(minuten), 0) FROM konto_buchungen WHERE mitarbeiter = ? AND art = \'auszahlung\' AND substr(datum, 1, 7) = ?');
        $st->execute([$ma, $monat]);
        return -(int)$st->fetchColumn();
    }
}
