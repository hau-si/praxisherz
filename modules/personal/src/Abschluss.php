<?php
declare(strict_types=1);
namespace PraxisherzPersonal;

use InvalidArgumentException;

/**
 * Monatsabschluss der Zeiterfassung: Die Person bestätigt ihren Monat, die Praxisleitung schließt ihn ab; danach lässt sich an den Zeiten
 * nichts mehr ändern (wieder öffnen kann nur die Leitung, mit Vermerk im Verlauf). Dazu die Summen eines Monats (Arbeitszeitnachweis,
 * Export fürs Lohnbüro), die Liste der Auffälligkeiten und das Löschen alter Arbeitszeiten nach der eingestellten Frist.
 *
 * Wunsch des Nutzers 11.12.2026. Nicht rechtlich geprüft.
 */
final class Abschluss {
    private static function pdo(): \PDO { return Speicher::pdo(); }

    /** Strenge Prüfung eines Monats aus einem Formular. */
    public static function monat(mixed $w): string {
        if (!is_string($w) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $w)) throw new InvalidArgumentException('Monat fehlt.');
        return $w;
    }

    /** @return array{0:string,1:string} erster und letzter Tag */
    public static function bereich(string $monat): array { return [$monat . '-01', date('Y-m-t', (int)strtotime($monat . '-01 12:00:00'))]; }

    /** Ist der Monat vorbei? Nur dann lässt er sich bestätigen und abschließen. */
    public static function vorbei(string $monat): bool { return $monat < substr(Zeiten::heute(), 0, 7); }

    /** Stand des Monats einer Person (ohne Zeile: nichts bestätigt, nicht abgeschlossen). */
    public static function zeile(int $ma, string $monat): array {
        $st = self::pdo()->prepare('SELECT * FROM zeit_monate WHERE mitarbeiter = ? AND monat = ?');
        $st->execute([$ma, $monat]);
        $z = $st->fetch() ?: ['bestaetigt' => 0, 'bestaetigt_name' => '', 'zu' => 0, 'zu_login' => '', 'zu_name' => '', 'ist' => 0, 'soll' => 0];
        foreach (['bestaetigt', 'zu', 'ist', 'soll'] as $k) $z[$k] = (int)$z[$k];
        return $z;
    }

    public static function zu(int $ma, string $monat): bool { return self::zeile($ma, $monat)['zu'] > 0; }

    /** Vor jeder Änderung an Zeiten eines Tages: Ist der Monat abgeschlossen, geht nichts mehr. */
    public static function gesperrt(int $ma, string $tag): void {
        $monat = substr($tag, 0, 7);
        if (self::zu($ma, $monat)) throw new InvalidArgumentException(Zeiten::monatText($monat) . ' ist abgeschlossen. Änderungen sind erst möglich, wenn die Praxisleitung den Monat wieder öffnet (Team → Zeiten).');
    }

    /** Nach jeder Änderung an Zeiten eines Tages: Die Bestätigung der Person gilt nicht mehr (sie hat andere Zahlen bestätigt). */
    public static function geaendert(int $ma, string $tag): void {
        self::pdo()->prepare('UPDATE zeit_monate SET bestaetigt = 0, bestaetigt_name = \'\' WHERE mitarbeiter = ? AND monat = ? AND zu = 0')->execute([$ma, substr($tag, 0, 7)]);
    }

    /**
     * Was dem Abschluss im Weg steht (leer = nichts): Der Monat läuft noch, eine Abmeldung fehlt, über Zeit außerhalb des Zeitmodells ist
     * nicht entschieden, eine Korrektur wartet auf die Freigabe.
     * art = monat | abmeldung | rahmen | korrektur; tage = betroffene Tage => Eintrag (für Links direkt dorthin).
     * @return list<array{art:string,text:string,tage:array<string,int>}>
     */
    public static function offenes(array $m, string $monat): array {
        if (!self::vorbei($monat)) return [['art' => 'monat', 'text' => 'Der Monat ist noch nicht vorbei.', 'tage' => []]];
        [$von, $bis] = self::bereich($monat);
        $out = [];
        $neu = static function (string $art, string $text, array $tage = []) use (&$out): void { $out[] = ['art' => $art, 'text' => $text, 'tage' => $tage]; };
        $alle = Zeiten::tage($m, $von, $bis);
        $offenTage = array_map(static fn(): int => 0, array_filter($alle, static fn(array $t): bool => $t['offen'] > 0));
        $fehltTage = self::ohneAbmeldung($m, $monat, $alle);
        [$fehlt, $offen] = [count($fehltTage), count($offenTage)];
        if ($fehlt > 0) $neu('abmeldung', $fehlt === 1 ? 'An einem Tag fehlt die Abmeldung.' : 'An ' . $fehlt . ' Tagen fehlt die Abmeldung.', $fehltTage);
        if ($offen > 0) $neu('rahmen', ($offen === 1 ? 'An einem Tag' : 'An ' . $offen . ' Tagen') . ' liegt Zeit außerhalb des Zeitmodells, über die noch nicht entschieden ist (werten oder nicht werten).', $offenTage);
        $st = self::pdo()->prepare('SELECT COUNT(*) FROM zeit_antraege WHERE mitarbeiter = ? AND status = \'offen\' AND tag >= ? AND tag <= ?');
        $st->execute([(int)$m['id'], $von, $bis]);
        if (($n = (int)$st->fetchColumn()) > 0) $neu('korrektur', $n === 1 ? 'Eine Korrektur wartet auf die Freigabe.' : $n . ' Korrekturen warten auf die Freigabe.');
        return $out;
    }

    /** @return list<string> */
    public static function hindernisse(array $m, string $monat): array { return array_column(self::offenes($m, $monat), 'text'); }

    /** Tage des Monats ohne Abmeldung => Eintrag, der offen ist; $tage = schon gelesene Tage des Monats. @return array<string,int> */
    public static function ohneAbmeldung(array $m, string $monat, ?array $tage = null): array {
        $out = [];
        foreach ($tage ?? Zeiten::tage($m, ...self::bereich($monat)) as $tag => $t) {
            if ($t['vergessen'] || $t['laeuft']) $out[(string)$tag] = self::offenerEintrag($t);
        }
        return $out;
    }

    /** Eintrag eines Tages, um den es geht: der ohne Abmeldung, sonst der letzte. */
    private static function offenerEintrag(array $t): int {
        $id = 0;
        foreach ($t['eintraege'] as $e) { $id = (int)$e['id']; if ((int)$e['geht'] === 0) break; }
        return $id;
    }

    private static function schreiben(int $ma, string $monat, array $felder): void {
        self::pdo()->prepare('INSERT OR IGNORE INTO zeit_monate (mitarbeiter, monat) VALUES (?, ?)')->execute([$ma, $monat]);
        self::pdo()->prepare('UPDATE zeit_monate SET ' . implode(', ', array_map(fn($k) => "$k = :$k", array_keys($felder))) . ' WHERE mitarbeiter = :ma AND monat = :monat')->execute($felder + ['ma' => $ma, 'monat' => $monat]);
    }

    /** Die Person bestätigt, dass die Zeiten ihres Monats stimmen. */
    public static function bestaetigen(array $m, mixed $monat, array $wer): void {
        $monat = self::monat($monat);
        if (!self::vorbei($monat)) throw new InvalidArgumentException('Bestätigen lässt sich ein Monat erst, wenn er vorbei ist.');
        $z = self::zeile((int)$m['id'], $monat);
        if ($z['zu'] > 0) throw new InvalidArgumentException('Der Monat ist schon abgeschlossen.');
        [$von, $bis] = self::bereich($monat);
        foreach (Zeiten::tage($m, $von, $bis) as $t) if ($t['vergessen'] || $t['laeuft']) throw new InvalidArgumentException('Am ' . Personal::d((string)$t['tag']) . ' fehlt die Abmeldung. Bitte zuerst nachtragen.');
        self::schreiben((int)$m['id'], $monat, ['bestaetigt' => Zeiten::jetzt(), 'bestaetigt_name' => (string)$wer['name']]);
        Personal::merken((int)$m['id'], $wer, 'Arbeitszeiten ' . Zeiten::monatText($monat) . ' bestätigt');
    }

    /** Die Praxisleitung schließt den Monat einer Person ab (Recht „zeiten“). Den eigenen Monat schließt eine andere Person ab, wenn es eine gibt – geprüft wird das nicht. */
    public static function abschliessen(int $ma, mixed $monat, array $wer): void {
        $monat = self::monat($monat);
        $m = Personal::mitarbeiter($ma);
        if (!$m) throw new InvalidArgumentException('Diese Akte gibt es nicht mehr.');
        if (self::zu($ma, $monat)) return;
        if ($h = self::hindernisse($m, $monat)) throw new InvalidArgumentException($m['name'] . ': ' . implode(' ', $h));
        $s = self::summe($m, $monat);
        self::schreiben($ma, $monat, ['zu' => Zeiten::jetzt(), 'zu_login' => (string)$wer['login'], 'zu_name' => (string)$wer['name'], 'ist' => $s['ist'], 'soll' => $s['soll']]);
        Personal::merken($ma, $wer, 'Arbeitszeiten ' . Zeiten::monatText($monat) . ' abgeschlossen (' . Zeiten::hm($s['ist']) . ' Std.)');
    }

    /** Alle abschließen, bei denen nichts im Weg steht. @return array{0:int,1:int} abgeschlossen, übrig */
    public static function alle(mixed $monat, array $wer): array {
        $monat = self::monat($monat);
        $n = $rest = 0;
        foreach (self::uebersicht($monat) as $x) {
            if ($x['zu'] > 0) continue;
            if ($x['hindernisse']) { $rest++; continue; }
            self::abschliessen((int)$x['m']['id'], $monat, $wer);
            $n++;
        }
        return [$n, $rest];
    }

    public static function oeffnen(int $ma, mixed $monat, array $wer): void {
        $monat = self::monat($monat);
        if (!self::zu($ma, $monat)) return;
        self::schreiben($ma, $monat, ['zu' => 0, 'zu_login' => '', 'zu_name' => '', 'bestaetigt' => 0, 'bestaetigt_name' => '']);
        Personal::merken($ma, $wer, 'Arbeitszeiten ' . Zeiten::monatText($monat) . ' wieder geöffnet');
    }

    /** Wer im Monat an der Zeiterfassung teilnimmt und beschäftigt war. */
    private static function leute(string $monat): array {
        [$von, $bis] = self::bereich($monat);
        return array_values(array_filter(Personal::liste(null, $bis), fn($m) => (int)$m['zeit'] === 1 && ($m['eintritt'] === '' || $m['eintritt'] <= $bis) && ($m['austritt'] === '' || $m['austritt'] >= $von)));
    }

    /** @return list<array> je Person: m, ist, soll, tage (Zahl), bestaetigt, zu, zu_name, offenes, hindernisse */
    public static function uebersicht(string $monat): array {
        $out = [];
        foreach (self::leute($monat) as $m) {
            $z = self::zeile((int)$m['id'], $monat);
            $s = self::summe($m, $monat);
            $offenes = $z['zu'] > 0 ? [] : self::offenes($m, $monat);
            $out[] = ['m' => $m, 'ist' => $s['ist'], 'soll' => $s['soll'], 'tage' => count($s['tage']), 'offenes' => $offenes, 'hindernisse' => array_column($offenes, 'text')] + $z;
        }
        return $out;
    }

    /**
     * Summen eines Monats für eine Person: tage (Rechnung je Tag), ist und soll in Minuten (Soll wie im Stundenkonto: Feiertage und Abwesenheiten
     * außer Freizeitausgleich senken es), abw (Art → Arbeitstage), sonntag/feiertag/nacht (Minuten, gestempelte Zeit ohne gestempelte Pausen), ausgezahlt.
     */
    public static function summe(array $m, string $monat): array {
        [$von, $bis] = self::bereich($monat);
        $tage = Zeiten::tage($m, $von, $bis);
        $a = max($von, (string)$m['eintritt']);
        $b = min($bis, $m['austritt'] !== '' ? (string)$m['austritt'] : '9999-12-31');
        $abw = [];
        $krank = Urlaub::krankSatz((int)$m['id'], $von, $bis);
        // Tage, über denen „krank“ liegt, zählen als krank, nicht als Urlaub, Fortbildung usw.; ein Freizeitausgleich bleibt gezählt (er ist verbraucht).
        foreach (Urlaub::liste((int)$m['id'], $von, $bis, ['genehmigt']) as $x) {
            $abw[(string)$x['art']] = ($abw[(string)$x['art']] ?? 0.0) + Urlaub::tage($m, (string)$x['von'], (string)$x['bis'], (string)$x['halb'], $von, $bis, in_array($x['art'], ['krank', 'ausgleich'], true) ? [] : $krank);
        }
        $soll = $a <= $b ? Konto::sollTage($m, $a, $b, $tage)['soll'] : 0;
        return ['tage' => $tage, 'ist' => (int)array_sum(array_column($tage, 'netto')), 'soll' => $soll, 'abw' => $abw, 'ausgezahlt' => Konto::ausgezahlt((int)$m['id'], $monat)] + self::zuschlag($tage);
    }

    /**
     * Minuten an Sonntagen, an Feiertagen und zwischen 20 und 6 Uhr – Grundlage für Zuschläge, die das Lohnbüro rechnet.
     * Gezählt wird die gestempelte Zeit ohne gestempelte Pausen; eine abgezogene Pflichtpause und das Zeitmodell bleiben hier außen vor.
     * @return array{sonntag:int,feiertag:int,nacht:int}
     */
    public static function zuschlag(array $tage): array {
        $out = ['sonntag' => 0, 'feiertag' => 0, 'nacht' => 0];
        foreach ($tage as $t) {
            foreach ($t['eintraege'] as $e) {
                if ($e['geht'] === 0) continue;
                $tag0 = date('Y-m-d', $e['kommt']);
                // Tagesdienst an einem gewöhnlichen Werktag zwischen 6 und 20 Uhr: nichts zu zählen.
                if ((int)date('G', $e['kommt']) >= 6 && $e['geht'] <= (int)strtotime($tag0 . ' 20:00:00') && (int)date('N', $e['kommt']) !== 7 && !Urlaub::feiertag($tag0)) continue;
                $mitternacht = (int)strtotime(Zeiten::plus($tag0, 1) . ' 00:00:00');   // nach der Uhr, nicht nach Minuten seit Mitternacht: stimmt auch in der Nacht der Zeitumstellung
                $art = [];
                foreach ([$tag0, Zeiten::plus($tag0, 1)] as $i => $d) $art[$i] = Urlaub::feiertag($d) ? 'feiertag' : ((int)date('N', (int)strtotime($d . ' 12:00:00')) === 7 ? 'sonntag' : '');
                for ($x = $e['kommt']; $x < $e['geht']; $x += 60) {
                    foreach ($e['pausen'] as $p) if ($p['bis'] > 0 && $x >= $p['von'] && $x < $p['bis']) continue 2;
                    $std = (int)date('G', $x);
                    if ($std >= 20 || $std < 6) $out['nacht']++;
                    $k = $art[$x < $mitternacht ? 0 : 1];
                    if ($k !== '') $out[$k]++;
                }
            }
        }
        return $out;
    }

    // ---- Auffälligkeiten ----------------------------------------------------------------------------------------------------------

    /** Sonntagsarbeit: Ersatzruhetag innerhalb von zwei Wochen, Feiertagsarbeit an einem Werktag: innerhalb von acht Wochen (§ 11 Abs. 3 ArbZG). */
    private const ERSATZ = ['sonntag' => 14, 'feiertag' => 56];

    /**
     * Was im Zeitraum jemand ansehen sollte, neueste zuerst: Warnungen der Tage (über 10 Stunden, Pause, Ruhezeit, Abmeldung, Mutterschutz …),
     * Wochen über 48 Stunden, Arbeitstage ohne Zeit und ohne Abwesenheit (bei Minijob spätestens nach sieben Tagen – § 17 MiLoG), später
     * aufgezeichnete Tage bei Minijob, Sonn- und Feiertagsarbeit ohne Ersatzruhetag.
     * eintrag = Eintrag, der sich dafür öffnen lässt (0 = keiner), nachtrag = für den Tag fehlt die Zeit ganz.
     * @return list<array{m:array,tag:string,stufe:string,text:string,eintrag:int,nachtrag:bool}>
     */
    public static function auffaellig(string $von, string $bis, ?int $jetzt = null): array {
        $jetzt ??= Zeiten::jetzt();
        $heute = date('Y-m-d', $jetzt);
        $out = [];
        $erster = self::pdo()->prepare('SELECT MIN(tag) FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0');
        $belegt = self::pdo()->prepare('SELECT DISTINCT tag FROM zeiten WHERE mitarbeiter = ? AND geloescht = 0 AND tag >= ? AND tag <= ?');
        foreach (Personal::liste(null, $heute) as $m) {
            if ((int)$m['zeit'] !== 1 || ($m['austritt'] !== '' && $m['austritt'] < $von)) continue;
            $ma = (int)$m['id'];
            $neu = static function (string $tag, string $stufe, string $text, int $eintrag = 0, bool $nachtrag = false) use (&$out, $m): void { $out[] = ['m' => $m, 'tag' => $tag, 'stufe' => $stufe, 'text' => $text, 'eintrag' => $eintrag, 'nachtrag' => $nachtrag]; };
            $mo = Zeiten::montag($von);
            $weit = Zeiten::tage($m, $mo, Zeiten::plus(Zeiten::montag($bis), 6), $jetzt);
            $woche = [];
            foreach ($weit as $tag => $t) {
                $woche[Zeiten::montag($tag)] = ($woche[Zeiten::montag($tag)] ?? 0) + $t['gearbeitet'];
                if ($tag < $von || $tag > $bis) continue;
                foreach ($t['warn'] as [$stufe, $text]) if ($stufe !== 'opt') $neu($tag, $stufe, $text, self::offenerEintrag($t));
                $mini = (int)(Urlaub::stand($ma, $tag)['minijob'] ?? 0) === 1;
                if ($mini) foreach ($t['eintraege'] as $e) {
                    if ((int)$e['erstellt'] > (int)strtotime($tag . ' 23:59:59') + 7 * 86400) { $neu($tag, 'warn', 'Minijob: erst nach mehr als 7 Tagen aufgezeichnet'); break; }
                }
                foreach (self::ERSATZ as $k => $frist) {
                    if (!$t[$k] || ($k === 'sonntag' && $t['feiertag'])) continue;
                    $belegt->execute([$ma, Zeiten::plus($tag, -($frist - 1)), Zeiten::plus($tag, $frist - 1)]);
                    $da = array_flip($belegt->fetchAll(\PDO::FETCH_COLUMN));
                    $ruhe = false;
                    for ($d = Zeiten::plus($tag, -($frist - 1)), $i = 0; $d <= min(Zeiten::plus($tag, $frist - 1), Zeiten::plus($heute, -1)) && $i < 120; $d = Zeiten::plus($d, 1), $i++) {
                        if (!isset($da[$d]) && (int)date('N', (int)strtotime($d . ' 12:00:00')) <= 6 && !Urlaub::feiertag($d)) { $ruhe = true; break; }
                    }
                    if (!$ruhe) {
                        $ende = Zeiten::plus($tag, $frist - 1);
                        $was = $k === 'sonntag' ? 'Sonntagsarbeit' : 'Feiertagsarbeit';
                        $neu($tag, $ende < $heute ? 'warn' : 'opt', $ende < $heute ? $was . ' ohne freien Werktag als Ersatz' : $was . ': freier Werktag als Ersatz bis ' . Personal::d($ende) . ' nötig');
                    }
                }
            }
            foreach ($woche as $montag => $min) if ($min > 48 * 60 && Zeiten::plus($montag, 6) >= $von && $montag <= $bis) $neu(max($montag, $von), 'warn', 'über 48 Stunden in der Woche ab ' . Personal::d($montag) . ' (' . Zeiten::hm($min) . ' Std.)');
            // Arbeitstage ohne Zeit und ohne Abwesenheit – erst ab dem ersten gestempelten Tag der Person, sonst meldete jeder Tag vor der Einführung.
            $erster->execute([$ma]);
            $ab = (string)$erster->fetchColumn();
            if ($ab === '') continue;
            $weg = [];
            foreach (Urlaub::liste($ma, $von, $bis, ['genehmigt']) as $x) {
                if ($x['halb'] !== '') continue;
                for ($d = max((string)$x['von'], $von), $i = 0; $d <= min((string)$x['bis'], $bis) && $i < 400; $d = Zeiten::plus($d, 1), $i++) $weg[$d] = true;
            }
            $lauf = null;
            $ende = min($bis, Zeiten::plus($heute, -1), $m['austritt'] !== '' ? (string)$m['austritt'] : '9999-12-31');
            $melden = static function (?array $l) use ($neu, $heute): void {
                if (!$l) return;
                $alt = (int)round((strtotime($heute . ' 12:00:00') - strtotime($l['von'] . ' 12:00:00')) / 86400);
                $wann = $l['von'] === $l['bis'] ? '' : ' (bis ' . Personal::d($l['bis']) . ', ' . $l['n'] . ' Arbeitstage)';
                if ($l['mini']) $neu($l['von'], $alt > 7 ? 'err' : 'warn', ($alt > 7 ? 'Minijob: Aufzeichnung fehlt seit mehr als 7 Tagen' : 'Minijob: keine Zeit erfasst (spätestens nach 7 Tagen aufzeichnen)') . $wann, 0, true);
                else $neu($l['von'], 'warn', 'keine Zeit erfasst und keine Abwesenheit eingetragen' . $wann, 0, true);
            };
            for ($d = max($von, $ab, (string)$m['eintritt']), $i = 0; $d <= $ende && $i < 400; $d = Zeiten::plus($d, 1), $i++) {
                $fehlt = !isset($weit[$d]) && !isset($weg[$d]) && Urlaub::soll($m, $d) > 0;
                if (!$fehlt) { if (Urlaub::soll($m, $d) > 0 || isset($weit[$d])) { $melden($lauf); $lauf = null; } continue; }
                $mini = (int)(Urlaub::stand($ma, $d)['minijob'] ?? 0) === 1;
                if ($lauf && $lauf['mini'] === $mini) { $lauf['bis'] = $d; $lauf['n']++; }
                else { $melden($lauf); $lauf = ['von' => $d, 'bis' => $d, 'n' => 1, 'mini' => $mini]; }
            }
            $melden($lauf);
        }
        usort($out, fn($a, $b) => strcmp($b['tag'], $a['tag']) ?: strcmp((string)$a['m']['name'], (string)$b['m']['name']));
        return $out;
    }

    // ---- Export fürs Lohnbüro -----------------------------------------------------------------------------------------------------

    private const VERGUETUNG = ['tarif' => 'Gehalt nach Tarif', 'azubi' => 'Ausbildungsvergütung', 'frei' => 'Gehalt', 'stunde' => 'Stundenlohn', 'ohne' => 'ohne Gehalt'];

    /**
     * Monat fürs Lohnbüro als CSV (Semikolon, mit BOM): je Person eine Zeile mit Stunden, Abwesenheitstagen, Zeiten für Zuschläge, ausgezahlten
     * Überstunden und – bei Stundenlohn – dem Betrag aus den gearbeiteten Stunden. Enthält Beträge: nur mit dem Recht „gehalt“ ausgeben.
     * Ein allgemeines Format; die Spalten eines bestimmten Lohnprogramms kennt Praxisherz nicht.
     */
    public static function lohnCsv(string $monat): string {
        [$von, $bis] = self::bereich($monat);
        $std = static fn(int $min): string => number_format($min / 60, 2, ',', '');
        $tg = static fn(float $t): string => $t > 0 ? Personal::komma($t, 1) : '';
        $zelle = static function (string $t): string {
            if ($t !== '' && str_contains("=+-@\t\r", $t[0]) && !preg_match('/^-?[0-9]+(,[0-9]+)?$/D', $t)) $t = "'" . $t;
            return '"' . str_replace('"', '""', $t) . '"';
        };
        $zeilen = [['Personalnummer', 'Name', 'Monat', 'Vergütung', 'Vereinbarte Wochenstunden', 'Soll (Stunden)', 'Gearbeitet (Stunden)', 'Saldo (Stunden)', 'Urlaubstage', 'Krankheitstage', 'Fortbildung und Berufsschule (Tage)',
            'Sonstige Abwesenheit (Tage)', 'Sonntagsstunden', 'Feiertagsstunden', 'Stunden zwischen 20 und 6 Uhr', 'Überstunden ausgezahlt (Stunden)', 'Monatsgehalt laut Vertragsstand (Euro)', 'Stundenlohn (Euro)',
            'Betrag nach gearbeiteten Stunden (Euro)', 'Minijob', 'Zeiten abgeschlossen']];
        $euro = static fn(int $cent): string => number_format($cent / 100, 2, ',', '');
        foreach (Personal::liste(null, $bis) as $m) {
            if (($m['eintritt'] !== '' && $m['eintritt'] > $bis) || ($m['austritt'] !== '' && $m['austritt'] < $von)) continue;
            $v = Personal::vertrag((int)$m['id'], min($bis, $m['austritt'] !== '' ? (string)$m['austritt'] : $bis));
            if (!$v) continue;
            $zeit = (int)$m['zeit'] === 1;
            $s = self::summe($m, $monat);
            $a = $s['abw'];
            $sonst = ($a['sonder'] ?? 0.0) + ($a['ausgleich'] ?? 0.0) + ($a['mutterschutz'] ?? 0.0) + ($a['elternzeit'] ?? 0.0);
            $g = Tarif::gehalt($m, $v, $bis);
            $stunde = $v['modus'] === 'stunde';
            $zeilen[] = [(string)$m['personalnr'], (string)$m['name'], $monat, self::VERGUETUNG[(string)$v['modus']] ?? '', Personal::komma((float)$v['stunden']), $std($s['soll']), $zeit ? $std($s['ist']) : '', $zeit ? $std($s['ist'] - $s['soll']) : '',
                $tg($a['urlaub'] ?? 0.0), $tg($a['krank'] ?? 0.0), $tg(($a['fortbildung'] ?? 0.0) + ($a['schule'] ?? 0.0)), $tg($sonst), $zeit ? $std($s['sonntag']) : '', $zeit ? $std($s['feiertag']) : '', $zeit ? $std($s['nacht']) : '',
                $s['ausgezahlt'] > 0 ? $std($s['ausgezahlt']) : '', $stunde || $v['modus'] === 'ohne' ? '' : $euro($g['monat_cent']), $stunde ? $euro((int)$v['lohn_cent']) : '',
                $stunde && $zeit ? $euro((int)round($s['ist'] * (int)$v['lohn_cent'] / 60)) : '', (int)$v['minijob'] === 1 ? 'ja' : '', !$zeit ? 'ohne Zeiterfassung' : (self::zu((int)$m['id'], $monat) ? 'ja' : 'nein')];
        }
        return "\xEF\xBB\xBF" . implode("\r\n", array_map(fn($z) => implode(';', array_map($zelle, $z)), $zeilen)) . "\r\n";
    }

    // ---- Aufbewahrung ---------------------------------------------------------------------------------------------------------------

    /** Tag, vor dem Arbeitszeiten gelöscht werden ('' = nie). */
    public static function loeschGrenze(?string $heute = null): string {
        $jahre = (int)Zeiten::einstellung('zeit_aufbewahren');
        if ($jahre < Zeiten::AUFBEWAHREN_MIN) return '';
        $heute ??= Zeiten::heute();
        return ((int)substr($heute, 0, 4) - $jahre) . '-01-01';   // immer ganze Kalenderjahre: Das laufende und die letzten „n“ Jahre bleiben vollständig
    }

    /**
     * Löscht Arbeitszeiten vor der Grenze samt Pausen, Änderungsprotokoll, Korrekturanträgen, Entscheidungen und Monatsabschlüssen.
     * Läuft einmal am Tag im Dienst des Moduls; ohne eingestellte Frist geschieht nichts. @return int Zahl der gelöschten Einträge
     */
    public static function aufraeumen(?string $heute = null): int {
        $grenze = self::loeschGrenze($heute);
        if ($grenze === '') return 0;
        $p = self::pdo();
        $p->beginTransaction();
        $p->prepare('DELETE FROM pausen WHERE zeit IN (SELECT id FROM zeiten WHERE tag < ?)')->execute([$grenze]);
        $st = $p->prepare('DELETE FROM zeiten WHERE tag < ?');
        $st->execute([$grenze]);
        $n = $st->rowCount();
        foreach (['zeit_antraege', 'zeit_freigaben'] as $t) $p->prepare("DELETE FROM $t WHERE tag < ?")->execute([$grenze]);
        // Protokoll und Rohbuchungen: nur die ältesten Zeilen (nach dem Zeitpunkt des Eintrags), damit die Prüfsummenkette prüfbar bleibt.
        foreach (array_keys(Kette::TABELLEN) as $t) Kette::kuerzen($t, (int)strtotime($grenze . ' 00:00:00'));
        $p->exec('DELETE FROM zeit_personen WHERE id NOT IN (SELECT mitarbeiter FROM zeit_roh) AND id NOT IN (SELECT mitarbeiter FROM zeit_aenderungen)');
        $p->prepare('DELETE FROM zeit_monate WHERE monat < ?')->execute([substr($grenze, 0, 7)]);
        $p->commit();
        if ($n > 0) Speicher::einstellen('zeit_geloescht', json_encode(['zeit' => time(), 'n' => $n, 'vor' => $grenze]) ?: '');
        return $n;
    }

    /** Ältester Tag mit Arbeitszeit ('' = keine). */
    public static function aeltester(): string { return (string)self::pdo()->query('SELECT COALESCE(MIN(tag), \'\') FROM zeiten')->fetchColumn(); }

    /** Akten Ausgeschiedener, deren Austritt länger als $jahre Jahre her ist (zum Prüfen, ob sie gelöscht werden können). */
    public static function alteAkten(int $jahre = 3, ?string $heute = null): array {
        $heute ??= Zeiten::heute();
        $grenze = ((int)substr($heute, 0, 4) - $jahre) . substr($heute, 4);
        return array_values(array_filter(Personal::liste(false, $heute), fn($m) => $m['austritt'] !== '' && $m['austritt'] < $grenze));
    }
}
