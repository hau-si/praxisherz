<?php
declare(strict_types=1);
namespace Praxisherz\Core;

use Praxisherz\Core\View as V;

/**
 * Datensicherung auf dem T2med-Server (Einrichtung → T2med → Zahlen aus T2med, Karte „Zuordnung“): Ordner der Sicherungen, Leseprogramm und Uhrzeiten, je gewähltem
 * Rechner. Leer = Angabe aus der Zuordnungsdatei; die Datei selbst bleibt unverändert, sonst gälte ihre Unterschrift nicht mehr (docs/LIZENZ.md).
 * Ordner und Programm bestimmen, was der Agent mit Systemrechten liest und startet. Von hier aus ist beides nur ein Wunsch: Es gilt erst, wenn ein Administrator am
 * T2med-Server zustimmt (core/client/starter/sicherung_server.go). Uhrzeiten gelten gleich.
 * Gespeichert wird bei einem Knopfdruck und einmal je Suche; was der Agent sonst meldet, liegt im Arbeitsspeicher.
 */
final class T2medDatensicherung {
    public const PFAD = '/verwaltung/t2med/datensicherung';
    private const ALT = 7 * 86400;            // wie sAltNach im Agent
    private const PROGRAMM = 'pg_restore';    // wie sLeseprogramm im Agent
    private const ERST = 'erst';              // Marke der einen Suche nach dem Einschalten
    private const LIEFERUNGEN = ['summen', 'verzeichnis', 'hinweise', 'rechnungen'];
    private const STAND = ['zuordnung', 'fehlt', 'fehler', 'wartet', 'gilt'];
    /** Kennwörter des Agents (sOrtText, Test) → was zu tun ist */
    private const FEHLER = [
        'pfad' => 'Ordner oder Leseprogramm ist kein vollständiger Pfad auf diesem Rechner. Unter Windows beginnt er mit dem Laufwerk, unter Linux mit „/“.',
        'wurzel' => 'Bitte einen Ordner eintragen, kein ganzes Laufwerk.',
        'ordner' => 'Den Ordner der Sicherungen gibt es dort nicht. Bitte die Schreibweise prüfen oder suchen lassen.',
        'verknuepfung' => 'Ordner oder Leseprogramm ist dort nur eine Verknüpfung. Bitte den echten Ort eintragen.',
        'name' => 'Das eingetragene Programm ist nicht das Leseprogramm von T2med. Es heißt „' . self::PROGRAMM . '“ (unter Windows mit „.exe“).',
        'netz' => 'Das Leseprogramm liegt dort auf einem Netzlaufwerk. Es muss auf dem T2med-Server selbst liegen.',
        'programm' => 'Das Leseprogramm gibt es an diesem Ort nicht. Bitte die Schreibweise prüfen oder suchen lassen.',
        'rechte' => 'Das Leseprogramm darf dort auch von anderen geändert werden, nicht nur von root. So benutzt der Agent es nicht.',
    ];
    private const PROGRAMM_FEHLT = [
        'fehlt' => 'Das Leseprogramm fehlt oder darf von anderen geändert werden. Wurde T2med neu installiert oder verschoben? Dann hier suchen lassen, speichern und am T2med-Server zustimmen.',
        'alt' => 'Das Leseprogramm ist zu alt für diese Sicherungen. Meist liegt nach einem Update von T2med ein neues an einem anderen Ort. Bitte suchen lassen, speichern und am T2med-Server zustimmen.',
    ];

    public function __construct(private Database $db) {}

    // ---- Angaben
    /** @return array{da: bool, ordner: string, werkzeug: string, zeiten: list<string>, zeit: int, marke: string, gesucht: int, fund: ?array} da = schon einmal gespeichert */
    public function conf(string $platz): array {
        $c = json_decode((string)$this->db->setting('t2med.datensicherung.' . $platz), true); $c = is_array($c) ? $c : [];
        return ['da' => ($c['da'] ?? false) === true, 'ordner' => (string)($c['ordner'] ?? ''), 'werkzeug' => (string)($c['werkzeug'] ?? ''), 'zeiten' => array_values(array_filter((array)($c['zeiten'] ?? []), is_string(...))), 'zeit' => (int)($c['zeit'] ?? 0),
            'marke' => (string)($c['marke'] ?? self::ERST), 'gesucht' => (int)($c['gesucht'] ?? 0), 'fund' => is_array($c['fund'] ?? null) ? $c['fund'] : null];
    }
    private function merken(string $platz, array $neu): void { $this->db->store('t2med.datensicherung.' . $platz, (string)json_encode($neu + $this->conf($platz), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)); }
    private static function kennung(array $c): string { return substr(hash('sha256', (string)json_encode([$c['ordner'], $c['werkzeug'], $c['zeiten']])), 0, 16); }

    /** Gleiche Regel wie pfadForm im Agent: fester Pfad ohne Platzhalter, „..“, Netzwerkadresse und unsichtbare Zeichen */
    public static function pfad(string $p): bool {
        return mb_check_encoding($p, 'UTF-8') && mb_strlen($p) >= 2 && mb_strlen($p) <= 260 && preg_match('#^([A-Za-z]:[\\\\/]|/)[^*?"<>|:]*$#uD', $p) === 1 && !str_contains($p, '..') && !preg_match('#^[\\\\/]{2}#', $p) && preg_match('/[\p{C}\p{Zl}\p{Zp}]|(?! )\p{Zs}/u', $p) === 0;
    }
    private static function name(string $p): string { return (string)preg_replace('/\.exe$/', '', mb_strtolower((string)preg_replace('#^.*[\\\\/]#su', '', $p))); }
    /** So, wie es Leute einfügen: mit Anführungszeichen (Windows „Als Pfad kopieren“) oder mit Strich am Ende */
    private static function sauber(string $p): string { $p = trim($p, " \t\r\n\"'„“"); return preg_match('#^([A-Za-z]:)?[\\\\/]$#D', $p) ? $p : rtrim($p, '\\/'); }

    /** „12, 20.30 Uhr“ → ["12:00", "20:30"] @return list<string> */
    public static function zeiten(string $t): array {
        $z = [];
        foreach (preg_split('/[,;\s]+/u', str_ireplace(['uhr', 'und'], ' ', $t), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) {
            if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?$/D', $x, $m) || (int)$m[1] > 23 || (int)($m[2] ?? 0) > 59) throw new Problem('Bitte die Uhrzeiten so eintragen: 12:00, 20:00');
            $z[sprintf('%02d:%02d', $m[1], $m[2] ?? 0)] = true;
        }
        if (count($z) > 12) throw new Problem('Es gehen höchstens zwölf Uhrzeiten.');
        ksort($z);
        return array_map(strval(...), array_keys($z));
    }

    public function speichern(string $platz, string $ordner, string $werkzeug, string $zeiten, ?int $jetzt = null): void {
        $n = ['ordner' => self::sauber($ordner), 'werkzeug' => self::sauber($werkzeug), 'zeiten' => self::zeiten($zeiten)];
        $m = $this->gemeldet($platz); $m = is_array($m) ? $m : [];
        foreach (['ordner' => 'Ordner der Sicherungen', 'werkzeug' => 'Leseprogramm'] as $f => $wort) {
            $p = $n[$f];
            if ($p === '') { if (isset($m['eigen']) && $m['eigen'][$f] === '') throw new Problem('Bitte „' . $wort . '“ ausfüllen. In der Zuordnungsdatei steht dazu nichts.'); continue; }
            if (preg_match('#^[\\\\/]{2}#', $p)) throw new Problem($wort . ': Adressen im Netzwerk (\\\\…) gehen nicht. Bitte den Ort auf dem T2med-Server selbst eintragen.');
            if (!self::pfad($p)) throw new Problem($wort . ': Bitte den ganzen Pfad eintragen, unter Windows mit Laufwerk, unter Linux ab „/“.');
        }
        if (preg_match('#^([A-Za-z]:)?[\\\\/]?$#D', $n['ordner']) && $n['ordner'] !== '') throw new Problem(self::FEHLER['wurzel']);
        if ($n['werkzeug'] !== '' && !in_array(self::name($n['werkzeug']), array_filter([self::PROGRAMM, self::name($m['eigen']['werkzeug'] ?? ''), self::name($m['werkzeug'] ?? '')]), true)) throw new Problem(self::FEHLER['name'] . ' Bitte das Programm selbst eintragen, nicht nur seinen Ordner.');
        if (!$n['zeiten'] && isset($m['eigen']) && !$m['eigen']['zeiten']) throw new Problem('Bitte die Uhrzeiten eintragen, zu denen T2med sichert. In der Zuordnungsdatei stehen keine.');
        $this->merken($platz, $n + ['da' => true, 'zeit' => $jetzt ?? time()]);
    }

    /** „Am T2med-Server suchen“: Eine neue Marke genügt, der Agent sucht einmal und meldet, was er fand. */
    public function suchen(string $platz, ?int $jetzt = null): void { $this->merken($platz, ['marke' => bin2hex(random_bytes(4)), 'gesucht' => $jetzt ?? time()]); }
    private function sucht(array $c): bool { return ($c['fund']['marke'] ?? '') !== $c['marke']; }

    // ---- Agent
    /** Feld „datensicherung“ in der Antwort auf /agent/abholen; $gemeldet = Feld in seiner Anfrage (fehlt bei älteren Agents), $zert = er hat sich mit seinem eigenen Zertifikat ausgewiesen. */
    public function fuerAgent(string $platz, mixed $gemeldet, bool $zert): ?array {
        $m = is_array($gemeldet) && $zert ? self::pruefen($gemeldet) : null;
        $neu = (string)json_encode($m); $fl = new Fluechtig($this->db->directory);
        if ($fl->lesen('datensicherung-' . $platz) !== $neu) $fl->schreiben('datensicherung-' . $platz, $neu);      // nur bei Änderung
        if ($m === null) return null;
        $c = $this->conf($platz);
        if ($this->sucht($c) && ($f = self::fund($gemeldet['fund'] ?? null)) !== null && $f['marke'] === $c['marke']) { $this->merken($platz, ['fund' => $f + ['zeit' => time()]]); $c = $this->conf($platz); }
        // Nie gespeichert: ohne Kennung, dann ändert der Agent nichts (auch nicht, wenn derselbe Rechner neu angemeldet wurde)
        return ['ordner' => $c['ordner'], 'werkzeug' => $c['werkzeug'], 'zeiten' => $c['zeiten'], 'kennung' => $c['da'] ? self::kennung($c) : ''] + ($this->sucht($c) ? ['suchen' => $c['marke']] : []);
    }

    private static function ort(mixed $p): string { return is_string($p) && self::pfad($p) ? $p : ''; }
    /** @return list<string> */
    private static function uhren(mixed $z): array { return array_slice(array_values(array_filter(is_array($z) ? $z : [], static fn(mixed $t): bool => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $t) === 1)), 0, 12); }

    private static function pruefen(array $g): array {
        $wort = static fn(string $f, array $erlaubt): string => is_string($g[$f] ?? null) && in_array($g[$f], $erlaubt, true) ? $g[$f] : '';
        $e = is_array($g['eigen'] ?? null) ? $g['eigen'] : null;
        return ['stand' => $wort('stand', self::STAND), 'fehler' => $wort('fehler', array_keys(self::FEHLER)), 'programm' => $wort('programm', array_keys(self::PROGRAMM_FEHLT)), 'kennung' => is_string($g['kennung'] ?? null) ? substr($g['kennung'], 0, 32) : '',
            'ordner' => self::ort($g['ordner'] ?? null), 'werkzeug' => self::ort($g['werkzeug'] ?? null), 'zeiten' => self::uhren($g['zeiten'] ?? null), 'seit' => max(0, (int)($g['seit'] ?? 0)),
            'zahl' => isset($g['zahl']) ? max(0, (int)$g['zahl']) : null, 'neueste' => max(0, (int)($g['neueste'] ?? 0))]
            // ab Agent 2.33.0: welche Lieferungen die Zuordnungsdatei erlaubt, was er gerade liest (seit wann) und ob er wartet, weil T2med selbst sichert
            + (is_array($g['erlaubt'] ?? null) ? ['erlaubt' => array_values(array_intersect(self::LIEFERUNGEN, $g['erlaubt']))] : [])
            + (is_array($g['liest'] ?? null) ? ['liest' => array_filter(array_intersect_key($g['liest'], array_flip(self::LIEFERUNGEN)), static fn(mixed $t): bool => is_int($t) && $t > 0)] : [])
            + (($g['haelt'] ?? null) === true ? ['haelt' => true] : [])
            + ($e === null ? [] : ['eigen' => ['ordner' => self::ort($e['ordner'] ?? null), 'werkzeug' => self::ort($e['werkzeug'] ?? null), 'zeiten' => self::uhren($e['zeiten'] ?? null)]]);
    }

    private static function fund(mixed $f): ?array {
        if (!is_array($f) || !is_string($f['marke'] ?? null) || !preg_match('/^[0-9a-z]{1,32}$/D', $f['marke'])) return null;
        $ordner = [];
        foreach (array_slice(is_array($f['ordner'] ?? null) ? $f['ordner'] : [], 0, 3) as $o) if (is_array($o) && self::ort($o['ordner'] ?? null) !== '') $ordner[] = ['ordner' => $o['ordner'], 'zahl' => max(0, (int)($o['zahl'] ?? 0)), 'neueste' => max(0, (int)($o['neueste'] ?? 0)), 'zeiten' => self::uhren($o['zeiten'] ?? null)];
        return ['marke' => $f['marke'], 'programme' => array_values(array_filter(array_map(self::ort(...), array_slice(is_array($f['programme'] ?? null) ? $f['programme'] : [], 0, 3)))), 'ordner' => $ordner];
    }

    /** @return array<string,mixed>|false|null false = Agent kennt den Weg nicht, null = hat sich noch nicht gemeldet */
    private function gemeldet(string $platz): array|false|null {
        $t = (new Fluechtig($this->db->directory))->lesen('datensicherung-' . $platz);
        if ($t === null) return null;
        $m = json_decode($t, true);
        return is_array($m) ? $m : false;
    }

    /** Was der Agent dort zuletzt meldete, für den Stand der Lieferungen (T2medLieferstand). @return array<string,mixed>|false|null wie gemeldet() */
    public function bericht(string $platz): array|false|null { return $this->gemeldet($platz); }

    // ---- Seite
    private static function frisch(int $zeit): bool { return $zeit > 0 && time() - $zeit <= self::ALT; }
    /** Fehlt hier noch etwas? Ein älterer Agent zählt nicht, darauf weist die Seite schon hin. */
    public function offen(string $platz): bool { $m = $this->gemeldet($platz); return is_array($m) && $m['stand'] !== '' && ($m['stand'] !== 'gilt' || $m['programm'] !== '' || $m['zahl'] === 0 || ($m['zahl'] !== null && !self::frisch($m['neueste']))); }

    /** Lohnt es, die Seite gleich neu zu laden? Nur kurz nach einem Knopfdruck, sonst ginge verloren, was jemand gerade eintippt. */
    public function bald(string $platz): bool {
        $c = $this->conf($platz); $m = $this->gemeldet($platz); $jetzt = time();
        return is_array($m) && (($this->sucht($c) && $jetzt - $c['gesucht'] < 90) || ($c['da'] && $jetzt - $c['zeit'] < 40 && ($m['kennung'] !== self::kennung($c) || $m['stand'] === '')));
    }

    /** @param \Closure(string):string $felder versteckte Felder (Marke, Aktion) @param string $lesen Weg zum Kasten „Lesen“, '' = nichts eingeschaltet @param bool $schritte die Schritte zur Zustimmung stehen schon darüber */
    public function html(array $pc, \Closure $felder, string $lesen, bool $schritte): string {
        $id = (string)$pc['id']; $name = V::h((string)$pc['name']); $c = $this->conf($id); $m = $this->gemeldet($id);
        $o = '<h3 id="datensicherung">Datensicherung auf ' . $name . '</h3>' . V::quellen('sicherung') . '<p>Hier steht, wo T2med seine Sicherungen ablegt und womit der Agent sie liest. Er liest nur, er ändert nichts.</p>';
        if ($m === null) return $o . '<p class="muted">' . $name . ' hat sich noch nicht gemeldet. Bitte die Seite gleich noch einmal öffnen.</p>';
        if ($m === false) return $o . '<p class="muted">Von hier aus einstellen geht erst, wenn der Agent dort aktualisiert ist. Bis dahin gelten die Angaben aus der Zuordnungsdatei.</p>' . (!empty($pc['selbst']) ? '' : '<details class="how"><summary>So aktualisieren Sie ihn</summary>' . SicherungsSeite::anleitung((string)($pc['version'] ?? '')) . '</details>');
        $o .= $this->lage($pc, $c, $m, $lesen, $schritte);
        // Vorbelegen: gespeichert, sonst was dort schon gilt, sonst was der Agent gefunden hat (nur, wenn es noch nicht läuft)
        $f = $c['fund']; $eigen = $m['eigen'] ?? ['ordner' => '', 'werkzeug' => '', 'zeiten' => []];
        $laeuft = $m['stand'] === 'gilt' && $m['programm'] === '' && ($m['zahl'] ?? 0) > 0 && self::frisch($m['neueste']);
        $best = $f['ordner'][0] ?? null; $neu = false;
        $vor = static function (string|array $gespeichert, string|array $gilt, string|array $datei, string|array $gefunden, bool $noetig) use ($c, $laeuft, &$neu): string|array {
            if ($gespeichert) return $gespeichert;
            if ($gilt && $gilt !== $datei && (!$datei || !$c['da'])) return $gilt;
            if ($laeuft || !$noetig || !$gefunden) return $gespeichert;
            $neu = true;
            return $gefunden;
        };
        $kaputt = static fn(array $w): bool => in_array($m['fehler'], $w, true);
        $ordner = $vor($c['ordner'], $m['ordner'], $eigen['ordner'], $best !== null && self::frisch($best['neueste']) ? $best['ordner'] : '', $eigen['ordner'] === '' || $kaputt(['ordner']) || $m['zahl'] === 0 || ($m['zahl'] !== null && !self::frisch($m['neueste'])));
        $werkzeug = $vor($c['werkzeug'], $m['werkzeug'], $eigen['werkzeug'], $f['programme'][0] ?? '', $eigen['werkzeug'] === '' || $kaputt(['programm', 'rechte', 'verknuepfung', 'netz']) || $m['programm'] !== '');
        $zeiten = $vor($c['zeiten'], $m['zeiten'], $eigen['zeiten'], $best['zeiten'] ?? [], $eigen['zeiten'] === [] || $ordner === ($best['ordner'] ?? null));
        $leer = static fn(string $aus): string => $aus !== '' ? '<small>Leer lassen: Es gilt die Angabe aus der Zuordnungsdatei, <code>' . V::h($aus) . '</code>.</small>' : '';
        $liste = static fn(string $n, array $w): string => $w ? '<datalist id="' . $n . '-' . V::h($id) . '">' . implode('', array_map(static fn(string $x): string => '<option value="' . V::h($x) . '"></option>', $w)) . '</datalist>' : '';
        $pflicht = static fn(bool $j): string => $j && isset($m['eigen']) ? ' required' : '';
        $o .= ($neu ? '<div class="notice" role="note">Die Felder sind mit dem ausgefüllt, was der Agent dort gefunden hat. Bitte prüfen und speichern.</div>' : '')
            . '<form method="post" action="' . self::PFAD . '" class="box">' . $felder('speichern') . '<input type="hidden" name="pc" value="' . V::h($id) . '">'
            . '<label>Ordner der Sicherungen<input name="ordner" maxlength="260" value="' . V::h((string)$ordner) . '" list="ds-ordner-' . V::h($id) . '" autocomplete="off" spellcheck="false" placeholder="zum Beispiel E:\Beispiel\Sicherungen"' . $pflicht($eigen['ordner'] === '') . '>' . $leer($eigen['ordner']) . '</label>' . $liste('ds-ordner', array_column($f['ordner'] ?? [], 'ordner'))
            . '<label>Leseprogramm (T2med bringt es mit)<input name="werkzeug" maxlength="260" value="' . V::h((string)$werkzeug) . '" list="ds-werkzeug-' . V::h($id) . '" autocomplete="off" spellcheck="false" placeholder="zum Beispiel E:\Beispiel\bin\\' . self::PROGRAMM . '.exe"' . $pflicht($eigen['werkzeug'] === '') . '>' . $leer($eigen['werkzeug']) . '</label>' . $liste('ds-werkzeug', $f['programme'] ?? [])
            . '<label>Uhrzeiten, zu denen T2med sichert<input name="zeiten" maxlength="120" value="' . V::h(implode(', ', (array)$zeiten)) . '" autocomplete="off" placeholder="12:00, 20:00"' . $pflicht($eigen['zeiten'] === []) . '>' . $leer(implode(', ', $eigen['zeiten'])) . '<small>Mehrere mit Komma trennen. Rund um diese Zeiten wartet der Agent.</small></label>'
            . '<button class="' . ($laeuft && !$neu ? 'secondary' : 'primary') . '">Speichern</button></form>';
        $sucht = $this->sucht($c);
        $o .= '<form method="post" action="' . self::PFAD . '" class="inline">' . $felder('suchen') . '<input type="hidden" name="pc" value="' . V::h($id) . '"><button class="secondary"' . ($sucht && $pc['online'] ? ' disabled>Der Agent sucht …' : '>Am T2med-Server suchen') . '</button></form>' . ($sucht && $pc['online'] ? '<p class="muted small">Sichert T2med gerade selbst, wartet der Agent, bis es fertig ist.</p>' : '') . ($f === null ? '' : self::gefunden($f));
        return $o . '<p class="muted small">Einen neuen Ordner oder ein neues Leseprogramm muss ein Administrator am T2med-Server bestätigen. Uhrzeiten gelten sofort.</p>';
    }

    private static function gefunden(array $f): string {
        $z = [];
        foreach ($f['ordner'] as $x) $z[] = '<li>Ordner <code>' . V::h($x['ordner']) . '</code>: ' . ($x['zahl'] === 1 ? 'eine Sicherung' : $x['zahl'] . ' Sicherungen, die neueste') . ' vom ' . V::h(V::date($x['neueste'])) . ($x['zeiten'] ? ', gesichert wird etwa um ' . V::h(implode(', ', $x['zeiten'])) . ' Uhr' : '') . '</li>';
        foreach ($f['programme'] as $x) $z[] = '<li>Leseprogramm <code>' . V::h($x) . '</code></li>';
        $wann = V::h(V::date((int)$f['zeit']));
        if (!$z) return '<p class="muted">Gesucht am ' . $wann . ': nichts gefunden. Bitte von Hand eintragen. Den Ordner nennt Ihnen, wer T2med bei Ihnen eingerichtet hat.</p>';
        return '<details class="how"><summary>Was der Agent am ' . $wann . ' gefunden hat</summary><ul>' . implode('', $z) . '</ul>' . ($f['ordner'] ? '' : '<p>Einen Ordner mit Sicherungen hat er nicht gefunden.</p>') . ($f['programme'] ? '' : '<p>Das Leseprogramm hat er nicht gefunden.</p>') . '</details>';
    }

    /** Ein Zustand, ein nächster Schritt */
    private function lage(array $pc, array $c, array $m, string $lesen, bool $schritte): string {
        $name = V::h((string)$pc['name']); $err = static fn(string $t): string => '<p class="error" role="alert">' . $t . '</p>';
        $o = $pc['online'] ? '' : '<div class="notice warn" role="note">' . $name . ' ist nicht verbunden. Gezeigt wird der letzte Stand.</div>';
        if ($m['stand'] === '' || ($c['da'] && $m['kennung'] !== self::kennung($c))) return $o . '<p>' . ($c['da'] ? 'Gespeichert. ' . $name . ' holt die Angaben gerade.' : $name . ' meldet gleich, was dort gilt.') . ' Das dauert meist unter einer Minute.</p>';
        $sicherungen = match (true) {
            $m['zahl'] === null => '',
            $m['zahl'] === 0 => $err('In diesem Ordner liegt keine Datensicherung von T2med. Bitte den Ordner prüfen.'),
            !self::frisch($m['neueste']) => $err('Die neueste Datensicherung in diesem Ordner ist älter als 7 Tage (' . V::h(V::date($m['neueste'])) . '). Bitte prüfen, ob T2med noch sichert oder ob es inzwischen ein anderer Ordner ist.'),
            default => '<p>' . ($m['zahl'] === 1 ? 'Eine Datensicherung' : $m['zahl'] . ' Datensicherungen, die neueste') . ' vom ' . V::h(V::date($m['neueste'])) . '.</p>',
        };
        $fehlt = array_keys(array_filter(['der Ordner der Sicherungen' => $m['ordner'] === '', 'das Leseprogramm' => $m['werkzeug'] === '', 'die Uhrzeiten' => $m['zeiten'] === []]));
        return $o . match ($m['stand']) {
            'zuordnung' => '<p>' . ($c['da'] ? 'Ihre Angaben sind gespeichert. ' : '') . 'Sie gelten erst, wenn auf ' . $name . ' eine Zuordnung eingespielt ist. Die Zustimmung dort gilt dann für beides.</p>',
            'fehlt' => $err('Es fehlt noch: ' . implode(', ', $fehlt) . '. Vorher liest der Agent nichts. Bitte hier eintragen und speichern.'),
            'fehler' => $err(self::FEHLER[$m['fehler']] ?? 'Mit diesen Angaben kann der Agent nicht lesen. Bitte prüfen.') . ($m['ordner'] !== '' && $c['da'] && $m['ordner'] !== $c['ordner'] && $c['ordner'] !== '' ? '<p>Bis dahin gilt weiter: <code>' . V::h($m['ordner']) . '</code></p>' : ''),
            'wartet' => '<p><span class="tag warn">wartet auf Zustimmung</span> Neuer Ordner oder neues Leseprogramm.' . ($m['ordner'] !== '' ? ' Bis dahin gilt weiter: <code>' . V::h($m['ordner']) . '</code>' : '') . '</p>' . $sicherungen
                . ($schritte ? '<p>Es ist dieselbe Zustimmung wie bei der Zuordnung, die Schritte stehen darüber.</p>' : '<p><strong>Nächster Schritt am T2med-Server ' . $name . ':</strong></p>' . T2medZuordnung::schritte()),
            default => '<p><span class="tag ok">gilt' . ($m['seit'] > 0 ? ' seit ' . V::h(V::date($m['seit'])) : '') . '</span> Ordner <code>' . V::h($m['ordner']) . '</code></p>' . ($m['programm'] !== '' ? $err(self::PROGRAMM_FEHLT[$m['programm']]) : '') . $sicherungen
                . ($m['programm'] === '' && ($m['zahl'] ?? 0) > 0 && self::frisch($m['neueste']) && $lesen !== '' ? '<p class="row-buttons"><a class="button primary" href="' . V::h($lesen) . '">Weiter zum Lesen</a></p>' : ''),
        };
    }
}
