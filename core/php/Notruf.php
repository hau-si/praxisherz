<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Notfallruf an alle PCs (Entwurf A, Wahl des Nutzers 24.12.2026). Jede angemeldete Person ruft mit einem Knopf, der eine Sekunde gehalten wird,
 * Hilfe in ihren Raum: „Notfall“ mit großem Fenster und Ton an allen anderen Geräten, „Leise“ mit kleinem Fenster ohne Ton (nicht an PCs im selben Raum).
 *
 * Wege zum Gerät: 1. offene Seiten von Praxisherz (core.js) fragen einen winzigen Datei-Stand ab, den nginx ohne PHP ausliefert, und holen die Lage erst,
 * wenn er sich ändert; 2. der Praxisherz-Agent bekommt die Lage mit seiner Abfrage alle zwei Sekunden (Feld „notruf“) und zeigt sie ohne Browser.
 *
 * Gerät = Arbeitsplatz mit Agent („p:<Kennung>“) oder ein einzelner Browser ohne Arbeitsplatz, z. B. ein Handy („b:<Prüfwert der Sitzung>“). Die Anzeige
 * richtet sich nach dem Gerät, nie nach der Person. Keine Patientendaten; Protokoll nach der Löschfrist „notruf“. Ersetzt nicht den Notruf 112.
 */
final class Notruf {
    public const DAUER = 900;          // Sekunden: danach endet ein Ruf von selbst
    public const PROBE_DAUER = 45;     // Sekunden: so lange steht der Probealarm
    public const NACHSICHT = 6;        // Sekunden, bevor „nicht erreicht“ genannt wird (Agent fragt alle zwei Sekunden)
    public const GESEHEN = 14 * 86400; // PCs, die so lange nichts von sich hören ließen, zählen nicht mehr mit
    public const BREMSE = 3;           // so viele Rufe je Gerät oder Person in BREMSE_ZEIT gehen ohne Nachfrage durch
    public const BREMSE_ZEIT = 600;
    public const ZURUECK = 60;         // Sekunden: so lange lässt sich „Beendet“ zurücknehmen
    /** Ab dieser Fassung zeigt der Agent den Ruf (nächste Fassung nach der zuletzt veröffentlichten). */
    public const AGENT_AB = '2.29.0';
    public const UNBEKANNT = 'Raum unbekannt';
    private const RAUM = '/^[\p{L}\p{N}][\p{L}\p{N} .,\/()&+-]{0,39}$/u';

    /** Ordner der Stand-Datei (nginx: location /notruf-stand/). */
    public static string $ordner = '/run/praxisherz/core/notruf';
    /** Nur für Tests: feste Zeit in Millisekunden. */
    public static ?int $jetzt = null;

    public function __construct(private Database $db) {}

    private static function jetzt(): int { return self::$jetzt ?? (int)floor(microtime(true) * 1000); }

    // ---- Einstellungen --------------------------------------------------------------------------------------------

    /** @return array{stufe:string,probe:int,schluessel:string,raeume:array<string,string>,weitere:list<string>,geputzt:string} stufe: aus | probe (wird eingerichtet) | an */
    public function conf(): array {
        $c = json_decode((string)$this->db->setting('notruf'), true);
        $c = is_array($c) ? $c : [];
        return ['stufe' => in_array($c['stufe'] ?? '', ['probe', 'an'], true) ? $c['stufe'] : 'aus', 'probe' => (int)($c['probe'] ?? 0),
            'schluessel' => is_string($c['schluessel'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $c['schluessel']) ? $c['schluessel'] : '',
            'raeume' => array_filter(is_array($c['raeume'] ?? null) ? $c['raeume'] : [], 'is_string'),
            'weitere' => array_values(array_filter(is_array($c['weitere'] ?? null) ? $c['weitere'] : [], 'is_string')), 'geputzt' => (string)($c['geputzt'] ?? '')];
    }

    private function setzen(array $neu): void {
        $this->db->store('notruf', (string)json_encode($neu + $this->conf(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Einrichten beginnen: Seiten fragen ab jetzt nach dem Stand, die Knöpfe fehlen noch. */
    public function einrichten(): void {
        if ($this->conf()['stufe'] === 'aus') $this->setzen(['stufe' => 'probe', 'schluessel' => bin2hex(random_bytes(16))]);
        $this->melden();
    }

    public function einschalten(): void {
        $c = $this->conf();
        if ($c['stufe'] === 'aus' || $c['probe'] === 0) throw new Problem('Bitte zuerst einen Probealarm starten.', 409);
        $this->setzen(['stufe' => 'an']);
    }

    public function ausschalten(): void {
        $alt = $this->conf()['schluessel'];
        $this->db->query("UPDATE notrufe SET ende=?, ausgang='aus' WHERE ende=0", [self::jetzt()]);
        $this->setzen(['stufe' => 'aus', 'probe' => 0, 'schluessel' => '']);
        if ($alt !== '') @unlink(self::$ordner . '/' . $alt);
    }

    /** @param array<string,string> $je Arbeitsplatz → Raum ('' = Name des PCs) */
    public function raeumeSetzen(array $je, string $weitere): void {
        $raeume = [];
        foreach ($je as $id => $name) if (($n = self::raumName((string)$name)) !== '') $raeume[(string)$id] = $n;
        $mehr = [];
        foreach (preg_split('/[,;\r\n]+/', $weitere) ?: [] as $w) if (($n = self::raumName($w)) !== '') $mehr[self::gleich($n)] = $n;
        if (count($mehr) > 30) throw new \InvalidArgumentException('Höchstens 30 weitere Räume.');
        $this->setzen(['raeume' => $raeume, 'weitere' => array_values($mehr)]);
    }

    private static function raumName(string $n): string {
        $n = trim((string)preg_replace('/\s+/u', ' ', $n));
        if ($n === '') return '';
        if (!preg_match(self::RAUM, $n)) throw new \InvalidArgumentException('Raum „' . mb_substr($n, 0, 40) . '“: höchstens 40 Zeichen, nur Buchstaben, Ziffern und . , / ( ) & + -');
        return $n;
    }

    private static function gleich(string $n): string { return mb_strtolower(trim($n)); }

    /** Raum eines Arbeitsplatzes; ohne eigene Angabe der Name des PCs. */
    public function raum(array $platz, ?array $conf = null): string { return ($conf ?? $this->conf())['raeume'][$platz['id']] ?? (string)$platz['name']; }

    /** Alle Räume zur Auswahl. @return list<string> */
    public function raeume(): array {
        $c = $this->conf();
        $out = [];
        foreach ($this->db->query('SELECT id, name FROM arbeitsplaetze')->fetchAll() as $p) { $n = $this->raum($p, $c); $out[self::gleich($n)] ??= $n; }
        foreach ($c['weitere'] as $n) $out[self::gleich($n)] ??= $n;
        natcasesort($out);
        return array_values($out);
    }

    /** Name eines Raums aus der Auswahl in ihrer Schreibweise; null, wenn es ihn nicht gibt. */
    private function raumAusListe(string $wunsch): ?string {
        if ($wunsch === self::UNBEKANNT) return $wunsch;
        foreach ($this->raeume() as $n) if (self::gleich($n) === self::gleich($wunsch)) return $n;
        return null;
    }

    // ---- Stand für die Browser ------------------------------------------------------------------------------------

    /** Inhalt der Stand-Datei: „-“ = nichts, sonst ein Wert, der sich mit jeder Änderung ändert. Liest nur Einstellungen, für den Ersatzweg über PHP. */
    public function stand(string $schluessel): ?string {
        $c = $this->conf();
        if ($c['schluessel'] === '' || !hash_equals($c['schluessel'], $schluessel)) return null;
        $s = (string)($this->db->setting('notruf.stand') ?? '-');
        $this->datei($c['schluessel'], $s);   // nach einem Neustart fehlt die Datei (/run ist flüchtig)
        return $s;
    }

    /** Stand neu setzen, sobald sich an einem laufenden Ruf etwas geändert hat. */
    private function melden(): void {
        $c = $this->conf();
        if ($c['schluessel'] === '') return;
        $s = $this->laufend() || $this->vorbei() ? bin2hex(random_bytes(6)) : '-';
        $this->db->store('notruf.stand', $s);
        $this->datei($c['schluessel'], $s);
    }

    /** Lage für eine Seite von Praxisherz; ist nichts mehr los, steht der Stand danach wieder auf „-“ (sonst fragte jede neue Seite einmal nach). */
    public function lageSeite(array $g): array {
        $l = $this->lage($g);
        if (!$l['rufe'] && !$l['vorbei'] && !$this->laufend() && !$this->vorbei() && ($this->db->setting('notruf.stand') ?? '-') !== '-') { $this->abgelaufen(); $this->melden(); }
        return $l;
    }

    private function datei(string $schluessel, string $inhalt): bool {
        $o = self::$ordner;
        if (!@is_dir($o) && !@mkdir($o, 0755)) return false;
        @chmod($o, 0755);   // nginx (www-data) liest; der Ordner darüber lässt niemanden sonst hinein
        $neu = $o . '/.' . $schluessel;
        if (@file_put_contents($neu, $inhalt) === false) return false;
        @chmod($neu, 0644);
        return @rename($neu, $o . '/' . $schluessel);
    }

    /**
     * Angaben für den Seitenrahmen (Basis und Module): null, solange der Notfallruf aus ist. $platz: Arbeitsplatz des Browsers oder null.
     * @return ?array{an:bool,datei:string,csrf:string,raum:string}
     */
    public function rahmen(?array $platz, string $csrf): ?array {
        $c = $this->conf();
        if ($c['stufe'] === 'aus' || $c['schluessel'] === '') return null;
        $this->putzen($c);
        if (!@is_file(self::$ordner . '/' . $c['schluessel'])) $this->stand($c['schluessel']);
        return ['an' => $c['stufe'] === 'an', 'datei' => $c['schluessel'], 'csrf' => $csrf, 'raum' => $platz ? $this->raum($platz, $c) : ''];
    }

    // ---- Rufen ----------------------------------------------------------------------------------------------------

    /** Gerät dieses Browsers: der Arbeitsplatz oder der einzelne Browser. @return array{id:string,name:string,raum:string,platz:string} */
    public function geraet(?array $platz, string $sitzung = '', string $wer = ''): array {
        if ($platz) return ['id' => 'p:' . $platz['id'], 'name' => (string)$platz['name'], 'raum' => $this->raum($platz), 'platz' => (string)$platz['id']];
        return ['id' => 'b:' . substr(hash('sha256', 'notruf|' . $sitzung), 0, 16), 'name' => 'Handy oder Browser' . ($wer !== '' ? ' von ' . $wer : ''), 'raum' => '', 'platz' => ''];
    }

    /**
     * Notfall (laut) oder „Bitte leise kommen“ (leise) auslösen. $raum: gewählter Raum, '' = Raum des Geräts.
     * @return array{id?:string,nachfrage?:bool} nachfrage: schon mehrere Rufe in kurzer Zeit – die Seite fragt einmal nach, gesperrt wird nie.
     */
    public function ausloesen(string $art, array $g, string $login, string $name, string $raum = '', bool $bestaetigt = false): array {
        if (!in_array($art, ['laut', 'leise'], true)) throw new Problem('Unbekannte Art.', 400);
        if ($this->conf()['stufe'] !== 'an') throw new Problem('Der Notfallruf ist nicht eingeschaltet (Einrichtung → Arbeitsplätze → Notfallruf).', 409);
        // Ein unbekannter Raum hält den Ruf nie auf: dann zählt das Gerät, sonst „Raum unbekannt“.
        $wo = ($raum !== '' ? $this->raumAusListe($raum) : null) ?? ($g['raum'] !== '' ? $g['raum'] : self::UNBEKANNT);
        $out = $this->db->transaction(function () use ($art, $g, $login, $name, $wo, $bestaetigt): array {
            $jetzt = self::jetzt();
            $this->abgelaufen();
            foreach ($this->db->query("SELECT id, art, raum FROM notrufe WHERE ende=0 AND geraet=? AND art<>'probe' ORDER BY art", [$g['id']])->fetchAll() as $alt) {
                // schon laut gerufen: kein zweiter Ruf; aus einem leisen wird ein lauter
                if (($alt['art'] === $art || $alt['art'] === 'laut') && $alt['raum'] === $wo) return ['id' => (string)$alt['id']];
                if ($alt['art'] === 'leise' && $art === 'laut') $this->db->query("UPDATE notrufe SET ende=?, ausgang='laut' WHERE id=?", [$jetzt, $alt['id']]);
            }
            $n = (int)$this->db->one("SELECT COUNT(*) n FROM notrufe WHERE art<>'probe' AND beginn>? AND (geraet=? OR (login<>'' AND login=?))", [$jetzt - self::BREMSE_ZEIT * 1000, $g['id'], $login])['n'];
            // „Leise“ fragt nie nach: Bei einer Bedrohung darf am rufenden PC nichts Sichtbares erscheinen.
            if ($art !== 'leise' && $n >= self::BREMSE && !$bestaetigt) return ['nachfrage' => true];
            return ['id' => $this->anlegen($art, $g, $login, $name, $wo, $jetzt)];
        });
        if (isset($out['id'])) $this->melden();
        return $out;
    }

    private function anlegen(string $art, array $g, string $login, string $name, string $raum, int $jetzt): string {
        $id = bin2hex(random_bytes(8));
        $this->db->query('INSERT INTO notrufe(id,art,raum,geraet,platz,login,name,beginn) VALUES(?,?,?,?,?,?,?,?)', [$id, $art, $raum, $g['id'], $g['platz'], $login, mb_substr($name, 0, 100), $jetzt]);
        return $id;
    }

    /** Probealarm: gelbes Fenster an jedem Gerät, auch am startenden. */
    public function probe(array $g, string $login, string $name): string {
        if ($this->conf()['stufe'] === 'aus') throw new Problem('Bitte zuerst „Einrichten“ wählen.', 409);
        $id = $this->db->transaction(function () use ($g, $login, $name): string {
            $jetzt = self::jetzt();
            $this->abgelaufen();
            $this->db->query("UPDATE notrufe SET ende=?, ausgang='beendet' WHERE ende=0 AND art='probe'", [$jetzt]);
            $id = $this->anlegen('probe', $g, $login, $name, 'Probealarm', $jetzt);
            $this->setzen(['probe' => intdiv($jetzt, 1000)]);
            return $id;
        });
        $this->melden();
        return $id;
    }

    /** Rufe, deren Zeit um ist, beenden (15 Minuten, Probealarm kürzer). */
    private function abgelaufen(): void {
        foreach (["art='probe'" => self::PROBE_DAUER, "art<>'probe'" => self::DAUER] as $wo => $s) {
            $this->db->query("UPDATE notrufe SET ende=beginn+?, ausgang='zeit' WHERE ende=0 AND beginn<=? AND $wo", [$s * 1000, self::jetzt() - $s * 1000]);
        }
    }

    /** @return list<array> laufende Rufe, älteste zuerst (Notfall vor leise vor Probe) */
    private function laufend(): array {
        $z = $this->db->query("SELECT * FROM notrufe WHERE ende=0 ORDER BY CASE art WHEN 'laut' THEN 0 WHEN 'leise' THEN 1 ELSE 2 END, beginn")->fetchAll();
        $jetzt = self::jetzt();
        return array_values(array_filter($z, static fn(array $r): bool => $jetzt - (int)$r['beginn'] < ($r['art'] === 'probe' ? self::PROBE_DAUER : self::DAUER) * 1000));
    }

    /** Gerade beendete Rufe (für die kurze Meldung „Notfall beendet“). @return list<array> */
    private function vorbei(): array {
        return $this->db->query("SELECT * FROM notrufe WHERE ende>? AND art<>'probe' AND ausgang IN ('beendet','fehlalarm') ORDER BY ende", [self::jetzt() - 12000])->fetchAll();
    }

    /** Ein leiser Ruf erscheint an keinem Gerät im selben Raum (außer als grüner Punkt am rufenden). */
    private static function verdeckt(array $ruf, array $g): bool {
        return $ruf['art'] === 'leise' && $ruf['geraet'] !== $g['id'] && $g['raum'] !== '' && self::gleich((string)$ruf['raum']) === self::gleich($g['raum']);
    }

    /**
     * Lage für ein Gerät. eigen = hier wurde gerufen; ich = hier wurde „Ich komme“ gedrückt; still = Ton aus; agent = der Agent dieses PCs zeigt den Ruf
     * schon (dann schweigt der Browser). erreicht/gesamt/fehlt nur für den eigenen Ruf, fehlt erst nach NACHSICHT Sekunden.
     * @return array{rufe:list<array>,vorbei:list<array>}
     */
    public function lage(array $g): array {
        $rufe = [];
        foreach ($this->laufend() as $r) {
            if (self::verdeckt($r, $g)) continue;
            $eigen = $r['geraet'] === $g['id'] && $r['art'] !== 'probe';
            $seit = intdiv(max(0, self::jetzt() - (int)$r['beginn']), 1000);
            $k = $this->db->query('SELECT geraet, name FROM notruf_kommt WHERE ruf=? ORDER BY zeit, rowid', [$r['id']])->fetchAll();
            $hier = $this->db->one('SELECT still, agent FROM notruf_geraete WHERE ruf=? AND geraet=?', [$r['id'], $g['id']]);
            $z = ['id' => $r['id'], 'art' => $r['art'], 'raum' => $r['raum'], 'name' => $r['name'], 'seit' => $seit,
                'rest' => max(1, ($r['art'] === 'probe' ? self::PROBE_DAUER : self::DAUER) - $seit), 'eigen' => $eigen, 'kommt' => array_map(static fn(array $x): string => (string)$x['name'], $k),
                'ich' => in_array($g['id'], array_column($k, 'geraet'), true), 'still' => (int)($hier['still'] ?? 0) === 1, 'agent' => (int)($hier['agent'] ?? 0) === 1];
            if ($eigen) $z += $this->erreicht($r, $seit >= self::NACHSICHT);
            $rufe[] = $z;
        }
        $vorbei = [];
        foreach ($this->vorbei() as $r) if (!self::verdeckt($r, $g)) $vorbei[] = ['id' => $r['id'], 'art' => $r['art'], 'raum' => $r['raum'], 'ausgang' => $r['ausgang'], 'name' => $r['ende_name'], 'eigen' => $r['geraet'] === $g['id']];
        return ['rufe' => $rufe, 'vorbei' => $vorbei];
    }

    /** @return array{erreicht:int,gesamt:int,weitere:int,fehlt:list<string>,fertig:bool} */
    private function erreicht(array $r, bool $fertig): array {
        // Ein leiser Ruf hat keinen Ton: Ein PC mit gesperrtem Bildschirm hat ihn nicht bemerkt.
        $da = array_column($this->db->query('SELECT geraet, zeit FROM notruf_geraete WHERE ruf=? AND ms>=0' . ($r['art'] === 'leise' ? ' AND gesperrt=0' : ''), [$r['id']])->fetchAll(), 'zeit', 'geraet');
        $fehlt = [];
        $gesamt = $n = 0;
        foreach ($this->pcs(intdiv((int)$r['beginn'], 1000)) as $p) {
            $g = ['id' => 'p:' . $p['id'], 'raum' => $this->raum($p)];
            if ($g['id'] === $r['geraet'] || self::verdeckt($r, $g)) continue;
            $gesamt++;
            if (isset($da[$g['id']])) $n++; else $fehlt[] = (string)$p['name'];
        }
        $weitere = count(array_filter(array_keys($da), static fn(string $x): bool => str_starts_with($x, 'b:') && $x !== $r['geraet']));
        return ['erreicht' => $n, 'gesamt' => $gesamt, 'weitere' => $weitere, 'fehlt' => $fertig ? $fehlt : [], 'fertig' => $fertig];
    }

    /** PCs mit Agent, die in den letzten Wochen da waren. */
    private function pcs(int $bis): array {
        $alle = array_map(fn(array $p): array => Arbeitsplaetze::frisch($this->db, $p), $this->db->query('SELECT id, name, version, zuletzt FROM arbeitsplaetze ORDER BY name COLLATE NOCASE')->fetchAll());
        return array_values(array_filter($alle, static fn(array $p): bool => (int)$p['zuletzt'] > $bis - self::GESEHEN));
    }

    /** Lage für den Agent eines PCs; null, solange der Notfallruf aus ist. */
    public function fuerAgent(array $platz): ?array {
        $c = $this->conf();
        if ($c['stufe'] === 'aus') return null;
        $rufe = $this->lage($this->geraet($platz))['rufe'];
        return ['an' => $c['stufe'] === 'an', 'raum' => $this->raum($platz, $c), 'rufe' => $rufe];
    }

    // ---- Rückmeldungen der Geräte -----------------------------------------------------------------------------------

    private function offen(string $id): ?array {
        foreach ($this->laufend() as $r) if (hash_equals((string)$r['id'], $id)) return $r;
        return null;
    }

    /** Das Gerät zeigt den Ruf (Zeit bis dahin = Ergebnis des Probealarms). $gesperrt: Bildschirm gesperrt, nur der Ton kam an. */
    public function gezeigt(array $g, array $ids, bool $agent = false, bool $gesperrt = false): void {
        foreach (array_slice(array_filter($ids, 'is_string'), 0, 10) as $id) {
            if (($r = $this->offen($id)) === null || self::verdeckt($r, $g)) continue;
            $ms = max(0, self::jetzt() - (int)$r['beginn']);
            $this->db->query('INSERT INTO notruf_geraete(ruf,geraet,name,zeit,ms,agent,gesperrt) VALUES(?,?,?,?,?,?,?) ON CONFLICT(ruf,geraet) DO UPDATE SET ms=CASE WHEN ms<0 THEN excluded.ms ELSE ms END,'
                . ' agent=MAX(agent,excluded.agent), gesperrt=MIN(gesperrt,excluded.gesperrt)', [$id, $g['id'], $g['name'], self::jetzt(), $ms, $agent ? 1 : 0, $gesperrt ? 1 : 0]);
        }
    }

    /** „Ton aus“ an diesem Gerät (Browser und Agent). */
    public function tonAus(array $g, string $id): void {
        if ($this->offen($id) === null) return;
        $this->db->query('INSERT INTO notruf_geraete(ruf,geraet,name,zeit,ms,still) VALUES(?,?,?,?,-1,1) ON CONFLICT(ruf,geraet) DO UPDATE SET still=1', [$id, $g['id'], $g['name'], self::jetzt()]);
        $this->melden();
    }

    /** „Ich komme“ (bzw. $zurueck = doch nicht). Ohne bekannte Person (Agent ohne Karte) steht der Raum da. */
    public function komme(array $g, string $id, string $login, string $name, bool $zurueck = false): void {
        $r = $this->offen($id) ?? throw new Problem('Dieser Ruf ist schon beendet.', 409);
        if ($r['art'] === 'probe') return;
        if ($zurueck) $this->db->query('DELETE FROM notruf_kommt WHERE ruf=? AND geraet=?', [$id, $g['id']]);
        else {
            $wer = $name !== '' ? $name : 'Jemand aus ' . ($g['raum'] !== '' ? $g['raum'] : $g['name']);
            $this->db->query('INSERT INTO notruf_kommt(ruf,geraet,login,name,zeit) VALUES(?,?,?,?,?) ON CONFLICT(ruf,geraet) DO UPDATE SET login=excluded.login, name=excluded.name', [$id, $g['id'], $login, mb_substr($wer, 0, 100), self::jetzt()]);
            $this->tonAus($g, $id);
        }
        $this->melden();
    }

    /** „Beendet“ oder „Fehlalarm“. */
    public function beenden(string $id, string $ausgang, string $name): void {
        if (!in_array($ausgang, ['beendet', 'fehlalarm'], true)) throw new Problem('Unbekannte Aktion.', 400);
        if ($this->offen($id) === null) return;   // zwei Personen drücken zugleich
        $this->db->query('UPDATE notrufe SET ende=?, ausgang=?, ende_name=? WHERE id=? AND ende=0', [self::jetzt(), $ausgang, mb_substr($name, 0, 100), $id]);
        $this->melden();
    }

    /** „Rückgängig“ nach „Beendet“: Der Ruf läuft weiter. */
    public function weiter(string $id): void {
        $jetzt = self::jetzt();
        $n = $this->db->query("UPDATE notrufe SET ende=0, ausgang='', ende_name='' WHERE id=? AND ende>? AND ausgang IN ('beendet','fehlalarm') AND beginn>?",
            [$id, $jetzt - self::ZURUECK * 1000, $jetzt - self::DAUER * 1000])->rowCount();
        if ($n === 0) throw new Problem('Dafür ist es zu spät. Bitte neu rufen.', 409);
        $this->melden();
    }

    /** Raum nachträglich ändern, nur am rufenden Gerät. Alle anderen sehen und hören den Ruf neu. */
    public function raumAendern(array $g, string $id, string $raum): void {
        $r = $this->offen($id) ?? throw new Problem('Dieser Ruf ist schon beendet.', 409);
        if ($r['geraet'] !== $g['id']) throw new Problem('Den Raum ändert nur das Gerät, das gerufen hat.', 403);
        $neu = $this->raumAusListe($raum) ?? throw new Problem('Diesen Raum gibt es nicht.', 422);
        if ($neu === $r['raum']) return;
        $this->db->query('UPDATE notrufe SET raum=? WHERE id=?', [$neu, $id]);
        $this->db->query('UPDATE notruf_geraete SET still=0 WHERE ruf=?', [$id]);   // wer schon läuft, muss den neuen Raum mitbekommen
        $this->melden();
    }

    // ---- Protokoll und Probealarm ---------------------------------------------------------------------------------

    /** Einträge nach der Löschfrist „notruf“ löschen (null = nichts); im Alltag höchstens einmal am Tag. */
    private function altesWeg(): void {
        $grenze = (new Fristen($this->db))->grenze('notruf', intdiv(self::jetzt(), 1000));
        if ($grenze !== null) $this->db->query('DELETE FROM notrufe WHERE beginn<?', [$grenze * 1000]);
    }

    private function putzen(array $c): void {
        $heute = date('Y-m-d', intdiv(self::jetzt(), 1000));
        if ($c['geputzt'] === $heute) return;
        $this->altesWeg();
        $this->setzen(['geputzt' => $heute]);
    }

    /** „30 Tage“ oder „unbegrenzt“ */
    public function aufbewahrt(): string { return (new Fristen($this->db))->text('notruf'); }

    /** @return list<array> ohne Probealarme, neueste zuerst; mit kommt (Namen) und dauer in Sekunden */
    public function protokoll(): array {
        $this->abgelaufen();
        $this->altesWeg();
        $out = [];
        foreach ($this->db->query("SELECT * FROM notrufe WHERE art<>'probe' ORDER BY beginn DESC LIMIT 200")->fetchAll() as $r) {
            $r['kommt'] = array_column($this->db->query('SELECT name FROM notruf_kommt WHERE ruf=? ORDER BY zeit, rowid', [$r['id']])->fetchAll(), 'name');
            $r['dauer'] = (int)$r['ende'] > 0 ? intdiv((int)$r['ende'] - (int)$r['beginn'], 1000) : 0;
            $out[] = $r;
        }
        return $out;
    }

    /**
     * Ergebnis des letzten Probealarms: je PC erreicht nach x Sekunden oder der Grund, warum nicht.
     * @return ?array{zeit:int,name:string,laeuft:bool,geraete:list<array{name:string,ok:bool,s:float,text:string}>,erreicht:int}
     */
    public function probeErgebnis(): ?array {
        $r = $this->db->one("SELECT * FROM notrufe WHERE art='probe' ORDER BY beginn DESC LIMIT 1");
        if ($r === null) return null;
        $da = [];
        foreach ($this->db->query('SELECT * FROM notruf_geraete WHERE ruf=? AND ms>=0 ORDER BY zeit', [$r['id']])->fetchAll() as $g) $da[(string)$g['geraet']] = $g;
        $beginn = intdiv((int)$r['beginn'], 1000);
        $alter = intdiv(self::jetzt(), 1000) - $beginn;
        $liste = [];
        foreach ($this->pcs($beginn) as $p) {
            $g = $da['p:' . $p['id']] ?? null;
            unset($da['p:' . $p['id']]);
            $text = '';
            if ($g !== null) $text = (int)$g['gesperrt'] === 1 ? 'Bildschirm gesperrt, nur Ton' : ((int)$g['agent'] === 1 ? '' : 'nur im geöffneten Browser');
            elseif ($alter >= self::NACHSICHT) {
                $text = (int)$p['zuletzt'] < $beginn - Arbeitsplaetze::ONLINE ? 'PC ist aus oder Praxisherz läuft nicht'
                    : (version_compare((string)$p['version'], self::AGENT_AB, '<') ? ($p['version'] !== '' ? 'Agent ' . $p['version'] . ' kennt den Notfallruf noch nicht' : 'Agent zu alt oder noch nie verbunden') : 'niemand am PC angemeldet');
            }
            $liste[] = ['name' => (string)$p['name'], 'ok' => $g !== null, 's' => $g !== null ? (int)$g['ms'] / 1000 : 0.0, 'text' => $text];
        }
        foreach ($da as $g) $liste[] = ['name' => (string)$g['name'], 'ok' => true, 's' => (int)$g['ms'] / 1000, 'text' => 'nur solange die Seite offen ist'];
        return ['zeit' => $beginn, 'name' => (string)$r['name'], 'laeuft' => $alter < 20, 'fertig' => $alter >= self::NACHSICHT, 'geraete' => $liste, 'erreicht' => count(array_filter($liste, static fn(array $x): bool => $x['ok']))];
    }
}
