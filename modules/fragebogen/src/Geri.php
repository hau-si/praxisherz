<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Geri-Assessment auf einer Seite (vom Nutzer freigegebener Entwurf, 24.12.2026): Barthel-Index in den Spalten geht | mit Hilfe | geht nicht, Timed Up & Go mit Stürzen seit dem letzten Mal und Uhrentest nach
 * Shulman in einem Test. Fester Eintrag der Seite Scores, immer nutzbar. Punkte und Antworttexte kommen aus den mitgelieferten Scores (scores/barthel-index.json,
 * scores/uhrentest-shulman.json), gespeichert wird in der Score-Mappe (score_ergebnisse mit score_id = ID, verschlüsselt); Verlauf, Löschen und Akteneintrag laufen dort.
 * Vorgabe des Nutzers vom 24.12.2026: Alles vom letzten Mal ist vorbelegt, auch die Messungen; ein Klick bestätigt es für heute. Was nur bestätigt und was
 * heute neu gemessen ist, bleibt unterscheidbar: „neu“ = heute eingegebene Messungen (vom Browser), „von“ = Tag der letzten echten Messung (vom Server).
 * Die alte Zahl der Stürze wird nie als neue übernommen: vorbelegt ist „keine neuen Stürze seit …“.
 */
final class Geri {
    /** Kennung in score_ergebnisse (echte Scores beginnen bei 1). */
    public const ID = 0;
    public const TITEL = 'Geri-Assessment';
    /** Kennung im Barthel-Index → [Titel in der Akte, Titel auf der Seite, Antworten in der Akte, Kurzform auf der Seite], Reihenfolge der Antworten wie im Score. */
    public const ALLTAG = [
        'essen' => ['Essen', 'Essen', ['selbständig', 'braucht Hilfe', 'unselbständig'], ['selbständig', 'braucht Hilfe', 'unselbständig']],
        'umsetzen' => ['Umsetzen Bett – Stuhl', 'Bett – Stuhl', ['selbständig', 'geringe Hilfe', 'erhebliche Hilfe', 'nein'], ['selbständig', 'wenig Hilfe', 'viel Hilfe', 'nicht möglich']],
        'waschen' => ['Waschen', 'Waschen', ['selbständig', 'braucht Hilfe'], ['selbständig', 'braucht Hilfe']],
        'toilette' => ['Toilette', 'Toilette', ['selbständig', 'etwas Hilfe', 'unselbständig'], ['selbständig', 'etwas Hilfe', 'unselbständig']],
        'baden' => ['Baden, Duschen', 'Baden, Duschen', ['selbständig', 'braucht Hilfe'], ['selbständig', 'braucht Hilfe']],
        'gehen' => ['Gehen', 'Gehen', ['50 m allein', 'mit Hilfe, Wagen', 'Rollstuhl', 'nein'], ['50 m allein', 'mit Hilfe', 'Rollstuhl', 'nicht möglich']],
        'treppe' => ['Treppe', 'Treppe', ['selbständig', 'mit Hilfe', 'nein'], ['selbständig', 'mit Hilfe', 'nicht möglich']],
        'kleiden' => ['Kleiden', 'Kleiden', ['selbständig', 'braucht Hilfe', 'unselbständig'], ['selbständig', 'braucht Hilfe', 'unselbständig']],
        'stuhl' => ['Stuhl', 'Stuhl', ['kontinent', 'gelegentlich', 'inkontinent'], ['kontinent', 'gelegentlich', 'inkontinent']],
        'harn' => ['Harn', 'Harn', ['kontinent', 'gelegentlich', 'inkontinent'], ['kontinent', 'gelegentlich', 'inkontinent']],
    ];
    /** Reihenfolge und Zwischenüberschriften auf der Seite. */
    public const GRUPPEN = ['Körperpflege und Essen' => ['essen', 'waschen', 'baden', 'kleiden', 'toilette'], 'Bewegung' => ['umsetzen', 'gehen', 'treppe'], 'Blase und Darm' => ['stuhl', 'harn']];
    /** Spalten der Antworten; die Farbe folgt der Spalte, nie den Punkten (Baden mit Hilfe hat 0 Punkte und ist trotzdem „mit Hilfe“). */
    public const SPALTEN = ['geht', 'mit Hilfe', 'geht nicht'];
    public const STUERZE = ['keine', '1', '2 oder mehr'];
    /** Messungen: Kennung → [Titel, Vorschläge für den Grund, wenn sie nicht möglich ist]. */
    public const MESSUNGEN = [
        'tug' => ['Gehzeit', ['bettlägerig', 'Rollstuhl', 'Sturzgefahr', 'möchte nicht']],
        'stuerze' => ['Stürze', ['nicht bekannt', 'keine Auskunft möglich']],
        'uhr' => ['Uhrentest', ['sieht schlecht', 'kann nicht schreiben', 'versteht die Aufgabe nicht', 'möchte nicht']],
    ];
    public const GRUND_MAX = 80;
    public const TUG_MAX = 600;
    /** Haken für die Ziffer, vom letzten Mal übernommen (kein Messwert). */
    public const HAKEN = ['pflegegrad' => 'Pflegegrad vorhanden', 'syndrom' => 'Geriatrisches Syndrom dokumentiert', 'diagnose' => 'Demenz oder Parkinson-Diagnose (F00–F02, G30, G20.1, G20.2)'];
    /** Barthel-Index ab … Punkten: Wortlaut der ICD-10-GM U50 (motorische Funktionseinschränkung). */
    private const BARTHEL_STUFEN = [100 => 'keine oder geringe', 80 => 'leichte', 60 => 'mittlere', 40 => 'mittelschwere', 20 => 'schwere', 0 => 'sehr schwere'];
    /** Timed Up & Go in ganzen Sekunden, Einordnung nach der Anleitung der AGAST. */
    private const TUG_STUFEN = [30 => 'ausgeprägte Mobilitätseinschränkung', 20 => 'Mobilität eingeschränkt', 10 => 'weniger mobil, im Alltag nicht eingeschränkt', 0 => 'Mobilität nicht eingeschränkt'];
    /** Kurzformen auf der Seite am PC (am Handy und beim Überfahren steht der volle Wortlaut). */
    private const TUG_KURZ = [0 => 'nicht eingeschränkt', 10 => 'weniger mobil', 20 => 'eingeschränkt', 30 => 'stark eingeschränkt'];
    /** Farbe der Stufe wie SPALTEN (0 grün, 1 gelb, 2 rot): Gehzeit bis 19 s grün, ab 30 s rot. */
    private const TUG_FARBE = [0 => 0, 10 => 0, 20 => 1, 30 => 2];
    /** Uhrentest in drei Stufen (Wunsch des Nutzers): Anfang → [bis, Wortlaut, Kurzform]; ab 3 auffällig wie im Score. */
    private const UHR_STUFEN = [1 => [2, 'perfekt oder leichte räumliche Fehler', 'unauffällig'], 3 => [4, 'Uhrzeit falsch oder mittelgradige räumliche Desorganisation', 'auffällig'],
        5 => [6, 'schwere räumliche Desorganisation oder keine Uhr', 'stark auffällig']];
    /** Anleitung hinter dem „?“; Punkte, Grenzen und Stufen kommen dazu aus den Scores bzw. TUG_STUFEN (hilfe()). */
    private const HILFE = [
        'alltag' => ['titel' => 'Alltag (Barthel-Index)', 'satz' => 'Es zählt, was der Patient im Alltag wirklich tut, nicht, was er könnte.', 'hinweis' => 'Einordnung der Summe nach ICD-10-GM U50. Praxis prüft Grenzwerte.', 'quelle' => 'Mahoney und Barthel 1965'],
        'tug' => ['titel' => 'Gehzeit (Timed Up & Go)', 'vorbereiten' => ['Stuhl mit Armlehnen, 3 Meter davor eine Linie am Boden', 'Gewohnte Schuhe, gewohnte Gehhilfe', 'Einmal zur Probe gehen lassen'],
            'sagen' => 'Stehen Sie auf, gehen Sie in Ihrem normalen Tempo bis zur Linie, drehen Sie um, gehen Sie zurück und setzen Sie sich wieder.',
            'messen' => 'Von „Los“ bis zum Hinsetzen. Nicht stützen, aber zur Sicherheit daneben gehen.', 'hinweis' => 'Einordnung nach der Anleitung der AGAST. Praxis prüft Grenzwerte.', 'quelle' => 'Podsiadlo und Richardson 1991'],
        'uhr' => ['titel' => 'Uhrentest (Shulman)', 'sagen' => 'Das soll eine Uhr sein. Tragen Sie bitte alle Zahlen ein. Zeichnen Sie dann die Zeiger auf 10 nach 11.',
            'bild' => 'So sieht 10 nach 11 richtig aus. Nicht zeigen, nicht helfen, keine Uhr im Blickfeld.', 'quelle' => 'Shulman 1993'],
    ];
    /** Zur 03360 (EBM, Abschnitt 3.2.4), nur zum Nachlesen. */
    public const REGELN = ['Nur mit persönlichem Arzt-Patienten-Kontakt, nicht beim Besuch allein durch MFA oder NäPa.', 'Dazu gehört ein ICD-Kode, der den geriatrischen Versorgungsbedarf belegt.',
        'Nicht neben 03100, 03370 bis 03373, 30984, 37300, 37302, 37305, 37306, 37711 und 37800.', 'Nicht im selben Quartal wie 01613 und 03242.', 'Die Gehzeit muss dafür heute gemessen sein; nur bestätigt reicht nicht.', 'Gezählt werden nur die hier gespeicherten Assessments, bei denen gemessen wurde.'];

    /** @var array<string, list<array{text:string, punkte:int}>> */
    private static array $score = [];

    private static function datei(string $datei): array { return json_decode((string)file_get_contents(dirname(__DIR__) . '/scores/' . $datei . '.json'), true)['scores'][0]; }

    /** Antworten eines Feldes aus dem mitgelieferten Score (Text und Punkte). @return list<array{text:string, punkte:int}> */
    private static function optionen(string $datei, string $feld): array {
        if (!isset(self::$score[$datei . '/' . $feld])) {
            foreach (self::datei($datei)['felder'] as $f) self::$score[$datei . '/' . $f['id']] = array_map(static fn(array $o): array => ['text' => (string)$o['text'], 'punkte' => (int)$o['punkte']], $f['optionen']);
        }
        return self::$score[$datei . '/' . $feld];
    }

    /** Spalte einer Antwort: 0 = geht, 1 = mit Hilfe, 2 = geht nicht (gibt es nur bei mindestens drei Antworten). */
    public static function spalte(string $id, int $n): int {
        $letzte = count(self::ALLTAG[$id][2]) - 1;
        return $n === 0 ? 0 : ($n === $letzte && $letzte > 1 ? 2 : 1);
    }

    /** Beschreibung für die Seite (scores.js/geri.js). $drucker = „Vorlage drucken“ geht gleich auf Papier (Praxisdrucker zugeordnet), $am = Name des Druckers dieses PCs bei mehreren. */
    public static function beschreibung(bool $drucker = false, string $am = ''): array {
        $alltag = [];
        foreach (self::GRUPPEN as $gruppe => $ids) {
            foreach ($ids as $id) {
                $o = [];
                foreach (self::optionen('barthel-index', $id) as $n => $x) $o[] = ['text' => self::ALLTAG[$id][3][$n], 'genau' => $x['text'], 'punkte' => $x['punkte'], 'spalte' => self::spalte($id, $n)];
                $alltag[] = ['id' => $id, 'gruppe' => $gruppe, 'titel' => self::ALLTAG[$id][1], 'optionen' => $o];
            }
        }
        return ['titel' => self::TITEL, 'alltag' => $alltag, 'spalten' => self::SPALTEN, 'stuerze' => self::STUERZE, 'uhr' => array_map(static fn(int $ab, array $s): array => ['ab' => $ab, 'bereich' => $ab . '–' . $s[0], 'text' => $s[1], 'kurz' => $s[2], 'farbe' => intdiv($ab, 2)], array_keys(self::UHR_STUFEN), self::UHR_STUFEN),
            'tug' => array_map(static fn(int $ab): array => ['ab' => $ab, 'bereich' => self::bereich($ab), 'text' => self::TUG_STUFEN[$ab], 'kurz' => self::TUG_KURZ[$ab], 'farbe' => self::TUG_FARBE[$ab]], array_keys(self::TUG_KURZ)),
            'gruende' => array_map(static fn(array $m): array => $m[1], self::MESSUNGEN), 'haken' => self::HAKEN, 'regeln' => self::REGELN, 'hilfe' => self::hilfe(), 'drucker' => $drucker, 'drucker_am' => $am];
    }

    /** Anleitungen hinter dem „?“ samt Bewertung: Zeilen [Wert, Wortlaut]; Alltag mit der Frage und allen Antworten im vollen Wortlaut. */
    public static function hilfe(): array {
        $o = self::HILFE;
        foreach (self::GRUPPEN as $ids) foreach ($ids as $id) $o['alltag']['antworten'][] = ['titel' => self::ALLTAG[$id][1], 'optionen' => self::optionen('barthel-index', $id)];
        $bis = null;
        foreach (self::BARTHEL_STUFEN as $ab => $text) {      // Punkte gibt es nur in Fünferschritten
            $o['alltag']['summe'][] = [$bis === null ? (string)$ab : $ab . ' bis ' . ($bis - 5), $text . ' Funktionseinschränkung'];
            $bis = $ab;
        }
        foreach (array_keys(self::TUG_KURZ) as $ab) $o['tug']['bewerten'][] = [self::bereich($ab), self::TUG_STUFEN[$ab]];
        foreach (self::optionen('uhrentest-shulman', 'uhr') as $x) $o['uhr']['bewerten'][] = [(string)$x['punkte'], self::uhrText($x['punkte'])];
        $auffaellig = array_values(array_filter(self::datei('uhrentest-shulman')['ergebnisse'][0]['stufen'], static fn(array $s): bool => $s['art'] !== 'ok'))[0];
        $o['uhr']['hinweis'] = 'Ab ' . $auffaellig['ab'] . ': ' . $auffaellig['text'] . '. Praxis prüft Grenzwerte.';
        return $o;
    }

    /** Stufe der Gehzeit als Bereich: „unter 10 s“, „10 bis 19 s“, „ab 30 s“ */
    private static function bereich(int $ab): string {
        $bis = null;
        foreach (array_keys(self::TUG_STUFEN) as $s) { if ($s === $ab) break; $bis = $s; }
        return $ab === 0 ? 'unter ' . $bis . ' s' : ($bis === null ? 'ab ' . $ab . ' s' : $ab . ' bis ' . ($bis - 1) . ' s');
    }

    /** Wert einer Messung zum Vergleichen; Gehzeit und Uhrentest genau oder nur als Stufe („tug_stufe“, „uhr_stufe“ = ihr Anfang). null = offen oder nicht möglich. */
    private static function wert(string $n, array $a): int|float|string|null { return $a[$n] ?? (isset($a[$n . '_stufe']) ? 'ab ' . $a[$n . '_stufe'] : null); }

    private static function uhrText(int $n): string { return (string)preg_replace('/^\d – /u', '', self::optionen('uhrentest-shulman', 'uhr')[$n - 1]['text']); }

    /** „Vorlage drucken“: Bürodrucker der Praxis ('' = keiner zugeordnet, dann öffnet sich das PDF). */
    public static function drucker(\PraxisherzModul $k): string {
        $d = $k->druckerRollen()['buero'];
        return $d !== '' && in_array($d, array_column($k->drucker(), 'name'), true) ? $d : '';
    }

    /** Blatt für den Uhrentest (A4): Name, Geburtsdatum, heutiges Datum und ein leerer Kreis – keine Zahlen, keine Lösung, keine Bewertung. $fuer wie bei speichern(). */
    public static function vorlage(array $p, array $fuer = [], ?int $jetzt = null): string {
        if ($p['schluessel'] === '') throw new \InvalidArgumentException('Bitte zuerst den Patienten wählen (Name und Geburtsdatum).');
        self::selber($p, $fuer, 'gedruckt');
        // „Nachname, Vorname“ nur, wenn T2med beides getrennt liefert; sonst der Name wie eingetragen, statt „von der“ falsch zu trennen
        $t2 = $p['kontext'] !== '' ? Start::patient($p['kontext'], $jetzt, Start::NACHLAUF) : null;
        $name = implode(', ', array_filter([(string)($t2['nachname'] ?? ''), (string)($t2['vorname'] ?? '')], static fn(string $x): bool => $x !== ''));
        return Pdf::uhrentest(($t2['nachname'] ?? '') !== '' ? $name : $p['name'], date('d.m.Y', (int)strtotime($p['geburtsdatum'])), date('d.m.Y', $jetzt ?? time()));
    }

    /** Die Seite zeigt noch diesen Patienten? */
    private static function selber(array $p, array $fuer, string $was): void {
        if ($fuer && (($fuer['name'] ?? '') !== $p['name'] || ($fuer['geburtsdatum'] ?? '') !== $p['geburtsdatum'])) throw new \InvalidArgumentException('Der Patient hat inzwischen gewechselt. Es ist nichts ' . $was . '. Bitte die Seite neu laden.');
    }

    /** Antworten des Browsers prüfen; Unbekanntes und Ungültiges fällt weg und bleibt damit offen. */
    public static function pruefen(array $roh): array {
        $o = ['alltag' => []];
        foreach (array_keys(self::ALLTAG) as $id) {
            $w = $roh['alltag'][$id] ?? null;
            if (is_int($w) && isset(self::optionen('barthel-index', $id)[$w])) $o['alltag'][$id] = $w;
        }
        $grund = static function (string $n) use ($roh): string {
            $t = $roh[$n . '_grund'] ?? '';
            return is_string($t) ? mb_substr(trim((string)preg_replace('/[\s\p{C}]+/u', ' ', $t)), 0, self::GRUND_MAX) : '';
        };
        foreach (array_keys(self::MESSUNGEN) as $n) {
            if (($g = $grund($n)) !== '') { $o[$n . '_grund'] = $g; continue; }      // „nicht möglich“ geht vor
            $w = $roh[$n] ?? null;
            if ($n === 'tug' && (is_int($w) || is_float($w)) && $w > 0 && $w <= self::TUG_MAX) $o['tug'] = round((float)$w, 1);
            elseif ($n === 'tug' && is_int($s = $roh['tug_stufe'] ?? null) && isset(self::TUG_STUFEN[$s])) $o['tug_stufe'] = $s;      // Sekunden gehen vor
            if ($n === 'stuerze' && is_int($w) && isset(self::STUERZE[$w])) $o['stuerze'] = $w;
            if ($n === 'uhr' && is_int($w) && $w >= 1 && $w <= 6) $o['uhr'] = $w;
            elseif ($n === 'uhr' && is_int($s = $roh['uhr_stufe'] ?? null) && isset(self::UHR_STUFEN[$s])) $o['uhr_stufe'] = $s;
        }
        if ($neu = array_values(array_intersect(array_keys(self::MESSUNGEN), array_filter((array)($roh['neu'] ?? []), is_string(...))))) $o['neu'] = $neu;
        foreach (array_keys(self::HAKEN) as $n) if (($roh[$n] ?? false) === true) $o[$n] = true;
        if (in_array($roh['versicherung'] ?? '', ['gesetzlich', 'hzv', 'privat'], true)) $o['versicherung'] = $roh['versicherung'];
        return $o;
    }

    /** Punkte des Barthel-Index, null solange etwas offen ist. */
    public static function barthel(array $a): ?int {
        $n = 0;
        foreach (array_keys(self::ALLTAG) as $id) {
            if (!isset($a['alltag'][$id])) return null;
            $n += self::optionen('barthel-index', $id)[$a['alltag'][$id]]['punkte'];
        }
        return $n;
    }

    private static function stufe(array $stufen, float $wert): string {
        foreach ($stufen as $ab => $text) if ($wert >= $ab) return $text;
        return '';
    }

    /**
     * Messungen, die heute nur bestätigt sind: Kennung → Tag, an dem der Wert zuletzt wirklich erhoben wurde. Nur bei gleichem Wert wie beim letzten Mal und wenn
     * der Browser ihn nicht als heute eingegeben meldet. Stürze: „keine“ ohne neue Angabe heißt „keine neuen Stürze seit dem letzten Mal“.
     * @return array<string, int>
     */
    private static function bestaetigt(array $a, ?array $letztes): array {
        if (!$letztes) return [];
        $alt = self::pruefen($letztes['antworten']);
        $o = [];
        foreach (array_keys(self::MESSUNGEN) as $n) {
            if (in_array($n, $a['neu'] ?? [], true)) continue;
            $gleich = isset($a[$n . '_grund']) ? ($alt[$n . '_grund'] ?? null) === $a[$n . '_grund'] : ($n === 'stuerze' ? ($a[$n] ?? null) === 0 : self::wert($n, $a) !== null && self::wert($n, $a) == self::wert($n, $alt));
            if ($gleich) $o[$n] = $n === 'stuerze' ? (int)$letztes['zeit'] : (int)($letztes['antworten']['von'][$n] ?? $letztes['zeit']);
        }
        return $o;
    }

    /** Nur die Vorauswahl „normal“ vom ersten Mal: nichts angetippt und nichts gemessen. */
    private static function vorauswahl(string $n, array $a, array $von): bool { return isset($a[$n . '_stufe']) && !isset($von[$n]) && !in_array($n, $a['neu'] ?? [], true); }

    private static function zahl(float $w): string { return str_replace('.', ',', (string)round($w, 1)); }

    /** Wert einer Messung als Text: „28 s“, „keine“, „3“ oder „nicht möglich (Grund)“; '' = offen. */
    private static function wertText(string $n, array $a): string {
        if (isset($a[$n . '_grund'])) return 'nicht möglich (' . $a[$n . '_grund'] . ')';
        if (self::wert($n, $a) === null) return '';
        return match ($n) { 'tug' => isset($a['tug']) ? self::zahl((float)$a['tug']) . ' s' : self::bereich($a['tug_stufe']), 'stuerze' => self::STUERZE[$a['stuerze']], default => isset($a['uhr']) ? (string)$a['uhr'] : $a['uhr_stufe'] . ' bis ' . self::UHR_STUFEN[$a['uhr_stufe']][0] };
    }

    /** Was noch fehlt: Blöcke alltag | mobil | uhr. @return list<string> */
    public static function offen(array $a): array {
        $da = static fn(string $n): bool => self::wert($n, $a) !== null || isset($a[$n . '_grund']);
        return array_keys(array_filter(['alltag' => self::barthel($a) === null, 'mobil' => !$da('tug') || !$da('stuerze'), 'uhr' => !$da('uhr')]));
    }

    /**
     * Frühere Assessments aus dem Verlauf (Mappe::verlauf, jüngste zuerst): das von heute (wird weiter bearbeitet) und die davor.
     * @return array{heute:?array, frueher:list<array>}
     */
    public static function frueher(array $verlauf, int $jetzt): array {
        $o = ['heute' => null, 'frueher' => []];
        foreach ($verlauf as $z) {
            if ($z['score'] !== self::ID || $z['titel'] !== self::TITEL) continue;
            if (date('Y-m-d', $z['zeit']) === date('Y-m-d', $jetzt)) $o['heute'] ??= $z; else $o['frueher'][] = $z;
        }
        return $o;
    }

    /**
     * Stand für die Seite: das letzte Mal, das Assessment von heute, womit die Seite beginnt („vor“: heute, sonst alles vom letzten Mal) und die Versicherung laut
     * Verzeichnis. „von“ = Tag der letzten echten Messung, wenn der Wert seither nur bestätigt wurde.
     */
    public static function stand(array $p, array $verlauf, int $jetzt): array {
        ['heute' => $heute, 'frueher' => $frueher] = self::frueher($verlauf, $jetzt);
        $kurz = static function (?array $z): ?array {
            if (!$z) return null;
            $a = self::pruefen($z['antworten']);
            return ['id' => $z['id'], 'zeit' => $z['zeit'], 'abgelegt' => $z['abgelegt'], 'liegt' => $z['akte'] !== null && !$z['abgelegt'], 'antworten' => ['alltag' => (object)$a['alltag']] + $a, 'von' => (object)($z['antworten']['von'] ?? []), 'barthel' => self::barthel($a)];
        };
        $vor = self::pruefen(($heute ?? $frueher[0] ?? ['antworten' => []])['antworten']);
        if (!$heute && $frueher) {
            unset($vor['neu']);
            if (!isset($vor['stuerze_grund'])) $vor['stuerze'] = 0;        // keine neuen Stürze seit dem letzten Mal, nie die alte Zahl
        }
        // Erstes Mal: alles normal vorausgewählt (Wunsch des Nutzers); wer nichts antippt, hat nichts gemessen (vorauswahl())
        if (!$heute && !$frueher) $vor = ['alltag' => array_fill_keys(array_keys(self::ALLTAG), 0), 'tug_stufe' => 0, 'stuerze' => 0, 'uhr_stufe' => 1];
        return ['zuletzt' => $kurz($frueher[0] ?? null), 'heute' => $kurz($heute), 'vor' => ['alltag' => (object)$vor['alltag']] + $vor, 'versicherung' => self::versicherung($p)];
    }

    /** gesetzlich | hzv | privat laut Patientenverzeichnis, '' = unbekannt. */
    public static function versicherung(array $p): string {
        if (($p['schluessel'] ?? '') === '' || !class_exists('PraxisherzPatienten')) return '';
        try { $z = \PraxisherzPatienten::finden((string)($p['nummer'] ?? ''), '', (string)$p['name'], (string)$p['geburtsdatum']); } catch (\Throwable) { return ''; }
        return in_array($z['versicherung'] ?? '', ['gesetzlich', 'hzv', 'privat'], true) ? (string)$z['versicherung'] : '';
    }

    private static function quartal(int $zeit): int { return (int)date('Y', $zeit) * 4 + intdiv((int)date('n', $zeit) - 1, 3); }

    /**
     * Karte „Ziffer“: Hinweis, ob 03360 (EBM) möglich ist. Es wird nie etwas abgerechnet. Gezählt werden nur die hier gespeicherten Assessments.
     * @param list<int> $tage Zeiten früherer Assessments mit eigener Messung (ohne heute)
     * @return array{ziffer:string, stand:string, kurz:string, text:string} stand: ja | nein | offen | info; kurz = für die eine Zeile, text = aufgeklappt
     */
    public static function ziffer(?int $alter, string $versicherung, array $a, array $tage, int $jetzt, bool $nurBestaetigt = false, bool $vorauswahl = false): array {
        $o = static fn(string $stand, string $kurz, string $text, string $ziffer = '03360'): array => ['ziffer' => $ziffer, 'stand' => $stand, 'kurz' => $kurz, 'text' => $text];
        if ($versicherung === 'privat') return $o('info', 'Privatpatient', 'Privatpatient: keine EBM-Ziffer.', '');
        if ($versicherung === 'hzv') return $o('info', 'HZV, je nach Vertrag', 'HZV-Patient: 03240 bzw. 03360 je nach Vertrag. Alter und Häufigkeit stehen dort.', '03240 / 03360');
        if ($alter === null) return $o('offen', 'Geburtsdatum fehlt', 'Das Geburtsdatum fehlt.');
        $q = self::quartal($jetzt);
        $vorher = array_values(array_unique(array_filter(array_map(self::quartal(...), $tage), static fn(int $x): bool => $x <= $q && $x > $q - 4)));
        if (in_array($q, $vorher, true)) return $o('nein', 'schon in diesem Quartal', 'In diesem Quartal gibt es schon ein Assessment (' . date('d.m.Y', max($tage)) . '). Einmal im Quartal.');
        if (count($vorher) >= 2) return $o('nein', 'schon 2 in vier Quartalen', 'Schon zwei Assessments in den drei Quartalen davor. Höchstens zweimal in vier Quartalen.');
        if ($alter < 70 && empty($a['diagnose'])) return $o('nein', 'unter 70 ohne Diagnose', 'Unter 70 nur mit Demenz- oder Parkinson-Diagnose (F00–F02, G30, G20.1, G20.2).');
        if ($alter >= 70 && empty($a['pflegegrad']) && empty($a['syndrom']) && empty($a['diagnose'])) return $o('offen', 'Pflegegrad oder Syndrom?', 'Ab 70 nur mit Pflegegrad oder geriatrischem Syndrom. Bitte anhaken, was zutrifft.');
        if ($versicherung === '') return $o('offen', 'Wie versichert?', 'Die Versicherung ist nicht bekannt. Bitte wählen.');
        $offen = self::offen($a);
        if (in_array('alltag', $offen, true) || in_array('mobil', $offen, true)) return $o('offen', 'Test noch nicht fertig', 'Voraussetzungen erfüllt. Es fehlen noch Alltag oder Mobilität.');
        if ($vorauswahl) return $o('offen', 'Gehzeit noch nicht geprüft', 'Voraussetzungen erfüllt, aber die Gehzeit ist nur vorausgewählt. Bitte messen oder die Stufe antippen. Zur 03360 gehören der persönliche Arztkontakt und die heute durchgeführten Tests.');
        if ($nurBestaetigt) return $o('offen', 'Gehzeit nur bestätigt', 'Voraussetzungen erfüllt, aber die Gehzeit ist nur bestätigt. Zur 03360 gehören der persönliche Arztkontakt und die heute durchgeführten Tests.');
        if (isset($a['tug_grund'])) return $o('offen', 'Gehzeit nicht möglich', 'Die Gehzeit war nicht möglich. Ob die Mobilität damit beurteilt ist, entscheidet die Praxis.');
        $warum = $alter >= 70 ? 'Ab 70, ' . (!empty($a['pflegegrad']) ? 'Pflegegrad vorhanden' : (!empty($a['syndrom']) ? 'geriatrisches Syndrom dokumentiert' : 'Diagnose vorhanden')) : 'Demenz- oder Parkinson-Diagnose';
        return $o('ja', ($vorher ? '2.' : '1.') . ' Mal in vier Quartalen', $warum . '. ' . ($vorher ? 'Heute das zweite in vier Quartalen.' : 'Heute das erste in vier Quartalen.') . ' Nur mit persönlichem Arztkontakt.');
    }

    /**
     * Ergebnis, Vergleich, Ziffer und Akteneintrag zu den geprüften Antworten.
     * @return array{offen:list<string>, barthel:?int, zeilen:list<array>, ziffer:array, text:string, kurz:string, seit:string, von:array<string,int>, gleich:bool}
     */
    public static function rechnen(array $p, array $a, array $verlauf, int $jetzt): array {
        $frueher = self::frueher($verlauf, $jetzt)['frueher'];
        $alt = $frueher ? self::pruefen($frueher[0]['antworten']) : [];
        $seit = $frueher ? date('d.m.Y', $frueher[0]['zeit']) : '';
        $von = self::bestaetigt($a, $frueher[0] ?? null);
        $b = self::barthel($a);
        $bAlt = $alt ? self::barthel($alt) : null;
        $zeile = static function (string $name, string $vorher, string $heute, ?float $diff, bool $mehrIstBesser): array {
            $d = $diff === null || abs($diff) < 0.05 ? '' : ($diff > 0 ? '+' : '−') . self::zahl(abs($diff));
            return ['name' => $name, 'vorher' => $vorher, 'heute' => $heute, 'diff' => $d, 'schlechter' => $d !== '' && ($diff > 0) !== $mehrIstBesser];
        };
        $diff = static fn(string $n): ?float => isset($a[$n], $alt[$n]) ? (float)$a[$n] - (float)$alt[$n] : null;
        $zeilen = [$zeile('Alltag', $bAlt === null ? '' : (string)$bAlt, $b === null ? '' : (string)$b, $b !== null && $bAlt !== null ? (float)($b - $bAlt) : null, true),
            $zeile('Gehzeit', self::wertText('tug', $alt), self::wertText('tug', $a), $diff('tug'), false),
            ['diff' => ''] + $zeile('Stürze', self::wertText('stuerze', $alt), self::wertText('stuerze', $a), $diff('stuerze'), false),
            $zeile('Uhrentest', self::wertText('uhr', $alt), self::wertText('uhr', $a), $diff('uhr'), false)];
        $gehzeit = self::wert('tug', $a) !== null; $uhr = self::wert('uhr', $a) !== null;
        $stufen = [$b === null ? '' : self::stufe(self::BARTHEL_STUFEN, $b) . ' Funktionseinschränkung', $gehzeit ? self::stufe(self::TUG_STUFEN, floor($a['tug'] ?? $a['tug_stufe'])) : '', '',
            isset($a['uhr']) ? self::uhrText($a['uhr']) : (isset($a['uhr_stufe']) ? self::UHR_STUFEN[$a['uhr_stufe']][1] : '')];
        foreach (['', 'tug', 'stuerze', 'uhr'] as $i => $n) $zeilen[$i] += ['stufe' => $stufen[$i], 'von' => isset($von[$n]) ? date('d.m.Y', $von[$n]) : ''];
        // Gezählt für die Ziffer wird nur, wo die Gehzeit wirklich gemessen (oder heute als nicht möglich beurteilt) wurde
        $tage = array_column(array_filter($frueher, static fn(array $z): bool => !isset($z['antworten']['von']['tug']) && !self::vorauswahl('tug', $z['antworten'], [])), 'zeit');
        $o = ['offen' => self::offen($a), 'barthel' => $b, 'zeilen' => $zeilen, 'text' => '', 'kurz' => '', 'seit' => $seit, 'von' => $von, 'gleich' => false,
            'ziffer' => self::ziffer($p['alter'], self::versicherung($p) ?: ($a['versicherung'] ?? ''), $a, $tage, $jetzt, isset($von['tug']), self::vorauswahl('tug', $a, $von))];
        if ($o['offen']) return $o;
        $gleich = $o['gleich'] = $bAlt !== null && $a['alltag'] == $alt['alltag'] && count($von) === count(self::MESSUNGEN);
        $o['kurz'] = 'Barthel ' . $b . ' · ' . ($gehzeit ? self::wertText('tug', $a) : 'Gehen nicht möglich') . ' · Uhr ' . ($uhr ? self::wertText('uhr', $a) : 'nicht möglich');
        // Akteneintrag: Datum, Werte, Veränderung – und ehrlich, was heute nur bestätigt ist
        $gemessen = static fn(string $n): string => ($d = date('d.m.Y', $von[$n])) === $seit ? '' : ' (gemessen am ' . $d . ')';
        $hilfe = $anders = [];
        foreach (self::ALLTAG as $id => [$titel, , $texte]) {
            $n = $a['alltag'][$id];
            if ($n > 0) $hilfe[] = $titel . ' ' . $texte[$n];
            if (isset($alt['alltag'][$id]) && $alt['alltag'][$id] !== $n) $anders[] = $titel . ' ' . $texte[$alt['alltag'][$id]] . ' → ' . $texte[$n];
        }
        if ($gleich) {
            $t = [self::TITEL . ' vom ' . date('d.m.Y', $jetzt) . ':', 'Heute geprüft, unverändert gegenüber ' . $seit . ': Barthel ' . $b . ', Timed Up & Go ' . self::wertText('tug', $a) . ($gehzeit ? $gemessen('tug') : '')
                . ', Uhrentest ' . self::wertText('uhr', $a) . ($uhr ? $gemessen('uhr') : '')];
            $t[] = isset($a['stuerze_grund']) ? 'Stürze seit ' . $seit . ': ' . $zeilen[2]['heute'] : 'Keine neuen Stürze seit ' . $seit;
            if ($hilfe) $t[] = 'Eingeschränkt: ' . implode('; ', $hilfe);
        } else {
            $vorher = static fn(array $z): string => $z['vorher'] === '' ? '' : ' (zuletzt ' . $z['vorher'] . ($z['diff'] !== '' ? ', ' . $z['diff'] : '') . ')';
            $nur = static fn(string $n, string $wort): string => ', ' . $wort . ', bestätigt wie am ' . $seit . $gemessen($n);
            $t = [self::TITEL . ' vom ' . date('d.m.Y', $jetzt) . ($seit !== '' ? ' (zuletzt ' . $seit . ')' : '') . ':'];
            $t[] = 'Alltag (Barthel-Index): ' . $b . ' von 100' . ($bAlt !== null && !$anders ? ', heute geprüft, unverändert gegenüber ' . $seit : $vorher($zeilen[0])) . ' – ' . $stufen[0];
            if ($hilfe) $t[] = 'Eingeschränkt: ' . implode('; ', $hilfe);
            if ($anders) $t[] = 'Verändert: ' . implode('; ', $anders);
            $t[] = 'Mobilität (Timed Up & Go): ' . $zeilen[1]['heute'] . (isset($von['tug']) ? ($gehzeit ? $nur('tug', 'heute nicht neu gemessen') : ', wie am ' . $seit) : ($gehzeit ? (isset($a['tug']) ? ', heute gemessen' : (self::vorauswahl('tug', $a, $von) ? ', heute eingeschätzt' : ', heute erhoben')) : '') . $vorher($zeilen[1]))
                . ($stufen[1] !== '' ? ' – ' . $stufen[1] : '');
            $t[] = isset($von['stuerze']) && !isset($a['stuerze_grund']) ? 'Keine neuen Stürze seit ' . $seit : 'Stürze' . ($seit !== '' ? ' seit ' . $seit : ' bisher') . ': ' . $zeilen[2]['heute'] . $vorher($zeilen[2]);
            $t[] = 'Uhrentest (Shulman, 1 bis 6): ' . $zeilen[3]['heute'] . (isset($von['uhr']) ? ($uhr ? $nur('uhr', 'heute nicht neu gezeichnet') : ', wie am ' . $seit) : (self::vorauswahl('uhr', $a, $von) ? ', heute eingeschätzt' : '') . $vorher($zeilen[3])) . ($stufen[3] !== '' ? ' – ' . $stufen[3] : '');
        }
        if ($haken = array_values(array_intersect_key(self::HAKEN, $a))) $t[] = implode('; ', $haken);
        $o['text'] = implode("\n", $t);
        return $o;
    }

    /**
     * Speichert das Assessment in der Mappe, in die Akte geht es danach mit ablegen(). Noch einmal am selben Tag: ersetzt das von heute, solange es nicht in der
     * Akte steht; danach ist es eine Korrektur (neuer Eintrag). $zuletzt = Kennung des Assessments, von dem die Seite ausging, $fuer = Name und Geburtsdatum auf
     * der Seite: Passt eines nicht zu diesem Patienten, wird nichts gespeichert; ebenso, wenn die Seite von gestern ist (tag), sonst gälte Gemessenes von gestern
     * als heute gemessen. $akte = soll in die Akte: Bleibt es liegen (Browser weg, T2med nicht erreichbar), zeigt es liegen(). @return int Kennung im Verlauf
     */
    public static function speichern(\PraxisherzModul $k, array $p, array $roh, string $wer, int $zuletzt = 0, array $fuer = [], ?int $jetzt = null, bool $akte = false): int {
        $jetzt ??= time();
        if ($p['schluessel'] === '') throw new \InvalidArgumentException('Zum Speichern bitte zuerst den Patienten wählen (Name und Geburtsdatum).');
        self::selber($p, $fuer, 'gespeichert');
        if (($fuer['tag'] ?? date('Y-m-d', $jetzt)) !== date('Y-m-d', $jetzt)) throw new \InvalidArgumentException('Die Seite ist noch von gestern. Es ist nichts gespeichert. Bitte die Seite neu laden.');
        return Mappe::gesperrt($p, static function () use ($k, $p, $roh, $wer, $zuletzt, $jetzt, $akte): int {
            $a = self::pruefen($roh);
            $verlauf = Mappe::verlauf($k, $p);
            ['heute' => $heute, 'frueher' => $frueher] = self::frueher($verlauf, $jetzt);
            $basis = (int)(($heute ?? $frueher[0] ?? [])['id'] ?? 0);
            if ($basis !== $zuletzt) throw new \InvalidArgumentException($heute ? 'Heute ist schon ein Geri-Assessment gespeichert. Es ist nichts doppelt gespeichert. Bitte die Seite neu laden.' : 'Zu diesem Patienten gibt es inzwischen einen anderen Stand. Es ist nichts gespeichert. Bitte die Seite neu laden.');
            if ($heute && $heute['unklar']) throw new \InvalidArgumentException('Ob das Geri-Assessment von heute schon in der Akte steht, ist unklar. Bitte in T2med nachsehen und es zuerst unter „In T2med ablegen“ klären.');
            $r = self::rechnen($p, $a, $verlauf, $jetzt);
            if ($r['offen']) throw new \InvalidArgumentException('Es ist noch etwas offen: ' . implode(', ', array_map(static fn(string $n): string => ['alltag' => 'Alltag', 'mobil' => 'Mobilität und Sturz', 'uhr' => 'Uhrentest'][$n], $r['offen'])) . '.');
            $ohne = static fn(array $x): array => array_diff_key($x, ['neu' => 1]);
            if ($heute && $heute['abgelegt'] && $ohne(self::pruefen($heute['antworten'])) == $ohne($a)) throw new \InvalidArgumentException('Dieses Assessment steht seit heute in der Akte. Für eine Korrektur zuerst etwas ändern.');
            if ($heute && $heute['abgelegt']) $r['text'] = 'Korrektur, ' . $r['text'];
            return Mappe::eintragen($k, $p['schluessel'], self::ID, ['titel' => self::TITEL, 'version' => 1, 'antworten' => $a + ['von' => $r['von']], 'kommentar' => '', 'text' => $r['text'], 'statt' => $heute && !$heute['abgelegt'] ? $heute['id'] : 0, 'akte' => $akte ? self::wer($p) : null,
                'ergebnisse' => [['id' => 'barthel', 'titel' => 'Barthel-Index', 'text' => $r['kurz'], 'wert' => $r['barthel'], 'stufe' => $r['gleich'] ? 'geprüft, unverändert' : '', 'art' => '']]], $wer, $jetzt);
        });
    }

    /** Name, Geburtsdatum und Nummer zum Wiederfinden (steht nur verschlüsselt im Eintrag); ohne Vornamen aus T2med ist das letzte Wort der Nachname. */
    private static function wer(array $p): array {
        $t2 = $p['kontext'] !== '' ? Start::patient($p['kontext'], null, Start::NACHLAUF) : null;
        $w = explode(' ', $p['name']);
        [$nach, $vor] = ($t2['nachname'] ?? '') !== '' ? [(string)$t2['nachname'], (string)($t2['vorname'] ?? '')] : [(string)array_pop($w), implode(' ', $w)];
        return ['vorname' => $vor, 'nachname' => $nach, 'geburtsdatum' => $p['geburtsdatum'], 'nummer' => $p['nummer']];
    }

    /**
     * Gespeichert und für die Akte gedacht, dort aber nicht angekommen (Browser geschlossen, Rechner aus, T2med nicht erreichbar): erst nach der Zeit für
     * „Rückgängig“. Nur so geht nichts still verloren. @return list<array{id:int, zeit:int, unklar:bool, vorname:string, nachname:string, geburtsdatum:string, nummer:string}> jüngste zuerst
     */
    public static function liegen(\PraxisherzModul $k, ?int $jetzt = null): array {
        $bis = ($jetzt ?? time()) - $k->rueckSekunden() - 60;
        return array_values(array_map(static fn(array $z): array => ['id' => $z['id'], 'zeit' => $z['zeit'], 'unklar' => $z['unklar'] > 0] + $z['akte'], array_filter(Mappe::offene($k, self::ID), static fn(array $z): bool => $z['akte'] !== null && $z['zeit'] <= $bis)));
    }

    /** Hinweis auf der Startseite und am Menü: nur die Zahl, kein Name. */
    public static function hinweise(\PraxisherzModul $k, string $base): array {
        $n = count(self::liegen($k));
        return $n ? [['titel' => 'Geri-Assessment: ' . $n . ' noch nicht in der Akte', 'text' => 'Gespeichert, aber nicht in T2med angekommen', 'marke' => 'ablegen', 'stufe' => 'warn', 'zahl' => $n, 'link' => $base . '/scores']] : [];
    }

    /** „Rückgängig“ direkt nach dem Speichern: Der Eintrag geht weg, ein ersetzter von heute ist wieder da. Was in der Akte steht (oder stehen könnte), bleibt. */
    public static function zurueck(\PraxisherzModul $k, array $p, int $id, string $wer, ?int $jetzt = null): void {
        Mappe::gesperrt($p, static function () use ($k, $p, $id, $wer, $jetzt): void {
            $z = array_values(array_filter(Mappe::verlauf($k, $p), static fn(array $z): bool => $z['id'] === $id && $z['score'] === self::ID))[0] ?? null;
            if ($z && ($z['abgelegt'] || $z['unklar'])) throw new \InvalidArgumentException('Zu spät: Das Geri-Assessment ist schon an T2med gegangen. Bitte dort löschen.');
            if ($z) Mappe::loeschen($k, $p, $id, $wer, false, $jetzt, true);
        });
    }

    /** In die Akte nach Ablauf von „Rückgängig“. Zurückgenommen, ersetzt oder schon abgelegt: nichts zu tun (0). */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, array $p, int $id, ?int $jetzt = null): int {
        $da = static fn(): bool => (bool)array_filter(Mappe::verlauf($k, $p), static fn(array $z): bool => $z['id'] === $id && $z['score'] === self::ID && !$z['abgelegt']);
        if (!$da()) return 0;
        try { return Mappe::ablegen($k, $fhir, $p, [$id], $jetzt); } catch (\InvalidArgumentException $e) { if (!$da()) return 0; throw $e; }       // gleichzeitig aus einem zweiten Tab
    }
}
