<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Verbindung zum Briefkasten auf der Subdomain der Praxis (Ordner briefkasten/ im Repository). Der Praxisserver ruft nur hinaus
 * (POST /v1/abgleich, HMAC-SHA256 über „Zeit\nKörper“ mit dem Verbindungsschlüssel); der Briefkasten erreicht den Server nie.
 */
final class Postfach {
    private const ANTWORT_MAX = 12 * 1024 * 1024;   // Bytes; die größte gewöhnliche Antwort hat knapp 8 MB
    private const TEILE_MAX = 200000;               // Kommas und Klammern

    public static function adresse(): string { return Speicher::wert('bk_url'); }
    /** Fassung des Briefkastens aus dem letzten gelungenen Abgleich ('' = noch nicht bekannt). */
    public static function fassung(): string { return Speicher::wert('bk_version'); }
    public static function eingerichtet(): bool { return self::adresse() !== '' && Speicher::wert('bk_schluessel') !== ''; }

    /** https://name[:port][/pfad] ohne Zugangsdaten, Abfrage oder Anker (http nur für 127.0.0.1 in Tests). */
    public static function adressePruefen(string $url): string {
        $url = trim($url);
        if ($url !== '' && !preg_match('#^[a-z]+://#i', $url)) $url = 'https://' . $url;
        $t = parse_url($url);
        $host = strtolower((string)($t['host'] ?? ''));
        if (!is_array($t) || $host === '' || isset($t['user']) || isset($t['pass']) || isset($t['query']) || isset($t['fragment']) || strlen($url) > 200 || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            throw new \InvalidArgumentException('Bitte die Adresse des Briefkastens eintragen, z. B. https://fragebogen.praxis-beispiel.example.org');
        }
        $schema = strtolower((string)$t['scheme']);
        if ($schema !== 'https' && !($schema === 'http' && $host === '127.0.0.1')) throw new \InvalidArgumentException('Der Briefkasten muss mit https:// erreichbar sein.');
        $pfad = rtrim((string)($t['path'] ?? ''), '/');
        if (!preg_match('#^[A-Za-z0-9/_.~-]*$#D', $pfad) || str_contains($pfad, '..')) throw new \InvalidArgumentException('Der Pfad der Adresse enthält ungültige Zeichen.');
        return $schema . '://' . $host . (isset($t['port']) ? ':' . (int)$t['port'] : '') . $pfad;
    }

    public static function einrichten(\PraxisherzModul $k, string $url, string $schluessel): void {
        $url = self::adressePruefen($url);
        $schluessel = strtolower(trim($schluessel));
        if ($schluessel !== '' && !preg_match('/^[0-9a-f]{64}$/D', $schluessel)) throw new \InvalidArgumentException('Der Verbindungsschlüssel hat nicht das richtige Format (64 Zeichen 0–9 und a–f).');
        if ($schluessel === '' && Speicher::wert('bk_schluessel') === '') throw new \InvalidArgumentException('Bitte den Verbindungsschlüssel aus der Einrichtung des Briefkastens eintragen.');
        if ($url !== self::adresse()) {      // anderer Briefkasten: was er kann, kommt mit dem nächsten Abgleich
            foreach (['bk_version', 'bk_umschlag', 'bk_koppeln', 'bk_fuss'] as $n) Speicher::setzen($n, '');
            Pruefung::vergessen();
        }
        Speicher::setzen('bk_url', $url);
        if ($schluessel !== '') Speicher::setzen('bk_schluessel', $k->verschluesseln($schluessel, 'briefkasten'));
    }

    /**
     * Links zu Datenschutzerklärung und Impressum der Praxis für die Fußzeile des Briefkastens (gehen mit jedem Abgleich hinaus).
     * Es gilt der eigene Wert, sonst der aus Einrichtung → Praxisdaten → Internet.
     * @return array{datenschutz:string, impressum:string}
     */
    public static function rechtliches(): array {
        $eigen = self::rechtlichesEigen();
        $praxis = json_decode(Speicher::wert('praxis_internet'), true);
        foreach ($eigen as $k => $w) if ($w === '' && is_array($praxis)) $eigen[$k] = (string)($praxis[$k] ?? '');
        return $eigen;
    }

    /** Nur die abweichenden eigenen Adressen ('' = wie in den Praxisdaten). @return array{datenschutz:string, impressum:string} */
    public static function rechtlichesEigen(): array {
        $d = json_decode(Speicher::wert('bk_rechtliches'), true);
        return ['datenschutz' => is_array($d) ? (string)($d['datenschutz'] ?? '') : '', 'impressum' => is_array($d) ? (string)($d['impressum'] ?? '') : ''];
    }

    /** Adressen der Praxisdaten für den Abgleich im Hintergrund merken; gleiche eigene Werte entfallen. */
    public static function praxisMerken(array $internet): void {
        $neu = [];
        foreach (['datenschutz' => 'Datenschutz', 'impressum' => 'Impressum'] as $k => $name) {
            try { $neu[$k] = self::linkPruefen((string)($internet[$k] ?? ''), $name); } catch (\InvalidArgumentException) { $neu[$k] = ''; }
        }
        $json = (string)json_encode($neu, JSON_UNESCAPED_SLASHES);
        if (Speicher::wert('praxis_internet') !== $json) Speicher::setzen('praxis_internet', $json);
        $eigen = self::rechtlichesEigen();
        $rest = $eigen;
        foreach ($eigen as $k => $w) if ($w !== '' && $w === $neu[$k]) $rest[$k] = '';
        if ($rest !== $eigen) Speicher::setzen('bk_rechtliches', (string)json_encode($rest, JSON_UNESCAPED_SLASHES));
    }

    /** Leer oder https://… (höchstens 300 Zeichen, ohne Zugangsdaten); gleiche Regel wie Briefkasten::linkPruefen. */
    public static function linkPruefen(string $url, string $was): string {
        $url = trim($url);
        if ($url === '') return '';
        if (!preg_match('#^[a-z]+://#i', $url)) $url = 'https://' . $url;
        $t = parse_url($url);
        if (strlen($url) > 300 || !is_array($t) || strtolower((string)($t['scheme'] ?? '')) !== 'https' || (string)($t['host'] ?? '') === '' || isset($t['user']) || isset($t['pass'])
            || preg_match('/[\s"<>\\\\]/', $url)) throw new \InvalidArgumentException('Bitte für ' . $was . ' eine Adresse mit https:// eintragen, z. B. https://praxis-beispiel.example.org/' . strtolower($was) . '/');
        return $url;
    }

    public static function rechtlichesSpeichern(array $post): void {
        $r = ['datenschutz' => self::linkPruefen((string)($post['datenschutz'] ?? ''), 'Datenschutz'), 'impressum' => self::linkPruefen((string)($post['impressum'] ?? ''), 'Impressum')];
        Speicher::setzen('bk_rechtliches', (string)json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public static function trennen(): void {
        Speicher::setzen('bk_url', '');
        Speicher::setzen('bk_schluessel', '');
        Speicher::setzen('bk_version', '');
        Speicher::setzen('bk_umschlag', '');
        Speicher::setzen('bk_koppeln', '');
    }

    /**
     * Ein Abgleich. @return array{0:bool,1:array,2:string} Erfolg, Antwort, Meldung (ohne Inhalte)
     */
    public static function abgleich(\PraxisherzModul $k, array $daten): array {
        if (!self::eingerichtet()) return [false, [], 'Der Briefkasten ist noch nicht eingerichtet (Einstellungen → Briefkasten).'];
        try {
            $geheim = $k->entschluesseln(Speicher::wert('bk_schluessel'), 'briefkasten');
        } catch (\Throwable) {
            return [false, [], 'Der gespeicherte Verbindungsschlüssel ist nicht lesbar. Bitte neu eintragen (Einstellungen → Briefkasten).'];
        }
        $zeit = time();
        // Zufallswert: zwei gleiche Abgleiche in derselben Sekunde ergeben verschiedene Unterschriften (der Briefkasten nimmt jede nur einmal an).
        $koerper = (string)json_encode(['zeit' => $zeit, 'nonce' => bin2hex(random_bytes(8))] + $daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $roh = '';
        $zuGross = false;
        $c = curl_init(self::adresse() . '/v1/abgleich');
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'Praxisherz-Fragebogen',
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'X-Praxisherz-Zeit: ' . $zeit, 'X-Praxisherz-Signatur: ' . hash_hmac('sha256', $zeit . "\n" . $koerper, $geheim)],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $teil) use (&$roh, &$zuGross): int {
                if (strlen($roh) + strlen($teil) > self::ANTWORT_MAX) { $zuGross = true; return 0; }
                $roh .= $teil;
                return strlen($teil);
            }]);
        curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fehler = curl_error($c);
        $c = null;
        // Sehr viele kleine Teile brauchen beim Lesen ein Vielfaches ihrer Länge an Speicher; echte Antworten bestehen fast nur aus wenigen langen Paketen.
        if (!$zuGross && substr_count($roh, ',') + substr_count($roh, '[') + substr_count($roh, '{') > self::TEILE_MAX) { $zuGross = true; $code = 0; $roh = ''; }
        $j = json_decode($roh, true);
        if ($code === 200 && is_array($j) && ($j['ok'] ?? false) === true) {
            $v = is_string($j['version'] ?? null) && preg_match('/^\d+\.\d+\.\d+[A-Za-z0-9.-]{0,20}$/D', $j['version']) ? $j['version'] : '';
            if ($v !== self::fassung()) Speicher::setzen('bk_version', $v);
            if (isset($daten['rechtliches'])) Speicher::setzen('bk_fuss', (string)json_encode($daten['rechtliches'], JSON_UNESCAPED_SLASHES));      // steht jetzt so in der Fußzeile (Pruefung)
            return [true, $j, ''];
        }
        $grund = is_array($j) && is_string($j['fehler'] ?? null) ? mb_substr($j['fehler'], 0, 160) : '';
        return [false, [], match (true) {
            $zuGross => 'Die Antwort des Briefkastens war zu groß.',
            $code === 0 => 'Der Briefkasten ist nicht erreichbar' . ($fehler !== '' ? ' (' . mb_substr($fehler, 0, 120) . ')' : '') . '.',
            $code >= 300 && $code < 400 => 'Der Briefkasten leitet weiter. Bitte die genaue Adresse eintragen (mit https://, ggf. mit /index.php).',
            $code === 403 => 'Der Briefkasten lehnt ab: ' . ($grund ?: 'Verbindungsschlüssel stimmt nicht') . '.',
            $code === 404 => 'Unter dieser Adresse antwortet kein Briefkasten. Bitte die Adresse prüfen (ohne Umschreiberegeln: …/index.php).',
            $code === 503 => 'Der Briefkasten ist noch nicht eingerichtet (Seite /einrichten).',
            default => 'Der Briefkasten antwortete mit Fehler ' . $code . ($grund !== '' ? ': ' . $grund : '') . '.',
        }];
    }

    /**
     * Einen verschlüsselten Teil eines Dokuments holen (Anlagen::abholen). @return array{0:string, 1:string} '' und Inhalt | 'fehlt' = liegt dort nicht mehr | 'spaeter' | 'nicht erreichbar'
     */
    public static function datei(\PraxisherzModul $k, string $einladung, string $datei, int $teil): array {
        if (!self::eingerichtet()) return ['nicht erreichbar', ''];
        $geheim = $k->entschluesseln(Speicher::wert('bk_schluessel'), 'briefkasten');
        $zeit = time();
        $koerper = (string)json_encode(['zeit' => $zeit, 'nonce' => bin2hex(random_bytes(8)), 'einladung' => $einladung, 'datei' => $datei, 'teil' => $teil]);
        $roh = '';
        $c = curl_init(self::adresse() . '/v1/datei');
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'Praxisherz-Fragebogen',
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'X-Praxisherz-Zeit: ' . $zeit, 'X-Praxisherz-Signatur: ' . hash_hmac('sha256', $zeit . "\n" . $koerper, $geheim)],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $x) use (&$roh): int {
                if (strlen($roh) + strlen($x) > Anlagen::TEIL + 28) return 0;
                $roh .= $x;
                return strlen($x);
            }]);
        $ganz = curl_exec($c) !== false;
        $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $c = null;
        if ($code === 200 && $ganz && strlen($roh) > 28) return ['', $roh];
        // Nur mit diesem Grund ist es wirklich weg; ein 404 ohne ihn kommt von einem falsch eingerichteten oder älteren Briefkasten
        if ($code === 404 && (json_decode($roh, true)['grund'] ?? '') === 'fehlt') return ['fehlt', ''];
        return [$code === 0 ? 'nicht erreichbar' : 'spaeter', ''];
    }

    /** Letzter Abgleich: ['zeit','ok','meldung'] oder null. */
    public static function stand(): ?array {
        $s = json_decode(Speicher::wert('bk_stand'), true);
        return is_array($s) && isset($s['zeit'], $s['ok']) ? $s : null;
    }

    public static function festhalten(bool $ok, string $meldung, int $neu = 0): array {
        $s = ['zeit' => time(), 'ok' => $ok, 'meldung' => $meldung, 'neu' => $neu];
        Speicher::stand('bk_stand', $s, self::stand());
        return $s;
    }

    /** Einrichtungs-Überblick der Basis. */
    public static function ueberblick(): array {
        $s = self::stand();
        $ok = self::eingerichtet() && $s && $s['ok'];
        return [['title' => 'Briefkasten für Fragebögen verbunden', 'state' => $ok ? 'done' : (self::eingerichtet() ? 'error' : 'open'),
            'hint' => $ok ? 'Einladungen gehen an ' . self::adresse() . '.' : (self::eingerichtet() ? (string)($s['meldung'] ?? 'Noch kein Abgleich.') : 'Briefkasten auf einer Subdomain der Praxis einrichten und hier verbinden.'),
            'link' => '/fragebogen/einstellungen#briefkasten'],
            ...(Umschlag::zuAlt() ? [['title' => 'Briefkasten ist aktuell', 'state' => 'error', 'hint' => Fachbaustein::ZU_ALT . '. ' . Umschlag::HINWEIS, 'link' => '/fragebogen/einstellungen#briefkasten-neu']] : []),
            ...(($p = Pruefung::hinweis()) && $p['stufe'] === 'err'
            ? [['title' => 'Briefkasten ist unverändert', 'state' => 'error', 'hint' => $p['text'], 'link' => '/fragebogen/einstellungen#briefkasten']] : [])];
    }
}
