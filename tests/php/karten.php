<?php
declare(strict_types=1);
// Anmeldung mit Mitarbeiterkarte: Rechenwege, Anlernen, Anmelden, Abnehmen, Passwort-Regeln, Seiten. Die Karte ist nachgebaut
// (eigene Rechnung nach dem Ablauf der DESFire-Karte); keine echte Karte, kein echter Leser. Nur erfundene Daten.
require __DIR__ . '/lib.php';
require __DIR__ . '/browser.php';
require_once dirname(__DIR__, 2) . '/core/php/modul/Praxisherz.php';

use Praxisherz\Core\{Auth, Desfire, Kalenderebenen, Karten, Kartensperre, Qualifikationen, Request, Response, Starter, T2medKarte, Web};

/** Nachgebaute DESFire-Karte samt Leser: beantwortet die Befehle, die der Agent durchreicht. */
final class Testkarte {
    /** @var array<string,string> Anwendung → Schlüssel 0 */
    public array $apps = [];
    public string $gewaehlt = "\0\0\0";
    public bool $frei = true;                  // Auslieferungszustand: Anwendungen ohne Hauptschlüssel anlegbar
    private ?array $lauf = null;               // laufende Prüfung
    private ?string $sitzung = null;
    public string $atr = "\x3b\x81\x80\x01\x80\x80";
    public function __construct(public string $uid) {}

    private static function aes(bool $ver, string $k, string $d, string $iv): string {
        $f = $ver ? 'openssl_encrypt' : 'openssl_decrypt';
        return (string)$f($d, 'aes-128-cbc', $k, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);
    }

    public function senden(string $apdu): string {
        if ($apdu === "\xff\xca\x00\x00\x00") return $this->uid . "\x90\x00";
        if ($apdu[0] !== "\x90") return "\x6e\x00";
        $cmd = ord($apdu[1]);
        $daten = strlen($apdu) > 5 ? substr($apdu, 5, ord($apdu[4])) : '';
        $null = str_repeat("\0", 16);
        switch ($cmd) {
            case 0x5a:
                $this->lauf = $this->sitzung = null;
                if ($daten !== "\0\0\0" && !isset($this->apps[$daten])) return "\x91\xa0";
                $this->gewaehlt = $daten;
                return "\x91\x00";
            case 0xca:
                if (!$this->frei) return "\x91\xae";
                $aid = substr($daten, 0, 3);
                if (isset($this->apps[$aid])) return "\x91\xde";
                if ($daten[4] !== "\x81") return "\x91\x7e";
                $this->apps[$aid] = $null;
                return "\x91\x00";
            case 0xaa:
                if (!isset($this->apps[$this->gewaehlt])) return "\x91\xae";
                $b = random_bytes(16);
                $enc = self::aes(true, $this->apps[$this->gewaehlt], $b, $null);
                $this->lauf = ['b' => $b, 'iv' => $enc];
                $this->sitzung = null;
                return $enc . "\x91\xaf";
            case 0xaf:
                if (!$this->lauf || strlen($daten) !== 32) return "\x91\xae";
                $k = $this->apps[$this->gewaehlt];
                $klar = self::aes(false, $k, $daten, $this->lauf['iv']);
                $a = substr($klar, 0, 16);
                $b = $this->lauf['b'];
                $this->lauf = null;
                if (!hash_equals(substr($b, 1) . $b[0], substr($klar, 16))) return "\x91\xae";
                $this->sitzung = substr($a, 0, 4) . substr($b, 0, 4) . substr($a, 12, 4) . substr($b, 12, 4);
                return self::aes(true, $k, substr($a, 1) . $a[0], substr($daten, 16)) . "\x91\x00";
            case 0xc4:
                if ($this->sitzung === null || $daten[0] !== "\x00" || strlen($daten) !== 33) return "\x91\xae";
                $klar = self::aes(false, $this->sitzung, substr($daten, 1), $null);
                $neu = substr($klar, 0, 16);
                // Prüfsumme über Befehl, Schlüsselnummer, neuen Schlüssel und Fassung (CRC-32 ohne abschließendes Umdrehen)
                if (substr($klar, 17, 4) !== pack('V', crc32("\xc4\x00" . substr($klar, 0, 17)) ^ 0xffffffff) || trim(substr($klar, 21), "\0") !== '') return "\x91\x1e";
                $this->apps[$this->gewaehlt] = $neu;
                $this->sitzung = null;
                return "\x91\x00";
        }
        return "\x91\x1c";
    }
}

function k_env(): array {
    $env = new Env();
    $crt = $env->dir . '/server.crt';
    file_put_contents($crt, "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----\n");
    $st = new Starter($env->db, $env->secrets, $env->config, dirname(__DIR__, 2) . '/core', $crt);
    return [$env, $st];
}

function k_web(Env $env, Starter $st, Browser $b): void {
    (new Praxisherz\Core\Arbeitsplaetze($env->db))->annahme(true);   // neue PCs ohne Rückfrage (die Freigabe prüft pc_freigabe.php)
    $b->web = fn() => new Web($env->config, $env->db, $env->users, new Auth($env->db, $env->users, $env->audit, $b->ip), $env->passkeys, $env->modules, $env->audit,
        static fn(string $uri) => '<svg/>', null, null, null, null, null, null, null, null, null, $st);
}

function k_agent(Browser $b, string $path, array $json, string $token): array {
    $h = ['host' => 'praxisherz.example.org', 'accept' => 'application/json', 'authorization' => 'Bearer ' . $token];
    $r = ($b->web)()->handle(new Request('POST', $path, [], [], [], $h, '192.0.2.50', (string)json_encode($json)));
    check($r->status === 200, 'Agent ' . $path . ': ' . $r->status . ' ' . $r->body);
    return json_decode($r->body, true);
}

/** Der Agent: Karte auflegen und die Befehle des Servers durchreichen, bis er fertig ist. */
function k_auflegen(Browser $b, string $token, Testkarte $karte): array {
    $a = k_agent($b, '/agent/karte', ['ereignis' => 'aufgelegt', 'atr' => bin2hex($karte->atr)], $token);
    for ($i = 0; $i < 12 && !$a['fertig']; $i++) {
        $antworten = [];
        foreach ($a['apdus'] as $hex) $antworten[] = bin2hex($karte->senden((string)hex2bin($hex)));
        $a = k_agent($b, '/agent/karte', ['ereignis' => 'antwort', 'vorgang' => $a['vorgang'], 'antworten' => $antworten], $token);
    }
    check($a['fertig'] === true, 'Vorgang endet nicht');
    return $a;
}

function k_platz(Browser $b, Starter $st, string $rechner = 'EMPFANG-1'): array {
    $r = ($b->web)()->handle(new Request('POST', '/agent/anmelden', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . $st->key()], '192.0.2.50', (string)json_encode(['rechner' => $rechner, 'system' => 'windows'])));
    check($r->status === 200, 'Agent anmelden');
    $a = json_decode($r->body, true);
    k_agent($b, '/agent/abholen', ['version' => '2.5.0', 'stand' => ''], $a['token']);
    return $a;
}

/** Umgebung mit Admin, eingeschalteter Kartenanmeldung, einem PC und einer für „carla“ angelernten Karte. */
function k_fertig(string $passwort = 'nie'): array {
    [$env, $st] = k_env();
    [$admin] = admin_browser($env); k_web($env, $st, $admin);
    [$uid] = $env->user('carla');
    $platz = k_platz($admin, $st);
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'sperren' => '1', 'passwort' => $passwort]);
    check($admin->last->status === 303, 'Einstellungen speichern: ' . $admin->last->status);
    $admin->post('/verwaltung/karten', ['aktion' => 'anlernen', 'person' => (string)$uid, 'platz' => $platz['id'], 'name' => 'Karte 1']);
    $karte = new Testkarte("\x04\x11\x22\x33\x44\x55\x66");
    $a = k_auflegen($admin, $platz['token'], $karte);
    check($a['ok'] === true && ($a['angelernt'] ?? false) === true, 'Anlernen: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
    // Browser am Empfang: vom Admin einmal mit dem Leser verbunden
    $admin->post('/verwaltung/karten', ['aktion' => 'browser-verbinden', 'platz' => $platz['id']]);
    $pc = new Browser($env, '192.0.2.50'); k_web($env, $st, $pc);
    $pc->weitere[Karten::COOKIE] = $admin->weitere[Karten::COOKIE];
    unset($admin->weitere[Karten::COOKIE]);
    return [$env, $st, $admin, $platz, $karte, $pc, $uid];
}

function k_frage(Browser $pc, array $mehr = []): array {
    $r = $pc->req('POST', '/anmelden/karte', ['weiter' => '/konto'] + $mehr);
    check($r->status === 200, 'Kartenabfrage: ' . $r->status);
    return json_decode($r->body, true);
}

function test_rechenwege(): void {
    check(bin2hex(Desfire::apdu(0x5a, Desfire::AID)) === '905a00000350485a00' && bin2hex(Desfire::apdu(0x6a)) === '906a000000', 'Befehl verpacken');
    check(Desfire::teilen("\x01\x02\x91\x00") === ["\x01\x02", "\x91\x00"] && Desfire::teilen('x') === ['', ''], 'Antwort teilen');
    // CRC-32 der Karte: bekannter Prüfwert für „123456789“ ist cbf43926, ohne das abschließende Umdrehen 340bc6d9 (niederwertiges Byte zuerst)
    check(bin2hex(Desfire::crc('123456789')) === 'd9c60b34', 'Prüfsumme');
    check(Desfire::kontaktlos("\x3b\x81\x80\x01\x80\x80") && !Desfire::kontaktlos("\x3b\xdd\x97\xff\x81\xb1\xfe\x45\x1f\x03") && !Desfire::kontaktlos(''), 'Nur kontaktlose Karten');
    $h = str_repeat("\x07", 32);
    $k1 = Desfire::schluessel($h, "\x04\x01\x02\x03\x04\x05\x06");
    check(strlen($k1) === 16 && $k1 !== Desfire::schluessel($h, "\x04\x01\x02\x03\x04\x05\x07") && $k1 !== Desfire::schluessel(str_repeat("\x08", 32), "\x04\x01\x02\x03\x04\x05\x06"), 'Schlüssel je Karte und Praxis verschieden');
    // Gegenseitige Prüfung gegen die nachgebaute Karte, mit richtigem und falschem Schlüssel
    $karte = new Testkarte("\x04\x01\x02\x03\x04\x05\x06");
    $karte->apps[Desfire::AID] = $k1;
    foreach ([[$k1, true], [str_repeat("\x01", 16), false]] as [$k, $soll]) {
        check($karte->senden(Desfire::apdu(0x5a, Desfire::AID)) === Desfire::OK, 'Anwendung wählen');
        [$encB, $st] = Desfire::teilen($karte->senden(Desfire::apdu(0xaa, "\0")));
        check($st === Desfire::WEITER, 'Prüfung beginnt');
        $a = random_bytes(16);
        $r = Desfire::antwort($k, $encB, $a);
        [$d, $st] = Desfire::teilen($karte->senden(Desfire::apdu(0xaf, $r['daten'])));
        check(($st === Desfire::OK && Desfire::bestaetigt($k, $d, $r['daten'], $a)) === $soll, 'Prüfung mit ' . ($soll ? 'richtigem' : 'falschem') . ' Schlüssel');
    }
}

function test_anlernen_und_anmelden(): void {
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('nie');
    $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
    check(str_contains($seite, 'Karte angelernt') && str_contains($seite, 'Karte 1') && str_contains($seite, 'Carla'), 'Karte steht in der Liste');
    check(isset($karte->apps[Desfire::AID]) && $karte->apps[Desfire::AID] !== Desfire::NULL_SCHLUESSEL, 'Karte trägt einen eigenen Schlüssel');
    $roh = (string)file_get_contents($env->dir . '/core.sqlite') . (string)@file_get_contents($env->dir . '/core.sqlite-wal');
    check(!str_contains($roh, bin2hex($karte->uid)) && !str_contains($roh, $karte->uid) && !str_contains($roh, bin2hex($karte->apps[Desfire::AID])) && !str_contains($roh, $karte->apps[Desfire::AID]), 'Weder Kartennummer noch Schlüssel in der Datenbank');
    // Sollzustand sagt dem Agent, dass er den Leser beobachten soll
    $soll = k_agent($admin, '/agent/abholen', ['version' => '2.5.0', 'stand' => ''], $platz['token'])['soll'];
    check($soll['karte'] === ['an' => true], 'Sollzustand mit Karte');

    // Anmeldeseite am PC: Hinweis, noch keine Karte
    $seite = $pc->get('/anmelden')->body;
    check(str_contains($seite, 'data-karte-anmeldung') && str_contains($seite, 'data-stand="0||0"') && str_contains($seite, 'Karte auf den Leser legen'), 'Anmeldeseite zeigt den Kartenhinweis');
    check(k_frage($pc) === ['an' => true, 'stand' => '0||0'], 'Ohne Karte keine Anmeldung');
    // Ein fremder Browser (ohne Verbindung zum Leser) erfährt nichts und wird nicht angemeldet, auch wenn die Karte liegt
    $a = k_auflegen($admin, $platz['token'], $karte);
    check($a['ok'] === true && $a['meldung'] === 'Carla' && $a['sperren'] === true, 'Karte erkannt: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
    $fremd = new Browser($env, '192.0.2.50'); k_web($env, $st, $fremd);
    check(k_frage($fremd) === ['an' => false] && $fremd->cookie === null && !str_contains($fremd->get('/anmelden')->body, 'data-karte-anmeldung'), 'Fremder Browser bleibt draußen');
    $fremd->weitere[Karten::COOKIE] = str_repeat('A', 43);
    check(k_frage($fremd) === ['an' => false], 'Erfundenes Cookie zählt nicht');
    // Der verbundene Browser wird angemeldet
    $d = k_frage($pc);
    check(($d['ok'] ?? false) === true && $d['weiter'] === '/konto' && $pc->cookie !== null, 'Mit Karte angemeldet');
    $konto = $pc->get('/konto');
    check($konto->status === 200 && str_contains($konto->body, 'data-karte="1"') && str_contains($konto->body, 'Carla'), 'Sitzung trägt die Kartenmarke');
    // Alltag der Karten in der Tagesdatei, nicht im Änderungsprotokoll; das Anlernen bleibt dort
    $audit = (string)file_get_contents($env->dir . '/audit.log');
    $tag = (string)file_get_contents($env->dir . '/karten-protokoll/' . date('Y-m-d') . '.log');
    check(str_contains($tag, ' carla karte-ok ') && str_contains($tag, ' agent karte-aufgelegt ') && !str_contains($audit, 'karte-ok') && !str_contains($audit, 'karte-aufgelegt') && str_contains($audit, 'karte-angelernt'),
        'Anmeldung steht im Kartenprotokoll');
    // Lebenszeichen des Agents hält die Karte, Module sehen die Marke im Menü
    k_agent($admin, '/agent/abholen', ['version' => '2.5.0', 'stand' => '', 'karte' => true], $platz['token']);
    check($pc->get('/sitzung/stand')->status === 200, 'Sitzung lebt');

    // Karte abnehmen: Sitzung sofort beendet
    $a = k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    check($a['ok'] === true, 'Abnehmen gemeldet');
    check($pc->get('/sitzung/stand')->status === 401, 'Sitzung nach dem Abnehmen beendet');
    check($pc->get('/konto')->status === 303, 'Seite verlangt wieder die Anmeldung');
    check(k_frage($pc)['stand'] === '0||0', 'Ohne Karte keine neue Anmeldung');

    // Abnehmen ohne Meldung (Netz weg): das nächste Lebenszeichen ohne Karte beendet die Sitzung ebenfalls
    k_auflegen($admin, $platz['token'], $karte);
    check((k_frage($pc)['ok'] ?? false) === true, 'Erneut angemeldet');
    k_agent($admin, '/agent/abholen', ['version' => '2.5.0', 'stand' => ''], $platz['token']);
    check($pc->get('/sitzung/stand')->status === 401, 'Lebenszeichen ohne Karte beendet die Sitzung');

    // Agent meldet sich gar nicht mehr: nach der Frist zählt die Karte nicht mehr
    k_auflegen($admin, $platz['token'], $karte);
    check((k_frage($pc)['ok'] ?? false) === true, 'Angemeldet vor dem Ausfall');
    Auth::$now = time() + Karten::FRISCH + 5;
    check($pc->get('/sitzung/stand')->status === 401 && k_frage($pc)['stand'] === '0||0', 'Ohne Lebenszeichen gilt die Karte als abgenommen');
    Auth::$now = null;
}

function test_falsche_karten(): void {
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('nie');
    // Kopie: gleiche Kartennummer, aber nicht der Schlüssel
    $kopie = new Testkarte($karte->uid);
    $kopie->apps[Desfire::AID] = Desfire::NULL_SCHLUESSEL;
    $a = k_auflegen($admin, $platz['token'], $kopie);
    check($a['ok'] === false && !isset($a['sperren']), 'Kopie abgelehnt');
    check(k_frage($pc)['stand'] === '0||0', 'Kopie meldet niemanden an');
    check(str_contains((string)file_get_contents($env->dir . '/audit.log'), 'karte-abgelehnt'), 'Ablehnung im Protokoll');
    // Unbekannte Karte, leere Karte, Kontaktkarte (z. B. Praxisausweis im selben Leser)
    $neu = new Testkarte("\x04\xaa\xbb\xcc\xdd\xee\xff");
    check(k_auflegen($admin, $platz['token'], $neu)['ok'] === false && $neu->apps === [], 'Unbekannte Karte: nichts angelegt');
    $r = k_agent($admin, '/agent/karte', ['ereignis' => 'aufgelegt', 'atr' => '3bdd97ff81b1fe451f03'], $platz['token']);
    check($r['fertig'] === true && $r['ok'] === false && !isset($r['apdus']), 'Kontaktkarte bekommt keine Befehle');
    // Erfundene oder alte Vorgänge, zu viele Antworten
    $r = k_agent($admin, '/agent/karte', ['ereignis' => 'antwort', 'vorgang' => str_repeat('a', 16), 'antworten' => ['9100']], $platz['token']);
    check($r['ok'] === false, 'Unbekannter Vorgang');
    $r = k_agent($admin, '/agent/karte', ['ereignis' => 'aufgelegt', 'atr' => bin2hex($karte->atr)], $platz['token']);
    $r = k_agent($admin, '/agent/karte', ['ereignis' => 'antwort', 'vorgang' => $r['vorgang'], 'antworten' => ['zz']], $platz['token']);
    check($r['ok'] === false, 'Unlesbare Antwort');
    // Ohne Zugang des Agents geht nichts
    $ohne = ($admin->web)()->handle(new Request('POST', '/agent/karte', [], [], [], ['host' => 'praxisherz.example.org', 'authorization' => 'Bearer ' . str_repeat('0', 64)], '192.0.2.50', '{"ereignis":"entfernt"}'));
    check($ohne->status === 401, 'Kartenmeldung ohne Zugang abgelehnt');

    // Anlernen: schon vergebene Karte, Karte eines anderen Servers, gesperrte Karte, unterbrochenes Anlernen
    [$uid2] = $env->user('dora');
    $lernen = function (Testkarte $k) use ($admin, $platz, $uid2): array {
        $admin->post('/verwaltung/karten', ['aktion' => 'anlernen', 'person' => (string)$uid2, 'platz' => $platz['id'], 'name' => '']);
        $a = k_auflegen($admin, $platz['token'], $k);
        $admin->get('/verwaltung/sicherheit?bereich=karte');   // zeigt das Ergebnis und räumt es weg
        return [$a, $admin->last->body];
    };
    [$a, $seite] = $lernen($karte);
    check($a['ok'] === false && str_contains($a['meldung'], 'gehört schon zu') && str_contains($seite, 'Anlernen nicht gelungen'), 'Vergebene Karte nicht doppelt');
    $fremd = new Testkarte("\x04\x77\x77\x77\x77\x77\x77");
    $fremd->apps[Desfire::AID] = str_repeat("\x55", 16);
    [$a] = $lernen($fremd);
    check($a['ok'] === false && str_contains($a['meldung'], 'anderen Praxisherz-Server'), 'Karte eines anderen Servers: ' . $a['meldung']);
    $zu = new Testkarte("\x04\x88\x88\x88\x88\x88\x88");
    $zu->frei = false;
    [$a] = $lernen($zu);
    check($a['ok'] === false && str_contains($a['meldung'], 'Auslieferungszustand'), 'Gesperrte Karte: ' . $a['meldung']);
    $halb = new Testkarte("\x04\x99\x99\x99\x99\x99\x99");
    $halb->apps[Desfire::AID] = Desfire::NULL_SCHLUESSEL;      // Anwendung angelegt, Schlüssel noch nicht geschrieben
    [$a, $seite] = $lernen($halb);
    check($a['ok'] === true && $halb->apps[Desfire::AID] !== Desfire::NULL_SCHLUESSEL && str_contains($seite, 'Dora'), 'Unterbrochenes Anlernen wird fertig: ' . $a['meldung']);
    // Karte entfernen und wieder anlernen (Schlüssel wird aus der Kartennummer berechnet)
    preg_match_all('/name="id" value="([0-9a-f]{16})"/', $seite, $m);
    check(count($m[1]) === 2, 'Zwei Karten in der Liste');
    foreach ($m[1] as $id) $admin->post('/verwaltung/karten', ['aktion' => 'karte-loeschen', 'id' => $id]);
    check(k_auflegen($admin, $platz['token'], $karte)['ok'] === false, 'Entfernte Karte meldet nicht mehr an');
    [$a] = $lernen($karte);
    check($a['ok'] === true, 'Entfernte Karte lässt sich wieder anlernen');
    // Zufällige Kennung wird nicht angenommen
    [$a] = $lernen(new Testkarte("\x08\x01\x02\x03"));
    check($a['ok'] === false && str_contains($a['meldung'], 'zufällige Kennung'), 'Zufällige Kennung');
}

function test_passwort_regeln(): void {
    // Einmal am Tag: Karte erkannt, Passwort verlangt; danach reicht am selben Tag die Karte.
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('taeglich');
    k_auflegen($admin, $platz['token'], $karte);
    $d = k_frage($pc);
    check($d === ['an' => true, 'stand' => '1|carla|0'] && $pc->cookie === null, 'Passwort verlangt statt Anmeldung');
    $seite = $pc->get('/anmelden')->body;
    check(str_contains($seite, 'Karte erkannt: Carla') && str_contains($seite, 'name="login" value="carla"') && str_contains($seite, 'data-stand="1|carla|0"'), 'Person ist vorgewählt');
    $pc->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($pc->last->status === 303 && $pc->cookie !== null, 'Mit Passwort angemeldet');
    check(str_contains($pc->get('/konto')->body, 'data-karte="1"'), 'Auch diese Sitzung hängt an der Karte');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    check($pc->get('/sitzung/stand')->status === 401, 'Abnehmen beendet auch die Passwort-Sitzung');
    $pc->cookie = null;
    k_auflegen($admin, $platz['token'], $karte);
    check((k_frage($pc)['ok'] ?? false) === true, 'Am selben Tag reicht die Karte');
    // Von Hand abgemeldet, Karte liegt noch: nicht sofort wieder anmelden, erst auf Knopfdruck
    $pc->get('/konto');
    $pc->post('/abmelden');
    check($pc->cookie === null && k_frage($pc)['stand'] === '1||1', 'Nach dem Abmelden keine Sofort-Anmeldung');
    check(str_contains($pc->get('/anmelden')->body, 'data-karte-erneut'), 'Knopf „Mit dieser Karte anmelden“');
    check((k_frage($pc, ['erneut' => '1'])['ok'] ?? false) === true, 'Auf Knopfdruck wieder angemeldet');
    // Am nächsten Tag wieder mit Passwort
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    $pc->cookie = null;
    Auth::$now = time() + 86400;
    k_auflegen($admin, $platz['token'], $karte);
    check(k_frage($pc)['stand'] === '1|carla|0', 'Am nächsten Tag wieder das Passwort');
    Auth::$now = null;

    // Immer mit Passwort
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('immer');
    k_auflegen($admin, $platz['token'], $karte);
    $pc->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $pc->post('/abmelden', []);
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    k_auflegen($admin, $platz['token'], $karte);
    check(k_frage($pc)['stand'] === '1|carla|0', 'Immer: Karte allein genügt nie');
}

function test_admin_und_schalter(): void {
    // Admin mit Karte: trotz „Karte allein genügt“ einmal am Tag Passwort und Code; Verwaltung verlangt danach die Bestätigung.
    [$env, $st] = k_env();
    [$admin, $aid, $secret] = admin_browser($env); k_web($env, $st, $admin);
    $platz = k_platz($admin, $st);
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'passwort' => 'nie']);
    check(str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'id="anlernen"'), 'Anlernen angeboten');
    $admin->post('/verwaltung/karten', ['aktion' => 'anlernen', 'person' => (string)$aid, 'platz' => $platz['id'], 'name' => 'Chef']);
    check(str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'Jetzt die neue Karte auf den Leser') && $admin->last->header('Refresh') !== null, 'Seite wartet auf die Karte');
    $karte = new Testkarte("\x04\x21\x22\x23\x24\x25\x26");
    check(k_auflegen($admin, $platz['token'], $karte)['ok'] === true, 'Admin-Karte angelernt');
    $admin->post('/verwaltung/karten', ['aktion' => 'browser-verbinden', 'platz' => $platz['id']]);
    check(str_contains((string)$admin->last->header('Set-Cookie'), 'ph_leser=') && str_contains((string)$admin->last->header('Set-Cookie'), 'HttpOnly; SameSite=Strict'), 'Cookie des Lesers');
    check(str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'Dieser Browser ist verbunden mit „EMPFANG-1“'), 'Verbindung angezeigt');
    $pc = new Browser($env, '192.0.2.50'); k_web($env, $st, $pc);
    $pc->weitere[Karten::COOKIE] = $admin->weitere[Karten::COOKIE];
    unset($admin->weitere[Karten::COOKIE]);   // der Verwaltungs-Browser steht nicht an diesem Leser
    k_auflegen($admin, $platz['token'], $karte);
    // Der Admin war heute schon voll angemeldet (admin_browser) – aber vor dem Einschalten; deshalb zuerst Passwort und Code.
    check(k_frage($pc)['stand'] === '1|anna|0', 'Admin: Karte allein genügt nicht');
    $pc->post('/anmelden', ['login' => 'anna', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($pc->last->header('Location') === '/anmelden/code', 'Admin braucht den Code');
    $pc->follow();
    Auth::$now = time() + 31;   // neuer Code-Schritt (der erste ist von admin_browser verbraucht)
    $pc->post('/anmelden/code', ['code' => code_now($secret, 1)]);
    Auth::$now = null;
    check($pc->last->status === 303 && $pc->last->header('Location') !== '/anmelden/code', 'Admin mit Code angemeldet: ' . $pc->last->status . ' ' . $pc->last->body);
    check(str_contains($pc->get('/konto')->body, 'data-karte="1"'), 'Sitzung hängt an der Karte (nach dem Code)');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    $pc->cookie = null;
    k_auflegen($admin, $platz['token'], $karte);
    check((k_frage($pc)['ok'] ?? false) === true, 'Danach reicht dem Admin heute die Karte');
    check($pc->get('/verwaltung/benutzer')->header('Location') === '/bestaetigen?weiter=' . rawurlencode('/verwaltung/benutzer'), 'Verwaltung verlangt nach der Kartenanmeldung die Bestätigung');

    // Ausschalten meldet alle Kartensitzungen ab; der Agent bekommt „aus“ und die Karte wird nicht mehr geprüft
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'passwort' => 'nie']);
    check($pc->get('/sitzung/stand')->status === 401, 'Ausschalten beendet die Kartensitzungen');
    check(k_agent($admin, '/agent/abholen', ['version' => '2.5.0', 'stand' => ''], $platz['token'])['soll']['karte'] === ['an' => false], 'Sollzustand: aus');
    $r = k_agent($admin, '/agent/karte', ['ereignis' => 'aufgelegt', 'atr' => bin2hex($karte->atr)], $platz['token']);
    check($r['fertig'] === true && $r['ok'] === false, 'Ausgeschaltet: keine Prüfung');
    check(k_frage($pc) === ['an' => false], 'Ausgeschaltet: Anmeldeseite fragt nicht');
    // Trennen und ungültige Eingaben
    $admin->post('/verwaltung/karten', ['aktion' => 'browser-trennen', 'platz' => $platz['id']]);
    check(!str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'Dieser Browser ist verbunden'), 'Getrennt');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'passwort' => 'egal']);
    check($admin->last->status === 422, 'Unbekannte Passwort-Auswahl');
    $admin->post('/verwaltung/karten', ['aktion' => 'anlernen', 'person' => '9999', 'platz' => $platz['id'], 'name' => '']);
    check($admin->last->status === 422, 'Anlernen für unbekannte Person');
    // Nur Basis-Admins verwalten Karten
    [$uid] = $env->user('carla');
    $c = new Browser($env); k_web($env, $st, $c);
    $c->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    $c->get('/konto');
    $c->post('/verwaltung/karten', ['aktion' => 'browser-verbinden', 'platz' => $platz['id']]);
    check($c->last->status === 403 && !isset($c->weitere[Karten::COOKIE]), 'Mitarbeiter können keinen Browser verbinden');
}

function test_sperren_je_pc(): void {
    // Sperren und Verzögerung: Vorgabe für alle PCs, je PC abweichend.
    [$env, $st, $admin, $platz, $karte] = k_fertig();
    $zweiter = k_platz($admin, $st, 'LABOR-1');
    $auf = static function (array $p) use ($admin, $karte): array {
        $a = k_auflegen($admin, $p['token'], $karte);
        k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $p['token']);
        return [$a['sperren'] ?? null, $a['sperren_nach'] ?? null];
    };
    check($auf($platz) === [true, 0], 'Vorgabe: sofort sperren');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'sperren' => '1', 'verzoegerung' => '20', 'passwort' => 'nie']);
    check($auf($platz) === [true, 20] && $auf($zweiter) === [true, 20], 'Allgemeine Verzögerung gilt für alle PCs');
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $zweiter['id'], 'sperren' => 'nein', 'verzoegerung' => '']);
    check($admin->last->status === 303 && $auf($zweiter) === [false, 20] && $auf($platz) === [true, 20], 'Ein PC sperrt nicht, der andere schon');
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '0']);
    check($auf($platz) === [true, 0], 'Eigene Verzögerung 0 = sofort, obwohl allgemein 20');
    // allgemein aus, ein PC trotzdem an
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'verzoegerung' => '20', 'passwort' => 'nie']);
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $zweiter['id'], 'sperren' => 'ja', 'verzoegerung' => '45']);
    check($auf($platz) === [false, 0] && $auf($zweiter) === [true, 45], 'Allgemein aus, ein PC sperrt nach 45 Sekunden');
    $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
    check(str_contains($seite, 'sperrt nach 45 s') && str_contains($seite, 'sperrt nicht') && str_contains($seite, 'name="verzoegerung"'), 'Seite zeigt, was je PC gilt');
    check(str_contains((string)file_get_contents($env->dir . '/audit.log'), 'karten-pc-einstellung'), 'Änderung steht im Protokoll');
    // zurück auf „wie oben“ räumt den Eintrag weg
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $zweiter['id'], 'sperren' => '', 'verzoegerung' => '']);
    check($auf($zweiter) === [false, 20] && $env->db->setting('karte.platz.' . $zweiter['id']) === null, 'Wie oben: kein eigener Eintrag mehr');
    // ungültige Eingaben
    foreach ([['sperren' => 'vielleicht', 'verzoegerung' => ''], ['sperren' => '', 'verzoegerung' => '1801'], ['sperren' => '', 'verzoegerung' => '-1'], ['sperren' => '', 'verzoegerung' => '1e2']] as $falsch) {
        $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id']] + $falsch);
        check($admin->last->status === 422, 'Abgelehnt: ' . json_encode($falsch));
    }
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => 'ffffffffffffffff', 'sperren' => 'ja', 'verzoegerung' => '']);
    check($admin->last->status >= 400 && $admin->last->status < 500, 'Unbekannter PC: ' . $admin->last->status);
    foreach (['1801', 'abc'] as $falsch) {
        $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'verzoegerung' => $falsch, 'passwort' => 'nie']);
        check($admin->last->status === 422, 'Allgemeine Verzögerung abgelehnt: ' . $falsch);
    }
}

/** Fenster des Sichtschutzes am PC: Anfrage ohne Zugang des Agents. @return array{0:int,1:array} */
function k_schutz(Browser $b, array $json, string $pfad = '/agent/sichtschutz'): array {
    $h = ['host' => 'praxisherz.example.org', 'accept' => 'application/json'];
    $r = ($b->web)()->handle(new Request('POST', $pfad, [], [], [], $h, '192.0.2.50', (string)json_encode($json)));
    return [$r->status, (array)json_decode($r->body, true)];
}

function test_sichtschutz(): void {
    [$env, $st, $admin, $platz, $karte] = k_fertig();
    $pw = 'Wiesen-Blume-Fahrrad-7';
    // Vorgabe: kein Sichtschutz
    $a = k_auflegen($admin, $platz['token'], $karte);
    check(!isset($a['schutz']), 'Ohne Einstellung kein Sichtschutz');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'sperren' => '1', 'verzoegerung' => '300', 'schutz' => '1', 'aussehen' => 'a', 'passwort' => 'nie']);
    check($admin->last->status === 303, 'Sichtschutz einschalten: ' . $admin->last->status);
    $a = k_auflegen($admin, $platz['token'], $karte);
    check(($a['schutz']['aussehen'] ?? '') === 'a' && preg_match('/^[0-9a-f]{32}$/', (string)($a['schutz']['marke'] ?? '')) === 1 && $a['sperren'] === true && $a['sperren_nach'] === 300 && array_key_exists('praxis', $a['schutz']),
        'Karte anerkannt: Sichtschutz mit Marke, Sperren nach 5 Minuten: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
    $marke = $a['schutz']['marke'];
    $roh = (string)file_get_contents($env->dir . '/core.sqlite') . (string)@file_get_contents($env->dir . '/core.sqlite-wal');
    check(!str_contains($roh, $marke), 'Marke steht nicht im Klartext in der Datenbank');
    // je PC anderes Aussehen
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '', 'schutz' => '', 'aussehen' => 'c']);
    $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
    check(str_contains($seite, 'Sichtschutz Farbe · sperrt nach 300 s') && str_contains($seite, 'name="schutz_' . $platz['id'] . '"') && str_contains($seite, 'name="aussehen_' . $platz['id'] . '"'), 'Seite zeigt Sichtschutz je PC');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    $a = k_auflegen($admin, $platz['token'], $karte);
    check($a['schutz']['aussehen'] === 'c' && $a['schutz']['marke'] !== $marke, 'Aussehen je PC, neue Marke je Karte');
    check(k_schutz($admin, ['marke' => $marke, 'login' => 'carla', 'passwort' => $pw])[0] === 403, 'Alte Marke gilt nicht mehr');
    $marke = $a['schutz']['marke'];
    // Schaltflächen „Abmelden“ und „Herunterfahren“: nur je PC, Vorgabe aus
    check(($a['schutz']['knoepfe'] ?? null) === false, 'Schaltflächen auf dem Sichtschutz sind in der Vorgabe aus');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '', 'schutz' => '', 'aussehen' => 'c', 'knoepfe' => '1']);
    $a = k_auflegen($admin, $platz['token'], $karte);
    check(($a['schutz']['knoepfe'] ?? null) === true, 'Schaltflächen je PC eingeschaltet');
    $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
    check(str_contains($seite, 'Sichtschutz Farbe + Knöpfe') && preg_match('/name="knoepfe_' . $platz['id'] . '" value="1"[^>]* checked/', $seite) === 1, 'Seite zeigt die Schaltflächen als eingeschaltet');
    $marke = $a['schutz']['marke'];
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);

    // Zweiter Weg: Anmeldename und Passwort
    $ab = static fn() => k_agent($admin, '/agent/abholen', ['version' => '2.7.0', 'stand' => ''], $platz['token']);
    check(!isset($ab()['sichtschutz_offen']), 'Noch nicht aufgehoben');
    check(k_schutz($admin, ['marke' => str_repeat('0', 32), 'login' => 'carla', 'passwort' => $pw])[0] === 403, 'Erfundene Marke');
    check(k_schutz($admin, ['marke' => '../x', 'login' => 'carla', 'passwort' => $pw])[0] === 403, 'Unsinnige Marke');
    [$status, $d] = k_schutz($admin, ['marke' => $marke, 'login' => 'carla', 'passwort' => 'falsch']);
    check($status === 401 && str_contains((string)($d['error'] ?? ''), 'falsch') && !isset($ab()['sichtschutz_offen']), 'Falsches Passwort hebt nichts auf');
    check(k_schutz($admin, ['marke' => $marke, 'login' => 'niemand', 'passwort' => $pw])[0] === 401, 'Unbekanntes Konto');
    [$status, $d] = k_schutz($admin, ['marke' => $marke, 'login' => 'carla', 'passwort' => $pw]);
    check($status === 200 && $d === ['ok' => true], 'Richtiges Passwort: ' . $status);
    check(($ab()['sichtschutz_offen'] ?? false) === true && ($ab()['sichtschutz_offen'] ?? false) === true, 'Agent erfährt es bei jeder Abfrage, bis die nächste Karte kommt');
    $audit = (string)file_get_contents($env->dir . '/audit.log');
    $tag = (string)file_get_contents($env->dir . '/karten-protokoll/' . date('Y-m-d') . '.log');
    check(str_contains($tag, 'sichtschutz-auf') && !str_contains($tag, $pw) && !str_contains($audit, 'sichtschutz-auf') && str_contains($audit, 'sichtschutz-fehlgeschlagen') && !str_contains($audit, $pw), 'Protokoll ohne Passwort');
    // Nächste Karte: neuer Stand
    k_auflegen($admin, $platz['token'], $karte);
    check(!isset($ab()['sichtschutz_offen']), 'Nach der nächsten Karte wieder zu');
    // Viele Fehlversuche: gebremst wie die Anmeldung
    $letzter = 0;
    $marke2 = k_auflegen($admin, $platz['token'], $karte)['schutz']['marke'];
    for ($i = 0; $i < 6; $i++) $letzter = k_schutz($admin, ['marke' => $marke2, 'login' => 'carla', 'passwort' => 'falsch-' . $i])[0];
    check($letzter === 429, 'Nach fünf Fehlversuchen gesperrt: ' . $letzter);
    // Kartenanmeldung aus: kein zweiter Weg
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'passwort' => 'nie']);
    check(k_schutz($admin, ['marke' => $marke2, 'login' => 'carla', 'passwort' => $pw])[0] === 403, 'Ausgeschaltet');
    // Ungültige Auswahl
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '', 'schutz' => 'x', 'aussehen' => '']);
    check($admin->last->status === 422, 'Unbekannte Auswahl beim Sichtschutz');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'aussehen' => 'z', 'passwort' => 'nie']);
    check($admin->last->status === 422, 'Unbekanntes Aussehen');
}

/** Module erfahren, wessen geprüfte Karte auf dem Leser am PC des Browsers liegt (Kopf X-Praxisherz-Karte, z. B. zum Stempeln). */
function test_karte_fuer_module(): void {
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('nie');
    $kopf = static function (Browser $b): ?array {
        $r = $b->get('/_auth/kasse');
        check($r->status === 204, 'Modulprüfung: ' . $r->status);
        $h = (string)$r->header('X-Praxisherz-Karte');
        return $h === '' ? null : json_decode(rawurldecode($h), true);
    };
    check($kopf($admin) === null, 'Browser ohne Verbindung zum Leser: keine Karte');
    // Ein angemeldeter Browser am PC mit dem Leser (z. B. das Stempel-Terminal): erst ohne, dann mit Karte
    $terminal = clone $admin;
    $terminal->weitere[Karten::COOKIE] = $pc->weitere[Karten::COOKIE];
    check($kopf($terminal) === null, 'Leser verbunden, aber keine Karte');
    $a = k_auflegen($admin, $platz['token'], $karte);
    check($a['ok'] === true, 'Karte geprüft');
    $k = $kopf($terminal);
    check(is_array($k) && $k['login'] === 'carla' && $k['platz'] === $platz['id'] && is_int($k['seit']) && $k['seit'] > 0 && count($k) === 3, 'Kopf nennt Person, Zeitpunkt und Arbeitsplatz: ' . json_encode($k));
    check($kopf($admin) === null, 'andere Browser erfahren nichts');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    check($kopf($terminal) === null, 'Karte abgenommen: Kopf leer');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'passwort' => 'nie']);
    check($kopf($terminal) === null, 'Kartenanmeldung aus: Kopf leer');
}

/** Stempeln am Sichtschutz: „Ausstempeln“ und „Pause beginnen“ merkt die Basis für die zuletzt anerkannte Karte vor; nur das Modul Personal erfährt es. */
function test_stempeln_am_sichtschutz(): void {
    [$env, $st, $admin, $platz, $karte] = k_fertig('nie');
    Karten::$stempelModul = 'kasse';   // die Testumgebung kennt nur „kasse“ und „beispiel“
    $kopf = static function (Browser $b, string $modul = 'kasse'): ?array {
        $h = (string)$b->get('/_auth/' . $modul)->header('X-Praxisherz-Karte');
        return $h === '' ? null : json_decode(rawurldecode($h), true);
    };
    $stempel = static fn(string $marke, string $art) => k_schutz($admin, ['marke' => $marke, 'art' => $art], '/agent/stempel');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'schutz' => '1', 'aussehen' => 'a', 'passwort' => 'nie']);
    $a = k_auflegen($admin, $platz['token'], $karte);
    check(($a['schutz']['stempel'] ?? null) === false, 'Vorgabe: kein Stempeln am Sichtschutz');
    check($stempel($a['schutz']['marke'], 'geht')[0] === 403, 'Ausgeschaltet: Wunsch abgelehnt');
    $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'schutz' => '1', 'aussehen' => 'a', 'stempel' => '1', 'passwort' => 'nie']);
    check(str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'name="stempel" value="1" checked'), 'Einstellung steht auf der Seite');
    $a = k_auflegen($admin, $platz['token'], $karte);
    check(($a['schutz']['stempel'] ?? null) === true, 'Eingeschaltet: Agent erfährt es');
    $marke = $a['schutz']['marke'];
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    check($stempel(str_repeat('0', 32), 'geht')[0] === 403, 'Erfundene Marke');
    check($stempel($marke, 'kommt')[0] === 422, 'Nur Ausstempeln und Pause');
    [$status, $d] = $stempel($marke, 'pause');
    check($status === 200 && ($d['ok'] ?? false) === true && preg_match('/^\d\d:\d\d$/', (string)($d['zeit'] ?? '')) === 1, 'Pause gemerkt: ' . $status);
    check($stempel($marke, 'pause')[0] === 409, 'Pause nicht doppelt');
    check($stempel($marke, 'geht')[0] === 200, 'Nach der Pause noch ausstempeln');
    [$status, $d] = $stempel($marke, 'geht');
    check($status === 409 && str_contains((string)($d['error'] ?? ''), 'schon'), 'Ausstempeln nicht doppelt');
    check($stempel($marke, 'pause')[0] === 409, 'Nach dem Ausstempeln keine Pause mehr');
    $k = $kopf($admin);
    check(is_array($k) && !isset($k['login']) && count($k['wuensche'] ?? []) === 2 && $k['wuensche'][0]['login'] === 'carla' && $k['wuensche'][0]['art'] === 'pause' && $k['wuensche'][1]['art'] === 'geht'
        && is_int($k['wuensche'][0]['zeit']) && preg_match('/^[0-9a-f]{16}$/', $k['wuensche'][0]['id']) === 1, 'Modul Personal bekommt die Wünsche: ' . json_encode($k));
    check($kopf($admin, 'beispiel') === null, 'Andere Module erfahren nichts');
    $m = new PraxisherzModul('kasse', ['PRAXISHERZ_KARTE' => (string)$admin->get('/_auth/kasse')->header('X-Praxisherz-Karte')]);
    check(count($m->kartenStempel()) === 2 && $m->karte() === null, 'Helfer für Module liest die Wünsche, ohne Karte keine Karte');
    $tag = $env->dir . '/karten-protokoll/' . date('Y-m-d') . '.log';
    check(str_contains((string)file_get_contents($tag), 'karte-stempel') && !str_contains((string)file_get_contents($env->dir . '/audit.log'), 'karte-stempel'), 'Steht im Kartenprotokoll');
    // Das Stempeln braucht das Kartenprotokoll nicht: Ohne die Datei bekommt Personal weiter dieselben Wünsche
    unlink($tag);
    check($kopf($admin) === $k, 'Stempel ohne Kartenprotokoll');
    // Nächste Karte: neue Marke, neue Wünsche möglich; mit Passwort aufgehoben: keine Wünsche mehr
    $a = k_auflegen($admin, $platz['token'], $karte);
    check($stempel($marke, 'geht')[0] === 403, 'Alte Marke gilt nicht mehr');
    check(k_schutz($admin, ['marke' => $a['schutz']['marke'], 'login' => 'carla', 'passwort' => 'Wiesen-Blume-Fahrrad-7'])[0] === 200, 'Mit Passwort aufgehoben');
    check($stempel($a['schutz']['marke'], 'geht')[0] === 403, 'Aufgehobener Sichtschutz nimmt keine Wünsche an');
    // Nach einigen Tagen fallen die Wünsche weg
    $env->db->store('karte.stempelwuensche', (string)json_encode([['id' => str_repeat('a', 16), 'login' => 'carla', 'art' => 'geht', 'zeit' => time() - 8 * 86400]]));
    check($kopf($admin) === null, 'Alte Wünsche werden nicht mehr geliefert');
    Karten::$stempelModul = 'personal';
}

/** Protokoll der Karten: sieben Tage in eigenen Dateien, die Einträge des Änderungsprotokolls bleiben. */
function test_kartenprotokoll(): void {
    [$env, $st, $admin, $platz, $karte] = k_fertig('nie');
    $o = $env->dir . '/karten-protokoll';
    foreach (glob("$o/*") ?: [] as $f) unlink($f);
    if (!is_dir($o)) mkdir($o, 0700);
    $tag = static fn(int $n): string => date('Y-m-d', (int)strtotime("today -$n days"));
    foreach ([1, 6, 7, 30] as $n) file_put_contents("$o/{$tag($n)}.log", "{$tag($n)} 08:00:00 192.0.2.50 agent karte-aufgelegt tag$n an LABOR\n");
    file_put_contents("$o/notiz.txt", 'fremd');
    $env->audit->write('admin', 'karte-entfernt', 'carla');
    // Die Seite zeigt nie etwas Älteres, auch wenn noch nicht aufgeräumt ist
    check(str_contains($admin->get('/verwaltung/protokoll')->body, 'tag6 an LABOR') && !str_contains($admin->last->body, 'tag7') && !str_contains($admin->last->body, 'tag30'), 'sieben Tage');
    k_auflegen($admin, $platz['token'], $karte);
    check(is_file("$o/{$tag(0)}.log") && is_file("$o/{$tag(1)}.log") && is_file("$o/{$tag(6)}.log") && !is_file("$o/{$tag(7)}.log") && !is_file("$o/{$tag(30)}.log") && is_file("$o/notiz.txt"), 'erste Zeile des Tages räumt auf');
    check((fileperms("$o/{$tag(0)}.log") & 0777) === 0600, 'nur für die Basis lesbar');
    $z = $env->audit->karten();
    check(str_contains($z[0], 'karte-aufgelegt') && str_contains((string)end($z), 'tag6') && count($env->audit->karten(1)) === 1, 'neueste zuerst');
    $s = $admin->get('/verwaltung/sicherheit?bereich=protokoll')->body;
    check(str_contains($s, 'Mitarbeiterkarten, letzte 7 Tage') && str_contains($s, 'karte-aufgelegt') && str_contains($s, 'karte-entfernt carla'), 'beides unter Sicherheit → Protokoll');
    check(str_contains((string)file_get_contents($env->dir . '/audit.log'), 'karte-entfernt carla'), 'Änderungen bleiben im Änderungsprotokoll');
    // Legt niemand mehr eine Karte auf, räumt der Lauf am Morgen auf
    file_put_contents("$o/{$tag(8)}.log", "alt\n");
    file_put_contents($env->dir . '/core.json', json_encode(['hostnames' => ['praxisherz.example.org'], 'data_dir' => $env->dir, 'secret_key' => $env->dir . '/secret.key', 'modules' => $env->dir . '/modules.json', 'practice' => 'Praxis Beispiel']));
    exec('PRAXISHERZ_CORE_CONFIG=' . escapeshellarg($env->dir . '/core.json') . ' php ' . escapeshellarg(dirname(__DIR__, 2) . '/core/bin/praxisherz-aushang') . ' 2>&1', $aus, $code);
    check($code === 0 && !is_file("$o/{$tag(8)}.log") && is_file("$o/{$tag(6)}.log"), 'Lauf am Morgen: ' . implode(' ', $aus));
}

/** Laufende Prüfung im Arbeitsspeicher (sonst Datenbank), „zuletzt benutzt“ einmal je Tag und PC. */
function test_pruefung_ohne_datenbank(): void {
    [$env, $st, $admin, $platz, $karte] = k_fertig('nie');
    $db = $env->db;
    $f = $env->dir . '/fluechtig/kartenvorgang-' . $platz['id'];
    $anfang = fn(): array => k_agent($admin, '/agent/karte', ['ereignis' => 'aufgelegt', 'atr' => bin2hex($karte->atr)], $platz['token']);
    $weiter = fn(array $a): array => k_agent($admin, '/agent/karte', ['ereignis' => 'antwort', 'vorgang' => $a['vorgang'],
        'antworten' => array_map(fn(string $h): string => bin2hex($karte->senden((string)hex2bin($h))), $a['apdus'])], $platz['token']);
    $zeilen = fn(): int => (int)$db->one('SELECT COUNT(*) n FROM karten_vorgaenge')['n'];
    $a = $anfang();
    check(is_file($f) && $zeilen() === 0 && !str_contains((string)file_get_contents($f), 'schritt'), 'verschlüsselt im Arbeitsspeicher');
    $a = $weiter($a);
    check($zeilen() === 0 && $weiter($a)['ok'] === true && !is_file($f), 'geprüft, nichts bleibt liegen');
    // Neu gestartet oder zu lange gewartet: neu auflegen
    $a = $anfang();
    unlink($f);
    check(str_contains($weiter($a)['meldung'], 'neu auflegen'), 'nach einem Neustart');
    $a = $anfang();
    file_put_contents($f, preg_replace('/^([0-9a-f]+):\d+:/', '$1:' . (time() - 60) . ':', (string)file_get_contents($f)));
    check(str_contains($weiter($a)['meldung'], 'neu auflegen'), 'abgelaufen');
    // „Zuletzt benutzt“: am selben Tag am selben PC nicht noch einmal geschrieben, an einem neuen Tag schon
    $heute = (int)strtotime('today');
    $db->query('UPDATE karten SET zuletzt=?', [$heute]);
    k_auflegen($admin, $platz['token'], $karte);
    check((int)$db->one('SELECT zuletzt FROM karten')['zuletzt'] === $heute, 'einmal je Tag');
    $db->query('UPDATE karten SET zuletzt=?', [$heute - 1]);
    k_auflegen($admin, $platz['token'], $karte);
    check((int)$db->one('SELECT zuletzt FROM karten')['zuletzt'] >= $heute, 'neuer Tag');
    $db->query('UPDATE karten SET zuletzt=?, zuletzt_platz=?', [$heute, 'anderswo']);
    k_auflegen($admin, $platz['token'], $karte);
    check($db->one('SELECT zuletzt_platz FROM karten')['zuletzt_platz'] === $platz['id'], 'anderer PC');
    // Kein Arbeitsspeicher: Rückfall auf die Datenbank, Karte gilt trotzdem
    exec('rm -r ' . escapeshellarg($env->dir . '/fluechtig'));
    file_put_contents($env->dir . '/fluechtig', '');
    $a = $anfang();
    check($zeilen() === 1, 'Datenbank als Rückfall');
    check($weiter($weiter($a))['ok'] === true && $zeilen() === 0, 'geprüft und aufgeräumt');
}

function test_t2med_anmeldung(): void {
    // Anmeldung in T2med mit der Karte: Vorgabe aus, nur mit Passwort-Anmeldung am selben Tag, nur an eingeschalteten PCs, nie im Protokoll.
    [$env, $st, $admin, $platz, $karte, $pc, $uid] = k_fertig('nie');
    $pw = 'Wiesen-Blume-Fahrrad-7';
    $auf = static function () use ($admin, $platz, $karte): array {
        $a = k_auflegen($admin, $platz['token'], $karte);
        k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
        return $a;
    };
    check(!isset($auf()['t2med']), 'Vorgabe aus');
    check(!str_contains($admin->get('/konto')->body, 'id="k-t2med"'), 'Ohne Erlaubnis kein Bereich im Konto');
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => '']);
    check($admin->last->status === 422, 'Erlauben nur mit Fenstertitel');
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => "Anmeldung\nT2med"]);
    check($admin->last->status === 422, 'Kein Zeilenumbruch im Titel');
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => 'T2med Anmeldung', 'programm' => 'evil;rm']);
    check($admin->last->status === 422, 'Programmname geprüft');
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => 'T2med Anmeldung', 'programm' => 'javaw.exe', 'wechseln' => '1']);
    check($admin->last->status === 303, 'Erlaubt');

    // Carla hinterlegt ihre Daten selbst (Browser ohne Karte)
    $carla = new Browser($env, '192.0.2.60'); k_web($env, $st, $carla);
    $carla->post('/anmelden', ['login' => 'carla', 'password' => $pw]);
    check(str_contains($carla->get('/konto')->body, 'id="k-t2med"'), 'Bereich im Konto');
    $carla->post('/konto/t2med', ['aktion' => 'speichern', 'benutzer' => 'cbeispiel', 't2passwort' => 'T2-Geheim-42', 'eigenes' => 'falsch']);
    check($carla->last->status === 422 && str_contains($carla->last->body, 'Praxisherz-Passwort ist falsch'), 'Nur mit dem eigenen Passwort');
    $carla->post('/konto/t2med', ['aktion' => 'speichern', 'benutzer' => 'cbeispiel', 't2passwort' => "zwei\nZeilen", 'eigenes' => $pw]);
    check($carla->last->status === 422, 'Steuerzeichen abgelehnt');
    $carla->post('/konto/t2med', ['aktion' => 'speichern', 'benutzer' => 'cbeispiel', 't2passwort' => 'T2-Geheim-42', 'eigenes' => $pw]);
    check($carla->last->status === 200 && str_contains($carla->last->body, 'hinterlegt'), 'Hinterlegt');
    $roh = (string)$env->db->setting('t2med.anm.' . $uid) . (string)$env->db->setting('t2med.heute.' . $uid);
    check(!str_contains($roh, 'T2-Geheim-42') && !str_contains($roh, 'cbeispiel'), 'Nur verschlüsselt gespeichert');
    check(!str_contains($carla->get('/konto')->body, 'T2-Geheim-42') && !str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'cbeispiel'), 'Nirgends angezeigt');

    // PC noch nicht eingeschaltet: nichts
    check(!isset($auf()['t2med']), 'PC nicht eingeschaltet');
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '', 't2med' => '1']);
    $a = $auf();
    check(($a['t2med']['benutzer'] ?? '') === 'cbeispiel' && $a['t2med']['passwort'] === 'T2-Geheim-42' && $a['t2med']['titel'] === 'T2med Anmeldung'
        && $a['t2med']['programm'] === 'javaw.exe' && $a['t2med']['wechseln'] === true && $a['t2med']['vorn'] === false && $a['t2med']['bis'] > time(), 'Freigegeben: ' . json_encode(array_keys($a['t2med'] ?? [])));
    // Nach vorn holen je PC (Vorgabe aus)
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regel', 'platz' => $platz['id'], 'sperren' => '', 'verzoegerung' => '', 't2med' => '1', 't2med_vorn' => '1']);
    $a = $auf();
    check(($a['t2med']['vorn'] ?? null) === true, 'Nach vorn holen eingeschaltet');
    $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
    check(str_contains($seite, 'name="t2med_vorn_' . $platz['id'] . '" value="1" form="pc-regeln" checked'), 'Haken auf der Seite');
    // Ein Formular und ein Speichern-Knopf für alle PCs (kein Knopf je Zeile)
    check(substr_count($seite, 'id="pc-regeln"') === 1 && substr_count($seite, 'Alle PCs speichern') === 1 && !str_contains($seite, 'class="small secondary" form="pr-'), 'Ein Speichern für alle PCs');
    // Alles auf einmal speichern: nur Zeilen mit Kennzeichen werden geändert, fehlende Haken = aus
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regeln', 'pc_' . $platz['id'] => '1', 'sperren_' . $platz['id'] => 'nein', 'verzoegerung_' . $platz['id'] => '',
        'schutz_' . $platz['id'] => '', 'aussehen_' . $platz['id'] => '', 't2med_' . $platz['id'] => '1']);
    $a = $auf();
    check(isset($a['t2med']) && ($a['t2med']['vorn'] ?? null) === false && (json_decode((string)$env->db->setting('karte.platz.' . $platz['id']), true)['sperren'] ?? '') === 'nein', 'Sammelspeichern: Werte übernommen');
    check(str_contains($admin->get('/verwaltung/sicherheit?bereich=karte')->body, 'Gespeichert für 1 PC.'), 'Meldung nach Sammelspeichern');
    $admin->post('/verwaltung/karten', ['aktion' => 'platz-regeln', 'pc_' . $platz['id'] => '1', 'sperren_' . $platz['id'] => '', 'verzoegerung_' . $platz['id'] => '',
        'schutz_' . $platz['id'] => '', 'aussehen_' . $platz['id'] => '', 't2med_' . $platz['id'] => '1', 't2med_vorn_' . $platz['id'] => '1']);
    $log = (string)file_get_contents($env->dir . '/audit.log') . file_get_contents($env->dir . '/karten-protokoll/' . date('Y-m-d') . '.log');
    check(str_contains($log, 'T2med-Anmeldung freigegeben') && !str_contains($log, 'T2-Geheim-42') && !str_contains($log, 'cbeispiel'), 'Protokoll ohne Geheimnisse');

    // Nächster Tag: erst wieder nach Anmeldung mit Passwort
    Auth::$now = time() + 86400;
    check(!isset($auf()['t2med']), 'Am nächsten Tag gesperrt');
    $carla2 = new Browser($env, '192.0.2.61'); k_web($env, $st, $carla2);
    $carla2->post('/anmelden', ['login' => 'carla', 'password' => $pw]);
    check(($auf()['t2med']['passwort'] ?? '') === 'T2-Geheim-42', 'Nach Anmeldung mit Passwort wieder bereit');
    Auth::$now = null;
    [$admin] = admin_browser($env, 'bert'); k_web($env, $st, $admin);   // die alte Admin-Sitzung lief beim Tagessprung ab

    // Kopierte Datenbank ohne Passwort: Tageskopie weg, dauerhafter Teil nicht zu öffnen
    $t2 = new T2medKarte($env->db, $env->secrets);
    $env->db->query('DELETE FROM settings WHERE key=?', ['t2med.heute.' . $uid]);
    check($t2->hinterlegt($uid) && !$t2->entsperren($uid, 'falsch') && $t2->heute($uid) === null, 'Ohne Passwort nicht zu öffnen');

    // Passwort ändern: neu verschlüsselt, altes Passwort öffnet nicht mehr
    $carla = new Browser($env, '192.0.2.63'); k_web($env, $st, $carla);
    $carla->post('/anmelden', ['login' => 'carla', 'password' => $pw]);
    $carla->get('/konto');
    $carla->post('/konto/passwort', ['current' => $pw, 'password' => 'Berg-Fluss-Laterne-91', 'password2' => 'Berg-Fluss-Laterne-91']);
    check($carla->last->status === 200 && str_contains($carla->last->body, 'Passwort geändert'), 'Passwort geändert: ' . $carla->last->status);
    check(!$t2->entsperren($uid, $pw) && $t2->entsperren($uid, 'Berg-Fluss-Laterne-91'), 'Mit neuem Passwort umgeschlüsselt');

    // Allgemein aus: Tageskopien weg, nichts mehr frei
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 'titel' => 'T2med Anmeldung']);
    check($admin->last->status === 303 && !$t2->an(), 'Ausgeschaltet');
    check(!isset($auf()['t2med']) && $t2->heute($uid) === null && $t2->hinterlegt($uid), 'Ausgeschaltet: nichts frei, Hinterlegtes bleibt');

    // Admin setzt das Konto zurück: Daten weg
    $env->users->resetCredentials($uid);
    check(!$t2->hinterlegt($uid), 'Zurücksetzen löscht die T2med-Anmeldung');
    // Entfernen durch die Person selbst
    $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => 'T2med Anmeldung']);
    $t2->speichern($uid, 'cbeispiel', 'T2-Geheim-42', 'Berg-Fluss-Laterne-91');
    $env->users->setPassword($uid, 'Berg-Fluss-Laterne-91');
    $carla3 = new Browser($env, '192.0.2.62'); k_web($env, $st, $carla3);
    $carla3->post('/anmelden', ['login' => 'carla', 'password' => 'Berg-Fluss-Laterne-91']);
    $carla3->get('/konto');
    $carla3->post('/konto/t2med', ['aktion' => 'loeschen']);
    check(!$t2->hinterlegt($uid) && $t2->heute($uid) === null, 'Selbst entfernt');
    // Solange der Agent nicht tippen darf, gibt der Server nichts heraus
    $t2->speichern($uid, 'cbeispiel', 'T2-Geheim-42', 'Berg-Fluss-Laterne-91');
    T2medKarte::$agentBereit = false;
    check(!isset($auf()['t2med']), 'Ohne Freigabe des Agents: nichts heraus');
    T2medKarte::$agentBereit = true;
    check($t2->titel() === 'T2med Anmeldung', 'Titel wie eingestellt');
    $env->db->query('DELETE FROM settings WHERE key=?', ['karte.t2med.titel']);
    check($t2->titel() === 'T2med', 'Vorgabe des Titels: T2med');
}

function test_sitzung_ohne_karte_folgt_dem_leser(): void {
    // Mit Passwort angemeldet, bevor eine Karte lag (Wunsch des Nutzers 17.12.2026: beim Kartenwechsel wurde nicht immer umgemeldet)
    [$env, $st, $admin, $platz, $karte, $pc] = k_fertig('nie');
    $pc->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($pc->last->status === 303 && $pc->cookie !== null, 'Mit Passwort angemeldet');
    check(str_contains($pc->get('/konto')->body, 'data-karte="1"'), 'Browser am Leser fragt regelmäßig nach');
    check($pc->get('/sitzung/stand')->status === 200, 'Ohne Karte bleibt die Passwort-Sitzung');
    // Eigene Karte aufgelegt: Sitzung wird nachträglich gebunden und endet beim Abnehmen
    k_auflegen($admin, $platz['token'], $karte);
    check($pc->get('/sitzung/stand')->status === 200, 'Eigene Karte: Sitzung bleibt');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    check($pc->get('/sitzung/stand')->status === 401, 'Nachträglich gebunden: Abnehmen beendet die Sitzung');

    // Karte einer anderen Person nach der Anmeldung: Sitzung endet, die Anmeldeseite meldet die neue Person an
    [$dora] = $env->user('dora');
    $admin->post('/verwaltung/karten', ['aktion' => 'anlernen', 'person' => (string)$dora, 'platz' => $platz['id'], 'name' => 'Karte 2']);
    $karte2 = new Testkarte("\x04\x99\x88\x77\x66\x55\x44");
    check(k_auflegen($admin, $platz['token'], $karte2)['ok'] === true, 'Zweite Karte angelernt');
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    $pc->cookie = null;
    $pc->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($pc->cookie !== null && $pc->get('/sitzung/stand')->status === 200, 'Wieder mit Passwort angemeldet');
    k_auflegen($admin, $platz['token'], $karte2);
    check($pc->get('/sitzung/stand')->status === 401, 'Andere Karte aufgelegt: Sitzung beendet');
    check((k_frage($pc)['ok'] ?? false) === true && str_contains($pc->get('/konto')->body, 'Dora'), 'Neue Person per Karte angemeldet');

    // Lag die fremde Karte schon vor der Anmeldung mit Passwort, bleibt diese Anmeldung (bewusst gewählt)
    $pc->cookie = null;
    Auth::$now = time() + 10;
    $pc->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($pc->cookie !== null && $pc->get('/sitzung/stand')->status === 200 && str_contains($pc->get('/konto')->body, 'Carla'), 'Ältere fremde Karte beendet die Anmeldung nicht');
    Auth::$now = null;

    // Konto ohne eigene Karte (z. B. Stempel-Terminal): aufgelegte Karten beenden die Anmeldung nicht
    $env->user('terminal');
    $pc->cookie = null;
    $pc->post('/anmelden', ['login' => 'terminal', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    k_agent($admin, '/agent/karte', ['ereignis' => 'entfernt'], $platz['token']);
    k_auflegen($admin, $platz['token'], $karte2);
    check($pc->get('/sitzung/stand')->status === 200, 'Terminal ohne eigene Karte bleibt angemeldet');

    // Browser ohne Verbindung zum Leser: wie bisher keine Nachfrage
    $fremd = new Browser($env, '192.0.2.51'); k_web($env, $st, $fremd);
    $fremd->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check(!str_contains($fremd->get('/konto')->body, 'data-karte="1"'), 'Fremder Browser fragt nicht nach');
}

/** Modul Personal ist installiert (Beispielmodul unter anderem Namen). */
function k_personal(Env $env): void {
    $alle = array_values($env->modules->all());
    $p = $alle[0]; $p['module']['id'] = 'personal'; $p['module']['name'] = 'Personal'; $p['web']['path'] = '/personal';
    $env->modules = Praxisherz\Core\Modules::fromArray([...$alle, $p]);
}

/** Person mit Passwort anmelden: eigener Browser ohne Karte. */
function k_passwort(Env $env, Starter $st, string $ip): Browser {
    $b = new Browser($env, $ip); k_web($env, $st, $b);
    $b->post('/anmelden', ['login' => 'carla', 'password' => 'Wiesen-Blume-Fahrrad-7']);
    check($b->get('/konto')->status === 200, 'Mit Passwort angemeldet');
    return $b;
}

function test_sperre_nach_feierabend(): void {
    [$env, $st, $admin, $platz, $karte, $pc, $uid] = k_fertig('taeglich');
    $ordner = $env->dir . '/personal'; mkdir($ordner, 0700);
    Kartensperre::$ordner = Kalenderebenen::$ordner = $ordner; k_personal($env);
    $env->db->store('karte.feierabend', '1');
    $s = new Kartensperre($env->db);
    $k = new Karten($env->db, $env->secrets);
    $tag = '2027-03-10';                                                // Mittwoch, ohne Zeitumstellung
    $um = static function (string $zeit) use ($tag): void { Auth::$now = (int)strtotime(str_contains($zeit, '-') ? $zeit : "$tag $zeit"); };
    $pw = static fn(): bool => $env->db->setting('karte.pw.' . $uid) !== null;
    $sitzungen = static fn(): int => (int)$env->db->one("SELECT COUNT(*) AS n FROM sessions WHERE user_id=? AND stage='full'", [$uid])['n'];
    $stempel = static function (array $p) use ($ordner): void { file_put_contents("$ordner/ausgestempelt.json.neu", json_encode(['format' => 1, 'personen' => $p])); rename("$ordner/ausgestempelt.json.neu", "$ordner/ausgestempelt.json"); };
    $dienste = static fn(array $d) => file_put_contents("$ordner/kalender.json", json_encode(['format' => 1, 'dienste' => $d]));
    $dienst = static fn(int $von, int $bis, string $login = 'carla'): array => ['name' => 'Carla', 'login' => $login, 'art' => 'mfa', 'tag' => $tag, 'von' => $von, 'bis' => $bis];
    $env->db->store('session_idle_minutes', '1440'); $env->db->store('session_max_hours', '48');
    try {
        $dienste([$dienst(480, 1020)]);
        // Ausgestempelt: Karte sofort gesperrt, die offene Seite erst nach zehn Minuten Ruhe
        $um('08:00'); $c = k_passwort($env, $st, '192.0.2.61');
        $env->db->store('t2med.heute.' . $uid, 'x');
        check($pw() && $k->ohnePasswort($uid, false), 'Freigabe des Tages');
        $um('12:00'); $c->get('/konto');
        $stempel([['login' => 'carla', 'geht' => Auth::$now, 'da' => false], ['login' => '../x', 'geht' => 5, 'da' => false], 'Unsinn', ['login' => 'bert', 'geht' => 'jetzt']]);
        check($s->durchgang() === ['carla'] && !$pw() && $env->db->setting('t2med.heute.' . $uid) === null && !$k->ohnePasswort($uid, false), 'Ausgestempelt: Karte und T2med gesperrt');
        check($sitzungen() === 1, 'Offene Seite bleibt zunächst');
        $um('12:09'); check($s->durchgang() === [] && $sitzungen() === 1, 'Neun Minuten: noch nicht');
        $um('12:11'); check($s->durchgang() === ['carla'] && $sitzungen() === 0, 'Nach zehn Minuten Ruhe abgemeldet');
        check($c->get('/konto')->status === 303, 'Seite verlangt die Anmeldung');
        // Zurück aus der Mittagspause: neues Passwort gilt, das alte Ausstempeln sperrt nicht noch einmal
        $um('13:00'); $c = k_passwort($env, $st, '192.0.2.61');
        check($pw() && $s->durchgang() === [] && $k->ohnePasswort($uid, false), 'Neue Anmeldung zählt');
        // Eingestempelt ohne neues Passwort: Karte bleibt gesperrt, die Sitzung bleibt
        $um('13:30'); $stempel([['login' => 'carla', 'geht' => Auth::$now - 60, 'da' => true]]);
        check($s->durchgang() === ['carla'] && !$pw() && $sitzungen() === 1, 'Wieder da: nur die Karte');

        // Dienst im Plan: zwei Stunden nach dem letzten Ende, auch bei geteiltem Dienst; Dienste anderer zählen nicht
        unlink("$ordner/ausgestempelt.json");
        $env->db->query('DELETE FROM sessions WHERE user_id=?', [$uid]);
        $dienste([$dienst(480, 720), $dienst(840, 1020), $dienst(600, 1300, 'bert')]);
        $um('08:00'); $c = k_passwort($env, $st, '192.0.2.62');
        $um('18:59'); check($s->durchgang() === [] && $pw() && $sitzungen() === 1, 'Vor Ablauf, auch nach Stunden ohne Aktivität');
        Kartensperre::aktiv($env->db, $uid);
        $um('19:05'); check($s->durchgang() === [] && $pw(), 'Fällig, aber die Person arbeitet noch');
        $um('19:10'); check($s->durchgang() === ['carla'] && !$pw() && $sitzungen() === 0, 'Zwei Stunden nach Dienstende');
        // Danach neu angemeldet: zwei Stunden ohne Aktivität
        $um('20:00'); k_passwort($env, $st, '192.0.2.63');
        $um('21:58'); check($s->durchgang() === [] && $pw(), 'Nach Dienstschluss neu angemeldet: bleibt');
        $um('22:01'); check($s->durchgang() === ['carla'] && !$pw(), 'Dann nach zwei Stunden Ruhe');

        // Kein Dienst an dem Tag; ein gemerktes Gerät bleibt und hält die Karte nicht offen
        $dienste([$dienst(480, 720, 'bert')]);
        $um('2027-03-11 08:00'); k_passwort($env, $st, '192.0.2.64');
        $env->db->query("UPDATE sessions SET remember=1 WHERE user_id=?", [$uid]);
        k_passwort($env, $st, '192.0.2.65');
        $um('2027-03-11 09:59'); check($s->durchgang() === [] && $pw(), 'Unter zwei Stunden');
        $um('2027-03-11 10:01'); check($s->durchgang() === ['carla'] && !$pw() && $sitzungen() === 1, 'Zwei Stunden ohne Aktivität; „Angemeldet bleiben“ bleibt');
        // Dienst bis 24:00: Frist reicht in den nächsten Tag
        $env->db->query('DELETE FROM sessions WHERE user_id=?', [$uid]);
        $dienste([$dienst(1080, 1440)]);
        $um('18:00'); k_passwort($env, $st, '192.0.2.66');
        $um('2027-03-11 01:50'); check($s->durchgang() === [] && $pw(), 'Über Mitternacht noch in der Frist');
        $um('2027-03-11 02:01'); check($s->durchgang() === ['carla'] && !$pw(), 'Zwei Stunden nach Mitternacht');

        // Höchstens einmal je Minute, aber gleich nach dem Stempeln
        $um('2027-03-11 08:00'); k_passwort($env, $st, '192.0.2.67'); $s->durchgang();
        $um('2027-03-11 08:00:30');
        $n = $env->db->fluechtig->lesen('kartensperre');
        check($s->durchgang() === [] && $env->db->fluechtig->lesen('kartensperre') === $n, 'Innerhalb der Minute nicht gerechnet');
        $stempel([['login' => 'carla', 'geht' => Auth::$now, 'da' => false]]);
        check($s->durchgang() === ['carla'] && !$pw(), 'Neue Stempeldatei zählt sofort');
        // Datei nach dem Entfernen des Moduls: ohne Wirkung
        $um('2027-03-11 09:00'); k_passwort($env, $st, '192.0.2.68'); $stempel([['login' => 'carla', 'geht' => Auth::$now + 60, 'da' => false]]);
        $um('2027-03-11 09:02'); Qualifikationen::$modul = false; check($s->durchgang() === [] && $pw(), 'Modul Personal entfernt'); Qualifikationen::$modul = true;
        // Kaputte Datei
        file_put_contents("$ordner/ausgestempelt.json", '{"format":1,"personen":"x"'); $um('2027-03-11 09:05'); check($s->durchgang() === [] && $pw(), 'Kaputte Datei sperrt niemanden');
        // Ausgeschaltet
        $env->db->store('karte.feierabend', '0'); $um('2027-03-11 23:00'); check($s->durchgang() === [] && $pw(), 'Ausgeschaltet');
    } finally { Kartensperre::$ordner = Kalenderebenen::$ordner = null; Auth::$now = null; Qualifikationen::$modul = true; }
}

function test_sperre_ueber_die_seiten(): void {
    [$env, $st, $admin, $platz, $karte, $pc, $uid] = k_fertig('taeglich');
    $ordner = $env->dir . '/personal'; mkdir($ordner, 0700);
    Kartensperre::$ordner = $ordner; k_personal($env);
    try {
        $seite = $admin->get('/verwaltung/sicherheit?bereich=karte')->body;
        check(preg_match('/name="feierabend"[^>]*>/', $seite, $m) === 1 && !str_contains($m[0], 'checked'), 'Schalter steht auf der Seite (Formular ohne Haken gespeichert: aus)');
        $admin->post('/verwaltung/karten', ['aktion' => 'speichern', 'an' => '1', 'passwort' => 'taeglich', 'feierabend' => '1']);
        check($env->db->setting('karte.feierabend') === '1' && preg_match('/name="feierabend"[^>]*checked/', $admin->get('/verwaltung/sicherheit?bereich=karte')->body) === 1, 'Schalter an');
        $admin->post('/verwaltung/karten', ['aktion' => 't2med', 't2med' => '1', 'titel' => 'T2med Anmeldung']);
        k_passwort($env, $st, '192.0.2.70');
        $env->db->store('t2med.heute.' . $uid, 'x');
        k_auflegen($admin, $platz['token'], $karte);
        $abholen = static fn(): array => k_agent($admin, '/agent/abholen', ['version' => '2.40.0', 'stand' => '', 'karte' => true], $platz['token']);
        check(!isset($abholen()['t2med_weg']), 'Freigabe gilt');
        // Karte liegt, die Person stempelt am Terminal aus: Beim nächsten Lebenszeichen ist alles gesperrt
        file_put_contents("$ordner/ausgestempelt.json", json_encode(['format' => 1, 'personen' => [['login' => 'carla', 'geht' => time(), 'da' => false]]]));
        check(($abholen()['t2med_weg'] ?? null) === true && $env->db->setting('karte.pw.' . $uid) === null, 'Agent soll T2med vergessen');
        $log = (string)file_get_contents($env->dir . '/karten-protokoll/' . date('Y-m-d') . '.log');
        check(str_contains($log, 'karte-gesperrt') && !str_contains((string)file_get_contents($env->dir . '/audit.log'), 'karte-gesperrt'), 'Nur im Kartenprotokoll');
        check(str_contains($pc->get('/anmelden')->body, 'nach Feierabend') || str_contains((string)json_encode(k_frage($pc), JSON_UNESCAPED_UNICODE), 'nach Feierabend'), 'Anmeldung fragt nach dem Passwort');
    } finally { Kartensperre::$ordner = null; }
}

run_tests();
