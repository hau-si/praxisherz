<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Akuttermine auf der Homepage (docs/MODUL-SCHNITTSTELLE.md, „Akuttermin online“). Grundsatz: Wem die Zeit gehört, der vergibt sie. Jede Zeit, die hinausgeht, belegt
 * hier vorher eigene Kästchen (Tabelle online); ans Team zurück kommt sie erst, wenn die Homepage bestätigt hat, dass sie nach dem Wegfall niemand gebucht hat – nie
 * durch Zeitablauf. Der Kalender macht das Angebot, das Modul Homepage ist nur der Bote, das Plugin entscheidet nur „frei oder nicht“.
 * Austauschordner homepage_kalender: soll.json hinaus (ohne Patienten), ist.json und eingang/ herein. Alles läuft über schritt(), im Dienst und nach jedem Klick.
 */
final class Online {
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_kalender';
    /** Online geht vorerst nur die mitgelieferte Terminart (Umstellung auf Fassung 4). */
    public static function art(): string { return Speicher::wert('online_art'); }
    public const ANTEILE = [33 => 'jede dritte Zeit', 50 => 'jede zweite Zeit', 67 => 'zwei von drei Zeiten'];
    public const TAGE_MAX = 14;
    /** Ab wann ein Tag online geht; die Uhrzeit ist die Vorgabe des Feldes daneben (Minuten, null = keine). */
    public const FREIGABE = ['sofort' => ['sofort', null], 'abend' => ['am Abend vorher ab', 1080], 'tag' => ['am selben Tag ab', 420]];
    /** Neue Zeiten kommen gesammelt zur vollen zehnten Minute dazu: Sonst verriete das Angebot, was in der Praxis gerade geschah. */
    private const SAMMELN = 600;
    /** So viele freie Zeiten behält das Team heute mindestens. */
    private const TEAM_MIN = 2;
    private const HOECHSTENS = 200;
    /** Sekunden ohne gelungenen Kontakt: gelb, rot. */
    public const GELB = 180;
    public const ROT = 900;
    /** Lebenszeichen für das Modul Homepage. */
    private const LEBT = 20;
    public const PLUGIN = '0.16.0';
    /** So viele unlesbare Buchungen am Tag halten die Online-Buchung an. */
    private const UNLESBAR = 3;

    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Terminarten, die online buchbar sind. @return list<array<string,mixed>> */
    public static function arten(): array { return Speicher::zeilen('SELECT * FROM terminarten WHERE online = 1 AND aktiv = 1 ORDER BY pos, kennung'); }

    public static function ordnerDa(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** Warum lässt sich Online gerade nicht einschalten? '' = geht. */
    public static function geht(\PraxisherzModul $k, string $art): string {
        return match (true) {
            !self::ordnerDa() => 'Dafür braucht es das Modul Homepage (Einrichtung → Module).',
            !$k->nachrichtenBereit()['sms'] => 'Dafür braucht es SMS (Einrichtung → Verbindungen): Die Bestätigung geht nur an die Handynummer.',
            !(int)(Terminarten::eine($art)['aktiv'] ?? 0) => 'Diese Terminart ist ausgeschaltet. Bitte zuerst bei „Vergeben“ auf „ja“ stellen.',
            !array_filter(Terminarten::zeiten($art)) => 'Bitte zuerst Terminzeiten eintragen.',
            default => '',
        };
    }

    /** Haken „Diese Zeiten sind in T2med gesperrt“: wer, wann und für welche Zeiten. @return array{name:string, zeit:int, zeiten:array<string,list<array{0:int,1:int}>>}|null */
    public static function haken(string $art): ?array { $d = json_decode(Speicher::wert('online_haken.' . $art), true); return is_array($d) && is_array($d['zeiten'] ?? null) ? $d : null; }
    /** Haken „Notfall- und Krisenwörter sind ärztlich geprüft“. @return array{name:string, zeit:int}|null */
    public static function woerterHaken(): ?array { $d = json_decode(Speicher::wert('woerter_haken'), true); return is_array($d) ? $d : null; }

    /** Zeiten, die noch niemand als in T2med gesperrt bestätigt hat; sie gehen erst nach dem Haken hinaus. '' = alle bestätigt */
    public static function unbestaetigt(string $art): string {
        $h = self::haken($art);
        $o = [];
        foreach (Terminarten::zeiten($art) as $t => $z) foreach ($z as [$von, $bis]) if (!self::bestaetigt($h, $t, $von, $bis)) $o[] = Zeit::TAGE[$t] . ' ' . Zeit::uhr($von) . '–' . Zeit::uhr($bis);
        return implode(', ', $o);
    }
    private static function bestaetigt(?array $haken, string $wochentag, int $von, int $bis): bool {
        return (bool)array_filter((array)($haken['zeiten'][$wochentag] ?? []), static fn(array $f): bool => $von >= $f[0] && $bis <= $f[1]);
    }

    /**
     * „Online buchen“ speichern: online, vorlauf_tage (0 = heute und der nächste Termintag), vorlauf_min, homepage_anteil, freigabe (sofort | abend | tag) mit freigabe_abend
     * oder freigabe_tag („18:00“; fehlt freigabe, bleibt sie); gesperrt und woerter = die beiden Haken.
     * Einschalten geht nur mit beiden; neue Zeiten gehen erst hinaus, wenn „gesperrt“ für sie bestätigt ist. @return string Meldung
     */
    public static function speichern(\PraxisherzModul $k, string $kennung, array $in, string $wer): string {
        $a = Terminarten::eine($kennung);
        if (!$a || $kennung !== self::art()) throw new \InvalidArgumentException('Diese Terminart gibt es online noch nicht.');
        $zahl = static fn(string $f, int $sonst): int => is_scalar($in[$f] ?? null) && ctype_digit(trim((string)$in[$f])) ? (int)$in[$f] : $sonst;
        $tage = $zahl('vorlauf_tage', -1); $min = $zahl('vorlauf_min', -1); $anteil = $zahl('homepage_anteil', -1);
        if ($tage < 0 || $tage > self::TAGE_MAX) throw new \InvalidArgumentException('Buchbar: bitte „heute und am nächsten Termintag“ oder 1 bis ' . self::TAGE_MAX . ' Tage.');
        if ($min < 5 || $min > 240) throw new \InvalidArgumentException('Online buchbar bis: bitte 5 bis 240 Minuten vorher.');
        if (!isset(self::ANTEILE[$anteil])) throw new \InvalidArgumentException('Bitte wählen, wie viele Zeiten online gehen.');
        [$frei, $uhr] = [(string)$a['freigabe'], (int)$a['freigabe_uhr']];
        if (array_key_exists('freigabe', $in)) {
            if (!is_string($in['freigabe']) || !isset(self::FREIGABE[$in['freigabe']])) throw new \InvalidArgumentException('Bitte wählen, wann die Zeiten online gehen.');
            $frei = $in['freigabe'];
            if ($frei !== 'sofort') {
                $u = is_string($in['freigabe_' . $frei] ?? null) ? trim($in['freigabe_' . $frei]) : Zeit::uhr((int)self::FREIGABE[$frei][1]);
                if (!preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/D', $u, $m)) throw new \InvalidArgumentException('Zeiten gehen online: bitte eine Uhrzeit wie 18:00.');
                $uhr = (int)$m[1] * 60 + (int)$m[2];
            }
        }
        $an = !empty($in['online']); $war = (int)$a['online'] === 1;
        if ($an && ($grund = self::geht($k, $kennung)) !== '') throw new \InvalidArgumentException($grund);
        $wer = mb_substr($wer, 0, 120);
        Speicher::schreiben(static function () use ($kennung, $in, $wer, $an, $war, $tage, $min, $anteil, $frei, $uhr): void {
            if (!empty($in['gesperrt'])) {
                Speicher::setzen('online_haken.' . $kennung, (string)json_encode(['name' => $wer, 'zeit' => Zeit::jetzt(), 'zeiten' => Terminarten::zeiten($kennung)], JSON_UNESCAPED_UNICODE));
                // Dieselbe Bestätigung wie der Hinweis über den Terminzeiten, wenn nur diese Terminart Zeiten hat
                if (!array_filter(Terminarten::liste(), static fn(array $x): bool => $x['kennung'] !== $kennung && Terminarten::zeitenText((string)$x['kennung']) !== '')) Terminarten::t2medErledigt();
            }
            if (!empty($in['woerter'])) Speicher::setzen('woerter_haken', (string)json_encode(['name' => $wer, 'zeit' => Zeit::jetzt()], JSON_UNESCAPED_UNICODE));
            if ($an && !$war && (empty($in['gesperrt']) || !self::woerterHaken())) throw new \InvalidArgumentException('Zum Einschalten bitte beide Haken setzen.');
            Speicher::tun('UPDATE terminarten SET online = ?, vorlauf_tage = ?, vorlauf_min = ?, homepage_anteil = ?, freigabe = ?, freigabe_uhr = ? WHERE kennung = ?', [(int)$an, $tage, $min, $anteil, $frei, $uhr, $kennung]);
            if ($an && (!$war || !empty($in['gesperrt']))) Speicher::setzen('online_sammel', '0');      // bewusst geklickt: neue Zeiten gleich anbieten
        });
        self::schritt($k);
        return $an && !$war ? 'Online-Buchung eingeschaltet. Die ersten Zeiten stehen in etwa einer Minute auf der Homepage' . ($frei === 'sofort' ? '.' : ', die für den nächsten Termintag ' . self::freigabeText(['freigabe' => $frei, 'freigabe_uhr' => $uhr]) . '.') : (!$an && $war ? 'Online-Buchung ausgeschaltet.' : 'Gespeichert.');
    }

    // ---- Notschalter ------------------------------------------------------------------------------------------------

    /** Angehalten? @return array{name:string, zeit:int, grund:string}|null grund = '' (Knopf) | unlesbar | zurueckgesetzt */
    public static function halt(): ?array { $d = json_decode(Speicher::wert('online_halt'), true); return is_array($d) ? $d + ['name' => '', 'zeit' => 0, 'grund' => ''] : null; }

    public static function anhalten(\PraxisherzModul $k, string $wer, string $grund = ''): void {
        if (!self::halt()) Speicher::setzen('online_halt', (string)json_encode(['name' => mb_substr($wer, 0, 120), 'zeit' => Zeit::jetzt(), 'grund' => $grund], JSON_UNESCAPED_UNICODE));
        if ($grund === '') self::schritt($k);
    }

    /** Wieder einschalten. $geprueft = jemand mit dem Recht „einstellen“ hat nachgesehen; nötig, wenn Praxisherz selbst angehalten hat. */
    public static function weiter(\PraxisherzModul $k, bool $geprueft): void {
        if (($h = self::halt()) && $h['grund'] !== '' && !$geprueft) throw new \InvalidArgumentException('Das kann nur, wer die Einstellungen des Kalenders ändern darf.');
        Speicher::setzen('online_halt', '');
        Speicher::setzen('online_sammel', '0');
        self::schritt($k);
    }

    // ---- Was die Homepage meldet ------------------------------------------------------------------------------------

    /** ist.json geprüft; null = noch nie Kontakt. @return array<string,mixed>|null */
    public static function ist(): ?array {
        $f = self::$austausch . '/ist.json';
        clearstatcache(true, $f);
        $d = self::ordnerDa() && !is_link($f) ? json_decode((string)@file_get_contents($f, false, null, 0, 1 << 20), true) : null;
        if (!is_array($d)) return null;
        $z = static fn(string $n): int => is_int($d[$n] ?? null) ? $d[$n] : 0;
        $t = static fn(string $n, int $max): string => is_string($d[$n] ?? null) ? mb_substr($d[$n], 0, $max) : '';
        $b = [];
        foreach (is_array($d['buchungen'] ?? null) ? $d['buchungen'] : [] as $x) if (is_array($x) && self::buchung($x['buchung'] ?? null) && self::platz($x['platz'] ?? null)) $b[$x['buchung']] = $x['platz'];
        return ['zeit' => $z('zeit'), 'ok' => ($d['ok'] ?? null) === true, 'meldung' => $t('meldung', 300), 'folge' => $z('folge'), 'folge_dort' => $z('folge_dort'), 'gilt_bis' => $z('gilt_bis'), 'buchungen' => $b, 'tabellen' => ($d['tabellen'] ?? null) === true,
            'plugin' => preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/D', $t('plugin', 20)) ? $t('plugin', 20) : '', 'zurueckgesetzt' => $z('zurueckgesetzt'), 'adresse' => preg_match('#^https?://[^\s"<>\\\\]{3,190}$#D', $t('adresse', 200)) ? $t('adresse', 200) : ''];
    }

    private static function buchung(mixed $b): bool { return is_string($b) && preg_match('/^[0-9a-f]{32}$/D', $b) === 1; }
    private static function platz(mixed $p): bool { return is_string($p) && preg_match('/^[0-9]{9,11}\.[0-9]{1,12}$/D', $p) === 1; }

    /** Sekunden seit dem letzten gelungenen Kontakt; null = noch keiner, oder er liegt in der Zukunft (die Uhr des Servers ging vor). */
    public static function kontakt(?array $ist): ?int { return $ist && $ist['zeit'] > 0 && $ist['zeit'] <= Zeit::jetzt() + 60 ? max(0, Zeit::jetzt() - $ist['zeit']) : null; }

    /** Nimmt die Homepage gerade Zeiten an? Sonst belegt der Kalender keine neuen. */
    private static function bereit(?array $ist): bool { return $ist && $ist['tabellen'] && $ist['plugin'] !== '' && version_compare($ist['plugin'], self::PLUGIN, '>=') && self::kontakt($ist) !== null && self::kontakt($ist) <= self::GELB; }

    // ---- Ein Schritt ------------------------------------------------------------------------------------------------

    /** Läuft Online oder der Absagelink, oder ist davon noch etwas offen (Zeiten draußen, Termine mit Link, wartende SMS)? */
    public static function laeuft(): bool {
        return (bool)self::arten() || (self::ordnerDa() && Absagelink::braucht()) || Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND ende > ?", [Zeit::jetzt()])
            || Speicher::zahl("SELECT COUNT(*) FROM termine WHERE (quelle = 'homepage' OR link_hash IS NOT NULL) AND stand IN ('gebucht', 'vorgemerkt') AND beginn > ?", [Zeit::jetzt()]) || Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'wartet' AND job = '' AND ab > 0");
    }

    /** Marke, mit der systemd den Dienst startet (praxisherz-kalender-online.path). */
    public static function marke(): string { return Speicher::$data . '/online.an'; }

    /** Ohne Klick, nach einem Update und stündlich: Der Weg zur Homepage beginnt auch, wenn ihn nur der Absage-Link in den SMS des Teams braucht. */
    public static function anstossen(\PraxisherzModul $k): void {
        try { self::schritt($k); } catch (\Throwable $e) { error_log('kalender online: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
    }

    /**
     * Eingang übernehmen, Rückmeldung auswerten, Angebot rechnen, soll.json schreiben, fällige SMS ablegen. Immer nur einer zugleich; nach einem Abbruch an jeder Stelle
     * holt der nächste Schritt nach. @return int Zahl der übernommenen Buchungen und Absagen
     */
    public static function schritt(\PraxisherzModul $k): int {
        if (!self::laeuft()) { @unlink(self::marke()); if (self::ordnerDa()) @unlink(self::$austausch . '/soll.json'); return 0; }
        if (!is_file(self::marke())) @touch(self::marke());
        if (!self::ordnerDa()) { Nachricht::online($k); return 0; }
        $sperre = fopen(Speicher::$data . '/online.sperre', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX)) return 0;
        try {
            $n = self::eingang($k);
            $ist = self::ist();
            Speicher::schreiben(static function () use ($k, $ist): void {
                self::auswerten($k, $ist);
                self::rechnen($k, $ist);
            });
            self::sollSchreiben($k);                  // erst nach dem COMMIT: Nach außen geht nie eine Zeit, die hier nicht belegt ist
        } finally { flock($sperre, LOCK_UN); fclose($sperre); }
        Nachricht::online($k);
        if ($n) Anliegen::abgleichen($k);                                                             // hat der Patient abgesagt, erfährt es auch das Anliegen im Telefon
        return $n;
    }

    /** Dienst praxisherz-kalender-online: halbe Sekunde Takt, gerechnet wird bei Neuem und sonst alle fünf Sekunden. Endet nach einer Stunde, systemd startet neu. */
    public static function dienst(\PraxisherzModul $k, int $sekunden = 3600): void {
        $ende = time() + $sekunden; $zuletzt = 0; $alt = '';
        while (time() < $ende && is_file(self::marke())) {
            clearstatcache();
            $jetzt = @filemtime(self::$austausch . '/ist.json') . '|' . @fileinode(self::$austausch . '/ist.json') . '|' . Speicher::zahl('PRAGMA data_version') . '|' . count(@glob(self::$austausch . '/eingang/*.json') ?: []);
            if ($jetzt !== $alt || time() - $zuletzt >= 5) try {
                $n = self::schritt($k);
                if ($n) echo $n . " übernommen\n";
                [$alt, $zuletzt] = [$jetzt, time()];
            } catch (\Throwable $e) {
                error_log('kalender online: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());      // nie der Text: er könnte Angaben enthalten
                sleep(5);
            }
            usleep(500000);
            clearstatcache();
        }
    }

    // ---- Zurück ans Team, Zurückgesetztes, Fehlendes ----------------------------------------------------------------

    private static function auswerten(\PraxisherzModul $k, ?array $ist): void {
        if (!$ist) return;
        if ($ist['adresse'] !== '' && $ist['adresse'] !== Speicher::wert('online_adresse')) Speicher::setzen('online_adresse', $ist['adresse']);
        if ($ist['zurueckgesetzt'] > (int)Speicher::wert('online_zurueck', '0')) {
            Speicher::setzen('online_zurueck', (string)$ist['zurueckgesetzt']);
            Speicher::setzen('online_halt', '');
            self::anhalten($k, '', 'zurueckgesetzt');
        }
        $gebucht = array_flip($ist['buchungen']);
        // Zurückgesetzt: Dort kann eine Buchung verloren sein, die noch nicht abgeholt war. Bis jemand geprüft hat, bekommt das Team keine dieser Zeiten von selbst
        if ((self::halt()['grund'] ?? '') !== 'zurueckgesetzt' || !self::arten()) foreach (Speicher::zeilen("SELECT * FROM online WHERE stand = 'wird_geholt' AND folge > 0 AND folge <= CAST(? AS INTEGER)", [$ist['folge']]) as $z)
            if (!isset($gebucht[$z['platz']])) { self::kaestchenFrei($z); Speicher::tun("UPDATE online SET stand = 'geholt', seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]); }
        // Gebucht, aber hier unbekannt (zum Beispiel nach dem Zurückspielen einer Sicherung): Die Zeit sperren, jemand muss nachsehen
        $fehlt = json_decode(Speicher::wert('online_fehlt', '[]'), true) ?: [];
        $neu = [];
        foreach ($ist['buchungen'] as $b => $platz) {
            if (Speicher::zeile('SELECT 1 FROM online_eingang WHERE buchung = ?', [$b]) || (int)$platz < Zeit::jetzt()) continue;
            $neu[$b] = min((int)($fehlt[$b] ?? Zeit::jetzt()), Zeit::jetzt());
            if ($ist['zeit'] - $neu[$b] < 120) continue;
            unset($neu[$b]);
            self::sperren((string)$platz);
            Speicher::tun("INSERT INTO online_eingang(buchung, art, platz, ergebnis, zeit) VALUES(?, 'buchung', ?, 'fehlt', ?)", [$b, $platz, Zeit::jetzt()]);
            Klaeren::melden('fehlt', null, (string)$platz, $b);
        }
        if ($neu !== $fehlt) Speicher::setzen('online_fehlt', (string)json_encode($neu, JSON_FORCE_OBJECT));
    }

    /** Kästchen und Nummer im Zeitraum, die noch der Homepage gehören (oder nach einer unlesbaren Buchung gesperrt sind). */
    private static function kaestchenFrei(array $z): void {
        foreach ((array)json_decode((string)$z['zellen'], true) as [$r, $s, $nr]) Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ? AND termin IS NULL', [$r, $s, $nr]);
        if ((int)$z['kontingent']) Speicher::tun('DELETE FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ? AND nr = ? AND termin IS NULL', [$z['fenster'], $z['tag'], $z['terminart'], $z['kontingent']]);
    }

    /** Zeit sperren, bis jemand geprüft hat: Dort hat jemand gebucht, aber wir wissen nicht, wer. */
    private static function sperren(string $platz): void {
        $z = Speicher::zeile('SELECT * FROM online WHERE platz = ?', [$platz]);
        if (!$z) {
            $a = Terminarten::eine(self::art());
            $beginn = (int)$platz; $ende = $beginn + (int)($a['dauer'] ?? 5) * 60;
            $zellen = [];
            foreach (Frei::ressourcen(Frei::bedarf(self::art()), [], $beginn, $ende, (array)$a) ?? [] as [$r, $s]) foreach (Frei::kaestchen($beginn, $ende, (array)$a) as [$nr, $art]) $zellen[] = [$r, $s, $nr, $art];
            Speicher::tun("INSERT INTO online(platz, terminart, tag, beginn, ende, bis, stand, zellen, seit) VALUES(?, ?, ?, ?, ?, ?, 'gesperrt', ?, ?)", [$platz, self::art(), Zeit::tagVon($beginn), $beginn, $ende, $beginn, json_encode($zellen), Zeit::jetzt()]);
            $z = (array)Speicher::zeile('SELECT * FROM online WHERE platz = ?', [$platz]);
        }
        Speicher::tun("UPDATE online SET stand = 'gesperrt', bleibt = 1, seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]);
        foreach ((array)json_decode((string)$z['zellen'], true) as [$r, $s, $nr]) Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'gesperrt') ON CONFLICT DO UPDATE SET art = CASE WHEN termin IS NULL THEN 'gesperrt' ELSE art END", [$r, $s, $nr]);
    }

    /** Knopf „Zeit freigeben“: Nach einer unlesbaren oder fehlenden Buchung gehört die Zeit wieder dem Team. */
    public static function freigeben(\PraxisherzModul $k, string $platz, string $buchung): void {
        Speicher::schreiben(static function () use ($platz, $buchung): void {
            if ($z = Speicher::zeile("SELECT * FROM online WHERE platz = ? AND stand = 'gesperrt'", [$platz])) { self::kaestchenFrei($z); Speicher::tun("UPDATE online SET stand = 'geholt', bleibt = 1 WHERE nr = ?", [$z['nr']]); }
            Speicher::tun('UPDATE online_eingang SET frei = 1 WHERE buchung = ?', [$buchung]);
        });
        self::schritt($k);
    }

    /**
     * „Zeiten zurücknehmen“: die einzige Ausnahme vom Grundsatz, wenn die Homepage nicht mehr antwortet. Danach kann es dort noch bis zum Ablauf der Frist Buchungen geben;
     * kommt eine an, steht sie eingeschoben unter „Bitte klären“. @return int Zahl der Zeiten
     */
    public static function zuruecknehmen(\PraxisherzModul $k, string $wer): int {
        self::anhalten($k, $wer);
        return Speicher::schreiben(static function (): int {
            $z = Speicher::zeilen("SELECT * FROM online WHERE stand IN ('angeboten', 'wird_geholt')");
            foreach ($z as $x) { self::kaestchenFrei($x); Speicher::tun("UPDATE online SET stand = 'geholt', seit = ? WHERE nr = ?", [Zeit::jetzt(), $x['nr']]); }
            return count($z);
        });
    }

    // ---- Angebot ----------------------------------------------------------------------------------------------------

    /** Geht diese Zeit nach der festen Verteilung online? Die erste bleibt immer beim Team, Luft auch; gezählt wird ohne die Luft. $von, $bis = Zeitraum, $m = Beginn (Minuten) */
    private static function verteilt(array $art, int $von, int $bis, int $m): bool {
        $schritt = Frei::schritt($art);                                       // überlappende Zeiten (Takt kürzer als die Dauer) gehen nie beide weg
        if (($m - $von) % $schritt || Frei::istLuft($art, $von, $bis, $m)) return false;
        $i = intdiv($m - $von, $schritt);
        if ((int)$art['luft'] > 0) $i -= intdiv($i, (int)$art['luft'] + 1);
        return match ((int)$art['homepage_anteil']) { 33 => $i % 3 === 2, 67 => $i % 3 !== 0, default => $i % 2 === 1 };
    }

    /** Ab wann geht dieser Tag online? 0 = sofort. „Abend vorher“ ist der Kalendertag davor, auch wenn das ein Sonntag oder Feiertag ist. */
    public static function freigabe(array $art, string $tag): int {
        if ($art['freigabe'] === 'sofort') return 0;
        [$am, $m] = [$art['freigabe'] === 'abend' ? Zeit::plus($tag, -1) : $tag, (int)$art['freigabe_uhr']];
        return Zeit::punkt($am, $m) ?? (int)Zeit::punkt($am, $m + 60);          // Uhrzeit, die es bei der Zeitumstellung nicht oder zweimal gibt: eine Stunde später
    }

    /** „am Abend vorher ab 18:00 Uhr“ */
    private static function freigabeText(array $art): string { return self::FREIGABE[$art['freigabe']][0] . ' ' . Zeit::uhr((int)$art['freigabe_uhr']) . ' Uhr'; }

    /**
     * Was hält diese Zeit davon ab, online zu gehen? '' = nichts; nur was an der Zeit und den Einstellungen liegt, nicht am Stand der Homepage. Eine Stelle für das Angebot
     * (rechnen) und für die Auskunft ans Team (warum).
     */
    private static function hindernis(array $a, string $tag, array $p, array $raum, ?array $haken): string {
        $m = Zeit::minuteVon($p['beginn']);
        return match (true) {
            $p['luft'] => 'luft',
            !self::verteilt($a, $raum['von'], $raum['bis'], $m) => 'team',
            $p['beginn'] - (int)$a['vorlauf_min'] * 60 <= Zeit::jetzt() => 'kurz',
            !self::bestaetigt($haken, array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1], $m, $m + (int)$a['dauer']) => 'offen',
            Speicher::zahl('SELECT COUNT(*) FROM online WHERE terminart = ? AND beginn = ? AND bleibt = 1', [$a['kennung'], $p['beginn']]) > 0 => 'geholt',
            self::freigabe($a, $tag) > Zeit::jetzt() => 'spaeter',
            default => '',
        };
    }

    /** Tage, für die online gebucht werden kann: bis zu vorlauf_tage voraus; 0 = heute und der nächste Tag mit Terminzeiten. @return list<string> */
    public static function tage(array $art, array $paket): array {
        $heute = Zeit::heute();
        if ((int)$art['vorlauf_tage'] > 0) return array_map(static fn(int $i): string => Zeit::plus($heute, $i), range(0, min(self::TAGE_MAX, (int)$art['vorlauf_tage'])));
        $zeiten = Terminarten::zeiten((string)$art['kennung']);
        for ($i = 1; $i <= self::TAGE_MAX; $i++) {
            $tag = Zeit::plus($heute, $i);
            if (!$zeiten[array_keys(Zeit::TAGE)[Zeit::wochentag($tag) - 1]]) continue;
            $lage = Oeffnung::tag($paket, $tag);
            foreach (Frei::tag((string)$art['kennung'], $tag, $paket)['plaetze'] as $p) if (Oeffnung::grund($lage, $m = Zeit::minuteVon($p['beginn']), $m + (int)$art['dauer']) === '') return [$heute, $tag];
        }
        return [$heute];
    }

    /** Soll und Bestand vergleichen (in der Schreibsperre): was nicht mehr passt, wird geholt; Neues belegt erst hier seine Kästchen. */
    private static function rechnen(\PraxisherzModul $k, ?array $ist): void {
        $jetzt = Zeit::jetzt();
        $paket = Oeffnung::paket($k);
        $an = !self::halt() && $k->nachrichtenBereit()['sms'];
        $sammel = $an && self::bereit($ist) && intdiv($jetzt, self::SAMMELN) !== (int)Speicher::wert('online_sammel', '0');      // nicht „größer“: Ging die Uhr einmal vor, käme sonst lange nichts mehr dazu
        $behalten = [];
        $zahl = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten'");
        foreach ($an ? self::arten() : [] as $a) {
            $art = (string)$a['kennung'];
            $haken = self::haken($art);
            foreach (self::tage($a, $paket) as $tag) {
                if (Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag])) continue;
                $l = self::lage($a, $tag, $paket, $haken);
                foreach ($l['zurueck'] as $nr) Speicher::tun('UPDATE online SET bleibt = 1 WHERE nr = ?', [$nr]);
                foreach ($l['bleibt'] as $nr => $bis) Speicher::tun("UPDATE online SET bis = ?, stand = 'angeboten' WHERE nr = ? AND (bis <> CAST(? AS INTEGER) OR stand <> 'angeboten')", [$bis, $nr, $bis]);
                $behalten += $l['bleibt'];
                if ($sammel) self::waehlen($l, $zahl, static function (array $p) use ($a, $tag, $l, &$behalten): bool {
                    $nr = self::anbieten($a, $tag, $p, $l['raeume'][$p['fenster']]);
                    if ($nr) $behalten[$nr] = 1;
                    return $nr > 0;
                });
            }
        }
        foreach (Speicher::zeilen("SELECT nr FROM online WHERE stand = 'angeboten'") as $z) if (!isset($behalten[(int)$z['nr']])) Speicher::tun("UPDATE online SET stand = 'wird_geholt', folge = 0, seit = ? WHERE nr = ?", [$jetzt, $z['nr']]);
        if ($sammel) Speicher::setzen('online_sammel', (string)intdiv($jetzt, self::SAMMELN));
        // Neue Fassung, sobald sich etwas ändert, was die Homepage zeigt; Geholtes merkt sich, ab welcher Fassung es dort fehlt
        $pruef = hash('sha256', (string)json_encode(self::inhalt($k)));
        $alt = (int)Speicher::wert('online_folge', '0');
        $dort = max($ist['folge'] ?? 0, $ist['folge_dort'] ?? 0);
        // Ging die Uhr des Servers einmal weit vor, lehnt das Plugin die Fassung ab (mehr als ein Tag in der Zukunft): neu zählen, was gerade geholt wird, wartet auf die neue
        $fern = $alt > ($jetzt + 86400) * 1000 && $alt > $dort;
        if ($fern) Speicher::tun("UPDATE online SET folge = 0 WHERE stand = 'wird_geholt'");
        if ($fern || $pruef !== Speicher::wert('online_inhalt')) {
            $folge = max($fern ? 0 : $alt + 1, $jetzt * 1000 + (int)(fmod(microtime(true), 1) * 1000), $dort + 1);
            Speicher::setzen('online_folge', (string)$folge);
            Speicher::setzen('online_inhalt', $pruef);
        }
        Speicher::tun("UPDATE online SET folge = CAST(? AS INTEGER) WHERE stand = 'wird_geholt' AND folge = 0", [Speicher::wert('online_folge')]);
    }

    /**
     * Ein Tag aus Sicht der Homepage; ändert nichts. bleibt = angebotene Zeiten, die es bleiben (Nummer → buchbar bis), zurueck = Nummern, die heute zu viel sind und dem Team
     * gehören, kandidaten = Zeiten, die hinausdürfen, platz = wie viele noch je Zeitraum, team = freie Zeiten des Teams.
     */
    private static function lage(array $a, string $tag, array $paket, ?array $haken): array {
        $jetzt = Zeit::jetzt();
        $art = (string)$a['kennung'];
        $f = Frei::tag($art, $tag, $paket);
        $raeume = array_column($f['fenster'], null, 'id');
        // Was gerade geholt wird, aber noch nicht zurück ist, darf wieder hinaus (kurz angehalten und weiter); was das Team geholt hat, nicht
        $da = array_column(Speicher::zeilen("SELECT * FROM online WHERE terminart = ? AND tag = ? AND stand IN ('angeboten', 'wird_geholt') AND bleibt = 0 ORDER BY beginn", [$art, $tag]), null, 'beginn');
        $team = 0; $bleibt = $kandidaten = $zurueck = [];
        foreach ($f['plaetze'] as $p) {
            if ($p['frei'] && $p['ende'] > $jetzt) $team++;
            $z = $da[$p['beginn']] ?? null;
            if (!$p['frei'] && !($z && $p['online'])) continue;
            $h = self::hindernis($a, $tag, $p, $raeume[$p['fenster']], $haken);
            $bis = $p['beginn'] - (int)$a['vorlauf_min'] * 60;
            if ($z && $p['online'] && in_array($h, ['', 'offen'], true) && (int)$z['ende'] === $p['ende']) $bleibt[$p['fenster']][(int)$z['nr']] = $bis;
            elseif ($p['frei'] && $h === '') $kandidaten[] = $p + ['bis' => $bis];
        }
        // Mehr vergeben als erlaubt (bewusst über die Höchstzahl)? Dann gehen die spätesten Zeiten zurück
        // Auch von der Höchstzahl geht nur der eingestellte Anteil hinaus
        $platz = [];
        foreach ($raeume as $x => $r) $platz[$x] = $r['rest'] === null ? self::HOECHSTENS : max(0, min(count($bleibt[$x] ?? []) + $r['rest'], intdiv($r['hoechstens'] * (int)$a['homepage_anteil'], 100)
            - Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND stand = 'gebucht' AND beginn >= CAST(? AS INTEGER) AND beginn < CAST(? AS INTEGER)", [$art, (int)Zeit::punkt($tag, $r['von']), (int)Zeit::punkt($tag, $r['bis'])])));
        foreach ($bleibt as $x => $liste) $platz[$x] -= count($bleibt[$x] = array_slice($liste, 0, $platz[$x], true));
        $bleibt = array_replace(...($bleibt ? array_values($bleibt) : [[]]));
        $heute = $tag === Zeit::heute();
        $kommt = $heute ? Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND tag = ? AND stand = 'wird_geholt' AND bleibt = 1 AND ende > ?", [$art, $tag, $jetzt]) : 0;
        while ($heute && $bleibt && $team + $kommt < self::TEAM_MIN) { $zurueck[] = $nr = array_key_last($bleibt); unset($bleibt[$nr]); $kommt++; }
        return compact('raeume', 'bleibt', 'zurueck', 'kandidaten', 'team', 'platz', 'heute');
    }

    /** Welche Kandidaten gehen hinaus? Heute behält das Team eine Mindestzahl. $zahl = schon angebotene; $tun bekommt die Zeit und sagt, ob es geklappt hat. */
    private static function waehlen(array $l, int &$zahl, callable $tun): void {
        foreach ($l['kandidaten'] as $p) {
            if (($l['heute'] && $l['team'] - 1 < self::TEAM_MIN) || $zahl >= self::HOECHSTENS) return;
            if ($l['platz'][$p['fenster']] < 1 || !$tun($p)) continue;
            $l['team']--; $zahl++; $l['platz'][$p['fenster']]--;
        }
    }

    // ---- Warum ist eine Zeit nicht online? ----------------------------------------------------------------------------

    /**
     * Grund je freier Zeit, nur für das Team; er steht in keiner Datei für die Homepage. @param list<string> $tage
     * @return array<string, array<int, array{wort:string, kurz:string, satz:string, ziel:string}>> Tag → Beginn → Grund; leer, wenn „Online buchen“ aus ist
     */
    public static function warum(\PraxisherzModul $k, array $tage, ?array $paket = null): array {
        $a = self::arten()[0] ?? null;
        if (!$a) return [];
        $art = (string)$a['kennung'];
        $paket ??= Oeffnung::paket($k);
        $jetzt = Zeit::jetzt();
        $haken = self::haken($art);
        $buchbar = self::tage($a, $paket);
        $zustand = self::zustand($k);
        $zahl = Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand = 'angeboten'");
        $anteil = self::ANTEILE[(int)$a['homepage_anteil']] ?? '';
        $o = [];
        foreach ($tage as $tag) {
            $l = self::lage($a, $tag, $paket, $haken);
            $geht = [];
            self::waehlen($l, $zahl, static function (array $p) use (&$geht): bool { $geht[$p['beginn']] = true; return true; });
            $ab = self::freigabe($a, $tag);
            $abTag = Zeit::tagVon($ab); $abUhr = preg_replace('/^0|:00$/', '', Zeit::uhrVon($ab));
            foreach (Frei::tag($art, $tag, $paket)['plaetze'] as $p) {
                if (!($p['frei'] || $p['mehr']) || $p['ende'] <= $jetzt) continue;
                $h = $p['grund'] === Frei::VOLL && !$p['luft'] ? 'voll' : self::hindernis($a, $tag, $p, $l['raeume'][$p['fenster']], $haken);
                if (in_array($h, ['', 'spaeter'], true)) $h = match (true) {
                    $zustand['art'] === 'halt' => 'halt', $zustand['art'] !== 'an' => 'kontakt', !in_array($tag, $buchbar, true) => 'tage', $h === 'spaeter' => 'spaeter',
                    Speicher::zahl('SELECT online_aus FROM tage WHERE tag = ?', [$tag]) > 0 => 'aus', isset($geht[$p['beginn']]) => 'gleich', $l['heute'] && $l['platz'][$p['fenster']] > 0 => 'mindest', default => 'anteil' };
                [$wort, $kurz, $satz, $ziel] = match ($h) {
                    'luft' => ['Luft', 'Luft', 'Diese Zeit bleibt als Luft frei und geht nie online.', '#zeiten'],
                    'voll' => ['Höchstzahl erreicht', 'voll', 'Die Höchstzahl für diesen Zeitraum ist erreicht. Mehr geht auch online nicht hinaus.', '#zeiten'],
                    'team' => ['bleibt fürs Team', 'Team', 'Diese Zeit bleibt beim Team. Online geht nur ' . $anteil . '.', '#online'],
                    'mindest' => ['bleibt fürs Team', 'Team', 'Heute behält das Team mindestens ' . self::TEAM_MIN . ' freie Zeiten.', ''],
                    'anteil' => ['bleibt fürs Team', 'Team', 'Von der Höchstzahl geht nur ein Teil online. Der ist für diesen Zeitraum schon draußen.', '#online'],
                    'geholt' => ['bleibt fürs Team', 'Team', 'Das Team hat diese Zeit geholt. Sie geht an diesem Tag nicht mehr online.', ''],
                    'kurz' => ['zu kurz vorher', 'zu spät', 'Online buchbar ist eine Zeit nur bis ' . (int)$a['vorlauf_min'] . ' Minuten vorher.', '#online'],
                    'offen' => ['nicht bestätigt', 'prüfen', 'Es hat noch niemand bestätigt, dass diese Zeit in T2med gesperrt ist. Erst danach geht sie online.', '#online'],
                    'halt' => ['angehalten', 'Halt', 'Die Online-Buchung ist angehalten.', ''],
                    'kontakt' => ['wartet auf Homepage', 'wartet', $zustand['text'], '#online'],
                    'tage' => ['noch nicht online', 'später', 'Online buchbar ist zurzeit nur ' . ((int)$a['vorlauf_tage'] === 0 ? 'heute und der nächste Termintag.' : 'bis ' . Zeit::kurz((string)end($buchbar))), '#online'],
                    'aus' => ['Tag nicht online', 'aus', 'Dieser Tag ist online nicht buchbar.', ''],
                    'spaeter' => ['ab ' . ($abTag === Zeit::heute() ? '' : ($abTag === Zeit::plus(Zeit::heute(), 1) ? 'morgen ' : Zeit::kurz($abTag) . ' ')) . $abUhr . ' Uhr online', $abTag === Zeit::heute() ? 'ab ' . $abUhr : 'später', 'Diese Zeit geht am ' . Zeit::kurz($abTag) . ' um ' . Zeit::uhrVon($ab) . ' Uhr online.', '#online'],
                    default => ['gleich online', 'gleich', 'Diese Zeit kommt etwa um ' . Zeit::uhrVon((intdiv($jetzt, self::SAMMELN) + 1) * self::SAMMELN) . ' Uhr auf die Homepage. Neue Zeiten gehen alle zehn Minuten gesammelt hinaus.', ''],
                };
                $o[$tag][$p['beginn']] = ['wort' => $wort, 'kurz' => $kurz, 'satz' => $satz, 'ziel' => $ziel];
            }
        }
        return $o;
    }

    /**
     * Zeiten, die gerade auf der Homepage stehen oder dort noch nicht bestätigt weg sind. bis = so lange kann dort noch gebucht werden (Unix), geht = wird gerade geholt.
     * @return list<array{beginn:int, ende:int, tag:string, bis:int, geht:bool}>
     */
    public static function draussen(string $von, string $bis = ''): array {
        $gilt = self::ist()['gilt_bis'] ?? 0;
        return array_map(static fn(array $z): array => ['beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'tag' => (string)$z['tag'], 'bis' => $gilt ? min((int)$z['bis'], $gilt) : (int)$z['bis'], 'geht' => $z['stand'] === 'wird_geholt'],
            Speicher::zeilen("SELECT * FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND tag BETWEEN ? AND ? AND ende > CAST(? AS INTEGER) ORDER BY beginn, nr", [$von, $bis ?: $von, Zeit::jetzt()]));
    }

    /** Kästchen belegen, dann erst steht die Zeit im Angebot. @return int Nummer, 0 = ging nicht */
    private static function anbieten(array $a, string $tag, array $p, array $raum): int {
        $art = (string)$a['kennung'];
        $nr = 0;
        if ($raum['rest'] !== null) {
            $weg = array_map('intval', array_column(Speicher::zeilen('SELECT nr FROM kontingent WHERE fenster = ? AND tag = ? AND terminart = ?', [$raum['id'], $tag, $art]), 'nr'));
            for ($i = 1; $i <= $raum['hoechstens'] && !$nr; $i++) if (!in_array($i, $weg, true)) $nr = $i;
            if (!$nr) return 0;
        }
        $zellen = [];
        foreach ($p['ressourcen'] as [$r, $s]) foreach (Frei::kaestchen($p['beginn'], $p['ende'], $a) as [$z, $was]) $zellen[] = [$r, $s, $z, $was];
        $gut = [];
        foreach ($zellen as [$r, $s, $z]) if (Speicher::tun("INSERT OR IGNORE INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'homepage')", [$r, $s, $z])) $gut[] = [$r, $s, $z];
        if (count($gut) < count($zellen)) { foreach ($gut as $g) Speicher::tun('DELETE FROM zellen WHERE ressource = ? AND spur = ? AND zelle = ?', $g); return 0; }
        if ($nr) Speicher::tun('INSERT INTO kontingent(fenster, tag, terminart, nr) VALUES(?, ?, ?, ?)', [$raum['id'], $tag, $art, $nr]);
        Speicher::tun("INSERT INTO online(platz, terminart, tag, beginn, ende, bis, stand, zellen, fenster, kontingent, seit) VALUES(?, ?, ?, ?, ?, ?, 'angeboten', ?, ?, ?, ?)", [bin2hex(random_bytes(8)), $art, $tag, $p['beginn'], $p['ende'], $p['bis'], json_encode($zellen), $raum['id'], $nr, Zeit::jetzt()]);
        $id = (int)Speicher::pdo()->lastInsertId();
        Speicher::tun('UPDATE online SET platz = ? WHERE nr = ?', [$p['beginn'] . '.' . $id, $id]);
        return $id;
    }

    // ---- soll.json --------------------------------------------------------------------------------------------------

    /** Was auf der Homepage steht: ohne Patienten, ohne Gründe. */
    private static function inhalt(\PraxisherzModul $k): array {
        $arten = self::arten();
        $o = [];
        foreach (Speicher::zeilen("SELECT * FROM online WHERE stand = 'angeboten' ORDER BY beginn, nr") as $z) $o[] = ['platz' => (string)$z['platz'], 'beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'bis' => (int)$z['bis'],
            'zellen' => array_map(static fn(array $c): string => $c[0] . '.' . $c[1] . '.' . $c[2], (array)json_decode((string)$z['zellen'], true))];
        return ['buchen' => $arten && !self::halt() && $k->nachrichtenBereit()['sms'], 'zeigen' => (bool)$arten, 'angebot' => $o, 'texte' => Woerter::fuerHomepage($k, $arten[0] ?? null)];
    }

    /** Schlüsselpaar für die versiegelten Eingänge: Das Modul Homepage kann hineinlegen, aber nicht mehr lesen. */
    private static function paar(\PraxisherzModul $k): string { return (string)hex2bin(Speicher::geheim($k, 'dienst_schluessel', static fn(): string => bin2hex(sodium_crypto_box_keypair()))); }

    private static function sollSchreiben(\PraxisherzModul $k): void {
        $liste = static fn(string $wo, int $ab): array => array_column(Speicher::zeilen("SELECT buchung FROM online_eingang WHERE $wo > CAST(? AS INTEGER) ORDER BY zeit DESC LIMIT 500", [$ab]), 'buchung');
        // Freigegeben bleibt, solange das Plugin die Zeit belegt hält (bis einen Tag nach dem Termin), auch wenn die Buchung schon zwei Wochen alt ist
        $d = ['format' => 1, 'folge' => (int)Speicher::wert('online_folge')] + self::inhalt($k)
            + ['quittung' => $liste("ergebnis <> 'fehlt' AND zeit", Zeit::jetzt() - 8 * 86400), 'frei' => $liste('frei = 1 AND CAST(platz AS INTEGER)', Zeit::jetzt() - 2 * 86400), 'dienst' => base64_encode(sodium_crypto_box_publickey(self::paar($k)))];
        $ziel = self::$austausch . '/soll.json';
        clearstatcache(true, $ziel);
        $alt = json_decode((string)@file_get_contents($ziel), true);
        if (is_array($alt) && array_diff_key($alt, ['zeit' => 1]) === $d && Zeit::jetzt() - (int)($alt['zeit'] ?? 0) < self::LEBT && Zeit::jetzt() >= (int)($alt['zeit'] ?? 0)) return;
        self::ablegen($ziel, (string)json_encode(['zeit' => Zeit::jetzt()] + $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function ablegen(string $ziel, string $inhalt): void {
        $neu = $ziel . '.neu';
        if (@file_put_contents($neu, $inhalt) !== strlen($inhalt)) { @unlink($neu); throw new \RuntimeException('Austauschordner nicht beschreibbar.'); }
        @chmod($neu, 0660);
        rename($neu, $ziel);
    }

    // ---- Eingang ----------------------------------------------------------------------------------------------------

    private static function eingang(\PraxisherzModul $k): int {
        $n = 0;
        $dateien = @glob(self::$austausch . '/eingang/*.json') ?: [];
        usort($dateien, static fn(string $a, string $b): int => [(int)@filemtime($a), $a] <=> [(int)@filemtime($b), $b]);
        foreach (array_slice($dateien, 0, 100) as $f) {
            if (!self::buchung($b = basename($f, '.json')) || is_link($f)) { @unlink($f); continue; }
            $roh = (int)@filesize($f) <= 65536 ? (string)@file_get_contents($f) : '';
            // Scheitert eine Datei immer wieder, wird sie nach fünf Minuten wie eine unlesbare behandelt: Sie darf die anderen nicht aufhalten
            try { self::annehmen($k, $b, $roh); $n++; }
            catch (\Throwable $e) {
                if (time() - (int)@filemtime($f) < 300) { error_log('kalender online: Eingang ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); continue; }
                self::annehmen($k, $b, $roh, true);
            }
            @unlink($f);
        }
        return $n;
    }

    /** Eine Buchung oder Absage übernehmen, genau einmal; danach steht sie in quittung, und das Plugin löscht den Geheimtext. */
    private static function annehmen(\PraxisherzModul $k, string $buchung, string $roh, bool $unlesbar = false): void {
        $h = json_decode($roh, true);
        $platz = self::platz($h['platz'] ?? null) ? $h['platz'] : '';
        $kiste = is_array($h) && ($h['lesbar'] ?? null) === true && is_string($h['daten'] ?? null) ? base64_decode($h['daten'], true) : false;
        $klar = $kiste !== false && !$unlesbar ? sodium_crypto_box_seal_open($kiste, self::paar($k)) : false;
        $d = $klar !== false ? json_decode($klar, true) : null;
        // Was offen daneben steht, muss zum Inhalt passen
        if (!is_array($d) || ($d['buchung'] ?? null) !== $buchung || !in_array($d['art'] ?? null, ['buchung', 'absage'], true) || ($d['art'] === 'buchung' && ($platz === '' || ($d['platz'] ?? null) !== $platz)) || ($d['art'] === 'absage' && $platz !== '')) $d = null;
        Speicher::schreiben(static function () use ($k, $buchung, $platz, $d): void {
            $da = Speicher::zeile('SELECT * FROM online_eingang WHERE buchung = ?', [$buchung]);
            // Schon übernommen, nur die Quittung kam nicht an (oder der Webspace wurde zurückgespielt): wieder quittieren, sonst käme das Paket nach acht Tagen endlos
            if ($da && $da['ergebnis'] !== 'fehlt') { Speicher::tun('UPDATE online_eingang SET zeit = ? WHERE buchung = ?', [Zeit::jetzt(), $buchung]); return; }
            if ($da) { Speicher::tun('DELETE FROM online_eingang WHERE buchung = ?', [$buchung]); Speicher::tun('DELETE FROM klaeren WHERE buchung = ?', [$buchung]); }
            $merken = static function (string $art, ?int $termin, string $ergebnis) use ($buchung, $platz): void {
                Speicher::tun('INSERT INTO online_eingang(buchung, art, termin, platz, ergebnis, zeit) VALUES(?, ?, ?, ?, ?, ?)', [$buchung, $art, $termin, $platz, $ergebnis, Zeit::jetzt()]);
            };
            if ($d === null) {
                $merken($platz === '' ? 'absage' : 'buchung', null, 'unlesbar');
                if ($platz === '') return;                                                              // eine Absage ohne lesbaren Code bewirkt nichts
                self::sperren($platz);
                Klaeren::melden('unlesbar', null, $platz, $buchung);
                if (Speicher::zahl("SELECT COUNT(*) FROM klaeren WHERE grund = 'unlesbar' AND zeit >= CAST(? AS INTEGER)", [(int)Zeit::punkt(Zeit::heute(), 0)]) >= self::UNLESBAR) self::anhalten($k, '', 'unlesbar');
                return;
            }
            if ($d['art'] === 'absage') {
                $t = Termine::absagenPerLink($k, is_string($d['code'] ?? null) ? $d['code'] : '');
                $merken('absage', $t, $t ? 'ok' : 'nichts');
                return;
            }
            $z = Speicher::zeile("SELECT * FROM online WHERE platz = ? AND stand IN ('angeboten', 'wird_geholt', 'gesperrt')", [$platz]);
            $id = Termine::online($k, $d, $buchung, $z, (int)$platz);
            if ($z) Speicher::tun("UPDATE online SET stand = 'gebucht', seit = ? WHERE nr = ?", [Zeit::jetzt(), $z['nr']]);
            $merken('buchung', $id, 'ok');
        });
    }

    // ---- Holen durch das Team ---------------------------------------------------------------------------------------

    /** Zeit vom Angebot nehmen, damit das Team sie vergeben kann; danach fragt die Seite stand() ab. @return array<string,mixed> */
    public static function holen(\PraxisherzModul $k, string $kennung, int $beginn, string $wer): array {
        $a = Terminarten::eine($kennung) ?? throw new \InvalidArgumentException('Diese Terminart gibt es nicht mehr.');
        Speicher::tun("UPDATE online SET bleibt = 1, wer = ?, stand = 'wird_geholt', folge = CASE WHEN stand = 'angeboten' THEN 0 ELSE folge END, seit = ? WHERE stand IN ('angeboten', 'wird_geholt') AND beginn < CAST(? AS INTEGER) AND ende > CAST(? AS INTEGER)",
            [mb_substr($wer, 0, 120), Zeit::jetzt(), $beginn + (int)$a['dauer'] * 60, $beginn]);
        return self::stand($k, $kennung, $beginn);
    }

    /** Gehört die Zeit schon wieder dem Team? stand: geholt | wartet | gebucht (gerade online vergeben) | weg; naechste = nächste freie Zeit des Teams. @return array<string,mixed> */
    public static function stand(\PraxisherzModul $k, string $kennung, int $beginn): array {
        self::schritt($k);
        $paket = Oeffnung::paket($k);
        $tag = Zeit::tagVon($beginn);
        $stand = 'weg';
        foreach (Frei::tag($kennung, $tag, $paket)['plaetze'] as $p) if ($p['beginn'] === $beginn) $stand = $p['frei'] || $p['mehr'] ? 'geholt' : ($p['online'] ? 'wartet' : 'weg');
        if ($stand === 'weg' && Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND beginn = ? AND stand IN ('gebucht', 'gesperrt')", [$kennung, $beginn])) $stand = 'gebucht';
        $n = Frei::naechste($kennung, $paket, 1)[0] ?? null;
        return ['stand' => $stand, 'uhr' => Zeit::uhrVon($beginn), 'wann' => Zeit::kurz($tag) . ', ' . Zeit::uhrVon($beginn) . ' Uhr', 'naechste' => $n ? ['beginn' => $n['beginn'], 'uhr' => $n['uhr'], 'nah' => Zeit::nah($n['tag']), 'wann' => Zeit::kurz($n['tag']) . ', ' . $n['uhr'] . ' Uhr'] : null];
    }

    /** Früheste online angebotene Zeit vor $vor (Unix; 0 = egal), die sich noch zu holen lohnt. @return array{beginn:int, tag:string, uhr:string}|null */
    public static function fruehere(string $kennung, int $vor): ?array {
        foreach (Speicher::zeilen("SELECT beginn, tag FROM online WHERE terminart = ? AND stand IN ('angeboten', 'wird_geholt') AND beginn > CAST(? AS INTEGER)" . ($vor ? ' AND beginn < CAST(? AS INTEGER)' : '') . ' ORDER BY beginn', [$kennung, Zeit::jetzt(), ...($vor ? [$vor] : [])]) as $z) {
            if (Tagessperre::gilt((string)$z['tag'])) continue;
            $m = Zeit::minuteVon((int)$z['beginn']);
            if (!Zeitsperre::trifft(Zeitsperre::amTag((string)$z['tag']), $m, $m + (int)(Terminarten::eine($kennung)['dauer'] ?? 5))) return ['beginn' => (int)$z['beginn'], 'tag' => (string)$z['tag'], 'uhr' => Zeit::uhrVon((int)$z['beginn'])];
        }
        return null;
    }

    // ---- Für die Seiten ---------------------------------------------------------------------------------------------

    /**
     * Zustand in einem Satz. art: aus | halt | wartet | gelb | rot | an; text für Einstellungen und Tagesliste, ohne Patienten.
     * @return array{art:string, text:string}
     */
    public static function zustand(\PraxisherzModul $k): array {
        if (!self::arten()) return ['art' => 'aus', 'text' => 'Online nicht buchbar.'];
        $ist = self::ist();
        $s = self::kontakt($ist);
        $uhr = $ist && $ist['zeit'] ? (Zeit::tagVon($ist['zeit']) === Zeit::heute() ? '' : Zeit::kurz(Zeit::tagVon($ist['zeit'])) . ' ') . Zeit::uhrVon($ist['zeit']) : '';
        if ($h = self::halt()) {
            // Weiß die Homepage es schon? Sonst endet das Angebot dort von selbst
            $weiss = $ist && $ist['ok'] && $ist['folge'] >= (int)Speicher::wert('online_folge', '0');
            return ['art' => 'halt', 'text' => 'Online-Buchung angehalten seit ' . (Zeit::tagVon($h['zeit']) === Zeit::heute() ? '' : Zeit::kurz(Zeit::tagVon($h['zeit'])) . ' ') . Zeit::uhrVon($h['zeit']) . ($h['name'] !== '' ? ' (' . $h['name'] . ')' : '') . '.'
                . match ($h['grund']) { 'unlesbar' => ' Heute kamen mehrere Buchungen unlesbar an.', 'zurueckgesetzt' => ' Die Homepage wurde auf einen älteren Stand zurückgesetzt. Vielleicht fehlen Buchungen. Bis jemand geprüft hat, bleiben die online angebotenen Zeiten gesperrt.', default => '' }
                . (!$weiss && $ist && $ist['gilt_bis'] > Zeit::jetzt() ? ' Die Homepage antwortet noch nicht. Neue Buchungen enden spätestens ' . Zeit::uhrVon($ist['gilt_bis']) . ' von selbst.' : '')];
        }
        if (!$k->nachrichtenBereit()['sms']) return ['art' => 'rot', 'text' => 'Online nicht buchbar: SMS ist nicht eingerichtet.'];
        if ($ist && $ist['plugin'] !== '' && version_compare($ist['plugin'], self::PLUGIN, '<')) return ['art' => 'wartet', 'text' => 'Das Plugin auf der Homepage wird aktualisiert. Danach geht es von selbst los.'];
        if ($s === null) return ['art' => 'wartet', 'text' => 'Noch kein Kontakt zur Homepage.' . ($ist && $ist['meldung'] !== '' ? ' ' . $ist['meldung'] : ' Das dauert etwa eine Minute.')];
        $grund = $ist['meldung'] !== '' ? ' ' . $ist['meldung'] : '';
        if ($s > self::ROT) return ['art' => 'rot', 'text' => 'Die Homepage antwortet seit ' . $uhr . ' nicht. Dort ist nichts mehr buchbar.' . $grund];
        if ($s > self::GELB) return ['art' => 'gelb', 'text' => 'Die Homepage antwortet seit ' . $uhr . ' nicht.' . $grund];
        if (!$ist['tabellen']) return ['art' => 'rot', 'text' => 'Online nicht buchbar.' . $grund];
        return ['art' => 'an', 'text' => 'Online buchbar. Letzter Kontakt zur Homepage ' . $uhr . '.'];
    }

    /** „Heute 10 Zeiten: 5 online, 5 sofort für Sie.“ für den nächsten Tag mit Terminzeiten, bei jedem Anteil. @return array{tag:string, zahl:int, luft:int, online:array<int,int>}|null */
    public static function beispiel(array $art, array $paket): ?array {
        foreach (range(0, 14) as $i) {
            $f = Frei::tag((string)$art['kennung'], $tag = Zeit::plus(Zeit::heute(), $i), $paket);
            if (!$f['plaetze'] || $f['zu'] !== '') continue;
            $raum = array_column($f['fenster'], null, 'id');
            $o = [];
            foreach (array_keys(self::ANTEILE) as $n) $o[$n] = count(array_filter($f['plaetze'], static fn(array $p): bool => self::verteilt(['homepage_anteil' => $n] + $art, $raum[$p['fenster']]['von'], $raum[$p['fenster']]['bis'], Zeit::minuteVon($p['beginn']))));
            return ['tag' => $tag, 'zahl' => count($f['plaetze']), 'luft' => count(array_filter($f['plaetze'], static fn(array $p): bool => $p['luft'])), 'online' => $o];
        }
        return null;
    }

    /** Für den Prüfwert der Tagesliste: ändert sich bei jeder Buchung, jedem Holen, Anhalten und wenn der Kontakt abreißt. */
    public static function pruefwert(\PraxisherzModul $k): string {
        return implode('.', array_map('strval', (array)Speicher::zeile("SELECT COALESCE(SUM(stand = 'angeboten'), 0), COALESCE(SUM(stand = 'wird_geholt'), 0), COALESCE(SUM(stand = 'gebucht'), 0), (SELECT COUNT(*) FROM klaeren WHERE erledigt = 0) FROM online"))) . self::zustand($k)['art'];
    }

    /** Gelöschte Tage aufräumen (Pflege). */
    public static function loeschen(): void {
        Speicher::tun("DELETE FROM online WHERE tag < ?", [Zeit::heute()]);
        // Länger, als das Plugin etwas aufhebt: Sonst käme eine alte Buchung noch einmal
        Speicher::tun('DELETE FROM online_eingang WHERE zeit < ?', [Zeit::jetzt() - 45 * 86400]);
        Speicher::tun('UPDATE online_eingang SET termin = NULL WHERE termin IS NOT NULL AND termin NOT IN (SELECT id FROM termine)');
        Speicher::tun('DELETE FROM klaeren WHERE zeit < ? OR (termin IS NOT NULL AND termin NOT IN (SELECT id FROM termine))', [Zeit::jetzt() - Pflege::tage() * 86400]);
    }
}
