<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Aufträge des Telefons (kalender_telefon/menue/auftraege): halten, buchen, wunsch (MenueWunsch), loslassen. Jeder Auftrag wird durch Umbenennen beansprucht und in einer Schreibsperre erledigt; die Antwort steht erst in der
 * Datenbank, dann als Datei da. Derselbe Auftrag bekommt immer dieselbe Antwort, ein Anruf bucht höchstens einmal, und nach Ablauf der Frist wird nie mehr gebucht: Was der Anrufer gehört hat, stimmt.
 * Die Antwort ist für alle gleich, ob bekannt oder nicht; warum nichts geht, steht nirgends. Die Rufnummer kommt nur versiegelt herüber und steht hier nur als Prüfwert und verschlüsselt am Termin.
 */
final class MenueAuftrag {
    public const INFO = 'praxisherz-menue-v1';
    private const NAME = '/^([0-9a-f]{32})\.json$/D';
    /** Größer ist kein Auftrag (Bytes). */
    public const GROSS = 4096;
    /** So lange gilt ein Auftrag höchstens, auch wenn er mehr verlangt (Sekunden) */
    private const FRIST = ['halten' => 12, 'buchen' => 8, 'wunsch' => 300, 'loslassen' => 300];
    private const NEIN = ['halten' => ['stand' => 'voll'], 'buchen' => ['stand' => 'weg'], 'wunsch' => ['stand' => 'zu'], 'loslassen' => ['stand' => 'zu']];
    /** Darauf wartet das Telefon nicht. */
    private const OHNE_ANTWORT = ['wunsch', 'loslassen'];
    /** Grenzen gegen massenhaftes Buchen, fest und für alle gleich. Gezählt wird nur, was über das Menü geschah, nie, ob jemand Termine hat. */
    private const JE_NUMMER_HALTEN = 6;      // Anrufe mit derselben Nummer in 60 Minuten
    private const JE_NUMMER_BUCHEN = 3;      // Buchungen mit derselben Nummer in 24 Stunden
    private const GLEICHZEITIG = 3;          // Anrufe, die gerade Zeiten halten
    private const IN_30_MINUTEN = 10;        // Buchungen, alle zusammen
    private const AM_TAG = 30;
    /** Was liegen bleibt, ist nach zehn Minuten weg. */
    private const REST = 600;

    // ---- Hülle ------------------------------------------------------------------------------------------------------

    /**
     * Hülle öffnen: X25519 + HKDF-SHA256 + ChaCha20-Poly1305. $art = auftrag | patient, $name = Dateiname ohne .json; beides ist mit versiegelt, eine Hülle passt also nur zu ihrer Datei.
     * @return array<string,mixed>|null null = nicht für uns, verändert oder kein JSON
     */
    public static function oeffnen(array $schluessel, string $roh, string $art, string $name): ?array {
        $d = json_decode($roh, true);
        $teil = static function (string $f, int $laenge) use ($d): string {
            $t = is_array($d) && is_string($d[$f] ?? null) && preg_match('/^[A-Za-z0-9_-]+$/D', $d[$f]) ? base64_decode(strtr($d[$f], '-_', '+/'), true) : false;
            return is_string($t) && ($laenge ? strlen($t) === $laenge : strlen($t) > 16) ? $t : '';
        };
        [$epk, $nonce, $ct] = [$teil('epk', 32), $teil('nonce', 12), $teil('ct', 0)];
        if (!is_array($d) || ($d['format'] ?? null) !== 1 || $epk === '' || $nonce === '' || $ct === '') return null;
        try {
            $k = hash_hkdf('sha256', sodium_crypto_scalarmult($schluessel['geheim'], $epk), 32, self::INFO, $epk . $schluessel['pk']);
            $klar = sodium_crypto_aead_chacha20poly1305_ietf_decrypt($ct, self::INFO . '|' . $art . '|' . $name, $nonce, $k);
        } catch (\SodiumException) { return null; }
        $k = is_string($klar) ? json_decode($klar, true) : null;
        return is_array($k) && ($k['format'] ?? null) === 1 ? $k : null;
    }

    // ---- Eine Runde -------------------------------------------------------------------------------------------------

    /** Namen im Ordner; Verweise und zu Großes ist gleich weg. @return list<string> */
    public static function dateien(string $unter, string $muster): array {
        $o = [];
        clearstatcache();
        foreach (@scandir($ordner = Menue::ordner($unter)) ?: [] as $n) {
            if (!preg_match($muster, $n)) continue;
            if (is_link($f = $ordner . '/' . $n) || !is_file($f) || (int)@filesize($f) > self::GROSS) { @unlink($f); continue; }
            $o[] = $n;
        }
        return $o;
    }

    /** Wartet gerade ein Anrufer? Dann hat das Zuordnen Zeit. */
    public static function wartet(): bool { return self::dateien('auftraege', self::NAME) !== []; }

    /**
     * Alles beanspruchen, öffnen und der Reihe nach erledigen; dazu, was nach einem Abbruch in arbeit/ liegt. Die Dateinamen sind zufällig, es zählt die Zeit im Auftrag; bei gleicher Zeit „loslassen“ zuletzt.
     * @return array<string,int> Zahl je Ausgang, zum Beispiel ['gebucht' => 1]
     */
    public static function runde(\PraxisherzModul $k): array {
        foreach (self::dateien('auftraege', self::NAME) as $n) @rename(Menue::ordner('auftraege') . '/' . $n, Menue::ordner('arbeit') . '/' . $n);
        $liste = $zahl = [];
        foreach (self::dateien('arbeit', self::NAME) as $n) {
            $d = self::oeffnen(Menue::schluessel($k), (string)@file_get_contents(Menue::ordner('arbeit') . '/' . $n), 'auftrag', substr($n, 0, 32));
            if (!$d || !is_string($d['art'] ?? null) || !isset(self::FRIST[$d['art']])) { @unlink(Menue::ordner('arbeit') . '/' . $n); $zahl['unlesbar'] = ($zahl['unlesbar'] ?? 0) + 1; continue; }
            $liste[substr($n, 0, 32)] = $d;
        }
        uasort($liste, static fn(array $a, array $b): int => [is_int($a['zeit'] ?? null) ? $a['zeit'] : 0, $a['art'] === 'loslassen'] <=> [is_int($b['zeit'] ?? null) ? $b['zeit'] : 0, $b['art'] === 'loslassen']);
        $fehler = null;
        foreach ($liste as $auftrag => $d) try {
            $a = self::erledigen($k, (string)$auftrag, $d);
            $datei = Menue::ordner('arbeit') . '/' . $auftrag . '.json';
            // Erst wenn die Antwort dasteht, ist der Auftrag erledigt; sonst antwortet die nächste Runde noch einmal
            if (in_array($d['art'], self::OHNE_ANTWORT, true) || Menue::schreiben(Menue::ordner('antworten') . '/' . $auftrag . '.json', (string)json_encode(['format' => 1, 'auftrag' => (string)$auftrag] + $a))) @unlink($datei);
            $zahl[$a['stand']] = ($zahl[$a['stand']] ?? 0) + 1;
        } catch (\Throwable $e) { $fehler = $e; }                                                     // bleibt liegen: Kommt die nächste Runde zu spät, heißt es „weg“
        if ($fehler) throw $fehler;
        return $zahl;
    }

    /** Reste, die niemand mehr abholt (Dienst und Pflege). */
    public static function reste(): void {
        foreach (['', 'auftraege', 'arbeit', 'antworten', 'patient'] as $u) foreach (@scandir($o = Menue::ordner($u)) ?: [] as $n) {
            // Zuordnungen (patient, arbeit/p-…) räumt MenuePatient weg; schluessel.json, bereit.json und telefon.json bleiben
            $weg = str_starts_with($n, '.') ? str_ends_with($n, '.tmp') : in_array($u, ['auftraege', 'antworten'], true) || ($u === 'arbeit' && preg_match(self::NAME, $n));
            if ($weg && abs(time() - (int)@filemtime($o . '/' . $n)) > self::REST) @unlink($o . '/' . $n);
        }
    }

    // ---- Ein Auftrag ------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> Antwort */
    private static function erledigen(\PraxisherzModul $k, string $auftrag, array $d): array {
        $tun = static fn(callable $was): array => Speicher::schreiben(static function () use ($auftrag, $was, $d): array {
            if ($da = Speicher::zeile('SELECT antwort FROM menue_auftraege WHERE auftrag = ?', [$auftrag])) return json_decode((string)$da['antwort'], true) ?? self::NEIN[$d['art']];
            $a = $was();
            Speicher::tun('INSERT INTO menue_auftraege(auftrag, zeit, antwort) VALUES(?, ?, ?)', [$auftrag, Zeit::jetzt(), json_encode($a)]);
            return $a;
        });
        try { return $tun(static fn(): array => self::handeln($k, $d)); }
        catch (Belegt) {                                                                              // alles zurück, kein Termin; jetzt das Nein merken und die Zeiten freigeben
            return $tun(static function () use ($d): array { Menue::anrufFrei((string)$d['anruf']); return self::NEIN[$d['art']]; });
        }
    }

    /** In der Schreibsperre: Erst hier zählt die Uhr. */
    private static function handeln(\PraxisherzModul $k, array $d): array {
        $art = $d['art']; $nein = self::NEIN[$art];
        $anruf = is_string($d['anruf'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $d['anruf']) ? $d['anruf'] : '';
        if ($anruf === '') return $nein;
        $jetzt = Zeit::jetzt();
        if ($art === 'loslassen') {                                                                   // auch verspätet: Aufgelegt ist aufgelegt
            Menue::anrufFrei($anruf);
            Speicher::tun("INSERT OR REPLACE INTO menue_auftraege(auftrag, zeit, antwort) VALUES(?, ?, 'zu')", [$anruf, $jetzt]);
            return $nein;
        }
        $zeit = is_int($d['zeit'] ?? null) && is_int($d['bis'] ?? null) && $d['zeit'] <= $jetzt + 5 && $jetzt <= min($d['bis'], $d['zeit'] + self::FRIST[$art]);
        $nummer = is_string($d['nummer'] ?? null) && preg_match('/^\+[1-9][0-9]{5,14}$/D', $d['nummer']) ? $d['nummer'] : '';
        if ($art === 'wunsch') { if ($zeit && $nummer !== '') MenueWunsch::merken($k, $d, $anruf, $nummer); return $nein; }
        $zu = Speicher::zahl('SELECT COUNT(*) FROM menue_auftraege WHERE auftrag = ?', [$anruf]) > 0;
        Menue::abgelaufen();
        $a = !$zeit || $nummer === '' || $zu ? null : ($art === 'halten' ? self::halten($k, $anruf, Speicher::pruefwert($k, 'menue|' . $nummer), $d) : self::buchen($k, $d, $anruf, $nummer));
        if ($a) return $a;
        if ($art === 'buchen') Menue::anrufFrei($anruf);
        return $nein;
    }

    /**
     * Freiwillig nennt der Auftrag die feste Nummer der Terminart (terminart); ohne sie ist der Akuttermin gemeint. Eine unbekannte oder ausgeschaltete ist wie „nichts frei“. Die Grenzen je Rufnummer
     * gelten über alle Terminarten zusammen. @return array<string,mixed>|null null = nichts frei oder eine Grenze
     */
    private static function halten(\PraxisherzModul $k, string $anruf, string $nummer, array $d): ?array {
        $a = !array_key_exists('terminart', $d) ? Terminarten::eine(Menue::art()) : (is_int($d['terminart']) ? Speicher::zeile('SELECT * FROM terminarten WHERE nr = CAST(? AS INTEGER)', [$d['terminart']]) : null);
        if (!$a) return null;
        $dazu = array_key_exists('terminart', $d) ? ['terminart' => (int)$a['nr']] : [];
        // Derselbe Anruf noch einmal: dieselben Zeiten, solange er sie hält
        if ($da = Speicher::zeilen('SELECT wahl, beginn, stand, nummer, terminart FROM menue WHERE anruf = ? ORDER BY wahl', [$anruf])) {
            $da = array_filter($da, static fn(array $z): bool => $z['stand'] === 'gehalten' && $z['nummer'] === $nummer && $z['terminart'] === $a['kennung']);
            return $da ? self::frei(array_values($da)) + $dazu : null;
        }
        if (!Menue::nimmtAn((string)$a['kennung']) || !self::erlaubt($nummer)
            || Speicher::zahl('SELECT COUNT(DISTINCT anruf) FROM menue WHERE nummer = ? AND zeit > CAST(? AS INTEGER)', [$nummer, Zeit::jetzt() - 3600]) >= self::JE_NUMMER_HALTEN
            || Speicher::zahl("SELECT COUNT(DISTINCT anruf) FROM menue WHERE stand = 'gehalten'") >= self::GLEICHZEITIG) return null;
        $o = [];
        foreach (MenueAngebot::fuerAnruf($a, Oeffnung::paket($k)) as $p) {
            if (!($b = Menue::belegen($a, $p['tag'], $p, $p['raum']))) continue;
            $o[] = ['wahl' => count($o) + 1, 'beginn' => $p['beginn']];
            Speicher::tun("INSERT INTO menue(anruf, wahl, terminart, tag, beginn, ende, bis, stand, zellen, fenster, kontingent, nummer, zeit) VALUES(?, ?, ?, ?, ?, ?, ?, 'gehalten', ?, ?, ?, ?, ?)",
                [$anruf, count($o), $a['kennung'], $p['tag'], $p['beginn'], $p['ende'], Zeit::jetzt() + Menue::HALTEN, $b['zellen'], $b['fenster'], $b['kontingent'], $nummer, Zeit::jetzt()]);
        }
        return $o ? self::frei($o) + $dazu : null;
    }

    private static function frei(array $zeilen): array { return ['stand' => 'frei', 'zeiten' => array_map(static fn(array $z): array => ['nr' => (int)$z['wahl'], 'beginn' => (int)$z['beginn']], $zeilen)]; }

    /** Grenzen für Buchungen; geprüft beim Halten und noch einmal beim Buchen. */
    private static function erlaubt(string $nummer): bool {
        $seit = static fn(int $ab, string $und = '', array $w = []): int => Speicher::zahl("SELECT COUNT(*) FROM menue WHERE stand = 'gebucht' AND zeit > CAST(? AS INTEGER)" . $und, [$ab, ...$w]);
        $jetzt = Zeit::jetzt();
        return $seit($jetzt - 86400, ' AND nummer = ?', [$nummer]) < self::JE_NUMMER_BUCHEN && $seit($jetzt - 1800) < self::IN_30_MINUTEN && $seit((int)Zeit::punkt(Zeit::heute(), 0) - 1) < self::AM_TAG;
    }

    /**
     * Gehaltene Zeit in einen Termin verwandeln. In fünf Minuten kann sich viel ändern (Tag gesperrt, Arzt fällt aus, geschlossen, Höchstzahl): Die eigene Zeit wird kurz freigegeben, neu gerechnet und nur
     * dann wieder belegt, wenn sie jetzt noch jedem frei stünde. @return array<string,mixed>|null null = geht nicht mehr; Belegt = ebenso, dann war schon etwas geschrieben
     */
    private static function buchen(\PraxisherzModul $k, array $d, string $anruf, string $nummer): ?array {
        $vorgang = is_string($d['vorgang'] ?? null) && preg_match(Anliegen::VORGANG, $d['vorgang']) ? $d['vorgang'] : '';
        $hash = Speicher::pruefwert($k, 'menue|' . $nummer);
        $z = is_int($d['nr'] ?? null) ? Speicher::zeile("SELECT * FROM menue WHERE anruf = ? AND wahl = CAST(? AS INTEGER) AND stand = 'gehalten' AND nummer = ?", [$anruf, $d['nr'], $hash]) : null;
        if (!$z || $vorgang === '' || (int)$z['beginn'] <= Zeit::jetzt() || !self::erlaubt($hash)
            || Speicher::zahl('SELECT (SELECT COUNT(*) FROM vorgaenge WHERE vorgang = ?) + (SELECT COUNT(*) FROM menue WHERE vorgang = ?)', [$vorgang, $vorgang])) return null;
        Menue::anrufFrei($anruf, (int)$z['nr']);
        Menue::kaestchenFrei($z);
        Speicher::tun("UPDATE menue SET stand = 'frei' WHERE nr = ?", [$z['nr']]);                    // sonst zählte die eigene Haltung bei der Höchstzahl mit
        $a = Terminarten::eine((string)$z['terminart']) ?? throw new Belegt('Terminart fehlt.');
        $f = Frei::tag((string)$z['terminart'], (string)$z['tag'], Oeffnung::paket($k));
        $p = array_values(array_filter($f['plaetze'], static fn(array $p): bool => $p['frei'] && $p['beginn'] === (int)$z['beginn'] && $p['ende'] === (int)$z['ende']))[0] ?? throw new Belegt('Diese Zeit ist nicht mehr frei.');
        $b = Menue::belegen($a, (string)$z['tag'], $p, array_column($f['fenster'], null, 'id')[$p['fenster']]) ?? throw new Belegt('Diese Zeit ist nicht mehr frei.');
        $t = Termine::menue($k, $b + $z, $nummer, $vorgang);
        Speicher::tun("UPDATE menue SET stand = 'gebucht', termin = ?, vorgang = ?, zeit = ?, zellen = ?, fenster = ?, kontingent = ? WHERE nr = ?", [$t['id'], $vorgang, Zeit::jetzt(), $b['zellen'], $b['fenster'], $b['kontingent'], $z['nr']]);
        return ['stand' => 'gebucht', 'beginn' => (int)$z['beginn'], 'sms' => $t['sms']];
    }
}
