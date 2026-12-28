<?php
declare(strict_types=1);

namespace Praxisherz\Core;

/**
 * Luftlinie von der Praxis zur Anschrift des Patienten (Heimpatient: des Heims) und die Stufe des Wegegelds. Gerechnet wird hier auf dem Server; nur die Lage
 * einer Anschrift erfragt der Dienst praxisherz-entfernung (core/lib/praxisherz/entfernung.py) einmal bei der Adresssuche – mit Straße, Hausnummer, PLZ und Ort,
 * nie mit Namen. Gemerkt wird sie in hausbesuche.sqlite, Tabelle „orte“: Schlüssel ist ein Prüfwert der Anschrift, die Anschrift selbst steht dort nur, bis die
 * Antwort da ist (die der Praxis bleibt stehen). Kein Name, keine Kennung des Patienten. Ab Werk ausgeschaltet.
 */
final class Entfernung {
    // Grenzen des Wegegelds nach Luftlinie: [Obergrenze in Metern (eingeschlossen; null = darüber), Stufe].
    /** GOÄ § 8 (Wegegeld, Radius um die Praxisstelle), darüber § 9 (Reiseentschädigung). */
    public const GOAE = [[2000, 'bis 2 km'], [5000, 'über 2 bis 5 km'], [10000, 'über 5 bis 10 km'], [25000, 'über 10 bis 25 km'], [null, 'über 25 km (Reiseentschädigung nach § 9)']];
    private const OHNE = ['stand' => '', 'quelle' => '', 'kvb' => [], 'hzv' => []];

    /** Näher an einer Grenze soll ein Mensch nachsehen: So genau ist die Lage eines Hauses nicht. */
    public const KNAPP = 50;
    public const NENNUNG = 'Adresssuche: Photon (komoot), Daten © OpenStreetMap-Mitwirkende, ODbL';
    private const EINST = 'hausbesuche.entfernung';
    private const KEY = 'hausbesuche.entfernung.key';

    private string $key = '';

    public function __construct(private Database $db, private \PDO $pdo, private string $ordner) { Ziffern::$land = (new Zeiten($db))->feiertage()['land']; }

    // ---- Zonen der KV und der Hausarztverträge --------------------------------------------------------------------------------

    /**
     * Zonen mit ihren Kilometergrenzen aus den Zusatzinhalten (Feld „zonen“ neben den Ziffern, docs/REGELPAKETE.md), so wie sie an diesem Tag gelten.
     * Ohne sie oder in einem anderen Bundesland: leere Listen.
     * @return array{stand:string, quelle:string, kvb:list<array{0:?int,1:string}>, hzv:list<array{0:?int,1:string}>}
     */
    public static function zonen(string $tag = ''): array {
        static $da = [];
        $name = Ziffern::stand($tag !== '' ? $tag : date('Y-m-d'));
        $k = $name . '|' . Ziffern::$land . '|' . implode('|', Ziffern::$zusatz ?? []);
        if (isset($da[$k])) return $da[$k];
        foreach (Ziffern::zusatzdateien($name) as $f => $d) {
            if (!isset($d['zonen'])) continue;
            if (self::zonenGueltig($d['zonen'])) {
                if (Ziffern::meinLand($d['zonen']['land'])) return $da[$k] = $d['zonen'];
            } else error_log("Entfernung: Zonen in $f übergangen: unbekannter Aufbau.");
        }
        return $da[$k] = self::OHNE;
    }

    private static function zonenGueltig(mixed $z): bool {
        if (!is_array($z) || array_diff(array_keys($z), ['land', ...array_keys(self::OHNE)]) || !in_array($z['land'] ?? '', Ziffern::LAENDER, true)) return false;
        foreach (['stand', 'quelle'] as $k) if (!is_string($z[$k] ?? null) || preg_match('/^[^\p{C}<>]{1,300}$/uD', $z[$k]) !== 1) return false;
        foreach (['kvb' => '/^Z[1-9]$/D', 'hzv' => '/^[A-Z](?: \([^\p{C}<>()]{1,40}\))?$/uD'] as $k => $muster) {
            if (!is_array($z[$k] ?? null) || !array_is_list($z[$k]) || count($z[$k]) < 2 || count($z[$k]) > 9) return false;
            $vor = 0; $namen = [];
            foreach ($z[$k] as $i => $s) {
                if (!is_array($s) || array_keys($s) !== [0, 1] || !is_string($s[1]) || preg_match($muster, $s[1]) !== 1 || in_array($s[1], $namen, true)) return false;
                if ($i === count($z[$k]) - 1 ? $s[0] !== null : !is_int($s[0]) || $s[0] <= $vor || $s[0] > 100000) return false;
                $vor = $s[0]; $namen[] = $s[1];
            }
        }
        return true;
    }

    // ---- Rechnen --------------------------------------------------------------------------------------------------------------

    /** Luftlinie in Metern auf dem Ellipsoid WGS84 (Krümmung in der Mitte beider Orte; unter 50 km auf weniger als einen Meter genau). */
    public static function luftlinie(float $b1, float $l1, float $b2, float $l2): float {
        [$a, $e2] = [6378137.0, 0.00669437999014];
        $m = deg2rad(($b1 + $b2) / 2);
        $w = 1 - $e2 * sin($m) ** 2;
        return hypot(deg2rad($b2 - $b1) * $a * (1 - $e2) / $w ** 1.5, deg2rad($l2 - $l1) * $a / sqrt($w) * cos($m));
    }

    /** Stufe zu einer ungerundeten Entfernung in Metern; '' = keine Stufen bekannt. */
    public static function stufe(array $stufen, float $m): string {
        foreach ($stufen as [$bis, $name]) if ($bis === null || $m <= $bis) return $name;
        return '';
    }

    /** @return list<int> alle Grenzen in Metern */
    private static function grenzen(): array { return array_values(array_unique(array_filter(array_column([...self::GOAE, ...self::zonen()['kvb'], ...self::zonen()['hzv']], 0)))); }

    /** „3,4 km“; dicht an einer Grenze mit so vielen Stellen, dass die Zahl auf derselben Seite der Grenze steht wie die Stufe. */
    public static function km(float $m): string {
        for ($n = 1; $n <= 3; $n++) {
            $r = round($m / 1000, $n) * 1000;
            if (!array_filter(self::grenzen(), static fn(int $g): bool => ($m <= $g) !== (round($r) <= $g))) return number_format($m / 1000, $n, ',', '.') . ' km';
        }
        return 'knapp über ' . number_format($m / 1000, 0, ',', '.') . ' km';
    }

    /** Text der Stufe nach der Versicherung im Verzeichnis ('' | gesetzlich | privat | hzv); leer, solange die Zonen nicht geladen sind. */
    public static function text(float $m, string $vers): string {
        if ($vers === 'privat') return 'GOÄ ' . self::stufe(self::GOAE, $m);
        $s = self::stufe(self::zonen()[$vers === 'hzv' ? 'hzv' : 'kvb'], $m);
        return $s === '' ? '' : ($vers === 'hzv' ? 'HZV' : 'KVB') . ' Zone ' . $s;
    }

    /** Dasselbe, wenn nur die KVB-Zone von Hand eingetragen ist. */
    private static function textZone(string $zone, string $vers): string {
        if ($vers !== 'privat' && $vers !== 'hzv') return 'KVB Zone ' . $zone;
        $stufen = $vers === 'privat' ? self::GOAE : self::zonen()['hzv']; $was = $vers === 'privat' ? 'GOÄ' : 'HZV Zone'; $vor = 0;
        foreach ($stufen ? self::zonen()['kvb'] : [] as [$bis, $name]) {
            if ($name !== $zone) { $vor = $bis; continue; }
            $s = self::stufe($stufen, $vor + 0.001);          // liegt die ganze Zone in einer Stufe?
            if ($bis !== null && $s === self::stufe($stufen, $bis)) return "$was $s";
            if ($vor === 0) break;
            return $was . ($vers === 'privat' ? ' über ' . str_replace('.', ',', (string)($vor / 1000)) . ' km (für die Stufe' : ' ' . substr($s, 0, 1) . ' oder höher (dafür') . ' bitte Kilometer eintragen)';
        }
        return $vers === 'privat' ? 'GOÄ: Für die Stufe bitte Kilometer eintragen' : 'HZV: Für die Zone bitte Kilometer eintragen';
    }

    // ---- Anschrift ------------------------------------------------------------------------------------------------------------

    /** Anfang einer Zeile (oder der Rest hinter der Hausnummer), der nicht zur Straße gehört: Personen, Stockwerk, Wohnung, Gebäudeteil, Heim, Ortsteil. „Stockacher Str.“ und „Frau-Holle-Weg“ sind Straßen. */
    private const ZUSATZ = '/^(?:[(\/|–-]\s*)*(?:c\/o|z\.? ?hd|z\. ?h|bei (?!de[rmn]\b|sankt\b|st\.)|\d{1,2}\. ?(?:stock\pL*|og|ug|etage|\pL*geschoss)|(?:herrn?|frau|familie|fam|zimmer|zi|postfach|haus|hinterhaus|vorderhaus|rückgebäude|rgb|nebengebäude|seitengebäude|gebäude|block|aufgang|eingang'
        . '|treppe|tür|top|wohnung|whg|we|app|apt|appartement|apartment|station|wohnbereich|bereich|stock|stockwerk|etage|og|eg|ug|dg|\pL+geschoss|ortsteil|ot|tel|telefon|handy|klingel|residenz|(?:senioren|pflege|alten|alters)\pL*(?:heim|haus|zentrum|stift|residenz|wohnen))(?![\pL-]))/iu';
    /** Straße und die erste Hausnummer dahinter („5“, „12 a“, „3-5“, „12/1“, „5 1/2“), dann der Rest der Zeile. Eine Zahl mit Punkt gehört zum Namen („17. Juni“). */
    private const HAUS = '/^((?:\D|\d{1,3}\.(?=\s*\pL))*?)\s*((?!0)\d{1,4}(?: 1\/[2-4]| ?[½¼¾])?(?: ?(?!c\/o)[a-z](?![\pL\pN.]))?(?: ?[-–\/+&] ?(?!c\/o)(?:\d{1,4}(?: ?[a-z](?![\pL\pN.]))?|[a-z](?![\pL\pN.])))?)(?![\pL\pN.])\s*(.*)$/iu';
    private const AUSLAND = '/^(?:österreich|austria|schweiz|suisse|svizzera|italien|italia|frankreich|france|spanien|españa|tschechien|tschechische republik|polen|kroatien|slowenien|ungarn|luxemburg|belgien|niederlande|dänemark|türkei|griechenland|liechtenstein)$/iu';

    /**
     * Straße, Hausnummer, PLZ und Ort aus der Anschrift; null = zu ungenau. Nur das kann hinausgehen, deshalb streng: Zusätze und alles hinter der Hausnummer bleiben weg,
     * und steht vor der PLZ etwas Unbekanntes ohne Hausnummer, wird nicht darüber weitergesucht (dort steht der Name).
     * @return ?array{0:string,1:string,2:string,3:string}
     */
    public static function teile(string $anschrift): ?array {
        $a = (string)preg_replace('/(?<=\S)(?<!\bD)(?<!\bDE)[^\S\r\n]+(?=(?:DE?[ -]{0,3})?\d{5}[^\S\r\n]+\pL)/u', "\n", $anschrift);          // „Musterweg 3 12345 Musterstadt“
        $z = array_values(array_filter(array_map(static fn(string $t): string => trim((string)preg_replace('/\s+/u', ' ', $t), ' .'), preg_split('/\R|[,;]/u', $a) ?: []), 'strlen'));
        if (preg_grep(self::AUSLAND, $z)) return null;
        foreach (array_reverse($z, true) as $i => $t) {
            if (!preg_match('/^(?:DE?[ -]{0,3})?(\d{5}) (\pL[\pL .()\/\'’-]*)$/iu', $t, $ort)) continue;
            for ($j = $i - 1; $j >= 0; $j--) {
                if (preg_match(self::ZUSATZ, $z[$j])) continue;
                if (!preg_match(self::HAUS, $z[$j], $m) || preg_match('/^(?:19|20)\d\d$/D', $m[2]) || preg_match('/\d/', $m[3]) && !preg_match(self::ZUSATZ, $m[3])) return null;
                $str = trim((string)preg_replace('/(?:\bhaus)?\bnr\.?\s*$/iu', '', $m[1]), " -–/");
                $nr = str_replace(['½', '¼', '¾', '–', '&'], [' 1/2', ' 1/4', ' 3/4', '-', '+'], mb_strtolower($m[2]));
                $nr = (string)preg_replace(['/ (?=1\/[2-4]$|3\/4$)/', '/ /', '/_/'], ['_', '', ' '], $nr);
                return preg_match('/\pL/u', $str) ? [$str, $nr, $ort[1], trim($ort[2])] : null;
            }
            return null;
        }
        return null;
    }

    /** Prüfwert der Anschrift mit einem Schlüssel dieses Servers: Aus der Tabelle allein lässt sich keine Anschrift erraten. */
    private function schluessel(string $anschrift): string {
        if ($this->key === '') $this->key = (string)$this->db->setting(self::KEY);
        if (strlen($this->key) !== 64) {          // zwei Seiten zugleich: der erste Schlüssel gilt
            $this->db->query('INSERT INTO settings (key, value, updated_at) VALUES (?, ?, ?) ON CONFLICT (key) DO NOTHING', [self::KEY, bin2hex(random_bytes(32)), time()]);
            $this->key = (string)$this->db->setting(self::KEY);
        }
        $norm = static fn(string $w): string => (string)preg_replace('/[^\p{L}\p{N}]+/u', '', str_replace(['ß', 'ä', 'ö', 'ü', 'strasse'], ['ss', 'ae', 'oe', 'ue', 'str'], mb_strtolower($w)));
        $t = self::teile($anschrift);
        // Die Hausnummer bleibt, wie sie ist: „1-3“ ist nicht „13“
        return hash_hmac('sha256', $t ? $norm($t[0]) . "|$t[1]|$t[2]|" . $norm($t[3]) : '?' . $norm($anschrift), hex2bin($this->key));
    }

    private function zeile(string $s): ?array {
        $st = $this->pdo->prepare('SELECT * FROM orte WHERE schluessel = ?');
        $st->execute([$s]);
        return $st->fetch() ?: null;
    }

    private function tun(string $sql, array $werte = []): int { $st = $this->pdo->prepare($sql); $st->execute($werte); return $st->rowCount(); }

    /** Den Dienst wecken (praxisherz-entfernung.path). */
    private function anstoss(): void { @touch($this->ordner . '/entfernung.anstoss'); }

    /** Zum Fragen vormerken. $wenn = nur in diesem Stand der Zeile, damit viele gleichzeitig geöffnete Seiten eine Antwort nicht wieder verwerfen. */
    private function vormerken(string $s, array $teile, string $wenn = '1 = 1'): void {
        $n = $this->tun("INSERT INTO orte (schluessel, stand, adresse, seit) VALUES (?, 'wartet', ?, CAST(? AS INTEGER))
            ON CONFLICT (schluessel) DO UPDATE SET stand = 'wartet', adresse = excluded.adresse, seit = excluded.seit, breite = NULL, laenge = NULL, gefunden = '', gefragt = 0, versuche = 0 WHERE $wenn", [$s, implode("\t", $teile), time()]);
        if ($n > 0) $this->anstoss();
    }

    // ---- Einstellung und Lage der Praxis --------------------------------------------------------------------------------------

    /** @return array{an:bool, breite:?float, laenge:?float, fuer:string} breite/laenge = von Hand, nur für die Anschrift, bei der sie eingetragen wurden */
    private static function einst(Database $db): array {
        $d = json_decode((string)$db->setting(self::EINST), true);
        $d = is_array($d) ? $d : [];
        $da = is_numeric($d['breite'] ?? null) && is_numeric($d['laenge'] ?? null);
        return ['an' => ($d['an'] ?? null) === true, 'breite' => $da ? (float)$d['breite'] : null, 'laenge' => $da ? (float)$d['laenge'] : null, 'fuer' => (string)($d['fuer'] ?? '')];
    }

    public static function an(Database $db): bool { return self::einst($db)['an']; }

    private function praxisAnschrift(): string {
        $d = json_decode((string)$this->db->setting('praxis.anschrift'), true);
        return is_array($d) ? trim((string)($d['street'] ?? '') . "\n" . (string)($d['city'] ?? '')) : '';
    }

    private static function grad(string $v, float $von, float $bis, string $was): float {
        $v = str_replace(',', '.', trim($v));
        if (!preg_match('/^\d{1,2}\.\d{3,12}$/D', $v) || (float)$v < $von || (float)$v > $bis) throw new \InvalidArgumentException("$was: bitte als Zahl mit mindestens drei Nachkommastellen, z. B. " . ($was === 'Breite' ? '48,13712' : '11,57541') . '.');
        return (float)$v;
    }

    /** Schalter und Lage der Praxis von Hand (beide Felder leer = über die Adresssuche). */
    public function einstellen(bool $an, string $breite, string $laenge): void {
        $hand = trim($breite . $laenge) !== '';
        $neu = ['an' => $an] + ($hand ? ['breite' => self::grad($breite, 47, 55.2, 'Breite'), 'laenge' => self::grad($laenge, 5.5, 15.5, 'Länge'), 'fuer' => $this->schluessel($this->praxisAnschrift())] : []);
        $this->db->store(self::EINST, (string)json_encode($neu, JSON_THROW_ON_ERROR));
        if (!$an) $this->tun("DELETE FROM orte WHERE stand = 'wartet' AND hand = ''");          // ausgeschaltet: nichts mehr hinausgeben
        if (!$an) $this->tun("UPDATE orte SET stand = 'offen', adresse = '' WHERE stand = 'wartet'");
        $this->praxis();
    }

    /**
     * Lage der Praxis: von Hand, sonst aus der Adresssuche (eine neue Anschrift wird neu gefragt).
     * @return array{stand:string, breite:?float, laenge:?float, anschrift:string, gefunden:string, seit:int, versuche:int} stand: hand|ok|ungefaehr|wartet|nicht|ungenau|fehlt|aus
     */
    public function praxis(): array {
        $e = self::einst($this->db);
        $a = $this->praxisAnschrift();
        $o = ['stand' => 'fehlt', 'breite' => null, 'laenge' => null, 'anschrift' => str_replace("\n", ', ', $a), 'gefunden' => '', 'seit' => 0, 'versuche' => 0];
        if ($e['breite'] !== null && $e['fuer'] === $this->schluessel($a)) return ['stand' => 'hand', 'breite' => $e['breite'], 'laenge' => $e['laenge']] + $o;
        if ($a === '') return $o;
        if (!$t = self::teile($a)) return ['stand' => 'ungenau'] + $o;
        $z = $this->zeile('praxis');
        if (!$z || $z['adresse'] !== implode("\t", $t)) {
            if (!$e['an']) return ['stand' => 'aus'] + $o;
            $this->vormerken('praxis', $t, 'orte.adresse <> excluded.adresse');
            $z = $this->zeile('praxis');
        }
        $da = $z['breite'] !== null && $z['laenge'] !== null;
        return ['stand' => $z['stand'], 'breite' => $da ? (float)$z['breite'] : null, 'laenge' => $da ? (float)$z['laenge'] : null, 'gefunden' => $z['gefunden'], 'seit' => (int)$z['seit'], 'versuche' => (int)$z['versuche']] + $o;
    }

    public function praxisNeu(): void {
        if (self::an($this->db) && $t = self::teile($this->praxisAnschrift())) $this->vormerken('praxis', $t);
    }

    // ---- Eine Anschrift -------------------------------------------------------------------------------------------------------

    /**
     * Entfernung zu einer Anschrift. Fehlt sie und ist die Berechnung eingeschaltet, wird sie hier vorgemerkt – also nur für Anschriften, die gerade jemand ansieht.
     * $fragen = false: nur, was schon da ist (Liste fürs Handy).
     * @return array{stand:string, m:?float, zone:string, wer:string, ungefaehr:bool, umzug:bool} umzug = Handeintrag aus der Zeit, als die Praxis eine andere Anschrift hatte
     *     stand: leer (keine Anschrift) | aus | ungenau | wartet | spaeter | praxis (Lage der Praxis fehlt) | nicht | ok | hand
     */
    public function fuer(string $anschrift, bool $fragen = true): array {
        $o = ['stand' => 'leer', 'm' => null, 'zone' => '', 'wer' => '', 'ungefaehr' => false, 'umzug' => false];
        if (trim($anschrift) === '') return $o;
        $s = $this->schluessel($anschrift);
        $z = $this->zeile($s);
        if ($z && $z['hand'] !== '') return ['stand' => 'hand', 'm' => is_numeric($z['hand']) ? (float)$z['hand'] : null, 'zone' => is_numeric($z['hand']) ? '' : $z['hand'], 'wer' => $z['hand_wer'], 'umzug' => $z['hand_praxis'] !== $this->schluessel($this->praxisAnschrift())] + $o;
        $da = $z && $z['breite'] !== null && $z['laenge'] !== null;
        $an = self::an($this->db);
        if (!$da && !$an) return ['stand' => 'aus'] + $o;
        if (!$t = self::teile($anschrift)) return ['stand' => 'ungenau'] + $o;
        // Die Anschrift der Praxis geht für sich hinaus, eine Anschrift aus dem Verzeichnis erst, wenn die Lage der Praxis feststeht
        $p = $this->praxis();
        if ($p['breite'] === null) return ['stand' => !$an ? 'aus' : ($p['stand'] === 'wartet' ? ($p['versuche'] > 0 ? 'spaeter' : 'wartet') : 'praxis')] + $o;
        if (!$z || $z['stand'] === 'offen') { if ($fragen) $this->vormerken($s, $t, "orte.stand = 'offen'"); return ['stand' => 'wartet'] + $o; }
        if (!$da) return ['stand' => $z['stand'] === 'wartet' ? ((int)$z['versuche'] > 0 ? 'spaeter' : 'wartet') : 'nicht'] + $o;
        $m = self::luftlinie($p['breite'], $p['laenge'], (float)$z['breite'], (float)$z['laenge']);
        return ['stand' => 'ok', 'm' => $m, 'ungefaehr' => $z['stand'] === 'ungefaehr' || $p['stand'] === 'ungefaehr'] + $o;
    }

    /** Warum ein Mensch nachsehen soll, '' = nicht nötig. Nur die Grenzen, die für diese Versicherung gelten. */
    public static function hinweis(array $f, string $vers): string {
        if (!empty($f['umzug'])) return 'andere Praxisanschrift als beim Eintragen';
        if ($f['stand'] !== 'ok') return '';
        if ($f['ungefaehr']) return 'Lage nur ungefähr';
        foreach (match ($vers) { 'privat' => self::GOAE, 'hzv' => self::zonen()['hzv'], default => self::zonen()['kvb'] } as [$g]) if ($g !== null && abs($f['m'] - $g) < self::KNAPP) return 'dicht an der Grenze ' . $g / 1000 . ' km';
        return '';
    }

    /** Von Hand: Kilometer (Luftlinie) oder nur die KVB-Zone; beides leer = Handeintrag entfernen. Gilt für die Anschrift, also auch für andere Patienten dort. */
    public function handSetzen(string $anschrift, string $km, string $zone, string $wer): void {
        if (trim($anschrift) === '') throw new \InvalidArgumentException('Es ist keine Anschrift eingetragen.');
        $km = str_replace(',', '.', (string)preg_replace('/\s*km$/i', '', trim($km)));
        if ($km !== '' && (!preg_match('/^\d{1,3}(\.\d{1,3})?$/D', $km) || (float)$km > 500)) throw new \InvalidArgumentException('Entfernung: bitte Kilometer eintragen, z. B. 3,4.');
        if ($zone !== '' && !in_array($zone, array_column(self::zonen()['kvb'], 1), true)) throw new \InvalidArgumentException('Diese Zone gibt es nicht.');
        if ($km !== '' && $zone !== '' && self::stufe(self::zonen()['kvb'], round((float)$km * 1000)) !== $zone) throw new \InvalidArgumentException('Kilometer und Zone passen nicht zusammen. Bitte nur eins von beiden eintragen.');
        $hand = $km !== '' ? (string)(int)round((float)$km * 1000) : $zone;
        $s = $this->schluessel($anschrift);
        $this->tun("INSERT INTO orte (schluessel, stand, hand, hand_wer, hand_praxis, seit) VALUES (?, 'offen', ?, ?, ?, CAST(? AS INTEGER)) ON CONFLICT (schluessel) DO UPDATE SET hand = excluded.hand, hand_wer = excluded.hand_wer, hand_praxis = excluded.hand_praxis",
            [$s, $hand, $hand !== '' ? mb_substr($wer, 0, 80) : '', $hand !== '' ? $this->schluessel($this->praxisAnschrift()) : '', time()]);
        // Von Hand entschieden: Die Anschrift muss nicht mehr hinausgehen
        if ($hand !== '') $this->tun("UPDATE orte SET stand = 'offen', adresse = '' WHERE schluessel = ? AND stand = 'wartet'", [$s]);
        else $this->tun("DELETE FROM orte WHERE schluessel = ? AND stand = 'offen'", [$s]);
    }

    /** Dieselbe Anschrift auf Knopfdruck noch einmal fragen. */
    public function neu(string $anschrift): void {
        if (self::an($this->db) && ($t = self::teile($anschrift)) && $this->praxis()['breite'] !== null) $this->vormerken($this->schluessel($anschrift), $t);
    }

    /** Zeile bei der Anschrift: „3,4 km Luftlinie · KVB Zone Z2“. */
    public static function anzeige(array $f, string $vers): string {
        if ($f['m'] !== null) return self::km($f['m']) . ' Luftlinie' . (($t = self::text($f['m'], $vers)) !== '' ? " · $t" : '');
        return $f['zone'] !== '' ? self::textZone($f['zone'], $vers) : '';
    }

    // ---- Aufräumen ------------------------------------------------------------------------------------------------------------

    /** Lagen und Handeinträge zu Anschriften löschen, die niemand im Verzeichnis mehr hat (Patient gelöscht, umgezogen). */
    public function aufraeumen(): void {
        $da = $this->pdo->query("SELECT schluessel FROM orte WHERE schluessel <> 'praxis'")->fetchAll(\PDO::FETCH_COLUMN);
        if (!$da || ($alle = Verzeichnis::anschriften()) === null) return;
        $weg = array_fill_keys($da, true);
        foreach ($alle as $a) { unset($weg[$this->schluessel((string)$a['anschrift'])]); if (!$weg) return; }
        foreach (array_keys($weg) as $s) $this->tun('DELETE FROM orte WHERE schluessel = ?', [(string)$s]);
    }
}
