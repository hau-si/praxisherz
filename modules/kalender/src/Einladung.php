<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Einladung zu einem Kontrolltermin: Das Modul Auswertung sagt je Patient, welche Terminart passt, welche Fragebögen mitgehen, ob vorher noch ein Termin nötig ist (zum Beispiel Blutabnahme) und
 * in welchen Tagen der Termin liegen soll (Ordner auswertung_kalender, für dieses Modul versiegelt, docs/MODUL-SCHNITTSTELLE.md). Warum jemand eingeladen ist, erfährt hier niemand.
 * Verschickt wird nichts von hier: Der Recall der Basis bittet um einen Terminlink (RecallTermin), hier kommt der Link zum Fragebogen dazu. Der Bogen hängt zuerst an der Einladung und zieht
 * mit der Buchung an den Termin um (gebucht); stand er nicht in der Nachricht, geht er nach der Buchung hinaus. Den Bogen der Terminart gibt es dann nicht zusätzlich.
 * von und bis sind der Wunsch, und nur danach richtet sich der Terminlink. Vergibt das Team später im selben Quartal, gehört der Termin trotzdem dazu; so lange gilt auch der Fragebogen.
 */
final class Einladung {
    /** So lange gilt eine Datei (Sekunden) */
    private const FRISCH = 7 * 86400;
    private const JE_LAUF = 400;
    private const BOEGEN = 6;
    /** So lange wartet der Terminlink höchstens auf den Fragebogen (Sekunden); die Basis wartet insgesamt 15 Minuten */
    private const WARTEN = 480;
    /** Ausgefüllt, aber ohne Termin: höchstens so viele Tage aufheben */
    private const AUFHEBEN = 90;
    /** So weit davor wird noch gesucht, wenn im gewünschten Abstand nichts frei ist (Tage) */
    public const NOTFALLS = [3, 14];
    private const LEBT = "('halten', 'vorgemerkt', 'gebucht', 'da', 'fertig')";
    private const AUSGEFUELLT = ['pruefen', 'da'];
    /** Kein Fragebogen an dieser Einladung */
    private const LEER = ['auftrag' => '', 'stand' => '', 'antwort' => '', 'achtung' => 0, 'am' => 0, 'mit' => 0, 'mit_link' => ''];

    private static function ordner(): string { $o = NaechsteTermine::$austausch; return @is_dir($o) && !is_link($o) ? $o : ''; }

    private static function ablegen(string $datei, array $d): bool {
        $t = (string)json_encode($d, JSON_UNESCAPED_SLASHES); $tmp = dirname($datei) . '/.einladung.' . bin2hex(random_bytes(4)) . '.neu';
        if (@file_put_contents($tmp, $t) !== strlen($t) || !@chmod($tmp, 0660) || !@rename($tmp, $datei)) { @unlink($tmp); return false; }
        return true;
    }

    /** Schlüsselpaar für die Übergabe; der geheime Teil liegt verschlüsselt in der Datenbank. */
    private static function paar(\PraxisherzModul $k): string {
        return Speicher::schreiben(static function () use ($k): string {
            if (($g = Speicher::wert('einladung_geheim')) !== '') return (string)base64_decode($k->entschluesseln($g, 'einladung'), true);
            Speicher::setzen('einladung_geheim', $k->verschluesseln(base64_encode($p = sodium_crypto_box_keypair()), 'einladung'));
            return $p;
        });
    }

    // ---- Vom Modul Auswertung ---------------------------------------------------------------------------------------

    /** Neue Einladungen übernehmen; jede Datei wird gelöscht, auch eine unbrauchbare. Ohne das Modul Auswertung geschieht nichts. @return int Zahl der übernommenen */
    public static function einsammeln(\PraxisherzModul $k): int {
        if (($o = self::ordner()) === '') return 0;
        if (!is_file("$o/schluessel.json")) self::schluessel($k);
        $dateien = @glob($o . '/einladung-*.json') ?: [];
        if (!$dateien) return 0;
        // Der Name ist zufällig und die Dateizeit nur auf die Sekunde genau: Es zählt die Zeit im Inhalt, bei gleicher kommt „weg“ zuletzt. Sonst bliebe eine eben zurückgenommene Einladung stehen
        $paar = self::paar($k); $l = []; $n = 0;
        foreach ($dateien as $f) {
            $d = is_link($f) || (int)@filesize($f) > 8000 ? null : json_decode((string)@file_get_contents($f), true);
            $box = is_array($d) && ($d['format'] ?? 0) === 1 && is_string($d['box'] ?? null) ? base64_decode($d['box'], true) : false;
            $klar = is_string($box) && strlen($box) > SODIUM_CRYPTO_BOX_SEALBYTES ? sodium_crypto_box_seal_open($box, $paar) : false;
            $x = $klar === false ? null : self::pruefen((array)json_decode($klar, true));
            if ($x === null) @unlink($f); else $l[] = [$f, $x];
        }
        usort($l, static fn(array $a, array $b): int => [$a[1]['zeit'], $a[1]['weg'], $a[0]] <=> [$b[1]['zeit'], $b[1]['weg'], $b[0]]);
        foreach (array_slice($l, 0, self::JE_LAUF) as [$f, $x]) {
            clearstatcache(true, $f);
            if (!is_file($f)) continue;                                                               // hat eben ein anderer Lauf übernommen
            try { $n += (int)self::uebernehmen($k, $x); }
            catch (\Throwable $e) { error_log('kalender einladung: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); continue; }      // bleibt liegen, höchstens FRISCH
            @unlink($f);                                                                              // erst nach dem COMMIT: Bricht es vorher ab, kommt sie noch einmal dran; zweimal ändert nichts
        }
        return $n;
    }

    /** Öffentlicher Schlüssel für das Modul Auswertung; geschrieben nur, wenn er fehlt oder nicht stimmt. */
    public static function schluessel(\PraxisherzModul $k): void {
        if (($o = self::ordner()) === '') return;
        $soll = ['format' => 1, 'schluessel' => base64_encode(sodium_crypto_box_publickey(self::paar($k)))];
        if (json_decode((string)@file_get_contents("$o/schluessel.json"), true) !== $soll) self::ablegen("$o/schluessel.json", $soll);
        self::artenMelden();
    }

    /** Terminarten zur Auswahl im Modul Auswertung (arten.json): eingeschaltete, ohne dringende und ohne die für neue Patienten. „kennung“ ist genau, was pruefen() als art und vor.art annimmt. Geschrieben nur bei einer Änderung. */
    private static function artenMelden(): void {
        if (($o = self::ordner()) === '') return;
        $l = array_values(array_filter(Terminarten::liste(), static fn(array $a): bool => !(int)$a['dringend'] && !(int)$a['neu']));
        $soll = ['format' => 1, 'arten' => array_map(static fn(array $a): array => ['kennung' => (string)$a['kennung'], 'name' => (string)$a['name'], 'dauer' => (int)$a['dauer']], $l)];
        if (json_decode((string)@file_get_contents("$o/arten.json"), true) !== $soll) self::ablegen("$o/arten.json", $soll);
    }

    /** Nur Bekanntes in bekannter Form. Eine Terminart, die es nicht (mehr) gibt, fehlt einfach. @return array<string,mixed>|null */
    private static function pruefen(array $d): ?array {
        $heute = Zeit::heute();
        $nummer = is_string($d['nummer'] ?? null) && preg_match('/^\d{1,12}$/D', $d['nummer']) ? ltrim($d['nummer'], '0') : '';
        $geburt = is_string($d['geburt'] ?? null) && preg_match('/^((?:19|20)\d{2})-(\d{2})-(\d{2})$/D', $d['geburt'], $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $d['geburt'] : '';
        $zeit = is_int($d['zeit'] ?? null) ? $d['zeit'] : 0;
        if ($nummer === '' || $geburt === '' || $zeit < Zeit::jetzt() - self::FRISCH || $zeit > Zeit::jetzt() + 3600) return null;
        $x = ['nummer' => $nummer, 'geburt' => $geburt, 'zeit' => $zeit, 'weg' => ($d['weg'] ?? false) === true];
        if ($x['weg']) return $x;
        $von = Zeit::tag($d['von'] ?? null) ?? ''; $bis = Zeit::tag($d['bis'] ?? null) ?? '';
        if ($von === '' || $bis < $von || $bis < $heute || $bis > Zeit::plus($heute, 400)) return null;
        $art = static fn(mixed $a): string => is_string($a) && (int)(Terminarten::eine($a)['aktiv'] ?? 0) ? $a : '';
        $v = is_array($d['vor'] ?? null) ? $d['vor'] : [];
        $vor = $art($v['art'] ?? null); $ab = is_int($v['von'] ?? null) ? $v['von'] : 0; $hin = is_int($v['bis'] ?? null) ? $v['bis'] : 0;
        if ($vor === '' || $vor === ($d['art'] ?? '') || $ab < 1 || $hin < $ab || $hin > Mehrere::DANACH) [$vor, $ab, $hin] = ['', 0, 0];
        return $x + ['art' => $art($d['art'] ?? null), 'boegen' => array_slice(array_values(array_unique(array_filter((array)($d['boegen'] ?? []), static fn(mixed $b): bool => is_int($b) && $b > 0))), 0, self::BOEGEN), 'vor' => [$vor, $ab, $hin], 'von' => $von, 'bis' => $bis];
    }

    private static function person(\PraxisherzModul $k, string $nummer, string $geburt): string { return Speicher::pruefwert($k, 'einladung|' . ltrim($nummer, '0') . '|' . $geburt); }

    /** Alle Einladungen dieses Patienten, die neueste zuerst. @return list<array<string,mixed>> */
    private static function alle(\PraxisherzModul $k, string $nummer, string $geburt): array {
        return $nummer === '' || $geburt === '' || !self::gibtEs() ? [] : Speicher::zeilen('SELECT * FROM einladungen WHERE person = ? ORDER BY zeit DESC, quartal DESC', [self::person($k, $nummer, $geburt)]);
    }

    /** Je Patient und Quartal eine, die neueste. Kommt für dasselbe Quartal noch eine, ist sie ein Nachtrag: Fragebogen, Termin und „nicht nötig“ bleiben. Die des vorigen Quartals bleibt bis zu dessen Ende. */
    private static function uebernehmen(\PraxisherzModul $k, array $x): bool {
        return Speicher::schreiben(static function () use ($k, $x): bool {
            $person = self::person($k, $x['nummer'], $x['geburt']); $zeilen = self::alle($k, $x['nummer'], $x['geburt']);
            if ($zeilen && (int)$zeilen[0]['zeit'] > $x['zeit']) return false;                        // überholt
            if ($x['weg']) {
                // Zurückgenommen wird nur, was noch nicht hinausging: Verschicktes, Ausgefülltes und Termine bleiben
                $weg = array_filter($zeilen, static fn(array $e): bool => !(int)$e['mit'] && $e['termin'] === null && !in_array($e['stand'], self::AUSGEFUELLT, true));
                foreach ($weg as $e) { self::zurueckziehen($k, $e); Speicher::tun('DELETE FROM einladungen WHERE kennung = ?', [$e['kennung']]); }
                return $weg !== [];
            }
            $quartal = Regeln::quartal($x['bis'])[0]; $alt = array_column($zeilen, null, 'quartal')[$quartal] ?? null;
            $neu = ['art' => $x['art'], 'boegen' => (string)json_encode($x['boegen']), 'vor_art' => $x['vor'][0], 'vor_von' => $x['vor'][1], 'vor_bis' => $x['vor'][2], 'von' => $x['von'], 'bis' => $x['bis'], 'zeit' => $x['zeit']];
            if ($alt) {
                if ($alt['boegen'] !== $neu['boegen'] && !(int)$alt['am']) {
                    // Andere Bögen: Was der Patient schon in der Hand oder ausgefüllt hat, gilt weiter; ein Link, den er nie bekam, nicht mehr
                    if (in_array($alt['stand'], self::AUSGEFUELLT, true) || ($alt['stand'] === 'bereit' && (int)$alt['mit'])) unset($neu['boegen']);
                    else { self::zurueckziehen($k, $alt); $neu += self::LEER; }
                }
                self::aendern((string)$alt['kennung'], $neu);
                return true;
            }
            $neu += ['kennung' => bin2hex(random_bytes(16)), 'person' => $person, 'quartal' => $quartal, 'daten' => $k->verschluesseln((string)json_encode(['nummer' => $x['nummer'], 'geburt' => $x['geburt']]), 'termin')];
            Speicher::tun('INSERT INTO einladungen(' . implode(', ', array_keys($neu)) . ') VALUES(' . implode(', ', array_map(static fn(mixed $w): string => is_int($w) ? 'CAST(? AS INTEGER)' : '?', $neu)) . ')', array_values($neu));
            self::antwortenHolen($k, (array)Speicher::zeile('SELECT * FROM einladungen WHERE kennung = ?', [$neu['kennung']]));
            return true;
        });
    }

    /** Hat der Patient dieselben Fragebögen zu seiner Einladung für ein anderes Quartal ausgefüllt und dort keinen Termin bekommen, gelten die Antworten hier (in der Schreibsperre). @return array<string,mixed> $e, wie sie jetzt ist */
    private static function antwortenHolen(\PraxisherzModul $k, array $e): array {
        if ((int)$e['am'] || in_array($e['stand'], self::AUSGEFUELLT, true)) return $e;
        $v = Speicher::zeile("SELECT * FROM einladungen WHERE person = ? AND kennung <> ? AND boegen = ? AND am = 0 AND stand IN ('pruefen', 'da') AND bogen_zeit > CAST(? AS INTEGER) ORDER BY bogen_zeit DESC LIMIT 1", [$e['person'], $e['kennung'], $e['boegen'], time() - self::AUFHEBEN * 86400]);
        if (!$v || self::lebt($v['termin'])) return $e;
        self::zurueckziehen($k, $e);
        $neu = array_intersect_key($v, self::LEER + ['bogen_zeit' => 0, 'weg' => 0]);
        self::aendern((string)$e['kennung'], $neu); self::aendern((string)$v['kennung'], self::LEER);
        return $neu + $e;
    }

    /** @param array<string, string|int|null> $neu Spalte → Wert */
    private static function aendern(string $kennung, array $neu): void {
        Speicher::tun('UPDATE einladungen SET ' . implode(', ', array_map(static fn(string $f): string => $f . ' = ' . (is_int($neu[$f]) ? 'CAST(? AS INTEGER)' : '?'), array_keys($neu))) . ' WHERE kennung = ?', [...array_values($neu), $kennung]);
    }

    // ---- Nachsehen --------------------------------------------------------------------------------------------------

    /** Neueste Einladung dieses Patienten, deren Quartal noch läuft oder kommt. @return array<string,mixed>|null Zeile aus einladungen */
    public static function fuer(\PraxisherzModul $k, string $nummer, string $geburt): ?array { return self::laufend($k, $nummer, $geburt)[0] ?? null; }
    /** @return list<array<string,mixed>> */
    private static function laufend(\PraxisherzModul $k, string $nummer, string $geburt): array { return array_values(array_filter(self::alle($k, $nummer, $geburt), static fn(array $e): bool => self::ende($e) >= Zeit::heute())); }
    /** Bis zu diesem Tag gehört ein Termin zur Einladung: Ende des Quartals */
    private static function ende(array $e): string { return Regeln::quartal((string)$e['bis'])[1]; }

    private static function gibtEs(): bool { return Speicher::zahl('SELECT EXISTS(SELECT 1 FROM einladungen)') === 1; }
    private static function amTermin(int $termin): ?array { return Speicher::zeile('SELECT * FROM einladungen WHERE termin = CAST(? AS INTEGER)', [$termin]); }
    private static function lebt(mixed $termin): bool { return $termin !== null && Speicher::zahl('SELECT COUNT(*) FROM termine WHERE id = CAST(? AS INTEGER) AND stand IN ' . self::LEBT, [$termin]) > 0; }

    /** @return array{url:string, gilt:int, titel:string, warn:list<string>, zeilen:list<array<string,mixed>>, grund:string, einladung:string} */
    private static function auf(\PraxisherzModul $k, array $e): array {
        try { $d = $e['antwort'] === '' ? [] : json_decode($k->entschluesseln((string)$e['antwort'], 'termin'), true); } catch (\Throwable) { $d = []; }
        return (is_array($d) ? $d : []) + ['url' => '', 'gilt' => 0, 'titel' => '', 'warn' => [], 'zeilen' => [], 'grund' => '', 'einladung' => ''];
    }

    /** Patient zu einer Einladung, wie er im Verzeichnis steht; null = es gibt ihn so nicht (mehr). @return array{nummer:string, vorname:string, nachname:string, geburtsdatum:string}|null */
    public static function patient(\PraxisherzModul $k, array $e): ?array {
        try { $d = json_decode($k->entschluesseln((string)$e['daten'], 'termin'), true); } catch (\Throwable) { return null; }
        $v = is_array($d) ? \PraxisherzPatienten::finden((string)($d['nummer'] ?? ''), '', '', (string)($d['geburt'] ?? '')) : null;
        return $v && ltrim((string)$v['nummer'], '0') === $d['nummer'] && (string)$v['geburt'] === $d['geburt'] ? ['nummer' => (string)$v['nummer'], 'vorname' => (string)$v['vorname'], 'nachname' => (string)$v['nachname'], 'geburtsdatum' => (string)$v['geburt']] : null;
    }

    // ---- Fragebogen am Link (RecallTermin) --------------------------------------------------------------------------

    /** Der Recall will diesen Patienten anschreiben: den Link zum Fragebogen holen. Ein noch gültiger gilt weiter, ein ausgefüllter Bogen geht nicht noch einmal hinaus. */
    public static function bogenHolen(\PraxisherzModul $k, array $e, string $recall): void {
        $e = Speicher::schreiben(static fn(): array => self::antwortenHolen($k, $e));
        $boegen = (array)json_decode((string)$e['boegen'], true);
        if (!$boegen || (int)$e['am'] || self::lebt($e['termin']) || in_array($e['stand'], self::AUSGEFUELLT, true)) return;
        $jetzt = time();
        if (($e['stand'] === 'bereit' && self::auf($k, $e)['gilt'] > $jetzt + 86400) || ($e['stand'] === 'unterwegs' && (int)$e['bogen_zeit'] > $jetzt - self::WARTEN)) { self::aendern((string)$e['kennung'], ['link' => $recall]); return; }
        if (!($p = self::patient($k, $e))) return;
        self::zurueckziehen($k, $e);
        // Zuerst merken, dann ablegen: So findet jede Antwort ihre Einladung
        $auftrag = bin2hex(random_bytes(16));
        self::aendern((string)$e['kennung'], ['link' => $recall, 'auftrag' => $auftrag, 'stand' => 'unterwegs', 'bogen_zeit' => $jetzt, 'antwort' => '', 'mit' => 0, 'mit_link' => '']);
        if (!Terminbogen::nurLink($k, $auftrag, (string)$e['kennung'], $boegen, $p, self::ende($e))) self::aendern((string)$e['kennung'], ['auftrag' => '', 'stand' => '']);
    }

    /** Adresse des Fragebogens zu dieser Anforderung; '' = keiner, null = kommt vielleicht gleich. $seit = wann der Recall gefragt hat */
    public static function bogenLink(\PraxisherzModul $k, string $recall, int $seit): ?string {
        $e = self::gibtEs() ? Speicher::zeile("SELECT * FROM einladungen WHERE link = ? AND am = 0", [$recall]) : null;
        if (!$e) return '';
        if ($e['stand'] === 'unterwegs') return Zeit::jetzt() - $seit < self::WARTEN ? null : '';
        $d = self::auf($k, $e);
        return $e['stand'] === 'bereit' && $d['gilt'] > time() ? $d['url'] : '';
    }

    /**
     * Die Basis meldet, ob der Link zum Fragebogen in der Nachricht steht (recall-bogen-<Kennung>.json). „Nein“ kommt auch später noch, wenn sie nicht hinausging oder zurückkam: Dann hat ihn der Patient
     * nicht, und er geht nach der Buchung hinaus, bei einem inzwischen vergebenen Termin gleich. Hat er ihn schon ausgefüllt, bleibt alles.
     */
    public static function verschickt(\PraxisherzModul $k, string $recall, bool $mit): void {
        if ($mit) { Speicher::tun("UPDATE einladungen SET mit = 1, mit_link = link WHERE link = ? AND auftrag <> '' AND mit = 0", [$recall]); return; }
        Speicher::schreiben(static function () use ($k, $recall): void {
            $e = Speicher::zeile("SELECT * FROM einladungen WHERE mit = 1 AND mit_link = ?", [$recall]);
            if (!$e || in_array($e['stand'], self::AUSGEFUELLT, true)) return;
            if (!(int)$e['am']) { self::aendern((string)$e['kennung'], ['mit' => 0, 'mit_link' => '']); return; }
            if (!Speicher::tun("DELETE FROM terminboegen WHERE auftrag = ? AND stand = 'unterwegs' AND geloest = 0", [$e['auftrag']])) return;
            self::zurueckziehen($k, $e);
            self::aendern((string)$e['kennung'], self::LEER);
            if (self::lebt($e['termin'])) Terminbogen::vormerken((int)$e['termin'], 'team');
        });
    }

    /** Antwort des Moduls Fragebogen zu einem Bogen, der noch an keinem Termin hängt (in der Schreibsperre von Terminbogen::annehmen). $x = Terminbogen::pruefen() */
    public static function antwort(\PraxisherzModul $k, array $x): bool {
        $e = Speicher::zeile('SELECT * FROM einladungen WHERE auftrag = ? AND am = 0', [$x['auftrag']]);
        if (!$e || $e['stand'] === $x['stand'] || $e['stand'] === 'da' || ($e['stand'] === 'pruefen' && $x['stand'] !== 'da')) return false;
        $da = self::auf($k, $e);
        $d = array_filter(['url' => $x['link'] ?: $da['url'], 'gilt' => $x['gilt'] ?: $da['gilt'], 'titel' => $x['titel'] ?: $da['titel'], 'warn' => $x['warn'], 'zeilen' => $x['zeilen'], 'grund' => $x['grund'], 'einladung' => $x['einladung'] ?: $da['einladung'], 'labor' => $x['labor']]);
        self::aendern((string)$e['kennung'], ['stand' => $x['stand'], 'bogen_zeit' => $x['zeit'], 'antwort' => $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), 'termin'), 'achtung' => (int)($x['warn'] || $x['achtung'])]);
        // Stand der Termin schon, bevor die Einladung kam, gehören die Antworten dorthin
        if (in_array($x['stand'], self::AUSGEFUELLT, true) && !self::lebt($e['termin']) && ($t = self::termineDazu($k, $e))) self::gebucht($k, Speicher::zahl('SELECT person FROM termine WHERE id = CAST(? AS INTEGER)', [$t[0]['id']]), (string)$e['art'], (int)$t[0]['id']);
        return true;
    }

    /** Bogen, der noch am Link hängt und leer ist, ungültig machen. */
    private static function zurueckziehen(\PraxisherzModul $k, array $e): void { if ($e['auftrag'] !== '' && in_array($e['stand'], ['unterwegs', 'bereit'], true)) Terminbogen::linkWeg($k, (string)$e['auftrag'], self::auf($k, $e)['einladung']); }

    // ---- Der Termin steht -------------------------------------------------------------------------------------------

    /**
     * Dieser Patient hat einen Termin bekommen (in der Schreibsperre von Termine::anlegen und Termine::zuordnen): Passt die Terminart und liegt der Tag im Quartal der Einladung, gehört er dazu, und der
     * Fragebogen zieht um. Nach dem gewünschten Zeitraum gilt das auch (spaeter). Ohne Terminart gehört nie von selbst einer dazu: Es könnte irgendeiner sein.
     * Stand der Bogen nicht in der Nachricht, gilt sein Link nicht mehr, und er geht jetzt wie jeder andere hinaus (Terminbogen::vormerken).
     */
    public static function gebucht(\PraxisherzModul $k, int $person, string $art, int $id): void {
        if ($art === '' || !self::gibtEs()) return;
        $p = Termine::patientVon($k, $person);
        $tag = (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = ?', [$id])['tag'] ?? '');
        $e = null;
        foreach (self::laufend($k, (string)$p['nummer'], (string)$p['geburtsdatum']) as $x) if ($x['art'] === $art && $tag >= $x['von'] && $tag <= self::ende($x) && !self::lebt($x['termin'])) { $e = self::antwortenHolen($k, $x); break; }
        if (!$e) return;
        $neu = ['termin' => $id, 'weg' => 0];
        // Der frühere Termin ist abgesagt: Ausgefüllte Bögen von dort gelten auch hier
        $war = $e['termin'] !== null ? Speicher::tun("UPDATE terminboegen SET termin = CAST(? AS INTEGER) WHERE termin = CAST(? AS INTEGER) AND stand IN ('pruefen', 'da') AND geloest = 0 AND bogen IN (SELECT value FROM json_each(?))", [$id, $e['termin'], $e['boegen']]) : 0;
        if ($war) Laborwunsch::umziehen((int)$e['termin'], $id);
        if (!(int)$e['am'] && $e['auftrag'] !== '') {
            if (in_array($e['stand'], self::AUSGEFUELLT, true) || ($e['stand'] === 'bereit' && (int)$e['mit'])) {
                $d = self::auf($k, $e); unset($d['url'], $d['gilt']);
                Terminbogen::vomLink($k, $id, (string)$e['auftrag'], (int)(((array)json_decode((string)$e['boegen'], true))[0] ?? 0), $e['stand'] === 'bereit' ? 'unterwegs' : (string)$e['stand'], (int)$e['bogen_zeit'], $d, (bool)$e['achtung']);
                $neu['am'] = 1;
            } else { self::zurueckziehen($k, $e); $neu += self::LEER; }
        } elseif ((int)$e['am'] && !$war) $neu += self::LEER;
        self::aendern((string)$e['kennung'], $neu);
    }

    /** „Rückgängig“ gleich nach dem Vergeben: Der Bogen, der mit der Buchung umzog, hängt wieder am Link. War der Patient schneller, bleibt er am Termin. */
    public static function zurueckgeben(int $termin): void {
        $e = self::amTermin($termin);
        if (!$e) return;
        if ((int)$e['am'] && !Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ? AND stand = ?', [$e['auftrag'], $e['stand'] === 'bereit' ? 'unterwegs' : $e['stand']])) return;
        Speicher::tun('UPDATE einladungen SET termin = NULL, am = 0 WHERE kennung = ?', [$e['kennung']]);
    }

    /**
     * Der Termin gehört jetzt jemand anderem (in der Schreibsperre von Termine::zuordnen, vor Terminbogen::zugeordnet): Die Einladung bleibt bei dem, der eingeladen war, sein Fragebogen hängt wieder am Link.
     * @return bool hing hier eine?
     */
    public static function loesen(int $termin): bool {
        $e = self::amTermin($termin);
        if (!$e) return false;
        $b = (int)$e['am'] ? Speicher::zeile("SELECT * FROM terminboegen WHERE auftrag = ? AND geloest = 0 AND melden = '' AND stand IN ('unterwegs', 'pruefen', 'da')", [$e['auftrag']]) : null;
        if ($b) {
            Speicher::tun('DELETE FROM terminboegen WHERE auftrag = ?', [$b['auftrag']]);
            $neu = ['am' => 0] + ($b['stand'] === 'unterwegs' ? ['stand' => 'bereit'] : ['stand' => (string)$b['stand'], 'bogen_zeit' => (int)$b['zeit'], 'antwort' => (string)$b['daten'], 'achtung' => (int)$b['warn']]);
        } else $neu = (int)$e['am'] ? self::LEER : [];
        self::aendern((string)$e['kennung'], ['termin' => null] + $neu);
        return true;
    }

    /** Liegt der Termin nach dem Zeitraum, zu dem eingeladen war? Satz für die Meldung, '' = nein */
    public static function spaeter(int $termin): string {
        $e = self::amTermin($termin); $tag = (string)(Speicher::zeile('SELECT tag FROM termine WHERE id = CAST(? AS INTEGER)', [$termin])['tag'] ?? '');
        return $e && $tag > $e['bis'] ? 'Der Termin liegt nach dem gewünschten Zeitraum (bis ' . Zeit::kurz((string)$e['bis']) . ').' : '';
    }

    /** Fragebögen, die zu diesem Termin gehören, weil der Patient dazu eingeladen war; [] = es gilt der der Terminart. @return list<int> */
    public static function boegen(int $termin): array {
        $e = self::amTermin($termin);
        return $e ? array_map('intval', (array)json_decode((string)$e['boegen'], true)) : [];
    }

    // ---- Voruntersuchung --------------------------------------------------------------------------------------------

    /** Für „Termin vergeben“: Was gehört zu diesem Patienten? @return array{art:string, name:string, davor:string, davor_name:string, von:int, bis:int, tage:list<string>}|null */
    public static function auskunft(\PraxisherzModul $k, array $patient): ?array {
        $e = array_values(array_filter(self::laufend($k, (string)($patient['nummer'] ?? ''), (string)($patient['geburtsdatum'] ?? '')), static fn(array $x): bool => !self::lebt($x['termin'])))[0] ?? null;
        if (!$e) return null;
        $name = static fn(string $a): string => $a === '' ? '' : (string)(Terminarten::eine($a)['name'] ?? '');
        $vor = (int)$e['ohne'] || $name((string)$e['vor_art']) === '' ? '' : (string)$e['vor_art'];
        return ['art' => (string)$e['art'], 'name' => $name((string)$e['art']), 'davor' => $vor, 'davor_name' => $name($vor), 'von' => (int)$e['vor_von'], 'bis' => (int)$e['vor_bis'], 'tage' => [(string)$e['von'], (string)$e['bis']]];
    }

    /** Fehlt vor diesem Termin noch die Voruntersuchung? null = nein. @param array<string,mixed> $t mit id, tag, stand @return array{art:string, name:string, von:int, bis:int}|null */
    public static function fehltDavor(array $t): ?array {
        if (!in_array($t['stand'], ['gebucht', 'vorgemerkt'], true) || !self::gibtEs()) return null;
        $e = self::amTermin((int)$t['id']);
        if (!$e || $e['vor_art'] === '' || (int)$e['ohne'] || !($a = Terminarten::eine((string)$e['vor_art']))) return null;
        return self::davorAm($e, (string)$t['tag']) !== '' ? null : ['art' => (string)$e['vor_art'], 'name' => (string)$a['name'], 'von' => (int)$e['vor_von'], 'bis' => (int)$e['vor_bis']];
    }

    /** Tag der Voruntersuchung: die, die mit dem Termin verbunden ist, sonst eine dieser Terminart in den Tagen davor; '' = keine. $tag = Tag des Termins */
    private static function davorAm(array $e, string $tag): string {
        $d = Mehrere::davor((int)$e['termin']);
        if ($d && in_array($d['stand'], ['vorgemerkt', 'gebucht', 'da', 'fertig'], true)) return $d['tag'];
        return (string)(Speicher::zeile('SELECT tag FROM termine WHERE person = (SELECT person FROM termine WHERE id = CAST(? AS INTEGER)) AND terminart = ? AND tag < ? AND tag >= ? AND stand IN ' . self::LEBT . ' ORDER BY tag DESC LIMIT 1',
            [$e['termin'], $e['vor_art'], $tag, Zeit::plus($tag, -max(self::NOTFALLS[1], (int)$e['vor_bis']))])['tag'] ?? '');
    }

    /** Dieser neue Termin und sein Gegenstück gehören zusammen: zuerst die Voruntersuchung, dann der Termin, zu dem eingeladen war. */
    public static function zusammen(\PraxisherzModul $k, int $termin, string $wer): void {
        $t = self::gibtEs() ? Speicher::zeile('SELECT id, person, terminart, tag, verbund FROM termine WHERE id = CAST(? AS INTEGER)', [$termin]) : null;
        if (!$t) return;
        $p = Termine::patientVon($k, (int)$t['person']);
        $l = array_filter(self::laufend($k, (string)$p['nummer'], (string)$p['geburtsdatum']), static fn(array $e): bool => $e['vor_art'] !== '' && self::lebt($e['termin']));
        usort($l, static fn(array $a, array $b): int => strcmp((string)$a['quartal'], (string)$b['quartal']));      // der nächste Termin danach zuerst
        foreach ($l as $e) {
            $haupt = (int)$e['termin']; $vor = $t['terminart'] === $e['vor_art'] ? $termin : 0;
            if ($termin === $haupt) $vor = (int)(Speicher::zeile("SELECT id FROM termine WHERE person = CAST(? AS INTEGER) AND terminart = ? AND tag < ? AND tag >= ? AND stand IN ('vorgemerkt', 'gebucht') AND verbund IS NULL ORDER BY tag DESC LIMIT 1",
                [$t['person'], $e['vor_art'], $t['tag'], Zeit::plus((string)$t['tag'], -max(self::NOTFALLS[1], (int)$e['vor_bis']))])['id'] ?? 0);
            if ($vor && Mehrere::verbinden($vor, $haupt, (int)$e['vor_von'], (int)$e['vor_bis'], $wer)) return;
        }
    }

    /** „Nicht nötig“: gilt bis zur nächsten Einladung. */
    public static function ohneDavor(int $termin): void { Speicher::tun('UPDATE einladungen SET ohne = 1 WHERE termin = CAST(? AS INTEGER)', [$termin]); }

    // ---- Ausgefüllt, aber kein Termin -------------------------------------------------------------------------------

    /** Fragebogen ausgefüllt, aber kein Termin dazu; noch nicht weggeräumt. Gibt es danach einen dieser Terminart, auch in einem anderen Quartal, ist nichts zu klären. @return list<array<string,mixed>> Zeilen aus einladungen */
    public static function ohneTermin(\PraxisherzModul $k): array {
        return array_values(array_filter(Speicher::zeilen("SELECT e.* FROM einladungen e LEFT JOIN termine t ON t.id = e.termin AND t.stand IN " . self::LEBT . " WHERE e.am = 0 AND e.weg = 0 AND e.stand IN ('pruefen', 'da') AND t.id IS NULL ORDER BY e.bogen_zeit, e.kennung LIMIT 100"),
            static fn(array $e): bool => !self::termineDazu($k, $e)));
    }

    /** Termine dieses Patienten mit der Terminart der Einladung, die beim Ausfüllen noch bevorstanden. @return list<array<string,mixed>> */
    private static function termineDazu(\PraxisherzModul $k, array $e): array {
        $p = $e['art'] === '' ? null : self::patient($k, $e);
        $ab = Zeit::tagVon((int)$e['bogen_zeit'] ?: Zeit::jetzt());
        return $p ? array_values(array_filter(Termine::fuerPatient($k, $p), static fn(array $t): bool => $t['terminart'] === $e['art'] && $t['tag'] >= $ab && in_array($t['stand'], ['halten', 'vorgemerkt', 'gebucht', 'da', 'fertig'], true))) : [];
    }
    public static function wegraeumen(string $kennung): void { Speicher::tun('UPDATE einladungen SET weg = 1 WHERE kennung = ?', [$kennung]); }

    /** „Termin vergeben“ an dieser Zeile: Der Patient steht dann schon da, in der Adresse nur eine Kennung. @return string Ziel innerhalb des Moduls */
    public static function termin(\PraxisherzModul $k, string $kennung, string $login): string {
        $e = Speicher::zeile('SELECT * FROM einladungen WHERE kennung = ?', [$kennung]);
        $p = $e ? self::patient($k, $e) : null;
        if (!$p) throw new \InvalidArgumentException('Diesen Patienten gibt es so nicht mehr im Verzeichnis.');
        return '/vergeben?' . ($e['art'] !== '' ? 'art=' . $e['art'] . '&' : '') . 'wunsch=' . max(Zeit::plus(Zeit::heute(), 1), (string)$e['von']) . '&vorgang=' . self::merken($k, $p, $login);
    }

    /** @param array<string,string> $patient */
    public static function merken(\PraxisherzModul $k, array $patient, string $login): string {
        return Anliegen::merkenDaten($k, ['vorgang' => '', 'fuer' => '', 'patient' => $patient, 'handy' => Kontakt::vorschlag($patient)['handy'], 'rueckruf' => '', 'anlass' => '', 'rezept' => false, 'au' => false], $login);
    }

    public static function pruefwert(): string { $z = (array)Speicher::zeile("SELECT COUNT(*) AS n, COALESCE(SUM(am), 0) AS a, COALESCE(SUM(ohne), 0) AS o, COALESCE(SUM(weg), 0) AS w, COALESCE(SUM(stand IN ('pruefen', 'da')), 0) AS d, COALESCE(SUM(termin), 0) AS t FROM einladungen"); return $z['n'] ? implode('.', $z) : ''; }

    // ---- Zurück an das Modul Auswertung, Aufräumen ------------------------------------------------------------------

    /** Stand je Patientennummer für das Modul Auswertung (einladungen.json), bei zwei Einladungen der zuletzt geschickten: Fragebogen, Tag des Termins, Voruntersuchung. Keine Uhrzeit, Terminart oder Namen. Geschrieben nur bei einer Änderung. Wirft nie. */
    public static function melden(\PraxisherzModul $k): void {
        try {
            self::artenMelden();
            if (($o = self::ordner()) === '' || (!is_file("$o/einladungen.json") && !self::gibtEs())) return;
            $aus = [];
            foreach (Speicher::zeilen('SELECT e.*, t.tag FROM einladungen e LEFT JOIN termine t ON t.id = e.termin AND t.stand IN ' . self::LEBT . ' ORDER BY e.zeit, e.quartal') as $e) {
                try { $d = json_decode($k->entschluesseln((string)$e['daten'], 'termin'), true); } catch (\Throwable) { continue; }
                $stand = (int)$e['am'] ? (string)(Speicher::zeile('SELECT stand FROM terminboegen WHERE auftrag = ?', [$e['auftrag']])['stand'] ?? '') : (string)$e['stand'];
                if ($stand === '' && $e['tag'] !== null) $stand = (string)(Speicher::zeile('SELECT stand FROM terminboegen WHERE termin = CAST(? AS INTEGER) AND geloest = 0 ORDER BY zeit DESC LIMIT 1', [$e['termin']])['stand'] ?? '');
                $vor = '';
                if ($e['tag'] !== null && $e['vor_art'] !== '') $vor = (int)$e['ohne'] ? 'ohne' : (self::davorAm($e, (string)$e['tag']) ?: 'fehlt');
                $aus[(string)$d['nummer']] = ['bogen' => in_array($stand, self::AUSGEFUELLT, true) ? 'da' : (in_array($stand, ['unterwegs', 'bereit'], true) && ((int)$e['mit'] || $e['tag'] !== null) ? 'offen' : ''), 'termin' => (string)$e['tag'], 'vor' => $vor];
            }
            ksort($aus, SORT_STRING);
            $alt = json_decode((string)@file_get_contents("$o/einladungen.json"), true);
            if (!is_array($alt) || ($alt['einladungen'] ?? null) != $aus) self::ablegen("$o/einladungen.json", ['format' => 1, 'zeit' => time(), 'einladungen' => (object)$aus]);
        } catch (\Throwable $e) { error_log('kalender einladung: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
    }

    /** Stündliche Pflege, in der Schreibsperre: Das Quartal ist vorbei. Ausgefülltes ohne Termin bleibt noch, damit jemand anrufen kann. */
    public static function loeschen(): void {
        Speicher::tun('UPDATE einladungen SET termin = NULL WHERE termin IS NOT NULL AND termin NOT IN (SELECT id FROM termine)');
        Speicher::tun("DELETE FROM einladungen WHERE quartal < ? AND NOT (am = 0 AND weg = 0 AND termin IS NULL AND stand IN ('pruefen', 'da') AND bogen_zeit > CAST(? AS INTEGER))", [Regeln::quartal(Zeit::heute())[0], time() - self::AUFHEBEN * 86400]);
    }
}
