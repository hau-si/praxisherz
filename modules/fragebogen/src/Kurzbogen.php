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
            if ((!self::$termin && !self::ist($b['daten'])) || Fachbaustein::sperre($b['daten']) !== '') continue;      // Briefkasten zu alt für den sofortigen Hinweis bei Warnzeichen
            $ab = array_map(static fn($x) => (int)($x['nur']['alter_min'] ?? 0), $b['daten']['bausteine'] ?? []);
            $o[] = ['id' => (int)$b['id'], 'titel' => self::titel((string)$b['titel']), 'symbol' => Boegen::aussehen($b)['symbol'], 'ab' => $ab ? min($ab) : 0];
        }
        return $o;
    }

    /** Liste und Schlüssel bereitstellen; ohne Briefkasten oder SMS bleibt die Liste leer. */
    public static function bereitstellen(\PraxisherzModul $k, ?int $jetzt = null): void {
        if (!@is_dir(self::$austausch) || is_link(self::$austausch)) return;      // Modul Telefon nicht installiert
        $jetzt ??= time();
        $d = ['format' => 1, 'boegen' => Postfach::eingerichtet() && $k->nachrichtenBereit()['sms'] ? self::liste() : [], 'schluessel' => base64_encode(sodium_crypto_box_publickey(self::paar($k)))];
        $datei = self::$austausch . '/kurzboegen.json';
        $alt = json_decode((string)@file_get_contents($datei), true);
        if (is_array($alt) && is_int($alt['zeit'] ?? null) && $jetzt - $alt['zeit'] < self::LISTE_NEU && $alt['zeit'] <= $jetzt && array_diff_key($alt, ['zeit' => 1]) === $d) return;
        self::schreiben($datei, (string)json_encode($d + ['zeit' => $jetzt], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
        foreach (['name', 'geburtsdatum', 'telefon'] as $f) if (!is_string($p[$f] ?? null) || $p[$f] === '') throw new \InvalidArgumentException('Name, Geburtsdatum oder Handynummer fehlt.');
        return $p;
    }

    private static function schicken(\PraxisherzModul $k, string $a, string $v, array $p, string $praxis, int $jetzt): void {
        $b = Boegen::eins((int)($p['bogen'] ?? 0));
        if (!$b || !$b['aktiv'] || (!self::$termin && !self::ist($b['daten']))) throw new \InvalidArgumentException('Dieser ' . (self::$termin ? 'Fragebogen' : 'Kurzfragebogen') . ' ist nicht mehr eingeschaltet.');
        $wer = mb_substr(trim((string)($p['wer'] ?? '')), 0, 60);
        $neu = Einladungen::anlegen($k, (int)$b['id'], ['name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum'], 'telefon' => $p['telefon'], 'nummer' => (string)($p['nummer'] ?? ''),
            'geschlecht' => (string)($p['geschlecht'] ?? '')], false, $wer !== '' ? $wer : (self::$termin ? 'Kalender' : 'Telefon'), $jetzt);
        // Zuerst merken, dann verschicken: So kommt die Antwort auch nach einem Abbruch ans Anliegen
        $m = self::merkliste();
        $m[$neu['id']] = ['a' => $a, 'v' => $v, 's' => 'unterwegs', 'z' => $jetzt];
        self::merken($m);
        try {
            Einladungen::verschicken($k, (array)Einladungen::eins($neu['id']), ['sms'], $neu['code'], $praxis);
        } catch (\Throwable $x) {
            Einladungen::zurueckziehen($neu['id']);
            unset($m[$neu['id']]);
            self::merken($m);
            throw $x;
        }
    }

    // ---- Rückmeldung an das Telefon ----------------------------------------------------------------------------------------------

    /** Was sich an den verschickten Kurzfragebögen geändert hat, an das Anliegen melden (nach dem Abgleich). @return int Zahl der Meldungen */
    public static function melden(\PraxisherzModul $k, ?int $jetzt = null): int {
        $m = self::merkliste();
        if (!$m || !@is_dir(self::$austausch)) return 0;
        $jetzt ??= time();
        $n = 0;
        foreach ($m as $id => $x) {
            $e = Einladungen::eins((string)$id);
            $was = self::was($k, $e, $x['s']);
            if ($was === null) { if ($jetzt - (int)$x['z'] > self::MERKEN_TAGE * 86400) unset($m[$id]); continue; }
            if (!self::antworten($x['a'], $x['v'], $was + ['einladung' => $e ? (string)$id : ''], $jetzt)) continue;      // Telefon hat noch keinen Schlüssel oder Ordner voll: beim nächsten Mal
            $n++;
            if (in_array($was['stand'], ['da', 'zurueck', 'fehler'], true)) unset($m[$id]); else $m[$id]['s'] = $was['stand'];
        }
        self::merken($m);
        return $n;
    }

    /** Neuer Stand einer Einladung, null = nichts Neues. */
    private static function was(\PraxisherzModul $k, ?array $e, string $bisher): ?array {
        if ($e === null || $e['status'] === 'zurueckgezogen') return ['stand' => 'zurueck'];
        $titel = ['titel' => self::titel((string)$e['titel'])];
        if (in_array($e['status'], ['ausgefuellt', 'abgelegt'], true) && $e['antworten'] !== '') {
            if ((int)$e['geb_ok'] !== 1) return $bisher === 'pruefen' ? null : ['stand' => 'pruefen', 'zeit' => (int)$e['ausgefuellt'], 'achtung' => (int)$e['warn'] === Warnzeichen::OFFEN] + $titel;
            return ['stand' => 'da', 'zeit' => (int)$e['ausgefuellt']] + $titel + self::inhalt((array)$e['bogen'], Einladungen::antworten($k, $e));
        }
        if ($e['status'] === 'abgelaufen') return $bisher === 'abgelaufen' ? null : ['stand' => 'abgelaufen'] + $titel;
        if ($bisher !== 'unterwegs') return null;
        foreach (Einladungen::nachrichtenStand($k, $e) as $s) {
            if ($s['stand'] !== 'fehler') continue;
            Einladungen::zurueckziehen((string)$e['id']);
            return ['stand' => 'fehler', 'grund' => 'Die SMS ging nicht hinaus' . ($s['meldung'] !== '' ? ': ' . mb_substr($s['meldung'], 0, 200) : '.')] + $titel;
        }
        return null;
    }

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
