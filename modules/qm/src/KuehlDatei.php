<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Liest die CSV-Dateien der Messgeräte, ohne ein bestimmtes Gerät vorauszusetzen: Zeichensatz, Trennzeichen, Kopfzeilen vor der Tabelle,
 * Datum und Uhrzeit in einer oder zwei Spalten, Dezimalkomma oder -punkt, mehrere Fühler nebeneinander (je Fühler eine Spalte) oder
 * untereinander (eine Spalte nennt den Fühler). Welche Messreihe der Fühler im Kühlschrank ist, bestätigt beim ersten Mal ein Mensch
 * (KuehlEingang); hier wird nur vorgeschlagen. Alle Meldungen (InvalidArgumentException) sind für Anwender geschrieben.
 */
final class KuehlDatei {
    public const MAX_BYTES = 7_500_000;
    private const MAX_ZEILEN = 400_000;
    private const PROBE = 400;
    private const DATUM = '(?:[^\W\d_]{2,10}[.,]{0,2}\s+)?(\d{1,4})\s?([.\/-])\s?(\d{1,2})\s?\2\s?(\d{1,4})';
    private const UHR = '(\d{1,2}):(\d{2})(?::(\d{2})(?:[.,]\d{1,9})?)?\s*(?:Uhr\b)?\s*([AaPp]\.?[Mm]\.?)?\s*(Z|UTC|GMT|MES?Z|CES?T|[+-]\d{2}:?\d{2})?';
    private const MONATE = ['jan' => 1, 'feb' => 2, 'mär' => 3, 'mar' => 3, 'mrz' => 3, 'apr' => 4, 'mai' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'dez' => 12, 'dec' => 12];

    /** Spalten, die nie die Temperatur des Fühlers sind, und solche, die eher danach klingen. */
    private const NIE = '/feucht|humid|%|\brh\b|taupunkt|dew|batter|akku|spannung|volt|druck|hpa|pressure|signal|rssi|index|\bnr\b|nummer|lfd|\bid\b|grenz|limit|schwell|threshold|alarm|status|diff|co2|\bmin\b|\bmax\b|minimum|maximum|regen|wind/iu';
    private const KABEL = '/kabel|probe|extern|\bext\b|fühler|fuehler|sonde|cable|kühl|kuehl|fridge|refriger|impf|labor/iu';
    private const TEMP = '/temp|°\s*[cf]|celsius|fahrenheit/iu';
    private const INNEN = '/innen|intern|\bint\b|raum|room|indoor|umgebung|ambient|basis|gerät|geraet/iu';
    private const NAMENSSPALTE = '/sensor|fühler|fuehler|kanal|channel|gerät|geraet|device|messstelle|messpunkt|standort|station|\bname\b|\bort\b|parameter|messgr|größe|groesse|einheit|\bunit\b|\btyp\b|\btype\b/iu';

    /**
     * Zerlegt die Datei und findet Tabelle, Zeitspalten und Messreihen.
     * @return array{zeilen:array,trenn:string,kopf:array,spalten:int,vorspann:string,zeit:array,utc:bool,fahrenheit:bool,mittel:bool,namen:array,werte:array,schluessel:string}
     */
    public static function lesen(string $bytes): array {
        if (strlen($bytes) > self::MAX_BYTES) throw new \InvalidArgumentException('Die Datei ist zu groß (höchstens 7 MB). Bitte einen kürzeren Zeitraum ausgeben lassen.');
        $text = self::text($bytes);
        if (trim($text) === '') throw new \InvalidArgumentException('Die Datei ist leer.');
        if (str_starts_with($text, 'PK') || preg_match('/[\x00-\x08\x0E-\x1F]/', substr($text, 0, 4000))) throw new \InvalidArgumentException('Das ist keine CSV-Datei. Bitte am Messgerät oder im Portal die Ausgabe als CSV wählen.');
        $zeilen = preg_split('/\r\n|\n|\r/', $text) ?: [];
        unset($text);
        if (count($zeilen) > self::MAX_ZEILEN) throw new \InvalidArgumentException('Die Datei hat zu viele Zeilen. Bitte einen kürzeren Zeitraum ausgeben lassen.');
        // Eine Zeile mit Tausenden Zeichen ist keine Messtabelle (und würde beim Zerlegen den Speicher sprengen).
        foreach ($zeilen as $z) if (strlen($z) > 20000) throw new \InvalidArgumentException('In der Datei wurde keine Tabelle mit Zeitpunkt und Temperatur gefunden.');
        // Excel schreibt das Trennzeichen manchmal selbst in die erste Zeile („sep=;“).
        $fest = preg_match('/^"?sep=(.)"?$/iD', trim($zeilen[0]), $m) ? $m[1] : '';
        [$trenn, $ab, $spalten] = self::tabelle($zeilen, $fest);
        $kopf = [];
        $einheiten = [];
        $vorspann = '';
        for ($i = $ab - 1; $i >= 0 && $i >= $ab - 60; $i--) {
            if (trim($zeilen[$i]) === '') continue;
            $f = self::felder($zeilen[$i], $trenn);
            if (!$kopf && self::istEinheitenzeile($f)) { $einheiten = $f; continue; }
            if (!$kopf && count($f) >= 2 && count($f) >= $spalten - 1) { $kopf = $f; continue; }
            $vorspann = trim(implode(' ', $f)) . "\n" . $vorspann;
        }
        $probe = [];
        for ($i = $ab, $n = count($zeilen); $i < $n && count($probe) < self::PROBE; $i++) if (trim($zeilen[$i]) !== '') $probe[] = self::felder($zeilen[$i], $trenn);
        $kopf = array_pad(array_slice($kopf, 0, $spalten), $spalten, '');
        foreach ($einheiten as $i => $e) if ($e !== '' && isset($kopf[$i]) && !str_contains($kopf[$i], $e)) $kopf[$i] = trim($kopf[$i] . ' ' . $e);
        self::kommaPruefen($trenn, $kopf, $probe);
        $zeit = self::zeitSpalten($probe, $kopf);
        $namen = self::namenSpalten($probe, $kopf, $zeit['spalten']);
        $werte = self::wertSpalten($probe, $kopf, array_merge($zeit['spalten'], $namen));
        if (!$werte) throw new \InvalidArgumentException('In der Datei wurde keine Spalte mit Temperaturen gefunden.');
        $utc = (bool)preg_match('/\b(UTC|GMT)\b(?!\s*[+-]\s*[1-9])/u', implode(' ', array_intersect_key($kopf, array_flip($zeit['spalten']))));
        $norm = array_map(static fn(string $s): string => preg_replace('/\s+/u', ' ', mb_strtolower(trim($s))) ?? '', $kopf);
        $schluessel = hash('sha256', json_encode([$trenn, $spalten, $norm, $zeit['spalten'], $zeit['folge'], $namen], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        // Einheit nur einmal über der Tabelle („Temperature Unit: Fahrenheit“)
        $f = preg_match('/fahrenheit|°\s?F\b|\bunits?\W+F\b/iu', $vorspann) && !preg_match('/celsius|°\s?C\b/iu', $vorspann . ' ' . implode(' ', $kopf));
        return ['zeilen' => array_slice($zeilen, $ab), 'trenn' => $trenn, 'kopf' => $kopf, 'spalten' => $spalten, 'vorspann' => mb_substr(trim($vorspann), 0, 2000), 'zeit' => $zeit, 'utc' => $utc, 'fahrenheit' => $f, 'mittel' => count(self::spannen($probe, $kopf)) >= 2,
            'namen' => $namen, 'werte' => $werte, 'schluessel' => $schluessel];
    }

    /**
     * Alle (oder nur die genannten) Messreihen mit Zeiten und Werten in Hundertstel Grad.
     * @param ?array<int,string> $nur Schlüssel der Reihen
     * @return array{reihen:array<string,array{name:string,spalte:int,fuehler:string,zeit:list<int>,wert:list<int>}>,unlesbar:int,zukunft:int,leer:int}
     */
    public static function reihen(array $d, ?array $nur = null, ?int $jetzt = null): array {
        $jetzt ??= time();
        $z = $d['zeit'];
        $n = count($d['zeilen']);
        $aus = ['reihen' => [], 'unlesbar' => 0, 'zukunft' => 0, 'leer' => 0];
        // Manche Geräte schreiben den neuesten Wert zuerst: dann von hinten lesen, damit die doppelte Stunde im Herbst stimmt.
        $rueck = self::absteigend($d);
        $vorher = [];
        $winter = false;
        $spalten = $d['werte'];
        $klein = static function (array $f): array { $f = array_map('mb_strtolower', array_filter($f, 'strlen')); sort($f); return $f; };
        $kopf = $klein($d['kopf']);
        for ($j = 0; $j < $n; $j++) {
            $roh = $d['zeilen'][$rueck ? $n - 1 - $j : $j];
            if (trim($roh) === '') continue;
            $f = self::felder($roh, $d['trenn']);
            $lokal = self::zeit($f, $z);
            if ($lokal === null) {
                if (count($f) < 2) continue;
                // Mehrere Berichte hintereinander: dieselbe Überschrift noch einmal ist harmlos, eine andere Reihenfolge der Spalten nicht.
                if (count($kopf) > 1 && $klein($f) === $kopf) {
                    if (array_map('mb_strtolower', array_pad($f, $d['spalten'], '')) !== array_map('mb_strtolower', $d['kopf'])) throw new \InvalidArgumentException('In dieser Datei wechselt mittendrin die Reihenfolge der Spalten. Bitte die Berichte einzeln hochladen.');
                    continue;
                }
                if (!self::istEinheitenzeile($f)) $aus['unlesbar']++;
                continue;
            }
            $fuehler = $d['namen'] ? trim(implode(' ', array_map(static fn(int $i): string => trim($f[$i] ?? ''), $d['namen']))) : '';
            $gelesen = false;
            foreach ($spalten as $s) {
                $key = $s . '|' . mb_substr($fuehler, 0, 120);
                if ($nur !== null && !in_array($key, $nur, true)) { $gelesen = true; continue; }
                $w = self::zahl($f[$s] ?? '');
                if ($w === null) continue;
                if ($d['fahrenheit'] || self::fahrenheit($d['kopf'][$s] . ' ' . ($f[$s] ?? '') . ' ' . $fuehler)) $w = ($w - 32) / 1.8;
                if ($w < -90 || $w > 120) continue;
                $gelesen = true;
                $t = self::unix($lokal, $d['utc'], $vorher[$key] ?? null, $d, $rueck, $j, $winter);
                if ($t > $jetzt + 3600) { $aus['zukunft']++; continue; }
                if ($t < 946684800) { $aus['unlesbar']++; continue; }
                $w = (int)round($w * 100);
                // Zwei verschiedene Werte zur selben Minute: beide behalten, sonst ginge der zweite (vielleicht der zu warme) verloren.
                if (($vorher[$key] ?? null) === $t && end($aus['reihen'][$key]['wert']) !== $w) $t++;
                $vorher[$key] = $t;
                if (!isset($aus['reihen'][$key])) {
                    if (count($aus['reihen']) >= 40) continue;
                    $aus['reihen'][$key] = ['name' => self::reihenName($d, $s, $fuehler), 'spalte' => $s, 'fuehler' => $fuehler, 'zeit' => [], 'wert' => []];
                }
                $aus['reihen'][$key]['zeit'][] = $t;
                $aus['reihen'][$key]['wert'][] = $w;
            }
            if (!$gelesen) $aus['leer']++;
        }
        return $aus;
    }

    /**
     * Reiht die Messreihen: höchste Punktzahl = wahrscheinlich der Fühler im Kühlschrank.
     * @return array<string,array{name:string,punkte:int,median:int,min:int,max:int,anzahl:int,erste:int,letzte:int}>
     */
    public static function vorschlag(array $d, array $reihen, int $min = 200, int $max = 800): array {
        $o = [];
        foreach ($reihen as $key => $r) {
            if (!$r['wert']) continue;
            $name = $d['kopf'][$r['spalte']] . ' ' . $r['fuehler'];
            if ($r['fuehler'] !== '' && preg_match(self::NIE, $r['fuehler'])) continue;
            $w = $r['wert'];
            sort($w);
            $median = $w[intdiv(count($w), 2)];
            $p = (preg_match(self::KABEL, $name) ? 3 : 0) + (preg_match(self::TEMP, $name) ? 2 : 0) - (preg_match(self::INNEN, $name) ? 2 : 0);
            $p += $median >= $min - 100 && $median <= $max + 100 ? 4 : ($median >= $min - 500 && $median <= $max + 400 ? 1 : -3);
            $o[$key] = ['name' => $r['name'], 'punkte' => $p, 'median' => $median, 'min' => $w[0], 'max' => $w[count($w) - 1], 'anzahl' => count($w), 'erste' => min($r['zeit']), 'letzte' => max($r['zeit'])];
        }
        uasort($o, static fn(array $a, array $b): int => $b['punkte'] <=> $a['punkte'] ?: $b['anzahl'] <=> $a['anzahl']);
        return $o;
    }

    // ---- Zeichensatz und Tabelle -------------------------------------------------------------------------------------

    private static function text(string $b): string {
        if (str_starts_with($b, "\xEF\xBB\xBF")) $b = substr($b, 3);
        elseif (str_starts_with($b, "\xFF\xFE")) return (string)mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16LE');
        elseif (str_starts_with($b, "\xFE\xFF")) return (string)mb_convert_encoding(substr($b, 2), 'UTF-8', 'UTF-16BE');
        else {
            // UTF-16 ohne Kennung: jedes zweite Zeichen ist null
            $p = substr($b, 0, 400);
            $l = strlen($p);
            if ($l >= 8) {
                $gerade = $ungerade = 0;
                for ($i = 0; $i < $l; $i++) if ($p[$i] === "\0") { if ($i % 2) $ungerade++; else $gerade++; }
                if ($ungerade > $l / 4 && $gerade < $l / 20) return (string)mb_convert_encoding($b, 'UTF-8', 'UTF-16LE');
                if ($gerade > $l / 4 && $ungerade < $l / 20) return (string)mb_convert_encoding($b, 'UTF-8', 'UTF-16BE');
            }
        }
        return mb_check_encoding($b, 'UTF-8') ? $b : (string)mb_convert_encoding($b, 'UTF-8', 'Windows-1252');
    }

    /** @return list<string> */
    private static function felder(string $zeile, string $trenn): array {
        $f = str_contains($zeile, '"') ? str_getcsv($zeile, $trenn, '"', '') : explode($trenn, $zeile);
        foreach ($f as $i => $x) $f[$i] = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', (string)$x));
        while (count($f) > 1 && end($f) === '') array_pop($f);   // Trennzeichen am Zeilenende
        return $f;
    }

    /** Trennzeichen, erste Datenzeile und Zahl der Spalten: dort beginnt die Tabelle, wo Zeilen ein Datum, eine Uhrzeit und eine Zahl haben. */
    private static function tabelle(array $zeilen, string $fest): array {
        $best = null;
        $n = count($zeilen);
        foreach ($fest !== '' ? [$fest] : [';', "\t", ',', '|'] as $t) {
            $treffer = 0; $ab = -1; $breite = []; $allein = null; $davor = '';
            for ($i = 0, $gelesen = 0; $i < $n && $i < 3000 && $gelesen < 60; $i++) {
                if (trim($zeilen[$i]) === '') continue;
                $f = self::felder($zeilen[$i], $t);
                $ok = count($f) >= 2 && self::datenzeile($f);
                if ($ok) { if ($ab < 0) $ab = $i; $treffer++; $breite[count($f)] = ($breite[count($f)] ?? 0) + 1; }
                // Eine einzelne passende Zeile ist eher eine Angabe über der Tabelle („Erstellt; 01.07.2026 07:00; 4320 Werte“).
                // Eine Zeile ohne Spalten („Verbindung verloren“) unterbricht die Tabelle dagegen nicht.
                elseif ($treffer === 1 && count($f) >= 2 && $zeilen[$i] !== $davor) { $allein ??= [$ab, $breite]; $treffer = 0; $ab = -1; $breite = []; }
                if ($ab >= 0) $gelesen++; else $davor = $zeilen[$i];
            }
            if ($treffer === 0 && $allein) { [$ab, $breite] = $allein; $treffer = 1; }
            if ($treffer === 0) continue;
            arsort($breite);
            // Mehr Datenzeilen gewinnen; bei Gleichstand die Reihenfolge oben (ein Komma steckt oft nur in den Zahlen).
            if ($best === null || $treffer > $best[3] * 1.2) $best = [$t, $ab, (int)max(array_keys($breite)), $treffer];
        }
        if ($best === null) throw new \InvalidArgumentException('In der Datei wurde keine Tabelle mit Zeitpunkt und Temperatur gefunden.');
        return [$best[0], $best[1], $best[2]];
    }

    private static function datenzeile(array $f): bool {
        $zeit = $datum = $uhr = $zahl = false;
        foreach (array_slice($f, 0, 60) as $x) {
            if ($x === '') continue;
            if (preg_match('/^' . self::DATUM . '[\sT,]+' . self::UHR . '$/u', $x) || preg_match('/^(9\d{8}|1\d{9}|1\d{12})$/D', $x) || self::monatsname($x) !== null) $zeit = true;
            elseif (preg_match('/^' . self::DATUM . '$/u', $x)) $datum = true;
            elseif (preg_match('/^' . self::UHR . '$/u', $x)) $uhr = true;
            elseif (self::zahl($x) !== null || self::fehlt($x)) $zahl = true;
        }
        return ($zeit || ($datum && $uhr)) && $zahl;
    }

    /** Zweite Kopfzeile nur mit Einheiten („;;°C;%“) */
    private static function istEinheitenzeile(array $f): bool {
        $voll = array_filter($f, static fn(string $x): bool => $x !== '');
        return $voll && !array_filter($voll, static fn(string $x): bool => !preg_match('/^[\[(]?(°\s?[CF]|%|C|F|hPa|V|ppm)[\])]?$/uD', $x));
    }

    /** Komma als Trennzeichen und zugleich in den Zahlen: Dann ist nicht zu erkennen, was zusammengehört. */
    private static function kommaPruefen(string $trenn, array $kopf, array $probe): void {
        if ($trenn !== ',' || !array_filter($kopf)) return;
        $spaltenKopf = count(array_filter($kopf, static fn(string $s): bool => $s !== ''));
        $mehr = count(array_filter($probe, static fn(array $f): bool => count($f) > $spaltenKopf));
        if ($mehr > count($probe) / 2) throw new \InvalidArgumentException('In dieser Datei trennt das Komma die Spalten und steht zugleich in den Zahlen. Bitte am Messgerät das Trennzeichen Semikolon wählen.');
    }

    // ---- Zeit --------------------------------------------------------------------------------------------------------

    /** @return array{spalten:list<int>,art:string,folge:string} art = eins|zwei|unix|ms|name, folge = tmj|mtj|jmt */
    private static function zeitSpalten(array $probe, array $kopf): array {
        $n = count($kopf);
        $anteil = static function (int $i, string $re) use ($probe): float {
            $t = 0;
            foreach ($probe as $f) if (preg_match($re, $f[$i] ?? '')) $t++;
            return $t / max(1, count($probe));
        };
        $voll = '/^' . self::DATUM . '[\sT,]+' . self::UHR . '$/u';
        // „19.06.2026 00:00:00“ neben einer eigenen Spalte mit der Uhrzeit ist nur das Datum.
        $uhrDa = false;
        for ($i = 0; $i < $n; $i++) $uhrDa = $uhrDa || $anteil($i, '/^' . self::UHR . '$/u') >= 0.6;
        for ($i = 0; $i < $n; $i++) if ($anteil($i, $voll) >= 0.6 && !($uhrDa && $anteil($i, '/[\sT]0{1,2}:00(?::00)?$/') >= 0.95)) return ['spalten' => [$i], 'art' => 'eins', 'folge' => self::folge($probe, $i, $voll)];
        for ($i = 0; $i < $n; $i++) if (count(array_filter($probe, static fn(array $f): bool => self::monatsname($f[$i] ?? '') !== null)) >= count($probe) * 0.6) return ['spalten' => [$i], 'art' => 'name', 'folge' => 'tmj'];
        $nurDatum = '/^' . self::DATUM . '(?:[\sT]+0{1,2}:00(?::00)?)?$/u';
        for ($i = 0; $i < $n; $i++) {
            if ($anteil($i, $nurDatum) < 0.6) continue;
            for ($j = 0; $j < $n; $j++) if ($j !== $i && $anteil($j, '/^' . self::UHR . '$/u') >= 0.6) return ['spalten' => [$i, $j], 'art' => 'zwei', 'folge' => self::folge($probe, $i, $nurDatum)];
        }
        for ($i = 0; $i < $n; $i++) {
            if ($anteil($i, '/^1\d{12}$/D') >= 0.6) return ['spalten' => [$i], 'art' => 'ms', 'folge' => ''];
            if ($anteil($i, '/^(9\d{8}|1\d{9})$/D') >= 0.6) return ['spalten' => [$i], 'art' => 'unix', 'folge' => ''];
        }
        throw new \InvalidArgumentException('In der Datei wurde keine Spalte mit Datum und Uhrzeit gefunden.');
    }

    /** Reihenfolge von Tag, Monat und Jahr. Mit Punkt ist es immer deutsch; bei Schrägstrich entscheiden Zahlen über 12, sonst die gleichmäßigere Folge. */
    private static function folge(array $probe, int $spalte, string $re): string {
        $tmj = $mtj = 0;
        $liste = [];
        foreach ($probe as $f) {
            if (!preg_match($re, $f[$spalte] ?? '', $m)) continue;
            if (strlen($m[1]) === 4) return 'jmt';
            if ($m[2] === '.') return 'tmj';
            if ((int)$m[1] > 12) $tmj++;
            if ((int)$m[3] > 12) $mtj++;
            if (!empty($m[8])) $mtj += 0.1;   // 3:05 PM ist amerikanisch
            $liste[] = [(int)$m[1], (int)$m[3], (int)$m[4]];
        }
        if ($tmj !== $mtj && ($tmj >= 1 || $mtj >= 0.1)) return $tmj > $mtj ? 'tmj' : 'mtj';
        $spruenge = static function (int $tag, int $monat) use ($liste): int {
            $s = 0; $vor = null;
            foreach ($liste as $x) { $t = $x[2] * 372 + $x[$monat] * 31 + $x[$tag]; if ($vor !== null && abs($t - $vor) > 2) $s++; $vor = $t; }
            return $s;
        };
        $a = $spruenge(1, 0); $b = $spruenge(0, 1);
        if ($a !== $b || !$liste) return $a < $b ? 'mtj' : 'tmj';
        // Ein einzelner Tag wie 07/03/2026: Ein Bericht ist nie aus der Zukunft und meist von gestern.
        $l = end($liste); $j = $l[2] < 100 ? $l[2] + 2000 : $l[2]; $jetzt = Kuehl::jetzt();
        $weit = static function (int $tag, int $monat) use ($j, $jetzt): int { $x = gmmktime(0, 0, 0, $monat, $tag, $j); return $x > $jetzt + 86400 ? PHP_INT_MAX : abs($jetzt - $x); };
        return $weit($l[1], $l[0]) < $weit($l[0], $l[1]) ? 'mtj' : 'tmj';
    }

    private static function monatsname(string $x): ?array {
        // „Jun 19, 2026 1:05 PM“ wie „19 Jun 2026 1:05 PM“ lesen
        if (!preg_match('/\d/', $x) || !preg_match('/[^\W\d_]{3}/u', $x)) return null;
        $x = preg_replace('/^((?:[^\W\d_]{2,10}[.,]{0,2}\s+)?)([^\W\d_]{3,9})\.?\s+(\d{1,2}),?\s+(\d{4})/u', '$1$3 $2 $4', $x) ?? $x;
        if (!preg_match('/^(?:[^\W\d_]{2,10}[.,]{0,2}\s+)?(\d{1,2})\.?[\s-]+([^\W\d_]{3,9})\.?[\s-]+(\d{4})[\sT,]+' . self::UHR . '$/u', $x, $m)) return null;
        $mo = self::MONATE[mb_strtolower(mb_substr($m[2], 0, 3))] ?? 0;
        return $mo ? self::teile((int)$m[3], $mo, (int)$m[1], $m, 4) : null;
    }

    /** @return ?array{0:int,1:int,2:int,3:int,4:int,5:int,6:?int} Jahr, Monat, Tag, Stunde, Minute, Sekunde, Versatz zu UTC in Sekunden */
    private static function teile(int $j, int $mo, int $t, array $m, int $ab): ?array {
        $h = (int)($m[$ab] ?? 0); $mi = (int)($m[$ab + 1] ?? 0); $s = (int)($m[$ab + 2] ?? 0);
        $ap = strtolower($m[$ab + 3] ?? '');
        if ($ap !== '') { if ($h < 1 || $h > 12) return null; $h = $h % 12 + ($ap[0] === 'p' ? 12 : 0); }
        if ($j < 100) $j += 2000;
        if (!checkdate($mo, $t, max(1, $j)) || $h > 24 || $mi > 59 || $s > 60) return null;
        $zone = strtoupper($m[$ab + 4] ?? '');
        $versatz = match (true) {
            $zone === '' => null,
            in_array($zone, ['Z', 'UTC', 'GMT'], true) => 0,
            in_array($zone, ['MEZ', 'CET'], true) => 3600,
            in_array($zone, ['MESZ', 'CEST'], true) => 7200,
            default => ($zone[0] === '-' ? -1 : 1) * ((int)substr($zone, 1, 2) * 3600 + (int)substr($zone, -2) * 60),
        };
        return [$j, $mo, $t, $h, $mi, $s, $versatz];
    }

    private static function zeit(array $f, array $z): ?array {
        $x = $f[$z['spalten'][0]] ?? '';
        if ($z['art'] === 'unix' || $z['art'] === 'ms') return preg_match('/^\d{9,13}$/D', $x) ? [0, 0, 0, 0, 0, $z['art'] === 'ms' ? intdiv((int)$x, 1000) : (int)$x, 0] : null;
        if ($z['art'] === 'name') return self::monatsname($x);
        if ($z['art'] === 'zwei') {
            if (!preg_match('/^' . self::DATUM . '/u', $x, $m) || !preg_match('/^' . self::UHR . '$/u', $f[$z['spalten'][1]] ?? '', $u)) return null;
            for ($i = 1; $i <= 5; $i++) $m[4 + $i] = $u[$i] ?? '';
        } elseif (!preg_match('/^' . self::DATUM . '[\sT,]+' . self::UHR . '$/u', $x, $m)) return null;
        [$j, $mo, $t] = match ($z['folge']) { 'jmt' => [$m[1], $m[3], $m[4]], 'mtj' => [$m[4], $m[1], $m[3]], default => [$m[4], $m[3], $m[1]] };
        return self::teile((int)$j, (int)$mo, (int)$t, $m, 5);
    }

    /** Mögliche Zeitpunkte zu einer Ortszeit: sonst einer, in der doppelten Stunde im Herbst zwei (erst Sommer-, dann Winterzeit). */
    private static function moeglich(array $l): array {
        static $merk = [];
        $key = $l[0] * 1000000 + $l[1] * 10000 + $l[2] * 100 + $l[3];
        if (!isset($merk[$key])) {
            if (count($merk) > 60000) $merk = [];
            $gm = gmmktime($l[3], 0, 0, $l[1], $l[2], $l[0]);
            $v = array_unique([(int)date('Z', $gm - 86400), (int)date('Z', $gm + 86400)]);
            $ok = array_values(array_filter($v, static fn(int $x): bool => (int)date('Z', $gm - $x) === $x));
            // Diese Stunde gibt es im Frühjahr nicht: Das Gerät hat nicht umgestellt, also zählt der Versatz von vorher.
            $merk[$key] = array_map(static fn(int $x): int => $gm - $x, $ok ?: [reset($v)]);
            sort($merk[$key]);
        }
        return $merk[$key];
    }

    private static function unix(array $l, bool $utc, ?int $vorher, array $d, bool $rueck, int $j, bool &$winter): int {
        $rest = $l[4] * 60 + $l[5];
        if ($l[0] === 0) return $l[5];
        if ($l[6] !== null || $utc) return gmmktime($l[3], $l[4], $l[5], $l[1], $l[2], $l[0]) - ($l[6] ?? 0);
        $m = self::moeglich($l);
        if (count($m) === 1) {
            $t = $m[0] + $rest;
            // Werte aus der Stunde, die es im Frühjahr nicht gibt: Die Uhr des Geräts steht noch auf Winterzeit, bis sie nachgestellt wird.
            if ((int)date('G', $t) !== $l[3] % 24) { $winter = true; return $t; }
            if ($winter && $vorher !== null && $t <= $vorher) return $t + 3600;
            $winter = false;
            return $t;
        }
        if ($vorher !== null) return $m[0] + $rest > $vorher ? $m[0] + $rest : $m[1] + $rest;
        // Die Datei beginnt mitten in der doppelten Stunde: Springt die Uhr darin noch zurück, war es die erste.
        $vor = $rest; $n = count($d['zeilen']);
        for ($i = $j + 1; $i < $n && $i < $j + 2000; $i++) {
            $x = self::zeit(self::felder($d['zeilen'][$rueck ? $n - 1 - $i : $i], $d['trenn']), $d['zeit']);
            if ($x === null) continue;
            if ($x[3] !== $l[3] || $x[2] !== $l[2]) break;
            if ($x[4] * 60 + $x[5] < $vor) return $m[0] + $rest;
            $vor = $x[4] * 60 + $x[5];
        }
        return $m[1] + $rest;
    }

    private static function absteigend(array $d): bool {
        $n = count($d['zeilen']);
        $finde = function (int $von, int $schritt) use ($d, $n): ?int {
            for ($i = $von, $c = 0; $i >= 0 && $i < $n && $c < 200; $i += $schritt, $c++) {
                $l = self::zeit(self::felder($d['zeilen'][$i], $d['trenn']), $d['zeit']);
                if ($l !== null) return $l[0] === 0 ? $l[5] : gmmktime($l[3], $l[4], $l[5], $l[1], $l[2], $l[0]) - ($l[6] ?? 0);
            }
            return null;
        };
        $a = $finde(0, 1); $b = $finde($n - 1, -1);
        return $a !== null && $b !== null && $a > $b;
    }

    // ---- Spalten -----------------------------------------------------------------------------------------------------

    /** Zahl mit Komma oder Punkt, gern mit Einheit; null = keine Zahl. */
    private static function zahl(string $x): ?float {
        if (!preg_match('/^([+\-\x{2212}\x{2013}]?)\s?(\d{1,6})(?:[.,](\d{1,8}))?\s?(?:°\s?[CF]?|[CF])?$/uD', $x, $m)) return null;
        return ($m[1] === '' || $m[1] === '+' ? 1 : -1) * (float)($m[2] . '.' . ($m[3] ?? '0'));
    }

    /** Ausdrücklich kein Wert („--“, „n/a“, „---.-“) */
    private static function fehlt(string $x): bool { return (bool)preg_match('/^(-{1,}[.,]?-*|\*+|n\/?a|nan|null|ol|err(or)?|kein wert)$/iD', $x); }

    public static function fahrenheit(string $x): bool { return (bool)preg_match('/°\s?F\b|\(F\)|\[F\]|fahrenheit|\d\s?F\s*$|\btemp(?:erature|eratur|\.)?[\s_-]*F\b/iu', $x) || preg_match('/\bTemp(?:erature)?F\b/u', $x) === 1; }

    /** Spalten mit Kleinst- und Höchstwerten, die sich ändern (keine Grenzwerte): Dann ist die Hauptspalte ein Mittelwert und glättet Spitzen. */
    private static function spannen(array $probe, array $kopf): array {
        return array_filter(array_keys($kopf), static fn(int $i): bool => preg_match('/\bmin\b|\bmax\b|minimum|maximum/iu', $kopf[$i]) === 1 && !preg_match('/grenz|limit|schwell|threshold|alarm|feucht|humid|%/iu', $kopf[$i])
            && count(array_unique(array_filter(array_column($probe, $i), static fn(string $x): bool => self::zahl($x) !== null))) > 1);
    }

    private static function namenSpalten(array $probe, array $kopf, array $zeit): array {
        $o = [];
        foreach ($kopf as $i => $k) {
            if (in_array($i, $zeit, true)) continue;
            $w = array_filter(array_map(static fn(array $f): string => $f[$i] ?? '', $probe), static fn(string $x): bool => $x !== '');
            if (!$w) continue;
            $zahlen = count(array_filter($w, static fn(string $x): bool => self::zahl($x) !== null));
            $verschieden = count(array_unique($w));
            if ($verschieden > 40) continue;
            $klingt = (bool)preg_match(self::NAMENSSPALTE, $k) && !preg_match(self::TEMP, $k);
            // Zahlen nur, wenn die Überschrift nach Fühler klingt und es wenige verschiedene ganze Zahlen sind („Kanal“ 1, 2, 3)
            if ($klingt && ($zahlen < count($w) / 2 || ($verschieden <= 12 && !preg_grep('/[.,]/', $w)))) $o[] = $i;
            elseif ($k === '' && $zahlen === 0 && $verschieden >= 1 && $verschieden <= 12 && !array_filter($w, self::fehlt(...))) $o[] = $i;
        }
        return array_slice($o, 0, 4);
    }

    private static function wertSpalten(array $probe, array $kopf, array $andere): array {
        $o = [];
        foreach ($kopf as $i => $k) {
            if (in_array($i, $andere, true)) continue;
            if ($k !== '' && preg_match(self::NIE, $k) && !preg_match(self::KABEL, $k)) continue;
            if (preg_match('/feucht|humid|%|taupunkt|dew|batter|alarm|status/iu', $k)) continue;
            $zahl = $voll = $bruch = $ausser = 0; $laufend = true; $vor = null;
            foreach ($probe as $f) {
                $x = $f[$i] ?? '';
                if ($x === '' || self::fehlt($x)) continue;
                $voll++;
                if (str_contains($x, '%')) continue;
                $w = self::zahl($x);
                if ($w === null) continue;
                if ($w < -90 || $w > 250) { $ausser++; continue; }   // Fehlerwerte wie 999,9 oder −327,7
                $zahl++;
                if (preg_match('/[.,]/', $x)) $bruch++;
                if ($vor !== null && $w !== $vor + 1 && $w !== $vor - 1) $laufend = false;
                $vor = $w;
            }
            if ($zahl === 0 || $zahl + $ausser < $voll * 0.6 || $zahl < $ausser) continue;
            if ($bruch === 0 && $laufend && $zahl > 3 && !preg_match(self::TEMP, $k)) continue;   // laufende Nummer
            $o[] = $i;
        }
        return array_slice($o, 0, 12);
    }

    private static function reihenName(array $d, int $s, string $fuehler): string {
        $k = $d['kopf'][$s] !== '' ? $d['kopf'][$s] : 'Spalte ' . ($s + 1);
        return mb_substr($fuehler !== '' ? $fuehler . ' (' . $k . ')' : $k, 0, 160);
    }
}
