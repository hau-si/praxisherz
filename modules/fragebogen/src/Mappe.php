<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Score-Mappe eines Patienten: gemerkte Angaben (Größe, Gewicht, Laborwerte … – einmal eingeben, in allen Scores vorbelegt), die gerechneten
 * Scores (Verlauf) und die Ablage als Akteneintrag in T2med. Alles Inhaltliche liegt verschlüsselt (Modulschlüssel der Basis) in der Datenbank;
 * die Spalte „patient“ ist nur ein Abdruck. T2med liefert Alter und Geschlecht; Messwerte darf Praxisherz dort nicht lesen.
 */
final class Mappe {
    private const ZWECK = 'scores';
    public const MAX_VERLAUF = 300;

    /**
     * Patient aus der Anfrage: mit gültigem T2med-Kontext gelten nur dessen Daten, sonst die von Hand eingegebenen. „schluessel“ = Mappe, in die geschrieben
     * wird, „auch“ = weitere Mappen desselben Patienten (siehe mappen()).
     * @return array{schluessel:string, auch:list<string>, pid:string, name:string, geburtsdatum:string, geschlecht:string, alter:?int, kontext:string}|null
     */
    public static function patient(mixed $roh, ?int $jetzt = null): ?array {
        if (!is_array($roh)) return null;
        $jetzt ??= time();
        $wahl = in_array($roh['geschlecht'] ?? '', ['w', 'm'], true) ? (string)$roh['geschlecht'] : '';
        $kontext = is_string($roh['kontext'] ?? null) ? $roh['kontext'] : '';
        if ($kontext !== '') {
            $t2 = Start::patient($kontext, $jetzt);
            if (!$t2 && ($alt = Start::patient($kontext, $jetzt, Start::NACHLAUF)) !== null) {
                // Aufruf abgelaufen: Der Patient bleibt derselbe, solange Device Flow oder GDT die Ablage übernehmen können.
                $weg = \PraxisherzRueckweg::moeglich(new \PraxisherzModul('fragebogen'), ['patient' => ['pid' => (string)$alt['pid'], 'nummer' => (string)($alt['nummer'] ?? ''), 'geburtsdatum' => (string)$alt['geburtsdatum']]]);
                if ($weg !== []) $t2 = $alt;
            }
            if (!$t2) throw new \InvalidArgumentException('Der Patient aus T2med ist nicht mehr geöffnet (höchstens 4 Stunden). Bitte in T2med erneut „Fragebogen“ klicken.');
            $g = (string)($t2['geschlecht'] ?? '');
            if ($g === '' && $wahl === '') $g = Zentral::geschlecht((string)($t2['nummer'] ?? ''), (string)$t2['name'], (string)$t2['geburtsdatum']);
            // Kennt T2med kein Geschlecht (oder „divers“), gilt für Formeln die Wahl in der Mappe, ohne Wahl das Verzeichnis.
            return self::mappen((string)$t2['pid'], (string)($t2['nummer'] ?? ''), (string)$t2['name'], (string)$t2['geburtsdatum']) + ['pid' => (string)$t2['pid'], 'name' => (string)$t2['name'], 'geburtsdatum' => (string)$t2['geburtsdatum'],
                'geschlecht' => $g === 'w' || $g === 'm' ? $g : $wahl, 'alter' => Boegen::alter((string)$t2['geburtsdatum'], $jetzt), 'kontext' => $kontext, 'nummer' => ltrim((string)($t2['nummer'] ?? ''), '0'), 'bis' => (int)$t2['bis']];
        }
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/\p{C}+/u', ' ', is_string($roh['name'] ?? null) ? $roh['name'] : '')));
        $geb = is_string($roh['geburtsdatum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $roh['geburtsdatum']) && $roh['geburtsdatum'] <= date('Y-m-d', $jetzt) ? $roh['geburtsdatum'] : '';
        $alter = $geb !== '' ? Boegen::alter($geb, $jetzt) : null;
        if ($alter !== null && $alter > 130) { $geb = ''; $alter = null; }
        $name = mb_substr($name, 0, 80);
        // Patientennummer nur aus dem Telefonbuch (mit Geburtsdatum): dann geht Ablegen ohne Aufruf aus der Akte (Zugang der Basis).
        $nummer = ($roh['quelle'] ?? '') === 'telefonbuch' && $geb !== '' && is_string($roh['nummer'] ?? null) && preg_match('/^[0-9]{1,12}$/D', $roh['nummer']) ? ltrim($roh['nummer'], '0') : '';
        // Speichern (Angaben, Verlauf) geht nur mit Name und Geburtsdatum; rechnen auch ohne.
        return ($name !== '' && $geb !== '' ? self::mappen('', $nummer, $name, $geb) : ['schluessel' => '', 'auch' => []]) + ['pid' => '', 'name' => $name, 'geburtsdatum' => $geb, 'geschlecht' => $wahl, 'alter' => $alter, 'kontext' => '', 'nummer' => $nummer];
    }

    /**
     * Abdrücke, unter denen die Mappe eines Patienten liegt: Patientennummer mit Geburtsdatum (n:; eine Nummer kann neu vergeben sein), T2med-Kennung (p:), Name und Geburtsdatum (h:). Mit Nummer ist es dieselbe
     * Mappe, ob der Patient per FHIR, per GDT oder aus dem Verzeichnis kommt. Ein Aufruf per GDT hat keine T2med-Kennung: ohne Kennung nie ein p:, sonst lägen
     * alle GDT-Patienten in einer Mappe. Heißen laut Verzeichnis zwei Patienten gleich (auch am selben Tag geboren), zählt Name und Geburtsdatum nicht.
     */
    private static function mappen(string $pid, string $nummer, string $name, string $geb): array {
        $n = ltrim($nummer, '0');
        $o = [];
        $dort = $name !== '' && $geb !== '' && class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::finden('', '', $name, $geb) : null;
        $nDort = ltrim((string)($dort['nummer'] ?? ''), '0');
        if ($n !== '') $o[] = 'n:' . hash('sha256', $n . '|' . $geb);
        if ($pid !== '') $o[] = 'p:' . hash('sha256', $pid);
        $eindeutig = $n === '' || ($dort !== null ? $nDort === '' || $nDort === $n : !class_exists('PraxisherzPatienten') || \PraxisherzPatienten::finden($n) === null);
        if ($name !== '' && $geb !== '' && $eindeutig) $o[] = 'h:' . hash('sha256', mb_strtolower($name) . '|' . $geb);
        if ($n === '' && $pid === '' && $nDort !== '') $o[] = 'n:' . hash('sha256', $nDort . '|' . $geb);       // von Hand, im Verzeichnis eindeutig
        return ['schluessel' => $o[0] ?? '', 'auch' => array_slice($o, 1)];
    }

    /** Alle Mappen zu einem Patienten (patient()) oder einem einzelnen Abdruck. @return list<string> */
    private static function schluessel(string|array $p): array {
        return array_values(array_filter(is_string($p) ? [$p] : [(string)$p['schluessel'], ...($p['auch'] ?? [])], static fn(string $s): bool => $s !== ''));
    }

    private static function marken(array $s): string { return '(' . implode(', ', array_fill(0, count($s), '?')) . ')'; }

    /** Speichern und Ablegen eines nach dem anderen: Doppelklick und zweiter Tab warten, statt denselben Eintrag zweimal zu schreiben. */
    public static function gesperrt(array $p, \Closure $tun): mixed {
        $f = @fopen(Speicher::$data . '/scores-' . hash('sha256', (string)$p['schluessel'])[0] . '.lock', 'c');
        if (!$f) return $tun();
        try { flock($f, LOCK_EX); return $tun(); } finally { flock($f, LOCK_UN); fclose($f); }
    }

    // ---- Gemerkte Angaben ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{w:float, z:int, q:string}> Kennung → Wert, Zeit, Quelle (eingabe|score|fragebogen) */
    public static function angaben(\PraxisherzModul $k, string|array $p): array {
        if (!($alle = self::schluessel($p))) return [];
        $s = Speicher::pdo()->prepare('SELECT daten FROM score_angaben WHERE patient IN ' . self::marken($alle));
        $s->execute($alle);
        $o = [];
        foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $roh) {
            try {
                $d = json_decode($k->entschluesseln((string)$roh, self::ZWECK), true);
            } catch (\Throwable) {
                continue;
            }
            foreach (is_array($d) ? $d : [] as $n => $a) {
                if (!isset(Scores::ANGABEN[$n]) || !is_array($a) || !(is_int($a['w'] ?? null) || is_float($a['w'] ?? null)) || (int)($a['z'] ?? 0) < ($o[$n]['z'] ?? 0)) continue;
                $o[$n] = ['w' => (float)$a['w'], 'z' => (int)($a['z'] ?? 0), 'q' => (string)($a['q'] ?? 'eingabe')];       // die jüngste gilt
            }
        }
        return $o;
    }

    /** Wert einer gemeinsamen Angabe prüfen (Zahl in den Grenzen bzw. ja/nein → 1/0); null = löschen. */
    public static function angabeWert(string $name, mixed $w): ?float {
        if (!isset(Scores::ANGABEN[$name])) throw new \InvalidArgumentException('Diese Angabe kennt Praxisherz nicht.');
        [$text, $typ, $einheit, $min, $max] = Scores::ANGABEN[$name];
        if ($w === null || $w === '') return null;
        if ($typ === 'janein') {
            if ($w === 'ja' || $w === 1 || $w === 1.0) return 1.0;
            if ($w === 'nein' || $w === 0 || $w === 0.0) return 0.0;
            throw new \InvalidArgumentException($text . ': bitte Ja oder Nein.');
        }
        $z = is_int($w) || is_float($w) ? (float)$w : (is_string($w) && preg_match('/^\s*\d{1,5}(?:[.,]\d{1,3})?\s*$/D', $w) ? (float)str_replace(',', '.', trim($w)) : null);
        if ($z === null || $z < $min || $z > $max) throw new \InvalidArgumentException($text . ': bitte eine Zahl von ' . $min . ' bis ' . $max . ' ' . $einheit . '.');
        return $z;
    }

    /** Merkt Angaben (Kennung → geprüfter Wert oder null zum Löschen). */
    public static function angabenSetzen(\PraxisherzModul $k, string|array $p, array $neu, string $quelle, ?int $jetzt = null): void {
        $alle = self::schluessel($p);
        if (!$alle || !$neu) return;
        $jetzt ??= time();
        $alt = self::angaben($k, $p);
        foreach ($neu as $n => $w) {
            if (!isset(Scores::ANGABEN[$n])) continue;
            if ($w === null) { unset($alt[$n]); continue; }
            if (isset($alt[$n]) && abs($alt[$n]['w'] - (float)$w) < 1e-9 && $quelle === 'score') { $alt[$n]['z'] = $jetzt; continue; }   // bestätigt: nur das Datum
            $alt[$n] = ['w' => (float)$w, 'z' => $jetzt, 'q' => $quelle];
        }
        $pdo = Speicher::pdo();
        $weg = $alt ? array_slice($alle, 1) : $alle;         // die anderen Mappen dieses Patienten sind in der ersten enthalten
        if ($weg) $pdo->prepare('DELETE FROM score_angaben WHERE patient IN ' . self::marken($weg))->execute($weg);
        if (!$alt) return;
        $pdo->prepare('INSERT INTO score_angaben (patient, daten, geaendert) VALUES (?, ?, ?) ON CONFLICT(patient) DO UPDATE SET daten = excluded.daten, geaendert = excluded.geaendert')
            ->execute([$alle[0], $k->verschluesseln((string)json_encode($alt), self::ZWECK), $jetzt]);
    }

    /**
     * Größe, Gewicht und Raucherstatus, die der Patient selbst in einem Fragebogen angegeben hat (jüngster ausgefüllter Bogen), übernehmen, wenn sie neuer
     * sind als das Gemerkte. T2med selbst lässt Messwerte nicht lesen.
     */
    public static function ausFragebogen(\PraxisherzModul $k, array $p): void {
        if ($p['schluessel'] === '') return;
        $pdo = Speicher::pdo();
        if ($p['pid'] !== '') {
            $s = $pdo->prepare('SELECT * FROM einladungen WHERE pid = ? AND status IN (\'ausgefuellt\', \'abgelegt\') AND geb_ok = 1 ORDER BY ausgefuellt DESC LIMIT 3');
            $s->execute([$p['pid']]);
        } else {
            $s = $pdo->prepare('SELECT * FROM einladungen WHERE pid = \'\' AND geburtsdatum = ? AND status IN (\'ausgefuellt\', \'abgelegt\') AND geb_ok = 1 ORDER BY ausgefuellt DESC LIMIT 20');
            $s->execute([$p['geburtsdatum']]);
        }
        $alt = self::angaben($k, $p);
        $neu = [];
        $zeit = 0;
        foreach ($s->fetchAll() as $e) {
            if ($p['pid'] === '' && mb_strtolower(trim((string)$e['name'])) !== mb_strtolower($p['name'])) continue;
            try {
                $bogen = json_decode((string)$e['bogen'], true);
                $inhalt = json_decode($k->entschluesseln((string)$e['antworten'], 'antworten'), true);
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($bogen) || !is_array($inhalt)) continue;
            $antworten = (array)($inhalt['antworten'] ?? []);
            foreach (Boegen::messwerte($bogen, $antworten) + Fachbaustein::angaben($bogen, $antworten) as $art => $w) {
                if (isset($neu[$art]) || !isset(Scores::ANGABEN[$art]) || (int)$e['ausgefuellt'] <= ($alt[$art]['z'] ?? 0)) continue;
                if ($w < Scores::ANGABEN[$art][3] || $w > Scores::ANGABEN[$art][4]) continue;
                $neu[$art] = (float)$w;
                $zeit = max($zeit, (int)$e['ausgefuellt']);
            }
        }
        if ($neu) self::angabenSetzen($k, $p, $neu, 'fragebogen', $zeit);
    }

    // ---- Verlauf --------------------------------------------------------------------------------------------------------------

    /**
     * Rechnet den Score und legt ihn in die Mappe. Verlangt Name und Geburtsdatum und einen vollständig ausgefüllten Score.
     * @return array Zeile des Verlaufs
     */
    public static function speichern(\PraxisherzModul $k, array $p, array $score, array $antworten, string $wer, ?int $jetzt = null, mixed $kommentar = ''): array {
        $jetzt ??= time();
        if ($p['schluessel'] === '') throw new \InvalidArgumentException('Zum Merken bitte Name und Geburtsdatum des Patienten angeben (oder den Patienten aus T2med öffnen).');
        $r = Scores::rechnen($score['titel'], $score['daten'], $antworten, $p, $jetzt, $kommentar);
        if (!$r['fertig']) throw new \InvalidArgumentException('Der Score ist noch nicht vollständig ausgefüllt.');
        $merken = [];
        foreach ($score['daten']['felder'] as $f) {
            $w = $r['antworten'][$f['id']] ?? null;
            if (!isset($f['angabe']) || $w === null) continue;
            $merken[$f['angabe']] = $f['typ'] === 'janein' ? ($w === 'ja' ? 1.0 : 0.0) : (float)$w;
        }
        $daten = ['titel' => $score['titel'], 'version' => $score['version'], 'antworten' => $r['antworten'], 'ergebnisse' => $r['ergebnisse'], 'kommentar' => $r['kommentar'], 'text' => $r['ausgabe']];
        $id = self::eintragen($k, $p['schluessel'], $score['id'], $daten, $wer, $jetzt);
        self::angabenSetzen($k, $p, $merken, 'score', $jetzt);
        return self::verlaufZeile($k, ['id' => $id, 'score_id' => $score['id'], 'zeit' => $jetzt, 'von' => $wer, 'daten' => $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), self::ZWECK), 'abgelegt' => 0]);
    }

    /** Eintrag verschlüsselt in den Verlauf. $daten['statt'] = Kennung eines nicht abgelegten Eintrags, den dieser ersetzt (verlauf()). @return int Kennung */
    public static function eintragen(\PraxisherzModul $k, string $schluessel, int $score, array $daten, string $wer, int $jetzt): int {
        $pdo = Speicher::pdo();
        $pdo->prepare('INSERT INTO score_ergebnisse (patient, score_id, zeit, von, daten) VALUES (?, ?, ?, ?, ?)')
            ->execute([$schluessel, $score, $jetzt, mb_substr($wer, 0, 80), $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), self::ZWECK)]);
        return (int)$pdo->lastInsertId();
    }

    private static function verlaufZeile(\PraxisherzModul $k, array $z): ?array {
        try {
            $d = json_decode($k->entschluesseln((string)$z['daten'], self::ZWECK), true);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($d)) return null;
        $e = is_array($d['ergebnisse'][0] ?? null) ? $d['ergebnisse'][0] : [];
        return ['id' => (int)$z['id'], 'score' => (int)$z['score_id'], 'zeit' => (int)$z['zeit'], 'von' => (string)$z['von'], 'abgelegt' => (int)$z['abgelegt'],
            'titel' => (string)($d['titel'] ?? ''), 'wert' => (string)($e['text'] ?? ''), 'stufe' => (string)($e['stufe'] ?? ''), 'art' => (string)($e['art'] ?? ''),
            'zahl' => is_int($e['wert'] ?? null) || is_float($e['wert'] ?? null) ? (float)$e['wert'] : null, 'text' => (string)($d['text'] ?? ''),
            'antworten' => is_array($d['antworten'] ?? null) ? $d['antworten'] : [], 'statt' => (int)($d['statt'] ?? 0), 'unklar' => (int)($d['unklar'] ?? 0),
            'akte' => is_array($d['akte'] ?? null) ? $d['akte'] : null];
    }

    /** Verlauf aller Mappen des Patienten. Ersetzte Einträge fehlen; nimmt jemand den neuen zurück, sind sie wieder da. @return list<array> jüngste zuerst */
    public static function verlauf(\PraxisherzModul $k, string|array $p): array {
        if (!($alle = self::schluessel($p))) return [];
        $s = Speicher::pdo()->prepare('SELECT * FROM score_ergebnisse WHERE patient IN ' . self::marken($alle) . ' ORDER BY zeit DESC, id DESC LIMIT ' . self::MAX_VERLAUF);
        $s->execute($alle);
        $zeilen = array_filter(array_map(static fn(array $z) => self::verlaufZeile($k, $z), $s->fetchAll()));
        $ersetzt = array_flip(array_filter(array_column($zeilen, 'statt')));
        return array_values(array_filter($zeilen, static fn(array $z): bool => !isset($ersetzt[$z['id']])));
    }

    /**
     * Eintrag aus dem Verlauf nehmen: eigene Einträge von heute jeder, alles andere nur mit dem Recht „löschen“. Was er ersetzt hat, geht mit;
     * $nur (Rückgängig) lässt es wieder erscheinen.
     */
    public static function loeschen(\PraxisherzModul $k, string|array $p, int $id, string $wer, bool $darfAlles, ?int $jetzt = null, bool $nur = false): void {
        $z = array_values(array_filter(self::verlauf($k, $p), static fn(array $z): bool => $z['id'] === $id))[0] ?? null;
        if (!$z) return;
        $heute = date('Y-m-d', $z['zeit']) === date('Y-m-d', $jetzt ?? time());
        if (!$darfAlles && !($heute && $z['von'] === mb_substr($wer, 0, 80))) throw new \InvalidArgumentException('Ältere oder fremde Einträge löschen darf nur, wer das Recht „Löschen“ hat.');
        self::weg($k, $p, $nur ? [$id] : [$id, ...self::ersetzte($k, $z['statt'])]);
    }

    /** Kette der ersetzten Einträge ab $id. @return list<int> */
    private static function ersetzte(\PraxisherzModul $k, int $id): array {
        $o = [];
        $s = Speicher::pdo()->prepare('SELECT * FROM score_ergebnisse WHERE id = ?');
        while ($id > 0 && !in_array($id, $o, true)) {
            $s->execute([$id]);
            $o[] = $id;
            $id = ($z = $s->fetch()) ? (self::verlaufZeile($k, $z)['statt'] ?? 0) : 0;
        }
        return $o;
    }

    private static function weg(\PraxisherzModul $k, string|array $p, array $ids): void {
        $alle = self::schluessel($p);
        if ($ids) Speicher::pdo()->prepare('DELETE FROM score_ergebnisse WHERE id IN ' . self::marken($ids) . ' AND patient IN ' . self::marken($alle))->execute([...array_values($ids), ...$alle]);
    }

    /** Nicht abgelegte Einträge eines Scores über alle Patienten, ohne ersetzte. @return list<array> jüngste zuerst */
    public static function offene(\PraxisherzModul $k, int $score): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM score_ergebnisse WHERE score_id = ? AND abgelegt = 0 ORDER BY zeit DESC, id DESC LIMIT 1000');
        $s->execute([$score]);
        $zeilen = array_filter(array_map(static fn(array $z) => self::verlaufZeile($k, $z), $s->fetchAll()));
        $ersetzt = array_flip(array_filter(array_column($zeilen, 'statt')));
        return array_values(array_filter($zeilen, static fn(array $z): bool => !isset($ersetzt[$z['id']])));
    }

    /** Eintrag soll doch nicht in die Akte (offene()); im Verlauf bleibt er. */
    public static function ohneAkte(\PraxisherzModul $k, int $id): void {
        foreach (self::offene($k, Geri::ID) as $z) if ($z['id'] === $id) self::merken($k, $id, 'akte', null);
    }

    /** Vermerkt, dass der Ausgang einer Ablage ungeklärt ist ($zeit > 0) bzw. wieder geklärt (0). */
    private static function unklarMerken(\PraxisherzModul $k, int $id, int $zeit): void { self::merken($k, $id, 'unklar', $zeit); }

    private static function merken(\PraxisherzModul $k, int $id, string $feld, ?int $wert): void {
        $pdo = Speicher::pdo();
        $s = $pdo->prepare('SELECT daten FROM score_ergebnisse WHERE id = ?');
        $s->execute([$id]);
        $d = json_decode($k->entschluesseln((string)$s->fetchColumn(), self::ZWECK), true);
        $d[$feld] = $wert;
        $pdo->prepare('UPDATE score_ergebnisse SET daten = ? WHERE id = ?')->execute([$k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE), self::ZWECK), $id]);
    }

    /** Angaben für die Kette der Basis (\PraxisherzRueckweg): Aufruf aus T2med, sonst Patientennummer aus dem Telefonbuch bzw. aus dem Aufruf. */
    private static function kette(\PraxisherzModul $k, array $p, int $jetzt): array {
        $bitte = 'Zum Ablegen den Patienten in T2med öffnen und dort „Geri-Assessment“, „Scores“ oder „Fragebogen“ klicken.';
        $kontext = (string)$p['kontext'];
        return ['kontext' => $kontext, 'token' => $kontext !== '' ? (string)Start::token($k, $kontext, $jetzt) : '', 'bis' => (int)($p['bis'] ?? 0),
            'patient' => ['name' => (string)$p['name']] + Uebertragung::patientFuerT2med(['pid' => $p['pid'], 'nummer' => $p['nummer'], 'name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum']]),
            'daten' => Speicher::$data, 'platz' => static fn(): string => \PraxisherzGdt::platzHier($k), 'aktion' => 'fragebogen-scores', 'titel' => 'Scores', 'jetzt' => $jetzt, 'kein_weg' => $bitte,
            'abgelaufen' => 'Der Zugang aus T2med ist abgelaufen. ' . $bitte];
    }

    /** Ablegen möglich: aus T2med aufgerufen (gilt auch, wenn der Aufruf abgelaufen ist und ein Ersatzweg geht) oder Patientennummer mit Device Flow bzw. GDT. */
    public static function ablegbar(array $p, ?\PraxisherzModul $k = null, ?int $jetzt = null): bool {
        return $p['kontext'] !== '' || \PraxisherzRueckweg::moeglich($k ?? new \PraxisherzModul('fragebogen'), self::kette($k ?? new \PraxisherzModul('fragebogen'), $p, $jetzt ?? time())) !== [];
    }

    /** Wie die letzte Ablage in die Akte ging, falls nicht einfach über den Aufruf („In die Akte per GDT, weil …“), sonst ''. */
    public static string $weg = '';

    /**
     * Schreibt die gewählten, noch nicht abgelegten Scores als einen Akteneintrag in die T2med-Akte (Kette der Basis: Aufruf, Device Flow, GDT).
     * $nachgesehen: War der Ausgang beim letzten Mal ungeklärt, muss erst jemand in T2med nachgesehen haben.
     * @return int Anzahl der abgelegten Scores
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $p, array $ids, ?int $jetzt = null, bool $nachgesehen = false): int {
        return self::gesperrt($p, static fn(): int => self::schreiben($k, $fhir, $p, $ids, $jetzt ?? time(), $nachgesehen));
    }

    /** „Steht der Eintrag in T2med?“ – Ja: Jemand hat ihn dort gesehen, die ungeklärten Scores gelten als abgelegt. @return int Anzahl */
    public static function steht(\PraxisherzModul $k, array $p, array $ids, ?int $jetzt = null): int {
        return self::gesperrt($p, static function () use ($k, $p, $ids, $jetzt): int {
            $ids = array_flip(array_map('intval', $ids));
            $zeilen = array_filter(self::verlauf($k, $p), static fn($z) => isset($ids[$z['id']]) && $z['abgelegt'] === 0 && $z['unklar'] > 0);
            if (!$zeilen) throw new \InvalidArgumentException('Hier ist nichts mehr zu entscheiden.');
            self::abgelegt($k, $p, $zeilen, $jetzt ?? time());
            return count($zeilen);
        });
    }

    private static function abgelegt(\PraxisherzModul $k, array $p, array $zeilen, int $jetzt): void {
        $s = Speicher::pdo()->prepare('UPDATE score_ergebnisse SET abgelegt = ? WHERE id = ?');
        foreach ($zeilen as $z) {
            $s->execute([$jetzt, $z['id']]);
            self::unklarMerken($k, $z['id'], 0);
            self::weg($k, $p, self::ersetzte($k, $z['statt']));       // steht jetzt in der Akte: Rückgängig gibt es nicht mehr
        }
    }

    private static function schreiben(\PraxisherzModul $k, Fhir $fhir, array $p, array $ids, int $jetzt, bool $nachgesehen): int {
        self::$weg = '';
        $a = self::kette($k, $p, $jetzt);
        if (!self::ablegbar($p, $k, $jetzt)) throw new \InvalidArgumentException($a['kein_weg']);
        $ids = array_flip(array_map('intval', $ids));
        $zeilen = array_reverse(array_values(array_filter(self::verlauf($k, $p), static fn($z) => isset($ids[$z['id']]) && $z['abgelegt'] === 0 && $z['text'] !== '')));
        if (!$zeilen) throw new \InvalidArgumentException('Es gibt nichts abzulegen.');
        if (!$nachgesehen && array_filter($zeilen, static fn(array $z): bool => $z['unklar'] > 0)) throw new \InvalidArgumentException(\PraxisherzMarke::FRAGE . ' Das ist unklar. ' . \PraxisherzMarke::HINWEIS);
        $text = implode("\n", array_map(static fn($z) => $z['text'], $zeilen));
        if (mb_strlen($text) > 4000) throw new \InvalidArgumentException('Der Akteneintrag wäre zu lang (über 4000 Zeichen). Bitte weniger Scores auf einmal ablegen.');
        $kuerzel = Scores::einstellungen()['kuerzel'];
        // Vor dem Schreiben festhalten: Bricht der Vorgang mittendrin ab, sieht erst jemand in T2med nach
        foreach ($zeilen as $z) self::unklarMerken($k, $z['id'], $jetzt);
        try {
            $r = \PraxisherzRueckweg::ablegen($k, $a + ['fhir' => $fhir, 'teile' => [['name' => 'Akteneintrag', 'gdt' => ['text' => $text],
                'fhir' => static fn($f, string $kontext, string $token) => $f->eintragAblegen($kontext, $token, $kuerzel, $text, $jetzt)]]]);
        } catch (\PraxisherzUnklar $x) {
            throw new \InvalidArgumentException($x->getMessage());
        } catch (\InvalidArgumentException | \RuntimeException $x) {
            foreach ($zeilen as $z) self::unklarMerken($k, $z['id'], 0);      // sicher nicht geschrieben
            throw new \InvalidArgumentException('In T2med nicht abgelegt: ' . $x->getMessage());
        }
        self::$weg = $r['text'];
        self::abgelegt($k, $p, $zeilen, $jetzt);
        return count($zeilen);
    }

    /** Gemerkte Angaben bleiben mindestens so lange wie der Verlauf. */
    public static function angabenTage(): int { $e = Scores::einstellungen(); return max($e['verlauf_tage'], $e['angaben_tage']); }

    /** Löschfristen: Verlauf und gemerkte Angaben nach der eingestellten Zeit. */
    public static function aufraeumen(?int $jetzt = null): void {
        $jetzt ??= time();
        $e = Scores::einstellungen();
        $pdo = Speicher::pdo();
        $pdo->prepare('DELETE FROM score_ergebnisse WHERE zeit < ?')->execute([$jetzt - $e['verlauf_tage'] * 86400]);
        $pdo->prepare('DELETE FROM score_angaben WHERE geaendert < ?')->execute([$jetzt - self::angabenTage() * 86400]);
    }
}
