<?php
declare(strict_types=1);
namespace PraxisherzKalender;

/**
 * Termine auf der Homepage (docs/MODUL-SCHNITTSTELLE.md, „Akuttermin online“): der Akuttermin und weitere Terminarten (OnlineArten). Grundsatz: Wem die Zeit gehört, der vergibt sie. Jede Zeit, die hinausgeht, belegt
 * hier vorher eigene Kästchen (Tabelle online); ans Team zurück kommt sie erst, wenn die Homepage bestätigt hat, dass sie nach dem Wegfall niemand gebucht hat – nie
 * durch Zeitablauf. Der Kalender macht das Angebot, das Modul Homepage ist nur der Bote, das Plugin entscheidet nur „frei oder nicht“.
 * Austauschordner homepage_kalender: soll.json hinaus (ohne Patienten), ist.json und eingang/ herein. Alles läuft über schritt(), im Dienst und nach jedem Klick.
 * Hier stehen Schalter, Zustand und Ablauf; die Regeln, welche Zeit hinausgeht, in OnlineAngebot, soll.json in OnlineSoll, der Eingang in OnlineEingang.
 */
final class Online {
    public static string $austausch = '/var/spool/praxisherz/austausch/homepage_kalender';
    /** Der Akuttermin, die mitgelieferte Terminart (Umstellung auf Fassung 4). Weitere stehen in OnlineArten. */
    public static function art(): string { return Speicher::wert('online_art'); }
    public const ANTEILE = [33 => 'jede dritte Zeit', 50 => 'jede zweite Zeit', 67 => 'zwei von drei Zeiten'];
    public const TAGE_MAX = 14;
    /** Ab wann ein Tag online geht; die Uhrzeit ist die Vorgabe des Feldes daneben (Minuten, null = keine). */
    public const FREIGABE = ['sofort' => ['sofort', null], 'abend' => ['am Abend vorher ab', 1080], 'tag' => ['am selben Tag ab', 420]];
    /** Sekunden ohne gelungenen Kontakt: gelb, rot. */
    public const GELB = 180;
    public const ROT = 900;
    public const PLUGIN = '0.16.0';
    /** Ab dieser Fassung kennt das Plugin weitere Terminarten, Terminlinks und die Frage vor der Buchung. */
    public const PLUGIN_ARTEN = '0.19.0';

    // ---- Einstellungen ----------------------------------------------------------------------------------------------

    /** Terminarten, die online stehen, auch „nur mit Terminlink“ (OnlineArten::weg); weitere mit den Werten, die für sie gelten. @return list<array<string,mixed>> */
    public static function arten(): array { return array_map(OnlineArten::wirksam(...), Speicher::zeilen('SELECT * FROM terminarten WHERE online = 1 AND aktiv = 1 ORDER BY pos, kennung')); }

    public static function ordnerDa(): bool { return @is_dir(self::$austausch) && !is_link(self::$austausch); }

    /** Warum lässt sich Online gerade nicht einschalten? '' = geht. */
    public static function geht(\PraxisherzModul $k, string $art): string {
        return match (true) {
            !self::ordnerDa() => 'Dafür braucht es das Modul Homepage (Einrichtung → Module).',
            !$k->nachrichtenBereit()['sms'] => 'Dafür braucht es SMS (Einrichtung → Verbindungen): Die Bestätigung geht nur an die Handynummer.',
            !(int)(Terminarten::eine($art)['aktiv'] ?? 0) => 'Diese Terminart ist ausgeschaltet. Bitte zuerst bei „Vergeben“ auf „ja“ stellen.',
            !Zeitplan::hatZeiten($art) => 'Bitte zuerst Terminzeiten eintragen.',
            default => '',
        };
    }

    /** Haken „Notfall- und Krisenwörter sind ärztlich geprüft“. @return array{name:string, zeit:int}|null */
    public static function woerterHaken(): ?array { $d = json_decode(Speicher::wert('woerter_haken'), true); return is_array($d) ? $d : null; }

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
        $paket = Oeffnung::paket($k);
        Speicher::schreiben(static function () use ($kennung, $in, $wer, $an, $war, $tage, $min, $anteil, $frei, $uhr, $paket): void {
            if (!empty($in['gesperrt'])) T2medSperre::bestaetigen($kennung, $wer, $paket);
            if (!empty($in['woerter'])) Speicher::setzen('woerter_haken', (string)json_encode(['name' => $wer, 'zeit' => Zeit::jetzt()], JSON_UNESCAPED_UNICODE));
            if ($an && !$war && ((empty($in['gesperrt']) && T2medSperre::unbestaetigt($kennung, $paket) !== '') || !self::woerterHaken())) throw new \InvalidArgumentException('Zum Einschalten bitte beide Haken setzen.');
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

    public static function buchung(mixed $b): bool { return is_string($b) && preg_match('/^[0-9a-f]{32}$/D', $b) === 1; }
    public static function platz(mixed $p): bool { return is_string($p) && preg_match('/^[0-9]{9,11}\.[0-9]{1,12}$/D', $p) === 1; }

    /** Sekunden seit dem letzten gelungenen Kontakt; null = noch keiner, oder er liegt in der Zukunft (die Uhr des Servers ging vor). */
    public static function kontakt(?array $ist): ?int { return $ist && $ist['zeit'] > 0 && $ist['zeit'] <= Zeit::jetzt() + 60 ? max(0, Zeit::jetzt() - $ist['zeit']) : null; }

    /** Nimmt die Homepage gerade Zeiten an? Sonst belegt der Kalender keine neuen. */
    public static function bereit(?array $ist): bool { return $ist && $ist['tabellen'] && $ist['plugin'] !== '' && version_compare($ist['plugin'], self::PLUGIN, '>=') && self::kontakt($ist) !== null && self::kontakt($ist) <= self::GELB; }

    // ---- Ein Schritt ------------------------------------------------------------------------------------------------

    /** Läuft Online oder der Absagelink, oder ist davon noch etwas offen (Zeiten draußen, Termine mit Link, wartende SMS)? */
    public static function laeuft(): bool {
        return (bool)self::arten() || (self::ordnerDa() && Anmeldung::an()) || (self::ordnerDa() && Absagelink::braucht()) || Speicher::zahl("SELECT COUNT(*) FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND ende > ?", [Zeit::jetzt()])
            || Speicher::zahl("SELECT COUNT(*) FROM termine WHERE (quelle = 'homepage' OR link_hash IS NOT NULL) AND stand IN ('gebucht', 'vorgemerkt') AND beginn > ?", [Zeit::jetzt()]) || Speicher::zahl("SELECT COUNT(*) FROM nachrichten WHERE stand = 'wartet' AND job = '' AND ab > 0 AND takt = 'online'") || Terminlink::laeuft();
    }

    /** Marke, mit der systemd den Dienst startet (praxisherz-kalender-online.path). */
    public static function marke(): string { return Speicher::$data . '/online.an'; }

    /** Ohne Klick, nach einem Update und stündlich: Der Weg zur Homepage beginnt auch, wenn ihn nur der Absage-Link in den SMS des Teams braucht. */
    public static function anstossen(\PraxisherzModul $k): void {
        try { self::schritt($k); } catch (\Throwable $e) { error_log('kalender online: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine()); }
    }

    /**
     * Eingang übernehmen, Rückmeldung auswerten, Angebot rechnen, soll.json schreiben, fällige SMS ablegen. Immer nur einer zugleich; nach einem Abbruch an jeder Stelle
     * holt der nächste Schritt nach. $ganz = false: Es hat sich nichts geändert, nur nachsehen (OnlineAngebot::rechnen). @return int Zahl der übernommenen Buchungen und Absagen
     */
    public static function schritt(\PraxisherzModul $k, bool $ganz = true): int {
        if (!self::laeuft()) { @unlink(self::marke()); if (self::ordnerDa()) @unlink(self::$austausch . '/soll.json'); return 0; }
        if (!is_file(self::marke())) @touch(self::marke());
        if (!self::ordnerDa()) { Nachricht::online($k); return 0; }
        $ganz = RecallTermin::annehmen($k) > 0 || $ganz;                                              // Terminlinks für Erinnerungen der Basis
        $sperre = fopen(Speicher::$data . '/online.sperre', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX)) return 0;
        try {
            $n = OnlineEingang::eingang($k);
            $ist = self::ist();
            Speicher::schreiben(static function () use ($k, $ist, $ganz, $n): void {
                self::auswerten($k, $ist);
                Terminlink::schritt($k, $ist);
                OnlineAngebot::rechnen($k, $ist, $ganz || $n > 0);
            });
            OnlineSoll::schreiben($k);                  // erst nach dem COMMIT: Nach außen geht nie eine Zeit, die hier nicht belegt ist
        } finally { flock($sperre, LOCK_UN); fclose($sperre); }
        Terminlink::versenden($k);
        Terminbogen::einsammeln($k);                                                                  // darauf wartet vielleicht der Terminlink einer Einladung
        Terminbogen::nachholen($k);
        Laborauftrag::abgleichen($k);
        Nachricht::online($k);
        RecallTermin::melden($k);
        Einladung::melden($k);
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
                $n = self::schritt($k, $jetzt !== $alt);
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
        if ($ist['plugin'] !== '' && $ist['plugin'] !== Speicher::wert('online_plugin')) {
            $wartet = OnlineArten::wartet() !== '';
            Speicher::setzen('online_plugin', $ist['plugin']);
            if ($wartet && OnlineArten::kann()) Speicher::setzen('online_sammel', '0');                // frisch aktualisiert: Was in der Praxis schon eingeschaltet ist, geht gleich hinaus
        }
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
    public static function sperren(string $platz): void {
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
        Menue::nehmen($zellen = (array)json_decode((string)$z['zellen'], true));
        foreach ($zellen as [$r, $s, $nr]) Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art) VALUES(?, ?, ?, 'gesperrt') ON CONFLICT DO UPDATE SET art = CASE WHEN termin IS NULL THEN 'gesperrt' ELSE art END", [$r, $s, $nr]);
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

    // ---- Angebot (gerechnet in OnlineAngebot) -------------------------------------------------------------------------

    /** Tage, für die online gebucht werden kann. @return list<string> */
    public static function tage(array $art, array $paket): array { return OnlineAngebot::tage($art, $paket); }
    /** Ab wann geht dieser Tag online? 0 = sofort */
    public static function freigabe(array $art, string $tag): int { return OnlineAngebot::freigabe($art, $tag); }
    /** Warum ist eine freie Zeit nicht online? @param list<string> $tage @return array<string, array<string, array<int, array{wort:string, kurz:string, satz:string, ziel:string}>>> Tag → Terminart → Beginn */
    public static function warum(\PraxisherzModul $k, array $tage, ?array $paket = null): array { return OnlineAngebot::warum($k, $tage, $paket); }
    /** So viele Zeiten gingen bei jedem Anteil hinaus. @return array{tag:string, zahl:int, luft:int, online:array<int,int>}|null */
    public static function beispiel(array $art, array $paket): ?array { return OnlineAngebot::beispiel($art, $paket); }
    /** Früheste online angebotene Zeit vor $vor, die sich noch zu holen lohnt. @return array{beginn:int, tag:string, uhr:string}|null */
    public static function fruehere(string $kennung, int $vor): ?array { return OnlineAngebot::fruehere($kennung, $vor); }

    /** „am Abend vorher ab 18:00 Uhr“ */
    private static function freigabeText(array $art): string { return self::FREIGABE[$art['freigabe']][0] . ' ' . Zeit::uhr((int)$art['freigabe_uhr']) . ' Uhr'; }

    /**
     * Zeiten, die gerade auf der Homepage stehen oder dort noch nicht bestätigt weg sind. bis = so lange kann dort noch gebucht werden (Unix), geht = wird gerade geholt.
     * @return list<array{beginn:int, ende:int, tag:string, bis:int, geht:bool}>
     */
    public static function draussen(string $von, string $bis = ''): array {
        $gilt = self::ist()['gilt_bis'] ?? 0;
        return array_map(static fn(array $z): array => ['beginn' => (int)$z['beginn'], 'ende' => (int)$z['ende'], 'tag' => (string)$z['tag'], 'bis' => $gilt ? min((int)$z['bis'], $gilt) : (int)$z['bis'], 'geht' => $z['stand'] === 'wird_geholt'],
            Speicher::zeilen("SELECT * FROM online WHERE stand IN ('angeboten', 'wird_geholt') AND tag BETWEEN ? AND ? AND ende > CAST(? AS INTEGER) ORDER BY beginn, nr", [$von, $bis ?: $von, Zeit::jetzt()]));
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
        self::schritt($k, false);
        $paket = Oeffnung::paket($k);
        $tag = Zeit::tagVon($beginn);
        $stand = 'weg';
        foreach (Frei::tag($kennung, $tag, $paket)['plaetze'] as $p) if ($p['beginn'] === $beginn) $stand = $p['frei'] || $p['mehr'] ? 'geholt' : ($p['online'] ? 'wartet' : 'weg');
        if ($stand === 'weg' && Speicher::zahl("SELECT COUNT(*) FROM online WHERE terminart = ? AND beginn = ? AND stand IN ('gebucht', 'gesperrt')", [$kennung, $beginn])) $stand = 'gebucht';
        $n = Frei::naechste($kennung, $paket, 1)[0] ?? null;
        return ['stand' => $stand, 'uhr' => Zeit::uhrVon($beginn), 'wann' => Zeit::kurz($tag) . ', ' . Zeit::uhrVon($beginn) . ' Uhr', 'naechste' => $n ? ['beginn' => $n['beginn'], 'uhr' => $n['uhr'], 'nah' => Zeit::nah($n['tag']), 'wann' => Zeit::kurz($n['tag']) . ', ' . $n['uhr'] . ' Uhr'] : null];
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
        if (!array_filter(self::arten(), static fn(array $a): bool => !OnlineArten::istWeitere($a)) && ($w = OnlineArten::wartet()) !== '') return ['art' => 'wartet', 'text' => $w];
        if ($s === null) return ['art' => 'wartet', 'text' => 'Noch kein Kontakt zur Homepage.' . ($ist && $ist['meldung'] !== '' ? ' ' . $ist['meldung'] : ' Das dauert etwa eine Minute.')];
        $grund = $ist['meldung'] !== '' ? ' ' . $ist['meldung'] : '';
        // War der letzte Lauf gut, meldet sich nicht die Homepage nicht, sondern der Dienst des Moduls Homepage auf diesem Server: Ein gescheiterter Lauf stünde mit Grund da
        if ($s > self::GELB && $ist['ok'] && $ist['meldung'] === '') return ['art' => $s > self::ROT ? 'rot' : 'gelb', 'text' => 'Praxisherz fragt die Homepage seit ' . $uhr . ' nicht mehr ab.' . ($s > self::ROT ? ' Dort ist nichts mehr buchbar. Bitte einem Admin sagen: Einrichtung → Server → Dienste neu starten.' : '')];
        if ($s > self::ROT) return ['art' => 'rot', 'text' => 'Die Homepage antwortet seit ' . $uhr . ' nicht. Dort ist nichts mehr buchbar.' . $grund];
        if ($s > self::GELB) return ['art' => 'gelb', 'text' => 'Die Homepage antwortet seit ' . $uhr . ' nicht.' . $grund];
        if (!$ist['tabellen']) return ['art' => 'rot', 'text' => 'Online nicht buchbar.' . $grund];
        return ['art' => 'an', 'text' => 'Online buchbar. Letzter Kontakt zur Homepage ' . $uhr . '.'];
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
        Speicher::tun('DELETE FROM klaeren WHERE termin IS NOT NULL AND termin NOT IN (SELECT id FROM termine)');
        if (($grenze = kal_modul()->fristen()->grenze('termine', Pflege::bisher(), Zeit::jetzt())) !== null) Speicher::tun('DELETE FROM klaeren WHERE zeit < CAST(? AS INTEGER)', [$grenze]);
    }
}
