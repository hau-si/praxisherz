<?php
declare(strict_types=1);

namespace PraxisherzPersonal;

/**
 * Für das Modul Kalender, drei Dateien. besetzung.json: an welchen Tagen die Praxis unterbesetzt ist und welche Anmeldenamen wann fehlen. Der Kalender lässt
 * dann je nach Einstellung Zeiten weg, vergibt nichts bei fehlenden Personen und kann anbieten, deren Termine abzusagen.
 * dienste.json: wie viele Personen wann an welchem Arbeitsplatz eingeteilt sind – nur Zahlen, keine Person, kein Grund.
 * plan.json: was der Kalender in Tag, Woche und Jahr mit anzeigt – wer abwesend ist (kurzer Name und Zeitraum, nie warum), wer aus der Lehrpraxis da ist, Tage mit weniger Personal.
 * In besetzung.json kommen nur Anmeldename, Tag und „ganz|vm|nm“ – nie Art oder Grund der Abwesenheit, kein Name, keine Zahl. Praxisurlaub fehlt
 * (der Kalender kennt ihn aus Praxis → Öffnungszeiten). Anders als im Urlaubsplan zählt nur Genehmigtes: Ein offener Antrag nimmt noch keine Termine weg.
 * Format in docs/MODUL-SCHNITTSTELLE.md, Beispiele in tests/besetzung-beispiel.json, tests/dienste-beispiel.json und tests/plan-beispiel.json.
 */
final class Besetzungsplan {
    /** Austauschordner mit dem Modul Kalender (Tests und Vorschau setzen einen eigenen). Es gibt ihn erst, wenn beide Module ihn anmelden. */
    public static string $ordner = '/var/spool/praxisherz/austausch/kalender_personal';
    /** Unterbesetzte Tage bis heute + 92 (je Tag wird das ganze Team gerechnet). */
    public const TAGE = 92;
    /** Wer fehlt und wer wo eingeteilt ist, bis heute + 400: Der Kalender vergibt Termine bis zu 366 Tage voraus. */
    public const TAGE_DIENST = 400;
    /** Dateien im Austauschordner */
    private const DATEIEN = ['besetzung', 'dienste', 'plan'];
    /** Größer liest der Kalender dienste.json nicht. */
    private const GROESSE = 1 << 20;
    /** Mittag in Minuten: „vormittags“ und „nachmittags“ abwesend teilen sich hier. */
    private const MITTAG = 720;
    /** Spätestens nach so vielen Sekunden rechnet eine geöffnete Seite nach, auch ohne Änderung (falls ein Melden abgebrochen ist). */
    public const NACHRECHNEN = 600;
    /** Fehlt der heutige Stand und scheitert das Schreiben (Datenträger voll, Rechte): so lange nicht bei jeder Seite neu versuchen. */
    public const ERNEUT = 60;

    /** Gibt es den Kalender als Gegenüber? */
    public static function da(): bool { return @is_dir(self::$ordner); }

    /** Tage, an denen durch genehmigte Abwesenheiten weniger Personen da sind als die Mindestbesetzung verlangt; auch für den Praxiskalender. @return list<array{tag:string,text:string}> */
    public static function knappeTage(string $von, string $bis): array {
        if (!($mindest = Urlaub::mindest())) return [];
        $team = Personal::liste(true, $von);
        $belegung = Urlaub::belegung($von, $bis, ['genehmigt']);
        $pt = Urlaub::praxistage();
        $out = [];
        for ($d = $von; $d <= $bis; $d = Zeiten::plus($d, 1)) {
            if (isset($pt['feiertag'][$d]) || isset($pt['zu'][$d])) continue;
            $b = Urlaub::besetzung($team, $d, $belegung);
            // Nur wenn auch jemand fehlt: Wer freitags nach Vertrag immer zu dritt ist, hat seine Terminzeiten schon darauf eingestellt; soll 0 = Tag, an dem ohnehin niemand arbeitet (Wochenende)
            if ($b['soll'] > 0 && $b['weg'] !== [] && ($k = Urlaub::knapp($b, $mindest))) $out[] = ['tag' => $d, 'text' => Urlaub::knappText($k)];
        }
        return $out;
    }

    /** @return array{format:int, von:string, bis:string, mindest:bool, knapp:list<string>, weg:object} */
    public static function daten(?array $knappeTage = null): array {
        $von = Urlaub::heute();
        $bis = Zeiten::plus($von, self::TAGE_DIENST);
        $mindest = Urlaub::mindest();
        $ende = Zeiten::plus($von, self::TAGE);
        $knapp = array_column(array_values(array_filter($knappeTage ?? self::knappeTage($von, $ende), static fn(array $t): bool => $t['tag'] <= $ende)), 'tag');
        $st = Speicher::pdo()->prepare("SELECT a.von, a.bis, a.halb, m.login FROM abwesenheiten a JOIN mitarbeiter m ON m.id = a.mitarbeiter
            WHERE a.status = 'genehmigt' AND a.praxis = '' AND a.von <= ? AND a.bis >= ? AND m.login <> '' AND (m.austritt = '' OR m.austritt >= ?) ORDER BY m.login, a.von, a.id");
        $st->execute([$bis, $von, $von]);
        $weg = [];
        foreach ($st->fetchAll() as $a) {
            $halb = in_array($a['halb'], ['vm', 'nm'], true) ? (string)$a['halb'] : 'ganz';
            for ($d = max((string)$a['von'], $von); $d <= min((string)$a['bis'], $bis); $d = Zeiten::plus($d, 1)) {
                $alt = $weg[$a['login']][$d] ?? $halb;
                $weg[$a['login']][$d] = $alt === $halb ? $halb : 'ganz';   // ganzer Tag geht vor; vormittags und nachmittags zusammen sind der ganze Tag
            }
        }
        foreach ($weg as &$tage) ksort($tage);
        unset($tage);
        return ['format' => 1, 'von' => $von, 'bis' => $bis, 'mindest' => $mindest !== [], 'knapp' => $knapp, 'weg' => (object)$weg];
    }

    /**
     * Für die Ansichten Tag, Woche und Jahr des Kalenders: laufendes und nächstes Kalenderjahr. Nur Genehmigtes und nur „abwesend“ – nie Art oder Grund; Praxisurlaub fehlt.
     * Weniger Personal rechnet ab heute (wie besetzung.json, hier bis zum Ende des nächsten Jahres). @param list<array{tag:string,text:string}>|null $knappeTage
     * @return array{format:int, stand:string, von:string, bis:string, team:list<array{name:string,halb:string,von:string,bis:string}>, lehr:list<array{name:string,art:string,von:string,bis:string}>, knapp:list<string>}
     */
    public static function plan(?array $knappeTage = null): array {
        $heute = Urlaub::heute();
        $von = substr($heute, 0, 4) . '-01-01';
        $bis = self::planEnde($heute);
        $st = Speicher::pdo()->prepare("SELECT a.von, a.bis, a.halb, m.id, m.vorname, m.nachname FROM abwesenheiten a JOIN mitarbeiter m ON m.id = a.mitarbeiter
            WHERE a.status = 'genehmigt' AND a.praxis = '' AND a.von <= ? AND a.bis >= ? AND (m.austritt = '' OR m.austritt >= ?) ORDER BY m.nachname, m.vorname, m.id, a.von, a.id");
        $st->execute([$bis, $von, $heute]);
        $tage = $namen = [];
        foreach ($st->fetchAll() as $a) {
            $id = (int)$a['id'];
            $namen[$id] = [(string)$a['vorname'], (string)$a['nachname']];
            $halb = in_array($a['halb'], ['vm', 'nm'], true) ? (string)$a['halb'] : '';
            for ($d = max((string)$a['von'], $von), $ende = min((string)$a['bis'], $bis); $d <= $ende; $d = Zeiten::plus($d, 1)) {
                $tage[$id][$d] = ($tage[$id][$d] ?? $halb) === $halb ? $halb : '';   // vormittags und nachmittags zusammen sind der ganze Tag
            }
        }
        $kurz = self::kurzeNamen($namen);
        $team = [];
        foreach ($tage as $id => $je) {
            ksort($je);
            $lauf = null;
            foreach ($je as $d => $halb) {
                if ($lauf !== null && $lauf['halb'] === $halb && Zeiten::plus($lauf['bis'], 1) === $d) { $lauf['bis'] = $d; continue; }
                if ($lauf !== null) $team[] = $lauf;
                $lauf = ['name' => $kurz[$id], 'halb' => $halb, 'von' => $d, 'bis' => $d];
            }
            if ($lauf !== null) $team[] = $lauf;
        }
        $lehr = [];
        foreach (Lehrpraxis::imPlan($von, $bis) as $p) {
            [$name] = array_values(self::kurzeNamen([array_pad(preg_split('/\s+(?=\S+$)/u', $p['name'], 2) ?: [], 2, '')]));
            foreach ($p['zeiten'] as [$a, $b]) $lehr[] = ['name' => $name, 'art' => Lehrpraxis::KURZ[$p['art']] ?? 'Lehrpraxis', 'von' => max($a, $von), 'bis' => min($b, $bis)];
        }
        return ['format' => 1, 'stand' => $heute, 'von' => $von, 'bis' => $bis, 'team' => $team, 'lehr' => $lehr, 'knapp' => array_column($knappeTage ?? self::knappeTage($heute, $bis), 'tag')];
    }

    private static function planEnde(string $heute): string { return ((int)substr($heute, 0, 4) + 1) . '-12-31'; }

    /** „Carla M.“; heißen zwei so, stehen beide mit vollem Namen da. @param array<int,array{0:string,1:string}> $namen @return array<int,string> */
    private static function kurzeNamen(array $namen): array {
        $kurz = array_map(static fn(array $n): string => trim($n[0]) === '' || trim($n[1]) === '' ? trim($n[0] . $n[1]) : trim($n[0]) . ' ' . mb_substr(trim($n[1]), 0, 1) . '.', $namen);
        $zahl = array_count_values($kurz);
        foreach ($kurz as $id => $k) if ($zahl[$k] > 1) $kurz[$id] = trim($namen[$id][0] . ' ' . $namen[$id][1]);
        return $kurz;
    }

    /**
     * Wie viele Personen wann an welchem Arbeitsplatz eingeteilt sind: aus dem veröffentlichten Dienstplan, sonst aus dem Standarddienstplan. Ein Entwurf zählt nie.
     * Wochen ohne beides stehen nicht darin; dort gelten im Kalender die Terminzeiten wie ohne Dienstplan. Genehmigte Abwesenheiten sind abgezogen.
     * Nur mit den Bereichen der Basis: Die Arbeitsplätze aus dem Modul Aufgaben können andere Nummern haben als die, die der Kalender kennt.
     * @return array{format:int, von:string, bis:string, standard:bool, wochen:object, muster:list<object>, tage:object}
     */
    public static function dienste(): array {
        $von = Urlaub::heute();
        $bis = Zeiten::plus($von, self::TAGE_DIENST);
        $v = Dienst::standard();
        $wochen = []; $muster = []; $tage = [];
        if (Speicher::einstellung('bereiche') !== '') {
            $plaetze = Dienst::plaetze();
            $p = Speicher::pdo();
            $personen = [];
            foreach ($p->query('SELECT id, eintritt, austritt FROM mitarbeiter') as $m) $personen[(int)$m['id']] = [(string)$m['eintritt'], (string)$m['austritt']];
            $weg = self::wegJeTag($von, $bis);
            $st = $p->prepare('SELECT montag FROM dienst_wochen WHERE montag >= ? AND montag <= ?');
            $st->execute([Zeiten::montag($von), $bis]);
            $offen = array_fill_keys($st->fetchAll(\PDO::FETCH_COLUMN), true);
            $plan = [];
            $st = $p->prepare('SELECT * FROM dienste WHERE datum >= ? AND datum <= ? ORDER BY datum, von, id');
            $st->execute([$von, $bis]);
            foreach ($st->fetchAll() as $z) $plan[$z['datum']][] = $z;
            $standard = [];
            if ($v) {
                $st = $p->prepare('SELECT * FROM dienst_vorlage WHERE vorlage = ? ORDER BY von, id');
                $st->execute([(int)$v['id']]);
                foreach ($st->fetchAll() as $z) $standard[(int)$z['woche']][(int)$z['wochentag']][] = $z;
            }
            $nummern = [];
            for ($mo = Zeiten::montag($von); $mo <= $bis; $mo = Zeiten::plus($mo, 7)) {
                $fest = isset($offen[$mo]);
                if (!$fest && !$v) continue;
                $wochen[$mo] = $fest ? 'plan' : 'standard';
                $w = $fest ? 0 : Dienst::vorlageWoche($v, $mo);
                for ($i = 0; $i < 7; $i++) {
                    $d = Zeiten::plus($mo, $i);
                    if ($d < $von || $d > $bis) continue;
                    // Im veröffentlichten Plan steht an geschlossenen Tagen nur, was von Hand eingetragen ist; Schließungen kennt der Kalender selbst
                    if ($fest) $zeilen = $plan[$d] ?? [];
                    else $zeilen = Dienst::geschlossen($d) === '' ? $standard[$w][$i + 1] ?? [] : [];
                    $da = [];
                    foreach ($zeilen as $z) {
                        $ma = (int)$z['mitarbeiter'];
                        [$ein, $aus] = $personen[$ma] ?? ['9999-12-31', ''];
                        $fehlt = $weg[$ma][$d] ?? '';
                        if (($ein !== '' && $d < $ein) || ($aus !== '' && $d > $aus) || $fehlt === 'ganz') continue;
                        foreach (Dienst::bloecke($z) as $b) {
                            $ab = $fehlt === 'vm' ? max($b['von'], self::MITTAG) : $b['von'];
                            $ende = $fehlt === 'nm' ? min($b['bis'], self::MITTAG) : $b['bis'];
                            if ($ab < $ende && isset($plaetze[$b['platz']])) $da[$b['platz']][] = [$ab, $ende, $ma];
                        }
                    }
                    if (!$da) continue;   // niemand eingeteilt: der Tag fehlt
                    ksort($da);
                    $tag = array_map(self::zaehlen(...), $da);
                    $schluessel = (string)json_encode($tag, JSON_FORCE_OBJECT);
                    if (!isset($nummern[$schluessel])) { $nummern[$schluessel] = count($muster); $muster[] = (object)$tag; }
                    $tage[$d] = $nummern[$schluessel];
                }
            }
        }
        return ['format' => 1, 'von' => $von, 'bis' => $bis, 'standard' => $v !== null, 'wochen' => (object)$wochen, 'muster' => $muster, 'tage' => (object)$tage];
    }

    /**
     * Genehmigte Abwesenheiten je Person und Tag, auch Praxisurlaub und Personen ohne Konto. @return array<int,array<string,string>> Mitarbeiter → Tag → ganz | vm | nm
     */
    private static function wegJeTag(string $von, string $bis): array {
        $st = Speicher::pdo()->prepare("SELECT mitarbeiter, von, bis, halb FROM abwesenheiten WHERE status = 'genehmigt' AND von <= ? AND bis >= ?");
        $st->execute([$bis, $von]);
        $weg = [];
        foreach ($st->fetchAll() as $a) {
            $halb = in_array($a['halb'], ['vm', 'nm'], true) ? (string)$a['halb'] : 'ganz';
            for ($d = max((string)$a['von'], $von), $ende = min((string)$a['bis'], $bis); $d <= $ende; $d = Zeiten::plus($d, 1)) {
                $weg[(int)$a['mitarbeiter']][$d] = ($weg[(int)$a['mitarbeiter']][$d] ?? $halb) === $halb ? $halb : 'ganz';
            }
        }
        return $weg;
    }

    /**
     * Verschiedene Personen je Zeitabschnitt eines Arbeitsplatzes; gleiche Nachbarn zusammengefasst, Lücken fehlen.
     * @param list<array{0:int,1:int,2:int}> $zeiten von, bis, Person @return list<array{0:int,1:int,2:int}> von, bis, Zahl
     */
    private static function zaehlen(array $zeiten): array {
        $grenzen = array_values(array_unique([...array_column($zeiten, 0), ...array_column($zeiten, 1)]));
        sort($grenzen);
        $out = [];
        for ($i = 0; $i < count($grenzen) - 1; $i++) {
            $wer = [];
            foreach ($zeiten as [$a, $b, $ma]) if ($a <= $grenzen[$i] && $b > $grenzen[$i]) $wer[$ma] = true;
            if (!$wer) continue;
            $zahl = min(99, count($wer));   // mehr nimmt der Kalender nicht an
            $l = count($out) - 1;
            if ($l >= 0 && $out[$l][1] === $grenzen[$i] && $out[$l][2] === $zahl) $out[$l][1] = $grenzen[$i + 1];
            else $out[] = [$grenzen[$i], $grenzen[$i + 1], $zahl];
        }
        return $out;
    }

    /**
     * Alle Dateien aus einem einzigen, neuen Stand der Datenbank: nichts, was dieser Aufruf vorher gemerkt hat (Verträge, Schließtage, Bereiche, Mindestbesetzung).
     * @return array<string,string> Name der Datei → Inhalt; scheitert eine, fehlt nur sie
     */
    private static function frisch(): array {
        Urlaub::vergessen();
        Dienst::vergessen();
        $alle = static function (): array {
            $out = [];
            $knapp = null;   // einmal gerechnet für besetzung.json und plan.json
            $tage = static function () use (&$knapp): array { return $knapp ??= self::knappeTage($heute = Urlaub::heute(), self::planEnde($heute)); };
            foreach (['besetzung' => static fn(): array => self::daten($tage()), 'dienste' => self::dienste(...), 'plan' => static fn(): array => self::plan($tage())] as $name => $f) {
                try { $out[$name] = json_encode($f(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); } catch (\Throwable) { /* der Kalender rechnet dann mit dem letzten Stand */ }
            }
            return $out;
        };
        $p = Speicher::pdo();
        if ($p->inTransaction()) return $alle();
        $p->beginTransaction();
        try { return $alle(); } finally { $p->rollBack(); }
    }

    private static function sperrdatei(): string { return Speicher::$data . '/besetzung.lock'; }

    /** Datei nur bei Änderung ersetzen, nie halb geschrieben. */
    private static function ablegen(string $name, string $neu): void {
        $datei = self::$ordner . '/' . $name . '.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.neu';
        if (@file_put_contents($tmp, $neu) !== strlen($neu)) { @unlink($tmp); return; }
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /** Alle Dateien schreiben, wenn sich etwas geändert hat. Ohne Kalender (kein Ordner) geschieht nichts. Wirft nie. */
    public static function melden(): void {
        // Mitten in einer gesperrten Änderung: erst nach dem Speichern, sonst stünde Ungültiges im Austausch
        if (Speicher::nachher('besetzung', self::melden(...)) || !self::da()) return;
        $sperre = null;
        try {
            // Zwei Anfragen zugleich: der Reihe nach, damit die letzte auch den neuesten Stand schreibt
            $sperre = @fopen(self::sperrdatei(), 'c');
            if ($sperre) flock($sperre, LOCK_EX);
            @touch(self::sperrdatei(), Zeiten::jetzt());   // zuletzt gerechnet, für nachziehen()
            foreach (self::frisch() as $name => $neu) {
                if (strlen($neu) <= self::GROESSE) { self::ablegen($name, $neu); continue; }
                // Der alte Stand gälte sonst weiter; ohne Datei gelten die Terminzeiten wie ohne Dienstplan
                @unlink(self::$ordner . '/' . $name . '.json');
                error_log('personal: Meldung an den Kalender zu groß (' . $name . ')');
            }
        } catch (\Throwable) { /* der Kalender rechnet dann mit dem letzten Stand */
        } finally { if ($sperre) fclose($sperre); }
    }

    /**
     * Beim Öffnen einer Seite: melden, wenn für heute noch nichts gemeldet ist (Kalender gerade erst eingerichtet oder neuer Tag vor dem Nachtlauf),
     * und alle zehn Minuten nachrechnen. Bricht eine Anfrage zwischen Speichern und Melden ab, weiß der Kalender sonst bis zum nächsten Tag nicht, dass jemand fehlt.
     */
    public static function nachziehen(): void {
        if (!self::da()) return;
        $heute = true;
        foreach (self::DATEIEN as $name) $heute = $heute && str_contains((string)@file_get_contents(self::$ordner . '/' . $name . '.json', false, null, 0, 80), '"' . ($name === 'plan' ? 'stand' : 'von') . '":"' . Urlaub::heute() . '"');
        clearstatcache(true, self::sperrdatei());
        if (abs(Zeiten::jetzt() - (int)@filemtime(self::sperrdatei())) >= ($heute ? self::NACHRECHNEN : self::ERNEUT)) self::melden();
    }

    /** Das Modul wird entfernt: Der letzte Stand gälte sonst noch tagelang weiter. */
    public static function entfernen(): void {
        foreach (self::DATEIEN as $name) foreach (['.json', '.json.neu'] as $e) @unlink(self::$ordner . '/' . $name . $e);
    }
}
