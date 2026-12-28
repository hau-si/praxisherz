<?php
declare(strict_types=1);

namespace PraxisherzSignatur;

/**
 * Datenschutz-Unterschriften gibt es auch im Modul Fragebogen. Damit ein Widerruf in beiden gilt und dort dieselbe Gültigkeitsdauer, tauschen die Module über
 * den Austauschordner fragebogen_signatur zwei kleine Dateien aus: nur Prüfwerte des Patienten und Zeiten (docs/MODUL-SCHNITTSTELLE.md).
 */
final class Datenschutz {
    public static string $austausch = '/var/spool/praxisherz/austausch/fragebogen_signatur';

    /** Gültigkeitsdauer und Widerrufe für den Fragebogen; geschrieben wird nur bei einer Änderung. */
    public static function melden(): void {
        if (!@is_dir(self::$austausch)) return;
        $w = Seite::pdo()->query("SELECT DISTINCT nummer_hash AS nummer, person_hash AS person, widerrufen AS zeit FROM einwilligungen WHERE widerrufen > 0 AND (nummer_hash <> '' OR person_hash <> '')
            ORDER BY widerrufen DESC, nummer_hash LIMIT 2000")->fetchAll();
        $neu = (string)json_encode(['format' => 1, 'monate' => Seite::einwilligungMonate(), 'widerrufe' => array_map(static fn(array $z): array => ['zeit' => (int)$z['zeit']] + $z, $w)]);
        $datei = self::$austausch . '/datenschutz-signatur.json';
        if ((string)@file_get_contents($datei) === $neu) return;
        $tmp = $datei . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $neu) === false) return;
        @chmod($tmp, 0660);
        @rename($tmp, $datei);
    }

    /** Widerrufe aus dem Fragebogen übernehmen: Sie gelten für jede Datenschutzerklärung davor. */
    public static function abgleichen(): void {
        $d = json_decode((string)@file_get_contents(self::$austausch . '/datenschutz-fragebogen.json'), true);
        $pdo = Seite::pdo();
        $wo = "widerrufen = 0 AND unterschrieben <= CAST(? AS INTEGER) AND original IN (SELECT id FROM vorlagen WHERE art = 'datenschutz')
            AND ((nummer_hash <> '' AND nummer_hash = ?) OR (person_hash <> '' AND person_hash = ? AND (nummer_hash = '' OR ? = '')))";
        $da = $pdo->prepare("SELECT 1 FROM einwilligungen WHERE $wo LIMIT 1");       // erst lesen: Schreiben sperrt die Datenbank
        foreach (is_array($d) && ($d['format'] ?? 0) === 1 && is_array($d['widerrufe'] ?? null) ? $d['widerrufe'] : [] as $w) {
            if (!is_array($w) || !is_int($w['zeit'] ?? null) || !is_string($w['nummer'] ?? null) || !is_string($w['person'] ?? null)) continue;
            $werte = [$w['zeit'], $w['nummer'], $w['person'], $w['nummer']];
            $da->execute($werte);
            if ($da->fetchColumn()) { $da->closeCursor(); $pdo->prepare("UPDATE einwilligungen SET widerrufen = ?, bis = MIN(bis, CAST(? AS INTEGER)) WHERE $wo")->execute([$w['zeit'], $w['zeit'] - 1, ...$werte]); }
        }
        self::melden();
    }
}
