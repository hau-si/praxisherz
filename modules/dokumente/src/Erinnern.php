<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * „Patient erinnern“: eine Kontrolle aus einem Brief für den Recall der Basis (Praxis → Recall) vormerken.
 *
 * Wunsch des Nutzers (23.12.2026): NUR nach manueller Bestätigung. vormerken() hat genau einen Aufrufer – die Aktion „erinnern“ in public/index.php, also den
 * Klick einer Person auf „Vormerken“. Die KI, Regeln, die Stapelbearbeitung, „Gesehen“ und die Hintergrunddienste dürfen das nie tun (Test
 * tests/erinnern.php sucht nach weiteren Aufrufern). Alles andere hier liest nur: vorschlag() erkennt „in 6 Monaten“ und sucht die Stelle im Brief.
 *
 * Meldung an die Basis: recall-<kennung>.json im Ordner der Verbindung „arbeitsplatz“ (docs/MODUL-SCHNITTSTELLE.md) mit Patientennummer, Geburtsdatum, Anlass
 * und Termin; nie Name, Diagnose oder Text. Verschickt wird dort erst nach einem weiteren Klick und nur mit Einwilligung. Die Auswahl der Anlässe schreibt
 * die Basis (erinnerung-anlaesse.json); fehlt sie (ältere Basis), gibt es den Knopf nicht.
 */
final class Erinnern {
    /** Nur Tests: Ordner der Verbindung. */
    public static ?string $ordner = null;
    /** Schnellwahl neben dem Datum: w = Wochen, m = Monate. */
    public const ABSTAENDE = ['w6' => '6 Wochen', 'm3' => '3 Monate', 'm6' => '6 Monate', 'm12' => '1 Jahr'];
    private const JAHRE_MAX = 10;
    private const ZAHLEN = ['ein' => 1, 'eine' => 1, 'einem' => 1, 'einer' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'zwölf' => 12, 'achtzehn' => 18];

    private static function ordner(\PraxisherzModul $k): string { return self::$ordner ?? (string)($k->verbindung('arbeitsplatz')['ordner'] ?? ''); }

    /** Anlässe des Recalls zur Auswahl; [] = kein Recall (Verbindung fehlt oder ältere Basis). @return list<array{id:int,name:string,vorlauf:int,wann:string}> */
    public static function anlaesse(\PraxisherzModul $k): array {
        $ordner = self::ordner($k);
        $j = $ordner === '' ? null : json_decode((string)@file_get_contents($ordner . '/erinnerung-anlaesse.json', false, null, 0, 32768), true);
        $o = [];
        foreach (is_array($j) && ($j['format'] ?? 0) === 1 && is_array($j['anlaesse'] ?? null) ? array_slice($j['anlaesse'], 0, 60) : [] as $a)
            if (is_int($a['id'] ?? null) && $a['id'] >= 0 && is_string($a['name'] ?? null) && ($name = Dokumente::zeile($a['name'], 60)) !== '')
                $o[] = ['id' => $a['id'], 'name' => $name, 'vorlauf' => max(0, min(52, is_int($a['vorlauf'] ?? null) ? $a['vorlauf'] : 0)), 'wann' => is_string($a['wann'] ?? null) ? Dokumente::zeile($a['wann'], 40) : ''];
        return $o;
    }

    /** Eine E-Mail mit dieser Marke kam zurück: dem Recall melden (zustellfehler-<Marke>.json, nur Marke und Zeit). Gehört sie nicht zu ihm, löscht er die Datei. false = kein Recall. */
    public static function mailZurueck(\PraxisherzModul $k, string $marke, int $zeit): bool {
        $ordner = self::ordner($k);
        if ($ordner === '' || !@is_dir($ordner) || !preg_match('/^[0-9a-f]{16}$/D', $marke)) return false;
        $tmp = $ordner . '/.' . $marke . '.' . bin2hex(random_bytes(4));
        $neu = (string)json_encode(['format' => 1, 'marke' => $marke, 'zeit' => $zeit > 0 && $zeit <= time() + 300 ? $zeit : time()]);
        if (@file_put_contents($tmp, $neu) !== strlen($neu) || !@chmod($tmp, 0660) || !@rename($tmp, "$ordner/zustellfehler-$marke.json")) { @unlink($tmp); return false; }
        return true;
    }

    // ---- Vorschlag -----------------------------------------------------------------------------------------------------------

    /**
     * Alle Zeitangaben für „wann wieder“ in einem Text: „in 6 Monaten“, „in 6 Mo.“, „alle 3–6 Mon.“ (die frühere Zahl), „in einem halben Jahr“, „jährlich“,
     * „2x jährlich“ (alle 6 Monate), „in 14 Tagen“, „am 12.06.2027“. Dauer („für 14 Tage“) und Vergangenes („vor 6 Monaten“) zählen nicht.
     * @return list<array{abstand:string,wo:int,lang:int}> abstand = t|w|m + Zahl oder ein Datum; wo, lang in Bytes
     */
    public static function finden(string $text): array {
        $zahl = '\d{1,2}|' . implode('|', array_reverse(array_keys(self::ZAHLEN)));
        $ohne = '(?<![\p{L}\d])';
        $o = [];
        $dazu = static function (string $muster, callable $was) use ($text, &$o): void {
            preg_match_all($muster, $text, $alle, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($alle as $m) {
                $wo = (int)$m[0][1]; $lang = strlen($m[0][0]);
                foreach ($o as $x) if ($wo < $x['wo'] + $x['lang'] && $x['wo'] < $wo + $lang) continue 2;          // gehört schon zu einer anderen: „2x jährlich“ ist nicht „jährlich“
                if (($a = $was(array_map(static fn($x) => (string)$x[0], $m))) !== '') $o[$wo] = ['abstand' => $a, 'wo' => $wo, 'lang' => $lang];
            }
        };
        $n = static fn(string $z): int => self::ZAHLEN[mb_strtolower($z)] ?? (int)$z;
        $etwa = '(?:(?:ca|etwa|circa|rund|ungefähr|spätestens|frühestens)\.?\s*)?';
        $oft = [1 => 'm12', 2 => 'm6', 3 => 'm4', 4 => 'm3', 6 => 'm2', 12 => 'm1'];
        $dazu('/' . $ohne . '(\d{1,2}|ein|zwei|drei|vier)\s*(?:x|×|mal)\s*(?:jährl(?:ich\p{L}*|\.)|(?:im|pro|\/)\s*Jahr(?![\p{L}]))/iu', static fn($m) => $oft[$n($m[1])] ?? '');
        $dazu('/' . $ohne . '(?:in|nach)\s+' . $etwa . '(?:1[,.]5|1\s*½|1\s+1\/2|anderthalb|eineinhalb)\s+Jahren?(?![\p{L}])/iu', static fn($m) => 'm18');
        $dazu('/' . $ohne . '(?:(?:in|nach|binnen)\s+' . $etwa . '(?:einem\s+halben|½|1\/2|einem\s+1\/2)\s+Jahr|halbjährig\p{L}*|halbjährl(?:ich\p{L}*|\.)|alle\s+halbe\s+Jahre?)(?![\p{L}])/iu', static fn($m) => 'm6');
        $dazu('/' . $ohne . '(?:in|nach|alle|innerhalb\s+von|innerhalb|binnen)\s+(?:de[nr]\s+nächsten\s+)?' . $etwa . '(' . $zahl . ')(?:\s*(?:-|–|bis|oder)\s*(?:' . $zahl . '))?\s*(Tag|Woche|Wo|Wch|Monat|Mon|Mo|Mt|Jahr|J)(?:en|es|n|e|s)?(?![\p{L}])/iu',
            static function (array $m) use ($n): string {
                $z = $n($m[1]);
                $e = mb_strtolower($m[2]);
                if ($z < 1) return '';
                return match (true) { $e === 'tag' => "t$z", $e[0] === 'w' => "w$z", $e[0] === 'm' => "m$z", default => $z > self::JAHRE_MAX ? '' : 'm' . (12 * $z) };
            });
        // „6-monatlich“, „6-monatige Kontrollen“; eine „6-monatige Therapie“ ist eine Dauer
        $dazu('/' . $ohne . '(' . $zahl . ')\s*-?\s*(monat|wöch(?:ent)?)(?:lich\p{L}*|ig\p{L}*(?=\s+\p{L}*kontroll))/iu', static fn($m) => $n($m[1]) < 1 ? '' : (mb_strtolower($m[2])[0] === 'm' ? 'm' : 'w') . $n($m[1]));
        $dazu('/' . $ohne . '(?:viertel|halb|zwei)?jährl(?:ich\p{L}*|\.)|' . $ohne . 'quartals(?:weise|mäßig\p{L}*)|' . $ohne . '(?:jedes|nächstes|kommendes|im\s+nächsten|im\s+kommenden)\s+Jahr(?![\p{L}])/iu', static function (array $m): string {
            $w = mb_strtolower($m[0]);
            return match (true) { str_starts_with($w, 'viertel'), str_starts_with($w, 'quartal') => 'm3', str_starts_with($w, 'halb') => 'm6', str_starts_with($w, 'zwei') => 'm24', default => 'm12' };
        });
        $dazu('/' . $ohne . '(?:am|zum|ab|bis)\s+(?:\p{L}{2,10}\.?,?\s+)?(?:den\s+)?(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4}|\d{2})(?!\d)/iu', static function (array $m): string {
            $j = (int)$m[3] + (strlen($m[3]) === 2 ? 2000 : 0);
            return checkdate((int)$m[2], (int)$m[1], $j) ? sprintf('%04d-%02d-%02d', $j, $m[2], $m[1]) : '';
        });
        ksort($o);
        return array_values($o);
    }

    private const KONTROLLE = '/kontroll|wiedervorstell|nachsorg|verlaufs|wiederhol|auffrisch/iu';

    /** Die Zeitangabe, die zur Kontrolle gehört: „Fäden ex in 2 Wochen, Kontrolle in 6 Monaten“ meint 6 Monate; sonst die erste. */
    private static function wann(string $text): ?array {
        foreach (preg_split('/(?:[,;]\s|\s(?:dann|danach|anschließend)\s)/iu', $text, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [] as [$teil, $ab])
            if (preg_match(self::KONTROLLE, $teil) && ($f = self::finden($teil))) return ['wo' => $f[0]['wo'] + $ab] + $f[0];
        return self::finden($text)[0] ?? null;
    }

    /** „6 Monate“, „14 Tage“, „1 Jahr“ bzw. „12.06.2027“. */
    public static function text(string $a): string {
        if (preg_match('/^\d{4}-/', $a)) return Dokumente::datumText($a);
        $n = (int)substr($a, 1);
        [$n, $eins, $viele] = match (true) { $a[0] === 't' => [$n, 'Tag', 'Tage'], $a[0] === 'w' => [$n, 'Woche', 'Wochen'], $n % 12 === 0 => [intdiv($n, 12), 'Jahr', 'Jahre'], default => [$n, 'Monat', 'Monate'] };
        return $n . ' ' . ($n === 1 ? $eins : $viele);
    }

    /** Tag nach dem Abstand; Monatsende bleibt Monatsende (31.08. + 6 Monate = 28.02.). */
    public static function plus(string $ab, string $a): string {
        if (preg_match('/^\d{4}-/', $a)) return $a;
        $n = (int)substr($a, 1);
        $t = new \DateTimeImmutable($ab);
        if ($a[0] !== 'm') return $t->modify('+' . ($a[0] === 'w' ? 7 * $n : $n) . ' days')->format('Y-m-d');
        $erster = $t->modify('first day of this month')->modify("+$n months");
        return $erster->format('Y-m-') . sprintf('%02d', min((int)$t->format('d'), (int)$erster->format('t')));
    }

    /** Von wann an gerechnet wird: Datum des Briefs, ohne (oder mit einem in der Zukunft) heute. */
    public static function ab(array $d, string $heute): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)$d['datum']) && $d['datum'] <= $heute ? (string)$d['datum'] : $heute; }

    /**
     * Vorschlag zu einem Punkt aus „Zu tun“ ('' = ohne Punkt: die erste Kontrolle im Text des Briefs); null = keine Zeitangabe. Nur zum Vorbelegen, gespeichert wird
     * nichts. stelle = wörtlich aus dem Brief ('' = so steht es dort nicht: die Person muss nachsehen); vorbei = der errechnete Tag liegt schon zurück.
     * @return array{abstand:string,text:string,termin:string,vorbei:string,stelle:string}|null
     */
    public static function vorschlag(array $d, string $punkt = '', ?string $heute = null): ?array {
        $heute ??= date('Y-m-d');
        $nein = '/(?<![\p{L}])(?:kein\p{L}*|nicht)(?![\p{L}])/iu';
        $saetze = self::saetze((string)$d['text']);
        if ($punkt === '') {
            foreach ($saetze as $s) if (preg_match(self::KONTROLLE, $s) && !preg_match($nein, $s) && ($f = self::wann($s))) return self::fertig($d, $f['abstand'], self::kuerzen($s, $f), $heute);
            return null;
        }
        if (preg_match($nein, $punkt) || !($f = self::wann($punkt))) return null;
        $a = $f['abstand'];
        // Die Stelle im Brief: ein Satz mit derselben Zeitangabe, am liebsten mit denselben Wörtern
        $worte = static fn(string $t): array => array_unique(array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($t)) ?: [], static fn($w) => mb_strlen($w) > 4 && !preg_match('/^(monat|woche|jahr|tagen)/u', $w)));
        $soll = $worte($punkt);
        $best = -1; $stelle = '';
        foreach ($saetze as $s) foreach (self::finden($s) as $x) {
            if ($x['abstand'] !== $a) continue;
            $n = 0;
            foreach ($worte($s) as $w) foreach ($soll as $p) if (str_contains($w, $p) || str_contains($p, $w)) { $n++; break; }
            if ($n > $best) { $best = $n; $stelle = self::kuerzen($s, $x); }
        }
        return self::fertig($d, $a, $stelle, $heute);
    }

    private static function fertig(array $d, string $a, string $stelle, string $heute): ?array {
        $t = self::plus(self::ab($d, $heute), $a);
        if ($t > self::plus($heute, 'm' . 12 * self::JAHRE_MAX)) return null;
        if ($t <= $heute && preg_match('/^\d{4}-/', $a)) return null;          // ein Datum, das schon vorbei ist, ist kein Vorschlag
        return ['abstand' => $a, 'text' => self::text($a), 'termin' => max($t, $heute), 'vorbei' => $t < $heute ? $t : '', 'stelle' => $stelle];
    }

    /** Sätze des Briefs; Zeilenumbrüche und Trennungen aus der Texterkennung sind weg, Abkürzungen („Mo.“, „ca.“) trennen nicht. @return list<string> */
    public static function saetze(string $text): array {
        $text = (string)preg_replace('/(\p{Ll})-\s*\n\s*(\p{Ll})/u', '$1$2', mb_substr($text, 0, 60000));
        $text = trim((string)preg_replace(['/\n\s*\n/', '/[ \t]*\n[ \t]*/', '/[ \t]+/'], ["\x01", ' ', ' '], str_replace("\r", '', $text)));
        return array_values(array_filter(array_map('trim', preg_split('/\x01|(?<=[.!?])(?<!\bca\.|\bMo\.|\bMon\.|\bWo\.|\bDr\.|\bz\.|\bB\.|\bNr\.|\d\.)\s+(?=[\p{Lu}\d„•-])|\s+(?=[•▪])/u', $text) ?: []), static fn($s) => $s !== ''));
    }

    /** Höchstens rund 220 Zeichen um die Zeitangabe herum. */
    public static function kuerzen(string $s, array $f): string {
        if (mb_strlen($s) <= 220) return $s;
        $davor = mb_substr(substr($s, 0, $f['wo']), -130); $danach = mb_substr(substr($s, $f['wo'] + $f['lang']), 0, 70);
        return (strlen($davor) < $f['wo'] ? '… ' : '') . trim($davor . substr($s, $f['wo'], $f['lang']) . $danach) . (strlen($s) > $f['wo'] + $f['lang'] + strlen($danach) ? ' …' : '');
    }

    // ---- Patient -------------------------------------------------------------------------------------------------------------

    /** Der Patient im Verzeichnis der Basis; null = nicht sicher derselbe (dann wird nichts vorgemerkt). */
    public static function patient(array $d): ?array {
        if (!Faxen::patientSicher($d) || $d['p_geb'] === '') return null;
        $v = \PraxisherzPatienten::verzeichnis();
        try { $e = $v ? $v::nachPatientennummer((string)$d['p_nummer']) : null; } catch (\PDOException) { return null; }
        return $e && (string)$e['geburt'] === (string)$d['p_geb'] ? $e : null;
    }

    /** Als Vertretungspatient markiert (Verzeichnis der Basis)? Dann erinnert ihn seine eigene Praxis. $e = Eintrag aus patient(); bei einer älteren Basis fehlt das Feld. */
    public static function vertretung(?array $e): bool { return (int)($e['vertretung'] ?? 0) === 1; }
    public const NUR_VERTRETUNG = 'Der Patient ist nur zur Vertretung hier und bekommt keinen Recall.';

    // ---- Vormerken (nur auf Klick) und Zurücknehmen -----------------------------------------------------------------------------

    /** @return list<array> Vorgemerkte dieses Dokuments, zuerst die neueste; „fremd“ = der Patient wurde danach geändert */
    public static function liste(array $d): array {
        $s = Speicher::pdo()->prepare('SELECT * FROM erinnerungen WHERE dokument = ? AND weg = 0 ORDER BY zeit DESC, kennung');
        $s->execute([(int)$d['id']]);
        return array_map(static fn(array $e): array => $e + ['fremd' => $e['patient'] !== self::marke($d)], $s->fetchAll());
    }

    /** Nummer und Geburtsdatum als Prüfwert: Ein geänderter Nachname oder eine nachgetragene T2med-Kennung macht keinen anderen Patienten. */
    private static function marke(array $d): string { return hash('sha256', 'erinnern|' . ltrim((string)$d['p_nummer'], '0') . '|' . $d['p_geb']); }

    /**
     * Eine Kontrolle vormerken. Nur für die Aktion „erinnern“ nach dem Klick auf „Vormerken“ (siehe oben). $gesehen = Marke des Patienten, den die Seite gezeigt hat.
     * Ob der Recall die Meldung schon übernommen hat, weiß das Modul nicht; lässt sie sich nicht schreiben, ist auch hier nichts vorgemerkt.
     */
    public static function vormerken(\PraxisherzModul $k, int $id, int $anlass, string $termin, string $punkt, string $gesehen, string $wer, ?int $jetzt = null): string {
        $jetzt ??= time();
        $d = Dokumente::eins($id);
        if (!$d || in_array($d['status'], ['neu', 'papierkorb'], true)) throw new \InvalidArgumentException('Zu diesem Dokument lässt sich gerade nichts vormerken.');
        if ($gesehen !== Akte::patientMarke($d)) throw new \InvalidArgumentException('Der Patient wurde inzwischen geändert. Bitte noch einmal prüfen.');
        if (!$e = self::patient($d)) throw new \InvalidArgumentException('Der Patient ist nicht sicher zugeordnet. Bitte zuerst den Patienten prüfen.');
        if (self::vertretung($e)) throw new \InvalidArgumentException(self::NUR_VERTRETUNG);
        $wahl = array_column(self::anlaesse($k), null, 'id')[$anlass] ?? null;
        if (!$wahl) throw new \InvalidArgumentException('Bitte einen Anlass wählen.');
        $heute = date('Y-m-d', $jetzt);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $termin, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new \InvalidArgumentException('Bitte einen Tag wählen.');
        if ($termin < $heute) throw new \InvalidArgumentException('Der Tag liegt schon zurück.');
        if ($termin > self::plus($heute, 'm' . 12 * self::JAHRE_MAX)) throw new \InvalidArgumentException('Höchstens ' . self::JAHRE_MAX . ' Jahre voraus.');
        $kennung = bin2hex(random_bytes(8));
        // Mit Schreibsperre: ein doppelter Klick oder zwei PCs merken nichts zweimal vor; ohne Meldung an die Basis bleibt auch hier nichts stehen
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            foreach (self::liste($d) as $e) if (!$e['fremd'] && $e['termin'] === $termin && $e['anlass'] === $wahl['name']) throw new \InvalidArgumentException('Das ist schon vorgemerkt.');
            $pdo->prepare('INSERT INTO erinnerungen (kennung, dokument, anlass, termin, patient, punkt, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$kennung, $id, $wahl['name'], $termin, self::marke($d), Dokumente::zeile($punkt, 140), mb_substr($wer, 0, 80), $jetzt]);
            Dokumente::vermerken($id, $wer, 'Erinnerung vorgemerkt: ' . $wahl['name'] . ' am ' . Dokumente::datumText($termin));
            if (!self::schreiben($k, $kennung, ['nummer' => ltrim((string)$d['p_nummer'], '0'), 'geburt' => (string)$d['p_geb'], 'anlass' => $anlass, 'termin' => $termin, 'zeit' => $jetzt]))
                throw new \InvalidArgumentException('Nicht vorgemerkt: Der Recall ist gerade nicht erreichbar. Bitte noch einmal versuchen.');
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        return $kennung;
    }

    /** Zurücknehmen: Die Basis streicht genau diese Kontrolle. */
    public static function zuruecknehmen(\PraxisherzModul $k, int $id, string $kennung, string $wer): void {
        $s = Speicher::pdo()->prepare('SELECT * FROM erinnerungen WHERE kennung = ? AND dokument = ? AND weg = 0');
        $s->execute([$kennung, $id]);
        $e = $s->fetch();
        if (!$e) throw new \InvalidArgumentException('Diese Erinnerung ist schon zurückgenommen.');
        if (!self::schreiben($k, $kennung, ['geloescht' => true])) throw new \InvalidArgumentException('Der Recall ist gerade nicht erreichbar. Bitte noch einmal versuchen.');
        Speicher::pdo()->prepare('UPDATE erinnerungen SET weg = 1 WHERE kennung = ?')->execute([$kennung]);
        Dokumente::vermerken($id, $wer, 'Erinnerung zurückgenommen: ' . $e['anlass'] . ' am ' . Dokumente::datumText((string)$e['termin']));
    }

    /** Meldung an die Basis, erst als Punktdatei, dann in einem Schritt an ihren Platz (Gruppe ph-core liest und löscht sie). */
    private static function schreiben(\PraxisherzModul $k, string $kennung, array $m): bool {
        $ordner = self::ordner($k);
        if ($ordner === '' || !@is_dir($ordner)) return false;
        $tmp = $ordner . '/.recall-' . $kennung . '.neu';
        if (@file_put_contents($tmp, (string)json_encode(['format' => 1, 'kennung' => $kennung] + $m)) === false || !@chmod($tmp, 0660) || !@rename($tmp, $ordner . '/recall-' . $kennung . '.json')) { @unlink($tmp); return false; }
        return true;
    }
}
