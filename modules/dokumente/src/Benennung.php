<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * Benennungsregeln der Praxis: Wie ein Dokument in Liste, T2med-Akte und Karteieintrag heißt.
 * Vorgabe „{kuerzel} {kurz}: {betreff}“ – z. B. „FA Neurologie: Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1“,
 * „KH REI: Pneumonie“, „APH Kirchberg: starker Husten“. Kürzel je Art, Muster und Abkürzungen (Reichenhall = REI) sind einstellbar.
 * Einstellung in der Tabelle werte (Schlüssel „benennung“).
 */
final class Benennung {
    public const MUSTER = '{kuerzel} {kurz}: {betreff}';
    public const KUERZEL = ['facharzt' => 'FA', 'krankenhaus' => 'KH', 'pflegeheim' => 'APH', 'pflegedienst' => 'PD', 'labor' => 'LAB', 'anfrage' => 'Anfrage', 'werbung' => 'Werbung', 'sonstiges' => ''];
    public const PLATZHALTER = ['kuerzel' => 'Kürzel der Art', 'kurz' => 'Kurzname des Absenders (Fachrichtung, Ort oder Name)', 'betreff' => 'Betreff', 'absender' => 'Absender, ausgeschrieben',
        'art' => 'Art, ausgeschrieben', 'datum' => 'Datum des Dokuments'];
    public const MUSTER_MAX = 120;
    public const KUERZEL_MAX = 12;
    public const ABK_MAX = 60;        // Zeilen
    public const NAME_MAX = 150;
    /** Erfundene Beispiele für die Vorschau in den Einstellungen. */
    public const BEISPIELE = [
        ['art' => 'facharzt', 'kurz' => 'Neurologie', 'absender' => 'Neurologische Praxis Dr. Beispiel', 'betreff' => 'Kontrolle Epilepsie - Levetiracetam erhöht auf 1000mg 1-0-1', 'datum' => '2026-12-08'],
        ['art' => 'krankenhaus', 'kurz' => '', 'absender' => 'Klinikum Beispielstadt, Innere Medizin', 'betreff' => 'Pneumonie', 'datum' => '2026-12-09'],
        ['art' => 'pflegeheim', 'kurz' => 'Am Beispielpark', 'absender' => 'Seniorenheim Am Beispielpark', 'betreff' => 'starker Husten', 'datum' => '2026-12-10'],
        ['art' => 'pflegedienst', 'kurz' => 'Musterpflege', 'absender' => 'Pflegedienst Musterpflege', 'betreff' => 'Bitte um Verordnung Kompressionsstrümpfe', 'datum' => '2026-12-10'],
    ];

    private static ?array $regeln = null;

    public static function leer(): array { return ['an' => true, 'muster' => self::MUSTER, 'kuerzel' => self::KUERZEL, 'abk' => []]; }

    public static function laden(): array {
        if (self::$regeln !== null) return self::$regeln;
        $e = self::leer();
        $d = json_decode(Speicher::wert('benennung', ''), true);
        if (is_array($d)) {
            if (is_bool($d['an'] ?? null)) $e['an'] = $d['an'];
            if (is_string($d['muster'] ?? null) && trim($d['muster']) !== '') $e['muster'] = $d['muster'];
            foreach (self::KUERZEL as $art => $_) if (is_string($d['kuerzel'][$art] ?? null)) $e['kuerzel'][$art] = $d['kuerzel'][$art];
            foreach ((array)($d['abk'] ?? []) as $z) if (is_array($z) && is_string($z[0] ?? null) && is_string($z[1] ?? null)) $e['abk'][] = [$z[0], $z[1]];
        }
        return self::$regeln = $e;
    }

    /** Für Tests und nach dem Speichern. */
    public static function vergessen(): void { self::$regeln = null; }

    private static function zeile(string $s, int $max): string {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f{}]/u', ' ', $s))), 0, $max);
    }

    /** Abkürzungen aus dem Textfeld lesen: je Zeile „Langform = Kurzform“. */
    public static function abkLesen(string $text): array {
        $liste = [];
        foreach (preg_split('/\n/', str_replace("\r", '', $text)) ?: [] as $nr => $z) {
            if (trim($z) === '') continue;
            $t = explode('=', $z, 2);
            $lang = self::zeile($t[0], 60);
            $kurz = self::zeile($t[1] ?? '', 20);
            if (count($t) < 2 || $lang === '' || $kurz === '') throw new \InvalidArgumentException('Abkürzungen, Zeile ' . ($nr + 1) . ': bitte als „Langform = Kurzform“ schreiben, z. B. „Reichenhall = REI“.');
            $liste[] = [$lang, $kurz];
        }
        if (count($liste) > self::ABK_MAX) throw new \InvalidArgumentException('Höchstens ' . self::ABK_MAX . ' Abkürzungen.');
        return $liste;
    }

    public static function abkText(array $abk): string { return implode("\n", array_map(fn($z) => $z[0] . ' = ' . $z[1], $abk)); }

    /** Formular speichern. „vorgabe“ stellt Muster und Kürzel zurück (Abkürzungen bleiben). */
    public static function speichern(array $p): void {
        $e = self::laden();
        $e['an'] = !empty($p['an']);
        if (!empty($p['vorgabe'])) {
            $e['muster'] = self::MUSTER;
            $e['kuerzel'] = self::KUERZEL;
        } else {
            $muster = self::musterPruefen(is_string($p['muster'] ?? null) ? $p['muster'] : '');
            $e['muster'] = $muster;
            foreach (self::KUERZEL as $art => $_) {
                $kz = trim(is_string($p['kz'][$art] ?? null) ? $p['kz'][$art] : '');
                if (!preg_match('/^[\p{L}\p{N} .\/-]{0,' . self::KUERZEL_MAX . '}$/Du', $kz)) throw new \InvalidArgumentException('Kürzel für „' . Dokumente::ARTEN[$art] . '“: höchstens ' . self::KUERZEL_MAX . ' Buchstaben oder Ziffern.');
                $e['kuerzel'][$art] = $kz;
            }
        }
        $e['abk'] = self::abkLesen(is_string($p['abk'] ?? null) ? $p['abk'] : '');
        Speicher::setzen('benennung', (string)json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::vergessen();
    }

    public static function musterPruefen(string $muster): string {
        $muster = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/u', ' ', $muster)));
        if ($muster === '') return self::MUSTER;
        if (mb_strlen($muster) > self::MUSTER_MAX) throw new \InvalidArgumentException('Muster: höchstens ' . self::MUSTER_MAX . ' Zeichen.');
        preg_match_all('/\{([^{}]*)\}/u', $muster, $m);
        foreach ($m[1] as $name) if (!isset(self::PLATZHALTER[$name])) throw new \InvalidArgumentException('Muster: „{' . $name . '}“ gibt es nicht. Möglich sind: {' . implode('}, {', array_keys(self::PLATZHALTER)) . '}.');
        if (!$m[1] || str_contains((string)preg_replace('/\{[a-z]+\}/', '', $muster), '{') || str_contains((string)preg_replace('/\{[a-z]+\}/', '', $muster), '}'))
            throw new \InvalidArgumentException('Muster: bitte mindestens einen Platzhalter wie {betreff} verwenden und Klammern nur dafür.');
        return $muster;
    }

    /** Kurzname des Absenders nach den Abkürzungen der Praxis: Kommt eine Langform in Kurzname oder Absender vor, gilt ihre Kurzform. */
    public static function kurz(array $d, ?array $regeln = null): string {
        $regeln ??= self::laden();
        $kurz = trim((string)($d['kurz'] ?? ''));
        $absender = trim((string)($d['absender'] ?? ''));
        foreach ([$kurz, $absender] as $wo) {
            if ($wo === '') continue;
            foreach ($regeln['abk'] as [$lang, $ab]) if (mb_stripos($wo, $lang) !== false) return $ab;
        }
        return $kurz !== '' ? $kurz : mb_substr($absender, 0, 40);
    }

    /** Name eines Dokuments nach dem Muster. Leere Teile fallen weg, übrig gebliebene Trennzeichen am Rand auch. */
    public static function name(array $d, ?array $regeln = null): string {
        $regeln ??= self::laden();
        $art = (string)($d['art'] ?? '');
        $werte = ['{kuerzel}' => (string)($regeln['kuerzel'][$art] ?? ''), '{kurz}' => self::kurz($d, $regeln), '{betreff}' => (string)($d['betreff'] ?? ''), '{absender}' => (string)($d['absender'] ?? ''),
            '{art}' => $art === 'sonstiges' ? '' : (Dokumente::ARTEN[$art] ?? ''), '{datum}' => Dokumente::datumText((string)($d['datum'] ?? ''))];
        $werte = array_map(fn($w) => self::zeile($w, 120), $werte);
        $t = trim((string)preg_replace('/\s+/u', ' ', strtr($regeln['muster'], $werte)));
        $t = (string)preg_replace('/\s+([:,;])/u', '$1', $t);
        $t = trim((string)preg_replace('/^[\s:,;–\-\/|]+|[\s:,;–\-\/|]+$/u', '', $t));
        return $t !== '' ? mb_substr($t, 0, self::NAME_MAX) : 'Dokument';
    }
}
