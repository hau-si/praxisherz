<?php
declare(strict_types=1);
namespace PraxisherzTasks;

/**
 * Liest, was ein Handscanner (verhält sich wie eine Tastatur) von einer Packung oder einem eigenen Etikett liefert:
 * - den quadratischen Code auf Arzneimittelpackungen und Medizinprodukten (GS1 mit Kennzahlen 01/17/10/21 … oder das IFA-Format mit
 *   9N/1T/D/S): PZN bzw. GTIN, Ablaufdatum, Charge;
 * - Strichcodes mit PZN („-01234567“) oder Artikelnummer (EAN/GTIN);
 * - die eigenen QR-Etiketten der Bestellartikel (Adresse …/bestellung?artikel=<id>);
 * - sonst den Text selbst als Kennung (für Strichcodes der Hersteller).
 * Name und Packungsgröße stehen in keinem dieser Codes. Das Trennzeichen zwischen den Angaben (GS) setzt tasks.js als sichtbares „␝“
 * ein; fehlt es, rät `gs1()` die Grenzen und meldet das als „unsicher“. Keine Patientendaten.
 */
final class Scan {
    public const MAX = 300;
    /** Zeichen, die als Trenner (GS, RS, EOT) gelten: echte Steuerzeichen, ihre sichtbaren Ersatzzeichen und was Scanner sonst dafür schicken. */
    private const TRENNER = ["\x1d", "\x1e", "\x04", '␝', '␞', '␄', '↔', '<GS>', '<RS>', '<EOT>', '{GS}', '{RS}', '{EOT}'];
    /** GS1-Kennzahlen mit fester Länge (Stellen nach der Kennzahl). */
    private const FEST = ['00' => 18, '01' => 14, '02' => 14, '11' => 6, '12' => 6, '13' => 6, '15' => 6, '16' => 6, '17' => 6, '20' => 2];
    /** GS1-Kennzahlen mit wechselnder Länge (Höchstlänge); sie enden am Trenner oder am Ende. */
    private const FREI = ['10' => 20, '21' => 20, '22' => 20, '30' => 8, '37' => 8, '240' => 30, '241' => 30, '710' => 20, '711' => 20, '712' => 20, '713' => 20, '714' => 20];

    /**
     * @return ?array{schluessel:string,pzn:string,gtin:string,ablauf:string,charge:string,artikel:int,unsicher:bool,text:string}
     *   schluessel = „pzn:01234567“, „gtin:04012345678901“, „code:…“ oder „artikel:<id>“ (eigenes Etikett); ablauf als J-M-T oder '';
     *   text = kurze Beschreibung für die Anzeige. null = nicht lesbar.
     */
    public static function lesen(mixed $roh): ?array {
        if (!is_string($roh) || strlen($roh) > self::MAX * 4 || !mb_check_encoding($roh, 'UTF-8')) return null;
        $t = trim(str_replace(self::TRENNER, "\x1d", $roh), " \t\r\n\x1d");
        if ($t === '' || mb_strlen($t) > self::MAX) return null;
        $leer = ['schluessel' => '', 'pzn' => '', 'gtin' => '', 'ablauf' => '', 'charge' => '', 'artikel' => 0, 'unsicher' => false, 'text' => ''];

        // Schon gelesene Kennung (so steht sie im Formular)
        if (preg_match('/^(pzn|gtin|code):(.{1,60})$/Du', $t, $m)) {
            if ($m[1] === 'pzn') return preg_match('/^[0-9]{8}$/D', $m[2]) && self::pznGueltig($m[2]) ? self::fertig(['pzn' => $m[2]] + $leer) : null;
            if ($m[1] === 'gtin') return preg_match('/^[0-9]{14}$/D', $m[2]) && self::gtinGueltig($m[2]) ? self::fertig(['gtin' => $m[2]] + $leer) : null;
            return self::frei($m[2], $leer);
        }
        // Eigenes Etikett eines Bestellartikels
        if (preg_match('#/bestellung/?\?(?:[^\s\#]*&)?artikel=([0-9]{1,9})(?![0-9])#', $t, $m)) return ['schluessel' => 'artikel:' . (int)$m[1], 'artikel' => (int)$m[1], 'text' => 'Etikett eines Bestellartikels'] + $leer;
        if (preg_match('#^https?://#i', $t)) return null;   // andere Adressen (z. B. Geräte-Etikett) sind kein Artikel

        // IFA-Format: [)> RS 06 GS 9N… GS 1T… GS D… GS S… RS EOT
        if (str_starts_with($t, '[)>')) {
            $w = $leer;
            foreach (explode("\x1d", $t) as $teil) {
                if (preg_match('/^9N([0-9]{2})([0-9]{8})[0-9]{2}$/D', $teil, $m) && $m[1] === '11') $w['pzn'] = $m[2];
                elseif (preg_match('/^8P([0-9]{14})$/D', $teil, $m)) $w['gtin'] = $m[1];
                elseif (preg_match('/^1T(.{1,20})$/Du', $teil, $m)) $w['charge'] = $m[1];
                elseif (preg_match('/^D([0-9]{6})$/D', $teil, $m)) $w['ablauf'] = self::datum($m[1]) ?? '';
            }
            if ($w['pzn'] !== '' && !self::pznGueltig($w['pzn'])) return null;
            if ($w['gtin'] !== '' && !self::gtinGueltig($w['gtin'])) return null;
            return $w['pzn'] !== '' || $w['gtin'] !== '' ? self::fertig($w) : null;
        }
        // GS1 (mit oder ohne Kennung ]d2 / ]C1 / ]Q3 davor)
        $g = preg_replace('/^\](?:d2|C1|Q3|e0)/', '', $t) ?? $t;
        if (preg_match('/^(01|02)[0-9]{14}/', $g) || str_contains($g, "\x1d")) {
            $felder = self::gs1($g);
            if ($felder === null) return null;
            $w = $leer;
            $w['unsicher'] = $felder['unsicher'];
            $w['gtin'] = $felder['01'] ?? $felder['02'] ?? '';
            if ($w['gtin'] === '' || !self::gtinGueltig($w['gtin'])) return null;
            // Deutsche Arzneimittel: GTIN 0 4150 + PZN (8) + Prüfziffer, oder die PZN als eigene Angabe (710)
            if (preg_match('/^04150([0-9]{8})[0-9]$/D', $w['gtin'], $m) && self::pznGueltig($m[1])) $w['pzn'] = $m[1];
            elseif (isset($felder['710']) && preg_match('/^[0-9]{8}$/D', $felder['710']) && self::pznGueltig($felder['710'])) $w['pzn'] = $felder['710'];
            $w['ablauf'] = isset($felder['17']) ? (self::datum($felder['17']) ?? '') : (isset($felder['15']) ? (self::datum($felder['15']) ?? '') : '');
            $w['charge'] = $felder['10'] ?? '';
            return self::fertig($w);
        }
        // Strichcode mit PZN (Code 39: „-“ + 7 oder 8 Ziffern)
        if (preg_match('/^(?:-|PZN[ :-]*)([0-9]{7,8})$/Di', $t, $m)) {
            $pzn = str_pad($m[1], 8, '0', STR_PAD_LEFT);
            return self::pznGueltig($pzn) ? self::fertig(['pzn' => $pzn] + $leer) : null;
        }
        // Artikelnummer (EAN-8, UPC, EAN-13, GTIN-14) oder eine nackte PZN
        if (preg_match('/^[0-9]{7,14}$/D', $t)) {
            $n = strlen($t);
            if (in_array($n, [12, 13, 14], true) && self::gtinGueltig(str_pad($t, 14, '0', STR_PAD_LEFT))) {
                $gtin = str_pad($t, 14, '0', STR_PAD_LEFT);
                $w = ['gtin' => $gtin] + $leer;
                if (preg_match('/^04150([0-9]{8})[0-9]$/D', $gtin, $m) && self::pznGueltig($m[1])) $w['pzn'] = $m[1];
                return self::fertig($w);
            }
            if ($n <= 8 && self::pznGueltig(str_pad($t, 8, '0', STR_PAD_LEFT))) return self::fertig(['pzn' => str_pad($t, 8, '0', STR_PAD_LEFT)] + $leer);
            if ($n === 8 && self::gtinGueltig(str_pad($t, 14, '0', STR_PAD_LEFT))) return self::fertig(['gtin' => str_pad($t, 14, '0', STR_PAD_LEFT)] + $leer);
        }
        return self::frei($t, $leer);
    }

    /** Nur die Kennung (für das Feld „Code der Packung“): '' bei leerer Eingabe, null wenn nicht lesbar. */
    public static function schluessel(mixed $roh): ?string {
        if (!is_string($roh) || trim($roh) === '') return '';
        $s = self::lesen($roh);
        return $s && $s['artikel'] === 0 ? $s['schluessel'] : null;
    }

    /** Kennung in Worten: „PZN 01234567“, „Artikelnummer 04012345678901“ oder der Code selbst. */
    public static function inWorten(string $schluessel): string {
        [$art, $wert] = explode(':', $schluessel, 2) + ['', ''];
        return match ($art) { 'pzn' => 'PZN ' . $wert, 'gtin' => 'Artikelnummer ' . ltrim($wert, '0'), default => $wert };
    }

    /** Anderer Strichcode: der Text selbst ist die Kennung (druckbare Zeichen, 4 bis 60). */
    private static function frei(string $t, array $leer): ?array {
        if (!preg_match('/^[\x21-\x7e][\x20-\x7e]{2,58}[\x21-\x7e]$/D', $t)) return null;
        return ['schluessel' => 'code:' . $t, 'text' => 'Code ' . $t] + $leer;
    }

    private static function fertig(array $w): array {
        $w['schluessel'] = $w['pzn'] !== '' ? 'pzn:' . $w['pzn'] : 'gtin:' . $w['gtin'];
        $teile = [self::inWorten($w['schluessel'])];
        if ($w['ablauf'] !== '') $teile[] = 'Ablauf ' . date('d.m.Y', (int)strtotime($w['ablauf']));
        if ($w['charge'] !== '') $teile[] = 'Charge ' . $w['charge'];
        $w['text'] = implode(' · ', $teile);
        return $w;
    }

    /**
     * Zerlegt eine GS1-Zeichenfolge in Kennzahl → Wert. Mit Trennern eindeutig; ohne Trenner werden die Enden der Angaben mit wechselnder
     * Länge so gewählt, dass der Rest vollständig aufgeht (kürzeste zuerst) – dann ist „unsicher“ gesetzt, sobald danach noch etwas folgt.
     * @return ?array<string,string|bool>
     */
    private static function gs1(string $t): ?array {
        $erg = self::gs1Teil($t, 0);
        return $erg;
    }

    private static function gs1Teil(string $t, int $tiefe): ?array {
        if ($t === '') return ['unsicher' => false];
        if ($t[0] === "\x1d") return self::gs1Teil(substr($t, 1), $tiefe);
        if ($tiefe > 12) return null;
        $ai = substr($t, 0, 2);
        if (isset(self::FEST[$ai])) {
            $wert = substr($t, 2, self::FEST[$ai]);
            if (strlen($wert) !== self::FEST[$ai] || !ctype_digit($wert)) return null;
            if (in_array($ai, ['11', '13', '15', '17'], true) && self::datum($wert) === null) return null;
            $rest = self::gs1Teil(substr($t, 2 + self::FEST[$ai]), $tiefe + 1);
            return $rest === null ? null : [$ai => $wert] + $rest;
        }
        foreach ([2, 3] as $len) {
            $ai = substr($t, 0, $len);
            if (!isset(self::FREI[$ai])) continue;
            $inhalt = substr($t, $len);
            $bis = strpos($inhalt, "\x1d");
            if ($bis !== false) {
                if ($bis < 1 || $bis > self::FREI[$ai]) return null;
                $rest = self::gs1Teil(substr($inhalt, $bis + 1), $tiefe + 1);
                return $rest === null ? null : [$ai => substr($inhalt, 0, $bis)] + $rest;
            }
            // Kein Trenner: erst „bis zum Ende“ versuchen, wenn es passt und nichts Bekanntes mehr folgen kann, sonst Grenzen raten.
            $max = min(self::FREI[$ai], strlen($inhalt));
            for ($n = 1; $n <= $max; $n++) {
                if ($n === strlen($inhalt)) return [$ai => $inhalt, 'unsicher' => false];
                $rest = self::gs1Teil(substr($inhalt, $n), $tiefe + 1);
                if ($rest !== null) return [$ai => substr($inhalt, 0, $n)] + ['unsicher' => true] + $rest;
            }
            return null;
        }
        return null;
    }

    /** JJMMTT → J-M-T; Tag 00 = letzter Tag des Monats. null bei unmöglichem Datum. */
    private static function datum(string $jjmmtt): ?string {
        if (!preg_match('/^([0-9]{2})([0-9]{2})([0-9]{2})$/D', $jjmmtt, $m)) return null;
        [$j, $mo, $tag] = [2000 + (int)$m[1], (int)$m[2], (int)$m[3]];
        if ($mo < 1 || $mo > 12) return null;
        if ($tag === 0) $tag = (int)date('t', mktime(0, 0, 0, $mo, 1, $j));
        return checkdate($mo, $tag, $j) ? sprintf('%04d-%02d-%02d', $j, $mo, $tag) : null;
    }

    /** PZN mit 8 Stellen: Prüfziffer = (1·z1 + 2·z2 + … + 7·z7) mod 11; Rest 10 gibt es nicht. */
    public static function pznGueltig(string $pzn): bool {
        if (!preg_match('/^[0-9]{8}$/D', $pzn) || $pzn === '00000000') return false;
        $s = 0;
        for ($i = 0; $i < 7; $i++) $s += ((int)$pzn[$i]) * ($i + 1);
        return $s % 11 === (int)$pzn[7];
    }

    /** GTIN mit 14 Stellen: Prüfziffer nach dem üblichen 3-1-Verfahren. */
    public static function gtinGueltig(string $gtin): bool {
        if (!preg_match('/^[0-9]{14}$/D', $gtin) || $gtin === '00000000000000') return false;
        $s = 0;
        for ($i = 0; $i < 13; $i++) $s += ((int)$gtin[$i]) * ($i % 2 === 0 ? 3 : 1);
        return (10 - $s % 10) % 10 === (int)$gtin[13];
    }
}
