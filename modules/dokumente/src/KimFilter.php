<?php
declare(strict_types=1);
namespace PraxisherzDokumente;

/**
 * KIM-Filter: T2med ruft seine KIM-Nachrichten über den Praxisherz-Server ab (Dienst lib/kimfilter.py). Was die gewählte Stufe nennt und Praxisherz als
 * Dokument übernimmt, sieht T2med dann nicht mehr; alles andere kommt unverändert an. Ab Werk aus.
 *
 * Diese Klasse hält die Einstellung (Wert „kimfilter“), erzeugt daraus <daten>/kimfilter.json für den Dienst (nie mit Passwörtern; fehlt die Datei,
 * beendet er sich) und liest seinen Stand aus /run/praxisherz/dokumente/kimfilter.json. Der Dienst schreibt selbst nur in die Tabelle kim_frei:
 * Einmal an T2med gegeben, gehört eine Nachricht T2med, der Abruf übernimmt sie nicht mehr (Post::abrufen).
 *
 * „An T2med geben“: Solange T2med über den Filter abruft, bleibt Übernommenes BEHALTEN Tage im KIM-Postfach, für T2med verborgen, und lässt sich bis dahin
 * doch noch freigeben (freigeben, zurueck). Ohne den Filter bekäme T2med all das noch einmal. Deshalb löscht der Abruf es sofort, wenn der Filter ausgeht,
 * auf „Durchreichen“ wechselt oder T2med nicht mehr kommt (auch nach dem Zurückspielen einer alten Sicherung), und bis es weg ist, verbirgt der Dienst es
 * weiter (raeumt). Ein Sicherungshalt ist unnötig: An Patienten geht nichts hinaus, gelöscht wird nur, was derselbe Datenstand als übernommen führt, und
 * alles andere im Postfach holt der Abruf einfach noch einmal.
 * In Hinweise und Protokoll kommen nur Zahlen, nie Adressen, Absender oder Betreff.
 */
final class KimFilter {
    public const STUFEN = ['durchreichen' => 'Nur durchreichen zum Testen', 'briefe' => 'Arztbriefe nur an Praxisherz', 'alles' => 'Arztbriefe und freie KIM-Mails nur an Praxisherz'];
    public const PORT = 11995;              // POP3 für T2med (module.toml, [[firewall]])
    public const PORT_SMTP = 11465;         // Durchreiche zum Senden, nur mit eingetragenem SMTP-Port des Clientmoduls
    public const BASIS = '/verwaltung/verbindungen?v=kim#kim-filter';   // dort zeigt ihn die Basis
    public const QUELLEN_MAX = 20;
    public const BEHALTEN = 3;              // Tage, die Übernommenes im KIM-Postfach bleibt, solange T2med über den Filter abruft
    public const STILL = 24;                // Stunden ohne Abruf durch T2med, geschlossene Tage zählen nicht
    private const GESCHEITERT = 1800;       // so lange darf jede Sitzung von T2med scheitern, bevor ein Hinweis erscheint
    public const WARTEN_AB = 7;             // so viele Versuche (alle 10 Minuten) = länger als eine Stunde nicht entschlüsselt
    private const FEHLT_AB = 300;           // so lange darf der Dienst fehlen (Neustart, Update), bevor ein Hinweis erscheint
    public const OHNE_SENDEN = 'T2med holt und sendet KIM über dieselbe Verbindung. Tragen Sie zuerst oben beim KIM-Konto unter „Senden per KIM“ den SMTP-Port des Clientmoduls ein.';
    private const LEER = ['an' => false, 'modus' => 'durchreichen', 'quellen' => []];

    /** Für Tests: Ordner der offenen Anschlüsse (sonst /proc/net). */
    public static string $proc = '/proc/net';

    // ---- Einstellung -----------------------------------------------------------------------------------------------
    /** @return array{an:bool,modus:string,quellen:list<string>} */
    public static function laden(): array {
        $w = json_decode(Speicher::wert('kimfilter', ''), true);
        if (!is_array($w)) return self::LEER;
        return ['an' => ($w['an'] ?? false) === true, 'modus' => isset(self::STUFEN[$w['modus'] ?? '']) ? $w['modus'] : 'durchreichen',
            'quellen' => array_values(array_filter(array_map(self::ip(...), (array)($w['quellen'] ?? [])), 'strlen'))];
    }

    /** Kann T2med über Praxisherz auch senden? T2med kennt nur eine Verbindung für Abholen und Senden, deshalb gibt es den Filter nur mit beidem. */
    public static function sendet(): bool { return array_filter(self::konten(), static fn(array $p): bool => (int)$p['smtp_port'] > 0) !== []; }

    public static function an(): bool { return self::laden()['an']; }

    /** Hält der Filter etwas zurück? Beim reinen Durchreichen sieht T2med alles wie ohne ihn. */
    public static function haelt(): bool { $e = self::laden(); return $e['an'] && $e['modus'] !== 'durchreichen'; }

    /** Prüfwert der gezeigten Einstellung: Wer eine ältere Seite offen hat, überschreibt nichts. */
    public static function marke(): string { return substr(hash('sha256', (string)json_encode(self::laden())), 0, 16); }

    /** Eine einzelne Adresse in einheitlicher Schreibweise, '' = keine, die ein Rechner im Praxisnetz haben kann. */
    private static function ip(mixed $roh): string {
        $b = is_string($roh) ? @inet_pton(trim($roh)) : false;
        if ($b === false) return '';
        if (strlen($b) === 16 && str_starts_with($b, str_repeat("\0", 10) . "\xff\xff")) $b = substr($b, 12);      // ::ffff:192.0.2.20
        $unbrauchbar = strlen($b) === 4 ? in_array(ord($b[0]), [0, 127], true) || ord($b[0]) >= 224 : ord($b[0]) === 0xff || in_array($b, [str_repeat("\0", 16), str_repeat("\0", 15) . "\1"], true);
        return $unbrauchbar ? '' : (string)inet_ntop($b);
    }

    /** @return list<array> KIM-Postfächer, die Praxisherz abruft */
    private static function konten(): array { return array_values(array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'kim' && $p['an'])); }

    public static function speichern(array $f): void {
        if (!hash_equals(self::marke(), is_string($f['marke'] ?? null) ? $f['marke'] : '')) throw new \InvalidArgumentException('Der KIM-Filter wurde inzwischen geändert. Bitte prüfen und noch einmal speichern.');
        $modus = is_string($f['modus'] ?? null) ? $f['modus'] : '';
        if (!isset(self::STUFEN[$modus])) throw new \InvalidArgumentException('Bitte eine Stufe wählen.');
        $quellen = [];
        foreach (preg_split('/[\s,;]+/', is_string($f['quellen'] ?? null) ? $f['quellen'] : '', -1, PREG_SPLIT_NO_EMPTY) ?: [] as $roh) {
            $ip = self::ip($roh);
            if ($ip === '') throw new \InvalidArgumentException('„' . mb_substr($roh, 0, 60) . '“ ist keine IP-Adresse eines Rechners. Beispiel: 192.0.2.20');
            $quellen[$ip] = $ip;
        }
        if (count($quellen) > self::QUELLEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::QUELLEN_MAX . ' T2med-Rechner.');
        $an = !empty($f['an']);
        if ($an) self::pruefen($modus);
        self::ablegen(['an' => $an, 'modus' => $modus, 'quellen' => array_values($quellen)]);
    }

    /** Geht diese Stufe mit den Postfächern, wie sie jetzt eingestellt sind? */
    private static function pruefen(string $modus): void {
        $konten = self::konten();
        if (!$konten) throw new \InvalidArgumentException('Der KIM-Filter braucht ein eingeschaltetes KIM-Postfach (Einrichtung → Verbindungen → KIM).');
        if (!self::sendet()) throw new \InvalidArgumentException(self::OHNE_SENDEN);
        if ($modus !== 'durchreichen' && array_filter($konten, static fn(array $p): bool => !$p['loeschen'])) throw new \InvalidArgumentException(
            'Für diese Stufe muss am KIM-Postfach „Befunde nach der Übernahme im KIM-Postfach löschen“ eingeschaltet sein. Sonst füllt sich das Postfach.');
    }

    /** „Diesen Rechner zulassen“: die zuletzt abgewiesene Adresse aufnehmen. */
    public static function zulassen(string $adresse): void {
        $ip = self::ip($adresse);
        if ($ip === '') throw new \InvalidArgumentException('Die Adresse ist ungültig.');
        $e = self::laden();
        if (in_array($ip, $e['quellen'], true)) return;
        if (count($e['quellen']) >= self::QUELLEN_MAX) throw new \InvalidArgumentException('Höchstens ' . self::QUELLEN_MAX . ' T2med-Rechner.');
        $e['quellen'][] = $ip;
        self::ablegen($e);
    }

    private static function ablegen(array $e): void {
        $vor = self::haelt();
        Speicher::setzen('kimfilter', (string)json_encode($e));
        if (self::haelt()) { if (self::raeumt()) Speicher::setzen('kimfilter_raeumen', ''); }
        elseif ($vor && self::rest() > 0) Speicher::setzen('kimfilter_raeumen', '1');
        self::dateiSchreiben();
    }

    /** Hält der Filter nichts mehr zurück, liegt aber noch Übernommenes im Postfach? Bis es gelöscht ist, läuft der Dienst weiter und verbirgt es. */
    public static function raeumt(): bool { return Speicher::wert('kimfilter_raeumen', '') === '1'; }

    /** Wie viele übernommene Nachrichten noch im KIM-Postfach liegen (ohne die für T2med freigegebenen); '' = alle Postfächer. */
    public static function rest(string $id = ''): int {
        $s = Speicher::pdo()->prepare("SELECT COUNT(*) FROM post_gesehen g WHERE stand = 'ok' AND postfach = ? AND NOT EXISTS (SELECT 1 FROM kim_frei f WHERE f.postfach = g.postfach AND f.kennung = g.kennung)");
        $n = 0;
        foreach ($id !== '' ? [$id] : array_column(array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'kim'), 'id') as $p) { $s->execute([$p]); $n += (int)$s->fetchColumn(); }
        return $n;
    }

    /** Bleibt Übernommenes dieses Postfachs noch liegen? Nur, wenn der Filter zurückhält und T2med wirklich über ihn abruft. */
    public static function behaelt(string $id): bool { return self::haelt() && ($t = self::zuletzt($id)) > 0 && self::stunden($t, time()) < self::STILL; }

    /** Was der Abruf jetzt löschen soll. @param list<string> $ok vollständig übernommen @return list<string> */
    public static function faellig(string $id, array $ok): array {
        if (!$ok || !self::behaelt($id)) return $ok;
        $s = Speicher::pdo()->prepare("SELECT kennung FROM post_gesehen WHERE postfach = ? AND stand = 'ok' AND zeit > ?");
        $s->execute([$id, time() - self::BEHALTEN * 86400]);
        return array_values(array_diff($ok, $s->fetchAll(\PDO::FETCH_COLUMN)));
    }

    // ---- Auftrag an den Dienst -------------------------------------------------------------------------------------
    public static function datei(): string { return Speicher::$data . '/kimfilter.json'; }

    /** kimfilter.json an Einstellung und Zugänge der Basis angleichen (nur bei Änderung). Ohne Filter oder ohne KIM-Postfach gibt es sie nicht. */
    private static function dateiSchreiben(): void {
        $e = self::laden();
        $raeumt = self::raeumt();
        // Ausgeschaltetes Postfach mit Übernommenem darin: weiter nennen, sonst bekäme T2med es als unbekanntes Konto noch einmal
        $konten = $e['an'] || $raeumt ? array_values(array_filter(Post::alle(), static fn(array $p): bool => $p['art'] === 'kim' && ($p['an'] || self::rest($p['id']) > 0))) : [];
        $datei = self::datei();
        if (!$konten) {
            foreach ([$datei, self::fehltDatei()] as $weg) if (is_file($weg)) @unlink($weg);
            return;
        }
        $neu = (string)json_encode(['format' => 1, 'modus' => $raeumt ? 'durchreichen' : $e['modus'], 'quellen' => $e['quellen'], 'konten' => array_map(static fn(array $p): array => ['id' => $p['id'], 'adresse' => mb_strtolower(trim((string)$p['adresse'])),
            'host' => (string)$p['host'], 'port' => (int)$p['port'], 'sicher' => (string)$p['sicher'], 'abdruck' => (string)$p['abdruck'], 'smtp_port' => (int)$p['smtp_port'], 'sperre' => Post::sperrdatei((string)$p['adresse'])]
            + (($raeumt || !$p['an']) && self::rest($p['id']) > 0 ? ['rest' => true] : []) + ($p['an'] ? [] : ['modus' => 'durchreichen']), $konten)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_file($datei) && @file_get_contents($datei) === $neu) return;
        $um = umask(0077);
        $tmp = $datei . '.' . bin2hex(random_bytes(4));         // Oberfläche und Dienst können zugleich schreiben
        $ok = @file_put_contents($tmp, $neu) === strlen($neu) && rename($tmp, $datei);
        umask($um);
        if (!$ok) { @unlink($tmp); throw new \RuntimeException('Die Einstellung des KIM-Filters ließ sich nicht speichern.'); }
    }

    /** Jede Minute und beim Öffnen der Einstellungen (Post::abgleichen). */
    public static function abgleichen(): void {
        if (self::raeumt() && self::rest() === 0) Speicher::setzen('kimfilter_raeumen', '');
        self::dateiSchreiben();
        if (!self::an()) return;
        // Letzter gelungener Abruf durch T2med über einen Neustart hinweg, höchstens einmal je Stunde gespeichert
        $alt = self::gemerkt();
        $neu = array_intersect_key($alt, array_flip(array_column(self::konten(), 'id')));
        foreach (self::stand()['zuletzt'] as $id => $z) if ($z['gut'] - ($neu[$id] ?? 0) >= 3600) $neu[$id] = $z['gut'];
        if ($neu !== $alt) Speicher::setzen('kimfilter_zuletzt', (string)json_encode((object)$neu));
    }

    // ---- Stand des Dienstes ----------------------------------------------------------------------------------------
    private static function standDatei(): string {
        $o = getenv('PRAXISHERZ_FLUECHTIG') ?: (str_starts_with(Speicher::$data, '/var/lib/praxisherz/') ? '/run/praxisherz' : '');
        return $o === '' ? '' : $o . '/' . basename(Speicher::$data) . '/kimfilter.json';
    }

    /** @return array{laeuft_seit:int,abdruck:string,zuletzt:array<string,array>,abgewiesen:?array,unbekanntes_konto:int,smtp:int,handschlag:?array{grund:string,zeit:int},dienst:?array{name:string,zeit:int}} */
    public static function stand(): array {
        $d = self::standDatei();
        $s = $d !== '' && is_file($d) ? json_decode((string)@file_get_contents($d, false, null, 0, 65536), true) : null;
        $s = is_array($s) ? $s : [];
        $zahl = static fn(mixed $x): int => is_int($x) || is_float($x) ? max(0, (int)$x) : 0;
        $zuletzt = [];
        foreach (is_array($s['zuletzt'] ?? null) ? $s['zuletzt'] : [] as $id => $z) if (is_array($z) && preg_match('/^[0-9a-f]{8}$/D', (string)$id)) $zuletzt[(string)$id] = ['zeit' => $zahl($z['zeit'] ?? 0), 'gut' => $zahl($z['gut'] ?? (empty($z['ok']) ? 0 : $z['zeit'] ?? 0)), 'seit' => empty($z['ok']) ? $zahl($z['seit'] ?? 0) : 0,
            'gezeigt' => $zahl($z['gezeigt'] ?? 0), 'verborgen' => $zahl($z['verborgen'] ?? 0), 'probe' => !empty($z['probe']), 'ok' => !empty($z['ok']), 'meldung' => mb_substr(is_string($z['meldung'] ?? null) ? $z['meldung'] : '', 0, 200)];
        $ab = is_array($s['abgewiesen'] ?? null) ? ['adresse' => self::ip($s['abgewiesen']['adresse'] ?? ''), 'zeit' => $zahl($s['abgewiesen']['zeit'] ?? 0)] : null;
        $abdruck = strtolower(str_replace(':', '', is_string($s['abdruck'] ?? null) ? $s['abdruck'] : ''));
        return ['laeuft_seit' => $zahl($s['laeuft_seit'] ?? 0), 'abdruck' => preg_match('/^[0-9a-f]{64}$/D', $abdruck) ? $abdruck : '', 'zuletzt' => $zuletzt,
            'abgewiesen' => $ab && $ab['adresse'] !== '' ? $ab : null, 'unbekanntes_konto' => $zahl($s['unbekanntes_konto'] ?? 0), 'smtp' => $zahl($s['smtp'] ?? 0),
            'handschlag' => is_array($h = $s['handschlag'] ?? null) && $zahl($h['zeit'] ?? 0) > 0 ? ['grund' => is_string($h['grund'] ?? null) ? $h['grund'] : '', 'zeit' => $zahl($h['zeit'])] : null,
            'dienst' => is_array($n = $s['dienst'] ?? null) && $zahl($n['zeit'] ?? 0) > 0 ? ['name' => is_string($n['name'] ?? null) ? mb_substr($n['name'], 0, 80) : '', 'zeit' => $zahl($n['zeit'])] : null];
    }

    /** Das eigene Zertifikat (ohne Schlüssel) zum Herunterladen; '' solange es keins gibt. */
    public static function zertifikat(): string {
        $roh = @file_get_contents(Speicher::$data . '/kimfilter/zert.pem', false, null, 0, 20000);
        return is_string($roh) && preg_match('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/', $roh, $m) ? $m[0] . "\n" : '';
    }

    /** @return array<string,int> Postfach → letzter gelungener Abruf durch T2med, der einen Neustart überlebt */
    private static function gemerkt(): array {
        $j = json_decode(Speicher::wert('kimfilter_zuletzt', '{}'), true);
        $aus = [];
        foreach (is_array($j) ? $j : [] as $id => $t) if (is_int($t) && preg_match('/^[0-9a-f]{8}$/D', (string)$id)) $aus[(string)$id] = $t;
        return $aus;
    }

    /** Wann rief T2med dieses Postfach zuletzt mit Erfolg ab? 0 = noch nie. Gescheiterte Versuche zählen nicht. */
    public static function zuletzt(string $id): int { return max(self::stand()['zuletzt'][$id]['gut'] ?? 0, self::gemerkt()[$id] ?? 0); }

    private static function fehltDatei(): string { return Speicher::$data . '/kimfilter.fehlt'; }

    /**
     * Nimmt der Dienst Verbindungen an? Nur der Dienst praxisherz-dokumente-post kann das sehen (jede Minute; die Oberfläche darf /proc nicht lesen).
     * Die Datei kimfilter.fehlt entsteht und verschwindet nur beim Wechsel.
     */
    public static function dienstPruefen(): void {
        if (!is_file(self::datei())) return;
        $offen = null;
        foreach (['tcp', 'tcp6'] as $f) {
            $t = @file_get_contents(self::$proc . '/' . $f);
            if ($t !== false) $offen = $offen || preg_match('/^\s*\d+: [0-9A-F]+:' . sprintf('%04X', self::PORT) . ' [0-9A-F]+:0000 0A /m', $t) === 1;
        }
        if ($offen === null) return;            // nicht messbar
        $datei = self::fehltDatei();
        if ($offen) { if (is_file($datei)) @unlink($datei); }
        elseif (!is_file($datei)) { @touch($datei); @chmod($datei, 0600); }
    }

    /** Seit wann der Dienst fehlt, 0 = er läuft (oder fehlt erst kurz). */
    public static function fehltSeit(): int {
        $t = is_file(self::fehltDatei()) ? (int)@filemtime(self::fehltDatei()) : 0;
        return $t > 0 && time() - $t >= self::FEHLT_AB ? $t : 0;
    }

    // ---- Was T2med bekommen hat ------------------------------------------------------------------------------------
    /**
     * Vor jedem Abruf (unter der Sperre des Kontos): Was T2med schon bekommen hat, nicht mehr übernehmen. Liefert die Kennungen.
     * @return list<string>
     */
    public static function freieMerken(string $id): array {
        $pdo = Speicher::pdo();
        $s = $pdo->prepare("SELECT f.kennung, f.grund, g.stand FROM kim_frei f LEFT JOIN post_gesehen g ON g.postfach = f.postfach AND g.kennung = f.kennung WHERE f.postfach = ?");
        $s->execute([$id]);
        $alle = $s->fetchAll(\PDO::FETCH_ASSOC);
        $neu = array_filter($alle, static fn(array $z): bool => $z['stand'] === null || $z['stand'] === 'warten' || $z['stand'] === 'versuch');
        if ($neu) {
            $pdo->beginTransaction();
            $m = $pdo->prepare("INSERT INTO post_gesehen (postfach, kennung, stand, versuche, zeit) VALUES (?, ?, 'gesehen', 1, ?)
                ON CONFLICT (postfach, kennung) DO UPDATE SET stand = 'gesehen', zeit = excluded.zeit WHERE post_gesehen.stand IN ('warten', 'versuch')");
            foreach ($neu as $z) $m->execute([$id, $z['kennung'], time()]);
            $frist = count(array_filter($neu, static fn(array $z): bool => $z['grund'] === 'frist'));
            if ($frist > 0) Speicher::setzen('kimfilter_frist', (string)json_encode(['zahl' => $frist + self::frist()['zahl'], 'zeit' => time()]));
            $pdo->commit();
        }
        return array_map('strval', array_column($alle, 'kennung'));
    }

    /** Nach der Wartezeit an T2med gegeben, weil der Abruf sie nicht rechtzeitig geholt hat (die letzten 24 Stunden). @return array{zahl:int,zeit:int} */
    public static function frist(): array {
        $f = json_decode(Speicher::wert('kimfilter_frist', ''), true);
        $zeit = (int)(is_array($f) ? $f['zeit'] ?? 0 : 0);
        return $zeit > time() - 86400 ? ['zahl' => max(0, (int)($f['zahl'] ?? 0)), 'zeit' => $zeit] : ['zahl' => 0, 'zeit' => 0];
    }

    private const HAENGT = "((stand = 'warten' AND versuche >= " . self::WARTEN_AB . ") OR (stand = 'versuch' AND versuche >= " . Post::VERSUCHE_MAX . '))';

    /** Zurückgehaltene Nachrichten dieses Postfachs, die Praxisherz selbst nicht lesen kann; nur ein Mensch gibt sie an T2med. */
    public static function haengt(string $id): int {
        if (!self::haelt()) return 0;
        $s = Speicher::pdo()->prepare('SELECT COUNT(*) FROM post_gesehen WHERE postfach = ? AND ' . self::HAENGT);
        $s->execute([$id]);
        return (int)$s->fetchColumn();
    }

    /** „An T2med geben“. $gezeigt = Zahl, die am Knopf stand: Kam etwas dazu, erst noch einmal ansehen. Liefert, wie viele es waren. */
    public static function geben(string $id, int $gezeigt): int {
        if (!preg_match('/^[0-9a-f]{8}$/D', $id)) throw new \InvalidArgumentException('Das Postfach gibt es nicht mehr.');
        return Post::unterSperre($id, static fn(): int => self::gebenInSperre($id, $gezeigt));       // ein laufender Abruf könnte sie gerade doch übernehmen
    }

    private static function gebenInSperre(string $id, int $gezeigt): int {
        $pdo = Speicher::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $n = self::haengt($id);
            if ($n > $gezeigt) throw new \InvalidArgumentException('Inzwischen sind es ' . $n . ' Nachrichten. Bitte ansehen und noch einmal wählen.');
            if ($n > 0) {
                $pdo->prepare('INSERT OR IGNORE INTO kim_frei (postfach, kennung, grund, zeit) SELECT postfach, kennung, \'hand\', ? FROM post_gesehen WHERE postfach = ? AND ' . self::HAENGT)->execute([time(), $id]);
                $pdo->prepare("UPDATE post_gesehen SET stand = 'gesehen' WHERE postfach = ? AND " . self::HAENGT)->execute([$id]);
            }
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        return $n;
    }

    // ---- „An T2med geben“ an Dokument und Anliegen -------------------------------------------------------------------
    public const WEG = 'Die Nachricht liegt nicht mehr im KIM-Postfach. T2med kann sie nicht mehr abholen.';
    public const GEHOLT = 'T2med hat die Nachricht schon abgeholt. Das lässt sich nicht mehr zurücknehmen.';

    public const GELOESCHT = 'Ein Dokument dieser Nachricht ist schon endgültig gelöscht. T2med bekommt die Nachricht.';

    /** Beim Abruf: Dieses Dokument kam mit dieser Nachricht. */
    public static function verweisen(string $postfach, string $kennung, array $dokumente): void {
        $s = Speicher::pdo()->prepare('INSERT OR IGNORE INTO kim_dokumente (dokument, postfach, kennung) VALUES (?, ?, ?)');
        foreach (array_unique($dokumente) as $id) $s->execute([(int)$id, $postfach, mb_substr($kennung, 0, 250)]);
    }

    /**
     * Die Nachricht zu einem Dokument, solange sie im KIM-Postfach liegt: [postfach, kennung, lage]. lage: „geht“ (T2med sieht sie nicht, der Knopf ist
     * möglich), „frei“ (freigegeben, noch nicht abgeholt), „geholt“. null = nicht aus KIM, schon gelöscht, oder T2med sieht sie ohnehin.
     */
    public static function amDokument(array $d): ?array {
        if (($d['quelle'] ?? '') !== 'kim' || !self::haelt()) return null;
        $s = Speicher::pdo()->prepare("SELECT k.postfach, k.kennung, k.gegeben, g.stand, f.grund, f.geholt FROM kim_dokumente k JOIN post_gesehen g ON g.postfach = k.postfach AND g.kennung = k.kennung
            LEFT JOIN kim_frei f ON f.postfach = k.postfach AND f.kennung = k.kennung WHERE k.dokument = ? AND g.stand = 'ok' ORDER BY k.gegeben DESC, g.zeit DESC");
        $s->execute([(int)$d['id']]);
        foreach ($s->fetchAll(\PDO::FETCH_ASSOC) as $z) {
            if (!(Post::eins((string)$z['postfach'])['an'] ?? false)) continue;
            return ['postfach' => (string)$z['postfach'], 'kennung' => (string)$z['kennung'], 'lage' => $z['grund'] === null ? 'geht' : ((int)$z['geholt'] > 0 ? 'geholt' : 'frei')];
        }
        return null;
    }

    /** Alle Dokumente einer Nachricht. @return list<array> */
    public static function dokumente(string $postfach, string $kennung): array {
        $s = Speicher::pdo()->prepare('SELECT dokument FROM kim_dokumente WHERE postfach = ? AND kennung = ? ORDER BY dokument');
        $s->execute([$postfach, $kennung]);
        return array_values(array_filter(array_map(static fn($id): ?array => Dokumente::eins((int)$id), $s->fetchAll(\PDO::FETCH_COLUMN))));
    }

    /**
     * Eine übernommene Nachricht samt allen Anhängen doch an T2med geben; ihre noch nicht abgelegten Dokumente gehen in den Papierkorb. Liefert „frei“ (auch
     * beim zweiten Klick), „abgeholt“ oder „weg“ (nicht mehr im Postfach). Wirft mit festem Satz, wenn es gerade nicht geht.
     */
    public static function freigeben(string $postfach, string $kennung, string $wer): string {
        if (!self::haelt()) throw new \InvalidArgumentException('Der KIM-Filter hält gerade nichts zurück. T2med bekommt nur, was noch im KIM-Postfach liegt.');
        return Post::unterSperre($postfach, static fn(): string => Rueck::gesperrt(static function (\PDO $pdo) use ($postfach, $kennung, $wer): string {
            $s = $pdo->prepare('SELECT stand FROM post_gesehen WHERE postfach = ? AND kennung = ?');
            $s->execute([$postfach, $kennung]);
            $stand = $s->fetchColumn();
            $f = $pdo->prepare('SELECT geholt FROM kim_frei WHERE postfach = ? AND kennung = ?');
            $f->execute([$postfach, $kennung]);
            if (($geholt = $f->fetchColumn()) !== false) return (int)$geholt > 0 ? 'abgeholt' : 'frei';
            if ($stand !== 'ok') return 'weg';
            $alle = self::dokumente($postfach, $kennung);
            if (array_filter($alle, static fn(array $d): bool => $d['status'] === 'neu')) throw new \InvalidArgumentException('Ein Anhang wird gerade aufbereitet. Bitte einen Moment warten.');
            $pdo->prepare("INSERT INTO kim_frei (postfach, kennung, grund, zeit, dokumente) VALUES (?, ?, 'hand', ?, ?)")->execute([$postfach, $kennung, time(), count($alle)]);
            // Dieselbe Datei kam noch mit einer anderen Nachricht, die T2med nicht bekommt: Das Dokument bleibt
            $auch = $pdo->prepare("SELECT 1 FROM kim_dokumente k WHERE k.dokument = ? AND NOT (k.postfach = ? AND k.kennung = ?) AND NOT EXISTS (SELECT 1 FROM kim_frei f WHERE f.postfach = k.postfach AND f.kennung = k.kennung)");
            $gegeben = $pdo->prepare('UPDATE kim_dokumente SET gegeben = 1 WHERE dokument = ? AND postfach = ? AND kennung = ?');
            foreach ($alle as $d) {
                $id = (int)$d['id'];
                Dokumente::vermerken($id, $wer, 'An T2med gegeben. T2med holt die Nachricht beim nächsten Abruf');
                $auch->execute([$id, $postfach, $kennung]);
                if (!Geschwister::offen($d) || $auch->fetchColumn() !== false) continue;
                Dokumente::inPapierkorb($id, $wer);
                $gegeben->execute([$id, $postfach, $kennung]);
            }
            return 'frei';
        }));
    }

    /** Freigabe zurücknehmen, solange T2med die Nachricht nicht hat. Liefert „zurueck“, „abgeholt“ oder „weg“. */
    public static function zurueck(string $postfach, string $kennung, string $wer): string {
        if (!self::haelt()) throw new \InvalidArgumentException('Der KIM-Filter hält gerade nichts zurück. Die Freigabe lässt sich nicht mehr zurücknehmen.');
        return Post::unterSperre($postfach, static fn(): string => Rueck::gesperrt(static function (\PDO $pdo) use ($postfach, $kennung, $wer): string {
            $stand = self::zurueckInSperre($pdo, $postfach, $kennung);
            if ($stand !== 'zurueck') return $stand;
            $s = $pdo->prepare('SELECT dokument FROM kim_dokumente WHERE postfach = ? AND kennung = ? AND gegeben = 1');
            $s->execute([$postfach, $kennung]);
            foreach ($s->fetchAll(\PDO::FETCH_COLUMN) as $id) if ((Dokumente::eins((int)$id)['status'] ?? '') === 'papierkorb') Dokumente::wiederherstellen((int)$id, $wer);
            $pdo->prepare('UPDATE kim_dokumente SET gegeben = 0 WHERE postfach = ? AND kennung = ?')->execute([$postfach, $kennung]);
            return 'zurueck';
        }));
    }

    /** Nur die Freigabe selbst, unter beiden Sperren (KIM-Konto und Datenbank); um die Dokumente kümmert sich der Aufrufer (zurueck, Rueck). */
    public static function zurueckInSperre(\PDO $pdo, string $postfach, string $kennung): string {
        $s = $pdo->prepare("SELECT g.stand, f.grund, f.geholt, f.dokumente FROM post_gesehen g LEFT JOIN kim_frei f ON f.postfach = g.postfach AND f.kennung = g.kennung WHERE g.postfach = ? AND g.kennung = ?");
        $s->execute([$postfach, $kennung]);
        $z = $s->fetch(\PDO::FETCH_ASSOC);
        if (!$z || $z['stand'] !== 'ok') return 'weg';
        if ($z['grund'] === null) return 'zurueck';
        if ((int)$z['geholt'] > 0) return 'abgeholt';
        // Sonst hätte den gelöschten Anhang weder Praxisherz noch T2med
        if (count(self::dokumente($postfach, $kennung)) < (int)$z['dokumente']) throw new \InvalidArgumentException(self::GELOESCHT);
        $pdo->prepare('DELETE FROM kim_frei WHERE postfach = ? AND kennung = ?')->execute([$postfach, $kennung]);
        return 'zurueck';
    }

    /** Nach einem vollständigen Abruf: Diese Nachrichten sind vom Server verschwunden, ohne dass Praxisherz sie gelöscht hat. @param list<string> $fort */
    public static function verschwunden(string $postfach, array $fort): void {
        $s = Speicher::pdo()->prepare("SELECT 1 FROM kim_frei WHERE postfach = ? AND kennung = ? AND grund = 'hand'");
        foreach ($fort as $kennung) {
            $s->execute([$postfach, $kennung]);
            if ($s->fetchColumn() === false) continue;
            foreach (self::dokumente($postfach, (string)$kennung) as $d) Dokumente::vermerken((int)$d['id'], '', 'Nicht mehr im KIM-Postfach, vermutlich von T2med abgeholt');
            KimAustausch::t2medStand($postfach, (string)$kennung, 'abgeholt');
        }
    }

    // ---- Hinweise für Admins ---------------------------------------------------------------------------------------
    /** Stunden seit $zeit; was auf Tage ohne Sprechstunde fällt, zählt nicht, auch heute nicht (T2med ist dann oft aus). */
    public static function stunden(int $zeit, int $jetzt): int {
        $heute = date('Y-m-d', $jetzt); $zu = 0;
        for ($i = 0, $t = date('Y-m-d', $zeit); $t <= $heute && $i < 60; $i++, $t = $morgen) {
            $morgen = Praxistage::plus($t, 1);
            if (!Praxistage::offen($t)) $zu += min($jetzt, (int)strtotime($morgen)) - max($zeit, (int)strtotime($t));
        }
        return intdiv($jetzt - $zeit - $zu, 3600);
    }

    /** Bei wie vielen dieser Postfächer versucht es T2med seit mehr als einer halben Stunde vergeblich? Ein einzelner Fehlversuch zählt nicht. */
    private static function scheitert(array $konten): int {
        $z = self::stand()['zuletzt'];
        return count(array_filter($konten, static fn(array $p): bool => ($z[$p['id']]['seit'] ?? 0) > 0 && $z[$p['id']]['zeit'] - $z[$p['id']]['seit'] >= self::GESCHEITERT));
    }

    /** @return list<array> nur Zahlen, für Admins; was nicht entschlüsselt ist, zählt Post::ansehen() */
    public static function hinweise(string $base, ?int $jetzt = null): array {
        if (!self::an()) return [];
        $jetzt ??= time();
        $h = [];
        $neu = static function (string $titel, string $text, string $stufe) use (&$h, $base): void {
            $h[] = ['titel' => $titel, 'text' => $text, 'marke' => '', 'stufe' => $stufe, 'zahl' => 0, 'link' => $base . '/einstellungen/kim-filter'];
        };
        $konten = self::konten();
        if (!$konten) $neu('T2med bekommt keine KIM-Nachrichten', 'Der KIM-Filter ist an, aber Praxisherz ruft kein KIM-Postfach ab. Die Nachrichten bleiben beim Anbieter liegen.', 'err');
        elseif (self::fehltSeit() > 0) $neu('T2med bekommt keine KIM-Nachrichten', 'Der KIM-Filter läuft nicht. Die Nachrichten bleiben beim Anbieter liegen.', 'err');
        elseif ($scheitert = self::scheitert($konten)) $neu('T2med bekommt keine KIM-Nachrichten', 'Jeder Abruf von T2med über den KIM-Filter scheitert' . (count($konten) > 1 ? ' (' . $scheitert . ' von ' . count($konten) . ' Postfächern)' : '') . '. Den Grund nennen die Einstellungen.', 'err');
        elseif (Praxistage::offen(date('Y-m-d', $jetzt))) {
            $still = count(array_filter($konten, static fn(array $p): bool => ($t = self::zuletzt($p['id'])) > 0 && self::stunden($t, $jetzt) >= self::STILL));
            if ($still > 0) $neu('T2med hat KIM länger nicht abgerufen', 'Seit mehr als ' . self::STILL . ' Stunden kam T2med nicht zum KIM-Filter' . (count($konten) > 1 ? ' (' . $still . ' von ' . count($konten) . ' Postfächern)' : ''), 'warn');
        }
        if (self::stand()['unbekanntes_konto'] > $jetzt - 86400) $neu('T2med ruft ein KIM-Postfach ab, das Praxisherz nicht kennt', 'Es läuft ungefiltert durch den KIM-Filter.', 'warn');
        $f = self::frist();
        if ($f['zahl'] > 0) $neu($f['zahl'] === 1 ? '1 KIM-Nachricht ging doch an T2med' : $f['zahl'] . ' KIM-Nachrichten gingen doch an T2med',
            'Praxisherz hat sie nicht innerhalb von zwei Stunden übernommen. Bitte in T2med ansehen, sie kommen nicht mehr in den Posteingang.', 'warn');
        return $h;
    }
}
