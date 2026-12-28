<?php
declare(strict_types=1);
namespace PraxisherzHomepage;

/**
 * Verbindung zur WordPress-Homepage: Adresse und Schlüssel (vom Plugin „Praxisherz-Hinweise“ erzeugt, hier verschlüsselt gespeichert),
 * Übertragung aller eingeschalteten Mitteilungen als JSON mit HMAC-SHA256-Unterschrift und Zeitstempel (Schutz vor Wiederholung), dazu
 * eine Unterschrift mit dem Signaturschlüssel dieses Praxisservers (Ed25519; das Plugin verlangt sie, sobald es den Schlüssel kennt).
 * Der Praxisserver schickt nur; die Homepage muss den Server nicht erreichen können.
 */
final class Homepage {
    public const ROUTE = '/?rest_route=/praxisherz/v1/hinweise';
    public const PLUGIN = 'praxisherz-hinweise';

    public static function adresse(): string { return Speicher::wert('url'); }

    public static function eingerichtet(): bool { return self::adresse() !== '' && Speicher::wert('schluessel') !== ''; }

    /** Adresse prüfen und vereinheitlichen: https://name[:port][/pfad], ohne Zugangsdaten, Abfrage oder Anker. */
    public static function adressePruefen(string $url): string {
        $url = trim($url);
        if ($url !== '' && !preg_match('#^[a-z]+://#i', $url)) $url = 'https://' . $url;
        $t = parse_url($url);
        $host = strtolower((string)($t['host'] ?? ''));
        $lokal = in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
        if (!is_array($t) || $host === '' || isset($t['user']) || isset($t['pass']) || isset($t['query']) || isset($t['fragment'])
            || strlen($url) > 200 || !preg_match('/^[a-z0-9.\-\[\]:]+$/', $host)) {
            throw new \InvalidArgumentException('Bitte die Adresse der Homepage eintragen, z. B. https://www.praxis-beispiel.example.org');
        }
        $schema = strtolower((string)$t['scheme']);
        if ($schema !== 'https' && !($schema === 'http' && $lokal)) throw new \InvalidArgumentException('Die Homepage muss mit https:// erreichbar sein.');
        $pfad = rtrim((string)($t['path'] ?? ''), '/');
        if (!preg_match('#^[A-Za-z0-9/_.~-]*$#D', $pfad) || str_contains($pfad, '..')) throw new \InvalidArgumentException('Der Pfad der Adresse enthält ungültige Zeichen.');
        return $schema . '://' . $host . (isset($t['port']) ? ':' . (int)$t['port'] : '') . $pfad;
    }

    /** Adresse und (wenn eingetragen) neuen Schlüssel speichern; ein leeres Schlüsselfeld behält den bisherigen. */
    public static function einrichten(\PraxisherzModul $k, string $url, string $schluessel): void {
        $url = self::adressePruefen($url);
        $schluessel = strtolower(trim($schluessel));
        if ($schluessel !== '' && !preg_match('/^[0-9a-f]{64}$/D', $schluessel)) {
            throw new \InvalidArgumentException('Der Schlüssel hat nicht das richtige Format (64 Zeichen 0–9 und a–f). Bitte aus WordPress neu kopieren.');
        }
        if ($schluessel === '' && Speicher::wert('schluessel') === '') throw new \InvalidArgumentException('Bitte den Schlüssel aus WordPress eintragen.');
        if ($url !== self::adresse()) self::vergessen();
        Speicher::setzen('url', $url);
        if ($schluessel !== '') Speicher::setzen('schluessel', $k->verschluesseln($schluessel, 'wordpress'));
    }

    public static function trennen(): void {
        Speicher::setzen('url', '');
        Speicher::setzen('schluessel', '');
        Speicher::setzen('stand', '');
        self::vergessen();
    }

    /** Was nur zur bisherigen Homepage gehört: Platz des Kastens (die nächste meldet ihren eigenen, einmalige Übernahme), Stand des Plugins und der Schlüssel dort. */
    private static function vergessen(): void {
        foreach (['kasten', 'plugin_wp', 'schluessel_dort', 'schluessel_versuch', 'schluessel_fremd'] as $n) Speicher::setzen($n, '');
    }

    /** Letzte Übertragung: ['zeit' => int, 'ok' => bool, 'meldung' => string, 'anzahl' => int] oder null. */
    public static function stand(): ?array {
        $s = json_decode(Speicher::wert('stand'), true);
        return is_array($s) && isset($s['zeit'], $s['ok']) ? $s : null;
    }

    /**
     * Was ansteht, für Seitenleiste und Startseite der Basis: Die letzte Übertragung an die Homepage ist gescheitert, oder Änderungen
     * sind noch nicht übertragen. Ohne eingerichtete Homepage nichts. @return list<array{titel:string,text:string,marke:string,stufe:string,zahl:int,link:string}>
     */
    public static function hinweise(string $base): array {
        if (!self::eingerichtet()) return [];
        $s = self::stand();
        if ($s && !$s['ok']) return [['titel' => 'Homepage: Übertragung fehlgeschlagen', 'text' => 'Zuletzt versucht am ' . date('d.m. \\u\\m H:i', (int)$s['zeit']) . ' Uhr; die Mitteilungen auf der Homepage sind nicht aktuell',
            'marke' => 'Fehler', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/']];
        // Meist geht die Uhr des Webspaces falsch (Angabe des Nutzers 19.12.2026); das Modul rechnet um, deshalb nur ein leiser Hinweis ohne Zahl.
        if (abs(self::versatz()) > 300) return [['titel' => 'Uhr der Homepage weicht ab', 'text' => 'Sie geht ' . self::abweichung(self::versatz())
            . ' gegenüber dem Praxisserver; Praxisherz rechnet das um, nichts zu tun', 'marke' => 'Uhr', 'stufe' => '', 'zahl' => 0, 'link' => $base . '/einrichtung#verbindung']];
        if (self::ausstehend()) return [['titel' => 'Homepage: Änderungen noch nicht übertragen', 'text' => 'Die Mitteilungen wurden geändert, aber noch nicht an die Homepage geschickt', 'marke' => 'offen', 'stufe' => 'warn', 'zahl' => 1, 'link' => $base . '/']];
        return [];
    }

    /** Muss noch übertragen werden (nach Änderungen ohne Erfolg)? */
    public static function ausstehend(): bool { return Speicher::wert('ausstehend') === '1'; }

    /** Nach jeder Änderung: übertragen, wenn eingerichtet; sonst nur vormerken. Liefert den neuen Stand oder null. */
    public static function nachAenderung(\PraxisherzModul $k): ?array {
        Speicher::setzen('ausstehend', '1');
        Google::abgleich($k);                 // Beiträge im Google-Profil (nur mit Einstellung unter Einstellungen → Google-Beiträge)
        return self::eingerichtet() ? self::uebertragen($k) : null;
    }

    /** Alle Mitteilungen an die Homepage schicken; hält das Ergebnis fest (ohne Schlüssel oder Inhalte). */
    public static function uebertragen(\PraxisherzModul $k, bool $nachUpdate = true): array {
        if (!self::eingerichtet()) throw new \InvalidArgumentException('Die Homepage ist noch nicht verbunden (Einstellungen → Verbindung).');
        try {
            $geheim = $k->entschluesseln(Speicher::wert('schluessel'), 'wordpress');
        } catch (\Throwable) {
            return self::festhalten(false, 'Der gespeicherte Schlüssel ist nicht lesbar. Bitte neu eintragen (Einstellungen → Verbindung).', 0);
        }
        $hinweise = array_merge(Mitteilungen::fuerHomepage(), Zeiten::fuerHomepage($k));   // eigene und automatische aus Praxis → Öffnungszeiten
        $anfrage = Anfragen::fuerHomepage($k);
        $stellen = Bewerbungen::fuerHomepage($k);
        for ($versuch = 0; ; $versuch++) {
            $zeit = self::zeit();
            // Öffnungszeiten-Karte (Kurzcode [praxisherz_oeffnungszeiten]); fehlt sie, bleibt die Karte auf der Homepage leer.
            // Bewertung (ab Plugin 0.6.0): Link zur anonymen Praxisbewertung aus dem Modul Fragebogen, Knopf und Kurzcode [praxisherz_bewertung].
            // Online-Anfrage (Formular und schwebender Knopf): öffentlicher Schlüssel und Einstellungen; fehlt der Eintrag, ist das Formular aus.
            $koerper = (string)json_encode(['format' => 1, 'zeit' => $zeit, 'hinweise' => $hinweise, 'oeffnung' => Oeffnung::fuerHomepage($k), 'urlaube' => Oeffnung::urlaubeFuerHomepage($k), 'anfrage' => $anfrage, 'bewertung' => Bewertung::fuerHomepage(),
                'stellen' => $stellen,   // offene Stellen aus dem Modul Personal (ab Plugin 0.11.0: Kurzcode [praxisherz_stellen] mit Bewerbungsformular)
                'signatur' => self::signaturPaar($k)[1]]   // öffentlicher Signaturschlüssel für Plugin-Updates (ab Plugin 0.7.0; das Plugin merkt sich den ersten)
                + Texte::fuerHomepage(),   // Texte, Urlaubsliste und Platz des Kastens (ab Plugin 0.12.0; ältere übergehen sie)
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            [$code, $antwort, $fehler, $weiter] = self::senden(self::adresse() . self::ROUTE, $koerper, self::kopf($k, $geheim, self::ROUTE, $zeit, $koerper));
            $j = json_decode($antwort, true);
            // Uhr des Praxisservers weicht von der Homepage ab: Versatz merken und einmal mit der Zeit der Homepage erneut schicken.
            if (self::versatzLernen() && $versuch === 0 && self::uhrAbgelehnt($code, $j)) continue;
            break;
        }
        if ($code === 200 && is_array($j) && ($j['ok'] ?? false) === true) {
            Speicher::setzen('ausstehend', '0');
            Zeiten::uebertragenMerken($k);
            self::schluesselMerken($j['schluessel'] ?? null, ['anfrage' => self::pruefwert($anfrage['schluessel'] ?? ''), 'bewerbung' => self::pruefwert($stellen['schluessel'] ?? '')]);
            Texte::kastenUebernehmen($j['kasten'] ?? null);   // bisher in WordPress eingestellter Platz des Kastens (einmalig)
            // Wurde das Plugin eben erneuert, gleich noch einmal übertragen: Die alte Fassung hat neue Einstellungen (z. B. den Link zur
            // Terminbuchung ab Plugin 0.8.0) beim Speichern verworfen, die neue übernimmt sie.
            if (self::pluginPruefen($k, $j) && $nachUpdate) {
                $stand = Speicher::wert('plugin_wp');      // Vermerk „eben erneuert“ bleibt für die Anzeige
                $zweite = self::uebertragen($k, false);
                Speicher::setzen('plugin_wp', $stand);
                return $zweite;
            }
            return self::festhalten(true, '', count($hinweise));
        }
        return self::festhalten(false, self::fehlerText($code, $j, $fehler, $weiter), 0);
    }

    /**
     * Unterschriebene Anfrage an eine weitere Route des Plugins (z. B. Online-Anfragen abholen); gleiche Unterschrift wie die Mitteilungen.
     * @return array{0:bool,1:array,2:string} Erfolg, Antwort, Meldung bei Fehler
     */
    public static function rest(\PraxisherzModul $k, string $route, array $daten): array {
        [$code, $j, $meldung] = self::roh($k, $route, $daten);
        return $code === 200 && ($j['ok'] ?? false) === true ? [true, $j, ''] : [false, [], $meldung];
    }

    /**
     * Wie rest(), aber mit der Antwort des Plugins auch bei „ok: false“ (Feld „grund“) und eigenen Zeitgrenzen. @return array{0:int,1:array,2:string} HTTP-Code (0 = keine
     * Verbindung), Antwort, Meldung für Menschen
     */
    public static function roh(\PraxisherzModul $k, string $route, array $daten, int $verbinden = 5, int $gesamt = 40): array {
        if (!self::eingerichtet()) return [0, [], 'Die Homepage ist noch nicht verbunden (Einstellungen → Verbindung).'];
        try {
            $geheim = $k->entschluesseln(Speicher::wert('schluessel'), 'wordpress');
        } catch (\Throwable) {
            return [0, [], 'Der gespeicherte Schlüssel ist nicht lesbar. Bitte neu eintragen (Einstellungen → Verbindung).'];
        }
        for ($versuch = 0; ; $versuch++) {
            $zeit = self::zeit();
            $koerper = (string)json_encode(['zeit' => $zeit] + $daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            [$code, $antwort, $fehler, $weiter] = self::senden(self::adresse() . $route, $koerper, self::kopf($k, $geheim, $route, $zeit, $koerper), 4 * 1024 * 1024, $verbinden, $gesamt);
            $j = json_decode($antwort, true);
            if (self::versatzLernen() && $versuch === 0 && self::uhrAbgelehnt($code, $j)) continue;
            break;
        }
        return [$code, is_array($j) ? $j : [], $code === 404 ? 'Auf der Homepage fehlt das Plugin „Praxisherz-Hinweise“ ab Version 0.4.0 (bitte ersetzen).' : self::fehlerText($code, $j, $fehler, $weiter)];
    }

    private static function fehlerText(int $code, mixed $j, string $fehler, string $weiter): string {
        return match (true) {
            $code === 0 => 'Die Homepage ist nicht erreichbar' . ($fehler !== '' ? ' (' . $fehler . ')' : '') . '.',
            $code >= 300 && $code < 400 => 'Die Homepage leitet weiter' . ($weiter !== '' ? ' auf ' . $weiter : '') . '. Bitte die genaue Adresse eintragen (Einstellungen → Verbindung).',
            $code === 401 || $code === 403 => 'Die Homepage hat die Mitteilungen abgelehnt: ' . (is_array($j) && is_string($j['message'] ?? null) ? mb_substr($j['message'], 0, 160) : 'Schlüssel stimmt nicht') . '.'
                . (is_array($j) && is_string($j['message'] ?? null) && str_contains($j['message'], 'Uhrzeit') ? ' ' . self::uhrText(self::$homepageUhr, time()) : ''),
            $code === 404 => 'Auf der Homepage fehlt das Plugin „Praxisherz-Hinweise“ (installiert und aktiviert?).',
            default => 'Die Homepage antwortete mit Fehler ' . $code . '.',
        };
    }

    /** Uhrzeit der Homepage aus der Kopfzeile „Date“ der letzten Antwort (0 = unbekannt). */
    public static int $homepageUhr = 0;

    /** Ab dieser Abweichung (Sekunden) rechnet das Modul mit der Uhr der Homepage; darunter mit der eigenen. */
    public const VERSATZ_AB = 120;

    /** Gemerkter Versatz Homepage minus Praxisserver in Sekunden (0 = Uhren passen). */
    public static function versatz(): int { return (int)Speicher::wert('uhr_versatz', '0'); }

    /** Zeit für die Unterschrift: die Uhr des Praxisservers, umgerechnet auf die Uhr der Homepage (Wunsch des Nutzers 19.12.2026). */
    public static function zeit(): int { return time() + self::versatz(); }

    /** Versatz aus der letzten Antwort übernehmen; true, wenn er sich geändert hat. */
    public static function versatzLernen(): bool {
        if (self::$homepageUhr <= 0) return false;
        $d = self::$homepageUhr - time();
        $neu = abs($d) > self::VERSATZ_AB ? $d : 0;
        if ($neu === self::versatz()) return false;
        Speicher::setzen('uhr_versatz', (string)$neu);
        return true;
    }

    private static function uhrAbgelehnt(int $code, mixed $j): bool {
        return ($code === 401 || $code === 403) && is_array($j) && is_string($j['message'] ?? null) && str_contains($j['message'], 'Uhrzeit');
    }

    /** „um etwa 2 Stunden vor“ bzw. „nach“ für einen Versatz Homepage minus Praxisserver in Sekunden. */
    public static function abweichung(int $d): string {
        $min = (int)round(abs($d) / 60);
        return 'um etwa ' . ($min >= 120 ? (int)round($min / 60) . ' Stunden' : $min . ' Minuten') . ' ' . ($d > 0 ? 'vor' : 'nach');
    }

    /**
     * Meldung nach einer Ablehnung wegen der Uhrzeit. Webspaces gehen eher falsch als der Praxisserver (Angabe des Nutzers 19.12.2026);
     * das Modul rechnet ohnehin um. Nur wenn der Praxisserver selbst falsch geht, muss seine Uhr gestellt werden (Basis ab 0.22.0-beta.357).
     */
    public static function uhrText(int $homepage, int $jetzt): string {
        $hilfe = 'Nur falls die Uhr des Praxisservers falsch geht: Einrichtung → Server → Uhrzeit.';
        if ($homepage <= 0) return 'Die Uhrzeit der Homepage war nicht zu lesen. ' . $hilfe;
        $d = $homepage - $jetzt;
        if (abs($d) <= 120) return 'Die Uhren stimmen jetzt etwa überein – bitte erneut übertragen.';
        return 'Die Uhr der Homepage geht ' . self::abweichung($d) . ' (Homepage ' . date('d.m.Y H:i', $homepage) . ', Praxisserver ' . date('d.m.Y H:i', $jetzt)
            . '). Praxisherz rechnet das ab jetzt um; dauerhaft stellen kann sie nur der Anbieter des Webspaces. ' . $hilfe;
    }

    /** Unterschrift wie im Plugin: HMAC-SHA256 über „Zeit\nKörper“ mit dem Schlüssel (64 Hexzeichen) als Text. */
    public static function signatur(string $geheim, int $zeit, string $koerper): string {
        return hash_hmac('sha256', $zeit . "\n" . $koerper, $geheim);
    }

    /**
     * Kopfzeilen einer Übertragung: Zeit, HMAC und die Unterschrift mit dem Signaturschlüssel über „praxisherz-uebertragung-v1\nRoute\nZeit\nKörper“
     * (Route = letzter Teil, gleich praxisherz_hinweise_unterschrieben im Plugin; Plugins vor 0.15.0 übergehen sie). @return list<string>
     */
    private static function kopf(\PraxisherzModul $k, string $geheim, string $route, int $zeit, string $koerper): array {
        $text = "praxisherz-uebertragung-v1\n" . basename($route) . "\n" . $zeit . "\n" . $koerper;
        return ['Content-Type: application/json; charset=utf-8', 'X-Praxisherz-Zeit: ' . $zeit, 'X-Praxisherz-Signatur: ' . self::signatur($geheim, $zeit, $koerper),
            'X-Praxisherz-Unterschrift: ' . bin2hex(sodium_crypto_sign_detached($text, self::signaturPaar($k)[0]))];
    }

    // ---- Öffentliche Schlüssel auf der Homepage (ab Plugin 0.15.0) ----------------------------------------------------------

    /** Schlüssel, die nur neu übertragen werden müssen, höchstens so oft (Sekunden): Jede Übertragung leert den Seitencache der Homepage. */
    private const SCHLUESSEL_PAUSE = 900;

    /** Wofür die Schlüssel auf der Homepage gelten. */
    public const SCHLUESSEL = ['anfrage' => 'die Online-Anfrage', 'bewerbung' => 'Bewerbungen'];

    /** Prüfwert eines öffentlichen Schlüssels (Base64), '' = keiner; gleich praxisherz_hinweise_pruefwert im Plugin. */
    public static function pruefwert(string $oeffentlich): string { return $oeffentlich === '' ? '' : hash('sha256', $oeffentlich); }

    /** Nach einer Übertragung festhalten, welche Schlüssel jetzt dort stehen ('' = hat das Plugin nicht übernommen oder ist aus). Ältere Plugins melden nichts. */
    private static function schluesselMerken(mixed $gemeldet, array $gesendet): void {
        if (!is_array($gemeldet)) return;
        foreach ($gesendet as $was => $wert) if (($gemeldet[$was] ?? '') === '') $gesendet[$was] = '';
        Speicher::setzen('schluessel_dort', (string)json_encode($gesendet));
    }

    /**
     * Nach dem Abholen (jede Minute): Steht auf der Homepage noch der Schlüssel, den dieser Praxisserver übertragen hat? Ein fremder wird gemeldet,
     * bis ein Admin die Meldung schließt, und sofort ersetzt. Fehlt der Schlüssel oder in WordPress der Signaturschlüssel („neu lernen“), wird
     * nur neu übertragen. $was = anfrage | bewerbung; $antwort = Antwort des Plugins (vor 0.15.0 ohne Prüfwert: nichts zu tun).
     */
    public static function schluesselPruefen(\PraxisherzModul $k, string $was, array $antwort): void {
        $ist = $antwort['schluessel'] ?? null;
        if (!is_string($ist)) return;
        $eigen = self::pruefwert(Speicher::wert($was . '_oeffentlich'));
        $soll = json_decode(Speicher::wert('schluessel_dort'), true)[$was] ?? $eigen;
        $passt = $ist === $soll && ($soll === '' || $soll === $eigen);
        if ($passt && ($antwort['signatur'] ?? '') !== 'fehlt') return;
        if ($ist !== '' && $ist !== $soll && $ist !== $eigen) {
            $alt = self::schluesselFremd();
            Speicher::setzen('schluessel_fremd', (string)json_encode(['zeit' => time(), 'seit' => $alt['seit'] ?? time(), 'was' => array_values(array_unique([...($alt['was'] ?? []), $was]))]));
            error_log('homepage: fremder Schlüssel auf der Homepage (' . $was . '), übertrage neu');
        } elseif (abs(time() - (int)Speicher::wert('schluessel_versuch', '0')) < self::SCHLUESSEL_PAUSE) return;
        Speicher::setzen('schluessel_versuch', (string)time());
        self::uebertragen($k);
    }

    /** Gemeldeter fremder Schlüssel: ['zeit' => zuletzt, 'seit' => zuerst, 'was' => list<anfrage|bewerbung>] oder null. */
    public static function schluesselFremd(): ?array {
        $s = json_decode(Speicher::wert('schluessel_fremd'), true);
        return is_array($s) && is_array($s['was'] ?? null) && $s['was'] ? $s : null;
    }

    public static function schluesselGesehen(): void { Speicher::setzen('schluessel_fremd', ''); }

    /** Für Admins in Seitenleiste und Startseite: Auf der Homepage stand ein fremder Schlüssel. */
    public static function schluesselHinweise(string $base): array {
        $s = self::schluesselFremd();
        return $s ? [['titel' => 'Homepage: fremder Schlüssel', 'text' => 'Am ' . date('d.m. \\u\\m H:i', (int)$s['zeit']) . ' Uhr stand dort ein Schlüssel, der nicht von diesem Praxisserver ist; Praxisherz ersetzt ihn. Bitte prüfen',
            'marke' => 'prüfen', 'stufe' => 'err', 'zahl' => 1, 'link' => $base . '/einrichtung#verbindung']] : [];
    }

    private static function festhalten(bool $ok, string $meldung, int $anzahl): array {
        $s = ['zeit' => time(), 'ok' => $ok, 'meldung' => $meldung, 'anzahl' => $anzahl];
        Speicher::setzen('stand', (string)json_encode($s, JSON_UNESCAPED_UNICODE));
        if (!$ok) error_log('homepage: Übertragung fehlgeschlagen');
        Zeiten::melden(hp_modul());
        return $s;
    }

    /** Ein Griff je Lauf: Die Verbindung zur Homepage bleibt zwischen den Aufrufen offen (Anfragen, Bewerbungen, Dateiteile). */
    private static ?\CurlHandle $griff = null;

    /** @return array{0:int,1:string,2:string,3:string} HTTP-Code (0 = keine Verbindung), Antwort (höchstens 64 KB), Fehlertext, Weiterleitungsziel */
    private static function senden(string $url, string $koerper, array $kopf, int $max = 65536, int $verbinden = 5, int $gesamt = 15): array {
        $c = self::$griff ??= curl_init();
        curl_reset($c);                      // Rückruffunktionen und Grenzen sind je Aufruf verschieden
        $antwort = '';
        self::$homepageUhr = 0;
        curl_setopt_array($c, [
            CURLOPT_URL => $url,
            CURLOPT_HEADERFUNCTION => static function ($c, string $zeile): int {
                if (stripos($zeile, 'date:') === 0 && ($t = strtotime(trim(substr($zeile, 5)))) !== false) self::$homepageUhr = $t;
                return strlen($zeile);
            },
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $koerper, CURLOPT_HTTPHEADER => $kopf,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => $verbinden, CURLOPT_TIMEOUT => $gesamt,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_USERAGENT => 'Praxisherz-Homepage/1',
            CURLOPT_WRITEFUNCTION => static function ($c, string $teil) use (&$antwort, $max): int {
                if (strlen($antwort) + strlen($teil) > $max) return 0;
                $antwort .= $teil;
                return strlen($teil);
            },
        ]);
        $ok = curl_exec($c);
        $code = $ok === false ? 0 : (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fehler = $ok === false ? self::curlFehler(curl_errno($c)) : '';
        $weiter = (string)(curl_getinfo($c, CURLINFO_REDIRECT_URL) ?: '');
        return [$code, $antwort, $fehler, mb_substr($weiter, 0, 200)];
    }

    private static function curlFehler(int $nr): string {
        return match ($nr) {
            CURLE_COULDNT_RESOLVE_HOST => 'Name nicht gefunden',
            CURLE_COULDNT_CONNECT => 'Verbindung abgelehnt',
            CURLE_OPERATION_TIMEOUTED => 'keine Antwort',
            CURLE_SSL_CONNECT_ERROR, CURLE_PEER_FAILED_VERIFICATION, CURLE_SSL_CACERT => 'Zertifikat der Homepage ungültig',
            default => 'Fehler ' . $nr,
        };
    }

    /** ZIP mit dem WordPress-Plugin zum Hochladen unter Plugins → Installieren → Plugin hochladen. */
    public static function pluginZip(): string {
        $quelle = dirname(__DIR__) . '/wordpress/' . self::PLUGIN;
        $tmp = tempnam(sys_get_temp_dir(), 'hpz');
        if ($tmp === false) throw new \RuntimeException('Kein temporärer Ordner.');
        try {
            $z = new \ZipArchive();
            if ($z->open($tmp, \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('ZIP nicht anlegbar.');
            foreach (self::PLUGIN_DATEIEN as $f) $z->addFile($quelle . '/' . $f, self::PLUGIN . '/' . $f);
            $z->close();
            return (string)file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Plugin in WordPress aktuell halten (ab Plugin 0.5.0): meldet WordPress eine ältere Version und ist die automatische Aktualisierung dort
     * eingeschaltet, die eigenen Dateien des Plugins schicken (unterschrieben). Ältere Plugins melden keine Version (einmal von Hand ersetzen).
     */
    /** So lange nach einem Versuch, das Plugin von selbst zu erneuern, bis zum nächsten (Sekunden). */
    private const PLUGIN_PAUSE = 6 * 3600;

    /**
     * Neue Fassung des Plugins ohne Zutun einspielen: Dienst „anfragen“ (jede Minute) ruft das auf. Übertragen wird nur, wenn WordPress eine ältere
     * Fassung gemeldet hat und die automatische Aktualisierung dort an ist; je Fassung höchstens ein Versuch in PLUGIN_PAUSE Sekunden.
     * @return string '' = nichts zu tun, sonst das Ergebnis fürs Protokoll
     */
    public static function pluginNachziehen(\PraxisherzModul $k): string {
        if (!self::eingerichtet()) return '';
        $p = self::pluginStand();
        $wp = (string)($p['version'] ?? '');
        $neu = self::pluginVersion();
        if ($wp === '' || ($p['auto'] ?? false) !== true || !version_compare($wp, $neu, '<')) return '';
        [$fuer, $wann] = explode('|', Speicher::wert('plugin_versuch') . '|');
        if ($fuer === $neu && abs(time() - (int)$wann) < self::PLUGIN_PAUSE) return '';
        Speicher::setzen('plugin_versuch', $neu . '|' . time());
        $e = self::uebertragen($k);
        return $e['ok'] && (self::pluginStand()['version'] ?? '') === $neu ? 'auf ' . $neu . ' aktualisiert' : 'Aktualisierung auf ' . $neu . ' gescheitert, neuer Versuch in 6 Stunden';
    }

    /** @return bool true = Plugin wurde eben erneuert */
    public static function pluginPruefen(\PraxisherzModul $k, array $antwort): bool {
        $wp = is_string($antwort['plugin'] ?? null) && preg_match('/^[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}$/D', $antwort['plugin']) ? $antwort['plugin'] : '';
        $auto = ($antwort['auto'] ?? false) === true;
        $neu = self::pluginVersion();
        $stand = ['zeit' => time(), 'version' => $wp, 'auto' => $auto, 'ok' => true, 'meldung' => ''];
        $erneuert = false;
        if ($wp !== '' && $auto && version_compare($wp, $neu, '<')) {
            $dateien = $roh = [];
            foreach (self::PLUGIN_DATEIEN as $f) $roh[$f] = (string)file_get_contents(dirname(__DIR__) . '/wordpress/' . self::PLUGIN . '/' . $f);
            foreach ($roh as $f => $inhalt) $dateien[$f] = base64_encode($inhalt);
            // Unterschrift mit dem Signaturschlüssel dieses Praxisservers: Der Übertragungsschlüssel allein (er steht in WordPress) reicht nicht für Programmcode.
            $signatur = bin2hex(sodium_crypto_sign_detached(self::signaturText($neu, $roh), self::signaturPaar($k)[0]));
            [$ok, $a, $meldung] = self::rest($k, '/?rest_route=/praxisherz/v1/plugin', ['version' => $neu, 'dateien' => $dateien, 'signatur' => $signatur]);
            $stand = $ok ? ['version' => (string)($a['plugin'] ?? $neu), 'aktualisiert' => time(), 'von' => $wp] + $stand : ['ok' => false, 'meldung' => $meldung] + $stand;
            if (!$ok) error_log('homepage: Plugin-Aktualisierung fehlgeschlagen');
            $erneuert = $ok;
        }
        if (($antwort['signatur'] ?? '') === 'anders') {
            $stand = ['ok' => false, 'meldung' => 'WordPress kennt einen anderen Signaturschlüssel (Praxisserver neu aufgesetzt?). Bitte in WordPress unter Einstellungen → Praxisherz-Hinweise „Signaturschlüssel neu lernen“ wählen; bis dahin installiert die Homepage keine neuen Versionen des Plugins von selbst.'] + $stand;
        }
        Speicher::setzen('plugin_wp', (string)json_encode($stand, JSON_UNESCAPED_UNICODE));
        return $erneuert;
    }

    /**
     * Signaturschlüssel dieses Praxisservers für jede Übertragung und für Plugin-Updates (Ed25519); entsteht beim ersten Gebrauch von selbst.
     * Der geheime Teil liegt verschlüsselt (Zweck „plugin-signatur“) im Modul und verlässt den Server nie.
     * @return array{0:string,1:string} geheimer Schlüssel (roh), öffentlicher Schlüssel (64 Hex-Zeichen)
     */
    public static function signaturPaar(\PraxisherzModul $k): array {
        $pub = Speicher::wert('signatur_oeffentlich');
        if (preg_match('/^[0-9a-f]{64}$/D', $pub)) {
            try {
                $geheim = (string)base64_decode($k->entschluesseln(Speicher::wert('signatur_geheim'), 'plugin-signatur'), true);
                if (strlen($geheim) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES && hash_equals($pub, bin2hex(sodium_crypto_sign_publickey_from_secretkey($geheim)))) return [$geheim, $pub];
            } catch (\Throwable) {
                // unlesbar (z. B. Modulschlüssel neu): neues Paar; WordPress meldet dann „anders“
            }
        }
        $paar = sodium_crypto_sign_keypair();
        $geheim = sodium_crypto_sign_secretkey($paar);
        $pub = bin2hex(sodium_crypto_sign_publickey($paar));
        Speicher::setzen('signatur_geheim', $k->verschluesseln(base64_encode($geheim), 'plugin-signatur'));
        Speicher::setzen('signatur_oeffentlich', $pub);
        return [$geheim, $pub];
    }

    /** Text, der unterschrieben wird: Version und Prüfsumme jeder Datei, nach Namen sortiert (gleich praxisherz_hinweise_signatur_text im Plugin; Test). */
    public static function signaturText(string $version, array $inhalt): string {
        ksort($inhalt, SORT_STRING);
        $t = "praxisherz-plugin-v1\n" . $version . "\n";
        foreach ($inhalt as $name => $roh) $t .= $name . ':' . hash('sha256', (string)$roh) . "\n";
        return $t;
    }

    /** Plugin in WordPress laut letzter Übertragung: ['version', 'auto', 'ok', 'meldung', 'aktualisiert'?] oder null. */
    public static function pluginStand(): ?array {
        $s = json_decode(Speicher::wert('plugin_wp'), true);
        return is_array($s) && isset($s['zeit']) ? $s : null;
    }

    /** Dateien des Plugins (wie PRAXISHERZ_HINWEISE_DATEIEN im Plugin; Test prüft beides). */
    public const PLUGIN_DATEIEN = ['praxisherz-hinweise.php', 'hinweise.css', 'hinweise.js', 'oeffnung.js', 'anfrage.js', 'anfrage.css', 'readme.txt'];

    /** Version des mitgelieferten Plugins (aus dessen Kopf). */
    public static function pluginVersion(): string {
        $kopf = (string)file_get_contents(dirname(__DIR__) . '/wordpress/' . self::PLUGIN . '/praxisherz-hinweise.php', false, null, 0, 2000);
        return preg_match('/^\s*\*\s*Version:\s*([0-9][0-9A-Za-z.\-]*)/m', $kopf, $m) ? $m[1] : '';
    }

    /** Einrichtungs-Überblick der Basis. */
    public static function ueberblick(): array {
        $stand = self::stand();
        $verbunden = self::eingerichtet() && $stand && $stand['ok'];
        return [
            ['title' => 'WordPress-Homepage verbunden', 'state' => $verbunden ? 'done' : (self::eingerichtet() ? 'error' : 'open'),
             'hint' => $verbunden ? 'Mitteilungen gehen an ' . self::adresse() . '.' : (self::eingerichtet() ? ($stand['meldung'] ?? 'Noch nicht übertragen.') : 'Plugin „Praxisherz-Hinweise“ in WordPress installieren und den Schlüssel hier eintragen.'),
             'link' => '/homepage/einrichtung#verbindung'],
        ];
    }
}
