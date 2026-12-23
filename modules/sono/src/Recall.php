<?php
declare(strict_types=1);
namespace PraxisherzSono;

/**
 * Vereinbarte Kontrolle für den Recall der Basis (Praxis → Recall): Steht im Procedere „Kontrolle … in 6 Monaten“, zeigt der Befund vor dem Abschluss eine
 * Zeile mit Termin und Haken; beim Abschluss geht eine Meldung an die Basis (recall-<kennung>.json im Ordner der Verbindung „arbeitsplatz“, Aufbau in
 * docs/MODUL-SCHNITTSTELLE.md). Verschickt wird dort erst nach einem Klick und nur mit Einwilligung.
 *
 * Im Befund steht nur, was die Person geändert hat (Schlüssel recall): wahl = Haken ('' = wie eingestellt | '1' | '0'), tag = eigener Termin, zu = Termin
 * aus dem Procedere, zu dem er gehört (ändert sich das Procedere, gilt wieder dessen Termin).
 * An der Untersuchung (Spalte recall): kennung, termin ('' = keine Kontrolle gemeldet), zeit, art (für welche Untersuchungsart); recall_offen = 1,
 * solange die Meldung nicht geschrieben ist. Tabelle recall_weg: Kennungen gelöschter Untersuchungen, deren Rückzug noch nicht geschrieben ist.
 */
final class Recall {
    /** Name der Untersuchung für Patienten, gleich in core/php/Recall.php (SONO_ARTEN, Test). „frei“ = ohne Zusatz. */
    public const NAMEN = ['abdomen' => 'Bauch', 'urogenital' => 'Nieren und Blase', 'carotis' => 'Halsschlagader', 'echo' => 'Herz', 'venen' => 'Beinvenen', 'schilddruese' => 'Schilddrüse',
        'thorax' => 'Brustkorb', 'aorta' => 'Bauchschlagader', 'frei' => ''];
    public const LEER = ['wahl' => '', 'tag' => '', 'zu' => ''];
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const ZAHLEN = ['einem' => 1, 'einer' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12];
    private const JAHRE_MAX = 15;

    /** Nur Tests: Ordner der Meldungen. */
    public static ?string $ordner = null;

    /** Einstellung „Kontrolle vormerken“ (Vorgabe an): an = der Haken ist vorgewählt, aus = er ist leer. */
    public static function an(): bool { return Speicher::wert('recall', '1') === '1'; }
    public static function einstellen(bool $an): void { Speicher::setzen('recall', $an ? '1' : '0'); }

    private static function ordner(\PraxisherzModul $k): string { return self::$ordner ?? (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); }

    /** „Ultraschallkontrolle Schilddrüse“ – so steht es auch in der Nachricht an den Patienten. */
    public static function name(string $art): string { return trim('Ultraschallkontrolle ' . (self::NAMEN[$art] ?? '')); }

    /** Tag der Untersuchung, von dem an gerechnet wird. */
    private static function tag(array $s): string { return date('Y-m-d', (int)($s['bilder_zeit'] ?: $s['erstellt'])); }

    private static function monat(string $iso): string { return self::MONATE[(int)substr($iso, 5, 2)] . ' ' . substr($iso, 0, 4); }

    /** Kontrollen, die nichts mit dem Ultraschall zu tun haben – außer es steht ausdrücklich Sono dabei – bzw. die woanders stattfinden (gilt immer). */
    private const FACH = '/labor|blut|werte|urin|(?<![\p{L}])(?:TSH|PSA|INR|EKG|CT|MRT|MRCP|PET|CRP|RR|HbA1c)(?![\p{L}])|röntgen|szinti|skopie|punktion|mammogra|gewicht|impf|wund|verband|medika|klinisch/iu';
    private const ANDERSWO = '/hausarzt|hausärzt|facharzt|fachärzt|urolog|kardiolog|gynäkolog|nuklearmed|chirurg|klinik|krankenhaus|ambulanz/iu';
    private const SCHALL = '/(?<![\p{L}])sono|ultraschall/iu';
    /** Nur im Bedarfsfall („Kontrolle in 6 Monaten bei Beschwerden früher“ ist dagegen fest vereinbart). */
    private const BEDINGT = '/(?<![\p{L}])(?:ggf|gegebenenfalls|nur\s+(?:bei|falls|wenn)|(?:bei|falls|wenn)\s+(?:Bedarf|Beschwerden|Symptom\p{L}*|Auffälligkeit\p{L}*)(?!\s+(?:auch\s+)?(?:früher|eher|sofort|vorher|jederzeit)))(?![\p{L}])/iu';

    /**
     * Termin der Kontrolle aus dem Procedere, '' = keine. Bewusst einfach und streng: „Kontrolle“ (auch Verlaufs-, Sono-, Ultraschallkontrolle) und im
     * selben Satzteil (kein Komma dazwischen) „in <Zahl> Wochen | Monaten | Jahren“, bei „3–5 Jahren“ der frühere; mehrere Kontrollen ⇒ die früheste.
     * Verneintes, nur bei Bedarf Vereinbartes und Kontrollen ohne Ultraschall (Labor, MRT …) oder in einer anderen Praxis zählen nicht.
     */
    public static function erkennen(string $procedere, string $ab): string {
        $o = '';
        // Satzteile: Semikolon, Zeile, Satzende, Komma, freistehender Gedankenstrich (nicht in „3 - 5 Jahren“ und „Kontrolle Sono - in 6 Monaten“)
        foreach (preg_split('/[;,\n]|\.\s+(?=\p{Lu})|(?<=\s)[-–—]\s+(?!\d|in\s)/u', $procedere) ?: [] as $teil) {
            preg_match_all('/(?<![\p{L}])(?:(?:Verlaufs|Sono|Sonogra(?:ph|f)ie|Ultraschall)-?)?Kontroll(?:e|untersuchung|sono|sonogra(?:ph|f)ie|ultraschall)(?![\p{L}])((?:(?!kontroll).){0,80}?)(?<![\p{L}])in\s+(?:ca\.?\s*|etwa\s+|circa\s+|spätestens\s+)?'
                . '(?:(einem\s+halben\s+Jahr)|(\d{1,2}|' . implode('|', array_keys(self::ZAHLEN)) . ')(?:\s*(?:–|-|bis|und|oder)\s*\d{1,2})?\s*(Woche|Monat|Jahr)(?:n|en|e)?)(?![\p{L}])/iu', $teil, $alle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $ende = 0;
            foreach ($alle as $i => $m) {
                // davor bis zur vorigen Kontrolle, danach bis „und/oder“ bzw. zur nächsten
                $davor = substr($teil, $ende, (int)$m[0][1] - $ende);
                $ende = (int)$m[0][1] + strlen($m[0][0]);
                $danach = (string)preg_split('/(?<![\p{L}])(?:und|oder|sowie)(?![\p{L}])/iu', substr($teil, $ende, isset($alle[$i + 1]) ? (int)$alle[$i + 1][0][1] - $ende : null), 2)[0];
                $mitte = (string)preg_replace('/nicht\s+(?:nüchtern|vergessen)/iu', '', $m[1][0]);
                if (preg_match('/(?<![\p{L}])(?:kein\p{L}*|ohne|verzicht\p{L}*)(?![\p{L}])|(?<![\p{L}])nicht\s+(?:(?:zur|eine|erneute)\s+)?$/iu', $davor) || preg_match('/(?<![\p{L}])(?:kein\p{L}*|nicht|ohne)(?![\p{L}])/iu', $mitte)
                    || preg_match('/(?<![\p{L}])nicht(?:\s*$|(?![\p{L}]).*(?:nötig|notwendig|erforderlich|indiziert|sinnvoll|geplant|vorgesehen))|entbehrlich|unnötig|überflüssig|hinfällig|verzicht|entf[aä]ll|abgesehen/iu', $danach)) continue;
                $naechst = (string)preg_replace('/^.*(?<![\p{L}])(?:und|oder|sowie)(?![\p{L}])/iu', '', $davor);
                if (preg_match(self::BEDINGT, $naechst) || preg_match(self::BEDINGT, $mitte) || preg_match(self::BEDINGT, $danach)) continue;
                // „TSH-Kontrolle“, „Koloskopie-Kontrolle“: mit Bindestrich davor nur Ultraschall und Verlauf
                $schall = preg_match('/^(?:\p{L}+-)?\p{L}+/u', $m[0][0], $w) === 1 && preg_match('/sono|ultraschall/iu', $w[0]) === 1;
                if (!$schall && preg_match('/([^\s]+)-$/u', $davor, $w) && !preg_match('/^(?:.*[-\/(])?(?:Sono|Sonogra(?:ph|f)ie|Ultraschall|Verlaufs?)$/iu', $w[1])) continue;
                $schall = $schall || preg_match(self::SCHALL, $mitte) || preg_match('/(?:(?<![\p{L}])sono\p{L}*|ultraschall)[\s-]*$/iu', $davor);
                if (preg_match(self::ANDERSWO, "$naechst $mitte $danach")) continue;
                if (!$schall && preg_match(self::FACH, preg_replace('/(?<![\p{L}])(?:nach|laut|wegen|trotz)\s+\S+/iu', '', $naechst) . " $mitte $danach")) continue;
                [$n, $einheit] = ($m[2][0] ?? '') !== '' ? [6, 'monat'] : [self::ZAHLEN[mb_strtolower($m[3][0])] ?? (int)$m[3][0], mb_strtolower($m[4][0])];
                if ($n < 1 || $n > ($einheit === 'jahr' ? self::JAHRE_MAX : 60)) continue;
                $t = self::plus($ab, $n, $einheit);
                if ($o === '' || $t < $o) $o = $t;
            }
        }
        return $o;
    }

    private static function plus(string $tag, int $n, string $einheit): string {
        if ($einheit === 'woche') return date('Y-m-d', (int)strtotime($tag . ' 12:00:00 +' . 7 * $n . ' days'));
        $ziel = (int)substr($tag, 0, 4) * 12 + (int)substr($tag, 5, 2) - 1 + ($einheit === 'jahr' ? 12 * $n : $n);
        $erster = sprintf('%04d-%02d-01', intdiv($ziel, 12), $ziel % 12 + 1);
        return substr($erster, 0, 8) . sprintf('%02d', min((int)substr($tag, 8, 2), (int)date('t', (int)strtotime($erster . ' 12:00:00'))));   // 31.08. + 6 Monate = 28.02.
    }

    private static function iso(mixed $t): string { return is_string($t) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $t, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $t : ''; }

    /** Angaben der Person prüfen (aus dem Formular und aus dem gespeicherten Befund). */
    public static function pruefen(mixed $e): array {
        $e = is_array($e) ? $e : [];
        $o = ['wahl' => in_array($e['wahl'] ?? '', ['1', '0'], true) ? $e['wahl'] : '', 'tag' => self::iso($e['tag'] ?? ''), 'zu' => self::iso($e['zu'] ?? '')];
        if ($o['tag'] === '' || $o['zu'] === '') $o['tag'] = $o['zu'] = '';
        return $o;
    }

    /** Felder der Zeile → Angaben: Nur was von der Vorwahl bzw. vom Termin aus dem Procedere abweicht, gilt als geändert. */
    public static function ausFormular(array $f): array {
        $text = static fn(string $n): string => is_string($f[$n] ?? null) ? $f[$n] : '';
        $wahl = $text('recall_wahl');
        if ($text('recall_da') !== '') {
            $haken = isset($f['recall']) ? '1' : '0';
            if ($wahl !== '' || $haken !== $text('recall_da')) $wahl = $haken;
        }
        $tag = self::iso($text('recall_tag'));
        $auto = self::iso($text('recall_auto'));
        return self::pruefen(['wahl' => $wahl, 'tag' => $tag !== $auto ? $tag : '', 'zu' => $auto]);
    }

    /** Was gerade gilt: auto (Termin aus dem Procedere, '' = keine Kontrolle), termin, an (Haken), grund (warum es nicht geht, '' = geht). */
    public static function lage(\PraxisherzModul $k, array $s, array $befund): array {
        $ab = self::tag($s);
        $auto = self::erkennen((string)($befund['procedere'] ?? ''), $ab);
        $r = self::pruefen($befund['recall'] ?? null);
        $eigen = $auto !== '' && $r['zu'] === $auto && $r['tag'] > $ab && $r['tag'] <= self::plus($ab, self::JAHRE_MAX, 'jahr');
        $grund = $auto === '' ? '' : match (true) {
            self::nummer($s) === '' => 'die Patientennummer fehlt',
            self::iso($s['geburtsdatum']) === '' => 'das Geburtsdatum fehlt',
            self::ordner($k) === '' => 'die Verbindung zum Recall fehlt noch (Modul einmal aktualisieren)',
            self::neuere($s) => 'es gibt schon eine spätere Untersuchung dieser Art',
            default => '',
        };
        return ['auto' => $auto, 'termin' => $eigen ? $r['tag'] : $auto, 'an' => $auto !== '' && $grund === '' && ($r['wahl'] !== '' ? $r['wahl'] === '1' : self::an()), 'grund' => $grund, 'wahl' => $r['wahl']];
    }

    private static function nummer(array $s): string { $n = trim((string)$s['nummer']); return preg_match('/^[0-9]{1,12}$/D', $n) && ltrim($n, '0') !== '' ? $n : ''; }

    /** Ist schon eine spätere Untersuchung derselben Art abgeschlossen? (Dann zählt deren Procedere. Freie Befunde können jedes Organ sein.) */
    private static function neuere(array $s): bool {
        if ($s['art'] === 'frei') return false;
        $q = Speicher::pdo()->prepare("SELECT 1 FROM studien WHERE ltrim(nummer, '0') = ? AND art = ? AND status = 'uebertragen' AND quelle != 'import' AND id != CAST(? AS INTEGER) AND COALESCE(NULLIF(bilder_zeit, 0), erstellt) > CAST(? AS INTEGER) LIMIT 1");
        $q->execute([ltrim(self::nummer($s), '0'), $s['art'], $s['id'], (int)($s['bilder_zeit'] ?: $s['erstellt'])]);
        return $q->fetchColumn() !== false;
    }

    /** Zeile unter dem Procedere (Inhalt von #so-recall); ohne erkannte Kontrolle bleibt nur die frühere Wahl als verstecktes Feld. */
    public static function zeile(\PraxisherzModul $k, array $s, array $befund): string {
        $l = self::lage($k, $s, $befund);
        $o = '<input type="hidden" name="recall_wahl" value="' . $l['wahl'] . '">';
        if ($l['auto'] === '') return $o;
        if ($l['grund'] !== '') return $o . '<p class="hinweis">' . Ansicht::ico('info') . 'Recall: nicht möglich, ' . sono_h($l['grund']) . '.</p>';
        $ab = self::tag($s);
        return $o . '<input type="hidden" name="recall_da" value="' . ($l['wahl'] !== '' ? $l['wahl'] : (self::an() ? '1' : '0')) . '"><input type="hidden" name="recall_auto" value="' . $l['auto'] . '">'
            . '<label class="check"><input type="checkbox" name="recall" value="1"' . ($l['an'] ? ' checked' : '') . '> <span>Recall: ' . sono_h(self::name($s['art'])) . ', ' . self::monat($l['termin']) . '</span></label>'
            . '<label class="so-recall-tag">Termin <input type="date" name="recall_tag" value="' . $l['termin'] . '" min="' . date('Y-m-d', (int)strtotime($ab . ' 12:00:00 +1 day')) . '" max="' . self::plus($ab, self::JAHRE_MAX, 'jahr') . '" required></label>';
    }

    /** Kennung des Inhalts: Die Seite zeichnet die Zeile nur neu, wenn sich wirklich etwas geändert hat. */
    public static function stand(string $zeile): string { return substr(hash('sha256', $zeile), 0, 12); }

    /**
     * Nach dem Abschluss melden. Ohne Kontrolle geht nur dann etwas an die Basis, wenn dort noch eine frühere stehen kann (eigene Meldung oder die einer
     * früheren Untersuchung derselben Art). Liefert den Satz für die Meldung nach dem Klick – ohne Untersuchung und Termin, sie steht in der Adresse.
     */
    public static function melden(\PraxisherzModul $k, int $id, ?int $jetzt = null): string {
        $s = Studien::eins($id);
        if (!$s || $s['status'] !== 'uebertragen') return '';
        $l = self::lage($k, $s, Studien::befund($k, $s));
        $alt = self::gemeldet($s);
        $termin = $l['an'] ? $l['termin'] : '';
        if ($termin === '' && $alt === null && !self::frueher($s)) return '';
        self::merken($s, ['kennung' => $alt['kennung'] ?? bin2hex(random_bytes(8)), 'termin' => $termin, 'zeit' => $jetzt ?? time(), 'art' => $s['art']], 1);
        $da = self::schreiben($k, Studien::eins($id));
        if ($alt !== null && $alt['art'] !== '' && $alt['art'] !== $s['art']) self::vorige($k, $s, $alt['art']);          // die Art wurde berichtigt
        if (!$da) return $termin !== '' ? 'Die Kontrolle ist noch nicht im Recall, es wird weiter versucht.' : '';
        return $termin !== '' ? 'Die Kontrolle ist für den Recall vorgemerkt.' : '';
    }

    /**
     * Untersuchung löschen: Ihre Kontrolle geht aus dem Recall, und die der vorigen Untersuchung derselben Art gilt wieder. Der Rückzug steht in recall_weg,
     * bis er geschrieben ist – die Untersuchung selbst gibt es dann schon nicht mehr. Liefert den Satz für die Meldung nach dem Klick.
     */
    public static function loeschen(\PraxisherzModul $k, int $id): string {
        $s = Studien::eins($id);
        $alt = $s ? self::gemeldet($s) : null;
        if ($alt) Speicher::pdo()->prepare('INSERT OR REPLACE INTO recall_weg (kennung) VALUES (?)')->execute([$alt['kennung']]);
        Studien::loeschen($id);
        if (!$alt) return '';
        $da = self::wegSchreiben($k, $alt['kennung']);
        self::vorige($k, $s, $alt['art'] !== '' ? $alt['art'] : $s['art']);
        return $alt['termin'] === '' ? '' : ($da ? 'Die vorgemerkte Kontrolle ist auch aus dem Recall genommen.' : 'Die vorgemerkte Kontrolle steht noch im Recall. Das Zurücknehmen wird weiter versucht.');
    }

    /** Gilt $s für diese Art nicht mehr, wird die Kontrolle der jüngsten übrigen Untersuchung noch einmal gemeldet (die Basis hatte sie erledigt). */
    private static function vorige(\PraxisherzModul $k, array $s, string $art): void {
        if ($art === 'frei' || self::nummer($s) === '') return;
        $q = Speicher::pdo()->prepare("SELECT * FROM studien WHERE ltrim(nummer, '0') = ? AND art = ? AND status = 'uebertragen' AND quelle != 'import' AND id != CAST(? AS INTEGER) ORDER BY COALESCE(NULLIF(bilder_zeit, 0), erstellt) DESC, id DESC LIMIT 1");
        $q->execute([ltrim(self::nummer($s), '0'), $art, $s['id']]);
        $v = $q->fetch();
        $d = $v ? self::gemeldet($v) : null;
        if (!$d || $d['termin'] === '') return;
        self::merken($v, ['zeit' => time()] + $d, 1);
        self::schreiben($k, Studien::eins((int)$v['id']));
    }

    /** Was beim Schreiben scheiterte, noch einmal versuchen (bei jedem Hinweis-Abruf). */
    public static function nachholen(\PraxisherzModul $k): void {
        foreach (Speicher::pdo()->query('SELECT kennung FROM recall_weg LIMIT 50')->fetchAll(\PDO::FETCH_COLUMN) as $w) if (!self::wegSchreiben($k, (string)$w)) return;
        foreach (Speicher::pdo()->query('SELECT * FROM studien WHERE recall_offen = 1 LIMIT 50')->fetchAll() as $s) if (!self::schreiben($k, $s)) return;
    }

    /** Was von dieser Untersuchung gemeldet ist; null = nichts. @return array{kennung:string, termin:string, zeit:int, art:string}|null */
    private static function gemeldet(array $s): ?array {
        $d = json_decode((string)($s['recall'] ?? ''), true);
        return is_array($d) && preg_match('/^[0-9a-f]{16}$/D', (string)($d['kennung'] ?? '')) ? ['kennung' => $d['kennung'], 'termin' => self::iso($d['termin'] ?? ''), 'zeit' => (int)($d['zeit'] ?? 0),
            'art' => isset(self::NAMEN[$d['art'] ?? '']) ? $d['art'] : ''] : null;
    }

    private static function frueher(array $s): bool {
        if ($s['art'] === 'frei' || self::nummer($s) === '') return false;
        $q = Speicher::pdo()->prepare("SELECT recall FROM studien WHERE ltrim(nummer, '0') = ? AND art = ? AND id != CAST(? AS INTEGER) AND recall != ''");
        $q->execute([ltrim(self::nummer($s), '0'), $s['art'], $s['id']]);
        foreach ($q->fetchAll() as $x) if ((self::gemeldet($x)['termin'] ?? '') !== '') return true;
        return false;
    }

    private static function merken(array $s, array $d, int $offen): void {
        Speicher::pdo()->prepare('UPDATE studien SET recall = ?, recall_offen = CAST(? AS INTEGER) WHERE id = CAST(? AS INTEGER)')->execute([(string)json_encode($d), $offen, $s['id']]);
    }

    /** Meldung ablegen: nur Nummer, Geburtsdatum, Art, Tag und Termin; der Dateiname verrät nichts. */
    private static function schreiben(\PraxisherzModul $k, array $s): bool {
        $d = self::gemeldet($s);
        if ($d === null || self::nummer($s) === '' || self::iso($s['geburtsdatum']) === '') { self::merken($s, $d ?? [], 0); return false; }
        if (!self::ablegen($k, ['format' => 1, 'kennung' => $d['kennung'], 'nummer' => self::nummer($s), 'geburt' => $s['geburtsdatum'], 'art' => $d['art'] !== '' ? $d['art'] : $s['art'], 'untersucht' => self::tag($s), 'termin' => $d['termin'], 'zeit' => $d['zeit']])) return false;
        self::merken($s, $d, 0);
        return true;
    }

    /** Rückzug einer gelöschten Untersuchung: nur die Kennung. */
    private static function wegSchreiben(\PraxisherzModul $k, string $kennung): bool {
        if (!self::ablegen($k, ['format' => 1, 'kennung' => $kennung, 'geloescht' => true])) return false;
        Speicher::pdo()->prepare('DELETE FROM recall_weg WHERE kennung = ?')->execute([$kennung]);
        return true;
    }

    private static function ablegen(\PraxisherzModul $k, array $m): bool {
        $ordner = self::ordner($k);
        if ($ordner === '' || !@is_dir($ordner)) return false;
        $tmp = $ordner . '/.recall-' . $m['kennung'] . '.neu';
        if (@file_put_contents($tmp, (string)json_encode($m)) === false || !@chmod($tmp, 0660) || !@rename($tmp, $ordner . '/recall-' . $m['kennung'] . '.json')) { @unlink($tmp); return false; }
        return true;
    }

    /** Hinweis an der abgeschlossenen Untersuchung: was für den Recall vorgemerkt wurde bzw. warum nicht ('' = im Procedere steht keine Kontrolle). */
    public static function anzeige(\PraxisherzModul $k, array $s, array $befund): string {
        $d = self::gemeldet($s);
        if ($d !== null && $d['termin'] !== '') return '<p class="hinweis" id="so-recall-stand">' . Ansicht::ico('glocke') . 'Für den Recall vorgemerkt: ' . sono_h(self::name($s['art'])) . ', ' . Studien::datumText($d['termin'])
            . ((int)$s['recall_offen'] ? '. <strong>Noch nicht übergeben, es wird weiter versucht.</strong>' : '') . '</p>';
        $l = self::lage($k, $s, $befund);
        return $l['auto'] === '' ? '' : '<p class="hinweis" id="so-recall-stand">' . Ansicht::ico('glocke') . 'Kontrolle nicht für den Recall vorgemerkt' . ($l['grund'] !== '' ? ': ' . sono_h($l['grund']) : '') . '.</p>';
    }
}
