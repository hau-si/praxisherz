<?php
declare(strict_types=1);
namespace PraxisherzAuswertung;

/**
 * Statistikdatei aus T2med (Export von EBM-Ziffern, GOÄ-Ziffern oder HZV). Die Art steht in der Kopfzeile. Spalten mit Angaben zu Patienten lehnen die ganze Datei ab.
 * Nicht übernommen werden LANR und BSNR (Klammer hinter dem Kürzel), Behandlungsort, Privatabrechnungsgruppe und Versichertenstatus. Meldungen nennen Zeile und Spalte, nie den Inhalt.
 */
final class CsvQuelle implements Quelle {
    public const MAX = 2_000_000;
    public const ZEILEN = 5000;
    private const ZEILE = 100_000;
    private const FREMD = 'Das ist keine Statistik aus T2med, die Praxisherz kennt. Es gehen die Exporte von „EBM-Ziffern“, „GOÄ-Ziffern“ und „HZV“.';
    /** Spalten, die es nur in dieser Art gibt; alle müssen da sein. */
    private const MERKMALE = ['hzv' => ['Vertrag', 'Ziffer', 'Leistungstext', 'Anzahl', 'Summe'], 'goae' => ['Ziffer', 'Leistungstext', 'Anzahl', 'Abr.-Art', 'Summe (€)'], 'ebm' => ['Ziffer', 'Leistungstext', 'Anzahl', 'Summe (€)']];
    private const BEKANNT = ['Vertrag', 'Ziffer', 'Leistungstext', 'Anzahl', 'Abr.-Art', 'Wert', 'Betrag', 'Faktor', 'Summe', 'Cent/Punkt', 'Wert (€)', 'Sachkosten (€)', 'Summe (€)', 'VersichertenStatusM', 'VersichertenStatusF', 'VersichertenStatusR'];
    private const PATIENT = '/name|geburt|\bgeb\b|versicherte(?!nstatus[mfr]$)|versicherung|\bversnr|\bpat(?!h)|kvnr|\bvnr\b|fall-?(nr|nummer|id)|geschlecht|\balter\b|datum|\begk\b|adresse|anschrift|stra(ß|ss)e|\bplz\b|wohnort|telefon|handy|mail|diagnose|\bicd\b/iu';

    public function __construct(private string $roh) {}

    public function statistik(): Statistik {
        $t = $this->roh;
        if ($t === '') throw new \InvalidArgumentException('Die Datei ist leer.');
        if (strlen($t) > self::MAX) throw new \InvalidArgumentException('Die Datei ist zu groß für eine Statistik (höchstens 2 MB).');
        if (str_starts_with($t, "\xEF\xBB\xBF")) $t = substr($t, 3);
        if (str_contains($t, "\0")) throw new \InvalidArgumentException(self::FREMD);
        if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        // Eine Zeile ist wenige hundert Zeichen lang; Riesenzeilen kosten sonst nur Speicher
        for ($p = 0; $p < strlen($t); $p += $l + 1) if (($l = strcspn($t, "\n", $p)) > self::ZEILE) throw new \InvalidArgumentException(self::FREMD);
        $f = fopen('php://temp/maxmemory:4000000', 'r+b');
        if ($f === false) throw new \RuntimeException('Zwischenspeicher nicht verfügbar.');
        fwrite($f, $t); rewind($f);
        try { return $this->lesen($f); } finally { fclose($f); }
    }

    /** @param resource $f */
    private function lesen($f): Statistik {
        $kopf = fgetcsv($f, null, ';', '"', '');
        $kopf = is_array($kopf) ? array_map(static fn(?string $s): string => trim((string)$s), $kopf) : [];
        while ($kopf !== [] && end($kopf) === '') array_pop($kopf);      // „;“ am Zeilenende
        $bereich = '';
        foreach (self::MERKMALE as $b => $muss) if ($bereich === '' && array_diff($muss, $kopf) === []) $bereich = $b;
        $spalten = []; $arzt = []; $benutzer = []; $weg = [];
        foreach ($kopf as $i => $name) {
            if (in_array($name, self::BEKANNT, true)) {
                if (isset($spalten[$name])) throw new \InvalidArgumentException('Die Spalte „' . $name . '“ steht zweimal in der Datei. Bitte in T2med neu ausgeben.');
                $spalten[$name] = $i; continue;
            }
            if (preg_match('/^(Arztrolle|Benutzer): *(.*)$/Du', $name, $m)) {
                $kuerzel = self::kuerzel($m[2]);
                if ($m[1] === 'Arztrolle') $arzt[$i] = $kuerzel; else $benutzer[$i] = $kuerzel;
                continue;
            }
            if (preg_match('/^(Beh\.-Ort|PAG):/', $name)) continue;
            if (preg_match(self::PATIENT, $name)) throw new \InvalidArgumentException('Die Datei enthält Spalten mit Angaben zu Patienten und wird deshalb nicht eingelesen. Bitte in T2med die Statistik ausgeben, nicht die Patientenliste.');
            $weg[] = mb_substr($name, 0, 40);
        }
        if ($bereich === '') throw new \InvalidArgumentException(self::FREMD);
        $s = new Statistik($bereich, array_slice(array_values(array_filter($weg)), 0, 10));
        $betrag = $spalten[$bereich === 'hzv' ? 'Summe' : 'Summe (€)'];
        for ($nr = 2; ($z = fgetcsv($f, null, ';', '"', '')) !== false; $nr++) {
            if ($z === [null] || implode('', array_map(static fn(?string $x): string => trim((string)$x), $z)) === '') continue;
            if ($s->gelesen >= self::ZEILEN) throw new \InvalidArgumentException('Die Datei hat zu viele Zeilen für eine Statistik.');
            // Zu wenige Felder, Werte hinter der letzten Spalte (Semikolon im Text) oder ein Anführungszeichen, das die nächste Zeile verschluckt hat: Dann stünden Zahlen in der falschen Spalte
            if (count($z) < count($kopf) || trim(implode('', array_slice($z, count($kopf)))) !== '' || preg_grep('/\n[^;]*;|;[^;]*\n/', array_map('strval', $z))) throw new \InvalidArgumentException('Zeile ' . $nr . ' ist nicht lesbar: Die Felder passen nicht zur Kopfzeile. Bitte die Datei in T2med neu ausgeben.');
            $feld = static fn(string $n): string => isset($spalten[$n]) ? trim((string)preg_replace('/\s+/u', ' ', (string)$z[$spalten[$n]])) : '';
            $ziffer = $feld('Ziffer'); $text = $feld('Leistungstext');
            // Summenzeile: nichts doppelt zählen, aber auch nichts verschlucken
            if (($ziffer === '' && preg_match('/^(summe|gesamt)/iu', $text)) || preg_match('/^(gesamt)?summe:?$|^(ins)?gesamt:?$/iuD', $ziffer)) continue;
            if ($ziffer === '' || mb_strlen($ziffer) > 40 || ($bereich === 'hzv' && $feld('Vertrag') === '')) throw new \InvalidArgumentException('In Zeile ' . $nr . ' fehlt ' . ($bereich === 'hzv' && $feld('Vertrag') === '' ? 'der Vertrag' : 'eine gültige Ziffer') . '.');
            $n = Zahl::anzahl($feld('Anzahl'));
            if ($n === null) throw new \InvalidArgumentException('In Zeile ' . $nr . ' ist die Anzahl keine Zahl.');
            $summe = Zahl::lesen((string)$z[$betrag]);
            if ($summe === null) throw new \InvalidArgumentException('In Zeile ' . $nr . ' ist die Summe kein Betrag wie „1234,56“ (ohne Tausenderpunkt).');
            $s->dazu($bereich === 'hzv' ? mb_substr($feld('Vertrag'), 0, 60) : '', $ziffer, $bereich === 'goae' ? mb_substr($feld('Abr.-Art'), 0, 40) : '', mb_substr($text, 0, 300), $n, $summe, self::zaehlen($arzt, $z, $nr), self::zaehlen($benutzer, $z, $nr),
                $bereich === 'ebm' ? (int)round((Zahl::lesen($feld('Summe')) ?? 0) / Zahl::EURO) : 0);
        }
        if ($s->zeilen === []) throw new \InvalidArgumentException('In der Datei stehen keine Ziffern. Bitte in T2med den Zeitraum prüfen und vor dem Export „Aktualisieren“ wählen.');
        return $s;
    }

    /** Kürzel ohne die Nummer in der Klammer dahinter (LANR); eine lange Zahl gilt nie als Kürzel. */
    private static function kuerzel(string $t): string {
        $t = trim((string)preg_replace('/\s*\([^()]*\)\s*$/u', '', trim($t)));
        return $t === '' || preg_match('/\d{6,}/', $t) ? 'ohne Kürzel' : mb_substr($t, 0, 40);
    }

    /** @param array<int,string> $spalten @return array<string,int> gleiche Kürzel zusammengezählt */
    private static function zaehlen(array $spalten, array $z, int $nr): array {
        $aus = [];
        foreach ($spalten as $i => $wer) {
            $t = trim((string)$z[$i]);
            $n = $t === '' ? 0 : Zahl::anzahl($t);
            if ($n === null) throw new \InvalidArgumentException('In Zeile ' . $nr . ' steht bei den Ärzten oder Benutzern keine Zahl.');
            $aus[$wer] = ($aus[$wer] ?? 0) + $n;
        }
        return $aus;
    }
}
