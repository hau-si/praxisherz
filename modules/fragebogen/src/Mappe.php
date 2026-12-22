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
     * Patient aus der Anfrage: mit gültigem T2med-Kontext gelten nur dessen Daten, sonst die von Hand eingegebenen.
     * @return array{schluessel:string, pid:string, name:string, geburtsdatum:string, geschlecht:string, alter:?int, kontext:string}|null
     */
    public static function patient(mixed $roh, ?int $jetzt = null): ?array {
        if (!is_array($roh)) return null;
        $jetzt ??= time();
        $wahl = in_array($roh['geschlecht'] ?? '', ['w', 'm'], true) ? (string)$roh['geschlecht'] : '';
        $kontext = is_string($roh['kontext'] ?? null) ? $roh['kontext'] : '';
        if ($kontext !== '') {
            $t2 = Start::patient($kontext, $jetzt);
            if (!$t2) throw new \InvalidArgumentException('Der Patient aus T2med ist nicht mehr geöffnet (höchstens 4 Stunden). Bitte in T2med erneut „Fragebogen“ klicken.');
            $g = (string)($t2['geschlecht'] ?? '');
            // Kennt T2med kein Geschlecht (oder „divers“), gilt für Formeln die Wahl in der Mappe.
            return ['schluessel' => 'p:' . hash('sha256', (string)$t2['pid']), 'pid' => (string)$t2['pid'], 'name' => (string)$t2['name'], 'geburtsdatum' => (string)$t2['geburtsdatum'],
                'geschlecht' => $g === 'w' || $g === 'm' ? $g : $wahl, 'alter' => Boegen::alter((string)$t2['geburtsdatum'], $jetzt), 'kontext' => $kontext, 'nummer' => ''];
        }
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/\p{C}+/u', ' ', is_string($roh['name'] ?? null) ? $roh['name'] : '')));
        $geb = is_string($roh['geburtsdatum'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $roh['geburtsdatum']) && $roh['geburtsdatum'] <= date('Y-m-d', $jetzt) ? $roh['geburtsdatum'] : '';
        $alter = $geb !== '' ? Boegen::alter($geb, $jetzt) : null;
        if ($alter !== null && $alter > 130) { $geb = ''; $alter = null; }
        $name = mb_substr($name, 0, 80);
        // Patientennummer nur aus dem Telefonbuch (mit Geburtsdatum): dann geht Ablegen ohne Aufruf aus der Akte (Zugang der Basis).
        $nummer = ($roh['quelle'] ?? '') === 'telefonbuch' && $geb !== '' && is_string($roh['nummer'] ?? null) && preg_match('/^[0-9]{1,12}$/D', $roh['nummer']) ? ltrim($roh['nummer'], '0') : '';
        // Speichern (Angaben, Verlauf) geht nur mit Name und Geburtsdatum; rechnen auch ohne.
        $schluessel = $name !== '' && $geb !== '' ? 'h:' . hash('sha256', mb_strtolower($name) . '|' . $geb) : '';
        return ['schluessel' => $schluessel, 'pid' => '', 'name' => $name, 'geburtsdatum' => $geb, 'geschlecht' => $wahl, 'alter' => $alter, 'kontext' => '', 'nummer' => $nummer];
    }

    // ---- Gemerkte Angaben ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{w:float, z:int, q:string}> Kennung → Wert, Zeit, Quelle (eingabe|score|fragebogen) */
    public static function angaben(\PraxisherzModul $k, string $schluessel): array {
        if ($schluessel === '') return [];
        $s = Speicher::pdo()->prepare('SELECT daten FROM score_angaben WHERE patient = ?');
        $s->execute([$schluessel]);
        $roh = $s->fetchColumn();
        if (!is_string($roh)) return [];
        try {
            $d = json_decode($k->entschluesseln($roh, self::ZWECK), true);
        } catch (\Throwable) {
            return [];
        }
        $o = [];
        foreach (is_array($d) ? $d : [] as $n => $a) {
            if (isset(Scores::ANGABEN[$n]) && is_array($a) && (is_int($a['w'] ?? null) || is_float($a['w'] ?? null))) $o[$n] = ['w' => (float)$a['w'], 'z' => (int)($a['z'] ?? 0), 'q' => (string)($a['q'] ?? 'eingabe')];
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
    public static function angabenSetzen(\PraxisherzModul $k, string $schluessel, array $neu, string $quelle, ?int $jetzt = null): void {
        if ($schluessel === '' || !$neu) return;
        $jetzt ??= time();
        $alt = self::angaben($k, $schluessel);
        foreach ($neu as $n => $w) {
            if (!isset(Scores::ANGABEN[$n])) continue;
            if ($w === null) { unset($alt[$n]); continue; }
            if (isset($alt[$n]) && abs($alt[$n]['w'] - (float)$w) < 1e-9 && $quelle === 'score') { $alt[$n]['z'] = $jetzt; continue; }   // bestätigt: nur das Datum
            $alt[$n] = ['w' => (float)$w, 'z' => $jetzt, 'q' => $quelle];
        }
        $pdo = Speicher::pdo();
        if (!$alt) { $pdo->prepare('DELETE FROM score_angaben WHERE patient = ?')->execute([$schluessel]); return; }
        $pdo->prepare('INSERT INTO score_angaben (patient, daten, geaendert) VALUES (?, ?, ?) ON CONFLICT(patient) DO UPDATE SET daten = excluded.daten, geaendert = excluded.geaendert')
            ->execute([$schluessel, $k->verschluesseln((string)json_encode($alt), self::ZWECK), $jetzt]);
    }

    /**
     * Größe und Gewicht, die der Patient selbst in einem Fragebogen angegeben hat (jüngster ausgefüllter Bogen), übernehmen, wenn sie neuer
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
        $alt = self::angaben($k, $p['schluessel']);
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
            foreach (Boegen::messwerte($bogen, (array)($inhalt['antworten'] ?? [])) as $art => $w) {
                if (isset($neu[$art]) || !isset(Scores::ANGABEN[$art]) || (int)$e['ausgefuellt'] <= ($alt[$art]['z'] ?? 0)) continue;
                if ($w < Scores::ANGABEN[$art][3] || $w > Scores::ANGABEN[$art][4]) continue;
                $neu[$art] = (float)$w;
                $zeit = max($zeit, (int)$e['ausgefuellt']);
            }
        }
        if ($neu) self::angabenSetzen($k, $p['schluessel'], $neu, 'fragebogen', $zeit);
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
        $pdo = Speicher::pdo();
        $pdo->prepare('INSERT INTO score_ergebnisse (patient, score_id, zeit, von, daten) VALUES (?, ?, ?, ?, ?)')
            ->execute([$p['schluessel'], $score['id'], $jetzt, mb_substr($wer, 0, 80), $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), self::ZWECK)]);
        $id = (int)$pdo->lastInsertId();
        self::angabenSetzen($k, $p['schluessel'], $merken, 'score', $jetzt);
        return self::verlaufZeile($k, ['id' => $id, 'score_id' => $score['id'], 'zeit' => $jetzt, 'von' => $wer, 'daten' => $k->verschluesseln((string)json_encode($daten, JSON_UNESCAPED_UNICODE), self::ZWECK), 'abgelegt' => 0]);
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
            'antworten' => is_array($d['antworten'] ?? null) ? $d['antworten'] : []];
    }

    /** @return list<array> jüngste zuerst */
    public static function verlauf(\PraxisherzModul $k, string $schluessel): array {
        if ($schluessel === '') return [];
        $s = Speicher::pdo()->prepare('SELECT * FROM score_ergebnisse WHERE patient = ? ORDER BY zeit DESC, id DESC LIMIT ' . self::MAX_VERLAUF);
        $s->execute([$schluessel]);
        return array_values(array_filter(array_map(static fn(array $z) => self::verlaufZeile($k, $z), $s->fetchAll())));
    }

    /** Eintrag aus dem Verlauf nehmen: eigene Einträge von heute jeder, alles andere nur mit dem Recht „löschen“. */
    public static function loeschen(string $schluessel, int $id, string $wer, bool $darfAlles, ?int $jetzt = null): void {
        $s = Speicher::pdo()->prepare('SELECT zeit, von FROM score_ergebnisse WHERE id = ? AND patient = ?');
        $s->execute([$id, $schluessel]);
        $z = $s->fetch();
        if (!$z) return;
        $heute = date('Y-m-d', (int)$z['zeit']) === date('Y-m-d', $jetzt ?? time());
        if (!$darfAlles && !($heute && $z['von'] === $wer)) throw new \InvalidArgumentException('Ältere oder fremde Einträge löschen darf nur, wer das Recht „Löschen“ hat.');
        Speicher::pdo()->prepare('DELETE FROM score_ergebnisse WHERE id = ?')->execute([$id]);
    }

    /** Ablegen möglich: aus T2med aufgerufen oder Patient aus dem Telefonbuch mit Nummer und Geburtsdatum wenn die Basis den Device Flow für das Modul eingeschaltet hat. */
    /** Zugang „GDT“: gewählte Scores als Befundtext an den Auftrag aus T2med bzw. nach Patientennummer. */
    private static function gdtAblegen(\PraxisherzModul $k, array $p, array $ids, int $jetzt): int {
        if (!\PraxisherzGdt::istKontext((string)$p['kontext']) && (string)($p['nummer'] ?? '') === '') {
            throw new \InvalidArgumentException('Zum Ablegen in T2med beim Patienten das Gerät „Praxisherz Scores“ aufrufen.');
        }
        $ids = array_flip(array_map('intval', $ids));
        $zeilen = array_reverse(array_values(array_filter(self::verlauf($k, $p['schluessel']), static fn($z) => isset($ids[$z['id']]) && $z['abgelegt'] === 0 && $z['text'] !== '')));
        if (!$zeilen) throw new \InvalidArgumentException('Es gibt nichts abzulegen.');
        $teile = preg_split('/\s+/u', trim((string)$p['name'])) ?: [];
        $nach = (string)array_pop($teile);
        $patient = ['nummer' => (string)($p['nummer'] ?? ''), 'nachname' => $nach, 'vorname' => implode(' ', $teile), 'geburtsdatum' => (string)$p['geburtsdatum']];
        try {
            \PraxisherzGdt::zurueck($k, Speicher::$data, (string)$p['kontext'], $patient, 'fragebogen-scores', implode("\n", array_map(static fn($z) => $z['text'], $zeilen)), '', 'Scores', '', $jetzt);
        } catch (\RuntimeException $x) {
            throw new \InvalidArgumentException('Nicht an T2med übergeben: ' . $x->getMessage());
        }
        $s = Speicher::pdo()->prepare('UPDATE score_ergebnisse SET abgelegt = ? WHERE id = ? AND patient = ?');
        foreach ($zeilen as $z) $s->execute([$jetzt, $z['id'], $p['schluessel']]);
        return count($zeilen);
    }

    public static function ablegbar(array $p, ?\PraxisherzModul $k = null): bool {
        if ($p['kontext'] !== '') return true;
        $k ??= new \PraxisherzModul('fragebogen');
        if (Uebertragung::gdt($k)) return ($p['nummer'] ?? '') !== '';
        return ($p['nummer'] ?? '') !== '' && $p['geburtsdatum'] !== '' && $k->ohneAufruf() && method_exists(Fhir::class, 'kontextOhneAkte');
    }

    /**
     * Schreibt die gewählten, noch nicht abgelegten Scores als einen Akteneintrag in die T2med-Akte.
     * @return int Anzahl der abgelegten Scores
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $p, array $ids, ?int $jetzt = null): int {
        $jetzt ??= time();
        $kontext = $p['kontext'];
        if (Uebertragung::gdt($k)) return self::gdtAblegen($k, $p, $ids, $jetzt);
        if ($kontext !== '') {
            $token = Start::token($k, $kontext, $jetzt);
            if ($token === null) throw new \InvalidArgumentException('Der Zugang zu T2med ist abgelaufen. Bitte den Patienten in T2med erneut mit „Fragebogen“ öffnen.');
        } else {
            // Patient aus dem Telefonbuch: Kontext über den automatischen Abgleich (Patientennummer und Geburtsdatum, Device Flow der Basis)
            $zugang = self::ablegbar($p, $k) ? $k->t2medZugang(60) : null;
            if ($zugang === null && self::ablegbar($p, $k)) throw new \InvalidArgumentException('Nicht abgelegt: Die Anmeldung bei T2med fehlt oder ist abgelaufen (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte). Oder den Patienten in T2med öffnen und dort „Fragebogen“ klicken.');
            if ($zugang === null) throw new \InvalidArgumentException('Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken.');
            try {
                $r = $fhir->kontextOhneAkte($zugang, Uebertragung::patientFuerT2med(['pid' => '', 'nummer' => $p['nummer'], 'name' => $p['name'], 'geburtsdatum' => $p['geburtsdatum']]));
            } catch (\RuntimeException $x) {
                throw new \InvalidArgumentException('In T2med nicht abgelegt: ' . $x->getMessage());
            }
            $kontext = (string)$r['kontext'];
            $token = (string)$zugang['token'];
        }
        $ids = array_flip(array_map('intval', $ids));
        $zeilen = array_reverse(array_values(array_filter(self::verlauf($k, $p['schluessel']), static fn($z) => isset($ids[$z['id']]) && $z['abgelegt'] === 0 && $z['text'] !== '')));
        if (!$zeilen) throw new \InvalidArgumentException('Es gibt nichts abzulegen.');
        $text = implode("\n", array_map(static fn($z) => $z['text'], $zeilen));
        if (mb_strlen($text) > 4000) throw new \InvalidArgumentException('Der Akteneintrag wäre zu lang (über 4000 Zeichen). Bitte weniger Scores auf einmal ablegen.');
        try {
            $fhir->eintragAblegen($kontext, $token, Scores::einstellungen()['kuerzel'], $text, $jetzt);
        } catch (\RuntimeException $x) {
            throw new \InvalidArgumentException('In T2med nicht abgelegt: ' . $x->getMessage());
        }
        $s = Speicher::pdo()->prepare('UPDATE score_ergebnisse SET abgelegt = ? WHERE id = ? AND patient = ?');
        foreach ($zeilen as $z) $s->execute([$jetzt, $z['id'], $p['schluessel']]);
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
