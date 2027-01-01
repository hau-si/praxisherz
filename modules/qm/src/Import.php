<?php
declare(strict_types=1);
namespace PraxisherzQm;

/**
 * Übernahme von Word-Dateien, z. B. der QEP-Musterdokumente der KBV: eine .docx-Datei oder ein ZIP mit Ordnern, außerdem der HTML-Export eines
 * Confluence-Bereichs (Atlassian; Seiten werden Dokumente, Seiten mit Unterseiten Ordner). Jede Datei bzw. Seite wird ein Dokument
 * im Status Entwurf (muss angepasst und vidiert werden). Ordner im ZIP bzw. im gewählten Ordner werden als QM-Ordner angelegt. Eine Datei mit
 * gleichem Pfad wird nicht zweimal übernommen.
 */
final class Import {
    public const MAX_UPLOAD = 7_500_000;   // php post_max_size der Module: 8M
    private const MAX_DATEIEN = 500;
    public const MAX_GESAMT = 500_000_000;   // großes ZIP in Teilen (z. B. Export eines Confluence-Bereichs)
    private const MAX_SEITEN = 3000;
    private const ZEIT = 15.0;               // Sekunden je Schritt, damit keine Anfrage an die Zeitgrenze des Webservers stößt

    /**
     * @param string $pfad relativer Pfad der Datei (aus der Ordnerauswahl des Browsers), bestimmt die Unterordner
     * @return array{angelegt:list<array{id:int,titel:string}>, hinweise:list<string>}
     */
    public static function datei(string $bytes, string $pfad, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen = true): array {
        if ($bytes === '' || strlen($bytes) > self::MAX_UPLOAD) throw new \InvalidArgumentException('Datei leer oder größer als 7,5 MB. Große Sammlungen bitte als Ordner wählen (Dateien werden einzeln übertragen).');
        $teile = self::pfadTeile($pfad);
        if (!$teile) throw new \InvalidArgumentException('Dateiname fehlt.');
        $name = array_pop($teile);
        $endung = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($zielordner !== null && !Dokumente::ordner($zielordner)) throw new \InvalidArgumentException('Zielordner nicht gefunden.');
        $tmp = tempnam(Speicher::ordner('tmp'), 'imp');
        if ($tmp === false || file_put_contents($tmp, $bytes) !== strlen($bytes)) throw new \RuntimeException('Zwischenablage nicht beschreibbar.');
        try {
            if (!str_starts_with($bytes, "PK\x03\x04")) throw new \InvalidArgumentException($name . ': keine Word-Datei (.docx) und kein ZIP. Ältere .doc-Dateien bitte in Word als .docx speichern.');
            if ($endung === 'zip') return self::zip($tmp, $teile, $zielordner, $tags, $wer, $ordnerUebernehmen);
            if ($endung !== 'docx') throw new \InvalidArgumentException($name . ': nur .docx und .zip werden übernommen.');
            $ergebnis = ['angelegt' => [], 'hinweise' => []];
            self::eine($tmp, array_merge($teile, [$name]), $zielordner, $tags, $wer, $ordnerUebernehmen, $ergebnis);
            return $ergebnis;
        } finally {
            @unlink($tmp);
        }
    }

    /** @return list<string> */
    private static function pfadTeile(string $pfad): array {
        $out = [];
        foreach (preg_split('#[/\\\\]+#', $pfad) ?: [] as $t) {
            $t = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $t));
            if ($t === '' || $t === '.' || $t === '..') continue;
            $out[] = mb_substr($t, 0, 120);
        }
        return array_slice($out, -8);
    }

    private static function zip(string $datei, array $vorne, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen): array {
        $plan = null;
        $ergebnis = self::bearbeiten($datei, $plan, $vorne, 0, $zielordner, $tags, $wer, $ordnerUebernehmen, null);
        unset($ergebnis['weiter'], $ergebnis['gesamt']);
        return $ergebnis;
    }

    // ---- Große ZIP-Dateien: in Teilen hochladen, dann schrittweise verarbeiten (Confluence-Bereiche sind oft viel größer als 7,5 MB) ----

    /** Ein Teil eines großen ZIPs (höchstens MAX_UPLOAD) an Stelle $ab anhängen. @return array{fertig:bool} */
    public static function teil(string $bytes, string $upload, int $ab, int $groesse, string $login): array {
        if ($groesse < 1 || $groesse > self::MAX_GESAMT) throw new \InvalidArgumentException('Das ZIP ist größer als 500 MB.');
        if ($bytes === '' || strlen($bytes) > self::MAX_UPLOAD || $ab < 0 || $ab + strlen($bytes) > $groesse) throw new \InvalidArgumentException('Teil der Übertragung ungültig.');
        self::aufraeumen();
        $datei = self::uploadDatei($upload, $login);
        clearstatcache(true, $datei);
        if ($ab === 0) { @unlink($datei); @unlink($datei . '.plan.json'); }
        $ist = is_file($datei) ? (int)filesize($datei) : 0;
        if ($ist !== $ab) throw new \InvalidArgumentException('Übertragung unterbrochen. Bitte „Übernehmen“ erneut klicken.');
        if ($ab === 0 && !str_starts_with($bytes, "PK\x03\x04")) throw new \InvalidArgumentException('Die Datei ist kein ZIP.');
        $f = fopen($datei, 'ab');
        if ($f === false || fwrite($f, $bytes) !== strlen($bytes)) throw new \RuntimeException('Zwischenablage nicht beschreibbar.');
        fclose($f);
        @chmod($datei, 0600);
        return ['fertig' => $ab + strlen($bytes) === $groesse];
    }

    /**
     * Nächster Schritt eines hochgeladenen ZIPs ab Eintrag $ab, höchstens etwa ZEIT Sekunden. „weiter“ ist der nächste Eintrag oder null (fertig, Datei gelöscht).
     * @return array{angelegt:list<array{id:int,titel:string}>, hinweise:list<string>, weiter:?int, gesamt:int}
     */
    public static function schritt(string $upload, string $login, string $pfad, int $ab, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen): array {
        $datei = self::uploadDatei($upload, $login);
        if (!is_file($datei)) throw new \InvalidArgumentException('Die übertragene Datei ist nicht mehr da. Bitte erneut übernehmen.');
        if ($zielordner !== null && !Dokumente::ordner($zielordner)) throw new \InvalidArgumentException('Zielordner nicht gefunden.');
        $planDatei = $datei . '.plan.json';
        $plan = is_file($planDatei) ? json_decode((string)file_get_contents($planDatei), true) : null;
        $teile = self::pfadTeile($pfad);
        array_pop($teile);
        $ergebnis = self::bearbeiten($datei, $plan, $teile, $ab, $zielordner, $tags, $wer, $ordnerUebernehmen, self::ZEIT);
        if ($ergebnis['weiter'] === null) { @unlink($datei); @unlink($planDatei); }
        elseif (file_put_contents($planDatei, json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) throw new \RuntimeException('Zwischenablage nicht beschreibbar.');
        else @chmod($planDatei, 0600);
        return $ergebnis;
    }

    private static function uploadDatei(string $upload, string $login): string {
        if (!preg_match('/^[0-9a-f]{32}$/D', $upload)) throw new \InvalidArgumentException('Kennung der Übertragung ungültig.');
        return Speicher::ordner('tmp') . '/upload-' . $upload . '-' . substr(hash('sha256', $login), 0, 12) . '.zip';
    }

    /** Reste abgebrochener Importe (Übertragung, ihr Plan, Zwischendatei) nach einem Tag löschen; läuft bei jeder Abfrage der Hinweise mit. */
    public static function aufraeumen(): void {
        $grenze = qm_modul()->fristen()->grenze('import');
        if ($grenze === null) return;
        foreach (glob(Speicher::ordner('tmp') . '/{upload-,imp}*', GLOB_BRACE) ?: [] as $f) if (is_file($f) && filemtime($f) < $grenze) @unlink($f);
    }

    /**
     * Verarbeitet die Einträge eines ZIPs ab $ab, bis die Frist abläuft ($frist null = alles). Beim ersten Aufruf entsteht der Plan
     * (Word-Dateien oder Seiten eines Confluence-Exports); bei Confluence folgen nach den Seiten die Seiten mit Links auf später übernommene Seiten.
     */
    private static function bearbeiten(string $datei, ?array &$plan, array $vorne, int $ab, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen, ?float $frist): array {
        $zip = new \ZipArchive();
        if ($zip->open($datei, \ZipArchive::RDONLY) !== true) throw new \InvalidArgumentException('Das ZIP lässt sich nicht öffnen.');
        $ergebnis = ['angelegt' => [], 'hinweise' => [], 'weiter' => null, 'gesamt' => 0];
        $start = microtime(true);
        try {
            if (!is_array($plan) || !isset($plan['art'], $plan['eintraege'])) {
                $plan = self::plan($zip, $vorne);
                if ($plan['andere'] > 0) $ergebnis['hinweise'][] = $plan['andere'] . ' andere Dateien (z. B. PDF, Excel) wurden nicht übernommen.';
            }
            $n = count($plan['eintraege']);
            $i = $ab;
            for (; $i < $n + count($plan['offen'] ?? []); $i++) {
                if ($frist !== null && $i > $ab && microtime(true) - $start > $frist) break;
                if ($i < $n) {
                    $e = $plan['eintraege'][$i];
                    if ($plan['art'] === 'confluence') self::confluenceSeite($zip, $plan, $e, $zielordner, $tags, $wer, $ordnerUebernehmen, $ergebnis);
                    else self::docxEintrag($zip, $e, $plan['vorne'], $zielordner, $tags, $wer, $ordnerUebernehmen, $ergebnis);
                } else {
                    self::confluenceLinks($zip, $plan, $plan['offen'][$i - $n]);
                }
            }
            $ergebnis['gesamt'] = $n + count($plan['offen'] ?? []);
            if ($i < $ergebnis['gesamt']) $ergebnis['weiter'] = $i;
            elseif ($plan['art'] === 'confluence') {
                if ($plan['anhaenge'] > 0) $ergebnis['hinweise'][] = $plan['anhaenge'] . ' Anhänge (z. B. PDF, Word) wurden nicht übernommen; sie liegen im ZIP im Ordner „attachments“. Bitte bei Bedarf einzeln übernehmen.';
                if ($plan['bilder_fehlen'] > 0) $ergebnis['hinweise'][] = $plan['bilder_fehlen'] . ' Bilder ließen sich nicht übernehmen (fehlen im ZIP oder Format wie SVG).';
            }
        } finally {
            $zip->close();
        }
        return $ergebnis;
    }

    private static function plan(\ZipArchive $zip, array $vorne): array {
        $docx = [];
        $html = [];
        $andere = 0;
        for ($i = 0; $i < $zip->numFiles && $i < 50000; $i++) {
            $st = $zip->statIndex($i);
            if ($st === false) continue;
            $n = (string)$st['name'];
            if (str_ends_with($n, '/') || str_contains($n, '__MACOSX') || preg_match('#(^|/)(~\$|\._|\.)#', $n)) continue;
            $endung = strtolower(pathinfo($n, PATHINFO_EXTENSION));
            if ($endung === 'docx') $docx[] = $i;
            elseif (($endung === 'html' || $endung === 'htm') && basename($n) !== 'index.html' && $st['size'] <= Confluence::MAX_SEITE) $html[] = $i;
            else $andere++;
        }
        $seiten = [];
        foreach ($html as $i) {
            $name = self::zipName((string)$zip->getNameIndex($i));
            $roh = $zip->getFromIndex($i);
            $kopf = is_string($roh) ? Confluence::kopf($roh, $name) : null;
            if ($kopf !== null) $seiten[] = ['i' => $i, 'name' => $name] + $kopf;
        }
        if ($seiten) return self::confluencePlan($seiten, $vorne);
        if (!$docx) throw new \InvalidArgumentException('Im ZIP liegen keine Word-Dateien (.docx) und keine Seiten aus Confluence.');
        if (count($docx) > self::MAX_DATEIEN) throw new \InvalidArgumentException('Höchstens ' . self::MAX_DATEIEN . ' Word-Dateien je ZIP.');
        return ['art' => 'docx', 'eintraege' => array_map(fn($i) => ['i' => $i], $docx), 'vorne' => $vorne, 'andere' => $andere + count($html), 'offen' => []];
    }

    /** Reihenfolge (Eltern vor Kindern) und Ordner der Seiten: Seiten mit Unterseiten werden zum Ordner und liegen selbst darin. */
    private static function confluencePlan(array $seiten, array $vorne): array {
        if (count($seiten) > self::MAX_SEITEN) throw new \InvalidArgumentException('Höchstens ' . self::MAX_SEITEN . ' Seiten je Export.');
        // Startseite des Bereichs: Eltern aller anderen Seiten – sie bildet keinen eigenen Ordner.
        $mitPfad = array_filter($seiten, fn($s) => $s['pfad'] !== []);
        if ($mitPfad && count(array_unique(array_map(fn($s) => $s['pfad'][0], $mitPfad))) === 1) {
            $wurzel = reset($mitPfad)['pfad'][0];
            if (array_filter($seiten, fn($s) => $s['pfad'] === [] && $s['titel'] === $wurzel)) foreach ($seiten as &$s) if ($s['pfad'] !== []) array_shift($s['pfad']);
            unset($s);
        }
        $schluessel = fn(array $p): string => implode("\x1f", $p);
        $eltern = [];
        foreach ($seiten as $s) for ($k = 1; $k <= count($s['pfad']); $k++) $eltern[$schluessel(array_slice($s['pfad'], 0, $k))] = true;
        $dateien = [];
        foreach ($seiten as &$s) {
            $s['ordner'] = isset($eltern[$schluessel(array_merge($s['pfad'], [$s['titel']]))]) ? array_merge($s['pfad'], [$s['titel']]) : $s['pfad'];
            $s['ordner'] = array_map(fn($t) => mb_substr(trim(str_replace(['/', '\\'], '-', $t)), 0, 80), $s['ordner']);
            $s['eltern'] = isset($eltern[$schluessel(array_merge($s['pfad'], [$s['titel']]))]);
            $dateien[basename($s['name'])] = $s['id'];
            unset($s['dateien'], $s['pfad']);
        }
        unset($s);
        usort($seiten, fn($a, $b) => [count($a['ordner']), $a['i']] <=> [count($b['ordner']), $b['i']]);
        return ['art' => 'confluence', 'eintraege' => $seiten, 'vorne' => $vorne, 'andere' => 0, 'dateien' => $dateien, 'ids' => [], 'offen' => [],
            'anhaenge' => 0, 'bilder_fehlen' => 0];
    }

    private static function confluenceSeite(\ZipArchive $zip, array &$plan, array $e, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen, array &$ergebnis): void {
        $quelle = 'confluence:' . $e['id'];
        $st = Speicher::pdo()->prepare('SELECT id FROM dokumente WHERE quelle = ?');
        $st->execute([$quelle]);
        if ($da = $st->fetchColumn()) { $plan['ids'][$e['id']] = (int)$da; $ergebnis['hinweise'][] = $e['titel'] . ': schon übernommen, übersprungen.'; return; }
        $roh = $zip->getFromIndex((int)$e['i']);
        if (!is_string($roh)) { $ergebnis['hinweise'][] = $e['titel'] . ': nicht lesbar.'; return; }
        $c = self::confluenceInhalt($zip, $plan, $roh, $e['name']);
        $plan['anhaenge'] += $c['anhaenge'];
        $plan['bilder_fehlen'] += $c['bilder_fehlen'];
        try {
            $inhalt = Html::reinigen($c['html']);
            if (trim(Html::text($inhalt)) === '' && !str_contains($inhalt, '<img')) {
                if (!$e['eltern']) $ergebnis['hinweise'][] = $e['titel'] . ': kein Inhalt, übersprungen.';
                return;   // reine Gliederungsseite: nur der Ordner zählt
            }
            $ordner = $ordnerUebernehmen ? Dokumente::ordnerPfad($zielordner, array_merge($plan['vorne'], $e['ordner'])) : $zielordner;
            $id = Dokumente::anlegen(['titel' => $e['titel'], 'ordner' => $ordner, 'tags' => implode(',', $tags), 'inhalt' => $inhalt], $wer, $quelle);
        } catch (\InvalidArgumentException $ex) {
            $ergebnis['hinweise'][] = $e['titel'] . ': ' . $ex->getMessage();
            return;
        }
        $plan['ids'][$e['id']] = $id;
        if ($c['links_offen'] > 0) $plan['offen'][] = ['i' => $e['i'], 'name' => $e['name'], 'dok' => $id];
        $ergebnis['angelegt'][] = ['id' => $id, 'titel' => $e['titel']];
    }

    /** Links auf Seiten, die erst nach dieser Seite übernommen wurden, nachtragen (Entwurf wird ersetzt, Bilder sind schon gespeichert). */
    private static function confluenceLinks(\ZipArchive $zip, array &$plan, array $o): void {
        $roh = $zip->getFromIndex((int)$o['i']);
        if (!is_string($roh)) return;
        $zaehler = ['anhaenge' => $plan['anhaenge'], 'bilder_fehlen' => $plan['bilder_fehlen']];
        $c = self::confluenceInhalt($zip, $plan, $roh, $o['name']);
        [$plan['anhaenge'], $plan['bilder_fehlen']] = [$zaehler['anhaenge'], $zaehler['bilder_fehlen']];
        try {
            Dokumente::importEntwurfErsetzen((int)$o['dok'], $c['html']);
        } catch (\InvalidArgumentException) {
        }
    }

    private static function confluenceInhalt(\ZipArchive $zip, array $plan, string $roh, string $name): array {
        $bild = function (string $pfad) use ($zip): ?string {
            foreach (array_unique([$pfad, rawurldecode($pfad)]) as $p) {
                $st = $zip->statName($p);
                if ($st === false) continue;
                if ($st['size'] > Dokumente::MAX_BILD) return null;
                $bytes = $zip->getFromIndex($st['index']);
                try {
                    return is_string($bytes) ? Dokumente::bildSpeichern($bytes) : null;
                } catch (\InvalidArgumentException) {
                    return null;
                }
            }
            return null;
        };
        $link = function (string $datei) use ($plan): ?string {
            $id = $plan['dateien'][$datei] ?? $plan['dateien'][rawurldecode($datei)] ?? null;
            return $id !== null && isset($plan['ids'][$id]) ? qm_basis() . '/dokument/' . (int)$plan['ids'][$id] : null;
        };
        return Confluence::inhalt($roh, $name, $bild, $link);
    }

    private static function docxEintrag(\ZipArchive $zip, array $e, array $vorne, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen, array &$ergebnis): void {
        $st = $zip->statIndex((int)$e['i']);
        if ($st === false) return;
        $name = self::zipName((string)$st['name']);
        if ($st['size'] > Docx::MAX_DATEI) { $ergebnis['hinweise'][] = basename($name) . ': zu groß, übersprungen.'; return; }
        $tmp = tempnam(Speicher::ordner('tmp'), 'imp');
        try {
            $roh = $zip->getFromIndex((int)$e['i']);
            if (!is_string($roh) || $tmp === false || file_put_contents($tmp, $roh) !== strlen($roh)) { $ergebnis['hinweise'][] = basename($name) . ': nicht lesbar.'; return; }
            self::eine($tmp, array_merge($vorne, self::pfadTeile($name)), $zielordner, $tags, $wer, $ordnerUebernehmen, $ergebnis);
        } catch (\InvalidArgumentException $ex) {
            $ergebnis['hinweise'][] = basename($name) . ': ' . $ex->getMessage();
        } finally {
            if ($tmp !== false) @unlink($tmp);
        }
    }

    /** ZIP-Namen aus Windows kommen oft in CP437/CP850; nicht-UTF-8 umwandeln. */
    private static function zipName(string $n): string { return mb_check_encoding($n, 'UTF-8') ? $n : (string)mb_convert_encoding($n, 'UTF-8', 'CP850'); }

    private static function eine(string $datei, array $teile, ?int $zielordner, array $tags, array $wer, bool $ordnerUebernehmen, array &$ergebnis): void {
        $name = (string)array_pop($teile);
        $quelle = 'import:' . mb_substr(implode('/', array_merge($teile, [$name])), 0, 290);
        $st = Speicher::pdo()->prepare('SELECT id FROM dokumente WHERE quelle = ?');
        $st->execute([$quelle]);
        if ($st->fetchColumn()) { $ergebnis['hinweise'][] = $name . ': schon übernommen, übersprungen.'; return; }
        $d = Docx::lesen($datei, $name, fn(string $bytes, string $endung): string => Dokumente::bildSpeichern($bytes));
        if (trim(Html::text($d['html'])) === '' && !str_contains($d['html'], '<img')) { $ergebnis['hinweise'][] = $name . ': kein Inhalt gefunden, übersprungen.'; return; }
        $ordner = $ordnerUebernehmen && $teile ? Dokumente::ordnerPfad($zielordner, $teile) : $zielordner;
        $id = Dokumente::anlegen(['titel' => $d['titel'], 'ordner' => $ordner, 'tags' => implode(',', $tags), 'inhalt' => $d['html']], $wer, $quelle);
        $ergebnis['angelegt'][] = ['id' => $id, 'titel' => $d['titel']];
        if ($d['bilder_uebersprungen'] > 0) $ergebnis['hinweise'][] = $name . ': ' . $d['bilder_uebersprungen'] . ' Grafik(en) in einem Format, das der Browser nicht zeigt (z. B. EMF), weggelassen.';
    }
}
