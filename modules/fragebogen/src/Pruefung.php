<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Echtheitsprüfung des Briefkastens: Der Praxisserver ruft die öffentlichen Seiten und Skripte des Briefkastens wie ein Patient ab
 * und vergleicht sie mit den Soll-Prüfsummen aus briefkasten-soll.json (erzeugt von scripts/briefkasten-soll.py). Hintergrund: Die
 * Verschlüsselung geschieht im Browser des Patienten mit Skripten, die der Webspace ausliefert; wer den Webspace übernimmt, könnte
 * dort manipulierte Skripte ausliefern. Das ist ein Frühwarnsystem, kein Beweis: Ein Angreifer könnte dem Praxisserver die echten
 * Dateien zeigen und Patienten andere (deshalb zufällige Zeitpunkte, wechselnde Browserkennung und, wo es sie gibt, Adressen wirklich offener Einladungen).
 * Ein Alarm verschwindet nie von selbst: Eine Störung oder eine unbekannte Fassung löscht ihn nicht, und auch nach einer Prüfung ohne Befund bleibt ein Hinweis, bis ein Admin
 * ihn bestätigt.
 * Es werden nie Patientendaten übertragen; die Prüfung liest nur öffentliche Dateien.
 */
final class Pruefung {
    /** Nur diese Dateien darf eine Seite des Briefkastens laden. */
    public const SKRIPTE = ['formular.js', 'bewertung.js', 'tablet.js', 'daten.js', 'pq.js', 'abmelden.js'];
    public const STILE = ['formular.css', 'tablet.css', 'daten.css'];
    public const ABSTAND_MIN = 1200;   // Sekunden bis zur nächsten Prüfung (zufällig dazwischen)
    public const ABSTAND_MAX = 5400;
    public const UNBEKANNT_FRIST = 86400;  // so lange darf eine unbekannte Fassung gelb bleiben (Briefkasten vor dem Modul aktualisiert), danach rot
    public const FEHLER_FRIST = 6 * 3600;  // so lange darf die Prüfung scheitern, bevor sie sich meldet
    /** Ab dieser Fassung baut der Briefkasten seine Seiten genau wie vorlage(): verglichen wird Zeichen für Zeichen. */
    public const GENAU_AB = '0.1.0-beta.22';
    /** Content-Security-Policy der Seiten (neueste zuerst; die zweite gilt bis Briefkasten 0.1.0-beta.33); gleich halten mit REGEL in briefkasten/public/index.php. */
    public const REGELN = [self::REGEL_ALT . "; worker-src 'none'; require-trusted-types-for 'script'; trusted-types 'none'", self::REGEL_ALT];
    private const REGEL_ALT = "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self' data: blob:; form-action 'none'; frame-ancestors 'none'; base-uri 'none'";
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

    /** Gemerkter Alarm oder null. vorbei = seit wann die Prüfung wieder ohne Befund ist (0 = noch nicht). @return array{zeit:int,vorbei:int,meldung:string,abweichend:list<string>}|null */
    public static function alarm(): ?array {
        $a = json_decode(Speicher::wert('bk_pruefung_alarm'), true);
        return is_array($a) && isset($a['zeit']) ? $a + ['vorbei' => 0, 'meldung' => '', 'abweichend' => []] : null;
    }

    /** Ist ein veränderter Briefkasten festgestellt (und seither keine Prüfung ohne Befund)? */
    public static function veraendert(): bool {
        $a = self::alarm();
        return Postfach::eingerichtet() && $a !== null && $a['vorbei'] === 0;
    }

    /** Greift die freiwillige Sperre neuer Einladungen? Auch, wenn die Dateien schon länger nicht vergleichbar sind. */
    public static function sperrt(?int $jetzt = null): bool { return self::veraendert() || self::seit('unbekannt', $jetzt) >= self::UNBEKANNT_FRIST; }

    /** Sekunden, seit denen jede Prüfung so ausgeht (unbekannt | fehler); 0 = zuletzt nicht. */
    private static function seit(string $was, ?int $jetzt = null): int {
        $s = (int)Speicher::wert('bk_pruefung_' . $was);
        return Postfach::eingerichtet() && $s > 0 ? max(1, ($jetzt ?? time()) - $s) : 0;
    }

    /** Hinweis für das Team oder null. @return array{titel:string,text:string,stufe:string}|null */
    public static function hinweis(?int $jetzt = null): ?array {
        if (!Postfach::eingerichtet()) return null;
        $a = self::alarm();
        if (self::veraendert()) return ['titel' => 'Briefkasten verändert!', 'text' => 'Die Dateien auf dem Webspace stimmen nicht mit der Version überein (' . mb_substr(implode(', ', $a['abweichend']), 0, 160) . '). Bitte den Webspace prüfen.', 'stufe' => 'err'];
        $u = self::seit('unbekannt', $jetzt);
        if ($u > 0) return ['titel' => 'Briefkasten nicht vergleichbar', 'text' => 'Seine Fassung ist hier nicht bekannt. Bitte Praxisherz aktualisieren. Haben Sie den Briefkasten nicht selbst aktualisiert, prüfen Sie den Webspace.', 'stufe' => $u >= self::UNBEKANNT_FRIST ? 'err' : 'warn'];
        if ($a !== null) return ['titel' => 'Briefkasten war verändert', 'text' => 'Die letzte Prüfung war wieder in Ordnung. Bitte klären, woher die Änderung kam, und in den Einstellungen bestätigen.', 'stufe' => 'warn'];
        if (self::seit('fehler', $jetzt) >= self::FEHLER_FRIST && (Postfach::stand()['ok'] ?? false)) return ['titel' => 'Briefkasten nicht geprüft', 'text' => 'Die Prüfung auf Veränderung klappt seit Stunden nicht.', 'stufe' => 'warn'];
        return null;
    }

    /** Ein Admin hat den Webspace geprüft: Alarm beenden (die nächste Prüfung schlägt neu an, wenn noch etwas abweicht). */
    public static function bestaetigen(): void { foreach (['alarm', 'fassung'] as $n) Speicher::setzen('bk_pruefung_' . $n, ''); }

    /** Anderer Briefkasten: Die bisherigen Ergebnisse sagen nichts über ihn. */
    public static function vergessen(): void { foreach (['', '_alarm', '_fassung', '_unbekannt', '_fehler', '_naechste'] as $n) Speicher::setzen('bk_pruefung' . $n, ''); }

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
        $alarm = self::alarm();
        if ($e['stufe'] === 'abweichung') $alarm = ['zeit' => (int)($alarm['zeit'] ?? $jetzt), 'vorbei' => 0, 'meldung' => $e['meldung'], 'abweichend' => $e['abweichend']];
        elseif ($e['stufe'] === 'ok' && $alarm !== null && $alarm['vorbei'] === 0) $alarm['vorbei'] = $jetzt;
        Speicher::setzen('bk_pruefung_alarm', $alarm !== null ? (string)json_encode($alarm, JSON_UNESCAPED_UNICODE) : '');
        // Eine Störung zwischendurch setzt die Frist einer unbekannten Fassung nicht zurück.
        if ($e['stufe'] !== 'fehler') Speicher::setzen('bk_pruefung_unbekannt', $e['stufe'] === 'unbekannt' ? (Speicher::wert('bk_pruefung_unbekannt') ?: (string)$jetzt) : '');
        Speicher::setzen('bk_pruefung_fehler', $e['stufe'] === 'fehler' ? (Speicher::wert('bk_pruefung_fehler') ?: (string)$jetzt) : '');
        if ($e['stufe'] === 'ok') Speicher::setzen('bk_pruefung_fassung', $e['version']);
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
        // Eine wirklich offene Einladung, ein wirkliches Tablet und ein wirklicher fester Link, wenn es sie gibt: Erfundene Kennungen könnte der Webspace erkennen. Der Aufruf der Seite ändert dort nichts.
        $echt = static fn(string $sql): string => (string)Speicher::pdo()->query($sql)->fetchColumn();
        $kennungen = ['f' => $echt("SELECT id FROM einladungen WHERE status = 'offen' AND vertretung <> '" . Daten::MARKE . "' ORDER BY RANDOM() LIMIT 1") ?: substr($zufall(), 0, 22), 'b' => '',
            't' => $echt('SELECT id FROM tablets ORDER BY RANDOM() LIMIT 1') ?: substr($zufall(), 0, 22)];
        $abweichend = [];
        $dateien = [];   // Pfad → Name
        $versionen = [];
        // „Stimmen Ihre Daten?“ (Tablet) gibt es erst in neueren Fassungen des Briefkastens: der letzte Abgleich sagt, ob sie da ist.
        if (Daten::moeglich()) $kennungen['d'] = substr($zufall(), 0, 22);
        if (FesteLinks::moeglich()) $kennungen['n'] = array_column(array_filter(FesteLinks::liste(), static fn($l) => (bool)$l['aktiv']), 'name')[0] ?? bin2hex(random_bytes(6));
        // Abmeldeseite der Erinnerungen: ab der Fassung, zu der es eine Prüfsumme gibt
        if (isset((self::soll()[Postfach::fassung()] ?? [])['abmelden.js'])) $kennungen['a'] = substr($zufall(), 0, 22);
        // Zeigt die Subdomain auf den Ordner über „public“, stehen Dateien im Netz, die niemanden etwas angehen. „VERSION“ liegt dort und ist sonst nie abrufbar.
        foreach (array_unique([$ordner, (string)preg_replace('#/public$#D', '', $ordner)]) as $o) {
            $a = self::holen($ursprung . $o . '/VERSION', $kennung, 4096);
            if ($a !== null && $a['code'] === 200 && preg_match('/^\d+\.\d+\.\d+[A-Za-z0-9.-]{0,20}\s*$/D', $a['text'])) $abweichend[] = 'Ordner des Briefkastens offen im Internet (die Subdomain muss auf „briefkasten/public“ zeigen)';
        }
        $stoerung = '';
        $geholt = [];
        foreach ($kennungen as $art => $id) {
            $a = self::holen($basis . '/' . $art . ($id !== '' ? '/' . $id : ''), $kennung, self::SEITE_MAX);
            if ($a === null || $a['code'] !== 200) { $stoerung = 'Der Briefkasten ist für die Prüfung nicht erreichbar' . ($a ? ' (Antwort ' . $a['code'] . ')' : '') . '.'; continue; }
            $geholt[$art] = $a;
            $x = self::seite($a, $ordner, $art);
            foreach ($x['fehler'] as $f) $abweichend[] = $f;
            foreach ($x['dateien'] as $p => $n) $dateien[$p] = $n;
            foreach ($x['versionen'] as $v) $versionen[$v] = true;
        }
        $version = count($versionen) === 1 ? (string)array_key_first($versionen) : '';
        if (count($versionen) > 1) $abweichend[] = 'Versionsangaben der Seiten widersprechen sich';
        $soll = self::soll()[$version] ?? null;
        if ($abweichend === [] && $soll === null) {
            if ($stoerung !== '') return self::ergebnis('fehler', $stoerung, $version);
            return self::ergebnis('unbekannt', 'Die Version ' . ($version !== '' ? $version : '(ohne Angabe)') . ' des Briefkastens kennt dieses Modul nicht – die Dateien können nicht verglichen werden. '
                . 'Bitte Briefkasten und Praxisherz auf einen zusammenpassenden Stand bringen.', $version);
        }
        if ($soll !== null) {
            $zuletzt = Speicher::wert('bk_pruefung_fassung');
            if ($zuletzt !== '' && version_compare($version, $zuletzt, '<')) $abweichend[] = 'ältere Fassung als zuvor (' . $zuletzt . ')';
            if (version_compare($version, self::GENAU_AB, '>=')) {
                foreach ($geholt as $art => $a) {
                    if (!hash_equals(self::vorlage($art, $pfad, $ordner, $version, $kennungen[$art]), $a['text'])) $abweichend[] = 'Text der Seite ' . $art;
                    if (!in_array(trim((string)($a['kopf']['content-security-policy'] ?? '')), self::REGELN, true)) $abweichend[] = 'Sicherheitsregel (Seite ' . $art . ')';
                }
            }
            foreach ($dateien as $p => $n) {
                $a = self::holen($ursprung . $p, $kennung, self::DATEI_MAX);
                // Kurz nicht erreichbar oder überlastet ist eine Störung, eine fehlende Datei nicht.
                if ($a === null || $a['code'] >= 500 || $a['code'] === 429) { $stoerung = $n . ' ist für die Prüfung gerade nicht abrufbar.'; continue; }
                if ($a['code'] !== 200) { $abweichend[] = $n . ' nicht abrufbar'; continue; }
                if (!isset($soll[$n]) || !hash_equals($soll[$n], hash('sha256', $a['text']))) $abweichend[] = $n;
            }
        }
        $abweichend = array_values(array_unique($abweichend));
        if ($abweichend !== []) {
            return self::ergebnis('abweichung', 'Der Briefkasten liefert Dateien aus, die nicht zur Version ' . $version . ' passen: ' . implode(', ', $abweichend) . '.', $version, $abweichend);
        }
        if ($stoerung !== '') return self::ergebnis('fehler', $stoerung, $version);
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
        // Diese Regeln gingen den oben genannten vor, der Briefkasten schickt sie nie.
        foreach (['script-src-elem', 'script-src-attr', 'style-src-elem', 'style-src-attr', 'frame-src', 'child-src'] as $n) if (isset($dirs[$n])) $f[] = 'Sicherheitsregel ' . $n . ' (Seite ' . $art . ')';
        foreach (['refresh', 'link', 'service-worker-allowed'] as $n) if (isset($a['kopf'][$n])) $f[] = 'unerwartete Kopfzeile ' . $n . ' (Seite ' . $art . ')';
        // Die Fußzeile mit Datenschutz und Impressum (Briefkasten ab 0.1.0-beta.16) ist die einzige erlaubte Stelle mit Links – und nur genau mit den
        // hier eingestellten Adressen. Jeder andere Link bleibt eine Abweichung.
        $html = str_replace(self::fuss(self::rechtliches()), '', $a['text']);
        $roh = strtolower($html);
        foreach (['<iframe', '<object', '<embed', '<form', '<base', '<img', '<svg', 'javascript:', 'http-equiv', 'srcdoc', 'data:text'] as $verboten) {
            if (str_contains($roh, $verboten)) $f[] = 'unerwartetes Element „' . trim($verboten, '<') . '“ (Seite ' . $art . ')';
        }
        if (preg_match('/<a[\s\/>]/', $roh)) $f[] = 'unerwartetes Element „a“ (Seite ' . $art . ')';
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

    /** Adressen der Fußzeile, wie sie zuletzt an den Briefkasten gingen (eine Änderung gilt dort erst nach dem nächsten Abgleich). */
    private static function rechtliches(): array {
        $r = json_decode(Speicher::wert('bk_fuss'), true);
        return is_array($r) ? $r : Postfach::rechtliches();
    }

    /** Eine Seite genau so, wie der Briefkasten sie ab GENAU_AB baut (briefkasten/public/index.php; gleich halten, der Test vergleicht mit dem echten). */
    public static function vorlage(string $art, string $basisPfad, string $ordner, string $version, string $id): string {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $datei = static fn(string $n): string => str_ends_with($n, '.css') ? '<link rel="stylesheet" href="' . $h($ordner) . '/' . $n . '?v=' . $h($version) . '">' : '<script src="' . $h($ordner) . '/' . $n . '?v=' . $h($version) . '" defer></script>';
        $fuss = self::fuss(self::rechtliches());
        $ohne = '<noscript><p class="fehler">Bitte JavaScript einschalten';
        $laden = '</p></noscript><p class="laden">Wird geladen …</p></main>';
        $ihre = ': Ihre Angaben werden auf Ihrem Gerät verschlüsselt, bevor sie gesendet werden.';
        $main = static fn(string $m, string $daten = '', bool $live = true): string => '<main id="' . $m . '" data-basis="' . $h($basisPfad) . '"' . $daten . ($live ? ' aria-live="polite"' : '') . '>';
        [$titel, $dateien, $klasse, $text] = match ($art) {
            'f' => ['Fragebogen', ['formular.css', 'pq.js', 'formular.js'], null, $main('fb', ' data-id="' . $h($id) . '"') . $ohne . $ihre . $laden . $fuss],
            'n' => ['Fragebogen', ['formular.css', 'pq.js', 'formular.js'], 'fest', $main('fb', ' data-name="' . $h($id) . '"') . $ohne . $ihre . $laden . $fuss],
            'b' => ['Bewertung', ['formular.css', 'tablet.css', 'pq.js', 'formular.js', 'bewertung.js'], 'bewertung', $main('bw') . $ohne . ': Ihre Bewertung wird auf Ihrem Gerät verschlüsselt, bevor sie gesendet wird.' . $laden . $fuss],
            't' => ['Praxis-Tablet', ['tablet.css', 'tablet.js'], 'tablet', $main('tb', ' data-id="' . $h($id) . '"', false) . $ohne . '.' . $laden . '<footer class="rechtliches">Hinweise zum Datenschutz erhalten Sie an der Anmeldung.</footer>'],
            'd' => ['Stimmen Ihre Daten?', ['formular.css', 'daten.css', 'pq.js', 'formular.js', 'daten.js'], 'daten', $main('dt', ' data-id="' . $h($id) . '"', false) . $ohne . '.' . $laden . $fuss],
            'a' => ['Erinnerungen abbestellen', ['formular.css', 'abmelden.js'], '', $main('ab', ' data-id="' . $h($id) . '"') . $ohne . ' oder rufen Sie uns an.</p></noscript><p class="laden">Einen Moment …</p></main>' . $fuss],
        };
        return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1' . ($klasse !== null ? ',viewport-fit=cover' : '') . '"><meta name="robots" content="noindex,nofollow">'
            . ($klasse !== null ? '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">' : '')
            . '<title>' . $h($titel) . '</title>' . implode('', array_map($datei, $dateien)) . '</head><body' . ($klasse !== null ? ' class="' . $klasse . '"' : '') . '>' . $text . '</body></html>';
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
            CURLOPT_HTTPHEADER => ['Accept-Language: de-DE,de;q=0.9', ...(preg_match('/\.(js|css)\?/', $url, $art) ? ['Accept: ' . ($art[1] === 'js' ? '*/*' : 'text/css,*/*;q=0.1'), 'Sec-Fetch-Dest: ' . ($art[1] === 'js' ? 'script' : 'style'), 'Sec-Fetch-Mode: no-cors', 'Sec-Fetch-Site: same-origin']
                : ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Sec-Fetch-Dest: document', 'Sec-Fetch-Mode: navigate', 'Sec-Fetch-Site: none', 'Sec-Fetch-User: ?1', 'Upgrade-Insecure-Requests: 1'])],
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
