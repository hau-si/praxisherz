<?php
declare(strict_types=1);
namespace PraxisherzFragebogen;

/**
 * Dokumente, die der Patient mit dem Fragebogen hochlädt (Baustein „dokumente“: Impfpass, Entlassungsbericht …). Die Dateien liegen Ende-zu-Ende verschlüsselt im Briefkasten;
 * Schlüssel, Art und Bezeichnung stehen nur in der Antwort. Hier wird daraus je Dokument eine Zeile (Tabelle anlagen), der Dienst holt die Dateien, prüft sie und macht
 * genau eine PDF daraus (Dokumentbau). In die Akte kommt sie getrennt vom Fragebogen und nur, nachdem jemand sie angesehen und auf „Geprüft“ geklickt hat.
 *
 * Stand: wartet (Dateien noch nicht da) → neu (zu prüfen) | fehlt (ging nicht, Grund in „grund“) → abgelegt | verworfen. „weg“ = Einladung gelöscht oder ohne
 * Dokumente, die Zeile sagt nur noch dem Briefkasten, dass er löschen darf. Auf der Platte liegt alles nur verschlüsselt.
 *
 * Virenprüfung (Virenscan) vor dem Umwandeln, Spalte „viren“: sauber | ungeprueft (Prüfdienst antwortete nicht) | '' (kein Virenschutz eingerichtet); solange es
 * deshalb wartet „seit:<Zeit>“.
 */
final class Anlagen {
    /** Grenzen wie DOK in formular.js und Briefkasten::DATEI_… (Test). */
    public const DOK = 10;
    public const SEITEN = 20;
    public const DATEIEN = 60;
    public const DATEI_MAX = 10 * 1024 * 1024;
    public const TEIL = 786432;
    public const STUFE = 65536;
    public const SONST = 'Anderes Dokument';
    public const NAME_MAX = 60;
    private const MAGIE = 'praxisherz-dokument-v1|';
    private const VERSUCHE = 4;
    public const GRUENDE = ['fehlt' => 'Die Datei lag nicht mehr im Briefkasten. Bitte den Patienten bitten, das Dokument zum Termin mitzubringen.',
        'kennwort' => 'Die PDF ist mit einem Kennwort geschützt und lässt sich nicht öffnen. Bitte den Patienten bitten, das Dokument zum Termin mitzubringen.',
        'virus' => 'In der Datei steckt ein bekanntes Schadprogramm. Praxisherz hat sie gelöscht und nichts übernommen. Bitte den Patienten bitten, das Dokument zum Termin mitzubringen.',
        'gross' => 'Die PDF ist zu groß für T2med (höchstens 10 MB). Bitte den Patienten bitten, das Dokument zum Termin mitzubringen.',
        'unlesbar' => 'Die Datei ließ sich nicht lesen. Bitte den Patienten bitten, das Dokument zum Termin mitzubringen.'];

    // ---- Antwort ----------------------------------------------------------------------------------------------------------------

    public static function teile(int $bytes): int { return (int)ceil(max(1, (int)ceil($bytes / self::STUFE)) * self::STUFE / self::TEIL); }

    /**
     * Antwort des Bausteins prüfen. Nie null: Ein Dokument mit unsinnigen Angaben wird nur als unlesbar gezählt und hält den Bogen nicht auf.
     * @return array{k?:string, dok?:list<array>, unlesbar?:int} [] = nichts angegeben
     */
    public static function antwort(array $b, array $w): array {
        $schluessel = is_string($w['k'] ?? null) && strlen((string)base64_decode($w['k'], true)) === 32 ? $w['k'] : '';
        $aus = [];
        $un = 0;
        $da = [];
        foreach (is_array($w['dok'] ?? null) ? array_values($w['dok']) : [] as $i => $d) {
            if ($i >= 100) break;
            $s = is_array($d) ? self::seitenPruefen($d['seiten'] ?? null, $da) : null;
            if ($s === null || $schluessel === '' || count($aus) >= self::DOK || count($da) + count($s) > self::DATEIEN) { $un++; continue; }
            foreach ($s as $x) $da[$x['d']] = true;
            $n = is_int($d['n'] ?? null) && isset($b['namen'][$d['n']]) ? $d['n'] : -1;
            $aus[] = ['n' => $n, 'seiten' => $s];
        }
        return ($aus ? ['k' => $schluessel, 'dok' => $aus] : []) + ($un ? ['unlesbar' => $un] : []);
    }

    /** @return list<array{d:string,a:string,g:int,t:int,r:int}>|null */
    private static function seitenPruefen(mixed $seiten, array $da): ?array {
        if (!is_array($seiten) || !$seiten || count($seiten) > self::SEITEN) return null;
        $o = [];
        foreach ($seiten as $s) {
            if (!is_array($s) || !is_string($s['d'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{22}$/D', $s['d']) || isset($da[$s['d']]) || isset($o[$s['d']]) || !in_array($s['a'] ?? null, ['jpg', 'heic', 'pdf'], true)
                || !is_int($s['g'] ?? null) || $s['g'] < 1 || $s['g'] > self::DATEI_MAX || ($s['t'] ?? null) !== self::teile($s['g']) || ($s['a'] === 'pdf' && count($seiten) > 1)) return null;
            $o[$s['d']] = ['d' => $s['d'], 'a' => $s['a'], 'g' => $s['g'], 't' => $s['t'], 'r' => in_array($s['r'] ?? 0, [1, 2, 3], true) ? $s['r'] : 0];
        }
        return array_values($o);
    }

    public static function name(array $b, int $n): string { return (string)($b['namen'][$n] ?? self::SONST); }

    /** „Impfpass (3 Seiten), Entlassungsbericht (PDF)“ für Ansicht, PDF und Akte; vor und nach loesen(). */
    public static function text(array $b, array $w): string {
        $o = [];
        foreach ($w['dok'] ?? [] as $d) {
            $pdf = is_array($d['seiten']) ? $d['seiten'][0]['a'] === 'pdf' : !empty($d['pdf']);
            $n = is_array($d['seiten']) ? count($d['seiten']) : (int)$d['seiten'];
            $o[] = (string)($d['name'] ?? self::name($b, (int)$d['n'])) . ' (' . ($pdf ? 'PDF' : ($n === 1 ? '1 Seite' : $n . ' Seiten')) . ')';
        }
        if (($un = (int)($w['unlesbar'] ?? 0)) > 0) $o[] = $un === 1 ? 'ein Dokument nicht lesbar' : $un . ' Dokumente nicht lesbar';
        return $o ? implode(', ', $o) : '–';
    }

    public static function hat(array $bogen): bool { return in_array('dokumente', array_column($bogen['bausteine'] ?? [], 'typ'), true); }

    /** Schlüssel und Dateiliste aus der Antwort nehmen; gespeichert bleiben dort nur Bezeichnung und Umfang. @return array{0:array, 1:list<array>} Inhalt und die Dokumente für anlegen() */
    public static function loesen(array $bogen, array $inhalt): array {
        $liste = [];
        foreach ($bogen['bausteine'] ?? [] as $b) {
            $w = $inhalt['antworten'][$b['id']] ?? null;
            if ($b['typ'] !== 'dokumente' || !is_array($w) || !isset($w['k'])) continue;
            foreach ($w['dok'] as $i => $d) {
                $name = self::name($b, (int)$d['n']);
                $liste[] = ['name' => $name, 'k' => $w['k'], 'seiten' => $d['seiten']];
                $w['dok'][$i] = ['name' => $name, 'seiten' => count($d['seiten']), 'pdf' => $d['seiten'][0]['a'] === 'pdf'];
            }
            unset($w['k']);
            $inhalt['antworten'][$b['id']] = $w;
        }
        return [$inhalt, $liste];
    }

    /** Zeilen anlegen, bevor die Antwort gespeichert wird; kommt dieselbe Antwort noch einmal, ändert sich nichts. $quelle = Kennung der Einladung im Briefkasten. */
    public static function anlegen(\PraxisherzModul $k, string $einladung, string $quelle, array $liste, int $zeit): void {
        foreach ($liste as $d) {
            Speicher::pdo()->prepare("INSERT OR IGNORE INTO anlagen (id, einladung, quelle, stand, pdf, seiten, daten, erstellt) VALUES (?, ?, ?, 'wartet', ?, ?, ?, ?)")
                ->execute([self::kennung($quelle, $d['seiten'][0]['d']), $einladung, $quelle, $d['seiten'][0]['a'] === 'pdf' ? 1 : 0, count($d['seiten']), self::zu($k, $d), $zeit]);
        }
    }

    private static function kennung(string $quelle, string $datei): string { return rtrim(strtr(base64_encode(substr(hash('sha256', $quelle . '|' . $datei, true), 0, 16)), '+/', '-_'), '='); }

    /** Diese Einladung braucht nichts (mehr) aus dem Briefkasten: verworfene Antwort oder keine Dokumente. Angefangene Uploads dürfen dort weg. */
    public static function erledigt(array $e, int $zeit): void {
        if (!self::hat($e['bogen'] ?? [])) return;
        Speicher::pdo()->prepare("INSERT OR IGNORE INTO anlagen (id, einladung, quelle, stand, erstellt) VALUES (?, '', ?, 'weg', ?)")->execute([self::kennung((string)$e['id'], ''), $e['id'], $zeit]);
    }

    private static function zu(\PraxisherzModul $k, array $d): string { return $k->verschluesseln((string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'antworten'); }

    // ---- Briefkasten ------------------------------------------------------------------------------------------------------------

    /** Einladungen, deren Dateien der Briefkasten löschen darf. @return list<string> */
    public static function quittung(): array {
        return Speicher::pdo()->query("SELECT quelle FROM anlagen GROUP BY quelle HAVING SUM(quittiert = 0) > 0 AND SUM(stand = 'wartet') = 0 LIMIT 300")->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @param list<string> $quellen */
    public static function quittiert(array $quellen): void {
        if (!$quellen) return;
        $s = Speicher::pdo()->prepare('UPDATE anlagen SET quittiert = 1 WHERE quelle = ?');
        foreach ($quellen as $q) $s->execute([$q]);
        Speicher::pdo()->exec("DELETE FROM anlagen WHERE stand = 'weg' AND quittiert = 1");
    }

    public static function wartend(): int { return (int)Speicher::pdo()->query("SELECT COUNT(*) FROM anlagen WHERE stand = 'wartet'")->fetchColumn(); }

    private static function ordner(): string {
        $d = Speicher::$data . '/anlagen';
        if (!is_dir($d) && !@mkdir($d, 0700) && !is_dir($d)) throw new \RuntimeException('Ordner für Dokumente nicht anlegbar.');
        return $d;
    }
    private static function pfad(string $id): string { return self::ordner() . '/' . $id . '.pdf.enc'; }
    private static function teilPfad(string $id, int $seite, int $teil): string { return self::ordner() . '/' . $id . '.' . $seite . '.' . $teil . '.teil'; }

    private static function schreiben(string $pfad, string $inhalt): void {
        $tmp = $pfad . '.neu';
        if (@file_put_contents($tmp, $inhalt) !== strlen($inhalt) || !@chmod($tmp, 0600) || !@rename($tmp, $pfad)) {
            @unlink($tmp);
            throw new \RuntimeException('Kein Platz für Dokumente.');
        }
    }

    /**
     * Dienst: Dateien holen und je Dokument eine PDF daraus machen, höchstens $sekunden lang. Geholte Teile bleiben (wie im Briefkasten verschlüsselt) liegen, bis alle da
     * sind; nach einem Abbruch geht es dort weiter. $holen für Tests, sonst Postfach::datei. Nur Zahlen ins Protokoll. @return array{neu:int, fehlt:int, offen:int, hinweis:string}
     */
    public static function abholen(\PraxisherzModul $k, int $sekunden = 60, ?\Closure $holen = null): array {
        $o = ['neu' => 0, 'fehlt' => 0, 'offen' => 0, 'hinweis' => ''];
        if (self::wartend() === 0) return $o;
        $sperre = fopen(self::ordner() . '/.holen', 'c');
        if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) return $o;
        $holen ??= static fn(string $e, string $d, int $t): array => Postfach::datei($k, $e, $d, $t);
        $ende = time() + $sekunden;
        foreach (Speicher::pdo()->query("SELECT * FROM anlagen WHERE stand = 'wartet' ORDER BY versuche, erstellt, rowid LIMIT 100")->fetchAll() as $a) {
            if (time() >= $ende) break;
            try {
                $d = json_decode($k->entschluesseln((string)$a['daten'], 'antworten'), true);
                if (($was = Dokumentbau::fehlt($d['seiten'][0]['a'])) === '' && in_array('heic', array_column($d['seiten'], 'a'), true)) $was = Dokumentbau::fehlt('heic');
                if ($was !== '') { $o['hinweis'] = 'Paket ' . $was . ' fehlt'; continue; }
                $stand = self::teileHolen($a, $d, $holen, $ende);
                if ($stand === 'nicht erreichbar') { $o['hinweis'] = $stand; break; }
                if ($stand === 'spaeter') continue;
                if ($stand === '') {
                    $stand = self::viren($a, $d);
                    if ($stand === 'spaeter') { $o['hinweis'] = 'Virenschutz antwortet nicht'; continue; }
                }
                if ($stand === '') {
                    // Vorher zählen: Bricht der Dienst an einer Datei ab (Speicher, Zeit), versucht er es nicht ewig
                    Speicher::pdo()->prepare('UPDATE anlagen SET versuche = versuche + 1 WHERE id = ?')->execute([$a['id']]);
                    $stand = (int)$a['versuche'] >= self::VERSUCHE ? 'unlesbar' : self::bauen($k, $a, $d);
                }
                if ($stand !== '') self::gescheitert($k, $a, $d, $stand);
                $o[$stand === '' ? 'neu' : 'fehlt']++;
            } catch (\Throwable $x) { $o['hinweis'] = get_class($x); }      // z. B. Schlüssel oder Platte gerade nicht da: bleibt für den nächsten Lauf
        }
        flock($sperre, LOCK_UN);
        fclose($sperre);
        $o['offen'] = self::wartend();
        return $o;
    }

    /** '' = alle Teile sind da; fehlt | spaeter | nicht erreichbar. */
    private static function teileHolen(array $a, array $d, \Closure $holen, int $ende): string {
        foreach ($d['seiten'] as $i => $s) for ($t = 0; $t < $s['t']; $t++) {
            $pfad = self::teilPfad((string)$a['id'], $i, $t);
            if (is_file($pfad)) continue;
            if (time() >= $ende) return 'spaeter';
            [$stand, $roh] = $holen((string)$a['quelle'], (string)$s['d'], $t);
            if ($stand !== '') return $stand;
            self::schreiben($pfad, $roh);
        }
        return '';
    }

    /** Eine Datei aus ihren Teilen entschlüsseln; '' = verändert oder unvollständig. */
    private static function datei(array $a, array $d, int $i): string {
        $s = $d['seiten'][$i];
        $klar = '';
        for ($t = 0; $t < $s['t']; $t++) {
            $roh = (string)@file_get_contents(self::teilPfad((string)$a['id'], $i, $t));
            $x = strlen($roh) < 29 ? false : openssl_decrypt(substr($roh, 12, -16), 'aes-256-gcm', (string)base64_decode($d['k'], true), OPENSSL_RAW_DATA, substr($roh, 0, 12), substr($roh, -16),
                self::MAGIE . $a['quelle'] . '|' . $s['d'] . '|' . $t . '|' . $s['t']);
            if ($x === false) return '';
            $klar .= $x;
        }
        return strlen($klar) >= $s['g'] ? substr($klar, 0, $s['g']) : '';
    }

    /** Alle Dateien des Dokuments auf Viren prüfen und das Urteil merken. '' = weiter | virus | spaeter (keine Antwort: wartet, höchstens Virenscan::WARTEN) */
    private static function viren(array $a, array $d): string {
        $urteil = Virenscan::pruefen(array_map(static fn(int $i): \Closure => static fn(): string => self::datei($a, $d, $i), array_keys($d['seiten'])));
        if ($urteil === 'virus') return $urteil;
        if ($urteil === 'fehler') {
            $seit = (int)(explode(':', (string)$a['viren'])[1] ?? time());
            $urteil = time() - $seit < Virenscan::WARTEN ? 'seit:' . $seit : 'ungeprueft';
        }
        if ($urteil !== $a['viren']) Speicher::pdo()->prepare('UPDATE anlagen SET viren = ? WHERE id = ?')->execute([$urteil, $a['id']]);
        return str_starts_with($urteil, 'seit:') ? 'spaeter' : '';
    }

    /** PDF bauen und verschlüsselt ablegen; '' = fertig, sonst der Grund. */
    private static function bauen(\PraxisherzModul $k, array $a, array $d): string {
        $hinweis = '';
        if ((int)$a['pdf'] === 1) {
            $r = Dokumentbau::pruefen(self::datei($a, $d, 0));
            if (is_string($r)) return $r;
            [$pdf, $seiten] = [$r['pdf'], $r['seiten']];
            if ($r['auffaellig']) $hinweis = 'neu';
        } else {
            $r = Dokumentbau::fotos($d['seiten'], static fn(int $i): string => self::datei($a, $d, $i));
            if ($r === null) return 'unlesbar';
            [$pdf, $seiten] = [$r['pdf'], count($d['seiten'])];
            if ($r['unlesbar'] > 0) $hinweis = 'seiten:' . $r['unlesbar'];
        }
        self::schreiben(self::pfad((string)$a['id']), $k->verschluesseln($pdf, 'antworten'));
        Speicher::pdo()->prepare("UPDATE anlagen SET stand = CASE WHEN stand = 'wartet' THEN 'neu' ELSE stand END, seiten = ?, groesse = ?, grund = ?, daten = ? WHERE id = ?")->execute([$seiten, strlen($pdf), $hinweis, self::zu($k, ['name' => $d['name']]), $a['id']]);
        self::teileWeg((string)$a['id']);
        return '';
    }

    private static function gescheitert(\PraxisherzModul $k, array $a, array $d, string $grund): void {
        Speicher::pdo()->prepare("UPDATE anlagen SET stand = 'fehlt', grund = ?, daten = ? WHERE id = ? AND stand = 'wartet'")->execute([$grund, self::zu($k, ['name' => $d['name']]), $a['id']]);
        self::teileWeg((string)$a['id']);
    }

    private static function teileWeg(string $id): void { foreach (glob(self::ordner() . '/' . $id . '.*.teil') ?: [] as $f) @unlink($f); }

    // ---- Ansehen und prüfen -------------------------------------------------------------------------------------------------------

    /** @return list<array> Dokumente eines Bogens mit „name“, in der Reihenfolge des Patienten */
    public static function liste(\PraxisherzModul $k, string $einladung): array {
        $s = Speicher::pdo()->prepare("SELECT * FROM anlagen WHERE einladung = ? AND stand <> 'weg' ORDER BY rowid");
        $s->execute([$einladung]);
        $o = [];
        foreach ($s->fetchAll() as $a) {
            try { $d = json_decode($k->entschluesseln((string)$a['daten'], 'antworten'), true); } catch (\Throwable) { $d = null; }
            $o[] = $a + ['name' => is_array($d) ? (string)($d['name'] ?? self::SONST) : self::SONST];
        }
        return $o;
    }

    public static function eins(\PraxisherzModul $k, string $id): ?array {
        $s = Speicher::pdo()->prepare('SELECT einladung FROM anlagen WHERE id = ?');
        $s->execute([$id]);
        foreach (self::liste($k, (string)$s->fetchColumn()) as $a) if ($a['id'] === $id) return $a;
        return null;
    }

    /** Die PDF; null = (noch) nicht da. */
    public static function pdf(\PraxisherzModul $k, array $a): ?string {
        $roh = in_array($a['stand'], ['neu', 'abgelegt'], true) ? @file_get_contents(self::pfad((string)$a['id'])) : false;
        return is_string($roh) ? $k->entschluesseln($roh, 'antworten') : null;
    }

    /** Offene Dokumente (zu prüfen oder gescheitert) je Einladung, für die Marken der Liste. @return array<string,int> */
    public static function offenJe(): array {
        return array_map('intval', Speicher::pdo()->query("SELECT einladung, COUNT(*) FROM anlagen WHERE stand IN ('neu', 'fehlt') GROUP BY einladung")->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /** SQL-Bedingung: Diesen Bogen nicht aufräumen, solange ein Dokument auf die Praxis wartet. */
    public const FERTIG = "id NOT IN (SELECT einladung FROM anlagen WHERE stand IN ('wartet', 'neu', 'fehlt'))";

    private static function offen(\PraxisherzModul $k, string $id): array {
        $a = self::eins($k, $id);
        if (!$a || !in_array($a['stand'], ['neu', 'fehlt'], true)) throw new \InvalidArgumentException('Dieses Dokument ist schon abgelegt oder verworfen.');
        return $a;
    }

    /** Bezeichnung ändern (so heißt das Dokument in der Akte). */
    public static function umbenennen(\PraxisherzModul $k, string $id, string $name): void {
        $name = trim((string)preg_replace('/\s+/u', ' ', Boegen::text(mb_substr($name, 0, 200), 200)));
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) throw new \InvalidArgumentException('Bitte eine Bezeichnung mit höchstens ' . self::NAME_MAX . ' Zeichen eintragen, z. B. Impfpass.');
        $a = self::offen($k, $id);
        if ($name === $a['name']) return;
        if (($m = self::marke($a))->laeuft(time()) || $m->unklar()) throw new \InvalidArgumentException('Bitte zuerst klären, ob das Dokument schon in T2med steht.');
        Speicher::pdo()->prepare("UPDATE anlagen SET daten = ? WHERE id = ? AND stand = 'neu' AND marke = ?")->execute([self::zu($k, ['name' => $name]), $id, $a['marke']]);
    }

    public static function verwerfen(\PraxisherzModul $k, string $id, string $wer): void {
        $a = self::offen($k, $id);
        if (self::marke($a)->laeuft(time())) throw new \InvalidArgumentException(\PraxisherzMarke::LAEUFT);
        $s = Speicher::pdo()->prepare("UPDATE anlagen SET stand = 'verworfen', wer = ?, zeit = ? WHERE id = ? AND stand IN ('neu', 'fehlt') AND marke = ?");
        $s->execute([mb_substr($wer, 0, 80), time(), $id, $a['marke']]);
        if ($s->rowCount() === 1) @unlink(self::pfad($id));
    }

    // ---- In die Akte -----------------------------------------------------------------------------------------------------------------

    public static function marke(array $a): \PraxisherzMarke {
        $id = (string)$a['id'];
        return new \PraxisherzMarke((string)$a['marke'], static function (string $neu, string $alt) use ($id): bool {
            $s = Speicher::pdo()->prepare('UPDATE anlagen SET marke = ? WHERE id = ? AND marke = ?');
            $s->execute([$neu, $id, $alt]);
            return $s->rowCount() === 1;
        });
    }

    /**
     * Ein geprüftes Dokument als eigene PDF in die Akte legen, über dieselbe Kette wie den Fragebogen. Nur auf Klick, nie von selbst. Ist der Ausgang ungeklärt,
     * geht erst etwas hinaus, wenn jemand nachgesehen hat. @return string Satz zum Weg ('' = über den Aufruf aus T2med)
     */
    public static function ablegen(\PraxisherzModul $k, Fhir $fhir, string $id, ?array $p, string $wer): string {
        $a = self::offen($k, $id);
        $e = Einladungen::eins((string)$a['einladung']);
        if (!$e || $e['vertretung'] !== '' || !in_array($e['status'], ['ausgefuellt', 'abgelegt'], true)) throw new \InvalidArgumentException('Bitte den Fragebogen zuerst einem Patienten zuordnen.');
        if ((int)$e['geb_ok'] === 0) throw new \InvalidArgumentException('Bitte erst das Geburtsdatum prüfen und freigeben.');
        if ($p !== null && !Start::passt($e, $p)) throw new \InvalidArgumentException('Der in T2med geöffnete Patient (' . $p['name'] . ') passt nicht zu diesem Fragebogen.');
        $pdf = self::pdf($k, $a) ?? throw new \InvalidArgumentException('Zu diesem Dokument gibt es keine Datei. Bitte „Erledigt“ klicken.');
        $marke = self::marke($a);
        if ($marke->unklar()) throw new \InvalidArgumentException('Bitte zuerst in T2med nachsehen, ob das Dokument schon dort steht.');
        $name = (string)$a['name'];
        $p ??= Uebertragung::kontextFuer($e);
        try {
            $r = \PraxisherzRueckweg::ablegen($k, ['titel' => $name] + Uebertragung::kette($k, $e, $p) + ['marke' => $marke, 'platz' => static fn(): string => \PraxisherzGdt::platzHier($k), 'fhir' => $fhir,
                'teile' => [['name' => 'Dokument', 'haupt' => true, 'gdt' => ['pdf' => $pdf], 'fhir' => static fn($f, string $kontext, string $token) => $f->anlageAblegen($kontext, $token, $pdf, $name, time()),
                    'gesichert' => static fn() => self::abgelegt($id, $wer)]]]);
        } catch (\Throwable $x) {
            if ($x->getMessage() !== \PraxisherzMarke::LAEUFT && $marke->abgebrochen(time()) && !$x instanceof \RuntimeException) throw new \PraxisherzUnklar(\PraxisherzMarke::HINWEIS);
            throw $x;
        }
        return $r['satz'] !== '' && ($r['weg'] !== 'fhir' || $r['grund'] !== '') ? 'In die Akte ' . $r['satz'] . '.' : '';
    }

    private static function abgelegt(string $id, string $wer): void {
        Speicher::pdo()->prepare("UPDATE anlagen SET stand = 'abgelegt', wer = ?, zeit = ? WHERE id = ? AND stand = 'neu'")->execute([mb_substr($wer, 0, 80), time(), $id]);
    }

    /** „Steht der Eintrag in T2med?“ Ja: gilt als abgelegt. Nein: Der Knopf zum Ablegen ist wieder frei. */
    public static function nachgesehen(\PraxisherzModul $k, string $id, bool $steht, string $kennung, string $wer): void {
        self::marke(self::offen($k, $id))->beantworten($steht, $kennung);
        if ($steht) self::abgelegt($id, $wer);
    }

    // ---- Aufräumen -------------------------------------------------------------------------------------------------------------------

    /** Dokumente ohne Bogen löschen (er wurde gelöscht oder seine Frist ist um), dazu liegen gebliebene Dateien. */
    public static function aufraeumen(): void {
        $pdo = Speicher::pdo();
        $ohne = $pdo->query("SELECT id, quittiert FROM anlagen WHERE stand <> 'weg' AND einladung NOT IN (SELECT id FROM einladungen)")->fetchAll();
        foreach ($ohne as $a) {
            @unlink(self::pfad((string)$a['id']));
            self::teileWeg((string)$a['id']);
            // Weiß der Briefkasten noch nichts davon, bleibt die leere Zeile, bis er es bestätigt hat
            $pdo->prepare((int)$a['quittiert'] === 1 ? 'DELETE FROM anlagen WHERE id = ?' : "UPDATE anlagen SET stand = 'weg', daten = '', einladung = '' WHERE id = ?")->execute([$a['id']]);
        }
        if (!is_dir(Speicher::$data . '/anlagen')) return;
        $da = array_flip($pdo->query("SELECT id FROM anlagen WHERE stand <> 'weg'")->fetchAll(\PDO::FETCH_COLUMN));
        foreach (glob(self::ordner() . '/*.{enc,teil,neu}', GLOB_BRACE) ?: [] as $f) if (!isset($da[substr(basename($f), 0, 22)]) && (int)@filemtime($f) < time() - 3600) @unlink($f);
    }
}
