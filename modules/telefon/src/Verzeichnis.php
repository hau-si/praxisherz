<?php
declare(strict_types=1);
namespace PraxisherzTelefon;

/**
 * Telefonbuch des Telefons = Patientenverzeichnis der Basis (Praxis → Patienten; seit Telefon 0.1.0-beta.128 zentral, Wunsch des Nutzers
 * 17.12.2026). Patienten (aus der CSV-Liste der Patientensuche von T2med oder von Hand) und feste Nummern (Apotheken, Labor …) pflegt die
 * Basis; das Telefon liest nur (PraxisherzPatienten der Modulhilfe, Verbindung „patienten“): Suche, Namen in „Anrufe“, Zuordnung der
 * Anliegen, Anrufername am Telefon (lib/anrufername.agi liest dieselbe Datei). Eigene Einstellungen des Telefons: Anrufername am Telefon,
 * Akte bei Anruf öffnen (<daten>/t2med/einstellungen.json); die Ortsvorwahl steht im Verzeichnis der Basis.
 */
final class Verzeichnis {
    /** Klasse der Basis (nur lesend) oder null, wenn es (noch) kein Verzeichnis gibt. */
    private static function basis(): ?string { return \PraxisherzPatienten::verzeichnis(); }

    /** @param callable(string): mixed $f */
    private static function lesen(callable $f, mixed $sonst): mixed {
        $k = self::basis();
        if (!$k) return $sonst;
        try { return $f($k); } catch (\PDOException) { return $sonst; }   // gerade gesperrt oder beschädigt: wie leer
    }

    // ---- Einstellungen -------------------------------------------------------------------------------------------
    private static function datei(): string {
        $d = Anlage::$data . '/t2med';
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d . '/einstellungen.json';
    }

    public static function einstellungen(): array {
        $d = json_decode((string)@file_get_contents(self::datei()), true);
        $d = is_array($d) ? $d : [];
        return ['ortsvorwahl' => (string)self::lesen(fn($k) => $k::einstellungen()['ortsvorwahl'], ''), 'anrufername' => ($d['anrufername'] ?? true) !== false,
            'anrufakte' => ($d['anrufakte'] ?? true) !== false];
    }

    /** Ändert nur die mitgegebenen Schalter (anrufername, anrufakte); jeder steht in einem eigenen Formular. */
    public static function einstellungenSpeichern(array $p): void {
        Anlage::gesperrt('verzeichnis', static function () use ($p): void {
            $e = self::einstellungen();
            $neu = [];
            foreach (['anrufername', 'anrufakte'] as $f) $neu[$f] = array_key_exists($f, $p) ? !empty($p[$f]) : $e[$f];
            Anlage::atomar(self::datei(), (string)json_encode($neu), 0644);         // Asterisk (gleicher Benutzer) liest sie im AGI
        });
    }

    /**
     * Frühere eigene Datei des Telefonbuchs (bis beta.127, <daten>/t2med/patienten.sqlite) löschen – erst, wenn das Verzeichnis der Basis
     * lesbar ist und mindestens so viele Einträge hat (die Basis übernimmt die Datei beim Update). true = gelöscht.
     */
    public static function altesEntfernen(): bool {
        $alt = Anlage::$data . '/t2med/patienten.sqlite';
        if (!is_file($alt) || self::basis() === null) return false;
        try {
            $n = (int)(new \PDO('sqlite:' . $alt, null, null, [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY]))->query('SELECT COUNT(*) FROM patienten')->fetchColumn();
        } catch (\PDOException) { return false; }
        if (self::stand()['anzahl'] < $n) return false;
        foreach (['', '-wal', '-shm', '-journal'] as $x) @unlink($alt . $x);
        foreach (['import.csv', 'import.json'] as $x) @unlink(Anlage::$data . '/t2med/' . $x);
        return true;
    }

    // ---- Nummern ---------------------------------------------------------------------------------------------------
    /**
     * Einheitlicher Schlüssel einer Telefonnummer (wie kienzlefon-t2med Phone::key, gleich in lib/anrufername.agi): Ziffern ohne +,
     * deutsch mit 49. 030 1234567, +49 30 1234567, 0049…, 49301234567 und „+49 (0)30 …“ ergeben 49301234567. Ohne Vorwahl nur mit
     * eingestellter Ortsvorwahl. null, wenn sich nichts Eindeutiges ergibt.
     */
    public static function schluessel(string $roh, string $ortsvorwahl = ''): ?string {
        $s = trim(str_ireplace(['tel:', '(0)'], '', $roh));
        if (!preg_match('/^\+?[0-9 ()\/.-]{3,40}$/D', $s)) return null;
        $plus = str_starts_with($s, '+');
        $d = preg_replace('/\D/', '', $s) ?? '';
        $k = match (true) {
            $plus => $d,
            str_starts_with($d, '00') => substr($d, 2),
            str_starts_with($d, '0') => '49' . substr($d, 1),
            str_starts_with($d, '49') && strlen($d) >= 10 => $d,
            $ortsvorwahl !== '' && strlen($d) >= 3 && strlen($d) <= 9 => '49' . substr($ortsvorwahl, 1) . $d,
            default => '',
        };
        return preg_match('/^[1-9][0-9]{5,14}$/D', $k) ? $k : null;
    }

    /** Anzeige: 49301234567 → 030 1234567, sonst +… */
    public static function anzeige(string $schluessel): string { return str_starts_with($schluessel, '49') ? '0' . substr($schluessel, 2) : '+' . $schluessel; }

    public static function suchname(string $vorname, string $nachname): string {
        $s = mb_strtolower($vorname . ' ' . $nachname);
        return strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a']);
    }

    // ---- Lesen (Verzeichnis der Basis) ---------------------------------------------------------------------------
    /** Stand: anzahl, zeit (0 = keins), patienten, fest. */
    public static function stand(): array {
        return self::lesen(fn($k) => $k::stand(), ['anzahl' => 0, 'zeit' => 0, 'begrenzt' => false, 'patienten' => 0, 'fest' => 0]);
    }

    /** Suche nach Name, Patientennummer oder Telefonnummer (alle Wörter müssen passen); $art = patient|fest|''. */
    public static function suchen(string $q, int $max = 30, string $art = ''): array { return self::lesen(fn($k) => $k::suchen($q, $max, $art), []); }

    /** Patientenwahl der anderen Module: nur Nummer, Namen und Geburtsdatum. */
    public static function patientWahl(string $q, int $max = 10): array { return self::lesen(fn($k) => $k::patientWahl($q, $max), []); }

    public static function nachPatientennummer(string $nr): ?array { return self::lesen(fn($k) => $k::nachPatientennummer($nr), null); }

    /** Patient zu einer Anrufernummer; null, wenn keiner oder mehrere verschiedene. */
    public static function nachNummer(string $nummer): ?array { return self::lesen(fn($k) => $k::nachNummer($nummer), null); }

    /** Alle Einträge zu einer Nummer (gemeinsame Festnetznummern ergeben mehrere Treffer). */
    public static function alleNachNummer(string $nummer, int $max = 10): array { return self::lesen(fn($k) => $k::alleNachNummer($nummer, $max), []); }

    /**
     * Gehört die Nummer einer Auskunftsperson (Praxis → Verzeichnis, „Wer darf Auskunft bekommen?“)? Je Patient eine Zeile {rid, name, wer, umfang, patient},
     * nur Personen, deren Erlaubnis heute gilt. Eine eigene Nummer geht vor: Dann ist die Liste leer, außer mit $auch (für einen Hinweis daneben);
     * eigen = der Patient hat die Nummer selbst (gemeinsamer Anschluss): Niemand weiß, wer von beiden anruft.
     */
    public static function auskunft(string $nummer, int $max = 10, bool $auch = false): array {
        if ($nummer === '' || (!$auch && self::alleNachNummer($nummer, 1))) return [];
        $l = self::lesen(fn($k) => method_exists($k, 'auskunftZurNummer') ? $k::auskunftZurNummer($nummer, $max) : [], []);
        $eigene = $l && $auch ? array_map('intval', array_column(self::alleNachNummer($nummer, 50), 'rid')) : [];
        return array_map(static fn(array $a): array => $a + ['eigen' => in_array((int)$a['rid'], $eigene, true)], $l);
    }

    /** Gehört die Nummer einem Heim oder einem anderen festen Eintrag (Praxis → Verzeichnis)? Name oder ''. */
    public static function festName(string $nummer): string {
        return $nummer === '' ? '' : (string)(self::lesen(fn($k) => method_exists($k, 'festZurNummer') ? $k::festZurNummer($nummer, 'telefon') : null, null)['benennung'] ?? '');
    }

    /** Gehören diese Nummern nicht (nur) dem Patienten? PraxisherzPatienten::fremd der Basis (ältere Basis: leer). $p = Eintrag mit rid oder null. */
    public static function fremd(?array $p, string ...$nummern): array {
        return method_exists('PraxisherzPatienten', 'fremd') ? \PraxisherzPatienten::fremd($p, ...array_filter($nummern, static fn(string $n): bool => $n !== '')) : [];
    }

    /** Gehört die Nummer einer Auskunftsperson dieses Patienten (auch einer früheren) oder einem Heim? Dann ist sie nicht seine eigene und wird nie bei ihm eingetragen. */
    public static function nichtSeine(array $p, string $nummer): bool { return self::auskunftNummer($p, $nummer) || self::festName($nummer) !== ''; }

    private static function auskunftNummer(array $p, string $nummer): bool {
        return $nummer !== '' && isset($p['rid']) && self::lesen(fn($k) => method_exists($k, 'auskunftNummer') && $k::auskunftNummer((int)$p['rid'], $nummer), false);
    }

    /**
     * Ginge eine Nachricht an diese Nummer gar nicht an den Patienten, sondern an sein Heim oder seine Auskunftsperson? {wer, gilt} oder null (eigene oder unbekannte Nummer).
     * gilt = die Erlaubnis besteht heute; einer früheren Auskunftsperson schickt niemand mehr etwas mit einem Klick. Ohne Patient zählt, wem die Nummer allein gehört.
     */
    public static function fremdeNummer(?array $p, string $nummer): ?array {
        if (($heim = self::festName($nummer)) !== '') return ['wer' => $heim, 'gilt' => true];
        // auch seine eigene Nummer: Hat er der Person, die sie mitbenutzt, die Auskunft entzogen, geht nichts mehr von selbst dorthin
        if ($nummer !== '' && $p !== null && array_filter(self::fremd($p, $nummer), static fn(array $f): bool => $f['widerrufen'])) return ['wer' => 'einer früheren Auskunftsperson', 'gilt' => false, 'auch' => in_array((int)($p['rid'] ?? 0), array_map('intval', array_column(self::alleNachNummer($nummer, 50), 'rid')), true)];
        if ($nummer === '' || ($p !== null && ($p['handy'] ?? '') === $nummer)) return null;
        if ($p === null) return ($l = self::auskunft($nummer, 50)) ? ['wer' => count(array_unique(array_map(self::auskunftPerson(...), $l))) === 1 ? self::auskunftPerson($l[0]) : (self::auskunftName($l) ?: 'einer Auskunftsperson'), 'gilt' => true] : null;
        foreach (self::auskunft($nummer, 50, true) as $a) if ((int)$a['rid'] === (int)($p['rid'] ?? 0)) return $a['eigen'] ? null : ['wer' => self::auskunftPerson($a), 'gilt' => true];
        return self::auskunftNummer($p, $nummer) && !in_array((int)$p['rid'], array_map('intval', array_column(self::alleNachNummer($nummer, 50), 'rid')), true) ? ['wer' => 'einer früheren Auskunftsperson', 'gilt' => false] : null;
    }

    /** „Anna Beispiel (Ehefrau)“ */
    public static function auskunftPerson(array $a): string { return $a['name'] . ($a['wer'] !== '' ? ' (' . $a['wer'] . ')' : ''); }

    /** Wer ruft an, wenn die Nummer nur Auskunftspersonen gehört: ein Name, wenn es überall dieselbe Person ist, sonst ''. */
    public static function auskunftName(array $liste): string {
        $n = array_unique(array_column($liste, 'name'));
        return count($n) === 1 ? (string)reset($n) : '';
    }

    /** Satz zu einem Patienten: „Anna Beispiel (Ehefrau) ruft an, Auskunft nur zu Terminen und Rezepten“; hat er die Nummer selbst, „Unter dieser Nummer auch: …“. */
    public static function auskunftSatz(array $a): string { return (($a['eigen'] ?? false) ? 'Unter dieser Nummer auch: ' . self::auskunftPerson($a) : self::auskunftPerson($a) . ' ruft an') . ($a['umfang'] === 'termine' ? ', Auskunft nur zu Terminen und Rezepten' : ''); }

    /** Patienten mit dieser E-Mail-Adresse (ältere Basis ohne die Funktion: keine). */
    public static function nachEmail(string $mail, int $max = 5): array { return self::lesen(fn($k) => method_exists($k, 'nachEmail') ? $k::nachEmail($mail, $max) : [], []); }

    /** Ein Eintrag mit seinen Nummern oder null. */
    public static function eintrag(int $rid): ?array { return self::lesen(fn($k) => $k::eintrag($rid), null); }

    /** Geburtsdatum aus der Spracherkennung („12.05.1985“, „12. Mai 1985“, „1985-05-12“) als JJJJ-MM-TT, sonst ''. */
    public static function datum(string $text): string {
        $t = mb_strtolower(trim($text));
        $monate = ['januar' => 1, 'jänner' => 1, 'februar' => 2, 'märz' => 3, 'maerz' => 3, 'april' => 4, 'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'dezember' => 12];
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) [$j, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $t, $m)) [$d, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/(\d{1,2})\.?\s+([a-zäöü]+)\s+(\d{4})/u', $t, $m) && isset($monate[$m[2]])) [$d, $mo, $j] = [(int)$m[1], $monate[$m[2]], (int)$m[3]];
        else return '';
        return checkdate($mo, $d, $j) ? sprintf('%04d-%02d-%02d', $j, $mo, $d) : '';
    }

    /**
     * Passende Patienten zu einem Anliegen: über die Nummern (Rückruf- und Anrufernummer, alle Treffer) und über Vor-/Nachname,
     * mit Geburtsdatum genauer. Nur das lokale Verzeichnis, keine Abfrage an T2med. Je Treffer `gruende` (nummer, name, geburt)
     * und `sicher` (zwei Merkmale passen). Beste zuerst; reine Namenstreffer nur, wenn nichts Besseres da ist.
     */
    public static function passende(array $nummern, string $vorname, string $nachname, string $geburt, int $max = 8, string $email = ''): array {
        if (!self::basis()) return [];
        $treffer = [];
        $merken = static function (array $p, string $grund) use (&$treffer): void {
            $treffer[$p['rid']] ??= $p + ['gruende' => []];
            $treffer[$p['rid']]['gruende'][$grund] = true;
        };
        foreach (array_unique(array_filter(array_map('trim', $nummern))) as $n) foreach (self::alleNachNummer($n) as $p) if ($p['art'] === 'patient') $merken($p, 'nummer');
        // E-Mail-Anliegen: Absenderadresse steht beim Patienten im Verzeichnis (zählt wie die Rufnummer)
        if ($email !== '') foreach (self::nachEmail($email) as $p) $merken($p, 'email');
        $geb = self::datum($geburt);
        $vorname = trim($vorname);
        $nachname = trim($nachname);
        // Namenstreffer: Vor- und Nachname; falsch verstandener Nachname: Vorname + Geburtsdatum.
        if ($nachname !== '') foreach (self::suchen(trim("$vorname $nachname"), 30, 'patient') as $p) $merken($p, 'name');
        if ($geb !== '' && ($vorname !== '' || $nachname !== '')) foreach (self::mitGeburt($vorname !== '' ? $vorname : $nachname, $geb) as $p) $merken($p, 'name');
        // Auskunftsperson ruft an: Patienten, für die sie anrufen darf. Hat jemand die Nummer als eigene, zählt das nur, wenn auch der Name des Patienten genannt ist.
        // Hat der Patient die Nummer selbst (gemeinsamer Anschluss), ist es dasselbe Merkmal: Zweimal gezählt gälte er allein über die Nummer als sicher.
        foreach (array_unique(array_filter(array_map('trim', $nummern))) as $n) {
            $eigen = self::alleNachNummer($n, 1) !== [];
            foreach (self::auskunft($n, 50, true) as $a) if (!$eigen || (isset($treffer[$a['rid']]) && !isset($treffer[$a['rid']]['gruende']['nummer']))) $merken($a['patient'], 'auskunft');
        }
        foreach ($treffer as &$p) {
            if ($geb !== '' && $p['geburt'] === $geb) $p['gruende']['geburt'] = true;
            $g = $p['gruende'];
            $p['punkte'] = (isset($g['nummer']) ? 2 : 0) + (isset($g['email']) ? 2 : 0) + (isset($g['auskunft']) ? 2 : 0) + (isset($g['name']) ? 2 : 0) + (isset($g['geburt']) ? 3 : 0);
            $p['sicher'] = count($g) >= 2;
            $p['gruende'] = array_keys($g);
        }
        unset($p);
        $liste = array_values($treffer);
        usort($liste, fn($a, $b) => [$b['punkte'], $a['nachname'], $a['vorname']] <=> [$a['punkte'], $b['nachname'], $b['vorname']]);
        if ($liste && $liste[0]['punkte'] > 2) $liste = array_values(array_filter($liste, fn($p) => $p['punkte'] > 2));
        return array_slice($liste, 0, $max);
    }

    /**
     * Patienten mit diesem Namensteil und genau diesem Geburtsdatum. Das Datum steht in der Abfrage (patientWahl), sonst schnitte bei häufigen
     * Vornamen die Höchstzahl den Richtigen ab. Einträge ohne Patientennummer findet weiter die Namenssuche.
     */
    private static function mitGeburt(string $name, string $geb): array {
        $out = [];
        $ohne = false;
        foreach (self::patientWahl(date('d.m.Y', (int)strtotime($geb . ' 12:00')) . ' ' . $name, 50) as $w) {
            $p = $w['nummer'] !== '' ? self::nachPatientennummer($w['nummer']) : null;
            if ($p === null) $ohne = true; elseif ($p['geburt'] === $geb) $out[$p['rid']] = $p;
        }
        if ($ohne) foreach (self::suchen($name, 50, 'patient') as $p) if ($p['geburt'] === $geb) $out[$p['rid']] = $p;
        return array_values($out);
    }

    /** Kennzeichen des Stands des Verzeichnisses (Änderungszeit und Größe); '' = keins oder gerade erst geändert (dann nichts merken). */
    public static function fassung(): string {
        $k = self::basis();
        if ($k === null) return '';
        $f = $k::datei();
        clearstatcache(true, $f);
        $z = (int)@filemtime($f);
        return $z > 0 && $z < time() - 1 ? $z . ':' . (int)@filesize($f) : '';
    }

    /**
     * Zuordnung eines Anliegens (Wunsch des Nutzers 16.12.2026): eindeutig = genau ein sicherer Treffer (zwei Merkmale) oder überhaupt nur ein
     * Treffer über Nummer oder Name ⇒ gilt von selbst (nie, wenn nur eine Auskunftsperson anruft: dann ein Vorschlag); sonst bis VORSCHLAEGE Vorschläge; mehr ⇒ nur Suche von Hand.
     * @param list<array> $treffer passende(…, max: VORSCHLAEGE + 1)
     * @return array{p: ?array, vorschlaege: list<array>, zuviele: bool}
     */
    public const VORSCHLAEGE = 3;

    public static function zuordnen(array $treffer): array {
        $sicher = array_values(array_filter($treffer, fn($p) => $p['sicher']));
        if ($treffer && ((count($sicher) === 1 && $sicher[0] === $treffer[0]) || (count($treffer) === 1 && $treffer[0]['gruende'] !== ['auskunft']))) return ['p' => $treffer[0], 'vorschlaege' => [], 'zuviele' => false];
        return count($treffer) > self::VORSCHLAEGE ? ['p' => null, 'vorschlaege' => [], 'zuviele' => true] : ['p' => null, 'vorschlaege' => $treffer, 'zuviele' => false];
    }

    /** Treffer zu einem Anliegen (Rückruf- und Anrufernummer, Name, Geburtsdatum). */
    public static function zumAnliegen(array $d, int $max = self::VORSCHLAEGE + 1): array {
        if (($d['quelle'] ?? '') === 'kim') return [];       // der Absender ist ein Kollege, kein Patient; zugeordnet wird nur von Hand
        $w = static fn(string $f): string => is_scalar($d[$f] ?? null) && !in_array(trim((string)$d[$f]), ['unbekannt', Vorgaenge::OHNE_TEXT], true) ? trim((string)$d[$f]) : '';
        $mail = ($d['quelle'] ?? '') === 'email' ? $w('email') : '';
        return self::passende($mail !== '' ? [] : [$w('telefon'), $w('id')], $w('vorname'), $w('nachname'), $w('geburtsdatum'), $max, $mail);
    }

    /** Eintrag im Verzeichnis der Basis zu einem zugeordneten Patienten (Patientennummer, sonst rid); null = keiner. */
    private static function amEintrag(?array $p): ?array {
        $nummer = ltrim((string)($p['nummer'] ?? ''), '0');
        if ($p === null || !class_exists('PraxisherzPatienten')) return null;
        try { return $nummer !== '' ? \PraxisherzPatienten::finden($nummer) : ((int)($p['rid'] ?? 0) > 0 ? self::eintrag((int)$p['rid']) : null); } catch (\Throwable) { return null; }
    }

    /** Ist das die hinterlegte Nummer oder Adresse dieses Patienten? Die eine Regel der Basis (PraxisherzPatienten::seine); eine ältere Basis kennt nur, was eingetragen ist. */
    public static function seine(?array $p, string $kontakt): bool {
        $z = trim($kontakt) !== '' ? self::amEintrag($p) : null;
        if ($z === null) return false;
        if (method_exists('PraxisherzPatienten', 'seine')) return \PraxisherzPatienten::seine($z, $kontakt);
        if (str_contains($kontakt, '@')) return strcasecmp(trim((string)($z['email'] ?? '')), trim($kontakt)) === 0;
        $nr = Vorgaenge::handynummer($kontakt);
        return $nr !== '' && in_array($nr, array_map(Vorgaenge::handynummer(...), [(string)($z['handy'] ?? ''), ...array_map('strval', (array)($z['telefone'] ?? []))]), true);
    }

    /**
     * Diese Nummer oder Adresse ist beim Patienten noch nicht hinterlegt: Lässt sie sich dort bestätigen, und was steht bisher da? '' = nichts (oder dieselbe, noch nicht
     * bestätigt), sonst die bisherige Handynummer bzw. Adresse. null = geht nicht: kein Patient mit Patientennummer, Nummer eines Heims oder einer Auskunftsperson.
     */
    public static function bisher(?array $p, string $kontakt): ?string {
        $z = ltrim((string)($p['nummer'] ?? ''), '0') !== '' ? self::amEintrag($p) : null;
        if ($z === null) return null;
        try { $wartend = \PraxisherzPatienten::wartend(['nummer' => (string)$z['nummer']]); } catch (\Throwable) { $wartend = []; }      // eben gespeichert, die Basis trägt es gerade ein
        if (str_contains($kontakt, '@')) {
            if (self::fremd(null, $kontakt)) return null;
            $da = (string)($z['email'] ?? '');
            foreach ($wartend as $m) if (is_string($m['email'] ?? null) && filter_var(trim($m['email']), FILTER_VALIDATE_EMAIL)) $da = trim($m['email']);
            return strcasecmp($da, trim($kontakt)) === 0 ? '' : $da;
        }
        $nr = Vorgaenge::handynummer($kontakt);
        if ($nr === '' || self::nichtSeine($z, $nr)) return null;
        $da = Vorgaenge::handynummer((string)($z['handy'] ?? ''));
        foreach ($wartend as $m) if (is_string($m['handy'] ?? null) && ($x = Vorgaenge::handynummer($m['handy'])) !== '') $da = $x;
        foreach ($da === '' ? (array)($z['telefone'] ?? []) : [] as $t) if (($da = Vorgaenge::handynummer((string)$t)) !== '') break;
        return $da === $nr ? '' : $da;
    }

    /** Vom Team bestätigte Handynummer oder E-Mail-Adresse beim Patienten eintragen (die Basis ersetzt damit auch eine andere). Eine Einwilligung entsteht daraus nie. */
    public static function bestaetigen(array $p, string $kontakt, string $wer): void {
        $z = self::amEintrag($p);
        $geb = (string)($z['geburt'] ?? '');
        $ok = $z !== null && \PraxisherzPatienten::melden(['patient' => ['nummer' => (string)$z['nummer'], 'vorname' => (string)$z['vorname'], 'nachname' => (string)$z['nachname'], 'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : ''],
            'kontakt_bestaetigt' => true, 'wer' => mb_substr($wer, 0, 80)] + (str_contains($kontakt, '@') ? ['email' => trim($kontakt)] : ['telefon' => $kontakt, 'handy' => Vorgaenge::handynummer($kontakt)]));
        if (!$ok) throw new \InvalidArgumentException('Das Verzeichnis ist gerade nicht erreichbar. Es wurde nichts eingetragen und nichts verschickt. Bitte später noch einmal versuchen.');
    }

    /**
     * Handynummer aus einem Anliegen von selbst ins Patientenverzeichnis melden: nur, wenn dort noch keine steht und dieselbe Nummer schon als Telefonnummer dieses
     * Patienten eingetragen ist (dann ist sie nur das leere Feld). Name und Geburtsdatum kann jeder nennen; jede andere Nummer trägt erst ein Klick ein (bestaetigen). Nur für einen von Hand gewählten oder sicher zugeordneten Patienten (zwei Merkmale) mit Patientennummer; je Anliegen
     * und Nummer nur einmal (Merkliste ohne Inhalte: Kennung → Prüfsumme). true = gemeldet. Die Basis trägt ein und vermerkt die Herkunft.
     */
    public static function handyUebernehmen(array $v, ?array $p): bool {
        if ($p === null || !class_exists('PraxisherzPatienten')) return false;
        $nummer = ltrim((string)($p['nummer'] ?? ''), '0');
        $d = (array)($v['daten'] ?? []);
        $w = static fn(string $f): string => is_scalar($d[$f] ?? null) ? trim((string)$d[$f]) : '';
        $handy = Vorgaenge::handynummer($w('telefon')) ?: Vorgaenge::handynummer($w('id'));
        if ($nummer === '' || $handy === '' || self::nichtSeine($p, $handy) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', (string)($v['id'] ?? ''))) return false;
        try { $z = \PraxisherzPatienten::finden($nummer); } catch (\Throwable) { return false; }
        if ($z === null || trim((string)($z['handy'] ?? '')) !== '' || !in_array($handy, array_map(static fn($t): string => Vorgaenge::handynummer((string)$t), (array)($z['telefone'] ?? [])), true)) return false;
        $datei = Anlage::$data . '/kontakt-gemeldet.json';
        $marke = substr(hash('sha256', $nummer . '|' . $handy), 0, 16);
        return (bool)Anlage::gesperrt('kontakt', function () use ($datei, $marke, $v, $z, $nummer, $handy): bool {
            $liste = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
            if (!is_array($liste)) $liste = [];
            if (($liste[(string)$v['id']] ?? '') === $marke) return false;
            $geb = (string)($z['geburt'] ?? '');
            $ok = \PraxisherzPatienten::melden(['patient' => ['nummer' => $nummer, 'vorname' => (string)($z['vorname'] ?? ''), 'nachname' => (string)($z['nachname'] ?? ''),
                'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : ''], 'handy' => $handy, 'wer' => 'Modul Telefon (Anliegen)']);
            if (!$ok) return false;
            $liste[(string)$v['id']] = $marke;
            Anlage::atomar($datei, (string)json_encode(array_slice($liste, -300, null, true)));
            return true;
        });
    }

    /**
     * Rückrufnummer eines Anliegens (sonst die Nummer des Anrufers), die beim zugeordneten Patienten noch nicht steht – nur dann bietet das
     * Anliegen „beim Patienten speichern“ an (Wunsch des Nutzers 20.12.2026; die Nummer hat keine eigene Kachel mehr). '' = nichts anzubieten:
     * kein Patient mit Patientennummer, keine brauchbare Nummer, schon beim Patienten (Telefonnummer oder Handy) oder für dieses Anliegen gemeldet.
     */
    public static function nummerFehlt(array $v, ?array $p): string {
        $nummer = ltrim((string)($p['nummer'] ?? ''), '0');
        if ($p === null || $nummer === '' || !class_exists('PraxisherzPatienten') || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', (string)($v['id'] ?? ''))) return '';
        $d = (array)($v['daten'] ?? []);
        $roh = '';
        foreach (['telefon', 'id'] as $f) {
            $w = is_scalar($d[$f] ?? null) ? trim((string)$d[$f]) : '';
            if (preg_match('/^\+?[0-9][0-9 \/()-]{4,30}$/D', $w) && self::schluessel($w, self::einstellungen()['ortsvorwahl']) !== null) { $roh = $w; break; }
        }
        if ($roh === '' || self::nichtSeine($p, $roh)) return '';
        // Eine Handynummer zählt erst, wenn sie hinterlegt ist: Eine, die nur aus einem Fragebogen kam, lässt sich hier bestätigen
        if (Vorgaenge::handynummer($roh) !== '') return self::seine($p, $roh) || self::bisher($p, $roh) === null ? '' : $roh;
        foreach (self::alleNachNummer($roh, 50) as $x) if (ltrim((string)($x['nummer'] ?? ''), '0') === $nummer) return '';
        try { $z = \PraxisherzPatienten::finden($nummer); } catch (\Throwable) { return ''; }
        if ($z === null) return '';
        $datei = Anlage::$data . '/kontakt-gemeldet.json';
        $liste = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
        return is_array($liste) && ($liste[$v['id'] . ':t'] ?? '') === substr(hash('sha256', $nummer . '|t|' . $roh), 0, 16) ? '' : $roh;
    }

    /**
     * Die Nummer aus nummerFehlt() ans Patientenverzeichnis der Basis melden (nur auf Klick; Festnetz kommt als weitere Telefonnummer dazu). Eine vorhandene Handynummer
     * ersetzt sie nur, wenn die Person genau diese gesehen hat ($bisher). true = gemeldet.
     */
    public static function nummerMelden(array $v, ?array $p, string $wer, string $bisher = ''): bool {
        $roh = self::nummerFehlt($v, $p);
        if ($roh === '') return false;
        if (Vorgaenge::handynummer($roh) !== '') {
            $da = (string)self::bisher($p, $roh);
            if ($da !== '' && $da !== $bisher) throw new \InvalidArgumentException('Beim Patienten steht inzwischen eine andere Handynummer: ' . FertigAnsicht::nummerLesbar($da) . '. Bitte noch einmal auf „ersetzen“ klicken.');
            self::bestaetigen($p, $roh, $wer);
            return true;
        }
        $nummer = ltrim((string)$p['nummer'], '0');
        $z = \PraxisherzPatienten::finden($nummer);
        if ($z === null) return false;
        $geb = (string)($z['geburt'] ?? '');
        $m = ['patient' => ['nummer' => $nummer, 'vorname' => (string)($z['vorname'] ?? ''), 'nachname' => (string)($z['nachname'] ?? ''),
            'geburtsdatum' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $geb) ? $geb : ''], 'telefon' => $roh, 'wer' => mb_substr($wer, 0, 80)];
        $datei = Anlage::$data . '/kontakt-gemeldet.json';
        return (bool)Anlage::gesperrt('kontakt', function () use ($datei, $m, $v, $nummer, $roh): bool {
            if (!\PraxisherzPatienten::melden($m)) return false;
            $liste = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : [];
            if (!is_array($liste)) $liste = [];
            $liste[$v['id'] . ':t'] = substr(hash('sha256', $nummer . '|t|' . $roh), 0, 16);
            Anlage::atomar($datei, (string)json_encode(array_slice($liste, -300, null, true)));
            return true;
        });
    }

    /**
     * Absenderadresse eines E-Mail-Anliegens, die beim Patienten noch nicht steht: [neu, bisher] oder null = nichts anzubieten. Absender lassen sich fälschen und
     * Angehörige schreiben mit, deshalb nur bei selbst gewähltem oder sicher zugeordnetem Patienten (zwei Merkmale) mit Nummer und nicht, wenn der
     * Mailserver den Absender nicht bestätigt hat. Gespeichert wird erst nach dem Klick (mailMelden).
     */
    public static function mailFehlt(array $v, ?array $p, bool $gewaehlt): ?array {
        $d = (array)($v['daten'] ?? []);
        $nummer = ltrim((string)($p['nummer'] ?? ''), '0');
        $k = class_exists('PraxisherzPatienten') ? \PraxisherzPatienten::verzeichnis() : null;
        if ($p === null || $k === null || $nummer === '' || (!$gewaehlt && ($p['sicher'] ?? false) !== true) || ($d['quelle'] ?? '') !== 'email' || ($d['echt'] ?? '') === 'nein'
            || Vorgaenge::istSpam((string)($v['id'] ?? ''), (array)($v['stand'] ?? []))) return null;
        $neu = $k::email(is_scalar($d['email'] ?? null) ? (string)$d['email'] : '');
        if ($neu === '' || self::fremd(null, $neu)) return null;       // die Adresse eines Heims wird nie die des Patienten
        try {
            $wartend = \PraxisherzPatienten::wartend(['nummer' => $nummer]);
            $z = \PraxisherzPatienten::finden($nummer);
        } catch (\Throwable) { return null; }
        if ($z === null) return null;
        $bisher = (string)$z['email'];
        foreach ($wartend as $m) if (is_string($m['email'] ?? null) && ($x = $k::email($m['email'])) !== '') $bisher = $x;      // eben gespeichert, die Basis trägt es gerade ein
        if ($bisher === $neu) return self::seine($p, $neu) ? null : [$neu, ''];      // steht schon da, aber noch niemand hat sie bestätigt (Fragebogen)
        return [$neu, $bisher];
    }

    /**
     * Absenderadresse beim Patienten speichern (nur auf Klick). Eine vorhandene Adresse ersetzt sie nur, wenn die Person genau diese gesehen und das Ersetzen bestätigt
     * hat ($bisher). Eine Einwilligung in den Versand per E-Mail entsteht daraus nie.
     */
    public static function mailMelden(array $v, ?array $p, bool $gewaehlt, string $bisher, string $wer): void {
        $m = self::mailFehlt($v, $p, $gewaehlt) ?? throw new \InvalidArgumentException('Die Adresse steht schon beim Patienten, oder der Patient ist nicht sicher zugeordnet.');
        if ($m[1] !== '' && $m[1] !== $bisher) throw new \InvalidArgumentException('Beim Patienten steht inzwischen eine andere Adresse: ' . $m[1] . '. Bitte noch einmal auf „speichern“ klicken.');
        self::bestaetigen($p, $m[0], $wer);
    }

    public static function name(array $p): string {
        return trim($p['nachname'] . ($p['vorname'] !== '' ? ', ' . $p['vorname'] : ''), ', ') ?: 'Patient';
    }
}
