<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Lieferung „rechnungen“ des Agents (lib/rechnungen.schema.json): Zahlungsstand der Privatrechnungen, ohne Namen und Patientennummern. Eigener Schalter der Basis, ab Werk aus.
 * Hier bleiben nur Summen je Quartal; die einzelnen Rechnungen gehen in einer Datei an die Kasse (Austauschordner auswertung_kasse, docs/MODUL-SCHNITTSTELLE.md), sonst nirgendwohin.
 */
final class Rechnungen {
    /** Nur Tests: Austauschordner mit der Kasse */
    public static string $austausch = '/var/spool/praxisherz/austausch/auswertung_kasse';
    public const DATEI = 'rechnungen.json';
    private const FRIST = 3600;

    /** Einen Teil lesen und prüfen; keine Meldung nennt einen Wert. @return array<string,mixed> @throws \InvalidArgumentException */
    public static function lesen(string $json): array {
        if (strlen($json) > Huelle::MAX_KLAR) throw new \InvalidArgumentException('Die Lieferung ist zu groß.');
        try { $o = json_decode($json, false, 8, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \InvalidArgumentException('Das ist keine Lieferung der Rechnungen.'); }
        if (!$o instanceof \stdClass || ($o->art ?? null) !== 'praxisherz-auswertung-rechnungen') throw new \InvalidArgumentException('Das ist keine Lieferung der Rechnungen.');
        Schema::pruefen(dirname(__DIR__) . '/lib/rechnungen.schema.json', $o);
        $d = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        $stand = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', $d['stand']);
        if ($stand === false || $stand->format('Y-m-d\TH:i:s\Z') !== $d['stand'] || $d['nr'] > $d['von']) throw new \InvalidArgumentException('Die Angaben passen nicht zusammen (Kopf).');
        $heute = Quartal::tagVon($stand->getTimestamp()); $tag = static fn(string $t): bool => checkdate((int)substr($t, 5, 2), (int)substr($t, 8, 2), (int)substr($t, 0, 4));
        // Eine Teilzahlung ohne lesbaren oder mit künftigem Tag hat keinen Tag; deshalb darf nicht die ganze Lieferung scheitern
        foreach ($d['rechnungen'] as $r) if (!$tag($r['datum']) || $r['datum'] < $d['ab'] || $r['datum'] > $heute || (isset($r['bezahlt_am']) && (!$tag($r['bezahlt_am']) || $r['bezahlt_am'] > $heute)) || isset($r['rest']) !== ($r['stand'] === 'teilweise') || ($r['rest'] ?? 0) > $r['cent'])
            throw new \InvalidArgumentException('Die Angaben passen nicht zusammen (Rechnung).');
        return $d;
    }

    // ---- Empfang (POST /agent/auswertung, lieferung „rechnungen“)
    /** @param array{zuordnung:string, kennung:string, marke:string} $frage */
    public static function bereit(string $platz, array $frage): ?string {
        $gleich = static fn(mixed $x): bool => is_array($x) && array_intersect_key($x, $frage) == $frage && ($x['platz'] ?? '') === $platz;
        if ($gleich(self::stand()) || $gleich(Einst::lesen('rechnungen.fehler'))) return null;
        $l = Einst::lesen('rechnungen.lauf');
        if ($gleich($l) && Quartal::jetzt() - (int)$l['zeit'] < self::FRIST) return $l['lauf'];
        HinweisEmpfang::verwerfen(-1, 'rechnung');
        Einst::setzen('rechnungen.lauf', ['lauf' => $id = bin2hex(random_bytes(16)), 'platz' => $platz, 'zeit' => Quartal::jetzt()] + $frage);
        return $id;
    }

    /** Ein Teil. @return array{ok:bool, fertig?:bool} */
    public static function teil(array $schluessel, string $platz, string $lauf, array $in): array {
        if ((self::stand()['lauf'] ?? '') === $lauf) return ['ok' => true, 'fertig' => true];      // Die Antwort ging verloren, derselbe Teil kommt noch einmal
        $l = Einst::lesen('rechnungen.lauf');
        if (!is_array($l) || !hash_equals((string)$l['lauf'], $lauf) || $l['platz'] !== $platz) return ['ok' => false];
        $name = HinweisEmpfang::ablegen($lauf, $in, 'rechnung');
        if ($name === null) return ['ok' => true, 'fertig' => false];
        $frage = array_intersect_key($l, ['zuordnung' => 1, 'kennung' => 1, 'marke' => 1, 'platz' => 1]);
        try {
            $kopf = null; $alle = [];
            for ($i = 1, $von = (int)$in['von']; $i <= $von; $i++) {
                $t = self::lesen(HinweisEmpfang::klar($schluessel, $name($i), $platz, $lauf, $i, $von, 'rechnungen')); $x = array_diff_key($t, ['nr' => 1, 'rechnungen' => 1]);
                if ($t['nr'] !== $i || $t['zuordnung'] !== $l['zuordnung'] || $x !== ($kopf ??= $x) || $x['von'] !== $von) throw new \InvalidArgumentException('Lauf');
                array_push($alle, ...$t['rechnungen']);
            }
            if (Sicherung::zeitpunkt($kopf['stand']) > Quartal::jetzt() + 86400) throw new \InvalidArgumentException('Stand');
            // Erst die Kasse, dann der eigene Stand: Scheitert das Ablegen, kommt die Lieferung noch einmal
            self::anKasse(['format' => 1, 'stand' => Sicherung::zeitpunkt($kopf['stand']), 'ab' => $kopf['ab'], 'rechnungen' => $alle]);
            Speicher::schreiben(static function () use ($kopf, $alle, $frage, $lauf): void {
                Einst::setzen('rechnungen.stand', ['stand' => $kopf['stand'], 'zeit' => Quartal::jetzt(), 'ab' => $kopf['ab'], 'lauf' => $lauf, 'je' => self::rechnen($alle)] + $frage);
                foreach (['lauf', 'fehler'] as $x) Einst::weg('rechnungen.' . $x);
            });
        } catch (\InvalidArgumentException) { HinweisEmpfang::verwerfen(-1, 'rechnung'); Empfang::fehler('format', $frage, 'rechnungen'); return ['ok' => false]; }
        HinweisEmpfang::verwerfen(-1, 'rechnung');
        return ['ok' => true, 'fertig' => true];
    }

    /** Für die Kasse: eine Datei, jede Lieferung ersetzt sie. Ohne Kasse gibt es den Ordner nicht. */
    private static function anKasse(array $d): void {
        $o = self::$austausch; if (!@is_dir($o) || is_link($o)) return;
        $neu = "$o/." . self::DATEI . '.' . bin2hex(random_bytes(4)); $t = (string)json_encode($d, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (@file_put_contents($neu, $t) !== strlen($t) || !@chmod($neu, 0660) || !@rename($neu, "$o/" . self::DATEI)) { @unlink($neu); throw new \RuntimeException('Die Rechnungen lassen sich nicht an die Kasse geben.'); }
    }

    /** Ausgeschaltet oder anderer Rechner: Summen und Datei weg. Schreibt nur, wenn es etwas gibt. */
    public static function weg(): void {
        foreach (['stand', 'lauf', 'fehler'] as $x) if (Einst::lesen('rechnungen.' . $x) !== null) Einst::weg('rechnungen.' . $x);
        HinweisEmpfang::verwerfen(-1, 'rechnung');
        if (@is_file($f = self::$austausch . '/' . self::DATEI)) @unlink($f);
    }
    /** Passt der Stand noch zum Schalter der Basis ($platz = gewählter Rechner, '' = aus)? Räumt sonst auf. */
    public static function gilt(string $platz): bool {
        $s = self::stand();
        if ($s !== null && $platz !== '' && hash_equals((string)$s['platz'], $platz)) return true;
        if ($platz === '' ? $s !== null || Einst::lesen('rechnungen.fehler') !== null || Einst::lesen('rechnungen.lauf') !== null : $s !== null) self::weg();
        return false;
    }

    // ---- Summen (Übersicht)
    /** @return ?array{stand:string, zeit:int, ab:string, platz:string, lauf:string, kennung:string, marke:string, zuordnung:string, je:array<string,array<string,int>>} */
    public static function stand(): ?array { $w = Einst::lesen('rechnungen.stand'); return is_array($w) ? $w : null; }

    /** @param list<array<string,mixed>> $l @return array<string, array<string,int>> Quartal der Rechnung → Zahlen */
    private static function rechnen(array $l): array {
        $aus = [];
        foreach ($l as $r) {
            $q = Quartal::vom($r['datum']); $aus[$q] ??= array_fill_keys(['n', 'gestellt', 'bezahlt_n', 'bezahlt', 'offen_n', 'offen', 'teilweise_n', 'storniert_n'], 0);
            if ($r['stand'] === 'storniert') { $aus[$q]['storniert_n']++; continue; }
            $aus[$q]['n']++; $aus[$q]['gestellt'] += $r['cent'];
            $rest = $r['stand'] === 'bezahlt' ? 0 : $r['rest'] ?? $r['cent']; $aus[$q][$rest === 0 ? 'bezahlt_n' : 'offen_n']++; $aus[$q]['bezahlt'] += $r['cent'] - $rest; $aus[$q]['offen'] += $rest;
            if ($r['stand'] === 'teilweise') $aus[$q]['teilweise_n']++;
        }
        ksort($aus);
        return $aus;
    }

    /**
     * Privatrechnungen eines Quartals nach Rechnungsdatum, Beträge in Cent: gestellt = bezahlt + offen. Teilweise bezahlte zählen mit dem gezahlten Teil zu „bezahlt“ und mit
     * dem Rest zu „offen“, als Rechnung zu offen_n; teilweise_n sagt, wie viele das sind. Stornierte zählen nicht. null = nicht geliefert oder Quartal älter als die Lieferung.
     * @return ?array{n:int, gestellt:int, bezahlt_n:int, bezahlt:int, offen_n:int, offen:int, teilweise_n:int, storniert_n:int, stand:string}
     */
    public static function summen(string $q): ?array {
        $s = self::stand(); if ($s === null || Quartal::beginn($q) < $s['ab']) return null;
        return ($s['je'][$q] ?? array_fill_keys(['n', 'gestellt', 'bezahlt_n', 'bezahlt', 'offen_n', 'offen', 'teilweise_n', 'storniert_n'], 0)) + ['stand' => $s['stand']];
    }
}
