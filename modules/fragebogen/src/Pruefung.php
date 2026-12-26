<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Echtheitsprüfung des Briefkastens: Der Praxisserver ruft die öffentlichen Seiten und Skripte des Briefkastens wie ein Patient ab
 * und vergleicht sie mit den Soll-Prüfsummen aus briefkasten-soll.json (erzeugt von scripts/briefkasten-soll.py). Hintergrund: Die
 * Verschlüsselung geschieht im Browser des Patienten mit Skripten, die der Webspace ausliefert; wer den Webspace übernimmt, könnte
 * dort manipulierte Skripte ausliefern. Das ist ein Frühwarnsystem, kein Beweis: Ein Angreifer könnte dem Praxisserver die echten
 * Dateien zeigen und Patienten andere (deshalb zufällige Zeitpunkte, wechselnde Browserkennung und zufällige Adressen).
 * Es werden nie Patientendaten übertragen; die Prüfung liest nur öffentliche Dateien.
 */
final class Pruefung {
    /** Nur diese Dateien darf eine Seite des Briefkastens laden. */
    public const SKRIPTE = ['formular.js', 'bewertung.js', 'tablet.js', 'daten.js', 'pq.js', 'abmelden.js'];
    public const STILE = ['formular.css', 'tablet.css', 'daten.css'];
    public const ABSTAND_MIN = 1200;   // Sekunden bis zur nächsten Prüfung (zufällig dazwischen)
    public const ABSTAND_MAX = 5400;
    private const SEITE_MAX = 262144;
    private const DATEI_MAX = 2097152;
    private const KENNUNGEN = [
        'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15',
    ];

    /** Nur für Tests: ersetzt den Abruf (Adresse → ['code' => int, 'kopf' => [klein => Wert], 'text' => string] oder null). */
    public static ?\Closure $holer = null;
    /** Nur für Tests. */
    public static ?string $sollDatei = null;

    /** @return array<string,array<string,string>> Version → Dateiname → SHA-256 */
    public static function soll(): array {
        $d = json_decode((string)@file_get_contents(self::$sollDatei ?? dirname(__DIR__) . '/briefkasten-soll.json'), true);
        return is_array($d) ? $d : [];
    }

    /** Letztes Ergebnis oder null. @return array{zeit:int,stufe:string,meldung:string,version:string,abweichend:list<string>}|null */
    public static function stand(): ?array {
        $s = json_decode(Speicher::wert('bk_pruefung'), true);
        return is_array($s) && isset($s['zeit'], $s['stufe']) ? $s + ['meldung' => '', 'version' => '', 'abweichend' => []] : null;
    }

    /** Ist ein veränderter Briefkasten festgestellt (und seither nichts Unauffälliges mehr)? */
    public static function veraendert(): bool {
        return Postfach::eingerichtet() && (self::stand()['stufe'] ?? '') === 'abweichung';
    }

    public static function faellig(?int $jetzt = null): bool {
        return Postfach::eingerichtet() && ($jetzt ?? time()) >= (int)Speicher::wert('bk_pruefung_naechste');
    }

    /** Prüft, wenn es Zeit ist (Aufruf jede Minute aus dem Abgleich-Dienst). Gibt das Ergebnis zurück oder null. */
    public static function lauf(?int $jetzt = null): ?array {
        if (!self::faellig($jetzt)) return null;
        return self::jetzt($jetzt);
    }

    /** Prüft sofort und merkt das Ergebnis. */
    public static function jetzt(?int $jetzt = null): array {
        $jetzt ??= time();
        try {
            $e = self::pruefen();
        } catch (\Throwable) {
            $e = ['stufe' => 'fehler', 'meldung' => 'Die Prüfung ist unerwartet fehlgeschlagen.', 'version' => '', 'abweichend' => []];
        }
        $e['zeit'] = $jetzt;
        Speicher::setzen('bk_pruefung', (string)json_encode($e, JSON_UNESCAPED_UNICODE));
        Speicher::setzen('bk_pruefung_naechste', (string)($jetzt + random_int(self::ABSTAND_MIN, self::ABSTAND_MAX)));
        if ($e['stufe'] === 'abweichung') echo 'Briefkasten: Abweichung bei ' . implode(', ', $e['abweichend']) . "\n";
        return $e;
    }

    /** @return array{stufe:string,meldung:string,version:string,abweichend:list<string>} stufe: ok | unbekannt | abweichung | fehler */
    public static function pruefen(): array {
        $basis = Postfach::adresse();
        $t = parse_url($basis);
        if (!is_array($t) || !isset($t['host'])) return self::ergebnis('fehler', 'Der Briefkasten ist nicht eingerichtet.');
        $ursprung = $t['scheme'] . '://' . $t['host'] . (isset($t['port']) ? ':' . $t['port'] : '');
        $pfad = rtrim((string)($t['path'] ?? ''), '/');
        $ordner = str_ends_with($pfad, '.php') ? rtrim(dirname($pfad), '/') : $pfad;
        $kennung = self::KENNUNGEN[random_int(0, count(self::KENNUNGEN) - 1)];
        $zufall = static fn(): string => rtrim(strtr(base64_encode(random_bytes(17)), '+/', '-_'), '=');
        $seiten = ['f' => $basis . '/f/' . substr($zufall(), 0, 22), 'b' => $basis . '/b', 't' => $basis . '/t/' . substr($zufall(), 0, 22)];
        $abweichend = [];
        $dateien = [];   // Pfad → Name
        $versionen = [];
        // „Stimmen Ihre Daten?“ (Tablet) gibt es erst in neueren Fassungen des Briefkastens: der letzte Abgleich sagt, ob sie da ist.
        if (Daten::moeglich()) $seiten['d'] = $basis . '/d/' . substr($zufall(), 0, 22);
        if (FesteLinks::moeglich()) $seiten['n'] = $basis . '/n/' . bin2hex(random_bytes(6));
        // Abmeldeseite der Erinnerungen: ab der Fassung, zu der es eine Prüfsumme gibt
        if (isset((self::soll()[Postfach::fassung()] ?? [])['abmelden.js'])) $seiten['a'] = $basis . '/a/' . substr($zufall(), 0, 22);
        // Zeigt die Subdomain auf den Ordner über „public“, stehen Dateien im Netz, die niemanden etwas angehen. „VERSION“ liegt dort und ist sonst nie abrufbar.
        foreach (array_unique([$ordner, (string)preg_replace('#/public$#D', '', $ordner)]) as $o) {
            $a = self::holen($ursprung . $o . '/VERSION', $kennung, 4096);
            if ($a !== null && $a['code'] === 200 && preg_match('/^\d+\.\d+\.\d+[A-Za-z0-9.-]{0,20}\s*$/D', $a['text'])) $abweichend[] = 'Ordner des Briefkastens offen im Internet (die Subdomain muss auf „briefkasten/public“ zeigen)';
        }
        foreach ($seiten as $art => $url) {
            $a = self::holen($url, $kennung, self::SEITE_MAX);
            if ($a === null || $a['code'] !== 200) return self::ergebnis('fehler', 'Der Briefkasten ist für die Prüfung nicht erreichbar' . ($a ? ' (Antwort ' . $a['code'] . ')' : '') . '.');
            $x = self::seite($a, $ordner, $art);
            foreach ($x['fehler'] as $f) $abweichend[] = $f;
            foreach ($x['dateien'] as $p => $n) $dateien[$p] = $n;
            foreach ($x['versionen'] as $v) $versionen[$v] = true;
        }
        $version = count($versionen) === 1 ? (string)array_key_first($versionen) : '';
        if (count($versionen) > 1) $abweichend[] = 'Versionsangaben der Seiten widersprechen sich';
        $soll = self::soll()[$version] ?? null;
        if ($abweichend === [] && $soll === null) {
            return self::ergebnis('unbekannt', 'Die Version ' . ($version !== '' ? $version : '(ohne Angabe)') . ' des Briefkastens kennt dieses Modul nicht – die Dateien können nicht verglichen werden. '
                . 'Bitte Briefkasten und Praxisherz auf einen zusammenpassenden Stand bringen.', $version);
        }
        if ($soll !== null) {
            foreach ($dateien as $p => $n) {
                $a = self::holen($ursprung . $p, $kennung, self::DATEI_MAX);
                if ($a === null || $a['code'] !== 200) { $abweichend[] = $n . ' nicht abrufbar'; continue; }
                if (!isset($soll[$n]) || !hash_equals($soll[$n], hash('sha256', $a['text']))) $abweichend[] = $n;
            }
        }
        $abweichend = array_values(array_unique($abweichend));
        if ($abweichend !== []) {
            return self::ergebnis('abweichung', 'Der Briefkasten liefert Dateien aus, die nicht zur Version ' . $version . ' passen: ' . implode(', ', $abweichend) . '.', $version, $abweichend);
        }
        return self::ergebnis('ok', 'Alle ausgelieferten Dateien stimmen mit Version ' . $version . ' überein.', $version);
    }

    /** @return array{stufe:string,meldung:string,version:string,abweichend:list<string>} */
    private static function ergebnis(string $stufe, string $meldung, string $version = '', array $abweichend = []): array {
        return ['stufe' => $stufe, 'meldung' => $meldung, 'version' => $version, 'abweichend' => $abweichend];
    }

    /**
     * Prüft die Gestalt einer Seite: strenge Content-Security-Policy, nur bekannte Skripte und Stile aus dem eigenen Ordner, nichts Eingebettetes.
     * @return array{fehler:list<string>,dateien:array<string,string>,versionen:list<string>}
     */
    public static function seite(array $a, string $ordner, string $art): array {
        $f = [];
        $d = [];
        $v = [];
        $csp = (string)($a['kopf']['content-security-policy'] ?? '');
        $dirs = [];
        foreach (explode(';', $csp) as $teil) {
            $p = preg_split('/\s+/', trim($teil), 2);
            if (($p[0] ?? '') !== '') $dirs[strtolower($p[0])] = trim((string)($p[1] ?? ''));
        }
        foreach (['default-src' => "'none'", 'script-src' => "'self'", 'connect-src' => "'self'", 'form-action' => "'none'", 'base-uri' => "'none'"] as $n => $w) {
            if (($dirs[$n] ?? null) !== $w) $f[] = 'Sicherheitsregel ' . $n . ' (Seite ' . $art . ')';
        }
        // Die Fußzeile mit Datenschutz und Impressum (Briefkasten ab 0.1.0-beta.16) ist die einzige erlaubte Stelle mit Links – und nur genau mit den
        // hier eingestellten Adressen. Jeder andere Link bleibt eine Abweichung.
        $html = str_replace(self::fuss(Postfach::rechtliches()), '', $a['text']);
        $roh = strtolower($html);
        foreach (['<iframe', '<object', '<embed', '<form', '<base', '<img', '<a ', '<svg', 'javascript:', 'http-equiv', 'srcdoc', 'data:text'] as $verboten) {
            if (str_contains($roh, $verboten)) $f[] = 'unerwartetes Element „' . trim($verboten, '<') . '“ (Seite ' . $art . ')';
        }
        if (preg_match('/\son[a-z]+\s*=/i', $html)) $f[] = 'Ereignis-Attribut im Seitentext (Seite ' . $art . ')';
        preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $html, $sk, PREG_SET_ORDER);
        preg_match_all('/<link\b([^>]*)>/i', $html, $li, PREG_SET_ORDER);
        if (substr_count($roh, '<script') !== count($sk)) $f[] = 'unvollständiges Skript-Element (Seite ' . $art . ')';
        $adressen = [];
        foreach ($sk as $s) {
            if (trim($s[2]) !== '') $f[] = 'eingebettetes Skript (Seite ' . $art . ')';
            if (!preg_match('/\ssrc="([^"]*)"/i', $s[1], $m)) { $f[] = 'Skript ohne Quelle (Seite ' . $art . ')'; continue; }
            $adressen[] = [html_entity_decode($m[1], ENT_QUOTES), self::SKRIPTE];
        }
        foreach ($li as $s) {
            if (!preg_match('/\srel="stylesheet"/i', $s[1]) || !preg_match('/\shref="([^"]*)"/i', $s[1], $m)) { $f[] = 'unerwartetes Link-Element (Seite ' . $art . ')'; continue; }
            $adressen[] = [html_entity_decode($m[1], ENT_QUOTES), self::STILE];
        }
        foreach ($adressen as [$adr, $erlaubt]) {
            if (!preg_match('#^(/[A-Za-z0-9/_.~-]*)/([A-Za-z0-9_.-]+)\?v=([A-Za-z0-9.+_-]{1,40})$#D', $adr, $m) && !preg_match('#^()/([A-Za-z0-9_.-]+)\?v=([A-Za-z0-9.+_-]{1,40})$#D', $adr, $m)) {
                $f[] = 'fremde oder ungewöhnliche Adresse „' . mb_substr($adr, 0, 80) . '“ (Seite ' . $art . ')';
                continue;
            }
            if (!in_array($m[2], $erlaubt, true) || rtrim($m[1], '/') !== $ordner || str_contains($m[1], '..')) {
                $f[] = 'unerwartete Datei „' . mb_substr($m[2], 0, 40) . '“ (Seite ' . $art . ')';
                continue;
            }
            $d[$ordner . '/' . $m[2] . '?v=' . $m[3]] = $m[2];
            $v[] = $m[3];
        }
        if ($sk === []) $f[] = 'kein Skript gefunden (Seite ' . $art . ')';
        return ['fehler' => $f, 'dateien' => $d, 'versionen' => array_values(array_unique($v))];
    }

    /** Fußzeile genau so, wie der Briefkasten sie baut ($fuss in briefkasten/public/index.php; gleich halten, Test). */
    public static function fuss(array $r): string {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $links = [];
        if (($r['datenschutz'] ?? '') !== '') $links[] = '<a href="' . $h($r['datenschutz']) . '" target="_blank" rel="noopener noreferrer">Datenschutz</a>';
        if (($r['impressum'] ?? '') !== '') $links[] = '<a href="' . $h($r['impressum']) . '" target="_blank" rel="noopener noreferrer">Impressum</a>';
        return '<footer class="rechtliches" data-tablet-text="Hinweise zum Datenschutz erhalten Sie an der Anmeldung.">'
            . ($links ? implode(' · ', $links) : 'Hinweise zum Datenschutz erhalten Sie in Ihrer Praxis.') . '</footer>';
    }

    /** @return array{code:int,kopf:array<string,string>,text:string}|null */
    private static function holen(string $url, string $kennung, int $grenze): ?array {
        if (self::$holer !== null) return (self::$holer)($url);
        $kopf = [];
        $text = '';
        $zuGross = false;
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => $kennung, CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['Accept-Language: de-DE,de;q=0.9', 'Accept: text/html,application/xhtml+xml,application/javascript,text/css,*/*;q=0.8'],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $z) use (&$kopf): int {
                if (str_contains($z, ':')) { [$n, $w] = explode(':', $z, 2); $kopf[strtolower(trim($n))] = trim($w); }
                return strlen($z);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $teil) use (&$text, &$zuGross, $grenze): int {
                if (strlen($text) + strlen($teil) > $grenze) { $zuGross = true; return 0; }
                $text .= $teil;
                return strlen($teil);
            }]);
        curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $c = null;
        if ($zuGross || $code === 0) return null;
        return ['code' => $code, 'kopf' => $kopf, 'text' => $text];
    }
}
