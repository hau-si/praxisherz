<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Ausdrucke aus T2med für den Hausbesuch: Medikationsplan und Impfliste, in T2med auf den Drucker „Hausbesuch“ gedruckt.
 *
 * Gedruckt und gelesen wird im Modul Dokumente (modules/dokumente/src/Besuchsdruck.php); hierher kommt je Ausdruck ein versiegelter Umschlag. Die Basis ordnet ihn einem
 * Patienten zu, bewahrt ihn auf und zeigt ihn am Hausbesuch, in der Patientenübersicht und ohne Netz am Handy. Angaben stehen in hausbesuche.sqlite (Tabelle drucke), die
 * Seitenbilder als einzelne verschlüsselte Dateien im Ordner besuchsdruck. Der erkannte Text wird nie gespeichert.
 *
 * Von selbst zugeordnet wird nur, was sicher ist (erkennen); alles andere wartet auf einen Menschen. Je Patient und Art gilt der zuletzt gedruckte. Er bleibt, bis ein neuer
 * kommt, auch über viele Hausbesuche; das ist die Zusage an die Praxis. „ersetzt“ rechnet ordnen() nach jeder Änderung neu aus. „Sonstiges“ sind verschiedene Papiere: Dort
 * ersetzt keines das andere.
 */
final class Besuchsdruck {
    public const ARTEN = ['plan' => 'Medikationsplan', 'impfung' => 'Impfungen', 'sonstiges' => 'Sonstiges'];
    public const GRUENDE = ['kein' => 'Kein Patient erkannt', 'mehrere' => 'Enthält mehrere Patienten', 'unsicher' => 'Nicht sicher erkannt', 'seite' => 'Eine Seite nennt keinen Patienten',
        'text' => 'Der Text war nicht vollständig lesbar', 'zu_lang' => 'Mehr als 10 Seiten', 'zu_gross' => 'Zu groß', 'unlesbar' => 'Nicht lesbar', 'geloest' => 'Zuordnung gelöst'];
    /** Unvollständig: nie zuzuordnen, denn ein halber Medikationsplan ist gefährlich. */
    public const FEST = ['zu_lang', 'zu_gross', 'unlesbar'];
    private const VERWORFEN_TAGE = 14;       // so lange steht der Hinweis auf verworfene Ausdrucke
    public const BALD_TAGE = 4;              // so viele Tage vor dem Löschen weist die Seite darauf hin
    public const WARTEN_MAX = 200;
    public const ALT_MONATE = 3;
    private const UMSCHLAG_MAX = 8 * 1024 * 1024;
    private const SEITEN_MAX = 10;
    private const PIXEL_MAX = 4000;
    /** Wörter vor einem Datum, die keinen Menschen meinen (Impfungen, Überschriften); klein, mit „-“ nur der Anfang des Worts */
    private const KEIN_NAME = ['aktuelle', 'aktueller', 'allergien', 'änderung', 'aktualisierung', 'beginn', 'charge', 'cholera', 'corona', 'covid', 'datum', 'diphtherie', 'einnahme', 'ende', 'erstellt', 'fsme', 'ausgedruckt', 'gedruckt', 'gelbfieber',
        'grippe', 'gültig', 'haemophilus', 'hausarztpraxis', 'hepatitis', 'hib', 'hpv', 'impf-', 'influenza', 'keuchhusten', 'kontrolle', 'labor', 'letzte', 'masern', 'medika-', 'meningokokken', 'mumps', 'nächste', 'nächster', 'pertussis',
        'pneumokokken', 'polio', 'praxis', 'röteln', 'rotaviren', 'rsv', 'seite', 'stand', 'termin', 'tetanus', 'tollwut', 'typhus', 'varizellen', 'verordnet', 'verordnung', 'windpocken', 'wirkstoff', 'zoster'];
    private const ZWECK = 'besuchsdruck:';

    public function __construct(private \PDO $pdo, private Hausbesuche $h, private Secrets $geheim, private Database $db, private string $ordner) {}

    /** Tabelle anlegen (Fassung 8 der hausbesuche.sqlite); rid 0 = wartet; laut = im Text genanntes, älteres Druckdatum; zeit = angekommen, zugeordnet oder gelöst. */
    public static function anlegen(\PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS drucke (kennung TEXT PRIMARY KEY, rid INTEGER NOT NULL DEFAULT 0, art TEXT NOT NULL DEFAULT 'sonstiges', gedruckt INTEGER NOT NULL, laut TEXT NOT NULL DEFAULT '',
            seiten INTEGER NOT NULL, groesse INTEGER NOT NULL, grund TEXT NOT NULL DEFAULT '', vorschlag INTEGER NOT NULL DEFAULT 0, ersetzt INTEGER NOT NULL DEFAULT 0, besucht INTEGER NOT NULL DEFAULT 0,
            wer TEXT NOT NULL DEFAULT '', zeit INTEGER NOT NULL)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS drucke_rid ON drucke (rid, art, gedruckt)');
    }

    private function alle(string $sql, array $werte = []): array { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->fetchAll(); }
    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }
    private function sperre(callable $f): mixed {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try { $o = $f(); $this->pdo->exec('COMMIT'); return $o; } catch (\Throwable $e) { $this->pdo->exec('ROLLBACK'); throw $e; }
    }

    // ---- Schlüssel und Eingang ------------------------------------------------------------------------------------------------

    private static function eingang(): string { return Bereiche::ordner('dokumente'); }
    private static function schluesselDatei(): string { return self::eingang() . '/besuchsdruck-schluessel.json'; }

    /** Hat das Modul Dokumente etwas gebracht, oder fehlt ihm der Schlüssel? Fragt nur nach Dateien, damit der Dienst jede Minute fast nichts tut. */
    public static function zuTun(): bool {
        if (!@is_dir(self::eingang())) return false;
        return self::umschlaege() || !@is_file(self::schluesselDatei()) || (int)@filemtime(self::schluesselDatei()) < time() - 86400;
    }

    /** @return list<string> */
    private static function umschlaege(): array { return array_values(array_filter(@glob(self::eingang() . '/besuchsdruck-*.box') ?: [], static fn(string $f): bool => preg_match('/^besuchsdruck-[0-9a-f]{32}\.box$/D', basename($f)) === 1)); }

    /** Gibt es den Drucker „Hausbesuch“? Er kommt mit dem Modul Dokumente. */
    public static function drucker(): bool { return @is_dir(self::eingang()); }

    /** Schlüsselpaar (crypto_box); entsteht beim ersten Gebrauch, geheimer Teil verschlüsselt in den Einstellungen. */
    private function paar(): string {
        return $this->db->transaction(function (): string {
            $d = (string)$this->db->setting('besuchsdruck.schluessel');
            if ($d !== '') return $this->geheim->decrypt($d, 'besuchsdruck-schluessel');
            $paar = sodium_crypto_box_keypair();
            $this->db->store('besuchsdruck.schluessel', $this->geheim->encrypt($paar, 'besuchsdruck-schluessel'));
            return $paar;
        });
    }

    /** Öffentlichen Schlüssel für das Modul Dokumente hinlegen; schreibt nur bei Änderung (nach dem Zurückspielen einer Sicherung kann ein alter dort liegen). */
    public function schluesselHinlegen(): void {
        if (!@is_dir(self::eingang()) || is_link(self::eingang())) return;
        if (Bereiche::hinlegen(self::schluesselDatei(), (string)json_encode(['format' => 1, 'schluessel' => base64_encode(sodium_crypto_box_publickey($this->paar()))]))) @touch(self::schluesselDatei());
    }

    /** Umschläge abholen, zuordnen oder warten lassen. @return array{neu:int, wartend:int, verworfen:int} nur Zahlen */
    public function einsammeln(?int $jetzt = null): array {
        $o = ['neu' => 0, 'wartend' => 0, 'verworfen' => 0];
        if (!($liste = self::umschlaege())) return $o;
        $jetzt ??= time();
        foreach (array_slice($liste, 0, 50) as $f) {
            if (is_link($f) || !is_file($f) || (int)filesize($f) > self::UMSCHLAG_MAX) { if (@unlink($f)) $o['verworfen']++; continue; }
            $kennung = substr(basename($f), 13, 32);
            try { $wie = $this->sperre(fn(): string => $this->aufnehmen($kennung, (string)file_get_contents($f), $jetzt)); }
            catch (\Throwable $e) { error_log('Ausdrucke für Hausbesuche: nicht übernommen (' . $e::class . ')'); break; }          // Umschlag bleibt, nächster Versuch in einer Minute
            @unlink($f);
            if ($wie !== '') $o[$wie]++;
        }
        if ($o['verworfen'] > 0) $this->db->store('besuchsdruck.verworfen', (string)json_encode(['n' => $o['verworfen'] + self::verworfen($this->db, $jetzt), 'zeit' => $jetzt]));
        $this->schluesselHinlegen();
        $this->h->merken();
        return $o;
    }

    /** Wartende Ausdrucke von davor verschwinden in den nächsten BALD_TAGE Tagen; null = keine. */
    public static function baldAb(Fristen $f): ?int { return $f->grenze('ausdruck-wartend', time() + self::BALD_TAGE * 86400); }

    /** So viele Ausdrucke ließen sich in den letzten zwei Wochen nicht aufheben (zu groß oder zu viele wartend). */
    public static function verworfen(Database $db, ?int $jetzt = null): int {
        $d = json_decode((string)$db->setting('besuchsdruck.verworfen'), true);
        return is_array($d) && (int)($d['zeit'] ?? 0) > ($jetzt ?? time()) - self::VERWORFEN_TAGE * 86400 ? (int)($d['n'] ?? 0) : 0;
    }

    /** Ein Umschlag; '' = kennen wir schon. Läuft unter der Schreibsperre: erst die Dateien, dann die Zeile. */
    private function aufnehmen(string $kennung, string $zu, int $jetzt): string {
        if ($this->alle('SELECT 1 FROM drucke WHERE kennung = ?', [$kennung])) return '';
        $klar = strlen($zu) > SODIUM_CRYPTO_BOX_SEALBYTES ? @sodium_crypto_box_seal_open($zu, $this->paar()) : false;
        $d = is_string($klar) ? json_decode($klar, true) : null;
        $ok = is_array($d) && ($d['format'] ?? 0) === 1 && ($d['kennung'] ?? '') === $kennung && is_int($d['gedruckt'] ?? null) && is_int($d['seiten'] ?? null) && is_array($d['texte'] ?? null) && is_array($d['bilder'] ?? null);
        $gedruckt = $ok && $d['gedruckt'] > 0 && $d['gedruckt'] <= $jetzt ? $d['gedruckt'] : $jetzt;
        $fehler = $ok ? (($d['fehler'] ?? '') === '' ? '' : (in_array($d['fehler'], self::FEST, true) ? $d['fehler'] : 'unlesbar')) : 'unlesbar';
        $bilder = [];
        foreach ($ok ? array_slice(array_values($d['bilder']), 0, self::SEITEN_MAX) : [] as $b) if (($b = self::bildPruefen($b)) !== null) $bilder[] = $b;
        $seiten = $ok ? max(0, min(9999, $d['seiten'])) : 0;
        if ($fehler === '' && ($seiten < 1 || $seiten > self::SEITEN_MAX || count($bilder) !== $seiten || count($d['texte']) !== $seiten)) $fehler = 'unlesbar';
        if ($fehler !== '') $bilder = array_slice($bilder, 0, 1);
        $texte = $fehler === '' ? array_map(static fn($t): string => is_string($t) ? $t : '', array_values($d['texte'])) : [];
        $e = $fehler === '' ? self::erkennen($texte, ($d['ganz'] ?? false) === true, $gedruckt) : ['rid' => 0, 'art' => 'sonstiges', 'grund' => $fehler, 'vorschlag' => 0, 'laut' => ''];
        if ($e['rid'] === 0 && (int)$this->alle('SELECT COUNT(*) AS n FROM drucke WHERE rid = 0')[0]['n'] >= self::WARTEN_MAX) return 'verworfen';
        $ordner = $this->ordner . '/besuchsdruck';
        if (!is_dir($ordner) && !@mkdir($ordner, 0700) && !is_dir($ordner)) throw new \RuntimeException('Ordner fehlt');
        foreach ($bilder as $i => $b) {
            $datei = $ordner . '/' . $kennung . '-' . ($i + 1);
            $c = $this->geheim->encrypt($b, self::ZWECK . $kennung . ':' . ($i + 1));
            if (@file_put_contents($datei . '.neu', $c) !== strlen($c) || !@chmod($datei . '.neu', 0600) || !@rename($datei . '.neu', $datei)) { @unlink($datei . '.neu'); self::dateienWeg($ordner, $kennung); throw new \RuntimeException('Platte voll'); }
        }
        $this->tun('INSERT INTO drucke (kennung, rid, art, gedruckt, laut, seiten, groesse, grund, vorschlag, zeit) VALUES (?,CAST(? AS INTEGER),?,CAST(? AS INTEGER),?,CAST(? AS INTEGER),CAST(? AS INTEGER),?,CAST(? AS INTEGER),CAST(? AS INTEGER))',
            [$kennung, $e['rid'], $e['art'], $gedruckt, $e['laut'], $seiten, array_sum(array_map('strlen', $bilder)), $e['grund'], $e['vorschlag'], $jetzt]);
        if ($e['rid'] > 0) $this->ordnen($e['rid'], $e['art'], $jetzt);
        return $e['rid'] > 0 ? 'neu' : 'wartend';
    }

    private static function bildPruefen(mixed $b): ?string {
        $b = is_string($b) ? base64_decode($b, true) : false;
        if (!is_string($b) || self::typ($b) === '') return null;
        $m = @getimagesizefromstring($b);
        return $m && $m[0] > 0 && $m[1] > 0 && $m[0] <= self::PIXEL_MAX && $m[1] <= self::PIXEL_MAX ? $b : null;
    }
    public static function typ(string $b): string { return str_starts_with($b, "\x89PNG\r\n\x1a\n") ? 'image/png' : (str_starts_with($b, "\xff\xd8\xff") ? 'image/jpeg' : ''); }

    // ---- Erkennen -------------------------------------------------------------------------------------------------------------

    /**
     * Wem gehört der Ausdruck? Reine Rechnung auf dem Text je Seite und dem Verzeichnis. Lieber warten lassen als falsch zuordnen: rid nur, wenn genau ein Patient mit zwei
     * Merkmalen (Name, Geburtsdatum, Patientennummer) genannt ist, auf jeder Seite, und nichts auf jemand anderen deutet. Kein „ähnlicher Name“, keine Nachsicht bei Lesefehlern.
     * @param list<string> $texte @return array{rid:int, art:string, grund:string, vorschlag:int, laut:string}
     */
    public static function erkennen(array $texte, bool $ganz, int $gedruckt = 0): array {
        $o = ['rid' => 0, 'art' => self::art($texte), 'grund' => 'kein', 'vorschlag' => 0, 'laut' => self::laut($texte, $gedruckt ?: time())];
        $seiten = array_map(static fn(string $t): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', $t) ?: []), 'strlen')), $texte);
        $tage = [];
        foreach ($seiten as $zeilen) foreach ($zeilen as $z) foreach (self::tage($z) as $t) $tage[$t] = true;
        $leute = Verzeichnis::mitGeburt(array_keys($tage));
        $wer = []; $sicher = []; $schwach = []; $nummern = []; $geburten = []; $fremde = [];
        foreach ($seiten as $i => $zeilen) {
            $sicher[$i] = [];
            $ganzer = implode("\n", $zeilen);
            $hier = [];
            foreach ($zeilen as $nr => $z) foreach (self::tage($z) as $t) $hier[$t][] = $nr;
            foreach ($leute as $p) foreach ($hier[$p['geburt']] ?? [] as $nr) {
                $wie = self::nenntName($zeilen, $nr, $p);
                if ($wie === 0) continue;
                $wer[(int)$p['rid']] = $p;
                if ($wie === 2) $sicher[$i][(int)$p['rid']] = true; else $schwach[(int)$p['rid']] = true;
            }
            preg_match_all('/\bpat(?:ienten?)?[\s.\-]*(?:nr|nummer|id)\b[^\d\n]{0,10}(\d{1,12})\b/iu', $ganzer, $m);
            foreach (array_unique($m[1]) as $n) {
                $nummern[ltrim($n, '0')] = true;
                $p = Verzeichnis::nachPatientennummer($n);
                if (!$p || ($p['art'] ?? '') !== 'patient') continue;
                $name = false;
                foreach (array_keys($zeilen) as $nr) if (self::nenntName($zeilen, $nr, $p, 0) === 2) { $name = true; break; }
                if ($name || isset($hier[(string)$p['geburt']])) { $wer[(int)$p['rid']] = $p; $sicher[$i][(int)$p['rid']] = true; }
            }
            // Als Geburtsdatum beschriftet, auch zweistellig: Jedes fremde heißt, dass noch jemand im Dokument steht
            preg_match_all('/(?:\*\h*|\bgeb(?:urts-?(?:datum|dat\.?|tag)|oren|\.|\b|\.?-?dat(?:um|\.))[^\d]{0,20})(\d{1,2})\.\h?(\d{1,2})\.\h?(\d{4}|\d{2})\b/iu', $ganzer, $m, PREG_SET_ORDER);
            foreach ($m as $x) $geburten[sprintf('%02d-%02d', $x[2], $x[1]) . '|' . $x[3]] = true;
            $fremde = [...$fremde, ...self::nameMitTag($ganzer, $gedruckt ?: time())];
        }
        // Die Patientennummer entscheidet zwischen Personen mit gleichem Geburtsdatum, die dieselbe Zeile meinen können (gleicher Name, „Anna“ und „Anna Maria“).
        // Steht ein anderer voller Name da (Zwilling), sind es zwei Patienten.
        $mitNummer = array_filter($wer, static fn(array $p): bool => isset($nummern[ltrim((string)$p['nummer'], '0')]) && (string)$p['nummer'] !== '');
        if (count($mitNummer) === 1) { $ich = reset($mitNummer); $wer = array_filter($wer, static fn(array $p): bool => $p['rid'] === $ich['rid'] || $p['geburt'] !== $ich['geburt'] || !self::einName([$ich, $p])); }
        // „Müller-Beispiel“ enthält auch „Müller“: Der volle Name geht vor
        foreach (array_keys($wer) as $a) foreach ($wer as $b => $p) if ($a !== $b && isset($schwach[$a]) && !self::irgendwo($sicher, $a) && self::irgendwo($sicher, $b) && isset($wer[$a]) && $wer[$a]['geburt'] === $p['geburt'] && !array_diff(self::teile($wer[$a]), self::teile($p))) unset($wer[$a]);
        if (count($wer) !== 1) {
            if (!$wer) return ['grund' => $ganz ? 'kein' : 'text'] + $o;
            return ['grund' => count(array_unique(array_column($wer, 'geburt'))) === 1 && self::einName($wer) ? 'unsicher' : 'mehrere'] + $o;
        }
        $p = reset($wer);
        $rid = (int)$p['rid'];
        foreach (array_keys($geburten) as $g) {
            [$mt, $jahr] = explode('|', $g);
            if ($mt !== substr((string)$p['geburt'], 5) || !str_ends_with(substr((string)$p['geburt'], 0, 4), $jahr)) return ['grund' => 'mehrere'] + $o;
        }
        // Fehlt die Nummer nur im Verzeichnis und kennt sie dort sonst niemand, ist es vermutlich seine
        $offen = (string)$p['nummer'] === '' && count($nummern) === 1 && !Verzeichnis::nachPatientennummer((string)array_key_first($nummern));
        if (!$offen) foreach (array_keys($nummern) as $n) if ((string)$n !== ltrim((string)$p['nummer'], '0')) return ['grund' => 'mehrere'] + $o;
        $o['vorschlag'] = $rid;
        // „Fremd, Paul 09.09.1939“ ohne jede Beschriftung: vielleicht noch jemand
        $teile = self::teile($p);
        foreach ($fremde as [$wort, $mt, $jahr]) if (array_diff($wort, $teile) && !($mt === substr((string)$p['geburt'], 5) && str_ends_with(substr((string)$p['geburt'], 0, 4), $jahr))) return ['grund' => 'unsicher'] + $o;
        if ($offen) return ['grund' => 'unsicher'] + $o;
        if (!self::irgendwo($sicher, $rid)) return ['grund' => 'unsicher'] + $o;
        if (!$mitNummer && Verzeichnis::mehrdeutig(['nummer' => (string)$p['nummer'], 'vorname' => (string)$p['vorname'], 'nachname' => (string)$p['nachname'], 'geburtsdatum' => (string)$p['geburt']])) return ['grund' => 'unsicher', 'vorschlag' => 0] + $o;
        foreach ($sicher as $s) if (!isset($s[$rid]) && !self::zusammen($texte)) return ['grund' => 'seite'] + $o;
        if (!$ganz) return ['grund' => 'text'] + $o;
        return ['rid' => $rid, 'grund' => '', 'vorschlag' => 0] + $o;
    }

    /**
     * Zwei großgeschriebene Wörter direkt vor einem Datum, das deutlich vor dem Druck liegt: So steht oft ein Patient da. Impfungen und Überschriften zählen nicht.
     * @return list<array{list<string>, string, string}> Wörter wie teile(), MM-TT, Jahr (zwei- oder vierstellig)
     */
    private static function nameMitTag(string $seite, int $gedruckt): array {
        preg_match_all('/(?<![\p{L}\d])(\p{Lu}[\p{L}\'’\-]+)(?:\h*,\h*|\h+)(\p{Lu}[\p{L}\'’\-]+)(?:(?<=\p{L})\h*,?\h*\(?\h*|\h*\R\h*)(\d{1,2})\.\h?(\d{1,2})\.\h?(\d{4}|\d{2})(?!\d)/u', $seite, $m, PREG_SET_ORDER);
        $o = [];
        foreach ($m as $x) {
            $jahr = strlen($x[5]) === 4 ? (int)$x[5] : (2000 + (int)$x[5] <= (int)date('Y', $gedruckt) ? 2000 : 1900) + (int)$x[5];
            if (!checkdate((int)$x[4], (int)$x[3], $jahr) || mktime(12, 0, 0, (int)$x[4], (int)$x[3], $jahr) > $gedruckt - 30 * 86400) continue;
            if (str_contains($x[0], "\n") && !preg_match('/^\H+,/u', $x[0])) continue;          // über das Zeilenende nur „Nachname, Vorname“
            foreach ([$x[1], $x[2]] as $wort) foreach (self::KEIN_NAME as $w) if (str_ends_with($w, '-') ? str_starts_with(mb_strtolower($wort), substr($w, 0, -1)) : explode('-', mb_strtolower($wort))[0] === $w) continue 3;
            $o[] = [Verzeichnis::namensTeile($x[2], $x[1]), sprintf('%02d-%02d', $x[4], $x[3]), $x[5]];
        }
        return $o;
    }

    private static function irgendwo(array $sicher, int $rid): bool { foreach ($sicher as $s) if (isset($s[$rid])) return true; return false; }
    private static function teile(array $p): array { return array_values(array_unique(Verzeichnis::namensTeile((string)$p['vorname'], (string)$p['nachname']))); }

    /** Meinen alle dieselbe Zeile, weil ein Name im anderen steckt („Anna“ und „Anna Maria“)? */
    private static function einName(array $wer): bool {
        $t = array_map(self::teile(...), array_values($wer));
        usort($t, static fn(array $a, array $b): int => count($a) <=> count($b));
        for ($i = 1; $i < count($t); $i++) if (array_diff($t[$i - 1], $t[$i])) return false;
        return true;
    }

    /** @return list<string> JJJJ-MM-TT, nur mit vierstelligem Jahr */
    private static function tage(string $z): array {
        preg_match_all('/(?<![\d.])(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})(?!\d)/u', $z, $m, PREG_SET_ORDER);
        $o = [];
        foreach ($m as $x) if (checkdate((int)$x[2], (int)$x[1], (int)$x[3])) $o[] = sprintf('%04d-%02d-%02d', $x[3], $x[2], $x[1]);
        return array_values(array_unique($o));
    }

    /**
     * Steht der ganze Name in einer Zeile oder zwei aufeinanderfolgenden, höchstens $weit Zeilen neben Zeile $nr? 0 = nein, 2 = ja,
     * 1 = nur mit einem fremden Wort am Bindestrich („Müller-Beispiel“ statt „Müller“).
     */
    private static function nenntName(array $zeilen, int $nr, array $p, int $weit = 2): int {
        $teile = self::teile($p);
        if (count($teile) < 2 || min(array_map('strlen', $teile)) < 2) return 0;
        $beste = 0;
        for ($i = max(0, $nr - $weit); $i <= min(count($zeilen) - 1, $nr + $weit); $i++) foreach ([1, 2] as $n) {
            if ($i + $n - 1 > min(count($zeilen) - 1, $nr + max(1, $weit))) continue;
            preg_match_all('/[a-z0-9]+(?:-[a-z0-9]+)*/', Verzeichnis::suchname(implode(' ', array_slice($zeilen, $i, $n)), ''), $m);
            $rein = $auch = [];
            foreach ($m[0] as $wort) {
                $x = explode('-', $wort);
                $auch = [...$auch, ...$x];
                if (!array_diff($x, $teile) || !array_intersect($x, $teile)) $rein = [...$rein, ...$x];
            }
            if (!array_diff($teile, $rein)) return 2;
            if (!array_diff($teile, $auch)) $beste = 1;
        }
        return $beste;
    }

    /** Tragen alle Seiten lückenlos „Seite n von m“ mit der richtigen Zahl? Dann gehören sie zusammen, auch wenn nur die erste den Patienten nennt. */
    private static function zusammen(array $texte): bool {
        foreach (array_values($texte) as $i => $t) {
            if (preg_match_all('/\bSeite\s*:?\s*(\d{1,2})\s*(?:von|\/)\s*(\d{1,2})\b/iu', $t, $m, PREG_SET_ORDER) < 1) return false;
            foreach ($m as $x) if ((int)$x[1] !== $i + 1 || (int)$x[2] !== count($texte)) return false;
        }
        return count($texte) > 1;
    }

    private static function art(array $texte): string {
        $kopf = '';
        foreach ($texte as $t) $kopf .= implode("\n", array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/u', $t) ?: []), 'strlen')), 0, 12)) . "\n";
        // Die erste Zeile, die etwas sagt, ist der Titel; nennt sie beides, bleibt es offen
        foreach (explode("\n", $kopf) as $z) {
            $plan = preg_match('/\b(?:bundes)?medika(?:tion|ment)\p{L}*(?:plan|liste|übersicht)\b|\b(?:dauer|haus)medikation\b|^(?:aktuelle\h+)?medikation\h*:?$/iu', $z) === 1;
            $impf = preg_match('/\bimpf/iu', $z) === 1;
            if ($plan || $impf) return $plan && $impf ? 'sonstiges' : ($plan ? 'plan' : 'impfung');
        }
        return 'sonstiges';
    }

    /** Nennt der Ausdruck selbst ein Druckdatum, das älter ist als der Druck (eine alte PDF noch einmal gedruckt)? JJJJ-MM-TT oder ''. */
    private static function laut(array $texte, int $gedruckt): string {
        foreach ($texte as $t) if (preg_match('/\b(?:(?:aus)?gedruckt\s+am|erstellt\s+am|stand)\b[^\d\n]{0,10}(\d{1,2}\.\s?\d{1,2}\.\s?\d{4})/iu', $t, $m) && ($d = self::tage($m[1]))) return $d[0] < date('Y-m-d', $gedruckt) ? $d[0] : '';
        return '';
    }

    // ---- Lesen ----------------------------------------------------------------------------------------------------------------

    /** @return ?array Zeile; null = gibt es nicht (mehr) */
    /** Wann verschwindet der Ausdruck nach dieser Frist? null = nicht von selbst. */
    public function endet(string $frist, int $seit): ?int { return $this->h->fristen()->endet($frist, $seit); }

    public function eins(string $kennung): ?array { return preg_match('/^[0-9a-f]{32}$/D', $kennung) ? ($this->alle('SELECT * FROM drucke WHERE kennung = ?', [$kennung])[0] ?? null) : null; }
    /** Noch keinem Patienten zugeordnet, neueste zuerst. */
    public function wartend(): array { return $this->alle('SELECT * FROM drucke WHERE rid = 0 ORDER BY gedruckt DESC, rowid DESC'); }

    /** Ausdrucke eines Patienten je Art, der geltende zuerst, in der Reihenfolge der Arten. @return array<string, list<array>> */
    public function fuer(int $rid): array {
        $o = [];
        if ($rid > 0) foreach ($this->alle('SELECT * FROM drucke WHERE rid = CAST(? AS INTEGER) ORDER BY ersetzt > 0, gedruckt DESC, rowid DESC', [$rid]) as $z) $o[$z['art']][] = $z;
        return array_filter(array_replace(array_fill_keys(array_keys(self::ARTEN), []), $o));
    }

    /** Was gezeigt wird: je Art der geltende mit seinem vorigen, bei „Sonstiges“ jeder. @return list<array{array, ?array}> */
    public function gueltig(int $rid): array {
        $o = [];
        foreach ($this->fuer($rid) as $l) foreach ($l as $i => $z) if ((int)$z['ersetzt'] === 0) $o[] = [$z, (int)($l[$i + 1]['ersetzt'] ?? 0) > 0 ? $l[$i + 1] : null];
        return $o;
    }

    /** Geltende Ausdrucke mehrerer Patienten (für die Tour am Handy). @return array<int, list<array>> */
    public function geltende(array $rids): array {
        $o = [];
        foreach (array_unique($rids) as $rid) $o[$rid] = array_column($this->gueltig((int)$rid), 0);
        return $o;
    }

    /** So viele Seiten lassen sich ansehen (bei zu langen und zu großen nur die erste). */
    public function ansehbar(array $z): int {
        $n = in_array($z['grund'], self::FEST, true) ? 1 : (int)$z['seiten'];
        for ($i = 1; $i <= $n; $i++) if (!is_file($this->ordner . '/besuchsdruck/' . $z['kennung'] . '-' . $i)) return $i - 1;
        return $n;
    }

    /** Seitenbild (PNG oder JPEG); null = fehlt. */
    public function bild(string $kennung, int $seite): ?string {
        if (!preg_match('/^[0-9a-f]{32}$/D', $kennung) || $seite < 1 || $seite > self::SEITEN_MAX) return null;
        $c = @file_get_contents($this->ordner . '/besuchsdruck/' . $kennung . '-' . $seite);
        if (!is_string($c)) return null;
        try { $b = $this->geheim->decrypt($c, self::ZWECK . $kennung . ':' . $seite); } catch (\Throwable) { return null; }
        return self::typ($b) !== '' ? $b : null;
    }

    /** Älter als drei Monate? Es zählt das ältere aus Druck und dem Datum, das im Ausdruck steht. */
    public static function alt(array $z, ?int $jetzt = null): bool {
        $tag = date('Y-m-d', (int)$z['gedruckt']);
        if ($z['laut'] !== '' && $z['laut'] < $tag) $tag = $z['laut'];
        return $tag < (new \DateTimeImmutable('@' . ($jetzt ?? time())))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('-' . self::ALT_MONATE . ' months')->format('Y-m-d');
    }

    // ---- Zuordnen, lösen, löschen ---------------------------------------------------------------------------------------------

    /** $war = Patient, bei dem die Seite den Ausdruck gezeigt hat (0 = wartete); stimmt das nicht mehr, geschieht nichts. null = nicht prüfen. */
    private function zeile(string $kennung, ?int $war = null): array {
        $z = $this->eins($kennung) ?? throw new \InvalidArgumentException('Diesen Ausdruck gibt es nicht mehr.');
        if ($war !== null && (int)$z['rid'] !== $war) throw new \InvalidArgumentException($war === 0 ? 'Dieser Ausdruck wurde inzwischen einem Patienten zugeordnet. Bitte dort ansehen.' : 'Dieser Ausdruck gehört inzwischen nicht mehr zu diesem Patienten. Bitte neu ansehen.');
        return $z;
    }

    /** Der zuletzt gedruckte gilt; alle anderen dieser Art sind ersetzt, seit jetzt oder seit damals. „Sonstiges“ ersetzt sich nie. Läuft in der Sperre des Aufrufers. */
    private function ordnen(int $rid, string $art, int $jetzt): void {
        if ($rid < 1) return;
        foreach ($this->alle('SELECT kennung, ersetzt FROM drucke WHERE rid = CAST(? AS INTEGER) AND art = ? ORDER BY gedruckt DESC, rowid DESC', [$rid, $art]) as $i => $z) {
            $neu = $i === 0 || $art === 'sonstiges' ? 0 : ((int)$z['ersetzt'] ?: $jetzt);
            if ($neu !== (int)$z['ersetzt']) $this->tun('UPDATE drucke SET ersetzt = CAST(? AS INTEGER) WHERE kennung = ?', [$neu, $z['kennung']]);
        }
    }

    private static function artPruefen(string $art): string { return isset(self::ARTEN[$art]) ? $art : throw new \InvalidArgumentException('Bitte die Art wählen.'); }

    /** Einem Patienten zuordnen, auch umhängen. $war siehe zeile(). @return string Meldung, nie mit Namen */
    public function zuordnen(string $kennung, int $rid, string $art, string $wer, ?int $jetzt = null, ?int $war = null): string {
        $jetzt ??= time();
        self::artPruefen($art);
        if ($rid < 1 || (Verzeichnis::eintrag($rid)['art'] ?? '') !== 'patient') throw new \InvalidArgumentException('Bitte zuerst den Patienten wählen.');
        $text = $this->sperre(function () use ($kennung, $rid, $art, $wer, $jetzt, $war): string {
            $z = $this->zeile($kennung, $war);
            if (in_array($z['grund'], self::FEST, true) || (int)$z['seiten'] < 1) throw new \InvalidArgumentException('Dieser Ausdruck ist unvollständig. Bitte neu drucken.');
            if ($this->ansehbar($z) < (int)$z['seiten']) throw new \InvalidArgumentException('Der Ausdruck fehlt. Bitte neu drucken.');
            $this->tun("UPDATE drucke SET rid = CAST(? AS INTEGER), art = ?, grund = '', vorschlag = 0, ersetzt = 0, besucht = 0, wer = ?, zeit = CAST(? AS INTEGER) WHERE kennung = ?", [$rid, $art, mb_substr($wer, 0, 80), $jetzt, $kennung]);
            $this->ordnen((int)$z['rid'], (string)$z['art'], $jetzt);
            $this->ordnen($rid, $art, $jetzt);
            if ((int)$this->zeile($kennung)['ersetzt'] === 0) return 'Zugeordnet.';
            return 'Zugeordnet. Der Ausdruck vom ' . date('d.m.Y', (int)$this->fuer($rid)[$art][0]['gedruckt']) . ' ist neuer und gilt weiter.';
        });
        $this->h->merken();
        return $text;
    }

    public function artSetzen(string $kennung, string $art, ?int $jetzt = null, ?int $war = null): string {
        self::artPruefen($art);
        $this->sperre(function () use ($kennung, $art, $jetzt, $war): void {
            $z = $this->zeile($kennung, $war);
            $this->tun('UPDATE drucke SET art = ?, ersetzt = 0 WHERE kennung = ?', [$art, $kennung]);
            $this->ordnen((int)$z['rid'], (string)$z['art'], $jetzt ?? time());
            $this->ordnen((int)$z['rid'], $art, $jetzt ?? time());
        });
        return 'Geändert.';
    }

    /** Gehört nicht zu diesem Patienten: wartet wieder, der vorige gilt von selbst. */
    public function loesen(string $kennung, ?int $jetzt = null, ?int $war = null): string {
        $jetzt ??= time();
        $vorig = $this->sperre(function () use ($kennung, $jetzt, $war): bool {
            $z = $this->zeile($kennung, $war);
            if ((int)$z['rid'] === 0) throw new \InvalidArgumentException('Dieser Ausdruck ist keinem Patienten zugeordnet.');
            $this->tun("UPDATE drucke SET rid = 0, grund = 'geloest', vorschlag = 0, ersetzt = 0, besucht = 0, wer = '', zeit = CAST(? AS INTEGER) WHERE kennung = ?", [$jetzt, $kennung]);
            $this->ordnen((int)$z['rid'], (string)$z['art'], $jetzt);
            return (int)$z['ersetzt'] === 0 && $z['art'] !== 'sonstiges' && isset($this->fuer((int)$z['rid'])[$z['art']]);
        });
        $this->h->merken();
        return $vorig ? 'Zuordnung gelöst. Der vorige Ausdruck gilt wieder.' : 'Zuordnung gelöst.';
    }

    /** Löschen. Beim geltenden gehen die vorigen derselben Art mit: Sonst käme unbemerkt ein älterer Plan zurück. */
    public function loeschen(string $kennung, ?int $war = null): string {
        $weg = $this->sperre(function () use ($kennung, $war): array {
            $z = $this->zeile($kennung, $war);
            $weg = (int)$z['rid'] > 0 && (int)$z['ersetzt'] === 0 && $z['art'] !== 'sonstiges' ? array_column($this->alle('SELECT kennung FROM drucke WHERE rid = CAST(? AS INTEGER) AND art = ?', [$z['rid'], $z['art']]), 'kennung') : [$kennung];
            foreach ($weg as $k) $this->tun('DELETE FROM drucke WHERE kennung = ?', [$k]);
            return $weg;
        });
        foreach ($weg as $k) self::dateienWeg($this->ordner . '/besuchsdruck', $k);
        $this->h->merken();
        return 'Gelöscht.';
    }

    // ---- Fristen --------------------------------------------------------------------------------------------------------------

    private static function dateienWeg(string $ordner, string $kennung): void {
        if (preg_match('/^[0-9a-f]{32}$/D', $kennung)) foreach (glob($ordner . '/' . $kennung . '-*') ?: [] as $f) @unlink($f);
    }

    /** Letzten Hausbesuch am Ausdruck festhalten, bevor der Besuch gelöscht wird: Daraus rechnet die Frist. $rid 0 = alle. */
    public static function besuchtNachtragen(\PDO $pdo, int $besuch = 0): void {
        $wann = "SELECT MAX(CASE WHEN b.besucht > 0 THEN b.besucht ELSE b.erledigt END) FROM besuche b WHERE b.rid = drucke.rid AND b.stand = 'erledigt'";
        $pdo->exec("UPDATE drucke SET besucht = MAX(besucht, COALESCE(($wann), 0)) WHERE rid > 0" . ($besuch > 0 ? " AND rid = (SELECT rid FROM besuche WHERE id = $besuch)" : ''));
    }

    /**
     * Nach den Fristen „ausdruck“, „ausdruck-ersetzt“ und „ausdruck-wartend“ löschen (null = nichts). Der geltende bleibt, bis so lange weder gedruckt noch besucht wurde und kein Besuch
     * offen ist (auch keine Routine). Bei „Sonstiges“ hält ein Besuch nur den neuesten; ältere gehen nach derselben Frist ab ihrem Druck, sonst wüchse der Stapel ohne Ende. Ist das Verzeichnis leer oder nicht lesbar, wird wegen fehlender Patienten nichts gelöscht. @return int Anzahl
     */
    public static function aufraeumen(\PDO $pdo, string $ordner, Fristen $f, int $jetzt): int {
        $weg = [];
        foreach (['ausdruck-wartend' => 'rid = 0 AND zeit < CAST(:g AS INTEGER)', 'ausdruck-ersetzt' => 'rid > 0 AND ersetzt > 0 AND ersetzt < CAST(:g AS INTEGER)',
            'ausdruck' => "rid > 0 AND ersetzt = 0 AND ((MAX(gedruckt, besucht) < CAST(:g AS INTEGER) AND NOT EXISTS (SELECT 1 FROM besuche b WHERE b.rid = drucke.rid AND b.stand = 'offen'))
                OR (art = 'sonstiges' AND gedruckt < CAST(:g AS INTEGER) AND EXISTS (SELECT 1 FROM drucke d WHERE d.rid = drucke.rid AND d.art = 'sonstiges' AND (d.gedruckt > drucke.gedruckt OR (d.gedruckt = drucke.gedruckt AND d.rowid > drucke.rowid)))))"] as $name => $wo) {
            if (($grenze = $f->grenze($name, $jetzt)) === null) continue;
            $st = $pdo->prepare('SELECT kennung FROM drucke WHERE ' . $wo);
            $st->execute(['g' => $grenze]);
            array_push($weg, ...$st->fetchAll(\PDO::FETCH_COLUMN));
        }
        if ((Verzeichnis::stand()['patienten'] ?? 0) > 0) foreach ($pdo->query('SELECT DISTINCT rid FROM drucke WHERE rid > 0')->fetchAll(\PDO::FETCH_COLUMN) as $rid) {
            if ((Verzeichnis::eintrag((int)$rid)['art'] ?? '') === 'patient') continue;
            $weg = [...$weg, ...$pdo->query('SELECT kennung FROM drucke WHERE rid = ' . (int)$rid)->fetchAll(\PDO::FETCH_COLUMN)];
        }
        $st = $pdo->prepare('DELETE FROM drucke WHERE kennung = ?');
        foreach ($weg = array_unique($weg) as $k) { $st->execute([$k]); self::dateienWeg($ordner . '/besuchsdruck', (string)$k); }
        // Dateien ohne Zeile (Abbruch zwischen den Schritten, zurückgespielte Sicherung)
        $da = array_flip($pdo->query('SELECT kennung FROM drucke')->fetchAll(\PDO::FETCH_COLUMN));
        foreach (glob($ordner . '/besuchsdruck/*') ?: [] as $f) if (!isset($da[substr(basename($f), 0, 32)]) && (int)@filemtime($f) < $jetzt - 3600) @unlink($f);
        return count($weg);
    }

    /** Alles löschen (das Verzeichnis wurde geleert). */
    public static function leeren(\PDO $pdo, string $ordner): void {
        $pdo->exec('DELETE FROM drucke');
        foreach (glob($ordner . '/besuchsdruck/*') ?: [] as $f) @unlink($f);
    }
}
