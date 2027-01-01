<?php
declare(strict_types=1);
namespace Praxisherz\Core;

/**
 * Öffnungszeiten der Praxis (Praxis → Öffnungszeiten): regelmäßige Sprech- und Telefonzeiten, Schließungen (Urlaub, Fortbildung,
 * geschlossen) und Sonderöffnungen mit Vertretung je Zeitraum, Feiertage je Bundesland mit eigener Auswahl und die Liste der
 * Vertretungspraxen. Gespeichert in settings (JSON); an die Module geht eine ausgerechnete Fassung (paket()) über die zentrale
 * Verbindung „zeiten“ (root-Dienst praxisherz-verbindungen). Keine Patientendaten.
 */
final class Zeiten {
    public const TAGE = ['mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag', 'sa' => 'Samstag', 'so' => 'Sonntag'];
    public const ARTEN = ['urlaub' => 'Urlaub', 'fortbildung' => 'Fortbildung', 'geschlossen' => 'Geschlossen', 'sonder' => 'Sonderöffnung'];
    /** Schließungen (alle Arten außer Sonderöffnung); sie können auch nur stundenweise gelten (Feld „stunden“). */
    public const SCHLIESSUNGEN = ['urlaub', 'fortbildung', 'geschlossen'];
    public const MAX_EREIGNISSE = 60;
    public const MAX_PRAXEN = 30;
    /** Ton der Vertretungsanfrage je Praxis (Wunsch des Nutzers 17.12.2026: freundlich-kollegial, gern persönlich). */
    public const STILE = ['kollegial' => 'Kollegial', 'persoenlich' => 'Persönlich (mit eigener Anrede)', 'foermlich' => 'Förmlich'];
    public const MAX_ABSCHNITTE = 8;
    public const MAX_DIENSTE = 100;
    public const NOTDIENST = 'Ärztlicher Bereitschaftsdienst: 116 117';
    /** Feiertage gehen für dieses und die nächsten zwei Jahre an die Module (Ansagen auch dann, wenn lange niemand die Seite öffnet). */
    public const JAHRE = 3;
    private const MONATE = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const ZIFFERN = ['null', 'eins', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun'];

    /** Heutiges Datum (Y-m-d, deutsche Zeit); in Tests überschreibbar. */
    public static ?string $heute = null;

    public function __construct(private Database $db) {}

    public static function heute(): string { return self::$heute ?? (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d'); }

    /** @var array<string,mixed>|null Gelesenes und Ausgerechnetes, nur innerhalb von amStueck() */
    private ?array $merk = null;

    /**
     * Viele Tage in einem Zug rechnen (Kalender, Vertretung, Paket): Einstellungen werden dabei nur einmal gelesen statt für jeden Tag neu. Jedes Speichern
     * verwirft das Gemerkte sofort; außerhalb wird immer frisch gelesen, damit Ändern und Speichern nie auf einem alten Stand aufsetzt.
     */
    public function amStueck(callable $f): mixed {
        if ($this->merk !== null) return $f();
        $this->merk = [];
        try {
            return $f();
        } finally {
            $this->merk = null;
        }
    }

    private function merke(string $key, callable $f): mixed {
        if ($this->merk === null) return $f();
        if (array_key_exists($key, $this->merk)) return $this->merk[$key];
        $wert = $f();
        return $this->merk[$key] = $wert;
    }

    private function lesen(string $key, array $vorgabe): array {
        return $this->merke('roh:' . $key, function () use ($key, $vorgabe): array {
            $d = json_decode((string)$this->db->setting('zeiten.' . $key), true);
            return is_array($d) ? $d : $vorgabe;
        });
    }

    private function schreiben(string $key, array $d): void {
        if ($this->merk !== null) $this->merk = [];
        $this->db->store('zeiten.' . $key, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    // ---- Lesen ------------------------------------------------------------------------------------------------------

    /** @return array{sprech: array<string,string>, telefon: array<string,string>} Zeiten je Tag als Text („08:00-12:00, 14:00-18:00“), leer = geschlossen bzw. wie Sprechzeiten */
    public function woche(): array {
        $d = $this->lesen('woche', []);
        $out = ['sprech' => [], 'telefon' => []];
        foreach (['sprech', 'telefon'] as $s) foreach (self::TAGE as $t => $_) $out[$s][$t] = is_string($d[$s][$t] ?? null) ? $d[$s][$t] : '';
        return $out;
    }

    /** @return list<array> Vertretungspraxen (id, name, strasse, ort, telefon, zusatz), nach Name */
    public function praxen(): array { return $this->merke('praxen', fn(): array => $this->praxenLesen()); }

    private function praxenLesen(): array {
        $out = array_values(array_map(fn($p) => $p + ['email' => '', 'fax' => '', 'hzv' => false, 'stil' => 'kollegial', 'anrede' => '', 'vz' => ''], array_filter($this->lesen('praxen', []), 'is_array')));
        foreach ($out as &$p) foreach (['strasse', 'ort'] as $f) $p[$f] = self::anschrift((string)($p[$f] ?? ''));   // auch früher gespeicherte
        unset($p);
        usort($out, fn($a, $b) => strcasecmp((string)$a['name'], (string)$b['name']));
        return $out;
    }

    public function praxis(string $id): ?array {
        foreach ($this->praxen() as $p) if ($p['id'] === $id) return $p;
        return null;
    }

    /** @return list<array> Schließungen und Sonderöffnungen, nach Beginn */
    public function ereignisse(): array { return $this->merke('ereignisse', fn(): array => $this->ereignisseLesen()); }

    private function ereignisseLesen(): array {
        $out = array_values(array_map(fn($e) => $e + ['stunden' => '', 'aushang' => '', 'google' => false, 'personal' => false], array_filter($this->lesen('ereignisse', []), 'is_array')));
        usort($out, fn($a, $b) => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
        return $out;
    }

    public function ereignis(string $id): ?array {
        foreach ($this->ereignisse() as $e) if ($e['id'] === $id) return $e;
        return null;
    }

    /** @return array{land:string, an:list<string>, aus:list<string>, telefon:bool, homepage:bool, google:bool} */
    public function feiertage(): array {
        $d = $this->lesen('feiertage', []);
        return ['land' => is_string($d['land'] ?? null) && isset(Feiertage::LAENDER[$d['land']]) ? $d['land'] : '',
            'an' => array_values(array_filter((array)($d['an'] ?? []), 'is_string')), 'aus' => array_values(array_filter((array)($d['aus'] ?? []), 'is_string')),
            'telefon' => ($d['telefon'] ?? true) === true, 'homepage' => ($d['homepage'] ?? true) === true, 'google' => ($d['google'] ?? true) === true];
    }

    /** Feiertage eines Jahres mit Feld „aktiv“ (geschlossen). */
    public function feiertagsliste(int $jahr): array {
        return $this->merke('feiertage:' . $jahr, function () use ($jahr): array {
            $f = $this->feiertage();
            return array_map(fn($t) => $t + ['aktiv' => Feiertage::aktiv($t, $f['an'], $f['aus'])], Feiertage::liste($f['land'], $jahr));
        });
    }

    /** Ist der Tag ein Feiertag, an dem die Praxis geschlossen hat? */
    private function feiertagAm(string $d): bool {
        $jahr = (int)substr($d, 0, 4);
        return isset($this->merke('frei:' . $jahr, fn(): array => array_flip(array_column(array_filter($this->feiertagsliste($jahr), fn($t) => $t['aktiv']), 'datum')))[$d]);
    }

    // ---- Prüfen und Speichern ---------------------------------------------------------------------------------------

    private static function text(mixed $v, string $was, int $max, bool $pflicht = false): string {
        $v = trim(preg_replace('/\s+/u', ' ', (string)$v) ?? '');
        if ($pflicht && $v === '') throw new Problem($was . ': bitte ausfüllen.', 422);
        if (mb_strlen($v) > $max) throw new Problem($was . ': höchstens ' . $max . ' Zeichen.', 422);
        if (preg_match('/[\x00-\x1f\x7f<>]/u', $v)) throw new Problem($was . ': unerlaubte Zeichen.', 422);
        return $v;
    }

    /** Mehrzeiliger Text (Aushang): Zeilenumbrüche bleiben, sonst wie text(). */
    public static function mehrzeilig(mixed $v, string $was, int $max): string {
        $v = trim(str_replace(["\r\n", "\r"], "\n", (string)$v));
        $v = (string)preg_replace(['/[ \t]+/u', '/\n{3,}/'], [' ', "\n\n"], $v);
        if (mb_strlen($v) > $max) throw new Problem($was . ': höchstens ' . $max . ' Zeichen.', 422);
        if (preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]/u', $v)) throw new Problem($was . ': unerlaubte Zeichen.', 422);
        return $v;
    }

    /** Datum aus „2026-12-23“ oder „23.12.2026“ als Y-m-d. */
    public static function datum(mixed $v, string $was): string {
        $v = trim((string)$v);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $v, $m)) $v = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2000 || (int)$m[1] > 2100) {
            throw new Problem($was . ': bitte ein Datum wie 23.12.2026 eingeben.', 422);
        }
        return $v;
    }

    /**
     * Zeitangabe „08:00-12:00, 14:00-18:00“ prüfen und einheitlich schreiben (Bindestrich, zweistellig). Leer = geschlossen.
     * @return list<string>
     */
    public static function fenster(string $text, string $was): array {
        $out = [];
        $letztes = -1;
        // Freie Schreibweisen: „8-12, 13-16 uhr“, „8 bis 12 Uhr und 14.30–18 h“ (gleiche Regeln in core.js, zeitenNormal)
        foreach (preg_split('/[,;\/]+|\bund\b/u', mb_strtolower($text)) ?: [] as $teil) {
            $teil = str_replace(['–', '—', 'bis'], '-', trim($teil));
            $teil = preg_replace('/uhr|h\b|\s+/u', '', $teil) ?? '';
            if ($teil === '') continue;
            if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?-(\d{1,2})(?:[:.](\d{2}))?$/D', $teil, $m)) throw new Problem($was . ': bitte so eingeben: 08:00-12:00, 14:00-18:00.', 422);
            $a = (int)$m[1] * 60 + (int)($m[2] ?? 0); $b = (int)$m[3] * 60 + (int)($m[4] ?? 0);
            if ((int)$m[1] > 23 || (int)$m[3] > 24 || (int)($m[2] ?? 0) > 59 || (int)($m[4] ?? 0) > 59 || $b > 1440 || $a >= $b) throw new Problem($was . ': Uhrzeit ungültig (' . $teil . ').', 422);
            if ($a < $letztes) throw new Problem($was . ': Zeiträume bitte der Reihe nach und ohne Überschneidung.', 422);
            $letztes = $b;
            $out[] = sprintf('%02d:%02d-%02d:%02d', intdiv($a, 60), $a % 60, intdiv($b, 60), $b % 60);
        }
        if (count($out) > 4) throw new Problem($was . ': höchstens vier Zeiträume.', 422);
        return $out;
    }

    public function wocheSpeichern(array $sprech, array $telefon): void {
        $d = ['sprech' => [], 'telefon' => []];
        foreach (self::TAGE as $t => $name) {
            $d['sprech'][$t] = implode(', ', self::fenster((string)($sprech[$t] ?? ''), 'Sprechzeiten ' . $name));
            $d['telefon'][$t] = implode(', ', self::fenster((string)($telefon[$t] ?? ''), 'Telefonzeiten ' . $name));
        }
        $this->schreiben('woche', $d);
    }

    /** Vertretungspraxen aus dem Verzeichnis: geänderte Namen, Nummern und Adressen übernehmen; gelöschte Einträge lösen nur die Verbindung. true = geändert. */
    public function praxenNachziehen(array $feste): bool {
        $neu = $alt = $this->lesen('praxen', []);
        foreach ($neu as $i => $p) {
            if (!is_array($p) || ($p['vz'] ?? '') === '') continue;
            $f = $feste[$p['vz']] ?? null;
            $neu[$i] = $f ? array_merge($p, self::ausVerzeichnis($f)) : ['vz' => ''] + $p;
        }
        if ($neu === $alt) return false;
        $this->schreiben('praxen', $neu);
        return true;
    }

    private static function ausVerzeichnis(array $f): array {
        return ['name' => $f['name'], 'telefon' => $f['telefon'], 'fax' => $f['fax'], 'email' => mb_strtolower($f['email'])];
    }

    public function praxisSpeichern(array $in): string {
        // Aus dem Verzeichnis gewählt: Name, Telefon, Fax und E-Mail kommen von dort (Praxis → Verzeichnis), nicht aus dem Formular.
        $vz = is_string($in['vz'] ?? null) ? $in['vz'] : '';
        if ($vz !== '') {
            $f = FesteEintraege::alle()[$vz] ?? null;
            if (!$f) throw new Problem('Diesen Eintrag gibt es nicht mehr im Verzeichnis. Bitte neu wählen.', 422);
            $in = self::ausVerzeichnis($f) + $in;
        }
        $id = (string)($in['id'] ?? '');
        $alle = $this->praxen();
        if ($id !== '' && !$this->praxis($id)) throw new Problem('Praxis nicht gefunden.', 404);
        if ($id === '' && count($alle) >= self::MAX_PRAXEN) throw new Problem('Höchstens ' . self::MAX_PRAXEN . ' Vertretungspraxen.', 422);
        $p = ['id' => $id !== '' ? $id : bin2hex(random_bytes(8)), 'name' => self::text($in['name'] ?? '', 'Name', 100, true), 'strasse' => self::anschrift(self::text($in['strasse'] ?? '', 'Straße', 80)),
            'ort' => self::anschrift(self::text($in['ort'] ?? '', 'PLZ und Ort', 80)), 'telefon' => self::text($in['telefon'] ?? '', 'Telefon', 40), 'zusatz' => self::text($in['zusatz'] ?? '', 'Zusatz', 120),
            // Für die Vertretungsanfrage (E-Mail mit Link zur Antwortseite oder Fax mit Ankreuzbogen); gehen nicht an die Homepage.
            'email' => mb_strtolower(self::text($in['email'] ?? '', 'E-Mail', 120)), 'fax' => self::text($in['fax'] ?? '', 'Fax', 40),
            // HZV: unsere HZV-Patienten müssen in der Vertretung dorthin (bleibt dauerhaft gesetzt, wird bei der Vertretung angezeigt).
            'hzv' => ($in['hzv'] ?? '') === '1',
            // Ton der Vertretungsanfrage je Praxis; „persönlich“ mit eigener Anrede („Liebe Erika“).
            'stil' => isset(self::STILE[$in['stil'] ?? '']) ? (string)$in['stil'] : 'kollegial', 'anrede' => self::text($in['anrede'] ?? '', 'Anrede', 80), 'vz' => $vz];
        foreach ($alle as $x) if ($vz !== '' && $x['id'] !== $p['id'] && $x['vz'] === $vz) throw new Problem('Diese Praxis steht schon in der Liste.', 422);
        if ($p['stil'] === 'persoenlich' && $p['anrede'] === '') throw new Problem('Persönlicher Ton: bitte die Anrede eintragen, z. B. „Liebe Erika“.', 422);
        if ($p['telefon'] !== '' && !preg_match('#^[0-9+ /()-]{3,40}$#D', $p['telefon'])) throw new Problem('Telefon: nur Ziffern, Leerzeichen, +, /, ( ) und -.', 422);
        if ($p['fax'] !== '' && !preg_match('#^\+?[0-9 /()-]{5,40}$#D', $p['fax'])) throw new Problem('Fax: nur Ziffern, Leerzeichen, +, /, ( ) und -.', 422);
        if ($p['email'] !== '' && filter_var($p['email'], FILTER_VALIDATE_EMAIL) === false) throw new Problem('E-Mail: Adresse ungültig.', 422);
        $this->schreiben('praxen', array_values(array_merge(array_filter($alle, fn($x) => $x['id'] !== $p['id']), [$p])));
        return $p['id'];
    }

    // ---- Ärztlicher Bereitschaftsdienst (jede Woche gleich, an Feiertagen oder an einem Datum; Datum ersetzt die Regeln des Tages) ----

    /** „jeden Mittwoch“, „an Feiertagen“, „Do, 24.12.2026“, „jedes Jahr am 24.12.“ */
    public static function wannText(string $wann, string $datum = '', bool $jaehrlich = false): string {
        if (isset(self::TAGE[$wann])) return 'jeden ' . self::TAGE[$wann];
        if ($wann === 'feiertag') return 'an Feiertagen';
        if ($datum === '') return 'an einem Datum';
        if ($jaehrlich) return 'jedes Jahr am ' . self::kurz($datum);
        $t = new \DateTimeImmutable($datum . ' 12:00');
        return ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int)$t->format('N') - 1] . ', ' . self::lang($datum);
    }

    /** @return list<array{id:string,wann:string,datum:string,jaehrlich:bool,von:string,bis:string,praxis:string}> nach Wochentag, Feiertag, jedes Jahr, Datum und Beginn */
    public function dienste(): array {
        $reihe = array_flip([...array_keys(self::TAGE), 'feiertag', 'datum']);
        $l = array_values(array_map(fn($d) => $d + ['jaehrlich' => false], array_filter($this->lesen('dienste', []), 'is_array')));
        $schluessel = static fn(array $d): array => [$reihe[$d['wann']] ?? 99, $d['jaehrlich'] ? 0 : 1, $d['jaehrlich'] ? substr($d['datum'], 5) : $d['datum'], $d['von'], $d['id']];
        usort($l, fn($a, $b) => $schluessel($a) <=> $schluessel($b));
        return $l;
    }

    public function dienst(string $id): ?array {
        foreach ($this->dienste() as $d) if ($d['id'] === $id) return $d;
        return null;
    }

    private static function uhrzeit(string $w, string $was): string {
        $w = trim(str_replace('.', ':', $w));
        if (preg_match('/^(\d{1,2})$/D', $w)) $w .= ':00';
        if (!preg_match('/^(\d{1,2}):([0-5]\d)$/D', $w, $m) || (int)$m[1] > 24 || ((int)$m[1] === 24 && $m[2] !== '00')) throw new Problem($was . ': Uhrzeit wie 08:00 eingeben.', 422);
        return sprintf('%02d:%s', (int)$m[1], $m[2]);
    }

    /** Anlegen (ohne id) oder ändern; „bis“ vor „von“ = über Nacht bis zum Folgetag. Dienste an vergangenen Tagen fallen dabei weg, außer mit „Jedes Jahr wiederholen“. */
    public function dienstSpeichern(array $in): string {
        $id = (string)($in['id'] ?? '');
        if ($id !== '' && !$this->dienst($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $wann = (string)($in['wann'] ?? '');
        if (!isset(self::TAGE[$wann]) && !in_array($wann, ['feiertag', 'datum'], true)) throw new Problem('Bitte wählen, wann der Dienst ist.', 422);
        $datum = $wann === 'datum' ? self::datum($in['datum'] ?? '', 'Datum des Dienstes') : '';
        $von = self::uhrzeit((string)($in['von'] ?? ''), 'Beginn');
        $bis = self::uhrzeit((string)($in['bis'] ?? ''), 'Ende');
        if ($von === $bis) throw new Problem('Beginn und Ende sind gleich.', 422);
        $praxis = (string)($in['praxis'] ?? '');
        if (!$this->praxis($praxis)) throw new Problem('Bitte die Praxis wählen (Liste unter „Vertretungspraxen“).', 422);
        $d = ['id' => $id !== '' ? $id : bin2hex(random_bytes(8)), 'wann' => $wann, 'datum' => $datum,
            // „Jedes Jahr wiederholen“: gilt an Tag und Monat jedes Jahres (29.02. nur in Schaltjahren), das Jahr im Datum zählt dann nicht.
            'jaehrlich' => $wann === 'datum' && ($in['jaehrlich'] ?? '') === '1', 'von' => $von, 'bis' => $bis, 'praxis' => $praxis];
        $alle = array_values(array_filter($this->dienste(), fn($x) => $x['id'] !== $d['id'] && ($x['wann'] !== 'datum' || $x['jaehrlich'] || $x['datum'] >= self::plus(self::heute(), -7))));
        if (count($alle) >= self::MAX_DIENSTE) throw new Problem('Höchstens ' . self::MAX_DIENSTE . ' Einträge. Bitte alte löschen.', 422);
        $alle[] = $d;
        $this->schreiben('dienste', $alle);
        return $d['id'];
    }

    public function dienstLoeschen(string $id): void {
        if (!$this->dienst($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $this->schreiben('dienste', array_values(array_filter($this->dienste(), fn($x) => $x['id'] !== $id)));
    }

    // ---- Bereitschaftsdienst während einer Schließung (einzige Stelle, die das ausrechnet; alle Anzeigen nutzen sie) ----

    /** Heiligabend und Silvester sind keine gesetzlichen Feiertage; der Bereitschaftsdienst hat dort nur in Bayern Feiertagszeiten (Bereitschaftsdienstordnung der KVB). */
    private const DIENST_TAGE = ['12-24', '12-31'];
    private const DIENST_LAND = 'BY';

    /**
     * Bereitschaftsdienste eines Tages: genaues Datum vor „jedes Jahr“ vor Feiertag vor Wochentag; ohne Eintrag „an Feiertagen“ gilt der Wochentag.
     * Gleiche Regel in oeffnung.js (Homepage) und kzf_einfach.py (Telefon); Wiederholungen und Bayerns 24.12./31.12. bekommen sie als Einträge mit Datum.
     * @return list<array>
     */
    public function diensteAm(string $d): array { return self::diensteTag($d, $this->dienste(), $this->dienstFrei($this->freieTage((int)substr($d, 0, 4), (int)substr($d, 0, 4)))); }

    /** @param array<string,true> $dienstFrei Tage mit Feiertagsdienst (dienstFrei()) */
    private static function diensteTag(string $d, array $dienste, array $dienstFrei): array {
        $nach = static fn(callable $f): array => array_values(array_filter($dienste, $f));
        $tag = array_keys(self::TAGE)[(int)(new \DateTimeImmutable($d))->format('N') - 1];
        return $nach(fn($x) => $x['wann'] === 'datum' && !$x['jaehrlich'] && $x['datum'] === $d)
            ?: ($nach(fn($x) => $x['wann'] === 'datum' && $x['jaehrlich'] && substr($x['datum'], 5) === substr($d, 5))
            ?: ((isset($dienstFrei[$d]) ? $nach(fn($x) => $x['wann'] === 'feiertag') : []) ?: $nach(fn($x) => $x['wann'] === $tag)));
    }

    /** Gewählte Feiertage der Jahre samt 24.12. und 31.12.; Rosenmontag und Brückentage nicht (dort läuft der Bereitschaftsdienst wie an jedem Wochentag). @return array<string,true> */
    private function freieTage(int $von, int $bis): array {
        $out = [];
        for ($j = $von; $j <= $bis; $j++) foreach ($this->feiertagsliste($j) as $t) if ($t['aktiv'] && self::dienstFeiertag($t)) $out[$t['datum']] = true;
        return $out;
    }

    private static function dienstFeiertag(array $t): bool { return $t['art'] !== 'zusatz' || in_array(substr($t['datum'], 5), self::DIENST_TAGE, true); }

    /** Davon die Tage, an denen auch der Bereitschaftsdienst Feiertagszeiten hat: 24.12. und 31.12. nur in Bayern. @param array<string,true> $frei @return array<string,true> */
    private function dienstFrei(array $frei): array {
        if ($this->feiertage()['land'] === self::DIENST_LAND) return $frei;
        return array_filter($frei, fn($d) => !in_array(substr((string)$d, 5), self::DIENST_TAGE, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Freie Tage einer ganztägigen Schließung (Wochenende, Feiertage, besondere Tage wie der 24.12.) und die Dienste je Tag; null = keine Aussage.
     * @return ?array{we:list<string>, ft:list<string>, tage:list<string>, dienste:array<string,list<array>>, genannt:array<string,array<string,true>>}
     */
    private function dienstTage(array $e): ?array {
        if (!in_array($e['art'], [...self::SCHLIESSUNGEN, 'feiertag'], true) || ($e['stunden'] ?? '') !== '' || !($dienste = $this->dienste())) return null;
        $frei = $this->freieTage((int)substr($e['von'], 0, 4), (int)substr($e['bis'], 0, 4));
        $dienstFrei = $this->dienstFrei($frei);
        $o = ['we' => [], 'ft' => [], 'tage' => [], 'dienste' => [], 'genannt' => []];
        for ($d = $e['von']; $d <= $e['bis']; $d = self::plus($d, 1)) {
            $heute = self::diensteTag($d, $dienste, $dienstFrei);
            // Eigens genannt („am 24.12.“): Heiligabend und Silvester mit eigenem oder Feiertagsdienst und jeder Tag mit „jedes Jahr“, der kein Feiertag ist.
            $sonder = in_array(substr($d, 5), self::DIENST_TAGE, true);
            $eigen = $sonder ? isset($dienstFrei[$d]) || ($heute && $heute[0]['wann'] === 'datum') : !isset($frei[$d]) && $heute && $heute[0]['jaehrlich'];
            if ($eigen) $o['tage'][] = $d;
            elseif (isset($frei[$d])) $o['ft'][] = $d;
            elseif ((int)(new \DateTimeImmutable($d))->format('N') > 5) $o['we'][] = $d;
            else continue;
            $o['dienste'][$d] = $heute;
        }
        // Steht dieselbe Praxis schon als Vertretung da und hat in deren Zeitraum jeden Dienst, wird sie dort nicht ein zweites Mal genannt.
        foreach ($e['vertretung'] ?? [] as $v) foreach ($v['praxen'] as $pid) {
            $darin = array_filter($o['dienste'], fn($l, $d) => $l && $d >= $v['von'] && $d <= $v['bis'], ARRAY_FILTER_USE_BOTH);
            if ($darin && !array_filter($darin, fn($l) => !in_array($pid, array_column($l, 'praxis'), true))) foreach ($darin as $d => $_) $o['genannt'][$pid][$d] = true;
        }
        return $o;
    }

    /** Namen der Praxen, die als Vertretung eingetragen sind, obwohl sie dort ohnehin Bereitschaftsdienst haben (Hinweis: Eintrag kann entfallen). @return list<string> */
    public function dienstDoppelt(array $e): array {
        $dienste = $this->dienstTage($e)['dienste'] ?? [];
        $out = [];
        // Nur wenn die Praxis an jedem Tag dieses Vertretungszeitraums Dienst hat; sonst wäre ein Tag ohne den Eintrag unvertreten.
        foreach ($e['vertretung'] ?? [] as $v) foreach ($v['praxen'] as $pid) {
            for ($d = $v['von'], $alle = true; $alle && $d <= $v['bis']; $d = self::plus($d, 1)) $alle = in_array($pid, array_column($dienste[$d] ?? [], 'praxis'), true);
            if ($alle) $out[$pid] = $pid;
        }
        return array_values(array_intersect_key(array_column($this->praxen(), 'name', 'id'), $out));
    }

    /**
     * Wer an den Wochenenden und Feiertagen einer ganztägigen Schließung den Bereitschaftsdienst übernimmt; gleiche Praxis und Zeit zusammengefasst,
     * chronologisch. Ohne eingetragenen Dienst leer (keine Vermutung), ebenso bei stundenweiser Schließung und Sonderöffnung.
     * @return list<array{wann:string, zeit:string, praxis:array, ansage:string}> „Am Wochenende und an Feiertagen“, „9–21 Uhr“, Satzanfang zum Vorlesen (ohne Praxis)
     */
    public function bereitschaft(array $e): array {
        if (!($t = $this->dienstTage($e))) return [];
        $praxen = array_column($this->praxen(), null, 'id');
        $gruppen = [];
        foreach ($t['dienste'] as $d => $l) foreach ($l as $x) {
            if (isset($praxen[$x['praxis']]) && !isset($t['genannt'][$x['praxis']][$d])) $gruppen[$x['von'] . '|' . $x['bis'] . '|' . $x['praxis']][$d] = $d;
        }
        // Mehrere Zeiten derselben Praxis an denselben Tagen werden eine Zeile („9–12 und 16–20 Uhr“).
        $zeilen = [];
        foreach ($gruppen as $k => $tage) {
            [$von, $bis, $pid] = explode('|', $k, 3);
            $zeilen[$pid . '|' . implode(',', $tage)][] = [$von, $bis === '00:00' ? '24:00' : $bis, array_values($tage), $pid];
        }
        $out = [];
        foreach ($zeilen as $z) {
            sort($z);
            [, , $tage, $pid] = $z[0];
            $kurz = static fn(string $hm): string => (int)substr($hm, 0, 2) . (substr($hm, 3) !== '00' ? ':' . substr($hm, 3) : '');
            $out[] = ['wann' => self::dienstWann($tage, $t['we'], $t['ft'], self::kurz(...)), 'zeit' => implode(' und ', array_map(fn($x) => $kurz($x[0]) . '–' . $kurz($x[1]), $z)) . ' Uhr', 'praxis' => $praxen[$pid],
                'ansage' => self::dienstWann($tage, $t['we'], $t['ft'], self::gesprochen(...)) . ' übernimmt den ärztlichen Bereitschaftsdienst von '
                    . implode(' und von ', array_map(fn($x) => self::uhr($x[0]) . ' bis ' . self::uhr($x[1]), $z)), 'sort' => $tage[0] . $z[0][0]];
        }
        usort($out, fn($a, $b) => $a['sort'] <=> $b['sort']);
        return array_map(fn($x) => array_diff_key($x, ['sort' => 1]), $out);
    }

    /**
     * Sätze der Telefonansage zum Bereitschaftsdienst, höchstens $platz Zeichen: Anschrift und Telefon nur beim ersten Mal ($schon = in der Vertretung
     * genannte Praxen). Reicht das nicht, nur die Namen, zuletzt ein Satz mit allen Praxen ohne Tage – ganz weggelassen wird nichts, solange die Namen passen.
     */
    private static function dienstAnsage(array $liste, array $schon, int $platz): string {
        if (!$liste) return '';
        $namen = array_values(array_unique(array_map(fn($b) => $b['praxis']['name'], $liste)));
        $lang = $knapp = '';
        foreach ($liste as $b) {
            $p = $b['praxis'];
            $ort = array_filter([$p['strasse'], (string)preg_replace_callback('/(?<!\d)\d{5}(?!\d)/', fn($m) => implode(' ', str_split($m[0])), $p['ort'])]);
            $lang .= ' ' . $b['ansage'] . ': ' . $p['name'] . (isset($schon[$p['id']]) ? '' : implode('', array_map(fn($x) => ', ' . $x, $ort)) . ($p['telefon'] !== '' ? ', Telefon ' . self::nummerSprechen($p['telefon']) : '')) . '.';
            $knapp .= ' ' . $b['ansage'] . ': ' . $p['name'] . '.';
            $schon[$p['id']] = true;
        }
        $alle = ' Den ärztlichen Bereitschaftsdienst ' . (count($namen) === 1 ? 'übernimmt' : 'übernehmen im Wechsel') . ' in dieser Zeit: ' . self::aufzaehlen($namen) . '.';
        foreach ([$lang, $knapp, $alle] as $s) if (mb_strlen($s) <= $platz) return $s;
        return '';
    }

    /** „A“, „A und B“, „A, B und C“ */
    private static function aufzaehlen(array $l): string { return count($l) < 2 ? implode('', $l) : implode(', ', array_slice($l, 0, -1)) . ' und ' . end($l); }

    /** „Am Wochenende und an Feiertagen“, „An Feiertagen“, „Samstags“, „Am 25.12.“ – nur, was für alle diese Tage der Schließung stimmt. */
    private static function dienstWann(array $tage, array $we, array $ft, \Closure $datum): string {
        $teile = $einzeln = [];
        $w = array_values(array_intersect($tage, $we));
        $f = array_values(array_intersect($tage, $ft));
        $einzeln = array_values(array_diff($tage, $we, $ft));
        if (count($tage) === 1) $einzeln = $tage;
        else {
            if ($w && $w === $we) $teile[] = 'am Wochenende';
            elseif ($w) {
                $n = static fn(string $d): string => (new \DateTimeImmutable($d))->format('N');
                $gleich = array_values(array_filter($we, fn($d) => $n($d) === $n($w[0])));
                if (count($w) > 1 && $w === $gleich) $teile[] = $n($w[0]) === '6' ? 'samstags' : 'sonntags';
                else $einzeln = [...$einzeln, ...$w];
            }
            if ($f && $f === $ft) $teile[] = 'an Feiertagen';
            else $einzeln = [...$einzeln, ...$f];
        }
        sort($einzeln);
        if ($einzeln) $teile[] = 'am ' . self::aufzaehlen(array_map($datum, $einzeln));
        $s = self::aufzaehlen($teile);
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    /** Eine Zeile zum Lesen: „Am Wochenende und an Feiertagen: Praxis, Straße, Ort, 9–21 Uhr“. */
    public static function dienstZeile(array $b, bool $anschrift = true): string {
        $p = $b['praxis'];
        return $b['wann'] . ': ' . implode(', ', array_filter($anschrift ? [$p['name'], $p['strasse'], $p['ort'], $b['zeit']] : [$p['name'], $b['zeit']]));
    }

    /** Anschrift ohne doppelte oder hängende Kommas („Beispielstr. 1,“ → „Beispielstr. 1“). */
    public static function anschrift(string $s): string { return trim((string)preg_replace('/\s*,(?:\s*,)*\s*/u', ', ', $s), ', '); }

    /** Hinweis unter der Öffnungszeiten-Karte der Homepage (immer sichtbar; leer = keiner). */
    public function notdienst(): string {
        $w = $this->db->setting('zeiten.notdienst');
        return $w === null ? self::NOTDIENST : $w;
    }

    public function notdienstSpeichern(string $text): void {
        $this->db->store('zeiten.notdienst', self::text($text, 'Hinweis zum Bereitschaftsdienst', 160));
    }

    /** Bleibt ein Eintrag, der an diesem Tag endet, nach der Löschfrist „schliessungen“? Ohne verlässliche Frist bleibt alles. */
    private function bleibt(string $bis): bool {
        $ab = $this->merke('frist', fn(): ?string => (new Fristen($this->db))->tag('schliessungen', self::$heute === null ? null : (int)strtotime(self::heute() . ' 12:00:00')));
        return $ab === null || $bis >= $ab;
    }

    /** Länger Vergangenes zählt nicht gegen die Höchstzahlen, sonst sperrte eine lange Löschfrist neue Einträge. */
    private static function zaehlt(array $x): bool { return $x['bis'] >= self::plus(self::heute(), -60); }

    public function praxisLoeschen(string $id): void {
        foreach ($this->dienste() as $d) {
            if ($d['praxis'] === $id) throw new Problem('Die Praxis steht noch beim Bereitschaftsdienst (' . self::wannText($d['wann'], $d['datum'], $d['jaehrlich']) . '). Bitte dort zuerst ändern (Praxis → Öffnungszeiten → Bereitschaftsdienst).', 409);
        }
        foreach ($this->ereignisse() as $e) {
            if ($e['bis'] < self::heute()) continue;
            foreach ($e['vertretung'] as $v) if (in_array($id, $v['praxen'], true)) throw new Problem('Die Praxis steht noch als Vertretung bei „' . $e['titel'] . '“. Bitte dort zuerst entfernen.', 409);
        }
        foreach ($this->vertretungen() as $v) {
            if ($v['praxis'] === $id && end($v['zeitraeume'])['bis'] >= self::heute()) throw new Problem('Wir vertreten diese Praxis noch (' . self::spanne($v['zeitraeume'][0]['von'], end($v['zeitraeume'])['bis']) . '). Bitte dort zuerst entfernen.', 409);
        }
        $this->schreiben('praxen', array_values(array_filter($this->praxen(), fn($x) => $x['id'] !== $id)));
    }

    /**
     * Schließung oder Sonderöffnung speichern. Eingabe wie das Formular: art, titel, von, bis, zeiten (Sonderöffnung), hinweis,
     * homepage, telefon, v_von[], v_bis[], v_praxis[] (je Zeile eine Praxis; gleiche Zeiträume werden zusammengefasst).
     */
    public function ereignisSpeichern(array $in): string {
        $id = (string)($in['id'] ?? '');
        if ($id !== '' && !$this->ereignis($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $e = $this->ereignisPruefen($in);
        // Anfragen an Vertretungspraxen und die Notiz für sie stehen nicht im Formular des Eintrags: beim Speichern behalten.
        if ($id !== '' && ($alt = $this->ereignis($id)) !== null) {
            if (isset($alt['anfragen'])) $e['anfragen'] = $alt['anfragen'];
            if (!array_key_exists('vnotiz', $in) && isset($alt['vnotiz'])) $e['vnotiz'] = $alt['vnotiz'];
        }
        $alle = array_values(array_filter($this->ereignisse(), fn($x) => $x['id'] !== $e['id'] && $this->bleibt($x['bis'])));
        if (count(array_filter($alle, self::zaehlt(...))) >= self::MAX_EREIGNISSE) throw new Problem('Höchstens ' . self::MAX_EREIGNISSE . ' Einträge.', 422);
        $alle[] = $e;
        $this->schreiben('ereignisse', $alle);
        return $e['id'];
    }

    /** Eingabe des Formulars prüfen und als Eintrag liefern, ohne zu speichern (auch für die Vorschau beim Tippen). */
    public function ereignisPruefen(array $in): array {
        $id = (string)($in['id'] ?? '');
        $art = (string)($in['art'] ?? '');
        if (!isset(self::ARTEN[$art])) throw new Problem('Art: bitte wählen.', 422);
        $von = self::datum($in['von'] ?? '', 'Von');
        $bis = trim((string)($in['bis'] ?? '')) === '' ? $von : self::datum($in['bis'], 'Bis');
        if ($bis < $von) throw new Problem('„Bis“ liegt vor „Von“.', 422);
        if ((new \DateTimeImmutable($von))->diff(new \DateTimeImmutable($bis))->days > 120) throw new Problem('Höchstens 120 Tage am Stück.', 422);
        $e = ['id' => $id !== '' ? $id : bin2hex(random_bytes(8)), 'art' => $art, 'titel' => self::text($in['titel'] ?? '', 'Bezeichnung', 80), 'von' => $von, 'bis' => $bis,
            'zeiten' => $art === 'sonder' ? implode(', ', self::fenster((string)($in['zeiten'] ?? ''), 'Geöffnet')) : '',
            // Stundenweise Schließung (z. B. „14-18“): an jedem Tag des Zeitraums nur in diesen Stunden geschlossen; leer = ganztags.
            'stunden' => $art !== 'sonder' ? implode(', ', self::fenster((string)($in['stunden'] ?? ''), 'Nur stundenweise geschlossen')) : '',
            'aushang' => self::mehrzeilig($in['aushang'] ?? '', 'Eigener Aushangtext', 3000),
            'hinweis' => self::text($in['hinweis'] ?? '', 'Zusätzlicher Hinweis', 200), 'homepage' => ($in['homepage'] ?? '') === '1', 'telefon' => ($in['telefon'] ?? '') === '1',
            'google' => ($in['google'] ?? '') === '1', 'personal' => ($in['personal'] ?? '') === '1', 'vertretung' => []];
        if (array_key_exists('vnotiz', $in)) $e['vnotiz'] = self::text($in['vnotiz'], 'Notiz für die Vertretung', 200);
        // Praxisurlaub für alle: das Modul Personal trägt den Zeitraum bei jeder Person als Urlaub ein (nur ganze Tage, nur Art „Urlaub“).
        if ($e['personal'] && ($art !== 'urlaub' || $e['stunden'] !== '')) throw new Problem('Urlaub bei allen Mitarbeitern eintragen: das geht nur bei der Art „Urlaub“ und ganztägiger Schließung.', 422);
        if ($art === 'sonder' && $e['zeiten'] === '') throw new Problem('Sonderöffnung: bitte die Zeiten eintragen.', 422);
        $abschnitte = [];
        $vv = (array)($in['v_von'] ?? []); $vb = (array)($in['v_bis'] ?? []); $vp = (array)($in['v_praxis'] ?? []);
        foreach ($vp as $i => $pid) {
            $pid = (string)$pid;
            if ($pid === '') continue;
            if (!$this->praxis($pid)) throw new Problem('Vertretung: Praxis nicht gefunden.', 422);
            $a = trim((string)($vv[$i] ?? '')) === '' ? $von : self::datum($vv[$i], 'Vertretung von');
            $b = trim((string)($vb[$i] ?? '')) === '' ? $bis : self::datum($vb[$i], 'Vertretung bis');
            if ($a < $von || $b > $bis || $b < $a) throw new Problem('Vertretung: Zeitraum muss innerhalb von ' . self::kurz($von) . ' bis ' . self::kurz($bis) . ' liegen.', 422);
            $k = $a . '|' . $b;
            $abschnitte[$k] ??= ['von' => $a, 'bis' => $b, 'praxen' => []];
            if (!in_array($pid, $abschnitte[$k]['praxen'], true)) $abschnitte[$k]['praxen'][] = $pid;
        }
        if (count($abschnitte) > self::MAX_ABSCHNITTE) throw new Problem('Höchstens ' . self::MAX_ABSCHNITTE . ' Vertretungszeiträume.', 422);
        ksort($abschnitte);
        $e['vertretung'] = array_values($abschnitte);
        return $e;
    }

    /** Vorschau für das Formular: Ansage, Überschrift und Satz der Homepage. */
    public function vorschau(array $in): array {
        $e = $this->ereignisPruefen($in);
        $praxen = [];
        foreach ($this->praxen() as $p) $praxen[$p['id']] = $p;
        return ['ansage' => $this->ansage($e, $praxen), 'titel' => self::titel($e), 'satz' => self::satz($e)];
    }

    public function ereignisLoeschen(string $id): void {
        if (!$this->ereignis($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $this->schreiben('ereignisse', array_values(array_filter($this->ereignisse(), fn($x) => $x['id'] !== $id)));
    }

    /** Bundesland und Auswahl speichern. $haken = Kennungen, die im angezeigten Jahr angehakt sind; $gezeigt = alle angezeigten Kennungen. */
    public function feiertageSpeichern(string $land, array $gezeigt, array $haken, bool $telefon, bool $homepage, bool $google = true): void {
        if ($land !== '' && !isset(Feiertage::LAENDER[$land])) throw new Problem('Bundesland: bitte wählen.', 422);
        $f = $this->feiertage();
        $an = $f['an']; $aus = $f['aus'];
        if ($land === $f['land']) {
            $jahr = (int)substr(self::heute(), 0, 4);
            $vorgaben = [];
            foreach (array_merge(Feiertage::liste($land, $jahr), Feiertage::liste($land, $jahr + 1)) as $t) $vorgaben[$t['id']] = $t['art'] === 'gesetzlich';
            foreach ($gezeigt as $id) {
                $id = (string)$id;
                if (!isset($vorgaben[$id])) continue;
                $an = array_values(array_diff($an, [$id]));
                $aus = array_values(array_diff($aus, [$id]));
                $gewaehlt = in_array($id, array_map('strval', $haken), true);
                if ($gewaehlt && !$vorgaben[$id]) $an[] = $id;
                if (!$gewaehlt && $vorgaben[$id]) $aus[] = $id;
            }
        } else {
            $an = []; $aus = [];   // anderes Land: Vorgaben des Landes
        }
        $this->schreiben('feiertage', ['land' => $land, 'an' => array_values(array_unique($an)), 'aus' => array_values(array_unique($aus)), 'telefon' => $telefon, 'homepage' => $homepage, 'google' => $google]);
    }

    // ---- Texte ------------------------------------------------------------------------------------------------------

    public static function plus(string $datum, int $tage): string {
        return (new \DateTimeImmutable($datum . ' 12:00'))->modify(($tage >= 0 ? '+' : '') . $tage . ' days')->format('Y-m-d');
    }

    /** „23.12.“ */
    public static function kurz(string $d): string { return substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.'; }

    /** „23.12.2026“ */
    public static function lang(string $d): string { return substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.' . substr($d, 0, 4); }

    /** Zeitraum kurz: „23.12. – 03.01.“ oder „05.02.“ */
    public static function spanne(string $von, string $bis): string { return $von === $bis ? self::kurz($von) : self::kurz($von) . ' – ' . self::kurz($bis); }

    /** „von 14:00 bis 18:00 Uhr“ (mehrere Zeiträume mit „und“). */
    public static function stundenText(string $stunden): string {
        $t = [];
        foreach (array_filter(array_map('trim', explode(',', $stunden))) as $f) { [$a, $b] = explode('-', $f); $t[] = 'von ' . $a . ' bis ' . $b . ' Uhr'; }
        return implode(' und ', $t);
    }

    private static function minuten(string $hm): int { [$h, $m] = array_map('intval', explode(':', $hm)); return $h * 60 + $m; }

    /**
     * Öffnungsfenster ohne die geschlossenen Stunden, z. B. [08:00-12:00, 14:00-18:00] ohne [14:00-18:00] = [08:00-12:00].
     * @param list<string> $offen @param list<string> $zu @return list<string>
     */
    public static function abziehen(array $offen, array $zu): array {
        $out = [];
        foreach ($offen as $f) {
            [$a, $b] = array_map(fn($x) => self::minuten($x), explode('-', $f));
            $teile = [[$a, $b]];
            foreach ($zu as $z) {
                [$x, $y] = array_map(fn($w) => self::minuten($w), explode('-', $z));
                $neu = [];
                foreach ($teile as [$p, $q]) {
                    if ($y <= $p || $x >= $q) { $neu[] = [$p, $q]; continue; }
                    if ($x > $p) $neu[] = [$p, $x];
                    if ($y < $q) $neu[] = [$y, $q];
                }
                $teile = $neu;
            }
            foreach ($teile as [$p, $q]) if ($q > $p) $out[] = sprintf('%02d:%02d-%02d:%02d', intdiv($p, 60), $p % 60, intdiv($q, 60), $q % 60);
        }
        return $out;
    }

    /** Regelmäßige Sprechzeiten des Wochentags. @return list<string> */
    public function sprechAm(string $d): array {
        $tag = array_keys(self::TAGE)[(int)(new \DateTimeImmutable($d))->format('N') - 1];
        return self::fenster($this->woche()['sprech'][$tag], 'Sprechzeiten');
    }

    /**
     * Tatsächliche Sprechzeiten an einem Datum: regelmäßige Zeiten, ersetzt durch eine Sonderöffnung, ohne Feiertage und Schließungen
     * (ganztags oder stundenweise). Ohne $ohne = alle Einträge; mit $ohne bleibt dieser Eintrag außen vor. @return list<string>
     */
    public function offenAm(string $d, string $ohne = ''): array {
        $f = $this->sprechAm($d);
        $zu = [];
        foreach ($this->ereignisse() as $e) {
            if ($e['id'] === $ohne || $d < $e['von'] || $d > $e['bis']) continue;
            if ($e['art'] === 'sonder') $f = self::fenster($e['zeiten'], 'Geöffnet');
            elseif ($e['stunden'] === '') return [];
            else $zu = array_merge($zu, self::fenster($e['stunden'], 'Geschlossen'));
        }
        if ($this->feiertagAm($d)) return [];
        return self::abziehen($f, $zu);
    }

    /** Den ganzen Tag keine Sprechzeit? Eine Sonderöffnung an einem Feiertag heißt: offen. */
    private function zuAm(string $d): bool {
        if ($this->offenAm($d)) return false;
        $sonder = false;
        foreach ($this->ereignisse() as $e) {
            if ($d < $e['von'] || $d > $e['bis']) continue;
            if ($e['art'] === 'sonder') $sonder = true;
            elseif ($e['stunden'] === '') return true;
        }
        return !$sonder;
    }

    /** „Montag, 04.01.2027“ bzw. bei stundenweiser Schließung „Freitag, 05.12.2026, ab 18:00 Uhr“: wann die Praxis danach wieder geöffnet hat. */
    public function wiederDa(array $e): string { return $this->amStueck(fn(): string => $this->wiederDaRechnen($e)); }

    private function wiederDaRechnen(array $e): string {
        $tag = static fn(string $d): string => self::TAGE[array_keys(self::TAGE)[(int)(new \DateTimeImmutable($d))->format('N') - 1]] . ', ' . self::lang($d);
        if (($e['stunden'] ?? '') !== '') {
            $ende = max(array_map(fn($f) => explode('-', $f)[1], self::fenster($e['stunden'], 'Geschlossen')));
            foreach ($this->offenAm($e['bis']) as $f) if (explode('-', $f)[0] >= $ende) return $tag($e['bis']) . ', ab ' . explode('-', $f)[0] . ' Uhr';
        }
        for ($d = self::plus($e['bis'], 1), $i = 0; $i < 60; $d = self::plus($d, 1), $i++) {
            $f = $this->offenAm($d);
            if ($f) return $tag($d) . ', ab ' . explode('-', $f[0])[0] . ' Uhr';
        }
        return '';
    }

    /** Gesprochenes Datum: „23. Dezember“, mit Wochentag „Montag, den 5. Februar“. */
    public static function gesprochen(string $d, bool $wochentag = false): string {
        $t = new \DateTimeImmutable($d . ' 12:00');
        $s = (int)$t->format('j') . '. ' . self::MONATE[(int)$t->format('n')];
        return $wochentag ? array_values(self::TAGE)[(int)$t->format('N') - 1] . ', den ' . $s : $s;
    }

    /** Telefonnummer zum Vorlesen: Ziffern einzeln, Gruppen durch Komma („0 1 2 3 4, 5 6 7 8 9“). */
    public static function nummerSprechen(string $nr): string {
        $gruppen = preg_split('#[\s/()-]+#', trim(str_replace('+49', '0', $nr))) ?: [];
        $out = [];
        foreach ($gruppen as $g) if (($g = preg_replace('/\D/', '', $g)) !== '') $out[] = implode(' ', str_split($g));
        return implode(', ', $out);
    }

    private static function praxisText(array $p, bool $sprechen): string {
        if ($sprechen) return $p['name'] . ($p['telefon'] !== '' ? ', Telefon ' . self::nummerSprechen($p['telefon']) : '');
        return implode(', ', array_filter([$p['name'], $p['strasse'], $p['ort'], $p['telefon'] !== '' ? 'Tel. ' . $p['telefon'] : '', $p['zusatz']]));
    }

    /** Überschrift für Homepage und Listen. */
    public static function titel(array $e): string {
        if (($e['titel'] ?? '') !== '') return $e['titel'];
        if (($e['stunden'] ?? '') !== '') return 'Praxis zeitweise geschlossen';
        return match ($e['art']) { 'sonder' => 'Geänderte Öffnungszeiten', 'feiertag' => 'Feiertag', default => 'Praxis geschlossen' };
    }

    /** Ein Satz für die Homepage, z. B. „Die Praxis ist vom 23.12. bis 03.01. geschlossen.“ */
    public static function satz(array $e): string {
        $wann = $e['von'] === $e['bis'] ? 'am ' . self::kurz($e['von']) : 'vom ' . self::kurz($e['von']) . ' bis ' . self::kurz($e['bis']);
        if ($e['art'] === 'sonder') return 'Die Praxis ist ' . $wann . ' nur ' . str_replace('-', '–', $e['zeiten']) . ' Uhr geöffnet.';
        if ($e['art'] === 'feiertag') return 'Die Praxis ist am ' . self::kurz($e['von']) . ' (' . $e['titel'] . ') geschlossen.';
        if (($e['stunden'] ?? '') !== '') return 'Die Praxis ist ' . $wann . ($e['von'] === $e['bis'] ? ' ' : ' jeweils ') . self::stundenText($e['stunden']) . ' geschlossen.';
        return 'Die Praxis ist ' . $wann . ' geschlossen.';
    }

    /** Ansage für das Telefon (Sprachausgabe): Schließung, Vertretung je Zeitraum, Bereitschaftsdienst. */
    public function ansage(array $e, array $praxen): string {
        $s = 'Liebe Patientinnen und Patienten, ';
        if ($e['art'] === 'feiertag') $s .= 'am ' . $e['titel'] . ', ' . self::gesprochen($e['von']) . ', ist unsere Praxis geschlossen.';
        elseif ($e['art'] === 'sonder') $s .= ($e['von'] === $e['bis'] ? 'am ' . self::gesprochen($e['von'], true) : 'vom ' . self::gesprochen($e['von']) . ' bis ' . self::gesprochen($e['bis']))
            . ' ist unsere Praxis nur von ' . self::uhrSprechen($e['zeiten']) . ' geöffnet.';
        else $s .= 'unsere Praxis ist ' . ($e['von'] === $e['bis'] ? 'am ' . self::gesprochen($e['von'], true) : 'vom ' . self::gesprochen($e['von']) . ' bis ' . self::gesprochen($e['bis']))
            . (($e['stunden'] ?? '') !== '' ? ($e['von'] === $e['bis'] ? '' : ' jeweils') . ' von ' . self::uhrSprechen($e['stunden']) : '') . ' geschlossen.';
        foreach ($e['vertretung'] ?? [] as $v) {
            $namen = array_values(array_filter(array_map(fn($id) => $praxen[$id] ?? null, $v['praxen'])));
            if (!$namen) continue;
            $ganz = $v['von'] === $e['von'] && $v['bis'] === $e['bis'];
            $wann = $ganz ? 'In dieser Zeit' : ($v['von'] === $v['bis'] ? 'Am ' . self::gesprochen($v['von']) : 'Vom ' . self::gesprochen($v['von']) . ' bis ' . self::gesprochen($v['bis']));
            $s .= ' ' . $wann . ' vertritt uns ' . implode(' oder ', array_map(fn($p) => self::praxisText($p, true), $namen)) . '.';
        }
        if (($e['hinweis'] ?? '') !== '') $s .= ' ' . rtrim($e['hinweis'], '.') . '.';
        // Wer am Wochenende und an Feiertagen Dienst hat; das Telefon nimmt höchstens 2000 Zeichen, die Notrufnummern am Ende dürfen nie wegfallen.
        $schon = array_fill_keys(array_merge([], ...array_map(fn($v) => array_values(array_filter($v['praxen'], fn($id) => isset($praxen[$id]))), $e['vertretung'] ?? [])), true);
        $s .= self::dienstAnsage($this->bereitschaft($e), $schon, 1800 - mb_strlen($s));
        if ($e['art'] !== 'sonder') $s .= ' In dringenden Fällen erreichen Sie den ärztlichen Bereitschaftsdienst unter 1 1 6, 1 1 7. Bei Lebensgefahr wählen Sie 1 1 2.';
        return $s;
    }

    private static function uhrSprechen(string $zeiten): string {
        $teile = [];
        foreach (array_filter(array_map('trim', explode(',', $zeiten))) as $f) {
            [$a, $b] = explode('-', $f);
            $teile[] = self::uhr($a) . ' bis ' . self::uhr($b);
        }
        return implode(' und von ', $teile);
    }

    private static function uhr(string $hm): string {
        [$h, $m] = array_map('intval', explode(':', $hm));
        return $h . ' Uhr' . ($m ? ' ' . $m : '');
    }

    /** Bei stundenweiser Schließung: Datum → verbleibende Sprechzeiten (ab heute); sonst leer. */
    private function offenJeTag(array $e): object {
        $out = [];
        if (($e['stunden'] ?? '') === '' || $e['art'] === 'feiertag') return (object)$out;
        for ($d = max($e['von'], self::heute()), $i = 0; $d <= $e['bis'] && $i < 130; $d = self::plus($d, 1), $i++) $out[$d] = $this->offenAm($d);
        return (object)$out;
    }

    // ---- Paket für die Module ---------------------------------------------------------------------------------------

    /**
     * Alles, was die Module brauchen (Verbindung „zeiten“): Wochenzeiten als Listen (Telefonzeiten leer = wie Sprechzeiten),
     * kommende Schließungen/Sonderöffnungen und aktive Feiertage der nächsten Jahre mit fertigen Texten, Vertretungspraxen ausgeschrieben.
     */
    public function paket(string $praxisName = ''): array { return $this->amStueck(fn(): array => $this->paketRechnen($praxisName)); }

    private function paketRechnen(string $praxisName): array {
        $w = $this->woche();
        $woche = ['sprech' => [], 'telefon' => []];
        foreach (self::TAGE as $t => $_) {
            $woche['sprech'][$t] = self::fenster($w['sprech'][$t], 'Sprechzeiten');
            $woche['telefon'][$t] = $w['telefon'][$t] !== '' ? self::fenster($w['telefon'][$t], 'Telefonzeiten') : $woche['sprech'][$t];
        }
        $praxen = [];
        foreach ($this->praxen() as $p) $praxen[$p['id']] = $p;
        $heute = self::heute();
        $liste = [];
        $geschlossen = [];   // Tage, die eine Schließung schon abdeckt (Feiertag darin nicht doppelt ansagen)
        foreach ($this->ereignisse() as $e) {
            if ($e['bis'] < $heute) continue;
            if ($e['art'] !== 'sonder' && $e['stunden'] === '') for ($d = $e['von']; $d <= $e['bis']; $d = self::plus($d, 1)) $geschlossen[$d] = true;
            $liste[] = $e;
        }
        $f = $this->feiertage();
        $jahr = (int)substr($heute, 0, 4);
        if ($f['land'] !== '') {
            for ($j = $jahr; $j < $jahr + self::JAHRE; $j++) foreach ($this->feiertagsliste($j) as $t) {
                if (!$t['aktiv'] || $t['datum'] < $heute || isset($geschlossen[$t['datum']])) continue;
                $liste[] = ['id' => 'f-' . $t['id'] . '-' . $j, 'art' => 'feiertag', 'titel' => $t['name'], 'von' => $t['datum'], 'bis' => $t['datum'], 'zeiten' => '', 'hinweis' => '',
                    'homepage' => $f['homepage'], 'telefon' => $f['telefon'], 'google' => $f['google'], 'vertretung' => []];
            }
        }
        usort($liste, fn($a, $b) => [$a['von'], $a['id']] <=> [$b['von'], $b['id']]);
        $out = [];
        foreach ($liste as $e) {
            $out[] = ['id' => $e['id'], 'art' => $e['art'], 'titel' => self::titel($e), 'von' => $e['von'], 'bis' => $e['bis'],
                'zeiten' => $e['zeiten'] !== '' ? explode(', ', $e['zeiten']) : [], 'homepage' => $e['homepage'], 'telefon' => $e['telefon'], 'google' => ($e['google'] ?? false) === true,
                'personal' => ($e['personal'] ?? false) === true,
                'satz' => self::satz($e), 'hinweis' => $e['hinweis'], 'ansage' => $this->ansage($e, $praxen),
                // Stundenweise Schließung: geschlossene Stunden und je Tag die verbleibenden Sprechzeiten (Homepage, Google; Telefon sperrt nur die Stunden).
                'stunden' => ($e['stunden'] ?? '') !== '' ? explode(', ', $e['stunden']) : [], 'offen' => $this->offenJeTag($e),
                'vertretung' => array_map(fn($v) => ['von' => $v['von'], 'bis' => $v['bis'], 'praxen' => array_values(array_map(
                    fn($id) => array_intersect_key($praxen[$id], array_flip(['name', 'strasse', 'ort', 'telefon', 'zusatz'])), array_filter($v['praxen'], fn($id) => isset($praxen[$id]))))], $e['vertretung']),
                // Bereitschaftsdienst an Wochenenden und Feiertagen der Schließung (eigenes Feld, keine Vertretung); Praxis als Kennung aus praxen.
                'bereitschaft' => array_map(fn($b) => ['wann' => $b['wann'], 'zeit' => $b['zeit'], 'praxis' => $b['praxis']['id']], $this->bereitschaft($e))];
        }
        // Vertretungspraxen gibt es nur hier; Module (z. B. Bereitschaftsdienst der Homepage) wählen aus dieser Liste (Kennung id).
        $liste = array_values(array_map(fn($p) => array_intersect_key($p, array_flip(['id', 'name', 'strasse', 'ort', 'telefon', 'zusatz'])), $praxen));
        // Bereitschaftsdienst: Regeln (Woche, Feiertage) und einzelne Tage ab gestern; Praxis als Kennung aus praxen.
        $schlicht = static fn(array $x): array => array_diff_key($x, ['id' => 1, 'jaehrlich' => 1]);
        $alle = array_values(array_filter($this->dienste(), fn($x) => isset($praxen[$x['praxis']])));
        $dienste = array_map($schlicht, array_values(array_filter($alle, fn($x) => $x['wann'] !== 'datum' || (!$x['jaehrlich'] && $x['datum'] >= self::plus($heute, -1)))));
        // „Jedes Jahr“ und in Bayern 24.12./31.12. (als Feiertag gewählt): fertig ausgerechnet als Einträge mit Datum, damit alle Module dasselbe zeigen.
        $tage = array_map(fn($x) => substr($x['datum'], 5), array_filter($alle, fn($x) => $x['jaehrlich']));
        $dienstFrei = $this->dienstFrei($this->freieTage($jahr - 1, $jahr + self::JAHRE - 1));
        $genau = array_column($dienste, 'datum');
        $tage = array_unique([...$tage, ...self::DIENST_TAGE]);
        sort($tage);
        for ($j = $jahr - 1; $j < $jahr + self::JAHRE; $j++) foreach ($tage as $mt) {
            $d = $j . '-' . $mt;
            if ($d < self::plus($heute, -1) || in_array($d, $genau, true) || !checkdate((int)substr($mt, 0, 2), (int)substr($mt, 3), $j)) continue;
            foreach (self::diensteTag($d, $alle, $dienstFrei) as $x) if (in_array($x['wann'], ['datum', 'feiertag'], true)) $dienste[] = ['wann' => 'datum', 'datum' => $d] + $schlicht($x);
        }
        // Alle aktiven Feiertage vom Vorjahr an als schlichte Liste – auch vergangene und solche in einer Schließung (für Urlaubstage im Modul Personal).
        // „dienst“ = false: kein Feiertag des Bereitschaftsdienstes (Rosenmontag, Brückentage).
        $tage = $ohne = [];
        if ($f['land'] !== '') {
            for ($j = $jahr - 1; $j < $jahr + self::JAHRE; $j++) foreach ($this->feiertagsliste($j) as $t) if ($t['aktiv']) {
                $tage[$t['datum']] = $t['name'];
                if (!self::dienstFeiertag($t)) $ohne[$t['datum']] = true;
            }
            ksort($tage);
        }
        $feiertage = ($f['land'] !== '' ? ['land' => $f['land'], 'land_name' => Feiertage::LAENDER[$f['land']] ?? $f['land']] : []) + ['von' => ($jahr - 1) . '-01-01', 'bis' => ($jahr + self::JAHRE - 1) . '-12-31', 'tage' => array_map(fn($dt, $n) => ['datum' => (string)$dt, 'name' => $n] + (isset($ohne[$dt]) ? ['dienst' => false] : []), array_keys($tage), $tage)];
        // Wir vertreten andere Praxen (für Urlaubs- und Dienstplan im Modul Personal): Zeiträume ab heute mit dem Namen der Praxis.
        $vertreten = [];
        foreach ($this->vertretungen() as $v) foreach ($v['zeitraeume'] as $z) {
            if ($z['bis'] >= $heute && isset($praxen[$v['praxis']])) $vertreten[] = ['von' => $z['von'], 'bis' => $z['bis'], 'praxis' => $praxen[$v['praxis']]['name']];
        }
        usort($vertreten, fn($a, $b) => [$a['von'], $a['praxis']] <=> [$b['von'], $b['praxis']]);
        // Tage ganz ohne Sprechzeit (Feiertag, ganztägige Schließung, freier Wochentag; Sonderöffnung = offen), auch vergangene: Aufgaben fallen dann aus.
        // Ohne eingetragene Sprechzeiten null, sonst gälte jeder Tag als geschlossen.
        $zu = null;
        if (array_filter($woche['sprech'])) {
            $zu = ['von' => self::plus($heute, -self::ZU_ZURUECK), 'bis' => self::plus($heute, self::ZU_VORAUS), 'tage' => []];
            for ($t = $zu['von']; $t <= $zu['bis']; $t = self::plus($t, 1)) if ($this->zuAm($t)) $zu['tage'][] = $t;
        }
        $d = ['format' => 1, 'praxis' => $praxisName, 'woche' => $woche, 'ereignisse' => $out, 'praxen' => $liste, 'dienste' => $dienste, 'notdienst' => $this->notdienst(), 'feiertage' => $feiertage, 'vertreten' => $vertreten, 'zu' => $zu, 'anfragen' => (new Vertretungsanfrage($this, $this->db))->fuerPaket()];
        // „zu“ wandert jeden Tag weiter: nicht in die Prüfsumme, sonst übertrügen Homepage und Telefon täglich ohne Änderung (Zeiten und Einträge stehen ja mit drin)
        $d['stand'] = substr(hash('sha256', json_encode(['zu' => $zu !== null] + $d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 0, 32);
        return $d;
    }

    /** Paket an den root-Dienst geben. Liefert false, wenn gerade eine andere Änderung übernommen wird (später erneut, siehe ausstehend()). */
    public function verteilen(Connections $c, string $praxisName = ''): bool {
        $p = $this->paket($praxisName);
        try {
            $c->saveZeiten($p);
        } catch (Problem $e) {
            if ($e->http !== 409 && $e->http !== 503) throw $e;
            $this->db->store('zeiten.ausstehend', '1');
            return false;
        }
        $this->db->store('zeiten.ausstehend', '');
        $this->db->store('zeiten.verteilt', $p['stand'] . '|' . self::heute());
        $this->db->store('zeiten.fassung', self::FASSUNG);
        return true;
    }

    /**
     * Einmal am Tag von selbst verteilen – auch wenn niemand die Seite Öffnungszeiten öffnet (Aufruf bei jeder Modulseite und auf der Startseite).
     * Sonst bekäme ein neu installiertes Modul (z. B. Personal: Feiertage für die Urlaubstage) die Zeiten erst nach einem Besuch der Seite.
     * Billig, wenn nichts zu tun ist (zwei Einstellungen lesen); nach einem Versuch zehn Minuten Ruhe. Wirft nie.
     * @param callable():bool $nutzer gibt es ein Modul, das die Zeiten braucht? (wird nur gefragt, wenn etwas aussteht)
     */
    public function taeglich(?Connections $c, callable $nutzer, string $praxisName = '', ?int $jetzt = null): bool {
        if (!$c) return false;
        try {
            if ($this->db->setting('zeiten.verteilt') !== null && !$this->ausstehend()) return false;
            $jetzt ??= time();
            if ($jetzt - (int)$this->db->setting('zeiten.versuch') < 600 || !$nutzer()) return false;
            $this->db->store('zeiten.versuch', (string)$jetzt);
            return $this->verteilen($c, $praxisName);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Aufbau des Pakets: bei neuen Feldern oder Texten erhöhen, dann wird es nach dem Update beim ersten Aufruf von selbst neu verteilt. */
    private const FASSUNG = '3';
    /** Feld „zu“ im Paket: so viele Tage zurück und voraus. */
    private const ZU_ZURUECK = 370;
    private const ZU_VORAUS = 400;

    /** Muss neu verteilt werden? (Änderung wartet, neue Fassung des Pakets nach einem Update oder seit dem letzten Verteilen ist ein Tag vergangen – vergangene Einträge fallen heraus.) */
    public function ausstehend(): bool {
        if ($this->db->setting('zeiten.ausstehend') === '1') return true;
        $v = (string)$this->db->setting('zeiten.verteilt');
        return $v !== '' && (!str_ends_with($v, '|' . self::heute()) || $this->db->setting('zeiten.fassung') !== self::FASSUNG);
    }
    // ---- Wir vertreten andere Praxen (Zeiträume je Praxis; schließt unsere Praxis nicht) ------------------------------

    public const MAX_VERTRETEN = 30;

    /** @return list<array{id:string, praxis:string, zeitraeume:list<array{von:string,bis:string}>, notiz:string}> nach erstem Beginn */
    public function vertretungen(): array {
        $out = [];
        foreach ($this->lesen('vertreten', []) as $v) {
            if (!is_array($v) || !is_string($v['id'] ?? null) || !is_string($v['praxis'] ?? null)) continue;
            $z = array_values(array_filter((array)($v['zeitraeume'] ?? []), fn($x) => is_array($x) && is_string($x['von'] ?? null) && is_string($x['bis'] ?? null)));
            usort($z, fn($a, $b) => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
            if ($z) $out[] = ['id' => $v['id'], 'praxis' => $v['praxis'], 'zeitraeume' => $z, 'notiz' => (string)($v['notiz'] ?? '')];
        }
        usort($out, fn($a, $b) => [$a['zeitraeume'][0]['von'], $a['id']] <=> [$b['zeitraeume'][0]['von'], $b['id']]);
        return $out;
    }

    public function vertretung(string $id): ?array {
        foreach ($this->vertretungen() as $v) if ($v['id'] === $id) return $v;
        return null;
    }

    /** Eingabe: id, praxis (Kennung aus den Vertretungspraxen), z_von[], z_bis[] (bis leer = ein Tag), notiz. */
    public function vertretungSpeichern(array $in): string {
        $id = (string)($in['id'] ?? '');
        if ($id !== '' && !$this->vertretung($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $praxis = (string)($in['praxis'] ?? '');
        if ($praxis === '' || !$this->praxis($praxis)) throw new Problem('Praxis: bitte aus den Vertretungspraxen wählen.', 422);
        $z = [];
        $vv = (array)($in['z_von'] ?? []); $vb = (array)($in['z_bis'] ?? []);
        foreach ($vv as $i => $a) {
            if (trim((string)$a) === '') continue;
            $von = self::datum($a, 'Von');
            $bis = trim((string)($vb[$i] ?? '')) === '' ? $von : self::datum($vb[$i], 'Bis');
            if ($bis < $von) throw new Problem('„Bis“ liegt vor „Von“ (' . self::kurz($von) . ').', 422);
            if ((new \DateTimeImmutable($von))->diff(new \DateTimeImmutable($bis))->days > 120) throw new Problem('Höchstens 120 Tage am Stück.', 422);
            $z[$von . '|' . $bis] = ['von' => $von, 'bis' => $bis];
        }
        if (!$z) throw new Problem('Bitte mindestens einen Zeitraum eintragen.', 422);
        if (count(array_filter($z, self::zaehlt(...))) > self::MAX_ABSCHNITTE) throw new Problem('Höchstens ' . self::MAX_ABSCHNITTE . ' Zeiträume je Eintrag.', 422);
        ksort($z);
        $e = ['id' => $id !== '' ? $id : bin2hex(random_bytes(8)), 'praxis' => $praxis, 'zeitraeume' => array_values($z),
            'notiz' => self::text($in['notiz'] ?? '', 'Notiz', 200)];
        // Vergangene Einträge fallen nach derselben Frist heraus wie Schließungen.
        $alle = array_values(array_filter($this->vertretungen(), fn($x) => $x['id'] !== $e['id'] && $this->bleibt(end($x['zeitraeume'])['bis'])));
        if (count(array_filter($alle, fn($x) => self::zaehlt(end($x['zeitraeume'])))) >= self::MAX_VERTRETEN) throw new Problem('Höchstens ' . self::MAX_VERTRETEN . ' Einträge „Wir vertreten“.', 422);
        $alle[] = $e;
        $this->schreiben('vertreten', $alle);
        return $e['id'];
    }

    public function vertretungLoeschen(string $id): void {
        if (!$this->vertretung($id)) throw new Problem('Eintrag nicht gefunden.', 404);
        $this->schreiben('vertreten', array_values(array_filter($this->vertretungen(), fn($x) => $x['id'] !== $id)));
    }

    /** Zeiträume vereinigen (überlappende und direkt aneinander grenzende werden einer). */
    public static function vereinigen(array $z): array {
        usort($z, fn($a, $b) => [$a['von'], $a['bis']] <=> [$b['von'], $b['bis']]);
        $out = [];
        foreach ($z as $x) {
            $i = count($out) - 1;
            if ($i >= 0 && $x['von'] <= self::plus($out[$i]['bis'], 1)) $out[$i]['bis'] = max($out[$i]['bis'], $x['bis']);
            else $out[] = ['von' => $x['von'], 'bis' => $x['bis']];
        }
        return $out;
    }

    /**
     * Jahresplaner „Wir vertreten“: Zeitraum für eine oder mehrere Praxen eintragen. Je Praxis gibt es einen Eintrag; der Zeitraum kommt dazu
     * (mit vorhandenen vereinigt). $neuePraxis = Name einer noch nicht angelegten Praxis (wird angelegt). @return list<string> Kennungen der Praxen
     */
    public function vertretenEintragen(string $von, string $bis, array $praxen, string $neuePraxis = '', string $notiz = ''): array {
        $von = self::datum($von, 'Von');
        $bis = self::datum($bis, 'Bis');
        if ($bis < $von) [$von, $bis] = [$bis, $von];
        $ids = array_values(array_unique(array_filter(array_map('strval', $praxen), fn($x) => $x !== '')));
        foreach ($ids as $pid) if (!$this->praxis($pid)) throw new Problem('Praxis nicht gefunden.', 422);
        if (trim($neuePraxis) !== '') $ids[] = $this->praxisSpeichern(['name' => $neuePraxis]);
        if (!$ids) throw new Problem('Bitte mindestens eine Praxis wählen.', 422);
        foreach ($ids as $pid) {
            $alt = null;
            foreach ($this->vertretungen() as $v) if ($v['praxis'] === $pid) { $alt = $v; break; }
            $z = self::vereinigen(array_merge($alt['zeitraeume'] ?? [], [['von' => $von, 'bis' => $bis]]));
            // Vergangenes fällt nach der Löschfrist heraus, damit die Zahl der Zeiträume nicht wächst.
            $z = array_values(array_filter($z, fn($x) => $this->bleibt($x['bis'])));
            $this->vertretungSpeichern(['id' => $alt['id'] ?? '', 'praxis' => $pid, 'z_von' => array_column($z, 'von'), 'z_bis' => array_column($z, 'bis'),
                'notiz' => $notiz !== '' ? $notiz : ($alt['notiz'] ?? '')]);
        }
        return $ids;
    }

    /** Einen Zeitraum einer Praxis entfernen; ohne Zeitraum verschwindet der Eintrag. */
    public function vertretenZeitraumLoeschen(string $id, string $von, string $bis): void {
        $v = $this->vertretung($id) ?? throw new Problem('Eintrag nicht gefunden.', 404);
        $rest = array_values(array_filter($v['zeitraeume'], fn($z) => !($z['von'] === $von && $z['bis'] === $bis)));
        if (count($rest) === count($v['zeitraeume'])) throw new Problem('Zeitraum nicht gefunden.', 404);
        if (!$rest) { $this->vertretungLoeschen($id); return; }
        $this->vertretungSpeichern(['id' => $id, 'praxis' => $v['praxis'], 'z_von' => array_column($rest, 'von'), 'z_bis' => array_column($rest, 'bis'), 'notiz' => $v['notiz']]);
    }

    /** Notiz zu einer Vertretung ändern. */
    public function vertretenNotiz(string $id, string $notiz): void {
        $v = $this->vertretung($id) ?? throw new Problem('Eintrag nicht gefunden.', 404);
        $this->vertretungSpeichern(['id' => $id, 'praxis' => $v['praxis'], 'z_von' => array_column($v['zeitraeume'], 'von'), 'z_bis' => array_column($v['zeitraeume'], 'bis'), 'notiz' => $notiz]);
    }

    /** Für welche Praxen wir an einem Tag vertreten. @return list<array{id:string,name:string}> */
    public function vertretenAm(string $d): array {
        $out = [];
        foreach ($this->vertretungen() as $v) foreach ($v['zeitraeume'] as $z) {
            if ($d >= $z['von'] && $d <= $z['bis'] && ($p = $this->praxis($v['praxis'])) !== null) { $out[$p['id']] = ['id' => $p['id'], 'name' => $p['name']]; break; }
        }
        return array_values($out);
    }

    /** Montag bis Freitag ohne unsere Feiertage: an diesen Tagen zählt eine Vertretung (für „noch x Tage“). */
    public function werktag(string $d): bool {
        if ((int)(new \DateTimeImmutable($d))->format('N') > 5) return false;
        return !$this->feiertagAm($d);
    }

    /**
     * Stand ab heute für Startseite und Kalender: Zahl der Praxen mit laufender oder kommender Vertretung, deren Namen,
     * verbleibende Werktage, ob heute vertreten wird und der nächste bzw. laufende Block (von, bis, Praxen).
     * @return array{praxen:int, namen:list<string>, tage:int, heute:bool, block:?array{von:string,bis:string,namen:list<string>,tage:int,je:array<string,int>}}
     */
    public function vertretenLage(int $voraus = 366): array { return $this->amStueck(fn(): array => $this->vertretenLageRechnen($voraus)); }

    private function vertretenLageRechnen(int $voraus): array {
        $heute = self::heute();
        $ende = self::plus($heute, $voraus);
        $namen = []; $tage = [];
        foreach ($this->vertretungen() as $v) {
            $p = $this->praxis($v['praxis']);
            if ($p === null) continue;
            foreach ($v['zeitraeume'] as $z) {
                if ($z['bis'] < $heute || $z['von'] > $ende) continue;
                $namen[$p['id']] = $p['name'];
                for ($d = max($z['von'], $heute); $d <= min($z['bis'], $ende); $d = self::plus($d, 1)) $tage[$d][$p['id']] = $p['name'];
            }
        }
        ksort($tage);
        $block = null;
        foreach ($tage as $d => $ps) {
            if ($block !== null && $d !== self::plus($block['bis'], 1)) break;   // erster zusammenhängender Block ab dem ersten Tag
            $block ??= ['von' => $d, 'bis' => $d, 'namen' => [], 'tage' => 0, 'je' => []];
            $block['bis'] = $d;
            $block['namen'] = array_values(array_unique(array_merge($block['namen'], array_values($ps))));
            $werk = $this->werktag($d);
            if ($werk) $block['tage']++;
            foreach ($ps as $name) $block['je'][$name] = ($block['je'][$name] ?? 0) + ($werk ? 1 : 0);
        }
        $werk = count(array_filter(array_keys($tage), fn($d) => $this->werktag((string)$d)));
        $n = array_values($namen);
        sort($n, SORT_NATURAL | SORT_FLAG_CASE);
        return ['praxen' => count($namen), 'namen' => $n, 'tage' => $werk, 'heute' => isset($tage[$heute]), 'block' => $block];
    }

    // ---- Vertretungsanfrage für unsere Urlaube: Stand je Praxis und Antwort in den Urlaub übernehmen ------------------

    public const ANFRAGE_STAND = ['offen' => 'Anfrage offen', 'ganz' => 'Zugesagt', 'teil' => 'Teilweise zugesagt', 'nein' => 'Nicht möglich'];
    public const ANFRAGE_WEGE = ['mail' => 'E-Mail', 'fax' => 'Fax', 'hand' => 'von Hand'];

    /** Tage eines Urlaubs, an denen unsere Praxis sonst geöffnet hätte (ohne Feiertage und andere Schließungen). @return list<string> */
    public function praxistageIn(array $e): array {
        return $this->amStueck(fn(): array => $this->merke('praxistage:' . $e['id'] . '|' . $e['von'] . '|' . $e['bis'], function () use ($e): array {
            $out = [];
            for ($d = $e['von']; $d <= $e['bis']; $d = self::plus($d, 1)) if ($this->offenAm($d, $e['id'])) $out[] = $d;
            return $out;
        }));
    }

    /** Anfragen und Antworten am Urlaub: Liste je Praxis (praxis, stand, tage, notiz, weg, gefragt, antwort). */
    public static function anfragen(array $e): array {
        return array_values(array_filter((array)($e['anfragen'] ?? []), fn($a) => is_array($a) && is_string($a['praxis'] ?? null) && isset(self::ANFRAGE_STAND[$a['stand'] ?? ''])));
    }

    /** Vertretung abgedeckt: Praxistage des Urlaubs mit mindestens einer Vertretung. @return array{tage:int, von:int} */
    public function abgedeckt(array $e): array {
        $tage = $this->praxistageIn($e);
        $mit = 0;
        foreach ($tage as $d) foreach ($e['vertretung'] as $v) if ($d >= $v['von'] && $d <= $v['bis'] && $v['praxen']) { $mit++; break; }
        return ['tage' => $mit, 'von' => count($tage)];
    }

    private function ereignisErsetzen(array $e): void {
        $this->schreiben('ereignisse', array_values(array_merge(array_filter($this->ereignisse(), fn($x) => $x['id'] !== $e['id']), [$e])));
    }

    /** Neue Antworten als gesehen markieren (beim Öffnen der Übersicht „Vertretung“). */
    public function antwortenGesehen(): void {
        if ($this->merk !== null) $this->merk = [];   // aufgerufen, während die Seite entsteht: vor dem Ändern frisch lesen
        foreach ($this->ereignisse() as $e) {
            $liste = self::anfragen($e);
            if (!array_filter($liste, fn($a) => ($a['neu'] ?? false) === true)) continue;
            $e['anfragen'] = array_map(fn($a) => array_diff_key($a, ['neu' => 1]), $liste);
            $this->ereignisErsetzen($e);
        }
    }

    /** Notiz für die vertretenden Praxen (geht mit der Anfrage mit). */
    public function vertretungsNotiz(string $eid, string $notiz): void {
        $e = $this->ereignis($eid) ?? throw new Problem('Eintrag nicht gefunden.', 404);
        $e['vnotiz'] = self::text($notiz, 'Notiz für die Vertretung', 200);
        $this->ereignisErsetzen($e);
    }

    /** Anfrage an eine Praxis vermerken (Stand „offen“; eine frühere Antwort bleibt, bis eine neue kommt). */
    public function anfrageMerken(string $eid, string $praxis, string $weg, string $kennung = ''): void {
        $e = $this->ereignis($eid) ?? throw new Problem('Eintrag nicht gefunden.', 404);
        if (!in_array($e['art'], self::SCHLIESSUNGEN, true)) throw new Problem('Vertretung anfragen geht nur bei Schließungen.', 422);
        if (!$this->praxis($praxis)) throw new Problem('Praxis nicht gefunden.', 422);
        if (!isset(self::ANFRAGE_WEGE[$weg])) throw new Problem('Weg unbekannt.', 422);
        $liste = self::anfragen($e);
        $da = false;
        foreach ($liste as &$a) if ($a['praxis'] === $praxis) {
            $da = true;
            $a['weg'] = $weg; $a['gefragt'] = time(); $a['kennung'] = $kennung;
            if ($a['stand'] === 'nein') $a['stand'] = 'offen';
        }
        unset($a);
        if (!$da) $liste[] = ['praxis' => $praxis, 'stand' => 'offen', 'tage' => [], 'notiz' => '', 'weg' => $weg, 'gefragt' => time(), 'antwort' => 0, 'kennung' => $kennung];
        $e['anfragen'] = $liste;
        $this->ereignisErsetzen($e);
    }

    /**
     * Antwort einer Praxis in den Urlaub übernehmen: „ganz“ = der ganze Zeitraum, „teil“ = nur diese Tage (aus den Praxistagen des Urlaubs,
     * aufeinanderfolgende Tage – auch über Wochenende und Feiertage hinweg – werden ein Zeitraum), „nein“ = diese Praxis vertritt nicht.
     * Die Vertretung der Praxis im Urlaub wird dabei ersetzt; andere Praxen bleiben unverändert.
     */
    public function antwortEintragen(string $eid, string $praxis, string $stand, array $tage, string $notiz, string $weg, bool $neu = false): array {
        $e = $this->ereignis($eid) ?? throw new Problem('Eintrag nicht gefunden.', 404);
        if (!in_array($e['art'], self::SCHLIESSUNGEN, true)) throw new Problem('Vertretung gibt es nur bei Schließungen.', 422);
        if (!$this->praxis($praxis)) throw new Problem('Praxis nicht gefunden.', 422);
        if (!in_array($stand, ['ganz', 'teil', 'nein'], true)) throw new Problem('Antwort: bitte „ganz“, „teilweise“ oder „nicht möglich“ wählen.', 422);
        if (!isset(self::ANFRAGE_WEGE[$weg])) throw new Problem('Weg unbekannt.', 422);
        $moeglich = $this->praxistageIn($e);
        $gewaehlt = [];
        if ($stand === 'ganz') $gewaehlt = $moeglich;
        elseif ($stand === 'teil') {
            foreach ($tage as $d) {
                $d = self::datum($d, 'Tag');
                if (!in_array($d, $moeglich, true)) throw new Problem('Tag ' . self::kurz($d) . ' gehört nicht zum Urlaub.', 422);
                $gewaehlt[$d] = $d;
            }
            sort($gewaehlt);
            $gewaehlt = array_values($gewaehlt);
            if (!$gewaehlt) throw new Problem('Teilweise: bitte mindestens einen Tag wählen.', 422);
            if ($gewaehlt === $moeglich) $stand = 'ganz';
        }
        // Zeiträume der Praxis: ganz = ganzer Urlaub; teil = zusammenhängende Praxistage (Lücken ohne Praxistag gehören dazu).
        $neu = [];
        if ($stand === 'ganz') $neu[] = ['von' => $e['von'], 'bis' => $e['bis']];
        elseif ($stand === 'teil') {
            $index = array_flip($moeglich);
            foreach ($gewaehlt as $d) {
                $letzter = $neu ? count($neu) - 1 : -1;
                if ($letzter >= 0 && $index[$d] === $index[$neu[$letzter]['bis']] + 1) $neu[$letzter]['bis'] = $d;
                else $neu[] = ['von' => $d, 'bis' => $d];
            }
        }
        $abschnitte = [];
        foreach ($e['vertretung'] as $v) {
            $v['praxen'] = array_values(array_filter($v['praxen'], fn($p) => $p !== $praxis));
            if ($v['praxen']) $abschnitte[$v['von'] . '|' . $v['bis']] = $v;
        }
        foreach ($neu as $z) {
            $k = $z['von'] . '|' . $z['bis'];
            $abschnitte[$k] ??= ['von' => $z['von'], 'bis' => $z['bis'], 'praxen' => []];
            $abschnitte[$k]['praxen'][] = $praxis;
        }
        if (count($abschnitte) > self::MAX_ABSCHNITTE) throw new Problem('Höchstens ' . self::MAX_ABSCHNITTE . ' Vertretungszeiträume je Urlaub – bitte im Urlaub von Hand zusammenfassen.', 422);
        ksort($abschnitte);
        $e['vertretung'] = array_values($abschnitte);
        $liste = array_values(array_filter(self::anfragen($e), fn($a) => $a['praxis'] !== $praxis));
        $alt = null;
        foreach (self::anfragen($e) as $a) if ($a['praxis'] === $praxis) $alt = $a;
        $liste[] = ['praxis' => $praxis, 'stand' => $stand, 'tage' => $stand === 'teil' ? $gewaehlt : [], 'notiz' => self::text($notiz, 'Notiz', 300),
            'weg' => $weg, 'gefragt' => (int)($alt['gefragt'] ?? 0), 'antwort' => time(), 'kennung' => (string)($alt['kennung'] ?? '')] + ($neu ? ['neu' => true] : []);
        $e['anfragen'] = $liste;
        $this->ereignisErsetzen($e);
        return $e;
    }
}
