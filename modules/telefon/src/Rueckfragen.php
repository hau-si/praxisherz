<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Rückfragen an Ärztinnen und Ärzte (Entscheidungen des Nutzers 21.12.2026): Kurzantworten zum Antippen, Vertretung bei Abwesenheit und
 * Antworten, die liegen bleiben.
 *  - Kurzantworten gelten für alle und stehen in <daten>/kurzantworten.json (nur die Vorlagen, keine Patientendaten).
 *  - Wer heute abwesend ist, meldet das Modul Personal (Austauschordner personal_telefon, abwesend.json: je Tag nur Anmeldenamen, nie der
 *    Grund). Fragen an Abwesende sieht die eingetragene Vertretung (<daten>/vertretung.json), ohne Eintrag alle mit dem Recht „ruecksprache“.
 *  - Fehlt die Person, die gefragt hat, oder öffnet sie die Antwort zwei Sprechstunden lang nicht, steht das Anliegen für alle unter „Neu“.
 */
final class Rueckfragen {
    public static string $austausch = '/var/spool/praxisherz/austausch/personal_telefon';
    public const KURZ = ['Ja, bitte ausstellen', 'Nein, erst Termin', 'Bitte zurückrufen', 'Ich kümmere mich'];
    public const KURZ_MAX = 8;
    public const KURZ_LANG = 60;
    /** So viele Minuten Sprechzeit darf eine Antwort ungesehen bleiben, bevor alle sie sehen. */
    public const SPRECH_MINUTEN = 120;
    /** So lange (Sekunden) lässt sich eine Antwort zurücknehmen. */
    public const RUECK_FRIST = 120;

    private static function kurzDatei(): string { return Anlage::$data . '/kurzantworten.json'; }
    private static function planDatei(): string { return Anlage::$data . '/vertretung.json'; }

    /** @return list<string> */
    public static function kurz(): array {
        $d = json_decode((string)@file_get_contents(self::kurzDatei()), true);
        return is_array($d) && is_array($d['texte'] ?? null) ? array_slice(array_values(array_filter($d['texte'], fn($t) => is_string($t) && $t !== '')), 0, self::KURZ_MAX) : self::KURZ;
    }

    /** Eine Kurzantwort je Zeile; leeres Feld = Vorgabe. */
    public static function kurzSpeichern(string $text): void {
        $zeilen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $z) {
            $z = trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $z));
            if ($z === '' || in_array($z, $zeilen, true)) continue;
            if (mb_strlen($z) > self::KURZ_LANG) throw new \InvalidArgumentException('Eine Kurzantwort hat höchstens ' . self::KURZ_LANG . ' Zeichen.');
            $zeilen[] = $z;
        }
        if (count($zeilen) > self::KURZ_MAX) throw new \InvalidArgumentException('Höchstens ' . self::KURZ_MAX . ' Kurzantworten.');
        if (!$zeilen) { @unlink(self::kurzDatei()); return; }
        Anlage::atomar(self::kurzDatei(), (string)json_encode(['texte' => $zeilen], JSON_UNESCAPED_UNICODE), 0600);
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

    /** Wer vertritt wen: Anmeldename → Anmeldename der Vertretung. @return array<string,string> */
    public static function plan(): array {
        $p = json_decode((string)@file_get_contents(self::planDatei()), true);
        return array_filter(is_array($p) ? $p : [], fn($v, $k) => is_string($k) && is_string($v) && $v !== '' && $v !== $k, ARRAY_FILTER_USE_BOTH);
    }

    /** Formular: v[<login>] = <login der Vertretung> oder leer; beide müssen Rückfragen beantworten dürfen. */
    public static function planSpeichern(array $v, array $personen): void {
        $aerzte = array_column(Vorgaenge::aerzte($personen), 'name', 'login');
        $plan = [];
        foreach ($v as $wer => $vertritt) {
            if (!is_string($vertritt) || $vertritt === '') continue;
            if (!isset($aerzte[(string)$wer]) || !isset($aerzte[$vertritt])) throw new \InvalidArgumentException('Vertreten können sich nur Personen, die Rückfragen beantworten dürfen.');
            if ((string)$wer === $vertritt) throw new \InvalidArgumentException('Niemand vertritt sich selbst.');
            $plan[(string)$wer] = $vertritt;
        }
        Anlage::atomar(self::planDatei(), (string)json_encode($plan ?: new \stdClass(), JSON_UNESCAPED_UNICODE), 0600);
    }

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
    private static function fenster(string $tag, ?array $p): array {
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
