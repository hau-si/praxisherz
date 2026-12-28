<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Kurzfragebögen vor Rückruf oder Termin (Bogen mit kurzbogen = true): Das Modul Telefon bietet die eingeschalteten am Anliegen an, dieses Modul verschickt sie
 * und gibt die Antworten zurück. Austauschordner fragebogen_telefon, Format in docs/MODUL-SCHNITTSTELLE.md:
 *   kurzboegen.json        Liste der eingeschalteten Kurzbögen und öffentlicher Schlüssel für Aufträge (keine Patientendaten)
 *   auftraege/<32hex>.json Telefon → hier: Patient und Bogen, verschlüsselt (sodium sealed box)
 *   antworten/<32hex>.json.enc hier → Telefon: Stand und Antworten, verschlüsselt mit dem öffentlichen Schlüssel des Telefons
 * Der Kalender benutzt denselben Weg für den Fragebogen zum Termin (Ordner fragebogen_kalender, alle eingeschalteten Bögen, Antworten als sealed box): fuerKalender().
 * Dazu nur dort aenderungen/<32hex>.json Kalender → hier: Termin abgesagt oder Patient zugeordnet, verschlüsselt (aenderungen()).
 * Angaben zum Patienten und Antworten stehen im Ordner nie im Klartext. Jeder Auftrag geht höchstens einmal und nie verspätet hinaus.
 */
final class Kurzbogen {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_telefon';
    public static string $kalender = '/var/spool/praxisherz/austausch/fragebogen_kalender';
    /** Arbeitet gerade für den Kalender (nur innerhalb von fuerKalender) */
    private static bool $termin = false;
    /** Vorsilbe der Muster im Titel; am Anliegen steht nur der Rest. */
    public const VORSILBE = 'Kurzfragebogen: ';
    /** Die Liste gilt im Telefon eine Stunde (Kurzbogen::FRISCH dort); unverändert wird sie nur alle zehn Minuten neu geschrieben. */
    private const LISTE_NEU = 600;
    /** Ältere Aufträge (Server war aus) gehen nicht mehr hinaus: Der Rückruf ist dann meist schon gewesen. */
    public const SPAETESTENS = 7200;
    private const HAENGT = 300;
    private const JE_LAUF = 20;
    private const MERKEN_TAGE = 60;
    /** Was dieses Modul vom Kalender versteht: Auftrag ohne Titel und Termin in der SMS, Änderungen nach dem Verschicken, Wunsch nach Zusatzwerten in der Antwort (Laborwahl), denselben Bogen noch einmal zum Ergänzen */
    private const KANN = ['neutral', 'aenderungen', 'labor', 'ergaenzen'];
    /** Titel, den der Patient bei einer Einladung zum Kontrolltermin liest: nie der des Bogens (Kalender: Einladung) */
    public const TITEL_NEUTRAL = 'Fragebogen zu Ihrem Kontrolltermin';
    private const KENNUNG = '/^[0-9a-f]{32}$/D';
    private const AAD = 'praxisherz-vorgang-v2';

    /** Dieselben Schritte für den Ordner des Kalenders. */
    public static function fuerKalender(callable $tun): mixed {
        $alt = self::$austausch;
        self::$austausch = self::$kalender; self::$termin = true;
        try { return $tun(); } finally { self::$austausch = $alt; self::$termin = false; }
    }

    public static function ist(array $bogen): bool { return ($bogen['kurzbogen'] ?? false) === true; }

    public static function titel(string $t): string { return str_starts_with($t, self::VORSILBE) ? mb_substr($t, mb_strlen(self::VORSILBE)) : $t; }

    // ---- Angebot an das Telefon --------------------------------------------------------------------------------------------------

    /** @return list<array{id:int, titel:string, symbol:string, ab:int}> eingeschaltete Kurzbögen (für den Kalender: alle eingeschalteten Bögen); ab = Mindestalter */
    public static function liste(): array {
        $o = [];
        foreach (Boegen::alle(true) as $b) {
            // Die Anmeldung zur Lehrpraxis geht nur per E-Mail und gehört zu keinem Termin
            if ((!self::$termin && !self::ist($b['daten'])) || (self::$termin && Lehranmeldung::hat($b['daten'])) || Fachbaustein::sperre($b['daten']) !== '' || Laborwahl::sperre($b['daten']) !== '') continue;      // Briefkasten zu alt für den sofortigen Hinweis bei Warnzeichen
            $ab = array_map(static fn($x) => (int)($x['nur']['alter_min'] ?? 0), $b['daten']['bausteine'] ?? []);
            $o[] = ['id' => (int)$b['id'], 'titel' => self::titel((string)$b['titel']), 'symbol' => Boegen::aussehen($b)['symbol'], 'ab' => $ab ? min($ab) : 0];
        }
        return $o;
    }

    /** Geht ein Bogen auch nur als Link, den der Kalender selbst verschickt? Mit einem Code per SMS für jeden nicht: Der ginge dann ohne Erklärung hinaus. */
    private static function nurLink(): bool { return Postfach::eingerichtet() && Einladungen::einstellungen()['faktor'] !== 'sms'; }

    /** Liste und Schlüssel bereitstellen; ohne Briefkasten oder SMS bleibt die Liste leer. */
    public static function bereitstellen(\PraxisherzModul $k, ?int $jetzt = null): void {
        if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;      // Modul Telefon nicht installiert
        $jetzt ??= time();
        $boegen = Postfach::eingerichtet() && $k->nachrichtenBereit()['sms'] ? self::liste() : [];
        $d = ['format' => 1, 'boegen' => $boegen, 'schluessel' => base64_encode(sodium_crypto_box_publickey(self::paar($k)))] + (self::$termin ? ['kann' => self::KANN, 'link' => self::nurLink() ? array_column(self::liste(), 'id') : [], 'labor' => array_values(array_filter(array_column($boegen, 'id'), static fn(int $i): bool => Laborwahl::hat((array)(Boegen::eins($i)['daten'] ?? []))))] : []);
        $datei = self::$austausch . '/kurzboegen.json';
        $alt = json_decode((string)@file_get_contents($datei), true);
        if (is_array($alt) && is_int($alt['zeit'] ?? null) && $jetzt - $alt['zeit'] < self::LISTE_NEU && $alt['zeit'] <= $jetzt && array_diff_key($alt, ['zeit' => 1]) === $d) return;
        self::schreiben($datei, (string)json_encode($d + ['zeit' => $jetzt], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Bögen zur Auswahl auf der DMP-Seite des Moduls Auswertung (boegen.json im Ordner auswertung_fragebogen, auch ohne „gewuenscht“: Es sind keine Patientendaten). an = true: was der Kalender mitschicken kann,
     * dieselben Nummern wie in seiner kurzboegen.json. an = false: ausgeschaltete DMP-Bögen zum Durchsehen. Geschrieben nur bei einer Änderung, nach jedem Speichern, Schalten und Löschen und aus dem Abgleich. Wirft nie.
     */
    public static function auswertungMelden(): void {
        try {
            $o = Vorsorge::$austausch;
            if (!@is_dir($o) || is_link($o)) return;                  // Modul Auswertung nicht installiert
            $geht = Postfach::eingerichtet() && (self::nurLink() || \fb_modul()->nachrichtenBereit()['sms']); $l = [];
            foreach ($geht ? self::fuerKalender(static fn(): array => self::liste()) : [] as $b) $l[] = ['id' => $b['id'], 'titel' => $b['titel'], 'an' => true];
            foreach (Boegen::alle() as $b) if (!$b['aktiv'] && (str_starts_with((string)$b['muster'], 'dmp') || preg_match('/^DMP\b/u', (string)$b['titel']))) $l[] = ['id' => $b['id'], 'titel' => self::titel((string)$b['titel']), 'an' => false];
            $soll = ['format' => 1, 'boegen' => $l];
            if (json_decode((string)@file_get_contents("$o/boegen.json"), true) === $soll) return;
            $t = json_encode($soll, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); $tmp = "$o/.boegen." . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, $t) !== strlen($t) || !@chmod($tmp, 0660) || !@rename($tmp, "$o/boegen.json")) @unlink($tmp);
        } catch (\Throwable $x) { error_log('fragebogen: Bögen für die Auswertung: ' . get_class($x)); }
    }

    /** Schlüsselpaar für Aufträge; der geheime Teil liegt verschlüsselt in der Datenbank. */
    private static function paar(\PraxisherzModul $k): string {
        $geheim = Speicher::wert('kurz_geheim');
        if ($geheim !== '') return (string)base64_decode($k->entschluesseln($geheim, 'kurzbogen'), true);
        $p = sodium_crypto_box_keypair();
        Speicher::setzen('kurz_geheim', $k->verschluesseln(base64_encode($p), 'kurzbogen'));
        return $p;
    }

    private static function schreiben(string $datei, string $inhalt): bool {
        $ordner = dirname($datei);
        if (!is_dir($ordner) && !@mkdir($ordner, 0770) && !is_dir($ordner)) return false;
        if ($ordner !== self::$austausch) @chmod($ordner, 0770);
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt)) { @unlink($tmp); return false; }
        @chmod($tmp, 0660);
        return @rename($tmp, $datei);
    }

    // ---- Aufträge ----------------------------------------------------------------------------------------------------------------

    /** Einladung → {a: Auftrag, v: Anliegen, s: Stand, z: Zeit}; nur Kennungen, nie Patientendaten. */
    private static function merkliste(): array {
        $m = json_decode(Speicher::wert(self::$termin ? 'termin_anliegen' : 'kurz_anliegen', '{}'), true);
        return is_array($m) ? array_filter($m, static fn($x) => is_array($x) && isset($x['a'], $x['v'], $x['s'], $x['z'])) : [];
    }

    private static function merken(array $m): void { Speicher::setzen(self::$termin ? 'termin_anliegen' : 'kurz_anliegen', (string)json_encode($m ?: new \stdClass())); }

    /** Fällige Aufträge des Telefons verschicken (Abgleich, jede Minute). @return int Zahl der verschickten Kurzfragebögen */
    public static function auftraege(\PraxisherzModul $k, string $praxis, ?int $jetzt = null): int {
        $ordner = self::$austausch . '/auftraege';
        if (!@is_dir($ordner) || is_link($ordner)) return 0;
        $jetzt ??= time();
        // Beansprucht, aber nie fertig geworden (Absturz): Ob die SMS hinausging, ist offen – deshalb nie noch einmal schicken, sondern melden
        foreach (@glob($ordner . '/*.nehme') ?: [] as $f) {
            if ($jetzt - (int)@filemtime($f) < self::HAENGT) continue;
            $a = basename($f, '.nehme');
            $schon = in_array($a, array_column(self::merkliste(), 'a'), true);
            $v = self::anliegen($f);
            if (preg_match(self::KENNUNG, $a) && !$schon && $v !== '' && !self::antworten($a, $v, ['stand' => 'fehler', 'grund' => 'Beim Verschicken ist etwas abgebrochen. Bitte im Modul Fragebogen nachsehen, ob die Einladung hinausging.'], $jetzt)) continue;
            @unlink($f);
        }
        $n = 0;
        foreach (array_slice(@glob($ordner . '/*.json') ?: [], 0, self::JE_LAUF * 5) as $f) {
            $a = basename($f, '.json');
            if (!preg_match(self::KENNUNG, $a) || is_link($f) || (int)@filesize($f) > 20000) { @unlink($f); continue; }
            $d = json_decode((string)@file_get_contents($f), true);
            if (is_array($d) && is_int($d['ab'] ?? null) && $d['ab'] > $jetzt && $d['ab'] <= $jetzt + 120) continue;      // „Rückgängig“ steht noch da
            $v = self::anliegen($f);
            if ($v === '') { @unlink($f); continue; }
            $eigen = $ordner . '/' . $a . '.nehme';
            if (!@rename($f, $eigen)) continue;                // im letzten Augenblick zurückgenommen
            @touch($eigen);
            $fehler = '';
            try {
                $p = self::oeffnen($k, (array)$d, $a, $v);
                if ($jetzt - (int)($d['ab'] ?? 0) > self::SPAETESTENS) throw new \InvalidArgumentException('Der Auftrag war zu alt (Server aus?). Bitte bei Bedarf neu schicken.');
                self::schicken($k, $a, $v, $p, $praxis, $jetzt);
                if (++$n >= self::JE_LAUF) { @unlink($eigen); break; }
            } catch (\InvalidArgumentException $x) { $fehler = $x->getMessage(); }
            catch (\Throwable $x) { error_log('fragebogen: Kurzfragebogen: ' . get_class($x)); $fehler = 'Der Versand hat nicht geklappt. Bitte im Modul Fragebogen versuchen.'; }
            if ($fehler === '' || self::antworten($a, $v, ['stand' => 'fehler', 'grund' => $fehler], $jetzt)) @unlink($eigen);
        }
        return $n;
    }

    /** Kennung des Anliegens aus der Auftragsdatei (steht als einziges offen darin), '' = unbrauchbar. */
    private static function anliegen(string $datei): string {
        $d = json_decode((string)@file_get_contents($datei), true);
        return is_array($d) && ($d['format'] ?? 0) === 1 && is_string($d['anliegen'] ?? null) && preg_match('/^[0-9A-Za-z_-]{8,60}$/D', $d['anliegen']) ? $d['anliegen'] : '';
    }

    private static function oeffnen(\PraxisherzModul $k, array $d, string $auftrag, string $anliegen): array {
        $roh = base64_decode((string)($d['box'] ?? ''), true);
        $klar = $roh === false || strlen($roh) < SODIUM_CRYPTO_BOX_SEALBYTES ? false : sodium_crypto_box_seal_open($roh, self::paar($k));
        $p = $klar === false ? null : json_decode($klar, true);
        // Kennungen stehen auch innen: Ein Umschlag lässt sich nicht an ein anderes Anliegen hängen
        if (!is_array($p) || ($p['auftrag'] ?? '') !== $auftrag || ($p['anliegen'] ?? '') !== $anliegen) throw new \InvalidArgumentException('Der Auftrag ließ sich nicht lesen. Bitte erneut schicken.');
        foreach (self::istLink($p) ? ['name', 'geburtsdatum'] : ['name', 'geburtsdatum', 'telefon'] as $f) if (!is_string($p[$f] ?? null) || $p[$f] === '') throw new \InvalidArgumentException('Name, Geburtsdatum oder Handynummer fehlt.');
        return $p;
    }

    /** Auftrag des Kalenders ohne Versand: Der Link kommt mit der Antwort „bereit“ zurück und steht dort in der Einladung. */
    private static function istLink(array $p): bool { return self::$termin && ($p['nur_link'] ?? false) === true; }

    private static function schicken(\PraxisherzModul $k, string $a, string $v, array $p, string $praxis, int $jetzt): void {
        $link = self::istLink($p);
        if ($link && !self::nurLink()) throw new \InvalidArgumentException('Ein Link allein geht gerade nicht (Code per SMS für jeden eingeschaltet oder Briefkasten getrennt).');
        // Mehrere Bögen in einem Link: nur vom Kalender; einer, der ausgeschaltet wurde, fehlt dann einfach
        $ids = self::$termin && is_array($p['boegen'] ?? null) ? array_values(array_unique(array_filter($p['boegen'], 'is_int'))) : [(int)($p['bogen'] ?? 0)];
        $gibt = array_values(array_filter(array_slice($ids, 0, Auswahl::BOEGEN_MAX), static fn(int $i): bool => ($b = Boegen::eins($i)) && $b['aktiv'] && (self::$termin ? !Lehranmeldung::hat($b['daten']) : self::ist($b['daten']))));
        if (!$gibt) throw new \InvalidArgumentException('Dieser ' . (self::$termin ? 'Fragebogen' : 'Kurzfragebogen') . ' ist nicht mehr eingeschaltet.');
        $wer = mb_substr(trim((string)($p['wer'] ?? '')), 0, 60);
        $neu = Einladungen::anlegen($k, count($gibt) === 1 ? $gibt[0] : $gibt, ['name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'nummer' => (string)($p['nummer'] ?? ''),
            'geschlecht' => (string)($p['geschlecht'] ?? ''), 'selbst' => self::$termin && ($p['selbst'] ?? false) === true, 'ersetzt' => $noch = self::$termin && ($p['ergaenzen'] ?? false) === true]
            + (self::$termin && ($p['titel'] ?? '') === 'neutral' ? ['aussen' => self::TITEL_NEUTRAL] : []) + ($link ? ['gilt_bis' => (string)($p['gilt_bis'] ?? '')] : []), false, $wer !== '' ? $wer : (self::$termin ? 'Kalender' : 'Telefon'), $jetzt);
        // Zuerst merken, dann verschicken: So kommt die Antwort auch nach einem Abbruch ans Anliegen
        $m = self::merkliste();
        $m[$neu['id']] = ['a' => $a, 'v' => $v, 's' => 'unterwegs', 'z' => $jetzt] + ($link ? ['l' => 1] : []);
        self::merken($m);
        if ($link) return;      // hinaus geht hier nichts; „bereit“ meldet melden(), sobald der Bogen im Briefkasten liegt
        try {
            Einladungen::verschicken($k, (array)Einladungen::eins($neu['id']), ['sms'], $neu['code'], $praxis, ergaenzen: $noch, neutral: self::$termin && ($noch || ($p['neutral'] ?? false) === true || array_filter($gibt, static fn(int $i): bool => Laborwahl::hat((array)(Boegen::eins($i)['daten'] ?? [])))));
        } catch (\Throwable $x) {
            Einladungen::zurueckziehen($neu['id']);
            unset($m[$neu['id']]);
            self::merken($m);
            throw $x;
        }
    }

    // ---- Änderungen am Termin (nur Kalender) -------------------------------------------------------------------------------------

    /**
     * Der Termin wurde abgesagt (art zurueck: ein noch offener Bogen gilt nicht mehr, ein ausgefüllter bleibt) oder das Team hat den Patienten zugeordnet (art patient: Patientennummer nachtragen).
     * Zweimal dasselbe schadet nicht; was zu keinem Auftrag gehört, entfällt. @return int Zahl der erledigten Änderungen
     */
    public static function aenderungen(\PraxisherzModul $k): int {
        $ordner = self::$austausch . '/aenderungen';
        if (!self::$termin || !@is_dir($ordner) || is_link($ordner)) return 0;
        $n = 0;
        $dateien = @glob($ordner . '/*.json') ?: [];
        usort($dateien, static fn(string $a, string $b): int => ((int)@filemtime($a) <=> (int)@filemtime($b)) ?: strcmp($a, $b));
        foreach (array_slice($dateien, 0, self::JE_LAUF * 5) as $f) {
            $d = preg_match(self::KENNUNG, basename($f, '.json')) && !is_link($f) && (int)@filesize($f) <= 20000 ? json_decode((string)@file_get_contents($f), true) : null;
            $a = is_array($d) && ($d['format'] ?? 0) === 1 && is_string($d['auftrag'] ?? null) && preg_match(self::KENNUNG, $d['auftrag']) ? $d['auftrag'] : '';
            // Der Auftrag selbst liegt noch da: erst verschicken, dann ändern
            if ($a !== '' && (is_file(self::$austausch . "/auftraege/$a.json") || is_file(self::$austausch . "/auftraege/$a.nehme"))) continue;
            $roh = $a !== '' ? base64_decode((string)($d['box'] ?? ''), true) : false;
            $klar = is_string($roh) && strlen($roh) > SODIUM_CRYPTO_BOX_SEALBYTES ? sodium_crypto_box_seal_open($roh, self::paar($k)) : false;
            $x = $klar === false ? null : json_decode($klar, true);
            if (is_array($x) && ($x['auftrag'] ?? '') === $a) $n += (int)self::aendern($x);
            @unlink($f);
        }
        return $n;
    }

    /** Welche Einladung? Nach dem Ausfüllen steht sie nicht mehr in der Merkliste, dann nennt sie der Kalender. */
    private static function aendern(array $x): bool {
        $id = (string)(array_key_first(array_filter(self::merkliste(), static fn(array $m): bool => $m['a'] === $x['auftrag'])) ?? (is_string($x['einladung'] ?? null) ? $x['einladung'] : ''));
        $e = $id !== '' ? Einladungen::eins($id) : null;
        if (!$e) return false;
        if (($x['art'] ?? '') === 'zurueck') {
            if (!in_array($e['status'], ['neu', 'offen'], true)) return false;
            Einladungen::zurueckziehen($id);
            return true;
        }
        $nummer = is_string($x['nummer'] ?? null) ? ltrim($x['nummer'], '0') : '';
        if (($x['art'] ?? '') !== 'patient' || !preg_match('/^[1-9][0-9]{0,11}$/D', $nummer) || (string)$e['nummer'] !== '') return false;
        if ((string)$e['geburtsdatum'] !== '' && ($x['geburtsdatum'] ?? '') === $e['geburtsdatum']) { Speicher::pdo()->prepare("UPDATE einladungen SET nummer = ?, geaendert = ? WHERE id = ? AND nummer = ''")->execute([$nummer, time(), $id]); return true; }
        // Anderes Geburtsdatum: Vielleicht gehört der Bogen jemand anderem. Noch nicht Abgelegtes wartet auf „Geprüft – freigeben“
        Speicher::pdo()->prepare("UPDATE einladungen SET geb_ok = 0, geaendert = ? WHERE id = ? AND status = 'ausgefuellt' AND geb_ok = 1")->execute([time(), $id]);
        return true;
    }

    // ---- Rückmeldung an das Telefon ----------------------------------------------------------------------------------------------

    /** Was sich an den verschickten Kurzfragebögen geändert hat, an das Anliegen melden (nach dem Abgleich). @return int Zahl der Meldungen */
    public static function melden(\PraxisherzModul $k, ?int $jetzt = null): int {
        $vorher = $m = self::merkliste();
        if (!$m || !@is_dir(self::$austausch)) return 0;
        $jetzt ??= time();
        $n = 0;
        foreach ($m as $id => $x) {
            $e = Einladungen::eins((string)$id);
            $was = self::was($k, $e, $x['s'], isset($x['l']));
            if ($was === null) { if ($jetzt - (int)$x['z'] > self::MERKEN_TAGE * 86400) unset($m[$id]); continue; }
            if (!self::antworten($x['a'], $x['v'], $was + ['einladung' => $e ? (string)$id : ''], $jetzt)) continue;      // Telefon hat noch keinen Schlüssel oder Ordner voll: beim nächsten Mal
            $n++;
            if (in_array($was['stand'], ['da', 'zurueck', 'fehler'], true)) unset($m[$id]); else $m[$id]['s'] = $was['stand'];
        }
        if ($m !== $vorher) self::merken($m);
        return $n;
    }

    /** Neuer Stand einer Einladung, null = nichts Neues. */
    private static function was(\PraxisherzModul $k, ?array $e, string $bisher, bool $link = false): ?array {
        if ($e === null || $e['status'] === 'zurueckgezogen') return ['stand' => 'zurueck'];
        $titel = ['titel' => self::titel((string)$e['titel'])];
        // Mehrere Bögen in einem Link: Nach dem Ausfüllen ist jeder ein eigener Eintrag, der Kalender bekommt alle zusammen – erst, wenn alle freigegeben sind
        $teile = (string)($e['gruppe'] ?? '') !== '' && $e['gruppe'] === $e['id'] ? Einladungen::gruppe((string)$e['id']) : [$e];
        if (count($teile) > 1 && $e['antworten'] !== '') {
            $titel = ['titel' => mb_substr(implode(' · ', array_map(static fn(array $x): string => self::titel((string)$x['titel']), $teile)), 0, 120)];
            if (array_filter($teile, static fn(array $x): bool => (int)$x['geb_ok'] !== 1)) return $bisher === 'pruefen' ? null : ['stand' => 'pruefen', 'zeit' => (int)$e['ausgefuellt'], 'achtung' => (bool)array_filter($teile, static fn(array $x): bool => (int)$x['warn'] === Warnzeichen::OFFEN)] + $titel;
            $warn = $zeilen = $labor = [];
            foreach ($teile as $x) { $a = Einladungen::antworten($k, $x); $labor = $labor ?: self::labor((array)$x['bogen'], $a); $i = self::inhalt((array)$x['bogen'], $a); array_push($warn, ...$i['warn']); array_push($zeilen, ['frage' => self::titel((string)$x['titel']), 'text' => ''], ...$i['zeilen']); }
            return ['stand' => 'da', 'zeit' => (int)$e['ausgefuellt']] + $titel + ['warn' => $warn, 'zeilen' => $zeilen] + $labor;
        }
        if (in_array($e['status'], ['ausgefuellt', 'abgelegt'], true) && $e['antworten'] !== '') {
            // Selbst gebucht: Der Bogen wartet im Modul Fragebogen auf den Patienten, zum Termin gehören die Antworten schon
            if ((int)$e['geb_ok'] !== 1 && !($e['vertretung'] === FesteLinks::MARKE && (int)$e['geb_ok'] === -1)) return $bisher === 'pruefen' ? null : ['stand' => 'pruefen', 'zeit' => (int)$e['ausgefuellt'], 'achtung' => (int)$e['warn'] === Warnzeichen::OFFEN] + $titel;
            return ['stand' => 'da', 'zeit' => (int)$e['ausgefuellt']] + $titel + self::inhalt((array)$e['bogen'], $a = Einladungen::antworten($k, $e)) + self::labor((array)$e['bogen'], $a);
        }
        if ($e['status'] === 'abgelaufen') return $bisher === 'abgelaufen' ? null : ['stand' => 'abgelaufen'] + $titel;
        if ($bisher !== 'unterwegs') return null;
        if ($link) return $e['status'] === 'offen' ? ['stand' => 'bereit', 'link' => Einladungen::link($k, $e), 'gilt' => (int)$e['ablauf']] + $titel : null;
        foreach (Einladungen::nachrichtenStand($k, $e) as $s) {
            if ($s['stand'] !== 'fehler') continue;
            Einladungen::zurueckziehen((string)$e['id']);
            return ['stand' => 'fehler', 'grund' => 'Die SMS ging nicht hinaus' . ($s['meldung'] !== '' ? ': ' . mb_substr($s['meldung'], 0, 200) : '.')] + $titel;
        }
        return null;
    }

    /** Wunsch nach Zusatzwerten, nur für den Kalender. */
    private static function labor(array $bogen, array $inhalt): array { return self::$termin && ($w = Laborwahl::wunsch($bogen, $inhalt)) ? ['labor' => $w] : []; }

    /** Antworten zum Anzeigen: warn = Warnzeichen, zeilen = alle Fragen mit kurzer Bezeichnung (hinweis = für den Arzt hervorgehoben). */
    public static function inhalt(array $bogen, array $inhalt): array {
        $antworten = (array)($inhalt['antworten'] ?? []);
        $zeilen = [];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            $w = $antworten[$b['id']] ?? null;
            $unklar = $inhalt['unklar'][$b['id']] ?? null;
            if (in_array($b['typ'], ['info', 'ergebnis', 'unterschrift', 'zeichnung'], true) || ($w === null && !is_string($unklar)) || $w === [] || $w === '') continue;
            $gewaehlt = is_array($w) ? $w : [$w];
            $hin = array_filter($gewaehlt, static fn($i) => is_int($i) && (($b['arzt'] ?? '') === 'hinweis' ? ($b['optionen'][$i]['arzt'] ?? false) : (($b['arzt'] ?? '') === 'warnzeichen' && ($b['optionen'][$i]['still'] ?? false))));
            $zeilen[] = ['frage' => mb_substr((string)($b['kurz'] ?? $b['frage']), 0, 120), 'text' => mb_substr($w !== null ? Boegen::antwortText($b, $w) : $unklar . ' (bitte prüfen)', 0, 3000)] + ($hin ? ['hinweis' => true] : []);
        }
        return ['warn' => Kurzfassung::warnzeichen($bogen, $inhalt), 'zeilen' => $zeilen];
    }

    /** Meldung verschlüsselt ablegen (Format 2 der Anliegen); false = geht gerade nicht. */
    private static function antworten(string $auftrag, string $anliegen, array $d, int $jetzt): bool {
        $klar = (string)json_encode(['format' => 1, 'auftrag' => $auftrag, 'anliegen' => $anliegen] + $d + ['zeit' => $jetzt], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ziel = self::$austausch . '/antworten/' . $auftrag . '-' . bin2hex(random_bytes(3)) . '.json.enc';
        if (self::$termin) {
            $pub = base64_decode((string)@file_get_contents(self::$austausch . '/antwort-schluessel'), true);
            return is_string($pub) && strlen($pub) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES && self::schreiben($ziel, base64_encode(sodium_crypto_box_seal($klar, $pub)));
        }
        $pub = @openssl_pkey_get_public((string)@file_get_contents(self::$austausch . '/telefon-schluessel.pem'));
        if ($pub === false) return false;
        $schluessel = random_bytes(32);
        $iv = random_bytes(12);
        $ct = openssl_encrypt($klar, 'aes-256-gcm', $schluessel, OPENSSL_RAW_DATA, $iv, $tag, self::AAD);
        if ($ct === false || !openssl_public_encrypt($schluessel, $ek, $pub, OPENSSL_PKCS1_OAEP_PADDING)) return false;
        return self::schreiben($ziel, (string)json_encode(['v' => 2, 'cipher' => 'AES-256-GCM', 'ek' => base64_encode($ek),
            'iv' => base64_encode($iv), 'ct' => base64_encode($ct), 'tag' => base64_encode((string)$tag)]));
    }
}
