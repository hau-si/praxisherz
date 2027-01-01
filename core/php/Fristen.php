<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Löschfristen von Basis und Modulen (Einrichtung → Übersichten). Gespeichert ist je Kennung „<modul>.<name>“ {"wert", "ab", "vorher"} in der Einstellung fristen.werte;
 * gerechnet wird überall mit \PraxisherzFristen. Oberste Regel: Ohne Zutun der Praxis ändert sich keine Frist, und im Zweifel wird nichts gelöscht.
 * Format und Aufrufe: docs/MODUL-SCHNITTSTELLE.md, „Löschfristen“.
 */
final class Fristen {
    public const SCHLUESSEL = 'fristen.werte';
    /** Legt die Datensicherung nach dem Zurückspielen in den Datenordner (sicherung.py); bis ein Admin bestätigt, löscht niemand nach Frist. */
    public const RUHEN = 'fristen-ruhen';

    /** Fristen der Basis, Aufbau wie die fristen.json eines Moduls. „was“ der Zeilen, die es schon gab, nicht ändern: Daran hängt „geprüft“ im Verarbeitungsverzeichnis. */
    public const BASIS = [
        'hausbesuche' => ['was' => 'Erledigte Hausbesuche', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 90, 'min' => 7, 'unbegrenzt' => true, 'nicht_kuerzer_als' => ['basis.besuchsdoku'],
            'hinweis' => 'nicht kürzer als ihre Dokumentation, denn sie hängt am Besuch'],
        'ausdruck' => ['was' => 'Ausdrucke für Hausbesuche (Medikationsplan, Impfungen), ohne Hausbesuch', 'nach' => '{dauer}', 'einheit' => 'monate', 'vorgabe' => 12, 'min' => 1, 'unbegrenzt' => true],
        'ausdruck-ersetzt' => ['was' => 'Ersetzte Ausdrucke für Hausbesuche', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 14, 'min' => 7, 'unbegrenzt' => true],
        'ausdruck-wartend' => ['was' => 'Ausdrucke für Hausbesuche ohne Patienten', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 14, 'min' => 14, 'unbegrenzt' => true,
            'hinweis' => 'mindestens 14 Tage, damit jemand den Patienten zuordnen kann'],
        'besuchsdoku' => ['was' => 'Dokumentation der Hausbesuche, sobald sie in der Akte steht (sonst nie)', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 30, 'min' => 14, 'unbegrenzt' => true,
            'hinweis' => 'mindestens 14 Tage, damit sich ein Eintrag noch prüfen lässt'],
        'kontaktliste' => ['was' => 'Erledigte Punkte „Für den nächsten Kontakt“', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 90, 'min' => 7, 'unbegrenzt' => true],
        'notruf' => ['was' => 'Protokoll der Notfallrufe', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 30, 'min' => 7, 'unbegrenzt' => true],
        'ziffern' => ['was' => 'Gemerkte Ziffern der Hausbesuche', 'nach' => '{dauer}', 'einheit' => 'quartale', 'vorgabe' => 9, 'min' => 9, 'unbegrenzt' => true,
            'hinweis' => 'mindestens 9 Quartale (das laufende zählt mit), weil die Grenzen mancher Ziffern so weit zurückreichen'],
        'unterwegs-touren' => ['was' => 'Abgeschlossene Touren am Handy', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 90, 'min' => 30, 'unbegrenzt' => true,
            'hinweis' => 'mindestens 30 Tage, damit verspätete Berichte vom Handy noch ankommen'],
        'kartenprotokoll' => ['was' => 'Protokoll der Mitarbeiterkarten (wer wann an welchem PC)', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 7, 'min' => 1, 'max' => 90,
            'hinweis' => 'höchstens 90 Tage, sonst entstünde ein Bewegungsbild der Mitarbeiter'],
        'schliessungen' => ['was' => 'Vergangene Schließungen und Vertretungen', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 60, 'min' => 7, 'max' => 730,
            'hinweis' => 'höchstens 730 Tage, damit die Liste übersichtlich bleibt'],
        'vertretungsanfragen' => ['was' => 'Anfragen an Vertretungspraxen', 'nach' => '{dauer}', 'einheit' => 'tage', 'vorgabe' => 60, 'min' => 7, 'max' => 730,
            'hinweis' => 'höchstens 730 Tage, damit die Liste übersichtlich bleibt'],
    ];

    public function __construct(private Database $db, private ?string $ordner = null) {
        if (!class_exists('PraxisherzFristen', false)) require_once __DIR__ . '/modul/Praxisherz.php';
    }

    /** Ruhen alle Fristen nach dem Zurückspielen einer Sicherung? */
    public function ruht(): bool { clearstatcache(true, $f = ($this->ordner ?? $this->db->directory) . '/' . self::RUHEN); return file_exists($f); }

    /** Gespeicherte Werte aller Module; null = Einstellung unlesbar (dann löscht die Basis nichts und verteilt nichts). @return array<string,array{wert:int,ab:int,vorher:?int}>|null */
    public function werte(): ?array {
        $roh = $this->db->setting(self::SCHLUESSEL);
        if ($roh === null) return [];
        $d = json_decode($roh, true);
        return is_array($d) ? $d : null;
    }

    /** Fristen der Basis selbst, zum Löschen und Anzeigen wie $k->fristen() in einem Modul. */
    public function regeln(): \PraxisherzFristen {
        $w = $this->werte();
        return new \PraxisherzFristen('basis', self::BASIS, $w === null ? null : ['format' => 1, 'werte' => $w, 'ruht' => $this->ruht()]);
    }

    /** Paket für Connections::saveFristen; geprüft von fristen_pruefen in verbindungen.py. null = Einstellung unlesbar, dann nichts verteilen. */
    public function paket(): ?array {
        if (($w = $this->werte()) === null) return null;
        ksort($w);
        return ['format' => 1, 'stand' => substr(hash('sha256', json_encode($w, JSON_THROW_ON_ERROR)), 0, 32), 'werte' => (object)$w];
    }

    // ---- Löschen und Anzeigen in der Basis ----------------------------------------------------------------------------

    /** Früher auf einer anderen Seite gespeicherte Werte: Name => [Einstellung, Feld]. */
    private const FRUEHER = ['hausbesuche' => ['hausbesuche.einst', 'behalten'], 'besuchsdoku' => ['hausbesuche.einst', 'doku'], 'ausdruck' => ['hausbesuche.einst', 'ausdruck'], 'kontaktliste' => ['kontaktliste.einst', 'behalten']];

    /** Früherer Wert; null = nie eingestellt, false = gespeichert, aber unlesbar (dann wird nichts gelöscht). */
    private function bisher(string $name): int|false|null {
        if (!isset(self::FRUEHER[$name]) || ($roh = $this->db->setting(self::FRUEHER[$name][0])) === null) return null;
        $d = json_decode($roh, true);
        $w = is_array($d) ? ($d[self::FRUEHER[$name][1]] ?? null) : false;
        return $w === null || (is_int($w) && $w > 0) ? $w : false;
    }

    /** Gilt nur noch der frühere Wert, und ist er unlesbar? */
    private function unklar(string $name): bool { return !isset(($this->werte() ?? [])['basis.' . $name]) && $this->bisher($name) === false; }

    /** Löschen, was davor liegt; null = nichts löschen. */
    public function grenze(string $name, ?int $jetzt = null): ?int { return $this->unklar($name) ? null : $this->regeln()->grenze($name, $this->bisher($name) ?: null, $jetzt); }
    /** Dasselbe als Datum für Spalten mit Tagen. */
    public function tag(string $name, ?int $jetzt = null): ?string { return $this->unklar($name) ? null : $this->regeln()->tag($name, $this->bisher($name) ?: null, $jetzt); }
    /** Wann verschwindet, was seit $seit zählt? null = nicht von selbst. */
    public function endet(string $name, int $seit, ?int $jetzt = null): ?int { return $this->unklar($name) ? null : $this->regeln()->endet($name, $seit, $this->bisher($name) ?: null, $jetzt); }
    /** „30 Tage“ oder „unbegrenzt“, zum Anzeigen. */
    public function text(string $name): string { return $this->unklar($name) ? 'unbegrenzt' : $this->regeln()->text($name, $this->bisher($name) ?: null); }

    /**
     * Zeilen der Basis für die Übersicht, nur was benutzt wird; $zahlen = auch zählen, wie viel Platz es braucht.
     * @return list<array<string,mixed>>
     */
    public function zeilen(bool $zahlen): array {
        $r = $this->regeln();
        $da = ['hausbesuche' => $hb = is_file($this->datei('hausbesuche')), 'ausdruck' => $hb, 'ausdruck-ersetzt' => $hb, 'ausdruck-wartend' => $hb, 'besuchsdoku' => $hb, 'ziffern' => $hb,
            'kontaktliste' => is_file($this->datei('kontaktliste')), 'unterwegs-touren' => is_file($this->datei('unterwegs')), 'notruf' => $this->db->setting('notruf') !== null,
            'vertretungsanfragen' => $this->db->setting('zeiten.mailauftraege') !== null];
        $aus = [];
        foreach (array_keys(self::BASIS) as $name) {
            if (!($da[$name] ?? true)) continue;
            $z = $r->auskunft($name, $this->bisher($name) ?: null);
            if ($this->unklar($name)) $z = ['wert' => null, 'nach' => ''] + $z;
            $w = $zahlen ? $r->zahlen($name, fn(): iterable => $this->posten($name), $this->bisher($name) ?: null) : null;
            if ($w !== null) $w['weg'] = (array)$w['weg'];
            $aus[] = ['was' => $z['was'], 'nach' => $z['nach'], 'link' => ''] + self::zeile(['zahlen' => $w] + $z, 'basis');
        }
        return $aus;
    }

    private function datei(string $name): string { return ($this->ordner ?? $this->db->directory) . '/' . $name . '.sqlite'; }

    /** Was der Frist unterliegt, je Eintrag [Zeit, Bytes]; Bytes geschätzt aus der Länge der Felder. Dieselben Bedingungen wie beim Löschen. */
    private function posten(string $name): iterable {
        $lesen = function (string $datei, string $sql): iterable {
            $pdo = new \PDO('sqlite:' . $this->datei($datei), null, null, [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 2]);
            foreach ($pdo->query($sql, \PDO::FETCH_NUM) as $z) yield $z;
        };
        $seit = static fn(array $alle, callable $ende): array => array_values(array_map(static fn(array $x): array => [$ende($x), strlen((string)json_encode($x))], $alle));
        $vorbei = static fn(array $alle, callable $ende): array => array_values(array_filter($seit($alle, $ende), static fn(array $x): bool => $x[0] < strtotime(Zeiten::heute())));
        return match ($name) {
            'hausbesuche' => $lesen('hausbesuche', 'SELECT erledigt, LENGTH(grund) + LENGTH(mitnehmen) + LENGTH(danach) + LENGTH(davor) + 300 FROM besuche WHERE ' . Hausbesuche::FERTIG),
            'besuchsdoku' => $lesen('hausbesuche', "SELECT seit, LENGTH(inhalt) + LENGTH(quellen) + 200 FROM dokus WHERE stand = 'fertig'"),
            'ausdruck' => $lesen('hausbesuche', "SELECT MAX(gedruckt, besucht), groesse FROM drucke WHERE rid > 0 AND ersetzt = 0 AND NOT EXISTS (SELECT 1 FROM besuche b WHERE b.rid = drucke.rid AND b.stand = 'offen')"),
            'ausdruck-ersetzt' => $lesen('hausbesuche', 'SELECT ersetzt, groesse FROM drucke WHERE rid > 0 AND ersetzt > 0'),
            'ausdruck-wartend' => $lesen('hausbesuche', 'SELECT zeit, groesse FROM drucke WHERE rid = 0'),
            'ziffern' => $lesen('hausbesuche', "SELECT CAST(strftime('%s', tag) AS INTEGER), 80 FROM merker"),
            'kontaktliste' => $lesen('kontaktliste', "SELECT erledigt, LENGTH(text) + LENGTH(davor) + 200 FROM punkte WHERE stand = 'erledigt'"),
            'unterwegs-touren' => $lesen('unterwegs', "SELECT geholt, LENGTH(besuche) + 150 FROM touren WHERE stand <> 'offen'"),
            'notruf' => array_map(static fn(array $z): array => [(int)$z['t'], 600], $this->db->query("SELECT beginn / 1000 AS t FROM notrufe")->fetchAll()),
            'kartenprotokoll' => (new AuditLog($this->ordner ?? $this->db->directory))->kartenPosten(),
            'schliessungen' => [...$vorbei(($z = new Zeiten($this->db))->ereignisse(), static fn(array $x): int => (int)strtotime($x['bis'])),
                ...$vorbei($z->vertretungen(), static fn(array $x): int => (int)strtotime(end($x['zeitraeume'])['bis'] ?? 'today'))],
            'vertretungsanfragen' => $seit((new Vertretungsanfrage(new Zeiten($this->db), $this->db))->auftraege(), static fn(array $x): int => (int)($x['seit'] ?? 0)),
        };
    }

    // ---- Ändern ---------------------------------------------------------------------------------------------------------

    /** Kürzen gilt erst nach so vielen Sekunden; bis dahin lässt es sich zurücknehmen. */
    public const SPAETER = 86400;
    private const IN_TAGEN = ['tage' => 1, 'monate' => 30.5, 'jahre' => 366, 'quartale' => 91.5];

    /**
     * Was für eine Zeile gespeichert ist. 0 = unbegrenzt. marke = was die Seite gezeigt hat; passt sie beim Speichern nicht mehr, hat inzwischen jemand anderes geändert.
     * @param array<string,mixed> $werte aus werte()
     * @return array{gilt:int,ziel:int,ab:int,marke:string}
     */
    public static function lage(array $z, array $werte, ?int $jetzt = null): array {
        $modul = $z['wert'] ?? 0;
        $k = ($z['wie'] ?? '') !== '' ? $z['wie'] : $z['kennung'];
        if (!array_key_exists($k, $werte)) return ['gilt' => $modul, 'ziel' => $modul, 'ab' => 0, 'marke' => $modul . '@'];
        $e = $werte[$k];
        $zahl = static fn(mixed $x): bool => is_int($x) && $x >= 0 && $x <= 36500;
        // Ungültig gespeichert: Es wird nichts gelöscht, also gilt „unbegrenzt“.
        if (!is_array($e) || !$zahl($e['wert'] ?? null) || !is_int($e['ab'] ?? null) || !(($e['vorher'] ?? null) === null || $zahl($e['vorher']))) return ['gilt' => 0, 'ziel' => 0, 'ab' => 0, 'marke' => 'ungueltig'];
        $min = static fn(int $w): int => $w === 0 ? 0 : max($w, (int)$z['min']);
        $wartet = $e['ab'] > ($jetzt ?? time());
        return ['gilt' => $min($wartet ? ($e['vorher'] ?? $modul) : $e['wert']), 'ziel' => $min($e['wert']), 'ab' => $wartet ? $e['ab'] : 0, 'marke' => $e['wert'] . '@' . $e['ab']];
    }

    /** Werte für die Auswahl einer Zeile, 0 = unbegrenzt zuletzt. @return list<int> */
    public function stufen(array $z, int $ziel): array {
        [$modul, $name] = explode('.', $z['kennung'], 2);
        return (new \PraxisherzFristen($modul, [$name => array_intersect_key($z, ['einheit' => 1, 'vorgabe' => 1, 'min' => 1, 'max' => 1, 'unbegrenzt' => 1])], null))->stufen($name, $ziel);
    }

    /** „morgen, 14:30 Uhr“ oder „am 03.02., 14:30 Uhr“ */
    public static function wann(int $ab, ?int $jetzt = null): string {
        $jetzt ??= time();
        $tag = match (date('Y-m-d', $ab)) { date('Y-m-d', $jetzt) => 'heute', date('Y-m-d', (int)strtotime('tomorrow', $jetzt)) => 'morgen', default => 'am ' . date('d.m.', $ab) };
        return $tag . ', ' . date('H:i', $ab) . ' Uhr';
    }

    /**
     * Auswahl der Seite speichern: Längeres gilt gleich, Kürzeres nach 24 Stunden und nur mit $sicher. Alles oder nichts.
     * @param list<array<string,mixed>> $zeilen alle Zeilen mit Kennung (Basis und Auskunft der Module) @param array<string,string> $neu Kennung => Wert, 0 = unbegrenzt @param array<string,string> $marken was die Seite zeigte
     * @return array{fragen:list<array{zeile:array<string,mixed>,wert:int}>, laenger:list<string>, kuerzer:list<string>, ab:int} fragen nicht leer = nichts gespeichert, erst bestätigen lassen
     */
    public function speichern(array $zeilen, array $neu, array $marken, bool $sicher, ?int $jetzt = null): array {
        $jetzt ??= time();
        return $this->db->transaction(function () use ($zeilen, $neu, $marken, $sicher, $jetzt): array {
            $werte = $this->werte();
            if ($werte === null) throw new Problem('Die gespeicherten Löschfristen sind nicht lesbar. Solange wird nichts gelöscht und nichts geändert.', 500);
            $aus = ['fragen' => [], 'laenger' => [], 'kuerzer' => [], 'ab' => $jetzt + self::SPAETER];
            $ziele = [];
            $mit = array_column($zeilen, null, 'kennung');
            foreach ($mit as $k => $z) $ziele[$k] = self::lage($z, $werte, $jetzt)['ziel'];
            foreach ($neu as $k => $w) {
                $k = (string)$k;
                $z = $mit[$k] ?? null;
                if ($z === null || $z['fest'] !== '' || $z['wie'] !== '') throw new Problem('Diese Löschfrist gibt es nicht mehr. Bitte neu prüfen (Drehpfeil oben).', 409);
                $l = self::lage($z, $werte, $jetzt);
                if (!is_string($w) || !ctype_digit($w) || strlen($w) > 5 || !in_array((int)$w, $this->stufen($z, $l['ziel']), true)) throw new Problem('„' . $z['was'] . '“: Dieser Wert ist nicht möglich.', 422);
                $w = (int)$w;
                if ($w === $l['ziel'] && $l['marke'] !== 'ungueltig') continue;
                // Nur gezeigt, nicht angefasst: Der Wert gehört zur alten Anzeige, ein anderer hat ihn inzwischen geändert.
                if (($marken[$k] ?? '') !== $l['marke']) {
                    if (str_starts_with($marken[$k] ?? '', $w . '@')) continue;
                    throw new Problem('„' . $z['was'] . '“ wurde inzwischen an anderer Stelle geändert. Es wurde nichts gespeichert.', 409);
                }
                $kuerzer = $w !== 0 && ($l['gilt'] === 0 || $w < $l['gilt']);
                if ($kuerzer && !$sicher) $aus['fragen'][] = ['zeile' => $z, 'wert' => $w];
                $werte[$k] = $kuerzer ? ['wert' => $w, 'ab' => $jetzt + self::SPAETER, 'vorher' => $l['gilt']] : ['wert' => $w, 'ab' => 0, 'vorher' => null];
                $ziele[$k] = $w;
                $aus[$kuerzer ? 'kuerzer' : 'laenger'][] = $k;
            }
            $this->abhaengig($mit, $ziele, [...$aus['laenger'], ...$aus['kuerzer']]);
            // Beginnt ein Kürzen neu zu warten, warten die davon abhängigen mit: Sonst löschten sie schon mit, was hier noch bleiben soll
            foreach ($aus['kuerzer'] as $k) foreach ($mit as $a => $z) {
                if (self::haengt($mit, (string)$a, $k) && ($werte[$a]['ab'] ?? 0) > $jetzt) $werte[$a]['ab'] = $aus['ab'];
            }
            if (!$aus['fragen'] && ($aus['laenger'] || $aus['kuerzer'])) $this->merken($werte);
            return $aus;
        });
    }

    /**
     * Ein Kürzen, das noch nicht gilt, zurücknehmen. Wartet eine Frist, die davon abhängt, ebenfalls mit einem Kürzen und wäre sie nun zu kurz, wird auch das zurückgenommen:
     * Sonst löschte sie mit, was gerade bleiben soll (ein Hausbesuch nimmt seine Dokumentation mit). @return list<string> Kennungen; leer = es gibt nichts (mehr) zurückzunehmen
     */
    public function zuruecknehmen(array $zeilen, string $kennung, ?int $jetzt = null): array {
        return $this->db->transaction(function () use ($zeilen, $kennung, $jetzt): array {
            $mit = array_column($zeilen, null, 'kennung');
            $werte = $this->werte();
            if ($werte === null) return [];
            $weg = [];
            for ($offen = [$kennung]; $offen;) {
                $k = (string)array_shift($offen);
                if (!isset($mit[$k]) || ($l = self::lage($mit[$k], $werte, $jetzt))['ab'] === 0) continue;
                $werte[$k] = ['wert' => $l['gilt'], 'ab' => 0, 'vorher' => null];
                $weg[] = $k;
                $tage = self::tage($mit[$k], $l['gilt']);
                foreach ($mit as $a => $z) {
                    if (self::haengt($mit, (string)$a, $k) && self::tage($z, self::lage($z, $werte, $jetzt)['ziel']) < $tage) $offen[] = $a;
                }
            }
            if ($weg) $this->merken($werte);
            return $weg;
        });
    }

    /** Darf die Frist $a nicht kürzer sein als $k? */
    private static function haengt(array $mit, string $a, string $k): bool { return in_array($k, $mit[$a]['nicht_kuerzer_als'], true) || in_array($a, $mit[$k]['nicht_laenger_als'], true); }

    private static function tage(array $z, int $wert): float { return $wert === 0 ? INF : $wert * self::IN_TAGEN[$z['einheit']]; }

    private function merken(array $werte): void {
        ksort($werte);
        $this->db->store(self::SCHLUESSEL, json_encode($werte, JSON_THROW_ON_ERROR));
        $this->db->store('fristen.ausstehend', '1');
    }

    /** „nicht kürzer als“ und „nicht länger als“ prüfen, nur wo jemand etwas geändert hat: Was vorher schon so war, bleibt. */
    private function abhaengig(array $mit, array $ziele, array $geaendert): void {
        $tage = static fn(string $k): float => self::tage($mit[$k], $ziele[$k]);
        foreach ($mit as $k => $z) foreach (['nicht_kuerzer_als' => 1, 'nicht_laenger_als' => -1] as $art => $richtung) foreach ($z[$art] as $anderer) {
            if (!isset($ziele[$anderer]) || !array_intersect([$k, $anderer], $geaendert)) continue;
            $a = $tage((string)$k); $b = $tage($anderer);
            if ($richtung === 1 ? $a >= $b : $a <= $b) continue;
            throw new Problem('„' . $z['was'] . '“ darf nicht ' . ($richtung === 1 ? 'kürzer' : 'länger') . ' bleiben als „' . $mit[$anderer]['was'] . '“. Bitte beide Fristen anpassen. Es wurde nichts gespeichert.', 422);
        }
    }

    // ---- Verteilen ------------------------------------------------------------------------------------------------------

    /** Warten Module noch auf die gespeicherten Fristen? */
    public function ausstehend(?Connections $c): bool {
        if ($c === null || $this->ruht()) return false;
        $f = $c->status()['fristen'] ?? null;
        // nie etwas eingestellt (oder verloren): nichts überschreiben; nur eine Bestätigung nach dem Zurückspielen muss noch ankommen
        if ($this->db->setting(self::SCHLUESSEL) === null) return ($f['ruht'] ?? false) && $this->db->setting('fristen.ausstehend') === '1';
        $p = $this->paket();
        return $p !== null && ($f === null || $f['stand'] !== $p['stand'] || $f['ruht']);
    }

    /** Alle Module bekommen die gespeicherten Fristen; scheitert es, bleibt „ausstehend“ und taeglich() versucht es wieder. */
    public function verteilen(?Connections $c, bool $bestaetigt = false): bool {
        if ($c === null || $this->ruht() || ($p = $this->paket()) === null || ($p['werte'] == new \stdClass() && !$bestaetigt)) return false;
        try {
            if (($c->status()['fristen'] ?? null) === null) throw new Problem('Der Verbindungsdienst kennt die Löschfristen noch nicht.', 503);
            $c->saveFristen($p);
            $this->db->store('fristen.ausstehend', '0');
            return true;
        } catch (Problem) {
            if ($this->db->setting('fristen.ausstehend') !== '1') $this->db->store('fristen.ausstehend', '1');
            return false;
        }
    }

    /** Beim Öffnen der Startseite: Steht noch etwas aus, höchstens alle zehn Minuten nachholen. */
    public function nachholen(?Connections $c, ?int $jetzt = null): void {
        try {
            $jetzt ??= time();
            if (!$this->ausstehend($c) || $jetzt - (int)$this->db->setting('fristen.versuch') < 600) return;
            $this->db->store('fristen.versuch', (string)$jetzt);
            $this->verteilen($c, true);      // ausstehend() hat geprüft, dass ein leeres Paket nur eine Bestätigung ist
        } catch (\Throwable) { /* beim nächsten Aufruf */ }
    }

    /** Haben die Module andere Werte, als hier gespeichert sind? So ist es nach dem Zurückspielen der Basis: Beim Verbindungsdienst liegt der neuere Stand. */
    public function fremd(?Connections $c): bool {
        $stand = $c?->status()['fristen']['stand'] ?? '';
        return $stand !== '' && ($p = $this->paket()) !== null && $p['stand'] !== $stand;
    }

    /**
     * Was die Seite für Module zeigt, hier aber nicht gespeichert ist, festhalten. Ohne das fiele es beim nächsten Verteilen still auf die vielleicht kürzere Vorgabe zurück.
     * @param list<array<string,mixed>> $zeilen wie bei speichern()
     */
    public function festhalten(array $zeilen): void {
        $this->db->transaction(function () use ($zeilen): void {
            $alt = $neu = $this->werte();
            if ($alt === null) return;
            foreach ($zeilen as $z) if (!str_starts_with($z['kennung'], 'basis.') && $z['fest'] === '' && $z['wie'] === '') $neu += [$z['kennung'] => ['wert' => $z['wert'] ?? 0, 'ab' => 0, 'vorher' => null]];
            if ($neu !== $alt) $this->merken($neu);
        });
    }

    /** Nach dem Zurückspielen einer Sicherung hat ein Admin die Fristen ($zeilen) angesehen: Sie gelten wieder. false = noch nicht bei den Modulen angekommen. */
    public function gelten(?Connections $c, array $zeilen = []): bool {
        if ($this->werte() === null) throw new Problem('Die gespeicherten Löschfristen sind nicht lesbar. Es wird weiter nichts gelöscht.', 500);
        if ($this->fremd($c)) $this->festhalten($zeilen);
        $f = ($this->ordner ?? $this->db->directory) . '/' . self::RUHEN;
        if ($this->ruht() && !@unlink($f)) throw new Problem('Das ließ sich nicht speichern. Es wird weiter nichts gelöscht.', 500);
        return $this->verteilen($c, true);
    }

    /**
     * Zusätzliche Felder einer Frist aus der Auskunft eines Moduls prüfen (wie check_frist in ueberblick.py); [] = schlichte Zeile eines älteren Moduls.
     * @return array<string,mixed>
     */
    public static function zeile(array $z, string $modul): array {
        $zahl = static fn(mixed $x): bool => is_int($x) && $x >= 0 && $x <= 36500;
        $kennung = static fn(mixed $x): bool => is_string($x) && preg_match('/^[a-z0-9-]{1,30}\.[a-z0-9_-]{1,40}$/D', $x) === 1;
        $wert = $z['wert'] ?? null;
        if (!$kennung($z['kennung'] ?? null) || !str_starts_with($z['kennung'], $modul . '.') || !in_array($z['einheit'] ?? null, ['tage', 'monate', 'jahre', 'quartale'], true)
            || !$zahl($z['vorgabe'] ?? null) || !$zahl($z['min'] ?? null) || !$zahl($z['max'] ?? null) || !($wert === null || ($zahl($wert) && $wert > 0))) return [];
        $aus = ['wert' => $wert] + array_intersect_key($z, ['kennung' => 1, 'einheit' => 1, 'vorgabe' => 1, 'min' => 1, 'max' => 1])
            + ['unbegrenzt' => ($z['unbegrenzt'] ?? false) === true, 'sicherung' => ($z['sicherung'] ?? true) !== false];
        foreach (['fest', 'hinweis', 'wie'] as $n) $aus[$n] = is_string($z[$n] ?? null) ? mb_substr($z[$n], 0, 300) : '';
        foreach (['nicht_kuerzer_als', 'nicht_laenger_als'] as $n) $aus[$n] = array_values(array_filter(array_slice((array)($z[$n] ?? []), 0, 10), $kennung));
        return $aus + ['zahlen' => self::zahlen($z['zahlen'] ?? null)];
    }

    /** Platzbedarf prüfen; stimmt etwas nicht, ist alles unbekannt (nie 0). @return array{anzahl:int,bytes:?int,je_tag:?int,alter:?int,weg:array<int,int>}|null */
    private static function zahlen(mixed $w): ?array {
        $gut = static fn(mixed $x): bool => is_int($x) && $x >= 0;
        if (!is_array($w) || !$gut($w['anzahl'] ?? null) || !is_array($w['weg'] ?? null) || count($w['weg']) > 20) return null;
        foreach (['bytes', 'je_tag', 'alter'] as $n) if (isset($w[$n]) && !$gut($w[$n])) return null;
        foreach ($w['weg'] as $k => $n) if (!is_int($k) || $k < 1 || !$gut($n)) return null;
        return ['anzahl' => $w['anzahl'], 'bytes' => $w['bytes'] ?? null, 'je_tag' => $w['je_tag'] ?? null, 'alter' => $w['alter'] ?? null, 'weg' => $w['weg']];
    }
}
