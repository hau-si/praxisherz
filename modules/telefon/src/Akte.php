<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Akteneintrag in T2med zu einem Anliegen. T2med erlaubt das Schreiben nur mit einem Aufruf aus der geöffneten Akte (Zugriffstoken,
 * höchstens 4 Stunden gültig). Ablauf: „Akte öffnen“ am Anliegen (Praxisherz-Agent), dann in T2med in der Funktionsleiste
 * „Akteneintrag aus Telefon“ (Aufruf praxisherz://?aktion=telefon, Starter) → der Browser löst den Code ein (an die Sitzung gebunden),
 * das Modul liest den Patienten zum Kontext und merkt ihn sich für diese Person. Am Anliegen erscheint dann „In die Akte schreiben“,
 * aber nur, wenn Name und (falls bekannt) Geburtsdatum zum Anliegen passen. Token und Patient liegen nur verschlüsselt vor.
 */
final class Akte {
    public const AKTION = 'telefon';
    private const START_GUELTIG = 600;          // Code aus dem Aufruf: 10 Minuten
    public const LADEN_SEKUNDEN = 25;          // so lange wartet das Einlösen auf den Patienten aus T2med
    private const SITZUNG = 3 * 3600;          // Patient aus T2med am Arbeitsplatz merken (Token gilt höchstens 4 Stunden)

    private static function ordner(): string {
        $o = Anlage::$data . '/akte';
        if (!is_dir($o)) mkdir($o, 0700, true);
        return $o;
    }

    private static function dateiSchreiben(string $datei, string $inhalt): void {
        $tmp = $datei . '.neu';
        if (file_put_contents($tmp, $inhalt) !== strlen($inhalt)) throw new \RuntimeException('Datei ließ sich nicht schreiben.');
        chmod($tmp, 0600);
        rename($tmp, $datei);
    }

    private static function aufraeumen(int $jetzt): void {
        foreach (glob(self::ordner() . '/*.json') ?: [] as $f) if (filemtime($f) < $jetzt - self::SITZUNG - 600) @unlink($f);
    }

    /** Aufruf aus T2med über den Starter (Schema praxisherz-telefon): Code anlegen; liefert den Link (#launch=…) für den Browser. */
    public static function starten(array $eingabe, T2med $t2med, \PraxisherzModul $k, string $host, ?int $jetzt = null, string $ziel = 'akte'): array {
        $jetzt ??= time();
        $kontext = (string)($eingabe['context_id'] ?? '');
        $token = (string)($eingabe['oauth_token'] ?? '');
        $url = rtrim((string)($eingabe['fhir_base_url'] ?? ''), '/');
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/D', $kontext)) throw new \InvalidArgumentException('Ungültiger T2med-Kontext.');
        if ($token === '' || strlen($token) > 16000 || preg_match('/\s|\$\{/', $token)) throw new \InvalidArgumentException('T2med hat kein gültiges Zugriffstoken übergeben.');
        if ($t2med->ohneSchluessel()) throw new \InvalidArgumentException(T2med::OHNE_SCHLUESSEL);
        if (!$t2med->erlaubt($url)) throw new \InvalidArgumentException('Die von T2med übergebene FHIR-Adresse ist in Praxisherz nicht freigegeben (Einrichtung → T2med → FHIR-Adresse).');
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        self::aufraeumen($jetzt);
        $code = bin2hex(random_bytes(32));
        $datei = self::ordner() . '/start-' . hash('sha256', $code) . '.json';
        $start = ['kontext' => $kontext, 'basis' => $url, 'token' => $token, 'ziel' => self::ziel($ziel), 'bis' => $jetzt + self::START_GUELTIG];
        self::dateiSchreiben($datei, $k->verschluesseln((string)json_encode($start + ['laedt' => true]), 'akte'));
        // Schneller Start: Antwort an den Starter sofort, den Patienten erst danach aus T2med lesen (der Browser öffnet sich parallel).
        self::nachDerAntwort(static function () use ($t2med, $k, $datei, $start): void {
            try {
                $p = $t2med->patientZumKontext($start['basis'], $start['kontext'], $start['token']);
                \PraxisherzPatienten::neu($p, 'Aufruf aus T2med');      // neue Patientennummer: gleich ins Verzeichnis (Wunsch des Nutzers 23.12.2026)
                $neu = $start + ['patient' => $p];
            } catch (\Throwable $e) {
                $text = $e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Der Patient ließ sich nicht aus T2med laden. Bitte erneut aus T2med öffnen.';
                if (!($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException)) error_log('telefon akte: ' . get_class($e));
                $neu = $start + ['fehler' => mb_substr($text, 0, 1000)];
            }
            if (is_file($datei)) self::dateiSchreiben($datei, $k->verschluesseln((string)json_encode($neu), 'akte'));
        });
        // Direkt ins Modul (spart die Startseite der Basis); „&m=telefon“ braucht die Anmeldeseite der Basis, falls erst angemeldet werden muss.
        return ['url' => 'https://' . $host . ($ziel === 'patient' ? Patientenaufruf::pfad() : tf_basis() . '/') . '#launch=' . $code . '&m=telefon'];
    }

    /** Wohin der Browser nach dem Einlösen geht: akte (Anliegen), sms oder patient (Übersicht des Patienten, Patientenaufruf). */
    private static function ziel(string $ziel): string { return in_array($ziel, ['sms', 'patient'], true) ? $ziel : 'akte'; }

    /** Ziel zu einer Aktion aus T2med (Deep Link und GDT-Gerät). */
    public static function zielZurAktion(string $aktion): string { return [Sms::AKTION => 'sms', Patientenaufruf::AKTION => 'patient'][$aktion] ?? 'akte'; }

    /** Ist GDT für das Telefon eingeschaltet (Einrichtung → T2med → Zugang je Modul)? */
    public static function gdt(\PraxisherzModul $k): bool { return class_exists('PraxisherzGdt') && \PraxisherzGdt::aktiv($k); }

    /**
     * Aufruf aus T2med als GDT-Datei: Patient aus der Datei, Kontext „gdt-…“ ohne Token. Der Akteneintrag geht danach
     * als Ergebnis des Geräts an T2med zurück (schreiben()).
     */
    public static function ausGdt(array $eingabe, \PraxisherzModul $k, string $host, ?int $jetzt = null, string $ziel = 'akte'): array {
        $jetzt ??= time();
        if (!preg_match('/^[A-Za-z0-9.-]{1,100}(:\d{1,5})?$/D', $host)) throw new \InvalidArgumentException('Ungültiger Servername.');
        $g = \PraxisherzGdt::anlegen($k, Anlage::$data, $eingabe, $jetzt);
        $p = $g['patient'];
        self::aufraeumen($jetzt);
        $code = bin2hex(random_bytes(32));
        $start = ['kontext' => $g['kontext'], 'basis' => '', 'token' => '', 'ziel' => self::ziel($ziel), 'bis' => $jetzt + self::START_GUELTIG,
            'patient' => ['id' => '', 'nummer' => $p['nummer'], 'vorname' => $p['vorname'], 'nachname' => $p['nachname'], 'geburt' => $p['geburtsdatum'], 'telefone' => $p['telefon'] !== '' ? [$p['telefon']] : [], 'geschlecht' => (string)$p['geschlecht']]];
        self::dateiSchreiben(self::ordner() . '/start-' . hash('sha256', $code) . '.json', $k->verschluesseln((string)json_encode($start), 'akte'));
        return ['url' => 'https://' . $host . ($ziel === 'patient' ? Patientenaufruf::pfad() : tf_basis() . '/') . '#launch=' . $code . '&m=telefon'];
    }

    /** Unter PHP-FPM nach dem Senden der Antwort ausführen, sonst (Tests, Kommandozeile) sofort. */
    private static function nachDerAntwort(\Closure $laden): void {
        if (PHP_SAPI !== 'fpm-fcgi' || !function_exists('fastcgi_finish_request')) { $laden(); return; }
        register_shutdown_function(static function () use ($laden): void { fastcgi_finish_request(); $laden(); });
    }

    /** Startdatei lesen; wartet (höchstens LADEN_SEKUNDEN), solange der Patient noch aus T2med geladen wird. */
    private static function startLesen(string $datei, \PraxisherzModul $k): ?array {
        $frist = microtime(true) + self::LADEN_SEKUNDEN;
        do {
            $roh = @file_get_contents($datei);
            $s = is_string($roh) ? json_decode($k->entschluesseln(trim($roh), 'akte'), true) : null;
            if (!is_array($s) || empty($s['laedt'])) return is_array($s) ? $s : null;
            usleep(100000);
        } while (microtime(true) < $frist);
        return $s;
    }

    /** Gehört der Code zu einem Aufruf „Akteneintrag aus Telefon“ (und nicht zum Laden des Telefonverzeichnisses)? */
    public static function istStart(string $code): bool {
        return preg_match('/^[0-9a-f]{64}$/D', $code) === 1 && is_file(self::ordner() . '/start-' . hash('sha256', $code) . '.json');
    }

    /** Ziel eines noch nicht eingelösten Codes (akte, sms, patient), ohne ihn zu verbrauchen: Rechte prüfen, bevor der Patient gemerkt wird. */
    public static function startZiel(string $code, \PraxisherzModul $k): string {
        try { $s = json_decode($k->entschluesseln(trim((string)@file_get_contents(self::ordner() . '/start-' . hash('sha256', $code) . '.json')), 'akte'), true); } catch (\Throwable) { $s = null; }
        return self::ziel(is_array($s) ? (string)($s['ziel'] ?? '') : '');
    }

    /** Code einlösen (einmal): Patient zum Kontext aus T2med lesen und für diese Person merken. Liefert den Patienten; $ziel = akte, sms oder patient (wohin der Browser danach geht). */
    public static function einloesen(string $code, T2med $t2med, \PraxisherzModul $k, ?int $jetzt = null, ?string &$ziel = null): array {
        $jetzt ??= time();
        $datei = self::ordner() . '/start-' . hash('sha256', $code) . '.json';
        $s = preg_match('/^[0-9a-f]{64}$/D', $code) ? self::startLesen($datei, $k) : null;
        @unlink($datei);
        if (!is_array($s) || (int)($s['bis'] ?? 0) < $jetzt) throw new \InvalidArgumentException('Der Aufruf aus T2med ist abgelaufen. Bitte in T2med noch einmal klicken.');
        $ziel = self::ziel((string)($s['ziel'] ?? ''));
        if (!empty($s['laedt'])) throw new \RuntimeException('T2med hat den Patienten nicht rechtzeitig geliefert (über ' . self::LADEN_SEKUNDEN . ' Sekunden). Bitte erneut aus T2med öffnen.');
        if (is_string($s['fehler'] ?? null)) throw new \RuntimeException($s['fehler']);
        // Ältere Startdateien (vor dem Update angelegt) haben noch keinen Patienten.
        $p = is_array($s['patient'] ?? null) ? $s['patient'] : $t2med->patientZumKontext((string)$s['basis'], (string)$s['kontext'], (string)$s['token']);
        self::dateiSchreiben(self::benutzerDatei($k->benutzer()), $k->verschluesseln((string)json_encode(['patient' => $p, 'kontext' => $s['kontext'], 'basis' => $s['basis'],
            'token' => $s['token'], 'seit' => $jetzt, 'bis' => $jetzt + self::SITZUNG]), 'akte'));
        return $p;
    }

    /**
     * Arbeitsplatz = dieser Browser (Cookie „tf_platz“, setzt public/index.php): Der Patient gilt nur dort, nicht an einem anderen Browser
     * derselben Person, die dort vielleicht gerade einen anderen Patienten bearbeitet. Ohne Cookie (Kommandozeile, Tests) je Person.
     * Einstellung (nur Admin, Wunsch des Nutzers): MERKEN = platz (Vorgabe) | benutzer (an allen Browsern derselben Person).
     */
    public static string $platz = '';

    public const MERKEN = ['platz' => 'je Arbeitsplatz (Browser)', 'benutzer' => 'je Benutzer (an allen Arbeitsplätzen derselben Person)'];

    public static function merken(): string { return is_file(self::ordner() . '/patient-je-benutzer.an') ? 'benutzer' : 'platz'; }

    public static function merkenSetzen(string $art): void {
        if (!isset(self::MERKEN[$art])) throw new \InvalidArgumentException('Unbekannte Wahl, wo der Patient gemerkt wird.');
        $f = self::ordner() . '/patient-je-benutzer.an';
        if ($art === 'benutzer') { if (!is_file($f)) file_put_contents($f, '1'); } elseif (is_file($f)) unlink($f);
    }

    private static function benutzerDatei(string $login): string {
        $schluessel = self::merken() === 'platz' && preg_match('/^[0-9a-f]{64}$/D', self::$platz) ? 'platz:' . self::$platz : 'akte:' . $login;
        return self::ordner() . '/benutzer-' . hash('sha256', $schluessel) . '.json';
    }

    /** Patient aus einem anderen Modul dieses Tabs übernehmen (PraxisherzUebergabe der Basis), wie ein Aufruf „Akteneintrag aus Telefon“. */
    public static function ausUebergabe(\PraxisherzModul $k, T2med $t2med, string $von, string $code, ?int $jetzt = null): array {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        $d = \PraxisherzUebergabe::lesen($von, 'telefon', $code, $jetzt);
        // Patient kam über GDT in ein anderes Modul: hier als Kontext „gdt-…“ ohne Messauftrag übernehmen.
        if (($d['art'] ?? '') === 'gdt' || \PraxisherzGdt::alsGdt($k, $d)) {
            $g = \PraxisherzGdt::uebernehmen($k, Anlage::$data, $d, $jetzt);
            $q = $g['patient'];
            $p = ['id' => '', 'nummer' => $q['nummer'], 'vorname' => $q['vorname'], 'nachname' => $q['nachname'], 'geburt' => $q['geburtsdatum'], 'telefone' => $q['telefon'] !== '' ? [$q['telefon']] : [], 'geschlecht' => (string)$q['geschlecht']];
            self::dateiSchreiben(self::benutzerDatei($k->benutzer()), $k->verschluesseln((string)json_encode(['patient' => $p, 'kontext' => $g['kontext'], 'basis' => '',
                'token' => '', 'seit' => $jetzt, 'bis' => min($jetzt + self::SITZUNG, $d['bis'])]), 'akte'));
            return $p + ['kontext' => $g['kontext']];
        }
        $basis = rtrim($d['basis'] !== '' && $t2med->erlaubt($d['basis']) ? $d['basis'] : $t2med->basisUrl(), '/');
        $p = $t2med->patientZumKontext($basis, $d['kontext'], $d['token']);
        self::dateiSchreiben(self::benutzerDatei($k->benutzer()), $k->verschluesseln((string)json_encode(['patient' => $p, 'kontext' => $d['kontext'], 'basis' => $basis,
            'token' => $d['token'], 'seit' => $jetzt, 'bis' => min($jetzt + self::SITZUNG, $d['bis'])]), 'akte'));
        return $p;
    }

    /** Patient dieses Arbeitsplatzes an ein anderes Modul weitergeben; nur der gerade gemerkte (gleicher Kontext). */
    public static function uebergeben(\PraxisherzModul $k, string $ziel, string $kontext, ?int $jetzt = null): string {
        $jetzt ??= time();
        if (!class_exists('PraxisherzUebergabe')) throw new \RuntimeException('Dafür muss Praxisherz (Basis) aktualisiert werden.');
        $s = self::aktuell($k, $jetzt);
        if ($s === null || $kontext === '' || !hash_equals((string)$s['kontext'], $kontext)) throw new \InvalidArgumentException('An diesem Arbeitsplatz ist dieser Patient aus T2med nicht mehr geöffnet.');
        return \PraxisherzUebergabe::schreiben('telefon', $ziel, (string)$s['kontext'], (string)$s['token'], (int)$s['bis'], (string)($s['basis'] ?? ''), $jetzt, Anlage::$data, is_array($s['patient'] ?? null) ? $s['patient'] : []);
    }

    /** Patient aus T2med, der an diesem Arbeitsplatz (Browser) zuletzt aufgerufen wurde (noch gültig), sonst null. */
    public static function aktuell(\PraxisherzModul $k, ?int $jetzt = null): ?array {
        $roh = @file_get_contents(self::benutzerDatei($k->benutzer()));
        if (!is_string($roh)) return null;
        try {
            $s = json_decode($k->entschluesseln(trim($roh), 'akte'), true);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($s) || (int)($s['bis'] ?? 0) < ($jetzt ?? time())) { @unlink(self::benutzerDatei($k->benutzer())); return null; }
        return $s;
    }

    public static function vergessen(\PraxisherzModul $k): void { @unlink(self::benutzerDatei($k->benutzer())); }

    /** Passt der Patient aus T2med zum Anliegen? Name gleich (ohne Groß-/Kleinschreibung, Umlaute vereinheitlicht); ist ein Geburtsdatum bekannt, muss es passen. */
    public static function passt(array $v, array $patient): bool {
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        $w = static fn(string $k): string => is_scalar($d[$k] ?? null) && trim((string)$d[$k]) !== 'unbekannt' ? trim((string)$d[$k]) : '';
        if ($w('nachname') === '') return false;
        $norm = static fn(string $s): string => (string)preg_replace('/[^a-z]/', '', Verzeichnis::suchname('', $s));
        if ($norm($w('nachname')) !== $norm((string)$patient['nachname'])) return false;
        if ($w('vorname') !== '' && $norm($w('vorname')) !== $norm((string)$patient['vorname'])) return false;
        $geb = Verzeichnis::datum($w('geburtsdatum'));
        return $geb === '' || $geb === (string)$patient['geburt'];
    }

    /**
     * Passt der Patient aus T2med zum Anliegen? Hat jemand den Patienten von Hand gewählt (Vorgaenge::gewaehlt), entscheidet die Patientennummer;
     * sonst wie passt() Name und Geburtsdatum.
     */
    public static function passtZu(array $v, array $patient, ?array $gewaehlt): bool {
        if ($gewaehlt === null) return self::passt($v, $patient);
        $a = ltrim(trim((string)($gewaehlt['nummer'] ?? '')), '0');
        $b = ltrim(trim((string)($patient['nummer'] ?? '')), '0');
        return $b === '' ? self::passt($v, $patient) : $a !== '' && $a === $b;
    }

    /** Vorschlag für den Akteneintrag (änderbar): Herkunft, Art und Inhalt des Anliegens. */
    public static function text(array $v): string {
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        $w = static fn(string $k): string => is_scalar($d[$k] ?? null) && !in_array(trim((string)$d[$k]), ['', 'unbekannt'], true) ? trim((string)$d[$k]) : '';
        $quelle = match ($d['quelle'] ?? '') { 'homepage' => 'Online-Anfrage über die Homepage', 'sms' => 'Nachricht an die Praxis', 'kim' => 'Nachricht per KIM', default => 'Anliegen am Telefon' };
        $teile = self::teile($w);
        // Mehrere Anliegen (auch Online-Anfrage mit Rezept und Überweisungen): je Anliegen Art und Inhalt.
        foreach ((array)($d['anliegen_liste'] ?? []) as $i => $a) {
            if (!is_array($a)) continue;
            $wa = static fn(string $k): string => is_scalar($a[$k] ?? null) && !in_array(trim((string)$a[$k]), ['', 'unbekannt'], true) ? trim((string)$a[$k]) : '';
            $innen = self::teile($wa);
            $teile[] = ($i + 1) . '. ' . (Vorgaenge::TYPEN[(string)($a['typ'] ?? '')] ?? 'Anliegen') . ($innen ? ' (' . implode(', ', $innen) . ')' : '');
        }
        $art = Vorgaenge::TYPEN[(string)($v['typ'] ?? '')] ?? 'Anliegen';
        return mb_substr($quelle . ' – ' . $art . ($teile ? ': ' . implode('. ', $teile) : '') . '.', 0, 2000);
    }

    /** Letzter KI-Kommentar einer Art (ki = Zusammenfassung, kitext = Text der Aufnahmen) oder null. */
    public static function kiKommentar(array $v, string $art): ?array {
        $treffer = null;
        foreach ((array)($v['kommentare'] ?? []) as $x) if (is_array($x) && ($x['art'] ?? '') === $art) $treffer = $x;
        return $treffer;
    }

    /**
     * Bausteine des Akteneintrags zum Auswählen (Entwurf B, Wunsch des Nutzers 10.12.2026): kopf (immer), ki (Zusammenfassung),
     * text (Transkription: Angaben zum Anliegen, mit dem KI-Text der Aufnahmen, sonst dem Text von Whisper), erledigt (von wem, wann).
     * Leere Bausteine fehlen. Name, Geburtsdatum und Nummern stehen nie darin (die Akte gehört ja zum Patienten).
     */
    public static function bausteine(array $v, ?string $vorschauName = null, ?int $jetzt = null): array {
        $d = is_array($v['daten'] ?? null) ? $v['daten'] : [];
        $zeit = '';
        try { $zeit = (new \DateTimeImmutable((string)($v['zeit'] ?? '')))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i'); } catch (\Exception) {}
        $quelle = match ($d['quelle'] ?? '') { 'homepage' => 'Online-Anfrage', 'hand' => 'Aufgeschrieben', 'sms' => 'Eingegangen', 'kim' => 'Eingegangen', default => 'Telefon' };
        $out = ['kopf' => trim($quelle . ' ' . $zeit) . ' – ' . Vorgaenge::typText($v)];
        $ki = self::kiKommentar($v, 'ki');
        if ($ki !== null && trim((string)$ki['text']) !== '') $out['ki'] = 'Zusammenfassung: ' . preg_replace('/\s*\n\s*/', ' ', trim(Ki::ohneMarkdown((string)$ki['text'])));
        $kitext = (array)(self::kiKommentar($v, 'kitext')['dateien'] ?? []);
        foreach ((array)($d['_kienzlefon']['audio'] ?? []) as $a) {
            $datei = is_array($a) ? (string)($a['datei'] ?? '') : '';
            $feld = is_array($a) ? (string)($a['feld'] ?? '') : '';
            if (isset($kitext[$datei]) && in_array($feld, Ki::FELDER, true) && !isset($a['index'])) $d[$feld] = (string)$kitext[$datei];
        }
        $w = static fn(string $k): string => is_scalar($d[$k] ?? null) && !in_array(trim((string)$d[$k]), ['', 'unbekannt', '(Aufnahme anhören)'], true) ? trim((string)$d[$k]) : '';
        $teile = self::teile($w);
        foreach ((array)($d['anliegen_liste'] ?? []) as $i => $a) {
            if (!is_array($a)) continue;
            $wa = static fn(string $k): string => is_scalar($a[$k] ?? null) && !in_array(trim((string)$a[$k]), ['', 'unbekannt'], true) ? trim((string)$a[$k]) : '';
            $innen = self::teile($wa);
            $teile[] = ($i + 1) . '. ' . (Vorgaenge::TYPEN[(string)($a['typ'] ?? '')] ?? 'Anliegen') . ($innen ? ' (' . implode(', ', $innen) . ')' : '');
        }
        if ($teile) $out['text'] = implode("\n", $teile);
        $e = $v['stand']['erledigt'] ?? null;
        if (is_array($e)) {
            $wann = (new \DateTimeImmutable('@' . (int)($e['zeit'] ?? 0)))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i');
            $out['erledigt'] = 'Erledigt von ' . (string)($e['name'] ?? '') . ', ' . $wann;
        } elseif ($vorschauName !== null && trim($vorschauName) !== '') {
            // noch offen: Vorschau für „In die Akte schreiben und erledigt“ (ein Klick statt erst „Erledigt“, dann schreiben)
            $wann = (new \DateTimeImmutable('@' . ($jetzt ?? time())))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i');
            $out['erledigt'] = 'Erledigt von ' . trim($vorschauName) . ', ' . $wann;
        }
        return array_map(fn($x) => mb_substr((string)$x, 0, 1500), $out);
    }

    /** Eintrag aus den gewählten Bausteinen (Vorgabe: Zusammenfassung, sonst Transkription; Erledigt, wenn vermerkt). */
    public static function zusammensetzen(array $bausteine, ?array $wahl = null): string {
        $wahl ??= [isset($bausteine['ki']) ? 'ki' : 'text', 'erledigt'];
        $zeilen = [$bausteine['kopf']];
        foreach (['ki', 'text', 'erledigt'] as $b) if (in_array($b, $wahl, true) && isset($bausteine[$b])) $zeilen[] = $bausteine[$b];
        return mb_substr(implode("\n", $zeilen), 0, 2000);
    }

    /** Inhalt eines Anliegens als kurze Teile (Medikamente, Überweisung, Grund, Anliegen, Abgabe). @param callable(string):string $w */
    private static function teile(callable $w): array {
        $teile = [];
        if ($w('medikamente') !== '') $teile[] = 'Medikamente: ' . implode('; ', array_filter(array_map('trim', preg_split('/\n+/', $w('medikamente')) ?: [])));
        if ($w('fachrichtung') !== '') $teile[] = 'Überweisung zu: ' . $w('fachrichtung');
        foreach (['grund' => 'Grund', 'anliegen' => 'Anliegen', 'abgabe' => 'Abgabe'] as $f => $l) if ($w($f) !== '') $teile[] = $l . ': ' . preg_replace('/\s*\n\s*/', ' ', $w($f));
        return $teile;
    }

    /**
     * Darf das Telefon ohne Aufruf aus der Akte eintragen? Geschaltet wird nur in der Basis (Einrichtung → T2med → Zugang je Modul, mit Datum der
     * Freigabe): genau dann, wenn sie diesem Modul einen Zugang gibt (PraxisherzModul::t2medZugang). Einen eigenen Schalter gibt es nicht mehr.
     */
    public static function ohneAkteAn(\PraxisherzModul $k): bool { return method_exists($k, 't2medZugang') && $k->t2medZugang(60) !== null; }

    /** Seite der Basis, auf der der Weg des Telefons zu T2med gewählt wird. */
    public const ZUGANG_SEITE = '/verwaltung/t2med?reiter=zugang#zugang-telefon';

    /**
     * Patient für den Eintrag ohne Aufruf aus der Akte: genau ein sicherer Treffer im Telefonbuch (zwei Merkmale), der zugleich nach
     * Name und Geburtsdatum zum Anliegen passt (passt()) und Patientennummer und Geburtsdatum hat; sonst null. Nie aus Angaben des Browsers.
     * Hat jemand den Patienten von Hand gewählt (im Stand gespeichert, Vorgaenge::gewaehlt), gilt dieser, wenn er Nummer und Geburtsdatum hat.
     * @param list<array> $treffer Verzeichnis::passende(…) zu diesem Anliegen
     */
    public static function ohneAkteTreffer(array $v, array $treffer, ?array $gewaehlt = null): ?array {
        if ($gewaehlt !== null) {
            return preg_match('/^0*[1-9][0-9]{0,11}$/D', trim((string)($gewaehlt['nummer'] ?? ''))) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($gewaehlt['geburt'] ?? '')) ? $gewaehlt : null;
        }
        $sicher = array_values(array_filter($treffer, fn($p) => !empty($p['sicher'])));
        if (count($sicher) !== 1 || ($treffer[0] ?? null) !== $sicher[0]) return null;
        $p = $sicher[0];
        if (!preg_match('/^0*[1-9][0-9]{0,11}$/D', trim((string)($p['nummer'] ?? ''))) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($p['geburt'] ?? ''))) return null;
        if (Verzeichnis::datum(is_scalar($v['daten']['geburtsdatum'] ?? null) ? (string)$v['daten']['geburtsdatum'] : '') === '' && !isset($p['gruende']['nummer'])) return null;
        return self::passt($v, $p) ? $p : null;
    }

    /**
     * Eintrag ohne Aufruf aus der Akte: Patient aus dem Telefonbuch (ohneAkteTreffer, auf dem Server neu ermittelt), Kontext über die Anmeldung
     * der Basis (PraxisherzFhir::kontextOhneAkte: Suche nach Name und Geburtsdatum, nur genau ein Treffer mit derselben Patientennummer).
     */
    public static function schreibenOhneAkte(\PraxisherzModul $k, T2med $t2med, string $id, array $v, array $treffer, string $nummer, string $text, string $kuerzel, ?int $jetzt = null, ?array $gewaehlt = null): void {
        $jetzt ??= time();
        if (!self::gdt($k) && !self::ohneAkteAn($k)) throw new \InvalidArgumentException('Ohne geöffnete Akte darf das Telefon nicht eintragen. Bitte die Akte in T2med öffnen – oder ein Admin schaltet es beim Zugang zu T2med ein.');
        $p = self::ohneAkteTreffer($v, $treffer, $gewaehlt);
        if ($p === null || ltrim(trim((string)$p['nummer']), '0') !== ltrim(trim($nummer), '0'))
            throw new \InvalidArgumentException('Der Patient ist im Verzeichnis nicht eindeutig. Bitte die Akte in T2med öffnen und „SMS an Patienten“ klicken.');
        self::inDieAkte($k, $t2med, $id, $kuerzel, self::eintragText($text), $jetzt, ['basis' => '',
            'patient' => ['nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'geburtsdatum' => (string)$p['geburt'], 'nummer' => (string)$p['nummer']]]);
    }

    /**
     * Akteneintrag über die Kette der Basis (\PraxisherzRueckweg): Aufruf aus T2med, sonst Device Flow, sonst GDT – ohne GDT-Auftrag nur an den
     * PC dieses Browsers (Wunsch des Nutzers 16.12.2026). Der Weg steht danach im Verlauf des Anliegens.
     */
    private static function inDieAkte(\PraxisherzModul $k, T2med $t2med, string $id, string $kuerzel, string $text, int $jetzt, array $a): void {
        $marke = Vorgaenge::akteMarke($id);
        if ($marke->steht('Akteneintrag')) {        // geschrieben, aber vor dem Vermerk abgebrochen
            Vorgaenge::akteVermerken($k, $id, $jetzt);
            throw new \InvalidArgumentException('Der Eintrag von vorhin steht schon in T2med und ist jetzt hier vermerkt.');
        }
        $basis = (string)$a['basis'];           // '' = Adresse der Basis, erst beim Schreiben gelesen: Ist nur GDT an, gibt es keine
        try { $r = \PraxisherzRueckweg::ablegen($k, $a + ['marke' => $marke, 'fhir' => $t2med, 'daten' => Anlage::$data, 'aktion' => Sms::AKTION, 'titel' => 'Telefon', 'jetzt' => $jetzt,
            'platz' => static fn(): string => \PraxisherzGdt::platzHier($k),
            'teile' => [['name' => 'Akteneintrag', 'gdt' => ['text' => $text], 'fhir' => static fn($f, string $kontext, string $token) => $f->eintragSchreiben($basis !== '' ? $basis : $f->basisUrl(), $kontext, $token, $kuerzel, $text, $jetzt)]]]); }
        catch (\Throwable $e) {
            if ($e->getMessage() === \PraxisherzMarke::LAEUFT || !$marke->abgebrochen($jetzt)) throw $e;
            throw $e instanceof \RuntimeException ? $e : new \PraxisherzUnklar(\PraxisherzMarke::HINWEIS);
        }
        Vorgaenge::akteVermerken($k, $id, $jetzt, $r['text']);
    }

    /**
     * „Steht der Eintrag in T2med?“ beantwortet, nachdem jemand dort nachgesehen hat. Ja: am Anliegen vermerkt; Nein: Der Eintrag darf noch einmal geschrieben werden.
     * $kennung = Stand, den die Person gesehen hat (PraxisherzMarke::kennung).
     */
    public static function nachgesehen(\PraxisherzModul $k, string $id, bool $steht, string $kennung, ?int $jetzt = null): void {
        Vorgaenge::akteMarke($id)->beantworten($steht, $kennung, $jetzt);
        if ($steht) Vorgaenge::akteVermerken($k, $id, $jetzt ?? time());
    }

    /** Eintrag schreiben (nur bei passendem Patienten) und am Anliegen festhalten. */
    public static function schreiben(\PraxisherzModul $k, T2med $t2med, string $id, array $v, string $text, string $kuerzel, ?int $jetzt = null, ?array $gewaehlt = null): void {
        $jetzt ??= time();
        $s = self::aktuell($k, $jetzt);
        if ($s === null) throw new \InvalidArgumentException('Kein Patient aus T2med aufgerufen. Bitte die Akte öffnen und in T2med „SMS an Patienten“ klicken.');
        if (!self::passtZu($v, $s['patient'], $gewaehlt)) throw new \InvalidArgumentException($gewaehlt !== null
            ? 'In T2med ist ein anderer Patient geöffnet als der gewählte (Patientennummer). Bitte die richtige Akte öffnen und erneut aufrufen.'
            : 'In T2med ist ein anderer Patient geöffnet (Name oder Geburtsdatum passen nicht). Bitte die richtige Akte öffnen und erneut aufrufen.');
        $p = $s['patient'];
        self::inDieAkte($k, $t2med, $id, $kuerzel, self::eintragText($text), $jetzt, ['kontext' => (string)$s['kontext'], 'token' => (string)$s['token'], 'bis' => (int)$s['bis'], 'basis' => (string)$s['basis'],
            'patient' => ['pid' => (string)($p['id'] ?? ''), 'nummer' => (string)($p['nummer'] ?? ''), 'nachname' => (string)$p['nachname'], 'vorname' => (string)$p['vorname'], 'geburtsdatum' => (string)$p['geburt'], 'geschlecht' => (string)($p['geschlecht'] ?? '')]]);
    }

    private static function eintragText(string $text): string {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || mb_strlen($text) > 2000) throw new \InvalidArgumentException('Der Akteneintrag fehlt oder ist länger als 2000 Zeichen.');
        return $text;
    }
}
