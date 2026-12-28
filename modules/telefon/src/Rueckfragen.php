<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Rückfragen an Ärztinnen und Ärzte (Entscheidungen des Nutzers 21.12.2026): Kurzantworten zum Antippen, Vertretung bei Abwesenheit und
 * Antworten, die liegen bleiben.
 *  - Kurzantworten gelten für alle und stehen in <daten>/kurzantworten.json (nur die Vorlagen, keine Patientendaten).
 *  - Wer heute abwesend ist, meldet das Modul Personal (Austauschordner personal_telefon, abwesend.json: je Tag nur Anmeldenamen, nie der
 *    Grund). Fragen an Abwesende sieht die Vertretung, ohne Eintrag alle mit dem Recht „ruecksprache“. Wer wen vertritt, steht an einer Stelle in
 *    der Basis (Einrichtung → Benutzer und Gruppen → Vertretung, auch für die Briefe in Dokumente) und kommt mit der Personenliste.
 *  - Fehlt die Person, die gefragt hat, oder öffnet sie die Antwort zwei Sprechstunden lang nicht, steht das Anliegen für alle unter „Neu“.
 */
final class Rueckfragen {
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_telefon';
    public const KURZ = ['Ja, bitte ausstellen', 'Nein, erst Termin', 'Bitte zurückrufen'];
    /** Früher eine Kurzantwort; seit dem 24.12.2026 ein eigener Knopf „Ich rufe selbst an“ – in alten Listen fällt sie weg. */
    private const FRUEHER = 'Ich kümmere mich';
    /** Häufige Fragen: ein Tipp schickt sie an die gewählte Ärztin bzw. den Arzt (änderbar neben den Kurzantworten). */
    public const FRAGEN = ['Rezept ohne Termin ausstellen?', 'Überweisung ohne Termin ausstellen?', 'Termin nötig oder reicht ein Anruf?', 'Möchten Sie selbst zurückrufen?'];
    public const KURZ_MAX = 8;
    public const KURZ_LANG = 60;
    /** So viele Minuten Sprechzeit darf eine Antwort ungesehen bleiben, bevor alle sie sehen. */
    public const SPRECH_MINUTEN = 120;
    /** So lange (Sekunden) lässt sich eine Antwort zurücknehmen. */
    public const RUECK_FRIST = 120;

    private static function kurzDatei(): string { return Anlage::$data . '/kurzantworten.json'; }
    /** @var array<string,string> Anmeldename → Anmeldename der Vertretung (aus der Personenliste der Basis) */
    private static array $plan = [];

    /** @return list<string> */
    private static function texte(string $feld, array $vorgabe): array {
        $d = json_decode((string)@file_get_contents(self::kurzDatei()), true);
        if (!is_array($d) || !is_array($d[$feld] ?? null)) return $vorgabe;
        return array_slice(array_values(array_filter($d[$feld], fn($t) => is_string($t) && $t !== '' && $t !== self::FRUEHER)), 0, self::KURZ_MAX) ?: $vorgabe;
    }
    /** @return list<string> */
    public static function kurz(): array { return self::texte('texte', self::KURZ); }
    /** @return list<string> */
    public static function fragen(): array { return self::texte('fragen', self::FRAGEN); }

    /** Eine Kurzantwort bzw. häufige Frage je Zeile; leeres Feld = Vorgabe. $fragen null = unverändert. */
    public static function kurzSpeichern(string $text, ?string $fragen = null): void {
        $lesen = static function (string $text, string $was): array {
            $zeilen = [];
            foreach (preg_split('/\R/u', $text) ?: [] as $z) {
                $z = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $z));
                if ($z === '' || in_array($z, $zeilen, true)) continue;
                if (mb_strlen($z) > self::KURZ_LANG) throw new \InvalidArgumentException('Eine ' . $was . ' hat höchstens ' . self::KURZ_LANG . ' Zeichen.');
                $zeilen[] = $z;
            }
            if (count($zeilen) > self::KURZ_MAX) throw new \InvalidArgumentException('Höchstens ' . self::KURZ_MAX . ($was === 'Kurzantwort' ? ' Kurzantworten.' : ' häufige Fragen.'));
            return $zeilen;
        };
        $d = json_decode((string)@file_get_contents(self::kurzDatei()), true);
        $neu = ['texte' => $lesen($text, 'Kurzantwort'), 'fragen' => $fragen !== null ? $lesen($fragen, 'häufige Frage') : (array)($d['fragen'] ?? [])];
        $neu = array_filter($neu);
        if (!$neu) { @unlink(self::kurzDatei()); return; }
        Anlage::atomar(self::kurzDatei(), (string)json_encode($neu, JSON_UNESCAPED_UNICODE), 0600);
    }

    // ---- Was folgt aus der Antwort? (Wunsch des Nutzers 24.12.2026: nie die falsche Nachricht) -----------------------------------------
    /**
     * Nächster Schritt nach der letzten Rückfrage eines Anliegens: ''  = nie gefragt; 'ja' | 'termin' | 'rueckruf' aus einer angetippten Kurzantwort; 'frei' = selbst
     * geschrieben, unklar oder noch ohne Antwort – dann entscheidet ein Mensch, und nichts geht mit einem Klick hinaus. Gelesen aus dem Verlauf, nicht aus dem
     * Stand: „Ich übernehme“ räumt die Antwort dort weg, sie gilt aber weiter.
     */
    public static function folge(array $v): string {
        $letzte = null;
        foreach ((array)($v['kommentare'] ?? []) as $x) if (in_array($x['art'] ?? '', ['frage', 'antwort'], true)) $letzte = $x;
        if ($letzte === null) return ($v['stand']['status'] ?? '') === 'ruecksprache' ? 'frei' : '';
        return $letzte['art'] === 'antwort' ? self::folgeAus((string)($letzte['text'] ?? '')) : 'frei';
    }

    public static function folgeAus(string $text): string {
        $text = trim($text);
        if (!in_array($text, [...self::kurz(), ...self::KURZ], true)) return 'frei';
        $t = mb_strtolower($text);
        if (preg_match('/zurückruf|zurückzuruf|anrufen|rückruf/u', $t)) return 'rueckruf';
        if (preg_match('/\btermin|sprechstunde|vorbeikommen/u', $t)) return preg_match('/\b(ohne|kein|nicht)\b.*termin/u', $t) ? 'frei' : 'termin';
        return preg_match('/^ja\b/u', $t) && !preg_match('/\b(aber|nur|erst|nicht|kein|außer|wenn|sobald)/u', $t) ? 'ja' : 'frei';
    }

    // ---- Zuletzt gefragt (je Person) ----------------------------------------------------------------------------------------------------
    private static function zuletztDatei(): string { return Anlage::$data . '/rueckfrage-wahl.json'; }
    public static function zuletzt(string $login): string {
        $d = json_decode((string)@file_get_contents(self::zuletztDatei()), true);
        return is_string($d[$login] ?? null) ? $d[$login] : '';
    }
    public static function zuletztMerken(string $login, string $arzt): void {
        if ($login === '' || self::zuletzt($login) === $arzt) return;
        try {
            Anlage::gesperrt('rueckfrage', static function () use ($login, $arzt): void {
                $d = json_decode((string)@file_get_contents(self::zuletztDatei()), true);
                $d = is_array($d) ? array_slice($d, -200, null, true) : [];
                $d[$login] = $arzt;
                Anlage::atomar(self::zuletztDatei(), (string)json_encode($d, JSON_UNESCAPED_UNICODE), 0600);
            });
        } catch (\Throwable) { /* nur eine Vorwahl */ }
    }

    /** Heute Abwesende laut Modul Personal (ganze Tage). @return array<string,true> Anmeldename => true */
    public static function abwesend(): array {
        $datei = self::$austausch . '/abwesend.json';
        if (!@is_file($datei) || @is_link($datei) || (int)@filesize($datei) > 262144) return [];
        $d = json_decode((string)@file_get_contents($datei), true);
        $heute = Wiedervorlage::heute();
        if (!is_array($d) || (int)($d['format'] ?? 0) !== 1 || !is_array($d['tage'] ?? null) || !is_string($d['bis'] ?? null) || $d['bis'] < $heute) return [];
        $out = [];
        foreach ((array)($d['tage'][$heute] ?? []) as $login) if (is_string($login) && preg_match('/^[A-Za-z0-9._@-]{1,64}$/D', $login)) $out[$login] = true;
        return $out;
    }

    /** Personenliste der Basis übernehmen (index.php). Eine Vertretung, die keine Rückfragen beantworten darf, zählt nicht – sonst sähe niemand die Frage. @param list<array> $personen */
    public static function personen(array $personen): void {
        $darf = array_column(Vorgaenge::aerzte($personen), 'login');
        self::$plan = [];
        foreach ($personen as $p) if (($v = (string)($p['vertretung'] ?? '')) !== '' && $v !== $p['login'] && in_array($v, $darf, true)) self::$plan[(string)$p['login']] = $v;
    }

    /** Wer vertritt wen: Anmeldename → Anmeldename der Vertretung. @return array<string,string> */
    public static function plan(): array { return self::$plan; }

    /** Anwesende Vertretung einer heute abwesenden Person ('' = anwesend, keine eingetragen oder die Vertretung fehlt selbst). */
    public static function vertretung(string $arzt): string {
        $weg = self::abwesend();
        if (!isset($weg[$arzt])) return '';
        $v = self::plan()[$arzt] ?? '';
        return $v !== '' && !isset($weg[$v]) ? $v : '';
    }

    /** Liegt eine Frage an $arzt (auch) bei $login? Ist der Arzt da, nur bei ihm; sonst bei der Vertretung, ohne Vertretung bei allen. */
    public static function sieht(string $login, string $arzt): bool {
        if ($login === '') return false;
        if ($login === $arzt) return true;
        if (!isset(self::abwesend()[$arzt])) return false;
        $v = self::vertretung($arzt);
        return $v === '' || $v === $login;
    }

    /** Minuten Sprechzeit zwischen zwei Zeitpunkten (ohne Paket der Basis: Mo–Fr 8–18 Uhr); hört bei $genug auf zu zählen. */
    public static function sprechMinuten(int $von, int $bis, ?array $paket, int $genug = PHP_INT_MAX): int {
        $n = 0;
        $tz = new \DateTimeZone('Europe/Berlin');
        $tag = (new \DateTimeImmutable('@' . $von))->setTimezone($tz)->setTime(0, 0);
        for ($i = 0; $i < 60 && $tag->getTimestamp() < $bis && $n < $genug; $i++, $tag = $tag->modify('+1 day')) {
            foreach (self::fenster($tag->format('Y-m-d'), $paket) as $f) {
                if (!is_string($f) || !preg_match('/^(\d{1,2}):(\d{2})\s*[-–]\s*(\d{1,2}):(\d{2})$/uD', trim($f), $m)) continue;
                $a = max($von, $tag->setTime((int)$m[1], (int)$m[2])->getTimestamp());
                $b = min($bis, $tag->setTime((int)$m[3], (int)$m[4])->getTimestamp());
                if ($b > $a) $n += intdiv($b - $a, 60);
            }
        }
        return $n;
    }

    /** Sprechzeiten eines Tages laut Paket „zeiten“ der Basis. */
    public static function fenster(string $tag, ?array $p): array {
        if (!Wiedervorlage::offen($tag, $p)) return [];
        if ($p === null) return ['08:00-18:00'];
        foreach ((array)($p['ereignisse'] ?? []) as $e) {
            if (!is_array($e) || (string)($e['von'] ?? '') > $tag || (string)($e['bis'] ?? '') < $tag) continue;
            if (($e['art'] ?? '') === 'sonder' && (array)($e['zeiten'] ?? []) !== []) return (array)$e['zeiten'];
            if (is_array($e['offen'][$tag] ?? null)) return $e['offen'][$tag];
        }
        return (array)($p['woche']['sprech'][['mo', 'di', 'mi', 'do', 'fr', 'sa', 'so'][(int)date('N', (int)strtotime($tag)) - 1]] ?? []);
    }

    /**
     * Soll die Antwort des Arztes für alle unter „Neu“ stehen? Ja, solange sie niemand geöffnet hat und die Person, die gefragt hat, heute
     * fehlt oder sie seit SPRECH_MINUTEN Sprechzeit nicht geöffnet hat.
     */
    public static function fuerAlle(array $stand, ?int $jetzt = null): bool {
        if (($stand['status'] ?? '') !== 'bearbeitung' || !is_array($stand['antwort'] ?? null) || !empty($stand['antwort']['gesehen'])) return false;
        if (isset(self::abwesend()[(string)($stand['bearbeiter'] ?? '')])) return true;
        $zeit = (int)($stand['antwort']['zeit'] ?? 0);
        $jetzt ??= time();
        if ($zeit <= 0 || $jetzt - $zeit < self::SPRECH_MINUTEN * 60) return false;
        try { $paket = Wiedervorlage::paket(function_exists('tf_modul') ? tf_modul() : null); } catch (\Throwable) { $paket = null; }
        return self::sprechMinuten($zeit, $jetzt, $paket, self::SPRECH_MINUTEN) >= self::SPRECH_MINUTEN;
    }
}
