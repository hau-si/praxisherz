<?php
declare(strict_types=1);
namespace PraxisherzKasse;

/**
 * Eigene Rechnungsvorlagen für den Rechnungseingang (vKasse): Es kann mehrere Rechnungsformate aus T2med geben. Eine Vorlage hat ein
 * Erkennungsmerkmal (Text, der nur auf dieser Rechnungsart steht) und je Feld die Beschriftung vor dem Wert („Beleg-Nr.“, „Zu zahlen:“).
 * Gelesen wird über die Beschriftungen wie bei der eingebauten T2med-Liquidation (T2medInvoice), nicht über feste Stellen der Seite.
 *
 * Angelegt wird eine Vorlage aus einer nicht erkannten Rechnung: Auf der Seitenvorschau zieht man ein Rechteck um den Wert; auswahl()
 * liest die Wörter darin (Textebene, sonst Texterkennung) und schlägt die Wörter links davon (oder darüber) als Beschriftung vor.
 * Gespeichert werden nur Name, Merkmal und Beschriftungen – nie Werte, Namen oder die Rechnung selbst.
 */
final class Rechnungsvorlagen {
    /** Felder einer Vorlage; patient/birth: Name und Geburtsdatum zusammen („Name, TT.MM.JJJJ“) oder mit eigener Beschriftung fürs Datum. */
    public const FELDER = ['number' => 'Rechnungsnummer', 'date' => 'Rechnungsdatum', 'total' => 'Gesamtbetrag', 'patient' => 'Patient (Name, Geburtsdatum)',
        'birth' => 'Geburtsdatum (falls getrennt)', 'transfer' => 'Zahlbetrag (Gegenprobe)'];
    public const PFLICHT = ['number', 'date', 'total', 'patient'];
    private const MAX = 20;
    private const DPI = 100;   // gleich InvoiceReview::page (Seitenvorschau)

    public function __construct(private Database $db) {}

    /** @return list<array{id:string,name:string,merkmal:string,labels:array,treffer:int,zuletzt:?int}> */
    public function alle(): array {
        $out = [];
        foreach ($this->db->query('SELECT * FROM invoice_templates ORDER BY created_at, id')->fetchAll() as $r) {
            $labels = json_decode((string)$r['labels'], true);
            $out[] = ['id' => (string)$r['id'], 'name' => (string)$r['name'], 'merkmal' => (string)$r['marker'], 'labels' => is_array($labels) ? $labels : [],
                'treffer' => (int)$r['hits'], 'zuletzt' => $r['last_hit'] !== null ? (int)$r['last_hit'] : null];
        }
        return $out;
    }

    /** Für T2medInvoice::fromPdf. */
    public function fuerErkennung(): array {
        return array_map(fn($v) => ['id' => $v['id'], 'name' => $v['name'], 'merkmal' => $v['merkmal'], 'labels' => $v['labels']], $this->alle());
    }

    public function treffer(string $id): void {
        if ($id !== '') $this->db->query('UPDATE invoice_templates SET hits=hits+1, last_hit=? WHERE id=?', [time(), $id]);
    }

    /** Eingaben prüfen: Name, Merkmal (3–80 Zeichen) und je Feld bis zu 5 Beschriftungen (je höchstens 60 Zeichen); Pflichtfelder brauchen eine. */
    public static function pruefen(array $in): array {
        $text = fn($v) => trim((string)preg_replace('/\s+/u', ' ', is_scalar($v) ? (string)$v : ''));
        $name = $text($in['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 60 || preg_match('/[<>\x00-\x1f]/', $name)) throw new Problem('Bitte einen Namen für die Vorlage eintragen (höchstens 60 Zeichen).', 422);
        $merkmal = $text($in['merkmal'] ?? '');
        if (mb_strlen($merkmal) < 3 || mb_strlen($merkmal) > 80) throw new Problem('Das Erkennungsmerkmal muss 3 bis 80 Zeichen lang sein (ein Text, der nur auf dieser Rechnungsart steht).', 422);
        $labels = [];
        foreach (array_keys(self::FELDER) as $f) {
            $liste = $in['labels'][$f] ?? [];
            if (is_string($liste)) $liste = preg_split('/\R/u', $liste) ?: [];
            $werte = [];
            foreach ((array)$liste as $l) {
                $l = $text($l);
                if ($l === '') continue;
                if (mb_strlen($l) > 60 || preg_match('/[<>]/', $l)) throw new Problem('Beschriftung „' . mb_substr($l, 0, 30) . '…“ ist zu lang (höchstens 60 Zeichen).', 422);
                if (!in_array($l, $werte, true)) $werte[] = $l;
            }
            if (count($werte) > 5) throw new Problem('Höchstens 5 Beschriftungen je Feld.', 422);
            if (in_array($f, self::PFLICHT, true) && !$werte) throw new Problem('Für „' . self::FELDER[$f] . '“ fehlt die Beschriftung.', 422);
            $labels[$f] = $werte;
        }
        return ['name' => $name, 'merkmal' => $merkmal, 'labels' => $labels];
    }

    /** Neue Vorlage anlegen oder bestehende ändern; Kennung zurück. */
    public function speichern(array $in): string {
        $v = self::pruefen($in);
        $id = (string)($in['id'] ?? '');
        $jetzt = time();
        if ($id !== '') {
            if (!preg_match('/^[a-f0-9]{16}$/D', $id) || !$this->db->one('SELECT 1 AS x FROM invoice_templates WHERE id=?', [$id])) throw new Problem('Diese Vorlage gibt es nicht (mehr).', 404);
            $this->db->query('UPDATE invoice_templates SET name=?, marker=?, labels=?, updated_at=? WHERE id=?', [$v['name'], $v['merkmal'], json_encode($v['labels'], JSON_UNESCAPED_UNICODE), $jetzt, $id]);
            return $id;
        }
        if ((int)$this->db->one('SELECT COUNT(*) AS n FROM invoice_templates')['n'] >= self::MAX) throw new Problem('Höchstens ' . self::MAX . ' Rechnungsvorlagen.', 409);
        $id = bin2hex(random_bytes(8));
        $this->db->query('INSERT INTO invoice_templates(id,name,marker,labels,created_at,updated_at) VALUES(?,?,?,?,?,?)', [$id, $v['name'], $v['merkmal'], json_encode($v['labels'], JSON_UNESCAPED_UNICODE), $jetzt, $jetzt]);
        return $id;
    }

    public function loeschen(string $id): void {
        if (!preg_match('/^[a-f0-9]{16}$/D', $id)) throw new Problem('Ungültige Auswahl.', 422);
        $this->db->query('DELETE FROM invoice_templates WHERE id=?', [$id]);
    }

    /**
     * Probe: Liest jede PDF nur mit dieser (noch ungespeicherten) Vorlage. Je Datei Ergebnis oder Fehler (Werte nur für die erste,
     * die gerade bearbeitete Rechnung; bei den übrigen nur ja/nein, damit keine fremden Patientendaten angezeigt werden).
     * @param array<string,string> $dateien Kennung => Pfad
     */
    public static function probe(array $vorlage, array $dateien, int $maxCents, array $labels = [], float $sekunden = 0): array {
        $v = ['id' => 'probe', 'name' => $vorlage['name'], 'merkmal' => $vorlage['merkmal'], 'labels' => $vorlage['labels']];
        $out = [];
        $ende = $sekunden > 0 ? microtime(true) + $sekunden : null;
        $erste = true;
        foreach ($dateien as $id => $datei) {
            // Zeitgrenze (Texterkennung ist auf dem Server langsam): die erste Rechnung immer, weitere nur, solange Zeit ist.
            if (!$erste && $ende !== null && microtime(true) > $ende) { $out[$id] = ['ok' => false, 'fehler' => 'nicht geprüft', 'offen' => true]; continue; }
            $erste = false;
            $pdf = (string)@file_get_contents($datei);
            try {
                $r = T2medInvoice::fromPdf($pdf, $maxCents, $labels, [$v]);
                if (T2medInvoice::$lastVorlage !== 'probe') throw new Problem(T2medInvoice::passendeVorlagen(T2medInvoice::$lastText, [$v]) ? 'Mit der eingebauten Vorlage gelesen, nicht mit dieser.' : 'Das Erkennungsmerkmal steht nicht auf der Rechnung.', 422);
                $out[$id] = ['ok' => true, 'werte' => $r];
            } catch (Problem $e) {
                $out[$id] = ['ok' => false, 'fehler' => $e->getMessage()];
            }
        }
        return $out;
    }

    /**
     * Rechteck auf der Seitenvorschau (Pixel bei DPI) → gelesener Wert und vorgeschlagene Beschriftung.
     * @return array{wert:string,beschriftung:string,quelle:string}
     */
    public static function auswahl(string $datei, int $seite, float $x0, float $y0, float $x1, float $y1, ?string $cacheOrdner = null): array {
        if ($seite < 1 || $seite > 4) throw new Problem('Diese Seite gibt es nicht.', 422);
        $k = 72 / self::DPI;
        [$x0, $x1] = [min($x0, $x1) * $k, max($x0, $x1) * $k];
        [$y0, $y1] = [min($y0, $y1) * $k, max($y0, $y1) * $k];
        if ($x1 - $x0 < 3 || $y1 - $y0 < 3) throw new Problem('Bitte ein Rechteck um den Wert ziehen.', 422);
        [$auf, $quelle] = self::woerter($datei, $seite, $cacheOrdner);
        $drin = array_values(array_filter($auf, function ($w) use ($x0, $y0, $x1, $y1) {
            $cx = ($w['x0'] + $w['x1']) / 2; $cy = ($w['y0'] + $w['y1']) / 2;
            return $cx >= $x0 && $cx <= $x1 && $cy >= $y0 && $cy <= $y1;
        }));
        $wert = self::zeilenText($drin);
        // Beschriftung: Wörter derselben Zeile links vom Rechteck – das nächste darf weiter weg stehen (zweispaltige Rechnungen,
        // „vom          29.11.2026“, bis 200 pt), die übrigen Wörter der Beschriftung stehen eng beisammen (je höchstens 12 pt, bis 5 Wörter) …
        $links = array_filter($auf, function ($w) use ($x0, $y0, $y1) {
            $cy = ($w['y0'] + $w['y1']) / 2;
            return $w['x1'] <= $x0 + 1 && $cy >= $y0 - 2 && $cy <= $y1 + 2;
        });
        usort($links, fn($a, $b) => $b['x1'] <=> $a['x1']);
        $teil = []; $grenze = $x0;
        foreach ($links as $w) {
            if ($grenze - $w['x1'] > ($teil ? 12 : 200) || count($teil) >= 5) break;
            array_unshift($teil, $w['text']);
            $grenze = $w['x0'];
        }
        // … sonst die Zeile direkt darüber, soweit sie über dem Rechteck steht.
        if (!$teil) {
            $oben = array_filter($auf, fn($w) => $w['y1'] <= $y0 + 1 && $w['y1'] >= $y0 - 28 && $w['x1'] >= $x0 - 10 && $w['x0'] <= $x1 + 10);
            if ($oben) {
                $y = max(array_column($oben, 'y1'));
                $teil = array_column(self::sortiert(array_filter($oben, fn($w) => abs($w['y1'] - $y) < 4)), 'text');
            }
        }
        return ['wert' => mb_substr($wert, 0, 200), 'beschriftung' => mb_substr(implode(' ', $teil), 0, 60), 'quelle' => $quelle];
    }

    private static function sortiert(array $w): array {
        $w = array_values($w);
        usort($w, fn($a, $b) => [round($a['y0'] / 4), $a['x0']] <=> [round($b['y0'] / 4), $b['x0']]);
        return $w;
    }
    private static function zeilenText(array $w): string {
        $zeilen = [];
        foreach (self::sortiert($w) as $x) $zeilen[(string)round($x['y0'] / 4)][] = $x['text'];
        return implode(' ', array_map(fn($z) => implode(' ', $z), $zeilen));
    }

    private static function tool(string $name): ?string {
        foreach (['/usr/bin/', '/usr/local/bin/', '/opt/homebrew/bin/'] as $dir) if (is_executable($dir . $name)) return $dir . $name;
        return null;
    }

    /**
     * Wörter einer Seite mit Lage in Punkt: Textebene, sonst Texterkennung nur dieser Seite. Mit $cacheOrdner wird das Ergebnis je Rechnung
     * und Seite gemerkt (cache-<sha256>-w<seite>.json, 0600): Die Texterkennung dauert auf dem Server oft eine halbe Minute je Seite,
     * jedes weitere Rechteck auf derselben Seite ist dann sofort da. @return array{0:list<array>,1:string}
     */
    public static function woerter(string $datei, int $seite = 1, ?string $cacheOrdner = null): array {
        $cache = $cacheOrdner !== null && is_dir($cacheOrdner) ? $cacheOrdner . '/cache-' . hash_file('sha256', $datei) . '-w' . $seite . '.json' : null;
        if ($cache !== null && is_file($cache)) {
            $d = json_decode((string)file_get_contents($cache), true);
            if (is_array($d) && isset($d['woerter'], $d['quelle'])) return [$d['woerter'], (string)$d['quelle']];
        }
        $w = self::ausText($datei, $seite); $quelle = 'Textebene';
        if (!$w) {
            $w = self::ausTexterkennung($datei, $seite); $quelle = 'Texterkennung';
            if ($w === null) throw new Problem('Die Rechnung enthält keinen Text, und die Texterkennung ist nicht eingerichtet.', 503);
        }
        if ($cache !== null && @file_put_contents($cache, (string)json_encode(['woerter' => $w, 'quelle' => $quelle], JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) @chmod($cache, 0600);
        return [$w, $quelle];
    }

    private static function ausText(string $datei, int $seite): array {
        $bin = self::tool('pdftotext');
        if (!$bin) return [];
        $run = Command::run([$bin, '-bbox', '-f', (string)$seite, '-l', (string)$seite, '-enc', 'UTF-8', $datei, '-'], '', 30, 8 * 1024 * 1024);
        if ($run['code'] !== 0 || $run['output'] === '') return [];
        $dom = new \DOMDocument();
        if (!@$dom->loadHTML('<?xml encoding="UTF-8">' . $run['output'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) return [];
        $out = [];
        foreach ($dom->getElementsByTagName('page') as $p) {
            foreach ($p->getElementsByTagName('word') as $n) {
                $t = trim($n->textContent);
                if ($t === '') continue;
                $out[] = ['page' => $seite, 'text' => $t, 'x0' => (float)$n->getAttribute('xmin'), 'y0' => (float)$n->getAttribute('ymin'), 'x1' => (float)$n->getAttribute('xmax'), 'y1' => (float)$n->getAttribute('ymax')];
            }
        }
        return $out;
    }

    private static function ausTexterkennung(string $datei, int $seite): ?array {
        $pdftoppm = self::tool('pdftoppm'); $tesseract = self::tool('tesseract');
        if (!$pdftoppm || !$tesseract) return null;
        $dir = sys_get_temp_dir() . '/ks-vorlage-' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700)) return null;
        try {
            if (Command::run([$pdftoppm, '-r', '300', '-gray', '-png', '-f', (string)$seite, '-l', (string)$seite, '-singlefile', $datei, $dir . '/p'], '', 60, 65536)['code'] !== 0) return null;
            $out = []; $f = 72 / 300;
            foreach (is_file($dir . '/p.png') ? [$dir . '/p.png'] : [] as $bild) {
                $r = Command::run([$tesseract, $bild, 'stdout', '-l', 'deu', '--psm', '6', 'tsv'], '', 90, 8 * 1024 * 1024);
                if ($r['code'] !== 0) return null;
                foreach (explode("\n", $r['output']) as $zeile) {
                    $c = explode("\t", $zeile);
                    if (count($c) < 12 || $c[0] !== '5' || trim($c[11]) === '') continue;
                    $x = (float)$c[6]; $y = (float)$c[7];
                    $out[] = ['page' => $seite, 'text' => trim($c[11]), 'x0' => $x * $f, 'y0' => $y * $f, 'x1' => ($x + (float)$c[8]) * $f, 'y1' => ($y + (float)$c[9]) * $f];
                }
            }
            return $out;
        } catch (Problem) {
            return null;
        } finally {
            foreach (glob($dir . '/*') ?: [] as $x) @unlink($x);
            @rmdir($dir);
        }
    }
}
